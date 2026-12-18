<?php
/* ==========================================================================
   api/boveda-alumnos.php — Fase 63, Bóveda de alumnos (web)

   Respaldo de códigos de Google (Classroom), contraseñas escolares y
   notas para alumnos de Secundaria y Bachillerato, desde su dashboard
   web, SIN PIN extra (decisión de Josué). Solo el usuario josuehl2,
   como admin y tras reautenticarse con su contraseña de Gestión
   Escolar, puede ver las bóvedas para ayudar a recuperar cuentas.
   Nadie más: ni master, ni otros maestros, ni dirección.

   Cifrado honesto: AES-256-GCM por registro con llave fuera de la BD
   (BOVEDA_ALUMNOS_LLAVE en config.php del servidor; ver
   boveda-alumnos-lib.php). No es cero-conocimiento: el servidor
   descifra tras validar sesión y permiso. Si la llave falta, el
   módulo se deshabilita con aviso seguro y el resto de la app sigue.

   Reglas duras:
   - Nivel validado en servidor desde la ficha; Primaria/Preescolar 403.
   - Vista previa «Ver como alumno» NO ve la bóveda, ni en lectura.
   - Un alumno solo toca sus registros (el id ajeno responde 404).
   - Aviso claro y aceptación registrada antes del primer guardado.
   - Auditoría de ver/crear/editar/eliminar/copiar/marcar usado y de
     cada apertura admin, SIN secretos ni usuarios en el detalle.
   - Retención manual: nada se borra solo; el admin elimina a mano.
   - Respuestas con Cache-Control: no-store.

   Acciones alumno: estado, listar, guardar, eliminar, marcar_usado,
   copiar. Acciones admin: admin_estado, admin_reautenticar,
   admin_bloquear, admin_grupos, admin_alumnos, admin_abrir,
   admin_copiar, admin_eliminar, admin_auditoria.
   ========================================================================== */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/boveda-alumnos-lib.php';

header('Cache-Control: no-store, private');
header('Pragma: no-cache');

$accion = trim((string)($_GET['accion'] ?? ''));
$esAdminAccion = strpos($accion, 'admin_') === 0;

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Tablas aditivas auto-aseguradas (patrón del proyecto). Sin claves
   foráneas; borrado suave con eliminado_en. */
function bov_asegurar_tablas_($pdo) {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS boveda_alumnos_registros (
           id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
           alumno_id INT UNSIGNED NOT NULL,
           tipo VARCHAR(20) NOT NULL,
           titulo VARCHAR(120) NOT NULL,
           usuario VARCHAR(190) NULL,
           secreto_cifrado MEDIUMTEXT NOT NULL,
           nota_cifrada MEDIUMTEXT NULL,
           usado TINYINT(1) NOT NULL DEFAULT 0,
           creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
           actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
             ON UPDATE CURRENT_TIMESTAMP,
           eliminado_en DATETIME NULL,
           KEY idx_bov_alumno (alumno_id, tipo, eliminado_en)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS boveda_alumnos_audit (
           id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
           alumno_id INT UNSIGNED NOT NULL,
           registro_id INT UNSIGNED NULL,
           actor_tipo VARCHAR(10) NOT NULL,
           actor VARCHAR(50) NOT NULL,
           accion VARCHAR(30) NOT NULL,
           detalle VARCHAR(255) NULL,
           creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
           KEY idx_bov_audit_alumno (alumno_id, creado_en)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}
try {
    bov_asegurar_tablas_($pdo);
} catch (Exception $e) {
    responder_error('La bóveda no está disponible por ahora.', 500);
}

function bov_leer_json_() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

function bov_exigir_post_() {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        responder_error('Método no permitido.', 405);
    }
}

/* Auditoría sin secretos. Un fallo al auditar no rompe la acción,
   salvo que el llamador lo exija (apertura admin: ver abajo). */
function bov_auditar_($pdo, $alumnoId, $registroId, $actorTipo, $actor, $accion, $detalle = null) {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO boveda_alumnos_audit
               (alumno_id, registro_id, actor_tipo, actor, accion, detalle)
             VALUES (:alumno, :registro, :tipo, :actor, :accion, :detalle)'
        );
        $stmt->execute([
            ':alumno' => (int)$alumnoId,
            ':registro' => $registroId === null ? null : (int)$registroId,
            ':tipo' => $actorTipo,
            ':actor' => bov_cortar_((string)$actor, 50),
            ':accion' => $accion,
            ':detalle' => $detalle === null ? null
                : bov_cortar_((string)$detalle, 255),
        ]);
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/* Sin llave no hay módulo: aviso seguro, sin romper la app. */
function bov_exigir_llave_() {
    $llave = bov_llave_();
    if ($llave === null) {
        responder_error(
            'La bóveda aún no está activada en el servidor. '
            . 'Avísale a tu maestro Josué.',
            503
        );
    }
    return $llave;
}

/* Identidad del alumno dueño, con todas las reglas: sesión real (no
   vista previa), nivel Secundaria/Bachillerato desde la ficha. */
function bov_alumno_actual_($pdo) {
    if (vista_previa_activa_()) {
        responder_error(
            'La bóveda no se puede ver en vista previa.',
            403
        );
    }
    $ses = sesion_alumno_efectiva_($pdo);
    if ($ses === null || !empty($ses['vista_previa'])) {
        responder_error('Sesión inválida o expirada. Inicia sesión de nuevo.', 401);
    }
    /* Nivel y estado desde la ficha, nunca desde el cliente. */
    $stmt = $pdo->prepare(
        'SELECT nivel, grado, activo FROM alumnos WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => (int)$ses['alumno_id']]);
    $ficha = $stmt->fetch();
    if (!$ficha || (int)$ficha['activo'] !== 1) {
        responder_error('Tu cuenta no está activa.', 403);
    }
    if (!bov_nivel_aplica_($ficha['nivel'])) {
        responder_error(
            'La bóveda es solo para Secundaria y Bachillerato.',
            403
        );
    }
    $ses['nivel'] = (string)$ficha['nivel'];
    $ses['grado'] = (string)$ficha['grado'];
    return $ses;
}

function bov_acepto_aviso_($pdo, $alumnoId) {
    $stmt = $pdo->prepare(
        "SELECT id FROM boveda_alumnos_audit
          WHERE alumno_id = :alumno AND accion = 'aceptar_aviso' LIMIT 1"
    );
    $stmt->execute([':alumno' => (int)$alumnoId]);
    return (bool)$stmt->fetch();
}

/* Descifra una fila para responder. Si un registro no descifra (llave
   cambiada, dato dañado) se marca error sin tumbar la lista. */
function bov_registro_salida_($llave, $fila) {
    $aad = bov_aad_($fila['alumno_id'], $fila['tipo'], $fila['id'], 'secreto');
    $secreto = bov_descifrar_($llave, $fila['secreto_cifrado'], $aad);
    $nota = null;
    if (!empty($fila['nota_cifrada'])) {
        $nota = bov_descifrar_(
            $llave, $fila['nota_cifrada'],
            bov_aad_($fila['alumno_id'], $fila['tipo'], $fila['id'], 'nota')
        );
    }
    return [
        'id' => (int)$fila['id'],
        'tipo' => (string)$fila['tipo'],
        'titulo' => (string)$fila['titulo'],
        'usuario' => $fila['usuario'] === null ? '' : (string)$fila['usuario'],
        'secreto' => $secreto,
        'nota' => $nota === null ? '' : $nota,
        'usado' => (int)$fila['usado'] === 1,
        'error_descifrado' => $secreto === null,
        'creado_en' => (string)$fila['creado_en'],
        'actualizado_en' => (string)$fila['actualizado_en'],
    ];
}

function bov_listar_de_($pdo, $llave, $alumnoId) {
    $stmt = $pdo->prepare(
        'SELECT * FROM boveda_alumnos_registros
          WHERE alumno_id = :alumno AND eliminado_en IS NULL
          ORDER BY tipo, titulo, id'
    );
    $stmt->execute([':alumno' => (int)$alumnoId]);
    $salida = [];
    foreach ($stmt->fetchAll() as $fila) {
        $salida[] = bov_registro_salida_($llave, $fila);
    }
    return $salida;
}

function bov_conteos_($registros) {
    $c = ['codigo_google' => 0, 'contrasena' => 0, 'nota' => 0,
          'codigos_restantes' => 0];
    foreach ($registros as $r) {
        if (isset($c[$r['tipo']])) $c[$r['tipo']]++;
        if ($r['tipo'] === 'codigo_google' && !$r['usado']) {
            $c['codigos_restantes']++;
        }
    }
    return $c;
}

/* ==================== Admin: sesión + reautenticación ==================== */

function bov_admin_sesion_() {
    $s = sesion_actual();
    if ($s === null) {
        responder_error('Sesión inválida o expirada. Inicia sesión de nuevo.', 401);
    }
    if (!bov_es_admin_($s['usuario'])) {
        responder_error('Solo el admin de bóvedas puede entrar aquí.', 403);
    }
    return $s;
}

/* Exige reautenticación vigente y renueva la ventana de inactividad. */
function bov_admin_exigir_reauth_() {
    sesion_iniciar();
    $hasta = $_SESSION['boveda_admin_hasta'] ?? null;
    if (!bov_reauth_vigente_($hasta)) {
        unset($_SESSION['boveda_admin_hasta']);
        session_write_close();
        responder_error(
            'Confirma tu contraseña para ver las bóvedas de alumnos.',
            403
        );
    }
    $_SESSION['boveda_admin_hasta'] = time() + BOV_REAUTH_SEGUNDOS;
    session_write_close();
}

if ($esAdminAccion) {
    $sesionAdmin = bov_admin_sesion_();

    if ($accion === 'admin_estado') {
        sesion_iniciar();
        $hasta = $_SESSION['boveda_admin_hasta'] ?? null;
        session_write_close();
        responder_json([
            'ok' => true,
            'es_admin' => true,
            'llave_lista' => bov_llave_() !== null,
            'reautenticado' => bov_reauth_vigente_($hasta),
            'segundos_restantes' => bov_reauth_vigente_($hasta)
                ? max(0, (int)$hasta - time()) : 0,
        ]);
    }

    if ($accion === 'admin_reautenticar') {
        bov_exigir_post_();
        $datos = bov_leer_json_();
        $contrasena = (string)($datos['contrasena'] ?? '');
        sesion_iniciar();
        $fallos = (int)($_SESSION['boveda_reauth_fallos'] ?? 0);
        $bloqueadoHasta = (int)($_SESSION['boveda_reauth_bloqueo'] ?? 0);
        session_write_close();
        if ($bloqueadoHasta > time()) {
            responder_error(
                'Demasiados intentos. Espera unos minutos e inténtalo de nuevo.',
                429
            );
        }
        $stmt = $pdo->prepare(
            'SELECT contrasena_hash, activo FROM usuarios
              WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
        );
        $stmt->execute([':u' => BOV_ADMIN_USUARIO]);
        $fila = $stmt->fetch();
        $hashGuardado = $fila
            ? strtolower((string)$fila['contrasena_hash'])
            : hash('sha256', 'gestion-escolar-sin-cuenta');
        $correcta = $fila && (int)$fila['activo'] === 1
            && hash_equals($hashGuardado, hash('sha256', $contrasena));
        if (!$correcta) {
            $fallos++;
            sesion_iniciar();
            $_SESSION['boveda_reauth_fallos'] = $fallos;
            if ($fallos >= 5) {
                $_SESSION['boveda_reauth_bloqueo'] = time() + 300;
                $_SESSION['boveda_reauth_fallos'] = 0;
            }
            session_write_close();
            bov_auditar_($pdo, 0, null, 'admin', $sesionAdmin['usuario'],
                'reauth_fallo');
            responder_error('Contraseña incorrecta.', 403);
        }
        sesion_iniciar();
        $_SESSION['boveda_admin_hasta'] = time() + BOV_REAUTH_SEGUNDOS;
        unset($_SESSION['boveda_reauth_fallos'],
              $_SESSION['boveda_reauth_bloqueo']);
        session_write_close();
        bov_auditar_($pdo, 0, null, 'admin', $sesionAdmin['usuario'],
            'reauth_ok');
        responder_json([
            'ok' => true,
            'llave_lista' => bov_llave_() !== null,
            'segundos_restantes' => BOV_REAUTH_SEGUNDOS,
        ]);
    }

    if ($accion === 'admin_bloquear') {
        bov_exigir_post_();
        sesion_iniciar();
        unset($_SESSION['boveda_admin_hasta']);
        session_write_close();
        responder_json(['ok' => true]);
    }

    /* Todo lo demás exige reautenticación vigente. */
    bov_admin_exigir_reauth_();
    $llave = bov_exigir_llave_();

    if ($accion === 'admin_grupos') {
        $stmt = $pdo->query(
            "SELECT a.nivel, a.grado, COUNT(DISTINCT a.id) AS alumnos,
                    COUNT(DISTINCT r.alumno_id) AS con_boveda
               FROM alumnos a
               LEFT JOIN boveda_alumnos_registros r
                 ON r.alumno_id = a.id AND r.eliminado_en IS NULL
              WHERE a.activo = 1
                AND LOWER(a.nivel) IN ('secundaria','bachillerato','preparatoria')
              GROUP BY a.nivel, a.grado
              ORDER BY a.nivel, a.grado"
        );
        responder_json(['ok' => true, 'grupos' => $stmt->fetchAll()]);
    }

    if ($accion === 'admin_alumnos') {
        $nivel = trim((string)($_GET['nivel'] ?? ''));
        $grado = trim((string)($_GET['grado'] ?? ''));
        $incluirBaja = ($_GET['incluir_baja'] ?? '') === '1';
        if (!bov_nivel_aplica_($nivel) || $grado === '') {
            responder_error('Elige nivel y grupo.', 400);
        }
        $sql = 'SELECT a.id, a.nombre, a.apellidos, a.nivel, a.grado,
                       a.activo, COUNT(r.id) AS registros
                  FROM alumnos a
                  LEFT JOIN boveda_alumnos_registros r
                    ON r.alumno_id = a.id AND r.eliminado_en IS NULL
                 WHERE LOWER(a.nivel) = LOWER(:nivel) AND a.grado = :grado'
            . ($incluirBaja ? '' : ' AND a.activo = 1')
            . ' GROUP BY a.id ORDER BY a.apellidos, a.nombre';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        responder_json(['ok' => true, 'alumnos' => $stmt->fetchAll()]);
    }

    if ($accion === 'admin_abrir') {
        bov_exigir_post_();
        $datos = bov_leer_json_();
        $alumnoId = (int)($datos['alumno_id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado, activo
               FROM alumnos WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $alumnoId]);
        $alumno = $stmt->fetch();
        if (!$alumno || !bov_nivel_aplica_($alumno['nivel'])) {
            responder_error('Alumno no encontrado.', 404);
        }
        /* La apertura se audita ANTES de entregar secretos: si la
           auditoría falla, no se abre. */
        if (!bov_auditar_($pdo, $alumnoId, null, 'admin',
                $sesionAdmin['usuario'], 'abrir_boveda')) {
            responder_error('No se pudo registrar el acceso. Inténtalo de nuevo.', 500);
        }
        $registros = bov_listar_de_($pdo, $llave, $alumnoId);
        responder_json([
            'ok' => true,
            'alumno' => [
                'id' => (int)$alumno['id'],
                'nombre' => $alumno['nombre'] . ' ' . $alumno['apellidos'],
                'nivel' => (string)$alumno['nivel'],
                'grado' => (string)$alumno['grado'],
                'activo' => (int)$alumno['activo'] === 1,
            ],
            'registros' => $registros,
            'conteos' => bov_conteos_($registros),
        ]);
    }

    if ($accion === 'admin_copiar' || $accion === 'admin_eliminar') {
        bov_exigir_post_();
        $datos = bov_leer_json_();
        $registroId = (int)($datos['id'] ?? 0);
        $stmt = $pdo->prepare(
            'SELECT id, alumno_id, tipo, titulo
               FROM boveda_alumnos_registros
              WHERE id = :id AND eliminado_en IS NULL LIMIT 1'
        );
        $stmt->execute([':id' => $registroId]);
        $fila = $stmt->fetch();
        if (!$fila) responder_error('Registro no encontrado.', 404);
        if ($accion === 'admin_eliminar') {
            $upd = $pdo->prepare(
                'UPDATE boveda_alumnos_registros
                    SET eliminado_en = NOW()
                  WHERE id = :id AND eliminado_en IS NULL'
            );
            $upd->execute([':id' => $registroId]);
        }
        bov_auditar_($pdo, $fila['alumno_id'], $registroId, 'admin',
            $sesionAdmin['usuario'],
            $accion === 'admin_copiar' ? 'copiar' : 'eliminar',
            bov_detalle_audit_($fila['tipo'], $fila['titulo']));
        responder_json(['ok' => true]);
    }

    if ($accion === 'admin_auditoria') {
        $stmt = $pdo->query(
            'SELECT au.id, au.alumno_id, au.registro_id, au.actor_tipo,
                    au.actor, au.accion, au.detalle, au.creado_en,
                    CONCAT(a.nombre, \' \', a.apellidos) AS alumno_nombre
               FROM boveda_alumnos_audit au
               LEFT JOIN alumnos a ON a.id = au.alumno_id
              ORDER BY au.id DESC LIMIT 100'
        );
        responder_json(['ok' => true, 'auditoria' => $stmt->fetchAll()]);
    }

    responder_error('Acción no válida.', 400);
}

/* ==================== Alumno ==================== */

$alumno = bov_alumno_actual_($pdo);
$alumnoId = (int)$alumno['alumno_id'];

if ($accion === 'estado') {
    $llave = bov_llave_();
    $registros = $llave === null ? [] : bov_listar_de_($pdo, $llave, $alumnoId);
    responder_json([
        'ok' => true,
        'aplica' => true,
        'disponible' => $llave !== null,
        'aceptado' => bov_acepto_aviso_($pdo, $alumnoId),
        'conteos' => bov_conteos_($registros),
    ]);
}

$llave = bov_exigir_llave_();

if ($accion === 'listar') {
    $registros = bov_listar_de_($pdo, $llave, $alumnoId);
    bov_auditar_($pdo, $alumnoId, null, 'alumno', (string)$alumnoId, 'ver');
    responder_json([
        'ok' => true,
        'aceptado' => bov_acepto_aviso_($pdo, $alumnoId),
        'registros' => $registros,
        'conteos' => bov_conteos_($registros),
    ]);
}

if ($accion === 'guardar') {
    bov_exigir_post_();
    $datos = bov_leer_json_();
    $val = bov_validar_registro_($datos);
    if (!$val['ok']) responder_error($val['error'], 400);
    $d = $val['datos'];
    $registroId = (int)($datos['id'] ?? 0);

    /* Aceptación del aviso antes del primer guardado. */
    if (!bov_acepto_aviso_($pdo, $alumnoId)) {
        if (empty($datos['acepto_aviso'])) {
            responder_error(
                'Primero lee y acepta el aviso de la bóveda.',
                400
            );
        }
        bov_auditar_($pdo, $alumnoId, null, 'alumno',
            (string)$alumnoId, 'aceptar_aviso');
    }

    if ($registroId > 0) {
        $stmt = $pdo->prepare(
            'SELECT id, tipo FROM boveda_alumnos_registros
              WHERE id = :id AND alumno_id = :alumno
                AND eliminado_en IS NULL LIMIT 1'
        );
        $stmt->execute([':id' => $registroId, ':alumno' => $alumnoId]);
        $existente = $stmt->fetch();
        if (!$existente) responder_error('Registro no encontrado.', 404);
        if ($existente['tipo'] !== $d['tipo']) {
            responder_error('No se puede cambiar el tipo de registro.', 400);
        }
        $secretoCifrado = bov_cifrar_($llave, $d['secreto'],
            bov_aad_($alumnoId, $d['tipo'], $registroId, 'secreto'));
        $notaCifrada = $d['nota'] === '' ? null : bov_cifrar_(
            $llave, $d['nota'],
            bov_aad_($alumnoId, $d['tipo'], $registroId, 'nota'));
        if ($secretoCifrado === null
                || ($d['nota'] !== '' && $notaCifrada === null)) {
            responder_error('No se pudo guardar. Inténtalo de nuevo.', 500);
        }
        $upd = $pdo->prepare(
            'UPDATE boveda_alumnos_registros
                SET titulo = :titulo, usuario = :usuario,
                    secreto_cifrado = :secreto, nota_cifrada = :nota
              WHERE id = :id AND alumno_id = :alumno'
        );
        $upd->execute([
            ':titulo' => $d['titulo'],
            ':usuario' => $d['usuario'] === '' ? null : $d['usuario'],
            ':secreto' => $secretoCifrado,
            ':nota' => $notaCifrada,
            ':id' => $registroId,
            ':alumno' => $alumnoId,
        ]);
        bov_auditar_($pdo, $alumnoId, $registroId, 'alumno',
            (string)$alumnoId, 'editar',
            bov_detalle_audit_($d['tipo'], $d['titulo']));
        responder_json(['ok' => true, 'id' => $registroId]);
    }

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS n FROM boveda_alumnos_registros
          WHERE alumno_id = :alumno AND eliminado_en IS NULL'
    );
    $stmt->execute([':alumno' => $alumnoId]);
    if ((int)$stmt->fetch()['n'] >= BOV_MAX_REGISTROS_ALUMNO) {
        responder_error(
            'Tu bóveda llegó al límite de ' . BOV_MAX_REGISTROS_ALUMNO
            . ' registros. Elimina alguno para guardar otro.',
            400
        );
    }
    /* Insertar y cifrar con el id ya conocido (AAD completo), en una
       transacción: nunca queda un registro sin cifrar. */
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            'INSERT INTO boveda_alumnos_registros
               (alumno_id, tipo, titulo, usuario, secreto_cifrado)
             VALUES (:alumno, :tipo, :titulo, :usuario, :secreto)'
        );
        $ins->execute([
            ':alumno' => $alumnoId,
            ':tipo' => $d['tipo'],
            ':titulo' => $d['titulo'],
            ':usuario' => $d['usuario'] === '' ? null : $d['usuario'],
            ':secreto' => '',
        ]);
        $nuevoId = (int)$pdo->lastInsertId();
        $secretoCifrado = bov_cifrar_($llave, $d['secreto'],
            bov_aad_($alumnoId, $d['tipo'], $nuevoId, 'secreto'));
        $notaCifrada = $d['nota'] === '' ? null : bov_cifrar_(
            $llave, $d['nota'],
            bov_aad_($alumnoId, $d['tipo'], $nuevoId, 'nota'));
        if ($secretoCifrado === null
                || ($d['nota'] !== '' && $notaCifrada === null)) {
            throw new Exception('cifrado');
        }
        $upd = $pdo->prepare(
            'UPDATE boveda_alumnos_registros
                SET secreto_cifrado = :secreto, nota_cifrada = :nota
              WHERE id = :id'
        );
        $upd->execute([
            ':secreto' => $secretoCifrado,
            ':nota' => $notaCifrada,
            ':id' => $nuevoId,
        ]);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo guardar. Inténtalo de nuevo.', 500);
    }
    bov_auditar_($pdo, $alumnoId, $nuevoId, 'alumno',
        (string)$alumnoId, 'crear',
        bov_detalle_audit_($d['tipo'], $d['titulo']));
    responder_json(['ok' => true, 'id' => $nuevoId]);
}

if ($accion === 'eliminar' || $accion === 'marcar_usado'
        || $accion === 'copiar') {
    bov_exigir_post_();
    $datos = bov_leer_json_();
    $registroId = (int)($datos['id'] ?? 0);
    $stmt = $pdo->prepare(
        'SELECT id, tipo, titulo FROM boveda_alumnos_registros
          WHERE id = :id AND alumno_id = :alumno
            AND eliminado_en IS NULL LIMIT 1'
    );
    $stmt->execute([':id' => $registroId, ':alumno' => $alumnoId]);
    $fila = $stmt->fetch();
    if (!$fila) responder_error('Registro no encontrado.', 404);
    if ($accion === 'eliminar') {
        $upd = $pdo->prepare(
            'UPDATE boveda_alumnos_registros SET eliminado_en = NOW()
              WHERE id = :id AND alumno_id = :alumno'
        );
        $upd->execute([':id' => $registroId, ':alumno' => $alumnoId]);
    } elseif ($accion === 'marcar_usado') {
        if ($fila['tipo'] !== 'codigo_google') {
            responder_error('Solo los códigos de Google se marcan usados.', 400);
        }
        $upd = $pdo->prepare(
            'UPDATE boveda_alumnos_registros SET usado = :usado
              WHERE id = :id AND alumno_id = :alumno'
        );
        $upd->execute([
            ':usado' => !empty($datos['usado']) ? 1 : 0,
            ':id' => $registroId,
            ':alumno' => $alumnoId,
        ]);
    }
    bov_auditar_($pdo, $alumnoId, $registroId, 'alumno',
        (string)$alumnoId, $accion,
        bov_detalle_audit_($fila['tipo'], $fila['titulo']));
    responder_json(['ok' => true]);
}

responder_error('Acción no válida.', 400);

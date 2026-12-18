<?php
/* =========================================================================
   api/cuentas-alumno.php — Gestión Escolar V 3.1 (Fase 21, Panel del alumno)
   Fase 21b (9 dic 2026): el login del alumno fallaba porque la consulta
   de `entrar` usaba el marcador :id dos veces y la de la clase de hoy el
   marcador :nivel dos veces; con PDO nativo eso lanza HY093. Ahora cada
   marcador se usa una sola vez por consulta (se liga el mismo valor dos
   veces con dos nombres). Además, una acción pública con el método
   equivocado se rechaza con 405 antes del control de sesión de maestro.
   Cuentas de los alumnos y su auto-registro de asistencia.

   El alumno se registra con su correo y una contraseña, elige su grado
   y su nombre del roster, y su registro queda PENDIENTE hasta que el
   maestro lo aprueba en «Administrar alumnos». El
   maestro también puede crear cuentas directas (para los niños sin
   correo), editar el correo y el usuario de una cuenta, restaurar
   contraseñas, desactivar cuentas y eliminar cuentas (solo el acceso:
   el alumno sigue en el roster con su historia). El alumno entra
   a un panel simplificado y, de momento, solo registra su asistencia
   con un botón grande.

   SEGURIDAD (patrón de api/usuarios.php y api/login.php):
   - La contraseña se guarda como hash SHA-256 en hexadecimal, igual
     que en el login de maestros. NUNCA se guarda ni se devuelve la
     contraseña en claro, ni se devuelve el hash en ninguna respuesta.
   - Todas las consultas usan consultas preparadas; ningún valor del
     usuario llega al SQL como texto.
   - La sesión del alumno vive en la sesión PHP con claves propias
     (alumno_id, alumno_nombre, alumno_nivel, alumno_grado): NO toca
     las claves del maestro (usuario, nombre, rol), así que un alumno
     nunca puede llamar a los endpoints del maestro (exigir_login()
     pide $_SESSION['usuario'] y no la tiene) y viceversa.
   - El roster público (`roster`) solo devuelve id/nombre/apellidos
     del grupo elegido (nivel+grado): nunca el roster completo ni
     correos de otros alumnos.
   - Un alumno solo puede tener UNA cuenta (UNIQUE por alumno_id) y
     un correo/usuario solo puede usarse una vez.

   ASISTENCIA DEL ALUMNO:
   - El alumno registra Presente con el botón, solo en la ventana de
     su clase de hoy según `horarios` (15 min de gracia antes del
     inicio y 15 min después del fin) y solo una vez por día. El
     registro queda con origen='Auto-registro' en `asistencia`.
   - El pase de lista del maestro SIEMPRE manda: api/asistencia.php
     (acción `guardar`) actualiza la fila y pone origen='Manual'. Si
     el maestro ya pasó lista, el botón del alumno se bloquea con un
     mensaje amable. No hay duplicados por alumno y día: el upsert es
     por Fecha+Periodo+Nivel+Grado+Nombre+Apellidos, igual que el del
     maestro.

   Acciones (?accion=...):
   Públicas (sin sesión de maestro):
   - roster               (GET): ?nivel=&grado= → nombres del grupo
     (solo activos) + filtros (niveles y grados del nivel).
   - registrar            (POST): {correo, contrasena, confirmar,
     alumno_id} → crea la cuenta en estado 'pendiente'.
   - entrar               (POST): {identificador, contrasena} → sesión
     de alumno (solo cuentas aprobadas y activas).
   - salir                (POST): cierra la sesión del alumno.
   Con sesión de alumno:
   - hoy                  (GET): clase de hoy, ventana y si ya registró.
     Fase 28: también su foto y el profesor de la clase.
   - registrar_asistencia (POST): registra Presente (auto-registro).
   - companeros           (GET): sus compañeros (nombre, apellidos y
     foto o null). Fase 28: con foto.
   - resumen_asistencia   (GET): conteos y % de asistencia del periodo
     activo (Fase 28).
   - historial_asistencia (GET): sus marcas, solo lectura (Fase 28).
   - horario_dia          (GET): sus clases de hoy con profesor,
     momento (en curso/próxima/terminada) y su marca de hoy (Fase 28).
   - subir_foto           (POST multipart): sube SU foto (Fase 28).
   - quitar_foto          (POST): quita SU foto (Fase 28).
   - mi_cuenta            (GET): datos de SU cuenta para la zona de
     configuración (issue #5): nombre, nivel, grado, correo, usuario,
     estado y foto. Solo lectura; nunca el hash. El alumno sale de la
     sesión, nunca de un parámetro del cliente.
   - cambiar_contrasena   (POST): {actual, nueva, confirmar} → cambia
     SU contraseña (base del issue #6, dentro de la zona de
     configuración del issue #5). Exige la actual, mínimo 6 caracteres
     y el mismo hash SHA-256 del resto del sistema. En vista previa
     responde 403, como toda escritura del alumno.
   Con sesión de maestro (exigir_login(), cualquier maestro):
   - listar               (GET): pendientes + cuentas (con datos del
     alumno). Nunca devuelve el hash.
   - aprobar              (POST): {id} pendiente → aprobado.
   - rechazar             (POST): {id} pendiente → se BORRA la fila
     (era solo una solicitud, no un dato migrado), para que el alumno
     real pueda registrarse de nuevo o el maestro le cree la cuenta.
   - crear                (POST): {alumno_id, usuario, contrasena,
     confirmar, correo?} → cuenta aprobada directamente.
   - editar               (POST): {id, correo, usuario} → cambia el
     correo y el usuario de una cuenta (al menos uno debe quedar).
     No toca el alumno, la contraseña ni el estado.
   - eliminar             (POST): {id} → borra SOLO la fila de la
     cuenta; el alumno sigue en el roster con su asistencia,
     calificaciones y observaciones, y puede registrarse de nuevo.
   - restaurar            (POST): {id, contrasena, confirmar} → nueva
     contraseña (el frente la muestra al maestro una sola vez).
   - cambiar_estado        (POST): {id, activo} → desactiva/reactiva.
   - subir_foto_cuenta    (POST multipart): {id} + campo `foto` → la
     foto de esa cuenta, subida por el maestro (Fase 28).
   - quitar_foto_cuenta   (POST): {id} → quita la foto de la cuenta
     (Fase 28).
   - candidatos           (GET): ?nivel=&grado= → alumnos activos del
     grupo SIN cuenta (para el formulario de creación directa).
   Fase 67 (issue #4): límite intentos login web alumno, espera
   progresiva y aviso al profesor al tercer fallo, sin guardar la
   contraseña intentada.
   Fase 49 (vista previa «Ver como alumno», solo lectura):
   - vista_previa_entrar  (POST, maestro): {alumno_id} → marca la
     sesión docente; el panel del alumno se lee desde su ficha
     (también de baja o sin cuenta), sin crear sesión de alumno.
   - vista_previa_salir   (POST, maestro): limpia la marca.
   - vista_previa_estado  (GET, maestro): ¿hay vista previa activa?
   En vista previa toda escritura del alumno responde 403
   «Vista previa: no se puede…» (bloquear_si_vista_previa_ en
   auth.php); la identidad la resuelve sesion_alumno_efectiva_.
   ========================================================================= */

   /* Fase 28 (9 dic 2026): rediseño del panel estilo portal + foto de
   perfil. Nuevas acciones del alumno: `resumen_asistencia` (conteos
   y % del periodo activo), `historial_asistencia` (sus marcas, solo
   lectura), `horario_dia` (sus clases de hoy con profesor y estado),
   `subir_foto` y `quitar_foto` (su foto, desde su panel). Nuevas
   acciones del maestro: `subir_foto_cuenta` y `quitar_foto_cuenta`
   (la foto de un alumno, desde Administrar alumnos). `hoy` devuelve
   también su foto y el profesor de la clase; `companeros` devuelve
   la foto de cada compañero (o null: avatar de iniciales); `listar`
   devuelve la foto de cada cuenta. Columna nueva `foto` en
   cuentas_alumno (nombre aleatorio del archivo en
   uploads/perfiles/, nunca la ruta directa: la foto se ve solo por
   api/foto-perfil.php, con sesión y control de acceso). */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/config_store.php';
require_once __DIR__ . '/foto-perfil-lib.php';

/* Gracia de la ventana de clase del alumno (minutos antes del inicio
   y después del fin). */
define('ALU_GRACIA_MIN', 15);

$accion = trim((string)($_GET['accion'] ?? ''));

/* ==================== Auto-asegurar la tabla y la columna ====================
   Tabla `cuentas_alumno` (patrón Fase 7: CREATE TABLE IF NOT EXISTS) y
   columna `origen` en `asistencia` (patrón Fase 17: SHOW COLUMNS).
   Fase 28: columna `foto` en `cuentas_alumno` (nombre aleatorio del
   archivo en uploads/perfiles/, NULL = sin foto, avatar de iniciales).
   Nunca se borra nada: solo se agregan la tabla y las columnas. */
function alu_asegurar_esquema_($pdo) {
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cuentas_alumno ('
            . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
            . 'alumno_id INT UNSIGNED NOT NULL, '
            . 'correo VARCHAR(120) NULL, '
            . 'usuario VARCHAR(60) NULL, '
            . 'contrasena_hash CHAR(64) NOT NULL, '
            . "estado ENUM('pendiente','aprobado') NOT NULL DEFAULT 'pendiente', "
            . 'activo TINYINT(1) NOT NULL DEFAULT 1, '
            . 'foto VARCHAR(64) NULL, '
            . 'creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (id), '
            . 'UNIQUE KEY uk_cuenta_alumno (alumno_id), '
            . 'UNIQUE KEY uk_cuenta_correo (correo), '
            . 'UNIQUE KEY uk_cuenta_usuario (usuario)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Exception $e) {
        /* Si no se puede crear, las consultas fallarán con error visible. */
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM cuentas_alumno LIKE "foto"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE cuentas_alumno ADD COLUMN foto VARCHAR(64) NULL AFTER activo');
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue; las consultas con `foto`
           fallarán con error visible. */
    }
    alumno_sesion_version_asegurar_($pdo);
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cuentas_alumno_cambio_intentos ('
            . 'cuenta_id INT UNSIGNED NOT NULL, '
            . 'intentos INT UNSIGNED NOT NULL DEFAULT 0, '
            . 'bloqueado_hasta DATETIME NULL, '
            . 'actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP '
            . 'ON UPDATE CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (cuenta_id)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cuentas_alumno_audit ('
            . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
            . 'alumno_id INT UNSIGNED NOT NULL, '
            . 'cuenta_id INT UNSIGNED NULL, '
            . 'actor VARCHAR(30) NOT NULL, '
            . 'accion VARCHAR(40) NOT NULL, '
            . 'detalle VARCHAR(120) NULL, '
            . 'creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (id), KEY idx_cuenta_audit_alumno (alumno_id, creado_en)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cuentas_alumno_login_intentos ('
            . 'ip VARCHAR(45) NOT NULL, '
            . 'identificador_hash CHAR(64) NOT NULL, '
            . 'intentos INT UNSIGNED NOT NULL DEFAULT 0, '
            . 'bloqueado_hasta DATETIME NULL, '
            . 'aviso_enviado TINYINT(1) NOT NULL DEFAULT 0, '
            . 'actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP '
            . 'ON UPDATE CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (ip, identificador_hash), '
            . 'KEY idx_login_intentos_actualizado (actualizado_en)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cuentas_alumno_login_avisos ('
            . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
            . 'alumno_id INT UNSIGNED NOT NULL, '
            . 'cuenta_id INT UNSIGNED NULL, '
            . 'intentos INT UNSIGNED NOT NULL DEFAULT 3, '
            . 'visto_maestro TINYINT(1) NOT NULL DEFAULT 0, '
            . 'creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (id), KEY idx_login_aviso_visto (visto_maestro, creado_en)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Exception $e) {
        /* Si no se pueden crear, el cambio de contraseña fallará visible. */
    }
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM asistencia LIKE "origen"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec("ALTER TABLE asistencia ADD COLUMN origen VARCHAR(20) NOT NULL DEFAULT 'Manual' AFTER nota");
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue; las consultas con `origen`
           fallarán con error visible. */
    }
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}
alu_asegurar_esquema_($pdo);

/* Lee el cuerpo JSON (solo para POST). */
function alu_leer_json() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/* ---------------- Sesión del alumno ---------------- */
function alu_sesion_() {
    /* Fase 49: identidad efectiva — la vista previa del maestro
       (solo lectura) manda sobre una sesión real de alumno que
       pudiera existir en el mismo navegador; sin vista previa es
       la sesión real de siempre (con refresco de grupo Fase 32 y
       liberación del bloqueo Fase 47c, dentro del helper). */
    return sesion_alumno_efectiva_($GLOBALS['pdo'] ?? null);
}

function alu_exigir_() {
    $s = alu_sesion_();
    if ($s === null) {
        responder_error('Sesión de alumno inválida o expirada. Entra de nuevo.', 401);
    }
    return $s;
}

/* ---------------- Validación ---------------- */
function alu_correo_valido_($correo) {
    return filter_var($correo, FILTER_VALIDATE_EMAIL) !== false;
}

function alu_usuario_valido_($usuario) {
    return preg_match('/^[A-Za-z0-9._-]+$/', $usuario) === 1;
}

/* ¿El alumno del roster existe y está activo? Devuelve su fila o null. */
function alu_alumno_($pdo, $alumno_id) {
    $stmt = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE id = :id AND activo = 1 LIMIT 1'
    );
    $stmt->execute([':id' => $alumno_id]);
    $a = $stmt->fetch();
    return $a ?: null;
}

/* Fase 49: ficha del alumno de la sesión para las lecturas del
   panel. En vista previa se acepta también dado de baja (el
   maestro revisa su panel tal como quedó); con sesión real se
   exige activo, como siempre. */
function alu_alumno_para_sesion_($pdo, $s) {
    if (!empty($s['vista_previa'])) {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
             WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => (int)$s['alumno_id']]);
        $a = $stmt->fetch();
        return $a ?: null;
    }
    return alu_alumno_($pdo, (int)$s['alumno_id']);
}

/* ¿Ya existe una cuenta para ese alumno? (cualquier estado). */
function alu_cuenta_de_alumno_($pdo, $alumno_id) {
    $stmt = $pdo->prepare(
        'SELECT id FROM cuentas_alumno WHERE alumno_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $alumno_id]);
    return $stmt->fetch() !== false;
}

/* Día de la semana en español (como api/inicio.php). */
function alu_dia_hoy_() {
    $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    return $dias[(int)date('w')];
}

function alu_minutos_de_hora_($hhmm) {
    $p = explode(':', (string)$hhmm);
    if (count($p) !== 2) return null;
    return ((int)$p[0]) * 60 + ((int)$p[1]);
}

/* Clase de hoy del grupo del alumno (horarios): la que tiene la
   ventana abierta ahora; si no hay, la próxima de hoy; si tampoco,
   la última de hoy (para el mensaje «tu clase ya terminó»). Para
   Bachillerato el grupo en horarios es 'Bachillerato' y el grado del
   alumno es 'Cultura Digital 1': se aceptan ambos valores. */
function alu_clase_de_hoy_($pdo, $nivel, $grado) {
    $stmt = $pdo->prepare(
        "SELECT TIME_FORMAT(hora_inicio, '%H:%i') AS inicio,
                TIME_FORMAT(hora_fin, '%H:%i') AS fin, grupo, profesor
         FROM horarios WHERE dia = :dia AND nivel = :nivel
         AND (grupo = :grado OR (:nivel2 = 'Bachillerato' AND grupo = 'Bachillerato'))
         ORDER BY hora_inicio"
    );
    $stmt->execute([
        ':dia' => alu_dia_hoy_(), ':nivel' => $nivel, ':nivel2' => $nivel,
        ':grado' => $grado,
    ]);
    $clases = $stmt->fetchAll();
    if (!count($clases)) return ['clase' => null, 'ventana' => 'sin_clase'];
    $ahora = ((int)date('G')) * 60 + ((int)date('i'));
    $proxima = null;
    foreach ($clases as $c) {
        $ini = alu_minutos_de_hora_($c['inicio']);
        $fin = alu_minutos_de_hora_($c['fin']);
        if ($ini === null || $fin === null) continue;
        if ($ini - ALU_GRACIA_MIN <= $ahora && $ahora < $fin + ALU_GRACIA_MIN) {
            return ['clase' => $c, 'ventana' => 'abierta'];
        }
        if ($proxima === null && $ini > $ahora) $proxima = $c;
    }
    if ($proxima !== null) return ['clase' => $proxima, 'ventana' => 'antes'];
    return ['clase' => $clases[count($clases) - 1], 'ventana' => 'despues'];
}

/* ==================== roster (GET, público) ==================== */
/* Nombres del grupo elegido (solo alumnos activos), ordenados por
   apellidos, + filtros (niveles y grados del nivel). Sin nivel y
   grado no devuelve nombres: el roster completo nunca se expone. */
if ($accion === 'roster' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    try {
        $alumnos = [];
        if ($nivel !== '' && $grado !== '') {
            $stmt = $pdo->prepare(
                'SELECT id, nombre, apellidos FROM alumnos
                 WHERE nivel = :nivel AND grado = :grado AND activo = 1
                 ORDER BY apellidos, nombre'
            );
            $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
            $alumnos = $stmt->fetchAll();
        }
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos WHERE activo = 1 ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        $grados = [];
        if ($nivel !== '') {
            $stmtG = $pdo->prepare(
                'SELECT DISTINCT grado FROM alumnos WHERE nivel = :nivel AND activo = 1 ORDER BY grado'
            );
            $stmtG->execute([':nivel' => $nivel]);
            $grados = $stmtG->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (Exception $e) {
        responder_error('No se pudo leer la lista de alumnos.', 500);
    }
    $salida = [];
    foreach ($alumnos as $a) {
        $salida[] = [
            'id' => (int)$a['id'],
            'nombre' => (string)$a['nombre'],
            'apellidos' => (string)$a['apellidos'],
        ];
    }
    responder_json([
        'ok' => true, 'total' => count($salida), 'alumnos' => $salida,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados],
    ]);
}

/* ==================== registrar (POST, público) ==================== */
if ($accion === 'registrar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    bloquear_si_vista_previa_('registrar cuentas');
    $datos = alu_leer_json();
    $correo = trim((string)($datos['correo'] ?? ''));
    $contrasena = (string)($datos['contrasena'] ?? '');
    $confirmar = (string)($datos['confirmar'] ?? '');
    $alumno_id = (int)($datos['alumno_id'] ?? 0);

    if ($correo === '' || $contrasena === '' || $confirmar === '' || $alumno_id <= 0) {
        responder_error('Faltan datos: escribe tu correo, tu contraseña (dos veces) y elige tu nombre.', 400);
    }
    if (!alu_correo_valido_($correo)) {
        responder_error('Ese correo no se ve válido. Revísalo.', 400);
    }
    if (strlen($correo) > 120) {
        responder_error('El correo es muy largo (máximo 120 caracteres).', 400);
    }
    if (strlen($contrasena) < 6) {
        responder_error('La contraseña debe tener al menos 6 caracteres.', 400);
    }
    if ($contrasena !== $confirmar) {
        responder_error('La contraseña y su confirmación no coinciden.', 400);
    }
    try {
        $alumno = alu_alumno_($pdo, $alumno_id);
        if (!$alumno) {
            responder_error('Ese alumno no existe en la lista. Elige tu nombre de nuevo.', 404);
        }
        if (alu_cuenta_de_alumno_($pdo, $alumno_id)) {
            responder_error('Ese alumno ya tiene una cuenta registrada. Si es tu cuenta, pídele a tu maestro que revise tu registro.', 409);
        }
        $stmt = $pdo->prepare(
            'SELECT id FROM cuentas_alumno WHERE LOWER(correo) = LOWER(:c) LIMIT 1'
        );
        $stmt->execute([':c' => $correo]);
        if ($stmt->fetch() !== false) {
            responder_error('Ese correo ya está registrado con otra cuenta. Usa otro correo o entra con tu cuenta.', 409);
        }
        $hash = hash('sha256', $contrasena);
        $stmt = $pdo->prepare(
            "INSERT INTO cuentas_alumno (alumno_id, correo, usuario, contrasena_hash, estado, activo)
             VALUES (:a, :c, NULL, :h, 'pendiente', 1)"
        );
        $stmt->execute([':a' => $alumno_id, ':c' => $correo, ':h' => $hash]);
        $id = (int)$pdo->lastInsertId();
    } catch (Exception $e) {
        if (isset($stmt) && $e->getCode() === '23000') {
            responder_error('Ese alumno o ese correo ya tiene una cuenta registrada.', 409);
        }
        responder_error('No se pudo crear tu registro.', 500);
    }
    /* La respuesta no incluye el hash ni la contraseña. */
    responder_json(['ok' => true, 'id' => $id, 'estado' => 'pendiente',
        'mensaje' => 'Tu registro quedó pendiente. Pídele a tu maestro que lo apruebe para poder entrar.']);
}


/* ===== Fase 67: límite intentos login web alumno (issue #4) ===== */
function alu_login_clave_($identificador) {
    $norm = function_exists('mb_strtolower') ? mb_strtolower(trim($identificador)) : strtolower(trim($identificador));
    return hash('sha256', $norm);
}
function alu_login_fila_($pdo, $ip, $clave) {
    try {
        $pdo->exec("DELETE FROM cuentas_alumno_login_intentos WHERE actualizado_en < DATE_SUB(NOW(), INTERVAL 1 DAY)");
        $stmt = $pdo->prepare('SELECT intentos, aviso_enviado, TIMESTAMPDIFF(SECOND, actualizado_en, NOW()) AS hace_seg, TIMESTAMPDIFF(SECOND, NOW(), bloqueado_hasta) AS bloqueo_seg FROM cuentas_alumno_login_intentos WHERE ip = :ip AND identificador_hash = :h LIMIT 1');
        $stmt->execute([':ip' => $ip, ':h' => $clave]);
        return $stmt->fetch() ?: null;
    } catch (Exception $e) { return null; }
}
function alu_login_espera_min_($intentos) {
    if ($intentos >= 6) return 30;
    if ($intentos === 5) return 15;
    if ($intentos === 4) return 5;
    if ($intentos === 3) return 1;
    return 0;
}
function alu_login_registrar_fallo_($pdo, $ip, $clave, $fila, $cuenta) {
    $intentos = 1; $avisoEnviado = 0;
    if ($fila && (int)($fila['hace_seg'] ?? 0) <= 3600) {
        $intentos = (int)$fila['intentos'] + 1;
        $avisoEnviado = (int)($fila['aviso_enviado'] ?? 0);
    }
    $espera = alu_login_espera_min_($intentos);
    try {
        if ($cuenta && $intentos >= 3 && !$avisoEnviado) {
            $pdo->prepare('INSERT INTO cuentas_alumno_login_avisos (alumno_id, cuenta_id, intentos) VALUES (:a, :c, :n)')
                ->execute([':a' => (int)$cuenta['alumno_id'], ':c' => (int)$cuenta['id'], ':n' => $intentos]);
            $pdo->prepare("INSERT INTO cuentas_alumno_audit (alumno_id, cuenta_id, actor, accion, detalle) VALUES (:a, :c, 'sistema', 'login_intentos_aviso', '3 intentos fallidos; aviso al profesor')")
                ->execute([':a' => (int)$cuenta['alumno_id'], ':c' => (int)$cuenta['id']]);
            $avisoEnviado = 1;
        }
        $sql = 'INSERT INTO cuentas_alumno_login_intentos (ip, identificador_hash, intentos, bloqueado_hasta, aviso_enviado) VALUES (:ip, :h, :n1, ' . ($espera ? 'DATE_ADD(NOW(), INTERVAL ' . $espera . ' MINUTE)' : 'NULL') . ', :av1) ON DUPLICATE KEY UPDATE intentos = :n2, bloqueado_hasta = ' . ($espera ? 'DATE_ADD(NOW(), INTERVAL ' . $espera . ' MINUTE)' : 'NULL') . ', aviso_enviado = :av2';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':ip'=>$ip, ':h'=>$clave, ':n1'=>$intentos, ':n2'=>$intentos, ':av1'=>$avisoEnviado, ':av2'=>$avisoEnviado]);
    } catch (Exception $e) { /* fail-open del límite */ }
    return [$intentos, $espera];
}
function alu_login_limpiar_($pdo, $ip, $clave) {
    try { $pdo->prepare('DELETE FROM cuentas_alumno_login_intentos WHERE ip = :ip AND identificador_hash = :h')->execute([':ip'=>$ip, ':h'=>$clave]); }
    catch (Exception $e) {}
}

/* ==================== entrar (POST, público) ==================== */
if ($accion === 'entrar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    bloquear_si_vista_previa_('entrar como alumno');
    $datos = alu_leer_json();
    $identificador = trim((string)($datos['identificador'] ?? ''));
    $contrasena = (string)($datos['contrasena'] ?? '');
    if ($identificador === '' || $contrasena === '') {
        responder_error('Escribe tu correo o usuario y tu contraseña.', 400);
    }
    $ipLogin = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $claveLogin = alu_login_clave_($identificador);
    $filaLogin = alu_login_fila_($pdo, $ipLogin, $claveLogin);
    if ($filaLogin && (int)($filaLogin['bloqueo_seg'] ?? 0) > 0) {
        $min = max(1, (int)ceil(((int)$filaLogin['bloqueo_seg']) / 60));
        responder_error('Demasiados intentos fallidos. Espera ' . $min . ' minuto' . ($min === 1 ? '' : 's') . ' o pide ayuda a tu profesor para restablecer tu contraseña.', 429);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT ca.id, ca.alumno_id, ca.correo, ca.usuario, ca.contrasena_hash,
                    ca.estado, ca.activo, ca.sesion_version, a.nombre, a.apellidos, a.nivel, a.grado,
                    a.activo AS alumno_activo
             FROM cuentas_alumno ca
             JOIN alumnos a ON a.id = ca.alumno_id
             WHERE (ca.correo IS NOT NULL AND LOWER(ca.correo) = LOWER(:id1))
                OR (ca.usuario IS NOT NULL AND LOWER(ca.usuario) = LOWER(:id2))
             LIMIT 1'
        );
        $stmt->execute([':id1' => $identificador, ':id2' => $identificador]);
        $c = $stmt->fetch();
    } catch (Exception $e) {
        responder_error('No se pudo revisar tu cuenta. Inténtalo de nuevo.', 500);
    }
    /* hash_equals evita que el tiempo de comparación revele el hash. */
    if (!$c || !hash_equals(strtolower((string)$c['contrasena_hash']), hash('sha256', $contrasena))) {
        list($intentosLogin, $esperaLogin) = alu_login_registrar_fallo_($pdo, $ipLogin, $claveLogin, $filaLogin, $c ?: null);
        if ($esperaLogin > 0) {
            responder_error('Demasiados intentos fallidos. Ya avisamos a tu profesor. Espera ' . $esperaLogin . ' minuto' . ($esperaLogin === 1 ? '' : 's') . ' o pídele ayuda para restablecer tu contraseña.', 429);
        }
        responder_error('Correo o usuario, o contraseña, incorrectos. Intento ' . $intentosLogin . ' de 3; al tercer fallo avisaremos a tu profesor.', 401);
    }
    alu_login_limpiar_($pdo, $ipLogin, $claveLogin);
    if ((string)$c['estado'] !== 'aprobado') {
        responder_error('Tu registro todavía está pendiente. Pídele a tu maestro que lo apruebe.', 403);
    }
    if ((int)$c['activo'] !== 1 || (int)$c['alumno_activo'] !== 1) {
        responder_error('Tu cuenta está desactivada. Pídele a tu maestro que la reactive.', 403);
    }
    sesion_iniciar();
    session_regenerate_id(true);
    $_SESSION['alumno_id'] = (int)$c['alumno_id'];
    $_SESSION['alumno_nombre'] = $c['apellidos'] . ' ' . $c['nombre'];
    $_SESSION['alumno_nivel'] = $c['nivel'];
    $_SESSION['alumno_grado'] = $c['grado'];
    $_SESSION['alumno_sesion_version'] = (int)($c['sesion_version'] ?? 0);
    responder_json([
        'ok' => true,
        'nombre' => $c['apellidos'] . ' ' . $c['nombre'],
        /* Fase 37: el saludo y la tarjeta usan nombre + apellidos
           (nombre_mostrar, compuesto en el servidor desde las
           columnas separadas, nunca parseando el texto); `nombre`
           sigue siendo «Apellidos Nombre» para el resto del panel
           (Compañeros, Drive y Mensajes) y para la sesión. Las
           iniciales salen de las dos partes por separado. */
        'nombre_mostrar' => $c['nombre'] . ' ' . $c['apellidos'],
        'nombre_pila' => $c['nombre'],
        'apellidos_pila' => $c['apellidos'],
        'nivel' => $c['nivel'],
        'grado' => $c['grado'],
    ]);
}

/* ==================== salir (POST) ==================== */
if ($accion === 'salir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    /* Fase 49: en vista previa «salir» no cierra ninguna sesión de
       alumno (no la hay; la marca se limpia con
       vista_previa_salir) ni toca una sesión real que pudiera
       existir en el mismo navegador. */
    if (vista_previa_activa_()) {
        responder_json(['ok' => true, 'vista_previa' => true]);
    }
    sesion_iniciar();
    unset($_SESSION['alumno_id'], $_SESSION['alumno_nombre'],
          $_SESSION['alumno_nivel'], $_SESSION['alumno_grado'],
          $_SESSION['alumno_sesion_version']);
    session_write_close();
    responder_json(['ok' => true]);
}

/* ==================== hoy (GET, sesión de alumno) ==================== */
if ($accion === 'hoy' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = alu_exigir_();
    $fecha = date('Y-m-d');
    $periodo = trim(cfg_leer_('periodo_activo', ''));
    if ($periodo === '') $periodo = 'Segundo Trimestre';
    try {
        /* El alumno sigue activo en el roster (si se dio de baja, su
           cuenta deja de servir aunque siga aprobada). */
        $alumno = alu_alumno_para_sesion_($pdo, $s);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        $clase = alu_clase_de_hoy_($pdo, $s['nivel'], $s['grado']);
        $ya = null;
        /* Fase 28: su foto de perfil (o null: avatar de iniciales). */
        $foto = null;
        $stmtFoto = $pdo->prepare(
            'SELECT id, foto FROM cuentas_alumno WHERE alumno_id = :a LIMIT 1'
        );
        $stmtFoto->execute([':a' => $s['alumno_id']]);
        $cuentaFoto = $stmtFoto->fetch();
        if ($cuentaFoto && !empty($cuentaFoto['foto'])) {
            $foto = foto_url_('alumno', (int)$cuentaFoto['id']);
        }
        $stmt = $pdo->prepare(
            'SELECT estado, origen FROM asistencia
             WHERE fecha = :fecha AND periodo = :periodo
             AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos LIMIT 1'
        );
        $stmt->execute([
            ':fecha' => $fecha, ':periodo' => $periodo,
            ':nivel' => $s['nivel'], ':grado' => $s['grado'],
            ':nombre' => $alumno['nombre'], ':apellidos' => $alumno['apellidos'],
        ]);
        $r = $stmt->fetch();
        if ($r) $ya = ['estado' => $r['estado'], 'origen' => $r['origen'] ?? 'Manual'];
    } catch (Exception $e) {
        responder_error('No se pudo cargar tu clase de hoy.', 500);
    }
    responder_json([
        'ok' => true,
        'nombre' => $s['nombre'],
        /* Fase 37: nombre_mostrar (nombre + apellidos) para el saludo
           y la tarjeta; las dos partes por separado para las
           iniciales. `nombre` sigue siendo «Apellidos Nombre». */
        'nombre_mostrar' => $alumno['nombre'] . ' ' . $alumno['apellidos'],
        'nombre_pila' => $alumno['nombre'],
        'apellidos_pila' => $alumno['apellidos'],
        'nivel' => $s['nivel'],
        'grado' => $s['grado'],
        'foto' => $foto,
        'fecha' => $fecha,
        'periodo' => $periodo,
        'dia' => alu_dia_hoy_(),
        'clase' => $clase['clase'],
        'ventana' => $clase['ventana'],
        'ya_registro' => $ya,
        /* Fase 49: el frente pinta la banda de solo lectura. */
        'vista_previa' => !empty($s['vista_previa']),
    ]);
}

/* ==================== registrar_asistencia (POST, sesión de alumno) ==================== */
if ($accion === 'registrar_asistencia' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = alu_exigir_();
    bloquear_si_vista_previa_('registrar la asistencia del alumno');
    $fecha = date('Y-m-d');
    $periodo = trim(cfg_leer_('periodo_activo', ''));
    if ($periodo === '') $periodo = 'Segundo Trimestre';
    try {
        $alumno = alu_alumno_($pdo, $s['alumno_id']);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        /* Ventana de la clase de hoy (el frente ya la valida, pero el
           servidor vuelve a validarla: nunca se confía en el frente). */
        $clase = alu_clase_de_hoy_($pdo, $s['nivel'], $s['grado']);
        if ($clase['ventana'] === 'sin_clase') {
            responder_error('Hoy no tienes clase.', 400);
        }
        if ($clase['ventana'] === 'antes') {
            responder_error('Tu clase de hoy empieza a las ' . $clase['clase']['inicio'] . '. Vuelve en ese horario.', 400);
        }
        if ($clase['ventana'] === 'despues') {
            responder_error('Tu clase de hoy ya terminó (era a las ' . $clase['clase']['inicio'] . ').', 400);
        }
        /* ¿Ya hay registro hoy? El del maestro manda: si ya pasó lista,
           el alumno no registra. Si ya se auto-registró, tampoco. */
        $stmt = $pdo->prepare(
            'SELECT id, estado, origen FROM asistencia
             WHERE fecha = :fecha AND periodo = :periodo
             AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos LIMIT 1'
        );
        $stmt->execute([
            ':fecha' => $fecha, ':periodo' => $periodo,
            ':nivel' => $s['nivel'], ':grado' => $s['grado'],
            ':nombre' => $alumno['nombre'], ':apellidos' => $alumno['apellidos'],
        ]);
        $existe = $stmt->fetch();
        if ($existe) {
            if (($existe['origen'] ?? 'Manual') === 'Manual') {
                responder_error('Tu maestro ya pasó lista hoy. Ya tienes tu asistencia registrada.', 409);
            }
            responder_error('Ya registraste tu asistencia hoy.', 409);
        }
        $pdo->beginTransaction();
        $ins = $pdo->prepare(
            "INSERT INTO asistencia (fecha, periodo, nivel, grado, nombre, apellidos, estado, nota, origen)
             VALUES (:fecha, :periodo, :nivel, :grado, :nombre, :apellidos, 'Presente', '', 'Auto-registro')"
        );
        $ins->execute([
            ':fecha' => $fecha, ':periodo' => $periodo,
            ':nivel' => $s['nivel'], ':grado' => $s['grado'],
            ':nombre' => $alumno['nombre'], ':apellidos' => $alumno['apellidos'],
        ]);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        /* responder_error ya terminó la petición en los casos de arriba;
           si llegamos aquí es un error de base de datos. */
        responder_error('No se pudo registrar tu asistencia. Inténtalo de nuevo.', 500);
    }
    responder_json(['ok' => true, 'estado' => 'Presente',
        'mensaje' => '¡Listo! Registraste tu asistencia hoy.']);
}

/* ==================== companeros (GET, sesión de alumno) ==================== */
/* Compañeros de su clase (Fase 25): el nivel y el grado salen DE LA
   SESIÓN del alumno, nunca de un parámetro del cliente — el frente no
   manda ningún parámetro y el servidor no lee ninguno, así que ningún
   alumno puede pedir otro grupo. Solo nombre y apellidos de los
   alumnos activos de su grupo, ordenados por apellidos; nunca
   correos, usuarios ni datos de otros grupos. Sin chat. */
if ($accion === 'companeros' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = alu_exigir_();
    try {
        $alumno = alu_alumno_para_sesion_($pdo, $s);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        $stmt = $pdo->prepare(
            'SELECT a.nombre, a.apellidos, ca.id AS cuenta_id, ca.foto AS foto
             FROM alumnos a
             LEFT JOIN cuentas_alumno ca ON ca.alumno_id = a.id
             WHERE a.nivel = :nivel AND a.grado = :grado AND a.activo = 1
             ORDER BY a.apellidos, a.nombre'
        );
        $stmt->execute([':nivel' => $s['nivel'], ':grado' => $s['grado']]);
        $lista = [];
        while ($r = $stmt->fetch()) {
            /* Foto solo si el compañero tiene cuenta Y foto: si no,
               el frente muestra el avatar de iniciales (patrón Fase 25). */
            $foto = null;
            if (!empty($r['cuenta_id']) && !empty($r['foto'])) {
                $foto = foto_url_('alumno', (int)$r['cuenta_id']);
            }
            $lista[] = ['nombre' => $r['nombre'], 'apellidos' => $r['apellidos'],
                'foto' => $foto];
        }
    } catch (Exception $e) {
        responder_error('No se pudieron cargar tus compañeros.', 500);
    }
    responder_json(['ok' => true, 'nivel' => $s['nivel'], 'grado' => $s['grado'],
        'companeros' => $lista]);
}

/* ==================== resumen_asistencia (GET, sesión de alumno) ==================== */
/* Fase 28: «Estado de asistencia» de Inicio. Conteos y % del periodo
   activo (el mismo de `hoy`): total de marcas, presentes,
   justificados, ausentes y retardos. El % es presentes / total, la
   misma fórmula del reporte diario de asistencia (Fase 20): un
   justificado cuenta como marca, no como asistencia. Sin marcas, el
   % es null (el frente muestra «Aún no hay marcas este periodo»). */
if ($accion === 'resumen_asistencia' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = alu_exigir_();
    $periodo = trim(cfg_leer_('periodo_activo', ''));
    if ($periodo === '') $periodo = 'Segundo Trimestre';
    try {
        $alumno = alu_alumno_para_sesion_($pdo, $s);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        $stmt = $pdo->prepare(
            "SELECT estado, COUNT(*) AS n FROM asistencia
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos
             GROUP BY estado"
        );
        $stmt->execute([
            ':periodo' => $periodo,
            ':nivel' => $s['nivel'], ':grado' => $s['grado'],
            ':nombre' => $alumno['nombre'], ':apellidos' => $alumno['apellidos'],
        ]);
        $conteos = ['Presente' => 0, 'Justificado' => 0, 'Ausente' => 0, 'Retardo' => 0];
        $total = 0;
        while ($r = $stmt->fetch()) {
            if (isset($conteos[$r['estado']])) $conteos[$r['estado']] = (int)$r['n'];
            $total += (int)$r['n'];
        }
    } catch (Exception $e) {
        responder_error('No se pudo cargar tu asistencia.', 500);
    }
    responder_json([
        'ok' => true,
        'periodo' => $periodo,
        'total' => $total,
        'presentes' => $conteos['Presente'],
        'justificados' => $conteos['Justificado'],
        'ausentes' => $conteos['Ausente'],
        'retardos' => $conteos['Retardo'],
        'porcentaje' => $total > 0 ? round($conteos['Presente'] / $total * 100, 1) : null,
    ]);
}

/* ==================== historial_asistencia (GET, sesión de alumno) ==================== */
/* Fase 28: sección «Asistencia». Sus marcas, solo lectura, de la más
   nueva a la más vieja (tope 100: un ciclo tiene unas 190 marcas
   como mucho, así que caben todas las de este ciclo y las del
   anterior si las hay). Cada fila trae fecha, periodo, estado, nota
   y origen (para el texto «la registraste tú» / «la pasó tu
   maestro»). */
if ($accion === 'historial_asistencia' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = alu_exigir_();
    try {
        $alumno = alu_alumno_para_sesion_($pdo, $s);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        $stmt = $pdo->prepare(
            /* Fase 32: el historial es SOLO por nombre y apellidos, sin
               filtrar por el grupo actual: así el alumno sigue viendo
               las marcas de ciclos anteriores después de una promoción
               (la historia queda bajo el grupo viejo, donde se ganó).
               El tope de 100 cubre este ciclo y el anterior. */
            'SELECT fecha, periodo, estado, nota, origen FROM asistencia
             WHERE nombre = :nombre AND apellidos = :apellidos
             ORDER BY fecha DESC LIMIT 100'
        );
        $stmt->execute([
            ':nombre' => $alumno['nombre'], ':apellidos' => $alumno['apellidos'],
        ]);
        $filas = [];
        while ($r = $stmt->fetch()) {
            $filas[] = [
                'fecha' => (string)$r['fecha'],
                'periodo' => (string)$r['periodo'],
                'estado' => (string)$r['estado'],
                'nota' => (string)($r['nota'] ?? ''),
                'origen' => (string)($r['origen'] ?? 'Manual'),
            ];
        }
    } catch (Exception $e) {
        responder_error('No se pudo cargar tu historial de asistencia.', 500);
    }
    responder_json(['ok' => true, 'total' => count($filas), 'filas' => $filas]);
}

/* ==================== horario_dia (GET, sesión de alumno) ==================== */
/* Fase 28: «Horario del día» de Inicio. Sus clases de hoy (horarios,
   mismo filtro que la clase de hoy: grupo = su grado, y para
   Bachillerato también grupo = 'Bachillerato'), con hora de inicio y
   fin, profesor y en qué momento está cada una (en curso, próxima o
   terminada, con la misma gracia de 15 min de la ventana de clase).
   Además, su marca de hoy (si el maestro ya pasó lista o se
   auto-registró): estado y origen, o null si aún no hay marca. */
if ($accion === 'horario_dia' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = alu_exigir_();
    $fecha = date('Y-m-d');
    $periodo = trim(cfg_leer_('periodo_activo', ''));
    if ($periodo === '') $periodo = 'Segundo Trimestre';
    try {
        $alumno = alu_alumno_para_sesion_($pdo, $s);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        /* Fase 62: columnas aditivas para filtrar solo Informática /
           Computación / Cultura Digital. No se siembra, borra ni
           duplica ninguna fila de producción; si materia viene vacía
           se infiere por nivel (la tabla actual es el horario de
           Sala de Cómputo) y si la tabla no existe se responde vacío. */
        foreach (['materia' => 'VARCHAR(60) NULL', 'ilustrativo' => 'TINYINT(1) NOT NULL DEFAULT 1'] as $col => $def) {
            try {
                $hay = $pdo->query("SHOW COLUMNS FROM horarios LIKE '" . $col . "'")->fetchAll();
                if (!count($hay)) $pdo->exec("ALTER TABLE horarios ADD COLUMN $col $def");
            } catch (Exception $e) { /* Sin columna: se sigue con lo que haya. */ }
        }
        $esBach = ($s['nivel'] === 'Bachillerato');
        $bachAplica = !$esBach || in_array(trim((string)$s['grado']), ['Cultura Digital 1','1er semestre','Primer Semestre','1° semestre'], true);
        $semana = [];
        $clases = [];
        if ($bachAplica) {
            try {
                $stmt = $pdo->prepare(
                    "SELECT dia, TIME_FORMAT(hora_inicio, '%H:%i') AS inicio,
                            TIME_FORMAT(hora_fin, '%H:%i') AS fin, grupo, profesor,
                            materia, ilustrativo
                     FROM horarios WHERE nivel = :nivel
                     AND (grupo = :grado OR (:nivel2 = 'Bachillerato' AND grupo IN ('Bachillerato','Cultura Digital 1','1er semestre')))
                     ORDER BY FIELD(dia,'Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'), hora_inicio"
                );
                $stmt->execute([':nivel'=>$s['nivel'], ':nivel2'=>$s['nivel'], ':grado'=>$s['grado']]);
                $filas = $stmt->fetchAll();
            } catch (Exception $e) {
                /* Tabla/columna ausente: dashboard sin tarjeta, sin romper. */
                $filas = [];
            }
            $permitidas = ['informática','informatica','computación','computacion','cultura digital'];
            $materiaNivel = $s['nivel'] === 'Primaria' ? 'Computación'
                : ($s['nivel'] === 'Secundaria' ? 'Informática' : 'Cultura Digital');
            $ahora = ((int)date('G')) * 60 + ((int)date('i'));
            foreach ($filas as $c) {
                $mat = trim((string)($c['materia'] ?? ''));
                if ($mat !== '') {
                    $ok = false;
                    foreach ($permitidas as $permitida) {
                        if (stripos($mat, $permitida) !== false) { $ok = true; break; }
                    }
                    if (!$ok) continue;
                } else {
                    $mat = $materiaNivel;
                }
                $ini = alu_minutos_de_hora_($c['inicio']);
                $fin = alu_minutos_de_hora_($c['fin']);
                if ($ini === null || $fin === null) continue;
                $esHoy = ((string)$c['dia'] === alu_dia_hoy_());
                $momento = 'semana';
                if ($esHoy) {
                    if ($ini - ALU_GRACIA_MIN <= $ahora && $ahora < $fin + ALU_GRACIA_MIN) $momento = 'curso';
                    elseif ($ini > $ahora) $momento = 'proxima';
                    else $momento = 'terminada';
                }
                $fila = ['dia'=>(string)$c['dia'],'inicio'=>(string)$c['inicio'],
                    'fin'=>(string)$c['fin'],'profesor'=>(string)$c['profesor'],
                    'materia'=>$mat,'momento'=>$momento,'hoy'=>$esHoy,
                    'ilustrativo'=>!isset($c['ilustrativo']) || (bool)$c['ilustrativo']];
                $semana[] = $fila;
                if ($esHoy) $clases[] = $fila;
            }
        }
        $hoyMarca = null;
        $stmt2 = $pdo->prepare(
            'SELECT estado, origen FROM asistencia
             WHERE fecha = :fecha AND periodo = :periodo
             AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos LIMIT 1'
        );
        $stmt2->execute([
            ':fecha' => $fecha, ':periodo' => $periodo,
            ':nivel' => $s['nivel'], ':grado' => $s['grado'],
            ':nombre' => $alumno['nombre'], ':apellidos' => $alumno['apellidos'],
        ]);
        $r = $stmt2->fetch();
        if ($r) $hoyMarca = ['estado' => $r['estado'], 'origen' => $r['origen'] ?? 'Manual'];
    } catch (Exception $e) {
        responder_error('No se pudo cargar tu horario de hoy.', 500);
    }
    responder_json([
        'ok' => true,
        'fecha' => $fecha,
        'dia' => alu_dia_hoy_(),
        'clases' => $clases,
        'semana' => $semana,
        'ilustrativo' => true,
        'hoy' => $hoyMarca,
    ]);
}

/* ==================== subir_foto (POST multipart, sesión de alumno) ==================== */
/* Fase 28: el alumno sube SU foto desde su panel (una de las dos
   formas acordadas con Josué; la otra es el maestro desde
   Administrar alumnos). Llega como multipart/form-data con el campo
   `foto` (no JSON: es un archivo). La sesión es por alumno_id, así
   que cambiar la foto NO cierra su sesión ni la rompe. Devuelve la
   URL del proxy para que el frente la muestre al momento. */
if ($accion === 'subir_foto' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = alu_exigir_();
    bloquear_si_vista_previa_('cambiar la foto del alumno');
    list($errorFoto, $extFoto) = foto_validar_($_FILES['foto'] ?? null);
    if ($errorFoto !== null) {
        responder_error($errorFoto, 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, foto FROM cuentas_alumno WHERE alumno_id = :a LIMIT 1'
        );
        $stmt->execute([':a' => $s['alumno_id']]);
        $cuenta = $stmt->fetch();
        if (!$cuenta) {
            responder_error('Tu cuenta no existe. Pídele a tu maestro que la revise.', 404);
        }
        $viejo = (string)($cuenta['foto'] ?? '');
        $nuevo = foto_guardar_($_FILES['foto'], $extFoto, $viejo);
        $pdo->prepare('UPDATE cuentas_alumno SET foto = :f WHERE id = :id')
            ->execute([':f' => $nuevo, ':id' => (int)$cuenta['id']]);
    } catch (Exception $e) {
        responder_error('No se pudo guardar tu foto. Inténtalo de nuevo.', 500);
    }
    responder_json(['ok' => true, 'foto' => foto_url_('alumno', (int)$cuenta['id'])]);
}

/* ==================== quitar_foto (POST, sesión de alumno) ==================== */
/* Fase 28: el alumno quita SU foto (vuelve al avatar de iniciales).
   Borra el archivo del disco y pone la columna en NULL. */
if ($accion === 'quitar_foto' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = alu_exigir_();
    bloquear_si_vista_previa_('quitar la foto del alumno');
    try {
        $stmt = $pdo->prepare(
            'SELECT id, foto FROM cuentas_alumno WHERE alumno_id = :a LIMIT 1'
        );
        $stmt->execute([':a' => $s['alumno_id']]);
        $cuenta = $stmt->fetch();
        if (!$cuenta) {
            responder_error('Tu cuenta no existe. Pídele a tu maestro que la revise.', 404);
        }
        $viejo = (string)($cuenta['foto'] ?? '');
        $pdo->prepare('UPDATE cuentas_alumno SET foto = NULL WHERE id = :id')
            ->execute([':id' => (int)$cuenta['id']]);
        if ($viejo !== '') foto_borrar_($viejo);
    } catch (Exception $e) {
        responder_error('No se pudo quitar tu foto. Inténtalo de nuevo.', 500);
    }
    responder_json(['ok' => true, 'foto' => null]);
}

/* ==================== mi_cuenta (GET, sesión de alumno) ==================== */
/* Fase 64 (#5): datos mínimos de SU cuenta. En vista previa NO se
   devuelven correo ni usuario. Nunca hash, foto ni fechas internas. */
if ($accion === 'mi_cuenta' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = alu_exigir_();
    $previa = !empty($s['vista_previa']);
    try {
        $alumno = alu_alumno_para_sesion_($pdo, $s);
        if (!$alumno) responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        $stmt = $pdo->prepare('SELECT correo, usuario, estado, activo FROM cuentas_alumno WHERE alumno_id = :a LIMIT 1');
        $stmt->execute([':a' => $s['alumno_id']]);
        $cuenta = $stmt->fetch();
    } catch (Exception $e) {
        responder_error('No se pudieron cargar los datos de tu cuenta.', 500);
    }
    responder_json([
        'ok' => true,
        'nombre_mostrar' => $alumno['nombre'] . ' ' . $alumno['apellidos'],
        'nivel' => $alumno['nivel'],
        'grado' => $alumno['grado'],
        'tiene_cuenta' => $cuenta !== false,
        'correo' => (!$previa && $cuenta) ? $cuenta['correo'] : null,
        'usuario' => (!$previa && $cuenta) ? $cuenta['usuario'] : null,
        'estado' => $cuenta ? $cuenta['estado'] : null,
        'activo' => $cuenta ? (int)$cuenta['activo'] : null,
        'vista_previa' => $previa,
    ]);
}

/* ==================== cambiar_contrasena (POST, sesión de alumno) ==================== */
/* Fase 64 (#6): exige actual, limita a 5 fallos/15 min, audita sin
   secretos e incrementa sesion_version para invalidar otros
   dispositivos. Esta sesión se regenera y sigue abierta. */
if ($accion === 'cambiar_contrasena' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = alu_exigir_();
    bloquear_si_vista_previa_('cambiar la contraseña del alumno');
    $datos = alu_leer_json();
    $actual = (string)($datos['actual'] ?? '');
    $nueva = (string)($datos['nueva'] ?? '');
    $confirmar = (string)($datos['confirmar'] ?? '');
    if ($actual === '' || $nueva === '' || $confirmar === '') responder_error('Escribe tu contraseña actual y la nueva (dos veces).', 400);
    if (strlen($nueva) < 6) responder_error('La contraseña nueva debe tener al menos 6 caracteres.', 400);
    if ($nueva !== $confirmar) responder_error('La contraseña nueva y su confirmación no coinciden.', 400);
    if ($nueva === $actual) responder_error('La contraseña nueva es igual a la actual. Elige otra.', 400);
    try {
        $stmt = $pdo->prepare('SELECT id, contrasena_hash, estado, activo, sesion_version FROM cuentas_alumno WHERE alumno_id = :a LIMIT 1');
        $stmt->execute([':a' => $s['alumno_id']]);
        $cuenta = $stmt->fetch();
        if (!$cuenta) responder_error('Tu cuenta no existe. Pídele a tu maestro que la revise.', 404);
        if ((string)$cuenta['estado'] !== 'aprobado' || (int)$cuenta['activo'] !== 1) responder_error('Tu cuenta no está activa. Pídele a tu maestro que la revise.', 403);
        $cuentaId = (int)$cuenta['id'];
        $stmt = $pdo->prepare('SELECT intentos, bloqueado_hasta, (bloqueado_hasta IS NOT NULL AND bloqueado_hasta > NOW()) AS bloqueado FROM cuentas_alumno_cambio_intentos WHERE cuenta_id = :id LIMIT 1');
        $stmt->execute([':id' => $cuentaId]);
        $intentos = $stmt->fetch();
        if ($intentos && (int)$intentos['bloqueado'] === 1) {
            responder_error('Demasiados intentos. Espera 15 minutos o pide ayuda a tu maestro.', 429);
        }
        if (!hash_equals(strtolower((string)$cuenta['contrasena_hash']), hash('sha256', $actual))) {
            $fallos = $intentos ? (int)$intentos['intentos'] + 1 : 1;
            if ($fallos >= 5) {
                $pdo->prepare('INSERT INTO cuentas_alumno_cambio_intentos (cuenta_id, intentos, bloqueado_hasta) VALUES (:id, 0, DATE_ADD(NOW(), INTERVAL 15 MINUTE)) ON DUPLICATE KEY UPDATE intentos = 0, bloqueado_hasta = DATE_ADD(NOW(), INTERVAL 15 MINUTE)')
                    ->execute([':id' => $cuentaId]);
                $pdo->prepare('INSERT INTO cuentas_alumno_audit (alumno_id, cuenta_id, actor, accion, detalle) VALUES (:a, :c, :actor, :accion, :detalle)')
                    ->execute([':a' => (int)$s['alumno_id'], ':c' => $cuentaId, ':actor' => 'alumno', ':accion' => 'cambio_contrasena_bloqueado', ':detalle' => '5 intentos fallidos']);
                responder_error('Demasiados intentos. Espera 15 minutos o pide ayuda a tu maestro.', 429);
            }
            $pdo->prepare('INSERT INTO cuentas_alumno_cambio_intentos (cuenta_id, intentos, bloqueado_hasta) VALUES (:id, :n, NULL) ON DUPLICATE KEY UPDATE intentos = :n2, bloqueado_hasta = NULL')
                ->execute([':id' => $cuentaId, ':n' => $fallos, ':n2' => $fallos]);
            responder_error('Tu contraseña actual no es correcta. Revísala e inténtalo de nuevo.', 401);
        }
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE cuentas_alumno SET contrasena_hash = :h, sesion_version = sesion_version + 1 WHERE id = :id')
            ->execute([':h' => hash('sha256', $nueva), ':id' => $cuentaId]);
        $pdo->prepare('DELETE FROM cuentas_alumno_cambio_intentos WHERE cuenta_id = :id')->execute([':id' => $cuentaId]);
        $pdo->prepare('INSERT INTO cuentas_alumno_audit (alumno_id, cuenta_id, actor, accion, detalle) VALUES (:a, :c, :actor, :accion, :detalle)')
            ->execute([':a' => (int)$s['alumno_id'], ':c' => $cuentaId, ':actor' => 'alumno', ':accion' => 'cambio_contrasena', ':detalle' => 'Sesiones de otros dispositivos invalidadas']);
        $pdo->commit();
        $nuevaVersion = (int)$cuenta['sesion_version'] + 1;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo cambiar tu contraseña. Inténtalo de nuevo.', 500);
    }
    sesion_iniciar();
    session_regenerate_id(true);
    $_SESSION['alumno_sesion_version'] = $nuevaVersion;
    session_write_close();
    responder_json(['ok' => true, 'mensaje' => 'Tu contraseña se cambió. Úsala la próxima vez que entres. Las sesiones en otros dispositivos se cerraron.']);
}

/* Una acción pública o de alumno con el método equivocado se rechaza
   aquí, con 405, antes del control de sesión de maestro: si no, un
   GET a «entrar» (que solo acepta POST) devolvería un error de sesión
   de maestro engañoso. Solo llega aquí si el método no era el suyo,
   porque el bloque correcto ya respondió arriba. */
if ($accion === 'roster' || $accion === 'registrar'
    || $accion === 'entrar' || $accion === 'salir'
    || $accion === 'hoy' || $accion === 'registrar_asistencia'
    || $accion === 'companeros' || $accion === 'resumen_asistencia'
    || $accion === 'historial_asistencia' || $accion === 'horario_dia'
    || $accion === 'subir_foto' || $accion === 'quitar_foto'
    || $accion === 'mi_cuenta' || $accion === 'cambiar_contrasena') {
    responder_error('Esa acción no acepta este método.', 405);
}

/* ==================== Acciones del maestro ==================== */
/* A partir de aquí, todo exige sesión de maestro (cualquier maestro,
   como el alta y la baja de alumnos; NO solo master). */
exigir_login();

/* Lista de cuentas para el panel del maestro (pendientes + cuentas).
   NUNCA se selecciona contrasena_hash. */
function alu_listar_($pdo) {
    $stmt = $pdo->query(
        'SELECT ca.id, ca.alumno_id, ca.correo, ca.usuario, ca.estado, ca.activo,
                ca.foto, ca.creado_en, a.nombre, a.apellidos, a.nivel, a.grado, a.activo AS alumno_activo
         FROM cuentas_alumno ca
         JOIN alumnos a ON a.id = ca.alumno_id
         ORDER BY ca.estado, a.apellidos, a.nombre'
    );
    $pendientes = [];
    $cuentas = [];
    foreach ($stmt->fetchAll() as $c) {
        $fila = [
            'id' => (int)$c['id'],
            'alumno_id' => (int)$c['alumno_id'],
            'nombre' => (string)$c['apellidos'] . ' ' . (string)$c['nombre'],
            'nivel' => (string)$c['nivel'],
            'grado' => (string)$c['grado'],
            'correo' => $c['correo'] !== null ? (string)$c['correo'] : null,
            'usuario' => $c['usuario'] !== null ? (string)$c['usuario'] : null,
            'estado' => (string)$c['estado'],
            'activo' => (int)$c['activo'] === 1,
            'alumno_activo' => (int)$c['alumno_activo'] === 1,
            /* Fase 28: la foto del alumno (URL del proxy) o null:
               el frente muestra el avatar de iniciales si no hay. */
            'foto' => !empty($c['foto']) ? foto_url_('alumno', (int)$c['id']) : null,
            'creado_en' => (string)$c['creado_en'],
        ];
        if ($c['estado'] === 'pendiente') $pendientes[] = $fila;
        else $cuentas[] = $fila;
    }
    /* Fase 48: alumnos activos SIN cuenta, para la tabla de
       Administrar alumnos y su filtro «Sin cuenta» (aditivo: las
       claves pendientes/cuentas no cambian). Solo activos, igual
       que los candidatos del formulario de creación. */
    $sinCuenta = [];
    $stmtS = $pdo->query(
        'SELECT a.id, a.nombre, a.apellidos, a.nivel, a.grado, a.activo AS alumno_activo
         FROM alumnos a
         WHERE a.activo = 1
           AND NOT EXISTS (SELECT 1 FROM cuentas_alumno ca WHERE ca.alumno_id = a.id)
         ORDER BY a.apellidos, a.nombre'
    );
    foreach ($stmtS->fetchAll() as $a) {
        $sinCuenta[] = [
            'alumno_id' => (int)$a['id'],
            'nombre' => (string)$a['apellidos'] . ' ' . (string)$a['nombre'],
            'nivel' => (string)$a['nivel'],
            'grado' => (string)$a['grado'],
            'correo' => null,
            'usuario' => null,
            'estado' => 'sin-cuenta',
            'activo' => false,
            'alumno_activo' => (int)$a['alumno_activo'] === 1,
            'foto' => null,
        ];
    }
    return ['pendientes' => $pendientes, 'cuentas' => $cuentas, 'sin_cuenta' => $sinCuenta];
}

/* ==================== listar (GET, maestro) ==================== */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $listas = alu_listar_($pdo);
    } catch (Exception $e) {
        responder_error('No se pudo leer la lista de cuentas.', 500);
    }
    responder_json([
        'ok' => true,
        'pendientes' => $listas['pendientes'],
        'cuentas' => $listas['cuentas'],
        'total_pendientes' => count($listas['pendientes']),
        'total_cuentas' => count($listas['cuentas']),
        'sin_cuenta' => $listas['sin_cuenta'],
        'total_sin_cuenta' => count($listas['sin_cuenta']),
    ]);
}

/* ==================== Vista previa «Ver como alumno» (Fase 49) ====================
   Solo maestro (exigir_login ya corrió arriba). Entrar pone la
   marca en la sesión DOCENTE; salir la limpia. No se crea sesión
   de alumno, no se tocan contraseñas y la sesión docente queda
   intacta al salir. El alumno puede estar de baja o sin cuenta:
   su panel se construye desde la ficha (tabla alumnos). */
if ($accion === 'vista_previa_entrar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $alumnoId = (int)($datos['alumno_id'] ?? 0);
    if ($alumnoId <= 0) responder_error('Falta el alumno a previsualizar.', 400);
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado, activo
             FROM alumnos WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $alumnoId]);
        $a = $stmt->fetch();
    } catch (Exception $e) {
        responder_error('No se pudo abrir la vista previa.', 500);
    }
    if (!$a) responder_error('Ese alumno no existe en la lista.', 404);
    sesion_iniciar();
    $_SESSION['vista_previa_alumno_id'] = (int)$a['id'];
    session_write_close();
    responder_json([
        'ok' => true,
        'vista_previa' => true,
        'alumno_id' => (int)$a['id'],
        'nombre' => (string)$a['apellidos'] . ' ' . (string)$a['nombre'],
        'nombre_mostrar' => (string)$a['nombre'] . ' ' . (string)$a['apellidos'],
        'nivel' => (string)$a['nivel'],
        'grado' => (string)$a['grado'],
        'activo' => (int)$a['activo'] === 1,
    ]);
}

if ($accion === 'vista_previa_salir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    sesion_iniciar();
    unset($_SESSION['vista_previa_alumno_id']);
    session_write_close();
    responder_json(['ok' => true, 'vista_previa' => false]);
}

if ($accion === 'vista_previa_estado' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $previa = vista_previa_datos_($pdo);
    if ($previa === null) {
        responder_json(['ok' => true, 'vista_previa' => false]);
    }
    responder_json([
        'ok' => true,
        'vista_previa' => true,
        'alumno_id' => $previa['alumno_id'],
        'nombre' => $previa['nombre'],
        'nombre_mostrar' => $previa['nombre_mostrar'],
        'nivel' => $previa['nivel'],
        'grado' => $previa['grado'],
        'activo' => $previa['activo'],
    ]);
}

/* ==================== subir_foto_cuenta (POST multipart, maestro) ==================== */
/* Fase 28: el maestro sube la foto de UN alumno (la segunda de las
   dos formas acordadas con Josué; la otra es el alumno desde su
   panel). Llega como multipart/form-data con el campo `foto` y el
   `id` de la cuenta en $_POST (no JSON: es un archivo). La foto
   anterior se borra al guardar la nueva. Devuelve la URL del proxy. */
if ($accion === 'subir_foto_cuenta' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la cuenta a la que va la foto.', 400);
    list($errorFoto, $extFoto) = foto_validar_($_FILES['foto'] ?? null);
    if ($errorFoto !== null) {
        responder_error($errorFoto, 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, foto FROM cuentas_alumno WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $cuenta = $stmt->fetch();
        if (!$cuenta) {
            responder_error('Esa cuenta no existe.', 404);
        }
        $viejo = (string)($cuenta['foto'] ?? '');
        $nuevo = foto_guardar_($_FILES['foto'], $extFoto, $viejo);
        $pdo->prepare('UPDATE cuentas_alumno SET foto = :f WHERE id = :id')
            ->execute([':f' => $nuevo, ':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo guardar la foto. Inténtalo de nuevo.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'foto' => foto_url_('alumno', $id)]);
}

/* ==================== quitar_foto_cuenta (POST, maestro) ==================== */
/* Fase 28: el maestro quita la foto de una cuenta (vuelve al avatar
   de iniciales). Borra el archivo del disco y pone la columna en NULL. */
if ($accion === 'quitar_foto_cuenta' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la cuenta a la que quitar la foto.', 400);
    try {
        $stmt = $pdo->prepare(
            'SELECT id, foto FROM cuentas_alumno WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $cuenta = $stmt->fetch();
        if (!$cuenta) {
            responder_error('Esa cuenta no existe.', 404);
        }
        $viejo = (string)($cuenta['foto'] ?? '');
        $pdo->prepare('UPDATE cuentas_alumno SET foto = NULL WHERE id = :id')
            ->execute([':id' => $id]);
        if ($viejo !== '') foto_borrar_($viejo);
    } catch (Exception $e) {
        responder_error('No se pudo quitar la foto. Inténtalo de nuevo.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'foto' => null]);
}

/* ==================== aprobar (POST, maestro) ==================== */
if ($accion === 'aprobar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la cuenta a aprobar.', 400);
    try {
        $stmt = $pdo->prepare(
            "SELECT id, estado FROM cuentas_alumno WHERE id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $c = $stmt->fetch();
        if (!$c) responder_error('Esa cuenta no existe.', 404);
        if ($c['estado'] !== 'pendiente') {
            responder_error('Esa cuenta ya no está pendiente.', 400);
        }
        $pdo->prepare("UPDATE cuentas_alumno SET estado = 'aprobado' WHERE id = :id")
            ->execute([':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo aprobar la cuenta.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'estado' => 'aprobado']);
}

/* ==================== rechazar (POST, maestro) ==================== */
if ($accion === 'rechazar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la cuenta a rechazar.', 400);
    try {
        $stmt = $pdo->prepare(
            "SELECT id, estado FROM cuentas_alumno WHERE id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $c = $stmt->fetch();
        if (!$c) responder_error('Esa cuenta no existe.', 404);
        if ($c['estado'] !== 'pendiente') {
            responder_error('Esa cuenta ya no está pendiente.', 400);
        }
        /* Rechazar borra solo la solicitud pendiente: no es un dato
           migrado ni una cuenta aprobada. Así el alumno real puede
           registrarse de nuevo o el maestro le crea la cuenta. */
        $pdo->prepare('DELETE FROM cuentas_alumno WHERE id = :id')
            ->execute([':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo rechazar la cuenta.', 500);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== crear (POST, maestro) ==================== */
if ($accion === 'crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $alumno_id = (int)($datos['alumno_id'] ?? 0);
    $usuario = trim((string)($datos['usuario'] ?? ''));
    $correo = trim((string)($datos['correo'] ?? ''));
    $contrasena = (string)($datos['contrasena'] ?? '');
    $confirmar = (string)($datos['confirmar'] ?? '');
    if ($alumno_id <= 0 || $usuario === '' || $contrasena === '' || $confirmar === '') {
        responder_error('Faltan datos: elige al alumno y escribe su usuario y su contraseña (dos veces).', 400);
    }
    if (!alu_usuario_valido_($usuario)) {
        responder_error('El usuario solo puede tener letras, números, punto, guion y guion bajo, sin espacios.', 400);
    }
    if (strlen($usuario) < 3 || strlen($usuario) > 60) {
        responder_error('El usuario debe tener entre 3 y 60 caracteres.', 400);
    }
    if ($correo !== '' && !alu_correo_valido_($correo)) {
        responder_error('Ese correo no se ve válido. Revísalo o déjalo vacío.', 400);
    }
    if (strlen($contrasena) < 6) {
        responder_error('La contraseña debe tener al menos 6 caracteres.', 400);
    }
    if ($contrasena !== $confirmar) {
        responder_error('La contraseña y su confirmación no coinciden.', 400);
    }
    try {
        $alumno = alu_alumno_($pdo, $alumno_id);
        if (!$alumno) {
            responder_error('Ese alumno no existe en la lista.', 404);
        }
        if (alu_cuenta_de_alumno_($pdo, $alumno_id)) {
            responder_error('Ese alumno ya tiene una cuenta.', 409);
        }
        $stmt = $pdo->prepare(
            'SELECT id FROM cuentas_alumno WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
        );
        $stmt->execute([':u' => $usuario]);
        if ($stmt->fetch() !== false) {
            responder_error('Ese usuario ya está en uso. Elige otro.', 409);
        }
        if ($correo !== '') {
            $stmt = $pdo->prepare(
                'SELECT id FROM cuentas_alumno WHERE LOWER(correo) = LOWER(:c) LIMIT 1'
            );
            $stmt->execute([':c' => $correo]);
            if ($stmt->fetch() !== false) {
                responder_error('Ese correo ya está registrado con otra cuenta.', 409);
            }
        }
        $hash = hash('sha256', $contrasena);
        $stmt = $pdo->prepare(
            "INSERT INTO cuentas_alumno (alumno_id, correo, usuario, contrasena_hash, estado, activo)
             VALUES (:a, :c, :u, :h, 'aprobado', 1)"
        );
        $stmt->execute([
            ':a' => $alumno_id,
            ':c' => $correo !== '' ? $correo : null,
            ':u' => $usuario,
            ':h' => $hash,
        ]);
        $id = (int)$pdo->lastInsertId();
    } catch (Exception $e) {
        if (isset($stmt) && $e->getCode() === '23000') {
            responder_error('Ese alumno, usuario o correo ya tiene una cuenta.', 409);
        }
        responder_error('No se pudo crear la cuenta.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'estado' => 'aprobado']);
}

/* ==================== restaurar (POST, maestro) ==================== */
if ($accion === 'restaurar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    $contrasena = (string)($datos['contrasena'] ?? '');
    $confirmar = (string)($datos['confirmar'] ?? '');
    if ($id <= 0 || $contrasena === '' || $confirmar === '') {
        responder_error('Faltan datos: escribe la contraseña nueva (dos veces).', 400);
    }
    if (strlen($contrasena) < 6) {
        responder_error('La contraseña debe tener al menos 6 caracteres.', 400);
    }
    if ($contrasena !== $confirmar) {
        responder_error('La contraseña y su confirmación no coinciden.', 400);
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT id FROM cuentas_alumno WHERE id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch()) {
            responder_error('Esa cuenta no existe.', 404);
        }
        /* Mismo método que el login: SHA-256 hexadecimal. La
           contraseña nueva NUNCA se devuelve en la respuesta: el
           maestro ya la escribió (o la generó en el frente) y el
           frente la muestra una sola vez. */
        $hash = hash('sha256', $contrasena);
        $pdo->prepare('UPDATE cuentas_alumno SET contrasena_hash = :h, sesion_version = sesion_version + 1 WHERE id = :id')
            ->execute([':h' => $hash, ':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo restaurar la contraseña.', 500);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== cambiar_estado (POST, maestro) ==================== */
if ($accion === 'cambiar_estado' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    $activo = (int)($datos['activo'] ?? 0) === 1 ? 1 : 0;
    if ($id <= 0) responder_error('Falta la cuenta a cambiar.', 400);
    try {
        $stmt = $pdo->prepare(
            "SELECT id FROM cuentas_alumno WHERE id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch()) {
            responder_error('Esa cuenta no existe.', 404);
        }
        $pdo->prepare('UPDATE cuentas_alumno SET activo = :a WHERE id = :id')
            ->execute([':a' => $activo, ':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo cambiar el estado de la cuenta.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'activo' => $activo === 1]);
}

/* ==================== editar (POST, maestro) ==================== */
/* Cambia el correo y el usuario de una cuenta ya creada. Al menos uno
   de los dos debe quedar (vacío = quitarlo): sin identificador el
   alumno no podría entrar. NO toca el alumno del roster, ni la
   contraseña, ni el estado de aprobación, ni si está activa. Como la
   sesión del alumno se guarda por id de cuenta (alumno_id), un alumno
   que ya entró sigue dentro con sus datos nuevos. */
if ($accion === 'editar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    $correo = trim((string)($datos['correo'] ?? ''));
    $usuario = trim((string)($datos['usuario'] ?? ''));
    if ($id <= 0) responder_error('Falta la cuenta a editar.', 400);
    if ($correo === '' && $usuario === '') {
        responder_error('La cuenta necesita al menos un correo o un usuario para entrar.', 400);
    }
    if ($correo !== '') {
        if (!alu_correo_valido_($correo)) {
            responder_error('Ese correo no se ve válido. Revísalo o déjalo vacío.', 400);
        }
        if (strlen($correo) > 120) {
            responder_error('El correo es muy largo (máximo 120 caracteres).', 400);
        }
    }
    if ($usuario !== '') {
        if (!alu_usuario_valido_($usuario)) {
            responder_error('El usuario solo puede tener letras, números, punto, guion y guion bajo, sin espacios.', 400);
        }
        if (strlen($usuario) < 3 || strlen($usuario) > 60) {
            responder_error('El usuario debe tener entre 3 y 60 caracteres.', 400);
        }
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT id FROM cuentas_alumno WHERE id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch()) {
            responder_error('Esa cuenta no existe.', 404);
        }
        if ($correo !== '') {
            $stmt = $pdo->prepare(
                'SELECT id FROM cuentas_alumno WHERE LOWER(correo) = LOWER(:c) AND id <> :id LIMIT 1'
            );
            $stmt->execute([':c' => $correo, ':id' => $id]);
            if ($stmt->fetch() !== false) {
                responder_error('Ese correo ya está registrado con otra cuenta.', 409);
            }
        }
        if ($usuario !== '') {
            $stmt = $pdo->prepare(
                'SELECT id FROM cuentas_alumno WHERE LOWER(usuario) = LOWER(:u) AND id <> :id LIMIT 1'
            );
            $stmt->execute([':u' => $usuario, ':id' => $id]);
            if ($stmt->fetch() !== false) {
                responder_error('Ese usuario ya está en uso. Elige otro.', 409);
            }
        }
        $pdo->prepare(
            'UPDATE cuentas_alumno SET correo = :c, usuario = :u WHERE id = :id'
        )->execute([
            ':c' => $correo !== '' ? $correo : null,
            ':u' => $usuario !== '' ? $usuario : null,
            ':id' => $id,
        ]);
    } catch (Exception $e) {
        if (isset($stmt) && $e->getCode() === '23000') {
            responder_error('Ese correo o usuario ya está en uso por otra cuenta.', 409);
        }
        responder_error('No se pudo editar la cuenta.', 500);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== eliminar (POST, maestro) ==================== */
/* Borra SOLO la fila de cuentas_alumno: el acceso del alumno. JAMÁS
   toca la fila del alumno en `alumnos` ni su asistencia,
   calificaciones u observaciones. Tras borrarla, el alumno queda sin
   cuenta y puede registrarse de nuevo (registrar solo exige que no
   haya cuenta para ese alumno). */
if ($accion === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la cuenta a eliminar.', 400);
    try {
        $stmt = $pdo->prepare(
            "SELECT id FROM cuentas_alumno WHERE id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch()) {
            responder_error('Esa cuenta no existe.', 404);
        }
        $pdo->prepare('DELETE FROM cuentas_alumno WHERE id = :id')
            ->execute([':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo eliminar la cuenta.', 500);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== candidatos (GET, maestro) ==================== */
/* Alumnos activos del grupo SIN cuenta (para crear cuentas directas).
   Sin nivel y grado no devuelve nombres. */
if ($accion === 'candidatos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    try {
        $alumnos = [];
        if ($nivel !== '' && $grado !== '') {
            $stmt = $pdo->prepare(
                'SELECT a.id, a.nombre, a.apellidos FROM alumnos a
                 WHERE a.nivel = :nivel AND a.grado = :grado AND a.activo = 1
                 AND NOT EXISTS (SELECT 1 FROM cuentas_alumno ca WHERE ca.alumno_id = a.id)
                 ORDER BY a.apellidos, a.nombre'
            );
            $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
            $alumnos = $stmt->fetchAll();
        }
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos WHERE activo = 1 ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        $grados = [];
        if ($nivel !== '') {
            $stmtG = $pdo->prepare(
                'SELECT DISTINCT grado FROM alumnos WHERE nivel = :nivel AND activo = 1 ORDER BY grado'
            );
            $stmtG->execute([':nivel' => $nivel]);
            $grados = $stmtG->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (Exception $e) {
        responder_error('No se pudo leer la lista de alumnos.', 500);
    }
    $salida = [];
    foreach ($alumnos as $a) {
        $salida[] = [
            'id' => (int)$a['id'],
            'nombre' => (string)$a['nombre'],
            'apellidos' => (string)$a['apellidos'],
        ];
    }
    responder_json([
        'ok' => true, 'total' => count($salida), 'alumnos' => $salida,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados],
    ]);
}

responder_error('Acción no válida.', 400);

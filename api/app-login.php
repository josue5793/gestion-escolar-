<?php
/* =========================================================================
   api/app-login.php — Gestión Escolar (Fase 55, login nativo de la app;
   Fase 56: la respuesta trae los mismos campos que los logins web
   —docente usuario/nombre/rol, alumno nombre/nombre_mostrar/nivel/
   grado— porque la SPA decide panel vs login desde sessionStorage
   (gescolar_sesion / gescolar_sesion_alumno), no desde la cookie PHP:
   sin esos campos la app no podía sembrar sessionStorage y tras el
   login nativo volvía a mostrar el login web, bug 12 dic 2026)

   Endpoint ADITIVO para la primera pantalla nativa de la app Android
   (v1.5): un solo POST JSON {usuario, contrasena} que valida primero
   como DOCENTE (tabla `usuarios`) y, si no coincide, como ALUMNO
   (cuentas_alumno + alumnos, espejo de la acción `entrar` de
   api/cuentas-alumno.php). Crea la MISMA sesión PHP que los logins
   existentes, así que el panel web de la WebView entra directo con la
   cookie de sesión que queda en la WebView.

   Por qué existe y no se reutiliza api/login.php: ese archivo no está
   en la base local de trabajo (solo en el servidor) y, según el GOAL
   de la app, solo valida docentes. La pantalla nativa es única para
   docentes y alumnos (como el login web con dos espacios), así que
   este endpoint unifica ambas validaciones sin tocar los existentes.

   Inferencia documentada (api/login.php no está en la base local):
   - Tabla `usuarios`: usuario, contrasena_hash (SHA-256 hex minúscula,
     hash('sha256', $contrasena)), nombre, rol ('master'|'usuario'),
     activo. Verificado en api/usuarios.php (crear/listar/cambiar_estado
     y su cabecera: «la contraseña se guarda exactamente como en el
     login, Fase 1, api/login.php»).
   - Sesión docente: $_SESSION['usuario'|'nombre'|'rol'], verificado en
     auth.php sesion_actual().
   - Sesión alumno: $_SESSION['alumno_id'|'alumno_nombre'|'alumno_nivel'|
     'alumno_grado'], verificado en api/cuentas-alumno.php `entrar` y en
     auth.php sesion_alumno_efectiva_(). (El encargo decía
     alumno_id/nombre/nivel/grado en forma abreviada; se usan las claves
     reales del código.)
   - responder_json()/responder_error() y db() vienen de config.php vía
     auth.php, igual que en el resto de api/.

   SEGURIDAD:
   - Solo POST (otro método: 405). Respuesta siempre JSON, sin caché.
   - Mensaje genérico ÚNICO para credenciales malas («Usuario o correo,
     o contraseña, incorrectos.», 401): no revela si el usuario existe,
     si es docente o alumno, ni si la cuenta docente está desactivada.
     Solo tras una contraseña CORRECTA de alumno se espejan los mensajes
     ya existentes en `entrar` (registro pendiente / cuenta desactivada,
     403), igual que hace el login web hoy.
   - Comparación de hashes con hash_equals (también contra un hash
     señuelo cuando no hay fila, para no filtrar por tiempo).
   - Nunca se registra ni se devuelve la contraseña ni su hash.
   - Límite de intentos ADITIVO: tabla nueva `app_login_intentos`
     (IP + usuario enviado, en minúsculas). 5 fallos seguidos bloquean
     ese par 15 minutos (429 con mensaje claro, sin revelar si la cuenta
     existe). El contador se reinicia si el último fallo fue hace más de
     15 minutos y se borra al entrar bien. La IP es REMOTE_ADDR (no se
     confía en X-Forwarded-For, falsificable). En la escuela muchos
     comparten IP: el bloqueo es por par IP+usuario, así que no deja
     fuera a los demás; a cambio, alguien en la misma red podría
     bloquear 15 min a un usuario concreto fallando a propósito — se
     acepta por ser temporal y porque el login web sigue disponible.
   - Si la tabla de intentos no se puede crear/leer, el login sigue sin
     límite (fail-open SOLO del límite, nunca de la credencial): un
     fallo de esta tabla aditiva no debe dejar fuera a toda la escuela.
   - session_regenerate_id(true) al entrar (anti-fijación de sesión),
     se limpian las claves de la otra identidad y la marca de vista
     previa, y session_write_close() antes de responder (libera el
     bloqueo de archivo, patrón Fase 47c).
   - Vista previa «ver como alumno» activa: se bloquea igual que en
     `entrar` (bloquear_si_vista_previa_), para no pisar la sesión del
     maestro.
   - Consultas preparadas siempre; marcadores nombrados sin repetir
     (PDO nativo, lección Fase 21b: :id1/:id2).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

header('Cache-Control: no-store');

define('APP_LOGIN_MAX_FALLOS', 5);
define('APP_LOGIN_BLOQUEO_MIN', 15);
define('APP_LOGIN_MENSAJE_GENERICO',
    'Usuario o correo, o contraseña, incorrectos.');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_error('Método no permitido.', 405);
}

bloquear_si_vista_previa_('entrar desde la app');

$datos = json_decode(file_get_contents('php://input'), true);
if (!is_array($datos)) $datos = [];
$usuario = trim((string)($datos['usuario'] ?? ''));
$contrasena = (string)($datos['contrasena'] ?? '');
if ($usuario === '' || $contrasena === '') {
    responder_error('Escribe tu usuario o correo y tu contraseña.', 400);
}
if (mb_strlen($usuario) > 120 || strlen($contrasena) > 200) {
    /* Fuera de rango: mismo mensaje genérico, sin pistas. */
    responder_error(APP_LOGIN_MENSAJE_GENERICO, 401);
}

try {
    $pdo = db();
    alumno_sesion_version_asegurar_($pdo);
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* ==================== Límite de intentos (aditivo) ==================== */
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$claveUsuario = mb_strtolower($usuario);
$limiteDisponible = true;
try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS app_login_intentos ('
        . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
        . 'ip VARCHAR(45) NOT NULL, '
        . 'usuario VARCHAR(120) NOT NULL, '
        . 'intentos INT UNSIGNED NOT NULL DEFAULT 0, '
        . 'bloqueado_hasta DATETIME NULL, '
        . 'actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP '
        . 'ON UPDATE CURRENT_TIMESTAMP, '
        . 'PRIMARY KEY (id), '
        . 'UNIQUE KEY uk_app_login_ip_usuario (ip, usuario), '
        . 'KEY idx_app_login_actualizado (actualizado_en)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    /* Limpieza barata de filas viejas (índice por actualizado_en). */
    $pdo->exec(
        'DELETE FROM app_login_intentos '
        . 'WHERE actualizado_en < DATE_SUB(NOW(), INTERVAL 1 DAY)'
    );
    $stmt = $pdo->prepare(
        'SELECT intentos, bloqueado_hasta, '
        . 'TIMESTAMPDIFF(SECOND, actualizado_en, NOW()) AS hace_seg, '
        . 'TIMESTAMPDIFF(SECOND, NOW(), bloqueado_hasta) AS bloqueo_seg '
        . 'FROM app_login_intentos WHERE ip = :ip AND usuario = :u LIMIT 1'
    );
    $stmt->execute([':ip' => $ip, ':u' => $claveUsuario]);
    $filaIntentos = $stmt->fetch();
    if ($filaIntentos && (int)($filaIntentos['bloqueo_seg'] ?? 0) > 0) {
        $minutos = max(1, (int)ceil(((int)$filaIntentos['bloqueo_seg']) / 60));
        responder_error(
            'Demasiados intentos fallidos. Espera unos ' . $minutos
            . ' minuto' . ($minutos === 1 ? '' : 's')
            . ' e inténtalo de nuevo, o usa el inicio de sesión web.',
            429
        );
    }
} catch (Exception $e) {
    /* Fail-open solo del límite: la credencial se valida igual. */
    $limiteDisponible = false;
    $filaIntentos = null;
}

/* Registra un fallo; al llegar al máximo bloquea y reinicia contador. */
function app_login_registrar_fallo_($pdo, $ip, $claveUsuario, $filaIntentos) {
    try {
        $intentos = 1;
        if ($filaIntentos) {
            $hace = (int)($filaIntentos['hace_seg'] ?? 0);
            /* Fallos viejos no cuentan: ventana de 15 minutos. */
            $intentos = $hace > APP_LOGIN_BLOQUEO_MIN * 60
                ? 1
                : (int)$filaIntentos['intentos'] + 1;
        }
        if ($intentos >= APP_LOGIN_MAX_FALLOS) {
            $stmt = $pdo->prepare(
                'INSERT INTO app_login_intentos (ip, usuario, intentos, bloqueado_hasta) '
                . 'VALUES (:ip, :u, 0, DATE_ADD(NOW(), INTERVAL '
                . APP_LOGIN_BLOQUEO_MIN . ' MINUTE)) '
                . 'ON DUPLICATE KEY UPDATE intentos = 0, '
                . 'bloqueado_hasta = DATE_ADD(NOW(), INTERVAL '
                . APP_LOGIN_BLOQUEO_MIN . ' MINUTE)'
            );
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO app_login_intentos (ip, usuario, intentos, bloqueado_hasta) '
                . 'VALUES (:ip, :u, :n1, NULL) '
                . 'ON DUPLICATE KEY UPDATE intentos = :n2, bloqueado_hasta = NULL'
            );
            $stmt->bindValue(':n1', $intentos, PDO::PARAM_INT);
            $stmt->bindValue(':n2', $intentos, PDO::PARAM_INT);
        }
        $stmt->bindValue(':ip', $ip);
        $stmt->bindValue(':u', $claveUsuario);
        $stmt->execute();
    } catch (Exception $e) {
        /* Sin límite disponible: no se rompe el login por esto. */
    }
}

function app_login_limpiar_intentos_($pdo, $ip, $claveUsuario) {
    try {
        $stmt = $pdo->prepare(
            'DELETE FROM app_login_intentos WHERE ip = :ip AND usuario = :u'
        );
        $stmt->execute([':ip' => $ip, ':u' => $claveUsuario]);
    } catch (Exception $e) {
        /* Igual: un fallo aquí no invalida un login correcto. */
    }
}

$hashEnviado = hash('sha256', $contrasena);
/* Hash señuelo: comparar siempre, exista o no la fila. */
$hashSenuelo = hash('sha256', 'gestion-escolar-sin-cuenta');

/* ==================== 1) Docente (tabla usuarios) ==================== */
$docente = null;
try {
    $stmt = $pdo->prepare(
        'SELECT usuario, contrasena_hash, nombre, rol, activo '
        . 'FROM usuarios WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
    );
    $stmt->execute([':u' => $usuario]);
    $docente = $stmt->fetch() ?: null;
} catch (Exception $e) {
    responder_error('No se pudo revisar tu cuenta. Inténtalo de nuevo.', 500);
}
$hashDocente = $docente
    ? strtolower((string)$docente['contrasena_hash'])
    : $hashSenuelo;
if ($docente
        && hash_equals($hashDocente, $hashEnviado)
        && (int)$docente['activo'] === 1) {
    if ($limiteDisponible) {
        app_login_limpiar_intentos_($pdo, $ip, $claveUsuario);
    }
    sesion_iniciar();
    session_regenerate_id(true);
    unset($_SESSION['alumno_id'], $_SESSION['alumno_nombre'],
          $_SESSION['alumno_nivel'], $_SESSION['alumno_grado'],
          $_SESSION['vista_previa_alumno_id']);
    $_SESSION['usuario'] = (string)$docente['usuario'];
    $_SESSION['nombre'] = (string)$docente['nombre'];
    $_SESSION['rol'] = (string)$docente['rol'];
    session_write_close();
    responder_json([
        'ok' => true,
        'tipo' => 'docente',
        /* Fase 56: mismos campos que api/login.php; la app siembra
           sessionStorage gescolar_sesion {usuario,nombre,rol}. */
        'usuario' => (string)$docente['usuario'],
        'nombre' => (string)$docente['nombre'],
        'rol' => (string)$docente['rol'],
    ]);
}
/* Docente inexistente, clave distinta o cuenta desactivada: se sigue
   con alumno sin revelar nada (mensaje genérico al final si tampoco). */
if (!$docente) {
    hash_equals($hashSenuelo, $hashEnviado);
}

/* ==================== 2) Alumno (espejo de `entrar`) ==================== */
try {
    $stmt = $pdo->prepare(
        'SELECT ca.id, ca.alumno_id, ca.correo, ca.usuario, ca.contrasena_hash, '
        . 'ca.estado, ca.activo, ca.sesion_version, a.nombre, a.apellidos, a.nivel, a.grado, '
        . 'a.activo AS alumno_activo '
        . 'FROM cuentas_alumno ca '
        . 'JOIN alumnos a ON a.id = ca.alumno_id '
        . 'WHERE (ca.correo IS NOT NULL AND LOWER(ca.correo) = LOWER(:id1)) '
        . 'OR (ca.usuario IS NOT NULL AND LOWER(ca.usuario) = LOWER(:id2)) '
        . 'LIMIT 1'
    );
    $stmt->execute([':id1' => $usuario, ':id2' => $usuario]);
    $cuenta = $stmt->fetch() ?: null;
} catch (Exception $e) {
    responder_error('No se pudo revisar tu cuenta. Inténtalo de nuevo.', 500);
}
$hashAlumno = $cuenta
    ? strtolower((string)$cuenta['contrasena_hash'])
    : $hashSenuelo;
if (!$cuenta || !hash_equals($hashAlumno, $hashEnviado)) {
    if ($limiteDisponible) {
        app_login_registrar_fallo_($pdo, $ip, $claveUsuario, $filaIntentos);
    }
    responder_error(APP_LOGIN_MENSAJE_GENERICO, 401);
}
/* Contraseña correcta: mismos mensajes que `entrar` en el login web. */
if ((string)$cuenta['estado'] !== 'aprobado') {
    responder_error(
        'Tu registro todavía está pendiente. Pídele a tu maestro que lo apruebe.',
        403
    );
}
if ((int)$cuenta['activo'] !== 1 || (int)$cuenta['alumno_activo'] !== 1) {
    responder_error(
        'Tu cuenta está desactivada. Pídele a tu maestro que la reactive.',
        403
    );
}
if ($limiteDisponible) {
    app_login_limpiar_intentos_($pdo, $ip, $claveUsuario);
}
sesion_iniciar();
session_regenerate_id(true);
unset($_SESSION['usuario'], $_SESSION['nombre'], $_SESSION['rol'],
      $_SESSION['vista_previa_alumno_id']);
$_SESSION['alumno_id'] = (int)$cuenta['alumno_id'];
$_SESSION['alumno_nombre'] = $cuenta['apellidos'] . ' ' . $cuenta['nombre'];
$_SESSION['alumno_nivel'] = $cuenta['nivel'];
$_SESSION['alumno_grado'] = $cuenta['grado'];
$_SESSION['alumno_sesion_version'] = (int)($cuenta['sesion_version'] ?? 0);
session_write_close();
responder_json([
    'ok' => true,
    'tipo' => 'alumno',
    /* Fase 56: mismos campos que `entrar`; nombre = «Apellidos
       Nombre» como lo guarda aluSesionGuardar_ en sessionStorage
       gescolar_sesion_alumno {nombre,nivel,grado,vista_previa}. */
    'nombre' => $cuenta['apellidos'] . ' ' . $cuenta['nombre'],
    'nombre_mostrar' => $cuenta['nombre'] . ' ' . $cuenta['apellidos'],
    'nivel' => $cuenta['nivel'],
    'grado' => $cuenta['grado'],
]);

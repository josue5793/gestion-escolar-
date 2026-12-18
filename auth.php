<?php
/* =========================================================================
   auth.php — Gestión Escolar V 3.0 (Fase 1)
   Sesiones PHP y validación de acceso.

   Equivalente en PHP a sesionCrear_/validarSesion_ de AuthService.js
   (V 2.25): el login crea la sesión en el servidor y cada endpoint la
   valida antes de hacer nada. El usuario y el rol viven en la sesión
   del servidor, nunca se confían al cliente. La sesión dura 6 h.
   ========================================================================= */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/lib.php'; /* issue #3: helpers sin secretos */

/* Fase 35 (10 dic 2026): la hora de MySQL en hora de México. Las
   marcas de tiempo guardadas (creado_en con DEFAULT CURRENT_TIMESTAMP)
   salían ~2 h por detrás de la local porque el servidor de base de
   datos va en hora del Pacífico (UTC-8) y el
   date_default_timezone_set('America/Mexico_City') de config.php solo
   afecta a PHP, no a MySQL. Se fija la zona horaria de la sesión MySQL
   una sola vez por petición, aquí, porque auth.php lo carga cada
   endpoint de api/ (db() es singleton, así que el ajuste vale para
   toda la petición). Envoltorio try/catch: un fallo nunca rompe la
   petición; el endpoint pedirá su propia conexión como hoy.
   América/Mexico_City es UTC-6 todo el año desde que México abolió el
   horario de verano (2022), así que el desplazamiento fijo es estable.
   No se reescribe la historia: las filas existentes conservan sus
   marcas viejas; solo los registros nuevos salen en hora de México.
   DATE_SUB(NOW(), INTERVAL 7 DAY) y los CURDATE() pasan también a hora
   de México (ventana de la campana y de asistencia ±15 min). */
try {
    db()->exec("SET time_zone = '-06:00'");
} catch (Exception $e) {
    /* Sin ajuste de zona: se sigue con la hora del servidor. */
}

/* Arranca la sesión PHP (cookie solo-HTTP, SameSite Lax, segura en HTTPS). */
function sesion_iniciar() {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $segura = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 21600,          // 6 h, como el token de la V 2.25
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $segura,
    ]);
    session_start();
}

/* Devuelve ['usuario','nombre','rol'] de la sesión, o null si no hay.
   Fase 47c: tras leer se cierra la sesión (session_write_close) para
   liberar el bloqueo de archivo de PHP. Sin esto, cada petición
   retiene el bloqueo hasta terminar y las peticiones simultáneas del
   mismo maestro se forman en fila: en «Mis secuencias» conviven las
   listas de BD, Drive y periodo, y un guardado («Marcar realizada»)
   quedaba esperando detrás de la más lenta hasta agotar el tiempo
   límite del cliente, sin persistir ni avisar (verificaciones en
   vivo de las Fases 47 y 47b, 11 dic 2026). Quien necesite ESCRIBIR
   en la sesión (login, salir, refrescar grupo del alumno) llama a
   sesion_iniciar() antes, como ya hacen esos flujos. */
function sesion_actual() {
    sesion_iniciar();
    if (empty($_SESSION['usuario']) || empty($_SESSION['rol'])) {
        session_write_close();
        return null;
    }
    $actual = [
        'usuario' => $_SESSION['usuario'],
        'nombre'  => $_SESSION['nombre'] ?? $_SESSION['usuario'],
        'rol'     => $_SESSION['rol'],
    ];
    session_write_close();
    return $actual;
}

/* =========================================================================
   Fase 49: vista previa «Ver como alumno» (solo lectura).
   El maestro, desde la vista Alumnos, puede abrir el panel de un
   alumno tal como lo ve ese alumno. NO se crea sesión de alumno ni
   se tocan contraseñas: la sesión del MAESTRO lleva una marca
   (vista_previa_alumno_id) y los endpoints de lectura del alumno
   resuelven su identidad desde esa marca solo si la sesión docente
   es válida. La vista previa manda sobre una sesión real de alumno
   que pudiera existir en el mismo navegador: así ninguna escritura
   puede colarse como si fuera el alumno real mientras la banda de
   solo lectura está en pantalla. Toda escritura del alumno se
   bloquea en el servidor (bloquear_si_vista_previa_); no basta
   ocultar botones en el frente. Al salir se limpia la marca y la
   sesión docente sigue intacta.
   ========================================================================= */

/* ¿Hay vista previa activa? (sesión docente válida + marca).
   Lectura barata sin base de datos; libera el bloqueo (Fase 47c). */
function vista_previa_activa_() {
    sesion_iniciar();
    $activa = !empty($_SESSION['usuario']) && !empty($_SESSION['rol'])
        && !empty($_SESSION['vista_previa_alumno_id']);
    session_write_close();
    return $activa;
}

/* Datos del alumno en vista previa desde su ficha, o null si no hay
   vista previa (sin sesión docente, sin marca o ficha inexistente).
   Funciona también con alumno dado de baja o sin cuenta: el panel
   se construye desde la tabla alumnos, que es justo la ventaja de
   revisar antes de crearle la cuenta. */
function vista_previa_datos_($pdo) {
    sesion_iniciar();
    if (empty($_SESSION['usuario']) || empty($_SESSION['rol'])
        || empty($_SESSION['vista_previa_alumno_id'])) {
        session_write_close();
        return null;
    }
    $alumnoId = (int)$_SESSION['vista_previa_alumno_id'];
    session_write_close();
    if ($pdo === null || !($pdo instanceof PDO)) return null;
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado, activo
             FROM alumnos WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $alumnoId]);
        $a = $stmt->fetch();
    } catch (Exception $e) {
        return null;
    }
    if (!$a) return null;
    return [
        'alumno_id' => (int)$a['id'],
        'nombre' => (string)$a['apellidos'] . ' ' . (string)$a['nombre'],
        'nombre_mostrar' => (string)$a['nombre'] . ' ' . (string)$a['apellidos'],
        'nivel' => (string)$a['nivel'],
        'grado' => (string)$a['grado'],
        'activo' => (int)$a['activo'] === 1,
        'vista_previa' => true,
    ];
}

/* Identidad efectiva del alumno para los endpoints de su panel:
   la vista previa del maestro (si está activa) o la sesión real
   del alumno. Devuelve null si no hay ninguna. La clave
   vista_previa distingue el modo solo lectura. */
/* Fase 64: versión de sesión del alumno. Al cambiar/restaurar su
   contraseña se incrementa cuentas_alumno.sesion_version; las
   sesiones de otros dispositivos conservan la versión anterior y
   dejan de ser válidas en su siguiente petición. Columna aditiva. */
function alumno_sesion_version_asegurar_($pdo) {
    static $listo = false;
    if ($listo || $pdo === null || !($pdo instanceof PDO)) return;
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM cuentas_alumno LIKE "sesion_version"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE cuentas_alumno ADD COLUMN sesion_version INT UNSIGNED NOT NULL DEFAULT 0');
        }
        $listo = true;
    } catch (Exception $e) {
        /* Tabla aún inexistente o sin permiso: no romper la sesión. */
    }
}
function alumno_sesion_version_valida_($pdo) {
    if ($pdo === null || !($pdo instanceof PDO)) return true;
    sesion_iniciar();
    if (empty($_SESSION['alumno_id'])) { session_write_close(); return false; }
    $alumnoId = (int)$_SESSION['alumno_id'];
    $versionSesion = isset($_SESSION['alumno_sesion_version'])
        ? (int)$_SESSION['alumno_sesion_version'] : null;
    session_write_close();
    try {
        alumno_sesion_version_asegurar_($pdo);
        $stmt = $pdo->prepare('SELECT sesion_version FROM cuentas_alumno WHERE alumno_id = :id LIMIT 1');
        $stmt->execute([':id' => $alumnoId]);
        $f = $stmt->fetch();
        if (!$f) return true; /* Sin cuenta: lo revisa cada acción. */
        $versionActual = (int)$f['sesion_version'];
        if ($versionSesion === null && $versionActual === 0) {
            sesion_iniciar(); $_SESSION['alumno_sesion_version'] = 0; session_write_close();
            return true;
        }
        if ($versionSesion !== $versionActual) {
            sesion_iniciar();
            unset($_SESSION['alumno_id'], $_SESSION['alumno_nombre'],
                  $_SESSION['alumno_nivel'], $_SESSION['alumno_grado'],
                  $_SESSION['alumno_sesion_version']);
            session_write_close();
            return false;
        }
    } catch (Exception $e) {
        return true; /* Un fallo de lectura nunca expulsa al alumno. */
    }
    return true;
}

function sesion_alumno_efectiva_($pdo) {
    $previa = vista_previa_datos_($pdo);
    if ($previa !== null) return $previa;
    if (!alumno_sesion_version_valida_($pdo)) return null;
    sesion_alumno_refrescar_($pdo);
    sesion_iniciar();
    if (empty($_SESSION['alumno_id'])) {
        session_write_close();
        return null;
    }
    $actual = [
        'alumno_id' => (int)$_SESSION['alumno_id'],
        'nombre' => (string)($_SESSION['alumno_nombre'] ?? ''),
        'nivel' => (string)($_SESSION['alumno_nivel'] ?? ''),
        'grado' => (string)($_SESSION['alumno_grado'] ?? ''),
        'vista_previa' => false,
    ];
    session_write_close();
    return $actual;
}

/* Bloqueo de escritura en vista previa: mensaje claro y 403.
   $que es el infinitivo de la acción («enviar mensajes»). */
function bloquear_si_vista_previa_($que = 'hacer eso') {
    if (vista_previa_activa_()) {
        responder_error(
            'Vista previa: no se puede ' . $que
            . '. Sal de la vista previa para trabajar como maestro.',
            403
        );
    }
}

function sesion_es_master() {
    $s = sesion_actual();
    return $s !== null && $s['rol'] === 'master';
}

/* Fase 32: refresca nivel/grado de la sesión del alumno desde su
   ficha (tabla alumnos). La sesión los guarda desde el login
   (api/cuentas-alumno.php, acción `entrar`); si el maestro cambia
   el grupo del alumno (Fase 16) o lo promueve (Fase 32), la sesión
   quedaría con el grupo viejo hasta que el alumno salga y entre de
   nuevo. Un SELECT por clave primaria por petición es barato y deja
   a todos los endpoints del alumno (compañeros, calendario, clase
   de hoy, mensajes, fotos) con el grupo actual. Si la ficha ya no
   existe o está de baja, no se toca nada (eso lo revisa cada acción
   por su lado). Si no se puede leer, se sigue con la sesión como
   está: un fallo aquí nunca rompe la sesión. */
function sesion_alumno_refrescar_($pdo) {
    if ($pdo === null || !($pdo instanceof PDO)) return;
    sesion_iniciar();
    if (empty($_SESSION['alumno_id'])) return;
    try {
        $stmt = $pdo->prepare(
            'SELECT nivel, grado FROM alumnos WHERE id = :id AND activo = 1 LIMIT 1'
        );
        $stmt->execute([':id' => (int)$_SESSION['alumno_id']]);
        $f = $stmt->fetch();
        if ($f) {
            $_SESSION['alumno_nivel'] = (string)$f['nivel'];
            $_SESSION['alumno_grado'] = (string)$f['grado'];
        }
    } catch (Exception $e) {
        /* Sin refrescar: se sigue con la sesión como está. */
    }
    /* Fase 47c: liberar el bloqueo; $_SESSION sigue en memoria para
       quien lee en esta misma petición (alu_sesion_). */
    session_write_close();
}

/* Exige una sesión válida; si no la hay, responde 401 JSON y termina.
   $requiereMaster = true solo para acciones del master. */
function exigir_login($requiereMaster = false) {
    $s = sesion_actual();
    if ($s === null) {
        responder_error('Sesión inválida o expirada. Inicia sesión de nuevo.', 401);
    }
    if ($requiereMaster && $s['rol'] !== 'master') {
        responder_error('Solo el usuario master puede hacer eso.', 403);
    }
    return $s;
}

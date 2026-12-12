<?php
/* =========================================================================
   api/classroom-sync.php — Gestión Escolar V 3.0 (Fase 3, Sync con Classroom)
   Trae las notas de Google Classroom a la tabla MySQL `calificaciones`
   (upsert, sin borrar datos existentes).

   Equivalente en PHP a apiSincronizarCalificacionesDesdeClassroom y
   apiListarCursosClassroom (GradesService.js, V 2.2 / V 2.17):
   - Cursos: Courses.list con teacherId=me (solo los cursos del profesor).
   - Tareas: CourseWork.list del curso (id, título, maxPoints, estado).
   - Sync de UNA tarea: StudentSubmissions.list; la calificación es
     assignedGrade y, si no hay, draftGrade; se normaliza a 0-10
     (puntos / maxPoints * 10, 1 decimal, entre 0 y 10).
   - El alumno de Classroom se resuelve al roster por nombre completo
     ("nombre apellidos", sin distinguir mayúsculas); si no hay
     coincidencia se reporta en sinCoincidencia y NO se inventa.
   - Concepto = el título de la tarea en Classroom (siempre).
   - Upsert con la misma regla que califUpsertLote_ (V 2.17): la
     identidad es Periodo+Nivel+Grado+Nombre+Apellidos+Rasgo+Concepto
     (sin distinguir mayúsculas; la collation utf8mb4_unicode_ci ya
     es insensible). Si no existe se CREA; si existe con origen
     Classroom se ACTUALIZA; si existe con otro origen se OMITE
     (no se toca). Origen de lo que entra aquí: 'Classroom'.
   - Tras un sync exitoso se guarda el mapa Nivel+Grado -> curso en
     classroom_map (como apiGuardarMapaClassroom).

   Fase 15 — Temas de Classroom: cada tarea de Classroom pertenece
   a un tema (topic); en los cursos de Josué el tema ES el periodo
   («Segundo Trimestre», etc.). La acción `tareas` pide también los
   topics del curso (courses.topics.list) y adjunta a cada tarea su
   nombre de tema; `sincronizar` guarda ese nombre en la columna
   `tema` de calificaciones (insert y update). La columna se
   auto-asegura con SHOW COLUMNS (patrón Fase 7) y NO forma parte
   de la clave única: las filas viejas quedan con tema NULL
   («Sin tema») hasta que se re-sincronice su tarea.
   topics.list exige el scope classroom.topics.readonly: el token
   se re-autorizó el 8 dic 2026 con 9 scopes (los 8 de la Fase 4
   + topics.readonly). Si Google devuelve 403 al leer los temas,
   el tema queda como «Sin tema» y el sync sigue funcionando;
   solo falta el nombre del tema. Ver README Fase 15.

   Fase 15b — Mapa tema → trimestre y protección contra
   duplicados entre periodos: los temas son parciales y los
   periodos son trimestres; la preselección del periodo desde el
   tema usa el mapa de calPeriodoDeTema_() en
   js/app-classroom-sync.js (Primer Parcial → Primer Trimestre,
   etc.). Si una tarea ya tiene calificaciones bajo OTRO periodo,
   `sincronizar` NO escribe nada y avisa con el periodo y la
   cantidad: la clave única incluye el periodo y sincronizar bajo
   otro periodo duplicaría las filas. Josué decide si moverlas.

   AUTENTICACIÓN (sin Composer: InfinityFree no lo tiene):
   cURL directo a la Classroom REST API
   (https://classroom.googleapis.com/v1/...) con OAuth 2.0 por
   refresh token. El PHP guarda client_id, client_secret y
   refresh_token como constantes. El lugar recomendado es config.php
   (ver README para las 3 líneas exactas); aquí van como respaldo
   con placeholder y guarda defined(), para que si config.php ya
   las define, esas valgan. SIN valores reales en este archivo.
   Sin token configurado el endpoint devuelve un error claro
   («Falta configurar el acceso a Google Classroom») y NO un 500.

   Acciones (?accion=...), todas con sesión (exigir_login):
   - cursos (GET): cursos del profesor + mapa Nivel+Grado -> curso.
   - tareas (GET, ?cursoId=): coursework del curso.
   - filtros (GET, ?nivel=): niveles, grados (solo los del nivel si
     se pasa nivel), periodos y rasgos del nivel (esquemas_calificacion).
   - sincronizar (POST, JSON {cursoId, tareaId, periodo, nivel,
     grado, rasgo}): sincroniza UNA tarea. Devuelve creados,
     actualizados, omitidos, sinCalificacion, sinCoincidencia y errores.
   Solo con consultas preparadas (sin concatenar valores en el SQL).
   NINGÚN DELETE en este archivo.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

/* ---- Credenciales de Google (OAuth 2.0) ----
   Lugar recomendado: config.php (ver README). Si config.php las define,
   esas valen; si no, quedan estos placeholders y el endpoint avisa
   que falta configurar. NUNCA poner valores reales en este archivo
   si se va a compartir: config.php es el único lugar para los reales. */
if (!defined('GOOGLE_CLIENT_ID')) define('GOOGLE_CLIENT_ID', 'PON_AQUI_TU_CLIENT_ID_DE_GOOGLE');
if (!defined('GOOGLE_CLIENT_SECRET')) define('GOOGLE_CLIENT_SECRET', 'PON_AQUI_TU_CLIENT_SECRET_DE_GOOGLE');
if (!defined('GOOGLE_REFRESH_TOKEN')) define('GOOGLE_REFRESH_TOKEN', 'PON_AQUI_TU_REFRESH_TOKEN_DE_GOOGLE');

define('CLASSROOM_API_BASE', 'https://classroom.googleapis.com/v1');
define('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token');

/* Scopes mínimos de solo lectura que usa este sync (verificados contra
   la documentación oficial de Google Classroom API, 7 dic 2026):
   - classroom.courses.readonly: ver los cursos (listar cursos).
   - classroom.coursework.students.readonly: ver el coursework y las
     calificaciones de los alumnos (listar tareas y entregas).
   - classroom.rosters.readonly: ver los rosters (listar alumnos).
   El PUSH (acción enviar) necesita además el scope de ESCRITURA
   classroom.coursework.students, que SÍ está en el refresh token
   (Fase 4 y re-autorización del 8 dic 2026 con 9 scopes); el push
   nunca se ha probado en vivo. */
define('CLASSROOM_SCOPES', 'https://www.googleapis.com/auth/classroom.courses.readonly https://www.googleapis.com/auth/classroom.coursework.students.readonly https://www.googleapis.com/auth/classroom.rosters.readonly');

$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Columna `tema` (Fase 15): se agrega si falta (mismo patrón que
   pla_asegurar_columnas_mensual_() de la Fase 7: SHOW COLUMNS
   primero, sin tumbar la petición si falla). Las filas viejas
   quedan con tema NULL («Sin tema»); la clave única no se toca. */
function cal_asegurar_tema_($pdo) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM calificaciones LIKE "tema"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE calificaciones ADD COLUMN tema VARCHAR(120) NULL AFTER observacion');
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue sin la columna (el sync
           guarda con tema NULL); no tumbar la petición. */
    }
}
cal_asegurar_tema_($pdo);

/* Columna `activo` (Fase 17): se agrega si falta (mismo patrón que
   pla_asegurar_columnas_mensual_() de la Fase 7). Cada endpoint que
   lee `alumnos` con activo=1 asegura la columna por su cuenta, para
   que el primer acceso después de subir no falle aunque no haya
   pasado antes por api/alumnos.php. */
function sync_asegurar_activo_($pdo) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM alumnos LIKE "activo"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE alumnos ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1 AFTER grado');
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue; las consultas con
           activo=1 fallarán con error visible. */
    }
}
sync_asegurar_activo_($pdo);

/* ¿Están configuradas las credenciales de Google? (sin valores reales
   aquí: solo se detecta si siguen los placeholders). */
function classroom_configurado_() {
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_ID !== 'PON_AQUI_TU_CLIENT_ID_DE_GOOGLE'
        && GOOGLE_CLIENT_SECRET !== '' && GOOGLE_CLIENT_SECRET !== 'PON_AQUI_TU_CLIENT_SECRET_DE_GOOGLE'
        && GOOGLE_REFRESH_TOKEN !== '' && GOOGLE_REFRESH_TOKEN !== 'PON_AQUI_TU_REFRESH_TOKEN_DE_GOOGLE';
}

function classroom_exigir_configurado_() {
    if (!classroom_configurado_()) {
        responder_error('Falta configurar el acceso a Google Classroom. En config.php hay que poner el client_id, el client_secret y el refresh token de Google (los pasos están en el README de la Fase 3).', 400);
    }
}

/* Redondeo a 1 decimal, igual que califRedondear1_ en GradesService.js. */
function cal_redondear1_($n) {
    return round((float)$n * 10) / 10;
}

/* Normalización de nombres para empatar Classroom con el roster:
   recortar espacios y pasar a minúsculas (UTF-8, para que las
   mayúsculas con acento también bajen). Igual que califNormalizar_(). */
function cal_normalizar_($s) {
    $s = trim((string)($s ?? ''));
    if (function_exists('mb_strtolower')) return mb_strtolower($s, 'UTF-8');
    return strtolower($s);
}

/* Rasgo base: quita el sufijo de porcentaje del esquema, si viene
   («Actividades y Tareas (30%)» → «Actividades y Tareas»). El select
   de Rasgo del frente muestra «Nombre (30%)» como texto, pero manda
   el nombre limpio como valor; aun así, si algún cliente manda el
   texto con el porcentaje, el rasgo se normaliza aquí para que la
   clave de existencia y el valor guardado coincidan siempre con las
   filas ya guardadas (que llevan el rasgo sin porcentaje). */
function rasgo_base_($rasgo) {
    $rasgo = trim((string)($rasgo ?? ''));
    return preg_replace('/\s*\(\d+%\)\s*$/', '', $rasgo);
}

/* Clave de identidad de una calificación (igual que califClaveEntrada_):
   Periodo|Nivel|Grado|Nombre|Apellidos|Rasgo|Concepto, en minúsculas.
   El rasgo pasa por rasgo_base_() para que una fila guardada como
   «Actividades y Tareas» y una entrada que llegue como
   «Actividades y Tareas (30%)» den la misma clave. */
function cal_clave_entrada_($e) {
    return cal_normalizar_($e['periodo'] . '|' . $e['nivel'] . '|' . $e['grado'] . '|' . $e['nombre'] . '|' . $e['apellidos'] . '|' . rasgo_base_($e['rasgo']) . '|' . $e['concepto']);
}

/* ---------------- cURL a Google ---------------- */

/* Llamada POST con cuerpo form-urlencoded; devuelve [httpCode, array]. */
function classroom_curl_post_form_($url, $campos) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($campos));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    $cuerpo = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($cuerpo === false) {
        throw new Exception('No se pudo conectar con Google (' . $err . ').');
    }
    $datos = json_decode($cuerpo, true);
    if (!is_array($datos)) $datos = [];
    return [$http, $datos];
}

/* Intercambia el refresh token por un access token (válido ~1 h).
   Lanza una excepción con mensaje claro si el token ya no vale. */
function classroom_access_token_() {
    list($http, $datos) = classroom_curl_post_form_(GOOGLE_TOKEN_URL, [
        'grant_type' => 'refresh_token',
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'refresh_token' => GOOGLE_REFRESH_TOKEN,
    ]);
    if ($http !== 200 || empty($datos['access_token'])) {
        $codigo = (string)($datos['error'] ?? '');
        $detalle = (string)($datos['error_description'] ?? $datos['error'] ?? ('HTTP ' . $http));
        if ($http === 400 && (stripos($codigo, 'invalid_grant') !== false || stripos($detalle, 'invalid_grant') !== false)) {
            throw new Exception('El token de Google ya no es válido (invalid_grant). Hay que autorizar de nuevo: repite los pasos del README para obtener un refresh token nuevo.');
        }
        if ($http === 400 && stripos($codigo, 'invalid_client') !== false) {
            throw new Exception('Las credenciales del cliente de Google no son válidas (invalid_client). Revisa el client_id y el client_secret en config.php.');
        }
        throw new Exception('Google no dio un access token (' . $detalle . ').');
    }
    return (string)$datos['access_token'];
}

/* GET a la Classroom API con el token. Devuelve el JSON decodificado.
   Mapea los errores HTTP frecuentes a mensajes claros. */
function classroom_get_($ruta, $params, $token) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $url = CLASSROOM_API_BASE . $ruta;
    if ($params) $url .= '?' . http_build_query($params);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    $cuerpo = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($cuerpo === false) {
        throw new Exception('No se pudo conectar con Google Classroom (' . $err . ').');
    }
    $datos = json_decode($cuerpo, true);
    if (!is_array($datos)) $datos = [];
    if ($http === 401) {
        throw new Exception('El token de Google no es válido o expiró (HTTP 401). Hay que autorizar de nuevo con los pasos del README.');
    }
    if ($http === 403) {
        throw new Exception('Sin permiso para ver ese curso o tarea (HTTP 403). Revisa que la cuenta autorizada sea la profesora del curso y que los scopes incluyan classroom.courses.readonly, classroom.coursework.students.readonly y classroom.rosters.readonly.');
    }
    if ($http === 404) {
        throw new Exception('El curso o la tarea no existe en Classroom (HTTP 404).');
    }
    if ($http < 200 || $http >= 300) {
        $detalle = (string)($datos['error']['message'] ?? ('HTTP ' . $http));
        throw new Exception('Google Classroom devolvió un error: ' . $detalle);
    }
    return $datos;
}

/* Paginador: junta todas las páginas de un listado (máx. 100 por
   página). $clave es la llave de la lista en la respuesta
   (courses, courseWork, studentSubmissions, students). */
function classroom_paginar_($ruta, $params, $token, $clave) {
    $out = [];
    $pageToken = null;
    do {
        $p = $params;
        if ($pageToken) $p['pageToken'] = $pageToken;
        $resp = classroom_get_($ruta, $p, $token);
        $items = $resp[$clave] ?? [];
        if (is_array($items)) {
            foreach ($items as $it) $out[] = $it;
        }
        $pageToken = $resp['nextPageToken'] ?? null;
    } while ($pageToken);
    return $out;
}

/* Temas (topics) de un curso (Fase 15): topicId -> nombre.
   GET /courses/{courseId}/topics (courses.topics.list).
   Lanza excepción si Google no lo permite: el que llama la atrapa
   y sigue con tema NULL («Sin tema») para que un 403 por falta del
   scope classroom.topics.readonly NO rompa el sync ni la tabla. */
function classroom_temas_por_id_($cursoId, $token) {
    $topics = classroom_paginar_('/courses/' . rawurlencode($cursoId) . '/topics', ['pageSize' => 100], $token, 'topic');
    $mapa = [];
    foreach ($topics as $t) {
        $id = (string)($t['topicId'] ?? '');
        $nombre = trim((string)($t['name'] ?? ''));
        if ($id !== '' && $nombre !== '') $mapa[$id] = $nombre;
    }
    return $mapa;
}

/* PATCH a la Classroom API con cuerpo JSON. Devuelve el JSON
   decodificado. Mapea los errores HTTP frecuentes a mensajes claros.
   Se usa para el push (enviar calificaciones): el PATCH de una entrega
   exige el scope de escritura classroom.coursework.students y, según
   la documentación oficial, la petición debe hacerla el proyecto
   OAuth que creó la tarea (o un add-on con Grade Sync). */
function classroom_patch_($ruta, $params, $cuerpo, $token) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $url = CLASSROOM_API_BASE . $ruta;
    if ($params) $url .= '?' . http_build_query($params);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($resp === false) {
        throw new Exception('No se pudo conectar con Google Classroom (' . $err . ').');
    }
    $datos = json_decode($resp, true);
    if (!is_array($datos)) $datos = [];
    if ($http === 401) {
        throw new Exception('El token de Google no es válido o expiró (HTTP 401). Hay que autorizar de nuevo con los pasos del README.');
    }
    if ($http === 403) {
        throw new Exception('Google no permitió escribir la calificación (HTTP 403, PERMISSION_DENIED). Dos causas posibles: 1) el token no tiene el scope de escritura classroom.coursework.students (hay que re-autorizar con ese scope, ver README); 2) la tarea no fue creada por este cliente OAuth — Google solo permite enviar calificaciones a tareas creadas por el mismo proyecto (o por un add-on con Grade Sync).');
    }
    if ($http === 404) {
        throw new Exception('El curso, la tarea o la entrega no existe en Classroom (HTTP 404).');
    }
    if ($http < 200 || $http >= 300) {
        $detalle = (string)($datos['error']['message'] ?? ('HTTP ' . $http));
        throw new Exception('Google Classroom devolvió un error: ' . $detalle);
    }
    return $datos;
}

/* ==================== cursos (GET) ==================== */
if ($accion === 'cursos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    classroom_exigir_configurado_();
    try {
        $token = classroom_access_token_();
        $cursos = classroom_paginar_('/courses', ['teacherId' => 'me', 'pageSize' => 100], $token, 'courses');
        $out = [];
        foreach ($cursos as $c) {
            $out[] = [
                'id' => (string)($c['id'] ?? ''),
                'nombre' => (string)($c['name'] ?? ''),
                'seccion' => (string)($c['section'] ?? ''),
                'estado' => (string)($c['courseState'] ?? ''),
            ];
        }
        /* Mapa Nivel+Grado -> curso (classroom_map), para preseleccionar
           el curso cuando se elige el grupo en el frente. */
        $mapa = [];
        $filas = $pdo->query('SELECT nivel, grado, course_id FROM classroom_map')->fetchAll();
        foreach ($filas as $f) {
            $mapa[$f['nivel'] . '|' . $f['grado']] = (string)$f['course_id'];
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json(['ok' => true, 'cursos' => $out, 'total' => count($out), 'mapa' => $mapa]);
}

/* ==================== tareas (GET) ==================== */
if ($accion === 'tareas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $cursoId = trim((string)($_GET['cursoId'] ?? ''));
    if ($cursoId === '') responder_error('Elige el curso.', 400);
    classroom_exigir_configurado_();
    try {
        $token = classroom_access_token_();
        $tareas = classroom_paginar_('/courses/' . rawurlencode($cursoId) . '/courseWork', ['pageSize' => 100], $token, 'courseWork');
        /* Temas del curso (Fase 15): si Google no los da (p. ej. el
           token no tiene el scope classroom.topics.readonly), las
           tareas quedan con tema NULL y se avisa; la lista de
           tareas NO se rompe por eso. */
        $temasPorId = [];
        $temasDisponibles = true;
        $temasError = '';
        try {
            $temasPorId = classroom_temas_por_id_($cursoId, $token);
        } catch (Exception $e) {
            $temasDisponibles = false;
            $temasError = $e->getMessage();
        }
        $out = [];
        foreach ($tareas as $t) {
            $topicId = (string)($t['topicId'] ?? '');
            $out[] = [
                'id' => (string)($t['id'] ?? ''),
                'titulo' => (string)($t['title'] ?? ''),
                'maxPoints' => isset($t['maxPoints']) ? (float)$t['maxPoints'] : 0,
                'estado' => (string)($t['state'] ?? ''),
                'topicId' => $topicId,
                'tema' => ($topicId !== '' && isset($temasPorId[$topicId])) ? $temasPorId[$topicId] : null,
            ];
        }
        $temas = array_values($temasPorId);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json(['ok' => true, 'tareas' => $out, 'total' => count($out),
        'temas' => $temas, 'temasDisponibles' => $temasDisponibles,
        'temasError' => $temasError]);
}

/* ==================== filtros (GET) ==================== */
if ($accion === 'filtros' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    try {
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        if ($nivel !== '') {
            $stmtG = $pdo->prepare('SELECT DISTINCT grado FROM alumnos WHERE nivel = :nivel ORDER BY grado');
            $stmtG->execute([':nivel' => $nivel]);
            $grados = $stmtG->fetchAll(PDO::FETCH_COLUMN);
            $stmtR = $pdo->prepare('SELECT rasgo AS nombre, valor FROM esquemas_calificacion WHERE nivel = :nivel ORDER BY id');
            $stmtR->execute([':nivel' => $nivel]);
            $rasgos = $stmtR->fetchAll();
        } else {
            $grados = $pdo->query('SELECT DISTINCT grado FROM alumnos ORDER BY grado')
                ->fetchAll(PDO::FETCH_COLUMN);
            $rasgos = [];
        }
        $periodos = $pdo->query('SELECT nombre FROM periodos ORDER BY id')
            ->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        responder_error('No se pudieron cargar los filtros.', 500);
    }
    responder_json([
        'ok' => true,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados, 'periodos' => $periodos, 'rasgos' => $rasgos],
    ]);
}

/* ==================== sincronizar (POST) ==================== */
if ($accion === 'sincronizar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $cursoId = trim((string)($body['cursoId'] ?? ''));
    $tareaId = trim((string)($body['tareaId'] ?? ''));
    $periodo = trim((string)($body['periodo'] ?? ''));
    $nivel = trim((string)($body['nivel'] ?? ''));
    $grado = trim((string)($body['grado'] ?? ''));
    $rasgo = trim((string)($body['rasgo'] ?? ''));
    /* Normalizar el rasgo ANTES de validar contra el esquema y de
       armar el lote: si llega como «Actividades y Tareas (30%)» se
       guarda como «Actividades y Tareas», igual que las filas que
       ya existen (7 dic 2026). */
    $rasgo = rasgo_base_($rasgo);
    if ($cursoId === '' || $tareaId === '' || $periodo === '' || $nivel === '' || $grado === '' || $rasgo === '') {
        responder_error('Faltan el curso, la tarea, el periodo, el nivel, el grado o el rasgo.', 400);
    }
    classroom_exigir_configurado_();

    try {
        /* El rasgo debe estar en el esquema del nivel (igual que en
           Apps Script: si no está, no se sincroniza). */
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM esquemas_calificacion WHERE nivel = :nivel AND rasgo = :rasgo');
        $stmt->execute([':nivel' => $nivel, ':rasgo' => $rasgo]);
        if ((int)$stmt->fetchColumn() === 0) {
            responder_error('El rasgo "' . $rasgo . '" no está en el esquema de ' . $nivel . '. Defínelo primero en Configuración > Calificaciones.', 400);
        }

        $token = classroom_access_token_();

        /* La tarea (título y puntos máximos). */
        $tarea = classroom_get_('/courses/' . rawurlencode($cursoId) . '/courseWork/' . rawurlencode($tareaId), [], $token);
        $tituloTarea = trim((string)($tarea['title'] ?? ''));
        if ($tituloTarea === '') $tituloTarea = 'Tarea';
        $maxPoints = (float)($tarea['maxPoints'] ?? 0);
        if ($maxPoints <= 0) {
            responder_error('La tarea "' . $tituloTarea . '" no tiene puntos máximos, así que no se puede convertir su calificación a 0-10.', 400);
        }

        /* Tema de la tarea (Fase 15): el topicId viene en la tarea;
           el nombre se resuelve con topics.list. Si no se puede
           (el token no tiene el scope classroom.topics.readonly, o
           la tarea no tiene tema), el tema queda NULL y el sync
           sigue igual: no se rompe nada por no conocer el tema. */
        $temaTarea = null;
        $topicIdTarea = (string)($tarea['topicId'] ?? '');
        if ($topicIdTarea !== '') {
            try {
                $temasPorId = classroom_temas_por_id_($cursoId, $token);
                if (isset($temasPorId[$topicIdTarea])) $temaTarea = $temasPorId[$topicIdTarea];
            } catch (Exception $e) {
                $temaTarea = null;
            }
        }

        /* Fase 15b — Protección contra duplicados entre periodos:
           la clave única incluye el periodo, así que sincronizar
           la misma tarea bajo OTRO periodo crearía filas nuevas y
           dejaría las viejas: la misma calificación dos veces (una
           por periodo). Si ya existen calificaciones de esta tarea
           (mismo nivel, grado, rasgo y concepto) bajo otro periodo
           distinto al del formulario, NO se escribe nada: se avisa
           con el periodo y la cantidad, y Josué decide si mover
           esas filas. No se mueve ni se duplica nada aquí.
           Caso real (8 dic 2026): la «Actividad 01» de 1°
           Informática tiene tema «Primer Parcial» (→ Primer
           Trimestre según el mapa) pero sus calificaciones están
           guardadas bajo «Segundo Trimestre»; re-sincronizarla con
           el periodo mapeado debe toparse con este aviso, no
           duplicar. */
        $stmtDup = $pdo->prepare(
            'SELECT periodo, COUNT(*) AS n FROM calificaciones
             WHERE nivel = :nivel AND grado = :grado AND rasgo = :rasgo
               AND concepto = :concepto AND periodo <> :periodo
             GROUP BY periodo ORDER BY periodo'
        );
        $stmtDup->execute([
            ':nivel' => $nivel, ':grado' => $grado, ':rasgo' => $rasgo,
            ':concepto' => $tituloTarea, ':periodo' => $periodo,
        ]);
        $otrosPeriodos = $stmtDup->fetchAll();
        if (count($otrosPeriodos) > 0) {
            $partes = [];
            $totalOtros = 0;
            foreach ($otrosPeriodos as $op) {
                $partes[] = '"' . (string)$op['periodo'] . '" (' . (int)$op['n'] . ')';
                $totalOtros += (int)$op['n'];
            }
            responder_error('La tarea "' . $tituloTarea . '" ya tiene '
                . $totalOtros . ' calificación(es) guardada(s) en otro periodo: '
                . implode(', ', $partes)
                . '. No se sincronizó nada para no duplicarlas. Si quieres moverlas a "'
                . $periodo
                . '", hay que decidirlo antes de volver a sincronizar.', 409);
        }

        /* Alumnos del curso: userId -> nombre completo (Classroom). */
        $estudiantes = classroom_paginar_('/courses/' . rawurlencode($cursoId) . '/students', ['pageSize' => 100], $token, 'students');
        $porUserId = [];
        foreach ($estudiantes as $est) {
            $nombreCompleto = trim((string)($est['profile']['name']['fullName'] ?? ''));
            if ($nombreCompleto !== '' && isset($est['userId'])) {
                $porUserId[(string)$est['userId']] = $nombreCompleto;
            }
        }

        /* Entregas de la tarea. */
        $entregas = classroom_paginar_('/courses/' . rawurlencode($cursoId) . '/courseWork/' . rawurlencode($tareaId) . '/studentSubmissions', ['pageSize' => 100], $token, 'studentSubmissions');

        /* Roster del grupo: nombre completo normalizado -> alumno.
           Fase 17: solo activos; un alumno dado de baja ya no se
           empareja (su entrega queda en «sin coincidencia», sin
           guardarse), pero sus calificaciones ya sincronizadas no
           se tocan. */
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos FROM alumnos WHERE nivel = :nivel AND grado = :grado AND activo = 1 ORDER BY apellidos, nombre'
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        $porNombreCompleto = [];
        foreach ($stmt->fetchAll() as $a) {
            $porNombreCompleto[cal_normalizar_($a['nombre'] . ' ' . $a['apellidos'])] = $a;
        }

        /* Armar las entradas (igual que el sync de Apps Script). */
        $lote = [];
        $sinCalificacion = 0;
        $sinCoincidencia = [];
        $fechaHoy = date('Y-m-d');
        foreach ($entregas as $entrega) {
            $puntos = null;
            if (isset($entrega['assignedGrade']) && $entrega['assignedGrade'] !== null) {
                $puntos = (float)$entrega['assignedGrade'];
            } elseif (isset($entrega['draftGrade']) && $entrega['draftGrade'] !== null) {
                $puntos = (float)$entrega['draftGrade'];
            }
            if ($puntos === null) { $sinCalificacion++; continue; }
            $userId = (string)($entrega['userId'] ?? '');
            $nombreCompleto = $porUserId[$userId] ?? '';
            if ($nombreCompleto === '') { $sinCoincidencia[] = 'Usuario ' . $userId; continue; }
            $alumno = $porNombreCompleto[cal_normalizar_($nombreCompleto)] ?? null;
            if (!$alumno) { $sinCoincidencia[] = $nombreCompleto; continue; }
            $cal = cal_redondear1_($puntos / $maxPoints * 10);
            if ($cal < 0) $cal = 0;
            if ($cal > 10) $cal = 10;
            $lote[] = [
                'periodo' => $periodo, 'nivel' => $nivel, 'grado' => $grado,
                'nombre' => $alumno['nombre'], 'apellidos' => $alumno['apellidos'],
                'rasgo' => $rasgo, 'concepto' => $tituloTarea,
                'calificacion' => $cal, 'observacion' => '',
                'tema' => $temaTarea,
                'origen' => 'Classroom', 'fecha' => $fechaHoy,
            ];
        }

        /* Upsert en lote (igual que califUpsertLote_, V 2.17): se lee
           el registro del grupo UNA vez, se decide en memoria y se
           escribe en una transacción. Solo se actualiza si el origen
           es Classroom; si vino de otra fuente, se omite.
           CORRECCIÓN 7 dic 2026: el SELECT tiene que traer periodo,
           nivel y grado, porque cal_clave_entrada_() los usa para
           armar la clave. Antes no los traía: en PHP 8 la clave
           inexistente vale '' y la clave de cada fila guardada
           quedaba como «||nombre|apellidos|rasgo|concepto», que
           NUNCA coincidía con la de la entrada; todo parecía nuevo,
           se intentaba INSERT y la clave única uk_calificacion lo
           rechazaba con 1062 (fallo en vivo con «Día Naranja»). */
        $creadas = 0; $actualizadas = 0; $omitidas = 0;
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT id, periodo, nivel, grado, nombre, apellidos, rasgo, concepto, origen FROM calificaciones
                 WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado'
            );
            $stmt->execute([':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado]);
            $indice = [];
            foreach ($stmt->fetchAll() as $r) {
                $indice[cal_clave_entrada_($r)] = ['id' => (int)$r['id'], 'origen' => (string)$r['origen']];
            }
            $stmtIns = $pdo->prepare(
                'INSERT INTO calificaciones (periodo, nivel, grado, nombre, apellidos, rasgo, concepto, calificacion, observacion, tema, origen, fecha)
                 VALUES (:periodo, :nivel, :grado, :nombre, :apellidos, :rasgo, :concepto, :calificacion, :observacion, :tema, :origen, :fecha)'
            );
            /* El UPDATE rellena el tema con COALESCE: si el sync de
               hoy conoce el tema, lo guarda (así re-sincronizar una
               tarea vieja rellena su tema); si no lo conoce (sin
               scope, tarea sin tema), conserva el que ya tenía la
               fila en vez de borrarlo. */
            $stmtUpd = $pdo->prepare(
                'UPDATE calificaciones SET calificacion = :calificacion, observacion = :observacion, tema = COALESCE(:tema, tema), origen = :origen, fecha = :fecha WHERE id = :id'
            );
            foreach ($lote as $e) {
                $clave = cal_clave_entrada_($e);
                $ex = $indice[$clave] ?? null;
                if (!$ex) {
                    $stmtIns->execute([
                        ':periodo' => $e['periodo'], ':nivel' => $e['nivel'], ':grado' => $e['grado'],
                        ':nombre' => $e['nombre'], ':apellidos' => $e['apellidos'],
                        ':rasgo' => $e['rasgo'], ':concepto' => $e['concepto'],
                        ':calificacion' => $e['calificacion'], ':observacion' => $e['observacion'],
                        ':tema' => $e['tema'],
                        ':origen' => $e['origen'], ':fecha' => $e['fecha'],
                    ]);
                    $indice[$clave] = ['id' => (int)$pdo->lastInsertId(), 'origen' => $e['origen']];
                    $creadas++;
                } elseif ($ex['origen'] !== $e['origen']) {
                    $omitidas++;
                } else {
                    $stmtUpd->execute([
                        ':calificacion' => $e['calificacion'], ':observacion' => $e['observacion'],
                        ':tema' => $e['tema'],
                        ':origen' => $e['origen'], ':fecha' => $e['fecha'], ':id' => $ex['id'],
                    ]);
                    $actualizadas++;
                }
            }
            /* Guardar el mapa Nivel+Grado -> curso (como
               apiGuardarMapaClassroom en Apps Script). */
            $stmtMapa = $pdo->prepare(
                'INSERT INTO classroom_map (nivel, grado, course_id) VALUES (:nivel, :grado, :course_id)
                 ON DUPLICATE KEY UPDATE course_id = VALUES(course_id)'
            );
            $stmtMapa->execute([':nivel' => $nivel, ':grado' => $grado, ':course_id' => $cursoId]);
            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }

    responder_json([
        'ok' => true,
        'tarea' => ['id' => $tareaId, 'titulo' => $tituloTarea, 'maxPoints' => $maxPoints, 'tema' => $temaTarea],
        'entregas' => count($entregas),
        'creados' => $creadas,
        'actualizados' => $actualizadas,
        'omitidos' => $omitidas,
        'sinCalificacion' => $sinCalificacion,
        'sinCoincidencia' => array_values(array_unique($sinCoincidencia)),
    ]);
}

/* ==================== enviar (POST, PUSH a Classroom) ==================== */
/* Envía las calificaciones guardadas en la base a Google Classroom
   como assignedGrade de la tarea elegida. Es el camino inverso al
   sync: el concepto es el título de la tarea (siempre) y la
   calificación 0-10 se convierte a puntos (cal/10 * maxPoints).
   Se envían las calificaciones del periodo/nivel/grado/rasgo cuyo
   concepto sea el título de la tarea, sin importar su origen
   (Manual o Classroom).

   ACTIVACIÓN: el push necesita el scope de escritura
   classroom.coursework.students, que SÍ está en el refresh token
   (Fase 4 y re-autorización del 8 dic 2026 con 9 scopes). Aun así,
   el push NUNCA se ha probado en vivo: no se sabe si Google lo
   acepta. Además, según la documentación oficial, el PATCH debe
   hacerlo el proyecto OAuth que creó la tarea (o un add-on con
   Grade Sync): las tareas creadas directamente en la interfaz de
   Classroom pueden ser rechazadas con PERMISSION_DENIED aunque el
   scope esté bien. Los pasos exactos para activar el push están
   en el README. */
if ($accion === 'enviar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $cursoId = trim((string)($body['cursoId'] ?? ''));
    $tareaId = trim((string)($body['tareaId'] ?? ''));
    $periodo = trim((string)($body['periodo'] ?? ''));
    $nivel = trim((string)($body['nivel'] ?? ''));
    $grado = trim((string)($body['grado'] ?? ''));
    $rasgo = trim((string)($body['rasgo'] ?? ''));
    $rasgo = rasgo_base_($rasgo);
    if ($cursoId === '' || $tareaId === '' || $periodo === '' || $nivel === '' || $grado === '' || $rasgo === '') {
        responder_error('Faltan el curso, la tarea, el periodo, el nivel, el grado o el rasgo.', 400);
    }
    classroom_exigir_configurado_();

    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM esquemas_calificacion WHERE nivel = :nivel AND rasgo = :rasgo');
        $stmt->execute([':nivel' => $nivel, ':rasgo' => $rasgo]);
        if ((int)$stmt->fetchColumn() === 0) {
            responder_error('El rasgo "' . $rasgo . '" no está en el esquema de ' . $nivel . '. Defínelo primero en Configuración > Calificaciones.', 400);
        }

        $token = classroom_access_token_();

        /* La tarea (título y puntos máximos). */
        $tarea = classroom_get_('/courses/' . rawurlencode($cursoId) . '/courseWork/' . rawurlencode($tareaId), [], $token);
        $tituloTarea = trim((string)($tarea['title'] ?? ''));
        if ($tituloTarea === '') $tituloTarea = 'Tarea';
        $maxPoints = (float)($tarea['maxPoints'] ?? 0);
        if ($maxPoints <= 0) {
            responder_error('La tarea "' . $tituloTarea . '" no tiene puntos máximos, así que no se puede convertir la calificación 0-10 a puntos.', 400);
        }

        /* Calificaciones guardadas para esa tarea (concepto = título). */
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos, calificacion FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND rasgo = :rasgo AND concepto = :concepto
             ORDER BY apellidos, nombre'
        );
        $stmt->execute([
            ':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado,
            ':rasgo' => $rasgo, ':concepto' => $tituloTarea,
        ]);
        $locales = $stmt->fetchAll();
        if (!$locales) {
            responder_error('No hay calificaciones guardadas para "' . $tituloTarea . '" en ' . $nivel . ' ' . $grado . ', ' . $periodo . ' (' . $rasgo . '). Captúralas o sincronízalas primero.', 400);
        }

        /* Alumnos del curso: userId -> nombre completo (Classroom). */
        $estudiantes = classroom_paginar_('/courses/' . rawurlencode($cursoId) . '/students', ['pageSize' => 100], $token, 'students');
        $porUserId = [];
        foreach ($estudiantes as $est) {
            $nombreCompleto = trim((string)($est['profile']['name']['fullName'] ?? ''));
            if ($nombreCompleto !== '' && isset($est['userId'])) {
                $porUserId[(string)$est['userId']] = $nombreCompleto;
            }
        }

        /* Entregas de la tarea: userId -> id de entrega. */
        $entregas = classroom_paginar_('/courses/' . rawurlencode($cursoId) . '/courseWork/' . rawurlencode($tareaId) . '/studentSubmissions', ['pageSize' => 100], $token, 'studentSubmissions');
        $entregaPorUserId = [];
        foreach ($entregas as $entrega) {
            if (isset($entrega['userId']) && isset($entrega['id'])) {
                $entregaPorUserId[(string)$entrega['userId']] = (string)$entrega['id'];
            }
        }

        /* Roster del grupo: nombre completo normalizado -> userId.
           Fase 17: solo activos (igual que en sincronizar). */
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos FROM alumnos WHERE nivel = :nivel AND grado = :grado AND activo = 1'
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        $userIdPorNombre = [];
        foreach ($stmt->fetchAll() as $a) {
            $userIdPorNombre[cal_normalizar_($a['nombre'] . ' ' . $a['apellidos'])] = null;
        }
        foreach ($porUserId as $userId => $nombreCompleto) {
            $clave = cal_normalizar_($nombreCompleto);
            if (array_key_exists($clave, $userIdPorNombre)) {
                $userIdPorNombre[$clave] = $userId;
            }
        }

        /* Enviar una a una; si una falla se anota y se sigue con las
           demás (no se aborta todo el push por un alumno). */
        $enviados = 0;
        $sinCoincidencia = [];
        $sinEntrega = [];
        $errores = [];
        foreach ($locales as $loc) {
            $nombreCompleto = trim($loc['nombre'] . ' ' . $loc['apellidos']);
            $userId = $userIdPorNombre[cal_normalizar_($nombreCompleto)] ?? null;
            if (!$userId) { $sinCoincidencia[] = $nombreCompleto; continue; }
            $submissionId = $entregaPorUserId[$userId] ?? null;
            if (!$submissionId) { $sinEntrega[] = $nombreCompleto; continue; }
            /* 0-10 -> puntos de la tarea (1 decimal, entre 0 y maxPoints). */
            $puntos = cal_redondear1_((float)$loc['calificacion'] / 10 * $maxPoints);
            if ($puntos < 0) $puntos = 0;
            if ($puntos > $maxPoints) $puntos = $maxPoints;
            try {
                classroom_patch_(
                    '/courses/' . rawurlencode($cursoId) . '/courseWork/' . rawurlencode($tareaId) . '/studentSubmissions/' . rawurlencode($submissionId),
                    ['updateMask' => 'assignedGrade'],
                    ['assignedGrade' => $puntos],
                    $token
                );
                $enviados++;
            } catch (Exception $e) {
                $errores[] = ['alumno' => $nombreCompleto, 'error' => $e->getMessage()];
            }
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }

    responder_json([
        'ok' => true,
        'tarea' => ['id' => $tareaId, 'titulo' => $tituloTarea, 'maxPoints' => $maxPoints],
        'locales' => count($locales),
        'enviados' => $enviados,
        'sinCoincidencia' => array_values(array_unique($sinCoincidencia)),
        'sinEntrega' => array_values(array_unique($sinEntrega)),
        'errores' => $errores,
    ]);
}

responder_error('Acción no válida.', 400);

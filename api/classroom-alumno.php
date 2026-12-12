<?php
/* =========================================================================
   api/classroom-alumno.php — Gestión Escolar V 3.2 (Fase 45)
   Tarjeta «Mis tareas de Classroom» en el Inicio del alumno de
   Secundaria y Bachillerato (pedido de Josué, 11 dic 2026 15:15).

   SOLO LECTURA con el acceso de Josué (el mismo refresh token de
   api/classroom-sync.php, en config.php; app OAuth en modo Testing,
   re-autorizada el 8 dic 2026 con 9 scopes, entre ellos
   classroom.coursework.students.readonly y classroom.topics.readonly,
   que es lo que este endpoint necesita). Entregar tareas a Classroom
   como alumno NO es posible con este token (turnIn solo lo puede
   llamar el dueño de la entrega y desde el proyecto OAuth que creó
   la tarea): por eso la tarjeta solo muestra información y enlaza a
   la tarea en Classroom (alternateLink), donde el alumno entra con
   su cuenta de Google.

   Por qué un archivo aparte y no una acción de classroom-sync.php:
   aquel archivo exige sesión de maestro al incluirse (exigir_login)
   y despacha sus acciones al cargarse; este endpoint exige sesión
   de ALUMNO. Los ayudantes cURL se replican en pequeño (prefijo
   alu_cl_) con timeouts cortos, en vez de refactorizar el sync que
   ya funciona en vivo.

   Mapeo grupo → curso: se reutiliza la tabla `classroom_map`
   (nivel + grado → course_id) que ya usa la sincronización de
   Calificaciones desde la Fase 3 (siembra: Secundaria 1° →
   876915045413; cada sincronización exitosa guarda/actualiza el
   mapa del grupo). No se crea pantalla nueva: el mapa se ajusta
   solo al sincronizar calificaciones de ese grupo, como hoy.
   Sin mapeo para su grupo, la tarjeta no aparece (mostrar:false).

   Caché: tabla aditiva `classroom_cache` (una fila por curso, TTL
   30 min). La tarjeta carga con su propia llamada asíncrona, así
   que el resto del Inicio nunca espera a Google. Con caché fresca
   se sirve sin llamar a Google. Con caché vencida se intenta
   refrescar con timeouts cortos (token 8 s + tareas 12 s; temas y
   nombre del curso solo si queda presupuesto); si el refresco
   falla se sirve la caché vencida con aviso discreto. Sin caché y
   con Google caído (o token expirado), la tarjeta muestra
   «Classroom no está disponible por ahora» y nada se rompe
   (fail-open total: nunca errores crudos al alumno).

   Seguridad: sesión de alumno obligatoria; nivel y grado salen de
   la sesión refrescada desde su ficha (sesion_alumno_refrescar_),
   nunca de parámetros del cliente. Solo se devuelve el curso de
   SU grupo, sin datos de compañeros ni estado de entrega por
   alumno (el emparejamiento por nombre con Classroom es frágil;
   queda como posible mejora documentada en el README).

   Acción (?accion=...):
   - tareas (GET): {ok, mostrar, curso, tareas[], aviso,
     desde_cache}. mostrar:false = la tarjeta no va (Primaria,
     Preescolar o grupo sin curso mapeado).
   Solo consultas preparadas. NINGÚN DELETE en este archivo.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

/* Credenciales de Google: las reales viven en config.php (igual que
   en classroom-sync.php); aquí solo placeholders con guarda. */
if (!defined('GOOGLE_CLIENT_ID')) define('GOOGLE_CLIENT_ID', 'PON_AQUI_TU_CLIENT_ID_DE_GOOGLE');
if (!defined('GOOGLE_CLIENT_SECRET')) define('GOOGLE_CLIENT_SECRET', 'PON_AQUI_TU_CLIENT_SECRET_DE_GOOGLE');
if (!defined('GOOGLE_REFRESH_TOKEN')) define('GOOGLE_REFRESH_TOKEN', 'PON_AQUI_TU_REFRESH_TOKEN_DE_GOOGLE');

define('ALU_CL_API_BASE', 'https://classroom.googleapis.com/v1');
define('ALU_CL_TOKEN_URL', 'https://oauth2.googleapis.com/token');
/* TTL de la caché por curso: 30 minutos. */
define('ALU_CL_CACHE_TTL', 1800);
/* Máximo de tareas que se muestran en la tarjeta. */
define('ALU_CL_MAX_TAREAS', 5);
/* Ventana de vencidas recientes que rellenan la tarjeta. */
define('ALU_CL_VENCIDAS_DIAS', 14);

$accion = trim((string)($_GET['accion'] ?? ''));

/* ---------------- Sesión del alumno ----------------
   Mismo patrón que alu_sesion_() de api/cuentas-alumno.php. */
function alu_cl_sesion_($pdo) {
    /* Fase 49: identidad efectiva; en vista previa la tarjeta se
       lee igual (es solo lectura con caché por curso). */
    $efectiva = sesion_alumno_efectiva_($pdo);
    if ($efectiva === null) return null;
    return [
        'alumno_id' => (int)$efectiva['alumno_id'],
        'nivel' => (string)$efectiva['nivel'],
        'grado' => (string)$efectiva['grado'],
        'vista_previa' => !empty($efectiva['vista_previa']),
    ];
}

/* Normaliza para comparar niveles sin mayúsculas ni acentos. */
function alu_cl_normalizar_($s) {
    $s = trim((string)($s ?? ''));
    if (function_exists('iconv')) {
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false) $s = $t;
    }
    return strtolower($s);
}

/* La tarjeta es solo para Secundaria y Bachillerato (el tema
   data-nivel="secundaria" de la Fase 43). */
function alu_cl_nivel_con_classroom_($nivel) {
    $n = alu_cl_normalizar_($nivel);
    return $n === 'secundaria' || $n === 'bachillerato';
}

function alu_cl_configurado_() {
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_ID !== 'PON_AQUI_TU_CLIENT_ID_DE_GOOGLE'
        && GOOGLE_CLIENT_SECRET !== '' && GOOGLE_CLIENT_SECRET !== 'PON_AQUI_TU_CLIENT_SECRET_DE_GOOGLE'
        && GOOGLE_REFRESH_TOKEN !== '' && GOOGLE_REFRESH_TOKEN !== 'PON_AQUI_TU_REFRESH_TOKEN_DE_GOOGLE';
}

/* ---------------- Caché (tabla aditiva) ----------------
   Una fila por curso con la lista ya normalizada (JSON) y el
   nombre del curso. Se auto-crea (patrón Fase 7); si no se puede
   crear, el endpoint sigue sin caché (llama a Google cada vez,
   con los mismos timeouts cortos) en vez de romperse. */
function alu_cl_asegurar_cache_($pdo) {
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS classroom_cache ('
            . 'course_id VARCHAR(30) NOT NULL, '
            . 'curso_nombre VARCHAR(160) NULL, '
            . 'datos MEDIUMTEXT NULL, '
            . 'actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (course_id)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        return true;
    } catch (Exception $e) {
        return false;
    }
}

function alu_cl_cache_leer_($pdo, $cursoId) {
    try {
        $stmt = $pdo->prepare(
            'SELECT curso_nombre, datos, actualizado_en FROM classroom_cache WHERE course_id = :c LIMIT 1'
        );
        $stmt->execute([':c' => $cursoId]);
        $f = $stmt->fetch();
        if (!$f) return null;
        $datos = json_decode((string)($f['datos'] ?? ''), true);
        return [
            'curso_nombre' => (string)($f['curso_nombre'] ?? ''),
            'tareas' => is_array($datos) ? $datos : [],
            'actualizado_en' => (string)($f['actualizado_en'] ?? ''),
        ];
    } catch (Exception $e) {
        return null;
    }
}

function alu_cl_cache_guardar_($pdo, $cursoId, $cursoNombre, $tareas) {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO classroom_cache (course_id, curso_nombre, datos, actualizado_en) '
            . 'VALUES (:c, :n, :d, NOW()) '
            . 'ON DUPLICATE KEY UPDATE curso_nombre = VALUES(curso_nombre), '
            . 'datos = VALUES(datos), actualizado_en = NOW()'
        );
        $stmt->execute([
            ':c' => $cursoId,
            ':n' => $cursoNombre !== '' ? $cursoNombre : null,
            ':d' => json_encode($tareas),
        ]);
    } catch (Exception $e) {
        /* Sin caché se sigue: la respuesta ya se tiene. */
    }
}

/* ---------------- cURL a Google (timeouts cortos) ----------------
   InfinityFree corta a los 60 s y el Inicio no debe esperar: cada
   llamada tiene su techo y el refresco completo se acota en
   alu_cl_refrescar_() revisando el tiempo transcurrido. */
function alu_cl_curl_($url, $opciones) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no disponible.');
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    foreach ($opciones as $k => $v) curl_setopt($ch, $k, $v);
    $cuerpo = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($cuerpo === false) {
        throw new Exception('Sin conexión con Google.');
    }
    $datos = json_decode($cuerpo, true);
    return [$http, is_array($datos) ? $datos : []];
}

function alu_cl_access_token_() {
    list($http, $datos) = alu_cl_curl_(ALU_CL_TOKEN_URL, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'grant_type' => 'refresh_token',
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'refresh_token' => GOOGLE_REFRESH_TOKEN,
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT => 8,
    ]);
    if ($http !== 200 || empty($datos['access_token'])) {
        throw new Exception('Google no dio un access token.');
    }
    return (string)$datos['access_token'];
}

function alu_cl_get_($ruta, $params, $token, $timeout) {
    $url = ALU_CL_API_BASE . $ruta;
    if ($params) $url .= '?' . http_build_query($params);
    list($http, $datos) = alu_cl_curl_($url, [
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => $timeout,
    ]);
    if ($http < 200 || $http >= 300) {
        throw new Exception('Google Classroom devolvió HTTP ' . $http . '.');
    }
    return $datos;
}

/* ---------------- Normalización de tareas ----------------
   De cada courseWork publicado se guarda lo mínimo para la tarjeta:
   título, tema, entrega (timestamp local o null), creación
   (timestamp), enlace validado y puntos. La selección de cuáles
   mostrar se hace al servir, para que una caché vencida siga
   ordenando bien respecto a «ahora». */
function alu_cl_entrega_ts_($t) {
    $fecha = $t['dueDate'] ?? null;
    if (!is_array($fecha) || empty($fecha['year'])) return null;
    $hora = $t['dueTime'] ?? null;
    if (is_array($hora) && isset($hora['hours'])) {
        /* dueTime viene en UTC: se arma el instante y PHP lo pasa a
           la zona local (America/Mexico_City, fijada en config.php)
           al formatear. */
        $dt = DateTime::createFromFormat(
            'Y-n-j G:i:s',
            (int)$fecha['year'] . '-' . (int)($fecha['month'] ?? 1) . '-' . (int)($fecha['day'] ?? 1)
            . ' ' . (int)$hora['hours'] . ':' . (int)($hora['minutes'] ?? 0) . ':00',
            new DateTimeZone('UTC')
        );
        return $dt ? $dt->getTimestamp() : null;
    }
    /* Sin hora: vence al final del día local. */
    $dt = DateTime::createFromFormat(
        'Y-n-j G:i:s',
        (int)$fecha['year'] . '-' . (int)($fecha['month'] ?? 1) . '-' . (int)($fecha['day'] ?? 1)
        . ' 23:59:00'
    );
    return $dt ? $dt->getTimestamp() : null;
}

function alu_cl_enlace_valido_($url) {
    $url = trim((string)($url ?? ''));
    if ($url === '') return null;
    $partes = parse_url($url);
    if (!is_array($partes)) return null;
    if (($partes['scheme'] ?? '') !== 'https') return null;
    if (($partes['host'] ?? '') !== 'classroom.google.com') return null;
    return $url;
}

function alu_cl_normalizar_tareas_($crudas, $temasPorId) {
    $out = [];
    foreach ($crudas as $t) {
        if ((string)($t['state'] ?? '') !== 'PUBLISHED') continue;
        $topicId = (string)($t['topicId'] ?? '');
        $creada = isset($t['creationTime']) ? strtotime((string)$t['creationTime']) : false;
        $out[] = [
            'titulo' => trim((string)($t['title'] ?? '')) !== '' ? (string)$t['title'] : 'Tarea',
            'tema' => ($topicId !== '' && isset($temasPorId[$topicId])) ? $temasPorId[$topicId] : null,
            'entrega_ts' => alu_cl_entrega_ts_($t),
            'creada_ts' => $creada !== false ? $creada : null,
            'enlace' => alu_cl_enlace_valido_($t['alternateLink'] ?? null),
            'puntos' => isset($t['maxPoints']) ? (float)$t['maxPoints'] : null,
        ];
    }
    return $out;
}

/* Selección para la tarjeta: próximas primero (entrega ascendente);
   si sobran lugares, vencidas recientes (últimos 14 días, la más
   reciente primero) y al final sin fecha creadas en los últimos
   30 días. Máximo ALU_CL_MAX_TAREAS. */
function alu_cl_seleccionar_($tareas, $ahora) {
    $proximas = [];
    $vencidas = [];
    $sinFecha = [];
    foreach ($tareas as $t) {
        $ts = $t['entrega_ts'] ?? null;
        if ($ts !== null && $ts >= $ahora) {
            $proximas[] = $t;
        } elseif ($ts !== null && $ts >= $ahora - ALU_CL_VENCIDAS_DIAS * 86400) {
            $vencidas[] = $t;
        } elseif ($ts === null && ($t['creada_ts'] ?? null) !== null
                  && $t['creada_ts'] >= $ahora - 30 * 86400) {
            $sinFecha[] = $t;
        }
    }
    usort($proximas, function ($a, $b) { return $a['entrega_ts'] - $b['entrega_ts']; });
    usort($vencidas, function ($a, $b) { return $b['entrega_ts'] - $a['entrega_ts']; });
    usort($sinFecha, function ($a, $b) { return $b['creada_ts'] - $a['creada_ts']; });
    $sel = array_slice(array_merge($proximas, $vencidas, $sinFecha), 0, ALU_CL_MAX_TAREAS);
    foreach ($sel as $i => $t) {
        $sel[$i]['vencida'] = ($t['entrega_ts'] ?? null) !== null && $t['entrega_ts'] < $ahora;
    }
    return $sel;
}

/* Fecha de entrega legible en español, hora local:
   «vie 12 dic, 23:59» / «hoy, 23:59» / «mañana, 07:30». */
function alu_cl_entrega_texto_($ts, $ahora) {
    if ($ts === null) return 'Sin fecha de entrega';
    $dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $hora = date('H:i', $ts);
    if (date('Y-m-d', $ts) === date('Y-m-d', $ahora)) return 'Hoy, ' . $hora;
    if (date('Y-m-d', $ts) === date('Y-m-d', $ahora + 86400)) return 'Mañana, ' . $hora;
    return $dias[(int)date('w', $ts)] . ' ' . (int)date('j', $ts) . ' '
        . $meses[(int)date('n', $ts) - 1] . ', ' . $hora;
}

/* Refresco desde Google con presupuesto de tiempo: token + tareas
   son lo esencial; temas y nombre del curso solo si queda margen
   (su fallo no tumba el refresco: tema null, nombre de la caché).
   Devuelve [cursoNombre, tareasNormalizadas]. Lanza excepción si
   lo esencial falla (token expirado, Google caído, sin permiso). */
function alu_cl_refrescar_($cursoId, $nombrePrevio) {
    $inicio = microtime(true);
    $token = alu_cl_access_token_();
    $crudas = [];
    $pageToken = null;
    $paginas = 0;
    do {
        $params = ['pageSize' => 100];
        if ($pageToken) $params['pageToken'] = $pageToken;
        $resp = alu_cl_get_(
            '/courses/' . rawurlencode($cursoId) . '/courseWork',
            $params, $token, 12
        );
        $items = $resp['courseWork'] ?? [];
        if (is_array($items)) {
            foreach ($items as $it) $crudas[] = $it;
        }
        $pageToken = $resp['nextPageToken'] ?? null;
        $paginas++;
    } while ($pageToken && $paginas < 3 && microtime(true) - $inicio < 20);

    $temasPorId = [];
    if (microtime(true) - $inicio < 15) {
        try {
            $respT = alu_cl_get_(
                '/courses/' . rawurlencode($cursoId) . '/topics',
                ['pageSize' => 100], $token, 8
            );
            foreach (($respT['topic'] ?? []) as $t) {
                $id = (string)($t['topicId'] ?? '');
                $nombre = trim((string)($t['name'] ?? ''));
                if ($id !== '' && $nombre !== '') $temasPorId[$id] = $nombre;
            }
        } catch (Exception $e) {
            /* Sin temas la tarjeta sigue (tema null), como el sync
               de la Fase 15 ante un 403 de topics. */
        }
    }

    $cursoNombre = $nombrePrevio;
    if ($cursoNombre === '' && microtime(true) - $inicio < 20) {
        try {
            $curso = alu_cl_get_('/courses/' . rawurlencode($cursoId), [], $token, 8);
            $cursoNombre = trim((string)($curso['name'] ?? ''));
        } catch (Exception $e) {
            /* El nombre es decorativo: sin él la tarjeta igual va. */
        }
    }

    return [$cursoNombre, alu_cl_normalizar_tareas_($crudas, $temasPorId)];
}

/* Arma la respuesta de la tarjeta desde una lista normalizada. */
function alu_cl_responder_tarjeta_($cursoNombre, $tareas, $desdeCache, $aviso) {
    $ahora = time();
    $sel = alu_cl_seleccionar_($tareas, $ahora);
    $out = [];
    foreach ($sel as $t) {
        $out[] = [
            'titulo' => $t['titulo'],
            'tema' => $t['tema'],
            'entrega' => alu_cl_entrega_texto_($t['entrega_ts'] ?? null, $ahora),
            'vencida' => !empty($t['vencida']),
            'enlace' => $t['enlace'],
            'puntos' => $t['puntos'],
        ];
    }
    if (!count($out) && $aviso === null) {
        $aviso = 'No tienes tareas próximas en Classroom.';
    }
    responder_json([
        'ok' => true,
        'mostrar' => true,
        'curso' => $cursoNombre !== '' ? $cursoNombre : null,
        'tareas' => $out,
        'aviso' => $aviso,
        'desde_cache' => $desdeCache,
    ]);
}

/* ==================== tareas (GET) ==================== */
if ($accion === 'tareas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    /* Sesión primero: sin alumno no hay tarjeta (401, como el resto
       del portal). La BD solo se necesita después; si no conecta,
       fail-open sin tarjeta en vez de un 500 en el Inicio. */
    sesion_iniciar();
    /* Fase 49: la vista previa del maestro también pasa (la
       identidad se resuelve abajo con alu_cl_sesion_). */
    if (empty($_SESSION['alumno_id']) && !vista_previa_activa_()) {
        responder_error('Sesión de alumno inválida o expirada. Entra de nuevo.', 401);
    }
    try {
        $pdo = db();
    } catch (Exception $e) {
        responder_json(['ok' => true, 'mostrar' => false]);
    }
    $s = alu_cl_sesion_($pdo);
    if ($s === null) {
        responder_error('Sesión de alumno inválida o expirada. Entra de nuevo.', 401);
    }
    if (!alu_cl_nivel_con_classroom_($s['nivel'])) {
        responder_json(['ok' => true, 'mostrar' => false]);
    }

    /* Curso del grupo del alumno (classroom_map, Fase 3). Sin
       mapeo, la tarjeta simplemente no aparece. */
    $cursoId = '';
    try {
        $stmt = $pdo->prepare(
            'SELECT course_id FROM classroom_map WHERE nivel = :n AND grado = :g LIMIT 1'
        );
        $stmt->execute([':n' => $s['nivel'], ':g' => $s['grado']]);
        $f = $stmt->fetch();
        if ($f) $cursoId = trim((string)$f['course_id']);
    } catch (Exception $e) {
        $cursoId = '';
    }
    if ($cursoId === '') {
        responder_json(['ok' => true, 'mostrar' => false]);
    }

    $hayCache = alu_cl_asegurar_cache_($pdo);
    $cache = $hayCache ? alu_cl_cache_leer_($pdo, $cursoId) : null;
    $cacheFresca = false;
    if ($cache !== null && $cache['actualizado_en'] !== '') {
        $ts = strtotime($cache['actualizado_en']);
        /* Edad entre -5 min (relojes) y el TTL: una marca en el
           futuro lejano no cuenta como fresca. */
        $cacheFresca = $ts !== false && (time() - $ts) >= -300
            && (time() - $ts) < ALU_CL_CACHE_TTL;
    }
    if ($cacheFresca) {
        alu_cl_responder_tarjeta_($cache['curso_nombre'], $cache['tareas'], true, null);
    }

    if (!alu_cl_configurado_()) {
        if ($cache !== null) {
            alu_cl_responder_tarjeta_(
                $cache['curso_nombre'], $cache['tareas'], true,
                'Classroom no está disponible por ahora; ves la última información guardada.'
            );
        }
        alu_cl_responder_tarjeta_('', [], false, 'Classroom no está disponible por ahora.');
    }

    try {
        list($cursoNombre, $tareas) = alu_cl_refrescar_(
            $cursoId, $cache !== null ? $cache['curso_nombre'] : ''
        );
        if ($hayCache) alu_cl_cache_guardar_($pdo, $cursoId, $cursoNombre, $tareas);
        alu_cl_responder_tarjeta_($cursoNombre, $tareas, false, null);
    } catch (Exception $e) {
        /* Fail-open: caché vencida si la hay; si no, aviso discreto.
           El detalle del error nunca llega al alumno. */
        if ($cache !== null) {
            alu_cl_responder_tarjeta_(
                $cache['curso_nombre'], $cache['tareas'], true,
                'Classroom no está disponible por ahora; ves la última información guardada.'
            );
        }
        alu_cl_responder_tarjeta_('', [], false, 'Classroom no está disponible por ahora.');
    }
}

responder_error('Acción no válida.', 404);

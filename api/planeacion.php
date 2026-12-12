<?php
/* =========================================================================
   api/planeacion.php — Gestión Escolar V 3.1 (Fase 5, Planeación;
   Fase 7, Planeación mensual de Primaria; Fase 9)
   Secuencias didácticas y planes diarios con ayuda de Gemini.

   Equivalente en PHP a PlaneacionService.js (V 2.24) de Apps Script.
   La lógica que se replica, tal cual:
   - Reparto de UNA sesión en inicio / desarrollo / cierre (~20% /
     ~60% / ~20%; 50 min -> 10/30/10). El cierre absorbe el redondeo
     para que la suma sea exactamente la duración.
   - Validación de la secuencia: materia, nivel (Preescolar, Primaria,
     Secundaria o Bachillerato), grado, periodo, tema, propósito,
     sesiones entero 1-20, duración entero 10-180 (defecto 50).
   - Texto de secuencia o de planes: no vacío, máximo 50 000 caracteres.
   - Prompt de la secuencia y prompt de los planes (con la fecha
     «(por definir)»: no se inventan fechas), con la estructura EXACTA
     de texto plano de la especificación.
   - El Doc se genera subiendo HTML a Drive (que lo convierte a Doc),
     en la carpeta «Planeación» (ID abajo); las líneas marcador
     (SESIÓN N —, PLAN — SESIÓN N, PROPÓSITO:, EVALUACIÓN:) van en
     negrita. Título «Secuencia — <Materia> — <Tema>» y
     «Planes diarios — <Materia> — <Tema>».
   - Gemini ASISTE, no condiciona: sin llave, el maestro escribe a
     mano y guarda igual (la acción `generar` da el error claro de
     api/gemini.php; `guardar` no llama a Gemini).
   - Editar una secuencia ya guardada queda fuera (se edita el Doc
     directamente en Drive), igual que en la V 2.24.

   La tabla `planeaciones` ya existe desde la Fase 0. La columna
   `duracion` no venía en el esquema original: se agrega sola con
   ALTER TABLE si falta (SHOW COLUMNS primero; no borra nada).

   FASE 7 — Tipo «Mensual» (planeaciones mensuales de Primaria, mismo
   formato del Word de noviembre de 2026). El flujo «Por tema» queda
   EXACTAMENTE como estaba; lo mensual es un segundo tipo dentro de
   la misma vista y la misma tabla:
   - Columnas nuevas (ver pla_asegurar_columnas_mensual_()): tipo,
     mes, ciclo_escolar, horario, campo_formativo, metodologia,
     proyecto, ejes, problema, contenidos, pda, instrumentos,
     adecuaciones, material, observaciones, sesiones_json.
   - Para una mensual, la columna `tema` guarda el proyecto y
     `proposito` el propósito general del mes, así la lista sigue
     mostrando algo con sentido. `sesiones` cuenta solo las sesiones
     con actividad (las filas sin sesión —CTE, suspensión— no
     cuentan); `sesiones_json` guarda TODAS las filas del cronograma.
   - Datos de la escuela (nombre, CCT, directora) por nivel: se leen
     de Configuración (claves escuela_<nivel>_nombre/cct/directora).
     Los de Primaria tienen valor por defecto aquí y en
     api/configuracion.php (mismo valor en ambos lados); los demás
     niveles quedan en blanco si no hay nada guardado (nunca se
     inventan CCT ni nombres). Docente fijo: Ing. Josué Hernández
     Loyo (es el único docente de la app).
   - La plantilla HTML del Doc mensual sigue el orden EXACTO del Word
     de noviembre (ver pla_html_doc_mensual_()).

   Acciones (?accion=...), todas con sesión (exigir_login):
   - generar        (POST): {datos} → {texto} (borrador con Gemini).
   - guardar        (POST): {datos, texto} → {ok, id, docUrl}.
   - listar         (GET): metadata de las secuencias (la más reciente
     primero), sin los textos completos.
   - obtener        (GET, ?id=): una secuencia completa (con textos).
   - generar_planes (POST): {id} → {texto} (planes con Gemini).
   - guardar_planes (POST): {id, texto} → {ok, docUrl}.
   - generar_sesion (POST, Fase 7): {datos, sesion, indice} →
     {inicio, desarrollo, cierre, producto, evaluacion} (UNA sesión
     mensual con Gemini).
   - generar_propuesta (POST, Fase 7): {datos, sesiones} →
     {pda, adecuaciones} (propuesta de PDA y adecuaciones DUA).
   - sesion_hoy     (GET, Fase 7): ?nivel=&grado=&fecha=AAAA-MM-DD
     → la sesión mensual de esa fecha (o la próxima, o aviso de que
     no hay más sesiones).
   Solo consultas preparadas (sin concatenar valores en el SQL).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/google.php';
require_once __DIR__ . '/gemini_lib.php';
require_once __DIR__ . '/config_store.php';
require_once __DIR__ . '/secuencias-periodo-lib.php'; /* Fase 47 */

/* Carpeta «Planeación» dentro de «Archivos generados» (Drive). */
define('PLA_CARPETA_PLANEACION_ID', '1zeSv7YjGsJMesbvJc_vZUdv_WP5olq5L');

/* Docente de la app: el único docente de Computación. Constante con
   comentario porque el Doc mensual lo escribe siempre igual. */
define('PLA_DOCENTE', 'Ing. Josué Hernández Loyo');

/* Datos de la escuela de Primaria por defecto (mismo valor en
   api/configuracion.php: si cambia en un lado, cambia en el otro).
   Solo Primaria tiene valores por defecto; los demás niveles quedan
   en blanco hasta que Josué guarde sus datos en Configuración. */
define('PLA_ESCUELA_PRIMARIA_NOMBRE', 'ESCUELA PRIMARIA CENTRO ESCOLAR VERACRUZ');
define('PLA_ESCUELA_PRIMARIA_CCT', '30PPR3612P');
define('PLA_ESCUELA_PRIMARIA_DIRECTORA', 'Lic. Luz María Vázquez Castelán');

$PLA_NIVELES = ['Preescolar', 'Primaria', 'Secundaria', 'Bachillerato'];
define('PLA_TEXTO_MAX', 50000);
$PLA_MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$PLA_DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$PLA_MESES_ABREV = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

function pla_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

/* Reparto de una sesión en inicio / desarrollo / cierre (20/60/20).
   Igual que plaRepartoSesion_() en PlaneacionService.js. */
function pla_reparto_sesion_($duracion) {
    $d = (int)$duracion;
    $inicio = (int)round($d * 0.2);
    $desarrollo = (int)round($d * 0.6);
    $cierre = $d - $inicio - $desarrollo;
    return ['inicio' => $inicio, 'desarrollo' => $desarrollo, 'cierre' => $cierre];
}

/* Valida los datos de una secuencia (nueva). Devuelve el objeto
   normalizado o LANZA una Exception con el mensaje. */
function pla_validar_datos_($datos) {
    $d = is_array($datos) ? $datos : [];
    $materia = trim((string)($d['materia'] ?? ''));
    $nivel = trim((string)($d['nivel'] ?? ''));
    $grado = trim((string)($d['grado'] ?? ''));
    $periodo = trim((string)($d['periodo'] ?? ''));
    $tema = trim((string)($d['tema'] ?? ''));
    $proposito = trim((string)($d['proposito'] ?? ''));
    $evaluacion = trim((string)($d['evaluacion'] ?? ''));
    if ($materia === '') throw new Exception('Escribe la materia.');
    if (!in_array($nivel, $GLOBALS['PLA_NIVELES'], true)) {
        throw new Exception('Elige el nivel (Preescolar, Primaria, Secundaria o Bachillerato).');
    }
    if ($grado === '') throw new Exception('Escribe el grado.');
    if ($periodo === '') throw new Exception('Elige el periodo.');
    if ($tema === '') throw new Exception('Escribe el tema.');
    if ($proposito === '') throw new Exception('Escribe el propósito o PDA.');
    $sesiones = $d['sesiones'] ?? null;
    if (!is_numeric($sesiones) || (int)$sesiones != $sesiones || (int)$sesiones < 1 || (int)$sesiones > 20) {
        throw new Exception('El número de sesiones debe ser un entero entre 1 y 20.');
    }
    $duracionRaw = $d['duracion'] ?? null;
    $duracion = ($duracionRaw === '' || $duracionRaw === null) ? 50 : $duracionRaw;
    if (!is_numeric($duracion) || (int)$duracion != $duracion || (int)$duracion < 10 || (int)$duracion > 180) {
        throw new Exception('La duración por sesión debe ser un entero entre 10 y 180 minutos.');
    }
    return [
        'materia' => $materia, 'nivel' => $nivel, 'grado' => $grado,
        'periodo' => $periodo, 'tema' => $tema, 'proposito' => $proposito,
        'sesiones' => (int)$sesiones, 'duracion' => (int)$duracion,
        'evaluacion' => $evaluacion,
    ];
}

/* Valida el texto de una secuencia o de unos planes (no vacío, máximo
   50 000 caracteres). Con la guarda de mbstring (el servidor no tiene
   la extensión; sin ella, mb_strlen lanza un Error fatal y el servidor
   responde HTTP 502). */
function pla_validar_texto_($texto) {
    $t = trim((string)($texto ?? ''));
    if ($t === '') throw new Exception('El texto está vacío. Genera el borrador con Gemini o escríbelo a mano.');
    $largo = function_exists('mb_strlen') ? mb_strlen($t) : strlen($t);
    if ($largo > PLA_TEXTO_MAX) throw new Exception('El texto es muy largo (máximo 50 000 caracteres).');
    return $t;
}

/* Prompt para generar la secuencia completa con Gemini, con la
   estructura EXACTA de texto plano de la especificación. */
function pla_prompt_secuencia_($d) {
    $r = pla_reparto_sesion_($d['duracion']);
    $lineas = [];
    $lineas[] = 'Eres un asistente para un maestro de secundaria y bachillerato en México. Con los siguientes datos, redacta una secuencia didáctica completa en español, en texto plano, con EXACTAMENTE esta estructura:';
    $lineas[] = 'PROPÓSITO: <texto>';
    $lineas[] = 'SESIÓN 1 — <título>';
    $lineas[] = 'Objetivo: <...>';
    $lineas[] = 'Inicio (' . $r['inicio'] . ' min): <...>';
    $lineas[] = 'Desarrollo (' . $r['desarrollo'] . ' min): <...>';
    $lineas[] = 'Cierre (' . $r['cierre'] . ' min): <...>';
    $lineas[] = 'Recursos: <...>';
    $lineas[] = 'SESIÓN 2 — <título>';
    $lineas[] = '...';
    $lineas[] = 'EVALUACIÓN: <...>';
    $lineas[] = '';
    $lineas[] = 'Datos:';
    $lineas[] = '- Materia: ' . $d['materia'];
    $lineas[] = '- Nivel: ' . $d['nivel'] . ' · Grado: ' . $d['grado'];
    $lineas[] = '- Periodo: ' . $d['periodo'];
    $lineas[] = '- Tema: ' . $d['tema'];
    $lineas[] = '- Propósito / PDA: ' . $d['proposito'];
    $lineas[] = '- Número de sesiones: ' . $d['sesiones'] . ' (de ' . $d['duracion'] . ' minutos cada una; cada sesión se reparte en Inicio ' . $r['inicio'] . ' min, Desarrollo ' . $r['desarrollo'] . ' min y Cierre ' . $r['cierre'] . ' min)';
    if ($d['evaluacion'] !== '') $lineas[] = '- Evaluación: ' . $d['evaluacion'];
    $lineas[] = '';
    $lineas[] = 'Usa SOLO los datos dados; no inventes nombres de alumnos, fechas ni hechos. Numera las sesiones de 1 a ' . $d['sesiones'] . '. Devuelve solo el texto de la secuencia, sin encabezados extra ni comillas.';
    return implode("\n", $lineas);
}

/* Prompt para generar los planes diarios desde una secuencia guardada.
   La fecha queda «(por definir)»: no se inventan fechas. */
function pla_prompt_planes_($d, $textoSecuencia) {
    $lineas = [];
    $lineas[] = 'Eres un asistente para un maestro de secundaria y bachillerato en México. Con la siguiente secuencia didáctica, genera UN plan diario por sesión, en español, en texto plano, con EXACTAMENTE esta estructura:';
    $lineas[] = 'PLAN — SESIÓN 1';
    $lineas[] = 'Fecha: (por definir)';
    $lineas[] = 'Objetivo: <...>';
    $lineas[] = 'Actividades: <resumen de inicio/desarrollo/cierre>';
    $lineas[] = 'Materiales: <...>';
    $lineas[] = 'Tarea / Evidencia: <...>';
    $lineas[] = 'PLAN — SESIÓN 2';
    $lineas[] = '...';
    $lineas[] = '';
    $lineas[] = 'Secuencia:';
    $lineas[] = '- Materia: ' . $d['materia'] . ' · Nivel: ' . $d['nivel'] . ' · Grado: ' . $d['grado'] . ' · Periodo: ' . $d['periodo'] . ' · Tema: ' . $d['tema'];
    $lineas[] = '- Número de sesiones: ' . $d['sesiones'];
    $lineas[] = '';
    $lineas[] = $textoSecuencia;
    $lineas[] = '';
    $lineas[] = 'Usa SOLO los datos de la secuencia; no inventes fechas (la fecha queda «(por definir)» para que el maestro la ponga), nombres de alumnos ni hechos. Genera un plan por cada una de las ' . $d['sesiones'] . ' sesiones. Devuelve solo el texto de los planes, sin encabezados extra ni comillas.';
    return implode("\n", $lineas);
}

/* ¿La línea va en negrita en el Doc? Solo las líneas marcador de la
   estructura: SESIÓN N — …, PLAN — SESIÓN N, PROPÓSITO: y EVALUACIÓN: */
function pla_es_linea_negrita_($linea) {
    $l = trim((string)$linea);
    if (preg_match('/^SESIÓN \d+ —/', $l)) return true;
    if (preg_match('/^PLAN — SESIÓN \d+/', $l)) return true;
    if (strpos($l, 'PROPÓSITO:') === 0) return true;
    if (strpos($l, 'EVALUACIÓN:') === 0) return true;
    return false;
}

/* HTML de un Doc de secuencia o de planes: título, datos y el texto
   línea por línea (las marcador en negrita). */
function pla_html_doc_($titulo, $subtitulo, $meta, $texto) {
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $html = '<h1>' . $h($titulo) . '</h1>'
        . '<h2>' . $h($subtitulo) . '</h2>';
    foreach ($meta as $m) $html .= '<p>' . $h($m) . '</p>';
    $lineas = preg_split('/\r\n|\r|\n/', (string)$texto);
    foreach ($lineas as $linea) {
        if (trim($linea) === '') continue;
        $esc = $h($linea);
        $html .= pla_es_linea_negrita_($linea)
            ? '<p><b>' . $esc . '</b></p>'
            : '<p>' . $esc . '</p>';
    }
    return $html;
}

/* Crea el Doc en la carpeta «Planeación» subiendo HTML a Drive.
   Devuelve la URL del Doc. */
function pla_subir_doc_($token, $nombreDoc, $html) {
    $creado = google_drive_subir_(
        ['name' => $nombreDoc, 'mimeType' => 'application/vnd.google-apps.document', 'parents' => [PLA_CARPETA_PLANEACION_ID]],
        $html,
        'text/html; charset=UTF-8',
        $token,
        'crear el documento en Drive'
    );
    $id = (string)($creado['id'] ?? '');
    if ($id === '') throw new Exception('Google creó el documento pero no devolvió su ID.');
    return (string)($creado['webViewLink'] ?? ('https://docs.google.com/document/d/' . $id . '/edit'));
}

/* La tabla `planeaciones` de la Fase 0 no traía la columna `duracion`:
   se agrega si falta (no borra nada). */
function pla_asegurar_duracion_($pdo) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM planeaciones LIKE "duracion"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE planeaciones ADD COLUMN duracion TINYINT UNSIGNED NOT NULL DEFAULT 50 AFTER sesiones');
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue sin la columna (la duración
           queda solo en el texto del Doc); no tumbar la petición. */
    }
}

/* =========================================================================
   FASE 7 — Planeación mensual
   ========================================================================= */

/* Clave de configuración del nivel (minúsculas, sin acentos), igual
   que en api/configuracion.php: preescolar, primaria, secundaria,
   bachillerato. */
function pla_clave_nivel_($nivel) {
    $mapa = ['Preescolar' => 'preescolar', 'Primaria' => 'primaria', 'Secundaria' => 'secundaria', 'Bachillerato' => 'bachillerato'];
    return $mapa[$nivel] ?? 'primaria';
}

/* Datos de la escuela del nivel (nombre, CCT, directora) desde
   Configuración. Primaria tiene valores por defecto (las constantes
   de arriba, mismo valor que en api/configuracion.php); los demás
   niveles devuelven vacío si no hay nada guardado: nunca se inventan
   CCT ni nombres de escuela o directora. */
function pla_datos_escuela_($nivel) {
    $clave = pla_clave_nivel_($nivel);
    $cfg = cfg_leer_varias_([
        'escuela_' . $clave . '_nombre',
        'escuela_' . $clave . '_cct',
        'escuela_' . $clave . '_directora',
    ]);
    $nombre = trim($cfg['escuela_' . $clave . '_nombre']);
    $cct = trim($cfg['escuela_' . $clave . '_cct']);
    $directora = trim($cfg['escuela_' . $clave . '_directora']);
    if ($clave === 'primaria') {
        if ($nombre === '') $nombre = PLA_ESCUELA_PRIMARIA_NOMBRE;
        if ($cct === '') $cct = PLA_ESCUELA_PRIMARIA_CCT;
        if ($directora === '') $directora = PLA_ESCUELA_PRIMARIA_DIRECTORA;
    }
    return ['nombre' => $nombre, 'cct' => $cct, 'directora' => $directora];
}

/* Nombre del mes en español (1-12) o '' si no es válido. */
function pla_mes_nombre_($numero) {
    $n = (int)$numero;
    if ($n < 1 || $n > 12) return '';
    return $GLOBALS['PLA_MESES'][$n - 1];
}

/* Número de mes (1-12) de un nombre en español, o 0 si no es válido. */
function pla_mes_numero_($mes) {
    $i = array_search(trim((string)$mes), $GLOBALS['PLA_MESES'], true);
    return $i === false ? 0 : $i + 1;
}

/* Día de la semana en español de una fecha AAAA-MM-DD. */
function pla_dia_semana_($fecha) {
    $ts = strtotime((string)$fecha);
    if ($ts === false) return '';
    return $GLOBALS['PLA_DIAS'][(int)date('w', $ts)];
}

/* Fecha corta estilo Word: «Martes 10/Nov/2026». */
function pla_fecha_corta_($fecha) {
    $ts = strtotime((string)$fecha);
    if ($ts === false) return (string)$fecha;
    $dia = $GLOBALS['PLA_DIAS'][(int)date('w', $ts)];
    $mes = $GLOBALS['PLA_MESES_ABREV'][(int)date('n', $ts) - 1];
    return $dia . ' ' . (int)date('j', $ts) . '/' . $mes . '/' . date('Y', $ts);
}

/* Año del Doc mensual: año de la primera sesión con fecha; si no hay
   ninguna, el primer año del ciclo escolar; si tampoco hay ciclo,
   el año actual (la propuesta no exige mes ni ciclo). */
function pla_anio_mensual_($d) {
    foreach ($d['sesiones'] as $s) {
        if (!empty($s['fecha'])) return (int)substr($s['fecha'], 0, 4);
    }
    $partes = explode('-', (string)($d['ciclo_escolar'] ?? ''));
    $y = (int)($partes[0] ?? 0);
    return $y > 0 ? $y : (int)date('Y');
}

/* Mayúsculas con guarda de mbstring (el servidor no tiene la
   extensión; sin la guarda, mb_strtoupper lanza un Error fatal). */
function pla_mayus_($s) {
    return function_exists('mb_strtoupper') ? mb_strtoupper((string)$s, 'UTF-8') : strtoupper((string)$s);
}

/* Valida UNA fila de sesión mensual. Devuelve la fila normalizada o
   LANZA una Exception. $i es el número de fila (para el mensaje). */
function pla_validar_sesion_mensual_($s, $i) {
    $s = is_array($s) ? $s : [];
    $fecha = trim((string)($s['fecha'] ?? ''));
    $temaManual = trim((string)($s['tema_manual'] ?? ''));
    $pagina = trim((string)($s['pagina'] ?? ''));
    $sinSesion = !empty($s['sin_sesion']);
    $motivo = trim((string)($s['motivo'] ?? ''));
    $inicio = trim((string)($s['inicio'] ?? ''));
    $desarrollo = trim((string)($s['desarrollo'] ?? ''));
    $cierre = trim((string)($s['cierre'] ?? ''));
    $producto = trim((string)($s['producto'] ?? ''));
    $evaluacion = trim((string)($s['evaluacion'] ?? ''));
    if ($fecha === '') throw new Exception('La sesión ' . $i . ' no tiene fecha.');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        throw new Exception('La fecha de la sesión ' . $i . ' no es válida (AAAA-MM-DD).');
    }
    list($y, $m, $dia) = array_map('intval', explode('-', $fecha));
    if (!checkdate($m, $dia, $y)) {
        throw new Exception('La fecha de la sesión ' . $i . ' no es válida.');
    }
    if ($sinSesion) {
        if ($motivo === '') throw new Exception('La sesión ' . $i . ' está marcada sin sesión: escribe el motivo (ej. Consejo Técnico Escolar - CTE).');
    } else {
        if ($temaManual === '') throw new Exception('La sesión ' . $i . ' no tiene tema del manual.');
    }
    return [
        'n' => $i, 'fecha' => $fecha, 'dia' => pla_dia_semana_($fecha),
        'tema_manual' => $sinSesion ? 'SUSPENSIÓN DE LABORES DOCENTES' : $temaManual,
        'pagina' => $pagina, 'inicio' => $inicio, 'desarrollo' => $desarrollo,
        'cierre' => $cierre, 'producto' => $producto, 'evaluacion' => $evaluacion,
        'sin_sesion' => $sinSesion, 'motivo' => $motivo,
    ];
}

/* Valida los datos de una planeación mensual. Devuelve el objeto
   normalizado o LANZA una Exception con el mensaje. Para la mensual,
   la columna `tema` guarda el proyecto y `proposito` el propósito
   general del mes. */
function pla_validar_mensual_($datos) {
    $d = is_array($datos) ? $datos : [];
    $materia = trim((string)($d['materia'] ?? ''));
    $nivel = trim((string)($d['nivel'] ?? ''));
    $grado = trim((string)($d['grado'] ?? ''));
    $periodo = trim((string)($d['periodo'] ?? ''));
    $mes = trim((string)($d['mes'] ?? ''));
    $ciclo = trim((string)($d['ciclo_escolar'] ?? ''));
    $horario = trim((string)($d['horario'] ?? ''));
    $proyecto = trim((string)($d['proyecto'] ?? ''));
    $proposito = trim((string)($d['proposito'] ?? ''));
    if ($materia === '') throw new Exception('Escribe la materia.');
    if (!in_array($nivel, $GLOBALS['PLA_NIVELES'], true)) {
        throw new Exception('Elige el nivel (Preescolar, Primaria, Secundaria o Bachillerato).');
    }
    if ($grado === '') throw new Exception('Escribe el grado.');
    if ($periodo === '') throw new Exception('Elige el periodo.');
    if (!in_array($mes, $GLOBALS['PLA_MESES'], true)) {
        throw new Exception('Elige el mes (enero a diciembre).');
    }
    if (!preg_match('/^\d{4}-\d{4}$/', $ciclo)) {
        throw new Exception('El ciclo escolar debe tener el formato AAAA-AAAA (ej. 2026-2027).');
    }
    list($y1, $y2) = array_map('intval', explode('-', $ciclo));
    if ($y2 !== $y1 + 1) {
        throw new Exception('El ciclo escolar debe ser dos años seguidos (ej. 2026-2027).');
    }
    if ($horario === '') throw new Exception('Escribe el horario (ej. Martes de 12:00 a 13:00 hrs).');
    if ($proyecto === '') throw new Exception('Escribe el proyecto del mes.');
    if ($proposito === '') throw new Exception('Escribe el propósito general del mes.');
    $duracionRaw = $d['duracion'] ?? null;
    $duracion = ($duracionRaw === '' || $duracionRaw === null) ? 50 : $duracionRaw;
    if (!is_numeric($duracion) || (int)$duracion != $duracion || (int)$duracion < 10 || (int)$duracion > 180) {
        throw new Exception('La duración por sesión debe ser un entero entre 10 y 180 minutos.');
    }
    $sesionesRaw = $d['sesiones'] ?? null;
    if (!is_array($sesionesRaw) || count($sesionesRaw) < 1 || count($sesionesRaw) > 20) {
        throw new Exception('La planeación mensual necesita entre 1 y 20 sesiones.');
    }
    $sesiones = [];
    $i = 0;
    foreach ($sesionesRaw as $fila) {
        $i++;
        $sesiones[] = pla_validar_sesion_mensual_($fila, $i);
    }
    return [
        'materia' => $materia, 'nivel' => $nivel, 'grado' => $grado,
        'periodo' => $periodo, 'mes' => $mes, 'ciclo_escolar' => $ciclo,
        'horario' => $horario, 'proyecto' => $proyecto, 'proposito' => $proposito,
        'campo_formativo' => trim((string)($d['campo_formativo'] ?? '')),
        'metodologia' => trim((string)($d['metodologia'] ?? '')),
        'ejes' => trim((string)($d['ejes'] ?? '')),
        'problema' => trim((string)($d['problema'] ?? '')),
        'contenidos' => trim((string)($d['contenidos'] ?? '')),
        'pda' => trim((string)($d['pda'] ?? '')),
        'instrumentos' => trim((string)($d['instrumentos'] ?? '')),
        'adecuaciones' => trim((string)($d['adecuaciones'] ?? '')),
        'material' => trim((string)($d['material'] ?? '')),
        'observaciones' => trim((string)($d['observaciones'] ?? '')),
        'sesiones' => $sesiones, 'duracion' => (int)$duracion,
    ];
}

/* Validación MÍNIMA para generar UNA sesión (generar_sesion, Fase 7):
   solo materia, nivel, grado y duración (defecto 50). Propósito y PDA
   son opcionales: si vienen, van en el prompt; si no, no se incluyen.
   NO exige mes, ciclo escolar, horario, proyecto ni las demás filas
   del formulario (que arranca con 3 filas vacías): el botón por fila
   genera una sola sesión sin rehacer el mes (propuesta §4.2). */
function pla_validar_minimo_sesion_($datos) {
    $d = is_array($datos) ? $datos : [];
    $materia = trim((string)($d['materia'] ?? ''));
    $nivel = trim((string)($d['nivel'] ?? ''));
    $grado = trim((string)($d['grado'] ?? ''));
    if ($materia === '') throw new Exception('Escribe la materia.');
    if (!in_array($nivel, $GLOBALS['PLA_NIVELES'], true)) {
        throw new Exception('Elige el nivel (Preescolar, Primaria, Secundaria o Bachillerato).');
    }
    if ($grado === '') throw new Exception('Escribe el grado.');
    $duracionRaw = $d['duracion'] ?? null;
    $duracion = ($duracionRaw === '' || $duracionRaw === null) ? 50 : $duracionRaw;
    if (!is_numeric($duracion) || (int)$duracion != $duracion || (int)$duracion < 10 || (int)$duracion > 180) {
        throw new Exception('La duración por sesión debe ser un entero entre 10 y 180 minutos.');
    }
    return [
        'materia' => $materia, 'nivel' => $nivel, 'grado' => $grado,
        'duracion' => (int)$duracion,
        'proposito' => trim((string)($d['proposito'] ?? '')),
        'pda' => trim((string)($d['pda'] ?? '')),
    ];
}

/* Validación MÍNIMA para proponer PDA y adecuaciones (generar_propuesta,
   Fase 7): solo materia, nivel, grado y el arreglo de sesiones. Las
   filas vacías (sin fecha, sin tema y sin marca de suspensión) se
   ignoran; cada fila con contenido necesita tema del manual, salvo
   sin_sesion (que se salta en la propuesta). NO exige mes, ciclo,
   horario, proyecto ni propósito: el formulario puede estar incompleto. */
function pla_validar_minimo_propuesta_($datos, $sesionesRaw) {
    $d = is_array($datos) ? $datos : [];
    $materia = trim((string)($d['materia'] ?? ''));
    $nivel = trim((string)($d['nivel'] ?? ''));
    $grado = trim((string)($d['grado'] ?? ''));
    if ($materia === '') throw new Exception('Escribe la materia.');
    if (!in_array($nivel, $GLOBALS['PLA_NIVELES'], true)) {
        throw new Exception('Elige el nivel (Preescolar, Primaria, Secundaria o Bachillerato).');
    }
    if ($grado === '') throw new Exception('Escribe el grado.');
    if (!is_array($sesionesRaw) || count($sesionesRaw) < 1) {
        throw new Exception('Agrega al menos una sesión con su tema del manual.');
    }
    $sesiones = [];
    $i = 0;
    foreach ($sesionesRaw as $fila) {
        $i++;
        $fila = is_array($fila) ? $fila : [];
        $fecha = trim((string)($fila['fecha'] ?? ''));
        $temaManual = trim((string)($fila['tema_manual'] ?? ''));
        $pagina = trim((string)($fila['pagina'] ?? ''));
        $sinSesion = !empty($fila['sin_sesion']);
        $motivo = trim((string)($fila['motivo'] ?? ''));
        /* Fila vacía: se ignora, no se rechaza (el formulario arranca
           con filas vacías). */
        if ($fecha === '' && $temaManual === '' && $pagina === '' && $motivo === '' && !$sinSesion) continue;
        if ($sinSesion) {
            $sesiones[] = [
                'n' => $i, 'fecha' => $fecha, 'dia' => $fecha !== '' ? pla_dia_semana_($fecha) : '',
                'tema_manual' => 'SUSPENSIÓN DE LABORES DOCENTES', 'pagina' => $pagina,
                'inicio' => '', 'desarrollo' => '', 'cierre' => '',
                'producto' => '', 'evaluacion' => '',
                'sin_sesion' => true, 'motivo' => $motivo,
            ];
            continue;
        }
        if ($temaManual === '') throw new Exception('La sesión ' . $i . ' no tiene tema del manual.');
        if ($fecha !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                throw new Exception('La fecha de la sesión ' . $i . ' no es válida (AAAA-MM-DD).');
            }
            list($y, $m, $dia) = array_map('intval', explode('-', $fecha));
            if (!checkdate($m, $dia, $y)) {
                throw new Exception('La fecha de la sesión ' . $i . ' no es válida.');
            }
        }
        $sesiones[] = [
            'n' => $i, 'fecha' => $fecha, 'dia' => $fecha !== '' ? pla_dia_semana_($fecha) : '',
            'tema_manual' => $temaManual, 'pagina' => $pagina,
            'inicio' => '', 'desarrollo' => '', 'cierre' => '',
            'producto' => '', 'evaluacion' => '',
            'sin_sesion' => false, 'motivo' => $motivo,
        ];
    }
    if (count($sesiones) < 1) {
        throw new Exception('Agrega al menos una sesión con su tema del manual.');
    }
    return [
        'materia' => $materia, 'nivel' => $nivel, 'grado' => $grado,
        'mes' => trim((string)($d['mes'] ?? '')),
        'ciclo_escolar' => trim((string)($d['ciclo_escolar'] ?? '')),
        'proyecto' => trim((string)($d['proyecto'] ?? '')),
        'proposito' => trim((string)($d['proposito'] ?? '')),
        'sesiones' => $sesiones,
    ];
}

/* Número de sesiones con actividad (las filas sin sesión no cuentan). */
function pla_contar_sesiones_reales_($sesiones) {
    $n = 0;
    foreach ($sesiones as $s) if (empty($s['sin_sesion'])) $n++;
    return $n;
}

/* Primera fecha (la más temprana) de las sesiones, o '' si no hay. */
function pla_primera_fecha_($sesiones) {
    $primera = '';
    foreach ($sesiones as $s) {
        if (!empty($s['fecha']) && ($primera === '' || $s['fecha'] < $primera)) $primera = $s['fecha'];
    }
    return $primera;
}

/* Prompt para generar UNA sesión mensual con Gemini: Inicio,
   Desarrollo y Cierre, más Producto y Evaluación, para ESTA sesión.
   La fecha, el tema del manual y la página los pone el maestro:
   Gemini solo redacta. */
function pla_prompt_sesion_($d, $s) {
    $r = pla_reparto_sesion_($d['duracion']);
    $lineas = [];
    $lineas[] = 'Eres un asistente para un maestro de primaria en México. Con los siguientes datos, redacta la secuencia didáctica de UNA sesión en español, en texto plano, con EXACTAMENTE esta estructura:';
    $lineas[] = 'INICIO: <texto>';
    $lineas[] = 'DESARROLLO: <texto>';
    $lineas[] = 'CIERRE: <texto>';
    $lineas[] = 'PRODUCTO: <texto>';
    $lineas[] = 'EVALUACIÓN: <texto>';
    $lineas[] = '';
    $lineas[] = 'Datos de ESTA sesión:';
    $lineas[] = '- Materia: ' . $d['materia'] . ' · Nivel: ' . $d['nivel'] . ' · Grado: ' . $d['grado'];
    $lineas[] = '- Fecha: ' . $s['fecha'] . ' (' . $s['dia'] . ')';
    $lineas[] = '- Tema del manual: ' . $s['tema_manual'];
    if ($s['pagina'] !== '') $lineas[] = '- Página del manual: ' . $s['pagina'];
    if (($d['proposito'] ?? '') !== '') $lineas[] = '- Propósito general del mes: ' . $d['proposito'];
    if (($d['pda'] ?? '') !== '') $lineas[] = '- PDA: ' . $d['pda'];
    $lineas[] = '- Duración: ' . $d['duracion'] . ' minutos (Inicio ' . $r['inicio'] . ' min, Desarrollo ' . $r['desarrollo'] . ' min, Cierre ' . $r['cierre'] . ' min)';
    $lineas[] = '';
    $lineas[] = 'Usa SOLO los datos dados; no inventes fechas, temas del manual ni páginas. Devuelve solo las cinco líneas con su etiqueta, sin encabezados extra ni comillas.';
    return implode("\n", $lineas);
}

/* Extrae del texto de Gemini las partes INICIO / DESARROLLO / CIERRE /
   PRODUCTO / EVALUACIÓN. Devuelve las cinco claves (vacías si no se
   encontró la etiqueta). */
function pla_extraer_sesion_($texto) {
    $partes = ['inicio' => '', 'desarrollo' => '', 'cierre' => '', 'producto' => '', 'evaluacion' => ''];
    $etiquetas = [
        'inicio' => 'INICIO', 'desarrollo' => 'DESARROLLO', 'cierre' => 'CIERRE',
        'producto' => 'PRODUCTO', 'evaluacion' => 'EVALUACI[ÓO]N',
    ];
    foreach ($etiquetas as $clave => $et) {
        if (preg_match('/' . $et . '\s*:\s*(.*?)(?=\n\s*(?:INICIO|DESARROLLO|CIERRE|PRODUCTO|EVALUACI[ÓO]N)\s*:|\z)/si', (string)$texto, $m)) {
            $partes[$clave] = trim($m[1]);
        }
    }
    return $partes;
}

/* Prompt para proponer la PDA y las adecuaciones DUA (TEA/TDAH) del
   mes a partir de los temas del manual. El maestro las corrige a mano:
   son una propuesta, no el texto final. */
function pla_prompt_propuesta_($d) {
    $lineas = [];
    $lineas[] = 'Eres un asistente para un maestro de primaria en México. Con los siguientes datos, propón en español, en texto plano, con EXACTAMENTE esta estructura:';
    $lineas[] = 'PDA: <propósitos de aprendizaje del mes, en 2 o 3 frases>';
    $lineas[] = 'ADECUACIONES: <ajustes razonables DUA para alumnos con TEA y con TDAH, en 2 o 3 frases>';
    $lineas[] = '';
    $lineas[] = 'Datos del mes:';
    $lineaMes = '- Materia: ' . $d['materia'] . ' · Nivel: ' . $d['nivel'] . ' · Grado: ' . $d['grado'];
    if (($d['mes'] ?? '') !== '') $lineaMes .= ' · Mes: ' . $d['mes'] . ' ' . pla_anio_mensual_($d);
    $lineas[] = $lineaMes;
    if (($d['proyecto'] ?? '') !== '') $lineas[] = '- Proyecto: ' . $d['proyecto'];
    if (($d['proposito'] ?? '') !== '') $lineas[] = '- Propósito general: ' . $d['proposito'];
    $lineas[] = '- Temas del manual del mes:';
    foreach ($d['sesiones'] as $s) {
        if (!empty($s['sin_sesion'])) continue;
        $lineas[] = '  * ' . $s['tema_manual'] . ($s['pagina'] !== '' ? ' (Pág. ' . $s['pagina'] . ')' : '');
    }
    $lineas[] = '';
    $lineas[] = 'Usa SOLO los datos dados; no inventes temas del manual ni páginas. Devuelve solo las dos líneas con su etiqueta, sin encabezados extra ni comillas.';
    return implode("\n", $lineas);
}

/* Extrae PDA y ADECUACIONES del texto de Gemini. */
function pla_extraer_propuesta_($texto) {
    $pda = '';
    $adec = '';
    if (preg_match('/PDA\s*:\s*(.*?)(?=\n\s*ADECUACIONES\s*:|\z)/si', (string)$texto, $m)) $pda = trim($m[1]);
    if (preg_match('/ADECUACIONES\s*:\s*(.*?)\s*$/si', (string)$texto, $m)) $adec = trim($m[1]);
    return ['pda' => $pda, 'adecuaciones' => $adec];
}

/* Versión en texto plano del mes (mismo contenido que el Doc, para
   «Ver texto» y como base de los planes diarios). */
function pla_texto_mensual_($d, $esc) {
    $anio = pla_anio_mensual_($d);
    $reales = pla_contar_sesiones_reales_($d['sesiones']);
    $l = [];
    $l[] = 'PLANEACIÓN MENSUAL — ' . $d['materia'] . ' — ' . $d['grado'] . ' — ' . $d['mes'] . ' ' . $anio;
    if ($esc['nombre'] !== '') $l[] = $esc['nombre'];
    if ($esc['cct'] !== '') $l[] = 'CCT: ' . $esc['cct'] . ' | PLANEACIONES DIDÁCTICAS MENSUALES DE COMPUTACIÓN';
    $l[] = 'CICLO ESCOLAR ' . $d['ciclo_escolar'] . ' | MES DE ' . pla_mayus_($d['mes']) . ' | ' . $d['grado'] . ' ' . pla_mayus_($d['nivel']) . ' — ' . pla_mayus_($d['materia']);
    $l[] = '';
    $l[] = 'Docente: ' . PLA_DOCENTE;
    if ($esc['directora'] !== '') $l[] = 'Dirección General: ' . $esc['directora'];
    $l[] = 'Asignatura: ' . $d['materia'];
    $l[] = 'Grado y Grupo: ' . $d['grado'] . ' ' . $d['nivel'];
    $l[] = 'Periodo / Horario: Mes de ' . $d['mes'] . ' (' . $d['horario'] . ')';
    $l[] = '';
    $l[] = 'Campo Formativo: ' . $d['campo_formativo'];
    $l[] = 'Metodología: ' . $d['metodologia'];
    $l[] = 'Proyecto: ' . $d['proyecto'];
    $l[] = '';
    $l[] = 'Ejes Articuladores: ' . $d['ejes'];
    $l[] = 'Tema o situación problema: ' . $d['problema'];
    $l[] = '';
    $l[] = 'Propósito: ' . $d['proposito'];
    $l[] = 'Contenidos: ' . $d['contenidos'];
    $l[] = 'PDA: ' . $d['pda'];
    $l[] = '';
    $l[] = 'CRONOGRAMA DE ACTIVIDADES (' . $reales . ' sesiones de ' . $d['duracion'] . ' minutos)';
    foreach ($d['sesiones'] as $s) {
        $l[] = '';
        if (!empty($s['sin_sesion'])) {
            $l[] = 'SESIÓN ' . $s['n'] . ' — ' . pla_fecha_corta_($s['fecha']) . ' — Sin sesión';
            $l[] = 'SUSPENSIÓN DE LABORES DOCENTES (' . $s['motivo'] . ')';
            continue;
        }
        $l[] = 'SESIÓN ' . $s['n'] . ' — ' . pla_fecha_corta_($s['fecha']) . ' — ' . $s['tema_manual']
            . ($s['pagina'] !== '' ? ' (Pág. ' . $s['pagina'] . ')' : '');
        if ($s['inicio'] !== '') $l[] = 'Inicio: ' . $s['inicio'];
        if ($s['desarrollo'] !== '') $l[] = 'Desarrollo: ' . $s['desarrollo'];
        if ($s['cierre'] !== '') $l[] = 'Cierre: ' . $s['cierre'];
        if ($s['producto'] !== '') $l[] = 'Producto: ' . $s['producto'];
        if ($s['evaluacion'] !== '') $l[] = 'Evaluación: ' . $s['evaluacion'];
    }
    $l[] = '';
    $l[] = 'Instrumentos de evaluación: ' . $d['instrumentos'];
    $l[] = 'Adecuaciones / Ajustes razonables (DUA / TEA / TDAH): ' . $d['adecuaciones'];
    $l[] = 'Material didáctico: ' . $d['material'];
    $l[] = 'Observaciones: ' . $d['observaciones'];
    return implode("\n", $l);
}

/* HTML del Doc mensual, en el orden EXACTO del Word de noviembre:
   (1) encabezado con escuela y CCT; (2) datos generales; (3) campo
   formativo / metodología / proyecto; (4) ejes / problema;
   (5) propósito / contenidos y PDA; (6) cronograma en tabla;
   (7) instrumentos; (8) adecuaciones; (9) material;
   (10) observaciones; (11) firmas. Todo escapado con htmlspecialchars.
   Si el nivel no tiene datos guardados, esos campos quedan en blanco
   (no se inventa nada). */
function pla_html_doc_mensual_($d, $esc) {
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $anio = pla_anio_mensual_($d);
    $html = '';
    if ($esc['nombre'] !== '') $html .= '<h1>' . $h($esc['nombre']) . '</h1>';
    $sub = '';
    if ($esc['cct'] !== '') $sub .= 'CCT: ' . $esc['cct'] . ' | ';
    $sub .= 'PLANEACIONES DIDÁCTICAS MENSUALES DE COMPUTACIÓN';
    $html .= '<p><b>' . $h($sub) . '</b></p>';
    $html .= '<p><b>' . $h('CICLO ESCOLAR ' . $d['ciclo_escolar'] . ' | MES DE ' . pla_mayus_($d['mes']) . ' | ' . $d['grado'] . ' ' . pla_mayus_($d['nivel']) . ' — ' . pla_mayus_($d['materia'])) . '</b></p>';
    /* (2) Datos generales. */
    $html .= '<table border="1" cellpadding="6" cellspacing="0"><tbody>';
    $html .= '<tr><td><b>DOCENTE:</b></td><td>' . $h(PLA_DOCENTE) . '</td></tr>';
    $html .= '<tr><td><b>DIRECCIÓN GENERAL:</b></td><td>' . $h($esc['directora']) . '</td></tr>';
    $html .= '<tr><td><b>ASIGNATURA:</b></td><td>' . $h($d['materia']) . '</td></tr>';
    $html .= '<tr><td><b>GRADO Y GRUPO:</b></td><td>' . $h($d['grado'] . ' ' . $d['nivel']) . '</td></tr>';
    $html .= '<tr><td><b>PERIODO / HORARIO:</b></td><td>' . $h('Mes de ' . $d['mes'] . ' (' . $d['horario'] . ')') . '</td></tr>';
    $html .= '</tbody></table>';
    /* (3) Campo formativo / metodología / proyecto. */
    $html .= '<h2>CAMPO FORMATIVO / METODOLOGÍA / PROYECTO</h2>';
    $html .= '<p>Campo Formativo: ' . $h($d['campo_formativo']) . '<br>Metodología: ' . $h($d['metodologia']) . '<br>Proyecto: ' . $h($d['proyecto']) . '</p>';
    /* (4) Ejes / problema. */
    $html .= '<h2>EJES ARTICULADORES / TEMA O SITUACIÓN PROBLEMA</h2>';
    $html .= '<p>Ejes Articuladores: ' . $h($d['ejes']) . '<br>Problema: ' . $h($d['problema']) . '</p>';
    /* (5) Propósito / contenidos y PDA. */
    $html .= '<h2>PROPÓSITO / CONTENIDOS Y PDA</h2>';
    $html .= '<p>Propósito: ' . $h($d['proposito']) . '<br>Contenidos: ' . $h($d['contenidos']) . '<br>PDA: ' . $h($d['pda']) . '</p>';
    /* (6) Cronograma en tabla. */
    $html .= '<h2>CRONOGRAMA DE ACTIVIDADES</h2>';
    $html .= '<table border="1" cellpadding="6" cellspacing="0"><thead><tr>'
        . '<th>FECHA / SESIÓN</th><th>TEMA DEL MANUAL</th>'
        . '<th>SECUENCIA DIDÁCTICA (INICIO, DESARROLLO, CIERRE)</th>'
        . '<th>PRODUCTO Y EVALUACIÓN</th></tr></thead><tbody>';
    foreach ($d['sesiones'] as $s) {
        $html .= '<tr>';
        if (!empty($s['sin_sesion'])) {
            $html .= '<td>' . $h(pla_fecha_corta_($s['fecha'])) . '<br>Sin sesión</td>'
                . '<td><b>SUSPENSIÓN DE LABORES DOCENTES</b><br>(' . $h($s['motivo']) . ')</td>'
                . '<td>Sin actividad presencial por ' . $h($s['motivo']) . '.</td>'
                . '<td>N/A (Suspensión Oficial)</td>';
        } else {
            $tema = $s['tema_manual'] . ($s['pagina'] !== '' ? ' (Pág. ' . $s['pagina'] . ')' : '');
            $partesSec = [];
            if ($s['inicio'] !== '') $partesSec[] = $h('Inicio: ' . $s['inicio']);
            if ($s['desarrollo'] !== '') $partesSec[] = $h('Desarrollo: ' . $s['desarrollo']);
            if ($s['cierre'] !== '') $partesSec[] = $h('Cierre: ' . $s['cierre']);
            $sec = implode('<br>', $partesSec);
            $partesProd = [];
            if ($s['producto'] !== '') $partesProd[] = $h('Producto: ' . $s['producto']);
            if ($s['evaluacion'] !== '') $partesProd[] = $h('Evaluación: ' . $s['evaluacion']);
            $prod = implode('<br>', $partesProd);
            $html .= '<td>' . $h(pla_fecha_corta_($s['fecha'])) . '<br>Sesión ' . $s['n'] . '</td>'
                . '<td>' . $h($tema) . '</td>'
                . '<td>' . $sec . '</td>'
                . '<td>' . $prod . '</td>';
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table>';
    /* (7)-(10) Instrumentos, adecuaciones, material, observaciones. */
    $html .= '<h2>INSTRUMENTOS DE EVALUACIÓN</h2><p>' . $h($d['instrumentos']) . '</p>';
    $html .= '<h2>ADECUACIONES / AJUSTES RAZONABLES (DUA / TEA / TDAH)</h2><p>' . $h($d['adecuaciones']) . '</p>';
    $html .= '<h2>MATERIAL DIDÁCTICO</h2><p>' . $h($d['material']) . '</p>';
    $html .= '<h2>OBSERVACIONES</h2><p>' . $h($d['observaciones']) . '</p>';
    /* (11) Firmas. */
    $html .= '<table border="0" cellpadding="6" cellspacing="0"><tbody><tr>'
        . '<td>________________________________________<br><b>Elaboró</b><br>' . $h(PLA_DOCENTE) . '<br>Docente de Computación</td>'
        . '<td>________________________________________<br><b>Dirección</b><br>' . $h($esc['directora']) . '<br>Directora Escolar</td>'
        . '</tr></tbody></table>';
    return $html;
}

/* Prompt de los planes diarios de una mensual: UN plan por sesión,
   con su fecha REAL y su tema del manual (nunca «(por definir)»).
   Las filas sin sesión no llevan plan. */
function pla_prompt_planes_mensual_($d, $textoMensual) {
    $lineas = [];
    $lineas[] = 'Eres un asistente para un maestro de primaria en México. Con la siguiente planeación mensual, genera UN plan diario por sesión, en español, en texto plano, con EXACTAMENTE esta estructura:';
    $lineas[] = 'PLAN — SESIÓN 1';
    $lineas[] = 'Fecha: <la fecha real de esa sesión, tal como viene en la planeación>';
    $lineas[] = 'Tema del manual: <el tema de esa sesión>';
    $lineas[] = 'Objetivo: <...>';
    $lineas[] = 'Actividades: <resumen de inicio/desarrollo/cierre>';
    $lineas[] = 'Materiales: <...>';
    $lineas[] = 'Tarea / Evidencia: <...>';
    $lineas[] = 'PLAN — SESIÓN 2';
    $lineas[] = '...';
    $lineas[] = '';
    $lineas[] = 'Planeación mensual:';
    $lineas[] = '- Materia: ' . $d['materia'] . ' · Nivel: ' . $d['nivel'] . ' · Grado: ' . $d['grado'] . ' · Periodo: ' . $d['periodo'] . ' · Mes: ' . $d['mes'] . ' · Proyecto: ' . $d['proyecto'];
    $lineas[] = '- Sesiones con su fecha real:';
    foreach ($d['sesiones'] as $s) {
        if (!empty($s['sin_sesion'])) continue;
        $lineas[] = '  * Sesión ' . $s['n'] . ' — ' . $s['fecha'] . ' (' . $s['dia'] . ') — ' . $s['tema_manual'] . ($s['pagina'] !== '' ? ' (Pág. ' . $s['pagina'] . ')' : '');
    }
    $lineas[] = '';
    $lineas[] = $textoMensual;
    $lineas[] = '';
    $lineas[] = 'Usa SOLO los datos de la planeación; no inventes fechas (usa las fechas reales de arriba), nombres de alumnos ni hechos. Genera un plan por cada sesión con actividad (' . pla_contar_sesiones_reales_($d['sesiones']) . ' planes). Devuelve solo el texto de los planes, sin encabezados extra ni comillas.';
    return implode("\n", $lineas);
}

/* Las 16 columnas nuevas de la Fase 7: se agregan si faltan (mismo
   patrón que pla_asegurar_duracion_(): SHOW COLUMNS primero, sin
   tumbar la petición si falla). */
function pla_asegurar_columnas_mensual_($pdo) {
    $columnas = [
        ['tipo', "ADD COLUMN tipo ENUM('tema','mensual') NOT NULL DEFAULT 'tema' AFTER evaluacion"],
        ['mes', 'ADD COLUMN mes VARCHAR(20) NULL AFTER tipo'],
        ['ciclo_escolar', 'ADD COLUMN ciclo_escolar VARCHAR(20) NULL AFTER mes'],
        ['horario', 'ADD COLUMN horario VARCHAR(60) NULL AFTER ciclo_escolar'],
        ['campo_formativo', 'ADD COLUMN campo_formativo TEXT NULL AFTER horario'],
        ['metodologia', 'ADD COLUMN metodologia VARCHAR(200) NULL AFTER campo_formativo'],
        ['proyecto', 'ADD COLUMN proyecto VARCHAR(200) NULL AFTER metodologia'],
        ['ejes', 'ADD COLUMN ejes TEXT NULL AFTER proyecto'],
        ['problema', 'ADD COLUMN problema TEXT NULL AFTER ejes'],
        ['contenidos', 'ADD COLUMN contenidos TEXT NULL AFTER problema'],
        ['pda', 'ADD COLUMN pda TEXT NULL AFTER contenidos'],
        ['instrumentos', 'ADD COLUMN instrumentos TEXT NULL AFTER pda'],
        ['adecuaciones', 'ADD COLUMN adecuaciones TEXT NULL AFTER instrumentos'],
        ['material', 'ADD COLUMN material TEXT NULL AFTER adecuaciones'],
        ['observaciones', 'ADD COLUMN observaciones TEXT NULL AFTER material'],
        ['sesiones_json', 'ADD COLUMN sesiones_json MEDIUMTEXT NULL AFTER observaciones'],
    ];
    try {
        foreach ($columnas as $c) {
            $cols = $pdo->query('SHOW COLUMNS FROM planeaciones LIKE "' . $c[0] . '"')->fetchAll();
            if (!count($cols)) {
                $pdo->exec('ALTER TABLE planeaciones ' . $c[1]);
            }
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue sin las columnas (las
           mensuales no se podrán guardar); no tumbar la petición. */
    }
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}
pla_asegurar_duracion_($pdo);
pla_asegurar_columnas_mensual_($pdo);

/* ==================== generar (POST) ==================== */
if ($accion === 'generar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = pla_leer_json();
    try {
        $d = pla_validar_datos_($datos['datos'] ?? $datos);
        $texto = gem_llamar_(pla_prompt_secuencia_($d));
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'texto' => $texto]);
}

/* ==================== generar_sesion (POST, Fase 7) ==================== */
/* UNA sesión mensual con Gemini (textos cortos, dentro del
   presupuesto de 50 s). Validación MÍNIMA (pla_validar_minimo_sesion_):
   solo materia, nivel, grado y duración; la sesión pedida debe existir
   con fecha válida y tema del manual. NO se valida el mes completo:
   las demás filas pueden estar vacías. Si la fila es sin sesión, se
   rechaza con error claro. */
if ($accion === 'generar_sesion' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = pla_leer_json();
    try {
        $d = pla_validar_minimo_sesion_($datos['datos'] ?? $datos);
        $sesionRaw = $datos['sesion'] ?? null;
        if (!is_array($sesionRaw)) throw new Exception('Falta la sesión a generar.');
        $indice = (int)($datos['indice'] ?? 0);
        if ($indice < 1) $indice = 1;
        $s = pla_validar_sesion_mensual_($sesionRaw, $indice);
        if (!empty($s['sin_sesion'])) {
            throw new Exception('Esa fila es una suspensión (sin sesión): no se genera texto para ella.');
        }
        $texto = gem_llamar_(pla_prompt_sesion_($d, $s));
        $partes = pla_extraer_sesion_($texto);
        if ($partes['inicio'] === '' && $partes['desarrollo'] === '' && $partes['cierre'] === '') {
            throw new Exception('Gemini no devolvió la sesión en el formato esperado. Inténtalo de nuevo.');
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json([
        'ok' => true,
        'inicio' => $partes['inicio'], 'desarrollo' => $partes['desarrollo'],
        'cierre' => $partes['cierre'], 'producto' => $partes['producto'],
        'evaluacion' => $partes['evaluacion'],
    ]);
}

/* ==================== generar_propuesta (POST, Fase 7) ==================== */
/* UNA llamada a Gemini que propone la PDA y las adecuaciones DUA
   (TEA/TDAH) del mes a partir de los temas del manual. Validación
   MÍNIMA (pla_validar_minimo_propuesta_): solo materia, nivel, grado
   y las sesiones (filas vacías se ignoran; cada fila con contenido
   necesita tema del manual, salvo sin_sesion). El maestro las corrige
   a mano. */
if ($accion === 'generar_propuesta' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = pla_leer_json();
    try {
        $base = $datos['datos'] ?? $datos;
        $sesionesRaw = $datos['sesiones'] ?? ($base['sesiones'] ?? null);
        $d = pla_validar_minimo_propuesta_($base, $sesionesRaw);
        $texto = gem_llamar_(pla_prompt_propuesta_($d));
        $prop = pla_extraer_propuesta_($texto);
        if ($prop['pda'] === '' && $prop['adecuaciones'] === '') {
            throw new Exception('Gemini no devolvió la propuesta en el formato esperado. Inténtalo de nuevo.');
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'pda' => $prop['pda'], 'adecuaciones' => $prop['adecuaciones']]);
}

/* ==================== guardar (POST) ==================== */
if ($accion === 'guardar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = pla_leer_json();
    /* ---- Rama mensual (Fase 7): el Doc se arma con la plantilla
       exacta del Word; el texto plano va en texto_secuencia. ---- */
    if (($datos['datos']['tipo'] ?? '') === 'mensual' || ($datos['tipo'] ?? '') === 'mensual') {
        try {
            $d = pla_validar_mensual_($datos['datos'] ?? $datos);
            $esc = pla_datos_escuela_($d['nivel']);
            $t = pla_validar_texto_(pla_texto_mensual_($d, $esc));
            google_exigir_configurado_('crear el documento de la planeación mensual');
            $token = google_access_token_();
            $anio = pla_anio_mensual_($d);
            $docUrl = pla_subir_doc_(
                $token,
                'Planeación mensual — ' . $d['materia'] . ' — ' . $d['grado'] . ' — ' . $d['mes'] . ' ' . $anio,
                pla_html_doc_mensual_($d, $esc)
            );
            $ins = $pdo->prepare(
                'INSERT INTO planeaciones (fecha, periodo, nivel, grado, materia, tema, proposito, sesiones, duracion, evaluacion, texto_secuencia, doc_secuencia_url, tipo, mes, ciclo_escolar, horario, campo_formativo, metodologia, proyecto, ejes, problema, contenidos, pda, instrumentos, adecuaciones, material, observaciones, sesiones_json)
                 VALUES (:fecha, :periodo, :nivel, :grado, :materia, :tema, :proposito, :sesiones, :duracion, :evaluacion, :texto, :docUrl, :tipo, :mes, :ciclo, :horario, :campo, :metodologia, :proyecto, :ejes, :problema, :contenidos, :pda, :instrumentos, :adecuaciones, :material, :observaciones, :sesionesJson)'
            );
            $ins->execute([
                ':fecha' => pla_primera_fecha_($d['sesiones']), ':periodo' => $d['periodo'],
                ':nivel' => $d['nivel'], ':grado' => $d['grado'], ':materia' => $d['materia'],
                ':tema' => $d['proyecto'], ':proposito' => $d['proposito'],
                ':sesiones' => pla_contar_sesiones_reales_($d['sesiones']),
                ':duracion' => $d['duracion'], ':evaluacion' => '',
                ':texto' => $t, ':docUrl' => $docUrl, ':tipo' => 'mensual',
                ':mes' => $d['mes'], ':ciclo' => $d['ciclo_escolar'], ':horario' => $d['horario'],
                ':campo' => $d['campo_formativo'], ':metodologia' => $d['metodologia'],
                ':proyecto' => $d['proyecto'], ':ejes' => $d['ejes'], ':problema' => $d['problema'],
                ':contenidos' => $d['contenidos'], ':pda' => $d['pda'],
                ':instrumentos' => $d['instrumentos'], ':adecuaciones' => $d['adecuaciones'],
                ':material' => $d['material'], ':observaciones' => $d['observaciones'],
                ':sesionesJson' => json_encode($d['sesiones'], JSON_UNESCAPED_UNICODE),
            ]);
            $id = (int)$pdo->lastInsertId();
        } catch (PDOException $e) {
            responder_error('No se pudo guardar la planeación mensual.', 500);
        } catch (Exception $e) {
            responder_error($e->getMessage(), 400);
        }
        responder_json(['ok' => true, 'id' => $id, 'docUrl' => $docUrl]);
    }
    /* ---- Rama por tema (sin cambios, Fase 5). ---- */
    try {
        $d = pla_validar_datos_($datos['datos'] ?? $datos);
        $t = pla_validar_texto_($datos['texto'] ?? '');
        google_exigir_configurado_('crear el documento de la secuencia');
        $token = google_access_token_();
        $docUrl = pla_subir_doc_(
            $token,
            'Secuencia — ' . $d['materia'] . ' — ' . $d['tema'],
            pla_html_doc_(
                'Secuencia didáctica',
                $d['materia'] . ' — ' . $d['tema'],
                [
                    'Grupo: ' . $d['nivel'] . ' · ' . $d['grado'],
                    'Periodo: ' . $d['periodo'],
                    'Sesiones: ' . $d['sesiones'] . ' de ' . $d['duracion'] . ' minutos',
                    'Generado el ' . date('d/m/Y H:i') . ' — Gestión Escolar',
                ],
                $t
            )
        );
        $ins = $pdo->prepare(
            'INSERT INTO planeaciones (fecha, periodo, nivel, grado, materia, tema, proposito, sesiones, duracion, evaluacion, texto_secuencia, doc_secuencia_url)
             VALUES (CURDATE(), :periodo, :nivel, :grado, :materia, :tema, :proposito, :sesiones, :duracion, :evaluacion, :texto, :docUrl)'
        );
        $ins->execute([
            ':periodo' => $d['periodo'], ':nivel' => $d['nivel'], ':grado' => $d['grado'],
            ':materia' => $d['materia'], ':tema' => $d['tema'], ':proposito' => $d['proposito'],
            ':sesiones' => $d['sesiones'], ':duracion' => $d['duracion'],
            ':evaluacion' => $d['evaluacion'], ':texto' => $t, ':docUrl' => $docUrl,
        ]);
        $id = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        responder_error('No se pudo guardar la secuencia.', 500);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'id' => $id, 'docUrl' => $docUrl]);
}

/* ==================== listar (GET) ==================== */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    /* Fase 47b: listar lee fecha_fin (Fase 47); se asegura el esquema
       antes, porque en la primera carga tras subir la 47 esta acción
       podía correr antes que secuencias-periodo.php y fallar con
       «No se pudieron leer las secuencias.» por la columna ausente.
       plp_asegurar_ es fail-open y con camino rápido sin DDL. */
    plp_asegurar_($pdo);
    try {
        $stmt = $pdo->query(
            'SELECT id, DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, periodo, nivel, grado,
                    materia, tema, proposito, sesiones, duracion, evaluacion,
                    doc_secuencia_url AS docUrl, doc_planes_url AS docPlanesUrl,
                    (texto_planes IS NOT NULL AND texto_planes <> "") AS tienePlanes,
                    tipo, mes, ciclo_escolar AS cicloEscolar,
                    DATE_FORMAT(fecha_fin, "%Y-%m-%d") AS fechaFin
             FROM planeaciones ORDER BY id DESC'
        );
        $lista = $stmt->fetchAll();
        foreach ($lista as &$r) {
            $r['id'] = (int)$r['id'];
            $r['sesiones'] = (int)$r['sesiones'];
            $r['duracion'] = (int)$r['duracion'];
            $r['tienePlanes'] = ((int)$r['tienePlanes'] === 1);
            if (empty($r['tipo'])) $r['tipo'] = 'tema';
        }
        unset($r);
    } catch (Exception $e) {
        responder_error('No se pudieron leer las secuencias.', 500);
    }
    responder_json(['ok' => true, 'total' => count($lista), 'secuencias' => $lista]);
}

/* ==================== obtener (GET) ==================== */
if ($accion === 'obtener' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la secuencia.', 400);
    try {
        $stmt = $pdo->prepare(
            'SELECT id, DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, periodo, nivel, grado,
                    materia, tema, proposito, sesiones, duracion, evaluacion,
                    texto_secuencia AS textoSecuencia, doc_secuencia_url AS docUrl,
                    texto_planes AS textoPlanes, doc_planes_url AS docPlanesUrl,
                    tipo, mes, ciclo_escolar AS cicloEscolar, horario,
                    campo_formativo AS campoFormativo, metodologia, proyecto,
                    ejes, problema, contenidos, pda, instrumentos, adecuaciones,
                    material, observaciones, sesiones_json AS sesionesJson
             FROM planeaciones WHERE id = :id'
        );
        $stmt->execute([':id' => $id]);
        $r = $stmt->fetch();
        if (!$r) responder_error('Esa secuencia ya no existe en el registro.', 404);
        $r['id'] = (int)$r['id'];
        $r['sesiones'] = (int)$r['sesiones'];
        $r['duracion'] = (int)$r['duracion'];
        if (empty($r['tipo'])) $r['tipo'] = 'tema';
        $dec = json_decode((string)($r['sesionesJson'] ?? ''), true);
        $r['sesionesJson'] = is_array($dec) ? $dec : [];
    } catch (Exception $e) {
        responder_error('No se pudo leer la secuencia.', 500);
    }
    responder_json(['ok' => true, 'secuencia' => $r]);
}

/* ==================== sesion_hoy (GET, Fase 7) ==================== */
/* La sesión mensual de un grupo para una fecha: la de ESA fecha si
   existe; si no, la PRÓXIMA con fecha posterior; si tampoco hay,
   estado 'sin_mas'. Se prefiere la planeación del MES EN CURSO
   (según la fecha pedida) y si no existe, la más reciente. Las filas
   sin sesión se devuelven con su motivo. Si el grupo no tiene
   planeación mensual, hayPlaneacion=false (Ahora no muestra nada). */
if ($accion === 'sesion_hoy' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $fecha = trim((string)($_GET['fecha'] ?? ''));
    if ($fecha === '') $fecha = date('Y-m-d');
    if (!in_array($nivel, $PLA_NIVELES, true)) responder_error('Elige el nivel.', 400);
    if ($grado === '') responder_error('Falta el grado.', 400);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) responder_error('La fecha no es válida (AAAA-MM-DD).', 400);
    list($fy, $fm, $fd) = array_map('intval', explode('-', $fecha));
    if (!checkdate($fm, $fd, $fy)) responder_error('La fecha no es válida.', 400);
    $mesFecha = pla_mes_nombre_($fm);
    /* Fase 47: precedencia periodo en rango > mensual > nada. */
    $dePeriodo = plp_sesion_hoy_($pdo, $nivel, $grado, $fecha);
    if ($dePeriodo !== null) {
        list($pPer, $sesPer, $estadoPer) = $dePeriodo;
        responder_json([
            'ok' => true, 'hayPlaneacion' => true, 'fechaPedida' => $fecha,
            'estado' => $estadoPer, 'sesion' => $sesPer, 'planeacion' => $pPer,
        ]);
    }
    try {
        $sel = 'SELECT id, materia, proyecto, mes, ciclo_escolar AS cicloEscolar, sesiones_json AS sesionesJson,
                       doc_secuencia_url AS docUrl, doc_planes_url AS docPlanesUrl,
                       (texto_planes IS NOT NULL AND texto_planes <> "") AS tienePlanes
                FROM planeaciones WHERE tipo = :tipo AND nivel = :nivel AND grado = :grado';
        $stmt = $pdo->prepare($sel . ' AND mes = :mes ORDER BY id DESC LIMIT 1');
        $stmt->execute([':tipo' => 'mensual', ':nivel' => $nivel, ':grado' => $grado, ':mes' => $mesFecha]);
        $r = $stmt->fetch();
        if (!$r) {
            $stmt = $pdo->prepare($sel . ' ORDER BY id DESC LIMIT 1');
            $stmt->execute([':tipo' => 'mensual', ':nivel' => $nivel, ':grado' => $grado]);
            $r = $stmt->fetch();
        }
        if (!$r) {
            responder_json(['ok' => true, 'hayPlaneacion' => false, 'fechaPedida' => $fecha]);
        }
        $sesiones = json_decode((string)($r['sesionesJson'] ?? ''), true);
        if (!is_array($sesiones)) $sesiones = [];
        usort($sesiones, function ($a, $b) {
            return strcmp((string)($a['fecha'] ?? ''), (string)($b['fecha'] ?? ''));
        });
        $sesion = null;
        $estado = 'sin_mas';
        foreach ($sesiones as $s) {
            if ((string)($s['fecha'] ?? '') === $fecha) { $sesion = $s; $estado = 'hoy'; break; }
        }
        if ($sesion === null) {
            foreach ($sesiones as $s) {
                if ((string)($s['fecha'] ?? '') > $fecha) { $sesion = $s; $estado = 'proxima'; break; }
            }
        }
        $r['tienePlanes'] = ((int)$r['tienePlanes'] === 1);
        unset($r['sesionesJson']);
        responder_json([
            'ok' => true, 'hayPlaneacion' => true, 'fechaPedida' => $fecha,
            'estado' => $estado, 'sesion' => $sesion,
            'planeacion' => [
                'id' => (int)$r['id'], 'materia' => $r['materia'], 'proyecto' => $r['proyecto'],
                'mes' => $r['mes'], 'cicloEscolar' => $r['cicloEscolar'],
                'docUrl' => $r['docUrl'], 'docPlanesUrl' => $r['docPlanesUrl'],
                'tienePlanes' => $r['tienePlanes'],
            ],
        ]);
    } catch (PDOException $e) {
        /* Si la tabla aún no tiene las columnas mensuales, Ahora no
           debe romperse: se responde como si no hubiera planeación. */
        responder_json(['ok' => true, 'hayPlaneacion' => false, 'fechaPedida' => $fecha]);
    } catch (Exception $e) {
        responder_error('No se pudo leer la planeación del día.', 500);
    }
}

/* ==================== generar_planes (POST) ==================== */
if ($accion === 'generar_planes' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = pla_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la secuencia.', 400);
    try {
        $stmt = $pdo->prepare(
            'SELECT periodo, nivel, grado, materia, tema, sesiones, texto_secuencia,
                    tipo, mes, ciclo_escolar, proyecto, sesiones_json
             FROM planeaciones WHERE id = :id'
        );
        $stmt->execute([':id' => $id]);
        $r = $stmt->fetch();
        if (!$r) throw new Exception('Esa secuencia ya no existe en el registro.');
        $textoSecuencia = trim((string)($r['texto_secuencia'] ?? ''));
        if ($textoSecuencia === '') throw new Exception('Esa secuencia no tiene texto guardado.');
        /* ---- Rama mensual (Fase 7): fechas REALES de sesiones_json
           y tema del manual de cada sesión (nunca «(por definir)»). ---- */
        if (($r['tipo'] ?? 'tema') === 'mensual') {
            $sesiones = json_decode((string)($r['sesiones_json'] ?? ''), true);
            if (!is_array($sesiones) || !count($sesiones)) {
                throw new Exception('Esa planeación mensual no tiene sesiones guardadas.');
            }
            $d = [
                'materia' => $r['materia'], 'nivel' => $r['nivel'], 'grado' => $r['grado'],
                'periodo' => $r['periodo'], 'mes' => $r['mes'],
                'proyecto' => $r['proyecto'] !== '' ? $r['proyecto'] : $r['tema'],
                'sesiones' => $sesiones,
            ];
            $texto = gem_llamar_(pla_prompt_planes_mensual_($d, $textoSecuencia));
        } else {
            $d = [
                'materia' => $r['materia'], 'nivel' => $r['nivel'], 'grado' => $r['grado'],
                'periodo' => $r['periodo'], 'tema' => $r['tema'],
                'sesiones' => (int)$r['sesiones'],
            ];
            $texto = gem_llamar_(pla_prompt_planes_($d, $textoSecuencia));
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'texto' => $texto]);
}

/* ==================== guardar_planes (POST) ==================== */
if ($accion === 'guardar_planes' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = pla_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la secuencia.', 400);
    try {
        $t = pla_validar_texto_($datos['texto'] ?? '');
        $stmt = $pdo->prepare(
            'SELECT periodo, nivel, grado, materia, tema, sesiones,
                    tipo, mes, ciclo_escolar, proyecto, sesiones_json
             FROM planeaciones WHERE id = :id'
        );
        $stmt->execute([':id' => $id]);
        $r = $stmt->fetch();
        if (!$r) throw new Exception('Esa secuencia ya no existe en el registro.');
        google_exigir_configurado_('crear el documento de los planes diarios');
        $token = google_access_token_();
        /* ---- Nombre del Doc: mensual con mes y año (Fase 7). ---- */
        if (($r['tipo'] ?? 'tema') === 'mensual') {
            $sesiones = json_decode((string)($r['sesiones_json'] ?? ''), true);
            $dMensual = [
                'ciclo_escolar' => $r['ciclo_escolar'],
                'sesiones' => is_array($sesiones) ? $sesiones : [],
            ];
            $anio = pla_anio_mensual_($dMensual);
            $nombreDoc = 'Planes diarios — ' . $r['materia'] . ' — ' . $r['grado'] . ' — ' . $r['mes'] . ' ' . $anio;
            $subtitulo = $r['materia'] . ' — ' . $r['grado'] . ' — ' . $r['mes'] . ' ' . $anio;
        } else {
            $nombreDoc = 'Planes diarios — ' . $r['materia'] . ' — ' . $r['tema'];
            $subtitulo = $r['materia'] . ' — ' . $r['tema'];
        }
        $docUrl = pla_subir_doc_(
            $token,
            $nombreDoc,
            pla_html_doc_(
                'Planes diarios',
                $subtitulo,
                [
                    'Grupo: ' . $r['nivel'] . ' · ' . $r['grado'],
                    'Periodo: ' . $r['periodo'],
                    'Sesiones: ' . (int)$r['sesiones'],
                    'Generado el ' . date('d/m/Y H:i') . ' — Gestión Escolar',
                ],
                $t
            )
        );
        $upd = $pdo->prepare(
            'UPDATE planeaciones SET texto_planes = :texto, doc_planes_url = :docUrl WHERE id = :id'
        );
        $upd->execute([':texto' => $t, ':docUrl' => $docUrl, ':id' => $id]);
    } catch (PDOException $e) {
        responder_error('No se pudieron guardar los planes diarios.', 500);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'docUrl' => $docUrl]);
}

responder_error('Acción no válida.', 400);

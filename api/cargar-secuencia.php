<?php
/* =========================================================================
   api/cargar-secuencia.php — Gestión Escolar V 3.1 (Fase 7b, Cargar secuencia; Fase 9)

   El maestro sube su documento de secuencia (.docx, .doc o PDF) y la
   app lo convierte en Google Doc en la carpeta «Planeación» de Drive.
   Gemini lee ese Doc (API de Docs) y arma los planes diarios según lo
   que trae la secuencia: una sesión por fecha, con su fecha y su tema
   reales; Gemini NO inventa fechas ni temas. Los planes diarios se
   guardan como un Doc en Drive (misma carpeta).

   ESTE ARCHIVO NO TOCA LA BASE DE DATOS JAMÁS: no abre la base de
   datos, no hace consultas ni escribe registros. El contenido vive
   solo en Drive; la lista de secuencias cargadas se lee de Drive
   (por nombre).
   (Duplicados intencionales y documentados: cs_subir_doc_,
   cs_html_doc_ y cs_validar_texto_ repiten lo de api/planeacion.php
   porque ese archivo es un endpoint y despacha al final: incluirlo
   mataría este script antes de hacer nada.)

   Acciones (?accion=...), todas con sesión (exigir_login):
   - subir            (POST, multipart/form-data): {archivo, materia,
                       nivel, grado, mes, ciclo_escolar, duracion}
                       → {docId, docUrl, nombre, materia, nivel,
                       grado, mes, cicloEscolar}.
   - listar           (GET): las secuencias cargadas en Drive
                       (nombre «Secuencia cargada — …»), con sus
                       datos parseados del nombre.
   - extraer_sesiones (POST): {docId, datos} → {sesiones,
                       advertencias} (UNA llamada a Gemini).
   - generar_plan     (POST): {docId, sesion, datos} → {plan}
                       (UNA llamada a Gemini por sesión).
   - guardar_planes   (POST): {docId, texto, datos} → {docUrl}
                       (Doc de planes en Drive).
   Solo mensajes claros, sin detalles técnicos ni secretos. Todo el
   HTML se escapa con htmlspecialchars.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/google.php';
require_once __DIR__ . '/gemini_lib.php';

/* Carpeta «Planeación» dentro de «Archivos generados» (Drive). La
   misma que usa api/planeacion.php (PLA_CARPETA_PLANEACION_ID). */
define('CS_CARPETA_PLANEACION_ID', '1zeSv7YjGsJMesbvJc_vZUdv_WP5olq5L');
define('CS_PREFIJO_NOMBRE', 'Secuencia cargada — ');
define('CS_TEXTO_MAX', 50000);
define('CS_ARCHIVO_MAX_BYTES', 10 * 1024 * 1024);

$CS_NIVELES = ['Preescolar', 'Primaria', 'Secundaria', 'Bachillerato'];
$CS_MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$CS_DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
/* Extensiones aceptadas con su MIME canónico (la validación es por
   extensión; el MIME canónico de la extensión es el que se manda a
   Drive para que Google convierta el archivo a Doc). */
$CS_MIMES = [
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'doc' => 'application/msword',
    'pdf' => 'application/pdf',
];
$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

function cs_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

/* Largo de un texto con la guarda de mbstring (el servidor no tiene
   la extensión; sin la guarda, mb_strlen lanza un Error fatal y el
   servidor responde HTTP 502, como pasó con Observaciones el 7 dic). */
function cs_largo_($s) {
    return function_exists('mb_strlen') ? mb_strlen((string)$s) : strlen((string)$s);
}

/* Día de la semana en español de una fecha AAAA-MM-DD (o '' si no es
   válida). */
function cs_dia_semana_($fecha) {
    $ts = strtotime((string)$fecha);
    if ($ts === false) return '';
    return $GLOBALS['CS_DIAS'][(int)date('w', $ts)];
}

/* Valida los datos de una secuencia cargada. Devuelve el objeto
   normalizado o LANZA una Exception con el mensaje. El mes es
   obligatorio salvo que se pida lo contrario ($mesObligatorio=false:
   generar_plan y guardar_planes solo necesitan materia, nivel y
   grado; el mes, si viene, se valida igual). El ciclo escolar es
   opcional, pero si viene debe ser AAAA-AAAA con dos años seguidos. */
function cs_validar_datos_($d, $mesObligatorio = true) {
    $d = is_array($d) ? $d : [];
    $materia = trim((string)($d['materia'] ?? ''));
    $nivel = trim((string)($d['nivel'] ?? ''));
    $grado = trim((string)($d['grado'] ?? ''));
    $mes = trim((string)($d['mes'] ?? ''));
    $periodo = trim((string)($d['periodo'] ?? '')); /* Fase 47 */
    $ciclo = trim((string)($d['ciclo_escolar'] ?? ''));
    if ($materia === '') throw new Exception('Escribe la materia.');
    if (!in_array($nivel, $GLOBALS['CS_NIVELES'], true)) {
        throw new Exception('Elige el nivel (Preescolar, Primaria, Secundaria o Bachillerato).');
    }
    if ($grado === '') throw new Exception('Escribe el grado.');
    if ($mesObligatorio && $periodo === '' && !in_array($mes, $GLOBALS['CS_MESES'], true)) {
        throw new Exception('Elige el mes (enero a diciembre) o escribe el periodo.');
    }
    if ($mes !== '' && !in_array($mes, $GLOBALS['CS_MESES'], true)) {
        throw new Exception('Elige el mes (enero a diciembre).');
    }
    if (!$mesObligatorio && $mes !== '' && !in_array($mes, $GLOBALS['CS_MESES'], true)) {
        throw new Exception('Elige el mes (enero a diciembre).');
    }
    if ($ciclo !== '') {
        if (!preg_match('/^\d{4}-\d{4}$/', $ciclo)) {
            throw new Exception('El ciclo escolar debe tener el formato AAAA-AAAA (ej. 2026-2027).');
        }
        list($y1, $y2) = array_map('intval', explode('-', $ciclo));
        if ($y2 !== $y1 + 1) {
            throw new Exception('El ciclo escolar debe ser dos años seguidos (ej. 2026-2027).');
        }
    }
    $duracionRaw = $d['duracion'] ?? null;
    $duracion = ($duracionRaw === '' || $duracionRaw === null) ? 50 : $duracionRaw;
    if (!is_numeric($duracion) || (int)$duracion != $duracion || (int)$duracion < 10 || (int)$duracion > 180) {
        throw new Exception('La duración por sesión debe ser un entero entre 10 y 180 minutos.');
    }
    return [
        'materia' => $materia, 'nivel' => $nivel, 'grado' => $grado,
        'mes' => $mes, 'periodo' => $periodo, 'ciclo_escolar' => $ciclo, 'duracion' => (int)$duracion,
    ];
}

/* Valida el texto de unos planes (no vacío, máximo 50 000
   caracteres). Duplicado de pla_validar_texto_() de
   api/planeacion.php (no se puede incluir ese archivo: despacha al
   final y mataría este script). */
function cs_validar_texto_($texto) {
    $t = trim((string)($texto ?? ''));
    if ($t === '') throw new Exception('El texto está vacío. Genera los planes con Gemini o escríbelos a mano.');
    if (cs_largo_($t) > CS_TEXTO_MAX) throw new Exception('El texto es muy largo (máximo 50 000 caracteres).');
    return $t;
}

/* Primer año del ciclo escolar si viene; si no, el año actual. */
function cs_anio_($ciclo) {
    $partes = explode('-', trim((string)($ciclo ?? '')));
    $y = (int)($partes[0] ?? 0);
    return $y > 0 ? $y : (int)date('Y');
}

/* Nombre del Doc de la secuencia cargada en Drive. */
function cs_nombre_doc_($materia, $grado, $mes, $anio) {
    return CS_PREFIJO_NOMBRE . $materia . ' — ' . $grado . ' — ' . $mes . ' ' . $anio;
}

/* Nombre del Doc de los planes diarios de una secuencia cargada. */
function cs_nombre_planes_($materia, $grado, $mes, $anio) {
    return 'Planes diarios (cargada) — ' . $materia . ' — ' . $grado . ' — ' . $mes . ' ' . $anio;
}

/* Parsea el nombre de un Doc de secuencia cargada y devuelve sus
   datos (materia, grado, mes, anio) o vacíos si no coincide (el Doc
   pudo renombrarse en Drive). La materia puede llevar « — » dentro:
   el grupo de grado no admite «—», así que el regex la recupera
   entera. */
function cs_parsear_nombre_($nombre) {
    $vacio = ['materia' => '', 'grado' => '', 'mes' => '', 'anio' => ''];
    if (!preg_match('/^Secuencia cargada — (.+?) — ([^—]+?) — ([A-Za-z]+) (\d{4})$/u', trim((string)$nombre), $m)) {
        return $vacio;
    }
    return ['materia' => $m[1], 'grado' => trim($m[2]), 'mes' => $m[3], 'anio' => $m[4]];
}

/* Extrae el texto plano de un elemento estructural de la API de Docs.
   Recursivo: un párrafo concatena sus textRun; una tabla recorre sus
   filas y celdas (cada celda se recorre igual) y une las celdas con
   ' | ' y las filas con salto de línea. El índice (tableOfContents)
   y los saltos de sección se saltan. */
function cs_texto_elementos_($elementos, &$lineas) {
    if (!is_array($elementos)) return;
    foreach ($elementos as $el) {
        if (!is_array($el)) continue;
        if (isset($el['paragraph']) && is_array($el['paragraph'])) {
            $texto = '';
            foreach (($el['paragraph']['elements'] ?? []) as $sub) {
                if (isset($sub['textRun']['content'])) {
                    $texto .= (string)$sub['textRun']['content'];
                }
            }
            foreach (preg_split('/\r\n|\r|\n/', $texto) as $l) {
                $lineas[] = $l;
            }
        } elseif (isset($el['table']) && is_array($el['table'])) {
            foreach (($el['table']['tableRows'] ?? []) as $fila) {
                $celdas = [];
                foreach (($fila['tableCells'] ?? []) as $celda) {
                    $subLineas = [];
                    cs_texto_elementos_(is_array($celda['content'] ?? null) ? $celda['content'] : [], $subLineas);
                    $partes = [];
                    foreach ($subLineas as $sl) {
                        $sl = trim((string)$sl);
                        if ($sl !== '') $partes[] = $sl;
                    }
                    $celdas[] = implode(' ', $partes);
                }
                $lineas[] = implode(' | ', $celdas);
            }
        }
        /* tableOfContents y sectionBreak: se saltan. */
    }
}

/* Texto plano de un Doc de la API de Docs, con sus tablas. ¡OJO: el
   cronograma del Word viene EN TABLAS y ex_lineas_doc_() de Exámenes
   solo lee párrafos: aquí las tablas sí se leen. */
function cs_texto_doc_($doc) {
    $lineas = [];
    cs_texto_elementos_(is_array($doc['body']['content'] ?? null) ? $doc['body']['content'] : [], $lineas);
    return implode("\n", $lineas);
}

/* Lee el texto de un Doc de Drive con la API de Docs. Lanza una
   Exception clara si el Doc no tiene texto o si es muy largo. */
function cs_leer_doc_texto_($token, $docId) {
    $doc = google_get_json_(
        GOOGLE_DOCS_API . '/documents/' . $docId,
        $token,
        'leer la secuencia cargada'
    );
    $texto = trim(cs_texto_doc_($doc));
    if ($texto === '') {
        throw new Exception('El documento no tiene texto para leer. Revisa que el archivo subido tenga contenido.');
    }
    if (cs_largo_($texto) > CS_TEXTO_MAX) {
        throw new Exception('El documento es muy largo (máximo 50 000 caracteres de texto).');
    }
    return $texto;
}

/* Crea el Doc en la carpeta «Planeación» subiendo HTML a Drive.
   Devuelve la URL del Doc. Duplicado de pla_subir_doc_() de
   api/planeacion.php (no se puede incluir ese archivo: despacha al
   final). */
function cs_subir_doc_($token, $nombreDoc, $html) {
    $creado = google_drive_subir_(
        ['name' => $nombreDoc, 'mimeType' => 'application/vnd.google-apps.document', 'parents' => [CS_CARPETA_PLANEACION_ID]],
        $html,
        'text/html; charset=UTF-8',
        $token,
        'crear el documento en Drive'
    );
    $id = (string)($creado['id'] ?? '');
    if ($id === '') throw new Exception('Google creó el documento pero no devolvió su ID.');
    return (string)($creado['webViewLink'] ?? ('https://docs.google.com/document/d/' . $id . '/edit'));
}

/* ¿La línea va en negrita en el Doc? Solo las líneas marcador de la
   estructura: PLAN — SESIÓN N. */
function cs_es_linea_negrita_($linea) {
    $l = trim((string)$linea);
    if (preg_match('/^PLAN — SESIÓN \d+/', $l)) return true;
    return false;
}

/* HTML de un Doc de planes: título, datos y el texto línea por línea
   (las marcador en negrita). Duplicado de pla_html_doc_() de
   api/planeacion.php (mismo motivo que cs_subir_doc_). */
function cs_html_doc_($titulo, $subtitulo, $meta, $texto) {
    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $html = '<h1>' . $h($titulo) . '</h1>'
        . '<h2>' . $h($subtitulo) . '</h2>';
    foreach ($meta as $m) $html .= '<p>' . $h($m) . '</p>';
    $lineas = preg_split('/\r\n|\r|\n/', (string)$texto);
    foreach ($lineas as $linea) {
        if (trim($linea) === '') continue;
        $esc = $h($linea);
        $html .= cs_es_linea_negrita_($linea)
            ? '<p><b>' . $esc . '</b></p>'
            : '<p>' . $esc . '</p>';
    }
    return $html;
}

/* Valida un ID de Doc de Google (solo caracteres de ID, 10 o más). */
function cs_validar_doc_id_($docId) {
    $id = trim((string)($docId ?? ''));
    if (!preg_match('/^[A-Za-z0-9_-]{10,}$/', $id)) {
        throw new Exception('El documento de la secuencia no es válido.');
    }
    return $id;
}

/* Prompt para extraer TODAS las sesiones de la secuencia con Gemini.
   Las fechas del documento vienen como «Martes 10/Nov/2026» o «10 de
   noviembre»: Gemini las normaliza a AAAA-MM-DD con el mes y el ciclo
   dados. El texto del documento va al final. */
function cs_prompt_extraer_($d, $textoDoc) {
    $lineas = [];
    $lineas[] = 'Eres un asistente para un maestro de primaria en México. Con el texto de esta secuencia didáctica, extrae TODAS sus sesiones, SOLO del grupo ' . $d['grado'] . ' (' . $d['materia'] . '), en español, con EXACTAMENTE este formato, una línea por sesión: SESIÓN <n> | <AAAA-MM-DD> | <tema del manual tal como viene> | <página o vacío> — y para los días sin clase: SIN SESIÓN | <AAAA-MM-DD> | <motivo>.';
    $lineas[] = 'Datos: Mes ' . $d['mes'] . ', ciclo ' . ($d['ciclo_escolar'] !== '' ? $d['ciclo_escolar'] : '(sin ciclo)') . '.';
    $lineas[] = 'Reglas: usa SOLO lo que dice el documento; las fechas del documento vienen como «Martes 10/Nov/2026» o «10 de noviembre»: normalízalas a AAAA-MM-DD con el mes y el ciclo dados; si una sesión no tiene fecha clara, deja la fecha vacía (no la inventes); no inventes temas, páginas ni motivos; devuelve solo las líneas, sin encabezados extra.';
    $lineas[] = '';
    $lineas[] = 'Texto de la secuencia:';
    $lineas[] = $textoDoc;
    return implode("\n", $lineas);
}

/* Parsea las líneas SESIÓN / SIN SESIÓN que devuelve Gemini.
   Devuelve ['sesiones' => [...], 'advertencias' => [...]]: una
   advertencia por cada sesión sin fecha (o con fecha no válida, que
   se deja vacía). Exige al menos 1 sesión con actividad. */
function cs_extraer_sesiones_($texto) {
    $sesiones = [];
    $advertencias = [];
    $lineas = preg_split('/\r\n|\r|\n/', (string)$texto);
    foreach ($lineas as $lineaCruda) {
        $linea = trim((string)$lineaCruda);
        if ($linea === '') continue;
        if (preg_match('/^SESIÓN\s+(\d+)\s*\|\s*(\d{4}-\d{2}-\d{2}|)\s*\|\s*(.*?)\s*\|\s*(.*)$/u', $linea, $m)) {
            $n = (int)$m[1];
            $fecha = trim($m[2]);
            $tema = trim($m[3]);
            $pagina = trim($m[4]);
            $avisoFecha = false;
            if ($fecha !== '') {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                    $fecha = '';
                } else {
                    list($y, $mo, $dia) = array_map('intval', explode('-', $fecha));
                    if (!checkdate($mo, $dia, $y)) {
                        $advertencias[] = 'La sesión ' . $n . ' trae una fecha no válida (' . $m[2] . '): se dejó vacía. Revísala antes de generar su plan.';
                        $fecha = '';
                        $avisoFecha = true;
                    }
                }
            }
            if ($fecha === '' && !$avisoFecha) {
                $advertencias[] = 'La sesión ' . $n . ' no tiene fecha: revísala antes de generar su plan.';
            }
            $sesiones[] = [
                'n' => $n, 'fecha' => $fecha, 'dia' => $fecha !== '' ? cs_dia_semana_($fecha) : '',
                'tema_manual' => $tema, 'pagina' => $pagina,
                'sin_sesion' => false, 'motivo' => '',
            ];
        } elseif (preg_match('/^SIN SESIÓN\s*\|\s*(\d{4}-\d{2}-\d{2}|)\s*\|\s*(.*)$/u', $linea, $m)) {
            $fecha = trim($m[1]);
            $motivo = trim($m[2]);
            if ($fecha !== '') {
                list($y, $mo, $dia) = array_map('intval', explode('-', $fecha));
                if (!checkdate($mo, $dia, $y)) {
                    $advertencias[] = 'El día sin sesión trae una fecha no válida (' . $m[1] . '): se dejó vacía.';
                    $fecha = '';
                }
            }
            $sesiones[] = [
                'n' => count($sesiones) + 1, 'fecha' => $fecha, 'dia' => $fecha !== '' ? cs_dia_semana_($fecha) : '',
                'tema_manual' => 'SUSPENSIÓN DE LABORES DOCENTES', 'pagina' => '',
                'sin_sesion' => true, 'motivo' => $motivo,
            ];
        }
    }
    $conActividad = 0;
    foreach ($sesiones as $s) if (empty($s['sin_sesion'])) $conActividad++;
    if ($conActividad < 1) {
        throw new Exception('No se encontró ninguna sesión con actividad en el documento. Revisa que el archivo sea la secuencia del grupo.');
    }
    return ['sesiones' => $sesiones, 'advertencias' => $advertencias];
}

/* Prompt para generar UN plan diario para ESTA sesión con Gemini,
   usando SOLO lo que el documento dice para ella (su
   Inicio/Desarrollo/Cierre y su producto). El texto del documento va
   al final. */
function cs_prompt_plan_($d, $sesion, $textoDoc) {
    $lineas = [];
    $lineas[] = 'Eres un asistente para un maestro de primaria en México. Con el texto de esta secuencia, genera UN plan diario para ESTA sesión, en español, en texto plano, con EXACTAMENTE esta estructura:';
    $lineas[] = 'PLAN — SESIÓN ' . $sesion['n'];
    $lineas[] = 'Fecha: <fecha real>';
    $lineas[] = 'Tema del manual: <tema>';
    $lineas[] = 'Objetivo: <...>';
    $lineas[] = 'Actividades: <resumen de inicio/desarrollo/cierre>';
    $lineas[] = 'Materiales: <...>';
    $lineas[] = 'Tarea / Evidencia: <...>';
    $lineas[] = '';
    $lineas[] = 'Datos de ESTA sesión: Materia ' . $d['materia'] . ' · Nivel ' . $d['nivel'] . ' · Grado ' . $d['grado'] . ' · Fecha ' . $sesion['fecha'] . ' · Tema del manual ' . $sesion['tema_manual'] . ($sesion['pagina'] !== '' ? ' · Página ' . $sesion['pagina'] : '');
    $lineas[] = '';
    $lineas[] = 'Texto de la secuencia:';
    $lineas[] = $textoDoc;
    $lineas[] = '';
    $lineas[] = 'Reglas: usa SOLO lo que el documento dice para ESTA sesión (su Inicio/Desarrollo/Cierre y su producto); no inventes fechas, temas ni páginas; si el documento no trae material para esta sesión, escribe «Materiales: Manual y equipo del laboratorio». Devuelve solo el plan, sin encabezados extra.';
    return implode("\n", $lineas);
}

/* Extrae del texto de Gemini las partes Fecha / Tema del manual /
   Objetivo / Actividades / Materiales / Tarea o Evidencia y
   reconstruye el plan en el orden canónico. Tolerante a
   «EVALUACIÓN»/«EVALUACION» (vale como Tarea / Evidencia) y a
   «Tarea / Evidencia» con o sin espacios. Exige Objetivo y
   Actividades no vacíos. */
function cs_extraer_plan_($texto, $sesion) {
    $t = (string)$texto;
    $etiquetas = '(?:FECHA|TEMA DEL MANUAL|OBJETIVO|ACTIVIDADES|MATERIALES|TAREA\s*/\s*EVIDENCIA|EVALUACI[ÓO]N)';
    $partes = ['fecha' => '', 'tema' => '', 'objetivo' => '', 'actividades' => '', 'materiales' => '', 'tarea' => ''];
    $patrones = [
        'fecha' => 'FECHA',
        'tema' => 'TEMA DEL MANUAL',
        'objetivo' => 'OBJETIVO',
        'actividades' => 'ACTIVIDADES',
        'materiales' => 'MATERIALES',
        'tarea' => '(?:TAREA\s*/\s*EVIDENCIA|EVALUACI[ÓO]N)',
    ];
    foreach ($patrones as $clave => $et) {
        if (preg_match('/' . $et . '\s*:\s*(.*?)(?=\n\s*' . $etiquetas . '\s*:|\z)/si', $t, $m)) {
            $partes[$clave] = trim($m[1]);
        }
    }
    if ($partes['objetivo'] === '' || $partes['actividades'] === '') {
        throw new Exception('Gemini no devolvió el plan en el formato esperado. Inténtalo de nuevo.');
    }
    $fecha = $partes['fecha'] !== '' ? $partes['fecha'] : $sesion['fecha'];
    $tema = $partes['tema'] !== '' ? $partes['tema'] : $sesion['tema_manual'];
    $materiales = $partes['materiales'] !== '' ? $partes['materiales'] : 'Manual y equipo del laboratorio';
    $lineas = [];
    $lineas[] = 'PLAN — SESIÓN ' . $sesion['n'];
    $lineas[] = 'Fecha: ' . $fecha;
    $lineas[] = 'Tema del manual: ' . $tema;
    $lineas[] = 'Objetivo: ' . $partes['objetivo'];
    $lineas[] = 'Actividades: ' . $partes['actividades'];
    $lineas[] = 'Materiales: ' . $materiales;
    $lineas[] = 'Tarea / Evidencia: ' . $partes['tarea'];
    return implode("\n", $lineas);
}

/* ==================== subir (POST, multipart/form-data) ==================== */
/* El archivo se sube a Drive y Google lo convierte a Google Doc (la
   validación es por extensión; el MIME canónico de la extensión es el
   que se manda a Drive). Si Google no lo convierte a Doc, error
   claro. Nada se escribe en la base de datos. */
if ($accion === 'subir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!isset($_FILES['archivo'])) {
            throw new Exception('Elige el archivo de la secuencia (.docx, .doc o PDF).');
        }
        $archivo = $_FILES['archivo'];
        if (!is_array($archivo) || (int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new Exception('No se pudo subir el archivo. Inténtalo de nuevo.');
        }
        $rutaTmp = (string)($archivo['tmp_name'] ?? '');
        if ($rutaTmp === '' || !is_uploaded_file($rutaTmp)) {
            throw new Exception('No se pudo subir el archivo. Inténtalo de nuevo.');
        }
        $tamano = (int)($archivo['size'] ?? 0);
        if ($tamano < 1 || $tamano > CS_ARCHIVO_MAX_BYTES) {
            throw new Exception('El archivo debe pesar entre 1 byte y 10 MB.');
        }
        $nombreOriginal = (string)($archivo['name'] ?? '');
        $extension = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        if (!isset($GLOBALS['CS_MIMES'][$extension])) {
            throw new Exception('El archivo debe ser .docx, .doc o PDF.');
        }
        $mime = $GLOBALS['CS_MIMES'][$extension];
        $d = cs_validar_datos_($_POST);
        $nombreDoc = cs_nombre_doc_($d['materia'], $d['grado'], $d['mes'] !== '' ? $d['mes'] : $d['periodo'], cs_anio_($d['ciclo_escolar'])); /* Fase 47 */
        $bytes = file_get_contents($rutaTmp);
        if ($bytes === false || $bytes === '') {
            throw new Exception('No se pudo leer el archivo subido. Inténtalo de nuevo.');
        }
        google_exigir_configurado_('subir la secuencia a Drive');
        $token = google_access_token_();
        $creado = google_drive_subir_(
            ['name' => $nombreDoc, 'mimeType' => 'application/vnd.google-apps.document', 'parents' => [CS_CARPETA_PLANEACION_ID]],
            $bytes,
            $mime,
            $token,
            'subir la secuencia a Drive'
        );
        $docId = (string)($creado['id'] ?? '');
        if ($docId === '') throw new Exception('Google recibió el archivo pero no devolvió su ID.');
        if ((string)($creado['mimeType'] ?? '') !== 'application/vnd.google-apps.document') {
            throw new Exception('Google no convirtió el archivo a documento. Revisa que sea un .docx, .doc o PDF válido.');
        }
        $docUrl = (string)($creado['webViewLink'] ?? ('https://docs.google.com/document/d/' . $docId . '/edit'));
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json([
        'ok' => true, 'docId' => $docId, 'docUrl' => $docUrl, 'nombre' => $nombreDoc,
        'materia' => $d['materia'], 'nivel' => $d['nivel'], 'grado' => $d['grado'],
        'mes' => $d['mes'], 'cicloEscolar' => $d['ciclo_escolar'],
    ]);
}

/* ==================== listar (GET) ==================== */
/* Las secuencias cargadas se leen de Drive (por nombre, dentro de la
   carpeta «Planeación»): no hay nada que leer de la base de datos. */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        google_exigir_configurado_('listar las secuencias cargadas');
        $token = google_access_token_();
        $resp = google_get_json_(
            GOOGLE_DRIVE_API . '/files?q=' . urlencode("'" . CS_CARPETA_PLANEACION_ID . "' in parents and name contains 'Secuencia cargada — ' and trashed = false")
            . '&fields=files(id,name,webViewLink,createdTime)&orderBy=createdTime%20desc&pageSize=50',
            $token,
            'listar las secuencias cargadas'
        );
        $archivos = is_array($resp['files'] ?? null) ? $resp['files'] : [];
        $cargadas = [];
        foreach ($archivos as $a) {
            if (!is_array($a)) continue;
            $datos = cs_parsear_nombre_((string)($a['name'] ?? ''));
            $cargadas[] = [
                'docId' => (string)($a['id'] ?? ''),
                'nombre' => (string)($a['name'] ?? ''),
                'docUrl' => (string)($a['webViewLink'] ?? ''),
                'creado' => (string)($a['createdTime'] ?? ''),
                'materia' => $datos['materia'], 'grado' => $datos['grado'],
                'mes' => $datos['mes'], 'anio' => $datos['anio'],
            ];
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'total' => count($cargadas), 'cargadas' => $cargadas]);
}

/* ==================== extraer_sesiones (POST, JSON) ==================== */
/* UNA llamada a Gemini: lee el texto del Doc y extrae TODAS sus
   sesiones (con su fecha y su tema reales). El mes es obligatorio
   aquí: Gemini normaliza las fechas con el mes y el ciclo dados. */
if ($accion === 'extraer_sesiones' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = cs_leer_json();
    try {
        $docId = cs_validar_doc_id_($datos['docId'] ?? '');
        $d = cs_validar_datos_($datos['datos'] ?? []);
        google_exigir_configurado_('leer la secuencia cargada');
        $token = google_access_token_();
        $textoDoc = cs_leer_doc_texto_($token, $docId);
        $textoGemini = gem_llamar_(cs_prompt_extraer_($d, $textoDoc));
        $extraido = cs_extraer_sesiones_($textoGemini);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json([
        'ok' => true, 'docId' => $docId,
        'sesiones' => $extraido['sesiones'], 'advertencias' => $extraido['advertencias'],
    ]);
}

/* ==================== generar_plan (POST, JSON) ==================== */
/* UNA llamada a Gemini: UN plan diario para ESTA sesión, con su fecha
   y su tema reales, usando solo lo que el documento dice para ella. */
if ($accion === 'generar_plan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = cs_leer_json();
    try {
        $docId = cs_validar_doc_id_($datos['docId'] ?? '');
        $sesionRaw = $datos['sesion'] ?? null;
        if (!is_array($sesionRaw)) throw new Exception('Falta la sesión a generar.');
        if (!empty($sesionRaw['sin_sesion'])) {
            throw new Exception('Esa fila es una suspensión (sin sesión): no se genera plan para ella.');
        }
        $n = (int)($sesionRaw['n'] ?? 0);
        if ($n < 1) throw new Exception('La sesión no tiene número.');
        $fecha = trim((string)($sesionRaw['fecha'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new Exception('La fecha de la sesión no es válida (AAAA-MM-DD).');
        }
        list($y, $mo, $dia) = array_map('intval', explode('-', $fecha));
        if (!checkdate($mo, $dia, $y)) {
            throw new Exception('La fecha de la sesión no es válida.');
        }
        $tema = trim((string)($sesionRaw['tema_manual'] ?? ''));
        if ($tema === '') throw new Exception('La sesión no tiene tema del manual.');
        $sesion = [
            'n' => $n, 'fecha' => $fecha, 'tema_manual' => $tema,
            'pagina' => trim((string)($sesionRaw['pagina'] ?? '')),
        ];
        $d = cs_validar_datos_($datos['datos'] ?? [], false);
        google_exigir_configurado_('leer la secuencia cargada');
        $token = google_access_token_();
        $textoDoc = cs_leer_doc_texto_($token, $docId);
        $textoGemini = gem_llamar_(cs_prompt_plan_($d, $sesion, $textoDoc));
        $plan = cs_extraer_plan_($textoGemini, $sesion);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'plan' => $plan]);
}

/* ==================== guardar_planes (POST, JSON) ==================== */
/* Los planes diarios se guardan como un Doc en Drive (carpeta
   «Planeación»): nada se escribe en la base de datos. */
if ($accion === 'guardar_planes' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = cs_leer_json();
    try {
        if (isset($datos['docId']) && trim((string)$datos['docId']) !== '') {
            cs_validar_doc_id_($datos['docId']);
        }
        $t = cs_validar_texto_($datos['texto'] ?? '');
        $d = cs_validar_datos_($datos['datos'] ?? [], false);
        if ($d['mes'] === '') $d['mes'] = $GLOBALS['CS_MESES'][(int)date('n') - 1];
        $anio = cs_anio_($d['ciclo_escolar']);
        $nombreDoc = cs_nombre_planes_($d['materia'], $d['grado'], $d['mes'], $anio);
        $subtitulo = $d['materia'] . ' — ' . $d['grado'] . ' — ' . $d['mes'] . ' ' . $anio;
        google_exigir_configurado_('crear el documento de los planes diarios');
        $token = google_access_token_();
        $docUrl = cs_subir_doc_(
            $token,
            $nombreDoc,
            cs_html_doc_(
                'Planes diarios',
                $subtitulo,
                [
                    'Grupo: ' . $d['nivel'] . ' · ' . $d['grado'],
                    'Mes: ' . $d['mes'] . ' ' . $anio . ($d['ciclo_escolar'] !== '' ? ' · Ciclo ' . $d['ciclo_escolar'] : ''),
                    'Generado el ' . date('d/m/Y H:i') . ' — Gestión Escolar',
                ],
                $t
            )
        );
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'docUrl' => $docUrl]);
}

responder_error('Acción no válida.', 400);

<?php
/* =========================================================================
   api/examenes.php — Gestión Escolar V 3.0 (Fase 4, Exámenes)
   Crea exámenes de Google Forms desde la «Plantilla Base de Examen»,
   lee sus resultados y genera los exámenes calificados en Drive.

   Equivalente en PHP a ExamsService.js + ResultsService.js
   (V 1.7 / V 1.8) de Apps Script, con la API REST de Google por cURL
   (ver api/google.php). La lógica que se replica, tal cual:

   - Plantilla: el Doc «Plantilla Base de Examen» se lee con la API
     de Docs. Marcadores === ENCABEZADO === / === INSTRUCCIONES ===.
     Una pregunta es una línea que empieza por número y punto o
     paréntesis («1. ...»); los puntos van al final como «[N puntos]»
     (por defecto 1). Las opciones empiezan por letra o número de 1-2
     caracteres y punto o paréntesis («a) ...») y NO por un dígito
     (así «10. ...» es pregunta, no opción). La respuesta correcta
     termina en «*». Una pregunta solo se guarda si tiene enunciado,
     al menos una opción y EXACTAMENTE una correcta; si no, se
     registra una advertencia y se ignora (igual que cerrarBuffer()
     en inyectarEstructuraCompleta).
   - Crear examen (apiCrearExamenNuevo): siempre crea un Form NUEVO
     con el nombre y el grado que da el usuario. El Form es un quiz
     (isQuiz), con 4 campos de identificación (Nombre(s), Apellidos,
     Grado y Grupo Escolar, Fecha de Aplicación), una sección
     «Cuestionario», las instrucciones como descripción y cada
     pregunta como opción múltiple obligatoria con su respuesta
     correcta y sus puntos. El grado se guarda en la tabla `examenes`.
     El Form se mueve a la carpeta «Exámenes» de Drive.
   - Resultados (apiObtenerResultados): se lee la estructura del Form
     y sus respuestas; el nombre se toma solo de los campos de
     identificación exactos («Nombre(s) del Alumno», «Apellidos del
     Alumno»); el puntaje es la suma de los puntos de las respuestas
     correctas y la calificación es puntos/total*10 a 1 decimal
     (calcularCalificacionV14_).
   - Calificados (apiGenerarExamenesCalificados): un Doc por alumno
     (formato 'docs'), un PDF por alumno ('pdf') o un solo PDF con
     todos ('pdf_unico'), en la carpeta «Exámenes». El formato es el
     mismo que construirContenidoExamenCalificado_: título, Alumno,
     Grado, Puntos, Calificación /10, correo, preguntas con las
     opciones en verde (correcta) o rojo (respuesta incorrecta) y el
     puntaje total. Los Docs se crean subiendo HTML a Drive (que lo
     convierte a Doc); los PDF se sacan exportando el Doc y se sube
     el PDF a la carpeta; el Doc intermedio se manda a la papelera.
   - Exportar (apiExportarFormularioADocs): el examen imprimible en
     dos Docs, uno para el alumno (casillas vacías) y uno con la
     clave (correcta marcada con [X]).

   LIMITACIONES respecto a Apps Script (documentadas en el README):
   - Las imágenes de la plantilla NO se llevan al Form: la API de
     Forms no permite subir imágenes desde PHP con esta cuenta.
   - «Enviar copia por correo» solo activa que el Form recoja el
     correo verificado del alumno; el envío automático de la copia
     era un trigger de Apps Script y no tiene equivalente por REST.
   - Los exámenes creados en Apps Script no aparecen en «Mis
     exámenes»: esa lista solo muestra los creados desde esta app
     (tabla `examenes`). Para ver sus resultados o calificarlos se
     puede pegar su URL en Resultados / Calificados.

   Acciones (?accion=...), todas con sesión (exigir_login):
   - plantilla (GET): lee la plantilla y devuelve su estructura
     (preguntas, puntos, advertencias) sin crear nada.
   - crear (POST, JSON {nombre, grado, enviarCopia}): crea el Form.
   - listar (GET): exámenes creados desde esta app.
   - metricas (GET, ?formId= o ?url=): preguntas, puntos, secciones.
   - resultados (GET, ?formId= o ?url=): respuestas con detalle.
   - calificados (POST, JSON {formId, formato}): genera Docs/PDF.
   - exportar (POST, JSON {formId}): examen imprimible (2 Docs).
   Solo consultas preparadas (sin concatenar valores en el SQL).
   NINGÚN DELETE en este archivo (salvo mandar a la papelera el Doc
   intermedio al generar un PDF, que es reversible).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/google.php';

/* ---- IDs fijos del proyecto (Drive) ---- */
define('EXAM_PLANTILLA_DOC_ID', '1kfu2WbU5CLZUYJwr2hy178rVW95pW-ekFVBRm0a_TbE');
define('EXAM_CARPETA_EXAMENES_ID', '10TI8yLB_ZwiQsV12BO9WUhOOwv8J10NW');
define('EXAM_CARPETA_GENERADOS_ID', '1ybssyyc75ZEdOttuKjF_NWSH3Vgqxyz2');

$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Tabla de exámenes creados desde esta app (grado por examen, como
   EXAMEN_GRADO_V14_ en Apps Script, pero en MySQL para poder listar).
   Se crea sola si no existe; no borra nada. */
try {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS examenes ('
        . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
        . 'form_id VARCHAR(100) NOT NULL, '
        . 'nombre VARCHAR(200) NOT NULL, '
        . 'grado VARCHAR(60) NOT NULL, '
        . 'url_editar VARCHAR(500) NOT NULL, '
        . 'url_responder VARCHAR(500) NOT NULL, '
        . 'fecha_creacion DATETIME NOT NULL, '
        . 'PRIMARY KEY (id), '
        . 'UNIQUE KEY uk_examen_form (form_id), '
        . 'KEY idx_examenes_fecha (fecha_creacion)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
} catch (Exception $e) {
    responder_error('No se pudo preparar la tabla de exámenes.', 500);
}

/* Calificación 0-10 a 1 decimal, igual que calcularCalificacionV14_. */
function ex_calificacion_($obtenidos, $total) {
    if (!$total || $total <= 0) return 0;
    return round($obtenidos / $total * 10 * 10) / 10;
}

/* Extrae el ID de un Form de su URL o lo devuelve tal cual si ya es ID. */
function ex_form_id_($urlOId) {
    $s = trim((string)($urlOId ?? ''));
    if ($s === '') return '';
    if (preg_match('#/forms/d/([A-Za-z0-9_-]+)#', $s, $m)) return $m[1];
    if (preg_match('#^[A-Za-z0-9_-]{10,}$#', $s)) return $s;
    return '';
}

/* ==================== Parseo de la plantilla ==================== */
/* Extrae el texto de cada párrafo del Doc (API de Docs): devuelve la
   lista de líneas. También detecta si hay imágenes incrustadas (que
   la API de Forms no permite subir desde PHP). */
function ex_lineas_doc_($doc) {
    $lineas = [];
    $tieneImagenes = false;
    $contenido = $doc['body']['content'] ?? [];
    if (!is_array($contenido)) return [$lineas, $tieneImagenes];
    foreach ($contenido as $el) {
        $parrafo = $el['paragraph'] ?? null;
        if (!is_array($parrafo)) continue;
        $texto = '';
        foreach (($parrafo['elements'] ?? []) as $sub) {
            if (isset($sub['textRun']['content'])) {
                $texto .= (string)$sub['textRun']['content'];
            }
            if (isset($sub['inlineObjectElement'])) {
                $tieneImagenes = true;
            }
        }
        /* Un párrafo puede traer varias líneas (saltos de línea). */
        foreach (preg_split('/\r\n|\r|\n/', $texto) as $l) {
            $lineas[] = $l;
        }
    }
    return [$lineas, $tieneImagenes];
}

/* Parsea las líneas de la plantilla con las mismas reglas que
   inyectarEstructuraCompleta (ExamsService.js). Devuelve encabezado,
   instrucciones, preguntas y advertencias. */
function ex_parsear_plantilla_($lineas) {
    $regexOpcion = '/^[a-zA-Z0-9]{1,2}[\\.\)]\s*/';
    $preguntas = [];
    $advertencias = [];
    $buffer = null;
    $enEncabezado = false;
    $enInstrucciones = false;
    $lineasEncabezado = [];
    $lineasInstrucciones = [];

    $cerrarBuffer = function () use (&$buffer, &$preguntas, &$advertencias) {
        if (!$buffer) return;
        if (!isset($buffer['titulo']) || trim($buffer['titulo']) === '') {
            $advertencias[] = 'Se ignoró una pregunta sin texto de enunciado.';
        } elseif (count($buffer['opciones']) === 0) {
            $advertencias[] = 'Se ignoró la pregunta "' . $buffer['titulo'] . '" porque no se le detectaron opciones.';
        } else {
            $correctas = 0;
            foreach ($buffer['opciones'] as $o) { if (!empty($o['correcta'])) $correctas++; }
            if ($correctas !== 1) {
                $advertencias[] = 'Se ignoró la pregunta ' . ($buffer['numero'] !== '' ? $buffer['numero'] : '') . ' porque no tiene exactamente una opción correcta.';
            } else {
                $preguntas[] = $buffer;
            }
        }
        $buffer = null;
    };

    foreach ($lineas as $lineaCruda) {
        $texto = trim(str_replace("\xc2\xa0", ' ', (string)$lineaCruda));
        if (strpos($texto, '=== ENCABEZADO ===') !== false) { $enEncabezado = true; continue; }
        if (strpos($texto, '=== FIN ENCABEZADO ===') !== false) { $enEncabezado = false; continue; }
        if (strpos($texto, '=== INSTRUCCIONES ===') !== false) { $enInstrucciones = true; continue; }
        if (strpos($texto, '=== FIN INSTRUCCIONES ===') !== false) { $enInstrucciones = false; continue; }
        if ($enEncabezado) { if ($texto !== '') $lineasEncabezado[] = $texto; continue; }
        if ($enInstrucciones) { if ($texto !== '') $lineasInstrucciones[] = $texto; continue; }
        if ($texto === '') continue;

        /* Una línea es opción si empieza por 1-2 caracteres + . o )
           y NO empieza por un dígito (así «10. ...» es pregunta). */
        $esOpcion = preg_match($regexOpcion, $texto) && !preg_match('/^\d/', $texto);

        if (!$esOpcion) {
            $numero = '';
            if (preg_match('/^(\d+)[\.\)]\s*/', $texto, $m)) $numero = $m[1];
            $textoPregunta = trim(preg_replace('/^(\d+)[\.\)]\s*/', '', $texto));
            $puntos = 1;
            if (preg_match('/\[(\d+) puntos?\]$/', $textoPregunta, $mp)) {
                $puntos = max(1, (int)$mp[1]);
                $textoPregunta = trim(preg_replace('/\[(\d+) puntos?\]$/', '', $textoPregunta));
            }
            if ($textoPregunta !== '') {
                $cerrarBuffer();
                $buffer = ['titulo' => $textoPregunta, 'opciones' => [], 'puntos' => $puntos, 'numero' => $numero];
            }
        } elseif ($buffer) {
            $textoOpcion = trim(preg_replace($regexOpcion, '', $texto));
            $esCorrecta = false;
            if (substr($textoOpcion, -1) === '*') {
                $esCorrecta = true;
                $textoOpcion = trim(substr($textoOpcion, 0, -1));
            }
            if ($textoOpcion !== '') {
                $buffer['opciones'][] = ['texto' => $textoOpcion, 'correcta' => $esCorrecta];
            }
        }
    }
    $cerrarBuffer();

    return [
        'encabezado' => $lineasEncabezado,
        'instrucciones' => $lineasInstrucciones,
        'preguntas' => $preguntas,
        'advertencias' => $advertencias,
    ];
}

/* Lee la plantilla con la API de Docs y la parsea. */
function ex_leer_plantilla_($token) {
    $doc = google_get_json_(
        GOOGLE_DOCS_API . '/documents/' . EXAM_PLANTILLA_DOC_ID,
        $token,
        'leer la plantilla «Plantilla Base de Examen»'
    );
    list($lineas, $tieneImagenes) = ex_lineas_doc_($doc);
    $estructura = ex_parsear_plantilla_($lineas);
    $estructura['tituloDoc'] = (string)($doc['title'] ?? 'Plantilla Base de Examen');
    $estructura['urlDoc'] = 'https://docs.google.com/document/d/' . EXAM_PLANTILLA_DOC_ID . '/edit';
    if ($tieneImagenes) {
        $estructura['advertencias'][] = 'La plantilla tiene imágenes; la API de Forms no permite subirlas desde PHP, así que no se incluyeron en el examen.';
    }
    return $estructura;
}

/* ==================== Crear el Form ==================== */
/* Arma las peticiones batchUpdate para el Form, en el mismo orden que
   inyectarEstructuraCompleta: quiz, descripción, correo (si se pide),
   4 campos de identificación, sección «Cuestionario» y las preguntas.
   Devuelve la lista de requests (sin ejecutar). */
function ex_requests_form_($estructura, $enviarCopia) {
    $requests = [];
    $indice = 0;

    /* Quiz + descripción (instrucciones). */
    $requests[] = ['updateSettings' => [
        'settings' => ['quizSettings' => ['isQuiz' => true]],
        'updateMask' => 'quizSettings.isQuiz',
    ]];
    $instrucciones = implode("\n", $estructura['instrucciones']);
    if ($instrucciones !== '') {
        $requests[] = ['updateFormInfo' => [
            'info' => ['description' => $instrucciones],
            'updateMask' => 'description',
        ]];
    }
    /* Recoger el correo verificado del alumno (la copia automática por
       correo era un trigger de Apps Script y no tiene equivalente por
       REST; ver README). */
    if ($enviarCopia) {
        $requests[] = ['updateSettings' => [
            'settings' => ['emailCollectionType' => 'VERIFIED'],
            'updateMask' => 'emailCollectionType',
        ]];
    }

    $crearItem = function ($item) use (&$requests, &$indice) {
        $requests[] = ['createItem' => ['item' => $item, 'location' => ['index' => $indice]]];
        $indice++;
    };

    /* Campos de identificación (crearCamposIdentificacionAlumno). */
    $crearItem(['title' => 'Nombre(s) del Alumno:', 'questionItem' => ['question' => [
        'required' => true, 'textQuestion' => ['paragraph' => false],
    ]]]);
    $crearItem(['title' => 'Apellidos del Alumno (Paterno Materno):', 'questionItem' => ['question' => [
        'required' => true, 'textQuestion' => ['paragraph' => false],
    ]]]);
    $crearItem(['title' => 'Grado y Grupo Escolar:', 'questionItem' => ['question' => [
        'required' => true, 'textQuestion' => ['paragraph' => false],
    ]]]);
    $crearItem(['title' => 'Fecha de Aplicación:', 'questionItem' => ['question' => [
        'required' => true, 'dateQuestion' => ['includeYear' => true],
    ]]]);

    /* Sección del cuestionario. */
    $crearItem(['title' => 'Cuestionario', 'pageBreakItem' => (object)[]]);

    /* Preguntas: opción múltiple obligatoria con clave y puntos. */
    foreach ($estructura['preguntas'] as $p) {
        $opciones = [];
        $correcta = '';
        foreach ($p['opciones'] as $o) {
            $opciones[] = ['value' => $o['texto']];
            if (!empty($o['correcta'])) $correcta = $o['texto'];
        }
        $crearItem(['title' => $p['titulo'], 'questionItem' => ['question' => [
            'required' => true,
            'choiceQuestion' => ['type' => 'RADIO', 'options' => $opciones, 'shuffle' => false],
            'grading' => [
                'pointValue' => (int)$p['puntos'],
                'correctAnswers' => ['answers' => [['value' => $correcta]]],
            ],
        ]]]);
    }
    return $requests;
}

/* Crea el Form en Google y lo mueve a la carpeta «Exámenes».
   Devuelve [formId, urlEditar, urlResponder, advertencias]. */
function ex_crear_form_($token, $nombre, $grado, $enviarCopia, $estructura) {
    $tituloForm = trim(implode(' ', $estructura['encabezado']));
    if ($tituloForm === '') $tituloForm = $nombre;
    $creado = google_post_json_(
        GOOGLE_FORMS_API . '/forms',
        ['info' => ['title' => $tituloForm, 'documentTitle' => $nombre]],
        $token,
        'crear el formulario del examen'
    );
    $formId = (string)($creado['formId'] ?? '');
    if ($formId === '') {
        throw new Exception('Google creó el formulario pero no devolvió su ID.');
    }
    $advertencias = $estructura['advertencias'];

    /* Añadir todo el contenido en tandas de 20 peticiones. */
    $requests = ex_requests_form_($estructura, $enviarCopia);
    foreach (array_chunk($requests, 20) as $tanda) {
        google_post_json_(
            GOOGLE_FORMS_API . '/forms/' . rawurlencode($formId) . ':batchUpdate',
            ['requests' => $tanda, 'includeFormInResponse' => false],
            $token,
            'añadir las preguntas al formulario'
        );
    }

    /* Mover el Form a la carpeta «Exámenes» (sale de la raíz de Drive).
       Si falla, el examen ya está creado: se avisa y no se borra nada. */
    try {
        google_patch_json_(
            GOOGLE_DRIVE_API . '/files/' . rawurlencode($formId)
                . '?addParents=' . rawurlencode(EXAM_CARPETA_EXAMENES_ID)
                . '&removeParents=root',
            new stdClass(),
            $token,
            'mover el formulario a la carpeta «Exámenes»'
        );
    } catch (Exception $e) {
        $advertencias[] = 'El examen se creó, pero no se pudo mover a la carpeta «Exámenes» de Drive (quedó en la raíz de Mi unidad): ' . $e->getMessage();
    }

    $urlEditar = 'https://docs.google.com/forms/d/' . $formId . '/edit';
    $urlResponder = (string)($creado['responderUri'] ?? ('https://docs.google.com/forms/d/' . $formId . '/viewform'));
    return [$formId, $urlEditar, $urlResponder, $advertencias];
}

/* ==================== Estructura y respuestas ==================== */
/* Analiza la estructura de un Form (igual que analizarRespuestasFormulario_):
   lista de ítems con puntos y opciones, y el total de puntos. */
function ex_analizar_form_($form) {
    $lista = [];
    $total = 0;
    foreach (($form['items'] ?? []) as $item) {
        $titulo = (string)($item['title'] ?? '');
        $q = $item['questionItem']['question'] ?? null;
        $puntos = 0;
        $opciones = [];
        $questionId = null;
        if (is_array($q)) {
            $questionId = (string)($q['questionId'] ?? '');
            $puntos = (int)($q['grading']['pointValue'] ?? 0);
            $correctas = [];
            foreach (($q['grading']['correctAnswers']['answers'] ?? []) as $a) {
                $correctas[] = (string)($a['value'] ?? '');
            }
            $tipo = isset($q['choiceQuestion']) ? 'choice' : (isset($q['textQuestion']) ? 'text' : (isset($q['dateQuestion']) ? 'date' : 'otro'));
            if ($tipo === 'choice') {
                foreach (($q['choiceQuestion']['options'] ?? []) as $op) {
                    $v = (string)($op['value'] ?? '');
                    $opciones[] = ['valor' => $v, 'correcta' => in_array($v, $correctas, true)];
                }
            }
        }
        $esIdentificacion = (bool)preg_match('/nombre|apellido|grado|fecha de aplic/i', $titulo);
        if (!$esIdentificacion) $total += $puntos;
        $lista[] = [
            'itemId' => (string)($item['itemId'] ?? ''),
            'questionId' => $questionId,
            'titulo' => $titulo,
            'puntos' => $puntos,
            'opciones' => $opciones,
            'esIdentificacion' => $esIdentificacion,
            'esSeccion' => isset($item['pageBreakItem']),
        ];
    }
    return ['lista' => $lista, 'total' => $total];
}

/* Detalle de UNA respuesta (igual que detalleRespuesta_): nombre desde
   los campos de identificación exactos, puntaje y preguntas con su
   respuesta, si es correcta y los puntos obtenidos. */
function ex_detalle_respuesta_($respuesta, $info) {
    $porQuestionId = [];
    foreach (($respuesta['answers'] ?? []) as $qid => $ans) {
        $valores = [];
        foreach (($ans['textAnswers']['answers'] ?? []) as $a) {
            $valores[] = (string)($a['value'] ?? '');
        }
        $porQuestionId[(string)$qid] = implode(', ', $valores);
    }
    $nombre = '';
    $apellidos = '';
    $correo = (string)($respuesta['respondentEmail'] ?? '');
    $puntaje = 0;
    $preguntas = [];
    foreach ($info['lista'] as $it) {
        $texto = '';
        if ($it['questionId'] !== null && isset($porQuestionId[$it['questionId']])) {
            $texto = $porQuestionId[$it['questionId']];
        }
        if ($it['esIdentificacion']) {
            $tituloBajo = strtolower(trim($it['titulo']));
            if (strpos($tituloBajo, 'nombre(s) del alumno') === 0) $nombre = $texto;
            if (strpos($tituloBajo, 'apellidos del alumno') === 0) $apellidos = $texto;
            continue;
        }
        if ($it['esSeccion']) continue;
        if ($it['titulo'] !== '' && strtolower(trim($it['titulo'])) === 'cuestionario') continue;
        $correctas = [];
        foreach ($it['opciones'] as $o) { if (!empty($o['correcta'])) $correctas[] = $o['valor']; }
        $correcta = null;
        if (count($it['opciones']) > 0) {
            $correcta = in_array($texto, $correctas, true);
        }
        $obtenidos = $correcta ? $it['puntos'] : 0;
        $puntaje += $obtenidos;
        $preguntas[] = [
            'titulo' => $it['titulo'],
            'respuesta' => $texto,
            'correcta' => $correcta,
            'puntos' => $it['puntos'],
            'obtenidos' => $obtenidos,
            'opciones' => $it['opciones'],
            'correctaTexto' => implode(', ', $correctas),
        ];
    }
    $nombreCompleto = trim($nombre . ' ' . $apellidos);
    return [
        'nombre' => $nombreCompleto !== '' ? $nombreCompleto : ($correo !== '' ? $correo : 'Sin nombre'),
        'correo' => $correo,
        'puntaje' => $puntaje,
        'preguntas' => $preguntas,
    ];
}

/* Lee el Form y todas sus respuestas (paginado). Devuelve
   [form, info, respuestas]. */
function ex_leer_form_y_respuestas_($token, $formId) {
    $form = google_get_json_(
        GOOGLE_FORMS_API . '/forms/' . rawurlencode($formId),
        $token,
        'leer el formulario'
    );
    $info = ex_analizar_form_($form);
    $respuestas = [];
    $pageToken = null;
    do {
        $url = GOOGLE_FORMS_API . '/forms/' . rawurlencode($formId) . '/responses?pageSize=100';
        if ($pageToken) $url .= '&pageToken=' . rawurlencode($pageToken);
        $pagina = google_get_json_($url, $token, 'leer las respuestas del formulario');
        foreach (($pagina['responses'] ?? []) as $r) $respuestas[] = $r;
        $pageToken = $pagina['nextPageToken'] ?? null;
    } while ($pageToken);
    return [$form, $info, $respuestas];
}

/* ==================== Docs calificados (HTML -> Drive) ==================== */
/* Escapa texto para meterlo en el HTML que se sube a Drive. */
function ex_h_($s) {
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Contenido calificado de UN alumno en HTML (mismo formato que
   construirContenidoExamenCalificado_): título, Alumno, Grado,
   Puntos, Calificación /10, correo, preguntas con las opciones en
   verde (correcta) o rojo (respuesta incorrecta) y puntaje total.
   Verde #188038 y rojo #CC0000, como en Apps Script. */
function ex_html_calificado_($tituloForm, $detalle, $total, $grado) {
    $cal = ex_calificacion_($detalle['puntaje'], $total);
    $html = '<h1>' . ex_h_($tituloForm) . '</h1>'
        . '<p>Alumno: ' . ex_h_($detalle['nombre']) . '</p>'
        . '<p>Grado: ' . ex_h_($grado !== '' ? $grado : 'No registrado') . '</p>'
        . '<p>Puntos obtenidos: ' . $detalle['puntaje'] . ' de ' . $total . ' puntos</p>'
        . '<p>Calificación: ' . number_format($cal, 1) . ' / 10</p>';
    if ($detalle['correo'] !== '') {
        $html .= '<p>Correo: ' . ex_h_($detalle['correo']) . '</p>';
    }
    foreach ($detalle['preguntas'] as $p) {
        $html .= '<h2>' . ex_h_($p['titulo']) . ' (' . $p['puntos'] . ' puntos)</h2>';
        if (count($p['opciones']) > 0) {
            foreach ($p['opciones'] as $op) {
                $esRespuesta = $p['respuesta'] === $op['valor']
                    || ($p['respuesta'] !== '' && in_array($op['valor'], explode(', ', $p['respuesta']), true));
                if ($esRespuesta && $p['correcta']) {
                    $estilo = 'color:#188038;text-decoration:underline;';
                } elseif ($esRespuesta && !$p['correcta']) {
                    $estilo = 'color:#CC0000;text-decoration:underline;';
                } elseif (!empty($op['correcta']) && !$p['correcta']) {
                    $estilo = 'color:#188038;';
                } else {
                    $estilo = 'color:#000000;';
                }
                $html .= '<p style="' . $estilo . '">• ' . ex_h_($op['valor']) . '</p>';
            }
        } else {
            $estilo = 'color:#000000;';
            if ($p['correcta'] === true) $estilo = 'color:#188038;text-decoration:underline;';
            elseif ($p['correcta'] === false) $estilo = 'color:#CC0000;text-decoration:underline;';
            $html .= '<p style="' . $estilo . '">Respuesta del alumno: ' . ex_h_($p['respuesta']) . '</p>';
        }
        if ($p['correcta'] === false && $p['correctaTexto'] !== '') {
            $html .= '<p style="color:#188038;">Respuesta correcta: ' . ex_h_($p['correctaTexto']) . '</p>';
        }
        $html .= '<p>Puntos: ' . $p['obtenidos'] . ' de ' . $p['puntos'] . '</p>';
    }
    $html .= '<h2>Puntaje total: ' . $detalle['puntaje'] . ' de ' . $total . '</h2>';
    return $html;
}

/* Examen imprimible en HTML (apiExportarFormularioADocs): preguntas
   con casillas; $conClave marca la correcta con [X]. */
function ex_html_imprimible_($tituloForm, $descripcion, $form, $conClave) {
    $html = '<h1>' . ex_h_($tituloForm) . '</h1>';
    if ($descripcion !== '') {
        $html .= '<p><i>Instrucciones generales:<br>' . nl2br(ex_h_($descripcion)) . '</i></p>';
    }
    $html .= '<hr>';
    $n = 1;
    foreach (($form['items'] ?? []) as $item) {
        if (isset($item['pageBreakItem'])) {
            $html .= '<h2>' . ex_h_((string)($item['title'] ?? '')) . '</h2>';
            continue;
        }
        $q = $item['questionItem']['question'] ?? null;
        if (!is_array($q)) continue;
        $titulo = (string)($item['title'] ?? '');
        /* Los campos de identificación no son preguntas del examen. */
        if (preg_match('/nombre|apellido|grado|fecha de aplic/i', $titulo)) continue;
        $puntos = (int)($q['grading']['pointValue'] ?? 0);
        if (isset($q['choiceQuestion'])) {
            $correctas = [];
            foreach (($q['grading']['correctAnswers']['answers'] ?? []) as $a) {
                $correctas[] = (string)($a['value'] ?? '');
            }
            $html .= '<p><b>' . $n . '. ' . ex_h_($titulo) . ' ( ) ' . $puntos . ' pts.</b></p>';
            foreach (($q['choiceQuestion']['options'] ?? []) as $op) {
                $v = (string)($op['value'] ?? '');
                $esCorrecta = in_array($v, $correctas, true);
                if ($conClave && $esCorrecta) {
                    $html .= '<p><b>   [X] ' . ex_h_($v) . '  &lt;-- [RESPUESTA CORRECTA]</b></p>';
                } else {
                    $html .= '<p>   [  ] ' . ex_h_($v) . '</p>';
                }
            }
            $n++;
        } elseif (isset($q['textQuestion'])) {
            $html .= '<p><b>' . $n . '. ' . ex_h_($titulo) . '</b></p>';
            $html .= '<p>   __________________________________________________________________</p>';
            $n++;
        }
    }
    return $html;
}

/* Sube un HTML a Drive y lo convierte en un Google Doc dentro de la
   carpeta «Exámenes». Devuelve [id, url, nombre]. */
function ex_subir_doc_html_($token, $nombreDoc, $html) {
    $creado = google_drive_subir_(
        ['name' => $nombreDoc, 'mimeType' => 'application/vnd.google-apps.document', 'parents' => [EXAM_CARPETA_EXAMENES_ID]],
        $html,
        'text/html; charset=UTF-8',
        $token,
        'crear el documento en Drive'
    );
    $id = (string)($creado['id'] ?? '');
    if ($id === '') throw new Exception('Google creó el documento pero no devolvió su ID.');
    return [$id, (string)($creado['webViewLink'] ?? ('https://docs.google.com/document/d/' . $id . '/edit')), $nombreDoc];
}

/* Convierte un Doc de Drive a PDF: lo exporta, sube el PDF a la
   carpeta «Exámenes» y manda el Doc intermedio a la papelera.
   Devuelve [idPdf, urlPdf, nombrePdf]. */
function ex_doc_a_pdf_($token, $docId, $nombrePdf) {
    $bytes = google_get_binario_(
        GOOGLE_DRIVE_API . '/files/' . rawurlencode($docId) . '/export?mimeType=application/pdf',
        $token,
        'exportar el documento a PDF'
    );
    $creado = google_drive_subir_(
        ['name' => $nombrePdf, 'mimeType' => 'application/pdf', 'parents' => [EXAM_CARPETA_EXAMENES_ID]],
        $bytes,
        'application/pdf',
        $token,
        'guardar el PDF en Drive'
    );
    $idPdf = (string)($creado['id'] ?? '');
    if ($idPdf === '') throw new Exception('Google creó el PDF pero no devolvió su ID.');
    /* El Doc intermedio se manda a la papelera (reversible), como en
       Apps Script. Si falla, el PDF ya está guardado: solo se avisa. */
    try {
        google_patch_json_(
            GOOGLE_DRIVE_API . '/files/' . rawurlencode($docId),
            ['trashed' => true],
            $token,
            'mandar el documento intermedio a la papelera'
        );
    } catch (Exception $e) {
        /* No es fatal: el PDF ya existe. */
    }
    return [$idPdf, (string)($creado['webViewLink'] ?? ('https://drive.google.com/file/d/' . $idPdf . '/view')), $nombrePdf];
}

/* Nombre de archivo seguro (sin caracteres que Drive rechace). */
function ex_nombre_archivo_($s) {
    $s = trim((string)$s);
    $s = preg_replace('/[\/\\\\:*?"<>|]/', '-', $s);
    $s = preg_replace('/\s+/', ' ', $s);
    return $s !== '' ? $s : 'Sin nombre';
}

/* Grado guardado de un examen (tabla `examenes`), o '' si no está. */
function ex_grado_guardado_($pdo, $formId) {
    try {
        $stmt = $pdo->prepare('SELECT grado FROM examenes WHERE form_id = :form_id LIMIT 1');
        $stmt->execute([':form_id' => $formId]);
        $f = $stmt->fetch();
        return $f ? (string)$f['grado'] : '';
    } catch (Exception $e) {
        return '';
    }
}

/* ==================== plantilla (GET) ==================== */
if ($accion === 'plantilla' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    google_exigir_configurado_('leer la plantilla de examen');
    try {
        $token = google_access_token_();
        $estructura = ex_leer_plantilla_($token);
        $totalPuntos = 0;
        foreach ($estructura['preguntas'] as $p) $totalPuntos += (int)$p['puntos'];
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json([
        'ok' => true,
        'plantilla' => [
            'existe' => true,
            'titulo' => $estructura['tituloDoc'],
            'url' => $estructura['urlDoc'],
            'encabezado' => $estructura['encabezado'],
            'instrucciones' => $estructura['instrucciones'],
            'preguntas' => count($estructura['preguntas']),
            'puntos' => $totalPuntos,
            'advertencias' => $estructura['advertencias'],
        ],
    ]);
}

/* ==================== crear (POST) ==================== */
if ($accion === 'crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $nombre = trim((string)($body['nombre'] ?? ''));
    $grado = trim((string)($body['grado'] ?? ''));
    $enviarCopia = !empty($body['enviarCopia']);
    if ($nombre === '' || $grado === '') {
        responder_error('El nombre del examen y el grado son obligatorios.', 400);
    }
    google_exigir_configurado_('crear un examen');
    try {
        $token = google_access_token_();
        $estructura = ex_leer_plantilla_($token);
        if (count($estructura['preguntas']) === 0) {
            responder_error('La plantilla no tiene ninguna pregunta válida (cada pregunta necesita enunciado, opciones y exactamente una respuesta correcta marcada con *). Revisa las advertencias en la pestaña «Crear examen».', 400);
        }
        list($formId, $urlEditar, $urlResponder, $advertencias) = ex_crear_form_($token, $nombre, $grado, $enviarCopia, $estructura);
        $totalPuntos = 0;
        foreach ($estructura['preguntas'] as $p) $totalPuntos += (int)$p['puntos'];
        /* Guardar el examen (nombre, grado, enlaces) en la tabla. */
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO examenes (form_id, nombre, grado, url_editar, url_responder, fecha_creacion)
                 VALUES (:form_id, :nombre, :grado, :url_editar, :url_responder, NOW())
                 ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), grado = VALUES(grado),
                 url_editar = VALUES(url_editar), url_responder = VALUES(url_responder)'
            );
            $stmt->execute([
                ':form_id' => $formId, ':nombre' => $nombre, ':grado' => $grado,
                ':url_editar' => $urlEditar, ':url_responder' => $urlResponder,
            ]);
        } catch (Exception $e) {
            $advertencias[] = 'El examen se creó en Google, pero no se pudo guardar en la lista local: ' . $e->getMessage();
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json([
        'ok' => true,
        'examen' => [
            'formId' => $formId,
            'nombre' => $nombre,
            'grado' => $grado,
            'url' => $urlEditar,
            'urlResponder' => $urlResponder,
            'preguntas' => count($estructura['preguntas']),
            'puntos' => $totalPuntos,
            'advertencias' => $advertencias,
        ],
    ]);
}

/* ==================== listar (GET) ==================== */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $filas = $pdo->query(
            'SELECT form_id, nombre, grado, url_editar, url_responder, fecha_creacion
             FROM examenes ORDER BY fecha_creacion DESC, id DESC'
        )->fetchAll();
    } catch (Exception $e) {
        responder_error('No se pudo listar los exámenes.', 500);
    }
    $out = [];
    foreach ($filas as $f) {
        $out[] = [
            'formId' => (string)$f['form_id'],
            'nombre' => (string)$f['nombre'],
            'grado' => (string)$f['grado'],
            'url' => (string)$f['url_editar'],
            'urlResponder' => (string)$f['url_responder'],
            'fecha' => (string)$f['fecha_creacion'],
        ];
    }
    responder_json(['ok' => true, 'examenes' => $out, 'total' => count($out)]);
}

/* ==================== metricas (GET) ==================== */
if ($accion === 'metricas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $formId = ex_form_id_($_GET['formId'] ?? ($_GET['url'] ?? ''));
    if ($formId === '') responder_error('Falta el examen (ID o URL del formulario).', 400);
    google_exigir_configurado_('ver las métricas del examen');
    try {
        $token = google_access_token_();
        $form = google_get_json_(
            GOOGLE_FORMS_API . '/forms/' . rawurlencode($formId),
            $token,
            'leer el formulario'
        );
        $info = ex_analizar_form_($form);
        $preguntas = 0;
        $puntos = 0;
        $secciones = [];
        $secciones[] = (string)($form['info']['title'] ?? '');
        foreach ($info['lista'] as $it) {
            if ($it['esSeccion']) {
                $secciones[] = $it['titulo'];
                continue;
            }
            if ($it['esIdentificacion']) continue;
            if ($it['questionId'] !== null) {
                $preguntas++;
                $puntos += $it['puntos'];
            }
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json([
        'ok' => true,
        'metricas' => [
            'nombre' => (string)($form['info']['title'] ?? ''),
            'preguntas' => $preguntas,
            'puntos' => $puntos,
            'secciones' => $secciones,
        ],
    ]);
}

/* ==================== resultados (GET) ==================== */
if ($accion === 'resultados' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $formId = ex_form_id_($_GET['formId'] ?? ($_GET['url'] ?? ''));
    if ($formId === '') responder_error('Falta el examen (ID o URL del formulario).', 400);
    google_exigir_configurado_('ver los resultados del examen');
    try {
        $token = google_access_token_();
        list($form, $info, $respuestas) = ex_leer_form_y_respuestas_($token, $formId);
        $grado = ex_grado_guardado_($pdo, $formId);
        $detalles = [];
        foreach ($respuestas as $r) {
            $d = ex_detalle_respuesta_($r, $info);
            $detalles[] = [
                'nombre' => $d['nombre'],
                'correo' => $d['correo'],
                'puntaje' => $d['puntaje'],
                'total' => $info['total'],
                'calificacion' => ex_calificacion_($d['puntaje'], $info['total']),
                'fecha' => isset($r['createTime']) ? date('Y-m-d H:i', strtotime((string)$r['createTime'])) : '',
                'preguntas' => $d['preguntas'],
            ];
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json([
        'ok' => true,
        'examen' => [
            'formId' => $formId,
            'nombre' => (string)($form['info']['title'] ?? ''),
            'grado' => $grado,
            'preguntas' => count(array_filter($info['lista'], function ($it) { return !$it['esIdentificacion'] && !$it['esSeccion'] && $it['questionId'] !== null; })),
            'puntos' => $info['total'],
        ],
        'total' => $info['total'],
        'resultados' => $detalles,
    ]);
}

/* ==================== calificados (POST) ==================== */
if ($accion === 'calificados' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $formId = ex_form_id_($body['formId'] ?? ($body['url'] ?? ''));
    $formato = trim((string)($body['formato'] ?? 'docs'));
    if ($formato !== 'docs' && $formato !== 'pdf' && $formato !== 'pdf_unico') $formato = 'docs';
    if ($formId === '') responder_error('Falta el examen (ID o URL del formulario).', 400);
    google_exigir_configurado_('generar los exámenes calificados');
    try {
        $token = google_access_token_();
        list($form, $info, $respuestas) = ex_leer_form_y_respuestas_($token, $formId);
        $grado = ex_grado_guardado_($pdo, $formId);
        $tituloForm = (string)($form['info']['title'] ?? 'Examen');
        if (count($respuestas) === 0) {
            responder_json(['ok' => true, 'archivos' => [], 'total' => 0, 'mensaje' => 'El examen aún no tiene respuestas.']);
        }
        $archivos = [];
        if ($formato === 'pdf_unico') {
            $partes = [];
            foreach ($respuestas as $r) {
                $d = ex_detalle_respuesta_($r, $info);
                $partes[] = ex_html_calificado_($tituloForm, $d, $info['total'], $grado);
            }
            $html = implode('<div style="page-break-before: always;"></div>', $partes);
            $nombreDoc = 'Exámenes calificados - ' . $tituloForm;
            list($docId, $docUrl, $nombreDocCreado) = ex_subir_doc_html_($token, ex_nombre_archivo_($nombreDoc), $html);
            $nombrePdf = $nombreDoc . '.pdf';
            list($idPdf, $urlPdf, $nombrePdfCreado) = ex_doc_a_pdf_($token, $docId, ex_nombre_archivo_($nombrePdf));
            $archivos[] = ['nombre' => $nombrePdfCreado, 'url' => $urlPdf, 'formato' => 'pdf_unico'];
        } else {
            foreach ($respuestas as $r) {
                $d = ex_detalle_respuesta_($r, $info);
                $nombreDoc = 'Examen calificado - ' . $d['nombre'];
                $html = ex_html_calificado_($tituloForm, $d, $info['total'], $grado);
                list($docId, $docUrl, $nombreDocCreado) = ex_subir_doc_html_($token, ex_nombre_archivo_($nombreDoc), $html);
                if ($formato === 'pdf') {
                    $nombrePdf = $nombreDoc . '.pdf';
                    list($idPdf, $urlPdf, $nombrePdfCreado) = ex_doc_a_pdf_($token, $docId, ex_nombre_archivo_($nombrePdf));
                    $archivos[] = ['nombre' => $nombrePdfCreado, 'url' => $urlPdf, 'formato' => 'pdf'];
                } else {
                    $archivos[] = ['nombre' => $nombreDocCreado, 'url' => $docUrl, 'formato' => 'docs'];
                }
            }
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json(['ok' => true, 'archivos' => $archivos, 'total' => count($archivos)]);
}

/* ==================== exportar (POST) ==================== */
if ($accion === 'exportar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $formId = ex_form_id_($body['formId'] ?? ($body['url'] ?? ''));
    if ($formId === '') responder_error('Falta el examen (ID o URL del formulario).', 400);
    google_exigir_configurado_('exportar el examen a Docs');
    try {
        $token = google_access_token_();
        $form = google_get_json_(
            GOOGLE_FORMS_API . '/forms/' . rawurlencode($formId),
            $token,
            'leer el formulario'
        );
        $tituloForm = (string)($form['info']['title'] ?? 'Examen');
        $descripcion = (string)($form['info']['description'] ?? '');
        $htmlAlumno = ex_html_imprimible_($tituloForm, $descripcion, $form, false);
        $htmlClave = ex_html_imprimible_($tituloForm, $descripcion, $form, true);
        list($idA, $urlA, $nombreA) = ex_subir_doc_html_($token, ex_nombre_archivo_('Examen Imprimible - ' . $tituloForm), $htmlAlumno);
        list($idC, $urlC, $nombreC) = ex_subir_doc_html_($token, ex_nombre_archivo_('Examen Imprimible (Clave) - ' . $tituloForm), $htmlClave);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 500);
    }
    responder_json([
        'ok' => true,
        'archivos' => [
            ['nombre' => $nombreA, 'url' => $urlA, 'formato' => 'docs'],
            ['nombre' => $nombreC, 'url' => $urlC, 'formato' => 'docs'],
        ],
    ]);
}

responder_error('Acción no válida.', 400);

<?php
/* =========================================================================
   api/gemini.php — Gestión Escolar V 3.0 (Fase 5)
   Redacción asistida con Gemini (Google AI), por cURL directo a la
   API de Gemini (sin Composer, igual que api/google.php).

   Equivalente en PHP a GeminiService.js (V 2.15) de Apps Script:
   - La llave NUNCA va en el código: se guarda en config.php como
     GEMINI_API_KEY (el valor real lo pone Josué a mano en el File
     Manager, como las credenciales de Google). Aquí va solo el
     placeholder con guarda defined(), para que si config.php ya la
     define, esa valga. Sin llave, las acciones devuelven un error
     claro y NO un 500; el guardado normal nunca depende de Gemini.
   - Modelo gemini-3.8-flash (el mismo de Apps Script desde V 2.15.1).
   - redactar: UNA observación de conducta breve (2-3 frases) a partir
     de una valoración, el periodo y una nota breve opcional.
   - mejorar: reescribe un texto con redacción más clara y profesional.
   - analizar: análisis corto de un alumno en un periodo, con sus datos
     reales de asistencia, calificaciones (final ponderado igual que
     rep_final_ponderado_ en api/reporte-alumno.php) y observaciones.
   Los prompts son los mismos de GeminiService.js, tal cual.

   Acciones (?accion=...), todas con sesión (exigir_login):
   - estado   (GET): {configurada: true/false} (sin devolver la llave).
   - redactar (POST): {valoracion, periodo, nota}.
   - mejorar  (POST): {texto}.
   - analizar (POST): {nombre, apellidos, nivel, grado, periodo}.
   Solo consultas preparadas (sin concatenar valores en el SQL).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/gemini_lib.php';

$GEMINI_VALORACIONES = ['Excelente', 'Buena', 'Regular', 'Mala'];
$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

function gem_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

/* Redondeo a 1 decimal, igual que rep_redondear1_ en
   api/reporte-alumno.php. */
function gem_redondear1_($n) {
    return round((float)$n * 10) / 10;
}

/* Final ponderado, igual que rep_final_ponderado_ en
   api/reporte-alumno.php (V 2.18.2): promedios por rasgo a 1 decimal,
   pesos solo de los rasgos con datos, rasgos fuera del esquema se
   promedian aparte y se combinan a la mitad. */
function gem_final_ponderado_($entradas, $esquema) {
    $sumas = [];
    $conteos = [];
    foreach ($entradas as $e) {
        $rasgo = (string)$e['rasgo'];
        $cal = (float)$e['calificacion'];
        if (!array_key_exists($rasgo, $sumas)) { $sumas[$rasgo] = 0; $conteos[$rasgo] = 0; }
        $sumas[$rasgo] += $cal;
        $conteos[$rasgo]++;
    }
    $porRasgo = [];
    foreach ($sumas as $rasgo => $suma) {
        $porRasgo[$rasgo] = gem_redondear1_($suma / $conteos[$rasgo]);
    }
    $sumaPesos = 0;
    $sumaPonderada = 0;
    foreach ($esquema as $es) {
        $rasgo = (string)$es['nombre'];
        if (!array_key_exists($rasgo, $porRasgo)) continue;
        $sumaPesos += (float)$es['valor'];
        $sumaPonderada += $porRasgo[$rasgo] * (float)$es['valor'];
    }
    $extra = [];
    foreach (array_keys($porRasgo) as $rasgo) {
        $enEsquema = false;
        foreach ($esquema as $es) {
            if ((string)$es['nombre'] === $rasgo) { $enEsquema = true; break; }
        }
        if (!$enEsquema) $extra[] = $rasgo;
    }
    $final = null;
    if ($sumaPesos > 0) {
        $final = gem_redondear1_($sumaPonderada / $sumaPesos);
        if (count($extra)) {
            $sumaExtra = 0;
            foreach ($extra as $rasgo) $sumaExtra += $porRasgo[$rasgo];
            $final = gem_redondear1_(($final + ($sumaExtra / count($extra))) / 2);
        }
    } elseif (count($extra)) {
        $s = 0;
        foreach ($extra as $rasgo) $s += $porRasgo[$rasgo];
        $final = gem_redondear1_($s / count($extra));
    }
    return ['porRasgo' => $porRasgo, 'final' => $final];
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* ==================== estado (GET) ==================== */
if ($accion === 'estado' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    responder_json(['ok' => true, 'configurada' => gem_configurada_()]);
}

/* ==================== redactar (POST) ==================== */
if ($accion === 'redactar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = gem_leer_json();
    $valoracion = trim((string)($datos['valoracion'] ?? ''));
    $periodo = trim((string)($datos['periodo'] ?? ''));
    $nota = trim((string)($datos['nota'] ?? ''));
    if (!in_array($valoracion, $GLOBALS['GEMINI_VALORACIONES'], true)) {
        responder_error('Elige la valoración (Excelente, Buena, Regular o Mala).', 400);
    }
    if ($periodo === '') responder_error('Elige el periodo.', 400);
    if (gem_largo_($nota) > 300) responder_error('La nota breve es muy larga (máximo 300 caracteres).', 400);
    $prompt = 'Redacta UNA observación de conducta escolar breve, de 2 a 3 frases, en tercera persona, con tono profesional y constructivo, '
        . 'para el registro de un alumno. La valoración de su conducta en el periodo "' . $periodo . '" es "' . $valoracion . '". '
        . ($nota !== '' ? 'Nota breve del maestro: "' . $nota . '". ' : '')
        . 'La observación debe ser coherente con la valoración y con la nota, sin inventar datos, nombres ni hechos que no se te dieron. '
        . 'Devuelve solo el texto de la observación, sin encabezados ni comillas.';
    try {
        $texto = gem_llamar_($prompt);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'texto' => $texto]);
}

/* ==================== mejorar (POST) ==================== */
if ($accion === 'mejorar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = gem_leer_json();
    $texto = trim((string)($datos['texto'] ?? ''));
    if ($texto === '') responder_error('Escribe primero la observación que quieres mejorar.', 400);
    if (gem_largo_($texto) > 1000) responder_error('El texto es muy largo (máximo 1000 caracteres).', 400);
    $prompt = 'Reescribe el siguiente texto de una observación escolar con una redacción más clara y profesional, en tercera persona y tono constructivo, '
        . 'manteniendo exactamente el mismo sentido y los mismos datos. No agregues datos, nombres ni hechos inventados, no alargues el texto más de lo necesario. '
        . 'Devuelve solo el texto reescrito, sin encabezados ni comillas.' . "\n\nTexto:\n" . $texto;
    try {
        $textoNuevo = gem_llamar_($prompt);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'texto' => $textoNuevo]);
}

/* ==================== analizar (POST) ==================== */
if ($accion === 'analizar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = gem_leer_json();
    $nombre = trim((string)($datos['nombre'] ?? ''));
    $apellidos = trim((string)($datos['apellidos'] ?? ''));
    $nivel = trim((string)($datos['nivel'] ?? ''));
    $grado = trim((string)($datos['grado'] ?? ''));
    $periodo = trim((string)($datos['periodo'] ?? ''));
    if ($nombre === '' || $nivel === '' || $grado === '' || $periodo === '') {
        responder_error('Falta el alumno, el nivel, el grado o el periodo.', 400);
    }
    try {
        /* Asistencia del alumno en el periodo (conteo por estado). */
        $stmt = $pdo->prepare(
            'SELECT estado, COUNT(*) AS n FROM asistencia
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos GROUP BY estado'
        );
        $stmt->execute([
            ':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ]);
        $asistencia = ['total' => 0, 'presentes' => 0, 'justificados' => 0, 'ausentes' => 0, 'retardos' => 0];
        foreach ($stmt->fetchAll() as $fila) {
            $n = (int)$fila['n'];
            $asistencia['total'] += $n;
            if ($fila['estado'] === 'Presente') $asistencia['presentes'] = $n;
            elseif ($fila['estado'] === 'Justificado') $asistencia['justificados'] = $n;
            elseif ($fila['estado'] === 'Ausente') $asistencia['ausentes'] = $n;
            elseif ($fila['estado'] === 'Retardo') $asistencia['retardos'] = $n;
        }
        $porcentaje = $asistencia['total'] > 0
            ? gem_redondear1_(($asistencia['presentes'] + $asistencia['justificados']) / $asistencia['total'] * 100)
            : 0;

        /* Calificaciones del alumno en el periodo + final ponderado. */
        $stmt = $pdo->prepare(
            'SELECT rasgo, calificacion FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos'
        );
        $stmt->execute([
            ':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ]);
        $entradas = $stmt->fetchAll();
        $stmt = $pdo->prepare(
            'SELECT rasgo AS nombre, valor FROM esquemas_calificacion WHERE nivel = :nivel ORDER BY id'
        );
        $stmt->execute([':nivel' => $nivel]);
        $esquema = $stmt->fetchAll();
        $calc = gem_final_ponderado_($entradas, $esquema);

        /* Observaciones del alumno en el periodo. */
        $stmt = $pdo->prepare(
            'SELECT DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, tipo, observacion
             FROM observaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos
             ORDER BY fecha ASC, id ASC'
        );
        $stmt->execute([
            ':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ]);
        $obs = $stmt->fetchAll();
    } catch (Exception $e) {
        responder_error('No se pudieron leer los datos del alumno.', 500);
    }

    $lineas = [];
    $lineas[] = 'Alumno: ' . $nombre . ' ' . $apellidos . ' (' . $nivel . ' · ' . $grado . '), periodo: ' . $periodo . '.';
    $lineas[] = 'Asistencia: ' . $porcentaje . '% de asistencia sobre ' . $asistencia['total'] . ' días registrados'
        . ' (presentes: ' . $asistencia['presentes'] . ', justificados: ' . $asistencia['justificados']
        . ', ausentes: ' . $asistencia['ausentes'] . ', retardos: ' . $asistencia['retardos'] . ').';
    if ($calc['final'] !== null) {
        $rasgosTxt = [];
        foreach ($calc['porRasgo'] as $rasgo => $prom) $rasgosTxt[] = $rasgo . ': ' . $prom;
        $lineas[] = 'Calificaciones: promedio final ' . $calc['final']
            . (count($rasgosTxt) ? ' (' . implode(', ', $rasgosTxt) . ')' : '') . '.';
    } else {
        $lineas[] = 'Calificaciones: sin calificaciones registradas en este periodo.';
    }
    if (!count($obs)) {
        $lineas[] = 'Observaciones: ninguna registrada en este periodo.';
    } else {
        $obsTxt = [];
        foreach ($obs as $o) $obsTxt[] = $o['fecha'] . ' (' . $o['tipo'] . '): ' . $o['observacion'];
        $lineas[] = 'Observaciones del periodo:' . "\n- " . implode("\n- ", $obsTxt);
    }
    $prompt = 'Eres un asistente para un maestro de secundaria y bachillerato. Con los siguientes datos reales de un alumno, escribe un análisis corto en español, '
        . 'de 4 a 6 líneas, con tono profesional, que incluya: una fortaleza, un punto a atender y una sugerencia concreta para el maestro. '
        . 'Usa solo los datos que se te dan; no inventes nombres, materias, fechas ni hechos. Si algún dato falta, dilo tal cual.' . "\n\n" . implode("\n", $lineas);
    try {
        $analisis = gem_llamar_($prompt);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'analisis' => $analisis]);
}

responder_error('Acción no válida.', 400);

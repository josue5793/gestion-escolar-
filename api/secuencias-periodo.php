<?php
/* =========================================================================
   api/secuencias-periodo.php — Gestión Escolar V 3.2 (Fase 47;
   Fase 47b: marcar_realizada enlaza tipos exactos, relee la fila
   y responde con el progreso guardado)
   Secuencias didácticas de periodo: importación estructurada a BD,
   lista con progreso, marca de sesión realizada + observación y
   plan diario por sesión (diseño 10 dic 2026).

   Acciones (?accion=...), todas con sesión de maestro (exigir_login):
   - sembrar_periodo2 (POST): importa las 4 secuencias reales del
     Periodo 2 (1°, 2°, 3° A, 3° B) desde
     api/secuencias-periodo-datos.php. Idempotente: reimportar no
     duplica ni borra realizadas/observaciones/planes.
   - importar (POST): {datos, sesiones} estructurados → importación
     idempotente (misma clave que la siembra).
   - listar_periodo (GET): secuencias de periodo con rango,
     progreso (realizadas de total) y próxima sesión.
   - obtener_periodo (GET, ?id=): secuencia + sesiones completas.
   - marcar_realizada (POST): {sesionId, realizada, observacion}.
   - generar_plan_sesion (POST): {sesionId} → plan con Gemini desde
     los campos guardados de ESA sesión (no relee el Doc entero).
   - guardar_plan_sesion (POST): {sesionId, plan}.
   La sesión del día para Ahora la sirve api/planeacion.php
   (sesion_hoy) usando la misma librería.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/secuencias-periodo-lib.php';
require_once __DIR__ . '/secuencias-periodo-datos.php';
require_once __DIR__ . '/gemini_lib.php';

$accion = trim((string)($_GET['accion'] ?? ''));
exigir_login();

function plp_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}
plp_asegurar_($pdo);

/* ==================== sembrar_periodo2 (POST) ==================== */
if ($accion === 'sembrar_periodo2' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $resultados = [];
    try {
        foreach (plp_datos_periodo2_() as $sec) {
            $sesiones = $sec['sesiones'];
            unset($sec['sesiones']);
            list($id, $creada, $ins, $act) = plp_importar_($pdo, $sec, $sesiones);
            $resultados[] = [
                'id' => $id, 'grado' => $sec['grado'], 'materia' => $sec['materia'],
                'creada' => $creada, 'sesiones' => count($sesiones),
                'insertadas' => $ins, 'actualizadas' => $act,
            ];
        }
    } catch (Exception $e) {
        responder_error('No se pudieron importar las secuencias del Periodo 2.', 500);
    }
    responder_json(['ok' => true, 'secuencias' => $resultados]);
}

/* ==================== importar (POST) ==================== */
if ($accion === 'importar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = plp_leer_json();
    $d = is_array($datos['datos'] ?? null) ? $datos['datos'] : [];
    $sesiones = is_array($datos['sesiones'] ?? null) ? $datos['sesiones'] : [];
    foreach (['materia', 'nivel', 'grado', 'periodo', 'ciclo_escolar'] as $campo) {
        if (trim((string)($d[$campo] ?? '')) === '') {
            responder_error('Falta el dato «' . $campo . '» de la secuencia.', 400);
        }
    }
    if (!count($sesiones)) responder_error('La secuencia no trae sesiones.', 400);
    /* Advertencias sin corregir nada solo: fechas vacías o duplicadas
       se reportan; la importación guarda lo que vino. */
    $advertencias = [];
    $vistas = [];
    foreach ($sesiones as $s) {
        $f = plp_fecha_valida_($s['fecha'] ?? '');
        if (!$f && empty($s['sin_sesion'])) {
            $advertencias[] = 'Sesión ' . (int)($s['n'] ?? 0) . ' sin fecha válida.';
        } elseif ($f && isset($vistas[$f])) {
            $advertencias[] = 'Fecha duplicada: ' . $f . ' (sesiones ' . $vistas[$f] . ' y ' . (int)($s['n'] ?? 0) . ').';
        } elseif ($f) {
            $vistas[$f] = (int)($s['n'] ?? 0);
        }
    }
    try {
        list($id, $creada, $ins, $act) = plp_importar_($pdo, $d, $sesiones);
    } catch (Exception $e) {
        responder_error('No se pudo importar la secuencia.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'creada' => $creada,
                    'insertadas' => $ins, 'actualizadas' => $act,
                    'advertencias' => $advertencias]);
}

/* ==================== listar_periodo (GET) ==================== */
if ($accion === 'listar_periodo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query(
            "SELECT p.id, DATE_FORMAT(p.fecha, '%Y-%m-%d') AS fecha,
                    DATE_FORMAT(p.fecha_fin, '%Y-%m-%d') AS fechaFin,
                    p.periodo, p.nivel, p.grado, p.materia, p.proyecto,
                    p.ciclo_escolar AS cicloEscolar, p.horario,
                    p.doc_secuencia_url AS docUrl, p.evaluacion,
                    COUNT(s.id) AS total,
                    SUM(CASE WHEN s.realizada = 1 THEN 1 ELSE 0 END) AS realizadas
             FROM planeaciones p
             LEFT JOIN secuencia_sesiones s ON s.planeacion_id = p.id
             WHERE p.tipo = 'periodo'
             GROUP BY p.id
             ORDER BY p.nivel ASC, p.grado ASC, p.id ASC"
        );
        $lista = $stmt->fetchAll();
        $hoy = date('Y-m-d');
        foreach ($lista as &$r) {
            $r['id'] = (int)$r['id'];
            $r['total'] = (int)$r['total'];
            $r['realizadas'] = (int)$r['realizadas'];
            $stmt2 = $pdo->prepare(
                'SELECT n, DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, hora, tema
                 FROM secuencia_sesiones
                 WHERE planeacion_id = :pid AND sin_sesion = 0 AND fecha >= :hoy
                 ORDER BY fecha ASC, n ASC LIMIT 1'
            );
            $stmt2->execute([':pid' => $r['id'], ':hoy' => $hoy]);
            $prox = $stmt2->fetch();
            $r['proxima'] = $prox ? [
                'n' => (int)$prox['n'], 'fecha' => $prox['fecha'],
                'hora' => $prox['hora'], 'tema' => $prox['tema'],
            ] : null;
        }
        unset($r);
    } catch (Exception $e) {
        responder_error('No se pudieron leer las secuencias de periodo.', 500);
    }
    responder_json(['ok' => true, 'total' => count($lista), 'secuencias' => $lista]);
}

/* ==================== obtener_periodo (GET) ==================== */
if ($accion === 'obtener_periodo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) responder_error('Falta la secuencia.', 400);
    try {
        $stmt = $pdo->prepare(
            "SELECT id, DATE_FORMAT(fecha, '%Y-%m-%d') AS fecha,
                    DATE_FORMAT(fecha_fin, '%Y-%m-%d') AS fechaFin,
                    periodo, nivel, grado, materia, proyecto, pda, adecuaciones,
                    ciclo_escolar AS cicloEscolar, horario, campo_formativo AS campoFormativo,
                    ejes, problema, evaluacion, doc_secuencia_url AS docUrl
             FROM planeaciones WHERE id = :id AND tipo = 'periodo'"
        );
        $stmt->execute([':id' => $id]);
        $p = $stmt->fetch();
        if (!$p) responder_error('Esa secuencia de periodo ya no existe.', 404);
        $p['id'] = (int)$p['id'];
        $stmt = $pdo->prepare(
            'SELECT id, n, DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, hora, bloque,
                    tema, inicio, desarrollo, cierre, producto, evaluacion, ajuste,
                    sin_sesion, motivo, plan, realizada, observacion,
                    DATE_FORMAT(realizada_en, "%Y-%m-%d %H:%i") AS realizadaEn
             FROM secuencia_sesiones WHERE planeacion_id = :pid ORDER BY n ASC'
        );
        $stmt->execute([':pid' => $id]);
        $sesiones = $stmt->fetchAll();
        foreach ($sesiones as &$s) {
            $s['id'] = (int)$s['id'];
            $s['n'] = (int)$s['n'];
            $s['sin_sesion'] = ((int)$s['sin_sesion'] === 1);
            $s['realizada'] = ((int)$s['realizada'] === 1);
        }
        unset($s);
        $p['sesiones'] = $sesiones;
        $p['total'] = count($sesiones);
        $p['realizadas'] = 0;
        foreach ($sesiones as $s) if ($s['realizada']) $p['realizadas']++;
    } catch (Exception $e) {
        responder_error('No se pudo leer la secuencia de periodo.', 500);
    }
    responder_json(['ok' => true, 'secuencia' => $p]);
}

/* ==================== marcar_realizada (POST) ==================== */
/* Marca/desmarca la sesión y guarda la observación en la misma
   llamada (la UI manda ambos). Desmarcar no borra la observación
   salvo que venga vacía explícita. */
if ($accion === 'marcar_realizada' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = plp_leer_json();
    $sesionId = (int)($datos['sesionId'] ?? 0);
    if ($sesionId <= 0) responder_error('Falta la sesión.', 400);
    $realizada = !empty($datos['realizada']) ? 1 : 0;
    $observacion = array_key_exists('observacion', $datos)
        ? trim((string)$datos['observacion']) : null;
    try {
        /* Fase 47b: enlace de tipos exacto (entero y NULL real, no
           cadena vacía) y relectura de la fila para responder con lo
           que quedó guardado y el progreso de la secuencia; si la
           relectura no coincide, error claro en vez de un ok falso.
           En la verificación de la 47 el guardado no persistió y la
           UI no tuvo forma de saber qué había pasado. */
        $stmt = $pdo->prepare(
            'UPDATE secuencia_sesiones
             SET realizada = :realizada,
                 realizada_en = CASE WHEN :realizada2 = 1 THEN NOW() ELSE NULL END,
                 observacion = :observacion
             WHERE id = :id'
        );
        $stmt->bindValue(':realizada', $realizada, PDO::PARAM_INT);
        $stmt->bindValue(':realizada2', $realizada, PDO::PARAM_INT);
        if ($observacion === null || $observacion === '') {
            $stmt->bindValue(':observacion', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':observacion', $observacion, PDO::PARAM_STR);
        }
        $stmt->bindValue(':id', $sesionId, PDO::PARAM_INT);
        $stmt->execute();
        $stmt = $pdo->prepare(
            'SELECT id, planeacion_id, realizada, observacion,
                    DATE_FORMAT(realizada_en, "%Y-%m-%d %H:%i") AS realizadaEn
             FROM secuencia_sesiones WHERE id = :id'
        );
        $stmt->execute([':id' => $sesionId]);
        $fila = $stmt->fetch();
        if (!$fila) responder_error('Esa sesión ya no existe.', 404);
        if ((int)$fila['realizada'] !== $realizada
            || (string)($fila['observacion'] ?? '') !== (string)($observacion ?? '')) {
            responder_error('La marca no quedó guardada en la base de datos. Inténtalo de nuevo.', 500);
        }
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN realizada = 1 THEN 1 ELSE 0 END) AS realizadas
             FROM secuencia_sesiones WHERE planeacion_id = :pid'
        );
        $stmt->execute([':pid' => (int)$fila['planeacion_id']]);
        $progreso = $stmt->fetch();
    } catch (Exception $e) {
        responder_error('No se pudo guardar la marca de la sesión.', 500);
    }
    responder_json([
        'ok' => true,
        'realizada' => ((int)$fila['realizada'] === 1),
        'sesion' => [
            'id' => (int)$fila['id'],
            'planeacionId' => (int)$fila['planeacion_id'],
            'realizada' => ((int)$fila['realizada'] === 1),
            'observacion' => $fila['observacion'],
            'realizadaEn' => $fila['realizadaEn'],
        ],
        'realizadas' => (int)($progreso['realizadas'] ?? 0),
        'total' => (int)($progreso['total'] ?? 0),
    ]);
}

/* ==================== plan por sesión ==================== */
function plp_sesion_con_secuencia_($pdo, $sesionId) {
    $stmt = $pdo->prepare(
        'SELECT s.*, p.materia, p.nivel, p.grado, p.periodo, p.proyecto
         FROM secuencia_sesiones s
         JOIN planeaciones p ON p.id = s.planeacion_id
         WHERE s.id = :id'
    );
    $stmt->execute([':id' => $sesionId]);
    return $stmt->fetch();
}

if ($accion === 'generar_plan_sesion' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = plp_leer_json();
    $sesionId = (int)($datos['sesionId'] ?? 0);
    if ($sesionId <= 0) responder_error('Falta la sesión.', 400);
    try {
        $s = plp_sesion_con_secuencia_($pdo, $sesionId);
    } catch (Exception $e) {
        responder_error('No se pudo leer la sesión.', 500);
    }
    if (!$s) responder_error('Esa sesión ya no existe.', 404);
    $prompt = implode("\n", [
        'Eres un docente de informática de secundaria en México. Escribe el PLAN DIARIO de esta sesión en texto plano, listo para imprimir.',
        'Materia: ' . $s['materia'] . ' · ' . $s['nivel'] . ' ' . $s['grado'] . ' · ' . $s['periodo'],
        'Proyecto integrador: ' . (string)$s['proyecto'],
        'Sesión ' . (int)$s['n'] . ' · ' . (string)$s['fecha'] . ' ' . (string)$s['hora'] . ' · ' . (string)$s['bloque'],
        'Tema: ' . $s['tema'],
        'Inicio (10 min): ' . (string)$s['inicio'],
        'Desarrollo (30 min): ' . (string)$s['desarrollo'],
        'Cierre (10 min): ' . (string)$s['cierre'],
        'Producto / evidencia: ' . (string)$s['producto'],
        'Evaluación: ' . (string)$s['evaluacion'],
        'Ajuste razonable: ' . (string)$s['ajuste'],
        'Estructura: encabezado con materia, grupo, fecha y tema; Objetivo; Inicio (10 min); Desarrollo (30 min); Cierre (10 min); Producto; Evaluación; Ajuste razonable; Recursos. Usa SOLO los datos de arriba; no inventes fechas, nombres de alumnos ni hechos. Devuelve solo el texto del plan.',
    ]);
    try {
        $plan = gem_llamar_($prompt);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 502);
    }
    $plan = trim((string)$plan);
    if ($plan === '') responder_error('Gemini no devolvió el plan. Inténtalo de nuevo.', 502);
    responder_json(['ok' => true, 'plan' => $plan]);
}

if ($accion === 'guardar_plan_sesion' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = plp_leer_json();
    $sesionId = (int)($datos['sesionId'] ?? 0);
    $plan = trim((string)($datos['plan'] ?? ''));
    if ($sesionId <= 0) responder_error('Falta la sesión.', 400);
    if (strlen($plan) > 50000) responder_error('El plan es demasiado largo.', 400);
    try {
        $stmt = $pdo->prepare(
            'UPDATE secuencia_sesiones SET plan = :plan WHERE id = :id'
        );
        $stmt->execute([':plan' => ($plan === '' ? null : $plan), ':id' => $sesionId]);
        $stmt = $pdo->prepare('SELECT id FROM secuencia_sesiones WHERE id = :id');
        $stmt->execute([':id' => $sesionId]);
        if (!$stmt->fetch()) responder_error('Esa sesión ya no existe.', 404);
    } catch (Exception $e) {
        responder_error('No se pudo guardar el plan de la sesión.', 500);
    }
    responder_json(['ok' => true]);
}

responder_error('Acción no válida.', 400);

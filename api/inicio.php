<?php
/* =========================================================================
   api/inicio.php — Gestión Escolar V 3.0 (Fase 1)
   Datos para la vista Inicio: fecha/hora del servidor, conteos de
   alumnos y de asistencia, y la clase activa / próxima clase según la
   tabla `horarios`.

   La lógica de clase activa es la misma que relCalcularAhora_() de
   AppReloj.js.html (V 2.16), pero calculada en el servidor con la hora
   de America/Mexico_City: activa es la clase de hoy con
   inicio <= ahora < fin; si no hay activa, la próxima es la primera
   clase de hoy que empieza después de ahora, y si hoy ya no hay más,
   la primera clase del próximo día con clases (Lunes a Viernes, dando
   la vuelta a la semana). La hora del servidor es la que manda para
   decidir la clase; el reloj que se ve en pantalla sigue siendo el
   del dispositivo (como en la V 2.16).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_error('Método no permitido.', 405);
}

$sesion = exigir_login();

$DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$DIAS_CLASE = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];
$MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
          'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

function minutos_de_hora($hhmm) {
    $partes = explode(':', (string)$hhmm);
    if (count($partes) < 2) return null;
    return ((int)$partes[0]) * 60 + (int)$partes[1];
}

function texto_clase($c) {
    /* "Secundaria 2° · 07:30–08:20 · Josué" (mismo formato del Inicio). */
    return $c['nivel'] . ' ' . $c['grupo'] . ' · '
        . substr($c['inicio'], 0, 5) . '–' . substr($c['fin'], 0, 5)
        . ' · ' . $c['profesor'];
}

/* Columna `activo` (Fase 17): se agrega si falta (mismo patrón que
   pla_asegurar_columnas_mensual_() de la Fase 7). Cada endpoint que
   lee `alumnos` con activo=1 asegura la columna por su cuenta, para
   que el primer acceso después de subir no falle aunque no haya
   pasado antes por api/alumnos.php. */
function ini_asegurar_activo_($pdo) {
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

try {
    $pdo = db();
    ini_asegurar_activo_($pdo);

    /* Fase 17: los conteos son del roster ACTIVO (un alumno dado de
       baja ya no cuenta en el total ni en su nivel). */
    $alumnos_total = (int)$pdo->query('SELECT COUNT(*) FROM alumnos WHERE activo = 1')->fetchColumn();
    $asistencia_total = (int)$pdo->query('SELECT COUNT(*) FROM asistencia')->fetchColumn();

    $por_nivel = $pdo->query(
        'SELECT nivel, COUNT(*) AS n FROM alumnos WHERE activo = 1 GROUP BY nivel ORDER BY nivel'
    )->fetchAll();
    $alumnos_por_nivel = [];
    foreach ($por_nivel as $fila) $alumnos_por_nivel[$fila['nivel']] = (int)$fila['n'];

    /* Horarios ordenados por día (Lunes a Viernes) y hora de inicio,
       igual que apiObtenerHorarios en HorariosService.js (V 2.10). */
    $horarios = $pdo->query(
        "SELECT dia,
                TIME_FORMAT(hora_inicio, '%H:%i') AS inicio,
                TIME_FORMAT(hora_fin, '%H:%i') AS fin,
                profesor, nivel, grupo
         FROM horarios
         ORDER BY FIELD(dia, 'Lunes','Martes','Miércoles','Jueves','Viernes'), hora_inicio"
    )->fetchAll();
} catch (Exception $e) {
    responder_error('No se pudieron cargar los datos de inicio.', 500);
}

$ahora = time();
$hoy = $DIAS[(int)date('w', $ahora)];
$minutos = ((int)date('G', $ahora)) * 60 + (int)date('i', $ahora);

$de_hoy = array_values(array_filter($horarios, function ($h) use ($hoy) {
    return $h['dia'] === $hoy;
}));

$activa = null;
$proxima = null;
foreach ($de_hoy as $h) {
    $ini = minutos_de_hora($h['inicio']);
    $fin = minutos_de_hora($h['fin']);
    if ($ini === null || $fin === null) continue;
    if ($ini <= $minutos && $minutos < $fin) {
        if ($activa === null) $activa = $h;
    } elseif ($ini > $minutos && $proxima === null) {
        $proxima = $h;
    }
}

$proxima_dia = $hoy;
if ($activa === null && $proxima === null) {
    /* Hoy ya no hay más clases: primera clase del próximo día con
       clases (Lunes a Viernes, dando la vuelta a la semana). */
    $idx_hoy = array_search($hoy, $DIAS_CLASE, true);
    if ($idx_hoy === false) $idx_hoy = -1;
    for ($k = 1; $k <= 7; $k++) {
        $dia = $DIAS_CLASE[($idx_hoy + $k) % 5];
        $del_dia = array_values(array_filter($horarios, function ($h) use ($dia) {
            return $h['dia'] === $dia;
        }));
        if ($del_dia) { $proxima = $del_dia[0]; $proxima_dia = $dia; break; }
    }
}

/* Texto listo para mostrar en la tarjeta de Inicio (como relRenderInicio_). */
if ($activa !== null) {
    $restan = minutos_de_hora($activa['fin']) - $minutos;
    if ($restan <= 0) $texto_restante = 'Termina en menos de 1 min';
    elseif ($restan < 60) $texto_restante = 'Quedan ' . $restan . ' min';
    else {
        $h = (int)floor($restan / 60); $m = $restan % 60;
        $texto_restante = 'Queda ' . $h . ' h' . ($m ? ' ' . $m . ' min' : '');
    }
    $clase_texto = 'Clase activa: ' . texto_clase($activa) . ' · ' . $texto_restante;
} elseif ($proxima !== null) {
    $clase_texto = 'Sin clase en este momento. Próxima clase'
        . ($proxima_dia !== $hoy ? ' (' . $proxima_dia . ')' : '')
        . ': ' . texto_clase($proxima);
} else {
    $clase_texto = 'Sin horarios registrados. Agrégalos en la vista Horarios.';
}

/* Issue #2 Fase 3 — Pendientes de hoy: conteos reales para Inicio.
   Solo conteos y grupos (sin contenidos de mensajes ni datos
   personales). Cada conteo va en su try/catch: si una tabla aún no
   existe, ese pendiente llega null («Sin datos» en pantalla) y los
   demás siguen. Asistencia sin tomar = grupos de hoy cuya clase ya
   empezó (inicio <= ahora) y que aún no tienen ninguna fila de
   asistencia de hoy; las clases que aún no tocan no son pendiente. */
$pendientes = [
    'asistencia_grupos' => [],
    'tareas_por_calificar' => null,
    'mensajes_sin_leer' => null,
];
try {
    $stmtAsis = $pdo->prepare(
        'SELECT COUNT(*) FROM asistencia
         WHERE fecha = :f AND nivel = :n AND grado = :g'
    );
    $vistos = [];
    foreach ($de_hoy as $h) {
        $ini = minutos_de_hora($h['inicio']);
        if ($ini === null || $ini > $minutos) continue;
        $clave = $h['nivel'] . '|' . $h['grupo'];
        if (isset($vistos[$clave])) continue;
        $vistos[$clave] = true;
        $stmtAsis->execute([
            ':f' => date('Y-m-d', $ahora),
            ':n' => $h['nivel'],
            ':g' => $h['grupo'],
        ]);
        if ((int)$stmtAsis->fetchColumn() === 0) {
            $pendientes['asistencia_grupos'][] = [
                'nivel' => $h['nivel'],
                'grupo' => $h['grupo'],
                'inicio' => substr($h['inicio'], 0, 5),
                'fin' => substr($h['fin'], 0, 5),
            ];
        }
    }
} catch (Exception $e) {
    $pendientes['asistencia_grupos'] = null;
}
try {
    $pendientes['tareas_por_calificar'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM tareas_entregas WHERE estado = 'entregada'"
    )->fetchColumn();
} catch (Exception $e) { /* Sin tabla de tareas: null. */ }
try {
    $stmtYo = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = :u LIMIT 1');
    $stmtYo->execute([':u' => $sesion['usuario']]);
    $yoId = (int)($stmtYo->fetchColumn() ?: 0);
    if ($yoId > 0) {
        $stmtMsg = $pdo->prepare(
            'SELECT COUNT(*) FROM mensajes
             WHERE para_tipo = :t AND para_id = :id
             AND leido = 0 AND eliminado_por IS NULL'
        );
        $stmtMsg->execute([':t' => 'maestro', ':id' => $yoId]);
        $pendientes['mensajes_sin_leer'] = (int)$stmtMsg->fetchColumn();
    }
} catch (Exception $e) { /* Sin tabla de mensajes: null. */ }

$fecha = $DIAS[(int)date('w', $ahora)] . ', ' . (int)date('j', $ahora)
    . ' de ' . $MESES[(int)date('n', $ahora) - 1] . ' de ' . date('Y', $ahora);

responder_json([
    'ok' => true,
    'fecha' => $fecha,
    'hora' => date('H:i:s', $ahora),
    'alumnos_total' => $alumnos_total,
    'alumnos_por_nivel' => $alumnos_por_nivel,
    'asistencia_total' => $asistencia_total,
    'clase_activa' => $activa,
    'proxima_clase' => $proxima,
    'proxima_dia' => $proxima_dia,
    'clases_hoy' => $de_hoy,
    'clase_texto' => $clase_texto,
    'pendientes' => $pendientes,
]);

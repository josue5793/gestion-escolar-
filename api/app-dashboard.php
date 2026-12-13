<?php
/* =========================================================================
   api/app-dashboard.php — Gestión Escolar (Fase 57, dashboard nativo;
   Fase 59: alumno trae nombre_sesion/vista_previa para sembrar
   sessionStorage tras la huella en la app v1.10)
   de la app Android v1.8; diseño aprobado por Josué 12 dic 2026)

   Endpoint ADITIVO de solo lectura: un GET con la sesión PHP que ya
   vive en la WebView de la app devuelve los datos REALES del
   dashboard nativo, sin tocar ningún endpoint existente:
   - Docente: nombre/rol de la sesión, fecha, clase actual o
     siguiente (misma lógica que api/inicio.php: activa hoy
     inicio<=ahora<fin; si no, próxima de hoy; si no, primera del
     próximo día con clases Lunes–Viernes), alumnos activos,
     tareas por revisar (entregas estado='entregada', mismo conteo
     «por calificar» de api/tareas.php) y mensajes sin leer
     (para_tipo='maestro', leido=0, no eliminados; mismo WHERE que
     la campana de api/mensajes.php notificaciones).
   - Alumno: nombre, nivel/grado, clases de hoy de su grupo
     (horarios por dia+nivel+grupo, con el caso Bachillerato de
     api/cuentas-alumno.php alu_clase_de_hoy_), tareas pendientes
     (de su grupo, no archivadas, fecha_entrega futura y sin
     entrega vigente: sin fila o devuelta) y mensajes sin leer.
   - Sin sesión (ni docente ni alumno): 401 JSON; la app vuelve al
     login nativo. Vista previa «ver como alumno»: se responde como
     ese alumno (solo lectura, igual que el resto de su panel).
   - Cada conteo va en su propio try/catch: si una tabla aún no
     existe (p. ej. tareas sin estrenar) ese dato va null y la app
     muestra «—», nunca un número inventado ni un 500 que deje
     fuera. Solo GET; respuesta JSON sin caché; session_write_close
     vía sesion_actual()/sesion_alumno_efectiva_() (Fase 47c).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_error('Método no permitido.', 405);
}

$DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$DIAS_CLASE = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];
$MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
          'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

function dash_minutos_($hhmm) {
    $p = explode(':', (string)$hhmm);
    if (count($p) < 2) return null;
    return ((int)$p[0]) * 60 + (int)$p[1];
}

/* Conteo tolerante: null si la tabla/consulta falla (dato «—»). */
function dash_conteo_($pdo, $sql, $params = []) {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        return null;
    }
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

$ahora = time();
$hoy = $DIAS[(int)date('w', $ahora)];
$minutos = ((int)date('G', $ahora)) * 60 + (int)date('i', $ahora);
$fecha = $hoy . ', ' . (int)date('j', $ahora) . ' de '
    . $MESES[(int)date('n', $ahora) - 1] . ' de ' . date('Y', $ahora);

/* Vista previa manda (como men_sesion_): si el maestro está viendo
   como alumno, el dashboard es el de ese alumno, solo lectura. */
$alumno = sesion_alumno_efectiva_($pdo);
$docente = sesion_actual();

if ($alumno !== null && !empty($alumno['vista_previa'])) {
    $docente = null;
}

if ($docente !== null) {
    /* ---------- Docente ---------- */
    $clase = null;
    $claseTipo = null;   // 'actual' | 'siguiente'
    $claseDia = $hoy;
    try {
        $horarios = $pdo->query(
            "SELECT dia, TIME_FORMAT(hora_inicio, '%H:%i') AS inicio,
                    TIME_FORMAT(hora_fin, '%H:%i') AS fin,
                    profesor, nivel, grupo
             FROM horarios
             ORDER BY FIELD(dia, 'Lunes','Martes','Miércoles','Jueves','Viernes'), hora_inicio"
        )->fetchAll();
    } catch (Exception $e) {
        $horarios = [];
    }
    foreach ($horarios as $h) {
        if ($h['dia'] !== $hoy) continue;
        $ini = dash_minutos_($h['inicio']);
        $fin = dash_minutos_($h['fin']);
        if ($ini === null || $fin === null) continue;
        if ($ini <= $minutos && $minutos < $fin) {
            $clase = $h; $claseTipo = 'actual'; break;
        }
        if ($ini > $minutos && $clase === null) {
            $clase = $h; $claseTipo = 'siguiente';
        }
    }
    if ($clase === null) {
        $idx = array_search($hoy, $DIAS_CLASE, true);
        if ($idx === false) $idx = -1;
        for ($k = 1; $k <= 7 && $clase === null; $k++) {
            $dia = $DIAS_CLASE[($idx + $k) % 5];
            foreach ($horarios as $h) {
                if ($h['dia'] === $dia) {
                    $clase = $h; $claseTipo = 'siguiente'; $claseDia = $dia;
                    break;
                }
            }
        }
    }

    $maestroId = 0;
    try {
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = :u LIMIT 1');
        $stmt->execute([':u' => $docente['usuario']]);
        $fila = $stmt->fetch();
        if ($fila) $maestroId = (int)$fila['id'];
    } catch (Exception $e) { /* mensajes quedará null */ }

    responder_json([
        'ok' => true,
        'tipo' => 'docente',
        'nombre' => (string)$docente['nombre'],
        'usuario' => (string)$docente['usuario'],
        'rol' => (string)$docente['rol'],
        'fecha' => $fecha,
        'clase' => $clase === null ? null : [
            'cuando' => $claseTipo,
            'dia' => $claseDia,
            'nivel' => (string)$clase['nivel'],
            'grupo' => (string)$clase['grupo'],
            'inicio' => (string)$clase['inicio'],
            'fin' => (string)$clase['fin'],
            'profesor' => (string)$clase['profesor'],
        ],
        'alumnos' => dash_conteo_($pdo,
            'SELECT COUNT(*) FROM alumnos WHERE activo = 1'),
        'tareas_por_revisar' => dash_conteo_($pdo,
            "SELECT COUNT(*) FROM tareas_entregas WHERE estado = 'entregada'"),
        'mensajes_sin_leer' => $maestroId > 0 ? dash_conteo_($pdo,
            'SELECT COUNT(*) FROM mensajes WHERE para_tipo = :t '
            . 'AND para_id = :id AND leido = 0 AND eliminado_por IS NULL',
            [':t' => 'maestro', ':id' => $maestroId]) : null,
    ]);
}

if ($alumno !== null) {
    /* ---------- Alumno ---------- */
    $clasesHoy = [];
    try {
        $stmt = $pdo->prepare(
            "SELECT TIME_FORMAT(hora_inicio, '%H:%i') AS inicio,
                    TIME_FORMAT(hora_fin, '%H:%i') AS fin, grupo, profesor
             FROM horarios WHERE dia = :dia AND nivel = :nivel
             AND (grupo = :grado OR (:nivel2 = 'Bachillerato' AND grupo = 'Bachillerato'))
             ORDER BY hora_inicio"
        );
        $stmt->execute([
            ':dia' => $hoy, ':nivel' => $alumno['nivel'],
            ':nivel2' => $alumno['nivel'], ':grado' => $alumno['grado'],
        ]);
        foreach ($stmt->fetchAll() as $c) {
            $ini = dash_minutos_($c['inicio']);
            $fin = dash_minutos_($c['fin']);
            $clasesHoy[] = [
                'inicio' => (string)$c['inicio'],
                'fin' => (string)$c['fin'],
                'grupo' => (string)$c['grupo'],
                'profesor' => (string)$c['profesor'],
                'actual' => $ini !== null && $fin !== null
                    && $ini <= $minutos && $minutos < $fin,
            ];
        }
    } catch (Exception $e) {
        $clasesHoy = [];
    }

    $tareasPendientes = dash_conteo_($pdo,
        'SELECT COUNT(*) FROM tareas t '
        . 'LEFT JOIN tareas_entregas e ON e.tarea_id = t.id AND e.alumno_id = :alu '
        . 'WHERE t.nivel = :nivel AND t.grado = :grado AND t.archivada = 0 '
        . 'AND t.fecha_entrega > NOW() '
        . "AND (e.id IS NULL OR e.estado = 'devuelta')",
        [':alu' => (int)$alumno['alumno_id'],
         ':nivel' => $alumno['nivel'], ':grado' => $alumno['grado']]);

    responder_json([
        'ok' => true,
        'tipo' => 'alumno',
        'nombre' => (string)($alumno['nombre_mostrar'] ?? $alumno['nombre']),
        /* Fase 59: nombre exacto de la sesión («Apellidos Nombre»,
           como gescolar_sesion_alumno del login web) y vista previa,
           para que la app siembre sessionStorage tras la huella. */
        'nombre_sesion' => (string)$alumno['nombre'],
        'vista_previa' => !empty($alumno['vista_previa']),
        'nivel' => (string)$alumno['nivel'],
        'grado' => (string)$alumno['grado'],
        'fecha' => $fecha,
        'clases_hoy' => $clasesHoy,
        'tareas_pendientes' => $tareasPendientes,
        'mensajes_sin_leer' => dash_conteo_($pdo,
            'SELECT COUNT(*) FROM mensajes WHERE para_tipo = :t '
            . 'AND para_id = :id AND leido = 0 AND eliminado_por IS NULL',
            [':t' => 'alumno', ':id' => (int)$alumno['alumno_id']]),
    ]);
}

responder_error('Sesión inválida o expirada. Inicia sesión de nuevo.', 401);

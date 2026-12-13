<?php
/* =========================================================================
   api/app-tareas.php — Gestión Escolar (Fase 59, Tareas nativa de la
   app Android v1.10; diseño aprobado por Josué 13 dic 2026)

   Endpoint ADITIVO de solo lectura para la pantalla nativa de Tareas.
   No toca ningún endpoint existente ni la versión del sitio. La
   revisión, la creación y la entrega siguen en api/tareas.php (la
   app abre la vista web de Tareas para eso, sin fingir).

   GET con la sesión PHP que ya vive en la WebView de la app:
   - Docente: grupos reales con alumnos activos (para el filtro) y
     tareas no archivadas con entregadas vigentes (entregada o
     calificada; la devuelta no cuenta, igual que Fase 42),
     por_revisar (estado entregada), total de alumnos activos del
     grupo y vencida (fecha_entrega < ahora del servidor). La app
     arma las pestañas Por revisar / Activas / Vencidas y el filtro.
   - Alumno (incluye vista previa, solo lectura): tareas de su grupo
     no archivadas con mi_estado (pendiente / entregada / calificada
     / devuelta / cerrada, misma regla que mis_tareas) y
     mi_calificacion si ya la tiene.
   - Sin sesión: 401 JSON (la app vuelve al login nativo).
   - Solo GET; JSON sin caché; session_write_close vía sesion_actual()
     / sesion_alumno_efectiva_() (Fase 47c). Consultas preparadas.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_error('Método no permitido.', 405);
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Vista previa manda (como app-dashboard): se responde como ese
   alumno, solo lectura. */
$alumno = sesion_alumno_efectiva_($pdo);
$docente = sesion_actual();
if ($alumno !== null && !empty($alumno['vista_previa'])) {
    $docente = null;
}

if ($docente !== null) {
    /* ---------- Docente ---------- */
    try {
        $grupos = [];
        $filas = $pdo->query(
            'SELECT nivel, grado, COUNT(*) AS total FROM alumnos
             WHERE activo = 1 GROUP BY nivel, grado ORDER BY nivel, grado'
        )->fetchAll();
        foreach ($filas as $r) {
            $grupos[] = [
                'nivel' => (string)$r['nivel'],
                'grado' => (string)$r['grado'],
                'total' => (int)$r['total'],
            ];
        }

        $stmt = $pdo->query(
            'SELECT t.id, t.titulo, t.nivel, t.grado, t.fecha_entrega,
                    t.periodo, t.puntos,
                    (t.fecha_entrega < NOW()) AS vencida,
                    (SELECT COUNT(*) FROM alumnos a
                      WHERE a.nivel = t.nivel AND a.grado = t.grado
                        AND a.activo = 1) AS total_alumnos,
                    (SELECT COUNT(*) FROM tareas_entregas e
                      WHERE e.tarea_id = t.id
                        AND e.estado IN (\'entregada\', \'calificada\'))
                        AS entregadas,
                    (SELECT COUNT(*) FROM tareas_entregas e
                      WHERE e.tarea_id = t.id
                        AND e.estado = \'entregada\') AS por_revisar
             FROM tareas t
             WHERE t.archivada = 0
             ORDER BY t.fecha_entrega ASC, t.id DESC
             LIMIT 300'
        );
        $tareas = [];
        foreach ($stmt->fetchAll() as $r) {
            $tareas[] = [
                'id' => (int)$r['id'],
                'titulo' => (string)$r['titulo'],
                'nivel' => (string)$r['nivel'],
                'grado' => (string)$r['grado'],
                'fecha_entrega' => (string)$r['fecha_entrega'],
                'periodo' => (string)$r['periodo'],
                'puntos' => (int)$r['puntos'],
                'vencida' => (int)$r['vencida'] === 1,
                'total_alumnos' => (int)$r['total_alumnos'],
                'entregadas' => (int)$r['entregadas'],
                'por_revisar' => (int)$r['por_revisar'],
            ];
        }
    } catch (Exception $e) {
        responder_error('No se pudieron cargar las tareas.', 500);
    }
    responder_json([
        'ok' => true,
        'tipo' => 'docente',
        'grupos' => $grupos,
        'tareas' => $tareas,
    ]);
}

if ($alumno !== null) {
    /* ---------- Alumno ---------- */
    try {
        $stmt = $pdo->prepare(
            'SELECT t.id, t.titulo, t.nivel, t.grado, t.fecha_entrega,
                    t.periodo, t.puntos,
                    (t.fecha_entrega < NOW()) AS vencida,
                    e.estado AS mi_estado, e.calificacion AS mi_calificacion
             FROM tareas t
             LEFT JOIN tareas_entregas e
               ON e.tarea_id = t.id AND e.alumno_id = :alu
             WHERE t.nivel = :nivel AND t.grado = :grado
               AND t.archivada = 0
             ORDER BY t.fecha_entrega ASC, t.id DESC
             LIMIT 300'
        );
        $stmt->execute([
            ':alu' => (int)$alumno['alumno_id'],
            ':nivel' => $alumno['nivel'],
            ':grado' => $alumno['grado'],
        ]);
        $tareas = [];
        foreach ($stmt->fetchAll() as $r) {
            $vencida = (int)$r['vencida'] === 1;
            $estado = $r['mi_estado'] === null
                ? ($vencida ? 'cerrada' : 'pendiente')
                : (string)$r['mi_estado'];
            $tareas[] = [
                'id' => (int)$r['id'],
                'titulo' => (string)$r['titulo'],
                'nivel' => (string)$r['nivel'],
                'grado' => (string)$r['grado'],
                'fecha_entrega' => (string)$r['fecha_entrega'],
                'periodo' => (string)$r['periodo'],
                'puntos' => (int)$r['puntos'],
                'vencida' => $vencida,
                'mi_estado' => $estado,
                'mi_calificacion' => $r['mi_calificacion'] === null
                    ? null : (float)$r['mi_calificacion'],
            ];
        }
    } catch (Exception $e) {
        responder_error('No se pudieron cargar tus tareas.', 500);
    }
    responder_json([
        'ok' => true,
        'tipo' => 'alumno',
        'grupos' => [],
        'tareas' => $tareas,
    ]);
}

responder_error('Sesión inválida o expirada. Inicia sesión de nuevo.', 401);

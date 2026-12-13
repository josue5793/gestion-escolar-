<?php
/* =========================================================================
   api/app-asistencia.php — Gestión Escolar (Fase 58, asistencia y
   configuración nativas de la app Android v1.9; diseños aprobados
   por Josué 12 dic 2026)

   Endpoint ADITIVO de solo lectura para la pantalla nativa de
   Asistencia. No toca ningún endpoint existente ni la versión del
   sitio. El GUARDADO sigue siendo api/asistencia.php?accion=guardar
   (upsert + capturado_en + conflicto «más reciente gana», Fase 54):
   aquí no se escribe nada.

   GET con sesión DOCENTE (la que vive en la WebView de la app):
   - Sin parámetros: grupos reales con alumnos activos
     (nivel + grado + total), periodos y periodo sugerido
     («Segundo Trimestre» si existe, como la vista web; si no, el
     primero de la lista; sin periodos, null).
   - Con nivel, grado, fecha y periodo: alumnos activos del grupo
     (id, nombre, apellidos, ordenados por apellidos) y la toma ya
     existente para esa fecha/periodo (clave nombre|apellidos con
     estado, nota y origen), para precargar igual que la web.
   - Sin sesión docente: 401 JSON (la app vuelve al login nativo).
     La vista previa «ver como alumno» no da acceso: es solo
     lectura del panel alumno y la asistencia la toma el docente.
   - Solo GET; JSON sin caché; session_write_close vía
     sesion_actual() (Fase 47c). Consultas preparadas.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_error('Método no permitido.', 405);
}

$docente = sesion_actual();
if ($docente === null) {
    responder_error('Sesión inválida o expirada. Inicia sesión de nuevo.', 401);
}

function appasis_fecha_valida_($f) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f)) return false;
    $p = explode('-', (string)$f);
    return checkdate((int)$p[1], (int)$p[2], (int)$p[0]);
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

$nivel = trim((string)($_GET['nivel'] ?? ''));
$grado = trim((string)($_GET['grado'] ?? ''));
$fecha = trim((string)($_GET['fecha'] ?? ''));
$periodo = trim((string)($_GET['periodo'] ?? ''));

try {
    /* Grupos reales: solo combinaciones nivel+grado con alumnos
       activos, con su total. */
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

    $periodos = $pdo->query('SELECT nombre FROM periodos ORDER BY id')
        ->fetchAll(PDO::FETCH_COLUMN);
    $periodos = array_map('strval', $periodos);
    $sugerido = null;
    if (in_array('Segundo Trimestre', $periodos, true)) {
        $sugerido = 'Segundo Trimestre';
    } elseif (count($periodos)) {
        $sugerido = $periodos[0];
    }

    $respuesta = [
        'ok' => true,
        'grupos' => $grupos,
        'periodos' => $periodos,
        'periodo_sugerido' => $sugerido,
        'fecha_hoy' => date('Y-m-d'),
    ];

    /* Lista del grupo + toma existente, solo si vienen los cuatro
       datos (igual que la vista web: sin ellos no hay lista). */
    if ($nivel !== '' && $grado !== '' && $fecha !== '' && $periodo !== '') {
        if (!appasis_fecha_valida_($fecha)) {
            responder_error('Elige una fecha válida (aaaa-mm-dd).', 400);
        }
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos FROM alumnos
             WHERE nivel = :nivel AND grado = :grado AND activo = 1
             ORDER BY apellidos, nombre'
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        $alumnos = [];
        foreach ($stmt->fetchAll() as $r) {
            $alumnos[] = [
                'id' => (int)$r['id'],
                'nombre' => (string)$r['nombre'],
                'apellidos' => (string)$r['apellidos'],
            ];
        }

        $existente = [];
        $stmtE = $pdo->prepare(
            'SELECT nombre, apellidos, estado, nota, origen FROM asistencia
             WHERE fecha = :fecha AND periodo = :periodo
             AND nivel = :nivel AND grado = :grado'
        );
        $stmtE->execute([
            ':fecha' => $fecha, ':periodo' => $periodo,
            ':nivel' => $nivel, ':grado' => $grado,
        ]);
        foreach ($stmtE->fetchAll() as $r) {
            $existente[$r['nombre'] . '|' . $r['apellidos']] = [
                'estado' => (string)$r['estado'],
                'nota' => (string)($r['nota'] ?? ''),
                'origen' => (string)($r['origen'] ?? 'Manual'),
            ];
        }

        $respuesta['nivel'] = $nivel;
        $respuesta['grado'] = $grado;
        $respuesta['fecha'] = $fecha;
        $respuesta['periodo'] = $periodo;
        $respuesta['alumnos'] = $alumnos;
        $respuesta['existente'] = $existente;
        $respuesta['existe'] = count($existente) > 0;
        $respuesta['cantidad_existente'] = count($existente);
    }
} catch (Exception $e) {
    responder_error('No se pudo leer la asistencia.', 500);
}

responder_json($respuesta);

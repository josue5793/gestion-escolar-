<?php
/* =========================================================================
   api/reporte-alumno.php — Gestión Escolar V 3.0 (Fase 3, Reporte por alumno)
   Reporte individual por alumno: calificaciones, asistencia y
   observaciones de un periodo.

   Equivalente en PHP a apiObtenerReporteAlumno (ReporteAlumnoService.js,
   V 2.11) y al promedio ponderado de GradesService.js (V 2.17–V 2.18.2):
   - Promedio por rasgo (1 decimal) y final ponderado con el esquema del
     nivel (esquemas_calificacion). Solo cuentan los rasgos con datos;
     si un rasgo con datos no está en el esquema, se promedia a partes
     iguales con el ponderado. Sin calificaciones, final = null.
   - Asistencia del periodo: conteos por estado, % de asistencia y la
     lista por fecha con estado y nota.
   - Observaciones del periodo (puede ser lista vacía).

   PRIORIDAD (pedido de Josué, 7 dic 2026): la ASISTENCIA debe funcionar
   siempre, aunque el alumno no tenga calificaciones ni observaciones.
   La sección de asistencia se devuelve y se muestra en todos los casos.

   SOLO LECTURA: este endpoint NUNCA inserta, actualiza ni borra nada.
   Acciones (?accion=...), todas con sesión (exigir_login):
   - alumnos (GET): alumnos de un Nivel/Grado + niveles, grados y
     periodos para los filtros.
   - reporte (GET): ?nivel=&grado=&periodo=&nombre=&apellidos=
     Devuelve el reporte completo del alumno.
   - grupo (GET): ?nivel=&grado=&periodo=
     Devuelve el reporte del grupo (finales ponderados).
   - asistencia_diaria (GET, Fase 20): ?fecha=&nivel=&grado=
     Devuelve el reporte diario de asistencia de un grupo: todos los
     registros del día con estado y nota, métricas resumen y todos los
     comentarios del día (notas no vacías).
   Solo con consultas preparadas (sin concatenar valores en el SQL).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Columna `activo` (Fase 17): se agrega si falta (mismo patrón que
   pla_asegurar_columnas_mensual_() de la Fase 7). Cada endpoint que
   lee `alumnos` con activo=1 asegura la columna por su cuenta, para
   que el primer acceso después de subir no falle aunque no haya
   pasado antes por api/alumnos.php. */
function rep_asegurar_activo_($pdo) {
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
rep_asegurar_activo_($pdo);

/* Redondeo a 1 decimal, igual que califRedondear1_ en GradesService.js. */
function rep_redondear1_($n) {
    return round((float)$n * 10) / 10;
}

/* Normalización de nombres para empatar alumnos: recortar espacios y
   pasar a minúsculas (UTF-8). Igual que califNormalizar_(). */
function rep_normalizar_($s) {
    $s = trim((string)($s ?? ''));
    if (function_exists('mb_strtolower')) return mb_strtolower($s, 'UTF-8');
    return strtolower($s);
}

/* Final ponderado, igual que califPromedioPonderado_ (V 2.18.2):
   $entradas: [{rasgo, calificacion}], $esquema: [{nombre, valor}].
   Devuelve ['porRasgo' => [rasgo => promedio], 'final' => float|null]. */
function rep_final_ponderado_($entradas, $esquema) {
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
        $porRasgo[$rasgo] = rep_redondear1_($suma / $conteos[$rasgo]);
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
        $final = rep_redondear1_($sumaPonderada / $sumaPesos);
        if (count($extra)) {
            $sumaExtra = 0;
            foreach ($extra as $rasgo) $sumaExtra += $porRasgo[$rasgo];
            $final = rep_redondear1_(($final + ($sumaExtra / count($extra))) / 2);
        }
    } elseif (count($extra)) {
        $s = 0;
        foreach ($extra as $rasgo) $s += $porRasgo[$rasgo];
        $final = rep_redondear1_($s / count($extra));
    }
    return ['porRasgo' => $porRasgo, 'final' => $final];
}

/* ==================== alumnos (GET) ==================== */
if ($accion === 'alumnos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));

    try {
        $alumnos = [];
        if ($nivel !== '' && $grado !== '') {
            $stmt = $pdo->prepare(
                'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
                 WHERE nivel = :nivel AND grado = :grado AND activo = 1
                 ORDER BY apellidos, nombre'
            );
            $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
            $alumnos = $stmt->fetchAll();
        }
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        /* Grados solo del nivel elegido (si hay nivel); sin nivel, todos.
           Antes devolvía todos los grados mezclados y una combinación
           inválida (ej. Secundaria + 4°) daba lista vacía. */
        if ($nivel !== '') {
            $stmtG = $pdo->prepare('SELECT DISTINCT grado FROM alumnos WHERE nivel = :nivel ORDER BY grado');
            $stmtG->execute([':nivel' => $nivel]);
            $grados = $stmtG->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $grados = $pdo->query('SELECT DISTINCT grado FROM alumnos ORDER BY grado')
                ->fetchAll(PDO::FETCH_COLUMN);
        }
        $periodos = $pdo->query('SELECT nombre FROM periodos ORDER BY id')
            ->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        responder_error('No se pudo leer la lista de alumnos.', 500);
    }

    responder_json([
        'ok' => true,
        'total' => count($alumnos),
        'alumnos' => $alumnos,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados, 'periodos' => $periodos],
    ]);
}

/* ==================== reporte (GET) ==================== */
if ($accion === 'reporte' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    $nombre = trim((string)($_GET['nombre'] ?? ''));
    $apellidos = trim((string)($_GET['apellidos'] ?? ''));

    if ($nivel === '' || $grado === '' || $periodo === '' || $nombre === '' || $apellidos === '') {
        responder_error('Elige el nivel, el grado, el periodo y el alumno.', 400);
    }

    try {
        /* El alumno debe existir en el roster (la comparación es
           insensible a mayúsculas por la collation utf8mb4_unicode_ci).
           Fase 17: SIN filtro de activo a propósito — el reporte de
           un alumno dado de baja debe seguir abriendo con su
           historia (calificaciones, asistencia y observaciones). La
           lista de alumnos del selector SÍ filtra activo=1 (acción
           `alumnos`); aquí solo se comprueba que existe en el roster. */
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos, nivel, grado FROM alumnos
             WHERE nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos LIMIT 1'
        );
        $stmt->execute([
            ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ]);
        $alumno = $stmt->fetch();
        if (!$alumno) {
            responder_error('Ese alumno no está en el roster de ese grupo.', 404);
        }

        /* ---- (a) Calificaciones del periodo ---- */
        $stmt = $pdo->prepare(
            'SELECT rasgo, concepto, calificacion, observacion, origen, fecha
             FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos
             ORDER BY rasgo, concepto'
        );
        $stmt->execute([
            ':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ]);
        $califs = $stmt->fetchAll();
        foreach ($califs as &$c) {
            $c['calificacion'] = (float)$c['calificacion'];
            $c['observacion'] = $c['observacion'] ?? '';
        }
        unset($c);

        /* Esquema del nivel (rasgos y pesos) para el final ponderado. */
        $stmt = $pdo->prepare(
            'SELECT rasgo AS nombre, valor FROM esquemas_calificacion WHERE nivel = :nivel'
        );
        $stmt->execute([':nivel' => $nivel]);
        $esquema = $stmt->fetchAll();
        $prom = rep_final_ponderado_($califs, $esquema);
        $porRasgo = [];
        foreach ($prom['porRasgo'] as $rasgo => $promedio) {
            $peso = null;
            foreach ($esquema as $es) {
                if ((string)$es['nombre'] === $rasgo) { $peso = (int)$es['valor']; break; }
            }
            $porRasgo[] = ['rasgo' => $rasgo, 'promedio' => $promedio, 'peso' => $peso];
        }

        /* ---- (b) Asistencia del periodo (siempre se devuelve) ---- */
        $stmt = $pdo->prepare(
            'SELECT fecha, estado, nota FROM asistencia
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos
             ORDER BY fecha'
        );
        $stmt->execute([
            ':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ]);
        $asisFilas = $stmt->fetchAll();
        $asis = ['total' => 0, 'presentes' => 0, 'justificados' => 0,
                 'ausentes' => 0, 'retardos' => 0, 'porcentajeAsistencia' => 0];
        $detalleAsis = [];
        foreach ($asisFilas as $f) {
            $asis['total']++;
            if ($f['estado'] === 'Presente') $asis['presentes']++;
            elseif ($f['estado'] === 'Justificado') $asis['justificados']++;
            elseif ($f['estado'] === 'Ausente') $asis['ausentes']++;
            elseif ($f['estado'] === 'Retardo') $asis['retardos']++;
            $detalleAsis[] = [
                'fecha' => $f['fecha'], 'estado' => $f['estado'],
                'nota' => $f['nota'] ?? '',
            ];
        }
        if ($asis['total'] > 0) {
            $asis['porcentajeAsistencia'] = rep_redondear1_(
                $asis['presentes'] / $asis['total'] * 100
            );
        }

        /* ---- (c) Observaciones del periodo ---- */
        $stmt = $pdo->prepare(
            'SELECT fecha, tipo, observacion FROM observaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos
             ORDER BY fecha'
        );
        $stmt->execute([
            ':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ]);
        $obs = $stmt->fetchAll();
    } catch (Exception $e) {
        responder_error('No se pudo generar el reporte del alumno.', 500);
    }

    responder_json([
        'ok' => true,
        'alumno' => [
            'nombre' => $alumno['nombre'], 'apellidos' => $alumno['apellidos'],
            'nivel' => $alumno['nivel'], 'grado' => $alumno['grado'],
            'periodo' => $periodo,
        ],
        'calificaciones' => [
            'registros' => $califs,
            'total' => count($califs),
            'porRasgo' => $porRasgo,
            'final' => $prom['final'],
            'esquema' => $esquema,
            'tieneCalificaciones' => count($califs) > 0,
        ],
        'asistencia' => array_merge($asis, [
            'detalle' => $detalleAsis,
            'tieneAsistencia' => $asis['total'] > 0,
        ]),
        'observaciones' => [
            'registros' => $obs,
            'total' => count($obs),
            'tieneObservaciones' => count($obs) > 0,
        ],
    ]);
}

/* ==================== grupo (GET) ==================== */
/* Reporte por grupo (apiObtenerReporteGrupoCalificaciones, V 2.2):
   lista de alumnos del grupo con su final ponderado (o null si no
   tiene calificaciones), promedio del grupo, cuántos tienen
   calificaciones, cuántos reprobados (final < 6) y cuántos sin
   calificaciones. Reutiliza rep_final_ponderado_ (no se duplica).
   Solo lectura: nunca inserta, actualiza ni borra nada. */
if ($accion === 'grupo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    if ($nivel === '' || $grado === '' || $periodo === '') {
        responder_error('Elige el nivel, el grado y el periodo.', 400);
    }
    try {
        /* Roster del grupo, ordenado por apellidos y nombre. */
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos FROM alumnos
             WHERE nivel = :nivel AND grado = :grado
             ORDER BY apellidos, nombre'
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        $alumnos = $stmt->fetchAll();
        /* Todas las calificaciones del grupo en el periodo. */
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos, rasgo, calificacion
             FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado'
        );
        $stmt->execute([':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado]);
        $porAlumno = [];
        foreach ($stmt->fetchAll() as $r) {
            $clave = rep_normalizar_($r['nombre'] . '|' . $r['apellidos']);
            $porAlumno[$clave][] = ['rasgo' => $r['rasgo'], 'calificacion' => (float)$r['calificacion']];
        }
        /* Esquema del nivel para el final ponderado. */
        $stmt = $pdo->prepare(
            'SELECT rasgo AS nombre, valor FROM esquemas_calificacion WHERE nivel = :nivel'
        );
        $stmt->execute([':nivel' => $nivel]);
        $esquema = $stmt->fetchAll();
        $lista = [];
        $sumaFinales = 0;
        $conFinal = 0;
        $reprobados = 0;
        foreach ($alumnos as $a) {
            $clave = rep_normalizar_($a['nombre'] . '|' . $a['apellidos']);
            $entradas = $porAlumno[$clave] ?? [];
            $prom = rep_final_ponderado_($entradas, $esquema);
            if ($prom['final'] !== null) {
                $sumaFinales += $prom['final'];
                $conFinal++;
                if ($prom['final'] < 6) $reprobados++;
            }
            $lista[] = [
                'nombre' => $a['nombre'], 'apellidos' => $a['apellidos'],
                'porRasgo' => $prom['porRasgo'], 'final' => $prom['final'],
                'totalCalificaciones' => count($entradas),
            ];
        }
        $promedioGrupo = $conFinal ? rep_redondear1_($sumaFinales / $conFinal) : null;
    } catch (Exception $e) {
        responder_error('No se pudo generar el reporte del grupo.', 500);
    }
    responder_json([
        'ok' => true,
        'nivel' => $nivel, 'grado' => $grado, 'periodo' => $periodo,
        'esquema' => $esquema,
        'alumnos' => $lista,
        'resumen' => [
            'alumnos' => count($alumnos),
            'conCalificaciones' => $conFinal,
            'sinCalificaciones' => count($alumnos) - $conFinal,
            'promedioGrupo' => $promedioGrupo,
            'reprobados' => $reprobados,
        ],
    ]);
}

/* ==================== asistencia_diaria (GET) ==================== */
/* Reporte diario de asistencia por grupo (Fase 20, pedido de Josué
   9 dic 2026): todos los registros de un día (fecha+nivel+grado) con
   estado y nota, métricas resumen y la lista de TODOS los comentarios
   del día (notas no vacías). Difiere del «diario» de
   api/asistencia.php, que agrupa todos los grupos de la fecha y solo
   lista las excepciones (todo lo que no es Presente). Solo lectura:
   nunca inserta, actualiza ni borra nada. */
function rep_fecha_valida_($f) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f)) return false;
    $p = explode('-', (string)$f);
    return checkdate((int)$p[1], (int)$p[2], (int)$p[0]);
}

if ($accion === 'asistencia_diaria' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $fecha = trim((string)($_GET['fecha'] ?? ''));
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    if (!rep_fecha_valida_($fecha)) {
        responder_error('Elige una fecha válida (aaaa-mm-dd).', 400);
    }
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado.', 400);
    }
    try {
        /* El grupo debe existir en el roster (alumnos activos). */
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM alumnos
             WHERE nivel = :nivel AND grado = :grado AND activo = 1'
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        if ((int)$stmt->fetchColumn() === 0) {
            responder_error('Ese grupo no existe en el roster.', 404);
        }
        /* Registros de la toma de ese día (ordenados por apellidos).
           Fase 21: también se lee `origen` (Manual / Auto-registro)
           para marcar en el reporte los auto-registros del alumno. */
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos, estado, nota, periodo, origen FROM asistencia
             WHERE fecha = :fecha AND nivel = :nivel AND grado = :grado
             ORDER BY apellidos, nombre'
        );
        $stmt->execute([':fecha' => $fecha, ':nivel' => $nivel, ':grado' => $grado]);
        $filas = $stmt->fetchAll();
        $resumen = ['total' => 0, 'presentes' => 0, 'justificados' => 0,
                    'ausentes' => 0, 'retardos' => 0, 'porcentajeAsistencia' => 0];
        $registros = [];
        $comentarios = [];
        $periodo = '';
        foreach ($filas as $f) {
            $resumen['total']++;
            if ($f['estado'] === 'Presente') $resumen['presentes']++;
            elseif ($f['estado'] === 'Justificado') $resumen['justificados']++;
            elseif ($f['estado'] === 'Ausente') $resumen['ausentes']++;
            elseif ($f['estado'] === 'Retardo') $resumen['retardos']++;
            $nota = $f['nota'] ?? '';
            $registros[] = [
                'nombre' => $f['nombre'], 'apellidos' => $f['apellidos'],
                'estado' => $f['estado'], 'nota' => $nota,
                'origen' => $f['origen'] ?? 'Manual',
            ];
            if (trim($nota) !== '') {
                $comentarios[] = [
                    'nombre' => $f['nombre'], 'apellidos' => $f['apellidos'],
                    'estado' => $f['estado'], 'nota' => $nota,
                ];
            }
            if ($periodo === '' && ($f['periodo'] ?? '') !== '') $periodo = $f['periodo'];
        }
        if ($resumen['total'] > 0) {
            $resumen['porcentajeAsistencia'] = rep_redondear1_(
                $resumen['presentes'] / $resumen['total'] * 100
            );
        }
    } catch (Exception $e) {
        responder_error('No se pudo generar el reporte diario de asistencia.', 500);
    }
    responder_json([
        'ok' => true,
        'fecha' => $fecha, 'nivel' => $nivel, 'grado' => $grado,
        'periodo' => $periodo,
        'tieneToma' => $resumen['total'] > 0,
        'resumen' => $resumen,
        'registros' => $registros,
        'comentarios' => $comentarios,
    ]);
}

responder_error('Acción no válida.', 400);

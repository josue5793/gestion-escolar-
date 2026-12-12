<?php
/* =========================================================================
   api/asistencia.php — Gestión Escolar V 3.0 (Fase 2)
   Asistencia: tomar, ausentismo por grupo y reporte diario.

   Equivalente en PHP a AttendanceService.js (V 2.7, V 2.14, V 2.19):
   los estados son Presente / Justificado / Ausente / Retardo, con nota
   opcional. Los datos viven en la tabla `asistencia` (303 filas de la
   Fase 0) y en `alumnos` (el roster, 238).

   CONSERVACIÓN DE DATOS (pedido de Josué, 7 dic 2026): este endpoint
   NUNCA borra filas. Guardar una toma inserta filas nuevas y, si ese
   alumno ya tiene registro ese día en ese periodo/grupo, ACTUALIZA solo
   esa fila (upsert por Fecha+Periodo+Nivel+Grado+Nombre+Apellidos).
   Todo lo demás queda intacto.

   Acciones (?accion=...), todas con sesión (exigir_login):
   - alumnos  (GET): alumnos de un Nivel/Grado + la toma ya existente
     para fecha/periodo (para precargar el formulario). También devuelve
     los periodos y los valores distintos de nivel/grado.
   - guardar  (POST): {fecha, periodo, nivel, grado,
     alumnos: [{nombre, apellidos, estado, nota}]}. Upsert por alumno.
   - ausentismo (GET): ranking por grupo (?periodo, ?nivel).
     % ausentismo = ausentes / registros * 100 (1 decimal), igual que
     apiObtenerAusentismoPorGrupo (V 2.19).
   - diario   (GET): reporte de un día (?fecha, ?nivel).
   - periodos (GET): lista de periodos de la tabla `periodos`.
   Solo con consultas preparadas (sin concatenar valores en el SQL).

   Fase 54 (asistencia offline, 12 dic 2026): guardar acepta además
   `capturado_en` (hora en que se capturó en el equipo, ISO). Columna
   aditiva `asistencia.capturado_en`. Si el servidor ya tiene una toma
   de ese grupo/fecha/periodo capturada DESPUÉS, no se pisa: responde
   ok con conflicto=true y la hora ganadora, para que la pantalla lo
   avise sin perder datos en silencio. Sin capturado_en (guardado en
   línea de siempre) se usa la hora del servidor. El endpoint ya
   libera el lock de sesión en auth.php (exigir_login, Fase 47c).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

$ESTADOS = ['Presente', 'Justificado', 'Ausente', 'Retardo'];
$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

function asis_fecha_valida($f) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f)) return false;
    $p = explode('-', (string)$f);
    return checkdate((int)$p[1], (int)$p[2], (int)$p[0]);
}

function asis_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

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
function asis_asegurar_activo_($pdo) {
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
asis_asegurar_activo_($pdo);

/* Columna `origen` (Fase 21): 'Manual' (pase de lista del maestro) o
   'Auto-registro' (el alumno con su botón). Se agrega si falta, con
   el mismo patrón que la columna `activo`. */
function asis_asegurar_origen_($pdo) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM asistencia LIKE "origen"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec("ALTER TABLE asistencia ADD COLUMN origen VARCHAR(20) NOT NULL DEFAULT 'Manual' AFTER nota");
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue; las consultas con `origen`
           fallarán con error visible. */
    }
}
asis_asegurar_origen_($pdo);

/* Columna `capturado_en` (Fase 54): hora de captura en el equipo para
   resolver conflictos offline (gana la captura más reciente). Aditiva,
   mismo patrón que `origen`. NULL = tomas anteriores a la Fase 54. */
function asis_asegurar_capturado_($pdo) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM asistencia LIKE "capturado_en"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE asistencia ADD COLUMN capturado_en DATETIME NULL AFTER origen');
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue; el guardado con
           capturado_en fallará con error visible. */
    }
}
asis_asegurar_capturado_($pdo);

/* ==================== alumnos (GET) ==================== */
if ($accion === 'alumnos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $fecha = trim((string)($_GET['fecha'] ?? ''));
    $periodo = trim((string)($_GET['periodo'] ?? ''));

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

        /* Toma ya existente para esa fecha/periodo/grupo (para precargar).
           Clave: nombre|apellidos (la comparación es insensible a
           mayúsculas por la collation utf8mb4_unicode_ci). */
        $existente = [];
        $existe = false;
        $cantidad = 0;
        if ($nivel !== '' && $grado !== '' && $fecha !== '' && $periodo !== '') {
            $stmt = $pdo->prepare(
                'SELECT nombre, apellidos, estado, nota, origen FROM asistencia
                 WHERE fecha = :fecha AND periodo = :periodo
                 AND nivel = :nivel AND grado = :grado'
            );
            $stmt->execute([
                ':fecha' => $fecha, ':periodo' => $periodo,
                ':nivel' => $nivel, ':grado' => $grado,
            ]);
            foreach ($stmt->fetchAll() as $r) {
                $existente[$r['nombre'] . '|' . $r['apellidos']] = [
                    'estado' => $r['estado'], 'nota' => $r['nota'] ?? '',
                    'origen' => $r['origen'] ?? 'Manual',
                ];
            }
            $cantidad = count($existente);
            $existe = $cantidad > 0;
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
        'existente' => $existente,
        'existe' => $existe,
        'cantidad_existente' => $cantidad,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados, 'periodos' => $periodos],
    ]);
}

/* ==================== periodos (GET) ==================== */
if ($accion === 'periodos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $periodos = $pdo->query('SELECT nombre FROM periodos ORDER BY id')
            ->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        responder_error('No se pudieron leer los periodos.', 500);
    }
    responder_json(['ok' => true, 'periodos' => $periodos]);
}

/* ==================== guardar (POST) ==================== */
if ($accion === 'guardar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = asis_leer_json();
    $fecha = trim((string)($datos['fecha'] ?? ''));
    $periodo = trim((string)($datos['periodo'] ?? ''));
    $nivel = trim((string)($datos['nivel'] ?? ''));
    $grado = trim((string)($datos['grado'] ?? ''));
    $lista = $datos['alumnos'] ?? [];
    /* Fase 54: hora de captura en el equipo (offline). Sin ella, la
       del servidor. Se normaliza a 'Y-m-d H:i:s' para comparar. */
    $capturadoEn = trim((string)($datos['capturado_en'] ?? ''));
    $capturadoTs = $capturadoEn !== '' ? strtotime($capturadoEn) : false;
    if ($capturadoEn !== '' && $capturadoTs === false) {
        responder_error('La hora de captura no es válida.', 400);
    }
    $capturadoSql = date('Y-m-d H:i:s', $capturadoTs !== false ? $capturadoTs : time());

    if (!asis_fecha_valida($fecha)) responder_error('Elige una fecha válida (aaaa-mm-dd).', 400);
    if ($periodo === '' || $nivel === '' || $grado === '') {
        responder_error('Faltan el periodo, el nivel o el grado.', 400);
    }
    if (!is_array($lista) || !count($lista)) {
        responder_error('No hay alumnos en la lista.', 400);
    }

    /* Validar todo antes de tocar la base (como apiGuardarAsistencia):
       si un estado falta o es inválido, no se escribe nada.
       Fase 40: si falta el nombre o los apellidos, el error dice
       QUIÉN es (lo que haya de nombre y su posición en la lista) y
       dónde corregirlo; antes solo decía «Falta el nombre de un
       alumno.» y no se sabía cuál era (un importado de Classroom con
       todo el nombre en el campo de nombres bloqueó el guardado de
       Secundaria 2° el 11 dic 2026). La validación no cambia: sigue
       sin guardarse nada si falta un dato. */
    $filas = [];
    $posicion = 0;
    foreach ($lista as $a) {
        $posicion++;
        $nombre = trim((string)($a['nombre'] ?? ''));
        $apellidos = trim((string)($a['apellidos'] ?? ''));
        $estado = trim((string)($a['estado'] ?? ''));
        $nota = trim((string)($a['nota'] ?? ''));
        if ($nombre === '' || $apellidos === '') {
            $comoSeVe = trim($apellidos . ' ' . $nombre);
            if ($comoSeVe === '') $comoSeVe = '(sin nombre)';
            responder_error('Falta el nombre o los apellidos de un alumno: «' . $comoSeVe
                . '» (posición ' . $posicion . ' de la lista). Corrígelo en Alumnos con el botón '
                . '«Editar» y vuelve a guardar; no se guardó nada.', 400);
        }
        if (!in_array($estado, $ESTADOS, true)) {
            responder_error('Falta el estado de ' . $nombre . ' ' . $apellidos . '.', 400);
        }
        $filas[] = ['nombre' => $nombre, 'apellidos' => $apellidos,
                    'estado' => $estado, 'nota' => $nota];
    }

    /* Upsert por alumno dentro de una transacción: si ya existe el
       registro de ese día/periodo/grupo/alumno se actualiza; si no,
       se inserta. Nada se borra. */
    try {
        /* Fase 54: si ya hay una toma de este grupo/fecha/periodo
           capturada después que esta, gana la más reciente y esta no
           se aplica; se responde conflicto para avisar en pantalla. */
        $stmtCap = $pdo->prepare(
            'SELECT MAX(capturado_en) FROM asistencia
             WHERE fecha = :fecha AND periodo = :periodo
             AND nivel = :nivel AND grado = :grado'
        );
        $stmtCap->execute([
            ':fecha' => $fecha, ':periodo' => $periodo,
            ':nivel' => $nivel, ':grado' => $grado,
        ]);
        $maxExistente = $stmtCap->fetchColumn();
        if ($maxExistente && strtotime($maxExistente) > strtotime($capturadoSql)) {
            responder_json([
                'ok' => true,
                'conflicto' => true,
                'aplicado' => false,
                'capturado_en' => $capturadoSql,
                'existente_capturado_en' => $maxExistente,
                'total' => count($filas),
            ]);
        }
        $pdo->beginTransaction();
        $sel = $pdo->prepare(
            'SELECT id FROM asistencia
             WHERE fecha = :fecha AND periodo = :periodo
             AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos LIMIT 1'
        );
        $upd = $pdo->prepare(
            "UPDATE asistencia SET estado = :estado, nota = :nota, origen = 'Manual',
             capturado_en = :capturado WHERE id = :id"
        );
        $ins = $pdo->prepare(
            "INSERT INTO asistencia (fecha, periodo, nivel, grado, nombre, apellidos, estado, nota, origen, capturado_en)
             VALUES (:fecha, :periodo, :nivel, :grado, :nombre, :apellidos, :estado, :nota, 'Manual', :capturado)"
        );
        $insertados = 0;
        $actualizados = 0;
        $conteo = ['Presente' => 0, 'Justificado' => 0, 'Ausente' => 0, 'Retardo' => 0];
        foreach ($filas as $f) {
            $sel->execute([
                ':fecha' => $fecha, ':periodo' => $periodo,
                ':nivel' => $nivel, ':grado' => $grado,
                ':nombre' => $f['nombre'], ':apellidos' => $f['apellidos'],
            ]);
            $existe = $sel->fetch();
            if ($existe) {
                $upd->execute([
                    ':estado' => $f['estado'], ':nota' => $f['nota'],
                    ':capturado' => $capturadoSql, ':id' => $existe['id'],
                ]);
                $actualizados++;
            } else {
                $ins->execute([
                    ':fecha' => $fecha, ':periodo' => $periodo,
                    ':nivel' => $nivel, ':grado' => $grado,
                    ':nombre' => $f['nombre'], ':apellidos' => $f['apellidos'],
                    ':estado' => $f['estado'], ':nota' => $f['nota'],
                    ':capturado' => $capturadoSql,
                ]);
                $insertados++;
            }
            $conteo[$f['estado']]++;
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo guardar la asistencia.', 500);
    }

    responder_json([
        'ok' => true,
        'conflicto' => false,
        'aplicado' => true,
        'capturado_en' => $capturadoSql,
        'total' => count($filas),
        'insertados' => $insertados,
        'actualizados' => $actualizados,
        'presentes' => $conteo['Presente'],
        'justificados' => $conteo['Justificado'],
        'ausentes' => $conteo['Ausente'],
        'retardos' => $conteo['Retardo'],
    ]);
}

/* ==================== ausentismo (GET) ==================== */
if ($accion === 'ausentismo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    $nivel = trim((string)($_GET['nivel'] ?? ''));

    try {
        /* Alumnos por grupo (roster ACTIVO) para el total de cada grupo.
           Un alumno dado de baja ya no cuenta en el grupo (Fase 17). */
        $porGrupo = $pdo->query(
            'SELECT nivel, grado, COUNT(*) AS n FROM alumnos WHERE activo = 1 GROUP BY nivel, grado'
        )->fetchAll();
        $alumnosPorGrupo = [];
        foreach ($porGrupo as $r) $alumnosPorGrupo[$r['nivel'] . '|' . $r['grado']] = (int)$r['n'];

        /* Agregado por grupo en el alcance. */
        $sql = "SELECT nivel, grado,
                COUNT(*) AS registros,
                SUM(estado = 'Presente') AS presentes,
                SUM(estado = 'Justificado') AS justificados,
                SUM(estado = 'Ausente') AS ausentes,
                SUM(estado = 'Retardo') AS retardos
                FROM asistencia";
        $cond = [];
        $params = [];
        if ($periodo !== '') { $cond[] = 'periodo = :periodo'; $params[':periodo'] = $periodo; }
        if ($nivel !== '') { $cond[] = 'nivel = :nivel'; $params[':nivel'] = $nivel; }
        if ($cond) $sql .= ' WHERE ' . implode(' AND ', $cond);
        $sql .= ' GROUP BY nivel, grado';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $agregado = $stmt->fetchAll();

        /* Detalle por alumno (solo quienes tienen algo distinto de
           Presente): ausencias, justificados y retardos. */
        $sqlD = "SELECT nivel, grado, nombre, apellidos,
                 SUM(estado = 'Ausente') AS ausencias,
                 SUM(estado = 'Justificado') AS justificados,
                 SUM(estado = 'Retardo') AS retardos
                 FROM asistencia WHERE estado <> 'Presente'";
        $condD = [];
        $paramsD = [];
        if ($periodo !== '') { $condD[] = 'periodo = :periodo'; $paramsD[':periodo'] = $periodo; }
        if ($nivel !== '') { $condD[] = 'nivel = :nivel'; $paramsD[':nivel'] = $nivel; }
        if ($condD) $sqlD .= ' AND ' . implode(' AND ', $condD);
        $sqlD .= ' GROUP BY nivel, grado, nombre, apellidos';
        $stmtD = $pdo->prepare($sqlD);
        $stmtD->execute($paramsD);
        $detallePorGrupo = [];
        foreach ($stmtD->fetchAll() as $d) {
            $clave = $d['nivel'] . '|' . $d['grado'];
            $detallePorGrupo[$clave][] = [
                'nombre' => $d['nombre'], 'apellidos' => $d['apellidos'],
                'ausencias' => (int)$d['ausencias'],
                'justificados' => (int)$d['justificados'],
                'retardos' => (int)$d['retardos'],
            ];
        }

        $grupos = [];
        $tot = ['totalAlumnos' => 0, 'registros' => 0, 'presentes' => 0,
                'justificados' => 0, 'ausentes' => 0, 'retardos' => 0];
        foreach ($agregado as $g) {
            $clave = $g['nivel'] . '|' . $g['grado'];
            $registros = (int)$g['registros'];
            $presentes = (int)$g['presentes'];
            $ausentes = (int)$g['ausentes'];
            $enRoster = $alumnosPorGrupo[$clave] ?? 0;
            /* Grupo sin alumnos en el roster: contar los distintos
               vistos en el registro (como apiObtenerAusentismoPorGrupo). */
            if ($enRoster <= 0) {
                $vistos = $pdo->prepare(
                    'SELECT COUNT(DISTINCT CONCAT(nombre, "|", apellidos)) FROM asistencia
                     WHERE nivel = :nivel AND grado = :grado'
                );
                $vistos->execute([':nivel' => $g['nivel'], ':grado' => $g['grado']]);
                $enRoster = (int)$vistos->fetchColumn();
            }
            $detalle = $detallePorGrupo[$clave] ?? [];
            usort($detalle, function ($a, $b) {
                if ($b['ausencias'] !== $a['ausencias']) return $b['ausencias'] - $a['ausencias'];
                if ($b['justificados'] !== $a['justificados']) return $b['justificados'] - $a['justificados'];
                if ($b['retardos'] !== $a['retardos']) return $b['retardos'] - $a['retardos'];
                return strcmp(strtolower($a['apellidos'] . ' ' . $a['nombre']),
                              strtolower($b['apellidos'] . ' ' . $b['nombre']));
            });
            $grupos[] = [
                'nivel' => $g['nivel'], 'grado' => $g['grado'],
                'periodo' => $periodo !== '' ? $periodo : 'Todos los periodos',
                'totalAlumnos' => $enRoster,
                'registros' => $registros,
                'presentes' => $presentes,
                'justificados' => (int)$g['justificados'],
                'ausentes' => $ausentes,
                'retardos' => (int)$g['retardos'],
                'porcentajeAsistencia' => $registros ? round($presentes / $registros * 1000) / 10 : 0,
                'porcentajeAusentismo' => $registros ? round($ausentes / $registros * 1000) / 10 : 0,
                'detalle' => $detalle,
            ];
            $tot['totalAlumnos'] += $enRoster;
            $tot['registros'] += $registros;
            $tot['presentes'] += $presentes;
            $tot['justificados'] += (int)$g['justificados'];
            $tot['ausentes'] += $ausentes;
            $tot['retardos'] += (int)$g['retardos'];
        }
        /* Ranking: mayor % de ausentismo primero (V 2.19). */
        usort($grupos, function ($a, $b) {
            if ($b['porcentajeAusentismo'] !== $a['porcentajeAusentismo']) {
                return $b['porcentajeAusentismo'] <=> $a['porcentajeAusentismo'];
            }
            if ($b['ausentes'] !== $a['ausentes']) return $b['ausentes'] - $a['ausentes'];
            if ($a['nivel'] !== $b['nivel']) return strcmp($a['nivel'], $b['nivel']);
            return strcmp($a['grado'], $b['grado']);
        });
        $tot['porcentajeAsistencia'] = $tot['registros']
            ? round($tot['presentes'] / $tot['registros'] * 1000) / 10 : 0;
        $tot['porcentajeAusentismo'] = $tot['registros']
            ? round($tot['ausentes'] / $tot['registros'] * 1000) / 10 : 0;
        $tot['grupos'] = count($grupos);
    } catch (Exception $e) {
        responder_error('No se pudo calcular el ausentismo.', 500);
    }

    responder_json([
        'ok' => true,
        'periodo' => $periodo !== '' ? $periodo : 'Todos los periodos',
        'nivel' => $nivel !== '' ? $nivel : 'Todos',
        'grupos' => $grupos,
        'totales' => $tot,
        'sinRegistros' => $tot['registros'] === 0,
    ]);
}

/* ==================== diario (GET) ==================== */
if ($accion === 'diario' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $fecha = trim((string)($_GET['fecha'] ?? ''));
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    if ($nivel === 'Todos') $nivel = '';
    if (!asis_fecha_valida($fecha)) responder_error('Elige la fecha del reporte.', 400);

    try {
        $sql = "SELECT nivel, grado,
                COUNT(*) AS total,
                SUM(estado = 'Presente') AS presentes,
                SUM(estado = 'Justificado') AS justificados,
                SUM(estado = 'Ausente') AS ausentes,
                SUM(estado = 'Retardo') AS retardos
                FROM asistencia WHERE fecha = :fecha";
        $params = [':fecha' => $fecha];
        if ($nivel !== '') { $sql .= ' AND nivel = :nivel'; $params[':nivel'] = $nivel; }
        $sql .= ' GROUP BY nivel, grado ORDER BY nivel, grado';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $agregado = $stmt->fetchAll();

        /* Excepciones del día (todo lo que no es Presente), con nota. */
        $sqlE = "SELECT nivel, grado, nombre, apellidos, estado, nota
                 FROM asistencia WHERE fecha = :fecha AND estado <> 'Presente'";
        $paramsE = [':fecha' => $fecha];
        if ($nivel !== '') { $sqlE .= ' AND nivel = :nivel'; $paramsE[':nivel'] = $nivel; }
        $sqlE .= ' ORDER BY nivel, grado, apellidos, nombre';
        $stmtE = $pdo->prepare($sqlE);
        $stmtE->execute($paramsE);
        $excPorGrupo = [];
        foreach ($stmtE->fetchAll() as $e) {
            $excPorGrupo[$e['nivel'] . '|' . $e['grado']][] = [
                'nombre' => $e['nombre'], 'apellidos' => $e['apellidos'],
                'estado' => $e['estado'], 'nota' => $e['nota'] ?? '',
            ];
        }

        $grupos = [];
        $tot = ['total' => 0, 'presentes' => 0, 'justificados' => 0,
                'ausentes' => 0, 'retardos' => 0];
        foreach ($agregado as $g) {
            $grupos[] = [
                'nivel' => $g['nivel'], 'grado' => $g['grado'],
                'total' => (int)$g['total'],
                'presentes' => (int)$g['presentes'],
                'justificados' => (int)$g['justificados'],
                'ausentes' => (int)$g['ausentes'],
                'retardos' => (int)$g['retardos'],
                'excepciones' => $excPorGrupo[$g['nivel'] . '|' . $g['grado']] ?? [],
            ];
            $tot['total'] += (int)$g['total'];
            $tot['presentes'] += (int)$g['presentes'];
            $tot['justificados'] += (int)$g['justificados'];
            $tot['ausentes'] += (int)$g['ausentes'];
            $tot['retardos'] += (int)$g['retardos'];
        }
    } catch (Exception $e) {
        responder_error('No se pudo generar el reporte diario.', 500);
    }

    responder_json([
        'ok' => true,
        'fecha' => $fecha,
        'nivel' => $nivel !== '' ? $nivel : 'Todos',
        'grupos' => $grupos,
        'totales' => $tot,
        'sinRegistros' => $tot['total'] === 0,
    ]);
}

responder_error('Acción no válida.', 400);

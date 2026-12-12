<?php
/* =========================================================================
   api/calificaciones.php — Gestión Escolar V 3.0 (Fase 3, Calificaciones)
   Captura manual, lote por grupo y configuración de esquemas de evaluación.

   Equivalente en PHP a apiGuardarCalificaciones y
   apiGuardarEsquemaCalificacion (GradesService.js, V 2.2 / V 2.17):
   - La identidad de una calificación es Periodo+Nivel+Grado+Nombre+
     Apellidos+Rasgo+Concepto (sin distinguir mayúsculas; la collation
     utf8mb4_unicode_ci ya es insensible). Al guardar, si no existe se
     CREA; si existe con el mismo origen se ACTUALIZA; si existe con
     otro origen se OMITE (no se toca). Origen de lo que entra aquí:
     'Manual'.
   - El lote lee el registro del grupo UNA vez, decide en memoria y
     escribe en una transacción, en bloques de 50 (igual que
     califUpsertLote_, V 2.17). Una calificación vacía en el lote
     significa "sin calificación": no se guarda. El contador de sin
     calificación se calcula con el total de alumnos de la lista que
     manda el cliente (Fase 6, B2), porque los campos vacíos no se
     envían.
   - El rasgo debe estar en el esquema del nivel y la calificación
     debe ser un número entre 0 y 10 (1 decimal). Respaldo (Fase 6,
     B3): si el nivel no tiene esquema definido, se aceptan los rasgos
     fijos Conocimientos, Habilidades, Actitudes y Valores, sin
     porcentaje; el esquema real del nivel sigue pendiente de definir.
   - Los esquemas se guardan por nivel (máximo 5 rasgos, pesos que
     sumen 100). Cambiar un esquema NO borra calificaciones: los
     finales se recalculan con el esquema nuevo al consultarlos.

   Acciones (?accion=...), todas con sesión (exigir_login):
   - filtros (GET, ?nivel=): niveles, grados (solo los del nivel si
     se pasa nivel), periodos y rasgos del nivel.
   - alumnos (GET, ?nivel=&grado=): alumnos de un Nivel/Grado.
   - listar (GET, ?periodo=&nivel=&grado=&nombre=&apellidos=&rasgo=):
     calificaciones guardadas con esos filtros.
   - tabla (GET, ?periodo=&nivel=&grado=): matriz del grupo en un
     periodo (Fase 14): alumnos, actividades (conceptos) en orden de
     fecha, calificaciones, esquema, final ponderado por alumno y
     promedio de la clase por actividad.
   - guardar (POST, JSON {periodo, nivel, grado, nombre, apellidos,
     rasgo, concepto, calificacion, observacion}): UNA calificación
     manual. Devuelve creada | actualizada | omitida.
   - guardar_tabla (POST, JSON {periodo, nivel, grado, nombre,
     apellidos, rasgo, concepto, calificacion, observacion}): UNA
     calificación editada en la tabla (Fase 14). Reutiliza la
     validación de la captura manual, pero la edición en la tabla
     TOMA POSESIÓN: si ya existe con origen Classroom se actualiza
     y su origen pasa a 'Manual' (la captura manual y el lote, en
     cambio, la omiten). Devuelve creada | actualizada y el origen
     previo, para avisar si era de Classroom. La edición NO toca la
     columna `tema` (Fase 15): el tema que ya tenía la fila se
     conserva.
   - La columna `tema` (Fase 15, VARCHAR(120) NULL) guarda el nombre
     del tema de Classroom de la tarea de la que vino la calificación
     (o NULL = «Sin tema» si la tarea no tenía tema, si el token no
     deja leer los temas, o si la calificación se capturó a mano).
     NO forma parte de la clave única. Se auto-asegura con SHOW
     COLUMNS al entrar (mismo patrón de la Fase 7).
   - guardar_lote (POST, JSON {periodo, nivel, grado, rasgo,
     concepto, calificaciones: [{nombre, apellidos, calificacion,
     observacion}]}): el lote de un grupo. Devuelve creadas,
     actualizadas, omitidas y sinCalificacion.
   - esquemas (GET, ?nivel=): esquemas por nivel.
   - guardar_esquemas (POST, JSON {nivel, rasgos: [{nombre,
     valor}]}): guarda el esquema de un nivel. SOLO master
     (exigir_login(true)).
   Solo con consultas preparadas (sin concatenar valores en el SQL).
   NINGÚN DELETE de calificaciones en este archivo; en esquemas solo
   se reemplazan las filas del nivel guardado.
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
function cal_asegurar_activo_($pdo) {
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
cal_asegurar_activo_($pdo);

/* Columna `tema` (Fase 15): se agrega si falta (mismo patrón que
   pla_asegurar_columnas_mensual_() de la Fase 7: SHOW COLUMNS
   primero, sin tumbar la petición si falla). Las filas viejas
   quedan con tema NULL («Sin tema»); la clave única no se toca. */
function cal_asegurar_tema_($pdo) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM calificaciones LIKE "tema"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE calificaciones ADD COLUMN tema VARCHAR(120) NULL AFTER observacion');
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue sin la columna (el sync
           y la tabla funcionan con tema NULL); no tumbar la petición. */
    }
}
cal_asegurar_tema_($pdo);

/* Redondeo a 1 decimal, igual que califRedondear1_ en GradesService.js. */
function cal_redondear1_($n) {
    return round((float)$n * 10) / 10;
}

/* Final ponderado de un alumno (Fase 14; misma regla que
   rep_final_ponderado_ en api/reporte-alumno.php): promedio por
   rasgo, ponderado con el esquema del nivel (solo los rasgos
   presentes; los pesos se renormalizan con la suma de los
   presentes). Los rasgos fuera del esquema se promedian con el
   final ponderado. Sin esquema, el final es la media de los
   promedios por rasgo. Sin calificaciones, final null. */
function cal_final_ponderado_($entradas, $esquema) {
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
        $porRasgo[$rasgo] = cal_redondear1_($suma / $conteos[$rasgo]);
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
        $final = cal_redondear1_($sumaPonderada / $sumaPesos);
        if (count($extra)) {
            $sumaExtra = 0;
            foreach ($extra as $rasgo) $sumaExtra += $porRasgo[$rasgo];
            $final = cal_redondear1_(($final + ($sumaExtra / count($extra))) / 2);
        }
    } elseif (count($extra)) {
        $s = 0;
        foreach ($extra as $rasgo) $s += $porRasgo[$rasgo];
        $final = cal_redondear1_($s / count($extra));
    }
    return ['porRasgo' => $porRasgo, 'final' => $final];
}

/* Normalización de nombres para la clave de identidad: recortar
   espacios y pasar a minúsculas (UTF-8). Igual que califNormalizar_(). */
function cal_normalizar_($s) {
    $s = trim((string)($s ?? ''));
    if (function_exists('mb_strtolower')) return mb_strtolower($s, 'UTF-8');
    return strtolower($s);
}

/* Rasgo base: quita el sufijo de porcentaje del esquema, si viene
   («Actividades y Tareas (30%)» → «Actividades y Tareas»). */
function rasgo_base_($rasgo) {
    $rasgo = trim((string)($rasgo ?? ''));
    return preg_replace('/\s*\(\d+%\)\s*$/', '', $rasgo);
}

/* Clave de identidad de una calificación (igual que califClaveEntrada_):
   Periodo|Nivel|Grado|Nombre|Apellidos|Rasgo|Concepto, en minúsculas. */
function cal_clave_entrada_($e) {
    return cal_normalizar_($e['periodo'] . '|' . $e['nivel'] . '|' . $e['grado'] . '|' . $e['nombre'] . '|' . $e['apellidos'] . '|' . rasgo_base_($e['rasgo']) . '|' . $e['concepto']);
}

/* ¿El rasgo está en el esquema del nivel? */
function cal_rasgo_en_esquema_($pdo, $nivel, $rasgo) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM esquemas_calificacion WHERE nivel = :nivel AND rasgo = :rasgo');
    $stmt->execute([':nivel' => $nivel, ':rasgo' => $rasgo]);
    return (int)$stmt->fetchColumn() > 0;
}

/* Rasgos de respaldo cuando un nivel no tiene esquema definido (los
   mismos de la captura manual en Apps Script). No llevan porcentaje:
   el esquema real del nivel sigue pendiente de definir (Fase 6, B3). */
function cal_rasgos_respaldo_() {
    return ['Conocimientos', 'Habilidades', 'Actitudes', 'Valores'];
}

/* ¿El nivel no tiene ningún rasgo en su esquema? */
function cal_nivel_sin_esquema_($pdo, $nivel) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM esquemas_calificacion WHERE nivel = :nivel');
    $stmt->execute([':nivel' => $nivel]);
    return (int)$stmt->fetchColumn() === 0;
}

/* ¿El alumno está en el roster ACTIVO de ese grupo? (Fase 17: un
   alumno dado de baja ya no está en el roster para capturar
   calificaciones —ni manual, ni lote, ni Tabla—; para calificarlo
   hay que reactivarlo primero. Sus calificaciones ya guardadas no
   se tocan.) */
function cal_alumno_en_roster_($pdo, $nivel, $grado, $nombre, $apellidos) {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM alumnos
         WHERE nivel = :nivel AND grado = :grado AND nombre = :nombre AND apellidos = :apellidos
         AND activo = 1'
    );
    $stmt->execute([
        ':nivel' => $nivel, ':grado' => $grado,
        ':nombre' => $nombre, ':apellidos' => $apellidos,
    ]);
    return (int)$stmt->fetchColumn() > 0;
}

/* Upsert en lote (igual que califUpsertLote_, V 2.17): se lee el
   registro del grupo UNA vez, se decide en memoria y se escribe en
   una transacción, en bloques de 50. $lote: entradas con periodo,
   nivel, grado, nombre, apellidos, rasgo, concepto, calificacion,
   observacion, origen y fecha. Devuelve [creadas, actualizadas,
   omitidas]. No borra nada. */
function cal_upsert_lote_($pdo, $lote) {
    if (!$lote) return ['creadas' => 0, 'actualizadas' => 0, 'omitidas' => 0];
    $creadas = 0; $actualizadas = 0; $omitidas = 0;
    $pdo->beginTransaction();
    try {
        /* Todas las entradas del lote son del mismo grupo. */
        $periodo = $lote[0]['periodo'];
        $nivel = $lote[0]['nivel'];
        $grado = $lote[0]['grado'];
        $stmt = $pdo->prepare(
            'SELECT id, periodo, nivel, grado, nombre, apellidos, rasgo, concepto, origen FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado'
        );
        $stmt->execute([':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado]);
        $indice = [];
        foreach ($stmt->fetchAll() as $r) {
            $indice[cal_clave_entrada_($r)] = ['id' => (int)$r['id'], 'origen' => (string)$r['origen']];
        }
        $stmtIns = $pdo->prepare(
            'INSERT INTO calificaciones (periodo, nivel, grado, nombre, apellidos, rasgo, concepto, calificacion, observacion, origen, fecha)
             VALUES (:periodo, :nivel, :grado, :nombre, :apellidos, :rasgo, :concepto, :calificacion, :observacion, :origen, :fecha)'
        );
        $stmtUpd = $pdo->prepare(
            'UPDATE calificaciones SET calificacion = :calificacion, observacion = :observacion, origen = :origen, fecha = :fecha WHERE id = :id'
        );
        /* Bloques de 50, como CALIF_LOTE_TAMANO en Apps Script. */
        for ($ini = 0; $ini < count($lote); $ini += 50) {
            $bloque = array_slice($lote, $ini, 50);
            foreach ($bloque as $e) {
                $clave = cal_clave_entrada_($e);
                $ex = $indice[$clave] ?? null;
                if (!$ex) {
                    $stmtIns->execute([
                        ':periodo' => $e['periodo'], ':nivel' => $e['nivel'], ':grado' => $e['grado'],
                        ':nombre' => $e['nombre'], ':apellidos' => $e['apellidos'],
                        ':rasgo' => $e['rasgo'], ':concepto' => $e['concepto'],
                        ':calificacion' => $e['calificacion'], ':observacion' => $e['observacion'],
                        ':origen' => $e['origen'], ':fecha' => $e['fecha'],
                    ]);
                    $indice[$clave] = ['id' => (int)$pdo->lastInsertId(), 'origen' => $e['origen']];
                    $creadas++;
                } elseif ($ex['origen'] !== $e['origen']) {
                    /* Existe con otro origen: no se toca. */
                    $omitidas++;
                } else {
                    $stmtUpd->execute([
                        ':calificacion' => $e['calificacion'], ':observacion' => $e['observacion'],
                        ':origen' => $e['origen'], ':fecha' => $e['fecha'], ':id' => $ex['id'],
                    ]);
                    $actualizadas++;
                }
            }
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    return ['creadas' => $creadas, 'actualizadas' => $actualizadas, 'omitidas' => $omitidas];
}

/* Valida UNA entrada manual y la normaliza; lanza Exception si algo
   no vale. Devuelve la entrada lista para el lote. */
function cal_validar_entrada_($pdo, $periodo, $nivel, $grado, $nombre, $apellidos, $rasgo, $concepto, $cal, $observacion, $fechaHoy) {
    $nombre = trim((string)$nombre);
    $apellidos = trim((string)$apellidos);
    $rasgo = rasgo_base_($rasgo);
    $concepto = trim((string)$concepto);
    if ($nombre === '' || $apellidos === '' || $rasgo === '' || $concepto === '') {
        throw new Exception('Faltan el alumno, el rasgo o el concepto.');
    }
    if (!cal_rasgo_en_esquema_($pdo, $nivel, $rasgo)) {
        /* Respaldo (Fase 6, B3): si el nivel no tiene esquema definido,
           se aceptan los rasgos fijos; si el nivel SÍ tiene esquema,
           el rasgo debe estar en él. No se inventan porcentajes. */
        $sinEsquema = cal_nivel_sin_esquema_($pdo, $nivel);
        if (!$sinEsquema || !in_array($rasgo, cal_rasgos_respaldo_(), true)) {
            throw new Exception('El rasgo "' . $rasgo . '" no está en el esquema de ' . $nivel . '. Defínelo primero en la pestaña Esquemas.');
        }
    }
    if (!is_numeric($cal)) {
        throw new Exception('La calificación de ' . $nombre . ' ' . $apellidos . ' debe ser un número entre 0 y 10.');
    }
    $cal = (float)$cal;
    if ($cal < 0 || $cal > 10) {
        throw new Exception('La calificación de ' . $nombre . ' ' . $apellidos . ' debe ser un número entre 0 y 10.');
    }
    if (!cal_alumno_en_roster_($pdo, $nivel, $grado, $nombre, $apellidos)) {
        throw new Exception('El alumno ' . $nombre . ' ' . $apellidos . ' no está en el roster de ' . $nivel . ' ' . $grado . '.');
    }
    return [
        'periodo' => $periodo, 'nivel' => $nivel, 'grado' => $grado,
        'nombre' => $nombre, 'apellidos' => $apellidos,
        'rasgo' => $rasgo, 'concepto' => $concepto,
        'calificacion' => cal_redondear1_($cal),
        'observacion' => trim((string)$observacion),
        'origen' => 'Manual', 'fecha' => $fechaHoy,
    ];
}

/* ==================== filtros (GET) ==================== */
if ($accion === 'filtros' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    try {
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        if ($nivel !== '') {
            $stmtG = $pdo->prepare('SELECT DISTINCT grado FROM alumnos WHERE nivel = :nivel ORDER BY grado');
            $stmtG->execute([':nivel' => $nivel]);
            $grados = $stmtG->fetchAll(PDO::FETCH_COLUMN);
            $stmtR = $pdo->prepare('SELECT rasgo AS nombre, valor FROM esquemas_calificacion WHERE nivel = :nivel ORDER BY id');
            $stmtR->execute([':nivel' => $nivel]);
            $rasgos = $stmtR->fetchAll();
            if (!$rasgos) {
                /* Respaldo (Fase 6, B3): nivel sin esquema definido (hoy
                   Primaria): se ofrecen los rasgos fijos, sin
                   porcentaje, para que el lote y la captura manual
                   funcionen. */
                foreach (cal_rasgos_respaldo_() as $r) {
                    $rasgos[] = ['nombre' => $r, 'valor' => null];
                }
            }
        } else {
            $grados = $pdo->query('SELECT DISTINCT grado FROM alumnos ORDER BY grado')
                ->fetchAll(PDO::FETCH_COLUMN);
            $rasgos = [];
        }
        $periodos = $pdo->query('SELECT nombre FROM periodos ORDER BY id')
            ->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        responder_error('No se pudieron cargar los filtros.', 500);
    }
    responder_json([
        'ok' => true,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados, 'periodos' => $periodos, 'rasgos' => $rasgos],
    ]);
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

/* ==================== listar (GET) ==================== */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $nombre = trim((string)($_GET['nombre'] ?? ''));
    $apellidos = trim((string)($_GET['apellidos'] ?? ''));
    $rasgo = trim((string)($_GET['rasgo'] ?? ''));
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado.', 400);
    }
    try {
        $sql = 'SELECT periodo, nivel, grado, nombre, apellidos, rasgo, concepto, calificacion, observacion, origen, fecha
                FROM calificaciones
                WHERE nivel = :nivel AND grado = :grado';
        $params = [':nivel' => $nivel, ':grado' => $grado];
        if ($periodo !== '') { $sql .= ' AND periodo = :periodo'; $params[':periodo'] = $periodo; }
        if ($nombre !== '') { $sql .= ' AND nombre = :nombre'; $params[':nombre'] = $nombre; }
        if ($apellidos !== '') { $sql .= ' AND apellidos = :apellidos'; $params[':apellidos'] = $apellidos; }
        if ($rasgo !== '') { $sql .= ' AND rasgo = :rasgo'; $params[':rasgo'] = rasgo_base_($rasgo); }
        $sql .= ' ORDER BY apellidos, nombre, rasgo, concepto';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $filas = $stmt->fetchAll();
        foreach ($filas as &$f) {
            $f['calificacion'] = (float)$f['calificacion'];
            $f['observacion'] = $f['observacion'] ?? '';
        }
        unset($f);
    } catch (Exception $e) {
        responder_error('No se pudieron listar las calificaciones.', 500);
    }
    responder_json(['ok' => true, 'total' => count($filas), 'calificaciones' => $filas]);
}

/* ==================== tabla (GET) ==================== */
/* Matriz de calificaciones de un grupo en un periodo (Fase 14):
   alumnos del roster, actividades (conceptos) en orden de fecha,
   todas las calificaciones del grupo, el esquema del nivel, el
   final ponderado por alumno (misma regla que el reporte) y el
   promedio de la clase por actividad. La fecha de una actividad es
   la primera fecha en que se guardó una calificación con ese
   concepto (MIN(fecha)); es lo que ordena las columnas.
   Fase 15: cada actividad trae su `tema` (MAX(tema) de sus filas;
   NULL = «Sin tema»): el tema es el nombre del tema de Classroom
   de la tarea, guardado al sincronizar. Una actividad tiene un
   solo tema en la práctica (un concepto viene de una tarea); si
   sus filas tuvieran temas distintos, MAX toma uno. */
if ($accion === 'tabla' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    if ($periodo === '' || $nivel === '' || $grado === '') {
        responder_error('Elige el periodo, el nivel y el grado.', 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos FROM alumnos
             WHERE nivel = :nivel AND grado = :grado AND activo = 1 ORDER BY apellidos, nombre'
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        $alumnos = $stmt->fetchAll();
        $stmt = $pdo->prepare(
            'SELECT rasgo, concepto, MIN(fecha) AS fecha, COUNT(*) AS n, MAX(tema) AS tema
             FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             GROUP BY rasgo, concepto ORDER BY fecha, rasgo, concepto'
        );
        $stmt->execute([':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado]);
        $actividades = $stmt->fetchAll();
        foreach ($actividades as &$a) { $a['n'] = (int)$a['n']; }
        unset($a);
        $stmt = $pdo->prepare(
            'SELECT nombre, apellidos, rasgo, concepto, calificacion, observacion, origen, fecha
             FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             ORDER BY apellidos, nombre, rasgo, concepto'
        );
        $stmt->execute([':periodo' => $periodo, ':nivel' => $nivel, ':grado' => $grado]);
        $filas = $stmt->fetchAll();
        foreach ($filas as &$f) {
            $f['calificacion'] = (float)$f['calificacion'];
            $f['observacion'] = $f['observacion'] ?? '';
        }
        unset($f);
        $stmt = $pdo->prepare(
            'SELECT rasgo AS nombre, valor FROM esquemas_calificacion WHERE nivel = :nivel ORDER BY id'
        );
        $stmt->execute([':nivel' => $nivel]);
        $esquema = $stmt->fetchAll();
        foreach ($esquema as &$e) { $e['valor'] = (int)$e['valor']; }
        unset($e);
        /* Final ponderado por alumno y promedio de la clase por
           actividad (media simple de las calificaciones de esa
           columna). */
        $porAlumno = [];
        foreach ($alumnos as $a) { $porAlumno[$a['nombre'] . '|' . $a['apellidos']] = []; }
        $sumAct = []; $nAct = [];
        foreach ($filas as $f) {
            $clave = $f['nombre'] . '|' . $f['apellidos'];
            if (!isset($porAlumno[$clave])) $porAlumno[$clave] = [];
            $porAlumno[$clave][] = ['rasgo' => $f['rasgo'], 'calificacion' => $f['calificacion']];
            $ka = $f['rasgo'] . '|' . $f['concepto'];
            if (!isset($sumAct[$ka])) { $sumAct[$ka] = 0; $nAct[$ka] = 0; }
            $sumAct[$ka] += $f['calificacion']; $nAct[$ka]++;
        }
        $finales = [];
        $sumFinales = 0; $nFinales = 0;
        foreach ($alumnos as $a) {
            $entradas = $porAlumno[$a['nombre'] . '|' . $a['apellidos']];
            $res = cal_final_ponderado_($entradas, $esquema);
            $finales[] = ['nombre' => $a['nombre'], 'apellidos' => $a['apellidos'], 'final' => $res['final']];
            if ($res['final'] !== null) { $sumFinales += $res['final']; $nFinales++; }
        }
        $promAct = [];
        foreach ($actividades as $a) {
            $ka = $a['rasgo'] . '|' . $a['concepto'];
            $promAct[] = ['rasgo' => $a['rasgo'], 'concepto' => $a['concepto'],
                'promedio' => isset($nAct[$ka]) && $nAct[$ka] > 0 ? cal_redondear1_($sumAct[$ka] / $nAct[$ka]) : null];
        }
        $promedioClase = $nFinales > 0 ? cal_redondear1_($sumFinales / $nFinales) : null;
    } catch (Exception $e) {
        responder_error('No se pudo cargar la tabla de calificaciones.', 500);
    }
    responder_json([
        'ok' => true, 'periodo' => $periodo, 'nivel' => $nivel, 'grado' => $grado,
        'alumnos' => $alumnos, 'actividades' => $actividades,
        'calificaciones' => $filas, 'esquema' => $esquema,
        'finales' => $finales, 'promediosActividad' => $promAct,
        'promedioClase' => $promedioClase,
    ]);
}

/* ==================== guardar (POST, UNA calificación manual) ==================== */
if ($accion === 'guardar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $periodo = trim((string)($body['periodo'] ?? ''));
    $nivel = trim((string)($body['nivel'] ?? ''));
    $grado = trim((string)($body['grado'] ?? ''));
    if ($periodo === '' || $nivel === '' || $grado === '') {
        responder_error('Faltan el periodo, el nivel o el grado.', 400);
    }
    try {
        $entrada = cal_validar_entrada_(
            $pdo, $periodo, $nivel, $grado,
            $body['nombre'] ?? '', $body['apellidos'] ?? '',
            $body['rasgo'] ?? '', $body['concepto'] ?? '',
            $body['calificacion'] ?? null,
            $body['observacion'] ?? '', date('Y-m-d')
        );
        $res = cal_upsert_lote_($pdo, [$entrada]);
        if ($res['creadas']) $resultado = 'creada';
        elseif ($res['actualizadas']) $resultado = 'actualizada';
        else $resultado = 'omitida';
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json([
        'ok' => true, 'resultado' => $resultado,
        'creadas' => $res['creadas'], 'actualizadas' => $res['actualizadas'],
        'omitidas' => $res['omitidas'],
        'calificacion' => $entrada,
    ]);
}

/* ==================== guardar_tabla (POST) ==================== */
/* Guarda UNA calificación editada en la tabla (Fase 14). Reutiliza
   la validación de la captura manual (rasgo en el esquema, 0-10,
   alumno en el roster) pero con una diferencia deliberada: la
   edición en la tabla TOMA POSESIÓN de la calificación. Si ya existe
   con origen Classroom, se actualiza y su origen pasa a 'Manual'
   (la captura manual y el lote, en cambio, la omiten). Así el
   maestro puede corregir en la tabla lo que vino de Classroom y
   luego empujarlo de vuelta con el envío. Consecuencia coherente:
   un sync posterior NO sobrescribirá esa calificación (el sync
   omite las de origen Manual). Devuelve creada | actualizada y el
   origen previo, para avisar si era de Classroom. El UPDATE no
   toca la columna `tema` (Fase 15): la fila conserva el tema que
   ya tenía; una fila nueva creada aquí queda con tema NULL. */
if ($accion === 'guardar_tabla' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $periodo = trim((string)($body['periodo'] ?? ''));
    $nivel = trim((string)($body['nivel'] ?? ''));
    $grado = trim((string)($body['grado'] ?? ''));
    if ($periodo === '' || $nivel === '' || $grado === '') {
        responder_error('Faltan el periodo, el nivel o el grado.', 400);
    }
    try {
        $entrada = cal_validar_entrada_(
            $pdo, $periodo, $nivel, $grado,
            $body['nombre'] ?? '', $body['apellidos'] ?? '',
            $body['rasgo'] ?? '', $body['concepto'] ?? '',
            $body['calificacion'] ?? null,
            $body['observacion'] ?? '', date('Y-m-d')
        );
        /* ¿Ya existe? (la collation utf8mb4_unicode_ci es insensible
           a mayúsculas, igual que la clave de identidad.) */
        $stmt = $pdo->prepare(
            'SELECT id, origen FROM calificaciones
             WHERE periodo = :periodo AND nivel = :nivel AND grado = :grado
             AND nombre = :nombre AND apellidos = :apellidos
             AND rasgo = :rasgo AND concepto = :concepto LIMIT 1'
        );
        $stmt->execute([
            ':periodo' => $entrada['periodo'], ':nivel' => $entrada['nivel'],
            ':grado' => $entrada['grado'], ':nombre' => $entrada['nombre'],
            ':apellidos' => $entrada['apellidos'], ':rasgo' => $entrada['rasgo'],
            ':concepto' => $entrada['concepto'],
        ]);
        $ex = $stmt->fetch();
        $origenPrevio = $ex ? (string)$ex['origen'] : null;
        if ($ex) {
            $stmtUpd = $pdo->prepare(
                'UPDATE calificaciones SET calificacion = :calificacion, observacion = :observacion, origen = \'Manual\', fecha = :fecha WHERE id = :id'
            );
            $stmtUpd->execute([
                ':calificacion' => $entrada['calificacion'],
                ':observacion' => $entrada['observacion'],
                ':fecha' => $entrada['fecha'], ':id' => (int)$ex['id'],
            ]);
            $resultado = 'actualizada';
        } else {
            $stmtIns = $pdo->prepare(
                'INSERT INTO calificaciones (periodo, nivel, grado, nombre, apellidos, rasgo, concepto, calificacion, observacion, origen, fecha)
                 VALUES (:periodo, :nivel, :grado, :nombre, :apellidos, :rasgo, :concepto, :calificacion, :observacion, :origen, :fecha)'
            );
            $stmtIns->execute([
                ':periodo' => $entrada['periodo'], ':nivel' => $entrada['nivel'],
                ':grado' => $entrada['grado'], ':nombre' => $entrada['nombre'],
                ':apellidos' => $entrada['apellidos'], ':rasgo' => $entrada['rasgo'],
                ':concepto' => $entrada['concepto'],
                ':calificacion' => $entrada['calificacion'],
                ':observacion' => $entrada['observacion'],
                ':origen' => 'Manual', ':fecha' => $entrada['fecha'],
            ]);
            $resultado = 'creada';
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json([
        'ok' => true, 'resultado' => $resultado,
        'origenPrevio' => $origenPrevio, 'calificacion' => $entrada,
    ]);
}

/* ==================== guardar_lote (POST, lote de un grupo) ==================== */
if ($accion === 'guardar_lote' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $periodo = trim((string)($body['periodo'] ?? ''));
    $nivel = trim((string)($body['nivel'] ?? ''));
    $grado = trim((string)($body['grado'] ?? ''));
    $rasgo = trim((string)($body['rasgo'] ?? ''));
    $concepto = trim((string)($body['concepto'] ?? ''));
    $lista = $body['calificaciones'] ?? [];
    /* Total de alumnos de la lista del grupo (lo manda el cliente).
       Sirve para contar los sin calificación (Fase 6, B2). */
    $totalAlumnos = isset($body['totalAlumnos']) && is_numeric($body['totalAlumnos'])
        ? (int)$body['totalAlumnos'] : null;
    if ($periodo === '' || $nivel === '' || $grado === '' || $rasgo === '' || $concepto === '') {
        responder_error('Faltan el periodo, el nivel, el grado, el rasgo o el concepto.', 400);
    }
    if (!is_array($lista) || !count($lista)) {
        responder_error('No hay calificaciones en la lista.', 400);
    }
    try {
        $fechaHoy = date('Y-m-d');
        $lote = [];
        $sinCalificacion = 0;
        /* Igual que en Apps Script (V 2.17): si una fila no valida, se
           guarda primero lo validado hasta ahí y luego se avisa del
           error (fallo parcial). */
        foreach ($lista as $c) {
            $cal = $c['calificacion'] ?? null;
            /* Vacío = sin calificación: no se guarda esa fila. */
            if ($cal === '' || $cal === null) { $sinCalificacion++; continue; }
            try {
                $lote[] = cal_validar_entrada_(
                    $pdo, $periodo, $nivel, $grado,
                    $c['nombre'] ?? '', $c['apellidos'] ?? '',
                    $rasgo, $concepto, $cal,
                    $c['observacion'] ?? '', $fechaHoy
                );
            } catch (Exception $e) {
                if ($lote) {
                    $parcial = cal_upsert_lote_($pdo, $lote);
                    responder_error($e->getMessage() . ' Se guardaron ' . $parcial['creadas'] . ' creadas y ' . $parcial['actualizadas'] . ' actualizadas antes del error.', 400);
                }
                throw $e;
            }
        }
        if (!$lote) {
            /* Contador "sin calificación" (Fase 6, B2): el cliente
               filtra los campos vacíos antes de enviar, así que los
               que no llegaron son los sin calificación. */
            if ($totalAlumnos !== null) {
                $sinCalificacion = max(0, $totalAlumnos - count($lote));
            }
            responder_json([
                'ok' => true, 'creadas' => 0, 'actualizadas' => 0, 'omitidas' => 0,
                'sinCalificacion' => $sinCalificacion, 'total' => 0,
            ]);
        }
        $res = cal_upsert_lote_($pdo, $lote);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    if ($totalAlumnos !== null) {
        $sinCalificacion = max(0, $totalAlumnos - count($lote));
    }
    responder_json([
        'ok' => true,
        'creadas' => $res['creadas'], 'actualizadas' => $res['actualizadas'],
        'omitidas' => $res['omitidas'], 'sinCalificacion' => $sinCalificacion,
        'total' => count($lote),
    ]);
}

/* ==================== esquemas (GET) ==================== */
if ($accion === 'esquemas' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    try {
        if ($nivel !== '') {
            $stmt = $pdo->prepare('SELECT rasgo AS nombre, valor FROM esquemas_calificacion WHERE nivel = :nivel ORDER BY id');
            $stmt->execute([':nivel' => $nivel]);
            $rasgos = $stmt->fetchAll();
            $esquemas = [['nivel' => $nivel, 'rasgos' => $rasgos]];
        } else {
            $filas = $pdo->query('SELECT nivel, rasgo AS nombre, valor FROM esquemas_calificacion ORDER BY nivel, id')->fetchAll();
            $porNivel = [];
            foreach ($filas as $f) {
                $porNivel[$f['nivel']][] = ['nombre' => $f['nombre'], 'valor' => (int)$f['valor']];
            }
            $esquemas = [];
            foreach ($porNivel as $nv => $rg) {
                $esquemas[] = ['nivel' => $nv, 'rasgos' => $rg];
            }
        }
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        responder_error('No se pudieron cargar los esquemas.', 500);
    }
    responder_json(['ok' => true, 'esquemas' => $esquemas, 'niveles' => $niveles]);
}

/* ==================== guardar_esquemas (POST, SOLO master) ==================== */
if ($accion === 'guardar_esquemas' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    /* Solo el usuario master puede cambiar los esquemas. */
    exigir_login(true);
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) $body = [];
    $nivel = trim((string)($body['nivel'] ?? ''));
    $rasgos = $body['rasgos'] ?? [];
    /* Validaciones iguales a apiGuardarEsquemaCalificacion (V 2.2):
       al menos un rasgo, máximo 5, nombres únicos, valores 1-100 y
       suma exactamente 100. */
    if ($nivel === '') responder_error('Elige el nivel.', 400);
    if (!is_array($rasgos) || !count($rasgos)) responder_error('Agrega al menos un rasgo.', 400);
    if (count($rasgos) > 5) responder_error('El máximo son 5 rasgos por nivel.', 400);
    $vistos = [];
    $suma = 0;
    $limpios = [];
    foreach ($rasgos as $r) {
        $nombre = trim((string)($r['nombre'] ?? ''));
        $valor = $r['valor'] ?? null;
        if ($nombre === '') responder_error('Cada rasgo necesita un nombre.', 400);
        $clave = cal_normalizar_($nombre);
        if (isset($vistos[$clave])) responder_error('El rasgo "' . $nombre . '" está repetido.', 400);
        $vistos[$clave] = true;
        if (!is_numeric($valor)) responder_error('El valor de "' . $nombre . '" debe ser un número entre 1 y 100.', 400);
        $valor = (int)$valor;
        if ($valor <= 0 || $valor > 100) responder_error('El valor de "' . $nombre . '" debe ser un número entre 1 y 100.', 400);
        $suma += $valor;
        $limpios[] = ['nombre' => $nombre, 'valor' => $valor];
    }
    if ($suma !== 100) responder_error('Los valores deben sumar 100. Ahora suman ' . $suma . '.', 400);
    try {
        /* Reemplazar solo las filas de ese nivel (las calificaciones
           guardadas no se tocan: los finales se recalculan con el
           esquema nuevo al consultarlos). */
        $pdo->beginTransaction();
        $stmtDel = $pdo->prepare('DELETE FROM esquemas_calificacion WHERE nivel = :nivel');
        $stmtDel->execute([':nivel' => $nivel]);
        $stmtIns = $pdo->prepare('INSERT INTO esquemas_calificacion (nivel, rasgo, valor) VALUES (:nivel, :rasgo, :valor)');
        foreach ($limpios as $r) {
            $stmtIns->execute([':nivel' => $nivel, ':rasgo' => $r['nombre'], ':valor' => $r['valor']]);
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo guardar el esquema.', 500);
    }
    responder_json(['ok' => true, 'nivel' => $nivel, 'rasgos' => $limpios]);
}

responder_error('Acción no válida.', 400);

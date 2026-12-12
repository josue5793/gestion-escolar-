<?php
/* =========================================================================
   api/observaciones.php — Gestión Escolar V 3.0 (Fase 2)
   Observaciones de los alumnos (conducta, académicas u otras).

   Equivalente en PHP a ObservacionesService.js (V 2.9, V 2.15): los
   tipos son Comportamiento / Académico / Otro, el texto tiene máximo
   1000 caracteres y el alumno debe existir en el roster para ese nivel
   y grado. Los datos viven en la tabla `observaciones` (1 fila de la
   Fase 0). Guardar una observación solo INSERTA (nunca borra ni
   modifica otras filas); editar (Fase 18) actualiza solo fecha, tipo
   y texto de esa fila; eliminar está DESACTIVADO (Fase 18).

   SIN Gemini por ahora: la llave Gemini vive en Apps Script y se
   integrará después. El código queda estructurado para agregar el
   borrador con Gemini luego (ver README de la Fase 2).

   Acciones (?accion=...), todas con sesión (exigir_login):
   - listar   (GET): filtros ?nivel ?grado ?periodo ?tipo ?alumno
     (texto en nombre/apellidos) ?texto (en la observación).
     Orden: fecha descendente (la más reciente primero).
   - guardar  (POST): una observación {fecha, periodo, nivel, grado,
     nombre, apellidos, tipo, observacion} o un lote para un grupo
     {fecha, periodo, nivel, grado, tipo, observacion,
     alumnos: [{nombre, apellidos}]} (como apiGuardarObservacionesLote).
   - editar   (POST, Fase 18): {id, fecha, tipo, observacion} —
     actualiza SOLO fecha, tipo y observacion de esa fila (mismo id).
     El alumno, el nivel, el grado y el periodo NO se cambian desde
     aquí (el grupo se cambia desde Alumnos con «Cambiar grupo»).
   - eliminar (DESACTIVADA en la Fase 18, 8 dic 2026): cualquier
     llamada devuelve HTTP 405. Las observaciones se editan, no se
     borran (el botón era peligroso). No queda ningún camino para
     borrar una observación desde la app.
   - alumno   (GET): observaciones de UN alumno (?nombre ?apellidos
     ?nivel ?grado ?periodo). Orden: fecha ascendente.
   Solo con consultas preparadas (sin concatenar valores en el SQL).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

$TIPOS = ['Comportamiento', 'Académico', 'Otro'];
$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

function obs_fecha_valida($f) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f)) return false;
    $p = explode('-', (string)$f);
    return checkdate((int)$p[1], (int)$p[2], (int)$p[0]);
}

function obs_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

/* Valida una observación (igual que obsValidarDatos_): devuelve el
   objeto normalizado o LANZA una Exception con el mensaje. Se lanza
   (no se responde aquí) para que el lote pueda anotar el error de un
   alumno y seguir con los demás, como apiGuardarObservacionesLote. */
function obs_validar($pdo, $d) {
    $fecha = trim((string)($d['fecha'] ?? ''));
    $periodo = trim((string)($d['periodo'] ?? ''));
    $nivel = trim((string)($d['nivel'] ?? ''));
    $grado = trim((string)($d['grado'] ?? ''));
    $nombre = trim((string)($d['nombre'] ?? ''));
    $apellidos = trim((string)($d['apellidos'] ?? ''));
    $tipo = trim((string)($d['tipo'] ?? ''));
    $observacion = trim((string)($d['observacion'] ?? ''));
    if (!obs_fecha_valida($fecha)) throw new Exception('Elige una fecha válida (aaaa-mm-dd).');
    if ($periodo === '' || $nivel === '' || $grado === '') {
        throw new Exception('Faltan el periodo, el nivel o el grado.');
    }
    if ($nombre === '' || $apellidos === '') throw new Exception('Elige el alumno.');
    if (!in_array($tipo, $GLOBALS['TIPOS'], true)) {
        throw new Exception('Elige el tipo de observación (Comportamiento, Académico u Otro).');
    }
    if ($observacion === '') throw new Exception('Escribe la observación.');
    /* Largo máximo: mb_strlen si existe la extensión mbstring; si no,
       strlen (cuenta bytes, un poco más estricto con acentos, pero no
       tumba el proceso). Sin esta guarda, llamar a mb_strlen en un
       servidor sin mbstring lanza un Error fatal que no atrapa
       catch (Exception) y el servidor responde HTTP 502. */
    $largoObs = function_exists('mb_strlen') ? mb_strlen($observacion) : strlen($observacion);
    if ($largoObs > 1000) {
        throw new Exception('La observación es muy larga (máximo 1000 caracteres).');
    }
    /* El alumno debe estar en el roster ACTIVO para ese nivel y grado
       (Fase 17: para escribir una observación nueva el alumno debe
       estar activo; para uno dado de baja hay que reactivarlo
       primero. Las observaciones ya guardadas no se tocan y se
       siguen listando). */
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM alumnos
         WHERE nivel = :nivel AND grado = :grado
         AND nombre = :nombre AND apellidos = :apellidos AND activo = 1'
    );
    $stmt->execute([
        ':nivel' => $nivel, ':grado' => $grado,
        ':nombre' => $nombre, ':apellidos' => $apellidos,
    ]);
    if ((int)$stmt->fetchColumn() === 0) {
        throw new Exception('Ese alumno no está en la plantilla para ' . $nivel . ' ' . $grado . '.');
    }
    return [
        'fecha' => $fecha, 'periodo' => $periodo, 'nivel' => $nivel,
        'grado' => $grado, 'nombre' => $nombre, 'apellidos' => $apellidos,
        'tipo' => $tipo, 'observacion' => $observacion,
    ];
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
function obs_asegurar_activo_($pdo) {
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
obs_asegurar_activo_($pdo);

/* ==================== listar (GET) ==================== */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    $tipo = trim((string)($_GET['tipo'] ?? ''));
    $alumno = trim((string)($_GET['alumno'] ?? ''));
    $texto = trim((string)($_GET['texto'] ?? ''));

    try {
        $sql = 'SELECT id, DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, periodo,
                nivel, grado, nombre, apellidos, tipo, observacion
                FROM observaciones';
        $cond = [];
        $params = [];
        if ($nivel !== '') { $cond[] = 'nivel = :nivel'; $params[':nivel'] = $nivel; }
        if ($grado !== '') { $cond[] = 'grado = :grado'; $params[':grado'] = $grado; }
        if ($periodo !== '') { $cond[] = 'periodo = :periodo'; $params[':periodo'] = $periodo; }
        if ($tipo !== '') { $cond[] = 'tipo = :tipo'; $params[':tipo'] = $tipo; }
        if ($alumno !== '') {
            $cond[] = 'CONCAT(nombre, " ", apellidos) LIKE :alumno';
            $params[':alumno'] = '%' . $alumno . '%';
        }
        if ($texto !== '') {
            $cond[] = 'observacion LIKE :texto';
            $params[':texto'] = '%' . $texto . '%';
        }
        if ($cond) $sql .= ' WHERE ' . implode(' AND ', $cond);
        $sql .= ' ORDER BY fecha DESC, id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $lista = $stmt->fetchAll();

        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        /* Grados solo del nivel elegido (si hay nivel); sin nivel, todos.
           Antes devolvía todos los grados mezclados y una combinación
           inválida (ej. Secundaria + 4°) daba lista vacía (mismo arreglo
           que en Alumnos, Asistencia y Reportes, 7 dic 2026). */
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
        responder_error('No se pudieron leer las observaciones.', 500);
    }

    responder_json([
        'ok' => true,
        'total' => count($lista),
        'observaciones' => $lista,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados, 'periodos' => $periodos],
    ]);
}

/* ==================== guardar (POST) ==================== */
if ($accion === 'guardar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = obs_leer_json();
    $alumnos = $datos['alumnos'] ?? null;

    try {
        $ins = $pdo->prepare(
            'INSERT INTO observaciones (fecha, periodo, nivel, grado, nombre, apellidos, tipo, observacion)
             VALUES (:fecha, :periodo, :nivel, :grado, :nombre, :apellidos, :tipo, :observacion)'
        );

        if (is_array($alumnos) && count($alumnos)) {
            /* Lote para un grupo (V 2.15): la misma observación para
               varios alumnos. No falla por completo si un alumno falla:
               se anota en `errores` y se sigue con los demás. */
            $guardadas = 0;
            $errores = [];
            foreach ($alumnos as $a) {
                $d = $datos;
                $d['nombre'] = $a['nombre'] ?? '';
                $d['apellidos'] = $a['apellidos'] ?? '';
                try {
                    $v = obs_validar($pdo, $d);
                    $ins->execute([
                        ':fecha' => $v['fecha'], ':periodo' => $v['periodo'],
                        ':nivel' => $v['nivel'], ':grado' => $v['grado'],
                        ':nombre' => $v['nombre'], ':apellidos' => $v['apellidos'],
                        ':tipo' => $v['tipo'], ':observacion' => $v['observacion'],
                    ]);
                    $guardadas++;
                } catch (Exception $e) {
                    $errores[] = trim(($a['nombre'] ?? '') . ' ' . ($a['apellidos'] ?? ''))
                        . ': ' . $e->getMessage();
                }
            }
            responder_json(['ok' => true, 'guardadas' => $guardadas, 'errores' => $errores]);
        }

        /* Una sola observación. */
        $v = obs_validar($pdo, $datos);
        $ins->execute([
            ':fecha' => $v['fecha'], ':periodo' => $v['periodo'],
            ':nivel' => $v['nivel'], ':grado' => $v['grado'],
            ':nombre' => $v['nombre'], ':apellidos' => $v['apellidos'],
            ':tipo' => $v['tipo'], ':observacion' => $v['observacion'],
        ]);
    } catch (PDOException $e) {
        /* Error de base de datos: mensaje genérico (no exponer el SQL). */
        responder_error('No se pudo guardar la observación.', 500);
    } catch (Exception $e) {
        /* Error de validación: el mensaje es el de obs_validar. */
        responder_error($e->getMessage(), 400);
    }

    responder_json(['ok' => true, 'guardadas' => 1, 'errores' => []]);
}

/* ==================== editar (POST, Fase 18) ==================== */
/* Actualiza SOLO fecha, tipo y texto de una observación existente
   (mismo id, sin crear fila nueva). El alumno, el nivel, el grado y
   el periodo NO se tocan. Validación: el id debe existir, la fecha
   debe ser válida, el tipo debe ser uno de los tres y el texto no
   puede quedar vacío (máximo 1000 caracteres, como al guardar). */
if ($accion === 'editar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = obs_leer_json();
    $id = (int)($datos['id'] ?? 0);
    $fecha = trim((string)($datos['fecha'] ?? ''));
    $tipo = trim((string)($datos['tipo'] ?? ''));
    $observacion = trim((string)($datos['observacion'] ?? ''));
    if ($id <= 0) responder_error('Falta la observación a editar.', 400);
    if (!obs_fecha_valida($fecha)) responder_error('Elige una fecha válida (aaaa-mm-dd).', 400);
    if (!in_array($tipo, $TIPOS, true)) {
        responder_error('Elige el tipo de observación (Comportamiento, Académico u Otro).', 400);
    }
    if ($observacion === '') responder_error('Escribe la observación.', 400);
    $largoObs = function_exists('mb_strlen') ? mb_strlen($observacion) : strlen($observacion);
    if ($largoObs > 1000) {
        responder_error('La observación es muy larga (máximo 1000 caracteres).', 400);
    }

    try {
        $upd = $pdo->prepare(
            'UPDATE observaciones
             SET fecha = :fecha, tipo = :tipo, observacion = :observacion
             WHERE id = :id'
        );
        $upd->execute([
            ':fecha' => $fecha, ':tipo' => $tipo,
            ':observacion' => $observacion, ':id' => $id,
        ]);
        if ($upd->rowCount() === 0) {
            responder_error('Esa observación ya no existe en el registro.', 404);
        }
    } catch (Exception $e) {
        responder_error('No se pudo guardar los cambios.', 500);
    }

    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== eliminar (DESACTIVADA, Fase 18) ==================== */
/* Las observaciones se editan, no se borran: el botón de eliminar era
   peligroso y Josué pidió quitarlo (8 dic 2026). Cualquier llamada a
   esta acción —por cualquier método— devuelve HTTP 405, sin tocar la
   base de datos. No queda ningún camino para borrar una observación
   desde la app. */
if ($accion === 'eliminar') {
    responder_error('La eliminación de observaciones está desactivada.', 405);
}

/* ==================== alumno (GET) ==================== */
if ($accion === 'alumno' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nombre = trim((string)($_GET['nombre'] ?? ''));
    $apellidos = trim((string)($_GET['apellidos'] ?? ''));
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    if ($nombre === '' || $nivel === '' || $grado === '') {
        responder_error('Falta el alumno, el nivel o el grado.', 400);
    }

    try {
        $sql = 'SELECT id, DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, periodo,
                nivel, grado, nombre, apellidos, tipo, observacion
                FROM observaciones
                WHERE nivel = :nivel AND grado = :grado
                AND nombre = :nombre AND apellidos = :apellidos';
        $params = [
            ':nivel' => $nivel, ':grado' => $grado,
            ':nombre' => $nombre, ':apellidos' => $apellidos,
        ];
        if ($periodo !== '') { $sql .= ' AND periodo = :periodo'; $params[':periodo'] = $periodo; }
        $sql .= ' ORDER BY fecha ASC, id ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $lista = $stmt->fetchAll();
    } catch (Exception $e) {
        responder_error('No se pudieron leer las observaciones del alumno.', 500);
    }

    responder_json(['ok' => true, 'total' => count($lista), 'observaciones' => $lista]);
}

responder_error('Acción no válida.', 400);

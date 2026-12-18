<?php
/* =========================================================================
   api/horarios.php — Gestión Escolar V 3.0 (Fase 2)
   Horarios de clase (solo lectura en esta fase).

   Equivalente en PHP a apiObtenerHorarios de HorariosService.js (V 2.10):
   los 27 horarios de la tabla `horarios`, ordenados por día (Lunes a
   Viernes) y por hora de inicio. La clase activa / próxima clase ya la
   calcula api/inicio.php (Fase 1); este endpoint solo lista.

   En la Fase 2 no se crean, editan ni eliminan horarios (los 27 ya
   están sembrados desde la Fase 0). Si hace falta editarlos, se agrega
   en una fase posterior (el original tiene apiGuardarHorario,
   apiActualizarHorario y apiEliminarHorario).

   Acciones (?accion=...), todas con sesión (exigir_login):
   - listar (GET): ?dia (Lunes..Viernes) ?profesor. Devuelve
     {ok, total, horarios: [{id, dia, inicio, fin, profesor, nivel,
     grupo}], dias, profesores}.
   - guardar     (POST, master): {dia, inicio, fin, profesor, nivel,
     grupo} — crea un horario.
   - actualizar  (POST, master): {id, dia, inicio, fin, profesor,
     nivel, grupo} — actualiza un horario por su id.
   - eliminar    (POST, master): {id} — borra solo ese horario.
   Solo con consultas preparadas (sin concatenar valores en el SQL).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

$DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];
$NIVELES = ['Preescolar', 'Primaria', 'Secundaria', 'Bachillerato'];
$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

/* Normaliza una hora a "HH:MM" (24 h). Acepta "07:30" o "7:30".
   Devuelve '' si no se puede interpretar. Igual que horHoraTexto_
   en HorariosService.js. */
function hor_hora_texto_($v) {
    $s = trim((string)$v);
    if (!preg_match('/^(\d{1,2}):(\d{2})/', $s, $m)) return '';
    $h = (int)$m[1];
    $min = (int)$m[2];
    if ($h < 0 || $h > 23 || $min < 0 || $min > 59) return '';
    return ($h < 10 ? '0' : '') . $h . ':' . ($min < 10 ? '0' : '') . $min;
}

/* Valida los datos de un horario (nuevo o actualizado). Devuelve el
   objeto normalizado o LANZA una Exception con el mensaje. Igual que
   horValidarDatos_ en HorariosService.js. */
function hor_validar_($datos) {
    $dia = trim((string)($datos['dia'] ?? ''));
    $inicio = hor_hora_texto_($datos['inicio'] ?? '');
    $fin = hor_hora_texto_($datos['fin'] ?? '');
    $profesor = trim((string)($datos['profesor'] ?? ''));
    $nivel = trim((string)($datos['nivel'] ?? ''));
    $grupo = trim((string)($datos['grupo'] ?? ''));
    if (!in_array($dia, $GLOBALS['DIAS'], true)) {
        throw new Exception('Elige un día (Lunes a Viernes).');
    }
    if ($inicio === '') throw new Exception('La hora de inicio no es válida (usa formato 24 h, p. ej. 07:30).');
    if ($fin === '') throw new Exception('La hora de fin no es válida (usa formato 24 h, p. ej. 08:20).');
    if ($fin <= $inicio) throw new Exception('La hora de fin debe ser posterior a la hora de inicio.');
    if ($profesor === '') throw new Exception('Elige o escribe el profesor.');
    $largoProf = function_exists('mb_strlen') ? mb_strlen($profesor) : strlen($profesor);
    if ($largoProf > 50) throw new Exception('El nombre del profesor es muy largo (máximo 50 caracteres).');
    if (!in_array($nivel, $GLOBALS['NIVELES'], true)) {
        throw new Exception('Elige el nivel (Preescolar, Primaria, Secundaria o Bachillerato).');
    }
    if ($grupo === '') throw new Exception('Escribe el grupo.');
    $largoGrupo = function_exists('mb_strlen') ? mb_strlen($grupo) : strlen($grupo);
    if ($largoGrupo > 30) throw new Exception('El grupo es muy largo (máximo 30 caracteres).');
    return ['dia' => $dia, 'inicio' => $inicio, 'fin' => $fin, 'profesor' => $profesor, 'nivel' => $nivel, 'grupo' => $grupo];
}

function hor_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* ==================== listar (GET) ==================== */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $dia = trim((string)($_GET['dia'] ?? ''));
    $profesor = trim((string)($_GET['profesor'] ?? ''));

    try {
        $sql = "SELECT id, dia,
                TIME_FORMAT(hora_inicio, '%H:%i') AS inicio,
                TIME_FORMAT(hora_fin, '%H:%i') AS fin,
                profesor, nivel, grupo FROM horarios";
        $cond = [];
        $params = [];
        if ($dia !== '') { $cond[] = 'dia = :dia'; $params[':dia'] = $dia; }
        if ($profesor !== '') { $cond[] = 'profesor = :profesor'; $params[':profesor'] = $profesor; }
        if ($cond) $sql .= ' WHERE ' . implode(' AND ', $cond);
        $sql .= " ORDER BY FIELD(dia, 'Lunes','Martes','Miércoles','Jueves','Viernes'), hora_inicio";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $horarios = $stmt->fetchAll();

        $dias = $pdo->query(
            "SELECT DISTINCT dia FROM horarios
             ORDER BY FIELD(dia, 'Lunes','Martes','Miércoles','Jueves','Viernes')"
        )->fetchAll(PDO::FETCH_COLUMN);
        $profesores = $pdo->query('SELECT DISTINCT profesor FROM horarios ORDER BY profesor')
            ->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        responder_error('No se pudieron leer los horarios.', 500);
    }

    responder_json([
        'ok' => true,
        'total' => count($horarios),
        'horarios' => $horarios,
        'filtros' => ['dias' => $dias, 'profesores' => $profesores],
    ]);
}

/* ==================== guardar (POST, master) ==================== */
if ($accion === 'guardar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_login(true);
    $datos = hor_leer_json();
    try {
        $d = hor_validar_($datos);
        $ins = $pdo->prepare(
            'INSERT INTO horarios (dia, hora_inicio, hora_fin, profesor, nivel, grupo)
             VALUES (:dia, :inicio, :fin, :profesor, :nivel, :grupo)'
        );
        $ins->execute([
            ':dia' => $d['dia'], ':inicio' => $d['inicio'], ':fin' => $d['fin'],
            ':profesor' => $d['profesor'], ':nivel' => $d['nivel'], ':grupo' => $d['grupo'],
        ]);
        $id = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        responder_error('No se pudo guardar el horario.', 500);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== actualizar (POST, master) ==================== */
if ($accion === 'actualizar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_login(true);
    $datos = hor_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta el horario a actualizar.', 400);
    try {
        $d = hor_validar_($datos);
        $upd = $pdo->prepare(
            'UPDATE horarios SET dia = :dia, hora_inicio = :inicio, hora_fin = :fin,
             profesor = :profesor, nivel = :nivel, grupo = :grupo WHERE id = :id'
        );
        $upd->execute([
            ':dia' => $d['dia'], ':inicio' => $d['inicio'], ':fin' => $d['fin'],
            ':profesor' => $d['profesor'], ':nivel' => $d['nivel'], ':grupo' => $d['grupo'],
            ':id' => $id,
        ]);
        if ($upd->rowCount() === 0) {
            /* Puede ser que no existía o que los datos eran iguales. */
            $existe = $pdo->prepare('SELECT COUNT(*) FROM horarios WHERE id = :id');
            $existe->execute([':id' => $id]);
            if ((int)$existe->fetchColumn() === 0) {
                responder_error('Ese horario ya no existe en el registro.', 404);
            }
        }
    } catch (PDOException $e) {
        responder_error('No se pudo actualizar el horario.', 500);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true]);
}

/* ==================== eliminar (POST, master) ==================== */
if ($accion === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_login(true);
    $datos = hor_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Falta el horario a eliminar.', 400);
    try {
        $del = $pdo->prepare('DELETE FROM horarios WHERE id = :id');
        $del->execute([':id' => $id]);
        if ($del->rowCount() === 0) {
            responder_error('Ese horario ya no existe en el registro.', 404);
        }
    } catch (Exception $e) {
        responder_error('No se pudo eliminar el horario.', 500);
    }
    responder_json(['ok' => true]);
}

responder_error('Acción no válida.', 400);

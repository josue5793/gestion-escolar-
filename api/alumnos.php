<?php
/* =========================================================================
   api/alumnos.php — Gestión Escolar V 3.1 (Fase 1 + Fase 16 + Fase 17)
   Alumnos del roster: lista, alta, cambio de grupo, baja y reactivación.

   GET (sin accion, o accion=listar): lista los alumnos con filtros
   opcionales ?nivel=Primaria&grado=3° A. Por defecto SOLO los activos
   (Fase 17); con ?incluir_baja=1 se muestran también los dados de
   baja. Devuelve {ok, total, total_baja, alumnos: [{id, nombre,
   apellidos, nivel, grado, activo}], filtros: {niveles: [...],
   grados: [...]}}. Los grados del filtro son solo los del nivel
   elegido (Fase 3, filtro por grado). Si un filtro no coincide con
   nada, la lista sale vacía (total 0), no es un error. Los valores
   distintos de nivel/grado NO se filtran por activo: describen los
   grupos que existen; si un grupo entero quedara de baja, seguiría
   apareciendo en los filtros para poder encontrar a sus alumnos con
   «Mostrar dados de baja».

   POST ?accion=agregar (cualquier usuario con sesión): da de alta un
   alumno con {nombre, apellidos, nivel, grado}. Valida en el servidor
   (el frente valida también, pero nunca se confía en él): los cuatro
   campos son obligatorios; duplicado activo (misma combinación nombre
   + apellidos + nivel + grado, la clave única uk_alumno) → error claro
   sin borrar lo capturado en el frente. Si el duplicado existe pero
   está DADO DE BAJA (Fase 17), NO se crea un segundo registro: se
   responde 409 con existe_de_baja=true y el alumno, para que el
   frente ofrezca reactivarlo. Devuelve el alumno creado.

   POST ?accion=cambiar_grupo (cualquier usuario con sesión): mueve un
   alumno a otro nivel y/o grado con {id, nombre, apellidos, nivel,
   grado}. La base de datos NO tiene claves foráneas y las tablas
   calificaciones, asistencia y observaciones guardan nivel/grado +
   nombre/apellidos como datos propios (no apuntan al id del alumno):
   si solo se cambiara la fila de alumnos, su historia quedaría bajo
   el grupo viejo y el alumno «desaparecería» de sus calificaciones.
   Por eso el cambio de grupo mueve TAMBIÉN sus filas de esas tres
   tablas (mismo nombre+apellidos, nivel/grado viejo → nuevo), en una
   sola transacción, y devuelve cuántas filas se movieron en cada
   tabla. Si alguna tabla no tiene filas del alumno, no es error
   (cero). El nombre y los apellidos del cuerpo deben ser los del
   alumno (el frente los manda desde la fila); el cambio de grupo
   NUNCA cambia el nombre. Funciona igual para un alumno activo que
   para uno de baja (Fase 17). No hay borrado de alumnos en esta fase.

   POST ?accion=dar_baja (cualquier usuario con sesión): desactiva un
   alumno con {id}. La baja es una DESACTIVACIÓN, no un borrado
   (Fase 17): el alumno deja de aparecer en las listas (Alumnos,
   Asistencia, Calificaciones, Reportes, Observaciones y el
   emparejamiento del sync de Classroom), pero su historia
   (calificaciones, asistencia y observaciones) se conserva intacta y
   se puede reactivar. Rechaza sin tocar nada si el alumno no existe
   o ya está de baja.

   POST ?accion=reactivar (cualquier usuario con sesión): vuelve a
   activar un alumno dado de baja con {id}. Vuelve a aparecer en
   todas las listas. Rechaza sin tocar nada si el alumno no existe o
   ya está activo.

   POST ?accion=editar (cualquier usuario con sesión, Fase 40):
   corrige el nombre y/o los apellidos de un alumno con {id, nombre,
   apellidos} (el nivel y el grado NO cambian aquí; para eso está
   cambiar_grupo). Nació de un alumno importado de Classroom con todo
   su nombre en el campo de nombres y los apellidos vacíos: la
   asistencia no se podía guardar («Falta el nombre de un alumno.») y
   no había forma de corregirlo desde la interfaz. Valida con
   alu_validar_datos_() (no vacíos, largos) y rechaza duplicado en el
   mismo nivel/grado con alu_existe_() (excepto el propio id). En UNA
   sola transacción actualiza `alumnos` Y las tres tablas que guardan
   nombre/apellidos como datos propios (calificaciones, asistencia y
   observaciones, la misma lista de cambiar_grupo), buscando por
   nombre+apellidos+nivel+grado VIEJOS (incluidos apellidos vacíos),
   para que la historia siga al alumno tras corregir su nombre.
   Nada se borra. Las demás tablas (cuentas_alumno, archivos_alumno,
   carpetas_alumno, mensajes, chat_grupo_mensajes, presencia_alumnos,
   tareas_entregas, tareas_comentarios, promociones) apuntan al id
   del alumno, así que no necesitan tocarse. Devuelve el alumno
   actualizado, el nombre anterior y cuántas filas de historia se
   actualizaron en cada tabla. Funciona igual para un alumno activo
   que para uno de baja.

   Solo con consultas preparadas (sin concatenar valores en el SQL).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

$accion = trim((string)($_GET['accion'] ?? ''));

/* Cualquier usuario con sesión (master o usuario normal): Josué entra
   muchas veces como josuehl2 (rol usuario) y debe poder dar de alta
   alumnos. NO se restringe a master. */
exigir_login();

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Columna `activo` (Fase 17): se agrega si falta (mismo patrón que
   pla_asegurar_columnas_mensual_() de la Fase 7: SHOW COLUMNS
   primero, sin tumbar la petición si falla). Todos los alumnos
   existentes quedan activo=1 (DEFAULT 1); nada se borra ni se
   modifica. Cada endpoint que lee `alumnos` con activo=1 asegura la
   columna por su cuenta, para que el primer acceso después de subir
   no falle aunque no haya pasado antes por este archivo. */
function alu_asegurar_activo_($pdo) {
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM alumnos LIKE "activo"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE alumnos ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1 AFTER grado');
        }
    } catch (Exception $e) {
        /* Si no se puede agregar, se sigue sin la columna; las
           consultas con activo=1 fallarán con error visible (no se
           oculta). En la práctica el ALTER funciona con el usuario
           de la app (así se agregaron las 16 columnas de la Fase 7). */
    }
}
alu_asegurar_activo_($pdo);

/* Lee el cuerpo JSON (solo para POST). */
function alu_leer_json() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/* Valida nombre/apellidos/nivel/grado de un alumno (alta y cambio de
   grupo): obligatorios y dentro de los VARCHAR de la tabla alumnos
   (nombre 100, apellidos 100, nivel 30, grado 30). Devuelve los
   valores recortados o responde el error y termina. */
function alu_validar_datos_($nombre, $apellidos, $nivel, $grado) {
    $nombre = trim((string)$nombre);
    $apellidos = trim((string)$apellidos);
    $nivel = trim((string)$nivel);
    $grado = trim((string)$grado);
    if ($nombre === '' || $apellidos === '' || $nivel === '' || $grado === '') {
        responder_error('Faltan datos: escribe el nombre, los apellidos, el nivel y el grado.', 400);
    }
    if (strlen($nombre) > 100) {
        responder_error('El nombre es muy largo (máximo 100 caracteres).', 400);
    }
    if (strlen($apellidos) > 100) {
        responder_error('Los apellidos son muy largos (máximo 100 caracteres).', 400);
    }
    if (strlen($nivel) > 30) {
        responder_error('El nivel es muy largo (máximo 30 caracteres).', 400);
    }
    if (strlen($grado) > 30) {
        responder_error('El grado es muy largo (máximo 30 caracteres).', 400);
    }
    return [$nombre, $apellidos, $nivel, $grado];
}

/* ¿Ya existe un alumno con esa combinación? La collation
   utf8mb4_unicode_ci es insensible a mayúsculas, igual que la clave
   única uk_alumno (nombre, apellidos, nivel, grado). */
function alu_existe_($pdo, $nombre, $apellidos, $nivel, $grado, $exceptoId = null) {
    $sql = 'SELECT id FROM alumnos
            WHERE nombre = :nombre AND apellidos = :apellidos
            AND nivel = :nivel AND grado = :grado LIMIT 1';
    $params = [
        ':nombre' => $nombre, ':apellidos' => $apellidos,
        ':nivel' => $nivel, ':grado' => $grado,
    ];
    if ($exceptoId !== null) {
        $sql = 'SELECT id FROM alumnos
                WHERE nombre = :nombre AND apellidos = :apellidos
                AND nivel = :nivel AND grado = :grado AND id <> :id LIMIT 1';
        $params[':id'] = $exceptoId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() !== false;
}

/* Busca la fila exacta por la combinación única (para el alta:
   distingue si el duplicado está activo o dado de baja). Devuelve
   la fila o false. */
function alu_buscar_($pdo, $nombre, $apellidos, $nivel, $grado) {
    $stmt = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado, activo FROM alumnos
         WHERE nombre = :nombre AND apellidos = :apellidos
         AND nivel = :nivel AND grado = :grado LIMIT 1'
    );
    $stmt->execute([
        ':nombre' => $nombre, ':apellidos' => $apellidos,
        ':nivel' => $nivel, ':grado' => $grado,
    ]);
    $fila = $stmt->fetch();
    return $fila === false ? false : $fila;
}

/* ==================== listar (GET) ==================== */
if ($accion === '' || $accion === 'listar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        responder_error('Método no permitido.', 405);
    }
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    /* Fase 17: por defecto solo activos; con incluir_baja=1 se
       muestran también los dados de baja. */
    $incluirBaja = trim((string)($_GET['incluir_baja'] ?? '')) === '1';

    try {
        $sql = 'SELECT id, nombre, apellidos, nivel, grado, activo FROM alumnos';
        $condiciones = [];
        $params = [];
        if (!$incluirBaja) $condiciones[] = 'activo = 1';
        if ($nivel !== '') { $condiciones[] = 'nivel = :nivel'; $params[':nivel'] = $nivel; }
        if ($grado !== '') { $condiciones[] = 'grado = :grado'; $params[':grado'] = $grado; }
        if ($condiciones) $sql .= ' WHERE ' . implode(' AND ', $condiciones);
        $sql .= ' ORDER BY nivel, grado, apellidos, nombre';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $alumnos = $stmt->fetchAll();

        /* Cuántos dados de baja hay con los mismos filtros de
           nivel/grado (para avisar en el frente aunque estén
           ocultos). */
        $totalBaja = 0;
        $sqlB = 'SELECT COUNT(*) FROM alumnos WHERE activo = 0';
        $paramsB = [];
        if ($nivel !== '') { $sqlB .= ' AND nivel = :nivel'; $paramsB[':nivel'] = $nivel; }
        if ($grado !== '') { $sqlB .= ' AND grado = :grado'; $paramsB[':grado'] = $grado; }
        $stmtB = $pdo->prepare($sqlB);
        $stmtB->execute($paramsB);
        $totalBaja = (int)$stmtB->fetchColumn();

        /* Valores distintos para los filtros del frente.
           Grados solo del nivel elegido (si hay nivel); sin nivel, todos.
           Antes devolvía todos los grados mezclados y una combinación
           inválida (ej. Secundaria + 4°) daba lista vacía. */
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
    } catch (Exception $e) {
        responder_error('No se pudo leer la lista de alumnos.', 500);
    }

    responder_json([
        'ok' => true,
        'total' => count($alumnos),
        'total_baja' => $totalBaja,
        'alumnos' => $alumnos,
        'filtros' => ['niveles' => $niveles, 'grados' => $grados],
    ]);
}

/* ==================== agregar (POST) ==================== */
if ($accion === 'agregar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    list($nombre, $apellidos, $nivel, $grado) = alu_validar_datos_(
        $datos['nombre'] ?? '', $datos['apellidos'] ?? '',
        $datos['nivel'] ?? '', $datos['grado'] ?? ''
    );

    try {
        $existente = alu_buscar_($pdo, $nombre, $apellidos, $nivel, $grado);
        if ($existente) {
            if ((int)$existente['activo'] === 0) {
                /* Fase 17: el alumno exacto existe pero está dado de
                   baja. NO se crea un duplicado (la clave única lo
                   impediría); se devuelve el alumno para que el
                   frente ofrezca reactivarlo. responder_json directo
                   (responder_error no admite campos extra). */
                responder_json([
                    'ok' => false,
                    'error' => 'Ese alumno ya existe pero está dado de baja en ese nivel y grado. Puedes reactivarlo en vez de agregarlo de nuevo.',
                    'existe_de_baja' => true,
                    'alumno' => [
                        'id' => (int)$existente['id'],
                        'nombre' => $existente['nombre'],
                        'apellidos' => $existente['apellidos'],
                        'nivel' => $existente['nivel'],
                        'grado' => $existente['grado'],
                        'activo' => 0,
                    ],
                ], 409);
            }
            responder_error('Ya existe un alumno con ese nombre y apellidos en ese nivel y grado.', 409);
        }
        $stmt = $pdo->prepare(
            'INSERT INTO alumnos (nombre, apellidos, nivel, grado, activo)
             VALUES (:nombre, :apellidos, :nivel, :grado, 1)'
        );
        $stmt->execute([
            ':nombre' => $nombre, ':apellidos' => $apellidos,
            ':nivel' => $nivel, ':grado' => $grado,
        ]);
        $id = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        /* 23000 = clave única uk_alumno (carrera con otro alta igual). */
        if ($e->getCode() === '23000') {
            responder_error('Ya existe un alumno con ese nombre y apellidos en ese nivel y grado.', 409);
        }
        responder_error('No se pudo agregar el alumno.', 500);
    } catch (Exception $e) {
        responder_error('No se pudo agregar el alumno.', 500);
    }

    responder_json(['ok' => true, 'alumno' => [
        'id' => $id, 'nombre' => $nombre, 'apellidos' => $apellidos,
        'nivel' => $nivel, 'grado' => $grado, 'activo' => 1,
    ]]);
}

/* ==================== cambiar_grupo (POST) ==================== */
if ($accion === 'cambiar_grupo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) {
        responder_error('Falta el alumno a cambiar de grupo.', 400);
    }
    list($nombreCuerpo, $apellidosCuerpo, $nivelNuevo, $gradoNuevo) = alu_validar_datos_(
        $datos['nombre'] ?? '', $datos['apellidos'] ?? '',
        $datos['nivel'] ?? '', $datos['grado'] ?? ''
    );
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado, activo FROM alumnos WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $alumno = $stmt->fetch();
        if (!$alumno) {
            responder_error('Ese alumno ya no existe.', 404);
        }
        /* El nombre del cuerpo debe coincidir con el de la fila (si no,
           alguien mandó datos de otro alumno: no se toca nada). */
        if (strcasecmp(trim((string)$alumno['nombre']), $nombreCuerpo) !== 0
            || strcasecmp(trim((string)$alumno['apellidos']), $apellidosCuerpo) !== 0) {
            responder_error('Los datos del alumno no coinciden. Recarga la lista e inténtalo de nuevo.', 400);
        }
        $nombre = (string)$alumno['nombre'];
        $apellidos = (string)$alumno['apellidos'];
        $nivelViejo = (string)$alumno['nivel'];
        $gradoViejo = (string)$alumno['grado'];
        if ($nivelNuevo === $nivelViejo && $gradoNuevo === $gradoViejo) {
            responder_error('El alumno ya está en ese nivel y grado.', 400);
        }
        /* El grupo destino no debe tener ya a otro alumno con el mismo
           nombre y apellidos (la clave única lo impediría). */
        if (alu_existe_($pdo, $nombre, $apellidos, $nivelNuevo, $gradoNuevo, $id)) {
            responder_error('Ya existe un alumno con ese nombre y apellidos en ese nivel y grado.', 409);
        }

        /* Una sola transacción: la fila del alumno y TODA su historia
           (calificaciones, asistencia, observaciones) cambian de grupo
           juntas o no cambia nada. */
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'UPDATE alumnos SET nivel = :nivel, grado = :grado WHERE id = :id'
        );
        $stmt->execute([':nivel' => $nivelNuevo, ':grado' => $gradoNuevo, ':id' => $id]);

        $movidos = ['calificaciones' => 0, 'asistencia' => 0, 'observaciones' => 0];
        /* Los nombres de tabla vienen de esta lista fija, nunca del
           usuario; solo los valores van por parámetros preparados. */
        foreach (['calificaciones', 'asistencia', 'observaciones'] as $tabla) {
            $stmt = $pdo->prepare(
                'UPDATE ' . $tabla . ' SET nivel = :nivelNuevo, grado = :gradoNuevo
                 WHERE nombre = :nombre AND apellidos = :apellidos
                 AND nivel = :nivelViejo AND grado = :gradoViejo'
            );
            $stmt->execute([
                ':nivelNuevo' => $nivelNuevo, ':gradoNuevo' => $gradoNuevo,
                ':nombre' => $nombre, ':apellidos' => $apellidos,
                ':nivelViejo' => $nivelViejo, ':gradoViejo' => $gradoViejo,
            ]);
            $movidos[$tabla] = $stmt->rowCount();
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23000') {
            responder_error('Ya existe un alumno con ese nombre y apellidos en ese nivel y grado.', 409);
        }
        responder_error('No se pudo cambiar el grupo del alumno.', 500);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo cambiar el grupo del alumno.', 500);
    }

    responder_json(['ok' => true, 'alumno' => [
        'id' => (int)$alumno['id'], 'nombre' => $nombre, 'apellidos' => $apellidos,
        'nivel' => $nivelNuevo, 'grado' => $gradoNuevo,
        'activo' => (int)$alumno['activo'],
    ], 'anterior' => [
        'nivel' => $nivelViejo, 'grado' => $gradoViejo,
    ], 'movidos' => $movidos]);
}

/* ==================== editar (POST, Fase 40) ==================== */
/* Corrige nombre y/o apellidos (p. ej. el alumno importado de
   Classroom con todo el nombre en el campo de nombres y apellidos
   vacíos, que bloqueaba el guardado de asistencia). El nivel y el
   grado no cambian. Una sola transacción: la fila del alumno y TODA
   su historia por nombre (calificaciones, asistencia, observaciones,
   la misma lista de cambiar_grupo) se actualizan juntas o no cambia
   nada. Las tablas por alumno_id (cuentas, archivos, mensajes,
   tareas, promociones…) no se tocan: ya apuntan al id. */
if ($accion === 'editar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) {
        responder_error('Falta el alumno a editar.', 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado, activo FROM alumnos WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $alumno = $stmt->fetch();
        if (!$alumno) {
            responder_error('Ese alumno ya no existe.', 404);
        }
        $nombreViejo = (string)$alumno['nombre'];
        $apellidosViejo = (string)$alumno['apellidos'];
        $nivel = (string)$alumno['nivel'];
        $grado = (string)$alumno['grado'];
        /* Mismas validaciones que el alta (no vacíos, largos); el
           nivel y el grado son los actuales del alumno. */
        list($nombreNuevo, $apellidosNuevo) = alu_validar_datos_(
            $datos['nombre'] ?? '', $datos['apellidos'] ?? '', $nivel, $grado
        );
        if ($nombreNuevo === trim($nombreViejo) && $apellidosNuevo === trim($apellidosViejo)) {
            responder_error('No cambiaste el nombre ni los apellidos.', 400);
        }
        /* Otro alumno del mismo grupo no debe tener ya ese nombre y
           apellidos (la clave única uk_alumno lo impediría). */
        if (alu_existe_($pdo, $nombreNuevo, $apellidosNuevo, $nivel, $grado, $id)) {
            responder_error('Ya existe un alumno con ese nombre y apellidos en ese nivel y grado.', 409);
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'UPDATE alumnos SET nombre = :nombre, apellidos = :apellidos WHERE id = :id'
        );
        $stmt->execute([
            ':nombre' => $nombreNuevo, ':apellidos' => $apellidosNuevo, ':id' => $id,
        ]);

        $actualizados = ['calificaciones' => 0, 'asistencia' => 0, 'observaciones' => 0];
        /* Los nombres de tabla vienen de esta lista fija, nunca del
           usuario; solo los valores van por parámetros preparados.
           La coincidencia es por nombre+apellidos+nivel+grado viejos
           (apellidos vacíos incluidos: es justo el caso a corregir). */
        foreach (['calificaciones', 'asistencia', 'observaciones'] as $tabla) {
            $stmt = $pdo->prepare(
                'UPDATE ' . $tabla . ' SET nombre = :nombreNuevo, apellidos = :apellidosNuevo
                 WHERE nombre = :nombreViejo AND apellidos = :apellidosViejo
                 AND nivel = :nivel AND grado = :grado'
            );
            $stmt->execute([
                ':nombreNuevo' => $nombreNuevo, ':apellidosNuevo' => $apellidosNuevo,
                ':nombreViejo' => $nombreViejo, ':apellidosViejo' => $apellidosViejo,
                ':nivel' => $nivel, ':grado' => $grado,
            ]);
            $actualizados[$tabla] = $stmt->rowCount();
        }
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23000') {
            responder_error('Ya existe un alumno con ese nombre y apellidos en ese nivel y grado.', 409);
        }
        responder_error('No se pudo editar el alumno.', 500);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo editar el alumno.', 500);
    }

    responder_json(['ok' => true, 'alumno' => [
        'id' => (int)$alumno['id'], 'nombre' => $nombreNuevo, 'apellidos' => $apellidosNuevo,
        'nivel' => $nivel, 'grado' => $grado,
        'activo' => (int)$alumno['activo'],
    ], 'anterior' => [
        'nombre' => $nombreViejo, 'apellidos' => $apellidosViejo,
    ], 'actualizados' => $actualizados]);
}

/* ==================== dar_baja / reactivar (POST, Fase 17) ==================== */
/* La baja es una desactivación, NO un borrado: solo cambia activo.
   No se toca ninguna otra tabla (la historia queda intacta donde
   está). Cualquier usuario con sesión, igual que agregar y
   cambiar_grupo. */
if (($accion === 'dar_baja' || $accion === 'reactivar')
    && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = alu_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) {
        responder_error('Falta el alumno.', 400);
    }
    $aBaja = ($accion === 'dar_baja');
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado, activo FROM alumnos WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $alumno = $stmt->fetch();
        if (!$alumno) {
            responder_error('Ese alumno ya no existe.', 404);
        }
        $activoActual = (int)$alumno['activo'];
        if ($aBaja && $activoActual === 0) {
            responder_error('Ese alumno ya está dado de baja.', 400);
        }
        if (!$aBaja && $activoActual === 1) {
            responder_error('Ese alumno ya está activo.', 400);
        }
        $stmt = $pdo->prepare(
            'UPDATE alumnos SET activo = :activo WHERE id = :id'
        );
        $stmt->execute([':activo' => $aBaja ? 0 : 1, ':id' => $id]);
    } catch (Exception $e) {
        responder_error($aBaja ? 'No se pudo dar de baja al alumno.'
                               : 'No se pudo reactivar al alumno.', 500);
    }

    responder_json(['ok' => true, 'alumno' => [
        'id' => (int)$alumno['id'], 'nombre' => $alumno['nombre'],
        'apellidos' => $alumno['apellidos'], 'nivel' => $alumno['nivel'],
        'grado' => $alumno['grado'], 'activo' => $aBaja ? 0 : 1,
    ]]);
}

responder_error('Acción no válida.', 400);

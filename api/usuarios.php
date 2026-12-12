<?php
/* =========================================================================
   api/usuarios.php — Gestión Escolar V 3.1 (Fase 12, Usuarios;
   Fase 12b, eliminar usuario)
   Agregar usuarios nuevos desde Configuración, SOLO PARA MASTER.

   Acciones (?accion=...):
   - listar         (GET, master): los usuarios existentes (id, usuario,
     nombre, rol, activo), ordenados por usuario.
   - mi_perfil      (GET, cualquier maestro): SU propio usuario
     (id, usuario, nombre, rol, foto). Fase 28: para la tarjeta «Mi
     perfil» de Configuración y la foto de la barra de estado.
   - subir_foto     (POST multipart, cualquier maestro): sube SU propia
     foto (campo `foto`). Fase 28. No toca a ningún otro usuario.
   - quitar_foto    (POST, cualquier maestro): quita SU propia foto
     (vuelve a las iniciales). Fase 28.
   - crear          (POST, master): agrega un usuario nuevo con
     {usuario, nombre, contrasena, confirmar, rol}. El usuario debe ser
     único (sin distinguir mayúsculas, como el login) y sin espacios;
     la contraseña mínima es de 6 caracteres y debe coincidir con su
     confirmación; el rol es 'master' o 'usuario'. Se guarda activo=1.
   - cambiar_estado (POST, master): activa o desactiva un usuario con
     {id, activo}. No se puede desactivar al propio master en sesión
     ni dejar el sistema sin ningún master activo.
   - eliminar       (POST, master): borra un usuario con {id}. Nunca
     se puede eliminar a un usuario con rol 'master', ni al propio
     usuario en sesión, ni al único master activo. Borrar un usuario
     solo quita su fila de `usuarios`: ninguna otra tabla guarda a
     quién pertenece (no hay claves foráneas ni columna de creador en
     planeaciones, exámenes ni observaciones — ver esquema.sql de la
     Fase 0), así que su contenido creado queda tal cual, sin dueño.

   SEGURIDAD:
   - Exige sesión master en el servidor (exigir_login(true)) ANTES de
     hacer nada: un usuario normal (josuehl2) recibe 403 en cualquier
     acción. Ocultar la sección en el frente no basta.
   - La contraseña se guarda EXACTAMENTE como en el login (Fase 1,
     api/login.php): hash SHA-256 en hexadecimal minúsculo,
     hash('sha256', $contrasena). NUNCA se guarda ni se muestra la
     contraseña en claro, ni se devuelve el hash en ninguna respuesta
     (listar no lo selecciona; crear no lo devuelve).
   - Todas las consultas usan consultas preparadas; el usuario no
     llega nunca al SQL como texto.
   - Si el usuario ya existe, se responde un error claro (400) y el
     frente conserva lo capturado (no borra el formulario).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/foto-perfil-lib.php';

$accion = trim((string)($_GET['accion'] ?? ''));

/* Fase 28: las acciones de MI perfil (ver, subir o quitar mi propia
   foto) las usa CUALQUIER maestro (josuehl2 también), no solo el
   master: se exige sesión normal. Todo lo demás (listar, crear,
   cambiar_estado, eliminar) sigue exigiendo master, como antes. */
$ACCIONES_PROPIAS = ['mi_perfil', 'subir_foto', 'quitar_foto'];
if (in_array($accion, $ACCIONES_PROPIAS, true)) {
    $sesion = exigir_login();
} else {
    /* Solo master, antes de hacer nada. */
    $sesion = exigir_login(true);
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Fase 28: columna `foto` en `usuarios` (patrón Fase 17: SHOW
   COLUMNS). Nombre aleatorio del archivo en uploads/perfiles/,
   NULL = sin foto (iniciales). Nunca se borra nada. */
try {
    $colsFoto = $pdo->query('SHOW COLUMNS FROM usuarios LIKE "foto"')->fetchAll();
    if (!count($colsFoto)) {
        $pdo->exec('ALTER TABLE usuarios ADD COLUMN foto VARCHAR(64) NULL AFTER activo');
    }
} catch (Exception $e) {
    /* Si no se puede agregar, se sigue; las consultas con `foto`
       fallarán con error visible. */
}

/* Lee el cuerpo JSON (solo para POST). */
function usr_leer_json() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/* ¿El usuario ya existe? (sin distinguir mayúsculas, como el login). */
function usr_existe_($pdo, $usuario) {
    $stmt = $pdo->prepare(
        'SELECT id FROM usuarios WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
    );
    $stmt->execute([':u' => $usuario]);
    return $stmt->fetch() !== false;
}

/* ==================== mi_perfil (GET, cualquier maestro) ==================== */
/* Fase 28: SU propio usuario (id, usuario, nombre, rol, foto). Lo usa
   la tarjeta «Mi perfil» de Configuración y la foto de la barra de
   estado. Nunca devuelve el hash. El id es el de SU sesión: nadie
   puede pedir el perfil de otro. */
if ($accion === 'mi_perfil' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->prepare(
            'SELECT id, usuario, nombre, rol, foto FROM usuarios
             WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
        );
        $stmt->execute([':u' => (string)$sesion['usuario']]);
        $u = $stmt->fetch();
        if (!$u) {
            responder_error('Tu usuario no existe.', 404);
        }
    } catch (Exception $e) {
        responder_error('No se pudo leer tu perfil.', 500);
    }
    responder_json(['ok' => true, 'usuario' => [
        'id' => (int)$u['id'],
        'usuario' => (string)$u['usuario'],
        'nombre' => (string)$u['nombre'],
        'rol' => (string)$u['rol'],
        'foto' => !empty($u['foto']) ? foto_url_('maestro', (int)$u['id']) : null,
    ]]);
}

/* ==================== subir_foto (POST multipart, cualquier maestro) ==================== */
/* Fase 28: el maestro sube SU propia foto (campo `foto`). Solo la
   suya: el id es el de SU sesión, nunca un parámetro del cliente.
   La foto anterior se borra al guardar la nueva. */
if ($accion === 'subir_foto' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    list($errorFoto, $extFoto) = foto_validar_($_FILES['foto'] ?? null);
    if ($errorFoto !== null) {
        responder_error($errorFoto, 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, foto FROM usuarios WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
        );
        $stmt->execute([':u' => (string)$sesion['usuario']]);
        $u = $stmt->fetch();
        if (!$u) {
            responder_error('Tu usuario no existe.', 404);
        }
        $viejo = (string)($u['foto'] ?? '');
        $nuevo = foto_guardar_($_FILES['foto'], $extFoto, $viejo);
        $pdo->prepare('UPDATE usuarios SET foto = :f WHERE id = :id')
            ->execute([':f' => $nuevo, ':id' => (int)$u['id']]);
        $idUsuario = (int)$u['id'];
    } catch (Exception $e) {
        responder_error('No se pudo guardar tu foto. Inténtalo de nuevo.', 500);
    }
    responder_json(['ok' => true, 'foto' => foto_url_('maestro', $idUsuario)]);
}

/* ==================== quitar_foto (POST, cualquier maestro) ==================== */
/* Fase 28: el maestro quita SU propia foto (vuelve a las iniciales).
   Borra el archivo del disco y pone la columna en NULL. */
if ($accion === 'quitar_foto' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $stmt = $pdo->prepare(
            'SELECT id, foto FROM usuarios WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
        );
        $stmt->execute([':u' => (string)$sesion['usuario']]);
        $u = $stmt->fetch();
        if (!$u) {
            responder_error('Tu usuario no existe.', 404);
        }
        $viejo = (string)($u['foto'] ?? '');
        $pdo->prepare('UPDATE usuarios SET foto = NULL WHERE id = :id')
            ->execute([':id' => (int)$u['id']]);
        if ($viejo !== '') foto_borrar_($viejo);
    } catch (Exception $e) {
        responder_error('No se pudo quitar tu foto. Inténtalo de nuevo.', 500);
    }
    responder_json(['ok' => true, 'foto' => null]);
}

/* ==================== listar (GET, master) ==================== */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        /* NUNCA se selecciona contrasena_hash. */
        $stmt = $pdo->query(
            'SELECT id, usuario, nombre, rol, activo FROM usuarios ORDER BY usuario'
        );
        $usuarios = $stmt->fetchAll();
    } catch (Exception $e) {
        responder_error('No se pudo leer la lista de usuarios.', 500);
    }
    $salida = [];
    foreach ($usuarios as $u) {
        $salida[] = [
            'id' => (int)$u['id'],
            'usuario' => (string)$u['usuario'],
            'nombre' => (string)$u['nombre'],
            'rol' => (string)$u['rol'],
            'activo' => (int)$u['activo'] === 1,
        ];
    }
    responder_json(['ok' => true, 'total' => count($salida), 'usuarios' => $salida]);
}

/* ==================== crear (POST, master) ==================== */
if ($accion === 'crear' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = usr_leer_json();
    $usuario = trim((string)($datos['usuario'] ?? ''));
    $nombre = trim((string)($datos['nombre'] ?? ''));
    $contrasena = (string)($datos['contrasena'] ?? '');
    $confirmar = (string)($datos['confirmar'] ?? '');
    $rol = trim((string)($datos['rol'] ?? ''));

    /* Validación en el servidor (el frente valida también, pero nunca
       se confía en él): campos obligatorios, usuario sin espacios y
       con caracteres permitidos, contraseña mínima y confirmación. */
    if ($usuario === '' || $nombre === '' || $contrasena === '' || $confirmar === '') {
        responder_error('Faltan datos: escribe el usuario, el nombre y la contraseña (dos veces).', 400);
    }
    if (preg_match('/\s/', $usuario)) {
        responder_error('El usuario no puede tener espacios.', 400);
    }
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $usuario)) {
        responder_error('El usuario solo puede tener letras, números, punto, guion y guion bajo.', 400);
    }
    if (strlen($usuario) > 60) {
        responder_error('El usuario es muy largo (máximo 60 caracteres).', 400);
    }
    if (strlen($nombre) > 120) {
        responder_error('El nombre es muy largo (máximo 120 caracteres).', 400);
    }
    if (strlen($contrasena) < 6) {
        responder_error('La contraseña debe tener al menos 6 caracteres.', 400);
    }
    if ($contrasena !== $confirmar) {
        responder_error('La contraseña y su confirmación no coinciden.', 400);
    }
    if ($rol !== 'master' && $rol !== 'usuario') {
        responder_error('El rol debe ser «master» o «usuario».', 400);
    }

    try {
        if (usr_existe_($pdo, $usuario)) {
            responder_error('Ya existe un usuario con ese nombre. Elige otro usuario.', 400);
        }
        /* Mismo método que el login (Fase 1): SHA-256 hexadecimal. */
        $hash = hash('sha256', $contrasena);
        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (usuario, contrasena_hash, nombre, rol, activo)' .
            ' VALUES (:u, :h, :n, :r, 1)'
        );
        $stmt->execute([
            ':u' => $usuario,
            ':h' => $hash,
            ':n' => $nombre,
            ':r' => $rol,
        ]);
        $id = (int)$pdo->lastInsertId();
    } catch (Exception $e) {
        /* Duplicado por carrera (otro master creó el mismo usuario a la
           vez): la columna es UNIQUE, así que se informa igual. */
        if (isset($stmt) && $e->getCode() === '23000') {
            responder_error('Ya existe un usuario con ese nombre. Elige otro usuario.', 400);
        }
        responder_error('No se pudo crear el usuario.', 500);
    }
    /* La respuesta no incluye el hash ni la contraseña. */
    responder_json(['ok' => true, 'usuario' => [
        'id' => $id,
        'usuario' => $usuario,
        'nombre' => $nombre,
        'rol' => $rol,
        'activo' => true,
    ]]);
}

/* ==================== cambiar_estado (POST, master) ==================== */
if ($accion === 'cambiar_estado' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = usr_leer_json();
    $id = (int)($datos['id'] ?? 0);
    $activo = (int)($datos['activo'] ?? 0) === 1 ? 1 : 0;
    if ($id <= 0) {
        responder_error('Falta el usuario a cambiar.', 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, usuario, rol, activo FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $u = $stmt->fetch();
        if (!$u) {
            responder_error('Ese usuario no existe.', 404);
        }
        /* No desactivarse a uno mismo: el master en sesión siempre
           sigue activo. */
        if ($activo === 0 && (string)$u['usuario'] === (string)$sesion['usuario']) {
            responder_error('No puedes desactivar tu propio usuario.', 400);
        }
        /* No dejar el sistema sin ningún master activo: si el usuario
           a desactivar es master, debe quedar al menos otro master. */
        if ($activo === 0 && $u['rol'] === 'master') {
            $stmt2 = $pdo->query(
                "SELECT COUNT(*) AS n FROM usuarios WHERE rol = 'master' AND activo = 1"
            );
            $n = (int)($stmt2->fetch()['n'] ?? 0);
            if ($n <= 1) {
                responder_error('No se puede desactivar al único master activo.', 400);
            }
        }
        $stmt3 = $pdo->prepare(
            'UPDATE usuarios SET activo = :a WHERE id = :id'
        );
        $stmt3->execute([':a' => $activo, ':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo cambiar el estado del usuario.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'activo' => $activo === 1]);
}

/* ==================== eliminar (POST, master) ==================== */
/* Borra la fila del usuario. El frente pide confirmación antes de
   llamar (esta acción no se puede deshacer) y no muestra el botón
   para masters ni para el usuario en sesión, pero el servidor vuelve
   a aplicar todas las reglas: un usuario normal ni siquiera llega
   aquí (exigir_login(true) al inicio del archivo). */
if ($accion === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = usr_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) {
        responder_error('Falta el usuario a eliminar.', 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, usuario, rol, activo FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $u = $stmt->fetch();
        if (!$u) {
            responder_error('Ese usuario no existe.', 404);
        }
        /* No eliminarse a uno mismo: el master en sesión siempre
           sigue existiendo. */
        if ((string)$u['usuario'] === (string)$sesion['usuario']) {
            responder_error('No puedes eliminar tu propio usuario.', 400);
        }
        /* Nunca se elimina a un master. Si además es el único master
           activo, el mensaje lo dice así (defensa en profundidad: el
           sistema nunca queda sin master). */
        if ($u['rol'] === 'master') {
            $stmt2 = $pdo->query(
                "SELECT COUNT(*) AS n FROM usuarios WHERE rol = 'master' AND activo = 1"
            );
            $n = (int)($stmt2->fetch()['n'] ?? 0);
            if ($n <= 1) {
                responder_error('No se puede eliminar al único master activo.', 400);
            }
            responder_error('No se puede eliminar a un usuario master.', 400);
        }
        /* Solo borra la fila de `usuarios` (consulta preparada). No
           hay borrado en cascada: ninguna otra tabla guarda a quién
           pertenece (sin claves foráneas ni columna de creador), así
           que las planeaciones, exámenes y observaciones creadas
           quedan tal cual, sin dueño. */
        $stmt3 = $pdo->prepare(
            'DELETE FROM usuarios WHERE id = :id'
        );
        $stmt3->execute([':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo eliminar el usuario.', 500);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

responder_error('Acción no válida.', 400);

<?php
/* =========================================================================
   api/login.php — Gestión Escolar V 3.0 (Fase 1)
   Equivalente en PHP a apiValidarUsuario de AuthService.js (V 2.5, V 2.25).

   POST con JSON {usuario, contrasena}. Busca al usuario en la tabla
   `usuarios`, verifica que esté activo (activo=1) y compara la
   contraseña como hash SHA-256 en hexadecimal minúsculo, igual que
   hashContrasena_() en Apps Script (por eso las contraseñas actuales
   siguen funcionando sin cambiar nada). El error es genérico a
   propósito: no revela si falló el usuario o la contraseña.

   Éxito: crea la sesión PHP y devuelve {ok, usuario, nombre, rol}.
   La sesión vive en el servidor (cookie PHP); el frente solo guarda
   usuario/nombre/rol en sessionStorage para mostrarlos.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_error('Método no permitido.', 405);
}

$datos = json_decode(file_get_contents('php://input'), true);
if (!is_array($datos)) $datos = [];
$usuario = trim((string)($datos['usuario'] ?? ''));
$contrasena = (string)($datos['contrasena'] ?? '');

if ($usuario === '' || $contrasena === '') {
    responder_error('Escribe tu usuario y tu contraseña.', 400);
}

try {
    /* Búsqueda sin distinguir mayúsculas (como usuarioBuscar_ en
       Apps Script) y solo con consulta preparada. */
    $stmt = db()->prepare(
        'SELECT usuario, contrasena_hash, nombre, rol, activo
         FROM usuarios WHERE LOWER(usuario) = LOWER(:u) LIMIT 1'
    );
    $stmt->execute([':u' => $usuario]);
    $u = $stmt->fetch();
} catch (Exception $e) {
    responder_error('No se pudo conectar a la base de datos.', 500);
}

/* hash_equals evita que el tiempo de comparación revele el hash. */
if (!$u || (int)$u['activo'] !== 1
    || !hash_equals(strtolower((string)$u['contrasena_hash']), hash('sha256', $contrasena))) {
    responder_error('Usuario o contraseña incorrectos.', 401);
}

/* Sesión nueva (se regenera el id para evitar fijación de sesión). */
sesion_iniciar();
session_regenerate_id(true);
$_SESSION['usuario'] = $u['usuario'];
$_SESSION['nombre']  = $u['nombre'];
$_SESSION['rol']     = $u['rol'];

responder_json([
    'ok' => true,
    'usuario' => $u['usuario'],
    'nombre' => $u['nombre'],
    'rol' => $u['rol'],
]);

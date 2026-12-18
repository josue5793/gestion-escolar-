<?php
/* =========================================================================
   api/logout.php — Gestión Escolar V 3.0 (Fase 1)
   Equivalente en PHP a apiCerrarSesion de AuthService.js (V 2.25):
   destruye la sesión en el servidor. La siguiente llamada con esa
   sesión falla. Sin sesión no hace nada (pero no da error).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_error('Método no permitido.', 405);
}

sesion_iniciar();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'] ?? '',
        $params['secure'] ?? false, $params['httponly'] ?? true);
}
session_destroy();

responder_json(['ok' => true]);

<?php
/* =========================================================================
   lib.php — helpers compartidos sin secretos (issue #3).

   Antes db(), responder_json() y responder_error() vivían dentro del
   config.php del servidor, así que el repositorio no podía reconstruir
   el sistema. Aquí viven sin credenciales. config.php solo define
   constantes (DB_*, GOOGLE_*, GEMINI_API_KEY, BOVEDA_ALUMNOS_LLAVE).

   Guardas function_exists: si el config.php actual de producción aún
   define estas funciones, no hay choque al publicar lib.php/auth.php.
   ========================================================================= */

if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

if (!function_exists('db')) {
    function db() {
        static $pdo = null;
        if ($pdo !== null) return $pdo;
        foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $constante) {
            if (!defined($constante) || (string)constant($constante) === '') {
                throw new Exception('Falta configurar ' . $constante . ' en config.php.');
            }
        }
        if (DB_PASS === 'PON_AQUI_LA_CONTRASENA_MYSQL') {
            throw new Exception('Falta configurar la contraseña MySQL en config.php (DB_PASS).');
        }
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME
            . ';charset=' . DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    }
}

if (!function_exists('responder_json')) {
    function responder_json($datos, $codigo = 200) {
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!function_exists('responder_error')) {
    function responder_error($mensaje, $codigo = 400) {
        responder_json(['ok' => false, 'error' => $mensaje], $codigo);
    }
}

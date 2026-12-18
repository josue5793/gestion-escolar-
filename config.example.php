<?php
/* =========================================================================
   config.example.php — Plantilla de configuración de Gestión Escolar.

   Copia este archivo como config.php en el servidor y completa los valores.
   config.php NUNCA se sube al repositorio: contiene contraseñas y claves.
   ========================================================================= */

date_default_timezone_set('America/Mexico_City');

/* --- Base de datos MySQL --- */
define('DB_HOST', 'localhost');
define('DB_NAME', 'gestion_escolar');
define('DB_USER', 'usuario_mysql');
define('DB_PASS', 'contrasena_mysql');

/* Conexión PDO compartida (singleton). auth.php y los endpoints de api/
   la usan mediante db(). */
function db() {
    if (!isset($GLOBALS['pdo'])) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $GLOBALS['pdo'] = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $GLOBALS['pdo'];
}

/* --- Google (Classroom, Drive, Docs) --- */
define('GOOGLE_CLIENT_ID', '');
define('GOOGLE_CLIENT_SECRET', '');
define('GOOGLE_REFRESH_TOKEN', '');

/* --- Bóveda de alumnos (Fase 63) ---
   Llave maestra AES-256: base64 de 32 bytes aleatorios, generada UNA
   vez en el servidor (ver README de la Fase 63). Sin esta constante
   el módulo se deshabilita con aviso seguro. Guárdala también en la
   Bóveda personal: sin ella, un respaldo de BD no descifra nada.
   NUNCA pongas la llave real en este archivo de ejemplo ni en GitHub. */
define('BOVEDA_ALUMNOS_LLAVE', '');

/* --- Gemini (moderación y planes) --- */
define('GEMINI_API_KEY', '');

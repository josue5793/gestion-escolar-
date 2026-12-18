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
define('DB_PASS', 'PON_AQUI_LA_CONTRASENA_MYSQL');
define('DB_CHARSET', 'utf8mb4');

/* Helpers sin secretos: db(), responder_json(), responder_error(). */
require_once __DIR__ . '/lib.php';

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

# Issue #3 — Repo reconstruible

Estado: código subido al repo; pendiente publicar en producción/espejo y verificar antes de cerrar el issue.

## Restaurado en fuente
- `lib.php`: `db()`, `responder_json()`, `responder_error()` sin secretos,
  con guardas para no chocar con el `config.php` actual de producción.
- Endpoints faltantes: `api/login.php`, `api/logout.php`, `api/logo.php`,
  `api/horarios.php`, `api/examenes.php`, `api/gemini.php`.
- Librerías faltantes: `api/google.php`, `api/gemini_lib.php`,
  `api/config_store.php`.
- JS faltantes: `js/app-examenes.js`, `js/app-horarios.js`,
  `js/app-reloj.js`, `js/app-init.js`.
- `config.example.php` completo sin secretos y `sql/esquema-base.sql`
  histórico sin datos.

## Lo que sigue solo fuera del repo, por diseño
- `config.php` real con MySQL, Google, Gemini y llave Bóveda alumnos.
- Respaldo SQL con datos reales y fotos/archivos externos.
- APK binario de Android.

## Verificación pendiente antes de cerrar
Publicar paquete parcial con estos archivos, comprobar que producción sigue
igual y hacer restauración de prueba en espejo con respaldo SQL.

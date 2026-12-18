<?php
/* =========================================================================
   api/google.php — Gestión Escolar V 3.0 (Fase 4)
   Ayudantes compartidos para hablar con las APIs REST de Google por
   cURL directo, sin Composer (igual que api/classroom-sync.php, Fase 3).

   - OAuth 2.0 por refresh token: intercambia el refresh token por un
     access token (válido ~1 h) en oauth2.googleapis.com/token.
   - GET / POST / PATCH JSON genéricos contra cualquier base de Google
     (Forms, Docs, Drive), con los errores HTTP frecuentes traducidos
     a mensajes claros (401 token inválido, 403 sin permiso o sin
     scopes, 404 no existe).
   - Subida multipart a Drive (metadata + contenido) para crear Docs
     desde HTML y PDFs, y descarga binaria (exportar a PDF).

   CREDENCIALES: client_id, client_secret y refresh_token viven en
   config.php (ver README de la Fase 4). Aquí van solo como respaldo
   con placeholder y guarda defined(), para que si config.php ya las
   define, esas valgan. NUNCA poner valores reales en este archivo.
   Sin token configurado, google_exigir_configurado_() devuelve un
   error claro y NO un 500.

   NOTA: api/classroom-sync.php (Fase 3) tiene sus propios ayudantes
   (classroom_access_token_, classroom_get_, ...) y NO usa este
   archivo, para no tocar un endpoint ya verificado en vivo. En una
   limpieza futura se pueden unificar; por ahora conviven.
   ========================================================================= */

/* ---- Credenciales de Google (OAuth 2.0) ---- */
if (!defined('GOOGLE_CLIENT_ID')) define('GOOGLE_CLIENT_ID', 'PON_AQUI_TU_CLIENT_ID_DE_GOOGLE');
if (!defined('GOOGLE_CLIENT_SECRET')) define('GOOGLE_CLIENT_SECRET', 'PON_AQUI_TU_CLIENT_SECRET_DE_GOOGLE');
if (!defined('GOOGLE_REFRESH_TOKEN')) define('GOOGLE_REFRESH_TOKEN', 'PON_AQUI_TU_REFRESH_TOKEN_DE_GOOGLE');
if (!defined('GOOGLE_TOKEN_URL')) define('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token');

/* Bases de las APIs que usa la Fase 4. */
if (!defined('GOOGLE_FORMS_API')) define('GOOGLE_FORMS_API', 'https://forms.googleapis.com/v1');
if (!defined('GOOGLE_DOCS_API')) define('GOOGLE_DOCS_API', 'https://docs.googleapis.com/v1');
if (!defined('GOOGLE_DRIVE_API')) define('GOOGLE_DRIVE_API', 'https://www.googleapis.com/drive/v3');
if (!defined('GOOGLE_DRIVE_UPLOAD_API')) define('GOOGLE_DRIVE_UPLOAD_API', 'https://www.googleapis.com/upload/drive/v3');

/* Scopes que necesita la Fase 4 (verificados contra la documentación
   oficial de Google, 7 dic 2026):
   - forms.body: crear y modificar formularios (crear el examen,
     añadir preguntas, ponerlo como quiz, leer su estructura).
   - forms.responses.readonly: leer las respuestas enviadas.
   - documents: leer la plantilla y crear documentos (Docs API).
   - drive: crear/mover archivos en Drive (mover el Form a la carpeta
     «Exámenes», crear los Docs calificados y exportarlos a PDF).
     El scope drive.file (más estrecho) NO basta aquí: los archivos
     se crean dentro de la carpeta «Archivos generados / Exámenes»,
     que creó el usuario y no la app, y con drive.file Google puede
     rechazar la creación dentro de esa carpeta con 403. La app
     original en Apps Script tenía acceso completo a Drive, así que
     el scope drive es el equivalente correcto.
   El refresh token actual solo tiene scopes de Classroom: para usar
   la Fase 4 hay que re-autorizar con TODOS los scopes (Classroom +
   estos) y actualizar GOOGLE_REFRESH_TOKEN en config.php (README). */
if (!defined('GOOGLE_FASE4_SCOPES')) define('GOOGLE_FASE4_SCOPES',
    'https://www.googleapis.com/auth/forms.body '
    . 'https://www.googleapis.com/auth/forms.responses.readonly '
    . 'https://www.googleapis.com/auth/documents '
    . 'https://www.googleapis.com/auth/drive');

/* ¿Están configuradas las credenciales de Google? (solo se detecta
   si siguen los placeholders; sin valores reales aquí). */
function google_configurado_() {
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_ID !== 'PON_AQUI_TU_CLIENT_ID_DE_GOOGLE'
        && GOOGLE_CLIENT_SECRET !== '' && GOOGLE_CLIENT_SECRET !== 'PON_AQUI_TU_CLIENT_SECRET_DE_GOOGLE'
        && GOOGLE_REFRESH_TOKEN !== '' && GOOGLE_REFRESH_TOKEN !== 'PON_AQUI_TU_REFRESH_TOKEN_DE_GOOGLE';
}

function google_exigir_configurado_($que) {
    if (!google_configurado_()) {
        responder_error('Falta configurar el acceso a Google para ' . $que . '. En config.php hay que poner el client_id, el client_secret y el refresh token de Google (los pasos están en el README de la Fase 4).', 400);
    }
}

/* ---------------- cURL base ---------------- */

/* POST con cuerpo form-urlencoded; devuelve [httpCode, array]. */
function google_curl_post_form_($url, $campos) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($campos));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    $cuerpo = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($cuerpo === false) {
        throw new Exception('No se pudo conectar con Google (' . $err . ').');
    }
    $datos = json_decode($cuerpo, true);
    if (!is_array($datos)) $datos = [];
    return [$http, $datos];
}

/* Intercambia el refresh token por un access token (válido ~1 h).
   Lanza una excepción con mensaje claro si el token ya no vale. */
function google_access_token_() {
    list($http, $datos) = google_curl_post_form_(GOOGLE_TOKEN_URL, [
        'grant_type' => 'refresh_token',
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'refresh_token' => GOOGLE_REFRESH_TOKEN,
    ]);
    if ($http !== 200 || empty($datos['access_token'])) {
        $codigo = (string)($datos['error'] ?? '');
        $detalle = (string)($datos['error_description'] ?? $datos['error'] ?? ('HTTP ' . $http));
        if ($http === 400 && (stripos($codigo, 'invalid_grant') !== false || stripos($detalle, 'invalid_grant') !== false)) {
            throw new Exception('El token de Google ya no es válido (invalid_grant). Hay que autorizar de nuevo: repite los pasos del README para obtener un refresh token nuevo.');
        }
        if ($http === 400 && stripos($codigo, 'invalid_client') !== false) {
            throw new Exception('Las credenciales del cliente de Google no son válidas (invalid_client). Revisa el client_id y el client_secret en config.php.');
        }
        throw new Exception('Google no dio un access token (' . $detalle . ').');
    }
    return (string)$datos['access_token'];
}

/* Mensaje de error legible a partir de una respuesta de error de
   Google ({"error": {"code", "message", "status"}}). */
function google_error_mensaje_($datos, $http, $accion) {
    $mensaje = (string)($datos['error']['message'] ?? '');
    $estado = (string)($datos['error']['status'] ?? '');
    if ($mensaje === '') $mensaje = 'HTTP ' . $http;
    /* Sin scopes: Google lo dice claro; hay que re-autorizar. */
    if (stripos($mensaje, 'insufficient authentication scopes') !== false
        || stripos($mensaje, 'Request had insufficient authentication scopes') !== false) {
        return 'El token de Google no tiene los permisos (scopes) para ' . $accion . '. Hay que re-autorizar en el Playground con los scopes de la Fase 4 y actualizar el refresh token en config.php (pasos en el README). Detalle de Google: ' . $mensaje;
    }
    if ($http === 401) {
        return 'El token de Google no es válido o expiró (HTTP 401). Hay que autorizar de nuevo con los pasos del README.';
    }
    if ($http === 403) {
        return 'Google no permitió ' . $accion . ' (HTTP 403). Revisa que la cuenta autorizada (ing.josuehl2@gmail.com) tenga acceso al archivo y que el token tenga los scopes de la Fase 4. Detalle de Google: ' . $mensaje;
    }
    if ($http === 404) {
        return 'No se encontró el archivo o formulario (HTTP 404). Puede que se haya borrado o que la cuenta autorizada no tenga acceso. Detalle de Google: ' . $mensaje;
    }
    return 'Google devolvió un error al ' . $accion . ': ' . $mensaje . ' (' . $estado . ')';
}

/* Ejecuta una petición cURL ya preparada y devuelve [httpCode, cuerpo].
   Lanza excepción si no hay conexión. */
function google_curl_ejecutar_($ch) {
    $cuerpo = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($cuerpo === false) {
        throw new Exception('No se pudo conectar con Google (' . $err . ').');
    }
    return [$http, $cuerpo];
}

/* GET JSON a una URL completa de Google. Devuelve el JSON decodificado.
   $accion es un texto corto para los mensajes de error
   (p. ej. «leer la plantilla»). */
function google_get_json_($url, $token, $accion) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    list($http, $cuerpo) = google_curl_ejecutar_($ch);
    $datos = json_decode($cuerpo, true);
    if (!is_array($datos)) $datos = [];
    if ($http < 200 || $http >= 300) {
        throw new Exception(google_error_mensaje_($datos, $http, $accion));
    }
    return $datos;
}

/* POST JSON a una URL completa de Google. Devuelve el JSON decodificado. */
function google_post_json_($url, $cuerpoArray, $token, $accion) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpoArray));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    list($http, $cuerpo) = google_curl_ejecutar_($ch);
    $datos = json_decode($cuerpo, true);
    if (!is_array($datos)) $datos = [];
    if ($http < 200 || $http >= 300) {
        throw new Exception(google_error_mensaje_($datos, $http, $accion));
    }
    return $datos;
}

/* PATCH JSON a una URL completa de Google. Devuelve el JSON decodificado. */
function google_patch_json_($url, $cuerpoArray, $token, $accion) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpoArray));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    list($http, $cuerpo) = google_curl_ejecutar_($ch);
    $datos = json_decode($cuerpo, true);
    if (!is_array($datos)) $datos = [];
    if ($http < 200 || $http >= 300) {
        throw new Exception(google_error_mensaje_($datos, $http, $accion));
    }
    return $datos;
}

/* Subida multipart a Drive (metadata JSON + contenido): crea un
   archivo con su contenido en una sola petición.
   $metadata: ['name' => ..., 'mimeType' => ..., 'parents' => [...]]
   $contenido: string con los bytes; $tipoContenido: su MIME type.
   Devuelve el JSON del archivo creado (id, name, webViewLink...). */
function google_drive_subir_($metadata, $contenido, $tipoContenido, $token, $accion) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $frontera = '-------' . bin2hex(random_bytes(16));
    $cuerpo = '--' . $frontera . "\r\n"
        . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
        . json_encode($metadata) . "\r\n"
        . '--' . $frontera . "\r\n"
        . 'Content-Type: ' . $tipoContenido . "\r\n\r\n"
        . $contenido . "\r\n"
        . '--' . $frontera . "--\r\n";
    $ch = curl_init(GOOGLE_DRIVE_UPLOAD_API . '/files?uploadType=multipart&fields=id,name,mimeType,webViewLink');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: multipart/related; boundary=' . $frontera,
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    list($http, $respuesta) = google_curl_ejecutar_($ch);
    $datos = json_decode($respuesta, true);
    if (!is_array($datos)) $datos = [];
    if ($http < 200 || $http >= 300) {
        throw new Exception(google_error_mensaje_($datos, $http, $accion));
    }
    return $datos;
}

/* GET binario (exportar un Doc a PDF): devuelve los bytes tal cual.
   Si Google devuelve un error JSON en vez de bytes, lo traduce. */
function google_get_binario_($url, $token, $accion) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    list($http, $cuerpo) = google_curl_ejecutar_($ch);
    if ($http < 200 || $http >= 300) {
        $datos = json_decode($cuerpo, true);
        if (!is_array($datos)) $datos = [];
        throw new Exception(google_error_mensaje_($datos, $http, $accion));
    }
    return $cuerpo;
}

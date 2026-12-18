<?php
/* =========================================================================
   api/logo.php — Gestión Escolar V 3.0 (Fase 5, Logo)
   Logo de la escuela, guardado en Drive (carpeta «Logos»).

   Equivalente en PHP a apiSubirLogo / apiObtenerLogo / apiEliminarLogo
   de ConfigService.js (V 2.15, V 2.21.1):
   - Un solo logo a la vez: subir uno nuevo reemplaza (manda a la
     papelera) el anterior. Solo se guarda su ID en la tabla
     `configuracion` (clave logo_drive_id).
   - PNG o JPG, máximo 2 MB. El `base64` llega SIN el prefijo data:.
   - Obtener el logo es PÚBLICO (sin sesión), igual que en Apps Script:
     el logo es un recurso público de la escuela y se muestra en el
     login antes de entrar. Devuelve {dataUrl} o {dataUrl: null} si no
     hay logo (sin error, el frente muestra el icono por defecto).
   - Subir y eliminar requieren sesión (cualquier usuario activo, como
     en la V 2.21.1: el logo no es un secreto).

   Acciones (?accion=...):
   - obtener  (GET, público): {dataUrl}.
   - subir    (POST, sesión): {base64, nombre, mime}.
   - eliminar (POST, sesión): {}.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/google.php';
require_once __DIR__ . '/config_store.php';

/* Carpeta «Logos» (Drive). */
define('LOGO_CARPETA_ID', '1L-TINUPj4Jk-Iw6NVYjkVMEr9yulaIMI');
define('LOGO_MIMES_VALIDOS', ['image/png', 'image/jpeg']);
define('LOGO_BASE64_MAX', 2800000);

$accion = trim((string)($_GET['accion'] ?? ''));

function logo_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

/* Lee el archivo del logo de Drive y lo devuelve como data URL.
   Si el archivo ya no existe o está en la papelera, limpia la
   referencia y devuelve null (sin error). */
function logo_data_url_($token, $fileId) {
    try {
        $meta = google_get_json_(
            GOOGLE_DRIVE_API . '/files/' . rawurlencode($fileId) . '?fields=mimeType,trashed',
            $token,
            'leer el logo'
        );
    } catch (Exception $e) {
        /* El archivo ya no existe: limpiar la referencia. */
        try { cfg_borrar_('logo_drive_id'); } catch (Exception $e2) {}
        return null;
    }
    if (!empty($meta['trashed'])) {
        try { cfg_borrar_('logo_drive_id'); } catch (Exception $e2) {}
        return null;
    }
    try {
        $bytes = google_get_binario_(
            GOOGLE_DRIVE_API . '/files/' . rawurlencode($fileId) . '?alt=media',
            $token,
            'descargar el logo'
        );
    } catch (Exception $e) {
        /* Error transitorio al leerlo: no borrar la referencia, para
           que un reintento pueda funcionar. */
        return null;
    }
    $mime = (string)($meta['mimeType'] ?? 'image/jpeg');
    return 'data:' . $mime . ';base64,' . base64_encode($bytes);
}

/* ==================== obtener (GET, público) ==================== */
if ($accion === 'obtener' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $fileId = trim(cfg_leer_('logo_drive_id', ''));
        if ($fileId === '') responder_json(['ok' => true, 'dataUrl' => null]);
        google_exigir_configurado_('mostrar el logo');
        $token = google_access_token_();
        $dataUrl = logo_data_url_($token, $fileId);
    } catch (Exception $e) {
        /* Sin logo o sin acceso a Google: el frente muestra el icono. */
        responder_json(['ok' => true, 'dataUrl' => null]);
    }
    responder_json(['ok' => true, 'dataUrl' => $dataUrl]);
}

exigir_login();

/* ==================== subir (POST, sesión) ==================== */
if ($accion === 'subir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = logo_leer_json();
    $b64 = trim((string)($datos['base64'] ?? ''));
    $nombre = trim((string)($datos['nombre'] ?? '')) !== '' ? trim((string)$datos['nombre']) : 'logo';
    $mime = function_exists('mb_strtolower')
        ? mb_strtolower(trim((string)($datos['mime'] ?? '')), 'UTF-8')
        : strtolower(trim((string)($datos['mime'] ?? '')));
    if ($b64 === '') responder_error('Elige un archivo de imagen para el logo.', 400);
    if (!in_array($mime, LOGO_MIMES_VALIDOS, true)) {
        responder_error('El logo debe ser una imagen PNG o JPG.', 400);
    }
    if (strlen($b64) > LOGO_BASE64_MAX) responder_error('El logo es muy grande (máximo 2 MB).', 400);
    $bytes = base64_decode($b64, true);
    if ($bytes === false || $bytes === '') responder_error('El archivo del logo no se pudo leer. Inténtalo con otro archivo.', 400);
    if (strlen($bytes) > 2 * 1024 * 1024) responder_error('El logo es muy grande (máximo 2 MB).', 400);
    try {
        google_exigir_configurado_('subir el logo');
        $token = google_access_token_();
        /* Reemplazo: manda a la papelera el logo anterior antes de
           guardar el nuevo. */
        $anteriorId = trim(cfg_leer_('logo_drive_id', ''));
        if ($anteriorId !== '') {
            try {
                google_patch_json_(
                    GOOGLE_DRIVE_API . '/files/' . rawurlencode($anteriorId),
                    ['trashed' => true],
                    $token,
                    'mandar el logo anterior a la papelera'
                );
            } catch (Exception $e) { /* ya no existía */ }
        }
        $creado = google_drive_subir_(
            ['name' => $nombre, 'mimeType' => $mime, 'parents' => [LOGO_CARPETA_ID]],
            $bytes,
            $mime,
            $token,
            'subir el logo a Drive'
        );
        $nuevoId = (string)($creado['id'] ?? '');
        if ($nuevoId === '') throw new Exception('Google creó el archivo pero no devolvió su ID.');
        cfg_guardar_('logo_drive_id', $nuevoId);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'nombre' => (string)($creado['name'] ?? $nombre)]);
}

/* ==================== eliminar (POST, sesión) ==================== */
if ($accion === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $fileId = trim(cfg_leer_('logo_drive_id', ''));
        if ($fileId !== '') {
            google_exigir_configurado_('quitar el logo');
            $token = google_access_token_();
            try {
                google_patch_json_(
                    GOOGLE_DRIVE_API . '/files/' . rawurlencode($fileId),
                    ['trashed' => true],
                    $token,
                    'mandar el logo a la papelera'
                );
            } catch (Exception $e) { /* ya no existía */ }
        }
        cfg_borrar_('logo_drive_id');
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true]);
}

responder_error('Acción no válida.', 400);

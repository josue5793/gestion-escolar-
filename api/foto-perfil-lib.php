<?php
/* =========================================================================
   api/foto-perfil-lib.php — Gestión Escolar V 3.1 (Fase 28, foto de perfil)

   Ayudas compartidas para la foto de perfil del docente y de los
   alumnos. La requieren api/cuentas-alumno.php, api/usuarios.php y
   api/foto-perfil.php. Este archivo NO hace nada por sí solo: solo
   define constantes y funciones, sin leer la sesión ni responder.

   DÓNDE SE GUARDAN LAS FOTOS (decisión documentada en el README de la
   Fase 28): en el disco del servidor, en htdocs/uploads/perfiles/,
   con nombres aleatorios de 32 caracteres hexadecimales que nadie
   puede adivinar. Son fotos de menores: NUNCA se sirven por su ruta
   directa ni con un vínculo público. La única forma de ver una foto
   es api/foto-perfil.php, que exige sesión y comprueba quién puede
   verla (el maestro ve todas; un alumno solo las de su propio grupo).
   La carpeta lleva .htaccess (sin listado de directorio, acceso
   directo denegado) y un index.html vacío, por si acaso. La foto se
   muestra recortada en cuadrado con CSS (object-fit: cover), así que
   el servidor NO necesita redimensionar nada (ni depender de GD).
   ========================================================================= */

/* Carpeta de las fotos, dentro de htdocs (misma carpeta que index.php). */
define('FOTO_PERFIL_DIR', __DIR__ . '/../uploads/perfiles');
/* Máximo 2 MB por foto (igual que el logo de la escuela). */
define('FOTO_PERFIL_MAX_BYTES', 2 * 1024 * 1024);
/* Extensiones aceptadas con su MIME canónico. Solo JPG y PNG: nada
   de GIF animado ni de formatos que el navegador no muestre como foto. */
$FOTO_PERFIL_EXTS = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
];

/* URL del proxy que sirve una foto (nunca la ruta directa del archivo).
   $tipo es 'alumno' (id de cuentas_alumno) o 'maestro' (id de usuarios). */
function foto_url_($tipo, $id) {
    return 'api/foto-perfil.php?tipo=' . rawurlencode($tipo) . '&id=' . (int)$id;
}

/* ¿El nombre guardado en la BD es un nombre de foto válido? Solo el
   formato que genera foto_guardar_(): 32 hex + extensión permitida.
   Así un valor raro en la BD nunca se convierte en una ruta fuera de
   la carpeta (sin ../ ni rutas absolutas). */
function foto_nombre_valido_($nombre) {
    return preg_match('/^[0-9a-f]{32}\.(jpg|jpeg|png)$/', (string)$nombre) === 1;
}

/* Valida el archivo subido ($_FILES['foto']): que llegó bien, que no
   pasa de 2 MB, que su extensión es jpg/jpeg/png y que DE VERDAD es
   una imagen (getimagesize lee los primeros bytes: un script
   renombrado a .jpg no pasa). Devuelve [error|null, extension|null]. */
function foto_validar_($archivo) {
    global $FOTO_PERFIL_EXTS;
    if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['No llegó ningún archivo. Elige una foto e inténtalo de nuevo.', null];
    }
    if ((int)($archivo['size'] ?? 0) > FOTO_PERFIL_MAX_BYTES) {
        return ['La foto es muy grande (máximo 2 MB).', null];
    }
    $ext = strtolower((string)pathinfo((string)($archivo['name'] ?? ''), PATHINFO_EXTENSION));
    if (!isset($FOTO_PERFIL_EXTS[$ext])) {
        return ['La foto debe ser JPG o PNG.', null];
    }
    $info = @getimagesize((string)($archivo['tmp_name'] ?? ''));
    if ($info === false || ($info['mime'] ?? '') !== $FOTO_PERFIL_EXTS[$ext]) {
        return ['Ese archivo no es una foto JPG o PNG válida.', null];
    }
    return [null, $ext];
}

/* Guarda el archivo subido con un nombre aleatorio y devuelve ese
   nombre (lo que se guarda en la BD). Si había una foto anterior, la
   borra DESPUÉS de guardar la nueva (si la nueva falla, la vieja
   sigue). Crea la carpeta si no existe (por si el ZIP no la trajo). */
function foto_guardar_($archivo, $ext, $viejo = '') {
    if (!is_dir(FOTO_PERFIL_DIR)) {
        if (!@mkdir(FOTO_PERFIL_DIR, 0755, true) && !is_dir(FOTO_PERFIL_DIR)) {
            throw new Exception('No se pudo crear la carpeta de fotos.');
        }
    }
    $nombre = bin2hex(random_bytes(16)) . '.' . $ext;
    $destino = FOTO_PERFIL_DIR . '/' . $nombre;
    if (!move_uploaded_file((string)$archivo['tmp_name'], $destino)) {
        throw new Exception('No se pudo guardar la foto.');
    }
    if ($viejo !== '' && foto_nombre_valido_($viejo)) {
        foto_borrar_($viejo);
    }
    return $nombre;
}

/* Borra el archivo de una foto (solo si el nombre es válido: nunca
   borra fuera de la carpeta). No falla si ya no existe. */
function foto_borrar_($nombre) {
    if (!foto_nombre_valido_($nombre)) return;
    $ruta = FOTO_PERFIL_DIR . '/' . $nombre;
    if (is_file($ruta)) @unlink($ruta);
}

/* MIME canónico de una foto guardada (por su extensión). */
function foto_mime_($nombre) {
    global $FOTO_PERFIL_EXTS;
    $ext = strtolower((string)pathinfo((string)$nombre, PATHINFO_EXTENSION));
    return $FOTO_PERFIL_EXTS[$ext] ?? 'application/octet-stream';
}

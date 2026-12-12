<?php
/* =========================================================================
   api/archivos-alumno.php — Gestión Escolar V 3.2 (Fase 26, nube del alumno;
   Fase 27, sincronización con Drive; Fase 37, carpetas en «Mi nube»)

   «Mi nube»: la pequeña nube de cada alumno en Drive. El alumno
   sube, ve, descarga y elimina SOLO sus archivos; el maestro ve todas
   las carpetas en Drive, como se acordó.

   FASE 37 — CARPETAS EN «MI NUBE»: el alumno crea carpetas dentro de
   su carpeta (anidadas sin límite, con migas de pan) y sube archivos
   dentro de cada una. La tabla aditiva `carpetas_alumno` guarda la
   carpeta de Drive (drive_folder_id UNIQUE), su padre (padre_id NULL
   = raíz) y su nombre; `archivos_alumno.carpeta_id` (aditiva, NULL =
   raíz) dice en qué carpeta está cada archivo. La sincronización de
   la Fase 27 ahora es recursiva: recorre la carpeta del alumno y sus
   subcarpetas, y si una carpeta desaparece de Drive, su fila y las
   de sus archivos se borran, igual que hoy con un archivo. Una
   carpeta solo se borra si está vacía (sin archivos ni subcarpetas);
   si no, el servidor responde 400. El nombre duplicado entre
   hermanos se rechaza con 400. La carpeta de Drive del alumno sigue
   siendo la misma («Archivos alumnos» / nivel / grado / «Apellidos
   Nombre») y el endpoint no cambia.

   FASE 27 — LA TABLA Y DRIVE VAN JUNTAS: cada vez que el alumno abre
   su lista (`listar`), el servidor compara su carpeta de Drive con la
   tabla antes de devolverla: lo que el maestro borró en Drive
   desaparece de la lista, lo que agregó en Drive aparece en la lista,
   y un nombre o tamaño cambiado en Drive se actualiza en la fila. La
   carpeta de Drive NUNCA se modifica en la sincronización: solo se
   lee. Y si Drive no responde (token, red, Google caído), la lista
   sale de la tabla tal como está: un fallo de conexión no vacía la
   nube de nadie.

   «Mis archivos»: la pequeña nube de cada alumno en Drive. El alumno
   sube, ve, descarga y elimina SOLO sus archivos; el maestro ve todas
   las carpetas en Drive, como se acordó.

   ESTRUCTURA EN DRIVE (privada, nunca «cualquiera con el vínculo»):
   «Archivos generados» (ID ARC_CARPETA_GENERADOS_ID) / «Archivos
   alumnos» / nivel / grado / «Apellidos Nombre». La app crea sola la
   cadena de carpetas al subir el primer archivo (busca o crea cada
   nivel, nunca dos veces la misma carpeta).

   SEGURIDAD (lo primero, son niños):
   - El alumno_id sale DE LA SESIÓN del alumno (claves alumno_*),
     nunca de un parámetro del cliente: un parámetro alumno_id ajeno
     se ignora, no se lee.
   - Cada acción verifica que el archivo pertenece a ese alumno (por
     la tabla `archivos_alumno`) antes de tocar Drive: descargar o
     eliminar un archivo ajeno devuelve 404, igual que si no existiera.
   - Las respuestas NUNCA devuelven el ID de Drive del archivo: el
     frente solo conoce el id de la fila de la tabla.
   - El nombre del archivo se limpia antes de subirlo (sin rutas ni
     caracteres peligrosos) y solo se aceptan tipos de tarea
     (documentos, PDF, imágenes, presentaciones, hojas, zip); los
     ejecutables se bloquean en frente y servidor. Límite 10 MB por
     archivo (hosting gratuito).
   - Si la sesión del alumno caducó (401), el frente vuelve a su
     entrada («Tu sesión terminó. Entra de nuevo.»).

   Acciones (?accion=...), todas con sesión de alumno (arc_exigir_):
   - listar     (GET): sus archivos (id, nombre, tamano, tipo,
                  creado_en), del más nuevo al más viejo. Fase 27:
                  antes de leer la tabla se sincroniza con Drive (lo
                  borrado en Drive desaparece, lo agregado aparece,
                  lo renombrado se actualiza); si Drive falla, la
                  lista sale de la tabla tal como está. Fase 37:
                  ?carpeta_id= → lista esa carpeta; la respuesta
                  trae además carpeta_actual, ruta (migas) y carpetas.
   - recientes  (GET): sus 3 archivos más nuevos (id, nombre, tamano,
                  creado_en), solo de la tabla, sin sincronizar con
                  Drive (Fase 28: para la tarjeta de Inicio).
   - subir      (POST, multipart/form-data): {archivo} → sube a Drive
                  a su carpeta y guarda el registro en la tabla.
                  Fase 37: {carpeta_id} opcional → sube dentro de
                  esa carpeta (de Drive y de la tabla).
   - descargar  (GET): ?id= → entrega el archivo (solo si es suyo).
   - eliminar   (POST): {id} → borra de Drive Y de la tabla.
   - crear_carpeta (POST, Fase 37): {nombre, padre_id?} → crea la
                  carpeta en Drive y su fila (padre_id NULL = raíz).
   - eliminar_carpeta (POST, Fase 37): {id} → borra la carpeta de
                  Drive Y su fila, solo si está vacía.
   Solo mensajes claros, sin detalles técnicos ni secretos.

   DUPLICADOS INTENCIONALES Y DOCUMENTADOS: arc_sesion_() y
   arc_exigir_() repiten lo de api/cuentas-alumno.php porque ese
   archivo es un endpoint y despacha al final: incluirlo mataría este
   script antes de hacer nada (igual que api/cargar-secuencia.php).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/google.php';

/* «Archivos generados» de Drive (misma carpeta de Reportes, Exámenes
   y Planeación). Dentro vive «Archivos alumnos». */
define('ARC_CARPETA_GENERADOS_ID', '1ybssyyc75ZEdOttuKjF_NWSH3Vgqxyz2');
define('ARC_CARPETA_ALUMNOS_NOMBRE', 'Archivos alumnos');
define('ARC_MAX_BYTES', 10 * 1024 * 1024);

/* Tipos aceptados con su MIME canónico (la validación es por
   extensión; el MIME canónico es el que se manda a Drive y el que se
   guarda en la tabla). Todo lo que no está aquí se rechaza: así los
   ejecutables quedan fuera sin tener que listarlos todos. */
$ARC_EXTS = [
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'pdf' => 'application/pdf',
    'txt' => 'text/plain',
    'rtf' => 'application/rtf',
    'odt' => 'application/vnd.oasis.opendocument.text',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'ppt' => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'odp' => 'application/vnd.oasis.opendocument.presentation',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
    'csv' => 'text/csv',
    'zip' => 'application/zip',
];
/* Ejecutables y scripts conocidos: mensaje propio al rechazarlos. */
$ARC_EXTS_BLOQUEADAS = ['exe', 'bat', 'sh', 'php', 'js', 'html', 'htm',
    'com', 'scr', 'msi', 'dmg', 'app', 'jar', 'py', 'ps1', 'vbs', 'cmd'];

/* Archivos NATIVOS de Google (Fase 27): un Doc, una Hoja o una
   Presentación que el maestro creó directamente en Drive no se
   descarga con alt=media (Google lo rechaza); se exporta a su
   formato de Office equivalente. Otros tipos nativos (formulario,
   dibujo, etc.) no tienen una exportación útil y se rechazan con un
   mensaje claro en `descargar`. */
$ARC_EXPORTAR = [
    'application/vnd.google-apps.document' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document', '.docx'],
    'application/vnd.google-apps.spreadsheet' => [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.xlsx'],
    'application/vnd.google-apps.presentation' => [
        'application/vnd.openxmlformats-officedocument.presentationml.presentation', '.pptx'],
];

$accion = trim((string)($_GET['accion'] ?? ''));

/* ==================== Auto-asegurar la tabla ==================== */
/* Tabla `archivos_alumno` (patrón Fase 7: CREATE TABLE IF NOT EXISTS).
   Un registro por archivo subido: el alumno, el ID de Drive, el
   nombre limpio, el tamaño y el tipo. Sin claves foráneas reales (la
   BD no usa ninguna): la relación con `alumnos` es por alumno_id.
   Nunca se borra nada de la tabla salvo el propio archivo que el
   alumno elimina (su fila y su archivo de Drive). */
function arc_asegurar_esquema_($pdo) {
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS archivos_alumno ('
            . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
            . 'alumno_id INT UNSIGNED NOT NULL, '
            . 'drive_file_id VARCHAR(80) NOT NULL, '
            . 'nombre VARCHAR(200) NOT NULL, '
            . 'tamano INT UNSIGNED NOT NULL DEFAULT 0, '
            . 'tipo VARCHAR(120) NOT NULL DEFAULT \'\', '
            . 'creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (id), '
            . 'UNIQUE KEY uk_archivo_drive (drive_file_id), '
            . 'KEY idx_archivo_alumno (alumno_id)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Exception $e) {
        /* Si no se puede crear, las consultas fallarán con error visible. */
    }
    /* Fase 37: carpetas de «Mi nube». Tabla aditiva: una fila por
       carpeta que el alumno crea dentro de su carpeta de Drive
       (drive_folder_id UNIQUE; padre_id NULL = raíz de su nube).
       Sin llaves foráneas, como el resto: la relación con `alumnos`
       es por alumno_id. La columna aditiva `carpeta_id` en
       `archivos_alumno` dice en qué carpeta está cada archivo
       (NULL = raíz). */
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS carpetas_alumno ('
            . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
            . 'alumno_id INT UNSIGNED NOT NULL, '
            . 'drive_folder_id VARCHAR(80) NOT NULL, '
            . 'nombre VARCHAR(200) NOT NULL, '
            . 'padre_id INT UNSIGNED NULL, '
            . 'creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (id), '
            . 'UNIQUE KEY uk_carpeta_drive (drive_folder_id), '
            . 'KEY idx_carpeta_alumno (alumno_id), '
            . 'KEY idx_carpeta_padre (alumno_id, padre_id)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $col = $pdo->query(
            "SHOW COLUMNS FROM archivos_alumno LIKE 'carpeta_id'"
        )->fetch();
        if (!$col) {
            $pdo->exec(
                'ALTER TABLE archivos_alumno ADD COLUMN carpeta_id INT UNSIGNED NULL AFTER alumno_id, '
                . 'ADD KEY idx_archivo_carpeta (alumno_id, carpeta_id)'
            );
        }
    } catch (Exception $e) {
        /* Si no se puede crear, las consultas fallarán con error visible. */
    }
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}
arc_asegurar_esquema_($pdo);

/* ---------------- Sesión del alumno ---------------- */
/* Duplicado de api/cuentas-alumno.php (ver nota arriba): la sesión
   del alumno vive en la sesión PHP con claves propias (alumno_id,
   alumno_nombre, alumno_nivel, alumno_grado) y NO toca las del
   maestro. */
function arc_sesion_() {
    /* Fase 49: identidad efectiva (vista previa del maestro en
       solo lectura manda sobre una sesión real del navegador). */
    return sesion_alumno_efectiva_($GLOBALS['pdo'] ?? null);
}

/* Fase 49: en vista previa la nube es solo lectura. */
function arc_bloquear_vista_previa_($s, $que) {
    if (!empty($s['vista_previa'])) {
        responder_error(
            'Vista previa: no se puede ' . $que
            . '. Sal de la vista previa para trabajar como maestro.',
            403
        );
    }
}

function arc_exigir_() {
    $s = arc_sesion_();
    if ($s === null) {
        responder_error('Sesión de alumno inválida o expirada. Entra de nuevo.', 401);
    }
    return $s;
}

/* Lee el cuerpo JSON (solo para POST). */
function arc_leer_json() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/* Largo de un texto con la guarda de mbstring (el servidor no tiene
   la extensión; sin la guarda, mb_strlen lanza un Error fatal y el
   servidor responde HTTP 502, como pasó con Observaciones el 7 dic). */
function arc_largo_($s) {
    return function_exists('mb_strlen') ? mb_strlen((string)$s) : strlen((string)$s);
}

/* Limpia el nombre de un archivo antes de subirlo: sin rutas, sin
   caracteres de control, sin caracteres peligrosos; solo letras
   (con acentos), números, punto, guion, guion bajo y espacios.
   Recorta a 150 caracteres sin romper un carácter UTF-8 (preg_split
   con /u; si falla, substr). Nunca devuelve el nombre vacío. */
function arc_limpiar_nombre_($nombre) {
    $n = trim((string)$nombre);
    $n = str_replace("\0", '', $n);
    $n = str_replace('\\', '/', $n);
    $n = basename($n);
    $n = preg_replace('/[^\p{L}\p{N}._\- ]+/u', '', $n);
    $n = preg_replace('/\s+/', ' ', (string)$n);
    $n = trim((string)$n, ' .');
    if ($n === '') return 'archivo';
    $partes = preg_split('//u', $n, -1, PREG_SPLIT_NO_EMPTY);
    if (is_array($partes) && count($partes) > 150) {
        $n = implode('', array_slice($partes, 0, 150));
        $n = trim($n, ' .');
    }
    if ($n === '') return 'archivo';
    return $n;
}

/* Extensión en minúsculas (o '' si no tiene). */
function arc_extension_($nombre) {
    return strtolower((string)pathinfo((string)$nombre, PATHINFO_EXTENSION));
}

/* ¿El alumno del roster existe y está activo? Devuelve su fila o null. */
function arc_alumno_($pdo, $alumno_id) {
    $stmt = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE id = :id AND activo = 1 LIMIT 1'
    );
    $stmt->execute([':id' => $alumno_id]);
    $a = $stmt->fetch();
    return $a ?: null;
}

/* Fila de un archivo SOLO si es del alumno de la sesión (por la
   tabla). Devuelve la fila o null: así descargar o eliminar un
   archivo ajeno se ve igual que si no existiera. */
function arc_archivo_de_alumno_($pdo, $id, $alumno_id) {
    $stmt = $pdo->prepare(
        'SELECT id, drive_file_id, nombre, tamano, tipo FROM archivos_alumno
         WHERE id = :id AND alumno_id = :a LIMIT 1'
    );
    $stmt->execute([':id' => $id, ':a' => $alumno_id]);
    $f = $stmt->fetch();
    return $f ?: null;
}

/* ---------------- Drive: carpetas ---------------- */
/* Busca una carpeta por nombre exacto dentro de un padre (no en la
   papelera). Devuelve su ID o ''. La consulta va con el valor
   URL-codificado entero (lección de la Fase 11b). */
function arc_drive_buscar_carpeta_($token, $padreId, $nombre) {
    $q = "'" . $padreId . "' in parents and name = '" . str_replace("'", "\\'", $nombre) . "'"
        . " and mimeType = 'application/vnd.google-apps.folder' and trashed = false";
    $datos = google_get_json_(
        GOOGLE_DRIVE_API . '/files?q=' . urlencode($q) . '&fields=files(id,name)&pageSize=10',
        $token,
        'buscar la carpeta en Drive'
    );
    $archivos = is_array($datos['files'] ?? null) ? $datos['files'] : [];
    foreach ($archivos as $f) {
        if ((string)($f['name'] ?? '') === $nombre) return (string)($f['id'] ?? '');
    }
    return '';
}

/* Crea una carpeta dentro de un padre. Devuelve su ID. */
function arc_drive_crear_carpeta_($token, $padreId, $nombre) {
    $creado = google_post_json_(
        GOOGLE_DRIVE_API . '/files',
        ['name' => $nombre, 'mimeType' => 'application/vnd.google-apps.folder',
         'parents' => [$padreId]],
        $token,
        'crear la carpeta en Drive'
    );
    $id = (string)($creado['id'] ?? '');
    if ($id === '') throw new Exception('Google creó la carpeta pero no devolvió su ID.');
    return $id;
}

/* Busca o crea cada nivel de la cadena «Archivos alumnos» / nivel /
   grado / «Apellidos Nombre». Devuelve el ID de la carpeta del
   alumno. Nunca crea dos veces la misma carpeta: primero busca. */
function arc_carpeta_alumno_($token, $nivel, $grado, $carpetaAlumno) {
    $padre = ARC_CARPETA_GENERADOS_ID;
    foreach ([ARC_CARPETA_ALUMNOS_NOMBRE, $nivel, $grado, $carpetaAlumno] as $nombre) {
        $id = arc_drive_buscar_carpeta_($token, $padre, $nombre);
        if ($id === '') $id = arc_drive_crear_carpeta_($token, $padre, $nombre);
        $padre = $id;
    }
    return $padre;
}

/* ---------------- Sincronización con Drive (Fase 27) ---------------- */
/* Resuelve la cadena SOLO LEYENDO (nunca crea nada): devuelve el ID de
   la carpeta del alumno o '' si falta algún nivel (la carpeta del
   alumno —o una de arriba— ya no existe en Drive). */
function arc_carpeta_alumno_leer_($token, $nivel, $grado, $carpetaAlumno) {
    $padre = ARC_CARPETA_GENERADOS_ID;
    foreach ([ARC_CARPETA_ALUMNOS_NOMBRE, $nivel, $grado, $carpetaAlumno] as $nombre) {
        $id = arc_drive_buscar_carpeta_($token, $padre, $nombre);
        if ($id === '') return '';
        $padre = $id;
    }
    return $padre;
}

/* Lista los archivos de una carpeta de Drive (sin papelera: un archivo
   borrado en Drive no sale en la lista; sin subcarpetas: una carpeta
   dentro de la carpeta del alumno no es un archivo). Devuelve la lista
   tal cual la da Google (id, name, mimeType, size, modifiedTime).
   Pagina si hace falta (pageSize 100, tope 1000 archivos): con una
   sola página, un alumno con más de 100 archivos perdería filas de la
   tabla al sincronizar, así que nunca se corta la lista a la mitad. */
function arc_drive_listar_carpeta_($token, $carpetaId) {
    $archivos = [];
    $pageToken = '';
    do {
        $q = "'" . $carpetaId . "' in parents and trashed = false";
        $url = GOOGLE_DRIVE_API . '/files?q=' . urlencode($q)
            . '&fields=nextPageToken,files(id,name,mimeType,size,modifiedTime)&pageSize=100'
            . ($pageToken !== '' ? '&pageToken=' . urlencode($pageToken) : '');
        $datos = google_get_json_($url, $token, 'listar tu carpeta en Drive');
        $lista = is_array($datos['files'] ?? null) ? $datos['files'] : [];
        foreach ($lista as $f) {
            if (!is_array($f)) continue;
            if ((string)($f['mimeType'] ?? '') === 'application/vnd.google-apps.folder') continue;
            $archivos[] = $f;
        }
        $pageToken = (string)($datos['nextPageToken'] ?? '');
    } while ($pageToken !== '' && count($archivos) < 1000);
    return $archivos;
}

/* Fase 37: lista recursiva de la carpeta del alumno (archivos y
   carpetas). Devuelve ['archivos' => [...], 'carpetas' => [...],
   'visitadas' => [...]]: cada archivo con su carpeta de Drive
   (carpeta_drive_id), cada carpeta con su padre (padre_drive_id), y
   las carpetas cuyo contenido se llegó a listar (la raíz y cada
   carpeta que se sacó de la cola). La sincronización solo borra filas
   de carpetas visitadas: si se llega al tope (1000 elementos), lo que
   no se vio se conserva, como hacía la lista plana de la Fase 27. */
function arc_drive_listar_recursivo_($token, $carpetaId) {
    $archivos = [];
    $carpetas = [];
    $visitadas = [];
    $cola = [['id' => $carpetaId, 'padre' => null]];
    $tope = false;
    while (!empty($cola) && !$tope) {
        $actual = array_shift($cola);
        $visitadas[$actual['id']] = true;
        $pageToken = '';
        do {
            $q = "'" . $actual['id'] . "' in parents and trashed = false";
            $url = GOOGLE_DRIVE_API . '/files?q=' . urlencode($q)
                . '&fields=nextPageToken,files(id,name,mimeType,size,modifiedTime)&pageSize=100'
                . ($pageToken !== '' ? '&pageToken=' . urlencode($pageToken) : '');
            $datos = google_get_json_($url, $token, 'listar tu carpeta en Drive');
            $lista = is_array($datos['files'] ?? null) ? $datos['files'] : [];
            foreach ($lista as $f) {
                if (!is_array($f)) continue;
                $fid = (string)($f['id'] ?? '');
                if ($fid === '') continue;
                if ((string)($f['mimeType'] ?? '') === 'application/vnd.google-apps.folder') {
                    $carpetas[] = [
                        'id' => $fid,
                        'name' => (string)($f['name'] ?? ''),
                        'padre_drive_id' => $actual['id'],
                    ];
                    $cola[] = ['id' => $fid, 'padre' => $actual['id']];
                } else {
                    $f['carpeta_drive_id'] = $actual['id'];
                    $archivos[] = $f;
                }
                if (count($archivos) + count($carpetas) >= 1000) {
                    $tope = true;
                    break;
                }
            }
            $pageToken = (string)($datos['nextPageToken'] ?? '');
        } while ($pageToken !== '' && !$tope);
    }
    return ['archivos' => $archivos, 'carpetas' => $carpetas, 'visitadas' => $visitadas];
}

/* Fecha ISO 8601 de Drive (modifiedTime) a DATETIME de MySQL; null si
   no se puede leer (entonces se usa la hora actual al insertar). */
function arc_fecha_drive_($iso) {
    $iso = trim((string)$iso);
    if ($iso === '') return null;
    $t = strtotime($iso);
    if ($t === false) return null;
    return gmdate('Y-m-d H:i:s', $t);
}

/* Sincroniza la tabla con la carpeta de Drive del alumno (Fase 27).
   Devuelve true si se sincronizó, false si Drive falló (entonces la
   lista sale de la tabla tal como está, sin borrar ni agregar nada).
   - Archivos de la carpeta sin fila → se insertan con nombre, tamaño,
     tipo y fecha TOMADOS DE DRIVE (el nombre se usa tal cual lo puso
     el maestro en Drive, sin limpiarlo; solo se recorta a 200).
   - Filas cuyo archivo ya no está en la carpeta → se borran.
   - Nombre, tamaño o tipo cambiados en Drive → la fila se actualiza.
   - Si la carpeta del alumno ya no existe, se trata como vacía: las
     filas se borran porque sus archivos ya no están.
   - Si un archivo se movió de la carpeta de otro alumno a esta, su
     fila cambia de alumno (no se duplica: drive_file_id es UNIQUE).
   La carpeta de Drive NUNCA se modifica: solo se lee. Todo el
   cambio de la tabla va en una transacción: si algo falla a la mitad,
   no queda nada a medias.
   Fase 37 — recursiva: recorre la carpeta del alumno y sus
   subcarpetas (arc_drive_listar_recursivo_). Las carpetas de Drive
   sin fila se insertan (padres antes que hijos); las filas de carpeta
   que ya no están en Drive se borran con sus archivos y subcarpetas
   (decisión 12: si una carpeta desaparece de Drive, su fila y las de
   sus archivos se borran, igual que hoy con un archivo). Solo se
   borra de carpetas visitadas: si el recorrido llegó al tope, lo que
   no se vio se conserva. Un archivo movido a otra carpeta del mismo
   alumno actualiza su carpeta_id. */
function arc_sincronizar_($pdo, $token, $s) {
    $alumno = arc_alumno_($pdo, $s['alumno_id']);
    if (!$alumno) return false;
    $carpetaAlumno = (string)$alumno['apellidos'] . ' ' . (string)$alumno['nombre'];
    $carpetaId = arc_carpeta_alumno_leer_(
        $token, (string)$alumno['nivel'], (string)$alumno['grado'], $carpetaAlumno
    );
    $enDrive = ($carpetaId === '')
        ? ['archivos' => [], 'carpetas' => [], 'visitadas' => []]
        : arc_drive_listar_recursivo_($token, $carpetaId);
    $enDrivePorId = [];
    foreach ($enDrive['archivos'] as $f) {
        $id = (string)($f['id'] ?? '');
        if ($id === '') continue;
        $enDrivePorId[$id] = $f;
    }
    $enDriveCarpetas = [];
    foreach ($enDrive['carpetas'] as $c) {
        $enDriveCarpetas[(string)$c['id']] = $c;
    }
    $visitadas = $enDrive['visitadas'];
    $stmt = $pdo->prepare(
        'SELECT id, drive_file_id, nombre, tamano, tipo, carpeta_id FROM archivos_alumno
         WHERE alumno_id = :a'
    );
    $stmt->execute([':a' => $s['alumno_id']]);
    $enTabla = [];
    while ($r = $stmt->fetch()) {
        $enTabla[(string)$r['drive_file_id']] = $r;
    }
    $stmtC = $pdo->prepare(
        'SELECT id, drive_folder_id, nombre, padre_id FROM carpetas_alumno
         WHERE alumno_id = :a'
    );
    $stmtC->execute([':a' => $s['alumno_id']]);
    $enTablaCarpetas = [];
    while ($r = $stmtC->fetch()) {
        $enTablaCarpetas[(string)$r['drive_folder_id']] = $r;
    }
    /* Carpetas a borrar: su padre fue visitado y ya no están en Drive
       (la raíz cuenta como visitada aunque falte: si la carpeta del
       alumno ya no existe, todo se borra, como antes). Los hijos de
       una carpeta borrada se borran también (su padre ya no existe). */
    $borrarCarpetas = [];
    $cambio = true;
    while ($cambio) {
        $cambio = false;
        foreach ($enTablaCarpetas as $driveId => $r) {
            if (isset($borrarCarpetas[$driveId])) continue;
            if (isset($enDriveCarpetas[$driveId])) continue;
            $padreId = $r['padre_id'];
            if ($padreId === null) {
                $padreVisitado = ($carpetaId === '' || isset($visitadas[$carpetaId]));
            } else {
                $padreDrive = null;
                foreach ($enTablaCarpetas as $d2 => $r2) {
                    if ((int)$r2['id'] === (int)$padreId) { $padreDrive = $d2; break; }
                }
                $padreVisitado = $padreDrive !== null
                    && (isset($borrarCarpetas[$padreDrive]) || isset($visitadas[$padreDrive]));
            }
            if ($padreVisitado) {
                $borrarCarpetas[$driveId] = (int)$r['id'];
                $cambio = true;
            }
        }
    }
    $pdo->beginTransaction();
    try {
        /* Carpetas borradas de Drive: se borran sus filas y las de
           sus archivos (la carpeta ya no existe, sus archivos
           tampoco). */
        foreach ($borrarCarpetas as $driveId => $filaId) {
            $delA = $pdo->prepare(
                'DELETE FROM archivos_alumno WHERE alumno_id = :a AND carpeta_id = :c'
            );
            $delA->execute([':a' => $s['alumno_id'], ':c' => $filaId]);
            $delC = $pdo->prepare(
                'DELETE FROM carpetas_alumno WHERE id = :id AND alumno_id = :a'
            );
            $delC->execute([':id' => $filaId, ':a' => $s['alumno_id']]);
        }
        /* Filas de archivo cuyo archivo ya no está en su carpeta
           visitada: se borran (esto también limpia todo si la
           carpeta del alumno ya no existe). Los archivos de una
           carpeta ya borrada arriba no se vuelven a tocar. */
        $borrarCarpetasFila = [];
        foreach ($borrarCarpetas as $filaId) $borrarCarpetasFila[(int)$filaId] = true;
        foreach ($enTabla as $driveId => $r) {
            if (isset($enDrivePorId[$driveId])) continue;
            if (isset($borrarCarpetasFila[(int)($r['carpeta_id'] ?? 0)])) continue;
            $carpetaFila = $r['carpeta_id'];
            if ($carpetaFila === null) {
                $visitada = ($carpetaId === '' || isset($visitadas[$carpetaId]));
            } else {
                $carpetaDrive = null;
                foreach ($enTablaCarpetas as $d2 => $r2) {
                    if ((int)$r2['id'] === (int)$carpetaFila) { $carpetaDrive = $d2; break; }
                }
                $visitada = $carpetaDrive !== null && isset($visitadas[$carpetaDrive]);
            }
            if (!$visitada) continue;
            $del = $pdo->prepare(
                'DELETE FROM archivos_alumno WHERE id = :id AND alumno_id = :a'
            );
            $del->execute([':id' => $r['id'], ':a' => $s['alumno_id']]);
        }
        /* Carpetas de Drive: se insertan o actualizan (padres antes
           que hijos; si el padre aún no está, se deja para otra
           vuelta). El mapa drive → fila incluye las filas que quedan
           y las que se crean aquí. */
        $mapDriveAFila = [];
        foreach ($enTablaCarpetas as $driveId => $r) {
            if (isset($borrarCarpetas[$driveId])) continue;
            $mapDriveAFila[$driveId] = (int)$r['id'];
        }
        $pendientes = $enDriveCarpetas;
        $progreso = true;
        while (!empty($pendientes) && $progreso) {
            $progreso = false;
            foreach ($pendientes as $driveId => $c) {
                $padreDrive = (string)($c['padre_drive_id'] ?? '');
                if ($padreDrive === $carpetaId) {
                    $padreFila = null;
                } elseif (isset($mapDriveAFila[$padreDrive])) {
                    $padreFila = $mapDriveAFila[$padreDrive];
                } else {
                    continue;
                }
                $nombre = trim((string)($c['name'] ?? ''));
                if ($nombre === '') $nombre = 'carpeta';
                $partes = preg_split('//u', $nombre, -1, PREG_SPLIT_NO_EMPTY);
                if (is_array($partes) && count($partes) > 200) {
                    $nombre = implode('', array_slice($partes, 0, 200));
                }
                if (isset($enTablaCarpetas[$driveId])) {
                    $r = $enTablaCarpetas[$driveId];
                    if ((string)$r['nombre'] !== $nombre
                        || (int)($r['padre_id'] ?? 0) !== (int)($padreFila ?? 0)) {
                        $upd = $pdo->prepare(
                            'UPDATE carpetas_alumno SET nombre = :n, padre_id = :p
                             WHERE id = :id AND alumno_id = :a'
                        );
                        $upd->execute([':n' => $nombre, ':p' => $padreFila,
                                       ':id' => $r['id'], ':a' => $s['alumno_id']]);
                    }
                    $mapDriveAFila[$driveId] = (int)$r['id'];
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO carpetas_alumno (alumno_id, drive_folder_id, nombre, padre_id)
                         VALUES (:a, :d, :n, :p)'
                    );
                    $ins->execute([':a' => $s['alumno_id'], ':d' => $driveId,
                                   ':n' => $nombre, ':p' => $padreFila]);
                    $mapDriveAFila[$driveId] = (int)$pdo->lastInsertId();
                }
                unset($pendientes[$driveId]);
                $progreso = true;
            }
        }
        /* Archivos de la carpeta: nuevos se insertan, cambiados se
           actualizan (también si cambiaron de carpeta). Un archivo
           movido desde otro alumno reasigna su fila (drive_file_id
           es UNIQUE, nunca se duplica). */
        foreach ($enDrivePorId as $driveId => $f) {
            $nombre = trim((string)($f['name'] ?? ''));
            if ($nombre === '') $nombre = 'archivo';
            $partes = preg_split('//u', $nombre, -1, PREG_SPLIT_NO_EMPTY);
            if (is_array($partes) && count($partes) > 200) {
                $nombre = implode('', array_slice($partes, 0, 200));
            }
            $tamano = (int)($f['size'] ?? 0);
            $tipo = (string)($f['mimeType'] ?? '');
            $creado = arc_fecha_drive_((string)($f['modifiedTime'] ?? ''));
            if ($creado === null) $creado = gmdate('Y-m-d H:i:s');
            $carpetaDrive = (string)($f['carpeta_drive_id'] ?? '');
            $carpetaFila = ($carpetaDrive === '' || $carpetaDrive === $carpetaId)
                ? null : ($mapDriveAFila[$carpetaDrive] ?? null);
            if (isset($enTabla[$driveId])) {
                $r = $enTabla[$driveId];
                if ((string)$r['nombre'] !== $nombre || (int)$r['tamano'] !== $tamano
                    || (string)$r['tipo'] !== $tipo
                    || (int)($r['carpeta_id'] ?? 0) !== (int)($carpetaFila ?? 0)) {
                    $upd = $pdo->prepare(
                        'UPDATE archivos_alumno SET nombre = :n, tamano = :t, tipo = :m,
                         carpeta_id = :c WHERE id = :id AND alumno_id = :a'
                    );
                    $upd->execute([':n' => $nombre, ':t' => $tamano, ':m' => $tipo,
                                   ':c' => $carpetaFila, ':id' => $r['id'],
                                   ':a' => $s['alumno_id']]);
                }
                continue;
            }
            $otro = $pdo->prepare(
                'SELECT id FROM archivos_alumno WHERE drive_file_id = :d LIMIT 1'
            );
            $otro->execute([':d' => $driveId]);
            $existe = $otro->fetch();
            if ($existe) {
                $reasignar = $pdo->prepare(
                    'UPDATE archivos_alumno SET alumno_id = :a, nombre = :n, tamano = :t,
                     tipo = :m, creado_en = :c, carpeta_id = :cf WHERE id = :id'
                );
                $reasignar->execute([':a' => $s['alumno_id'], ':n' => $nombre,
                                     ':t' => $tamano, ':m' => $tipo, ':c' => $creado,
                                     ':cf' => $carpetaFila, ':id' => $existe['id']]);
                continue;
            }
            $ins = $pdo->prepare(
                'INSERT INTO archivos_alumno (alumno_id, drive_file_id, nombre, tamano, tipo, creado_en, carpeta_id)
                 VALUES (:a, :d, :n, :t, :m, :c, :cf)'
            );
            $ins->execute([':a' => $s['alumno_id'], ':d' => $driveId, ':n' => $nombre,
                           ':t' => $tamano, ':m' => $tipo, ':c' => $creado,
                           ':cf' => $carpetaFila]);
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        return false;
    }
    return true;
}

/* Fase 37: una carpeta de la tabla SOLO si es del alumno de la
   sesión (como arc_archivo_de_alumno_). Devuelve la fila o null. */
function arc_carpeta_de_alumno_($pdo, $id, $alumno_id) {
    $stmt = $pdo->prepare(
        'SELECT id, drive_folder_id, nombre, padre_id FROM carpetas_alumno
         WHERE id = :id AND alumno_id = :a LIMIT 1'
    );
    $stmt->execute([':id' => $id, ':a' => $alumno_id]);
    $f = $stmt->fetch();
    return $f ?: null;
}

/* Fase 37: la ruta (migas) de una carpeta: de la raíz a la carpeta,
   cada miga con id y nombre. La raíz es ['id' => 0, 'nombre' =>
   'Mi nube']. Devuelve [] si la carpeta no es del alumno. */
function arc_carpeta_ruta_($pdo, $carpetaId, $alumno_id) {
    $ruta = [['id' => 0, 'nombre' => 'Mi nube']];
    if ((int)$carpetaId <= 0) return $ruta;
    $migas = [];
    $actual = (int)$carpetaId;
    $visto = [];
    while ($actual > 0 && !isset($visto[$actual])) {
        $visto[$actual] = true;
        $f = arc_carpeta_de_alumno_($pdo, $actual, $alumno_id);
        if (!$f) return [];
        array_unshift($migas, ['id' => (int)$f['id'], 'nombre' => (string)$f['nombre']]);
        $actual = (int)($f['padre_id'] ?? 0);
    }
    return array_merge($ruta, $migas);
}

/* Fase 37: una carpeta lista para el frente (id, nombre, padre_id,
   creado_en). */
function arc_carpeta_a_json_($fila) {
    return [
        'id' => (int)$fila['id'],
        'nombre' => (string)$fila['nombre'],
        'padre_id' => $fila['padre_id'] !== null ? (int)$fila['padre_id'] : null,
        'creado_en' => (string)($fila['creado_en'] ?? ''),
    ];
}

/* Borra un archivo de Drive. Un 404 (ya no estaba) se acepta como
   borrado: la fila de la tabla se borra igual. */
function arc_drive_borrar_($token, $driveId) {
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $ch = curl_init(GOOGLE_DRIVE_API . '/files/' . rawurlencode($driveId));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    $cuerpo = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($cuerpo === false) {
        throw new Exception('No se pudo conectar con Google (' . $err . ').');
    }
    if ($http === 200 || $http === 204 || $http === 404) return;
    $datos = json_decode((string)$cuerpo, true);
    if (!is_array($datos)) $datos = [];
    throw new Exception(google_error_mensaje_($datos, $http, 'borrar el archivo de Drive'));
}

/* ==================== listar (GET, sesión de alumno) ==================== */
/* Sus archivos, del más nuevo al más viejo. NUNCA se devuelve el ID
   de Drive: el frente solo conoce el id de la fila.
   Fase 27: antes de leer la tabla se sincroniza con Drive (la
   carpeta del alumno contra la tabla). Si Drive no responde, el
   token falló o Google no está configurado, la sincronización se
   salta en silencio y la lista sale de la tabla tal como está: un
   fallo de conexión no vacía la nube de nadie. Por eso aquí NO se
   usa google_exigir_configurado_() (que termina la petición con
   error) sino google_configurado_() y un try/catch. */
if ($accion === 'listar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = arc_exigir_();
    /* Fase 37: ?carpeta_id= → lista esa carpeta (0 o ausente = raíz).
       La carpeta debe ser del alumno: una ajena se ve igual que si
       no existiera (404). Fase 38: ?todos=1 → lista PLANA: todos los
       archivos del alumno, estén o no dentro de una carpeta (las
       carpetas se quitan por el momento); sin filtro de carpeta, sin
       carpetas en la respuesta y ruta fija en la raíz. La
       sincronización con Drive sigue igual (recursiva, toda la nube). */
    $todos = (int)($_GET['todos'] ?? 0) === 1;
    $carpetaId = $todos ? 0 : (int)($_GET['carpeta_id'] ?? 0);
    $carpetaActual = null;
    if ($carpetaId > 0) {
        $carpetaActual = arc_carpeta_de_alumno_($pdo, $carpetaId, $s['alumno_id']);
        if (!$carpetaActual) responder_error('Esa carpeta no existe en tu nube.', 404);
    }
    /* Fase 49: en vista previa no se sincroniza con Drive (la
       sincronización escribe en la tabla y puede crear carpetas);
       la lista sale de la tabla, último estado sincronizado. */
    if (empty($s['vista_previa']) && google_configurado_()) {
        try {
            $token = google_access_token_();
            arc_sincronizar_($pdo, $token, $s);
        } catch (Exception $e) {
            /* Drive no respondió: la lista sale de la tabla. */
        }
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, tamano, tipo, creado_en FROM archivos_alumno
             WHERE alumno_id = :a'
            . ($todos ? '' : ' AND ' . ($carpetaId > 0 ? 'carpeta_id = :c' : 'carpeta_id IS NULL'))
            . ' ORDER BY creado_en DESC, id DESC'
        );
        $stmt->execute(($todos || $carpetaId <= 0)
            ? [':a' => $s['alumno_id']]
            : [':a' => $s['alumno_id'], ':c' => $carpetaId]);
        $lista = [];
        while ($r = $stmt->fetch()) {
            $lista[] = [
                'id' => (int)$r['id'],
                'nombre' => (string)$r['nombre'],
                'tamano' => (int)$r['tamano'],
                'tipo' => (string)$r['tipo'],
                'creado_en' => (string)$r['creado_en'],
            ];
        }
        /* Fase 38: en modo plano no hay carpetas en la respuesta. */
        $carpetas = [];
        if (!$todos) {
            $stmtC = $pdo->prepare(
                'SELECT id, nombre, padre_id, creado_en FROM carpetas_alumno
                 WHERE alumno_id = :a AND '
                . ($carpetaId > 0 ? 'padre_id = :c' : 'padre_id IS NULL')
                . ' ORDER BY nombre ASC, id ASC'
            );
            $stmtC->execute($carpetaId > 0
                ? [':a' => $s['alumno_id'], ':c' => $carpetaId]
                : [':a' => $s['alumno_id']]);
            while ($r = $stmtC->fetch()) {
                $carpetas[] = arc_carpeta_a_json_($r);
            }
        }
        /* La sincronización pudo borrar la carpeta que se estaba
           viendo (si desapareció de Drive): entonces la ruta sale
           vacía y se responde 404, como si no existiera. Fase 38: en
           modo plano la ruta es siempre la raíz. */
        $ruta = $todos
            ? [['id' => 0, 'nombre' => 'Mi nube']]
            : arc_carpeta_ruta_($pdo, $carpetaId, $s['alumno_id']);
        if ($carpetaId > 0 && $ruta === []) {
            responder_error('Esa carpeta no existe en tu nube.', 404);
        }
    } catch (Exception $e) {
        responder_error('No se pudieron cargar tus archivos.', 500);
    }
    responder_json([
        'ok' => true,
        'total' => count($lista),
        'archivos' => $lista,
        'carpetas' => $carpetas,
        'carpeta_actual' => $carpetaActual ? arc_carpeta_a_json_($carpetaActual) : null,
        'ruta' => $ruta,
    ]);
}

/* ==================== recientes (GET, sesión de alumno) ==================== */
/* Fase 28: «Archivos recientes» de Inicio. Los 3 archivos más nuevos
   del alumno (id, nombre, tamano, creado_en). Lee SOLO la tabla, sin
   sincronizar con Drive: la sincronización de la Fase 27 (unas 6
   llamadas a Google) se hace al abrir «Mis archivos», no cada vez
   que el alumno entra a su panel. Si el maestro acaba de agregar un
   archivo en Drive, aparece en recientes después de que el alumno
   abra «Mis archivos» una vez. Nunca devuelve el ID de Drive. */
if ($accion === 'recientes' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = arc_exigir_();
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, tamano, creado_en FROM archivos_alumno
             WHERE alumno_id = :a ORDER BY creado_en DESC, id DESC LIMIT 3'
        );
        $stmt->execute([':a' => $s['alumno_id']]);
        $lista = [];
        while ($r = $stmt->fetch()) {
            $lista[] = [
                'id' => (int)$r['id'],
                'nombre' => (string)$r['nombre'],
                'tamano' => (int)$r['tamano'],
                'creado_en' => (string)$r['creado_en'],
            ];
        }
    } catch (Exception $e) {
        responder_error('No se pudieron cargar tus archivos recientes.', 500);
    }
    responder_json(['ok' => true, 'total' => count($lista), 'archivos' => $lista]);
}

/* ==================== subir (POST multipart, sesión de alumno) ==================== */
if ($accion === 'subir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = arc_exigir_();
    arc_bloquear_vista_previa_($s, 'subir archivos a la nube del alumno');
    $driveId = '';
    try {
        if (!isset($_FILES['archivo'])) {
            throw new Exception('Elige el archivo que quieres subir.');
        }
        $archivo = $_FILES['archivo'];
        if (!is_array($archivo)) {
            throw new Exception('No se pudo subir el archivo. Inténtalo de nuevo.');
        }
        $codigoError = (int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($codigoError === UPLOAD_ERR_INI_SIZE || $codigoError === UPLOAD_ERR_FORM_SIZE) {
            throw new Exception('El archivo es demasiado grande (máximo 10 MB).');
        }
        if ($codigoError !== UPLOAD_ERR_OK) {
            throw new Exception('No se pudo subir el archivo. Inténtalo de nuevo.');
        }
        $rutaTmp = (string)($archivo['tmp_name'] ?? '');
        if ($rutaTmp === '' || !is_uploaded_file($rutaTmp)) {
            throw new Exception('No se pudo subir el archivo. Inténtalo de nuevo.');
        }
        $tamano = (int)($archivo['size'] ?? 0);
        if ($tamano < 1 || $tamano > ARC_MAX_BYTES) {
            throw new Exception('El archivo es demasiado grande (máximo 10 MB).');
        }
        $nombreOriginal = (string)($archivo['name'] ?? '');
        $extension = arc_extension_($nombreOriginal);
        if ($extension === '' || !isset($GLOBALS['ARC_EXTS'][$extension])) {
            if (in_array($extension, $GLOBALS['ARC_EXTS_BLOQUEADAS'], true)) {
                throw new Exception('Ese tipo de archivo no se puede subir por seguridad.');
            }
            throw new Exception('El archivo debe ser documento, PDF, imagen, presentación, hoja de cálculo o zip.');
        }
        $mime = $GLOBALS['ARC_EXTS'][$extension];
        $nombre = arc_limpiar_nombre_($nombreOriginal);
        /* La extensión del nombre limpio debe seguir siendo la
           permitida: si la limpieza la quitó, se rechaza. */
        if (arc_extension_($nombre) !== $extension) {
            throw new Exception('El nombre del archivo no se ve válido. Cámbiale el nombre e inténtalo de nuevo.');
        }
        $alumno = arc_alumno_($pdo, $s['alumno_id']);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        /* Fase 37: subir dentro de una carpeta (de Drive y de la
           tabla). La carpeta debe ser del alumno: una ajena se ve
           igual que si no existiera (404). */
        $carpetaFila = null;
        $carpetaSubir = (int)($_POST['carpeta_id'] ?? 0);
        if ($carpetaSubir > 0) {
            $carpetaFila = arc_carpeta_de_alumno_($pdo, $carpetaSubir, $s['alumno_id']);
            if (!$carpetaFila) responder_error('Esa carpeta no existe en tu nube.', 404);
        }
        $bytes = file_get_contents($rutaTmp);
        if ($bytes === false || $bytes === '') {
            throw new Exception('No se pudo leer el archivo subido. Inténtalo de nuevo.');
        }
        google_exigir_configurado_('subir el archivo a tu nube');
        $token = google_access_token_();
        $carpetaAlumno = (string)$alumno['apellidos'] . ' ' . (string)$alumno['nombre'];
        $carpetaId = arc_carpeta_alumno_(
            $token, (string)$alumno['nivel'], (string)$alumno['grado'], $carpetaAlumno
        );
        if ($carpetaFila) $carpetaId = (string)$carpetaFila['drive_folder_id'];
        $creado = google_drive_subir_(
            ['name' => $nombre, 'parents' => [$carpetaId]],
            $bytes,
            $mime,
            $token,
            'subir el archivo a tu nube'
        );
        $driveId = (string)($creado['id'] ?? '');
        if ($driveId === '') throw new Exception('Google recibió el archivo pero no devolvió su ID.');
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO archivos_alumno (alumno_id, drive_file_id, nombre, tamano, tipo, carpeta_id)
                 VALUES (:a, :d, :n, :t, :m, :c)'
            );
            $stmt->execute([
                ':a' => $s['alumno_id'], ':d' => $driveId, ':n' => $nombre,
                ':t' => $tamano, ':m' => $mime,
                ':c' => $carpetaFila ? (int)$carpetaFila['id'] : null,
            ]);
            $id = (int)$pdo->lastInsertId();
        } catch (Exception $e2) {
            /* El archivo ya está en Drive pero no se guardó el
               registro: se borra de Drive para no dejarlo huérfano. */
            try { arc_drive_borrar_($token, $driveId); } catch (Exception $e3) {}
            throw new Exception('No se pudo guardar tu archivo. Inténtalo de nuevo.');
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'id' => $id, 'nombre' => $nombre,
        'tamano' => $tamano, 'tipo' => $mime]);
}

/* ==================== descargar (GET, sesión de alumno) ==================== */
/* Entrega el archivo SOLO si es del alumno de la sesión. El id es el
   de la fila de la tabla, nunca el ID de Drive. Fase 27: un archivo
   nativo de Google (Doc, Hoja o Presentación que el maestro creó
   directamente en Drive) se exporta a su formato de Office
   equivalente; otro tipo nativo (formulario, dibujo, etc.) no se
   puede descargar así y se avisa con un mensaje claro. */
if ($accion === 'descargar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $s = arc_exigir_();
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) responder_error('Ese archivo no existe en tu nube.', 404);
    $fila = arc_archivo_de_alumno_($pdo, $id, $s['alumno_id']);
    if (!$fila) responder_error('Ese archivo no existe en tu nube.', 404);
    $tipo = (string)$fila['tipo'];
    $nombreDescarga = (string)$fila['nombre'];
    try {
        google_exigir_configurado_('descargar el archivo de tu nube');
        $token = google_access_token_();
        if (isset($GLOBALS['ARC_EXPORTAR'][$tipo])) {
            /* Nativo de Google: se exporta (no vale alt=media). */
            list($mimeExport, $extExport) = $GLOBALS['ARC_EXPORTAR'][$tipo];
            $bytes = google_get_binario_(
                GOOGLE_DRIVE_API . '/files/' . rawurlencode((string)$fila['drive_file_id'])
                . '/export?mimeType=' . urlencode($mimeExport),
                $token,
                'descargar el archivo de tu nube'
            );
            $tipo = $mimeExport;
            if (arc_extension_($nombreDescarga) !== ltrim($extExport, '.')) {
                $nombreDescarga .= $extExport;
            }
        } elseif (strpos($tipo, 'application/vnd.google-apps.') === 0) {
            responder_error('Ese archivo es de Google (por ejemplo un formulario o un dibujo) y no se puede descargar así. Pídele a tu maestro que te lo pase en otro formato.', 400);
        } else {
            $bytes = google_get_binario_(
                GOOGLE_DRIVE_API . '/files/' . rawurlencode((string)$fila['drive_file_id']) . '?alt=media',
                $token,
                'descargar el archivo de tu nube'
            );
        }
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    /* Primero se trae el archivo y luego se mandan las cabeceras:
       si Google falla, el error llega como JSON y no como un archivo
       a medias. */
    $nombreSeguro = str_replace(['"', "\r", "\n"], '', $nombreDescarga);
    header('Content-Type: ' . $tipo);
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: attachment; filename="' . $nombreSeguro . '"; filename*=UTF-8\'\'' . rawurlencode($nombreDescarga));
    header('Cache-Control: private, no-store');
    echo $bytes;
    exit;
}

/* ==================== eliminar (POST, sesión de alumno) ==================== */
/* Borra de Drive Y de la tabla. Solo el archivo del alumno de la
   sesión: uno ajeno se ve igual que si no existiera. */
if ($accion === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = arc_exigir_();
    arc_bloquear_vista_previa_($s, 'eliminar archivos de la nube del alumno');
    $datos = arc_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese archivo no existe en tu nube.', 404);
    $fila = arc_archivo_de_alumno_($pdo, $id, $s['alumno_id']);
    if (!$fila) responder_error('Ese archivo no existe en tu nube.', 404);
    try {
        google_exigir_configurado_('eliminar el archivo de tu nube');
        $token = google_access_token_();
        arc_drive_borrar_($token, (string)$fila['drive_file_id']);
        $stmt = $pdo->prepare(
            'DELETE FROM archivos_alumno WHERE id = :id AND alumno_id = :a'
        );
        $stmt->execute([':id' => $id, ':a' => $s['alumno_id']]);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== crear_carpeta (POST, sesión de alumno) ==================== */
/* Fase 37: crea una carpeta en Drive (dentro de la carpeta del alumno
   o de otra carpeta suya) y su fila en `carpetas_alumno`. El nombre
   se limpia como el de un archivo (sin rutas ni caracteres
   peligrosos); un nombre igual entre hermanos se rechaza con 400
   (Drive permitiría dos carpetas con el mismo nombre y la lista se
   confundiría). Si Drive falla después de crear la carpeta, la fila
   no se guarda y la carpeta queda huérfana en Drive: la
   sincronización la recogerá al abrir la lista (su fila se crea
   sola), así que no se pierde. */
if ($accion === 'crear_carpeta' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = arc_exigir_();
    arc_bloquear_vista_previa_($s, 'crear carpetas en la nube del alumno');
    $datos = arc_leer_json();
    $nombreCrudo = trim((string)($datos['nombre'] ?? ''));
    if ($nombreCrudo === '') {
        responder_error('Ponle un nombre a la carpeta.', 400);
    }
    $nombre = arc_limpiar_nombre_($nombreCrudo);
    /* arc_limpiar_nombre_ devuelve 'archivo' cuando el nombre no
       tiene nada válido: solo se rechaza si el usuario no escribió
       «archivo» tal cual. */
    if ($nombre === 'archivo' && $nombreCrudo !== 'archivo') {
        responder_error('Ponle un nombre válido a la carpeta.', 400);
    }
    if (arc_largo_($nombre) > 200) {
        responder_error('El nombre de la carpeta es demasiado largo.', 400);
    }
    $padreId = (int)($datos['padre_id'] ?? 0);
    $padreFila = null;
    if ($padreId > 0) {
        $padreFila = arc_carpeta_de_alumno_($pdo, $padreId, $s['alumno_id']);
        if (!$padreFila) responder_error('Esa carpeta no existe en tu nube.', 404);
    }
    try {
        $dup = $pdo->prepare(
            'SELECT id FROM carpetas_alumno WHERE alumno_id = :a AND '
            . ($padreId > 0 ? 'padre_id = :p' : 'padre_id IS NULL')
            . ' AND nombre = :n LIMIT 1'
        );
        $dup->execute($padreId > 0
            ? [':a' => $s['alumno_id'], ':p' => $padreId, ':n' => $nombre]
            : [':a' => $s['alumno_id'], ':n' => $nombre]);
        if ($dup->fetch()) {
            responder_error('Ya hay una carpeta con ese nombre aquí.', 400);
        }
        $alumno = arc_alumno_($pdo, $s['alumno_id']);
        if (!$alumno) {
            responder_error('Tu cuenta ya no está en la lista de alumnos. Pídele a tu maestro que la revise.', 403);
        }
        google_exigir_configurado_('crear la carpeta en tu nube');
        $token = google_access_token_();
        $carpetaAlumno = (string)$alumno['apellidos'] . ' ' . (string)$alumno['nombre'];
        $padreDrive = arc_carpeta_alumno_(
            $token, (string)$alumno['nivel'], (string)$alumno['grado'], $carpetaAlumno
        );
        if ($padreFila) $padreDrive = (string)$padreFila['drive_folder_id'];
        $driveId = arc_drive_crear_carpeta_($token, $padreDrive, $nombre);
        $ins = $pdo->prepare(
            'INSERT INTO carpetas_alumno (alumno_id, drive_folder_id, nombre, padre_id)
             VALUES (:a, :d, :n, :p)'
        );
        $ins->execute([
            ':a' => $s['alumno_id'], ':d' => $driveId, ':n' => $nombre,
            ':p' => $padreFila ? (int)$padreFila['id'] : null,
        ]);
        $id = (int)$pdo->lastInsertId();
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'id' => $id, 'nombre' => $nombre,
        'padre_id' => $padreFila ? (int)$padreFila['id'] : null]);
}

/* ==================== eliminar_carpeta (POST, sesión de alumno) ==================== */
/* Fase 37: borra una carpeta de Drive Y su fila, solo si está vacía
   (sin archivos ni subcarpetas). Si tiene algo dentro, el servidor
   responde 400 y no borra nada: primero se sacan o se borran sus
   archivos. Un 404 de Drive (ya no estaba) se acepta como borrado,
   igual que con los archivos. */
if ($accion === 'eliminar_carpeta' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $s = arc_exigir_();
    arc_bloquear_vista_previa_($s, 'eliminar carpetas de la nube del alumno');
    $datos = arc_leer_json();
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Esa carpeta no existe en tu nube.', 404);
    $fila = arc_carpeta_de_alumno_($pdo, $id, $s['alumno_id']);
    if (!$fila) responder_error('Esa carpeta no existe en tu nube.', 404);
    try {
        $hijos = $pdo->prepare(
            'SELECT COUNT(*) FROM carpetas_alumno WHERE alumno_id = :a AND padre_id = :p'
        );
        $hijos->execute([':a' => $s['alumno_id'], ':p' => $id]);
        $archivos = $pdo->prepare(
            'SELECT COUNT(*) FROM archivos_alumno WHERE alumno_id = :a AND carpeta_id = :c'
        );
        $archivos->execute([':a' => $s['alumno_id'], ':c' => $id]);
        if ((int)$hijos->fetchColumn() > 0 || (int)$archivos->fetchColumn() > 0) {
            responder_error('La carpeta no está vacía. Saca o borra primero lo que tiene dentro.', 400);
        }
        google_exigir_configurado_('eliminar la carpeta de tu nube');
        $token = google_access_token_();
        arc_drive_borrar_($token, (string)$fila['drive_folder_id']);
        $stmt = $pdo->prepare(
            'DELETE FROM carpetas_alumno WHERE id = :id AND alumno_id = :a'
        );
        $stmt->execute([':id' => $id, ':a' => $s['alumno_id']]);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true, 'id' => $id]);
}

/* Una acción conocida con el método equivocado se rechaza con 405
   (patrón de api/cuentas-alumno.php, Fase 21b). */
if (in_array($accion, ['listar', 'subir', 'descargar', 'eliminar', 'crear_carpeta', 'eliminar_carpeta'], true)) {
    responder_error('Esa acción no acepta este método.', 405);
}

responder_error('Acción no válida.', 400);

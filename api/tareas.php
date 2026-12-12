<?php
/* ==========================================================================
   api/tareas.php — Gestión Escolar V 3.2 (Fase 39, Zona de tareas)

   Zona de tareas estilo Classroom: el maestro crea tareas para un grupo
   (nivel + grado de la sesión, nunca de un parámetro del cliente), los
   alumnos entregan archivos (desde «Mi nube» o subiendo uno nuevo) y/o
   texto según el tipo de la tarea, el maestro califica de 0 a 10 y la
   nota cae en Calificaciones con su tema (decisión 5 de Josué), y los
   comentarios son privados (solo ese alumno y el maestro, decisión 6).

   Las 9 decisiones de Josué (10 dic 2026 23:39) que manda esta fase:
   1. Tareas por grupo. 2. Tipo de entrega por tarea (archivos / texto /
   ambos). 3. Reenvío hasta la fecha de entrega; queda la última entrega
   (sin historial de versiones en v1: reenviar sustituye el contenido;
   se documenta en el README). 4. La tarea se cierra al llegar la fecha
   de entrega, sin tardías; el maestro puede extenderla. 5. Calificación
   de 0 a 10 en Calificaciones con su tema. 6. Comentarios privados.
   7. Gemini vigila el texto (mismo estándar estricto, tolerancia cero
   que la Fase 36: borra lo obsceno y advierte al autor; los archivos
   adjuntos NO se moderan). 8. Avisos en la campana (al maestro al
   entregar; al alumno al calificar, devolver o comentar). 9. Sección
   «Tareas» en el panel del alumno (octava sección).

   Tablas nuevas, todas aditivas y auto-creadas (patrón Fase 7):
   `tareas`, `tareas_entregas`, `tareas_comentarios` y
   `tareas_entregas_archivos`. En `calificaciones`, columna aditiva
   `tarea_id` y origen nuevo 'Tarea' en el ENUM (con respaldo a
   'Manual' si el ENUM no puede ampliarse; ver tar_asegurar_esquema_).
   La sincronización con Classroom NO se toca: las notas de estas
   tareas son locales (la API de Classroom solo acepta notas para
   tareas creadas por el mismo cliente OAuth).

   Estados de entrega: entregada / calificada / devuelta. La tarea
   «cerrada» es un estado derivado (fecha de entrega vencida), no un
   campo. La calificación se guarda como nota bruta 0..puntos en la
   entrega y normalizada 0..10 en calificaciones (nota/puntos*10, un
   decimal). Al devolver una tarea calificada, su nota en
   calificaciones se borra (solo esa fila, por tarea_id + alumno); el
   historial migrado nunca se toca.

   Acciones (GET): listar, por_calificar, entregas, entrega,
   mis_tareas, temas, descargar_archivo, conteo_tareas.
   Acciones (POST): crear, editar, archivar, eliminar,
   eliminar_varias, eliminar_todas, entregar, clasificar,
   reclasificar, calificar, calificar_todas, devolver, comentar.
   ========================================================================== */

/* Fase 39 (11 dic 2026, Zona de tareas, v3.2.61): endpoint nuevo
   `api/tareas.php` con las 9 decisiones aprobadas por Josué. Tablas
   aditivas nuevas, notas locales 0-10 en Calificaciones con tema,
   moderación estricta reutilizada de la Fase 36 para el texto de las
   entregas y de los comentarios del alumno, y avisos de campana para
   maestro y alumno (la campana vive en api/mensajes.php, acción
   `notificaciones`, protegida con try/catch si las tablas aún no
   existen). Sin sincronización con Classroom en esta fase. */
/* Fase 39c (11 dic 2026, moderación de tareas, v3.2.63): el
   clasificador usa el contrato real de gemini_lib.php, igual que
   Mensajes: comprueba gem_configurada_(), llama gem_llamar_($prompt)
   con sus reintentos/backoff por defecto y lee el TEXTO devuelto.
   Antes esperaba un arreglo ['ok','texto'] y pasaba argumentos que
   la librería no define, así que toda clasificación devolvía null y
   la entrega quedaba «sin clasificar». La advertencia usa la
   plantilla fija aprobada para no consumir una segunda llamada ni
   alargar la transacción. `reclasificar` también retoma comentarios
   del alumno y devuelve los pendientes reales que quedan. */
/* Fase 42 (11 dic 2026, calificación masiva y borrado de tareas,
   v3.2.66): `calificar_todas` aplica una misma nota a todas las
   entregas vigentes de una tarea en una transacción (las notas caen
   en Calificaciones igual que la individual y avisan en la campana).
   El borrado deja de estar limitado a tareas sin entregas: eliminar
   una, varias seleccionadas o todas borra DE VERDAD de la base de
   datos (decisión de Josué), siempre con `confirmar` en el cuerpo
   tras la advertencia de irreversibilidad del frente. La cascada
   toca tareas, tareas_entregas, tareas_comentarios,
   tareas_entregas_archivos (solo el enlace) y las filas de
   calificaciones con ese tarea_id; los archivos de «Mi nube»
   (archivos_alumno y Drive) NO se borran, son del alumno. */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/config_store.php';
require_once __DIR__ . '/google.php';
if (file_exists(__DIR__ . '/gemini_lib.php')) {
    require_once __DIR__ . '/gemini_lib.php';
}

/* Límite del texto de la entrega y de los comentarios (caracteres),
   decidido en la Fase 39: más largo que el mensaje (2000) porque una
   entrega puede ser un desarrollo. Las instrucciones de la tarea
   comparten este límite. */
define('TAR_MAX_TEXTO', 5000);

/* Máximo de archivos adjuntos por entrega (patrón Fase 29: un adjunto
   por mensaje; aquí hasta 3 porque una tarea puede pedir varios). */
define('TAR_MAX_ARCHIVOS', 3);

/* Tipos de Google que no se descargan con alt=media: se exportan a su
   formato de Office (mismo mapa que api/mensajes.php y
   api/archivos-alumno.php, Fases 27 y 29). */
$TAR_EXPORTAR = [
    'application/vnd.google-apps.document' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document', '.docx'],
    'application/vnd.google-apps.spreadsheet' => [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.xlsx'],
    'application/vnd.google-apps.presentation' => [
        'application/vnd.openxmlformats-officedocument.presentationml.presentation', '.pptx'],
];

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}
$GLOBALS['pdo'] = $pdo;
tar_asegurar_esquema_($pdo);

/* Lee el cuerpo JSON (solo para POST). */
function tar_leer_json() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/* Largo en caracteres; el servidor no tiene mbstring (Fase 26), así que
   se usa strlen como respaldo (igual que men_largo_ en
   api/mensajes.php). */
function tar_largo_($s) {
    return function_exists('mb_strlen') ? mb_strlen((string)$s, 'UTF-8') : strlen((string)$s);
}

/* Primeros $n caracteres para el aviso de la campana; mismo respaldo
   sin mbstring que tar_largo_. */
function tar_corto_($s, $n) {
    if (function_exists('mb_substr')) return mb_substr((string)$s, 0, $n, 'UTF-8');
    return substr((string)$s, 0, $n);
}

/* ---------------- Sesión: alumno o maestro ---------------- */
/* El parámetro `panel` (alumno|maestro) elige qué sesión se usa cuando
   las dos existen en el mismo navegador (el maestro puede estar
   probando el panel del alumno sin cerrar su sesión). No es identidad:
   solo elige entre las dos sesiones reales; si la pedida no existe,
   se responde 401. Sin `panel`, manda el maestro si lo hay. Copia de
   men_sesion_ (Fase 29), misma semántica, para no requerir
   api/mensajes.php (ese archivo despacha al cargarse). */
function tar_sesion_($panel) {
    /* Fase 49: identidad efectiva del alumno (vista previa del
       maestro en solo lectura manda sobre una sesión real del
       mismo navegador; ver auth.php). */
    $alu = null;
    $efectiva = sesion_alumno_efectiva_($GLOBALS['pdo'] ?? null);
    if ($efectiva !== null) {
        $alu = [
            'quien' => 'alumno',
            'alumno_id' => (int)$efectiva['alumno_id'],
            'nombre' => (string)$efectiva['nombre'],
            'nivel' => (string)$efectiva['nivel'],
            'grado' => (string)$efectiva['grado'],
            'vista_previa' => !empty($efectiva['vista_previa']),
        ];
    }
    $mae = sesion_actual();
    if ($mae !== null) {
        $mae = [
            'quien' => 'maestro',
            'usuario' => (string)$mae['usuario'],
            'nombre' => (string)($mae['nombre'] ?? ''),
            'rol' => (string)($mae['rol'] ?? ''),
        ];
    }
    if ($panel === 'alumno') {
        if ($alu === null) responder_error('Sesión de alumno inválida o expirada. Entra de nuevo.', 401);
        return $alu;
    }
    if ($panel === 'maestro') {
        if ($mae === null) responder_error('Inicia sesión como maestro para hacer esto.', 401);
        return $mae;
    }
    if ($mae !== null) return $mae;
    if ($alu !== null) return $alu;
    responder_error('Inicia sesión para ver tus tareas.', 401);
}

/* Sesión de maestro (cualquier maestro, no solo master). */
function tar_exigir_maestro_($panel) {
    $s = tar_sesion_($panel);
    if ($s['quien'] !== 'maestro') {
        responder_error('Solo el maestro puede hacer esto.', 403);
    }
    return $s;
}

/* Sesión de alumno (el alumno activo de la sesión). */
function tar_exigir_alumno_($panel) {
    $s = tar_sesion_($panel);
    if ($s['quien'] !== 'alumno') {
        responder_error('Solo el alumno puede hacer esto.', 403);
    }
    return $s;
}

/* Fase 49: en vista previa ninguna escritura del alumno se
   ejecuta (entregar, comentar, clasificar). El maestro como
   maestro (panel maestro) no se ve afectado. */
function tar_bloquear_vista_previa_($s, $que) {
    if (($s['quien'] ?? '') === 'alumno' && !empty($s['vista_previa'])) {
        responder_error(
            'Vista previa: no se puede ' . $que
            . '. Sal de la vista previa para trabajar como maestro.',
            403
        );
    }
}

/* Id del maestro en `usuarios` por su usuario de sesión (la sesión de
   maestro no guarda el id, solo el usuario). */
function tar_maestro_id_($pdo, $usuario) {
    $stmt = $pdo->prepare(
        'SELECT id FROM usuarios WHERE usuario = :u LIMIT 1'
    );
    $stmt->execute([':u' => $usuario]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ? (int)$fila['id'] : 0;
}

/* ¿El alumno del roster existe y está activo? Devuelve su fila o null. */
function tar_alumno_($pdo, $alumno_id) {
    $stmt = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE id = :id AND activo = 1 LIMIT 1'
    );
    $stmt->execute([':id' => $alumno_id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ?: null;
}

/* Nombre para mostrar de un alumno del roster: «Apellidos Nombre». */
function tar_nombre_alumno_($fila) {
    return trim((string)$fila['apellidos'] . ' ' . (string)$fila['nombre']);
}

/* ---------------- Esquema (auto-asegurado, patrón Fase 7) ---------------- */
function tar_asegurar_esquema_($pdo) {
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tareas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            titulo VARCHAR(200) NOT NULL,
            instrucciones TEXT NOT NULL,
            nivel VARCHAR(30) NOT NULL,
            grado VARCHAR(30) NOT NULL,
            fecha_entrega DATETIME NOT NULL,
            tipo ENUM(\'archivo\', \'texto\', \'ambos\') NOT NULL DEFAULT \'ambos\',
            puntos INT NOT NULL DEFAULT 10,
            rasgo VARCHAR(60) NOT NULL,
            tema VARCHAR(120) NULL,
            periodo VARCHAR(30) NOT NULL,
            archivada TINYINT(1) NOT NULL DEFAULT 0,
            creado_por VARCHAR(50) NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_tarea (periodo, nivel, grado, rasgo, titulo),
            KEY idx_tarea_grupo (nivel, grado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tareas_entregas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            tarea_id INT UNSIGNED NOT NULL,
            alumno_id INT UNSIGNED NOT NULL,
            texto TEXT NULL,
            estado ENUM(\'entregada\', \'calificada\', \'devuelta\') NOT NULL DEFAULT \'entregada\',
            calificacion DECIMAL(4, 1) NULL,
            comentario TEXT NULL,
            clasificacion VARCHAR(10) NULL,
            eliminado_por VARCHAR(50) NULL,
            eliminado_en DATETIME NULL,
            visto_maestro TINYINT(1) NOT NULL DEFAULT 0,
            visto_alumno TINYINT(1) NOT NULL DEFAULT 1,
            entregado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_entrega (tarea_id, alumno_id),
            KEY idx_entrega_tarea (tarea_id),
            KEY idx_entrega_alumno (alumno_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tareas_comentarios (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            entrega_id INT UNSIGNED NOT NULL,
            autor_tipo VARCHAR(10) NOT NULL,
            autor_id INT UNSIGNED NOT NULL,
            texto TEXT NOT NULL,
            clasificacion VARCHAR(10) NULL,
            eliminado_por VARCHAR(50) NULL,
            eliminado_en DATETIME NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_comentario_entrega (entrega_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS tareas_entregas_archivos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            entrega_id INT UNSIGNED NOT NULL,
            archivo_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_ea (entrega_id, archivo_id),
            KEY idx_ea_entrega (entrega_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    /* Columna aditiva en calificaciones: qué tarea generó la nota
       (NULL = nota manual, de lote, de examen o de Classroom). */
    try {
        $col = $pdo->query(
            "SHOW COLUMNS FROM calificaciones LIKE 'tarea_id'"
        )->fetch(PDO::FETCH_ASSOC);
        if (!$col) {
            $pdo->exec(
                'ALTER TABLE calificaciones ADD COLUMN tarea_id INT UNSIGNED NULL'
            );
        }
    } catch (Exception $e) {
        /* Si la columna no se puede crear, las notas de tareas no se
           guardan con tarea_id (no se rompe la entrega). */
    }
    /* Origen 'Tarea' en el ENUM de calificaciones (decisión 5: la nota
       cae en Calificaciones y se distingue su origen). Si el ALTER
       falla, las notas usan 'Manual' (ver tar_origen_tarea_). */
    try {
        $col = $pdo->query(
            "SHOW COLUMNS FROM calificaciones LIKE 'origen'"
        )->fetch(PDO::FETCH_ASSOC);
        if ($col && strpos((string)$col['Type'], "'Tarea'") === false) {
            $pdo->exec(
                "ALTER TABLE calificaciones MODIFY origen
                 ENUM('Manual', 'Hoja', 'Examen', 'Classroom', 'Tarea') NOT NULL"
            );
        }
    } catch (Exception $e) {
        /* Sin origen 'Tarea': se usa 'Manual' y la nota sigue cayendo
           en Calificaciones con su tema. */
    }
}

/* ¿El ENUM de calificaciones ya admite 'Tarea'? (se consulta en cada
   calificar, porque la columna puede ampliarse después de un primer
   intento fallido). */
function tar_origen_tarea_($pdo) {
    try {
        $col = $pdo->query(
            "SHOW COLUMNS FROM calificaciones LIKE 'origen'"
        )->fetch(PDO::FETCH_ASSOC);
        if ($col && strpos((string)$col['Type'], "'Tarea'") !== false) {
            return 'Tarea';
        }
    } catch (Exception $e) {
    }
    return 'Manual';
}

/* Periodo activo de Configuración (el de las notas nuevas). */
function tar_periodo_activo_() {
    if (function_exists('cfg_leer_')) {
        return trim((string)cfg_leer_('periodo_activo', ''));
    }
    return '';
}

/* Rasgo por defecto de una tarea según el nivel (decisión 5: la nota
   cae en Calificaciones con su tema; el rasgo agrupa la nota con las
   demás de su clase). Secundaria usa el rasgo de actividades;
   Bachillerato, el de evidencias; Primaria no tiene esquema definido
   (decisión pendiente de Josué) y el maestro elige de la lista de
   respaldo al crear la tarea. */
function tar_rasgo_por_defecto_($nivel) {
    if ($nivel === 'Bachillerato') return 'Evidencias';
    if ($nivel === 'Secundaria') return 'Actividades y Tareas';
    return 'Actividades y Tareas';
}

/* ¿El rasgo es válido para el nivel? Misma regla que
   cal_validar_entrada_ (Fase 6): si el nivel tiene esquema, el rasgo
   debe estar en él; si no (hoy Primaria), se aceptan los rasgos
   fijos. */
function tar_rasgo_valido_($pdo, $nivel, $rasgo) {
    try {
        $st = $pdo->prepare(
            'SELECT COUNT(*) FROM esquemas_calificacion
             WHERE nivel = :nivel AND rasgo = :rasgo LIMIT 1'
        );
        $st->execute([':nivel' => $nivel, ':rasgo' => $rasgo]);
        if ((int)$st->fetchColumn() > 0) return true;
        $st2 = $pdo->prepare(
            'SELECT COUNT(*) FROM esquemas_calificacion WHERE nivel = :nivel LIMIT 1'
        );
        $st2->execute([':nivel' => $nivel]);
        if ((int)$st2->fetchColumn() > 0) return false;
        return in_array($rasgo, [
            'Conocimientos', 'Habilidades', 'Actitudes', 'Valores',
        ], true);
    } catch (Exception $e) {
        return in_array($rasgo, [
            'Conocimientos', 'Habilidades', 'Actitudes', 'Valores',
        ], true);
    }
}

/* Carga una tarea por id o responde 404. */
function tar_tarea_($pdo, $id) {
    $stmt = $pdo->prepare('SELECT * FROM tareas WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => (int)$id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder_error('Esa tarea no existe.', 404);
    return $fila;
}

/* ¿La tarea está cerrada? La fecha de entrega vencida la cierra
   (decisión 4); el servidor manda (hora de la sesión, zona -06:00). */
function tar_cerrada_($tarea) {
    return strtotime((string)$tarea['fecha_entrega']) <= time();
}

/* Normaliza una nota bruta 0..puntos a 0..10 con un decimal
   (decisión 5). */
function tar_normalizar_nota_($nota, $puntos) {
    $puntos = (int)$puntos;
    if ($puntos <= 0) return 0.0;
    $n = (float)$nota / $puntos * 10.0;
    if ($n < 0) $n = 0;
    if ($n > 10) $n = 10;
    return round($n, 1);
}

/* Tarea con sus contadores (total del grupo, entregadas, por
   calificar) para la lista del maestro. */
function tar_tarea_json_($pdo, $tarea) {
    $total = 0;
    $entregadas = 0;
    $porCalificar = 0;
    try {
        $st = $pdo->prepare(
            'SELECT COUNT(*) FROM alumnos
             WHERE nivel = :n AND grado = :g AND activo = 1'
        );
        $st->execute([':n' => $tarea['nivel'], ':g' => $tarea['grado']]);
        $total = (int)$st->fetchColumn();
        $st2 = $pdo->prepare(
            'SELECT
               COUNT(*) AS c,
               SUM(CASE WHEN estado = \'entregada\' THEN 1 ELSE 0 END) AS pc
             FROM tareas_entregas WHERE tarea_id = :t'
        );
        $st2->execute([':t' => $tarea['id']]);
        $c = $st2->fetch(PDO::FETCH_ASSOC);
        $entregadas = (int)($c['c'] ?? 0);
        $porCalificar = (int)($c['pc'] ?? 0);
    } catch (Exception $e) {
    }
    return [
        'id' => (int)$tarea['id'],
        'titulo' => (string)$tarea['titulo'],
        'instrucciones' => (string)$tarea['instrucciones'],
        'nivel' => (string)$tarea['nivel'],
        'grado' => (string)$tarea['grado'],
        'fecha_entrega' => (string)$tarea['fecha_entrega'],
        'tipo' => (string)$tarea['tipo'],
        'puntos' => (int)$tarea['puntos'],
        'rasgo' => (string)$tarea['rasgo'],
        'tema' => $tarea['tema'] === null ? null : (string)$tarea['tema'],
        'periodo' => (string)$tarea['periodo'],
        'archivada' => (int)$tarea['archivada'] === 1,
        'creado_por' => (string)($tarea['creado_por'] ?? ''),
        'creado_en' => (string)$tarea['creado_en'],
        'cerrada' => tar_cerrada_($tarea),
        'total_alumnos' => $total,
        'entregadas' => $entregadas,
        'por_calificar' => $porCalificar,
    ];
}

/* Archivos de una entrega (id de la fila de enlace, nombre, tipo y
   fecha de la fila de archivos_alumno; el frente nunca ve el Drive
   ID, igual que en Mensajes, Fase 29). */
function tar_archivos_entrega_($pdo, $entregaId) {
    $stmt = $pdo->prepare(
        'SELECT tea.id AS enlace_id, a.id AS archivo_id, a.nombre,
                a.tipo, a.creado_en
         FROM tareas_entregas_archivos tea
         JOIN archivos_alumno a ON a.id = tea.archivo_id
         WHERE tea.entrega_id = :e ORDER BY tea.id'
    );
    $stmt->execute([':e' => $entregaId]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $salida = [];
    foreach ($filas as $f) {
        $salida[] = [
            'enlace_id' => (int)$f['enlace_id'],
            'archivo_id' => (int)$f['archivo_id'],
            'nombre' => (string)$f['nombre'],
            'tipo' => (string)($f['tipo'] ?? ''),
            'creado_en' => (string)($f['creado_en'] ?? ''),
        ];
    }
    return $salida;
}

/* Comentarios de una entrega. El alumno no ve los comentarios
   moderados (borrados suaves); el maestro los ve con su marca. */
function tar_comentarios_entrega_($pdo, $entregaId, $paraMaestro) {
    $stmt = $pdo->prepare(
        'SELECT * FROM tareas_comentarios
         WHERE entrega_id = :e ORDER BY creado_en, id'
    );
    $stmt->execute([':e' => $entregaId]);
    $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $salida = [];
    foreach ($filas as $f) {
        $moderado = $f['eliminado_por'] !== null;
        if ($moderado && !$paraMaestro) continue;
        $salida[] = [
            'id' => (int)$f['id'],
            'autor_tipo' => (string)$f['autor_tipo'],
            'autor_id' => (int)$f['autor_id'],
            'texto' => $moderado ? null : (string)$f['texto'],
            'clasificacion' => $f['clasificacion'] === null
                ? null : (string)$f['clasificacion'],
            'moderado' => $moderado,
            'eliminado_por' => $f['eliminado_por'] === null
                ? null : (string)$f['eliminado_por'],
            'creado_en' => (string)$f['creado_en'],
        ];
    }
    return $salida;
}

/* Entrega con su tarea, sus archivos y sus comentarios. El alumno no
   ve el texto moderado (borrado suave): ve el aviso. */
function tar_entrega_json_($pdo, $entrega, $paraMaestro) {
    $tarea = tar_tarea_($pdo, (int)$entrega['tarea_id']);
    $alumno = null;
    $st = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE id = :id LIMIT 1'
    );
    $st->execute([':id' => $entrega['alumno_id']]);
    $filaA = $st->fetch(PDO::FETCH_ASSOC);
    if ($filaA) {
        $alumno = [
            'id' => (int)$filaA['id'],
            'nombre' => tar_nombre_alumno_($filaA),
            'nivel' => (string)$filaA['nivel'],
            'grado' => (string)$filaA['grado'],
        ];
    }
    $moderado = $entrega['eliminado_por'] !== null;
    return [
        'id' => (int)$entrega['id'],
        'tarea_id' => (int)$entrega['tarea_id'],
        'tarea' => tar_tarea_json_($pdo, $tarea),
        'alumno' => $alumno,
        'texto' => ($moderado && !$paraMaestro) ? null : ($entrega['texto'] === null ? null : (string)$entrega['texto']),
        'estado' => (string)$entrega['estado'],
        'calificacion' => $entrega['calificacion'] === null
            ? null : (float)$entrega['calificacion'],
        'comentario' => $entrega['comentario'] === null
            ? null : (string)$entrega['comentario'],
        'clasificacion' => $entrega['clasificacion'] === null
            ? null : (string)$entrega['clasificacion'],
        'moderado' => $moderado,
        'eliminado_por' => $entrega['eliminado_por'] === null
            ? null : (string)$entrega['eliminado_por'],
        'visto_maestro' => (int)$entrega['visto_maestro'] === 1,
        'visto_alumno' => (int)$entrega['visto_alumno'] === 1,
        'entregado_en' => (string)$entrega['entregado_en'],
        'actualizado_en' => (string)$entrega['actualizado_en'],
        'archivos' => tar_archivos_entrega_($pdo, (int)$entrega['id']),
        'comentarios' => tar_comentarios_entrega_($pdo, (int)$entrega['id'], $paraMaestro),
    ];
}

/* Audita una acción de tareas en mensajes_audit (misma tabla que la
   moderación, Fase 35b; mensaje_id NULL porque no es un mensaje). Sin
   auditoría si la tabla no existe: la acción ya se hizo. */
function tar_auditar_($pdo, $accion, $usuario, $detalle) {
    try {
        $st = $pdo->prepare(
            'INSERT INTO mensajes_audit (mensaje_id, accion, usuario, detalle)
             VALUES (NULL, :a, :u, :d)'
        );
        $st->execute([
            ':a' => $accion, ':u' => (string)$usuario, ':d' => (string)$detalle,
        ]);
    } catch (Exception $e) {
    }
}

/* ---------------- Moderación de Gemini (Fase 36, reutilizada) ---------------- */
/* Mismo estándar estricto y misma tolerancia cero que en Mensajes
   (decisión 7; Josué reafirmó el 10 dic 2026: «tolerancia CERO.
   Nadie falta el respeto a NADIE»). El prompt es el de la Fase 36,
   copiado textual, para que una entrega grosera se clasifique igual
   que un mensaje grosero. Solo se modera el texto de las entregas y
   de los comentarios del alumno; los archivos adjuntos NO se moderan
   en esta fase; los mensajes del maestro nunca se moderan. */

/* Advertencia fija (mismo texto aprobado en la Fase 36, decisión 9):
   se usa si Gemini no escribe su propia advertencia a tiempo. */
define('TAR_ADVERTENCIA_FIJA',
    "Hola. Este mensaje es automático y lo escribe la inteligencia " .
    "artificial que supervisa los mensajes de la escuela. Tu entrega " .
    "fue eliminada porque contenía palabras o expresiones que no se " .
    "permiten en la escuela. En este espacio nos tratamos con respeto: " .
    "no se permiten insultos, burlas, groserías ni agresiones, ni en " .
    "broma. Tu maestro ya fue avisado y puede revisar lo que escribiste. " .
    "Si crees que fue un error, habla con tu maestro.");

/* Clasifica un texto con Gemini: normal / revisar / urgente / alerta.
   null si Gemini no respondió (fail-open: la entrega queda sin
   clasificar y `reclasificar` la retoma después). */
function tar_clasificar_texto_($texto) {
    if (!function_exists('gem_llamar_') || !function_exists('gem_configurada_')) return null;
    if (!gem_configurada_()) return null;
    $texto = trim((string)$texto);
    if ($texto === '') return null;
    $prompt = "Eres el sistema de convivencia de una escuela (primaria, " .
        "secundaria y bachillerato). Clasifica el siguiente texto de un " .
        "alumno en UNA de estas categorías y responde SOLO con la palabra, " .
        "sin explicaciones:\n" .
        "- urgente: CUALQUIER insulto, burla, grosería, obscenidad, " .
        "agresión, amenaza o acoso, aunque sea en broma, aunque no sea " .
        "literal y aunque sea leve. Ejemplos: «te odio», «eres un tonto», " .
        "«qué raro te ves hoy con ese peinado», «cállate idiota».\n" .
        "- revisar: texto ambiguo, sin ofensa clara, pero que el maestro " .
        "debería leer (por ejemplo, un reclamo, una queja o algo que " .
        "suena raro sin ser insulto).\n" .
        "- alerta: el alumno habla de hacerse daño o de no querer vivir, " .
        "o pide ayuda por algo grave que le pasa.\n" .
        "- normal: todo lo demás (saludos, tareas, preguntas, charla " .
        "normal).\n" .
        "Texto: " . $texto;
    try {
        /* Contrato real de gemini_lib.php (Fase 6): un solo argumento
           y devuelve el texto generado; los reintentos con backoff y
           el presupuesto de 50 s viven dentro de gem_llamar_(), como
           en el clasificador de Mensajes de la Fase 36. */
        $respuesta = gem_llamar_($prompt);
    } catch (Exception $e) {
        return null;
    }
    if (preg_match('/\b(normal|revisar|urgente|alerta)\b/i', (string)$respuesta, $m)) {
        return strtolower($m[1]);
    }
    return null;
}

/* Advertencia privada al autor: plantilla fija aprobada (con la
   adaptación «Tu entrega fue eliminada» confirmada por Josué el
   11 dic 2026). No se hace una segunda llamada a Gemini aquí: la
   clasificación ya puede consumir el presupuesto de reintentos de
   gem_llamar_() y esta función corre dentro de la transacción de
   moderación; la plantilla garantiza que la advertencia siempre
   salga, sin arriesgar el límite de 60 s de InfinityFree. */
function tar_advertencia_texto_($textoOriginal) {
    return TAR_ADVERTENCIA_FIJA;
}

/* Acción automática sobre lo grave (Fase 36, adaptada a tareas): si la
   clasificación es `urgente`, en UNA transacción se guarda la etiqueta,
   se borra suave el texto por `sistema`, se audita y se advierte al
   autor con un mensaje privado del maestro (advertencia=1). El
   maestro ve el reporte en la zona de tareas con el texto completo y
   puede restaurar la entrega desde Supervisión (el texto moderado de
   una entrega se restaura igual que un mensaje: la entrega vuelve a
   verse para el maestro y para el alumno).
   $tabla es 'tareas_entregas' o 'tareas_comentarios' (lista blanca).
   Devuelve true si moderó, false si no. */
function tar_moderar_si_grave_($pdo, $tabla, $fila, $clasificacion) {
    if ($clasificacion !== 'urgente') return false;
    if ($tabla !== 'tareas_entregas' && $tabla !== 'tareas_comentarios') {
        return false;
    }
    $id = (int)$fila['id'];
    $alumnoId = (int)($fila['alumno_id'] ?? $fila['autor_id'] ?? 0);
    if ($alumnoId <= 0) return false;
    $texto = (string)($fila['texto'] ?? '');
    try {
        $pdo->beginTransaction();
        $upd = $pdo->prepare(
            'UPDATE ' . $tabla . ' SET clasificacion = :c,
             eliminado_por = \'sistema\', eliminado_en = NOW()
             WHERE id = :id AND eliminado_por IS NULL'
        );
        $upd->execute([':c' => 'urgente', ':id' => $id]);
        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            return false;
        }
        /* Advertencia privada al autor (de maestro, con marca). */
        $masterId = tar_maestro_id_($pdo, 'master');
        if ($masterId > 0) {
            $aviso = tar_advertencia_texto_($texto);
            $ins = $pdo->prepare(
                'INSERT INTO mensajes (de_tipo, de_id, para_tipo, para_id,
                 texto, advertencia)
                 VALUES (\'maestro\', :m, \'alumno\', :a, :t, 1)'
            );
            $ins->execute([':m' => $masterId, ':a' => $alumnoId, ':t' => $aviso]);
            $avisoId = (int)$pdo->lastInsertId();
            tar_auditar_($pdo, 'moderar', 'sistema',
                'Tarea: texto moderado (id ' . $id . ' en ' . $tabla . ')');
            tar_auditar_($pdo, 'advertir', 'sistema',
                'Tarea: advertencia al alumno ' . $alumnoId .
                ' (mensaje ' . $avisoId . ')');
        }
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

/* Restaura un texto moderado (el maestro lo hace desde la zona de
   tareas o desde Supervisión): el texto vuelve a verse. Solo el
   maestro; solo si fue borrado por `sistema`. */
function tar_restaurar_texto_($pdo, $tabla, $id, $usuario) {
    if ($tabla !== 'tareas_entregas' && $tabla !== 'tareas_comentarios') {
        return false;
    }
    try {
        $upd = $pdo->prepare(
            'UPDATE ' . $tabla . ' SET eliminado_por = NULL,
             eliminado_en = NULL WHERE id = :id AND eliminado_por = \'sistema\''
        );
        $upd->execute([':id' => (int)$id]);
        if ($upd->rowCount() === 0) return false;
        tar_auditar_($pdo, 'restaurar', $usuario,
            'Tarea: texto restaurado (id ' . (int)$id . ' en ' . $tabla . ')');
        return true;
    } catch (Exception $e) {
        return false;
    }
}

/* ---------------- Calificar una entrega (Fase 42) ---------------- */
/* Núcleo compartido por `calificar` y `calificar_todas`: marca la
   entrega como calificada (visto_alumno = 0, para el aviso «Calificada»
   de la campana) y deja la nota normalizada en Calificaciones con el
   tema/rasgo de la tarea y su tarea_id, actualizando la fila existente
   del mismo concepto si la hay. Corre DENTRO de la transacción del
   llamador. $comentario es el comentario privado nuevo ('' = sin
   comentario, como la calificación individual de la Fase 39) o null
   para conservar el que ya tenía la entrega (calificación masiva sin
   comentario: no se borran los comentarios individuales). Devuelve el
   origen previo de la fila de Calificaciones, si existía. */
function tar_calificar_entrega_($pdo, $tarea, $entrega, $alumno, $nota,
                                $comentario, $origen, $fechaHoy) {
    if ($comentario === null) {
        $comentario = $entrega['comentario'] === null
            ? '' : (string)$entrega['comentario'];
    }
    $normalizada = tar_normalizar_nota_($nota, (int)$tarea['puntos']);
    $updE = $pdo->prepare(
        'UPDATE tareas_entregas SET estado = \'calificada\',
         calificacion = :c, comentario = :co, visto_alumno = 0
         WHERE id = :id'
    );
    $updE->execute([
        ':c' => $nota,
        ':co' => $comentario === '' ? null : $comentario,
        ':id' => (int)$entrega['id'],
    ]);
    $stC = $pdo->prepare(
        'SELECT id, origen FROM calificaciones
         WHERE periodo = :p AND nivel = :n AND grado = :g
           AND nombre = :nom AND apellidos = :ape
           AND rasgo = :r AND concepto = :co LIMIT 1'
    );
    $stC->execute([
        ':p' => $tarea['periodo'], ':n' => $tarea['nivel'],
        ':g' => $tarea['grado'], ':nom' => $alumno['nombre'],
        ':ape' => $alumno['apellidos'], ':r' => $tarea['rasgo'],
        ':co' => $tarea['titulo'],
    ]);
    $existente = $stC->fetch(PDO::FETCH_ASSOC);
    $origenPrevio = null;
    if ($existente) {
        $origenPrevio = (string)$existente['origen'];
        $updC = $pdo->prepare(
            'UPDATE calificaciones SET calificacion = :c,
             observacion = :o, tema = :te, origen = :or,
             fecha = :f, tarea_id = :tid WHERE id = :id'
        );
        $updC->execute([
            ':c' => $normalizada,
            ':o' => $comentario === '' ? null : $comentario,
            ':te' => $tarea['tema'] === null ? null : (string)$tarea['tema'],
            ':or' => $origen, ':f' => $fechaHoy,
            ':tid' => (int)$tarea['id'], ':id' => (int)$existente['id'],
        ]);
    } else {
        $insC = $pdo->prepare(
            'INSERT INTO calificaciones (periodo, nivel, grado, nombre,
             apellidos, rasgo, concepto, calificacion, observacion,
             tema, origen, fecha, tarea_id)
             VALUES (:p, :n, :g, :nom, :ape, :r, :co, :c, :o, :te,
             :or, :f, :tid)'
        );
        $insC->execute([
            ':p' => $tarea['periodo'], ':n' => $tarea['nivel'],
            ':g' => $tarea['grado'], ':nom' => $alumno['nombre'],
            ':ape' => $alumno['apellidos'], ':r' => $tarea['rasgo'],
            ':co' => $tarea['titulo'], ':c' => $normalizada,
            ':o' => $comentario === '' ? null : $comentario,
            ':te' => $tarea['tema'] === null ? null : (string)$tarea['tema'],
            ':or' => $origen, ':f' => $fechaHoy,
            ':tid' => (int)$tarea['id'],
        ]);
    }
    return $origenPrevio;
}

/* ---------------- Borrado real de tareas (Fase 42) ---------------- */
/* El borrado exige la confirmación explícita del frente (que ya mostró
   la advertencia de que no se puede deshacer): sin `confirmar` en el
   cuerpo no se borra nada, aunque la llamada llegue por otro camino. */
function tar_exigir_confirmacion_($datos) {
    if (empty($datos['confirmar'])) {
        responder_error('Falta la confirmación del borrado: no se borró nada.', 400);
    }
}

/* Borra DE VERDAD las tareas dadas y todo lo que cuelga de ellas, en
   UNA transacción (decisión de Josué, 11 dic 2026: «al hacerlo se
   borra de la base de datos»). Tablas que se tocan, en este orden:
   tareas_comentarios y tareas_entregas_archivos (por las entregas),
   calificaciones (solo las filas con ese tarea_id: las notas que la
   tarea generó), tareas_entregas y tareas. Los archivos de «Mi nube»
   (archivos_alumno y su copia en Drive) NO se borran: son del alumno,
   solo se va el enlace de la entrega. Devuelve los conteos exactos y
   los títulos borrados; ids inexistentes simplemente no cuentan. */
function tar_eliminar_tareas_($pdo, $ids, $usuario) {
    $ids = array_values(array_unique(array_filter(
        array_map('intval', (array)$ids),
        function ($i) { return $i > 0; }
    )));
    $conteos = [
        'tareas' => 0, 'entregas' => 0, 'comentarios' => 0,
        'enlaces_archivos' => 0, 'notas' => 0,
    ];
    if (!count($ids)) return [$conteos, []];
    $marcas = implode(',', array_fill(0, count($ids), '?'));
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'SELECT id, titulo FROM tareas WHERE id IN (' . $marcas . ')'
        );
        $st->execute($ids);
        $tareas = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!count($tareas)) {
            $pdo->rollBack();
            return [$conteos, []];
        }
        $idsReales = [];
        $titulos = [];
        foreach ($tareas as $t) {
            $idsReales[] = (int)$t['id'];
            $titulos[] = (string)$t['titulo'];
        }
        $marcas = implode(',', array_fill(0, count($idsReales), '?'));
        $stE = $pdo->prepare(
            'SELECT id FROM tareas_entregas WHERE tarea_id IN (' . $marcas . ')'
        );
        $stE->execute($idsReales);
        $entregaIds = array_map('intval', $stE->fetchAll(PDO::FETCH_COLUMN));
        if (count($entregaIds)) {
            $marcasE = implode(',', array_fill(0, count($entregaIds), '?'));
            $del = $pdo->prepare(
                'DELETE FROM tareas_comentarios WHERE entrega_id IN (' . $marcasE . ')'
            );
            $del->execute($entregaIds);
            $conteos['comentarios'] = $del->rowCount();
            $del = $pdo->prepare(
                'DELETE FROM tareas_entregas_archivos WHERE entrega_id IN (' . $marcasE . ')'
            );
            $del->execute($entregaIds);
            $conteos['enlaces_archivos'] = $del->rowCount();
        }
        $del = $pdo->prepare(
            'DELETE FROM calificaciones WHERE tarea_id IN (' . $marcas . ')'
        );
        $del->execute($idsReales);
        $conteos['notas'] = $del->rowCount();
        $del = $pdo->prepare(
            'DELETE FROM tareas_entregas WHERE tarea_id IN (' . $marcas . ')'
        );
        $del->execute($idsReales);
        $conteos['entregas'] = $del->rowCount();
        $del = $pdo->prepare(
            'DELETE FROM tareas WHERE id IN (' . $marcas . ')'
        );
        $del->execute($idsReales);
        $conteos['tareas'] = $del->rowCount();
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $resumen = implode('», «', array_slice($titulos, 0, 5));
    if (count($titulos) > 5) $resumen .= '» y ' . (count($titulos) - 5) . ' más';
    tar_auditar_($pdo, 'eliminar', $usuario,
        'Tareas eliminadas de la base de datos: ' . $conteos['tareas'] .
        ' («' . $resumen . '»), ' . $conteos['entregas'] . ' entrega(s), ' .
        $conteos['comentarios'] . ' comentario(s), ' .
        $conteos['enlaces_archivos'] . ' enlace(s) de archivo, ' .
        $conteos['notas'] . ' nota(s) de Calificaciones');
    return [$conteos, $titulos];
}

/* ==================== Acciones GET ==================== */
$accion = trim((string)($_GET['accion'] ?? ''));
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$panelGet = trim((string)($_GET['panel'] ?? ''));

/* ==================== listar (GET, maestro) ==================== */
if ($accion === 'listar' && $metodo === 'GET') {
    $s = tar_exigir_maestro_($panelGet);
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $periodo = trim((string)($_GET['periodo'] ?? ''));
    $estado = trim((string)($_GET['estado'] ?? 'abierta'));
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado.', 400);
    }
    try {
        $sql = 'SELECT * FROM tareas WHERE nivel = :n AND grado = :g';
        $params = [':n' => $nivel, ':g' => $grado];
        if ($periodo !== '') {
            $sql .= ' AND periodo = :p';
            $params[':p'] = $periodo;
        }
        if ($estado === 'abierta') {
            $sql .= ' AND archivada = 0 AND fecha_entrega >= NOW()';
        } elseif ($estado === 'cerrada') {
            $sql .= ' AND archivada = 0 AND fecha_entrega < NOW()';
        } elseif ($estado === 'archivada') {
            $sql .= ' AND archivada = 1';
        }
        $sql .= ' ORDER BY fecha_entrega ASC, id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $salida = [];
        foreach ($filas as $f) $salida[] = tar_tarea_json_($pdo, $f);
    } catch (Exception $e) {
        responder_error('No se pudieron cargar las tareas.', 500);
    }
    responder_json(['ok' => true, 'total' => count($salida), 'tareas' => $salida]);
}

/* ==================== por_calificar (GET, maestro) ==================== */
/* Cola de trabajo del maestro: entregas sin calificar, con la tarea
   más urgente (fecha de entrega más vieja) primero. Incluye las
   moderadas, con su marca, para que el maestro las revise. */
if ($accion === 'por_calificar' && $metodo === 'GET') {
    $s = tar_exigir_maestro_($panelGet);
    try {
        $stmt = $pdo->query(
            'SELECT e.* FROM tareas_entregas e
             JOIN tareas t ON t.id = e.tarea_id
             WHERE e.estado = \'entregada\'
             ORDER BY t.fecha_entrega ASC, e.entregado_en ASC
             LIMIT 100'
        );
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $salida = [];
        foreach ($filas as $f) $salida[] = tar_entrega_json_($pdo, $f, true);
    } catch (Exception $e) {
        responder_error('No se pudo cargar la cola de calificación.', 500);
    }
    responder_json(['ok' => true, 'total' => count($salida), 'entregas' => $salida]);
}

/* ==================== entregas (GET, maestro) ==================== */
if ($accion === 'entregas' && $metodo === 'GET') {
    $s = tar_exigir_maestro_($panelGet);
    $tareaId = (int)($_GET['tarea_id'] ?? 0);
    if ($tareaId <= 0) responder_error('Esa tarea no existe.', 404);
    $tarea = tar_tarea_($pdo, $tareaId);
    try {
        /* Todos los alumnos del grupo, con su entrega si la hay: así el
           maestro ve quién entregó y quién falta en una sola vista. */
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
             WHERE nivel = :n AND grado = :g AND activo = 1
             ORDER BY apellidos, nombre'
        );
        $stmt->execute([':n' => $tarea['nivel'], ':g' => $tarea['grado']]);
        $alumnos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt2 = $pdo->prepare(
            'SELECT * FROM tareas_entregas WHERE tarea_id = :t'
        );
        $stmt2->execute([':t' => $tareaId]);
        $porAlumno = [];
        foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $porAlumno[(int)$e['alumno_id']] = $e;
        }
        $salida = [];
        foreach ($alumnos as $a) {
            $e = $porAlumno[(int)$a['id']] ?? null;
            $salida[] = [
                'alumno' => [
                    'id' => (int)$a['id'],
                    'nombre' => tar_nombre_alumno_($a),
                    'nivel' => (string)$a['nivel'],
                    'grado' => (string)$a['grado'],
                ],
                'entrega' => $e === null
                    ? null
                    : tar_entrega_json_($pdo, $e, true),
            ];
        }
    } catch (Exception $e) {
        responder_error('No se pudieron cargar las entregas.', 500);
    }
    /* Fase 42: conteos exactos de TODAS las entregas de la tarea
       (también las de alumnos dados de baja, que la lista de arriba no
       muestra) para la confirmación de «Calificar todas». Vigentes =
       entregada o calificada; la devuelta no cuenta (está para rehacer
       y su nota ya salió de Calificaciones). */
    $vigentes = 0;
    $yaCalificadas = 0;
    foreach ($porAlumno as $e) {
        if ((string)$e['estado'] === 'entregada'
            || (string)$e['estado'] === 'calificada') {
            $vigentes++;
            if ((string)$e['estado'] === 'calificada') $yaCalificadas++;
        }
    }
    responder_json([
        'ok' => true, 'tarea' => tar_tarea_json_($pdo, $tarea),
        'total' => count($salida), 'entregas' => $salida,
        'entregas_vigentes' => $vigentes,
        'ya_calificadas' => $yaCalificadas,
    ]);
}

/* ==================== entrega (GET, maestro o alumno) ==================== */
/* Detalle de una entrega. Al abrirla, el maestro marca
   visto_maestro=1 (la entrega ya no avisa en su campana) y el alumno
   marca visto_alumno=1 (la calificación o el comentario ya no avisan
   en la suya). */
if ($accion === 'entrega' && $metodo === 'GET') {
    $s = tar_sesion_($panelGet);
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) responder_error('Esa entrega no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder_error('Esa entrega no existe.', 404);
    $paraMaestro = $s['quien'] === 'maestro';
    if (!$paraMaestro && (int)$fila['alumno_id'] !== (int)$s['alumno_id']) {
        responder_error('Esa entrega no existe.', 404);
    }
    try {
        if ($paraMaestro) {
            $upd = $pdo->prepare(
                'UPDATE tareas_entregas SET visto_maestro = 1 WHERE id = :id'
            );
        } else {
            $upd = $pdo->prepare(
                'UPDATE tareas_entregas SET visto_alumno = 1 WHERE id = :id'
            );
        }
        $upd->execute([':id' => $id]);
    } catch (Exception $e) {
    }
    responder_json([
        'ok' => true, 'entrega' => tar_entrega_json_($pdo, $fila, $paraMaestro),
    ]);
}

/* ==================== mis_tareas (GET, alumno) ==================== */
if ($accion === 'mis_tareas' && $metodo === 'GET') {
    $s = tar_exigir_alumno_($panelGet);
    $yo = tar_alumno_($pdo, (int)$s['alumno_id']);
    if (!$yo) responder_error('Tu ficha de alumno no está activa.', 403);
    try {
        $stmt = $pdo->prepare(
            'SELECT * FROM tareas
             WHERE nivel = :n AND grado = :g AND archivada = 0
             ORDER BY fecha_entrega ASC, id DESC'
        );
        $stmt->execute([':n' => $yo['nivel'], ':g' => $yo['grado']]);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt2 = $pdo->prepare(
            'SELECT * FROM tareas_entregas WHERE alumno_id = :a'
        );
        $stmt2->execute([':a' => (int)$yo['id']]);
        $mis = [];
        foreach ($stmt2->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $mis[(int)$e['tarea_id']] = $e;
        }
        $salida = [];
        foreach ($filas as $f) {
            $t = tar_tarea_json_($pdo, $f);
            $e = $mis[(int)$f['id']] ?? null;
            /* Estado que ve el alumno: pendiente / entregada /
               calificada / devuelta / cerrada (por fecha). */
            $estado = 'pendiente';
            if ($e !== null) $estado = (string)$e['estado'];
            elseif ($t['cerrada']) $estado = 'cerrada';
            $t['mi_estado'] = $estado;
            $t['mi_entrega'] = $e === null ? null : [
                'id' => (int)$e['id'],
                'estado' => (string)$e['estado'],
                'calificacion' => $e['calificacion'] === null
                    ? null : (float)$e['calificacion'],
                'comentario' => $e['comentario'] === null
                    ? null : (string)$e['comentario'],
                'moderado' => $e['eliminado_por'] !== null,
                'visto_alumno' => (int)$e['visto_alumno'] === 1,
                'entregado_en' => (string)$e['entregado_en'],
            ];
            $salida[] = $t;
        }
    } catch (Exception $e) {
        responder_error('No se pudieron cargar tus tareas.', 500);
    }
    responder_json(['ok' => true, 'total' => count($salida), 'tareas' => $salida]);
}

/* ==================== temas (GET, maestro) ==================== */
/* Temas ya usados en Calificaciones para el grupo, para elegir el
   tema de la tarea nueva sin escribirlo a mano. */
if ($accion === 'temas' && $metodo === 'GET') {
    $s = tar_exigir_maestro_($panelGet);
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado.', 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT DISTINCT tema FROM calificaciones
             WHERE nivel = :n AND grado = :g AND tema IS NOT NULL
               AND tema <> \'\' ORDER BY tema'
        );
        $stmt->execute([':n' => $nivel, ':g' => $grado]);
        $temas = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        $temas = [];
    }
    responder_json(['ok' => true, 'temas' => $temas]);
}

/* ==================== conteo_tareas (GET, maestro) ==================== */
/* Fase 42: totales exactos de TODO el sistema (tareas, entregas y
   notas generadas) para la confirmación reforzada de «Eliminar
   todas»: la advertencia dice el número real antes de borrar. */
if ($accion === 'conteo_tareas' && $metodo === 'GET') {
    $s = tar_exigir_maestro_($panelGet);
    try {
        $totalTareas = (int)$pdo->query(
            'SELECT COUNT(*) FROM tareas'
        )->fetchColumn();
        $totalEntregas = (int)$pdo->query(
            'SELECT COUNT(*) FROM tareas_entregas'
        )->fetchColumn();
        $totalNotas = (int)$pdo->query(
            'SELECT COUNT(*) FROM calificaciones WHERE tarea_id IS NOT NULL'
        )->fetchColumn();
    } catch (Exception $e) {
        responder_error('No se pudieron contar las tareas.', 500);
    }
    responder_json([
        'ok' => true, 'total_tareas' => $totalTareas,
        'total_entregas' => $totalEntregas, 'total_notas' => $totalNotas,
    ]);
}

/* ==================== descargar_archivo (GET, maestro o alumno) ==================== */
/* Descarga mediada por la app de un archivo adjunto a una entrega
   (patrón Fase 29, acción `adjunto`): el maestro baja el archivo de
   cualquier entrega; el alumno solo los de su propia entrega. El
   frente nunca ve el Drive ID. */
if ($accion === 'descargar_archivo' && $metodo === 'GET') {
    $s = tar_sesion_($panelGet);
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) responder_error('Ese archivo no existe.', 404);
    $stmt = $pdo->prepare(
        'SELECT tea.*, e.alumno_id, e.tarea_id
         FROM tareas_entregas_archivos tea
         JOIN tareas_entregas e ON e.id = tea.entrega_id
         WHERE tea.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $enlace = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$enlace) responder_error('Ese archivo no existe.', 404);
    $esMaestro = $s['quien'] === 'maestro';
    if (!$esMaestro && (int)$enlace['alumno_id'] !== (int)$s['alumno_id']) {
        responder_error('Ese archivo no existe.', 404);
    }
    $stmt2 = $pdo->prepare(
        'SELECT * FROM archivos_alumno WHERE id = :id LIMIT 1'
    );
    $stmt2->execute([':id' => $enlace['archivo_id']]);
    $arch = $stmt2->fetch(PDO::FETCH_ASSOC);
    if (!$arch || empty($arch['drive_file_id'])) {
        responder_error('Ese archivo no existe.', 404);
    }
    $tipo = (string)($arch['tipo'] ?? 'application/octet-stream');
    $nombreDescarga = (string)$arch['nombre'];
    try {
        google_exigir_configurado_('descargar el archivo adjunto');
        $token = google_access_token_();
        if (isset($GLOBALS['TAR_EXPORTAR'][$tipo])) {
            list($mimeExport, $extExport) = $GLOBALS['TAR_EXPORTAR'][$tipo];
            $bytes = google_get_binario_(
                GOOGLE_DRIVE_API . '/files/' . rawurlencode((string)$arch['drive_file_id'])
                . '/export?mimeType=' . urlencode($mimeExport),
                $token,
                'descargar el archivo adjunto'
            );
            $tipo = $mimeExport;
            $ext = pathinfo($nombreDescarga, PATHINFO_EXTENSION);
            if ($ext !== ltrim($extExport, '.')) {
                $nombreDescarga .= $extExport;
            }
        } elseif (strpos($tipo, 'application/vnd.google-apps.') === 0) {
            responder_error('Ese archivo es de Google (por ejemplo un formulario o un dibujo) y no se puede descargar así. Pídele a tu maestro que te lo pase en otro formato.', 400);
        } else {
            $bytes = google_get_binario_(
                GOOGLE_DRIVE_API . '/files/' . rawurlencode((string)$arch['drive_file_id']) . '?alt=media',
                $token,
                'descargar el archivo adjunto'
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

/* ==================== Acciones POST ==================== */
$datos = ($metodo === 'POST') ? tar_leer_json() : [];
$panelPost = trim((string)($datos['panel'] ?? $panelGet));

/* ==================== crear (POST, maestro) ==================== */
if ($accion === 'crear' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $titulo = trim((string)($datos['titulo'] ?? ''));
    $instrucciones = trim((string)($datos['instrucciones'] ?? ''));
    $nivel = trim((string)($datos['nivel'] ?? ''));
    $grado = trim((string)($datos['grado'] ?? ''));
    $fechaEntrega = trim((string)($datos['fecha_entrega'] ?? ''));
    $tipo = trim((string)($datos['tipo'] ?? 'ambos'));
    $puntos = (int)($datos['puntos'] ?? 10);
    $rasgo = trim((string)($datos['rasgo'] ?? ''));
    $tema = trim((string)($datos['tema'] ?? ''));
    $periodo = trim((string)($datos['periodo'] ?? ''));
    if ($titulo === '' || $instrucciones === '') {
        responder_error('La tarea necesita título e instrucciones.', 400);
    }
    if (tar_largo_($titulo) > 200) responder_error('El título es demasiado largo (máximo 200 caracteres).', 400);
    if (tar_largo_($instrucciones) > TAR_MAX_TEXTO) {
        responder_error('Las instrucciones son demasiado largas (máximo ' . TAR_MAX_TEXTO . ' caracteres).', 400);
    }
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado.', 400);
    }
    if (!in_array($tipo, ['archivo', 'texto', 'ambos'], true)) {
        responder_error('El tipo de entrega no es válido.', 400);
    }
    if ($puntos < 1 || $puntos > 100) {
        responder_error('Los puntos deben estar entre 1 y 100.', 400);
    }
    $ts = strtotime($fechaEntrega);
    if ($ts === false) responder_error('La fecha de entrega no es válida.', 400);
    if ($ts <= time()) {
        responder_error('La fecha de entrega debe ser futura.', 400);
    }
    if ($rasgo === '') $rasgo = tar_rasgo_por_defecto_($nivel);
    if (!tar_rasgo_valido_($pdo, $nivel, $rasgo)) {
        responder_error('El rasgo "' . $rasgo . '" no está en el esquema de ' . $nivel . '. Defínelo primero en Calificaciones, pestaña Esquemas.', 400);
    }
    if ($tema !== '' && tar_largo_($tema) > 120) {
        responder_error('El tema es demasiado largo (máximo 120 caracteres).', 400);
    }
    if ($periodo === '') {
        $periodo = tar_periodo_activo_();
        if ($periodo === '') {
            try {
                $periodo = (string)$pdo->query(
                    'SELECT nombre FROM periodos ORDER BY id DESC LIMIT 1'
                )->fetchColumn();
            } catch (Exception $e) {
                $periodo = '';
            }
        }
    }
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO tareas (titulo, instrucciones, nivel, grado,
             fecha_entrega, tipo, puntos, rasgo, tema, periodo, creado_por)
             VALUES (:t, :i, :n, :g, :f, :ti, :p, :r, :te, :pe, :c)'
        );
        $stmt->execute([
            ':t' => $titulo, ':i' => $instrucciones,
            ':n' => $nivel, ':g' => $grado,
            ':f' => date('Y-m-d H:i:s', $ts),
            ':ti' => $tipo, ':p' => $puntos, ':r' => $rasgo,
            ':te' => $tema === '' ? null : $tema,
            ':pe' => $periodo, ':c' => $s['usuario'],
        ]);
        $id = (int)$pdo->lastInsertId();
        tar_auditar_($pdo, 'crear_tarea', $s['usuario'],
            'Tarea "' . $titulo . '" (' . $nivel . ' ' . $grado .
            ', ' . $periodo . ')');
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            responder_error('Ya hay una tarea con ese título en este grupo y rasgo. Cambia el título.', 409);
        }
        responder_error('No se pudo crear la tarea.', 500);
    } catch (Exception $e) {
        responder_error('No se pudo crear la tarea.', 500);
    }
    responder_json([
        'ok' => true, 'id' => $id,
        'tarea' => tar_tarea_json_($pdo, tar_tarea_($pdo, $id)),
    ]);
}

/* ==================== editar (POST, maestro) ==================== */
/* Con entregas ya hechas, solo se pueden cambiar la fecha de entrega
   (extenderla, decisión 4) y las instrucciones: el título, el rasgo,
   el tema y los puntos ya alimentan notas en Calificaciones y no se
   mueven. Sin entregas, se puede cambiar todo salvo nivel, grado y
   periodo. */
if ($accion === 'editar' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Esa tarea no existe.', 404);
    $tarea = tar_tarea_($pdo, $id);
    $conEntregas = false;
    $conCalificadas = false;
    try {
        $st = $pdo->prepare(
            'SELECT COUNT(*) AS c,
             SUM(CASE WHEN estado = \'calificada\' THEN 1 ELSE 0 END) AS cal
             FROM tareas_entregas WHERE tarea_id = :t'
        );
        $st->execute([':t' => $id]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        $conEntregas = (int)($c['c'] ?? 0) > 0;
        $conCalificadas = (int)($c['cal'] ?? 0) > 0;
    } catch (Exception $e) {
    }
    $cambios = [];
    $params = [':id' => $id];
    if (isset($datos['fecha_entrega'])) {
        $ts = strtotime(trim((string)$datos['fecha_entrega']));
        if ($ts === false) responder_error('La fecha de entrega no es válida.', 400);
        $cambios[] = 'fecha_entrega = :f';
        $params[':f'] = date('Y-m-d H:i:s', $ts);
    }
    if (isset($datos['instrucciones'])) {
        $ins = trim((string)$datos['instrucciones']);
        if ($ins === '' || tar_largo_($ins) > TAR_MAX_TEXTO) {
            responder_error('Las instrucciones no pueden estar vacías ni pasar de ' . TAR_MAX_TEXTO . ' caracteres.', 400);
        }
        $cambios[] = 'instrucciones = :i';
        $params[':i'] = $ins;
    }
    if (!$conEntregas) {
        if (isset($datos['titulo'])) {
            $t = trim((string)$datos['titulo']);
            if ($t === '' || tar_largo_($t) > 200) {
                responder_error('El título no puede estar vacío ni pasar de 200 caracteres.', 400);
            }
            $cambios[] = 'titulo = :t';
            $params[':t'] = $t;
        }
        if (isset($datos['rasgo'])) {
            $r = trim((string)$datos['rasgo']);
            if ($r === '' || !tar_rasgo_valido_($pdo, $tarea['nivel'], $r)) {
                responder_error('El rasgo no es válido para este nivel.', 400);
            }
            $cambios[] = 'rasgo = :r';
            $params[':r'] = $r;
        }
        if (isset($datos['tema'])) {
            $te = trim((string)$datos['tema']);
            if (tar_largo_($te) > 120) {
                responder_error('El tema es demasiado largo (máximo 120 caracteres).', 400);
            }
            $cambios[] = 'tema = :te';
            $params[':te'] = $te === '' ? null : $te;
        }
    }
    if (!$conCalificadas && isset($datos['puntos'])) {
        $p = (int)$datos['puntos'];
        if ($p < 1 || $p > 100) {
            responder_error('Los puntos deben estar entre 1 y 100.', 400);
        }
        $cambios[] = 'puntos = :p';
        $params[':p'] = $p;
    }
    if (!$cambios) {
        responder_error('No hay cambios que guardar (con entregas solo se pueden cambiar la fecha y las instrucciones).', 400);
    }
    try {
        $stmt = $pdo->prepare(
            'UPDATE tareas SET ' . implode(', ', $cambios) . ' WHERE id = :id'
        );
        $stmt->execute($params);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            responder_error('Ya hay una tarea con ese título en este grupo y rasgo. Cambia el título.', 409);
        }
        responder_error('No se pudo guardar la tarea.', 500);
    }
    responder_json([
        'ok' => true, 'id' => $id,
        'tarea' => tar_tarea_json_($pdo, tar_tarea_($pdo, $id)),
    ]);
}

/* ==================== archivar (POST, maestro) ==================== */
if ($accion === 'archivar' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Esa tarea no existe.', 404);
    tar_tarea_($pdo, $id);
    $archivada = !empty($datos['archivada']) ? 1 : 0;
    try {
        $stmt = $pdo->prepare(
            'UPDATE tareas SET archivada = :a WHERE id = :id'
        );
        $stmt->execute([':a' => $archivada, ':id' => $id]);
    } catch (Exception $e) {
        responder_error('No se pudo guardar el cambio.', 500);
    }
    responder_json([
        'ok' => true, 'id' => $id, 'archivada' => $archivada === 1,
    ]);
}

/* ==================== eliminar (POST, maestro) ==================== */
/* Fase 42: borrado REAL de una tarea, tenga o no entregas (antes solo
   se podía borrar sin entregas y con entregas tocaba archivar). El
   frente confirma con la advertencia de irreversibilidad y manda
   `confirmar`; la cascada (entregas, comentarios, enlaces de archivo
   y notas de Calificaciones) vive en tar_eliminar_tareas_. */
if ($accion === 'eliminar' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    tar_exigir_confirmacion_($datos);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Esa tarea no existe.', 404);
    tar_tarea_($pdo, $id);
    try {
        list($conteos, $titulos) = tar_eliminar_tareas_($pdo, [$id], $s['usuario']);
    } catch (Exception $e) {
        responder_error('No se pudo eliminar la tarea.', 500);
    }
    responder_json(['ok' => true, 'id' => $id, 'conteos' => $conteos]);
}

/* ==================== eliminar_varias (POST, maestro) ==================== */
/* Fase 42: borrado real de las tareas seleccionadas con casillas en la
   lista del maestro, con la misma confirmación y cascada. */
if ($accion === 'eliminar_varias' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    tar_exigir_confirmacion_($datos);
    $ids = isset($datos['ids']) && is_array($datos['ids']) ? $datos['ids'] : [];
    if (!count($ids)) {
        responder_error('Selecciona al menos una tarea para eliminar.', 400);
    }
    if (count($ids) > 500) {
        responder_error('Son demasiadas tareas de una vez (máximo 500).', 400);
    }
    try {
        list($conteos, $titulos) = tar_eliminar_tareas_($pdo, $ids, $s['usuario']);
    } catch (Exception $e) {
        responder_error('No se pudieron eliminar las tareas.', 500);
    }
    if ($conteos['tareas'] === 0) {
        responder_error('Esas tareas ya no existen.', 404);
    }
    responder_json(['ok' => true, 'conteos' => $conteos]);
}

/* ==================== eliminar_todas (POST, maestro) ==================== */
/* Fase 42: borrado real de TODAS las tareas del sistema (todos los
   grupos y periodos), con confirmación reforzada en el frente (total
   exacto de `conteo_tareas` + doble confirmación) y la misma cascada.
   Los archivos de «Mi nube» de los alumnos no se tocan. */
if ($accion === 'eliminar_todas' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    tar_exigir_confirmacion_($datos);
    $ids = $pdo->query('SELECT id FROM tareas')->fetchAll(PDO::FETCH_COLUMN);
    if (!count($ids)) {
        responder_error('No hay tareas para eliminar.', 400);
    }
    try {
        list($conteos, $titulos) = tar_eliminar_tareas_($pdo, $ids, $s['usuario']);
    } catch (Exception $e) {
        responder_error('No se pudieron eliminar las tareas.', 500);
    }
    responder_json(['ok' => true, 'conteos' => $conteos]);
}

/* ==================== entregar (POST, alumno) ==================== */
/* Crea o reenvía la entrega (decisión 3: reenvío hasta la fecha de
   entrega; queda la última como vigente). La entrega de una tarea
   calificada no se puede reenviar: el maestro debe devolverla
   primero. El texto se clasifica después, sin bloquear (acción
   `clasificar`, patrón Fase 29/36). */
if ($accion === 'entregar' && $metodo === 'POST') {
    $s = tar_exigir_alumno_($panelPost);
    tar_bloquear_vista_previa_($s, 'entregar tareas');
    $yo = tar_alumno_($pdo, (int)$s['alumno_id']);
    if (!$yo) responder_error('Tu ficha de alumno no está activa.', 403);
    $tareaId = (int)($datos['tarea_id'] ?? 0);
    if ($tareaId <= 0) responder_error('Esa tarea no existe.', 404);
    $tarea = tar_tarea_($pdo, $tareaId);
    if ((int)$tarea['archivada'] === 1) {
        responder_error('Esa tarea está archivada.', 400);
    }
    if ((string)$tarea['nivel'] !== (string)$yo['nivel']
        || (string)$tarea['grado'] !== (string)$yo['grado']) {
        responder_error('Esa tarea no es de tu grupo.', 403);
    }
    if (tar_cerrada_($tarea)) {
        responder_error('La fecha de entrega ya pasó. Pídele a tu maestro que la extienda.', 400);
    }
    $texto = trim((string)($datos['texto'] ?? ''));
    $archivoIds = $datos['archivo_ids'] ?? [];
    if (!is_array($archivoIds)) $archivoIds = [];
    $archivoIds = array_values(array_unique(array_map('intval', $archivoIds)));
    if (count($archivoIds) > TAR_MAX_ARCHIVOS) {
        responder_error('Puedes adjuntar hasta ' . TAR_MAX_ARCHIVOS . ' archivos por entrega.', 400);
    }
    if (tar_largo_($texto) > TAR_MAX_TEXTO) {
        responder_error('El texto es demasiado largo (máximo ' . TAR_MAX_TEXTO . ' caracteres).', 400);
    }
    $tipo = (string)$tarea['tipo'];
    if ($tipo === 'texto' && count($archivoIds) > 0) {
        responder_error('Esta tarea solo acepta texto.', 400);
    }
    if ($tipo === 'archivo' && $texto !== '') {
        responder_error('Esta tarea solo acepta archivos.', 400);
    }
    if ($tipo === 'archivo' && count($archivoIds) === 0) {
        responder_error('Adjunta al menos un archivo.', 400);
    }
    if ($tipo === 'texto' && $texto === '') {
        responder_error('Escribe tu entrega.', 400);
    }
    if ($tipo === 'ambos' && $texto === '' && count($archivoIds) === 0) {
        responder_error('Escribe tu entrega o adjunta un archivo.', 400);
    }
    /* Cada archivo debe ser de la nube del alumno (nunca de otro). */
    $validos = [];
    foreach ($archivoIds as $aid) {
        if ($aid <= 0) continue;
        $st = $pdo->prepare(
            'SELECT id FROM archivos_alumno WHERE id = :id AND alumno_id = :a LIMIT 1'
        );
        $st->execute([':id' => $aid, ':a' => (int)$yo['id']]);
        if ($st->fetch(PDO::FETCH_ASSOC)) $validos[] = $aid;
    }
    if (count($validos) !== count($archivoIds)) {
        responder_error('Uno de los archivos no es tuyo.', 403);
    }
    try {
        $st = $pdo->prepare(
            'SELECT * FROM tareas_entregas
             WHERE tarea_id = :t AND alumno_id = :a LIMIT 1'
        );
        $st->execute([':t' => $tareaId, ':a' => (int)$yo['id']]);
        $previa = $st->fetch(PDO::FETCH_ASSOC);
        if ($previa && (string)$previa['estado'] === 'calificada') {
            responder_error('Tu entrega ya está calificada. Si quieres cambiarla, pídele a tu maestro que te la devuelva.', 400);
        }
        $pdo->beginTransaction();
        if ($previa) {
            $upd = $pdo->prepare(
                'UPDATE tareas_entregas SET texto = :x, estado = \'entregada\',
                 calificacion = NULL, comentario = NULL,
                 clasificacion = NULL, eliminado_por = NULL,
                 eliminado_en = NULL, visto_maestro = 0,
                 entregado_en = NOW() WHERE id = :id'
            );
            $upd->execute([
                ':x' => $texto === '' ? null : $texto,
                ':id' => (int)$previa['id'],
            ]);
            $entregaId = (int)$previa['id'];
            $del = $pdo->prepare(
                'DELETE FROM tareas_entregas_archivos WHERE entrega_id = :e'
            );
            $del->execute([':e' => $entregaId]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO tareas_entregas (tarea_id, alumno_id, texto,
                 estado, visto_maestro)
                 VALUES (:t, :a, :x, \'entregada\', 0)'
            );
            $ins->execute([
                ':t' => $tareaId, ':a' => (int)$yo['id'],
                ':x' => $texto === '' ? null : $texto,
            ]);
            $entregaId = (int)$pdo->lastInsertId();
        }
        foreach ($validos as $aid) {
            $insA = $pdo->prepare(
                'INSERT INTO tareas_entregas_archivos (entrega_id, archivo_id)
                 VALUES (:e, :a)'
            );
            $insA->execute([':e' => $entregaId, ':a' => $aid]);
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo guardar tu entrega.', 500);
    }
    $stF = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
    $stF->execute([':id' => $entregaId]);
    $filaF = $stF->fetch(PDO::FETCH_ASSOC);
    responder_json([
        'ok' => true, 'id' => $entregaId,
        'clasificar' => $texto !== '',
        'entrega' => $filaF ? tar_entrega_json_($pdo, $filaF, false) : null,
    ]);
}

/* ==================== clasificar (POST, alumno o maestro) ==================== */
/* Clasifica con Gemini el texto de una entrega o de un comentario
   (decisión 7). El frente la llama después de entregar o de
   comentar, sin bloquear: si Gemini falla, el texto queda sin
   clasificar y `reclasificar` lo retoma. Si es `urgente`, se modera
   (borrado suave + advertencia + reporte, Fase 36); si es `alerta`,
   solo se marca para el maestro (no se borra ni se advierte). */
if ($accion === 'clasificar' && $metodo === 'POST') {
    $s = tar_sesion_($panelPost);
    tar_bloquear_vista_previa_($s, 'clasificar entregas');
    $entregaId = (int)($datos['entrega_id'] ?? 0);
    $comentarioId = (int)($datos['comentario_id'] ?? 0);
    if ($entregaId > 0) {
        $tabla = 'tareas_entregas';
        $stmt = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $entregaId]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) responder_error('Esa entrega no existe.', 404);
        if ($s['quien'] === 'alumno'
            && (int)$fila['alumno_id'] !== (int)$s['alumno_id']) {
            responder_error('Solo quien envió la entrega puede clasificarla.', 403);
        }
        $id = $entregaId;
    } elseif ($comentarioId > 0) {
        $tabla = 'tareas_comentarios';
        $stmt = $pdo->prepare('SELECT * FROM tareas_comentarios WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $comentarioId]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) responder_error('Ese comentario no existe.', 404);
        if ($s['quien'] === 'alumno'
            && ((string)$fila['autor_tipo'] !== 'alumno'
                || (int)$fila['autor_id'] !== (int)$s['alumno_id'])) {
            responder_error('Solo quien escribió el comentario puede clasificarlo.', 403);
        }
        if ((string)$fila['autor_tipo'] !== 'alumno') {
            responder_json(['ok' => true, 'id' => $comentarioId, 'clasificacion' => null]);
        }
        $id = $comentarioId;
    } else {
        responder_error('Falta la entrega o el comentario.', 400);
    }
    if ($fila['clasificacion'] !== null) {
        responder_json([
            'ok' => true, 'id' => $id,
            'clasificacion' => (string)$fila['clasificacion'],
            'moderado' => $fila['eliminado_por'] === 'sistema',
        ]);
    }
    $texto = trim((string)($fila['texto'] ?? ''));
    if ($texto === '') {
        responder_json(['ok' => true, 'id' => $id, 'clasificacion' => null]);
    }
    $clas = tar_clasificar_texto_($texto);
    if ($clas === null) {
        responder_json(['ok' => false, 'id' => $id, 'clasificacion' => null]);
    }
    if ($clas === 'urgente') {
        $moderado = tar_moderar_si_grave_($pdo, $tabla, $fila, 'urgente');
        responder_json([
            'ok' => true, 'id' => $id, 'clasificacion' => 'urgente',
            'moderado' => $moderado,
        ]);
    }
    $upd = $pdo->prepare(
        'UPDATE ' . $tabla . ' SET clasificacion = :c
         WHERE id = :id AND clasificacion IS NULL'
    );
    $upd->execute([':c' => $clas, ':id' => $id]);
    responder_json(['ok' => true, 'id' => $id, 'clasificacion' => $clas]);
}

/* ==================== reclasificar (POST, maestro) ==================== */
/* Retoma las entregas y los comentarios del alumno sin clasificar
   (Gemini falló al enviar o llegaron antes de que se clasificaran),
   como `reclasificar_pendientes` de la Fase 34: máximo 50 de cada
   tipo por llamada y 40 segundos de trabajo compartidos. La
   respuesta dice cuántos se clasificaron, cuántos se moderaron y
   cuántos pendientes quedan de verdad. */
if ($accion === 'reclasificar' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $inicio = microtime(true);
    try {
        $stmt = $pdo->query(
            'SELECT * FROM tareas_entregas
             WHERE clasificacion IS NULL AND texto IS NOT NULL
               AND texto <> \'\' AND eliminado_por IS NULL
             ORDER BY entregado_en ASC LIMIT 50'
        );
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        responder_error('No se pudieron cargar las entregas pendientes.', 500);
    }
    $clasificados = 0;
    $moderados = 0;
    foreach ($filas as $f) {
        if (microtime(true) - $inicio > 40) break;
        $clas = tar_clasificar_texto_((string)$f['texto']);
        if ($clas === null) continue;
        if ($clas === 'urgente') {
            if (tar_moderar_si_grave_($pdo, 'tareas_entregas', $f, 'urgente')) {
                $moderados++;
            }
            $clasificados++;
            continue;
        }
        $upd = $pdo->prepare(
            'UPDATE tareas_entregas SET clasificacion = :c
             WHERE id = :id AND clasificacion IS NULL'
        );
        $upd->execute([':c' => $clas, ':id' => (int)$f['id']]);
        $clasificados++;
    }
    /* Fase 39c: también los comentarios del alumno sin clasificar
       (decisión 7), con el mismo tope de tiempo compartido. Los
       comentarios del maestro nunca se clasifican. */
    try {
        $stmtC = $pdo->query(
            'SELECT * FROM tareas_comentarios
             WHERE autor_tipo = \'alumno\' AND clasificacion IS NULL
               AND texto <> \'\' AND eliminado_por IS NULL
             ORDER BY creado_en ASC LIMIT 50'
        );
        $filasC = $stmtC->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $filasC = [];
    }
    foreach ($filasC as $f) {
        if (microtime(true) - $inicio > 40) break;
        $clas = tar_clasificar_texto_((string)$f['texto']);
        if ($clas === null) continue;
        if ($clas === 'urgente') {
            if (tar_moderar_si_grave_($pdo, 'tareas_comentarios', $f, 'urgente')) {
                $moderados++;
            }
            $clasificados++;
            continue;
        }
        $updC = $pdo->prepare(
            'UPDATE tareas_comentarios SET clasificacion = :c
             WHERE id = :id AND clasificacion IS NULL'
        );
        $updC->execute([':c' => $clas, ':id' => (int)$f['id']]);
        if ($updC->rowCount() > 0) $clasificados++;
    }
    $restan = 0;
    try {
        $restan += (int)$pdo->query(
            "SELECT COUNT(*) FROM tareas_entregas
             WHERE clasificacion IS NULL AND texto IS NOT NULL
               AND texto <> '' AND eliminado_por IS NULL"
        )->fetchColumn();
        $restan += (int)$pdo->query(
            "SELECT COUNT(*) FROM tareas_comentarios
             WHERE autor_tipo = 'alumno' AND clasificacion IS NULL
               AND texto <> '' AND eliminado_por IS NULL"
        )->fetchColumn();
    } catch (Exception $e) {
        $restan = 0;
    }
    responder_json([
        'ok' => true, 'clasificados' => $clasificados,
        'moderados' => $moderados, 'pendientes' => $restan,
        'revisados' => count($filas) + count($filasC),
    ]);
}

/* ==================== calificar (POST, maestro) ==================== */
/* Califica una entrega de 0 a puntos y deja la nota en Calificaciones
   (decisión 5): nota bruta en la entrega, nota normalizada 0-10 en
   calificaciones con el rasgo y el tema de la tarea y el concepto =
   título de la tarea. Si ya existía una nota con ese concepto y rasgo
   para ese alumno (manual o de Classroom), la tarea TOMA POSESIÓN de
   esa fila (patrón Fase 14: la edición en la tabla toma posesión) y
   la respuesta avisa de qué origen venía. */
if ($accion === 'calificar' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $entregaId = (int)($datos['entrega_id'] ?? 0);
    if ($entregaId <= 0) responder_error('Esa entrega no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $entregaId]);
    $entrega = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$entrega) responder_error('Esa entrega no existe.', 404);
    $tarea = tar_tarea_($pdo, (int)$entrega['tarea_id']);
    $nota = $datos['calificacion'] ?? null;
    if (!is_numeric($nota)) {
        responder_error('La calificación debe ser un número entre 0 y ' . (int)$tarea['puntos'] . '.', 400);
    }
    $nota = (float)$nota;
    if ($nota < 0 || $nota > (float)$tarea['puntos']) {
        responder_error('La calificación debe estar entre 0 y ' . (int)$tarea['puntos'] . '.', 400);
    }
    $nota = round($nota, 1);
    $comentario = trim((string)($datos['comentario'] ?? ''));
    if (tar_largo_($comentario) > TAR_MAX_TEXTO) {
        responder_error('El comentario es demasiado largo (máximo ' . TAR_MAX_TEXTO . ' caracteres).', 400);
    }
    $stA = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE id = :id LIMIT 1'
    );
    $stA->execute([':id' => $entrega['alumno_id']]);
    $alumno = $stA->fetch(PDO::FETCH_ASSOC);
    if (!$alumno) responder_error('El alumno de esta entrega no existe.', 404);
    $normalizada = tar_normalizar_nota_($nota, (int)$tarea['puntos']);
    $origen = tar_origen_tarea_($pdo);
    $fechaHoy = date('Y-m-d');
    $origenPrevio = null;
    try {
        $pdo->beginTransaction();
        $origenPrevio = tar_calificar_entrega_($pdo, $tarea, $entrega,
            $alumno, $nota, $comentario, $origen, $fechaHoy);
        $pdo->commit();
        tar_auditar_($pdo, 'calificar', $s['usuario'],
            'Tarea "' . $tarea['titulo'] . '": ' .
            tar_nombre_alumno_($alumno) . ' ' . $nota . '/' .
            (int)$tarea['puntos'] . ' (nota ' . $normalizada . '/10)');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo guardar la calificación.', 500);
    }
    $stF = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
    $stF->execute([':id' => $entregaId]);
    $filaF = $stF->fetch(PDO::FETCH_ASSOC);
    responder_json([
        'ok' => true, 'id' => $entregaId,
        'nota_normalizada' => $normalizada,
        'origen' => $origen,
        'origen_previo' => $origenPrevio,
        'entrega' => $filaF ? tar_entrega_json_($pdo, $filaF, true) : null,
    ]);
}

/* ==================== calificar_todas (POST, maestro) ==================== */
/* Fase 42 (pedido de Josué: «calificar todas las tareas al mismo
   tiempo con una misma nota»): aplica la misma nota a TODAS las
   entregas vigentes de la tarea (entregada o ya calificada; la
   devuelta no, está para rehacer) en UNA transacción, con el mismo
   núcleo que la calificación individual: la nota normalizada cae en
   Calificaciones con tema/rasgo/tarea_id y cada alumno recibe su
   aviso «Calificada» en la campana (visto_alumno = 0). La nota va en
   la escala de la tarea (0..puntos, como la individual; con los 10
   puntos por defecto es 0..10). El comentario es opcional: si viene
   vacío se conserva el comentario privado que ya tenía cada entrega.
   Devuelve el conteo exacto y cuántas ya tenían nota (se actualizaron). */
if ($accion === 'calificar_todas' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $tareaId = (int)($datos['tarea_id'] ?? 0);
    if ($tareaId <= 0) responder_error('Esa tarea no existe.', 404);
    $tarea = tar_tarea_($pdo, $tareaId);
    $nota = $datos['calificacion'] ?? null;
    if (!is_numeric($nota)) {
        responder_error('La calificación debe ser un número entre 0 y ' . (int)$tarea['puntos'] . '.', 400);
    }
    $nota = (float)$nota;
    if ($nota < 0 || $nota > (float)$tarea['puntos']) {
        responder_error('La calificación debe estar entre 0 y ' . (int)$tarea['puntos'] . '.', 400);
    }
    $nota = round($nota, 1);
    $comentario = trim((string)($datos['comentario'] ?? ''));
    if (tar_largo_($comentario) > TAR_MAX_TEXTO) {
        responder_error('El comentario es demasiado largo (máximo ' . TAR_MAX_TEXTO . ' caracteres).', 400);
    }
    $stmt = $pdo->prepare(
        'SELECT * FROM tareas_entregas
         WHERE tarea_id = :t AND estado IN (\'entregada\', \'calificada\')
         ORDER BY id'
    );
    $stmt->execute([':t' => $tareaId]);
    $entregas = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!count($entregas)) {
        responder_error('Esta tarea todavía no tiene entregas para calificar.', 400);
    }
    $normalizada = tar_normalizar_nota_($nota, (int)$tarea['puntos']);
    $origen = tar_origen_tarea_($pdo);
    $fechaHoy = date('Y-m-d');
    $actualizadas = 0;
    try {
        $pdo->beginTransaction();
        foreach ($entregas as $entrega) {
            $stA = $pdo->prepare(
                'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
                 WHERE id = :id LIMIT 1'
            );
            $stA->execute([':id' => $entrega['alumno_id']]);
            $alumno = $stA->fetch(PDO::FETCH_ASSOC);
            if (!$alumno) {
                throw new Exception('Alumno inexistente en una entrega.');
            }
            if ((string)$entrega['estado'] === 'calificada') $actualizadas++;
            tar_calificar_entrega_($pdo, $tarea, $entrega, $alumno, $nota,
                $comentario === '' ? null : $comentario, $origen, $fechaHoy);
        }
        $pdo->commit();
        tar_auditar_($pdo, 'calificar', $s['usuario'],
            'Tarea "' . $tarea['titulo'] . '": calificación masiva de ' .
            count($entregas) . ' entrega(s) con ' . $nota . '/' .
            (int)$tarea['puntos'] . ' (nota ' . $normalizada . '/10, ' .
            $actualizadas . ' ya tenían nota)');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudieron calificar las entregas.', 500);
    }
    responder_json([
        'ok' => true, 'tarea_id' => $tareaId,
        'calificadas' => count($entregas),
        'actualizadas' => $actualizadas,
        'nota' => $nota,
        'nota_normalizada' => $normalizada,
        'origen' => $origen,
    ]);
}

/* ==================== devolver (POST, maestro) ==================== */
/* Devuelve una entrega calificada para que el alumno la rehaga
   (decisión de diseño, no de las 9: sin devolver no se puede
   reenviar una tarea calificada). La nota en calificaciones se borra
   (solo esa fila, por tarea_id + alumno) y la entrega vuelve a
   'devuelta' con su comentario. El historial migrado nunca se toca:
   solo se borra la fila que creó esta tarea. */
if ($accion === 'devolver' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $entregaId = (int)($datos['entrega_id'] ?? 0);
    if ($entregaId <= 0) responder_error('Esa entrega no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $entregaId]);
    $entrega = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$entrega) responder_error('Esa entrega no existe.', 404);
    if ((string)$entrega['estado'] !== 'calificada') {
        responder_error('Solo se puede devolver una entrega calificada.', 400);
    }
    $tarea = tar_tarea_($pdo, (int)$entrega['tarea_id']);
    $comentario = trim((string)($datos['comentario'] ?? ''));
    if (tar_largo_($comentario) > TAR_MAX_TEXTO) {
        responder_error('El comentario es demasiado largo (máximo ' . TAR_MAX_TEXTO . ' caracteres).', 400);
    }
    $stA = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE id = :id LIMIT 1'
    );
    $stA->execute([':id' => $entrega['alumno_id']]);
    $alumno = $stA->fetch(PDO::FETCH_ASSOC);
    if (!$alumno) responder_error('El alumno de esta entrega no existe.', 404);
    try {
        $pdo->beginTransaction();
        $del = $pdo->prepare(
            'DELETE FROM calificaciones
             WHERE tarea_id = :tid AND periodo = :p AND nivel = :n
               AND grado = :g AND nombre = :nom AND apellidos = :ape
               AND rasgo = :r AND concepto = :co'
        );
        $del->execute([
            ':tid' => (int)$tarea['id'], ':p' => $tarea['periodo'],
            ':n' => $tarea['nivel'], ':g' => $tarea['grado'],
            ':nom' => $alumno['nombre'], ':ape' => $alumno['apellidos'],
            ':r' => $tarea['rasgo'], ':co' => $tarea['titulo'],
        ]);
        $upd = $pdo->prepare(
            'UPDATE tareas_entregas SET estado = \'devuelta\',
             calificacion = NULL, visto_alumno = 0 WHERE id = :id'
        );
        $upd->execute([':id' => $entregaId]);
        $textoSistema = 'El maestro devolvió la tarea.';
        if ($comentario !== '') $textoSistema .= ' ' . $comentario;
        $insC = $pdo->prepare(
            'INSERT INTO tareas_comentarios (entrega_id, autor_tipo,
             autor_id, texto) VALUES (:e, \'maestro\', :a, :t)'
        );
        $insC->execute([
            ':e' => $entregaId,
            ':a' => tar_maestro_id_($pdo, $s['usuario']),
            ':t' => $textoSistema,
        ]);
        $pdo->commit();
        tar_auditar_($pdo, 'devolver', $s['usuario'],
            'Tarea "' . $tarea['titulo'] . '": devuelta a ' .
            tar_nombre_alumno_($alumno));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo devolver la entrega.', 500);
    }
    $stF = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
    $stF->execute([':id' => $entregaId]);
    $filaF = $stF->fetch(PDO::FETCH_ASSOC);
    responder_json([
        'ok' => true, 'id' => $entregaId,
        'entrega' => $filaF ? tar_entrega_json_($pdo, $filaF, true) : null,
    ]);
}

/* ==================== comentar (POST, maestro o alumno) ==================== */
/* Comentario privado sobre una entrega (decisión 6): solo lo ven ese
   alumno y el maestro. El comentario del maestro avisa al alumno
   (visto_alumno=0); el del alumno avisa al maestro (visto_maestro=0).
   El comentario del alumno se clasifica después, sin bloquear
   (decisión 7); el del maestro nunca se modera. */
if ($accion === 'comentar' && $metodo === 'POST') {
    $s = tar_sesion_($panelPost);
    tar_bloquear_vista_previa_($s, 'comentar tareas');
    $entregaId = (int)($datos['entrega_id'] ?? 0);
    if ($entregaId <= 0) responder_error('Esa entrega no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM tareas_entregas WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $entregaId]);
    $entrega = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$entrega) responder_error('Esa entrega no existe.', 404);
    $esMaestro = $s['quien'] === 'maestro';
    if (!$esMaestro && (int)$entrega['alumno_id'] !== (int)$s['alumno_id']) {
        responder_error('Esa entrega no existe.', 404);
    }
    $texto = trim((string)($datos['texto'] ?? ''));
    if ($texto === '' || tar_largo_($texto) > TAR_MAX_TEXTO) {
        responder_error('El comentario no puede estar vacío ni pasar de ' . TAR_MAX_TEXTO . ' caracteres.', 400);
    }
    try {
        $pdo->beginTransaction();
        $autorId = $esMaestro
            ? tar_maestro_id_($pdo, $s['usuario'])
            : (int)$s['alumno_id'];
        $ins = $pdo->prepare(
            'INSERT INTO tareas_comentarios (entrega_id, autor_tipo,
             autor_id, texto) VALUES (:e, :t, :a, :x)'
        );
        $ins->execute([
            ':e' => $entregaId,
            ':t' => $esMaestro ? 'maestro' : 'alumno',
            ':a' => $autorId, ':x' => $texto,
        ]);
        $comentarioId = (int)$pdo->lastInsertId();
        if ($esMaestro) {
            $upd = $pdo->prepare(
                'UPDATE tareas_entregas SET visto_alumno = 0 WHERE id = :id'
            );
        } else {
            $upd = $pdo->prepare(
                'UPDATE tareas_entregas SET visto_maestro = 0 WHERE id = :id'
            );
        }
        $upd->execute([':id' => $entregaId]);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        responder_error('No se pudo guardar el comentario.', 500);
    }
    responder_json([
        'ok' => true, 'id' => $comentarioId,
        'clasificar' => !$esMaestro,
    ]);
}

/* ==================== restaurar (POST, maestro) ==================== */
/* Restaura el texto moderado de una entrega o de un comentario
   (borrado suave por `sistema`, Fase 36): el texto vuelve a verse. */
if ($accion === 'restaurar' && $metodo === 'POST') {
    $s = tar_exigir_maestro_($panelPost);
    $entregaId = (int)($datos['entrega_id'] ?? 0);
    $comentarioId = (int)($datos['comentario_id'] ?? 0);
    if ($entregaId > 0) {
        $ok = tar_restaurar_texto_($pdo, 'tareas_entregas', $entregaId, $s['usuario']);
        responder_json(['ok' => $ok, 'id' => $entregaId]);
    }
    if ($comentarioId > 0) {
        $ok = tar_restaurar_texto_($pdo, 'tareas_comentarios', $comentarioId, $s['usuario']);
        responder_json(['ok' => $ok, 'id' => $comentarioId]);
    }
    responder_error('Falta la entrega o el comentario.', 400);
}

/* Una acción conocida con el método equivocado se rechaza con 405
   (patrón de api/cuentas-alumno.php, Fase 21b). */
if (in_array($accion, ['listar', 'por_calificar', 'entregas', 'entrega',
    'mis_tareas', 'temas', 'descargar_archivo', 'conteo_tareas', 'crear',
    'editar', 'archivar', 'eliminar', 'eliminar_varias', 'eliminar_todas',
    'entregar', 'clasificar', 'reclasificar', 'calificar',
    'calificar_todas', 'devolver', 'comentar', 'restaurar'], true)) {
    responder_error('Método no permitido para esta acción.', 405);
}

responder_error('Acción no válida.', 400);

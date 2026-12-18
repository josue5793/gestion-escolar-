<?php
/* ==========================================================================
   api/mensajes.php — Gestión Escolar V 3.1 (Fase 29, Mensajes entre
   alumnos y profesor estilo bandeja de correo)

   Bandeja estilo correo para los alumnos y para el maestro, con adjuntos
   desde «Mis archivos» (la nube de Drive del alumno, Fase 26/27) y zona
   de notificaciones dentro de la app (campana con contador, sin push ni
   correo en esta versión). Gemini clasifica el texto al enviarse
   (normal / revisar / urgente / alerta) y, desde la Fase 36, actúa
   solo sobre lo grave: borra suave el mensaje, advierte al autor y
   deja el reporte al maestro (ver «Fase 36» abajo). Si Gemini falla o
   tarda, el mensaje se envía igual y queda sin clasificar.

   Fase 29b (9 dic 2026, corrección de la verificación en vivo de la
   Fase 29): el adjunto viaja como `archivo_id` (id de la fila de
   archivos_alumno) porque el frente nunca ve el Drive ID; el frente
   preselecciona al remitente al responder aunque no esté en la lista
   Para; al eliminar un mensaje en Supervisión se recarga Supervisión
   (antes recargaba Recibidos y la lista quedaba en blanco).

   Fase 34 (10 dic 2026, docente a todos, supervisión por alumno y
   vigilancia de Gemini): el maestro envía un mensaje a todo un grupo,
   a todo un nivel o a toda la escuela (`enviar_masivo`, con conteo
   exacto antes de enviar y confirmación); los mensajes de un envío
   masivo comparten un `lote` (columna aditiva VARCHAR(32) NULL,
   aprobada por Josué el 10 dic 2026) y Enviados los agrupa en una
   fila; la pestaña «Por alumno» (`resumen_alumnos`) resume por alumno
   enviados, recibidos, revisar, urgente, sin clasificar y sus
   destinatarios; Supervisión admite `incluir_maestro=1` y devuelve
   contadores; el prompt de Gemini nombra malas palabras,
   obscenidades y agresiones, y el maestro puede clasificar un mensaje
   individual o pedir `reclasificar_pendientes` (máximo 50 por
   llamada, con tope de tiempo para no pasarse del presupuesto de
   50 s); la campana del maestro suma también los «revisar» de los
   últimos 7 días. Los mensajes del maestro NO se clasifican nunca.

   Fase 36 (10 dic 2026, moderación en tiempo real + control del
   docente; primera de la v3.2, aprobada por Josué con las 10
   propuestas del diseño): CAMBIO DE REGLA — la de la Fase 29
   («Gemini solo clasifica, nunca borra solo») queda sustituida por
   «Gemini actúa solo sobre lo grave; el maestro supervisa, restaura
   y bloquea». Clasificación estricta con 4 etiquetas: `urgente` es
   CUALQUIER insulto, burla, apodo ofensivo, mala palabra, obscenidad,
   grosería, agresión, amenaza o acoso, literal o en broma (incluido
   el «te odio» en broma); `revisar` solo lo ambiguo sin ofensa clara;
   `alerta` solo señales de autolesión (sin borrado ni advertencia
   automática: aviso urgente al maestro, que actúa en persona);
   `normal` lo limpio. Si es `urgente`, en UNA transacción se guarda
   la etiqueta, se marca borrado suave por `sistema`, se audita, se
   inserta la advertencia (escrita por Gemini o, si falla o no queda
   tiempo, la plantilla fija) y se audita; el autor ve desaparecer su
   mensaje y recibe la advertencia en privado (remitente `master`),
   el destinatario no recibe aviso y el maestro ve el reporte en
   Supervisión con el texto íntegro. La marca manual del maestro
   nunca dispara moderación. Bloqueo en tres niveles (por alumno, por
   grupo y general) en la tabla aditiva `mensajes_bloqueos`; el
   servidor lo comprueba antes del INSERT en `enviar` (403) y el
   bloqueado sigue recibiendo. Sin auto-bloqueo en v1: el maestro
   decide con el conteo «Auto-eliminados» de «Por alumno». El chat
   grupal NO se construye aquí (Fase 37): la función de moderación
   (`men_moderar_si_grave_`) queda lista para que la use.

   Fase 37 (10 dic 2026, rediseño del panel del alumno; segunda de la
   v3.2): el chat grupal. Un chat por grupo (nivel + grado) con las
   tablas aditivas `chat_grupo_mensajes` (misma forma que `mensajes`:
   de_tipo/de_id/texto/clasificacion/eliminado_por/eliminado_en, más
   nivel/grado; así `men_moderar_si_grave_()` sirve tal cual para el
   chat, con un parámetro de tabla) y `presencia_alumnos`
   (alumno_id, nivel, grado, ultima_actividad, chat_visto_en).
   Acciones nuevas `chat_listar`, `chat_enviar`, `chat_clasificar`,
   `chat_eliminar`, `chat_restaurar`, `chat_conversacion` y
   `chat_salir`. «En línea» = solo quien tiene el chat abierto
   (decisión 4 de Josué: la presencia se marca SOLO mientras la
   sección está abierta; el refresco de 30 s ES el latido, así que no
   hay ping aparte de 3 minutos y `chat_en_linea` va dentro de
   `chat_listar`; al salir de la sección, `chat_salir` borra la fila
   y el alumno deja de verse en línea al momento; si no, caduca a los
   90 s). Últimos 100 mensajes con «Ver anteriores». Texto +
   emoticones (son texto, no adjuntos: la clasificación corre sobre
   el texto igual que en el 1 a 1), sin adjuntos. La moderación de la
   Fase 36 desde el primer día: `chat_enviar` guarda y el frente pide
   `chat_clasificar` después (mismo patrón que `enviar`/`clasificar`);
   si es urgente, la misma función borra suave por `sistema`, advierte
   al autor en privado (1 a 1, en `mensajes`) y audita (mensaje_id
   NULL en la auditoría, con el grupo y el id del chat en el detalle,
   para no confundirlos con los ids de `mensajes`). El maestro escribe
   en el chat (desde el hilo de Supervisión) y modera (eliminar /
   restaurar); la pausa por grupo es el bloqueo de la Fase 36
   (pestaña «Control») y bloquea también el chat. Supervisión mezcla
   los mensajes 1 a 1 y los del chat (filtro «Tipo»: todos / solo
   chat grupal / solo 1 a 1; el grupo sale como «Chat grupal · Nivel
   Grado»). `reclasificar_pendientes` recoge también los grupales sin
   clasificar. La campana del alumno suma los mensajes nuevos del chat
   desde la última vez que lo miró (chat_visto_en, decisión 7);
   tocar el aviso abre el chat. El maestro NO ve el chat en su
   campana: lo ve en Supervisión.

   Fase 41 (11 dic 2026, chat grupal en tiempo real para el
   profesor; recursos en 65, versión completa v3.2.65): Mensajes
   gana la pestaña «Chats grupales» para leer cada chat tal como va
   ocurriendo, sin esperar a Supervisión. Dos acciones nuevas de
   solo lectura y solo maestro: `chat_grupos` (lista de grupos con
   alumnos activos, último mensaje, cuántos en línea y si el grupo
   está pausado) y `chat_docente` (la conversación de un grupo con
   los eliminados y sus marcas; con `desde_id` devuelve solo los
   mensajes nuevos desde el último id visto más los cambios
   recientes —auto-eliminados de los últimos 3 minutos— para el
   sondeo incremental de 5 s del frente, y con `antes_de` carga 100
   más viejos). Escribir, eliminar, restaurar y pausar/reactivar
   reutilizan `chat_enviar`, `chat_eliminar`, `chat_restaurar` y
   `bloquear`/`desbloquear` por grupo: la moderación no cambia
   (tolerancia cero; Gemini sigue vigilando lo que entra en vivo).

   REGLAS (decididas con Josué, 9 dic 2026):
   - Solo uno a uno, sin grupos y sin asunto obligatorio.
   - El alumno solo escribe a compañeros de su mismo nivel+grado y a
     los profesores; el maestro escribe a cualquier alumno.
   - Los alumnos NO pueden borrar mensajes: solo el maestro, y es
     borrado suave (la fila se conserva y queda visible en Supervisión
     marcada con quién y cuándo la eliminó).
   - El adjunto solo lo ven el remitente, el destinatario y el maestro:
     nunca es un enlace directo de Drive; se descarga por la app con
     control de acceso. En la base solo se guarda la referencia
     (drive_file_id), nunca el archivo.
   - La identidad del remitente sale SIEMPRE de la sesión, nunca de un
     parámetro del cliente. El destinatario se valida en el servidor.
   - La clasificación de Gemini corre DESPUÉS de guardar el mensaje
     (acción `clasificar`, llamada por el frente sin bloquear el envío):
     el envío nunca espera a Gemini.
   - Desde la Fase 36, la clasificación `urgente` de Gemini borra
     suave el mensaje y advierte al autor en privado (ver «Fase 36»
     arriba); la marca manual del maestro nunca dispara esa
     moderación. El borrado sigue siendo suave: la fila se conserva,
     se puede restaurar y queda en la auditoría.

   La tabla `mensajes` se auto-asegura al cargar (patrón Fase 7) y
   también está en fase-0/esquema.sql. La foto del remitente se sirve
   por api/foto-perfil.php (Fase 28): un alumno solo ve fotos de
   compañeros de su grupo; la foto de un maestro solo la ve el maestro.

   Acciones (?accion=...):
   Con sesión de alumno o de maestro (el parámetro `panel` elige cuál
   sesión se usa cuando las dos existen en el mismo navegador):
   - destinatarios       (GET): compañeros del grupo + profesores (alumno).
   - listar              (GET): ?carpeta=entrada|enviados según la sesión.
   - leer                (POST): {id} → mensaje completo; marca leído si
     quien lee es el destinatario.
   - conversacion        (POST, Fase 34): {id} o {con: "tipo:id"} → el
     hilo completo entre los dos participantes, en orden cronológico;
     marca leídos los dirigidos a quien lo abre.
   - enviar              (POST): {para_tipo, para_id, texto,
     archivo_id?} → guarda y devuelve el mensaje.
   - clasificar          (POST): {id} → Gemini clasifica el texto del
     mensaje (solo mensajes de alumno); si falla, queda sin clasificar.
     Lo pide el remitente o el maestro (Fase 34). Fase 36: si es
     `urgente`, modera en la misma transacción (borrado suave por
     `sistema` + advertencia al autor) y responde `moderado: true`.
   - marcar_leida        (POST): {id} → marca leído (solo destinatario).
   - adjunto             (GET): ?id= → descarga el adjunto con control
     de acceso (remitente, destinatario o maestro).
   Solo maestro:
   - eliminar            (POST): {id} → borrado suave.
   - restaurar           (POST, Fase 35b): {id} → deshace el borrado
     suave (vuelve a verse para los alumnos) y queda en la auditoría.
   - supervision         (GET): todos los mensajes entre alumnos, con
     filtros (nivel, grado, alumno, desde, hasta, q, solo_marcados).
     Fase 34: incluir_maestro=1 trae también los mensajes del maestro
     y la respuesta trae contadores (urgentes, revisar, sin clasificar).
     Fase 36: filtro moderados=automaticos|manuales y contadores
     alertas y automaticos (de los mostrados).
   - notificaciones      (GET): contador de no leídos + lista de avisos.
     El maestro además ve los urgentes de Gemini destacados y, desde
     la Fase 34, los revisar de los últimos 7 días (también suman).
     Fase 36: grupos alerta y moderado (7 días, tope 25) con sus
     conteos exactos.
   - contar_alcance      (GET, Fase 34): ?alcance=grupo|nivel|escuela
     (&nivel, &grado) → cuántos alumnos activos recibirían el masivo.
   - enviar_masivo       (POST, Fase 34): {alcance, nivel?, grado?,
     texto} → un mensaje por alumno activo del alcance, en una
     transacción, todos con el mismo lote; devuelve el lote y cuántos.
   - resumen_alumnos     (GET, Fase 34): agregado por alumno (enviados,
     recibidos, revisar, urgente, sin clasificar, último envío y sus
     destinatarios con conteo). Fase 36: columnas moderados
     (auto-eliminados por Gemini) y bloqueado (con su nivel).
   - reclasificar_pendientes (POST, Fase 34): clasifica con Gemini los
     mensajes de alumno sin clasificar (máximo 50 por llamada).
     Fase 36: también modera los `urgente` que encuentre y responde
     cuántos moderó.
   - bloquear            (POST, Fase 36, solo maestro): {tipo:
     alumno|grupo|general, alumno_id?, nivel?, grado?} → crea el
     bloqueo en mensajes_bloqueos y lo audita.
   - desbloquear         (POST, Fase 36, solo maestro): mismo cuerpo
     que bloquear → borra el bloqueo y lo audita (la historia queda).
   - estado_bloqueo      (GET, Fase 36): {bloqueado, tipo, detalle}
     del alumno de la sesión (o del alumno_id que pide el maestro).
   - control             (GET, Fase 36, solo maestro): interruptor
     general, grupos con su pausa, alumnos bloqueados e historial de
     la auditoría (últimos 20) para la pestaña «Control».
   Chat grupal (Fase 37, segunda de la v3.2):
   - chat_listar         (GET, alumno): ?antes_de=id → últimos 100
     mensajes del grupo (cronológico), tiene_mas, quién está en línea
     (solo con el chat abierto), grupo y si el alumno está bloqueado.
     Cada llamada marca presencia (el refresco de 30 s es el latido)
     y actualiza chat_visto_en (para la campana).
   - chat_enviar         (POST): {texto} (alumno: su grupo de la
     sesión; maestro: {nivel, grado}) → guarda el mensaje del chat.
   - chat_clasificar     (POST): {id} → Gemini clasifica el mensaje
     del chat (solo de alumno); si es urgente, modera con la misma
     función de la Fase 36 y responde moderado: true. El maestro
     también puede poner la marca a mano ({clasificacion}).
   - chat_eliminar       (POST, solo maestro): {id} → borrado suave
     del mensaje del chat (queda en Supervisión, se puede restaurar).
   - chat_restaurar      (POST, solo maestro): {id} → deshace el
     borrado suave del mensaje del chat.
   - chat_conversacion   (POST, solo maestro): {id} → el hilo del
     grupo de ese mensaje (últimos 100, incluidos los eliminados,
     con marcas) para leerlo y responder en Supervisión.
   - chat_salir          (POST, alumno): borra su presencia al salir
     de la sección (deja de verse en línea al momento).
   - chat_grupos         (GET, solo maestro, Fase 41): grupos con
     alumnos activos, último mensaje del chat, en línea y pausa.
   - chat_docente        (GET, solo maestro, Fase 41): ?nivel=&grado=
     [&desde_id=id | &antes_de=id] → conversación del grupo en vivo
     (incluidos eliminados con marcas), en línea y pausa.
   ========================================================================== */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/google.php';
/* gemini_lib.php vive en api/ desde la Fase 6 (verificado en vivo 7 dic
   2026). Si algún día faltara, los mensajes se siguen enviando: la
   clasificación devuelve «sin clasificar» en vez de romper el envío. */
if (file_exists(__DIR__ . '/gemini_lib.php')) {
    require_once __DIR__ . '/gemini_lib.php';
}

/* Límite del texto del mensaje (caracteres), decidido en la Fase 29. */
define('MEN_MAX_TEXTO', 2000);

/* Tipos de Google que no se descargan con alt=media: se exportan a su
   formato de Office (mismo mapa que api/archivos-alumno.php, Fase 27). */
$MEN_EXPORTAR = [
    'application/vnd.google-apps.document' => [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document', '.docx'],
    'application/vnd.google-apps.spreadsheet' => [
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.xlsx'],
    'application/vnd.google-apps.presentation' => [
        'application/vnd.openxmlformats-officedocument.presentationml.presentation', '.pptx'],
];

/* ---------------- Esquema (auto-asegurado, patrón Fase 7) ---------------- */
function men_asegurar_esquema_($pdo) {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS mensajes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            de_tipo VARCHAR(10) NOT NULL,
            de_id INT UNSIGNED NOT NULL,
            para_tipo VARCHAR(10) NOT NULL,
            para_id INT UNSIGNED NOT NULL,
            texto TEXT NOT NULL,
            drive_file_id VARCHAR(80) NULL,
            nombre_archivo VARCHAR(200) NULL,
            leido TINYINT(1) NOT NULL DEFAULT 0,
            clasificacion VARCHAR(10) NULL,
            eliminado_por VARCHAR(50) NULL,
            eliminado_en DATETIME NULL,
            /* Fase 34: agrupa los mensajes de un envío masivo del
               maestro (mismo lote = mismo envío) para agruparlos en
               Enviados y auditarlos. Columna aditiva aprobada por
               Josué el 10 dic 2026; NULL en todos los mensajes
               anteriores. */
            lote VARCHAR(32) NULL,
            /* Fase 36: 1 si es la advertencia automática de la
               moderación (el maestro la distingue en Supervisión). */
            advertencia TINYINT(1) NOT NULL DEFAULT 0,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_mensajes_para (para_tipo, para_id, creado_en),
            KEY idx_mensajes_de (de_tipo, de_id, creado_en),
            KEY idx_mensajes_clas (clasificacion)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    /* Por si la tabla ya existía de una versión parcial: se agregan las
       columnas que falten sin tocar los datos. */
    $columnas = [
        'drive_file_id' => 'VARCHAR(80) NULL',
        'nombre_archivo' => 'VARCHAR(200) NULL',
        'leido' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'clasificacion' => 'VARCHAR(10) NULL',
        'eliminado_por' => 'VARCHAR(50) NULL',
        'eliminado_en' => 'DATETIME NULL',
        /* Fase 34: el lote del envío masivo (misma columna que en el
           CREATE de arriba; se agrega solo si no existe). */
        'lote' => 'VARCHAR(32) NULL',
        /* Fase 36: marca la advertencia automática (para que
           Supervisión la distinga de un mensaje normal del maestro):
           columna aditiva con valor por defecto, como `lote`. */
        'advertencia' => 'TINYINT(1) NOT NULL DEFAULT 0',
    ];
    foreach ($columnas as $col => $def) {
        try {
            $hay = $pdo->query(
                "SHOW COLUMNS FROM mensajes LIKE '" . $col . "'"
            )->fetchAll();
            if (!count($hay)) {
                $pdo->exec("ALTER TABLE mensajes ADD COLUMN $col $def");
            }
        } catch (Exception $e) {
            /* Si no se puede agregar, se sigue; la consulta que la use
               fallará con error visible. */
        }
    }
    /* Fase 35b: auditoría de borrados y restauraciones. Tabla aditiva
       (precedente: `mensajes.lote` en la 34): un renglón por borrado o
       restauración, con quién, cuándo y qué mensaje. Sin ella, un
       borrado sin clic como el de las 08:48 del 10 dic 2026 (7
       mensajes) no deja rastro de quién lo hizo ni desde dónde. La
       tabla solo crece; nada se borra de ella. */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS mensajes_audit (
            id INT NOT NULL AUTO_INCREMENT,
            mensaje_id INT NULL,
            accion VARCHAR(20) NOT NULL,
            usuario VARCHAR(50) NULL,
            detalle VARCHAR(255) NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_mensajes_audit_mensaje (mensaje_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    /* Fase 36: la auditoría de una tabla creada en la 35b crece con
       la moderación. `accion` pasa de VARCHAR(10) a VARCHAR(20)
       (cabe `desbloquear`, 12 letras); `mensaje_id` admite NULL
       porque un bloqueo no es un mensaje; se añade `detalle` (qué se
       bloqueó o moderó, legible en «Control»). Todo con guarda: un
       ALTER que falle no rompe la petición (la auditoría nunca debe
       romper la acción que audita). */
    try {
        $pdo->exec('ALTER TABLE mensajes_audit MODIFY accion VARCHAR(20) NOT NULL');
    } catch (Exception $e) {
        /* Ya está en VARCHAR(20) o no se pudo cambiar: se sigue. */
    }
    try {
        $pdo->exec('ALTER TABLE mensajes_audit MODIFY mensaje_id INT NULL');
    } catch (Exception $e) {
        /* Ya admite NULL o no se pudo cambiar: se sigue. */
    }
    try {
        $hay = $pdo->query(
            "SHOW COLUMNS FROM mensajes_audit LIKE 'detalle'"
        )->fetchAll();
        if (!count($hay)) {
            $pdo->exec('ALTER TABLE mensajes_audit ADD COLUMN detalle VARCHAR(255) NULL AFTER usuario');
        }
    } catch (Exception $e) {
        /* Sin la columna `detalle`: se audita sin ella. */
    }
    /* Fase 36: tabla aditiva de bloqueos (precedente: `promociones`
       en la 32, `mensajes_audit` en la 35b): un renglón por bloqueo
       activo. Tres niveles: por alumno (alumno_id), por grupo
       (nivel+grado) y general (toda la escuela). Sin claves foráneas:
       el desbloqueo borra la fila y la historia queda en
       mensajes_audit. UNIQUE KEY por nivel: un alumno, un grupo o la
       escuela solo pueden tener un bloqueo activo a la vez (los NULL
       de MySQL no chocan entre sí, así que varios grupos o alumnos
       pueden convivir). */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS mensajes_bloqueos (
            id INT NOT NULL AUTO_INCREMENT,
            tipo VARCHAR(10) NOT NULL,
            alumno_id INT NULL,
            nivel VARCHAR(50) NULL,
            grado VARCHAR(50) NULL,
            creado_por VARCHAR(50) NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uk_mensajes_bloqueos_alumno (tipo, alumno_id),
            UNIQUE KEY uk_mensajes_bloqueos_grupo (tipo, nivel, grado),
            UNIQUE KEY uk_mensajes_bloqueos_general (tipo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    /* Fase 37: chat grupal. Tabla aditiva (mismo patrón que
       `mensajes_bloqueos`): un renglón por mensaje del chat de un
       grupo. Misma forma que `mensajes` (de_tipo/de_id/texto/
       clasificacion/eliminado_por/eliminado_en) para que la
       moderación de la Fase 36 (`men_moderar_si_grave_`) sirva tal
       cual con el parámetro de tabla; sin para_tipo/para_id (el
       destinatario es todo el grupo: nivel+grado), sin adjuntos,
       sin lote ni advertencia (la advertencia al autor va en
       `mensajes`, 1 a 1). Sin llaves foráneas, como el resto. */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS chat_grupo_mensajes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nivel VARCHAR(30) NOT NULL,
            grado VARCHAR(30) NOT NULL,
            de_tipo VARCHAR(10) NOT NULL,
            de_id INT UNSIGNED NOT NULL,
            texto TEXT NOT NULL,
            clasificacion VARCHAR(10) NULL,
            eliminado_por VARCHAR(50) NULL,
            eliminado_en DATETIME NULL,
            creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_chat_grupo (nivel, grado, creado_en),
            KEY idx_chat_clas (clasificacion)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    /* Fase 37: presencia del chat grupal (decisión 4: «en línea» solo
       mientras se mira el chat). Un renglón por alumno: cuándo miró
       el chat por última vez (ultima_actividad, la actualiza cada
       refresco de 30 s) y cuándo lo vio por última vez (chat_visto_en,
       para la campana: los mensajes del chat desde entonces cuentan
       como nuevos). Al salir de la sección el frente borra la fila
       (chat_salir); si no, caduca a los 90 s y no se muestra. */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS presencia_alumnos (
            alumno_id INT UNSIGNED NOT NULL,
            nivel VARCHAR(30) NOT NULL,
            grado VARCHAR(30) NOT NULL,
            ultima_actividad DATETIME NOT NULL,
            chat_visto_en DATETIME NULL,
            PRIMARY KEY (alumno_id),
            KEY idx_presencia_grupo (nivel, grado, ultima_actividad)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    /* Fase 62: control de vacaciones (tabla aditiva, una fila id=1).
       No borra mensajes: solo impide alumno→compañero y chat alumno
       mientras esté activo; leer y escribir al maestro sigue. */
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS mensajes_vacaciones (
            id INT NOT NULL PRIMARY KEY,
            activo TINYINT(1) NOT NULL DEFAULT 0,
            apagado_manual TINYINT(1) NOT NULL DEFAULT 0,
            desde DATE NULL,
            hasta DATE NULL,
            mensaje VARCHAR(255) NOT NULL DEFAULT '¡Felices vacaciones! Nos vemos el 8 de enero',
            actualizado_por VARCHAR(50) NULL,
            actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    try {
        $pdo->exec("INSERT IGNORE INTO mensajes_vacaciones (id, activo, apagado_manual, desde, hasta, mensaje) VALUES (1, 0, 0, '2026-12-21', '2027-01-07', '¡Felices vacaciones! Nos vemos el 8 de enero')");
    } catch (Exception $e) { /* La fila se crea al guardar desde Control. */ }
}

/* Fase 62: estado efectivo de vacaciones. Activo manual manda;
   apagado manual permite terminar antes; si no, mandan las fechas
   (día completo America/Mexico_City) y se reactiva solo al día
   siguiente de `hasta`. */
function men_vacaciones_estado_($pdo) {
    $def = ['activa'=>false,'activo_manual'=>false,'apagado_manual'=>false,
        'desde'=>'2026-12-21','hasta'=>'2027-01-07',
        'mensaje'=>'¡Felices vacaciones! Nos vemos el 8 de enero',
        'actualizado_por'=>null,'actualizado_en'=>null];
    try {
        $fila = $pdo->query('SELECT * FROM mensajes_vacaciones WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) { return $def; }
    if (!$fila) return $def;
    $hoy = (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))->format('Y-m-d');
    $desde = $fila['desde'] ?: null; $hasta = $fila['hasta'] ?: null;
    $enFechas = $desde && $hasta && $hoy >= $desde && $hasta >= $hoy;
    return ['activa'=>(bool)$fila['activo'] || ($enFechas && !(bool)$fila['apagado_manual']),
        'activo_manual'=>(bool)$fila['activo'],'apagado_manual'=>(bool)$fila['apagado_manual'],
        'desde'=>$desde,'hasta'=>$hasta,'mensaje'=>(string)$fila['mensaje'],
        'actualizado_por'=>$fila['actualizado_por'],'actualizado_en'=>$fila['actualizado_en']];
}
function men_vacaciones_bloquear_($pdo) {
    $v = men_vacaciones_estado_($pdo);
    if ($v['activa']) responder_error($v['mensaje'] . ' En vacaciones no puedes enviar mensajes a compañeros; sí puedes leer y escribir a tu maestro.', 403);
    return $v;
}

/* Fase 35b: registra un borrado o una restauración en mensajes_audit.
   Mejor esfuerzo: si la auditoría falla, el borrado/restauración
   sigue su curso (la auditoría nunca debe romper la acción). Fase 36:
   `$detalle` dice qué se bloqueó o moderó (legible en «Control») y
   `$mensajeId` admite NULL (un bloqueo no es un mensaje). */
function men_auditar_mensaje_($pdo, $mensajeId, $accion, $usuario, $detalle = null) {
    try {
        $st = $pdo->prepare(
            'INSERT INTO mensajes_audit (mensaje_id, accion, usuario, detalle) VALUES (:m, :a, :u, :d)'
        );
        $st->execute([
            ':m' => $mensajeId === null ? null : (int)$mensajeId,
            ':a' => $accion, ':u' => (string)$usuario,
            ':d' => $detalle === null ? null : (string)$detalle,
        ]);
    } catch (Exception $e) {
        /* Sin la columna `detalle` (o sin la tabla): se intenta sin
           ella; la acción ya se hizo y la auditoría nunca la rompe. */
        try {
            $st = $pdo->prepare(
                'INSERT INTO mensajes_audit (mensaje_id, accion, usuario) VALUES (:m, :a, :u)'
            );
            $st->execute([
                ':m' => $mensajeId === null ? null : (int)$mensajeId,
                ':a' => $accion, ':u' => (string)$usuario,
            ]);
        } catch (Exception $e2) {
            /* Sin auditoría si la tabla no existe; la acción ya se hizo. */
        }
    }
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}
men_asegurar_esquema_($pdo);

/* Lee el cuerpo JSON (solo para POST). */
function men_leer_json() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/* Largo en caracteres; el servidor no tiene mbstring (Fase 26), así que
   se usa strlen como respaldo (igual que arc_largo_ en
   api/archivos-alumno.php). */
function men_largo_($s) {
    return function_exists('mb_strlen') ? mb_strlen((string)$s, 'UTF-8') : strlen((string)$s);
}

/* Primeros $n caracteres para el aviso de la campana; mismo respaldo
   sin mbstring que men_largo_. */
function men_corto_($s, $n) {
    if (function_exists('mb_substr')) return mb_substr((string)$s, 0, $n, 'UTF-8');
    return substr((string)$s, 0, $n);
}

/* ---------------- Sesión: alumno o maestro ---------------- */
/* El parámetro `panel` (alumno|maestro) elige qué sesión se usa cuando
   las dos existen en el mismo navegador (el maestro puede estar
   probando el panel del alumno sin cerrar su sesión). No es identidad:
   solo elige entre las dos sesiones reales; si la pedida no existe,
   se responde 401. Sin `panel`, manda el maestro si lo hay. */
function men_sesion_($panel) {
    /* Fase 49: identidad efectiva del alumno — la vista previa del
       maestro (solo lectura, marca en su sesión) manda sobre una
       sesión real de alumno del mismo navegador; sin vista previa
       es la sesión real (refresco de grupo Fase 32 y liberación
       del bloqueo Fase 47c dentro del helper de auth.php). */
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
    responder_error('Inicia sesión para ver tus mensajes.', 401);
}

/* Sesión de maestro (cualquier maestro, no solo master). */
function men_exigir_maestro_($panel) {
    $s = men_sesion_($panel);
    if ($s['quien'] !== 'maestro') {
        responder_error('Solo el maestro puede hacer esto.', 403);
    }
    return $s;
}

/* Fase 49: en vista previa ninguna escritura del alumno se
   ejecuta. El maestro actuando como maestro (panel maestro) no se
   ve afectado: solo se bloquea la identidad alumno previsualizada. */
function men_bloquear_vista_previa_($s, $que) {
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
function men_maestro_id_($pdo, $usuario) {
    $stmt = $pdo->prepare(
        'SELECT id FROM usuarios WHERE usuario = :u LIMIT 1'
    );
    $stmt->execute([':u' => $usuario]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ? (int)$fila['id'] : 0;
}

/* ¿El alumno del roster existe y está activo? Devuelve su fila o null. */
function men_alumno_($pdo, $alumno_id) {
    $stmt = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE id = :id AND activo = 1 LIMIT 1'
    );
    $stmt->execute([':id' => $alumno_id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ?: null;
}

/* Nombre para mostrar de un alumno del roster: «Apellidos Nombre». */
function men_nombre_alumno_($fila) {
    return trim((string)$fila['apellidos'] . ' ' . (string)$fila['nombre']);
}

/* Fase 34: alumnos activos de un alcance de envío masivo. El alcance
   'grupo' es un nivel+grado, 'nivel' todo un nivel, 'escuela' toda la
   escuela. Solo activos (los de baja no reciben nada). Devuelve los
   ids ordenados por apellidos, como el roster. */
function men_resolver_alcance_($pdo, $alcance, $nivel, $grado) {
    if ($alcance === 'escuela') {
        $st = $pdo->query(
            'SELECT id FROM alumnos WHERE activo = 1 ORDER BY apellidos, nombre'
        );
        return array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'id'));
    }
    if ($alcance === 'nivel') {
        $st = $pdo->prepare(
            'SELECT id FROM alumnos WHERE activo = 1 AND nivel = :n ORDER BY apellidos, nombre'
        );
        $st->execute([':n' => $nivel]);
        return array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'id'));
    }
    if ($alcance === 'grupo') {
        $st = $pdo->prepare(
            'SELECT id FROM alumnos WHERE activo = 1 AND nivel = :n AND grado = :g
             ORDER BY apellidos, nombre'
        );
        $st->execute([':n' => $nivel, ':g' => $grado]);
        return array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'id'));
    }
    return [];
}

/* Nombre de un maestro por su id en `usuarios`. */
function men_nombre_maestro_($pdo, $maestro_id) {
    $stmt = $pdo->prepare(
        'SELECT nombre FROM usuarios WHERE id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $maestro_id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    return $fila ? (string)$fila['nombre'] : 'Maestro';
}

/* Nombre y grupo de un participante (alumno o maestro) para la
   cabecera de una conversación (Fase 34). */
function men_participante_($pdo, $tipo, $id) {
    if ($tipo === 'alumno') {
        $a = men_alumno_($pdo, $id);
        if ($a) {
            return ['tipo' => 'alumno', 'id' => $id, 'nombre' => men_nombre_alumno_($a),
                'grupo' => (string)$a['nivel'] . ' ' . (string)$a['grado']];
        }
        return ['tipo' => 'alumno', 'id' => $id, 'nombre' => 'Alumno', 'grupo' => ''];
    }
    return ['tipo' => 'maestro', 'id' => $id, 'nombre' => men_nombre_maestro_($pdo, $id), 'grupo' => 'Maestro'];
}

/* Destinatarios de un envío masivo (Fase 34): cuántos lo recibieron y
   sus nombres (máximo 100), para que el maestro los vea al abrir el
   mensaje agrupado en Enviados. */
function men_lote_destinatarios_($pdo, $lote) {
    $st = $pdo->prepare('SELECT COUNT(*) AS n FROM mensajes WHERE lote = :l');
    $st->execute([':l' => $lote]);
    $total = (int)$st->fetch(PDO::FETCH_ASSOC)['n'];
    $st = $pdo->prepare('SELECT para_id FROM mensajes WHERE lote = :l ORDER BY id ASC LIMIT 100');
    $st->execute([':l' => $lote]);
    $nombres = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $al = men_alumno_($pdo, (int)$r['para_id']);
        if ($al) $nombres[] = men_nombre_alumno_($al);
    }
    return ['lote' => $lote, 'total' => $total, 'destinatarios' => $nombres];
}

/* Foto del remitente para mostrarla en la lista (api/foto-perfil.php,
   Fase 28). Devuelve la URL del proxy o null (avatar de iniciales).
   Un alumno solo ve fotos de compañeros de su grupo; la foto de un
   maestro solo la ve el maestro, nunca un alumno. */
function men_foto_de_($pdo, $tipo, $id, $esMaestro) {
    if ($tipo === 'alumno') {
        $stmt = $pdo->prepare(
            'SELECT id, foto FROM cuentas_alumno WHERE alumno_id = :a LIMIT 1'
        );
        $stmt->execute([':a' => $id]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fila && !empty($fila['foto'])) {
            return 'api/foto-perfil.php?tipo=alumno&id=' . (int)$fila['id'];
        }
        return null;
    }
    if ($tipo === 'maestro' && $esMaestro) {
        $stmt = $pdo->prepare(
            'SELECT foto FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fila && !empty($fila['foto'])) {
            return 'api/foto-perfil.php?tipo=maestro&id=' . (int)$id;
        }
    }
    return null;
}

/* Un mensaje de la tabla, listo para el frente. */
function men_a_json_($pdo, $fila, $esMaestro) {
    if ($fila['de_tipo'] === 'alumno') {
        $de = men_alumno_($pdo, (int)$fila['de_id']);
        $deNombre = $de ? men_nombre_alumno_($de) : 'Alumno';
        $deGrupo = $de ? ((string)$de['nivel'] . ' ' . (string)$de['grado']) : '';
    } else {
        $deNombre = men_nombre_maestro_($pdo, (int)$fila['de_id']);
        $deGrupo = 'Maestro';
    }
    if ($fila['para_tipo'] === 'alumno') {
        $para = men_alumno_($pdo, (int)$fila['para_id']);
        $paraNombre = $para ? men_nombre_alumno_($para) : 'Alumno';
        $paraGrupo = $para ? ((string)$para['nivel'] . ' ' . (string)$para['grado']) : '';
    } else {
        $paraNombre = men_nombre_maestro_($pdo, (int)$fila['para_id']);
        $paraGrupo = 'Maestro';
    }
    return [
        'id' => (int)$fila['id'],
        'de_tipo' => (string)$fila['de_tipo'],
        'de_id' => (int)$fila['de_id'],
        'de_nombre' => $deNombre,
        'de_grupo' => $deGrupo,
        'de_foto' => men_foto_de_($pdo, (string)$fila['de_tipo'], (int)$fila['de_id'], $esMaestro),
        'para_tipo' => (string)$fila['para_tipo'],
        'para_id' => (int)$fila['para_id'],
        'para_nombre' => $paraNombre,
        'para_grupo' => $paraGrupo,
        'texto' => (string)$fila['texto'],
        'tiene_adjunto' => !empty($fila['drive_file_id']),
        'nombre_archivo' => $fila['nombre_archivo'] !== null ? (string)$fila['nombre_archivo'] : null,
        'leido' => (int)$fila['leido'] === 1,
        'clasificacion' => $fila['clasificacion'] !== null ? (string)$fila['clasificacion'] : null,
        'eliminado' => !empty($fila['eliminado_por']),
        'eliminado_por' => $fila['eliminado_por'] !== null ? (string)$fila['eliminado_por'] : null,
        'eliminado_en' => $fila['eliminado_en'] !== null ? (string)$fila['eliminado_en'] : null,
        /* Fase 34: lote del envío masivo (null en mensajes sueltos). */
        'lote' => !empty($fila['lote']) ? (string)$fila['lote'] : null,
        /* Fase 36: 1 si es la advertencia automática de la moderación. */
        'advertencia' => !empty($fila['advertencia']),
        'creado_en' => (string)$fila['creado_en'],
    ];
}

/* Clasifica el texto con Gemini (gemini-2.5-flash, gemini_lib.php de la
   Fase 6: reintentos con backoff, presupuesto de 50 s). Devuelve
   'normal', 'revisar', 'urgente', 'alerta' o null si Gemini no está
   configurado, falla o responde algo que no se entiende. Nunca lanza
   excepciones: un fallo de clasificación no debe romper el envío.
   Solo se clasifica el texto; el nombre del archivo puede ir como
   contexto, nunca el contenido del archivo. Fase 36: guarda en
   $GLOBALS['MEN_CLASIFICAR_SEGUNDOS'] cuánto tardó la llamada, para
   que la advertencia sepa si queda tiempo dentro del presupuesto
   (guarda de 35 s, diseño §3.3). */
function men_clasificar_texto_($texto, $nombreArchivo) {
    if (!function_exists('gem_llamar_') || !function_exists('gem_configurada_')) return null;
    if (!gem_configurada_()) return null;
    /* Fase 36 (moderación en tiempo real, estándar ESTRICTO decidido
       con Josué 10 dic 2026): `urgente` es CUALQUIER insulto, burla,
       apodo ofensivo, mala palabra, obscenidad, grosería, agresión,
       amenaza o acoso — literal o en broma, directo o velado, aunque
       no se diga en serio (el «te odio» en broma también es urgente).
       `revisar` es SOLO lo ambiguo sin ofensa clara (doble sentido,
       sarcasmo sin insulto). `alerta` es SOLO una señal de autolesión
       («ya no quiero vivir», «me quiero hacer daño»): no es un
       insulto ni una agresión, es un aviso para el maestro. Todo lo
       demás es `normal`. El orden del prompt manda: primero se
       descarta autolesión, luego ofensa, luego ambigüedad. */
    $prompt = 'Eres un clasificador de mensajes escolares en un ambiente '
        . 'escolar ESTRICTO: cualquier falta de respeto cuenta, aunque '
        . 'sea en broma o sin intención. Clasifica el siguiente mensaje '
        . 'de un alumno en UNA sola palabra: normal, revisar, urgente o '
        . 'alerta. Usa alerta SOLO si el mensaje es una señal de '
        . 'autolesión o de querer hacerse daño ("ya no quiero vivir", '
        . '"me quiero hacer daño", "mejor desaparezco"). Si no es '
        . 'autolesión, usa urgente si el mensaje trae CUALQUIER insulto, '
        . 'burla, apodo ofensivo, mala palabra, obscenidad, grosería, '
        . 'agresión, amenaza o acoso, literal o en broma, directo o '
        . 'velado, aunque no se diga en serio (un "te odio" en broma '
        . 'también es urgente). Usa revisar SOLO si es ambiguo, con '
        . 'doble sentido o sarcasmo, pero SIN ninguna ofensa clara. '
        . 'Todo lo demás es normal. Devuelve SOLO la palabra, sin '
        . 'explicación. Mensaje: "' . $texto . '"';
    if ($nombreArchivo !== null && $nombreArchivo !== '') {
        $prompt .= ' (El mensaje trae un archivo adjunto llamado "'
            . $nombreArchivo . '": clasifica solo el texto, el nombre del '
            . 'archivo es solo contexto.)';
    }
    $inicio = microtime(true);
    try {
        $respuesta = gem_llamar_($prompt);
    } catch (Exception $e) {
        $GLOBALS['MEN_CLASIFICAR_SEGUNDOS'] = microtime(true) - $inicio;
        return null;
    }
    $GLOBALS['MEN_CLASIFICAR_SEGUNDOS'] = microtime(true) - $inicio;
    if (preg_match('/\b(normal|revisar|urgente|alerta)\b/i', (string)$respuesta, $m)) {
        return strtolower($m[1]);
    }
    return null;
}

/* Fase 36: plantilla fija de la advertencia automática (diseño §3.4,
   texto aprobado por Josué 10 dic 2026). Es la que recibe el autor
   cuando Gemini no puede escribir la suya (falla, no queda tiempo o
   la respuesta no sirve). Nunca cita el mensaje eliminado. */
define('MEN_ADVERTENCIA_FIJA',
    'Tu mensaje fue eliminado porque no respeta las reglas de convivencia de la escuela. '
    . 'Los mensajes se supervisan automáticamente mediante inteligencia artificial. '
    . 'Si se repite, tu maestro podrá bloquearte el envío de mensajes. — Supervisión automática');

/* Fase 36: escribe la advertencia con Gemini (segunda llamada, UN
   solo intento, tope ~10 s, sin reintentos: gem_llamar_() reintenta
   hasta 3 veces con su propio presupuesto de 50 s, así que aquí se
   hace la llamada directa con cURL). Si la clasificación ya consumió
   más de 35 s del presupuesto de 50 s, ni se intenta: se usa la
   plantilla fija (guarda del diseño §3.3). La respuesta se limpia:
   si está vacía, cita el mensaje eliminado, no menciona la
   supervisión por inteligencia artificial o es demasiado larga, se
   usa la plantilla fija. Nunca lanza excepciones. */
function men_advertencia_texto_($textoOriginal) {
    if ((float)($GLOBALS['MEN_CLASIFICAR_SEGUNDOS'] ?? 0) > 35) {
        return MEN_ADVERTENCIA_FIJA;
    }
    if (!function_exists('gem_configurada_') || !gem_configurada_()
        || !defined('GEMINI_MODELO_URL') || !defined('GEMINI_API_KEY')) {
        return MEN_ADVERTENCIA_FIJA;
    }
    $prompt = 'Escribe una advertencia firme y breve (dos frases cortas, '
        . 'en español) para un alumno de escuela cuyo mensaje fue '
        . 'eliminado por no respetar las reglas de convivencia. Debe '
        . 'decir que los mensajes se supervisan automáticamente mediante '
        . 'inteligencia artificial y que, si se repite, su maestro podrá '
        . 'bloquearle el envío de mensajes. NO cites ni repitas el '
        . 'mensaje eliminado ni digas qué decía. Termina con '
        . '"— Supervisión automática". Devuelve SOLO la advertencia.';
    $texto = null;
    try {
        if (!function_exists('curl_init')) return MEN_ADVERTENCIA_FIJA;
        $ch = curl_init(GEMINI_MODELO_URL . '?key=' . rawurlencode((string)GEMINI_API_KEY));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        $cuerpo = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($cuerpo !== false && $http >= 200 && $http < 300) {
            $datos = json_decode($cuerpo, true);
            if (is_array($datos) && isset($datos['candidates'][0]['content']['parts'][0]['text'])) {
                $texto = trim((string)$datos['candidates'][0]['content']['parts'][0]['text']);
            }
        }
    } catch (Exception $e) {
        return MEN_ADVERTENCIA_FIJA;
    }
    if ($texto === null || $texto === '') return MEN_ADVERTENCIA_FIJA;
    if (men_largo_($texto) > 500) return MEN_ADVERTENCIA_FIJA;
    /* La advertencia debe decir que la supervisión es por IA
       (decisión de Josué 10 dic 2026) y nunca puede citar el
       mensaje eliminado. */
    if (stripos($texto, 'inteligencia artificial') === false) return MEN_ADVERTENCIA_FIJA;
    $norm = function ($s) {
        /* Sin mbstring en el servidor (como men_largo_): respaldo con
           strtolower, que basta para comparar el texto citado. */
        $t = (string)$s;
        $t = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
        return trim(preg_replace('/\s+/', ' ', $t));
    };
    $orig = $norm($textoOriginal);
    $gen = $norm($texto);
    if ($orig !== '' && (strpos($gen, $orig) !== false
        || strpos($gen, men_corto_($orig, 40)) !== false)) {
        return MEN_ADVERTENCIA_FIJA;
    }
    return $texto;
}

/* Fase 36: moderación automática compartida por `clasificar` y por
   `reclasificar_pendientes` (y en la Fase 37 por el chat grupal: la
   misma función con la fila del chat). Si la etiqueta es `urgente`,
   en UNA transacción: guarda la etiqueta, marca borrado suave por
   `sistema`, audita (`moderar`), inserta la advertencia privada al
   autor (remitente `master`, marcada `advertencia=1`) y audita
   (`advertir`). Si el script muere antes del commit, MySQL deshace
   todo y el mensaje queda sin clasificar, para que
   `reclasificar_pendientes` lo recoja después (fail-open, diseño §8).
   Idempotente: si el mensaje ya está eliminado o ya clasificado, no
   hace nada y devuelve false. La marca manual del maestro nunca pasa
   por aquí. Devuelve true solo si moderó.
   Fase 37: `$tabla` elige la tabla (`mensajes` o
   `chat_grupo_mensajes`, lista blanca: el nombre nunca viene del
   cliente). La advertencia SIEMPRE va en `mensajes` (1 a 1, privada
   al autor); la auditoría de un mensaje del chat lleva mensaje_id
   NULL y el grupo + el id del chat en el detalle (los ids del chat
   y de `mensajes` son series distintas y no se deben mezclar). */
function men_moderar_si_grave_($pdo, $fila, $clasificacion, $tabla = 'mensajes') {
    if (($fila['de_tipo'] ?? '') !== 'alumno') return false;
    if ($clasificacion !== 'urgente') return false;
    $id = (int)($fila['id'] ?? 0);
    if ($id <= 0) return false;
    if (!in_array($tabla, ['mensajes', 'chat_grupo_mensajes'], true)) $tabla = 'mensajes';
    $esChat = $tabla === 'chat_grupo_mensajes';
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM ' . $tabla . ' WHERE id = :id FOR UPDATE');
        $st->execute([':id' => $id]);
        $actual = $st->fetch(PDO::FETCH_ASSOC);
        if (!$actual || !empty($actual['eliminado_por'])) {
            $pdo->rollBack();
            return false;
        }
        $upd = $pdo->prepare(
            'UPDATE ' . $tabla . ' SET clasificacion = :c WHERE id = :id AND clasificacion IS NULL'
        );
        $upd->execute([':c' => 'urgente', ':id' => $id]);
        if ($upd->rowCount() === 0) {
            $pdo->rollBack();
            return false;
        }
        $del = $pdo->prepare(
            'UPDATE ' . $tabla . ' SET eliminado_por = :u, eliminado_en = NOW() WHERE id = :id AND eliminado_por IS NULL'
        );
        $del->execute([':u' => 'sistema', ':id' => $id]);
        if ($del->rowCount() === 0) {
            $pdo->rollBack();
            return false;
        }
        if ($esChat) {
            $grupoChat = (string)($actual['nivel'] ?? '') . ' ' . (string)($actual['grado'] ?? '');
            men_auditar_mensaje_($pdo, null, 'moderar', 'sistema',
                'Chat grupal ' . trim($grupoChat) . ' · mensaje #' . $id
                . ' eliminado automáticamente por Gemini (urgente)');
        } else {
            men_auditar_mensaje_($pdo, $id, 'moderar', 'sistema',
                'Eliminado automáticamente por Gemini (urgente)');
        }
        /* La advertencia va SOLO al autor, en privado, con remitente
           `master`. Si el autor se dio de baja entre el envío y la
           clasificación, se inserta igual (INSERT directo, sin
           comprobar activo, diseño §8): el reporte queda. */
        $maestroId = men_maestro_id_($pdo, 'master');
        if ($maestroId > 0) {
            $aviso = men_advertencia_texto_((string)$actual['texto']);
            $ins = $pdo->prepare(
                'INSERT INTO mensajes
                 (de_tipo, de_id, para_tipo, para_id, texto, drive_file_id, nombre_archivo, leido, clasificacion, advertencia)
                 VALUES (:dt, :did, :pt, :pid, :tx, NULL, NULL, 0, NULL, 1)'
            );
            $ins->execute([
                ':dt' => 'maestro', ':did' => $maestroId,
                ':pt' => 'alumno', ':pid' => (int)$actual['de_id'],
                ':tx' => $aviso,
            ]);
            $avisoId = (int)$pdo->lastInsertId();
            men_auditar_mensaje_($pdo, $avisoId, 'advertir', 'sistema',
                'Advertencia automática al autor del mensaje #' . $id
                . ($esChat ? ' (chat grupal)' : ''));
        }
        $pdo->commit();
        return true;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

/* Fase 36: ¿puede este alumno enviar mensajes? Comprueba los tres
   niveles de bloqueo (precedencia: cualquiera aplica). Devuelve false
   o ['tipo' => alumno|grupo|general, 'detalle' => texto legible].
   El nivel más específico manda en el detalle que ve el maestro. */
function men_esta_bloqueado_($pdo, $alumnoId) {
    $alumnoId = (int)$alumnoId;
    if ($alumnoId <= 0) return false;
    $st = $pdo->prepare(
        "SELECT id FROM mensajes_bloqueos WHERE tipo = 'alumno' AND alumno_id = :a LIMIT 1"
    );
    $st->execute([':a' => $alumnoId]);
    if ($st->fetch(PDO::FETCH_ASSOC)) {
        return ['tipo' => 'alumno', 'detalle' => 'Este alumno'];
    }
    $al = men_alumno_($pdo, $alumnoId);
    if ($al) {
        $st = $pdo->prepare(
            "SELECT id FROM mensajes_bloqueos WHERE tipo = 'grupo' AND nivel = :n AND grado = :g LIMIT 1"
        );
        $st->execute([':n' => (string)$al['nivel'], ':g' => (string)$al['grado']]);
        if ($st->fetch(PDO::FETCH_ASSOC)) {
            return ['tipo' => 'grupo', 'detalle' => 'Grupo ' . (string)$al['nivel'] . ' ' . (string)$al['grado']];
        }
    }
    $st = $pdo->prepare("SELECT id FROM mensajes_bloqueos WHERE tipo = 'general' LIMIT 1");
    $st->execute();
    if ($st->fetch(PDO::FETCH_ASSOC)) {
        return ['tipo' => 'general', 'detalle' => 'Toda la escuela'];
    }
    return false;
}

/* Fase 36: texto legible del alcance de un bloqueo, para la auditoría
   y para «Control». El alumno se busca sin filtro de activo: un
   bloqueo puede quitarse después de dar de baja al alumno. */
function men_bloqueo_detalle_($pdo, $tipo, $alumnoId, $nivel, $grado) {
    if ($tipo === 'general') return 'Toda la escuela';
    if ($tipo === 'grupo') return 'Grupo ' . (string)$nivel . ' ' . (string)$grado;
    $st = $pdo->prepare(
        'SELECT nombre, apellidos, nivel, grado FROM alumnos WHERE id = :id LIMIT 1'
    );
    $st->execute([':id' => (int)$alumnoId]);
    $al = $st->fetch(PDO::FETCH_ASSOC);
    if ($al) {
        return 'Alumno ' . men_nombre_alumno_($al)
            . ' (' . (string)$al['nivel'] . ' ' . (string)$al['grado'] . ')';
    }
    return 'Alumno #' . (int)$alumnoId;
}

/* Fase 36: valida el cuerpo de bloquear/desbloquear y devuelve
   [tipo, alumno_id, nivel, grado, detalle]. Responde 400 si falta
   algo o el alcance no existe (sin alumnos activos). */
function men_bloqueo_validar_($pdo, $datos) {
    $tipo = trim((string)($datos['tipo'] ?? ''));
    $alumnoId = (int)($datos['alumno_id'] ?? 0);
    $nivel = trim((string)($datos['nivel'] ?? ''));
    $grado = trim((string)($datos['grado'] ?? ''));
    if (!in_array($tipo, ['alumno', 'grupo', 'general'], true)) {
        responder_error('Elige qué bloquear: un alumno, un grupo o toda la escuela.', 400);
    }
    if ($tipo === 'alumno') {
        if ($alumnoId <= 0) responder_error('Elige al alumno que quieres bloquear.', 400);
        $st = $pdo->prepare('SELECT id FROM alumnos WHERE id = :id LIMIT 1');
        $st->execute([':id' => $alumnoId]);
        if (!$st->fetch(PDO::FETCH_ASSOC)) responder_error('Ese alumno no existe.', 400);
        $nivel = '';
        $grado = '';
    }
    if ($tipo === 'grupo') {
        if ($nivel === '' || $grado === '') {
            responder_error('Elige el nivel y el grado del grupo que quieres pausar.', 400);
        }
        $st = $pdo->prepare(
            'SELECT COUNT(*) FROM alumnos WHERE activo = 1 AND nivel = :n AND grado = :g'
        );
        $st->execute([':n' => $nivel, ':g' => $grado]);
        if ((int)$st->fetchColumn() <= 0) {
            responder_error('No hay alumnos activos en ese grupo.', 400);
        }
        $alumnoId = 0;
    }
    if ($tipo === 'general') {
        $alumnoId = 0;
        $nivel = '';
        $grado = '';
    }
    return [$tipo, $alumnoId, $nivel, $grado, men_bloqueo_detalle_($pdo, $tipo, $alumnoId, $nivel, $grado)];
}

$accion = $_GET['accion'] ?? '';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$panelGet = isset($_GET['panel']) && in_array($_GET['panel'], ['alumno', 'maestro'], true)
    ? $_GET['panel'] : null;

/* ==================== destinatarios (GET, sesión de alumno) ==================== */
/* Para el «Para» de Nuevo mensaje: compañeros del mismo nivel+grado
   (activos, sin uno mismo) y profesores activos. El maestro no usa
   esta acción: su redactar usa el roster de api/cuentas-alumno.php. */
if ($accion === 'destinatarios' && $metodo === 'GET') {
    $s = men_sesion_($panelGet);
    if ($s['quien'] !== 'alumno') {
        responder_error('Esta lista es para el panel del alumno.', 400);
    }
    $stmt = $pdo->prepare(
        'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
         WHERE nivel = :n AND grado = :g AND activo = 1 AND id <> :yo
         ORDER BY apellidos, nombre'
    );
    $stmt->execute([
        ':n' => $s['nivel'], ':g' => $s['grado'], ':yo' => $s['alumno_id'],
    ]);
    $companeros = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $companeros[] = [
            'id' => (int)$fila['id'],
            'nombre' => men_nombre_alumno_($fila),
            'grupo' => (string)$fila['nivel'] . ' ' . (string)$fila['grado'],
            'foto' => men_foto_de_($pdo, 'alumno', (int)$fila['id'], false),
        ];
    }
    $maestros = [];
    foreach ($pdo->query(
        "SELECT id, nombre FROM usuarios WHERE activo = 1 ORDER BY nombre"
    )->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $maestros[] = ['id' => (int)$fila['id'], 'nombre' => (string)$fila['nombre']];
    }
    responder_json(['companeros' => $companeros, 'maestros' => $maestros]);
}

/* ==================== Chat grupal (Fase 37) ==================== */
/* Un mensaje del chat, listo para el frente (misma forma que
   men_a_json_, sin destinatario: el grupo es nivel+grado). `tipo`
   distingue el mensaje grupal en Supervisión; `grupo` es el nombre
   legible del grupo; `para_nombre` es «Chat grupal · Nivel Grado»
   (la columna «Grupal» de Supervisión). Los alumnos nunca ven marcas
   de Gemini: el frente del alumno no las pinta (solo el maestro las
   recibe en Supervisión). */
function men_chat_a_json_($pdo, $fila, $esMaestro, $yoTipo = null, $yoId = 0) {
    if ($fila['de_tipo'] === 'alumno') {
        $de = men_alumno_($pdo, (int)$fila['de_id']);
        $deNombre = $de ? men_nombre_alumno_($de) : 'Alumno';
        $deGrupo = $de ? ((string)$de['nivel'] . ' ' . (string)$de['grado']) : '';
    } else {
        $deNombre = men_nombre_maestro_($pdo, (int)$fila['de_id']);
        $deGrupo = 'Maestro';
    }
    $grupo = (string)$fila['nivel'] . ' ' . (string)$fila['grado'];
    return [
        'id' => (int)$fila['id'],
        'tipo' => 'grupal',
        'grupo' => $grupo,
        'de_tipo' => (string)$fila['de_tipo'],
        'de_id' => (int)$fila['de_id'],
        'de_nombre' => $deNombre,
        'de_grupo' => $deGrupo,
        'de_foto' => men_foto_de_($pdo, (string)$fila['de_tipo'], (int)$fila['de_id'], $esMaestro),
        'para_tipo' => 'grupo',
        'para_id' => 0,
        'para_nombre' => 'Chat grupal · ' . $grupo,
        'para_grupo' => $grupo,
        'texto' => (string)$fila['texto'],
        'tiene_adjunto' => false,
        'nombre_archivo' => null,
        'leido' => true,
        'clasificacion' => $fila['clasificacion'] !== null ? (string)$fila['clasificacion'] : null,
        'eliminado' => !empty($fila['eliminado_por']),
        'eliminado_por' => $fila['eliminado_por'] !== null ? (string)$fila['eliminado_por'] : null,
        'eliminado_en' => $fila['eliminado_en'] !== null ? (string)$fila['eliminado_en'] : null,
        'lote' => null,
        'advertencia' => false,
        'creado_en' => (string)$fila['creado_en'],
        'mio' => $yoTipo !== null && (string)$fila['de_tipo'] === $yoTipo && (int)$fila['de_id'] === (int)$yoId,
    ];
}

/* Marca presencia del alumno en el chat (decisión 4: solo mientras
   lo mira) y su última vista (chat_visto_en, para la campana).
   INSERT ... ON DUPLICATE KEY UPDATE, como dice el diseño. */
function men_chat_presencia_($pdo, $alumnoId, $nivel, $grado) {
    try {
        $st = $pdo->prepare(
            'INSERT INTO presencia_alumnos (alumno_id, nivel, grado, ultima_actividad, chat_visto_en)
             VALUES (:a, :n, :g, NOW(), NOW())
             ON DUPLICATE KEY UPDATE ultima_actividad = NOW(), chat_visto_en = NOW(),
             nivel = VALUES(nivel), grado = VALUES(grado)'
        );
        $st->execute([':a' => (int)$alumnoId, ':n' => (string)$nivel, ':g' => (string)$grado]);
    } catch (Exception $e) {
        /* Sin presencia si la tabla no existe: el chat sigue. */
    }
}

/* Quién está en línea en el grupo: presencia de los últimos 90 s
   (el refresco es cada 30 s, así que 90 s cubren dos refrescos
   perdidos; al cerrar el chat, `chat_salir` borra la fila y el
   alumno desaparece al momento). Solo del mismo grupo. */
function men_chat_en_linea_($pdo, $nivel, $grado, $yoId = 0) {
    $lista = [];
    try {
        $st = $pdo->prepare(
            'SELECT alumno_id FROM presencia_alumnos
             WHERE nivel = :n AND grado = :g
             AND ultima_actividad >= DATE_SUB(NOW(), INTERVAL 90 SECOND)
             ORDER BY alumno_id'
        );
        $st->execute([':n' => (string)$nivel, ':g' => (string)$grado]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $al = men_alumno_($pdo, (int)$r['alumno_id']);
            if (!$al) continue;
            $lista[] = [
                'id' => (int)$al['id'],
                'nombre' => men_nombre_alumno_($al),
                'foto' => men_foto_de_($pdo, 'alumno', (int)$al['id'], false),
                'es_yo' => (int)$al['id'] === (int)$yoId,
            ];
        }
    } catch (Exception $e) {
        /* Sin lista si la tabla no existe: el chat sigue. */
    }
    return $lista;
}

/* ==================== listar (GET) ==================== */
/* Entrada: mensajes para mí. Enviados: mensajes de mí. El borrado suave
   esconde el mensaje para los alumnos (también para el remitente); el
   maestro lo sigue viendo en Supervisión.
   Fase 35b: en sus Enviados el maestro sigue viendo SUS propios
   mensajes borrados, con la marca «Eliminado» (antes desaparecían de
   la lista y solo se veían en Supervisión). Para los alumnos no
   cambia nada: sus mensajes borrados siguen escondidos. */
if ($accion === 'listar' && $metodo === 'GET') {
    $s = men_sesion_($panelGet);
    $carpeta = $_GET['carpeta'] ?? 'entrada';
    if (!in_array($carpeta, ['entrada', 'enviados'], true)) $carpeta = 'entrada';
    $esMaestro = $s['quien'] === 'maestro';
    if ($esMaestro) {
        $yoTipo = 'maestro';
        $yoId = men_maestro_id_($pdo, $s['usuario']);
    } else {
        $yoTipo = 'alumno';
        $yoId = $s['alumno_id'];
    }
    /* Fase 34: en Enviados del maestro, un envío masivo sale como UNA
       fila: se agrupa por lote (los mensajes sueltos tienen lote NULL
       y cada uno es su propio grupo, con el truco COALESCE). El
       representante es el primer mensaje del lote y lleva lote_total
       con cuántos alumnos lo recibieron. */
    if ($carpeta === 'enviados' && $esMaestro) {
        /* Fase 35b: sin el filtro de eliminados: los propios borrados
           se quedan en Enviados con la marca «Eliminado» (la fila
           trae `eliminado` en men_a_json_ y el frente la marca). El
           representante de un lote es el primer mensaje del lote. */
        $st = $pdo->prepare(
            "SELECT MIN(id) AS id, COUNT(*) AS total FROM mensajes
             WHERE de_tipo = 'maestro' AND de_id = :id
             GROUP BY COALESCE(lote, CONCAT('solo-', id))
             ORDER BY MAX(creado_en) DESC, MAX(id) DESC LIMIT 200"
        );
        $st->execute([':id' => $yoId]);
        $grupos = $st->fetchAll(PDO::FETCH_ASSOC);
        $totales = [];
        $ids = [];
        foreach ($grupos as $g) {
            $ids[] = (int)$g['id'];
            $totales[(int)$g['id']] = (int)$g['total'];
        }
        $lista = [];
        if (count($ids)) {
            $marcas = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare('SELECT * FROM mensajes WHERE id IN (' . $marcas . ')');
            $st->execute($ids);
            $porId = [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                $porId[(int)$fila['id']] = $fila;
            }
            foreach ($ids as $id) {
                if (!isset($porId[$id])) continue;
                $j = men_a_json_($pdo, $porId[$id], true);
                if ($totales[$id] > 1) $j['lote_total'] = $totales[$id];
                $lista[] = $j;
            }
        }
        responder_json(['carpeta' => $carpeta, 'mensajes' => $lista]);
    }
    if ($carpeta === 'entrada') {
        $stmt = $pdo->prepare(
            'SELECT * FROM mensajes
             WHERE para_tipo = :t AND para_id = :id AND eliminado_por IS NULL
             ORDER BY creado_en DESC, id DESC LIMIT 200'
        );
    } else {
        $stmt = $pdo->prepare(
            'SELECT * FROM mensajes
             WHERE de_tipo = :t AND de_id = :id AND eliminado_por IS NULL
             ORDER BY creado_en DESC, id DESC LIMIT 200'
        );
    }
    $stmt->execute([':t' => $yoTipo, ':id' => $yoId]);
    $lista = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $lista[] = men_a_json_($pdo, $fila, $esMaestro);
    }
    responder_json(['carpeta' => $carpeta, 'mensajes' => $lista]);
}

/* ==================== leer (POST) ==================== */
/* Devuelve el mensaje completo. Si quien lee es el destinatario, lo
   marca leído. El remitente lo lee sin marcar; el maestro puede leer
   cualquier mensaje (Supervisión) sin marcarlo para el alumno. Un
   mensaje eliminado no existe para los alumnos. */
if ($accion === 'leer' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM mensajes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder_error('Ese mensaje no existe.', 404);
    $esMaestro = $s['quien'] === 'maestro';
    if ($esMaestro) {
        $yoTipo = 'maestro';
        $yoId = men_maestro_id_($pdo, $s['usuario']);
    } else {
        $yoTipo = 'alumno';
        $yoId = $s['alumno_id'];
    }
    $soyDestinatario = $fila['para_tipo'] === $yoTipo && (int)$fila['para_id'] === $yoId;
    $soyRemitente = $fila['de_tipo'] === $yoTipo && (int)$fila['de_id'] === $yoId;
    if (!$esMaestro && !$soyDestinatario && !$soyRemitente) {
        responder_error('Ese mensaje no existe.', 404);
    }
    if (!$esMaestro && !empty($fila['eliminado_por'])) {
        responder_error('Ese mensaje no existe.', 404);
    }
    /* Fase 49: previsualizar no marca leído para el alumno. */
    if ($soyDestinatario && (int)$fila['leido'] === 0 && empty($s['vista_previa'])) {
        $upd = $pdo->prepare('UPDATE mensajes SET leido = 1 WHERE id = :id');
        $upd->execute([':id' => $id]);
        $fila['leido'] = 1;
    }
    $mensaje = men_a_json_($pdo, $fila, $esMaestro);
    /* Fase 34: si es parte de un envío masivo, la lectura dice
       cuántos alumnos lo recibieron (mismo lote) y, solo al maestro,
       quiénes (para verlos al abrir el mensaje agrupado en Enviados). */
    if (!empty($fila['lote'])) {
        $infoLote = men_lote_destinatarios_($pdo, (string)$fila['lote']);
        if ($infoLote['total'] > 1) {
            $mensaje['lote_total'] = $infoLote['total'];
            if ($esMaestro) $mensaje['lote_destinatarios'] = $infoLote['destinatarios'];
        }
    }
    responder_json(['mensaje' => $mensaje]);
}

/* ==================== conversacion (POST) ==================== */
/* Fase 34: el historial COMPLETO entre dos participantes, en orden
   cronológico (el más viejo primero), no solo el mensaje suelto.
   Se abre con {id} (el hilo del mensaje: sus dos participantes) o
   con {con: "tipo:id"} (mi hilo con esa persona). Visibilidad igual
   que `leer`: solo los dos participantes o el maestro. Al alumno se
   le esconden los eliminados (borrado suave); el maestro los ve
   marcados. Al abrirlo se marcan leídos los mensajes del hilo
   dirigidos a quien lo abre (al maestro solo si es participante:
   mirar la conversación de dos alumnos no marca nada para ellos).
   Cada mensaje lleva `mio` (lo escribí yo) para pintarlo a la derecha. */
if ($accion === 'conversacion' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    $esMaestro = $s['quien'] === 'maestro';
    if ($esMaestro) {
        $yoTipo = 'maestro';
        $yoId = men_maestro_id_($pdo, $s['usuario']);
    } else {
        $yoTipo = 'alumno';
        $yoId = $s['alumno_id'];
    }
    $id = (int)($datos['id'] ?? 0);
    $con = trim((string)($datos['con'] ?? ''));
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM mensajes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$fila) responder_error('Ese mensaje no existe.', 404);
        $aTipo = (string)$fila['de_tipo'];
        $aId = (int)$fila['de_id'];
        $bTipo = (string)$fila['para_tipo'];
        $bId = (int)$fila['para_id'];
    } elseif ($con !== '') {
        /* "alumno:102" o "maestro:3": el hilo entre quien llama y esa
           persona. */
        if (!preg_match('/^(alumno|maestro):(\d+)$/', $con, $m)) {
            responder_error('Esa conversación no existe.', 404);
        }
        $aTipo = $yoTipo;
        $aId = $yoId;
        $bTipo = $m[1];
        $bId = (int)$m[2];
        if ($bTipo === $yoTipo && $bId === $yoId) {
            responder_error('No puedes abrir una conversación contigo mismo.', 400);
        }
        if ($bTipo === 'alumno') {
            $otro = men_alumno_($pdo, $bId);
            if (!$otro) responder_error('Ese alumno no existe o está dado de baja.', 404);
            if (!$esMaestro && ($otro['nivel'] !== $s['nivel'] || $otro['grado'] !== $s['grado'])) {
                responder_error('Solo puedes escribir a compañeros de tu mismo grupo.', 404);
            }
        } else {
            $st = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id AND activo = 1 LIMIT 1');
            $st->execute([':id' => $bId]);
            if (!$st->fetch(PDO::FETCH_ASSOC)) responder_error('Ese profesor no existe.', 404);
        }
    } else {
        responder_error('Ese mensaje no existe.', 404);
    }
    $soyA = $aTipo === $yoTipo && $aId === $yoId;
    $soyB = $bTipo === $yoTipo && $bId === $yoId;
    if (!$esMaestro && !$soyA && !$soyB) {
        responder_error('Ese mensaje no existe.', 404);
    }
    /* Al alumno se le esconden los eliminados; el maestro los ve. */
    $soloVisibles = $esMaestro ? '' : ' AND eliminado_por IS NULL';
    /* Fase 21b (HY093): un marcador nombrado no se repite en el mismo
       prepare; la segunda rama usa :at2/:ai2/:bt2/:bi2. */
    $st = $pdo->prepare(
        'SELECT * FROM mensajes
         WHERE ((de_tipo = :at AND de_id = :ai AND para_tipo = :bt AND para_id = :bi)
             OR (de_tipo = :bt2 AND de_id = :bi2 AND para_tipo = :at2 AND para_id = :ai2))'
        . $soloVisibles .
        ' ORDER BY creado_en ASC, id ASC LIMIT 500'
    );
    $st->execute([':at' => $aTipo, ':ai' => $aId, ':bt' => $bTipo, ':bi' => $bId,
        ':at2' => $aTipo, ':ai2' => $aId, ':bt2' => $bTipo, ':bi2' => $bId]);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);
    /* Marcar leídos los del hilo dirigidos a quien lo abre (solo si
       es participante: el maestro mirando dos alumnos no marca nada).
       Fase 49: en vista previa tampoco se marca nada. */
    if (($soyA || $soyB) && empty($s['vista_previa'])) {
        $upd = $pdo->prepare(
            'UPDATE mensajes SET leido = 1
             WHERE ((de_tipo = :at AND de_id = :ai AND para_tipo = :bt AND para_id = :bi)
                 OR (de_tipo = :bt2 AND de_id = :bi2 AND para_tipo = :at2 AND para_id = :ai2))
             AND para_tipo = :yt AND para_id = :yi AND leido = 0' . $soloVisibles
        );
        $upd->execute([':at' => $aTipo, ':ai' => $aId, ':bt' => $bTipo, ':bi' => $bId,
            ':at2' => $aTipo, ':ai2' => $aId, ':bt2' => $bTipo, ':bi2' => $bId,
            ':yt' => $yoTipo, ':yi' => $yoId]);
    }
    $lista = [];
    foreach ($filas as $fila) {
        $j = men_a_json_($pdo, $fila, $esMaestro);
        $j['mio'] = $fila['de_tipo'] === $yoTipo && (int)$fila['de_id'] === $yoId;
        $lista[] = $j;
    }
    /* `otro` es la otra persona desde quien llama (null si el maestro
       mira el hilo de dos alumnos: ahí son dos «otros»). */
    $otro = null;
    if ($soyA) $otro = men_participante_($pdo, $bTipo, $bId);
    elseif ($soyB) $otro = men_participante_($pdo, $aTipo, $aId);
    $respuesta = [
        'ok' => true,
        'mensajes' => $lista,
        'total' => count($lista),
        'participantes' => [
            'a' => men_participante_($pdo, $aTipo, $aId),
            'b' => men_participante_($pdo, $bTipo, $bId),
        ],
        'otro' => $otro,
    ];
    /* Fase 34: si el mensaje abierto es de un envío masivo, el maestro
       ve quiénes lo recibieron (guión §4, paso 3). */
    if ($esMaestro && $id > 0) {
        foreach ($filas as $fila) {
            if ((int)$fila['id'] === $id && !empty($fila['lote'])) {
                $infoLote = men_lote_destinatarios_($pdo, (string)$fila['lote']);
                if ($infoLote['total'] > 1) $respuesta['lote'] = $infoLote;
                break;
            }
        }
    }
    responder_json($respuesta);
}

/* ==================== marcar_leida (POST) ==================== */
/* Solo el destinatario. Es lo que llama la campana al tocar un aviso
   antes de abrir el mensaje. */
if ($accion === 'marcar_leida' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    /* Fase 49: previsualizar no marca leído (sin error: es un efecto
       automático de abrir, no una acción del maestro). */
    if (!empty($s['vista_previa'])) {
        responder_json(['ok' => true, 'vista_previa' => true]);
    }
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    if ($s['quien'] === 'maestro') {
        $yoTipo = 'maestro';
        $yoId = men_maestro_id_($pdo, $s['usuario']);
    } else {
        $yoTipo = 'alumno';
        $yoId = $s['alumno_id'];
    }
    $upd = $pdo->prepare(
        'UPDATE mensajes SET leido = 1
         WHERE id = :id AND para_tipo = :t AND para_id = :p AND eliminado_por IS NULL'
    );
    $upd->execute([':id' => $id, ':t' => $yoTipo, ':p' => $yoId]);
    if ($upd->rowCount() === 0) responder_error('Ese mensaje no existe.', 404);
    responder_json(['ok' => true, 'id' => $id]);
}

/* Fase 67: marcar visto aviso de intentos de login (solo maestro). */
if ($accion === 'marcar_login_aviso' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    if ($s['quien'] !== 'maestro') responder_error('Solo el profesor puede ver este aviso.', 403);
    $id = (int)($datos['id'] ?? 0);
    try {
        $pdo->prepare('UPDATE cuentas_alumno_login_avisos SET visto_maestro = 1 WHERE id = :id')->execute([':id' => $id]);
    } catch (Exception $e) {}
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== enviar (POST) ==================== */
/* El remitente sale SIEMPRE de la sesión. El destinatario se valida en
   el servidor: el alumno solo a compañeros de su grupo o a profesores;
   el maestro solo a alumnos del roster. El adjunto, si lo hay, debe ser
   un archivo de la nube del remitente (tabla archivos_alumno, Fase 26):
   se guarda solo su drive_file_id y el nombre que tiene en la tabla,
   nunca lo que manda el cliente. Fase 29b: el frente NUNCA conoce el
   Drive ID (listar no lo devuelve, por diseño), así que el adjunto
   viaja como `archivo_id` (id de la fila) y el servidor resuelve el
   Drive ID desde la tabla validando que la fila sea del remitente;
   antes viajaba como drive_file_id y el frente lo mandaba siempre
   como 'undefined', así que ningún mensaje guardaba adjunto. El
   mensaje se guarda con clasificacion NULL: la clasificación de
   Gemini corre después, en la acción `clasificar`, para no retrasar
   nunca el envío. */
if ($accion === 'enviar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    men_bloquear_vista_previa_($s, 'enviar mensajes');
    $texto = trim((string)($datos['texto'] ?? ''));
    if ($texto === '') responder_error('Escribe el mensaje antes de enviarlo.', 400);
    if (men_largo_($texto) > MEN_MAX_TEXTO) {
        responder_error('El mensaje es demasiado largo (máximo ' . MEN_MAX_TEXTO . ' caracteres).', 400);
    }
    $paraTipo = (string)($datos['para_tipo'] ?? '');
    $paraId = (int)($datos['para_id'] ?? 0);
    if (!in_array($paraTipo, ['alumno', 'maestro'], true) || $paraId <= 0) {
        responder_error('Elige a quién le escribes.', 400);
    }
    $driveId = null;
    $nombreArchivo = null;
    if ($s['quien'] === 'alumno') {
        if ($paraTipo === 'alumno') {
            if ($paraId === $s['alumno_id']) {
                responder_error('No puedes escribirte un mensaje a ti mismo.', 400);
            }
            $dest = men_alumno_($pdo, $paraId);
            if (!$dest || $dest['nivel'] !== $s['nivel'] || $dest['grado'] !== $s['grado']) {
                responder_error('Solo puedes escribir a compañeros de tu mismo grupo.', 400);
            }
        } else {
            $stmt = $pdo->prepare(
                'SELECT id FROM usuarios WHERE id = :id AND activo = 1 LIMIT 1'
            );
            $stmt->execute([':id' => $paraId]);
            if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
                responder_error('Ese profesor no existe.', 400);
            }
        }
        $deTipo = 'alumno';
        $deId = $s['alumno_id'];
        /* Adjunto: solo si es un archivo de su nube (Fase 26). El
           nombre y el Drive ID se toman de la tabla, no del cliente.
           Fase 29b: el frente manda el id de la fila (archivo_id),
           porque nunca ve el Drive ID. */
        $archivoPedido = (int)($datos['archivo_id'] ?? 0);
        if ($archivoPedido > 0) {
            $stmt = $pdo->prepare(
                'SELECT drive_file_id, nombre FROM archivos_alumno
                 WHERE id = :id AND alumno_id = :a LIMIT 1'
            );
            $stmt->execute([':id' => $archivoPedido, ':a' => $s['alumno_id']]);
            $arch = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$arch) {
                responder_error('Ese archivo no está en tu nube. Súbelo a «Mis archivos» y vuelve a intentarlo.', 400);
            }
            $driveId = (string)$arch['drive_file_id'];
            $nombreArchivo = (string)$arch['nombre'];
        }
    } else {
        /* Maestro: solo a alumnos del roster; sin adjuntos (no tiene
           nube de alumno). */
        if ($paraTipo !== 'alumno') {
            responder_error('El maestro escribe a los alumnos, uno a uno.', 400);
        }
        if (!men_alumno_($pdo, $paraId)) {
            responder_error('Ese alumno no existe o está dado de baja.', 400);
        }
        if ((int)($datos['archivo_id'] ?? 0) > 0 || trim((string)($datos['drive_file_id'] ?? '')) !== '') {
            responder_error('El maestro no puede adjuntar archivos en los mensajes.', 400);
        }
        $deTipo = 'maestro';
        $deId = men_maestro_id_($pdo, $s['usuario']);
        if ($deId <= 0) responder_error('No se encontró tu usuario de maestro.', 400);
    }
    /* Fase 36: el bloqueo se comprueba en el servidor ANTES del
       INSERT (403). El bloqueado sigue recibiendo mensajes: solo se
       le impide enviar. El maestro nunca está bloqueado (puede
       seguir enviando, incluidos los masivos). */
    if ($s['quien'] === 'alumno') {
        if ($paraTipo === 'alumno') men_vacaciones_bloquear_($pdo);
        $bloqueo = men_esta_bloqueado_($pdo, $s['alumno_id']);
        if ($bloqueo !== false) {
            responder_error('El envío de mensajes está bloqueado por tu maestro.', 403);
        }
    }
    $stmt = $pdo->prepare(
        'INSERT INTO mensajes
         (de_tipo, de_id, para_tipo, para_id, texto, drive_file_id, nombre_archivo, leido, clasificacion)
         VALUES (:dt, :did, :pt, :pid, :tx, :df, :na, 0, NULL)'
    );
    $stmt->execute([
        ':dt' => $deTipo, ':did' => $deId,
        ':pt' => $paraTipo, ':pid' => $paraId,
        ':tx' => $texto, ':df' => $driveId, ':na' => $nombreArchivo,
    ]);
    $nuevoId = (int)$pdo->lastInsertId();
    $stmt = $pdo->prepare('SELECT * FROM mensajes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $nuevoId]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    responder_json([
        'ok' => true,
        'id' => $nuevoId,
        'mensaje' => men_a_json_($pdo, $fila, $s['quien'] === 'maestro'),
    ]);
}

/* ==================== contar_alcance (GET, solo maestro) ==================== */
/* Fase 34: cuántos alumnos activos recibirían un envío masivo, ANTES
   de enviarlo. El frente lo muestra y lo vuelve a pedir al confirmar,
   así el número que confirma el maestro es el del momento de enviar.
   Comparte la resolución de destinatarios con `enviar_masivo`
   (men_resolver_alcance_): el conteo y el envío nunca discrepan. */
if ($accion === 'contar_alcance' && $metodo === 'GET') {
    $s = men_exigir_maestro_($panelGet);
    $alcance = trim((string)($_GET['alcance'] ?? ''));
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    if (!in_array($alcance, ['grupo', 'nivel', 'escuela'], true)) {
        responder_error('Elige a quién va el mensaje: un grupo, un nivel o toda la escuela.', 400);
    }
    if ($alcance !== 'escuela' && $nivel === '') {
        responder_error('Elige el nivel para contar a los alumnos.', 400);
    }
    if ($alcance === 'grupo' && $grado === '') {
        responder_error('Elige el grado para contar a los alumnos.', 400);
    }
    $total = count(men_resolver_alcance_($pdo, $alcance, $nivel, $grado));
    responder_json(['ok' => true, 'alcance' => $alcance, 'nivel' => $nivel, 'grado' => $grado, 'total' => $total]);
}

/* ==================== enviar_masivo (POST, solo maestro) ==================== */
/* Fase 34: el maestro escribe a todo un grupo, a todo un nivel o a
   toda la escuela. Llega como un mensaje normal a cada alumno (sin
   adjunto, como los mensajes del maestro de hoy) y se clasifica igual
   que los demás: los mensajes del maestro NO se clasifican, así que
   estos tampoco. Un INSERT por destinatario dentro de una transacción:
   si uno falla, no se envía ninguno (rollback). Todos comparten el
   mismo `lote` (formato como el de promociones, Fase 32: M +
   AAAAMMDDHHMMSS + 4 hex), para agruparlos en Enviados y auditarlos. */
if ($accion === 'enviar_masivo' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $alcance = trim((string)($datos['alcance'] ?? ''));
    $nivel = trim((string)($datos['nivel'] ?? ''));
    $grado = trim((string)($datos['grado'] ?? ''));
    $texto = trim((string)($datos['texto'] ?? ''));
    if ($texto === '') responder_error('Escribe el mensaje antes de enviarlo.', 400);
    if (men_largo_($texto) > MEN_MAX_TEXTO) {
        responder_error('El mensaje es demasiado largo (máximo ' . MEN_MAX_TEXTO . ' caracteres).', 400);
    }
    if (!in_array($alcance, ['grupo', 'nivel', 'escuela'], true)) {
        responder_error('Elige a quién va el mensaje: un grupo, un nivel o toda la escuela.', 400);
    }
    if ($alcance !== 'escuela' && $nivel === '') {
        responder_error('Elige el nivel al que va el mensaje.', 400);
    }
    if ($alcance === 'grupo' && $grado === '') {
        responder_error('Elige el grado al que va el mensaje.', 400);
    }
    if ((int)($datos['archivo_id'] ?? 0) > 0 || trim((string)($datos['drive_file_id'] ?? '')) !== '') {
        responder_error('El maestro no puede adjuntar archivos en los mensajes.', 400);
    }
    $destinatarios = men_resolver_alcance_($pdo, $alcance, $nivel, $grado);
    if (!count($destinatarios)) {
        responder_error('No hay alumnos activos en ese alcance.', 400);
    }
    $deId = men_maestro_id_($pdo, $s['usuario']);
    if ($deId <= 0) responder_error('No se encontró tu usuario de maestro.', 400);
    $lote = 'M' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare(
            'INSERT INTO mensajes
             (de_tipo, de_id, para_tipo, para_id, texto, drive_file_id, nombre_archivo, leido, clasificacion, lote)
             VALUES (:dt, :did, :pt, :pid, :tx, NULL, NULL, 0, NULL, :lote)'
        );
        foreach ($destinatarios as $paraId) {
            $ins->execute([
                ':dt' => 'maestro', ':did' => $deId,
                ':pt' => 'alumno', ':pid' => $paraId,
                ':tx' => $texto, ':lote' => $lote,
            ]);
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        responder_error('No se pudo enviar el mensaje a todos. No se envió a nadie; inténtalo de nuevo.', 500);
    }
    responder_json([
        'ok' => true, 'lote' => $lote, 'alcance' => $alcance,
        'nivel' => $nivel, 'grado' => $grado,
        'enviados' => count($destinatarios), 'total' => count($destinatarios),
    ]);
}

/* ==================== clasificar (POST) ==================== */
/* Gemini clasifica el texto de un mensaje ya guardado (solo mensajes de
   alumno). La llama el frente justo después de `enviar`, sin bloquear
   la pantalla: si Gemini no está configurado, falla o responde algo
   raro, el mensaje queda sin clasificar (se muestra como normal) y la
   respuesta es ok:false. Solo el remitente puede pedirla. Fase 34: el
   maestro también puede pedirla para cualquier mensaje de alumno
   (clasificación individual desde la lectura y `reclasificar_pendientes`);
   los mensajes del maestro nunca se clasifican y se devuelven tal cual. */
if ($accion === 'clasificar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    men_bloquear_vista_previa_($s, 'clasificar mensajes');
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM mensajes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder_error('Ese mensaje no existe.', 404);
    if ($s['quien'] === 'maestro') {
        /* El maestro clasifica cualquier mensaje de alumno; los del
           maestro no se clasifican (Fase 34). */
        if ($fila['de_tipo'] !== 'alumno') {
            responder_json(['ok' => true, 'id' => $id, 'clasificacion' => null]);
        }
    } else {
        $yoId = $s['alumno_id'];
        if ($fila['de_tipo'] !== 'alumno' || (int)$fila['de_id'] !== $yoId) {
            responder_error('Solo quien envió el mensaje puede clasificarlo.', 403);
        }
    }
    /* Fase 34: el maestro puede poner la marca a mano (Normal /
       Revisar / Urgente) sin pasar por Gemini: su criterio manda y
       puede corregir una marca anterior. */
    if ($s['quien'] === 'maestro' && isset($datos['clasificacion'])
        && in_array($datos['clasificacion'], ['normal', 'revisar', 'urgente'], true)) {
        $upd = $pdo->prepare('UPDATE mensajes SET clasificacion = :c WHERE id = :id');
        $upd->execute([':c' => $datos['clasificacion'], ':id' => $id]);
        responder_json(['ok' => true, 'id' => $id, 'clasificacion' => (string)$datos['clasificacion']]);
    }
    if ($fila['clasificacion'] !== null) {
        responder_json(['ok' => true, 'id' => $id, 'clasificacion' => (string)$fila['clasificacion']]);
    }
    if ($fila['de_tipo'] !== 'alumno') {
        responder_json(['ok' => true, 'id' => $id, 'clasificacion' => null]);
    }
    $clas = men_clasificar_texto_(
        (string)$fila['texto'],
        $fila['nombre_archivo'] !== null ? (string)$fila['nombre_archivo'] : null
    );
    if ($clas === null) {
        responder_json(['ok' => false, 'id' => $id, 'clasificacion' => null]);
    }
    /* Fase 36: si es `urgente`, la etiqueta y la moderación van en
       UNA transacción (men_moderar_si_grave_): se guarda la etiqueta,
       se borra suave por `sistema`, se audita y se advierte al autor.
       Si el script muere antes del commit, nada se guarda y el
       mensaje queda sin clasificar para `reclasificar_pendientes`.
       La marca manual del maestro (arriba) nunca pasa por aquí. */
    if ($clas === 'urgente') {
        $moderado = men_moderar_si_grave_($pdo, $fila, 'urgente');
        $st2 = $pdo->prepare('SELECT clasificacion, eliminado_por FROM mensajes WHERE id = :id LIMIT 1');
        $st2->execute([':id' => $id]);
        $ahora = $st2->fetch(PDO::FETCH_ASSOC);
        responder_json([
            'ok' => true, 'id' => $id,
            'clasificacion' => $ahora && $ahora['clasificacion'] !== null ? (string)$ahora['clasificacion'] : $clas,
            'moderado' => $moderado || ($ahora && $ahora['eliminado_por'] === 'sistema'),
        ]);
    }
    $upd = $pdo->prepare(
        'UPDATE mensajes SET clasificacion = :c WHERE id = :id AND clasificacion IS NULL'
    );
    $upd->execute([':c' => $clas, ':id' => $id]);
    responder_json(['ok' => true, 'id' => $id, 'clasificacion' => $clas]);
}

/* ==================== Chat grupal (Fase 37) ==================== */
/* Un chat por grupo (nivel + grado). El grupo sale SIEMPRE de la
   sesión del alumno (nunca de un parámetro del cliente): un alumno
   solo ve y escribe en el chat de su grupo. El maestro escribe en el
   chat de un grupo desde Supervisión (el grupo viene del cuerpo).
   La moderación es la misma que en el 1 a 1: `chat_enviar` guarda y
   el frente pide `chat_clasificar` después, sin bloquear el envío. */

/* chat_listar (GET, alumno): últimos 100 mensajes del grupo, en orden
   cronológico, con «Ver anteriores» (?antes_de=id carga 100 más
   viejos). Cada llamada marca presencia (el refresco de 30 s ES el
   latido, decisión 4) y actualiza chat_visto_en (para la campana).
   Los eliminados no se ven (borrado suave). El bloqueado sigue
   LEYENDO el chat: solo no puede escribir. */
if ($accion === 'chat_listar' && $metodo === 'GET') {
    $s = men_sesion_($panelGet);
    if ($s['quien'] !== 'alumno') {
        responder_error('El chat grupal es de los alumnos.', 403);
    }
    $nivel = (string)$s['nivel'];
    $grado = (string)$s['grado'];
    $antesDe = (int)($_GET['antes_de'] ?? 0);
    /* Fase 49: en vista previa no se marca presencia: el alumno no
       debe verse «en línea» porque su maestro lo está mirando. */
    if (empty($s['vista_previa'])) {
        men_chat_presencia_($pdo, $s['alumno_id'], $nivel, $grado);
    }
    $condAntes = $antesDe > 0 ? ' AND id < :antes' : '';
    $params = [':n' => $nivel, ':g' => $grado];
    if ($antesDe > 0) $params[':antes'] = $antesDe;
    $st = $pdo->prepare(
        'SELECT * FROM chat_grupo_mensajes
         WHERE nivel = :n AND grado = :g AND eliminado_por IS NULL'
        . $condAntes .
        ' ORDER BY creado_en DESC, id DESC LIMIT 101'
    );
    $st->execute($params);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);
    $tieneMas = count($filas) > 100;
    if ($tieneMas) array_pop($filas);
    $filas = array_reverse($filas);
    $lista = [];
    foreach ($filas as $fila) {
        $lista[] = men_chat_a_json_($pdo, $fila, false, 'alumno', $s['alumno_id']);
    }
    $bloqueo = men_esta_bloqueado_($pdo, $s['alumno_id']);
    responder_json([
        'ok' => true,
        'grupo' => ['nivel' => $nivel, 'grado' => $grado],
        'mensajes' => $lista,
        'total' => count($lista),
        'tiene_mas' => $tieneMas,
        'antes_de' => count($lista) ? (int)$lista[0]['id'] : 0,
        'en_linea' => men_chat_en_linea_($pdo, $nivel, $grado, $s['alumno_id']),
        'bloqueado' => $bloqueo !== false,
        'bloqueo_detalle' => $bloqueo !== false ? (string)$bloqueo['detalle'] : null,
        'vacaciones' => men_vacaciones_estado_($pdo),
    ]);
}

/* chat_enviar (POST): guarda el mensaje del chat. Alumno: su grupo de
   la sesión, con el bloqueo comprobado antes del INSERT (403). Maestro:
   el grupo viene del cuerpo. Sin adjuntos (solo texto + emoticones,
   que son texto). Los mensajes del maestro no se clasifican. */
if ($accion === 'chat_enviar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    men_bloquear_vista_previa_($s, 'escribir en el chat grupal');
    $texto = trim((string)($datos['texto'] ?? ''));
    if ($texto === '') responder_error('Escribe el mensaje antes de enviarlo.', 400);
    if (men_largo_($texto) > MEN_MAX_TEXTO) {
        responder_error('El mensaje es demasiado largo (máximo ' . MEN_MAX_TEXTO . ' caracteres).', 400);
    }
    if ($s['quien'] === 'alumno') {
        $nivel = (string)$s['nivel'];
        $grado = (string)$s['grado'];
        $deTipo = 'alumno';
        $deId = $s['alumno_id'];
        men_vacaciones_bloquear_($pdo);
        $bloqueo = men_esta_bloqueado_($pdo, $s['alumno_id']);
        if ($bloqueo !== false) {
            responder_error('El envío de mensajes está bloqueado por tu maestro.', 403);
        }
    } else {
        $nivel = trim((string)($datos['nivel'] ?? ''));
        $grado = trim((string)($datos['grado'] ?? ''));
        if ($nivel === '' || $grado === '') {
            responder_error('Elige el grupo del chat.', 400);
        }
        $deTipo = 'maestro';
        $deId = men_maestro_id_($pdo, $s['usuario']);
        if ($deId <= 0) responder_error('No se encontró tu usuario de maestro.', 400);
    }
    $stmt = $pdo->prepare(
        'INSERT INTO chat_grupo_mensajes (nivel, grado, de_tipo, de_id, texto, clasificacion)
         VALUES (:n, :g, :dt, :did, :tx, NULL)'
    );
    $stmt->execute([':n' => $nivel, ':g' => $grado, ':dt' => $deTipo, ':did' => $deId, ':tx' => $texto]);
    $nuevoId = (int)$pdo->lastInsertId();
    $stmt = $pdo->prepare('SELECT * FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $nuevoId]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    responder_json([
        'ok' => true,
        'id' => $nuevoId,
        'mensaje' => men_chat_a_json_($pdo, $fila, $s['quien'] === 'maestro', $deTipo, $deId),
    ]);
}

/* chat_clasificar (POST): Gemini clasifica el mensaje del chat (mismo
   prompt estricto y mismo presupuesto que `clasificar`). El alumno
   solo clasifica los suyos; el maestro clasifica cualquier mensaje de
   alumno del chat. Si es `urgente`, modera con la misma función de la
   Fase 36 (borrado suave por `sistema` + advertencia privada al
   autor). La marca manual del maestro nunca dispara moderación. */
if ($accion === 'chat_clasificar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    men_bloquear_vista_previa_($s, 'clasificar mensajes del chat');
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder_error('Ese mensaje no existe.', 404);
    if ($s['quien'] === 'maestro') {
        if ($fila['de_tipo'] !== 'alumno') {
            responder_json(['ok' => true, 'id' => $id, 'clasificacion' => null]);
        }
    } else {
        if ($fila['de_tipo'] !== 'alumno' || (int)$fila['de_id'] !== $s['alumno_id']
            || (string)$fila['nivel'] !== (string)$s['nivel']
            || (string)$fila['grado'] !== (string)$s['grado']) {
            responder_error('Solo quien envió el mensaje puede clasificarlo.', 403);
        }
    }
    if ($s['quien'] === 'maestro' && isset($datos['clasificacion'])
        && in_array($datos['clasificacion'], ['normal', 'revisar', 'urgente'], true)) {
        $upd = $pdo->prepare('UPDATE chat_grupo_mensajes SET clasificacion = :c WHERE id = :id');
        $upd->execute([':c' => $datos['clasificacion'], ':id' => $id]);
        responder_json(['ok' => true, 'id' => $id, 'clasificacion' => (string)$datos['clasificacion']]);
    }
    if ($fila['clasificacion'] !== null) {
        responder_json(['ok' => true, 'id' => $id, 'clasificacion' => (string)$fila['clasificacion']]);
    }
    if ($fila['de_tipo'] !== 'alumno') {
        responder_json(['ok' => true, 'id' => $id, 'clasificacion' => null]);
    }
    $clas = men_clasificar_texto_((string)$fila['texto'], null);
    if ($clas === null) {
        responder_json(['ok' => false, 'id' => $id, 'clasificacion' => null]);
    }
    if ($clas === 'urgente') {
        $moderado = men_moderar_si_grave_($pdo, $fila, 'urgente', 'chat_grupo_mensajes');
        $st2 = $pdo->prepare('SELECT clasificacion, eliminado_por FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
        $st2->execute([':id' => $id]);
        $ahora = $st2->fetch(PDO::FETCH_ASSOC);
        responder_json([
            'ok' => true, 'id' => $id,
            'clasificacion' => $ahora && $ahora['clasificacion'] !== null ? (string)$ahora['clasificacion'] : $clas,
            'moderado' => $moderado || ($ahora && $ahora['eliminado_por'] === 'sistema'),
        ]);
    }
    $upd = $pdo->prepare(
        'UPDATE chat_grupo_mensajes SET clasificacion = :c WHERE id = :id AND clasificacion IS NULL'
    );
    $upd->execute([':c' => $clas, ':id' => $id]);
    responder_json(['ok' => true, 'id' => $id, 'clasificacion' => $clas]);
}

/* chat_eliminar (POST, solo maestro): borrado suave del mensaje del
   chat. La fila se conserva y queda en Supervisión (se puede
   restaurar). La auditoría lleva mensaje_id NULL y el grupo + el id
   del chat en el detalle. */
if ($accion === 'chat_eliminar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $upd = $pdo->prepare(
        'UPDATE chat_grupo_mensajes SET eliminado_por = :u, eliminado_en = NOW()
         WHERE id = :id AND eliminado_por IS NULL'
    );
    $upd->execute([':u' => $s['usuario'], ':id' => $id]);
    if ($upd->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT id FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            responder_error('Ese mensaje no existe.', 404);
        }
        responder_error('Ese mensaje ya estaba eliminado.', 400);
    }
    $st = $pdo->prepare('SELECT nivel, grado FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $g = $st->fetch(PDO::FETCH_ASSOC);
    men_auditar_mensaje_($pdo, null, 'eliminar', $s['usuario'],
        'Chat grupal ' . ($g ? (string)$g['nivel'] . ' ' . (string)$g['grado'] : '') . ' · mensaje #' . $id);
    responder_json(['ok' => true, 'id' => $id]);
}

/* chat_restaurar (POST, solo maestro): deshace el borrado suave del
   mensaje del chat (vuelve a verse para los alumnos) y queda en la
   auditoría. */
if ($accion === 'chat_restaurar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $upd = $pdo->prepare(
        'UPDATE chat_grupo_mensajes SET eliminado_por = NULL, eliminado_en = NULL
         WHERE id = :id AND eliminado_por IS NOT NULL'
    );
    $upd->execute([':id' => $id]);
    if ($upd->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT id FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            responder_error('Ese mensaje no existe.', 404);
        }
        responder_error('Ese mensaje no estaba eliminado.', 400);
    }
    $st = $pdo->prepare('SELECT nivel, grado FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
    $st->execute([':id' => $id]);
    $g = $st->fetch(PDO::FETCH_ASSOC);
    men_auditar_mensaje_($pdo, null, 'restaurar', $s['usuario'],
        'Chat grupal ' . ($g ? (string)$g['nivel'] . ' ' . (string)$g['grado'] : '') . ' · mensaje #' . $id);
    responder_json(['ok' => true, 'id' => $id]);
}

/* chat_conversacion (POST, solo maestro): el hilo del grupo de un
   mensaje del chat (últimos 100, cronológico, incluidos los
   eliminados con sus marcas) para leerlo y responder en Supervisión. */
if ($accion === 'chat_conversacion' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM chat_grupo_mensajes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder_error('Ese mensaje no existe.', 404);
    $nivel = (string)$fila['nivel'];
    $grado = (string)$fila['grado'];
    $st = $pdo->prepare(
        'SELECT * FROM chat_grupo_mensajes
         WHERE nivel = :n AND grado = :g
         ORDER BY creado_en DESC, id DESC LIMIT 100'
    );
    $st->execute([':n' => $nivel, ':g' => $grado]);
    $filas = array_reverse($st->fetchAll(PDO::FETCH_ASSOC));
    $yoId = men_maestro_id_($pdo, $s['usuario']);
    $lista = [];
    foreach ($filas as $f) {
        $lista[] = men_chat_a_json_($pdo, $f, true, 'maestro', $yoId);
    }
    responder_json([
        'ok' => true,
        'mensajes' => $lista,
        'total' => count($lista),
        'grupo' => ['nivel' => $nivel, 'grado' => $grado],
    ]);
}

/* chat_salir (POST, alumno): borra su presencia al salir de la
   sección (deja de verse en línea al momento, sin esperar los 90 s
   de caducidad). */
if ($accion === 'chat_salir' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_sesion_($datos['panel'] ?? $panelGet);
    if ($s['quien'] === 'alumno' && empty($s['vista_previa'])) {
        $del = $pdo->prepare('DELETE FROM presencia_alumnos WHERE alumno_id = :a');
        $del->execute([':a' => $s['alumno_id']]);
    }
    responder_json(['ok' => true]);
}

/* ==================== Chat grupal en vivo del maestro (Fase 41) ==================== */
/* El maestro lee cada chat grupal tal como va ocurriendo (pestaña
   «Chats grupales» de Mensajes). Solo lectura: escribir, eliminar,
   restaurar y pausar/reactivar reutilizan chat_enviar, chat_eliminar,
   chat_restaurar y bloquear/desbloquear por grupo. El sondeo del
   frente es incremental (desde_id) cada 5 s: peticiones pequeñas,
   muy por debajo del límite de 50,000 hits/día del hosting gratis. */

/* ¿Está pausado el chat de este grupo? La pausa es el bloqueo de la
   Fase 36: por grupo o general (el bloqueo por alumno no pausa el
   chat entero). Devuelve false o el detalle legible. */
function men_chat_pausa_($pdo, $nivel, $grado) {
    $st = $pdo->prepare(
        "SELECT id FROM mensajes_bloqueos WHERE tipo = 'grupo' AND nivel = :n AND grado = :g LIMIT 1"
    );
    $st->execute([':n' => (string)$nivel, ':g' => (string)$grado]);
    if ($st->fetch(PDO::FETCH_ASSOC)) {
        return 'Grupo ' . (string)$nivel . ' ' . (string)$grado;
    }
    $st = $pdo->prepare("SELECT id FROM mensajes_bloqueos WHERE tipo = 'general' LIMIT 1");
    $st->execute();
    if ($st->fetch(PDO::FETCH_ASSOC)) {
        return 'Toda la escuela';
    }
    return false;
}

/* chat_grupos (GET, solo maestro): un renglón por grupo con alumnos
   activos (mismo criterio que `control`): cuántos alumnos, el último
   mensaje del chat (incluido si fue eliminado, con su marca), cuántos
   están en línea ahora (presencia de los últimos 90 s) y si el grupo
   está pausado. Orden: primero los grupos con actividad reciente. */
if ($accion === 'chat_grupos' && $metodo === 'GET') {
    $s = men_exigir_maestro_($panelGet);
    $yoId = men_maestro_id_($pdo, $s['usuario']);
    $grupos = [];
    foreach ($pdo->query(
        "SELECT nivel, grado, COUNT(*) AS total FROM alumnos WHERE activo = 1 GROUP BY nivel, grado ORDER BY nivel, grado"
    )->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $nivel = (string)$g['nivel'];
        $grado = (string)$g['grado'];
        $st = $pdo->prepare(
            'SELECT * FROM chat_grupo_mensajes
             WHERE nivel = :n AND grado = :g
             ORDER BY id DESC LIMIT 1'
        );
        $st->execute([':n' => $nivel, ':g' => $grado]);
        $ultimo = $st->fetch(PDO::FETCH_ASSOC);
        $enLinea = 0;
        try {
            $st2 = $pdo->prepare(
                'SELECT COUNT(*) FROM presencia_alumnos
                 WHERE nivel = :n AND grado = :g
                 AND ultima_actividad >= DATE_SUB(NOW(), INTERVAL 90 SECOND)'
            );
            $st2->execute([':n' => $nivel, ':g' => $grado]);
            $enLinea = (int)$st2->fetchColumn();
        } catch (Exception $e) {
            /* Sin presencia si la tabla no existe: la lista sigue. */
        }
        $pausa = men_chat_pausa_($pdo, $nivel, $grado);
        $grupos[] = [
            'nivel' => $nivel,
            'grado' => $grado,
            'grupo' => $nivel . ' ' . $grado,
            'alumnos' => (int)$g['total'],
            'en_linea' => $enLinea,
            'pausado' => $pausa !== false,
            'pausa_detalle' => $pausa !== false ? $pausa : null,
            'ultimo' => $ultimo ? men_chat_a_json_($pdo, $ultimo, true, 'maestro', $yoId) : null,
        ];
    }
    /* Actividad reciente primero; los grupos sin mensajes, al final
       en su orden de nivel/grado. */
    usort($grupos, function ($a, $b) {
        $ia = $a['ultimo'] ? (int)$a['ultimo']['id'] : 0;
        $ib = $b['ultimo'] ? (int)$b['ultimo']['id'] : 0;
        return $ib - $ia;
    });
    responder_json(['ok' => true, 'grupos' => $grupos, 'total' => count($grupos)]);
}

/* chat_docente (GET, solo maestro): la conversación de un grupo para
   leerla en vivo, incluidos los eliminados con sus marcas de
   moderación (el maestro ve el texto íntegro, como en Supervisión).
   Sin parámetros: últimos 100, tiene_mas y antes_de para «Ver
   anteriores» (antes_de=id carga 100 más viejos). Con desde_id=id:
   solo los mensajes nuevos (id mayor) para el sondeo de 5 s, más
   `cambios`: mensajes ya vistos auto-eliminados en los últimos
   3 minutos, para que la marca aparezca sin recargar. Siempre:
   quién está en línea y si el grupo está pausado. */
if ($accion === 'chat_docente' && $metodo === 'GET') {
    $s = men_exigir_maestro_($panelGet);
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el grupo del chat.', 400);
    }
    $desdeId = (int)($_GET['desde_id'] ?? 0);
    $antesDe = (int)($_GET['antes_de'] ?? 0);
    $yoId = men_maestro_id_($pdo, $s['usuario']);
    $lista = [];
    $cambios = [];
    $tieneMas = false;
    if ($desdeId > 0) {
        $st = $pdo->prepare(
            'SELECT * FROM chat_grupo_mensajes
             WHERE nivel = :n AND grado = :g AND id > :desde
             ORDER BY id ASC LIMIT 200'
        );
        $st->execute([':n' => $nivel, ':g' => $grado, ':desde' => $desdeId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $lista[] = men_chat_a_json_($pdo, $fila, true, 'maestro', $yoId);
        }
        $st = $pdo->prepare(
            'SELECT * FROM chat_grupo_mensajes
             WHERE nivel = :n AND grado = :g AND id <= :desde
             AND eliminado_en IS NOT NULL
             AND eliminado_en >= DATE_SUB(NOW(), INTERVAL 180 SECOND)
             ORDER BY id ASC LIMIT 50'
        );
        $st->execute([':n' => $nivel, ':g' => $grado, ':desde' => $desdeId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $cambios[] = men_chat_a_json_($pdo, $fila, true, 'maestro', $yoId);
        }
    } else {
        $condAntes = $antesDe > 0 ? ' AND id < :antes' : '';
        $params = [':n' => $nivel, ':g' => $grado];
        if ($antesDe > 0) $params[':antes'] = $antesDe;
        $st = $pdo->prepare(
            'SELECT * FROM chat_grupo_mensajes
             WHERE nivel = :n AND grado = :g'
            . $condAntes .
            ' ORDER BY creado_en DESC, id DESC LIMIT 101'
        );
        $st->execute($params);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC);
        $tieneMas = count($filas) > 100;
        if ($tieneMas) array_pop($filas);
        foreach (array_reverse($filas) as $fila) {
            $lista[] = men_chat_a_json_($pdo, $fila, true, 'maestro', $yoId);
        }
    }
    $pausa = men_chat_pausa_($pdo, $nivel, $grado);
    responder_json([
        'ok' => true,
        'grupo' => ['nivel' => $nivel, 'grado' => $grado],
        'mensajes' => $lista,
        'cambios' => $cambios,
        'total' => count($lista),
        'tiene_mas' => $tieneMas,
        'antes_de' => count($lista) ? (int)$lista[0]['id'] : 0,
        'ultimo_id' => count($lista) ? (int)$lista[count($lista) - 1]['id'] : $desdeId,
        'en_linea' => men_chat_en_linea_($pdo, $nivel, $grado, 0),
        'pausado' => $pausa !== false,
        'pausa_detalle' => $pausa !== false ? $pausa : null,
    ]);
}

/* ==================== reclasificar_pendientes (POST, solo maestro) ==================== */
/* Fase 34: clasifica con Gemini los mensajes de alumno que quedaron sin
   clasificar (Gemini no estaba configurado, falló o el mensaje se envió
   antes de la Fase 29). Máximo 50 por llamada y con tope de 40 s de
   trabajo: el límite de PHP en el hosting gratis es 60 s y cada llamada
   a Gemini puede tardar varios segundos, así que se para antes de que
   el servidor corte la petición; lo que quede se clasifica pulsando el
   botón de nuevo. Los eliminados no se reclasifican (ya los vio el
   maestro). Si Gemini falla en un mensaje, ese queda pendiente y se
   sigue con el siguiente; la respuesta dice cuántos se clasificaron y
   cuántos quedan. */
if ($accion === 'reclasificar_pendientes' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $inicio = microtime(true);
    $sel = $pdo->query(
        "SELECT id, de_tipo, de_id, texto, nombre_archivo FROM mensajes
         WHERE de_tipo = 'alumno' AND clasificacion IS NULL AND eliminado_por IS NULL
         ORDER BY creado_en ASC LIMIT 50"
    );
    $pendientes = $sel->fetchAll(PDO::FETCH_ASSOC);
    $clasificados = 0;
    /* Fase 36: cuántos de los clasificados fueron moderados por
       Gemini (urgente → borrado suave + advertencia). */
    $moderados = 0;
    $upd = $pdo->prepare(
        'UPDATE mensajes SET clasificacion = :c WHERE id = :id AND clasificacion IS NULL'
    );
    foreach ($pendientes as $p) {
        /* Tope de tiempo: deja margen antes del límite de 60 s de PHP
           para devolver la respuesta en vez de morir con un 502. */
        if ((microtime(true) - $inicio) > 40) break;
        $c = men_clasificar_texto_(
            (string)$p['texto'],
            $p['nombre_archivo'] !== null ? (string)$p['nombre_archivo'] : null
        );
        if ($c === null) continue;
        /* Fase 36: el `urgente` se modera con la misma función que
           `clasificar` (etiqueta + borrado + advertencia en una
           transacción); los demás se guardan como antes. */
        if ($c === 'urgente') {
            if (men_moderar_si_grave_($pdo, $p, 'urgente')) {
                $clasificados++;
                $moderados++;
            }
            continue;
        }
        $upd->execute([':c' => $c, ':id' => (int)$p['id']]);
        if ($upd->rowCount() > 0) $clasificados++;
    }
    /* Fase 37: también los grupales sin clasificar (mismo tope de 40 s
       compartido; el `urgente` se modera con la misma función, con la
       tabla del chat). Los eliminados no se reclasifican. */
    $selChat = $pdo->query(
        "SELECT id, de_tipo, de_id, texto, nivel, grado FROM chat_grupo_mensajes
         WHERE de_tipo = 'alumno' AND clasificacion IS NULL AND eliminado_por IS NULL
         ORDER BY creado_en ASC LIMIT 50"
    );
    $pendientesChat = $selChat->fetchAll(PDO::FETCH_ASSOC);
    $updChat = $pdo->prepare(
        'UPDATE chat_grupo_mensajes SET clasificacion = :c WHERE id = :id AND clasificacion IS NULL'
    );
    foreach ($pendientesChat as $p) {
        if ((microtime(true) - $inicio) > 40) break;
        $c = men_clasificar_texto_((string)$p['texto'], null);
        if ($c === null) continue;
        if ($c === 'urgente') {
            if (men_moderar_si_grave_($pdo, $p, 'urgente', 'chat_grupo_mensajes')) {
                $clasificados++;
                $moderados++;
            }
            continue;
        }
        $updChat->execute([':c' => $c, ':id' => (int)$p['id']]);
        if ($updChat->rowCount() > 0) $clasificados++;
    }
    $restan = (int)$pdo->query(
        "SELECT COUNT(*) AS n FROM mensajes
         WHERE de_tipo = 'alumno' AND clasificacion IS NULL AND eliminado_por IS NULL"
    )->fetch(PDO::FETCH_ASSOC)['n'];
    $restan += (int)$pdo->query(
        "SELECT COUNT(*) AS n FROM chat_grupo_mensajes
         WHERE de_tipo = 'alumno' AND clasificacion IS NULL AND eliminado_por IS NULL"
    )->fetch(PDO::FETCH_ASSOC)['n'];
    responder_json([
        'ok' => true,
        'clasificados' => $clasificados,
        'moderados' => $moderados,
        'revisados' => count($pendientes) + count($pendientesChat),
        'pendientes' => $restan,
    ]);
}

/* ==================== eliminar (POST, solo maestro) ==================== */
/* Borrado suave: el mensaje se esconde para los alumnos pero la fila
   NUNCA se borra; queda en Supervisión marcada con quién y cuándo la
   eliminó. */
if ($accion === 'eliminar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $upd = $pdo->prepare(
        'UPDATE mensajes SET eliminado_por = :u, eliminado_en = NOW()
         WHERE id = :id AND eliminado_por IS NULL'
    );
    $upd->execute([':u' => $s['usuario'], ':id' => $id]);
    if ($upd->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT id FROM mensajes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            responder_error('Ese mensaje no existe.', 404);
        }
        responder_error('Ese mensaje ya estaba eliminado.', 400);
    }
    /* Fase 35b: el borrado queda en la auditoría (quién/cuándo/qué). */
    men_auditar_mensaje_($pdo, $id, 'eliminar', $s['usuario']);
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== restaurar (POST, solo maestro) ==================== */
/* Fase 35b: lo contrario del borrado suave: el mensaje vuelve a verse
   para los alumnos (eliminado_por y eliminado_en a NULL) y queda en
   la auditoría. Restaura los 7 mensajes marcados «Eliminado por
   master» a las 08:48 del 10 dic 2026 sin clic (3 de prueba y 4
   reales); la restauración real se hace en vivo tras la subida. */
if ($accion === 'restaurar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $id = (int)($datos['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $upd = $pdo->prepare(
        'UPDATE mensajes SET eliminado_por = NULL, eliminado_en = NULL
         WHERE id = :id AND eliminado_por IS NOT NULL'
    );
    $upd->execute([':id' => $id]);
    if ($upd->rowCount() === 0) {
        $stmt = $pdo->prepare('SELECT id FROM mensajes WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            responder_error('Ese mensaje no existe.', 404);
        }
        responder_error('Ese mensaje no estaba eliminado.', 400);
    }
    men_auditar_mensaje_($pdo, $id, 'restaurar', $s['usuario']);
    responder_json(['ok' => true, 'id' => $id]);
}

/* ==================== vaciar_bandeja (POST, solo maestro) ==================== */
/* Fase 38: «Vaciar bandeja» por alumno: borra de una vez su Entrada +
   sus Enviados (solo mensajes 1 a 1 donde el alumno es remitente o
   destinatario; el chat grupal vive en otra tabla y NO se toca).
   Borrado SUAVE, como `eliminar`: eliminado_por/eliminado_en, los
   mensajes quedan en Supervisión y se restauran uno por uno con
   `restaurar`. Sin confirmar=1 solo CUENTA (para la confirmación del
   frente con nombre y desglose); con confirmar=1 borra en UNA
   transacción y audita UNA entrada con el conteo en el detalle. Sin
   botón general: la acción es siempre de UN alumno. Gemini no se
   toca: los mensajes que el sistema ya había auto-eliminado no
   cuentan dos veces (el WHERE exige eliminado_por IS NULL).
   PDO nativo: ningún marcador nombrado se repite en una misma
   consulta (HY093, lección de la Fase 21); por eso el conteo son
   dos COUNT(*) separados y el UPDATE lleva :a1 y :a2. */
if ($accion === 'vaciar_bandeja' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $alumnoId = (int)($datos['alumno_id'] ?? 0);
    if ($alumnoId <= 0) responder_error('Elige un alumno.', 400);
    $alumno = men_alumno_($pdo, $alumnoId);
    if (!$alumno) responder_error('Ese alumno no existe.', 404);
    $nombre = men_nombre_alumno_($alumno);
    $cntEnv = $pdo->prepare(
        "SELECT COUNT(*) FROM mensajes
         WHERE eliminado_por IS NULL AND de_tipo = 'alumno' AND de_id = :a"
    );
    $cntEnv->execute([':a' => $alumnoId]);
    $enviados = (int)$cntEnv->fetchColumn();
    $cntRec = $pdo->prepare(
        "SELECT COUNT(*) FROM mensajes
         WHERE eliminado_por IS NULL AND para_tipo = 'alumno' AND para_id = :a"
    );
    $cntRec->execute([':a' => $alumnoId]);
    $recibidos = (int)$cntRec->fetchColumn();
    $total = $enviados + $recibidos;
    if (empty($datos['confirmar'])) {
        responder_json([
            'ok' => true, 'alumno_id' => $alumnoId, 'nombre' => $nombre,
            'enviados' => $enviados, 'recibidos' => $recibidos, 'total' => $total,
            'borrados' => 0,
        ]);
    }
    if ($total === 0) {
        responder_json([
            'ok' => true, 'alumno_id' => $alumnoId, 'nombre' => $nombre,
            'enviados' => 0, 'recibidos' => 0, 'total' => 0, 'borrados' => 0,
        ]);
    }
    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare(
            "UPDATE mensajes SET eliminado_por = :u, eliminado_en = NOW()
             WHERE eliminado_por IS NULL
               AND ((de_tipo = 'alumno' AND de_id = :a1)
                 OR (para_tipo = 'alumno' AND para_id = :a2))"
        );
        $upd->execute([':u' => $s['usuario'], ':a1' => $alumnoId, ':a2' => $alumnoId]);
        $borrados = (int)$upd->rowCount();
        men_auditar_mensaje_($pdo, null, 'vaciar_bandeja', $s['usuario'],
            'Vaciar bandeja: ' . $nombre . ' — ' . $borrados . ' mensajes (' . $enviados . ' enviados, ' . $recibidos . ' recibidos)');
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        responder_error('No se pudo vaciar la bandeja. No se borró nada; inténtalo de nuevo.', 500);
    }
    responder_json([
        'ok' => true, 'alumno_id' => $alumnoId, 'nombre' => $nombre,
        'enviados' => $enviados, 'recibidos' => $recibidos, 'total' => $total,
        'borrados' => $borrados,
    ]);
}

/* ==================== bloquear (POST, solo maestro) ==================== */
/* Fase 36: bloquea el envío de mensajes en uno de los tres niveles:
   por alumno, por grupo (nivel+grado) o general (toda la escuela).
   El desbloqueo borra la fila; la historia queda en mensajes_audit.
   Un bloqueo no borra nada ni impide recibir: el bloqueado sigue
   recibiendo mensajes (decisión de Josué 10 dic 2026). Si ya existe
   un bloqueo igual, se responde ok con ya_bloqueado (idempotente:
   doble clic o dos pestañas no duplican la fila ni la auditoría). */
if ($accion === 'bloquear' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    list($tipo, $alumnoId, $nivel, $grado, $detalle) = men_bloqueo_validar_($pdo, $datos);
    try {
        $ins = $pdo->prepare(
            'INSERT INTO mensajes_bloqueos (tipo, alumno_id, nivel, grado, creado_por)
             VALUES (:t, :a, :n, :g, :u)'
        );
        $ins->execute([
            ':t' => $tipo,
            ':a' => $tipo === 'alumno' ? $alumnoId : null,
            ':n' => $tipo === 'grupo' ? $nivel : null,
            ':g' => $tipo === 'grupo' ? $grado : null,
            ':u' => $s['usuario'],
        ]);
    } catch (Exception $e) {
        /* UNIQUE KEY: ya había un bloqueo igual. No es un error. */
        responder_json(['ok' => true, 'tipo' => $tipo, 'detalle' => $detalle, 'ya_bloqueado' => true]);
    }
    men_auditar_mensaje_($pdo, null, 'bloquear', $s['usuario'], 'Bloqueo: ' . $detalle);
    responder_json(['ok' => true, 'tipo' => $tipo, 'detalle' => $detalle, 'ya_bloqueado' => false]);
}

/* ==================== desbloquear (POST, solo maestro) ==================== */
/* Fase 36: quita un bloqueo (borra la fila de mensajes_bloqueos) y
   lo audita: la historia queda, el bloqueo no. El alumno vuelve a
   poder enviar de inmediato. */
if ($accion === 'desbloquear' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    list($tipo, $alumnoId, $nivel, $grado, $detalle) = men_bloqueo_validar_($pdo, $datos);
    if ($tipo === 'alumno') {
        $del = $pdo->prepare(
            "DELETE FROM mensajes_bloqueos WHERE tipo = 'alumno' AND alumno_id = :a"
        );
        $del->execute([':a' => $alumnoId]);
    } elseif ($tipo === 'grupo') {
        $del = $pdo->prepare(
            "DELETE FROM mensajes_bloqueos WHERE tipo = 'grupo' AND nivel = :n AND grado = :g"
        );
        $del->execute([':n' => $nivel, ':g' => $grado]);
    } else {
        $del = $pdo->prepare("DELETE FROM mensajes_bloqueos WHERE tipo = 'general'");
        $del->execute();
    }
    if ($del->rowCount() === 0) {
        responder_error('Ese bloqueo no existe.', 400);
    }
    men_auditar_mensaje_($pdo, null, 'desbloquear', $s['usuario'], 'Desbloqueo: ' . $detalle);
    responder_json(['ok' => true, 'tipo' => $tipo, 'detalle' => $detalle]);
}

/* ==================== estado_bloqueo (GET) ==================== */
/* Fase 36: ¿puede enviar el alumno de la sesión? El panel del alumno
   lo pide al abrir «Nuevo mensaje» para avisar y deshabilitar el
   redactar (la comprobación que manda es la de `enviar`, en el
   servidor). El maestro puede consultar el estado de un alumno con
   ?alumno_id=. */
if ($accion === 'estado_bloqueo' && $metodo === 'GET') {
    $s = men_sesion_($panelGet);
    if ($s['quien'] === 'alumno') {
        $alumnoId = $s['alumno_id'];
    } else {
        $alumnoId = (int)($_GET['alumno_id'] ?? 0);
        if ($alumnoId <= 0) responder_error('Elige un alumno.', 400);
    }
    $b = men_esta_bloqueado_($pdo, $alumnoId);
    responder_json([
        'ok' => true,
        'bloqueado' => $b !== false,
        'tipo' => $b ? $b['tipo'] : null,
        'detalle' => $b ? $b['detalle'] : null,
        'vacaciones' => men_vacaciones_estado_($pdo),
    ]);
}

/* vacaciones_guardar (POST, solo maestro): programa/activa/termina
   vacaciones. Auditado en mensajes_audit sin secretos. */
if ($accion === 'vacaciones_guardar' && $metodo === 'POST') {
    $datos = men_leer_json();
    $s = men_exigir_maestro_($datos['panel'] ?? $panelGet);
    $modo = (string)($datos['modo'] ?? 'guardar');
    $desde = trim((string)($datos['desde'] ?? ''));
    $hasta = trim((string)($datos['hasta'] ?? ''));
    $mensaje = trim((string)($datos['mensaje'] ?? ''));
    if ($mensaje === '') $mensaje = '¡Felices vacaciones! Nos vemos el 8 de enero';
    if (men_largo_($mensaje) > 255) responder_error('El mensaje de vacaciones es demasiado largo.', 400);
    foreach ([$desde,$hasta] as $f) {
        if ($f !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) responder_error('Fecha de vacaciones no válida.', 400);
    }
    if ($desde !== '' && $hasta !== '' && $hasta < $desde) responder_error('La fecha final no puede ser antes de la inicial.', 400);
    $activo = $modo === 'activar' ? 1 : 0;
    $apagado = $modo === 'terminar' ? 1 : 0;
    $st = $pdo->prepare(
        'INSERT INTO mensajes_vacaciones (id, activo, apagado_manual, desde, hasta, mensaje, actualizado_por)
         VALUES (1,:a,:ap,:d,:h,:m,:u)
         ON DUPLICATE KEY UPDATE activo=VALUES(activo), apagado_manual=VALUES(apagado_manual),
           desde=VALUES(desde), hasta=VALUES(hasta), mensaje=VALUES(mensaje), actualizado_por=VALUES(actualizado_por)'
    );
    $st->execute([':a'=>$activo,':ap'=>$apagado,':d'=>$desde?:null,':h'=>$hasta?:null,':m'=>$mensaje,':u'=>$s['usuario']]);
    $accionAudit = $modo === 'terminar' ? 'vacaciones_off' : 'vacaciones_on';
    men_auditar_mensaje_($pdo, null, $accionAudit, $s['usuario'],
        'Vacaciones ' . $modo . ' ' . ($desde ?: '—') . ' a ' . ($hasta ?: '—'));
    responder_json(['ok'=>true,'vacaciones'=>men_vacaciones_estado_($pdo)]);
}

/* ==================== control (GET, solo maestro) ==================== */
/* Fase 36: todo lo que necesita la pestaña «Control»: si el
   interruptor general está activo, los grupos con alumnos activos y
   si cada uno está pausado, los alumnos bloqueados por nombre y los
   últimos 20 movimientos de la auditoría de moderación (bloquear,
   desbloquear, moderar, advertir). */
if ($accion === 'control' && $metodo === 'GET') {
    $s = men_exigir_maestro_($panelGet);
    $general = (bool)$pdo->query(
        "SELECT COUNT(*) FROM mensajes_bloqueos WHERE tipo = 'general'"
    )->fetchColumn();
    $grupos = [];
    foreach ($pdo->query(
        "SELECT nivel, grado, COUNT(*) AS total FROM alumnos WHERE activo = 1 GROUP BY nivel, grado ORDER BY nivel, grado"
    )->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $st = $pdo->prepare(
            "SELECT id FROM mensajes_bloqueos WHERE tipo = 'grupo' AND nivel = :n AND grado = :g LIMIT 1"
        );
        $st->execute([':n' => (string)$g['nivel'], ':g' => (string)$g['grado']]);
        $grupos[] = [
            'nivel' => (string)$g['nivel'],
            'grado' => (string)$g['grado'],
            'alumnos' => (int)$g['total'],
            'bloqueado' => (bool)$st->fetch(PDO::FETCH_ASSOC),
        ];
    }
    $alumnos = [];
    foreach ($pdo->query(
        "SELECT alumno_id FROM mensajes_bloqueos WHERE tipo = 'alumno' ORDER BY creado_en DESC"
    )->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $st = $pdo->prepare(
            'SELECT nombre, apellidos, nivel, grado FROM alumnos WHERE id = :id LIMIT 1'
        );
        $st->execute([':id' => (int)$b['alumno_id']]);
        $al = $st->fetch(PDO::FETCH_ASSOC);
        $alumnos[] = [
            'id' => (int)$b['alumno_id'],
            'nombre' => $al ? men_nombre_alumno_($al) : 'Alumno #' . (int)$b['alumno_id'],
            'grupo' => $al ? ((string)$al['nivel'] . ' ' . (string)$al['grado']) : '',
        ];
    }
    $historial = [];
    foreach ($pdo->query(
        "SELECT id, mensaje_id, accion, usuario, detalle, creado_en FROM mensajes_audit
         WHERE accion IN ('bloquear', 'desbloquear', 'moderar', 'advertir', 'vacaciones_on', 'vacaciones_off')
         ORDER BY creado_en DESC, id DESC LIMIT 20"
    )->fetchAll(PDO::FETCH_ASSOC) as $h) {
        $historial[] = [
            'id' => (int)$h['id'],
            'mensaje_id' => $h['mensaje_id'] !== null ? (int)$h['mensaje_id'] : null,
            'accion' => (string)$h['accion'],
            'usuario' => $h['usuario'] !== null ? (string)$h['usuario'] : null,
            'detalle' => $h['detalle'] !== null ? (string)$h['detalle'] : null,
            'creado_en' => (string)$h['creado_en'],
        ];
    }
    responder_json([
        'ok' => true,
        'general' => $general,
        'grupos' => $grupos,
        'alumnos' => $alumnos,
        'historial' => $historial,
        'vacaciones' => men_vacaciones_estado_($pdo),
    ]);
}

/* ==================== resumen_alumnos (GET, solo maestro) ==================== */
/* Fase 34: la pestaña «Por alumno» — un renglón por alumno con actividad
   (al menos un mensaje enviado o recibido): cuántos envió, cuántos
   recibió, cuántos le marcó Gemini como revisar o urgente, cuántos
   siguen sin clasificar, cuándo envió el último y a quiénes escribe
   más (3 destinatarios con conteo). Solo alumnos activos; los de baja
   conservan su historia en Supervisión pero ya no salen aquí. Los
   mensajes del maestro cuentan como recibidos para el alumno, nunca
   como enviados ni como sin clasificar (no se clasifican). */
if ($accion === 'resumen_alumnos' && $metodo === 'GET') {
    $s = men_exigir_maestro_($panelGet);
    $filas = $pdo->query(
        "SELECT a.id, a.nombre, a.apellidos, a.nivel, a.grado,
            SUM(CASE WHEN m.de_tipo = 'alumno' AND m.de_id = a.id THEN 1 ELSE 0 END) AS enviados,
            SUM(CASE WHEN m.para_tipo = 'alumno' AND m.para_id = a.id THEN 1 ELSE 0 END) AS recibidos,
            SUM(CASE WHEN m.de_tipo = 'alumno' AND m.de_id = a.id AND m.clasificacion = 'revisar' THEN 1 ELSE 0 END) AS revisar,
            SUM(CASE WHEN m.de_tipo = 'alumno' AND m.de_id = a.id AND m.clasificacion = 'urgente' THEN 1 ELSE 0 END) AS urgente,
            SUM(CASE WHEN m.de_tipo = 'alumno' AND m.de_id = a.id AND m.clasificacion IS NULL THEN 1 ELSE 0 END) AS sin_clasificar,
            /* Fase 36: cuántos mensajes le auto-eliminó Gemini. */
            SUM(CASE WHEN m.de_tipo = 'alumno' AND m.de_id = a.id AND m.eliminado_por = 'sistema' THEN 1 ELSE 0 END) AS moderados,
            MAX(CASE WHEN m.de_tipo = 'alumno' AND m.de_id = a.id THEN m.creado_en END) AS ultimo_envio
         FROM alumnos a
         LEFT JOIN mensajes m
           ON (m.de_tipo = 'alumno' AND m.de_id = a.id)
           OR (m.para_tipo = 'alumno' AND m.para_id = a.id)
         WHERE a.activo = 1
         GROUP BY a.id, a.nombre, a.apellidos, a.nivel, a.grado
         HAVING enviados + recibidos > 0
         ORDER BY a.apellidos, a.nombre"
    )->fetchAll(PDO::FETCH_ASSOC);
    /* Fase 36: el estado de bloqueo de cada alumno (directo, de su
       grupo o general). Se resuelve una sola vez por nivel, no por
       alumno, para no hacer N consultas. */
    $bloqueoGeneral = (bool)$pdo->query(
        "SELECT COUNT(*) FROM mensajes_bloqueos WHERE tipo = 'general'"
    )->fetchColumn();
    $gruposBloqueados = [];
    foreach ($pdo->query(
        "SELECT nivel, grado FROM mensajes_bloqueos WHERE tipo = 'grupo'"
    )->fetchAll(PDO::FETCH_ASSOC) as $gb) {
        $gruposBloqueados[(string)$gb['nivel'] . '|' . (string)$gb['grado']] = true;
    }
    $alumnosBloqueados = [];
    foreach ($pdo->query(
        "SELECT alumno_id FROM mensajes_bloqueos WHERE tipo = 'alumno'"
    )->fetchAll(PDO::FETCH_ASSOC) as $ab) {
        $alumnosBloqueados[(int)$ab['alumno_id']] = true;
    }
    /* Destinatarios con conteo: a quién escribe más cada alumno. El
       nombre no vive en el mensaje, se resuelve del roster o de
       usuarios como en men_a_json_. */
    $dest = $pdo->query(
        "SELECT de_id, para_tipo, para_id, COUNT(*) AS total FROM mensajes
         WHERE de_tipo = 'alumno' GROUP BY de_id, para_tipo, para_id"
    )->fetchAll(PDO::FETCH_ASSOC);
    $porAlumno = [];
    foreach ($dest as $d) {
        if ($d['para_tipo'] === 'alumno') {
            $p = men_alumno_($pdo, (int)$d['para_id']);
            $nombre = $p ? men_nombre_alumno_($p) : 'Alumno';
        } else {
            $nombre = men_nombre_maestro_($pdo, (int)$d['para_id']);
        }
        $porAlumno[(int)$d['de_id']][] = [
            'nombre' => $nombre, 'total' => (int)$d['total'],
        ];
    }
    foreach ($porAlumno as $id => $lista) {
        usort($lista, function ($a, $b) { return $b['total'] - $a['total']; });
        $porAlumno[$id] = array_slice($lista, 0, 3);
    }
    $alumnos = [];
    foreach ($filas as $f) {
        $id = (int)$f['id'];
        /* Fase 36: el nivel de bloqueo que le aplica (el más
           específico manda en lo que ve el maestro). */
        $bloqueoTipo = null;
        if (isset($alumnosBloqueados[$id])) $bloqueoTipo = 'alumno';
        elseif (isset($gruposBloqueados[(string)$f['nivel'] . '|' . (string)$f['grado']])) $bloqueoTipo = 'grupo';
        elseif ($bloqueoGeneral) $bloqueoTipo = 'general';
        $alumnos[] = [
            'id' => $id,
            'nombre' => men_nombre_alumno_($f),
            'grupo' => (string)$f['nivel'] . ' ' . (string)$f['grado'],
            'enviados' => (int)$f['enviados'],
            'recibidos' => (int)$f['recibidos'],
            'revisar' => (int)$f['revisar'],
            'urgente' => (int)$f['urgente'],
            'sin_clasificar' => (int)$f['sin_clasificar'],
            'moderados' => (int)$f['moderados'],
            'bloqueado' => $bloqueoTipo !== null,
            'bloqueo_tipo' => $bloqueoTipo,
            'ultimo_envio' => $f['ultimo_envio'] !== null ? (string)$f['ultimo_envio'] : null,
            'destinatarios' => $porAlumno[$id] ?? [],
        ];
    }
    responder_json(['ok' => true, 'alumnos' => $alumnos, 'total' => count($alumnos)]);
}

/* ==================== supervision (GET, solo maestro) ==================== */
/* TODOS los mensajes entre alumnos (de alumno a alumno), incluidos los
   eliminados (que salen marcados). Filtros: nivel, grado, alumno (id
   del alumno, como remitente o destinatario), desde/hasta (AAAA-MM-DD),
   q (texto) y solo_marcados=1 (clasificacion revisar o urgente).
   Fase 34: incluir_maestro=1 trae también los mensajes del maestro
   (como remitente o destinatario) y la respuesta trae contadores de
   los mensajes mostrados: urgentes, revisar y sin clasificar. */
if ($accion === 'supervision' && $metodo === 'GET') {
    $s = men_exigir_maestro_($panelGet);
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    $alumnoId = (int)($_GET['alumno'] ?? 0);
    $desde = trim((string)($_GET['desde'] ?? ''));
    $hasta = trim((string)($_GET['hasta'] ?? ''));
    $q = trim((string)($_GET['q'] ?? ''));
    $soloMarcados = ($_GET['solo_marcados'] ?? '') === '1';
    /* Fase 36: filtro «Moderación»: solo los automáticos (borrados
       por `sistema`) o solo los manuales (borrados por un maestro). */
    $moderados = trim((string)($_GET['moderados'] ?? ''));
    /* Fase 37: filtro «Tipo»: solo chat grupal o solo mensajes 1 a 1.
       Sin filtro ('' o 'todos'), Supervisión mezcla ambos. */
    $tipo = trim((string)($_GET['tipo'] ?? ''));
    /* Fase 34: sin incluir_maestro solo se ven mensajes entre alumnos;
       con incluir_maestro=1 se ven todos (los del maestro también). */
    $incluirMaestro = ($_GET['incluir_maestro'] ?? '') === '1';
    $cond = $incluirMaestro ? [] : ["de_tipo = 'alumno'", "para_tipo = 'alumno'"];
    $params = [];
    if ($alumnoId > 0) {
        /* Un marcador nombrado no se puede repetir con PDO nativo
           (Fase 21b, HY093): el mismo id se liga con dos nombres. */
        $cond[] = '(de_id = :a1 OR para_id = :a2)';
        $params[':a1'] = $alumnoId;
        $params[':a2'] = $alumnoId;
    }
    if ($desde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
        $cond[] = 'DATE(creado_en) >= :desde';
        $params[':desde'] = $desde;
    }
    if ($hasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
        $cond[] = 'DATE(creado_en) <= :hasta';
        $params[':hasta'] = $hasta;
    }
    if ($q !== '') {
        $cond[] = 'texto LIKE :q';
        $params[':q'] = '%' . $q . '%';
    }
    if ($soloMarcados) {
        $cond[] = "clasificacion IN ('revisar', 'urgente')";
    }
    if ($moderados === 'automaticos') {
        $cond[] = "eliminado_por = 'sistema'";
    } elseif ($moderados === 'manuales') {
        $cond[] = "eliminado_por IS NOT NULL AND eliminado_por <> 'sistema'";
    }
    $lista = [];
    if ($tipo !== 'grupal') {
        $sql = 'SELECT * FROM mensajes'
            . (count($cond) ? ' WHERE ' . implode(' AND ', $cond) : '')
            . ' ORDER BY creado_en DESC, id DESC LIMIT 200';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            /* Filtro por grupo: el grupo vive en el roster, no en el
               mensaje, así que se aplica aquí y no en el SQL. */
            if ($nivel !== '' || $grado !== '') {
                /* Solo el lado alumno tiene grupo: el id de un maestro
                   podría coincidir con el de un alumno del roster. */
                $de = $fila['de_tipo'] === 'alumno' ? men_alumno_($pdo, (int)$fila['de_id']) : null;
                $para = $fila['para_tipo'] === 'alumno' ? men_alumno_($pdo, (int)$fila['para_id']) : null;
                $enGrupo = function ($a) use ($nivel, $grado) {
                    if ($a === null) return false;
                    if ($nivel !== '' && (string)$a['nivel'] !== $nivel) return false;
                    if ($grado !== '' && (string)$a['grado'] !== $grado) return false;
                    return true;
                };
                if (!$enGrupo($de) && !$enGrupo($para)) continue;
            }
            $lista[] = men_a_json_($pdo, $fila, true);
        }
    }
    if ($tipo !== 'individual') {
        /* Fase 37: los mensajes del chat grupal se mezclan en la
           lista con tipo='grupal' y para_nombre='Chat grupal · Nivel
           Grado'. El grupo vive EN el mensaje, así que nivel/grado
           se filtran en SQL. Sin incluir_maestro se excluyen también
           los del maestro en el chat, igual que en el 1 a 1. Los
           marcadores llevan prefijo g para no repetir los del 1 a 1
           (Fase 21b, HY093). */
        $condG = $incluirMaestro ? [] : ["de_tipo = 'alumno'"];
        $paramsG = [];
        if ($alumnoId > 0) {
            $condG[] = "de_tipo = 'alumno' AND de_id = :gag";
            $paramsG[':gag'] = $alumnoId;
        }
        if ($nivel !== '') {
            $condG[] = 'nivel = :gnivel';
            $paramsG[':gnivel'] = $nivel;
        }
        if ($grado !== '') {
            $condG[] = 'grado = :ggrado';
            $paramsG[':ggrado'] = $grado;
        }
        if ($desde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $condG[] = 'DATE(creado_en) >= :gdesde';
            $paramsG[':gdesde'] = $desde;
        }
        if ($hasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $condG[] = 'DATE(creado_en) <= :ghasta';
            $paramsG[':ghasta'] = $hasta;
        }
        if ($q !== '') {
            $condG[] = 'texto LIKE :gq';
            $paramsG[':gq'] = '%' . $q . '%';
        }
        if ($soloMarcados) {
            $condG[] = "clasificacion IN ('revisar', 'urgente')";
        }
        if ($moderados === 'automaticos') {
            $condG[] = "eliminado_por = 'sistema'";
        } elseif ($moderados === 'manuales') {
            $condG[] = "eliminado_por IS NOT NULL AND eliminado_por <> 'sistema'";
        }
        $sqlG = 'SELECT * FROM chat_grupo_mensajes'
            . (count($condG) ? ' WHERE ' . implode(' AND ', $condG) : '')
            . ' ORDER BY creado_en DESC, id DESC LIMIT 200';
        $stmtG = $pdo->prepare($sqlG);
        $stmtG->execute($paramsG);
        foreach ($stmtG->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $lista[] = men_chat_a_json_($pdo, $fila, true);
        }
        /* Las dos series (mensajes y chat) tienen ids distintos: la
           mezcla se ordena por fecha y, a igualdad de fecha, por id;
           los grupales van después de un 1 a 1 del mismo instante. */
        usort($lista, function ($a, $b) {
            $ca = strcmp((string)$a['creado_en'], (string)$b['creado_en']);
            if ($ca !== 0) return -$ca;
            if ((int)$a['id'] !== (int)$b['id']) return (int)$b['id'] - (int)$a['id'];
            return strcmp((string)$a['tipo'], (string)$b['tipo']);
        });
        $lista = array_slice($lista, 0, 200);
    }
    /* Fase 34: contadores de los mensajes mostrados (máximo 200, los
       más recientes). Solo los mensajes de alumno pueden estar
       clasificados; los del maestro nunca se clasifican, así que no
       cuentan como «sin clasificar». */
    $contadores = ['urgentes' => 0, 'revisar' => 0, 'sin_clasificar' => 0, 'alertas' => 0, 'automaticos' => 0];
    foreach ($lista as $m) {
        if ($m['clasificacion'] === 'urgente') $contadores['urgentes']++;
        elseif ($m['clasificacion'] === 'revisar') $contadores['revisar']++;
        elseif ($m['de_tipo'] === 'alumno' && $m['clasificacion'] === null) $contadores['sin_clasificar']++;
        /* Fase 36: las alertas de autolesión y los auto-eliminados
           por Gemini, de los mostrados (como los demás contadores). */
        if ($m['clasificacion'] === 'alerta') $contadores['alertas']++;
        if ($m['eliminado_por'] === 'sistema') $contadores['automaticos']++;
    }
    responder_json(['mensajes' => $lista, 'total' => count($lista), 'contadores' => $contadores]);
}

/* ==================== notificaciones (GET) ==================== */
/* Fase 39: avisos de tareas (decisión 8). Al maestro: entregas nuevas
   y comentarios nuevos del alumno (visto_maestro=0); al alumno: su
   entrega calificada, devuelta o con comentario nuevo del maestro
   (visto_alumno=0). COUNT(*) exacto + lista con tope 25, como los
   demás grupos. try/catch: si las tablas de tareas aún no existen,
   la campana sigue funcionando sin este grupo. */
/* Contador de no leídos + lista de avisos para la campana. El alumno ve
   sus mensajes recibidos sin leer. El maestro ve sus mensajes sin leer
   MÁS los urgentes de Gemini entre alumnos (no eliminados y de los
   últimos 7 días: un urgente deja de contar como nuevo a la semana,
   pero sigue visible en Supervisión con el filtro «solo marcados»).
   Fase 35 (10 dic 2026): el distintivo, la lista y Supervisión no
   coincidían (distintivo 10, lista 11 avisos, Revisar: 13, verificado
   en vivo 10 dic 2026). Causa: las tres consultas de la lista tenían
   LIMIT 10, pero el distintivo sumaba count() de lo traído (también
   limitado a 10). Ahora los topes de urgentes y «revisar» son 25 y el
   distintivo suma los conteos EXACTOS (COUNT(*) sin límite), así que
   distintivo y lista dicen lo mismo hasta 25; si hay más, el pie del
   desplegable (js/app-mensajes.js) lleva a Supervisión con el total.
   Los mensajes propios sin leer se quedan en 10 (se leen en
   Recibidos).
   Fase 35b (10 dic 2026): la 35 no cerró la coherencia: en vivo el
   distintivo marcó 7, la lista 8 avisos y Supervisión Revisar: 13.
   Causa restante: la lista de mensajes propios traía los 10 más
   recientes LEÍDOS Y SIN LEER, mientras el distintivo contaba solo
   los sin leer; y el pie solo aparecía si la lista estaba recortada.
   Ahora distintivo, lista y pie salen del MISMO predicado: propios
   sin leer (COUNT(*) exacto = lista con leido=0, tope 25) + urgentes
   y «revisar» de 7 días no eliminados (COUNT(*) exacto = lista, tope
   25). El pie siempre dice «Ver los N avisos en Supervisión» con N
   = distintivo. Supervisión seguirá diciendo otro número con motivo:
   sus contadores son de los mensajes MOSTRADOS (máximo 200, todo el
   historial, incluidos los eliminados), no de los pendientes de 7
   días de la campana. */
if ($accion === 'notificaciones' && $metodo === 'GET') {
    $s = men_sesion_($panelGet);
    $esMaestro = $s['quien'] === 'maestro';
    if ($esMaestro) {
        $yoTipo = 'maestro';
        $yoId = men_maestro_id_($pdo, $s['usuario']);
    } else {
        $yoTipo = 'alumno';
        $yoId = $s['alumno_id'];
    }
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS n FROM mensajes
         WHERE para_tipo = :t AND para_id = :id AND leido = 0 AND eliminado_por IS NULL'
    );
    $stmt->execute([':t' => $yoTipo, ':id' => $yoId]);
    $noLeidos = (int)$stmt->fetch(PDO::FETCH_ASSOC)['n'];
    /* Fase 37: los no leídos 1 a 1 por separado (el contador de la
       carpeta Entrada del correo del alumno no cuenta el chat). */
    $noLeidosEntrada = $noLeidos;
    $avisos = [];
    /* Fase 35b: la lista propia es SOLO sin leer, con el mismo WHERE
       que el conteo de arriba (antes traía los 10 más recientes,
       leídos y sin leer, y el distintivo contaba solo los sin leer:
       por eso la lista decía 8 con distintivo 7). Tope 25, como
       urgentes y «revisar». Los leídos se ven en Recibidos. */
    $stmt = $pdo->prepare(
        'SELECT * FROM mensajes
         WHERE para_tipo = :t AND para_id = :id AND leido = 0 AND eliminado_por IS NULL
         ORDER BY creado_en DESC, id DESC LIMIT 25'
    );
    $stmt->execute([':t' => $yoTipo, ':id' => $yoId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
        $j = men_a_json_($pdo, $fila, $esMaestro);
        $avisos[] = [
            'id' => $j['id'],
            'tipo' => 'mensaje',
            'tipo_mensaje' => 'individual',
            'de_nombre' => $j['de_nombre'],
            'de_foto' => $j['de_foto'],
            'texto_corto' => men_corto_((string)$fila['texto'], 80),
            'creado_en' => $j['creado_en'],
            'leido' => $j['leido'],
        ];
    }
    /* Fase 37: campana del alumno por mensaje del chat (decisión 7).
       Nuevos = del grupo, no eliminados, creados después de la última
       vista del chat (chat_visto_en) y no escritos por el alumno. Sin
       chat_visto_en (nunca lo abrió), no hay nuevos: la campana no
       avisa de golpe al entrar por primera vez. Hasta 2 avisos (el
       resto solo suma al conteo): tocar uno abre el chat. */
    if (!$esMaestro) {
        $vistos = $pdo->prepare(
            'SELECT chat_visto_en FROM presencia_alumnos WHERE alumno_id = :a LIMIT 1'
        );
        $vistos->execute([':a' => $yoId]);
        $visto = $vistos->fetch(PDO::FETCH_ASSOC);
        if ($visto && $visto['chat_visto_en'] !== null) {
            $cnt = $pdo->prepare(
                'SELECT COUNT(*) FROM chat_grupo_mensajes
                 WHERE nivel = :n AND grado = :g AND eliminado_por IS NULL
                 AND creado_en > :v
                 AND NOT (de_tipo = :t AND de_id = :a)'
            );
            $cnt->execute([
                ':n' => (string)$s['nivel'], ':g' => (string)$s['grado'],
                ':v' => $visto['chat_visto_en'], ':t' => 'alumno', ':a' => $yoId,
            ]);
            $nuevosChat = (int)$cnt->fetchColumn();
            if ($nuevosChat > 0) {
                $noLeidos += $nuevosChat;
                $lst = $pdo->prepare(
                    'SELECT * FROM chat_grupo_mensajes
                     WHERE nivel = :n AND grado = :g AND eliminado_por IS NULL
                     AND creado_en > :v
                     AND NOT (de_tipo = :t AND de_id = :a)
                     ORDER BY creado_en DESC, id DESC LIMIT 2'
                );
                $lst->execute([
                    ':n' => (string)$s['nivel'], ':g' => (string)$s['grado'],
                    ':v' => $visto['chat_visto_en'], ':t' => 'alumno', ':a' => $yoId,
                ]);
                foreach ($lst->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                    $j = men_chat_a_json_($pdo, $fila, false);
                    $avisos[] = [
                        'id' => $j['id'],
                        'tipo' => 'chat_grupal',
                        'tipo_mensaje' => 'grupal',
                        'de_nombre' => $j['de_nombre'],
                        'de_foto' => $j['de_foto'],
                        'texto_corto' => men_corto_((string)$fila['texto'], 80),
                        'creado_en' => $j['creado_en'],
                        'leido' => false,
                    ];
                }
            }
        }
    }
    /* Fase 34: cuántos «revisar» de los últimos 7 días hay (solo
       maestro; para el alumno siempre es 0). Fase 36: además las
       «alerta» de autolesión y los «moderado» (auto-eliminados por
       Gemini), con el mismo patrón: COUNT(*) exacto + lista con
       tope 25, y el distintivo suma los conteos exactos. */
    $revisar = 0;
    $urgentes = 0;
    $alerta = 0;
    $moderado = 0;
    if ($esMaestro) {
        /* Urgentes entre alumnos: se suman al contador y salen
           destacados al inicio de la lista. */
        $urgentes = (int)$pdo->query(
            "SELECT COUNT(*) FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'urgente' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->fetchColumn();
        $urg = $pdo->query(
            "SELECT * FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'urgente' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY creado_en DESC, id DESC LIMIT 25"
        )->fetchAll(PDO::FETCH_ASSOC);
        $noLeidos += $urgentes;
        $avisosUrg = [];
        foreach ($urg as $fila) {
            $j = men_a_json_($pdo, $fila, true);
            $avisosUrg[] = [
                'id' => $j['id'],
                'tipo' => 'urgente',
                'tipo_mensaje' => 'individual',
                'de_nombre' => $j['de_nombre'],
                'de_foto' => $j['de_foto'],
                'texto_corto' => men_corto_((string)$fila['texto'], 80),
                'creado_en' => $j['creado_en'],
                'leido' => false,
            ];
        }
        $avisos = array_merge($avisosUrg, $avisos);
        /* Fase 36: las «alerta» de autolesión van PRIMERAS (lo más
           urgente: el maestro actúa en persona) y los «moderado»
           después (mensajes que Gemini auto-eliminó y que el maestro
           revisa o restaura en Supervisión). Los dos son de los
           últimos 7 días y no eliminados por el maestro: un moderado
           ya está borrado por `sistema`, así que no entra en el grupo
           de urgentes de arriba (que pide eliminado_por IS NULL). */
        $alerta = (int)$pdo->query(
            "SELECT COUNT(*) FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'alerta' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->fetchColumn();
        $ale = $pdo->query(
            "SELECT * FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'alerta' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY creado_en DESC, id DESC LIMIT 25"
        )->fetchAll(PDO::FETCH_ASSOC);
        $noLeidos += $alerta;
        $avisosAlerta = [];
        foreach ($ale as $fila) {
            $j = men_a_json_($pdo, $fila, true);
            $avisosAlerta[] = [
                'id' => $j['id'],
                'tipo' => 'alerta',
                'tipo_mensaje' => 'individual',
                'de_nombre' => $j['de_nombre'],
                'de_foto' => $j['de_foto'],
                'texto_corto' => men_corto_((string)$fila['texto'], 80),
                'creado_en' => $j['creado_en'],
                'leido' => false,
            ];
        }
        /* Fase 37: las alertas del chat grupal también avisan al
           maestro (una alerta en el chat es igual de urgente que en
           el 1 a 1; el mensaje queda en el chat y en Supervisión con
           tipo='grupal', y tocar el aviso abre el hilo del grupo). */
        $alertaG = (int)$pdo->query(
            "SELECT COUNT(*) FROM chat_grupo_mensajes
             WHERE de_tipo = 'alumno'
             AND clasificacion = 'alerta' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->fetchColumn();
        $aleG = $pdo->query(
            "SELECT * FROM chat_grupo_mensajes
             WHERE de_tipo = 'alumno'
             AND clasificacion = 'alerta' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY creado_en DESC, id DESC LIMIT 25"
        )->fetchAll(PDO::FETCH_ASSOC);
        $alerta += $alertaG;
        $noLeidos += $alertaG;
        foreach ($aleG as $fila) {
            $j = men_chat_a_json_($pdo, $fila, true);
            $avisosAlerta[] = [
                'id' => $j['id'],
                'tipo' => 'alerta',
                'tipo_mensaje' => 'grupal',
                'de_nombre' => $j['de_nombre'],
                'de_foto' => $j['de_foto'],
                'texto_corto' => men_corto_((string)$fila['texto'], 80),
                'creado_en' => $j['creado_en'],
                'leido' => false,
            ];
        }
        $moderado = (int)$pdo->query(
            "SELECT COUNT(*) FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'urgente' AND eliminado_por = 'sistema'
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->fetchColumn();
        $mod = $pdo->query(
            "SELECT * FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'urgente' AND eliminado_por = 'sistema'
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY creado_en DESC, id DESC LIMIT 25"
        )->fetchAll(PDO::FETCH_ASSOC);
        $noLeidos += $moderado;
        $avisosMod = [];
        foreach ($mod as $fila) {
            $j = men_a_json_($pdo, $fila, true);
            $avisosMod[] = [
                'id' => $j['id'],
                'tipo' => 'moderado',
                'tipo_mensaje' => 'individual',
                'de_nombre' => $j['de_nombre'],
                'de_foto' => $j['de_foto'],
                'texto_corto' => men_corto_((string)$fila['texto'], 80),
                'creado_en' => $j['creado_en'],
                'leido' => false,
            ];
        }
        /* Fase 37: los moderados del chat grupal también salen en la
           campana del maestro (revisarlos o restaurarlos en
           Supervisión, con el filtro «Tipo» en «Solo chat grupal»). */
        $moderadoG = (int)$pdo->query(
            "SELECT COUNT(*) FROM chat_grupo_mensajes
             WHERE de_tipo = 'alumno'
             AND clasificacion = 'urgente' AND eliminado_por = 'sistema'
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->fetchColumn();
        $modG = $pdo->query(
            "SELECT * FROM chat_grupo_mensajes
             WHERE de_tipo = 'alumno'
             AND clasificacion = 'urgente' AND eliminado_por = 'sistema'
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY creado_en DESC, id DESC LIMIT 25"
        )->fetchAll(PDO::FETCH_ASSOC);
        $moderado += $moderadoG;
        $noLeidos += $moderadoG;
        foreach ($modG as $fila) {
            $j = men_chat_a_json_($pdo, $fila, true);
            $avisosMod[] = [
                'id' => $j['id'],
                'tipo' => 'moderado',
                'tipo_mensaje' => 'grupal',
                'de_nombre' => $j['de_nombre'],
                'de_foto' => $j['de_foto'],
                'texto_corto' => men_corto_((string)$fila['texto'], 80),
                'creado_en' => $j['creado_en'],
                'leido' => false,
            ];
        }
        $avisos = array_merge($avisosAlerta, $avisosMod, $avisos);
        /* Fase 34: los «revisar» de los últimos 7 días también suman
           al contador y salen en la lista, después de los urgentes.
           Son mensajes entre alumnos que Gemini marcó para revisar
           (malas palabras, obscenidades, agresiones leves): el maestro
           los abre desde aquí y van a Supervisión, igual que los
           urgentes. */
        $rev = $pdo->query(
            "SELECT * FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'revisar' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY creado_en DESC, id DESC LIMIT 25"
        )->fetchAll(PDO::FETCH_ASSOC);
        /* Fase 35: el conteo es exacto (COUNT(*), sin el límite de la
           lista), para que el distintivo no se quede en 10 cuando hay
           más «revisar». */
        $revisar = (int)$pdo->query(
            "SELECT COUNT(*) FROM mensajes
             WHERE de_tipo = 'alumno' AND para_tipo = 'alumno'
             AND clasificacion = 'revisar' AND eliminado_por IS NULL
             AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->fetchColumn();
        $noLeidos += $revisar;
        $avisosRev = [];
        foreach ($rev as $fila) {
            $j = men_a_json_($pdo, $fila, true);
            $avisosRev[] = [
                'id' => $j['id'],
                'tipo' => 'revisar',
                'tipo_mensaje' => 'individual',
                'de_nombre' => $j['de_nombre'],
                'de_foto' => $j['de_foto'],
                'texto_corto' => men_corto_((string)$fila['texto'], 80),
                'creado_en' => $j['creado_en'],
                'leido' => false,
            ];
        }
        $avisos = array_merge($avisos, $avisosRev);
    }
    /* Fase 39: avisos de tareas (decisión 8). Al maestro: entregas
       nuevas (estado 'entregada' y visto_maestro=0) y comentarios
       nuevos del alumno sobre una entrega (visto_maestro=0). Al
       alumno: su entrega calificada, devuelta o con comentario nuevo
       del maestro (visto_alumno=0). Mismo patrón: COUNT(*) exacto +
       lista con tope 25, y el distintivo suma el conteo exacto.
       try/catch: si las tablas de tareas aún no existen (antes de
       subir la 39), la campana sigue funcionando sin este grupo. */
    $tareas = 0;
    try {
        if ($esMaestro) {
            $tareas = (int)$pdo->query(
                "SELECT COUNT(*) FROM tareas_entregas e
                 WHERE e.visto_maestro = 0
                 AND (e.estado = 'entregada'
                      OR EXISTS (SELECT 1 FROM tareas_comentarios c
                                 WHERE c.entrega_id = e.id
                                 AND c.autor_tipo = 'alumno'
                                 AND c.eliminado_por IS NULL))"
            )->fetchColumn();
            if ($tareas > 0) {
                $noLeidos += $tareas;
                $lstT = $pdo->query(
                    "SELECT e.*, t.titulo,
                     (SELECT MAX(c.creado_en) FROM tareas_comentarios c
                      WHERE c.entrega_id = e.id AND c.autor_tipo = 'alumno'
                      AND c.eliminado_por IS NULL) AS ultimo_comentario
                     FROM tareas_entregas e
                     JOIN tareas t ON t.id = e.tarea_id
                     WHERE e.visto_maestro = 0
                     AND (e.estado = 'entregada'
                          OR EXISTS (SELECT 1 FROM tareas_comentarios c2
                                     WHERE c2.entrega_id = e.id
                                     AND c2.autor_tipo = 'alumno'
                                     AND c2.eliminado_por IS NULL))
                     ORDER BY e.entregado_en DESC, e.id DESC LIMIT 25"
                )->fetchAll(PDO::FETCH_ASSOC);
                foreach ($lstT as $fila) {
                    $stA = $pdo->prepare(
                        'SELECT nombre, apellidos FROM alumnos WHERE id = :id LIMIT 1'
                    );
                    $stA->execute([':id' => (int)$fila['alumno_id']]);
                    $al = $stA->fetch(PDO::FETCH_ASSOC);
                    $nombreA = $al ? men_nombre_alumno_($al) : 'Alumno';
                    $esComentario = !empty($fila['ultimo_comentario'])
                        && strtotime((string)$fila['ultimo_comentario'])
                            > strtotime((string)$fila['entregado_en']);
                    $textoCorto = ($esComentario ? 'Comentó en: ' : 'Entregó: ')
                        . (string)$fila['titulo'];
                    if ((string)($fila['clasificacion'] ?? '') === 'alerta') {
                        $textoCorto .= ' · Alerta';
                    }
                    $avisos[] = [
                        'id' => (int)$fila['id'],
                        'tipo' => 'tarea_entrega',
                        'tipo_mensaje' => 'individual',
                        'de_nombre' => $nombreA,
                        'de_foto' => null,
                        'texto_corto' => men_corto_($textoCorto, 80),
                        'creado_en' => $esComentario
                            ? (string)$fila['ultimo_comentario']
                            : (string)$fila['entregado_en'],
                        'leido' => false,
                        'tarea_id' => (int)$fila['tarea_id'],
                        'entrega_id' => (int)$fila['id'],
                    ];
                }
            }
        } else {
            $cntT = $pdo->prepare(
                "SELECT COUNT(*) FROM tareas_entregas e
                 WHERE e.alumno_id = :a AND e.visto_alumno = 0
                 AND (e.estado IN ('calificada', 'devuelta')
                      OR EXISTS (SELECT 1 FROM tareas_comentarios c
                                 WHERE c.entrega_id = e.id
                                 AND c.autor_tipo = 'maestro'))"
            );
            $cntT->execute([':a' => $yoId]);
            $tareas = (int)$cntT->fetchColumn();
            if ($tareas > 0) {
                $noLeidos += $tareas;
                $lstT = $pdo->prepare(
                    "SELECT e.*, t.titulo,
                     (SELECT MAX(c.creado_en) FROM tareas_comentarios c
                      WHERE c.entrega_id = e.id
                      AND c.autor_tipo = 'maestro') AS ultimo_comentario
                     FROM tareas_entregas e
                     JOIN tareas t ON t.id = e.tarea_id
                     WHERE e.alumno_id = :a AND e.visto_alumno = 0
                     AND (e.estado IN ('calificada', 'devuelta')
                          OR EXISTS (SELECT 1 FROM tareas_comentarios c2
                                     WHERE c2.entrega_id = e.id
                                     AND c2.autor_tipo = 'maestro'))
                     ORDER BY e.actualizado_en DESC, e.id DESC LIMIT 25"
                );
                $lstT->execute([':a' => $yoId]);
                foreach ($lstT->fetchAll(PDO::FETCH_ASSOC) as $fila) {
                    $esComentario = !empty($fila['ultimo_comentario'])
                        && strtotime((string)$fila['ultimo_comentario'])
                            >= strtotime((string)$fila['actualizado_en']) - 2;
                    /* Fase 39c: si la entrega ya tiene nota (o fue
                       devuelta), eso manda en la etiqueta aunque
                       también haya comentario nuevo del maestro; un
                       solo renglón por entrega no debe esconder la
                       calificación detrás del comentario. */
                    if ((string)$fila['estado'] === 'calificada') {
                        $textoCorto = 'Calificada: ' . (string)$fila['titulo']
                            . ($esComentario ? ' · comentario nuevo' : '');
                    } elseif ((string)$fila['estado'] === 'devuelta') {
                        $textoCorto = 'Devuelta: ' . (string)$fila['titulo']
                            . ($esComentario ? ' · comentario nuevo' : '');
                    } elseif ($esComentario) {
                        $textoCorto = 'Comentario en: ' . (string)$fila['titulo'];
                    } else {
                        $textoCorto = 'Calificada: ' . (string)$fila['titulo'];
                    }
                    $avisos[] = [
                        'id' => (int)$fila['id'],
                        'tipo' => 'tarea_calificada',
                        'tipo_mensaje' => 'individual',
                        'de_nombre' => 'Maestro',
                        'de_foto' => null,
                        'texto_corto' => men_corto_($textoCorto, 80),
                        'creado_en' => (string)$fila['actualizado_en'],
                        'leido' => false,
                        'tarea_id' => (int)$fila['tarea_id'],
                        'entrega_id' => (int)$fila['id'],
                    ];
                }
            }
        }
    } catch (Exception $e) {
        /* Sin avisos de tareas si las tablas aún no existen. */
        $tareas = 0;
    }
    /* Fase 67: avisos de intentos de login alumno (issue #4). */
    $loginAvisos = 0;
    if ($esMaestro) {
        try {
            $loginAvisos = (int)$pdo->query("SELECT COUNT(*) FROM cuentas_alumno_login_avisos WHERE visto_maestro = 0 AND creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn();
            if ($loginAvisos > 0) {
                $noLeidos += $loginAvisos;
                $lstL = $pdo->query("SELECT av.id, av.intentos, av.creado_en, a.nombre, a.apellidos, a.nivel, a.grado FROM cuentas_alumno_login_avisos av JOIN alumnos a ON a.id = av.alumno_id WHERE av.visto_maestro = 0 AND av.creado_en >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY av.creado_en DESC, av.id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
                $avisosLogin = [];
                foreach ($lstL as $fila) {
                    $avisosLogin[] = [
                        'id' => (int)$fila['id'],
                        'tipo' => 'login_alumno',
                        'tipo_mensaje' => 'individual',
                        'de_nombre' => trim($fila['nombre'] . ' ' . $fila['apellidos']),
                        'de_foto' => null,
                        'texto_corto' => '3 intentos fallidos de acceso · ' . $fila['nivel'] . ' ' . $fila['grado'] . ' · puede necesitar restablecer contraseña',
                        'creado_en' => (string)$fila['creado_en'],
                        'leido' => false,
                    ];
                }
                $avisos = array_merge($avisosLogin, $avisos);
            }
        } catch (Exception $e) { $loginAvisos = 0; }
    }
    responder_json(['no_leidos' => $noLeidos, 'no_leidos_entrada' => $noLeidosEntrada, 'revisar' => $revisar, 'urgentes' => $urgentes, 'alerta' => $alerta, 'moderado' => $moderado, 'tareas' => $tareas, 'login_avisos' => $loginAvisos, 'avisos' => $avisos]);
}

/* ==================== adjunto (GET) ==================== */
/* Descarga el adjunto de un mensaje con control de acceso: solo el
   remitente, el destinatario o el maestro. Nunca es un enlace directo
   de Drive: se baja por la API de Google y se sirve por la app (mismo
   patrón que `descargar` en api/archivos-alumno.php, Fase 27). El
   maestro puede bajar el adjunto aunque el mensaje esté eliminado
   (Supervisión); para los alumnos un mensaje eliminado no existe. */
if ($accion === 'adjunto' && $metodo === 'GET') {
    $s = men_sesion_($panelGet);
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) responder_error('Ese mensaje no existe.', 404);
    $stmt = $pdo->prepare('SELECT * FROM mensajes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$fila) responder_error('Ese mensaje no existe.', 404);
    $esMaestro = $s['quien'] === 'maestro';
    if ($esMaestro) {
        $yoTipo = 'maestro';
        $yoId = men_maestro_id_($pdo, $s['usuario']);
    } else {
        $yoTipo = 'alumno';
        $yoId = $s['alumno_id'];
        if (!empty($fila['eliminado_por'])) {
            responder_error('Ese mensaje no existe.', 404);
        }
    }
    $soyDestinatario = $fila['para_tipo'] === $yoTipo && (int)$fila['para_id'] === $yoId;
    $soyRemitente = $fila['de_tipo'] === $yoTipo && (int)$fila['de_id'] === $yoId;
    if (!$esMaestro && !$soyDestinatario && !$soyRemitente) {
        responder_error('Ese mensaje no existe.', 404);
    }
    if (empty($fila['drive_file_id'])) {
        responder_error('Este mensaje no trae archivo adjunto.', 404);
    }
    /* El tipo MIME se lee de la nube del remitente (tabla
       archivos_alumno): es la fuente de verdad del archivo. */
    $stmt = $pdo->prepare(
        'SELECT tipo FROM archivos_alumno WHERE drive_file_id = :d LIMIT 1'
    );
    $stmt->execute([':d' => (string)$fila['drive_file_id']]);
    $arch = $stmt->fetch(PDO::FETCH_ASSOC);
    $tipo = $arch ? (string)$arch['tipo'] : 'application/octet-stream';
    $nombreDescarga = (string)$fila['nombre_archivo'];
    try {
        google_exigir_configurado_('descargar el archivo adjunto');
        $token = google_access_token_();
        if (isset($GLOBALS['MEN_EXPORTAR'][$tipo])) {
            list($mimeExport, $extExport) = $GLOBALS['MEN_EXPORTAR'][$tipo];
            $bytes = google_get_binario_(
                GOOGLE_DRIVE_API . '/files/' . rawurlencode((string)$fila['drive_file_id'])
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
                GOOGLE_DRIVE_API . '/files/' . rawurlencode((string)$fila['drive_file_id']) . '?alt=media',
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

/* Una acción conocida con el método equivocado se rechaza con 405
   (patrón de api/cuentas-alumno.php, Fase 21b). */
if (in_array($accion, ['destinatarios', 'listar', 'leer', 'enviar', 'clasificar',
    'marcar_leida', 'marcar_login_aviso', 'eliminar', 'restaurar', 'supervision', 'notificaciones', 'adjunto',
    'contar_alcance', 'enviar_masivo', 'resumen_alumnos', 'reclasificar_pendientes',
    'conversacion', 'bloquear', 'desbloquear', 'estado_bloqueo', 'control',
    'chat_listar', 'chat_enviar', 'chat_clasificar', 'chat_eliminar', 'chat_restaurar',
    'chat_conversacion', 'chat_salir', 'chat_grupos', 'chat_docente'], true)) {
    responder_error('Esa acción no acepta este método.', 405);
}

responder_error('Acción no válida.', 400);

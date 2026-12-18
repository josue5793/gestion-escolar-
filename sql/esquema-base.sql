-- =========================================================================
-- Gestión Escolar V 3.0 — Esquema MySQL (Fase 0)
-- Fecha: 7 de diciembre de 2026
-- Hosting: InfinityFree (PHP 8.4 + MySQL 8.0). Base sugerida: gestion_escolar
-- Origen del modelo: el código Apps Script en
-- ~/workspace/generador-refactor/refactored/ y los CSV exportados en esta
-- misma carpeta (fase-0/*.csv), que son el respaldo de los Sheets.
--
-- IMPORTANTE AL IMPORTAR LOS CSV EN phpMyAdmin:
-- 1. Importar en este orden: alumnos, asistencia, calificaciones,
--    observaciones, horarios, planeaciones, usuarios.
-- 2. Los CSV incluyen la fila de encabezado: activar "La primera línea
--    contiene los nombres de las columnas" (o saltarla).
-- 3. El roster trae Nivel con un espacio al final en 2 grupos
--    ('Primaria ' en 3° A y 6° B, 33 alumnos). Al importar, recortar
--    espacios (TRIM) en Nivel y Grado, o normalizarlos después con:
--    UPDATE alumnos SET nivel = TRIM(nivel), grado = TRIM(grado);
--    y lo mismo en asistencia, calificaciones y observaciones.
-- 4. La tabla usuarios se importa desde usuarios.csv, que contiene los
--    hashes SHA-256 de las contraseñas. NUNCA pegar esos hashes en este
--    archivo ni en ningún documento: el CSV es el único lugar donde viven.
-- 5. Los datos de asistencia y calificaciones usan fechas yyyy-MM-dd,
--    que MySQL acepta directo en columnas DATE.
-- =========================================================================

-- NOTA: no se incluye CREATE DATABASE / USE. En InfinityFree el nombre
-- real lleva el prefijo de la cuenta (p. ej. if0_43637360_gestion_escolar)
-- y el usuario no tiene permiso para crear otra base. Importar este archivo
-- con la base ya seleccionada en phpMyAdmin.

-- ---------------------------------------------------------------------------
-- alumnos — del roster "Plantilla de alumnos - Asistencia"
-- Columnas del Sheet: Nombre | Apellidos | Nivel | Grado (238 alumnos)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS alumnos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(100) NOT NULL,
  apellidos VARCHAR(100) NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_alumno (nombre, apellidos, nivel, grado),
  KEY idx_alumnos_nivel_grado (nivel, grado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- asistencia — del "Registro de asistencia"
-- Columnas: Fecha | Periodo | Nivel | Grado | Nombre | Apellidos | Estado | Nota
-- Estados válidos (AttendanceService.js, V 2.7): Presente, Justificado,
-- Ausente, Retardo. Exportado: 303 filas (incluye la toma de 2° del 7 dic 2026).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS asistencia (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  fecha DATE NOT NULL,
  periodo VARCHAR(30) NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  apellidos VARCHAR(100) NOT NULL,
  estado ENUM('Presente','Justificado','Ausente','Retardo') NOT NULL,
  nota TEXT NULL,
  -- Fase 21: de dónde viene la marca — 'Manual' (pase de lista del
  -- maestro) o 'Auto-registro' (el alumno con su botón). El pase del
  -- maestro siempre pone 'Manual' al guardar.
  origen VARCHAR(20) NOT NULL DEFAULT 'Manual',
  PRIMARY KEY (id),
  KEY idx_asistencia_fecha_grupo (fecha, nivel, grado),
  KEY idx_asistencia_periodo_grupo (periodo, nivel, grado),
  KEY idx_asistencia_alumno (nombre, apellidos)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- calificaciones — del "Registro de calificaciones"
-- Columnas: Periodo | Nivel | Grado | Nombre | Apellidos | Rasgo | Concepto |
-- Calificación | Observación | Origen | Fecha (237 filas, todas de Classroom)
-- Identidad de una calificación (GradesService.js): Periodo + Nivel + Grado +
-- Nombre + Apellidos + Rasgo + Concepto (sin distinguir mayúsculas; la
-- collation utf8mb4_unicode_ci ya es insensible a mayúsculas). Al volver a
-- capturar la misma entrada se ACTUALIZA solo si tiene el mismo origen.
-- Origen: Manual | Hoja | Examen | Classroom. Reprobado: promedio final < 6.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS calificaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  periodo VARCHAR(30) NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  apellidos VARCHAR(100) NOT NULL,
  rasgo VARCHAR(60) NOT NULL,
  concepto VARCHAR(120) NOT NULL,
  calificacion DECIMAL(4,1) NOT NULL,
  observacion TEXT NULL,
  tema VARCHAR(120) NULL,
  origen ENUM('Manual','Hoja','Examen','Classroom','Tarea') NOT NULL,
  fecha DATE NOT NULL,
  tarea_id INT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_calificacion (periodo, nivel, grado, nombre, apellidos, rasgo, concepto),
  KEY idx_calif_periodo_grupo (periodo, nivel, grado),
  KEY idx_calif_alumno (nombre, apellidos),
  KEY idx_calif_tarea (tarea_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- observaciones — del "Registro de observaciones"
-- Columnas: Fecha | Periodo | Nivel | Grado | Nombre | Apellidos | Tipo |
-- Observación (1 registro). Tipos (ObservacionesService.js): Comportamiento,
-- Académico, Otro. Texto máximo 1000 caracteres.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS observaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  fecha DATE NOT NULL,
  periodo VARCHAR(30) NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  nombre VARCHAR(100) NOT NULL,
  apellidos VARCHAR(100) NOT NULL,
  tipo ENUM('Comportamiento','Académico','Otro') NOT NULL,
  observacion VARCHAR(1000) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_obs_periodo_grupo (periodo, nivel, grado),
  KEY idx_obs_alumno (nombre, apellidos),
  KEY idx_obs_fecha (fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- horarios — de "Horarios de clase"
-- Columnas: Día | Hora inicio | Hora fin | Profesor | Nivel | Grupo
-- (27 entradas). Las horas se guardan como texto "HH:MM" en el Sheet;
-- en MySQL van como TIME. Día: Lunes a Viernes.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS horarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  dia ENUM('Lunes','Martes','Miércoles','Jueves','Viernes') NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fin TIME NOT NULL,
  profesor VARCHAR(60) NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grupo VARCHAR(30) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_horarios_dia_hora (dia, hora_inicio),
  KEY idx_horarios_profesor (profesor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- planeaciones — del "Registro de planeaciones"
-- Columnas: Fecha | Periodo | Nivel | Grado | Materia | Tema | Propósito |
-- Sesiones | Evaluación | TextoSecuencia | DocSecuenciaURL | TextoPlanes |
-- DocPlanesURL (solo encabezado, sin filas de datos al exportar).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS planeaciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  fecha DATE NOT NULL,
  periodo VARCHAR(30) NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  materia VARCHAR(100) NOT NULL,
  tema VARCHAR(200) NOT NULL,
  proposito TEXT NOT NULL,
  sesiones TINYINT UNSIGNED NOT NULL,
  evaluacion VARCHAR(200) NOT NULL,
  texto_secuencia MEDIUMTEXT NULL,
  doc_secuencia_url VARCHAR(500) NULL,
  texto_planes MEDIUMTEXT NULL,
  doc_planes_url VARCHAR(500) NULL,
  -- Fase 7, planeación mensual: `tipo` distingue la secuencia por
  -- tema de la mensual; para una mensual, `tema` guarda el proyecto
  -- y `sesiones_json` guarda todas las filas del cronograma (una por
  -- sesión, incluidas las sin sesión —CTE—; `sesiones` cuenta solo
  -- las sesiones con actividad).
  tipo ENUM('tema','mensual') NOT NULL DEFAULT 'tema',
  mes VARCHAR(20) NULL,
  ciclo_escolar VARCHAR(20) NULL,
  horario VARCHAR(60) NULL,
  campo_formativo TEXT NULL,
  metodologia VARCHAR(200) NULL,
  proyecto VARCHAR(200) NULL,
  ejes TEXT NULL,
  problema TEXT NULL,
  contenidos TEXT NULL,
  pda TEXT NULL,
  instrumentos TEXT NULL,
  adecuaciones TEXT NULL,
  material TEXT NULL,
  observaciones TEXT NULL,
  sesiones_json MEDIUMTEXT NULL,
  PRIMARY KEY (id),
  KEY idx_planeaciones_periodo_grupo (periodo, nivel, grado),
  KEY idx_planeaciones_materia (materia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- usuarios — de la hoja "usuarios"
-- Columnas: Usuario | ContrasenaHash | Nombre | Rol | Activo (2 usuarios:
-- master y josuehl2). El hash es SHA-256 en hexadecimal minúsculo (64 chars),
-- igual que lo genera hashContrasena_() en AuthService.js. Rol: master o
-- usuario. Activo: 1 = SÍ, 0 = NO.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario VARCHAR(60) NOT NULL,
  contrasena_hash CHAR(64) NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  rol ENUM('master','usuario') NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  -- Fase 28: foto de perfil del maestro (nombre aleatorio del archivo
  -- en uploads/perfiles/, NULL = sin foto, iniciales). Solo se ve por
  -- api/foto-perfil.php, nunca pública.
  foto VARCHAR(64) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- cuentas_alumno — Fase 21 (Panel del alumno)
-- Una cuenta por alumno del roster (uk_cuenta_alumno). El alumno se
-- registra con su correo (único) y su contraseña; su registro queda
-- 'pendiente' hasta que el maestro lo aprueba. El maestro también puede
-- crear cuentas directas con un `usuario` corto (para los niños sin
-- correo): en ese caso el correo es NULL. El hash es SHA-256 en
-- hexadecimal minúsculo (64 chars), igual que en `usuarios` y en el
-- login. `activo` 0 = la cuenta no puede entrar. Sin claves foráneas
-- reales (la BD no usa ninguna): la relación con `alumnos` es por
-- alumno_id. Rechazar un registro pendiente BORRA su fila (era solo
-- una solicitud), para que el alumno real pueda registrarse de nuevo.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cuentas_alumno (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  alumno_id INT UNSIGNED NOT NULL,
  correo VARCHAR(120) NULL,
  usuario VARCHAR(60) NULL,
  contrasena_hash CHAR(64) NOT NULL,
  estado ENUM('pendiente','aprobado') NOT NULL DEFAULT 'pendiente',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  -- Fase 28: foto de perfil del alumno (nombre aleatorio del archivo
  -- en uploads/perfiles/, NULL = sin foto, avatar de iniciales). La
  sube el alumno desde su panel o el maestro desde Administrar
  alumnos; solo la ven sus compañeros y los profesores, por
  api/foto-perfil.php, nunca pública.
  foto VARCHAR(64) NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_cuenta_alumno (alumno_id),
  UNIQUE KEY uk_cuenta_correo (correo),
  UNIQUE KEY uk_cuenta_usuario (usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- archivos_alumno — Fase 26 (Mis archivos, la nube del alumno en Drive)
-- Un registro por archivo subido: el alumno del roster, el ID del
-- archivo en Drive, el nombre limpio, el tamaño y el tipo (MIME
-- canónico). La carpeta en Drive es privada («Archivos alumnos» /
-- nivel / grado / «Apellidos Nombre» dentro de «Archivos generados»)
-- y solo la app la toca con la cuenta de Google de Josué; el alumno
-- solo ve sus archivos (el servidor toma el alumno_id DE LA SESIÓN).
-- Sin claves foráneas reales (la BD no usa ninguna): la relación con
-- `alumnos` es por alumno_id. Eliminar un archivo borra su fila y su
-- archivo de Drive; nunca toca al alumno ni su historia.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS archivos_alumno (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  alumno_id INT UNSIGNED NOT NULL,
  -- Fase 37 (10 dic 2026): en qué carpeta de «Mi nube» está el
  -- archivo (NULL = raíz). Columna aditiva; la app también la
  -- auto-asegura al cargar (api/archivos-alumno.php).
  carpeta_id INT UNSIGNED NULL,
  drive_file_id VARCHAR(80) NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  tamano INT UNSIGNED NOT NULL DEFAULT 0,
  tipo VARCHAR(120) NOT NULL DEFAULT '',
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_archivo_drive (drive_file_id),
  KEY idx_archivo_alumno (alumno_id),
  KEY idx_archivo_carpeta (alumno_id, carpeta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- carpetas_alumno — Fase 37 (10 dic 2026, carpetas en «Mi nube»):
-- una fila por carpeta que el alumno crea dentro de su carpeta de
-- Drive (drive_folder_id UNIQUE; padre_id NULL = raíz de su nube).
-- Sin claves foráneas, como el resto: la relación con `alumnos` es
-- por alumno_id. Si una carpeta desaparece de Drive, la
-- sincronización borra su fila y las de sus archivos. La app también
-- la auto-asegura al cargar.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS carpetas_alumno (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  alumno_id INT UNSIGNED NOT NULL,
  drive_folder_id VARCHAR(80) NOT NULL,
  nombre VARCHAR(200) NOT NULL,
  padre_id INT UNSIGNED NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_carpeta_drive (drive_folder_id),
  KEY idx_carpeta_alumno (alumno_id),
  KEY idx_carpeta_padre (alumno_id, padre_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =========================================================================
-- Tablas de configuración (no vienen de un Sheet: viven en ScriptProperties
-- en Apps Script; se crean aquí para la Fase 1 / Fase 3 y se siembran con
-- los valores documentados. Verificar contra Configuración en la Fase 1.)
-- =========================================================================

-- periodos — lista de periodos (ASISTENCIA_PERIODOS, defecto en
-- AttendanceService.js: Primer / Segundo / Tercer Trimestre).
CREATE TABLE IF NOT EXISTS periodos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(30) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_periodo (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO periodos (nombre) VALUES
  ('Primer Trimestre'),
  ('Segundo Trimestre'),
  ('Tercer Trimestre')
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre);

-- esquemas_calificacion — rasgos por nivel con su peso % (máximo 5 rasgos,
-- deben sumar 100; GradesService.js). Siembra documentada: Bachillerato
-- Evidencias 70 / Examen 30 (defecto en el código); Secundaria 1° Examen 30 /
-- Proyecto Feria de ciencias 40 / Actividades y Tareas 30 (Configuración).
CREATE TABLE IF NOT EXISTS esquemas_calificacion (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nivel VARCHAR(30) NOT NULL,
  rasgo VARCHAR(60) NOT NULL,
  valor TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_esquema (nivel, rasgo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO esquemas_calificacion (nivel, rasgo, valor) VALUES
  ('Bachillerato', 'Evidencias', 70),
  ('Bachillerato', 'Examen', 30),
  ('Secundaria', 'Examen', 30),
  ('Secundaria', 'Proyecto Feria de ciencias', 40),
  ('Secundaria', 'Actividades y Tareas', 30)
ON DUPLICATE KEY UPDATE valor = VALUES(valor);

-- classroom_map — qué curso de Classroom corresponde a cada Nivel+Grado.
-- Sin siembra: los course_id reales se configuran en producción.
CREATE TABLE IF NOT EXISTS classroom_map (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  course_id VARCHAR(30) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_classroom_map (nivel, grado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- mensajes — Fase 29 (9 dic 2026): bandeja estilo correo entre alumnos
-- y profesor. de_tipo/de_id y para_tipo/para_id: 'alumno' (id del roster)
-- o 'maestro' (id de usuarios). El adjunto solo guarda la referencia
-- (drive_file_id de archivos_alumno), nunca el archivo. leido lo marca
-- el destinatario al abrir el mensaje. clasificacion la pone Gemini al
-- enviarse (normal/revisar/urgente/alerta, NULL = sin clasificar; la
-- etiqueta `alerta` es solo para señales de autolesión, Fase 36). El
-- borrado es suave: eliminado_por (usuario del maestro, o `sistema`
-- cuando lo borra Gemini en la moderación automática, Fase 36) y
-- eliminado_en; la fila NUNCA se borra, queda visible en Supervisión.
CREATE TABLE IF NOT EXISTS mensajes (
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
  -- Fase 34 (10 dic 2026): agrupa los mensajes de un envío masivo del
  -- maestro (mismo lote = mismo envío) para agruparlos en Enviados y
  -- auditarlos. Columna aditiva aprobada por Josué; NULL en todos los
  -- mensajes anteriores. La app también la auto-asegura al cargar
  -- (patrón Fase 7 en api/mensajes.php).
  lote VARCHAR(32) NULL,
  -- Fase 36 (10 dic 2026): 1 si es la advertencia automática que
  -- Gemini escribe al autor de un mensaje moderado (remitente
  -- `master`); Supervisión la distingue de un mensaje normal del
  -- maestro.
  advertencia TINYINT(1) NOT NULL DEFAULT 0,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mensajes_para (para_tipo, para_id, creado_en),
  KEY idx_mensajes_de (de_tipo, de_id, creado_en),
  KEY idx_mensajes_clas (clasificacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- mensajes_audit — Fase 35b (10 dic 2026, ampliada Fase 36): un renglón
-- por borrado, restauración, moderación, advertencia, bloqueo o
-- desbloqueo, con quién, cuándo y qué mensaje (NULL cuando no es un
-- mensaje, como un bloqueo). `detalle` dice qué se bloqueó o moderó,
-- legible en la pestaña «Control». La tabla solo crece; nada se borra
-- de ella. La app también la auto-asegura al cargar.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mensajes_audit (
  id INT NOT NULL AUTO_INCREMENT,
  mensaje_id INT NULL,
  accion VARCHAR(20) NOT NULL,
  usuario VARCHAR(50) NULL,
  detalle VARCHAR(255) NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mensajes_audit_mensaje (mensaje_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- mensajes_bloqueos — Fase 36 (10 dic 2026): un renglón por bloqueo
-- activo del envío de mensajes. Tres niveles: por alumno (alumno_id),
-- por grupo (nivel+grado) y general (toda la escuela). Sin claves
-- foráneas: el desbloqueo borra la fila y la historia queda en
-- mensajes_audit. UNIQUE KEY por nivel: un alumno, un grupo o la
-- escuela solo pueden tener un bloqueo activo a la vez. La app también
-- la auto-asegura al cargar.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mensajes_bloqueos (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- chat_grupo_mensajes — Fase 37 (10 dic 2026, chat grupal): un
-- renglón por mensaje del chat de un grupo (nivel + grado). Misma
-- forma que `mensajes` (de_tipo/de_id/texto/clasificacion/
-- eliminado_por/eliminado_en) para que la moderación de la Fase 36
-- sirva tal cual; sin destinatario (es todo el grupo), sin adjuntos,
-- sin lote ni advertencia (la advertencia al autor va en `mensajes`,
-- 1 a 1). Sin claves foráneas, como el resto. La app también la
-- auto-asegura al cargar.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS chat_grupo_mensajes (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- presencia_alumnos — Fase 37 (10 dic 2026, chat grupal): «en línea»
-- solo mientras se mira el chat (decisión 4). Un renglón por alumno:
-- cuándo miró el chat por última vez (ultima_actividad, la actualiza
-- cada refresco de 30 s) y cuándo lo vio por última vez
-- (chat_visto_en, para la campana: los mensajes del chat desde
-- entonces cuentan como nuevos). Al salir de la sección el frente
-- borra la fila; si no, caduca a los 90 s. La app también la
-- auto-asegura al cargar.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS presencia_alumnos (
  alumno_id INT UNSIGNED NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  ultima_actividad DATETIME NOT NULL,
  chat_visto_en DATETIME NULL,
  PRIMARY KEY (alumno_id),
  KEY idx_presencia_grupo (nivel, grado, ultima_actividad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fin del esquema Fase 0 V 3.0.

-- ---------------------------------------------------------------------------
-- promociones — Fase 32 (9 dic 2026): auditoría de cada lote de
-- promoción de ciclo. Un renglón por alumno del grupo origen con su
-- resultado (promovido / repetidor / egresado). Tabla ADICIONAL
-- (preferencia de Josué: no tocar la estructura existente): no se
-- modifica ninguna tabla anterior. `lote` agrupa los renglones de
-- una ejecución (fecha y hora + 4 hex al azar). de_grupo/a_grupo es
-- el sufijo de grupo del grado («A» en «3° A», NULL si no tiene).
-- Los egresados quedan dados de baja en `alumnos` (activo=0, historia
-- conservada, patrón Fase 17); su renglón aquí guarda el hecho.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS promociones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lote VARCHAR(30) NOT NULL,
  alumno_id INT UNSIGNED NOT NULL,
  de_nivel VARCHAR(30) NOT NULL,
  de_grado VARCHAR(30) NOT NULL,
  de_grupo VARCHAR(10) NULL,
  a_nivel VARCHAR(30) NULL,
  a_grado VARCHAR(30) NULL,
  a_grupo VARCHAR(10) NULL,
  tipo ENUM('promovido','repetidor','egresado') NOT NULL,
  realizado_por VARCHAR(60) NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prom_lote (lote),
  KEY idx_prom_alumno (alumno_id),
  KEY idx_prom_origen (de_nivel, de_grado, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- tareas, tareas_entregas, tareas_comentarios, tareas_entregas_archivos
-- — Fase 39 (11 dic 2026, Zona de tareas, v3.2.61): tablas ADICIONALES
-- (preferencia de Josué: no tocar la estructura existente). `tareas`
-- es la tarea del maestro para un grupo; `tareas_entregas` es UNA fila
-- por alumno y tarea (reenviar sustituye el contenido, sin historial
-- de versiones en v1); `tareas_comentarios` es el hilo privado de una
-- entrega (solo ese alumno y el maestro); `tareas_entregas_archivos`
-- enlaza los archivos de «Mi nube» adjuntos a una entrega. La nota
-- bruta 0..puntos vive en la entrega; la nota normalizada 0..10 cae en
-- `calificaciones` con el rasgo y el tema de la tarea, el concepto =
-- título de la tarea y origen 'Tarea' (columna aditiva `tarea_id`).
-- Moderación: el texto de la entrega y de los comentarios del alumno
-- se clasifica con Gemini (estándar estricto de la Fase 36);
-- `eliminado_por='sistema'` es el borrado suave de lo grave.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tareas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  titulo VARCHAR(200) NOT NULL,
  instrucciones TEXT NOT NULL,
  nivel VARCHAR(30) NOT NULL,
  grado VARCHAR(30) NOT NULL,
  fecha_entrega DATETIME NOT NULL,
  tipo ENUM('archivo', 'texto', 'ambos') NOT NULL DEFAULT 'ambos',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tareas_entregas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tarea_id INT UNSIGNED NOT NULL,
  alumno_id INT UNSIGNED NOT NULL,
  texto TEXT NULL,
  estado ENUM('entregada', 'calificada', 'devuelta') NOT NULL DEFAULT 'entregada',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tareas_comentarios (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tareas_entregas_archivos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  entrega_id INT UNSIGNED NOT NULL,
  archivo_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_ea (entrega_id, archivo_id),
  KEY idx_ea_entrega (entrega_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

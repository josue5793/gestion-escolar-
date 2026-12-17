# Planeación — Bóveda de alumnos + Control de vacaciones + Horario ilustrativo
## Gestión Escolar web · Fase siguiente (sin construir ni publicar)

Fecha: 17 dic 2026. Diseño aprobado:
`diseno-boveda-alumnos-web.png` en esta carpeta.

> Alcance confirmado por Josué: bóveda solo para alumnos de
> **Secundaria y Bachillerato/Preparatoria** (en el código el nivel se
> llama `Bachillerato`). Primaria y Preescolar no ven la tarjeta ni
> pueden usar los endpoints, aunque manipulen la petición.

---

## 0. Lo que ya existe en el código (revisado)

- **Dashboard alumno web**: `index.php` (menú lateral
  `#alu-nav-*`, secciones `#alu-seccion-*`, tarjetas de Inicio) +
  `js/app-alumno.js` (`ALU_SECCIONES`, `aluIrSeccion_()`,
  `aluCargarInicio_()`). La sesión del alumno es propia
  (`gescolar_sesion_alumno` + claves `alumno_*` en servidor) y
  `auth.php::sesion_alumno_efectiva_()` resuelve identidad, nivel y
  grado desde la ficha, con refresco de grupo. La vista previa
  «Ver como alumno» (Fase 49) es solo lectura y bloquea escrituras.
- **Dashboard profesor**: `index.php` vistas `#vista-*` +
  `js/app-inicio.js`, `js/app-mensajes.js` (pestaña **Control** ya
  existente: pausa general/grupo/alumno), `js/app-configuracion.js`.
- **Mensajes**: `api/mensajes.php`. Acciones `enviar` (1 a 1, alumno a
  compañero de su grupo o a maestro) y `chat_enviar` (chat grupal)
  ya comprueban bloqueo en servidor antes del INSERT (403) usando
  `mensajes_bloqueos` (alumno/grupo/general) y auditan en
  `mensajes_audit`. **Ojo:** el bloqueo actual impide TODO envío del
  alumno, incluido escribir al maestro. Vacaciones pide algo más
  fino (solo compañeros), así que necesita política propia, no
  reutilizar tal cual el bloqueo general.
- **Roles**: sesión docente con `rol` (`master` u otro) en
  `auth.php`; `exigir_login(true)` = solo master. Josué trabaja a
  diario como `josuehl2`, no como `master`: el permiso de bóveda
  debe ser lista explícita de usuario admin, no «cualquier maestro»
  ni obligarlo a entrar como master.
- **Configuración**: tabla `configuracion` clave/valor vía
  `api/configuracion.php` (escrituras solo master). Sirve para
  fechas/mensaje de vacaciones si se decide guardarlos ahí, o tabla
  aditiva propia (recomendada, ver §3).
- **Patrón BD del proyecto**: tablas aditivas con
  `CREATE TABLE IF NOT EXISTS` auto-asegurado en el endpoint
  (precedentes: `mensajes_bloqueos`, `chat_grupo_mensajes`,
  `presencia_alumnos`), sin claves foráneas, sin tocar estructura
  existente. Se sigue ese patrón.

---

## 1. Módulo A — Bóveda de alumnos

### 1.1 Flujo confirmado

1. Alumno de Secundaria/Bachillerato entra a su dashboard web →
   tarjeta y menú **Bóveda** → entra directo, **sin PIN extra**
   (decisión de Josué).
2. Pestañas: **Códigos de Google** (respaldo Classroom),
   **Contraseñas** y **Notas**. Agregar, ver, copiar, editar,
   eliminar; en códigos, marcar usado y contador «te quedan X».
3. Aviso visible y permanente: «Tu maestro Josué puede ver estos
   códigos para ayudarte a recuperar tu cuenta. No guardes aquí
   contraseñas de bancos ni de tus papás.» (texto a aprobar).
4. Josué, en su panel, abre **Bóvedas de alumnos** por
   nivel/grupo/alumno y ve el contenido para ayudar a recuperar
   cuentas. Nadie más: ni otros maestros, ni dirección.
5. Cada apertura/copia/edición del admin queda en auditoría
   (quién, alumno, qué tipo de registro, cuándo; **nunca** el
   secreto).

### 1.2 Cifrado honesto (sin PIN del alumno)

Como el alumno entra sin PIN y el admin debe poder ver, **no puede
ser cero-conocimiento** como la Bóveda personal de Josué. Diseño
propuesto, dicho sin maquillar:

- Cifrado en reposo **AES-256-GCM por registro**, con IV aleatorio
  y datos asociados (alumno_id + tipo + id) para que un registro no
  se pueda trasplantar a otro alumno.
- Llave maestra de 32 bytes **fuera de la BD**, en `config.php` del
  servidor (`BOVEDA_ALUMNOS_LLAVE`, generada una vez, nunca en
  GitHub ni en respaldos SQL). Si se filtra solo la BD, los
  secretos no se leen. Si se compromete el servidor completo
  (código + config + BD), sí: es el límite real de este diseño.
- El servidor descifra solo tras validar sesión y permiso:
  alumno dueño o admin autorizado. Nunca se manda la llave al
  navegador.
- Alternativa más fuerte (fase posterior si Josué quiere): cifrar
  además para la llave pública ECIES de Josué y exigir su frase
  para abrir en admin; el alumno seguiría entrando sin PIN porque
  su copia la libera el servidor. No cambia el límite anterior,
  solo protege la vista admin si roban su sesión.

### 1.3 Protección de entrada admin (decisión pendiente)

Recomendado: además de la sesión docente, pedir **reautenticación**
al abrir Bóvedas de alumnos (contraseña de Gestión Escolar o PIN
admin de 6 dígitos creado para esto), con bloqueo a los 5 minutos
de inactividad en esa sección y registro de cada acceso. Sin esto,
quien use la PC de Josué con sesión abierta ve todas las bóvedas.

### 1.4 Tablas aditivas propuestas

```sql
CREATE TABLE IF NOT EXISTS boveda_alumnos_registros (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  alumno_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(20) NOT NULL,          -- codigo_google|contrasena|nota
  titulo VARCHAR(120) NOT NULL,       -- visible: servicio/cuenta
  usuario VARCHAR(190) NULL,          -- visible solo dueño/admin
  secreto_cifrado MEDIUMTEXT NOT NULL,-- base64(iv|tag|ciphertext)
  nota_cifrada MEDIUMTEXT NULL,
  usado TINYINT(1) NOT NULL DEFAULT 0,-- códigos Google
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  eliminado_en DATETIME NULL,         -- borrado suave
  KEY idx_bov_alumno (alumno_id, tipo, eliminado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS boveda_alumnos_audit (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  alumno_id INT UNSIGNED NOT NULL,
  registro_id INT UNSIGNED NULL,
  actor_tipo VARCHAR(10) NOT NULL,    -- alumno|admin
  actor VARCHAR(50) NOT NULL,         -- usuario o alumno_id
  accion VARCHAR(30) NOT NULL,        -- ver|crear|editar|eliminar|copiar|marcar_usado|abrir_boveda
  detalle VARCHAR(255) NULL,          -- tipo/título, jamás el secreto
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_bov_audit_alumno (alumno_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Sin claves foráneas, como el resto del proyecto. Al dar de baja o
promover al alumno, los registros siguen a su `alumno_id` (la
promoción no los mueve ni los borra). Egreso/baja definitiva:
decidir retención (propuesta: borrado suave a los 90 días de baja,
con aviso en panel admin; nunca borrado automático sin decisión).

### 1.5 Endpoints propuestos (`api/boveda-alumnos.php`)

Alumno (sesión alumno, nivel Secundaria/Bachillerato validado en
servidor desde la ficha, nunca desde el cliente):

- `estado` GET → si aplica, conteos por tipo, códigos restantes.
- `listar` GET → sus registros descifrados (solo los suyos).
- `guardar` POST → crear/editar (valida tipo, largos, dueño).
- `eliminar` POST → borrado suave de registro propio.
- `marcar_usado` POST → código Google usado/no usado.

Admin (sesión docente + usuario en lista admin + reautenticación):

- `admin_grupos` GET → niveles/grupos con conteo de alumnos con
  bóveda (sin secretos).
- `admin_alumnos` GET → alumnos del grupo y conteos.
- `admin_abrir` POST → registros descifrados de un alumno +
  auditoría `abrir_boveda`.
- `admin_auditoria` GET → últimos accesos (sin secretos).

Reglas duras: vista previa «Ver como alumno» **no** ve la bóveda
(ni siquiera en lectura: sería ver secretos con otra identidad);
Primaria/Preescolar reciben 403; un alumno jamás puede pedir el
`alumno_id` de otro; respuestas con `Cache-Control: no-store`;
sin secretos en logs, errores ni auditoría; límite de registros
por alumno (p. ej. 100) y de tamaño por campo.

### 1.6 Interfaz

- Alumno: menú `#alu-nav-boveda` + sección `#alu-seccion-boveda`
  en `index.php`, tarjeta en Inicio, lógica en
  `js/app-alumno.js` o archivo nuevo `js/app-boveda-alumnos.js`
  (preferido: no engordar `app-alumno.js`). Solo se muestra si el
  nivel aplica; el servidor manda de todos modos.
- Profesor: vista `#vista-bovedas-alumnos` + entrada de menú solo
  para el usuario admin; filtros nivel/grupo/alumno, detalle con
  copiar y auditoría reciente.
- Textos claros para menores: qué guarda, quién lo ve, qué no
  guardar. Sin prometer «nadie puede verlo», porque no es verdad.

### 1.7 Privacidad de menores

- Finalidad única: recuperar cuentas escolares/Classroom.
- Aviso al alumno antes del primer guardado, con aceptación
  registrada (fecha) en auditoría.
- Solo Josué admin; acceso auditado; sin exportación masiva.
- No pedir ni guardar contraseñas bancarias/familiares; el aviso
  lo dice y el título sugiere solo cuentas escolares.
- Respaldo semanal de BD ya cubre las tablas nuevas, pero sin la
  llave de `config.php` el respaldo no descifra: la llave debe
  guardarse también en la Bóveda personal de Josué (sin ella, una
  restauración pierde los secretos aunque la BD vuelva).

---

## 2. Módulo B — Control de vacaciones

### 2.1 Qué pidió Josué

Control en el dashboard del profesor para que en vacaciones los
alumnos **no puedan mandar mensajes a sus compañeros**, y en su
zona vean: **«¡Felices vacaciones! Nos vemos el 8 de enero»**
(calendario: Vacaciones 21 dic 2026 – 7 ene 2027; regreso 8 ene).

### 2.2 Política propuesta (a confirmar)

Durante vacaciones activas, para el alumno:

- ❌ No enviar mensajes 1 a 1 a compañeros.
- ❌ No enviar al chat grupal.
- ✅ Sí leer mensajes viejos y el chat (solo lectura).
- ✅ Sí escribir al maestro (urgencias/recuperación de cuenta).
- ✅ El maestro sí puede enviar a alumnos y al chat grupal.
- La zona Mensajes/Chat muestra el letrero de vacaciones y el
  cuadro de texto deshabilitado con la fecha de regreso.

Si Josué prefiere cierre total (ni leer, ni escribir al maestro),
es un ajuste de banderas, no de arquitectura.

### 2.3 Bloqueo en servidor, no solo UI

En `api/mensajes.php`, antes del INSERT:

- `enviar`: si quien envía es alumno, el destinatario es alumno y
  vacaciones están activas → 403 con mensaje de vacaciones.
  Destinatario maestro: pasa.
- `chat_enviar`: si quien envía es alumno y vacaciones activas →
  403. Maestro: pasa.
- `estado_bloqueo`/`control` devuelven también el estado de
  vacaciones para pintar el letrero; la UI deshabilita, pero la
  regla que manda es la del servidor (igual que Fase 36).
- Adjuntos 1 a 1 a compañeros quedan bloqueados por la misma vía
  (van dentro de `enviar`).

### 2.4 Fechas programables y reactivación

Tabla aditiva propuesta (o claves en `configuracion`; se prefiere
tabla por historial y auditoría):

```sql
CREATE TABLE IF NOT EXISTS mensajes_vacaciones (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  activo TINYINT(1) NOT NULL DEFAULT 0,     -- interruptor manual
  desde DATE NULL,                          -- inicio programado
  hasta DATE NULL,                          -- último día de vacaciones
  mensaje VARCHAR(255) NOT NULL DEFAULT
    '¡Felices vacaciones! Nos vemos el 8 de enero',
  actualizado_por VARCHAR(50) NULL,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

Regla de activación: vacaciones activas si `activo=1` **o** la
fecha de hoy (America/Mexico_City) está entre `desde` y `hasta`.
Así se programa 21 dic 2026–7 ene 2027 y **se reactiva solo el
8 ene** sin que nadie entre; el interruptor manual sirve para
apagar antes o encender fuera de fecha. Ojo: el reloj del servidor
va ~6–7 min adelantado; usar fecha con zona horaria explícita y
margen de día completo, no hora exacta.

Control en dashboard profesor: tarjeta en Inicio o bloque en
Mensajes → Control: interruptor, fechas desde/hasta, mensaje
editable, estado actual («Activo hasta el 7 de enero · se reactiva
solo el 8») y botón «Terminar vacaciones ahora». Cambios solo
admin/master y auditados en `mensajes_audit`
(`vacaciones_on`/`vacaciones_off`).

### 2.5 Zona del alumno

- Inicio: tarjeta/letrero de vacaciones cuando esté activo.
- Mensajes y Chat grupal: letrero fijo + compositor deshabilitado
  para compañeros/chat; botón «Escribir a mi maestro» sigue vivo.
- Sin borrar ni ocultar historial (si se decide leer viejos).

---

## 3. Módulo C — Horario ilustrativo en dashboard alumno

### 3.1 Alcance confirmado

Josué entregó `Horario_General_V5.pdf` (25 páginas, ciclo
2026-2027, generado 03/09/2026) **solo como fuente**. En el
dashboard web del alumno se muestra únicamente su clase de
**Informática / Computación / Cultura Digital** con Josué, según
su nivel y grupo. No se publica el horario general completo ni
otras materias, y se etiqueta como **ilustrativo** (puede cambiar
por eventos, exámenes o ajustes de dirección).

Ya existe base reutilizable: tarjeta «Horario del día» en Inicio
alumno (`#alu-horario-contenido`), acción `horario_dia` en
`api/cuentas-alumno.php` y tabla `horarios`
(`dia, hora_inicio, hora_fin, profesor, nivel, grupo`). La mejora
es presentarla como horario semanal ilustrativo de la materia y
verificar que los datos cargados coincidan con el PDF, no crear
un sistema paralelo.

### 3.2 Horarios extraídos del PDF (solo Josué)

| Nivel / grupo Gestión | Materia en PDF | Día y hora |
|---|---|---|
| Primaria 2° | Computación 2° | Martes 12:00–13:00 |
| Primaria 3° A | Computación 3 | Viernes 12:00–13:00 |
| Primaria 3° B | Computación 3 | Miércoles 12:00–13:00 |
| Primaria 4° | Computación 4° | Jueves 12:00–13:00 |
| Primaria 5° | Computación 5° | Jueves 11:00–12:00 |
| Primaria 6° A | Computación 6° | Miércoles 8:30–9:30 |
| Primaria 6° B | Computación 6° | Viernes 11:00–12:00 |
| Secundaria 1° | Informática 1 | Martes 13:00–13:50 · Miércoles 10:30–11:20 |
| Secundaria 2° | Informática 2 | Lunes 7:30–8:20 · Viernes 7:30–8:20 |
| Secundaria 3° A | Informática 3 | Martes 7:30–8:20 · Miércoles 13:00–13:50 |
| Secundaria 3° B | Informática 3 | Jueves 7:30–8:20 · Viernes 13:00–13:50 |
| Bachillerato 1er semestre | Cultura Digital 1 | Lunes 13:00–13:50 · Martes 10:30–11:20 · Miércoles 7:30–8:20 |

Total: 18 sesiones semanales de Josué en el PDF.

Mapeo a Gestión Escolar: `nivel` = Primaria/Secundaria/
Bachillerato; `grupo` = grado del alumno (`2°`, `3° A`, `3° B`,
`4°`, `5°`, `6° A`, `6° B`, `1°`, `2°`). Ojo Bachillerato: hoy
`horario_dia` acepta `grupo='Bachillerato'` para cualquier
semestre; para Cultura Digital debe acotarse a **1er semestre**
(o guardar `grupo='1er semestre'` y ajustar la consulta), porque
3er/5° semestre no deben ver Cultura Digital 1 como suya.

### 3.3 Dónde se ve

- **Inicio alumno web**: tarjeta «Mi horario de
  Informática/Computación» (nombre según nivel) con la semana en
  mini-tabla o lista por día, hoy resaltado, clase en curso/
  próxima/terminada reutilizando la lógica actual de
  `horario_dia`, y nota: «Horario ilustrativo de Sala de Cómputo;
  puede cambiar por actividades escolares.»
- Si hoy no hay clase: «Hoy no tienes Informática. Tu próxima
  clase es el [día] a las [hora].» (calcular siguiente sesión de
  la semana, dando la vuelta al lunes).
- No se agrega sección nueva en menú; vive en Inicio, junto a
  asistencia. En vacaciones puede mostrar el letrero del Módulo B
  en vez de «próxima clase».

### 3.4 Datos y edición por admin

Reutilizar tabla `horarios` existente; falta columna de materia
para distinguir Computación/Informática/Cultura Digital y para
filtrar solo esas. Propuesta aditiva mínima:

```sql
ALTER TABLE horarios
  ADD COLUMN materia VARCHAR(60) NULL AFTER grupo,
  ADD COLUMN ilustrativo TINYINT(1) NOT NULL DEFAULT 1;
```

- Carga inicial: sembrar/actualizar las 18 sesiones de la tabla
  §3.2 con `profesor='Josué'` (o nombre completo, como ya esté en
  la tabla) y materia normalizada. Antes de sembrar, comparar
  contra lo ya cargado en producción y no duplicar: la tabla
  actual alimenta Inicio/Ahora/asistencia del profesor, así que
  cualquier cambio ahí afecta esos módulos.
- Edición: en la vista **Horarios** del profesor (CRUD solo
  master ya previsto en `index.php`), permitir editar
  día/hora/grupo/materia de estas sesiones; cambios se reflejan
  al alumno sin publicar código. Registrar quién editó si el CRUD
  ya audita; si no, basta `actualizado_en` aditivo.
- El endpoint alumno filtra en servidor por nivel+grupo de su
  ficha y materia permitida; nunca acepta grupo desde el cliente.

### 3.5 Grupo sin horario

- Primaria 1° y Preescolar: en el PDF Computación es de
  Angélica, no de Josué. Como el módulo es «solo Informática/
  Computación con Josué», esos grupos **no ven tarjeta** (o ven
  «Tu grupo aún no tiene horario de Computación registrado» si
  Josué prefiere; recomendado: no mostrar tarjeta vacía).
- Bachillerato 3er/5° semestre y cualquier grupo sin filas:
  sin tarjeta, sin error.
- Si la tabla está vacía o falla la consulta: la tarjeta se
  oculta y el resto del dashboard sigue; nunca pantalla rota.

### 3.6 Discrepancias y cuidados detectados

1. El PDF es del ciclo **2026-2027** generado 03/09/2026; si el
   horario cambió después, manda la edición en Gestión, no el PDF.
2. Primaria 1° (Jueves 13:00–13:50) y Preescolar 2°/3° tienen
   Computación con **Angélica**, no Josué: quedan fuera salvo que
   Josué decida incluirla como materia aunque no sea su clase.
3. La tabla `horarios` de producción tenía 27 filas en el
   respaldo del 13 dic, más que las 18 sesiones de Josué del PDF:
   antes de sembrar hay que revisar qué filas extra hay (¿otros
   profesores/grupos?) para no borrar ni duplicar, porque esa
   tabla también mueve Inicio/Ahora y la ventana de asistencia.
4. Bachillerato: el filtro actual `grupo='Bachillerato'` mostraría
   Cultura Digital a todos los semestres; corregir a 1er semestre.

---

## 4. Orden de implementación propuesto

1. **Vacaciones primero** (chico, urgente por fechas): tabla,
   regla en `enviar`/`chat_enviar`, control profesor, letrero
   alumno, pruebas. Puede salir solo, antes del 21 dic.
2. **Bóveda alumnos**: endpoint + tablas + cifrado, UI alumno,
   panel admin con reautenticación y auditoría.
3. **Horario ilustrativo**: verificar filas actuales de `horarios`, sembrar las 18 sesiones, tarjeta semanal en Inicio alumno.
4. Documentación, manifiesto y respaldo: verificar que el
   respaldo semanal incluye tablas nuevas y que la llave quedó
   guardada en la Bóveda personal de Josué.

Versión/recursos: subir `?v=` según fase que toque; no tocar
`config.php` de producción salvo agregar la llave nueva con
aprobación y respaldo previo.

## 5. Pruebas mínimas

Vacaciones:
- Alumno→compañero 403 en vacaciones; alumno→maestro OK;
  chat alumno 403; maestro→alumno y maestro→chat OK.
- Fuera de fechas todo vuelve solo; interruptor manual manda.
- Petición directa al endpoint (sin UI) también bloquea.
- Primaria/Secundaria/Bachillerato: alcance que decida Josué
  (propuesta: todos los niveles con mensajes).

Horario ilustrativo:
- Cada grupo de §3.2 ve solo su materia/días; Primaria 1°,
  Preescolar y Bachillerato 3er/5° no ven tarjeta ni error.
- Alumno no puede pedir horario de otro grupo manipulando la
  petición; hoy resaltado y próxima clase correctos en fin de
  semana (vuelta al lunes).
- Editar una sesión en Horarios (profesor) se refleja al alumno
  sin duplicar filas ni romper Inicio/Ahora/asistencia.
- Grupo sin filas: dashboard carga normal sin tarjeta.

Bóveda:
- Primaria 403 aunque pida directo; alumno no ve registros ajenos
  cambiando ids; vista previa no ve bóveda.
- Maestro no admin 403; admin sin reautenticación no abre.
- BD sin llave no muestra secretos; auditoría sin secretos.
- Código marcado usado baja el contador; borrado suave no aparece.
- Copiar/ver/editado del admin queda auditado.

## 6. Decisiones pendientes de Josué

1. Admin bóveda: ¿reautenticación con contraseña o PIN admin?
   ¿Solo usuario `josuehl2` o también `master`?
2. Texto exacto del aviso al alumno y si se pide aceptación
   antes del primer guardado.
3. Vacaciones: ¿leer mensajes viejos sí/no? ¿escribir al maestro
   sí/no? ¿aplica a todos los niveles o solo Secundaria/Prepa?
4. ¿Vacaciones y bóveda en una sola fase o vacaciones primero
   (recomendado) por la fecha del 21 dic?
5. Retención al egresar/dar de baja: ¿borrado a 90 días o manual?
6. Horario: ¿incluir Computación de Angélica (Primaria 1°/
   Preescolar) o solo clases de Josué? ¿Tarjeta oculta o mensaje
   cuando el grupo no tiene horario?

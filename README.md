# Gestión Escolar

Sistema web de gestión escolar del **Centro Escolar Veracruz**, creado por el
**Ing. Josué Hernández Loyo**. Panel docente y portal del alumno en
PHP/MySQL, sin frameworks: PHP 8, JavaScript y CSS propios.

Versión en vivo: **v3.2.90** (recursos `?v=90`), Fase 70 publicada.
Dashboard del profesor issue #2 Fases 2+3 integrado y publicado el
17 dic 2026.

## Estado reciente

- **Fase 62 — v3.2.82 publicada y verificada en vivo** (17 dic 2026):
  control de vacaciones programado 21 dic 2026–7 ene 2027 con bloqueo en
  servidor de mensajes alumno→compañero y chat grupal (sí leer viejos, sí
  escribir al maestro, reactivación automática el 8 ene) y horario
  ilustrativo semanal de Informática/Computación/Cultura Digital en el
  dashboard del alumno.
- **Fase 63 — v3.2.83 publicada** (17 dic 2026): Bóveda de alumnos solo
  para Secundaria/Bachillerato, sin PIN extra, códigos de Google,
  contraseñas y notas cifrados AES-256-GCM; solo el admin `josuehl2` con
  reautenticación puede verla y todo acceso queda auditado sin secretos.
  Josué ya agregó la llave en el `config.php` del servidor (nunca en este
  repo); queda pendiente su chequeo entrando como `josuehl2` →
  Bóvedas de alumnos para confirmar la activación.
- **Fase 64 — v3.2.84 publicada** (17 dic 2026): configuración del alumno y cambio de contraseña (#5+#6), con vista previa protegida, límite de intentos, auditoría sin secretos e invalidación de sesiones en otros dispositivos.
- **Fase 65 — v3.2.85 publicada** (17 dic 2026): bloque institucional discreto en login con eslogan, niveles Guardería a Bachillerato, dirección, teléfono y enlace Facebook CEV; sin correo personal. Misión/Visión se mantiene.
- **Fase 66 — v3.2.86 publicada** (17 dic 2026): login como página de escuela, información institucional a la izquierda y acceso a la derecha en escritorio; móvil apilado con información breve arriba, login después y Misión/Visión al final. Eslogan corregido: «Por que tus hijos merecen lo mejor».
- **Fase 67 — v3.2.87 publicada** (17 dic 2026): límite intentos login alumno y aviso al profesor al tercer fallo (#4).
- **Fase 68 — v3.2.88 publicada** (17 dic 2026): dashboard del profesor, issue #2 Fase 1 del desarrollador B (rama `feature/issue-2-dashboard-profesor`, commit `e4d37b2`): botón «Tomar asistencia» en la clase actual con grupo/fecha precargados, acciones rápidas diarias antes del resumen y barra fija de guardado en Asistencia con marcados/faltantes.
- **Fase 69 — v3.2.89 publicada** (17 dic 2026): selector de 64 emoticones estándar en mensaje individual y chat grupal del alumno (#8); se insertan como texto en el cursor, sin imágenes/stickers y sin tocar moderación.
- **Fase 70 — v3.2.90 publicada** (17 dic 2026): dashboard del profesor, issue #2 Fases 2+3 del desarrollador B (commits `17d080c`/`18a048f`) integradas a mano sobre Fase 69: correcciones de confianza (esquemas, contador Alumnos, «Nuevo mensaje», descripción colapsable), «Pendientes de hoy» con conteos reales, menú reagrupado con contadores y asistencia precargada al entrar.
- Issues abiertos: #1 Expediente, #2 dashboard profesor (Fases 1-3 publicadas; quedan fases 4-5), #3 repo reconstruible (falta verificación en espejo) y #7 API Android. #8 cerrado con Fase 69; #4 cerrado con Fase 67; #5/#6 cerrados con Fase 64.
- Documentación por fase en [`docs/`](docs/README.md).

## Qué hace

### Panel docente
- **Inicio y Ahora**: resumen del día, clase en curso o próxima, secuencia
  didáctica que toca según la fecha.
- **Asistencia**: pase de lista por grupo, reporte diario y ranking de
  ausentismo.
- **Alumnos**: altas, edición, bajas y reactivaciones, buscador sin acentos,
  botón «Ver como alumno» (vista previa de solo lectura del portal).
- **Administrar alumnos**: tabla filtrable de cuentas (activar/desactivar,
  restaurar contraseña, foto, crear cuenta, alumnos sin cuenta).
- **Calificaciones**: libro por periodo con actividades, promedios y
  sincronización con Google Classroom.
- **Tareas**: crear, calificar (también en masa), comentar y eliminar con
  confirmación; entregas de los alumnos con archivos.
- **Planeación**: secuencias por tema, mensuales y de periodo (sesiones con
  fecha, marca de sesión realizada, observación y plan diario generado con
  Gemini), integradas con Google Drive/Docs.
- **Mensajes**: correo interno alumno↔maestro, chat grupal por grupo,
  supervisión docente y **moderación en tiempo real con Gemini**
  (tolerancia cero: el mensaje ofensivo se elimina, se advierte al autor y
  queda copia en Supervisión; el maestro puede restaurar o bloquear).
- **Calendario, Horarios, Observaciones, Exámenes, Reportes, Promoción de
  ciclo y Configuración** (escuela, CCT, periodos, usuarios, logo).

### Portal del alumno
- Inicio con tarjetas según nivel: **Primaria** con tema infantil y
  **Secundaria/Bachillerato** con tema moderno.
- Mi calendario, asistencia, compañeros de clase, Mi nube (archivos en
  Google Drive), mensajes, chat grupal y tareas.
- Tarjeta «Mis tareas de Classroom» para Secundaria/Bachillerato.
- Horario ilustrativo de Informática/Computación/Cultura Digital y, para
  Secundaria/Bachillerato, **Mi bóveda** sin PIN extra con aviso claro de
  que el maestro admin puede verla para ayudar a recuperar cuentas.
- Foto de perfil opcional, visible solo para compañeros y profesores.

## Estructura

```
index.php            Interfaz completa (panel docente + portal del alumno)
styles.css           Todos los estilos
auth.php             Sesiones y validación de acceso
lib.php              Helpers sin secretos (db, responder_json/error)
sql/esquema-base.sql Esquema base MySQL (sin datos)
config.example.php   Plantilla de configuración (sin secretos)
api/                 Endpoints PHP por módulo (alumnos, asistencia,
                     calificaciones, tareas, mensajes, planeación,
                     secuencias, Classroom, cuentas, calendario…)
js/                  JavaScript por vista (app-*.js)
uploads/perfiles/    Fotos de perfil (protegido con .htaccess)
docs/                Documentación y planeación por fase
privacidad.html      Página pública de privacidad (OAuth Google)
terminos.html        Página pública de términos (OAuth Google)
app/version.json     Versión de la app Android (el APK no va en este snapshot)
```

## Instalación

1. Hosting con **PHP 8** y **MySQL** (funciona en hosting compartido).
2. Sube los archivos a la raíz web (`htdocs` o `public_html`).
3. Copia `config.example.php` como **`config.php`** y completa:
   - Base de datos MySQL (host, nombre, usuario, contraseña).
   - Google: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` y
     `GOOGLE_REFRESH_TOKEN` (Classroom, Drive y Docs).
   - `GEMINI_API_KEY` para moderación y planes.
   - `BOVEDA_ALUMNOS_LLAVE`: base64 de 32 bytes aleatorios, generada una
     vez; guardarla también en la Bóveda personal de Josué.
4. Crea la base de datos e importa `sql/esquema-base.sql`. Las tablas y
   columnas posteriores se aseguran desde el código al usarse
   (migraciones aditivas, sin borrar datos existentes). Para recuperar
   producción, importa en su lugar el respaldo SQL semanal más reciente.
5. Crea/restaura el usuario maestro en la tabla `usuarios` (rol `master`,
   activo=1, contraseña como SHA-256 hexadecimal) o restaura el respaldo.
6. Entra y configura escuela, grupos y alumnos desde el panel.

### Recuperación si se pierde el hosting
1. Clona este repo y sube todo excepto `config.php` real, APK y respaldos.
2. Crea MySQL, importa el respaldo SQL semanal; si no hay respaldo, importa
   `sql/esquema-base.sql` (recupera estructura, no datos históricos).
3. Copia `config.example.php` como `config.php` y completa secretos desde
   la Bóveda personal: MySQL, Google, Gemini y `BOVEDA_ALUMNOS_LLAVE`.
   Sin la llave de bóveda, sus registros restaurados no se pueden descifrar.
4. Verifica login docente/alumno, asistencia, mensajes, Classroom/Drive,
   Gemini y Bóvedas de alumnos antes de abrirlo a la escuela.

> ⚠️ **`config.php` nunca se sube al repositorio**: contiene la contraseña
> de MySQL, los secretos de Google y la clave de Gemini. Está en
> `.gitignore`.

## Seguridad y privacidad

- Sesiones PHP del servidor; el rol nunca se confía al cliente.
- La vista previa «Ver como alumno» es de **solo lectura en el servidor**:
  ninguna acción se ejecuta en nombre del alumno.
- Moderación automática de mensajes con copia supervisada y borrado suave
  recuperable por el maestro.
- Fotos y datos de alumnos visibles solo dentro de la escuela, nunca
  públicos.

## Desarrollo

- Cada mejora se construye por fases, se sube como paquete y se verifica en
  vivo antes de cerrarse; la versión se muestra en el pie del sistema.
- Los recursos llevan `?v=N` para evitar caché viejo tras cada subida.

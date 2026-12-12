# Gestión Escolar

Sistema web de gestión escolar del **Centro Escolar Veracruz**, creado por el
**Ing. Josué Hernández Loyo**. Panel docente y portal del alumno en
PHP/MySQL, sin frameworks: PHP 8, JavaScript y CSS propios.

Versión actual: **v3.2.77** (en vivo).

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
- Foto de perfil opcional, visible solo para compañeros y profesores.

## Estructura

```
index.php            Interfaz completa (panel docente + portal del alumno)
styles.css           Todos los estilos
auth.php             Sesiones y validación de acceso
config.example.php   Plantilla de configuración (sin secretos)
api/                 Endpoints PHP por módulo (alumnos, asistencia,
                     calificaciones, tareas, mensajes, planeación,
                     secuencias, Classroom, cuentas, calendario…)
js/                  JavaScript por vista (app-*.js)
uploads/perfiles/    Fotos de perfil (protegido con .htaccess)
```

## Instalación

1. Hosting con **PHP 8** y **MySQL** (funciona en hosting compartido).
2. Sube los archivos a la raíz web (`htdocs` o `public_html`).
3. Copia `config.example.php` como **`config.php`** y completa:
   - Base de datos MySQL (host, nombre, usuario, contraseña).
   - Google: `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` y
     `GOOGLE_REFRESH_TOKEN` (Classroom, Drive y Docs).
   - `GEMINI_API_KEY` para moderación y planes.
4. Crea la base de datos vacía; las tablas se aseguran desde el código al
   usarse (migraciones aditivas, sin borrar datos existentes).
5. Entra con el usuario maestro inicial y configura escuela, grupos y
   alumnos desde el panel.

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

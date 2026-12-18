<?php
/* ==========================================================================
   index.php — Gestión Escolar V 3.2 (Fase 7; Fase 7b; Fase 8; Fase 9; Fase 10;
   Fase 19: barra de estado azul con usuario, reloj y salida;
   Fase 21: espacio del alumno con registro, entrada y panel de asistencia;
   Fase 22: bienvenida con dos espacios (Profesores y Alumnos), vista
   «Administrar alumnos» y Configuración como panel de tarjetas;
   Fase 29: vista «Mensajes» del maestro (14ª) y sección «Mensajes»
   del alumno (6ª), con campana de notificaciones en ambas barras;
   Fase 30: bienvenida rediseñada (tarjeta centrada con pestañas
   Alumnos/Docentes y ojo para ver la contraseña en el login y en el
   registro); Fase 30b: el ojo de la contraseña ya no estorba al escribir
   (zona de clic chica y el foco vuelve al campo con el cursor al final);
   Fase 30c: se quita el bloqueo de mousedown de la 30b porque impedía
   que el ojo revelara la contraseña; Fase 30d: la regla .login-ojo
   vuelve exactamente a la de la Fase 30 (sin display:flex ni tamaño
   fijo); Fase 30e: el ojo lleva tamaño fijo de 32x32 para que la
   regla genérica button { width: 100% } no lo estire a todo el campo
   (verificado con ratón real); Fase 31: rediseño del dashboard del
   profesor (barra superior compacta con breadcrumb, buscador Ctrl+K,
   fecha, campana y perfil; logo y versión al menú lateral; saludo con
   nombre y rol reales; tarjetas de Inicio como resúmenes vivos; un
   solo reloj de 24 h en el bloque de clase; se quita el reloj del
   encabezado y su tarjeta de Configuración); Fase 32: vista
   «Promoción» del maestro (15ª); Fase 33: ancho completo sin espacios
   muertos (se quitan los topes de ancho: 1240px de .app, 1180px de
   .alu-portal y 980px de .alu-consola; el login sigue en su tarjeta
   centrada de 460px); Fase 34: Mensajes — alcance masivo en el
   redactar, pestaña «Por alumno», contadores y «Clasificar
   pendientes» en Supervisión, filtro «Alumno» por nombre, hilo de
   conversación completo al abrir un mensaje y botón «Eliminar» en
   cada fila de Supervisión); Fase 35: rediseño del panel del
   profesor (scroll al cambiar de vista, barra superior con la
   búsqueda ancha y el perfil a la derecha, Calendario en línea,
   paginación en Alumnos y Administrar alumnos, zona de peligro para
   «Eliminar cuenta», frase duplicada de Reportes, ayuda de
   Promoción, tarjetas de foto/logo contenidas; se quedan los dos
   relojes —el de Ahora y el de Inicio— por decisión de Josué
   10 dic 2026); Fase 35b: corrección de la verificación en vivo de
   la 35 (10 dic 2026 10:44–11:05): los botones del Calendario van
   en una fila (la dirección de columna venía de .card, no del ancho),
   los campos Propósito/Evaluación de Planeación sí se ensanchan (la
   regla de la 35 perdía en especificidad), la campana vuelve a ser
   coherente (distintivo = lista = pie, con el mismo WHERE), Responder
   prellena aunque el destinatario no esté en el roster activo,
   Enviados muestra la marca «Eliminado», Supervisión sin resultados
   guía a «Nuevo mensaje», y acción «Restaurar» + auditoría de
   borrados (los 7 mensajes marcados «Eliminado por master» a las
   08:48 sin clic se restauran en vivo tras la subida). Fase 36:
   moderación en tiempo real de Gemini + control del docente (primera
   de la v3.2): clasificación estricta con 4 etiquetas (urgente,
   revisar, alerta, normal), borrado suave + advertencia automática
   cuando es urgente, bloqueo por alumno/grupo/general en la pestaña
   «Control», filtro «Moderación» y contadores «Alertas» y
   «Automáticos» en Supervisión, columnas «Estado» y
   «Auto-eliminados» en «Por alumno»; la versión vive en la variable
   $VERSION_SITIO (distintivo + título; el pie del alumno la usará en
   la Fase 37). Fase 37: rediseño del panel del alumno (segunda de la
   v3.2): saludo con nombre + apellidos (nombre_mostrar del servidor),
   foto arriba a la izquierda, «Salir» pasa a «Cerrar sesión» (el de
   la tarjeta se quita), barra de marca con logo + «Gestión Escolar»
   + distintivo v3.2 + «Centro Escolar Veracruz», «Mis archivos» pasa
   a «Mi nube» con carpetas anidadas, Mensajes en 3 columnas (carpetas
   / lista / lectura), «Chat grupal» por grupo con presencia solo con
   el chat abierto y moderación de la Fase 36 desde el primer día, y
   pie del alumno con la versión completa ($VERSION_COMPLETA =
   v3.2.58; el pie del maestro también la lleva).
   Punto de entrada de la app PHP. Sirve el frente (login + vistas Inicio,
   Alumnos, Asistencia, Observaciones, Horarios, Ahora, Reportes,
   Calificaciones, Exámenes, Planeación, Calendario, Configuración,
   Administrar alumnos y Mensajes); los datos llegan por fetch a los endpoints de
   api/. No hay lógica PHP aquí:
   todo el trabajo lo hacen js/ y api/.
   Al subirlo a gestionescolarcev.infinityfreeapp.com/htdocs, abrir
   https://gestionescolarcev.infinityfreeapp.com/ muestra esta página.
   ========================================================================== */
/* Fase 36: la versión vive en una sola variable para que el distintivo,
   el título y el pie (el del alumno lo usa en la Fase 37) siempre
   digan lo mismo. Los recursos llevan su propio ?v (58 en esta fase).
   Fase 37: la versión COMPLETA (v3.2.58) sale de $VERSION_SITIO más el
   contador de recursos $VERSION_RECURSOS: el pie del alumno y el del
   maestro la usan, y el distintivo sigue siendo solo $VERSION_SITIO
   (decisión 13: el pie ya lleva la versión completa, el distintivo no
   la repite).
   Fase 37b: corrección de la verificación en vivo de la 37 (recursos
   en 59, versión completa v3.2.59). La lista del correo ya no se
   oculta al leer (la clase msg-alu-leyendo + CSS la oculta solo en
   móvil); la tarjeta del alumno ya no salta a dos filas (datos sin
   mínimo de 140 px); las carpetas de «Mi nube» son más anchas y su
   nombre ya no se rompe letra a letra. La presencia «en línea» ya se
   re-renderizaba en cada refresco de 30 s: la desviación del paso 5
   fue la sesión compartida de las dos cuentas de prueba en el mismo
   Chrome, no el refresco (ver README).
   Fase 38: «Vaciar bandeja» por alumno (cuarta de la v3.2, recursos
   en 60, versión completa v3.2.60): botón por alumno en «Por alumno»
   y en Supervisión que borra de una vez su Entrada + Enviados (solo
   1 a 1, sin chat grupal), borrado suave con confirmación con nombre
   y conteo y auditoría de una entrada; el ojito de las contraseñas
   se cambia por una casilla «Mostrar contraseña» debajo de cada caja
   (login y registro); las carpetas de «Mi nube» se quitan por el
   momento (lista plana con ?todos=1; tabla y endpoints intactos para
   que puedan volver); el pie del alumno baja al pie de página (antes
   era hijo de .alu-cuerpo y en escritorio subía a la fila del
   encabezado). Gemini no se toca.
   Fase 39: «Zona de tareas» (quinta de la v3.2, recursos en 61,
   versión completa v3.2.61): el maestro crea tareas para un grupo
   (título, instrucciones, fecha de entrega, tipo de entrega, puntos,
   rasgo y tema), los alumnos entregan archivos (desde «Mi nube» o
   subiendo uno nuevo) y/o texto, el maestro califica de 0 a 10 y la
   nota cae en Calificaciones con su tema (origen 'Tarea'), y los
   comentarios son privados (solo ese alumno y el maestro). La tarea
   se cierra al llegar la fecha de entrega, sin tardías; el maestro
   puede extenderla. Gemini vigila el texto de las entregas y de los
   comentarios del alumno con el mismo estándar estricto de la Fase
   36 (tolerancia cero). La campana avisa al maestro al entregar y
   al alumno al calificar, devolver o comentar. Nueva vista del
   maestro «Tareas» (16.ª) y octava sección del alumno «Tareas».
   La sincronización con Classroom no se toca: las notas de estas
   tareas son locales.
   Fase 39b: corrección de la verificación en vivo de la 39
   (recursos en 62, versión completa v3.2.62). Las llamadas POST del
   maestro en js/app-tareas.js ahora llevan `accion` en `params`
   (la URL), como Mensajes, porque api/tareas.php la lee de $_GET;
   antes iba solo en el cuerpo JSON y crear/editar/archivar/
   eliminar/calificar/devolver/comentar/restaurar respondían
   «Acción no válida». El `panel` ya se leía bien del cuerpo JSON en
   POST (con respaldo al de la URL), así que el servidor no cambia.
   Fase 39c: corrección de la moderación de tareas (recursos en 63,
   versión completa v3.2.63). El clasificador de tareas usa el
   contrato real de gemini_lib.php como Mensajes (texto devuelto y
   reintentos por defecto) y la pestaña «Por calificar» gana el botón
   «Clasificar pendientes» para retomar entregas/comentarios sin
   clasificar. También se corrigen la caja de comentarios aplastada,
   la etiqueta de campana cuando hay nota y comentario, y respuestas
   viejas de la lista tras abrir un aviso.
   Fase 40: editar alumno y buscador en Alumnos (recursos en 64,
   versión completa v3.2.64). Cada fila gana «Editar» (nombre y
   apellidos precargados; el servidor actualiza alumnos y su historia
   por nombre —calificaciones, asistencia y observaciones— en una
   transacción) y los filtros un buscador «Buscar alumno…» con
   resultados aproximados al teclear (sin mayúsculas ni acentos, por
   palabras). Nació de un alumno importado de Classroom con todo su
   nombre en el campo de nombres y apellidos vacíos, que bloqueaba
   el guardado de asistencia; ese error ahora dice quién es y dónde
   corregirlo. Fase 41: chat grupal en tiempo real para el profesor
   (recursos en 65, versión completa v3.2.65). Mensajes gana la
   pestaña «Chats grupales»: lista de grupos con último mensaje, en
   línea y pausa, y la conversación de cada grupo en vivo con sondeo
   incremental cada 5 s (solo mensajes nuevos desde el último id),
   marcas de moderación visibles, escribir en el chat y
   pausar/reactivar el grupo desde ahí. Reutiliza chat_enviar,
   chat_eliminar, chat_restaurar y bloquear/desbloquear; acciones
   nuevas de solo lectura chat_grupos y chat_docente.
   Fase 42: calificación masiva y borrado de tareas (recursos en 66,
   versión completa v3.2.66). En el detalle de una tarea, «Calificar
   todas» aplica una misma nota a todas las entregas vigentes con
   confirmación de conteo; en la lista, casillas de selección con
   «Eliminar seleccionadas (N)» y «Eliminar todas» con confirmación
   reforzada y total exacto. Eliminar una, varias o todas borra de
   verdad de la base de datos (entregas, comentarios, enlaces de
   archivo y notas de Calificaciones), siempre tras la advertencia de
   que no se puede deshacer; los archivos de «Mi nube» no se tocan.
   Fase 42b: corrección de la verificación en vivo de la 42
   (recursos en 67, versión completa v3.2.67). Las 6 confirmaciones
   de js/app-tareas.js dejan el diálogo nativo del navegador, que
   el Chrome de Josué descartaba como cancelado en automatización
   (Windows A y B), y pasan al brindis de confirmación dentro de la
   página (showToast con «Sí, …» / «Cancelar», patrón Fases
   22/35b), con los mismos textos exactos y la doble confirmación
   de «Eliminar todas» en dos brindis seguidos. Sin cambios de
   servidor: sigue exigiendo confirmar: true.
   Fase 43: dashboards de Inicio por nivel (recursos en 68, versión
   completa v3.2.68), rebasada sobre la 42b: Primaria infantil
   (Nunito, fondo suave, tarjetas muy redondeadas con acento alegre
   por bloque) y Secundaria moderna (Inter, bordes 14–16 px,
   acentos índigo/esmeralda sobrios); Bachillerato usa el tema de
   Secundaria. La sección Inicio no cambia de HTML: mismos ids,
   onclick y disabled. El JS pone data-nivel en #alu-seccion-inicio
   según el nivel de la sesión y todo el CSS nuevo cuelga de esos
   selectores, con breakpoints 992/600 en ambos temas.
   Fase 44: coherencia visual (recursos en 69, versión completa
   v3.2.69) desde la auditoría externa UI/UX del 11 dic 2026:
   correcciones CSS del portal del alumno (ALU-01 a ALU-09) y de
   Ahora / Administrar alumnos (DOC-01 a DOC-03) en un bloque al
   final de styles.css, más DOC-03 (clase alu-form-cuenta en el
   formulario «Crear cuenta para un alumno») y DOC-04 (style inline
   margin-top:14px sustituido por la clase mt-16 en 4 encabezados)
   en este archivo. Sin cambios de ids, onclick ni funciones JS;
   el JS de Ahora ya dejaba #rel-planeacion-ahora vacío (DOC-01).
   Fase 45: información de Google Classroom en el Inicio del
   alumno de Secundaria/Bachillerato (recursos en 70, versión
   completa v3.2.70). Tarjeta nueva «Mis tareas de Classroom»
   (#alu-tarjeta-classroom, oculta por defecto) que el JS solo
   pide y muestra en el tema de Secundaria si el grupo tiene
   curso mapeado en classroom_map; endpoint nuevo de solo lectura
   api/classroom-alumno.php con caché por curso (30 min) y
   fail-open total. En Primaria nunca aparece.
   Fase 47: secuencias didácticas de periodo (recursos en 71,
   versión completa v3.2.71). Sección «Secuencias de periodo» en
   Mis secuencias: importación estructurada a BD (tabla aditiva
   secuencia_sesiones, tipo 'periodo'), siembra idempotente de las
   4 secuencias reales del Periodo 2 (1°, 2°, 3° A, 3° B), progreso
   «N de M realizadas» con observación por sesión y plan diario por
   sesión. Ahora lee la sesión del día desde la BD (periodo en
   rango > mensual > nada). El formulario de carga gana el campo
   Periodo y el mes deja de ser obligatorio si viene periodo.
   Fase 47b: corrección de la verificación en vivo de la 47
   (recursos en 72, versión completa v3.2.72). Marcar realizada,
   guardar observación y cambiar de detalle no respondían de
   forma visible ni persistían: auto-asegurado sin DDL en el
   camino caliente, fecha_fin asegurada antes de listar, estado
   visible en página, tiempo límite por petición, delegación de
   clics con guarda anti-doble y actualización en sitio con el
   progreso que el servidor confirma guardado.
   Fase 47c: diagnóstico de raíz de la 47/47b (recursos en 73,
   versión completa v3.2.73). El código JS/PHP del guardado era
   correcto (reproducido en local); la causa era el bloqueo de
   archivo de la sesión PHP: sin session_write_close tras leerla,
   cada petición lo retenía hasta terminar y el guardado se
   formaba detrás de las listas simultáneas de «Mis secuencias»
   (BD + Drive + periodo) hasta agotar el tiempo límite. Ahora
   sesion_actual() y alu_sesion_() liberan el bloqueo tras leer.
   Además: detalle sin desplazamiento animado, tarjeta activa sin
   re-renderizar la lista, aviso inmediato al guardar, toasts que
   no interceptan clics y botones de periodo con altura táctil.
   Fase 48: Administrar alumnos pasa de tarjetas a tabla con
   filtros (recursos en 74, versión completa v3.2.74). Pedido de
   Josué: las tarjetas no son eficientes. Tabla con foto, alumno,
   grupo, usuario, estado de cuenta, estado del alumno y las
   mismas acciones; filtros combinados en el cliente (buscador
   sin acentos, nivel, grado y estado: pendiente, activa,
   desactivada, alumno dado de baja y sin cuenta), contador de
   resultados y orden por alumno o grupo. El endpoint listar
   añade sin_cuenta (aditivo).
   Fase 49: vista previa «Ver como alumno» (recursos en 75, versión
   completa v3.2.75), pedida por Josué. Botón por fila en Alumnos
   que abre el panel del alumno tal como lo ve él, en solo lectura
   real: la marca vive en la sesión docente (sin crear sesión de
   alumno ni tocar contraseñas), banda permanente «Estás viendo
   como … · Solo lectura» con salida que regresa a #alumnos, y
   bloqueo de escritura en el servidor en todos los endpoints del
   alumno (mensajes, chat, tareas, nube, foto, asistencia). No
   marca leídos ni presencia. Funciona de baja o sin cuenta.
   Fase 50: coherencia visual R3 Fase 1 (recursos en 76, versión
   completa v3.2.76), auditoría externa pedida por Josué. Solo CSS
   al final de styles.css (R3-01 a R3-09): buscador con estilo de
   input, filtros móviles a todo ancho, separación entre botones
   apilados, selector de archivo CEV, «Foto» como botón, columna
   Usuario oculta en Administrar alumnos, etiquetas a 12 px y foco
   visible reforzado. R3-07 sin cambio a propósito (ver README).
   Fase 51: coherencia visual R3 Fase 2 (recursos en 77, versión
   completa v3.2.77), visto bueno de Josué tras probar la Fase 1.
   CSS al final de styles.css (R3-10 a R3-16): pestañas de Mensajes
   en control segmentado con scroll interno en móvil, sub-pestañas
   de Planeación subordinadas sin subtítulo repetido, descripciones
   largas a 3 líneas en móvil desplegables al tocar, etiquetas de
   formulario con altura uniforme, estados cargando/vacío/error con
   un solo aspecto, primera columna de tabla fija en móvil y áreas
   táctiles de 44 px. Único HTML decorativo: clase desc-larga con
   tabindex en 4 descripciones.
   Fase 52: coherencia visual R3 Fase 3 (recursos en 78, versión
   completa v3.2.78), visto bueno de Josué tras probar la Fase 2.
   Eficiencia y mantenimiento (R3-17 a R3-22): plan de consolidación
   de CSS y plan de migración de onclick solo documentados (README),
   inline seguros a clases utilitarias, tokens de diseño en :root,
   preconnect de fuentes y movimiento reducido global. Sin cambios
   de ids, clases funcionales, onclick ni funciones JS.
   Fase 53: coherencia visual R3 Fase 4 (recursos en 79, versión
   completa v3.2.79), visto bueno de Josué tras probar la Fase 3.
   Accesibilidad y cierre de la auditoría (R3-23 a R3-25): contraste
   WCAG AA medido y ajustado solo donde faltaba, semántica y
   etiquetas (h1 del panel docente, role=tab/aria-selected en
   pestañas, aria-label donde faltaba) y lista de verificación
   final en el README. Sin cambios de ids, clases funcionales ni
   onclick; en JS solo se sincroniza aria-selected.
   Fase 54: asistencia offline (recursos en 80, versión completa
   v3.2.80), aprobado por Josué 12 dic 2026. Sin internet, la toma
   se guarda en cola en el equipo y se sincroniza al volver la
   señal; la última lista queda en caché para capturar sin señal.
   En conflicto gana la captura más reciente y se avisa en pantalla.
   Fase 61: Misión y Visión del CEV en la ventana de login
   (recursos en 82, versión completa v3.2.82), textos tomados de
   la foto de los carteles de la escuela que envió Josué.
   Fase 65: información institucional pública de Facebook CEV en login
   (recursos en 85, versión completa v3.2.85), sin correo personal.
   Fase 66: login como página de escuela, información a la izquierda
   y acceso a la derecha (recursos en 86, versión v3.2.86).
   Fase 67: límite intentos login alumno + aviso profesor (recursos 87, v3.2.87).
   Fase 68: dashboard profesor, Inicio útil issue #2 Fase 1 (recursos 88, v3.2.88).
   Fase 69: emoticones estándar en mensajes del alumno, issue #8 (recursos 89, v3.2.89).
   Fase 70: dashboard profesor issue #2 Fases 2+3 del desarrollador B
   (commits 17d080c/18a048f), integrada sobre Fase 69 (recursos 90, v3.2.90). */
$VERSION_SITIO = 'v3.2';
$VERSION_RECURSOS = 90;
$VERSION_COMPLETA = $VERSION_SITIO . '.' . $VERSION_RECURSOS;
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Gestión Escolar <?= $VERSION_SITIO ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600;700&family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="styles.css?v=90">
</head>
<body>
<!-- Pantalla de login (control de acceso). Se muestra antes que la app;
     la app (.app) arranca oculta y solo se muestra tras validar la sesión. -->
<!-- Pantalla de bienvenida (Fase 22; Fase 30: rediseño con la imagen de
     referencia «Bienvenidos a Centro Escolar Veracruz»). Una sola
     tarjeta centrada con pestañas «Alumnos» / «Docentes» (la de
     Alumnos, activa por defecto, como en la imagen); los formularios
     y los flujos son los mismos de la Fase 21/21b y la Fase 22, con
     los mismos ids y manejadores, solo cambia la presentación. Cada
     error aparece dentro de su propio panel. SIN enlace para
     recuperar la contraseña (decisión de Josué 9 dic 2026: no hay
     método para restablecerla ni lo habrá; se restablece desde
     Administrar alumnos) y SIN contacto de soporte (la imagen trae
     un correo de soporte inventado, que no es un contacto real y no
     se copia). SIN casilla para recordar la sesión: no tiene
     comportamiento real (la sesión es la cookie PHP +
     sessionStorage) y no se agrega ningún botón muerto. Las
     contraseñas llevan una casilla «Mostrar contraseña» debajo de
     cada caja (Fase 38; antes un ojo, Fases 30–30e, que estorbaba al
     hacer clic en la caja). -->
<div id="pantalla-login" class="login-pantalla login-bienvenida">
 <div class="login-escuela-layout">
  <div class="login-bienvenida-cabecera">
    <img id="login-logo" style="display:none;" alt="Logo de la escuela">
    <div class="badge-icon" id="login-badge-icon"><i class="bi bi-mortarboard-fill"></i></div>
    <p class="login-escuela">CENTRO ESCOLAR VERACRUZ</p>
    <h1>Bienvenidos a Centro Escolar Veracruz</h1>
    <p class="desc">Inicia sesión para ingresar a la plataforma</p>
  </div>
  <main class="login-acceso" aria-label="Acceso a Gestión Escolar">
  <div class="card login-card login-tarjeta-unica">
    <div class="login-tabs" role="tablist" aria-label="Tipo de usuario">
      <button type="button" class="login-tab activo" id="login-tab-alumno" role="tab" aria-selected="true" onclick="loginCambiarTab_('alumno')"><i class="bi bi-mortarboard-fill"></i> Alumnos</button>
      <button type="button" class="login-tab" id="login-tab-maestro" role="tab" aria-selected="false" onclick="loginCambiarTab_('maestro')"><i class="bi bi-person-workspace"></i> Docentes</button>
    </div>
    <div class="login-panel" id="login-panel-alumno" role="tabpanel">
      <p class="desc">Escribe tu correo o usuario y tu contraseña.</p>
      <label for="alu-login-identificador">Correo o usuario</label>
      <div class="login-campo-icono">
        <i class="bi bi-envelope"></i>
        <input type="text" id="alu-login-identificador" placeholder="Tu correo o tu usuario" autocomplete="username" onkeydown="aluEntrarEnter(event)">
      </div>
      <label for="alu-login-contrasena">Contraseña</label>
      <div class="login-campo-pass">
        <i class="bi bi-lock"></i>
        <input type="password" id="alu-login-contrasena" placeholder="Tu contraseña" autocomplete="current-password" onkeydown="aluEntrarEnter(event)">
      </div>
      <label class="login-mostrar"><input type="checkbox" onchange="loginMostrarContrasena_(this, 'alu-login-contrasena')"> Mostrar contraseña</label>
      <button type="button" class="btn-accent login-entrar" id="alu-btn-entrar" onclick="aluEntrar(this)">Entrar <i class="bi bi-arrow-right"></i></button>
      <div id="alu-login-estado" class="estado-msg"></div>
      <div class="alumno-enlace">
        <button type="button" class="btn-alumno-sec" onclick="aluIrRegistro()">¿No tienes cuenta? Regístrate aquí</button>
      </div>
    </div>
    <div class="login-panel" id="login-panel-maestro" role="tabpanel" style="display:none;">
      <p class="desc">Entra con tu usuario de maestro.</p>
      <label for="loginUsuario">Usuario</label>
      <div class="login-campo-icono">
        <i class="bi bi-person"></i>
        <input type="text" id="loginUsuario" placeholder="Tu usuario" autocomplete="username" onkeydown="loginEnter(event)">
      </div>
      <label for="loginContrasena">Contraseña</label>
      <div class="login-campo-pass">
        <i class="bi bi-lock"></i>
        <input type="password" id="loginContrasena" placeholder="Tu contraseña" autocomplete="current-password" onkeydown="loginEnter(event)">
      </div>
      <label class="login-mostrar"><input type="checkbox" onchange="loginMostrarContrasena_(this, 'loginContrasena')"> Mostrar contraseña</label>
      <button type="button" class="btn-accent login-entrar" id="btn-login" onclick="intentarLogin()">Entrar <i class="bi bi-arrow-right"></i></button>
      <div id="login-estado" class="estado-msg"></div>
    </div>
  </div>
  </main>
  <section class="login-institucional" aria-label="Información institucional del Centro Escolar Veracruz">
    <p class="login-institucional-eslogan">Por que tus hijos merecen lo mejor</p>
    <p class="login-institucional-niveles">Guardería · Maternal · Preescolar · Primaria · Secundaria · Bachillerato</p>
    <p class="login-institucional-datos">
      <span><i class="bi bi-geo-alt"></i> Av. 5 Ote. #1312, Huatusco, C.P. 94100</span>
      <span><i class="bi bi-telephone"></i> <a href="tel:+522737341350">273 734 1350</a></span>
      <span><i class="bi bi-facebook"></i> <a href="https://www.facebook.com/CentroEscolarVeracruz.1" target="_blank" rel="noopener noreferrer">Facebook CEV</a></span>
    </p>
  </section>
  <section class="login-mision-vision" aria-label="Misión y Visión del Centro Escolar Veracruz">
    <article class="login-mv-tarjeta">
      <h2><span class="login-mv-insignia">Misión</span></h2>
      <p>Formar alumnos competentes para la vida en lo intelectual, lo afectivo y social; coherentes con su entorno en el ejercicio de una libertad responsable y activa para construir un mejor mañana.</p>
    </article>
    <article class="login-mv-tarjeta">
      <h2><span class="login-mv-insignia">Visión</span></h2>
      <p>Una institución con una comunidad comprometida con la excelencia e impulsora del aprendizaje permanente, reconocida por sus logros académicos, la calidad humana y preparación de su personal; influyente y participativa en las demandas sociales del país y del mundo.</p>
    </article>
  </section>
 </div>
</div>

<!-- Pantalla de registro del alumno (Fase 21). Correo, contraseña
     (dos veces), nivel, grado y su nombre del roster. El registro
     queda PENDIENTE hasta que el maestro lo aprueba. -->
<div id="pantalla-alumno-registro" class="login-pantalla" style="display:none;">
  <div class="card login-card panel-alumno">
    <img id="alumno-logo-registro" class="alumno-logo-img" style="display:none;" alt="Logo de la escuela">
    <div class="badge-icon"><i class="bi bi-mortarboard-fill"></i></div>
    <h1>Regístrate</h1>
    <p class="desc">Llena tus datos y busca tu nombre en tu grupo. Tu registro queda pendiente hasta que tu maestro lo apruebe.</p>
    <label for="alu-reg-correo">Tu correo</label>
    <input type="text" id="alu-reg-correo" placeholder="tucorreo@ejemplo.com" autocomplete="email">
    <label for="alu-reg-contrasena">Crea una contraseña (mínimo 6 caracteres)</label>
    <div class="login-campo-pass">
      <input type="password" id="alu-reg-contrasena" autocomplete="new-password">
    </div>
    <label class="login-mostrar"><input type="checkbox" onchange="loginMostrarContrasena_(this, 'alu-reg-contrasena')"> Mostrar contraseña</label>
    <label for="alu-reg-confirmar">Confirma tu contraseña</label>
    <div class="login-campo-pass">
      <input type="password" id="alu-reg-confirmar" autocomplete="new-password">
    </div>
    <label class="login-mostrar"><input type="checkbox" onchange="loginMostrarContrasena_(this, 'alu-reg-confirmar')"> Mostrar contraseña</label>
    <label for="alu-reg-nivel">Tu nivel</label>
    <select id="alu-reg-nivel" onchange="aluAlCambiarNivelRegistro()"></select>
    <label for="alu-reg-grado">Tu grado</label>
    <select id="alu-reg-grado" onchange="aluAlCambiarGradoRegistro()"></select>
    <label for="alu-reg-nombre">Tu nombre</label>
    <select id="alu-reg-nombre"></select>
    <button type="button" class="btn-accent" id="alu-btn-registrar" onclick="aluRegistrar(this)">Enviar mi registro</button>
    <div id="alu-reg-estado" class="estado-msg"></div>
    <div class="alumno-enlace">
      <button type="button" class="btn-alumno-sec" onclick="aluIrLoginAlumno()">Ya tengo cuenta: entrar</button>
      <button type="button" class="btn-alumno-sec" onclick="aluVolverMaestro()">Volver al inicio</button>
    </div>
  </div>
</div>

<!-- Panel del alumno (Fase 21; Fase 25: consola para niños con la
     organización del maestro en pequeño: menú con Inicio, Mi
     calendario y Compañeros de clase. Fase 26: «Mis archivos» (nube
     de Drive) se añade al menú sin rehacer el panel. Fase 28:
     rediseño estilo portal (imagen de referencia «CEV • Portal de
     Alumnos»): barra lateral con el logo, el menú (Inicio, Mi
     calendario, Asistencia, Compañeros de clase, Mis archivos) y la
     tarjeta del usuario con su foto al pie; barra superior con
     saludo, fecha y periodo; Inicio con tarjetas de datos reales
     (Mi clase de hoy con el botón de asistencia, Estado de
     asistencia, Horario del día, Archivos recientes y Compañeros de
     grupo). Sin Tareas, sin Calificaciones, sin Avisos y sin
     buscador (son fases aparte): ningún botón muerto. Fase 29:
     «Mensajes» (6ª sección: Entrada, Enviados, Nuevo mensaje, con
     adjuntos desde «Mis archivos») y campana de notificaciones en la
     barra superior. -->
<div id="pantalla-alumno" class="login-pantalla" style="display:none;">
  <!-- Fase 49: banda permanente de vista previa (solo lectura).
       Oculta salvo cuando el maestro previsualiza a un alumno;
       la pinta aluPintarVistaPrevia_() en js/app-alumno.js. -->
  <div id="alu-vista-previa-banda" class="alu-vista-previa-banda" style="display:none;" role="status">
    <span class="alu-vista-previa-texto"><i class="bi bi-binoculars-fill"></i> <span id="alu-vista-previa-nombre">Estás viendo como alumno · Solo lectura</span></span>
    <button type="button" class="alu-vista-previa-salir" onclick="aluSalirVistaPrevia_()">Salir de la vista previa</button>
  </div>
  <div class="card alu-consola panel-alumno alu-portal">
    <div class="alu-cuerpo">
      <!-- Barra lateral: menú y tarjeta del usuario. Fase 37: el logo ya
           no va aquí (sube a la barra de marca, como en el dashboard
           del profesor); el menú gana «Chat grupal». -->
      <aside class="alu-barra" aria-label="Menú del alumno">
        <nav class="alu-menu" aria-label="Menú del alumno">
          <button type="button" class="alu-nav-btn alu-nav-activo" id="alu-nav-inicio" onclick="aluIrSeccion_('inicio')" aria-current="page"><i class="bi bi-house-door-fill"></i> Inicio</button>
          <button type="button" class="alu-nav-btn" id="alu-nav-calendario" onclick="aluIrSeccion_('calendario')" aria-expanded="false"><i class="bi bi-calendar3"></i> Mi calendario</button>
          <button type="button" class="alu-nav-btn" id="alu-nav-asistencia" onclick="aluIrSeccion_('asistencia')"><i class="bi bi-clipboard-check-fill"></i> Asistencia</button>
          <button type="button" class="alu-nav-btn" id="alu-nav-companeros" onclick="aluIrSeccion_('companeros')"><i class="bi bi-people-fill"></i> Compañeros de clase</button>
          <button type="button" class="alu-nav-btn" id="alu-nav-archivos" onclick="aluIrSeccion_('archivos')"><i class="bi bi-cloud-arrow-up-fill"></i> Mi nube</button>
          <button type="button" class="alu-nav-btn" id="alu-nav-mensajes" onclick="aluIrSeccion_('mensajes')"><i class="bi bi-envelope-fill"></i> Mensajes</button>
          <button type="button" class="alu-nav-btn" id="alu-nav-chat-grupal" onclick="aluIrSeccion_('chat-grupal')"><i class="bi bi-chat-dots-fill"></i> Chat grupal</button>
          <!-- Fase 39: zona de tareas (octava sección del alumno). -->
          <button type="button" class="alu-nav-btn" id="alu-nav-tareas" onclick="aluIrSeccion_('tareas')"><i class="bi bi-list-task"></i> Tareas</button>
          <!-- Fase 63: bóveda del alumno, solo Secundaria/Bachillerato
               (la visibilidad la ajusta bovAjustarVisibilidadAlumno_ y
               el servidor valida el nivel de todos modos). -->
          <button type="button" class="alu-nav-btn" id="alu-nav-boveda" style="display:none;" onclick="aluIrSeccion_('boveda')"><i class="bi bi-safe2-fill"></i> Mi bóveda</button>
          <!-- Issue #5: zona de configuración del alumno (datos de su
               cuenta en solo lectura y cambio de contraseña). -->
          <button type="button" class="alu-nav-btn" id="alu-nav-configuracion" onclick="aluIrSeccion_('configuracion')"><i class="bi bi-gear-fill"></i> Configuración</button>
        </nav>
        <!-- Tarjeta del usuario: su foto (o sus iniciales si no tiene)
             y su grupo; desde aquí cambia su foto. Fase 37: la foto va
             arriba a la izquierda (fila: foto, nombre/grupo, botones
             abajo) y el botón «Cerrar sesión» sale de la tarjeta: el
             único cierre de sesión del panel es el de la barra de
             marca (antes «Salir»). -->
        <div class="alu-usuario">
          <img id="alu-usuario-foto" class="alu-usuario-foto" style="display:none;" alt="Tu foto de perfil" onerror="aluFotoError_(this)">
          <span id="alu-usuario-iniciales" class="alu-usuario-iniciales" aria-hidden="true">?</span>
          <div class="alu-usuario-datos">
            <p class="alu-usuario-nombre" id="alu-usuario-nombre">¡Hola!</p>
            <p class="alu-usuario-grupo" id="alu-usuario-grupo"></p>
          </div>
          <label for="alu-foto-input" class="btn-alumno-sec alu-usuario-foto-btn"><i class="bi bi-camera-fill"></i> Cambiar foto</label>
          <input type="file" id="alu-foto-input" class="alu-arch-input" accept="image/png,image/jpeg" onchange="aluFotoElegir_(this)">
          <button type="button" class="btn-alumno-sec alu-usuario-foto-quitar" id="alu-foto-quitar" style="display:none;" onclick="aluQuitarFoto_(this)">Quitar foto</button>
        </div>
      </aside>
      <div class="alu-principal">
        <!-- Barra de marca (Fase 37): logo CEV + «Gestión Escolar» +
             distintivo v3.2 + «Centro Escolar Veracruz», con la campana
             y «Cerrar sesión» a la derecha, como la barra superior del
             maestro. El logo lo llena cargarLogo_() (clase
             .alumno-logo-img, como los demás); sin logo queda el icono.
             El saludo baja a su propia fila (.alu-barra-superior). -->
        <div class="alu-marca">
          <img id="alumno-logo" class="alumno-logo-img alu-marca-logo" style="display:none;" alt="Logo de la escuela">
          <div class="badge-icon alu-marca-icono"><i class="bi bi-mortarboard-fill"></i></div>
          <span class="alu-marca-titulo">Gestión Escolar</span>
          <span class="version-badge"><?= $VERSION_SITIO ?></span>
          <span class="alu-marca-sub">Centro Escolar Veracruz</span>
          <span class="alu-campana-contenedor">
            <button type="button" class="btn-alumno-sec alu-campana" id="alu-campana" onclick="msgAluCampanaToggle_()" aria-label="Notificaciones"><i class="bi bi-bell-fill"></i> <span class="alu-campana-contador" id="alu-campana-contador" hidden>0</span></button>
            <span class="msg-campana-lista" id="alu-campana-lista" hidden></span>
          </span>
          <button type="button" class="btn-alumno-sec alu-salir" onclick="aluSalir()">Cerrar sesión</button>
        </div>
        <!-- Barra superior: saludo, fecha y periodo (Fase 37: ya sin
             campana ni salida, que subieron a la barra de marca). -->
        <div class="alu-barra-superior">
          <div class="alu-superior-texto">
            <h1 id="alu-panel-nombre">¡Hola!</h1>
            <p class="alu-superior-fecha"><span id="alu-top-fecha">Cargando…</span> · <span id="alu-top-periodo"></span></p>
          </div>
        </div>
        <div class="alu-contenido">
        <!-- Inicio: tarjetas con datos reales. «Mi clase de hoy»
             lleva su tarjeta propia (Fase 25: solo estaba el texto
             dentro de la tarjeta de asistencia) con el botón grande
             de asistencia, siempre lo primero. -->
        <section class="alu-seccion" id="alu-seccion-inicio">
          <div class="alu-tarjetas-inicio">
            <article class="card alu-tarjeta-inicio alu-tarjeta-clase">
              <h2><i class="bi bi-calendar-event"></i> Mi clase de hoy</h2>
              <div id="alu-panel-clase"><p class="desc">Cargando tu clase de hoy…</p></div>
              <button type="button" class="btn-asistencia" id="alu-panel-boton" onclick="aluRegistrarAsistencia(this)" disabled><i class="bi bi-clipboard-check-fill"></i> Registrar mi asistencia</button>
              <div id="alu-panel-estado" class="estado-msg alumno-estado"></div>
            </article>
            <article class="card alu-tarjeta-inicio">
              <h2><i class="bi bi-patch-check-fill"></i> Estado de asistencia</h2>
              <div id="alu-resumen-contenido"><p class="desc">Cargando tu asistencia…</p></div>
            </article>
            <article class="card alu-tarjeta-inicio" id="alu-tarjeta-horario">
              <h2><i class="bi bi-clock-fill"></i> Mi horario de Informática/Computación</h2>
              <div id="alu-horario-contenido"><p class="desc">Cargando tu horario…</p></div>
            </article>
            <article class="card alu-tarjeta-inicio">
              <h2><i class="bi bi-file-earmark-fill"></i> Archivos recientes</h2>
              <div id="alu-recientes-contenido"><p class="desc">Cargando tus archivos…</p></div>
              <button type="button" class="btn-alumno-sec alu-tarjeta-boton" onclick="aluIrSeccion_('archivos')">Ver mi nube →</button>
            </article>
            <article class="card alu-tarjeta-inicio">
              <h2><i class="bi bi-people-fill"></i> Compañeros de grupo</h2>
              <div id="alu-comp-resumen-contenido"><p class="desc">Cargando a tus compañeros…</p></div>
              <button type="button" class="btn-alumno-sec alu-tarjeta-boton" onclick="aluIrSeccion_('companeros')">Ver grupo →</button>
            </article>
            <article class="card alu-tarjeta-inicio" id="alu-tarjeta-boveda" style="display:none;">
              <h2><i class="bi bi-safe2-fill"></i> Mi bóveda</h2>
              <p class="desc">Guarda tus códigos de Google y contraseñas escolares para recuperar tu cuenta si la pierdes.</p>
              <button type="button" class="btn-alumno-sec alu-tarjeta-boton" onclick="aluIrSeccion_('boveda')">Abrir mi bóveda →</button>
            </article>
            <article class="card alu-tarjeta-inicio alu-tarjeta-classroom" id="alu-tarjeta-classroom" style="display:none;">
              <h2><i class="bi bi-google"></i> Mis tareas de Classroom</h2>
              <div id="alu-classroom-contenido"><p class="desc">Cargando tus tareas de Classroom…</p></div>
            </article>
          </div>
        </section>
        <!-- Mi calendario (Fase 24): calendario escolar del alumno
             (solo lectura). El calendario lo decide su nivel:
             Primaria y Secundaria ven el de educación Básica;
             Bachillerato ve el de Bachillerato (DGB). Fase 25: ya no
             se abre con un botón dentro de la sección; el menú «Mi
             calendario» la abre y carga el calendario la primera vez. -->
        <section class="alu-seccion" id="alu-seccion-calendario" style="display:none;">
          <div class="alu-calendario" id="alu-calendario">
            <div id="alu-cal-contenido" style="display:none;">
        <h2 class="alu-cal-titulo" id="alu-cal-titulo">Mi calendario</h2>
        <p class="desc" id="alu-cal-subtitulo"></p>
        <div class="cal-controles alu-cal-controles">
          <button type="button" class="btn-accent" id="alu-cal-btn-ant" onclick="aluCalCambiarMes_(-1)">‹ Anterior</button>
          <h3 class="cal-mes" id="alu-cal-mes-titulo">Cargando…</h3>
          <button type="button" class="btn-accent" id="alu-cal-btn-sig" onclick="aluCalCambiarMes_(1)">Siguiente ›</button>
          <button type="button" class="btn-primary" onclick="aluCalIrAHoy_()">Hoy</button>
        </div>
        <!-- Fase 24b: las fechas clave van ARRIBA del calendario (justo
             después de los controles de mes), no al final de la sección:
             abajo quedaban fuera de la pantalla y al tocarlas sin
             desplazar la vista el toque no llegaba al desplegable. -->
        <button type="button" class="btn-alumno-sec alu-cal-fechas-toggle" id="alu-cal-fechas-toggle" onclick="aluCalToggleFechasClave_()" aria-expanded="false">▸ Fechas clave del ciclo</button>
        <div id="alu-cal-fechas-clave" style="display:none;"><p class="desc">Cargando fechas clave…</p></div>
        <div id="alu-cal-rejilla"><p class="desc">Cargando calendario…</p></div>
        <div class="card" id="alu-cal-detalle-dia"><p class="desc">Toca un día en el calendario para ver sus eventos.</p></div>
        <h3 class="alu-cal-subtitulo">Leyenda</h3>
        <div id="alu-cal-leyenda" class="cal-leyenda"><p class="desc">Cargando leyenda…</p></div>
        <h3 class="alu-cal-subtitulo">Próximos eventos</h3>
        <div id="alu-cal-proximos"><p class="desc">Cargando próximos eventos…</p></div>
      </div>
          </div>
        </section>
        <!-- Asistencia (Fase 28): su historial de asistencia, solo
             lectura, con fecha, estado, nota y quién la pasó (él o su
             maestro). Se carga la primera vez que se abre la sección. -->
        <section class="alu-seccion" id="alu-seccion-asistencia" style="display:none;">
          <h2 class="alu-cal-titulo">Mi asistencia</h2>
          <p class="desc" id="alu-asis-subtitulo">Tus marcas, de la más nueva a la más vieja.</p>
          <div id="alu-asis-estado" class="estado-msg alumno-estado"></div>
          <div id="alu-asis-lista"><p class="desc">Cargando tu asistencia…</p></div>
        </section>
        <!-- Compañeros de clase (Fase 25): todos los compañeros de su
             grupo (mismo nivel y grado), solo con su nombre. Sin chat. -->
        <section class="alu-seccion" id="alu-seccion-companeros" style="display:none;">
          <h2 class="alu-cal-titulo">Compañeros de clase</h2>
          <p class="desc" id="alu-comp-grupo"></p>
          <div id="alu-comp-lista"><p class="desc">Cargando a tus compañeros…</p></div>
        </section>
        <!-- Mi nube (Fase 26: «Mis archivos», la pequeña nube del alumno
             en Drive —carpeta privada «Archivos alumnos» / nivel /
             grado / «Apellidos Nombre»—. Fase 37: se renombra a «Mi
             nube» solo en lo que ve el alumno y se le añaden carpetas
             anidadas con migas: crear, entrar, subir dentro, borrar
             solo si está vacía. Fase 38: las carpetas se quitan por el
             momento (no le funcionaron a Josué): la interfaz de
             carpetas queda oculta y la lista es plana; la tabla, los
             endpoints y las funciones de carpeta siguen intactos para
             que puedan volver. Solo sus archivos: subir, descargar y
             eliminar. Documentos, PDF, imágenes, presentaciones, hojas
             y zip, hasta 10 MB por archivo. -->
        <section class="alu-seccion" id="alu-seccion-archivos" style="display:none;">
          <h2 class="alu-cal-titulo">Mi nube</h2>
          <p class="desc">Tu pequeña nube: aquí guardas tus trabajos. Solo tú los ves.</p>
          <div class="alu-arch-subir">
            <label for="alu-archivo-input" class="btn-alumno-sec alu-arch-elegir"><i class="bi bi-paperclip"></i> Elegir archivo</label>
            <input type="file" id="alu-archivo-input" class="alu-arch-input" onchange="aluArchElegir_(this)">
            <span id="alu-arch-elegido" class="desc">Ningún archivo elegido.</span>
            <button type="button" class="btn-asistencia alu-arch-subir-btn" onclick="aluSubirArchivo_(this)"><i class="bi bi-cloud-arrow-up-fill"></i> Subir</button>
          </div>
          <p class="desc">Documentos, PDF, imágenes, presentaciones, hojas y zip, hasta 10 MB por archivo.</p>
          <div class="alu-arch-carpetas" hidden>
            <div class="alu-migas" id="alu-arch-migas"></div>
            <div class="alu-arch-crear">
              <input type="text" id="alu-carpeta-nombre" class="alu-carpeta-nombre" placeholder="Nombre de la carpeta nueva" maxlength="150" aria-label="Nombre de la carpeta nueva">
              <button type="button" class="btn-alumno-sec" id="alu-carpeta-crear" onclick="aluCrearCarpeta_(this)"><i class="bi bi-folder-plus"></i> Crear carpeta</button>
            </div>
            <div id="alu-arch-carpetas"></div>
          </div>
          <div id="alu-arch-estado" class="estado-msg alumno-estado"></div>
          <div id="alu-arch-lista"><p class="desc">Cargando tus archivos…</p></div>
        </section>
        <!-- Mensajes (Fase 29): bandeja estilo correo (Entrada,
             Enviados, Nuevo mensaje) con adjuntos desde «Mi nube»
             y Responder. Solo uno a uno, sin asunto: a compañeros de
             tu grupo y a tus profesores. Los mensajes no se pueden
             borrar: solo tu maestro puede eliminarlos. Fase 37: la
             bandeja es de 3 columnas en escritorio (carpetas con el
             contador de no leídos / lista / lectura); en el teléfono
             es lista → lectura → «Volver». -->
        <section class="alu-seccion" id="alu-seccion-mensajes" style="display:none;">
          <h2 class="alu-cal-titulo">Mensajes</h2>
          <p class="desc">Escríbeles a tus compañeros de grupo y a tus profesores, como un pequeño correo. Solo ellos y tu maestro ven tus mensajes.</p>
          <div class="msg-alu-correo" id="msg-alu-correo">
            <div class="msg-alu-carpetas" role="tablist" aria-label="Carpetas de mensajes">
              <button type="button" class="msg-tab msg-tab-activo" id="msg-alu-tab-entrada" onclick="msgAluMostrarPestana_('entrada')" role="tab" aria-selected="true">Entrada <span class="msg-alu-contador-carpeta" id="msg-alu-contador-entrada" hidden>0</span></button>
              <button type="button" class="msg-tab" id="msg-alu-tab-enviados" onclick="msgAluMostrarPestana_('enviados')" role="tab" aria-selected="false">Enviados</button>
              <button type="button" class="msg-tab" id="msg-alu-tab-nuevo" onclick="msgAluMostrarPestana_('nuevo')" role="tab" aria-selected="false">Nuevo mensaje</button>
            </div>
            <div id="msg-alu-lista"><p class="desc">Cargando mensajes…</p></div>
            <div class="msg-alu-lectura-col">
              <button type="button" class="btn-alumno-sec msg-alu-volver" id="msg-alu-volver" onclick="msgAluVolverLista_()" hidden>‹ Volver</button>
              <div id="msg-alu-lectura" hidden><div id="msg-alu-lectura-contenido"></div></div>
              <div id="msg-alu-redactar" hidden>
                <p class="msg-alu-bloqueo" id="msg-alu-bloqueo" hidden>El envío de mensajes está bloqueado por tu maestro. Puedes seguir recibiendo mensajes, pero no puedes enviar.</p>
                <div class="alu-campo">
                  <label for="msg-alu-para">Para</label>
                  <select id="msg-alu-para"></select>
                </div>
                <div class="alu-campo">
                  <label for="msg-alu-texto">Mensaje</label>
                  <textarea id="msg-alu-texto" rows="5" maxlength="2000" placeholder="Escribe tu mensaje…" oninput="msgAluContarTexto_()"></textarea>
                  <div class="msg-emoji-barra">
                    <button type="button" class="btn-alumno-sec msg-emoji-boton" id="msg-alu-emoji-boton" onclick="msgEmojiAlternar_('msg-alu-texto', this)" aria-expanded="false" aria-controls="msg-alu-emoji-panel">😊 Emoticones</button>
                    <span class="desc">Se envían como texto, sin imágenes.</span>
                    <span class="desc msg-emoji-contador" id="msg-alu-contador">0 / 2000</span>
                  </div>
                  <div class="msg-emoji-panel" id="msg-alu-emoji-panel" role="group" aria-label="Emoticones para tu mensaje" hidden></div>
                </div>
                <div class="msg-adjuntar">
                  <button type="button" class="btn-alumno-sec" onclick="msgAluElegirAdjunto_()"><i class="bi bi-paperclip"></i> Adjuntar de Mi nube</button>
                  <button type="button" class="btn-alumno-sec" onclick="document.getElementById('msg-alu-subir-input').click()"><i class="bi bi-cloud-upload"></i> Subir archivo</button>
                  <input type="file" id="msg-alu-subir-input" aria-label="Adjuntar archivo" hidden onchange="msgAluSubirAdjunto_(this)">
                  <span id="msg-alu-adjunto-chip" class="msg-chip" hidden></span>
                </div>
                <p class="desc" id="msg-alu-subir-estado" hidden></p>
                <div id="msg-alu-adjuntos-lista" class="msg-adjuntos-lista" hidden></div>
                <div class="msg-lectura-acciones">
                  <button type="button" class="btn-alumno" id="msg-alu-enviar" onclick="msgAluEnviar_()">Enviar</button>
                  <button type="button" class="btn-alumno-sec" onclick="msgAluMostrarPestana_('entrada')">Cancelar</button>
                </div>
              </div>
            </div>
          </div>
        </section>
        <!-- Chat grupal (Fase 37): un chat por grupo (nivel + grado).
             Quién está en línea = solo quien tiene el chat abierto
             (decisión 4); los últimos 100 mensajes con «Ver
             anteriores»; texto + emoticones, sin adjuntos; la
             moderación de la Fase 36 desde el primer día (Gemini
             clasifica cada mensaje y, si es grave, lo borra y advierte
             al autor). El maestro también escribe y modera (desde
             Supervisión) y puede pausar el chat del grupo desde
             «Control» (bloqueo por grupo de la Fase 36). -->
        <section class="alu-seccion" id="alu-seccion-chat-grupal" style="display:none;">
          <h2 class="alu-cal-titulo">Chat grupal</h2>
          <p class="desc" id="msg-chat-grupo">Habla con tu grupo. Solo se ven los mensajes de tu grupo.</p>
          <div class="msg-chat-linea" id="msg-chat-linea"><p class="desc">Cargando quién está en línea…</p></div>
          <div class="msg-chat-lista" id="msg-chat-lista"><p class="desc">Cargando el chat…</p></div>
          <button type="button" class="btn-alumno-sec" id="msg-chat-anteriores" onclick="msgChatVerAnteriores_()" hidden>Ver anteriores</button>
          <p class="msg-alu-bloqueo" id="msg-chat-bloqueo" hidden>El envío de mensajes está bloqueado por tu maestro. Puedes seguir leyendo el chat, pero no puedes escribir.</p>
          <div class="alu-campo">
            <label for="msg-chat-texto">Mensaje</label>
            <textarea id="msg-chat-texto" rows="3" maxlength="2000" placeholder="Escribe tu mensaje… 😊" oninput="msgChatContarTexto_()"></textarea>
            <div class="msg-emoji-barra">
              <button type="button" class="btn-alumno-sec msg-emoji-boton" id="msg-chat-emoji-boton" onclick="msgEmojiAlternar_('msg-chat-texto', this)" aria-expanded="false" aria-controls="msg-chat-emoji-panel">😊 Emoticones</button>
              <span class="desc">Se envían como texto, sin imágenes.</span>
              <span class="desc msg-emoji-contador" id="msg-chat-contador">0 / 2000</span>
            </div>
            <div class="msg-emoji-panel" id="msg-chat-emoji-panel" role="group" aria-label="Emoticones para el chat grupal" hidden></div>
          </div>
          <div class="msg-lectura-acciones">
            <button type="button" class="btn-alumno" id="msg-chat-enviar" onclick="msgChatEnviar_()">Enviar</button>
          </div>
        </section>
        <!-- Sección «Tareas» (Fase 39): octava sección del alumno. -->
        <section class="alu-seccion" id="alu-seccion-tareas" style="display:none;">
          <h2 class="alu-cal-titulo">Tareas</h2>
          <p class="desc">Tus tareas: entrega archivos o texto, ve tu nota y tus comentarios privados.</p>
          <div class="alu-filtros" id="tar-alu-filtros">
            <button type="button" class="alu-chip alu-chip-activo" data-filtro="todas" onclick="tarAluFiltro_('todas')">Todas</button>
            <button type="button" class="alu-chip" data-filtro="pendientes" onclick="tarAluFiltro_('pendientes')">Pendientes</button>
            <button type="button" class="alu-chip" data-filtro="entregadas" onclick="tarAluFiltro_('entregadas')">Entregadas</button>
            <button type="button" class="alu-chip" data-filtro="calificadas" onclick="tarAluFiltro_('calificadas')">Calificadas</button>
            <button type="button" class="alu-chip" data-filtro="cerradas" onclick="tarAluFiltro_('cerradas')">Cerradas</button>
          </div>
          <div id="tar-alu-lista"><p class="tar-vacio">Cargando tus tareas…</p></div>
          <div id="tar-alu-detalle" style="display:none;"></div>
        </section>
        <!-- Bóveda del alumno (Fase 63): solo Secundaria/Bachillerato,
             sin PIN extra. Aviso claro y permanente de quién puede
             verla; aceptación antes del primer guardado. -->
        <section class="alu-seccion" id="alu-seccion-boveda" style="display:none;">
          <h2 class="alu-cal-titulo">Mi bóveda</h2>
          <p class="msg-alu-bloqueo">Tu maestro Josué puede ver estos códigos para ayudarte a recuperar tu cuenta. Nadie más puede verlos. No guardes aquí contraseñas de bancos ni de tus papás: solo de tus cuentas de la escuela.</p>
          <div class="alu-filtros" role="tablist" aria-label="Tipo de registro">
            <button type="button" class="alu-chip alu-chip-activo" id="bov-alu-tab-codigo_google" role="tab" aria-selected="true" onclick="bovAluTipo_('codigo_google')">Códigos de Google</button>
            <button type="button" class="alu-chip" id="bov-alu-tab-contrasena" role="tab" aria-selected="false" onclick="bovAluTipo_('contrasena')">Contraseñas</button>
            <button type="button" class="alu-chip" id="bov-alu-tab-nota" role="tab" aria-selected="false" onclick="bovAluTipo_('nota')">Notas</button>
          </div>
          <p class="desc" id="bov-alu-contador"></p>
          <div id="bov-alu-lista"><p class="desc">Cargando tu bóveda…</p></div>
          <form class="card bov-formulario" id="bov-alu-formulario" onsubmit="event.preventDefault(); bovAluGuardar_(document.getElementById('bov-alu-guardar'));">
            <h3 id="bov-alu-form-titulo">Agregar a Códigos de Google</h3>
            <div class="alu-campo">
              <label for="bov-alu-titulo">Título (ej. Google Classroom)</label>
              <input type="text" id="bov-alu-titulo" maxlength="120" autocomplete="off">
            </div>
            <div class="alu-campo" id="bov-alu-usuario-fila">
              <label for="bov-alu-usuario">Usuario o correo (opcional)</label>
              <input type="text" id="bov-alu-usuario" maxlength="190" autocomplete="off">
            </div>
            <div class="alu-campo">
              <label for="bov-alu-secreto" id="bov-alu-secreto-etiqueta">Código de respaldo</label>
              <textarea id="bov-alu-secreto" rows="2" maxlength="5000" autocomplete="off"></textarea>
            </div>
            <div class="alu-campo" id="bov-alu-nota-fila">
              <label for="bov-alu-nota">Nota (opcional)</label>
              <input type="text" id="bov-alu-nota" maxlength="2000" autocomplete="off">
            </div>
            <p class="bov-acepto" id="bov-alu-acepto-fila">
              <label><input type="checkbox" id="bov-alu-acepto"> Entiendo que mi maestro Josué puede ver lo que guarde aquí para ayudarme a recuperar mi cuenta, y que no debo guardar contraseñas de bancos ni de mi familia.</label>
            </p>
            <div class="msg-lectura-acciones">
              <button type="submit" class="btn-alumno" id="bov-alu-guardar">Guardar en mi bóveda</button>
              <button type="button" class="btn-alumno-sec" onclick="bovAluCancelar_()">Cancelar</button>
            </div>
            <p class="desc" id="bov-alu-estado"></p>
          </form>
        </section>
        <!-- Configuración del alumno (issue #5): datos de su cuenta en
             solo lectura y cambio de su contraseña (base del issue
             #6). Los datos llegan de api/cuentas-alumno.php?accion=
             mi_cuenta, siempre desde la sesión; la foto se sigue
             cambiando desde la tarjeta del usuario en la barra
             lateral. En vista previa el formulario se ve pero el
             servidor bloquea el cambio (403). -->
        <section class="alu-seccion" id="alu-seccion-configuracion" style="display:none;">
          <h2 class="alu-cal-titulo">Configuración</h2>
          <p class="desc" id="alu-config-desc">Los datos de tu cuenta y tu contraseña. Solo tú puedes ver esta información.</p>
          <div class="card alu-config-tarjeta">
            <h3>Mi cuenta</h3>
            <div id="alu-config-datos"><p class="desc">Cargando los datos de tu cuenta…</p></div>
            <p class="desc">Tu foto se cambia desde tu tarjeta, en el menú de la izquierda. Si tu correo o tu usuario están mal, pídele a tu maestro que los corrija.</p>
          </div>
          <form class="card alu-config-tarjeta" id="alu-config-formulario" onsubmit="event.preventDefault(); aluCambiarContrasena_(document.getElementById('alu-config-guardar'));">
            <h3>Cambiar mi contraseña</h3>
            <div class="alu-campo">
              <label for="alu-config-actual">Contraseña actual</label>
              <input type="password" id="alu-config-actual" autocomplete="current-password">
            </div>
            <div class="alu-campo">
              <label for="alu-config-nueva">Contraseña nueva (mínimo 6 caracteres)</label>
              <input type="password" id="alu-config-nueva" autocomplete="new-password">
            </div>
            <div class="alu-campo">
              <label for="alu-config-confirmar">Repite la contraseña nueva</label>
              <input type="password" id="alu-config-confirmar" autocomplete="new-password">
            </div>
            <div class="msg-lectura-acciones">
              <button type="submit" class="btn-alumno" id="alu-config-guardar">Cambiar contraseña</button>
            </div>
            <div id="alu-config-estado" class="estado-msg alumno-estado"></div>
          </form>
        </section>
        </div>
      </div>
    </div>
      <!-- Pie del alumno (Fase 37, punto 8): el portal del alumno no
           tenía pie. Lleva la versión completa y la misma leyenda que
           el del maestro, desde la misma variable $VERSION_COMPLETA.
           Fase 38: el pie sale de .alu-cuerpo (en escritorio es flex
           en fila y el pie subía a la fila del encabezado, arriba a
           la derecha); ahora es hijo de .alu-portal, debajo del
           cuerpo, en escritorio y en móvil. -->
      <footer class="app-footer alu-pie">Gestión Escolar <?= $VERSION_COMPLETA ?> · Creado por Ing. Josué Hernández Loyo</footer>
  </div>
</div>

<div class="app" style="display:none;">

  <!-- BARRA SUPERIOR (Fase 31): sustituye a la barra de estado azul
       (Fase 19) y al encabezado principal duplicado. Solo utilidades
       globales: hamburguesa (móvil), breadcrumb, buscador rápido
       (Ctrl+K), fecha discreta (sin reloj: el único reloj en vivo,
       de 24 h, está en el bloque de clase de Inicio), campana de
       notificaciones y perfil con nombre y rol reales de la sesión. -->
  <div class="barra-superior">
    <button type="button" class="btn-menu" id="btn-menu" aria-label="Abrir menú" aria-expanded="false" aria-controls="menu-principal" onclick="alternarMenu_()"><i class="bi bi-list"></i></button>
    <nav class="migas" id="barra-migas" aria-label="Ruta">Inicio / Panel Principal</nav>
    <!-- Fase 31: buscador rápido de alumnos (Ctrl+K). La lista de
         resultados se llena en js/app-busqueda.js; elegir un alumno
         abre su reporte en la vista Reportes. -->
    <div class="barra-busqueda">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input type="text" id="busqueda-rapida" placeholder="Buscar alumno, grupo o docente... (Ctrl + K)" autocomplete="off" aria-label="Búsqueda rápida de alumnos">
      <span class="busqueda-atajo" aria-hidden="true">Ctrl + K</span>
      <div class="busqueda-resultados" id="busqueda-resultados" hidden></div>
    </div>
    <span class="barra-fecha" id="barra-fecha" title="Fecha de hoy"></span>
    <span class="barra-campana-contenedor">
      <!-- Fase 29: campana de notificaciones (mensajes sin leer y
           avisos destacados de los urgentes de Gemini). El contador
           se oculta cuando es 0 (Fase 31: sin círculo rojo en 0). -->
      <button type="button" class="barra-campana" id="sesion-campana" onclick="msgMaeCampanaToggle_()" aria-label="Notificaciones"><i class="bi bi-bell-fill"></i> <span class="barra-campana-contador" id="sesion-campana-contador" hidden>0</span></button>
      <span class="msg-campana-lista barra-campana-lista" id="sesion-campana-lista" hidden></span>
    </span>
    <span class="barra-perfil">
      <!-- Fase 28: foto del maestro (o sus iniciales si no tiene foto). -->
      <img id="sesion-foto" class="barra-foto" style="display:none;" alt="Tu foto de perfil" onerror="sesionFotoError_(this)">
      <span id="sesion-iniciales" class="barra-iniciales" style="display:none;" aria-hidden="true"></span>
      <span class="barra-perfil-texto">
        <span id="sesion-nombre"></span>
        <span id="sesion-rol" class="barra-perfil-rol"></span>
      </span>
    </span>
    <button type="button" class="btn-salir" onclick="cerrarSesion()">Salir</button>
  </div>

  <!-- Navegación por hash (SPA). Inicio, Alumnos, Asistencia,
       Observaciones, Horarios, Ahora, Reportes, Calificaciones, Exámenes,
       Planeación y Configuración (Fase 7: Planeación mensual). -->
  <div class="app-cuerpo">
  <nav class="menu-navegacion" id="menu-principal" aria-label="Navegación principal">
    <!-- Fase 31: logo y versión arriba del menú lateral (antes estaban
         en el encabezado principal duplicado). El par imagen/icono lo
         maneja cargarLogo_() en js/app-auth.js con #app-badge-icon. -->
    <div class="menu-marca">
      <img id="app-logo" style="display:none;" alt="Logo de la escuela">
      <div class="badge-icon" id="app-badge-icon"><i class="bi bi-mortarboard-fill"></i></div>
      <div class="menu-marca-texto">
        <h1 class="menu-marca-titulo">Gestión Escolar</h1>
        <span class="version-badge"><?= $VERSION_SITIO ?></span>
      </div>
      <p class="menu-marca-sub">Centro Escolar Veracruz</p>
    </div>
    <a class="nav-btn nav-inicio nav-activo" id="nav-btn-inicio" href="#inicio"><i class="bi bi-house-door-fill"></i> Inicio</a>
    <hr class="nav-divisor">
    <p class="nav-seccion" id="nav-sec-hoy">Mi clase</p>
    <div class="nav-grupo" role="group" aria-labelledby="nav-sec-hoy">
      <a class="nav-btn" id="nav-btn-ahora" href="#ahora"><i class="bi bi-clock-fill"></i> Ahora</a>
      <a class="nav-btn" id="nav-btn-asistencia" href="#asistencia"><i class="bi bi-clipboard-check-fill"></i> Asistencia</a>
      <a class="nav-btn" id="nav-btn-observaciones" href="#observaciones"><i class="bi bi-chat-left-text-fill"></i> Observaciones</a>
      <a class="nav-btn" id="nav-btn-horarios" href="#horarios"><i class="bi bi-calendar-week-fill"></i> Horarios</a>
    </div>
    <p class="nav-seccion" id="nav-sec-alumnos">Mis alumnos</p>
    <div class="nav-grupo" role="group" aria-labelledby="nav-sec-alumnos">
      <a class="nav-btn" id="nav-btn-alumnos" href="#alumnos"><i class="bi bi-people-fill"></i> Alumnos</a>
      <a class="nav-btn" id="nav-btn-calificaciones" href="#calificaciones"><i class="bi bi-journal-check"></i> Calificaciones</a>
      <!-- Fase 39: zona de tareas (crear tareas, ver entregas, calificar). -->
      <a class="nav-btn" id="nav-btn-tareas" href="#tareas"><i class="bi bi-list-task"></i> Tareas <span class="nav-contador" id="nav-contador-tareas" hidden>0</span></a>
      <!-- Fase 29: bandeja de mensajes (Recibidos, Enviados,
           Supervisión y Nuevo mensaje). -->
      <a class="nav-btn" id="nav-btn-mensajes" href="#mensajes"><i class="bi bi-envelope-fill"></i> Mensajes <span class="nav-contador" id="nav-contador-mensajes" hidden>0</span></a>
      <a class="nav-btn" id="nav-btn-reporte" href="#reporte"><i class="bi bi-file-earmark-text-fill"></i> Reportes</a>
    </div>
    <p class="nav-seccion" id="nav-sec-planeacion">Planeación y evaluación</p>
    <div class="nav-grupo" role="group" aria-labelledby="nav-sec-planeacion">
      <a class="nav-btn" id="nav-btn-planeacion" href="#planeacion"><i class="bi bi-journal-text"></i> Planeación</a>
      <a class="nav-btn" id="nav-btn-examenes" href="#examenes"><i class="bi bi-patch-question-fill"></i> Exámenes</a>
      <a class="nav-btn" id="nav-btn-calendario" href="#calendario"><i class="bi bi-calendar3"></i> Calendario</a>
    </div>
    <p class="nav-seccion" id="nav-sec-sistema">Sistema</p>
    <div class="nav-grupo" role="group" aria-labelledby="nav-sec-sistema">
      <!-- Issue #2 Fase 3: lo administrativo baja a Sistema, menos prominente (sin cambiar permisos). -->
      <!-- Fase 22: cuentas de acceso de los alumnos (antes en
           Configuración → «Cuentas de alumnos»). -->
      <a class="nav-btn" id="nav-btn-administrar-alumnos" href="#administrar-alumnos"><i class="bi bi-person-badge-fill"></i> Administrar alumnos</a>
      <!-- Fase 32: promoción de ciclo (de grado y de nivel al acabar
           el ciclo o el semestre, por grupo). -->
      <a class="nav-btn" id="nav-btn-promocion" href="#promocion"><i class="bi bi-arrow-up-circle-fill"></i> Promoción</a>
      <!-- Fase 63: bóvedas de alumnos, solo usuario josuehl2 (el
           servidor lo exige y pide reautenticación). -->
      <a class="nav-btn" id="nav-btn-bovedas-alumnos" href="#bovedas-alumnos" style="display:none;"><i class="bi bi-safe2-fill"></i> Bóvedas de alumnos</a>
      <a class="nav-btn" id="nav-btn-configuracion" href="#configuracion"><i class="bi bi-gear-fill"></i> Configuración</a>
    </div>
  </nav>
  <div class="menu-velo" id="menu-velo" onclick="cerrarMenu_()" aria-hidden="true"></div>

  <!-- Vistas -->
  <div id="vistas">
    <!-- ==================== VISTA INICIO ==================== -->
    <!-- Fase 31: el dashboard deja de ser enlaces estáticos que
         duplican el menú y pasa a ser resúmenes accionables con datos
         vivos (los llena cargarInicio en js/app-inicio.js; si un
         endpoint falla, la tarjeta dice «Sin datos», nunca inventa
         cifras). Un solo reloj en vivo, de 24 h, en el bloque de
         clase (#rel-reloj-inicio, app-reloj.js). -->
    <section id="vista-inicio" class="vista vista-activa">
      <div class="inicio-saludo">
        <h2 class="inicio-saludo-nombre" id="inicio-saludo-nombre">Bienvenido</h2>
        <p class="desc" id="inicio-saludo-sub">Panel principal de Gestión Escolar. Resumen del día y estado del ciclo académico.</p>
      </div>

      <!-- Fila 1: resumen inmediato (compacto). La clase de hoy con
           la agenda rápida del día; la etapa con el avance del ciclo
           y las fechas clave cercanas. -->
      <div class="inicio-hero">
        <!-- Reloj en vivo + clase activa (ids que ya usa app-reloj.js / cargarInicio). -->
        <div class="card dash-clase-card">
          <p class="card-eyebrow">Clase Actual y Horarios</p>
          <div>
            <div class="rel-reloj" id="rel-reloj-inicio">--:--:--</div>
            <div class="rel-fecha" id="rel-fecha-inicio">Cargando fecha…</div>
          </div>
          <div class="rel-inicio-clase-wrap">
            <div class="rel-inicio-clase" id="rel-clase-inicio">Cargando horarios…</div>
            <ul class="dash-agenda" id="dash-agenda"><li class="desc">Cargando agenda…</li></ul>
            <!-- Fase 68 (issue #2 Fase 1): acción principal de la clase actual.
                 Lo muestra inicioMostrarBotonAsistencia_ (app-inicio.js)
                 solo cuando hay clase activa; precarga grupo y fecha. -->
            <div class="dash-clase-acciones">
              <button type="button" class="btn-primary dash-tomar-asistencia" id="inicio-tomar-asistencia" style="display:none" onclick="inicioTomarAsistencia_()"><i class="bi bi-clipboard-check"></i> Tomar asistencia</button>
              <a class="dash-accion" href="#ahora">Ver en Ahora <i class="bi bi-arrow-right"></i></a>
            </div>
          </div>
        </div>
        <!-- Etapa del ciclo (la llena inicioCargarEtapa_ en app-inicio.js;
             reutiliza la clase .rel-etapa de la Fase 8). -->
        <div class="card rel-etapa dash-ciclo-card" id="rel-etapa-inicio"><p class="desc">Cargando etapa…</p></div>
      </div>

      <!-- Issue #2 Fase 3: Pendientes de hoy. Conteos reales de
           api/inicio.php (pendientes) y avisos del calendario; cada
           renglón lleva a su acción en 1 clic. Lo llena
           inicioMostrarPendientes_ en js/app-inicio.js. -->
      <h2 class="zona-titulo">Pendientes de hoy</h2>
      <div class="card dash-pendientes" id="dash-pendientes">
        <p class="desc">Cargando pendientes…</p>
      </div>

      <!-- Fila 2 (Fase 68, issue #2 Fase 1): acciones rápidas de uso diario.
           Asistencia, Tareas, Calificaciones y Mensajes; el resumen
           general baja al final de Inicio. -->
      <h2 class="zona-titulo">Acciones rápidas</h2>
      <div class="dashboard-grid dash-acciones">
        <a class="card dash-accion-rapida" href="#asistencia">
          <div class="card-icon-wrapper"><i class="bi bi-clipboard-check"></i></div>
          <h3>Asistencia</h3>
          <p class="desc">Tomar asistencia, ausentismo y reporte diario</p>
          <span class="dash-accion">Ir a Asistencia <i class="bi bi-arrow-right"></i></span>
        </a>
        <a class="card dash-accion-rapida" href="#tareas">
          <div class="card-icon-wrapper"><i class="bi bi-list-task"></i></div>
          <h3>Tareas</h3>
          <p class="desc">Crear tareas y calificar entregas</p>
          <span class="dash-accion">Ir a Tareas <i class="bi bi-arrow-right"></i></span>
        </a>
        <a class="card dash-accion-rapida" href="#calificaciones">
          <div class="card-icon-wrapper"><i class="bi bi-journal-check"></i></div>
          <h3>Calificaciones</h3>
          <p class="desc">Capturar y consultar calificaciones</p>
          <span class="dash-accion">Ir a Calificaciones <i class="bi bi-arrow-right"></i></span>
        </a>
        <a class="card dash-accion-rapida" href="#mensajes">
          <div class="card-icon-wrapper"><i class="bi bi-envelope-fill"></i></div>
          <h3>Mensajes</h3>
          <p class="desc">Chats de grupos y alumnos</p>
          <span class="dash-accion">Ir a Mensajes <i class="bi bi-arrow-right"></i></span>
        </a>
      </div>

      <h2 class="zona-titulo">Resumen del día</h2>
      <!-- Fila 3 (Fase 68, issue #2 Fase 1): resumen general con KPIs de datos vivos
           (los llena inicioCargarKpis_), después de lo accionable.
           Cada tarjeta enlaza a su vista. -->
      <div class="dashboard-grid dash-kpis">
        <a class="card dash-kpi" href="#asistencia" id="kpi-asistencia">
          <p class="card-eyebrow">Asistencia hoy</p>
          <div class="dash-kpi-valor">…</div>
          <p class="desc dash-kpi-sub">Cargando…</p>
        </a>
        <a class="card dash-kpi" href="#observaciones" id="kpi-observaciones">
          <p class="card-eyebrow">Observaciones</p>
          <div class="dash-kpi-valor">…</div>
          <p class="desc dash-kpi-sub">Cargando…</p>
        </a>
        <a class="card dash-kpi" href="#alumnos" id="kpi-grupos">
          <p class="card-eyebrow">Grupos Activos</p>
          <div class="dash-kpi-valor">…</div>
          <p class="desc dash-kpi-sub">Cargando…</p>
        </a>
        <a class="card dash-kpi" href="#planeacion" id="kpi-planeaciones">
          <p class="card-eyebrow">Planeaciones</p>
          <div class="dash-kpi-valor">…</div>
          <p class="desc dash-kpi-sub">Cargando…</p>
        </a>
      </div>

      <!-- Estado del sistema (MySQL), sin cambios. -->
      <h2 class="zona-titulo">Estado del sistema</h2>
      <div class="estado-sistema" id="estado-sistema">
        <span class="estado-chip pendiente" id="estado-alumnos"><i class="bi bi-hourglass-split"></i> Alumnos: verificando…</span>
        <span class="estado-chip pendiente" id="estado-registro"><i class="bi bi-hourglass-split"></i> Registro de asistencia: verificando…</span>
        <span class="estado-chip pendiente" id="estado-basedatos"><i class="bi bi-hourglass-split"></i> Base de datos: verificando…</span>
      </div>
    </section>

    <!-- ==================== VISTA ALUMNOS ==================== -->
    <section id="vista-alumnos" class="vista">
      <h2 class="zona-titulo">Alumnos</h2>
      <details class="colapsable"><summary>¿Cómo funciona esta lista?</summary><p class="desc">Lista de alumnos del roster, con filtros por nivel y grado y un buscador por nombre o apellidos (resultados aproximados al teclear, sin importar acentos). Puedes agregar un alumno nuevo, editar su nombre y apellidos (su historia —calificaciones, asistencia y observaciones— se corrige con él), cambiar a uno de grupo (su historia se mueve con él) o darlo de baja (deja de aparecer en las listas, pero su historia se conserva y se puede reactivar).</p></details>
      <div class="alu-filtros">
        <div class="alu-campo alu-busqueda">
          <label for="alu-buscar">Buscar alumno</label>
          <input type="search" id="alu-buscar" placeholder="Buscar alumno…" autocomplete="off" oninput="aluBuscar_()">
        </div>
        <button type="button" class="btn-accent" id="alu-buscar-limpiar" style="display:none" onclick="aluLimpiarBusqueda_()">Limpiar búsqueda</button>
        <div class="alu-campo">
          <label for="alu-nivel">Nivel</label>
          <select id="alu-nivel" onchange="aluAlCambiarNivel()">
            <option value="">Todos los niveles</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="alu-grado">Grado</label>
          <select id="alu-grado" onchange="cargarAlumnos()">
            <option value="">Todos los grados</option>
          </select>
        </div>
        <button type="button" class="btn-accent" onclick="limpiarFiltrosAlumnos()">Limpiar filtros</button>
        <label class="alu-baja-toggle"><input type="checkbox" id="alu-mostrar-baja" onchange="cargarAlumnos()"> Mostrar dados de baja</label>
      </div>
      <!-- Fase 16: alta de alumno. -->
      <details class="colapsable" id="alu-agregar-detalle">
        <summary>Agregar alumno</summary>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="alu-n-nombre">Nombre</label>
            <input type="text" id="alu-n-nombre" maxlength="100" placeholder="Ej. María" autocomplete="off">
          </div>
          <div class="alu-campo">
            <label for="alu-n-apellidos">Apellidos</label>
            <input type="text" id="alu-n-apellidos" maxlength="100" placeholder="Ej. López García" autocomplete="off">
          </div>
          <div class="alu-campo">
            <label for="alu-n-nivel">Nivel</label>
            <select id="alu-n-nivel" onchange="aluNuevoNivel_()">
              <option value="">Elige el nivel</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="alu-n-grado">Grado</label>
            <select id="alu-n-grado" onchange="aluNuevoGrado_()">
              <option value="">Elige el nivel primero</option>
            </select>
            <input type="text" id="alu-n-grado-otro" aria-label="Escribe el grado" maxlength="30" placeholder="Escribe el grado (ej. 1° C)" autocomplete="off" style="display:none;margin-top:6px;">
          </div>
          <button type="button" class="btn-primary" onclick="aluAgregar(this)">Agregar alumno</button>
          <!-- Fase 17: aparece solo cuando el alta es un duplicado dado de baja. -->
          <button type="button" id="alu-n-reactivar" class="btn-accent" style="display:none" onclick="aluReactivarDesdeAlta_(this)">Reactivar alumno</button>
        </div>
        <div id="alu-n-estado" class="estado-msg"></div>
      </details>
      <!-- Fase 40: edición de nombre y apellidos (se abre con el botón de cada fila). -->
      <div id="alu-editar" style="display:none">
        <p class="desc">Editar a <strong id="alu-e-actual"></strong> (<span id="alu-e-grupo"></span>). Al guardar, su historia (calificaciones, asistencia y observaciones) se corrige con él.</p>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="alu-e-nombre">Nombre</label>
            <input type="text" id="alu-e-nombre" maxlength="100" placeholder="Ej. María" autocomplete="off">
          </div>
          <div class="alu-campo">
            <label for="alu-e-apellidos">Apellidos</label>
            <input type="text" id="alu-e-apellidos" maxlength="100" placeholder="Ej. López García" autocomplete="off">
          </div>
          <button type="button" class="btn-primary" onclick="aluEditarGuardar_(this)">Guardar</button>
          <button type="button" class="btn-accent" onclick="aluEditarCancelar_()">Cancelar</button>
        </div>
        <div id="alu-e-estado" class="estado-msg"></div>
      </div>
      <!-- Fase 16: cambio de grupo (se abre con el botón de cada fila). -->
      <div id="alu-cambiar" style="display:none">
        <p class="desc">Cambiar de grupo a <strong id="alu-c-nombre"></strong> (<span id="alu-c-grupo-actual"></span>).</p>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="alu-c-nivel">Nivel nuevo</label>
            <select id="alu-c-nivel" onchange="aluCambiarNivel_()">
              <option value="">Elige el nivel</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="alu-c-grado">Grado nuevo</label>
            <select id="alu-c-grado" onchange="aluCambiarGrado_()">
              <option value="">Elige el nivel primero</option>
            </select>
            <input type="text" id="alu-c-grado-otro" aria-label="Escribe el grado" maxlength="30" placeholder="Escribe el grado (ej. 1° C)" autocomplete="off" style="display:none;margin-top:6px;">
          </div>
          <button type="button" class="btn-primary" onclick="aluCambiarGrupoGuardar(this)">Cambiar grupo</button>
          <button type="button" class="btn-accent" onclick="aluCambiarGrupoCancelar()">Cancelar</button>
        </div>
        <div id="alu-c-estado" class="estado-msg"></div>
      </div>
      <p class="alu-total" id="alu-total"></p>
      <div id="alu-lista"><p class="desc">Cargando alumnos…</p></div>
    </section>

    <!-- ==================== VISTA ASISTENCIA ==================== -->
    <section id="vista-asistencia" class="vista">
      <h2 class="zona-titulo">Asistencia</h2>
      <p class="desc">Toma la asistencia por grupo, revisa el ausentismo y el reporte diario. Si vuelves a tomar el mismo grupo el mismo día, se actualiza (no se duplica).</p>

      <div class="asis-tabs" role="tablist">
        <button type="button" class="asis-tab asis-tab-activo" id="asis-tab-tomar" onclick="asisMostrarTab('tomar')" role="tab" aria-selected="true">Tomar asistencia</button>
        <button type="button" class="asis-tab" id="asis-tab-ausentismo" onclick="asisMostrarTab('ausentismo')" role="tab" aria-selected="false">Ausentismo</button>
        <button type="button" class="asis-tab" id="asis-tab-diario" onclick="asisMostrarTab('diario')" role="tab" aria-selected="false">Reporte diario</button>
      </div>

      <!-- Panel: Tomar asistencia -->
      <div id="asis-panel-tomar" class="asis-panel">
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="asis-nivel">Nivel</label>
            <select id="asis-nivel" onchange="asisAlCambiarNivel()">
              <option value="">Elige el nivel</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="asis-grado">Grado</label>
            <select id="asis-grado" onchange="asisCargarLista()">
              <option value="">Elige el nivel primero</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="asis-periodo">Periodo</label>
            <select id="asis-periodo">
              <option value="">Elige el periodo</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="asis-fecha">Fecha</label>
            <input type="date" id="asis-fecha" onchange="asisCargarLista()">
          </div>
          <button type="button" class="btn-accent" onclick="asisCargarLista()">Cargar lista</button>
        </div>
        <div id="asis-offline" class="asis-offline" style="display:none;"></div>
        <div id="asis-aviso"></div>
        <div id="asis-resumen"></div>
        <div class="acciones-masivas">
          <button type="button" class="btn-accent btn-auto" onclick="asisMarcarTodos('Presente')">Todos presentes</button>
          <button type="button" class="btn-accent btn-auto" onclick="asisMarcarTodos('Ausente')">Todos ausentes</button>
        </div>
        <div id="asis-lista"><p class="desc">Elige el nivel, el grado, el periodo y la fecha para cargar la lista.</p></div>
        <!-- Fase 68 (issue #2 Fase 1): barra fija con marcados/faltantes y Guardar
           siempre visible (lo actualiza asisActualizarResumen_). -->
      <div class="asis-barra-guardar" id="asis-barra-guardar" style="display:none">
        <span class="asis-barra-resumen" id="asis-barra-resumen" aria-live="polite"></span>
        <button type="button" class="btn-primary asis-barra-boton" onclick="asisGuardar(this)">Guardar asistencia</button>
      </div>
        <div id="asis-estado" class="estado-msg"></div>
      </div>

      <!-- Panel: Ausentismo -->
      <div id="asis-panel-ausentismo" class="asis-panel" style="display:none;">
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="asis-aus-periodo">Periodo</label>
            <select id="asis-aus-periodo" onchange="asisCargarAusentismo()">
              <option value="">Todos los periodos</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="asis-aus-nivel">Nivel</label>
            <select id="asis-aus-nivel" onchange="asisCargarAusentismo()">
              <option value="">Todos los niveles</option>
            </select>
          </div>
          <button type="button" class="btn-accent" onclick="asisCargarAusentismo()">Actualizar</button>
        </div>
        <div id="asis-ausentismo"><p class="desc">Cargando ausentismo…</p></div>
      </div>

      <!-- Panel: Reporte diario -->
      <div id="asis-panel-diario" class="asis-panel" style="display:none;">
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="asis-dia-fecha">Fecha</label>
            <input type="date" id="asis-dia-fecha" onchange="asisCargarDiario()">
          </div>
          <div class="alu-campo">
            <label for="asis-dia-nivel">Nivel</label>
            <select id="asis-dia-nivel" onchange="asisCargarDiario()">
              <option value="">Todos los niveles</option>
            </select>
          </div>
          <button type="button" class="btn-accent" onclick="asisCargarDiario()">Actualizar</button>
        </div>
        <div id="asis-diario"><p class="desc">Cargando reporte…</p></div>
      </div>
    </section>

    <!-- ==================== VISTA OBSERVACIONES ==================== -->
    <section id="vista-observaciones" class="vista">
      <h2 class="zona-titulo">Observaciones</h2>
      <p class="desc">Registra observaciones de conducta o académicas por alumno o por grupo. Puedes escribir a mano o redactar con ayuda de Gemini. Las observaciones registradas se pueden editar, pero no eliminar.</p>

      <div class="card">
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="obs-fecha">Fecha</label>
            <input type="date" id="obs-fecha">
          </div>
          <div class="alu-campo">
            <label for="obs-periodo">Periodo</label>
            <select id="obs-periodo">
              <option value="">Elige el periodo</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="obs-nivel">Nivel</label>
            <select id="obs-nivel" onchange="obsAlCambiarNivel()">
              <option value="">Elige el nivel</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="obs-grado">Grado</label>
            <select id="obs-grado" onchange="obsCargarAlumnos_()">
              <option value="">Elige el grado</option>
            </select>
          </div>
        </div>
        <div class="obs-modo">
          <label class="obs-modo-opcion"><input type="radio" name="obs-modo" value="individual" checked onchange="obsCambiarModo()"> Un alumno</label>
          <label class="obs-modo-opcion"><input type="radio" name="obs-modo" value="grupo" onchange="obsCambiarModo()"> Todo el grupo</label>
        </div>
        <label for="obs-alumno">Alumno</label>
        <select id="obs-alumno">
          <option value="">Elige primero el nivel y el grado</option>
        </select>
        <div id="obs-grupo-lista" class="obs-grupo-lista" style="display:none;"></div>
        <label for="obs-tipo">Tipo</label>
        <select id="obs-tipo">
          <option value="">Elige el tipo</option>
          <option value="Comportamiento">Comportamiento</option>
          <option value="Académico">Académico</option>
          <option value="Otro">Otro</option>
        </select>
        <label for="obs-texto">Observación</label>
        <textarea id="obs-texto" maxlength="1000" placeholder="Escribe la observación (máximo 1000 caracteres)."></textarea>
        <div class="gem-caja">
          <p class="desc" id="obs-gem-aviso"></p>
          <div class="alu-filtros">
            <div class="alu-campo">
              <label for="obs-gem-valoracion">Valoración de conducta</label>
              <select id="obs-gem-valoracion">
                <option value="">Elige la valoración</option>
                <option value="Excelente">Excelente</option>
                <option value="Buena">Buena</option>
                <option value="Regular">Regular</option>
                <option value="Mala">Mala</option>
              </select>
            </div>
            <div class="alu-campo">
              <label for="obs-gem-nota">Nota breve (opcional)</label>
              <input type="text" id="obs-gem-nota" maxlength="300" placeholder="Ej. Participa en clase y entrega sus tareas.">
            </div>
            <button type="button" class="btn-accent" onclick="obsGemRedactar(this)">Redactar con Gemini</button>
            <button type="button" class="btn-accent" onclick="obsGemMejorar(this)">Mejorar redacción</button>
          </div>
        </div>
        <button type="button" class="btn-primary" id="obs-guardar" onclick="obsGuardar(this)">Guardar observación</button>
        <button type="button" class="btn-accent" id="obs-cancelar-edicion" style="display:none;" onclick="obsCancelarEdicion()">Cancelar edición</button>
        <div id="obs-estado" class="estado-msg"></div>
        <!-- Fase 10: el análisis con Gemini queda colapsado (detalle bajo demanda). -->
        <details class="colapsable gem-caja u-mt-12">
          <summary>Análisis del alumno con Gemini</summary>
          <p class="desc">Analiza al alumno elegido (arriba) con sus datos reales del periodo: asistencia, calificaciones y observaciones.</p>
          <button type="button" class="btn-accent" onclick="obsGemAnalizar(this)">Analizar alumno con Gemini</button>
          <div id="obs-analisis"></div>
        </details>
      </div>

      <h2 class="zona-titulo u-mt-24">Observaciones registradas</h2>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="obs-f-nivel">Nivel</label>
          <select id="obs-f-nivel" onchange="obsFAlCambiarNivel()">
            <option value="">Todos los niveles</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="obs-f-grado">Grado</label>
          <select id="obs-f-grado" onchange="obsCargarLista()">
            <option value="">Todos los grados</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="obs-f-periodo">Periodo</label>
          <select id="obs-f-periodo" onchange="obsCargarLista()">
            <option value="">Todos los periodos</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="obs-f-tipo">Tipo</label>
          <select id="obs-f-tipo" onchange="obsCargarLista()">
            <option value="">Todos los tipos</option>
            <option value="Comportamiento">Comportamiento</option>
            <option value="Académico">Académico</option>
            <option value="Otro">Otro</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="obs-f-alumno">Alumno (texto)</label>
          <input type="text" id="obs-f-alumno" placeholder="Nombre o apellidos" oninput="obsCargarListaDebounce_()">
        </div>
        <div class="alu-campo">
          <label for="obs-f-texto">Texto (en la observación)</label>
          <input type="text" id="obs-f-texto" placeholder="Buscar en el texto" oninput="obsCargarListaDebounce_()">
        </div>
        <button type="button" class="btn-accent" onclick="obsCargarLista()">Actualizar</button>
      </div>
      <div id="obs-lista"><p class="desc">Cargando observaciones…</p></div>
    </section>

    <!-- ==================== VISTA HORARIOS ==================== -->
    <section id="vista-horarios" class="vista">
      <h2 class="zona-titulo">Horarios</h2>
      <p class="desc">Horario semanal de clases. El día de hoy queda resaltado.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="hor-dia">Día</label>
          <select id="hor-dia" onchange="cargarHorarios()">
            <option value="">Todos los días</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="hor-profesor">Profesor</label>
          <select id="hor-profesor" onchange="cargarHorarios()">
            <option value="">Todos los profesores</option>
          </select>
        </div>
        <button type="button" class="btn-accent" onclick="cargarHorarios()">Actualizar</button>
      </div>
      <div class="hor-leyenda" id="hor-leyenda"></div>
      <div class="hor-parrilla" id="hor-parrilla"><p class="desc">Cargando horarios…</p></div>

      <!-- CRUD de horarios (solo master). -->
      <div class="card" id="hor-crud" style="display:none; margin-top:24px;">
        <h3 class="zona-titulo" id="hor-crud-titulo">Agregar horario</h3>
        <p class="desc">Solo el usuario master puede crear, editar y eliminar horarios.</p>
        <!-- Fase 10: el formulario queda colapsado (detalle bajo demanda). -->
        <details class="colapsable">
          <summary>Mostrar formulario</summary>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="hor-f-dia">Día</label>
            <select id="hor-f-dia">
              <option value="">Elige el día</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="hor-f-inicio">Hora de inicio</label>
            <input type="time" id="hor-f-inicio">
          </div>
          <div class="alu-campo">
            <label for="hor-f-fin">Hora de fin</label>
            <input type="time" id="hor-f-fin">
          </div>
          <div class="alu-campo">
            <label for="hor-f-profesor">Profesor</label>
            <input type="text" id="hor-f-profesor" maxlength="50" placeholder="Ej. Josué">
          </div>
          <div class="alu-campo">
            <label for="hor-f-nivel">Nivel</label>
            <select id="hor-f-nivel">
              <option value="">Elige el nivel</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="hor-f-grupo">Grupo</label>
            <input type="text" id="hor-f-grupo" maxlength="30" placeholder="Ej. 2°">
          </div>
          <button type="button" class="btn-primary" id="hor-f-guardar" onclick="horGuardar(this)">Agregar horario</button>
          <button type="button" class="btn-accent" onclick="horCancelarEdicion()">Cancelar</button>
        </div>
        <div id="hor-crud-estado" class="estado-msg"></div>
        </details>
      </div>
    </section>

    <!-- ==================== VISTA AHORA ==================== -->
    <section id="vista-ahora" class="vista">
      <h2 class="zona-titulo">Ahora</h2>
      <p class="desc">La clase de este momento y las clases de hoy.</p>
      <!-- Fase 10: reloj y etapa en dos columnas (antes, cada tarjeta a lo ancho). -->
      <div class="ahora-compacto">
        <div class="card rel-reloj-card">
          <div class="rel-reloj-grande" id="rel-reloj-ahora">--:--:--</div>
          <div class="rel-fecha" id="rel-fecha-ahora">Cargando fecha…</div>
        </div>
        <div class="card rel-etapa" id="rel-etapa-ahora"><p class="desc">Cargando etapa…</p></div>
      </div>
      <!-- Fase 11: clase activa y su secuencia didáctica, lado a lado. -->
      <div class="ahora-clase-plan">
        <div class="card rel-activa-card" id="rel-activa-ahora"><p class="desc">Cargando horarios…</p></div>
        <!-- Fase 7: planeación de la clase activa/próxima (la llena js/app-ahora.js). -->
        <div id="rel-planeacion-ahora"></div>
      </div>
      <h2 class="zona-titulo">Clases de hoy</h2>
      <div id="rel-hoy-ahora"><p class="desc">Cargando clases…</p></div>
    </section>

    <!-- ==================== VISTA CALENDARIO ==================== -->
    <section id="vista-calendario" class="vista">
      <h2 class="zona-titulo">Calendario</h2>
      <p class="desc">Calendario escolar oficial 2026-2027: Básica (preescolar, primaria y secundaria, 185 días) y Bachillerato (DGB Veracruz). Toca un día para ver su detalle.</p>

      <div class="cal-controles card">
        <button type="button" class="btn-accent" id="cal-btn-ant" onclick="calCambiarMes_(-1)">‹ Anterior</button>
        <h3 class="cal-mes" id="cal-mes-titulo">Cargando…</h3>
        <button type="button" class="btn-accent" id="cal-btn-sig" onclick="calCambiarMes_(1)">Siguiente ›</button>
        <button type="button" class="btn-primary" onclick="calIrAHoy_()">Hoy</button>
        <label class="cal-filtro-label">Calendario
          <select id="cal-filtro-cal" onchange="calCambiarCalendario_(this.value)">
            <option value="ambos">Básica y Bachillerato</option>
            <option value="basica">Solo Básica</option>
            <option value="dgb">Solo Bachillerato</option>
          </select>
        </label>
        <label class="cal-filtro-label">Tipo
          <select id="cal-filtro-tipo" onchange="calFiltroTipo_ = this.value; calRenderRejilla_(); calRenderLeyenda_(); calRenderDetalleDia_();">
            <option value="">Todos los tipos</option>
          </select>
        </label>
      </div>

      <div id="cal-rejilla"><p class="desc">Cargando calendario…</p></div>

      <div class="card" id="cal-detalle-dia"><p class="desc">Elige un día en el calendario para ver sus eventos.</p></div>

      <h2 class="zona-titulo">Leyenda</h2>
      <div id="cal-leyenda" class="cal-leyenda"><p class="desc">Cargando leyenda…</p></div>

      <h2 class="zona-titulo">Próximos eventos</h2>
      <div id="cal-proximos"><p class="desc">Cargando próximos eventos…</p></div>

      <!-- Fase 10: las fechas clave quedan colapsadas (detalle bajo demanda). -->
      <details class="colapsable">
        <summary>Fechas clave del ciclo</summary>
        <div id="cal-fechas-clave"><p class="desc">Cargando fechas clave…</p></div>
      </details>
    </section>

    <!-- ==================== VISTA REPORTES ==================== -->
    <section id="vista-reporte" class="vista">
      <h2 class="zona-titulo">Reportes</h2>
      <p class="desc">Reportes por alumno, por grupo y asistencia diaria por grupo. Con el botón de imprimir puedes guardar el reporte como PDF.</p>

      <div class="asis-tabs" role="tablist">
        <button type="button" class="asis-tab asis-tab-activo" id="rep-tab-alumno" onclick="repMostrarTab('alumno')" role="tab" aria-selected="true">Por alumno</button>
        <button type="button" class="asis-tab" id="rep-tab-grupo" onclick="repMostrarTab('grupo')" role="tab" aria-selected="false">Por grupo</button>
        <button type="button" class="asis-tab" id="rep-tab-diaria" onclick="repMostrarTab('diaria')" role="tab" aria-selected="false">Asistencia diaria</button>
      </div>

      <!-- Panel: Por alumno -->
      <div id="rep-panel-alumno" class="asis-panel">
      <h2 class="zona-titulo">Reporte por alumno</h2>
      <p class="desc">Calificaciones, asistencia y observaciones de un alumno en un periodo. La asistencia se muestra siempre, aunque no tenga calificaciones ni observaciones.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="rep-nivel">Nivel</label>
          <select id="rep-nivel" onchange="repAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="rep-grado">Grado</label>
          <select id="rep-grado" onchange="repCargarAlumnos()">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="rep-periodo">Periodo</label>
          <select id="rep-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="rep-alumno">Alumno</label>
          <select id="rep-alumno">
            <option value="">Elige primero el nivel y el grado</option>
          </select>
        </div>
        <button type="button" class="btn-accent" onclick="repCargarReporte()">Ver reporte</button>
      </div>
      <div id="rep-estado" class="estado-msg"></div>
      <div id="rep-resultado"><p class="desc">Elige el nivel, el grado, el periodo y el alumno para ver su reporte.</p></div>
      </div>

      <!-- Panel: Por grupo -->
      <div id="rep-panel-grupo" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Reporte por grupo</h2>
      <p class="desc">Lista de alumnos del grupo con su final ponderado, el promedio del grupo, cuántos tienen calificaciones, cuántos reprobados (final menor a 6) y cuántos sin calificaciones.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="rep-g-nivel">Nivel</label>
          <select id="rep-g-nivel" onchange="repGAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="rep-g-grado">Grado</label>
          <select id="rep-g-grado">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="rep-g-periodo">Periodo</label>
          <select id="rep-g-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <button type="button" class="btn-accent" onclick="repCargarGrupo()">Ver reporte del grupo</button>
      </div>
      <div id="rep-g-estado" class="estado-msg"></div>
      <div id="rep-g-resultado"><p class="desc">Elige el nivel, el grado y el periodo para ver el reporte del grupo.</p></div>
      </div>

      <!-- Panel: Asistencia diaria -->
      <div id="rep-panel-diaria" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Reporte diario de asistencia</h2>
      <p class="desc">Asistencia de un grupo en un día: todos los alumnos con su estado y su nota, las métricas del día y todos los comentarios del grupo ese día.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="rep-d-fecha">Fecha</label>
          <input type="date" id="rep-d-fecha">
        </div>
        <div class="alu-campo">
          <label for="rep-d-nivel">Nivel</label>
          <select id="rep-d-nivel" onchange="repDAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="rep-d-grado">Grado</label>
          <select id="rep-d-grado">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <button type="button" class="btn-accent" onclick="repCargarDiaria()">Ver reporte</button>
      </div>
      <div id="rep-d-estado" class="estado-msg"></div>
      <div id="rep-d-resultado"><p class="desc">Elige la fecha, el nivel y el grado para ver el reporte diario de asistencia.</p></div>
      </div>
    </section>

    <!-- ==================== VISTA CALIFICACIONES ==================== -->
    <section id="vista-calificaciones" class="vista">
      <h2 class="zona-titulo">Calificaciones</h2>
      <p class="desc desc-larga" tabindex="0" title="Toca para ver la descripción completa">Sincroniza con Classroom, captura calificaciones a mano o por lote, configura los esquemas de evaluación por nivel y revisa la tabla del grupo con sus actividades, promedios y envío a Classroom.</p>

      <div class="asis-tabs" role="tablist">
        <button type="button" class="asis-tab asis-tab-activo" id="cal-tab-sync" onclick="calMostrarTab('sync')" role="tab" aria-selected="true">Sincronizar</button>
        <button type="button" class="asis-tab" id="cal-tab-manual" onclick="calMostrarTab('manual')" role="tab" aria-selected="false">Captura manual</button>
        <button type="button" class="asis-tab" id="cal-tab-lote" onclick="calMostrarTab('lote')" role="tab" aria-selected="false">Lote</button>
        <button type="button" class="asis-tab" id="cal-tab-esquemas" onclick="calMostrarTab('esquemas')" role="tab" aria-selected="false">Esquemas</button>
        <button type="button" class="asis-tab" id="cal-tab-tabla" onclick="calMostrarTab('tabla')" role="tab" aria-selected="false">Tabla</button>
      </div>

      <!-- Panel: Sincronizar con Classroom -->
      <div id="cal-panel-sync" class="asis-panel">
      <h2 class="zona-titulo">Sincronizar con Classroom</h2>
      <p class="desc desc-larga" tabindex="0" title="Toca para ver la descripción completa">Trae las notas de una tarea de Google Classroom a la base de datos. El concepto es el título de la tarea. Si una calificación ya existe con origen Classroom se actualiza; si existe con otro origen no se toca. Los alumnos de Classroom que no coincidan con el roster por nombre se reportan y no se les inventa calificación. Cada tarea muestra su tema de Classroom (el periodo en tus cursos); puedes filtrar las tareas por tema y, al elegir una tarea, el periodo se preselecciona solo desde su tema (siempre puedes cambiarlo a mano).</p>
      <div id="cal-config-aviso"></div>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="cal-curso">Curso de Classroom</label>
          <select id="cal-curso" onchange="calCargarTareas()">
            <option value="">Elige el curso</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-tarea">Tarea</label>
          <select id="cal-tarea" onchange="calPonerConcepto_()">
            <option value="">Elige primero el curso</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-tema">Tema (de Classroom)</label>
          <select id="cal-tema" onchange="calTemaAlCambiar()">
            <option value="">Todos los temas</option>
          </select>
          <p class="desc" id="cal-tema-aviso"></p>
        </div>
        <div class="alu-campo">
          <label for="cal-periodo">Periodo</label>
          <select id="cal-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-nivel">Nivel</label>
          <select id="cal-nivel" onchange="calAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-grado">Grado</label>
          <select id="cal-grado" onchange="calAlCambiarGrado()">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-rasgo">Rasgo</label>
          <select id="cal-rasgo">
            <option value="">Elige primero el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <span class="alu-campo-etiqueta">Concepto</span>
          <p class="desc" id="cal-concepto">—</p>
        </div>
        <button type="button" class="btn-primary" onclick="calSincronizar(this)">Sincronizar</button>
      </div>
      <div id="cal-estado" class="estado-msg"></div>
      <div id="cal-resultado"><p class="desc">Elige el curso, la tarea, el periodo, el nivel, el grado y el rasgo para sincronizar.</p></div>

      <!-- Fase 10: el envío a Classroom queda colapsado (detalle bajo demanda). -->
      <details class="colapsable">
        <summary>Enviar calificaciones a Classroom</summary>
        <p class="desc">Envía las calificaciones guardadas en la base (origen Manual o Classroom) como nota de la tarea elegida arriba. Usa los mismos selectores del sync. Necesita que Google autorice el scope de escritura: si el token no lo tiene, verás el aviso con los pasos. Además, Google solo permite enviar calificaciones a tareas creadas por este mismo cliente OAuth.</p>
        <button type="button" class="btn-accent" onclick="calEnviar(this)">Enviar a Classroom</button>
        <div id="cal-envio-estado" class="estado-msg"></div>
        <div id="cal-envio-resultado"></div>
      </details>
      </div>

      <!-- Panel: Captura manual -->
      <div id="cal-panel-manual" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Captura manual</h2>
      <p class="desc">Guarda una calificación a mano. Si ya existe con origen Manual se actualiza; si existe con origen Classroom no se toca (se cuenta como omitida).</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="cal-m-periodo">Periodo</label>
          <select id="cal-m-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-m-nivel">Nivel</label>
          <select id="cal-m-nivel" onchange="calManAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-m-grado">Grado</label>
          <select id="cal-m-grado" onchange="calManCargarAlumnos()">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-m-alumno">Alumno</label>
          <select id="cal-m-alumno" onchange="calManCargarExistentes()">
            <option value="">Elige primero el nivel y el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-m-rasgo">Rasgo</label>
          <select id="cal-m-rasgo">
            <option value="">Elige primero el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-m-concepto">Concepto</label>
          <input type="text" id="cal-m-concepto" maxlength="120" placeholder="Ej. Examen parcial">
        </div>
        <div class="alu-campo">
          <label for="cal-m-calificacion">Calificación (0–10)</label>
          <input type="number" id="cal-m-calificacion" min="0" max="10" step="0.1" placeholder="Ej. 8.5">
        </div>
        <div class="alu-campo">
          <label for="cal-m-observacion">Observación (opcional)</label>
          <input type="text" id="cal-m-observacion" maxlength="200" placeholder="">
        </div>
        <button type="button" class="btn-primary" onclick="calManGuardar(this)">Guardar calificación</button>
      </div>
      <div id="cal-m-estado" class="estado-msg"></div>
      <div id="cal-m-resultado"></div>
      </div>

      <!-- Panel: Lote -->
      <div id="cal-panel-lote" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Lote por grupo</h2>
      <p class="desc">Captura las calificaciones de todo un grupo para un mismo rasgo y concepto. Deja vacío al alumno sin calificación: no se guarda nada para él. Si la calificación ya existe con origen Classroom, el lote no la toca.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="cal-l-periodo">Periodo</label>
          <select id="cal-l-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-l-nivel">Nivel</label>
          <select id="cal-l-nivel" onchange="calLoteAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-l-grado">Grado</label>
          <select id="cal-l-grado">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-l-rasgo">Rasgo</label>
          <select id="cal-l-rasgo">
            <option value="">Elige primero el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-l-concepto">Concepto</label>
          <input type="text" id="cal-l-concepto" maxlength="120" placeholder="Ej. Examen parcial">
        </div>
        <button type="button" class="btn-accent" onclick="calLoteCargarLista()">Cargar lista</button>
      </div>
      <div id="cal-l-estado" class="estado-msg"></div>
      <div id="cal-l-lista"><p class="desc">Elige el periodo, el nivel, el grado, el rasgo y el concepto para cargar la lista.</p></div>
      <button type="button" class="btn-primary" onclick="calLoteGuardar(this)">Guardar lote</button>
      <div id="cal-l-resultado"></div>
      </div>

      <!-- Panel: Esquemas -->
      <div id="cal-panel-esquemas" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Esquemas de evaluación</h2>
      <p class="desc">Rasgos y pesos por nivel. Los pesos deben sumar 100%. Cambiar un esquema no borra las calificaciones guardadas: los finales se recalculan con el esquema nuevo.</p>
      <div id="cal-e-aviso"></div>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="cal-e-nivel">Nivel</label>
          <select id="cal-e-nivel" onchange="calEsqCargarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <button type="button" class="btn-accent" id="cal-e-agregar" onclick="calEsqAgregarFila()" disabled>Agregar rasgo</button>
      </div>
      <div id="cal-e-lista"></div>
      <button type="button" class="btn-primary" id="cal-e-guardar" onclick="calEsqGuardar(this)" disabled>Guardar esquema</button>
      <div id="cal-e-estado" class="estado-msg"></div>
      </div>

      <!-- Panel: Tabla (Fase 14) -->
      <div id="cal-panel-tabla" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Tabla de calificaciones</h2>
      <p class="desc">Todas las actividades del periodo y del grupo, como el libro de calificaciones de Classroom: alumnos en filas, actividades en columnas, promedio de la clase por actividad y promedio por alumno. Pulsa una celda para cambiar la calificación o escribir un comentario. El filtro «Tema» acota las columnas a las actividades de ese tema de Classroom; cada columna muestra su tema bajo el nombre.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="cal-t-periodo">Periodo</label>
          <select id="cal-t-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-t-nivel">Nivel</label>
          <select id="cal-t-nivel" onchange="calTablaAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-t-grado">Grado</label>
          <select id="cal-t-grado">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="cal-t-tema">Tema</label>
          <select id="cal-t-tema" onchange="calTablaAlCambiarTema()">
            <option value="">Todos los temas</option>
          </select>
        </div>
        <button type="button" class="btn-accent" onclick="calTablaCargar(this)">Cargar tabla</button>
      </div>
      <div id="cal-t-estado" class="estado-msg"></div>
      <div id="cal-t-tabla"></div>

      <details class="colapsable">
        <summary>Enviar la tabla a Classroom</summary>
        <p class="desc">Empuja las calificaciones de la tabla a Google Classroom, actividad por actividad: cada actividad se busca en el curso del grupo por su título y se envía como nota de esa tarea. Solo se envían las calificaciones (números). Los comentarios NO se envían: la API de Classroom no permite publicar comentarios en una entrega; se quedan guardados en la app y se ven en la tabla y en el reporte del alumno. Necesita el scope de escritura y que las tareas hayan sido creadas por este mismo cliente OAuth (igual que el envío de la pestaña Sincronizar).</p>
        <button type="button" class="btn-accent" onclick="calTablaEnviar(this)">Enviar a Classroom</button>
        <div id="cal-t-envio-estado" class="estado-msg"></div>
        <div id="cal-t-envio-resultado"></div>
      </details>
      </div>
    </section>

    <!-- ==================== VISTA TAREAS (Fase 39) ==================== -->
    <section id="vista-tareas" class="vista">
      <h2 class="zona-titulo">Tareas</h2>
      <p class="desc">Crea tareas para un grupo, ve quién entregó y quién falta, califica de 0 a 10 y comenta en privado. La nota cae en Calificaciones con el tema de la tarea. La tarea se cierra al llegar la fecha de entrega; puedes extenderla. En el detalle puedes calificar todas las entregas con una misma nota, y en la lista seleccionar tareas para eliminarlas (el borrado es definitivo).</p>

      <div class="asis-tabs" id="tar-mae-tabs" role="tablist">
        <button type="button" class="asis-tab asis-tab-activo" data-tab="tareas" onclick="tarMaeMostrarTab_('tareas')" role="tab" aria-selected="true">Mis tareas</button>
        <button type="button" class="asis-tab" data-tab="por-calificar" onclick="tarMaeMostrarTab_('por-calificar')" role="tab" aria-selected="false">Por calificar <span id="tar-mae-pc-n"></span></button>
        <button type="button" class="asis-tab" data-tab="crear" onclick="tarMaeMostrarTab_('crear')" role="tab" aria-selected="false">Crear tarea</button>
      </div>

      <div id="tar-mae-panel-tareas">
        <div class="alu-filtros">
          <label class="alu-campo">Nivel
            <select id="tar-mae-f-nivel"><option value="">Nivel…</option></select>
          </label>
          <label class="alu-campo">Grado
            <select id="tar-mae-f-grado" onchange="tarMaeDatos_.filtroGrado=this.value; tarMaeCargarLista_()"><option value="">Grado…</option></select>
          </label>
          <label class="alu-campo">Periodo
            <select id="tar-mae-f-periodo" onchange="tarMaeCargarLista_()"><option value="">Todos los periodos</option></select>
          </label>
          <label class="alu-campo">Estado
            <select id="tar-mae-f-estado" onchange="tarMaeDatos_.filtroEstado=this.value; tarMaeCargarLista_()">
              <option value="abierta">Abiertas</option>
              <option value="cerrada">Cerradas</option>
              <option value="archivada">Archivadas</option>
              <option value="todas">Todas</option>
            </select>
          </label>
        </div>
        <div id="tar-mae-lista"><p class="tar-vacio">Elige el nivel y el grado para ver sus tareas.</p></div>
      </div>

      <div id="tar-mae-panel-por-calificar" style="display:none;">
        <div class="tar-acciones">
          <button type="button" class="btn btn-secundario" onclick="tarMaeClasificarPendientes_(this)">Clasificar pendientes</button>
          <span class="tar-ayuda">Retoma con Gemini las entregas y comentarios del alumno que quedaron sin clasificar.</span>
        </div>
        <div id="tar-mae-pc-estado" class="estado-msg" role="status"></div>
        <div id="tar-mae-pc-lista"><p class="tar-vacio">Cargando entregas por calificar…</p></div>
      </div>

      <div id="tar-mae-panel-crear" style="display:none;">
        <div class="alu-campo">
          <label for="tar-c-titulo">Título</label>
          <input type="text" id="tar-c-titulo" maxlength="200" placeholder="Ej. Actividad 01. Mi primer diseño en Canva">
        </div>
        <div class="alu-campo">
          <label for="tar-c-instrucciones">Instrucciones</label>
          <textarea id="tar-c-instrucciones" rows="4" maxlength="5000" placeholder="Qué debe hacer el alumno…"></textarea>
        </div>
        <div class="alu-filtros">
          <label class="alu-campo">Nivel
            <select id="tar-c-nivel"><option value="">Nivel…</option></select>
          </label>
          <label class="alu-campo">Grado
            <select id="tar-c-grado" onchange="tarMaeCargarTemas_()"><option value="">Grado…</option></select>
          </label>
          <label class="alu-campo">Fecha de entrega
            <input type="datetime-local" id="tar-c-fecha">
          </label>
        </div>
        <div class="alu-filtros">
          <label class="alu-campo">Tipo de entrega
            <span class="tar-tipo-opciones">
              <label><input type="radio" name="tar-c-tipo" value="ambos" checked> Archivos o texto</label>
              <label><input type="radio" name="tar-c-tipo" value="archivo"> Solo archivos</label>
              <label><input type="radio" name="tar-c-tipo" value="texto"> Solo texto</label>
            </span>
          </label>
          <label class="alu-campo">Puntos
            <input type="number" id="tar-c-puntos" min="1" max="100" value="10">
          </label>
          <label class="alu-campo">Rasgo
            <select id="tar-c-rasgo"><option value="">Rasgo…</option></select>
          </label>
        </div>
        <div class="alu-filtros">
          <label class="alu-campo">Tema
            <input type="text" id="tar-c-tema" maxlength="120" placeholder="Ej. Actividad 01" list="tar-c-temas-lista">
            <datalist id="tar-c-temas-lista"></datalist>
          </label>
          <label class="alu-campo">Periodo
            <select id="tar-c-periodo"><option value="">Periodo activo</option></select>
          </label>
        </div>
        <button type="button" class="btn btn-primario" onclick="tarMaeCrear_(this)">Crear tarea</button>
      </div>

      <div id="tar-mae-detalle" style="display:none;"></div>
    </section>

    <!-- ==================== VISTA EXÁMENES ==================== -->
    <section id="vista-examenes" class="vista">
      <h2 class="zona-titulo">Exámenes</h2>
      <p class="desc">Crea exámenes de Google Forms desde la «Plantilla Base de Examen», ve sus resultados y genera los exámenes calificados en la carpeta «Exámenes» de Drive.</p>

      <div class="asis-tabs" role="tablist">
        <button type="button" class="asis-tab asis-tab-activo" id="exa-tab-crear" onclick="exaMostrarTab('crear')">Crear examen</button>
        <button type="button" class="asis-tab" id="exa-tab-lista" onclick="exaMostrarTab('lista')">Mis exámenes</button>
        <button type="button" class="asis-tab" id="exa-tab-resultados" onclick="exaMostrarTab('resultados')">Resultados</button>
        <button type="button" class="asis-tab" id="exa-tab-calificados" onclick="exaMostrarTab('calificados')">Calificados</button>
        <button type="button" class="asis-tab" id="exa-tab-exportar" onclick="exaMostrarTab('exportar')">Exportar</button>
      </div>

      <!-- Panel: Crear examen -->
      <div id="exa-panel-crear" class="asis-panel">
      <h2 class="zona-titulo">Crear examen</h2>
      <p class="desc">El examen se crea en Google Forms desde la plantilla, como un quiz con los campos de identificación del alumno y la sección «Cuestionario». Las preguntas con advertencia no se incluyen.</p>
      <div id="exa-plantilla-estado"><p class="desc">Revisando la plantilla…</p></div>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="exa-nombre">Nombre del examen</label>
          <input type="text" id="exa-nombre" maxlength="120" placeholder="Ej. Examen parcial de Física">
        </div>
        <div class="alu-campo">
          <label for="exa-nivel">Nivel</label>
          <select id="exa-nivel" onchange="exaAlCambiarNivel()">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="exa-grado">Grado</label>
          <select id="exa-grado">
            <option value="">Elige el grado</option>
          </select>
        </div>
        <div class="alu-campo">
          <label class="obs-modo-opcion"><input type="checkbox" id="exa-copia"> Enviar copia por correo (recoge el correo verificado del alumno)</label>
        </div>
        <button type="button" class="btn-primary" onclick="exaCrear(this)">Crear examen</button>
      </div>
      <div id="exa-estado" class="estado-msg"></div>
      <div id="exa-resultado"></div>
      </div>

      <!-- Panel: Mis exámenes -->
      <div id="exa-panel-lista" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Mis exámenes</h2>
      <p class="desc">Exámenes creados desde esta app. Para editar o responder, abre los enlaces.</p>
      <div id="exa-lista"><p class="desc">Cargando exámenes…</p></div>
      </div>

      <!-- Panel: Resultados -->
      <div id="exa-panel-resultados" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Resultados</h2>
      <p class="desc">Respuestas de un examen con su puntaje y su calificación /10. Con «Detalle» se ven las preguntas de cada alumno. También puedes pegar la URL de un examen creado en Apps Script.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="exa-r-examen">Examen</label>
          <select id="exa-r-examen">
            <option value="">Elige el examen</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="exa-r-url">O pega la URL del formulario</label>
          <input type="text" id="exa-r-url" placeholder="https://docs.google.com/forms/d/...">
        </div>
        <button type="button" class="btn-accent" onclick="exaCargarResultados()">Ver resultados</button>
      </div>
      <div id="exa-r-resultado"><p class="desc">Elige un examen para ver sus resultados.</p></div>
      </div>

      <!-- Panel: Calificados -->
      <div id="exa-panel-calificados" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Exámenes calificados</h2>
      <p class="desc">Genera un documento por alumno con sus respuestas marcadas (verde la correcta, rojo la incorrecta) y su calificación /10. Se guardan en la carpeta «Exámenes» de Drive.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="exa-c-examen">Examen</label>
          <select id="exa-c-examen">
            <option value="">Elige el examen</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="exa-c-url">O pega la URL del formulario</label>
          <input type="text" id="exa-c-url" placeholder="https://docs.google.com/forms/d/...">
        </div>
        <div class="alu-campo">
          <label for="exa-c-formato">Formato</label>
          <select id="exa-c-formato">
            <option value="docs">Un Doc por alumno</option>
            <option value="pdf">Un PDF por alumno</option>
            <option value="pdf_unico">Un solo PDF con todos</option>
          </select>
        </div>
        <button type="button" class="btn-primary" onclick="exaGenerarCalificados(this)">Generar calificados</button>
      </div>
      <div id="exa-c-resultado"><p class="desc">Elige un examen y el formato para generar los calificados.</p></div>
      </div>

      <!-- Panel: Exportar -->
      <div id="exa-panel-exportar" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Exportar el examen imprimible</h2>
      <p class="desc">Genera el examen para imprimir en dos Docs: uno para el alumno (casillas vacías) y uno con la clave (la respuesta correcta marcada con [X]).</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="exa-e-examen">Examen</label>
          <select id="exa-e-examen">
            <option value="">Elige el examen</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="exa-e-url">O pega la URL del formulario</label>
          <input type="text" id="exa-e-url" placeholder="https://docs.google.com/forms/d/...">
        </div>
        <button type="button" class="btn-primary" onclick="exaExportar(this)">Exportar a Docs</button>
      </div>
      <div id="exa-e-resultado"><p class="desc">Elige un examen para exportarlo.</p></div>
      </div>
    </section>

    <!-- ==================== VISTA PLANEACIÓN ==================== -->
    <section id="vista-planeacion" class="vista">
      <h2 class="zona-titulo">Planeación</h2>
      <p class="desc">Secuencias didácticas y planes diarios con ayuda de Gemini. Gemini asiste, no condiciona: sin llave, escribe a mano y guarda igual.</p>

      <div class="asis-tabs" role="tablist">
        <button type="button" class="asis-tab asis-tab-activo" id="pla-tab-nueva" onclick="plaMostrarTab('nueva')" role="tab" aria-selected="true">Nueva secuencia</button>
        <button type="button" class="asis-tab" id="pla-tab-lista" onclick="plaMostrarTab('lista')" role="tab" aria-selected="false">Mis secuencias</button>
      </div>

      <!-- Panel: Nueva secuencia -->
      <div id="pla-panel-nueva" class="asis-panel">
      <h2 class="zona-titulo">Nueva secuencia</h2>
      <p class="desc" id="pla-gemini-aviso"></p>
      <!-- Fase 7: selector de tipo (Por tema / Mensual). -->
      <div class="asis-tabs" role="tablist">
        <button type="button" class="asis-tab asis-tab-activo" id="plm-tipo-tema" onclick="plmMostrarTipo('tema')" role="tab" aria-selected="true">Por tema</button>
        <button type="button" class="asis-tab" id="plm-tipo-mensual" onclick="plmMostrarTipo('mensual')" role="tab" aria-selected="false">Mensual (Primaria)</button>
      </div>
      <div id="pla-form-tema">
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="pla-materia">Materia</label>
          <input type="text" id="pla-materia" maxlength="100" placeholder="Ej. Informática">
        </div>
        <div class="alu-campo">
          <label for="pla-nivel">Nivel</label>
          <select id="pla-nivel">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="pla-grado">Grado</label>
          <input type="text" id="pla-grado" maxlength="30" placeholder="Ej. 1°">
        </div>
        <div class="alu-campo">
          <label for="pla-periodo">Periodo</label>
          <select id="pla-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="pla-tema">Tema</label>
          <input type="text" id="pla-tema" maxlength="200" placeholder="Ej. Pensamiento computacional">
        </div>
        <div class="alu-campo alu-campo-ancho">
          <label for="pla-proposito">Propósito / PDA</label>
          <input type="text" id="pla-proposito" placeholder="Ej. Propósito 7: resolver problemas">
        </div>
        <div class="alu-campo">
          <label for="pla-sesiones">N.º de sesiones (1–20)</label>
          <input type="number" id="pla-sesiones" min="1" max="20" step="1" value="6">
        </div>
        <div class="alu-campo">
          <label for="pla-duracion">Duración por sesión, min (10–180)</label>
          <input type="number" id="pla-duracion" min="10" max="180" step="1" value="50">
        </div>
        <div class="alu-campo alu-campo-ancho">
          <label for="pla-evaluacion">Evaluación (opcional)</label>
          <input type="text" id="pla-evaluacion" maxlength="200" placeholder="Ej. 70% evidencias, 30% examen">
        </div>
      </div>
      <p class="desc">Cada sesión se reparte en Inicio 20% / Desarrollo 60% / Cierre 20% (50 min → 10 / 30 / 10).</p>
      <label for="pla-texto">Texto de la secuencia</label>
      <!-- Fase 35: rows 14 → 10: con 14 filas los botones quedaban
           bajo la primera pantalla; sigue siendo redimensionable. -->
      <textarea id="pla-texto" rows="10" maxlength="50000" placeholder="Genera el borrador con Gemini o escríbelo a mano."></textarea>
      <button type="button" class="btn-accent" onclick="plaGenerarBorrador(this)">Generar borrador con Gemini</button>
      <button type="button" class="btn-primary" onclick="plaGuardarSecuencia(this)">Guardar secuencia</button>
      <div id="pla-estado" class="estado-msg"></div>
      </div><!-- /pla-form-tema -->

      <!-- Fase 7: formulario de planeación mensual (Primaria). -->
      <div id="plm-form-mensual" style="display:none;">
      <h2 class="zona-titulo">Nueva planeación mensual</h2>
      <p class="desc">Una planeación por grupo y por mes. Las fechas, los temas del manual y las páginas las escribes tú; Gemini redacta Inicio, Desarrollo y Cierre de cada sesión, y propone la PDA y las adecuaciones. Sin Gemini, todo se escribe a mano y se guarda igual.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="plm-materia">Materia</label>
          <input type="text" id="plm-materia" maxlength="100" placeholder="Ej. Computación 2">
        </div>
        <div class="alu-campo">
          <label for="plm-nivel">Nivel</label>
          <select id="plm-nivel">
            <option value="">Elige el nivel</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="plm-grado">Grado</label>
          <input type="text" id="plm-grado" maxlength="30" placeholder="Ej. 2°">
        </div>
        <div class="alu-campo">
          <label for="plm-periodo">Periodo</label>
          <select id="plm-periodo">
            <option value="">Elige el periodo</option>
          </select>
        </div>
        <div class="alu-campo">
          <label for="plm-mes">Mes</label>
          <select id="plm-mes"></select>
        </div>
        <div class="alu-campo">
          <label for="plm-ciclo">Ciclo escolar</label>
          <input type="text" id="plm-ciclo" maxlength="20" placeholder="Ej. 2026-2027">
        </div>
        <div class="alu-campo">
          <label for="plm-horario">Horario</label>
          <input type="text" id="plm-horario" maxlength="60" placeholder="Ej. Martes de 12:00 a 13:00 hrs">
        </div>
        <div class="alu-campo">
          <label for="plm-duracion">Duración por sesión, min (10–180)</label>
          <input type="number" id="plm-duracion" min="10" max="180" step="1" value="50">
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-proyecto">Proyecto</label>
          <input type="text" id="plm-proyecto" maxlength="200" placeholder="Ej. Evaluación del Primer Trimestre y Procesamiento de Imágenes Digitales">
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-campo">Campo formativo</label>
          <input type="text" id="plm-campo" placeholder="Ej. Saberes y Pensamiento Científico / De lo Humano y lo Comunitario">
        </div>
        <div class="alu-campo">
          <label for="plm-metodologia">Metodología</label>
          <input type="text" id="plm-metodologia" maxlength="200" placeholder="Ej. Aprendizaje Servicio (AS) / STEM">
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-ejes">Ejes articuladores</label>
          <textarea id="plm-ejes" rows="2" placeholder="Ej. Pensamiento Crítico, Artes y Experiencias Estéticas, Inclusión"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-problema">Tema o situación problema</label>
          <textarea id="plm-problema" rows="2"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-proposito">Propósito</label>
          <textarea id="plm-proposito" rows="2"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-contenidos">Contenidos</label>
          <textarea id="plm-contenidos" rows="2" placeholder="Ej. Evaluación Trimestral 1, Tema 9 (Visualización de archivos, Pág. 29)"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-pda">PDA</label>
          <textarea id="plm-pda" rows="2"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-instrumentos">Instrumentos de evaluación</label>
          <textarea id="plm-instrumentos" rows="2"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-adecuaciones">Adecuaciones / Ajustes razonables (DUA / TEA / TDAH)</label>
          <textarea id="plm-adecuaciones" rows="2"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-material">Material didáctico</label>
          <textarea id="plm-material" rows="2"></textarea>
        </div>
        <div class="alu-campo u-campo-completo">
          <label for="plm-observaciones">Observaciones</label>
          <textarea id="plm-observaciones" rows="2"></textarea>
        </div>
      </div>
      <p class="desc">Cada sesión se reparte en Inicio 20% / Desarrollo 60% / Cierre 20% (50 min → 10 / 30 / 10).</p>
      <h3 class="zona-titulo">Sesiones del mes</h3>
      <p class="desc">Una fila por sesión, con su fecha y su tema del manual. Marca «Sin sesión» en los días sin clase (CTE, suspensión) y escribe el motivo.</p>
      <div id="plm-sesiones"></div>
      <button type="button" class="btn-accent" onclick="plmAgregarFilaSesion()">+ Agregar sesión</button>
      <button type="button" class="btn-accent" onclick="plmGenerarTodas(this)">Generar todas con Gemini</button>
      <button type="button" class="btn-accent" onclick="plmGenerarPropuesta(this)">Proponer PDA y adecuaciones con Gemini</button>
      <button type="button" class="btn-primary" onclick="plmGuardarMensual(this)">Guardar planeación mensual</button>
      <div id="plm-estado" class="estado-msg"></div>
      </div><!-- /plm-form-mensual -->
      </div>

      <!-- Panel: Mis secuencias -->
      <div id="pla-panel-lista" class="asis-panel" style="display:none;">
      <h2 class="zona-titulo">Mis secuencias</h2>
      <p class="desc">Las secuencias guardadas, con su documento en Drive. Para generar los planes diarios, pulsa «Generar planes diarios», revísalos y guárdalos.</p>
      <!-- Fase 47: secuencias de periodo importadas a la BD. -->
      <div class="card" id="plp-periodo">
        <h3 class="zona-titulo">Secuencias de periodo</h3>
        <p class="desc">Secuencias importadas a la base de datos, sesión por sesión con fecha real: progreso, marca de sesión realizada con observación y plan diario por sesión. La vista Ahora muestra la sesión del día desde aquí.</p>
        <button type="button" class="btn-primary" onclick="plpSembrarPeriodo2(this)">Importar secuencias del Periodo 2 (1°, 2°, 3° A y 3° B)</button>
        <div id="plp-estado" class="estado-msg"></div>
        <div id="plp-lista"><p class="desc">Cargando secuencias de periodo…</p></div>
        <div id="plp-detalle"></div>
      </div>
      <!-- Fase 7b: cargar una secuencia desde un archivo (.docx o PDF). -->
      <div class="card" id="plc-cargar">
        <h3 class="zona-titulo">Cargar secuencia</h3>
        <p class="desc">Sube el documento de la secuencia (.docx o PDF). Se guarda en Drive, no en la base de datos. Después Gemini arma los planes diarios con lo que trae el documento. Si el documento trae dos grupos (ej. 3° A y 3° B), impórtalo una vez por grupo, con su grado («3° A» / «3° B»).</p>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="plc-archivo">Archivo (.docx, .doc o PDF, máx. 10 MB)</label>
            <input type="file" id="plc-archivo" accept=".docx,.doc,.pdf">
          </div>
          <div class="alu-campo">
            <label for="plc-materia">Materia</label>
            <input type="text" id="plc-materia" maxlength="100" placeholder="Ej. Computación 2">
          </div>
          <div class="alu-campo">
            <label for="plc-nivel">Nivel</label>
            <select id="plc-nivel">
              <option value="">Elige el nivel</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="plc-grado">Grado</label>
            <input type="text" id="plc-grado" maxlength="30" placeholder="Ej. 2°">
          </div>
          <div class="alu-campo">
            <label for="plc-periodo">Periodo (si abarca varios meses)</label>
            <input type="text" id="plc-periodo" maxlength="30" placeholder="Ej. Segundo periodo">
          </div>
          <div class="alu-campo">
            <label for="plc-mes">Mes</label>
            <select id="plc-mes"></select>
          </div>
          <div class="alu-campo">
            <label for="plc-ciclo">Ciclo escolar</label>
            <input type="text" id="plc-ciclo" maxlength="20" placeholder="Ej. 2026-2027">
          </div>
          <div class="alu-campo">
            <label for="plc-duracion">Duración por sesión, min (10–180)</label>
            <input type="number" id="plc-duracion" min="10" max="180" step="1" value="50">
          </div>
        </div>
        <button type="button" class="btn-primary" onclick="plcSubir(this)">Subir a Drive</button>
        <div id="plc-estado" class="estado-msg"></div>
        <div id="plc-subida"></div>
      </div>
      <div id="plc-lista-cargadas"><h3 class="zona-titulo">Secuencias cargadas</h3><p class="desc">Cargando secuencias…</p></div>
      <div id="plc-sesiones"></div>
      <div id="plc-planes" style="display:none;">
        <h3 class="zona-titulo">Planes diarios</h3>
        <p class="desc">Revisa los planes y corrígelos antes de guardar. Se guardan como Doc en Drive, no en la base de datos.</p>
        <textarea id="plc-planes-texto" rows="14" aria-label="Planes diarios"></textarea>
        <button type="button" class="btn-primary" onclick="plcGuardarPlanes(this)">Guardar planes en Drive</button>
        <button type="button" class="btn-accent" onclick="plcImprimir()">Imprimir</button>
        <div id="plc-planes-estado" class="estado-msg"></div>
      </div>
      <div id="plc-hoja" class="plc-hoja" style="display:none;">
        <h3 id="plc-hoja-titulo"></h3>
        <pre id="plc-hoja-texto"></pre>
      </div>
      <div id="pla-lista"><p class="desc">Cargando secuencias…</p></div>
      <div id="pla-ver"></div>
      <div id="pla-planes"></div>
      </div>
    </section>

    <!-- ==================== VISTA ADMINISTRAR ALUMNOS ====================
         Fase 22: la gestión de cuentas de alumnos SALE de Configuración
         y tiene su propia opción en el menú (sección «Alumnos»). El
         contenido es el mismo de la Fase 21, más la edición del correo
         y el usuario y la eliminación de cuentas (Fase 22).
         Fase 23: filtros (nivel, grado, estado y búsqueda) en la
         parte superior de la vista. Fase 48: las cuentas se ven en
         tabla (antes tarjetas) con orden por alumno o grupo y
         contador de resultados; el filtro de estado incluye
         pendiente, activa, desactivada, alumno dado de baja y
         sin cuenta (el select cfg-alu-filtro-activa de la Fase 23
         se fusionó en cfg-alu-filtro-estado). -->
    <section id="vista-administrar-alumnos" class="vista">
      <h2 class="zona-titulo">Administrar alumnos</h2>
      <p class="desc">Cuentas de acceso de los alumnos: registros pendientes, cuentas activas, creación directa, restauración de contraseñas, edición y eliminación de cuentas. No es la lista de alumnos (esa está en «Alumnos»).</p>
      <div class="config-rejilla" id="cfg-alu-rejilla">
        <div class="card config-tarjeta config-tarjeta-ancha">
          <h3><i class="bi bi-person-badge"></i> Cuentas de alumnos</h3>
          <p class="desc">Los alumnos se registran con su correo y su contraseña. Su registro queda pendiente hasta que lo apruebes aquí: así nadie puede registrarse con el nombre de otro. Para los niños sin correo, crea su cuenta directamente con un usuario y una contraseña sencillos.</p>
          <!-- Fase 23: filtros de las cuentas. Se combinan: nivel →
               grado, estado, activa y búsqueda por nombre, correo o
               usuario. Filtran tanto los pendientes como las cuentas. -->
          <div class="alu-filtros" id="cfg-alu-filtros">
            <div class="alu-campo">
              <label for="cfg-alu-filtro-nivel">Nivel</label>
              <select id="cfg-alu-filtro-nivel" onchange="cfgAluFiltroNivel_()"></select>
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-filtro-grado">Grado</label>
              <select id="cfg-alu-filtro-grado" onchange="cfgAluFiltroCambio_()"></select>
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-filtro-estado">Estado</label>
              <select id="cfg-alu-filtro-estado" onchange="cfgAluFiltroCambio_()">
                <option value="">Todas</option>
                <option value="pendiente">Pendientes</option>
                <option value="activa">Cuenta activa</option>
                <option value="desactivada">Cuenta desactivada</option>
                <option value="baja">Alumno dado de baja</option>
                <option value="sin-cuenta">Sin cuenta</option>
              </select>
            </div>
            <div class="alu-campo alu-busqueda">
              <label for="cfg-alu-filtro-texto">Buscar</label>
              <input type="text" id="cfg-alu-filtro-texto" placeholder="Nombre, correo o usuario" autocomplete="off" oninput="cfgAluFiltroCambio_()">
            </div>
            <button type="button" class="btn-accent" onclick="cfgAluLimpiarFiltros_()">Limpiar filtros</button>
          </div>
          <h3 class="zona-titulo">Registros pendientes</h3>
          <div id="cfg-alu-pendientes"><p class="desc">Cargando registros…</p></div>
          <h3 class="zona-titulo mt-16">Cuentas</h3>
          <div id="cfg-alu-lista"><p class="desc">Cargando cuentas…</p></div>
          <h3 class="zona-titulo alu-crear-titulo">Crear cuenta para un alumno</h3>
          <div class="alu-form-cuenta">
            <div class="alu-campo">
              <label for="cfg-alu-nuevo-nivel">Nivel</label>
              <select id="cfg-alu-nuevo-nivel" onchange="cfgAluAlCambiarNivel()"></select>
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-nuevo-grado">Grado</label>
              <select id="cfg-alu-nuevo-grado" onchange="cfgAluAlCambiarGrado()"></select>
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-nuevo-nombre">Alumno (sin cuenta)</label>
              <select id="cfg-alu-nuevo-nombre"></select>
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-nuevo-usuario">Usuario (sin espacios, para entrar)</label>
              <input type="text" id="cfg-alu-nuevo-usuario" maxlength="60" placeholder="Ej. ana.lopez" autocomplete="off">
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-nuevo-correo">Correo (opcional, solo si lo tiene)</label>
              <input type="text" id="cfg-alu-nuevo-correo" maxlength="120" placeholder="Opcional" autocomplete="off">
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-nuevo-contrasena">Contraseña (mínimo 6 caracteres)</label>
              <input type="text" id="cfg-alu-nuevo-contrasena" autocomplete="new-password">
            </div>
            <div class="alu-campo">
              <label for="cfg-alu-nuevo-confirmar">Confirmar contraseña</label>
              <input type="text" id="cfg-alu-nuevo-confirmar" autocomplete="new-password">
            </div>
            <button type="button" class="btn-primary" onclick="cfgAluGenerarContrasena_()">Generar contraseña</button>
            <button type="button" class="btn-primary" id="cfg-alu-crear" onclick="cfgCrearCuentaAlumno(this)">Crear cuenta</button>
          </div>
          <div id="cfg-alu-estado" class="estado-msg"></div>
        </div>
      </div>
    </section>

    <!-- ==================== VISTA MENSAJES (Fase 29) ====================
         Bandeja estilo correo del maestro: Recibidos (mensajes de los
         alumnos hacia él), Enviados, Supervisión (TODOS los mensajes
         entre alumnos, con filtros por grupo, alumno y fecha, buscador
         y filtro «solo marcados») y Nuevo mensaje (a cualquier alumno,
         uno a uno). Solo el maestro elimina mensajes, y es borrado
         suave: se esconde para los alumnos pero queda en Supervisión
         marcado con quién y cuándo. Fase 36: Gemini clasifica (normal /
         revisar / urgente / alerta) y, si es urgente, borra suave el
         mensaje y advierte al autor; la pestaña «Control» permite
         bloquear el envío por alumno, por grupo o para toda la
         escuela. -->
    <section id="vista-mensajes" class="vista">
      <h2 class="zona-titulo">Mensajes</h2>
      <p class="desc desc-larga" tabindex="0" title="Toca para ver la descripción completa">Bandeja de mensajes con tus alumnos: lo que te escriben, lo que les escribes y todo lo que se escriben entre ellos (Supervisión). También puedes escribirle a todo un grupo, a todo un nivel o a toda la escuela, ver por alumno qué ha enviado cada uno y leer los chats grupales en vivo en «Chats grupales» (escribir ahí y pausar un grupo cuando haga falta). Los alumnos no pueden borrar mensajes; solo tú, y el borrado es suave: el mensaje queda guardado en Supervisión. Gemini vigila los mensajes: si un alumno escribe algo grave, lo elimina y le advierte en privado; en «Control» puedes bloquear el envío por alumno, por grupo o para toda la escuela.</p>
      <div class="msg-pestanas" role="tablist" aria-label="Pestañas de mensajes">
        <button type="button" class="msg-tab msg-tab-activo" id="msg-mae-tab-recibidos" onclick="msgMaeCambiarPestana_('recibidos')" role="tab" aria-selected="true">Recibidos</button>
        <button type="button" class="msg-tab" id="msg-mae-tab-enviados" onclick="msgMaeCambiarPestana_('enviados')" role="tab" aria-selected="false">Enviados</button>
        <button type="button" class="msg-tab" id="msg-mae-tab-supervision" onclick="msgMaeCambiarPestana_('supervision')" role="tab" aria-selected="false">Supervisión</button>
        <button type="button" class="msg-tab" id="msg-mae-tab-chats" onclick="msgMaeCambiarPestana_('chats')" role="tab" aria-selected="false">Chats grupales</button>
        <button type="button" class="msg-tab" id="msg-mae-tab-por_alumno" onclick="msgMaeCambiarPestana_('por_alumno')" role="tab" aria-selected="false">Por alumno</button>
        <button type="button" class="msg-tab" id="msg-mae-tab-nuevo" onclick="msgMaeCambiarPestana_('nuevo')" role="tab" aria-selected="false">Nuevo mensaje</button>
        <button type="button" class="msg-tab" id="msg-mae-tab-control" onclick="msgMaeCambiarPestana_('control')" role="tab" aria-selected="false">Control</button>
      </div>
      <div id="msg-mae-filtros" hidden>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="msg-mae-f-nivel">Nivel</label>
            <select id="msg-mae-f-nivel" onchange="msgMaeFiltroNivelCambio_()"></select>
          </div>
          <div class="alu-campo">
            <label for="msg-mae-f-grado">Grado</label>
            <select id="msg-mae-f-grado" onchange="msgMaeFiltroGradoCambio_()"></select>
          </div>
          <div class="alu-campo">
            <label for="msg-mae-f-alumno">Alumno</label>
            <select id="msg-mae-f-alumno"><option value="">Todos los alumnos</option></select>
          </div>
          <div class="alu-campo">
            <label for="msg-mae-f-desde">Desde</label>
            <input type="date" id="msg-mae-f-desde">
          </div>
          <div class="alu-campo">
            <label for="msg-mae-f-hasta">Hasta</label>
            <input type="date" id="msg-mae-f-hasta">
          </div>
          <div class="alu-campo alu-busqueda">
            <label for="msg-mae-f-q">Buscar en el texto</label>
            <input type="text" id="msg-mae-f-q" placeholder="Palabra o frase" autocomplete="off">
          </div>
          <label class="alu-baja-toggle" for="msg-mae-f-marcados"><input type="checkbox" id="msg-mae-f-marcados"> Solo marcados (revisar o urgente)</label>
          <label class="alu-baja-toggle" for="msg-mae-f-maestro"><input type="checkbox" id="msg-mae-f-maestro"> Incluir mis mensajes</label>
          <div class="alu-campo">
            <label for="msg-mae-f-moderacion">Moderación</label>
            <select id="msg-mae-f-moderacion">
              <option value="">Todos</option>
              <option value="automaticos">Automáticos (borrados por Gemini)</option>
              <option value="manuales">Manuales (borrados por el maestro)</option>
            </select>
          </div>
          <div class="alu-campo">
            <label for="msg-mae-f-tipo">Tipo</label>
            <select id="msg-mae-f-tipo">
              <option value="">Todos</option>
              <option value="grupal">Solo chat grupal</option>
              <option value="individual">Solo mensajes 1 a 1</option>
            </select>
          </div>
          <button type="button" class="btn-accent" onclick="msgMaeCargarSupervision_()">Buscar</button>
          <button type="button" class="btn-alumno-sec" onclick="msgMaeLimpiarFiltros_()">Limpiar filtros</button>
          <button type="button" class="btn-alumno-sec" id="msg-mae-clasificar-pendientes" onclick="msgMaeClasificarPendientes_()">Clasificar pendientes con Gemini</button>
          <button type="button" class="btn-alumno-sec" id="msg-mae-vaciar-bandeja" onclick="msgMaeVaciarBandejaFiltro_()">Vaciar bandeja de este alumno</button>
        </div>
        <p class="desc msg-contadores" id="msg-mae-contadores"></p>
      </div>
      <div id="msg-mae-lista"><p class="desc">Cargando mensajes…</p></div>
      <div id="msg-mae-resumen" hidden></div>
      <div id="msg-mae-control" hidden></div>
      <!-- Fase 41: chats grupales en vivo del maestro. La lista de
           grupos y la conversación abierta las dibuja app-mensajes.js
           (msgMaeChats*); el sondeo incremental corre solo con esta
           pestaña activa. -->
      <div id="msg-mae-chats" hidden>
        <div id="msg-mae-chats-lista"><p class="desc">Cargando chats grupales…</p></div>
        <div id="msg-mae-chat-abierto" hidden>
          <p class="desc msg-hilo-titulo" id="msg-mae-chat-titulo"></p>
          <div class="msg-chat-linea" id="msg-mae-chat-linea"></div>
          <div class="msg-lectura-acciones">
            <button type="button" class="btn-alumno-sec" onclick="msgMaeChatVolver_()">Volver a los grupos</button>
            <button type="button" class="btn-alumno-sec" id="msg-mae-chat-pausa" onclick="msgMaeChatPausa_()"></button>
          </div>
          <button type="button" class="btn-alumno-sec msg-chat-anteriores" id="msg-mae-chat-anteriores" onclick="msgMaeChatAnteriores_()" hidden>Ver anteriores</button>
          <div class="msg-chat-lista" id="msg-mae-chat-hilo"><p class="desc">Cargando el chat…</p></div>
          <button type="button" class="btn-alumno msg-chat-nuevos" id="msg-mae-chat-nuevos" onclick="msgMaeChatIrFinal_()" hidden></button>
          <div class="msg-grupo-respuesta">
            <label for="msg-mae-chat-texto">Escribir en el chat del grupo</label>
            <textarea id="msg-mae-chat-texto" rows="2" maxlength="2000" placeholder="Escribe un mensaje para el grupo…"></textarea>
            <div class="msg-contador"><span id="msg-mae-chat-contador">0 / 2000</span></div>
            <button type="button" class="btn-alumno" id="msg-mae-chat-enviar" onclick="msgMaeChatEnviar_()">Enviar al grupo</button>
          </div>
        </div>
      </div>
      <div id="msg-mae-lectura" hidden><div id="msg-mae-lectura-contenido"></div></div>
      <div id="msg-mae-redactar" hidden>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="msg-mae-alcance">¿A quién va el mensaje?</label>
            <select id="msg-mae-alcance" onchange="msgMaeAlcanceCambio_()">
              <option value="uno">Un alumno</option>
              <option value="grupo">Todo el grupo</option>
              <option value="nivel">Todo el nivel</option>
              <option value="escuela">Toda la escuela</option>
            </select>
          </div>
        </div>
        <div class="alu-filtros" id="msg-mae-destino">
          <div class="alu-campo">
            <label for="msg-mae-nivel">Nivel</label>
            <select id="msg-mae-nivel" onchange="msgMaeNivelCambio_()"></select>
          </div>
          <div class="alu-campo">
            <label for="msg-mae-grado">Grado</label>
            <select id="msg-mae-grado" onchange="msgMaeGradoCambio_()"></select>
          </div>
          <div class="alu-campo">
            <label for="msg-mae-alumno">Alumno</label>
            <select id="msg-mae-alumno"></select>
          </div>
        </div>
        <p class="desc msg-conteo" id="msg-mae-conteo" hidden></p>
        <div class="alu-campo">
          <label for="msg-mae-texto">Mensaje</label>
          <textarea id="msg-mae-texto" rows="5" maxlength="2000" placeholder="Escribe tu mensaje…" oninput="msgMaeContarTexto_()"></textarea>
          <p class="desc" id="msg-mae-contador">0 / 2000</p>
        </div>
        <div class="msg-lectura-acciones">
          <button type="button" class="btn-primary" id="msg-mae-enviar" onclick="msgMaeEnviar_()">Enviar</button>
          <button type="button" class="btn-alumno-sec" onclick="msgMaeCambiarPestana_('recibidos')">Cancelar</button>
        </div>
      </div>
    </section>

    <!-- ==================== VISTA PROMOCIÓN ==================== -->
    <section id="vista-promocion" class="vista">
      <h2 class="zona-titulo">Promoción de ciclo</h2>
      <p class="desc">Promueve a los alumnos de un grupo al grado y nivel que les toca al acabar el ciclo o el semestre. El destino se calcula solo según la escalera (Preescolar 1°–3° → Primaria 1°; Primaria 1°–6° → Secundaria 1°; Secundaria 1°–3° → Bachillerato 1er semestre; Bachillerato 1er–6° semestre → Egresa); tú solo marcas las excepciones: los que se quedan, los que egresan y los cambios de destino. La historia (calificaciones, asistencia y observaciones) queda en el grupo viejo, donde se ganó; la carpeta de Drive del alumno se mueve a su grupo nuevo.</p>
      <div class="alu-filtros">
        <div class="alu-campo">
          <label for="pro-nivel">Nivel</label>
          <select id="pro-nivel" onchange="proNivelCambio_()"></select>
        </div>
        <div class="alu-campo">
          <label for="pro-grado">Grado</label>
          <select id="pro-grado"></select>
        </div>
        <button type="button" class="btn-accent" id="pro-ver" onclick="proVerAlumnos_()">Ver alumnos</button>
      </div>
      <p class="desc" id="pro-estado"></p>
      <div id="pro-lotes"></div>
      <div id="pro-tabla"></div>
      <div id="pro-destino-masivo"></div>
      <p class="desc" id="pro-conteos"></p>
      <div class="msg-lectura-acciones">
        <button type="button" class="btn-primary" id="pro-ejecutar" onclick="proEjecutar_()" disabled>Revisar y promover</button>
      </div>
      <!-- Fase 35: el botón nace deshabilitado; este texto fijo explica
           cómo se activa (antes no había nada que lo dijera). -->
      <p class="desc">Primero elige nivel y grado y pulsa «Ver alumnos»; ahí se activa «Revisar y promover».</p>
      <div id="pro-resultado"></div>
    </section>

    <!-- ==================== VISTA BÓVEDAS DE ALUMNOS (Fase 63) ==================== -->
    <section id="vista-bovedas-alumnos" class="vista">
      <h2 class="zona-titulo">Bóvedas de alumnos</h2>
      <p class="desc">Códigos de Google, contraseñas escolares y notas que los alumnos de Secundaria y Bachillerato respaldaron para recuperar sus cuentas. Solo tú, como admin, puedes verlas; cada apertura y copia queda en auditoría sin el secreto. La retención es manual: nada se borra solo.</p>
      <div class="card" id="bov-adm-bloqueo">
        <h3>Confirma tu contraseña</h3>
        <p class="desc">Por seguridad, esta sección pide tu contraseña de Gestión Escolar y se bloquea a los 5 minutos sin actividad.</p>
        <form onsubmit="event.preventDefault(); bovAdmReautenticar_(document.getElementById('bov-adm-entrar'));">
          <div class="alu-campo">
            <label for="bov-adm-contrasena">Contraseña</label>
            <input type="password" id="bov-adm-contrasena" autocomplete="current-password">
          </div>
          <div class="msg-lectura-acciones">
            <button type="submit" class="btn-primary" id="bov-adm-entrar">Entrar a bóvedas</button>
          </div>
        </form>
        <p class="desc" id="bov-adm-estado"></p>
      </div>
      <div id="bov-adm-panel" style="display:none;">
        <p class="desc"><span id="bov-adm-reloj"></span>
          <button type="button" class="btn-alumno-sec" onclick="bovAdmBloquear_()">Bloquear ahora</button></p>
        <div class="alu-filtros">
          <div class="alu-campo">
            <label for="bov-adm-grupo">Nivel y grupo</label>
            <select id="bov-adm-grupo" onchange="bovAdmCargarAlumnos_()"></select>
          </div>
          <label class="bov-usado"><input type="checkbox" id="bov-adm-incluir-baja" onchange="bovAdmCargarAlumnos_()"> Incluir alumnos de baja</label>
        </div>
        <div id="bov-adm-alumnos"></div>
        <div id="bov-adm-detalle"></div>
        <h3>Auditoría reciente</h3>
        <p class="desc">Últimos 100 accesos. Nunca incluye códigos ni contraseñas.</p>
        <div id="bov-adm-auditoria"></div>
      </div>
    </section>

    <!-- ==================== VISTA CONFIGURACIÓN ==================== -->
    <section id="vista-configuracion" class="vista">
      <h2 class="zona-titulo">Configuración</h2>
      <p class="desc">Logo de la escuela, periodos, Gemini y esquemas de evaluación.</p>
      <p class="desc" id="cfg-aviso-master" style="display:none;">Estás entrando como usuario normal: puedes ver la configuración, pero solo el master puede cambiarla.</p>

      <!-- Fase 10: Configuración agrupada por secciones. Fase 22: cada
           categoría es una tarjeta (.cfg-categoria) con su título; no se
           quita ninguna opción ni cambia ningún id de campo o botón.
           Fase 28: «Mi perfil» (tu foto) es la primera categoría: la
           ve cualquier maestro, no solo el master. -->
<div class="cfg-categoria">
      <h3 class="zona-titulo cfg-seccion-titulo">Mi perfil</h3>
      <div class="config-rejilla">
        <!-- Tarjeta: Mi foto de perfil (Fase 28). Opcional por ahora:
             si no hay foto, se ven tus iniciales. Solo la ven los
             maestros; nunca es pública. -->
        <div class="card config-tarjeta config-tarjeta-estrecha">
          <h3><i class="bi bi-person-circle"></i> Mi foto de perfil</h3>
          <p class="desc" id="cfg-perfil-nombre">Cargando…</p>
          <img id="cfg-perfil-foto" class="cfg-perfil-foto" style="display:none;" alt="Tu foto de perfil" onerror="cfgPerfilFotoError_(this)">
          <span id="cfg-perfil-iniciales" class="cfg-perfil-iniciales" aria-hidden="true">?</span>
          <label for="cfg-perfil-archivo">Foto nueva (JPG o PNG, máximo 2 MB)</label>
          <input type="file" id="cfg-perfil-archivo" accept="image/png,image/jpeg">
          <button type="button" class="btn-primary" onclick="cfgPerfilSubirFoto(this)">Subir mi foto</button>
          <button type="button" class="btn-accent" id="cfg-perfil-quitar" style="display:none;" onclick="cfgPerfilQuitarFoto(this)">Quitar mi foto</button>
          <p class="desc" id="cfg-perfil-estado"></p>
        </div>
      </div>

      </div>

<div class="cfg-categoria">
      <h3 class="zona-titulo cfg-seccion-titulo">Escuela</h3>
      <div class="config-rejilla">
        <!-- Tarjeta: Logo -->
        <div class="card config-tarjeta config-tarjeta-estrecha">
          <h3><i class="bi bi-image"></i> Logo de la escuela</h3>
          <p class="desc" id="cfg-logo-estado">Cargando…</p>
          <img id="cfg-logo-actual" style="display:none; max-width:180px;" alt="Logo actual de la escuela">
          <label for="cfg-logo-archivo">Archivo nuevo (PNG o JPG, máximo 2 MB)</label>
          <input type="file" id="cfg-logo-archivo" accept="image/png,image/jpeg">
          <button type="button" class="btn-primary" onclick="cfgSubirLogo(this)">Subir logo</button>
          <button type="button" class="btn-accent" id="cfg-logo-quitar" onclick="cfgQuitarLogo(this)">Quitar logo</button>
        </div>

        <!-- Tarjeta: Datos de la escuela (Fase 7). Nombre, CCT y directora
             por nivel: se usan en el encabezado y las firmas del Doc de la
             planeación mensual. Primaria ya viene precargada; los demás
             niveles se llenan cuando Josué tenga sus datos. -->
        <div class="card config-tarjeta config-tarjeta-ancha">
          <h3><i class="bi bi-bank"></i> Datos de la escuela</h3>
          <p class="desc">Nombre de la escuela, CCT y directora por nivel. Solo el master puede cambiarlos.</p>
          <h3 class="zona-titulo">Preescolar</h3>
          <div class="alu-filtros">
            <div class="alu-campo">
              <label for="cfg-escuela-preescolar-nombre">Nombre de la escuela</label>
              <input type="text" id="cfg-escuela-preescolar-nombre" maxlength="200">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-preescolar-cct">CCT</label>
              <input type="text" id="cfg-escuela-preescolar-cct" maxlength="20">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-preescolar-directora">Directora / Director</label>
              <input type="text" id="cfg-escuela-preescolar-directora" maxlength="120">
            </div>
          </div>
          <h3 class="zona-titulo">Primaria</h3>
          <div class="alu-filtros">
            <div class="alu-campo">
              <label for="cfg-escuela-primaria-nombre">Nombre de la escuela</label>
              <input type="text" id="cfg-escuela-primaria-nombre" maxlength="200">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-primaria-cct">CCT</label>
              <input type="text" id="cfg-escuela-primaria-cct" maxlength="20">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-primaria-directora">Directora / Director</label>
              <input type="text" id="cfg-escuela-primaria-directora" maxlength="120">
            </div>
          </div>
          <h3 class="zona-titulo">Secundaria</h3>
          <div class="alu-filtros">
            <div class="alu-campo">
              <label for="cfg-escuela-secundaria-nombre">Nombre de la escuela</label>
              <input type="text" id="cfg-escuela-secundaria-nombre" maxlength="200">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-secundaria-cct">CCT</label>
              <input type="text" id="cfg-escuela-secundaria-cct" maxlength="20">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-secundaria-directora">Directora / Director</label>
              <input type="text" id="cfg-escuela-secundaria-directora" maxlength="120">
            </div>
          </div>
          <h3 class="zona-titulo">Bachillerato</h3>
          <div class="alu-filtros">
            <div class="alu-campo">
              <label for="cfg-escuela-bachillerato-nombre">Nombre de la escuela</label>
              <input type="text" id="cfg-escuela-bachillerato-nombre" maxlength="200">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-bachillerato-cct">CCT</label>
              <input type="text" id="cfg-escuela-bachillerato-cct" maxlength="20">
            </div>
            <div class="alu-campo">
              <label for="cfg-escuela-bachillerato-directora">Directora / Director</label>
              <input type="text" id="cfg-escuela-bachillerato-directora" maxlength="120">
            </div>
          </div>
          <button type="button" class="btn-primary" id="cfg-guardar-escuela" onclick="cfgGuardarEscuela(this)">Guardar datos de la escuela</button>
          <div id="cfg-escuela-estado" class="estado-msg"></div>
        </div>
      </div>

      </div>

      <!-- Fase 31: la tarjeta «Reloj del encabezado» se quitó: ese
           reloj ya no existe (un solo reloj, de 24 h, en el bloque de
           clase de Inicio). La configuración guardada (relojTipo /
           relojFormato en api/configuracion.php) se conserva en el
           servidor pero ya no se usa; cfgGuardarReloj() queda sin
           botón que lo llame. -->

<div class="cfg-categoria">
      <h3 class="zona-titulo cfg-seccion-titulo">Periodos y evaluación</h3>
      <div class="config-rejilla">
        <!-- Tarjeta: Periodos -->
        <div class="card config-tarjeta config-tarjeta-ancha">
          <h3><i class="bi bi-calendar3"></i> Periodos</h3>
          <p class="desc">El periodo activo es el que se propone por defecto en los formularios.</p>
          <ul id="cfg-periodos-lista"></ul>
          <div class="alu-filtros">
            <div class="alu-campo">
              <label for="cfg-periodo-activo">Periodo activo</label>
              <select id="cfg-periodo-activo">
                <option value="">Elige el periodo activo</option>
              </select>
            </div>
            <button type="button" class="btn-primary" id="cfg-guardar-periodo" onclick="cfgGuardarPeriodoActivo(this)">Guardar periodo activo</button>
            <div class="alu-campo">
              <label for="cfg-periodo-nuevo">Periodo nuevo</label>
              <input type="text" id="cfg-periodo-nuevo" maxlength="30" placeholder="Ej. Cuarto Trimestre">
            </div>
            <button type="button" class="btn-accent" id="cfg-agregar-periodo" onclick="cfgAgregarPeriodo(this)">Agregar periodo</button>
          </div>
          <div id="cfg-periodo-estado" class="estado-msg"></div>
        </div>

        <!-- Tarjeta: Esquemas -->
        <div class="card config-tarjeta">
          <h3><i class="bi bi-percent"></i> Esquemas de evaluación</h3>
          <p class="desc">Rasgos y pesos por nivel (solo lectura aquí).</p>
          <div id="cfg-esquemas"><p class="desc">Cargando…</p></div>
        </div>
      </div>

      </div>

<div class="cfg-categoria">
      <h3 class="zona-titulo cfg-seccion-titulo">Gemini</h3>
      <div class="config-rejilla">
        <!-- Tarjeta: Gemini -->
        <div class="card config-tarjeta">
          <h3><i class="bi bi-stars"></i> Gemini (redacción asistida)</h3>
          <p class="desc" id="cfg-gemini-estado">Cargando…</p>
          <p class="desc">La llave se guarda en config.php (GEMINI_API_KEY), a mano en el File Manager, como las credenciales de Google. Nunca se muestra aquí.</p>
          <button type="button" class="btn-accent" id="cfg-gemini-probar" onclick="cfgProbarGemini(this)">Probar con un ejemplo</button>
          <p class="desc" id="cfg-gemini-prueba"></p>
        </div>
      </div>

      </div>

<div class="cfg-categoria" id="cfg-sec-bd" style="display:none;">
      <!-- Fase 10: sección «Base de datos», SOLO PARA MASTER (oculta por
           defecto; js/app-configuracion.js la muestra solo si sesionEsMaster_()). -->
      <h3 class="zona-titulo cfg-seccion-titulo">Base de datos</h3>
      <div class="config-rejilla" id="cfg-bd-rejilla" style="display:none;">
        <!-- Tarjeta: Base de datos (Fase 10, SOLO MASTER). Tamaño y
             diagrama entidad-relación. No muestra contenido de filas ni
             valores: solo nombres de tablas/columnas, conteos y tamaños. -->
        <div class="card config-tarjeta config-tarjeta-ancha">
          <h3><i class="bi bi-database"></i> Monitor de base de datos</h3>
          <p class="desc">Solo el usuario master ve esta sección. Tamaño total y por tabla, y diagrama entidad-relación de la base real. Nunca se muestra el contenido de las filas ni ningún valor de la tabla de usuarios.</p>
          <div class="bd-resumen" id="cfg-bd-resumen"><p class="desc">Cargando tamaño…</p></div>
          <div id="cfg-bd-tabla"><p class="desc">Cargando tablas…</p></div>
          <h3 class="zona-titulo mt-16">Diagrama entidad-relación</h3>
          <p class="desc">Las relaciones son lógicas (el esquema no tiene claves foráneas reales). El diagrama se dibuja en el navegador desde la base real.</p>
          <div class="bd-zoom">
            <button type="button" class="btn-accent" onclick="cfgBdZoom_(-1)">− Alejar</button>
            <button type="button" class="btn-accent" onclick="cfgBdZoom_(1)">+ Acercar</button>
            <button type="button" class="btn-accent" onclick="cfgBdZoom_(0)">Tamaño original</button>
            <button type="button" class="btn-accent" onclick="cfgCargarBaseDatos_()">Actualizar</button>
          </div>
          <div class="bd-diagrama-scroll" id="cfg-bd-scroll"><p class="desc" id="cfg-bd-diagrama-estado">Cargando diagrama…</p></div>
          <div id="cfg-bd-relaciones"></div>
          <p class="bd-aviso">Relaciones lógicas: alumnos ↔ asistencia / calificaciones / observaciones por nombre + apellidos + nivel + grado; alumnos ↔ planeaciones por periodo + nivel + grado; alumnos ↔ horarios por nivel + grupo; alumnos ↔ esquemas_calificacion y classroom_map por nivel. Periodos, usuarios, exámenes y configuración no tienen relación de datos con las demás tablas.</p>
          <div id="cfg-bd-estado" class="estado-msg"></div>
        </div>
      </div>

      </div>

<div class="cfg-categoria" id="cfg-sec-usuarios" style="display:none;">
      <!-- Fase 12: sección «Usuarios», SOLO PARA MASTER (oculta por
           defecto; js/app-configuracion.js la muestra solo si sesionEsMaster_()).
           Lista de usuarios y formulario para agregar uno nuevo. La
           contraseña nunca se muestra ni se guarda en claro: se guarda
           como hash SHA-256, igual que en el login. -->
      <h3 class="zona-titulo cfg-seccion-titulo">Usuarios</h3>
      <div class="config-rejilla" id="cfg-usr-rejilla" style="display:none;">
        <div class="card config-tarjeta config-tarjeta-ancha">
          <h3><i class="bi bi-people"></i> Usuarios de la app</h3>
          <p class="desc">Solo el usuario master ve esta sección. Aquí se agregan los usuarios que entran a la app y se activan o desactivan. La contraseña nunca se muestra: se guarda como hash, igual que en el login.</p>
          <div id="cfg-usr-lista"><p class="desc">Cargando usuarios…</p></div>
          <h3 class="zona-titulo mt-16">Agregar usuario nuevo</h3>
          <div class="alu-filtros">
            <div class="alu-campo">
              <label for="cfg-usr-nuevo-usuario">Usuario (sin espacios)</label>
              <input type="text" id="cfg-usr-nuevo-usuario" maxlength="60" placeholder="Ej. maria.perez" autocomplete="off">
            </div>
            <div class="alu-campo">
              <label for="cfg-usr-nuevo-nombre">Nombre completo</label>
              <input type="text" id="cfg-usr-nuevo-nombre" maxlength="120" placeholder="Ej. María Pérez" autocomplete="off">
            </div>
            <div class="alu-campo">
              <label for="cfg-usr-nuevo-contrasena">Contraseña (mínimo 6 caracteres)</label>
              <input type="password" id="cfg-usr-nuevo-contrasena" autocomplete="new-password">
            </div>
            <div class="alu-campo">
              <label for="cfg-usr-nuevo-confirmar">Confirmar contraseña</label>
              <input type="password" id="cfg-usr-nuevo-confirmar" autocomplete="new-password">
            </div>
            <div class="alu-campo">
              <label for="cfg-usr-nuevo-rol">Rol</label>
              <select id="cfg-usr-nuevo-rol">
                <option value="usuario">Usuario</option>
                <option value="master">Master</option>
              </select>
            </div>
            <button type="button" class="btn-primary" id="cfg-usr-agregar" onclick="cfgAgregarUsuario(this)">Agregar usuario</button>
          </div>
          <div id="cfg-usr-estado" class="estado-msg"></div>
        </div>
      </div>

      </div>

    </section>
  </div>
  </div><!-- /app-cuerpo -->

  <footer class="app-footer">Gestión Escolar <?= $VERSION_COMPLETA ?> · Creado por Ing. Josué Hernández Loyo</footer>
</div>

<!-- Contenedor de toasts (notificaciones flotantes no bloqueantes).
     Fase 26b: FUERA de .app. Antes vivía dentro de .app y, como
     aluMostrar_() pone .app en display:none en todas las pantallas del
     alumno, NINGÚN toast se veía en su panel (ni la confirmación
     «¿Eliminar este archivo de tu nube?», ni «¡Tu archivo ya está en tu
     nube!», ni los errores de la bienvenida): el toast se creaba en el
     DOM pero con ancho y alto 0, y solo aparecía al volver al panel del
     maestro. Fuera de .app se ve igual en el panel del maestro, en el
     del alumno y en la bienvenida (es position:fixed, así que su
     posición no cambia). -->
<div id="toast-container" aria-live="polite"></div>

<!-- Lógica del frente (orden: núcleo, reloj, auth, inicio, alumnos,
     asistencia, observaciones, horarios, ahora, calendario, reporte, calificaciones, exámenes, planeación, configuración, init). -->
<script src="js/app-core.js?v=90"></script>
<script src="js/app-reloj.js?v=90"></script>
<script src="js/app-auth.js?v=90"></script>
<script src="js/app-busqueda.js?v=90"></script>
<script src="js/app-inicio.js?v=90"></script>
<script src="js/app-alumnos.js?v=90"></script>
<script src="js/app-asistencia.js?v=90"></script>
<script src="js/app-observaciones.js?v=90"></script>
<script src="js/app-horarios.js?v=90"></script>
<script src="js/app-ahora.js?v=90"></script>
<script src="js/app-calendario.js?v=90"></script>
<script src="js/app-reporte-alumno.js?v=90"></script>
<script src="js/app-classroom-sync.js?v=90"></script>
<script src="js/app-calificaciones.js?v=90"></script>
<script src="js/app-examenes.js?v=90"></script>
<script src="js/app-planeacion.js?v=90"></script>
<script src="js/app-configuracion.js?v=90"></script>
<script src="js/app-administrar-alumnos.js?v=90"></script>
<script src="js/app-alumno.js?v=90"></script>
<script src="js/app-mensajes.js?v=90"></script>
<script src="js/app-tareas.js?v=90"></script>
<script src="js/app-promocion.js?v=90"></script>
<script src="js/app-boveda-alumnos.js?v=90"></script>
<script src="js/app-init.js?v=90"></script>
</body>
</html>

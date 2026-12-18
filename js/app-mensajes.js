/* ==========================================================================
   app-mensajes.js — Mensajes entre alumnos y profesor estilo bandeja de
   correo, Gestión Escolar V 3.1 (Fase 29)

   El alumno tiene «Mensajes» como 6ª sección de su panel (Entrada,
   Enviados, Nuevo mensaje) y una campana con sus no leídos en la barra
   superior. El maestro tiene «Mensajes» como 14ª vista (Recibidos,
   Enviados, Supervisión, Nuevo mensaje) y su campana en la barra azul
   de estado. Las notificaciones viven solo dentro de la app (sin push
   ni correo en esta versión).

   REGLAS (decididas con Josué, 9 dic 2026):
   - Solo uno a uno, sin grupos y sin asunto obligatorio; texto de
     hasta 2000 caracteres.
   - El alumno solo escribe a compañeros de su mismo grupo y a los
     profesores; el maestro escribe a cualquier alumno.
   - Los alumnos NO pueden borrar mensajes: solo el maestro, y es
     borrado suave (se esconde para los alumnos, queda en Supervisión).
   - El adjunto se elige de «Mis archivos» o se sube en el mismo paso
     con el botón «Subir archivo» (Fase 29c): el archivo sube a la
     nube del alumno con el endpoint de «Mis archivos»
     (api/archivos-alumno.php, acción subir, mismas reglas: ~10 MB,
     ejecutables bloqueados) y queda adjunto sin salir del redactar.
     Solo lo ven el remitente, el destinatario y el maestro. El
     adjunto viaja como `archivo_id` (id de la fila de
     archivos_alumno): el frente nunca ve el Drive ID y el servidor
     lo resuelve desde la tabla (Fase 29b).
   - Gemini clasifica el texto al enviarse (normal / revisar /
     urgente / alerta). Desde la Fase 36 actúa solo sobre lo grave:
     si es urgente borra suave el mensaje, advierte al autor y deja
     el reporte al maestro; la clasificación corre DESPUÉS de guardar
     el mensaje (acción `clasificar`, sin esperar su respuesta) y, si
     falla, el mensaje queda sin clasificar.

   Fase 29b (9 dic 2026, corrección de la verificación en vivo):
   - El adjunto se mandaba como drive_file_id y el frente lo armaba
     desde `a.drive_file_id`, que `listar` nunca devuelve: llegaba
     como 'undefined' y ningún mensaje guardaba adjunto. Ahora viaja
     el id de la fila y la lista muestra el clip con el nombre del
     archivo.
   - `msgAluReiniciar_()` borra las listas en caché al entrar al
     panel o al salir: sin recargar la página, un alumno que entra
     después de otro veía los compañeros del anterior (por eso A no
     aparecía en el Para de B ni en sus Compañeros).
   - Al responder, si el remitente no está en la lista Para (lista
     vieja), se agrega su opción al momento y se preselecciona.
   - Al eliminar en Supervisión se recarga Supervisión (antes se
     recargaba Recibidos y la lista quedaba en blanco).

   Fase 29c (9 dic 2026, «Subir y adjuntar» en un paso, decisión de
   Josué): botón «Subir archivo» en el redactar: sube con
   api/archivos-alumno.php (acción subir, las mismas reglas de «Mis
   archivos»: ~10 MB, ejecutables bloqueados) y adjunta el id de fila
   al mensaje sin salir del redactar. Si la subida falla, el
   redactar queda intacto y no se envía ningún adjunto roto.

   Fase 34 (10 dic 2026, docente a todos, supervisión por alumno,
   vigilancia de Gemini y conversación completa):
   - Masivo: el redactar del maestro tiene alcance (un alumno / todo
     el grupo / todo el nivel / toda la escuela); el conteo exacto se
     pide al servidor antes de enviar y se confirma; el envío usa la
     acción `enviar_masivo` y Enviados agrupa el lote en una fila.
   - Por alumno: pestaña «Por alumno» con el resumen por alumno
     (enviados, recibidos, revisar, urgente, sin clasificar, último
     envío y destinatarios); pulsar el nombre abre la conversación
     con ese alumno (Fase 34, requisito de Josué 09:03: ver el
     historial completo); el filtro «Alumno» de Supervisión es un
     selector por nombre que se llena con el roster del grupo.
   - Gemini: el maestro clasifica un mensaje individual desde la
     lectura y pide «Clasificar pendientes»; la campana suma los
     «revisar» de 7 días; Supervisión muestra contadores y admite
     «Incluir mis mensajes».
   - Conversación (bloque 4, requisito de Josué 09:03): al abrir un
     mensaje se ve el HILO COMPLETO con esa persona, en orden
     cronológico, no solo el mensaje suelto (acción `conversacion`).
   - Eliminar en Supervisión: cada fila trae su botón «Eliminar»
     (borrado suave con confirmación, como en la lectura); en el hilo
     cada burbuja del maestro también trae el suyo. Los alumnos nunca
     ven Eliminar.

   Fase 36 (10 dic 2026, moderación en tiempo real + control del
   docente; primera de la v3.2, aprobada por Josué con las 10
   propuestas del diseño): CAMBIO DE REGLA — la de la Fase 29
   («Gemini solo clasifica, nunca borra solo») queda sustituida por
   «Gemini actúa solo sobre lo grave; el maestro supervisa, restaura
   y bloquea». Clasificación estricta (4 etiquetas): `urgente` es
   CUALQUIER insulto, burla, obscenidad, agresión, amenaza o acoso,
   literal o en broma; `revisar` solo lo ambiguo; `alerta` solo
   autolesión (sin borrado ni advertencia: aviso urgente al maestro).
   Si es `urgente`, el frente recibe `moderado: true` de `clasificar`
   y avisa al autor: su mensaje desaparece y recibe la advertencia
   en privado (remitente `master`); el destinatario no recibe aviso.
   Supervisión gana el filtro «Moderación» (Automáticos/Manuales),
   los contadores «Alertas» y «Automáticos» y el botón «Bloquear
   alumno» en cada fila; «Por alumno» gana «Estado» y
   «Auto-eliminados»; la pestaña «Control» trae el interruptor
   general, la pausa por grupo, los bloqueados y el historial. El
   alumno bloqueado ve el aviso en «Nuevo mensaje» y su envío da
   403; sigue recibiendo. El chat grupal NO se construye aquí
   (Fase 37).

   Fase 37 (10 dic 2026, rediseño del panel del alumno; segunda de la
   v3.2): el chat grupal y el correo del alumno en 3 columnas.
   - «Mensajes» del alumno: carpetas con contador de no leídos /
     lista / lectura (en móvil lista → lectura → «Volver», con la
     clase msg-alu-leyendo en el envoltorio). El selector de adjuntos
     navega por las carpetas de «Mi nube» (con migas); «Subir
     archivo» sube dentro de la carpeta que se está viendo.
   - Chat grupal: un chat por grupo (msgChatAbrir_ / msgChatSalir_ /
     msgChatListar_ / msgChatEnviar_, con refresco cada 30 s solo con
     la sección abierta y «Ver anteriores» para los 100 más viejos).
     «En línea» = solo quien tiene el chat abierto; al salir de la
     sección se avisa (chat_salir). La campana del alumno suma los
     mensajes nuevos del chat desde su última vista (decisión 7) y
     tocar el aviso abre el chat. La moderación es la misma que en el
     1 a 1 (chat_clasificar después de enviar; si es urgente, el
     autor lo sabe en el momento). Sin adjuntos en el chat (solo
     texto + emoticones, que son texto).
   - Maestro: Supervisión mezcla 1 a 1 y chat (filtro «Tipo») y las
     filas del chat abren su hilo (msgMaeLeerGrupo_ / msgMaeRender-
     LecturaGrupo_, con caja para escribir en el chat y acciones
     Eliminar / Restaurar / Clasificar del grupo). Las alertas y los
     moderados del chat también salen en su campana (tipo_mensaje
     'grupal') y abren el hilo del grupo.

   Fase 41 (11 dic 2026, chat grupal en tiempo real para el
   profesor): Mensajes gana la pestaña «Chats grupales»
   (msgMaeChatsAbrir_ / msgMaeChatAbrirGrupo_ / msgMaeChatSondear_):
   lista de grupos con último mensaje, en línea y pausa
   (chat_grupos) y la conversación de cada grupo en vivo
   (chat_docente) con sondeo incremental cada 5 s —solo mensajes
   nuevos desde el último id y los cambios recientes—, sin perder
   la posición de lectura («N mensajes nuevos» si está leyendo
   arriba). El sondeo corre solo con la pestaña activa y la vista
   Mensajes en pantalla. Escribir, eliminar, restaurar y
   pausar/reactivar reutilizan chat_enviar, chat_eliminar,
   chat_restaurar y bloquear/desbloquear por grupo.
   ========================================================================== */

/* ---------------- Utilidades compartidas ---------------- */
var MSG_MAX_TEXTO = 2000;

/* Fase 69 (issue #8): selector de emoticones estándar del alumno.
   Son caracteres Unicode dentro del mismo texto del mensaje: no hay
   imágenes, stickers, adjuntos ni endpoints nuevos. Por eso el
   destinatario, el docente y Supervisión los ven igual y la
   moderación existente revisa el mensaje completo sin cambios. */
var MSG_EMOTICONES_ = [
  ['Caritas', [
    ['😀','sonrisa'],['😁','sonrisa amplia'],['😂','risa'],['🤣','carcajada'],
    ['😊','contento'],['😍','encantado'],['😘','beso'],['😎','con lentes de sol'],
    ['🤔','pensando'],['😐','neutral'],['😴','con sueño'],['😢','triste'],
    ['😭','llorando'],['😱','sorprendido'],['🥳','celebrando'],['🤗','abrazo']
  ]],
  ['Gestos y corazón', [
    ['👍','bien'],['👏','aplausos'],['🙌','manos arriba'],['🙏','por favor o gracias'],
    ['💪','fuerza'],['👋','hola'],['✌️','paz'],['🤝','acuerdo'],
    ['❤️','corazón'],['💙','corazón azul'],['💚','corazón verde'],['⭐','estrella'],
    ['✨','brillos'],['🎉','fiesta'],['🎈','globo'],['🏆','trofeo']
  ]],
  ['Escuela', [
    ['📚','libros'],['📖','libro abierto'],['✏️','lápiz'],['📝','nota'],
    ['🎒','mochila'],['💻','computadora'],['🔬','ciencia'],['🎨','arte'],
    ['🎵','música'],['⚽','futbol'],['🏀','basquetbol'],['🧠','idea'],
    ['💡','idea brillante'],['✅','correcto'],['📌','importante'],['⏰','hora']
  ]],
  ['Naturaleza y más', [
    ['☀️','sol'],['🌈','arcoíris'],['🌸','flor'],['🌳','árbol'],
    ['🐶','perro'],['🐱','gato'],['🦋','mariposa'],['🍎','manzana'],
    ['🍕','pizza'],['🎂','pastel'],['🚀','cohete'],['🌎','mundo'],
    ['🔥','fuego'],['💯','cien'],['👀','mirando'],['🫶','corazón con manos']
  ]]
];
var msgEmojiEscuchas_ = false;

function msgEmojiPanelId_(textoId) {
  return textoId === 'msg-chat-texto' ? 'msg-chat-emoji-panel' : 'msg-alu-emoji-panel';
}
function msgEmojiBotonId_(textoId) {
  return textoId === 'msg-chat-texto' ? 'msg-chat-emoji-boton' : 'msg-alu-emoji-boton';
}
function msgEmojiCerrarTodos_(exceptoId) {
  ['msg-alu-texto', 'msg-chat-texto'].forEach(function(textoId) {
    if (textoId === exceptoId) return;
    var panel = document.getElementById(msgEmojiPanelId_(textoId));
    var boton = document.getElementById(msgEmojiBotonId_(textoId));
    if (panel) panel.hidden = true;
    if (boton) boton.setAttribute('aria-expanded', 'false');
  });
}
function msgEmojiPintar_(textoId, panel) {
  if (!panel || panel.getAttribute('data-listo') === '1') return;
  var html = '';
  MSG_EMOTICONES_.forEach(function(grupo) {
    html += '<p class="msg-emoji-grupo">' + escaparHtml(grupo[0]) + '</p><div class="msg-emoji-rejilla">';
    grupo[1].forEach(function(item) {
      html += '<button type="button" class="msg-emoji-opcion" title="' + escaparHtml(item[1])
        + '" aria-label="Insertar emoticono: ' + escaparHtml(item[1]) + '" onclick="msgEmojiInsertar_(\''
        + textoId + '\', \'' + item[0] + '\')">' + item[0] + '</button>';
    });
    html += '</div>';
  });
  panel.innerHTML = html;
  panel.setAttribute('data-listo', '1');
}
function msgEmojiAlternar_(textoId, boton) {
  var texto = document.getElementById(textoId);
  var panel = document.getElementById(msgEmojiPanelId_(textoId));
  if (!texto || !panel || texto.disabled) return;
  var abrir = panel.hidden;
  msgEmojiCerrarTodos_(textoId);
  if (abrir) msgEmojiPintar_(textoId, panel);
  panel.hidden = !abrir;
  if (boton) boton.setAttribute('aria-expanded', abrir ? 'true' : 'false');
  if (!msgEmojiEscuchas_) {
    msgEmojiEscuchas_ = true;
    document.addEventListener('click', function(e) {
      if (!e.target.closest || !e.target.closest('.msg-emoji-barra, .msg-emoji-panel')) {
        msgEmojiCerrarTodos_('');
      }
    });
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') msgEmojiCerrarTodos_('');
    });
  }
}
function msgEmojiInsertar_(textoId, emoticono) {
  var texto = document.getElementById(textoId);
  if (!texto || texto.disabled) return;
  var inicio = typeof texto.selectionStart === 'number' ? texto.selectionStart : texto.value.length;
  var fin = typeof texto.selectionEnd === 'number' ? texto.selectionEnd : inicio;
  var nuevo = texto.value.slice(0, inicio) + emoticono + texto.value.slice(fin);
  if (nuevo.length > MSG_MAX_TEXTO) {
    showToast('Ya no cabe otro emoticono: el mensaje llegó al máximo de ' + MSG_MAX_TEXTO + ' caracteres.', 'error');
    return;
  }
  texto.value = nuevo;
  var cursor = inicio + emoticono.length;
  texto.focus();
  if (texto.setSelectionRange) texto.setSelectionRange(cursor, cursor);
  if (textoId === 'msg-chat-texto') msgChatContarTexto_();
  else msgAluContarTexto_();
}
function msgEmojiSincronizar_(textoId, deshabilitado) {
  var boton = document.getElementById(msgEmojiBotonId_(textoId));
  if (boton) boton.disabled = !!deshabilitado;
  if (deshabilitado) msgEmojiCerrarTodos_('');
}
var MSG_MESES_ = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

/* «2026-12-09 16:30:00» → «9 dic 2026, 16:30». */
function msgFecha_(fecha) {
  var s = String(fecha || '');
  var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(s);
  if (!m) return s;
  return parseInt(m[3], 10) + ' ' + MSG_MESES_[parseInt(m[2], 10) - 1]
    + ' ' + m[1] + ', ' + m[4] + ':' + m[5];
}

/* Primeras palabras del texto, para la lista y los avisos. */
function msgVistaPrevia_(texto, n) {
  var t = String(texto || '').replace(/\s+/g, ' ').trim();
  if (t.length <= n) return t;
  return t.slice(0, n - 1).trim() + '…';
}

/* Iniciales de un nombre («Apellidos Nombre» → «AN»), como
   aluIniciales_ en app-alumno.js. */
function msgIniciales_(nombre) {
  var partes = String(nombre || '').split(/\s+/).filter(function(p) { return p !== ''; });
  var ini = '';
  if (partes.length) ini += partes[0].charAt(0);
  if (partes.length > 1) ini += partes[1].charAt(0);
  return ini.toUpperCase() || '?';
}

/* Avatar del remitente: su foto (proxy api/foto-perfil.php, Fase 28)
   o el avatar de iniciales. Si la foto no carga, se cambia por las
   iniciales (mismo patrón que aluCompFotoError_ en app-alumno.js). */
function msgAvatarHtml_(nombre, foto) {
  var ini = msgIniciales_(nombre);
  if (foto) {
    return '<img class="msg-avatar-foto" src="' + escaparHtml(foto) + '" alt="Foto de '
      + escaparHtml(nombre) + '" onerror="msgFotoError_(this,\'' + escaparHtml(ini) + '\')">';
  }
  return '<span class="msg-avatar" aria-hidden="true">' + escaparHtml(ini) + '</span>';
}
function msgFotoError_(img, ini) {
  var span = document.createElement('span');
  span.className = 'msg-avatar';
  span.setAttribute('aria-hidden', 'true');
  span.textContent = ini;
  if (img.parentNode) img.parentNode.replaceChild(span, img);
}

/* Etiqueta de clasificación para el maestro (al alumno nunca se le
   muestra cómo clasificó Gemini su mensaje). Fase 36: `alerta` es la
   señal de autolesión (aviso urgente, sin borrado automático). */
function msgClasificacionHtml_(c) {
  if (c === 'urgente') return '<span class="msg-marca msg-marca-urgente">Urgente</span>';
  if (c === 'revisar') return '<span class="msg-marca msg-marca-revisar">Revisar</span>';
  if (c === 'alerta') return '<span class="msg-marca msg-marca-alerta">Alerta</span>';
  return '';
}

/* Fila de la lista: avatar, nombre, primeras palabras, fecha, punto de
   no leído, clip si trae adjunto y marcas del maestro. `extra` es el
   texto extra del maestro en Supervisión («A → B»). `conEliminar`
   (Fase 34, solo Supervisión del maestro) añade el botón «Eliminar»
   de esa fila, FUERA del botón de la fila: un botón dentro de otro
   botón no es válido y el clic abriría el mensaje en vez de borrarlo. */
function msgFilaHtml_(m, paraMaestro, extra, conEliminar) {
  /* Fase 37: la fila de un mensaje del chat grupal abre el hilo del
     grupo (msgAbrirGrupo_), no el hilo 1 a 1; sus botones Eliminar /
     Restaurar son los del grupo. */
  var esGrupo = m.tipo === 'grupal';
  var abrir = esGrupo ? 'msgAbrirGrupo_(' + m.id + ')' : 'msgAbrir_(' + m.id + ',' + (paraMaestro ? 'true' : 'false') + ')';
  var html = '<button type="button" class="msg-fila' + (m.leido ? '' : ' msg-fila-noleido') + '"'
    + ' onclick="' + abrir + '">'
    + '<span class="msg-fila-avatar">' + msgAvatarHtml_(m.de_nombre, m.de_foto) + '</span>'
    + '<span class="msg-fila-texto"><span class="msg-fila-nombre">'
    + escaparHtml(m.de_nombre) + (extra ? ' <span class="msg-fila-extra">' + escaparHtml(extra) + '</span>' : '')
    + '</span><span class="msg-fila-previa">' + escaparHtml(msgVistaPrevia_(m.texto, 90)) + '</span></span>'
    + '<span class="msg-fila-meta"><span class="msg-fila-fecha">' + escaparHtml(msgFecha_(m.creado_en)) + '</span>'
    + '<span class="msg-fila-iconos">'
    + (m.tiene_adjunto ? '<i class="bi bi-paperclip" title="Trae archivo adjunto"></i><span class="msg-fila-archivo" title="' + escaparHtml(m.nombre_archivo || 'Archivo adjunto') + '">' + escaparHtml(m.nombre_archivo || 'Archivo adjunto') + '</span>' : '')
    + (m.leido ? '' : '<span class="msg-punto" title="Sin leer"></span>')
    + '</span></span>'
    + (paraMaestro ? msgClasificacionHtml_(m.clasificacion) : '')
    + (paraMaestro && m.eliminado ? '<span class="msg-marca msg-marca-eliminado">' + (m.eliminado_por === 'sistema' ? 'Eliminado por sistema' : 'Eliminado') + '</span>' : '')
    + (paraMaestro && m.advertencia ? '<span class="msg-marca msg-marca-advertencia">Advertencia automática</span>' : '')
    + (esGrupo ? '<span class="msg-marca">Chat grupal</span>' : '')
    + '</button>';
  if (conEliminar && !m.eliminado) {
    return '<div class="msg-fila-con-eliminar">' + html
      + '<button type="button" class="btn-eliminar-usuario msg-fila-eliminar" onclick="' + (esGrupo ? 'msgMaeEliminarGrupo_' : 'msgMaeEliminar_') + '(' + m.id + ')">Eliminar</button>'
      + msgFilaBloquearHtml_(m) + '</div>';
  }
  /* Fase 35b: en Supervisión una fila eliminada trae «Restaurar» en
     vez de «Eliminar»: el mensaje vuelve a verse para los alumnos. */
  if (conEliminar && m.eliminado) {
    return '<div class="msg-fila-con-eliminar">' + html
      + '<button type="button" class="btn-alumno msg-fila-eliminar" onclick="' + (esGrupo ? 'msgMaeRestaurarGrupo_' : 'msgMaeRestaurar_') + '(' + m.id + ')">Restaurar</button>'
      + msgFilaBloquearHtml_(m) + '</div>';
  }
  return html;
}

/* Fase 36: en Supervisión cada fila de un alumno trae también
   «Bloquear»: bloquea el envío de ese alumno (con confirmación, en
   msgMaeBloquearAlumno_). Solo para mensajes de alumno; los del
   maestro no se bloquean. */
function msgFilaBloquearHtml_(m) {
  if (!m || m.de_tipo !== 'alumno') return '';
  return '<button type="button" class="btn-alumno-sec msg-fila-eliminar" onclick="msgMaeBloquearAlumno_(' + m.de_id + ',\'' + escaparHtml(m.de_nombre).replace(/'/g, "\\'") + '\')">Bloquear</button>';
}

/* Abre un mensaje: según el panel, la lectura del alumno o del maestro. */
function msgAbrir_(id, paraMaestro) {
  if (paraMaestro) msgMaeLeer_(id);
  else msgAluLeer_(id);
}

/* Fase 37: abre el hilo del chat grupal de un mensaje (desde una fila
   de Supervisión o desde un aviso de la campana). */
function msgAbrirGrupo_(id) {
  msgMaeLeerGrupo_(id);
}

/* ---------------- Hilo de conversación (Fase 34) ---------------- */
/* El historial completo entre dos participantes, en orden cronológico
   (el más viejo primero). Cada burbuja dice quién escribió y cuándo;
   la mía va a la derecha («Tú») y la del otro a la izquierda. El
   mensaje que se abrió queda marcado. El maestro ve la marca de
   Gemini y los eliminados (con quién y cuándo); el alumno nunca ve
   ni lo uno ni lo otro, y nunca ve Eliminar. El adjunto se descarga
   por `adjunto` como hoy. Fase 37: con `grupo` (el hilo del chat de
   un grupo), el botón Eliminar de cada burbuja es el del grupo. */
function msgHiloHtml_(mensajes, abiertoId, paraMaestro, grupo) {
  if (!mensajes.length) return '<p class="desc">Todavía no hay mensajes en esta conversación.</p>';
  var html = '<div class="msg-hilo">';
  mensajes.forEach(function(m) {
    var adjunto = m.tiene_adjunto
      ? '<p class="msg-adjunto"><i class="bi bi-paperclip"></i> ' + escaparHtml(m.nombre_archivo || 'Archivo adjunto')
        + ' <a href="api/mensajes.php?accion=adjunto&id=' + m.id + '" target="_blank" rel="noopener">Descargar</a></p>'
      : '';
    var lote = (paraMaestro && m.lote && m.lote_total > 1)
      ? '<span class="msg-fila-extra">Envío masivo · Lote ' + escaparHtml(m.lote) + ' · ' + m.lote_total + ' alumnos</span>'
      : '';
    html += '<div class="msg-hilo-burbuja' + (m.mio ? ' msg-hilo-mio' : '')
      + (m.id === abiertoId ? ' msg-hilo-actual' : '') + '">'
      + '<span class="msg-fila-avatar">' + msgAvatarHtml_(m.de_nombre, m.de_foto) + '</span>'
      + '<span class="msg-fila-texto"><span class="msg-fila-nombre">' + escaparHtml(m.mio ? 'Tú' : m.de_nombre) + '</span>'
      + '<span class="msg-lectura-texto">' + escaparHtml(m.texto) + '</span>'
      + adjunto
      + '<span class="msg-fila-fecha">' + escaparHtml(msgFecha_(m.creado_en)) + '</span>'
      + (paraMaestro ? msgClasificacionHtml_(m.clasificacion) : '')
      + (paraMaestro && m.advertencia ? '<span class="msg-marca msg-marca-advertencia">Advertencia automática</span>' : '')
      + (paraMaestro && m.eliminado
        ? '<span class="msg-marca msg-marca-eliminado">Eliminado por ' + escaparHtml(m.eliminado_por || '')
          + ' el ' + escaparHtml(msgFecha_(m.eliminado_en)) + '</span>' : '')
      + lote
      + (paraMaestro && !m.eliminado
        ? ' <button type="button" class="btn-eliminar-usuario msg-hilo-eliminar" onclick="' + (grupo ? 'msgMaeEliminarGrupo_' : 'msgMaeEliminar_') + '(' + m.id + ')">Eliminar</button>'
        : '')
      /* Fase 41: la burbuja eliminada trae «Restaurar» (antes solo
         estaba en la fila de Supervisión y en las acciones del hilo;
         en el chat en vivo el maestro restaura sin salir). */
      + (paraMaestro && m.eliminado
        ? ' <button type="button" class="btn-alumno msg-hilo-eliminar" onclick="' + (grupo ? 'msgMaeRestaurarGrupo_' : 'msgMaeRestaurar_') + '(' + m.id + ')">Restaurar</button>'
        : '')
      + '</span></div>';
  });
  return html + '</div>';
}

/* Cierra un desplegable de campana abierto al tocar fuera de él. */
function msgCerrarCampanasAlTocarFuera_(e) {
  var listas = document.querySelectorAll('.msg-campana-lista');
  listas.forEach(function(l) {
    if (!l.hidden) {
      var btn = l.previousElementSibling;
      if (btn && !btn.contains(e.target) && !l.contains(e.target)) l.hidden = true;
    }
  });
}
if (typeof document !== 'undefined' && document.addEventListener) {
  document.addEventListener('click', msgCerrarCampanasAlTocarFuera_);
}

/* ---------------- Campana del alumno ---------------- */
/* Contador de no leídos y lista de avisos en la barra superior del
   panel del alumno. Se actualiza al entrar al panel (la llama
   aluMostrarPanel_ en app-alumno.js) y después de leer o enviar. */
function msgAluActualizarCampana_() {
  var contador = document.getElementById('alu-campana-contador');
  var lista = document.getElementById('alu-campana-lista');
  if (!contador && !lista) return;
  aluFetch_('notificaciones', {
    endpoint: 'api/mensajes.php',
    params: { panel: 'alumno' },
  }).then(function(res) {
    var n = res.no_leidos || 0;
    if (contador) {
      contador.textContent = n > 99 ? '99+' : String(n);
      contador.hidden = n <= 0;
    }
    /* Fase 37: el contador de no leídos de la carpeta Entrada (el
       número junto a «Entrada»): solo los 1 a 1, sin el chat. */
    var contEntrada = document.getElementById('msg-alu-contador-entrada');
    if (contEntrada) {
      var ne = (res.no_leidos_entrada != null) ? res.no_leidos_entrada : n;
      contEntrada.textContent = ne > 99 ? '99+' : String(ne);
      contEntrada.hidden = ne <= 0;
    }
    if (lista) msgAluRenderCampana_(res.avisos || []);
  }).catch(function() { /* Sin campana si el servidor no responde. */ });
}

function msgAluRenderCampana_(avisos) {
  var lista = document.getElementById('alu-campana-lista');
  if (!lista) return;
  if (!avisos.length) {
    lista.innerHTML = '<p class="msg-campana-vacio">No tienes avisos por ahora.</p>';
    return;
  }
  var html = '';
  avisos.forEach(function(a) {
    /* Fase 37: el aviso del chat grupal abre el chat (no un mensaje
       1 a 1 ni marcar_leida: el chat no tiene leídos). Fase 39: el
       aviso de tarea abre la tarea (calificada, devuelta o con
       comentario del maestro). */
    var esChat = a.tipo === 'chat_grupal';
    var esTarea = a.tipo === 'tarea_calificada';
    html += '<button type="button" class="msg-aviso' + (a.leido ? '' : ' msg-aviso-noleido') + '"'
      + ' onclick="msgAluAvisoAbrir_(' + a.id + ',' + (esChat ? '\'chat_grupal\'' : (esTarea ? '\'tarea_calificada\'' : 'null')) + ',' + (esTarea ? a.tarea_id : 'null') + ')">'
      + '<span class="msg-fila-avatar">' + msgAvatarHtml_(a.de_nombre, a.de_foto) + '</span>'
      + '<span class="msg-fila-texto"><span class="msg-fila-nombre">' + escaparHtml(a.de_nombre)
      + (esChat ? ' <span class="msg-marca">Chat grupal</span>' : '')
      + (esTarea ? ' <span class="msg-marca">Tarea</span>' : '')
      + (esLogin ? ' <span class="msg-marca msg-marca-urgente">Acceso</span>' : '') + '</span>'
      + '<span class="msg-fila-previa">' + escaparHtml(msgVistaPrevia_(a.texto_corto, 70)) + '</span></span>'
      + '<span class="msg-fila-fecha">' + escaparHtml(msgFecha_(a.creado_en)) + '</span>'
      + '</button>';
  });
  lista.innerHTML = html;
}

function msgAluCampanaToggle_() {
  var lista = document.getElementById('alu-campana-lista');
  if (!lista) return;
  lista.hidden = !lista.hidden;
  if (!lista.hidden) msgAluActualizarCampana_();
}

/* Tocar un aviso abre el mensaje y lo marca leído. Fase 37: el aviso
   del chat grupal abre la sección «Chat grupal» (sin marcar nada).
   Fase 39: el aviso de tarea abre la tarea en la sección «Tareas». */
function msgAluAvisoAbrir_(id, tipo, tareaId) {
  var lista = document.getElementById('alu-campana-lista');
  if (lista) lista.hidden = true;
  if (tipo === 'chat_grupal') {
    aluIrSeccion_('chat-grupal');
    return;
  }
  if (tipo === 'tarea_calificada') {
    if (typeof tarAluAbrirAviso_ === 'function') tarAluAbrirAviso_(tareaId);
    return;
  }
  aluFetch_('marcar_leida', {
    endpoint: 'api/mensajes.php',
    method: 'POST',
    body: { id: id, panel: 'alumno' },
  }).catch(function() {});
  aluIrSeccion_('mensajes');
  msgAluLeer_(id);
}

/* ---------------- Mensajes del alumno ---------------- */
var msgAluDatos_ = { carpeta: 'entrada', lista: [], destinatarios: null, adjunto: null, archivos: [] };

/* Fase 29b: borra el estado en caché del alumno (lista, destinatarios,
   adjunto y archivos). La llama aluMostrarPanel_ al entrar al panel y
   aluSalir() al salir: salir NO recarga la página, así que sin este
   reinicio el siguiente alumno que entraba en la misma pestaña veía
   los compañeros del anterior (por eso A no aparecía en el Para de B
   ni en sus Compañeros de clase). */
function msgAluReiniciar_() {
  msgAluDatos_ = { carpeta: 'entrada', lista: [], destinatarios: null, adjunto: null, archivos: [] };
  /* Fase 37: también se para el refresco del chat grupal (si estaba
     abierto) y se avisa al servidor que el alumno ya no está en
     línea: salir NO recarga la página. */
  if (typeof msgChatSalir_ === 'function') msgChatSalir_();
}

/* Entrada a la sección «Mensajes» (la llama aluIrSeccion_ en
   app-alumno.js). Carga la carpeta Entrada y los destinatarios. */
function msgAluAbrir_() {
  /* MostrarPestana_ ya recarga la lista de la carpeta (enmienda 29c). */
  msgAluMostrarPestana_('entrada');
  if (!msgAluDatos_.destinatarios) msgAluCargarDestinatarios_();
  msgAluActualizarCampana_();
}

function msgAluMostrarPestana_(cual) {
  msgAluDatos_.carpeta = cual;
  var tabs = ['entrada', 'enviados', 'nuevo'];
  tabs.forEach(function(t) {
    var b = document.getElementById('msg-alu-tab-' + t);
    if (b) { b.classList.toggle('msg-tab-activo', t === cual); b.setAttribute('aria-selected', t === cual ? 'true' : 'false'); }
  });
  var lista = document.getElementById('msg-alu-lista');
  var lectura = document.getElementById('msg-alu-lectura');
  var redactar = document.getElementById('msg-alu-redactar');
  if (lista) lista.hidden = cual === 'nuevo';
  if (lectura) lectura.hidden = true;
  if (redactar) redactar.hidden = cual !== 'nuevo';
  /* Fase 37: al cambiar de carpeta se sale de la lectura (en móvil
     vuelven a verse las carpetas y la lista). */
  var correo = document.getElementById('msg-alu-correo');
  if (correo) correo.classList.remove('msg-alu-leyendo');
  /* Fase 34: al salir del hilo se olvida el mensaje abierto. */
  msgAluDatos_.abierto = null;
  msgAluDatos_.hiloOtro = null;
  if (cual === 'nuevo') {
    msgAluAbrirRedactar_();
    /* Fase 36: al abrir el redactar se pregunta si el alumno puede
       enviar (aviso + redactar deshabilitado si está bloqueado). */
    msgAluEstadoBloqueo_();
    /* El «Para» se carga al entrar a la sección, pero si se pulsa la
       pestaña directamente también debe estar. */
    if (!msgAluDatos_.destinatarios) msgAluCargarDestinatarios_();
  }
  /* Enmienda 29c (defecto hallado en la verificación en vivo de la
     29b, 9 dic 2026): pulsar «Enviados» (o «Entrada») solo marcaba
     la pestaña como activa y cambiaba msgAluDatos_.carpeta, pero
     nunca recargaba la lista: la vista seguía mostrando la carpeta
     anterior (la Entrada). Por eso la pestaña Enviados no cambiaba
     la lista ni tras recargar la página. La lista solo se cargaba
     al entrar a la sección y tras enviar. Ahora cada cambio de
     carpeta recarga su lista. */
  if (cual === 'entrada' || cual === 'enviados') msgAluCargarLista_(cual);
}

function msgAluCargarLista_(carpeta) {
  var lista = document.getElementById('msg-alu-lista');
  if (lista) lista.innerHTML = '<p class="desc">Cargando mensajes…</p>';
  aluFetch_('listar', {
    endpoint: 'api/mensajes.php',
    params: { carpeta: carpeta, panel: 'alumno' },
  }).then(function(res) {
    msgAluDatos_.lista = res.mensajes || [];
    msgAluRenderLista_();
  }).catch(function(err) {
    if (lista) lista.innerHTML = '<p class="desc">No se pudieron cargar los mensajes: ' + escaparHtml(err.message) + '</p>';
  });
}

function msgAluRenderLista_() {
  var lista = document.getElementById('msg-alu-lista');
  if (!lista) return;
  var mensajes = msgAluDatos_.lista;
  if (!mensajes.length) {
    /* Fase 35: la bandeja vacía explica qué hacer y lleva a «Nuevo
       mensaje». */
    lista.innerHTML = '<div class="msg-vacio"><p class="desc">'
      + (msgAluDatos_.carpeta === 'entrada'
        ? 'Todavía no te ha escrito nadie. Puedes escribir a un compañero o a tu maestro desde «Nuevo mensaje».'
        : 'Todavía no has enviado ningún mensaje. Escríbele a un compañero o a tu maestro desde «Nuevo mensaje».') + '</p>'
      + '<button type="button" class="btn-alumno" onclick="msgAluMostrarPestana_(\'nuevo\')">Escribir un mensaje</button></div>';
    return;
  }
  var html = '';
  mensajes.forEach(function(m) {
    html += msgFilaHtml_(m, false, msgAluDatos_.carpeta === 'enviados'
      ? 'Para: ' + m.para_nombre : '');
  });
  lista.innerHTML = html;
}

/* Lee un mensaje: abre el HILO completo con esa persona (Fase 34),
   en orden cronológico, y marca leídos los mensajes del hilo que iban
   para el alumno. */
function msgAluLeer_(id) {
  aluFetch_('conversacion', {
    endpoint: 'api/mensajes.php',
    method: 'POST',
    body: { id: id, panel: 'alumno' },
  }).then(function(res) {
    msgAluRenderLectura_(res, id);
    msgAluActualizarCampana_();
  }).catch(function(err) {
    showToast('No se pudo abrir el mensaje: ' + err.message, 'error');
  });
}

/* Abre el hilo con una persona (al pulsar su nombre): el servidor
   resuelve el hilo entre el alumno y esa persona. */
function msgAluAbrirConversacion_(tipo, id) {
  aluFetch_('conversacion', {
    endpoint: 'api/mensajes.php',
    method: 'POST',
    body: { con: tipo + ':' + id, panel: 'alumno' },
  }).then(function(res) {
    var mensajes = res.mensajes || [];
    msgAluRenderLectura_(res, mensajes.length ? mensajes[mensajes.length - 1].id : 0);
    msgAluActualizarCampana_();
  }).catch(function(err) {
    showToast('No se pudo abrir la conversación: ' + err.message, 'error');
  });
}

/* Lectura con el hilo completo (Fase 34): la cabecera dice con quién
   es la conversación, debajo va todo el intercambio y al final las
   acciones del mensaje abierto (Responder y Volver). El alumno nunca
   ve Eliminar. */
function msgAluRenderLectura_(res, abiertoId) {
  var lectura = document.getElementById('msg-alu-lectura');
  var cont = document.getElementById('msg-alu-lectura-contenido');
  if (!lectura || !cont) return;
  lectura.hidden = false;
  /* Fase 37b (defecto de la verificación en vivo de la 37, paso 2):
     la lista ya NO se oculta aquí. Antes esta función marcaba la
     lista como oculta con el atributo hidden, y ese atributo la
     escondía en TODOS los anchos: en escritorio, al abrir un mensaje,
     la lectura sustituía a la lista (carpetas + lectura, con hueco a
     la derecha) en vez de verse las 3 columnas a la vez. Que la lista
     se oculte solo en móvil lo manda la clase msg-alu-leyendo + el CSS
     (max-width: 1023px); en escritorio la clase no esconde nada. */
  var correo = document.getElementById('msg-alu-correo');
  if (correo) correo.classList.add('msg-alu-leyendo');
  var mensajes = res.mensajes || [];
  var abierto = null;
  mensajes.forEach(function(m) { if (m.id === abiertoId) abierto = m; });
  if (!abierto && mensajes.length) abierto = mensajes[mensajes.length - 1];
  msgAluDatos_.abierto = abierto || null;
  msgAluDatos_.hiloOtro = res.otro || null;
  var cabecera = '<p class="desc msg-hilo-titulo">';
  if (res.otro) cabecera += 'Conversación con ' + escaparHtml(res.otro.nombre);
  else if (res.participantes) cabecera += 'Conversación entre ' + escaparHtml(res.participantes.a.nombre) + ' y ' + escaparHtml(res.participantes.b.nombre);
  else cabecera += 'Conversación';
  cabecera += '</p>';
  cont.innerHTML = cabecera + msgHiloHtml_(mensajes, abiertoId, false)
    + '<div class="msg-lectura-acciones">'
    + (abierto ? '<button type="button" class="btn-alumno" onclick="msgAluResponder_(' + abierto.id + ')">Responder</button> ' : '')
    + '<button type="button" class="btn-alumno-sec" onclick="msgAluVolverLista_()">Volver</button></div>';
  /* Los mensajes del hilo ya no son «sin leer» en la lista que queda detrás. */
  mensajes.forEach(function(m) {
    msgAluDatos_.lista.forEach(function(x) { if (x.id === m.id) x.leido = true; });
  });
}

function msgAluVolverLista_() {
  var lectura = document.getElementById('msg-alu-lectura');
  var lista = document.getElementById('msg-alu-lista');
  if (lectura) lectura.hidden = true;
  if (lista) lista.hidden = false;
  /* Fase 37: en móvil vuelven a verse las carpetas y la lista. */
  var correo = document.getElementById('msg-alu-correo');
  if (correo) correo.classList.remove('msg-alu-leyendo');
  msgAluDatos_.abierto = null;
  msgAluDatos_.hiloOtro = null;
  msgAluRenderLista_();
}

/* Responder abre el redactar con el destinatario ya puesto: en el
   hilo, la otra persona; si se abrió desde la lista vieja, el
   remitente del mensaje (compañero o profesor). */
function msgAluResponder_(id) {
  var otro = msgAluDatos_.hiloOtro;
  if (otro) {
    msgAluMostrarPestana_('nuevo');
    msgAluAbrirRedactar_(otro.tipo, otro.id, otro.nombre);
    return;
  }
  var m = null;
  msgAluDatos_.lista.forEach(function(x) { if (x.id === id) m = x; });
  if (!m && msgAluDatos_.abierto && msgAluDatos_.abierto.id === id) m = msgAluDatos_.abierto;
  if (!m) { msgAluMostrarPestana_('nuevo'); return; }
  msgAluMostrarPestana_('nuevo');
  msgAluAbrirRedactar_(m.de_tipo, m.de_id, m.de_nombre);
}

/* ---------------- Redactar (alumno) ---------------- */
function msgAluCargarDestinatarios_() {
  aluFetch_('destinatarios', {
    endpoint: 'api/mensajes.php',
    params: { panel: 'alumno' },
  }).then(function(res) {
    msgAluDatos_.destinatarios = res;
    msgAluLlenarPara_();
  }).catch(function() { /* El «Para» queda vacío y avisa al enviar. */ });
}

function msgAluLlenarPara_(seleccion, nombreSeleccion) {
  var sel = document.getElementById('msg-alu-para');
  if (!sel) return;
  var d = msgAluDatos_.destinatarios;
  /* Las opciones se crean con createElement (patrón llenarSelect_ en
     app-core.js): el innerHTML no crea opciones reales en un SELECT. */
  sel.innerHTML = '';
  function opcion(valor, texto, deshabilitada) {
    var o = document.createElement('option');
    o.value = valor;
    o.textContent = texto;
    if (deshabilitada) o.disabled = true;
    sel.appendChild(o);
  }
  opcion('', 'Elige a quién le escribes…');
  if (d) {
    if ((d.companeros || []).length) {
      opcion('', '— Compañeros de mi grupo —', true);
      d.companeros.forEach(function(c) {
        opcion('alumno:' + c.id, c.nombre);
      });
    }
    if ((d.maestros || []).length) {
      opcion('', '— Profesores —', true);
      d.maestros.forEach(function(p) {
        opcion('maestro:' + p.id, p.nombre);
      });
    }
  }
  if (seleccion) {
    sel.value = seleccion;
    /* Fase 29b: si la lista es vieja y el remitente no está en ella,
       se agrega su opción al momento (con el nombre que trae el
       mensaje) para que «Responder» lo deje seleccionado. */
    if (sel.value !== seleccion && nombreSeleccion) {
      opcion(seleccion, nombreSeleccion);
      sel.value = seleccion;
    }
  }
}

/* Abre el redactar; `para` opcional «tipo:id» (al responder). */
function msgAluAbrirRedactar_(paraTipo, paraId, paraNombre) {
  msgAluDatos_.adjunto = null;
  msgAluPintarAdjunto_();
  var texto = document.getElementById('msg-alu-texto');
  if (texto) texto.value = '';
  msgEmojiCerrarTodos_('');
  msgAluContarTexto_();
  msgAluLlenarPara_(paraTipo && paraId ? paraTipo + ':' + paraId : null, paraNombre);
  var picker = document.getElementById('msg-alu-adjuntos-lista');
  if (picker) picker.hidden = true;
  /* Fase 29c: el estado de la subida anterior no se arrastra al
     redactar nuevo (ni el archivo elegido en el input oculto). */
  var subirInput = document.getElementById('msg-alu-subir-input');
  if (subirInput) subirInput.value = '';
  var subirEstado = document.getElementById('msg-alu-subir-estado');
  if (subirEstado) { subirEstado.hidden = true; subirEstado.textContent = ''; }
}

function msgAluContarTexto_() {
  var texto = document.getElementById('msg-alu-texto');
  var cont = document.getElementById('msg-alu-contador');
  if (texto && cont) cont.textContent = (texto.value.length) + ' / ' + MSG_MAX_TEXTO;
}

/* Adjuntar desde «Mi nube»: muestra la nube del alumno para
   elegir un archivo. Si la nube está vacía, el botón «Subir archivo»
   (Fase 29c) sube uno y lo adjunta en el mismo paso. Fase 38: lista
   PLANA (sin carpetas); msgAluAdjCarpeta_ queda en 0 (raíz) y la
   subida con «Subir archivo» va a la raíz. */
var msgAluAdjCarpeta_ = 0;
/* Elige un archivo de «Mi nube» para adjuntarlo al mensaje. */
function msgAluElegirAdjunto_() {
  var picker = document.getElementById('msg-alu-adjuntos-lista');
  if (!picker) return;
  picker.hidden = !picker.hidden;
  if (picker.hidden) return;
  picker.innerHTML = '<p class="desc">Cargando tus archivos…</p>';
  /* La lista de la nube del alumno (Fase 26): cada archivo trae solo
     su id de fila, su nombre y su tamaño; el Drive ID NUNCA llega al
     frente, por diseño. Fase 29b: se adjunta el id de la fila
     (archivo_id) y el servidor resuelve el Drive ID desde la tabla.
     Fase 38: lista PLANA (?todos=1, sin carpetas): todos los archivos
     del alumno, estén o no dentro de una carpeta. */
  aluArchFetch_('listar', { params: { todos: 1 } }).then(function(res) {
    var archivos = res.archivos || [];
    msgAluDatos_.archivos = archivos;
    var html = '<p class="desc">Elige un archivo de tu nube:</p>';
    if (!archivos.length) {
      html += '<p class="desc">Aún no has subido archivos. Usa el botón «Subir archivo» para subir uno y adjuntarlo.</p>';
      picker.innerHTML = html;
      return;
    }
    archivos.forEach(function(a) {
      html += '<button type="button" class="msg-archivo-opcion" onclick="msgAluAdjuntar_('
        + (parseInt(a.id, 10) || 0) + ')">'
        + '<i class="bi bi-paperclip"></i> ' + escaparHtml(a.nombre) + '</button>';
    });
    picker.innerHTML = html;
  }).catch(function(err) {
    picker.innerHTML = '<p class="desc">No se pudieron cargar tus archivos: ' + escaparHtml(err.message) + '</p>';
  });
}

function msgAluAdjuntar_(archivoId) {
  var nombre = '';
  (msgAluDatos_.archivos || []).forEach(function(a) {
    if (parseInt(a.id, 10) === archivoId) nombre = a.nombre;
  });
  if (!nombre) return; /* Id desconocido: no se adjunta nada. */
  msgAluDatos_.adjunto = { archivo_id: archivoId, nombre: nombre };
  msgAluPintarAdjunto_();
  var picker = document.getElementById('msg-alu-adjuntos-lista');
  if (picker) picker.hidden = true;
}

/* «Subir y adjuntar» en un paso (Fase 29c): el alumno elige un archivo
   de su dispositivo, se sube a su nube con el MISMO endpoint de «Mis
   archivos» (api/archivos-alumno.php, acción subir, multipart) y queda
   adjunto al mensaje sin salir del redactar. Mismas reglas que «Mis
   archivos»: ~10 MB y ejecutables bloqueados (la validación del frente
   usa las listas de app-alumno.js; el servidor vuelve a validar).
   Si la subida falla, el redactar queda intacto: el adjunto anterior
   (si había) se conserva y el mensaje NO se envía con un adjunto
   roto. El adjunto resultante viaja como archivo_id (id de fila),
   igual que al elegir de la nube (Fase 29b). */
function msgAluSubirAdjunto_(input) {
  var estado = document.getElementById('msg-alu-subir-estado');
  var f = input && input.files ? input.files[0] : null;
  if (!f) return;
  /* Validación en el frente (mismos mensajes que «Mis archivos»); si
     las listas no están cargadas, el servidor valida de todos modos. */
  var ext = (typeof aluArchExtension_ === 'function') ? aluArchExtension_(f.name) : '';
  var bloqueadas = (typeof ALU_ARCH_BLOQUEADAS !== 'undefined') ? ALU_ARCH_BLOQUEADAS : [];
  var permitidas = (typeof ALU_ARCH_EXTS !== 'undefined') ? ALU_ARCH_EXTS : [];
  var maxBytes = (typeof ALU_ARCH_MAX_BYTES !== 'undefined') ? ALU_ARCH_MAX_BYTES : 10 * 1024 * 1024;
  var error = '';
  if (ext !== '' && bloqueadas.indexOf(ext) !== -1) {
    error = 'Ese tipo de archivo no se puede subir por seguridad.';
  } else if (permitidas.length && permitidas.indexOf(ext) === -1) {
    error = 'El archivo debe ser documento, PDF, imagen, presentación, hoja de cálculo o zip.';
  } else if (f.size > maxBytes) {
    error = 'El archivo es demasiado grande (máximo 10 MB).';
  }
  if (error) {
    if (estado) { estado.hidden = false; estado.textContent = error; }
    input.value = '';
    return;
  }
  if (estado) { estado.hidden = false; estado.textContent = 'Subiendo ' + f.name + '…'; }
  var fd = new FormData();
  fd.append('archivo', f);
  /* Fase 37: si el selector está dentro de una carpeta, el archivo
     se sube dentro de esa carpeta. */
  if (msgAluAdjCarpeta_ > 0) fd.append('carpeta_id', String(msgAluAdjCarpeta_));
  fetch('api/archivos-alumno.php?accion=subir', { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function(resp) {
      return resp.json().catch(function() {
        throw new Error('El servidor no respondió en formato JSON (HTTP ' + resp.status + ').');
      }).then(function(res) {
        if (!resp.ok || res.ok === false) {
          var err = new Error((res && res.error) || ('Error del servidor (HTTP ' + resp.status + ').'));
          err.status = resp.status;
          throw err;
        }
        return res;
      });
    })
    .then(function(res) {
      input.value = '';
      msgAluDatos_.adjunto = { archivo_id: parseInt(res.id, 10), nombre: res.nombre };
      (msgAluDatos_.archivos || []).push({ id: res.id, nombre: res.nombre });
      msgAluPintarAdjunto_();
      var picker = document.getElementById('msg-alu-adjuntos-lista');
      if (picker) picker.hidden = true;
      if (estado) estado.textContent = 'Archivo subido a tu nube y adjunto al mensaje.';
    })
    .catch(function(err) {
      input.value = '';
      if (typeof aluCalSesionExpirada_ === 'function' && aluCalSesionExpirada_(err)) return;
      /* La subida fallida NO toca el adjunto anterior ni el texto:
         el redactar queda intacto y nada se envía roto. */
      if (estado) { estado.hidden = false; estado.textContent = 'No se pudo subir: ' + err.message; }
    });
}

function msgAluPintarAdjunto_() {
  var chip = document.getElementById('msg-alu-adjunto-chip');
  if (!chip) return;
  var a = msgAluDatos_.adjunto;
  if (!a) {
    chip.innerHTML = '';
    chip.hidden = true;
    return;
  }
  chip.hidden = false;
  chip.innerHTML = '<i class="bi bi-paperclip"></i> ' + escaparHtml(a.nombre)
    + ' <button type="button" class="msg-chip-quitar" onclick="msgAluQuitarAdjunto_()" aria-label="Quitar adjunto">&times;</button>';
}

function msgAluQuitarAdjunto_() {
  msgAluDatos_.adjunto = null;
  msgAluPintarAdjunto_();
}

function msgAluEnviar_() {
  var sel = document.getElementById('msg-alu-para');
  var texto = document.getElementById('msg-alu-texto');
  var boton = document.getElementById('msg-alu-enviar');
  if (!sel || !texto) return;
  var para = (sel.value || '').split(':');
  var textoLimpio = texto.value.trim();
  if (para.length !== 2 || !para[1]) {
    showToast('Elige a quién le escribes.', 'error');
    return;
  }
  if (!textoLimpio) {
    showToast('Escribe el mensaje antes de enviarlo.', 'error');
    return;
  }
  if (textoLimpio.length > MSG_MAX_TEXTO) {
    showToast('El mensaje es demasiado largo (máximo ' + MSG_MAX_TEXTO + ' caracteres).', 'error');
    return;
  }
  var cuerpo = {
    para_tipo: para[0], para_id: parseInt(para[1], 10),
    texto: textoLimpio, panel: 'alumno',
  };
  if (msgAluDatos_.adjunto) cuerpo.archivo_id = msgAluDatos_.adjunto.archivo_id;
  aluFetch_('enviar', {
    endpoint: 'api/mensajes.php',
    method: 'POST',
    body: cuerpo,
    boton: boton,
  }).then(function(res) {
    showToast('Mensaje enviado.', 'exito');
    /* La clasificación de Gemini corre después, sin bloquear: si
       falla, el mensaje queda sin clasificar (se muestra normal).
       Fase 36: si Gemini moderó el mensaje (urgente), el autor lo
       sabe en el momento: su mensaje desapareció y la advertencia
       ya está en su Entrada. */
    aluFetch_('clasificar', {
      endpoint: 'api/mensajes.php',
      method: 'POST',
      body: { id: res.id, panel: 'alumno' },
    }).then(function(resClas) {
      if (resClas && resClas.moderado) {
        showToast('Tu mensaje fue eliminado por incumplir las reglas de convivencia. Revisa tu Entrada.', 'error');
        msgAluMostrarPestana_('entrada');
      }
    }).catch(function() {});
    /* MostrarPestana_ ya recarga la lista de Enviados (enmienda 29c). */
    msgAluMostrarPestana_('enviados');
  }).catch(function(err) {
    showToast('No se pudo enviar: ' + err.message, 'error');
  });
}

/* Fase 36: al abrir «Nuevo mensaje» se pregunta si el alumno puede
   enviar. Si está bloqueado (por él, por su grupo o por toda la
   escuela), el redactar se deshabilita y se muestra el aviso; si no,
   se deja como estaba. La comprobación que manda es la del servidor
   en `enviar` (403): esto es solo el aviso visible. */
function msgAluEstadoBloqueo_() {
  var aviso = document.getElementById('msg-alu-bloqueo');
  var texto = document.getElementById('msg-alu-texto');
  var para = document.getElementById('msg-alu-para');
  var boton = document.getElementById('msg-alu-enviar');
  aluFetch_('estado_bloqueo', {
    endpoint: 'api/mensajes.php',
    params: { panel: 'alumno' },
  }).then(function(res) {
    var bloqueado = !!(res && res.bloqueado);
    var vac = res && res.vacaciones;
    msgAluDatos_.vacaciones = vac || null;
    if (aviso) {
      aviso.hidden = !(bloqueado || (vac && vac.activa));
      aviso.textContent = bloqueado
        ? 'El envío de mensajes está bloqueado por tu maestro. Puedes seguir recibiendo mensajes, pero no puedes enviar.'
        : (vac && vac.activa ? vac.mensaje + ' En vacaciones no puedes enviar mensajes a compañeros; sí puedes leer y escribir a tu maestro.' : '');
    }
    if (texto) texto.disabled = bloqueado;
    msgEmojiSincronizar_('msg-alu-texto', bloqueado);
    if (para) {
      para.disabled = bloqueado;
      /* En vacaciones se deshabilitan solo compañeros; maestro sigue. */
      Array.prototype.forEach.call(para.options, function(o) {
        if (o.value.indexOf('alumno:') === 0) o.disabled = !!(vac && vac.activa);
      });
      if (vac && vac.activa && para.value.indexOf('alumno:') === 0) para.value = '';
    }
    if (boton) boton.disabled = bloqueado;
  }).catch(function() { /* Sin estado si el servidor no responde. */ });
}

/* ---------------- Chat grupal (Fase 37) ---------------- */
/* Un chat por grupo (nivel + grado). «En línea» = solo quien tiene
   el chat abierto (decisión 4): al entrar se marca presencia y se
   refresca cada 30 s (ese refresco ES el latido, no hay ping aparte);
   al salir de la sección se avisa (chat_salir) y el alumno deja de
   verse en línea al momento. Últimos 100 mensajes con «Ver
   anteriores». Solo texto + emoticones (el teclado del dispositivo
   los pone; son texto, no adjuntos, y la moderación corre igual que
   en el 1 a 1). La moderación es la misma que en el 1 a 1: al enviar
   se pide chat_clasificar después, sin bloquear; si Gemini moderó
   el mensaje, el autor lo sabe en el momento. */
var msgChatDatos_ = { mensajes: [], antesDe: 0, tieneMas: false, grupo: null, enLinea: [], bloqueado: false, temporizador: null, abierto: false };
var MSG_CHAT_REFRESCO_MS = 30000;

/* Entrada a la sección «Chat grupal» (la llama aluIrSeccion_ en
   app-alumno.js). Marca presencia, carga los últimos 100 y arranca
   el refresco de 30 s (solo con la sección abierta). */
function msgChatAbrir_() {
  if (msgChatDatos_.abierto) { msgChatListar_(); return; }
  msgChatDatos_.abierto = true;
  var texto = document.getElementById('msg-chat-texto');
  if (texto) {
    texto.oninput = msgChatContarTexto_;
    texto.onkeydown = function(e) {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); msgChatEnviar_(); }
    };
    msgChatContarTexto_();
  }
  msgChatListar_();
  if (msgChatDatos_.temporizador) clearInterval(msgChatDatos_.temporizador);
  msgChatDatos_.temporizador = setInterval(msgChatListar_, MSG_CHAT_REFRESCO_MS);
}

/* Salida de la sección (la llama aluIrSeccion_ al cambiar de sección
   y msgAluReiniciar_ al salir del panel): se para el refresco y se
   avisa al servidor para dejar de verse en línea al momento. */
function msgChatSalir_() {
  if (msgChatDatos_.temporizador) {
    clearInterval(msgChatDatos_.temporizador);
    msgChatDatos_.temporizador = null;
  }
  msgEmojiCerrarTodos_('');
  if (!msgChatDatos_.abierto) return;
  msgChatDatos_.abierto = false;
  aluFetch_('chat_salir', {
    endpoint: 'api/mensajes.php',
    method: 'POST',
    body: { panel: 'alumno' },
  }).catch(function() {});
}

/* Pide el chat al servidor. Sin antesDe: los últimos 100 (y la
   presencia + quién está en línea + si estoy bloqueado). Con
   antesDe: 100 más viejos, que se añaden al principio. */
function msgChatListar_(antesDe) {
  var lista = document.getElementById('msg-chat-lista');
  var params = { panel: 'alumno' };
  if (antesDe) params.antes_de = antesDe;
  var alFinal = false;
  if (lista && !antesDe) {
    alFinal = lista.scrollHeight - lista.scrollTop - lista.clientHeight < 80;
  }
  var alturaAntes = lista ? lista.scrollHeight : 0;
  aluFetch_('chat_listar', {
    endpoint: 'api/mensajes.php',
    params: params,
  }).then(function(res) {
    if (antesDe) {
      msgChatDatos_.mensajes = (res.mensajes || []).concat(msgChatDatos_.mensajes);
    } else {
      msgChatDatos_.mensajes = res.mensajes || [];
      msgChatDatos_.grupo = res.grupo || null;
      msgChatDatos_.enLinea = res.en_linea || [];
      msgChatDatos_.bloqueado = !!res.bloqueado;
      msgChatDatos_.bloqueoDetalle = res.bloqueo_detalle || null;
      msgChatDatos_.vacaciones = res.vacaciones || null;
    }
    msgChatDatos_.antesDe = res.antes_de || 0;
    msgChatDatos_.tieneMas = !!res.tiene_mas;
    msgChatRender_();
    if (lista) {
      if (antesDe) {
        lista.scrollTop = lista.scrollHeight - alturaAntes;
      } else if (alFinal || msgChatDatos_.mensajes.length <= 100) {
        lista.scrollTop = lista.scrollHeight;
      }
    }
  }).catch(function(err) {
    if (lista && !msgChatDatos_.mensajes.length) {
      lista.innerHTML = '<p class="desc">No se pudo cargar el chat: ' + escaparHtml(err.message) + '</p>';
    }
  });
}

/* Dibuja el chat: quién está en línea, los mensajes (las burbujas
   son las mismas que en el 1 a 1, así los emoticones se ven igual),
   el botón «Ver anteriores» y el aviso si el envío está bloqueado. */
function msgChatRender_() {
  var lista = document.getElementById('msg-chat-lista');
  var linea = document.getElementById('msg-chat-linea');
  var grupo = document.getElementById('msg-chat-grupo');
  var anteriores = document.getElementById('msg-chat-anteriores');
  var bloqueo = document.getElementById('msg-chat-bloqueo');
  var texto = document.getElementById('msg-chat-texto');
  var enviar = document.getElementById('msg-chat-enviar');
  if (grupo && msgChatDatos_.grupo) {
    grupo.textContent = 'Chat grupal · ' + msgChatDatos_.grupo.nivel + ' ' + msgChatDatos_.grupo.grado;
  }
  if (linea) {
    var otros = [];
    var yo = false;
    (msgChatDatos_.enLinea || []).forEach(function(p) {
      if (p.es_yo) yo = true;
      else otros.push(p.nombre);
    });
    var txt = '';
    if (otros.length) {
      txt = 'En línea: ' + otros.join(', ');
      if (yo) txt += ' y tú';
    } else if (yo) {
      txt = 'Solo estás tú en línea.';
    } else {
      txt = 'Nadie está en línea ahora.';
    }
    linea.innerHTML = '<span class="msg-chat-punto"></span> ' + escaparHtml(txt);
  }
  if (anteriores) anteriores.hidden = !msgChatDatos_.tieneMas;
  if (lista) {
    lista.innerHTML = msgHiloHtml_(msgChatDatos_.mensajes, 0, false);
  }
  var vacActiva = !!(msgChatDatos_.vacaciones && msgChatDatos_.vacaciones.activa);
  if (bloqueo) {
    bloqueo.hidden = !(msgChatDatos_.bloqueado || vacActiva);
    bloqueo.textContent = msgChatDatos_.bloqueado
      ? 'El envío de mensajes está bloqueado por tu maestro. Puedes seguir leyendo el chat.'
      : (vacActiva ? msgChatDatos_.vacaciones.mensaje + ' Puedes seguir leyendo el chat y escribir a tu maestro en Mensajes.' : '');
  }
  if (texto) texto.disabled = msgChatDatos_.bloqueado || vacActiva;
  msgEmojiSincronizar_('msg-chat-texto', msgChatDatos_.bloqueado || vacActiva);
  if (enviar) enviar.disabled = msgChatDatos_.bloqueado || vacActiva;
}

/* «Ver anteriores»: carga 100 mensajes más viejos. */
function msgChatVerAnteriores_() {
  if (!msgChatDatos_.antesDe) return;
  msgChatListar_(msgChatDatos_.antesDe);
}

function msgChatContarTexto_() {
  var texto = document.getElementById('msg-chat-texto');
  var cont = document.getElementById('msg-chat-contador');
  if (texto && cont) cont.textContent = (texto.value.length) + ' / ' + MSG_MAX_TEXTO;
}

/* Enviar al chat: guarda y clasifica después (mismo patrón que el
   1 a 1, Fase 36). Si Gemini moderó el mensaje (urgente), el autor
   lo sabe en el momento: su mensaje desaparece y la advertencia ya
   está en su Entrada. */
function msgChatEnviar_() {
  var texto = document.getElementById('msg-chat-texto');
  var boton = document.getElementById('msg-chat-enviar');
  if (!texto) return;
  var textoLimpio = texto.value.trim();
  if (!textoLimpio) {
    showToast('Escribe el mensaje antes de enviarlo.', 'error');
    return;
  }
  if (textoLimpio.length > MSG_MAX_TEXTO) {
    showToast('El mensaje es demasiado largo (máximo ' + MSG_MAX_TEXTO + ' caracteres).', 'error');
    return;
  }
  aluFetch_('chat_enviar', {
    endpoint: 'api/mensajes.php',
    method: 'POST',
    body: { texto: textoLimpio, panel: 'alumno' },
    boton: boton,
  }).then(function(res) {
    texto.value = '';
    msgChatContarTexto_();
    if (res.mensaje) {
      msgChatDatos_.mensajes.push(res.mensaje);
      msgChatRender_();
      var lista = document.getElementById('msg-chat-lista');
      if (lista) lista.scrollTop = lista.scrollHeight;
    }
    aluFetch_('chat_clasificar', {
      endpoint: 'api/mensajes.php',
      method: 'POST',
      body: { id: res.id, panel: 'alumno' },
    }).then(function(resClas) {
      if (resClas && resClas.moderado) {
        showToast('Tu mensaje fue eliminado por incumplir las reglas de convivencia. Revisa tu Entrada.', 'error');
        msgChatListar_();
      }
    }).catch(function() {});
  }).catch(function(err) {
    showToast('No se pudo enviar: ' + err.message, 'error');
    if (err && err.status === 403) msgChatListar_();
  });
}

/* ---------------- Campana del maestro ---------------- */
/* Contador de no leídos + lista de avisos en la barra azul de estado.
   La llama mostrarApp_ en app-auth.js al entrar el maestro. Los avisos
   urgentes de Gemini salen destacados al inicio de la lista. Fase 36:
   además las «alerta» (autolesión, primeras) y los «moderado»
   (auto-eliminados por Gemini), con el mismo tope de 25 y el mismo
   conteo exacto del distintivo. */
function msgMaeActualizarCampana_() {
  var contador = document.getElementById('sesion-campana-contador');
  var lista = document.getElementById('sesion-campana-lista');
  if (!contador && !lista) return;
  apiFetch('mensajes', { params: { accion: 'notificaciones', panel: 'maestro' } })
    .then(function(res) {
      /* Fase 34: el contador suma también los «revisar» de los
         últimos 7 días, pero el servidor ya los incluye en no_leidos
         (junto con los urgentes): aquí no se suman otra vez, o el
         contador contaría doble. */
      var n = res.no_leidos || 0;
      if (contador) {
        contador.textContent = n > 99 ? '99+' : String(n);
        contador.hidden = n <= 0;
      }
      if (lista) msgMaeRenderCampana_(res);
    }).catch(function() { /* Sin campana si el servidor no responde. */ });
}

function msgMaeRenderCampana_(res) {
  var lista = document.getElementById('sesion-campana-lista');
  if (!lista) return;
  var avisos = (res && res.avisos) || [];
  if (!avisos.length) {
    lista.innerHTML = '<p class="msg-campana-vacio">No tienes avisos por ahora.</p>';
    return;
  }
  var html = '';
  avisos.forEach(function(a) {
    /* Fase 39: el aviso de tarea (entrega nueva o comentario del
       alumno) abre la entrega en la vista «Tareas». */
    var esTarea = a.tipo === 'tarea_entrega';
    var esLogin = a.tipo === 'login_alumno';
    html += '<button type="button" class="msg-aviso' + (a.leido ? '' : ' msg-aviso-noleido') + '"'
      + ' onclick="msgMaeAbrirAviso_(' + a.id + ',' + (a.tipo === 'urgente' || a.tipo === 'revisar' || a.tipo === 'alerta' || a.tipo === 'moderado' ? 'true' : 'false') + ',' + (a.tipo_mensaje === 'grupal' ? '\'grupal\'' : 'null') + ',' + (esTarea ? a.entrega_id : 'null') + ',' + (esLogin ? a.id : 'null') + ')">'
      + '<span class="msg-fila-avatar">' + msgAvatarHtml_(a.de_nombre, a.de_foto) + '</span>'
      + '<span class="msg-fila-texto"><span class="msg-fila-nombre">' + escaparHtml(a.de_nombre)
      + (a.tipo === 'urgente' ? ' <span class="msg-marca msg-marca-urgente">Urgente</span>' : '')
      + (a.tipo === 'revisar' ? ' <span class="msg-marca msg-marca-revisar">Revisar</span>' : '')
      + (a.tipo === 'alerta' ? ' <span class="msg-marca msg-marca-alerta">Alerta</span>' : '')
      + (a.tipo === 'moderado' ? ' <span class="msg-marca msg-marca-moderado">Moderado</span>' : '')
      + (esTarea ? ' <span class="msg-marca">Tarea</span>' : '')
      + (a.tipo_mensaje === 'grupal' ? ' <span class="msg-marca">Chat grupal</span>' : '') + '</span>'
      + '<span class="msg-fila-previa">' + escaparHtml(msgVistaPrevia_(a.texto_corto, 70)) + '</span></span>'
      + '<span class="msg-fila-fecha">' + escaparHtml(msgFecha_(a.creado_en)) + '</span>'
      + '</button>';
  });
  /* Fase 35b: el pie SIEMPRE dice el total exacto del distintivo
     (res.no_leidos: propios sin leer + urgentes + revisar, con el
     mismo WHERE que la lista). Fase 36: se suman también alerta y
     moderado. La 35 solo lo mostraba cuando la lista estaba recortada
     y contaba los que no cabían, así que con 7 «revisar» en lista y
     13 en Supervisión el pie no aparecía y el distintivo (7) no
     coincidía con nada. El pie abre Supervisión. */
  html += '<button type="button" class="msg-campana-pie" onclick="msgMaeCampanaVerSupervision_()">'
    + 'Ver los ' + (res.no_leidos || 0) + ' avisos en Supervisión</button>';
  lista.innerHTML = html;
}

/* Cierra la campana y abre Supervisión (pie del desplegable, Fase 35). */
function msgMaeCampanaVerSupervision_() {
  var lista = document.getElementById('sesion-campana-lista');
  if (lista) lista.hidden = true;
  mostrarVista('mensajes');
  msgMaeCambiarPestana_('supervision');
}

function msgMaeCampanaToggle_() {
  var lista = document.getElementById('sesion-campana-lista');
  if (!lista) return;
  lista.hidden = !lista.hidden;
  if (!lista.hidden) msgMaeActualizarCampana_();
}

/* Tocar un aviso: si es urgente, revisar, alerta o moderado abre
   Supervisión con ese mensaje (Fase 34: los revisar también van a
   Supervisión; Fase 36: las alertas y los moderados también); si es
   un mensaje para el maestro, lo abre y lo marca leído. Fase 37: un
   aviso del chat grupal (alerta o moderado) abre el hilo del grupo
   en Supervisión. Fase 39: un aviso de tarea abre la entrega en la
   vista «Tareas». */
function msgMaeAbrirAviso_(id, esUrgente, tipoMensaje, entregaId, loginAvisoId) {
  var lista = document.getElementById('sesion-campana-lista');
  if (lista) lista.hidden = true;
  if (entregaId) {
    if (typeof tarMaeAbrirAviso_ === 'function') tarMaeAbrirAviso_(entregaId);
    return;
  }
  if (loginAvisoId) {
    apiFetch('mensajes', { method: 'POST', params: { accion: 'marcar_login_aviso' }, body: { id: loginAvisoId, panel: 'maestro' } }).catch(function() {});
    mostrarVista('administrar-alumnos');
    return;
  }
  mostrarVista('mensajes');
  if (esUrgente) {
    msgMaeCambiarPestana_('supervision');
    if (tipoMensaje === 'grupal') msgMaeLeerGrupo_(id);
    else msgMaeLeer_(id);
    return;
  }
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'marcar_leida' },
    body: { id: id, panel: 'maestro' },
  }).catch(function() {});
  msgMaeCambiarPestana_('recibidos');
  msgMaeLeer_(id);
}

/* ---------------- Mensajes del maestro ---------------- */
/* conteo: cuántos recibirían el masivo (null si aún no se contó);
   resumen: filas de «Por alumno»; abierto/hiloOtro: el mensaje y la
   otra persona del hilo abierto (Fase 34); control: datos de la
   pestaña «Control» (Fase 36). */
var msgMaeDatos_ = { pestana: 'recibidos', lista: [], niveles: [], grados: [], conteo: null, resumen: null, abierto: null, hiloOtro: null, control: null, grupoAbierto: null };
/* Fase 41: estado de la pestaña «Chats grupales» (lista de grupos,
   grupo abierto en vivo, último id visto para el sondeo incremental
   y el temporizador de 5 s). */
var msgMaeChats_ = { grupos: [], grupo: null, mensajes: [], antesDe: 0, tieneMas: false, ultimoId: 0, enLinea: [], pausado: false, pausaDetalle: null, nuevosSinVer: 0, temporizador: null, sondeando: false };
var MSG_MAE_CHAT_SONDEO_MS = 5000;

/* Entrada a la vista «Mensajes» (la llama mostrarVista en app-core.js). */
function cargarMensajes() {
  msgMaeCambiarPestana_(msgMaeDatos_.pestana || 'recibidos');
  msgMaeActualizarCampana_();
}

function msgMaeCambiarPestana_(p) {
  msgMaeDatos_.pestana = p;
  var tabs = ['recibidos', 'enviados', 'supervision', 'chats', 'por_alumno', 'nuevo', 'control'];
  tabs.forEach(function(t) {
    var b = document.getElementById('msg-mae-tab-' + t);
    if (b) { b.classList.toggle('msg-tab-activo', t === p); b.setAttribute('aria-selected', t === p ? 'true' : 'false'); }
  });
  var filtros = document.getElementById('msg-mae-filtros');
  var redactar = document.getElementById('msg-mae-redactar');
  var lectura = document.getElementById('msg-mae-lectura');
  var resumen = document.getElementById('msg-mae-resumen');
  var control = document.getElementById('msg-mae-control');
  var chats = document.getElementById('msg-mae-chats');
  var lista = document.getElementById('msg-mae-lista');
  if (filtros) filtros.hidden = p !== 'supervision';
  if (redactar) redactar.hidden = p !== 'nuevo';
  if (lectura) lectura.hidden = true;
  if (resumen) resumen.hidden = p !== 'por_alumno';
  if (control) control.hidden = p !== 'control';
  if (chats) chats.hidden = p !== 'chats';
  if (lista) lista.hidden = p === 'por_alumno' || p === 'control' || p === 'chats' || p === 'nuevo';
  /* Fase 41: el sondeo de chats en vivo solo corre en su pestaña. */
  if (p !== 'chats') msgMaeChatsPararSondeo_();
  /* Fase 34: al cambiar de pestaña se olvida el hilo abierto. */
  msgMaeDatos_.abierto = null;
  msgMaeDatos_.hiloOtro = null;
  if (p === 'recibidos') msgMaeCargarLista_('entrada');
  else if (p === 'enviados') msgMaeCargarLista_('enviados');
  else if (p === 'supervision') {
    msgMaeCargarFiltrosSupervision_();
    msgMaeCargarSupervision_();
  }
  else if (p === 'por_alumno') msgMaeCargarResumen_();
  else if (p === 'nuevo') msgMaeAbrirRedactar_();
  else if (p === 'control') msgMaeCargarControl_();
  else if (p === 'chats') msgMaeChatsAbrir_();
}

function msgMaeCargarLista_(carpeta) {
  var lista = document.getElementById('msg-mae-lista');
  if (lista) lista.innerHTML = '<p class="desc">Cargando mensajes…</p>';
  apiFetch('mensajes', { params: { accion: 'listar', carpeta: carpeta, panel: 'maestro' } })
    .then(function(res) {
      msgMaeDatos_.lista = res.mensajes || [];
      msgMaeRenderLista_();
    }).catch(function(err) {
      if (lista) lista.innerHTML = '<p class="desc">No se pudieron cargar los mensajes: ' + escaparHtml(err.message) + '</p>';
    });
}

function msgMaeRenderLista_() {
  var lista = document.getElementById('msg-mae-lista');
  if (!lista) return;
  var mensajes = msgMaeDatos_.lista;
  if (!mensajes.length) {
    /* Fase 35: la bandeja vacía explica qué hacer y lleva a «Nuevo
       mensaje». */
    if (msgMaeDatos_.pestana === 'supervision') {
      /* Fase 35b: el sin-resultados también guía: si no hay nada que
         revisar, el maestro puede escribir desde «Nuevo mensaje». */
      lista.innerHTML = '<div class="msg-vacio"><p class="desc">Ningún mensaje coincide con los filtros. Prueba a quitar un filtro o escribe un mensaje nuevo.</p>'
        + '<button type="button" class="btn-alumno" onclick="msgMaeCambiarPestana_(\'nuevo\')">Escribir un mensaje</button></div>';
    } else {
      lista.innerHTML = '<div class="msg-vacio"><p class="desc">No hay mensajes en esta carpeta. Escribe el primero con «Nuevo mensaje».</p>'
        + '<button type="button" class="btn-alumno" onclick="msgMaeCambiarPestana_(\'nuevo\')">Escribir un mensaje</button></div>';
    }
    return;
  }
  var html = '';
  mensajes.forEach(function(m) {
    var extra = '';
    if (msgMaeDatos_.pestana === 'supervision') extra = '→ ' + m.para_nombre;
    else if (msgMaeDatos_.pestana === 'enviados') {
      /* Fase 34: un envío masivo es una sola fila: cuántos lo recibieron. */
      extra = (m.lote_total > 1)
        ? 'Para: ' + m.lote_total + ' alumnos (envío masivo)'
        : 'Para: ' + m.para_nombre;
    }
    /* Fase 34: en Supervisión cada fila trae su botón «Eliminar». */
    html += msgFilaHtml_(m, true, extra, msgMaeDatos_.pestana === 'supervision');
  });
  lista.innerHTML = html;
}

/* Lee un mensaje: abre el HILO completo (Fase 34), en orden
   cronológico, y marca leídos los mensajes del hilo que iban para el
   maestro. Si el hilo es entre dos alumnos, no marca nada para ellos. */
function msgMaeLeer_(id) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'conversacion' },
    body: { id: id, panel: 'maestro' },
  }).then(function(res) {
    msgMaeRenderLectura_(res, id);
    msgMaeActualizarCampana_();
  }).catch(function(err) {
    showToast('No se pudo abrir el mensaje: ' + err.message, 'error');
  });
}

/* Abre el hilo con un alumno (desde «Por alumno», al pulsar su
   nombre): el hilo entre el maestro y ese alumno. */
function msgMaeAbrirConversacion_(tipo, id) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'conversacion' },
    body: { con: tipo + ':' + id, panel: 'maestro' },
  }).then(function(res) {
    var mensajes = res.mensajes || [];
    msgMaeRenderLectura_(res, mensajes.length ? mensajes[mensajes.length - 1].id : 0);
    msgMaeActualizarCampana_();
  }).catch(function(err) {
    showToast('No se pudo abrir la conversación: ' + err.message, 'error');
  });
}

/* Lectura con el hilo completo (Fase 34): la cabecera dice con quién
   es la conversación (o entre quiénes, si el maestro mira el hilo de
   dos alumnos), debajo va todo el intercambio y al final las acciones
   del mensaje abierto: Responder, Eliminar y, si es de un alumno,
   clasificarlo a mano (Normal / Revisar / Urgente). */
function msgMaeRenderLectura_(res, abiertoId) {
  var lista = document.getElementById('msg-mae-lista');
  var lectura = document.getElementById('msg-mae-lectura');
  var cont = document.getElementById('msg-mae-lectura-contenido');
  if (!lectura || !cont) return;
  if (lista) lista.hidden = true;
  lectura.hidden = false;
  var mensajes = res.mensajes || [];
  var abierto = null;
  mensajes.forEach(function(m) { if (m.id === abiertoId) abierto = m; });
  if (!abierto && mensajes.length) abierto = mensajes[mensajes.length - 1];
  msgMaeDatos_.abierto = abierto || null;
  msgMaeDatos_.hiloOtro = res.otro || null;
  var cabecera = '<p class="desc msg-hilo-titulo">';
  if (res.otro) cabecera += 'Conversación con ' + escaparHtml(res.otro.nombre);
  else if (res.participantes) cabecera += 'Conversación entre ' + escaparHtml(res.participantes.a.nombre) + ' y ' + escaparHtml(res.participantes.b.nombre);
  else cabecera += 'Conversación';
  cabecera += '</p>';
  /* Fase 34: si el mensaje abierto es de un envío masivo, se ven
     quiénes lo recibieron (guión §4, paso 3). */
  var loteHtml = '';
  if (res.lote) {
    loteHtml = '<p class="desc">Envío masivo · Lote ' + escaparHtml(res.lote.lote)
      + ' · Lo recibieron ' + res.lote.total + ' alumnos: ' + escaparHtml((res.lote.destinatarios || []).join(', ')) + '</p>';
  }
  /* Clasificar es solo para mensajes de alumno (los del maestro nunca
     se clasifican) y solo si aún no está eliminado. */
  var clasificar = '';
  if (abierto && abierto.de_tipo === 'alumno' && !abierto.eliminado) {
    clasificar = '<span class="msg-hilo-clasificar">Clasificar: '
      + '<button type="button" class="btn-alumno-sec" onclick="msgMaeClasificar_(' + abierto.id + ',\'normal\')">Normal</button> '
      + '<button type="button" class="btn-alumno-sec" onclick="msgMaeClasificar_(' + abierto.id + ',\'revisar\')">Revisar</button> '
      + '<button type="button" class="btn-alumno-sec" onclick="msgMaeClasificar_(' + abierto.id + ',\'urgente\')">Urgente</button></span>';
  }
  cont.innerHTML = cabecera + loteHtml + msgHiloHtml_(mensajes, abiertoId, true)
    + '<div class="msg-lectura-acciones">'
    + (abierto ? '<button type="button" class="btn-alumno" onclick="msgMaeResponder_(' + abierto.id + ')">Responder</button> ' : '')
    + (abierto && !abierto.eliminado ? '<button type="button" class="btn-eliminar-usuario" onclick="msgMaeEliminar_(' + abierto.id + ')">Eliminar</button> ' : '')
    + clasificar
    + '<button type="button" class="btn-alumno-sec" onclick="msgMaeVolverLista_()">Volver</button></div>';
  mensajes.forEach(function(m) {
    msgMaeDatos_.lista.forEach(function(x) { if (x.id === m.id) x.leido = true; });
  });
}

function msgMaeVolverLista_() {
  var lectura = document.getElementById('msg-mae-lectura');
  var lista = document.getElementById('msg-mae-lista');
  if (lectura) lectura.hidden = true;
  if (lista) lista.hidden = false;
  msgMaeDatos_.abierto = null;
  msgMaeDatos_.hiloOtro = null;
  /* Fase 35: se vuelve a pedir la lista de la pestaña activa (la
     misma rama que el borrado desde la fila), no solo a re-dibujar la
     caché. Antes, al borrar desde una burbuja del hilo y pulsar
     «Volver», la fila seguía mostrando el botón Eliminar hasta
     recargar con F5, porque el borrado no estaba en la caché. */
  if (msgMaeDatos_.pestana === 'supervision') msgMaeCargarSupervision_();
  else if (msgMaeDatos_.pestana === 'por_alumno') {
    if (lista) lista.hidden = true;
    msgMaeCargarResumen_();
  }
  else msgMaeCargarLista_(msgMaeDatos_.pestana === 'enviados' ? 'enviados' : 'entrada');
}

/* Responder abre el redactar del maestro con el alumno ya puesto.
   En el hilo se responde a la otra persona (el alumno); si el hilo es
   entre dos alumnos, al remitente del mensaje abierto (solo si es un
   alumno; si te escribió otro maestro, se abre vacío). */
function msgMaeResponder_(id) {
  var otro = msgMaeDatos_.hiloOtro;
  msgMaeCambiarPestana_('nuevo');
  if (otro && otro.tipo === 'alumno') {
    msgMaePonerDestinatarioHilo_(otro);
    return;
  }
  var m = null;
  msgMaeDatos_.lista.forEach(function(x) { if (x.id === id) m = x; });
  if (!m && msgMaeDatos_.abierto && msgMaeDatos_.abierto.id === id) m = msgMaeDatos_.abierto;
  if (m && m.de_tipo === 'alumno') msgMaePonerDestinatario_(m.de_id);
}

/* Pone el destinatario desde el hilo (la otra persona con su grupo
   «Nivel Grado»): encadena nivel → grado → alumno como
   msgMaePonerDestinatario_, pero sin buscar el mensaje en la lista. */
function msgMaePonerDestinatarioHilo_(otro) {
  var partes = String(otro.grupo || '').split(' ');
  var nivel = partes[0] || '';
  var grado = partes.slice(1).join(' ');
  if (!nivel || !grado) return;
  if (!msgMaeDatos_.niveles.length) {
    apiFetch('cuentas-alumno', { params: { accion: 'roster' } })
      .then(function(res) {
        msgMaeDatos_.niveles = (res.filtros && res.filtros.niveles) || [];
        llenarSelect_('msg-mae-nivel', msgMaeDatos_.niveles, 'Elige el nivel…');
        msgMaePonerDestinatarioPaso2_(nivel, grado, otro.id, otro.nombre);
      }).catch(function() {});
    return;
  }
  llenarSelect_('msg-mae-nivel', msgMaeDatos_.niveles, 'Elige el nivel…');
  msgMaePonerDestinatarioPaso2_(nivel, grado, otro.id, otro.nombre);
}

/* Eliminar es borrado suave y solo lo hace el maestro: el mensaje se
   esconde para los alumnos pero queda en Supervisión marcado. */
function msgMaeEliminar_(id) {
  /* Fase 35b: la confirmación muestra de qué mensaje se trata, para
     no borrar el de al lado por error: el texto se busca en la lista
     de la pestaña o en el mensaje abierto. */
  var previo = '';
  var _m = null;
  msgMaeDatos_.lista.forEach(function(x) { if (x.id === id) _m = x; });
  if (!_m && msgMaeDatos_.abierto && msgMaeDatos_.abierto.id === id) _m = msgMaeDatos_.abierto;
  if (_m && _m.texto) previo = ' «' + msgVistaPrevia_(_m.texto, 80) + '»';
  function ejecutar() {
    apiFetch('mensajes', {
      method: 'POST',
      params: { accion: 'eliminar' },
      body: { id: id, panel: 'maestro' },
    }).then(function() {
      showToast('Mensaje eliminado. Queda guardado en Supervisión.', 'exito');
      /* Fase 34: si se borró desde el hilo, se vuelve a abrir el hilo
         para ver el mensaje marcado como eliminado; si no, se vuelve
         a la lista como antes. */
      if (msgMaeDatos_.abierto) {
        msgMaeLeer_(msgMaeDatos_.abierto.id);
        return;
      }
      msgMaeVolverLista_();
      /* Fase 35 (§4a): Volver ya vuelve a pedir la lista de la
         pestaña activa (antes solo re-dibujaba la caché y el
         «Eliminado» no se veía hasta F5). La recarga explícita de la
         Fase 29b que iba aquí pedía la lista por segunda vez, así
         que se quita: Volver recarga Supervisión cuando toca y la
         carpeta activa en los demás casos. */
    }).catch(function(err) {
      showToast('No se pudo eliminar: ' + err.message, 'error');
    });
  }
  showToast('¿Eliminar este mensaje?' + previo + ' Se esconderá para los alumnos, pero quedará guardado en Supervisión.', 'info', [
    { texto: 'Sí, eliminar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
  ]);
}

/* Restaurar es lo contrario del borrado suave y solo lo hace el
   maestro: el mensaje vuelve a verse para los alumnos y el borrado
   queda en la auditoría. Fase 35b: restaura los 7 mensajes marcados
   «Eliminado por master» a las 08:48 sin clic (3 de prueba y 4
   reales); la restauración real se hace en vivo tras la subida. */
function msgMaeRestaurar_(id) {
  function ejecutar() {
    apiFetch('mensajes', {
      method: 'POST',
      params: { accion: 'restaurar' },
      body: { id: id, panel: 'maestro' },
    }).then(function() {
      showToast('Mensaje restaurado. Ya se ve para los alumnos.', 'exito');
      msgMaeVolverLista_();
    }).catch(function(err) {
      showToast('No se pudo restaurar: ' + err.message, 'error');
    });
  }
  showToast('¿Restaurar este mensaje? Volverá a verse para los alumnos.', 'info', [
    { texto: 'Sí, restaurar', clase: 'btn-primary', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
  ]);
}

/* ---------------- Chat grupal del maestro (Fase 37) ---------------- */
/* El maestro escribe en el chat de un grupo Y lo modera (escribe y
   puede eliminar dentro del chat, decisión 2). El hilo del grupo se
   abre desde una fila de Supervisión o desde un aviso de la campana
   (alerta o moderado del chat): los últimos 100 mensajes del grupo,
   incluidos los eliminados, con sus marcas, y abajo la caja para
   escribir en el chat. La pausa del chat es el bloqueo por grupo de
   la pestaña «Control» (Fase 36): un grupo bloqueado no puede
   escribir, pero el maestro sí (el bloqueo es solo para alumnos). */

/* Lee el hilo del grupo de un mensaje del chat. */
function msgMaeLeerGrupo_(id) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'chat_conversacion' },
    body: { id: id, panel: 'maestro' },
  }).then(function(res) {
    msgMaeRenderLecturaGrupo_(res, id);
    msgMaeActualizarCampana_();
  }).catch(function(err) {
    showToast('No se pudo abrir el chat: ' + err.message, 'error');
  });
}

/* Lectura del hilo del grupo: la cabecera dice de qué grupo es, debajo
   va todo el intercambio (con las marcas de Gemini y los eliminados)
   y al final la caja para escribir en el chat y las acciones del
   mensaje abierto (Eliminar/Restaurar y clasificarlo a mano). */
function msgMaeRenderLecturaGrupo_(res, abiertoId) {
  var lista = document.getElementById('msg-mae-lista');
  var lectura = document.getElementById('msg-mae-lectura');
  var cont = document.getElementById('msg-mae-lectura-contenido');
  if (!lectura || !cont) return;
  if (lista) lista.hidden = true;
  lectura.hidden = false;
  var mensajes = res.mensajes || [];
  var grupo = res.grupo || null;
  msgMaeDatos_.grupoAbierto = grupo;
  var abierto = null;
  mensajes.forEach(function(m) { if (m.id === abiertoId) abierto = m; });
  if (!abierto && mensajes.length) abierto = mensajes[mensajes.length - 1];
  msgMaeDatos_.abierto = abierto || null;
  msgMaeDatos_.hiloOtro = null;
  var cabecera = '<p class="desc msg-hilo-titulo">';
  if (grupo) cabecera += 'Chat grupal · ' + escaparHtml(grupo.nivel + ' ' + grupo.grado);
  else cabecera += 'Chat grupal';
  cabecera += '</p>';
  var clasificar = '';
  if (abierto && abierto.de_tipo === 'alumno' && !abierto.eliminado) {
    clasificar = '<span class="msg-hilo-clasificar">Clasificar: '
      + '<button type="button" class="btn-alumno-sec" onclick="msgMaeClasificarGrupo_(' + abierto.id + ',\'normal\')">Normal</button> '
      + '<button type="button" class="btn-alumno-sec" onclick="msgMaeClasificarGrupo_(' + abierto.id + ',\'revisar\')">Revisar</button> '
      + '<button type="button" class="btn-alumno-sec" onclick="msgMaeClasificarGrupo_(' + abierto.id + ',\'urgente\')">Urgente</button></span>';
  }
  var acciones = '<div class="msg-lectura-acciones">'
    + (abierto && !abierto.eliminado ? '<button type="button" class="btn-eliminar-usuario" onclick="msgMaeEliminarGrupo_(' + abierto.id + ')">Eliminar</button> ' : '')
    + (abierto && abierto.eliminado ? '<button type="button" class="btn-alumno" onclick="msgMaeRestaurarGrupo_(' + abierto.id + ')">Restaurar</button> ' : '')
    + clasificar
    + '<button type="button" class="btn-alumno-sec" onclick="msgMaeVolverLista_()">Volver</button></div>';
  var respuesta = '<div class="msg-grupo-respuesta">'
    + '<label for="msg-mae-grupo-texto">Escribir en el chat del grupo</label>'
    + '<textarea id="msg-mae-grupo-texto" rows="2" maxlength="2000" placeholder="Escribe un mensaje para el grupo…"></textarea>'
    + '<div class="msg-contador"><span id="msg-mae-grupo-contador">0 / 2000</span></div>'
    + '<button type="button" class="btn-alumno" id="msg-mae-grupo-enviar" onclick="msgMaeEnviarGrupo_()">Enviar al grupo</button></div>';
  cont.innerHTML = cabecera + msgHiloHtml_(mensajes, abiertoId, true, grupo) + acciones + respuesta;
  var texto = document.getElementById('msg-mae-grupo-texto');
  if (texto) {
    texto.oninput = msgMaeContarTextoGrupo_;
    texto.onkeydown = function(e) {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); msgMaeEnviarGrupo_(); }
    };
    msgMaeContarTextoGrupo_();
  }
}

function msgMaeContarTextoGrupo_() {
  var texto = document.getElementById('msg-mae-grupo-texto');
  var cont = document.getElementById('msg-mae-grupo-contador');
  if (texto && cont) cont.textContent = (texto.value.length) + ' / ' + MSG_MAX_TEXTO;
}

/* Escribir en el chat del grupo (desde el hilo de Supervisión). Los
   mensajes del maestro no se clasifican ni se moderan. */
function msgMaeEnviarGrupo_() {
  var texto = document.getElementById('msg-mae-grupo-texto');
  var boton = document.getElementById('msg-mae-grupo-enviar');
  var grupo = msgMaeDatos_.grupoAbierto;
  if (!texto || !grupo) return;
  var textoLimpio = texto.value.trim();
  if (!textoLimpio) {
    showToast('Escribe el mensaje antes de enviarlo.', 'error');
    return;
  }
  if (textoLimpio.length > MSG_MAX_TEXTO) {
    showToast('El mensaje es demasiado largo (máximo ' + MSG_MAX_TEXTO + ' caracteres).', 'error');
    return;
  }
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'chat_enviar' },
    body: { texto: textoLimpio, nivel: grupo.nivel, grado: grupo.grado, panel: 'maestro' },
    boton: boton,
  }).then(function(res) {
    showToast('Mensaje enviado al grupo.', 'exito');
    msgMaeLeerGrupo_(res.id);
  }).catch(function(err) {
    showToast('No se pudo enviar: ' + err.message, 'error');
  });
}

/* Eliminar un mensaje del chat (borrado suave, solo el maestro): se
   esconde para los alumnos pero queda en Supervisión marcado. */
function msgMaeEliminarGrupo_(id) {
  var previo = '';
  var _m = null;
  msgMaeDatos_.lista.forEach(function(x) { if (x.id === id && x.tipo === 'grupal') _m = x; });
  if (!_m && msgMaeDatos_.abierto && msgMaeDatos_.abierto.id === id) _m = msgMaeDatos_.abierto;
  if (_m && _m.texto) previo = ' «' + msgVistaPrevia_(_m.texto, 80) + '»';
  function ejecutar() {
    apiFetch('mensajes', {
      method: 'POST',
      params: { accion: 'chat_eliminar' },
      body: { id: id, panel: 'maestro' },
    }).then(function() {
      showToast('Mensaje del chat eliminado. Queda guardado en Supervisión.', 'exito');
      /* Fase 41: en la pestaña «Chats grupales» se refresca la
         conversación en vivo en vez de abrir el hilo de Supervisión. */
      if (msgMaeDatos_.pestana === 'chats') { msgMaeChatRefrescar_(); return; }
      if (msgMaeDatos_.abierto) {
        msgMaeLeerGrupo_(msgMaeDatos_.abierto.id);
        return;
      }
      msgMaeVolverLista_();
    }).catch(function(err) {
      showToast('No se pudo eliminar: ' + err.message, 'error');
    });
  }
  showToast('¿Eliminar este mensaje del chat?' + previo + ' Se esconderá para los alumnos, pero quedará guardado en Supervisión.', 'info', [
    { texto: 'Sí, eliminar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
  ]);
}

/* Restaurar un mensaje del chat (lo contrario del borrado suave). */
function msgMaeRestaurarGrupo_(id) {
  function ejecutar() {
    apiFetch('mensajes', {
      method: 'POST',
      params: { accion: 'chat_restaurar' },
      body: { id: id, panel: 'maestro' },
    }).then(function() {
      showToast('Mensaje del chat restaurado. Ya se ve para los alumnos.', 'exito');
      if (msgMaeDatos_.pestana === 'chats') { msgMaeChatRefrescar_(); return; }
      if (msgMaeDatos_.abierto) {
        msgMaeLeerGrupo_(msgMaeDatos_.abierto.id);
        return;
      }
      msgMaeVolverLista_();
    }).catch(function(err) {
      showToast('No se pudo restaurar: ' + err.message, 'error');
    });
  }
  showToast('¿Restaurar este mensaje del chat? Volverá a verse para los alumnos.', 'info', [
    { texto: 'Sí, restaurar', clase: 'btn-primary', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
  ]);
}

/* Clasificar a mano un mensaje del chat (marca del maestro; nunca
   dispara la moderación automática). */
function msgMaeClasificarGrupo_(id, valor) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'chat_clasificar' },
    body: { id: id, clasificacion: valor, panel: 'maestro' },
  }).then(function() {
    showToast('Mensaje marcado como ' + valor + '.', 'exito');
    msgMaeLeerGrupo_(id);
  }).catch(function(err) {
    showToast('No se pudo clasificar: ' + err.message, 'error');
  });
}

/* ---------------- Chats grupales en vivo (Fase 41) ---------------- */
/* El maestro lee cada chat grupal tal como va ocurriendo: lista de
   grupos (chat_grupos) y, al abrir uno, su conversación en vivo
   (chat_docente) con sondeo incremental cada 5 s —solo mensajes
   nuevos desde el último id visto y los cambios recientes
   (auto-eliminados)— sin recargar ni perder la posición de lectura:
   si está al final, la vista baja sola; si está leyendo arriba,
   aparece «N mensajes nuevos» y no salta. El sondeo solo corre con
   la pestaña activa, la vista Mensajes en pantalla y la pestaña del
   navegador visible. Escribir, eliminar, restaurar y
   pausar/reactivar reutilizan las acciones que ya existían. */

function msgMaeChatsAbrir_() {
  var texto = document.getElementById('msg-mae-chat-texto');
  if (texto && !texto.dataset.listo) {
    texto.dataset.listo = '1';
    texto.oninput = msgMaeChatContarTexto_;
    texto.onkeydown = function(e) {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); msgMaeChatEnviar_(); }
    };
  }
  msgMaeChatContarTexto_();
  if (msgMaeChats_.grupo) msgMaeChatRefrescar_();
  else msgMaeChatsCargarGrupos_();
  msgMaeChatsArrancarSondeo_();
}

function msgMaeChatsArrancarSondeo_() {
  if (msgMaeChats_.temporizador) clearInterval(msgMaeChats_.temporizador);
  msgMaeChats_.temporizador = setInterval(msgMaeChatSondear_, MSG_MAE_CHAT_SONDEO_MS);
}

function msgMaeChatsPararSondeo_() {
  if (msgMaeChats_.temporizador) {
    clearInterval(msgMaeChats_.temporizador);
    msgMaeChats_.temporizador = null;
  }
}

/* El sondeo solo pide datos si la pestaña «Chats grupales» está
   activa, la vista Mensajes se ve y la pestaña del navegador está
   visible; en cualquier otro caso no gasta hits del hosting. */
function msgMaeChatSondear_() {
  if (msgMaeDatos_.pestana !== 'chats') return;
  var vista = document.getElementById('vista-mensajes');
  if (!vista || !vista.classList.contains('vista-activa')) return;
  if (typeof document !== 'undefined' && document.hidden) return;
  if (msgMaeChats_.sondeando) return;
  if (msgMaeChats_.grupo) msgMaeChatPedirNuevos_();
  else msgMaeChatsCargarGrupos_(true);
}

function msgMaeChatsCargarGrupos_(silencioso) {
  var cont = document.getElementById('msg-mae-chats-lista');
  if (cont && !silencioso && !msgMaeChats_.grupos.length) {
    cont.innerHTML = '<p class="desc">Cargando chats grupales…</p>';
  }
  msgMaeChats_.sondeando = true;
  apiFetch('mensajes', { params: { accion: 'chat_grupos', panel: 'maestro' } })
    .then(function(res) {
      msgMaeChats_.grupos = res.grupos || [];
      msgMaeChatsRenderGrupos_();
    }).catch(function(err) {
      if (cont && !msgMaeChats_.grupos.length) {
        cont.innerHTML = '<p class="desc">No se pudieron cargar los chats: ' + escaparHtml(err.message) + '</p>';
      }
    }).then(function() { msgMaeChats_.sondeando = false; });
}

function msgMaeChatsRenderGrupos_() {
  var cont = document.getElementById('msg-mae-chats-lista');
  if (!cont) return;
  var grupos = msgMaeChats_.grupos;
  if (!grupos.length) {
    cont.innerHTML = '<p class="desc">Todavía no hay grupos con alumnos activos.</p>';
    return;
  }
  var html = '<p class="desc">Toca un grupo para leer su chat en vivo. La lista se actualiza sola.</p>';
  grupos.forEach(function(g) {
    var ultimo = g.ultimo;
    var previa = ultimo
      ? (ultimo.mio ? 'Tú: ' : ultimo.de_nombre + ': ') + msgVistaPrevia_(ultimo.texto, 80)
      : 'Todavía no hay mensajes en este chat.';
    html += '<button type="button" class="msg-fila" onclick="msgMaeChatAbrirGrupo_(\''
      + escaparHtml(g.nivel).replace(/'/g, "\\'") + '\',\''
      + escaparHtml(g.grado).replace(/'/g, "\\'") + '\')">'
      + '<span class="msg-fila-texto"><span class="msg-fila-nombre">Chat grupal · '
      + escaparHtml(g.grupo) + '</span>'
      + '<span class="msg-fila-previa">' + escaparHtml(previa) + '</span></span>'
      + '<span class="msg-fila-meta"><span class="msg-fila-fecha">'
      + (ultimo ? escaparHtml(msgFecha_(ultimo.creado_en)) : '') + '</span>'
      + '<span class="msg-fila-iconos">'
      + (g.en_linea > 0 ? '<span class="msg-chat-punto"></span> ' + g.en_linea + ' en línea' : '')
      + '</span></span>'
      + (g.pausado ? '<span class="msg-marca msg-marca-eliminado">Pausado</span>' : '')
      + (ultimo && ultimo.eliminado ? '<span class="msg-marca msg-marca-eliminado">'
        + (ultimo.eliminado_por === 'sistema' ? 'Eliminado por sistema' : 'Eliminado') + '</span>' : '')
      + (ultimo ? msgClasificacionHtml_(ultimo.clasificacion) : '')
      + '</button>';
  });
  cont.innerHTML = html;
}

function msgMaeChatAbrirGrupo_(nivel, grado) {
  msgMaeChats_.grupo = { nivel: nivel, grado: grado };
  msgMaeChats_.mensajes = [];
  msgMaeChats_.ultimoId = 0;
  msgMaeChats_.nuevosSinVer = 0;
  var lista = document.getElementById('msg-mae-chats-lista');
  var abierto = document.getElementById('msg-mae-chat-abierto');
  if (lista) lista.hidden = true;
  if (abierto) abierto.hidden = false;
  var hilo = document.getElementById('msg-mae-chat-hilo');
  if (hilo) hilo.innerHTML = '<p class="desc">Cargando el chat…</p>';
  msgMaeChatRefrescar_();
}

function msgMaeChatVolver_() {
  msgMaeChats_.grupo = null;
  msgMaeChats_.mensajes = [];
  msgMaeChats_.ultimoId = 0;
  msgMaeChats_.nuevosSinVer = 0;
  var lista = document.getElementById('msg-mae-chats-lista');
  var abierto = document.getElementById('msg-mae-chat-abierto');
  if (abierto) abierto.hidden = true;
  if (lista) lista.hidden = false;
  msgMaeChatsCargarGrupos_();
}

/* Carga completa de la conversación abierta (últimos 100 con marcas,
   en línea y pausa) y baja al final. */
function msgMaeChatRefrescar_() {
  var g = msgMaeChats_.grupo;
  if (!g) return;
  apiFetch('mensajes', {
    params: { accion: 'chat_docente', nivel: g.nivel, grado: g.grado, panel: 'maestro' },
  }).then(function(res) {
    if (!msgMaeChats_.grupo) return;
    msgMaeChats_.mensajes = res.mensajes || [];
    msgMaeChats_.antesDe = res.antes_de || 0;
    msgMaeChats_.tieneMas = !!res.tiene_mas;
    msgMaeChats_.ultimoId = res.ultimo_id || 0;
    msgMaeChats_.enLinea = res.en_linea || [];
    msgMaeChats_.pausado = !!res.pausado;
    msgMaeChats_.pausaDetalle = res.pausa_detalle || null;
    msgMaeChats_.nuevosSinVer = 0;
    msgMaeChatRender_();
    msgMaeChatIrFinal_();
  }).catch(function(err) {
    var hilo = document.getElementById('msg-mae-chat-hilo');
    if (hilo && !msgMaeChats_.mensajes.length) {
      hilo.innerHTML = '<p class="desc">No se pudo cargar el chat: ' + escaparHtml(err.message) + '</p>';
    }
  });
}

/* Sondeo incremental: solo mensajes con id mayor que el último visto
   y los cambios recientes (auto-eliminados). Si el maestro está al
   final, la vista baja sola; si está leyendo arriba, avisa cuántos
   llegaron sin moverle la lectura. */
function msgMaeChatPedirNuevos_() {
  var g = msgMaeChats_.grupo;
  if (!g) return;
  var hilo = document.getElementById('msg-mae-chat-hilo');
  var alFinal = !hilo || (hilo.scrollHeight - hilo.scrollTop - hilo.clientHeight < 80);
  msgMaeChats_.sondeando = true;
  apiFetch('mensajes', {
    params: {
      accion: 'chat_docente', nivel: g.nivel, grado: g.grado,
      desde_id: msgMaeChats_.ultimoId, panel: 'maestro',
    },
  }).then(function(res) {
    if (!msgMaeChats_.grupo) return;
    var nuevos = res.mensajes || [];
    var cambios = res.cambios || [];
    var cambioAlgo = false;
    cambios.forEach(function(c) {
      for (var i = 0; i < msgMaeChats_.mensajes.length; i++) {
        if (msgMaeChats_.mensajes[i].id === c.id) {
          msgMaeChats_.mensajes[i] = c;
          cambioAlgo = true;
        }
      }
    });
    nuevos.forEach(function(m) {
      var existe = false;
      msgMaeChats_.mensajes.forEach(function(x) { if (x.id === m.id) existe = true; });
      if (!existe) msgMaeChats_.mensajes.push(m);
    });
    if (res.ultimo_id) msgMaeChats_.ultimoId = Math.max(msgMaeChats_.ultimoId, res.ultimo_id);
    msgMaeChats_.enLinea = res.en_linea || [];
    msgMaeChats_.pausado = !!res.pausado;
    msgMaeChats_.pausaDetalle = res.pausa_detalle || null;
    if (nuevos.length || cambioAlgo) {
      var scrollAntes = hilo ? hilo.scrollTop : 0;
      msgMaeChatRender_();
      if (hilo) {
        if (alFinal) hilo.scrollTop = hilo.scrollHeight;
        else hilo.scrollTop = scrollAntes;
      }
      if (nuevos.length && !alFinal) {
        msgMaeChats_.nuevosSinVer += nuevos.length;
        msgMaeChatRenderNuevos_();
      }
    } else {
      msgMaeChatRenderCabecera_();
    }
  }).catch(function() { /* El siguiente sondeo reintenta. */ })
    .then(function() { msgMaeChats_.sondeando = false; });
}

function msgMaeChatRenderNuevos_() {
  var btn = document.getElementById('msg-mae-chat-nuevos');
  if (!btn) return;
  var n = msgMaeChats_.nuevosSinVer;
  btn.hidden = n <= 0;
  if (n > 0) btn.textContent = n + (n === 1 ? ' mensaje nuevo' : ' mensajes nuevos') + ' ↓';
}

function msgMaeChatIrFinal_() {
  var hilo = document.getElementById('msg-mae-chat-hilo');
  if (hilo) hilo.scrollTop = hilo.scrollHeight;
  msgMaeChats_.nuevosSinVer = 0;
  msgMaeChatRenderNuevos_();
}

function msgMaeChatRenderCabecera_() {
  var g = msgMaeChats_.grupo;
  var titulo = document.getElementById('msg-mae-chat-titulo');
  var linea = document.getElementById('msg-mae-chat-linea');
  var pausa = document.getElementById('msg-mae-chat-pausa');
  if (titulo && g) {
    titulo.textContent = 'Chat grupal · ' + g.nivel + ' ' + g.grado
      + (msgMaeChats_.pausado ? ' (pausado)' : '');
  }
  if (linea) {
    var nombres = (msgMaeChats_.enLinea || []).map(function(p) { return p.nombre; });
    linea.innerHTML = '<span class="msg-chat-punto"></span> ' + escaparHtml(
      nombres.length ? 'En línea: ' + nombres.join(', ') : 'Nadie está en línea ahora.');
  }
  if (pausa) {
    pausa.textContent = msgMaeChats_.pausado
      ? 'Reactivar el chat del grupo'
      : 'Pausar el chat del grupo';
  }
}

function msgMaeChatRender_() {
  msgMaeChatRenderCabecera_();
  var anteriores = document.getElementById('msg-mae-chat-anteriores');
  if (anteriores) anteriores.hidden = !msgMaeChats_.tieneMas;
  var hilo = document.getElementById('msg-mae-chat-hilo');
  if (hilo) {
    hilo.innerHTML = msgMaeChats_.mensajes.length
      ? msgHiloHtml_(msgMaeChats_.mensajes, 0, true, msgMaeChats_.grupo)
      : '<p class="desc">Todavía no hay mensajes en este chat.</p>';
  }
  msgMaeChatRenderNuevos_();
}

/* «Ver anteriores»: 100 mensajes más viejos, conservando la posición. */
function msgMaeChatAnteriores_() {
  var g = msgMaeChats_.grupo;
  if (!g || !msgMaeChats_.antesDe) return;
  var hilo = document.getElementById('msg-mae-chat-hilo');
  var alturaAntes = hilo ? hilo.scrollHeight : 0;
  apiFetch('mensajes', {
    params: {
      accion: 'chat_docente', nivel: g.nivel, grado: g.grado,
      antes_de: msgMaeChats_.antesDe, panel: 'maestro',
    },
  }).then(function(res) {
    if (!msgMaeChats_.grupo) return;
    msgMaeChats_.mensajes = (res.mensajes || []).concat(msgMaeChats_.mensajes);
    msgMaeChats_.antesDe = res.antes_de || 0;
    msgMaeChats_.tieneMas = !!res.tiene_mas;
    msgMaeChatRender_();
    if (hilo) hilo.scrollTop = hilo.scrollHeight - alturaAntes;
  }).catch(function(err) {
    showToast('No se pudieron cargar los anteriores: ' + err.message, 'error');
  });
}

function msgMaeChatContarTexto_() {
  var texto = document.getElementById('msg-mae-chat-texto');
  var cont = document.getElementById('msg-mae-chat-contador');
  if (texto && cont) cont.textContent = texto.value.length + ' / ' + MSG_MAX_TEXTO;
}

/* Escribir en el chat del grupo abierto (chat_enviar ya aceptaba al
   maestro con nivel/grado). Su mensaje no se clasifica. */
function msgMaeChatEnviar_() {
  var texto = document.getElementById('msg-mae-chat-texto');
  var boton = document.getElementById('msg-mae-chat-enviar');
  var g = msgMaeChats_.grupo;
  if (!texto || !g) return;
  var textoLimpio = texto.value.trim();
  if (!textoLimpio) {
    showToast('Escribe el mensaje antes de enviarlo.', 'error');
    return;
  }
  if (textoLimpio.length > MSG_MAX_TEXTO) {
    showToast('El mensaje es demasiado largo (máximo ' + MSG_MAX_TEXTO + ' caracteres).', 'error');
    return;
  }
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'chat_enviar' },
    body: { texto: textoLimpio, nivel: g.nivel, grado: g.grado, panel: 'maestro' },
    boton: boton,
  }).then(function(res) {
    texto.value = '';
    msgMaeChatContarTexto_();
    if (res.mensaje) {
      msgMaeChats_.mensajes.push(res.mensaje);
      msgMaeChats_.ultimoId = Math.max(msgMaeChats_.ultimoId, res.mensaje.id);
      msgMaeChatRender_();
      msgMaeChatIrFinal_();
    } else {
      msgMaeChatPedirNuevos_();
    }
  }).catch(function(err) {
    showToast('No se pudo enviar: ' + err.message, 'error');
  });
}

/* Pausar/reactivar el chat del grupo: es el bloqueo por grupo de la
   Fase 36 (bloquear/desbloquear). Pausado, los alumnos leen pero no
   escriben; el maestro sí puede escribir. */
function msgMaeChatPausa_() {
  var g = msgMaeChats_.grupo;
  if (!g) return;
  var pausar = !msgMaeChats_.pausado;
  function ejecutar() {
    apiFetch('mensajes', {
      method: 'POST',
      params: { accion: pausar ? 'bloquear' : 'desbloquear' },
      body: { tipo: 'grupo', nivel: g.nivel, grado: g.grado, panel: 'maestro' },
    }).then(function() {
      showToast(pausar
        ? 'Chat del grupo pausado. Los alumnos pueden leer, pero no escribir.'
        : 'Chat del grupo reactivado. Ya pueden escribir.', 'exito');
      msgMaeChatRefrescar_();
    }).catch(function(err) {
      showToast('No se pudo ' + (pausar ? 'pausar' : 'reactivar') + ': ' + err.message, 'error');
    });
  }
  showToast(pausar
    ? '¿Pausar el chat de ' + g.nivel + ' ' + g.grado + '? Los alumnos podrán leer, pero no escribir, hasta que lo reactives.'
    : '¿Reactivar el chat de ' + g.nivel + ' ' + g.grado + '? Los alumnos podrán escribir de nuevo.',
    'info', [
      { texto: pausar ? 'Sí, pausar' : 'Sí, reactivar', clase: 'btn-primary', alClic: ejecutar },
      { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
    ]);
}

/* ---------------- Redactar (maestro) ---------------- */
/* Nivel → grado → alumno con el roster de api/cuentas-alumno.php
   (mismo patrón que el registro del alumno, Fase 21). */
function msgMaeAbrirRedactar_() {
  var texto = document.getElementById('msg-mae-texto');
  if (texto) texto.value = '';
  msgMaeContarTexto_();
  /* Fase 34: el redactar siempre empieza en «Un alumno». */
  var alcance = document.getElementById('msg-mae-alcance');
  if (alcance) alcance.value = 'uno';
  msgMaeDatos_.conteo = null;
  var nivel = document.getElementById('msg-mae-nivel');
  var grado = document.getElementById('msg-mae-grado');
  var alumno = document.getElementById('msg-mae-alumno');
  if (alumno) alumno.innerHTML = '<option value="">Primero elige el grupo…</option>';
  if (grado) grado.innerHTML = '<option value="">Primero elige el nivel…</option>';
  if (nivel && !msgMaeDatos_.niveles.length) {
    apiFetch('cuentas-alumno', { params: { accion: 'roster' } })
      .then(function(res) {
        msgMaeDatos_.niveles = (res.filtros && res.filtros.niveles) || [];
        llenarSelect_('msg-mae-nivel', msgMaeDatos_.niveles, 'Elige el nivel…');
      }).catch(function() {});
  } else if (nivel) {
    llenarSelect_('msg-mae-nivel', msgMaeDatos_.niveles, 'Elige el nivel…');
  }
  msgMaeAlcanceCambio_();
}

function msgMaeNivelCambio_() {
  var nivel = document.getElementById('msg-mae-nivel');
  var grado = document.getElementById('msg-mae-grado');
  var alumno = document.getElementById('msg-mae-alumno');
  if (alumno) alumno.innerHTML = '<option value="">Primero elige el grado…</option>';
  /* Fase 34: cambió el grupo, el conteo del masivo ya no vale. */
  msgMaeActualizarConteo_();
  if (!nivel || !grado || !nivel.value) return;
  apiFetch('cuentas-alumno', { params: { accion: 'roster', nivel: nivel.value } })
    .then(function(res) {
      msgMaeDatos_.grados = (res.filtros && res.filtros.grados) || [];
      llenarSelect_('msg-mae-grado', msgMaeDatos_.grados, 'Elige el grado…');
    }).catch(function() {});
}

function msgMaeGradoCambio_() {
  var nivel = document.getElementById('msg-mae-nivel');
  var grado = document.getElementById('msg-mae-grado');
  var alumno = document.getElementById('msg-mae-alumno');
  /* Fase 35: el conteo se actualiza ANTES del retorno temprano. Antes,
     al restablecer el grado a «Elige el grado…», la función retornaba
     sin llamar a msgMaeActualizarConteo_() y la línea conservaba el
     número viejo («Lo recibirán 18 alumnos.»). Con el grado vacío,
     msgMaeActualizarConteo_() ya muestra «Elige el grado para ver
     cuántos alumnos lo recibirán.» y pone el conteo en null. */
  msgMaeActualizarConteo_();
  if (!nivel || !grado || !alumno || !nivel.value || !grado.value) return;
  apiFetch('cuentas-alumno', { params: { accion: 'roster', nivel: nivel.value, grado: grado.value } })
    .then(function(res) {
      llenarSelect_('msg-mae-alumno', (res.alumnos || []).map(function(a) {
        return { value: String(a.id), text: a.apellidos + ' ' + a.nombre };
      }), 'Elige al alumno…');
    }).catch(function() {});
}

function msgMaeContarTexto_() {
  var texto = document.getElementById('msg-mae-texto');
  var cont = document.getElementById('msg-mae-contador');
  if (texto && cont) cont.textContent = (texto.value.length) + ' / ' + MSG_MAX_TEXTO;
}

/* ---------------- Envío masivo (Fase 34) ---------------- */
/* El alcance decide qué campos se piden: un alumno necesita los tres,
   el grupo nivel+grado, el nivel solo el nivel y la escuela ninguno.
   Al cambiar el alcance se borra el conteo y se vuelve a pedir. */
function msgMaeAlcanceCambio_() {
  var alcance = document.getElementById('msg-mae-alcance');
  var a = (alcance && alcance.value) || 'uno';
  var destino = document.getElementById('msg-mae-destino');
  var nivel = document.getElementById('msg-mae-nivel');
  var grado = document.getElementById('msg-mae-grado');
  var alumno = document.getElementById('msg-mae-alumno');
  var conteo = document.getElementById('msg-mae-conteo');
  if (nivel && nivel.parentNode) nivel.parentNode.hidden = (a === 'escuela');
  if (grado && grado.parentNode) grado.parentNode.hidden = (a === 'escuela' || a === 'nivel');
  if (alumno && alumno.parentNode) alumno.parentNode.hidden = (a !== 'uno');
  if (destino) destino.hidden = (a === 'escuela');
  if (conteo) conteo.hidden = (a === 'uno');
  msgMaeDatos_.conteo = null;
  if (a !== 'uno') msgMaeActualizarConteo_();
}

/* Pide al servidor cuántos alumnos activos recibirían el masivo con
   el alcance y el grupo elegidos. Si falta el grupo, lo dice sin
   llamar al servidor. */
function msgMaeActualizarConteo_() {
  var alcance = document.getElementById('msg-mae-alcance');
  var nivel = document.getElementById('msg-mae-nivel');
  var grado = document.getElementById('msg-mae-grado');
  var conteo = document.getElementById('msg-mae-conteo');
  var a = (alcance && alcance.value) || 'uno';
  if (a === 'uno') return;
  var n = nivel ? nivel.value : '';
  var g = grado ? grado.value : '';
  if (a !== 'escuela' && !n) {
    if (conteo) { conteo.hidden = false; conteo.textContent = 'Elige el nivel para ver cuántos alumnos lo recibirán.'; }
    msgMaeDatos_.conteo = null;
    return;
  }
  if (a === 'grupo' && !g) {
    if (conteo) { conteo.hidden = false; conteo.textContent = 'Elige el grado para ver cuántos alumnos lo recibirán.'; }
    msgMaeDatos_.conteo = null;
    return;
  }
  var params = { accion: 'contar_alcance', alcance: a };
  if (n) params.nivel = n;
  if (g) params.grado = g;
  apiFetch('mensajes', { params: params })
    .then(function(res) {
      msgMaeDatos_.conteo = res.total;
      if (conteo) {
        conteo.hidden = false;
        conteo.textContent = res.total === 0
          ? 'Nadie recibiría este mensaje: no hay alumnos activos en ese alcance.'
          : 'Lo recibirán ' + res.total + ' alumno' + (res.total === 1 ? '' : 's') + '.';
      }
    }).catch(function(err) {
      msgMaeDatos_.conteo = null;
      if (conteo) { conteo.hidden = false; conteo.textContent = 'No se pudo contar: ' + err.message; }
    });
}

/* Enviar masivo: el conteo exacto se pide al momento de enviar
   (puede haber cambiado desde que se mostró) y se confirma antes de
   enviar. Sin conteo no hay envío. */
function msgMaeEnviarMasivo_() {
  var alcance = document.getElementById('msg-mae-alcance');
  var nivel = document.getElementById('msg-mae-nivel');
  var grado = document.getElementById('msg-mae-grado');
  var texto = document.getElementById('msg-mae-texto');
  var boton = document.getElementById('msg-mae-enviar');
  if (!alcance || !texto) return;
  var a = alcance.value || 'uno';
  var textoLimpio = texto.value.trim();
  if (!textoLimpio) {
    showToast('Escribe el mensaje antes de enviarlo.', 'error');
    return;
  }
  if (textoLimpio.length > MSG_MAX_TEXTO) {
    showToast('El mensaje es demasiado largo (máximo ' + MSG_MAX_TEXTO + ' caracteres).', 'error');
    return;
  }
  var params = { accion: 'contar_alcance', alcance: a };
  if (nivel && nivel.value) params.nivel = nivel.value;
  if (grado && grado.value) params.grado = grado.value;
  apiFetch('mensajes', { params: params }).then(function(res) {
    var total = res.total || 0;
    if (total <= 0) {
      showToast('Nadie recibiría este mensaje: no hay alumnos activos en ese alcance.', 'error');
      return;
    }
    var donde = a === 'grupo'
      ? 'todo el grupo ' + (nivel ? nivel.value : '') + ' ' + (grado ? grado.value : '')
      : a === 'nivel' ? 'todo el nivel ' + (nivel ? nivel.value : '') : 'toda la escuela';
    showToast('Se enviará a ' + total + ' alumno' + (total === 1 ? '' : 's') + ' (' + donde + '). ¿Lo envío?', 'info', [
      { texto: 'Sí, enviar a ' + total, clase: 'btn-primary', alClic: function() { msgMaeEnviarMasivoConfirmado_(a, nivel ? nivel.value : '', grado ? grado.value : '', textoLimpio, boton); } },
      { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
    ]);
  }).catch(function(err) {
    showToast('No se pudo contar a los alumnos: ' + err.message, 'error');
  });
}

function msgMaeEnviarMasivoConfirmado_(alcance, nivel, grado, texto, boton) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'enviar_masivo' },
    body: { alcance: alcance, nivel: nivel, grado: grado, texto: texto, panel: 'maestro' },
    boton: boton,
  }).then(function(res) {
    showToast('Mensaje enviado a ' + (res.enviados || 0) + ' alumnos.', 'exito');
    msgMaeCambiarPestana_('enviados');
  }).catch(function(err) {
    showToast('No se pudo enviar: ' + err.message, 'error');
  });
}

/* Pone el destinatario al responder: el grupo del remitente viene en
   el mensaje («Secundaria 1°»: el nivel es la primera palabra y el
   grado el resto) y se encadenan las tres listas del roster. */
function msgMaePonerDestinatario_(alumnoId) {
  var m = null;
  msgMaeDatos_.lista.forEach(function(x) {
    if (x.de_tipo === 'alumno' && x.de_id === alumnoId) m = x;
  });
  if (!m) return;
  var partes = String(m.de_grupo || '').split(' ');
  var nivel = partes[0] || '';
  var grado = partes.slice(1).join(' ');
  var nivelEl = document.getElementById('msg-mae-nivel');
  var gradoEl = document.getElementById('msg-mae-grado');
  var alumnoEl = document.getElementById('msg-mae-alumno');
  if (!nivelEl || !gradoEl || !alumnoEl || !nivel || !grado) return;
  if (!msgMaeDatos_.niveles.length) {
    apiFetch('cuentas-alumno', { params: { accion: 'roster' } })
      .then(function(res) {
        msgMaeDatos_.niveles = (res.filtros && res.filtros.niveles) || [];
        llenarSelect_('msg-mae-nivel', msgMaeDatos_.niveles, 'Elige el nivel…');
        msgMaePonerDestinatarioPaso2_(nivel, grado, alumnoId, m.de_nombre);
      }).catch(function() {});
    return;
  }
  llenarSelect_('msg-mae-nivel', msgMaeDatos_.niveles, 'Elige el nivel…');
  msgMaePonerDestinatarioPaso2_(nivel, grado, alumnoId, m.de_nombre);
}

function msgMaePonerDestinatarioPaso2_(nivel, grado, alumnoId, nombre) {
  var nivelEl = document.getElementById('msg-mae-nivel');
  var gradoEl = document.getElementById('msg-mae-grado');
  var alumnoEl = document.getElementById('msg-mae-alumno');
  if (!nivelEl || !gradoEl || !alumnoEl) return;
  nivelEl.value = nivel;
  apiFetch('cuentas-alumno', { params: { accion: 'roster', nivel: nivel } })
    .then(function(res) {
      msgMaeDatos_.grados = (res.filtros && res.filtros.grados) || [];
      llenarSelect_('msg-mae-grado', msgMaeDatos_.grados, 'Elige el grado…');
      gradoEl.value = grado;
      return apiFetch('cuentas-alumno', { params: { accion: 'roster', nivel: nivel, grado: grado } });
    }).then(function(res) {
      llenarSelect_('msg-mae-alumno', (res.alumnos || []).map(function(a) {
        return { value: String(a.id), text: a.apellidos + ' ' + a.nombre };
      }), 'Elige al alumno…');
      /* Fase 35b: si el alumno no está en el roster activo (dado de
         baja, como la cuenta de prueba de la 34 durante la
         verificación de la 35), el valor no existe en las opciones y
         el select se queda en «Elige al alumno…»: Responder parecía
         no prellenar aunque el código era el mismo de la 34. Se
         agrega la opción con su nombre y se selecciona; el envío lo
         valida el servidor como siempre. */
      var hay = false;
      for (var i = 0; i < alumnoEl.options.length; i++) {
        if (alumnoEl.options[i].value === String(alumnoId)) { hay = true; break; }
      }
      if (!hay && nombre) {
        var o = document.createElement('option');
        o.value = String(alumnoId);
        o.textContent = nombre;
        alumnoEl.appendChild(o);
      }
      alumnoEl.value = String(alumnoId);
    }).catch(function() {});
}

function msgMaeEnviar_() {
  /* Fase 34: si el alcance no es «Un alumno», va el masivo. */
  var alcance = document.getElementById('msg-mae-alcance');
  if (alcance && alcance.value && alcance.value !== 'uno') {
    msgMaeEnviarMasivo_();
    return;
  }
  var alumno = document.getElementById('msg-mae-alumno');
  var texto = document.getElementById('msg-mae-texto');
  var boton = document.getElementById('msg-mae-enviar');
  if (!alumno || !texto) return;
  var textoLimpio = texto.value.trim();
  if (!alumno.value) {
    showToast('Elige al alumno al que le escribes.', 'error');
    return;
  }
  if (!textoLimpio) {
    showToast('Escribe el mensaje antes de enviarlo.', 'error');
    return;
  }
  if (textoLimpio.length > MSG_MAX_TEXTO) {
    showToast('El mensaje es demasiado largo (máximo ' + MSG_MAX_TEXTO + ' caracteres).', 'error');
    return;
  }
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'enviar' },
    body: {
      para_tipo: 'alumno', para_id: parseInt(alumno.value, 10),
      texto: textoLimpio, panel: 'maestro',
    },
    boton: boton,
  }).then(function() {
    showToast('Mensaje enviado.', 'exito');
    msgMaeCambiarPestana_('enviados');
  }).catch(function(err) {
    showToast('No se pudo enviar: ' + err.message, 'error');
  });
}

/* ---------------- Supervisión (maestro) ---------------- */
/* TODOS los mensajes entre alumnos, con filtros por grupo, alumno y
   fecha, buscador y filtro «solo marcados» (revisar o urgente). Los
   eliminados salen marcados, nunca se borran de verdad. */
function msgMaeCargarSupervision_() {
  var lista = document.getElementById('msg-mae-lista');
  if (lista) lista.innerHTML = '<p class="desc">Cargando mensajes…</p>';
  var f = msgMaeLeerFiltros_();
  apiFetch('mensajes', { params: f })
    .then(function(res) {
      msgMaeDatos_.lista = res.mensajes || [];
      msgMaeRenderLista_();
      /* Fase 34: contadores de los mensajes mostrados. */
      var contadores = document.getElementById('msg-mae-contadores');
      if (contadores) {
        var c = res.contadores || { urgentes: 0, revisar: 0, sin_clasificar: 0, alertas: 0, automaticos: 0 };
        /* Fase 35b: los contadores son de los mensajes MOSTRADOS (como
           mucho 200, todo el historial, incluidos los eliminados), no
           de los pendientes de 7 días de la campana: por eso Revisar
           aquí puede decir 13 mientras la campana dice 7. Fase 36:
           se añaden Alertas (autolesión) y Automáticos (borrados por
           Gemini). */
        contadores.textContent = 'Urgentes: ' + (c.urgentes || 0) + ' · Revisar: ' + (c.revisar || 0) + ' · Sin clasificar: ' + (c.sin_clasificar || 0) + ' · Alertas: ' + (c.alertas || 0) + ' · Automáticos: ' + (c.automaticos || 0) + ' (de los mostrados)';
      }
    }).catch(function(err) {
      if (lista) lista.innerHTML = '<p class="desc">No se pudo cargar la supervisión: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Filtros de Supervisión: el nivel se carga una vez del roster y el
   grado depende del nivel elegido (mismo patrón que el redactar). */
function msgMaeCargarFiltrosSupervision_() {
  var nivel = document.getElementById('msg-mae-f-nivel');
  var grado = document.getElementById('msg-mae-f-grado');
  if (grado && !grado.options.length) {
    llenarSelect_('msg-mae-f-grado', [], 'Todos los grados');
  }
  if (!nivel || nivel.options.length) return;
  apiFetch('cuentas-alumno', { params: { accion: 'roster' } })
    .then(function(res) {
      llenarSelect_('msg-mae-f-nivel', (res.filtros && res.filtros.niveles) || [], 'Todos los niveles');
    }).catch(function() {});
}

function msgMaeFiltroNivelCambio_() {
  var nivel = document.getElementById('msg-mae-f-nivel');
  var grado = document.getElementById('msg-mae-f-grado');
  var alumno = document.getElementById('msg-mae-f-alumno');
  /* Fase 34: cambió el nivel, el alumno elegido ya no es de ese grupo. */
  if (alumno) llenarSelect_('msg-mae-f-alumno', [], 'Todos los alumnos');
  if (!nivel || !grado) return;
  if (!nivel.value) {
    llenarSelect_('msg-mae-f-grado', [], 'Todos los grados');
    return;
  }
  apiFetch('cuentas-alumno', { params: { accion: 'roster', nivel: nivel.value } })
    .then(function(res) {
      llenarSelect_('msg-mae-f-grado', (res.filtros && res.filtros.grados) || [], 'Todos los grados');
    }).catch(function() {});
}

/* Al elegir el grado en Supervisión, el filtro «Alumno» se llena con
   los alumnos de ese grupo (roster), para elegir por nombre (Fase 34).
   Antes era un campo de texto donde había que escribir el id numérico. */
function msgMaeFiltroGradoCambio_() {
  var nivel = document.getElementById('msg-mae-f-nivel');
  var grado = document.getElementById('msg-mae-f-grado');
  var alumno = document.getElementById('msg-mae-f-alumno');
  if (!nivel || !grado || !alumno) return;
  if (!nivel.value || !grado.value) {
    llenarSelect_('msg-mae-f-alumno', [], 'Todos los alumnos');
    return;
  }
  apiFetch('cuentas-alumno', { params: { accion: 'roster', nivel: nivel.value, grado: grado.value } })
    .then(function(res) {
      llenarSelect_('msg-mae-f-alumno', (res.alumnos || []).map(function(a) {
        return { value: String(a.id), text: a.apellidos + ' ' + a.nombre };
      }), 'Todos los alumnos');
    }).catch(function() {});
}

function msgMaeLeerFiltros_() {
  function valor(id) {
    var el = document.getElementById(id);
    return el ? el.value : '';
  }
  var f = { accion: 'supervision', panel: 'maestro' };
  var nivel = valor('msg-mae-f-nivel');
  var grado = valor('msg-mae-f-grado');
  var alumno = valor('msg-mae-f-alumno');
  var desde = valor('msg-mae-f-desde');
  var hasta = valor('msg-mae-f-hasta');
  var q = valor('msg-mae-f-q');
  var marcados = document.getElementById('msg-mae-f-marcados');
  if (nivel) f.nivel = nivel;
  if (grado) f.grado = grado;
  if (alumno) f.alumno = alumno;
  if (desde) f.desde = desde;
  if (hasta) f.hasta = hasta;
  if (q) f.q = q;
  /* Fase 36: filtro «Moderación»: solo los automáticos (borrados por
     Gemini) o solo los manuales (borrados por un maestro). */
  var moderacion = document.getElementById('msg-mae-f-moderacion');
  if (moderacion && moderacion.value) f.moderados = moderacion.value;
  /* Fase 37: filtro «Tipo»: solo chat grupal o solo mensajes 1 a 1. */
  var tipo = document.getElementById('msg-mae-f-tipo');
  if (tipo && tipo.value) f.tipo = tipo.value;
  if (marcados && marcados.checked) f.solo_marcados = '1';
  /* Fase 34: con esta casilla Supervisión trae también los mensajes
     del maestro (como remitente o destinatario). */
  var incluirMaestro = document.getElementById('msg-mae-f-maestro');
  if (incluirMaestro && incluirMaestro.checked) f.incluir_maestro = '1';
  return f;
}

function msgMaeLimpiarFiltros_() {
  ['msg-mae-f-nivel', 'msg-mae-f-grado', 'msg-mae-f-desde',
   'msg-mae-f-hasta', 'msg-mae-f-q'].forEach(function(id) {
    var el = document.getElementById(id);
    if (el) el.value = '';
  });
  /* Fase 34: el alumno es selector por nombre: se vacía la lista. */
  var alumno = document.getElementById('msg-mae-f-alumno');
  if (alumno) llenarSelect_('msg-mae-f-alumno', [], 'Todos los alumnos');
  /* Fase 36: el filtro «Moderación» vuelve a «Todos». */
  var moderacion = document.getElementById('msg-mae-f-moderacion');
  if (moderacion) moderacion.value = '';
  /* Fase 37: el filtro «Tipo» vuelve a «Todos». */
  var tipo = document.getElementById('msg-mae-f-tipo');
  if (tipo) tipo.value = '';
  var marcados = document.getElementById('msg-mae-f-marcados');
  if (marcados) marcados.checked = false;
  var incluirMaestro = document.getElementById('msg-mae-f-maestro');
  if (incluirMaestro) incluirMaestro.checked = false;
  msgMaeCargarSupervision_();
}

/* ---------------- Por alumno (Fase 34) ---------------- */
/* La pestaña «Por alumno»: un renglón por alumno con actividad
   (enviados, recibidos, revisar, urgente, sin clasificar, último
   envío y a quiénes escribe más). Al pulsar el nombre se abre
   Supervisión filtrada a ese alumno, con «Incluir mis mensajes»
   para ver también lo que le escribió al profesor. */
function msgMaeCargarResumen_() {
  var cont = document.getElementById('msg-mae-resumen');
  if (cont) cont.innerHTML = '<p class="desc">Cargando resumen por alumno…</p>';
  apiFetch('mensajes', { params: { accion: 'resumen_alumnos', panel: 'maestro' } })
    .then(function(res) {
      msgMaeDatos_.resumen = res.alumnos || [];
      msgMaeRenderResumen_();
    }).catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar el resumen: ' + escaparHtml(err.message) + '</p>';
    });
}

function msgMaeRenderResumen_() {
  var cont = document.getElementById('msg-mae-resumen');
  if (!cont) return;
  var alumnos = msgMaeDatos_.resumen || [];
  if (!alumnos.length) {
    cont.innerHTML = '<p class="desc">Ningún alumno ha enviado ni recibido mensajes todavía.</p>';
    return;
  }
  var html = '<table class="msg-resumen-tabla"><thead><tr><th>Alumno</th><th>Grupo</th><th>Enviados</th><th>Recibidos</th><th>Revisar</th><th>Urgente</th><th>Sin clasificar</th><th>Auto-eliminados</th><th>Estado</th><th>Último mensaje</th><th>Escribe más a</th><th></th></tr></thead><tbody>';
  alumnos.forEach(function(a) {
    var dest = (a.destinatarios || []).map(function(d) {
      return escaparHtml(d.nombre) + ' (' + d.total + ')';
    }).join(', ');
    /* Fase 36: «Auto-eliminados» cuenta los mensajes que Gemini le
       borró solo; «Estado» dice si puede enviar (y por qué no, si es
       por su grupo o por el general). El botón bloquea o desbloquea
       según el estado que trae la fila (la función vuelve a
       preguntar el estado real antes de actuar). */
    var estado = a.bloqueado
      ? 'Bloqueado' + (a.bloqueo_tipo && a.bloqueo_tipo !== 'alumno' ? ' (' + a.bloqueo_tipo + ')' : '')
      : 'Activo';
    html += '<tr><td><button type="button" class="msg-resumen-alumno" onclick="msgMaeVerAlumno_(' + a.id + ',\'' + escaparHtml(a.nombre).replace(/'/g, "\\'") + '\',\'' + escaparHtml(a.grupo).replace(/'/g, "\\'") + '\')">' + escaparHtml(a.nombre) + '</button></td>'
      + '<td>' + escaparHtml(a.grupo) + '</td>'
      + '<td>' + a.enviados + '</td><td>' + a.recibidos + '</td>'
      + '<td>' + a.revisar + '</td><td>' + a.urgente + '</td><td>' + a.sin_clasificar + '</td>'
      + '<td>' + (a.moderados || 0) + '</td>'
      + '<td>' + estado + '</td>'
      + '<td>' + (a.ultimo_envio ? escaparHtml(msgFecha_(a.ultimo_envio)) : '—') + '</td>'
      + '<td>' + (dest || '—') + '</td>'
      + '<td><button type="button" class="btn-alumno-sec" onclick="msgMaeBloquearAlumno_(' + a.id + ',\'' + escaparHtml(a.nombre).replace(/'/g, "\\'") + '\')">' + (a.bloqueado ? 'Desbloquear' : 'Bloquear') + '</button> <button type="button" class="btn-alumno-sec" onclick="msgMaeVaciarBandeja_(' + a.id + ',\'' + escaparHtml(a.nombre).replace(/'/g, "\\'") + '\')">Vaciar bandeja</button></td></tr>';
  });
  cont.innerHTML = html + '</tbody></table>'
    + '<p class="desc">Pulsa el nombre de un alumno para ver todo lo que envió y recibió en Supervisión. Para ver la conversación completa con él, abre cualquiera de sus mensajes: el hilo trae todo el intercambio.</p>';
}

function msgMaeVerAlumno_(id, nombre, grupo) {
  var sel = document.getElementById('msg-mae-f-alumno');
  if (sel) {
    var existe = false;
    for (var i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === String(id)) { existe = true; break; }
    }
    if (!existe) {
      var op = document.createElement('option');
      op.value = String(id);
      op.textContent = nombre + (grupo ? ' (' + grupo + ')' : '');
      sel.appendChild(op);
    }
    sel.value = String(id);
  }
  /* Con «Incluir mis mensajes» se ven también sus mensajes al profesor. */
  var inc = document.getElementById('msg-mae-f-maestro');
  if (inc) inc.checked = true;
  msgMaeCambiarPestana_('supervision');
}

/* ---------------- Vaciar bandeja (Fase 38) ---------------- */
/* «Vaciar bandeja» por alumno: borra de una vez su Entrada + sus
   Enviados (solo 1 a 1, sin chat grupal), borrado suave. Primero se
   pide el conteo al servidor (el mismo que usa el borrado, sin contar
   los ya eliminados) y la confirmación muestra el nombre y el
   desglose; solo con «Sí, vaciar bandeja» se ejecuta. Después se
   recargan el resumen y Supervisión. No hay botón general. */
function msgMaeVaciarBandeja_(alumnoId, nombre) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'vaciar_bandeja' },
    body: { alumno_id: alumnoId, panel: 'maestro' },
  }).then(function(res) {
    var total = res.total || 0;
    if (!total) {
      showToast('«' + (res.nombre || nombre) + '» no tiene mensajes para borrar.', 'info');
      return;
    }
    var texto = '¿Vaciar la bandeja de «' + (res.nombre || nombre) + '»? Se borrarán ' + total + ' mensajes ('
      + (res.enviados || 0) + ' enviados, ' + (res.recibidos || 0) + ' recibidos). Quedarán en Supervisión y se podrán restaurar uno por uno.';
    showToast(texto, 'info', [
      { texto: 'Sí, vaciar bandeja', clase: 'btn-primary', alClic: function() { msgMaeVaciarBandejaEjecutar_(alumnoId); } },
      { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
    ]);
  }).catch(function(err) {
    showToast('No se pudo contar la bandeja: ' + err.message, 'error');
  });
}

function msgMaeVaciarBandejaEjecutar_(alumnoId) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'vaciar_bandeja' },
    body: { alumno_id: alumnoId, panel: 'maestro', confirmar: 1 },
  }).then(function(res) {
    showToast('Bandeja vaciada: ' + (res.borrados || 0) + ' mensajes de «' + (res.nombre || '') + '» quedaron en Supervisión.', 'exito');
    if (msgMaeDatos_.pestana === 'por_alumno') msgMaeCargarResumen_();
    if (msgMaeDatos_.pestana === 'supervision') msgMaeCargarSupervision_();
    msgMaeActualizarCampana_();
  }).catch(function(err) {
    showToast('No se pudo vaciar la bandeja: ' + err.message, 'error');
  });
}

/* «Vaciar bandeja de este alumno» en Supervisión: usa el alumno del
   filtro «Alumno». Sin alumno elegido no hay nada que vaciar. */
function msgMaeVaciarBandejaFiltro_() {
  var sel = document.getElementById('msg-mae-f-alumno');
  var id = sel ? parseInt(sel.value, 10) : 0;
  if (!id) {
    showToast('Elige un alumno en el filtro «Alumno» para vaciar su bandeja.', 'error');
    return;
  }
  var nombre = '';
  if (sel && sel.selectedIndex >= 0) nombre = sel.options[sel.selectedIndex].text || '';
  msgMaeVaciarBandeja_(id, nombre);
}

/* ---------------- Clasificar (Fase 34) ---------------- */
/* «Clasificar pendientes»: pide a Gemini que clasifique los mensajes
   de alumno sin clasificar (máximo 50 por llamada en el servidor).
   Si quedan, el botón se pulsa de nuevo. */
function msgMaeClasificarPendientes_() {
  var boton = document.getElementById('msg-mae-clasificar-pendientes');
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'reclasificar_pendientes' },
    body: { panel: 'maestro' },
    boton: boton,
  }).then(function(res) {
    var msg = 'Gemini clasificó ' + (res.clasificados || 0) + ' mensaje' + ((res.clasificados || 0) === 1 ? '' : 's') + '.';
    /* Fase 36: los moderados son los `urgente` que Gemini borró solo
       (con su advertencia al autor); se ven en Supervisión con el
       filtro «Moderación → Automáticos». */
    if ((res.moderados || 0) > 0) msg += ' Moderó ' + res.moderados + ' (eliminados automáticamente, con advertencia al autor).';
    if ((res.pendientes || 0) > 0) msg += ' Quedan ' + res.pendientes + ' sin clasificar: pulsa de nuevo para seguir.';
    showToast(msg, 'exito');
    msgMaeCargarSupervision_();
    msgMaeActualizarCampana_();
  }).catch(function(err) {
    showToast('No se pudo clasificar: ' + err.message, 'error');
  });
}

/* Clasificación individual por el maestro: pone la marca que elija
   (Normal / Revisar / Urgente) sin pasar por Gemini; su criterio
   manda y puede corregir una marca anterior. Después se vuelve a
   abrir el hilo para ver la marca puesta. */
function msgMaeClasificar_(id, valor) {
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'clasificar' },
    body: { id: id, panel: 'maestro', clasificacion: valor },
  }).then(function(res) {
    showToast('Mensaje clasificado como ' + (res.clasificacion || valor) + '.', 'exito');
    if (msgMaeDatos_.abierto) msgMaeLeer_(msgMaeDatos_.abierto.id);
    else if (msgMaeDatos_.pestana === 'supervision') msgMaeCargarSupervision_();
    else msgMaeCargarLista_(msgMaeDatos_.pestana === 'enviados' ? 'enviados' : 'entrada');
  }).catch(function(err) {
    showToast('No se pudo clasificar: ' + err.message, 'error');
  });
}

/* ---------------- Control (Fase 36) ---------------- */
/* La pestaña «Control»: interruptor general, pausa por grupo,
   alumnos bloqueados e historial de la auditoría de moderación.
   Todo pasa por las acciones `control`, `bloquear` y `desbloquear`
   (solo maestro); el desbloqueo borra la fila y la historia queda.
   Un bloqueo no borra nada ni impide recibir: el bloqueado sigue
   recibiendo mensajes, solo no puede enviar. */
function msgMaeCargarControl_() {
  var cont = document.getElementById('msg-mae-control');
  if (cont) cont.innerHTML = '<p class="desc">Cargando control…</p>';
  apiFetch('mensajes', { params: { accion: 'control', panel: 'maestro' } })
    .then(function(res) {
      msgMaeDatos_.control = res;
      msgMaeRenderControl_();
    }).catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar el control: ' + escaparHtml(err.message) + '</p>';
    });
}

function msgMaeRenderControl_() {
  var cont = document.getElementById('msg-mae-control');
  if (!cont) return;
  var res = msgMaeDatos_.control || {};
  var html = '';
  var vac = res.vacaciones || {};
  html += '<div class="msg-control-bloque"><h3>Vacaciones</h3>'
    + '<p class="desc">En vacaciones los alumnos no pueden enviar mensajes a compañeros ni al chat grupal. Sí pueden leer y escribirte; tú sí puedes enviar.</p>'
    + '<p class="desc"><strong>' + (vac.activa ? 'Vacaciones activas.' : 'Vacaciones no activas.') + '</strong> '
    + escaparHtml((vac.desde || '') + ' a ' + (vac.hasta || '')) + '</p>'
    + '<label>Desde <input type="date" id="msg-vac-desde" value="' + escaparHtml(vac.desde || '2026-12-21') + '"></label> '
    + '<label>Hasta <input type="date" id="msg-vac-hasta" value="' + escaparHtml(vac.hasta || '2027-01-07') + '"></label>'
    + '<p><label>Mensaje <input type="text" id="msg-vac-mensaje" maxlength="255" value="' + escaparHtml(vac.mensaje || '¡Felices vacaciones! Nos vemos el 8 de enero') + '"></label></p>'
    + '<button type="button" class="btn-alumno" onclick="msgMaeVacaciones_(\'guardar\')">Guardar fechas</button> '
    + '<button type="button" class="btn-eliminar-usuario" onclick="msgMaeVacaciones_(\'activar\')">Activar ahora</button> '
    + '<button type="button" class="btn-alumno-sec" onclick="msgMaeVacaciones_(\'terminar\')">Terminar vacaciones ahora</button>'
    + '<p class="desc">Con fechas guardadas se activa solo el día inicial y se reactiva solo al día siguiente del final.</p></div>';
  /* Interruptor general: pausa el envío de TODOS los alumnos. El
     maestro sigue pudiendo enviar (incluidos los masivos). */
  html += '<div class="msg-control-bloque"><h3>Envío de mensajes</h3>'
    + '<p class="desc">El interruptor general pausa el envío de todos los alumnos de la escuela. Los alumnos bloqueados siguen recibiendo mensajes; solo no pueden enviar.</p>'
    + (res.general
      ? '<p class="desc"><strong>El envío está pausado para toda la escuela.</strong></p><button type="button" class="btn-alumno" onclick="msgMaeControlGeneral_(false)">Quitar la pausa general</button>'
      : '<p class="desc">El envío está permitido.</p><button type="button" class="btn-eliminar-usuario" onclick="msgMaeControlGeneral_(true)">Pausar el envío para toda la escuela</button>')
    + '</div>';
  /* Pausa por grupo: bloquea también los mensajes de 1 a 1 de ese
     grupo, no solo el chat del grupo (decisión de Josué 10 dic 2026). */
  html += '<div class="msg-control-bloque"><h3>Pausa por grupo</h3><p class="desc">Pausar un grupo bloquea también sus mensajes de 1 a 1, no solo el chat del grupo.</p>';
  var grupos = res.grupos || [];
  if (!grupos.length) html += '<p class="desc">No hay grupos con alumnos activos.</p>';
  grupos.forEach(function(g) {
    var nombre = escaparHtml(g.nivel + ' ' + g.grado);
    html += '<p class="desc msg-control-fila"><span>' + nombre + ' (' + g.alumnos + ' alumnos)</span> '
      + (g.bloqueado
        ? '<button type="button" class="btn-alumno-sec" onclick="msgMaeBloquearGrupo_(\'' + escaparHtml(g.nivel).replace(/'/g, "\\'") + '\',\'' + escaparHtml(g.grado).replace(/'/g, "\\'") + '\',false)">Quitar la pausa</button>'
        : '<button type="button" class="btn-alumno-sec" onclick="msgMaeBloquearGrupo_(\'' + escaparHtml(g.nivel).replace(/'/g, "\\'") + '\',\'' + escaparHtml(g.grado).replace(/'/g, "\\'") + '\',true)">Pausar</button>')
      + '</p>';
  });
  html += '</div>';
  /* Alumnos bloqueados por nombre. */
  html += '<div class="msg-control-bloque"><h3>Alumnos bloqueados</h3>';
  var alumnos = res.alumnos || [];
  if (!alumnos.length) html += '<p class="desc">Ningún alumno bloqueado.</p>';
  alumnos.forEach(function(a) {
    html += '<p class="desc msg-control-fila"><span>' + escaparHtml(a.nombre) + (a.grupo ? ' (' + escaparHtml(a.grupo) + ')' : '') + '</span> '
      + '<button type="button" class="btn-alumno-sec" onclick="msgMaeBloquearAlumno_(' + a.id + ',\'' + escaparHtml(a.nombre).replace(/'/g, "\\'") + '\')">Desbloquear</button></p>';
  });
  html += '</div>';
  /* Historial de la auditoría: quién, cuándo y qué se bloqueó,
     desbloqueó, moderó o advirtió (últimos 20). */
  html += '<div class="msg-control-bloque"><h3>Historial</h3><p class="desc">Últimos movimientos de moderación y bloqueo (quién, cuándo y qué).</p>';
  var hist = res.historial || [];
  if (!hist.length) html += '<p class="desc">Todavía no hay movimientos.</p>';
  hist.forEach(function(h) {
    html += '<p class="desc msg-control-fila"><span>' + escaparHtml(msgFecha_(h.creado_en)) + ' · ' + escaparHtml(h.accion) + (h.detalle ? ' · ' + escaparHtml(h.detalle) : '') + '</span><span>' + escaparHtml(h.usuario || '') + '</span></p>';
  });
  html += '</div>';
  cont.innerHTML = html;
}

function msgMaeVacaciones_(modo) {
  var desde = document.getElementById('msg-vac-desde');
  var hasta = document.getElementById('msg-vac-hasta');
  var mensaje = document.getElementById('msg-vac-mensaje');
  apiFetch('mensajes', {
    method: 'POST',
    params: { accion: 'vacaciones_guardar' },
    body: { modo: modo, desde: desde ? desde.value : '', hasta: hasta ? hasta.value : '',
      mensaje: mensaje ? mensaje.value : '', panel: 'maestro' },
  }).then(function() {
    showToast(modo === 'terminar' ? 'Vacaciones terminadas. Los alumnos pueden enviar de nuevo.'
      : (modo === 'activar' ? 'Vacaciones activadas.' : 'Fechas de vacaciones guardadas.'), 'exito');
    msgMaeCargarControl_();
  }).catch(function(err) {
    showToast('No se pudo guardar vacaciones: ' + err.message, 'error');
  });
}

/* Interruptor general (con confirmación, porque pausa a toda la
   escuela). No borra nada: quitarlo devuelve todo a la normalidad. */
function msgMaeControlGeneral_(activar) {
  function ejecutar() {
    apiFetch('mensajes', {
      method: 'POST',
      params: { accion: activar ? 'bloquear' : 'desbloquear' },
      body: { tipo: 'general', panel: 'maestro' },
    }).then(function() {
      showToast(activar ? 'Envío de mensajes pausado para toda la escuela.' : 'Pausa general quitada. Los alumnos pueden enviar de nuevo.', 'exito');
      msgMaeCargarControl_();
    }).catch(function(err) {
      showToast('No se pudo cambiar la pausa general: ' + err.message, 'error');
    });
  }
  showToast(activar
    ? '¿Pausar el envío de mensajes para TODA la escuela? Ningún alumno podrá enviar (el maestro sí).'
    : '¿Quitar la pausa general? Los alumnos podrán enviar de nuevo.', 'info', [
    { texto: activar ? 'Sí, pausar' : 'Sí, quitar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
  ]);
}

/* Pausa o quita la pausa de un grupo (con confirmación). */
function msgMaeBloquearGrupo_(nivel, grado, bloquear) {
  function ejecutar() {
    apiFetch('mensajes', {
      method: 'POST',
      params: { accion: bloquear ? 'bloquear' : 'desbloquear' },
      body: { tipo: 'grupo', nivel: nivel, grado: grado, panel: 'maestro' },
    }).then(function() {
      showToast(bloquear
        ? 'Grupo ' + nivel + ' ' + grado + ' pausado: sus alumnos no pueden enviar (tampoco de 1 a 1).'
        : 'Pausa quitada al grupo ' + nivel + ' ' + grado + '. Sus alumnos pueden enviar de nuevo.', 'exito');
      msgMaeCargarControl_();
    }).catch(function(err) {
      showToast('No se pudo ' + (bloquear ? 'pausar' : 'quitar la pausa') + ': ' + err.message, 'error');
    });
  }
  showToast(bloquear
    ? '¿Pausar el envío del grupo ' + nivel + ' ' + grado + '? Sus alumnos no podrán enviar mensajes (tampoco de 1 a 1), pero seguirán recibiendo.'
    : '¿Quitar la pausa del grupo ' + nivel + ' ' + grado + '? Sus alumnos podrán enviar de nuevo.', 'info', [
    { texto: bloquear ? 'Sí, pausar' : 'Sí, quitar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
  ]);
}

/* Bloquear o desbloquear a un alumno: primero se pregunta su estado
   real (puede estar bloqueado por su grupo o por el general, y eso no
   se quita desde aquí). Se usa desde Supervisión (fila), «Por alumno»
   y «Control». */
function msgMaeBloquearAlumno_(id, nombre) {
  apiFetch('mensajes', { params: { accion: 'estado_bloqueo', alumno_id: id, panel: 'maestro' } })
    .then(function(res) {
      if (res && res.bloqueado && res.tipo !== 'alumno') {
        showToast('«' + nombre + '» está bloqueado por ' + (res.tipo === 'grupo' ? 'su grupo' : 'la pausa general') + '. Quítalo en «Control».', 'error');
        msgMaeCambiarPestana_('control');
        return;
      }
      var bloquear = !(res && res.bloqueado);
      function ejecutar() {
        apiFetch('mensajes', {
          method: 'POST',
          params: { accion: bloquear ? 'bloquear' : 'desbloquear' },
          body: { tipo: 'alumno', alumno_id: id, panel: 'maestro' },
        }).then(function() {
          showToast(bloquear
            ? '«' + nombre + '» ya no puede enviar mensajes. Sigue recibiendo.'
            : '«' + nombre + '» puede enviar mensajes de nuevo.', 'exito');
          if (msgMaeDatos_.pestana === 'control') msgMaeCargarControl_();
          else if (msgMaeDatos_.pestana === 'por_alumno') msgMaeCargarResumen_();
          else if (msgMaeDatos_.pestana === 'supervision') msgMaeCargarSupervision_();
        }).catch(function(err) {
          showToast('No se pudo ' + (bloquear ? 'bloquear' : 'desbloquear') + ': ' + err.message, 'error');
        });
      }
      showToast(bloquear
        ? '¿Bloquear el envío de mensajes a «' + nombre + '»? Podrá seguir recibiendo, pero no podrá enviar.'
        : '¿Quitar el bloqueo a «' + nombre + '»? Volverá a poder enviar mensajes.', 'info', [
        { texto: bloquear ? 'Sí, bloquear' : 'Sí, desbloquear', clase: 'btn-eliminar-usuario', alClic: ejecutar },
        { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} },
      ]);
    }).catch(function(err) {
      showToast('No se pudo consultar el bloqueo: ' + err.message, 'error');
    });
}

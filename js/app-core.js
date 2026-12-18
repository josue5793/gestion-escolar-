/* ==========================================================================
   app-core.js — Núcleo del frente de Gestión Escolar V 3.1 (Fase 9)
   Adaptación de AppCore.js.html de Apps Script (V 2.4–V 2.25) al hosting
   PHP: las llamadas al servidor ya no usan google.script.run sino fetch
   a los endpoints de api/ (ver apiFetch). La sesión vive en el servidor
   (cookie PHP); el frente solo guarda usuario/nombre/rol en
   sessionStorage para mostrarlos, igual que en la V 2.25.

   Fase 4: se agrega la vista Exámenes (VISTAS tiene 9 entradas).
   Fase 5: se agregan Planeación y Configuración (VISTAS tiene 11).
   Fase 8: se agrega la vista Calendario (VISTAS tiene 12).
   Fase 22: se agrega la vista «Administrar alumnos» (VISTAS tiene
   13); las cuentas de alumnos salen de Configuración.
   Fase 29: se agrega la vista «Mensajes» (VISTAS tiene 14).
   Fase 32: se agrega la vista «Promoción» (VISTAS tiene 15).
   Fase 35: al cambiar de vista la página vuelve arriba (la posición
   de desplazamiento de la vista anterior se heredaba y el título de
   la nueva quedaba bajo la barra superior fija); red de seguridad
   con scroll-margin-top en .vista (styles.css).
   Fase 31: breadcrumb de la barra superior («Inicio / …») en
   mostrarVista; el menú lateral y la barra superior los define
   index.php (la barra de estado azul y el encabezado se quitaron).
   Fase 9: navegación agrupada con secciones, menú móvil (hamburguesa)
   y aria-current en el enlace activo.
   ========================================================================== */

/* ---------------- Estado global ---------------- */
var VISTAS = ['inicio', 'alumnos', 'asistencia', 'observaciones', 'horarios', 'ahora', 'calendario', 'reporte', 'calificaciones', 'tareas', 'examenes', 'planeacion', 'configuracion', 'administrar-alumnos', 'mensajes', 'promocion', 'bovedas-alumnos'];

function escaparHtml(texto) {
  var div = document.createElement('div');
  div.textContent = texto == null ? '' : String(texto);
  return div.innerHTML;
}

/* ---------------- Helpers compartidos ---------------- */

/* Llena un <select> con un placeholder opcional y una lista.
   (Igual que llenarSelect_ en AppCore.js.html.) */
function llenarSelect_(id, items, placeholder, opts) {
  var s = document.getElementById(id);
  if (!s) return null;
  var actual = s.value;
  s.innerHTML = '';
  if (placeholder) {
    var ph = document.createElement('option');
    ph.value = '';
    ph.textContent = placeholder;
    s.appendChild(ph);
  }
  (items || []).forEach(function(it) {
    var o = document.createElement('option');
    if (it && typeof it === 'object') { o.value = it.value; o.textContent = it.text; }
    else { o.value = it; o.textContent = it; }
    s.appendChild(o);
  });
  if (opts && opts.preservar && actual) {
    for (var i = 0; i < s.options.length; i++) {
      if (s.options[i].value === actual) { s.value = actual; break; }
    }
  }
  return s;
}

/* Error con estado + toast (igual que reportarError_ en AppCore.js.html). */
function reportarError_(estadoEl, prefijo, err) {
  var detalle = (err && err.message) ? err.message : String(err);
  if (estadoEl) estadoEl.textContent = prefijo + detalle;
  showToast(prefijo + escaparHtml(detalle), 'error');
}

/* Valida campos obligatorios (igual que faltanCampos_ en AppCore.js.html). */
function faltanCampos_(campos, estadoEl, mensaje) {
  var falta = (campos || []).some(function(c) { return !c; });
  if (!falta) return false;
  if (estadoEl) estadoEl.textContent = mensaje;
  showToast(mensaje, 'error');
  return true;
}

/* ---------------- Sistema de toasts (no bloqueante) ----------------
   showToast(mensaje, tipo, acciones) — igual que en AppCore.js.html. */
function showToast(mensaje, tipo, acciones) {
  var cont = document.getElementById('toast-container');
  if (!cont) return;
  var toast = document.createElement('div');
  toast.className = 'toast toast-' + (tipo || 'info');
  var icono = tipo === 'exito' ? 'bi-check-circle-fill'
    : (tipo === 'error' ? 'bi-x-circle-fill' : 'bi-info-circle-fill');
  var html = '<i class="bi ' + icono + ' toast-icono"></i>'
    + '<div class="toast-mensaje">' + mensaje + '</div>'
    + '<button type="button" class="toast-cerrar" aria-label="Cerrar">&times;</button>';
  toast.innerHTML = html;
  var cerrado = false;
  function cerrar() {
    if (cerrado) return;
    cerrado = true;
    if (toast.parentNode) toast.parentNode.removeChild(toast);
  }
  toast.querySelector('.toast-cerrar').addEventListener('click', cerrar);
  if (acciones && acciones.length) {
    var divAcc = document.createElement('div');
    divAcc.className = 'toast-acciones';
    acciones.forEach(function(acc) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = acc.clase || 'btn-primary';
      b.textContent = acc.texto;
      b.addEventListener('click', function() {
        cerrar();
        if (acc.alClic) acc.alClic();
      });
      divAcc.appendChild(b);
    });
    toast.querySelector('.toast-mensaje').appendChild(divAcc);
    /* Fase 35b (salvaguarda de borrados): un brindis de confirmación
       sin temporizador se queda en pantalla para siempre y su botón
       «Sí, …» sigue siendo clicable minutos después, cuando el
       maestro ya está en otra cosa. A los 30 s se cierra solo: una
       confirmación deliberada se pulsa en segundos y un brindis
       olvidado ya no puede borrar nada. Cerrar no ejecuta nada. */
    setTimeout(cerrar, 30000);
  } else {
    setTimeout(cerrar, 5000);
  }
  cont.appendChild(toast);
}

/* ---------------- Llamadas al servidor PHP ----------------
   apiFetch(endpoint, opts) — sustituye a llamarServidor() de la V 2.x.
   endpoint: 'login' | 'logout' | 'alumnos' | 'inicio' (dentro de api/).
   opts: {method ('GET' por defecto), body (objeto JSON), params (objeto
   de query), boton (se bloquea con "Trabajando..." mientras dura)}.
   Devuelve una Promise con el JSON. Ante un 401 (sesión inválida o
   expirada) se limpia la sesión y se vuelve a la pantalla de login,
   igual que hacía llamarServidor en la V 2.25. */
function apiFetch(endpoint, opts) {
  opts = opts || {};
  var method = (opts.method || 'GET').toUpperCase();
  var url = 'api/' + endpoint + '.php';
  if (opts.params) {
    var qs = Object.keys(opts.params)
      .filter(function(k) { return opts.params[k] !== '' && opts.params[k] != null; })
      .map(function(k) { return encodeURIComponent(k) + '=' + encodeURIComponent(opts.params[k]); })
      .join('&');
    if (qs) url += '?' + qs;
  }
  var boton = opts.boton || null;
  var textoOriginal = null;
  if (boton) {
    textoOriginal = boton.innerHTML;
    boton.disabled = true;
    boton.classList.add('btn-cargando');
    boton.innerHTML = '<i class="bi bi-arrow-repeat spin"></i> Trabajando...';
  }
  function liberar() {
    if (boton) {
      boton.disabled = false;
      boton.classList.remove('btn-cargando');
      boton.innerHTML = textoOriginal;
    }
  }
  var fetchOpts = { method: method, credentials: 'same-origin' };
  if (method !== 'GET' && opts.body) {
    fetchOpts.headers = { 'Content-Type': 'application/json' };
    fetchOpts.body = JSON.stringify(opts.body);
  }
  /* Fase 47b: tiempo límite opcional (opts.timeoutMs). Sin él, una
     petición colgada en el hosting dejaba el botón bloqueado y sin
     ningún aviso (verificación de la Fase 47: marcar realizada sin
     toast de éxito ni de error). Solo lo piden las acciones que lo
     necesitan; el resto sigue igual que siempre. */
  var temporizador = null;
  if (opts.timeoutMs && typeof AbortController !== 'undefined') {
    var controlador = new AbortController();
    fetchOpts.signal = controlador.signal;
    temporizador = setTimeout(function() { controlador.abort(); }, opts.timeoutMs);
  }
  function pararTemporizador() {
    if (temporizador) { clearTimeout(temporizador); temporizador = null; }
  }
  return fetch(url, fetchOpts)
    .then(function(resp) {
      return resp.json().catch(function() {
        throw new Error('El servidor no respondió en formato JSON (HTTP ' + resp.status + ').');
      }).then(function(res) {
        if (!resp.ok || res.ok === false) {
          var err = new Error((res && res.error) || ('Error del servidor (HTTP ' + resp.status + ').'));
          err.status = resp.status;
          /* Fase 17: conservar la respuesta completa en el error, para
             que quien llama pueda leer campos extra (ej. existe_de_baja
             y el alumno en el alta duplicada). No cambia nada para los
             llamadores que solo leen err.message / err.status. */
          err.datos = res;
          throw err;
        }
        return res;
      });
    })
    .catch(function(err) {
      pararTemporizador();
      liberar();
      if (err && err.name === 'AbortError') {
        throw new Error('El servidor tardó demasiado en responder. Revisa tu conexión e inténtalo de nuevo.');
      }
      if (err && err.status === 401) {
        try { sessionStorage.removeItem(SESION_CLAVE); } catch (e) {}
        if (typeof mostrarLogin_ === 'function') mostrarLogin_();
      }
      throw err;
    })
    .then(function(res) { pararTemporizador(); liberar(); return res; });
}

/* ---------------- Navegación por hash (SPA) ---------------- */
/* Fase 35: paginador compartido por Alumnos y Administrar alumnos.
   Dibuja «‹ Anterior | 1 2 … N | Siguiente ›» para una lista ya
   descargada (la paginación es en el cliente, sin tocar endpoints):
   total (filas), pagina (actual, 1-based), porPagina y el nombre de
   la función que cambia de página (p. ej. 'aluIrPagina_'). Si hay una
   sola página, no dibuja nada. */
function paginadorHtml_(total, pagina, porPagina, fnIr) {
  var nPag = Math.max(1, Math.ceil(total / porPagina));
  if (nPag <= 1) return '';
  var h = '<div class="paginador" role="navigation" aria-label="Páginas">';
  h += '<button type="button" class="btn-alumno-sec" onclick="' + fnIr + '(' + (pagina - 1) + ')"' + (pagina <= 1 ? ' disabled' : '') + '>‹ Anterior</button>';
  var nums = [];
  var p;
  for (p = 1; p <= nPag; p++) {
    if (p === 1 || p === nPag || Math.abs(p - pagina) <= 1) nums.push(p);
  }
  var ultimo = 0;
  nums.forEach(function(pg) {
    if (pg - ultimo > 1) h += '<span class="paginador-puntos">…</span>';
    h += '<button type="button" class="paginador-num' + (pg === pagina ? ' paginador-activo' : '') + '" onclick="' + fnIr + '(' + pg + ')">' + pg + '</button>';
    ultimo = pg;
  });
  h += '<button type="button" class="btn-alumno-sec" onclick="' + fnIr + '(' + (pagina + 1) + ')"' + (pagina >= nPag ? ' disabled' : '') + '>Siguiente ›</button>';
  h += '</div>';
  return h;
}

function vistaDesdeHash() {
  var h = (window.location.hash || '').replace('#', '').trim();
  if (VISTAS.indexOf(h) === -1) return 'inicio';
  return h;
}

function mostrarVista(vista) {
  /* Sin sesión no se carga ninguna vista; se muestra el login. */
  if (!sesionActiva_()) { mostrarLogin_(); return; }
  if (VISTAS.indexOf(vista) === -1) vista = 'inicio';
  /* Cargadores al entrar a cada vista (Fase 3: Reportes y Calificaciones). */
  if (vista === 'inicio') { cargarInicio(); }
  if (vista === 'alumnos') { cargarAlumnos(); }
  if (vista === 'asistencia') { cargarAsistencia(); }
  if (vista === 'observaciones') { cargarObservaciones(); }
  if (vista === 'horarios') { cargarHorarios(); }
  if (vista === 'ahora') { cargarAhora(); }
  if (vista === 'calendario') { cargarCalendario(); }
  if (vista === 'reporte') { cargarReporteAlumno(); }
  if (vista === 'calificaciones') { cargarClassroomSync(); }
  if (vista === 'examenes') { cargarExamenes(); }
  if (vista === 'planeacion') { cargarPlaneacion(); }
  if (vista === 'configuracion') { cargarConfiguracion(); }
  /* Fase 22: la vista «Administrar alumnos» (cuentas de acceso de los
     alumnos) tiene su propio cargador; sus funciones vivían antes en
     js/app-configuracion.js y ahora están en
     js/app-administrar-alumnos.js. */
  if (vista === 'administrar-alumnos') { cargarAdministrarAlumnos(); }
  /* Fase 29: la vista «Mensajes» (bandeja del maestro) tiene su
     propio cargador en js/app-mensajes.js. */
  if (vista === 'mensajes') { cargarMensajes(); }
  /* Fase 32: la vista «Promoción» (promoción de ciclo por grupo)
     tiene su propio cargador en js/app-promocion.js. */
  if (vista === 'promocion') { cargarPromocion(); }
  /* Fase 63: bóvedas de alumnos (solo admin josuehl2, con
     reautenticación en el servidor). Al salir se limpian secretos. */
  if (vista === 'bovedas-alumnos' && typeof cargarBovedasAlumnos === 'function') { cargarBovedasAlumnos(); }
  if (vista !== 'bovedas-alumnos' && typeof bovAdmLimpiarSecretos_ === 'function') { bovAdmLimpiarSecretos_(); }
  /* Fase 39: la vista «Tareas» (zona de tareas) tiene su propio
     cargador en js/app-tareas.js. */
  if (vista === 'tareas') { cargarTareas(); }
  /* Mostrar/ocultar vistas y botones de navegación. */
   VISTAS.forEach(function(v) {
     var el = document.getElementById('vista-' + v);
     if (el) el.classList.toggle('vista-activa', v === vista);
     var btn = document.getElementById('nav-btn-' + v);
     if (btn) {
       btn.classList.toggle('nav-activo', v === vista);
       if (v === vista) { btn.setAttribute('aria-current', 'page'); }
       else { btn.removeAttribute('aria-current'); }
     }
   });
  /* Fase 31: breadcrumb de la barra superior («Inicio / …»). */
  var migas = document.getElementById('barra-migas');
  if (migas) {
    var nombres = { inicio: 'Panel Principal', alumnos: 'Alumnos', asistencia: 'Asistencia', observaciones: 'Observaciones', horarios: 'Horarios', ahora: 'Ahora', calendario: 'Calendario', reporte: 'Reportes', calificaciones: 'Calificaciones', tareas: 'Tareas', examenes: 'Exámenes', planeacion: 'Planeación', configuracion: 'Configuración', 'administrar-alumnos': 'Administrar alumnos', mensajes: 'Mensajes', promocion: 'Promoción', 'bovedas-alumnos': 'Bóvedas de alumnos' };
    migas.textContent = 'Inicio / ' + (nombres[vista] || 'Panel Principal');
  }
   /* En móvil, cambiar de vista cierra el panel lateral. */
   cerrarMenu_();
   
  /* Sincronizar el hash si se llamó directamente (sin disparar otro hashchange). */
  if (vistaDesdeHash() !== vista) {
    history.replaceState(null, '', '#' + vista);
  }
  /* Fase 35: la página vuelve arriba al cambiar de vista. Antes la
     posición de desplazamiento de la vista anterior se heredaba y el
     título de la vista nueva quedaba bajo la barra superior fija
     (o la vista se abría a mitad de página, verificado en vivo
     10 dic 2026: Configuración se abría desplazada viniendo de
     Calendario). La página completa es la que desplaza; no hay
     contenedor interno con scroll. */
  window.scrollTo(0, 0);
}

window.addEventListener('hashchange', function() {
  mostrarVista(vistaDesdeHash());
});

   /* Menú móvil (Fase 9): abre/cierra el panel lateral. Sin JS el panel
      queda cerrado; el menú solo se abre con esta clase en <body>. */
   function alternarMenu_() {
     var abierto = document.body.classList.toggle('menu-abierto');
     var btn = document.getElementById('btn-menu');
     if (btn) {
       btn.setAttribute('aria-expanded', abierto ? 'true' : 'false');
       btn.setAttribute('aria-label', abierto ? 'Cerrar menú' : 'Abrir menú');
     }
   }
   function cerrarMenu_() {
     if (!document.body.classList.contains('menu-abierto')) return;
     document.body.classList.remove('menu-abierto');
     var btn = document.getElementById('btn-menu');
     if (btn) {
       btn.setAttribute('aria-expanded', 'false');
       btn.setAttribute('aria-label', 'Abrir menú');
     }
   }
   document.addEventListener('keydown', function(e) {
     if (e.key === 'Escape') cerrarMenu_();
   });
   

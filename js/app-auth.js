/* ==========================================================================
   app-auth.js — Control de acceso, Gestión Escolar V 3.1 (Fase 1; Fase 10)
   Adaptación de AppAuth.js.html (V 2.5, V 2.6, V 2.25) al hosting PHP.

   Cambios frente a Apps Script:
   - El login llama a api/login.php con fetch (en vez de google.script.run).
   - La sesión vive en el servidor (cookie PHP); el frente solo guarda
     usuario/nombre/rol en sessionStorage para mostrarlos. No hay token
     que enviar: la cookie viaja sola con cada llamada (same-origin).
   - No hay logo en la Fase 1 (apiObtenerLogo llega en fases posteriores);
     los <img> del logo quedan ocultos y se muestra el icono.
   Fase 5: el logo se carga de api/logo.php (público, como en Apps
   Script) y se muestra en el login y en el encabezado; si no hay
   logo, quedan ocultos y se muestra el icono.
   Fase 22: la bienvenida tiene el logo grande en su cabecera
   (#login-logo) con su propio icono (#login-badge-icon); las dos
   tarjetas («Profesores» y «Alumnos») llevan solo un icono pequeño
   en su título, no el icono grande.
   Fase 30: la bienvenida pasa a UNA tarjeta centrada con pestañas
   «Alumnos» (activa por defecto) / «Docentes» (loginCambiarTab_);
   las contraseñas del login y del registro llevan una casilla
   «Mostrar contraseña» debajo de cada caja (loginMostrarContrasena_;
   Fase 38; antes un ojo, Fases 30–30e); el foco al mostrar el login
   va al campo de la pestaña activa. Los flujos no cambian: los
   mismos ids, endpoints y manejadores de la Fase 21/21b y la Fase 22.
   - La gestión de usuarios (crear/listar/eliminar) no está en la Fase 1;
     la vista Usuarios llega en una fase posterior. Por eso el menú de
     la Fase 1 solo tiene Inicio y Alumnos.

   Las contraseñas viajan por HTTPS al servidor y allá se comparan como
   hash SHA-256; nunca se guardan en texto plano.
   ========================================================================== */

/* ---------------- Sesión ---------------- */
var SESION_CLAVE = 'gescolar_sesion';

function sesionLeer_() {
  try {
    var raw = sessionStorage.getItem(SESION_CLAVE);
    if (!raw) return null;
    var s = JSON.parse(raw);
    if (!s || !s.usuario || !s.rol) return null;
    return s;
  } catch (e) { return null; }
}

function sesionGuardar_(s) {
  try { sessionStorage.setItem(SESION_CLAVE, JSON.stringify(s)); } catch (e) {}
}

function sesionActiva_() { return !!sesionLeer_(); }

function sesionEsMaster_() {
  var s = sesionLeer_();
  return !!s && s.rol === 'master';
}

/* ---------------- Logo de la escuela (Fase 5; Fase 10, punto 4) ---------------- */
/* Carga el logo de api/logo.php (público) y lo pone en el login y en
   el encabezado. Si no hay logo o falla, quedan ocultos y se muestra
   el icono por defecto. Se llama al mostrar el login y al entrar.
   FASE 10 (BUG): en el encabezado convivían el <img id="app-logo"> y el
   icono por defecto <div class="badge-icon"> (index.php líneas 46-47),
   y el logo quedaba detrás del icono. Ahora, cuando hay logo, el icono
   por defecto SE OCULTA para que el logo se vea solo y al frente; sin
   logo, el icono sigue como estaba. Lo mismo en la bienvenida
   (Fase 22): su icono es el de la cabecera (#login-badge-icon),
   distinto del del menú lateral (#app-badge-icon, Fase 31: el logo y
   la versión subieron al menú lateral y ya no hay encabezado), y se
   oculta solo cuando hay logo en la bienvenida. Cada par imagen/icono
   se maneja por separado. */
function cargarLogo_() {
  fetch('api/logo.php?accion=obtener', { credentials: 'same-origin' })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      var dataUrl = (res && res.dataUrl) ? res.dataUrl : null;
      /* Pares imagen/icono: el de la bienvenida (Fase 22) y el del
         menú lateral (Fase 31). */
      var pares = [
        { img: 'login-logo', icono: '#login-badge-icon' },
        { img: 'app-logo', icono: '#app-badge-icon' }
      ];
      pares.forEach(function(par) {
        var img = document.getElementById(par.img);
        if (!img) return;
        /* El icono por defecto de ese contexto (login o encabezado). */
        var icono = document.querySelector(par.icono);
        if (dataUrl) {
          img.src = dataUrl;
          img.style.display = '';
          /* Hay logo: el icono por defecto se oculta, el logo queda solo. */
          if (icono) icono.style.display = 'none';
        } else {
          img.removeAttribute('src');
          img.style.display = 'none';
          /* Sin logo: el icono por defecto sigue como estaba. */
          if (icono) icono.style.display = '';
        }
      });
      /* Fase 21: el logo también se ve en las pantallas del alumno
         (registro y panel; la entrada vive en la bienvenida, Fase 22).
         Cada pantalla tiene su propio <img class="alumno-logo-img"> y
         su propio icono; se maneja cada par por separado, buscando el
         icono dentro de la misma tarjeta. */
      var imgsAlumno = (typeof document.querySelectorAll === 'function')
        ? document.querySelectorAll('.alumno-logo-img') : [];
      for (var k = 0; k < imgsAlumno.length; k++) {
        var imgA = imgsAlumno[k];
        var iconoA = null;
        try {
          var cardA = imgA.parentNode;
          iconoA = (cardA && cardA.querySelector) ? cardA.querySelector('.badge-icon') : null;
        } catch (e) {}
        if (dataUrl) {
          imgA.src = dataUrl;
          imgA.style.display = '';
          if (iconoA) iconoA.style.display = 'none';
        } else {
          imgA.removeAttribute('src');
          imgA.style.display = 'none';
          if (iconoA) iconoA.style.display = '';
        }
      }
    })
    .catch(function() {});
}

/* ---------------- Mostrar login / app ---------------- */
/* Fase 21: las pantallas del alumno también se ocultan al mostrar el
   login de maestros o la app. (Fase 22: la entrada del alumno vive en
   la bienvenida, así que ya no hay pantalla «pantalla-alumno-login».) */
function aluOcultarPantallas_() {
  ['pantalla-alumno-registro', 'pantalla-alumno'].forEach(function(id) {
    var el = document.getElementById(id);
    if (el) el.style.display = 'none';
  });
}

function mostrarLogin_() {
  var login = document.getElementById('pantalla-login');
  var app = document.querySelector('.app');
  if (login) login.style.display = '';
  if (app) app.style.display = 'none';
  aluOcultarPantallas_();
  /* Fase 30: el foco va al primer campo de la pestaña activa
     (Alumnos por defecto; Docentes si esa pestaña está visible). */
  var panM = document.getElementById('login-panel-maestro');
  var campo = (panM && panM.style.display !== 'none')
    ? document.getElementById('loginUsuario')
    : document.getElementById('alu-login-identificador');
  if (campo) campo.focus();
  cargarLogo_();
}

/* ---------------- Pestañas Alumnos / Docentes (Fase 30) ---------------- */
/* La bienvenida es UNA tarjeta con dos pestañas (la de Alumnos activa
   por defecto, como en la imagen de referencia). Cambiar de pestaña
   solo muestra/oculta los paneles y marca la pestaña activa; los
   formularios, los ids y los manejadores no cambian. */
function loginCambiarTab_(cual) {
  var esAlumno = cual !== 'maestro';
  var tabA = document.getElementById('login-tab-alumno');
  var tabM = document.getElementById('login-tab-maestro');
  var panA = document.getElementById('login-panel-alumno');
  var panM = document.getElementById('login-panel-maestro');
  if (tabA) {
    tabA.classList.toggle('activo', esAlumno);
    tabA.setAttribute('aria-selected', esAlumno ? 'true' : 'false');
  }
  if (tabM) {
    tabM.classList.toggle('activo', !esAlumno);
    tabM.setAttribute('aria-selected', !esAlumno ? 'true' : 'false');
  }
  if (panA) panA.style.display = esAlumno ? '' : 'none';
  if (panM) panM.style.display = esAlumno ? 'none' : '';
}

/* ---------------- Ver / ocultar la contraseña (Fase 38) ---------------- */
/* La casilla «Mostrar contraseña» debajo de cada campo de contraseña
   (login de maestro, login de alumno y los DOS del registro) cambia
   el tipo del campo entre password y text. Fase 38: sustituye al ojo
   de las Fases 30–30e, que estorbaba al hacer clic en la caja; la
   casilla vive DEBAJO del campo y no se superpone a nada, así que no
   roba el foco ni intercepta clics. El valor de la contraseña no se
   toca; la casilla no envía nada. */
function loginMostrarContrasena_(check, inputId) {
  var input = document.getElementById(inputId);
  if (!input) return;
  input.type = (check && check.checked) ? 'text' : 'password';
}

/* ---------------- Nombre y rol reales de la sesión (Fase 31) ----------------
   El saludo y el perfil muestran el nombre y el rol REALES de la
   sesión, nunca «Master». El nombre guardado del usuario master es
   «Master» (no es un nombre real), así que para él se muestra el rol
   «Administrador»; para los demás, el nombre guardado tal cual
   (josuehl2: «Josué Hernández loyo»). No se hardcodea ningún nombre. */
function sesionNombreMostrar_(s) {
  var nombre = s ? String(s.nombre || '').trim() : '';
  if (!nombre || /^master$/i.test(nombre)) return 'Administrador';
  return nombre;
}
function sesionRolMostrar_(s) {
  return (s && s.rol === 'master') ? 'Administrador' : 'Docente';
}

/* Fecha de hoy («Miércoles, 9 de diciembre de 2026») para la barra
   superior (Fase 31). cargarInicio la sobrescribe con la fecha del
   servidor; esto solo cubre la entrada directa a otra vista. */
function sesionFechaBarra_() {
  var el = document.getElementById('barra-fecha');
  if (!el) return;
  var DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
  var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
  var h = new Date();
  el.textContent = DIAS[h.getDay()] + ', ' + h.getDate() + ' de ' + MESES[h.getMonth()] + ' de ' + h.getFullYear();
}

function mostrarApp_() {
  var login = document.getElementById('pantalla-login');
  var app = document.querySelector('.app');
  if (login) login.style.display = 'none';
  if (app) app.style.display = '';
  aluOcultarPantallas_();
  var s = sesionLeer_();
  /* Fase 49: si el servidor trae marca de vista previa (recarga a
     mitad de la previsualización), se vuelve a ella con su banda. */
  if (typeof aluRevisarVistaPrevia_ === 'function') aluRevisarVistaPrevia_();
  /* Fase 31: nombre y rol reales en el perfil de la barra superior
     (antes: «Hola, Master»). */
  var nombre = document.getElementById('sesion-nombre');
  if (nombre) nombre.textContent = s ? sesionNombreMostrar_(s) : '';
  var rol = document.getElementById('sesion-rol');
  if (rol) rol.textContent = s ? sesionRolMostrar_(s) : '';
  sesionFechaBarra_();
  /* Fase 31: buscador rápido de alumnos (Ctrl+K). */
  if (typeof busquedaInit_ === 'function') busquedaInit_();
  /* Fase 28: foto del maestro en la barra superior (o sus iniciales
     si no tiene foto). */
  sesionCargarFoto_();
  /* Fase 29: campana de notificaciones del maestro (js/app-mensajes.js):
     mensajes sin leer y avisos de los urgentes de Gemini. */
  if (typeof msgMaeActualizarCampana_ === 'function') msgMaeActualizarCampana_();
  /* Fase 5: logo en el menú lateral (Fase 31: ya no hay encabezado). */
  cargarLogo_();
  /* V 3.0 Fase 1: reloj del encabezado — ELIMINADO en la Fase 31 (un
     solo reloj, de 24 h, en el bloque de clase de Inicio). La función
     relIniciarEncabezado_() sigue en js/app-reloj.js pero ya no se
     llama; tampoco se llama a relAplicarConfig_() desde Configuración
     (su tarjeta se quitó). */
}

/* ---------------- Foto del maestro en la barra de estado (Fase 28) ----------------
   La foto es opcional: si no hay foto, se ven las iniciales del
   maestro. Se pide a api/usuarios.php (mi_perfil) al entrar a la app
   y cada vez que el maestro cambia su foto en Configuración. Si la
   llamada falla, la barra sigue igual (sin foto): no rompe nada. */
function sesionCargarFoto_() {
  var img = document.getElementById('sesion-foto');
  var ini = document.getElementById('sesion-iniciales');
  if (!img && !ini) return;
  apiFetch('usuarios', { params: { accion: 'mi_perfil' } })
    .then(function(res) {
      var u = res.usuario || {};
      var partes = String(u.nombre || '').split(/\s+/).filter(function(p) { return p !== ''; });
      var iniciales = '';
      if (partes.length) iniciales += partes[0].charAt(0);
      if (partes.length > 1) iniciales += partes[1].charAt(0);
      if (ini) ini.textContent = iniciales.toUpperCase() || '?';
      if (u.foto) {
        if (img) { img.src = u.foto; img.style.display = ''; }
        if (ini) ini.style.display = 'none';
      } else {
        if (img) { img.removeAttribute('src'); img.style.display = 'none'; }
        if (ini) ini.style.display = '';
      }
    })
    .catch(function() {});
}

/* La foto no cargó (se borró): volver a las iniciales sin dejar el
   icono de imagen rota. */
function sesionFotoError_(img) {
  if (img) { img.removeAttribute('src'); img.style.display = 'none'; }
  var ini = document.getElementById('sesion-iniciales');
  if (ini) ini.style.display = '';
}

/* ---------------- Login ---------------- */
function intentarLogin() {
  var u = document.getElementById('loginUsuario');
  var p = document.getElementById('loginContrasena');
  var estado = document.getElementById('login-estado');
  var usuario = u ? u.value.trim() : '';
  var contrasena = p ? p.value : '';
  if (faltanCampos_([usuario, contrasena], estado, 'Escribe tu usuario y tu contraseña.')) return;
  if (estado) estado.textContent = '';
  apiFetch('login', { method: 'POST', body: { usuario: usuario, contrasena: contrasena }, boton: document.getElementById('btn-login') })
    .then(function(res) {
      /* Guardar usuario/nombre/rol (sin token: la sesión es la cookie PHP). */
      sesionGuardar_({ usuario: res.usuario, nombre: res.nombre, rol: res.rol });
      if (p) p.value = '';
      mostrarApp_();
      mostrarVista(vistaDesdeHash());
      /* Fase 31: el saludo usa el nombre real (nunca «Master»). */
      showToast('Bienvenido, ' + escaparHtml(sesionNombreMostrar_({ nombre: res.nombre, rol: res.rol })) + '.', 'exito');
    })
    .catch(function() {
      if (p) { p.value = ''; p.focus(); }
      if (estado) estado.textContent = 'Usuario o contraseña incorrectos.';
      showToast('Usuario o contraseña incorrectos.', 'error');
    });
}

function cerrarSesion() {
  /* Invalidar la sesión en el servidor antes de limpiar la local.
     Aunque la llamada falle, la sesión local se limpia igual. */
  try { apiFetch('logout', { method: 'POST' }).catch(function() {}); } catch (e) {}
  try { sessionStorage.removeItem(SESION_CLAVE); } catch (e) {}
  var p = document.getElementById('loginContrasena');
  if (p) p.value = '';
  mostrarLogin_();
}

/* Enter en el login envía el formulario. */
function loginEnter(e) {
  if (e && e.key === 'Enter') intentarLogin();
}

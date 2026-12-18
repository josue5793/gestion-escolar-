/* ==========================================================================
   app-alumno.js — Espacio del alumno, Gestión Escolar V 3.1 (Fase 21;
   Fase 22: la entrada del alumno vive en la tarjeta «Alumnos» de la
   bienvenida, ya no es una pantalla aparte)
   Registro y entrada de los alumnos, panel simplificado y auto-registro
   de asistencia con un botón grande. Fase 24: el panel también tiene
   su calendario escolar (solo lectura), que se abre a demanda con el
   botón «Mi calendario»: Básica para Primaria y Secundaria, DGB para
   Bachillerato. Fase 24b: las fechas clave ya no son un <details> al
   final de la sección (quedaba fuera de la pantalla y el toque no
   llegaba) sino un botón arriba de la rejilla; al cambiar de mes el
   día seleccionado se mueve al mes nuevo para que el encabezado del
   detalle no quede del mes anterior. Fase 25: el panel es una consola
   para niños con la organización del maestro en pequeño (menú con
   Inicio, Mi calendario y Compañeros de clase); el menú «Mi
   calendario» abre su sección y carga el calendario la primera vez
   (ya no hay botón dentro de la sección), y «Compañeros de clase»
   muestra a los compañeros de su grupo, solo con su nombre.

   El alumno se registra con su correo y una contraseña, elige su grado
   y su nombre del roster; su registro queda PENDIENTE hasta que el
   maestro lo aprueba («Administrar alumnos»). El panel
   del alumno es amable: logo de la escuela bien visible, su nombre, su
   clase de hoy y UN SOLO botón grande «Registrar mi asistencia».
   Fase 25: el panel es una consola para niños con menú (Inicio, Mi
   calendario y Compañeros de clase), casi igual en organización a la
   del maestro pero en pequeño; «Mis archivos» (nube de Drive) llega
   en la Fase 26 y se añade al menú. Fase 26: «Mis archivos» es la
   pequeña nube del alumno en Drive (carpeta privada «Archivos
   alumnos» / nivel / grado / «Apellidos Nombre»): subir, ver,
   descargar y eliminar SOLO sus archivos, con el alumno_id siempre
   de la sesión, nunca de un parámetro del cliente. Fase 28: rediseño
   estilo portal (imagen de referencia «CEV • Portal de Alumnos»):
   barra lateral con el logo, el menú (Inicio, Mi calendario,
   Asistencia, Compañeros de clase, Mis archivos) y la tarjeta del
   usuario con su foto al pie; barra superior con saludo, fecha y
   periodo; Inicio con tarjetas de datos reales («Mi clase de hoy»
   con el botón de asistencia, «Estado de asistencia», «Horario del
   día», «Archivos recientes» y «Compañeros de grupo»); sección
   «Asistencia» con su historial, solo lectura. FOTO DE PERFIL
   (decisión de Josué 9 dic 2026): opcional, con avatar de iniciales
   si no hay foto; el alumno la sube desde su panel y el maestro
   desde Administrar alumnos. La foto se ve solo por
   api/foto-perfil.php (con sesión y control de acceso): nunca por su
   ruta directa ni con vínculo público.

   La sesión del alumno vive en sessionStorage con su propia clave
   (gescolar_sesion_alumno) y en el servidor con claves propias
   (alumno_*): nunca toca la sesión del maestro. Las llamadas usan
   aluFetch_(), que NO redirige al login de maestros ante un 401 (a
   diferencia de apiFetch): si la sesión del alumno caducó, se vuelve
   a la pantalla de entrada del alumno.

   La lista de nombres del roster solo se pide después de elegir nivel
   y grado (acción `roster` de api/cuentas-alumno.php): el roster
   completo nunca se expone en una página pública.

   Fase 43: dashboards de Inicio por nivel (Primaria infantil y
   Secundaria moderna; Bachillerato usa el de Secundaria). Este
   archivo solo pone/quita el atributo data-nivel en
   #alu-seccion-inicio según el nivel de la sesión
   (aluAplicarNivelPanel_); todo el aspecto vive en styles.css
   acotado a esos selectores y los datos/funciones no cambian.
   Fase 45: tarjeta «Mis tareas de Classroom» en el Inicio, solo
   Secundaria/Bachillerato y solo si el grupo tiene curso mapeado
   (api/classroom-alumno.php, solo lectura con caché y fail-open:
   si algo falla, la tarjeta no aparece y el Inicio carga igual).
   Fase 49: vista previa «Ver como alumno» para el maestro: botón
   en Alumnos, banda permanente de solo lectura y salida que
   regresa a #alumnos sin cerrar la sesión docente. El bloqueo de
   escritura es del servidor; aquí solo se pinta la banda.
   ========================================================================== */

/* ---------------- Sesión del alumno ---------------- */
var ALU_SESION_CLAVE = 'gescolar_sesion_alumno';

function aluSesionLeer_() {
  try {
    var raw = sessionStorage.getItem(ALU_SESION_CLAVE);
    if (!raw) return null;
    var s = JSON.parse(raw);
    if (!s || !s.nombre) return null;
    return s;
  } catch (e) { return null; }
}

function aluSesionGuardar_(s) {
  try { sessionStorage.setItem(ALU_SESION_CLAVE, JSON.stringify(s)); } catch (e) {}
  /* Fase 43: el data-nivel del Inicio sigue a la sesión guardada
     (entrar y `hoy` guardan aquí el nivel real del servidor). */
  aluAplicarNivelPanel_(s ? s.nivel : '');
}

function aluSesionLimpiar_() {
  try { sessionStorage.removeItem(ALU_SESION_CLAVE); } catch (e) {}
  /* Fase 43: sin sesión no hay data-nivel (el siguiente alumno
     que entre en esta pestaña pone el suyo al entrar). */
  aluAplicarNivelPanel_('');
}

/* Fase 43: tema del Inicio por nivel. Pone data-nivel en
   #alu-seccion-inicio según el nivel de la sesión (lo manda el
   servidor en `entrar` y en `hoy`; se compara sin mayúsculas ni
   acentos por si el dato trae variantes): Primaria lleva el tema
   infantil («primaria») y Secundaria el moderno («secundaria»).
   Bachillerato usa el tema de Secundaria (adolescentes; no hay un
   tercer tema). Sin nivel conocido se quita el atributo y el
   Inicio se ve como siempre. TODO el CSS de ambos temas cuelga de
   #alu-seccion-inicio[data-nivel="..."] en styles.css; el HTML, los
   ids, los onclick y los datos no cambian. */
/* ---------------- Vista previa «Ver como alumno» (Fase 49) ----------------
   El maestro abre el panel de un alumno tal como lo ve él, en solo
   lectura REAL: la marca vive en la sesión docente del servidor
   (vista_previa_entrar) y todos los endpoints del alumno bloquean
   la escritura con «Vista previa: no se puede…». Aquí solo se
   pinta la banda permanente y se entra/sale. No se crea sesión de
   alumno ni se tocan contraseñas; al salir se regresa a #alumnos
   con la sesión docente intacta. */
var aluVistaPrevia_ = null;

function aluPintarVistaPrevia_() {
  var banda = document.getElementById('alu-vista-previa-banda');
  var texto = document.getElementById('alu-vista-previa-nombre');
  if (!banda) return;
  if (aluVistaPrevia_) {
    if (texto) {
      texto.textContent = 'Estás viendo como '
        + (aluVistaPrevia_.nombre_mostrar || aluVistaPrevia_.nombre || 'alumno')
        + ' · Solo lectura'
        + (aluVistaPrevia_.activo === false ? ' · Alumno dado de baja' : '');
    }
    banda.style.display = '';
  } else {
    banda.style.display = 'none';
  }
}

/* Botón por fila en la vista Alumnos (índice original en
   aluAlumnos_, como los demás botones de la fila). */
function aluVerComoAlumno_(indice, boton) {
  var a = (typeof aluAlumnos_ !== 'undefined') ? aluAlumnos_[indice] : null;
  if (!a || !a.id) return;
  apiFetch('cuentas-alumno', {
    params: { accion: 'vista_previa_entrar' },
    method: 'POST',
    body: { alumno_id: a.id },
    boton: boton || null
  }).then(function(res) {
    aluVistaPrevia_ = res;
    aluSesionGuardar_({ nombre: res.nombre, nivel: res.nivel, grado: res.grado, vista_previa: true });
    aluPintarVistaPrevia_();
    aluMostrarPanel_();
    showToast('Vista previa de ' + escaparHtml(res.nombre_mostrar || res.nombre) + ' · Solo lectura', 'info');
  }).catch(function(err) {
    showToast(err.message, 'error');
  });
}

function aluSalirVistaPrevia_() {
  apiFetch('cuentas-alumno', {
    params: { accion: 'vista_previa_salir' },
    method: 'POST'
  }).catch(function() {}).then(function() {
    aluVistaPrevia_ = null;
    aluPintarVistaPrevia_();
    aluSesionLimpiar_();
    aluCompCargado_ = false;
    aluClassroomCargado_ = false;
    var tarjetaCl = document.getElementById('alu-tarjeta-classroom');
    if (tarjetaCl) tarjetaCl.style.display = 'none';
    if (typeof msgAluReiniciar_ === 'function') msgAluReiniciar_();
    if (typeof mostrarApp_ === 'function') mostrarApp_();
    if (typeof mostrarVista === 'function') mostrarVista('alumnos');
  });
}

/* Al recargar la página con la marca puesta en el servidor, se
   vuelve a la vista previa con su banda (nunca queda una marca
   invisible bloqueando escrituras). La llama mostrarApp_(). */
function aluRevisarVistaPrevia_() {
  if (aluVistaPrevia_) return;
  apiFetch('cuentas-alumno', { params: { accion: 'vista_previa_estado' } })
    .then(function(res) {
      if (!res || !res.vista_previa) return;
      aluVistaPrevia_ = res;
      aluSesionGuardar_({ nombre: res.nombre, nivel: res.nivel, grado: res.grado, vista_previa: true });
      aluPintarVistaPrevia_();
      aluMostrarPanel_();
    })
    .catch(function() {});
}

function aluAplicarNivelPanel_(nivel) {
  var seccion = document.getElementById('alu-seccion-inicio');
  if (!seccion) return;
  var n = String(nivel || '').toLowerCase()
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
  if (n === 'primaria') seccion.setAttribute('data-nivel', 'primaria');
  else if (n === 'secundaria' || n === 'bachillerato') seccion.setAttribute('data-nivel', 'secundaria');
  else seccion.removeAttribute('data-nivel');
}

/* ---------------- Llamadas al servidor (solo alumnos) ----------------
   Igual que apiFetch pero sin redirigir al login de maestros ante un
   401: el error se devuelve tal cual para que la pantalla del alumno
   lo muestre con su propio mensaje. */
function aluFetch_(accion, opts) {
  opts = opts || {};
  var method = (opts.method || 'GET').toUpperCase();
  /* Fase 26: el endpoint propio de cada llamada. Por defecto, las
     cuentas (registro, entrada, asistencia, compañeros); «Mis
     archivos» pasa api/archivos-alumno.php. */
  var url = (opts.endpoint || 'api/cuentas-alumno.php') + '?accion=' + encodeURIComponent(accion);
  if (opts.params) {
    var qs = Object.keys(opts.params)
      .filter(function(k) { return opts.params[k] !== '' && opts.params[k] != null; })
      .map(function(k) { return encodeURIComponent(k) + '=' + encodeURIComponent(opts.params[k]); })
      .join('&');
    if (qs) url += '&' + qs;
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
  return fetch(url, fetchOpts)
    .then(function(resp) {
      return resp.json().catch(function() {
        throw new Error('El servidor no respondió en formato JSON (HTTP ' + resp.status + ').');
      }).then(function(res) {
        if (!resp.ok || res.ok === false) {
          var err = new Error((res && res.error) || ('Error del servidor (HTTP ' + resp.status + ').'));
          err.status = resp.status;
          err.datos = res;
          throw err;
        }
        return res;
      });
    })
    .catch(function(err) { liberar(); throw err; })
    .then(function(res) { liberar(); return res; });
}

/* ---------------- Pantallas ----------------
   Pantallas: #pantalla-login (bienvenida Fase 22: dos tarjetas,
   «Profesores» y «Alumnos»; la entrada del alumno vive dentro de la
   tarjeta «Alumnos», ya no es una pantalla aparte),
   #pantalla-alumno-registro y #pantalla-alumno (panel). Solo una se
   ve a la vez; la app de maestros (.app) queda oculta en todas las
   del alumno. */
var ALU_PANTALLAS = ['pantalla-login', 'pantalla-alumno-registro', 'pantalla-alumno'];

function aluMostrar_(id) {
  ALU_PANTALLAS.forEach(function(pid) {
    var el = document.getElementById(pid);
    if (el) el.style.display = (pid === id) ? '' : 'none';
  });
  var app = document.querySelector('.app');
  if (app) app.style.display = 'none';
  /* El logo también se ve en las pantallas del alumno y en la
     bienvenida (Fase 22: el logo grande está en la cabecera). */
  if (typeof cargarLogo_ === 'function') cargarLogo_();
}

/* Fase 22: la entrada del alumno ya no es una pantalla aparte; vive
   en la tarjeta «Alumnos» de la bienvenida (#pantalla-login). */
function aluIrLoginAlumno() {
  var estado = document.getElementById('alu-login-estado');
  if (estado) estado.textContent = '';
  aluMostrar_('pantalla-login');
  var i = document.getElementById('alu-login-identificador');
  if (i) i.focus();
}

function aluIrRegistro() {
  var estado = document.getElementById('alu-reg-estado');
  if (estado) estado.textContent = '';
  aluMostrar_('pantalla-alumno-registro');
  aluCargarFiltrosRegistro_();
  var c = document.getElementById('alu-reg-correo');
  if (c) c.focus();
}

function aluVolverMaestro() {
  aluMostrar_('pantalla-login');
  if (typeof mostrarLogin_ === 'function') mostrarLogin_();
}

/* Enter en el login del alumno envía el formulario. */
function aluEntrarEnter(e) {
  if (e && e.key === 'Enter') aluEntrar();
}

/* ---------------- Registro ----------------
   Nivel → grado (filtrado por nivel, patrón Fase 16b: al cambiar el
   nivel el grado se vacía de inmediato) → nombre del roster. */
function aluCargarFiltrosRegistro_() {
  var selNivel = document.getElementById('alu-reg-nivel');
  var selGrado = document.getElementById('alu-reg-grado');
  var selNombre = document.getElementById('alu-reg-nombre');
  if (selNivel && !selNivel.options.length) {
    llenarSelect_('alu-reg-nivel', [], 'Elige tu nivel');
  }
  if (selGrado) llenarSelect_('alu-reg-grado', [], 'Elige tu nivel primero');
  if (selNombre) llenarSelect_('alu-reg-nombre', [], 'Elige tu nivel y tu grado primero');
  aluFetch_('roster', {})
    .then(function(res) {
      llenarSelect_('alu-reg-nivel', (res.filtros || {}).niveles || [], 'Elige tu nivel');
    })
    .catch(function() {});
}

function aluAlCambiarNivelRegistro() {
  var selNivel = document.getElementById('alu-reg-nivel');
  var selNombre = document.getElementById('alu-reg-nombre');
  /* Vaciar el grado de inmediato (patrón Fase 16b). */
  llenarSelect_('alu-reg-grado', [], 'Cargando…');
  if (selNombre) llenarSelect_('alu-reg-nombre', [], 'Elige tu nivel y tu grado primero');
  var nivel = selNivel ? selNivel.value : '';
  if (!nivel) {
    llenarSelect_('alu-reg-grado', [], 'Elige tu nivel primero');
    return;
  }
  aluFetch_('roster', { params: { nivel: nivel } })
    .then(function(res) {
      llenarSelect_('alu-reg-grado', (res.filtros || {}).grados || [], 'Elige tu grado');
    })
    .catch(function() {
      llenarSelect_('alu-reg-grado', [], 'No se pudo cargar. Elige tu nivel de nuevo.');
    });
}

function aluAlCambiarGradoRegistro() {
  var selNivel = document.getElementById('alu-reg-nivel');
  var selGrado = document.getElementById('alu-reg-grado');
  var selNombre = document.getElementById('alu-reg-nombre');
  if (selNombre) llenarSelect_('alu-reg-nombre', [], 'Cargando…');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  if (!nivel || !grado) {
    if (selNombre) llenarSelect_('alu-reg-nombre', [], 'Elige tu nivel y tu grado primero');
    return;
  }
  aluFetch_('roster', { params: { nivel: nivel, grado: grado } })
    .then(function(res) {
      var items = (res.alumnos || []).map(function(a) {
        return { value: String(a.id), text: a.apellidos + ' ' + a.nombre };
      });
      llenarSelect_('alu-reg-nombre', items, 'Busca tu nombre');
      if (!items.length && selNombre) {
        llenarSelect_('alu-reg-nombre', [], 'No hay alumnos en ese grupo');
      }
    })
    .catch(function() {
      if (selNombre) llenarSelect_('alu-reg-nombre', [], 'No se pudo cargar. Elige tu grado de nuevo.');
    });
}

/* Envía el registro: queda PENDIENTE hasta que el maestro lo aprueba. */
function aluRegistrar(boton) {
  var estado = document.getElementById('alu-reg-estado');
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }
  var correo = val('alu-reg-correo');
  var contrasena = (document.getElementById('alu-reg-contrasena') || {}).value || '';
  var confirmar = (document.getElementById('alu-reg-confirmar') || {}).value || '';
  var alumnoId = val('alu-reg-nombre');
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  if (!correo || !contrasena || !confirmar || !alumnoId) {
    error('Faltan datos: escribe tu correo, tu contraseña (dos veces) y elige tu nombre.');
    return;
  }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
    error('Ese correo no se ve válido. Revísalo.');
    return;
  }
  if (contrasena.length < 6) {
    error('La contraseña debe tener al menos 6 caracteres.');
    return;
  }
  if (contrasena !== confirmar) {
    error('La contraseña y su confirmación no coinciden.');
    return;
  }
  if (estado) estado.textContent = '';
  aluFetch_('registrar', {
    method: 'POST',
    body: { correo: correo, contrasena: contrasena, confirmar: confirmar, alumno_id: Number(alumnoId) },
    boton: boton
  })
    .then(function(res) {
      showToast('Registro enviado. Pídele a tu maestro que lo apruebe para poder entrar.', 'exito');
      aluIrLoginAlumno();
      var e2 = document.getElementById('alu-login-estado');
      if (e2) e2.textContent = 'Tu registro quedó pendiente. Pídele a tu maestro que lo apruebe para poder entrar.';
    })
    .catch(function(err) {
      if (estado) estado.textContent = err.message;
      showToast(err.message, 'error');
    });
}

/* ---------------- Entrada del alumno ---------------- */
function aluEntrar(boton) {
  var estado = document.getElementById('alu-login-estado');
  var identificador = (document.getElementById('alu-login-identificador') || {}).value || '';
  identificador = identificador.trim();
  var contrasena = (document.getElementById('alu-login-contrasena') || {}).value || '';
  if (faltanCampos_([identificador, contrasena], estado, 'Escribe tu correo o usuario y tu contraseña.')) return;
  if (estado) estado.textContent = '';
  aluFetch_('entrar', {
    method: 'POST',
    body: { identificador: identificador, contrasena: contrasena },
    boton: boton || document.getElementById('alu-btn-entrar')
  })
    .then(function(res) {
      aluVistaPrevia_ = null;
      aluPintarVistaPrevia_();
      aluSesionGuardar_({ nombre: res.nombre, nivel: res.nivel, grado: res.grado, vista_previa: false });
      var p = document.getElementById('alu-login-contrasena');
      if (p) p.value = '';
      aluMostrarPanel_();
      /* Fase 37: el saludo usa el nombre + apellidos del servidor
         (nombre_mostrar); si no viene, se usa el nombre de siempre. */
      showToast('¡Hola, ' + escaparHtml(res.nombre_mostrar || res.nombre) + '!', 'exito');
    })
    .catch(function(err) {
      var p = document.getElementById('alu-login-contrasena');
      if (p) { p.value = ''; p.focus(); }
      if (estado) estado.textContent = err.message;
      showToast(err.message, 'error');
    });
}

/* ---------------- Panel del alumno ---------------- */
function aluMostrarPanel_() {
  /* Fase 43: al restaurar la sesión guardada (recarga de página) el
     data-nivel se reaplica desde la sesión; al entrar de nuevo lo
     pone aluSesionGuardar_ con el nivel del servidor. */
  var ses43 = aluSesionLeer_();
  aluAplicarNivelPanel_(ses43 ? ses43.nivel : '');
  /* Fase 49: la banda de solo lectura acompaña todo el panel. */
  aluPintarVistaPrevia_();
  aluMostrar_('pantalla-alumno');
  aluResumenCargado_ = false;
  aluHorarioCargado_ = false;
  aluRecientesCargado_ = false;
  aluAsisCargado_ = false;
  /* Fase 29b: también se reinicia Compañeros (aluCompCargado_) y las
     listas de Mensajes (msgAluReiniciar_ en app-mensajes.js): salir
     NO recarga la página, así que sin esto el siguiente alumno que
     entraba en la misma pestaña veía los compañeros del anterior. */
  aluCompCargado_ = false;
  /* Fase 45: la tarjeta de Classroom también se reinicia y se
     oculta: el siguiente alumno en esta pestaña no debe ver las
     tareas del grupo anterior ni un instante. */
  aluClassroomCargado_ = false;
  var tarjetaCl = document.getElementById('alu-tarjeta-classroom');
  if (tarjetaCl) tarjetaCl.style.display = 'none';
  if (typeof msgAluReiniciar_ === 'function') msgAluReiniciar_();
  /* Fase 63: menú/tarjeta de bóveda según nivel y vista previa. */
  if (typeof bovAjustarVisibilidadAlumno_ === 'function') bovAjustarVisibilidadAlumno_();
  aluIrSeccion_('inicio');
  aluCargarHoy_();
  /* Fase 29: campana de notificaciones del alumno (js/app-mensajes.js). */
  if (typeof msgAluActualizarCampana_ === 'function') msgAluActualizarCampana_();
}

/* Fecha larga en español para la barra superior («Miércoles, 9 de
   Diciembre de 2026»), como la imagen de referencia del portal. */
var ALU_DIAS_SEM = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
function aluFechaLarga_() {
  var hoy = new Date();
  return ALU_DIAS_SEM[hoy.getDay()] + ', ' + hoy.getDate() + ' de '
    + ALU_CAL_MESES[hoy.getMonth()] + ' de ' + hoy.getFullYear();
}

function aluCargarHoy_() {
  var nombreEl = document.getElementById('alu-panel-nombre');
  var claseEl = document.getElementById('alu-panel-clase');
  var boton = document.getElementById('alu-panel-boton');
  var estado = document.getElementById('alu-panel-estado');
  if (claseEl) claseEl.innerHTML = '<p class="desc">Cargando tu clase de hoy…</p>';
  if (boton) boton.disabled = true;
  if (estado) estado.textContent = '';
  aluFetch_('hoy', {})
    .then(function(res) {
      aluSesionGuardar_({ nombre: res.nombre, nivel: res.nivel, grado: res.grado, vista_previa: !!res.vista_previa });
      if (res.vista_previa && !aluVistaPrevia_) {
        aluVistaPrevia_ = { nombre: res.nombre, nombre_mostrar: res.nombre_mostrar, nivel: res.nivel, grado: res.grado, activo: true };
        aluPintarVistaPrevia_();
      }
      /* Fase 37: el saludo y la tarjeta usan el nombre + apellidos
         del servidor (nombre_mostrar), nunca el nombre de la sesión
         («Apellidos Nombre») partido en el frente. */
      var saludo = res.nombre_mostrar || res.nombre;
      if (nombreEl) nombreEl.textContent = '¡Hola, ' + saludo + '!';
      /* Fase 28: barra superior (fecha y periodo) y tarjeta del
         usuario (nombre, grupo y foto). */
      var fechaEl = document.getElementById('alu-top-fecha');
      if (fechaEl) fechaEl.textContent = aluFechaLarga_();
      var perEl = document.getElementById('alu-top-periodo');
      if (perEl) perEl.textContent = res.periodo || '';
      var uNombre = document.getElementById('alu-usuario-nombre');
      if (uNombre) uNombre.textContent = saludo;
      var uGrupo = document.getElementById('alu-usuario-grupo');
      if (uGrupo) uGrupo.textContent = res.nivel + ' · ' + res.grado;
      aluPonerFoto_(res.foto || null, res.nombre, res.nombre_pila, res.apellidos_pila);
      aluRenderPanel_(res);
      /* Fase 28: las tarjetas de Inicio se cargan con el panel (una
         sola vez por entrada). */
      aluCargarInicio_();
    })
    .catch(function(err) {
      if (err && err.status === 401) {
        aluSesionLimpiar_();
        aluIrLoginAlumno();
        var e2 = document.getElementById('alu-login-estado');
        if (e2) e2.textContent = 'Tu sesión terminó. Entra de nuevo.';
        return;
      }
      if (claseEl) claseEl.innerHTML = '<p class="desc">No se pudo cargar tu clase de hoy: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Tarjetas de Inicio (Fase 28): resumen de asistencia, horario del
   día, archivos recientes y compañeros. Cada una carga una sola vez
   por entrada al panel; si una falla, su tarjeta lo dice sin romper
   las demás. */
function aluCargarInicio_() {
  if (!aluResumenCargado_) aluCargarResumen_();
  if (!aluHorarioCargado_) aluCargarHorarioDia_();
  if (!aluRecientesCargado_) aluCargarRecientes_();
  if (!aluCompCargado_) aluCargarCompaneros_();
  if (!aluClassroomCargado_) aluCargarClassroom_();
}

/* ---------------- Foto de perfil (Fase 28) ----------------
   La foto es OPCIONAL: si no hay foto, la tarjeta muestra el avatar
   con las iniciales del alumno (mismo patrón que Compañeros). La
   foto llega como URL del proxy (api/foto-perfil.php): el frente
   nunca conoce la ruta del archivo en el disco. Si la imagen no
   carga (la foto se borró), se vuelve a las iniciales. */
var ALU_FOTO_MAX_BYTES = 2 * 1024 * 1024;

function aluIniciales_(nombreCompleto) {
  var partes = String(nombreCompleto || '').split(/\s+/).filter(function(p) { return p !== ''; });
  var ini = '';
  if (partes.length) ini += partes[0].charAt(0);
  if (partes.length > 1) ini += partes[1].charAt(0);
  return ini.toUpperCase() || '?';
}

/* Fase 37: iniciales desde las partes separadas del servidor (nombre
   y apellidos por separado): la primera letra del nombre y la primera
   de los apellidos. Si no vienen las partes, se usa aluIniciales_
   con el nombre completo. */
function aluInicialesPartes_(nombrePila, apellidosPila, nombreCompleto) {
  var n = String(nombrePila || '').trim();
  var a = String(apellidosPila || '').trim();
  if (n === '' && a === '') return aluIniciales_(nombreCompleto);
  var ini = '';
  if (n !== '') ini += n.charAt(0);
  if (a !== '') ini += a.charAt(0);
  return ini.toUpperCase() || '?';
}

function aluPonerFoto_(urlFoto, nombre, nombrePila, apellidosPila) {
  var img = document.getElementById('alu-usuario-foto');
  var ini = document.getElementById('alu-usuario-iniciales');
  var quitar = document.getElementById('alu-foto-quitar');
  var ses = aluSesionLeer_();
  var nom = nombre || (ses ? ses.nombre : '');
  if (ini) ini.textContent = aluInicialesPartes_(nombrePila, apellidosPila, nom);
  if (urlFoto) {
    if (img) { img.src = urlFoto; img.style.display = ''; }
    if (ini) ini.style.display = 'none';
    if (quitar) quitar.style.display = '';
  } else {
    if (img) { img.removeAttribute('src'); img.style.display = 'none'; }
    if (ini) ini.style.display = '';
    if (quitar) quitar.style.display = 'none';
  }
}

/* La imagen no cargó (la foto se borró o el archivo ya no está):
   volver a las iniciales sin dejar el icono de imagen rota. */
function aluFotoError_(img) {
  if (img) { img.removeAttribute('src'); img.style.display = 'none'; }
  var ini = document.getElementById('alu-usuario-iniciales');
  if (ini) ini.style.display = '';
  var quitar = document.getElementById('alu-foto-quitar');
  if (quitar) quitar.style.display = 'none';
}

/* El alumno elige su foto: se valida en el frente (JPG o PNG, máximo
   2 MB) y se sube al momento. */
function aluFotoElegir_(input) {
  var f = input && input.files ? input.files[0] : null;
  if (!f) return;
  if (f.type !== 'image/jpeg' && f.type !== 'image/png') {
    showToast('Tu foto debe ser JPG o PNG.', 'error');
    input.value = '';
    return;
  }
  if (f.size > ALU_FOTO_MAX_BYTES) {
    showToast('Tu foto es muy grande (máximo 2 MB).', 'error');
    input.value = '';
    return;
  }
  aluSubirFoto_(f, input);
}

/* Subir la foto elegida (multipart/form-data, no JSON). */
function aluSubirFoto_(f, input) {
  var fd = new FormData();
  fd.append('foto', f);
  fetch('api/cuentas-alumno.php?accion=subir_foto', { method: 'POST', body: fd, credentials: 'same-origin' })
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
      if (input) input.value = '';
      aluPonerFoto_(res.foto || null);
      showToast('¡Tu foto ya está!', 'exito');
    })
    .catch(function(err) {
      if (input) input.value = '';
      if (aluCalSesionExpirada_(err)) return;
      showToast('No se pudo subir tu foto: ' + err.message, 'error');
    });
}

/* Quitar su foto (vuelve al avatar de iniciales), con confirmación. */
function aluQuitarFoto_(boton) {
  function ejecutar() {
    aluFetch_('quitar_foto', { method: 'POST', boton: boton })
      .then(function() {
        aluPonerFoto_(null);
        showToast('Tu foto se quitó. Ahora se ven tus iniciales.', 'exito');
      })
      .catch(function(err) {
        if (aluCalSesionExpirada_(err)) return;
        showToast('No se pudo quitar tu foto: ' + err.message, 'error');
      });
  }
  showToast('¿Quitar tu foto de perfil? Volverán a verse tus iniciales.', 'info', [
    { texto: 'Sí, quitarla', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} }
  ]);
}

/* Dibuja el panel según la ventana de la clase y si ya registró. */
function aluRenderPanel_(res) {
  var claseEl = document.getElementById('alu-panel-clase');
  var boton = document.getElementById('alu-panel-boton');
  var estado = document.getElementById('alu-panel-estado');
  if (!claseEl) return;
  var clase = res.clase;
  var ya = res.ya_registro;
  var htmlClase = '';
  var textoBoton = 'Registrar mi asistencia';
  var botonActivo = false;
  var msg = '';
  if (ya) {
    htmlClase = '<p class="alumno-clase-texto">Ya registraste tu asistencia hoy.</p>'
      + '<p class="desc">Estado: ' + escaparHtml(ya.estado)
      + (ya.origen === 'Auto-registro' ? ' (la registraste tú)' : ' (la pasó tu maestro)') + '</p>';
    msg = '¡Listo! Ya quedó tu asistencia de hoy.';
  } else if (!clase) {
    htmlClase = '<p class="alumno-clase-texto">Hoy no tienes clase.</p>'
      + '<p class="desc">Vuelve el próximo día que tengas clase.</p>';
    msg = 'Hoy no tienes clase.';
  } else if (res.ventana === 'antes') {
    htmlClase = '<p class="alumno-clase-texto">Tu clase de hoy es a las ' + escaparHtml(clase.inicio) + '.</p>'
      + (clase.profesor ? '<p class="desc">Profesor: ' + escaparHtml(clase.profesor) + '</p>' : '')
      + '<p class="desc">El botón se activa cuando empiece tu clase.</p>';
    msg = 'Tu clase empieza a las ' + clase.inicio + '. Vuelve en ese horario.';
  } else if (res.ventana === 'despues') {
    htmlClase = '<p class="alumno-clase-texto">Tu clase de hoy ya terminó (era a las ' + escaparHtml(clase.inicio) + ').</p>'
      + (clase.profesor ? '<p class="desc">Profesor: ' + escaparHtml(clase.profesor) + '</p>' : '')
      + '<p class="desc">Nos vemos en tu próxima clase.</p>';
    msg = 'Tu clase de hoy ya terminó.';
  } else {
    htmlClase = '<p class="alumno-clase-texto">Tu clase de ahora es de ' + escaparHtml(clase.inicio)
      + ' a ' + escaparHtml(clase.fin) + '.</p>'
      + (clase.profesor ? '<p class="desc">Profesor: ' + escaparHtml(clase.profesor) + '</p>' : '')
      + '<p class="desc">Pulsa el botón para registrar tu asistencia.</p>';
    botonActivo = true;
  }
  claseEl.innerHTML = htmlClase;
  if (boton) {
    boton.disabled = !botonActivo;
    boton.innerHTML = '<i class="bi bi-clipboard-check-fill"></i> ' + textoBoton;
  }
  if (estado) estado.textContent = msg;
}

/* El botón grande: registra Presente (una sola vez al día). */
function aluRegistrarAsistencia(boton) {
  var estado = document.getElementById('alu-panel-estado');
  aluFetch_('registrar_asistencia', { method: 'POST', boton: boton })
    .then(function(res) {
      showToast('¡Listo! Registraste tu asistencia hoy.', 'exito');
      /* Fase 28: la marca cambia el resumen y el horario del día, así
         que se vuelven a cargar al recargar el panel. */
      aluResumenCargado_ = false;
      aluHorarioCargado_ = false;
      aluCargarHoy_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = err.message;
      showToast(err.message, 'error');
      /* Si ya registró (o el maestro ya pasó lista), recargar el panel
         para que el botón quede apagado con el mensaje correcto. */
      if (err && err.status === 409) {
        aluResumenCargado_ = false;
        aluHorarioCargado_ = false;
        aluCargarHoy_();
      }
    });
}

/* Salir del panel del alumno (solo cierra su sesión). */
function aluSalir() {
  /* Fase 49: «Cerrar sesión» dentro de la vista previa solo sale
     de la vista previa y regresa al panel docente. */
  var ses49 = aluSesionLeer_();
  if (aluVistaPrevia_ || (ses49 && ses49.vista_previa)) {
    aluSalirVistaPrevia_();
    return;
  }
  aluFetch_('salir', { method: 'POST' }).catch(function() {});
  aluSesionLimpiar_();
  /* Fase 29b: se borra el estado en caché del alumno al salir (salir
     no recarga la página): el siguiente alumno que entre en la misma
     pestaña carga sus propios compañeros y destinatarios. */
  aluCompCargado_ = false;
  /* Fase 45: la tarjeta de Classroom también se reinicia y se
     oculta: el siguiente alumno en esta pestaña no debe ver las
     tareas del grupo anterior ni un instante. */
  aluClassroomCargado_ = false;
  var tarjetaCl = document.getElementById('alu-tarjeta-classroom');
  if (tarjetaCl) tarjetaCl.style.display = 'none';
  if (typeof msgAluReiniciar_ === 'function') msgAluReiniciar_();
  aluVolverMaestro();
}

/* ---------------- Navegación del panel (Fase 25) ----------------
   La consola del alumno tiene la organización del maestro en
   pequeño: un menú con Inicio, Mi calendario y Compañeros de clase;
   solo se ve una sección a la vez. Fase 26: «Mis archivos» (nube de
   Drive) se añade al menú y a ALU_SECCIONES sin tocar las 3 secciones
   que ya existen. Fase 37: «Chat grupal» se añade después de
   «Mensajes» (su id es 'chat-grupal', el nombre decidido por Josué). */
/* Fase 37: la sección que está abierta ahora (para avisar al salir
   del chat grupal). Empieza en 'inicio'. */
var aluSeccionActual_ = 'inicio';
var ALU_SECCIONES = ['inicio', 'calendario', 'asistencia', 'companeros', 'archivos', 'mensajes', 'chat-grupal', 'tareas', 'boveda', 'configuracion'];
function aluIrSeccion_(sec) {
  if (ALU_SECCIONES.indexOf(sec) === -1) sec = 'inicio';
  /* Fase 37: al salir del chat se avisa al servidor (chat_salir) para
     que el alumno deje de verse en línea al momento; al entrar se
     abre el chat (msgChatAbrir_, que marca presencia y refresca). */
  var secAnterior = aluSeccionActual_;
  aluSeccionActual_ = sec;
  if (secAnterior === 'chat-grupal' && sec !== 'chat-grupal'
      && typeof msgChatSalir_ === 'function') msgChatSalir_();
  ALU_SECCIONES.forEach(function(s) {
    var vista = document.getElementById('alu-seccion-' + s);
    if (vista) vista.style.display = (s === sec) ? '' : 'none';
    var btn = document.getElementById('alu-nav-' + s);
    if (!btn) return;
    if (btn.classList) btn.classList.toggle('alu-nav-activo', s === sec);
    if (s === 'inicio') {
      if (s === sec) btn.setAttribute('aria-current', 'page');
      else btn.removeAttribute('aria-current');
    }
    if (s === 'calendario') btn.setAttribute('aria-expanded', s === sec ? 'true' : 'false');
  });
  /* Cada sección carga a demanda la primera vez que se abre; volver
     a ella no vuelve a pedir nada. «Mis archivos» es la excepción
     (Fase 27): se recarga CADA vez que se abre, porque al pedir la
     lista el servidor la sincroniza con Drive — así un archivo que
     el maestro agregó o borró en Drive aparece (o desaparece) al
     entrar a la sección, sin esperar a la siguiente sesión. */
  if (sec === 'calendario') aluCalAbrir_();
  if (sec === 'asistencia' && !aluAsisCargado_) aluCargarHistorial_();
  if (sec === 'companeros' && !aluCompCargado_) aluCargarCompaneros_();
  if (sec === 'archivos') aluCargarArchivos_();
  /* Fase 29: la sección «Mensajes» la abre js/app-mensajes.js. */
  if (sec === 'mensajes' && typeof msgAluAbrir_ === 'function') msgAluAbrir_();
  /* Fase 37: la sección «Chat grupal» la abre js/app-mensajes.js
     (msgChatAbrir_: marca presencia y refresca cada 30 s). */
  if (sec === 'chat-grupal' && typeof msgChatAbrir_ === 'function') msgChatAbrir_();
  /* Fase 39: la sección «Tareas» la abre js/app-tareas.js
     (tarAluAbrir_: recarga las tareas del alumno cada vez). */
  if (sec === 'tareas' && typeof tarAluAbrir_ === 'function') tarAluAbrir_();
  /* Fase 63: la bóveda recarga cada vez que se abre (datos frescos,
     secretos solo en memoria de la pestaña). */
  if (sec === 'boveda' && typeof bovAluAbrir_ === 'function') bovAluAbrir_();
  /* Issue #5: la configuración recarga los datos de la cuenta cada
     vez que se abre (siempre frescos desde la sesión) y limpia el
     formulario de contraseña. */
  if (sec === 'configuracion') aluCargarConfiguracion_();
}

/* ---------------- Configuración del alumno (issue #5) ----------------
   Zona de configuración: datos de SU cuenta en solo lectura
   (accion=mi_cuenta) y cambio de su contraseña
   (accion=cambiar_contrasena, base del issue #6). El servidor toma
   al alumno de la sesión; aquí nunca se manda ningún id. En vista
   previa se ve la zona pero el servidor bloquea el cambio. */
function aluCargarConfiguracion_() {
  var datos = document.getElementById('alu-config-datos');
  var estado = document.getElementById('alu-config-estado');
  ['alu-config-actual', 'alu-config-nueva', 'alu-config-confirmar'].forEach(function(id) {
    var campo = document.getElementById(id);
    if (campo) campo.value = '';
  });
  if (estado) estado.textContent = '';
  if (datos) datos.innerHTML = '<p class="desc">Cargando los datos de tu cuenta…</p>';
  aluFetch_('mi_cuenta', {})
    .then(function(res) { aluRenderConfiguracion_(res); })
    .catch(function(err) {
      if (typeof aluCalSesionExpirada_ === 'function' && aluCalSesionExpirada_(err)) return;
      if (datos) datos.innerHTML = '<p class="desc">No se pudieron cargar los datos de tu cuenta: '
        + escaparHtml(err.message) + '</p>';
    });
}
function aluRenderConfiguracion_(res) {
  var datos = document.getElementById('alu-config-datos');
  if (!datos) return;
  function fila(etiqueta, valor) {
    return '<div class="alu-config-fila"><span class="alu-config-etiqueta">'
      + escaparHtml(etiqueta) + '</span><span class="alu-config-valor">'
      + escaparHtml(valor) + '</span></div>';
  }
  var html = fila('Nombre', res.nombre_mostrar || '')
    + fila('Grupo', ((res.nivel || '') + ' · ' + (res.grado || '')).trim());
  var previa = !!res.vista_previa;
  ['alu-config-actual', 'alu-config-nueva', 'alu-config-confirmar', 'alu-config-guardar'].forEach(function(id) {
    var campo = document.getElementById(id);
    if (campo) campo.disabled = previa;
  });
  var desc = document.getElementById('alu-config-desc');
  if (desc) desc.textContent = previa
    ? 'Vista previa: correo y usuario están ocultos y no se puede cambiar la contraseña.'
    : 'Los datos de tu cuenta y tu contraseña. Solo tú puedes ver esta información.';
  if (res.tiene_cuenta) {
    if (!previa) {
      html += fila('Correo', res.correo || 'Sin correo')
        + fila('Usuario', res.usuario || 'Sin usuario');
    }
    html +=
      + fila('Estado de la cuenta',
          (res.estado === 'aprobado' ? 'Aprobada' : 'Pendiente de aprobación')
          + (res.activo === 1 ? '' : ' · Desactivada'));
  } else {
    html += '<p class="desc">Este alumno todavía no tiene cuenta de acceso.</p>';
  }
  datos.innerHTML = html;
}
function aluCambiarContrasena_(boton) {
  var estado = document.getElementById('alu-config-estado');
  function val(id) {
    var campo = document.getElementById(id);
    return campo ? campo.value : '';
  }
  var actual = val('alu-config-actual');
  var nueva = val('alu-config-nueva');
  var confirmar = val('alu-config-confirmar');
  function error(msg) { if (estado) estado.textContent = msg; }
  if (!actual || !nueva || !confirmar) {
    error('Escribe tu contraseña actual y la nueva (dos veces).');
    return;
  }
  if (nueva.length < 6) {
    error('La contraseña nueva debe tener al menos 6 caracteres.');
    return;
  }
  if (nueva !== confirmar) {
    error('La contraseña nueva y su confirmación no coinciden.');
    return;
  }
  error('');
  aluFetch_('cambiar_contrasena', {
    method: 'POST',
    body: { actual: actual, nueva: nueva, confirmar: confirmar },
    boton: boton
  }).then(function(res) {
    ['alu-config-actual', 'alu-config-nueva', 'alu-config-confirmar'].forEach(function(id) {
      var campo = document.getElementById(id);
      if (campo) campo.value = '';
    });
    if (estado) estado.textContent = res.mensaje
      || 'Tu contraseña se cambió. Úsala la próxima vez que entres.';
  }).catch(function(err) {
    if (typeof aluCalSesionExpirada_ === 'function' && aluCalSesionExpirada_(err)) return;
    error(err.message);
  });
}

/* ---------------- Compañeros de clase (Fase 25) ----------------
   La lista sale del grupo DE LA SESIÓN del alumno: el servidor toma
   su nivel y grado, nunca un parámetro del cliente, así que ningún
   alumno puede pedir otro grupo. Solo nombre y apellidos de los
   compañeros activos de su grupo, ordenados por apellidos; sin
   correos, sin usuarios, sin chat. El alumno no se ve a sí mismo en
   la lista: si no hay nadie más, el mensaje lo dice con cariño. */
var aluCompCargado_ = false;
function aluCargarCompaneros_() {
  var lista = document.getElementById('alu-comp-lista');
  var grupo = document.getElementById('alu-comp-grupo');
  var ses = aluSesionLeer_();
  if (grupo) grupo.textContent = ses ? ('Tu grupo: ' + ses.nivel + ' · ' + ses.grado) : '';
  if (lista) lista.innerHTML = '<p class="desc">Cargando a tus compañeros…</p>';
  aluFetch_('companeros', {})
    .then(function(res) {
      aluCompCargado_ = true;
      aluRenderCompaneros_(res);
      /* Fase 28: la tarjeta «Compañeros de grupo» de Inicio usa los
         mismos datos (conteo y avatares), sin otra llamada. */
      aluRenderCompResumen_(res);
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      if (lista) lista.innerHTML = '<p class="desc">No se pudo cargar a tus compañeros: ' + escaparHtml(err.message) + '</p>';
    });
}
function aluRenderCompaneros_(res) {
  var lista = document.getElementById('alu-comp-lista');
  if (!lista) return;
  var ses = aluSesionLeer_();
  var yo = ses ? ses.nombre : '';
  var comps = (res.companeros || []).filter(function(c) {
    return (c.apellidos + ' ' + c.nombre) !== yo;
  });
  if (!comps.length) {
    lista.innerHTML = '<p class="desc">Por ahora solo estás tú en esta lista.</p>';
    return;
  }
  var html = '<div class="alu-companeros">';
  comps.forEach(function(c) {
    var ini = ((c.nombre || '').charAt(0) + (c.apellidos || '').charAt(0)).toUpperCase();
    /* Fase 28: si el compañero tiene foto, se ve su foto; si no, el
       avatar de iniciales de siempre. */
    var avatar = c.foto
      ? '<img class="alu-companero-foto" src="' + escaparHtml(c.foto) + '" alt="Foto de ' + escaparHtml(c.apellidos + ' ' + c.nombre) + '" onerror="aluCompFotoError_(this,\'' + escaparHtml(ini) + '\')">'
      : '<span class="alu-companero-avatar" aria-hidden="true">' + escaparHtml(ini) + '</span>';
    html += '<div class="alu-companero">' + avatar + '<span class="alu-companero-nombre">'
      + escaparHtml(c.apellidos + ' ' + c.nombre) + '</span></div>';
  });
  lista.innerHTML = html + '</div>';
}

/* La foto de un compañero no cargó (se borró): volver a su avatar de
   iniciales sin dejar el icono de imagen rota. */
function aluCompFotoError_(img, ini) {
  if (!img || !img.parentNode) return;
  var span = document.createElement('span');
  span.className = 'alu-companero-avatar';
  span.setAttribute('aria-hidden', 'true');
  span.textContent = ini || '?';
  img.parentNode.replaceChild(span, img);
}

/* ---------------- Tarjetas de Inicio (Fase 28) ----------------
   Datos reales, cada tarjeta con su propio endpoint. Se cargan una
   sola vez por entrada al panel (banderas en aluMostrarPanel_). */

/* «Estado de asistencia»: anillo con el % del periodo activo y los
   conteos (presentes, justificados, ausentes, retardos). El % es
   presentes / total, como el reporte diario (Fase 20). */
var aluResumenCargado_ = false;
function aluCargarResumen_() {
  var cont = document.getElementById('alu-resumen-contenido');
  aluFetch_('resumen_asistencia', {})
    .then(function(res) {
      aluResumenCargado_ = true;
      aluRenderResumen_(res);
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar tu asistencia: ' + escaparHtml(err.message) + '</p>';
    });
}
function aluRenderResumen_(res) {
  var cont = document.getElementById('alu-resumen-contenido');
  if (!cont) return;
  if (!res.total) {
    cont.innerHTML = '<p class="desc">Aún no hay marcas este periodo (' + escaparHtml(res.periodo || '') + ').</p>';
    return;
  }
  var pct = (res.porcentaje === null || res.porcentaje === undefined) ? 0 : Number(res.porcentaje);
  var html = '<div class="alu-resumen">'
    + '<div class="alu-anillo" style="--pct:' + pct + ';"><span class="alu-anillo-num">' + pct + '%</span></div>'
    + '<div class="alu-resumen-datos">'
    + '<p class="alu-resumen-linea"><strong>' + Number(res.presentes) + '</strong> presentes · <strong>' + Number(res.justificados) + '</strong> justificados</p>'
    + '<p class="alu-resumen-linea"><strong>' + Number(res.ausentes) + '</strong> ausentes · <strong>' + Number(res.retardos) + '</strong> retardos</p>'
    + '<p class="desc">De ' + Number(res.total) + ' marcas en ' + escaparHtml(res.periodo || '') + '.</p>'
    + '</div></div>';
  cont.innerHTML = html;
}

/* «Horario del día»: sus clases de hoy con hora, profesor y en qué
   momento está cada una; al final, su marca de hoy si ya la tiene. */
var aluHorarioCargado_ = false;
function aluCargarHorarioDia_() {
  var cont = document.getElementById('alu-horario-contenido');
  aluFetch_('horario_dia', {})
    .then(function(res) {
      aluHorarioCargado_ = true;
      aluRenderHorarioDia_(res);
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar tu horario: ' + escaparHtml(err.message) + '</p>';
    });
}
function aluRenderHorarioDia_(res) {
  var cont = document.getElementById('alu-horario-contenido');
  var tarjeta = document.getElementById('alu-tarjeta-horario');
  if (!cont) return;
  var semana = res.semana || res.clases || [];
  if (!semana.length) {
    if (tarjeta) tarjeta.style.display = 'none';
    cont.innerHTML = '';
    return;
  }
  if (tarjeta) tarjeta.style.display = '';
  var etiquetas = { curso: 'En curso', proxima: 'Próxima hoy', terminada: 'Terminada hoy', semana: '' };
  var html = '<ul class="alu-horario-lista">';
  semana.forEach(function(c) {
    html += '<li class="alu-horario-item alu-horario-' + escaparHtml(c.momento || 'semana') + (c.hoy ? ' alu-horario-hoy' : '') + '">'
      + '<span class="alu-horario-hora">' + escaparHtml(c.dia || res.dia || '') + ' · ' + escaparHtml(c.inicio) + ' – ' + escaparHtml(c.fin) + '</span>'
      + '<span class="alu-horario-dato">' + escaparHtml(c.materia || 'Informática/Computación') + ' · Profesor: ' + escaparHtml(c.profesor) + '</span>'
      + (etiquetas[c.momento] ? '<span class="alu-horario-estado">' + escaparHtml(etiquetas[c.momento]) + '</span>' : '')
      + '</li>';
  });
  html += '</ul><p class="desc">Horario ilustrativo de Sala de Cómputo; puede cambiar por actividades escolares.</p>';
  if (res.hoy) {
    html += '<p class="desc">Hoy: ' + escaparHtml(res.hoy.estado)
      + (res.hoy.origen === 'Auto-registro' ? ' (la registraste tú)' : ' (la pasó tu maestro)') + '</p>';
  }
  cont.innerHTML = html;
}

/* «Archivos recientes»: sus 3 archivos más nuevos (solo de la tabla,
   sin sincronizar con Drive: eso se hace al abrir «Mis archivos»). */
var aluRecientesCargado_ = false;
function aluCargarRecientes_() {
  var cont = document.getElementById('alu-recientes-contenido');
  aluArchFetch_('recientes', {})
    .then(function(res) {
      aluRecientesCargado_ = true;
      aluRenderRecientes_(res);
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      if (cont) cont.innerHTML = '<p class="desc">No se pudieron cargar tus archivos: ' + escaparHtml(err.message) + '</p>';
    });
}
function aluRenderRecientes_(res) {
  var cont = document.getElementById('alu-recientes-contenido');
  if (!cont) return;
  var archivos = res.archivos || [];
  if (!archivos.length) {
    cont.innerHTML = '<p class="desc">Aún no has subido archivos. ¡Sube tu primer trabajo!</p>';
    return;
  }
  var html = '<ul class="alu-recientes-lista">';
  archivos.forEach(function(a) {
    html += '<li><span class="alu-reciente-nombre">' + escaparHtml(a.nombre) + '</span>'
      + '<span class="alu-reciente-dato">' + escaparHtml(aluArchTamano_(a.tamano))
      + ' · ' + escaparHtml(String(a.creado_en || '').slice(0, 10)) + '</span></li>';
  });
  html += '</ul>';
  cont.innerHTML = html;
}

/* «Compañeros de grupo» de Inicio: conteo real y los avatares (foto
   o iniciales) de los primeros compañeros. Usa los datos de
   `companeros` que ya cargó la sección: sin otra llamada. */
function aluRenderCompResumen_(res) {
  var cont = document.getElementById('alu-comp-resumen-contenido');
  if (!cont) return;
  var ses = aluSesionLeer_();
  var yo = ses ? ses.nombre : '';
  var comps = (res.companeros || []).filter(function(c) {
    return (c.apellidos + ' ' + c.nombre) !== yo;
  });
  if (!comps.length) {
    cont.innerHTML = '<p class="desc">Por ahora solo estás tú en tu grupo.</p>';
    return;
  }
  var html = '<div class="alu-comp-resumen-avatares">';
  comps.slice(0, 5).forEach(function(c) {
    var ini = ((c.nombre || '').charAt(0) + (c.apellidos || '').charAt(0)).toUpperCase();
    if (c.foto) {
      html += '<img class="alu-comp-resumen-avatar" src="' + escaparHtml(c.foto) + '" alt="" onerror="aluCompFotoError_(this,\'' + escaparHtml(ini) + '\')">';
    } else {
      html += '<span class="alu-comp-resumen-avatar alu-companero-avatar" aria-hidden="true">' + escaparHtml(ini) + '</span>';
    }
  });
  html += '</div><p class="alu-comp-resumen-texto"><strong>' + comps.length + '</strong> compañero'
    + (comps.length === 1 ? '' : 's') + ' en tu grupo (' + escaparHtml(res.nivel) + ' · ' + escaparHtml(res.grado) + ').</p>';
  cont.innerHTML = html;
}

/* «Mis tareas de Classroom» (Fase 45): solo Secundaria y
   Bachillerato, y solo si el grupo tiene curso mapeado en
   classroom_map (lo decide el servidor: mostrar:false deja la
   tarjeta oculta, como en Primaria). Carga con su propia llamada
   asíncrona para que el resto del Inicio nunca espere a Google;
   si la llamada falla, la tarjeta simplemente no aparece
   (fail-open, sin mensajes de error en el Inicio). */
var aluClassroomCargado_ = false;
function aluNivelConClassroom_(nivel) {
  var n = String(nivel || '').toLowerCase()
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();
  return n === 'secundaria' || n === 'bachillerato';
}
function aluCargarClassroom_() {
  var ses = aluSesionLeer_();
  if (!ses || !aluNivelConClassroom_(ses.nivel)) {
    aluClassroomCargado_ = true;
    return;
  }
  aluFetch_('tareas', { endpoint: 'api/classroom-alumno.php' })
    .then(function(res) {
      aluClassroomCargado_ = true;
      aluRenderClassroom_(res);
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      /* Fail-open: sin tarjeta y sin ruido en el Inicio. La
         bandera queda en false para reintentar en la próxima
         entrada al panel. */
    });
}
function aluRenderClassroom_(res) {
  var tarjeta = document.getElementById('alu-tarjeta-classroom');
  var cont = document.getElementById('alu-classroom-contenido');
  if (!tarjeta || !cont) return;
  if (!res || !res.mostrar) {
    tarjeta.style.display = 'none';
    return;
  }
  var tareas = res.tareas || [];
  var html = '';
  if (res.curso) {
    html += '<p class="alu-classroom-curso">' + escaparHtml(res.curso) + '</p>';
  }
  if (tareas.length) {
    html += '<ul class="alu-classroom-lista">';
    tareas.forEach(function(t) {
      var titulo = escaparHtml(t.titulo);
      if (t.enlace) {
        titulo = '<a class="alu-classroom-enlace" href="' + escaparHtml(t.enlace)
          + '" target="_blank" rel="noopener noreferrer">' + titulo + '</a>';
      }
      html += '<li class="alu-classroom-item' + (t.vencida ? ' alu-classroom-vencida' : '') + '">'
        + '<span class="alu-classroom-titulo">' + titulo + '</span>'
        + '<span class="alu-classroom-dato">'
        + (t.tema ? escaparHtml(t.tema) + ' · ' : '')
        + (t.vencida ? 'Venció: ' : 'Entrega: ') + escaparHtml(t.entrega)
        + (t.puntos ? ' · ' + Number(t.puntos) + ' puntos' : '')
        + '</span></li>';
    });
    html += '</ul>';
  }
  if (res.aviso) {
    html += '<p class="desc alu-classroom-aviso">' + escaparHtml(res.aviso) + '</p>';
  }
  cont.innerHTML = html;
  tarjeta.style.display = '';
}

/* ---------------- Historial de asistencia (Fase 28) ----------------
   Sección «Asistencia»: sus marcas, solo lectura, de la más nueva a
   la más vieja. Se carga la primera vez que se abre la sección. */
var aluAsisCargado_ = false;
function aluCargarHistorial_() {
  var lista = document.getElementById('alu-asis-lista');
  if (lista) lista.innerHTML = '<p class="desc">Cargando tu asistencia…</p>';
  aluFetch_('historial_asistencia', {})
    .then(function(res) {
      aluAsisCargado_ = true;
      aluRenderHistorial_(res);
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      if (lista) lista.innerHTML = '<p class="desc">No se pudo cargar tu asistencia: ' + escaparHtml(err.message) + '</p>';
    });
}
function aluRenderHistorial_(res) {
  var lista = document.getElementById('alu-asis-lista');
  if (!lista) return;
  var filas = res.filas || [];
  if (!filas.length) {
    lista.innerHTML = '<p class="desc">Aún no tienes marcas de asistencia.</p>';
    return;
  }
  var html = '<ul class="alu-historial-lista">';
  filas.forEach(function(f) {
    var fecha = String(f.fecha || '');
    var partes = fecha.split('-');
    var fechaTxt = partes.length === 3
      ? Number(partes[2]) + ' de ' + ALU_CAL_MESES[Number(partes[1]) - 1] + ' de ' + partes[0]
      : fecha;
    html += '<li class="alu-historial-item">'
      + '<span class="alu-historial-fecha">' + escaparHtml(fechaTxt) + '</span>'
      + '<span class="alu-historial-estado alu-historial-' + escaparHtml(f.estado.toLowerCase()) + '">' + escaparHtml(f.estado) + '</span>'
      + '<span class="alu-historial-dato">' + escaparHtml(f.periodo)
      + (f.origen === 'Auto-registro' ? ' · la registraste tú' : ' · la pasó tu maestro')
      + (f.nota ? ' · ' + escaparHtml(f.nota) : '') + '</span>'
      + '</li>';
  });
  html += '</ul>';
  lista.innerHTML = html;
}

/* ---------------- Mis archivos (Fase 26) ----------------
   La pequeña nube del alumno en Drive (carpeta privada «Archivos
   alumnos» / nivel / grado / «Apellidos Nombre»). El alumno sube, ve,
   descarga y elimina SOLO sus archivos: el servidor toma el alumno_id
   DE LA SESIÓN, nunca de un parámetro del cliente, y cada acción
   verifica que el archivo es suyo antes de tocar Drive. La sección
   se recarga CADA vez que se abre (Fase 27): al pedir la lista el
   servidor la sincroniza con Drive, así lo que el maestro agregó o
   borró en Drive aparece (o desaparece) al entrar. */
var aluArchCargado_ = false;
/* Fase 37: la carpeta de «Mi nube» que se está viendo (0 = raíz). */
var aluArchivosCarpeta_ = 0;
var ALU_ARCH_MAX_BYTES = 10 * 1024 * 1024;
var ALU_ARCH_EXTS = ['doc', 'docx', 'pdf', 'txt', 'rtf', 'odt',
  'jpg', 'jpeg', 'png', 'gif', 'webp', 'ppt', 'pptx', 'odp',
  'xls', 'xlsx', 'ods', 'csv', 'zip'];
var ALU_ARCH_BLOQUEADAS = ['exe', 'bat', 'sh', 'php', 'js', 'html', 'htm',
  'com', 'scr', 'msi', 'dmg', 'app', 'jar', 'py', 'ps1', 'vbs', 'cmd'];

/* Misma aluFetch_ pero contra el endpoint de archivos. */
function aluArchFetch_(accion, opts) {
  opts = opts || {};
  opts.endpoint = 'api/archivos-alumno.php';
  return aluFetch_(accion, opts);
}

function aluArchExtension_(nombre) {
  var n = String(nombre || '');
  var i = n.lastIndexOf('.');
  if (i <= 0) return '';
  return n.slice(i + 1).toLowerCase();
}

function aluArchTamano_(bytes) {
  var b = Number(bytes) || 0;
  if (b < 1024) return b + ' B';
  if (b < 1024 * 1024) return (Math.round(b / 102.4) / 10) + ' KB';
  return (Math.round(b / 104857.6) / 10) + ' MB';
}

function aluCargarArchivos_() {
  /* Fase 38: lista PLANA (?todos=1): todos los archivos del alumno,
     estén o no dentro de una carpeta. Las carpetas se quitan por el
     momento: la carpeta que se está viendo se ignora y
     aluArchivosCarpeta_ queda en 0, así la subida va a la raíz. */
  aluArchivosCarpeta_ = 0;
  var lista = document.getElementById('alu-arch-lista');
  if (lista) lista.innerHTML = '<p class="desc">Cargando tus archivos…</p>';
  aluArchFetch_('listar', { params: { todos: 1 } })
    .then(function(res) {
      aluArchCargado_ = true;
      aluRenderArchivos_(res);
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      if (lista) lista.innerHTML = '<p class="desc">No se pudieron cargar tus archivos: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Fase 38: lista PLANA de «Mi nube». Sin migas ni carpetas (la
   interfaz de carpetas está oculta en index.php): solo los archivos,
   todos, porque el servidor los trae con ?todos=1 —también los que
   estaban dentro de carpetas—. Las funciones de carpeta
   (aluIrCarpeta_, aluCrearCarpeta_, aluEliminarCarpeta_) y los
   endpoints siguen intactos para que las carpetas puedan volver. */
function aluRenderArchivos_(res) {
  var lista = document.getElementById('alu-arch-lista');
  if (!lista) return;
  var archivos = res.archivos || [];
  if (!archivos.length) {
    lista.innerHTML = '<p class="desc">Aún no has subido archivos. ¡Sube tu primer trabajo!</p>';
    return;
  }
  var html = '<div class="alu-archivos">';
  archivos.forEach(function(a) {
    html += '<div class="alu-archivo"><span class="alu-archivo-nombre">'
      + escaparHtml(a.nombre) + '</span>'
      + '<div class="alu-archivo-datos">' + escaparHtml(aluArchTamano_(a.tamano))
      + ' · ' + escaparHtml(String(a.creado_en || '').slice(0, 10)) + '</div>'
      + '<div class="alu-archivo-acciones">'
      + '<button type="button" class="btn-alumno-sec" onclick="aluDescargarArchivo_(' + Number(a.id) + ')"><i class="bi bi-download"></i> Descargar</button>'
      + '<button type="button" class="btn-eliminar-usuario" onclick="aluEliminarArchivo_(' + Number(a.id) + ',this)">Eliminar</button>'
      + '</div></div>';
  });
  lista.innerHTML = html + '</div>';
}

/* Fase 37: entrar a una carpeta (o volver a la raíz con id 0).
   Fase 38: DORMIDA (las carpetas se quitan por el momento): la
   interfaz ya no la llama y aluCargarArchivos_ ignora el parámetro
   (lista plana). Se conserva para que las carpetas puedan volver. */
function aluIrCarpeta_(carpetaId) {
  aluArchCargado_ = false;
  aluCargarArchivos_(Number(carpetaId) || 0);
}

/* Fase 37: crear una carpeta dentro de la que se está viendo.
   Fase 38: DORMIDA (las carpetas se quitan por el momento): el botón
   que la llamaba está oculto en index.php. Se conserva para que las
   carpetas puedan volver. */
function aluCrearCarpeta_(boton) {
  var input = document.getElementById('alu-carpeta-nombre');
  var estado = document.getElementById('alu-arch-estado');
  var nombre = input ? input.value.trim() : '';
  if (!nombre) {
    if (estado) estado.textContent = 'Escribe el nombre de la carpeta.';
    return;
  }
  if (estado) estado.textContent = '';
  aluArchFetch_('crear_carpeta', {
    method: 'POST',
    body: { nombre: nombre, padre_id: aluArchivosCarpeta_ > 0 ? aluArchivosCarpeta_ : null },
    boton: boton
  })
    .then(function() {
      if (input) input.value = '';
      showToast('Carpeta creada en tu nube.', 'exito');
      aluArchCargado_ = false;
      aluCargarArchivos_();
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      if (estado) estado.textContent = 'No se pudo crear la carpeta: ' + err.message;
    });
}

/* Fase 37: borrar una carpeta (solo si está vacía: el servidor lo
   comprueba). Fase 38: DORMIDA (las carpetas se quitan por el
   momento): ningún botón la llama ya. Se conserva para que las
   carpetas puedan volver. */
function aluEliminarCarpeta_(id, boton) {
  function ejecutar() {
    aluArchFetch_('eliminar_carpeta', { method: 'POST', body: { id: id }, boton: boton })
      .then(function() {
        showToast('Carpeta borrada de tu nube.', 'exito');
        aluArchCargado_ = false;
        aluCargarArchivos_();
      })
      .catch(function(err) {
        if (aluCalSesionExpirada_(err)) return;
        var estado = document.getElementById('alu-arch-estado');
        if (estado) estado.textContent = 'No se pudo borrar la carpeta: ' + err.message;
      });
  }
  showToast('¿Borrar esta carpeta de tu nube? Solo se puede borrar si está vacía.', 'info', [
    { texto: 'Sí, borrar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} }
  ]);
}

/* El alumno elige el archivo: se muestra su nombre y se valida en el
   frente (tipo y tamaño) antes de subirlo. */
function aluArchElegir_(input) {
  var elegido = document.getElementById('alu-arch-elegido');
  var estado = document.getElementById('alu-arch-estado');
  if (estado) estado.textContent = '';
  var f = input && input.files ? input.files[0] : null;
  if (!f) {
    if (elegido) elegido.textContent = 'Ningún archivo elegido.';
    return;
  }
  if (elegido) elegido.textContent = f.name;
  var ext = aluArchExtension_(f.name);
  if (ALU_ARCH_BLOQUEADAS.indexOf(ext) !== -1) {
    if (estado) estado.textContent = 'Ese tipo de archivo no se puede subir por seguridad.';
    input.value = '';
    if (elegido) elegido.textContent = 'Ningún archivo elegido.';
    return;
  }
  if (ALU_ARCH_EXTS.indexOf(ext) === -1) {
    if (estado) estado.textContent = 'El archivo debe ser documento, PDF, imagen, presentación, hoja de cálculo o zip.';
    input.value = '';
    if (elegido) elegido.textContent = 'Ningún archivo elegido.';
    return;
  }
  if (f.size > ALU_ARCH_MAX_BYTES) {
    if (estado) estado.textContent = 'El archivo es demasiado grande (máximo 10 MB).';
    input.value = '';
    if (elegido) elegido.textContent = 'Ningún archivo elegido.';
    return;
  }
}

/* Subir el archivo elegido (multipart/form-data, no JSON). */
function aluSubirArchivo_(boton) {
  var input = document.getElementById('alu-archivo-input');
  var estado = document.getElementById('alu-arch-estado');
  var elegido = document.getElementById('alu-arch-elegido');
  var f = input && input.files ? input.files[0] : null;
  if (!f) {
    if (estado) estado.textContent = 'Elige primero el archivo que quieres subir.';
    return;
  }
  var ext = aluArchExtension_(f.name);
  if (ALU_ARCH_BLOQUEADAS.indexOf(ext) !== -1) {
    if (estado) estado.textContent = 'Ese tipo de archivo no se puede subir por seguridad.';
    return;
  }
  if (ALU_ARCH_EXTS.indexOf(ext) === -1) {
    if (estado) estado.textContent = 'El archivo debe ser documento, PDF, imagen, presentación, hoja de cálculo o zip.';
    return;
  }
  if (f.size > ALU_ARCH_MAX_BYTES) {
    if (estado) estado.textContent = 'El archivo es demasiado grande (máximo 10 MB).';
    return;
  }
  if (estado) estado.textContent = '';
  var textoOriginal = null;
  if (boton) {
    textoOriginal = boton.innerHTML;
    boton.disabled = true;
    boton.innerHTML = '<i class="bi bi-arrow-repeat spin"></i> Subiendo…';
  }
  var fd = new FormData();
  fd.append('archivo', f);
  /* Fase 37: subir dentro de la carpeta que se está viendo. */
  if (aluArchivosCarpeta_ > 0) fd.append('carpeta_id', String(aluArchivosCarpeta_));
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
    .then(function() {
      if (boton) { boton.disabled = false; boton.innerHTML = textoOriginal; }
      if (input) input.value = '';
      if (elegido) elegido.textContent = 'Ningún archivo elegido.';
      showToast('¡Tu archivo ya está en tu nube!', 'exito');
      aluArchCargado_ = false;
      aluCargarArchivos_();
    })
    .catch(function(err) {
      if (boton) { boton.disabled = false; boton.innerHTML = textoOriginal; }
      if (aluCalSesionExpirada_(err)) return;
      if (estado) estado.textContent = 'No se pudo subir: ' + err.message;
    });
}

/* Descargar uno de sus archivos (el servidor verifica que es suyo). */
function aluDescargarArchivo_(id) {
  window.open('api/archivos-alumno.php?accion=descargar&id=' + encodeURIComponent(id), '_blank');
}

/* Eliminar uno de sus archivos (de Drive y de la lista), con la
   confirmación del proyecto (toast con botones, patrón Fase 22). */
function aluEliminarArchivo_(id, boton) {
  function ejecutar() {
    aluArchFetch_('eliminar', { method: 'POST', body: { id: id }, boton: boton })
      .then(function() {
        showToast('Archivo eliminado de tu nube.', 'exito');
        aluArchCargado_ = false;
        aluCargarArchivos_();
      })
      .catch(function(err) {
        if (aluCalSesionExpirada_(err)) return;
        var estado = document.getElementById('alu-arch-estado');
        if (estado) estado.textContent = 'No se pudo eliminar: ' + err.message;
      });
  }
  showToast('¿Eliminar este archivo de tu nube?', 'info', [
    { texto: 'Sí, eliminar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} }
  ]);
}

/* Si hay sesión de alumno guardada (y no hay sesión de maestro), abrir
   su panel al cargar la página. Se ejecuta al terminar de cargar,
   después de app-init.js (que muestra el login de maestros). */
window.addEventListener('load', function() {
  try {
    if (aluSesionLeer_() && !(typeof sesionActiva_ === 'function' && sesionActiva_())) {
      aluMostrarPanel_();
    }
  } catch (e) {}
});

/* ---------------- Calendario del alumno (Fase 24) ----------------
   El alumno ve el calendario escolar oficial en su panel, SOLO
   LECTURA: rejilla del mes, botón «Hoy», detalle al tocar un día,
   próximos eventos y fechas clave, con los colores oficiales de cada
   tipo. El calendario lo decide su nivel (el servidor lo FUERZA en
   api/calendario.php: Primaria y Secundaria → Básica; Bachillerato →
   DGB), así que el frente nunca pide un calendario concreto. La
   sección se abre a demanda (botón «Mi calendario») para no estorbar
   el botón de asistencia, que sigue siendo lo primero del panel.

   Reusa las clases .cal-* del maestro (misma pinta), con sus propios
   ids (alu-cal-*) y sus propias funciones, porque la vista del maestro
   vive en la misma página y apiFetch redirigiría al login de maestros
   ante un 401. Las llamadas usan aluCalFetch_(), GET a
   api/calendario.php, sin redirigir: si la sesión del alumno caducó,
   se vuelve a su entrada. */
var aluCalAnio_ = 0;
var aluCalMes_ = 0;
var aluCalDiaSel_ = '';
var aluCalDatosMes_ = null;
var aluCalCargado_ = false;

var ALU_CAL_MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
var ALU_CAL_DIAS_SEM = ['D', 'L', 'M', 'M', 'J', 'V', 'S'];

/* Nivel del alumno en su sesión guardada ('' si no hay). */
function aluCalNivel_() {
  var s = aluSesionLeer_();
  return s ? (s.nivel || '') : '';
}

/* Nombre del calendario que ve este alumno (solo para mostrar). */
function aluCalNombreCalendario_() {
  return aluCalNivel_() === 'Bachillerato' ? 'Bachillerato' : 'Educación básica';
}

/* Llamada GET a api/calendario.php (solo lectura). Nunca envía el
   calendario pedido: el servidor lo fuerza por el nivel del alumno. */
function aluCalFetch_(accion, params) {
  var url = 'api/calendario.php?accion=' + encodeURIComponent(accion);
  if (params) {
    var qs = Object.keys(params)
      .filter(function(k) { return params[k] !== '' && params[k] != null; })
      .map(function(k) { return encodeURIComponent(k) + '=' + encodeURIComponent(params[k]); })
      .join('&');
    if (qs) url += '&' + qs;
  }
  return fetch(url, { method: 'GET', credentials: 'same-origin' })
    .then(function(resp) {
      return resp.json().catch(function() {
        throw new Error('El servidor no respondió en formato JSON (HTTP ' + resp.status + ').');
      }).then(function(res) {
        if (!resp.ok || res.ok === false) {
          var err = new Error((res && res.error) || ('Error del servidor (HTTP ' + resp.status + ').'));
          err.status = resp.status;
          err.datos = res;
          throw err;
        }
        return res;
      });
    });
}

/* Si la sesión del alumno caducó, volver a su entrada. */
function aluCalSesionExpirada_(err) {
  if (err && err.status === 401) {
    aluSesionLimpiar_();
    aluIrLoginAlumno();
    var e2 = document.getElementById('alu-login-estado');
    if (e2) e2.textContent = 'Tu sesión terminó. Entra de nuevo.';
    return true;
  }
  return false;
}

/* Abrir la sección del calendario (Fase 25: el menú «Mi calendario»
   la abre; ya no hay botón dentro de la sección). La primera vez,
   cargar el calendario. */
function aluCalAbrir_() {
  var cont = document.getElementById('alu-cal-contenido');
  if (!cont) return;
  cont.style.display = '';
  if (!aluCalCargado_) aluCalCargar_();
}

function aluCalCargar_() {
  var sub = document.getElementById('alu-cal-subtitulo');
  if (sub) sub.textContent = 'Calendario escolar oficial 2026-2027 — ' + aluCalNombreCalendario_() + '. Toca un día para ver sus eventos.';
  var hoy = new Date();
  if (!aluCalAnio_) {
    aluCalAnio_ = hoy.getFullYear();
    aluCalMes_ = hoy.getMonth() + 1;
    aluCalDiaSel_ = aluCalFechaISO_(hoy);
  }
  /* Fuera del ciclo, empieza en el mes del inicio de clases. */
  if (aluCalAnio_ < 2026 || (aluCalAnio_ === 2026 && aluCalMes_ < 8) || aluCalAnio_ > 2027 || (aluCalAnio_ === 2027 && aluCalMes_ > 7)) {
    aluCalAnio_ = 2026; aluCalMes_ = 8;
  }
  aluCalCargado_ = true;
  aluCalCargarMes_();
  aluCalCargarProximos_();
  aluCalCargarFechasClave_();
}

function aluCalFechaISO_(d) {
  function p(n) { return (n < 10 ? '0' : '') + n; }
  return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
}

function aluCalCargarMes_() {
  var titulo = document.getElementById('alu-cal-mes-titulo');
  if (titulo) titulo.textContent = ALU_CAL_MESES[aluCalMes_ - 1] + ' de ' + aluCalAnio_;
  aluCalFetch_('mes', { anio: aluCalAnio_, mes: aluCalMes_ })
    .then(function(res) {
      aluCalDatosMes_ = res;
      aluCalRenderRejilla_();
      aluCalRenderLeyenda_(res.leyenda || []);
      aluCalRenderDetalleDia_();
      aluCalActualizarBotonesMes_();
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      var el = document.getElementById('alu-cal-rejilla');
      if (el) el.innerHTML = '<p class="desc">No se pudo cargar el calendario: ' + escaparHtml(err.message) + '</p>';
    });
}

function aluCalActualizarBotonesMes_() {
  var ant = document.getElementById('alu-cal-btn-ant');
  var sig = document.getElementById('alu-cal-btn-sig');
  var esPrimero = (aluCalAnio_ === 2026 && aluCalMes_ === 8);
  var esUltimo = (aluCalAnio_ === 2027 && aluCalMes_ === 7);
  if (ant) ant.disabled = esPrimero;
  if (sig) sig.disabled = esUltimo;
}

function aluCalCambiarMes_(delta) {
  var m = aluCalMes_ + delta;
  var a = aluCalAnio_;
  if (m < 1) { m = 12; a -= 1; }
  if (m > 12) { m = 1; a += 1; }
  if (a < 2026 || (a === 2026 && m < 8) || a > 2027 || (a === 2027 && m > 7)) return;
  aluCalAnio_ = a; aluCalMes_ = m;
  /* Fase 24b: el día seleccionado se mueve al mismo día del mes nuevo
     (o al último día si el mes es más corto). Si no, el detalle seguía
     mostrando el encabezado del mes anterior con el cuerpo del nuevo
     (el día viejo no existe en los datos del mes nuevo). */
  var dia = 1;
  if (aluCalDiaSel_) {
    var p = aluCalDiaSel_.split('-');
    if (p.length === 3) dia = Number(p[2]) || 1;
  }
  var diasEnMes = new Date(a, m, 0).getDate();
  if (dia > diasEnMes) dia = diasEnMes;
  aluCalDiaSel_ = a + '-' + (m < 10 ? '0' : '') + m + '-' + (dia < 10 ? '0' : '') + dia;
  aluCalCargarMes_();
}

function aluCalIrAHoy_() {
  var hoy = new Date();
  aluCalAnio_ = hoy.getFullYear();
  aluCalMes_ = hoy.getMonth() + 1;
  aluCalDiaSel_ = aluCalFechaISO_(hoy);
  aluCalCargarMes_();
}

/* ---------- Rejilla (misma pinta que la del maestro) ---------- */

function aluCalRenderRejilla_() {
  var cont = document.getElementById('alu-cal-rejilla');
  if (!cont || !aluCalDatosMes_) return;
  var res = aluCalDatosMes_;
  var hoy = res.hoy || '';
  var dias = res.dias || {};

  var html = '<div class="cal-semana">';
  ALU_CAL_DIAS_SEM.forEach(function(d) { html += '<div class="cal-sem-dia">' + d + '</div>'; });
  html += '</div><div class="cal-grid">';

  var i;
  for (i = 0; i < res.primer_dia_semana; i++) {
    html += '<div class="cal-celda cal-celda-vacia"></div>';
  }
  for (var dia = 1; dia <= res.dias_en_mes; dia++) {
    var fecha = res.anio + '-' + (res.mes < 10 ? '0' : '') + res.mes + '-' + (dia < 10 ? '0' : '') + dia;
    var evs = dias[fecha] || [];
    var clases = ['cal-celda'];
    var estilo = '';
    var extra = '';
    if (fecha === hoy) clases.push('cal-hoy');
    if (fecha === aluCalDiaSel_) clases.push('cal-sel');
    if (evs.length) {
      var primero = evs[0];
      if (primero.color) {
        estilo = 'background:' + primero.color + ';color:' + (primero.texto || '#111111') + ';';
      }
      if (primero.borde && !primero.color) {
        estilo += 'border:2px solid ' + primero.borde + ';';
      } else if (primero.borde) {
        estilo += 'box-shadow: inset 0 0 0 2px ' + primero.borde + ';';
      }
      if (primero.estilo === 'punteado') estilo += 'border:2px dashed #111111;';
      if (primero.estilo === 'negrita') extra = ' font-weight:800;';
      if (evs.length > 1) clases.push('cal-varios');
    }
    html += '<button type="button" class="' + clases.join(' ') + '" style="' + estilo + '" onclick="aluCalSeleccionarDia_(\'' + fecha + '\')" title="' + escaparHtml(aluCalTitulosDia_(evs)) + '">'
      + '<span class="cal-num" style="' + extra + '">' + dia + '</span>'
      + (evs.length > 1 ? '<span class="cal-puntos">' + evs.length + '</span>' : '')
      + '</button>';
  }
  html += '</div>';
  cont.innerHTML = html;
}

function aluCalTitulosDia_(evs) {
  return (evs || []).map(function(e) { return e.titulo; }).join(' · ');
}

/* ---------- Detalle del día ---------- */

function aluCalSeleccionarDia_(fecha) {
  aluCalDiaSel_ = fecha;
  aluCalRenderRejilla_();
  aluCalRenderDetalleDia_();
}

function aluCalRenderDetalleDia_() {
  var cont = document.getElementById('alu-cal-detalle-dia');
  if (!cont || !aluCalDatosMes_) return;
  /* Fase 24b: el día seleccionado siempre es del mes que se muestra.
     Si cambió el mes sin mover el día, el encabezado quedaba del mes
     anterior; aquí se corrige al día 1 del mes en pantalla. */
  var mesActual = aluCalDatosMes_.anio + '-' + (aluCalDatosMes_.mes < 10 ? '0' : '') + aluCalDatosMes_.mes;
  if (!aluCalDiaSel_ || aluCalDiaSel_.slice(0, 7) !== mesActual) {
    aluCalDiaSel_ = mesActual + '-01';
  }
  var fecha = aluCalDiaSel_ || aluCalDatosMes_.hoy || '';
  var evs = (aluCalDatosMes_.dias || {})[fecha] || [];
  var partes = fecha.split('-');
  var titulo = 'Sin fecha';
  if (partes.length === 3) {
    titulo = Number(partes[2]) + ' de ' + ALU_CAL_MESES[Number(partes[1]) - 1] + ' de ' + partes[0];
  }
  var html = '<h3 class="cal-detalle-titulo">' + escaparHtml(titulo) + '</h3>';
  if (!evs.length) {
    html += '<p class="desc">Día de clases (sin eventos del calendario oficial).</p>';
  } else {
    html += '<ul class="cal-detalle-lista">';
    evs.forEach(function(e) {
      html += '<li>' + aluCalChip_(e) + '<span><strong>' + escaparHtml(e.titulo) + '</strong></span></li>';
    });
    html += '</ul>';
  }
  /* Etapa de ese día, SOLO de su calendario (etapa_nivel, por su nivel). */
  var nivel = aluCalNivel_();
  if (!nivel) {
    cont.innerHTML = html;
    return;
  }
  aluCalFetch_('etapa_actual', { fecha: fecha, nivel: nivel })
    .then(function(res) {
      /* Fase 24b: si el alumno ya cambió de día o de mes mientras
         llegaba la respuesta, no se escribe el detalle viejo. */
      if (fecha !== aluCalDiaSel_) return;
      var etapa = res.etapa_nivel ? res.etapa_nivel.etapa : '';
      var extra = etapa
        ? '<p class="desc">Etapa: <strong>' + escaparHtml(etapa) + '</strong> (' + escaparHtml(aluCalNombreCalendario_()) + ').</p>'
        : '';
      cont.innerHTML = html + extra;
    })
    .catch(function() {
      if (fecha !== aluCalDiaSel_) return;
      cont.innerHTML = html;
    });
  cont.innerHTML = html;
}

function aluCalChip_(e) {
  if (e.color) {
    return '<span class="cal-chip" style="background:' + escaparHtml(e.color) + ';color:' + escaparHtml(e.texto || '#111111') + ';' + (e.borde ? 'box-shadow: inset 0 0 0 2px ' + escaparHtml(e.borde) + ';' : '') + '">&nbsp;</span>';
  }
  if (e.borde) {
    return '<span class="cal-chip" style="background:#fff;border:2px solid ' + escaparHtml(e.borde) + ';">&nbsp;</span>';
  }
  return '<span class="cal-chip" style="background:#fff;border:2px solid #111;">&nbsp;</span>';
}

/* ---------- Leyenda (solo para verla, sin filtrar) ---------- */

function aluCalRenderLeyenda_(leyenda) {
  var cont = document.getElementById('alu-cal-leyenda');
  if (!cont) return;
  if (!leyenda.length) {
    cont.innerHTML = '<p class="desc">Sin leyenda.</p>';
    return;
  }
  var html = '';
  leyenda.forEach(function(t) {
    html += '<span class="cal-leyenda-item">' + aluCalChip_(t) + escaparHtml(t.etiqueta) + '</span>';
  });
  cont.innerHTML = html;
}

/* ---------- Próximos eventos ---------- */

function aluCalCargarProximos_() {
  var cont = document.getElementById('alu-cal-proximos');
  if (!cont) return;
  var hoy = aluCalFechaISO_(new Date());
  aluCalFetch_('proximos', { fecha: hoy, limite: 5 })
    .then(function(res) {
      var items = res.proximos || [];
      if (!items.length) {
        cont.innerHTML = '<p class="desc">No hay más eventos en el ciclo.</p>';
        return;
      }
      var html = '<ul class="cal-prox-lista">';
      items.forEach(function(e) {
        html += '<li>' + aluCalChip_(e) + '<span><strong>' + escaparHtml(aluCalRangoTexto_(e.inicio, e.fin)) + '</strong> — ' + escaparHtml(e.titulo)
          + (e.en_curso ? ' <span class="cal-en-curso">En curso</span>' : '') + '</span></li>';
      });
      html += '</ul>';
      cont.innerHTML = html;
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      cont.innerHTML = '<p class="desc">No se pudieron cargar los próximos eventos: ' + escaparHtml(err.message) + '</p>';
    });
}

function aluCalRangoTexto_(inicio, fin) {
  function fmt(f) {
    var p = f.split('-');
    return Number(p[2]) + ' ' + ALU_CAL_MESES[Number(p[1]) - 1].slice(0, 3) + ' ' + p[0];
  }
  if (inicio === fin) return fmt(inicio);
  return fmt(inicio) + ' – ' + fmt(fin);
}

/* ---------- Fechas clave ---------- */

function aluCalCargarFechasClave_() {
  var cont = document.getElementById('alu-cal-fechas-clave');
  if (!cont) return;
  aluCalFetch_('fechas_clave', {})
    .then(function(res) {
      /* Fase 24c: defensa en el frente. La causa real del error en vivo
         («Cannot read properties of null (reading \'slice\')») era del
         servidor (cal_evento_salida_ devolvía inicio: null; ya corregido
         en api/calendario.php), pero un solo elemento mal formado no
         debe romper toda la lista: se descartan los que no traen
         inicio y fin válidos y el resto se muestra igual. */
      var items = (res.fechas_clave || []).filter(function(e) {
        return e && typeof e.inicio === 'string' && e.inicio.length >= 7
          && typeof e.fin === 'string' && e.fin.length >= 7;
      });
      if (!items.length) {
        cont.innerHTML = '<p class="desc">Sin fechas clave.</p>';
        return;
      }
      /* Agrupa por mes para que la lista no sea interminable. */
      var porMes = {};
      var orden = [];
      items.forEach(function(e) {
        var clave = e.inicio.slice(0, 7);
        if (!porMes[clave]) { porMes[clave] = []; orden.push(clave); }
        porMes[clave].push(e);
      });
      var html = '';
      orden.forEach(function(clave) {
        var p = clave.split('-');
        var titulo = ALU_CAL_MESES[Number(p[1]) - 1] + ' de ' + p[0];
        html += '<details class="cal-mes-detalle"><summary>' + escaparHtml(titulo) + ' (' + porMes[clave].length + ')</summary><ul class="cal-prox-lista">';
        porMes[clave].forEach(function(e) {
          html += '<li>' + aluCalChip_(e) + '<span><strong>' + escaparHtml(aluCalRangoTexto_(e.inicio, e.fin)) + '</strong> — ' + escaparHtml(e.titulo) + '</span></li>';
        });
        html += '</ul></details>';
      });
      cont.innerHTML = html;
    })
    .catch(function(err) {
      if (aluCalSesionExpirada_(err)) return;
      cont.innerHTML = '<p class="desc">No se pudieron cargar las fechas clave: ' + escaparHtml(err.message) + '</p>';
    });
}

/* ---------- Fechas clave: abrir/cerrar (Fase 24b) ----------
   Antes era un <details> nativo al final de la sección, fuera de la
   pantalla: al tocarlo sin desplazar la vista el toque no llegaba al
   desplegable y parecía no abrirse (reproducido en Chromium sin
   interfaz: con el resumen fuera de la pantalla el clic no lo alcanza;
   al desplazarlo a la vista, el <details> nativo sí abría). Ahora es
   un botón (también se puede tocar con el teclado) y el bloque vive
   arriba de la rejilla, a la vista al abrir el calendario. Al abrir,
   la lista se desplaza a la vista para que se vean las fechas. */
function aluCalToggleFechasClave_() {
  var cont = document.getElementById('alu-cal-fechas-clave');
  var btn = document.getElementById('alu-cal-fechas-toggle');
  if (!cont) return;
  var abierto = cont.style.display !== 'none';
  cont.style.display = abierto ? 'none' : '';
  if (btn) {
    btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
    btn.textContent = (abierto ? '▸ ' : '▾ ') + 'Fechas clave del ciclo';
  }
  if (!abierto && cont.scrollIntoView) cont.scrollIntoView({ block: 'nearest' });
}

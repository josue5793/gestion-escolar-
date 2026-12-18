/* ==========================================================================
   app-inicio.js — Vista Inicio, Gestión Escolar V 3.1 (Fase 9; Fase 31)
   Adaptación de AppInicio.js.html (V 2.8, V 2.16) al hosting PHP.

   En vez de verificar la plantilla base y las hojas de Apps Script
   (apiVerificarPlantillaExiste / apiObtenerConfigAsistencia), la Fase 1
   pide todo a api/inicio.php en una sola llamada: fecha/hora del
   servidor, conteos de alumnos y asistencia, y la clase activa /
   próxima clase. Los chips de estado muestran el estado de MySQL.
   La vista Recientes llega en una fase posterior.
   Fase 9: tarjeta de etapa del ciclo en Inicio (inicioCargarEtapa_).
   Fase 31: el dashboard deja de ser enlaces estáticos y pasa a ser
   resúmenes accionables con datos vivos: saludo con nombre y rol
   reales de la sesión, agenda rápida del día, avance del ciclo y
   fechas clave cercanas, y 4 KPIs (asistencia de hoy, observaciones,
   grupos activos, planeaciones). Si un endpoint falla, su tarjeta dice
   «Sin datos»; nunca se inventan cifras. Un solo reloj en vivo, de
   24 h, en el bloque de clase (#rel-reloj-inicio, app-reloj.js).
   Fase 68 (issue #2 Fase 1): botón «Tomar asistencia» en la clase actual que
   precarga grupo y fecha en Asistencia; accesos rápidos diarios y
   resumen general al final (orden en index.php).
   ========================================================================== */

/* Clase activa de hoy según api/inicio.php (null si no hay). La usa
   el botón «Tomar asistencia» de la tarjeta de clase actual. */
var inicioClaseActiva_ = null;

/* Muestra el botón «Tomar asistencia» solo si hay clase activa con
   nivel y grupo; sin clase, Inicio queda como antes (agenda y
   «Ver en Ahora»). */
function inicioMostrarBotonAsistencia_(claseActiva) {
  inicioClaseActiva_ = (claseActiva && claseActiva.nivel && claseActiva.grupo)
    ? claseActiva : null;
  var btn = document.getElementById('inicio-tomar-asistencia');
  if (!btn) return;
  btn.style.display = inicioClaseActiva_ ? '' : 'none';
  if (inicioClaseActiva_) {
    btn.innerHTML = '<i class="bi bi-clipboard-check"></i> Tomar asistencia · '
      + escaparHtml(inicioClaseActiva_.nivel + ' ' + inicioClaseActiva_.grupo);
  }
}

/* Un clic desde Inicio a la lista precargada: deja la preselección
   (nivel, grupo y fecha de hoy) donde Asistencia ya la lee
   (sessionStorage f2_asis_pre, asisPreseleccionarClaseActiva_) y
   cambia de vista. El periodo lo pone Asistencia con su valor por
   defecto si aún no se eligió otro. */
function inicioTomarAsistencia_() {
  if (!inicioClaseActiva_) { location.hash = '#asistencia'; return; }
  try {
    sessionStorage.setItem('f2_asis_pre', JSON.stringify({
      nivel: inicioClaseActiva_.nivel,
      grupo: inicioClaseActiva_.grupo,
      fecha: inicioHoyISO_()
    }));
  } catch (e) { /* Sin sessionStorage, Asistencia preselecciona sola. */ }
  location.hash = '#asistencia';
}

/* Issue #2 Fase 3 — Pendientes de hoy y contadores del menú.
   Conteos reales de api/inicio.php (pendientes); avisos = próximo
   evento del calendario (acción `proximos` ya existente). Solo
   conteos y accesos: sin contenidos de mensajes ni datos personales.
   Cada renglón lleva a su acción en 1 clic. */
function inicioContadorMenu_(id, n) {
  var el = document.getElementById(id);
  if (!el) return;
  if (n == null || !(n > 0)) { el.hidden = true; el.textContent = '0'; return; }
  el.hidden = false;
  el.textContent = n > 99 ? '99+' : String(n);
}

/* Asistencia de un grupo pendiente: misma precarga que el botón de
   la clase actual (sessionStorage f2_asis_pre). */
function inicioPendienteAsistencia_(nivel, grupo) {
  try {
    sessionStorage.setItem('f2_asis_pre', JSON.stringify({
      nivel: nivel, grupo: grupo, fecha: inicioHoyISO_()
    }));
  } catch (e) { /* Sin sessionStorage, Asistencia preselecciona sola. */ }
  location.hash = '#asistencia';
}

/* Tareas directo a «Por calificar» (lo lee cargarTareas). */
function inicioPendienteTareas_() {
  try { sessionStorage.setItem('f2_tar_tab', 'por-calificar'); } catch (e) {}
  location.hash = '#tareas';
}

/* Mensajes directo a Recibidos, donde están los sin leer. */
function inicioPendienteMensajes_() {
  if (typeof msgMaeDatos_ !== 'undefined') msgMaeDatos_.pestana = 'recibidos';
  location.hash = '#mensajes';
}

function inicioFilaPendiente_(icono, titulo, detalle, onclick) {
  return '<button type="button" class="dash-pendiente-fila" onclick="' + onclick + '">'
    + '<span class="dash-pendiente-punto" aria-hidden="true"></span>'
    + '<i class="bi ' + icono + '" aria-hidden="true"></i>'
    + '<span class="dash-pendiente-texto"><strong>' + escaparHtml(titulo) + '</strong>'
    + '<span class="desc">' + escaparHtml(detalle) + '</span></span>'
    + '<i class="bi bi-arrow-right" aria-hidden="true"></i></button>';
}

function inicioMostrarPendientes_(pendientes) {
  var el = document.getElementById('dash-pendientes');
  var p = pendientes || {};
  inicioContadorMenu_('nav-contador-tareas', p.tareas_por_calificar);
  inicioContadorMenu_('nav-contador-mensajes', p.mensajes_sin_leer);
  if (!el) return;
  var html = '';
  var hayPendiente = false;

  /* Asistencia sin tomar: un renglón por grupo ya iniciado hoy. */
  if (p.asistencia_grupos == null) {
    html += '<p class="desc">Asistencia de hoy: sin datos.</p>';
  } else if (p.asistencia_grupos.length) {
    hayPendiente = true;
    p.asistencia_grupos.forEach(function(g) {
      html += inicioFilaPendiente_('bi-clipboard-check',
        'Asistencia sin tomar · ' + g.nivel + ' ' + g.grupo,
        'Clase de ' + g.inicio + '–' + g.fin + ' · tocar para tomarla',
        "inicioPendienteAsistencia_('" + String(g.nivel).replace(/'/g, "\\'")
          + "','" + String(g.grupo).replace(/'/g, "\\'") + "')");
    });
  }

  if (p.tareas_por_calificar == null) {
    html += '<p class="desc">Tareas por calificar: sin datos.</p>';
  } else if (p.tareas_por_calificar > 0) {
    hayPendiente = true;
    html += inicioFilaPendiente_('bi-list-task', 'Tareas por calificar',
      p.tareas_por_calificar + (p.tareas_por_calificar === 1 ? ' entrega' : ' entregas')
        + ' · tocar para calificar',
      'inicioPendienteTareas_()');
  }

  if (p.mensajes_sin_leer == null) {
    html += '<p class="desc">Mensajes sin leer: sin datos.</p>';
  } else if (p.mensajes_sin_leer > 0) {
    hayPendiente = true;
    html += inicioFilaPendiente_('bi-envelope-fill', 'Mensajes sin leer',
      p.mensajes_sin_leer + (p.mensajes_sin_leer === 1 ? ' mensaje' : ' mensajes')
        + ' · tocar para leerlos',
      'inicioPendienteMensajes_()');
  }

  if (!hayPendiente && p.asistencia_grupos != null
      && p.tareas_por_calificar != null && p.mensajes_sin_leer != null) {
    html = '<p class="dash-pendientes-ok"><i class="bi bi-check-circle-fill"></i> '
      + 'Todo al día: sin asistencia, tareas ni mensajes pendientes.</p>' + html;
  }
  /* Avisos: próximo evento del calendario, en su propio renglón. */
  html += '<div id="dash-pendientes-avisos"><p class="desc">Cargando avisos…</p></div>';
  el.innerHTML = html;

  apiFetch('calendario', { params: { accion: 'proximos', limite: 1 } })
    .then(function(res) {
      var av = document.getElementById('dash-pendientes-avisos');
      if (!av) return;
      var evs = res.proximos || [];
      if (!evs.length) {
        av.innerHTML = '<p class="desc">Avisos: sin eventos próximos en el calendario.</p>';
        return;
      }
      av.innerHTML = inicioFilaPendiente_('bi-bell-fill', 'Avisos',
        inicioFechaCorta_(evs[0].inicio) + ' · ' + (evs[0].titulo || ''),
        "location.hash='#calendario'");
    })
    .catch(function() {
      var av = document.getElementById('dash-pendientes-avisos');
      if (av) av.innerHTML = '<p class="desc">Avisos: sin datos.</p>';
    });
}

/* Fecha de hoy en ISO (aaaa-mm-dd), como asisHoyISO_() en
   app-asistencia.js, para pedir el reporte diario de hoy. */
function inicioHoyISO_() {
  var h = new Date();
  return h.getFullYear() + '-'
    + (h.getMonth() + 1 < 10 ? '0' : '') + (h.getMonth() + 1) + '-'
    + (h.getDate() < 10 ? '0' : '') + h.getDate();
}

/* «14 dic» a partir de «2026-12-14» (fechas clave cercanas). */
function inicioFechaCorta_(iso) {
  if (!iso) return '';
  var p = String(iso).split('-');
  if (p.length < 3) return String(iso);
  var MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
  var m = parseInt(p[1], 10);
  return (parseInt(p[2], 10) || p[2]) + ' ' + (MESES[m - 1] || p[1]);
}

/* Saludo con el nombre y el rol REALES de la sesión (Fase 31): nunca
   «Master». Para josuehl2 el nombre guardado es «Josué Hernández
   loyo» y el saludo es «Bienvenido, Josué»; para master no hay nombre
   real (su nombre guardado es «Master»), así que el saludo es solo
   «Bienvenido» y el rol es «Administrador». */
function inicioSaludo_() {
  var s = (typeof sesionLeer_ === 'function') ? sesionLeer_() : null;
  var nombreEl = document.getElementById('inicio-saludo-nombre');
  var subEl = document.getElementById('inicio-saludo-sub');
  var nombre = s ? String(s.nombre || '').trim() : '';
  var esMaster = !nombre || /^master$/i.test(nombre);
  var primer = '';
  if (!esMaster) {
    var partes = nombre.split(/\s+/);
    primer = partes.length ? partes[0] : '';
  }
  var rol = (s && s.rol === 'master') ? 'Administrador' : 'Docente';
  if (nombreEl) nombreEl.textContent = primer ? ('Bienvenido, ' + primer) : 'Bienvenido';
  if (subEl) subEl.textContent = rol + ' · Panel principal de Gestión Escolar. Resumen del día y estado del ciclo académico.';
}

/* Agenda rápida del día (Fase 31): las clases de hoy (api/inicio.php,
   clases_hoy), con la activa marcada «En curso» y la próxima como
   «Próxima». */
function inicioMostrarAgenda_(res) {
  var el = document.getElementById('dash-agenda');
  if (!el) return;
  var hoy = (res && res.clases_hoy) || [];
  if (!hoy.length) {
    el.innerHTML = '<li class="desc">Hoy no hay clases programadas.</li>';
    return;
  }
  function clave(c) { return (c.nivel || '') + '|' + (c.grupo || '') + '|' + (c.inicio || ''); }
  var activa = res.clase_activa ? clave(res.clase_activa) : '';
  var proxima = res.proxima_clase ? clave(res.proxima_clase) : '';
  var html = '';
  hoy.forEach(function(c) {
    var k = clave(c);
    var marca = (k === activa) ? ' <span class="dash-agenda-marca dash-agenda-activa">En curso</span>'
      : (k === proxima) ? ' <span class="dash-agenda-marca">Próxima</span>' : '';
    html += '<li' + (k === activa ? ' class="dash-agenda-hoy"' : '') + '>'
      + escaparHtml(String(c.inicio || '').slice(0, 5) + '–' + String(c.fin || '').slice(0, 5))
      + ' · ' + escaparHtml((c.nivel || '') + ' ' + (c.grupo || ''))
      + ' · ' + escaparHtml(c.profesor || '') + marca + '</li>';
  });
  el.innerHTML = html;
}

/* Pone el valor y el subtítulo de una tarjeta KPI. */
function inicioKpi_(id, valor, sub) {
  var card = document.getElementById(id);
  if (!card) return;
  var v = card.querySelector('.dash-kpi-valor');
  var s = card.querySelector('.dash-kpi-sub');
  if (v) v.textContent = valor;
  if (s) s.textContent = sub;
}

/* KPIs con datos vivos (Fase 31): asistencia de hoy, observaciones,
   grupos activos y planeaciones. Cada llamada es independiente: si una
   falla, su tarjeta dice «Sin datos» y las demás siguen igual. */
function inicioCargarKpis_() {
  /* Asistencia de hoy (reporte diario del día, todos los niveles). */
  apiFetch('asistencia', { params: { accion: 'diario', fecha: inicioHoyISO_() } })
    .then(function(res) {
      var t = res.totales || {};
      if (res.sinRegistros || !t.total) {
        inicioKpi_('kpi-asistencia', '—', 'Sin registros hoy');
        return;
      }
      var pct = Math.round((t.presentes || 0) * 100 / t.total);
      inicioKpi_('kpi-asistencia', pct + '%', (t.presentes || 0) + ' de ' + t.total + ' presentes');
    })
    .catch(function() { inicioKpi_('kpi-asistencia', 'Sin datos', 'No se pudo cargar la asistencia de hoy'); });

  /* Observaciones: total registradas y fecha de la más reciente. */
  apiFetch('observaciones', { params: { accion: 'listar' } })
    .then(function(res) {
      var lista = res.observaciones || [];
      var total = (res.total != null) ? res.total : lista.length;
      var sub = total === 1 ? '1 registrada' : total + ' registradas';
      if (lista.length && lista[0].fecha) sub += ' · Última: ' + inicioFechaCorta_(lista[0].fecha);
      inicioKpi_('kpi-observaciones', String(total), sub);
    })
    .catch(function() { inicioKpi_('kpi-observaciones', 'Sin datos', 'No se pudieron cargar las observaciones'); });

  /* Grupos activos: grupos distintos (nivel + grado) con alumnos
     activos. Reutiliza la lista del buscador (js/app-busqueda.js)
     para no pedir el roster dos veces. */
  var prom = (typeof busquedaAlumnosCargar_ === 'function')
    ? busquedaAlumnosCargar_()
    : apiFetch('alumnos', { params: { accion: 'listar' } });
  prom.then(function(res) {
    var vistos = {};
    (res.alumnos || []).forEach(function(a) { vistos[(a.nivel || '') + '|' + (a.grado || '')] = true; });
    var n = Object.keys(vistos).length;
    var total = (res.total != null) ? res.total : (res.alumnos || []).length;
    inicioKpi_('kpi-grupos', n + (n === 1 ? ' grupo' : ' grupos'), total + ' alumnos activos');
  }).catch(function() { inicioKpi_('kpi-grupos', 'Sin datos', 'No se pudo cargar el roster'); });

  /* Planeaciones: secuencias guardadas. */
  apiFetch('planeacion', { params: { accion: 'listar' } })
    .then(function(res) {
      var total = (res.total != null) ? res.total : (res.secuencias || []).length;
      inicioKpi_('kpi-planeaciones', String(total), total === 1 ? '1 secuencia guardada' : total + ' secuencias guardadas');
    })
    .catch(function() { inicioKpi_('kpi-planeaciones', 'Sin datos', 'No se pudieron cargar las planeaciones'); });
}

/* Avance del ciclo (Fase 31): porcentaje real entre el inicio del
   ciclo (inicio_ciclo) y el fin del curso (fin_curso) que devuelve
   curso_activo. Es el avance DEL CICLO, no del trimestre: la API no
   expone los límites del trimestre. */
function inicioCargarCicloProgreso_(fechaHoy) {
  var el = document.getElementById('dash-ciclo-progreso');
  if (!el) return;
  apiFetch('calendario', { params: { accion: 'curso_activo', nivel: 'Primaria' } })
    .then(function(res) {
      var ini = res.inicio_ciclo, fin = res.fin_curso, hoy = fechaHoy || res.fecha;
      if (!ini || !fin || !hoy) { el.innerHTML = '<p class="desc">Avance del ciclo: sin datos.</p>'; return; }
      var t0 = Date.parse(ini + 'T12:00:00'), t1 = Date.parse(fin + 'T12:00:00'), th = Date.parse(hoy + 'T12:00:00');
      if (isNaN(t0) || isNaN(t1) || isNaN(th) || t1 <= t0) { el.innerHTML = '<p class="desc">Avance del ciclo: sin datos.</p>'; return; }
      var pct = Math.round(Math.min(100, Math.max(0, (th - t0) * 100 / (t1 - t0))));
      el.innerHTML = '<div class="dash-ciclo-progreso-fila"><span>Avance del ciclo</span><span>' + pct + '%</span></div>'
        + '<div class="dash-ciclo-barra"><div class="dash-ciclo-barra-lleno" style="width: ' + pct + '%"></div></div>'
        + '<p class="desc">Fin de curso: ' + escaparHtml(inicioFechaCorta_(fin)) + '</p>';
    })
    .catch(function() { el.innerHTML = '<p class="desc">Avance del ciclo: sin datos.</p>'; });
}

/* Fechas clave cercanas (Fase 31): los próximos eventos del calendario
   oficial (acción `proximos`, que ya existe). */
function inicioCargarCicloFechas_() {
  var el = document.getElementById('dash-ciclo-fechas');
  if (!el) return;
  apiFetch('calendario', { params: { accion: 'proximos', limite: 3 } })
    .then(function(res) {
      var evs = res.proximos || [];
      if (!evs.length) { el.innerHTML = '<p class="desc">Sin fechas clave cercanas.</p>'; return; }
      var html = '<p class="card-eyebrow">Fechas clave cercanas</p><ul class="dash-fechas">';
      evs.forEach(function(e) {
        html += '<li>' + escaparHtml(inicioFechaCorta_(e.inicio)) + ' · ' + escaparHtml(e.titulo || '') + '</li>';
      });
      html += '</ul>';
      el.innerHTML = html;
    })
    .catch(function() { el.innerHTML = '<p class="desc">Fechas clave: sin datos.</p>'; });
}

function cargarInicio() {
  /* V 2.16: reloj en vivo + fecha en Inicio (24 h, el único reloj). */
  if (typeof relIniciar_ === 'function') relIniciar_();
  inicioSaludo_();
  inicioCargarEtapa_();
  inicioCargarKpis_();

  apiFetch('inicio')
    .then(function(res) {
      /* Reloj de Inicio: la fecha viene del servidor; la hora en vivo
         la lleva el intervalo de app-reloj.js (reloj del dispositivo). */
      var fecha = document.getElementById('rel-fecha-inicio');
      if (fecha && res.fecha) fecha.textContent = res.fecha;
      /* La fecha discreta de la barra superior (Fase 31): la del
         servidor, igual que la de Inicio. */
      var fechaBarra = document.getElementById('barra-fecha');
      if (fechaBarra && res.fecha) fechaBarra.textContent = res.fecha;
      if (typeof relMostrarClaseInicio_ === 'function') {
        relMostrarClaseInicio_(res.clase_texto || '');
      }
      inicioMostrarAgenda_(res);
      inicioMostrarBotonAsistencia_(res.clase_activa);
      inicioMostrarPendientes_(res.pendientes);

      /* Estado del sistema (MySQL). */
      var chipA = document.getElementById('estado-alumnos');
      if (chipA) {
        chipA.className = 'estado-chip ok';
        chipA.innerHTML = '<i class="bi bi-check-circle-fill"></i> Alumnos: '
          + res.alumnos_total + ' configurados';
      }
      var chipR = document.getElementById('estado-registro');
      if (chipR) {
        chipR.className = 'estado-chip ok';
        chipR.innerHTML = '<i class="bi bi-check-circle-fill"></i> Registro de asistencia: '
          + res.asistencia_total + ' filas';
      }
      var chipB = document.getElementById('estado-basedatos');
      if (chipB) {
        chipB.className = 'estado-chip ok';
        chipB.innerHTML = '<i class="bi bi-check-circle-fill"></i> Base de datos: conectada';
      }
    })
    .catch(function(err) {
      var chipA = document.getElementById('estado-alumnos');
      if (chipA) {
        chipA.className = 'estado-chip error';
        chipA.innerHTML = '<i class="bi bi-x-circle-fill"></i> Alumnos: error (' + escaparHtml(err.message) + ')';
      }
      var chipR = document.getElementById('estado-registro');
      if (chipR) {
        chipR.className = 'estado-chip error';
        chipR.innerHTML = '<i class="bi bi-x-circle-fill"></i> Registro de asistencia: error';
      }
      if (typeof relMostrarClaseInicio_ === 'function') {
        relMostrarClaseInicio_('No se pudieron cargar los horarios: ' + err.message);
      }
      var agenda = document.getElementById('dash-agenda');
      if (agenda) agenda.innerHTML = '<li class="desc">No se pudo cargar la agenda de hoy.</li>';
      inicioMostrarBotonAsistencia_(null);
      var pend = document.getElementById('dash-pendientes');
      if (pend) pend.innerHTML = '<p class="desc">Pendientes de hoy: sin datos.</p>';
    });
}

/* Etapa del ciclo en Inicio (Fase 9; Fase 31: la tarjeta crece con el
   avance del ciclo y las fechas clave cercanas): la misma tarjeta que
   en Ahora (Fase 8, ahoraCargarEtapa_), pero en #rel-etapa-inicio.
   Si falla, la tarjeta dice que no se pudo cargar y el resto de Inicio
   sigue igual. */
function inicioCargarEtapa_() {
  var el = document.getElementById('rel-etapa-inicio');
  if (!el) return;
  apiFetch('calendario', { params: { accion: 'etapa_actual' } })
    .then(function(res) {
      var b = res.basica, d = res.bachillerato;
      var sinClases = !b.hay_clases && !d.hay_clases;
      var html = '<p class="card-eyebrow">Ciclo Escolar 2026-2027</p>'
        + '<h3 class="rel-activa-etiqueta">' + escaparHtml(b.etapa) + '</h3>'
        + '<p class="desc">Básica: <strong>' + escaparHtml(b.etapa) + '</strong>'
        + ' · Bachillerato: <strong>' + escaparHtml(d.etapa) + '</strong></p>';
      if (res.es_fin_semana) {
        html += '<p class="desc">Hoy es ' + escaparHtml(res.dia_semana) + ', no hay clases.</p>';
      } else if (sinClases) {
        html += '<p class="desc">Hoy no hay clases.</p>';
      }
      html += '<div class="dash-ciclo-progreso" id="dash-ciclo-progreso"><p class="desc">Cargando avance…</p></div>'
        + '<div class="dash-ciclo-fechas" id="dash-ciclo-fechas"><p class="desc">Cargando fechas clave…</p></div>'
        + '<a class="dash-accion" href="#calendario">Ver Calendario <i class="bi bi-arrow-right"></i></a>';
      el.innerHTML = html;
      el.classList.toggle('rel-etapa-sin-clases', sinClases);
      /* Avance y fechas clave: llamadas aparte, con su propio
         «Sin datos» si fallan. */
      inicioCargarCicloProgreso_(res.fecha);
      inicioCargarCicloFechas_();
    })
    .catch(function() {
      el.innerHTML = '<p class="card-eyebrow">Ciclo Escolar 2026-2027</p><p class="desc">No se pudo cargar la etapa del ciclo.</p>';
    });
}

/* ==========================================================================
   app-ahora.js — Vista "Ahora", Gestión Escolar V 3.1 (Fase 9) (Fase 2;
   Fase 7, planeación de la clase del día;
   Fase 8, etapa del ciclo en Ahora)
   Reloj grande en vivo, clase activa con el tiempo restante y las
   clases de hoy con su estado (activa / pasada / próxima).

   Fase 7: para la clase activa (o la próxima) se muestra su
   planeación mensual (api/planeacion.php, acción sesion_hoy). Si el
   grupo no tiene planeación mensual, no se muestra nada y Ahora
   sigue funcionando igual.

   Equivale a ViewAhora + AppReloj.js.html (V 2.16): los datos llegan de
   api/inicio.php (Fase 1), que ya calcula la clase activa, la próxima
   y las clases de hoy con la hora del servidor. El reloj en pantalla es
   el del dispositivo y se actualiza cada segundo; los datos se
   refrescan cada 60 s para que la clase activa cambie sola.
   ========================================================================== */

var ahoraIntervaloReloj_ = null;
var ahoraIntervaloDatos_ = null;

/* Color por nivel (mismo mapa que app-horarios.js). */
var AHORA_COLORES_NIVEL = {
  'Primaria': '#359043',
  'Secundaria': '#2F4993',
  'Bachillerato': '#E4151B',
  'Preescolar': '#D97706'
};

function cargarAhora() {
  ahoraIniciarReloj_();
  ahoraCargarDatos_();
  if (!ahoraIntervaloDatos_) {
    ahoraIntervaloDatos_ = setInterval(ahoraCargarDatos_, 60000);
  }
}

/* Reloj grande en vivo (reutiliza los helpers de app-reloj.js). */
function ahoraIniciarReloj_() {
  function actualizar() {
    var reloj = document.getElementById('rel-reloj-ahora');
    var fecha = document.getElementById('rel-fecha-ahora');
    var ahora = new Date();
    if (reloj && typeof relFormatoHora24_ === 'function') {
      reloj.textContent = relFormatoHora24_(ahora);
    }
    if (fecha && typeof relFormatoFecha_ === 'function') {
      fecha.textContent = relFormatoFecha_(ahora);
    }
  }
  actualizar();
  if (!ahoraIntervaloReloj_) ahoraIntervaloReloj_ = setInterval(actualizar, 1000);
}

/* Pide api/inicio.php y dibuja la clase activa + las clases de hoy. */
function ahoraCargarDatos_() {
  apiFetch('inicio')
    .then(function(res) {
      ahoraRenderActiva_(res);
      ahoraRenderHoy_(res);
      ahoraCargarEtapa_(res);
      ahoraCargarPlaneacion_(res);
    })
    .catch(function(err) {
      var el = document.getElementById('rel-activa-ahora');
      if (el) el.innerHTML = '<p class="desc">No se pudieron cargar los horarios: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* Nombre del grupo: si el grupo es igual al nivel (p. ej.
   "Bachillerato"), se muestra una sola vez (Fase 6, B5; igual que
   horNombreGrupo_ en app-horarios.js). */
function ahoraNombreGrupo_(c) {
  var nivel = (c && c.nivel) ? String(c.nivel) : '';
  var grupo = (c && c.grupo) ? String(c.grupo) : '';
  if (grupo === '' || grupo === nivel) return nivel;
  return nivel + ' ' + grupo;
}

/* Tarjeta de la clase activa (o de la próxima, si no hay activa). */
function ahoraRenderActiva_(res) {
  var el = document.getElementById('rel-activa-ahora');
  if (!el) return;
  var c = res.clase_activa;
  if (c) {
    el.innerHTML = '<p class="card-eyebrow">Clase activa ahora</p>'
      + '<h3 class="rel-activa-etiqueta">' + escaparHtml(ahoraNombreGrupo_(c)) + '</h3>'
      + '<p class="desc">' + escaparHtml(c.inicio) + '–' + escaparHtml(c.fin)
      + ' · ' + escaparHtml(c.profesor) + '</p>'
      + '<p class="rel-restante">' + escaparHtml(ahoraRestante_(c.fin)) + '</p>'
      + '<button type="button" class="btn-primary" onclick="ahoraIrATomar_()">Tomar asistencia de este grupo</button>';
  } else if (res.proxima_clase) {
    var p = res.proxima_clase;
    var dia = (res.proxima_dia && res.proxima_dia !== '') ? ' (' + res.proxima_dia + ')' : '';
    el.innerHTML = '<p class="card-eyebrow">Sin clase en este momento</p>'
      + '<h3 class="rel-activa-etiqueta">Próxima clase' + escaparHtml(dia) + '</h3>'
      + '<p class="desc">' + escaparHtml(ahoraNombreGrupo_(p))
      + ' · ' + escaparHtml(p.inicio) + '–' + escaparHtml(p.fin)
      + ' · ' + escaparHtml(p.profesor) + '</p>';
  } else {
    el.innerHTML = '<p class="card-eyebrow">Sin clase en este momento</p>'
      + '<h3 class="rel-activa-etiqueta">No hay más clases hoy</h3>'
      + '<p class="desc">Revisa los horarios de la semana en la vista Horarios.</p>';
  }
}

/* "Quedan X min" / "Queda X h Y min" hasta el fin de la clase. */
function ahoraRestante_(fin) {
  var partes = String(fin || '').split(':');
  if (partes.length < 2) return '';
  var finMin = Number(partes[0]) * 60 + Number(partes[1]);
  var ahora = new Date();
  var restan = finMin - (ahora.getHours() * 60 + ahora.getMinutes());
  if (restan <= 0) return 'Termina en menos de 1 min';
  if (restan < 60) return 'Quedan ' + restan + ' min';
  var h = Math.floor(restan / 60), m = restan % 60;
  return 'Queda ' + h + ' h' + (m ? ' ' + m + ' min' : '');
}

/* Lista de las clases de hoy con su estado. */
function ahoraRenderHoy_(res) {
  var cont = document.getElementById('rel-hoy-ahora');
  if (!cont) return;
  var clases = res.clases_hoy || [];
  if (!clases.length) {
    cont.innerHTML = '<p class="desc">No hay clases hoy.</p>';
    return;
  }
  var ahora = new Date();
  var minutos = ahora.getHours() * 60 + ahora.getMinutes();
  function aMin(hhmm) {
    var p = String(hhmm || '').split(':');
    return Number(p[0]) * 60 + Number(p[1]);
  }
  var html = '<ul class="rel-hoy-lista">';
  clases.forEach(function(c) {
    var ini = aMin(c.inicio), fin = aMin(c.fin);
    var estado = '', clase = '';
    if (res.clase_activa && c.nivel === res.clase_activa.nivel
        && c.grupo === res.clase_activa.grupo && c.inicio === res.clase_activa.inicio) {
      estado = 'Activa ahora'; clase = ' rel-hoy-activa';
    } else if (fin <= minutos) {
      estado = 'Terminada'; clase = ' rel-hoy-pasada';
    } else {
      estado = 'Próxima';
    }
    var color = AHORA_COLORES_NIVEL[c.nivel] || '#64748B';
    html += '<li class="rel-hoy-item' + clase + '">'
      + '<span class="rel-hoy-hora">' + escaparHtml(c.inicio) + '–' + escaparHtml(c.fin) + '</span>'
      + '<span class="rel-hoy-grupo"><span class="rel-hoy-color" style="background:' + color + '"></span>'
      + escaparHtml(ahoraNombreGrupo_(c)) + '</span>'
      + '<span class="rel-hoy-profesor">' + escaparHtml(c.profesor) + '</span>'
      + '<span class="rel-hoy-estado">' + estado + '</span></li>';
  });
  html += '</ul>';
  cont.innerHTML = html;
}

/* Ir a Tomar asistencia con el grupo de la clase activa ya elegido. */
function ahoraIrATomar_() {
  apiFetch('inicio')
    .then(function(res) {
      var c = res.clase_activa;
      if (c) {
        try { sessionStorage.setItem('f2_asis_pre', JSON.stringify({ nivel: c.nivel, grupo: c.grupo })); } catch (e) {}
      }
      ahoraIrAAsistencia_();
    })
    .catch(function() {
      ahoraIrAAsistencia_();
    });
}

/* Cambia a la vista Asistencia (por hash; si ya se está ahí, directo). */
function ahoraIrAAsistencia_() {
  if ((window.location.hash || '') === '#asistencia') {
    mostrarVista('asistencia');
  } else {
    /* El hashchange dispara mostrarVista('asistencia'). */
    window.location.hash = '#asistencia';
  }
}

/* ---------------- Fase 7: planeación de la clase del día ---------------- */

/* Fecha (AAAA-MM-DD) de la clase activa o de la próxima: hoy para la
   activa; para la próxima, el día que indica res.proxima_dia (hoy si
   es hoy, si no el próximo día de la semana con ese nombre). */
function ahoraFechaClase_(res) {
  var hoy = new Date();
  function aISO(d) {
    function dos(n) { return (n < 10 ? '0' : '') + n; }
    return d.getFullYear() + '-' + dos(d.getMonth() + 1) + '-' + dos(d.getDate());
  }
  if (res.clase_activa) return aISO(hoy);
  var dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
  var idx = dias.indexOf(res.proxima_dia || '');
  if (idx < 0) return aISO(hoy);
  var dif = (idx - hoy.getDay() + 7) % 7;
  var f = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate() + dif);
  return aISO(f);
}

/* Fecha larga en español: «martes 10 de noviembre de 2026». */
function ahoraFechaLarga_(fechaISO) {
  var partes = String(fechaISO || '').split('-');
  if (partes.length !== 3) return String(fechaISO || '');
  var meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
  var dias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
  var d = new Date(Number(partes[0]), Number(partes[1]) - 1, Number(partes[2]));
  return dias[d.getDay()] + ' ' + Number(partes[2]) + ' de ' + meses[Number(partes[1]) - 1] + ' de ' + partes[0];
}

/* Pide la sesión mensual del grupo de la clase activa/próxima. Si el
   grupo no tiene planeación mensual, la tarjeta muestra «No hay plan
   para el dia» (Fase 11); Ahora sigue mostrando lo que ya mostraba. */
function ahoraCargarPlaneacion_(res) {
  var cont = document.getElementById('rel-planeacion-ahora');
  if (!cont) return;
  cont.innerHTML = '';
  var c = res.clase_activa || res.proxima_clase;
  if (!c) return;
  var fecha = ahoraFechaClase_(res);
  apiFetch('planeacion', {
    params: { accion: 'sesion_hoy', nivel: c.nivel, grado: c.grupo, fecha: fecha }
  })
    .then(function(r) {
      ahoraRenderPlaneacion_(r, c, fecha, !!res.clase_activa);
    })
    .catch(function() {
      /* Fase 11: si el endpoint falla, la tarjeta muestra el mensaje
         en lugar de quedar vacía. */
      ahoraRenderPlaneacion_(null, c, fecha, !!res.clase_activa);
    });
}

/* Dibuja la tarjeta «Secuencia didáctica» junto a la clase activa
   (Fase 11). Si no hay secuencia para el día de la clase — no hay
   planeación, no hay sesión hoy ni más adelante, o falló la consulta —
   muestra el texto exacto «No hay plan para el dia». Si el día está
   marcado sin sesión (CTE/suspensión), se muestra ese motivo: sí hay
   plan para hoy, dice que no hay sesión. */
function ahoraRenderPlaneacion_(r, clase, fecha, esActiva) {
  var cont = document.getElementById('rel-planeacion-ahora');
  if (!cont) return;
  var html = '<div class="card rel-activa-card">'
    + '<p class="card-eyebrow">Secuencia didáctica · ' + escaparHtml(ahoraNombreGrupo_(clase)) + '</p>';
  if (!r || !r.hayPlaneacion || !r.planeacion) {
    html += '<h3 class="rel-activa-etiqueta">No hay plan para el dia</h3>'
      + '<p class="desc">Este grupo no tiene secuencia didáctica para hoy.</p>';
    html += '</div>';
    cont.innerHTML = html;
    return;
  }
  var p = r.planeacion;
  var s = r.sesion;
  if (r.estado === 'hoy' && s && !s.sin_sesion) {
    /* Fase 47: secuencia de periodo (bloque, N de M, hora, realizada). */
    var esPeriodo = p.tipo === 'periodo';
    html += '<h3 class="rel-activa-etiqueta">' + escaparHtml(p.materia || '') + ' — ' + escaparHtml(p.proyecto || '') + '</h3>'
      + '<p class="desc">' + escaparHtml(esPeriodo ? (p.periodo || '') : (p.mes || '')) + ' ' + escaparHtml(p.cicloEscolar ? String(p.cicloEscolar).slice(0, 4) : '') + '</p>'
      + '<p class="desc"><strong>' + escaparHtml(ahoraFechaLarga_(s.fecha)) + ' · Sesión ' + escaparHtml(String(s.n || ''))
      + (esPeriodo && s.totalSesiones ? ' de ' + escaparHtml(String(s.totalSesiones)) : '')
      + (esPeriodo && s.bloque ? ' · ' + escaparHtml(s.bloque) : '')
      + (esPeriodo && s.hora ? ' · ' + escaparHtml(s.hora) + ' h' : '')
      + '</strong><br>'
      + escaparHtml(s.tema_manual || s.tema || '') + (s.pagina ? ' (Pág. ' + escaparHtml(s.pagina) + ')' : '') + '</p>'
      + (esPeriodo && s.realizada ? '<p class="desc"><strong>Sesión realizada</strong>' + (s.realizadaEn ? ' el ' + escaparHtml(s.realizadaEn) : '') + '.</p>' : '')
      + (esPeriodo && s.observacion ? '<p class="desc"><strong>Observación:</strong> ' + escaparHtml(s.observacion) + '</p>' : '');
    if (s.inicio) html += '<p class="desc"><strong>Inicio:</strong> ' + escaparHtml(s.inicio) + '</p>';
    if (s.desarrollo) html += '<p class="desc"><strong>Desarrollo:</strong> ' + escaparHtml(s.desarrollo) + '</p>';
    if (s.cierre) html += '<p class="desc"><strong>Cierre:</strong> ' + escaparHtml(s.cierre) + '</p>';
    if (s.producto || s.evaluacion) {
      html += '<p class="desc">';
      if (s.producto) html += '<strong>Producto:</strong> ' + escaparHtml(s.producto);
      if (s.producto && s.evaluacion) html += '<br>';
      if (s.evaluacion) html += '<strong>Evaluación:</strong> ' + escaparHtml(s.evaluacion);
      html += '</p>';
    }
  } else if (r.estado === 'hoy' && s && s.sin_sesion) {
    html += '<h3 class="rel-activa-etiqueta">' + escaparHtml(p.materia || '') + ' — ' + escaparHtml(p.proyecto || '') + '</h3>'
      + '<p class="desc">' + escaparHtml(ahoraFechaLarga_(s.fecha)) + ' — Hoy no hay sesión: '
      + escaparHtml(s.motivo || 'Suspensión') + '.</p>';
  } else {
    /* Fase 11: estado «proxima» o «sin_mas» — no hay sesión para el
       día de la clase: el mensaje exacto, no la próxima sesión. */
    html += '<h3 class="rel-activa-etiqueta">No hay plan para el dia</h3>'
      + '<p class="desc">No hay sesión programada para este día.</p>';
  }
  if (p.tipo === 'periodo' && s && s.plan) {
    html += '<details class="plp-plan-ahora"><summary>Ver plan diario</summary><pre>' + escaparHtml(s.plan) + '</pre></details> ';
  }
  if (p.docUrl) html += '<a class="btn-accent" href="' + escaparHtml(p.docUrl) + '" target="_blank" rel="noopener">' + (p.tipo === 'periodo' ? 'Ver secuencia completa' : 'Ver planeación completa') + '</a> ';
  if (p.tienePlanes && p.docPlanesUrl) html += '<a class="btn-accent" href="' + escaparHtml(p.docPlanesUrl) + '" target="_blank" rel="noopener">Ver plan diario</a>';
  html += '</div>';
  cont.innerHTML = html;
}

/* Etapa del ciclo en Ahora (Fase 8): en qué etapa estamos y, pasada la
   fecha de fin del curso de un nivel, sus clases ya no aparecen
   (regla «el horario también acaba»). */
function ahoraCargarEtapa_(resInicio) {
  var el = document.getElementById('rel-etapa-ahora');
  apiFetch('calendario', { params: { accion: 'etapa_actual' } })
    .then(function(res) {
      var b = res.basica, d = res.bachillerato;
      var sinClases = !b.hay_clases && !d.hay_clases;
      var html = '<p class="card-eyebrow">Etapa del ciclo escolar 2026-2027</p>'
        + '<h3 class="rel-activa-etiqueta">' + escaparHtml(b.etapa) + '</h3>'
        + '<p class="desc">Básica: <strong>' + escaparHtml(b.etapa) + '</strong>'
        + ' · Bachillerato: <strong>' + escaparHtml(d.etapa) + '</strong></p>';
      if (res.es_fin_semana) {
        html += '<p class="desc">Hoy es ' + escaparHtml(res.dia_semana) + ', no hay clases.</p>';
      } else if (sinClases) {
        html += '<p class="desc">Hoy no hay clases.</p>';
      }
      if (!b.curso_activo) {
        html += '<p class="desc">El curso de Básica terminó el 9 jul 2027: sus horarios acabaron.</p>';
      }
      if (!d.curso_activo) {
        html += '<p class="desc">El curso de Bachillerato terminó el 13 jul 2027: sus horarios acabaron.</p>';
      }
      if (el) {
        el.innerHTML = html;
        el.classList.toggle('rel-etapa-sin-clases', sinClases);
      }
      ahoraFiltrarPorFinDeCurso_(resInicio, res);
    })
    .catch(function() {
      if (el) el.innerHTML = '<p class="desc">No se pudo cargar la etapa del ciclo.</p>';
    });
}

/* Quita de Ahora las clases cuyo curso ya terminó (su horario acabó).
   Se aplica a la clase activa, a la próxima y a la lista de hoy. */
function ahoraFiltrarPorFinDeCurso_(resInicio, resEtapa) {
  function activo(nivel) {
    if (nivel === 'Bachillerato') return !!resEtapa.bachillerato.curso_activo;
    return !!resEtapa.basica.curso_activo;
  }
  var seAnulo = false;
  if (resInicio.clase_activa && !activo(resInicio.clase_activa.nivel)) {
    resInicio.clase_activa = null;
    seAnulo = true;
  }
  if (resInicio.proxima_clase && !activo(resInicio.proxima_clase.nivel)) {
    resInicio.proxima_clase = null;
    seAnulo = true;
  }
  /* Fase 9 (R2 de la merge-spec): si la clase activa o la próxima ya no
     existe porque su curso terminó, su tarjeta de planeación tampoco
     debe quedar visible. */
  if (seAnulo) {
    var contPla = document.getElementById('rel-planeacion-ahora');
    if (contPla) contPla.innerHTML = '';
  }
  if (resInicio.clases_hoy) {
    resInicio.clases_hoy = resInicio.clases_hoy.filter(function(c) { return activo(c.nivel); });
  }
  ahoraRenderActiva_(resInicio);
  ahoraRenderHoy_(resInicio);
}

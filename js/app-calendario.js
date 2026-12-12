/* ==========================================================================
   app-calendario.js — Vista "Calendario", Gestión Escolar V 3.1 (Fase 8; Fase 9)
   Calendario escolar oficial 2026-2027, interactivo: cuadrícula mensual
   navegable, día actual marcado, días con eventos en su color oficial,
   clic en un día para ver su detalle, leyenda, filtro por tipo y por
   calendario (Básica / Bachillerato DGB), próximos eventos y fechas clave.

   Los datos llegan de api/calendario.php (solo lectura; los datos viven
   en api/calendario_datos.php, no en MySQL). La vista NO filtra por
   nivel: el calendario oficial es el mismo para preescolar, primaria y
   secundaria; el de Bachillerato (DGB) se muestra junto al de Básica y
   se puede filtrar con el selector.

   Fase 35: la leyenda desambigua las etiquetas que existen en los dos
   calendarios («Suspensión de labores docentes», «Vacaciones») con
   «· Básica» / «· Bachillerato»; los botones y las pastillas ya no se
   estiran a todo el ancho (width: auto en styles.css).
   ========================================================================== */

/* Estado de la vista. El ciclo va de ago 2026 a jul 2027. */
var calAnio_ = 0;
var calMes_ = 0;
var calCalendario_ = 'ambos';
var calFiltroTipo_ = '';
var calDiaSel_ = '';
var calDatosMes_ = null;
var calLeyenda_ = [];

var CAL_MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
var CAL_DIAS_SEM = ['D', 'L', 'M', 'M', 'J', 'V', 'S'];

/* Entrada de la vista (la llama mostrarVista cuando vista === 'calendario'). */
function cargarCalendario() {
  var hoy = new Date();
  if (!calAnio_) {
    calAnio_ = hoy.getFullYear();
    calMes_ = hoy.getMonth() + 1;
    calDiaSel_ = calFechaISO_(hoy);
  }
  /* Fuera del ciclo, empieza en el mes del inicio de clases. */
  if (calAnio_ < 2026 || (calAnio_ === 2026 && calMes_ < 8) || calAnio_ > 2027 || (calAnio_ === 2027 && calMes_ > 7)) {
    calAnio_ = 2026; calMes_ = 8;
  }
  calCargarMes_();
  calCargarProximos_();
  calCargarFechasClave_();
}

function calFechaISO_(d) {
  function p(n) { return (n < 10 ? '0' : '') + n; }
  return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
}

/* ---------- Mes ---------- */

function calCargarMes_() {
  var titulo = document.getElementById('cal-mes-titulo');
  if (titulo) titulo.textContent = CAL_MESES[calMes_ - 1] + ' de ' + calAnio_;
  apiFetch('calendario', { params: { accion: 'mes', anio: calAnio_, mes: calMes_, calendario: calCalendario_ } })
    .then(function(res) {
      calDatosMes_ = res;
      calLeyenda_ = res.leyenda || [];
      calRenderRejilla_();
      calRenderLeyenda_();
      calRenderDetalleDia_();
      calActualizarBotonesMes_();
    })
    .catch(function(err) {
      var el = document.getElementById('cal-rejilla');
      if (el) el.innerHTML = '<p class="desc">No se pudo cargar el calendario: ' + escaparHtml(err.message) + '</p>';
    });
}

function calActualizarBotonesMes_() {
  var ant = document.getElementById('cal-btn-ant');
  var sig = document.getElementById('cal-btn-sig');
  var esPrimero = (calAnio_ === 2026 && calMes_ === 8);
  var esUltimo = (calAnio_ === 2027 && calMes_ === 7);
  if (ant) ant.disabled = esPrimero;
  if (sig) sig.disabled = esUltimo;
}

function calCambiarMes_(delta) {
  var m = calMes_ + delta;
  var a = calAnio_;
  if (m < 1) { m = 12; a -= 1; }
  if (m > 12) { m = 1; a += 1; }
  if (a < 2026 || (a === 2026 && m < 8) || a > 2027 || (a === 2027 && m > 7)) return;
  calAnio_ = a; calMes_ = m;
  calCargarMes_();
}

function calIrAHoy_() {
  var hoy = new Date();
  calAnio_ = hoy.getFullYear();
  calMes_ = hoy.getMonth() + 1;
  calDiaSel_ = calFechaISO_(hoy);
  calCargarMes_();
}

/* ---------- Rejilla ---------- */

function calRenderRejilla_() {
  var cont = document.getElementById('cal-rejilla');
  if (!cont || !calDatosMes_) return;
  var res = calDatosMes_;
  var hoy = res.hoy || '';
  var dias = res.dias || {};

  var html = '<div class="cal-semana">';
  CAL_DIAS_SEM.forEach(function(d) { html += '<div class="cal-sem-dia">' + d + '</div>'; });
  html += '</div><div class="cal-grid">';

  /* Huecos antes del día 1 (la semana empieza en domingo). */
  var i;
  for (i = 0; i < res.primer_dia_semana; i++) {
    html += '<div class="cal-celda cal-celda-vacia"></div>';
  }
  for (var dia = 1; dia <= res.dias_en_mes; dia++) {
    var fecha = res.anio + '-' + (res.mes < 10 ? '0' : '') + res.mes + '-' + (dia < 10 ? '0' : '') + dia;
    var evs = dias[fecha] || [];
    var evsVis = calFiltrarEventosDia_(evs);
    var clases = ['cal-celda'];
    var estilo = '';
    var extra = '';
    if (fecha === hoy) clases.push('cal-hoy');
    if (fecha === calDiaSel_) clases.push('cal-sel');
    if (!evsVis.length) {
      /* Sin eventos (o todos filtrados): celda normal. */
    } else {
      var primero = evsVis[0];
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
      if (evsVis.length > 1) clases.push('cal-varios');
    }
    html += '<button type="button" class="' + clases.join(' ') + '" style="' + estilo + '" onclick="calSeleccionarDia_(\'' + fecha + '\')" title="' + escaparHtml(calTitulosDia_(evsVis)) + '">'
      + '<span class="cal-num" style="' + extra + '">' + dia + '</span>'
      + (evsVis.length > 1 ? '<span class="cal-puntos">' + evsVis.length + '</span>' : '')
      + '</button>';
  }
  html += '</div>';
  cont.innerHTML = html;
}

/* Eventos del día que pasan el filtro de tipo (si hay uno). */
function calFiltrarEventosDia_(evs) {
  if (!calFiltroTipo_) return evs;
  return (evs || []).filter(function(e) { return e.tipo === calFiltroTipo_; });
}

function calTitulosDia_(evs) {
  return (evs || []).map(function(e) { return e.titulo; }).join(' · ');
}

/* ---------- Detalle del día ---------- */

function calSeleccionarDia_(fecha) {
  calDiaSel_ = fecha;
  calRenderRejilla_();
  calRenderDetalleDia_();
}

function calRenderDetalleDia_() {
  var cont = document.getElementById('cal-detalle-dia');
  if (!cont || !calDatosMes_) return;
  var fecha = calDiaSel_ || calDatosMes_.hoy || '';
  var evs = (calDatosMes_.dias || {})[fecha] || [];
  var evsVis = calFiltrarEventosDia_(evs);
  var partes = fecha.split('-');
  var titulo = 'Sin fecha';
  if (partes.length === 3) {
    titulo = Number(partes[2]) + ' de ' + CAL_MESES[Number(partes[1]) - 1] + ' de ' + partes[0];
  }
  var html = '<h3 class="cal-detalle-titulo">' + escaparHtml(titulo) + '</h3>';
  if (!evsVis.length) {
    html += '<p class="desc">Día de clases (sin eventos del calendario oficial).</p>';
  } else {
    html += '<ul class="cal-detalle-lista">';
    evsVis.forEach(function(e) {
      var chip = '';
      if (e.color) {
        chip = '<span class="cal-chip" style="background:' + escaparHtml(e.color) + ';color:' + escaparHtml(e.texto || '#111111') + ';' + (e.borde ? 'box-shadow: inset 0 0 0 2px ' + escaparHtml(e.borde) + ';' : '') + '">&nbsp;</span>';
      } else if (e.borde) {
        chip = '<span class="cal-chip" style="background:#fff;border:2px solid ' + escaparHtml(e.borde) + ';">&nbsp;</span>';
      } else {
        chip = '<span class="cal-chip" style="background:#fff;border:2px solid #111;">&nbsp;</span>';
      }
      html += '<li>' + chip + '<span><strong>' + escaparHtml(e.titulo) + '</strong>'
        + ' <span class="cal-cal-tag">' + escaparHtml(e.calendario === 'dgb' ? 'Bachillerato' : 'Básica') + '</span></span></li>';
    });
    html += '</ul>';
  }
  /* Etapa de ese día (Básica y Bachillerato). */
  apiFetch('calendario', { params: { accion: 'etapa_actual', fecha: fecha } })
    .then(function(res) {
      var extra = '<p class="desc">Etapa: <strong>' + escaparHtml(res.basica.etapa) + '</strong> (Básica)'
        + ' · <strong>' + escaparHtml(res.bachillerato.etapa) + '</strong> (Bachillerato).</p>';
      cont.innerHTML = html + extra;
    })
    .catch(function() {
      cont.innerHTML = html;
    });
  cont.innerHTML = html;
}

/* ---------- Leyenda y filtros ---------- */

function calRenderLeyenda_() {
  var cont = document.getElementById('cal-leyenda');
  if (!cont) return;
  /* Fase 35: la misma etiqueta puede existir en los dos calendarios
     («Suspensión de labores docentes», «Vacaciones») y salía dos
     veces sin distinguirse. Cuando una etiqueta está en Básica y en
     Bachillerato, la pastilla añade «· Básica» / «· Bachillerato»
     (igual que ya hace el selector de filtro); si es única, se deja
     sola para no alargar las pastillas. */
  var porEtiqueta = {};
  (calLeyenda_ || []).forEach(function(t) {
    var cals = porEtiqueta[t.etiqueta] || {};
    cals[t.calendario === 'dgb' ? 'Bachillerato' : 'Básica'] = true;
    porEtiqueta[t.etiqueta] = cals;
  });
  var html = '';
  (calLeyenda_ || []).forEach(function(t) {
    var etiqueta = t.etiqueta;
    var cals = porEtiqueta[etiqueta] || {};
    if (cals['Básica'] && cals['Bachillerato']) {
      etiqueta += ' · ' + (t.calendario === 'dgb' ? 'Bachillerato' : 'Básica');
    }
    var chip = '';
    if (t.color) {
      chip = '<span class="cal-chip" style="background:' + escaparHtml(t.color) + ';color:' + escaparHtml(t.texto || '#111111') + ';' + (t.borde ? 'box-shadow: inset 0 0 0 2px ' + escaparHtml(t.borde) + ';' : '') + '">&nbsp;</span>';
    } else if (t.borde) {
      chip = '<span class="cal-chip" style="background:#fff;border:2px solid ' + escaparHtml(t.borde) + ';">&nbsp;</span>';
    } else {
      chip = '<span class="cal-chip" style="background:#fff;border:2px solid #111;">&nbsp;</span>';
    }
    html += '<button type="button" class="cal-leyenda-item' + (calFiltroTipo_ === t.tipo ? ' cal-leyenda-activa' : '') + '" onclick="calFiltrarTipo_(\'' + t.tipo + '\')" title="Filtrar por este tipo">' + chip + escaparHtml(etiqueta) + '</button>';
  });
  cont.innerHTML = html;
  calRenderFiltroTipo_();
}

function calRenderFiltroTipo_() {
  var sel = document.getElementById('cal-filtro-tipo');
  if (!sel) return;
  var actual = calFiltroTipo_;
  var html = '<option value="">Todos los tipos</option>';
  (calLeyenda_ || []).forEach(function(t) {
    html += '<option value="' + escaparHtml(t.tipo) + '"' + (actual === t.tipo ? ' selected' : '') + '>' + escaparHtml(t.etiqueta) + ' (' + (t.calendario === 'dgb' ? 'Bachillerato' : 'Básica') + ')</option>';
  });
  sel.innerHTML = html;
}

function calFiltrarTipo_(tipo) {
  calFiltroTipo_ = (calFiltroTipo_ === tipo) ? '' : tipo;
  calRenderRejilla_();
  calRenderLeyenda_();
  calRenderDetalleDia_();
}

function calCambiarCalendario_(valor) {
  calCalendario_ = valor || 'ambos';
  calCargarMes_();
  calCargarProximos_();
  calCargarFechasClave_();
}

/* ---------- Próximos eventos ---------- */

function calCargarProximos_() {
  var cont = document.getElementById('cal-proximos');
  if (!cont) return;
  var hoy = calFechaISO_(new Date());
  apiFetch('calendario', { params: { accion: 'proximos', fecha: hoy, calendario: calCalendario_, limite: 8 } })
    .then(function(res) {
      var items = res.proximos || [];
      if (!items.length) {
        cont.innerHTML = '<p class="desc">No hay más eventos en el ciclo.</p>';
        return;
      }
      var html = '<ul class="cal-prox-lista">';
      items.forEach(function(e) {
        var rango = calRangoTexto_(e.inicio, e.fin);
        var chip = e.color
          ? '<span class="cal-chip" style="background:' + escaparHtml(e.color) + ';color:' + escaparHtml(e.texto || '#111111') + ';">&nbsp;</span>'
          : '<span class="cal-chip" style="background:#fff;border:2px solid ' + escaparHtml(e.borde || '#111') + ';">&nbsp;</span>';
        html += '<li>' + chip + '<span><strong>' + escaparHtml(rango) + '</strong> — ' + escaparHtml(e.titulo)
          + ' <span class="cal-cal-tag">' + escaparHtml(e.calendario === 'dgb' ? 'Bachillerato' : 'Básica') + '</span>'
          + (e.en_curso ? ' <span class="cal-en-curso">En curso</span>' : '') + '</span></li>';
      });
      html += '</ul>';
      cont.innerHTML = html;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron cargar los próximos eventos: ' + escaparHtml(err.message) + '</p>';
    });
}

function calRangoTexto_(inicio, fin) {
  function fmt(f) {
    var p = f.split('-');
    return Number(p[2]) + ' ' + CAL_MESES[Number(p[1]) - 1].slice(0, 3) + ' ' + p[0];
  }
  if (inicio === fin) return fmt(inicio);
  return fmt(inicio) + ' – ' + fmt(fin);
}

/* ---------- Fechas clave ---------- */

function calCargarFechasClave_() {
  var cont = document.getElementById('cal-fechas-clave');
  if (!cont) return;
  apiFetch('calendario', { params: { accion: 'fechas_clave', calendario: calCalendario_ } })
    .then(function(res) {
      var items = res.fechas_clave || [];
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
        var titulo = CAL_MESES[Number(p[1]) - 1] + ' de ' + p[0];
        html += '<details class="cal-mes-detalle"><summary>' + escaparHtml(titulo) + ' (' + porMes[clave].length + ')</summary><ul class="cal-prox-lista">';
        porMes[clave].forEach(function(e) {
          var chip = e.color
            ? '<span class="cal-chip" style="background:' + escaparHtml(e.color) + ';color:' + escaparHtml(e.texto || '#111111') + ';">&nbsp;</span>'
            : '<span class="cal-chip" style="background:#fff;border:2px solid ' + escaparHtml(e.borde || '#111') + ';">&nbsp;</span>';
          html += '<li>' + chip + '<span><strong>' + escaparHtml(calRangoTexto_(e.inicio, e.fin)) + '</strong> — ' + escaparHtml(e.titulo)
            + ' <span class="cal-cal-tag">' + escaparHtml(e.calendario === 'dgb' ? 'Bachillerato' : 'Básica') + '</span></span></li>';
        });
        html += '</ul></details>';
      });
      cont.innerHTML = html;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron cargar las fechas clave: ' + escaparHtml(err.message) + '</p>';
    });
}

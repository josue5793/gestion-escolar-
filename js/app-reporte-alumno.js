/* ==========================================================================
   app-reporte-alumno.js — Vista Reportes, Gestión Escolar V 3.1 (Fase 13)
   Reporte por alumno: calificaciones, asistencia y observaciones de un
   periodo, con botón para imprimir / guardar como PDF.

   Equivale a AppReporteAlumno.js.html (V 2.11) contra
   api/reporte-alumno.php. Selectores en cascada Nivel → Grado → Alumno;
   el periodo va por defecto en Segundo Trimestre.

   PRIORIDAD (pedido de Josué, 7 dic 2026): la ASISTENCIA debe mostrarse
   siempre, aunque el alumno no tenga calificaciones ni observaciones.
   Sin calificaciones se muestra "sin calificaciones" y sin observaciones
   "sin observaciones", pero el reporte se pinta igual.

   Fase 13: repVerReporteDe_ abre el reporte de un alumno desde la
   vista Alumnos (preselecciona nivel, grado y alumno y carga el
   reporte). cargarReporteAlumno y repCargarAlumnos devuelven su
   promesa para poder encadenar ese salto sin duplicar lógica.
   Fase 14: la tabla de calificaciones del reporte tiene columna
   «Comentario» (la API ya devolvía `observacion` por calificación;
   solo faltaba mostrarla). Ahí se ven los comentarios escritos en
   la pestaña Tabla de Calificaciones.
   Fase 20: pestaña «Asistencia diaria» (reporte diario de asistencia
   por grupo, con todos los comentarios del día).
   ========================================================================== */

var repFiltrosCargados_ = false;
var repAlumnos_ = [];           /* Alumnos del grupo elegido. */
var repReporte_ = null;         /* Último reporte cargado. */

/* "yyyy-MM-dd" → "dd/mm/yyyy" (como asisFechaCorta_ en app-asistencia). */
function repFechaCorta_(f) {
  var p = String(f || '').split('-');
  if (p.length === 3 && p[0].length === 4) return p[2] + '/' + p[1] + '/' + p[0];
  return String(f || '');
}

/* ---------------- Entrada a la vista ---------------- */
/* Devuelve la promesa de la carga de filtros (Fase 13: repVerReporteDe_
   la encadena para preseleccionar antes de cargar el reporte). */
function cargarReporteAlumno() {
  var selPeriodo = document.getElementById('rep-periodo');
  return apiFetch('reporte-alumno', { params: { accion: 'alumnos' } })
    .then(function(res) {
      if (res.filtros) {
        if (!repFiltrosCargados_) {
          llenarSelect_('rep-nivel', res.filtros.niveles, 'Elige el nivel');
          llenarSelect_('rep-grado', res.filtros.grados, 'Elige el grado');
          llenarSelect_('rep-periodo', res.filtros.periodos, 'Elige el periodo');
          repFiltrosCargados_ = true;
        }
        /* Periodo por defecto: Segundo Trimestre. */
        if (selPeriodo && !selPeriodo.value) {
          for (var i = 0; i < selPeriodo.options.length; i++) {
            if (selPeriodo.options[i].value === 'Segundo Trimestre') {
              selPeriodo.value = 'Segundo Trimestre';
              break;
            }
          }
        }
      }
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

/* Al cambiar el nivel, el grado anterior ya no vale: reiniciarlo,
   refrescar los grados de ese nivel y limpiar el alumno y el reporte. */
function repAlCambiarNivel() {
  var selGrado = document.getElementById('rep-grado');
  var selAlumno = document.getElementById('rep-alumno');
  var cont = document.getElementById('rep-resultado');
  if (selGrado) selGrado.value = '';
  if (selAlumno) llenarSelect_('rep-alumno', [], 'Elige primero el nivel y el grado');
  if (cont) cont.innerHTML = '<p class="desc">Elige el nivel, el grado, el periodo y el alumno para ver su reporte.</p>';
  repAlumnos_ = [];
  repReporte_ = null;
  repRefrescarGrados_();
}

/* Vuelve a pedir los grados del nivel actual y rellena el select de
   grado. Sin nivel, devuelve todos los grados (estado inicial). */
function repRefrescarGrados_() {
  var selNivel = document.getElementById('rep-nivel');
  var selGrado = document.getElementById('rep-grado');
  var nivel = selNivel ? selNivel.value : '';
  var params = { accion: 'alumnos' };
  if (nivel) params.nivel = nivel;
  apiFetch('reporte-alumno', { params: params })
    .then(function(res) {
      /* Solo aplicar si el nivel no cambió mientras se pedía. */
      if (!selGrado || !selNivel || selNivel.value !== nivel) return;
      if (res.filtros) {
        var actual = selGrado.value;
        llenarSelect_('rep-grado', res.filtros.grados, 'Elige el grado');
        selGrado.value = actual;
      }
    })
    .catch(function() { /* Si falla, el grado queda como estaba. */ });
}

/* Al cambiar nivel o grado se recarga la lista de alumnos.
   Devuelve la promesa de la carga (Fase 13: repVerReporteDe_ la
   encadena); undefined si falta nivel o grado (no hay nada que pedir). */
function repCargarAlumnos() {
  var selNivel = document.getElementById('rep-nivel');
  var selGrado = document.getElementById('rep-grado');
  var selAlumno = document.getElementById('rep-alumno');
  var cont = document.getElementById('rep-resultado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  repAlumnos_ = [];
  repReporte_ = null;
  if (selAlumno) {
    llenarSelect_('rep-alumno', [], 'Elige primero el nivel y el grado');
  }
  if (cont) cont.innerHTML = '<p class="desc">Elige el nivel, el grado, el periodo y el alumno para ver su reporte.</p>';
  if (!nivel || !grado) return;
  return apiFetch('reporte-alumno', { params: { accion: 'alumnos', nivel: nivel, grado: grado } })
    .then(function(res) {
      repAlumnos_ = res.alumnos || [];
      var items = repAlumnos_.map(function(a) {
        return { value: a.nombre + '|' + a.apellidos, text: a.apellidos + ' ' + a.nombre };
      });
      llenarSelect_('rep-alumno', items, 'Elige el alumno');
    })
    .catch(function(err) {
      showToast('No se pudo cargar la lista de alumnos: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Cargar el reporte ---------------- */
function repCargarReporte() {
  var selNivel = document.getElementById('rep-nivel');
  var selGrado = document.getElementById('rep-grado');
  var selPeriodo = document.getElementById('rep-periodo');
  var selAlumno = document.getElementById('rep-alumno');
  var cont = document.getElementById('rep-resultado');
  var estado = document.getElementById('rep-estado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var clave = selAlumno ? selAlumno.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([nivel, grado, periodo, clave], estado,
      'Elige el nivel, el grado, el periodo y el alumno.')) {
    if (cont) cont.innerHTML = '';
    return;
  }
  var partes = clave.split('|');
  var nombre = partes[0] || '';
  var apellidos = partes.slice(1).join('|') || '';
  if (cont) cont.innerHTML = '<p class="desc">Cargando reporte…</p>';
  apiFetch('reporte-alumno', {
    params: { accion: 'reporte', nivel: nivel, grado: grado, periodo: periodo,
              nombre: nombre, apellidos: apellidos }
  })
    .then(function(res) {
      repReporte_ = res;
      repPintarReporte_(res);
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar el reporte: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* ---------------- Salto desde la vista Alumnos (Fase 13) ---------------- */
/* Abre el reporte de un alumno sin pasar por los selectores: va a la
   vista Reportes (pestaña «Por alumno»), preselecciona nivel, grado y
   alumno, y carga su reporte con repCargarReporte() (la misma lógica
   del botón «Ver reporte»; aquí no se duplica nada del reporte).
   El periodo es el que ya trae el reporte por defecto (Segundo
   Trimestre, el periodo activo). La carga de filtros se hace dos
   veces (una la dispara mostrarVista y otra esta función), pero es la
   misma petición pequeña e idempotente: el llenado solo ocurre la
   primera vez (repFiltrosCargados_) y no pisa los valores que se
   fijan después. */
function repVerReporteDe_(nivel, grado, nombre, apellidos) {
  mostrarVista('reporte');
  repMostrarTab('alumno');
  Promise.resolve(cargarReporteAlumno()).then(function() {
    var selNivel = document.getElementById('rep-nivel');
    var selGrado = document.getElementById('rep-grado');
    if (selNivel) selNivel.value = nivel;
    if (selGrado) selGrado.value = grado;
    return repCargarAlumnos();
  }).then(function() {
    var selAlumno = document.getElementById('rep-alumno');
    if (selAlumno) {
      var clave = nombre + '|' + apellidos;
      var existe = false;
      for (var i = 0; i < selAlumno.options.length; i++) {
        if (selAlumno.options[i].value === clave) { existe = true; break; }
      }
      if (!existe) {
        /* Fase 17: el alumno está dado de baja y por eso NO está en
           la lista del grupo, pero su reporte debe seguir abriendo
           (la API lo acepta: la comprobación del reporte no filtra
           por activo). Se agrega una opción temporal marcada «De
           baja» solo para este reporte; al cambiar de alumno se
           pierde (la lista se vuelve a llenar sin ella). */
        var op = document.createElement('option');
        op.value = clave;
        op.textContent = apellidos + ' ' + nombre + ' (De baja)';
        selAlumno.appendChild(op);
      }
      selAlumno.value = clave;
    }
    repCargarReporte();
  }).catch(function(err) {
    showToast('No se pudo abrir el reporte: ' + escaparHtml(err.message), 'error');
  });
}

/* ---------------- Pintar el reporte ---------------- */
function repPintarReporte_(res) {
  var cont = document.getElementById('rep-resultado');
  if (!cont) return;
  var a = res.alumno;
  var cal = res.calificaciones;
  var asi = res.asistencia;
  var obs = res.observaciones;

  /* Encabezado del reporte (lo que se imprime). */
  var html = '<div class="rep-hoja" id="rep-hoja">'
    + '<div class="rep-encabezado">'
    + '<h3>Reporte del alumno</h3>'
    + '<p><strong>' + escaparHtml(a.apellidos) + ' ' + escaparHtml(a.nombre) + '</strong></p>'
    + '<p class="desc">' + escaparHtml(a.nivel) + ' · ' + escaparHtml(a.grado)
    + ' · ' + escaparHtml(a.periodo) + '</p>'
    + '</div>';

  /* --- (1) Calificaciones --- */
  html += '<h3 class="rep-seccion">Calificaciones</h3>';
  if (!cal.tieneCalificaciones) {
    html += '<p class="desc">Sin calificaciones en este periodo.</p>';
  } else {
    html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
      + '<th>Rasgo</th><th>Concepto</th><th>Calificación</th><th>Origen</th><th>Fecha</th><th>Comentario</th>'
      + '</tr></thead><tbody>';
    cal.registros.forEach(function(r) {
      html += '<tr><td>' + escaparHtml(r.rasgo) + '</td>'
        + '<td>' + escaparHtml(r.concepto) + '</td>'
        + '<td><strong>' + r.calificacion + '</strong></td>'
        + '<td>' + escaparHtml(r.origen) + '</td>'
        + '<td>' + escaparHtml(repFechaCorta_(r.fecha)) + '</td>'
        + '<td>' + escaparHtml(r.observacion || '') + '</td></tr>';
    });
    html += '</tbody></table></div>';
    /* Promedios por rasgo y final ponderado. */
    html += '<div class="resumen-asistencia">';
    cal.porRasgo.forEach(function(p) {
      html += '<div class="resumen-metrica"><div class="resumen-val">' + p.promedio + '</div>'
        + '<div class="resumen-lbl">' + escaparHtml(p.rasgo)
        + (p.peso !== null ? ' (' + p.peso + '%)' : '') + '</div></div>';
    });
    html += '<div class="resumen-metrica' + (cal.final !== null && cal.final < 6 ? ' ausente' : ' presente') + '">'
      + '<div class="resumen-val">' + (cal.final !== null ? cal.final : '—') + '</div>'
      + '<div class="resumen-lbl">Final ponderado</div></div>'
      + '</div>';
    if (cal.final !== null && cal.final < 6) {
      html += '<p class="desc">Final por debajo de 6 (reprobado en este periodo).</p>';
    }
  }

  /* --- (2) Asistencia: SIEMPRE se muestra --- */
  html += '<h3 class="rep-seccion">Asistencia</h3>';
  if (!asi.tieneAsistencia) {
    html += '<p class="desc">Sin registros de asistencia en este periodo.</p>';
  } else {
    html += '<div class="resumen-asistencia">'
      + '<div class="resumen-metrica"><div class="resumen-val">' + asi.total + '</div><div class="resumen-lbl">Registros</div></div>'
      + '<div class="resumen-metrica presente"><div class="resumen-val">' + asi.presentes + '</div><div class="resumen-lbl">Presentes</div></div>'
      + '<div class="resumen-metrica"><div class="resumen-val">' + asi.justificados + '</div><div class="resumen-lbl">Justificados</div></div>'
      + '<div class="resumen-metrica ausente"><div class="resumen-val">' + asi.ausentes + '</div><div class="resumen-lbl">Ausentes</div></div>'
      + '<div class="resumen-metrica retardo"><div class="resumen-val">' + asi.retardos + '</div><div class="resumen-lbl">Retardos</div></div>'
      + '<div class="resumen-metrica presente"><div class="resumen-val">' + asi.porcentajeAsistencia + '%</div><div class="resumen-lbl">Asistencia</div></div>'
      + '</div>'
      + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
      + '<th>Fecha</th><th>Estado</th><th>Nota</th>'
      + '</tr></thead><tbody>';
    asi.detalle.forEach(function(d) {
      html += '<tr><td>' + escaparHtml(repFechaCorta_(d.fecha)) + '</td>'
        + '<td>' + escaparHtml(d.estado) + '</td>'
        + '<td>' + escaparHtml(d.nota || '') + '</td></tr>';
    });
    html += '</tbody></table></div>';
  }

  /* --- (3) Observaciones --- */
  html += '<h3 class="rep-seccion">Observaciones</h3>';
  if (!obs.tieneObservaciones) {
    html += '<p class="desc">Sin observaciones en este periodo.</p>';
  } else {
    html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
      + '<th>Fecha</th><th>Tipo</th><th>Observación</th>'
      + '</tr></thead><tbody>';
    obs.registros.forEach(function(o) {
      html += '<tr><td>' + escaparHtml(repFechaCorta_(o.fecha)) + '</td>'
        + '<td>' + escaparHtml(o.tipo) + '</td>'
        + '<td>' + escaparHtml(o.observacion) + '</td></tr>';
    });
    html += '</tbody></table></div>';
  }

  html += '</div>'; /* .rep-hoja */
  html += '<button type="button" class="btn-primary rep-btn-imprimir" onclick="repImprimir()">'
    + '<i class="bi bi-printer-fill"></i> Imprimir / Guardar como PDF</button>';
  cont.innerHTML = html;
}

/* Imprime solo el reporte (el resto se oculta con @media print). */
function repImprimir() {
  window.print();
}

/* ---------------- Pestañas: por alumno / por grupo / diaria ---------------- */
var repGrupoFiltrosCargados_ = false;

function repMostrarTab(tab) {
  var tabs = ['alumno', 'grupo', 'diaria'];
  tabs.forEach(function(t) {
    var btn = document.getElementById('rep-tab-' + t);
    if (btn) { btn.classList.toggle('asis-tab-activo', t === tab); btn.setAttribute('aria-selected', t === tab ? 'true' : 'false'); }
    var panel = document.getElementById('rep-panel-' + t);
    if (panel) panel.style.display = (t === tab) ? '' : 'none';
  });
  if (tab === 'grupo') repGrupoCargarFiltros_();
  if (tab === 'diaria') repDiariaCargarFiltros_();
}

function repGrupoCargarFiltros_() {
  if (repGrupoFiltrosCargados_) return;
  apiFetch('reporte-alumno', { params: { accion: 'alumnos' } })
    .then(function(res) {
      if (res.filtros) {
        llenarSelect_('rep-g-nivel', res.filtros.niveles, 'Elige el nivel');
        llenarSelect_('rep-g-grado', res.filtros.grados, 'Elige el grado');
        llenarSelect_('rep-g-periodo', res.filtros.periodos, 'Elige el periodo');
        repGrupoFiltrosCargados_ = true;
        var selPeriodo = document.getElementById('rep-g-periodo');
        if (selPeriodo && !selPeriodo.value) {
          for (var i = 0; i < selPeriodo.options.length; i++) {
            if (selPeriodo.options[i].value === 'Segundo Trimestre') {
              selPeriodo.value = 'Segundo Trimestre';
              break;
            }
          }
        }
      }
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

/* Al cambiar el nivel, el grado anterior ya no vale: reiniciarlo y
   refrescar los grados de ese nivel (mismo patrón que el reporte
   por alumno). */
function repGAlCambiarNivel() {
  var selGrado = document.getElementById('rep-g-grado');
  var cont = document.getElementById('rep-g-resultado');
  if (selGrado) selGrado.value = '';
  if (cont) cont.innerHTML = '<p class="desc">Elige el nivel, el grado y el periodo para ver el reporte del grupo.</p>';
  repGRefrescarGrados_();
}

function repGRefrescarGrados_() {
  var selNivel = document.getElementById('rep-g-nivel');
  var selGrado = document.getElementById('rep-g-grado');
  var nivel = selNivel ? selNivel.value : '';
  var params = { accion: 'alumnos' };
  if (nivel) params.nivel = nivel;
  apiFetch('reporte-alumno', { params: params })
    .then(function(res) {
      if (!selGrado || !selNivel || selNivel.value !== nivel) return;
      if (res.filtros) {
        var actual = selGrado.value;
        llenarSelect_('rep-g-grado', res.filtros.grados, 'Elige el grado');
        selGrado.value = actual;
      }
    })
    .catch(function() { /* Si falla, el grado queda como estaba. */ });
}

/* ---------------- Reporte por grupo ---------------- */
function repCargarGrupo() {
  var selNivel = document.getElementById('rep-g-nivel');
  var selGrado = document.getElementById('rep-g-grado');
  var selPeriodo = document.getElementById('rep-g-periodo');
  var cont = document.getElementById('rep-g-resultado');
  var estado = document.getElementById('rep-g-estado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([nivel, grado, periodo], estado,
      'Elige el nivel, el grado y el periodo.')) {
    if (cont) cont.innerHTML = '';
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Cargando reporte del grupo…</p>';
  apiFetch('reporte-alumno', {
    params: { accion: 'grupo', nivel: nivel, grado: grado, periodo: periodo }
  })
    .then(function(res) {
      repPintarGrupo_(res);
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar el reporte del grupo: '
        + escaparHtml(err.message) + '</p>';
    });
}

function repPintarGrupo_(res) {
  var cont = document.getElementById('rep-g-resultado');
  if (!cont) return;
  var r = res.resumen;
  var html = '<div class="rep-hoja" id="rep-g-hoja">'
    + '<div class="rep-encabezado">'
    + '<h3>Reporte del grupo</h3>'
    + '<p><strong>' + escaparHtml(res.nivel) + ' · ' + escaparHtml(res.grado) + '</strong></p>'
    + '<p class="desc">' + escaparHtml(res.periodo) + '</p>'
    + '</div>'
    + '<div class="resumen-asistencia">'
    + '<div class="resumen-metrica"><div class="resumen-val">' + r.alumnos + '</div><div class="resumen-lbl">Alumnos</div></div>'
    + '<div class="resumen-metrica presente"><div class="resumen-val">' + r.conCalificaciones + '</div><div class="resumen-lbl">Con calificaciones</div></div>'
    + '<div class="resumen-metrica"><div class="resumen-val">' + r.sinCalificaciones + '</div><div class="resumen-lbl">Sin calificaciones</div></div>'
    + '<div class="resumen-metrica presente"><div class="resumen-val">' + (r.promedioGrupo !== null ? r.promedioGrupo : '—') + '</div><div class="resumen-lbl">Promedio del grupo</div></div>'
    + '<div class="resumen-metrica ausente"><div class="resumen-val">' + r.reprobados + '</div><div class="resumen-lbl">Reprobados (final &lt; 6)</div></div>'
    + '</div>';
  if (res.esquema && res.esquema.length) {
    html += '<p class="desc">Esquema de ' + escaparHtml(res.nivel) + ': '
      + res.esquema.map(function(e) { return escaparHtml(e.nombre) + ' ' + e.valor + '%'; }).join(' · ')
      + '.</p>';
  }
  html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
    + '<th>Alumno</th><th>Final ponderado</th><th>Calificaciones</th>'
    + '</tr></thead><tbody>';
  res.alumnos.forEach(function(a) {
    html += '<tr><td>' + escaparHtml(a.apellidos) + ' ' + escaparHtml(a.nombre) + '</td>'
      + '<td><strong>' + (a.final !== null ? a.final : '—') + '</strong></td>'
      + '<td>' + a.totalCalificaciones + '</td></tr>';
  });
  html += '</tbody></table></div>';
  html += '</div>'; /* .rep-hoja */
  html += '<button type="button" class="btn-primary rep-btn-imprimir" onclick="repImprimir()">'
    + '<i class="bi bi-printer-fill"></i> Imprimir / Guardar como PDF</button>';
  cont.innerHTML = html;
}

/* ---------------- Pestaña: Asistencia diaria (Fase 20) ---------------- */
/* Reporte diario de asistencia por grupo: todos los registros del día
   con estado y nota, métricas resumen y TODOS los comentarios del día
   (notas no vacías). No es el «diario» de Asistencia (que agrupa
   todos los grupos y solo lista las excepciones): este vive en
   Reportes y es de un solo grupo. La fecha va por defecto en hoy. */
var repDiariaFiltrosCargados_ = false;

function repDiariaCargarFiltros_() {
  if (repDiariaFiltrosCargados_) return;
  var selFecha = document.getElementById('rep-d-fecha');
  if (selFecha && !selFecha.value && typeof asisHoyISO_ === 'function') {
    selFecha.value = asisHoyISO_();
  }
  apiFetch('reporte-alumno', { params: { accion: 'alumnos' } })
    .then(function(res) {
      if (res.filtros) {
        llenarSelect_('rep-d-nivel', res.filtros.niveles, 'Elige el nivel');
        llenarSelect_('rep-d-grado', res.filtros.grados, 'Elige el grado');
        repDiariaFiltrosCargados_ = true;
      }
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

/* Al cambiar el nivel, el grado anterior ya no vale: reiniciarlo y
   refrescar los grados de ese nivel (mismo patrón que el reporte
   por grupo, Fase 16b). */
function repDAlCambiarNivel() {
  var selGrado = document.getElementById('rep-d-grado');
  var cont = document.getElementById('rep-d-resultado');
  if (selGrado) selGrado.value = '';
  if (cont) cont.innerHTML = '<p class="desc">Elige la fecha, el nivel y el grado para ver el reporte diario de asistencia.</p>';
  repDRefrescarGrados_();
}

function repDRefrescarGrados_() {
  var selNivel = document.getElementById('rep-d-nivel');
  var selGrado = document.getElementById('rep-d-grado');
  var nivel = selNivel ? selNivel.value : '';
  var params = { accion: 'alumnos' };
  if (nivel) params.nivel = nivel;
  apiFetch('reporte-alumno', { params: params })
    .then(function(res) {
      if (!selGrado || !selNivel || selNivel.value !== nivel) return;
      if (res.filtros) {
        var actual = selGrado.value;
        llenarSelect_('rep-d-grado', res.filtros.grados, 'Elige el grado');
        selGrado.value = actual;
      }
    })
    .catch(function() { /* Si falla, el grado queda como estaba. */ });
}

function repCargarDiaria() {
  var selFecha = document.getElementById('rep-d-fecha');
  var selNivel = document.getElementById('rep-d-nivel');
  var selGrado = document.getElementById('rep-d-grado');
  var cont = document.getElementById('rep-d-resultado');
  var estado = document.getElementById('rep-d-estado');
  var fecha = selFecha ? selFecha.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([fecha, nivel, grado], estado,
      'Elige la fecha, el nivel y el grado.')) {
    if (cont) cont.innerHTML = '';
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Cargando reporte diario…</p>';
  apiFetch('reporte-alumno', {
    params: { accion: 'asistencia_diaria', fecha: fecha, nivel: nivel, grado: grado }
  })
    .then(function(res) {
      repPintarDiaria_(res);
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar el reporte diario: '
        + escaparHtml(err.message) + '</p>';
    });
}

function repPintarDiaria_(res) {
  var cont = document.getElementById('rep-d-resultado');
  if (!cont) return;
  var r = res.resumen;
  var html = '<div class="rep-hoja" id="rep-d-hoja">'
    + '<div class="rep-encabezado">'
    + '<h3>Reporte diario de asistencia</h3>'
    + '<p><strong>' + escaparHtml(res.nivel) + ' · ' + escaparHtml(res.grado) + '</strong></p>'
    + '<p class="desc">' + escaparHtml(repFechaCorta_(res.fecha))
    + (res.periodo ? ' · ' + escaparHtml(res.periodo) : '') + '</p>'
    + '</div>';
  if (!res.tieneToma) {
    html += '<p class="desc">No hay toma de asistencia para este grupo en esta fecha.</p>';
  } else {
    html += '<div class="resumen-asistencia">'
      + '<div class="resumen-metrica"><div class="resumen-val">' + r.total + '</div><div class="resumen-lbl">Alumnos</div></div>'
      + '<div class="resumen-metrica presente"><div class="resumen-val">' + r.presentes + '</div><div class="resumen-lbl">Presentes</div></div>'
      + '<div class="resumen-metrica"><div class="resumen-val">' + r.justificados + '</div><div class="resumen-lbl">Justificados</div></div>'
      + '<div class="resumen-metrica ausente"><div class="resumen-val">' + r.ausentes + '</div><div class="resumen-lbl">Ausentes</div></div>'
      + '<div class="resumen-metrica retardo"><div class="resumen-val">' + r.retardos + '</div><div class="resumen-lbl">Retardos</div></div>'
      + '<div class="resumen-metrica presente"><div class="resumen-val">' + r.porcentajeAsistencia + '%</div><div class="resumen-lbl">Asistencia</div></div>'
      + '</div>';
    /* --- Lista del día: TODOS los alumnos con su estado y su nota --- */
    html += '<h3 class="rep-seccion">Lista del día</h3>'
      + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
      + '<th>Alumno</th><th>Estado</th><th>Nota</th>'
      + '</tr></thead><tbody>';
    res.registros.forEach(function(d) {
      html += '<tr><td>' + escaparHtml(d.apellidos) + ' ' + escaparHtml(d.nombre) + '</td>'
        + '<td>' + escaparHtml(d.estado)
        + (d.origen === 'Auto-registro' ? ' <span class="alu-tag-auto">Auto-registro</span>' : '') + '</td>'
        + '<td>' + escaparHtml(d.nota || '') + '</td></tr>';
    });
    html += '</tbody></table></div>';
    /* --- Comentarios del día: TODAS las notas no vacías --- */
    html += '<h3 class="rep-seccion">Comentarios del día</h3>';
    if (!res.comentarios.length) {
      html += '<p class="desc">Sin comentarios este día.</p>';
    } else {
      html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
        + '<th>Alumno</th><th>Estado</th><th>Comentario</th>'
        + '</tr></thead><tbody>';
      res.comentarios.forEach(function(c) {
        html += '<tr><td>' + escaparHtml(c.apellidos) + ' ' + escaparHtml(c.nombre) + '</td>'
          + '<td>' + escaparHtml(c.estado) + '</td>'
          + '<td>' + escaparHtml(c.nota) + '</td></tr>';
      });
      html += '</tbody></table></div>';
    }
  }
  html += '</div>'; /* .rep-hoja */
  html += '<button type="button" class="btn-primary rep-btn-imprimir" onclick="repImprimir()">'
    + '<i class="bi bi-printer-fill"></i> Imprimir / Guardar como PDF</button>';
  cont.innerHTML = html;
}

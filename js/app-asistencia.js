/* ==========================================================================
   app-asistencia.js — Vista Asistencia, Gestión Escolar V 3.0 (Fase 2)
   Tres pestañas: Tomar asistencia, Ausentismo y Reporte diario.

   Equivale a AppAsistencia.js.html (V 2.7, V 2.14, V 2.19) contra
   api/asistencia.php. Los estados son Presente / Justificado / Ausente /
   Retardo, con nota opcional. Guardar hace upsert: si ese alumno ya
   tiene registro ese día en ese periodo/grupo, se actualiza; si no, se
   inserta. Nada se borra.

   Al entrar a "Tomar asistencia" se preselecciona el grupo de la clase
   activa (como la V 2.16), si ese nivel+grado existe en el roster.
   Nota: el horario de Bachillerato usa grupo "Bachillerato" y el roster
   usa grado "Cultura Digital 1", así que en esa clase no se puede
   preseleccionar y hay que elegir el grupo a mano.

   Fase 16b (8 dic 2026): el select de grado solo muestra los grados
   del nivel elegido. Antes se llenaba al entrar con TODOS los grados
   mezclados y el refresco al cambiar de nivel era asíncrono: mientras
   llegaba la respuesta se seguían viendo (y se podían elegir) los
   grados del nivel anterior. Ahora el grado no se prellena, al cambiar
   el nivel las opciones se vacían de inmediato y solo se rellenan con
   los grados de ese nivel; la preselección espera al refresco.
   ========================================================================== */

var ASIS_ESTADOS = ['Presente', 'Justificado', 'Ausente', 'Retardo'];
var asisTabActual_ = 'tomar';
var asisAlumnos_ = [];          /* Alumnos de la lista cargada (Tomar). */
var asisFiltrosCargados_ = false;
var asisPreSeleccionHecha_ = false;

/* "yyyy-MM-dd" → "dd/mm/yyyy" (como ausFechaCorta_ en Apps Script). */
function asisFechaCorta_(f) {
  var p = String(f || '').split('-');
  if (p.length === 3 && p[0].length === 4) return p[2] + '/' + p[1] + '/' + p[0];
  return String(f || '');
}

/* Fecha de hoy en formato yyyy-MM-dd (hora local del dispositivo). */
function asisHoyISO_() {
  var h = new Date();
  return h.getFullYear() + '-'
    + (h.getMonth() + 1 < 10 ? '0' : '') + (h.getMonth() + 1) + '-'
    + (h.getDate() < 10 ? '0' : '') + h.getDate();
}

/* ---------------- Entrada a la vista ---------------- */
function cargarAsistencia() {
  asisMostrarTab(asisTabActual_);
}

/* Cambia de pestaña y carga su contenido. */
function asisMostrarTab(tab) {
  asisTabActual_ = tab;
  ['tomar', 'ausentismo', 'diario'].forEach(function(t) {
    var btn = document.getElementById('asis-tab-' + t);
    var panel = document.getElementById('asis-panel-' + t);
    if (btn) { btn.classList.toggle('asis-tab-activo', t === tab); btn.setAttribute('aria-selected', t === tab ? 'true' : 'false'); }
    if (panel) panel.style.display = (t === tab) ? '' : 'none';
  });
  if (tab === 'tomar') asisInitTomar_();
  if (tab === 'ausentismo') asisCargarAusentismo();
  if (tab === 'diario') asisCargarDiario();
}

/* ---------------- Pestaña: Tomar asistencia ---------------- */

/* Llena los filtros la primera vez y preselecciona la clase activa. */
function asisInitTomar_() {
  var selFecha = document.getElementById('asis-fecha');
  var selPeriodo = document.getElementById('asis-periodo');
  if (selFecha && !selFecha.value) selFecha.value = asisHoyISO_();

  apiFetch('asistencia', { params: { accion: 'alumnos' } })
    .then(function(res) {
      if (res.filtros) {
        if (!asisFiltrosCargados_) {
          llenarSelect_('asis-nivel', res.filtros.niveles, 'Elige el nivel');
          /* Fase 16b: el grado NO se llena aquí con todos los grados
             mezclados (eso era lo que se veía antes de elegir nivel);
             se llena solo con los grados del nivel elegido, en
             asisRefrescarGrados_(). Sin nivel, el select queda con el
             aviso del HTML («Elige el nivel primero»). */
          llenarSelect_('asis-periodo', res.filtros.periodos, 'Elige el periodo');
          asisFiltrosCargados_ = true;
        }
        /* Periodo actual por defecto (Segundo Trimestre). */
        if (selPeriodo && !selPeriodo.value) {
          for (var i = 0; i < selPeriodo.options.length; i++) {
            if (selPeriodo.options[i].value === 'Segundo Trimestre') {
              selPeriodo.value = 'Segundo Trimestre';
              break;
            }
          }
        }
      }
      /* Preselección de la clase activa (una sola vez por sesión). */
      if (!asisPreSeleccionHecha_) {
        asisPreSeleccionHecha_ = true;
        asisPreseleccionarClaseActiva_();
      }
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

/* Al cambiar el nivel, el grado anterior ya no vale: reiniciarlo,
   refrescar los grados de ese nivel y limpiar la lista (todavía no
   hay grado elegido). Sin aviso: el usuario apenas está eligiendo y
   el mensaje de campos faltantes solo sale al pulsar "Cargar lista"
   o "Guardar" (Fase 6, B4). Fase 16b: asisRefrescarGrados_ vacía las
   opciones de inmediato, así que mientras llega la respuesta no se
   ve ni se puede elegir ningún grado del nivel anterior. */
function asisAlCambiarNivel() {
  var selGrado = document.getElementById('asis-grado');
  if (selGrado) selGrado.value = '';
  asisRefrescarGrados_();
  var cont = document.getElementById('asis-lista');
  if (cont) cont.innerHTML = '';
  var aviso = document.getElementById('asis-aviso');
  if (aviso) aviso.textContent = '';
  var estado = document.getElementById('asis-estado');
  if (estado) estado.textContent = '';
  asisAlumnos_ = [];
  asisActualizarResumen_();
}

/* Vuelve a pedir los grados del nivel actual y rellena el select de
   grado. Sin nivel, deja solo el aviso de elegir nivel primero.
   Devuelve una promesa que se cumple con true cuando el select quedó
   rellenado con los grados de ese nivel (para encadenar la
   preselección). Fase 16b: las opciones se vacían DE INMEDIATO, antes
   de la petición, para que nunca se vean ni se puedan elegir los
   grados de otro nivel mientras llega la respuesta; y el grado que se
   conserva (el pedido por la preselección, o el que ya estaba) solo se
   restaura si existe entre los grados de ESTE nivel. */
function asisRefrescarGrados_(gradoAConservar) {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  var nivel = selNivel ? selNivel.value : '';
  if (!selGrado) return Promise.resolve(false);
  if (!nivel) {
    llenarSelect_('asis-grado', [], 'Elige el nivel primero');
    return Promise.resolve(false);
  }
  /* Vaciar de inmediato: los grados del nivel anterior no deben
     quedar visibles ni elegibles ni un instante. */
  llenarSelect_('asis-grado', [], 'Cargando grados…');
  var conservar = gradoAConservar || '';
  return apiFetch('asistencia', { params: { accion: 'alumnos', nivel: nivel } })
    .then(function(res) {
      /* Solo aplicar si el nivel no cambió mientras se pedía. */
      if (!selNivel || selNivel.value !== nivel) return false;
      if (res.filtros) {
        llenarSelect_('asis-grado', res.filtros.grados, 'Elige el grado');
        if (conservar) {
          for (var i = 0; i < selGrado.options.length; i++) {
            if (selGrado.options[i].value === conservar) {
              selGrado.value = conservar;
              return true;
            }
          }
        }
        selGrado.value = '';
        return true;
      }
      return false;
    })
    .catch(function() { /* Si falla, el grado queda con el aviso. */ return false; });
}

/* Si hay clase activa ahora, pone su nivel+grado en los filtros (solo
   si ese grupo existe en el roster) y carga la lista. Si se llegó desde
   la vista "Ahora", usa el grupo guardado en sessionStorage. */
function asisPreseleccionarClaseActiva_() {
  var pre = null;
  try {
    var raw = sessionStorage.getItem('f2_asis_pre');
    if (raw) { pre = JSON.parse(raw); sessionStorage.removeItem('f2_asis_pre'); }
  } catch (e) { pre = null; }
  if (pre && pre.nivel && pre.grupo) {
    asisAplicarPreSeleccion_(pre.nivel, pre.grupo);
    return;
  }
  apiFetch('inicio')
    .then(function(res) {
      var c = res.clase_activa;
      if (!c) return;
      asisAplicarPreSeleccion_(c.nivel, c.grupo);
    })
    .catch(function() { /* Sin clase activa no pasa nada; se elige a mano. */ });
}

/* Pone nivel+grado en los filtros (solo si existen en el roster) y
   carga la lista. Fase 16b: el grado ya no se comprueba contra las
   opciones viejas (el select ya no trae todos los grados mezclados):
   se pone el nivel, se refrescan sus grados y solo si el grupo existe
   entre ellos se pone el grado y se carga la lista; si no existe, el
   grado queda vacío y el grupo se elige a mano. */
function asisAplicarPreSeleccion_(nivel, grupo) {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  if (!selNivel || !selGrado) return;
  var nivelOk = false;
  for (var i = 0; i < selNivel.options.length; i++) {
    if (selNivel.options[i].value === nivel) { nivelOk = true; break; }
  }
  if (!nivelOk) return;
  selNivel.value = nivel;
  asisRefrescarGrados_(grupo).then(function(ok) {
    if (!ok) return;
    /* Solo cargar si el grupo quedó elegido (existe en ese nivel). */
    if (selGrado.value === grupo) asisCargarLista();
  });
}

/* Carga la lista de alumnos del grupo y precarga la toma existente. */
function asisCargarLista() {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  var selPeriodo = document.getElementById('asis-periodo');
  var selFecha = document.getElementById('asis-fecha');
  var cont = document.getElementById('asis-lista');
  var aviso = document.getElementById('asis-aviso');
  var estado = document.getElementById('asis-estado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var fecha = selFecha ? selFecha.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([nivel, grado, periodo, fecha], aviso,
      'Elige el nivel, el grado, el periodo y la fecha.')) {
    if (cont) cont.innerHTML = '';
    asisAlumnos_ = [];
    asisActualizarResumen_();
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Cargando alumnos…</p>';
  if (aviso) aviso.textContent = '';

  apiFetch('asistencia', {
    params: { accion: 'alumnos', nivel: nivel, grado: grado, fecha: fecha, periodo: periodo }
  })
    .then(function(res) {
      asisAlumnos_ = res.alumnos || [];
      /* Precargar la toma existente (si la hay) en cada alumno. */
      asisAlumnos_.forEach(function(a) {
        var ex = (res.existente || {})[a.nombre + '|' + a.apellidos];
        a.estado = ex ? ex.estado : '';
        a.nota = ex ? (ex.nota || '') : '';
        /* Fase 21: de dónde viene la marca (Manual o Auto-registro). */
        a.origen = ex ? (ex.origen || 'Manual') : '';
      });
      if (aviso && res.existe) {
        aviso.innerHTML = '<div class="aviso-fecha-pasada">Ya existe una toma para este grupo el '
          + escaparHtml(asisFechaCorta_(fecha)) + ' (' + res.cantidad_existente
          + ' registro(s)). Al guardar se actualizará, no se duplicará.</div>';
      }
      asisRenderLista_();
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar la lista: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* Dibuja las filas de alumnos con las píldoras de estado y la nota. */
function asisRenderLista_() {
  var cont = document.getElementById('asis-lista');
  if (!cont) return;
  if (!asisAlumnos_.length) {
    cont.innerHTML = '<p class="desc">No hay alumnos en ese grupo.</p>';
    asisActualizarResumen_();
    return;
  }
  var html = '';
  asisAlumnos_.forEach(function(a, i) {
    html += '<div class="asis-fila" data-idx="' + i + '">'
      + '<span class="asis-nombre">' + escaparHtml(a.apellidos) + ' ' + escaparHtml(a.nombre)
      + (a.origen === 'Auto-registro' ? ' <span class="alu-tag-auto">Auto-registro</span>' : '') + '</span>'
      + '<div class="asis-opciones">';
    ASIS_ESTADOS.forEach(function(e) {
      html += '<label><input type="radio" name="asis-' + i + '" value="' + e + '"'
        + (a.estado === e ? ' checked' : '')
        + ' onchange="asisAlCambiarEstado_(' + i + ', this.value)"> ' + e + '</label>';
    });
    html += '</div>'
      + '<input type="text" class="asis-nota" placeholder="Nota (opcional)" value="'
      + escaparHtml(a.nota || '') + '" onchange="asisAlCambiarNota_(' + i + ', this.value)">'
      + '</div>';
  });
  cont.innerHTML = html;
  asisActualizarResumen_();
}

function asisAlCambiarEstado_(i, valor) {
  if (asisAlumnos_[i]) asisAlumnos_[i].estado = valor;
  asisActualizarResumen_();
}

function asisAlCambiarNota_(i, valor) {
  if (asisAlumnos_[i]) asisAlumnos_[i].nota = valor;
}

/* Marca a todos con el mismo estado (botón "Todos presentes"). */
function asisMarcarTodos(estado) {
  asisAlumnos_.forEach(function(a) { a.estado = estado; });
  asisRenderLista_();
}

/* Resumen en vivo: presentes / justificados / ausentes / retardos /
   sin marcar (mismo formato que el resumen de asistencia V 2.7). */
function asisActualizarResumen_() {
  var el = document.getElementById('asis-resumen');
  if (!el) return;
  var c = { Presente: 0, Justificado: 0, Ausente: 0, Retardo: 0, sinMarcar: 0 };
  asisAlumnos_.forEach(function(a) {
    if (ASIS_ESTADOS.indexOf(a.estado) >= 0) c[a.estado]++;
    else c.sinMarcar++;
  });
  el.innerHTML = '<div class="resumen-asistencia">'
    + '<div class="resumen-metrica presente"><div class="resumen-val">' + c.Presente + '</div><div class="resumen-lbl">Presentes</div></div>'
    + '<div class="resumen-metrica"><div class="resumen-val">' + c.Justificado + '</div><div class="resumen-lbl">Justificados</div></div>'
    + '<div class="resumen-metrica ausente"><div class="resumen-val">' + c.Ausente + '</div><div class="resumen-lbl">Ausentes</div></div>'
    + '<div class="resumen-metrica retardo"><div class="resumen-val">' + c.Retardo + '</div><div class="resumen-lbl">Retardos</div></div>'
    + '<div class="resumen-metrica sin-marcar"><div class="resumen-val">' + c.sinMarcar + '</div><div class="resumen-lbl">Sin marcar</div></div>'
    + '</div>';
}

/* Guarda la toma (todos deben tener estado). */
function asisGuardar(boton) {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  var selPeriodo = document.getElementById('asis-periodo');
  var selFecha = document.getElementById('asis-fecha');
  var estado = document.getElementById('asis-estado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var fecha = selFecha ? selFecha.value : '';
  if (faltanCampos_([nivel, grado, periodo, fecha], estado,
      'Elige el nivel, el grado, el periodo y la fecha.')) return;
  if (!asisAlumnos_.length) {
    if (estado) estado.textContent = 'Carga primero la lista del grupo.';
    showToast('Carga primero la lista del grupo.', 'error');
    return;
  }
  var sinMarcar = asisAlumnos_.filter(function(a) { return ASIS_ESTADOS.indexOf(a.estado) < 0; });
  if (sinMarcar.length) {
    var msg = 'Falta el estado de ' + sinMarcar.length + ' alumno(s): '
      + sinMarcar.slice(0, 3).map(function(a) { return a.nombre + ' ' + a.apellidos; }).join(', ')
      + (sinMarcar.length > 3 ? '…' : '') + '.';
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
    return;
  }
  var lista = asisAlumnos_.map(function(a) {
    return { nombre: a.nombre, apellidos: a.apellidos, estado: a.estado, nota: a.nota || '' };
  });
  if (estado) estado.textContent = 'Guardando…';
  apiFetch('asistencia', {
    method: 'POST',
    params: { accion: 'guardar' },
    body: { fecha: fecha, periodo: periodo, nivel: nivel, grado: grado, alumnos: lista },
    boton: boton || null
  })
    .then(function(res) {
      var msg = 'Asistencia guardada: ' + res.total + ' alumno(s) — '
        + res.presentes + ' presente(s), ' + res.justificados + ' justificado(s), '
        + res.ausentes + ' ausente(s), ' + res.retardos + ' retardo(s).'
        + (res.actualizados ? ' (' + res.actualizados + ' actualizado(s), '
          + res.insertados + ' nuevo(s).)' : ' (' + res.insertados + ' nuevo(s).)');
      if (estado) estado.textContent = msg;
      showToast(msg, 'exito');
      /* Volver a cargar para reflejar lo guardado. */
      asisCargarLista();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Pestaña: Ausentismo ---------------- */
function asisCargarAusentismo() {
  var selPeriodo = document.getElementById('asis-aus-periodo');
  var selNivel = document.getElementById('asis-aus-nivel');
  var cont = document.getElementById('asis-ausentismo');
  if (!cont) return;
  if (selPeriodo && selPeriodo.options.length <= 1) {
    apiFetch('asistencia', { params: { accion: 'periodos' } })
      .then(function(res) {
        llenarSelect_('asis-aus-periodo', res.periodos, 'Todos los periodos');
        llenarSelect_('asis-aus-nivel', ['Primaria', 'Secundaria', 'Bachillerato'], 'Todos los niveles');
      })
      .catch(function() {});
  }
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  cont.innerHTML = '<p class="desc">Cargando ausentismo…</p>';
  apiFetch('asistencia', { params: { accion: 'ausentismo', periodo: periodo, nivel: nivel } })
    .then(function(res) {
      if (res.sinRegistros) {
        cont.innerHTML = '<p class="desc">Sin registros de asistencia en este alcance.</p>';
        return;
      }
      var t = res.totales;
      var html = '<div class="resumen-asistencia">'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.grupos + '</div><div class="resumen-lbl">Grupos</div></div>'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.registros + '</div><div class="resumen-lbl">Registros</div></div>'
        + '<div class="resumen-metrica presente"><div class="resumen-val">' + t.porcentajeAsistencia + '%</div><div class="resumen-lbl">Asistencia</div></div>'
        + '<div class="resumen-metrica ausente"><div class="resumen-val">' + t.porcentajeAusentismo + '%</div><div class="resumen-lbl">Ausentismo</div></div>'
        + '</div>'
        + '<p class="desc">Periodo: ' + escaparHtml(res.periodo) + ' · Nivel: ' + escaparHtml(res.nivel) + '</p>'
        + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
        + '<th>#</th><th>Grupo</th><th>Alumnos</th><th>Registros</th>'
        + '<th>Presentes</th><th>Justif.</th><th>Ausentes</th><th>Retardos</th><th>% Ausentismo</th><th></th>'
        + '</tr></thead><tbody>';
      res.grupos.forEach(function(g, i) {
        html += '<tr><td>' + (i + 1) + '</td>'
          + '<td><strong>' + escaparHtml(g.nivel) + ' ' + escaparHtml(g.grado) + '</strong></td>'
          + '<td>' + g.totalAlumnos + '</td><td>' + g.registros + '</td>'
          + '<td>' + g.presentes + '</td><td>' + g.justificados + '</td>'
          + '<td>' + g.ausentes + '</td><td>' + g.retardos + '</td>'
          + '<td><strong>' + g.porcentajeAusentismo + '%</strong></td>'
          + '<td>' + (g.detalle && g.detalle.length
              ? '<button type="button" class="btn-accion-usuario" onclick="asisVerDetalleGrupo_(' + i + ')">Ver detalle</button>'
              : '') + '</td></tr>'
          + '<tr id="asis-detalle-' + i + '" style="display:none;"><td colspan="10"></td></tr>';
      });
      html += '</tbody></table></div>';
      cont.innerHTML = html;
      /* Guardar el ranking para el detalle. */
      asisRanking_ = res.grupos;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudo cargar el ausentismo: '
        + escaparHtml(err.message) + '</p>';
    });
}

var asisRanking_ = [];

/* Muestra/oculta el detalle de un grupo del ranking. */
function asisVerDetalleGrupo_(i) {
  var fila = document.getElementById('asis-detalle-' + i);
  if (!fila || !asisRanking_[i]) return;
  if (fila.style.display !== 'none') { fila.style.display = 'none'; return; }
  var g = asisRanking_[i];
  var html = '<td colspan="10"><table class="tabla-resultados"><thead><tr>'
    + '<th>Alumno</th><th>Ausencias</th><th>Justificadas</th><th>Retardos</th>'
    + '</tr></thead><tbody>';
  g.detalle.forEach(function(d) {
    html += '<tr><td>' + escaparHtml(d.apellidos) + ' ' + escaparHtml(d.nombre) + '</td>'
      + '<td>' + d.ausencias + '</td><td>' + d.justificados + '</td><td>' + d.retardos + '</td></tr>';
  });
  html += '</tbody></table></td>';
  fila.innerHTML = html;
  fila.style.display = '';
}

/* ---------------- Pestaña: Reporte diario ---------------- */
function asisCargarDiario() {
  var selFecha = document.getElementById('asis-dia-fecha');
  var selNivel = document.getElementById('asis-dia-nivel');
  var cont = document.getElementById('asis-diario');
  if (!cont) return;
  if (selFecha && !selFecha.value) selFecha.value = asisHoyISO_();
  if (selNivel && selNivel.options.length <= 1) {
    llenarSelect_('asis-dia-nivel', ['Primaria', 'Secundaria', 'Bachillerato'], 'Todos los niveles');
  }
  var fecha = selFecha ? selFecha.value : '';
  var nivel = selNivel ? selNivel.value : '';
  if (!fecha) { cont.innerHTML = '<p class="desc">Elige la fecha del reporte.</p>'; return; }
  cont.innerHTML = '<p class="desc">Cargando reporte…</p>';
  apiFetch('asistencia', { params: { accion: 'diario', fecha: fecha, nivel: nivel } })
    .then(function(res) {
      if (res.sinRegistros) {
        cont.innerHTML = '<p class="desc">No hay registros de asistencia para el '
          + escaparHtml(asisFechaCorta_(fecha)) + '.</p>';
        return;
      }
      var t = res.totales;
      var html = '<p class="desc">Fecha: <strong>' + escaparHtml(asisFechaCorta_(res.fecha))
        + '</strong> · Nivel: ' + escaparHtml(res.nivel) + '</p>'
        + '<div class="resumen-asistencia">'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.total + '</div><div class="resumen-lbl">Registros</div></div>'
        + '<div class="resumen-metrica presente"><div class="resumen-val">' + t.presentes + '</div><div class="resumen-lbl">Presentes</div></div>'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.justificados + '</div><div class="resumen-lbl">Justificados</div></div>'
        + '<div class="resumen-metrica ausente"><div class="resumen-val">' + t.ausentes + '</div><div class="resumen-lbl">Ausentes</div></div>'
        + '<div class="resumen-metrica retardo"><div class="resumen-val">' + t.retardos + '</div><div class="resumen-lbl">Retardos</div></div>'
        + '</div>';
      res.grupos.forEach(function(g) {
        html += '<div class="card card-separada"><h3>' + escaparHtml(g.nivel) + ' · '
          + escaparHtml(g.grado) + '</h3>'
          + '<p class="desc">Total: ' + g.total + ' · Presentes: ' + g.presentes
          + ' · Justificados: ' + g.justificados + ' · Ausentes: ' + g.ausentes
          + ' · Retardos: ' + g.retardos + '</p>';
        if (!g.excepciones.length) {
          html += '<p class="desc">Todos presentes.</p>';
        } else {
          html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
            + '<th>Alumno</th><th>Estado</th><th>Nota</th></tr></thead><tbody>';
          g.excepciones.forEach(function(e) {
            html += '<tr><td>' + escaparHtml(e.apellidos) + ' ' + escaparHtml(e.nombre) + '</td>'
              + '<td>' + escaparHtml(e.estado) + '</td><td>' + escaparHtml(e.nota || '') + '</td></tr>';
          });
          html += '</tbody></table></div>';
        }
        html += '</div>';
      });
      cont.innerHTML = html;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudo cargar el reporte: '
        + escaparHtml(err.message) + '</p>';
    });
}

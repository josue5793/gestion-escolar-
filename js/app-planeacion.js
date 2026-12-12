/* ==========================================================================
   app-planeacion.js — Vista Planeación, Gestión Escolar V 3.1 (Fase 5; Fase 7, Planeación mensual;
   Fase 7b, Cargar secuencia; Fase 9)

   Equivale a AppPlaneacion.js.html (V 2.24) contra api/planeacion.php.
   Dos pestañas: «Nueva secuencia» (formulario + borrador con Gemini +
   guardar) y «Mis secuencias» (lista con Ver texto, Abrir Doc,
   Generar planes diarios, Ver planes, Abrir Doc de planes).

   Gemini asiste, no condiciona: sin llave, el maestro escribe a mano
   y guarda igual (el botón de Gemini muestra el error claro del
   servidor y el guardado no lo usa).

   FASE 7 — Tipo «Mensual» (funciones con prefijo plm-, ids con
   prefijo plm-): el formulario mensual vive en la misma pestaña
   «Nueva secuencia», con su tabla de sesiones; «Duplicar» es solo
   del lado del cliente (carga la copia en el formulario, no copia
   nada en el servidor). El código «Por tema» (pla*) no se toca.
   ========================================================================== */

var PLA_NIVELES = ['Preescolar', 'Primaria', 'Secundaria', 'Bachillerato'];
var plaFiltrosCargados_ = false;
var plaSecuenciaPlanesId_ = 0;   /* Secuencia elegida para los planes. */
var plaGeminiEstado_ = null;     /* true/false, o null si aún no se sabe. */

/* Fase 7: meses en español para el formulario mensual. */
var PLM_MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
var plmTipo_ = 'tema';           /* Tipo elegido en «Nueva secuencia». */

/* ---------------- Entrada a la vista ---------------- */
function cargarPlaneacion() {
  if (!plaFiltrosCargados_) {
    apiFetch('configuracion', { params: { accion: 'obtener' } })
      .then(function(res) {
        llenarSelect_('pla-nivel', PLA_NIVELES, 'Elige el nivel');
        llenarSelect_('pla-periodo', res.periodos || [], 'Elige el periodo');
        /* El periodo activo se comparte con Observaciones (su valor
           por defecto) a través de window.GES_CONFIG. */
        window.GES_CONFIG = window.GES_CONFIG || {};
        if (res.periodoActivo) window.GES_CONFIG.periodoActivo = res.periodoActivo;
        var selPeriodo = document.getElementById('pla-periodo');
        if (selPeriodo && !selPeriodo.value && res.periodoActivo) {
          for (var i = 0; i < selPeriodo.options.length; i++) {
            if (selPeriodo.options[i].value === res.periodoActivo) {
              selPeriodo.value = res.periodoActivo;
              break;
            }
          }
        }
        /* Fase 7: el formulario mensual usa los mismos periodos y
           niveles; el mes y el ciclo salen del calendario actual. */
        llenarSelect_('plm-nivel', PLA_NIVELES, 'Elige el nivel');
        llenarSelect_('plm-periodo', res.periodos || [], 'Elige el periodo');
        var selNivelM = document.getElementById('plm-nivel');
        if (selNivelM) selNivelM.value = 'Primaria';
        var selPeriodoM = document.getElementById('plm-periodo');
        if (selPeriodoM && !selPeriodoM.value && res.periodoActivo) {
          for (var i = 0; i < selPeriodoM.options.length; i++) {
            if (selPeriodoM.options[i].value === res.periodoActivo) {
              selPeriodoM.value = res.periodoActivo;
              break;
            }
          }
        }
        var selMes = document.getElementById('plm-mes');
        if (selMes) {
          selMes.innerHTML = '';
          PLM_MESES.forEach(function(m) {
            var o = document.createElement('option');
            o.value = m; o.textContent = m; selMes.appendChild(o);
          });
          selMes.value = PLM_MESES[new Date().getMonth()];
        }
        var ciclo = document.getElementById('plm-ciclo');
        if (ciclo && !ciclo.value) ciclo.value = plmCicloActual_();
        /* Fase 7b: el formulario de carga usa los mismos niveles y el
           mes y el ciclo actuales. */
        llenarSelect_('plc-nivel', PLA_NIVELES, 'Elige el nivel');
        var selNivelC = document.getElementById('plc-nivel');
        if (selNivelC) selNivelC.value = 'Primaria';
        var selMesC = document.getElementById('plc-mes');
        if (selMesC) {
          selMesC.innerHTML = '';
          PLM_MESES.forEach(function(m) {
            var o = document.createElement('option');
            o.value = m; o.textContent = m; selMesC.appendChild(o);
          });
          selMesC.value = PLM_MESES[new Date().getMonth()];
        }
        var cicloC = document.getElementById('plc-ciclo');
        if (cicloC && !cicloC.value) cicloC.value = plmCicloActual_();
        plaFiltrosCargados_ = true;
      })
      .catch(function(err) {
        showToast('No se pudieron cargar los periodos: ' + escaparHtml(err.message), 'error');
      });
    apiFetch('gemini', { params: { accion: 'estado' } })
      .then(function(res) {
        plaGeminiEstado_ = !!res.configurada;
        plaMostrarAvisoGemini_();
      })
      .catch(function() { plaGeminiEstado_ = null; });
  }
  plmMostrarTipo(plmTipo_);
  /* Empieza con 3 filas de sesión vacías (Fase 7). */
  var contSes = document.getElementById('plm-sesiones');
  if (contSes && !contSes.children.length) {
    plmAgregarFilaSesion();
    plmAgregarFilaSesion();
    plmAgregarFilaSesion();
  }
  plaCargarLista();
}

function plaMostrarAvisoGemini_() {
  var el = document.getElementById('pla-gemini-aviso');
  if (!el) return;
  if (plaGeminiEstado_ === false) {
    el.textContent = 'Gemini no está configurado (falta la llave en config.php). Puedes escribir la secuencia a mano y guardarla igual.';
  } else if (plaGeminiEstado_ === true) {
    el.textContent = 'Gemini está configurado: puedes generar el borrador y revisarlo antes de guardar.';
  } else {
    el.textContent = '';
  }
}

/* ---------------- Pestañas ---------------- */
function plaMostrarTab(tab) {
  ['nueva', 'lista'].forEach(function(t) {
    var btn = document.getElementById('pla-tab-' + t);
    var panel = document.getElementById('pla-panel-' + t);
    if (btn) { btn.classList.toggle('asis-tab-activo', t === tab); btn.setAttribute('aria-selected', t === tab ? 'true' : 'false'); }
    if (panel) panel.style.display = t === tab ? '' : 'none';
  });
  if (tab === 'lista') plaCargarLista();
  if (tab === 'lista') plcCargarListaCargadas();
  if (tab === 'lista') plpCargarLista(); /* Fase 47 */
}

/* ---------------- Datos del formulario ---------------- */
function plaLeerDatos_() {
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }
  var sesiones = parseInt(val('pla-sesiones'), 10);
  var duracion = parseInt(val('pla-duracion'), 10);
  return {
    materia: val('pla-materia'),
    nivel: val('pla-nivel'),
    grado: val('pla-grado'),
    periodo: val('pla-periodo'),
    tema: val('pla-tema'),
    proposito: val('pla-proposito'),
    sesiones: isNaN(sesiones) ? 0 : sesiones,
    duracion: isNaN(duracion) ? 50 : duracion,
    evaluacion: val('pla-evaluacion')
  };
}

/* Reparto de una sesión en inicio / desarrollo / cierre (20/60/20),
   igual que plaRepartoSesion_() en el servidor. Se muestra al
   generar o guardar, para que el maestro lo vea antes. */
function plaReparto_(duracion) {
  var d = Number(duracion) || 50;
  var inicio = Math.round(d * 0.2);
  var desarrollo = Math.round(d * 0.6);
  return { inicio: inicio, desarrollo: desarrollo, cierre: d - inicio - desarrollo };
}

/* ---------------- Generar borrador con Gemini ---------------- */
function plaGenerarBorrador(boton) {
  var estado = document.getElementById('pla-estado');
  var txt = document.getElementById('pla-texto');
  var datos = plaLeerDatos_();
  var r = plaReparto_(datos.duracion);
  if (estado) estado.textContent = 'Generando borrador con Gemini…';
  apiFetch('planeacion', {
    method: 'POST', params: { accion: 'generar' }, body: { datos: datos }, boton: boton || null
  })
    .then(function(res) {
      if (txt) txt.value = res.texto || '';
      if (estado) estado.textContent = 'Borrador generado. Revísalo y corrígelo antes de guardar. Reparto por sesión: Inicio '
        + r.inicio + ' min · Desarrollo ' + r.desarrollo + ' min · Cierre ' + r.cierre + ' min.';
      showToast('Borrador generado con Gemini.', 'exito');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo generar: ' + err.message;
      showToast('No se pudo generar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Guardar secuencia ---------------- */
function plaGuardarSecuencia(boton) {
  var estado = document.getElementById('pla-estado');
  var txt = document.getElementById('pla-texto');
  var datos = plaLeerDatos_();
  var texto = txt ? txt.value.trim() : '';
  if (faltanCampos_([datos.materia, datos.nivel, datos.grado, datos.periodo, datos.tema, datos.proposito], estado,
      'Completa la materia, el nivel, el grado, el periodo, el tema y el propósito.')) return;
  if (!texto) {
    if (estado) estado.textContent = 'El texto está vacío. Genera el borrador con Gemini o escríbelo a mano.';
    showToast('El texto está vacío. Genera el borrador con Gemini o escríbelo a mano.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Guardando secuencia…';
  apiFetch('planeacion', {
    method: 'POST', params: { accion: 'guardar' }, body: { datos: datos, texto: texto }, boton: boton || null
  })
    .then(function(res) {
      if (estado) estado.textContent = 'Secuencia guardada.';
      showToast('Secuencia guardada.' + (res.docUrl ? ' Doc creado en Drive.' : ''), 'exito');
      if (txt) txt.value = '';
      plaMostrarTab('lista');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Mis secuencias (Fase 11: lista clasificada) ---------------- */
/* Una sola lista clasificada: primero por NIVEL (Preescolar, Primaria,
   Secundaria, Bachillerato; sin nivel al final) y dentro de cada nivel
   por FECHA ascendente. La fecha es la que ya muestra la lista (fecha
   de creación/inicio de la secuencia); sin fecha, va al final del
   grupo. Las cargadas en Drive no guardan nivel, así que van en su
   propio grupo al final, también por fecha. La lista de la BD siempre
   se dibuja aunque falle la de Drive. */
var PLA_NIVELES_ORDEN = ['Preescolar', 'Primaria', 'Secundaria', 'Bachillerato'];

/* Fecha para ordenar (AAAA-MM-DD); sin fecha, al final del grupo. */
function plaFechaOrden_(s) {
  var f = String((s && s.fecha) || '');
  return f === '' ? '9999-99-99' : f;
}

function plaOrdenarPorFecha_(a, b) {
  var fa = plaFechaOrden_(a), fb = plaFechaOrden_(b);
  return fa < fb ? -1 : (fa > fb ? 1 : 0);
}

/* Una fila de la tabla de secuencias (la misma de antes). */
function plaFilaSecuencia_(s) {
  /* Fase 7: las mensuales llevan su marca con mes y año, y el
     proyecto como tema; solo ellas tienen «Duplicar». */
  var esMensual = (s.tipo === 'mensual');
  var temaHtml = escaparHtml(s.tema);
  if (esMensual && s.mes) {
    var anio = s.fecha ? String(s.fecha).slice(0, 4) : '';
    temaHtml = '<strong>Mensual · ' + escaparHtml(s.mes) + (anio ? ' ' + anio : '') + '</strong><br>' + temaHtml;
  }
  return '<tr><td>' + escaparHtml(s.fecha || '') + '</td>'
    + '<td>' + escaparHtml(s.materia) + '</td>'
    + '<td>' + temaHtml + '</td>'
    + '<td>' + escaparHtml(s.nivel) + ' ' + escaparHtml(s.grado) + '</td>'
    + '<td>' + escaparHtml(s.periodo) + '</td>'
    + '<td>' + escaparHtml(String(s.sesiones)) + ' × ' + escaparHtml(String(s.duracion)) + ' min</td>'
    + '<td class="pla-acciones">'
    + '<button type="button" class="btn-accent" onclick="plaVerTexto(' + s.id + ')">Ver texto</button> '
    + (s.docUrl ? '<a class="btn-accent" href="' + escaparHtml(s.docUrl) + '" target="_blank" rel="noopener">Abrir Doc</a> ' : '')
    + '<button type="button" class="btn-accent" onclick="plaGenerarPlanes(' + s.id + ', this)">Generar planes diarios</button> '
    + (s.tienePlanes ? '<button type="button" class="btn-accent" onclick="plaVerPlanes(' + s.id + ')">Ver planes</button> ' : '')
    + (s.docPlanesUrl ? '<a class="btn-accent" href="' + escaparHtml(s.docPlanesUrl) + '" target="_blank" rel="noopener">Abrir Doc de planes</a> ' : '')
    + (esMensual ? '<button type="button" class="btn-accent" onclick="plmDuplicar(' + s.id + ', this)">Duplicar</button>' : '')
    + '</td></tr>';
}

function plaTablaSecuencias_(filas) {
  var html = '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
    + '<th>Fecha</th><th>Materia</th><th>Tema</th><th>Grupo</th><th>Periodo</th><th>Sesiones</th><th></th>'
    + '</tr></thead><tbody>';
  filas.forEach(function(s) { html += plaFilaSecuencia_(s); });
  return html + '</tbody></table></div>';
}

function plaCargarLista() {
  var cont = document.getElementById('pla-lista');
  if (!cont) return;
  cont.innerHTML = '<p class="desc">Cargando secuencias…</p>';
  var pDb = apiFetch('planeacion', { params: { accion: 'listar' } });
  var pDrive = plcFetchJson_('api/cargar-secuencia.php?accion=listar');
  pDb.then(function(res) {
    var lista = res.secuencias || [];
    pDrive.then(function(rd) {
      plaRenderListaClasificada_(cont, lista, rd.cargadas || [], null);
    }).catch(function(errD) {
      plaRenderListaClasificada_(cont, lista, [], errD);
    });
  }).catch(function(err) {
    cont.innerHTML = '<p class="desc">No se pudieron cargar las secuencias: '
      + escaparHtml(err.message) + '</p>';
  });
}

/* Dibuja la lista clasificada: grupos por nivel (luego «Sin nivel») y
   al final el grupo de cargadas en Drive. */
function plaRenderListaClasificada_(cont, lista, cargadas, errDrive) {
  if ((!lista || !lista.length) && (!cargadas || !cargadas.length)) {
    cont.innerHTML = '<p class="desc">Aún no hay secuencias guardadas.</p>';
    return;
  }
  var total = (lista ? lista.length : 0) + (cargadas ? cargadas.length : 0);
  var html = '<p class="desc">' + total + ' secuencia(s).</p>';
  var grupos = {};
  PLA_NIVELES_ORDEN.forEach(function(n) { grupos[n] = []; });
  var sinNivel = [];
  (lista || []).forEach(function(s) {
    var n = String(s.nivel || '');
    if (grupos.hasOwnProperty(n)) grupos[n].push(s);
    else sinNivel.push(s);
  });
  PLA_NIVELES_ORDEN.forEach(function(n) {
    var g = grupos[n];
    if (!g.length) return;
    g.sort(plaOrdenarPorFecha_);
    html += '<h3 class="pla-grupo-titulo">' + escaparHtml(n) + ' (' + g.length + ')</h3>';
    html += plaTablaSecuencias_(g);
  });
  if (sinNivel.length) {
    sinNivel.sort(plaOrdenarPorFecha_);
    html += '<h3 class="pla-grupo-titulo">Sin nivel (' + sinNivel.length + ')</h3>';
    html += plaTablaSecuencias_(sinNivel);
  }
  if (cargadas && cargadas.length) {
    /* Se guarda el orden crudo de Drive (createdTime desc) en
       plcCargadas_ para que «Generar planes» use el índice correcto;
       lo que se muestra es una copia ordenada por fecha ascendente. */
    plcCargadas_ = cargadas.slice();
    var ordenadas = cargadas.map(function(c, i) { return { c: c, i: i }; });
    ordenadas.sort(function(a, b) {
      var fa = String(a.c.creado || '').slice(0, 10) || '9999-99-99';
      var fb = String(b.c.creado || '').slice(0, 10) || '9999-99-99';
      return fa < fb ? -1 : (fa > fb ? 1 : 0);
    });
    html += '<h3 class="pla-grupo-titulo">Cargadas en Drive (' + cargadas.length + ')</h3>'
      + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
      + '<th>Secuencia</th><th>Creada</th><th></th>'
      + '</tr></thead><tbody>';
    ordenadas.forEach(function(o) {
      html += '<tr><td>' + escaparHtml(o.c.nombre || '') + '</td>'
        + '<td>' + escaparHtml(o.c.creado ? String(o.c.creado).slice(0, 10) : '') + '</td>'
        + '<td class="pla-acciones">'
        + (o.c.docUrl ? '<a class="btn-accent" href="' + escaparHtml(o.c.docUrl) + '" target="_blank" rel="noopener">Abrir Doc</a> ' : '')
        + '<button type="button" class="btn-accent" onclick="plcUsarCargada(' + o.i + ', this)">Generar planes</button>'
        + '</td></tr>';
    });
    html += '</tbody></table></div>';
  } else if (errDrive) {
    html += '<h3 class="pla-grupo-titulo">Cargadas en Drive</h3>'
      + '<p class="desc">No se pudieron cargar las secuencias: '
      + escaparHtml(errDrive.message) + '</p>';
  }
  cont.innerHTML = html;
}

/* Muestra el texto de la secuencia guardada (para revisarlo). */
function plaVerTexto(id) {
  var cont = document.getElementById('pla-ver');
  if (!cont) return;
  cont.innerHTML = '<p class="desc">Cargando texto…</p>';
  apiFetch('planeacion', { params: { accion: 'obtener', id: id } })
    .then(function(res) {
      var s = res.secuencia;
      /* Fase 7: las mensuales muestran su mes y su proyecto. */
      var titulo = escaparHtml(s.materia) + ' — ' + escaparHtml(s.tema);
      var desc = escaparHtml(s.nivel) + ' ' + escaparHtml(s.grado) + ' · ' + escaparHtml(s.periodo)
        + ' · ' + escaparHtml(String(s.sesiones)) + ' sesiones de ' + escaparHtml(String(s.duracion)) + ' min';
      if (s.tipo === 'mensual') {
        titulo = 'Planeación mensual — ' + escaparHtml(s.materia) + ' — ' + escaparHtml(s.grado)
          + ' — ' + escaparHtml(s.mes || '') + ' ' + escaparHtml(s.cicloEscolar ? String(s.cicloEscolar).slice(0, 4) : '');
        desc = escaparHtml(s.nivel) + ' ' + escaparHtml(s.grado) + ' · ' + escaparHtml(s.periodo)
          + ' · ' + escaparHtml(s.mes || '') + ' ' + escaparHtml(s.cicloEscolar || '')
          + ' · ' + escaparHtml(String(s.sesiones)) + ' sesiones de ' + escaparHtml(String(s.duracion)) + ' min';
      }
      cont.innerHTML = '<h3 class="zona-titulo">' + titulo + '</h3>'
        + '<p class="desc">' + desc + '</p>'
        + '<pre class="pla-texto">' + escaparHtml(s.textoSecuencia || '') + '</pre>';
      cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudo cargar el texto: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Genera los planes diarios de una secuencia con Gemini (un plan por
   sesión) y los deja editables antes de guardar. */
function plaGenerarPlanes(id, boton) {
  var cont = document.getElementById('pla-planes');
  if (!cont) return;
  plaSecuenciaPlanesId_ = id;
  cont.innerHTML = '<p class="desc">Generando planes diarios con Gemini…</p>';
  /* Fase 7: se lee primero el tipo para la nota (las mensuales usan
     las fechas reales de sus sesiones, no «(por definir)»). */
  apiFetch('planeacion', { params: { accion: 'obtener', id: id } })
    .then(function(resObt) {
      var esMensual = resObt.secuencia && resObt.secuencia.tipo === 'mensual';
      return apiFetch('planeacion', {
        method: 'POST', params: { accion: 'generar_planes' }, body: { id: id }, boton: boton || null
      }).then(function(res) {
        cont.innerHTML = '<h3 class="zona-titulo">Planes diarios</h3>'
          + '<p class="desc">' + (esMensual
            ? 'Revisa los planes y corrígelos antes de guardar. Cada plan lleva la fecha real de su sesión.'
            : 'Revisa los planes y corrígelos antes de guardar. La fecha queda «(por definir)» para que la pongas tú.') + '</p>'
          + '<textarea id="pla-planes-texto" rows="14">' + escaparHtml(res.texto || '') + '</textarea>'
          + '<button type="button" class="btn-primary" onclick="plaGuardarPlanes(this)">Guardar planes diarios</button>'
          + '<div id="pla-planes-estado" class="estado-msg"></div>';
        cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      });
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron generar los planes: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Guarda los planes diarios revisados (crea su Doc en Drive). */
function plaGuardarPlanes(boton) {
  var txt = document.getElementById('pla-planes-texto');
  var estado = document.getElementById('pla-planes-estado');
  var texto = txt ? txt.value.trim() : '';
  if (!plaSecuenciaPlanesId_) {
    if (estado) estado.textContent = 'Primero genera los planes de una secuencia.';
    return;
  }
  if (!texto) {
    if (estado) estado.textContent = 'El texto de los planes está vacío.';
    showToast('El texto de los planes está vacío.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Guardando planes…';
  apiFetch('planeacion', {
    method: 'POST', params: { accion: 'guardar_planes' },
    body: { id: plaSecuenciaPlanesId_, texto: texto }, boton: boton || null
  })
    .then(function(res) {
      if (estado) estado.textContent = 'Planes diarios guardados.';
      showToast('Planes diarios guardados.' + (res.docUrl ? ' Doc creado en Drive.' : ''), 'exito');
      plaSecuenciaPlanesId_ = 0;
      plaCargarLista();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudieron guardar: ' + err.message;
      showToast('No se pudieron guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* Muestra los planes diarios ya guardados de una secuencia. */
function plaVerPlanes(id) {
  var cont = document.getElementById('pla-ver');
  if (!cont) return;
  cont.innerHTML = '<p class="desc">Cargando planes…</p>';
  apiFetch('planeacion', { params: { accion: 'obtener', id: id } })
    .then(function(res) {
      var s = res.secuencia;
      /* Fase 7: las mensuales muestran su mes y su proyecto. */
      var titulo = 'Planes diarios — ' + escaparHtml(s.materia) + ' — ' + escaparHtml(s.tema);
      if (s.tipo === 'mensual') {
        titulo = 'Planes diarios — ' + escaparHtml(s.materia) + ' — ' + escaparHtml(s.grado)
          + ' — ' + escaparHtml(s.mes || '') + ' ' + escaparHtml(s.cicloEscolar ? String(s.cicloEscolar).slice(0, 4) : '');
      }
      cont.innerHTML = '<h3 class="zona-titulo">' + titulo + '</h3>'
        + '<pre class="pla-texto">' + escaparHtml(s.textoPlanes || '') + '</pre>';
      cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron cargar los planes: ' + escaparHtml(err.message) + '</p>';
    });
}

/* ==========================================================================
   FASE 7 — Planeación mensual (prefijo plm-)
   ========================================================================== */

/* Ciclo escolar actual según el calendario: si el mes es agosto o
   posterior, AAAA–AAAA+1; si no, AAAA-1–AAAA (dic 2026 → 2026-2027). */
function plmCicloActual_() {
  var hoy = new Date();
  var anio = hoy.getFullYear();
  if (hoy.getMonth() >= 7) return anio + '-' + (anio + 1);
  return (anio - 1) + '-' + anio;
}

/* Selector de tipo en «Nueva secuencia»: muestra un formulario u otro. */
function plmMostrarTipo(tipo) {
  plmTipo_ = (tipo === 'mensual') ? 'mensual' : 'tema';
  var btnTema = document.getElementById('plm-tipo-tema');
  var btnMensual = document.getElementById('plm-tipo-mensual');
  var formTema = document.getElementById('pla-form-tema');
  var formMensual = document.getElementById('plm-form-mensual');
  if (btnTema) { btnTema.classList.toggle('asis-tab-activo', plmTipo_ === 'tema'); btnTema.setAttribute('aria-selected', plmTipo_ === 'tema' ? 'true' : 'false'); }
  if (btnMensual) { btnMensual.classList.toggle('asis-tab-activo', plmTipo_ === 'mensual'); btnMensual.setAttribute('aria-selected', plmTipo_ === 'mensual' ? 'true' : 'false'); }
  if (formTema) formTema.style.display = plmTipo_ === 'tema' ? '' : 'none';
  if (formMensual) formMensual.style.display = plmTipo_ === 'mensual' ? '' : 'none';
}

/* ---------------- Datos del formulario mensual ---------------- */
function plmLeerDatos_() {
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }
  var duracion = parseInt(val('plm-duracion'), 10);
  return {
    tipo: 'mensual',
    materia: val('plm-materia'),
    nivel: val('plm-nivel'),
    grado: val('plm-grado'),
    periodo: val('plm-periodo'),
    mes: val('plm-mes'),
    ciclo_escolar: val('plm-ciclo'),
    horario: val('plm-horario'),
    proyecto: val('plm-proyecto'),
    campo_formativo: val('plm-campo'),
    metodologia: val('plm-metodologia'),
    ejes: val('plm-ejes'),
    problema: val('plm-problema'),
    proposito: val('plm-proposito'),
    contenidos: val('plm-contenidos'),
    pda: val('plm-pda'),
    instrumentos: val('plm-instrumentos'),
    adecuaciones: val('plm-adecuaciones'),
    material: val('plm-material'),
    observaciones: val('plm-observaciones'),
    duracion: isNaN(duracion) ? 50 : duracion,
    sesiones: plmLeerSesiones_()
  };
}

/* Lee las filas de la tabla de sesiones (en el orden en que están). */
function plmLeerSesiones_() {
  var cont = document.getElementById('plm-sesiones');
  var filas = [];
  if (!cont) return filas;
  var nodos = cont.querySelectorAll('.plm-sesion');
  nodos.forEach(function(fila, i) {
    function v(campo) {
      var el = fila.querySelector('[data-campo="' + campo + '"]');
      if (!el) return '';
      if (el.type === 'checkbox') return el.checked;
      return el.value.trim();
    }
    filas.push({
      n: i + 1,
      fecha: v('fecha'),
      tema_manual: v('tema_manual'),
      pagina: v('pagina'),
      sin_sesion: !!v('sin_sesion'),
      motivo: v('motivo'),
      inicio: v('inicio'),
      desarrollo: v('desarrollo'),
      cierre: v('cierre'),
      producto: v('producto'),
      evaluacion: v('evaluacion')
    });
  });
  return filas;
}

/* Renumera las filas («Sesión N») tras agregar o quitar. */
function plmRenumerarSesiones_() {
  var cont = document.getElementById('plm-sesiones');
  if (!cont) return;
  cont.querySelectorAll('.plm-sesion').forEach(function(fila, i) {
    var n = fila.querySelector('.plm-sesion-n');
    if (n) n.textContent = String(i + 1);
    fila.setAttribute('data-indice', String(i + 1));
  });
}

/* Agrega una fila de sesión vacía a la tabla. Si se pasa `datos`, la
   fila se prellena (lo usa Duplicar). */
function plmAgregarFilaSesion(datos) {
  var cont = document.getElementById('plm-sesiones');
  if (!cont) return null;
  var d = datos || {};
  var fila = document.createElement('div');
  fila.className = 'card plm-sesion';
  fila.style.marginBottom = '12px';
  var sinSesion = !!d.sin_sesion;
  fila.innerHTML =
    '<div style="display:flex;justify-content:space-between;align-items:center;">'
    + '<strong>Sesión <span class="plm-sesion-n"></span></strong>'
    + '<button type="button" class="btn-accent" onclick="plmQuitarFilaSesion(this)">Quitar</button>'
    + '</div>'
    + '<div class="alu-filtros">'
    + '<div class="alu-campo"><label>Fecha</label><input type="date" data-campo="fecha" value="' + escaparHtml(d.fecha || '') + '"></div>'
    + '<div class="alu-campo"><label>Tema del manual</label><input type="text" data-campo="tema_manual" maxlength="200" placeholder="Ej. Tema 7 – Columnas en Microsoft Word" value="' + escaparHtml(sinSesion ? '' : (d.tema_manual || '')) + '"></div>'
    + '<div class="alu-campo"><label>Página</label><input type="text" data-campo="pagina" maxlength="30" placeholder="Ej. 28" value="' + escaparHtml(d.pagina || '') + '"></div>'
    + '<div class="alu-campo"><label class="obs-modo-opcion"><input type="checkbox" data-campo="sin_sesion" onchange="plmActualizarFilaSinSesion(this)"' + (sinSesion ? ' checked' : '') + '> Sin sesión</label></div>'
    + '<div class="alu-campo"><label>Motivo (si no hay sesión)</label><input type="text" data-campo="motivo" maxlength="200" placeholder="Ej. Consejo Técnico Escolar - CTE" value="' + escaparHtml(d.motivo || '') + '"></div>'
    + '</div>'
    + '<div class="alu-filtros">'
    + '<div class="alu-campo u-campo-completo"><label>Inicio</label><textarea rows="2" data-campo="inicio">' + escaparHtml(d.inicio || '') + '</textarea></div>'
    + '<div class="alu-campo u-campo-completo"><label>Desarrollo</label><textarea rows="3" data-campo="desarrollo">' + escaparHtml(d.desarrollo || '') + '</textarea></div>'
    + '<div class="alu-campo u-campo-completo"><label>Cierre</label><textarea rows="2" data-campo="cierre">' + escaparHtml(d.cierre || '') + '</textarea></div>'
    + '<div class="alu-campo"><label>Producto</label><input type="text" data-campo="producto" maxlength="200" value="' + escaparHtml(d.producto || '') + '"></div>'
    + '<div class="alu-campo"><label>Evaluación</label><input type="text" data-campo="evaluacion" maxlength="200" value="' + escaparHtml(d.evaluacion || '') + '"></div>'
    + '</div>'
    + '<button type="button" class="btn-accent" onclick="plmGenerarSesion(this)">Generar esta sesión con Gemini</button>';
  cont.appendChild(fila);
  if (sinSesion) plmActualizarFilaSinSesion(fila.querySelector('[data-campo="sin_sesion"]'));
  plmRenumerarSesiones_();
  return fila;
}

/* Quita una fila de sesión (queda al menos una). */
function plmQuitarFilaSesion(boton) {
  var cont = document.getElementById('plm-sesiones');
  var fila = boton ? boton.closest('.plm-sesion') : null;
  if (!cont || !fila) return;
  if (cont.querySelectorAll('.plm-sesion').length <= 1) {
    showToast('La planeación necesita al menos una sesión.', 'error');
    return;
  }
  fila.remove();
  plmRenumerarSesiones_();
}

/* Al marcar «Sin sesión», la fila ya no pide Inicio/Desarrollo/Cierre
   (se deshabilitan; los valores se conservan por si se desmarca). */
function plmActualizarFilaSinSesion(check) {
  var fila = check ? check.closest('.plm-sesion') : null;
  if (!fila) return;
  var sin = !!check.checked;
  ['tema_manual', 'inicio', 'desarrollo', 'cierre', 'producto', 'evaluacion'].forEach(function(campo) {
    var el = fila.querySelector('[data-campo="' + campo + '"]');
    if (el) el.disabled = sin;
  });
  var motivo = fila.querySelector('[data-campo="motivo"]');
  if (motivo) motivo.disabled = false;
}

/* ---------------- Gemini por sesión ---------------- */
/* Genera UNA sesión (la fila del botón) con Gemini y rellena sus
   campos. Devuelve una promesa (para «Generar todas»). */
function plmGenerarSesion(boton) {
  var estado = document.getElementById('plm-estado');
  var fila = boton ? boton.closest('.plm-sesion') : null;
  if (!fila) return Promise.resolve(false);
  var datos = plmLeerDatos_();
  var filas = fila.parentNode ? fila.parentNode.querySelectorAll('.plm-sesion') : [];
  var indice = 1;
  for (var i = 0; i < filas.length; i++) {
    if (filas[i] === fila) { indice = i + 1; break; }
  }
  var sesion = plmLeerSesiones_()[indice - 1] || {};
  if (sesion.sin_sesion) {
    if (estado) estado.textContent = 'Esa fila es una suspensión (sin sesión): no se genera texto para ella.';
    showToast('Esa fila es una suspensión (sin sesión).', 'error');
    return Promise.resolve(false);
  }
  if (!sesion.fecha || !sesion.tema_manual) {
    if (estado) estado.textContent = 'La sesión necesita fecha y tema del manual antes de generarla.';
    showToast('La sesión necesita fecha y tema del manual.', 'error');
    return Promise.resolve(false);
  }
  if (estado) estado.textContent = 'Generando la sesión ' + indice + ' con Gemini…';
  return apiFetch('planeacion', {
    method: 'POST', params: { accion: 'generar_sesion' },
    body: { datos: datos, sesion: sesion, indice: indice }, boton: boton || null
  })
    .then(function(res) {
      function poner(campo, valor) {
        var el = fila.querySelector('[data-campo="' + campo + '"]');
        if (el) el.value = valor || '';
      }
      poner('inicio', res.inicio);
      poner('desarrollo', res.desarrollo);
      poner('cierre', res.cierre);
      poner('producto', res.producto);
      poner('evaluacion', res.evaluacion);
      if (estado) estado.textContent = 'Sesión ' + indice + ' generada. Revísala antes de guardar.';
      showToast('Sesión ' + indice + ' generada con Gemini.', 'exito');
      return true;
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo generar la sesión ' + indice + ': ' + err.message;
      showToast('No se pudo generar la sesión ' + indice + ': ' + escaparHtml(err.message), 'error');
      return false;
    });
}

/* Genera todas las sesiones, una por una, en secuencia (NO una sola
   llamada al servidor para todo el mes), mostrando el progreso. */
function plmGenerarTodas(boton) {
  var estado = document.getElementById('plm-estado');
  var cont = document.getElementById('plm-sesiones');
  if (!cont) return;
  var filas = Array.prototype.slice.call(cont.querySelectorAll('.plm-sesion'));
  var total = filas.length;
  var hechas = 0;
  var i = 0;
  if (estado) estado.textContent = 'Generando las sesiones con Gemini…';
  function siguiente() {
    if (i >= total) {
      if (estado) estado.textContent = 'Listo: ' + hechas + ' de ' + total + ' sesiones generadas. Revisa cada una antes de guardar.';
      showToast('Sesiones generadas: ' + hechas + ' de ' + total + '.', 'exito');
      return;
    }
    var fila = filas[i];
    var btn = fila.querySelector('[onclick^="plmGenerarSesion"]');
    var sin = fila.querySelector('[data-campo="sin_sesion"]');
    i++;
    if (sin && sin.checked) { siguiente(); return; }
    if (estado) estado.textContent = 'Generando sesión ' + i + ' de ' + total + '…';
    plmGenerarSesion(btn).then(function(ok) {
      if (ok) hechas++;
      siguiente();
    });
  }
  siguiente();
}

/* Propone la PDA y las adecuaciones DUA (TEA/TDAH) del mes con Gemini
   a partir de los temas del manual. El maestro las corrige a mano. */
function plmGenerarPropuesta(boton) {
  var estado = document.getElementById('plm-estado');
  var datos = plmLeerDatos_();
  if (faltanCampos_([datos.materia, datos.nivel, datos.grado, datos.periodo, datos.mes, datos.ciclo_escolar, datos.horario, datos.proyecto, datos.proposito], estado,
      'Completa la materia, el nivel, el grado, el periodo, el mes, el ciclo, el horario, el proyecto y el propósito.')) return;
  if (!datos.sesiones.length) {
    if (estado) estado.textContent = 'Agrega al menos una sesión con su tema del manual.';
    showToast('Agrega al menos una sesión.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Proponiendo PDA y adecuaciones con Gemini…';
  apiFetch('planeacion', {
    method: 'POST', params: { accion: 'generar_propuesta' },
    body: { datos: datos, sesiones: datos.sesiones }, boton: boton || null
  })
    .then(function(res) {
      var pda = document.getElementById('plm-pda');
      var adec = document.getElementById('plm-adecuaciones');
      if (pda && res.pda) pda.value = res.pda;
      if (adec && res.adecuaciones) adec.value = res.adecuaciones;
      if (estado) estado.textContent = 'Propuesta generada. Revísala y corrígela: es específica de tus alumnos.';
      showToast('PDA y adecuaciones propuestas con Gemini.', 'exito');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo generar la propuesta: ' + err.message;
      showToast('No se pudo generar la propuesta: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Guardar planeación mensual ---------------- */
function plmGuardarMensual(boton) {
  var estado = document.getElementById('plm-estado');
  var datos = plmLeerDatos_();
  if (faltanCampos_([datos.materia, datos.nivel, datos.grado, datos.periodo, datos.mes, datos.ciclo_escolar, datos.horario, datos.proyecto, datos.proposito], estado,
      'Completa la materia, el nivel, el grado, el periodo, el mes, el ciclo, el horario, el proyecto y el propósito.')) return;
  if (!datos.sesiones.length) {
    if (estado) estado.textContent = 'Agrega al menos una sesión.';
    showToast('Agrega al menos una sesión.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Guardando planeación mensual…';
  apiFetch('planeacion', {
    method: 'POST', params: { accion: 'guardar' }, body: { datos: datos }, boton: boton || null
  })
    .then(function(res) {
      if (estado) estado.textContent = 'Planeación mensual guardada.';
      showToast('Planeación mensual guardada.' + (res.docUrl ? ' Doc creado en Drive.' : ''), 'exito');
      /* Como en «Por tema»: se limpia el formulario y se vuelve a la
         lista (así no se guarda dos veces la misma por accidente). */
      plmLimpiarFormulario_();
      plaMostrarTab('lista');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* Deja el formulario mensual en su estado inicial (3 filas vacías,
   mes y ciclo actuales, nivel Primaria). */
function plmLimpiarFormulario_() {
  function poner(id, valor) {
    var el = document.getElementById(id);
    if (el) el.value = valor;
  }
  ['plm-materia', 'plm-grado', 'plm-horario', 'plm-proyecto', 'plm-campo', 'plm-metodologia',
   'plm-ejes', 'plm-problema', 'plm-proposito', 'plm-contenidos', 'plm-pda',
   'plm-instrumentos', 'plm-adecuaciones', 'plm-material', 'plm-observaciones'].forEach(function(id) { poner(id, ''); });
  poner('plm-duracion', '50');
  var selMes = document.getElementById('plm-mes');
  if (selMes) selMes.value = PLM_MESES[new Date().getMonth()];
  poner('plm-ciclo', plmCicloActual_());
  var cont = document.getElementById('plm-sesiones');
  if (cont) {
    cont.innerHTML = '';
    plmAgregarFilaSesion();
    plmAgregarFilaSesion();
    plmAgregarFilaSesion();
  }
}

/* ---------------- Duplicar (solo del lado del cliente) ---------------- */
/* Carga una mensual guardada en el formulario mensual, LIMPIA el grado
   y el horario (el maestro debe poner el grupo nuevo), cambia a la
   pestaña «Nueva secuencia» y avisa. No hay acción de servidor para
   duplicar: la copia se ajusta en el formulario antes de guardar. */
function plmDuplicar(id, boton) {
  var estado = document.getElementById('plm-estado');
  apiFetch('planeacion', { params: { accion: 'obtener', id: id }, boton: boton || null })
    .then(function(res) {
      var s = res.secuencia;
      if (!s || s.tipo !== 'mensual') {
        showToast('Esa secuencia no es una planeación mensual.', 'error');
        return;
      }
      function poner(idEl, valor) {
        var el = document.getElementById(idEl);
        if (el) el.value = valor == null ? '' : String(valor);
      }
      poner('plm-materia', s.materia);
      poner('plm-nivel', s.nivel);
      poner('plm-grado', '');
      poner('plm-periodo', s.periodo);
      poner('plm-mes', s.mes);
      poner('plm-ciclo', s.cicloEscolar);
      poner('plm-horario', '');
      poner('plm-proyecto', s.proyecto || s.tema);
      poner('plm-campo', s.campoFormativo);
      poner('plm-metodologia', s.metodologia);
      poner('plm-ejes', s.ejes);
      poner('plm-problema', s.problema);
      poner('plm-proposito', s.proposito);
      poner('plm-contenidos', s.contenidos);
      poner('plm-pda', s.pda);
      poner('plm-instrumentos', s.instrumentos);
      poner('plm-adecuaciones', s.adecuaciones);
      poner('plm-material', s.material);
      poner('plm-observaciones', s.observaciones);
      poner('plm-duracion', s.duracion);
      var cont = document.getElementById('plm-sesiones');
      if (cont) {
        cont.innerHTML = '';
        var sesiones = (s.sesionesJson && s.sesionesJson.length) ? s.sesionesJson : [];
        if (!sesiones.length) plmAgregarFilaSesion();
        sesiones.forEach(function(fila) { plmAgregarFilaSesion(fila); });
      }
      plmMostrarTipo('mensual');
      plaMostrarTab('nueva');
      if (estado) estado.textContent = 'Copia cargada: cambia el grado y el horario, ajusta las fechas y guarda.';
      showToast('Copia cargada: cambia el grado y el horario, ajusta las fechas y guarda.', 'exito');
      var form = document.getElementById('plm-form-mensual');
      if (form) form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    })
    .catch(function(err) {
      showToast('No se pudo duplicar: ' + escaparHtml(err.message), 'error');
    });
}

/* ==========================================================================
   FASE 7b — Cargar secuencia (prefijo plc-, ids con prefijo plc-)
   El maestro sube su documento de secuencia (.docx, .doc o PDF); la app
   lo convierte en Google Doc en Drive (carpeta «Planeación») y Gemini
   arma los planes diarios con lo que trae el documento. Nada se guarda
   en la base de datos: la secuencia y los planes viven solo en Drive.
   ========================================================================== */

var plcSesiones_ = [];       /* Sesiones extraídas del Doc cargado. */
var plcDocId_ = '';          /* Doc de la secuencia cargada en Drive. */
var plcDatos_ = null;        /* Datos del formulario de carga. */
var plcCargadas_ = [];       /* Secuencias cargadas listadas de Drive. */
var PLC_ARCHIVO_MAX_BYTES = 10 * 1024 * 1024;

/* ---------------- Llamadas al endpoint cargar-secuencia ---------------- */
/* Como apiFetch (app-core.js), pero con soporte para FormData: cuando el
   body es FormData NO pone Content-Type: application/json (el navegador
   pone el multipart con su frontera). Ante JSON no válido lanza «El
   servidor no respondió en formato JSON (HTTP n)»; ante 401 limpia la
   sesión y vuelve al login, como apiFetch. */
function plcFetchJson_(url, opts) {
  opts = opts || {};
  var method = (opts.method || 'GET').toUpperCase();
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
  var esForm = (typeof FormData !== 'undefined') && (opts.body instanceof FormData);
  if (method !== 'GET' && opts.body) {
    if (esForm) {
      fetchOpts.body = opts.body;
    } else {
      fetchOpts.headers = { 'Content-Type': 'application/json' };
      fetchOpts.body = JSON.stringify(opts.body);
    }
  }
  return fetch(url, fetchOpts)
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
    .catch(function(err) {
      liberar();
      if (err && err.status === 401) {
        try { sessionStorage.removeItem(SESION_CLAVE); } catch (e) {}
        if (typeof mostrarLogin_ === 'function') mostrarLogin_();
      }
      throw err;
    })
    .then(function(res) { liberar(); return res; });
}

/* ---------------- Datos del formulario de carga ---------------- */
function plcLeerDatos_() {
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }
  var duracion = parseInt(val('plc-duracion'), 10);
  return {
    materia: val('plc-materia'),
    nivel: val('plc-nivel'),
    grado: val('plc-grado'),
    mes: val('plc-mes'),
    periodo: val('plc-periodo'),
    ciclo_escolar: val('plc-ciclo'),
    duracion: isNaN(duracion) ? 50 : duracion
  };
}

/* ---------------- Subir la secuencia a Drive ---------------- */
function plcSubir(boton) {
  var estado = document.getElementById('plc-estado');
  var sub = document.getElementById('plc-subida');
  var input = document.getElementById('plc-archivo');
  var archivo = (input && input.files) ? input.files[0] : null;
  if (!archivo) {
    if (estado) estado.textContent = 'Elige el archivo de la secuencia (.docx, .doc o PDF).';
    showToast('Elige el archivo de la secuencia (.docx, .doc o PDF).', 'error');
    return;
  }
  if (archivo.size > PLC_ARCHIVO_MAX_BYTES) {
    if (estado) estado.textContent = 'El archivo es muy grande (máximo 10 MB).';
    showToast('El archivo es muy grande (máximo 10 MB).', 'error');
    return;
  }
  var datos = plcLeerDatos_();
  if (faltanCampos_([datos.materia, datos.nivel, datos.grado, datos.mes || datos.periodo], estado,
      'Completa la materia, el nivel, el grado y el mes o el periodo.')) return;
  var fd = new FormData();
  fd.append('archivo', archivo);
  fd.append('materia', datos.materia);
  fd.append('nivel', datos.nivel);
  fd.append('grado', datos.grado);
  fd.append('mes', datos.mes);
  fd.append('periodo', datos.periodo);
  fd.append('ciclo_escolar', datos.ciclo_escolar);
  fd.append('duracion', String(datos.duracion));
  if (estado) estado.textContent = 'Subiendo la secuencia a Drive…';
  plcFetchJson_('api/cargar-secuencia.php?accion=subir', { method: 'POST', body: fd, boton: boton || null })
    .then(function(res) {
      plcDocId_ = res.docId;
      plcDatos_ = datos;
      if (estado) estado.textContent = 'Secuencia subida a Drive.';
      if (sub) {
        sub.innerHTML = '<p class="desc">«' + escaparHtml(res.nombre || '') + '» guardado en Drive (no en la base de datos).</p>'
          + (res.docUrl ? '<a class="btn-accent" href="' + escaparHtml(res.docUrl) + '" target="_blank" rel="noopener">Abrir Doc en Drive</a> ' : '')
          + '<button type="button" class="btn-primary" onclick="plcExtraerSesiones(plcDocId_, plcDatos_, this)">Generar planes diarios</button>';
      }
      showToast('Secuencia subida a Drive.', 'exito');
      plcCargarListaCargadas();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo subir: ' + err.message;
      showToast('No se pudo subir: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Extraer las sesiones del Doc ---------------- */
/* Lee el Doc con Gemini (una llamada) y dibuja la tabla de revisión:
   una fila por sesión con la fecha EDITABLE, el tema, la página y la
   marca «Sin sesión» con su motivo. Las filas sin sesión no generan
   plan. */
function plcExtraerSesiones(docId, datos, boton) {
  var cont = document.getElementById('plc-sesiones');
  if (!cont) return;
  plcDocId_ = docId;
  plcDatos_ = datos;
  cont.innerHTML = '<p class="desc">Leyendo la secuencia y extrayendo sus sesiones con Gemini…</p>';
  plcFetchJson_('api/cargar-secuencia.php?accion=extraer_sesiones', {
    method: 'POST', body: { docId: docId, datos: datos }, boton: boton || null
  })
    .then(function(res) {
      plcSesiones_ = res.sesiones || [];
      var html = '<h3 class="zona-titulo">Sesiones de la secuencia</h3>';
      if (res.advertencias && res.advertencias.length) {
        html += '<p class="desc">' + res.advertencias.map(function(a) { return escaparHtml(a); }).join('<br>') + '</p>';
      }
      html += '<p class="desc">Revisa las fechas y los temas antes de generar: la fecha se puede corregir aquí.</p>'
        + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
        + '<th>#</th><th>Fecha</th><th>Tema del manual</th><th>Página</th><th></th>'
        + '</tr></thead><tbody>';
      plcSesiones_.forEach(function(s, i) {
        html += '<tr><td>' + escaparHtml(String(s.n)) + '</td>'
          + '<td><input type="date" data-plc-fecha="' + i + '" value="' + escaparHtml(s.fecha || '') + '"' + (s.sin_sesion ? ' disabled' : '') + '></td>'
          + '<td>' + escaparHtml(s.sin_sesion ? 'SUSPENSIÓN DE LABORES DOCENTES' : (s.tema_manual || '')) + '</td>'
          + '<td>' + escaparHtml(s.pagina || '') + '</td>'
          + '<td>' + (s.sin_sesion ? 'Sin sesión: ' + escaparHtml(s.motivo || '') : '') + '</td></tr>';
      });
      html += '</tbody></table></div>'
        + '<button type="button" class="btn-primary" onclick="plcGenerarPlanesTodos(this)">Generar planes diarios</button>'
        + '<div id="plc-sesiones-estado" class="estado-msg"></div>';
      cont.innerHTML = html;
      cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron extraer las sesiones: ' + escaparHtml(err.message) + '</p>';
    });
}

/* ¿La fecha es AAAA-MM-DD real? (el input date ya la normaliza, pero
   el maestro pudo borrarla o escribirla a mano). */
function plcFechaValida_(fecha) {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha || '')) return false;
  var partes = fecha.split('-');
  var dt = new Date(+partes[0], +partes[1] - 1, +partes[2]);
  return dt.getFullYear() === +partes[0] && dt.getMonth() === +partes[1] - 1 && dt.getDate() === +partes[2];
}

/* ---------------- Generar los planes diarios ---------------- */
/* Como plmGenerarTodas: una llamada por sesión, en secuencia, con
   progreso («Generando plan 2 de 4…»). Salta las filas sin sesión y
   las sin fecha válida (y avisa cuántas se saltaron). Los planes se
   concatenan en el orden de las sesiones y quedan editables. */
function plcGenerarPlanesTodos(boton) {
  var cont = document.getElementById('plc-planes');
  var estadoSes = document.getElementById('plc-sesiones-estado');
  var txt = document.getElementById('plc-planes-texto');
  var estadoPlanes = document.getElementById('plc-planes-estado');
  if (!cont) return;
  /* Recoger las fechas editadas en la tabla de revisión. */
  document.querySelectorAll('[data-plc-fecha]').forEach(function(inp) {
    var i = parseInt(inp.getAttribute('data-plc-fecha'), 10);
    if (plcSesiones_[i]) plcSesiones_[i].fecha = inp.value.trim();
  });
  var total = plcSesiones_.filter(function(s) { return !s.sin_sesion; }).length;
  var planes = [];
  var hechas = 0;
  var saltadas = 0;
  var i = 0;
  if (boton) boton.disabled = true;
  if (estadoSes) estadoSes.textContent = 'Generando planes diarios con Gemini…';
  function siguiente() {
    if (i >= plcSesiones_.length) {
      if (boton) boton.disabled = false;
      if (txt) txt.value = planes.join('\n\n');
      cont.style.display = '';
      if (estadoPlanes) {
        estadoPlanes.textContent = 'Listo: ' + hechas + ' de ' + total + ' planes generados.'
          + (saltadas ? ' Se saltaron ' + saltadas + ' sesión(es) sin fecha válida.' : '')
          + ' Revisa los planes antes de guardar.';
      }
      if (estadoSes) estadoSes.textContent = '';
      showToast('Planes diarios generados: ' + hechas + ' de ' + total + '.', 'exito');
      cont.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      return;
    }
    var s = plcSesiones_[i];
    i++;
    if (s.sin_sesion) { siguiente(); return; }
    if (!plcFechaValida_(s.fecha)) { saltadas++; siguiente(); return; }
    if (estadoSes) estadoSes.textContent = 'Generando plan ' + (hechas + 1) + ' de ' + total + '…';
    plcFetchJson_('api/cargar-secuencia.php?accion=generar_plan', {
      method: 'POST',
      body: {
        docId: plcDocId_,
        sesion: { n: s.n, fecha: s.fecha, tema_manual: s.tema_manual, pagina: s.pagina },
        datos: plcDatos_
      }
    })
      .then(function(res) {
        if (res.plan) { planes.push(res.plan); hechas++; }
        siguiente();
      })
      .catch(function(err) {
        saltadas++;
        if (estadoSes) estadoSes.textContent = 'No se pudo generar el plan de la sesión ' + s.n + ': ' + err.message;
        siguiente();
      });
  }
  siguiente();
}

/* ---------------- Guardar los planes en Drive ---------------- */
function plcGuardarPlanes(boton) {
  var txt = document.getElementById('plc-planes-texto');
  var estado = document.getElementById('plc-planes-estado');
  var texto = txt ? txt.value.trim() : '';
  if (!texto) {
    if (estado) estado.textContent = 'El texto de los planes está vacío.';
    showToast('El texto de los planes está vacío.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Guardando planes en Drive…';
  plcFetchJson_('api/cargar-secuencia.php?accion=guardar_planes', {
    method: 'POST',
    body: { docId: plcDocId_, texto: texto, datos: plcDatos_ },
    boton: boton || null
  })
    .then(function(res) {
      if (estado) {
        estado.innerHTML = 'Planes diarios guardados en Drive.'
          + (res.docUrl ? ' <a href="' + escaparHtml(res.docUrl) + '" target="_blank" rel="noopener">Abrir Doc de planes</a>' : '');
      }
      showToast('Planes diarios guardados en Drive.', 'exito');
      plcCargarListaCargadas();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudieron guardar: ' + err.message;
      showToast('No se pudieron guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Imprimir los planes ---------------- */
/* Pone el texto en la hoja #plc-hoja, la muestra, marca el body con
   plc-imprimiendo (el CSS de impresión solo deja visible la hoja) y
   llama a window.print(). Al afterprint (con respaldo de 1000 ms)
   quita la clase y vuelve a ocultar la hoja. */
function plcImprimir() {
  var txt = document.getElementById('plc-planes-texto');
  var hoja = document.getElementById('plc-hoja');
  var hojaTexto = document.getElementById('plc-hoja-texto');
  var hojaTitulo = document.getElementById('plc-hoja-titulo');
  if (!txt || !hoja || !hojaTexto) return;
  if (hojaTitulo && plcDatos_) {
    hojaTitulo.textContent = 'Planes diarios — ' + (plcDatos_.materia || '') + ' — ' + (plcDatos_.grado || '')
      + ' — ' + (plcDatos_.mes || '');
  }
  hojaTexto.textContent = txt.value;
  hoja.style.display = 'block';
  document.body.classList.add('plc-imprimiendo');
  function limpiar() {
    document.body.classList.remove('plc-imprimiendo');
    hoja.style.display = 'none';
    window.removeEventListener('afterprint', limpiar);
  }
  window.addEventListener('afterprint', limpiar);
  setTimeout(limpiar, 1000);
  window.print();
}

/* ---------------- Secuencias cargadas (lista de Drive) ---------------- */
function plcCargarListaCargadas() {
  var cont = document.getElementById('plc-lista-cargadas');
  if (!cont) return;
  cont.innerHTML = '<h3 class="zona-titulo">Secuencias cargadas</h3><p class="desc">Cargando secuencias…</p>';
  plcFetchJson_('api/cargar-secuencia.php?accion=listar')
    .then(function(res) {
      plcCargadas_ = res.cargadas || [];
      if (!plcCargadas_.length) {
        cont.innerHTML = '<h3 class="zona-titulo">Secuencias cargadas</h3><p class="desc">Aún no hay secuencias cargadas.</p>';
        return;
      }
      var html = '<h3 class="zona-titulo">Secuencias cargadas</h3>'
        + '<p class="desc">' + res.total + ' secuencia(s) cargada(s) en Drive.</p>'
        + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
        + '<th>Secuencia</th><th>Creada</th><th></th>'
        + '</tr></thead><tbody>';
      plcCargadas_.forEach(function(c, i) {
        html += '<tr><td>' + escaparHtml(c.nombre || '') + '</td>'
          + '<td>' + escaparHtml(c.creado ? String(c.creado).slice(0, 10) : '') + '</td>'
          + '<td class="pla-acciones">'
          + (c.docUrl ? '<a class="btn-accent" href="' + escaparHtml(c.docUrl) + '" target="_blank" rel="noopener">Abrir Doc</a> ' : '')
          + '<button type="button" class="btn-accent" onclick="plcUsarCargada(' + i + ', this)">Generar planes</button>'
          + '</td></tr>';
      });
      html += '</tbody></table></div>';
      cont.innerHTML = html;
    })
    .catch(function(err) {
      cont.innerHTML = '<h3 class="zona-titulo">Secuencias cargadas</h3><p class="desc">No se pudieron cargar las secuencias: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* «Generar planes» de una secuencia ya cargada: prellena el
   formulario de carga con los datos parseados del nombre
   (materia/grado/mes/ciclo) y extrae sus sesiones. El nivel lo pone
   el maestro en el formulario (defecto Primaria). */
function plcUsarCargada(indice, boton) {
  var c = plcCargadas_[indice];
  if (!c) return;
  function poner(id, valor) {
    var el = document.getElementById(id);
    if (el) el.value = valor;
  }
  poner('plc-materia', c.materia || '');
  poner('plc-grado', c.grado || '');
  poner('plc-mes', c.mes || '');
  poner('plc-ciclo', c.anio ? (c.anio + '-' + (parseInt(c.anio, 10) + 1)) : '');
  var datos = plcLeerDatos_();
  if (!datos.nivel) datos.nivel = 'Primaria';
  plcExtraerSesiones(c.docId, datos, boton || null);
}

/* ---------------- Fase 47: secuencias de periodo ----------------
   Importadas a la BD (tabla secuencia_sesiones): tarjetas con
   progreso «N de M realizadas», línea de tiempo por sesión con
   marca de realizada + observación y plan diario por sesión.
   Ahora lee la sesión del día desde la BD (api/planeacion.php). */
var plpDetalleId_ = null;
/* Fase 47b: en la verificación en vivo de la 47, «Marcar realizada»,
   «Guardar observación» y cambiar de detalle con «Ver sesiones» no
   respondían de forma visible (sin toast de éxito ni de error y sin
   persistir). Correcciones de esta fase, sin renombrar ids, onclick
   ni funciones:
   - Estado visible en página (#plp-estado) al guardar/cargar, además
     del toast: nada de fallos silenciosos.
   - Tiempo límite en cada petición plp (apiFetch timeoutMs): si el
     hosting se cuelga, error claro en vez de botón bloqueado.
   - Guarda anti-doble por sesión/detalle y delegación de clics como
     respaldo del onclick en línea (data-plp-accion): si un camino no
     dispara, el otro sí, y la guarda evita el doble envío.
   - Al marcar/guardar se actualiza la tarjeta de la sesión y el
     progreso en sitio con lo que el servidor confirma guardado, sin
     re-renderizar todo el detalle ni perder la posición. */
var plpEnCurso_ = {};
var plpDetalleToken_ = 0;

function plpEstado_(mensaje) {
  var estado = document.getElementById('plp-estado');
  if (estado) estado.textContent = mensaje || '';
}

function plpFechaCorta_(fecha) {
  if (!fecha) return 'Sin fecha';
  var p = String(fecha).split('-');
  var meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
  var dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
  var d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
  return dias[d.getDay()] + ' ' + Number(p[2]) + ' ' + meses[Number(p[1]) - 1] + ' ' + p[0];
}

function plpSembrarPeriodo2(boton) {
  plpEstado_('Importando las secuencias del Periodo 2…');
  apiFetch('secuencias-periodo', { method: 'POST', params: { accion: 'sembrar_periodo2' }, boton: boton || null, timeoutMs: 30000 })
    .then(function(res) {
      var partes = (res.secuencias || []).map(function(s) {
        return s.grado + ': ' + s.sesiones + ' sesiones' + (s.creada ? ' (nueva)' : ' (ya existía, actualizada)');
      });
      plpEstado_('Importadas. ' + partes.join(' · ') + '.');
      showToast('Secuencias del Periodo 2 importadas.', 'exito');
      plpCargarLista();
    })
    .catch(function(err) {
      plpEstado_('No se pudieron importar: ' + err.message);
      showToast('No se pudieron importar: ' + escaparHtml(err.message), 'error');
    });
}

function plpCargarLista() {
  var cont = document.getElementById('plp-lista');
  if (!cont) return;
  apiFetch('secuencias-periodo', { params: { accion: 'listar_periodo' }, timeoutMs: 20000 })
    .then(function(res) {
      var lista = res.secuencias || [];
      if (!lista.length) {
        cont.innerHTML = '<p class="desc">Aún no hay secuencias de periodo importadas. Pulsa «Importar secuencias del Periodo 2».</p>';
        return;
      }
      cont.innerHTML = lista.map(function(s) {
        var pct = s.total ? Math.round(100 * s.realizadas / s.total) : 0;
        var html = '<div class="plp-tarjeta' + (plpDetalleId_ === s.id ? ' plp-tarjeta-activa' : '') + '">'
          + '<h4>' + escaparHtml(s.materia || '') + ' · ' + escaparHtml(s.nivel || '') + ' ' + escaparHtml(s.grado || '') + '</h4>'
          + '<p class="desc">' + escaparHtml(s.periodo || '') + ' · ' + escaparHtml(s.cicloEscolar || '')
          + ' · ' + escaparHtml(plpFechaCorta_(s.fecha)) + ' – ' + escaparHtml(plpFechaCorta_(s.fechaFin))
          + (s.horario ? ' · ' + escaparHtml(s.horario) : '') + '</p>'
          + '<p class="desc"><strong>' + s.realizadas + ' de ' + s.total + ' realizadas</strong>'
          + (s.proxima ? ' · Próxima: Sesión ' + s.proxima.n + ' · ' + escaparHtml(plpFechaCorta_(s.proxima.fecha))
              + (s.proxima.hora ? ' ' + escaparHtml(s.proxima.hora) + ' h' : '') + ' · ' + escaparHtml(s.proxima.tema || '') : ' · Sin sesiones próximas')
          + '</p>'
          + '<div class="plp-progreso"><div class="plp-progreso-barra" style="width:' + pct + '%"></div></div>'
          + '<button type="button" class="btn-accent" data-plp-accion="ver-detalle" data-plp-id="' + s.id + '" onclick="plpVerDetalle(' + s.id + ', this)">Ver sesiones</button> '
          + (s.docUrl ? '<a class="btn-accent" href="' + escaparHtml(s.docUrl) + '" target="_blank" rel="noopener">Abrir Doc</a>' : '')
          + '</div>';
        return html;
      }).join('');
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron cargar las secuencias de periodo: '
        + escaparHtml(err.message) + '</p>';
      plpEstado_('No se pudieron cargar las secuencias de periodo: ' + err.message);
    });
}

function plpVerDetalle(id, boton) {
  var cont = document.getElementById('plp-detalle');
  if (!cont) return;
  /* Un clic en otra tarjeta sustituye el detalle abierto sin recargar;
     el token descarta respuestas viejas si se pulsa rápido. */
  var token = ++plpDetalleToken_;
  plpDetalleId_ = id;
  cont.innerHTML = '<p class="desc">Cargando sesiones…</p>';
  plpEstado_('Cargando sesiones…');
  /* Fase 47c: desplazamiento inmediato, sin animación: con «smooth»
     la página seguía moviéndose cuando llegaba el siguiente clic y
     este caía fuera del botón (verificación en vivo de la 47b). */
  if (cont.scrollIntoView) cont.scrollIntoView({ behavior: 'auto', block: 'start' });
  apiFetch('secuencias-periodo', { params: { accion: 'obtener_periodo', id: id }, boton: boton || null, timeoutMs: 20000 })
    .then(function(res) {
      if (token !== plpDetalleToken_) return;
      plpRenderDetalle_(res.secuencia);
      plpEstado_('');
      /* Fase 47c: marcar la tarjeta activa en sitio, sin re-renderizar
         la lista: reemplazar #plp-lista destruía los botones bajo el
         cursor/automatización y el siguiente «Ver sesiones» no
         llegaba (verificación en vivo de la 47b). El progreso de las
         tarjetas se refresca al marcar/importar, como antes. */
      var tarjetas = document.querySelectorAll('#plp-lista .plp-tarjeta');
      tarjetas.forEach(function(t) {
        var b = t.querySelector('[data-plp-accion="ver-detalle"]');
        t.classList.toggle('plp-tarjeta-activa',
          !!b && parseInt(b.getAttribute('data-plp-id'), 10) === id);
      });
    })
    .catch(function(err) {
      if (token !== plpDetalleToken_) return;
      cont.innerHTML = '<p class="desc">No se pudo cargar la secuencia: ' + escaparHtml(err.message) + '</p>';
      plpEstado_('No se pudo cargar la secuencia: ' + err.message);
      showToast('No se pudo cargar la secuencia: ' + escaparHtml(err.message), 'error');
    });
}

function plpRenderDetalle_(s) {
  var cont = document.getElementById('plp-detalle');
  if (!cont || !s) return;
  var hoy = new Date();
  var hoyIso = hoy.getFullYear() + '-' + String(hoy.getMonth() + 1).padStart(2, '0')
    + '-' + String(hoy.getDate()).padStart(2, '0');
  var html = '<h4 id="plp-detalle-titulo">' + escaparHtml(s.materia || '') + ' · ' + escaparHtml(s.grado || '')
    + ' — <span id="plp-detalle-progreso">' + s.realizadas + ' de ' + s.total + ' realizadas</span></h4>';
  if (s.proyecto) html += '<p class="desc"><strong>Proyecto integrador:</strong> ' + escaparHtml(s.proyecto) + '</p>';
  if (s.evaluacion) html += '<p class="desc"><strong>Evaluación:</strong> ' + escaparHtml(s.evaluacion) + '</p>';
  if (s.pda) html += '<details class="plp-datos"><summary>Datos de la secuencia (PDA y adecuaciones)</summary>'
    + '<pre>' + escaparHtml(s.pda) + '</pre>'
    + (s.adecuaciones ? '<pre>' + escaparHtml(s.adecuaciones) + '</pre>' : '') + '</details>';
  html += (s.sesiones || []).map(function(x) {
    var pasada = x.fecha && x.fecha < hoyIso && !x.realizada && !x.sin_sesion;
    var h = '<div class="plp-sesion' + (x.realizada ? ' plp-realizada' : '') + (pasada ? ' plp-pendiente' : '') + '" id="plp-sesion-' + x.id + '">'
      + '<p class="plp-sesion-cab"><strong>Sesión ' + x.n + '</strong> · ' + escaparHtml(plpFechaCorta_(x.fecha))
      + (x.hora ? ' · ' + escaparHtml(x.hora) + ' h' : '')
      + (x.bloque ? ' <span class="plp-bloque">' + escaparHtml(x.bloque) + '</span>' : '')
      + ' <span class="plp-marca' + (pasada ? ' plp-marca-pendiente' : '') + '" id="plp-marca-' + x.id + '"'
      + (x.realizada || pasada ? '' : ' style="display:none;"') + '>'
      + (x.realizada ? 'Realizada' : (pasada ? 'Pendiente de marcar' : '')) + '</span>'
      + '<br>' + escaparHtml(x.tema || '') + '</p>';
    if (x.sin_sesion) {
      h += '<p class="desc">Sin sesión: ' + escaparHtml(x.motivo || '') + '</p>';
    } else {
      if (x.inicio) h += '<p class="desc"><strong>Inicio (10 min):</strong> ' + escaparHtml(x.inicio) + '</p>';
      if (x.desarrollo) h += '<p class="desc"><strong>Desarrollo (30 min):</strong> ' + escaparHtml(x.desarrollo) + '</p>';
      if (x.cierre) h += '<p class="desc"><strong>Cierre (10 min):</strong> ' + escaparHtml(x.cierre) + '</p>';
      if (x.producto) h += '<p class="desc"><strong>Producto:</strong> ' + escaparHtml(x.producto) + '</p>';
      if (x.evaluacion) h += '<p class="desc"><strong>Evaluación:</strong> ' + escaparHtml(x.evaluacion) + '</p>';
      if (x.ajuste) h += '<p class="desc"><strong>Ajuste razonable:</strong> ' + escaparHtml(x.ajuste) + '</p>';
      h += '<label class="plp-obs-label" for="plp-obs-' + x.id + '">Observación</label>'
        + '<textarea id="plp-obs-' + x.id + '" rows="2" placeholder="Anotación de la sesión (opcional)">'
        + escaparHtml(x.observacion || '') + '</textarea>'
        + '<div class="plp-acciones">'
        + '<button type="button" class="btn-accent" data-plp-accion="marcar" data-plp-id="' + x.id + '" data-plp-realizada="' + (x.realizada ? 'false' : 'true') + '" onclick="plpMarcarRealizada(' + x.id + ', ' + (x.realizada ? 'false' : 'true') + ', this)">'
        + (x.realizada ? 'Desmarcar realizada' : 'Marcar realizada') + '</button> '
        + '<button type="button" class="btn-accent" data-plp-accion="observacion" data-plp-id="' + x.id + '" data-plp-realizada="' + (x.realizada ? 'true' : 'false') + '" onclick="plpGuardarObservacion(' + x.id + ', ' + (x.realizada ? 'true' : 'false') + ', this)">Guardar observación</button> '
        + (x.plan
            ? '<button type="button" class="btn-accent" data-plp-accion="ver-plan" data-plp-id="' + x.id + '" onclick="plpVerPlan(' + x.id + ')">Ver plan</button> '
            : '<button type="button" class="btn-accent" data-plp-accion="generar-plan" data-plp-id="' + x.id + '" onclick="plpGenerarPlan(' + x.id + ', this)">Generar plan</button> ')
        + '</div>'
        + '<div id="plp-plan-' + x.id + '" class="plp-plan" style="display:none;">'
        + '<label for="plp-plan-texto-' + x.id + '">Plan diario (editable)</label>'
        + '<textarea id="plp-plan-texto-' + x.id + '" rows="12">' + escaparHtml(x.plan || '') + '</textarea>'
        + '<button type="button" class="btn-primary" data-plp-accion="guardar-plan" data-plp-id="' + x.id + '" onclick="plpGuardarPlan(' + x.id + ', this)">Guardar plan</button>'
        + '</div>';
    }
    return h + '</div>';
  }).join('');
  cont.innerHTML = html;
}

/* Actualiza en sitio la tarjeta de una sesión y el progreso del
   detalle con lo que el servidor confirmó guardado (Fase 47b). */
function plpActualizarSesionEnDetalle_(res) {
  if (!res || !res.sesion) return;
  var sesion = res.sesion;
  var tarjeta = document.getElementById('plp-sesion-' + sesion.id);
  if (tarjeta) {
    tarjeta.classList.toggle('plp-realizada', !!sesion.realizada);
    tarjeta.classList.remove('plp-pendiente');
    var marca = document.getElementById('plp-marca-' + sesion.id);
    if (marca) {
      marca.textContent = sesion.realizada ? 'Realizada' : '';
      marca.className = 'plp-marca';
      marca.style.display = sesion.realizada ? '' : 'none';
    }
    var obs = document.getElementById('plp-obs-' + sesion.id);
    if (obs) obs.value = sesion.observacion || '';
    var botones = tarjeta.querySelectorAll('[data-plp-accion="marcar"], [data-plp-accion="observacion"]');
    botones.forEach(function(b) {
      var esMarcar = b.getAttribute('data-plp-accion') === 'marcar';
      var valor = esMarcar ? !sesion.realizada : !!sesion.realizada;
      b.setAttribute('data-plp-realizada', valor ? 'true' : 'false');
      b.setAttribute('onclick', (esMarcar ? 'plpMarcarRealizada(' : 'plpGuardarObservacion(')
        + sesion.id + ', ' + (valor ? 'true' : 'false') + ', this)');
      if (esMarcar) b.textContent = sesion.realizada ? 'Desmarcar realizada' : 'Marcar realizada';
    });
  }
  var progreso = document.getElementById('plp-detalle-progreso');
  if (progreso && typeof res.realizadas !== 'undefined') {
    progreso.textContent = res.realizadas + ' de ' + res.total + ' realizadas';
  }
}

function plpMarcarRealizada(sesionId, realizada, boton) {
  var clave = 'sesion-' + sesionId;
  if (plpEnCurso_[clave]) return;
  plpEnCurso_[clave] = true;
  var obs = document.getElementById('plp-obs-' + sesionId);
  plpEstado_('Guardando la sesión…');
  /* Fase 47c: aviso inmediato también como toast: #plp-estado queda
     arriba de la tarjeta y con el detalle abierto no se ve; el
     maestro (y la verificación) necesita ver que el clic llegó. */
  showToast('Guardando la sesión…', 'info');
  apiFetch('secuencias-periodo', {
    method: 'POST', params: { accion: 'marcar_realizada' },
    body: { sesionId: sesionId, realizada: realizada, observacion: obs ? obs.value : '' },
    boton: boton || null, timeoutMs: 20000
  }).then(function(res) {
    delete plpEnCurso_[clave];
    plpActualizarSesionEnDetalle_(res);
    var mensaje = realizada ? 'Sesión marcada como realizada.' : 'Sesión desmarcada.';
    if (typeof res.realizadas !== 'undefined') {
      mensaje += ' Progreso: ' + res.realizadas + ' de ' + res.total + ' realizadas.';
    }
    plpEstado_(mensaje);
    showToast(mensaje, 'exito');
    plpCargarLista();
  }).catch(function(err) {
    delete plpEnCurso_[clave];
    plpEstado_('No se pudo guardar: ' + err.message);
    showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
  });
}

function plpGuardarObservacion(sesionId, realizada, boton) {
  plpMarcarRealizada(sesionId, realizada, boton);
}

function plpVerPlan(sesionId) {
  /* Guarda anti-doble: onclick + delegación no deben abrir y cerrar. */
  var ahora = Date.now();
  if (plpEnCurso_['ver-plan-' + sesionId] && ahora - plpEnCurso_['ver-plan-' + sesionId] < 400) return;
  plpEnCurso_['ver-plan-' + sesionId] = ahora;
  var el = document.getElementById('plp-plan-' + sesionId);
  if (el) el.style.display = el.style.display === 'none' ? '' : 'none';
}

function plpGenerarPlan(sesionId, boton) {
  var clave = 'plan-' + sesionId;
  if (plpEnCurso_[clave]) return;
  plpEnCurso_[clave] = true;
  plpEstado_('Generando el plan de la sesión…');
  apiFetch('secuencias-periodo', {
    method: 'POST', params: { accion: 'generar_plan_sesion' },
    body: { sesionId: sesionId }, boton: boton || null, timeoutMs: 55000
  }).then(function(res) {
    delete plpEnCurso_[clave];
    var el = document.getElementById('plp-plan-' + sesionId);
    var texto = document.getElementById('plp-plan-texto-' + sesionId);
    if (texto) texto.value = res.plan || '';
    if (el) el.style.display = '';
    plpEstado_('Plan generado. Revísalo y guárdalo.');
    showToast('Plan generado. Revísalo y guárdalo.', 'exito');
  }).catch(function(err) {
    delete plpEnCurso_[clave];
    plpEstado_('No se pudo generar el plan: ' + err.message);
    showToast('No se pudo generar el plan: ' + escaparHtml(err.message), 'error');
  });
}

function plpGuardarPlan(sesionId, boton) {
  var clave = 'plan-' + sesionId;
  if (plpEnCurso_[clave]) return;
  plpEnCurso_[clave] = true;
  var texto = document.getElementById('plp-plan-texto-' + sesionId);
  plpEstado_('Guardando el plan…');
  apiFetch('secuencias-periodo', {
    method: 'POST', params: { accion: 'guardar_plan_sesion' },
    body: { sesionId: sesionId, plan: texto ? texto.value : '' }, boton: boton || null, timeoutMs: 20000
  }).then(function() {
    delete plpEnCurso_[clave];
    plpEstado_('Plan guardado.');
    showToast('Plan guardado.', 'exito');
  }).catch(function(err) {
    delete plpEnCurso_[clave];
    plpEstado_('No se pudo guardar el plan: ' + err.message);
    showToast('No se pudo guardar el plan: ' + escaparHtml(err.message), 'error');
  });
}

/* Fase 47b: respaldo por delegación de los botones generados de
   Secuencias de periodo. El onclick en línea se conserva tal cual;
   si ambos caminos disparan, la guarda anti-doble (plpEnCurso_ y el
   token de detalle) evita el doble envío. */
document.addEventListener('click', function(e) {
  var boton = e.target && e.target.closest ? e.target.closest('[data-plp-accion]') : null;
  if (!boton || boton.disabled) return;
  var accion = boton.getAttribute('data-plp-accion');
  var id = parseInt(boton.getAttribute('data-plp-id'), 10);
  if (!id) return;
  var realizada = boton.getAttribute('data-plp-realizada') === 'true';
  if (accion === 'ver-detalle') plpVerDetalle(id, boton);
  else if (accion === 'marcar') plpMarcarRealizada(id, realizada, boton);
  else if (accion === 'observacion') plpGuardarObservacion(id, realizada, boton);
  else if (accion === 'ver-plan') plpVerPlan(id);
  else if (accion === 'generar-plan') plpGenerarPlan(id, boton);
  else if (accion === 'guardar-plan') plpGuardarPlan(id, boton);
});

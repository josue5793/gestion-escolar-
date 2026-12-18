/* ==========================================================================
   app-examenes.js — Vista Exámenes, Gestión Escolar V 3.0 (Fase 4)
   Crea exámenes de Google Forms desde la «Plantilla Base de Examen»,
   lista los creados desde esta app, muestra sus resultados y genera
   los exámenes calificados (Docs o PDF) en la carpeta «Exámenes» de
   Drive. Contra api/examenes.php.

   Equivale a AppExamenes.js.html + AppResultados.js.html (V 1.7 /
   V 1.8) de Apps Script. La vista tiene 5 pestañas:
   - Crear examen: nombre, nivel, grado y «enviar copia por correo»;
     muestra el estado de la plantilla (preguntas, puntos y
     advertencias) antes de crear.
   - Mis exámenes: lista de los creados desde esta app (nombre, grado,
     fecha, enlaces para editar y para responder).
   - Resultados: se elige un examen y se ven sus respuestas con nombre,
     puntaje, calificación /10 y el detalle por pregunta.
   - Calificados: se elige un examen y el formato (un Doc por alumno,
     un PDF por alumno o un solo PDF con todos) y se generan en Drive.
   - Exportar: el examen imprimible en dos Docs (alumno y clave).

   Si Google no está configurado (falta el refresh token o faltan los
   scopes de Forms/Docs/Drive), la vista muestra un aviso claro con
   los pasos, en vez de fallar en silencio.
   ========================================================================== */

var exaExamenes_ = [];          /* Exámenes creados (tabla `examenes`). */
var exaPlantillaCargada_ = false;

/* ---------------- Entrada a la vista ---------------- */
function cargarExamenes() {
  exaCargarPlantilla_();
  exaCargarLista_();
}

/* ---------------- Pestañas ---------------- */
function exaMostrarTab(tab) {
  var tabs = ['crear', 'lista', 'resultados', 'calificados', 'exportar'];
  tabs.forEach(function(t) {
    var btn = document.getElementById('exa-tab-' + t);
    if (btn) btn.classList.toggle('asis-tab-activo', t === tab);
    var panel = document.getElementById('exa-panel-' + t);
    if (panel) panel.style.display = (t === tab) ? '' : 'none';
  });
  if (tab === 'lista') exaCargarLista_();
  if (tab === 'resultados' || tab === 'calificados' || tab === 'exportar') exaLlenarSelectoresExamen_();
}

/* ---------------- Plantilla ---------------- */
function exaCargarPlantilla_() {
  var cont = document.getElementById('exa-plantilla-estado');
  if (cont) cont.innerHTML = '<p class="desc">Revisando la plantilla…</p>';
  apiFetch('examenes', { params: { accion: 'plantilla' } })
    .then(function(res) {
      var p = res.plantilla || {};
      if (!cont) return;
      var html = '<div class="card"><h3>Plantilla «Plantilla Base de Examen»</h3>'
        + '<p class="desc"><a href="' + escaparHtml(p.url || '') + '" target="_blank" rel="noopener">Abrir la plantilla en Drive</a>'
        + ' · ' + (p.preguntas || 0) + ' preguntas · ' + (p.puntos || 0) + ' puntos en total.</p>';
      if (p.advertencias && p.advertencias.length) {
        html += '<h3 class="rep-seccion">Advertencias de la plantilla</h3><ul>';
        p.advertencias.forEach(function(a) {
          html += '<li class="desc">' + escaparHtml(a) + '</li>';
        });
        html += '</ul><p class="desc">Las preguntas con advertencia no se incluyen en el examen. Corrige la plantilla y recarga esta vista.</p>';
      } else {
        html += '<p class="desc">La plantilla está lista: todas las preguntas tienen enunciado, opciones y una sola respuesta correcta.</p>';
      }
      html += '</div>';
      cont.innerHTML = html;
    })
    .catch(function(err) {
      if (cont) {
        cont.innerHTML = '<div class="card"><h3>Google no está conectado para Exámenes</h3>'
          + '<p class="desc">' + escaparHtml(err.message) + '</p>'
          + '<p class="desc">Pasos (una sola vez, están completos en el README de la Fase 4): '
          + '1) En Google Cloud Console habilita las APIs de Forms, Docs y Drive en el proyecto «Gestion Escolar». '
          + '2) Autoriza los scopes de Classroom (los 4 que ya tienes) MÁS forms.body, forms.responses.readonly, documents y drive, y copia el refresh token. '
          + '3) Pon el refresh token nuevo en config.php (solo esa línea). '
          + 'Después recarga esta vista.</p></div>';
      }
    });
  /* Filtros de nivel y grado para el formulario de creación. */
  apiFetch('alumnos', {})
    .then(function(res) {
      if (res.filtros) {
        llenarSelect_('exa-nivel', res.filtros.niveles, 'Elige el nivel');
        llenarSelect_('exa-grado', res.filtros.grados, 'Elige el grado');
      }
    })
    .catch(function() { /* Si falla, los selectores quedan vacíos. */ });
}

function exaAlCambiarNivel() {
  var selNivel = document.getElementById('exa-nivel');
  var selGrado = document.getElementById('exa-grado');
  var nivel = selNivel ? selNivel.value : '';
  if (selGrado) selGrado.value = '';
  var params = {};
  if (nivel) params.nivel = nivel;
  apiFetch('alumnos', { params: params })
    .then(function(res) {
      if (!selGrado || !selNivel || selNivel.value !== nivel) return;
      if (res.filtros) llenarSelect_('exa-grado', res.filtros.grados, 'Elige el grado');
    })
    .catch(function() { /* Si falla, el grado queda como estaba. */ });
}

/* ---------------- Crear examen ---------------- */
function exaCrear(boton) {
  var selNombre = document.getElementById('exa-nombre');
  var selNivel = document.getElementById('exa-nivel');
  var selGrado = document.getElementById('exa-grado');
  var chkCopia = document.getElementById('exa-copia');
  var estado = document.getElementById('exa-estado');
  var cont = document.getElementById('exa-resultado');
  var nombre = selNombre ? selNombre.value.trim() : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([nombre, nivel, grado], estado,
      'Escribe el nombre del examen y elige el nivel y el grado.')) {
    if (cont) cont.innerHTML = '';
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Creando el examen en Google Forms…</p>';
  apiFetch('examenes', {
    method: 'POST',
    params: { accion: 'crear' },
    body: { nombre: nombre, grado: nivel + ' ' + grado, enviarCopia: !!(chkCopia && chkCopia.checked) },
    boton: boton
  })
    .then(function(res) {
      var e = res.examen || {};
      var html = '<div class="card"><h3>Examen creado</h3>'
        + '<p class="desc"><strong>' + escaparHtml(e.nombre || '') + '</strong>'
        + ' · Grado: ' + escaparHtml(e.grado || '')
        + ' · ' + (e.preguntas || 0) + ' preguntas · ' + (e.puntos || 0) + ' puntos.</p>'
        + '<p class="desc"><a href="' + escaparHtml(e.url || '') + '" target="_blank" rel="noopener">Editar el formulario</a>'
        + ' · <a href="' + escaparHtml(e.urlResponder || '') + '" target="_blank" rel="noopener">Responder el examen</a></p>';
      if (e.advertencias && e.advertencias.length) {
        html += '<h3 class="rep-seccion">Advertencias</h3><ul>';
        e.advertencias.forEach(function(a) {
          html += '<li class="desc">' + escaparHtml(a) + '</li>';
        });
        html += '</ul>';
      }
      html += '</div>';
      if (cont) cont.innerHTML = html;
      showToast('Examen creado: ' + (e.preguntas || 0) + ' preguntas.', 'exito');
      exaExamenes_ = [];
      exaCargarLista_();
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo crear el examen: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* ---------------- Mis exámenes ---------------- */
function exaCargarLista_() {
  var cont = document.getElementById('exa-lista');
  if (cont) cont.innerHTML = '<p class="desc">Cargando exámenes…</p>';
  apiFetch('examenes', { params: { accion: 'listar' } })
    .then(function(res) {
      exaExamenes_ = res.examenes || [];
      exaPintarLista_();
      exaLlenarSelectoresExamen_();
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar la lista: '
        + escaparHtml(err.message) + '</p>';
    });
}

function exaPintarLista_() {
  var cont = document.getElementById('exa-lista');
  if (!cont) return;
  if (!exaExamenes_.length) {
    cont.innerHTML = '<p class="desc">Aún no hay exámenes creados desde esta app. Crea el primero en la pestaña «Crear examen».</p>';
    return;
  }
  var html = '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
    + '<th>Examen</th><th>Grado</th><th>Creado</th><th>Enlaces</th><th></th></tr></thead><tbody>';
  exaExamenes_.forEach(function(e) {
    html += '<tr><td>' + escaparHtml(e.nombre) + '</td>'
      + '<td>' + escaparHtml(e.grado) + '</td>'
      + '<td>' + escaparHtml(e.fecha || '') + '</td>'
      + '<td><a href="' + escaparHtml(e.url) + '" target="_blank" rel="noopener">Editar</a>'
      + ' · <a href="' + escaparHtml(e.urlResponder) + '" target="_blank" rel="noopener">Responder</a></td>'
      + '<td><button type="button" class="btn-accent btn-auto" onclick="exaIrAResultados(\'' + escaparHtml(e.formId) + '\')">Resultados</button></td></tr>';
  });
  html += '</tbody></table></div>'
    + '<p class="desc">Solo se listan los exámenes creados desde esta app. Los creados en Apps Script no aparecen aquí, pero puedes ver sus resultados pegando su URL en la pestaña «Resultados».</p>';
  cont.innerHTML = html;
}

function exaLlenarSelectoresExamen_() {
  var items = exaExamenes_.map(function(e) {
    return { value: e.formId, text: e.nombre + ' — ' + e.grado };
  });
  llenarSelect_('exa-r-examen', items, 'Elige el examen');
  llenarSelect_('exa-c-examen', items, 'Elige el examen');
  llenarSelect_('exa-e-examen', items, 'Elige el examen');
}

function exaIrAResultados(formId) {
  exaMostrarTab('resultados');
  var sel = document.getElementById('exa-r-examen');
  if (sel) {
    for (var i = 0; i < sel.options.length; i++) {
      if (sel.options[i].value === formId) { sel.value = formId; break; }
    }
  }
  exaCargarResultados();
}

/* ---------------- Resultados ---------------- */
function exaCargarResultados() {
  var sel = document.getElementById('exa-r-examen');
  var inpUrl = document.getElementById('exa-r-url');
  var cont = document.getElementById('exa-r-resultado');
  var formId = sel ? sel.value : '';
  var url = inpUrl ? inpUrl.value.trim() : '';
  if (!formId && !url) {
    if (cont) cont.innerHTML = '<p class="desc">Elige un examen de la lista o pega su URL.</p>';
    return;
  }
  var params = { accion: 'resultados' };
  if (formId) params.formId = formId; else params.url = url;
  if (cont) cont.innerHTML = '<p class="desc">Leyendo las respuestas…</p>';
  apiFetch('examenes', { params: params })
    .then(function(res) {
      exaPintarResultados_(res);
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudieron leer los resultados: '
        + escaparHtml(err.message) + '</p>';
    });
}

function exaPintarResultados_(res) {
  var cont = document.getElementById('exa-r-resultado');
  if (!cont) return;
  var ex = res.examen || {};
  var lista = res.resultados || [];
  var html = '<div class="card"><h3>' + escaparHtml(ex.nombre || 'Examen') + '</h3>'
    + '<p class="desc">Grado: ' + escaparHtml(ex.grado || 'No registrado')
    + ' · ' + (ex.preguntas || 0) + ' preguntas · ' + (res.total || 0) + ' puntos · '
    + lista.length + ' respuesta(s).</p></div>';
  if (!lista.length) {
    html += '<p class="desc">Este examen aún no tiene respuestas.</p>';
    cont.innerHTML = html;
    return;
  }
  html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
    + '<th>Alumno</th><th>Correo</th><th>Puntaje</th><th>Calificación</th><th>Fecha</th><th></th></tr></thead><tbody>';
  lista.forEach(function(r, idx) {
    html += '<tr><td>' + escaparHtml(r.nombre) + '</td>'
      + '<td>' + escaparHtml(r.correo || '') + '</td>'
      + '<td>' + r.puntaje + ' de ' + r.total + '</td>'
      + '<td><strong>' + r.calificacion.toFixed(1) + ' / 10</strong></td>'
      + '<td>' + escaparHtml(r.fecha || '') + '</td>'
      + '<td><button type="button" class="btn-accent btn-auto" onclick="exaMostrarDetalle(' + idx + ')">Detalle</button></td></tr>'
    /* Fila de detalle (oculta hasta pulsar «Detalle»). */
    html += '<tr id="exa-detalle-' + idx + '" style="display:none;"><td colspan="6">'
      + exaHtmlDetalle_(r) + '</td></tr>';
  });
  html += '</tbody></table></div>';
  cont.innerHTML = html;
}

function exaMostrarDetalle(idx) {
  var fila = document.getElementById('exa-detalle-' + idx);
  if (!fila) return;
  fila.style.display = (fila.style.display === 'none') ? '' : 'none';
}

function exaHtmlDetalle_(r) {
  var html = '<div class="card"><h3>' + escaparHtml(r.nombre) + ' — ' + r.puntaje + ' de ' + r.total
    + ' puntos (' + r.calificacion.toFixed(1) + ' / 10)</h3>';
  (r.preguntas || []).forEach(function(p, i) {
    html += '<p><strong>' + (i + 1) + '. ' + escaparHtml(p.titulo) + '</strong> (' + p.puntos + ' pts)</p>';
    if (p.opciones && p.opciones.length) {
      p.opciones.forEach(function(op) {
        var esRespuesta = p.respuesta === op.valor
          || (p.respuesta && p.respuesta.split(', ').indexOf(op.valor) !== -1);
        var clase = '';
        if (esRespuesta && p.correcta) clase = 'exa-op-correcta';
        else if (esRespuesta && !p.correcta) clase = 'exa-op-incorrecta';
        else if (op.correcta && !p.correcta) clase = 'exa-op-correcta';
        html += '<p class="' + clase + '">• ' + escaparHtml(op.valor) + '</p>';
      });
    } else {
      var claseResp = p.correcta === true ? 'exa-op-correcta' : (p.correcta === false ? 'exa-op-incorrecta' : '');
      html += '<p class="' + claseResp + '">Respuesta del alumno: ' + escaparHtml(p.respuesta) + '</p>';
    }
    if (p.correcta === false && p.correctaTexto) {
      html += '<p class="exa-op-correcta">Respuesta correcta: ' + escaparHtml(p.correctaTexto) + '</p>';
    }
    html += '<p>Puntos: ' + p.obtenidos + ' de ' + p.puntos + '</p>';
  });
  html += '<p><strong>Puntaje total: ' + r.puntaje + ' de ' + r.total + '</strong></p></div>';
  return html;
}

/* ---------------- Calificados ---------------- */
function exaGenerarCalificados(boton) {
  var sel = document.getElementById('exa-c-examen');
  var inpUrl = document.getElementById('exa-c-url');
  var selFormato = document.getElementById('exa-c-formato');
  var cont = document.getElementById('exa-c-resultado');
  var formId = sel ? sel.value : '';
  var url = inpUrl ? inpUrl.value.trim() : '';
  var formato = selFormato ? selFormato.value : 'docs';
  if (!formId && !url) {
    if (cont) cont.innerHTML = '<p class="desc">Elige un examen de la lista o pega su URL.</p>';
    return;
  }
  var body = { formato: formato };
  if (formId) body.formId = formId; else body.url = url;
  if (cont) cont.innerHTML = '<p class="desc">Generando los exámenes calificados en Drive…</p>';
  apiFetch('examenes', {
    method: 'POST',
    params: { accion: 'calificados' },
    body: body,
    boton: boton
  })
    .then(function(res) {
      var archivos = res.archivos || [];
      if (!archivos.length) {
        if (cont) cont.innerHTML = '<p class="desc">' + escaparHtml(res.mensaje || 'El examen aún no tiene respuestas.') + '</p>';
        return;
      }
      var html = '<div class="card"><h3>Exámenes calificados generados (' + archivos.length + ')</h3>'
        + '<p class="desc">Guardados en la carpeta «Exámenes» de Drive.</p><ul>';
      archivos.forEach(function(a) {
        html += '<li><a href="' + escaparHtml(a.url) + '" target="_blank" rel="noopener">' + escaparHtml(a.nombre) + '</a></li>';
      });
      html += '</ul></div>';
      if (cont) cont.innerHTML = html;
      showToast('Se generaron ' + archivos.length + ' archivo(s).', 'exito');
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudieron generar los calificados: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* ---------------- Exportar ---------------- */
function exaExportar(boton) {
  var sel = document.getElementById('exa-e-examen');
  var inpUrl = document.getElementById('exa-e-url');
  var cont = document.getElementById('exa-e-resultado');
  var formId = sel ? sel.value : '';
  var url = inpUrl ? inpUrl.value.trim() : '';
  if (!formId && !url) {
    if (cont) cont.innerHTML = '<p class="desc">Elige un examen de la lista o pega su URL.</p>';
    return;
  }
  var body = {};
  if (formId) body.formId = formId; else body.url = url;
  if (cont) cont.innerHTML = '<p class="desc">Generando el examen imprimible…</p>';
  apiFetch('examenes', {
    method: 'POST',
    params: { accion: 'exportar' },
    body: body,
    boton: boton
  })
    .then(function(res) {
      var archivos = res.archivos || [];
      var html = '<div class="card"><h3>Examen imprimible</h3><ul>';
      archivos.forEach(function(a) {
        html += '<li><a href="' + escaparHtml(a.url) + '" target="_blank" rel="noopener">' + escaparHtml(a.nombre) + '</a></li>';
      });
      html += '</ul><p class="desc">El documento con la clave marca la respuesta correcta con [X].</p></div>';
      if (cont) cont.innerHTML = html;
      showToast('Examen imprimible generado.', 'exito');
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo exportar el examen: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* ==========================================================================
   app-tareas.js — Zona de tareas, Gestión Escolar V 3.2 (Fase 39)

   El maestro crea tareas para un grupo, ve quién entregó y quién falta,
   califica de 0 a 10 (la nota cae en Calificaciones con su tema) y
   comenta en privado; el alumno ve sus tareas, entrega archivos
   (desde «Mi nube» o subiendo uno nuevo) y/o texto según el tipo de
   la tarea, y ve su nota y sus comentarios privados. Gemini vigila el
   texto de las entregas y de los comentarios del alumno con el mismo
   estándar estricto de la Fase 36 (tolerancia cero); los archivos no
   se moderan. La campana avisa al maestro al entregar y al alumno al
   calificar, devolver o comentar (decisiones 6-8 de Josué).

   La vista del maestro es la 16.ª vista (`tareas`, cargador
   cargarTareas() desde mostrarVista); la sección del alumno es la
   8.ª (`tareas`, cargador tarAluAbrir_() desde aluIrSeccion_()).

   Fase 39b: corrección de la verificación en vivo de la 39. Como en
   Mensajes, `accion` viaja en `params` (la URL), porque api/tareas.php
   la lee de $_GET; `panel` sigue en el cuerpo JSON. Sin esto, todo
   POST del maestro caía en «Acción no válida».

   Fase 39c: corrección de la moderación de tareas. La pestaña «Por
   calificar» gana «Clasificar pendientes» (accion=reclasificar en
   params, convención de la 39b) y marca las entregas «Sin
   clasificar»; las cargas de lista/cola ignoran respuestas viejas
   para que abrir un aviso de la campana no deje la lista vacía.

   Fase 42: calificación masiva y borrado de tareas. En el detalle de
   una tarea, «Calificar todas» aplica una misma nota a todas las
   entregas vigentes con confirmación de conteo. En la lista, casillas
   de selección con «Eliminar seleccionadas (N)» y «Eliminar todas»
   (confirmación reforzada con el total exacto del sistema); eliminar
   una, varias o todas borra de verdad de la base de datos, siempre
   tras la advertencia de que no se puede deshacer.

   Fase 42b: las confirmaciones de tareas dejan el diálogo nativo
   del navegador (que el Chrome de Josué descartaba como cancelado
   en automatización, en Windows A y B) y pasan al brindis de
   confirmación dentro de la página: showToast con acciones
   «Sí, …» / «Cancelar», el patrón de las Fases 22 y 35b que ya usa
   el resto de la app. Mismos textos exactos de advertencia (los
   saltos de párrafo van como <br><br> porque el brindis es HTML y
   los títulos se escapan) y misma lógica: la doble confirmación de
   «Eliminar todas» son dos brindis seguidos y cancelar cualquiera
   de los dos no borra nada. El servidor sigue exigiendo
   confirmar: true.
   ========================================================================== */

/* ---------------- Utilidades ---------------- */
var TAR_MESES_ = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

function tarFecha_(s) {
  if (!s) return '';
  var p = String(s).split(' ');
  var f = p[0].split('-');
  if (f.length < 3) return String(s);
  var dia = parseInt(f[2], 10);
  var mes = TAR_MESES_[parseInt(f[1], 10) - 1] || '';
  var txt = dia + ' ' + mes + ' ' + f[0];
  if (p[1]) txt += ', ' + p[1].slice(0, 5);
  return txt;
}

function tarFechaInput_(s) {
  if (!s) return '';
  return String(s).replace(' ', 'T').slice(0, 16);
}

function tarTipoNombre_(tipo) {
  if (tipo === 'archivo') return 'Solo archivos';
  if (tipo === 'texto') return 'Solo texto';
  return 'Archivos o texto';
}

function tarEstadoNombre_(estado) {
  if (estado === 'entregada') return 'Entregada';
  if (estado === 'calificada') return 'Calificada';
  if (estado === 'devuelta') return 'Devuelta';
  if (estado === 'cerrada') return 'Cerrada';
  return 'Pendiente';
}

function tarEstadoClase_(estado) {
  if (estado === 'calificada') return 'tar-estado-ok';
  if (estado === 'devuelta') return 'tar-estado-aviso';
  if (estado === 'cerrada') return 'tar-estado-cerrada';
  if (estado === 'entregada') return 'tar-estado-info';
  return 'tar-estado-pendiente';
}

/* ---------------- Vista del maestro ---------------- */
var tarMaeDatos_ = {
  tareas: [],
  filtroNivel: '',
  filtroGrado: '',
  filtroEstado: 'abierta',
  filtrosCargados: false,
  tareaAbierta: null,
  entregaAbierta: null,
  seleccionadas: [],
  detalleVigentes: 0,
  detalleYaCalificadas: 0,
  porCalificar: [],
  cargaListaSeq: 0,
  cargaPorCalificarSeq: 0,
};

/* Cargador de la vista «Tareas» (desde mostrarVista, js/app-core.js). */
function cargarTareas() {
  /* Issue #2 Fase 3: desde «Pendientes de hoy» se entra directo a
     «Por calificar» (sessionStorage f2_tar_tab, una sola vez). */
  var tabPedida = null;
  try {
    tabPedida = sessionStorage.getItem('f2_tar_tab');
    if (tabPedida) sessionStorage.removeItem('f2_tar_tab');
  } catch (e) { tabPedida = null; }
  tarMaeMostrarTab_(tabPedida === 'por-calificar' ? 'por-calificar' : 'tareas');
  if (!tarMaeDatos_.filtrosCargados) {
    tarMaeCargarFiltros_();
  }
  tarMaeCargarLista_();
  tarMaeCargarPorCalificar_();
}

function tarMaeMostrarTab_(tab) {
  var tabs = document.querySelectorAll('#tar-mae-tabs .asis-tab');
  tabs.forEach(function(b) {
    b.classList.toggle('asis-tab-activo', b.getAttribute('data-tab') === tab); b.setAttribute('aria-selected', b.getAttribute('data-tab') === tab ? 'true' : 'false');
  });
  var p1 = document.getElementById('tar-mae-panel-tareas');
  var p2 = document.getElementById('tar-mae-panel-por-calificar');
  var p3 = document.getElementById('tar-mae-panel-crear');
  if (p1) p1.style.display = tab === 'tareas' ? '' : 'none';
  if (p2) p2.style.display = tab === 'por-calificar' ? '' : 'none';
  if (p3) p3.style.display = tab === 'crear' ? '' : 'none';
  var det = document.getElementById('tar-mae-detalle');
  if (det) det.style.display = 'none';
  if (tab === 'por-calificar') tarMaeCargarPorCalificar_();
}

/* Filtros (niveles, grados, periodos) de Calificaciones: la zona de
   tareas usa la misma estructura de grupos y periodos. */
function tarMaeCargarFiltros_() {
  apiFetch('calificaciones', { params: { accion: 'filtros' } })
    .then(function(res) {
      var f = res.filtros || {};
      var selN = document.getElementById('tar-mae-f-nivel');
      var selG = document.getElementById('tar-mae-f-grado');
      var selP = document.getElementById('tar-mae-f-periodo');
      var selCN = document.getElementById('tar-c-nivel');
      var selCG = document.getElementById('tar-c-grado');
      var selCP = document.getElementById('tar-c-periodo');
      if (selN) {
        selN.innerHTML = '<option value="">Nivel…</option>' +
          (f.niveles || []).map(function(n) {
            return '<option value="' + escaparHtml(n) + '">' + escaparHtml(n) + '</option>';
          }).join('');
      }
      if (selCN) {
        selCN.innerHTML = '<option value="">Nivel…</option>' +
          (f.niveles || []).map(function(n) {
            return '<option value="' + escaparHtml(n) + '">' + escaparHtml(n) + '</option>';
          }).join('');
      }
      if (selP) {
        selP.innerHTML = '<option value="">Todos los periodos</option>' +
          (f.periodos || []).map(function(p) {
            return '<option value="' + escaparHtml(p) + '">' + escaparHtml(p) + '</option>';
          }).join('');
      }
      if (selCP) {
        selCP.innerHTML = '<option value="">Periodo activo</option>' +
          (f.periodos || []).map(function(p) {
            return '<option value="' + escaparHtml(p) + '">' + escaparHtml(p) + '</option>';
          }).join('');
      }
      /* Fase 39c: recargar las opciones no debe borrar la selección
         vigente (abrir un aviso de la campana recarga la vista). */
      if (selN && tarMaeDatos_.filtroNivel) selN.value = tarMaeDatos_.filtroNivel;
      if (selG && tarMaeDatos_.filtroGrado) {
        var gradoPrevio = tarMaeDatos_.filtroGrado;
        tarMaeCargarGrados_(tarMaeDatos_.filtroNivel, selG);
        setTimeout(function() { selG.value = gradoPrevio; }, 0);
      }
      tarMaeDatos_.filtrosCargados = true;
      if (selN) selN.onchange = function() {
        tarMaeDatos_.filtroNivel = selN.value;
        tarMaeDatos_.filtroGrado = '';
        if (selG) selG.value = '';
        tarMaeCargarGrados_(selN.value, selG);
        tarMaeCargarGrados_(selN.value, selCG);
        tarMaeCargarRasgos_(selN.value);
        tarMaeCargarLista_();
      };
      if (selCN) selCN.onchange = function() { tarMaeCargarGrados_(selCN.value, selCG); tarMaeCargarRasgos_(selCN.value); };
    })
    .catch(function() {});
}

function tarMaeCargarGrados_(nivel, sel) {
  if (!sel) return;
  sel.innerHTML = '<option value="">Grado…</option>';
  if (!nivel) return;
  apiFetch('calificaciones', { params: { accion: 'filtros', nivel: nivel } })
    .then(function(res) {
      var f = res.filtros || {};
      sel.innerHTML = '<option value="">Grado…</option>' +
        (f.grados || []).map(function(g) {
          return '<option value="' + escaparHtml(g) + '">' + escaparHtml(g) + '</option>';
        }).join('');
    })
    .catch(function() {});
}

function tarMaeCargarRasgos_(nivel) {
  var sel = document.getElementById('tar-c-rasgo');
  if (!sel) return;
  sel.innerHTML = '<option value="">Rasgo…</option>';
  if (!nivel) return;
  apiFetch('calificaciones', { params: { accion: 'filtros', nivel: nivel } })
    .then(function(res) {
      var f = res.filtros || {};
      sel.innerHTML = '<option value="">Rasgo…</option>' +
        (f.rasgos || []).map(function(r) {
          var nombre = r.nombre || r;
          return '<option value="' + escaparHtml(nombre) + '">' + escaparHtml(nombre) + '</option>';
        }).join('');
    })
    .catch(function() {});
}

function tarMaeCargarLista_() {
  var seq = ++tarMaeDatos_.cargaListaSeq;
  /* Fase 42: la selección de borrado es de la lista visible; al
     recargar o cambiar de filtro se limpia. */
  tarMaeDatos_.seleccionadas = [];
  var lista = document.getElementById('tar-mae-lista');
  var nivel = tarMaeDatos_.filtroNivel;
  var grado = tarMaeDatos_.filtroGrado;
  if (!nivel || !grado) {
    if (lista) lista.innerHTML = '<p class="tar-vacio">Elige el nivel y el grado para ver sus tareas.</p>';
    return;
  }
  if (lista) lista.innerHTML = '<p class="tar-vacio">Cargando tareas…</p>';
  var periodoEl = document.getElementById('tar-mae-f-periodo');
  var periodo = periodoEl ? periodoEl.value : '';
  apiFetch('tareas', {
    params: {
      accion: 'listar', panel: 'maestro',
      nivel: nivel, grado: grado, periodo: periodo,
      estado: tarMaeDatos_.filtroEstado,
    },
  }).then(function(res) {
    if (seq !== tarMaeDatos_.cargaListaSeq) return;
    tarMaeDatos_.tareas = res.tareas || [];
    tarMaeRenderLista_();
  }).catch(function(err) {
    if (seq !== tarMaeDatos_.cargaListaSeq) return;
    if (lista) lista.innerHTML = '<p class="tar-vacio">No se pudieron cargar las tareas: ' + escaparHtml(err.message) + '</p>';
  });
}

function tarMaeRenderLista_() {
  var lista = document.getElementById('tar-mae-lista');
  if (!lista) return;
  var tareas = tarMaeDatos_.tareas;
  if (!tareas.length) {
    lista.innerHTML = '<p class="tar-vacio">No hay tareas en este filtro. Crea la primera en la pestaña «Crear tarea».</p>';
    return;
  }
  /* Fase 42: selección con casillas + borrado en grupo o total. La
     casilla no abre la tarea (stopPropagation en la etiqueta). */
  var html = '<div class="tar-acciones tar-lista-acciones">' +
    '<button type="button" class="btn btn-peligro" id="tar-eliminar-seleccionadas" ' +
      'onclick="tarMaeEliminarSeleccionadas_(this)" disabled>Eliminar seleccionadas (0)</button> ' +
    '<button type="button" class="btn btn-peligro" ' +
      'onclick="tarMaeEliminarTodas_(this)">Eliminar todas</button> ' +
    '<span class="tar-ayuda">Marca las casillas para borrar varias; «Eliminar todas» borra ' +
      'todas las tareas del sistema. El borrado es definitivo.</span>' +
    '</div>' +
    '<div class="tar-lista">';
  tareas.forEach(function(t) {
    var estado = t.archivada ? 'Archivada' : (t.cerrada ? 'Cerrada' : 'Abierta');
    var clase = t.archivada ? 'tar-estado-cerrada' : (t.cerrada ? 'tar-estado-cerrada' : 'tar-estado-ok');
    html += '<div class="tar-tarjeta" onclick="tarMaeAbrirTarea_(' + t.id + ')">' +
      '<label class="tar-seleccionar" onclick="event.stopPropagation()">' +
        '<input type="checkbox" onchange="tarMaeSeleccionar_(' + t.id + ', this)"> Seleccionar' +
      '</label>' +
      '<div class="tar-tarjeta-titulo">' + escaparHtml(t.titulo) + '</div>' +
      '<div class="tar-tarjeta-meta">' +
        '<span class="tar-estado ' + clase + '">' + estado + '</span> ' +
        '<span>Entrega: ' + tarFecha_(t.fecha_entrega) + '</span> · ' +
        '<span>' + escaparHtml(tarTipoNombre_(t.tipo)) + '</span> · ' +
        '<span>' + t.puntos + ' pts</span>' +
      '</div>' +
      '<div class="tar-tarjeta-meta">Entregadas: ' + t.entregadas + ' de ' + t.total_alumnos +
        ' · Por calificar: ' + t.por_calificar + '</div>' +
    '</div>';
  });
  html += '</div>';
  lista.innerHTML = html;
}

/* Fase 42: casillas de selección de la lista. El botón dice cuántas
   van seleccionadas y se apaga sin selección. */
function tarMaeSeleccionar_(tareaId, casilla) {
  var sel = tarMaeDatos_.seleccionadas;
  var i = sel.indexOf(tareaId);
  if (casilla.checked && i === -1) sel.push(tareaId);
  if (!casilla.checked && i !== -1) sel.splice(i, 1);
  var boton = document.getElementById('tar-eliminar-seleccionadas');
  if (boton) {
    boton.textContent = 'Eliminar seleccionadas (' + sel.length + ')';
    boton.disabled = sel.length === 0;
  }
}

/* Fase 42: borrado real de las tareas seleccionadas, con la
   advertencia de irreversibilidad y el conteo exacto de tareas y
   entregas que se van. */
function tarMaeEliminarSeleccionadas_(boton) {
  var ids = tarMaeDatos_.seleccionadas.slice();
  if (!ids.length) return;
  var entregas = 0;
  var titulos = [];
  tarMaeDatos_.tareas.forEach(function(t) {
    if (ids.indexOf(t.id) !== -1) {
      entregas += t.entregadas || 0;
      titulos.push(escaparHtml(t.titulo));
    }
  });
  var lista = titulos.slice(0, 5).join('», «');
  if (titulos.length > 5) lista += '» y ' + (titulos.length - 5) + ' más';
  function ejecutar() {
    apiFetch('tareas', {
      method: 'POST',
      params: { accion: 'eliminar_varias' },
      body: { accion: 'eliminar_varias', panel: 'maestro', ids: ids, confirmar: true },
      boton: boton,
    }).then(function(res) {
      var c = res.conteos || {};
      showToast('Se eliminaron ' + c.tareas + ' tarea(s), ' + c.entregas +
        ' entrega(s) y ' + c.notas + ' nota(s) de Calificaciones.', 'exito');
      tarMaeCargarLista_();
      tarMaeCargarPorCalificar_();
    }).catch(function(err) {
      showToast('No se pudieron eliminar: ' + err.message, 'error');
    });
  }
  showToast(
    '¿Eliminar ' + ids.length + ' tarea(s) seleccionada(s) («' + lista + '»)?<br><br>' +
    'ADVERTENCIA: esto borra las tareas de la base de datos junto con sus ' +
    entregas + ' entrega(s), los comentarios y las notas que generaron en ' +
    'Calificaciones. NO se puede deshacer.<br><br>' +
    'Los archivos de «Mi nube» de los alumnos no se borran.', 'info', [
    { texto: 'Sí, eliminar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* Fase 42: borrado real de TODAS las tareas del sistema, con
   confirmación reforzada: primero el total exacto (conteo_tareas) y
   después una segunda confirmación final. */
function tarMaeEliminarTodas_(boton) {
  apiFetch('tareas', { params: { accion: 'conteo_tareas', panel: 'maestro' } })
    .then(function(res) {
      var total = res.total_tareas || 0;
      if (!total) { showToast('No hay tareas para eliminar.', 'error'); return; }
      function ejecutar() {
        apiFetch('tareas', {
          method: 'POST',
          params: { accion: 'eliminar_todas' },
          body: { accion: 'eliminar_todas', panel: 'maestro', confirmar: true },
          boton: boton,
        }).then(function(res2) {
          var c = res2.conteos || {};
          showToast('Se eliminaron ' + c.tareas + ' tarea(s), ' + c.entregas +
            ' entrega(s) y ' + c.notas + ' nota(s) de Calificaciones.', 'exito');
          tarMaeCargarLista_();
          tarMaeCargarPorCalificar_();
        }).catch(function(err) {
          showToast('No se pudieron eliminar: ' + err.message, 'error');
        });
      }
      /* Fase 42b: doble confirmación con dos brindis seguidos (el
         patrón de showToast no encadena solo): aceptar el primero
         muestra el segundo y solo aceptar el segundo borra;
         cancelar cualquiera de los dos no borra nada. */
      showToast(
        '¿Eliminar TODAS las tareas del sistema?<br><br>' +
        'Son ' + total + ' tarea(s) en total (todos los grupos y periodos), con ' +
        res.total_entregas + ' entrega(s) y ' + res.total_notas +
        ' nota(s) generadas en Calificaciones.<br><br>' +
        'ADVERTENCIA: se borran de la base de datos junto con sus entregas, ' +
        'comentarios y notas. NO se puede deshacer.<br><br>' +
        'Los archivos de «Mi nube» de los alumnos no se borran.', 'info', [
        { texto: 'Sí, eliminar todas', clase: 'btn-eliminar-usuario', alClic: function() {
          showToast(
            'Confirmación final: se van a borrar ' + total +
            ' tarea(s) para siempre. ¿Seguro que quieres continuar?', 'info', [
            { texto: 'Sí, eliminar todas', clase: 'btn-eliminar-usuario', alClic: ejecutar },
            { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
          ]);
        } },
        { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
      ]);
    })
    .catch(function(err) {
      showToast('No se pudieron contar las tareas: ' + err.message, 'error');
    });
}

/* Detalle de una tarea: quién entregó y quién falta. */
function tarMaeAbrirTarea_(tareaId) {
  var det = document.getElementById('tar-mae-detalle');
  if (!det) return;
  det.style.display = '';
  det.innerHTML = '<p class="tar-vacio">Cargando entregas…</p>';
  apiFetch('tareas', { params: { accion: 'entregas', panel: 'maestro', tarea_id: tareaId } })
    .then(function(res) {
      var t = res.tarea;
      tarMaeDatos_.tareaAbierta = t;
      tarMaeDatos_.detalleVigentes = res.entregas_vigentes || 0;
      tarMaeDatos_.detalleYaCalificadas = res.ya_calificadas || 0;
      var html = '<button type="button" class="btn btn-secundario" onclick="tarMaeVolver_()">← Volver a las tareas</button>' +
        '<h3 class="tar-detalle-titulo">' + escaparHtml(t.titulo) + '</h3>' +
        '<p class="tar-detalle-meta">' + escaparHtml(t.nivel) + ' ' + escaparHtml(t.grado) +
        ' · Entrega: ' + tarFecha_(t.fecha_entrega) +
        ' · ' + escaparHtml(tarTipoNombre_(t.tipo)) +
        ' · ' + t.puntos + ' puntos · Rasgo: ' + escaparHtml(t.rasgo) +
        (t.tema ? ' · Tema: ' + escaparHtml(t.tema) : '') +
        ' · Periodo: ' + escaparHtml(t.periodo) + '</p>' +
        '<p class="tar-instrucciones">' + escaparHtml(t.instrucciones) + '</p>' +
        '<div class="tar-acciones">' +
          '<label>Extender fecha: <input type="datetime-local" id="tar-ext-fecha" value="' + tarFechaInput_(t.fecha_entrega) + '"></label> ' +
          '<button type="button" class="btn btn-secundario" onclick="tarMaeExtender_(' + t.id + ', this)">Extender</button> ' +
          (t.archivada
            ? '<button type="button" class="btn btn-secundario" onclick="tarMaeArchivar_(' + t.id + ', false, this)">Desarchivar</button>'
            : '<button type="button" class="btn btn-secundario" onclick="tarMaeArchivar_(' + t.id + ', true, this)">Archivar</button>') +
          ' <button type="button" class="btn btn-peligro" onclick="tarMaeEliminar_(' + t.id + ', this)">Eliminar</button>' +
        '</div>' +
        '<h4>Calificar todas</h4>' +
        '<div class="tar-calificar">' +
          '<label>Nota para todas (0–' + t.puntos + '): <input type="number" id="tar-nota-todas" min="0" max="' + t.puntos + '" step="0.1"></label> ' +
          '<label>Comentario (opcional): <input type="text" id="tar-nota-todas-comentario" maxlength="5000" placeholder="Comentario privado para todos"></label> ' +
          '<button type="button" class="btn btn-primario" onclick="tarMaeCalificarTodas_(' + t.id + ', this)">Calificar todas</button>' +
        '</div>' +
        '<p class="tar-ayuda">Aplica la misma nota a las ' + tarMaeDatos_.detalleVigentes +
        ' entrega(s) vigente(s)' +
        (tarMaeDatos_.detalleYaCalificadas
          ? ' (' + tarMaeDatos_.detalleYaCalificadas + ' ya tienen nota y se actualizarán)'
          : '') +
        '. Las notas caen en Calificaciones y cada alumno recibe su aviso. ' +
        'Sin comentario, se conserva el comentario privado que ya tenía cada entrega.</p>' +
        '<h4>Entregas (' + (res.entregas || []).filter(function(r) { return r.entrega !== null; }).length +
        ' de ' + (res.entregas || []).length + ')</h4>' +
        '<div class="tar-lista">';
      (res.entregas || []).forEach(function(r) {
        var e = r.entrega;
        var estado = e ? e.estado : (t.cerrada ? 'cerrada' : 'pendiente');
        html += '<div class="tar-fila">' +
          '<span class="tar-fila-nombre">' + escaparHtml(r.alumno.nombre) + '</span> ' +
          '<span class="tar-estado ' + tarEstadoClase_(estado) + '">' + tarEstadoNombre_(estado) + '</span> ';
        if (e) {
          if (e.calificacion !== null) html += '<span>Nota: ' + e.calificacion + '/' + t.puntos + '</span> ';
          if (e.moderado) html += '<span class="tar-estado tar-estado-aviso">Moderada por Gemini</span> ';
          if (e.clasificacion === 'alerta') html += '<span class="tar-estado tar-estado-aviso">Alerta</span> ';
          html += '<button type="button" class="btn btn-secundario" onclick="tarMaeAbrirEntrega_(' + e.id + ')">Revisar</button>';
        }
        html += '</div>';
      });
      html += '</div>';
      det.innerHTML = html;
    })
    .catch(function(err) {
      det.innerHTML = '<p class="tar-vacio">No se pudieron cargar las entregas: ' + escaparHtml(err.message) + '</p>';
    });
}

function tarMaeVolver_() {
  var det = document.getElementById('tar-mae-detalle');
  if (det) { det.style.display = 'none'; det.innerHTML = ''; }
  tarMaeDatos_.tareaAbierta = null;
  tarMaeDatos_.entregaAbierta = null;
  tarMaeCargarLista_();
  tarMaeCargarPorCalificar_();
}

/* Extender la fecha de entrega (decisión 4: la tarea se cierra al
   llegar la fecha; el maestro puede extenderla). */
function tarMaeExtender_(tareaId, boton) {
  var input = document.getElementById('tar-ext-fecha');
  var fecha = input ? input.value : '';
  if (!fecha) { showToast('Elige la nueva fecha de entrega.', 'error'); return; }
  apiFetch('tareas', {
    method: 'POST',
    params: { accion: 'editar' },
    body: { accion: 'editar', panel: 'maestro', id: tareaId, fecha_entrega: fecha.replace('T', ' ') + ':00' },
    boton: boton,
  }).then(function(res) {
    showToast('Fecha de entrega actualizada.', 'exito');
    tarMaeAbrirTarea_(tareaId);
  }).catch(function(err) {
    showToast('No se pudo extender la fecha: ' + err.message, 'error');
  });
}

function tarMaeArchivar_(tareaId, archivada, boton) {
  apiFetch('tareas', {
    method: 'POST',
    params: { accion: 'archivar' },
    body: { accion: 'archivar', panel: 'maestro', id: tareaId, archivada: archivada },
    boton: boton,
  }).then(function() {
    showToast(archivada ? 'Tarea archivada.' : 'Tarea desarchivada.', 'exito');
    tarMaeVolver_();
  }).catch(function(err) {
    showToast('No se pudo guardar: ' + err.message, 'error');
  });
}

/* Fase 42: borrado real de una tarea, tenga o no entregas, con la
   advertencia de irreversibilidad (antes solo se borraba sin entregas). */
function tarMaeEliminar_(tareaId, boton) {
  var t = tarMaeDatos_.tareaAbierta;
  var titulo = t && t.id === tareaId ? t.titulo : '';
  var entregas = t && t.id === tareaId ? (t.entregadas || 0) : 0;
  function ejecutar() {
    apiFetch('tareas', {
      method: 'POST',
      params: { accion: 'eliminar' },
      body: { accion: 'eliminar', panel: 'maestro', id: tareaId, confirmar: true },
      boton: boton,
    }).then(function(res) {
      var c = res.conteos || {};
      showToast('Tarea eliminada: ' + c.entregas + ' entrega(s) y ' + c.notas +
        ' nota(s) de Calificaciones borradas.', 'exito');
      tarMaeVolver_();
    }).catch(function(err) {
      showToast('No se pudo eliminar: ' + err.message, 'error');
    });
  }
  showToast(
    '¿Eliminar la tarea «' + escaparHtml(titulo) + '»?<br><br>' +
    'ADVERTENCIA: esto la borra de la base de datos junto con sus ' +
    entregas + ' entrega(s), los comentarios y las notas que generó en ' +
    'Calificaciones. NO se puede deshacer.<br><br>' +
    'Los archivos de «Mi nube» de los alumnos no se borran.', 'info', [
    { texto: 'Sí, eliminar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* Detalle de una entrega: texto, archivos, calificación y comentarios. */
function tarMaeAbrirEntrega_(entregaId) {
  var det = document.getElementById('tar-mae-detalle');
  if (!det) return;
  det.style.display = '';
  det.innerHTML = '<p class="tar-vacio">Cargando entrega…</p>';
  apiFetch('tareas', { params: { accion: 'entrega', panel: 'maestro', id: entregaId } })
    .then(function(res) {
      var e = res.entrega;
      var t = e.tarea;
      tarMaeDatos_.entregaAbierta = e;
      var html = '<button type="button" class="btn btn-secundario" onclick="tarMaeAbrirTarea_(' + t.id + ')">← Volver a la tarea</button>' +
        '<h3 class="tar-detalle-titulo">' + escaparHtml(t.titulo) + ' — ' + escaparHtml(e.alumno ? e.alumno.nombre : '') + '</h3>' +
        '<p class="tar-detalle-meta">Entregada: ' + tarFecha_(e.entregado_en) +
        ' · Estado: <span class="tar-estado ' + tarEstadoClase_(e.estado) + '">' + tarEstadoNombre_(e.estado) + '</span>' +
        (e.clasificacion ? ' · Gemini: ' + escaparHtml(e.clasificacion) : ' · Gemini: sin clasificar') +
        '</p>';
      if (e.moderado) {
        html += '<p class="tar-aviso">Este texto fue eliminado por Gemini (tolerancia cero). El alumno recibió la advertencia. El texto completo queda guardado aquí para que lo revises.</p>' +
          '<p class="tar-texto-moderado">' + escaparHtml(e.texto || '') + '</p>' +
          '<button type="button" class="btn btn-secundario" onclick="tarMaeRestaurar_(\'entrega\', ' + e.id + ', this)">Restaurar texto</button>';
      } else if (e.texto) {
        html += '<p class="tar-texto">' + escaparHtml(e.texto) + '</p>';
      } else {
        html += '<p class="tar-vacio">Sin texto (solo archivos).</p>';
      }
      if (e.archivos && e.archivos.length) {
        html += '<h4>Archivos adjuntos</h4><ul class="tar-archivos">';
        e.archivos.forEach(function(a) {
          html += '<li><a href="api/tareas.php?accion=descargar_archivo&panel=maestro&id=' + a.enlace_id + '">' +
            escaparHtml(a.nombre) + '</a></li>';
        });
        html += '</ul>';
      }
      html += '<h4>Calificación</h4>' +
        '<div class="tar-calificar">' +
          '<label>Nota (0–' + t.puntos + '): <input type="number" id="tar-nota" min="0" max="' + t.puntos + '" step="0.1" value="' +
            (e.calificacion !== null ? e.calificacion : '') + '"></label> ' +
          '<label>Comentario (privado): <input type="text" id="tar-nota-comentario" maxlength="5000" value="' +
            escaparHtml(e.comentario || '') + '" placeholder="Comentario privado para el alumno"></label> ' +
          '<button type="button" class="btn btn-primario" onclick="tarMaeCalificar_(' + e.id + ', this)">' +
            (e.estado === 'calificada' ? 'Actualizar nota' : 'Calificar') + '</button> ';
      if (e.estado === 'calificada') {
        html += '<button type="button" class="btn btn-secundario" onclick="tarMaeDevolver_(' + e.id + ', this)">Devolver para rehacer</button>';
      }
      html += '</div>' +
        '<p class="tar-ayuda">La nota cae en Calificaciones con el tema «' + escaparHtml(t.tema || 'sin tema') +
        '» y el rasgo «' + escaparHtml(t.rasgo) + '» (periodo ' + escaparHtml(t.periodo) + ').</p>';
      html += '<h4>Comentarios privados</h4><div class="tar-comentarios">';
      (e.comentarios || []).forEach(function(c) {
        html += '<div class="tar-comentario">' +
          '<span class="tar-comentario-autor">' + (c.autor_tipo === 'maestro' ? 'Maestro' : 'Alumno') + '</span> ' +
          '<span class="tar-comentario-fecha">' + tarFecha_(c.creado_en) + '</span>' +
          (c.moderado
            ? '<p class="tar-texto-moderado">' + escaparHtml(c.texto || '') + '</p><button type="button" class="btn btn-secundario" onclick="tarMaeRestaurar_(\'comentario\', ' + c.id + ', this)">Restaurar</button>'
            : '<p>' + escaparHtml(c.texto || '') + '</p>') +
        '</div>';
      });
      html += '</div>' +
        '<div class="tar-comentar">' +
          '<textarea id="tar-comentario-texto" rows="2" maxlength="5000" placeholder="Escribe un comentario privado…"></textarea> ' +
          '<button type="button" class="btn btn-secundario" onclick="tarMaeComentar_(' + e.id + ', this)">Comentar</button>' +
        '</div>';
      det.innerHTML = html;
    })
    .catch(function(err) {
      det.innerHTML = '<p class="tar-vacio">No se pudo cargar la entrega: ' + escaparHtml(err.message) + '</p>';
    });
}

function tarMaeCalificar_(entregaId, boton) {
  var notaEl = document.getElementById('tar-nota');
  var comEl = document.getElementById('tar-nota-comentario');
  var nota = notaEl ? parseFloat(notaEl.value) : NaN;
  if (isNaN(nota)) { showToast('Escribe la nota (0 a ' + (tarMaeDatos_.entregaAbierta ? tarMaeDatos_.entregaAbierta.tarea.puntos : 10) + ').', 'error'); return; }
  apiFetch('tareas', {
    method: 'POST',
    params: { accion: 'calificar' },
    body: {
      accion: 'calificar', panel: 'maestro', entrega_id: entregaId,
      calificacion: nota, comentario: comEl ? comEl.value : '',
    },
    boton: boton,
  }).then(function(res) {
    var msg = 'Nota guardada: ' + nota + ' (en Calificaciones: ' + res.nota_normalizada + '/10).';
    if (res.origen_previo && res.origen_previo !== 'Tarea' && res.origen_previo !== 'Manual') {
      msg += ' Esta nota era de ' + res.origen_previo + ' y ahora es de la tarea.';
    }
    showToast(msg, 'exito');
    tarMaeAbrirEntrega_(entregaId);
    tarMaeCargarPorCalificar_();
  }).catch(function(err) {
    showToast('No se pudo calificar: ' + err.message, 'error');
  });
}

/* Fase 42: misma nota para todas las entregas vigentes de la tarea,
   con confirmación de conteo exacto y aviso si algunas ya tenían nota. */
function tarMaeCalificarTodas_(tareaId, boton) {
  var t = tarMaeDatos_.tareaAbierta;
  var notaEl = document.getElementById('tar-nota-todas');
  var comEl = document.getElementById('tar-nota-todas-comentario');
  var nota = notaEl ? parseFloat(notaEl.value) : NaN;
  var puntos = t ? t.puntos : 10;
  if (isNaN(nota) || nota < 0 || nota > puntos) {
    showToast('Escribe la nota para todas (0 a ' + puntos + ').', 'error');
    return;
  }
  var vigentes = tarMaeDatos_.detalleVigentes;
  if (!vigentes) {
    showToast('Esta tarea todavía no tiene entregas para calificar.', 'error');
    return;
  }
  var normalizada = Math.round(nota / puntos * 100) / 10;
  var aviso = '¿Calificar las ' + vigentes + ' entrega(s) vigente(s) de «' +
    escaparHtml(t ? t.titulo : '') + '» con nota ' + nota + '/' + puntos +
    ' (' + normalizada + '/10 en Calificaciones)?';
  if (tarMaeDatos_.detalleYaCalificadas) {
    aviso += '<br><br>' + tarMaeDatos_.detalleYaCalificadas +
      ' ya tienen nota: se actualizarán a esta misma nota.';
  }
  aviso += '<br><br>Cada alumno recibirá su aviso de «Calificada» en la campana.';
  function ejecutar() {
    apiFetch('tareas', {
      method: 'POST',
      params: { accion: 'calificar_todas' },
      body: {
        accion: 'calificar_todas', panel: 'maestro', tarea_id: tareaId,
        calificacion: nota, comentario: comEl ? comEl.value : '',
      },
      boton: boton,
    }).then(function(res) {
      showToast('Se calificaron ' + res.calificadas + ' entrega(s) con nota ' +
        res.nota + ' (' + res.nota_normalizada + '/10 en Calificaciones).', 'exito');
      tarMaeAbrirTarea_(tareaId);
      tarMaeCargarPorCalificar_();
      tarMaeCargarLista_();
    }).catch(function(err) {
      showToast('No se pudieron calificar: ' + err.message, 'error');
    });
  }
  showToast(aviso, 'info', [
    { texto: 'Sí, calificar todas', clase: 'btn-primary', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

function tarMaeDevolver_(entregaId, boton) {
  function ejecutar() {
    apiFetch('tareas', {
      method: 'POST',
      params: { accion: 'devolver' },
      body: { accion: 'devolver', panel: 'maestro', entrega_id: entregaId },
      boton: boton,
    }).then(function() {
      showToast('Entrega devuelta. El alumno puede reenviarla.', 'exito');
      tarMaeAbrirEntrega_(entregaId);
    }).catch(function(err) {
      showToast('No se pudo devolver: ' + err.message, 'error');
    });
  }
  showToast('¿Devolver esta entrega? Se borra su nota de Calificaciones y el alumno podrá reenviarla.', 'info', [
    { texto: 'Sí, devolver', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

function tarMaeComentar_(entregaId, boton) {
  var el = document.getElementById('tar-comentario-texto');
  var texto = el ? el.value.trim() : '';
  if (!texto) { showToast('Escribe el comentario.', 'error'); return; }
  apiFetch('tareas', {
    method: 'POST',
    params: { accion: 'comentar' },
    body: { accion: 'comentar', panel: 'maestro', entrega_id: entregaId, texto: texto },
    boton: boton,
  }).then(function() {
    showToast('Comentario guardado.', 'exito');
    tarMaeAbrirEntrega_(entregaId);
  }).catch(function(err) {
    showToast('No se pudo comentar: ' + err.message, 'error');
  });
}

function tarMaeRestaurar_(tipo, id, boton) {
  var body = { accion: 'restaurar', panel: 'maestro' };
  if (tipo === 'entrega') body.entrega_id = id;
  else body.comentario_id = id;
  apiFetch('tareas', { method: 'POST', params: { accion: 'restaurar' }, body: body, boton: boton })
    .then(function(res) {
      showToast(res.ok ? 'Texto restaurado.' : 'No se pudo restaurar.', res.ok ? 'exito' : 'error');
      if (tarMaeDatos_.entregaAbierta) tarMaeAbrirEntrega_(tarMaeDatos_.entregaAbierta.id);
    })
    .catch(function(err) {
      showToast('No se pudo restaurar: ' + err.message, 'error');
    });
}

/* Cola «Por calificar»: entregas sin nota, con la tarea más urgente
   primero. */
function tarMaeCargarPorCalificar_() {
  var seq = ++tarMaeDatos_.cargaPorCalificarSeq;
  var lista = document.getElementById('tar-mae-pc-lista');
  var badge = document.getElementById('tar-mae-pc-n');
  apiFetch('tareas', { params: { accion: 'por_calificar', panel: 'maestro' } })
    .then(function(res) {
      if (seq !== tarMaeDatos_.cargaPorCalificarSeq) return;
      tarMaeDatos_.porCalificar = res.entregas || [];
      if (badge) badge.textContent = tarMaeDatos_.porCalificar.length ? '(' + tarMaeDatos_.porCalificar.length + ')' : '';
      if (!lista) return;
      if (!tarMaeDatos_.porCalificar.length) {
        lista.innerHTML = '<p class="tar-vacio">No hay entregas por calificar.</p>';
        return;
      }
      var html = '<div class="tar-lista">';
      tarMaeDatos_.porCalificar.forEach(function(e) {
        html += '<div class="tar-fila">' +
          '<span class="tar-fila-nombre">' + escaparHtml(e.alumno ? e.alumno.nombre : '') + '</span> ' +
          '<span>' + escaparHtml(e.tarea.titulo) + '</span> ' +
          '<span>Entrega: ' + tarFecha_(e.tarea.fecha_entrega) + '</span> ' +
          (e.moderado ? '<span class="tar-estado tar-estado-aviso">Moderada</span> ' : '') +
          (!e.clasificacion && e.texto ? '<span class="tar-estado tar-estado-aviso">Sin clasificar</span> ' : '') +
          (e.clasificacion === 'alerta' ? '<span class="tar-estado tar-estado-aviso">Alerta</span> ' : '') +
          '<button type="button" class="btn btn-secundario" onclick="tarMaeAbrirEntrega_(' + e.id + ')">Calificar</button>' +
        '</div>';
      });
      html += '</div>';
      lista.innerHTML = html;
    })
    .catch(function() {});
}

/* Fase 39c: retoma con Gemini las entregas y comentarios del alumno
   que quedaron sin clasificar (fail-open al entregar). El botón de
   Supervisión solo clasifica mensajes; este es el de tareas. */
function tarMaeClasificarPendientes_(boton) {
  var estado = document.getElementById('tar-mae-pc-estado');
  if (estado) estado.textContent = 'Clasificando pendientes con Gemini…';
  apiFetch('tareas', {
    method: 'POST',
    params: { accion: 'reclasificar' },
    body: { accion: 'reclasificar', panel: 'maestro' },
    boton: boton || null,
  }).then(function(res) {
    var msg = 'Gemini clasificó ' + (res.clasificados || 0) +
      ' texto(s) de tareas; moderó ' + (res.moderados || 0) +
      '; quedan ' + (res.pendientes || 0) + ' pendiente(s).';
    if (estado) estado.textContent = msg;
    showToast(msg, 'exito');
    tarMaeCargarPorCalificar_();
    tarMaeCargarLista_();
    if (tarMaeDatos_.entregaAbierta) tarMaeAbrirEntrega_(tarMaeDatos_.entregaAbierta.id);
  }).catch(function(err) {
    var msg = 'No se pudieron clasificar los pendientes: ' + err.message;
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  });
}

/* Temas ya usados en Calificaciones para el grupo: se ofrecen como
   sugerencias al crear la tarea (el tema es libre, no obligatorio). */
function tarMaeCargarTemas_() {
  var nivelEl = document.getElementById('tar-c-nivel');
  var gradoEl = document.getElementById('tar-c-grado');
  var lista = document.getElementById('tar-c-temas-lista');
  if (!lista) return;
  lista.innerHTML = '';
  if (!nivelEl || !nivelEl.value || !gradoEl || !gradoEl.value) return;
  apiFetch('tareas', {
    params: { accion: 'temas', panel: 'maestro', nivel: nivelEl.value, grado: gradoEl.value },
  }).then(function(res) {
    lista.innerHTML = (res.temas || []).map(function(t) {
      return '<option value="' + escaparHtml(t) + '">';
    }).join('');
  }).catch(function() {});
}

/* Crear tarea (pestaña «Crear tarea»). */
function tarMaeCrear_(boton) {
  var titulo = document.getElementById('tar-c-titulo');
  var inst = document.getElementById('tar-c-instrucciones');
  var nivel = document.getElementById('tar-c-nivel');
  var grado = document.getElementById('tar-c-grado');
  var fecha = document.getElementById('tar-c-fecha');
  var tipo = document.querySelector('input[name="tar-c-tipo"]:checked');
  var puntos = document.getElementById('tar-c-puntos');
  var rasgo = document.getElementById('tar-c-rasgo');
  var tema = document.getElementById('tar-c-tema');
  var periodo = document.getElementById('tar-c-periodo');
  if (!titulo || !titulo.value.trim()) { showToast('La tarea necesita un título.', 'error'); return; }
  if (!inst || !inst.value.trim()) { showToast('La tarea necesita instrucciones.', 'error'); return; }
  if (!nivel || !nivel.value || !grado || !grado.value) { showToast('Elige el nivel y el grado.', 'error'); return; }
  if (!fecha || !fecha.value) { showToast('Elige la fecha de entrega.', 'error'); return; }
  if (!rasgo || !rasgo.value) { showToast('Elige el rasgo.', 'error'); return; }
  apiFetch('tareas', {
    method: 'POST',
    params: { accion: 'crear' },
    body: {
      accion: 'crear', panel: 'maestro',
      titulo: titulo.value.trim(),
      instrucciones: inst.value.trim(),
      nivel: nivel.value, grado: grado.value,
      fecha_entrega: fecha.value.replace('T', ' ') + ':00',
      tipo: tipo ? tipo.value : 'ambos',
      puntos: puntos ? parseInt(puntos.value, 10) : 10,
      rasgo: rasgo.value,
      tema: tema ? tema.value.trim() : '',
      periodo: periodo ? periodo.value : '',
    },
    boton: boton,
  }).then(function(res) {
    showToast('Tarea creada.', 'exito');
    if (titulo) titulo.value = '';
    if (inst) inst.value = '';
    if (fecha) fecha.value = '';
    if (tema) tema.value = '';
    tarMaeDatos_.filtroNivel = nivel.value;
    tarMaeDatos_.filtroGrado = grado.value;
    var selN = document.getElementById('tar-mae-f-nivel');
    var selG = document.getElementById('tar-mae-f-grado');
    if (selN) selN.value = nivel.value;
    tarMaeCargarGrados_(nivel.value, selG);
    if (selG) selG.value = grado.value;
    tarMaeMostrarTab_('tareas');
    tarMaeCargarLista_();
  }).catch(function(err) {
    showToast('No se pudo crear la tarea: ' + err.message, 'error');
  });
}

/* Desde la campana del maestro: abre la entrega para revisarla. */
function tarMaeAbrirAviso_(entregaId) {
  mostrarVista('tareas');
  tarMaeMostrarTab_('por-calificar');
  tarMaeAbrirEntrega_(entregaId);
}

/* ---------------- Sección del alumno ---------------- */
var tarAluDatos_ = {
  tareas: [],
  filtro: 'todas',
  tareaAbierta: null,
  entregaAbierta: null,
  archivosNube: [],
  archivosElegidos: [],
};

/* Cargador de la sección «Tareas» (desde aluIrSeccion_(),
   js/app-alumno.js). */
function tarAluAbrir_() {
  tarAluCargar_();
}

function tarAluCargar_() {
  var lista = document.getElementById('tar-alu-lista');
  if (lista) lista.innerHTML = '<p class="tar-vacio">Cargando tus tareas…</p>';
  aluFetch_('mis_tareas', { endpoint: 'api/tareas.php', params: { panel: 'alumno' } })
    .then(function(res) {
      tarAluDatos_.tareas = res.tareas || [];
      tarAluRenderLista_();
    })
    .catch(function(err) {
      if (lista) lista.innerHTML = '<p class="tar-vacio">No se pudieron cargar tus tareas: ' + escaparHtml(err.message) + '</p>';
    });
}

function tarAluFiltro_(filtro) {
  tarAluDatos_.filtro = filtro;
  var btns = document.querySelectorAll('#tar-alu-filtros .alu-chip');
  btns.forEach(function(b) {
    b.classList.toggle('alu-chip-activo', b.getAttribute('data-filtro') === filtro);
  });
  tarAluRenderLista_();
}

function tarAluRenderLista_() {
  var lista = document.getElementById('tar-alu-lista');
  var det = document.getElementById('tar-alu-detalle');
  if (det) det.style.display = 'none';
  if (!lista) return;
  var filtro = tarAluDatos_.filtro;
  var tareas = tarAluDatos_.tareas.filter(function(t) {
    if (filtro === 'todas') return true;
    if (filtro === 'pendientes') return t.mi_estado === 'pendiente';
    if (filtro === 'entregadas') return t.mi_estado === 'entregada' || t.mi_estado === 'devuelta';
    if (filtro === 'calificadas') return t.mi_estado === 'calificada';
    if (filtro === 'cerradas') return t.mi_estado === 'cerrada';
    return true;
  });
  if (!tareas.length) {
    lista.innerHTML = '<p class="tar-vacio">No tienes tareas en este filtro.</p>';
    return;
  }
  var html = '<div class="tar-lista">';
  tareas.forEach(function(t) {
    html += '<div class="tar-tarjeta" onclick="tarAluAbrirTarea_(' + t.id + ')">' +
      '<div class="tar-tarjeta-titulo">' + escaparHtml(t.titulo) + '</div>' +
      '<div class="tar-tarjeta-meta">' +
        '<span class="tar-estado ' + tarEstadoClase_(t.mi_estado) + '">' + tarEstadoNombre_(t.mi_estado) + '</span> ' +
        '<span>Entrega: ' + tarFecha_(t.fecha_entrega) + '</span> · ' +
        '<span>' + escaparHtml(tarTipoNombre_(t.tipo)) + '</span> · ' +
        '<span>' + t.puntos + ' pts</span>' +
      '</div>' +
      (t.mi_entrega && t.mi_entrega.calificacion !== null
        ? '<div class="tar-tarjeta-meta">Tu nota: ' + t.mi_entrega.calificacion + '/' + t.puntos + '</div>'
        : '') +
      (t.mi_entrega && t.mi_entrega.visto_alumno === false
        ? '<div class="tar-tarjeta-meta tar-nuevo">¡Hay algo nuevo para ti!</div>'
        : '') +
    '</div>';
  });
  html += '</div>';
  lista.innerHTML = html;
}

/* Detalle de una tarea para el alumno: instrucciones, su entrega y
   el formulario para entregar o reenviar. */
function tarAluAbrirTarea_(tareaId) {
  var det = document.getElementById('tar-alu-detalle');
  var lista = document.getElementById('tar-alu-lista');
  if (!det) return;
  if (lista) lista.style.display = 'none';
  det.style.display = '';
  det.innerHTML = '<p class="tar-vacio">Cargando tarea…</p>';
  var tarea = null;
  tarAluDatos_.tareas.forEach(function(t) { if (t.id === tareaId) tarea = t; });
  if (!tarea) {
    det.innerHTML = '<p class="tar-vacio">Esa tarea no existe.</p>';
    return;
  }
  tarAluDatos_.tareaAbierta = tarea;
  tarAluDatos_.archivosElegidos = [];
  var puedeEntregar = !tarea.cerrada && !tarea.archivada &&
    (!tarea.mi_entrega || tarea.mi_entrega.estado !== 'calificada');
  var html = '<button type="button" class="btn btn-secundario" onclick="tarAluVolver_()">← Volver a mis tareas</button>' +
    '<h3 class="tar-detalle-titulo">' + escaparHtml(tarea.titulo) + '</h3>' +
    '<p class="tar-detalle-meta">Entrega: ' + tarFecha_(tarea.fecha_entrega) +
    ' · ' + escaparHtml(tarTipoNombre_(tarea.tipo)) +
    ' · ' + tarea.puntos + ' puntos' +
    (tarea.tema ? ' · Tema: ' + escaparHtml(tarea.tema) : '') +
    ' · Estado: <span class="tar-estado ' + tarEstadoClase_(tarea.mi_estado) + '">' + tarEstadoNombre_(tarea.mi_estado) + '</span></p>' +
    '<p class="tar-instrucciones">' + escaparHtml(tarea.instrucciones) + '</p>';
  if (tarea.mi_entrega) {
    var e = tarea.mi_entrega;
    html += '<h4>Tu entrega</h4>' +
      '<p class="tar-detalle-meta">Entregada: ' + tarFecha_(e.entregado_en) + '</p>';
    if (e.moderado) {
      html += '<p class="tar-aviso">Tu texto fue eliminado por incumplir las reglas de convivencia. Revisa tu Entrada: ahí está la advertencia. Si crees que fue un error, habla con tu maestro.</p>';
    }
    if (e.calificacion !== null) {
      html += '<p class="tar-nota">Tu nota: <strong>' + e.calificacion + '/' + tarea.puntos + '</strong></p>';
      if (e.comentario) html += '<p class="tar-comentario-maestro">Comentario del maestro: ' + escaparHtml(e.comentario) + '</p>';
    }
    if (e.estado === 'devuelta') {
      html += '<p class="tar-aviso">Tu maestro te devolvió la tarea para que la rehagas. Puedes enviarla de nuevo.</p>';
    }
  }
  /* Archivos y comentarios de la entrega (si ya entregó). */
  if (tarea.mi_entrega) {
    det.innerHTML = html;
    aluFetch_('entrega', { endpoint: 'api/tareas.php', params: { panel: 'alumno', id: tarea.mi_entrega.id } })
      .then(function(res) {
        var ent = res.entrega;
        tarAluDatos_.entregaAbierta = ent;
        var extra = '';
        if (ent.texto) extra += '<p class="tar-texto">' + escaparHtml(ent.texto) + '</p>';
        if (ent.archivos && ent.archivos.length) {
          extra += '<h4>Tus archivos</h4><ul class="tar-archivos">';
          ent.archivos.forEach(function(a) {
            extra += '<li><a href="api/tareas.php?accion=descargar_archivo&panel=alumno&id=' + a.enlace_id + '">' +
              escaparHtml(a.nombre) + '</a></li>';
          });
          extra += '</ul>';
        }
        if (ent.comentarios && ent.comentarios.length) {
          extra += '<h4>Comentarios privados</h4><div class="tar-comentarios">';
          ent.comentarios.forEach(function(c) {
            extra += '<div class="tar-comentario">' +
              '<span class="tar-comentario-autor">' + (c.autor_tipo === 'maestro' ? 'Maestro' : 'Tú') + '</span> ' +
              '<span class="tar-comentario-fecha">' + tarFecha_(c.creado_en) + '</span>' +
              '<p>' + escaparHtml(c.texto || '') + '</p></div>';
          });
          extra += '</div>';
        }
        extra += '<div class="tar-comentar">' +
          '<textarea id="tar-alu-comentario" rows="2" maxlength="5000" placeholder="Escribe un comentario privado para tu maestro…"></textarea> ' +
          '<button type="button" class="btn btn-secundario" onclick="tarAluComentar_(' + ent.id + ', this)">Comentar</button>' +
        '</div>';
        det.innerHTML = html + extra + tarAluFormularioEntrega_(tarea, puedeEntregar);
        if (tarea.tipo !== 'texto') tarAluCargarArchivos_();
      })
      .catch(function(err) {
        det.innerHTML = html + '<p class="tar-vacio">No se pudo cargar tu entrega: ' + escaparHtml(err.message) + '</p>' +
          tarAluFormularioEntrega_(tarea, puedeEntregar);
        if (tarea.tipo !== 'texto') tarAluCargarArchivos_();
      });
  } else {
    det.innerHTML = html + tarAluFormularioEntrega_(tarea, puedeEntregar);
    if (tarea.tipo !== 'texto') tarAluCargarArchivos_();
  }
}

function tarAluFormularioEntrega_(tarea, puedeEntregar) {
  if (!puedeEntregar) {
    if (tarea.cerrada) return '<p class="tar-aviso">La fecha de entrega ya pasó. Pídele a tu maestro que la extienda.</p>';
    if (tarea.mi_entrega && tarea.mi_entrega.estado === 'calificada') {
      return '<p class="tar-vacio">Tu entrega ya está calificada. Si quieres cambiarla, pídele a tu maestro que te la devuelva.</p>';
    }
    return '';
  }
  var html = '<h4>' + (tarea.mi_entrega ? 'Enviar de nuevo (queda la última entrega)' : 'Enviar tu tarea') + '</h4>';
  if (tarea.tipo !== 'archivo') {
    html += '<textarea id="tar-alu-texto" rows="5" maxlength="5000" placeholder="Escribe tu entrega aquí…">' +
      '</textarea>';
  }
  if (tarea.tipo !== 'texto') {
    html += '<h5>Adjuntar desde Mi nube (hasta 3 archivos)</h5>' +
      '<div id="tar-alu-archivos"><p class="tar-vacio">Cargando tus archivos…</p></div>' +
      '<div class="tar-subir">' +
        '<input type="file" id="tar-alu-archivo-input"> ' +
        '<button type="button" class="btn btn-secundario" onclick="tarAluSubirYAdjuntar_(this)">Subir y adjuntar</button>' +
      '</div>';
  }
  html += '<div class="tar-acciones">' +
    '<button type="button" class="btn btn-primario" onclick="tarAluEntregar_(' + tarea.id + ', this)">Enviar tarea</button>' +
  '</div>';
  return html;
}

function tarAluVolver_() {
  var det = document.getElementById('tar-alu-detalle');
  var lista = document.getElementById('tar-alu-lista');
  if (det) { det.style.display = 'none'; det.innerHTML = ''; }
  if (lista) lista.style.display = '';
  tarAluDatos_.tareaAbierta = null;
  tarAluDatos_.entregaAbierta = null;
  tarAluCargar_();
}

/* Lista plana de «Mi nube» para elegir archivos (Fase 38: sin
   carpetas por ahora). */
function tarAluCargarArchivos_() {
  var cont = document.getElementById('tar-alu-archivos');
  aluFetch_('listar', { endpoint: 'api/archivos-alumno.php', params: { todos: 1 } })
    .then(function(res) {
      tarAluDatos_.archivosNube = res.archivos || [];
      tarAluRenderArchivos_();
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="tar-vacio">No se pudieron cargar tus archivos: ' + escaparHtml(err.message) + '</p>';
    });
}

function tarAluRenderArchivos_() {
  var cont = document.getElementById('tar-alu-archivos');
  if (!cont) return;
  var archivos = tarAluDatos_.archivosNube;
  if (!archivos.length) {
    cont.innerHTML = '<p class="tar-vacio">Aún no has subido archivos a tu nube. Sube uno abajo.</p>';
    return;
  }
  var html = '';
  archivos.forEach(function(a) {
    var elegido = tarAluDatos_.archivosElegidos.indexOf(a.id) !== -1;
    html += '<label class="tar-archivo-opcion">' +
      '<input type="checkbox" ' + (elegido ? 'checked' : '') +
      ' onchange="tarAluElegirArchivo_(' + a.id + ', this.checked)"> ' +
      escaparHtml(a.nombre) + '</label>';
  });
  cont.innerHTML = html;
}

function tarAluElegirArchivo_(archivoId, elegido) {
  var lista = tarAluDatos_.archivosElegidos;
  var i = lista.indexOf(archivoId);
  if (elegido && i === -1) {
    if (lista.length >= 3) {
      showToast('Puedes adjuntar hasta 3 archivos por entrega.', 'error');
      tarAluRenderArchivos_();
      return;
    }
    lista.push(archivoId);
  } else if (!elegido && i !== -1) {
    lista.splice(i, 1);
  }
}

/* Sube un archivo nuevo a «Mi nube» y lo adjunta a la entrega
   (patrón Fase 29c: subir y adjuntar en un paso). */
function tarAluSubirYAdjuntar_(boton) {
  var input = document.getElementById('tar-alu-archivo-input');
  var f = input && input.files ? input.files[0] : null;
  if (!f) { showToast('Elige primero el archivo que quieres subir.', 'error'); return; }
  if (typeof ALU_ARCH_BLOQUEADAS !== 'undefined' && ALU_ARCH_BLOQUEADAS.indexOf) {
    var ext = f.name.split('.').pop().toLowerCase();
    if (ALU_ARCH_BLOQUEADAS.indexOf(ext) !== -1) {
      showToast('Ese tipo de archivo no se puede subir por seguridad.', 'error');
      return;
    }
    if (ALU_ARCH_EXTS && ALU_ARCH_EXTS.indexOf(ext) === -1) {
      showToast('El archivo debe ser documento, PDF, imagen, presentación, hoja de cálculo o zip.', 'error');
      return;
    }
    if (ALU_ARCH_MAX_BYTES && f.size > ALU_ARCH_MAX_BYTES) {
      showToast('El archivo es demasiado grande (máximo 10 MB).', 'error');
      return;
    }
  }
  if (boton) { boton.disabled = true; boton.innerHTML = 'Subiendo…'; }
  var fd = new FormData();
  fd.append('archivo', f);
  fetch('api/archivos-alumno.php?accion=subir', { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function(resp) {
      return resp.json().catch(function() {
        throw new Error('El servidor no respondió en formato JSON (HTTP ' + resp.status + ').');
      }).then(function(res) {
        if (!resp.ok || res.ok === false) {
          throw new Error((res && res.error) || ('Error del servidor (HTTP ' + resp.status + ').'));
        }
        return res;
      });
    })
    .then(function(res) {
      if (tarAluDatos_.archivosElegidos.length >= 3) {
        showToast('Archivo subido a tu nube, pero ya tienes 3 adjuntos elegidos.', 'error');
      } else {
        tarAluDatos_.archivosElegidos.push(res.id);
        tarAluDatos_.archivosNube.push({ id: res.id, nombre: res.nombre });
        showToast('Archivo subido y adjuntado.', 'exito');
      }
      if (input) input.value = '';
      tarAluRenderArchivos_();
    })
    .catch(function(err) {
      showToast('No se pudo subir: ' + err.message, 'error');
    })
    .finally(function() {
      if (boton) { boton.disabled = false; boton.innerHTML = 'Subir y adjuntar'; }
    });
}

function tarAluEntregar_(tareaId, boton) {
  var tarea = tarAluDatos_.tareaAbierta;
  if (!tarea || tarea.id !== tareaId) { showToast('Vuelve a abrir la tarea.', 'error'); return; }
  var textoEl = document.getElementById('tar-alu-texto');
  var texto = textoEl ? textoEl.value.trim() : '';
  aluFetch_('entregar', {
    endpoint: 'api/tareas.php', method: 'POST',
    body: {
      tarea_id: tareaId, panel: 'alumno',
      texto: texto, archivo_ids: tarAluDatos_.archivosElegidos,
    },
    boton: boton,
  }).then(function(res) {
    showToast('Tarea enviada.', 'exito');
    /* La clasificación de Gemini corre después, sin bloquear: si
       moderó el texto (urgente), el alumno lo sabe en el momento
       (su texto desapareció y la advertencia ya está en su Entrada). */
    if (res.clasificar) {
      aluFetch_('clasificar', {
        endpoint: 'api/tareas.php', method: 'POST',
        body: { entrega_id: res.id, panel: 'alumno' },
      }).then(function(resClas) {
        if (resClas && resClas.moderado) {
          showToast('Tu texto fue eliminado por incumplir las reglas de convivencia. Revisa tu Entrada.', 'error');
        }
      }).catch(function() {});
    }
    tarAluAbrirTarea_(tareaId);
  }).catch(function(err) {
    showToast('No se pudo enviar: ' + err.message, 'error');
  });
}

function tarAluComentar_(entregaId, boton) {
  var el = document.getElementById('tar-alu-comentario');
  var texto = el ? el.value.trim() : '';
  if (!texto) { showToast('Escribe el comentario.', 'error'); return; }
  aluFetch_('comentar', {
    endpoint: 'api/tareas.php', method: 'POST',
    body: { entrega_id: entregaId, panel: 'alumno', texto: texto },
    boton: boton,
  }).then(function(res) {
    showToast('Comentario enviado.', 'exito');
    if (res.clasificar) {
      aluFetch_('clasificar', {
        endpoint: 'api/tareas.php', method: 'POST',
        body: { comentario_id: res.id, panel: 'alumno' },
      }).then(function(resClas) {
        if (resClas && resClas.moderado) {
          showToast('Tu comentario fue eliminado por incumplir las reglas de convivencia. Revisa tu Entrada.', 'error');
        }
      }).catch(function() {});
    }
    var tarea = tarAluDatos_.tareaAbierta;
    if (tarea) tarAluAbrirTarea_(tarea.id);
  }).catch(function(err) {
    showToast('No se pudo comentar: ' + err.message, 'error');
  });
}

/* Desde la campana del alumno: abre la tarea calificada o comentada. */
function tarAluAbrirAviso_(tareaId) {
  aluIrSeccion_('tareas');
  tarAluAbrirTarea_(tareaId);
}

/* ==========================================================================
   app-observaciones.js — Vista Observaciones, Gestión Escolar V 3.0
   (Fase 2)

   Equivale a AppObservaciones.js.html (V 2.9, V 2.15) contra
   api/observaciones.php. Registra una observación por alumno o la misma
   para todo un grupo (lote). Los tipos son Comportamiento / Académico /
   Otro y el texto tiene máximo 1000 caracteres.

   Fase 5: Gemini redacta, mejora y analiza (asiste, no condiciona).
   Fase 18: las observaciones se EDITAN (fecha, tipo y texto, mismo id)
   y ya NO se eliminan: no hay botón Eliminar y la acción `eliminar`
   de la API devuelve 405. El alumno, el nivel, el grado y el periodo
   no se cambian desde aquí (el grupo se cambia desde Alumnos).
   ========================================================================== */

var OBS_TIPOS = ['Comportamiento', 'Académico', 'Otro'];
var obsFiltrosCargados_ = false;
var obsAlumnosGrupo_ = [];   /* Alumnos del grupo elegido (modo grupo). */
/* Fase 18: edición. obsEditandoId_ es el id de la observación que se
   está editando (null si se está registrando una nueva); obsLista_
   guarda la última lista cargada, para cargar la edición sin pedir
   de nuevo al servidor. */
var obsEditandoId_ = null;
var obsLista_ = [];

/* Fecha de hoy en formato yyyy-MM-dd (hora local del dispositivo). */
function obsHoyISO_() {
  var h = new Date();
  return h.getFullYear() + '-'
    + (h.getMonth() + 1 < 10 ? '0' : '') + (h.getMonth() + 1) + '-'
    + (h.getDate() < 10 ? '0' : '') + h.getDate();
}

/* "yyyy-MM-dd" → "dd/mm/yyyy". */
function obsFechaCorta_(f) {
  var p = String(f || '').split('-');
  if (p.length === 3 && p[0].length === 4) return p[2] + '/' + p[1] + '/' + p[0];
  return String(f || '');
}

/* ---------------- Entrada a la vista ---------------- */
function cargarObservaciones() {
  var selFecha = document.getElementById('obs-fecha');
  if (selFecha && !selFecha.value) selFecha.value = obsHoyISO_();
  if (!obsFiltrosCargados_) {
    apiFetch('observaciones', { params: { accion: 'listar' } })
      .then(function(res) {
        if (res.filtros) {
          llenarSelect_('obs-nivel', res.filtros.niveles, 'Elige el nivel');
          llenarSelect_('obs-grado', res.filtros.grados, 'Elige el grado');
          llenarSelect_('obs-periodo', res.filtros.periodos, 'Elige el periodo');
          llenarSelect_('obs-f-nivel', res.filtros.niveles, 'Todos los niveles');
          llenarSelect_('obs-f-grado', res.filtros.grados, 'Todos los grados');
          llenarSelect_('obs-f-periodo', res.filtros.periodos, 'Todos los periodos');
          obsFiltrosCargados_ = true;
        }
        var selPeriodo = document.getElementById('obs-periodo');
        if (selPeriodo && !selPeriodo.value) {
          var defectoPeriodo = (window.GES_CONFIG && window.GES_CONFIG.periodoActivo)
            ? window.GES_CONFIG.periodoActivo
            : 'Segundo Trimestre';
          for (var i = 0; i < selPeriodo.options.length; i++) {
            if (selPeriodo.options[i].value === defectoPeriodo) {
              selPeriodo.value = defectoPeriodo;
              break;
            }
          }
        }
      })
      .catch(function(err) {
        showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
      });
    /* Estado de Gemini (para la redacción asistida). Sin llave, los
       botones muestran el error claro del servidor y el guardado a
       mano sigue funcionando. */
    apiFetch('gemini', { params: { accion: 'estado' } })
      .then(function(res) {
        var aviso = document.getElementById('obs-gem-aviso');
        if (aviso) {
          aviso.textContent = res.configurada
            ? 'Gemini está configurado: puedes redactar con ayuda o mejorar el texto.'
            : 'Gemini no está configurado (falta la llave en config.php). Escribe la observación a mano.';
        }
      })
      .catch(function() {});
  }
  obsCargarLista();
}

/* Al cambiar el nivel del formulario, el grado anterior ya no vale:
   reiniciarlo, refrescar los grados de ese nivel y limpiar el alumno
   y la lista del grupo. (Restaurado en Fase 6: la Fase 5 lo perdió
   al reescribir este archivo; es el mismo código verificado en la
   Fase 3.) */
function obsAlCambiarNivel() {
  var selGrado = document.getElementById('obs-grado');
  var selAlumno = document.getElementById('obs-alumno');
  var cont = document.getElementById('obs-grupo-lista');
  if (selGrado) selGrado.value = '';
  if (selAlumno) llenarSelect_('obs-alumno', [], 'Elige primero el nivel y el grado');
  if (cont) cont.innerHTML = '<p class="desc">Elige primero el nivel y el grado.</p>';
  obsAlumnosGrupo_ = [];
  obsRefrescarGrados_('obs-nivel', 'obs-grado', 'Elige el grado');
  obsCargarAlumnos_();
}

/* Al cambiar el nivel del filtro de la lista, lo mismo: reiniciar el
   grado del filtro, refrescar sus grados y recargar la lista. */
function obsFAlCambiarNivel() {
  var selGrado = document.getElementById('obs-f-grado');
  if (selGrado) selGrado.value = '';
  obsRefrescarGrados_('obs-f-nivel', 'obs-f-grado', 'Todos los grados');
  obsCargarLista();
}

/* Vuelve a pedir los grados del nivel actual y rellena el select de
   grado indicado. Sin nivel, devuelve todos los grados (estado
   inicial). Usa el mismo endpoint `listar`: con ?nivel devuelve solo
   los grados de ese nivel. */
function obsRefrescarGrados_(idNivel, idGrado, placeholder) {
  var selNivel = document.getElementById(idNivel);
  var selGrado = document.getElementById(idGrado);
  var nivel = selNivel ? selNivel.value : '';
  var params = { accion: 'listar' };
  if (nivel) params.nivel = nivel;
  apiFetch('observaciones', { params: params })
    .then(function(res) {
      /* Solo aplicar si el nivel no cambió mientras se pedía. */
      if (!selGrado || !selNivel || selNivel.value !== nivel) return;
      if (res.filtros) {
        var actual = selGrado.value;
        llenarSelect_(idGrado, res.filtros.grados, placeholder);
        selGrado.value = actual;
      }
    })
    .catch(function() { /* Si falla, el grado queda como estaba. */ });
}

/* ---------------- Formulario ---------------- */

/* Cambia entre registro individual y por grupo (V 2.15). */
function obsCambiarModo() {
  var modo = document.querySelector('input[name="obs-modo"]:checked');
  var esGrupo = modo && modo.value === 'grupo';
  var selAlumno = document.getElementById('obs-alumno');
  var listaGrupo = document.getElementById('obs-grupo-lista');
  if (selAlumno) selAlumno.style.display = esGrupo ? 'none' : '';
  if (listaGrupo) listaGrupo.style.display = esGrupo ? '' : 'none';
  if (esGrupo) obsCargarGrupo_();
}

/* Carga los alumnos del grupo para el modo grupo. */
function obsCargarGrupo_() {
  var selNivel = document.getElementById('obs-nivel');
  var selGrado = document.getElementById('obs-grado');
  var cont = document.getElementById('obs-grupo-lista');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  if (!cont) return;
  if (!nivel || !grado) {
    cont.innerHTML = '<p class="desc">Elige primero el nivel y el grado.</p>';
    obsAlumnosGrupo_ = [];
    return;
  }
  cont.innerHTML = '<p class="desc">Cargando alumnos…</p>';
  apiFetch('alumnos', { params: { nivel: nivel, grado: grado } })
    .then(function(res) {
      obsAlumnosGrupo_ = res.alumnos || [];
      if (!obsAlumnosGrupo_.length) {
        cont.innerHTML = '<p class="desc">No hay alumnos en ese grupo.</p>';
        return;
      }
      var html = '<div class="obs-grupo-acciones">'
        + '<button type="button" class="btn-accent btn-auto" onclick="obsSeleccionarGrupo_(true)">Seleccionar todos</button>'
        + '<button type="button" class="btn-accent btn-auto" onclick="obsSeleccionarGrupo_(false)">Quitar todos</button>'
        + '</div>';
      obsAlumnosGrupo_.forEach(function(a, i) {
        html += '<label class="obs-grupo-item"><input type="checkbox" class="obs-grupo-check" data-idx="' + i + '"> '
          + escaparHtml(a.apellidos) + ' ' + escaparHtml(a.nombre) + '</label>';
      });
      cont.innerHTML = html;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudo cargar el grupo: ' + escaparHtml(err.message) + '</p>';
    });
}

function obsSeleccionarGrupo_(todos) {
  document.querySelectorAll('.obs-grupo-check').forEach(function(c) { c.checked = todos; });
}

/* Llena el <select> de alumno al cambiar nivel/grado (modo individual). */
function obsCargarAlumnos_() {
  var modo = document.querySelector('input[name="obs-modo"]:checked');
  if (modo && modo.value === 'grupo') { obsCargarGrupo_(); return; }
  var selNivel = document.getElementById('obs-nivel');
  var selGrado = document.getElementById('obs-grado');
  var selAlumno = document.getElementById('obs-alumno');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  if (!selAlumno) return;
  if (!nivel || !grado) {
    llenarSelect_('obs-alumno', [], 'Elige primero el nivel y el grado');
    return;
  }
  apiFetch('alumnos', { params: { nivel: nivel, grado: grado } })
    .then(function(res) {
      var items = (res.alumnos || []).map(function(a) {
        return { value: a.nombre + '|' + a.apellidos, text: a.apellidos + ' ' + a.nombre };
      });
      llenarSelect_('obs-alumno', items, 'Elige el alumno');
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los alumnos: ' + escaparHtml(err.message), 'error');
    });
}

/* Fase 18: guarda los cambios de la observación en edición (acción
   `editar`): solo fecha, tipo y texto de esa fila, mismo id. Al
   terminar, sale del modo edición y recarga la lista. */
function obsFechaValida_(f) {
  var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(f || ''));
  if (!m) return false;
  var y = Number(m[1]), mo = Number(m[2]), d = Number(m[3]);
  if (mo < 1 || mo > 12 || d < 1 || d > 31) return false;
  var dt = new Date(y, mo - 1, d);
  return dt.getFullYear() === y && dt.getMonth() === mo - 1 && dt.getDate() === d;
}

function obsGuardarEdicion_(boton, fecha, tipo, observacion, estado) {
  if (!obsFechaValida_(fecha)) {
    if (estado) estado.textContent = 'Elige una fecha válida (aaaa-mm-dd).';
    showToast('Elige una fecha válida (aaaa-mm-dd).', 'error');
    return;
  }
  if (OBS_TIPOS.indexOf(tipo) < 0) {
    if (estado) estado.textContent = 'Elige el tipo de observación (Comportamiento, Académico u Otro).';
    showToast('Elige el tipo de observación (Comportamiento, Académico u Otro).', 'error');
    return;
  }
  if (!observacion) {
    if (estado) estado.textContent = 'Escribe la observación.';
    showToast('Escribe la observación.', 'error');
    return;
  }
  if (observacion.length > 1000) {
    if (estado) estado.textContent = 'La observación es muy larga (máximo 1000 caracteres).';
    showToast('La observación es muy larga (máximo 1000 caracteres).', 'error');
    return;
  }
  if (estado) estado.textContent = 'Guardando cambios…';
  apiFetch('observaciones', {
    method: 'POST', params: { accion: 'editar' },
    body: { id: obsEditandoId_, fecha: fecha, tipo: tipo, observacion: observacion },
    boton: boton || null
  })
    .then(function() {
      obsSalirEdicion_();
      if (estado) estado.textContent = 'Observación actualizada.';
      showToast('Observación actualizada.', 'exito');
      obsCargarLista();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudieron guardar los cambios: ' + err.message;
      showToast('No se pudieron guardar los cambios: ' + escaparHtml(err.message), 'error');
    });
}

/* Guarda la observación (individual o lote por grupo). */
function obsGuardar(boton) {
  var selFecha = document.getElementById('obs-fecha');
  var selPeriodo = document.getElementById('obs-periodo');
  var selNivel = document.getElementById('obs-nivel');
  var selGrado = document.getElementById('obs-grado');
  var selTipo = document.getElementById('obs-tipo');
  var txtObs = document.getElementById('obs-texto');
  var estado = document.getElementById('obs-estado');
  var fecha = selFecha ? selFecha.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var tipo = selTipo ? selTipo.value : '';
  var observacion = txtObs ? txtObs.value.trim() : '';
  /* Fase 18: si se está editando, el guardado actualiza esa fila (no
     pide alumno, nivel, grado ni periodo: no cambian en la edición). */
  if (obsEditandoId_ !== null) {
    obsGuardarEdicion_(boton, fecha, tipo, observacion, estado);
    return;
  }
  if (faltanCampos_([fecha, periodo, nivel, grado, tipo, observacion], estado,
      'Completa la fecha, el periodo, el nivel, el grado, el tipo y la observación.')) return;
  if (observacion.length > 1000) {
    if (estado) estado.textContent = 'La observación es muy larga (máximo 1000 caracteres).';
    showToast('La observación es muy larga (máximo 1000 caracteres).', 'error');
    return;
  }
  var modo = document.querySelector('input[name="obs-modo"]:checked');
  var esGrupo = modo && modo.value === 'grupo';
  var body = { fecha: fecha, periodo: periodo, nivel: nivel, grado: grado, tipo: tipo, observacion: observacion };
  if (esGrupo) {
    var elegidos = [];
    document.querySelectorAll('.obs-grupo-check:checked').forEach(function(c) {
      var a = obsAlumnosGrupo_[Number(c.getAttribute('data-idx'))];
      if (a) elegidos.push({ nombre: a.nombre, apellidos: a.apellidos });
    });
    if (!elegidos.length) {
      if (estado) estado.textContent = 'Selecciona al menos un alumno del grupo.';
      showToast('Selecciona al menos un alumno del grupo.', 'error');
      return;
    }
    body.alumnos = elegidos;
  } else {
    var selAlumno = document.getElementById('obs-alumno');
    var val = selAlumno ? selAlumno.value : '';
    if (!val) {
      if (estado) estado.textContent = 'Elige el alumno.';
      showToast('Elige el alumno.', 'error');
      return;
    }
    var partes = val.split('|');
    body.nombre = partes[0] || '';
    body.apellidos = partes[1] || '';
  }
  if (estado) estado.textContent = 'Guardando…';
  apiFetch('observaciones', {
    method: 'POST', params: { accion: 'guardar' }, body: body, boton: boton || null
  })
    .then(function(res) {
      var msg;
      if (esGrupo) {
        msg = 'Observación guardada para ' + res.guardadas + ' alumno(s).';
        if (res.errores && res.errores.length) {
          msg += ' Errores: ' + res.errores.slice(0, 3).join(' | ')
            + (res.errores.length > 3 ? '…' : '');
        }
      } else {
        msg = 'Observación guardada.';
      }
      if (estado) estado.textContent = msg;
      showToast(msg, res.errores && res.errores.length ? 'info' : 'exito');
      if (txtObs) txtObs.value = '';
      obsCargarLista();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Gemini (Fase 5) ---------------- */

/* Redacta la observación con Gemini a partir de la valoración y una
   nota breve, y la pone en el campo de texto para revisarla antes de
   guardar. Igual que apiRedactarConducta (V 2.15). */
function obsGemRedactar(boton) {
  var selValoracion = document.getElementById('obs-gem-valoracion');
  var txtNota = document.getElementById('obs-gem-nota');
  var selPeriodo = document.getElementById('obs-periodo');
  var txtObs = document.getElementById('obs-texto');
  var estado = document.getElementById('obs-estado');
  var valoracion = selValoracion ? selValoracion.value : '';
  var nota = txtNota ? txtNota.value.trim() : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  if (!valoracion) {
    if (estado) estado.textContent = 'Elige la valoración para redactar con Gemini.';
    showToast('Elige la valoración para redactar con Gemini.', 'error');
    return;
  }
  if (!periodo) {
    if (estado) estado.textContent = 'Elige el periodo.';
    showToast('Elige el periodo.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Redactando con Gemini…';
  apiFetch('gemini', {
    method: 'POST', params: { accion: 'redactar' },
    body: { valoracion: valoracion, periodo: periodo, nota: nota },
    boton: boton || null
  })
    .then(function(res) {
      if (txtObs) txtObs.value = res.texto || '';
      if (estado) estado.textContent = 'Borrador de Gemini. Revísalo antes de guardar.';
      showToast('Borrador de Gemini listo.', 'exito');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo redactar: ' + err.message;
      showToast('No se pudo redactar: ' + escaparHtml(err.message), 'error');
    });
}

/* Mejora la redacción del texto ya escrito (sin cambiar su sentido). */
function obsGemMejorar(boton) {
  var txtObs = document.getElementById('obs-texto');
  var estado = document.getElementById('obs-estado');
  var texto = txtObs ? txtObs.value.trim() : '';
  if (!texto) {
    if (estado) estado.textContent = 'Escribe primero la observación que quieres mejorar.';
    showToast('Escribe primero la observación que quieres mejorar.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Mejorando redacción con Gemini…';
  apiFetch('gemini', {
    method: 'POST', params: { accion: 'mejorar' },
    body: { texto: texto }, boton: boton || null
  })
    .then(function(res) {
      if (txtObs) txtObs.value = res.texto || '';
      if (estado) estado.textContent = 'Redacción mejorada. Revísala antes de guardar.';
      showToast('Redacción mejorada.', 'exito');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo mejorar: ' + err.message;
      showToast('No se pudo mejorar: ' + escaparHtml(err.message), 'error');
    });
}

/* Analiza al alumno elegido con sus datos reales del periodo
   (asistencia, calificaciones y observaciones). */
function obsGemAnalizar(boton) {
  var selAlumno = document.getElementById('obs-alumno');
  var selNivel = document.getElementById('obs-nivel');
  var selGrado = document.getElementById('obs-grado');
  var selPeriodo = document.getElementById('obs-periodo');
  var cont = document.getElementById('obs-analisis');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var val = selAlumno ? selAlumno.value : '';
  if (!val || !nivel || !grado || !periodo) {
    showToast('Elige el alumno, el nivel, el grado y el periodo para analizar.', 'error');
    return;
  }
  var partes = val.split('|');
  if (cont) cont.innerHTML = '<p class="desc">Analizando al alumno con Gemini…</p>';
  apiFetch('gemini', {
    method: 'POST', params: { accion: 'analizar' },
    body: { nombre: partes[0] || '', apellidos: partes[1] || '', nivel: nivel, grado: grado, periodo: periodo },
    boton: boton || null
  })
    .then(function(res) {
      if (cont) cont.innerHTML = '<h3 class="zona-titulo">Análisis del alumno</h3>'
        + '<p>' + escaparHtml(res.analisis || '') + '</p>';
      showToast('Análisis listo.', 'exito');
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo analizar: ' + escaparHtml(err.message) + '</p>';
      showToast('No se pudo analizar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Lista de observaciones ---------------- */
var obsDebounceLista_ = null;
/* Los filtros de texto disparan la búsqueda con un pequeño retraso
   para no pedir al servidor en cada tecla. */
function obsCargarListaDebounce_() {
  if (obsDebounceLista_) clearTimeout(obsDebounceLista_);
  obsDebounceLista_ = setTimeout(obsCargarLista, 300);
}

function obsCargarLista() {
  var cont = document.getElementById('obs-lista');
  if (!cont) return;
  var selNivel = document.getElementById('obs-f-nivel');
  var selGrado = document.getElementById('obs-f-grado');
  var selPeriodo = document.getElementById('obs-f-periodo');
  var selTipo = document.getElementById('obs-f-tipo');
  var txtAlumno = document.getElementById('obs-f-alumno');
  var txtTexto = document.getElementById('obs-f-texto');
  var params = {
    accion: 'listar',
    nivel: selNivel ? selNivel.value : '',
    grado: selGrado ? selGrado.value : '',
    periodo: selPeriodo ? selPeriodo.value : '',
    tipo: selTipo ? selTipo.value : '',
    alumno: txtAlumno ? txtAlumno.value.trim() : '',
    texto: txtTexto ? txtTexto.value.trim() : ''
  };
  cont.innerHTML = '<p class="desc">Cargando observaciones…</p>';
  apiFetch('observaciones', { params: params })
    .then(function(res) {
      obsLista_ = res.observaciones || [];
      if (!res.observaciones || !res.observaciones.length) {
        cont.innerHTML = '<p class="desc">No hay observaciones con esos filtros.</p>';
        return;
      }
      var html = '<p class="desc">' + res.total + ' observación(es).</p>'
        + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
        + '<th>Fecha</th><th>Alumno</th><th>Grupo</th><th>Periodo</th><th>Tipo</th><th>Observación</th><th></th>'
        + '</tr></thead><tbody>';
      res.observaciones.forEach(function(o) {
        html += '<tr><td>' + escaparHtml(obsFechaCorta_(o.fecha)) + '</td>'
          + '<td>' + escaparHtml(o.apellidos) + ' ' + escaparHtml(o.nombre) + '</td>'
          + '<td>' + escaparHtml(o.nivel) + ' ' + escaparHtml(o.grado) + '</td>'
          + '<td>' + escaparHtml(o.periodo) + '</td>'
          + '<td>' + escaparHtml(o.tipo) + '</td>'
          + '<td>' + escaparHtml(o.observacion) + '</td>'
          + '<td><button type="button" class="btn-accent" onclick="obsEditar(' + o.id + ')">Editar</button></td></tr>';
      });
      html += '</tbody></table></div>';
      cont.innerHTML = html;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron cargar las observaciones: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* ---------------- Edición (Fase 18) ---------------- */

/* Pone el valor en un <select> si existe la opción; si no, la agrega
   (para que el formulario muestre el dato real de la observación). */
function obsPonerSelect_(id, valor) {
  var sel = document.getElementById(id);
  if (!sel) return;
  var existe = false;
  for (var i = 0; i < sel.options.length; i++) {
    if (sel.options[i].value === valor) { existe = true; break; }
  }
  if (!existe && valor) {
    var op = document.createElement('option');
    op.value = valor;
    op.textContent = valor;
    sel.appendChild(op);
  }
  sel.value = valor;
}

/* Activa o desactiva los controles de identidad del formulario (periodo,
   nivel, grado, alumno y modo). En edición quedan desactivados: el alumno,
   su grupo y su periodo no se cambian desde aquí. */
function obsBloquearIdentidad_(bloquear) {
  ['obs-periodo', 'obs-nivel', 'obs-grado', 'obs-alumno'].forEach(function(id) {
    var el = document.getElementById(id);
    if (el) el.disabled = bloquear;
  });
  document.querySelectorAll('input[name="obs-modo"]').forEach(function(r) {
    r.disabled = bloquear;
  });
}

/* Carga una observación de la lista en el formulario para editarla.
   Editables: fecha, tipo y texto. El alumno, el nivel, el grado y el
   periodo se muestran pero no se cambian. */
function obsEditar(id) {
  var o = null;
  obsLista_.forEach(function(x) { if (Number(x.id) === Number(id)) o = x; });
  if (!o) {
    showToast('Esa observación ya no está en la lista. Actualiza la lista e inténtalo de nuevo.', 'error');
    return;
  }
  obsEditandoId_ = o.id;
  obsPonerSelect_('obs-periodo', o.periodo);
  obsPonerSelect_('obs-nivel', o.nivel);
  obsPonerSelect_('obs-grado', o.grado);
  var selAlumno = document.getElementById('obs-alumno');
  if (selAlumno) {
    selAlumno.innerHTML = '';
    var op = document.createElement('option');
    op.value = o.nombre + '|' + o.apellidos;
    op.textContent = o.apellidos + ' ' + o.nombre;
    selAlumno.appendChild(op);
    selAlumno.value = op.value;
  }
  var selFecha = document.getElementById('obs-fecha');
  var selTipo = document.getElementById('obs-tipo');
  var txtObs = document.getElementById('obs-texto');
  if (selFecha) selFecha.value = o.fecha;
  if (selTipo) selTipo.value = o.tipo;
  if (txtObs) txtObs.value = o.observacion;
  obsBloquearIdentidad_(true);
  var btnGuardar = document.getElementById('obs-guardar');
  if (btnGuardar) btnGuardar.textContent = 'Guardar cambios';
  var btnCancelar = document.getElementById('obs-cancelar-edicion');
  if (btnCancelar) btnCancelar.style.display = '';
  var estado = document.getElementById('obs-estado');
  if (estado) {
    estado.textContent = 'Editando la observación de ' + o.apellidos + ' ' + o.nombre
      + ' (' + obsFechaCorta_(o.fecha) + '). Guarda para aplicar los cambios o cancela.';
  }
  var sec = document.getElementById('vista-observaciones');
  if (sec && sec.scrollIntoView) sec.scrollIntoView();
  if (txtObs) txtObs.focus();
}

/* Sale del modo edición y deja el formulario listo para registrar una
   observación nueva: limpia el texto, pone la fecha de hoy, reactiva
   los controles de identidad y recarga la lista de alumnos del grupo
   elegido. No guarda nada. */
function obsSalirEdicion_() {
  obsEditandoId_ = null;
  var btnGuardar = document.getElementById('obs-guardar');
  if (btnGuardar) btnGuardar.textContent = 'Guardar observación';
  var btnCancelar = document.getElementById('obs-cancelar-edicion');
  if (btnCancelar) btnCancelar.style.display = 'none';
  obsBloquearIdentidad_(false);
  var selTipo = document.getElementById('obs-tipo');
  var txtObs = document.getElementById('obs-texto');
  var selFecha = document.getElementById('obs-fecha');
  if (selTipo) selTipo.value = '';
  if (txtObs) txtObs.value = '';
  if (selFecha) selFecha.value = obsHoyISO_();
  obsCargarAlumnos_();
}

/* Cancela la edición sin guardar nada (Fase 18). */
function obsCancelarEdicion() {
  if (obsEditandoId_ === null) return;
  obsSalirEdicion_();
  var estado = document.getElementById('obs-estado');
  if (estado) estado.textContent = 'Edición cancelada. No se guardó ningún cambio.';
  showToast('Edición cancelada.', 'info');
}

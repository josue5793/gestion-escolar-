/* ==========================================================================
   app-calificaciones.js — Vista Calificaciones, Gestión Escolar V 3.0
   (Fase 3, Calificaciones completa)
   La vista tiene 5 pestañas: Sincronizar (app-classroom-sync.js),
   Captura manual, Lote, Esquemas y Tabla (Fase 14). Contra
   api/calificaciones.php.

   - Captura manual: Periodo, Nivel, Grado, Alumno, Rasgo, Concepto,
     Calificación (0-10) y Observación. Guarda UNA calificación con
     origen Manual (upsert: crea si no existe, actualiza si existe
     con el mismo origen, omite si existe con otro origen).
   - Lote: Periodo, Nivel, Grado, Rasgo y Concepto; tabla con todos
     los alumnos del grupo y un campo de calificación por alumno
     (vacío = sin calificación, no se guarda). Guarda en transacción.
     El contador de sin calificación se calcula con el total de
     alumnos de la lista (Fase 6, B2) y se muestra en vivo mientras
     se captura. Si el nivel no tiene esquema, el rasgo ofrece los
     rasgos fijos de respaldo (Fase 6, B3).
   - Esquemas: rasgos y pesos por nivel (deben sumar 100). Solo el
     usuario master puede guardarlos; los demás solo los ven.
   - Tabla (Fase 14): matriz estilo Classroom del grupo en un
     periodo: alumnos en filas, actividades (conceptos) en columnas,
     promedio de la clase por actividad y promedio por alumno
     (ponderado con el esquema si existe, si no media simple).
     Pulsar una celda permite cambiar la calificación y escribir un
     comentario (se guarda en `observacion`); la edición en la tabla
     toma posesión de la calificación (si era de Classroom pasa a
     Manual). El botón «Enviar a Classroom» empuja las calificaciones
     de la tabla con la acción «enviar» existente, actividad por
     actividad, y reporta qué se envió y qué falló. Los comentarios
     NO se envían: la API de Classroom no tiene endpoint para
     publicar comentarios en una entrega (solo draftGrade y
     assignedGrade por PATCH); se quedan en la app y se ven en la
     tabla y en el reporte del alumno.
   - Tabla, filtro por tema (Fase 15): cada actividad muestra su
     tema de Classroom bajo el nombre (o «Sin tema») y el filtro
     «Tema» acota las columnas a las actividades de ese tema. El
     promedio por alumno es el final del periodo completo (no se
     recalcula con el filtro) y el envío a Classroom ignora el
     filtro (envía todas las actividades de la tabla cargada).
   - El botón de push (Enviar a Classroom) vive en la pestaña
     Sincronizar y usa los mismos selectores del sync.

   Los filtros de Grado dependen del nivel (patrón corregido en la
   Fase 3): al cambiar el nivel se reinicia el grado y se vuelve a
   llenar solo con los grados de ese nivel.
   ========================================================================== */

/* ---------------- Pestañas ---------------- */
function calMostrarTab(tab) {
  var tabs = ['sync', 'manual', 'lote', 'esquemas', 'tabla'];
  tabs.forEach(function(t) {
    var btn = document.getElementById('cal-tab-' + t);
    if (btn) { btn.classList.toggle('asis-tab-activo', t === tab); btn.setAttribute('aria-selected', t === tab ? 'true' : 'false'); }
    var panel = document.getElementById('cal-panel-' + t);
    if (panel) panel.style.display = (t === tab) ? '' : 'none';
  });
  if (tab === 'manual') calManCargarFiltros_();
  if (tab === 'lote') calLoteCargarFiltros_();
  if (tab === 'esquemas') calEsqCargar_();
  if (tab === 'tabla') calTablaCargarFiltros_();
}

/* ---------------- Filtros compartidos ---------------- */
function calFiltrosNivel_(prefijo, conRasgos) {
  return apiFetch('calificaciones', { params: { accion: 'filtros' } })
    .then(function(res) {
      var f = res.filtros || {};
      if (conRasgos) {
        llenarSelect_(prefijo + '-nivel', f.niveles || [], 'Elige el nivel');
        llenarSelect_(prefijo + '-grado', f.grados || [], 'Elige el grado');
        llenarSelect_(prefijo + '-periodo', f.periodos || [], 'Elige el periodo');
      }
      return f;
    });
}

function calRefrescarGradosYRasgos_(prefijo) {
  var selNivel = document.getElementById(prefijo + '-nivel');
  var selGrado = document.getElementById(prefijo + '-grado');
  var selRasgo = document.getElementById(prefijo + '-rasgo');
  var nivel = selNivel ? selNivel.value : '';
  var params = { accion: 'filtros' };
  if (nivel) params.nivel = nivel;
  apiFetch('calificaciones', { params: params })
    .then(function(res) {
      if (!selGrado || !selNivel || selNivel.value !== nivel) return;
      if (res.filtros) {
        var actual = selGrado.value;
        llenarSelect_(prefijo + '-grado', res.filtros.grados, 'Elige el grado');
        selGrado.value = actual;
        if (selRasgo) {
          /* Rasgo de respaldo (Fase 6, B3): sin porcentaje en el
             esquema, el texto es solo el nombre, sin " (null%)". */
          var rasgos = (res.filtros.rasgos || []).map(function(r) {
            return (r.valor === null || r.valor === undefined || r.valor === '')
              ? { value: r.nombre, text: r.nombre }
              : { value: r.nombre, text: r.nombre + ' (' + r.valor + '%)' };
          });
          llenarSelect_(prefijo + '-rasgo', rasgos, 'Elige el rasgo');
        }
      }
    })
    .catch(function() { /* Si falla, el grado y el rasgo quedan como estaban. */ });
}

/* Periodo por defecto: Segundo Trimestre. */
function calPonerPeriodoDefecto_(prefijo) {
  var sel = document.getElementById(prefijo + '-periodo');
  if (!sel || sel.value) return;
  for (var i = 0; i < sel.options.length; i++) {
    if (sel.options[i].value === 'Segundo Trimestre') {
      sel.value = 'Segundo Trimestre';
      break;
    }
  }
}

/* ---------------- Captura manual ---------------- */
var calManFiltrosCargados_ = false;
var calManAlumnos_ = [];

function calManCargarFiltros_() {
  if (calManFiltrosCargados_) { calPonerPeriodoDefecto_('cal-m'); return; }
  calFiltrosNivel_('cal-m', true)
    .then(function() {
      calManFiltrosCargados_ = true;
      calPonerPeriodoDefecto_('cal-m');
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

function calManAlCambiarNivel() {
  var selGrado = document.getElementById('cal-m-grado');
  var selAlumno = document.getElementById('cal-m-alumno');
  var selRasgo = document.getElementById('cal-m-rasgo');
  var cont = document.getElementById('cal-m-resultado');
  if (selGrado) selGrado.value = '';
  if (selAlumno) llenarSelect_('cal-m-alumno', [], 'Elige primero el nivel y el grado');
  if (selRasgo) llenarSelect_('cal-m-rasgo', [], 'Elige primero el nivel');
  if (cont) cont.innerHTML = '';
  calManAlumnos_ = [];
  calRefrescarGradosYRasgos_('cal-m');
}

function calManCargarAlumnos() {
  var selNivel = document.getElementById('cal-m-nivel');
  var selGrado = document.getElementById('cal-m-grado');
  var selAlumno = document.getElementById('cal-m-alumno');
  var cont = document.getElementById('cal-m-resultado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  calManAlumnos_ = [];
  if (selAlumno) llenarSelect_('cal-m-alumno', [], 'Elige primero el nivel y el grado');
  if (cont) cont.innerHTML = '';
  if (!nivel || !grado) return;
  apiFetch('calificaciones', { params: { accion: 'alumnos', nivel: nivel, grado: grado } })
    .then(function(res) {
      calManAlumnos_ = res.alumnos || [];
      var items = calManAlumnos_.map(function(a) {
        return { value: a.nombre + '|' + a.apellidos, text: a.apellidos + ' ' + a.nombre };
      });
      llenarSelect_('cal-m-alumno', items, 'Elige el alumno');
    })
    .catch(function(err) {
      showToast('No se pudo cargar la lista de alumnos: ' + escaparHtml(err.message), 'error');
    });
}

/* Al elegir el alumno, mostrar sus calificaciones ya guardadas en
   el periodo (para no duplicar y ver qué tiene). */
function calManCargarExistentes() {
  var selNivel = document.getElementById('cal-m-nivel');
  var selGrado = document.getElementById('cal-m-grado');
  var selPeriodo = document.getElementById('cal-m-periodo');
  var selAlumno = document.getElementById('cal-m-alumno');
  var cont = document.getElementById('cal-m-resultado');
  if (!cont) return;
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var clave = selAlumno ? selAlumno.value : '';
  cont.innerHTML = '';
  if (!nivel || !grado || !periodo || !clave) return;
  var partes = clave.split('|');
  var nombre = partes[0] || '';
  var apellidos = partes.slice(1).join('|') || '';
  apiFetch('calificaciones', {
    params: { accion: 'listar', periodo: periodo, nivel: nivel, grado: grado,
              nombre: nombre, apellidos: apellidos }
  })
    .then(function(res) {
      var filas = res.calificaciones || [];
      if (!filas.length) {
        cont.innerHTML = '<p class="desc">Este alumno no tiene calificaciones en ' + escaparHtml(periodo) + '.</p>';
        return;
      }
      var html = '<h3 class="rep-seccion">Calificaciones ya guardadas en ' + escaparHtml(periodo) + '</h3>'
        + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
        + '<th>Rasgo</th><th>Concepto</th><th>Calificación</th><th>Origen</th>'
        + '</tr></thead><tbody>';
      filas.forEach(function(r) {
        html += '<tr><td>' + escaparHtml(r.rasgo) + '</td>'
          + '<td>' + escaparHtml(r.concepto) + '</td>'
          + '<td><strong>' + r.calificacion + '</strong></td>'
          + '<td>' + escaparHtml(r.origen) + '</td></tr>';
      });
      html += '</tbody></table></div>';
      cont.innerHTML = html;
    })
    .catch(function() { /* Si falla, simplemente no se muestra la lista. */ });
}

function calManGuardar(boton) {
  var selPeriodo = document.getElementById('cal-m-periodo');
  var selNivel = document.getElementById('cal-m-nivel');
  var selGrado = document.getElementById('cal-m-grado');
  var selAlumno = document.getElementById('cal-m-alumno');
  var selRasgo = document.getElementById('cal-m-rasgo');
  var inpConcepto = document.getElementById('cal-m-concepto');
  var inpCal = document.getElementById('cal-m-calificacion');
  var inpObs = document.getElementById('cal-m-observacion');
  var estado = document.getElementById('cal-m-estado');
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var clave = selAlumno ? selAlumno.value : '';
  var rasgo = selRasgo ? selRasgo.value : '';
  var concepto = inpConcepto ? inpConcepto.value.trim() : '';
  var cal = inpCal ? inpCal.value.trim() : '';
  var obs = inpObs ? inpObs.value.trim() : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([periodo, nivel, grado, clave, rasgo, concepto, cal], estado,
      'Elige el periodo, el nivel, el grado, el alumno y el rasgo; escribe el concepto y la calificación.')) return;
  var partes = clave.split('|');
  var nombre = partes[0] || '';
  var apellidos = partes.slice(1).join('|') || '';
  var num = Number(cal);
  if (isNaN(num) || num < 0 || num > 10) {
    if (estado) estado.textContent = 'La calificación debe ser un número entre 0 y 10.';
    showToast('La calificación debe ser un número entre 0 y 10.', 'error');
    return;
  }
  apiFetch('calificaciones', {
    method: 'POST',
    params: { accion: 'guardar' },
    body: { periodo: periodo, nivel: nivel, grado: grado, nombre: nombre,
            apellidos: apellidos, rasgo: rasgo, concepto: concepto,
            calificacion: num, observacion: obs },
    boton: boton
  })
    .then(function(res) {
      var texto = res.resultado === 'creada' ? 'Calificación creada.'
        : (res.resultado === 'actualizada' ? 'Calificación actualizada.'
        : 'No se guardó: esa calificación ya existe con origen Classroom y la captura manual no la toca. Cámbiala en Classroom y sincroniza, o usa otro concepto.');
      if (estado) estado.textContent = texto;
      showToast(texto, res.resultado === 'omitida' ? 'info' : 'exito');
      if (inpCal) inpCal.value = '';
      if (inpObs) inpObs.value = '';
      calManCargarExistentes();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
    });
}

/* ---------------- Lote ---------------- */
var calLoteFiltrosCargados_ = false;
var calLoteAlumnos_ = [];

function calLoteCargarFiltros_() {
  if (calLoteFiltrosCargados_) { calPonerPeriodoDefecto_('cal-l'); return; }
  calFiltrosNivel_('cal-l', true)
    .then(function() {
      calLoteFiltrosCargados_ = true;
      calPonerPeriodoDefecto_('cal-l');
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

function calLoteAlCambiarNivel() {
  var selGrado = document.getElementById('cal-l-grado');
  var selRasgo = document.getElementById('cal-l-rasgo');
  var cont = document.getElementById('cal-l-lista');
  if (selGrado) selGrado.value = '';
  if (selRasgo) llenarSelect_('cal-l-rasgo', [], 'Elige primero el nivel');
  if (cont) cont.innerHTML = '<p class="desc">Elige el periodo, el nivel, el grado, el rasgo y el concepto para cargar la lista.</p>';
  calLoteAlumnos_ = [];
  calRefrescarGradosYRasgos_('cal-l');
}

function calLoteCargarLista() {
  var selPeriodo = document.getElementById('cal-l-periodo');
  var selNivel = document.getElementById('cal-l-nivel');
  var selGrado = document.getElementById('cal-l-grado');
  var selRasgo = document.getElementById('cal-l-rasgo');
  var inpConcepto = document.getElementById('cal-l-concepto');
  var cont = document.getElementById('cal-l-lista');
  var estado = document.getElementById('cal-l-estado');
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var rasgo = selRasgo ? selRasgo.value : '';
  var concepto = inpConcepto ? inpConcepto.value.trim() : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([periodo, nivel, grado, rasgo, concepto], estado,
      'Elige el periodo, el nivel, el grado y el rasgo; escribe el concepto.')) return;
  if (cont) cont.innerHTML = '<p class="desc">Cargando lista…</p>';
  /* Alumnos del grupo + calificaciones ya guardadas para ese
     rasgo y concepto (para prellenar los campos). */
  Promise.all([
    apiFetch('calificaciones', { params: { accion: 'alumnos', nivel: nivel, grado: grado } }),
    apiFetch('calificaciones', { params: { accion: 'listar', periodo: periodo, nivel: nivel, grado: grado, rasgo: rasgo } })
  ])
    .then(function(resultados) {
      calLoteAlumnos_ = resultados[0].alumnos || [];
      var guardadas = {};
      (resultados[1].calificaciones || []).forEach(function(r) {
        if (r.concepto === concepto) {
          guardadas[r.nombre + '|' + r.apellidos] = { cal: r.calificacion, obs: r.observacion || '', origen: r.origen };
        }
      });
      calLotePintarTabla_(guardadas);
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar la lista: ' + escaparHtml(err.message) + '</p>';
    });
}

function calLotePintarTabla_(guardadas) {
  var cont = document.getElementById('cal-l-lista');
  if (!cont) return;
  guardadas = guardadas || {};
  if (!calLoteAlumnos_.length) {
    cont.innerHTML = '<p class="desc">No hay alumnos en este grupo.</p>';
    return;
  }
  var html = '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
    + '<th>Alumno</th><th>Calificación (0–10)</th><th>Observación</th><th>Ya guardada</th>'
    + '</tr></thead><tbody>';
  calLoteAlumnos_.forEach(function(a, i) {
    var clave = a.nombre + '|' + a.apellidos;
    var g = guardadas[clave] || null;
    html += '<tr><td>' + escaparHtml(a.apellidos) + ' ' + escaparHtml(a.nombre) + '</td>'
      + '<td><input type="number" class="cal-lote-input" id="cal-l-cal-' + i + '" min="0" max="10" step="0.1" placeholder="—" value="' + (g ? g.cal : '') + '" oninput="calLoteActualizarContador_()"></td>'
      + '<td><input type="text" class="cal-lote-obs" id="cal-l-obs-' + i + '" maxlength="200" placeholder="" value="' + escaparHtml(g ? g.obs : '') + '"></td>'
      + '<td>' + (g ? escaparHtml(g.cal) + ' (' + escaparHtml(g.origen) + ')' : '—') + '</td></tr>';
  });
  html += '</tbody></table></div>'
    + '<p class="desc" id="cal-l-contador"></p>'
    + '<p class="desc">Deja vacío al alumno sin calificación: no se guarda nada para él. Si la calificación ya existe con origen Classroom, el lote no la toca (se cuenta como omitida).</p>';
  cont.innerHTML = html;
  calLoteActualizarContador_();
}

/* Contador en vivo del lote: cuántos tienen calificación y cuántos
   quedan sin ella (Fase 6, B2). Se actualiza al escribir en cada
   campo y al cargar la lista (refleja los valores prellenados). */
function calLoteActualizarContador_() {
  var el = document.getElementById('cal-l-contador');
  if (!el) return;
  var total = calLoteAlumnos_.length;
  if (!total) { el.textContent = ''; return; }
  var conCal = 0;
  for (var i = 0; i < total; i++) {
    var inp = document.getElementById('cal-l-cal-' + i);
    if (inp && inp.value.trim() !== '') conCal++;
  }
  el.textContent = conCal + ' con calificación · ' + (total - conCal)
    + ' sin calificación (de ' + total + ' alumnos).';
}

function calLoteGuardar(boton) {
  var selPeriodo = document.getElementById('cal-l-periodo');
  var selNivel = document.getElementById('cal-l-nivel');
  var selGrado = document.getElementById('cal-l-grado');
  var selRasgo = document.getElementById('cal-l-rasgo');
  var inpConcepto = document.getElementById('cal-l-concepto');
  var estado = document.getElementById('cal-l-estado');
  var cont = document.getElementById('cal-l-resultado');
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var rasgo = selRasgo ? selRasgo.value : '';
  var concepto = inpConcepto ? inpConcepto.value.trim() : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([periodo, nivel, grado, rasgo, concepto], estado,
      'Elige el periodo, el nivel, el grado y el rasgo; escribe el concepto.')) return;
  if (!calLoteAlumnos_.length) {
    if (estado) estado.textContent = 'Primero carga la lista del grupo.';
    return;
  }
  var lista = [];
  for (var i = 0; i < calLoteAlumnos_.length; i++) {
    var inpCal = document.getElementById('cal-l-cal-' + i);
    var inpObs = document.getElementById('cal-l-obs-' + i);
    var cal = inpCal ? inpCal.value.trim() : '';
    if (cal === '') continue; /* Sin calificación: no se guarda. */
    var num = Number(cal);
    if (isNaN(num) || num < 0 || num > 10) {
      var nom = calLoteAlumnos_[i].nombre + ' ' + calLoteAlumnos_[i].apellidos;
      if (estado) estado.textContent = 'La calificación de ' + nom + ' debe ser un número entre 0 y 10.';
      showToast('La calificación de ' + escaparHtml(nom) + ' debe ser un número entre 0 y 10.', 'error');
      return;
    }
    lista.push({
      nombre: calLoteAlumnos_[i].nombre,
      apellidos: calLoteAlumnos_[i].apellidos,
      calificacion: num,
      observacion: inpObs ? inpObs.value.trim() : ''
    });
  }
  if (!lista.length) {
    if (estado) estado.textContent = 'No hay calificaciones para guardar: todos los campos están vacíos.';
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Guardando lote…</p>';
  apiFetch('calificaciones', {
    method: 'POST',
    params: { accion: 'guardar_lote' },
    body: { periodo: periodo, nivel: nivel, grado: grado, rasgo: rasgo,
            concepto: concepto, calificaciones: lista,
            /* Total de alumnos de la lista: el servidor calcula con él
               los sin calificación (Fase 6, B2). */
            totalAlumnos: calLoteAlumnos_.length },
    boton: boton
  })
    .then(function(res) {
      var texto = 'Lote guardado: ' + res.creadas + ' creadas, ' + res.actualizadas
        + ' actualizadas, ' + res.omitidas + ' omitidas (ya existían con origen Classroom)'
        + ', ' + res.sinCalificacion + ' sin calificación.';
      if (estado) estado.textContent = texto;
      if (cont) {
        cont.innerHTML = '<div class="card"><h3>Lote guardado</h3><p class="desc">' + escaparHtml(texto) + '</p></div>';
      }
      showToast(texto, 'exito');
      calLoteCargarLista();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar el lote: ' + err.message;
    });
}

/* ---------------- Esquemas ---------------- */
var calEsqFiltrosCargados_ = false;

/* Issue #2 Fase 2: «Guardar esquema» y «Agregar rasgo» solo se
   activan con nivel elegido (y guardar, solo para master): ningún
   botón promete una acción que va a fallar por falta de nivel. */
function calEsqActualizarBotones_() {
  var selNivel = document.getElementById('cal-e-nivel');
  var nivel = selNivel ? selNivel.value : '';
  var esMaster = (typeof sesionEsMaster_ === 'function') ? sesionEsMaster_() : false;
  var btnGuardar = document.getElementById('cal-e-guardar');
  if (btnGuardar) btnGuardar.disabled = !esMaster || !nivel;
  var btnAgregar = document.getElementById('cal-e-agregar');
  if (btnAgregar) btnAgregar.disabled = !nivel;
}

function calEsqCargar_() {
  var selNivel = document.getElementById('cal-e-nivel');
  var esMaster = (typeof sesionEsMaster_ === 'function') ? sesionEsMaster_() : false;
  var aviso = document.getElementById('cal-e-aviso');
  if (aviso) {
    aviso.innerHTML = esMaster
      ? ''
      : '<p class="desc">Solo el usuario master puede cambiar los esquemas. Puedes verlos, pero el botón de guardar está desactivado.</p>';
  }
  calEsqActualizarBotones_();
  if (!calEsqFiltrosCargados_) {
    apiFetch('calificaciones', { params: { accion: 'esquemas' } })
      .then(function(res) {
        llenarSelect_('cal-e-nivel', res.niveles || [], 'Elige el nivel');
        calEsqFiltrosCargados_ = true;
      })
      .catch(function(err) {
        showToast('No se pudieron cargar los esquemas: ' + escaparHtml(err.message), 'error');
      });
  }
}

function calEsqCargarNivel() {
  var selNivel = document.getElementById('cal-e-nivel');
  var cont = document.getElementById('cal-e-lista');
  var nivel = selNivel ? selNivel.value : '';
  if (cont) cont.innerHTML = '';
  calEsqActualizarBotones_();
  if (!nivel) return;
  apiFetch('calificaciones', { params: { accion: 'esquemas', nivel: nivel } })
    .then(function(res) {
      var rasgos = (res.esquemas && res.esquemas[0]) ? res.esquemas[0].rasgos : [];
      calEsqPintarFilas_(rasgos);
    })
    .catch(function(err) {
      showToast('No se pudo cargar el esquema: ' + escaparHtml(err.message), 'error');
    });
}

function calEsqPintarFilas_(rasgos) {
  var cont = document.getElementById('cal-e-lista');
  if (!cont) return;
  var html = '';
  (rasgos || []).forEach(function(r, i) {
    html += '<div class="esq-fila">'
      + '<input type="text" class="esq-nombre" id="cal-e-nombre-' + i + '" maxlength="60" placeholder="Nombre del rasgo" value="' + escaparHtml(r.nombre) + '">'
      + '<input type="number" class="esq-valor" id="cal-e-valor-' + i + '" min="1" max="100" step="1" placeholder="%" value="' + r.valor + '" oninput="calEsqActualizarTotal_()">'
      + '<span class="esq-pct">%</span>'
      + '<button type="button" class="btn-accent esq-quitar" onclick="calEsqQuitarFila(this)" title="Quitar este rasgo" aria-label="Quitar este rasgo"><i class="bi bi-trash" aria-hidden="true"></i></button>'
      + '</div>';
  });
  html += '<div class="esq-total" id="cal-e-total"></div>';
  cont.innerHTML = html;
  calEsqActualizarTotal_();
}

function calEsqAgregarFila() {
  var cont = document.getElementById('cal-e-lista');
  if (!cont) return;
  var filas = cont.querySelectorAll('.esq-fila');
  if (filas.length >= 5) {
    showToast('El máximo son 5 rasgos por nivel.', 'error');
    return;
  }
  var i = filas.length;
  var div = document.createElement('div');
  div.className = 'esq-fila';
  div.innerHTML = '<input type="text" class="esq-nombre" id="cal-e-nombre-' + i + '" maxlength="60" placeholder="Nombre del rasgo" value="">'
    + '<input type="number" class="esq-valor" id="cal-e-valor-' + i + '" min="1" max="100" step="1" placeholder="%" value="" oninput="calEsqActualizarTotal_()">'
    + '<span class="esq-pct">%</span>'
    + '<button type="button" class="btn-accent esq-quitar" onclick="calEsqQuitarFila(this)" title="Quitar este rasgo" aria-label="Quitar este rasgo"><i class="bi bi-trash" aria-hidden="true"></i></button>';
  var total = document.getElementById('cal-e-total');
  if (total) cont.insertBefore(div, total);
  else {
    cont.appendChild(div);
    var totalNuevo = document.createElement('div');
    totalNuevo.className = 'esq-total';
    totalNuevo.id = 'cal-e-total';
    cont.appendChild(totalNuevo);
  }
  calEsqActualizarTotal_();
}

function calEsqQuitarFila(boton) {
  var fila = boton ? boton.closest('.esq-fila') : null;
  if (fila && fila.parentNode) fila.parentNode.removeChild(fila);
  calEsqActualizarTotal_();
}

function calEsqLeerFilas_() {
  var cont = document.getElementById('cal-e-lista');
  var rasgos = [];
  if (!cont) return rasgos;
  var filas = cont.querySelectorAll('.esq-fila');
  filas.forEach(function(fila) {
    var inpNombre = fila.querySelector('.esq-nombre');
    var inpValor = fila.querySelector('.esq-valor');
    rasgos.push({
      nombre: inpNombre ? inpNombre.value.trim() : '',
      valor: inpValor ? inpValor.value.trim() : ''
    });
  });
  return rasgos;
}

function calEsqActualizarTotal_() {
  var total = document.getElementById('cal-e-total');
  if (!total) return;
  var rasgos = calEsqLeerFilas_();
  var suma = 0;
  var validos = true;
  rasgos.forEach(function(r) {
    var v = Number(r.valor);
    if (r.valor === '' || isNaN(v)) validos = false;
    else suma += v;
  });
  total.textContent = 'Suma: ' + suma + '% (debe ser 100%)';
  total.style.color = (suma === 100 && validos) ? 'var(--verde)' : 'var(--warn)';
}

function calEsqGuardar(boton) {
  var selNivel = document.getElementById('cal-e-nivel');
  var estado = document.getElementById('cal-e-estado');
  var nivel = selNivel ? selNivel.value : '';
  if (estado) estado.textContent = '';
  if (!nivel) {
    if (estado) estado.textContent = 'Elige el nivel.';
    return;
  }
  var rasgos = calEsqLeerFilas_();
  if (!rasgos.length) {
    if (estado) estado.textContent = 'Agrega al menos un rasgo.';
    return;
  }
  if (rasgos.length > 5) {
    if (estado) estado.textContent = 'El máximo son 5 rasgos por nivel.';
    return;
  }
  var vistos = {};
  var suma = 0;
  for (var i = 0; i < rasgos.length; i++) {
    var r = rasgos[i];
    if (!r.nombre) {
      if (estado) estado.textContent = 'Cada rasgo necesita un nombre.';
      return;
    }
    var clave = r.nombre.toLowerCase();
    if (vistos[clave]) {
      if (estado) estado.textContent = 'El rasgo "' + r.nombre + '" está repetido.';
      return;
    }
    vistos[clave] = true;
    var v = Number(r.valor);
    if (r.valor === '' || isNaN(v) || v <= 0 || v > 100) {
      if (estado) estado.textContent = 'El valor de "' + r.nombre + '" debe ser un número entre 1 y 100.';
      return;
    }
    suma += v;
    rasgos[i].valor = v;
  }
  if (suma !== 100) {
    if (estado) estado.textContent = 'Los valores deben sumar 100. Ahora suman ' + suma + '.';
    showToast('Los valores deben sumar 100. Ahora suman ' + suma + '.', 'error');
    return;
  }
  apiFetch('calificaciones', {
    method: 'POST',
    params: { accion: 'guardar_esquemas' },
    body: { nivel: nivel, rasgos: rasgos },
    boton: boton
  })
    .then(function(res) {
      var texto = 'Esquema de ' + nivel + ' guardado: '
        + res.rasgos.map(function(r) { return r.nombre + ' ' + r.valor + '%'; }).join(' · ')
        + '. Las calificaciones guardadas no se borran; los finales se recalculan con el esquema nuevo.';
      if (estado) estado.textContent = texto;
      showToast('Esquema guardado.', 'exito');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar el esquema: ' + err.message;
    });
}

/* ---------------- Push a Classroom ---------------- */
/* Envía las calificaciones guardadas a la tarea elegida en el sync.
   Usa los mismos selectores de la pestaña Sincronizar. Necesita el
   scope de escritura classroom.coursework.students: si el token no
   lo tiene, Google devuelve 403 y se muestra cómo activarlo. */
function calEnviar(boton) {
  var selCurso = document.getElementById('cal-curso');
  var selTarea = document.getElementById('cal-tarea');
  var selPeriodo = document.getElementById('cal-periodo');
  var selNivel = document.getElementById('cal-nivel');
  var selGrado = document.getElementById('cal-grado');
  var selRasgo = document.getElementById('cal-rasgo');
  var estado = document.getElementById('cal-envio-estado');
  var cont = document.getElementById('cal-envio-resultado');
  var cursoId = selCurso ? selCurso.value : '';
  var tareaId = selTarea ? selTarea.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var rasgo = selRasgo ? selRasgo.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([cursoId, tareaId, periodo, nivel, grado, rasgo], estado,
      'Elige el curso, la tarea, el periodo, el nivel, el grado y el rasgo (los mismos del sync).')) {
    if (cont) cont.innerHTML = '';
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Enviando calificaciones a Classroom…</p>';
  apiFetch('classroom-sync', {
    method: 'POST',
    params: { accion: 'enviar' },
    body: { cursoId: cursoId, tareaId: tareaId, periodo: periodo,
            nivel: nivel, grado: grado, rasgo: rasgo },
    boton: boton
  })
    .then(function(res) {
      calPintarEnvio_(res);
    })
    .catch(function(err) {
      if (cont) {
        cont.innerHTML = '<div class="card"><h3>No se pudo enviar</h3>'
          + '<p class="desc">' + escaparHtml(err.message) + '</p>'
          + '<p class="desc">Si el error es de permiso (403), el token no tiene el scope de escritura. Hay que re-autorizar en el Playground con el scope classroom.coursework.students y actualizar el refresh token en config.php (pasos en el README de la Fase 3). Además, Google solo permite enviar calificaciones a tareas creadas por este mismo cliente OAuth.</p></div>';
      }
    });
}

function calPintarEnvio_(res) {
  var cont = document.getElementById('cal-envio-resultado');
  if (!cont) return;
  var t = res.tarea || {};
  var html = '<div class="card"><h3>Envío a Classroom completado</h3>'
    + '<p class="desc">Tarea: <strong>' + escaparHtml(t.titulo || '') + '</strong>'
    + ' (' + (t.maxPoints !== undefined ? t.maxPoints : '') + ' pts) · '
    + 'Calificaciones en la base: ' + res.locales + '</p>'
    + '<div class="resumen-asistencia">'
    + '<div class="resumen-metrica presente"><div class="resumen-val">' + res.enviados + '</div><div class="resumen-lbl">Enviadas</div></div>'
    + '<div class="resumen-metrica ausente"><div class="resumen-val">' + (res.sinCoincidencia ? res.sinCoincidencia.length : 0) + '</div><div class="resumen-lbl">Sin coincidencia</div></div>'
    + '<div class="resumen-metrica retardo"><div class="resumen-val">' + (res.sinEntrega ? res.sinEntrega.length : 0) + '</div><div class="resumen-lbl">Sin entrega</div></div>'
    + '<div class="resumen-metrica"><div class="resumen-val">' + (res.errores ? res.errores.length : 0) + '</div><div class="resumen-lbl">Con error</div></div>'
    + '</div>';
  if (res.errores && res.errores.length) {
    html += '<h3 class="rep-seccion">Errores al enviar</h3>'
      + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr><th>Alumno</th><th>Error</th></tr></thead><tbody>';
    res.errores.forEach(function(e) {
      html += '<tr><td>' + escaparHtml(e.alumno) + '</td><td>' + escaparHtml(e.error) + '</td></tr>';
    });
    html += '</tbody></table></div>';
  }
  if (res.sinCoincidencia && res.sinCoincidencia.length) {
    html += '<p class="desc">Sin coincidencia en Classroom: ' + res.sinCoincidencia.map(escaparHtml).join(', ') + '.</p>';
  }
  html += '</div>';
  cont.innerHTML = html;
  showToast('Envío completado: ' + res.enviados + ' calificaciones enviadas a Classroom.', 'exito');
}

/* ---------------- Tabla (Fase 14) ---------------- */
/* Matriz estilo Classroom: alumnos en filas, actividades en
   columnas, promedio de la clase por actividad y promedio por
   alumno. Pulsar una celda permite cambiar la calificación y
   escribir un comentario (se guarda en `observacion`). La edición
   en la tabla toma posesión de la calificación (si era de Classroom
   pasa a Manual). El envío a Classroom empuja las calificaciones
   de la tabla con la acción «enviar» existente, actividad por
   actividad; los comentarios NO se envían (la API no lo permite). */

var calTablaFiltrosCargados_ = false;
var calTablaDatos_ = null;      /* Última matriz cargada. */
var calTablaEditando_ = null;   /* {iFila, iCol} de la celda en edición. */
var calTablaTemaFiltro_ = '';   /* Filtro de tema (Fase 15): '' = todos;
                                   '__sin_tema__' = sin tema; o el nombre del tema. */
var calTablaActividadesVisibles_ = []; /* Actividades tras el filtro de tema. */

function calTablaCargarFiltros_() {
  if (calTablaFiltrosCargados_) { calPonerPeriodoDefecto_('cal-t'); return; }
  calFiltrosNivel_('cal-t', true)
    .then(function() {
      calTablaFiltrosCargados_ = true;
      calPonerPeriodoDefecto_('cal-t');
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

function calTablaAlCambiarNivel() {
  var selGrado = document.getElementById('cal-t-grado');
  var selTema = document.getElementById('cal-t-tema');
  var cont = document.getElementById('cal-t-tabla');
  if (selGrado) selGrado.value = '';
  if (selTema) llenarSelect_('cal-t-tema', [], 'Todos los temas');
  if (cont) cont.innerHTML = '';
  calTablaDatos_ = null;
  calTablaEditando_ = null;
  calTablaTemaFiltro_ = '';
  calTablaActividadesVisibles_ = [];
  calRefrescarGradosYRasgos_('cal-t');
}

function calTablaCargar(boton) {
  var selPeriodo = document.getElementById('cal-t-periodo');
  var selNivel = document.getElementById('cal-t-nivel');
  var selGrado = document.getElementById('cal-t-grado');
  var estado = document.getElementById('cal-t-estado');
  var cont = document.getElementById('cal-t-tabla');
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([periodo, nivel, grado], estado,
      'Elige el periodo, el nivel y el grado.')) return;
  if (cont) cont.innerHTML = '<p class="desc">Cargando tabla…</p>';
  calTablaDatos_ = null;
  calTablaEditando_ = null;
  apiFetch('calificaciones', {
    params: { accion: 'tabla', periodo: periodo, nivel: nivel, grado: grado },
    boton: boton
  })
    .then(function(res) {
      calTablaDatos_ = res;
      calTablaLlenarFiltroTema_();
      calTablaPintar_();
      if (estado) estado.textContent = (res.alumnos ? res.alumnos.length : 0)
        + ' alumnos · ' + (res.actividades ? res.actividades.length : 0) + ' actividades.';
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar la tabla: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Filtro de tema (Fase 15): llena el select «Tema» con los temas
   distintos de las actividades cargadas, en el orden de la tabla,
   más «Sin tema» si alguna actividad no tiene tema. Conserva el
   tema elegido si sigue existiendo; si no, vuelve a «Todos». */
function calTablaLlenarFiltroTema_() {
  var selTema = document.getElementById('cal-t-tema');
  if (!selTema || !calTablaDatos_) return;
  var vistos = {};
  var temas = [];
  var haySinTema = false;
  (calTablaDatos_.actividades || []).forEach(function(a) {
    if (a.tema) {
      if (!vistos[a.tema]) { vistos[a.tema] = true; temas.push(a.tema); }
    } else haySinTema = true;
  });
  var items = temas.map(function(tm) { return { value: tm, text: tm }; });
  if (haySinTema) items.push({ value: '__sin_tema__', text: 'Sin tema' });
  llenarSelect_('cal-t-tema', items, 'Todos los temas');
  var sigue = false;
  if (calTablaTemaFiltro_) {
    for (var i = 0; i < items.length; i++) {
      if (items[i].value === calTablaTemaFiltro_) { sigue = true; break; }
    }
  }
  if (sigue) selTema.value = calTablaTemaFiltro_;
  else calTablaTemaFiltro_ = '';
}

function calTablaAlCambiarTema() {
  var selTema = document.getElementById('cal-t-tema');
  calTablaTemaFiltro_ = selTema ? selTema.value : '';
  calTablaEditando_ = null;
  calTablaPintar_();
  var estado = document.getElementById('cal-t-estado');
  var d = calTablaDatos_;
  if (estado && d) {
    var total = (d.actividades || []).length;
    var visibles = calTablaActividadesVisibles_.length;
    estado.textContent = (d.alumnos ? d.alumnos.length : 0) + ' alumnos · '
      + total + ' actividades'
      + (calTablaTemaFiltro_ ? ' · filtro: ' + (calTablaTemaFiltro_ === '__sin_tema__' ? 'Sin tema' : calTablaTemaFiltro_) + ' (' + visibles + ' de ' + total + ' actividades)' : '.');
  }
}

/* Actividades visibles según el filtro de tema (Fase 15). */
function calTablaActividadesFiltradas_() {
  var d = calTablaDatos_;
  if (!d) return [];
  var todas = d.actividades || [];
  if (!calTablaTemaFiltro_) return todas;
  if (calTablaTemaFiltro_ === '__sin_tema__') {
    return todas.filter(function(a) { return !a.tema; });
  }
  return todas.filter(function(a) { return a.tema === calTablaTemaFiltro_; });
}

/* Dibuja la matriz. La identidad de cada celda es su (fila, columna)
   en los datos cargados: así ningún nombre con comillas o apóstrofos
   rompe el HTML (no se meten nombres en atributos). */
function calTablaPintar_() {
  var cont = document.getElementById('cal-t-tabla');
  if (!cont) return;
  var d = calTablaDatos_;
  if (!d) { cont.innerHTML = ''; return; }
  var alumnos = d.alumnos || [];
  var todas = d.actividades || [];
  /* Columnas visibles según el filtro de tema (Fase 15). Los
     promedios por alumno y el promedio de la clase se calculan
     con TODAS las actividades del periodo, no solo con las
     visibles: el filtro solo acota las columnas que se ven. */
  var actividades = calTablaActividadesFiltradas_();
  calTablaActividadesVisibles_ = actividades;
  var finales = {};
  (d.finales || []).forEach(function(f) {
    finales[f.nombre + '|' + f.apellidos] = f.final;
  });
  var promAct = {};
  (d.promediosActividad || []).forEach(function(p) {
    promAct[p.rasgo + '|' + p.concepto] = p.promedio;
  });
  var mapa = {};
  (d.calificaciones || []).forEach(function(r) {
    mapa[r.nombre + '|' + r.apellidos + '|' + r.rasgo + '|' + r.concepto] = r;
  });
  if (!alumnos.length) {
    cont.innerHTML = '<p class="desc">No hay alumnos en este grupo.</p>';
    return;
  }
  if (!todas.length) {
    cont.innerHTML = '<p class="desc">No hay calificaciones en ' + escaparHtml(d.periodo) + ' para este grupo. Captúralas o sincronízalas primero (pestañas Captura manual, Lote o Sincronizar).</p>';
    return;
  }
  if (!actividades.length) {
    var temaTxt = calTablaTemaFiltro_ === '__sin_tema__' ? 'Sin tema' : calTablaTemaFiltro_;
    cont.innerHTML = '<p class="desc">Ninguna actividad tiene el tema «' + escaparHtml(temaTxt) + '» en este periodo y grupo. Quita el filtro de tema para verlas todas.</p>';
    return;
  }
  var html = '<div class="tabla-scroll"><table class="tabla-resultados cal-tabla"><thead><tr>'
    + '<th class="cal-tabla-alumno">Alumno</th>';
  actividades.forEach(function(a) {
    html += '<th class="cal-tabla-act">' + escaparHtml(a.concepto)
      + '<br><span class="cal-tabla-rasgo">' + escaparHtml(a.rasgo) + '</span>'
      + '<br><span class="cal-tabla-tema">' + escaparHtml(a.tema || 'Sin tema') + '</span></th>';
  });
  html += '<th class="cal-tabla-prom">Promedio</th></tr></thead><tbody>';
  /* Fila: promedio de la clase. */
  html += '<tr class="cal-tabla-promedio"><td><strong>Promedio de la clase</strong></td>';
  actividades.forEach(function(a) {
    var p = promAct[a.rasgo + '|' + a.concepto];
    html += '<td><strong>' + (p === null || p === undefined ? '—' : p) + '</strong></td>';
  });
  html += '<td><strong>' + (d.promedioClase === null || d.promedioClase === undefined ? '—' : d.promedioClase) + '</strong></td></tr>';
  /* Filas: alumnos. */
  alumnos.forEach(function(al, i) {
    var clave = al.nombre + '|' + al.apellidos;
    html += '<tr><td class="cal-tabla-alumno">' + escaparHtml(al.apellidos) + ' ' + escaparHtml(al.nombre) + '</td>';
    actividades.forEach(function(a, j) {
      var r = mapa[clave + '|' + a.rasgo + '|' + a.concepto] || null;
      var editando = calTablaEditando_ && calTablaEditando_.iFila === i && calTablaEditando_.iCol === j;
      if (editando) {
        html += '<td class="cal-tabla-celda cal-tabla-celda-editando" id="cal-t-celda-' + i + '-' + j + '"></td>';
      } else {
        html += '<td class="cal-tabla-celda" onclick="calTablaEditarCelda_(' + i + ',' + j + ')" title="Pulsar para cambiar la calificación o escribir un comentario">'
          + (r ? '<strong>' + r.calificacion + '</strong>' + (r.observacion ? ' <span class="cal-tabla-comentario">💬</span>' : '') : '—')
          + '</td>';
      }
    });
    var fin = finales[clave];
    html += '<td class="cal-tabla-prom"><strong>' + (fin === null || fin === undefined ? '—' : fin) + '</strong></td></tr>';
  });
  html += '</tbody></table></div>'
    + '<p class="desc">Pulsa una celda para cambiar la calificación o escribir un comentario. El comentario se guarda en la app y se ve en la tabla y en el reporte del alumno; Classroom no permite enviar comentarios por API, así que el envío solo manda las calificaciones. El promedio por alumno es el final ponderado con el esquema del nivel; sin esquema, es la media de los promedios por rasgo (igual que en el reporte del alumno). El promedio de la clase por actividad es la media simple. El filtro «Tema» solo acota las columnas que se ven: los promedios y el envío a Classroom usan todas las actividades del periodo.</p>';
  cont.innerHTML = html;
  /* Si hay una celda en edición, pintar su editor (los valores se
     ponen por JS para que las comillas no rompan el HTML). */
  if (calTablaEditando_) calTablaPintarEditor_(calTablaEditando_.iFila, calTablaEditando_.iCol);
}

function calTablaEditarCelda_(iFila, iCol) {
  if (!calTablaDatos_) return;
  calTablaEditando_ = { iFila: iFila, iCol: iCol };
  calTablaPintar_();
}

function calTablaPintarEditor_(iFila, iCol) {
  var d = calTablaDatos_;
  var al = d.alumnos[iFila];
  /* La columna es de las VISIBLES (tras el filtro de tema), no de
     todas las actividades (Fase 15). */
  var act = calTablaActividadesVisibles_[iCol];
  var celda = document.getElementById('cal-t-celda-' + iFila + '-' + iCol);
  if (!celda || !al || !act) return;
  var r = null;
  (d.calificaciones || []).forEach(function(x) {
    if (x.nombre === al.nombre && x.apellidos === al.apellidos && x.rasgo === act.rasgo && x.concepto === act.concepto) r = x;
  });
  celda.innerHTML = '<input type="number" class="cal-tabla-cal" id="cal-t-edit-cal" min="0" max="10" step="0.1" placeholder="—">'
    + '<input type="text" class="cal-tabla-obs" id="cal-t-edit-obs" maxlength="200" placeholder="Comentario (opcional)">'
    + '<div class="cal-tabla-acciones"><button type="button" class="btn-accent" onclick="calTablaGuardarCelda_(' + iFila + ',' + iCol + ',this)">Guardar</button>'
    + ' <button type="button" class="btn-accent" onclick="calTablaCancelarCelda_()">Cancelar</button></div>';
  var inpCal = document.getElementById('cal-t-edit-cal');
  var inpObs = document.getElementById('cal-t-edit-obs');
  if (inpCal) inpCal.value = r ? r.calificacion : '';
  if (inpObs) inpObs.value = r ? (r.observacion || '') : '';
  if (inpCal) inpCal.focus();
}

function calTablaGuardarCelda_(iFila, iCol, boton) {
  var d = calTablaDatos_;
  if (!d) return;
  var al = d.alumnos[iFila];
  var act = calTablaActividadesVisibles_[iCol];
  if (!al || !act) return;
  var inpCal = document.getElementById('cal-t-edit-cal');
  var inpObs = document.getElementById('cal-t-edit-obs');
  var estado = document.getElementById('cal-t-estado');
  var cal = inpCal ? inpCal.value.trim() : '';
  var obs = inpObs ? inpObs.value.trim() : '';
  if (cal === '') {
    if (estado) estado.textContent = 'Escribe la calificación (0–10). Para dejarla sin calificación, pulsa Cancelar.';
    return;
  }
  var num = Number(cal);
  if (isNaN(num) || num < 0 || num > 10) {
    if (estado) estado.textContent = 'La calificación debe ser un número entre 0 y 10.';
    showToast('La calificación debe ser un número entre 0 y 10.', 'error');
    return;
  }
  apiFetch('calificaciones', {
    method: 'POST',
    params: { accion: 'guardar_tabla' },
    body: { periodo: d.periodo, nivel: d.nivel, grado: d.grado,
            nombre: al.nombre, apellidos: al.apellidos,
            rasgo: act.rasgo, concepto: act.concepto,
            calificacion: num, observacion: obs },
    boton: boton
  })
    .then(function(res) {
      var texto = res.resultado === 'creada' ? 'Calificación creada.' : 'Calificación actualizada.';
      if (res.origenPrevio === 'Classroom') {
        texto += ' Era de Classroom y ahora es Manual: un sync posterior no la sobrescribirá; el envío la manda a Classroom.';
      }
      calTablaEditando_ = null;
      if (estado) estado.textContent = texto;
      showToast(texto, 'exito');
      calTablaCargar();
    })
    .catch(function(err) {
      /* Sin re-pintar: el editor sigue abierto con lo escrito, para
         corregirlo sin perder el comentario. */
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
    });
}

function calTablaCancelarCelda_() {
  calTablaEditando_ = null;
  calTablaPintar_();
}

/* ---------------- Enviar la tabla a Classroom (Fase 14) ---------------- */
/* Empuja las calificaciones de la tabla con la acción «enviar»
   existente, actividad por actividad: cada actividad se busca en el
   curso del grupo por su título y se envía como nota de esa tarea.
   Los comentarios NO se envían (la API de Classroom no tiene
   endpoint para publicar comentarios en una entrega). Si una
   actividad falla se anota y se sigue con las demás; un 403 (sin
   scope de escritura o tarea de otro cliente) detiene el envío,
   porque todas fallarían igual. */

function calNormalizarTitulo_(s) {
  return String(s || '').trim().toLowerCase().replace(/\s+/g, ' ');
}

function calTablaEnviar(boton) {
  var d = calTablaDatos_;
  var estado = document.getElementById('cal-t-envio-estado');
  var cont = document.getElementById('cal-t-envio-resultado');
  if (estado) estado.textContent = '';
  if (!d || !(d.actividades || []).length) {
    if (estado) estado.textContent = 'Primero carga la tabla del grupo.';
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Preparando el envío a Classroom…</p>';
  /* El curso del grupo: del mapa Nivel+Grado -> curso (lo llena
     cargarClassroomSync al entrar a la vista). Si está vacío, se
     pide la lista de cursos para reconstruirlo. */
  function mapaListo() {
    return (typeof calMapa_ !== 'undefined' && calMapa_ && calMapa_[d.nivel + '|' + d.grado]);
  }
  var pasoMapa = mapaListo()
    ? Promise.resolve()
    : apiFetch('classroom-sync', { params: { accion: 'cursos' } })
        .then(function(res) { calMapa_ = res.mapa || {}; });
  pasoMapa
    .then(function() {
      var cursoId = (typeof calMapa_ !== 'undefined' && calMapa_) ? calMapa_[d.nivel + '|' + d.grado] : '';
      if (!cursoId) {
        throw new Error('Este grupo (' + d.nivel + ' ' + d.grado + ') no tiene curso de Classroom relacionado. Relaciónalo en la pestaña Sincronizar: al sincronizar una tarea, el mapa se guarda solo.');
      }
      return apiFetch('classroom-sync', { params: { accion: 'tareas', cursoId: cursoId } })
        .then(function(res) { return { cursoId: cursoId, tareas: res.tareas || [] }; });
    })
    .then(function(datos) {
      /* Emparejar cada actividad con su tarea por título. */
      var porTitulo = {};
      datos.tareas.forEach(function(t) {
        var clave = calNormalizarTitulo_(t.titulo);
        if (clave && !porTitulo[clave]) porTitulo[clave] = t;
      });
      var pendientes = [];
      var sinTarea = [];
      d.actividades.forEach(function(a) {
        var t = porTitulo[calNormalizarTitulo_(a.concepto)];
        if (t) pendientes.push({ rasgo: a.rasgo, concepto: a.concepto, tarea: t });
        else sinTarea.push(a);
      });
      if (!pendientes.length) {
        throw new Error('Ninguna actividad de la tabla tiene una tarea con ese título en el curso de Classroom. Crea las tareas en Classroom con los mismos títulos (o sincronízalas primero) y vuelve a intentarlo.');
      }
      return calTablaEnviarActividades_(datos.cursoId, pendientes, sinTarea, d, estado, cont, boton);
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<div class="card"><h3>No se pudo enviar</h3><p class="desc">' + escaparHtml(err.message) + '</p></div>';
      if (estado) estado.textContent = '';
    });
}

function calTablaEnviarActividades_(cursoId, pendientes, sinTarea, d, estado, cont, boton) {
  var resultados = [];
  var i = 0;
  if (boton) boton.disabled = true;
  function siguiente() {
    if (i >= pendientes.length) {
      if (boton) boton.disabled = false;
      calTablaPintarEnvioTabla_(resultados, sinTarea, d);
      return;
    }
    var p = pendientes[i];
    if (estado) estado.textContent = 'Enviando ' + (i + 1) + ' de ' + pendientes.length + ': ' + p.concepto + '…';
    apiFetch('classroom-sync', {
      method: 'POST',
      params: { accion: 'enviar' },
      body: { cursoId: cursoId, tareaId: p.tarea.id, periodo: d.periodo,
              nivel: d.nivel, grado: d.grado, rasgo: p.rasgo }
    })
      .then(function(res) {
        resultados.push({ actividad: p, ok: true, res: res });
        i++;
        siguiente();
      })
      .catch(function(err) {
        resultados.push({ actividad: p, ok: false, error: err.message });
        /* 403 (sin scope de escritura o tarea de otro cliente): no
           tiene sentido seguir con las demás, todas fallarán igual. */
        if (/403|scope|PERMISSION_DENIED/i.test(err.message || '')) {
          if (boton) boton.disabled = false;
          calTablaPintarEnvioTabla_(resultados, sinTarea, d, err.message);
          return;
        }
        i++;
        siguiente();
      });
  }
  siguiente();
}

function calTablaPintarEnvioTabla_(resultados, sinTarea, d, errorGlobal) {
  var cont = document.getElementById('cal-t-envio-resultado');
  var estado = document.getElementById('cal-t-envio-estado');
  if (!cont) return;
  if (estado) estado.textContent = '';
  var totalEnviados = 0;
  var html = '<div class="card"><h3>Envío a Classroom</h3>'
    + '<p class="desc">Solo se envían las calificaciones (números). Los comentarios NO se envían a Classroom: la API no lo permite; se quedan en la app y se ven en la tabla y en el reporte del alumno.</p>';
  if (errorGlobal) {
    html += '<p class="desc"><strong>Se detuvo el envío:</strong> ' + escaparHtml(errorGlobal) + '</p>'
      + '<p class="desc">Si el error es de permiso (403), el token no tiene el scope de escritura. Hay que re-autorizar en el Playground con el scope classroom.coursework.students y actualizar el refresh token en config.php (pasos en el README de la Fase 3). Además, Google solo permite enviar calificaciones a tareas creadas por este mismo cliente OAuth.</p>';
  }
  html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
    + '<th>Actividad</th><th>Tarea en Classroom</th><th>Enviadas</th><th>Sin coincidencia</th><th>Sin entrega</th><th>Con error</th>'
    + '</tr></thead><tbody>';
  resultados.forEach(function(r) {
    var res = r.res || {};
    html += '<tr><td>' + escaparHtml(r.actividad.concepto) + '</td>'
      + '<td>' + escaparHtml(r.actividad.tarea.titulo) + ' (' + (r.actividad.tarea.maxPoints !== undefined ? r.actividad.tarea.maxPoints : '') + ' pts)</td>';
    if (r.ok) {
      totalEnviados += res.enviados || 0;
      html += '<td><strong>' + (res.enviados || 0) + '</strong></td>'
        + '<td>' + (res.sinCoincidencia ? res.sinCoincidencia.length : 0) + '</td>'
        + '<td>' + (res.sinEntrega ? res.sinEntrega.length : 0) + '</td>'
        + '<td>' + (res.errores ? res.errores.length : 0) + '</td>';
    } else {
      html += '<td colspan="4">Error: ' + escaparHtml(r.error || '') + '</td>';
    }
    html += '</tr>';
  });
  html += '</tbody></table></div>';
  /* Detalle de errores por alumno. */
  resultados.forEach(function(r) {
    if (r.ok && r.res && r.res.errores && r.res.errores.length) {
      html += '<h3 class="rep-seccion">Errores en «' + escaparHtml(r.actividad.concepto) + '»</h3>'
        + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr><th>Alumno</th><th>Error</th></tr></thead><tbody>';
      r.res.errores.forEach(function(e) {
        html += '<tr><td>' + escaparHtml(e.alumno) + '</td><td>' + escaparHtml(e.error) + '</td></tr>';
      });
      html += '</tbody></table></div>';
    }
    if (r.ok && r.res && r.res.sinCoincidencia && r.res.sinCoincidencia.length) {
      html += '<p class="desc">«' + escaparHtml(r.actividad.concepto) + '» sin coincidencia en Classroom: ' + r.res.sinCoincidencia.map(escaparHtml).join(', ') + '.</p>';
    }
  });
  if (sinTarea && sinTarea.length) {
    html += '<h3 class="rep-seccion">Actividades sin tarea en Classroom (no se enviaron)</h3>'
      + '<p class="desc">' + sinTarea.map(function(a) { return escaparHtml(a.concepto); }).join(', ') + '. Crea la tarea en Classroom con ese título (o sincronízala primero) para poder enviarla.</p>';
  }
  html += '<p class="desc"><strong>Total enviadas: ' + totalEnviados + '.</strong></p></div>';
  cont.innerHTML = html;
  showToast('Envío terminado: ' + totalEnviados + ' calificaciones enviadas a Classroom.', totalEnviados ? 'exito' : 'info');
}

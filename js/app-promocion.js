/* ==========================================================================
   app-promocion.js — Promoción de ciclo (Fase 32, Gestión Escolar V 3.1)
   Vista «Promoción» del maestro (15ª): promover alumnos de grado y de
   nivel al acabar el ciclo o el semestre, por grupo (nivel + grado).

   Flujo: el maestro elige el grupo origen → el servidor calcula el
   destino automático de cada alumno según la escalera (Preescolar
   1°–3° → Primaria 1°; Primaria 1°–6° → Secundaria 1°; Secundaria
   1°–3° → Bachillerato 1er semestre; Bachillerato 1er–6° semestre →
   Egresa) → el maestro solo marca las excepciones (los que se quedan
   o repiten, los egresados y los cambios de destino o de grupo) → ve
   la vista previa con conteos, confirma y se ejecuta en una
   transacción con registro de auditoría. La historia (calificaciones,
   asistencia, observaciones) NO se mueve: queda bajo el grupo viejo,
   donde se ganó; la carpeta de Drive del alumno sí se mueve a su
   nueva ruta (lo hace el servidor antes de la transacción).

   Fase 35: al cargar la lista, #pro-estado dice cuántos promueven /
   se quedan / egresan y que hay que pulsar «Revisar y promover»
   (el botón nacía deshabilitado sin explicar por qué).
   ========================================================================== */

/* Estado de la vista: grupos, alumnos del grupo origen con su
   destino y su acción, y los últimos lotes del grupo. */
var proDatos_ = {
  niveles: [], gradosPorNivel: {}, grupos: [],
  origen: { nivel: '', grado: '' },
  alumnos: [], lotes: []
};

/* ---------------- Cargador de la vista ---------------- */
function cargarPromocion() {
  var estado = document.getElementById('pro-estado');
  apiFetch('promocion', { params: { accion: 'grupos' } })
    .then(function(res) {
      proDatos_.niveles = res.niveles || [];
      proDatos_.gradosPorNivel = res.grados_por_nivel || {};
      proDatos_.grupos = res.grupos || [];
      llenarSelect_('pro-nivel', proDatos_.niveles, 'Elige el nivel');
      var selN = document.getElementById('pro-nivel');
      if (selN && proDatos_.origen.nivel) selN.value = proDatos_.origen.nivel;
      proNivelCambio_();
      if (estado) estado.textContent = '';
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudieron cargar los grupos: ' + err.message;
      showToast('No se pudieron cargar los grupos: ' + escaparHtml(err.message), 'error');
    });
}

function proNivelCambio_() {
  var selN = document.getElementById('pro-nivel');
  var nivel = selN ? selN.value : '';
  var grados = (nivel && proDatos_.gradosPorNivel[nivel]) ? proDatos_.gradosPorNivel[nivel] : [];
  llenarSelect_('pro-grado', grados, 'Elige el grado');
  var selG = document.getElementById('pro-grado');
  if (selG && proDatos_.origen.nivel === nivel && proDatos_.origen.grado) {
    selG.value = proDatos_.origen.grado;
  }
}

/* ---------------- Preparar el grupo ---------------- */
function proVerAlumnos_() {
  var selN = document.getElementById('pro-nivel');
  var selG = document.getElementById('pro-grado');
  var estado = document.getElementById('pro-estado');
  var nivel = selN ? selN.value : '';
  var grado = selG ? selG.value : '';
  if (!nivel || !grado) {
    if (estado) estado.textContent = 'Elige el nivel y el grado del grupo a promover.';
    showToast('Elige el nivel y el grado del grupo a promover.', 'error');
    return;
  }
  proDatos_.origen = { nivel: nivel, grado: grado };
  if (estado) estado.textContent = 'Cargando alumnos…';
  apiFetch('promocion', { params: { accion: 'preparar', nivel: nivel, grado: grado } })
    .then(function(res) {
      proDatos_.alumnos = res.alumnos || [];
      proDatos_.niveles = res.niveles || proDatos_.niveles;
      proDatos_.gradosPorNivel = res.grados_por_nivel || proDatos_.gradosPorNivel;
      proDatos_.lotes = res.lotes || [];
      /* Fase 35: al cargar la lista se dice qué hay que hacer con el
         botón (antes quedaba deshabilitado sin explicar por qué). */
      if (estado) {
        var c = proContar_(proDatos_.alumnos);
        estado.textContent = 'Lista cargada: ' + proDatos_.alumnos.length + ' alumno(s) ('
          + c.promover + ' promueven · ' + c.quedarse + ' se quedan · ' + c.egresar + ' egresan). Revisa las excepciones y pulsa «Revisar y promover».';
      }
      proRenderLotes_();
      proRenderTabla_();
      proActualizarConteos_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo preparar la promoción: ' + err.message;
      showToast('No se pudo preparar la promoción: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Etiquetas y conteos (funciones puras) ---------------- */
/* Etiqueta del destino de un renglón: «Primaria 4°», «Egresa»,
   «Se queda» o «Sin destino». */
function proEtiquetaDestino_(a) {
  if (a.accion === 'egresar') return 'Egresa';
  if (a.accion === 'quedarse') return 'Se queda';
  if (a.a_nivel && a.a_grado) return a.a_nivel + ' ' + a.a_grado;
  return 'Sin destino';
}

/* Conteos de la vista previa: cuántos promueven, cuántos se quedan
   y cuántos egresan. */
function proContar_(alumnos) {
  var c = { promover: 0, quedarse: 0, egresar: 0 };
  (alumnos || []).forEach(function(a) {
    if (a.accion === 'promover') c.promover++;
    else if (a.accion === 'egresar') c.egresar++;
    else c.quedarse++;
  });
  return c;
}

/* ---------------- Tabla de alumnos ---------------- */
function proRenderTabla_() {
  var cont = document.getElementById('pro-tabla');
  if (!cont) return;
  var alumnos = proDatos_.alumnos;
  if (!alumnos.length) {
    cont.innerHTML = '<p class="desc">No hay alumnos activos en este grupo.</p>';
    var ej = document.getElementById('pro-ejecutar');
    if (ej) ej.disabled = true;
    return;
  }
  var html = '<table class="pro-tabla"><thead><tr>'
    + '<th>Alumno</th><th>Acción</th><th>Destino</th><th>Nota</th></tr></thead><tbody>';
  alumnos.forEach(function(a) {
    var deshabilitado = (a.accion !== 'promover') ? ' disabled' : '';
    html += '<tr>'
      + '<td>' + escaparHtml(a.apellidos + ' ' + a.nombre) + '</td>'
      + '<td><select id="pro-acc-' + a.id + '" onchange="proFilaAccionCambio_(' + a.id + ', this.value)">'
      + '<option value="promover"' + (a.accion === 'promover' ? ' selected' : '') + '>Promover</option>'
      + '<option value="quedarse"' + (a.accion === 'quedarse' ? ' selected' : '') + '>Se queda</option>'
      + '<option value="egresar"' + (a.accion === 'egresar' ? ' selected' : '') + '>Egresa</option>'
      + '</select></td>'
      + '<td>'
      + '<select id="pro-dn-' + a.id + '" onchange="proFilaDestinoNivelCambio_(' + a.id + ', this.value)"' + deshabilitado + '>'
      + '<option value="">Nivel</option>'
      + proDatos_.niveles.map(function(n) {
          return '<option value="' + escaparHtml(n) + '"' + (a.a_nivel === n ? ' selected' : '') + '>' + escaparHtml(n) + '</option>';
        }).join('')
      + '</select> '
      + '<select id="pro-dg-' + a.id + '" onchange="proFilaDestinoGradoCambio_(' + a.id + ', this.value)"' + deshabilitado + '>'
      + proOpcionesGrado_(a.a_nivel, a.a_grado)
      + '</select>'
      + '</td>'
      + '<td>' + escaparHtml((a.nota || '') + (a.conflicto ? ' ' + a.conflicto : '')) + '</td>'
      + '</tr>';
  });
  html += '</tbody></table>';
  cont.innerHTML = html;
  var ej2 = document.getElementById('pro-ejecutar');
  if (ej2) ej2.disabled = false;
  proRenderDestinoMasivo_();
}

/* Opciones del selector de grado destino de un renglón: los grados
   del nivel elegido (o solo el placeholder si aún no hay nivel). */
function proOpcionesGrado_(nivel, seleccionado) {
  var html = '<option value="">Grado</option>';
  if (!nivel || !proDatos_.gradosPorNivel[nivel]) return html;
  proDatos_.gradosPorNivel[nivel].forEach(function(g) {
    html += '<option value="' + escaparHtml(g) + '"' + (seleccionado === g ? ' selected' : '') + '>' + escaparHtml(g) + '</option>';
  });
  return html;
}

/* Controles para aplicar el mismo destino a todos los que promueven
   (útil cuando el grupo origen no tiene destino automático, por
   ejemplo «Cultura Digital 1»). */
function proRenderDestinoMasivo_() {
  var cont = document.getElementById('pro-destino-masivo');
  if (!cont) return;
  cont.innerHTML = '<div class="alu-filtros">'
    + '<div class="alu-campo"><label for="pro-dest-nivel">Mismo destino para los que promueven</label>'
    + '<select id="pro-dest-nivel" onchange="proDestinoMasivoNivelCambio_()">'
    + '<option value="">Nivel</option>'
    + proDatos_.niveles.map(function(n) {
        return '<option value="' + escaparHtml(n) + '">' + escaparHtml(n) + '</option>';
      }).join('')
    + '</select></div>'
    + '<div class="alu-campo"><label for="pro-dest-grado">Grado</label>'
    + '<select id="pro-dest-grado"><option value="">Grado</option></select></div>'
    + '<button type="button" class="btn-accent" onclick="proAplicarDestinoATodos_()">Aplicar a los que promueven</button>'
    + '</div>';
}

function proDestinoMasivoNivelCambio_() {
  var selN = document.getElementById('pro-dest-nivel');
  var nivel = selN ? selN.value : '';
  var grados = (nivel && proDatos_.gradosPorNivel[nivel]) ? proDatos_.gradosPorNivel[nivel] : [];
  llenarSelect_('pro-dest-grado', grados, 'Grado');
}

/* Aplica el destino masivo a todos los renglones que promueven. */
function proAplicarDestinoATodos_() {
  var selN = document.getElementById('pro-dest-nivel');
  var selG = document.getElementById('pro-dest-grado');
  var nivel = selN ? selN.value : '';
  var grado = selG ? selG.value : '';
  if (!nivel || !grado) {
    showToast('Elige el nivel y el grado del destino masivo.', 'error');
    return;
  }
  var n = 0;
  proDatos_.alumnos.forEach(function(a) {
    if (a.accion === 'promover') {
      a.a_nivel = nivel;
      a.a_grado = grado;
      n++;
    }
  });
  if (!n) {
    showToast('Ningún alumno está marcado para promover.', 'error');
    return;
  }
  proRenderTabla_();
  proActualizarConteos_();
  showToast('Destino aplicado a ' + n + ' alumno' + (n === 1 ? '' : 's') + '.', 'exito');
}

/* ---------------- Cambios por renglón ---------------- */
function proFila_(id) {
  for (var i = 0; i < proDatos_.alumnos.length; i++) {
    if (proDatos_.alumnos[i].id === id) return proDatos_.alumnos[i];
  }
  return null;
}

function proFilaAccionCambio_(id, accion) {
  var a = proFila_(id);
  if (!a) return;
  a.accion = accion;
  var dn = document.getElementById('pro-dn-' + id);
  var dg = document.getElementById('pro-dg-' + id);
  var deshabilitado = (accion !== 'promover');
  if (dn) dn.disabled = deshabilitado;
  if (dg) dg.disabled = deshabilitado;
  proActualizarConteos_();
}

function proFilaDestinoNivelCambio_(id, nivel) {
  var a = proFila_(id);
  if (!a) return;
  a.a_nivel = nivel || null;
  a.a_grado = null;
  var dg = document.getElementById('pro-dg-' + id);
  if (dg) {
    dg.innerHTML = proOpcionesGrado_(nivel, null);
    dg.value = '';
  }
  proFilaDestinoPuesto_(a);
}

function proFilaDestinoGradoCambio_(id, grado) {
  var a = proFila_(id);
  if (!a) return;
  a.a_grado = grado || null;
  proFilaDestinoPuesto_(a);
}

/* Si el renglón estaba en «Se queda» sin destino y ya tiene destino
   completo, pasa a «Promover» solo (el maestro lo puede devolver). */
function proFilaDestinoPuesto_(a) {
  if (a.accion === 'quedarse' && a.a_nivel && a.a_grado) {
    a.accion = 'promover';
    var sel = document.getElementById('pro-acc-' + a.id);
    if (sel) sel.value = 'promover';
    var dn = document.getElementById('pro-dn-' + a.id);
    var dg = document.getElementById('pro-dg-' + a.id);
    if (dn) dn.disabled = false;
    if (dg) dg.disabled = false;
  }
  proActualizarConteos_();
}

/* ---------------- Vista previa y ejecución ---------------- */
function proActualizarConteos_() {
  var c = proContar_(proDatos_.alumnos);
  var el = document.getElementById('pro-conteos');
  if (!el) return;
  el.textContent = c.promover + ' promueven · ' + c.quedarse + ' se quedan · ' + c.egresar + ' egresan';
}

function proEjecutar_() {
  var alumnos = proDatos_.alumnos;
  if (!alumnos.length) return;
  var c = proContar_(alumnos);
  /* Sin destino no se puede promover: se avisa antes de pedir
     confirmación (el servidor lo volvería a rechazar). */
  var sinDestino = alumnos.filter(function(a) {
    return a.accion === 'promover' && (!a.a_nivel || !a.a_grado);
  });
  if (sinDestino.length) {
    showToast('A ' + sinDestino.length + ' alumno' + (sinDestino.length === 1 ? '' : 's')
      + ' que promueve' + (sinDestino.length === 1 ? '' : 'n')
      + ' le falta el destino. Elígelo en su renglón o usa el destino masivo.', 'error');
    return;
  }
  var resumen = c.promover + ' promueven, ' + c.quedarse + ' se quedan y ' + c.egresar + ' egresan';
  showToast('¿Promover ' + escaparHtml(proDatos_.origen.nivel + ' ' + proDatos_.origen.grado)
    + '? ' + resumen + '. La historia queda en el grupo viejo y las carpetas de Drive se mueven a su grupo nuevo.', 'info', [
    { texto: 'Sí, promover', clase: 'btn-primary', alClic: function() { proEjecutarConfirmado_(); } },
    { texto: 'Cancelar', clase: 'btn-alumno-sec', alClic: function() {} }
  ]);
}

function proEjecutarConfirmado_() {
  var estado = document.getElementById('pro-estado');
  var boton = document.getElementById('pro-ejecutar');
  var cuerpo = {
    nivel: proDatos_.origen.nivel,
    grado: proDatos_.origen.grado,
    alumnos: proDatos_.alumnos.map(function(a) {
      return { id: a.id, accion: a.accion, a_nivel: a.a_nivel, a_grado: a.a_grado };
    })
  };
  apiFetch('promocion', { method: 'POST', params: { accion: 'ejecutar' }, body: cuerpo, boton: boton })
    .then(function(res) {
      var r = res.resumen || {};
      var drive = res.drive || {};
      var textoDrive = drive.omitido
        ? 'Sin carpetas que mover (' + (drive.motivo || 'sin archivos') + ').'
        : ('Carpetas de Drive movidas: ' + (drive.movidas || 0)
           + ', sin carpeta: ' + (drive.sin_carpeta || 0) + '.');
      var cont = document.getElementById('pro-resultado');
      if (cont) {
        cont.innerHTML = '<p class="desc"><strong>Listo, lote ' + escaparHtml(res.lote || '') + ':</strong> '
          + (r.promovidos || 0) + ' promovidos, ' + (r.quedan || 0) + ' se quedan, '
          + (r.egresados || 0) + ' egresados. ' + escaparHtml(textoDrive)
          + ' La historia de cada alumno quedó en ' + escaparHtml(proDatos_.origen.nivel + ' ' + proDatos_.origen.grado) + '.</p>';
      }
      if (estado) estado.textContent = '';
      showToast('Promoción lista: ' + (r.promovidos || 0) + ' promovidos, ' + (r.quedan || 0)
        + ' se quedan, ' + (r.egresados || 0) + ' egresados.', 'exito');
      proVerAlumnos_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo ejecutar la promoción: ' + err.message;
      showToast('No se pudo ejecutar la promoción: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Últimos lotes del grupo ---------------- */
function proRenderLotes_() {
  var cont = document.getElementById('pro-lotes');
  if (!cont) return;
  var lotes = proDatos_.lotes || [];
  if (!lotes.length) {
    cont.innerHTML = '<p class="desc">Este grupo nunca se ha promovido.</p>';
    return;
  }
  var html = '<p class="desc"><strong>Últimas promociones de este grupo</strong> (resguardo contra promoverlo dos veces por accidente):</p><ul>';
  lotes.forEach(function(l) {
    html += '<li>Lote ' + escaparHtml(l.lote) + ' · ' + escaparHtml(l.fecha || '')
      + ' · por ' + escaparHtml(l.realizado_por || '')
      + ' · ' + (l.promovidos || 0) + ' promovidos, ' + (l.quedan || 0)
      + ' se quedan, ' + (l.egresados || 0) + ' egresados.</li>';
  });
  html += '</ul>';
  cont.innerHTML = html;
}

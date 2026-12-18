/* ==========================================================================
   app-horarios.js — Vista Horarios, Gestión Escolar V 3.0 (Fase 2)
   Parrilla semanal de clases (Lunes a Viernes), como la vista Horarios
   de la V 2.10: 5 columnas, tarjetas con el color del nivel y el día de
   hoy resaltado. Los datos llegan de api/horarios.php (los 27 horarios
   de la tabla `horarios`).
   ========================================================================== */

/* Color por nivel (paleta CEV; Preescolar en ámbar, no está en el logo). */
var HOR_COLORES_NIVEL = {
  'Primaria': '#359043',
  'Secundaria': '#2F4993',
  'Bachillerato': '#E4151B',
  'Preescolar': '#D97706'
};
var HOR_DIAS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];
var HOR_NIVELES = ['Preescolar', 'Primaria', 'Secundaria', 'Bachillerato'];
var horFiltrosCargados_ = false;
var horEsMaster_ = false;   /* Solo el master crea, edita y elimina. */
var horEditandoId_ = 0;     /* 0 = creando uno nuevo. */
var horUltimos_ = [];       /* Últimos horarios cargados (para editar). */

function cargarHorarios() {
  var selDia = document.getElementById('hor-dia');
  var selProf = document.getElementById('hor-profesor');
  var cont = document.getElementById('hor-parrilla');
  if (!cont) return;

  horEsMaster_ = (typeof sesionEsMaster_ === 'function') ? sesionEsMaster_() : false;
  var crud = document.getElementById('hor-crud');
  if (crud) crud.style.display = horEsMaster_ ? '' : 'none';
  if (!horFiltrosCargados_) {
    llenarSelect_('hor-f-dia', HOR_DIAS, 'Elige el día');
    llenarSelect_('hor-f-nivel', HOR_NIVELES, 'Elige el nivel');
  }
  if (!horFiltrosCargados_) {
    apiFetch('horarios', { params: { accion: 'listar' } })
      .then(function(res) {
        if (res.filtros) {
          llenarSelect_('hor-dia', res.filtros.dias, 'Todos los días');
          llenarSelect_('hor-profesor', res.filtros.profesores, 'Todos los profesores');
          horFiltrosCargados_ = true;
        }
      })
      .catch(function() {});
  }

  var dia = selDia ? selDia.value : '';
  var profesor = selProf ? selProf.value : '';
  cont.innerHTML = '<p class="desc">Cargando horarios…</p>';

  apiFetch('horarios', { params: { accion: 'listar', dia: dia, profesor: profesor } })
    .then(function(res) {
      horUltimos_ = res.horarios || [];
      horRenderParrilla_(horUltimos_);
      horRenderLeyenda_();
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudieron cargar los horarios: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* Leyenda de colores por nivel. */
function horRenderLeyenda_() {
  var el = document.getElementById('hor-leyenda');
  if (!el) return;
  var html = '';
  Object.keys(HOR_COLORES_NIVEL).forEach(function(nivel) {
    html += '<span class="hor-chip"><span class="hor-chip-color" style="background:'
      + HOR_COLORES_NIVEL[nivel] + '"></span>' + escaparHtml(nivel) + '</span>';
  });
  el.innerHTML = html;
}

/* Nombre del grupo para la tarjeta: si el grupo es igual al nivel
   (p. ej. "Bachillerato"), se muestra una sola vez (Fase 6, B5). */
function horNombreGrupo_(h) {
  var nivel = (h && h.nivel) ? String(h.nivel) : '';
  var grupo = (h && h.grupo) ? String(h.grupo) : '';
  if (grupo === '' || grupo === nivel) return nivel;
  return nivel + ' ' + grupo;
}

/* Parrilla de 5 columnas (una por día), con el día de hoy resaltado. */
function horRenderParrilla_(horarios) {
  var cont = document.getElementById('hor-parrilla');
  if (!cont) return;
  var hoy = REL_DIAS_SEMANA[new Date().getDay()];
  var porDia = {};
  HOR_DIAS.forEach(function(d) { porDia[d] = []; });
  horarios.forEach(function(h) {
    if (porDia[h.dia]) porDia[h.dia].push(h);
  });
  var html = '';
  HOR_DIAS.forEach(function(d) {
    var esHoy = (d === hoy);
    html += '<div class="hor-dia' + (esHoy ? ' hor-dia-hoy' : '') + '">'
      + '<div class="hor-dia-titulo">' + escaparHtml(d)
      + (esHoy ? '<span class="hor-hoy-badge">Hoy</span>' : '') + '</div>';
    if (!porDia[d].length) {
      html += '<p class="desc">Sin clases.</p>';
    } else {
      porDia[d].forEach(function(h) {
        var color = HOR_COLORES_NIVEL[h.nivel] || '#64748B';
        html += '<div class="hor-tarjeta" style="background:' + color + '">'
          + '<div class="hor-tarjeta-profesor">' + escaparHtml(h.profesor) + '</div>'
          + '<div class="hor-tarjeta-hora">' + escaparHtml(h.inicio) + '–' + escaparHtml(h.fin) + '</div>'
          + '<div class="hor-tarjeta-grupo">' + escaparHtml(horNombreGrupo_(h)) + '</div>'
          + (horEsMaster_
            ? '<div class="hor-tarjeta-acciones">'
              + '<button type="button" class="hor-accion" onclick="horEditar(' + h.id + ')">Editar</button>'
              + '<button type="button" class="hor-accion" onclick="horEliminar(' + h.id + ')">Eliminar</button>'
              + '</div>'
            : '')
          + '</div>';
      });
    }
    html += '</div>';
  });
  cont.innerHTML = html;
}

/* ---------------- CRUD de horarios (Fase 5, solo master) ---------------- */

/* Llena el formulario con un horario para editarlo (se busca en la
   última lista cargada, para no pasar textos por el onclick). */
function horEditar(id) {
  var h = null;
  horUltimos_.forEach(function(x) { if (Number(x.id) === Number(id)) h = x; });
  if (!h) { showToast('Ese horario ya no está en la lista.', 'error'); return; }
  horEditandoId_ = Number(h.id) || 0;
  function poner(idEl, v) { var el = document.getElementById(idEl); if (el) el.value = v; }
  poner('hor-f-dia', h.dia);
  poner('hor-f-inicio', h.inicio);
  poner('hor-f-fin', h.fin);
  poner('hor-f-profesor', h.profesor);
  poner('hor-f-nivel', h.nivel);
  poner('hor-f-grupo', h.grupo);
  var titulo = document.getElementById('hor-crud-titulo');
  if (titulo) titulo.textContent = 'Editar horario';
  var btn = document.getElementById('hor-f-guardar');
  if (btn) btn.textContent = 'Guardar cambios';
  var form = document.getElementById('hor-crud');
  if (form) form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

/* Limpia el formulario (volver a crear uno nuevo). */
function horCancelarEdicion() {
  horEditandoId_ = 0;
  ['hor-f-dia', 'hor-f-inicio', 'hor-f-fin', 'hor-f-profesor', 'hor-f-nivel', 'hor-f-grupo'].forEach(function(idEl) {
    var el = document.getElementById(idEl);
    if (el) el.value = '';
  });
  var titulo = document.getElementById('hor-crud-titulo');
  if (titulo) titulo.textContent = 'Agregar horario';
  var btn = document.getElementById('hor-f-guardar');
  if (btn) btn.textContent = 'Agregar horario';
}

/* Guarda el horario (nuevo o editado). */
function horGuardar(boton) {
  var estado = document.getElementById('hor-crud-estado');
  function val(idEl) { var el = document.getElementById(idEl); return el ? el.value.trim() : ''; }
  var body = {
    dia: val('hor-f-dia'),
    inicio: val('hor-f-inicio'),
    fin: val('hor-f-fin'),
    profesor: val('hor-f-profesor'),
    nivel: val('hor-f-nivel'),
    grupo: val('hor-f-grupo')
  };
  if (faltanCampos_([body.dia, body.inicio, body.fin, body.profesor, body.nivel, body.grupo], estado,
      'Completa el día, la hora de inicio, la hora de fin, el profesor, el nivel y el grupo.')) return;
  var accion = horEditandoId_ ? 'actualizar' : 'guardar';
  if (horEditandoId_) body.id = horEditandoId_;
  if (estado) estado.textContent = 'Guardando…';
  apiFetch('horarios', {
    method: 'POST', params: { accion: accion }, body: body, boton: boton || null
  })
    .then(function() {
      if (estado) estado.textContent = horEditandoId_ ? 'Horario actualizado.' : 'Horario agregado.';
      showToast(horEditandoId_ ? 'Horario actualizado.' : 'Horario agregado.', 'exito');
      horCancelarEdicion();
      cargarHorarios();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* Elimina un horario (pide confirmación con toast). */
function horEliminar(id) {
  showToast('¿Eliminar este horario? No se puede deshacer.', 'info', [
    {
      texto: 'Sí, eliminar', clase: 'btn-eliminar-usuario',
      alClic: function() {
        apiFetch('horarios', {
          method: 'POST', params: { accion: 'eliminar' }, body: { id: id }
        })
          .then(function() {
            showToast('Horario eliminado.', 'exito');
            cargarHorarios();
          })
          .catch(function(err) {
            showToast('No se pudo eliminar: ' + escaparHtml(err.message), 'error');
          });
      }
    },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

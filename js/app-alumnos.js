/* ==========================================================================
   app-alumnos.js — Vista Alumnos, Gestión Escolar V 3.1 (Fase 13 + Fase 16)
   Lista los alumnos de la tabla `alumnos` con filtros por nivel y
   grado (api/alumnos.php). Es la primera vista de datos reales en PHP:
   el resultado de la Fase 1 es poder entrar y ver a los alumnos.

   Fase 13: cada fila tiene un botón «Reporte de alumno» que abre el
   reporte detallado de ese alumno en la vista Reportes (sin duplicar
   la lógica del reporte: solo preselecciona y llama a lo que ya existe
   en js/app-reporte-alumno.js).

   Fase 16: «Agregar alumno» (formulario colapsable: nombre, apellidos,
   nivel de la lista y grado de ese nivel, con «Otro grado…» para
   escribirlo a mano cuando el nivel no tiene grados o el grupo es
   nuevo) y «Cambiar grupo» por fila (mueve al alumno de nivel/grado;
   el servidor mueve TAMBIÉN su historia —calificaciones, asistencia
   y observaciones— en una sola transacción y dice cuántas filas
   movió en cada tabla). El alumno nuevo aparece de inmediato en la
   lista, en los filtros, y en Asistencia y Calificaciones, porque
   esas vistas leen su lista de la tabla `alumnos`.
   Fase 16b: en «Cambiar grupo» (y en «Agregar alumno», que usa la
   misma función) las opciones de grado se vacían de inmediato al
   cambiar el nivel, para que mientras llega la respuesta no se vean
   ni se puedan elegir los grados del nivel anterior.
   Fase 17: «Dar de baja» por fila (desactivación, no borrado: el
   alumno deja de aparecer en las listas pero su historia se
   conserva) y «Reactivar»; interruptor «Mostrar dados de baja» para
   ver a los inactivos; si al agregar el alumno exacto ya existe dado
   de baja, el servidor no crea duplicado y el frente ofrece
   reactivarlo. El reporte y el cambio de grupo siguen funcionando
   para activos e inactivos.
   Fase 35: paginación en el cliente (25 por página) sobre el arreglo
   ya descargado: las 239 filas seguidas no cabían en la pantalla.
   Los botones por fila siguen pasando el ÍNDICE ORIGINAL en
   aluAlumnos_, así que Reporte / Cambiar grupo / Dar de baja /
   Reactivar no cambian.
   Fase 40: buscador en los filtros («Buscar alumno…», resultados
   aproximados al teclear: sin mayúsculas ni acentos con
   busquedaNormalizar_() de app-busqueda.js, por palabras sobre
   nombre + apellidos) que filtra sobre lo ya filtrado por
   nivel/grado/baja, y botón «Editar» por fila (panel como el de
   «Cambiar grupo», nombre y apellidos precargados; el servidor
   actualiza alumnos y su historia por nombre en una transacción).
   Los botones siguen pasando el ÍNDICE ORIGINAL en aluAlumnos_,
   también con la búsqueda activa.
   Fase 49: botón «Ver como alumno» por fila (columna Vista) que
   abre el panel de ese alumno en vista previa de solo lectura
   (aluVerComoAlumno_ en js/app-alumno.js; la marca y el bloqueo de
   escritura viven en el servidor).
   ========================================================================== */

/* Alumnos de la lista actual (los que se dibujaron). El botón de cada
   fila pasa el ÍNDICE en esta lista, no el nombre en el onclick: los
   nombres pueden llevar comillas o apóstrofos y romperían el atributo. */
var aluAlumnos_ = [];

/* Fase 35: paginación en el cliente (25 filas por página). El
   servidor sigue mandando la lista completa; solo se dibuja una
   página. Los filtros y la búsqueda vuelven a la página 1. */
var ALU_POR_PAGINA = 25;
var aluPagina_ = 1;

/* Alumno en el formulario de cambio de grupo (id y nombre/apellidos
   de la fila; el nombre nunca se cambia, solo el grupo). */
var aluCambiarId_ = null;
var aluCambiarNombre_ = '';
var aluCambiarApellidos_ = '';

/* Id del alumno en el panel de edición (Fase 40). */
var aluEditarId_ = null;

/* Id del alumno dado de baja que el alta duplicada ofrece reactivar
   (Fase 17): lo devuelve el servidor en el error existe_de_baja. */
var aluReactivarId_ = null;

/* Valor especial de los select de grado: «escribir el grado a mano». */
var ALU_OTRO_GRADO_ = '__otro__';

/* Issue #2 Fase 2: base del contador superior (total con filtros y
   dados de baja) para recalcularlo con la búsqueda activa. */
var aluTotalBase_ = null;

function aluActualizarContador_() {
  var total = document.getElementById('alu-total');
  if (!total || !aluTotalBase_) return;
  var q = aluBusquedaTexto_();
  var txt;
  if (q) {
    var n = aluFiltrados_().length;
    txt = n + ' resultado(s) para «' + q + '» · de '
      + aluTotalBase_.total + ' alumno(s) con los filtros';
  } else {
    txt = aluTotalBase_.total + ' alumno(s)';
  }
  if (aluTotalBase_.baja > 0) {
    txt += aluTotalBase_.mostrarBaja
      ? ' · ' + aluTotalBase_.baja + ' de baja'
      : ' · ' + aluTotalBase_.baja + ' de baja (ocultos)';
  }
  total.textContent = txt;
}

function cargarAlumnos() {
  var cont = document.getElementById('alu-lista');
  var total = document.getElementById('alu-total');
  var selNivel = document.getElementById('alu-nivel');
  var selGrado = document.getElementById('alu-grado');
  /* Fase 35: al recargar la lista (filtros, alta, baja, cambio de
     grupo o entrada a la vista) se vuelve a la página 1. */
  aluPagina_ = 1;
  /* Fase 17: interruptor «Mostrar dados de baja». */
  var chkBaja = document.getElementById('alu-mostrar-baja');
  var mostrarBaja = chkBaja ? !!chkBaja.checked : false;
  if (cont) cont.innerHTML = '<p class="desc">Cargando alumnos…</p>';
  if (total) total.textContent = '';

  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';

  apiFetch('alumnos', { params: { nivel: nivel, grado: grado, incluir_baja: mostrarBaja ? '1' : '' } })
    .then(function(res) {
      /* Llenar los filtros. El nivel se llena una sola vez; el grado se
         vuelve a llenar SIEMPRE porque depende del nivel elegido (la API
         ya devuelve solo los grados de ese nivel). */
      if (res.filtros) {
        if (selNivel && selNivel.options.length <= 1) {
          llenarSelect_('alu-nivel', res.filtros.niveles, 'Todos los niveles');
        }
        if (selGrado) {
          llenarSelect_('alu-grado', res.filtros.grados, 'Todos los grados');
        }
        /* Restaurar la selección actual tras rellenar. Si el grado ya no
           está en la lista (cambió el nivel), queda en el placeholder. */
        if (selNivel) selNivel.value = nivel;
        if (selGrado) selGrado.value = grado;
        /* Los formularios de alta y de cambio de grupo usan la misma
           lista de niveles que los filtros (se conserva lo elegido). */
        llenarSelect_('alu-n-nivel', res.filtros.niveles, 'Elige el nivel', { preservar: true });
        llenarSelect_('alu-c-nivel', res.filtros.niveles, 'Elige el nivel', { preservar: true });
      }
      /* Issue #2 Fase 2: guardar la base para que el contador
         superior refleje también la búsqueda (aluRenderLista_). */
      aluTotalBase_ = {
        total: Number(res.total || 0),
        baja: Number(res.total_baja || 0),
        mostrarBaja: mostrarBaja
      };
      aluActualizarContador_();
      if (!cont) return;
      aluAlumnos_ = res.alumnos || [];
      aluRenderLista_();
    })
    .catch(function(err) {
      aluAlumnos_ = [];
      if (cont) cont.innerHTML = '<p class="desc">No se pudieron cargar los alumnos: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Fase 40: texto del buscador de Alumnos ('' si no hay campo o está
   vacío). */
function aluBusquedaTexto_() {
  var campo = document.getElementById('alu-buscar');
  return campo ? String(campo.value || '').trim() : '';
}

/* Fase 40: alumnos que coinciden con el buscador, con su ÍNDICE
   ORIGINAL en aluAlumnos_ (los botones por fila no cambian).
   Resultados aproximados: sin mayúsculas ni acentos
   (busquedaNormalizar_ de app-busqueda.js; si no estuviera cargado,
   el mismo criterio en línea) y por palabras sobre nombre +
   apellidos («ximena baldo» encuentra a Ximena Baldo Gutierrez).
   Filtra sobre lo ya filtrado por nivel/grado/baja. */
function aluFiltrados_() {
  var q = aluBusquedaTexto_();
  var normalizar = (typeof busquedaNormalizar_ === 'function')
    ? busquedaNormalizar_
    : function(t) {
        return String(t == null ? '' : t).toLowerCase()
          .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
      };
  var palabras = normalizar(q).split(/\s+/).filter(function(p) { return p !== ''; });
  var out = [];
  for (var i = 0; i < aluAlumnos_.length; i++) {
    var a = aluAlumnos_[i];
    if (palabras.length) {
      var texto = normalizar((a.nombre || '') + ' ' + (a.apellidos || ''));
      var coincide = true;
      for (var j = 0; j < palabras.length; j++) {
        if (texto.indexOf(palabras[j]) === -1) { coincide = false; break; }
      }
      if (!coincide) continue;
    }
    out.push({ alumno: a, indice: i });
  }
  return out;
}

/* Fase 40: al teclear en el buscador se re-dibuja la lista desde la
   página 1 (sin pedir nada al servidor: la lista ya está aquí). El
   botón «Limpiar búsqueda» solo se ve cuando hay texto. */
function aluBuscar_() {
  aluPagina_ = 1;
  var btn = document.getElementById('alu-buscar-limpiar');
  if (btn) btn.style.display = aluBusquedaTexto_() ? '' : 'none';
  aluRenderLista_();
}

function aluLimpiarBusqueda_() {
  var campo = document.getElementById('alu-buscar');
  if (campo) { campo.value = ''; campo.focus(); }
  aluBuscar_();
}

/* Fase 35: dibuja la página actual (25 filas) con su paginador.
   Fase 40: sobre los alumnos que coinciden con el buscador; los
   botones por fila pasan el ÍNDICE ORIGINAL en aluAlumnos_ (no el de
   la página ni el del filtro), así que Reporte / Editar / Cambiar
   grupo / Dar de baja / Reactivar no cambian. */
function aluRenderLista_() {
  var cont = document.getElementById('alu-lista');
  if (!cont) return;
  var filtrados = aluFiltrados_();
  var n = filtrados.length;
  aluActualizarContador_();
  if (!n) {
    var q = aluBusquedaTexto_();
    cont.innerHTML = q
      ? '<p class="desc">Sin coincidencias para «' + escaparHtml(q) + '» con esos filtros. Revisa el nombre o limpia la búsqueda.</p>'
      : '<p class="desc">No hay alumnos con esos filtros.</p>';
    return;
  }
  var nPag = Math.max(1, Math.ceil(n / ALU_POR_PAGINA));
  if (aluPagina_ > nPag) aluPagina_ = nPag;
  if (aluPagina_ < 1) aluPagina_ = 1;
  var inicio = (aluPagina_ - 1) * ALU_POR_PAGINA;
  var fin = Math.min(n, inicio + ALU_POR_PAGINA);
  var html = '<div class="tabla-scroll"><table class="tabla-resultados tabla-alumnos"><thead><tr><th>Nombre</th><th>Apellidos</th><th>Nivel</th><th>Grado</th><th>Vista</th><th>Reporte</th><th>Editar</th><th>Grupo</th><th>Baja</th></tr></thead><tbody>';
  for (var k = inicio; k < fin; k++) {
    var a = filtrados[k].alumno;
    var i = filtrados[k].indice;
    var esBaja = Number(a.activo) === 0;
    html += '<tr' + (esBaja ? ' class="alu-fila-baja"' : '') + '><td>' + escaparHtml(a.nombre) + '</td><td>' + escaparHtml(a.apellidos)
      + '</td><td>' + escaparHtml(a.nivel) + '</td><td>' + escaparHtml(a.grado) + '</td>'
      + '<td><button type="button" class="btn-accent" onclick="aluVerComoAlumno_(' + i + ', this)"><i class="bi bi-binoculars-fill"></i> Ver como alumno</button></td>'
      + '<td><button type="button" class="btn-accent" onclick="aluVerReporte_(' + i + ')">Reporte de alumno</button></td>'
      + '<td><button type="button" class="btn-accent" onclick="aluEditarAbrir_(' + i + ')">Editar</button></td>'
      + '<td><button type="button" class="btn-accent" onclick="aluCambiarGrupoAbrir_(' + i + ')">Cambiar grupo</button></td>'
      + '<td>' + (esBaja
        ? '<span class="alu-de-baja">De baja</span> <button type="button" class="btn-accent" onclick="aluReactivar_(' + i + ')">Reactivar</button>'
        : '<button type="button" class="btn-accent" onclick="aluDarBaja_(' + i + ')">Dar de baja</button>') + '</td></tr>';
  }
  html += '</tbody></table></div>';
  html += '<p class="desc">Mostrando ' + (inicio + 1) + '–' + fin + ' de ' + n + ' alumnos.</p>';
  if (aluBusquedaTexto_()) {
    html += '<p class="desc">Resultados de la búsqueda «' + escaparHtml(aluBusquedaTexto_())
      + '» sobre ' + aluAlumnos_.length + ' alumno(s) con los filtros de nivel, grado y baja.</p>';
  }
  html += paginadorHtml_(n, aluPagina_, ALU_POR_PAGINA, 'aluIrPagina_');
  cont.innerHTML = html;
}

function aluIrPagina_(n) {
  var nPag = Math.max(1, Math.ceil(aluFiltrados_().length / ALU_POR_PAGINA));
  if (n < 1 || n > nPag || n === aluPagina_) return;
  aluPagina_ = n;
  aluRenderLista_();
  var cont = document.getElementById('alu-lista');
  if (cont && cont.scrollIntoView) cont.scrollIntoView({ block: 'start' });
}

/* Abre el reporte detallado del alumno de la fila i (de aluAlumnos_).
   No duplica la lógica del reporte: solo le pasa nivel, grado, nombre
   y apellidos a repVerReporteDe_ (app-reporte-alumno.js), que
   preselecciona todo en la vista Reportes y carga el reporte. */
function aluVerReporte_(i) {
  var a = aluAlumnos_[Number(i)];
  if (!a) return;
  if (typeof repVerReporteDe_ === 'function') {
    repVerReporteDe_(a.nivel, a.grado, a.nombre, a.apellidos);
  }
}

function aluAlCambiarNivel() {
  /* Al cambiar el nivel, el grado anterior ya no vale: reiniciarlo y
     volver a cargar para que el grado se llene solo con los grados de
     ese nivel. */
  var selGrado = document.getElementById('alu-grado');
  if (selGrado) selGrado.value = '';
  cargarAlumnos();
}

function limpiarFiltrosAlumnos() {
  var selNivel = document.getElementById('alu-nivel');
  var selGrado = document.getElementById('alu-grado');
  if (selNivel) selNivel.value = '';
  if (selGrado) selGrado.value = '';
  /* Fase 40: limpiar filtros también limpia el buscador. */
  var campo = document.getElementById('alu-buscar');
  if (campo) campo.value = '';
  var btn = document.getElementById('alu-buscar-limpiar');
  if (btn) btn.style.display = 'none';
  cargarAlumnos();
}

/* ---------------- Alta de alumno (Fase 16) ---------------- */

/* Lee el grado elegido en un formulario (select + texto «Otro»):
   devuelve '' si no hay nada elegido/escrito. */
function aluLeerGrado_(selId, otroId) {
  var sel = document.getElementById(selId);
  var otro = document.getElementById(otroId);
  if (!sel) return '';
  /* El nivel no tiene grados: el select está oculto y solo vale el texto. */
  if (sel.style.display === 'none') return otro ? otro.value.trim() : '';
  if (sel.value === ALU_OTRO_GRADO_) return otro ? otro.value.trim() : '';
  return sel.value;
}

/* Muestra u oculta el texto «Otro grado» según lo elegido en el select. */
function aluGradoOtro_(selId, otroId) {
  var sel = document.getElementById(selId);
  var otro = document.getElementById(otroId);
  if (!sel || !otro) return;
  var esOtro = sel.value === ALU_OTRO_GRADO_;
  otro.style.display = esOtro ? '' : 'none';
  if (!esOtro) otro.value = '';
}

/* Llena el select de grado de un formulario con los grados del nivel
   elegido (la API ya los devuelve solo de ese nivel). Si el nivel no
   tiene grados, se oculta el select y se deja solo el texto para
   escribir el grado. Si hay grados, se agrega al final la opción
   «Otro grado…» para un grupo nuevo. Devuelve la promesa (para
   preseleccionar después, en el cambio de grupo). */
function aluCargarGrados_(nivel, selId, otroId, preseleccion) {
  var sel = document.getElementById(selId);
  var otro = document.getElementById(otroId);
  if (!sel) return Promise.resolve();
  if (!nivel) {
    llenarSelect_(selId, [], 'Elige el nivel primero');
    if (otro) { otro.style.display = 'none'; otro.value = ''; }
    return Promise.resolve();
  }
  /* Fase 16b: limpiar de inmediato las opciones del nivel anterior:
     mientras llega la respuesta no se ve ni se puede elegir un grado
     de otro nivel (antes quedaban visibles los grados viejos y se
     podía elegir uno que no pertenecía a ese nivel). */
  llenarSelect_(selId, [], 'Cargando grados…');
  if (otro) { otro.style.display = 'none'; otro.value = ''; }
  return apiFetch('alumnos', { params: { nivel: nivel } })
    .then(function(res) {
      var grados = (res.filtros && res.filtros.grados) || [];
      if (!grados.length) {
        /* Nivel sin grados: solo queda escribirlo a mano. */
        sel.style.display = 'none';
        if (otro) { otro.style.display = ''; otro.value = ''; otro.focus(); }
        return;
      }
      sel.style.display = '';
      llenarSelect_(selId, grados, 'Elige el grado');
      var op = document.createElement('option');
      op.value = ALU_OTRO_GRADO_;
      op.textContent = 'Otro grado…';
      sel.appendChild(op);
      if (preseleccion) {
        for (var i = 0; i < sel.options.length; i++) {
          if (sel.options[i].value === preseleccion) { sel.value = preseleccion; break; }
        }
      }
      aluGradoOtro_(selId, otroId);
      if (otro) otro.value = '';
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los grados: ' + escaparHtml(err.message), 'error');
    });
}

function aluNuevoNivel_() {
  var selNivel = document.getElementById('alu-n-nivel');
  aluCargarGrados_(selNivel ? selNivel.value : '', 'alu-n-grado', 'alu-n-grado-otro', '');
}

function aluNuevoGrado_() {
  aluGradoOtro_('alu-n-grado', 'alu-n-grado-otro');
}

function aluAgregar(boton) {
  var estado = document.getElementById('alu-n-estado');
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  var nombre = val('alu-n-nombre');
  var apellidos = val('alu-n-apellidos');
  var selNivel = document.getElementById('alu-n-nivel');
  var nivel = selNivel ? selNivel.value : '';
  var grado = aluLeerGrado_('alu-n-grado', 'alu-n-grado-otro');
  if (!nombre || !apellidos || !nivel || !grado) {
    error('Faltan datos: escribe el nombre, los apellidos, el nivel y el grado.');
    return;
  }
  aluOcultarReactivarAlta_();
  if (estado) estado.textContent = 'Agregando alumno…';
  apiFetch('alumnos', {
    method: 'POST', params: { accion: 'agregar' },
    body: { nombre: nombre, apellidos: apellidos, nivel: nivel, grado: grado },
    boton: boton || null
  })
    .then(function(res) {
      var a = res.alumno || { nombre: nombre, apellidos: apellidos, nivel: nivel, grado: grado };
      if (estado) estado.textContent = 'Alumno agregado: ' + a.apellidos + ' ' + a.nombre + ' (' + a.nivel + ' ' + a.grado + ').';
      showToast('Alumno agregado: ' + escaparHtml(a.apellidos + ' ' + a.nombre) + ' (' + escaparHtml(a.nivel + ' ' + a.grado) + ').', 'exito');
      /* Limpiar solo nombre y apellidos (el nivel y el grado quedan
         para dar de alta a varios alumnos del mismo grupo seguidos). */
      var n = document.getElementById('alu-n-nombre');
      var ap = document.getElementById('alu-n-apellidos');
      if (n) n.value = '';
      if (ap) ap.value = '';
      /* Mostrar al alumno nuevo: poner los filtros en su grupo y recargar. */
      var selFNivel = document.getElementById('alu-nivel');
      var selFGrado = document.getElementById('alu-grado');
      if (selFNivel) selFNivel.value = a.nivel;
      if (selFGrado) selFGrado.value = a.grado;
      cargarAlumnos();
    })
    .catch(function(err) {
      /* Duplicado u otro error: NO se borra nada de lo capturado. */
      error('No se pudo agregar: ' + err.message);
      /* Fase 17: el alumno exacto ya existe pero está dado de baja.
         El servidor NO creó un duplicado; se ofrece reactivarlo con
         el botón del formulario (err.datos viene de apiFetch). */
      var d = err && err.datos;
      if (d && d.existe_de_baja && d.alumno && d.alumno.id) {
        aluReactivarId_ = d.alumno.id;
        var btn = document.getElementById('alu-n-reactivar');
        if (btn) {
          btn.style.display = '';
          btn.textContent = 'Reactivar a ' + d.alumno.apellidos + ' ' + d.alumno.nombre;
        }
      }
    });
}

/* Oculta el botón «Reactivar» del formulario de alta (Fase 17). */
function aluOcultarReactivarAlta_() {
  aluReactivarId_ = null;
  var btn = document.getElementById('alu-n-reactivar');
  if (btn) btn.style.display = 'none';
}

/* Reactiva, desde el formulario de alta, al alumno dado de baja que
   el servidor devolvió en el error existe_de_baja (Fase 17). No se
   crea ningún registro nuevo: es el mismo alumno, que vuelve a
   aparecer en todas las listas. */
function aluReactivarDesdeAlta_(boton) {
  var estado = document.getElementById('alu-n-estado');
  if (!aluReactivarId_) return;
  if (estado) estado.textContent = 'Reactivando alumno…';
  apiFetch('alumnos', {
    method: 'POST', params: { accion: 'reactivar' },
    body: { id: aluReactivarId_ },
    boton: boton || null
  })
    .then(function(res) {
      var a = res.alumno || {};
      var msg = 'Alumno reactivado: ' + (a.apellidos || '') + ' ' + (a.nombre || '')
        + ' (' + (a.nivel || '') + ' ' + (a.grado || '') + '). Ya aparece en las listas.';
      if (estado) estado.textContent = msg;
      showToast(escaparHtml(msg), 'exito');
      aluOcultarReactivarAlta_();
      var n = document.getElementById('alu-n-nombre');
      var ap = document.getElementById('alu-n-apellidos');
      if (n) n.value = '';
      if (ap) ap.value = '';
      var selFNivel = document.getElementById('alu-nivel');
      var selFGrado = document.getElementById('alu-grado');
      if (selFNivel) selFNivel.value = a.nivel || '';
      if (selFGrado) selFGrado.value = a.grado || '';
      cargarAlumnos();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo reactivar: ' + err.message;
      showToast('No se pudo reactivar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Baja y reactivación (Fase 17) ---------------- */

/* Dar de baja al alumno de la fila i: DESACTIVACIÓN, no borrado.
   Pide confirmación explicando que deja de aparecer en las listas
   pero su historia se conserva y se puede reactivar. */
function aluDarBaja_(i) {
  var a = aluAlumnos_[Number(i)];
  if (!a) return;
  var nombreCompleto = a.apellidos + ' ' + a.nombre;
  showToast('¿Dar de baja a ' + escaparHtml(nombreCompleto) + ' (' + escaparHtml(a.nivel + ' ' + a.grado)
    + ')? Dejará de aparecer en las listas de Alumnos, Asistencia, Calificaciones y Reportes, '
    + 'pero su historia (calificaciones, asistencia y observaciones) se conserva y se puede reactivar.', 'info', [
    {
      texto: 'Sí, dar de baja', clase: 'btn-primary',
      alClic: function() {
        apiFetch('alumnos', {
          method: 'POST', params: { accion: 'dar_baja' },
          body: { id: a.id }
        })
          .then(function(res) {
            var b = res.alumno || a;
            showToast('Alumno dado de baja: ' + escaparHtml(b.apellidos + ' ' + b.nombre)
              + ' (' + escaparHtml(b.nivel + ' ' + b.grado) + '). Su historia se conserva.', 'exito');
            cargarAlumnos();
          })
          .catch(function(err) {
            showToast('No se pudo dar de baja: ' + escaparHtml(err.message), 'error');
          });
      }
    },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* Reactivar al alumno de la fila i (solo visible con «Mostrar dados
   de baja»). Vuelve a aparecer en todas las listas. No pide
   confirmación: reactivar es reversible (se puede dar de baja otra
   vez) y no borra ni cambia nada. */
function aluReactivar_(i) {
  var a = aluAlumnos_[Number(i)];
  if (!a) return;
  apiFetch('alumnos', {
    method: 'POST', params: { accion: 'reactivar' },
    body: { id: a.id }
  })
    .then(function(res) {
      var b = res.alumno || a;
      showToast('Alumno reactivado: ' + escaparHtml(b.apellidos + ' ' + b.nombre)
        + ' (' + escaparHtml(b.nivel + ' ' + b.grado) + '). Ya aparece en las listas.', 'exito');
      cargarAlumnos();
    })
    .catch(function(err) {
      showToast('No se pudo reactivar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Cambio de grupo (Fase 16) ---------------- */

function aluCambiarGrupoAbrir_(i) {
  var a = aluAlumnos_[Number(i)];
  if (!a) return;
  aluCambiarId_ = a.id;
  aluCambiarNombre_ = a.nombre;
  aluCambiarApellidos_ = a.apellidos;
  var zona = document.getElementById('alu-cambiar');
  var nom = document.getElementById('alu-c-nombre');
  var actual = document.getElementById('alu-c-grupo-actual');
  var estado = document.getElementById('alu-c-estado');
  if (nom) nom.textContent = a.apellidos + ' ' + a.nombre;
  if (actual) actual.textContent = a.nivel + ' ' + a.grado;
  if (estado) estado.textContent = '';
  var selNivel = document.getElementById('alu-c-nivel');
  if (selNivel) selNivel.value = a.nivel;
  if (zona) zona.style.display = '';
  aluCargarGrados_(a.nivel, 'alu-c-grado', 'alu-c-grado-otro', a.grado);
  if (zona && zona.scrollIntoView) zona.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function aluCambiarNivel_() {
  var selNivel = document.getElementById('alu-c-nivel');
  aluCargarGrados_(selNivel ? selNivel.value : '', 'alu-c-grado', 'alu-c-grado-otro', '');
}

function aluCambiarGrado_() {
  aluGradoOtro_('alu-c-grado', 'alu-c-grado-otro');
}

function aluCambiarGrupoCancelar() {
  var zona = document.getElementById('alu-cambiar');
  var estado = document.getElementById('alu-c-estado');
  if (zona) zona.style.display = 'none';
  if (estado) estado.textContent = '';
  aluCambiarId_ = null;
  aluCambiarNombre_ = '';
  aluCambiarApellidos_ = '';
}

function aluCambiarGrupoGuardar(boton) {
  var estado = document.getElementById('alu-c-estado');
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  if (!aluCambiarId_) {
    error('Elige primero un alumno con el botón «Cambiar grupo».');
    return;
  }
  var selNivel = document.getElementById('alu-c-nivel');
  var nivel = selNivel ? selNivel.value : '';
  var grado = aluLeerGrado_('alu-c-grado', 'alu-c-grado-otro');
  if (!nivel || !grado) {
    error('Faltan datos: elige el nivel y el grado nuevos.');
    return;
  }
  var a = null;
  aluAlumnos_.forEach(function(x) { if (x.id === aluCambiarId_) a = x; });
  if (!a) {
    error('Ese alumno ya no está en la lista. Recarga e inténtalo de nuevo.');
    return;
  }
  if (nivel === a.nivel && grado === a.grado) {
    error('El alumno ya está en ese nivel y grado.');
    return;
  }
  var nombreCompleto = a.apellidos + ' ' + a.nombre;
  showToast('¿Cambiar a ' + escaparHtml(nombreCompleto) + ' de ' + escaparHtml(a.nivel + ' ' + a.grado)
    + ' a ' + escaparHtml(nivel + ' ' + grado) + '? Se moverá también su historia completa: '
    + 'sus calificaciones, su asistencia y sus observaciones pasan al grupo nuevo.', 'info', [
    {
      texto: 'Sí, cambiar grupo', clase: 'btn-primary',
      alClic: function() {
        if (estado) estado.textContent = 'Cambiando de grupo…';
        apiFetch('alumnos', {
          method: 'POST', params: { accion: 'cambiar_grupo' },
          body: { id: aluCambiarId_, nombre: aluCambiarNombre_, apellidos: aluCambiarApellidos_, nivel: nivel, grado: grado },
          boton: boton || null
        })
          .then(function(res) {
            var m = res.movidos || { calificaciones: 0, asistencia: 0, observaciones: 0 };
            var msg = 'Grupo cambiado: ' + nombreCompleto + ' ahora está en ' + nivel + ' ' + grado
              + '. Historia movida: ' + m.calificaciones + ' calificaciones, '
              + m.asistencia + ' asistencias, ' + m.observaciones + ' observaciones.';
            if (estado) estado.textContent = msg;
            showToast(escaparHtml(msg), 'exito');
            aluCambiarGrupoCancelar();
            cargarAlumnos();
          })
          .catch(function(err) {
            error('No se pudo cambiar el grupo: ' + err.message);
          });
      }
    },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* ---------------- Edición de nombre y apellidos (Fase 40) ---------------- */

/* Abre el panel de edición del alumno de la fila i (índice original
   en aluAlumnos_) con nombre y apellidos precargados, como el panel
   de «Cambiar grupo». Sirve para corregir p. ej. al alumno importado
   de Classroom con todo el nombre en el campo de nombres y apellidos
   vacíos. */
function aluEditarAbrir_(i) {
  var a = aluAlumnos_[Number(i)];
  if (!a) return;
  aluEditarId_ = a.id;
  var zona = document.getElementById('alu-editar');
  var actual = document.getElementById('alu-e-actual');
  var grupo = document.getElementById('alu-e-grupo');
  var estado = document.getElementById('alu-e-estado');
  var nombre = document.getElementById('alu-e-nombre');
  var apellidos = document.getElementById('alu-e-apellidos');
  if (actual) actual.textContent = (a.apellidos ? a.apellidos + ' ' : '') + a.nombre;
  if (grupo) grupo.textContent = a.nivel + ' ' + a.grado;
  if (estado) estado.textContent = '';
  if (nombre) nombre.value = a.nombre || '';
  if (apellidos) apellidos.value = a.apellidos || '';
  if (zona) zona.style.display = '';
  if (zona && zona.scrollIntoView) zona.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  if (nombre) nombre.focus();
}

function aluEditarCancelar_() {
  var zona = document.getElementById('alu-editar');
  var estado = document.getElementById('alu-e-estado');
  if (zona) zona.style.display = 'none';
  if (estado) estado.textContent = '';
  aluEditarId_ = null;
}

/* Guarda el nombre y los apellidos corregidos. El servidor valida
   (no vacíos, sin duplicado en el grupo) y actualiza también la
   historia por nombre en una transacción. Si hay error (duplicado,
   vacío), NO se borra lo tecleado. Al guardar bien se refresca la
   lista (el buscador conserva su texto) y se confirma con el nombre
   corregido. */
function aluEditarGuardar_(boton) {
  var estado = document.getElementById('alu-e-estado');
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  if (!aluEditarId_) {
    error('Elige primero un alumno con el botón «Editar».');
    return;
  }
  var campoNombre = document.getElementById('alu-e-nombre');
  var campoApellidos = document.getElementById('alu-e-apellidos');
  var nombre = campoNombre ? campoNombre.value.trim() : '';
  var apellidos = campoApellidos ? campoApellidos.value.trim() : '';
  if (!nombre || !apellidos) {
    error('Faltan datos: escribe el nombre y los apellidos.');
    return;
  }
  if (estado) estado.textContent = 'Guardando cambios…';
  apiFetch('alumnos', {
    method: 'POST', params: { accion: 'editar' },
    body: { id: aluEditarId_, nombre: nombre, apellidos: apellidos },
    boton: boton || null
  })
    .then(function(res) {
      var a = res.alumno || { nombre: nombre, apellidos: apellidos };
      var m = res.actualizados || { calificaciones: 0, asistencia: 0, observaciones: 0 };
      var msg = 'Alumno corregido: ' + a.apellidos + ' ' + a.nombre
        + ' (' + a.nivel + ' ' + a.grado + '). Historia actualizada: '
        + m.calificaciones + ' calificaciones, ' + m.asistencia
        + ' asistencias, ' + m.observaciones + ' observaciones.';
      showToast(escaparHtml(msg), 'exito');
      aluEditarCancelar_();
      cargarAlumnos();
    })
    .catch(function(err) {
      /* Duplicado u otro error: lo tecleado se queda en el panel. */
      error('No se pudo editar: ' + err.message);
    });
}

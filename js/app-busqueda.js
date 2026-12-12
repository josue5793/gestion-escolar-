/* ==========================================================================
   app-busqueda.js — Búsqueda rápida de alumnos (Ctrl+K), Gestión Escolar
   V 3.1 (Fase 31).

   El campo vive en la barra superior y busca en el roster activo
   (api/alumnos.php, acción `listar`, que ya existe): por nombre,
   apellidos, nivel o grado, sin importar mayúsculas ni acentos
   («lopez» encuentra «López»). Elegir un resultado abre el reporte
   de ese alumno en la vista Reportes (repVerReporteDe_, el mismo que
   usa el botón «Reporte de alumno» de la vista Alumnos); si esa
   función no está, se abre la vista Alumnos. La lista se pide una
   sola vez por sesión y se reutiliza para el KPI de grupos activos
   de Inicio (busquedaAlumnosCargar_).
   ========================================================================== */

var busquedaAlumnosCache_ = null;   /* roster activo (api/alumnos.php listar) */
var busquedaAlumnosPromesa_ = null;
var busquedaAbierta_ = false;

/* Pide el roster activo una sola vez y lo guarda. */
function busquedaAlumnosCargar_() {
  if (busquedaAlumnosCache_) {
    return Promise.resolve({ ok: true, total: busquedaAlumnosCache_.length, alumnos: busquedaAlumnosCache_ });
  }
  if (busquedaAlumnosPromesa_) return busquedaAlumnosPromesa_;
  busquedaAlumnosPromesa_ = apiFetch('alumnos', { params: { accion: 'listar' } })
    .then(function(res) {
      busquedaAlumnosCache_ = res.alumnos || [];
      return res;
    })
    .catch(function(err) { busquedaAlumnosPromesa_ = null; throw err; });
  return busquedaAlumnosPromesa_;
}

/* Minúsculas sin acentos, para que «lopez» encuentre «López». */
function busquedaNormalizar_(t) {
  return String(t == null ? '' : t).toLowerCase()
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

/* Filtra el roster por nombre, apellidos, nivel o grado (máx. 8
   resultados; todas las palabras de la búsqueda deben aparecer). */
function busquedaFiltrar_(q) {
  var nq = busquedaNormalizar_(q).trim();
  if (!nq || !busquedaAlumnosCache_) return [];
  var palabras = nq.split(/\s+/);
  var out = [];
  for (var i = 0; i < busquedaAlumnosCache_.length && out.length < 8; i++) {
    var a = busquedaAlumnosCache_[i];
    var texto = busquedaNormalizar_((a.nombre || '') + ' ' + (a.apellidos || '') + ' ' + (a.nivel || '') + ' ' + (a.grado || ''));
    var ok = true;
    for (var j = 0; j < palabras.length; j++) {
      if (texto.indexOf(palabras[j]) === -1) { ok = false; break; }
    }
    if (ok) out.push(a);
  }
  return out;
}

function busquedaOcultar_() {
  var lista = document.getElementById('busqueda-resultados');
  if (lista) lista.hidden = true;
  busquedaAbierta_ = false;
}

/* Dibuja los resultados; elegir uno abre su reporte. */
function busquedaMostrar_(resultados) {
  var lista = document.getElementById('busqueda-resultados');
  if (!lista) return;
  if (!resultados.length) {
    lista.innerHTML = '<p class="busqueda-vacio">Sin coincidencias.</p>';
    lista.hidden = false;
    busquedaAbierta_ = true;
    return;
  }
  var html = '';
  resultados.forEach(function(a) {
    html += '<button type="button" class="busqueda-item">'
      + '<span class="busqueda-item-nombre">' + escaparHtml((a.apellidos || '') + ' ' + (a.nombre || '')) + '</span>'
      + '<span class="busqueda-item-grupo">' + escaparHtml((a.nivel || '') + ' ' + (a.grado || '')) + '</span>'
      + '</button>';
  });
  lista.innerHTML = html;
  lista.hidden = false;
  busquedaAbierta_ = true;
  /* Los botones se crean por innerHTML: se enlazan aquí (sin onclick
     en línea, porque el orden cambia con cada búsqueda). */
  var botones = lista.querySelectorAll('.busqueda-item');
  for (var k = 0; k < botones.length; k++) {
    (function(btn, a) {
      btn.addEventListener('click', function() {
        busquedaOcultar_();
        var input = document.getElementById('busqueda-rapida');
        if (input) input.value = '';
        if (typeof repVerReporteDe_ === 'function') {
          repVerReporteDe_(a.nivel, a.grado, a.nombre, a.apellidos);
        } else if (typeof mostrarVista === 'function') {
          mostrarVista('alumnos');
        }
      });
    })(botones[k], resultados[k]);
  }
}

function busquedaBuscar_() {
  var input = document.getElementById('busqueda-rapida');
  if (!input) return;
  var q = input.value || '';
  if (!q.trim()) { busquedaOcultar_(); return; }
  busquedaAlumnosCargar_()
    .then(function() { busquedaMostrar_(busquedaFiltrar_(q)); })
    .catch(function() {
      var lista = document.getElementById('busqueda-resultados');
      if (lista) {
        lista.innerHTML = '<p class="busqueda-vacio">No se pudo cargar el roster.</p>';
        lista.hidden = false;
        busquedaAbierta_ = true;
      }
    });
}

/* Cablea el buscador de la barra superior (se llama al entrar a la
   app, en mostrarApp_). Ctrl+K (o Cmd+K) enfoca el campo; Esc cierra
   los resultados; Enter abre el primer resultado. */
function busquedaInit_() {
  var input = document.getElementById('busqueda-rapida');
  if (!input || input.getAttribute('data-busqueda-lista')) return;
  input.setAttribute('data-busqueda-lista', '1');
  input.addEventListener('input', busquedaBuscar_);
  input.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') { busquedaOcultar_(); input.blur(); }
    if (e.key === 'Enter') {
      var lista = document.getElementById('busqueda-resultados');
      var primero = lista ? lista.querySelector('.busqueda-item') : null;
      if (primero) primero.click();
    }
  });
  input.addEventListener('focus', function() { if (input.value.trim()) busquedaBuscar_(); });
  document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
      var campo = document.getElementById('busqueda-rapida');
      if (!campo) return;
      e.preventDefault();
      campo.focus();
      campo.select();
    }
  });
  document.addEventListener('click', function(e) {
    var cont = input.parentNode;
    if (cont && !cont.contains(e.target)) busquedaOcultar_();
  });
}

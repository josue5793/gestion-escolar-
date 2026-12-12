/* ==========================================================================
   app-administrar-alumnos.js — Vista «Administrar alumnos», Gestión Escolar
   V 3.1 (Fase 23; antes en js/app-configuracion.js, Fase 21)

   Panel del maestro para las cuentas de los alumnos: aprobar o
   rechazar registros pendientes, crear cuentas directas (niños sin
   correo), EDITAR el correo y el usuario de una cuenta (Fase 22),
   restaurar contraseñas, desactivar cuentas y ELIMINAR cuentas (Fase
   22: solo el acceso; el alumno sigue en el roster con su historia
   y puede registrarse de nuevo). Lo usa CUALQUIER maestro con sesión
   (exigir_login() en el servidor, sin master); la vista no se oculta
   para josuehl2, a diferencia de «Usuarios» y «Base de datos» en
   Configuración.
   La contraseña nunca se muestra ni se guarda en claro: viaja del
   formulario al endpoint por la sesión ya autenticada y se guarda
   como hash SHA-256, igual que en el login. Al restaurar, el frente
   muestra la contraseña nueva UNA SOLA VEZ (el servidor no la
   devuelve: el maestro ya la escribió o la generó aquí).

   La sesión del alumno se guarda por id de cuenta (alumno_id), así
   que editar el correo o el usuario NO saca a un alumno que ya entró:
   sigue dentro con sus datos nuevos.

   Fase 35: «Eliminar cuenta» va separada de las acciones normales;
   paginación en el cliente (25 por página) sobre la lista ya
   descargada (los pendientes siempre se ven arriba, fuera de la
   paginación).
   Fase 48: la vista pasa de tarjetas a tabla con filtros (pedido
   de Josué): foto, alumno, grupo, usuario, estado de cuenta,
   estado del alumno y las mismas acciones; alumnos sin cuenta en
   la misma tabla con «Crear cuenta»; orden por alumno o grupo.
   ========================================================================== */

/* ---------------- Entrada a la vista ---------------- */
function cargarAdministrarAlumnos() {
  cfgCargarCuentasAlumno_();
  cfgAluCargarFiltros_();
}

function cfgCargarCuentasAlumno_() {
  var pen = document.getElementById('cfg-alu-pendientes');
  var lista = document.getElementById('cfg-alu-lista');
  if (pen) pen.innerHTML = '<p class="desc">Cargando registros…</p>';
  if (lista) lista.innerHTML = '<p class="desc">Cargando cuentas…</p>';
  apiFetch('cuentas-alumno', { params: { accion: 'listar' } })
    .then(function(res) {
      cfgRenderCuentasAlumno_(res.pendientes || [], res.cuentas || [], res.sin_cuenta || []);
    })
    .catch(function(err) {
      if (pen) pen.innerHTML = '<p class="desc">No se pudieron cargar las cuentas: ' + escaparHtml(err.message) + '</p>';
      if (lista) lista.innerHTML = '';
    });
}

/* ---------------- Fase 48: tabla, orden y filtros ----------------
   Pedido de Josué (11 dic 2026): «Las tarjetas no son eficientes,
   necesitamos que sea una tabla con esas opciones, tambien que se
   pueda filtrar». Las cuentas (y los alumnos sin cuenta) se ven en
   una tabla: foto/iniciales, alumno, grupo, usuario, estado de
   cuenta, estado del alumno y acciones. TODAS las acciones de la
   tarjeta se conservan con la misma lógica y confirmaciones
   (aprobar/rechazar en pendientes; activar/desactivar, restaurar
   contraseña, editar correo/usuario, foto/quitar foto y eliminar
   cuenta en aprobadas; «Crear cuenta» en sin cuenta, que preselecciona
   el formulario de creación). Los formularios de restaurar/editar
   se despliegan en una fila bajo el alumno, con sus ids de siempre
   (cfg-alu-rest-<id> y cfg-alu-edit-<id>).
   Los filtros (buscador sin acentos, nivel, grado y estado) se
   combinan (AND) en el cliente sobre la lista ya cargada, con
   contador de resultados; la paginación de 25 se respeta. El
   filtro de estado fusiona el antiguo select «Cuenta»
   (cfg-alu-filtro-activa, retirado) en cfg-alu-filtro-estado:
   pendiente, activa, desactivada, baja (alumno dado de baja) y
   sin-cuenta. Orden por alumno o por grupo con clic en el
   encabezado (asc/desc); por defecto grupo (nivel, grado, nombre),
   como antes. Los pendientes mantienen su sección arriba, también
   en tabla. */
var cfgAluDatos_ = { pendientes: [], cuentas: [], sinCuenta: [] };

/* Fase 35: paginación en el cliente (25 cuentas por página) sobre la
   lista ya descargada; los pendientes de aprobación siempre se ven
   arriba, fuera de la paginación. Los filtros y la carga vuelven a
   la página 1. */
var CFG_ALU_POR_PAGINA = 25;
var cfgAluPagina_ = 1;

/* Fase 48: orden de la tabla. campo: 'grupo' (nivel, grado, nombre)
   o 'nombre'; dir: 1 ascendente, -1 descendente. */
var cfgAluOrden_ = { campo: 'grupo', dir: 1 };

/* Orden de los niveles: el orden escolar, no el alfabético. */
var CFG_ALU_ORDEN_NIVEL_ = { 'Preescolar': 0, 'Primaria': 1, 'Secundaria': 2, 'Bachillerato': 3 };

function cfgAluNormalizar_(s) {
  return (s || '').toLowerCase()
    .replace(/[áàä]/g, 'a').replace(/[éèë]/g, 'e').replace(/[íìï]/g, 'i')
    .replace(/[óòö]/g, 'o').replace(/[úùü]/g, 'u').replace(/ñ/g, 'n');
}

/* Orden natural de grado: primero el número inicial (1°, 2°, 3° A),
   luego el resto del texto. */
function cfgAluClaveGrado_(grado) {
  var g = (grado || '').trim();
  var m = /^(\d+)/.exec(g);
  var num = m ? parseInt(m[1], 10) : 999;
  return [num, cfgAluNormalizar_(g)];
}
function cfgAluCompararGrado_(a, b) {
  var ka = cfgAluClaveGrado_(a), kb = cfgAluClaveGrado_(b);
  if (ka[0] !== kb[0]) return ka[0] - kb[0];
  return ka[1] < kb[1] ? -1 : (ka[1] > kb[1] ? 1 : 0);
}
function cfgAluCompararNivel_(a, b) {
  var oa = CFG_ALU_ORDEN_NIVEL_[a], ob = CFG_ALU_ORDEN_NIVEL_[b];
  if (oa === undefined) oa = 4;
  if (ob === undefined) ob = 4;
  if (oa !== ob) return oa - ob;
  var na = cfgAluNormalizar_(a), nb = cfgAluNormalizar_(b);
  return na < nb ? -1 : (na > nb ? 1 : 0);
}
function cfgAluCompararCuenta_(a, b) {
  var n = cfgAluCompararNivel_(a.nivel, b.nivel);
  if (n) return n;
  var g = cfgAluCompararGrado_(a.grado, b.grado);
  if (g) return g;
  var na = cfgAluNormalizar_(a.nombre), nb = cfgAluNormalizar_(b.nombre);
  return na < nb ? -1 : (na > nb ? 1 : 0);
}
/* Fase 48: comparador según el orden elegido en el encabezado. */
function cfgAluCompararOrden_(a, b) {
  var r;
  if (cfgAluOrden_.campo === 'nombre') {
    var na = cfgAluNormalizar_(a.nombre), nb = cfgAluNormalizar_(b.nombre);
    r = na < nb ? -1 : (na > nb ? 1 : 0);
    if (!r) r = cfgAluCompararCuenta_(a, b);
  } else {
    r = cfgAluCompararCuenta_(a, b);
  }
  return r * cfgAluOrden_.dir;
}
/* Clic en el encabezado Alumno/Grupo: mismo campo alterna asc/desc;
   campo nuevo empieza ascendente. Vuelve a la página 1. */
function cfgAluOrdenarPor_(campo) {
  if (cfgAluOrden_.campo === campo) {
    cfgAluOrden_.dir = -cfgAluOrden_.dir;
  } else {
    cfgAluOrden_ = { campo: campo, dir: 1 };
  }
  cfgAluPagina_ = 1;
  cfgAluAplicarFiltros_();
}

function cfgAluLeeFiltros_() {
  function val(id) {
    var el = document.getElementById(id);
    return el ? (el.value || '').trim() : '';
  }
  return {
    nivel: val('cfg-alu-filtro-nivel'),
    grado: val('cfg-alu-filtro-grado'),
    estado: val('cfg-alu-filtro-estado'),
    texto: cfgAluNormalizar_(val('cfg-alu-filtro-texto'))
  };
}

/* Fase 48: categoría de estado de una fila para el filtro. Prioridad:
   pendiente > sin-cuenta > baja > activa/desactivada. */
function cfgAluCategoria_(c) {
  if (c.estado === 'pendiente') return 'pendiente';
  if (c.estado === 'sin-cuenta') return 'sin-cuenta';
  if (!c.alumno_activo) return 'baja';
  return c.activo ? 'activa' : 'desactivada';
}

function cfgAluPasaFiltros_(c, f) {
  if (f.nivel && c.nivel !== f.nivel) return false;
  if (f.grado && c.grado !== f.grado) return false;
  if (f.estado && cfgAluCategoria_(c) !== f.estado) return false;
  if (f.texto) {
    var hay = cfgAluNormalizar_(c.nombre + ' ' + (c.correo || '') + ' ' + (c.usuario || ''));
    if (hay.indexOf(f.texto) === -1) return false;
  }
  return true;
}

function cfgAluIniciales_(nombre) {
  var partes = String(nombre || '').split(/\s+/).filter(function(p) { return p !== ''; });
  var ini = '';
  if (partes.length) ini += partes[0].charAt(0);
  if (partes.length > 1) ini += partes[1].charAt(0);
  return ini.toUpperCase() || '?';
}

/* Fase 48: una fila de la tabla por cuenta (o alumno sin cuenta).
   Las acciones y sus llamadas son exactamente las de la tarjeta;
   «Eliminar cuenta» sigue separada visualmente (botón de peligro al
   final de la celda de acciones). Los formularios ocultos de
   restaurar y editar van en una fila desplegable bajo el alumno,
   con los ids de siempre. */
function cfgAluFilaCuenta_(c, esPendiente) {
  var sinCuenta = c.estado === 'sin-cuenta';
  var ini = cfgAluIniciales_(c.nombre);
  var fotoHtml = c.foto
    ? '<img class="alu-tabla-foto" src="' + escaparHtml(c.foto) + '" alt="Foto de ' + escaparHtml(c.nombre) + '" onerror="cfgAluFotoError_(this,\'' + escaparHtml(ini) + '\')">'
    : '<span class="alu-tabla-foto alu-companero-avatar" aria-hidden="true">' + escaparHtml(ini) + '</span>';
  var estadoCuenta, estadoClase;
  if (esPendiente) { estadoCuenta = 'Pendiente'; estadoClase = 'alu-estado-pendiente'; }
  else if (sinCuenta) { estadoCuenta = 'Sin cuenta'; estadoClase = 'alu-estado-inactiva'; }
  else if (c.activo) { estadoCuenta = 'Activa'; estadoClase = 'alu-estado-activa'; }
  else { estadoCuenta = 'Desactivada'; estadoClase = 'alu-estado-inactiva'; }
  var estadoAlumno = c.alumno_activo ? 'Activo' : 'Dado de baja';
  var alumnoClase = c.alumno_activo ? 'alu-estado-activa' : 'alu-estado-baja';
  var grupo = escaparHtml(c.nivel) + ' · ' + escaparHtml(c.grado);
  var h = '<tr' + (esPendiente ? ' class="alu-fila-pendiente"' : '') + '>'
    + '<td class="alu-tabla-foto-celda">' + fotoHtml + '</td>'
    + '<td class="alu-tabla-alumno"><span class="alu-tabla-nombre">' + escaparHtml(c.nombre) + '</span>'
    + (c.correo ? '<span class="alu-tabla-sub">' + escaparHtml(c.correo) + '</span>' : '')
    + '<span class="alu-tabla-sub alu-tabla-sub-movil">' + grupo + (c.usuario ? ' · ' + escaparHtml(c.usuario) : '') + '</span></td>'
    + '<td class="alu-tabla-grupo">' + grupo + '</td>'
    + '<td class="alu-tabla-usuario">' + (c.usuario ? escaparHtml(c.usuario) : '—') + '</td>'
    + '<td><span class="alu-estado ' + estadoClase + '">' + estadoCuenta + '</span></td>'
    + '<td class="alu-tabla-estado-alumno"><span class="alu-estado ' + alumnoClase + '">' + estadoAlumno + '</span></td>'
    + '<td class="alu-tabla-acciones"><div class="alu-acciones">';
  if (sinCuenta) {
    h += '<button type="button" class="btn-accent" onclick="cfgAluCrearPara_(\''
      + escaparHtml(c.nivel).replace(/'/g, "\\'") + '\',\'' + escaparHtml(c.grado).replace(/'/g, "\\'")
      + '\',' + Number(c.alumno_id) + ')">Crear cuenta</button>';
  } else {
    /* Fase 28: subirle la foto (JPG o PNG, máximo 2 MB) y quitarla si
       ya tiene. El input va oculto y la etiqueta hace de botón. */
    var fotoBtns = '<label class="btn-accent alu-foto-label" for="cfg-alu-foto-input-' + Number(c.id) + '">Foto</label>'
      + '<input type="file" id="cfg-alu-foto-input-' + Number(c.id) + '" class="alu-arch-input" accept="image/png,image/jpeg" onchange="cfgAluFotoElegir_(' + Number(c.id) + ',this)">'
      + (c.foto ? ' <button type="button" class="btn-accent" onclick="cfgAluQuitarFoto_(' + Number(c.id) + ',this)">Quitar foto</button>' : '');
    if (esPendiente) {
      h += '<button type="button" class="btn-accent" onclick="cfgAprobarCuenta_(' + Number(c.id) + ',this)">Aprobar</button> '
        + '<button type="button" class="btn-eliminar-usuario" onclick="cfgRechazarCuenta_(' + Number(c.id) + ',this)">Rechazar</button> '
        + fotoBtns;
    } else {
      h += '<button type="button" class="btn-accent" onclick="cfgCambiarEstadoCuenta_(' + Number(c.id) + ',' + (c.activo ? '0' : '1') + ',this)">'
        + (c.activo ? 'Desactivar' : 'Activar') + '</button> '
        + '<button type="button" class="btn-accent" onclick="cfgMostrarRestaurar_(' + Number(c.id) + ')">Restaurar contraseña</button> '
        + '<button type="button" class="btn-accent" onclick="cfgMostrarEditarCuenta_(' + Number(c.id) + ')">Editar</button> '
        + fotoBtns + ' '
        + '<button type="button" class="btn-eliminar-usuario alu-tabla-eliminar" onclick="cfgEliminarCuenta_(' + Number(c.id) + ',this)">Eliminar cuenta</button>';
    }
  }
  h += '</div></td></tr>';
  if (!esPendiente && !sinCuenta) {
    h += '<tr id="cfg-alu-rest-' + Number(c.id) + '" class="alu-tabla-detalle" style="display:none;"><td colspan="7">'
      + '<div class="alu-filtros"><div class="alu-campo"><label>Nueva contraseña (mínimo 6 caracteres)</label>'
      + '<input type="text" id="cfg-alu-rest-nueva-' + Number(c.id) + '" autocomplete="new-password"></div>'
      + '<div class="alu-campo"><label>Confirmar contraseña</label>'
      + '<input type="text" id="cfg-alu-rest-conf-' + Number(c.id) + '" autocomplete="new-password"></div>'
      + '<button type="button" class="btn-primary" onclick="cfgAluGenerarRestaurar_(' + Number(c.id) + ')">Generar</button> '
      + '<button type="button" class="btn-primary" onclick="cfgGuardarRestaurar_(' + Number(c.id) + ',this)">Guardar nueva contraseña</button> '
      + '<button type="button" class="btn-accent" onclick="cfgMostrarRestaurar_(' + Number(c.id) + ')">Cancelar</button>'
      + '</div><div id="cfg-alu-rest-estado-' + Number(c.id) + '" class="estado-msg"></div>'
      + '</td></tr>'
      + '<tr id="cfg-alu-edit-' + Number(c.id) + '" class="alu-tabla-detalle" style="display:none;"><td colspan="7">'
      + '<div class="alu-filtros"><div class="alu-campo"><label>Correo</label>'
      + '<input type="text" id="cfg-alu-edit-correo-' + Number(c.id) + '" value="' + escaparHtml(c.correo || '').replace(/"/g, '&quot;') + '" autocomplete="off"></div>'
      + '<div class="alu-campo"><label>Usuario</label>'
      + '<input type="text" id="cfg-alu-edit-usuario-' + Number(c.id) + '" value="' + escaparHtml(c.usuario || '').replace(/"/g, '&quot;') + '" autocomplete="off"></div>'
      + '<button type="button" class="btn-primary" onclick="cfgGuardarEditarCuenta_(' + Number(c.id) + ',this)">Guardar cambios</button> '
      + '<button type="button" class="btn-accent" onclick="cfgMostrarEditarCuenta_(' + Number(c.id) + ')">Cancelar</button>'
      + '</div><p class="desc">Vacía uno para quitarlo; al menos uno debe quedar para que el alumno pueda entrar. No cambia el alumno, la contraseña ni el estado.</p>'
      + '<div id="cfg-alu-edit-estado-' + Number(c.id) + '" class="estado-msg"></div>'
      + '</td></tr>';
  }
  return h;
}

/* Nombre anterior (Fase 23): se conserva como alias para no romper
   ninguna llamada; ahora genera la fila de la tabla. */
function cfgAluTarjetaCuenta_(c, esPendiente) {
  return cfgAluFilaCuenta_(c, esPendiente);
}

/* Fase 48: encabezado de la tabla con orden por Alumno y Grupo. */
function cfgAluTablaHtml_(filasHtml) {
  function flecha(campo) {
    if (cfgAluOrden_.campo !== campo) return '';
    return cfgAluOrden_.dir === 1 ? ' ▲' : ' ▼';
  }
  return '<div class="alu-tabla-envoltura"><table class="alu-tabla"><thead><tr>'
    + '<th class="alu-tabla-foto-celda" aria-label="Foto"></th>'
    + '<th><button type="button" class="alu-tabla-orden" onclick="cfgAluOrdenarPor_(\'nombre\')">Alumno' + flecha('nombre') + '</button></th>'
    + '<th class="alu-tabla-grupo"><button type="button" class="alu-tabla-orden" onclick="cfgAluOrdenarPor_(\'grupo\')">Grupo' + flecha('grupo') + '</button></th>'
    + '<th class="alu-tabla-usuario">Usuario</th>'
    + '<th>Estado de cuenta</th>'
    + '<th class="alu-tabla-estado-alumno">Estado del alumno</th>'
    + '<th>Acciones</th>'
    + '</tr></thead><tbody>' + filasHtml + '</tbody></table></div>';
}

/* Fase 48: «Crear cuenta» en una fila sin cuenta preselecciona el
   formulario de creación (nivel → grado → alumno) y desplaza hasta
   él. Reutiliza la cascada existente (candidatos). */
function cfgAluCrearPara_(nivel, grado, alumnoId) {
  var selNivel = document.getElementById('cfg-alu-nuevo-nivel');
  var selGrado = document.getElementById('cfg-alu-nuevo-grado');
  var selNombre = document.getElementById('cfg-alu-nuevo-nombre');
  if (!selNivel || !selGrado || !selNombre) return;
  selNivel.value = nivel;
  cfgAluAlCambiarNivel();
  var intentos = 0;
  var espera = setInterval(function() {
    intentos++;
    var gradoListo = false;
    for (var i = 0; i < selGrado.options.length; i++) {
      if (selGrado.options[i].value === grado) gradoListo = true;
    }
    if (gradoListo) {
      clearInterval(espera);
      selGrado.value = grado;
      cfgAluAlCambiarGrado();
      var intentos2 = 0;
      var espera2 = setInterval(function() {
        intentos2++;
        var listo = false;
        for (var j = 0; j < selNombre.options.length; j++) {
          if (selNombre.options[j].value === String(alumnoId)) listo = true;
        }
        if (listo || intentos2 > 40) {
          clearInterval(espera2);
          if (listo) selNombre.value = String(alumnoId);
          var usuario = document.getElementById('cfg-alu-nuevo-usuario');
          if (usuario) { usuario.scrollIntoView({ block: 'center' }); usuario.focus(); }
        }
      }, 150);
    } else if (intentos > 40) {
      clearInterval(espera);
    }
  }, 150);
}

function cfgRenderCuentasAlumno_(pendientes, cuentas, sinCuenta) {
  cfgAluDatos_ = { pendientes: pendientes || [], cuentas: cuentas || [], sinCuenta: sinCuenta || [] };
  cfgAluPagina_ = 1;
  cfgAluAplicarFiltros_();
}

function cfgAluAplicarFiltros_() {
  var pen = document.getElementById('cfg-alu-pendientes');
  var lista = document.getElementById('cfg-alu-lista');
  var f = cfgAluLeeFiltros_();
  var hayFiltros = !!(f.nivel || f.grado || f.estado || f.texto);
  var pendientes = cfgAluDatos_.pendientes.filter(function(c) { return cfgAluPasaFiltros_(c, f); });
  /* Fase 48: la tabla principal mezcla cuentas aprobadas y alumnos
     sin cuenta; el filtro de estado separa cuando se pide. */
  var cuentas = cfgAluDatos_.cuentas.concat(cfgAluDatos_.sinCuenta)
    .filter(function(c) { return cfgAluPasaFiltros_(c, f); });
  pendientes.sort(cfgAluCompararOrden_);
  cuentas.sort(cfgAluCompararOrden_);
  if (pen) {
    if (!cfgAluDatos_.pendientes.length) {
      pen.innerHTML = '<p class="desc">No hay registros pendientes.</p>';
    } else if (!pendientes.length) {
      pen.innerHTML = '';
    } else {
      var h = '<p class="desc alu-tabla-conteo">' + pendientes.length + ' registro(s) pendiente(s).</p>'
        + cfgAluTablaHtml_(pendientes.map(function(c) { return cfgAluFilaCuenta_(c, true); }).join(''))
        + '<p class="desc">Al aprobar, el alumno ya puede entrar a su panel. Al rechazar, el registro se borra y el alumno puede registrarse de nuevo.</p>';
      pen.innerHTML = h;
    }
  }
  if (lista) {
    if (!cuentas.length) {
      if (!pendientes.length && hayFiltros) {
        lista.innerHTML = '<p class="desc">No hay cuentas con esos filtros.</p>';
      } else if (!pendientes.length && !cfgAluDatos_.pendientes.length && !cfgAluDatos_.cuentas.length && !cfgAluDatos_.sinCuenta.length) {
        lista.innerHTML = '<p class="desc">No hay cuentas de alumnos todavía.</p>';
      } else if (pendientes.length) {
        lista.innerHTML = hayFiltros
          ? '<p class="desc">Ninguna cuenta aprobada con esos filtros.</p>'
          : '<p class="desc">Ninguna cuenta aprobada todavía.</p>';
      } else {
        lista.innerHTML = '';
      }
      return;
    }
    /* Fase 35: paginación en el cliente (25 por página) sobre las
       filas filtradas. Fase 48: sin títulos de grupo; el grupo es
       columna y el orden por grupo es el predeterminado. */
    var nPag = Math.max(1, Math.ceil(cuentas.length / CFG_ALU_POR_PAGINA));
    if (cfgAluPagina_ > nPag) cfgAluPagina_ = nPag;
    if (cfgAluPagina_ < 1) cfgAluPagina_ = 1;
    var inicio = (cfgAluPagina_ - 1) * CFG_ALU_POR_PAGINA;
    var fin = Math.min(cuentas.length, inicio + CFG_ALU_POR_PAGINA);
    var pagina = cuentas.slice(inicio, fin);
    var h2 = '<p class="desc alu-tabla-conteo">' + cuentas.length + ' resultado(s) con los filtros actuales.</p>'
      + cfgAluTablaHtml_(pagina.map(function(c) { return cfgAluFilaCuenta_(c, false); }).join(''))
      + '<p class="desc">Mostrando ' + (inicio + 1) + '–' + fin + ' de ' + cuentas.length + ' cuentas.</p>'
      + '<p class="desc">Una cuenta desactivada no puede entrar. Desactivar no borra nada: se puede volver a activar. «Eliminar cuenta» borra solo el acceso del alumno; el alumno seguirá en la lista con su historia y podrá registrarse de nuevo.</p>'
      + paginadorHtml_(cuentas.length, cfgAluPagina_, CFG_ALU_POR_PAGINA, 'cfgAluIrPagina_');
    lista.innerHTML = h2;
  }
}

/* Fase 35: cambia de página en Administrar alumnos (sin recargar). */
function cfgAluIrPagina_(n) {
  var cuentas = (cfgAluDatos_.cuentas || []).concat(cfgAluDatos_.sinCuenta || []).filter(function(c) { return cfgAluPasaFiltros_(c, cfgAluLeeFiltros_()); });
  var nPag = Math.max(1, Math.ceil(cuentas.length / CFG_ALU_POR_PAGINA));
  if (n < 1 || n > nPag || n === cfgAluPagina_) return;
  cfgAluPagina_ = n;
  cfgAluAplicarFiltros_();
  var lista = document.getElementById('cfg-alu-lista');
  if (lista && lista.scrollIntoView) lista.scrollIntoView({ block: 'start' });
}

/* Cambio de cualquier filtro (grado, estado, activa, búsqueda). */
function cfgAluFiltroCambio_() {
  cfgAluPagina_ = 1;
  cfgAluAplicarFiltros_();
}

/* Al cambiar el nivel del filtro, el grado se resetea a «Todos» y se
   cargan los grados de ese nivel (patrón Fase 16b, acción
   `candidatos`). El filtro se aplica de inmediato con el nivel nuevo. */
function cfgAluFiltroNivel_() {
  var selNivel = document.getElementById('cfg-alu-filtro-nivel');
  var selGrado = document.getElementById('cfg-alu-filtro-grado');
  if (selGrado) llenarSelect_('cfg-alu-filtro-grado', [], 'Todos los grados');
  cfgAluAplicarFiltros_();
  var nivel = selNivel ? selNivel.value : '';
  if (!nivel) return;
  if (selGrado) llenarSelect_('cfg-alu-filtro-grado', [], 'Cargando…');
  apiFetch('cuentas-alumno', { params: { accion: 'candidatos', nivel: nivel } })
    .then(function(res) {
      llenarSelect_('cfg-alu-filtro-grado', (res.filtros || {}).grados || [], 'Todos los grados');
    })
    .catch(function() {
      llenarSelect_('cfg-alu-filtro-grado', [], 'No se pudo cargar');
    });
}

/* Vuelve todos los filtros a «Todos» y la búsqueda vacía. */
function cfgAluLimpiarFiltros_() {
  var selNivel = document.getElementById('cfg-alu-filtro-nivel');
  var selGrado = document.getElementById('cfg-alu-filtro-grado');
  var selEstado = document.getElementById('cfg-alu-filtro-estado');
  var texto = document.getElementById('cfg-alu-filtro-texto');
  if (selNivel) selNivel.value = '';
  if (selGrado) llenarSelect_('cfg-alu-filtro-grado', [], 'Todos los grados');
  if (selEstado) selEstado.value = '';
  if (texto) texto.value = '';
  cfgAluAplicarFiltros_();
}

function cfgAprobarCuenta_(id, boton) {
  var estado = document.getElementById('cfg-alu-estado');
  if (estado) estado.textContent = 'Aprobando…';
  apiFetch('cuentas-alumno', {
    method: 'POST', params: { accion: 'aprobar' },
    body: { id: id }, boton: boton || null
  })
    .then(function() {
      if (estado) estado.textContent = 'Cuenta aprobada. El alumno ya puede entrar.';
      showToast('Cuenta aprobada. El alumno ya puede entrar.', 'exito');
      cfgCargarCuentasAlumno_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo aprobar: ' + err.message;
      showToast('No se pudo aprobar: ' + escaparHtml(err.message), 'error');
    });
}

function cfgRechazarCuenta_(id, boton) {
  var estado = document.getElementById('cfg-alu-estado');
  function ejecutar() {
    if (estado) estado.textContent = 'Rechazando…';
    apiFetch('cuentas-alumno', {
      method: 'POST', params: { accion: 'rechazar' },
      body: { id: id }, boton: boton || null
    })
      .then(function() {
        if (estado) estado.textContent = 'Registro rechazado y borrado. El alumno puede registrarse de nuevo.';
        showToast('Registro rechazado y borrado.', 'exito');
        cfgCargarCuentasAlumno_();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo rechazar: ' + err.message;
        showToast('No se pudo rechazar: ' + escaparHtml(err.message), 'error');
      });
  }
  showToast('¿Rechazar este registro? Se borra la solicitud y el alumno podrá registrarse de nuevo.', 'info', [
    { texto: 'Sí, rechazar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* Filtros del formulario de creación directa: nivel → grado →
   alumnos sin cuenta (acción `candidatos`). */
function cfgAluCargarFiltros_() {
  var selNivel = document.getElementById('cfg-alu-nuevo-nivel');
  var selGrado = document.getElementById('cfg-alu-nuevo-grado');
  var selNombre = document.getElementById('cfg-alu-nuevo-nombre');
  var selFiltroNivel = document.getElementById('cfg-alu-filtro-nivel');
  var selFiltroGrado = document.getElementById('cfg-alu-filtro-grado');
  if (selNivel && !selNivel.options.length) {
    llenarSelect_('cfg-alu-nuevo-nivel', [], 'Elige el nivel');
  }
  if (selGrado) llenarSelect_('cfg-alu-nuevo-grado', [], 'Elige el nivel primero');
  if (selNombre) llenarSelect_('cfg-alu-nuevo-nombre', [], 'Elige el nivel y el grado primero');
  /* Fase 23: el filtro de nivel usa los mismos niveles del roster;
     el de grado se llena al elegir el nivel. Al recargar no se pierde
     el nivel elegido (preservar: true). */
  if (selFiltroGrado && !selFiltroGrado.options.length) {
    llenarSelect_('cfg-alu-filtro-grado', [], 'Todos los grados');
  }
  apiFetch('cuentas-alumno', { params: { accion: 'candidatos' } })
    .then(function(res) {
      llenarSelect_('cfg-alu-nuevo-nivel', (res.filtros || {}).niveles || [], 'Elige el nivel');
      if (selFiltroNivel) {
        llenarSelect_('cfg-alu-filtro-nivel', (res.filtros || {}).niveles || [], 'Todos los niveles', { preservar: true });
      }
    })
    .catch(function() {});
}

function cfgAluAlCambiarNivel() {
  var selNivel = document.getElementById('cfg-alu-nuevo-nivel');
  var selNombre = document.getElementById('cfg-alu-nuevo-nombre');
  llenarSelect_('cfg-alu-nuevo-grado', [], 'Cargando…');
  if (selNombre) llenarSelect_('cfg-alu-nuevo-nombre', [], 'Elige el nivel y el grado primero');
  var nivel = selNivel ? selNivel.value : '';
  if (!nivel) {
    llenarSelect_('cfg-alu-nuevo-grado', [], 'Elige el nivel primero');
    return;
  }
  apiFetch('cuentas-alumno', { params: { accion: 'candidatos', nivel: nivel } })
    .then(function(res) {
      llenarSelect_('cfg-alu-nuevo-grado', (res.filtros || {}).grados || [], 'Elige el grado');
    })
    .catch(function() {
      llenarSelect_('cfg-alu-nuevo-grado', [], 'No se pudo cargar. Elige el nivel de nuevo.');
    });
}

function cfgAluAlCambiarGrado() {
  var selNivel = document.getElementById('cfg-alu-nuevo-nivel');
  var selGrado = document.getElementById('cfg-alu-nuevo-grado');
  var selNombre = document.getElementById('cfg-alu-nuevo-nombre');
  if (selNombre) llenarSelect_('cfg-alu-nuevo-nombre', [], 'Cargando…');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  if (!nivel || !grado) {
    if (selNombre) llenarSelect_('cfg-alu-nuevo-nombre', [], 'Elige el nivel y el grado primero');
    return;
  }
  apiFetch('cuentas-alumno', { params: { accion: 'candidatos', nivel: nivel, grado: grado } })
    .then(function(res) {
      var items = (res.alumnos || []).map(function(a) {
        return { value: String(a.id), text: a.apellidos + ' ' + a.nombre };
      });
      llenarSelect_('cfg-alu-nuevo-nombre', items, 'Elige al alumno');
      if (!items.length && selNombre) {
        llenarSelect_('cfg-alu-nuevo-nombre', [], 'Todos los alumnos de ese grupo ya tienen cuenta');
      }
    })
    .catch(function() {
      if (selNombre) llenarSelect_('cfg-alu-nuevo-nombre', [], 'No se pudo cargar. Elige el grado de nuevo.');
    });
}

/* Contraseña sencilla de 8 caracteres, sin caracteres que se confunden
   (0, O, 1, l). Solo genera el texto en el formulario: la contraseña
   se guarda como hash al pulsar «Crear cuenta» o «Guardar nueva». */
function cfgAluGenerarTexto_() {
  var letras = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
  var out = '';
  for (var i = 0; i < 8; i++) {
    out += letras.charAt(Math.floor(Math.random() * letras.length));
  }
  return out;
}

function cfgAluGenerarContrasena_() {
  var nueva = cfgAluGenerarTexto_();
  var c1 = document.getElementById('cfg-alu-nuevo-contrasena');
  var c2 = document.getElementById('cfg-alu-nuevo-confirmar');
  if (c1) c1.value = nueva;
  if (c2) c2.value = nueva;
  var estado = document.getElementById('cfg-alu-estado');
  if (estado) estado.textContent = 'Contraseña generada: ' + nueva + ' — anótala antes de crear la cuenta.';
}

function cfgCrearCuentaAlumno(boton) {
  var estado = document.getElementById('cfg-alu-estado');
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }
  var alumnoId = val('cfg-alu-nuevo-nombre');
  var usuario = val('cfg-alu-nuevo-usuario');
  var correo = val('cfg-alu-nuevo-correo');
  var contrasena = (document.getElementById('cfg-alu-nuevo-contrasena') || {}).value || '';
  var confirmar = (document.getElementById('cfg-alu-nuevo-confirmar') || {}).value || '';
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  if (!alumnoId || !usuario || !contrasena || !confirmar) {
    error('Faltan datos: elige al alumno y escribe su usuario y su contraseña (dos veces).');
    return;
  }
  if (/\s/.test(usuario) || !/^[A-Za-z0-9._-]+$/.test(usuario)) {
    error('El usuario solo puede tener letras, números, punto, guion y guion bajo, sin espacios.');
    return;
  }
  if (correo !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
    error('Ese correo no se ve válido. Revísalo o déjalo vacío.');
    return;
  }
  if (contrasena.length < 6) {
    error('La contraseña debe tener al menos 6 caracteres.');
    return;
  }
  if (contrasena !== confirmar) {
    error('La contraseña y su confirmación no coinciden.');
    return;
  }
  if (estado) estado.textContent = '';
  apiFetch('cuentas-alumno', {
    method: 'POST', params: { accion: 'crear' },
    body: { alumno_id: Number(alumnoId), usuario: usuario, correo: correo, contrasena: contrasena, confirmar: confirmar },
    boton: boton
  })
    .then(function() {
      if (estado) estado.textContent = 'Cuenta creada para entrar con el usuario «' + usuario + '» y la contraseña «' + contrasena + '». Anótala: no se volverá a mostrar.';
      showToast('Cuenta creada.', 'exito');
      ['cfg-alu-nuevo-usuario', 'cfg-alu-nuevo-correo', 'cfg-alu-nuevo-contrasena', 'cfg-alu-nuevo-confirmar'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.value = '';
      });
      cfgCargarCuentasAlumno_();
      cfgAluCargarFiltros_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo crear: ' + err.message;
      showToast('No se pudo crear: ' + escaparHtml(err.message), 'error');
    });
}

/* Muestra u oculta el formulario de restauración de una cuenta. */
function cfgMostrarRestaurar_(id) {
  var fila = document.getElementById('cfg-alu-rest-' + id);
  if (!fila) return;
  var visible = fila.style.display !== 'none';
  fila.style.display = visible ? 'none' : '';
  if (!visible) {
    var n = document.getElementById('cfg-alu-rest-nueva-' + id);
    if (n) n.focus();
  }
}

function cfgAluGenerarRestaurar_(id) {
  var nueva = cfgAluGenerarTexto_();
  var c1 = document.getElementById('cfg-alu-rest-nueva-' + id);
  var c2 = document.getElementById('cfg-alu-rest-conf-' + id);
  if (c1) c1.value = nueva;
  if (c2) c2.value = nueva;
}

function cfgGuardarRestaurar_(id, boton) {
  var estado = document.getElementById('cfg-alu-rest-estado-' + id);
  var contrasena = (document.getElementById('cfg-alu-rest-nueva-' + id) || {}).value || '';
  var confirmar = (document.getElementById('cfg-alu-rest-conf-' + id) || {}).value || '';
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  if (!contrasena || !confirmar) {
    error('Escribe la contraseña nueva (dos veces).');
    return;
  }
  if (contrasena.length < 6) {
    error('La contraseña debe tener al menos 6 caracteres.');
    return;
  }
  if (contrasena !== confirmar) {
    error('La contraseña y su confirmación no coinciden.');
    return;
  }
  apiFetch('cuentas-alumno', {
    method: 'POST', params: { accion: 'restaurar' },
    body: { id: id, contrasena: contrasena, confirmar: confirmar },
    boton: boton || null
  })
    .then(function() {
      /* La contraseña nueva se muestra UNA SOLA VEZ: el servidor no
         la devuelve; es la que el maestro escribió o generó aquí. */
      if (estado) estado.textContent = 'Contraseña restaurada. La nueva contraseña es: ' + contrasena + ' — anótala, no se volverá a mostrar.';
      showToast('Contraseña restaurada.', 'exito');
      cfgCargarCuentasAlumno_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo restaurar: ' + err.message;
      showToast('No se pudo restaurar: ' + escaparHtml(err.message), 'error');
    });
}

function cfgCambiarEstadoCuenta_(id, activo, boton) {
  var estado = document.getElementById('cfg-alu-estado');
  function ejecutar() {
    if (estado) estado.textContent = (activo ? 'Activando…' : 'Desactivando…');
    apiFetch('cuentas-alumno', {
      method: 'POST', params: { accion: 'cambiar_estado' },
      body: { id: id, activo: activo }, boton: boton || null
    })
      .then(function() {
        if (estado) estado.textContent = activo ? 'Cuenta activada.' : 'Cuenta desactivada.';
        showToast(activo ? 'Cuenta activada.' : 'Cuenta desactivada.', 'exito');
        cfgCargarCuentasAlumno_();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo cambiar: ' + err.message;
        showToast('No se pudo cambiar: ' + escaparHtml(err.message), 'error');
      });
  }
  if (activo) { ejecutar(); return; }
  showToast('¿Desactivar esta cuenta? El alumno ya no podrá entrar.', 'info', [
    { texto: 'Sí, desactivar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* ---------------- Editar correo y usuario (Fase 22) ----------------
   La fila de edición se muestra u oculta como la de restauración.
   Al guardar, el correo o el usuario vacíos se quitan (NULL), pero al
   menos uno debe quedar: sin identificador el alumno no podría entrar.
   No cambia el alumno, la contraseña ni el estado; y como la sesión
   del alumno es por id de cuenta, un alumno que ya entró sigue dentro
   con sus datos nuevos. */
function cfgMostrarEditarCuenta_(id) {
  var fila = document.getElementById('cfg-alu-edit-' + id);
  if (!fila) return;
  var visible = fila.style.display !== 'none';
  fila.style.display = visible ? 'none' : '';
  if (!visible) {
    var c = document.getElementById('cfg-alu-edit-correo-' + id);
    if (c) c.focus();
  }
}

function cfgGuardarEditarCuenta_(id, boton) {
  var estado = document.getElementById('cfg-alu-edit-estado-' + id);
  var correo = ((document.getElementById('cfg-alu-edit-correo-' + id) || {}).value || '').trim();
  var usuario = ((document.getElementById('cfg-alu-edit-usuario-' + id) || {}).value || '').trim();
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  if (correo === '' && usuario === '') {
    error('La cuenta necesita al menos un correo o un usuario para entrar.');
    return;
  }
  if (correo !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(correo)) {
    error('Ese correo no se ve válido. Revísalo o déjalo vacío.');
    return;
  }
  if (usuario !== '' && (/\s/.test(usuario) || !/^[A-Za-z0-9._-]+$/.test(usuario))) {
    error('El usuario solo puede tener letras, números, punto, guion y guion bajo, sin espacios.');
    return;
  }
  if (usuario !== '' && (usuario.length < 3 || usuario.length > 60)) {
    error('El usuario debe tener entre 3 y 60 caracteres.');
    return;
  }
  apiFetch('cuentas-alumno', {
    method: 'POST', params: { accion: 'editar' },
    body: { id: id, correo: correo, usuario: usuario },
    boton: boton || null
  })
    .then(function() {
      if (estado) estado.textContent = 'Cuenta actualizada.';
      showToast('Cuenta actualizada.', 'exito');
      cfgCargarCuentasAlumno_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo editar: ' + err.message;
      showToast('No se pudo editar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Eliminar cuenta (Fase 22) ----------------
   Borra SOLO la fila de cuentas_alumno (el acceso). El alumno sigue
   en el roster con su asistencia, calificaciones y observaciones, y
   puede registrarse de nuevo. La confirmación dice exactamente eso. */
function cfgEliminarCuenta_(id, boton) {
  var estado = document.getElementById('cfg-alu-estado');
  function ejecutar() {
    if (estado) estado.textContent = 'Eliminando cuenta…';
    apiFetch('cuentas-alumno', {
      method: 'POST', params: { accion: 'eliminar' },
      body: { id: id }, boton: boton || null
    })
      .then(function() {
        if (estado) estado.textContent = 'Cuenta eliminada. El alumno sigue en la lista y puede registrarse de nuevo.';
        showToast('Cuenta eliminada.', 'exito');
        cfgCargarCuentasAlumno_();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo eliminar: ' + err.message;
        showToast('No se pudo eliminar: ' + escaparHtml(err.message), 'error');
      });
  }
  showToast('¿Eliminar esta cuenta? Se borra solo el acceso del alumno; el alumno seguirá en la lista con su historia y podrá registrarse de nuevo.', 'info', [
    { texto: 'Sí, eliminar cuenta', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* ---------------- Foto de perfil del alumno (Fase 28) ----------------
   El maestro sube o quita la foto de una cuenta desde su tarjeta
   (una de las dos formas acordadas con Josué; la otra es el alumno
   desde su panel). JPG o PNG, máximo 2 MB. La subida va como
   multipart/form-data (no JSON: es un archivo). Al terminar se
   recarga la lista para que la fila muestre la foto nueva (o las
   iniciales si se quitó). */
var CFG_ALU_FOTO_MAX_BYTES = 2 * 1024 * 1024;

function cfgAluFotoElegir_(id, input) {
  var f = input && input.files ? input.files[0] : null;
  if (!f) return;
  if (f.type !== 'image/jpeg' && f.type !== 'image/png') {
    showToast('La foto debe ser JPG o PNG.', 'error');
    input.value = '';
    return;
  }
  if (f.size > CFG_ALU_FOTO_MAX_BYTES) {
    showToast('La foto es muy grande (máximo 2 MB).', 'error');
    input.value = '';
    return;
  }
  var estado = document.getElementById('cfg-alu-estado');
  if (estado) estado.textContent = 'Subiendo foto…';
  var fd = new FormData();
  fd.append('id', String(id));
  fd.append('foto', f);
  fetch('api/cuentas-alumno.php?accion=subir_foto_cuenta', { method: 'POST', body: fd, credentials: 'same-origin' })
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
    .then(function() {
      if (input) input.value = '';
      if (estado) estado.textContent = 'Foto guardada.';
      showToast('Foto guardada.', 'exito');
      cfgCargarCuentasAlumno_();
    })
    .catch(function(err) {
      if (input) input.value = '';
      if (estado) estado.textContent = 'No se pudo subir la foto: ' + err.message;
      showToast('No se pudo subir la foto: ' + escaparHtml(err.message), 'error');
    });
}

function cfgAluQuitarFoto_(id, boton) {
  var estado = document.getElementById('cfg-alu-estado');
  function ejecutar() {
    if (estado) estado.textContent = 'Quitando foto…';
    apiFetch('cuentas-alumno', {
      method: 'POST', params: { accion: 'quitar_foto_cuenta' },
      body: { id: id }, boton: boton || null
    })
      .then(function() {
        if (estado) estado.textContent = 'Foto quitada. Ahora se ven sus iniciales.';
        showToast('Foto quitada.', 'exito');
        cfgCargarCuentasAlumno_();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo quitar la foto: ' + err.message;
        showToast('No se pudo quitar la foto: ' + escaparHtml(err.message), 'error');
      });
  }
  showToast('¿Quitar la foto de este alumno? Volverán a verse sus iniciales.', 'info', [
    { texto: 'Sí, quitarla', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* La foto de una fila no cargó (se borró): volver a sus iniciales
   sin dejar el icono de imagen rota. */
function cfgAluFotoError_(img, ini) {
  if (!img || !img.parentNode) return;
  var span = document.createElement('span');
  span.className = 'alu-tarjeta-foto alu-companero-avatar';
  span.setAttribute('aria-hidden', 'true');
  span.textContent = ini || '?';
  img.parentNode.replaceChild(span, img);
}

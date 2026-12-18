/* ==========================================================================
   app-asistencia.js — Vista Asistencia, Gestión Escolar V 3.0 (Fase 2)
   Tres pestañas: Tomar asistencia, Ausentismo y Reporte diario.

   Equivale a AppAsistencia.js.html (V 2.7, V 2.14, V 2.19) contra
   api/asistencia.php. Los estados son Presente / Justificado / Ausente /
   Retardo, con nota opcional. Guardar hace upsert: si ese alumno ya
   tiene registro ese día en ese periodo/grupo, se actualiza; si no, se
   inserta. Nada se borra.

   Al entrar a "Tomar asistencia" se preselecciona el grupo de la clase
   activa (como la V 2.16), si ese nivel+grado existe en el roster.
   Nota: el horario de Bachillerato usa grupo "Bachillerato" y el roster
   usa grado "Cultura Digital 1", así que en esa clase no se puede
   preseleccionar y hay que elegir el grupo a mano.

   Fase 16b (8 dic 2026): el select de grado solo muestra los grados
   del nivel elegido. Antes se llenaba al entrar con TODOS los grados
   mezclados y el refresco al cambiar de nivel era asíncrono: mientras
   llegaba la respuesta se seguían viendo (y se podían elegir) los
   grados del nivel anterior. Ahora el grado no se prellena, al cambiar
   el nivel las opciones se vacían de inmediato y solo se rellenan con
   los grados de ese nivel; la preselección espera al refresco.
   Fase 68 (issue #2 Fase 1): la preselección pedida desde Inicio (botón «Tomar
   asistencia») se aplica siempre que se llega con ella, no solo la
   primera vez de la sesión, y trae la fecha de hoy; barra fija con
   marcados/faltantes y Guardar siempre visible.
   ========================================================================== */

var ASIS_ESTADOS = ['Presente', 'Justificado', 'Ausente', 'Retardo'];
var asisTabActual_ = 'tomar';
var asisAlumnos_ = [];          /* Alumnos de la lista cargada (Tomar). */
var asisFiltrosCargados_ = false;
var asisPreSeleccionHecha_ = false;
var asisPreAlEntrar_ = false; /* Issue #2 Fase 3: precargar clase actual al entrar a la vista. */

/* "yyyy-MM-dd" → "dd/mm/yyyy" (como ausFechaCorta_ en Apps Script). */
function asisFechaCorta_(f) {
  var p = String(f || '').split('-');
  if (p.length === 3 && p[0].length === 4) return p[2] + '/' + p[1] + '/' + p[0];
  return String(f || '');
}

/* Fecha de hoy en formato yyyy-MM-dd (hora local del dispositivo). */
function asisHoyISO_() {
  var h = new Date();
  return h.getFullYear() + '-'
    + (h.getMonth() + 1 < 10 ? '0' : '') + (h.getMonth() + 1) + '-'
    + (h.getDate() < 10 ? '0' : '') + h.getDate();
}

/* ---------------- Entrada a la vista ---------------- */
function cargarAsistencia() {
  /* Issue #2 Fase 3: al ENTRAR a la vista se precarga la clase
     actual (el selector queda como cambio, no como requisito).
     Cambiar de pestaña interna no reinicia la selección. */
  asisPreAlEntrar_ = true;
  asisMostrarTab(asisTabActual_);
}

/* Cambia de pestaña y carga su contenido. */
function asisMostrarTab(tab) {
  asisTabActual_ = tab;
  ['tomar', 'ausentismo', 'diario'].forEach(function(t) {
    var btn = document.getElementById('asis-tab-' + t);
    var panel = document.getElementById('asis-panel-' + t);
    if (btn) { btn.classList.toggle('asis-tab-activo', t === tab); btn.setAttribute('aria-selected', t === tab ? 'true' : 'false'); }
    if (panel) panel.style.display = (t === tab) ? '' : 'none';
  });
  if (tab === 'tomar') asisInitTomar_();
  if (tab === 'ausentismo') asisCargarAusentismo();
  if (tab === 'diario') asisCargarDiario();
}

/* ---------------- Pestaña: Tomar asistencia ---------------- */

/* Llena los filtros la primera vez y preselecciona la clase activa. */
function asisInitTomar_() {
  /* Fase 54: indicador offline y sincronizar pendientes al abrir. */
  asisPintarOffline_();
  if (typeof navigator === 'undefined' || navigator.onLine !== false) asisSincronizarCola_();
  var selFecha = document.getElementById('asis-fecha');
  var selPeriodo = document.getElementById('asis-periodo');
  if (selFecha && !selFecha.value) selFecha.value = asisHoyISO_();

  apiFetch('asistencia', { params: { accion: 'alumnos' } })
    .then(function(res) {
      /* Fase 54: cachear filtros para capturar sin señal. */
      if (res.filtros) {
        var cacheF = asisCacheLeer_() || {};
        cacheF.filtros = res.filtros;
        asisCacheGuardar_(cacheF);
      }
      if (res.filtros) {
        if (!asisFiltrosCargados_) {
          llenarSelect_('asis-nivel', res.filtros.niveles, 'Elige el nivel');
          /* Fase 16b: el grado NO se llena aquí con todos los grados
             mezclados (eso era lo que se veía antes de elegir nivel);
             se llena solo con los grados del nivel elegido, en
             asisRefrescarGrados_(). Sin nivel, el select queda con el
             aviso del HTML («Elige el nivel primero»). */
          llenarSelect_('asis-periodo', res.filtros.periodos, 'Elige el periodo');
          asisFiltrosCargados_ = true;
        }
        /* Periodo actual por defecto (Segundo Trimestre). */
        if (selPeriodo && !selPeriodo.value) {
          for (var i = 0; i < selPeriodo.options.length; i++) {
            if (selPeriodo.options[i].value === 'Segundo Trimestre') {
              selPeriodo.value = 'Segundo Trimestre';
              break;
            }
          }
        }
      }
      /* Preselección de la clase activa: automática una sola vez por
         sesión, pero si se llega con una preselección pedida (botón
         «Tomar asistencia» de Inicio, Fase 68) se aplica
         siempre, aunque Asistencia ya se haya visitado. */
      var prePedida = false;
      try { prePedida = !!sessionStorage.getItem('f2_asis_pre'); } catch (e) { prePedida = false; }
      if (prePedida || asisPreAlEntrar_ || !asisPreSeleccionHecha_) {
        asisPreSeleccionHecha_ = true;
        asisPreAlEntrar_ = false;
        asisPreseleccionarClaseActiva_();
      }
    })
    .catch(function(err) {
      /* Fase 54: sin señal, filtros desde la caché local. */
      var cache = asisCacheLeer_();
      if (cache && cache.filtros && !asisFiltrosCargados_) {
        llenarSelect_('asis-nivel', cache.filtros.niveles, 'Elige el nivel');
        llenarSelect_('asis-periodo', cache.filtros.periodos, 'Elige el periodo');
        asisFiltrosCargados_ = true;
        if (selPeriodo && !selPeriodo.value) selPeriodo.value = 'Segundo Trimestre';
        asisPintarOffline_('Sin internet: usando la última lista guardada en este equipo.');
        return;
      }
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message)
        + ' Sin señal y sin lista guardada en este equipo: entra una vez con internet para poder capturar sin señal.', 'error');
    });
}

/* Al cambiar el nivel, el grado anterior ya no vale: reiniciarlo,
   refrescar los grados de ese nivel y limpiar la lista (todavía no
   hay grado elegido). Sin aviso: el usuario apenas está eligiendo y
   el mensaje de campos faltantes solo sale al pulsar "Cargar lista"
   o "Guardar" (Fase 6, B4). Fase 16b: asisRefrescarGrados_ vacía las
   opciones de inmediato, así que mientras llega la respuesta no se
   ve ni se puede elegir ningún grado del nivel anterior. */
function asisAlCambiarNivel() {
  var selGrado = document.getElementById('asis-grado');
  if (selGrado) selGrado.value = '';
  asisRefrescarGrados_();
  var cont = document.getElementById('asis-lista');
  if (cont) cont.innerHTML = '';
  var aviso = document.getElementById('asis-aviso');
  if (aviso) aviso.textContent = '';
  var estado = document.getElementById('asis-estado');
  if (estado) estado.textContent = '';
  asisAlumnos_ = [];
  asisActualizarResumen_();
}

/* Vuelve a pedir los grados del nivel actual y rellena el select de
   grado. Sin nivel, deja solo el aviso de elegir nivel primero.
   Devuelve una promesa que se cumple con true cuando el select quedó
   rellenado con los grados de ese nivel (para encadenar la
   preselección). Fase 16b: las opciones se vacían DE INMEDIATO, antes
   de la petición, para que nunca se vean ni se puedan elegir los
   grados de otro nivel mientras llega la respuesta; y el grado que se
   conserva (el pedido por la preselección, o el que ya estaba) solo se
   restaura si existe entre los grados de ESTE nivel. */
function asisRefrescarGrados_(gradoAConservar) {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  var nivel = selNivel ? selNivel.value : '';
  if (!selGrado) return Promise.resolve(false);
  if (!nivel) {
    llenarSelect_('asis-grado', [], 'Elige el nivel primero');
    return Promise.resolve(false);
  }
  /* Vaciar de inmediato: los grados del nivel anterior no deben
     quedar visibles ni elegibles ni un instante. */
  llenarSelect_('asis-grado', [], 'Cargando grados…');
  var conservar = gradoAConservar || '';
  return apiFetch('asistencia', { params: { accion: 'alumnos', nivel: nivel } })
    .then(function(res) {
      /* Solo aplicar si el nivel no cambió mientras se pedía. */
      if (!selNivel || selNivel.value !== nivel) return false;
      if (res.filtros) {
        llenarSelect_('asis-grado', res.filtros.grados, 'Elige el grado');
        if (conservar) {
          for (var i = 0; i < selGrado.options.length; i++) {
            if (selGrado.options[i].value === conservar) {
              selGrado.value = conservar;
              return true;
            }
          }
        }
        selGrado.value = '';
        return true;
      }
      return false;
    })
    .catch(function() {
      /* Fase 54: sin señal, grados conocidos en la caché de listas. */
      var cache = asisCacheLeer_();
      var grados = [];
      if (cache && cache.listas) {
        Object.keys(cache.listas).forEach(function(k) {
          var partes = k.split('|');
          if (partes[0] === nivel && grados.indexOf(partes[1]) < 0) grados.push(partes[1]);
        });
      }
      if (grados.length && selNivel && selNivel.value === nivel) {
        llenarSelect_('asis-grado', grados.sort(), 'Elige el grado');
        if (conservar && grados.indexOf(conservar) >= 0) selGrado.value = conservar;
        return true;
      }
      return false;
    });
}

/* Si hay clase activa ahora, pone su nivel+grado en los filtros (solo
   si ese grupo existe en el roster) y carga la lista. Si se llegó desde
   la vista "Ahora", usa el grupo guardado en sessionStorage. */
function asisPreseleccionarClaseActiva_() {
  var pre = null;
  try {
    var raw = sessionStorage.getItem('f2_asis_pre');
    if (raw) { pre = JSON.parse(raw); sessionStorage.removeItem('f2_asis_pre'); }
  } catch (e) { pre = null; }
  if (pre && pre.nivel && pre.grupo) {
    /* Fase 68: desde Inicio viene la fecha de hoy; se pone
       antes de cargar para que la lista sea la de hoy aunque antes
       se hubiera consultado otra fecha. */
    var selFecha = document.getElementById('asis-fecha');
    if (selFecha && pre.fecha) selFecha.value = pre.fecha;
    asisAplicarPreSeleccion_(pre.nivel, pre.grupo);
    return;
  }
  apiFetch('inicio')
    .then(function(res) {
      var c = res.clase_activa;
      if (!c) return;
      /* Issue #2 Fase 3: la precarga de la clase actual es de HOY,
         aunque antes se hubiera consultado otra fecha. */
      var selFecha = document.getElementById('asis-fecha');
      if (selFecha) selFecha.value = asisHoyISO_();
      asisAplicarPreSeleccion_(c.nivel, c.grupo);
    })
    .catch(function() { /* Sin clase activa no pasa nada; se elige a mano. */ });
}

/* Pone nivel+grado en los filtros (solo si existen en el roster) y
   carga la lista. Fase 16b: el grado ya no se comprueba contra las
   opciones viejas (el select ya no trae todos los grados mezclados):
   se pone el nivel, se refrescan sus grados y solo si el grupo existe
   entre ellos se pone el grado y se carga la lista; si no existe, el
   grado queda vacío y el grupo se elige a mano. */
function asisAplicarPreSeleccion_(nivel, grupo) {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  if (!selNivel || !selGrado) return;
  var nivelOk = false;
  for (var i = 0; i < selNivel.options.length; i++) {
    if (selNivel.options[i].value === nivel) { nivelOk = true; break; }
  }
  if (!nivelOk) return;
  selNivel.value = nivel;
  asisRefrescarGrados_(grupo).then(function(ok) {
    if (!ok) return;
    /* Solo cargar si el grupo quedó elegido (existe en ese nivel). */
    if (selGrado.value === grupo) asisCargarLista();
  });
}

/* Carga la lista de alumnos del grupo y precarga la toma existente. */
function asisCargarLista() {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  var selPeriodo = document.getElementById('asis-periodo');
  var selFecha = document.getElementById('asis-fecha');
  var cont = document.getElementById('asis-lista');
  var aviso = document.getElementById('asis-aviso');
  var estado = document.getElementById('asis-estado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var fecha = selFecha ? selFecha.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([nivel, grado, periodo, fecha], aviso,
      'Elige el nivel, el grado, el periodo y la fecha.')) {
    if (cont) cont.innerHTML = '';
    asisAlumnos_ = [];
    asisActualizarResumen_();
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Cargando alumnos…</p>';
  if (aviso) aviso.textContent = '';

  apiFetch('asistencia', {
    params: { accion: 'alumnos', nivel: nivel, grado: grado, fecha: fecha, periodo: periodo }
  })
    .then(function(res) {
      /* Fase 54: cachear la lista del grupo para capturar sin señal. */
      var cacheL = asisCacheLeer_() || {};
      cacheL.listas = cacheL.listas || {};
      cacheL.listas[nivel + '|' + grado] = (res.alumnos || []).map(function(a) {
        return { nombre: a.nombre, apellidos: a.apellidos };
      });
      asisCacheGuardar_(cacheL);
      asisAlumnos_ = res.alumnos || [];
      /* Precargar la toma existente (si la hay) en cada alumno. */
      asisAlumnos_.forEach(function(a) {
        var ex = (res.existente || {})[a.nombre + '|' + a.apellidos];
        a.estado = ex ? ex.estado : '';
        a.nota = ex ? (ex.nota || '') : '';
        /* Fase 21: de dónde viene la marca (Manual o Auto-registro). */
        a.origen = ex ? (ex.origen || 'Manual') : '';
      });
      if (aviso && res.existe) {
        aviso.innerHTML = '<div class="aviso-fecha-pasada">Ya existe una toma para este grupo el '
          + escaparHtml(asisFechaCorta_(fecha)) + ' (' + res.cantidad_existente
          + ' registro(s)). Al guardar se actualizará, no se duplicará.</div>';
      }
      asisRenderLista_();
    })
    .catch(function(err) {
      /* Fase 54: sin señal, lista desde la caché local (sin precarga
         del servidor; si hay toma en cola para este grupo/fecha, se
         precargan esas marcas). */
      var cache = asisCacheLeer_();
      var guardada = cache && cache.listas && cache.listas[nivel + '|' + grado];
      if (guardada && guardada.length) {
        var enCola = asisColaLeer_().filter(function(c) {
          return c.nivel === nivel && c.grado === grado && c.fecha === fecha && c.periodo === periodo;
        })[0];
        var marcas = {};
        if (enCola) enCola.alumnos.forEach(function(a) { marcas[a.nombre + '|' + a.apellidos] = a; });
        asisAlumnos_ = guardada.map(function(a) {
          var m = marcas[a.nombre + '|' + a.apellidos];
          return { nombre: a.nombre, apellidos: a.apellidos,
                   estado: m ? m.estado : '', nota: m ? (m.nota || '') : '', origen: '' };
        });
        if (aviso) aviso.innerHTML = '<div class="aviso-fecha-pasada">Sin internet: lista guardada en este equipo'
          + (enCola ? ', con la toma pendiente de sincronizar precargada.' : '.')
          + ' Al guardar quedará en cola y se sincronizará al volver la señal.</div>';
        asisRenderLista_();
        asisPintarOffline_();
        return;
      }
      if (cont) cont.innerHTML = '<p class="desc">No se pudo cargar la lista: '
        + escaparHtml(err.message)
        + ' Sin señal y sin lista guardada de este grupo en este equipo: entra una vez con internet y carga el grupo para poder capturar sin señal.</p>';
    });
}

/* Dibuja las filas de alumnos con las píldoras de estado y la nota. */
function asisRenderLista_() {
  var cont = document.getElementById('asis-lista');
  if (!cont) return;
  if (!asisAlumnos_.length) {
    cont.innerHTML = '<p class="desc">No hay alumnos en ese grupo.</p>';
    asisActualizarResumen_();
    return;
  }
  var html = '';
  asisAlumnos_.forEach(function(a, i) {
    html += '<div class="asis-fila" data-idx="' + i + '">'
      + '<span class="asis-nombre">' + escaparHtml(a.apellidos) + ' ' + escaparHtml(a.nombre)
      + (a.origen === 'Auto-registro' ? ' <span class="alu-tag-auto">Auto-registro</span>' : '') + '</span>'
      + '<div class="asis-opciones">';
    ASIS_ESTADOS.forEach(function(e) {
      html += '<label><input type="radio" name="asis-' + i + '" value="' + e + '"'
        + (a.estado === e ? ' checked' : '')
        + ' onchange="asisAlCambiarEstado_(' + i + ', this.value)"> ' + e + '</label>';
    });
    html += '</div>'
      + '<input type="text" class="asis-nota" placeholder="Nota (opcional)" value="'
      + escaparHtml(a.nota || '') + '" onchange="asisAlCambiarNota_(' + i + ', this.value)">'
      + '</div>';
  });
  cont.innerHTML = html;
  asisActualizarResumen_();
}

function asisAlCambiarEstado_(i, valor) {
  if (asisAlumnos_[i]) asisAlumnos_[i].estado = valor;
  asisActualizarResumen_();
}

function asisAlCambiarNota_(i, valor) {
  if (asisAlumnos_[i]) asisAlumnos_[i].nota = valor;
}

/* Marca a todos con el mismo estado (botón "Todos presentes"). */
function asisMarcarTodos(estado) {
  asisAlumnos_.forEach(function(a) { a.estado = estado; });
  asisRenderLista_();
}

/* Resumen en vivo: presentes / justificados / ausentes / retardos /
   sin marcar (mismo formato que el resumen de asistencia V 2.7). */
function asisActualizarResumen_() {
  var el = document.getElementById('asis-resumen');
  if (!el) return;
  var c = { Presente: 0, Justificado: 0, Ausente: 0, Retardo: 0, sinMarcar: 0 };
  asisAlumnos_.forEach(function(a) {
    if (ASIS_ESTADOS.indexOf(a.estado) >= 0) c[a.estado]++;
    else c.sinMarcar++;
  });
  el.innerHTML = '<div class="resumen-asistencia">'
    + '<div class="resumen-metrica presente"><div class="resumen-val">' + c.Presente + '</div><div class="resumen-lbl">Presentes</div></div>'
    + '<div class="resumen-metrica"><div class="resumen-val">' + c.Justificado + '</div><div class="resumen-lbl">Justificados</div></div>'
    + '<div class="resumen-metrica ausente"><div class="resumen-val">' + c.Ausente + '</div><div class="resumen-lbl">Ausentes</div></div>'
    + '<div class="resumen-metrica retardo"><div class="resumen-val">' + c.Retardo + '</div><div class="resumen-lbl">Retardos</div></div>'
    + '<div class="resumen-metrica sin-marcar"><div class="resumen-val">' + c.sinMarcar + '</div><div class="resumen-lbl">Sin marcar</div></div>'
    + '</div>';
  /* Fase 68 (issue #2 Fase 1): barra fija con marcados/faltantes + Guardar.
     Solo se muestra con lista cargada; sin alumnos no hay qué guardar. */
  var barra = document.getElementById('asis-barra-guardar');
  var barraResumen = document.getElementById('asis-barra-resumen');
  if (barra) barra.style.display = asisAlumnos_.length ? '' : 'none';
  if (barraResumen && asisAlumnos_.length) {
    var marcados = asisAlumnos_.length - c.sinMarcar;
    barraResumen.textContent = marcados + ' de ' + asisAlumnos_.length + ' marcados'
      + (c.sinMarcar ? ' · faltan ' + c.sinMarcar : ' · lista completa');
  }
}

/* Guarda la toma (todos deben tener estado). */
function asisGuardar(boton) {
  var selNivel = document.getElementById('asis-nivel');
  var selGrado = document.getElementById('asis-grado');
  var selPeriodo = document.getElementById('asis-periodo');
  var selFecha = document.getElementById('asis-fecha');
  var estado = document.getElementById('asis-estado');
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var fecha = selFecha ? selFecha.value : '';
  if (faltanCampos_([nivel, grado, periodo, fecha], estado,
      'Elige el nivel, el grado, el periodo y la fecha.')) return;
  if (!asisAlumnos_.length) {
    if (estado) estado.textContent = 'Carga primero la lista del grupo.';
    showToast('Carga primero la lista del grupo.', 'error');
    return;
  }
  var sinMarcar = asisAlumnos_.filter(function(a) { return ASIS_ESTADOS.indexOf(a.estado) < 0; });
  if (sinMarcar.length) {
    var msg = 'Falta el estado de ' + sinMarcar.length + ' alumno(s): '
      + sinMarcar.slice(0, 3).map(function(a) { return a.nombre + ' ' + a.apellidos; }).join(', ')
      + (sinMarcar.length > 3 ? '…' : '') + '.';
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
    return;
  }
  var lista = asisAlumnos_.map(function(a) {
    return { nombre: a.nombre, apellidos: a.apellidos, estado: a.estado, nota: a.nota || '' };
  });
  /* Fase 54: sin internet, directo a la cola del equipo. */
  var toma = { nivel: nivel, grado: grado, periodo: periodo, fecha: fecha,
               alumnos: lista, capturado_en: new Date().toISOString() };
  if (typeof navigator !== 'undefined' && navigator.onLine === false) {
    asisEncolar_(toma);
    var msgOff = 'Sin internet: asistencia guardada en este equipo, se sincronizará al volver la señal.';
    if (estado) estado.textContent = msgOff;
    showToast(msgOff, 'exito');
    return;
  }
  if (estado) estado.textContent = 'Guardando…';
  apiFetch('asistencia', {
    method: 'POST',
    params: { accion: 'guardar' },
    body: { fecha: fecha, periodo: periodo, nivel: nivel, grado: grado, alumnos: lista,
            capturado_en: toma.capturado_en },
    boton: boton || null
  })
    .then(function(res) {
      /* Fase 54: conflicto, ganó una captura más reciente. */
      if (res.conflicto) {
        var msgConf = 'Ya había una captura más reciente de este grupo en el servidor ('
          + res.existente_capturado_en + '); se conservó esa y esta no se aplicó.';
        if (estado) estado.textContent = msgConf;
        showToast(escaparHtml(msgConf), 'error');
        asisCargarLista();
        return;
      }
      var msg = 'Asistencia guardada: ' + res.total + ' alumno(s) — '
        + res.presentes + ' presente(s), ' + res.justificados + ' justificado(s), '
        + res.ausentes + ' ausente(s), ' + res.retardos + ' retardo(s).'
        + (res.actualizados ? ' (' + res.actualizados + ' actualizado(s), '
          + res.insertados + ' nuevo(s).)' : ' (' + res.insertados + ' nuevo(s).)');
      if (estado) estado.textContent = msg;
      showToast(msg, 'exito');
      /* Volver a cargar para reflejar lo guardado. */
      asisCargarLista();
    })
    .catch(function(err) {
      /* Fase 54: fallo de red (sin respuesta del servidor) → cola.
         Error de datos/sesión (con status) se avisa como siempre. */
      if (!err.status) {
        asisEncolar_(toma);
        var msgCola = 'Sin conexión con el servidor: asistencia guardada en este equipo, se sincronizará al volver la señal.';
        if (estado) estado.textContent = msgCola;
        showToast(msgCola, 'exito');
        return;
      }
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Pestaña: Ausentismo ---------------- */
function asisCargarAusentismo() {
  var selPeriodo = document.getElementById('asis-aus-periodo');
  var selNivel = document.getElementById('asis-aus-nivel');
  var cont = document.getElementById('asis-ausentismo');
  if (!cont) return;
  if (selPeriodo && selPeriodo.options.length <= 1) {
    apiFetch('asistencia', { params: { accion: 'periodos' } })
      .then(function(res) {
        llenarSelect_('asis-aus-periodo', res.periodos, 'Todos los periodos');
        llenarSelect_('asis-aus-nivel', ['Primaria', 'Secundaria', 'Bachillerato'], 'Todos los niveles');
      })
      .catch(function() {});
  }
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  cont.innerHTML = '<p class="desc">Cargando ausentismo…</p>';
  apiFetch('asistencia', { params: { accion: 'ausentismo', periodo: periodo, nivel: nivel } })
    .then(function(res) {
      if (res.sinRegistros) {
        cont.innerHTML = '<p class="desc">Sin registros de asistencia en este alcance.</p>';
        return;
      }
      var t = res.totales;
      var html = '<div class="resumen-asistencia">'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.grupos + '</div><div class="resumen-lbl">Grupos</div></div>'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.registros + '</div><div class="resumen-lbl">Registros</div></div>'
        + '<div class="resumen-metrica presente"><div class="resumen-val">' + t.porcentajeAsistencia + '%</div><div class="resumen-lbl">Asistencia</div></div>'
        + '<div class="resumen-metrica ausente"><div class="resumen-val">' + t.porcentajeAusentismo + '%</div><div class="resumen-lbl">Ausentismo</div></div>'
        + '</div>'
        + '<p class="desc">Periodo: ' + escaparHtml(res.periodo) + ' · Nivel: ' + escaparHtml(res.nivel) + '</p>'
        + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
        + '<th>#</th><th>Grupo</th><th>Alumnos</th><th>Registros</th>'
        + '<th>Presentes</th><th>Justif.</th><th>Ausentes</th><th>Retardos</th><th>% Ausentismo</th><th></th>'
        + '</tr></thead><tbody>';
      res.grupos.forEach(function(g, i) {
        html += '<tr><td>' + (i + 1) + '</td>'
          + '<td><strong>' + escaparHtml(g.nivel) + ' ' + escaparHtml(g.grado) + '</strong></td>'
          + '<td>' + g.totalAlumnos + '</td><td>' + g.registros + '</td>'
          + '<td>' + g.presentes + '</td><td>' + g.justificados + '</td>'
          + '<td>' + g.ausentes + '</td><td>' + g.retardos + '</td>'
          + '<td><strong>' + g.porcentajeAusentismo + '%</strong></td>'
          + '<td>' + (g.detalle && g.detalle.length
              ? '<button type="button" class="btn-accion-usuario" onclick="asisVerDetalleGrupo_(' + i + ')">Ver detalle</button>'
              : '') + '</td></tr>'
          + '<tr id="asis-detalle-' + i + '" style="display:none;"><td colspan="10"></td></tr>';
      });
      html += '</tbody></table></div>';
      cont.innerHTML = html;
      /* Guardar el ranking para el detalle. */
      asisRanking_ = res.grupos;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudo cargar el ausentismo: '
        + escaparHtml(err.message) + '</p>';
    });
}

var asisRanking_ = [];

/* Muestra/oculta el detalle de un grupo del ranking. */
function asisVerDetalleGrupo_(i) {
  var fila = document.getElementById('asis-detalle-' + i);
  if (!fila || !asisRanking_[i]) return;
  if (fila.style.display !== 'none') { fila.style.display = 'none'; return; }
  var g = asisRanking_[i];
  var html = '<td colspan="10"><table class="tabla-resultados"><thead><tr>'
    + '<th>Alumno</th><th>Ausencias</th><th>Justificadas</th><th>Retardos</th>'
    + '</tr></thead><tbody>';
  g.detalle.forEach(function(d) {
    html += '<tr><td>' + escaparHtml(d.apellidos) + ' ' + escaparHtml(d.nombre) + '</td>'
      + '<td>' + d.ausencias + '</td><td>' + d.justificados + '</td><td>' + d.retardos + '</td></tr>';
  });
  html += '</tbody></table></td>';
  fila.innerHTML = html;
  fila.style.display = '';
}

/* ---------------- Pestaña: Reporte diario ---------------- */
function asisCargarDiario() {
  var selFecha = document.getElementById('asis-dia-fecha');
  var selNivel = document.getElementById('asis-dia-nivel');
  var cont = document.getElementById('asis-diario');
  if (!cont) return;
  if (selFecha && !selFecha.value) selFecha.value = asisHoyISO_();
  if (selNivel && selNivel.options.length <= 1) {
    llenarSelect_('asis-dia-nivel', ['Primaria', 'Secundaria', 'Bachillerato'], 'Todos los niveles');
  }
  var fecha = selFecha ? selFecha.value : '';
  var nivel = selNivel ? selNivel.value : '';
  if (!fecha) { cont.innerHTML = '<p class="desc">Elige la fecha del reporte.</p>'; return; }
  cont.innerHTML = '<p class="desc">Cargando reporte…</p>';
  apiFetch('asistencia', { params: { accion: 'diario', fecha: fecha, nivel: nivel } })
    .then(function(res) {
      if (res.sinRegistros) {
        cont.innerHTML = '<p class="desc">No hay registros de asistencia para el '
          + escaparHtml(asisFechaCorta_(fecha)) + '.</p>';
        return;
      }
      var t = res.totales;
      var html = '<p class="desc">Fecha: <strong>' + escaparHtml(asisFechaCorta_(res.fecha))
        + '</strong> · Nivel: ' + escaparHtml(res.nivel) + '</p>'
        + '<div class="resumen-asistencia">'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.total + '</div><div class="resumen-lbl">Registros</div></div>'
        + '<div class="resumen-metrica presente"><div class="resumen-val">' + t.presentes + '</div><div class="resumen-lbl">Presentes</div></div>'
        + '<div class="resumen-metrica"><div class="resumen-val">' + t.justificados + '</div><div class="resumen-lbl">Justificados</div></div>'
        + '<div class="resumen-metrica ausente"><div class="resumen-val">' + t.ausentes + '</div><div class="resumen-lbl">Ausentes</div></div>'
        + '<div class="resumen-metrica retardo"><div class="resumen-val">' + t.retardos + '</div><div class="resumen-lbl">Retardos</div></div>'
        + '</div>';
      res.grupos.forEach(function(g) {
        html += '<div class="card card-separada"><h3>' + escaparHtml(g.nivel) + ' · '
          + escaparHtml(g.grado) + '</h3>'
          + '<p class="desc">Total: ' + g.total + ' · Presentes: ' + g.presentes
          + ' · Justificados: ' + g.justificados + ' · Ausentes: ' + g.ausentes
          + ' · Retardos: ' + g.retardos + '</p>';
        if (!g.excepciones.length) {
          html += '<p class="desc">Todos presentes.</p>';
        } else {
          html += '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr>'
            + '<th>Alumno</th><th>Estado</th><th>Nota</th></tr></thead><tbody>';
          g.excepciones.forEach(function(e) {
            html += '<tr><td>' + escaparHtml(e.apellidos) + ' ' + escaparHtml(e.nombre) + '</td>'
              + '<td>' + escaparHtml(e.estado) + '</td><td>' + escaparHtml(e.nota || '') + '</td></tr>';
          });
          html += '</tbody></table></div>';
        }
        html += '</div>';
      });
      cont.innerHTML = html;
    })
    .catch(function(err) {
      cont.innerHTML = '<p class="desc">No se pudo cargar el reporte: '
        + escaparHtml(err.message) + '</p>';
    });
}

/* ==========================================================================
   Fase 54: asistencia offline (12 dic 2026, aprobado por Josué).
   - Sin internet (o si el guardado falla por red), la toma se guarda
     en cola en este equipo (localStorage) con grupo, fecha, periodo,
     marcas y hora de captura.
   - Al volver la señal (evento online, al abrir la vista o botón
     «Sincronizar ahora») la cola sube por api/asistencia.php
     accion=guardar con capturado_en; en el servidor gana la captura
     más reciente y si esta perdió se avisa en pantalla.
   - La última lista/filtros quedan en caché local para capturar sin
     señal tras haber entrado con internet al menos una vez.
   Funciona igual en navegador y en la app Android envoltorio.
   ========================================================================== */
var ASIS_COLA_CLAVE_ = 'ge_asis_cola_v1';
var ASIS_CACHE_CLAVE_ = 'ge_asis_cache_v1';
var asisSincronizando_ = false;

function asisColaLeer_() {
  try { return JSON.parse(localStorage.getItem(ASIS_COLA_CLAVE_) || '[]'); }
  catch (e) { return []; }
}
function asisColaGuardar_(cola) {
  try { localStorage.setItem(ASIS_COLA_CLAVE_, JSON.stringify(cola)); } catch (e) {}
}
function asisCacheLeer_() {
  try { return JSON.parse(localStorage.getItem(ASIS_CACHE_CLAVE_) || 'null'); }
  catch (e) { return null; }
}
function asisCacheGuardar_(cache) {
  try { localStorage.setItem(ASIS_CACHE_CLAVE_, JSON.stringify(cache)); } catch (e) {}
}

/* Indicador de pendientes / sin internet + botón Sincronizar ahora. */
function asisPintarOffline_(mensaje) {
  var el = document.getElementById('asis-offline');
  if (!el) return;
  var cola = asisColaLeer_();
  var sinInternet = (typeof navigator !== 'undefined' && navigator.onLine === false);
  if (!cola.length && !sinInternet && !mensaje) { el.style.display = 'none'; el.innerHTML = ''; return; }
  var html = '';
  if (mensaje) html += escaparHtml(mensaje) + ' ';
  if (sinInternet) html += 'Sin internet: la asistencia se guarda en este equipo y se sincronizará al volver la señal. ';
  if (cola.length) {
    html += '<strong>' + cola.length + ' toma(s) pendiente(s) de sincronizar</strong> ('
      + cola.map(function(c) { return escaparHtml(c.nivel + ' ' + c.grado + ' · ' + asisFechaCorta_(c.fecha)); }).join('; ')
      + '). <button type="button" class="btn-accent btn-auto" onclick="asisSincronizarCola_()">Sincronizar ahora</button>';
  }
  el.innerHTML = html;
  el.style.display = '';
}

/* Encola una toma (reemplaza la pendiente del mismo grupo/fecha/periodo:
   en el equipo manda la captura más reciente). */
function asisEncolar_(toma) {
  var cola = asisColaLeer_().filter(function(c) {
    return !(c.nivel === toma.nivel && c.grado === toma.grado
      && c.fecha === toma.fecha && c.periodo === toma.periodo);
  });
  cola.push(toma);
  asisColaGuardar_(cola);
  asisPintarOffline_();
  return cola.length;
}

/* Sube la cola. Cada toma que el servidor aplica (o que pierde por
   conflicto con una más reciente) sale de la cola y se avisa; si la
   red sigue caída, la cola se queda intacta. */
function asisSincronizarCola_() {
  var cola = asisColaLeer_();
  if (!cola.length || asisSincronizando_) { asisPintarOffline_(); return Promise.resolve(0); }
  asisSincronizando_ = true;
  var avisos = [];
  var restantes = [];
  var cadena = Promise.resolve();
  cola.forEach(function(toma) {
    cadena = cadena.then(function() {
      return apiFetch('asistencia', {
        method: 'POST', params: { accion: 'guardar' },
        body: { fecha: toma.fecha, periodo: toma.periodo, nivel: toma.nivel,
                grado: toma.grado, alumnos: toma.alumnos, capturado_en: toma.capturado_en }
      }).then(function(res) {
        if (res.conflicto) {
          avisos.push('La toma de ' + toma.nivel + ' ' + toma.grado + ' del '
            + asisFechaCorta_(toma.fecha) + ' no se aplicó: ya había una captura más reciente en el servidor ('
            + res.existente_capturado_en + '). Se conservó la del servidor.');
        } else {
          avisos.push('Sincronizada la asistencia de ' + toma.nivel + ' ' + toma.grado
            + ' del ' + asisFechaCorta_(toma.fecha) + ' (' + res.total + ' alumno(s)).');
        }
      }).catch(function(err) {
        /* Error de red/sesión: se queda en cola. Error de datos (400):
           también se queda y se avisa, para no perderla en silencio. */
        restantes.push(toma);
        avisos.push('No se pudo sincronizar ' + toma.nivel + ' ' + toma.grado + ' del '
          + asisFechaCorta_(toma.fecha) + ': ' + err.message);
      });
    });
  });
  return cadena.then(function() {
    asisSincronizando_ = false;
    asisColaGuardar_(restantes);
    var msg = avisos.join(' ');
    asisPintarOffline_(restantes.length ? msg : '');
    if (msg) showToast(escaparHtml(msg), restantes.length ? 'error' : 'exito');
    var estado = document.getElementById('asis-estado');
    if (estado && msg) estado.textContent = msg;
    return cola.length - restantes.length;
  });
}

if (typeof window !== 'undefined' && window.addEventListener) {
  window.addEventListener('online', function() { asisSincronizarCola_(); });
  window.addEventListener('offline', function() { asisPintarOffline_(); });
}

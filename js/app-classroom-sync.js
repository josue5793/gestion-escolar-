/* ==========================================================================
   app-classroom-sync.js — Vista Calificaciones, Gestión Escolar V 3.0
   (Fase 3, Sync con Classroom)
   Trae las notas de Google Classroom a la tabla `calificaciones`:
   Curso → Tarea → Periodo, Nivel, Grado, Rasgo; botón «Sincronizar».
   El concepto es el título de la tarea en Classroom (siempre).

   Fase 15 — Temas: cada tarea trae su tema de Classroom (el
   periodo en los cursos de Josué). La lista de tareas muestra el
   tema junto a cada tarea y se puede filtrar por tema; al elegir
   una tarea, si su tema coincide con un periodo, el periodo se
   preselecciona solo (el maestro siempre puede cambiarlo a mano).
   Si el token no deja leer los temas (falta el scope
   classroom.topics.readonly), las tareas se muestran como
   «Sin tema» y el sync sigue funcionando igual.

   Fase 15b — Mapa tema → trimestre: los temas de Classroom son
   parciales («Primer Parcial», «Segundo Parcial», «Tercer
   Parcial») y los periodos de la app son trimestres, así que la
   coincidencia exacta de la Fase 15 no bastaba. La regla de
   Josué (8 dic 2026) vive en UN solo lugar, la función
   calPeriodoDeTema_(): Primer Parcial → Primer Trimestre,
   Segundo Parcial → Segundo Trimestre,
   Tercer Parcial → Tercer Trimestre.
   Si el tema no es un parcial, no hay mapa.

   Equivale a la parte de sync de AppCalificaciones.js.html (V 2.2 /
   V 2.17) contra api/classroom-sync.php. El filtro de Grado depende
   del nivel (patrón corregido en la Fase 3, filtro de Grado): al
   cambiar el nivel se reinicia el grado y se vuelve a llenar solo
   con los grados de ese nivel. Al elegir el grupo, si ese grupo ya
   tiene un curso relacionado en classroom_map, el curso se
   preselecciona solo.

   Si Google no está configurado (falta el refresh token), la vista
   muestra un aviso claro con los pasos, en vez de fallar en silencio.
   ========================================================================== */

var calFiltrosCargados_ = false;
var calMapa_ = {};            /* "Nivel|Grado" -> courseId (classroom_map). */
var calTareas_ = [];          /* Tareas del curso elegido. */
var calTemasDisponibles_ = true; /* ¿El token dejó leer los temas? (Fase 15) */

/* ---------------- Entrada a la vista ---------------- */
function cargarClassroomSync() {
  var aviso = document.getElementById('cal-config-aviso');
  if (aviso) aviso.innerHTML = '';
  /* Cursos (también sirve para detectar si Google está configurado). */
  apiFetch('classroom-sync', { params: { accion: 'cursos' } })
    .then(function(res) {
      calMapa_ = res.mapa || {};
      var items = (res.cursos || []).map(function(c) {
        return { value: c.id, text: c.nombre + (c.seccion ? ' (' + c.seccion + ')' : '') };
      });
      llenarSelect_('cal-curso', items, 'Elige el curso');
      calIntentarPreseleccionarCurso_();
    })
    .catch(function(err) {
      if (aviso) {
        aviso.innerHTML = '<div class="card"><h3>Google Classroom no está conectado</h3>'
          + '<p class="desc">' + escaparHtml(err.message) + '</p>'
          + '<p class="desc">Pasos (una sola vez, están completos en el README de la Fase 3): '
          + '1) En Google Cloud Console crea un cliente OAuth (aplicación de escritorio) con tu cuenta '
          + 'ing.josuehl2@gmail.com y habilita la API de Classroom. '
          + '2) Autoriza los 3 scopes de solo lectura y copia el refresh token. '
          + '3) Pon el client_id, el client_secret y el refresh token en config.php. '
          + 'Después recarga esta vista.</p></div>';
      }
    });
  /* Filtros (niveles y periodos). */
  apiFetch('classroom-sync', { params: { accion: 'filtros' } })
    .then(function(res) {
      if (res.filtros) {
        if (!calFiltrosCargados_) {
          llenarSelect_('cal-nivel', res.filtros.niveles, 'Elige el nivel');
          llenarSelect_('cal-grado', res.filtros.grados, 'Elige el grado');
          llenarSelect_('cal-periodo', res.filtros.periodos, 'Elige el periodo');
          calFiltrosCargados_ = true;
        }
        var selPeriodo = document.getElementById('cal-periodo');
        if (selPeriodo && !selPeriodo.value) {
          for (var i = 0; i < selPeriodo.options.length; i++) {
            if (selPeriodo.options[i].value === 'Segundo Trimestre') {
              selPeriodo.value = 'Segundo Trimestre';
              break;
            }
          }
        }
      }
    })
    .catch(function(err) {
      showToast('No se pudieron cargar los filtros: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Cursos y tareas ---------------- */
function calCargarTareas() {
  var selCurso = document.getElementById('cal-curso');
  var selTarea = document.getElementById('cal-tarea');
  var selTema = document.getElementById('cal-tema');
  var avisoTema = document.getElementById('cal-tema-aviso');
  var cursoId = selCurso ? selCurso.value : '';
  calTareas_ = [];
  if (selTarea) llenarSelect_('cal-tarea', [], 'Elige primero el curso');
  if (selTema) llenarSelect_('cal-tema', [], 'Todos los temas');
  if (avisoTema) avisoTema.textContent = '';
  calPonerConcepto_();
  if (!cursoId) return;
  apiFetch('classroom-sync', { params: { accion: 'tareas', cursoId: cursoId } })
    .then(function(res) {
      calTareas_ = res.tareas || [];
      calTemasDisponibles_ = res.temasDisponibles !== false;
      /* Si Google no devolvió los temas (p. ej. el token no tiene
         el scope classroom.topics.readonly), avisar por qué todo
         se ve como «Sin tema»: no es un error del sync, falta el
         permiso (Fase 15). */
      if (avisoTema) {
        avisoTema.textContent = calTemasDisponibles_
          ? ''
          : 'Classroom no devolvió los temas de este curso (el token no tiene el scope classroom.topics.readonly): las tareas se muestran como «Sin tema» y el periodo no se preselecciona solo. Para activarlo hay que re-autorizar con ese scope (pasos en el README de la Fase 15).';
      }
      /* Filtro de tema (Fase 15): los temas distintos de las tareas
         de este curso, en el orden en que Classroom los devuelve,
         más «Sin tema» si alguna tarea no tiene tema. */
      var vistos = {};
      var temas = [];
      var haySinTema = false;
      calTareas_.forEach(function(t) {
        if (t.tema) {
          if (!vistos[t.tema]) { vistos[t.tema] = true; temas.push(t.tema); }
        } else haySinTema = true;
      });
      var itemsTema = temas.map(function(tm) { return { value: tm, text: tm }; });
      if (haySinTema) itemsTema.push({ value: '__sin_tema__', text: 'Sin tema' });
      if (selTema) llenarSelect_('cal-tema', itemsTema, 'Todos los temas');
      calPintarTareas_();
    })
    .catch(function(err) {
      showToast('No se pudieron cargar las tareas: ' + escaparHtml(err.message), 'error');
    });
}

/* Dibuja el select de tareas según el filtro de tema (Fase 15).
   El texto de cada tarea incluye su tema («Título (10 pts) —
   Segundo Trimestre»); sin tema, «— Sin tema». Conserva la tarea
   elegida si sigue en la lista filtrada. */
function calPintarTareas_() {
  var selTarea = document.getElementById('cal-tarea');
  var selTema = document.getElementById('cal-tema');
  if (!selTarea) return;
  var filtroTema = selTema ? selTema.value : '';
  var elegida = selTarea.value;
  var items = [];
  calTareas_.forEach(function(t) {
    if (filtroTema === '__sin_tema__' && t.tema) return;
    if (filtroTema && filtroTema !== '__sin_tema__' && t.tema !== filtroTema) return;
    var txt = t.titulo + ' (' + t.maxPoints + ' pts) — ' + (t.tema || 'Sin tema');
    if (t.estado && t.estado !== 'PUBLISHED') txt += ' — ' + t.estado;
    items.push({ value: t.id, text: txt });
  });
  llenarSelect_('cal-tarea', items, 'Elige la tarea');
  var sigue = false;
  for (var i = 0; i < items.length; i++) {
    if (items[i].value === elegida) { sigue = true; break; }
  }
  if (sigue) selTarea.value = elegida;
  calPonerConcepto_();
}

function calTemaAlCambiar() {
  calPintarTareas_();
}

/* Normaliza un nombre para comparar tema con periodo (Fase 15):
   recortar, minúsculas y un solo espacio entre palabras. */
function calNormalizarTemaPeriodo_(s) {
  return String(s || '').trim().toLowerCase().replace(/\s+/g, ' ');
}

/* Quita los acentos de un texto (para comparar nombres). */
function calSinAcentos_(s) {
  return String(s || '')
    .replace(/[áàäâ]/g, 'a').replace(/[éèëê]/g, 'e')
    .replace(/[íìïî]/g, 'i').replace(/[óòöô]/g, 'o')
    .replace(/[úùüû]/g, 'u');
}

/* Mapa tema → trimestre (Fase 15b). ES EL ÚNICO LUGAR donde vive
   esta regla: si cambia, se cambia aquí y en ningún otro lugar.
   Regla de Josué (8 dic 2026):
   Primer Parcial → Primer Trimestre,
   Segundo Parcial → Segundo Trimestre,
   Tercer Parcial → Tercer Trimestre.
   Cómo funciona:
   1) Si el tema coincide literalmente con un periodo (p. ej. un
      tema llamado «Segundo Trimestre»), esa coincidencia exacta
      sigue valiendo (respaldo de la Fase 15).
   2) Si no, se normaliza el tema (minúsculas, sin acentos) y se
      busca el ordinal junto a «parcial» (primer/primero/1er/1º/1,
      segundo/2do/2º/2, tercer/tercero/3er/3º/3) y se devuelve el
      periodo de la lista cuyo nombre empieza con ese ordinal
      («Primer Trimestre», etc.).
   3) Si el tema no es un parcial ni un periodo (p. ej. «Avisos»,
      «Sin tema», «Unidad 1», «Parcial 10»), no hay mapa y se
      devuelve null: el periodo queda como estaba. */
function calPeriodoDeTema_(tema, periodos) {
  var t = calNormalizarTemaPeriodo_(calSinAcentos_(tema));
  if (!t) return null;
  var i;
  for (i = 0; i < periodos.length; i++) {
    if (calNormalizarTemaPeriodo_(periodos[i]) === t) return periodos[i];
  }
  var ordinal = null;
  if (/\b(primer|primero|1er|1ro|1º|1o|1)\b/.test(t)) ordinal = 1;
  else if (/\b(segundo|2do|2º|2o|2)\b/.test(t)) ordinal = 2;
  else if (/\b(tercer|tercero|3er|3ro|3º|3o|3)\b/.test(t)) ordinal = 3;
  if (!ordinal) return null;
  if (t.indexOf('parcial') === -1) return null;
  var palabra = ordinal === 1 ? 'primer' : (ordinal === 2 ? 'segundo' : 'tercer');
  for (i = 0; i < periodos.length; i++) {
    if (calNormalizarTemaPeriodo_(periodos[i]).indexOf(palabra) === 0) return periodos[i];
  }
  return null;
}

/* El concepto es el título de la tarea (siempre). Al elegir la
   tarea, el periodo se preselecciona solo desde su tema con el
   mapa de la Fase 15b (calPeriodoDeTema_); el maestro siempre
   puede cambiarlo a mano después. */
function calPonerConcepto_() {
  var selTarea = document.getElementById('cal-tarea');
  var el = document.getElementById('cal-concepto');
  var selPeriodo = document.getElementById('cal-periodo');
  if (!el) return;
  var tareaId = selTarea ? selTarea.value : '';
  var titulo = '';
  var tema = null;
  for (var i = 0; i < calTareas_.length; i++) {
    if (calTareas_[i].id === tareaId) {
      titulo = calTareas_[i].titulo;
      tema = calTareas_[i].tema || null;
      break;
    }
  }
  el.textContent = titulo || '—';
  if (tema && selPeriodo) {
    var periodos = [];
    for (var j = 0; j < selPeriodo.options.length; j++) {
      if (selPeriodo.options[j].value) periodos.push(selPeriodo.options[j].value);
    }
    var periodoMapa = calPeriodoDeTema_(tema, periodos);
    if (periodoMapa) selPeriodo.value = periodoMapa;
  }
}

/* ---------------- Nivel / Grado / Rasgo ---------------- */
function calAlCambiarNivel() {
  var selGrado = document.getElementById('cal-grado');
  var selRasgo = document.getElementById('cal-rasgo');
  if (selGrado) selGrado.value = '';
  if (selRasgo) llenarSelect_('cal-rasgo', [], 'Elige primero el nivel');
  calRefrescarGrados_();
}

function calRefrescarGrados_() {
  var selNivel = document.getElementById('cal-nivel');
  var selGrado = document.getElementById('cal-grado');
  var selRasgo = document.getElementById('cal-rasgo');
  var nivel = selNivel ? selNivel.value : '';
  var params = { accion: 'filtros' };
  if (nivel) params.nivel = nivel;
  apiFetch('classroom-sync', { params: params })
    .then(function(res) {
      /* Solo aplicar si el nivel no cambió mientras se pedía. */
      if (!selGrado || !selNivel || selNivel.value !== nivel) return;
      if (res.filtros) {
        var actual = selGrado.value;
        llenarSelect_('cal-grado', res.filtros.grados, 'Elige el grado');
        selGrado.value = actual;
        if (selRasgo) {
          var rasgos = (res.filtros.rasgos || []).map(function(r) {
            return { value: r.nombre, text: r.nombre + ' (' + r.valor + '%)' };
          });
          llenarSelect_('cal-rasgo', rasgos, 'Elige el rasgo');
        }
      }
    })
    .catch(function() { /* Si falla, el grado y el rasgo quedan como estaban. */ });
}

/* Al elegir el grado, preseleccionar el curso relacionado si existe. */
function calAlCambiarGrado() {
  calIntentarPreseleccionarCurso_();
}

function calIntentarPreseleccionarCurso_() {
  var selNivel = document.getElementById('cal-nivel');
  var selGrado = document.getElementById('cal-grado');
  var selCurso = document.getElementById('cal-curso');
  if (!selNivel || !selGrado || !selCurso) return;
  var nivel = selNivel.value;
  var grado = selGrado.value;
  if (!nivel || !grado) return;
  var courseId = calMapa_[nivel + '|' + grado];
  if (courseId && selCurso.value !== courseId) {
    for (var i = 0; i < selCurso.options.length; i++) {
      if (selCurso.options[i].value === courseId) {
        selCurso.value = courseId;
        calCargarTareas();
        break;
      }
    }
  }
}

/* ---------------- Sincronizar ---------------- */
function calSincronizar(boton) {
  var selCurso = document.getElementById('cal-curso');
  var selTarea = document.getElementById('cal-tarea');
  var selPeriodo = document.getElementById('cal-periodo');
  var selNivel = document.getElementById('cal-nivel');
  var selGrado = document.getElementById('cal-grado');
  var selRasgo = document.getElementById('cal-rasgo');
  var estado = document.getElementById('cal-estado');
  var cont = document.getElementById('cal-resultado');
  var cursoId = selCurso ? selCurso.value : '';
  var tareaId = selTarea ? selTarea.value : '';
  var periodo = selPeriodo ? selPeriodo.value : '';
  var nivel = selNivel ? selNivel.value : '';
  var grado = selGrado ? selGrado.value : '';
  var rasgo = selRasgo ? selRasgo.value : '';
  if (estado) estado.textContent = '';
  if (faltanCampos_([cursoId, tareaId, periodo, nivel, grado, rasgo], estado,
      'Elige el curso, la tarea, el periodo, el nivel, el grado y el rasgo.')) {
    if (cont) cont.innerHTML = '';
    return;
  }
  if (cont) cont.innerHTML = '<p class="desc">Sincronizando con Classroom…</p>';
  apiFetch('classroom-sync', {
    method: 'POST',
    params: { accion: 'sincronizar' },
    body: { cursoId: cursoId, tareaId: tareaId, periodo: periodo,
            nivel: nivel, grado: grado, rasgo: rasgo },
    boton: boton
  })
    .then(function(res) {
      calPintarResumen_(res);
    })
    .catch(function(err) {
      if (cont) cont.innerHTML = '<p class="desc">No se pudo sincronizar: '
        + escaparHtml(err.message) + '</p>';
    });
}

function calPintarResumen_(res) {
  var cont = document.getElementById('cal-resultado');
  if (!cont) return;
  var t = res.tarea || {};
  var html = '<div class="card"><h3>Sincronización completada</h3>'
    + '<p class="desc">Tarea: <strong>' + escaparHtml(t.titulo || '') + '</strong>'
    + ' (' + (t.maxPoints !== undefined ? t.maxPoints : '') + ' pts)'
    + (t.tema ? ' · Tema: <strong>' + escaparHtml(t.tema) + '</strong>' : ' · Tema: Sin tema')
    + ' · Entregas revisadas: ' + (res.entregas !== undefined ? res.entregas : '') + '</p>'
    + '<div class="resumen-asistencia">'
    + '<div class="resumen-metrica presente"><div class="resumen-val">' + res.creados + '</div><div class="resumen-lbl">Creadas</div></div>'
    + '<div class="resumen-metrica"><div class="resumen-val">' + res.actualizados + '</div><div class="resumen-lbl">Actualizadas</div></div>'
    + '<div class="resumen-metrica"><div class="resumen-val">' + res.omitidos + '</div><div class="resumen-lbl">Omitidas (otro origen)</div></div>'
    + '<div class="resumen-metrica retardo"><div class="resumen-val">' + res.sinCalificacion + '</div><div class="resumen-lbl">Sin calificación</div></div>'
    + '<div class="resumen-metrica ausente"><div class="resumen-val">' + (res.sinCoincidencia ? res.sinCoincidencia.length : 0) + '</div><div class="resumen-lbl">Sin coincidencia</div></div>'
    + '</div>';
  if (res.sinCoincidencia && res.sinCoincidencia.length) {
    html += '<h3 class="rep-seccion">Alumnos sin coincidencia en el roster</h3>'
      + '<p class="desc">Estos alumnos de Classroom no coinciden con ningún alumno del grupo por nombre. No se inventó ninguna calificación para ellos: revisa sus nombres en Classroom o en el roster.</p>'
      + '<div class="tabla-scroll"><table class="tabla-resultados"><thead><tr><th>Nombre en Classroom</th></tr></thead><tbody>';
    res.sinCoincidencia.forEach(function(n) {
      html += '<tr><td>' + escaparHtml(n) + '</td></tr>';
    });
    html += '</tbody></table></div>';
  } else {
    html += '<p class="desc">Todos los alumnos con calificación coincidieron con el roster.</p>';
  }
  html += '</div>';
  cont.innerHTML = html;
  showToast('Sincronización completada: ' + res.creados + ' creadas, ' + res.actualizados + ' actualizadas.', 'exito');
}

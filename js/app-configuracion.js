/* ==========================================================================
   app-configuracion.js — Vista Configuración, Gestión Escolar V 3.1 (Fase 9; Fase 10)
   (Fase 5; Fase 7, Datos de la escuela por nivel; Fase 22: las cuentas
   de alumnos se fueron a la vista «Administrar alumnos»,
   js/app-administrar-alumnos.js; Configuración quedó solo con sus
   tarjetas de ajustes.)

   Equivale a AppConfig.js.html (V 2.21, V 2.22) contra
   api/configuracion.php y api/logo.php. Tarjetas:
   - Logo de la escuela (subir / quitar; se guarda en Drive).
   - Reloj del encabezado (analógico/digital, 24h/12h).
   - Periodos (lista y cuál está activo; agregar periodo nuevo).
   - Gemini (estado de la llave y prueba con un ejemplo).
   - Esquemas de evaluación (resumen de lectura; se editan en
     Calificaciones, no aquí).

   Solo el master puede cambiar la configuración (el servidor lo
   exige con exigir_login(true)); si no eres master, los botones de
   guardar quedan desactivados.
   ========================================================================== */

var cfgCargado_ = false;
var cfgEsMaster_ = false;

/* ---------------- Entrada a la vista ---------------- */
function cargarConfiguracion() {
  cfgEsMaster_ = (typeof sesionEsMaster_ === 'function') ? sesionEsMaster_() : false;
  /* Los botones de guardar solo para el master. */
  ['cfg-guardar-reloj', 'cfg-guardar-periodo', 'cfg-agregar-periodo', 'cfg-guardar-escuela'].forEach(function(id) {
    var b = document.getElementById(id);
    if (b) b.disabled = !cfgEsMaster_;
  });
  var avisoMaster = document.getElementById('cfg-aviso-master');
  if (avisoMaster) avisoMaster.style.display = cfgEsMaster_ ? 'none' : '';

  /* Fase 10, punto 6: la sección «Base de datos» SOLO la ve el master.
     josuehl2 (usuario normal) no la ve: queda oculta y no se pide nada
     al endpoint (que además exige master en el servidor). */
  var secBd = document.getElementById('cfg-sec-bd');
  var rejBd = document.getElementById('cfg-bd-rejilla');
  if (secBd) secBd.style.display = cfgEsMaster_ ? '' : 'none';
  if (rejBd) rejBd.style.display = cfgEsMaster_ ? '' : 'none';
  if (cfgEsMaster_) cfgCargarBaseDatos_();

  /* Fase 12: la sección «Usuarios» SOLO la ve el master, igual que
     «Base de datos». josuehl2 (usuario normal) no la ve: queda oculta
     y no se pide nada al endpoint (que además exige master en el
     servidor con exigir_login(true)). */
  var secUsr = document.getElementById('cfg-sec-usuarios');
  var rejUsr = document.getElementById('cfg-usr-rejilla');
  if (secUsr) secUsr.style.display = cfgEsMaster_ ? '' : 'none';
  if (rejUsr) rejUsr.style.display = cfgEsMaster_ ? '' : 'none';
  if (cfgEsMaster_) cfgCargarUsuarios_();

  /* Fase 28: «Mi perfil» (mi foto) la ve CUALQUIER maestro, no solo
     el master: se carga siempre, sin importar el rol. */
  cfgCargarMiPerfil_();

  /* Estado neutro mientras cargan los datos reales: lo que quedó en
     pantalla de la visita anterior no debe parecer el valor actual
     (Fase 6, B6). Los selects vuelven a la opción "Cargando…". */
  var logoEstado0 = document.getElementById('cfg-logo-estado');
  if (logoEstado0) logoEstado0.textContent = 'Cargando…';
  var gemEstado0 = document.getElementById('cfg-gemini-estado');
  if (gemEstado0) gemEstado0.textContent = 'Cargando…';
  var esq0 = document.getElementById('cfg-esquemas');
  if (esq0) esq0.innerHTML = '<p class="desc">Cargando…</p>';
  var lista0 = document.getElementById('cfg-periodos-lista');
  if (lista0) lista0.innerHTML = '';
  var selTipo0 = document.getElementById('cfg-reloj-tipo');
  if (selTipo0) selTipo0.value = '';
  var selFormato0 = document.getElementById('cfg-reloj-formato');
  if (selFormato0) selFormato0.value = '';
  llenarSelect_('cfg-periodo-activo', [], 'Cargando…');

  apiFetch('configuracion', { params: { accion: 'obtener' } })
    .then(function(res) {
      /* El periodo activo se comparte con Observaciones y Planeación
         (su valor por defecto) a través de window.GES_CONFIG. */
      window.GES_CONFIG = window.GES_CONFIG || {};
      if (res.periodoActivo) window.GES_CONFIG.periodoActivo = res.periodoActivo;
      /* Reloj. */
      var selTipo = document.getElementById('cfg-reloj-tipo');
      var selFormato = document.getElementById('cfg-reloj-formato');
      if (selTipo) selTipo.value = res.relojTipo || 'digital';
      if (selFormato) selFormato.value = res.relojFormato || '24';
      /* Periodos. */
      llenarSelect_('cfg-periodo-activo', res.periodos || [], 'Elige el periodo activo');
      var selActivo = document.getElementById('cfg-periodo-activo');
      if (selActivo && res.periodoActivo) selActivo.value = res.periodoActivo;
      var lista = document.getElementById('cfg-periodos-lista');
      if (lista) {
        lista.innerHTML = (res.periodos || []).map(function(p) {
          return '<li>' + escaparHtml(p)
            + (p === res.periodoActivo ? ' <strong>(activo)</strong>' : '') + '</li>';
        }).join('');
      }
      /* Gemini. */
      var gemEstado = document.getElementById('cfg-gemini-estado');
      if (gemEstado) {
        gemEstado.textContent = res.geminiConfigurada
          ? 'Gemini está configurado (hay una llave guardada).'
          : 'Gemini NO está configurado: falta la llave en config.php (GEMINI_API_KEY). Sin llave, la redacción con Gemini no funciona, pero todo lo demás sí.';
      }
      var gemProbar = document.getElementById('cfg-gemini-probar');
      if (gemProbar) gemProbar.disabled = !res.geminiConfigurada;
      /* Logo. */
      var logoEstado = document.getElementById('cfg-logo-estado');
      if (logoEstado) logoEstado.textContent = res.logoHay ? 'Hay un logo guardado.' : 'No hay logo guardado.';
      var logoQuitar = document.getElementById('cfg-logo-quitar');
      if (logoQuitar) logoQuitar.disabled = !res.logoHay;
      cfgMostrarLogoActual_();
      /* Esquemas (resumen de lectura). */
      var esq = document.getElementById('cfg-esquemas');
      if (esq) {
        var niveles = Object.keys(res.esquemas || {});
        if (!niveles.length) {
          esq.innerHTML = '<p class="desc">No hay esquemas guardados.</p>';
        } else {
          var html = '';
          niveles.forEach(function(nivel) {
            var rasgos = (res.esquemas[nivel] || []).map(function(r) {
              return escaparHtml(r.rasgo) + ' ' + r.valor + '%';
            }).join(' · ');
            html += '<p><strong>' + escaparHtml(nivel) + ':</strong> ' + rasgos + '</p>';
          });
          html += '<p class="desc">Para cambiarlos, ve a <a href="#calificaciones">Calificaciones → Esquemas</a>.</p>';
          esq.innerHTML = html;
        }
      }
      /* Fase 7: datos de la escuela por nivel (Primaria ya viene
         precargada desde el servidor). */
      var nivelesEscuela = ['preescolar', 'primaria', 'secundaria', 'bachillerato'];
      nivelesEscuela.forEach(function(nv) {
        var esc = (res.escuelas && res.escuelas[nv]) || {};
        function poner(campo, valor) {
          var el = document.getElementById('cfg-escuela-' + nv + '-' + campo);
          if (el) el.value = valor || '';
        }
        poner('nombre', esc.nombre);
        poner('cct', esc.cct);
        poner('directora', esc.directora);
      });
      cfgCargado_ = true;
    })
    .catch(function(err) {
      showToast('No se pudo cargar la configuración: ' + escaparHtml(err.message), 'error');
    });
}

/* Muestra el logo actual (si hay) en la tarjeta. */
function cfgMostrarLogoActual_() {
  var img = document.getElementById('cfg-logo-actual');
  if (!img) return;
  img.style.display = 'none';
  img.removeAttribute('src');
  fetch('api/logo.php?accion=obtener', { credentials: 'same-origin' })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      if (res && res.dataUrl) {
        img.src = res.dataUrl;
        img.style.display = '';
      }
    })
    .catch(function() {});
}

/* ---------------- Reloj ---------------- */
function cfgGuardarReloj(boton) {
  var selTipo = document.getElementById('cfg-reloj-tipo');
  var selFormato = document.getElementById('cfg-reloj-formato');
  var estado = document.getElementById('cfg-reloj-estado');
  var tipo = selTipo ? selTipo.value : '';
  var formato = selFormato ? selFormato.value : '';
  /* Sin valores cargados todavía (Fase 6, B6): no guardar, porque el
     servidor tomaría el vacío como "digital" y borraría el valor real. */
  if (!tipo || !formato) {
    if (estado) estado.textContent = 'Espera a que cargue la configuración antes de guardar.';
    showToast('Espera a que cargue la configuración.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Guardando…';
  apiFetch('configuracion', {
    method: 'POST', params: { accion: 'guardar_reloj' },
    body: { tipo: tipo, formato: formato }, boton: boton || null
  })
    .then(function(res) {
      if (estado) estado.textContent = 'Reloj guardado: ' + res.relojTipo + ', ' + res.relojFormato + ' h.';
      showToast('Reloj guardado.', 'exito');
      /* Aplicar el cambio al encabezado sin recargar la página. */
      if (typeof relAplicarConfig_ === 'function') relAplicarConfig_(res.relojTipo, res.relojFormato);
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Periodos ---------------- */
function cfgGuardarPeriodoActivo(boton) {
  var sel = document.getElementById('cfg-periodo-activo');
  var estado = document.getElementById('cfg-periodo-estado');
  var periodo = sel ? sel.value : '';
  if (!periodo) {
    if (estado) estado.textContent = 'Elige el periodo activo.';
    showToast('Elige el periodo activo.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Guardando…';
  apiFetch('configuracion', {
    method: 'POST', params: { accion: 'guardar_periodo_activo' },
    body: { periodo: periodo }, boton: boton || null
  })
    .then(function() {
      if (estado) estado.textContent = 'Periodo activo guardado: ' + periodo + '.';
      showToast('Periodo activo guardado.', 'exito');
      window.GES_CONFIG = window.GES_CONFIG || {};
      window.GES_CONFIG.periodoActivo = periodo;
      cargarConfiguracion();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo guardar: ' + err.message;
      showToast('No se pudo guardar: ' + escaparHtml(err.message), 'error');
    });
}

function cfgAgregarPeriodo(boton) {
  var input = document.getElementById('cfg-periodo-nuevo');
  var estado = document.getElementById('cfg-periodo-estado');
  var nombre = input ? input.value.trim() : '';
  if (!nombre) {
    if (estado) estado.textContent = 'Escribe el nombre del periodo nuevo.';
    showToast('Escribe el nombre del periodo nuevo.', 'error');
    return;
  }
  if (estado) estado.textContent = 'Agregando…';
  apiFetch('configuracion', {
    method: 'POST', params: { accion: 'agregar_periodo' },
    body: { nombre: nombre }, boton: boton || null
  })
    .then(function() {
      if (estado) estado.textContent = 'Periodo agregado: ' + nombre + '.';
      showToast('Periodo agregado.', 'exito');
      if (input) input.value = '';
      cargarConfiguracion();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo agregar: ' + err.message;
      showToast('No se pudo agregar: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Logo ---------------- */
function cfgSubirLogo(boton) {
  var input = document.getElementById('cfg-logo-archivo');
  var estado = document.getElementById('cfg-logo-estado');
  var archivo = input && input.files ? input.files[0] : null;
  if (!archivo) {
    if (estado) estado.textContent = 'Elige un archivo de imagen (PNG o JPG, máximo 2 MB).';
    showToast('Elige un archivo de imagen.', 'error');
    return;
  }
  if (archivo.type !== 'image/png' && archivo.type !== 'image/jpeg') {
    if (estado) estado.textContent = 'El logo debe ser una imagen PNG o JPG.';
    showToast('El logo debe ser una imagen PNG o JPG.', 'error');
    return;
  }
  if (archivo.size > 2 * 1024 * 1024) {
    if (estado) estado.textContent = 'El logo es muy grande (máximo 2 MB).';
    showToast('El logo es muy grande (máximo 2 MB).', 'error');
    return;
  }
  if (estado) estado.textContent = 'Subiendo logo…';
  var lector = new FileReader();
  lector.onload = function() {
    var dataUrl = String(lector.result || '');
    var base64 = dataUrl.indexOf(',') >= 0 ? dataUrl.split(',')[1] : dataUrl;
    apiFetch('logo', {
      method: 'POST', params: { accion: 'subir' },
      body: { base64: base64, nombre: archivo.name, mime: archivo.type },
      boton: boton || null
    })
      .then(function(res) {
        if (estado) estado.textContent = 'Logo guardado: ' + (res.nombre || archivo.name) + '.';
        showToast('Logo guardado.', 'exito');
        if (input) input.value = '';
        cfgMostrarLogoActual_();
        if (typeof cargarLogo_ === 'function') cargarLogo_();
        cargarConfiguracion();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo subir: ' + err.message;
        showToast('No se pudo subir: ' + escaparHtml(err.message), 'error');
      });
  };
  lector.onerror = function() {
    if (estado) estado.textContent = 'No se pudo leer el archivo.';
    showToast('No se pudo leer el archivo.', 'error');
  };
  lector.readAsDataURL(archivo);
}

function cfgQuitarLogo(boton) {
  var estado = document.getElementById('cfg-logo-estado');
  showToast('¿Quitar el logo de la escuela?', 'info', [
    {
      texto: 'Sí, quitar', clase: 'btn-eliminar-usuario',
      alClic: function() {
        apiFetch('logo', { method: 'POST', params: { accion: 'eliminar' }, body: {}, boton: boton || null })
          .then(function() {
            if (estado) estado.textContent = 'Logo quitado.';
            showToast('Logo quitado.', 'exito');
            cfgMostrarLogoActual_();
            if (typeof cargarLogo_ === 'function') cargarLogo_();
            cargarConfiguracion();
          })
          .catch(function(err) {
            if (estado) estado.textContent = 'No se pudo quitar: ' + err.message;
            showToast('No se pudo quitar: ' + escaparHtml(err.message), 'error');
          });
      }
    },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* ---------------- Gemini: prueba con un ejemplo ---------------- */
function cfgProbarGemini(boton) {
  var estado = document.getElementById('cfg-gemini-estado');
  var resultado = document.getElementById('cfg-gemini-prueba');
  if (estado) estado.textContent = 'Probando Gemini…';
  if (resultado) resultado.textContent = '';
  apiFetch('gemini', {
    method: 'POST', params: { accion: 'redactar' },
    body: { valoracion: 'Buena', periodo: 'Segundo Trimestre', nota: 'Participa en clase y entrega sus tareas a tiempo.' },
    boton: boton || null
  })
    .then(function(res) {
      if (estado) estado.textContent = 'Gemini está configurado y respondió.';
      if (resultado) resultado.textContent = 'Ejemplo: ' + (res.texto || '');
      showToast('Gemini respondió correctamente.', 'exito');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'La prueba falló: ' + err.message;
      showToast('La prueba falló: ' + escaparHtml(err.message), 'error');
    });
}

/* ---------------- Datos de la escuela (Fase 7) ---------------- */
function cfgGuardarEscuela(boton) {
  var estado = document.getElementById('cfg-escuela-estado');
  var niveles = ['preescolar', 'primaria', 'secundaria', 'bachillerato'];
  var escuela = {};
  niveles.forEach(function(nv) {
    function val(campo) {
      var el = document.getElementById('cfg-escuela-' + nv + '-' + campo);
      return el ? el.value.trim() : '';
    }
    escuela[nv] = { nombre: val('nombre'), cct: val('cct'), directora: val('directora') };
  });
  if (estado) estado.textContent = 'Guardando…';
  apiFetch('configuracion', {
    method: 'POST', params: { accion: 'guardar_escuela' },
    body: { escuela: escuela }, boton: boton || null
  })
    .then(function() {
      if (estado) estado.textContent = 'Datos de la escuela guardados.';
      showToast('Datos de la escuela guardados.', 'exito');
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudieron guardar: ' + err.message;
      showToast('No se pudieron guardar: ' + escaparHtml(err.message), 'error');
    });
}

/* ================= Monitor de base de datos (Fase 10, punto 6) =================
   SOLO PARA MASTER: tamaño total y por tabla + diagrama entidad-relación.
   Lee de api/base-datos.php (solo lectura, exige master en el servidor).
   NUNCA muestra contenido de filas ni valores: solo nombres de
   tablas/columnas, conteos y tamaños. El diagrama se dibuja en el
   navegador (SVG, sin imágenes externas) desde la base real. */

var cfgBdEscala_ = 1;

/* Tamaño legible: B, KB o MB con un decimal. */
function cfgFormatearTamano_(bytes) {
  var b = Number(bytes) || 0;
  if (b < 1024) return b + ' B';
  if (b < 1024 * 1024) return (b / 1024).toFixed(1) + ' KB';
  return (b / (1024 * 1024)).toFixed(1) + ' MB';
}

/* Carga el tamaño (resumen) y el diagrama. Se llama al entrar a
   Configuración como master y con el botón «Actualizar». */
function cfgCargarBaseDatos_() {
  var resumen = document.getElementById('cfg-bd-resumen');
  var tabla = document.getElementById('cfg-bd-tabla');
  var estado = document.getElementById('cfg-bd-estado');
  var diagEstado = document.getElementById('cfg-bd-diagrama-estado');
  if (resumen) resumen.innerHTML = '<p class="desc">Cargando tamaño…</p>';
  if (tabla) tabla.innerHTML = '<p class="desc">Cargando tablas…</p>';
  if (estado) estado.textContent = '';
  apiFetch('base-datos', { params: { accion: 'resumen' } })
    .then(function(res) {
      if (resumen) {
        var total = cfgFormatearTamano_(res.totalBytes);
        resumen.innerHTML =
          '<div class="bd-metrica"><div class="bd-val">' + escaparHtml(total) + '</div>' +
          '<div class="bd-lbl">Tamaño total</div></div>' +
          '<div class="bd-metrica"><div class="bd-val">' + escaparHtml(String(res.totalTablas)) + '</div>' +
          '<div class="bd-lbl">Tablas</div></div>' +
          '<div class="bd-metrica"><div class="bd-val">' + escaparHtml(String(res.totalFilas)) + '</div>' +
          '<div class="bd-lbl">Filas en total</div></div>';
      }
      if (tabla) {
        var html = '<table class="bd-tabla"><thead><tr><th>Tabla</th>' +
          '<th class="num">Filas</th><th class="num">Datos</th>' +
          '<th class="num">Índices</th><th class="num">Total</th></tr></thead><tbody>';
        (res.tablas || []).forEach(function(t) {
          html += '<tr><td>' + escaparHtml(t.tabla) + '</td>' +
            '<td class="num">' + escaparHtml(String(t.filas)) + '</td>' +
            '<td class="num">' + escaparHtml(cfgFormatearTamano_(t.datos)) + '</td>' +
            '<td class="num">' + escaparHtml(cfgFormatearTamano_(t.indices)) + '</td>' +
            '<td class="num">' + escaparHtml(cfgFormatearTamano_(t.total)) + '</td></tr>';
        });
        html += '</tbody></table>';
        tabla.innerHTML = html;
      }
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo cargar el tamaño: ' + err.message;
    });
  apiFetch('base-datos', { params: { accion: 'diagrama' } })
    .then(function(res) {
      cfgDibujarDiagrama_(res.tablas || [], res.relaciones || []);
      var rel = document.getElementById('cfg-bd-relaciones');
      if (rel) {
        if (!res.relaciones || !res.relaciones.length) {
          rel.innerHTML = '';
        } else {
          var html = '<h3 class="zona-titulo" style="margin-top:14px;">Relaciones lógicas</h3>' +
            '<ul class="bd-relaciones">';
          res.relaciones.forEach(function(r) {
            html += '<li><strong>' + escaparHtml(r.desde) + ' → ' + escaparHtml(r.hasta) +
              '</strong> — por ' + escaparHtml(r.por) + '</li>';
          });
          html += '</ul>';
          rel.innerHTML = html;
        }
      }
    })
    .catch(function(err) {
      if (diagEstado) diagEstado.textContent = 'No se pudo cargar el diagrama: ' + err.message;
    });
}

/* Zoom del diagrama: -1 aleja, +1 acerca, 0 vuelve al tamaño original. */
function cfgBdZoom_(paso) {
  if (paso === 0) { cfgBdEscala_ = 1; }
  else { cfgBdEscala_ = Math.min(2, Math.max(0.5, cfgBdEscala_ + paso * 0.25)); }
  var svg = document.getElementById('cfg-bd-svg');
  if (svg) {
    svg.style.width = Math.round(972 * cfgBdEscala_) + 'px';
    svg.style.height = 'auto';
  }
}

/* Dibuja el diagrama entidad-relación como SVG (cajas por tabla con sus
   columnas y líneas de relación). Sin imágenes externas. Las tablas van
   en 3 columnas: alumnos a la izquierda, sus relacionadas en el centro
   y las tablas sin relación a la derecha. El contenedor tiene scroll,
   así el diagrama completo se puede ver aunque sea más alto que la
   pantalla. Se construye con DOM (createElementNS + textContent), no
   con innerHTML, para que ningún nombre de tabla o columna se interprete
   como HTML. */
function cfgDibujarDiagrama_(tablas, relaciones) {
  var cont = document.getElementById('cfg-bd-scroll');
  if (!cont) return;
  var SVGNS = 'http://www.w3.org/2000/svg';
  function el(nombre, attrs, texto) {
    var n = document.createElementNS(SVGNS, nombre);
    if (attrs) {
      Object.keys(attrs).forEach(function(k) { n.setAttribute(k, attrs[k]); });
    }
    if (texto != null) n.textContent = texto;
    return n;
  }
  /* Columnas del diagrama: relacionadas con alumnos en el centro,
     sin relación a la derecha. */
  var relacionadas = {};
  (relaciones || []).forEach(function(r) { relacionadas[r.hasta] = true; });
  var col0 = [], col1 = [], col2 = [];
  tablas.forEach(function(t) {
    if (t.tabla === 'alumnos') { col0.push(t); }
    else if (relacionadas[t.tabla]) { col1.push(t); }
    else { col2.push(t); }
  });
  var columnas = [col0, col1, col2];
  var ANCHO_CAJA = 300, X0 = [16, 336, 656], ALT_CAB = 26, ALT_COL = 17, SEP = 14;
  var cajas = {};
  columnas.forEach(function(col, ci) {
    var y = 16;
    col.forEach(function(t) {
      var alto = ALT_CAB + (t.columnas || []).length * ALT_COL + 8;
      cajas[t.tabla] = { x: X0[ci], y: y, w: ANCHO_CAJA, h: alto };
      y += alto + SEP;
    });
  });
  var altoTotal = 16;
  columnas.forEach(function(col) {
    var y = 16;
    col.forEach(function(t) {
      y += ALT_CAB + (t.columnas || []).length * ALT_COL + 8 + SEP;
    });
    if (y > altoTotal) altoTotal = y;
  });
  var svg = el('svg', {
    id: 'cfg-bd-svg', 'class': 'bd-diagrama',
    width: 972, height: altoTotal, viewBox: '0 0 972 ' + altoTotal,
    role: 'img', 'aria-label': 'Diagrama entidad-relación de la base de datos'
  });
  svg.style.width = Math.round(972 * cfgBdEscala_) + 'px';
  svg.style.height = 'auto';
  /* Líneas de relación: del borde derecho de alumnos al borde izquierdo
     de cada tabla relacionada (relaciones lógicas, sin claves foráneas). */
  (relaciones || []).forEach(function(r) {
    var a = cajas[r.desde], b = cajas[r.hasta];
    if (!a || !b) return;
    svg.appendChild(el('line', {
      x1: a.x + a.w, y1: a.y + a.h / 2, x2: b.x, y2: b.y + b.h / 2,
      stroke: '#2F4993', 'stroke-width': 1.5
    }));
  });
  /* Cajas: cabecera con el nombre de la tabla y las filas, y una línea
     por columna (nombre + tipo; PK y U marcadas). */
  Object.keys(cajas).forEach(function(nombreTabla) {
    var c = cajas[nombreTabla];
    var t = null;
    tablas.forEach(function(tt) { if (tt.tabla === nombreTabla) t = tt; });
    if (!t) return;
    var g = el('g', {});
    g.appendChild(el('rect', {
      x: c.x, y: c.y, width: c.w, height: c.h, rx: 8,
      fill: '#FFFFFF', stroke: '#E2E8F0', 'stroke-width': 1
    }));
    g.appendChild(el('rect', {
      x: c.x, y: c.y, width: c.w, height: ALT_CAB, rx: 8,
      fill: '#2F4993'
    }));
    g.appendChild(el('rect', {
      x: c.x, y: c.y + ALT_CAB - 8, width: c.w, height: 8, fill: '#2F4993'
    }));
    g.appendChild(el('text', {
      x: c.x + 10, y: c.y + 17, fill: '#FFFFFF',
      'font-size': 13, 'font-weight': 'bold', 'font-family': 'Inter, sans-serif'
    }, nombreTabla + '  (' + (t.filas || 0) + ' filas)'));
    (t.columnas || []).forEach(function(col, i) {
      var y = c.y + ALT_CAB + 13 + i * ALT_COL;
      var marca = col.pk ? 'PK ' : (col.unica ? 'U ' : '');
      var tipo = col.tipo || '';
      g.appendChild(el('text', {
        x: c.x + 10, y: y, fill: '#0F172A',
        'font-size': 11.5, 'font-family': 'Inter, sans-serif'
      }, marca + col.nombre));
      g.appendChild(el('text', {
        x: c.x + c.w - 10, y: y, fill: '#64748B',
        'font-size': 11, 'text-anchor': 'end', 'font-family': 'Inter, sans-serif'
      }, tipo));
    });
    svg.appendChild(g);
  });
  cont.innerHTML = '';
  cont.appendChild(svg);
}

/* ================= Usuarios (Fase 12; Fase 12b, eliminar) =================
   SOLO PARA MASTER: lista de usuarios, alta de usuarios nuevos y
   eliminar usuarios (Fase 12b). Lee y escribe en api/usuarios.php
   (exige master en el servidor).
   La contraseña nunca se muestra ni se guarda en claro: viaja del
   formulario al endpoint por la sesión ya autenticada y se guarda
   como hash SHA-256, igual que en el login. El frente valida también
   (campos, usuario sin espacios, mínimo 6, confirmación), pero el
   servidor vuelve a validar todo.
   Eliminar (Fase 12b): cada fila de un usuario normal (no master y
   no el usuario en sesión) tiene un botón «Eliminar» que pide
   confirmación; borrar no se puede deshacer. A un master nunca se
   le puede eliminar: el botón no aparece y el servidor lo rechaza. */

/* Carga la lista de usuarios (solo se llama si es master). */
function cfgCargarUsuarios_() {
  var lista = document.getElementById('cfg-usr-lista');
  if (lista) lista.innerHTML = '<p class="desc">Cargando usuarios…</p>';
  apiFetch('usuarios', { params: { accion: 'listar' } })
    .then(function(res) {
      cfgRenderUsuarios_(res.usuarios || []);
    })
    .catch(function(err) {
      if (lista) lista.innerHTML = '<p class="desc">No se pudo cargar la lista de usuarios: ' + escaparHtml(err.message) + '</p>';
    });
}

/* Dibuja la tabla de usuarios: usuario, nombre, rol, estado y los
   botones para activar o desactivar y para eliminar (Fase 12b). El
   usuario en sesión se marca con «(tú)» y su botón de desactivar no
   aparece (el servidor tampoco lo permitiría). El botón «Eliminar»
   solo aparece para usuarios con rol 'usuario' que no son el usuario
   en sesión: a un master nunca se le puede eliminar (el servidor
   también lo rechaza). Se construye con texto escapado, nunca con
   valores sin escapar. */
function cfgRenderUsuarios_(usuarios) {
  var lista = document.getElementById('cfg-usr-lista');
  if (!lista) return;
  var yo = '';
  try {
    var s = (typeof sesionLeer_ === 'function') ? sesionLeer_() : null;
    if (s && s.usuario) yo = String(s.usuario);
  } catch (e) {}
  if (!usuarios.length) {
    lista.innerHTML = '<p class="desc">No hay usuarios registrados.</p>';
    return;
  }
  var html = '<table class="bd-tabla"><thead><tr><th>Usuario</th>' +
    '<th>Nombre</th><th>Rol</th><th>Estado</th><th>Acciones</th><th>Zona peligrosa</th></tr></thead><tbody>';
  usuarios.forEach(function(u) {
    var esYo = yo !== '' && String(u.usuario) === yo;
    html += '<tr><td>' + escaparHtml(u.usuario) + (esYo ? ' <strong>(tú)</strong>' : '') + '</td>' +
      '<td>' + escaparHtml(u.nombre) + '</td>' +
      '<td>' + escaparHtml(u.rol) + '</td>' +
      '<td>' + (u.activo ? 'Activo' : 'Inactivo') + '</td><td>';
    if (!esYo) {
      html += '<button type="button" class="btn-accent" onclick="cfgCambiarEstadoUsuario_(' +
        Number(u.id) + ',' + (u.activo ? '0' : '1') + ',this)">' +
        (u.activo ? 'Desactivar' : 'Activar') + '</button>';
    }
    html += '</td><td>';
    /* Fase 35: «Eliminar» va en su propia columna de zona peligrosa,
       separada de Desactivar/Activar (antes iban juntos en la misma
       celda y se podía pulsar por error; Eliminar borra para siempre).
       Fase 12b sin cambio: eliminar solo a usuarios normales que no
       son uno mismo; a un master no se le puede eliminar. */
    if (!esYo && u.rol !== 'master') {
      html += '<button type="button" class="btn-eliminar-usuario" onclick="cfgEliminarUsuario_(' +
        Number(u.id) + ',this)">Eliminar</button>';
    }
    html += '</td></tr>';
  });
  html += '</tbody></table>';
  html += '<p class="desc">Un usuario inactivo no puede entrar a la app. Desactivar no borra nada: se puede volver a activar. Eliminar borra el usuario para siempre (no se puede deshacer); a un master no se le puede eliminar.</p>';
  lista.innerHTML = html;
}

/* Agrega un usuario nuevo. Valida en el frente; si el servidor
   rechaza (p. ej. usuario duplicado), NO se borra lo capturado para
   que se pueda corregir. Solo al crear con éxito se limpia el
   formulario y se recarga la lista. */
function cfgAgregarUsuario(boton) {
  var estado = document.getElementById('cfg-usr-estado');
  function val(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }
  var usuario = val('cfg-usr-nuevo-usuario');
  var nombre = val('cfg-usr-nuevo-nombre');
  var contrasena = (document.getElementById('cfg-usr-nuevo-contrasena') || {}).value || '';
  var confirmar = (document.getElementById('cfg-usr-nuevo-confirmar') || {}).value || '';
  var rolEl = document.getElementById('cfg-usr-nuevo-rol');
  var rol = rolEl ? rolEl.value : 'usuario';
  function error(msg) {
    if (estado) estado.textContent = msg;
    showToast(msg, 'error');
  }
  if (!usuario || !nombre || !contrasena || !confirmar) {
    error('Faltan datos: escribe el usuario, el nombre y la contraseña (dos veces).');
    return;
  }
  if (/\s/.test(usuario)) {
    error('El usuario no puede tener espacios.');
    return;
  }
  if (!/^[A-Za-z0-9._-]+$/.test(usuario)) {
    error('El usuario solo puede tener letras, números, punto, guion y guion bajo.');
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
  if (rol !== 'master' && rol !== 'usuario') {
    error('El rol debe ser «master» o «usuario».');
    return;
  }
  if (estado) estado.textContent = 'Agregando usuario…';
  apiFetch('usuarios', {
    method: 'POST', params: { accion: 'crear' },
    body: { usuario: usuario, nombre: nombre, contrasena: contrasena, confirmar: confirmar, rol: rol },
    boton: boton || null
  })
    .then(function(res) {
      if (estado) estado.textContent = 'Usuario agregado: ' + res.usuario.usuario + ' (' + res.usuario.rol + ').';
      showToast('Usuario agregado.', 'exito');
      ['cfg-usr-nuevo-usuario', 'cfg-usr-nuevo-nombre', 'cfg-usr-nuevo-contrasena', 'cfg-usr-nuevo-confirmar'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.value = '';
      });
      var selRol = document.getElementById('cfg-usr-nuevo-rol');
      if (selRol) selRol.value = 'usuario';
      cfgCargarUsuarios_();
    })
    .catch(function(err) {
      /* No se borra lo capturado: se puede corregir el usuario o la
         contraseña y volver a intentar. */
      if (estado) estado.textContent = 'No se pudo agregar: ' + err.message;
      showToast('No se pudo agregar: ' + escaparHtml(err.message), 'error');
    });
}

/* Activa o desactiva un usuario. Desactivar pide confirmación (es el
   mismo patrón de showToast con acciones que usa cfgQuitarLogo);
   activar se hace directo. El servidor rechaza desactivar al propio
   master en sesión o al único master activo. */
function cfgCambiarEstadoUsuario_(id, activo, boton) {
  var estado = document.getElementById('cfg-usr-estado');
  function ejecutar() {
    if (estado) estado.textContent = (activo ? 'Activando…' : 'Desactivando…');
    apiFetch('usuarios', {
      method: 'POST', params: { accion: 'cambiar_estado' },
      body: { id: id, activo: activo }, boton: boton || null
    })
      .then(function() {
        if (estado) estado.textContent = activo ? 'Usuario activado.' : 'Usuario desactivado.';
        showToast(activo ? 'Usuario activado.' : 'Usuario desactivado.', 'exito');
        cfgCargarUsuarios_();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo cambiar: ' + err.message;
        showToast('No se pudo cambiar: ' + escaparHtml(err.message), 'error');
      });
  }
  if (activo) { ejecutar(); return; }
  showToast('¿Desactivar este usuario? Ya no podrá entrar a la app.', 'info', [
    { texto: 'Sí, desactivar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* Elimina un usuario (Fase 12b). Siempre pide confirmación, con el
   mismo patrón de showToast con acciones que usa desactivar: sin
   confirmar no se borra nada. El botón solo existe para usuarios
   normales que no son uno mismo; el servidor rechaza eliminar a un
   master, a uno mismo, al único master activo o a un usuario que no
   existe. Al borrar, la lista se recarga sola. */
function cfgEliminarUsuario_(id, boton) {
  var estado = document.getElementById('cfg-usr-estado');
  function ejecutar() {
    if (estado) estado.textContent = 'Eliminando usuario…';
    apiFetch('usuarios', {
      method: 'POST', params: { accion: 'eliminar' },
      body: { id: id }, boton: boton || null
    })
      .then(function() {
        if (estado) estado.textContent = 'Usuario eliminado.';
        showToast('Usuario eliminado.', 'exito');
        cfgCargarUsuarios_();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo eliminar: ' + err.message;
        showToast('No se pudo eliminar: ' + escaparHtml(err.message), 'error');
      });
  }
  showToast('¿Eliminar este usuario? Esta acción no se puede deshacer.', 'info', [
    { texto: 'Sí, eliminar', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* ---------------- Mi foto de perfil (Fase 28) ----------------
   Tarjeta «Mi perfil» de Configuración: la foto del maestro que
   entró (opcional por ahora; si no hay foto, sus iniciales). La ve
   CUALQUIER maestro, no solo el master. La subida va como
   multipart/form-data (no JSON: es un archivo). Al cambiar la foto
   también se actualiza la de la barra de estado. */
var CFG_PERFIL_FOTO_MAX_BYTES = 2 * 1024 * 1024;
/* Fase 28b: el nombre del maestro que entró, para las iniciales cuando
   PonerFoto_ se llama sin nombre (al quitar la foto). Sin esto, al
   quitar la foto el avatar mostraba «?» en vez de las iniciales. */
var CFG_PERFIL_NOMBRE_ = '';

function cfgPerfilIniciales_(nombre) {
  var partes = String(nombre || '').split(/\s+/).filter(function(p) { return p !== ''; });
  var ini = '';
  if (partes.length) ini += partes[0].charAt(0);
  if (partes.length > 1) ini += partes[1].charAt(0);
  return ini.toUpperCase() || '?';
}

function cfgCargarMiPerfil_() {
  var nombreEl = document.getElementById('cfg-perfil-nombre');
  if (nombreEl) nombreEl.textContent = 'Cargando…';
  apiFetch('usuarios', { params: { accion: 'mi_perfil' } })
    .then(function(res) {
      var u = res.usuario || {};
      if (nombreEl) nombreEl.textContent = (u.nombre || u.usuario || '') + ' (' + (u.usuario || '') + ')';
      CFG_PERFIL_NOMBRE_ = u.nombre || u.usuario || '';
      cfgPerfilPonerFoto_(u.foto || null, u.nombre || u.usuario || '');
    })
    .catch(function(err) {
      if (nombreEl) nombreEl.textContent = 'No se pudo cargar tu perfil: ' + err.message;
    });
}

function cfgPerfilPonerFoto_(urlFoto, nombre) {
  var img = document.getElementById('cfg-perfil-foto');
  var ini = document.getElementById('cfg-perfil-iniciales');
  var quitar = document.getElementById('cfg-perfil-quitar');
  var nom = nombre || CFG_PERFIL_NOMBRE_;
  if (ini) ini.textContent = cfgPerfilIniciales_(nom);
  if (urlFoto) {
    if (img) { img.src = urlFoto; img.style.display = ''; }
    if (ini) ini.style.display = 'none';
    if (quitar) quitar.style.display = '';
  } else {
    if (img) { img.removeAttribute('src'); img.style.display = 'none'; }
    if (ini) ini.style.display = '';
    if (quitar) quitar.style.display = 'none';
  }
}

/* La foto no cargó (se borró): volver a las iniciales sin dejar el
   icono de imagen rota. */
function cfgPerfilFotoError_(img) {
  if (img) { img.removeAttribute('src'); img.style.display = 'none'; }
  var ini = document.getElementById('cfg-perfil-iniciales');
  if (ini) ini.style.display = '';
  var quitar = document.getElementById('cfg-perfil-quitar');
  if (quitar) quitar.style.display = 'none';
}

function cfgPerfilSubirFoto(boton) {
  var input = document.getElementById('cfg-perfil-archivo');
  var estado = document.getElementById('cfg-perfil-estado');
  var archivo = input && input.files ? input.files[0] : null;
  if (!archivo) {
    if (estado) estado.textContent = 'Elige una foto (JPG o PNG, máximo 2 MB).';
    showToast('Elige una foto.', 'error');
    return;
  }
  if (archivo.type !== 'image/png' && archivo.type !== 'image/jpeg') {
    if (estado) estado.textContent = 'Tu foto debe ser JPG o PNG.';
    showToast('Tu foto debe ser JPG o PNG.', 'error');
    return;
  }
  if (archivo.size > CFG_PERFIL_FOTO_MAX_BYTES) {
    if (estado) estado.textContent = 'Tu foto es muy grande (máximo 2 MB).';
    showToast('Tu foto es muy grande (máximo 2 MB).', 'error');
    return;
  }
  if (estado) estado.textContent = 'Subiendo tu foto…';
  var fd = new FormData();
  fd.append('foto', archivo);
  fetch('api/usuarios.php?accion=subir_foto', { method: 'POST', body: fd, credentials: 'same-origin' })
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
      if (input) input.value = '';
      if (estado) estado.textContent = 'Tu foto ya está guardada.';
      showToast('Tu foto ya está guardada.', 'exito');
      cfgPerfilPonerFoto_(res.foto || null);
      if (typeof sesionCargarFoto_ === 'function') sesionCargarFoto_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = 'No se pudo subir: ' + err.message;
      showToast('No se pudo subir: ' + escaparHtml(err.message), 'error');
    });
}

function cfgPerfilQuitarFoto(boton) {
  var estado = document.getElementById('cfg-perfil-estado');
  function ejecutar() {
    if (estado) estado.textContent = 'Quitando tu foto…';
    apiFetch('usuarios', {
      method: 'POST', params: { accion: 'quitar_foto' },
      body: {}, boton: boton || null
    })
      .then(function() {
        if (estado) estado.textContent = 'Tu foto se quitó. Ahora se ven tus iniciales.';
        showToast('Tu foto se quitó.', 'exito');
        cfgPerfilPonerFoto_(null);
        if (typeof sesionCargarFoto_ === 'function') sesionCargarFoto_();
      })
      .catch(function(err) {
        if (estado) estado.textContent = 'No se pudo quitar: ' + err.message;
        showToast('No se pudo quitar: ' + escaparHtml(err.message), 'error');
      });
  }
  showToast('¿Quitar tu foto de perfil? Volverán a verse tus iniciales.', 'info', [
    { texto: 'Sí, quitarla', clase: 'btn-eliminar-usuario', alClic: ejecutar },
    { texto: 'Cancelar', clase: 'btn-accent', alClic: function() {} }
  ]);
}

/* ==========================================================================
   app-boveda-alumnos.js — Fase 63, Bóveda de alumnos (web)

   Alumno (Secundaria/Bachillerato, sin PIN extra): códigos de Google,
   contraseñas escolares y notas, con aviso claro de que su maestro
   Josué puede verlos para ayudarle a recuperar su cuenta.
   Profesor: vista «Bóvedas de alumnos» solo para el usuario josuehl2,
   con reautenticación y bloqueo por 5 minutos de inactividad.
   El servidor manda en todo (nivel, dueño, admin, llave); aquí solo
   se pinta. Los secretos nunca van a localStorage/sessionStorage.
   ========================================================================== */

var BOV_TIPOS_UI = {
  codigo_google: 'Códigos de Google',
  contrasena: 'Contraseñas',
  nota: 'Notas'
};
var bovAluRegistros_ = [];
var bovAluTipo_ = 'codigo_google';
var bovAluAceptado_ = false;
var bovAluEditandoId_ = 0;
var bovAluVisibles_ = {};
var bovAdmAlumno_ = null;
var bovAdmRegistros_ = [];
var bovAdmVisibles_ = {};
var bovAdmTemporizador_ = null;
var bovAdmSegundos_ = 0;

function bovFetchAlumno_(accion, opts) {
  opts = opts || {};
  opts.endpoint = 'api/boveda-alumnos.php';
  return aluFetch_(accion, opts);
}
function bovFetchAdmin_(accion, opts) {
  opts = opts || {};
  opts.params = opts.params || {};
  opts.params.accion = accion;
  return apiFetch('boveda-alumnos', opts);
}
function bovCopiarTexto_(texto) {
  if (navigator.clipboard && navigator.clipboard.writeText) {
    return navigator.clipboard.writeText(texto);
  }
  return new Promise(function(resolve, reject) {
    var ta = document.createElement('textarea');
    ta.value = texto;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try {
      document.execCommand('copy');
      resolve();
    } catch (e) { reject(e); }
    document.body.removeChild(ta);
  });
}

/* ---------------- Alumno: visibilidad por nivel ---------------- */
function bovAjustarVisibilidadAlumno_() {
  var ses = (typeof aluSesionLeer_ === 'function') ? aluSesionLeer_() : null;
  var nivel = ses ? String(ses.nivel || '').toLowerCase()
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim() : '';
  var aplica = (nivel === 'secundaria' || nivel === 'bachillerato'
    || nivel === 'preparatoria') && !(ses && ses.vista_previa);
  var nav = document.getElementById('alu-nav-boveda');
  if (nav) nav.style.display = aplica ? '' : 'none';
  var tarjeta = document.getElementById('alu-tarjeta-boveda');
  if (tarjeta) tarjeta.style.display = aplica ? '' : 'none';
  if (!aplica) {
    bovAluRegistros_ = [];
    bovAluVisibles_ = {};
  }
  return aplica;
}

function bovAluAbrir_() {
  if (!bovAjustarVisibilidadAlumno_()) return;
  var lista = document.getElementById('bov-alu-lista');
  if (lista) lista.innerHTML = '<p class="desc">Cargando tu bóveda…</p>';
  bovFetchAlumno_('listar', {})
    .then(function(res) {
      bovAluRegistros_ = res.registros || [];
      bovAluAceptado_ = !!res.aceptado;
      bovAluVisibles_ = {};
      bovAluPintar_(res.conteos);
    })
    .catch(function(err) {
      bovAluRegistros_ = [];
      if (lista) {
        lista.innerHTML = '<p class="msg-alu-bloqueo">'
          + escaparHtml(err.message) + '</p>';
      }
      var form = document.getElementById('bov-alu-formulario');
      if (form) form.style.display = 'none';
    });
}

function bovAluTipo_(tipo) {
  if (!BOV_TIPOS_UI[tipo]) return;
  bovAluTipo_ = tipo;
  bovAluCancelar_();
  bovAluPintar_(null);
}

function bovAluPintar_(conteos) {
  ['codigo_google', 'contrasena', 'nota'].forEach(function(t) {
    var tab = document.getElementById('bov-alu-tab-' + t);
    if (tab) {
      tab.classList.toggle('alu-chip-activo', t === bovAluTipo_);
      tab.setAttribute('aria-selected', t === bovAluTipo_ ? 'true' : 'false');
    }
  });
  var restantes = bovAluRegistros_.filter(function(r) {
    return r.tipo === 'codigo_google' && !r.usado;
  }).length;
  var contador = document.getElementById('bov-alu-contador');
  if (contador) {
    contador.textContent = bovAluTipo_ === 'codigo_google'
      ? ('Te quedan ' + restantes + ' código(s) sin usar.'
        + (restantes <= 3 && bovAluRegistros_.some(function(r) {
            return r.tipo === 'codigo_google';
          }) ? ' Pide códigos nuevos a tu maestro pronto.' : ''))
      : '';
  }
  var acepto = document.getElementById('bov-alu-acepto-fila');
  if (acepto) acepto.style.display = bovAluAceptado_ ? 'none' : '';
  var etiquetaSecreto = document.getElementById('bov-alu-secreto-etiqueta');
  if (etiquetaSecreto) {
    etiquetaSecreto.textContent = bovAluTipo_ === 'nota'
      ? 'Contenido de la nota'
      : (bovAluTipo_ === 'codigo_google' ? 'Código de respaldo' : 'Contraseña');
  }
  var filaUsuario = document.getElementById('bov-alu-usuario-fila');
  if (filaUsuario) filaUsuario.style.display = bovAluTipo_ === 'nota' ? 'none' : '';
  var filaNota = document.getElementById('bov-alu-nota-fila');
  if (filaNota) filaNota.style.display = bovAluTipo_ === 'nota' ? 'none' : '';

  var lista = document.getElementById('bov-alu-lista');
  if (!lista) return;
  var propios = bovAluRegistros_.filter(function(r) {
    return r.tipo === bovAluTipo_;
  });
  if (!propios.length) {
    lista.innerHTML = '<p class="desc">Todavía no guardas nada aquí. '
      + 'Usa el formulario de abajo para agregar el primero.</p>';
    return;
  }
  lista.innerHTML = propios.map(function(r) {
    var visible = !!bovAluVisibles_[r.id];
    var secreto = r.error_descifrado
      ? '<span class="desc">No se pudo leer este registro. Avísale a tu maestro.</span>'
      : '<code class="bov-secreto">' + escaparHtml(visible ? r.secreto : '••••••••') + '</code>';
    var usado = r.tipo === 'codigo_google'
      ? '<label class="bov-usado"><input type="checkbox" '
        + (r.usado ? 'checked ' : '')
        + 'onchange="bovAluMarcarUsado_(' + r.id + ', this.checked)"> Ya lo usé</label>'
      : '';
    return '<article class="card bov-registro' + (r.usado ? ' bov-registro-usado' : '') + '">'
      + '<h3>' + escaparHtml(r.titulo) + '</h3>'
      + (r.usuario ? '<p class="desc">Usuario: ' + escaparHtml(r.usuario) + '</p>' : '')
      + '<p>' + secreto + '</p>'
      + (r.nota ? '<p class="desc">' + escaparHtml(r.nota) + '</p>' : '')
      + usado
      + '<div class="msg-lectura-acciones">'
      + '<button type="button" class="btn-alumno-sec" onclick="bovAluVer_(' + r.id + ')">'
      + (visible ? 'Ocultar' : 'Ver') + '</button>'
      + '<button type="button" class="btn-alumno-sec" onclick="bovAluCopiar_(' + r.id + ')">Copiar</button>'
      + '<button type="button" class="btn-alumno-sec" onclick="bovAluEditar_(' + r.id + ')">Editar</button>'
      + '<button type="button" class="btn-alumno-sec" id="bov-alu-eliminar-' + r.id
      + '" onclick="bovAluEliminar_(' + r.id + ', this)">Eliminar</button>'
      + '</div></article>';
  }).join('');
}

function bovAluVer_(id) {
  bovAluVisibles_[id] = !bovAluVisibles_[id];
  bovAluPintar_(null);
}
function bovAluCopiar_(id) {
  var r = bovAluRegistros_.filter(function(x) { return x.id === id; })[0];
  if (!r || r.error_descifrado) return;
  bovCopiarTexto_(r.secreto).then(function() {
    showToast('Copiado. Pégalo solo donde lo necesitas.', 'exito');
    bovFetchAlumno_('copiar', { method: 'POST', body: { id: id } })
      .catch(function() {});
  }).catch(function() {
    showToast('No se pudo copiar. Usa «Ver» y cópialo a mano.', 'error');
  });
}
function bovAluMarcarUsado_(id, usado) {
  bovFetchAlumno_('marcar_usado', {
    method: 'POST', body: { id: id, usado: !!usado }
  }).then(function() { bovAluAbrir_(); })
    .catch(function(err) { showToast(err.message, 'error'); bovAluAbrir_(); });
}
function bovAluEditar_(id) {
  var r = bovAluRegistros_.filter(function(x) { return x.id === id; })[0];
  if (!r) return;
  bovAluEditandoId_ = id;
  document.getElementById('bov-alu-titulo').value = r.titulo || '';
  document.getElementById('bov-alu-usuario').value = r.usuario || '';
  document.getElementById('bov-alu-secreto').value = r.secreto || '';
  document.getElementById('bov-alu-nota').value = r.nota || '';
  document.getElementById('bov-alu-guardar').textContent = 'Guardar cambios';
  document.getElementById('bov-alu-form-titulo').textContent =
    'Editar en ' + BOV_TIPOS_UI[bovAluTipo_];
  document.getElementById('bov-alu-titulo').focus();
}
function bovAluCancelar_() {
  bovAluEditandoId_ = 0;
  ['bov-alu-titulo', 'bov-alu-usuario', 'bov-alu-secreto', 'bov-alu-nota']
    .forEach(function(id) {
      var el = document.getElementById(id);
      if (el) el.value = '';
    });
  var btn = document.getElementById('bov-alu-guardar');
  if (btn) btn.textContent = 'Guardar en mi bóveda';
  var t = document.getElementById('bov-alu-form-titulo');
  if (t) t.textContent = 'Agregar a ' + BOV_TIPOS_UI[bovAluTipo_];
}
function bovAluGuardar_(boton) {
  var acepto = document.getElementById('bov-alu-acepto');
  var datos = {
    id: bovAluEditandoId_ || 0,
    tipo: bovAluTipo_,
    titulo: document.getElementById('bov-alu-titulo').value.trim(),
    usuario: document.getElementById('bov-alu-usuario').value.trim(),
    secreto: document.getElementById('bov-alu-secreto').value,
    nota: document.getElementById('bov-alu-nota').value.trim(),
    acepto_aviso: bovAluAceptado_ || !!(acepto && acepto.checked)
  };
  var estado = document.getElementById('bov-alu-estado');
  bovFetchAlumno_('guardar', { method: 'POST', body: datos, boton: boton })
    .then(function() {
      if (estado) estado.textContent = 'Guardado cifrado en tu bóveda.';
      showToast('Guardado en tu bóveda.', 'exito');
      bovAluCancelar_();
      bovAluAbrir_();
    })
    .catch(function(err) {
      if (estado) estado.textContent = err.message;
      showToast(err.message, 'error');
    });
}
function bovAluEliminar_(id, boton) {
  if (boton && boton.dataset.confirmar !== '1') {
    boton.dataset.confirmar = '1';
    boton.textContent = '¿Seguro? Toca otra vez para eliminar';
    setTimeout(function() {
      if (boton) { boton.dataset.confirmar = ''; boton.textContent = 'Eliminar'; }
    }, 4000);
    return;
  }
  bovFetchAlumno_('eliminar', { method: 'POST', body: { id: id } })
    .then(function() {
      showToast('Registro eliminado de tu bóveda.', 'exito');
      bovAluAbrir_();
    })
    .catch(function(err) { showToast(err.message, 'error'); });
}

/* ---------------- Profesor admin ---------------- */
function bovAjustarVisibilidadAdmin_() {
  var ses = (typeof sesionLeer_ === 'function') ? sesionLeer_() : null;
  var esAdmin = !!ses && String(ses.usuario || '').toLowerCase() === 'josuehl2';
  var nav = document.getElementById('nav-btn-bovedas-alumnos');
  if (nav) nav.style.display = esAdmin ? '' : 'none';
  return esAdmin;
}

function cargarBovedasAlumnos() {
  bovAdmLimpiarSecretos_();
  var estado = document.getElementById('bov-adm-estado');
  if (!bovAjustarVisibilidadAdmin_()) {
    if (estado) estado.textContent = 'Esta sección es solo para el admin de bóvedas.';
    return;
  }
  bovFetchAdmin_('admin_estado', {})
    .then(function(res) {
      if (!res.llave_lista) {
        bovAdmMostrarBloqueo_(
          'La bóveda aún no está activada: falta la llave en el servidor '
          + '(ver README de la Fase 63). Sin llave no se guarda ni se lee nada.');
        return;
      }
      if (res.reautenticado) bovAdmEntrar_(res.segundos_restantes);
      else bovAdmMostrarBloqueo_('');
    })
    .catch(function(err) {
      bovAdmMostrarBloqueo_(err.message);
    });
}

function bovAdmMostrarBloqueo_(mensaje) {
  bovAdmLimpiarSecretos_();
  var bloqueo = document.getElementById('bov-adm-bloqueo');
  var panel = document.getElementById('bov-adm-panel');
  if (bloqueo) bloqueo.style.display = '';
  if (panel) panel.style.display = 'none';
  var estado = document.getElementById('bov-adm-estado');
  if (estado) estado.textContent = mensaje || '';
  var pass = document.getElementById('bov-adm-contrasena');
  if (pass) { pass.value = ''; pass.focus(); }
}

function bovAdmLimpiarSecretos_() {
  bovAdmRegistros_ = [];
  bovAdmVisibles_ = {};
  bovAdmAlumno_ = null;
  var detalle = document.getElementById('bov-adm-detalle');
  if (detalle) detalle.innerHTML = '';
  if (bovAdmTemporizador_) {
    clearInterval(bovAdmTemporizador_);
    bovAdmTemporizador_ = null;
  }
}

function bovAdmEntrar_(segundos) {
  var bloqueo = document.getElementById('bov-adm-bloqueo');
  var panel = document.getElementById('bov-adm-panel');
  if (bloqueo) bloqueo.style.display = 'none';
  if (panel) panel.style.display = '';
  bovAdmReiniciarReloj_(segundos);
  bovAdmCargarGrupos_();
  bovAdmCargarAuditoria_();
}

function bovAdmReiniciarReloj_(segundos) {
  bovAdmSegundos_ = Math.max(0, parseInt(segundos, 10) || 300);
  if (bovAdmTemporizador_) clearInterval(bovAdmTemporizador_);
  bovAdmPintarReloj_();
  bovAdmTemporizador_ = setInterval(function() {
    bovAdmSegundos_--;
    bovAdmPintarReloj_();
    if (bovAdmSegundos_ <= 0) {
      bovAdmMostrarBloqueo_(
        'Se bloqueó por 5 minutos de inactividad. Confirma tu contraseña para seguir.');
    }
  }, 1000);
}
function bovAdmPintarReloj_() {
  var el = document.getElementById('bov-adm-reloj');
  if (!el) return;
  var m = Math.floor(bovAdmSegundos_ / 60);
  var s = bovAdmSegundos_ % 60;
  el.textContent = 'Se bloquea en ' + m + ':' + (s < 10 ? '0' : '') + s
    + ' sin actividad.';
}

function bovAdmReautenticar_(boton) {
  var pass = document.getElementById('bov-adm-contrasena');
  bovFetchAdmin_('admin_reautenticar', {
    method: 'POST',
    body: { contrasena: pass ? pass.value : '' },
    boton: boton
  }).then(function(res) {
    if (pass) pass.value = '';
    if (!res.llave_lista) {
      bovAdmMostrarBloqueo_(
        'Contraseña correcta, pero falta la llave en el servidor '
        + '(ver README de la Fase 63).');
      return;
    }
    bovAdmEntrar_(res.segundos_restantes);
  }).catch(function(err) {
    if (pass) pass.value = '';
    var estado = document.getElementById('bov-adm-estado');
    if (estado) estado.textContent = err.message;
  });
}

function bovAdmBloquear_() {
  bovFetchAdmin_('admin_bloquear', { method: 'POST' })
    .catch(function() {})
    .then(function() {
      bovAdmMostrarBloqueo_('Bóvedas bloqueadas.');
    });
}

function bovAdmCargarGrupos_() {
  bovFetchAdmin_('admin_grupos', {})
    .then(function(res) {
      bovAdmReiniciarReloj_(300);
      var sel = document.getElementById('bov-adm-grupo');
      if (!sel) return;
      sel.innerHTML = '<option value="">Elige nivel y grupo…</option>'
        + (res.grupos || []).map(function(g) {
            var valor = g.nivel + '|' + g.grado;
            return '<option value="' + escaparHtml(valor) + '">'
              + escaparHtml(g.nivel + ' · ' + g.grado)
              + ' (' + g.con_boveda + ' con bóveda de ' + g.alumnos + ')'
              + '</option>';
          }).join('');
    })
    .catch(function(err) { bovAdmError_(err); });
}

function bovAdmCargarAlumnos_() {
  var sel = document.getElementById('bov-adm-grupo');
  var lista = document.getElementById('bov-adm-alumnos');
  if (!sel || !sel.value) {
    if (lista) lista.innerHTML = '';
    return;
  }
  var partes = sel.value.split('|');
  var incluirBaja = document.getElementById('bov-adm-incluir-baja');
  bovFetchAdmin_('admin_alumnos', {
    params: {
      nivel: partes[0], grado: partes.slice(1).join('|'),
      incluir_baja: incluirBaja && incluirBaja.checked ? '1' : ''
    }
  }).then(function(res) {
    bovAdmReiniciarReloj_(300);
    if (!lista) return;
    if (!(res.alumnos || []).length) {
      lista.innerHTML = '<p class="desc">Sin alumnos en este grupo.</p>';
      return;
    }
    lista.innerHTML = res.alumnos.map(function(a) {
      return '<div class="bov-adm-fila"><span>'
        + escaparHtml(a.apellidos + ' ' + a.nombre)
        + (Number(a.activo) === 1 ? '' : ' <span class="desc">(baja)</span>')
        + ' · ' + a.registros + ' registro(s)</span>'
        + '<button type="button" class="btn-alumno-sec" '
        + 'onclick="bovAdmAbrirAlumno_(' + a.id + ')">Abrir bóveda</button></div>';
    }).join('');
  }).catch(function(err) { bovAdmError_(err); });
}

function bovAdmAbrirAlumno_(alumnoId) {
  bovFetchAdmin_('admin_abrir', {
    method: 'POST', body: { alumno_id: alumnoId }
  }).then(function(res) {
    bovAdmReiniciarReloj_(300);
    bovAdmAlumno_ = res.alumno;
    bovAdmRegistros_ = res.registros || [];
    bovAdmVisibles_ = {};
    bovAdmPintarDetalle_();
    bovAdmCargarAuditoria_();
  }).catch(function(err) { bovAdmError_(err); });
}

function bovAdmPintarDetalle_() {
  var detalle = document.getElementById('bov-adm-detalle');
  if (!detalle || !bovAdmAlumno_) return;
  var html = '<h3>Bóveda de ' + escaparHtml(bovAdmAlumno_.nombre)
    + ' <span class="desc">(' + escaparHtml(bovAdmAlumno_.nivel + ' · '
    + bovAdmAlumno_.grado) + ')</span></h3>'
    + '<p class="desc">Cada apertura y copia queda en auditoría, sin el secreto.</p>';
  if (!bovAdmRegistros_.length) {
    html += '<p class="desc">Este alumno aún no guarda nada.</p>';
  }
  html += bovAdmRegistros_.map(function(r) {
    var visible = !!bovAdmVisibles_[r.id];
    return '<article class="card bov-registro">'
      + '<h4>' + escaparHtml(BOV_TIPOS_UI[r.tipo] || r.tipo)
      + ' · ' + escaparHtml(r.titulo)
      + (r.tipo === 'codigo_google' && r.usado ? ' <span class="desc">(usado)</span>' : '')
      + '</h4>'
      + (r.usuario ? '<p class="desc">Usuario: ' + escaparHtml(r.usuario) + '</p>' : '')
      + '<p>' + (r.error_descifrado
          ? '<span class="desc">No se pudo leer este registro.</span>'
          : '<code class="bov-secreto">'
            + escaparHtml(visible ? r.secreto : '••••••••') + '</code>') + '</p>'
      + (r.nota ? '<p class="desc">' + escaparHtml(r.nota) + '</p>' : '')
      + '<div class="msg-lectura-acciones">'
      + '<button type="button" class="btn-alumno-sec" onclick="bovAdmVer_(' + r.id + ')">'
      + (visible ? 'Ocultar' : 'Ver') + '</button>'
      + '<button type="button" class="btn-alumno-sec" onclick="bovAdmCopiar_(' + r.id + ')">Copiar</button>'
      + '<button type="button" class="btn-alumno-sec" id="bov-adm-eliminar-' + r.id
      + '" onclick="bovAdmEliminar_(' + r.id + ', this)">Eliminar</button>'
      + '</div></article>';
  }).join('');
  detalle.innerHTML = html;
}

function bovAdmVer_(id) {
  bovAdmVisibles_[id] = !bovAdmVisibles_[id];
  bovAdmReiniciarReloj_(300);
  bovAdmPintarDetalle_();
}
function bovAdmCopiar_(id) {
  var r = bovAdmRegistros_.filter(function(x) { return x.id === id; })[0];
  if (!r || r.error_descifrado) return;
  bovCopiarTexto_(r.secreto).then(function() {
    showToast('Copiado.', 'exito');
    bovAdmReiniciarReloj_(300);
    bovFetchAdmin_('admin_copiar', { method: 'POST', body: { id: id } })
      .catch(function(err) { bovAdmError_(err); });
  }).catch(function() {
    showToast('No se pudo copiar. Usa «Ver» y cópialo a mano.', 'error');
  });
}
function bovAdmEliminar_(id, boton) {
  if (boton && boton.dataset.confirmar !== '1') {
    boton.dataset.confirmar = '1';
    boton.textContent = '¿Seguro? Toca otra vez para eliminar';
    setTimeout(function() {
      if (boton) { boton.dataset.confirmar = ''; boton.textContent = 'Eliminar'; }
    }, 4000);
    return;
  }
  bovFetchAdmin_('admin_eliminar', { method: 'POST', body: { id: id } })
    .then(function() {
      showToast('Registro eliminado (retención manual).', 'exito');
      if (bovAdmAlumno_) bovAdmAbrirAlumno_(bovAdmAlumno_.id);
    })
    .catch(function(err) { bovAdmError_(err); });
}

function bovAdmCargarAuditoria_() {
  bovFetchAdmin_('admin_auditoria', {})
    .then(function(res) {
      var el = document.getElementById('bov-adm-auditoria');
      if (!el) return;
      var filas = res.auditoria || [];
      el.innerHTML = filas.length ? filas.map(function(a) {
        return '<div class="bov-adm-fila"><span>'
          + escaparHtml(a.creado_en) + ' · '
          + escaparHtml(a.actor_tipo) + ' ' + escaparHtml(a.actor) + ' · '
          + escaparHtml(a.accion)
          + (a.alumno_nombre ? ' · ' + escaparHtml(a.alumno_nombre) : '')
          + (a.detalle ? ' · ' + escaparHtml(a.detalle) : '')
          + '</span></div>';
      }).join('') : '<p class="desc">Sin accesos todavía.</p>';
    })
    .catch(function() {});
}

function bovAdmError_(err) {
  if (err && err.status === 403) {
    bovAdmMostrarBloqueo_(err.message);
    return;
  }
  showToast(err.message, 'error');
}

/* Al salir de la vista admin se limpian los secretos de pantalla. */
document.addEventListener('DOMContentLoaded', function() {
  bovAjustarVisibilidadAdmin_();
  bovAjustarVisibilidadAlumno_();
});

/* ==========================================================================
   app-reloj.js — Reloj en vivo, Gestión Escolar V 3.0 (Fase 1)
   Versión mínima de AppReloj.js.html (V 2.16, V 2.22) para la Fase 1:
   solo el reloj digital en 24 h del encabezado y el reloj + fecha de
   Inicio. La clase activa / próxima clase ya viene calculada por el
   servidor en api/inicio.php (clase_texto); aquí solo se muestra.

   La hora se calcula en el dispositivo (como en la V 2.16); el servidor
   decide la clase activa con su propia hora. Si el reloj del dispositivo
   está mal, la clase mostrada puede no coincidir con la hora en pantalla.
   ========================================================================== */

var REL_DIAS_SEMANA = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
var REL_MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
var relIntervaloEncabezado_ = null;
var relIntervaloInicio_ = null;

function relDosDigitos_(n) { return (n < 10 ? '0' : '') + n; }

/* "HH:MM:SS" en 24 h (igual que relFormatoHora_ con formato '24'). */
function relFormatoHora24_(fecha) {
  return relDosDigitos_(fecha.getHours()) + ':' + relDosDigitos_(fecha.getMinutes()) + ':' + relDosDigitos_(fecha.getSeconds());
}

/* "h:MM:SS AM/PM" en 12 h (V 2.22). */
function relFormatoHora12_(fecha) {
  var h = fecha.getHours() % 12;
  if (h === 0) h = 12;
  return h + ':' + relDosDigitos_(fecha.getMinutes()) + ':' + relDosDigitos_(fecha.getSeconds())
    + ' ' + (fecha.getHours() < 12 ? 'AM' : 'PM');
}

function relFormatoHora_(fecha, formato) {
  return formato === '12' ? relFormatoHora12_(fecha) : relFormatoHora24_(fecha);
}

/* Configuración del reloj del encabezado (V 2.22, Fase 5): se lee de
   api/configuracion.php al entrar a la app; por defecto digital/24h. */
var relConfigEncabezado_ = { tipo: 'digital', formato: '24' };
var relModoEncabezado_ = '';   /* modo dibujado ahora ('digital' o 'analogico') */

/* Carátula analógica compacta (SVG 40x40): 12 marcas y manecillas de
   hora, minuto y segundo (ids ra-hora, ra-minuto, ra-segundo).
   Igual que relSvgAnalogico_() en AppReloj.js.html (V 2.22). */
function relSvgAnalogico_() {
  var marcas = '';
  for (var i = 0; i < 12; i++) {
    var ang = i * 30 * Math.PI / 180;
    var larga = (i % 3 === 0);
    var r1 = larga ? 13.5 : 15;
    var x1 = (20 + r1 * Math.sin(ang)).toFixed(1);
    var y1 = (20 - r1 * Math.cos(ang)).toFixed(1);
    var x2 = (20 + 17.5 * Math.sin(ang)).toFixed(1);
    var y2 = (20 - 17.5 * Math.cos(ang)).toFixed(1);
    marcas += '<line x1="' + x1 + '" y1="' + y1 + '" x2="' + x2 + '" y2="' + y2 + '" class="ra-marca' + (larga ? ' ra-marca-larga' : '') + '"/>';
  }
  return '<svg class="reloj-analogico" viewBox="0 0 40 40" width="40" height="40" aria-label="Reloj analógico">'
    + '<circle cx="20" cy="20" r="18.5" class="ra-caratula"/>' + marcas
    + '<line id="ra-hora" x1="20" y1="20" x2="20" y2="11" class="ra-manecilla-hora"/>'
    + '<line id="ra-minuto" x1="20" y1="20" x2="20" y2="7.5" class="ra-manecilla-minuto"/>'
    + '<line id="ra-segundo" x1="20" y1="20" x2="20" y2="6.5" class="ra-manecilla-segundo"/>'
    + '<circle cx="20" cy="20" r="1.6" class="ra-centro"/></svg>';
}

/* Dibuja el reloj del encabezado según la configuración guardada.
   El SVG analógico se construye una sola vez; cada segundo solo se
   giran las manecillas. */
function relActualizarRelojEncabezado_(ahora) {
  var cont = document.getElementById('rel-reloj-encabezado');
  if (!cont) return;
  var tipo = relConfigEncabezado_.tipo === 'analogico' ? 'analogico' : 'digital';
  if (tipo === 'analogico') {
    if (relModoEncabezado_ !== 'analogico') {
      cont.innerHTML = relSvgAnalogico_();
      relModoEncabezado_ = 'analogico';
    }
    var h = document.getElementById('ra-hora');
    var m = document.getElementById('ra-minuto');
    var s = document.getElementById('ra-segundo');
    if (h) h.setAttribute('transform', 'rotate(' + (((ahora.getHours() % 12) + ahora.getMinutes() / 60) * 30) + ' 20 20)');
    if (m) m.setAttribute('transform', 'rotate(' + ((ahora.getMinutes() + ahora.getSeconds() / 60) * 6) + ' 20 20)');
    if (s) s.setAttribute('transform', 'rotate(' + (ahora.getSeconds() * 6) + ' 20 20)');
  } else {
    if (relModoEncabezado_ !== 'digital') {
      cont.textContent = '';
      relModoEncabezado_ = 'digital';
    }
    cont.textContent = relFormatoHora_(ahora, relConfigEncabezado_.formato);
  }
}

/* Aplica una configuración de reloj nueva al encabezado sin recargar
   la página (la llama Configuración después de guardar). */
function relAplicarConfig_(tipo, formato) {
  relConfigEncabezado_.tipo = (tipo === 'analogico') ? 'analogico' : 'digital';
  relConfigEncabezado_.formato = (formato === '12') ? '12' : '24';
  relModoEncabezado_ = '';
  relActualizarRelojEncabezado_(new Date());
}

function relActualizarEncabezado_() {
  relActualizarRelojEncabezado_(new Date());
}

/* V 2.22: reloj del encabezado (visible en todas las vistas). */
function relIniciarEncabezado_() {
  if (relIntervaloEncabezado_) return;
  relActualizarEncabezado_();
  relIntervaloEncabezado_ = setInterval(relActualizarEncabezado_, 1000);
  /* Leer la configuración guardada; si falla, se queda digital/24h. */
  if (typeof apiFetch === 'function') {
    apiFetch('configuracion', { params: { accion: 'obtener' } })
      .then(function(cfg) {
        if (cfg) relAplicarConfig_(cfg.relojTipo, cfg.relojFormato);
      })
      .catch(function() {});
  }
}

/* "lunes, 7 de diciembre de 2026" (minúsculas, como en la V 2.16). */
function relFormatoFecha_(fecha) {
  return REL_DIAS_SEMANA[fecha.getDay()].toLowerCase() + ', ' + fecha.getDate()
    + ' de ' + REL_MESES[fecha.getMonth()] + ' de ' + fecha.getFullYear();
}

function relActualizarInicio_() {
  var reloj = document.getElementById('rel-reloj-inicio');
  var fecha = document.getElementById('rel-fecha-inicio');
  var ahora = new Date();
  if (reloj) reloj.textContent = relFormatoHora24_(ahora);
  if (fecha) fecha.textContent = relFormatoFecha_(ahora);
}

/* V 2.16: reloj en vivo + fecha en Inicio (se llama al entrar a Inicio). */
function relIniciar_() {
  if (relIntervaloInicio_) return;
  relActualizarInicio_();
  relIntervaloInicio_ = setInterval(relActualizarInicio_, 1000);
}

/* Muestra el texto de clase activa / próxima clase que calculó el
   servidor (api/inicio.php, campo clase_texto). */
function relMostrarClaseInicio_(texto) {
  var el = document.getElementById('rel-clase-inicio');
  if (!el) return;
  el.textContent = texto || 'Sin horarios registrados.';
}

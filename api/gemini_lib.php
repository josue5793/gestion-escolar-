<?php
/* =========================================================================
   api/gemini_lib.php — Gestión Escolar V 3.0 (Fase 5, corregido Fase 6)
   Ayudante compartido para llamar a Gemini (Google AI) por cURL
   directo, sin Composer.

   Este archivo solo define funciones; NO ejecuta nada al incluirlo
   (no exige sesión ni responde), para que api/gemini.php y
   api/planeacion.php puedan usarlo sin que el despacho de uno
   interfiera con el otro.

   La llave vive en config.php como GEMINI_API_KEY (el valor real lo
   pone Josué a mano en el File Manager, como las credenciales de
   Google). Aquí va solo el placeholder con guarda defined(), para
   que si config.php ya la define, esa valga. NUNCA poner el valor
   real en este archivo.

   Modelo (7 dic 2026): gemini-2.5-flash, en la constante GEMINI_MODELO
   (una sola, fácil de cambiar). Antes era gemini-3.8-flash, que en
   dic 2026 estaba saturado en Google (503 y latencias de 60-80 s
   documentadas en el foro oficial): con 60 s de timeout y sin
   reintentos la app se rendía antes de que Google respondiera
   (0 de 5 funciones en la prueba total del 7 dic 2026).

   Reintentos y timeout (Fase 6, 7 dic 2026): gem_llamar_() reintenta
   hasta 3 veces solo los fallos transitorios (timeout de cURL 28 y
   HTTP 429/500/502/503/504), con espera creciente (2 s, 5 s). El
   timeout por intento es de hasta 120 s, PERO el tiempo total de
   todos los intentos se limita a lo que PHP permite: en InfinityFree
   gratis max_execution_time es 60 s, set_time_limit() está
   deshabilitado y el proxy del servidor también corta la petición
   a los 60 s, así que un timeout de 120 s no sirve ahí (el script
   moriría con un 502 en vez de devolver un error claro). Por eso el
   presupuesto total se calcula de ini_get('max_execution_time')
   menos 10 s de margen (50 s en el hosting gratis) y solo se
   reintenta si queda tiempo suficiente. En un hosting con más
   margen, el timeout por intento sí llega a 120 s.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

if (!defined('GEMINI_API_KEY')) define('GEMINI_API_KEY', 'PON_AQUI_TU_LLAVE_GEMINI');

/* Modelo de Gemini: un solo lugar para cambiarlo. */
if (!defined('GEMINI_MODELO')) define('GEMINI_MODELO', 'gemini-2.5-flash');
if (!defined('GEMINI_MODELO_URL')) define('GEMINI_MODELO_URL', 'https://generativelanguage.googleapis.com/v1beta/models/' . GEMINI_MODELO . ':generateContent');

/* Reintentos: hasta 3 intentos, esperas crecientes entre intentos. */
if (!defined('GEMINI_MAX_INTENTOS')) define('GEMINI_MAX_INTENTOS', 3);
if (!defined('GEMINI_ESPERAS')) define('GEMINI_ESPERAS', [2, 5]);
/* Timeout máximo por intento (techo; el presupuesto total manda). */
if (!defined('GEMINI_TIMEOUT_INTENTO')) define('GEMINI_TIMEOUT_INTENTO', 120);
/* Margen de seguridad: la llamada debe terminar este tiempo antes
   de que PHP mate el script, para devolver un error claro y no un 502. */
if (!defined('GEMINI_MARGEN_SEGURIDAD')) define('GEMINI_MARGEN_SEGURIDAD', 10);

/* ¿Hay una llave de Gemini guardada en config.php? (sin devolverla). */
function gem_configurada_() {
    $c = defined('GEMINI_API_KEY') ? (string)GEMINI_API_KEY : '';
    return trim($c) !== '' && trim($c) !== 'PON_AQUI_TU_LLAVE_GEMINI';
}

function gem_exigir_configurada_() {
    if (!gem_configurada_()) {
        responder_error('Gemini no está configurado. Guarda la llave en config.php (GEMINI_API_KEY); los pasos están en el README de la Fase 5. Mientras tanto puedes escribir el texto a mano.', 400);
    }
}

/* Presupuesto total (segundos) para todos los intentos de una llamada.
   En InfinityFree gratis el límite de PHP es 60 s y no se puede subir
   (set_time_limit está deshabilitado), así que el presupuesto es 50 s.
   Si el hosting no declara límite (0), se usa 50 s igualmente porque
   el proxy del hosting gratis también corta la petición a los 60 s. */
function gem_presupuesto_segundos_() {
    $limite = (int)ini_get('max_execution_time');
    if ($limite > 0) return max(20, $limite - GEMINI_MARGEN_SEGURIDAD);
    return 50;
}

/* Llama a Gemini con un prompt y devuelve el texto generado.
   Igual que gemLlamar_() en GeminiService.js: errores traducidos
   (400/403 llave inválida, 404 modelo retirado, 429 cuota).
   Reintenta los fallos transitorios (timeout y sobrecarga de Google)
   mientras quede tiempo dentro del presupuesto; los errores de llave,
   modelo o datos no se reintentan. */
function gem_llamar_($prompt) {
    gem_exigir_configurada_();
    if (!function_exists('curl_init')) {
        throw new Exception('cURL no está disponible en este hosting.');
    }
    $presupuesto = gem_presupuesto_segundos_();
    $inicio = microtime(true);
    $ultimoError = null;
    for ($intento = 1; $intento <= GEMINI_MAX_INTENTOS; $intento++) {
        $restante = $presupuesto - (microtime(true) - $inicio);
        if ($restante < 15) break; // no queda tiempo para un intento útil
        $timeout = (int)min(GEMINI_TIMEOUT_INTENTO, $restante);
        $ch = curl_init(GEMINI_MODELO_URL . '?key=' . rawurlencode((string)GEMINI_API_KEY));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        $cuerpo = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($cuerpo !== false && $http >= 200 && $http < 300) {
            $datos = json_decode($cuerpo, true);
            $texto = '';
            if (is_array($datos) && isset($datos['candidates'][0]['content']['parts'][0]['text'])) {
                $texto = trim((string)$datos['candidates'][0]['content']['parts'][0]['text']);
            }
            if ($texto === '') throw new Exception('Gemini no devolvió ningún texto. Inténtalo de nuevo.');
            return $texto;
        }

        /* Clasifica el fallo: solo el timeout y la sobrecarga/cuota
           de Google se reintentan; lo demás es definitivo. */
        $reintentable = false;
        if ($cuerpo === false) {
            if ($errno === 28) {
                $reintentable = true;
                $mensaje = 'Gemini está tardando demasiado en responder (el modelo está saturado). Inténtalo de nuevo en un momento.';
            } else {
                $mensaje = 'No se pudo conectar con Gemini (' . $err . '). Revisa tu conexión e inténtalo de nuevo.';
            }
        } elseif ($http === 400 || $http === 403) {
            $mensaje = 'La llave de Gemini no es válida o no tiene permiso. Revísala en Configuración (config.php, GEMINI_API_KEY).';
        } elseif ($http === 404) {
            $mensaje = 'El modelo de Gemini configurado ya no está disponible (error 404). Actualiza el modelo en el código de la app.';
        } elseif ($http === 429) {
            $reintentable = true;
            $mensaje = 'Gemini alcanzó su límite de uso (cuota). Espera un momento e inténtalo de nuevo.';
        } elseif ($http === 500 || $http === 502 || $http === 503 || $http === 504) {
            $reintentable = true;
            $mensaje = 'Gemini está sobrecargado en este momento. Espera un momento e inténtalo de nuevo.';
        } else {
            $mensaje = 'Gemini devolvió un error (código ' . $http . '). Inténtalo de nuevo.';
        }
        $ultimoError = new Exception($mensaje);
        if (!$reintentable) throw $ultimoError;
        /* ¿Queda tiempo para otro intento (con su espera)? Si no, se
           rinde con el mensaje claro en vez de morir por el límite
           de PHP (que daría un 502 sin explicación). */
        $restante = $presupuesto - (microtime(true) - $inicio);
        $espera = GEMINI_ESPERAS[$intento - 1] ?? 5;
        if ($intento >= GEMINI_MAX_INTENTOS || $restante < 15 + $espera) break;
        sleep($espera);
    }
    throw $ultimoError !== null ? $ultimoError : new Exception('Gemini no respondió. Inténtalo de nuevo.');
}

/* Largo de un texto con la guarda de mbstring (el servidor no tiene
   la extensión; sin la guarda, mb_strlen lanza un Error fatal y el
   servidor responde HTTP 502, como pasó con Observaciones el 7 dic). */
function gem_largo_($s) {
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

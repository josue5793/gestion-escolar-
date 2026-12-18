<?php
/* ==========================================================================
   api/boveda-alumnos-lib.php — Fase 63, Bóveda de alumnos (lógica pura)

   Funciones sin base de datos ni sesión, para poder probarlas solas
   (prueba-fase63.php): cifrado AES-256-GCM por registro, validación de
   campos, niveles que aplican y vigencia de la reautenticación admin.

   La llave maestra vive FUERA de la base de datos, en config.php del
   servidor como BOVEDA_ALUMNOS_LLAVE (base64 de 32 bytes). Aquí nunca
   hay una llave real: si falta o es inválida, bov_llave_() devuelve
   null y el endpoint deshabilita el módulo con aviso seguro.
   ========================================================================== */

define('BOV_ADMIN_USUARIO', 'josuehl2');
define('BOV_REAUTH_SEGUNDOS', 300);          /* 5 min de inactividad */
define('BOV_MAX_REGISTROS_ALUMNO', 100);
define('BOV_TIPOS', ['codigo_google', 'contrasena', 'nota']);

/* Normaliza texto para comparar niveles (minúsculas, sin acentos). */
/* Largo/corte/minúsculas sin depender de mbstring (patrón del
   proyecto: el hosting puede no traer la extensión). */
function bov_largo_($texto) {
    return function_exists('mb_strlen')
        ? bov_largo_((string)$texto) : strlen((string)$texto);
}
function bov_cortar_($texto, $max) {
    return function_exists('mb_substr')
        ? mb_substr((string)$texto, 0, $max, 'UTF-8')
        : substr((string)$texto, 0, $max);
}
function bov_normalizar_($texto) {
    $t = function_exists('mb_strtolower')
        ? mb_strtolower(trim((string)$texto), 'UTF-8')
        : strtolower(trim((string)$texto));
    $t = strtr($t, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        'ü' => 'u', 'ñ' => 'n',
    ]);
    return $t;
}

/* Solo Secundaria y Bachillerato/Preparatoria (decisión de Josué).
   Primaria, Preescolar y cualquier otro nivel quedan fuera. */
function bov_nivel_aplica_($nivel) {
    $n = bov_normalizar_($nivel);
    return in_array($n, ['secundaria', 'bachillerato', 'preparatoria'], true);
}

/* Solo el usuario josuehl2 es admin de bóvedas: ni master, ni otros
   maestros, ni dirección. Comparación sin distinguir mayúsculas,
   como el login. */
function bov_es_admin_($usuario) {
    return bov_normalizar_($usuario) === BOV_ADMIN_USUARIO;
}

/* Llave maestra desde config.php: base64 estricto de exactamente
   32 bytes. Cualquier otra cosa (ausente, vacía, corta) = null. */
function bov_llave_() {
    if (!defined('BOVEDA_ALUMNOS_LLAVE')) return null;
    $valor = trim((string)BOVEDA_ALUMNOS_LLAVE);
    if ($valor === '') return null;
    $llave = base64_decode($valor, true);
    if ($llave === false || strlen($llave) !== 32) return null;
    return $llave;
}

/* Datos asociados del cifrado: atan el registro a su alumno, tipo e
   id, para que un cifrado no se pueda trasplantar a otro alumno. */
function bov_aad_($alumnoId, $tipo, $registroId, $campo = 'secreto') {
    return 'boveda-alumnos|v1|' . (int)$alumnoId . '|' . $tipo
        . '|' . (int)$registroId . '|' . $campo;
}

/* Cifra con AES-256-GCM, IV aleatorio de 12 bytes y etiqueta de 16.
   Devuelve base64(iv | etiqueta | cifrado) o null si algo falla. */
function bov_cifrar_($llave, $textoPlano, $aad) {
    if (!is_string($llave) || strlen($llave) !== 32) return null;
    try {
        $iv = random_bytes(12);
    } catch (Exception $e) {
        return null;
    }
    $etiqueta = '';
    $cifrado = openssl_encrypt(
        (string)$textoPlano, 'aes-256-gcm', $llave,
        OPENSSL_RAW_DATA, $iv, $etiqueta, (string)$aad, 16
    );
    if ($cifrado === false || strlen($etiqueta) !== 16) return null;
    return base64_encode($iv . $etiqueta . $cifrado);
}

/* Descifra lo que bov_cifrar_() produjo. Si la llave, el AAD o el
   contenido no coinciden, GCM lo detecta y devuelve null (nunca un
   texto a medias). */
function bov_descifrar_($llave, $guardado, $aad) {
    if (!is_string($llave) || strlen($llave) !== 32) return null;
    $bin = base64_decode((string)$guardado, true);
    if ($bin === false || strlen($bin) < 28) return null;
    $iv = substr($bin, 0, 12);
    $etiqueta = substr($bin, 12, 16);
    $cifrado = substr($bin, 28);
    $plano = openssl_decrypt(
        $cifrado, 'aes-256-gcm', $llave,
        OPENSSL_RAW_DATA, $iv, $etiqueta, (string)$aad
    );
    return $plano === false ? null : $plano;
}

/* ¿La reautenticación admin sigue vigente? $hasta es la marca de
   tiempo límite guardada en sesión; cada acción admin la renueva
   (5 minutos de INACTIVIDAD, no desde que entró). */
function bov_reauth_vigente_($hasta, $ahora = null) {
    if ($ahora === null) $ahora = time();
    return is_numeric($hasta) && (int)$hasta > (int)$ahora;
}

/* Valida y limpia un registro entrante. Devuelve
   ['ok'=>true,'datos'=>[...]] o ['ok'=>false,'error'=>'...'].
   El secreto de una nota es su contenido (más largo); el de códigos
   y contraseñas es corto. Nada de esto se registra en auditoría. */
function bov_validar_registro_($datos) {
    if (!is_array($datos)) {
        return ['ok' => false, 'error' => 'Datos incompletos.'];
    }
    $tipo = trim((string)($datos['tipo'] ?? ''));
    if (!in_array($tipo, BOV_TIPOS, true)) {
        return ['ok' => false, 'error' => 'Tipo de registro no válido.'];
    }
    $titulo = trim((string)($datos['titulo'] ?? ''));
    if ($titulo === '' || bov_largo_($titulo) > 120) {
        return ['ok' => false, 'error' => 'Escribe un título corto (máximo 120 caracteres).'];
    }
    $usuario = trim((string)($datos['usuario'] ?? ''));
    if (bov_largo_($usuario) > 190) {
        return ['ok' => false, 'error' => 'El usuario es demasiado largo.'];
    }
    if ($tipo === 'nota') $usuario = '';
    $secreto = (string)($datos['secreto'] ?? '');
    $maxSecreto = ($tipo === 'nota') ? 5000 : 500;
    if (trim($secreto) === '' || bov_largo_($secreto) > $maxSecreto) {
        return ['ok' => false, 'error' => $tipo === 'nota'
            ? 'Escribe el contenido de la nota (máximo 5000 caracteres).'
            : 'Escribe el código o contraseña (máximo 500 caracteres).'];
    }
    $nota = trim((string)($datos['nota'] ?? ''));
    if ($tipo === 'nota') $nota = '';
    if (bov_largo_($nota) > 2000) {
        return ['ok' => false, 'error' => 'La nota es demasiado larga (máximo 2000 caracteres).'];
    }
    return ['ok' => true, 'datos' => [
        'tipo' => $tipo,
        'titulo' => $titulo,
        'usuario' => $usuario,
        'secreto' => $secreto,
        'nota' => $nota,
    ]];
}

/* Detalle seguro para auditoría: tipo y título, jamás el secreto,
   el usuario ni el contenido de la nota. */
function bov_detalle_audit_($tipo, $titulo) {
    $detalle = $tipo . ' · ' . bov_cortar_(trim((string)$titulo), 100);
    return bov_cortar_($detalle, 255);
}

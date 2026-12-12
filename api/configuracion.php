<?php
/* =========================================================================
   api/configuracion.php — Gestión Escolar V 3.1 (Fase 5, Configuración;
   Fase 7, Datos de la escuela por nivel; Fase 9)
   Configuración de la app guardada en la tabla `configuracion`
   (clave/valor, ver api/config_store.php).

   Equivalente en PHP a ConfigService.js (V 1.7, V 2.15, V 2.21, V 2.22)
   de Apps Script, adaptado a lo que la app PHP usa de verdad:
   - Reloj del encabezado: tipo analógico/digital y formato 24h/12h
     (V 2.22). Por defecto digital, 24 h.
   - Periodo activo: el periodo que se propone por defecto en los
     formularios (por defecto 'Segundo Trimestre'). La lista de
     periodos vive en la tabla `periodos` (Fase 0); aquí también se
     puede agregar un periodo nuevo (solo master).
   - Gemini: solo el estado (configurada sí/no, sin devolver la llave).
     La llave se pone a mano en config.php (GEMINI_API_KEY).
   - Logo: solo si hay uno guardado (el archivo y la subida están en
     api/logo.php).
   - Esquemas de evaluación: resumen de lectura (nivel, rasgos y pesos)
     de la tabla `esquemas_calificacion`. NO se editan aquí: se editan
     en Calificaciones (Fase 3), para no duplicar la lógica.
   - Datos de la escuela (Fase 7): nombre, CCT y directora por nivel
     (claves escuela_<nivel>_nombre/cct/directora). Se usan en el
     encabezado y las firmas del Doc de la planeación mensual. Primaria
     tiene valores por defecto (las constantes de abajo, mismo valor
     que en api/planeacion.php); los demás niveles quedan vacíos hasta
     que Josué guarde sus datos. Nunca se inventan CCT ni nombres.

   Acciones (?accion=...):
   - obtener               (GET, sesión): reloj, periodo activo,
     periodos, gemini configurada, logo (sí/no), esquemas por nivel.
   - guardar_reloj         (POST, master): {tipo, formato}.
   - guardar_periodo_activo(POST, master): {periodo}.
   - agregar_periodo       (POST, master): {nombre}.
   - guardar_escuela       (POST, master, Fase 7): {escuela:
     {preescolar:{nombre,cct,directora}, primaria:{...},
      secundaria:{...}, bachillerato:{...}}}.
   Solo consultas preparadas (sin concatenar valores en el SQL).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/config_store.php';
require_once __DIR__ . '/gemini_lib.php';

/* Datos de la escuela de Primaria por defecto (mismo valor en
   api/planeacion.php: si cambia en un lado, cambia en el otro). */
define('CFG_ESCUELA_PRIMARIA_NOMBRE', 'ESCUELA PRIMARIA CENTRO ESCOLAR VERACRUZ');
define('CFG_ESCUELA_PRIMARIA_CCT', '30PPR3612P');
define('CFG_ESCUELA_PRIMARIA_DIRECTORA', 'Lic. Luz María Vázquez Castelán');
$CFG_ESCUELA_NIVELES = ['preescolar', 'primaria', 'secundaria', 'bachillerato'];

$accion = trim((string)($_GET['accion'] ?? ''));

exigir_login();

function cfg_leer_json() {
    $raw = file_get_contents('php://input');
    $datos = json_decode($raw, true);
    return is_array($datos) ? $datos : [];
}

/* Tipo de reloj válido o 'digital' si no lo es (V 2.22). */
function cfg_reloj_tipo_valido_($tipo) {
    $t = function_exists('mb_strtolower')
        ? mb_strtolower(trim((string)$tipo), 'UTF-8')
        : strtolower(trim((string)$tipo));
    return ($t === 'analogico' || $t === 'digital') ? $t : 'digital';
}

/* Formato digital válido o '24' si no lo es (V 2.22). */
function cfg_reloj_formato_valido_($formato) {
    $f = trim((string)$formato);
    return ($f === '12' || $f === '24') ? $f : '24';
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* ==================== obtener (GET) ==================== */
if ($accion === 'obtener' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $cfg = cfg_leer_varias_(['reloj_tipo', 'reloj_formato', 'periodo_activo', 'logo_drive_id']);
        /* Fase 7: datos de la escuela por nivel. */
        $clavesEscuela = [];
        foreach ($GLOBALS['CFG_ESCUELA_NIVELES'] as $nv) {
            $clavesEscuela[] = 'escuela_' . $nv . '_nombre';
            $clavesEscuela[] = 'escuela_' . $nv . '_cct';
            $clavesEscuela[] = 'escuela_' . $nv . '_directora';
        }
        $cfgEscuela = cfg_leer_varias_($clavesEscuela);
        $escuelas = [];
        foreach ($GLOBALS['CFG_ESCUELA_NIVELES'] as $nv) {
            $nombre = trim($cfgEscuela['escuela_' . $nv . '_nombre']);
            $cct = trim($cfgEscuela['escuela_' . $nv . '_cct']);
            $directora = trim($cfgEscuela['escuela_' . $nv . '_directora']);
            if ($nv === 'primaria') {
                if ($nombre === '') $nombre = CFG_ESCUELA_PRIMARIA_NOMBRE;
                if ($cct === '') $cct = CFG_ESCUELA_PRIMARIA_CCT;
                if ($directora === '') $directora = CFG_ESCUELA_PRIMARIA_DIRECTORA;
            }
            $escuelas[$nv] = ['nombre' => $nombre, 'cct' => $cct, 'directora' => $directora];
        }
        $periodos = $pdo->query('SELECT nombre FROM periodos ORDER BY id')
            ->fetchAll(PDO::FETCH_COLUMN);
        $periodoActivo = trim($cfg['periodo_activo']);
        if ($periodoActivo === '') $periodoActivo = 'Segundo Trimestre';
        $filasEsq = $pdo->query(
            'SELECT nivel, rasgo, valor FROM esquemas_calificacion ORDER BY nivel, id'
        )->fetchAll();
        $esquemas = [];
        foreach ($filasEsq as $f) {
            $esquemas[$f['nivel']][] = [
                'rasgo' => $f['rasgo'],
                'valor' => (int)$f['valor'],
            ];
        }
    } catch (Exception $e) {
        responder_error('No se pudo leer la configuración.', 500);
    }
    responder_json([
        'ok' => true,
        'relojTipo' => cfg_reloj_tipo_valido_($cfg['reloj_tipo'] !== '' ? $cfg['reloj_tipo'] : 'digital'),
        'relojFormato' => cfg_reloj_formato_valido_($cfg['reloj_formato'] !== '' ? $cfg['reloj_formato'] : '24'),
        'periodoActivo' => $periodoActivo,
        'periodos' => $periodos,
        'geminiConfigurada' => gem_configurada_(),
        'logoHay' => trim($cfg['logo_drive_id']) !== '',
        'esquemas' => $esquemas,
        'escuelas' => $escuelas,
    ]);
}

/* ==================== guardar_reloj (POST, master) ==================== */
if ($accion === 'guardar_reloj' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_login(true);
    $datos = cfg_leer_json();
    $tipo = cfg_reloj_tipo_valido_($datos['tipo'] ?? '');
    $formato = cfg_reloj_formato_valido_($datos['formato'] ?? '');
    try {
        cfg_guardar_('reloj_tipo', $tipo);
        cfg_guardar_('reloj_formato', $formato);
    } catch (Exception $e) {
        responder_error('No se pudo guardar el reloj.', 500);
    }
    responder_json(['ok' => true, 'relojTipo' => $tipo, 'relojFormato' => $formato]);
}

/* ==================== guardar_periodo_activo (POST, master) ==================== */
if ($accion === 'guardar_periodo_activo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_login(true);
    $datos = cfg_leer_json();
    $periodo = trim((string)($datos['periodo'] ?? ''));
    if ($periodo === '') responder_error('Elige el periodo activo.', 400);
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM periodos WHERE nombre = :nombre');
        $stmt->execute([':nombre' => $periodo]);
        if ((int)$stmt->fetchColumn() === 0) {
            responder_error('Ese periodo no existe en la lista.', 400);
        }
        cfg_guardar_('periodo_activo', $periodo);
    } catch (Exception $e) {
        responder_error('No se pudo guardar el periodo activo.', 500);
    }
    responder_json(['ok' => true, 'periodoActivo' => $periodo]);
}

/* ==================== agregar_periodo (POST, master) ==================== */
if ($accion === 'agregar_periodo' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_login(true);
    $datos = cfg_leer_json();
    $nombre = trim((string)($datos['nombre'] ?? ''));
    if ($nombre === '') responder_error('Escribe el nombre del periodo.', 400);
    $largo = function_exists('mb_strlen') ? mb_strlen($nombre) : strlen($nombre);
    if ($largo > 30) responder_error('El nombre del periodo es muy largo (máximo 30 caracteres).', 400);
    try {
        $ins = $pdo->prepare('INSERT INTO periodos (nombre) VALUES (:nombre)');
        $ins->execute([':nombre' => $nombre]);
    } catch (PDOException $e) {
        responder_error('Ese periodo ya existe en la lista.', 400);
    } catch (Exception $e) {
        responder_error('No se pudo agregar el periodo.', 500);
    }
    responder_json(['ok' => true, 'nombre' => $nombre]);
}

/* ==================== guardar_escuela (POST, master, Fase 7) ==================== */
if ($accion === 'guardar_escuela' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    exigir_login(true);
    $datos = cfg_leer_json();
    $escuelasIn = is_array($datos['escuela'] ?? null) ? $datos['escuela'] : [];
    $largo = function ($s) {
        return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
    };
    try {
        foreach ($GLOBALS['CFG_ESCUELA_NIVELES'] as $nv) {
            $bloque = is_array($escuelasIn[$nv] ?? null) ? $escuelasIn[$nv] : [];
            $nombre = trim((string)($bloque['nombre'] ?? ''));
            $cct = trim((string)($bloque['cct'] ?? ''));
            $directora = trim((string)($bloque['directora'] ?? ''));
            if ($largo($nombre) > 200) throw new Exception('El nombre de la escuela de ' . $nv . ' es muy largo (máximo 200 caracteres).');
            if ($largo($cct) > 20) throw new Exception('La CCT de ' . $nv . ' es muy larga (máximo 20 caracteres).');
            if ($largo($directora) > 120) throw new Exception('El nombre de la directora o director de ' . $nv . ' es muy largo (máximo 120 caracteres).');
            cfg_guardar_('escuela_' . $nv . '_nombre', $nombre);
            cfg_guardar_('escuela_' . $nv . '_cct', $cct);
            cfg_guardar_('escuela_' . $nv . '_directora', $directora);
        }
    } catch (PDOException $e) {
        responder_error('No se pudieron guardar los datos de la escuela.', 500);
    } catch (Exception $e) {
        responder_error($e->getMessage(), 400);
    }
    responder_json(['ok' => true]);
}

responder_error('Acción no válida.', 400);

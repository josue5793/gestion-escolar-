<?php
/* =========================================================================
   api/calendario.php — Gestión Escolar V 3.1 (Fase 8, Calendario; Fase 9)
   Endpoints de SOLO LECTURA del calendario escolar oficial 2026-2027
   (Básica SEP 185 días + Bachillerato DGB Veracruz). No toca la base de
   datos: los datos viven en calendario_datos.php.

   Acciones (?accion=...), todas con sesión (maestro o alumno, Fase 24):
   - mes           (GET): ?anio=2027&mes=3&calendario=ambos
                    → eventos del mes + mapa por día + leyenda.
   - proximos      (GET): ?fecha=2026-12-07&calendario=basica&limite=8
                    → próximos eventos desde esa fecha.
   - etapa_actual  (GET): ?fecha=2026-12-07&nivel=Primaria
                    → en qué etapa estamos (Básica y Bachillerato, o la
                      del nivel pedido) + si el curso sigue activo.
   - curso_activo  (GET): ?nivel=Primaria&fecha=2027-07-10
                    → si el curso de ese nivel sigue activo en esa fecha
                      (regla «el horario también acaba»).
   - hoy           (GET): ?fecha=2026-12-07
                    → eventos y etapas de ese día en los dos calendarios.
   - tipos         (GET): leyenda completa (tipos, colores, etiquetas).

   Fase 24 (Calendario del alumno): la sesión del alumno (claves
   alumno_* de api/cuentas-alumno.php, Fase 21) también puede leer
   este endpoint — es solo lectura y no tiene datos de ningún alumno.
   Con sesión de alumno el calendario se FUERZA por su nivel
   (Primaria/Secundaria → Básica; Bachillerato → DGB) y el parámetro
   ?calendario= se ignora; el maestro sigue eligiendo libremente.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/calendario_datos.php';

$accion = trim((string)($_GET['accion'] ?? ''));

/* ---------- Sesión: maestro o alumno (Fase 24) ----------
   Antes era solo la sesión de maestro. El calendario
   oficial es solo lectura y no contiene datos de ningún alumno, así
   que la sesión del alumno también puede leerlo. Si no hay sesión de
   maestro, se acepta la del alumno (alumno_id en $_SESSION); si no
   hay ninguna de las dos, 401. $CAL_ALUMNO_NIVEL queda con el nivel
   del alumno (o null si es sesión de maestro) para forzar su
   calendario en cal_pedir_calendario_(). */
$CAL_ALUMNO_NIVEL = null;
$sesion_maestro = sesion_actual();
/* Fase 49: en vista previa el calendario es el del alumno
   previsualizado (su nivel manda), aunque haya sesión docente. */
try {
    $previaCal = vista_previa_activa_() ? vista_previa_datos_(db()) : null;
    if ($previaCal !== null) {
        $CAL_ALUMNO_NIVEL = (string)$previaCal['nivel'];
    }
} catch (Exception $e) {
    /* Sin vista previa legible: se sigue como siempre. */
}
if ($sesion_maestro === null && $CAL_ALUMNO_NIVEL === null) {
    sesion_iniciar();
    if (!empty($_SESSION['alumno_id'])) {
        /* Fase 32: refresca el nivel desde la ficha (el maestro pudo
           cambiar el grupo o promover al alumno desde el login). Este
           endpoint no toca la base de datos salvo para esto: si la
           lectura falla, se sigue con el nivel de la sesión. */
        try {
            $pdoCal = db();
            sesion_alumno_refrescar_($pdoCal);
        } catch (Exception $e) {
            /* Sin refrescar: se sigue con el nivel de la sesión. */
        }
        $CAL_ALUMNO_NIVEL = (string)($_SESSION['alumno_nivel'] ?? '');
    }
}
if ($sesion_maestro === null && $CAL_ALUMNO_NIVEL === null) {
    responder_error('Sesión inválida o expirada. Inicia sesión de nuevo.', 401);
}

/* ---------- helpers ---------- */

/* Calendario pedido: 'basica', 'dgb' o 'ambos'.
   Fase 24: con sesión de alumno el calendario lo decide su nivel
   (cal_calendario_nivel: Primaria/Secundaria → 'basica',
   Bachillerato → 'dgb') y el parámetro ?calendario= se ignora, para
   que el alumno no pueda pedir el calendario del otro nivel. */
function cal_pedir_calendario_() {
    global $CAL_ALUMNO_NIVEL;
    if ($CAL_ALUMNO_NIVEL !== null && $CAL_ALUMNO_NIVEL !== '') {
        return cal_calendario_nivel($CAL_ALUMNO_NIVEL);
    }
    $c = trim((string)($_GET['calendario'] ?? 'ambos'));
    if ($c === 'basica' || $c === 'dgb') return $c;
    return 'ambos';
}

/* Fecha pedida (?fecha=AAAA-MM-DD) o la de hoy (servidor). */
function cal_pedir_fecha_() {
    $f = cal_validar_fecha($_GET['fecha'] ?? '');
    return $f !== '' ? $f : date('Y-m-d');
}

/* ---------- Salida de un evento (Fase 8, corregida Fase 24c) ----------
   Fase 24c: acepta el evento en los DOS formatos que circulan por el
   código. Las acciones `mes` y `proximos` pasan la fila NUMÉRICA de
   cal_eventos_de() ([inicio, fin, tipo, titulo, detalle]); en cambio
   cal_fechas_clave() ya devuelve el evento ASOCIATIVO
   (['inicio'=>..., 'fin'=>..., ...]) y la acción `fechas_clave` lo
   pasaba por aquí tal cual. Leer $ev[0] sobre el asociativo devolvía
   null en todos los campos (aviso «Undefined array key» en PHP), así
   que el JSON llegaba con inicio: null y el frente rompía en
   e.inicio.slice(0, 7): «Cannot read properties of null (reading
   'slice')», visto en vivo el 9 dic 2026 en el panel del alumno (y la
   vista del maestro usa la misma acción, así que también se arregla
   su sección de fechas clave sin tocar su JS). */
function cal_evento_salida_($ev) {
    global $CAL_TIPOS;
    $inicio = $ev['inicio'] ?? $ev[0] ?? null;
    $fin = $ev['fin'] ?? $ev[1] ?? null;
    $tipo = $ev['tipo'] ?? $ev[2] ?? null;
    $titulo = $ev['titulo'] ?? $ev[3] ?? null;
    $detalle = $ev['detalle'] ?? $ev[4] ?? null;
    $t = $CAL_TIPOS[$tipo];
    return [
        'inicio' => $inicio, 'fin' => $fin, 'tipo' => $tipo,
        'titulo' => $titulo, 'detalle' => $detalle,
        'etiqueta' => $t['etiqueta'], 'color' => $t['color'],
        'texto' => $t['texto'], 'borde' => $t['borde'],
        'estilo' => $t['estilo'], 'hay_clases' => $t['hay_clases'],
        'calendario' => $t['cal'],
    ];
}

/* La leyenda: tipos de un calendario (o de ambos), sin duplicar la
   etiqueta cuando dos tipos la comparten. */
function cal_leyenda_($cal) {
    global $CAL_TIPOS;
    $out = [];
    foreach ($CAL_TIPOS as $clave => $t) {
        if ($cal !== 'ambos' && $t['cal'] !== $cal) continue;
        $out[] = [
            'tipo' => $clave, 'calendario' => $t['cal'],
            'etiqueta' => $t['etiqueta'], 'color' => $t['color'],
            'texto' => $t['texto'], 'borde' => $t['borde'],
            'estilo' => $t['estilo'],
        ];
    }
    return $out;
}

/* Día de la semana en español para una fecha. */
function cal_dia_semana_($fecha) {
    $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $n = (int)date('w', strtotime($fecha . ' 12:00:00'));
    return $dias[$n];
}

/* ---------- tipos (GET) ---------- */
if ($accion === 'tipos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $cal = cal_pedir_calendario_();
    responder_json([
        'ok' => true,
        'ciclo' => CAL_CICLO_NOMBRE,
        'inicio' => CAL_CICLO_INICIO,
        'fin_basica' => CAL_CICLO_FIN_BASICA,
        'fin_dgb' => CAL_CICLO_FIN_DGB,
        'dias' => CAL_CICLO_DIAS,
        'tipos' => cal_leyenda_($cal),
    ]);
}

/* ---------- mes (GET) ---------- */
if ($accion === 'mes' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $anio = (int)($_GET['anio'] ?? date('Y'));
    $mes = (int)($_GET['mes'] ?? date('n'));
    if ($anio < 2026 || $anio > 2027 || $mes < 1 || $mes > 12) {
        responder_error('El mes pedido no es válido (el ciclo es ago 2026 – jul 2027).', 400);
    }
    $cal = cal_pedir_calendario_();
    $primer = sprintf('%04d-%02d-01', $anio, $mes);
    $dias_mes = (int)date('t', strtotime($primer . ' 12:00:00'));
    $ultimo = sprintf('%04d-%02d-%02d', $anio, $mes, $dias_mes);
    $primer_semana = (int)date('w', strtotime($primer . ' 12:00:00')); /* 0 = Domingo */

    $cals = ($cal === 'ambos') ? ['basica', 'dgb'] : [$cal];
    $eventos = [];
    $dias = [];
    foreach ($cals as $c) {
        foreach (cal_eventos_de($c) as $ev) {
            if ($ev[1] < $primer || $ev[0] > $ultimo) continue;
            $eventos[] = cal_evento_salida_($ev);
            /* Marca cada día del mes que cubre el evento. */
            $d = max($ev[0], $primer);
            $fin = min($ev[1], $ultimo);
            while ($d <= $fin) {
                if (!isset($dias[$d])) $dias[$d] = [];
                $dias[$d][] = ['tipo' => $ev[2], 'titulo' => $ev[3], 'color' => $GLOBALS['CAL_TIPOS'][$ev[2]]['color'], 'texto' => $GLOBALS['CAL_TIPOS'][$ev[2]]['texto'], 'borde' => $GLOBALS['CAL_TIPOS'][$ev[2]]['borde'], 'estilo' => $GLOBALS['CAL_TIPOS'][$ev[2]]['estilo'], 'calendario' => $c];
                $d = date('Y-m-d', strtotime($d . ' +1 day'));
            }
        }
    }
    usort($eventos, function ($a, $b) { return strcmp($a['inicio'], $b['inicio']); });
    ksort($dias);

    responder_json([
        'ok' => true,
        'anio' => $anio, 'mes' => $mes,
        'dias_en_mes' => $dias_mes,
        'primer_dia_semana' => $primer_semana,
        'calendario' => $cal,
        'hoy' => date('Y-m-d'),
        'eventos' => $eventos,
        'dias' => $dias,
        'leyenda' => cal_leyenda_($cal),
    ]);
}

/* ---------- proximos (GET) ---------- */
if ($accion === 'proximos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $fecha = cal_pedir_fecha_();
    $cal = cal_pedir_calendario_();
    $limite = (int)($_GET['limite'] ?? 8);
    if ($limite < 1) $limite = 1;
    if ($limite > 30) $limite = 30;

    $cals = ($cal === 'ambos') ? ['basica', 'dgb'] : [$cal];
    $todos = [];
    foreach ($cals as $c) {
        foreach (cal_proximos($fecha, $c, $limite) as $ev) {
            $s = cal_evento_salida_($ev);
            $s['en_curso'] = ($ev[0] <= $fecha);
            $todos[] = $s;
        }
    }
    usort($todos, function ($a, $b) { return strcmp($a['inicio'], $b['inicio']); });
    $todos = array_slice($todos, 0, $limite);

    responder_json([
        'ok' => true,
        'fecha' => $fecha,
        'calendario' => $cal,
        'proximos' => $todos,
    ]);
}

/* ---------- etapa_actual (GET) ---------- */
if ($accion === 'etapa_actual' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $fecha = cal_pedir_fecha_();
    $nivel = trim((string)($_GET['nivel'] ?? ''));

    $basica = cal_etapa($fecha, 'basica');
    $bach = cal_etapa($fecha, 'dgb');
    $basica['curso_activo'] = cal_curso_activo('Primaria', $fecha);
    $basica['fin_curso'] = CAL_CICLO_FIN_BASICA;
    $bach['curso_activo'] = cal_curso_activo('Bachillerato', $fecha);
    $bach['fin_curso'] = CAL_CICLO_FIN_DGB;

    $res = [
        'ok' => true,
        'fecha' => $fecha,
        'dia_semana' => cal_dia_semana_($fecha),
        'es_fin_semana' => in_array((int)date('w', strtotime($fecha . ' 12:00:00')), [0, 6], true),
        'basica' => $basica,
        'bachillerato' => $bach,
    ];
    if ($nivel !== '') {
        $res['nivel'] = $nivel;
        $res['etapa_nivel'] = cal_etapa_nivel($fecha, $nivel);
    }
    responder_json($res);
}

/* ---------- curso_activo (GET) ---------- */
if ($accion === 'curso_activo' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    if ($nivel === '') {
        responder_error('Falta el nivel (Preescolar, Primaria, Secundaria o Bachillerato).', 400);
    }
    $fecha = cal_pedir_fecha_();
    $etapa = cal_etapa_nivel($fecha, $nivel);
    responder_json([
        'ok' => true,
        'nivel' => $nivel,
        'calendario' => $etapa['calendario'],
        'fecha' => $fecha,
        'activo' => $etapa['curso_activo'],
        'fin_curso' => $etapa['fin_curso'],
        'inicio_ciclo' => CAL_CICLO_INICIO,
        'etapa' => $etapa['etapa'],
        'tipo_etapa' => $etapa['tipo_etapa'],
        'hay_clases' => $etapa['hay_clases'],
    ]);
}

/* ---------- hoy (GET) ---------- */
if ($accion === 'hoy' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $fecha = cal_pedir_fecha_();
    $basica = cal_etapa($fecha, 'basica');
    $bach = cal_etapa($fecha, 'dgb');
    $basica['curso_activo'] = cal_curso_activo('Primaria', $fecha);
    $basica['fin_curso'] = CAL_CICLO_FIN_BASICA;
    $bach['curso_activo'] = cal_curso_activo('Bachillerato', $fecha);
    $bach['fin_curso'] = CAL_CICLO_FIN_DGB;
    responder_json([
        'ok' => true,
        'fecha' => $fecha,
        'dia_semana' => cal_dia_semana_($fecha),
        'es_fin_semana' => in_array((int)date('w', strtotime($fecha . ' 12:00:00')), [0, 6], true),
        'basica' => $basica,
        'bachillerato' => $bach,
    ]);
}

/* ---------- fechas clave (GET) ---------- */
if ($accion === 'fechas_clave' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $cal = cal_pedir_calendario_();
    $cals = ($cal === 'ambos') ? ['basica', 'dgb'] : [$cal];
    $claves = [];
    foreach ($cals as $c) {
        foreach (cal_fechas_clave($c) as $ev) {
            $claves[] = cal_evento_salida_($ev);
        }
    }
    usort($claves, function ($a, $b) { return strcmp($a['inicio'], $b['inicio']); });
    responder_json([
        'ok' => true,
        'calendario' => $cal,
        'fechas_clave' => $claves,
    ]);
}

responder_error('Acción no válida.', 400);

<?php
/* =========================================================================
   api/promocion.php — Gestión Escolar V 3.1 (Fase 32, Promoción de ciclo)

   Promover alumnos de grado y de nivel al acabar el ciclo o el
   semestre, por grupo (nivel + grado), nunca toda la escuela a la
   vez: Bachillerato termina el semestre en semanas y
   Primaria/Secundaria terminan en julio, así que cada grupo se
   promueve cuando le toca.

   FLUJO (decidido con Josué, 9 dic 2026): el maestro elige el grupo
   origen y el sistema calcula el DESTINO AUTOMÁTICO de cada alumno
   según la escalera (ver pro_escalera_); el maestro solo marca las
   excepciones (los que se quedan/repiten, los egresados y los cambios
   de destino o de grupo); ve una vista previa con conteos y confirma;
   la ejecución se hace en UNA transacción y queda registrada para
   auditoría en la tabla adicional `promociones`.

   LA ESCALERA (nombres de nivel/grado tal como viven en la tabla
   alumnos; el «grupo» — A/B — va DENTRO del grado, no hay columna
   grupo: «3° A», «6° B»):
     Preescolar 1° → 2° → 3° → Primaria 1°
     Primaria 1°–6° → Secundaria 1°
     Secundaria 1°–3° → Bachillerato 1er semestre
     Bachillerato 1er–6° semestre → Egresa
   El grupo se conserva (A→A) cuando el grado destino tiene la misma
   variante; si el grado destino se divide (Secundaria 2° → 3° A/B),
   el sistema propone la primera variante y el maestro la cambia en
   la fila. Si el grado origen no se puede leer en la escalera (por
   ejemplo «Cultura Digital 1», que es un grupo por materia y no un
   grado), el alumno queda por defecto en «Se queda» y el maestro
   elige su destino a mano.

   QUÉ SE MUEVE Y QUÉ NO (importante, distinto del cambio de grupo
   de la Fase 16):
   - SÍ se mueve: la fila del alumno en `alumnos` (nivel/grado) y su
     carpeta de Drive («Archivos alumnos» / nivel / grado /
     «Apellidos Nombre») a la nueva ruta. La API de Drive mueve la
     carpeta sin cambiar los IDs de los archivos, así que la tabla
     `archivos_alumno` sigue valiendo y la sincronización de la
     Fase 27 encuentra la carpeta en su ruta nueva.
   - NO se mueve la historia (calificaciones, asistencia,
     observaciones): esas tablas guardan nivel/grado + nombre como
     datos propios de cuando se ganó cada registro. Moverlas
     contaminaría el libro del grupo nuevo con las actividades del
     curso viejo (por ejemplo, la «Actividad 01» de Secundaria 1°
     aparecería en Secundaria 2°). La historia queda bajo el grupo
     viejo y se sigue viendo con los reportes de ese grupo; el
     historial de asistencia del propio alumno (Fase 28) ya no se
     filtra por grupo, así que también ve las marcas de ciclos
     anteriores.
   - Los egresados quedan dados de baja (activo=0, historia
     conservada, mismo patrón de la Fase 17). Su cuenta deja de
     servir sola (el login exige alumno activo), igual que en una
     baja; reactivar al alumno la devuelve.
   - NO se borra ni se recrea ningún alumno: mensajes y archivos
     siguen al alumno por su id, y la cuenta sigue a su ficha.

   DRIVE (orden y seguridad): la carpeta se mueve ANTES de la
   transacción de la base de datos. Si un movimiento falla, las
   carpetas ya movidas se devuelven a su sitio y NO se toca la base
   de datos; si la transacción falla, también se devuelven. Así nunca
   queda una carpeta en la ruta nueva con la ficha en la vieja (la
   sincronización de la Fase 27 borraría las filas de archivos de
   una carpeta que ya no está en su ruta). Solo se intenta mover si
   algún alumno a promover tiene archivos en la tabla
   `archivos_alumno`; si ninguno tiene, no se pide token de Google.
   La búsqueda es barata: la cadena de carpetas del grupo origen se
   resuelve una vez y los hijos de la carpeta del grado se listan
   una sola vez (no una búsqueda por alumno), para caber en el
   presupuesto de 50 s de InfinityFree.

   RESGUARDO CONTRA LA DOBLE PROMOCIÓN: la vista muestra los
   últimos lotes de promoción del grupo (lote, fecha, quién, cuántos
   promovidos/quedan/egresados) antes de ejecutar, y la vista previa
   con conteos pide confirmación. No se bloquea una segunda
   promoción del mismo origen en el servidor: los que se quedaron
   (repetidores) se promueven después legítimamente, y al año
   siguiente llega otra generación al mismo grupo.

   Acciones (?accion=...), solo con sesión de maestro:
   - grupos    (GET): niveles, grados por nivel y grupos con alumnos
     activos (para los selectores de origen y de destino).
   - preparar  (GET): ?nivel=&grado= → alumnos activos del grupo con
     su destino calculado, su acción por defecto y los últimos lotes
     del grupo.
   - lotes     (GET): ?nivel=&grado= → últimos 5 lotes del grupo.
   - ejecutar  (POST): {nivel, grado, alumnos: [{id, accion,
     a_nivel?, a_grado?}]} → valida todo en el servidor, mueve las
     carpetas, ejecuta en una transacción y registra el lote.

   La tabla `promociones` se auto-asegura al cargar (patrón Fase 7)
   y también está en fase-0/esquema.sql. Solo consultas preparadas
   (sin concatenar valores en el SQL); los nombres de tabla van en
   listas fijas, nunca del cliente.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/google.php';

/* «Archivos generados» de Drive (misma carpeta de Reportes, Exámenes
   y Planeación; mismo ID que api/archivos-alumno.php). Dentro vive
   «Archivos alumnos». */
define('PRO_CARPETA_GENERADOS_ID', '1ybssyyc75ZEdOttuKjF_NWSH3Vgqxyz2');
define('PRO_CARPETA_ALUMNOS_NOMBRE', 'Archivos alumnos');

$accion = trim((string)($_GET['accion'] ?? ''));

/* ==================== Auto-asegurar la tabla ==================== */
/* Tabla adicional `promociones` (Fase 32): auditoría de cada lote de
   promoción, un renglón por alumno del grupo origen con su resultado
   (promovido / repetidor / egresado). Solución aditiva (preferencia
   de Josué): no se toca la estructura existente, solo se agrega esta
   tabla. Sin claves foráneas reales (la BD no usa ninguna). */
function pro_asegurar_esquema_($pdo) {
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS promociones ('
            . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT, '
            . 'lote VARCHAR(30) NOT NULL, '
            . 'alumno_id INT UNSIGNED NOT NULL, '
            . 'de_nivel VARCHAR(30) NOT NULL, '
            . 'de_grado VARCHAR(30) NOT NULL, '
            . 'de_grupo VARCHAR(10) NULL, '
            . 'a_nivel VARCHAR(30) NULL, '
            . 'a_grado VARCHAR(30) NULL, '
            . 'a_grupo VARCHAR(10) NULL, '
            . "tipo ENUM('promovido','repetidor','egresado') NOT NULL, "
            . 'realizado_por VARCHAR(60) NOT NULL, '
            . 'creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, '
            . 'PRIMARY KEY (id), '
            . 'KEY idx_prom_lote (lote), '
            . 'KEY idx_prom_alumno (alumno_id), '
            . 'KEY idx_prom_origen (de_nivel, de_grado, creado_en)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Exception $e) {
        /* Si no se puede crear, las consultas fallarán con error visible. */
    }
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}
pro_asegurar_esquema_($pdo);

/* Cualquier usuario con sesión de maestro (master o usuario normal),
   igual que Alumnos y Administrar alumnos. */
$sesion = exigir_login();

/* ---------------- La escalera ---------------- */
/* Orden de los niveles y grados canónicos de cada nivel, tal como
   viven en la tabla alumnos. */
function pro_escalera_() {
    return [
        'Preescolar' => ['1°', '2°', '3°'],
        'Primaria' => ['1°', '2°', '3°', '4°', '5°', '6°'],
        'Secundaria' => ['1°', '2°', '3°'],
        'Bachillerato' => ['1er semestre', '2° semestre', '3er semestre',
            '4° semestre', '5° semestre', '6° semestre'],
    ];
}

function pro_orden_niveles_() {
    return array_keys(pro_escalera_());
}

/* Lee un grado y devuelve su número, su sufijo de grupo y su tipo, o
   null si no se puede leer en la escalera. «3° A» → (3, 'A', 'grado');
   «6° B» → (6, 'B', 'grado'); «1er semestre» → (1, '', 'semestre');
   «Cultura Digital 1» → null (grupo por materia, no un grado). */
function pro_parse_grado_($grado) {
    $g = trim((string)$grado);
    if (preg_match('/^(\d+)\s*°\s*(.*)$/u', $g, $m)) {
        return ['numero' => (int)$m[1], 'sufijo' => trim((string)$m[2]), 'tipo' => 'grado'];
    }
    if (preg_match('/^(\d+)(?:er|°|º)?\s*semestre$/iu', $g, $m)) {
        return ['numero' => (int)$m[1], 'sufijo' => '', 'tipo' => 'semestre'];
    }
    return null;
}

/* El sufijo de grupo de un grado («A» en «3° A», '' en «1°» y '' en
   los semestres de Bachillerato, que no tienen grupo: «6° semestre»
   se lee como sufijo «semestre» y también se descarta). Para la
   auditoría (de_grupo / a_grupo). */
function pro_grupo_de_grado_($grado) {
    $p = pro_parse_grado_($grado);
    if ($p === null || $p['tipo'] === 'semestre'
        || strcasecmp($p['sufijo'], 'semestre') === 0) return '';
    return (string)$p['sufijo'];
}

/* Destino automático de un (nivel, grado) según la escalera.
   Devuelve ['nivel' => ..., 'grado' => ...] (grado CANÓNICO, sin
   sufijo: la preferencia por el sufijo se aplica en `preparar` con
   los grados que existen), ['egresa' => true] si es el último grado
   del último nivel, o null si el grado no se puede leer. */
function pro_destino_($nivel, $grado) {
    $esc = pro_escalera_();
    if (!isset($esc[$nivel])) return null;
    $p = pro_parse_grado_($grado);
    if ($p === null) return null;
    $grados = $esc[$nivel];
    $pos = null;
    foreach ($grados as $i => $g) {
        $pg = pro_parse_grado_($g);
        if ($pg !== null && $pg['numero'] === $p['numero'] && $pg['tipo'] === $p['tipo']) {
            $pos = $i;
            break;
        }
    }
    if ($pos === null) return null;
    if ($pos < count($grados) - 1) {
        return ['nivel' => $nivel, 'grado' => $grados[$pos + 1]];
    }
    $niveles = array_keys($esc);
    $ni = array_search($nivel, $niveles, true);
    if ($ni === false || $ni >= count($niveles) - 1) {
        return ['egresa' => true];
    }
    $siguiente = $niveles[$ni + 1];
    return ['nivel' => $siguiente, 'grado' => $esc[$siguiente][0]];
}

/* Grados distintos que existen en la base para un nivel (activos y
   de baja: describen los grupos que existen, igual que los filtros
   de Alumnos). */
function pro_grados_existentes_($pdo, $nivel) {
    $stmt = $pdo->prepare(
        'SELECT DISTINCT grado FROM alumnos WHERE nivel = :nivel ORDER BY grado'
    );
    $stmt->execute([':nivel' => $nivel]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/* Candidatos de grado destino para (nivel, número): el canónico de
   la escalera más las variantes que existen en la base (por ejemplo
   «3° A» y «3° B»). Devuelve [candidatos, porDefecto]. El de por
   defecto es el de mismo sufijo que el origen si existe; si no, el
   canónico si existe; si no, el primer candidato por orden. */
function pro_candidatos_destino_($pdo, $nivel, $gradoCanonico, $sufijoOrigen) {
    $candidatos = [$gradoCanonico];
    foreach (pro_grados_existentes_($pdo, $nivel) as $g) {
        $pg = pro_parse_grado_($g);
        $pc = pro_parse_grado_($gradoCanonico);
        if ($pg !== null && $pc !== null && $pg['numero'] === $pc['numero']
            && $pg['tipo'] === $pc['tipo'] && $g !== $gradoCanonico) {
            $candidatos[] = (string)$g;
        }
    }
    sort($candidatos);
    $porDefecto = $gradoCanonico;
    if ($sufijoOrigen !== '') {
        foreach ($candidatos as $c) {
            if (pro_grupo_de_grado_($c) === $sufijoOrigen) { $porDefecto = $c; break; }
        }
    } elseif (!in_array($gradoCanonico, pro_grados_existentes_($pdo, $nivel), true)
        && count($candidatos) > 1) {
        /* El canónico no existe y hay variantes (por ejemplo, solo
           «3° A» y «3° B»): se propone la primera y el maestro la
           cambia si hace falta. */
        $porDefecto = $candidatos[0];
    }
    return [$candidatos, $porDefecto];
}

/* ¿Es (nivel, grado) un destino válido para promover? Lo es si su
   número cabe en la escalera de ese nivel o si ya existe en la base
   como grado de ese nivel (para grupos reales con nombres propios).
   El frente nunca decide esto solo: `ejecutar` lo vuelve a validar. */
function pro_validar_destino_($pdo, $nivel, $grado) {
    $esc = pro_escalera_();
    if (!isset($esc[$nivel])) return false;
    $p = pro_parse_grado_($grado);
    if ($p !== null) {
        foreach ($esc[$nivel] as $g) {
            $pg = pro_parse_grado_($g);
            if ($pg !== null && $pg['numero'] === $p['numero'] && $pg['tipo'] === $p['tipo']) {
                return true;
            }
        }
    }
    return in_array($grado, pro_grados_existentes_($pdo, $nivel), true);
}

/* Lee el cuerpo JSON (solo para POST). */
function pro_leer_json() {
    $datos = json_decode(file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

/* ---------------- Drive: carpetas ---------------- */
/* Duplicados pequeños de api/archivos-alumno.php (ese archivo es un
   endpoint y despacha al final: incluirlo mataría este script antes
   de hacer nada, igual que api/cargar-secuencia.php). Solo lo
   necesario para mover la carpeta del alumno de un grado a otro. */
/* Busca una carpeta por nombre exacto dentro de un padre (no en la
   papelera). Devuelve su ID o ''. */
function pro_drive_buscar_carpeta_($token, $padreId, $nombre) {
    $q = "'" . $padreId . "' in parents and name = '" . str_replace("'", "\\'", $nombre) . "'"
        . " and mimeType = 'application/vnd.google-apps.folder' and trashed = false";
    $datos = google_get_json_(
        GOOGLE_DRIVE_API . '/files?q=' . urlencode($q) . '&fields=files(id,name)&pageSize=10',
        $token,
        'buscar la carpeta en Drive'
    );
    $archivos = is_array($datos['files'] ?? null) ? $datos['files'] : [];
    foreach ($archivos as $f) {
        if ((string)($f['name'] ?? '') === $nombre) return (string)($f['id'] ?? '');
    }
    return '';
}

/* Crea una carpeta dentro de un padre. Devuelve su ID. */
function pro_drive_crear_carpeta_($token, $padreId, $nombre) {
    $creado = google_post_json_(
        GOOGLE_DRIVE_API . '/files',
        ['name' => $nombre, 'mimeType' => 'application/vnd.google-apps.folder',
         'parents' => [$padreId]],
        $token,
        'crear la carpeta en Drive'
    );
    $id = (string)($creado['id'] ?? '');
    if ($id === '') throw new Exception('Google creó la carpeta pero no devolvió su ID.');
    return $id;
}

/* Lista los hijos (archivos y carpetas, sin papelera) de una
   carpeta. Una sola llamada para todo el grado (pageSize 100: un
   grupo no pasa de 40 alumnos). */
function pro_drive_listar_hijos_($token, $carpetaId) {
    $q = "'" . $carpetaId . "' in parents and trashed = false";
    $datos = google_get_json_(
        GOOGLE_DRIVE_API . '/files?q=' . urlencode($q)
        . '&fields=files(id,name,mimeType)&pageSize=100',
        $token,
        'listar la carpeta del grupo en Drive'
    );
    return is_array($datos['files'] ?? null) ? $datos['files'] : [];
}

/* Camina la cadena «Archivos alumnos» / nivel / grado desde
   «Archivos generados» buscando cada nivel SIN crear nada. Devuelve
   el ID de la última carpeta o '' si falta algún nivel. */
function pro_drive_cadena_leer_($token, $niveles) {
    $padre = PRO_CARPETA_GENERADOS_ID;
    foreach ($niveles as $nombre) {
        $id = pro_drive_buscar_carpeta_($token, $padre, $nombre);
        if ($id === '') return '';
        $padre = $id;
    }
    return $padre;
}

/* Igual que la anterior, pero crea los niveles que falten (para la
   cadena destino: el grado destino puede no tener carpeta todavía).
   Devuelve el ID de la última carpeta. */
function pro_drive_cadena_crear_($token, $niveles) {
    $padre = PRO_CARPETA_GENERADOS_ID;
    foreach ($niveles as $nombre) {
        $id = pro_drive_buscar_carpeta_($token, $padre, $nombre);
        if ($id === '') $id = pro_drive_crear_carpeta_($token, $padre, $nombre);
        $padre = $id;
    }
    return $padre;
}

/* Mueve una carpeta a otro padre (PATCH files con addParents y
   removeParents). El cuerpo lleva el mismo nombre (no cambia nada
   más) y se piden los padres de vuelta para verificar que el
   movimiento quedó: si el padre nuevo no está en la respuesta, es
   un fallo. Devuelve true o lanza excepción. */
function pro_drive_mover_carpeta_($token, $folderId, $nombre, $padreViejo, $padreNuevo) {
    $url = GOOGLE_DRIVE_API . '/files/' . urlencode($folderId)
        . '?addParents=' . urlencode($padreNuevo)
        . '&removeParents=' . urlencode($padreViejo)
        . '&fields=id,parents';
    $resp = google_patch_json_($url, ['name' => $nombre], $token, 'mover la carpeta del alumno');
    $padres = is_array($resp['parents'] ?? null) ? $resp['parents'] : [];
    if (!in_array($padreNuevo, $padres, true)) {
        throw new Exception('Google no confirmó el movimiento de la carpeta «' . $nombre . '».');
    }
    return true;
}

/* ==================== grupos (GET) ==================== */
/* Niveles, grados por nivel y grupos con alumnos activos, para los
   selectores de origen y de destino. Los grados se listan con todos
   los alumnos (activos y de baja): describen los grupos que existen. */
if ($accion === 'grupos' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        $gradosPorNivel = [];
        foreach ($niveles as $n) {
            $gradosPorNivel[$n] = pro_grados_existentes_($pdo, (string)$n);
        }
        $grupos = $pdo->query(
            'SELECT nivel, grado, COUNT(*) AS total FROM alumnos
             WHERE activo = 1 GROUP BY nivel, grado ORDER BY nivel, grado'
        )->fetchAll();
        foreach ($grupos as &$g) { $g['total'] = (int)$g['total']; }
        unset($g);
        /* Los niveles en el orden de la escalera primero (los demás,
           si los hubiera, al final por orden alfabético). */
        $orden = pro_orden_niveles_();
        usort($niveles, function ($a, $b) use ($orden) {
            $ia = array_search($a, $orden, true);
            $ib = array_search($b, $orden, true);
            if ($ia === false && $ib === false) return strcmp((string)$a, (string)$b);
            if ($ia === false) return 1;
            if ($ib === false) return -1;
            return $ia - $ib;
        });
    } catch (Exception $e) {
        responder_error('No se pudieron leer los grupos.', 500);
    }
    responder_json([
        'ok' => true, 'niveles' => $niveles,
        'grados_por_nivel' => $gradosPorNivel, 'grupos' => $grupos,
    ]);
}

/* Últimos lotes de promoción de un grupo origen (para `preparar` y
   para `lotes`): lote, fecha, quién y conteos por resultado. */
function pro_lotes_($pdo, $nivel, $grado, $limite = 5) {
    $stmt = $pdo->prepare(
        "SELECT lote, MIN(creado_en) AS fecha, MAX(realizado_por) AS realizado_por,
                SUM(tipo = 'promovido') AS promovidos,
                SUM(tipo = 'repetidor') AS quedan,
                SUM(tipo = 'egresado') AS egresados,
                COUNT(*) AS total
         FROM promociones WHERE de_nivel = :nivel AND de_grado = :grado
         GROUP BY lote ORDER BY fecha DESC LIMIT " . (int)$limite
    );
    $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
    $lotes = $stmt->fetchAll();
    foreach ($lotes as &$l) {
        $l['promovidos'] = (int)$l['promovidos'];
        $l['quedan'] = (int)$l['quedan'];
        $l['egresados'] = (int)$l['egresados'];
        $l['total'] = (int)$l['total'];
    }
    unset($l);
    return $lotes;
}

/* ==================== lotes (GET) ==================== */
if ($accion === 'lotes' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado.', 400);
    }
    try {
        $lotes = pro_lotes_($pdo, $nivel, $grado);
    } catch (Exception $e) {
        responder_error('No se pudieron leer los lotes de promoción.', 500);
    }
    responder_json(['ok' => true, 'lotes' => $lotes]);
}

/* ==================== preparar (GET) ==================== */
/* Alumnos activos del grupo origen con su destino calculado, su
   acción por defecto y los grados destino disponibles. También los
   últimos lotes del grupo (resguardo contra la doble promoción). */
if ($accion === 'preparar' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $nivel = trim((string)($_GET['nivel'] ?? ''));
    $grado = trim((string)($_GET['grado'] ?? ''));
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado del grupo a promover.', 400);
    }
    try {
        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellidos, nivel, grado FROM alumnos
             WHERE nivel = :nivel AND grado = :grado AND activo = 1
             ORDER BY apellidos, nombre'
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado]);
        $filas = $stmt->fetchAll();
        $alumnos = [];
        foreach ($filas as $f) {
            $dest = pro_destino_((string)$f['nivel'], (string)$f['grado']);
            $sufijo = pro_grupo_de_grado_((string)$f['grado']);
            $item = [
                'id' => (int)$f['id'],
                'nombre' => (string)$f['nombre'],
                'apellidos' => (string)$f['apellidos'],
                'accion' => 'promover',
                'a_nivel' => null, 'a_grado' => null,
                'candidatos' => [], 'sin_destino' => false, 'nota' => '',
                'conflicto' => '',
            ];
            if ($dest === null) {
                /* Grado sin lectura en la escalera (ej. «Cultura
                   Digital 1»): no hay destino automático; el maestro
                   lo elige a mano o lo deja. */
                $item['accion'] = 'quedarse';
                $item['sin_destino'] = true;
                $item['nota'] = 'Sin destino automático: elige el destino para promoverlo o déjalo.';
            } elseif (isset($dest['egresa'])) {
                $item['accion'] = 'egresar';
                $item['nota'] = 'Último grado del último nivel: egresa al acabar el ciclo.';
            } else {
                list($candidatos, $porDefecto) = pro_candidatos_destino_(
                    $pdo, (string)$dest['nivel'], (string)$dest['grado'], $sufijo
                );
                $item['a_nivel'] = (string)$dest['nivel'];
                $item['a_grado'] = $porDefecto;
                $item['candidatos'] = $candidatos;
                if (count($candidatos) > 1) {
                    $item['nota'] = 'El grado destino se divide en grupos: revisa el destino.';
                }
                /* ¿Ya hay un alumno con ese nombre en el destino?
                   La clave única lo impediría al ejecutar; se avisa
                   desde aquí para que el maestro lo resuelva antes. */
                $stmtC = $pdo->prepare(
                    'SELECT id FROM alumnos
                     WHERE nombre = :nombre AND apellidos = :apellidos
                     AND nivel = :nivel AND grado = :grado LIMIT 1'
                );
                $stmtC->execute([
                    ':nombre' => $f['nombre'], ':apellidos' => $f['apellidos'],
                    ':nivel' => $item['a_nivel'], ':grado' => $item['a_grado'],
                ]);
                if ($stmtC->fetch() !== false) {
                    $item['conflicto'] = 'Ya hay un alumno con ese nombre en ' . $item['a_nivel'] . ' ' . $item['a_grado'] . '.';
                    $item['accion'] = 'quedarse';
                }
            }
            $alumnos[] = $item;
        }
        $niveles = $pdo->query('SELECT DISTINCT nivel FROM alumnos ORDER BY nivel')
            ->fetchAll(PDO::FETCH_COLUMN);
        $gradosPorNivel = [];
        foreach ($niveles as $n) {
            $gradosPorNivel[$n] = pro_grados_existentes_($pdo, (string)$n);
        }
        $lotes = pro_lotes_($pdo, $nivel, $grado);
    } catch (Exception $e) {
        responder_error('No se pudo preparar la promoción.', 500);
    }
    responder_json([
        'ok' => true, 'nivel' => $nivel, 'grado' => $grado,
        'total' => count($alumnos), 'alumnos' => $alumnos,
        'niveles' => $niveles, 'grados_por_nivel' => $gradosPorNivel,
        'lotes' => $lotes,
    ]);
}

/* ==================== ejecutar (POST) ==================== */
/* Valida TODO en el servidor (nunca se confía en el frente), mueve
   las carpetas de Drive y ejecuta en una transacción. Si algo falla
   en cualquier punto, no cambia nada: las carpetas ya movidas se
   devuelven a su sitio y la transacción se deshace. */
if ($accion === 'ejecutar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $datos = pro_leer_json();
    $nivel = trim((string)($datos['nivel'] ?? ''));
    $grado = trim((string)($datos['grado'] ?? ''));
    $items = $datos['alumnos'] ?? null;
    if ($nivel === '' || $grado === '') {
        responder_error('Elige el nivel y el grado del grupo a promover.', 400);
    }
    if (!is_array($items) || !count($items)) {
        responder_error('No hay alumnos para promover.', 400);
    }
    if (count($items) > 100) {
        responder_error('El grupo es demasiado grande para promoverlo en un solo paso.', 400);
    }
    $usuario = (string)($sesion['usuario'] ?? 'maestro');
    /* Lote de auditoría: fecha y hora + 4 hex al azar (único para
       agrupar los renglones de este lote en `promociones`). */
    $lote = 'P' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    $token = '';
    $movidas = [];

    /* --- 1. Validación completa ANTES de tocar nada --- */
    try {
        $vistos = [];
        $plan = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                responder_error('Los datos de un alumno no se ven válidos.', 400);
            }
            $id = (int)($it['id'] ?? 0);
            if ($id <= 0) {
                responder_error('Falta el alumno a promover.', 400);
            }
            if (isset($vistos[$id])) {
                responder_error('Un alumno viene dos veces en la lista.', 400);
            }
            $vistos[$id] = true;
            $acc = trim((string)($it['accion'] ?? ''));
            if (!in_array($acc, ['promover', 'quedarse', 'egresar'], true)) {
                responder_error('La acción de un alumno no se ve válida.', 400);
            }
            $stmt = $pdo->prepare(
                'SELECT id, nombre, apellidos, nivel, grado, activo FROM alumnos WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $fila = $stmt->fetch();
            if (!$fila) {
                responder_error('Un alumno de la lista ya no existe.', 404);
            }
            if ((int)$fila['activo'] !== 1) {
                responder_error('Un alumno de la lista ya no está activo.', 400);
            }
            if ((string)$fila['nivel'] !== $nivel || (string)$fila['grado'] !== $grado) {
                responder_error('Un alumno de la lista ya no está en ese grupo. Recarga la lista e inténtalo de nuevo.', 400);
            }
            $aNivel = null;
            $aGrado = null;
            if ($acc === 'promover') {
                $aNivel = trim((string)($it['a_nivel'] ?? ''));
                $aGrado = trim((string)($it['a_grado'] ?? ''));
                if ($aNivel === '' || $aGrado === '') {
                    responder_error('A un alumno que promueve le falta su destino.', 400);
                }
                if ($aNivel === $nivel && $aGrado === $grado) {
                    responder_error('El destino de un alumno es el mismo grupo: eso es quedarse, no promover.', 400);
                }
                if (!pro_validar_destino_($pdo, $aNivel, $aGrado)) {
                    responder_error('El destino de un alumno no se ve válido.', 400);
                }
                /* La clave única uk_alumno lo impediría: no puede
                   haber dos alumnos con el mismo nombre en el grupo
                   destino. Se revisa antes de mover nada. */
                $stmtD = $pdo->prepare(
                    'SELECT id FROM alumnos
                     WHERE nombre = :nombre AND apellidos = :apellidos
                     AND nivel = :nivel AND grado = :grado AND id <> :id LIMIT 1'
                );
                $stmtD->execute([
                    ':nombre' => $fila['nombre'], ':apellidos' => $fila['apellidos'],
                    ':nivel' => $aNivel, ':grado' => $aGrado, ':id' => $id,
                ]);
                if ($stmtD->fetch() !== false) {
                    responder_error('Ya hay un alumno con el mismo nombre en el destino de '
                        . $fila['apellidos'] . ' ' . $fila['nombre'] . '.', 409);
                }
            }
            $plan[] = ['fila' => $fila, 'accion' => $acc, 'a_nivel' => $aNivel, 'a_grado' => $aGrado];
        }
    } catch (PDOException $e) {
        responder_error('No se pudo validar la promoción.', 500);
    }

    /* --- 2. Drive: mover las carpetas ANTES de tocar la base --- */
    $aPromover = array_values(array_filter($plan, function ($p) {
        return $p['accion'] === 'promover';
    }));
    $drive = ['movidas' => 0, 'sin_carpeta' => 0, 'omitido' => false, 'motivo' => ''];
    if (count($aPromover) > 0) {
        /* ¿Alguno tiene archivos en su nube? Solo entonces hace falta
           el token de Google (sin archivos no hay carpeta que mover). */
        $ids = [];
        foreach ($aPromover as $p) { $ids[] = (int)$p['fila']['id']; }
        $stmt = $pdo->prepare(
            'SELECT DISTINCT alumno_id FROM archivos_alumno WHERE alumno_id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $stmt->execute($ids);
        $conArchivos = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($conArchivos) > 0) {
            try {
                google_exigir_configurado_('mover las carpetas de los alumnos');
                $token = google_access_token_();
                /* La cadena del grupo origen se resuelve una vez y
                   los hijos de su carpeta se listan una sola vez. */
                $origenGradoId = pro_drive_cadena_leer_(
                    $token, [PRO_CARPETA_ALUMNOS_NOMBRE, $nivel, $grado]
                );
                if ($origenGradoId !== '') {
                    $hijos = pro_drive_listar_hijos_($token, $origenGradoId);
                    $carpetas = [];
                    foreach ($hijos as $h) {
                        if ((string)($h['mimeType'] ?? '') === 'application/vnd.google-apps.folder') {
                            $carpetas[(string)$h['name']] = (string)$h['id'];
                        }
                    }
                    $destinos = [];
                    foreach ($aPromover as $p) {
                        $carpetaNombre = (string)$p['fila']['apellidos'] . ' ' . (string)$p['fila']['nombre'];
                        if (!isset($carpetas[$carpetaNombre])) {
                            /* Sin carpeta en Drive (nunca subió nada
                               o se borró): nada que mover. */
                            $drive['sin_carpeta']++;
                            continue;
                        }
                        $clave = $p['a_nivel'] . '|' . $p['a_grado'];
                        if (!isset($destinos[$clave])) {
                            $destinos[$clave] = pro_drive_cadena_crear_(
                                $token, [PRO_CARPETA_ALUMNOS_NOMBRE, $p['a_nivel'], $p['a_grado']]
                            );
                        }
                        pro_drive_mover_carpeta_(
                            $token, $carpetas[$carpetaNombre], $carpetaNombre,
                            $origenGradoId, $destinos[$clave]
                        );
                        $movidas[] = [
                            'folder' => $carpetas[$carpetaNombre], 'nombre' => $carpetaNombre,
                            'viejo' => $origenGradoId, 'nuevo' => $destinos[$clave],
                        ];
                        $drive['movidas']++;
                    }
                } else {
                    $drive['sin_carpeta'] = count($aPromover);
                }
            } catch (Exception $e) {
                /* Algo falló en Drive: se devuelven las carpetas ya
                   movidas y NO se toca la base de datos. */
                if ($token !== '') {
                    foreach (array_reverse($movidas) as $m) {
                        try {
                            pro_drive_mover_carpeta_(
                                $token, $m['folder'], $m['nombre'], $m['nuevo'], $m['viejo']
                            );
                        } catch (Exception $e2) {}
                    }
                }
                responder_error('No se pudo mover una carpeta en Drive: ' . $e->getMessage()
                    . ' La promoción no se hizo; nada cambió.', 400);
            }
        } else {
            $drive['omitido'] = true;
            $drive['motivo'] = 'Ningún alumno a promover tiene archivos en su nube.';
        }
    }

    /* --- 3. Transacción: alumnos + auditoría --- */
    $resumen = ['promovidos' => 0, 'quedan' => 0, 'egresados' => 0];
    $resultado = [];
    try {
        $pdo->beginTransaction();
        foreach ($plan as $p) {
            $f = $p['fila'];
            $tipo = 'repetidor';
            if ($p['accion'] === 'promover') {
                $stmt = $pdo->prepare(
                    'UPDATE alumnos SET nivel = :an, grado = :ag
                     WHERE id = :id AND activo = 1 AND nivel = :on AND grado = :og'
                );
                $stmt->execute([
                    ':an' => $p['a_nivel'], ':ag' => $p['a_grado'],
                    ':id' => (int)$f['id'], ':on' => $nivel, ':og' => $grado,
                ]);
                if ($stmt->rowCount() !== 1) {
                    throw new Exception('Un alumno cambió mientras se promovía.');
                }
                $tipo = 'promovido';
                $resumen['promovidos']++;
            } elseif ($p['accion'] === 'egresar') {
                /* Baja con historia conservada (patrón Fase 17). */
                $stmt = $pdo->prepare(
                    'UPDATE alumnos SET activo = 0
                     WHERE id = :id AND activo = 1 AND nivel = :on AND grado = :og'
                );
                $stmt->execute([':id' => (int)$f['id'], ':on' => $nivel, ':og' => $grado]);
                if ($stmt->rowCount() !== 1) {
                    throw new Exception('Un alumno cambió mientras se promovía.');
                }
                $tipo = 'egresado';
                $resumen['egresados']++;
            } else {
                $resumen['quedan']++;
            }
            $stmt = $pdo->prepare(
                "INSERT INTO promociones
                 (lote, alumno_id, de_nivel, de_grado, de_grupo, a_nivel, a_grado, a_grupo, tipo, realizado_por)
                 VALUES (:lote, :aid, :dn, :dg, :dgr, :an, :ag, :agr, :tipo, :por)"
            );
            $stmt->execute([
                ':lote' => $lote, ':aid' => (int)$f['id'],
                ':dn' => $nivel, ':dg' => $grado,
                ':dgr' => (pro_grupo_de_grado_($grado) !== '' ? pro_grupo_de_grado_($grado) : null),
                ':an' => $p['a_nivel'], ':ag' => $p['a_grado'],
                ':agr' => ($p['a_grado'] !== null && pro_grupo_de_grado_($p['a_grado']) !== ''
                    ? pro_grupo_de_grado_($p['a_grado']) : null),
                ':tipo' => $tipo, ':por' => $usuario,
            ]);
            $resultado[] = [
                'id' => (int)$f['id'], 'nombre' => (string)$f['nombre'],
                'apellidos' => (string)$f['apellidos'], 'accion' => $p['accion'],
                'a_nivel' => $p['a_nivel'], 'a_grado' => $p['a_grado'],
            ];
        }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        /* La base se deshizo: se devuelven también las carpetas. */
        if ($token !== '') {
            foreach (array_reverse($movidas) as $m) {
                try {
                    pro_drive_mover_carpeta_(
                        $token, $m['folder'], $m['nombre'], $m['nuevo'], $m['viejo']
                    );
                } catch (Exception $e2) {}
            }
        }
        responder_error('No se pudo completar la promoción. Nada cambió.', 500);
    }

    responder_json([
        'ok' => true, 'lote' => $lote, 'resumen' => $resumen,
        'drive' => $drive, 'alumnos' => $resultado,
    ]);
}

responder_error('Acción no válida.', 400);

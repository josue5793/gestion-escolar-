<?php
/* =========================================================================
   api/base-datos.php — Gestión Escolar V 3.1 (Fase 10, Monitor de BD)
   Monitor de la base de datos, SOLO PARA MASTER.

   Acciones (?accion=..., solo GET):
   - resumen   (GET, master): tamaño total de la base y por tabla
     (information_schema.TABLES: DATA_LENGTH + INDEX_LENGTH) con el
     número de filas por tabla, en bytes (el frente lo pasa a KB/MB).
   - diagrama  (GET, master): las tablas con sus columnas, claves
     primarias y únicas (information_schema.COLUMNS + STATISTICS, en
     vivo, para que refleje la base real) + el mapa estático de
     relaciones lógicas (ver BD_RELACIONES_ abajo).

   SEGURIDAD:
   - Exige sesión master en el servidor (exigir_login(true)): un
     usuario normal (josuehl2) recibe 403 y ni siquiera ve la sección
     en el frente.
   - SOLO LECTURA: solo consultas SELECT sobre information_schema. No
     hay INSERT, UPDATE, DELETE ni ALTER, ni ninguna escritura, en
     este archivo. Solo se acepta GET.
   - NUNCA se muestra contenido de filas ni valores: solo nombres de
     tablas/columnas, conteos y tamaños. La columna `contrasena_hash`
     de `usuarios` se excluye explícitamente de la salida (ni siquiera
     se lista su nombre), y ninguna consulta lee la tabla `usuarios`
     ni ninguna otra tabla de datos: todo viene de information_schema.
   - Solo consultas fijas (sin valores del usuario en el SQL).

   NOTA: TABLE_ROWS de information_schema es aproximado en InnoDB
   (puede variar un poco frente a COUNT(*)); para un monitor es
   suficiente y evita contar fila por fila en cada carga.
   Fase 35 (10 dic 2026): esa aproximación ya NO basta — Inicio
   decía asistencia 523 filas y el Monitor 494, observaciones 11
   contra 9 y planeaciones 8 contra 7 (verificado en vivo 10 dic
   2026). El Monitor cuenta ahora las filas exactas con
   SELECT COUNT(*) por tabla (10 tablas, pequeñas, barato) y deja
   los tamaños (Datos/Índices/Total) como están en
   information_schema. Solo cambian lecturas; nada se escribe.
   ========================================================================= */

require_once __DIR__ . '/../auth.php';

$accion = trim((string)($_GET['accion'] ?? ''));

/* Solo master, antes de hacer nada. */
exigir_login(true);

/* Solo lectura por GET: cualquier otro método se rechaza. */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_error('Método no permitido.', 405);
}

try {
    $pdo = db();
} catch (Exception $e) {
    responder_error('No se pudo conectar con la base de datos.', 500);
}

/* Tamaño legible en el frente; aquí se devuelven bytes exactos. */

/* Relaciones LÓGICAS (el esquema no tiene claves foráneas reales).
   Se definen aquí, en el servidor, con un mapa estático documentado:
   - alumnos ↔ asistencia / calificaciones / observaciones, por
     nombre + apellidos + nivel + grado.
   - alumnos ↔ planeaciones, por periodo + nivel + grado.
   - alumnos ↔ horarios, por nivel + grupo.
   - alumnos ↔ esquemas_calificacion y classroom_map, por nivel.
   - periodos, usuarios, examenes y configuracion: sin relación de
     datos con las demás tablas (no aparecen en este mapa). */
define('BD_RELACIONES', [
    ['desde' => 'alumnos', 'hasta' => 'asistencia',
     'por' => 'nombre + apellidos + nivel + grado'],
    ['desde' => 'alumnos', 'hasta' => 'calificaciones',
     'por' => 'nombre + apellidos + nivel + grado'],
    ['desde' => 'alumnos', 'hasta' => 'observaciones',
     'por' => 'nombre + apellidos + nivel + grado'],
    ['desde' => 'alumnos', 'hasta' => 'planeaciones',
     'por' => 'periodo + nivel + grado'],
    ['desde' => 'alumnos', 'hasta' => 'horarios',
     'por' => 'nivel + grupo'],
    ['desde' => 'alumnos', 'hasta' => 'esquemas_calificacion',
     'por' => 'nivel'],
    ['desde' => 'alumnos', 'hasta' => 'classroom_map',
     'por' => 'nivel'],
]);

/* ==================== resumen (GET, master) ==================== */
/* Fase 35: filas exactas con COUNT(*) por tabla (ver la nota del
   encabezado). Los nombres de tabla salen de information_schema
   (identificadores del propio esquema, no del usuario); se citan con
   backticks tras validar que solo llevan letras, dígitos y _. */
function bd_contar_filas_($pdo, $tabla) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $tabla)) return 0;
    try {
        return (int)$pdo->query('SELECT COUNT(*) FROM `' . $tabla . '`')->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}
if ($accion === 'resumen') {
    try {
        $stmt = $pdo->query(
            'SELECT TABLE_NAME AS tabla,' .
            ' DATA_LENGTH AS datos, INDEX_LENGTH AS indices,' .
            ' (DATA_LENGTH + INDEX_LENGTH) AS total' .
            ' FROM information_schema.TABLES' .
            ' WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
        );
        $filas = $stmt->fetchAll();
    } catch (Exception $e) {
        responder_error('No se pudo leer el tamaño de la base de datos.', 500);
    }
    $tablas = [];
    $totalBytes = 0;
    $totalFilas = 0;
    foreach ($filas as $f) {
        $datos = (int)$f['datos'];
        $indices = (int)$f['indices'];
        $total = (int)$f['total'];
        $nFilas = bd_contar_filas_($pdo, (string)$f['tabla']);
        $totalBytes += $total;
        $totalFilas += $nFilas;
        $tablas[] = [
            'tabla' => $f['tabla'],
            'filas' => $nFilas,
            'datos' => $datos,
            'indices' => $indices,
            'total' => $total,
        ];
    }
    responder_json([
        'ok' => true,
        'totalBytes' => $totalBytes,
        'totalTablas' => count($tablas),
        'totalFilas' => $totalFilas,
        'tablas' => $tablas,
    ]);
}

/* ==================== diagrama (GET, master) ==================== */
if ($accion === 'diagrama') {
    try {
        /* Columnas de cada tabla, en el orden del esquema. */
        $stmtCols = $pdo->query(
            'SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna,' .
            ' DATA_TYPE AS tipo, CHARACTER_MAXIMUM_LENGTH AS largo,' .
            ' NUMERIC_PRECISION AS precision_num, NUMERIC_SCALE AS escala_num,' .
            ' IS_NULLABLE AS nulo, COLUMN_KEY AS clave' .
            ' FROM information_schema.COLUMNS' .
            ' WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION'
        );
        $columnas = $stmtCols->fetchAll();
        /* Índices: clave primaria (PRIMARY) y únicos (NON_UNIQUE = 0). */
        $stmtIdx = $pdo->query(
            'SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna,' .
            ' INDEX_NAME AS indice, NON_UNIQUE AS no_unico' .
            ' FROM information_schema.STATISTICS' .
            ' WHERE TABLE_SCHEMA = DATABASE()'
        );
        $indices = $stmtIdx->fetchAll();
        /* Conteos por tabla (para el encabezado de cada caja).
           Fase 35: exactos con COUNT(*), como en `resumen`. */
        $stmtFilas = $pdo->query(
            'SELECT TABLE_NAME AS tabla' .
            ' FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        );
        $conteos = [];
        foreach ($stmtFilas->fetchAll() as $f) {
            $conteos[$f['tabla']] = bd_contar_filas_($pdo, (string)$f['tabla']);
        }
    } catch (Exception $e) {
        responder_error('No se pudo leer el esquema de la base de datos.', 500);
    }
    /* Claves primarias y únicas por tabla+columna. */
    $esPk = [];
    $esUnica = [];
    foreach ($indices as $ix) {
        $clave = $ix['tabla'] . '.' . $ix['columna'];
        if ($ix['indice'] === 'PRIMARY') {
            $esPk[$clave] = true;
        } elseif ((int)$ix['no_unico'] === 0) {
            $esUnica[$clave] = true;
        }
    }
    $tablas = [];
    $porTabla = [];
    foreach ($columnas as $c) {
        /* NUNCA exponer la columna de la contraseña: ni su nombre. */
        if ($c['columna'] === 'contrasena_hash') continue;
        $tabla = $c['tabla'];
        if (!isset($porTabla[$tabla])) {
            $porTabla[$tabla] = [];
            $tablas[] = $tabla;
        }
        $tipo = $c['tipo'];
        if ($c['largo'] !== null && $c['largo'] !== '') {
            $tipo .= '(' . $c['largo'] . ')';
        } elseif ($c['precision_num'] !== null && $c['precision_num'] !== '') {
            $tipo .= '(' . $c['precision_num'];
            if ($c['escala_num'] !== null && $c['escala_num'] !== '') {
                $tipo .= ',' . $c['escala_num'];
            }
            $tipo .= ')';
        }
        $clave = $tabla . '.' . $c['columna'];
        $porTabla[$tabla][] = [
            'nombre' => $c['columna'],
            'tipo' => $tipo,
            'nulo' => $c['nulo'] === 'YES',
            'pk' => isset($esPk[$clave]),
            'unica' => isset($esUnica[$clave]),
        ];
    }
    $salida = [];
    foreach ($tablas as $tabla) {
        $salida[] = [
            'tabla' => $tabla,
            'filas' => $conteos[$tabla] ?? 0,
            'columnas' => $porTabla[$tabla],
        ];
    }
    responder_json([
        'ok' => true,
        'tablas' => $salida,
        'relaciones' => BD_RELACIONES,
    ]);
}

responder_error('Acción no válida.', 400);

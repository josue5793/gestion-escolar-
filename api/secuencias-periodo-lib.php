<?php
/* =========================================================================
   api/secuencias-periodo-lib.php — Gestión Escolar V 3.2 (Fase 47)
   Secuencias didácticas de periodo (diseño 10 dic 2026,
   revision-secuencias-periodo-2/diseno-secuencias.md).

   Librería compartida por api/secuencias-periodo.php (importación,
   lista, progreso, planes) y api/planeacion.php (sesion_hoy lee la
   sesión del día desde la BD). No despacha acciones ni exige sesión:
   eso lo hace cada endpoint.

   Almacenamiento aditivo:
   - Tabla nueva `secuencia_sesiones`: una fila por sesión con fecha,
     hora (la de la sección I del PDF), bloque, tema,
     inicio/desarrollo/cierre, producto, evaluación, ajuste, plan
     diario guardado, marca de realizada y observación del maestro.
   - `planeaciones.tipo` gana el valor 'periodo' (ENUM) y la columna
     `fecha_fin` (fin del periodo; `fecha` ya es el inicio). Las
     filas existentes no se tocan.
   Importación idempotente: la clave es (tipo='periodo', nivel,
   grado, periodo, ciclo_escolar, materia). Reimportar actualiza el
   contenido de las sesiones por su número pero NUNCA borra la marca
   de realizada, la observación ni el plan guardado de Josué, y no
   duplica la secuencia.
   ========================================================================= */

/* Auto-asegurado aditivo (patrón Fase 7): crea la tabla y las
   columnas si faltan; un fallo no tumba la petición.
   Fase 47b: camino rápido sin DDL. En la verificación en vivo de
   la 47 (11 dic 2026) cada petición al endpoint nuevo corría
   CREATE TABLE IF NOT EXISTS + SHOW COLUMNS (+ ALTER si faltaba
   algo); con lista, detalle y marcar coincidiendo, los bloqueos
   de metadatos de InfinityFree dejaban el guardado sin respuesta
   visible. Ahora una sola lectura a information_schema confirma
   que el esquema ya está completo y se sale sin tocar DDL; el
   DDL solo corre la primera vez o si falta algo. */
function plp_asegurar_($pdo) {
    try {
        $filas = $pdo->query(
            "SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna,
                    COLUMN_TYPE AS tipo
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND ((TABLE_NAME = 'secuencia_sesiones'
                     AND COLUMN_NAME IN ('hora', 'observacion', 'realizada', 'plan'))
                 OR (TABLE_NAME = 'planeaciones'
                     AND COLUMN_NAME IN ('fecha_fin', 'tipo')))"
        )->fetchAll();
        $tiene = [];
        $tipoPeriodo = false;
        foreach ($filas as $f) {
            $tiene[$f['tabla'] . '.' . $f['columna']] = true;
            if ($f['tabla'] === 'planeaciones' && $f['columna'] === 'tipo'
                && strpos((string)$f['tipo'], "'periodo'") !== false) {
                $tipoPeriodo = true;
            }
        }
        if ($tipoPeriodo
            && isset($tiene['secuencia_sesiones.hora'])
            && isset($tiene['secuencia_sesiones.observacion'])
            && isset($tiene['secuencia_sesiones.realizada'])
            && isset($tiene['secuencia_sesiones.plan'])
            && isset($tiene['planeaciones.fecha_fin'])) {
            return; /* esquema completo: nada de DDL en el camino caliente */
        }
    } catch (Exception $e) {
        /* Sin information_schema se sigue al auto-asegurado clásico. */
    }
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS secuencia_sesiones (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                planeacion_id INT UNSIGNED NOT NULL,
                n TINYINT UNSIGNED NOT NULL,
                fecha DATE NULL,
                hora VARCHAR(20) NULL,
                bloque VARCHAR(20) NULL,
                tema VARCHAR(200) NOT NULL,
                inicio TEXT NULL,
                desarrollo TEXT NULL,
                cierre TEXT NULL,
                producto VARCHAR(300) NULL,
                evaluacion VARCHAR(300) NULL,
                ajuste TEXT NULL,
                sin_sesion TINYINT(1) NOT NULL DEFAULT 0,
                motivo VARCHAR(200) NULL,
                plan MEDIUMTEXT NULL,
                realizada TINYINT(1) NOT NULL DEFAULT 0,
                realizada_en DATETIME NULL,
                observacion TEXT NULL,
                PRIMARY KEY (id),
                KEY idx_sec_ses_planeacion_fecha (planeacion_id, fecha),
                KEY idx_sec_ses_planeacion_n (planeacion_id, n)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        /* Columnas por si la tabla existiera de una corrida parcial. */
        $columnas = [
            ['hora', 'ADD COLUMN hora VARCHAR(20) NULL AFTER fecha'],
            ['observacion', 'ADD COLUMN observacion TEXT NULL AFTER realizada_en'],
        ];
        foreach ($columnas as $c) {
            $cols = $pdo->query('SHOW COLUMNS FROM secuencia_sesiones LIKE "' . $c[0] . '"')->fetchAll();
            if (!count($cols)) $pdo->exec('ALTER TABLE secuencia_sesiones ' . $c[1]);
        }
        $cols = $pdo->query('SHOW COLUMNS FROM planeaciones LIKE "fecha_fin"')->fetchAll();
        if (!count($cols)) {
            $pdo->exec('ALTER TABLE planeaciones ADD COLUMN fecha_fin DATE NULL AFTER fecha');
        }
        $cols = $pdo->query('SHOW COLUMNS FROM planeaciones LIKE "tipo"')->fetchAll();
        if (count($cols) && strpos((string)$cols[0]['Type'], "'periodo'") === false) {
            $pdo->exec("ALTER TABLE planeaciones MODIFY COLUMN tipo ENUM('tema','mensual','periodo') NOT NULL DEFAULT 'tema'");
        }
    } catch (Exception $e) {
        /* Sin tabla nueva se sigue: sesion_hoy cae al camino mensual
           y la importación reporta su error claro. */
    }
}

/* Fecha válida AAAA-MM-DD o null. */
function plp_fecha_valida_($fecha) {
    $fecha = trim((string)$fecha);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) return null;
    list($y, $m, $d) = array_map('intval', explode('-', $fecha));
    return checkdate($m, $d, $y) ? $fecha : null;
}

/* Importa (o reimporta) una secuencia de periodo estructurada.
   $d: materia, nivel, grado, periodo, ciclo_escolar, horario,
   campo_formativo, ejes, problema, proyecto, pda, adecuaciones,
   evaluacion, duracion, docUrl (opcional), textoSecuencia (opcional).
   $sesiones: filas con n, fecha, hora, bloque, tema, inicio,
   desarrollo, cierre, producto, evaluacion, ajuste, sin_sesion,
   motivo. Devuelve [id, creada(bool), insertadas, actualizadas].
   Transacción: o entra completa o no entra. */
function plp_importar_($pdo, $d, $sesiones) {
    plp_asegurar_($pdo);
    $fechas = [];
    foreach ($sesiones as $s) {
        $f = plp_fecha_valida_($s['fecha'] ?? '');
        if ($f) $fechas[] = $f;
    }
    sort($fechas);
    $fechaIni = $fechas ? $fechas[0] : date('Y-m-d');
    $fechaFin = $fechas ? $fechas[count($fechas) - 1] : $fechaIni;
    $conActividad = 0;
    foreach ($sesiones as $s) if (empty($s['sin_sesion'])) $conActividad++;

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT id FROM planeaciones
             WHERE tipo = 'periodo' AND nivel = :nivel AND grado = :grado
               AND periodo = :periodo AND ciclo_escolar = :ciclo AND materia = :materia
             ORDER BY id ASC LIMIT 1"
        );
        $stmt->execute([
            ':nivel' => $d['nivel'], ':grado' => $d['grado'],
            ':periodo' => $d['periodo'], ':ciclo' => $d['ciclo_escolar'],
            ':materia' => $d['materia'],
        ]);
        $existente = $stmt->fetch();
        $creada = !$existente;
        if ($creada) {
            $stmt = $pdo->prepare(
                "INSERT INTO planeaciones
                 (fecha, fecha_fin, periodo, nivel, grado, materia, tema, proposito,
                  sesiones, duracion, evaluacion, texto_secuencia, doc_secuencia_url,
                  tipo, ciclo_escolar, horario, campo_formativo, proyecto, ejes,
                  problema, pda, adecuaciones)
                 VALUES (:fecha, :fecha_fin, :periodo, :nivel, :grado, :materia, :tema,
                         :proposito, :sesiones, :duracion, :evaluacion, :texto, :doc,
                         'periodo', :ciclo, :horario, :campo, :proyecto, :ejes,
                         :problema, :pda, :adecuaciones)"
            );
            $stmt->execute([
                ':fecha' => $fechaIni, ':fecha_fin' => $fechaFin,
                ':periodo' => $d['periodo'], ':nivel' => $d['nivel'],
                ':grado' => $d['grado'], ':materia' => $d['materia'],
                ':tema' => $d['proyecto'] ?? '', ':proposito' => $d['proyecto'] ?? '',
                ':sesiones' => $conActividad, ':duracion' => (int)($d['duracion'] ?? 50),
                ':evaluacion' => $d['evaluacion'] ?? '',
                ':texto' => $d['textoSecuencia'] ?? null,
                ':doc' => $d['docUrl'] ?? null,
                ':ciclo' => $d['ciclo_escolar'], ':horario' => $d['horario'] ?? null,
                ':campo' => $d['campo_formativo'] ?? null,
                ':proyecto' => $d['proyecto'] ?? null, ':ejes' => $d['ejes'] ?? null,
                ':problema' => $d['problema'] ?? null, ':pda' => $d['pda'] ?? null,
                ':adecuaciones' => $d['adecuaciones'] ?? null,
            ]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $id = (int)$existente['id'];
            /* Reimportar: se actualiza la metadata y el rango; el Doc
               enlazado solo se sustituye si viene uno nuevo. */
            $stmt = $pdo->prepare(
                'UPDATE planeaciones SET fecha = :fecha, fecha_fin = :fecha_fin,
                        sesiones = :sesiones, horario = :horario,
                        campo_formativo = :campo, proyecto = :proyecto,
                        ejes = :ejes, problema = :problema, pda = :pda,
                        adecuaciones = :adecuaciones, evaluacion = :evaluacion,
                        doc_secuencia_url = COALESCE(:doc, doc_secuencia_url)
                 WHERE id = :id'
            );
            $stmt->execute([
                ':fecha' => $fechaIni, ':fecha_fin' => $fechaFin,
                ':sesiones' => $conActividad, ':horario' => $d['horario'] ?? null,
                ':campo' => $d['campo_formativo'] ?? null,
                ':proyecto' => $d['proyecto'] ?? null, ':ejes' => $d['ejes'] ?? null,
                ':problema' => $d['problema'] ?? null, ':pda' => $d['pda'] ?? null,
                ':adecuaciones' => $d['adecuaciones'] ?? null,
                ':evaluacion' => $d['evaluacion'] ?? '',
                ':doc' => $d['docUrl'] ?? null, ':id' => $id,
            ]);
        }

        $insertadas = 0;
        $actualizadas = 0;
        $sel = $pdo->prepare(
            'SELECT id FROM secuencia_sesiones WHERE planeacion_id = :pid AND n = :n LIMIT 1'
        );
        $ins = $pdo->prepare(
            'INSERT INTO secuencia_sesiones
             (planeacion_id, n, fecha, hora, bloque, tema, inicio, desarrollo,
              cierre, producto, evaluacion, ajuste, sin_sesion, motivo)
             VALUES (:pid, :n, :fecha, :hora, :bloque, :tema, :inicio, :desarrollo,
                     :cierre, :producto, :evaluacion, :ajuste, :sin_sesion, :motivo)'
        );
        /* Al actualizar NO se tocan plan, realizada, realizada_en ni
           observacion: son el trabajo de Josué. */
        $upd = $pdo->prepare(
            'UPDATE secuencia_sesiones SET fecha = :fecha, hora = :hora,
                    bloque = :bloque, tema = :tema, inicio = :inicio,
                    desarrollo = :desarrollo, cierre = :cierre,
                    producto = :producto, evaluacion = :evaluacion,
                    ajuste = :ajuste, sin_sesion = :sin_sesion, motivo = :motivo
             WHERE id = :id'
        );
        foreach ($sesiones as $s) {
            $valores = [
                ':fecha' => plp_fecha_valida_($s['fecha'] ?? ''),
                ':hora' => ($s['hora'] ?? '') !== '' ? $s['hora'] : null,
                ':bloque' => ($s['bloque'] ?? '') !== '' ? $s['bloque'] : null,
                ':tema' => (string)($s['tema'] ?? ''),
                ':inicio' => ($s['inicio'] ?? '') !== '' ? $s['inicio'] : null,
                ':desarrollo' => ($s['desarrollo'] ?? '') !== '' ? $s['desarrollo'] : null,
                ':cierre' => ($s['cierre'] ?? '') !== '' ? $s['cierre'] : null,
                ':producto' => ($s['producto'] ?? '') !== '' ? $s['producto'] : null,
                ':evaluacion' => ($s['evaluacion'] ?? '') !== '' ? $s['evaluacion'] : null,
                ':ajuste' => ($s['ajuste'] ?? '') !== '' ? $s['ajuste'] : null,
                ':sin_sesion' => !empty($s['sin_sesion']) ? 1 : 0,
                ':motivo' => ($s['motivo'] ?? '') !== '' ? $s['motivo'] : null,
            ];
            $sel->execute([':pid' => $id, ':n' => (int)$s['n']]);
            $fila = $sel->fetch();
            if ($fila) {
                $upd->execute($valores + [':id' => (int)$fila['id']]);
                $actualizadas++;
            } else {
                $ins->execute($valores + [':pid' => $id, ':n' => (int)$s['n']]);
                $insertadas++;
            }
        }
        $pdo->commit();
        return [$id, $creada, $insertadas, $actualizadas];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/* Sesión de periodo para un grupo y una fecha (para sesion_hoy).
   Precedencia del diseño: periodo en rango > mensual > nada.
   Devuelve null si el grupo no tiene secuencia de periodo cuyo
   rango contenga la fecha; si la tiene, [planeacion, sesion, estado]
   con estado hoy/proxima/sin_mas. Fail-open: cualquier error de BD
   devuelve null y Ahora sigue con el camino mensual. */
function plp_sesion_hoy_($pdo, $nivel, $grado, $fecha) {
    try {
        plp_asegurar_($pdo);
        $stmt = $pdo->prepare(
            "SELECT id, materia, proyecto, periodo, ciclo_escolar AS cicloEscolar,
                    sesiones, doc_secuencia_url AS docUrl
             FROM planeaciones
             WHERE tipo = 'periodo' AND nivel = :nivel AND grado = :grado
               AND fecha <= :fecha AND (fecha_fin IS NULL OR fecha_fin >= :fecha2)
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':nivel' => $nivel, ':grado' => $grado,
                        ':fecha' => $fecha, ':fecha2' => $fecha]);
        $p = $stmt->fetch();
        if (!$p) return null;
        $stmt = $pdo->prepare(
            'SELECT id, n, DATE_FORMAT(fecha, "%Y-%m-%d") AS fecha, hora, bloque,
                    tema, inicio, desarrollo, cierre, producto, evaluacion, ajuste,
                    sin_sesion, motivo, plan, realizada, observacion,
                    DATE_FORMAT(realizada_en, "%Y-%m-%d %H:%i") AS realizadaEn
             FROM secuencia_sesiones WHERE planeacion_id = :pid ORDER BY n ASC'
        );
        $stmt->execute([':pid' => (int)$p['id']]);
        $sesiones = $stmt->fetchAll();
        $sesion = null;
        $estado = 'sin_mas';
        foreach ($sesiones as $s) {
            if ((string)$s['fecha'] === $fecha) { $sesion = $s; $estado = 'hoy'; break; }
        }
        if ($sesion === null) {
            foreach ($sesiones as $s) {
                if ((string)$s['fecha'] > $fecha) { $sesion = $s; $estado = 'proxima'; break; }
            }
        }
        if ($sesion !== null) {
            $sesion['id'] = (int)$sesion['id'];
            $sesion['n'] = (int)$sesion['n'];
            $sesion['sin_sesion'] = ((int)$sesion['sin_sesion'] === 1);
            $sesion['realizada'] = ((int)$sesion['realizada'] === 1);
            $sesion['tema_manual'] = $sesion['tema'];
            $sesion['totalSesiones'] = count($sesiones);
        }
        $p['id'] = (int)$p['id'];
        $p['sesiones'] = (int)$p['sesiones'];
        $p['tipo'] = 'periodo';
        $p['tienePlanes'] = false;
        $p['docPlanesUrl'] = null;
        return [$p, $sesion, $estado];
    } catch (Exception $e) {
        return null;
    }
}

<?php
/* =========================================================================
   api/config_store.php — Gestión Escolar V 3.0 (Fase 5)
   Almacén clave/valor de la configuración de la app (tabla
   `configuracion`), compartido por api/configuracion.php y api/logo.php.

   Este archivo solo define funciones; no ejecuta nada al incluirlo
   (salvo require_once de config.php para db()). Las claves que usa la
   Fase 5:
   - logo_drive_id : ID del archivo del logo en Drive (carpeta Logos).
   - reloj_tipo    : 'digital' | 'analogico' (defecto 'digital').
   - reloj_formato : '24' | '12' (defecto '24').
   - periodo_activo: periodo que se propone por defecto en los
     formularios (defecto 'Segundo Trimestre').

   La tabla se crea sola si no existe (CREATE TABLE IF NOT EXISTS,
   como la tabla `examenes` de la Fase 4). Nunca borra nada.
   ========================================================================= */

require_once __DIR__ . '/../config.php';

/* Crea la tabla `configuracion` si no existe. */
function cfg_asegurar_tabla_() {
    $pdo = db();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS configuracion ('
        . 'clave VARCHAR(60) NOT NULL, '
        . 'valor TEXT NULL, '
        . 'PRIMARY KEY (clave)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

/* Lee el valor de una clave, o $defecto si no existe. */
function cfg_leer_($clave, $defecto = '') {
    cfg_asegurar_tabla_();
    $stmt = db()->prepare('SELECT valor FROM configuracion WHERE clave = :clave');
    $stmt->execute([':clave' => $clave]);
    $v = $stmt->fetchColumn();
    if ($v === false || $v === null) return $defecto;
    return (string)$v;
}

/* Lee varias claves de una vez; devuelve [clave => valor]. */
function cfg_leer_varias_($claves) {
    $out = [];
    foreach ($claves as $c) $out[$c] = cfg_leer_($c, '');
    return $out;
}

/* Guarda una clave (INSERT o UPDATE). */
function cfg_guardar_($clave, $valor) {
    cfg_asegurar_tabla_();
    $stmt = db()->prepare(
        'INSERT INTO configuracion (clave, valor) VALUES (:clave, :valor)
         ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
    );
    $stmt->execute([':clave' => $clave, ':valor' => (string)$valor]);
}

/* Borra una clave (para quitar el logo, por ejemplo). */
function cfg_borrar_($clave) {
    cfg_asegurar_tabla_();
    $stmt = db()->prepare('DELETE FROM configuracion WHERE clave = :clave');
    $stmt->execute([':clave' => $clave]);
}

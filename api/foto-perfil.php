<?php
/* =========================================================================
   api/foto-perfil.php — Gestión Escolar V 3.1 (Fase 28, foto de perfil)

   Sirve UNA foto de perfil (GET ?tipo=alumno|maestro&id=...). Es la
   ÚNICA forma de ver una foto: la ruta directa del archivo está
   denegada por .htaccess y el nombre aleatorio no se le muestra a
   nadie (el frente solo conoce esta URL con el id).

   ACCESO (son fotos de menores: nunca públicas):
   - Sesión de maestro (cualquier maestro): ve la foto de cualquier
     alumno y de cualquier maestro.
   - Sesión de alumno: solo tipo=alumno y solo de su propio grupo
     (mismo nivel y grado que su sesión, que es como ve a sus
     compañeros). Nunca ve fotos de maestros ni de otros grupos.
   - Sin sesión: 401. Foto inexistente o sin foto: 404 (el frente
     muestra el avatar de iniciales).
   - El id que no es número, el tipo que no es alumno/maestro o el
     archivo que ya no está en disco: 404, igual que si no existiera.

   La foto se sirve con su MIME real, su tamaño y caché privada de
   una hora (el navegador la guarda; al cambiar la foto, el nombre
   aleatorio cambia y la caché vieja no estorba).
   ========================================================================= */

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/foto-perfil-lib.php';

$tipo = trim((string)($_GET['tipo'] ?? ''));
$id = (int)($_GET['id'] ?? 0);

function foto_404_() {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Foto no encontrada.';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Método no permitido.';
    exit;
}
if (($tipo !== 'alumno' && $tipo !== 'maestro') || $id <= 0) {
    foto_404_();
}

try {
    $pdo = db();
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo conectar con la base de datos.';
    exit;
}

sesion_iniciar();
/* Fase 32: refresca nivel/grado desde la ficha (el maestro pudo
   cambiar el grupo o promover al alumno desde el login). */
sesion_alumno_refrescar_($pdo);
$esMaestro = !empty($_SESSION['usuario']);
$alumnoSesion = null;
if (!$esMaestro) {
    if (empty($_SESSION['alumno_id'])) {
        http_response_code(401);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Sesión inválida o expirada.';
        exit;
    }
    $alumnoSesion = [
        'alumno_id' => (int)$_SESSION['alumno_id'],
        'nivel' => (string)($_SESSION['alumno_nivel'] ?? ''),
        'grado' => (string)($_SESSION['alumno_grado'] ?? ''),
    ];
}

try {
    if ($tipo === 'alumno') {
        $stmt = $pdo->prepare(
            'SELECT ca.foto, a.nivel, a.grado FROM cuentas_alumno ca
             JOIN alumnos a ON a.id = ca.alumno_id
             WHERE ca.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();
        if (!$fila) foto_404_();
        /* Un alumno solo ve fotos de su propio grupo (sus compañeros).
           El maestro ve todas. */
        if ($alumnoSesion !== null
            && ((string)$fila['nivel'] !== $alumnoSesion['nivel']
                || (string)$fila['grado'] !== $alumnoSesion['grado'])) {
            foto_404_();
        }
        $nombre = (string)($fila['foto'] ?? '');
    } else {
        /* Foto de maestro: solo con sesión de maestro. Un alumno
           nunca pide fotos de maestros (su panel no las muestra). */
        if ($alumnoSesion !== null) foto_404_();
        $stmt = $pdo->prepare(
            'SELECT foto FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();
        if (!$fila) foto_404_();
        $nombre = (string)($fila['foto'] ?? '');
    }
} catch (Exception $e) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No se pudo leer la foto.';
    exit;
}

if ($nombre === '' || !foto_nombre_valido_($nombre)) foto_404_();
$ruta = FOTO_PERFIL_DIR . '/' . $nombre;
if (!is_file($ruta)) foto_404_();

header('Content-Type: ' . foto_mime_($nombre));
header('Content-Length: ' . filesize($ruta));
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: inline; filename="' . $nombre . '"');
readfile($ruta);
exit;

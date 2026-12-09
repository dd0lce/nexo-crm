<?php
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/adjuntos.php';

$yo = (int) requiere_login()['id'];

function no_encontrado(): never
{
    http_response_code(404);
    exit('No encontrado. <a href="contactos.php">Volver a Contactos</a>');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $st = db()->prepare('SELECT a.nombre, a.ruta FROM archivos a JOIN contactos c ON c.id = a.contacto_id
        WHERE a.id = ? AND (? = 1 OR c.responsable_id = ?)');
    $st->execute([(int) ($_GET['archivo'] ?? 0), (int) puede('ver_todo'), $yo]);
    $archivo = $st->fetch();
    $ruta = __DIR__ . '/' . ($archivo['ruta'] ?? '');
    if (!$archivo || !is_file($ruta)) {
        no_encontrado();
    }
    header('Content-Type: application/octet-stream');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($ruta));
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($archivo['nombre']));
    readfile($ruta);
    exit;
}

$id = (int) ($_GET['contacto'] ?? 0);
$st = db()->prepare('SELECT responsable_id FROM contactos WHERE id = ? AND (? = 1 OR responsable_id = ?)');
$st->execute([$id, (int) puede('ver_todo'), $yo]);
$contacto = $st->fetch() ?: no_encontrado();

$volver = function (string $resultado) use ($id): never {
    header("Location: contactos.php?id=$id&$resultado");
    exit;
};

if (isset($_POST['eliminar_nota'])) {
    requiere_permiso('eliminar');
    db()->prepare('DELETE FROM notas WHERE id = ? AND contacto_id = ?')->execute([(int) $_POST['eliminar_nota'], $id]);
    $volver('ok=borrado');
}

if (isset($_POST['eliminar_archivo'])) {
    requiere_permiso('eliminar');
    $datos = [(int) $_POST['eliminar_archivo'], $id];
    $st = db()->prepare('SELECT ruta FROM archivos WHERE id = ? AND contacto_id = ?');
    $st->execute($datos);
    $ruta = (string) $st->fetchColumn();
    db()->prepare('DELETE FROM archivos WHERE id = ? AND contacto_id = ?')->execute($datos);
    borrar_archivo($ruta);
    $volver('ok=borrado');
}

puede_editar($contacto['responsable_id']) || requiere_permiso('editar_todo');

if (isset($_POST['nota'])) {
    $nota = trim($_POST['nota']);
    if ($nota === '' || mb_strlen($nota) > 5000) {
        $volver('error=nota');
    }
    db()->prepare('INSERT INTO notas (contacto_id, usuario_id, contenido) VALUES (?, ?, ?)')->execute([$id, $yo, $nota]);
    $volver('ok=nota');
}

$archivo = $_FILES['archivo'] ?? null;
$ruta = 'uploads/' . bin2hex(random_bytes(16));
if (($archivo['error'] ?? null) !== UPLOAD_ERR_OK || !$archivo['size'] || mb_strlen($archivo['name']) > 150
    || !move_uploaded_file($archivo['tmp_name'], __DIR__ . "/$ruta")) {
    $volver('error=archivo');
}
db()->prepare('INSERT INTO archivos (contacto_id, usuario_id, nombre, ruta, tipo_mime, tamano_bytes) VALUES (?, ?, ?, ?, ?, ?)')
    ->execute([$id, $yo, $archivo['name'], $ruta, mime_content_type(__DIR__ . "/$ruta"), $archivo['size']]);
$volver('ok=archivo');

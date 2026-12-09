<?php
require __DIR__ . '/includes/config.php';
$u = requiere_login();

// Solo páginas del mismo sitio, para que un enlace no mande a otro dominio
function destino_local(?string $url): string
{
    return preg_match('~^[\w-]+\.php(\?[\w=&%-]*)?$~', $url ?? '') ? $url : 'dashboard.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$volver = $_POST['volver'] ?? null;

if (isset($_POST['id'])) {
    $st = db()->prepare('SELECT enlace FROM notificaciones WHERE id = ? AND usuario_id = ?');
    $st->execute([(int) $_POST['id'], $u['id']]);
    $enlace = $st->fetchColumn();
    db()->prepare('UPDATE notificaciones SET leida = TRUE WHERE id = ? AND usuario_id = ?')
        ->execute([(int) $_POST['id'], $u['id']]);
    header('Location: ' . destino_local($enlace ?: $volver));
    exit;
}

db()->prepare('UPDATE notificaciones SET leida = TRUE WHERE usuario_id = ?')->execute([$u['id']]);
header('Location: ' . destino_local($volver));

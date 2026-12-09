<?php
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'] as $name) {
    if (!defined($name) && ($value = getenv($name)) !== false) {
        define($name, $value);
    }
}

define('MAX_INTENTOS', 3);
define('MINUTOS_BLOQUEO', 15);

ini_set('display_errors', '0');
date_default_timezone_set('America/Mazatlan');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

function db(): PDO
{
    static $pdo;
    $faltantes = array_filter(
        ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS'],
        static fn(string $name): bool => !defined($name)
            || ($name !== 'DB_PASS' && constant($name) === '')
    );
    if ($faltantes) {
        throw new RuntimeException(
            'Configura DB_HOST, DB_NAME, DB_USER y DB_PASS en includes/config.local.php o como variables de entorno.'
        );
    }

    return $pdo ??= new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '" . date('P') . "'",
        ]
    );
}

function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function requiere_login(): array
{
    static $activo;
    if (!empty($_SESSION['usuario']) && $activo === null) {
        $st = db()->prepare("SELECT 1 FROM usuarios WHERE id = ? AND estado = 'activo'");
        $st->execute([$_SESSION['usuario']['id']]);
        $activo = (bool) $st->fetchColumn();
    }
    if (!$activo) {
        unset($_SESSION['usuario']);
        header('Location: index.html');
        exit;
    }
    return $_SESSION['usuario'];
}

function puede(string $permiso): bool
{
    static $permisos;
    if ($permisos === null) {
        $st = db()->prepare(
            "SELECT p.clave FROM usuarios u
             JOIN rol_permiso rp ON rp.rol_id = u.rol_id
             JOIN permisos p ON p.id = rp.permiso_id
             WHERE u.id = ?"
        );
        $st->execute([requiere_login()['id']]);
        $permisos = $st->fetchAll(PDO::FETCH_COLUMN);
    }
    return in_array($permiso, $permisos, true);
}

function puede_editar(?int $responsable_id): bool
{
    return puede('editar_todo')
        || (puede('editar_propios') && $responsable_id === (int) requiere_login()['id']);
}

function requiere_permiso(string $permiso): void
{
    if (!puede($permiso)) {
        http_response_code(403);
        exit('No tienes permiso para realizar esta acción. <a href="dashboard.php">Volver al Dashboard</a>');
    }
}

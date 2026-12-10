<?php
require_once __DIR__ . '/config.php';

const MODULOS = [
    'dashboard'     => ['Dashboard',     '#e64980', 'dashboard',     16.6667, 16.6667],
    'contactos'     => ['Contactos',     '#845ef7', 'contactos',     18.3333, 16.6667],
    'empresas'      => ['Empresas',      '#f76707', 'empresas',      15,      18.3333],
    'oportunidades' => ['Oportunidades', '#228be6', 'oportunidades', 18.3333, 16.6667],
    'actividades'   => ['Actividades',   '#15aabf', 'actividades',   16.6667, 18.3333],
    'reportes'      => ['Reportes',      '#37b24d', 'reportes',      16.6667, 16.6667],
    'configuracion' => ['Configuración', '#5c677d', 'configuracion', 20, 16.6667],
];

function icono(string $nombre, float $w, float $h): string
{
    return '<span class="ic"><img src="assets/icons/' . $nombre . '.svg" width="' . $w . '" height="' . $h . '" alt=""></span>';
}

function dinero(float $v, int $decimales = 0): string
{
    return '$' . number_format($v, $decimales, ',', '.');
}

function opciones(array $opciones, mixed $actual): string
{
    $html = '';
    foreach ($opciones as $valor => $texto) {
        $html .= '<option value="' . e((string) $valor) . '"' . ((string) $valor === (string) $actual ? ' selected' : '') . '>' . e($texto) . '</option>';
    }
    return $html;
}

function usuarios_asignables(?int $actual): array
{
    $st = db()->prepare("SELECT id, CONCAT(nombre, ' ', apellido) FROM usuarios WHERE estado = 'activo' OR id = ? ORDER BY nombre, apellido");
    $st->execute([$actual]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

function leer_campos(array $campos): array
{
    $datos = [];
    $error = '';
    foreach ($campos as $campo => $def) {
        $datos[$campo] = trim($_POST[$campo] ?? '') ?: null;
        if (($def[3] ?? false) && !$datos[$campo]) {
            $error = "$def[0] es obligatorio.";
        } elseif (mb_strlen($datos[$campo] ?? '') > $def[1]) {
            $error = "$def[0] admite máximo $def[1] caracteres.";
        }
    }
    return [$datos, $error];
}

function campos_texto(array $campos, array $fila): string
{
    $html = '';
    foreach ($campos as $campo => $def) {
        $html .= '<label class="campo"><span>' . e($def[0]) . '</span><input type="' . $def[2] . '" name="' . $campo
            . '" value="' . e($fila[$campo]) . '" maxlength="' . $def[1] . '"' . (($def[3] ?? false) ? ' required' : '') . '></label>';
    }
    return $html;
}

function guardar(string $tabla, array $datos, int $id): void
{
    $sql = ($id ? 'UPDATE' : 'INSERT INTO') . " $tabla SET " . implode(' = ?, ', array_keys($datos)) . ' = ?'
        . ($id ? ' WHERE id = ?' : '');
    db()->prepare($sql)->execute([...array_values($datos), ...($id ? [$id] : [])]);
}

function layout_inicio(string $actual): array
{
    $u = requiere_login();
    $iniciales = mb_substr($u['nombre'], 0, 1) . mb_substr($u['apellido'], 0, 1);
    $titulo = MODULOS[$actual][0] ?? 'Búsqueda';
    $notifs = db()->prepare('SELECT id, titulo, mensaje, leida FROM notificaciones WHERE usuario_id = ?
        ORDER BY leida, creado_en DESC, id DESC LIMIT 5');
    $notifs->execute([$u['id']]);
    $notifs = $notifs->fetchAll();
    $sinLeer = db()->prepare('SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND NOT leida');
    $sinLeer->execute([$u['id']]);
    $sinLeer = (int) $sinLeer->fetchColumn();
    ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titulo) ?> · Nexo CRM</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/styles.css">
</head>
<body class="app">
  <aside class="sidebar">
    <a class="logo" href="dashboard.php"><span class="logo-n">N</span> Nexo CRM</a>
    <label class="buscar buscar-menu">
      <?= icono('buscar', 16.6667, 16.6667) ?>
      <input type="search" placeholder="Buscar…" aria-label="Buscar en menú"
             oninput="document.querySelectorAll('.nav a').forEach(a=>a.hidden=!a.textContent.toLowerCase().includes(this.value.toLowerCase()))">
    </label>
    <nav class="nav">
      <span class="nav-seccion">TODAS LAS APPS</span>
      <?php foreach (MODULOS as $clave => [$nombre, $color, $ic, $w, $h]): ?>
        <?php if ($clave === 'configuracion' && !puede('administrar_usuarios')) { continue; } ?>
        <a href="<?= $clave ?>.php" class="<?= $clave === $actual ? 'activo' : '' ?>"<?= $clave === $actual ? ' aria-current="page"' : '' ?>>
          <span class="nav-ic" style="background:<?= $color ?>"><?= icono($ic, $w, $h) ?></span>
          <?= e($nombre) ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-usuario">
      <span class="avatar"><?= e($iniciales) ?></span>
      <div>
        <strong><?= e($u['nombre'] . ' ' . $u['apellido']) ?></strong>
        <small><?= e($u['puesto']) ?></small>
      </div>
      <a href="logout.php" title="Cerrar sesión" aria-label="Cerrar sesión"><?= icono('salir', 16.6667, 16.6667) ?></a>
    </div>
  </aside>

  <div class="principal">
    <header class="topbar">
      <form class="buscar" action="buscar.php" role="search">
        <?= icono('buscar', 16.6667, 16.6667) ?>
        <input type="search" name="q" value="<?= $actual === 'buscar' ? e($_GET['q'] ?? '') : '' ?>" placeholder="Buscar contactos, empresas, oportunidades…" aria-label="Buscar" required>
      </form>
      <div class="acciones">
        <details class="perfil notif-menu">
          <summary class="notif" title="Notificaciones" aria-label="Notificaciones<?= $sinLeer ? " ($sinLeer sin leer)" : '' ?>">
            <?= icono('campana', 16.6668, 18.3378) ?><?php if ($sinLeer): ?><i></i><?php endif; ?>
          </summary>
          <form class="menu notifs" method="post" action="notificaciones.php">
            <input type="hidden" name="volver" value="<?= e(basename($_SERVER['PHP_SELF'])) ?>">
            <div class="notifs-titulo"><strong>Notificaciones</strong>
              <?php if ($sinLeer): ?><button name="todas" value="1">Marcar todas como leídas</button><?php endif; ?></div>
            <?php foreach ($notifs as $n): ?>
              <button class="notif-item<?= $n['leida'] ? '' : ' nueva' ?>" name="id" value="<?= (int) $n['id'] ?>">
                <strong><?= e($n['titulo']) ?></strong><small><?= e($n['mensaje']) ?></small></button>
            <?php endforeach; ?>
            <?php if (!$notifs): ?><p class="tenue">Sin notificaciones</p><?php endif; ?>
          </form>
        </details>
        <span class="sep"></span>
        <details class="perfil">
          <summary>
            <span class="avatar avatar-claro"><?= e($iniciales) ?></span>
            <?= e($u['nombre'] . ' ' . $u['apellido']) ?>
            <?= icono('abajo', 11.6667, 6.66667) ?>
          </summary>
          <div class="menu">
            <?php if (puede('administrar_usuarios')): ?><a href="configuracion.php">Configuración</a><?php endif; ?>
            <a href="logout.php">Cerrar sesión</a>
          </div>
        </details>
      </div>
    </header>
    <main class="contenido">
    <?php
    return $u;
}

function layout_fin(): void
{
    echo "    </main>\n  </div>\n</body>\n</html>\n";
}

function pagina_vacia(string $modulo, string $descripcion): void
{
    layout_inicio($modulo);
    [$nombre, $color, $ic, $w, $h] = MODULOS[$modulo];
    ?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1"><?= e($nombre) ?></h1>
          <p><?= e($descripcion) ?></p>
        </div>
      </div>
      <section class="tarjeta vacio">
        <span class="nav-ic nav-ic-grande" style="background:<?= $color ?>"><?= icono($ic, $w, $h) ?></span>
        <h3>Módulo en construcción</h3>
        <p>Esta sección se implementará en la siguiente entrega.</p>
        <a class="btn btn-secundario" href="dashboard.php">Volver al Dashboard</a>
      </section>
    <?php
    layout_fin();
}

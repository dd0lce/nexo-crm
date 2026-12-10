<?php
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/adjuntos.php';

const CAMPOS = [
    'nombre'    => ['Nombre', 120, 'text', true],
    'rfc'       => ['RFC', 13, 'text'],
    'industria' => ['Industria', 80, 'text'],
    'telefono'  => ['Teléfono', 20, 'tel'],
    'sitio_web' => ['Sitio web', 160, 'url'],
    'direccion' => ['Dirección', 200, 'text'],
    'ciudad'    => ['Ciudad', 80, 'text'],
];
const AVISOS = [
    'guardada'  => 'Empresa guardada.',
    'eliminada' => 'Empresa eliminada.',
] + AVISOS_ADJUNTO;

$yo = (int) requiere_login()['id'];
$id = (int) ($_GET['id'] ?? 0);
$empresa = array_fill_keys(array_keys(CAMPOS), null) + ['estado' => 'activa', 'responsable_id' => $yo];
$ok = AVISOS[$_GET['ok'] ?? ''] ?? '';
$error = ERRORES_ADJUNTO[$_GET['error'] ?? ''] ?? '';

if ($id) {
    $st = db()->prepare('SELECT * FROM empresas WHERE id = ? AND (? = 1 OR responsable_id = ?)');
    $st->execute([$id, (int) puede('ver_todo'), $yo]);
    $empresa = $st->fetch();
    if (!$empresa) {
        http_response_code(404);
        exit('Empresa no encontrada. <a href="empresas.php">Volver a Empresas</a>');
    }
}

$titulo = $id ? $empresa['nombre'] : 'Nueva empresa';
$editable = puede_editar($empresa['responsable_id']);
$usuarios = usuarios_asignables($empresa['responsable_id']);

if (isset($_POST['eliminar'])) {
    requiere_permiso('eliminar');
    $st = db()->prepare('SELECT ruta FROM archivos WHERE empresa_id = ?');
    $st->execute([$id]);
    $rutas = $st->fetchAll(PDO::FETCH_COLUMN);
    try {
        db()->prepare('DELETE FROM empresas WHERE id = ?')->execute([$id]);
        array_map('borrar_archivo', $rutas);
        header('Location: empresas.php?ok=eliminada');
        exit;
    } catch (PDOException $e) {
        if ($e->errorInfo[1] !== 1451) {
            throw $e;
        }
        $error = 'No se puede eliminar porque tiene oportunidades. Márcala como inactiva.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $editable || requiere_permiso('editar_todo');

    [$datos, $error] = leer_campos(CAMPOS);
    $empresa = $datos + $empresa;
    $empresa['rfc'] = $empresa['rfc'] ? mb_strtoupper($empresa['rfc']) : null;
    $empresa['estado'] = ($_POST['estado'] ?? '') === 'inactiva' ? 'inactiva' : 'activa';
    if (puede('editar_todo')) {
        $responsable = (int) ($_POST['responsable_id'] ?? 0);
        $empresa['responsable_id'] = isset($usuarios[$responsable]) ? $responsable : null;
    }

    $error = $error ?: match (true) {
        $empresa['rfc'] && !preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', $empresa['rfc']) => 'El RFC no tiene un formato válido.',
        $empresa['sitio_web'] && !preg_match('~^https?://[^\s/]+~i', $empresa['sitio_web']) => 'El sitio web debe empezar con http:// o https://.',
        default => '',
    };

    if (!$error) {
        try {
            guardar('empresas', array_intersect_key($empresa, CAMPOS + ['estado' => 1, 'responsable_id' => 1]), $id);
            header('Location: empresas.php?ok=guardada');
            exit;
        } catch (PDOException $e) {
            if ($e->errorInfo[1] !== 1062) {
                throw $e;
            }
            $error = 'Ya existe una empresa con ese RFC.';
        }
    }
}

if ($id || isset($_GET['nueva'])) {
    layout_inicio('empresas');
    ?>
      <div class="encabezado">
        <div class="titulos">
          <a href="empresas.php">← Empresas</a>
          <h1 class="h1"><?= e($titulo) ?></h1>
        </div>
      </div>
      <?php if ($ok && !$error): ?><div class="alerta" role="status"><?= $ok ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alerta alerta-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form class="tarjeta" method="post">
        <fieldset class="formulario"<?= $editable ? '' : ' disabled' ?>>
          <?= campos_texto(CAMPOS, $empresa) ?>
          <label class="campo"><span>Estado</span>
            <select name="estado">
              <?= opciones(['activa' => 'Activa', 'inactiva' => 'Inactiva'], $empresa['estado']) ?>
            </select></label>
          <label class="campo"><span>Responsable</span>
            <select name="responsable_id"<?= puede('editar_todo') ? '' : ' disabled' ?>>
              <option value="">Sin asignar</option>
              <?= opciones($usuarios, $empresa['responsable_id']) ?>
            </select></label>
        </fieldset>
        <div class="formulario-botones">
          <?php if ($editable): ?><button class="btn btn-primario">Guardar</button><?php endif; ?>
          <?php if ($id && puede('eliminar')): ?>
            <button class="btn btn-peligro" name="eliminar" value="1" formnovalidate
                    onclick="return confirm('¿Eliminar esta empresa? También se borran sus notas y archivos. Sus contactos se conservan sin empresa.')">Eliminar</button>
          <?php endif; ?>
        </div>
      </form>
      <?php if ($id) { seccion_adjuntos('empresa', $id, $editable); } ?>
    <?php
    layout_fin();
    exit;
}

$q = trim($_GET['q'] ?? '');
$st = db()->prepare("SELECT e.*, CONCAT(u.nombre, ' ', u.apellido) responsable
    FROM empresas e LEFT JOIN usuarios u ON u.id = e.responsable_id
    WHERE (? = 1 OR e.responsable_id = ?) AND CONCAT_WS(' ', e.nombre, e.rfc, e.industria, e.ciudad) LIKE ?
    ORDER BY e.nombre");
$st->execute([(int) puede('ver_todo'), $yo, '%' . addcslashes($q, '%_\\') . '%']);
$empresas = $st->fetchAll();

layout_inicio('empresas');
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1">Empresas</h1>
          <p>Cuentas corporativas y su información fiscal.</p>
        </div>
        <?php if ($editable): ?>
          <a class="btn btn-primario" href="empresas.php?nueva"><?= icono('mas', 13.3333, 13.3333) ?> Nueva empresa</a>
        <?php endif; ?>
      </div>
      <?php if ($ok): ?><div class="alerta" role="status"><?= $ok ?></div><?php endif; ?>

      <form class="tarjeta filtros" method="get">
        <label class="campo"><span>Buscar</span>
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Nombre, RFC, industria o ciudad"></label>
        <button class="btn btn-secundario">Buscar</button>
      </form>

      <section class="tarjeta">
        <div class="tabla-wrap">
          <table>
            <thead><tr><th>Empresa</th><th>RFC</th><th>Industria</th><th>Ciudad</th><th>Responsable</th><th>Estado</th></tr></thead>
            <tbody>
              <?php foreach ($empresas as $f): ?>
                <tr><td><a href="empresas.php?id=<?= (int) $f['id'] ?>"><?= e($f['nombre']) ?></a></td>
                  <td><?= e($f['rfc'] ?? '—') ?></td><td><?= e($f['industria'] ?? '—') ?></td><td><?= e($f['ciudad'] ?? '—') ?></td>
                  <td><?= e($f['responsable'] ?? 'Sin asignar') ?></td>
                  <td><span class="badge badge-<?= $f['estado'] === 'activa' ? 'exito' : 'neutro' ?>"><?= ucfirst($f['estado']) ?></span></td></tr>
              <?php endforeach; ?>
              <?php if (!$empresas): ?><tr><td colspan="6" class="tenue">No se encontraron empresas.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
<?php layout_fin();

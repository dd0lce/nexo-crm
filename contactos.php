<?php
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/adjuntos.php';

const CAMPOS = [
    'nombre'   => ['Nombre', 60, 'text', true],
    'apellido' => ['Apellido', 60, 'text', true],
    'correo'   => ['Correo', 120, 'email'],
    'telefono' => ['Teléfono', 20, 'tel'],
    'puesto'   => ['Puesto', 80, 'text'],
    'cliente_desde' => ['Cliente desde', 10, 'date'],
];
const ESTADOS = ['prospecto' => 'Prospecto', 'cliente' => 'Cliente', 'inactivo' => 'Inactivo'];
const AVISOS = [
    'guardado'  => 'Contacto guardado.',
    'eliminado' => 'Contacto eliminado.',
    'nota'      => 'Nota agregada.',
    'archivo'   => 'Archivo subido.',
    'borrado'   => 'Elemento eliminado.',
];
const BADGE_ESTADO = ['prospecto' => 'aviso', 'cliente' => 'exito', 'inactivo' => 'neutro'];

$yo = (int) requiere_login()['id'];
$id = (int) ($_GET['id'] ?? 0);
$contacto = array_fill_keys(array_keys(CAMPOS), null) + ['estado' => 'prospecto', 'empresa_id' => null, 'responsable_id' => $yo];
$ok = AVISOS[$_GET['ok'] ?? ''] ?? '';
$error = ERRORES_ADJUNTO[$_GET['error'] ?? ''] ?? '';

if ($id) {
    $st = db()->prepare('SELECT * FROM contactos WHERE id = ? AND (? = 1 OR responsable_id = ?)');
    $st->execute([$id, (int) puede('ver_todo'), $yo]);
    $contacto = $st->fetch();
    if (!$contacto) {
        http_response_code(404);
        exit('Contacto no encontrado. <a href="contactos.php">Volver a Contactos</a>');
    }
}

$titulo = $id ? "{$contacto['nombre']} {$contacto['apellido']}" : 'Nuevo contacto';
$editable = puede_editar($contacto['responsable_id']);
$usuarios = usuarios_asignables($contacto['responsable_id']);
$st = db()->prepare('SELECT id, nombre FROM empresas WHERE ? = 1 OR responsable_id = ? OR id = ? ORDER BY nombre');
$st->execute([(int) puede('ver_todo'), $yo, $contacto['empresa_id']]);
$empresas = $st->fetchAll(PDO::FETCH_KEY_PAIR);

if (isset($_POST['eliminar'])) {
    requiere_permiso('eliminar');
    $st = db()->prepare('SELECT ruta FROM archivos WHERE contacto_id = ?');
    $st->execute([$id]);
    $rutas = $st->fetchAll(PDO::FETCH_COLUMN);
    db()->prepare('DELETE FROM contactos WHERE id = ?')->execute([$id]);
    array_map('borrar_archivo', $rutas);
    header('Location: contactos.php?ok=eliminado');
    exit;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $editable || requiere_permiso('editar_todo');

    [$datos, $error] = leer_campos(CAMPOS);
    $contacto = $datos + $contacto;
    $estado = $_POST['estado'] ?? '';
    $contacto['estado'] = isset(ESTADOS[$estado]) ? $estado : 'prospecto';
    $empresa = (int) ($_POST['empresa_id'] ?? 0);
    $contacto['empresa_id'] = isset($empresas[$empresa]) ? $empresa : null;
    if (puede('editar_todo')) {
        $responsable = (int) ($_POST['responsable_id'] ?? 0);
        $contacto['responsable_id'] = isset($usuarios[$responsable]) ? $responsable : null;
    }

    $desde = $contacto['cliente_desde'];
    $error = $error ?: match (true) {
        $contacto['correo'] && !filter_var($contacto['correo'], FILTER_VALIDATE_EMAIL) => 'El correo no es válido.',
        $desde && date('Y-m-d', strtotime($desde)) !== $desde => 'La fecha no es válida.',
        default => '',
    };

    if (!$error) {
        guardar('contactos', array_intersect_key($contacto, CAMPOS + ['estado' => 1, 'empresa_id' => 1, 'responsable_id' => 1]), $id);
        header('Location: contactos.php?ok=guardado');
        exit;
    }
}

if ($id || isset($_GET['nuevo'])) {
    layout_inicio('contactos');
    ?>
      <div class="encabezado">
        <div class="titulos">
          <a href="contactos.php">← Contactos</a>
          <h1 class="h1"><?= e($titulo) ?></h1>
        </div>
      </div>
      <?php if ($ok && !$error): ?><div class="alerta" role="status"><?= $ok ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alerta alerta-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form class="tarjeta" method="post">
        <fieldset class="formulario"<?= $editable ? '' : ' disabled' ?>>
          <?= campos_texto(CAMPOS, $contacto) ?>
          <label class="campo"><span>Empresa</span>
            <select name="empresa_id">
              <option value="">Sin empresa</option>
              <?= opciones($empresas, $contacto['empresa_id']) ?>
            </select></label>
          <label class="campo"><span>Estado</span>
            <select name="estado">
              <?= opciones(ESTADOS, $contacto['estado']) ?>
            </select></label>
          <label class="campo"><span>Responsable</span>
            <select name="responsable_id"<?= puede('editar_todo') ? '' : ' disabled' ?>>
              <option value="">Sin asignar</option>
              <?= opciones($usuarios, $contacto['responsable_id']) ?>
            </select></label>
        </fieldset>
        <div class="formulario-botones">
          <?php if ($editable): ?><button class="btn btn-primario">Guardar</button><?php endif; ?>
          <?php if ($id && puede('eliminar')): ?>
            <button class="btn btn-peligro" name="eliminar" value="1" formnovalidate
                    onclick="return confirm('¿Eliminar este contacto? También se borran sus actividades, notas y archivos.')">Eliminar</button>
          <?php endif; ?>
        </div>
      </form>
      <?php if ($id) { seccion_adjuntos('c.id', $id, $editable); } ?>
    <?php
    layout_fin();
    exit;
}

$q = trim($_GET['q'] ?? '');
$st = db()->prepare("SELECT c.*, em.nombre empresa, CONCAT(u.nombre, ' ', u.apellido) responsable
    FROM contactos c LEFT JOIN empresas em ON em.id = c.empresa_id LEFT JOIN usuarios u ON u.id = c.responsable_id
    WHERE (? = 1 OR c.responsable_id = ?) AND CONCAT_WS(' ', c.nombre, c.apellido, c.correo, c.telefono, c.puesto, em.nombre) LIKE ?
    ORDER BY c.nombre, c.apellido");
$st->execute([(int) puede('ver_todo'), $yo, '%' . addcslashes($q, '%_\\') . '%']);
$contactos = $st->fetchAll();

layout_inicio('contactos');
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1">Contactos</h1>
          <p>Personas clave de tus clientes y prospectos.</p>
        </div>
        <?php if ($editable): ?>
          <a class="btn btn-primario" href="contactos.php?nuevo"><?= icono('mas', 13.3333, 13.3333) ?> Nuevo contacto</a>
        <?php endif; ?>
      </div>
      <?php if ($ok): ?><div class="alerta" role="status"><?= $ok ?></div><?php endif; ?>

      <form class="tarjeta filtros" method="get">
        <label class="campo"><span>Buscar</span>
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Nombre, correo, teléfono, puesto o empresa"></label>
        <button class="btn btn-secundario">Buscar</button>
      </form>

      <section class="tarjeta">
        <div class="tabla-wrap">
          <table>
            <thead><tr><th>Contacto</th><th>Empresa</th><th>Puesto</th><th>Correo</th><th>Teléfono</th><th>Responsable</th><th>Estado</th></tr></thead>
            <tbody>
              <?php foreach ($contactos as $c): ?>
                <tr><td><a href="contactos.php?id=<?= (int) $c['id'] ?>"><?= e("{$c['nombre']} {$c['apellido']}") ?></a></td>
                  <td><?= e($c['empresa'] ?? '—') ?></td><td><?= e($c['puesto'] ?? '—') ?></td><td><?= e($c['correo'] ?? '—') ?></td>
                  <td><?= e($c['telefono'] ?? '—') ?></td><td><?= e($c['responsable'] ?? 'Sin asignar') ?></td>
                  <td><span class="badge badge-<?= BADGE_ESTADO[$c['estado']] ?>"><?= ESTADOS[$c['estado']] ?></span></td></tr>
              <?php endforeach; ?>
              <?php if (!$contactos): ?><tr><td colspan="7" class="tenue">No se encontraron contactos.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
<?php layout_fin();

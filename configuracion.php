<?php
require __DIR__ . '/includes/layout.php';

const ESTADOS = ['activo' => 'Activo', 'pendiente' => 'Pendiente', 'inactivo' => 'Inactivo'];

$yo = (int) requiere_login()['id'];
requiere_permiso('administrar_usuarios');

$roles = db()->query('SELECT id, nombre FROM roles ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $rol = (int) ($_POST['rol_id'] ?? 0);
    $estado = $_POST['estado'] ?? '';
    $valido = $id && $id !== $yo && isset($roles[$rol], ESTADOS[$estado]);
    if ($valido) {
        guardar('usuarios', ['rol_id' => $rol, 'estado' => $estado], $id);
    }
    header('Location: configuracion.php?' . ($valido ? 'ok' : 'error'));
    exit;
}

$usuarios = db()->query('SELECT id, nombre, apellido, correo, puesto, rol_id, estado, ultimo_acceso FROM usuarios ORDER BY nombre, apellido')->fetchAll();

layout_inicio('configuracion');
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1">Configuración</h1>
          <p>Usuarios y roles. No puedes cambiar tu propia cuenta.</p>
        </div>
      </div>
      <?php if (isset($_GET['ok'])): ?><div class="alerta" role="status">Usuario actualizado.</div><?php endif; ?>
      <?php if (isset($_GET['error'])): ?><div class="alerta alerta-error" role="alert">No se pudo actualizar el usuario.</div><?php endif; ?>

      <section class="tarjeta">
        <div class="tabla-wrap">
          <table>
            <thead><tr><th>Usuario</th><th>Correo</th><th>Puesto</th><th>Último acceso</th><th>Rol</th><th>Estado</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($usuarios as $f):
                  $nombre = e("{$f['nombre']} {$f['apellido']}");
                  $attrs = 'form="u' . $f['id'] . '"' . ((int) $f['id'] === $yo ? ' disabled' : ''); ?>
                <tr><td><?= $nombre ?></td><td><?= e($f['correo']) ?></td><td><?= e($f['puesto'] ?? '—') ?></td>
                  <td><?= $f['ultimo_acceso'] ? date('d/m/Y H:i', strtotime($f['ultimo_acceso'])) : 'Nunca' ?></td>
                  <td class="campo-celda"><select name="rol_id" aria-label="Rol de <?= $nombre ?>" <?= $attrs ?>><?= opciones($roles, $f['rol_id']) ?></select></td>
                  <td class="campo-celda"><select name="estado" aria-label="Estado de <?= $nombre ?>" <?= $attrs ?>><?= opciones(ESTADOS, $f['estado']) ?></select></td>
                  <td><form id="u<?= (int) $f['id'] ?>" method="post"><button class="btn btn-secundario" name="id" value="<?= (int) $f['id'] ?>" <?= $attrs ?>>Guardar</button></form></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
<?php layout_fin();

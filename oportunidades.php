<?php
require __DIR__ . '/includes/layout.php';

const CAMPOS = [
    'nombre'          => ['Nombre', 150, 'text', true],
    'cierre_estimado' => ['Cierre estimado', 10, 'date'],
    'motivo_perdida'  => ['Motivo de pérdida (solo si se perdió)', 200, 'text'],
];
const AVISOS = [
    'guardada'  => 'Oportunidad guardada.',
    'eliminada' => 'Oportunidad eliminada.',
    'movida'    => 'Etapa actualizada.',
    'producto'  => 'Productos actualizados.',
];
const ERRORES = ['producto' => 'No se pudo agregar el producto. Revisa la cantidad, el precio y el descuento (0 a 100).'];
const CERRADAS = ['Ganado', 'Perdido'];
const VALOR_MAX = 9999999999.99;

$yo = (int) requiere_login()['id'];
$id = (int) ($_GET['id'] ?? 0);
$q = trim($_GET['q'] ?? '');
$etapas = db()->query('SELECT id, nombre FROM etapas ORDER BY orden')->fetchAll(PDO::FETCH_KEY_PAIR);
$op = array_fill_keys(array_keys(CAMPOS), null)
    + ['empresa_id' => null, 'contacto_id' => null, 'etapa_id' => array_key_first($etapas), 'responsable_id' => $yo, 'valor' => 0, 'fecha_cierre' => null];
$ok = AVISOS[$_GET['ok'] ?? ''] ?? '';
$error = ERRORES[$_GET['error'] ?? ''] ?? '';

// Los reportes y los ingresos del mes dependen de fecha_cierre: se fija al cerrar y se borra al reabrir
function cambiar_etapa(array $op, int $etapa, array $etapas, bool $nueva): array
{
    $cerrada = in_array($etapas[$etapa], CERRADAS, true);
    if (!$cerrada) {
        $op['fecha_cierre'] = null;
    } elseif ($nueva || $etapa !== (int) $op['etapa_id'] || !$op['fecha_cierre']) {
        $op['fecha_cierre'] = date('Y-m-d');
    }
    if ($etapas[$etapa] !== 'Perdido') {
        $op['motivo_perdida'] = null;
    }
    $op['etapa_id'] = $etapa;
    return $op;
}

if ($id) {
    $st = db()->prepare('SELECT * FROM oportunidades WHERE id = ? AND (? = 1 OR responsable_id = ?)');
    $st->execute([$id, (int) puede('ver_todo'), $yo]);
    $op = $st->fetch();
    if (!$op) {
        http_response_code(404);
        exit('Oportunidad no encontrada. <a href="oportunidades.php">Volver a Oportunidades</a>');
    }
}

$titulo = $id ? $op['nombre'] : 'Nueva oportunidad';
$editable = puede_editar($op['responsable_id']);
$productos = [];
if ($id) {
    $st = db()->prepare('SELECT op.*, p.nombre, p.sku, op.cantidad * op.precio_unitario * (1 - op.descuento / 100) subtotal
        FROM oportunidad_producto op JOIN productos p ON p.id = op.producto_id WHERE op.oportunidad_id = ? ORDER BY p.nombre');
    $st->execute([$id]);
    $productos = $st->fetchAll();
    if ($productos) {
        $op['valor'] = round(array_sum(array_column($productos, 'subtotal')), 2);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['eliminar'])) {
        requiere_permiso('eliminar');
        db()->prepare('DELETE FROM oportunidades WHERE id = ?')->execute([$id]);
        header('Location: oportunidades.php?ok=eliminada');
        exit;
    }

    $editable || requiere_permiso('editar_todo');
}

if ($id && isset($_POST['mover'])) {
    $etapa = (int) $_POST['mover'];
    if (isset($etapas[$etapa])) {
        $op = cambiar_etapa($op, $etapa, $etapas, false);
        guardar('oportunidades', array_intersect_key($op, ['etapa_id' => 1, 'fecha_cierre' => 1, 'motivo_perdida' => 1]), $id);
    }
    header('Location: oportunidades.php?' . http_build_query(['ok' => 'movida'] + ($q === '' ? [] : ['q' => $q])));
    exit;
}

if ($id && (isset($_POST['agregar_producto']) || isset($_POST['quitar_producto']))) {
    $db = db();
    $db->beginTransaction();
    $valido = true;
    if (isset($_POST['quitar_producto'])) {
        $db->prepare('DELETE FROM oportunidad_producto WHERE oportunidad_id = ? AND producto_id = ?')
            ->execute([$id, (int) $_POST['quitar_producto']]);
    } else {
        $st = $db->prepare('SELECT precio FROM productos WHERE id = ? AND activo');
        $st->execute([(int) ($_POST['producto_id'] ?? 0)]);
        $lista = $st->fetchColumn();
        $cantidad = filter_var($_POST['cantidad'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
        $precio = filter_var(($_POST['precio_unitario'] ?? '') === '' ? $lista : $_POST['precio_unitario'], FILTER_VALIDATE_FLOAT);
        $descuento = filter_var(($_POST['descuento'] ?? '') === '' ? 0 : $_POST['descuento'], FILTER_VALIDATE_FLOAT);
        $valido = $lista !== false && $cantidad !== false && $precio !== false && $descuento !== false
            && $precio >= 0 && $precio <= VALOR_MAX && $descuento >= 0 && $descuento <= 100;
        if ($valido) {
            $db->prepare('INSERT INTO oportunidad_producto (oportunidad_id, producto_id, cantidad, precio_unitario, descuento) VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE cantidad = VALUES(cantidad), precio_unitario = VALUES(precio_unitario), descuento = VALUES(descuento)')
                ->execute([$id, (int) $_POST['producto_id'], $cantidad, $precio, $descuento]);
        }
    }
    // Con productos, el valor es su suma. Al quitar el último se conserva y vuelve a ser editable
    $st = $db->prepare('SELECT ROUND(SUM(cantidad * precio_unitario * (1 - descuento / 100)), 2) FROM oportunidad_producto WHERE oportunidad_id = ?');
    $st->execute([$id]);
    $total = $st->fetchColumn();
    if ($valido && $total <= VALOR_MAX) {
        if ($total !== null) {
            guardar('oportunidades', ['valor' => $total], $id);
        }
        $db->commit();
        header("Location: oportunidades.php?id=$id&ok=producto");
    } else {
        $db->rollBack();
        header("Location: oportunidades.php?id=$id&error=producto");
    }
    exit;
}

if ($id || isset($_GET['nueva'])) {
    $usuarios = usuarios_asignables($op['responsable_id']);
    $todo = (int) puede('ver_todo');
    $st = db()->prepare('SELECT id, nombre FROM empresas WHERE ? = 1 OR responsable_id = ? OR id = ? ORDER BY nombre');
    $st->execute([$todo, $yo, $op['empresa_id']]);
    $empresas = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $st = db()->prepare("SELECT c.id, CONCAT(c.nombre, ' ', c.apellido, IF(em.id IS NULL, '', CONCAT(' — ', em.nombre))) nombre, c.empresa_id
        FROM contactos c LEFT JOIN empresas em ON em.id = c.empresa_id
        WHERE ? = 1 OR c.responsable_id = ? OR c.id = ? ORDER BY c.nombre, c.apellido");
    $st->execute([$todo, $yo, $op['contacto_id']]);
    $contactos = array_column($st->fetchAll(), null, 'id');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        [$datos, $error] = leer_campos(CAMPOS);
        $etapa = (int) ($_POST['etapa_id'] ?? 0);
        $op = cambiar_etapa($datos + $op, isset($etapas[$etapa]) ? $etapa : (int) $op['etapa_id'], $etapas, !$id);
        $empresa = (int) ($_POST['empresa_id'] ?? 0);
        $op['empresa_id'] = isset($empresas[$empresa]) ? $empresa : null;
        $contacto = (int) ($_POST['contacto_id'] ?? 0);
        $op['contacto_id'] = isset($contactos[$contacto]) ? $contacto : null;
        if (puede('editar_todo')) {
            $responsable = (int) ($_POST['responsable_id'] ?? 0);
            $op['responsable_id'] = isset($usuarios[$responsable]) ? $responsable : null;
        }
        $valor = $op['valor'];
        if (!$productos) {
            $op['valor'] = trim($_POST['valor'] ?? '') ?: 0;
            $valor = filter_var($op['valor'], FILTER_VALIDATE_FLOAT);
        }

        $cierre = $op['cierre_estimado'];
        $suEmpresa = $contactos[$op['contacto_id']]['empresa_id'] ?? null;
        $error = $error ?: match (true) {
            !$op['empresa_id'] => 'Elige una empresa.',
            $suEmpresa && (int) $suEmpresa !== $op['empresa_id'] => 'El contacto pertenece a otra empresa.',
            !$op['responsable_id'] => 'Elige un responsable.',
            $valor === false || $valor < 0 || $valor > VALOR_MAX => 'El valor no es válido.',
            $cierre && date('Y-m-d', strtotime($cierre)) !== $cierre => 'La fecha de cierre estimado no es válida.',
            default => '',
        };

        if (!$error) {
            guardar('oportunidades', array_intersect_key($op, CAMPOS + array_flip(['empresa_id', 'contacto_id', 'etapa_id', 'responsable_id', 'valor', 'fecha_cierre'])), $id);
            header('Location: oportunidades.php?id=' . ($id ?: db()->lastInsertId()) . '&ok=guardada');
            exit;
        }
    }

    layout_inicio('oportunidades');
    ?>
      <div class="encabezado">
        <div class="titulos">
          <a href="oportunidades.php">← Oportunidades</a>
          <h1 class="h1"><?= e($titulo) ?></h1>
          <?php if ($op['fecha_cierre'] && !$error): ?><p>Cerrada el <?= date('d/m/Y', strtotime($op['fecha_cierre'])) ?></p><?php endif; ?>
        </div>
      </div>
      <?php if ($ok && !$error): ?><div class="alerta" role="status"><?= $ok ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alerta alerta-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form class="tarjeta" method="post" action="oportunidades.php?<?= $id ? "id=$id" : 'nueva' ?>">
        <fieldset class="formulario"<?= $editable ? '' : ' disabled' ?>>
          <?= campos_texto(CAMPOS, $op) ?>
          <label class="campo"><span>Empresa</span>
            <select name="empresa_id" required>
              <option value="">Elige una empresa</option>
              <?= opciones($empresas, $op['empresa_id']) ?>
            </select></label>
          <label class="campo"><span>Contacto</span>
            <select name="contacto_id">
              <option value="">Sin contacto</option>
              <?= opciones(array_column($contactos, 'nombre', 'id'), $op['contacto_id']) ?>
            </select></label>
          <label class="campo"><span>Etapa</span>
            <select name="etapa_id"><?= opciones($etapas, $op['etapa_id']) ?></select></label>
          <label class="campo"><span>Valor<?= $productos ? ' (suma de los productos)' : '' ?></span>
            <input type="number" name="valor" min="0" max="<?= VALOR_MAX ?>" step="0.01" value="<?= e((string) $op['valor']) ?>"<?= $productos ? ' disabled' : '' ?>></label>
          <label class="campo"><span>Responsable</span>
            <select name="responsable_id" required<?= puede('editar_todo') ? '' : ' disabled' ?>><?= opciones($usuarios, $op['responsable_id']) ?></select></label>
        </fieldset>
        <div class="formulario-botones">
          <?php if ($editable): ?><button class="btn btn-primario">Guardar</button><?php endif; ?>
          <?php if ($id && puede('eliminar')): ?>
            <button class="btn btn-peligro" name="eliminar" value="1" formnovalidate
                    onclick="return confirm('¿Eliminar esta oportunidad? También se borran sus productos y actividades.')">Eliminar</button>
          <?php endif; ?>
        </div>
      </form>

      <?php if ($id):
          $catalogo = [];
          foreach (db()->query('SELECT id, nombre, precio FROM productos WHERE activo ORDER BY nombre') as $p) {
              $catalogo[$p['id']] = "{$p['nombre']} — " . dinero($p['precio'], 2);
          } ?>
        <section class="tarjeta">
          <div class="tarjeta-titulo"><h3>Productos</h3><?php if ($productos): ?><strong><?= dinero($op['valor'], 2) ?></strong><?php endif; ?></div>
          <?php if ($editable): ?>
            <form class="filtros" method="post" action="oportunidades.php?id=<?= $id ?>">
              <label class="campo"><span>Producto</span><select name="producto_id" required><option value="">Elige un producto</option><?= opciones($catalogo, null) ?></select></label>
              <label class="campo"><span>Cantidad</span><input type="number" name="cantidad" min="1" max="1000000" value="1" required></label>
              <label class="campo"><span>Precio unitario</span><input type="number" name="precio_unitario" min="0" step="0.01" placeholder="Precio de lista"></label>
              <label class="campo"><span>Descuento %</span><input type="number" name="descuento" min="0" max="100" step="0.01" placeholder="0"></label>
              <button class="btn btn-secundario" name="agregar_producto" value="1" title="Si el producto ya está en la lista, se reemplaza">Agregar o actualizar</button>
            </form>
          <?php endif; ?>
          <div class="tabla-wrap">
            <table>
              <thead><tr><th>Producto</th><th>SKU</th><th>Cantidad</th><th>Precio unitario</th><th>Descuento</th><th>Subtotal</th><th></th></tr></thead>
              <tbody>
                <?php foreach ($productos as $p): ?>
                  <tr><td><?= e($p['nombre']) ?></td><td><?= e($p['sku']) ?></td><td><?= (int) $p['cantidad'] ?></td>
                    <td><?= dinero($p['precio_unitario'], 2) ?></td><td><?= (float) $p['descuento'] ?>%</td><td><?= dinero($p['subtotal'], 2) ?></td>
                    <td><?php if ($editable): ?><form method="post" action="oportunidades.php?id=<?= $id ?>">
                      <button class="btn btn-secundario" name="quitar_producto" value="<?= (int) $p['producto_id'] ?>" aria-label="Quitar <?= e($p['nombre']) ?>">Quitar</button></form><?php endif; ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$productos): ?><tr><td colspan="7" class="tenue">Sin productos.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>
      <?php endif; ?>
    <?php
    layout_fin();
    exit;
}

$st = db()->prepare("SELECT o.*, em.nombre empresa, CONCAT(u.nombre, ' ', u.apellido) responsable
    FROM oportunidades o JOIN empresas em ON em.id = o.empresa_id JOIN etapas et ON et.id = o.etapa_id
    JOIN usuarios u ON u.id = o.responsable_id
    WHERE (? = 1 OR o.responsable_id = ?) AND CONCAT_WS(' ', o.nombre, em.nombre, et.nombre, u.nombre, u.apellido) LIKE ?
    ORDER BY o.cierre_estimado IS NULL, o.cierre_estimado, o.nombre");
$st->execute([(int) puede('ver_todo'), $yo, '%' . addcslashes($q, '%_\\') . '%']);
$pipeline = array_fill_keys(array_keys($etapas), []);
foreach ($st as $o) {
    $pipeline[$o['etapa_id']][] = $o;
}

layout_inicio('oportunidades');
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1">Oportunidades</h1>
          <p>Pipeline de ventas por etapa.</p>
        </div>
        <?php if ($editable): ?>
          <a class="btn btn-primario" href="oportunidades.php?nueva"><?= icono('mas', 13.3333, 13.3333) ?> Nueva oportunidad</a>
        <?php endif; ?>
      </div>
      <?php if ($ok): ?><div class="alerta" role="status"><?= $ok ?></div><?php endif; ?>

      <form class="tarjeta filtros" method="get">
        <label class="campo"><span>Buscar</span>
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Nombre, empresa, etapa o responsable"></label>
        <button class="btn btn-secundario">Buscar</button>
      </form>

      <div class="pipeline">
        <?php foreach ($pipeline as $etapa => $filas): ?>
          <section class="etapa">
            <div class="etapa-titulo"><h3><?= e($etapas[$etapa]) ?></h3>
              <small class="tenue"><?= count($filas) . ' · ' . dinero(array_sum(array_column($filas, 'valor'))) ?></small></div>
            <?php foreach ($filas as $o): ?>
              <article class="tarjeta oportunidad">
                <a href="oportunidades.php?id=<?= (int) $o['id'] ?>"><?= e($o['nombre']) ?></a>
                <span><?= e($o['empresa']) ?></span>
                <strong><?= dinero($o['valor']) ?></strong>
                <small class="tenue"><?= e($o['responsable']) ?><?= $o['cierre_estimado'] ? ' · ' . date('d/m/Y', strtotime($o['cierre_estimado'])) : '' ?></small>
                <?php if (puede_editar($o['responsable_id'])): ?>
                  <form class="campo-celda" method="post" action="oportunidades.php?<?= e(http_build_query(['id' => $o['id'], 'q' => $q])) ?>">
                    <select name="mover" aria-label="Etapa de <?= e($o['nombre']) ?>"><?= opciones($etapas, $etapa) ?></select>
                    <button class="btn btn-secundario">Mover</button>
                  </form>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
            <?php if (!$filas): ?><p class="tenue">Sin oportunidades.</p><?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>
<?php layout_fin();

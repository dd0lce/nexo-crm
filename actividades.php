<?php
require __DIR__ . '/includes/layout.php';

const TIPOS = ['llamada' => 'Llamada', 'correo' => 'Correo', 'reunion' => 'Reunión', 'tarea' => 'Tarea'];
const ESTADOS = ['pendiente' => 'Pendiente', 'completada' => 'Completada', 'cancelada' => 'Cancelada'];
const FILTROS = ['pendiente' => 'Pendientes', 'vencida' => 'Vencidas', 'completada' => 'Completadas', 'cancelada' => 'Canceladas', 'todas' => 'Todas'];
const BADGE_ESTADO = ['pendiente' => 'info', 'vencida' => 'aviso', 'completada' => 'exito', 'cancelada' => 'neutro'];
const CAMPOS = ['asunto' => ['Asunto', 150, 'text', true]];
const AVISOS = [
    'guardada'   => 'Actividad guardada.',
    'completada' => 'Actividad completada.',
    'eliminada'  => 'Actividad eliminada.',
];

$yo = (int) requiere_login()['id'];
$id = (int) ($_GET['id'] ?? 0);
$ahora = date('Y-m-d H:i:s');
$act = ['tipo' => 'llamada', 'asunto' => null, 'descripcion' => null, 'fecha_hora' => date('Y-m-d H:00:00', strtotime('+1 hour')),
    'estado' => 'pendiente', 'usuario_id' => $yo, 'contacto_id' => null, 'oportunidad_id' => null];
$ok = AVISOS[$_GET['ok'] ?? ''] ?? '';
$error = '';

$q = trim($_GET['q'] ?? '');
$tipo = isset(TIPOS[$_GET['tipo'] ?? '']) ? $_GET['tipo'] : '';
$estado = isset(FILTROS[$_GET['estado'] ?? '']) ? $_GET['estado'] : 'pendiente';

if ($id) {
    $st = db()->prepare('SELECT * FROM actividades WHERE id = ? AND (? = 1 OR usuario_id = ?)');
    $st->execute([$id, (int) puede('ver_todo'), $yo]);
    $act = $st->fetch();
    if (!$act) {
        http_response_code(404);
        exit('Actividad no encontrada. <a href="actividades.php">Volver a Actividades</a>');
    }
}

$titulo = $id ? $act['asunto'] : 'Nueva actividad';
$editable = puede_editar($act['usuario_id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['eliminar'])) {
        requiere_permiso('eliminar');
        db()->prepare('DELETE FROM actividades WHERE id = ?')->execute([$id]);
        header('Location: actividades.php?ok=eliminada');
        exit;
    }

    $editable || requiere_permiso('editar_todo');

    if ($id && isset($_POST['completar'])) {
        guardar('actividades', ['estado' => 'completada'], $id);
        header('Location: actividades.php?' . http_build_query(['ok' => 'completada', 'q' => $q, 'tipo' => $tipo, 'estado' => $estado]));
        exit;
    }
}

if ($id || isset($_GET['nueva'])) {
    $usuarios = usuarios_asignables($act['usuario_id']);
    $todo = (int) puede('ver_todo');
    $st = db()->prepare("SELECT c.id, CONCAT(c.nombre, ' ', c.apellido, IF(em.id IS NULL, '', CONCAT(' — ', em.nombre)))
        FROM contactos c LEFT JOIN empresas em ON em.id = c.empresa_id
        WHERE ? = 1 OR c.responsable_id = ? OR c.id = ? ORDER BY c.nombre, c.apellido");
    $st->execute([$todo, $yo, $act['contacto_id']]);
    $contactos = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    $st = db()->prepare("SELECT o.id, CONCAT(o.nombre, ' — ', em.nombre) FROM oportunidades o JOIN empresas em ON em.id = o.empresa_id
        WHERE ? = 1 OR o.responsable_id = ? OR o.id = ? ORDER BY o.nombre");
    $st->execute([$todo, $yo, $act['oportunidad_id']]);
    $oportunidades = $st->fetchAll(PDO::FETCH_KEY_PAIR);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        [$datos, $error] = leer_campos(CAMPOS + ['descripcion' => ['Descripción', 5000]]);
        $act = $datos + $act;
        $act['tipo'] = isset(TIPOS[$_POST['tipo'] ?? '']) ? $_POST['tipo'] : $act['tipo'];
        $act['estado'] = isset(ESTADOS[$_POST['estado'] ?? '']) ? $_POST['estado'] : $act['estado'];
        $contacto = (int) ($_POST['contacto_id'] ?? 0);
        $act['contacto_id'] = isset($contactos[$contacto]) ? $contacto : null;
        $oportunidad = (int) ($_POST['oportunidad_id'] ?? 0);
        $act['oportunidad_id'] = isset($oportunidades[$oportunidad]) ? $oportunidad : null;
        if (puede('editar_todo')) {
            $usuario = (int) ($_POST['usuario_id'] ?? 0);
            $act['usuario_id'] = isset($usuarios[$usuario]) ? $usuario : null;
        }
        $texto = $_POST['fecha_hora'] ?? '';
        $fecha = DateTime::createFromFormat('!Y-m-d\TH:i', $texto);
        $fecha = $fecha && $fecha->format('Y-m-d\TH:i') === $texto ? $fecha : null;
        $act['fecha_hora'] = $fecha?->format('Y-m-d H:i:s');

        $error = $error ?: match (true) {
            !$fecha => 'La fecha y hora no son válidas.',
            !$act['contacto_id'] && !$act['oportunidad_id'] => 'Liga la actividad a un contacto o a una oportunidad.',
            !$act['usuario_id'] => 'Elige un responsable.',
            default => '',
        };

        if (!$error) {
            unset($act['id'], $act['creado_en']);
            guardar('actividades', $act, $id);
            header('Location: actividades.php?ok=guardada');
            exit;
        }
    }

    layout_inicio('actividades');
    ?>
      <div class="encabezado">
        <div class="titulos">
          <a href="actividades.php">← Actividades</a>
          <h1 class="h1"><?= e($titulo) ?></h1>
        </div>
      </div>
      <?php if ($error): ?><div class="alerta alerta-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form class="tarjeta" method="post" action="actividades.php?<?= $id ? "id=$id" : 'nueva' ?>">
        <fieldset class="formulario"<?= $editable ? '' : ' disabled' ?>>
          <?= campos_texto(CAMPOS, $act) ?>
          <label class="campo"><span>Tipo</span>
            <select name="tipo"><?= opciones(TIPOS, $act['tipo']) ?></select></label>
          <label class="campo"><span>Fecha y hora</span>
            <input type="datetime-local" name="fecha_hora" required value="<?= $act['fecha_hora'] ? date('Y-m-d\TH:i', strtotime($act['fecha_hora'])) : '' ?>"></label>
          <label class="campo"><span>Estado</span>
            <select name="estado"><?= opciones(ESTADOS, $act['estado']) ?></select></label>
          <label class="campo"><span>Contacto</span>
            <select name="contacto_id" style="width:100%">
              <option value="">Sin contacto</option>
              <?= opciones($contactos, $act['contacto_id']) ?>
            </select></label>
          <label class="campo"><span>Oportunidad</span>
            <select name="oportunidad_id" style="width:100%">
              <option value="">Sin oportunidad</option>
              <?= opciones($oportunidades, $act['oportunidad_id']) ?>
            </select></label>
          <label class="campo"><span>Responsable</span>
            <select name="usuario_id" required<?= puede('editar_todo') ? '' : ' disabled' ?>><?= opciones($usuarios, $act['usuario_id']) ?></select></label>
          <label class="campo" style="grid-column:1/-1"><span>Descripción</span>
            <textarea name="descripcion" rows="4" maxlength="5000"><?= e($act['descripcion']) ?></textarea></label>
        </fieldset>
        <div class="formulario-botones">
          <?php if ($editable): ?><button class="btn btn-primario">Guardar</button><?php endif; ?>
          <?php if ($id && puede('eliminar')): ?>
            <button class="btn btn-peligro" name="eliminar" value="1" formnovalidate
                    onclick="return confirm('¿Eliminar esta actividad?')">Eliminar</button>
          <?php endif; ?>
        </div>
      </form>
    <?php
    layout_fin();
    exit;
}

[$condicion, $params] = match ($estado) {
    'todas'   => ['1 = 1', []],
    'vencida' => ["a.estado = 'pendiente' AND a.fecha_hora < ?", [$ahora]],
    default   => ['a.estado = ?', [$estado]],
};
$orden = in_array($estado, ['pendiente', 'vencida'], true) ? 'ASC' : 'DESC';
$st = db()->prepare("SELECT a.*, CONCAT(c.nombre, ' ', c.apellido) contacto, o.nombre oportunidad, CONCAT(u.nombre, ' ', u.apellido) responsable
    FROM actividades a JOIN usuarios u ON u.id = a.usuario_id
    LEFT JOIN contactos c ON c.id = a.contacto_id LEFT JOIN oportunidades o ON o.id = a.oportunidad_id
    WHERE (? = 1 OR a.usuario_id = ?) AND (? = '' OR a.tipo = ?) AND $condicion
      AND CONCAT_WS(' ', a.asunto, a.descripcion, c.nombre, c.apellido, o.nombre, u.nombre, u.apellido) LIKE ?
    ORDER BY a.fecha_hora $orden, a.id $orden");
$st->execute([(int) puede('ver_todo'), $yo, $tipo, $tipo, ...$params, '%' . addcslashes($q, '%_\\') . '%']);
$actividades = $st->fetchAll();

layout_inicio('actividades');
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1">Actividades</h1>
          <p>Llamadas, correos, reuniones y tareas.</p>
        </div>
        <?php if ($editable): ?>
          <a class="btn btn-primario" href="actividades.php?nueva"><?= icono('mas', 13.3333, 13.3333) ?> Nueva actividad</a>
        <?php endif; ?>
      </div>
      <?php if ($ok): ?><div class="alerta" role="status"><?= $ok ?></div><?php endif; ?>

      <form class="tarjeta filtros" method="get">
        <label class="campo"><span>Buscar</span>
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Asunto, contacto, oportunidad o responsable"></label>
        <label class="campo"><span>Tipo</span>
          <select name="tipo"><option value="">Todos</option><?= opciones(TIPOS, $tipo) ?></select></label>
        <label class="campo"><span>Estado</span>
          <select name="estado"><?= opciones(FILTROS, $estado) ?></select></label>
        <button class="btn btn-secundario">Filtrar</button>
      </form>

      <section class="tarjeta">
        <div class="tabla-wrap">
          <table>
            <thead><tr><th>Asunto</th><th>Tipo</th><th>Fecha</th><th>Contacto</th><th>Oportunidad</th><th>Responsable</th><th>Estado</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($actividades as $a):
                  $vencida = $a['estado'] === 'pendiente' && $a['fecha_hora'] < $ahora; ?>
                <tr><td><a href="actividades.php?id=<?= (int) $a['id'] ?>"><?= e($a['asunto']) ?></a></td>
                  <td><?= TIPOS[$a['tipo']] ?></td><td><?= date('d/m/Y H:i', strtotime($a['fecha_hora'])) ?></td>
                  <td><?= e($a['contacto'] ?? '—') ?></td><td><?= e($a['oportunidad'] ?? '—') ?></td><td><?= e($a['responsable']) ?></td>
                  <td><span class="badge badge-<?= BADGE_ESTADO[$vencida ? 'vencida' : $a['estado']] ?>"><?= $vencida ? 'Vencida' : ESTADOS[$a['estado']] ?></span></td>
                  <td><?php if ($a['estado'] === 'pendiente' && puede_editar($a['usuario_id'])): ?>
                    <form method="post" action="actividades.php?<?= e(http_build_query(['id' => $a['id'], 'q' => $q, 'tipo' => $tipo, 'estado' => $estado])) ?>">
                      <button class="btn btn-secundario" name="completar" value="1" aria-label="Completar <?= e($a['asunto']) ?>">Completar</button></form><?php endif; ?></td></tr>
              <?php endforeach; ?>
              <?php if (!$actividades): ?><tr><td colspan="8" class="tenue">No se encontraron actividades.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
<?php layout_fin();

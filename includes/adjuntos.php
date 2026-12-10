<?php
const AVISOS_ADJUNTO = [
    'nota'    => 'Nota agregada.',
    'archivo' => 'Archivo subido.',
    'borrado' => 'Elemento eliminado.',
];
const ERRORES_ADJUNTO = [
    'nota'    => 'La nota debe tener entre 1 y 5000 caracteres.',
    'archivo' => 'No se pudo subir el archivo. Revisa que no esté vacío ni supere el tamaño máximo.',
];

function borrar_archivo(string $ruta): void
{
    $ruta = dirname(__DIR__) . "/$ruta";
    if (is_file($ruta)) {
        unlink($ruta);
    }
}

/** $dueno: 'contacto' o 'empresa'. En empresa también se listan los adjuntos de sus contactos. */
function seccion_adjuntos(string $dueno, int $id, bool $editable): void
{
    $consulta = function (string $tabla) use ($dueno, $id): array {
        $st = db()->prepare("SELECT t.*, CONCAT(u.nombre, ' ', u.apellido) autor, CONCAT(c.nombre, ' ', c.apellido) contacto
            FROM $tabla t LEFT JOIN contactos c ON c.id = t.contacto_id JOIN usuarios u ON u.id = t.usuario_id
            WHERE t.{$dueno}_id = ? OR (c.empresa_id = ? AND (? = 1 OR c.responsable_id = ?)) ORDER BY t.creado_en DESC, t.id DESC");
        $st->execute([$id, $dueno === 'empresa' ? $id : 0, (int) puede('ver_todo'), requiere_login()['id']]);
        return $st->fetchAll();
    };
    $pie = fn(array $f): string => e(($dueno === 'empresa' && $f['contacto'] ? "{$f['contacto']} · " : '') . $f['autor'] . ' · ' . date('d/m/Y', strtotime($f['creado_en'])));
    $borrar = fn(string $tipo, array $f): string => (int) $f["{$dueno}_id"] === $id && puede('eliminar')
        ? '<form method="post" action="adjuntos.php?' . $dueno . '=' . $id . '" onsubmit="return confirm(\'¿Eliminar?\')">
            <button class="btn btn-peligro" name="eliminar_' . $tipo . '" value="' . (int) $f['id'] . '">Eliminar</button></form>'
        : '';
    $notas = $consulta('notas');
    $archivos = $consulta('archivos');
    ?>
      <section class="fila2">
        <div class="tarjeta">
          <div class="tarjeta-titulo"><h3>Notas</h3></div>
          <?php if ($editable): ?>
            <form class="filtros" method="post" action="adjuntos.php?<?= $dueno ?>=<?= $id ?>">
              <label class="campo"><span>Nueva nota</span><textarea name="nota" rows="2" maxlength="5000" required></textarea></label>
              <button class="btn btn-secundario">Agregar</button>
            </form>
          <?php endif; ?>
          <?php foreach ($notas as $f): ?>
            <div class="actividad"><div><p><?= nl2br(e($f['contenido'])) ?></p><small class="tenue"><?= $pie($f) ?></small></div><?= $borrar('nota', $f) ?></div>
          <?php endforeach; ?>
          <?php if (!$notas): ?><div class="actividad tenue">Sin notas.</div><?php endif; ?>
        </div>
        <div class="tarjeta">
          <div class="tarjeta-titulo"><h3>Archivos</h3></div>
          <?php if ($editable): ?>
            <form class="filtros" method="post" enctype="multipart/form-data" action="adjuntos.php?<?= $dueno ?>=<?= $id ?>">
              <label class="campo"><span>Subir archivo (máx. <?= ini_get('upload_max_filesize') ?>B)</span><input type="file" name="archivo" required></label>
              <button class="btn btn-secundario">Subir</button>
            </form>
          <?php endif; ?>
          <?php foreach ($archivos as $f): ?>
            <div class="actividad"><div><a href="adjuntos.php?archivo=<?= (int) $f['id'] ?>"><?= e($f['nombre']) ?></a>
              <small class="tenue"><?= number_format(ceil($f['tamano_bytes'] / 1024), 0, ',', '.') ?> KB · <?= $pie($f) ?></small></div><?= $borrar('archivo', $f) ?></div>
          <?php endforeach; ?>
          <?php if (!$archivos): ?><div class="actividad tenue">Sin archivos.</div><?php endif; ?>
        </div>
      </section>
    <?php
}

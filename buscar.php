<?php
require __DIR__ . '/includes/layout.php';

const CONSULTAS = [
    'contactos' => "SELECT t.id, CONCAT(t.nombre, ' ', t.apellido) titulo, CONCAT_WS(' · ', t.puesto, em.nombre, t.correo) detalle
        FROM contactos t LEFT JOIN empresas em ON em.id = t.empresa_id
        WHERE CONCAT_WS(' ', t.nombre, t.apellido, t.correo, t.telefono, t.puesto, em.nombre) LIKE ?",
    'empresas' => "SELECT t.id, t.nombre titulo, CONCAT_WS(' · ', t.industria, t.ciudad, t.rfc) detalle
        FROM empresas t
        WHERE CONCAT_WS(' ', t.nombre, t.rfc, t.industria, t.ciudad) LIKE ?",
    'oportunidades' => "SELECT t.id, t.nombre titulo, CONCAT_WS(' · ', em.nombre, et.nombre) detalle
        FROM oportunidades t JOIN empresas em ON em.id = t.empresa_id JOIN etapas et ON et.id = t.etapa_id
        WHERE CONCAT_WS(' ', t.nombre, em.nombre, et.nombre) LIKE ?",
];

$yo = requiere_login()['id'];
$q = trim($_GET['q'] ?? '');
$resultados = [];
foreach ($q === '' ? [] : CONSULTAS as $modulo => $sql) {
    $st = db()->prepare("$sql AND (? = 1 OR t.responsable_id = ?) ORDER BY titulo LIMIT 20");
    $st->execute(['%' . addcslashes($q, '%_\\') . '%', (int) puede('ver_todo'), $yo]);
    $resultados[$modulo] = $st->fetchAll();
}

layout_inicio('buscar');
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1">Búsqueda</h1>
          <p><?= $q === '' ? 'Escribe algo en el buscador de arriba.' : 'Resultados para “' . e($q) . '”' ?></p>
        </div>
      </div>
      <?php foreach ($resultados as $modulo => $filas): ?>
        <section class="tarjeta">
          <div class="tarjeta-titulo"><h3><?= MODULOS[$modulo][0] ?></h3>
            <?php if ($filas): ?><a href="<?= $modulo ?>.php?q=<?= urlencode($q) ?>">Ver en <?= MODULOS[$modulo][0] ?></a><?php endif; ?></div>
          <?php foreach ($filas as $f): ?>
            <div class="actividad"><div><a href="<?= $modulo ?>.php?id=<?= (int) $f['id'] ?>"><?= e($f['titulo']) ?></a><small class="tenue"><?= e($f['detalle']) ?></small></div></div>
          <?php endforeach; ?>
          <?php if (!$filas): ?><div class="actividad tenue">Sin resultados.</div><?php endif; ?>
        </section>
      <?php endforeach; ?>
<?php layout_fin();

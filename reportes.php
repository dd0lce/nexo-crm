<?php
require __DIR__ . '/includes/layout.php';
requiere_login();

function fecha_valida(mixed $f, string $porDefecto): string
{
    $d = is_string($f) ? DateTime::createFromFormat('!Y-m-d', $f) : false;
    return $d && $d->format('Y-m-d') === $f ? $f : $porDefecto;
}

function celda(mixed $v, string $tipo): string
{
    return match ($tipo) {
        'dinero' => '$' . number_format((float) $v, 0, ',', '.'),
        'pct'    => number_format((float) $v, 1, ',', '.') . '%',
        'fecha'  => date('d/m/Y', strtotime($v)),
        default  => e((string) $v),
    };
}

// Evita que Excel ejecute como fórmula un nombre que empiece con = + - @
function sin_formula(mixed $v): mixed
{
    return is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'$v" : $v;
}

$r = $_GET['reporte'] ?? '';
$desde = fecha_valida($_GET['desde'] ?? null, date('Y-m-01'));
$hasta = fecha_valida($_GET['hasta'] ?? null, date('Y-m-d'));
if ($desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
}
$rango = [$desde, date('Y-m-d', strtotime("$hasta +1 day"))];
$vendedor = "CONCAT(u.nombre, ' ', u.apellido) vendedor";

$reportes = [
    'ventas' => ['Ventas por vendedor',
        [['Vendedor', 'vendedor', 'texto'], ['Ganadas', 'ganadas', 'texto'], ['Perdidas', 'perdidas', 'texto'],
         ['Monto ganado', 'monto', 'dinero'], ['Conversión', 'conversion', 'pct']],
        "SELECT $vendedor, SUM(e.nombre = 'Ganado') ganadas, SUM(e.nombre = 'Perdido') perdidas,
            SUM(IF(e.nombre = 'Ganado', o.valor, 0)) monto, ROUND(SUM(e.nombre = 'Ganado') / COUNT(*) * 100, 1) conversion
         FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id JOIN usuarios u ON u.id = o.responsable_id
         WHERE e.nombre IN ('Ganado', 'Perdido') AND o.fecha_cierre >= ? AND o.fecha_cierre < ?
         GROUP BY u.id, u.nombre, u.apellido ORDER BY monto DESC",
        $rango],
    'oportunidades' => ['Oportunidades cerradas',
        [['Oportunidad', 'nombre', 'texto'], ['Empresa', 'empresa', 'texto'], ['Etapa', 'etapa', 'texto'],
         ['Valor', 'valor', 'dinero'], ['Responsable', 'vendedor', 'texto'], ['Fecha de cierre', 'fecha_cierre', 'fecha']],
        "SELECT o.nombre, em.nombre empresa, e.nombre etapa, o.valor, $vendedor, o.fecha_cierre
         FROM oportunidades o JOIN empresas em ON em.id = o.empresa_id
         JOIN etapas e ON e.id = o.etapa_id JOIN usuarios u ON u.id = o.responsable_id
         WHERE e.nombre IN ('Ganado', 'Perdido') AND o.fecha_cierre >= ? AND o.fecha_cierre < ?
         ORDER BY o.fecha_cierre DESC, o.id DESC",
        $rango],
    'actividades' => ['Actividades por vendedor',
        [['Vendedor', 'vendedor', 'texto'], ['Total', 'total', 'texto'], ['Completadas', 'completadas', 'texto'],
         ['Pendientes', 'pendientes', 'texto'], ['Vencidas', 'vencidas', 'texto'], ['Canceladas', 'canceladas', 'texto']],
        "SELECT $vendedor, COUNT(*) total, SUM(a.estado = 'completada') completadas,
            SUM(a.estado = 'pendiente' AND a.fecha_hora >= ?) pendientes, SUM(a.estado = 'pendiente' AND a.fecha_hora < ?) vencidas,
            SUM(a.estado = 'cancelada') canceladas
         FROM actividades a JOIN usuarios u ON u.id = a.usuario_id
         WHERE a.fecha_hora >= ? AND a.fecha_hora < ?
         GROUP BY u.id, u.nombre, u.apellido ORDER BY total DESC",
        [date('Y-m-d H:i:s'), date('Y-m-d H:i:s'), ...$rango]],
];

$reporte = is_string($r) && isset($reportes[$r]) ? $r : 'ventas';
[$titulo, $columnas, $sql, $params] = $reportes[$reporte];
$st = db()->prepare($sql);
$st->execute($params);
$filas = $st->fetchAll();

if (isset($_GET['csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"reporte-$reporte-{$desde}_$hasta.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea los acentos
    fputcsv($out, array_column($columnas, 0), escape: '');
    foreach ($filas as $f) {
        fputcsv($out, array_map(fn($c) => sin_formula($f[$c[1]]), $columnas), escape: '');
    }
    exit;
}

layout_inicio('reportes');
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1">Reportes</h1>
          <p>Indicadores y análisis comercial.</p>
        </div>
        <div class="botones">
          <a class="btn btn-secundario" href="reportes.php?<?= e(http_build_query(['reporte' => $reporte, 'desde' => $desde, 'hasta' => $hasta, 'csv' => 1])) ?>">Exportar CSV</a>
        </div>
      </div>

      <form class="tarjeta filtros" method="get">
        <label class="campo"><span>Reporte</span>
          <select name="reporte">
            <?php foreach ($reportes as $clave => [$nombre]): ?>
              <option value="<?= $clave ?>"<?= $clave === $reporte ? ' selected' : '' ?>><?= e($nombre) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="campo"><span>Desde</span><input type="date" name="desde" value="<?= $desde ?>"></label>
        <label class="campo"><span>Hasta</span><input type="date" name="hasta" value="<?= $hasta ?>"></label>
        <button class="btn btn-primario">Ver reporte</button>
      </form>

      <section class="tarjeta">
        <div class="tarjeta-titulo"><h3><?= e($titulo) ?></h3><span class="tenue"><?= date('d/m/Y', strtotime($desde)) . ' – ' . date('d/m/Y', strtotime($hasta)) ?></span></div>
        <div class="tabla-wrap">
          <table>
            <thead><tr><?php foreach ($columnas as [$nombre]): ?><th><?= e($nombre) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
              <?php foreach ($filas as $f): ?>
                <tr><?php foreach ($columnas as [, $clave, $tipo]): ?><td><?= celda($f[$clave], $tipo) ?></td><?php endforeach; ?></tr>
              <?php endforeach; ?>
              <?php if (!$filas): ?><tr><td colspan="<?= count($columnas) ?>" class="tenue">Sin datos en este rango de fechas.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
<?php layout_fin();

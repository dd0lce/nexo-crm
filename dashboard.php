<?php
require __DIR__ . '/includes/layout.php';
$u = layout_inicio('dashboard');
$h = (int) date('G');
$saludo = $h < 12 ? 'Buenos días' : ($h < 19 ? 'Buenas tardes' : 'Buenas noches');

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const TIPOS = [
    'llamada' => ['Llamada', 'telefono', 18.2406, 18.2735, 'info'],
    'correo'  => ['Correo', 'correo', 18.3335, 15, 'aviso'],
    'reunion' => ['Reunión', 'actividades-gris', 16.6667, 18.3333, 'neutro'],
    'tarea'   => ['Tarea', 'actividades-gris', 16.6667, 18.3333, 'neutro'],
];
const BADGE_ETAPA = ['Propuesta' => 'aviso', 'Negociación' => 'info', 'Ganado' => 'exito'];

function dinero(float $v): string
{
    return '$' . number_format($v, 0, ',', '.');
}

function dia_mes(int $t): string
{
    return date('j', $t) . ' ' . mb_substr(MESES[date('n', $t) - 1], 0, 3);
}

function cambio(?float $delta, string $sufijo): string
{
    if ($delta === null) {
        return '<small class="tenue">Sin datos del mes anterior</small>';
    }
    return '<small class="' . ($delta < 0 ? 'baja' : 'sube') . '">' . ($delta < 0 ? '−' : '+')
        . number_format(abs($delta), 1, ',', '.') . "$sufijo vs. mes anterior</small>";
}

$ini = date('Y-m-01');
$db = db();

$contactos = $db->prepare("SELECT SUM(estado <> 'inactivo') activos, SUM(estado <> 'inactivo' AND creado_en >= ?) nuevos FROM contactos");
$contactos->execute([$ini]);
$contactos = $contactos->fetch();

$abiertas = $db->prepare("SELECT COUNT(*) total, SUM(o.creado_en >= ?) nuevas FROM oportunidades o
    JOIN etapas e ON e.id = o.etapa_id WHERE e.nombre NOT IN ('Ganado', 'Perdido')");
$abiertas->execute([date('Y-m-d', strtotime('monday this week'))]);
$abiertas = $abiertas->fetch();

// Cerradas este mes (clave 1) y el anterior (clave 0)
$cierres = $db->prepare("SELECT o.fecha_cierre >= ? actual, SUM(e.nombre = 'Ganado') ganadas, COUNT(*) cerradas,
    SUM(IF(e.nombre = 'Ganado', o.valor, 0)) ingresos
    FROM oportunidades o JOIN etapas e ON e.id = o.etapa_id
    WHERE e.nombre IN ('Ganado', 'Perdido') AND o.fecha_cierre >= ? AND o.fecha_cierre < ?
    GROUP BY actual");
$cierres->execute([$ini, date('Y-m-01', strtotime('first day of last month')), date('Y-m-01', strtotime('first day of next month'))]);
$cierres = $cierres->fetchAll(PDO::FETCH_UNIQUE);
$vacio = ['ganadas' => 0, 'cerradas' => 0, 'ingresos' => 0];
[$mes, $prev] = [$cierres[1] ?? $vacio, $cierres[0] ?? $vacio];
$tasa = fn(array $c): ?float => $c['cerradas'] ? $c['ganadas'] / $c['cerradas'] * 100 : null;

$embudo = $db->query("SELECT e.nombre, COUNT(o.id) n, COALESCE(SUM(o.valor), 0) total
    FROM etapas e LEFT JOIN oportunidades o ON o.etapa_id = e.id
    WHERE e.nombre <> 'Perdido' GROUP BY e.id, e.nombre, e.orden ORDER BY e.orden")->fetchAll();
$maxEmbudo = max(array_column($embudo, 'n') ?: [0]) ?: 1;

$proximas = $db->prepare("SELECT a.tipo, a.asunto, a.fecha_hora, COALESCE(eo.nombre, ec.nombre) empresa
    FROM actividades a
    LEFT JOIN oportunidades o ON o.id = a.oportunidad_id LEFT JOIN empresas eo ON eo.id = o.empresa_id
    LEFT JOIN contactos c ON c.id = a.contacto_id LEFT JOIN empresas ec ON ec.id = c.empresa_id
    WHERE a.estado = 'pendiente' AND a.fecha_hora >= ? ORDER BY a.fecha_hora LIMIT 3");
$proximas->execute([date('Y-m-d H:i:s')]);
$proximas = $proximas->fetchAll();

$recientes = $db->query("SELECT o.nombre, em.nombre empresa, e.nombre etapa, o.valor,
    CONCAT(u.nombre, ' ', u.apellido) responsable, o.cierre_estimado
    FROM oportunidades o JOIN empresas em ON em.id = o.empresa_id
    JOIN etapas e ON e.id = o.etapa_id JOIN usuarios u ON u.id = o.responsable_id
    ORDER BY o.creado_en DESC, o.id DESC LIMIT 5")->fetchAll();
?>
      <div class="encabezado">
        <div class="titulos">
          <h1 class="h1"><?= e("$saludo, {$u['nombre']}") ?></h1>
          <p>Resumen comercial · <?= ucfirst(MESES[date('n') - 1]) . ' ' . date('Y') ?></p>
        </div>
        <div class="botones">
          <button class="btn btn-secundario" type="button">Exportar</button>
          <a class="btn btn-primario" href="oportunidades.php"><?= icono('mas', 13.3333, 13.3333) ?> Nueva oportunidad</a>
        </div>
      </div>

      <section class="kpis">
        <div class="tarjeta kpi"><span>Contactos activos</span><strong><?= number_format((int) $contactos['activos'], 0, ',', '.') ?></strong>
          <small class="sube">+<?= (int) $contactos['nuevos'] ?> este mes</small></div>
        <div class="tarjeta kpi"><span>Oportunidades abiertas</span><strong><?= (int) $abiertas['total'] ?></strong>
          <small class="sube">+<?= (int) $abiertas['nuevas'] ?> esta semana</small></div>
        <div class="tarjeta kpi"><span>Ingresos del mes</span><strong><?= dinero($mes['ingresos']) ?></strong>
          <?= cambio($prev['ingresos'] > 0 ? ($mes['ingresos'] - $prev['ingresos']) / $prev['ingresos'] * 100 : null, '%') ?></div>
        <div class="tarjeta kpi"><span>Tasa de conversión</span>
          <strong><?= $tasa($mes) === null ? '—' : number_format($tasa($mes), 1, ',', '.') . '%' ?></strong>
          <?= cambio($tasa($mes) !== null && $tasa($prev) !== null ? $tasa($mes) - $tasa($prev) : null, ' pts') ?></div>
      </section>

      <section class="fila2">
        <div class="tarjeta">
          <div class="tarjeta-titulo"><h3>Embudo de ventas</h3><a href="oportunidades.php">Ver pipeline</a></div>
          <div class="barras">
            <?php foreach ($embudo as $etapa): ?>
              <div class="barra"><span><?= e($etapa['nombre']) ?></span>
                <div class="pista"><i class="<?= $etapa['nombre'] === 'Ganado' ? 'verde' : '' ?>" style="width:<?= round($etapa['n'] / $maxEmbudo * 100, 1) ?>%"></i></div>
                <b><?= $etapa['n'] . ' · ' . dinero($etapa['total']) ?></b></div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="tarjeta">
          <div class="tarjeta-titulo"><h3>Próximas actividades</h3><a href="actividades.php">Ver todas</a></div>
          <?php foreach ($proximas as $a):
              [$tipo, $ic, $w, $alto, $badge] = TIPOS[$a['tipo']];
              $t = strtotime($a['fecha_hora']);
              $dia = date('Y-m-d', $t);
              $dia = $dia === date('Y-m-d') ? 'Hoy' : ($dia === date('Y-m-d', strtotime('tomorrow')) ? 'Mañana' : dia_mes($t)); ?>
            <div class="actividad"><span class="actividad-ic"><?= icono($ic, $w, $alto) ?></span>
              <div><strong><?= e($a['asunto'] . ($a['empresa'] ? " — {$a['empresa']}" : '')) ?></strong><small class="tenue"><?= $dia . ' · ' . date('H:i', $t) ?></small></div>
              <span class="badge badge-<?= $badge ?>"><?= $tipo ?></span></div>
          <?php endforeach; ?>
          <?php if (!$proximas): ?><p class="tenue">No hay actividades pendientes.</p><?php endif; ?>
        </div>
      </section>

      <section class="tarjeta">
        <div class="tarjeta-titulo"><h3>Oportunidades recientes</h3><a href="oportunidades.php">Ver todas</a></div>
        <div class="tabla-wrap">
          <table>
            <thead><tr><th>Oportunidad</th><th>Empresa</th><th>Etapa</th><th>Valor</th><th>Responsable</th><th>Cierre estimado</th></tr></thead>
            <tbody>
              <?php foreach ($recientes as $o): ?>
                <tr><td><?= e($o['nombre']) ?></td><td><?= e($o['empresa']) ?></td>
                  <td><span class="badge badge-<?= BADGE_ETAPA[$o['etapa']] ?? 'neutro' ?>"><?= e($o['etapa']) ?></span></td>
                  <td><?= dinero($o['valor']) ?></td><td><?= e($o['responsable']) ?></td>
                  <td><?= $o['cierre_estimado'] ? dia_mes(strtotime($o['cierre_estimado'])) . ' ' . substr($o['cierre_estimado'], 0, 4) : '—' ?></td></tr>
              <?php endforeach; ?>
              <?php if (!$recientes): ?><tr><td colspan="6" class="tenue">Aún no hay oportunidades.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
<?php layout_fin();

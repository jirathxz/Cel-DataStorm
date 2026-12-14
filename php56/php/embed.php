<?php
/**
 * DATASTORM · Public Embeddable Statistics View (iframe)
 *
 * Query params:
 *   ws         workspace id
 *   year       Buddhist year (พ.ศ.)
 *   theme      light | dark
 *   chart_type bar | line | area | hbar | donut (overrides workspace default)
 *   header     1 | 0 (show header & year picker)
 *   chart      1 | 0 (show 12-month chart)
 *   top        1 | 0 (show top 5 services)
 *   values     1 | 0 (show data labels on chart)
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/StatsService.php';
require __DIR__ . '/WorkspaceStore.php';

DataStorm::$base = '../';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$wsStore = new WorkspaceStore();
$wsId    = (string) ((isset($_GET['ws']) ? $_GET['ws'] : WorkspaceStore::DEFAULT_ID));
$ws      = (($__c = $wsStore->get($wsId)) !== null ? $__c : $wsStore->all()[0]);

$stats = new StatsService(null, ['workspace' => $ws['id']]);
$stats->seedDefaultsIfEmpty();

$defaultYear = StatsService::currentYearBE();
$yearBe      = isset($_GET['year']) ? max(2560, min(2600, (int) $_GET['year'])) : $defaultYear;
$yearOptions = [$defaultYear + 1, $defaultYear, $defaultYear - 1, $defaultYear - 2];

$theme = (string) ((isset($_GET['theme']) ? $_GET['theme'] : 'light'));
if (!in_array($theme, ['light', 'dark'], true)) {
    $theme = 'light';
}

$showHeader = ((isset($_GET['header']) ? $_GET['header'] : '1')) !== '0';
$showChart  = ((isset($_GET['chart']) ? $_GET['chart'] : '1')) !== '0';
$showTop    = ((isset($_GET['top']) ? $_GET['top'] : '1')) !== '0';

$wsRender = $ws;
if (!empty($_GET['chart_type']) && array_key_exists((string) $_GET['chart_type'], WorkspaceStore::CHART_TYPES)) {
    $wsRender['chart_type'] = (string) $_GET['chart_type'];
}
if (isset($_GET['values'])) {
    $wsRender['show_values'] = $_GET['values'] !== '0';
}

$prevRows = $stats->getYearMatrix($yearBe - 1)['rows'];
$summary = WorkspaceStore::applyDashboardFormulas($ws, $stats->getDashboardSummary($yearBe), null, $prevRows);
$baseRows = array_values(array_filter($summary['rows'], static function (array $r) { return empty($r['is_formula']); }));
$sortedRows = !empty($baseRows) ? $baseRows : $summary['rows'];
usort($sortedRows, static function ($a, $b) { return (($b['total'] == $a['total']) ? 0 : (($b['total'] < $a['total']) ? -1 : 1)); });
$topServices = array_slice($sortedRows, 0, 5);
$topMax = !empty($topServices) ? max(1.0, (float) $topServices[0]['total']) : 1.0;

function fmtEmbed($n) {
    if ($n === null) {
        return '—';
    }
    return fmod((float) $n, 1.0) === 0.0
        ? number_format((float) $n, 0)
        : number_format((float) $n, 2);
}
?>
<!doctype html>
<html lang="th" data-theme="<?= DataStorm::esc($theme) ?>" data-theme-lock="1">
<head>
  <?= DataStorm::head(DataStorm::esc((string) $ws['name']) . ' · พ.ศ. ' . $yearBe, ['css' => 'dist/datastorm.css']) ?>
  <style>
    body { padding: 1rem; }
  </style>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <main class="ds-stack" style="max-width:1080px;margin-inline:auto;gap:1rem">
    <?php if ($showHeader): ?>
      <div class="ds-flex ds-items-center ds-justify-between ds-gap-3" style="flex-wrap:wrap">
        <div>
          <strong class="ds-text-base"><?= DataStorm::esc((string) $ws['name']) ?> · พ.ศ. <?= $yearBe ?></strong>
          <div class="ds-text-xs ds-text-muted">รวมทั้งปี <?= fmtEmbed($summary['grand_total']) ?> · <?= $summary['service_count'] ?> รายการบริการ</div>
        </div>
        <form method="get" class="ds-row ds-gap-2">
          <input type="hidden" name="ws" value="<?= DataStorm::esc((string) $ws['id']) ?>">
          <input type="hidden" name="theme" value="<?= DataStorm::esc($theme) ?>">
          <input type="hidden" name="chart_type" value="<?= DataStorm::esc((string) ((isset($wsRender['chart_type']) ? $wsRender['chart_type'] : 'bar'))) ?>">
          <input type="hidden" name="header" value="<?= $showHeader ? '1' : '0' ?>">
          <input type="hidden" name="chart" value="<?= $showChart ? '1' : '0' ?>">
          <input type="hidden" name="top" value="<?= $showTop ? '1' : '0' ?>">
          <input type="hidden" name="values" value="<?= (!array_key_exists('show_values', $wsRender) || $wsRender['show_values']) ? '1' : '0' ?>">
          <select class="ds-select ds-select--pill" name="year" aria-label="เลือกปี พ.ศ." onchange="this.form.submit()">
            <?php foreach ($yearOptions as $y): ?>
              <option value="<?= $y ?>" <?= $y === $yearBe ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>
    <?php endif; ?>

    <div class="ds-bento">
      <?php if ($showChart): ?>
        <section class="ds-bento-card <?= $showTop ? 'ds-bento-8' : 'ds-bento-12' ?>">
          <div class="ds-bento-card__head">
            <h2 class="ds-bento-card__title">แนวโน้มรายเดือน (ม.ค. – ธ.ค.)</h2>
            <span class="ds-bento-card__sub">พ.ศ. <?= $yearBe ?></span>
          </div>
          <?= WorkspaceStore::renderChart($wsRender, $summary['chart'], (string) $ws['name']) ?>
        </section>
      <?php endif; ?>

      <?php if ($showTop): ?>
        <section class="ds-bento-card <?= $showChart ? 'ds-bento-4' : 'ds-bento-12' ?>">
          <div class="ds-bento-card__head">
            <h2 class="ds-bento-card__title">5 อันดับสูงสุด</h2>
          </div>
          <div class="ds-stack" style="gap:0.65rem">
            <?php foreach ($topServices as $idx => $r): ?>
              <?php
                $s = $r['service'];
                $barPct = max(2, (int) round(((float) $r['total'] / $topMax) * 100));
              ?>
              <div class="ds-rank-item">
                <div class="ds-metric-row">
                  <span class="ds-metric-row__label"><?= ($idx + 1) . '. ' . DataStorm::esc((string) $s['name']) ?></span>
                  <span class="ds-metric-row__val"><?= fmtEmbed($r['total']) ?></span>
                </div>
                <div class="ds-rank-bar"><div class="ds-rank-bar__fill" style="width:<?= $barPct ?>%"></div></div>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>
    </div>
  </main>
</body>
</html>

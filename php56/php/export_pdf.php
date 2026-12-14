<?php
/**
 * DATASTORM · Accurate ITA E-Service PDF Report Generator
 *
 * Matches the official ARIT NPRU A4-Landscape monthly report layout:
 * - Pink month banner (#e6b8b7) + Lavender column headers (#c9a9d4)
 * - 1. ขอรับบริการ ณ จุด ให้บริการ (Walk-in)
 * - 2. ขอรับบริการผ่านช่องทาง E-Service
 * - Supports full fiscal year (12 pages: Oct prev year -> Sep current year)
 *   or single month (?scope=month&month=9).
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/StatsService.php';
require __DIR__ . '/WorkspaceStore.php';

Auth::sendSecurityHeaders();
Auth::start();
$auth = new Auth();
$auth->requireLogin('../index.php?auth=login');

$wsStore = new WorkspaceStore();
$ws      = $wsStore->current();
if ($ws === null) {
    header('HTTP/1.1 404 Not Found');
    exit('ยังไม่มีพื้นที่ทำงานในระบบ');
}

$stats = new StatsService(null, ['workspace' => $ws['id']]);
$stats->seedDefaultsIfEmpty();

$defaultYear = StatsService::currentYearBE();
$yearBe      = isset($_GET['year']) ? max(2560, min(2600, (int) $_GET['year'])) : $defaultYear;
$scope       = (string) ((isset($_GET['scope']) ? $_GET['scope'] : 'fiscal')); // fiscal (12 pages) | month (1 page)
$singleMonth = isset($_GET['month']) ? max(1, min(12, (int) $_GET['month'])) : (int) date('n');
$yearOptions = [$defaultYear + 1, $defaultYear, $defaultYear - 1, $defaultYear - 2];

// Load both current year and previous year matrices (for Oct–Dec of fiscal year).
$matCur  = $stats->getYearMatrix($yearBe);
$matPrev = $stats->getYearMatrix($yearBe - 1);
$matPrev['rows'] = WorkspaceStore::applyTableFormulas($ws, $matPrev['rows']);
$matCur['rows']  = WorkspaceStore::applyTableFormulas($ws, $matCur['rows'], $matPrev['rows']);

$isAritTemplate = (((isset($ws['id']) ? $ws['id'] : '')) === WorkspaceStore::DEFAULT_ID);

/** Helper to look up a service value by keyword match in a year matrix. */
$findVal = static function (array $matrix, $month, array $keywords) {
    foreach ($matrix['rows'] as $row) {
        $name = (string) ((isset($row['service']['name']) ? $row['service']['name'] : ''));
        foreach ($keywords as $kw) {
            if (mb_stripos($name, $kw) !== false) {
                $v = (isset($row['months'][$month]) ? $row['months'][$month] : null);
                if ($v !== null) {
                    return (float) $v;
                }
            }
        }
    }
    return null;
};

/** Build monthly page groups: exact ARIT NPRU ITA layout for default workspace, dynamic workspace groups for custom workspaces. */
$buildPage = static function ($y, $m, array $mat) use ($findVal, $isAritTemplate) {
    if ($isAritTemplate) {
        $walkIn = [
            ['label' => 'การใช้บริการสำนักวิทยบริการฯ', 'unit' => 'คน', 'val' => $findVal($mat, $m, ['ผู้เข้าใช้บริการสำนักวิทยบริการ', 'ผู้เข้้าใช้บริการสำนักวิทยบริการ'])],
            ['label' => 'การยืมหนังสือเพื่อการศึกษาค้นคว้า', 'unit' => 'เล่ม', 'val' => $findVal($mat, $m, ['การยืมหนังสือเพื่อการศึกษาค้นคว้า'])],
        ];

        $eService = [
            ['label' => 'บริการตอบคำถามออนไลน์', 'unit' => 'ครั้ง', 'val' => $findVal($mat, $m, ['ตอบคำถามออนไลน์ LINE', 'ตอบคำถามออนไลน์'])],
            ['label' => 'การเข้าใช้ฐานข้อมูลกฤตภาคออนไลน์', 'unit' => 'ครั้ง', 'val' => $findVal($mat, $m, ['กฤตภาคออนไลน์'])],
            ['label' => 'การเข้าใช้บริการฐานข้อมูลออนไลน์', 'unit' => 'ครั้ง', 'val' => $findVal($mat, $m, ['เข้าใช้ฐานข้อมูลออนไลน์'])],
            ['label' => 'การเข้าใช้บริการ e-Books SE-ED', 'unit' => 'เล่ม', 'val' => $findVal($mat, $m, ['การยืม e-Books SE-ED', 'e-Books SE-ED'])],
            ['label' => 'การเข้าใช้บริการ CU e-Books', 'unit' => 'เล่ม', 'val' => $findVal($mat, $m, ['การยืม e-Books CU', 'e-Books CU'])],
            ['label' => 'การเข้าใช้บริการ MyLOFT', 'unit' => 'คน', 'val' => $findVal($mat, $m, ['MyLOFT (Overview', 'ผู้เข้าใช้บริการ MyLOFT'])],
            ['label' => 'การค้นสืบผ่าน WEB OPAC', 'unit' => 'ครั้ง', 'val' => $findVal($mat, $m, ['WEB OPAC'])],
        ];

        $walkInFiltered   = array_values(array_filter($walkIn, static function ($i) { return $i['val'] !== null; }));
        $eServiceFiltered = array_values(array_filter($eService, static function ($i) { return $i['val'] !== null; }));

        return [
            'year'   => $y,
            'month'  => $m,
            'title'  => 'ประจำเดือน' . StatsService::MONTHS[$m] . ' ' . $y,
            'groups' => [
                ['heading' => '1. ขอรับบริการ ณ จุด ให้บริการ (Walk-in)', 'items' => $walkInFiltered ?: $walkIn],
                ['heading' => '2. ขอรับบริการผ่านช่องทาง E-Service', 'items' => $eServiceFiltered ?: $eService],
            ],
        ];
    }

    // Dynamic grouping for custom workspaces (base input items vs formula summary items)
    $baseItems = [];
    $formulaItems = [];
    foreach ($mat['rows'] as $row) {
        $s = $row['service'];
        $entry = [
            'label' => (string) ((isset($s['name']) ? $s['name'] : '')),
            'unit'  => (string) ((isset($s['unit']) ? $s['unit'] : '')),
            'val'   => isset($row['months'][$m]) && $row['months'][$m] !== null ? (float) $row['months'][$m] : null,
        ];
        if (!empty($row['is_formula'])) {
            $formulaItems[] = $entry;
        } else {
            $baseItems[] = $entry;
        }
    }
    $groups = [];
    if (!empty($baseItems)) {
        $groups[] = ['heading' => '1. รายการสถิติหลัก', 'items' => $baseItems];
    }
    if (!empty($formulaItems)) {
        $num = count($groups) + 1;
        $groups[] = ['heading' => $num . '. สรุปผลคำนวณอัตโนมัติ (สูตร)', 'items' => $formulaItems];
    }
    if (empty($groups)) {
        $groups[] = ['heading' => '1. รายการสถิติ', 'items' => [['label' => 'ยังไม่มีรายการในพื้นที่ทำงานนี้', 'unit' => '', 'val' => null]]];
    }

    return [
        'year'   => $y,
        'month'  => $m,
        'title'  => 'ประจำเดือน' . StatsService::MONTHS[$m] . ' ' . $y,
        'groups' => $groups,
    ];
};

$pages = [];
if ($scope === 'month') {
    $pages[] = $buildPage($yearBe, $singleMonth, $matCur);
} else {
    // Thai Fiscal Year order: Oct, Nov, Dec (year - 1) -> Jan..Sep (year)
    foreach ([10, 11, 12] as $m) {
        $pages[] = $buildPage($yearBe - 1, $m, $matPrev);
    }
    for ($m = 1; $m <= 9; $m++) {
        $pages[] = $buildPage($yearBe, $m, $matCur);
    }
}

function fmtPdfNum($v) {
    if ($v === null) {
        return '-';
    }
    return fmod($v, 1.0) === 0.0 ? number_format($v, 0) : number_format($v, 2);
}
?>
<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>รายงานสถิติการให้บริการ · ปีงบประมาณ <?= $yearBe ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
  <style>
    @page {
      size: 297mm 210mm;
      margin: 0;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: "TH Sarabun New", "TH SarabunPSK", "Sarabun", sans-serif;
      color: #000000;
      background: #e9eaee;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    /* Screen-only control bar */
    .pdf-toolbar {
      position: sticky;
      top: 0;
      z-index: 20;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      flex-wrap: wrap;
      padding: 0.75rem 1.25rem;
      background: #141414;
      color: #f2f2f2;
      font-family: system-ui, -apple-system, sans-serif;
      font-size: 13px;
    }
    .pdf-toolbar__group {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
    .pdf-toolbar select,
    .pdf-toolbar button,
    .pdf-toolbar a {
      height: 32px;
      padding: 0 14px;
      border-radius: 9999px;
      border: 0;
      font-size: 13px;
      font-family: inherit;
      cursor: pointer;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .pdf-toolbar select { background: #262626; color: #f2f2f2; }
    .pdf-toolbar .btn-ghost { background: #262626; color: #f2f2f2; }
    .pdf-toolbar .btn-primary { background: #f2f2f2; color: #111111; font-weight: 600; }

    /* Exact A4 Landscape (297mm x 210mm) with exact 25mm side / 24mm top margins */
    .pdf-sheets {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 20px;
      padding: 24px 16px 48px;
    }
    .pdf-page {
      width: 297mm;
      height: 210mm;
      padding: 24mm 25mm 20mm;
      background: #ffffff;
      display: flex;
      flex-direction: column;
      justify-content: flex-start;
      overflow: hidden;
    }
    .pdf-head {
      text-align: center;
      margin-bottom: 11mm;
    }
    .pdf-head h1 {
      margin: 0;
      font-size: 16pt;
      font-weight: 700;
      line-height: 1.45;
      letter-spacing: 0;
    }
    .pdf-head p {
      margin: 2pt 0 0;
      font-size: 14pt;
      font-weight: 700;
      line-height: 1.45;
    }

    /* Official ARIT NPRU ITA Table — exact column widths & row proportions */
    .ita-tbl {
      width: 100%;
      border-collapse: collapse;
      table-layout: fixed;
      font-size: 12pt;
      font-weight: 400;
      line-height: 1.65;
    }
    .ita-tbl th,
    .ita-tbl td {
      border: 0.75pt solid #000000;
      padding: 5pt 8pt;
      vertical-align: top;
    }
    .ita-tbl__month th {
      background: #e6b8b7;
      text-align: center;
      font-size: 13pt;
      font-weight: 700;
      padding: 5pt 8pt;
    }
    .ita-tbl__cols th {
      background: #c9a9d4;
      text-align: center;
      font-size: 13pt;
      font-weight: 700;
      padding: 5pt 8pt;
    }
    .ita-col-type { width: 34.5%; text-align: left; white-space: nowrap; }
    .ita-col-qty  { width: 33%; text-align: center; }
    .ita-col-item { width: 32.5%; text-align: left; }
    .ita-lines {
      display: flex;
      flex-direction: column;
      gap: 3pt;
      padding-top: 18pt;
      padding-bottom: 4pt;
    }
    .ita-line {
      min-height: 1.55em;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    @media print {
      body { background: #ffffff; }
      .pdf-toolbar { display: none !important; }
      .pdf-sheets { padding: 0; gap: 0; display: block; }
      .pdf-page {
        width: 297mm;
        height: 210mm;
        padding: 24mm 25mm 20mm;
        page-break-after: always;
        break-after: page;
      }
      .pdf-page:last-child {
        page-break-after: auto;
        break-after: auto;
      }
    }
  </style>
</head>
<body>
  <div class="pdf-toolbar">
    <div class="pdf-toolbar__group">
      <a class="btn-ghost" href="../index.php?year=<?= $yearBe ?>">← กลับหน้าหลัก</a>
      <strong>ตัวอย่างเอกสาร PDF (A4 แนวนอน · <?= count($pages) ?> หน้า)</strong>
    </div>
    <form method="get" class="pdf-toolbar__group">
      <input type="hidden" name="ws" value="<?= DataStorm::esc((string) $ws['id']) ?>">
      <select name="year" onchange="this.form.submit()" aria-label="เลือกปีงบประมาณ">
        <?php foreach ($yearOptions as $y): ?>
          <option value="<?= $y ?>" <?= $y === $yearBe ? 'selected' : '' ?>>ปีงบประมาณ <?= $y ?></option>
        <?php endforeach; ?>
      </select>
      <select name="scope" onchange="this.form.submit()" aria-label="ขอบเขตหน้า">
        <option value="fiscal" <?= $scope === 'fiscal' ? 'selected' : '' ?>>ครบปีงบฯ (12 หน้า · ต.ค.–ก.ย.)</option>
        <option value="month" <?= $scope === 'month' ? 'selected' : '' ?>>เฉพาะเดือนเดียว (1 หน้า)</option>
      </select>
      <?php if ($scope === 'month'): ?>
        <select name="month" onchange="this.form.submit()" aria-label="เลือกเดือน">
          <?php foreach (StatsService::MONTHS as $mNum => $mName): ?>
            <option value="<?= $mNum ?>" <?= $mNum === $singleMonth ? 'selected' : '' ?>><?= $mName ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <button type="button" class="btn-primary" onclick="window.print()">พิมพ์ / บันทึกเป็น PDF</button>
    </form>
  </div>

  <div class="pdf-sheets">
    <?php foreach ($pages as $pg): ?>
      <section class="pdf-page">
        <header class="pdf-head">
          <h1><?= $isAritTemplate ? 'ข้อมูลสถิติการให้บริการ' : DataStorm::esc((string) $ws['name']) ?></h1>
          <p><?= $isAritTemplate ? 'ของสำนักวิทยบริการและเทคโนโลยีสารสนเทศ มหาวิทยาลัยราชภัฏนครปฐม' : DataStorm::esc((string) ($ws['desc'] ?: 'รายงานสรุปสถิติประจำเดือน · DATASTORM')) ?></p>
        </header>

        <table class="ita-tbl">
          <thead>
            <tr class="ita-tbl__month">
              <th colspan="3"><?= DataStorm::esc($pg['title']) ?></th>
            </tr>
            <tr class="ita-tbl__cols">
              <th class="ita-col-type">ประเภท</th>
              <th class="ita-col-qty"><?= $isAritTemplate ? 'จำนวนผู้มาติดต่อขอรับบริการ' : 'จำนวน / ค่าสถิติ' ?></th>
              <th class="ita-col-item"><?= $isAritTemplate ? 'เรื่องที่ติดต่อขอรับบริการ' : 'รายการสถิติ' ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pg['groups'] as $grp): ?>
              <tr>
                <td class="ita-col-type"><?= DataStorm::esc((string) $grp['heading']) ?></td>
                <td class="ita-col-qty">
                  <div class="ita-lines">
                    <?php foreach ($grp['items'] as $item): ?>
                      <div class="ita-line"><?= fmtPdfNum($item['val']) ?><?= $item['unit'] !== '' ? (' ' . DataStorm::esc((string) $item['unit'])) : '' ?></div>
                    <?php endforeach; ?>
                  </div>
                </td>
                <td class="ita-col-item">
                  <div class="ita-lines">
                    <?php foreach ($grp['items'] as $item): ?>
                      <div class="ita-line"><?= DataStorm::esc((string) $item['label']) ?></div>
                    <?php endforeach; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </section>
    <?php endforeach; ?>
  </div>
</body>
</html>

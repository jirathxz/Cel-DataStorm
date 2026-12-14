<?php
/**
 * LIB-DataStorm · Import workspace
 *
 * Convert CSV / TSV / XLSX / ODS / JSON → MySQL, then save each conversion to a
 * list. The list is shown as a selectable table; selecting an entry opens a
 * viewer (live rows from MySQL when configured, otherwise the stored preview).
 *
 * DB via env: DB_HOST DB_PORT DB_USER DB_PASS DB_NAME
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/CsvToMysql.php';
require __DIR__ . '/ImportStore.php';
require __DIR__ . '/StatsService.php';

DataStorm::$base = '../';
$defaultImportYear = StatsService::currentYearBE();
$importYear = isset($_REQUEST['year']) ? max(2560, min(2600, (int) $_REQUEST['year'])) : $defaultImportYear;
$importYearOptions = [$defaultImportYear + 1, $defaultImportYear, $defaultImportYear - 1, $defaultImportYear - 2, $defaultImportYear - 3];

$DB = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') ?: '',
    'name' => getenv('DB_NAME') ?: '',
];
$dbConfigured = $DB['name'] !== '';
$PMA_URL = rtrim(getenv('PMA_URL') ?: 'http://127.0.0.1:9091', '/');
$store = new ImportStore(__DIR__ . '/storage/imports.json');

function pdo() {
    global $DB;
    if ($DB['name'] === '') {
        return null;
    }
    $dsn = "mysql:host={$DB['host']};port={$DB['port']};dbname={$DB['name']};charset=utf8mb4";
    return new PDO($dsn, $DB['user'], $DB['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/** safe identifier check for table names */
function validIdent($s) {
    return (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $s);
}

$error = null;
$flash = isset($_GET['flash']) ? (string) $_GET['flash'] : null;

/* --------------------------------------------------------------- actions */
if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET')) === 'POST') {
    $action = (string) ((isset($_POST['action']) ? $_POST['action'] : 'import'));

    if ($action === 'delete') {
        $store->delete((string) ((isset($_POST['id']) ? $_POST['id'] : '')));
        header('Location: imports.php');
        exit;
    }

    $table = trim((string) ((isset($_POST['table']) ? $_POST['table'] : '')));
    $mode = (string) ((isset($_POST['mode']) ? $_POST['mode'] : 'create'));
    $delimiter = (string) ((isset($_POST['delimiter']) ? $_POST['delimiter'] : 'auto'));
    $pk = (string) ((isset($_POST['pk']) ? $_POST['pk'] : 'id'));
    // Worksheet choice for workbooks: '' = first sheet, '__all__' = every
    // sheet into its own table, anything else = sheet name or 1-based number.
    $sheetChoice = trim((string) ((isset($_POST['sheet']) ? $_POST['sheet'] : '')));
    $sheet = call_user_func(function ($__mv) use ($sheetChoice) {
            switch ($__mv) {
                case '':
                    return null;
                case '__all__':
                    return 'all';
                default: return $sheetChoice;
            }
            return null;
        }, $sheetChoice);
    $dryRun = !empty($_POST['dry_run']);
    $useExample = !empty($_POST['use_example']);
    $hasUpload = isset($_FILES['csv']) && ((isset($_FILES['csv']['error']) ? $_FILES['csv']['error'] : UPLOAD_ERR_NO_FILE)) === UPLOAD_ERR_OK;

    $path = null;
    $format = 'auto';
    if ($useExample) {
        $path = __DIR__ . '/../examples/people.csv';
        $format = 'csv';
    } elseif ($hasUpload) {
        $path = (string) $_FILES['csv']['tmp_name'];
        $ext = strtolower(pathinfo((string) ((isset($_FILES['csv']['name']) ? $_FILES['csv']['name'] : '')), PATHINFO_EXTENSION));
        $format = call_user_func(function ($__mv) {
            switch ($__mv) {
                case 'xlsx':
                    return 'xlsx';
                case 'ods':
                    return 'ods';
                case 'json':
                    return 'json';
                case 'tsv':
                    return 'tsv';
                default: return 'csv';
            }
            return null;
        }, $ext);
    }

    if (!validIdent($table)) {
        $error = 'ชื่อตารางไม่ถูกต้อง (ใช้ได้เฉพาะตัวอักษรภาษาอังกฤษ ตัวเลข และขีดล่าง _)';
    } elseif ($path === null) {
        $error = 'กรุณาอัปโหลดไฟล์หรือเลือกใช้ไฟล์ตัวอย่าง';
    } else {
        if (!$dbConfigured) {
            $dryRun = true;
        }
        try {
            $pdo = $dryRun ? null : pdo();
            $importer = new CsvToMysql($pdo, [
                'table'         => $table,
                'ifExists'      => call_user_func(function ($__mv) {
            switch ($__mv) {
                case 'drop':
                    return 'drop';
                case 'truncate':
                    return 'truncate';
                case 'append':
                    return 'append';
                default: return 'fail';
            }
            return null;
        }, $mode),
                'format'        => $format,
                'delimiter'     => $delimiter,
                'primaryKey'    => $pk === 'none' ? null : $pk,
                'sheet'         => $sheet,
                'addTimestamps' => !empty($_POST['timestamps']),
                'dryRun'        => $dryRun,
            ]);
            $res = $importer->import($path);

            $save = static function (array $r) use ($store, $format) {
                // Keep the formula layer only for the rows the viewer can show
                // (live view = 50, saved preview = 10), so imports.json stays small.
                $formulas = array_filter(
                    (isset($r['formulas']) ? $r['formulas'] : []),
                    static function ($row) { return (int) $row < 50; },
                    ARRAY_FILTER_USE_KEY
                );
                return $store->add([
                    'table'         => $r['table'],
                    'format'        => (isset($r['format']) ? $r['format'] : $format),
                    'sheet'         => (isset($r['sheet']) ? $r['sheet'] : null),
                    'rows'          => $r['rowsRead'],
                    'inserted'      => $r['rowsInserted'],
                    'status'        => $r['dryRun'] ? 'dry-run' : 'imported',
                    'db'            => !$r['dryRun'],
                    'columns'       => $r['columns'],
                    'ddl'           => $r['ddl'],
                    'sample'        => $r['sample'],
                    'formulas'      => $formulas,
                    'formula_stats' => (isset($r['formulaStats']) ? $r['formulaStats'] : null),
                    // Enough to translate a formula's references onto the grid.
                    'formula_row_base' => (isset($r['formulaRowBase']) ? $r['formulaRowBase'] : null),
                    'formula_col_map'  => (isset($r['formulaColMap']) ? $r['formulaColMap'] : null),
                    // Cells of the worksheets those formulas read from.
                    'formula_sheets'   => (isset($r['formulaSheets']) ? $r['formulaSheets'] : null),
                ]);
            };

            $syncStats = static function (array $r) use ($importYear) {
                if (empty($_POST['sync_ita']) || empty($r['columns']) || empty($r['sample'])) {
                    return ['services' => 0, 'cells' => 0];
                }
                // Detect year from sheet name if importing all sheets (e.g. "ประจำปี 2568"), else use selected year.
                $targetYear = $importYear;
                if (!empty($r['sheet']) && preg_match('/(25\d{2})/', (string) $r['sheet'], $ym)) {
                    $targetYear = (int) $ym[1];
                }
                $svc = new StatsService();
                return $svc->syncImportedRowsForYear($targetYear, $r['columns'], $r['sample'], 'นำเข้าไฟล์ พ.ศ. ' . $targetYear);
            };

            if (!empty($res['multi'])) {
                // One table per worksheet: save an entry for each so every
                // table can be opened from the list.
                $first = null;
                $totalCells = 0;
                foreach ($res['results'] as $r) {
                    $saved = $save($r);
                    $synced = $syncStats($r);
                    $totalCells += $synced['cells'];
                    if (!isset($first)) { $first = $saved['id']; }
                }
                $note = 'นำเข้าครบ ' . count($res['results']) . ' ชีต' . ($totalCells > 0 ? " · ซิงก์เข้าสถิติ ITA {$totalCells} ช่องแล้ว" : '');
                header('Location: imports.php?view=' . urlencode((string) $first) . '&flash=' . urlencode($note));
                exit;
            }

            $entry = $save($res);
            $synced = $syncStats($res);
            $flashMsg = $synced['cells'] > 0
                ? "นำเข้าและซิงก์สถิติ พ.ศ. {$importYear} เรียบร้อยแล้ว ({$synced['services']} รายการ · {$synced['cells']} ช่อง)"
                : '';
            header('Location: imports.php?view=' . urlencode($entry['id']) . ($flashMsg !== '' ? '&flash=' . urlencode($flashMsg) : ''));
            exit;
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

/* ------------------------------------------------------------------ view */
$viewId = (string) ((isset($_GET['view']) ? $_GET['view'] : ''));
$entry = $viewId !== '' ? $store->get($viewId) : null;
$list = $store->all();

$liveRows = null;
$liveHeaders = null;
$dbNotice = null;
if ($entry !== null && $dbConfigured && validIdent((string) $entry['table'])) {
    try {
        $pdo = pdo();
        $t = '`' . str_replace('`', '``', (string) $entry['table']) . '`';
        $stmt = $pdo->query("SELECT * FROM {$t} LIMIT 50");
        $liveRows = $stmt->fetchAll();
        $liveHeaders = $liveRows ? array_keys($liveRows[0]) : array_map(static function ($c) { return $c['name']; }, $entry['columns']);
    } catch (Exception $e) {
        // The database may simply be down: fall back to the saved preview
        // instead of blocking the page with a fatal error.
        $dbNotice = 'ไม่สามารถดึงข้อมูลล่าสุดจากฐานข้อมูลได้ — แสดงข้อมูลที่บันทึกไว้แทน (' . $e->getMessage() . ')';
    }
}

?>
<!doctype html>
<html lang="th" data-theme="light">
<head>
  <?= DataStorm::head('พื้นที่นำเข้าข้อมูล · DataStorm', ['css' => 'dist/datastorm.css']) ?>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <main class="ds-container ds-stack" style="max-width:<?= $entry !== null ? '1280px' : '1040px' ?>;padding-block:1.75rem 4rem;gap:1.25rem">

    <header class="ds-topbar">
      <div class="ds-topbar__brand">
        <a class="ds-btn ds-btn--ghost ds-btn--icon ds-btn--sm" href="imports.php" aria-label="หน้าแรก"><?= DataStorm::icon('home') ?></a>
        <strong class="ds-text-lg">พื้นที่นำเข้าข้อมูล</strong>
        <span class="ds-badge ds-badge--soft"><?= count($list) ?> รายการ</span>
      </div>
      <div class="ds-topbar__actions">
        <?= DataStorm::button('', [
              'variant' => 'ghost', 'size' => 'icon', 'class' => 'ds-theme-toggle ds-btn--sm',
              'icon' => DataStorm::icon('sun', ['class' => 'ds-icon-sun']) . DataStorm::icon('moon', ['class' => 'ds-icon-moon']),
              'attrs' => ['data-ds-toggle' => 'theme', 'aria-label' => 'สลับธีม'],
            ]) ?>
      </div>
    </header>

    <?php if ($error !== null): ?>
      <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'title' => 'เกิดข้อผิดพลาด', 'icon' => DataStorm::icon('x-circle', ['size' => 'lg'])]) ?>
    <?php endif; ?>

    <?php if ($dbNotice !== null): ?>
      <?= DataStorm::alert(DataStorm::esc($dbNotice), ['variant' => 'warning', 'title' => 'ไม่สามารถเชื่อมต่อฐานข้อมูลได้', 'icon' => DataStorm::icon('alert-triangle', ['size' => 'lg'])]) ?>
    <?php endif; ?>

    <?php if ($flash !== null): ?>
      <?= DataStorm::alert(DataStorm::esc($flash), ['variant' => 'success', 'title' => 'ดำเนินการสำเร็จ', 'icon' => DataStorm::icon('check-circle', ['size' => 'lg'])]) ?>
    <?php endif; ?>

    <?php if ($entry === null): ?>
      <!-- ===================== upload + list ===================== -->
      <form method="post" enctype="multipart/form-data" class="ds-card ds-stack" id="import-form" style="gap:1.25rem">
        <input type="hidden" name="action" value="import">

        <div class="ds-field">
          <label class="ds-label" for="csv">ไฟล์ต้นฉบับ</label>
          <div class="ds-dropzone" id="dropzone">
            <input class="ds-dropzone__input" type="file" id="csv" name="csv" accept=".csv,.tsv,.xlsx,.ods,.json,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
            <div class="ds-dropzone__empty" id="dropzone-empty">
              <span class="ds-dropzone__icon" aria-hidden="true"><?= DataStorm::icon('upload') ?></span>
              <div class="ds-dropzone__title" style="margin-top:0.4rem">ลากไฟล์มาวางที่นี่ หรือคลิกเพื่อเลือกไฟล์</div>
              <div class="ds-dropzone__hint">รองรับ CSV · TSV · XLSX · ODS · JSON</div>
            </div>
            <div class="ds-dropzone__file" id="dropzone-file" hidden>
              <span class="ds-dropzone__icon" aria-hidden="true"><?= DataStorm::icon('file') ?></span>
              <div style="min-width:0">
                <div class="ds-dropzone__filename" id="dropzone-name"></div>
                <div class="ds-dropzone__meta" id="dropzone-meta"></div>
              </div>
            </div>
            <span class="ds-btn ds-btn--outline ds-btn--sm" id="dropzone-change" hidden>เปลี่ยนไฟล์</span>
          </div>
        </div>

        <div class="ds-grid ds-grid-cols-3" style="gap:1rem">
          <div class="ds-field">
            <label class="ds-label" for="import-year">ปี พ.ศ. ที่ต้องการนำเข้า</label>
            <select class="ds-select" id="import-year" name="year">
              <?php foreach ($importYearOptions as $y): ?>
                <option value="<?= $y ?>" <?= $y === $importYear ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="ds-field">
            <label class="ds-label" for="table">ชื่อตาราง</label>
            <input class="ds-input" id="table" name="table" placeholder="ita_<?= $importYear ?>" value="<?= DataStorm::esc((isset($_POST['table']) ? $_POST['table'] : ('ita_' . $importYear))) ?>" required>
          </div>
          <div class="ds-field">
            <label class="ds-label" for="mode">กรณีมีตารางอยู่แล้ว</label>
            <select class="ds-select" id="mode" name="mode">
              <option value="drop">แทนที่ — ลบตารางเดิมแล้วสร้างใหม่</option>
              <option value="create">สร้างใหม่ — แจ้งเตือนหากมีตารางอยู่แล้ว</option>
              <option value="truncate">ล้างข้อมูล — ลบแถวเดิมแล้วเพิ่มใหม่</option>
              <option value="append">เพิ่มต่อท้าย — เก็บข้อมูลเดิมไว้</option>
            </select>
          </div>
        </div>

        <label class="ds-check">
          <input type="checkbox" class="ds-switch" name="sync_ita" value="1" checked>
          ซิงก์ข้อมูลลงสถิติ ITA ประจำปี พ.ศ. ที่เลือกอัตโนมัติ
        </label>

        <div class="ds-field" id="sheet-field" hidden>
          <label class="ds-label" for="sheet">ชีตงาน</label>
          <select class="ds-select" id="sheet" name="sheet">
            <option value="">ชีตแรก</option>
            <option value="__all__">ทุกชีต — แยกตารางตามแต่ละชีต</option>
          </select>
          <span class="ds-hint" id="sheet-hint">เลือกไฟล์เวิร์กบุ๊กเพื่อแสดงรายชื่อชีต</span>
        </div>

        <details class="ds-disclosure">
          <summary class="ds-disclosure__summary">
            <?= DataStorm::icon('chevron-right', ['size' => 'sm', 'class' => 'ds-disclosure__chev']) ?>
            ตัวเลือกขั้นสูง
          </summary>
          <div class="ds-disclosure__body">
            <div class="ds-grid ds-grid-cols-2" style="gap:1rem">
              <div class="ds-field">
                <label class="ds-label" for="delimiter">ตัวคั่นคอลัมน์</label>
                <select class="ds-select" id="delimiter" name="delimiter">
                  <option value="auto">ตรวจจับอัตโนมัติ</option>
                  <option value=",">จุลภาค ,</option>
                  <option value=";">อัฒภาค ;</option>
                  <option value="&#9;">แท็บ</option>
                  <option value="|">ขีดตั้ง |</option>
                </select>
              </div>
              <div class="ds-field">
                <label class="ds-label" for="pk">คีย์หลัก</label>
                <select class="ds-select" id="pk" name="pk">
                  <option value="id">id — สร้างอัตโนมัติหากไม่มี</option>
                  <option value="none">ไม่กำหนด</option>
                </select>
              </div>
            </div>
            <div class="ds-cluster" style="gap:1.25rem">
              <label class="ds-check"><input type="checkbox" class="ds-switch" name="timestamps" value="1"> เพิ่มคอลัมน์เวลาสร้างและแก้ไข</label>
              <label class="ds-check"><input type="checkbox" class="ds-switch" name="dry_run" value="1" <?= $dbConfigured ? '' : 'checked' ?>> โหมดทดสอบ — วิเคราะห์อย่างเดียวไม่ลงฐานข้อมูล</label>
            </div>
          </div>
        </details>

        <div class="ds-form-footer">
          <button class="ds-btn ds-btn--ghost ds-btn--sm" type="submit" name="use_example" value="1">
            <?= DataStorm::icon('file', ['size' => 'sm']) ?> ใช้ไฟล์ตัวอย่าง
          </button>
          <div class="ds-row ds-gap-2">
            <?= DataStorm::button('ล้างค่า', ['variant' => 'outline', 'type' => 'reset', 'size' => 'sm']) ?>
            <?= DataStorm::button('แปลงและบันทึกเข้ารายการ', ['variant' => 'primary', 'type' => 'submit', 'size' => 'sm', 'icon' => DataStorm::icon('upload', ['size' => 'sm'])]) ?>
          </div>
        </div>
      </form>

      <section class="ds-stack">
        <?php if (!$list): ?>
          <div class="ds-card ds-text-muted ds-text-center" style="padding:2.5rem 1.5rem">
            ยังไม่มีรายการนำเข้า — ลากไฟล์มาวางด้านบนหรือใช้ไฟล์ตัวอย่าง
          </div>
        <?php else: ?>
          <div class="ds-card" style="padding:0;overflow:hidden">
            <div class="ds-toolbar">
              <div class="ds-toolbar__left">
                <strong class="ds-text-base">รายการที่บันทึกไว้</strong>
                <span class="ds-badge ds-badge--soft" id="history-count"><?= count($list) ?></span>
              </div>
              <div class="ds-toolbar__right">
                <div class="ds-tabs__list" role="group" aria-label="กรองตามรูปแบบไฟล์" id="history-format">
                  <button type="button" class="ds-tab is-active" data-fmt="all">ทั้งหมด</button>
                  <button type="button" class="ds-tab" data-fmt="xlsx">XLSX</button>
                  <button type="button" class="ds-tab" data-fmt="csv">CSV</button>
                  <button type="button" class="ds-tab" data-fmt="json">JSON</button>
                </div>
                <div class="ds-toolbar__search">
                  <?= DataStorm::icon('search', ['size' => 'sm']) ?>
                  <input class="ds-input" type="search" id="history-search" placeholder="ค้นหาชื่อตาราง…" aria-label="ค้นหาชื่อตาราง">
                </div>
              </div>
            </div>
            <div class="ds-table-wrap" style="border-radius:0">
              <table class="ds-table ds-table--compact" id="history-table">
                <thead>
                  <tr>
                    <th>ตาราง</th>
                    <th>รูปแบบ</th>
                    <th class="ds-num">แถว</th>
                    <th class="ds-num">คอลัมน์</th>
                    <th>สถานะ</th>
                    <th class="ds-sm-hidden">วันที่สร้าง</th>
                    <th style="text-align:right">จัดการ</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($list as $item): ?>
                    <?php
                      $fmt = strtolower((string) ((isset($item['format']) ? $item['format'] : '')));
                      $rowsCount = (int) ((isset($item['rows']) ? $item['rows'] : 0));
                      $insCount = (int) ((isset($item['inserted']) ? $item['inserted'] : 0));
                      $sheetLabel = (string) ((isset($item['sheet']) ? $item['sheet'] : ''));
                    ?>
                    <tr data-name="<?= DataStorm::esc(strtolower((string) $item['table'] . ' ' . $sheetLabel)) ?>" data-fmt="<?= DataStorm::esc($fmt) ?>">
                      <td>
                        <a class="ds-table__link" href="imports.php?view=<?= urlencode((string) $item['id']) ?>">
                          <?= DataStorm::esc((string) $item['table']) ?>
                        </a>
                        <?php if ($sheetLabel !== ''): ?>
                          <span class="ds-table__sub"><?= DataStorm::esc($sheetLabel) ?></span>
                        <?php endif; ?>
                      </td>
                      <td><span class="ds-badge ds-badge--soft"><?= DataStorm::esc(strtoupper($fmt ?: '?')) ?></span></td>
                      <td class="ds-num ds-text-muted">
                        <?= $rowsCount ?><?php if ($insCount > 0 && $insCount !== $rowsCount): ?> <span>· นำเข้า <?= $insCount ?></span><?php endif; ?>
                      </td>
                      <td class="ds-num ds-text-muted"><?= count((isset($item['columns']) ? $item['columns'] : [])) ?></td>
                      <td>
                        <?php if (((isset($item['status']) ? $item['status'] : '')) === 'imported'): ?>
                          <span class="ds-text-sm">นำเข้าแล้ว</span>
                        <?php else: ?>
                          <span class="ds-text-sm ds-text-muted">โหมดทดสอบ</span>
                        <?php endif; ?>
                      </td>
                      <td class="ds-text-muted ds-sm-hidden" style="font-variant-numeric:tabular-nums;white-space:nowrap"><?= DataStorm::esc(date('Y-m-d H:i', strtotime((string) ((isset($item['created_at']) ? $item['created_at'] : 'now'))))) ?></td>
                      <td style="text-align:right;white-space:nowrap">
                        <a class="ds-btn ds-btn--secondary ds-btn--sm" href="imports.php?view=<?= urlencode((string) $item['id']) ?>">
                          เปิดดู <?= DataStorm::icon('arrow-right', ['size' => 'sm']) ?>
                        </a>
                        <form method="post" style="display:inline" onsubmit="return confirm('ต้องการลบรายการนี้ออกจากประวัติหรือไม่?')">
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="id" value="<?= DataStorm::esc((string) $item['id']) ?>">
                          <button class="ds-btn ds-btn--ghost-danger ds-btn--sm ds-btn--icon" type="submit" aria-label="ลบรายการ"><?= DataStorm::icon('trash', ['size' => 'sm']) ?></button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="ds-text-muted ds-text-center ds-text-sm" id="history-empty" style="padding:1.75rem" hidden>ไม่พบรายการที่ตรงกับคำค้นหา</div>
          </div>
        <?php endif; ?>
      </section>

    <?php else: ?>
      <!-- ===================== detail / viewer ===================== -->
      <div class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-md-stack">
        <div class="ds-row ds-gap-2" style="flex-wrap:wrap">
          <a class="ds-btn ds-btn--ghost ds-btn--sm" href="imports.php"><?= DataStorm::icon('arrow-left', ['size' => 'sm']) ?> รายการทั้งหมด</a>
          <span class="ds-text-muted">/</span>
          <strong class="ds-text-lg"><?= DataStorm::esc((string) $entry['table']) ?></strong>
          <span class="ds-text-xs ds-text-muted">
            <?= ((isset($entry['status']) ? $entry['status'] : '')) === 'imported' ? 'นำเข้าแล้ว' : 'โหมดทดสอบ' ?>
            · <?= DataStorm::esc(strtoupper((string) ((isset($entry['format']) ? $entry['format'] : '?')))) ?>
            <?php if (!empty($entry['sheet'])): ?> · ชีต <?= DataStorm::esc((string) $entry['sheet']) ?><?php endif; ?>
            <?php $fStats = (isset($entry['formula_stats']) ? $entry['formula_stats'] : null); ?>
            <?php if (is_array($fStats) && ((isset($fStats['total']) ? $fStats['total'] : 0)) > 0): ?> · <?= (int) $fStats['total'] ?> สูตร<?php endif; ?>
          </span>
        </div>
        <div class="ds-row ds-gap-2">
          <a class="ds-btn ds-btn--primary ds-btn--sm" href="imports.php"><?= DataStorm::icon('plus', ['size' => 'sm']) ?> นำเข้าใหม่</a>
        </div>
      </div>

      <div class="ds-kpi-grid">
        <?= DataStorm::stat((string) ((isset($entry['rows']) ? $entry['rows'] : 0)), ['label' => 'แถวที่อ่านได้', 'icon' => 'file', 'class' => 'ds-stat--blue']) ?>
        <?= DataStorm::stat((string) ((isset($entry['inserted']) ? $entry['inserted'] : 0)), ['label' => 'แถวที่นำเข้า', 'icon' => 'save', 'class' => 'ds-stat--green']) ?>
        <?= DataStorm::stat((string) count((isset($entry['columns']) ? $entry['columns'] : [])), ['label' => 'คอลัมน์', 'icon' => 'folder', 'class' => 'ds-stat--violet']) ?>
        <?= DataStorm::stat(DataStorm::esc(date('H:i', strtotime((string) ((isset($entry['created_at']) ? $entry['created_at'] : 'now'))))), ['label' => 'เวลาที่สร้าง', 'icon' => 'clock', 'class' => 'ds-stat--amber']) ?>
      </div>

      <?php
        $headers = $liveHeaders;
        $rows = $liveRows;
        if ($headers === null) {
            $headers = array_map(static function ($c) { return $c['name']; }, (isset($entry['columns']) ? $entry['columns'] : []));
            $rows = (isset($entry['sample']) ? $entry['sample'] : []);
        }
        $rowBase = (int) ((isset($entry['formula_row_base']) ? $entry['formula_row_base'] : 0));
        $exactExcel = $rowBase > 0 && strtolower((string) ((isset($entry['format']) ? $entry['format'] : ''))) === 'xlsx' && !empty($entry['columns']);

        $sheetData = [];
        $formulaByCell = [];
        $formulaRebase = null;

        if ($exactExcel) {
            // Place every value at its exact Excel worksheet coordinate (row & col)
            // using formula_row_base and formula_col_map, without prepending the
            // synthetic MySQL id column that would shift every column right by 1.
            $entryCols = (isset($entry['columns']) ? $entry['columns'] : []);
            $wkColMap = (isset($entry['formula_col_map']) ? $entry['formula_col_map'] : null);
            $tableToWk = [];
            if (is_array($wkColMap) && $wkColMap) {
                foreach ($wkColMap as $wk => $tableCol) {
                    $tableToWk[(int) $tableCol] = (int) $wk;
                }
            } else {
                foreach (array_keys($entryCols) as $i) {
                    $tableToWk[(int) $i] = (int) $i;
                }
            }
            $gridWidth = $tableToWk ? (max($tableToWk) + 1) : count($entryCols);
            $blankRow = array_fill(0, $gridWidth, '');

            // Spacer rows above the header so data row 0 lands on Excel row $rowBase.
            $headerRowIdx = max(0, $rowBase - 2);
            for ($r = 0; $r < $headerRowIdx; $r++) {
                $sheetData[] = $blankRow;
            }

            $headerLine = $blankRow;
            foreach ($entryCols as $tableCol => $c) {
                if (!isset($tableToWk[$tableCol])) {
                    continue;
                }
                $label = (string) ((isset($c['label']) ? $c['label'] : ''));
                $headerLine[$tableToWk[$tableCol]] = $label !== '' ? $label : (string) ((isset($c['name']) ? $c['name'] : ''));
            }
            $sheetData[] = $headerLine;

            $dataStartIdx = $headerRowIdx + 1;
            foreach ($rows as $row) {
                $line = $blankRow;
                foreach ($entryCols as $tableCol => $c) {
                    if (!isset($tableToWk[$tableCol])) {
                        continue;
                    }
                    $colName = (string) ((isset($c['name']) ? $c['name'] : ''));
                    $val = '';
                    if (is_array($row)) {
                        if ($colName !== '' && array_key_exists($colName, $row)) {
                            $val = (isset($row[$colName]) ? $row[$colName] : '');
                        } elseif (array_key_exists($tableCol, $row)) {
                            $val = (isset($row[$tableCol]) ? $row[$tableCol] : '');
                        }
                    }
                    $line[$tableToWk[$tableCol]] = $val;
                }
                $sheetData[] = $line;
            }

            foreach (((isset($entry['formulas']) ? $entry['formulas'] : [])) as $dataRow => $cells) {
                $gridRow = $dataStartIdx + (int) $dataRow;
                if ((int) $dataRow >= count($rows)) {
                    continue;
                }
                foreach ((array) $cells as $tableCol => $formula) {
                    if (!isset($tableToWk[(int) $tableCol])) {
                        continue;
                    }
                    $formulaByCell[$gridRow . ',' . $tableToWk[(int) $tableCol]] = (string) $formula;
                }
            }

            if ($formulaByCell) {
                $identityCols = [];
                foreach ($tableToWk as $wk) {
                    $identityCols[$wk] = $wk;
                }
                $formulaRebase = ['rowShift' => 0, 'cols' => (object) $identityCols];
            }
        } else {
            // Excel-like grid: header row first, then one array per row.
            // Show the original spreadsheet labels (e.g. Thai headers) instead of
            // the sanitised database column names when we have them.
            $labelByName = [];
            foreach ((isset($entry['columns']) ? $entry['columns'] : []) as $c) {
                $labelByName[(string) $c['name']] = (string) ((isset($c['label']) ? $c['label'] : ''));
            }
            $sheetHeaders = [];
            foreach (array_values($headers) as $h) {
                $label = (isset($labelByName[(string) $h]) ? $labelByName[(string) $h] : '');
                $sheetHeaders[] = $label !== '' ? $label : (string) $h;
            }
            $sheetData = [$sheetHeaders];
            foreach ($rows as $row) {
                $line = [];
                foreach (array_values($headers) as $i => $h) {
                    // Live rows are keyed by column name; saved samples are positional.
                    $line[] = is_array($row) ? ((isset($row[$h]) ? $row[$h] : (isset($row[$i]) ? $row[$i] : ''))) : '';
                }
                $sheetData[] = $line;
            }

            // Formula layer: map each imported cell onto the grid. Live queries
            // return the auto-increment id first, so match by column name rather
            // than by position. Row 0 of the grid holds the header labels.
            $gridColByName = [];
            foreach (array_values($headers) as $i => $h) {
                $gridColByName[(string) $h] = $i;
            }
            // Table column => grid column, by name.
            $colToGrid = [];
            foreach (((isset($entry['columns']) ? $entry['columns'] : [])) as $i => $c) {
                $name = (string) ((isset($c['name']) ? $c['name'] : ''));
                if ($name !== '' && isset($gridColByName[$name])) {
                    $colToGrid[$i] = $gridColByName[$name];
                }
            }
            foreach (((isset($entry['formulas']) ? $entry['formulas'] : [])) as $dataRow => $cells) {
                $gridRow = (int) $dataRow + 1;
                if ($gridRow > count($rows)) {
                    continue;
                }
                foreach ((array) $cells as $col => $formula) {
                    if (!isset($colToGrid[$col])) {
                        continue;
                    }
                    $formulaByCell[$gridRow . ',' . $colToGrid[$col]] = (string) $formula;
                }
            }
            if ($rowBase > 0 && $formulaByCell) {
                $wkToGrid = [];
                $entryCols = array_keys((isset($entry['columns']) ? $entry['columns'] : []));
                $wkColMap = (isset($entry['formula_col_map']) ? $entry['formula_col_map'] : null);
                foreach ((isset($wkColMap) ? $wkColMap : ($entryCols ? array_combine($entryCols, $entryCols) : [])) as $wk => $tableCol) {
                    if (isset($colToGrid[$tableCol])) {
                        $wkToGrid[(int) $wk] = $colToGrid[$tableCol];
                    }
                }
                $formulaRebase = ['rowShift' => 2 - $rowBase, 'cols' => (object) $wkToGrid];
            }
        }
        // Formulas that read another worksheet: hand the grid those cells, so a
        // cross-sheet SUM can be evaluated here rather than only showing the
        // number Excel cached.
        $formulaExternal = null;
        foreach (((isset($entry['formula_sheets']) ? $entry['formula_sheets'] : [])) as $sheetName => $cells) {
            if ((string) $sheetName !== '' && is_array($cells) && $cells) {
                $formulaExternal[(string) $sheetName] = $cells;
            }
        }

        $dataDesc = 'แสดง ' . count($rows) . ' แถว';
        if (is_array($fStats) && ((isset($fStats['total']) ? $fStats['total'] : 0)) > 0) {
            $bits = [(int) $fStats['total'] . ' เซลล์สูตร'];
            $bits[] = 'ตรงกับต้นฉบับ ' . (int) ((isset($fStats['matched']) ? $fStats['matched'] : 0));
            if (!empty($fStats['filled'])) {
                $bits[] = 'คำนวณเพิ่ม ' . (int) $fStats['filled'];
            }
            if (!empty($fStats['unsupported'])) {
                $bits[] = 'ใช้ค่าต้นฉบับ ' . (int) $fStats['unsupported'];
            }
            if (!empty($fStats['mismatched'])) {
                $bits[] = 'ค่าต่าง ' . (int) $fStats['mismatched'];
            }
            if (!empty($fStats['failed'])) {
                $bits[] = 'คำนวณไม่ได้ ' . (int) $fStats['failed'];
            }
            $dataDesc .= ' · ' . implode(' · ', $bits);
        }
      ?>
      <?php // Read = the imported values as they are, Write = edit them in the browser.
            // Neither mode writes back to MySQL; phpMyAdmin does that.
            // Plain toggle buttons rather than ARIA radios: a radiogroup would
            // promise arrow-key navigation this control does not implement.
            $modeActions = '<div class="ds-tabs__list" role="group" aria-label="โหมดตาราง" data-sheet-mode>'
                . '<button type="button" class="ds-tab is-active" aria-pressed="true" data-mode="read">อ่านอย่างเดียว</button>'
                . '<button type="button" class="ds-tab" aria-pressed="false" data-mode="write">แก้ไขชั่วคราว</button>'
                . '</div>'
                // Editing actions: shown only while writing (the handler hides
                // them in read), and Revert stays disabled until there is
                // something to revert to.
                . '<button type="button" class="ds-btn ds-btn--outline ds-btn--sm" data-sheet-action="revert" disabled hidden>'
                . 'คืนค่าเดิม'
                . '</button>'
                . '<button type="button" class="ds-btn ds-btn--outline ds-btn--sm" data-sheet-action="export" data-sheet-name="'
                . DataStorm::esc((string) $entry['table']) . '.csv">ส่งออก CSV</button>'
                . '<span class="ds-chart-card__note ds-text-muted ds-text-xs" id="sheet-mode-hint" hidden>'
                . 'การแก้ไขและผลลัพธ์สูตรมีผลเฉพาะในเบราว์เซอร์นี้เท่านั้น ไม่มีการบันทึกกลับไปยังฐานข้อมูล'
                . '</span>';
      ?>
      <?= DataStorm::chartCard(
            $liveRows !== null ? 'ข้อมูลตาราง · 50 แถวแรก' : 'ข้อมูลตาราง',
            DataStorm::sheet($sheetData, [
                'mode'         => 'read',
                'class'        => (!$exactExcel || $rowBase <= 2) ? 'ds-sheet--data-header' : '',
                'label'        => 'ข้อมูลที่นำเข้า',
                'formulas'     => $formulaByCell,
                'rebase'       => $formulaRebase,
                'external'     => $formulaExternal,
                'grow'         => true,
                'freezeHeader' => !$exactExcel || $rowBase <= 2,
            ]),
            ['desc' => $dataDesc, 'actions' => $modeActions]
          ) ?>

      <?php if (is_array($fStats) && !empty($fStats['mismatches'])): ?>
        <?= DataStorm::alert(
              DataStorm::esc(implode(' · ', array_map(
                  static function (array $m) { return $m['ref'] . ': ต้นฉบับ ' . $m['excel'] . ' เทียบกับ ' . $m['php']; },
                  $fStats['mismatches']
              ))),
              ['variant' => 'warning', 'title' => 'ผลลัพธ์สูตรไม่ตรงกับไฟล์ต้นฉบับ', 'icon' => DataStorm::icon('alert-triangle', ['size' => 'lg'])]
            ) ?>
      <?php endif; ?>
      <?php if (is_array($fStats) && !empty($fStats['failures'])): ?>
        <?= DataStorm::alert(
              DataStorm::esc(implode(' · ', $fStats['failures'])),
              ['variant' => 'warning', 'title' => 'สูตรที่ไม่สามารถคำนวณได้', 'icon' => DataStorm::icon('alert-triangle', ['size' => 'lg'])]
            ) ?>
      <?php endif; ?>

      <?= DataStorm::chartCard('โครงสร้างตาราง', '<div class="ds-table-wrap"><table class="ds-table ds-table--compact"><thead><tr><th>ลำดับ</th><th>ชื่อคอลัมน์</th><th>ชนิดข้อมูล</th></tr></thead><tbody>'
            . implode('', array_map(function ($c) { return '<tr><td class="ds-text-muted">' . ((int) ((isset($c['position']) ? $c['position'] : 0)) + 1) . '</td><td>' . DataStorm::esc((string) $c['name']) . '</td><td><span class="ds-badge ds-badge--soft">' . DataStorm::esc($c['type'] === 'VARCHAR' ? 'VARCHAR(' . $c['length'] . ')' : (string) $c['type']) . '</span></td></tr>'; }, (isset($entry['columns']) ? $entry['columns'] : [])))
            . '</tbody></table></div>') ?>

      <?= DataStorm::chartCard('คำสั่งสร้างตาราง', '<pre>' . DataStorm::esc((string) ((isset($entry['ddl']) ? $entry['ddl'] : ''))) . '</pre>', [
            'desc' => 'คำสั่ง MySQL',
            'actions' => '<button type="button" class="ds-btn ds-btn--outline ds-btn--sm" data-ds="copy" data-ds-copy="' . DataStorm::esc((string) ((isset($entry['ddl']) ? $entry['ddl'] : ''))) . '">' . DataStorm::icon('copy', ['size' => 'sm']) . ' คัดลอกคำสั่ง</button>',
          ]) ?>
    <?php endif; ?>

    <footer class="ds-text-muted ds-text-sm ds-text-center">
      เรียบง่าย · ไร้ขอบ · ไร้เงา — <strong>DataStorm</strong> พื้นที่นำเข้าข้อมูล
    </footer>
  </main>
  <script>
    // Dropzone UI + worksheet discovery for .xlsx + auto table name suggestion.
    (() => {
      const form = document.getElementById('import-form');
      const input = document.getElementById('csv');
      const dropzone = document.getElementById('dropzone');
      const dzEmpty = document.getElementById('dropzone-empty');
      const dzFile = document.getElementById('dropzone-file');
      const dzName = document.getElementById('dropzone-name');
      const dzMeta = document.getElementById('dropzone-meta');
      const dzChange = document.getElementById('dropzone-change');
      const tableInput = document.getElementById('table');
      const sheetField = document.getElementById('sheet-field');
      const select = document.getElementById('sheet');
      const hint = document.getElementById('sheet-hint');
      if (!input || !select || !hint) return;

      let lastAutoName = '';

      const formatBytes = (b) => {
        if (b < 1024) return b + ' B';
        if (b < 1024 * 1024) return (b / 1024).toFixed(1) + ' KB';
        return (b / (1024 * 1024)).toFixed(1) + ' MB';
      };

      const sanitizeTable = (name) => {
        const stem = name.replace(/\.[^.]+$/, '').toLowerCase().replace(/[^a-z0-9_]+/g, '_').replace(/^_+|_+$/g, '');
        if (!stem) return '';
        return (/^[a-z_]/.test(stem) ? stem : 't_' + stem).slice(0, 64);
      };

      const paintFile = (file) => {
        if (!dropzone || !dzEmpty || !dzFile) return;
        if (!file) {
          dropzone.classList.remove('has-file');
          dzEmpty.hidden = false;
          dzFile.hidden = true;
          if (dzChange) dzChange.hidden = true;
          return;
        }
        dropzone.classList.add('has-file');
        dzEmpty.hidden = true;
        dzFile.hidden = false;
        if (dzChange) dzChange.hidden = false;
        if (dzName) dzName.textContent = file.name;
        const ext = (file.name.split('.').pop() || '').toUpperCase();
        if (dzMeta) dzMeta.textContent = (ext ? ext + ' · ' : '') + formatBytes(file.size);
      };

      if (dropzone) {
        ['dragenter', 'dragover'].forEach((ev) => {
          dropzone.addEventListener(ev, (e) => { e.preventDefault(); dropzone.classList.add('is-dragover'); });
        });
        ['dragleave', 'drop'].forEach((ev) => {
          dropzone.addEventListener(ev, () => dropzone.classList.remove('is-dragover'));
        });
      }

      const staticOptions = () => {
        select.innerHTML = '';
        const first = document.createElement('option');
        first.value = '';
        first.textContent = 'ชีตแรก';
        const all = document.createElement('option');
        all.value = '__all__';
        all.textContent = 'ทุกชีต — แยกตารางตามแต่ละชีต';
        select.append(first, all);
      };

      if (form) {
        form.addEventListener('reset', () => {
          window.setTimeout(() => {
            paintFile(null);
            staticOptions();
            if (sheetField) sheetField.hidden = true;
            lastAutoName = '';
          }, 0);
        });
      }

      input.addEventListener('change', async () => {
        const file = input.files && input.files[0];
        paintFile(file || null);

        if (file && tableInput) {
          const cur = tableInput.value.trim();
          if (cur === '' || cur === 'people' || cur === lastAutoName) {
            const suggested = sanitizeTable(file.name);
            if (suggested) {
              tableInput.value = suggested;
              lastAutoName = suggested;
            }
          }
        }

        if (!file || !/\.xlsx$/i.test(file.name)) {
          staticOptions();
          if (sheetField) sheetField.hidden = true;
          hint.textContent = 'เลือกไฟล์เวิร์กบุ๊กเพื่อแสดงรายชื่อชีต';
          return;
        }
        if (sheetField) sheetField.hidden = false;
        const fd = new FormData();
        fd.append('csv', file);
        hint.textContent = 'กำลังอ่านรายชื่อชีต…';
        try {
          const res = await fetch('sheets.php', { method: 'POST', body: fd });
          const data = await res.json();
          if (!data.sheets || !data.sheets.length) throw new Error(data.error || 'ไม่พบชีตงาน');
          staticOptions();
          data.sheets.forEach((name, i) => {
            const option = document.createElement('option');
            option.value = name;
            option.textContent = (i + 1) + '. ' + name;
            select.appendChild(option);
          });
          hint.textContent = 'พบ ' + data.sheets.length + ' ชีต — เลือกชีตที่ต้องการหรือนำเข้าทุกชีต';
        } catch (err $_e) {
          staticOptions();
          hint.textContent = 'ไม่สามารถอ่านรายชื่อชีตได้: ' + err.message;
        }
      });
    })();

    // Client-side search & format filter for the saved conversions table.
    (() => {
      const table = document.getElementById('history-table');
      const search = document.getElementById('history-search');
      const fmtGroup = document.getElementById('history-format');
      const countEl = document.getElementById('history-count');
      const emptyEl = document.getElementById('history-empty');
      if (!table) return;

      const rows = Array.from(table.querySelectorAll('tbody tr'));
      let activeFmt = 'all';

      const apply = () => {
        const q = (search ? search.value : '').trim().toLowerCase();
        let shown = 0;
        rows.forEach((tr) => {
          const matchText = !q || (tr.dataset.name || '').includes(q);
          const matchFmt = activeFmt === 'all' || (tr.dataset.fmt || '') === activeFmt;
          const visible = matchText && matchFmt;
          tr.hidden = !visible;
          if (visible) shown++;
        });
        if (countEl) countEl.textContent = String(shown);
        if (emptyEl) emptyEl.hidden = shown > 0;
      };

      if (search) search.addEventListener('input', apply);
      if (fmtGroup) {
        fmtGroup.addEventListener('click', (e) => {
          const btn = e.target.closest('.ds-tab');
          if (!btn) return;
          activeFmt = btn.dataset.fmt || 'all';
          fmtGroup.querySelectorAll('.ds-tab').forEach((b) => {
            b.classList.toggle('is-active', b === btn);
          });
          apply();
        });
      }
    })();

    // Read / Write toggle for the imported grid. "Write" edits the values in the
    // browser only (formula recalculation included) — nothing goes back to MySQL.
    // Revert (write only, once there is something to revert) throws the edits
    // away and returns to the imported values; Export CSV downloads what the
    // grid shows now, computed values included.
    (() => {
      const group = document.querySelector('[data-sheet-mode]');
      const card = group && group.closest('.ds-chart-card');
      const host = card && card.querySelector('[data-ds="sheet"]');
      const hint = card && card.querySelector('#sheet-mode-hint');
      const revertBtn = card && card.querySelector('[data-sheet-action="revert"]');
      const exportBtn = card && card.querySelector('[data-sheet-action="export"]');
      if (!group || !host) return;

      // Same markup trick as the mode toggle: the sheet instance only exists
      // after the deferred bundle has initialised, so resolve it at click time.
      const sheet = () => host.dsSheet;

      // This runs while the page is still parsing, and the bundle that builds
      // the grid is deferred — so on the first call there is no instance yet.
      // Ask the toggle which mode is on instead of guessing, or the write-only
      // buttons start out visible in read mode.
      const shownMode = () => {
        const on = group.querySelector('.ds-tab.is-active');
        return (on && on.dataset.mode) || 'read';
      };

      const refresh = () => {
        const s = sheet();
        const write = s ? s.getMode() === 'write' : shownMode() === 'write';
        if (revertBtn) {
          revertBtn.hidden = !write;
          revertBtn.disabled = !write || !(s && s.isDirty());
        }
      };

      const paintMode = (mode) => {
        group.querySelectorAll('.ds-tab').forEach((b) => {
          const on = b.dataset.mode === mode;
          b.classList.toggle('is-active', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (hint) hint.hidden = mode !== 'write';
        refresh();
      };

      group.addEventListener('click', (event) => {
        const btn = event.target.closest('.ds-tab');
        const s = sheet();
        if (!btn || !s) return;
        paintMode(s.setMode(btn.dataset.mode));
      });

      card.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-sheet-action]');
        const s = sheet();
        if (!btn || !s) return;
        if (btn.dataset.sheetAction === 'revert') {
          if (!s.isDirty()) return;
          // Revert drops the history too, so undo cannot bring the edits back.
          const ask = typeof window.confirm === 'function' ? window.confirm : null;
          if (ask && !ask('ต้องการยกเลิกการแก้ไขทั้งหมดและคืนค่ากลับเป็นข้อมูลที่นำเข้าหรือไม่?')) return;
          s.revert();
        } else if (btn.dataset.sheetAction === 'export') {
          s.downloadCSV(btn.dataset.sheetName || 'data.csv');
        }
        refresh();
      });

      // isDirty() flips on any edit (typing, paste, fill, row insert), so the
      // button state is re-read after whatever the grid may have committed.
      ['keyup', 'paste', 'cut', 'mouseup', 'focusout'].forEach((type) => {
        card.addEventListener(type, () => window.setTimeout(refresh, 0), true);
      });

      refresh();
    })();
  </script>
</body>
</html>
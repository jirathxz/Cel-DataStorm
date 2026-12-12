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
declare(strict_types=1);

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/CsvToMysql.php';
require __DIR__ . '/ImportStore.php';

DataStorm::$base = '../';

$DB = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') ?: '',
    'name' => getenv('DB_NAME') ?: '',
];
$dbConfigured = $DB['name'] !== '';
$store = new ImportStore(__DIR__ . '/storage/imports.json');

function pdo(): ?PDO
{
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
function validIdent(string $s): bool
{
    return (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $s);
}

$error = null;
$flash = null;

/* --------------------------------------------------------------- actions */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string) ($_POST['action'] ?? 'import');

    if ($action === 'delete') {
        $store->delete((string) ($_POST['id'] ?? ''));
        header('Location: imports.php');
        exit;
    }

    $table = trim((string) ($_POST['table'] ?? ''));
    $mode = (string) ($_POST['mode'] ?? 'create');
    $delimiter = (string) ($_POST['delimiter'] ?? 'auto');
    $pk = (string) ($_POST['pk'] ?? 'id');
    $dryRun = !empty($_POST['dry_run']);
    $useExample = !empty($_POST['use_example']);
    $hasUpload = isset($_FILES['csv']) && ($_FILES['csv']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;

    $path = null;
    $format = 'auto';
    if ($useExample) {
        $path = __DIR__ . '/../examples/people.csv';
        $format = 'csv';
    } elseif ($hasUpload) {
        $path = (string) $_FILES['csv']['tmp_name'];
        $ext = strtolower(pathinfo((string) ($_FILES['csv']['name'] ?? ''), PATHINFO_EXTENSION));
        $format = match ($ext) {
            'xlsx' => 'xlsx', 'ods' => 'ods', 'json' => 'json', 'tsv' => 'tsv', default => 'csv',
        };
    }

    if (!validIdent($table)) {
        $error = 'Invalid table name (letters, digits, underscore).';
    } elseif ($path === null) {
        $error = 'Upload a file or use the example.';
    } else {
        if (!$dbConfigured) {
            $dryRun = true;
        }
        try {
            $pdo = $dryRun ? null : pdo();
            $importer = new CsvToMysql($pdo, [
                'table'         => $table,
                'ifExists'      => match ($mode) { 'drop' => 'drop', 'truncate' => 'truncate', 'append' => 'append', default => 'fail' },
                'format'        => $format,
                'delimiter'     => $delimiter,
                'primaryKey'    => $pk === 'none' ? null : $pk,
                'addTimestamps' => !empty($_POST['timestamps']),
                'dryRun'        => $dryRun,
            ]);
            $res = $importer->import($path);

            $entry = $store->add([
                'table'    => $res['table'],
                'format'   => $res['format'] ?? $format,
                'rows'     => $res['rowsRead'],
                'inserted' => $res['rowsInserted'],
                'status'   => $res['dryRun'] ? 'dry-run' : 'imported',
                'db'       => !$res['dryRun'],
                'columns'  => $res['columns'],
                'ddl'      => $res['ddl'],
                'sample'   => $res['sample'],
            ]);
            header('Location: imports.php?view=' . urlencode($entry['id']));
            exit;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

/* ------------------------------------------------------------------ view */
$viewId = (string) ($_GET['view'] ?? '');
$entry = $viewId !== '' ? $store->get($viewId) : null;
$list = $store->all();

$liveRows = null;
$liveHeaders = null;
if ($entry !== null && $dbConfigured && validIdent((string) $entry['table'])) {
    try {
        $pdo = pdo();
        $t = '`' . str_replace('`', '``', (string) $entry['table']) . '`';
        $stmt = $pdo->query("SELECT * FROM {$t} LIMIT 50");
        $liveRows = $stmt->fetchAll();
        $liveHeaders = $liveRows ? array_keys($liveRows[0]) : array_map(static fn ($c) => $c['name'], $entry['columns']);
    } catch (Throwable $e) {
        $error = 'Live query failed: ' . $e->getMessage();
    }
}

$cell = static function ($v): string {
    if ($v === null) {
        return '';
    }
    if (is_bool($v)) {
        return $v ? 'true' : 'false';
    }
    return (string) $v;
};
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <?= DataStorm::head('Imports · DataStorm', ['css' => 'dist/datastorm.css']) ?>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <main class="ds-container ds-stack" style="max-width:1040px;padding-block:2rem 4rem;gap:1.5rem">

    <header class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-md-stack">
      <div class="ds-row ds-gap-2">
        <a class="ds-btn ds-btn--ghost ds-btn--icon" href="imports.php" aria-label="Home"><svg class="ds-icon ds-icon--lg"><use href="#ds-i-home"></use></svg></a>
        <strong class="ds-text-xl">Import workspace</strong>
        <span class="ds-badge ds-badge--soft"><?= count($list) ?> saved</span>
      </div>
      <div class="ds-row ds-gap-2">
        <?= $dbConfigured ? DataStorm::badge('DB: ' . $DB['name'], ['variant' => 'success']) : DataStorm::badge('No DB — dry run', ['variant' => 'warning']) ?>
        <a class="ds-btn ds-btn--ghost ds-btn--sm ds-sm-hidden" href="http://127.0.0.1:8082/" target="_blank" rel="noopener">phpMyAdmin</a>
        <?= DataStorm::button('', [
              'variant' => 'ghost', 'size' => 'icon', 'class' => 'ds-theme-toggle',
              'icon' => DataStorm::icon('sun', ['class' => 'ds-icon-sun']) . DataStorm::icon('moon', ['class' => 'ds-icon-moon']),
              'attrs' => ['data-ds-toggle' => 'theme', 'aria-label' => 'Toggle theme'],
            ]) ?>
      </div>
    </header>

    <?php if ($error !== null): ?>
      <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'title' => 'Error', 'icon' => DataStorm::icon('x-circle', ['size' => 'lg'])]) ?>
    <?php endif; ?>

    <?php if ($entry === null): ?>
      <!-- ===================== upload + list ===================== -->
      <form method="post" enctype="multipart/form-data" class="ds-card ds-stack">
        <input type="hidden" name="action" value="import">
        <div class="ds-grid ds-grid-cols-2" style="gap:1rem">
          <div class="ds-field">
            <label class="ds-label" for="table">Table name</label>
            <input class="ds-input" id="table" name="table" placeholder="people" value="<?= DataStorm::esc($_POST['table'] ?? 'people') ?>" required>
          </div>
          <div class="ds-field">
            <label class="ds-label" for="mode">If table exists</label>
            <select class="ds-select" id="mode" name="mode">
              <option value="create">create — fail if exists</option>
              <option value="drop">drop — replace</option>
              <option value="truncate">truncate — empty then insert</option>
              <option value="append">append — keep rows</option>
            </select>
          </div>
          <div class="ds-field">
            <label class="ds-label" for="delimiter">Delimiter (CSV)</label>
            <select class="ds-select" id="delimiter" name="delimiter">
              <option value="auto">auto-detect</option>
              <option value=",">comma ,</option>
              <option value=";">semicolon ;</option>
              <option value="&#9;">tab</option>
              <option value="|">pipe |</option>
            </select>
          </div>
          <div class="ds-field">
            <label class="ds-label" for="pk">Primary key</label>
            <select class="ds-select" id="pk" name="pk">
              <option value="id">id (auto if missing)</option>
              <option value="none">none</option>
            </select>
          </div>
          <div class="ds-field" style="grid-column:1/-1">
            <label class="ds-label" for="csv">File (CSV · TSV · XLSX · ODS · JSON)</label>
            <input class="ds-input" type="file" id="csv" name="csv" accept=".csv,.tsv,.xlsx,.ods,.json,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
            <span class="ds-hint">…or <button class="ds-btn ds-btn--link" type="submit" name="use_example" value="1">use the example file</button></span>
          </div>
        </div>
        <div class="ds-cluster">
          <label class="ds-check"><input type="checkbox" class="ds-switch" name="timestamps" value="1"> Add created_at / updated_at</label>
          <label class="ds-check"><input type="checkbox" class="ds-switch" name="dry_run" value="1" <?= $dbConfigured ? '' : 'checked' ?>> Dry run (analyse only)</label>
        </div>
        <div class="ds-cluster">
          <?= DataStorm::button('Convert &amp; save to list', ['variant' => 'primary', 'type' => 'submit', 'icon' => DataStorm::icon('upload', ['size' => 'sm'])]) ?>
          <?= DataStorm::button('Reset', ['variant' => 'ghost', 'type' => 'reset']) ?>
        </div>
      </form>

      <section class="ds-stack">
        <div class="ds-section-header">
          <span class="ds-eyebrow">History</span>
          <h2 class="ds-section-title">Saved conversions</h2>
          <p class="ds-section-desc">Select a row to open its data</p>
        </div>

        <?php if (!$list): ?>
          <div class="ds-card ds-text-muted ds-text-center" style="padding:2rem">No conversions yet — upload a file above.</div>
        <?php else: ?>
          <div class="ds-card" style="padding:0.5rem">
            <div class="ds-table-wrap">
              <table class="ds-table">
                <thead><tr><th>Table</th><th>Format</th><th>Rows</th><th>Cols</th><th>Status</th><th class="ds-sm-hidden">Created</th><th style="text-align:right">Actions</th></tr></thead>
                <tbody>
                  <?php foreach ($list as $item): ?>
                    <tr>
                      <td><strong><?= DataStorm::esc((string) $item['table']) ?></strong></td>
                      <td><span class="ds-badge ds-badge--soft"><?= DataStorm::esc(strtoupper((string) ($item['format'] ?? '?'))) ?></span></td>
                      <td class="ds-text-muted"><?= (int) ($item['rows'] ?? 0) ?><?php if (!empty($item['inserted'])): ?> <span class="ds-text-muted">(<?= (int) $item['inserted'] ?> ins)</span><?php endif; ?></td>
                      <td class="ds-text-muted"><?= count($item['columns'] ?? []) ?></td>
                      <td>
                        <?php if (($item['status'] ?? '') === 'imported'): ?>
                          <span class="ds-badge ds-badge--success">imported</span>
                        <?php else: ?>
                          <span class="ds-badge ds-badge--warning">dry-run</span>
                        <?php endif; ?>
                      </td>
                      <td class="ds-text-muted ds-sm-hidden"><?= DataStorm::esc(date('Y-m-d H:i', strtotime((string) ($item['created_at'] ?? 'now')))) ?></td>
                      <td style="text-align:right;white-space:nowrap">
                        <a class="ds-btn ds-btn--primary ds-btn--sm" href="imports.php?view=<?= urlencode((string) $item['id']) ?>">
                          <svg class="ds-icon ds-icon--sm" aria-hidden="true"><use href="#ds-i-search"></use></svg> Select
                        </a>
                        <form method="post" style="display:inline" onsubmit="return confirm('Remove this entry from the list?')">
                          <input type="hidden" name="action" value="delete">
                          <input type="hidden" name="id" value="<?= DataStorm::esc((string) $item['id']) ?>">
                          <button class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon" type="submit" aria-label="Delete"><svg class="ds-icon" aria-hidden="true"><use href="#ds-i-trash"></use></svg></button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endif; ?>
      </section>

    <?php else: ?>
      <!-- ===================== detail / viewer ===================== -->
      <div class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-md-stack">
        <div class="ds-row ds-gap-2">
          <a class="ds-btn ds-btn--ghost ds-btn--sm" href="imports.php">← Back to list</a>
          <strong class="ds-text-lg"><?= DataStorm::esc((string) $entry['table']) ?></strong>
          <?php if (($entry['status'] ?? '') === 'imported'): ?>
            <span class="ds-badge ds-badge--success">imported</span>
          <?php else: ?>
            <span class="ds-badge ds-badge--warning">dry-run</span>
          <?php endif; ?>
          <span class="ds-badge ds-badge--soft"><?= DataStorm::esc(strtoupper((string) ($entry['format'] ?? '?'))) ?></span>
        </div>
        <div class="ds-row ds-gap-2">
          <?php if ($dbConfigured && ($entry['status'] ?? '') === 'imported'): ?>
            <a class="ds-btn ds-btn--outline ds-btn--sm" target="_blank" rel="noopener"
               href="http://127.0.0.1:8082/index.php?route=/sql&amp;db=<?= urlencode($DB['name']) ?>&amp;table=<?= urlencode((string) $entry['table']) ?>">
              <?= DataStorm::icon('external-link', ['size' => 'sm']) ?> Open in phpMyAdmin
            </a>
          <?php endif; ?>
          <a class="ds-btn ds-btn--primary ds-btn--sm" href="imports.php"><?= DataStorm::icon('plus', ['size' => 'sm']) ?> New import</a>
        </div>
      </div>

      <div class="ds-kpi-grid">
        <?= DataStorm::stat((string) ($entry['rows'] ?? 0), ['label' => 'Rows read', 'icon' => 'file']) ?>
        <?= DataStorm::stat((string) ($entry['inserted'] ?? 0), ['label' => 'Inserted', 'icon' => 'save']) ?>
        <?= DataStorm::stat((string) count($entry['columns'] ?? []), ['label' => 'Columns', 'icon' => 'folder']) ?>
        <?= DataStorm::stat(DataStorm::esc(date('H:i', strtotime((string) ($entry['created_at'] ?? 'now')))), ['label' => 'Created', 'icon' => 'clock']) ?>
      </div>

      <?php
        $headers = $liveHeaders;
        $rows = $liveRows;
        if ($headers === null) {
            $headers = array_map(static fn ($c) => $c['name'], $entry['columns'] ?? []);
            $rows = $entry['sample'] ?? [];
        }
      ?>
      <?= DataStorm::chartCard(
            'Data' . ($liveRows !== null ? ' (live · first 50)' : ' (preview)'),
            '<div class="ds-table-wrap"><table class="ds-table"><thead><tr>'
              . implode('', array_map(fn ($h) => '<th>' . DataStorm::esc((string) $h) . '</th>', $headers))
              . '</tr></thead><tbody>'
              . (count($rows) === 0
                  ? '<tr><td colspan="' . max(1, count($headers)) . '" class="ds-text-muted">No rows</td></tr>'
                  : implode('', array_map(function ($row) use ($headers, $cell) {
                      $cells = '';
                      foreach ($headers as $h) {
                          $v = is_array($row) ? ($row[$h] ?? '') : '';
                          $cells .= '<td>' . DataStorm::esc($cell($v)) . '</td>';
                      }
                      return '<tr>' . $cells . '</tr>';
                  }, $rows)))
              . '</tbody></table></div>',
            ['desc' => (string) count($rows) . ' row(s) shown']
          ) ?>

      <?= DataStorm::chartCard('Detected schema', '<div class="ds-table-wrap"><table class="ds-table"><thead><tr><th>#</th><th>Column</th><th>Type</th></tr></thead><tbody>'
            . implode('', array_map(fn ($c) => '<tr><td>' . ((int) ($c['position'] ?? 0) + 1) . '</td><td>' . DataStorm::esc((string) $c['name']) . '</td><td><span class="ds-badge ds-badge--soft">' . DataStorm::esc($c['type'] === 'VARCHAR' ? 'VARCHAR(' . $c['length'] . ')' : (string) $c['type']) . '</span></td></tr>', $entry['columns'] ?? []))
            . '</tbody></table></div>') ?>

      <?= DataStorm::chartCard('Generated DDL', '<pre>' . DataStorm::esc((string) ($entry['ddl'] ?? '')) . '</pre>', ['desc' => 'CREATE TABLE (MySQL)']) ?>
    <?php endif; ?>

    <footer class="ds-text-muted ds-text-sm ds-text-center">
      Flat · borderless · no shadows — <strong>DataStorm</strong> import workspace
    </footer>
  </main>
</body>
</html>
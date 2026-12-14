<?php
/**
 * LIB-DataStorm · CSV → MySQL web importer
 *
 * A small, self-contained tool. Configure a database through environment
 * variables; without them it runs in safe dry-run mode (analyse + preview only).
 *
 *   DB_HOST=127.0.0.1 DB_PORT=3306 DB_USER=root DB_PASS=secret DB_NAME=app \
 *       php -S localhost:8080
 *   open  http://localhost:8080/php/csv-import.php
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/CsvToMysql.php';

DataStorm::$base = '../';

$DB = [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') ?: '',
    'name' => getenv('DB_NAME') ?: '',
];
$dbConfigured = $DB['name'] !== '';

$result = null;
$error = null;
$forcedDryRun = false;

function validIdentifier($s) {
    return (bool) preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $s);
}

if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET')) === 'POST') {
    $table = trim((string) ((isset($_POST['table']) ? $_POST['table'] : '')));
    $mode = (string) ((isset($_POST['mode']) ? $_POST['mode'] : 'create'));
    $delimiter = (string) ((isset($_POST['delimiter']) ? $_POST['delimiter'] : 'auto'));
    $pk = (string) ((isset($_POST['pk']) ? $_POST['pk'] : 'id'));
    $dryRun = !empty($_POST['dry_run']);
    $useExample = !empty($_POST['use_example']);
    $hasUpload = isset($_FILES['csv']) && ((isset($_FILES['csv']['error']) ? $_FILES['csv']['error'] : UPLOAD_ERR_NO_FILE)) === UPLOAD_ERR_OK;

    $csvPath = null;
    $format = 'auto';
    if ($useExample) {
        $csvPath = __DIR__ . '/../examples/people.csv';
        $format = 'csv';
    } elseif ($hasUpload) {
        $csvPath = (string) $_FILES['csv']['tmp_name'];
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

    if (!validIdentifier($table)) {
        $error = 'Invalid table name (use letters, digits and underscore).';
    } elseif ($csvPath === null) {
        $error = 'Upload a CSV file or click "Use example".';
    } else {
        if (!$dbConfigured) {
            $dryRun = true;
            $forcedDryRun = true;
        }
        $options = [
            'table'      => $table,
            'ifExists'   => call_user_func(function ($__mv) {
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
            'format'     => $format,
            'delimiter'  => $delimiter,
            'primaryKey' => $pk === 'none' ? null : $pk,
            'addTimestamps' => !empty($_POST['timestamps']),
            'dryRun'     => $dryRun,
        ];
        $pdo = null;
        try {
            if (!$dryRun) {
                $dsn = "mysql:host={$DB['host']};port={$DB['port']};dbname={$DB['name']};charset=utf8mb4";
                $pdo = new PDO($dsn, $DB['user'], $DB['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            }
            $result = (new CsvToMysql($pdo, $options))->import($csvPath);
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

/* --------------------------------------------------------------- render */
$typeLabel = static function (array $c) {
    return $c['type'] === 'VARCHAR' ? "VARCHAR({$c['length']})" : $c['type'];
};
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
  <?= DataStorm::head('CSV → MySQL · DataStorm', ['css' => 'dist/datastorm.css']) ?>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <main class="ds-container ds-stack" style="max-width:900px;padding-block:2rem 4rem;gap:1.5rem">

    <header class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-md-stack">
      <div class="ds-row ds-gap-2">
        <strong class="ds-text-xl">CSV → MySQL</strong>
        <span class="ds-badge ds-badge--soft">DataStorm</span>
      </div>
      <div class="ds-row ds-gap-2">
        <?= $dbConfigured
              ? DataStorm::badge('DB: ' . $DB['name'], ['variant' => 'success'])
              : DataStorm::badge('No DB — dry run', ['variant' => 'warning']) ?>
        <?= DataStorm::button('', [
              'variant' => 'ghost', 'size' => 'icon', 'class' => 'ds-theme-toggle',
              'icon' => DataStorm::icon('sun', ['class' => 'ds-icon-sun']) . DataStorm::icon('moon', ['class' => 'ds-icon-moon']),
              'attrs' => ['data-ds-toggle' => 'theme', 'aria-label' => 'Toggle theme'],
            ]) ?>
      </div>
    </header>

    <?php if ($error !== null): ?>
      <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'title' => 'Error', 'icon' => DataStorm::icon('x-circle', ['size' => 'lg'])]) ?>
    <?php elseif ($forcedDryRun): ?>
      <?= DataStorm::alert('No database configured (set DB_HOST/DB_USER/DB_PASS/DB_NAME). Analysed in dry-run mode.', ['variant' => 'info', 'title' => 'Dry run', 'icon' => DataStorm::icon('info', ['size' => 'lg'])]) ?>
    <?php endif; ?>

    <!-- form -->
    <form method="post" enctype="multipart/form-data" class="ds-card ds-stack">
      <div class="ds-grid ds-grid-cols-2" style="gap:1rem">
        <div class="ds-field">
          <label class="ds-label" for="table">Table name</label>
          <input class="ds-input" id="table" name="table" placeholder="people" value="<?= DataStorm::esc((isset($_POST['table']) ? $_POST['table'] : 'people')) ?>" required>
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
          <label class="ds-label" for="delimiter">Delimiter</label>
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
        <?= DataStorm::button('Analyse / Import', ['variant' => 'primary', 'type' => 'submit', 'icon' => DataStorm::icon('upload', ['size' => 'sm'])]) ?>
        <?= DataStorm::button('Reset', ['variant' => 'ghost', 'type' => 'reset']) ?>
      </div>
    </form>

    <?php if ($result !== null): ?>
      <?= DataStorm::alert(
            ($result['dryRun'] ? 'Dry run complete — database unchanged.' : "Imported {$result['rowsInserted']} row(s) in {$result['duration']}s."),
            ['variant' => $result['dryRun'] ? 'info' : 'success', 'title' => $result['dryRun'] ? 'Preview' : 'Success', 'icon' => DataStorm::icon($result['dryRun'] ? 'info' : 'check-circle', ['size' => 'lg'])]
          ) ?>

      <div class="ds-kpi-grid">
        <?= DataStorm::stat((string) $result['rowsRead'], ['label' => 'Rows read', 'icon' => 'file']) ?>
        <?= DataStorm::stat((string) $result['rowsInserted'], ['label' => 'Inserted', 'icon' => 'save']) ?>
        <?= DataStorm::stat((string) $result['rowsSkipped'], ['label' => 'Skipped', 'icon' => 'minus']) ?>
        <?= DataStorm::stat((string) count($result['columns']), ['label' => 'Columns', 'icon' => 'folder']) ?>
      </div>

      <?= DataStorm::chartCard('Detected schema', '<div class="ds-table-wrap"><table class="ds-table"><thead><tr><th>#</th><th>Column</th><th>Type</th></tr></thead><tbody>'
            . implode('', array_map(function ($c) use ($typeLabel) { return '<tr><td>' . ((int) $c['position'] + 1) . '</td><td>' . DataStorm::esc($c['name']) . '</td><td><span class="ds-badge ds-badge--soft">' . DataStorm::esc($typeLabel($c)) . '</span></td></tr>'; }, $result['columns']))
            . '</tbody></table></div>', ['desc' => $result['delimiter'] === "\t" ? 'delimiter: tab' : 'delimiter: ' . $result['delimiter']]) ?>

      <?= DataStorm::chartCard('Generated DDL', '<pre>' . DataStorm::esc($result['ddl']) . '</pre>', ['desc' => 'CREATE TABLE (MySQL)']) ?>
    <?php endif; ?>

    <footer class="ds-text-muted ds-text-sm ds-text-center">
      Flat · borderless · no shadows — helped by <strong>DataStorm</strong>
    </footer>
  </main>
</body>
</html>

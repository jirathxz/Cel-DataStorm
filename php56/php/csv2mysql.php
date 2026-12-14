<?php
/**
 * LIB-DataStorm · CSV → MySQL CLI
 *
 * Examples:
 *   # dry-run: only analyse + print DDL (no database needed)
 *   php csv2mysql.php --file=data.csv --table=people --dry-run
 *
 *   # import (connection from flags or env DB_*)
 *   php csv2mysql.php --file=data.csv --table=people --mode=drop \
 *       --host=127.0.0.1 --user=root --pass=secret --db=app
 *
 *   DB_HOST=127.0.0.1 DB_USER=root DB_PASS=secret DB_NAME=app \
 *       php csv2mysql.php --file=data.csv --table=people
 *
 * Options:
 *   --file=PATH        CSV file to import (required)
 *   --table=NAME       destination table (required)
 *   --mode=MODE        create|drop|truncate|append   (default: create)
 *   --format=FMT       auto (default) or csv|tsv|xlsx|ods|json
 *   --delimiter=D      auto (default) or a single char: , ; | or \t
 *   --pk=COL           primary key: 'id' (auto), a column name, or 'none'
 *   --batch=N          rows per INSERT batch (default 500)
 *   --max-rows=N       only import first N data rows (0 = all)
 *   --no-header        treat the first row as data
 *   --timestamps       add created_at / updated_at columns
 *   --dry-run          analyse only, do not touch the database
 *   --host --port --user --pass --db   MySQL connection (env DB_* fallback)
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/CsvToMysql.php';

function usage() {
    $self = basename((isset($_SERVER['argv'][0]) ? $_SERVER['argv'][0] : 'csv2mysql.php'));
    $txt = <<<TXT
CSV → MySQL importer

Usage: php {$self} --file=data.csv --table=people [options]

  --file=PATH        CSV file (required)
  --table=NAME       destination table (required)
  --mode=MODE        create|drop|truncate|append (default: create)
  --format=FMT       auto (default) or csv|tsv|xlsx|ods|json
  --delimiter=D      auto (default) or one of , ; | or \\t
  --pk=COL           id (auto), a column name, or none (default: id)
  --batch=N          rows per INSERT batch (default 500)
  --max-rows=N       limit data rows (0 = all)
  --sheet=NAME|N|all worksheet to read from .xlsx (default: first sheet;
                     all = import every sheet into its own table)
  --no-header        first row is data, not header
  --timestamps       add created_at / updated_at
  --dry-run          analyse + print DDL only

  --host=H  --port=P  --user=U  --pass=P  --db=NAME
  (or env DB_HOST / DB_PORT / DB_USER / DB_PASS / DB_NAME)

TXT;
    fwrite(STDOUT, $txt);
    fwrite(STDOUT, "\n");
}

/** @return array<string,mixed> */
function parseArgs(array $argv) {
    $args = [];
    $n = count($argv);
    for ($i = 1; $i < $n; $i++) {
        $a = $argv[$i];
        if ($a === '-h' || $a === '--help') {
            usage();
            exit(0);
        }
        if (strpos($a, '--') !== 0) {
            continue;
        }
        $a = substr($a, 2);
        if (strpos($a, '=') !== false) {
            list($k, $v) = explode('=', $a, 2);
        } else {
            $k = $a;
            $v = true;
            if (isset($argv[$i + 1]) && strpos($argv[$i + 1], '--') !== 0) {
                $v = $argv[++$i];
            }
        }
        $args[$k] = $v;
    }
    return $args;
}

function env($key, $default = null) {
    $v = getenv($key);
    return $v === false ? $default : $v;
}

$args = parseArgs((isset($_SERVER['argv']) ? $_SERVER['argv'] : []));
$file = (isset($args['file']) ? $args['file'] : null);
$table = (isset($args['table']) ? $args['table'] : null);

if (!$file || !$table) {
    usage();
    fwrite(STDERR, "Error: --file and --table are required.\n");
    exit(1);
}

$mode = strtolower((string) ((isset($args['mode']) ? $args['mode'] : 'create')));
$ifExists = call_user_func(function ($__mv) {
            switch ($__mv) {
                case 'drop':
                    return 'drop';
                case 'truncate':
                    return 'truncate';
                case 'append':
                    return 'append';
                case 'create':
                case '':
                    return 'fail';
                default: return 'fail';
            }
            return null;
        }, $mode);

$delimiter = (isset($args['delimiter']) ? $args['delimiter'] : 'auto');
if ($delimiter === '\\t' || $delimiter === 'tab') {
    $delimiter = "\t";
}

$options = [
    'table'      => (string) $table,
    'ifExists'   => $ifExists,
    'format'     => (string) ((isset($args['format']) ? $args['format'] : 'auto')),
    'delimiter'  => $delimiter,
    'hasHeader'  => !isset($args['no-header']),
    'batchSize'  => (int) ((isset($args['batch']) ? $args['batch'] : 500)),
    'maxRows'    => (int) ((isset($args['max-rows']) ? $args['max-rows'] : 0)),
    'sheet'      => isset($args['sheet']) && $args['sheet'] !== '' ? $args['sheet'] : null,
    'addTimestamps' => isset($args['timestamps']),
    'primaryKey' => isset($args['pk']) && $args['pk'] !== '' ? (string) $args['pk'] : 'id',
    'dryRun'     => isset($args['dry-run']),
];
if (isset($args['pk']) && $args['pk'] === 'none') {
    $options['primaryKey'] = null;
}

$host = (isset($args['host']) ? $args['host'] : env('DB_HOST', '127.0.0.1'));
$port = (isset($args['port']) ? $args['port'] : env('DB_PORT', '3306'));
$user = (isset($args['user']) ? $args['user'] : env('DB_USER', 'root'));
$pass = (isset($args['pass']) ? $args['pass'] : env('DB_PASS', ''));
$db   = (isset($args['db']) ? $args['db'] : (isset($args['database']) ? $args['database'] : env('DB_NAME')));

$pdo = null;
if (!$options['dryRun'] && $db) {
    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
        $pdo = new PDO($dsn, (string) $user, (string) $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } catch (Exception $e) {
        fwrite(STDERR, "DB connection failed: {$e->getMessage()}\n");
        exit(2);
    }
} elseif (!$options['dryRun']) {
    fwrite(STDOUT, "No database configured — running in dry-run mode.\n\n");
    $options['dryRun'] = true;
}

try {
    $importer = new CsvToMysql($pdo, $options);
    $result = $importer->import((string) $file);
} catch (Exception $e) {
    fwrite(STDERR, "Error: {$e->getMessage()}\n");
    exit(3);
}

/* ---------------------------------------------------------------- report */
$plain = ['INT' => 'INT', 'BIGINT' => 'BIGINT', 'DECIMAL' => 'DECIMAL', 'DOUBLE' => 'DOUBLE', 'BOOLEAN' => 'TINYINT(1)', 'DATE' => 'DATE', 'DATETIME' => 'DATETIME', 'TIME' => 'TIME', 'TEXT' => 'TEXT', 'VARCHAR' => 'VARCHAR'];

/** Print one table's summary. @param array<string,mixed> $r */
$printResult = static function (array $r, $verbose = true) use ($plain) {
    $delimiter = (isset($r['delimiter']) ? $r['delimiter'] : null);
    $delimiter = $delimiter === null ? '-' : ($delimiter === "\t" ? '\\t' : $delimiter);
    $sheet = (isset($r['sheet']) ? $r['sheet'] : null);
    fwrite(STDOUT, "Table:     {$r['table']}" . ($sheet !== null ? "  (sheet: {$sheet})" : '') . "\n");
    fwrite(STDOUT, "Delimiter: {$delimiter}\n");
    fwrite(STDOUT, "Encoding:  {$r['encoding']}\n");
    fwrite(STDOUT, "Rows read: {$r['rowsRead']}\n");

    // xlsx formula layer: how many formula cells were seen, how many PHP
    // re-computed, and how the results compared with Excel's cached values.
    $stats = (isset($r['formulaStats']) ? $r['formulaStats'] : null);
    if (is_array($stats) && ((isset($stats['total']) ? $stats['total'] : 0)) > 0) {
        $bits = [
            (int) $stats['total'] . ' formula cell(s)',
            (int) $stats['matched'] . ' verified against Excel',
        ];
        if (!empty($stats['filled'])) {
            $bits[] = (int) $stats['filled'] . ' computed from the formula';
        }
        if (!empty($stats['unsupported'])) {
            $bits[] = (int) $stats['unsupported'] . ' unsupported (Excel value kept)';
        }
        if (!empty($stats['mismatched'])) {
            $bits[] = (int) $stats['mismatched'] . ' differ from Excel';
        }
        if (!empty($stats['failed'])) {
            $bits[] = (int) $stats['failed'] . ' unresolved';
        }
        fwrite(STDOUT, 'Formulas:  ' . implode(' · ', $bits) . "\n");
    }

    fwrite(STDOUT, "\n");

    if (!$verbose) {
        return;
    }

    fwrite(STDOUT, "Columns:\n");
    foreach ($r['columns'] as $c) {
        $type = $c['type'] === 'VARCHAR' ? 'VARCHAR(' . $c['length'] . ')' : ((isset($plain[$c['type']]) ? $plain[$c['type']] : $c['type']));
        fwrite(STDOUT, sprintf("  %-24s %s\n", $c['name'], $type));
    }

    fwrite(STDOUT, "\nDDL:\n{$r['ddl']}\n");
};

if (!empty($result['multi'])) {
    fwrite(STDOUT, "Workbook: " . count($result['sheets']) . " sheet(s)\n\n");
    foreach ($result['results'] as $r) {
        $printResult($r);
        if ($r['dryRun']) {
            fwrite(STDOUT, "(dry run — database unchanged)\n");
        } else {
            fwrite(STDOUT, sprintf(
                "Inserted: %d   Skipped: %d   Time: %.2fs\n",
                $r['rowsInserted'],
                $r['rowsSkipped'],
                $r['duration']
            ));
        }
        fwrite(STDOUT, str_repeat('-', 60) . "\n");
    }
    exit(0);
}

$printResult($result);

if ($result['dryRun']) {
    fwrite(STDOUT, "\n(dry run — database unchanged)\n");
} else {
    fwrite(STDOUT, sprintf(
        "\nInserted: %d   Skipped: %d   Time: %.2fs\n",
        $result['rowsInserted'],
        $result['rowsSkipped'],
        $result['duration']
    ));
}
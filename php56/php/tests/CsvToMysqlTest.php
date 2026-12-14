<?php
/**
 * LIB-DataStorm · CSV→MySQL test suite (no PHPUnit; plain assertions).
 * Run:  php php/tests/CsvToMysqlTest.php
 */
require_once __DIR__ . '/../compat56.php';

require __DIR__ . '/../CsvToMysql.php';

$PASS = 0;
$FAIL = 0;

function ok($name, $cond) {
    global $PASS, $FAIL;
    echo ($cond ? "[ ok ] " : "[FAIL] ") . $name . "\n";
    $cond ? $PASS++ : $FAIL++;
}
function eq($name, $got, $want) {
    $cond = $got === $want;
    global $PASS, $FAIL;
    echo ($cond ? "[ ok ] " : "[FAIL] ") . $name
        . ($cond ? '' : '  (got ' . var_export($got, true) . ' want ' . var_export($want, true) . ')') . "\n";
    $cond ? $PASS++ : $FAIL++;
}

$csvPath = __DIR__ . '/../../examples/people.csv';

/* temp CSV WITHOUT an id column (so a synthetic auto-increment id is added) */
$noId = tempnam(sys_get_temp_dir(), 'ds') . '.csv';
file_put_contents($noId, "Name,Score\nAda,10\nAlan,20\n");

$readFile = static function (CsvToMysql $imp, $path) {
    $r = new ReflectionMethod(CsvToMysql::class, 'readFile');
    return $r->invoke($imp, $path);
};

/* -------------------------------------------------------- parse + headers */
$imp = new CsvToMysql(null, ['table' => 'people']);
list($headers, $rows, $meta) = $readFile($imp, $csvPath);

eq('headers normalized (Full Name -> full_name)', $headers[1], 'full_name');
eq('header count', count($headers), 8);
eq('data row count', count($rows), 4);
eq('delimiter detected', $meta['delimiter'], ',');
eq('encoding detected', $meta['encoding'], 'UTF-8');
eq('quoted comma field preserved', $rows[0][7], 'Mathematician, first programmer');
ok('multiline quoted field preserved', strpos($rows[3][7], "\n") !== false);

/* ---------------------------------------------------- delimiter + headers */
$semi = (new CsvToMysql(null, ['table' => 't']))->parseString("a;b;c\n1;2;3\n");
eq('semicolon delimiter', $semi[2]['delimiter'], ';');
eq('semicolon columns', count($semi[0]), 3);

$tab = (new CsvToMysql(null, ['table' => 't']))->parseString("a\tb\n1\t2\n");
eq('tab delimiter', $tab[2]['delimiter'], "\t");

$dup = (new CsvToMysql(null, ['table' => 't']))->parseString("Name,Name,1col\nA,B,C\n");
eq('duplicate header deduped', $dup[0][1], 'name_2');
eq('digit-leading header prefixed', $dup[0][2], 'c_1col');

$noHeader = (new CsvToMysql(null, ['table' => 't', 'hasHeader' => false]))->parseString("1,2\n3,4\n");
eq('no-header generates column names', $noHeader[0][0], 'column_1');
eq('no-header keeps all rows', count($noHeader[1]), 2);

/* --------------------------------------------------------- type detection */
$detect = function (array $v) { return (new CsvToMysql(null, ['table' => 't']))->detectColumnType($v); };
eq('int', $detect(['1', '2', '3'])['type'], 'INT');
eq('bigint', $detect(['99999999999'])['type'], 'BIGINT');
eq('decimal', $detect(['1.5', '2.25'])['type'], 'DECIMAL');
eq('boolean words', $detect(['true', 'false', 'yes'])['type'], 'BOOLEAN');
eq('date', $detect(['2024-01-15', '2023-06-22'])['type'], 'DATE');
eq('datetime', $detect(['2024-01-15 10:30:00'])['type'], 'DATETIME');
eq('time', $detect(['10:30', '11:45:00'])['type'], 'TIME');
eq('varchar length', $detect(['hello', 'world!'])['length'], 6);
eq('text when long', $detect([str_repeat('x', 300)])['type'], 'TEXT');
eq('empty column -> varchar255', $detect(['', ''])['length'], 255);

/* ------------------------------------------------------------------ DDL */
$p = (new CsvToMysql(null, ['table' => 'people', 'primaryKey' => 'id']))->preview($csvPath);
ok('mysql DDL has ENGINE=InnoDB', strpos($p['ddl'], 'ENGINE=InnoDB') !== false);
ok('mysql DDL quotes identifiers', strpos($p['ddl'], '`full_name`') !== false);
ok('mysql DDL typed columns', strpos($p['ddl'], '`age` INT') !== false && strpos($p['ddl'], '`balance` DECIMAL(18,6)') !== false);
ok('mysql DDL boolean -> TINYINT(1)', strpos($p['ddl'], '`is_active` TINYINT(1)') !== false);
ok('mysql DDL date column', strpos($p['ddl'], '`signup_date` DATE') !== false);
ok('existing id column becomes PK (no auto-increment)', strpos($p['ddl'], 'AUTO_INCREMENT') === false && strpos($p['ddl'], 'PRIMARY KEY (`id`)') !== false);

$noIdDdl = (new CsvToMysql(null, ['table' => 't']))->preview($noId)['ddl'];
ok('mysql DDL adds AUTO_INCREMENT for synthetic id', strpos($noIdDdl, 'id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT') !== false);
ok('mysql auto-increment id is a PRIMARY KEY', strpos($noIdDdl, 'PRIMARY KEY (`id`)') !== false);

$sqliteDdl = (new CsvToMysql(null, ['dialect' => 'sqlite', 'table' => 't']))->preview($noId)['ddl'];
ok('sqlite DDL uses INTEGER PRIMARY KEY AUTOINCREMENT', strpos($sqliteDdl, 'INTEGER PRIMARY KEY AUTOINCREMENT') !== false);
ok('sqlite DDL double-quotes identifiers', strpos($sqliteDdl, '"name"') !== false);

/* ------------------------------------------------------- real import (sqlite) */
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$res = (new CsvToMysql($pdo, ['dialect' => 'sqlite', 'table' => 'people', 'primaryKey' => 'id']))->import($csvPath);
eq('import rowsInserted', $res['rowsInserted'], 4);
eq('import rowsRead', $res['rowsRead'], 4);
eq('db row count', (int) $pdo->query('SELECT COUNT(*) FROM people')->fetchColumn(), 4);

$ada = $pdo->query('SELECT full_name, age, balance, signup_date, is_active FROM people WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
eq('inserted text', $ada['full_name'], 'Ada Lovelace');
eq('inserted int', (int) $ada['age'], 36);
eq('inserted decimal', (float) $ada['balance'], 1200.50);
eq('inserted date', $ada['signup_date'], '2024-01-15');
eq('inserted bool = 1', (int) $ada['is_active'], 1);
eq('empty value -> NULL', $pdo->query('SELECT age FROM people WHERE id = 3')->fetchColumn(), null);
ok('multiline note stored', strpos((string) $pdo->query('SELECT notes FROM people WHERE id = 4')->fetchColumn(), "\n") !== false);

/* -------------------------------------------------------- ifExists modes */
$pdo2 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$opts = ['dialect' => 'sqlite', 'table' => 'scores', 'primaryKey' => 'id'];
(new CsvToMysql($pdo2, $opts))->import($noId);
eq('synthetic-id import count', (int) $pdo2->query('SELECT COUNT(*) FROM scores')->fetchColumn(), 2);
(new CsvToMysql($pdo2, $opts + ['ifExists' => 'append']))->import($noId);
eq('append adds rows', (int) $pdo2->query('SELECT COUNT(*) FROM scores')->fetchColumn(), 4);
(new CsvToMysql($pdo2, $opts + ['ifExists' => 'truncate']))->import($noId);
eq('truncate resets to CSV rows', (int) $pdo2->query('SELECT COUNT(*) FROM scores')->fetchColumn(), 2);

$failThrew = false;
try {
    (new CsvToMysql($pdo2, $opts + ['ifExists' => 'fail']))->import($noId);
} catch (Exception $e) {
    $failThrew = true;
}
ok('ifExists=fail throws when table exists', $failThrew);

/* --------------------------------------------- xlsx / ods / json / tsv */
$ex = __DIR__ . '/../../examples';

$xlsxPath = $ex . '/people.xlsx';
$xp = (new CsvToMysql(null, ['table' => 'people']))->preview($xlsxPath);
eq('xlsx format detected', $xp['format'], 'xlsx');
eq('xlsx headers', $xp['headers'], ['name', 'age', 'joined', 'active']);
eq('xlsx rows', $xp['rowsRead'], 2);
eq('xlsx age INT', $xp['columns'][1]['type'], 'INT');
eq('xlsx date decoded to DATE', $xp['columns'][2]['type'], 'DATE');
ok('xlsx date value is Y-m-d', preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $xp['sample'][0][2]) === 1);
eq('xlsx boolean decoded', $xp['sample'][0][3], 'TRUE');

$odsPath = $ex . '/people.ods';
$op = (new CsvToMysql(null, ['table' => 'people']))->preview($odsPath);
eq('ods format detected', $op['format'], 'ods');
eq('ods headers', $op['headers'], ['name', 'age']);
eq('ods rows', $op['rowsRead'], 2);
eq('ods numeric INT', $op['columns'][1]['type'], 'INT');

$jsonPath = $ex . '/people.json';
$jp = (new CsvToMysql(null, ['table' => 'people']))->preview($jsonPath);
eq('json format detected', $jp['format'], 'json');
eq('json rows', $jp['rowsRead'], 3);
ok('json object keys become headers', in_array('balance', $jp['headers'], true));
eq('json null age handled', $jp['sample'][2][1], '');

$tsvPath = tempnam(sys_get_temp_dir(), 'ds') . '.tsv';
file_put_contents($tsvPath, "a\tb\n1\t2\n");
$tp = (new CsvToMysql(null, ['table' => 't']))->preview($tsvPath);
eq('tsv headers', $tp['headers'], ['a', 'b']);
eq('tsv rows', $tp['rowsRead'], 1);
@unlink($tsvPath);

$pdo3 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$xres = (new CsvToMysql($pdo3, ['dialect' => 'sqlite', 'table' => 'people']))->import($xlsxPath);
eq('xlsx import rows', $xres['rowsInserted'], 2);
$xrow = $pdo3->query('SELECT name, age, joined, active FROM people ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
eq('xlsx import name', $xrow['name'], 'Ada Lovelace');
eq('xlsx import age', (int) $xrow['age'], 36);
ok('xlsx import date', preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $xrow['joined']) === 1);
eq('xlsx import boolean', (int) $xrow['active'], 1);

/* pk = none */
$ddlNoPk = (new CsvToMysql(null, ['table' => 'x', 'primaryKey' => null]))->preview($csvPath)['ddl'];
ok('pk=none omits PRIMARY KEY', strpos($ddlNoPk, 'PRIMARY KEY') === false);

/* blank rows are skipped without breaking the placeholder/param count (HY093) */
$blankPath = tempnam(sys_get_temp_dir(), 'ds') . '.csv';
file_put_contents($blankPath, "id,name\n1,Ada\n,\n2,Alan\n");
$pdo4 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$bres = (new CsvToMysql($pdo4, ['dialect' => 'sqlite', 'table' => 'people']))->import($blankPath);
eq('blank row import rows', $bres['rowsInserted'], 2);
eq('blank row skipped count', $bres['rowsSkipped'], 1);
eq('blank row table count', (int) $pdo4->query('SELECT COUNT(*) FROM people')->fetchColumn(), 2);
@unlink($blankPath);

/* spreadsheet title row above the real (Thai) header row */
$titlePath = tempnam(sys_get_temp_dir(), 'ds') . '.csv';
file_put_contents($titlePath, "2569,,,\n,,,\nรายการสถิติที่ให้บริการ/เดือน,มกราคม,กุมภาพันธ์\nบริการ A,10,20\n");
$tp = (new CsvToMysql(null, ['table' => 'stats']))->preview($titlePath);
eq('title row skipped, thai header kept', $tp['headers'][0], 'รายการสถิติที่ให้บริการ_เดือน');
eq('thai header month', $tp['headers'][1], 'มกราคม');
eq('title row not imported as data', $tp['rowsRead'], 1);
eq('original label preserved', $tp['columns'][0]['label'], 'รายการสถิติที่ให้บริการ/เดือน');
@unlink($titlePath);

/* ------------------------------------------- multi-sheet workbooks (xlsx) */
$statsPath = $ex . '/stats.xlsx';
$sheetsProbe = new CsvToMysql(null, ['table' => 'stats']);
eq('workbook sheet list', $sheetsProbe->sheets($statsPath), ['ประจำปี 2569', 'ประจำปี 2568']);
eq('csv has no sheets', $sheetsProbe->sheets($csvPath), []);
eq('ods has no sheets (single table)', $sheetsProbe->sheets($odsPath), []);

$sp = $sheetsProbe->preview($statsPath);
eq('default sheet is the first', $sp['sheet'], 'ประจำปี 2569');
eq('merged title row skipped, real header kept', $sp['headers'][0], 'รายการสถิติที่ให้บริการ_เดือน');
eq('merged month header kept', $sp['headers'][1], 'มกราคม');
eq('merged range expanded across all 12 months', $sp['headers'][12], 'ธันวาคม');
eq('vertical merge fills the header cell', $sp['headers'][13], 'ผลรวมการใช้บริการตลอดปี_2569');
eq('style-only rows below the data are ignored', $sp['rowsRead'], 3);
eq('header count after dropping empty spacer columns', count($sp['headers']), 16);

$byName = (new CsvToMysql(null, ['table' => 'stats', 'sheet' => 'ประจำปี 2568']))->preview($statsPath);
eq('sheet picked by name', $byName['sheet'], 'ประจำปี 2568');
eq('sheet by name rows', $byName['rowsRead'], 2);
eq('sheet by name header', $byName['headers'][0], 'รายการสถิติ');

$byIndex = (new CsvToMysql(null, ['table' => 'stats', 'sheet' => 2]))->preview($statsPath);
eq('sheet picked by 1-based index', $byIndex['sheet'], 'ประจำปี 2568');

$unknownSheet = false;
try {
    (new CsvToMysql(null, ['table' => 'stats', 'sheet' => 'nope']))->preview($statsPath);
} catch (RuntimeException $e) {
    $unknownSheet = true;
}
ok('unknown sheet name throws', $unknownSheet);

$pdo5 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$multi = (new CsvToMysql($pdo5, ['dialect' => 'sqlite', 'table' => 'stats', 'sheet' => 'all']))->import($statsPath);
ok('sheet=all returns a multi result', !empty($multi['multi']));
eq('one table per sheet', count($multi['results']), 2);
eq('table names keep the sheet year', array_column($multi['results'], 'table'), ['stats_2569', 'stats_2568']);
eq('sheet 1 rows inserted', $multi['results'][0]['rowsInserted'], 3);
eq('sheet 2 rows inserted', $multi['results'][1]['rowsInserted'], 2);
eq('first sheet table populated', (int) $pdo5->query('SELECT COUNT(*) FROM stats_2569')->fetchColumn(), 3);
eq('second sheet table populated', (int) $pdo5->query('SELECT COUNT(*) FROM stats_2568')->fetchColumn(), 2);
$merged = $pdo5->query('SELECT "มกราคม" AS m FROM stats_2569 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
eq('value under a merged header imported', (int) $merged['m'], 1);

$pdo6 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$one = (new CsvToMysql($pdo6, ['dialect' => 'sqlite', 'table' => 'y2568', 'sheet' => 2]))->import($statsPath);
eq('single sheet import rows', $one['rowsInserted'], 2);
eq('single sheet import table', $one['table'], 'y2568');
eq('single sheet import reports the sheet', $one['sheet'], 'ประจำปี 2568');

/* ------------------------------------------------ xlsx formulas (SUM layer) */
$fxPath = $ex . '/formulas.xlsx';
$fx = (new CsvToMysql(null, ['table' => 'report', 'sheet' => 'รายงาน']))->preview($fxPath);
$fs = $fx['formulaStats'];
ok('formula layer reports cells', is_array($fs) && $fs['total'] === 12);
eq('formula cells computed', $fs['computed'], 11);
eq('formula values verified against excel', $fs['matched'], 3);
eq('formula cells filled without a cached value', $fs['filled'], 7);
eq('unsupported function reported', $fs['unsupported'], 1);
eq('no formula evaluation failures', $fs['failed'], 0);
eq('stale cached value reported as a disagreement', $fs['mismatched'], 1);
eq('disagreement names the cell', $fs['mismatches'][0], ['ref' => 'G2', 'excel' => '999', 'php' => '12']);
eq('cross-sheet SUM computed', $fx['sample'][0][4], '60');
eq('shared formula child computed', $fx['sample'][1][3], '12');
eq('shared formula running total', $fx['sample'][2][3], '21');
eq('plain arithmetic formula computed', $fx['sample'][1][2], '14');
eq('lowercase formula computed', $fx['sample'][2][2], '18');
eq('SUM of computed cells', $fx['sample'][3][3], '38');
eq('formula-only row survives', $fx['rowsRead'], 5);
eq('formula-only row keeps its value', $fx['sample'][4][5], '21');
eq('excel cached value kept for unsupported function', $fx['sample'][0][5], '3');
eq('formula text carried into the view', $fx['formulas'][1][3], '=SUM($B$2:B3)');
eq('absolute refs preserved in carried formula', $fx['formulas'][0][3], '=SUM($B$2:B2)');
$fxRecords = [];
foreach ($fx['formulaRecords'] as $record) {
    $fxRecords[$record['ref']] = $record;
}
eq('formula records list cell refs', array_keys($fxRecords) === ['C2', 'D2', 'E2', 'F2', 'G2', 'C3', 'D3', 'C4', 'D4', 'C5', 'D5', 'F6'], true);
eq('computed cell marked as php-sourced', $fxRecords['E2']['source'], 'php');
eq('computed cell keeps its formula text', $fxRecords['E2']['formula'], "=SUM('ฐานข้อมูล'!B2:B4)");
eq('excel-cached cell marked as excel-sourced', $fxRecords['C2']['source'], 'excel');
eq('unsupported cell is flagged', $fxRecords['F2']['error'], 'unsupported');
eq('disagreeing cell is flagged', $fxRecords['G2']['error'], 'differs');
eq('disagreeing cell keeps excel value', $fxRecords['G2']['source'], 'excel');
eq('disagreeing cell reports both values', [$fxRecords['G2']['excel'], $fxRecords['G2']['php']], ['999', '12']);
eq('formula text carried for the disagreeing cell', $fx['formulas'][0][6], '=SUM(B2:B3)');
// The grid translates refs with these: table row 0 came from worksheet row 2,
// and no column was dropped, so a formula's column stays its own index.
eq('formula layer reports the worksheet row its first row came from', $fx['formulaRowBase'], 2);
eq('formula layer reports the column remap (null when nothing moved)', $fx['formulaColMap'], null);
// A formula that reads another worksheet can only run where it ends up if the
// cells it reads travel too, so the import carries exactly those.
$fxSheets = $fx['formulaSheets'];
eq('the worksheet the cross-sheet formula reads is carried', array_keys((isset($fxSheets) ? $fxSheets : [])), ['ฐานข้อมูล']);
eq('only the referenced cells of that worksheet are carried', $fxSheets['ฐานข้อมูล'], ['B2' => '10', 'B3' => '20', 'B4' => '30']);

$pdo7 = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fxImport = (new CsvToMysql($pdo7, ['dialect' => 'sqlite', 'table' => 'report', 'sheet' => 'รายงาน']))->import($fxPath);
eq('formula workbook imports every row', $fxImport['rowsInserted'], 5);
$dbFormula = $pdo7->query("SELECT \"สะสม\" FROM report WHERE \"เดือน\" = 'ก.พ.'")->fetchColumn();
eq('computed formula value reaches the database', (int) $dbFormula, 12);
$dbCross = $pdo7->query("SELECT \"ข้ามชีต\" FROM report WHERE \"เดือน\" = 'ม.ค.'")->fetchColumn();
eq('cross-sheet formula value reaches the database', (int) $dbCross, 60);
$dbStale = $pdo7->query("SELECT \"ตรวจสอบ\" FROM report WHERE \"เดือน\" = 'ม.ค.'")->fetchColumn();
eq('excel cached value is never overwritten by our own result', (int) $dbStale, 999);

/* formats without formulas stay untouched */
$csvPreview = (new CsvToMysql(null, ['table' => 'people']))->preview($csvPath);
eq('csv has no formula layer', $csvPreview['formulas'], []);
eq('csv formula stats are empty', $csvPreview['formulaStats'], null);
eq('csv carries no other worksheets', $csvPreview['formulaSheets'], null);
$fxImportSheets = $fxImport['formulaSheets'];
eq('the import result carries the other worksheets too', $fxImportSheets['ฐานข้อมูล']['B2'], '10');

/* formula engine (unit) */
eq('shared formula shifts relative refs', XlsxFormulas::shift('SUM(D3:O3)', 1, 0), 'SUM(D4:O4)');
eq('shared formula keeps absolute refs', XlsxFormulas::shift('$D$3+D3', 2, 2), '$D$3+F5');
eq('shared formula shifts quoted sheet refs', XlsxFormulas::shift("SUM('ประจำปี 2568'!M3:O3)+D3", 1, 0), "SUM('ประจำปี 2568'!M4:O4)+D4");
eq('shared formula leaving the sheet becomes #REF!', XlsxFormulas::shift('SUM(A1:B2)', -1, 0), '#REF!');
$unitFx = new XlsxFormulas(static function ($s, $r, $c) { return (($__c = [['1', '2', '3'], ['4', '5', '6'], ['7', '8', '9']][$r][$c]) !== null ? $__c : ''); });
$unit = $unitFx->evaluate('$B$1*2+SUM(A1:A3)', 'S');
ok('formula engine evaluates absolute refs and ranges', $unit['ok'] === true && $unit['value'] === 16.0);
ok('formula engine flags unsupported functions', !$unitFx->supported('HYPERLINK("x","y")'));
eq('formula engine reports unsupported by name', $unitFx->evaluate('HYPERLINK("x","y")', 'S')['error'], '#NAME?');
eq('sheetRefs finds the sheet and the corners of a range',
    $unitFx->sheetRefs("SUM('ฐานข้อมูล'!B2:B4)+(A1+A2)"), [['sheet' => 'ฐานข้อมูล', 'a' => 'B2', 'b' => 'B4']]);
eq('sheetRefs finds a single cell and a bare sheet name',
    $unitFx->sheetRefs('Sheet1!C3+Sheet1!D4'), [['sheet' => 'Sheet1', 'a' => 'C3', 'b' => null], ['sheet' => 'Sheet1', 'a' => 'D4', 'b' => null]]);
eq('sheetRefs ignores the references of this sheet', $unitFx->sheetRefs('SUM(A1:C1)'), []);

/* ------------------------------------- the two engines offer the same names */
// src/js/sheet.js and this engine have to agree: a name on one side only means
// a cell that computes in the grid and imports as "unsupported", or the other
// way round. Read the JS source rather than a copy of the list, so a name added
// there without a matching entry here fails this suite.
$jsSrc = (string) file_get_contents(__DIR__ . '/../../src/js/sheet.js');
$jsFrom = strpos($jsSrc, 'var FUNCS = {');
$jsTo = $jsFrom === false ? false : strpos($jsSrc, "\n  };", $jsFrom);
ok('the browser engine has a FUNCS map', $jsFrom !== false && $jsTo !== false && $jsTo > $jsFrom);
$jsBody = ($jsFrom === false || $jsTo === false) ? '' : substr($jsSrc, $jsFrom, $jsTo - $jsFrom);
preg_match_all('/^ {4}([A-Z][A-Z0-9]*): function/m', $jsBody, $jsInline);
// the older spellings sit on their own indented lines, after the map
preg_match_all('/^ {2}FUNCS\.([A-Z0-9]+) = /m', $jsSrc, $jsAlias);
$jsNames = array_values(array_unique(array_merge($jsInline[1], $jsAlias[1])));
sort($jsNames);
foreach (['SUM', 'ROUND', 'VLOOKUP', 'SUMIFS', 'TEXT', 'WEEKDAY', 'AVG'] as $must) {
    ok('the JS list was really read (' . $must . ' in it)', in_array($must, $jsNames, true));
}
$phpNames = XlsxFormulas::functionNames();
eq('no function the browser evaluates is missing here', array_values(array_diff($jsNames, $phpNames)), []);
eq('no function evaluated here is missing in the browser', array_values(array_diff($phpNames, $jsNames)), []);
ok('the shared list is the wide one (' . count($phpNames) . ' names)', count($phpNames) >= 70);

/* ------------------------------------------ the wider function set (unit) */
$fxGrid = [['name', 'qty', 'price'], ['pen', '10', '2.5'], ['ink', '4', '12'], ['pad', '0', '7']];
$fxSheet = new XlsxFormulas(static function ($s, $r, $c) use ($fxGrid) {
    return (string) ((isset($fxGrid[$r][$c]) ? $fxGrid[$r][$c] : ''));
});
/** A formula's value, or "ERR #…" so a failure is visible in the line it fails on. */
$val = static function ($formula) use ($fxSheet) {
    $r = $fxSheet->evaluate($formula, 'Sheet1');
    return $r['ok'] ? $r['value'] : 'ERR ' . $r['error'];
};
/** A lookup table with a header row and keys in order: the lookups below skip
 *  the header (A2:B4), because row 1 holds text and Excel's approximate match
 *  stops at the first key that sorts after the one being looked for. */
$fxKeyed = new XlsxFormulas(static function ($s, $r, $c) {
    return (string) ((($__c = [['k', 'v'], ['1', 'one'], ['3', 'three'], ['5', 'five']][$r][$c]) !== null ? $__c : ''));
});
$keyed = static function ($formula) use ($fxKeyed) {
    $r = $fxKeyed->evaluate($formula, 'Sheet1');
    return $r['ok'] ? $r['value'] : 'ERR ' . $r['error'];
};

ok('a name that used to be unsupported is evaluated now', $fxSheet->supported('ROUND(1.234,2)'));
eq('and it computes', $val('ROUND(1.234,2)'), 1.23);
eq('SUM still adds the quantity column', $val('SUM(B2:B4)'), 14.0);
eq('AVERAGE of the price column', round((float) $val('AVERAGE(C2:C4)'), 4), 7.1667);
eq('COUNT counts numbers only', $val('COUNT(B2:B4)'), 3);
eq('COUNTA counts what is there', $val('COUNTA(A2:A4)'), 3);
eq('MEDIAN of an odd count', $val('MEDIAN(C2:C4)'), 7.0);
eq('MIN and MAX', [$val('MIN(B2:B4)'), $val('MAX(B2:B4)')], [0.0, 10.0]);

/* rounding, the way Excel does it rather than the way PHP's operators do */
eq('ROUND takes a half away from zero', $val('ROUND(-2.5,0)'), -3.0);
eq('ROUNDUP moves away from zero', $val('ROUNDUP(-2.1,0)'), -3.0);
eq('ROUNDDOWN moves towards zero', $val('ROUNDDOWN(-2.1,0)'), -2.0);
eq('TRUNC cuts towards zero', $val('TRUNC(-2.19,1)'), -2.1);
eq('MOD takes the sign of the divisor', $val('MOD(-1,3)'), 2.0);
eq('CEILING to a step', $val('CEILING(2.1,0.5)'), 2.5);
eq('FLOOR to a step', $val('FLOOR(2.4,0.5)'), 2.0);
eq('division by zero is an error, not a number', $val('1/0'), 'ERR #DIV/0!');
eq('MOD by zero too', $val('MOD(1,0)'), 'ERR #DIV/0!');

/* lookup */
eq('VLOOKUP finds an exact match', $keyed('VLOOKUP(3,A2:B4,2,FALSE)'), 'three');
eq('VLOOKUP reports a miss as #N/A', $keyed('VLOOKUP(4,A2:B4,2,FALSE)'), 'ERR #N/A');
eq('VLOOKUP approximate takes the row at or below', $keyed('VLOOKUP(4,A2:B4,2,TRUE)'), 'three');
eq('VLOOKUP approximate below the first row is #N/A', $keyed('VLOOKUP(0,A2:B4,2,TRUE)'), 'ERR #N/A');
eq('approximate match through a text header is #N/A, as in Excel', $keyed('VLOOKUP(4,A1:B4,2,TRUE)'), 'ERR #N/A');
eq('MATCH exact', $keyed('MATCH(3,A2:A4,0)'), 2);
eq('MATCH approximate', $keyed('MATCH(4,A2:A4,1)'), 2);
eq('MATCH miss', $keyed('MATCH(9,A2:A4,0)'), 'ERR #N/A');
eq('INDEX takes a row and a column', $keyed('INDEX(A1:B4,3,2)'), 'three');
eq('INDEX out of range is #REF!', $keyed('INDEX(A1:B4,9,1)'), 'ERR #REF!');
eq('CHOOSE picks a branch', $val('CHOOSE(2,"a","b","c")'), 'b');
eq('CHOOSE out of range is #VALUE!', $val('CHOOSE(9,"a")'), 'ERR #VALUE!');

/* criteria */
eq('SUMIFS adds what matches', $val('SUMIFS(B2:B4,A2:A4,"<>pad")'), 14.0);
eq('COUNTIFS counts what matches', $val('COUNTIFS(B2:B4,">0")'), 2);
eq('AVERAGEIF averages what matches', $val('AVERAGEIF(A2:A4,"<>pad",B2:B4)'), 7.0);
eq('a criteria range of another size is #VALUE!', $val('SUMIFS(B2:B4,A2:A3,"<>pad")'), 'ERR #VALUE!');
eq('SUMPRODUCT multiplies then adds', $val('SUMPRODUCT(B2:B4,C2:C4)'), 73.0);
eq('RANK of the second quantity', $val('RANK(4,B2:B4)'), 2);
eq('RANK of a value that is not there', $val('RANK(99,B2:B4)'), 'ERR #N/A');
eq('LARGE, SMALL', [$val('LARGE(B2:B4,2)'), $val('SMALL(B2:B4,2)')], [4.0, 4.0]);
eq('LARGE past the end is #NUM!', $val('LARGE(B2:B4,9)'), 'ERR #NUM!');

/* text */
eq('TEXT with a thousands separator', $val('TEXT(1234.567,"#,##0.00")'), '1,234.57');
eq('TEXT without decimals rounds, the way Excel does', $val('TEXT(1234.567,"#,##0")'), '1,235');
eq('TEXT carries the rounding into the whole part', $val('TEXT(1234.999,"#,##0.00")'), '1,235.00');
eq('TEXT rounds a half away from zero', $val('TEXT(1234.5,"#,##0")'), '1,235');
eq('TEXT keeps the sign of a negative', $val('TEXT(-1234.5,"#,##0.00")'), '-1,234.50');
eq('TEXT keeps the sign of a fraction below one', $val('TEXT(-0.4,"#,##0.00")'), '-0.40');
eq('TEXT drops the sign when it rounds to zero', $val('TEXT(-0.001,"#,##0.00")'), '0.00');
eq('TEXT as a percentage', $val('TEXT(0.125,"0%")'), '13%');
eq('TEXT of a date', $val('TEXT("2026-12-13","yyyy-mm-dd")'), '2026-12-13');
eq('TEXT of a date the other way round', $val('TEXT("2026-12-13","d/m/yyyy")'), '13/12/2026');
eq('TEXT with a code it does not know gives the value back', $val('TEXT(12,"0.000")'), '12');
eq('SUBSTITUTE replaces every one', $val('SUBSTITUTE("a-b-c","-","+")'), 'a+b+c');
eq('SUBSTITUTE can replace just the second', $val('SUBSTITUTE("a-b-c","-","+",2)'), 'a-b+c');
eq('SUBSTITUTE counts characters, not bytes', $val('SUBSTITUTE("ก-ข-ค","-","+",2)'), 'ก-ข+ค');
eq('FIND is where the text starts', $val('FIND("ข","กขคง")'), 2);
eq('FIND is case sensitive', $val('FIND("B","abc")'), 'ERR #VALUE!');
eq('SEARCH is not', $val('SEARCH("B","abc")'), 2);
eq('REPT repeats', $val('REPT("ab",3)'), 'ababab');
eq('LEN counts characters, not bytes', $val('LEN("ไทยดี")'), 5);
eq('MID counts characters, not bytes', $val('MID("ไทยดี",2,2)'), 'ทย');
eq('LEFT and RIGHT count characters too', [$val('LEFT("ไทยดี",2)'), $val('RIGHT("ไทยดี",2)')], ['ไท', 'ดี']);
eq('VALUE reads text as a number', $val('VALUE("1,234.5")'), 1234.5);
eq('VALUE reads a percentage', $val('VALUE("12%")'), 0.12);
eq('VALUE of something that is not a number is #VALUE!', $val('VALUE("abc")'), 'ERR #VALUE!');

/* information: errors arrive as values, so these can look at them */
eq('ISNUMBER is true for the text of a number', $val('ISNUMBER("12")'), true);
eq('ISTEXT is false for the text of a number', $val('ISTEXT("12")'), false);
eq('ISTEXT is true for a word', $val('ISTEXT("pen")'), true);
eq('ISBLANK is true for an empty argument', $val('ISBLANK("")'), true);
eq('ISERROR sees an error', $val('ISERROR(1/0)'), true);
eq('ISERROR is false for a number', $val('ISERROR(12)'), false);
eq('IFERROR catches it', $val('IFERROR(1/0,"-")'), '-');
eq('IFERROR passes a value through', $val('IFERROR(12,"-")'), 12.0);
eq('an error inside SUM spreads instead of vanishing', $val('SUM(1,1/0)'), 'ERR #DIV/0!');
eq('an error that survives to the end is this cell\'s answer', $fxSheet->evaluate('VLOOKUP(99,B2:B4,1,FALSE)', 'Sheet1')['ok'], false);

/* dates: a serial number, so =DATE(...)+7 works */
eq('DATE is an Excel serial number', $val('DATE(2026,12,13)'), 46369.0);
eq('and it survives arithmetic', $val('TEXT(DATE(2026,12,13)+7,"yyyy-mm-dd")'), '2026-12-20');
eq('YEAR, MONTH, DAY', [$val('YEAR(DATE(2026,12,13))'), $val('MONTH(DATE(2026,12,13))'), $val('DAY(DATE(2026,12,13))')], [2026, 12, 13]);
eq('YEAR reads a date written as text', $val('YEAR("2026-12-13")'), 2026);
eq('EOMONTH finds the end of the month', $val('TEXT(EOMONTH(DATE(2026,2,10),0),"yyyy-mm-dd")'), '2026-02-28');
eq('EOMONTH steps whole months', $val('TEXT(EOMONTH(DATE(2026,1,31),1),"yyyy-mm-dd")'), '2026-02-28');
eq('WEEKDAY is Sunday first', $val('WEEKDAY(DATE(2026,12,13))'), 1);
eq('WEEKDAY can start on Monday', $val('WEEKDAY(DATE(2026,12,14),2)'), 1);
eq('a date that is not a date is #VALUE!', $val('YEAR("nope")'), 'ERR #VALUE!');

@unlink($noId);

echo "\n=== {$PASS} passed · {$FAIL} failed ===\n";
exit($FAIL ? 1 : 0);

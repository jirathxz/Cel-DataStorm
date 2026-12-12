<?php
/**
 * LIB-DataStorm · CSV→MySQL test suite (no PHPUnit; plain assertions).
 * Run:  php php/tests/CsvToMysqlTest.php
 */
declare(strict_types=1);

require __DIR__ . '/../CsvToMysql.php';

$PASS = 0;
$FAIL = 0;

function ok(string $name, bool $cond): void
{
    global $PASS, $FAIL;
    echo ($cond ? "[ ok ] " : "[FAIL] ") . $name . "\n";
    $cond ? $PASS++ : $FAIL++;
}
function eq(string $name, $got, $want): void
{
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

$readFile = static function (CsvToMysql $imp, string $path): array {
    $r = new ReflectionMethod(CsvToMysql::class, 'readFile');
    return $r->invoke($imp, $path);
};

/* -------------------------------------------------------- parse + headers */
$imp = new CsvToMysql(null, ['table' => 'people']);
[$headers, $rows, $meta] = $readFile($imp, $csvPath);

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
$detect = fn (array $v) => (new CsvToMysql(null, ['table' => 't']))->detectColumnType($v);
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
} catch (Throwable $e) {
    $failThrew = true;
}
ok('ifExists=fail throws when table exists', $failThrew);

/* pk = none */
$ddlNoPk = (new CsvToMysql(null, ['table' => 'x', 'primaryKey' => null]))->preview($csvPath)['ddl'];
ok('pk=none omits PRIMARY KEY', strpos($ddlNoPk, 'PRIMARY KEY') === false);

@unlink($noId);

echo "\n=== {$PASS} passed · {$FAIL} failed ===\n";
exit($FAIL ? 1 : 0);

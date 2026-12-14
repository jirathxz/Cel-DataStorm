<?php
declare(strict_types=1);

require __DIR__ . '/../DataStorm.php';
require __DIR__ . '/../WorkspaceStore.php';
require __DIR__ . '/../StatsService.php';

$pass = 0;
$fail = 0;

function ok(string $name, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[ ok ] {$name}\n";
    } else {
        $fail++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function eq(string $name, $actual, $expected): void {
    ok($name, $actual === $expected, 'got ' . var_export($actual, true) . ', expected ' . var_export($expected, true));
}

$tmpDir = sys_get_temp_dir() . '/ds_ws_test_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0775, true);
$wsFile = $tmpDir . '/workspaces.json';
$store = new WorkspaceStore($wsFile);

// 1. Workspace creation & config persistence
$ws = $store->create('ทดสอบสูตร', 'คำอธิบาย');
ok('workspace created with id', str_starts_with($ws['id'], 'ws-'));
$store->updateConfig($ws['id'], [
    'chart_type'     => 'hbar',
    'rounded'        => true,
    'gradient'       => false,
    'chart_height'   => 380,
    'palette_preset' => 'ocean',
    'chart_colors'   => ['#112233', 'bad-color', '#445566'],
    'table_columns'  => [
        ['label' => 'รวม Q1', 'formula' => 'SUM(A@:C@)'],
        ['label' => 'เฉลี่ย Q1', 'formula' => '=M@/3'],
    ],
]);
$reloaded = $store->get($ws['id']);
eq('chart_type saved', $reloaded['chart_type'], 'hbar');
eq('chart_colors sanitized', $reloaded['chart_colors'], ['#112233', '#445566']);
eq('table_columns prefixed with =', $reloaded['table_columns'][0]['formula'], '=SUM(A@:C@)');

// 2. Excel cell & row formula evaluation
$map = [
    'A1' => 10.0, 'A2' => 20.0, 'A3' => 30.0,
    'B1' => 4.0,  'B2' => 6.0,  'B3' => 8.0,
    'C2' => 5.0,
];
eq('=A1+C2 evaluates to 15', WorkspaceStore::evalExcelFormula('=A1+C2', $map, 1), 15.0);
eq('=SUM(A1:A3) evaluates to 60', WorkspaceStore::evalExcelFormula('=SUM(A1:A3)', $map, 1), 60.0);
eq('=SUM(@1:@3) in month 2 (B) evaluates to 18', WorkspaceStore::evalExcelFormula('=SUM(@1:@3)', $map, 2), 18.0);
eq('=AVERAGE(@1:@3) in month 2 evaluates to 6', WorkspaceStore::evalExcelFormula('=AVERAGE(@1:@3)', $map, 2), 6.0);
eq('=MIN(A1:A3) evaluates to 10', WorkspaceStore::evalExcelFormula('=MIN(A1:A3)', $map, 1), 10.0);
eq('=MAX(A1:A3) evaluates to 30', WorkspaceStore::evalExcelFormula('=MAX(A1:A3)', $map, 1), 30.0);
eq('=COUNT(A1:A3) evaluates to 3', WorkspaceStore::evalExcelFormula('=COUNT(A1:A3)', $map, 1), 3.0);
eq('malicious PHP code returns null', WorkspaceStore::evalExcelFormula('=system("id")', $map, 1), null);

// 3. Column formula evaluation (A@..Z@)
$colMap = ['A1' => 100.0, 'B1' => 200.0, 'C1' => 300.0, 'M1' => 600.0];
eq('=SUM(A@:C@) on row 1 = 600', WorkspaceStore::evalColumnFormula('=SUM(A@:C@)', $colMap, 1), 600.0);
eq('=A@+C@ on row 1 = 400', WorkspaceStore::evalColumnFormula('=A@+C@', $colMap, 1), 400.0);
eq('=M@/3 on row 1 = 200', WorkspaceStore::evalColumnFormula('=M@/3', $colMap, 1), 200.0);

// 4. applyTableFormulas + applyDashboardFormulas
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$stats = new StatsService($pdo, ['dialect' => 'sqlite', 'workspace' => $ws['id']]);
$s1 = $stats->createService('บริการ A', 'คน', 'ปราชญา');
$s2 = $stats->createService('บริการ B', 'คน', 'ฐานิตา');
$s3 = $stats->createService('รวม A+B', 'คน', 'ระบบ');
$stats->saveMonthBatch(2569, 1, [$s1 => 100, $s2 => 50], 'tester');
$stats->updateServiceOwners([$s1 => 'ลัดดา']);
$svcs = $stats->listServices();
eq('updateServiceOwners updated s1 owner', $svcs[0]['owner_name'], 'ลัดดา');

$wsWithFormula = $store->updateConfig($ws['id'], [
    'table_config' => [(string) $s3 => ['mode' => 'formula', 'formula' => '=SUM(@1:@2)']],
]);
$summary = WorkspaceStore::applyDashboardFormulas($wsWithFormula, $stats->getDashboardSummary(2569, 1), 1);
eq('formula row s3 Jan computed to 150', $summary['rows'][2]['months'][1], 150.0);
eq('formula row s3 empty Feb stays null (not 0)', $summary['rows'][2]['months'][2], null);
eq('formula row s3 avg divides by filled months only (150 / 1)', $summary['rows'][2]['avg'], 150.0);
eq('dashboard grand_total excludes formula row double-counting (100+50=150)', $summary['grand_total'], 150.0);
eq('dashboard service_count tracks base input rows (2)', $summary['service_count'], 2);

// 4b. Nested Excel functions, PREV_Q4 column formula, >2-deep reverse chains, and prev_q4 on formula rows
eq('nested =SUM(A1, MAX(B1:C2)) evaluates cleanly (10+6=16)', WorkspaceStore::evalExcelFormula('=SUM(A1, MAX(B1:C2))', $map, 1), 16.0);
eq('nested =AVERAGE(SUM(A1:A2), A3) evaluates cleanly', WorkspaceStore::evalExcelFormula('=AVERAGE(SUM(A1:A2), A3)', $map, 1), 30.0);
eq('column formula =PREV_Q4+SUM(A@:C@) includes prevQ4', WorkspaceStore::evalColumnFormula('=PREV_Q4+SUM(A@:C@)', $colMap, 1, 500.0), 1100.0);

$stats->saveYearMatrixBatch(2568, [$s1 => [10 => 20, 11 => 30], $s2 => [12 => 50]], 'tester');
$prevRows = $stats->getYearMatrix(2568)['rows'];
$curRowsWithPrev = WorkspaceStore::applyTableFormulas($wsWithFormula, $stats->getYearMatrix(2569)['rows'], $prevRows);
eq('formula row prev_q4 computed from prev year Oct-Dec (20+30+50=100)', $curRowsWithPrev[2]['prev_q4'], 100.0);
eq('formula row fiscal_total includes prev_q4 (100+150=250)', $curRowsWithPrev[2]['fiscal_total'], 250.0);

$pdoChain = new PDO('sqlite::memory:');
$pdoChain->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdoChain->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$stChain = new StatsService($pdoChain, ['dialect' => 'sqlite', 'workspace' => 'ws-chain']);
$c1 = $stChain->createService('R1', 'คน', 'A');
$c2 = $stChain->createService('R2', 'คน', 'A');
$c3 = $stChain->createService('R3', 'คน', 'A');
$c4 = $stChain->createService('R4', 'คน', 'A');
$stChain->saveYearMatrixBatch(2569, [$c4 => [1 => 50]], 'tester');
$wsChain = [
    'id' => 'ws-chain',
    'table_config' => [
        (string) $c1 => ['mode' => 'formula', 'formula' => '=@2*2'],
        (string) $c2 => ['mode' => 'formula', 'formula' => '=@3*2'],
        (string) $c3 => ['mode' => 'formula', 'formula' => '=@4*2'],
    ],
];
$chainRows = WorkspaceStore::applyTableFormulas($wsChain, $stChain->getYearMatrix(2569)['rows']);
eq('3-deep reverse formula chain converges (R1=400)', $chainRows[0]['months'][1], 400.0);
eq('workspace delete removes non-default workspace', $store->delete($ws['id']), true);
eq('workspace delete can remove default workspace', $store->delete(WorkspaceStore::DEFAULT_ID), true);
eq('empty workspace list returns null current()', $store->current(), null);

// 4b. Month-length-aware deadline resolution (28 / 29 / 30 / 31 & Dec->Jan rollover)
$dFeb28 = WorkspaceStore::resolveDueDateInfo(31, 1, 2569); // Jan 2569 -> Feb 2026 (28 days)
eq('Feb 2569 (non-leap) clamps day 31 to 28', $dFeb28['due_day'], 28);
eq('Feb 2569 days_in_month is 28', $dFeb28['days_in_month'], 28);
$dFeb29 = WorkspaceStore::resolveDueDateInfo(31, 1, 2571); // Jan 2571 -> Feb 2028 (leap year, 29 days)
eq('Feb 2571 (leap year) clamps day 31 to 29', $dFeb29['due_day'], 29);
$dApr30 = WorkspaceStore::resolveDueDateInfo(31, 3, 2569); // Mar 2569 -> Apr 2026 (30 days)
eq('Apr 2569 clamps day 31 to 30', $dApr30['due_day'], 30);
$dMay31 = WorkspaceStore::resolveDueDateInfo(31, 4, 2569); // Apr 2569 -> May 2026 (31 days)
eq('May 2569 keeps day 31', $dMay31['due_day'], 31);
$dDec = WorkspaceStore::resolveDueDateInfo(15, 12, 2569); // Dec 2569 -> Jan 2570
eq('Dec 2569 rolls over to Jan 2570', $dDec['due_year_be'] . '-' . $dDec['due_month'], '2570-1');

// 4c. 80%+ similarity grouping for service pairs (e.g. คน vs ครั้ง)
$simRows = [
    ['service' => ['id' => 1, 'name' => 'บริการห้องประชุมเฟื่องฟ้า', 'unit' => 'คน']],
    ['service' => ['id' => 2, 'name' => 'บริการห้องประชุมเฟื่องฟ้า', 'unit' => 'ครั้ง']],
    ['service' => ['id' => 3, 'name' => 'บริการชม Netflix', 'unit' => 'คน']],
];
$simGroups = WorkspaceStore::groupSimilarServices($simRows, 80.0);
eq('80% similarity groups 3 rows into 2 groups', count($simGroups), 2);
eq('first group has is_group=true with 2 items', $simGroups[0]['is_group'] && count($simGroups[0]['items']) === 2, true);
eq('first group units track คน and ครั้ง', implode('/', $simGroups[0]['units']), 'คน/ครั้ง');
eq('unrelated service stays ungrouped', $simGroups[1]['is_group'], false);

// 4d. JSON API path extraction & flattening
$sampleJson = [
    'status' => 'ok',
    'data'   => [
        'vdo'   => 1250,
        'items' => [
            ['name' => 'Karaoke', 'total' => 890],
        ],
    ],
];
eq('extractJsonPath reads nested key', WorkspaceStore::extractJsonPath($sampleJson, 'data.vdo'), 1250);
eq('extractJsonPath reads array index', WorkspaceStore::extractJsonPath($sampleJson, 'data.items.0.total'), 890);
eq('extractJsonPath returns null for missing key', WorkspaceStore::extractJsonPath($sampleJson, 'data.missing'), null);
$flatPaths = WorkspaceStore::flattenJsonPaths($sampleJson);
ok('flattenJsonPaths returns selectable leaves', count($flatPaths) >= 4);
eq('fetchJsonUrl rejects non-http scheme', WorkspaceStore::fetchJsonUrl('file:///etc/passwd')['ok'], false);

// 5. Security: importSourceFileForYear rejects .php upload (RCE prevention)
$evilTmp = $tmpDir . '/evil.tmp';
file_put_contents($evilTmp, '<?php echo "pwned"; ?>');
$phpRejected = false;
try {
    WorkspaceStore::importSourceFileForYear($ws['id'], 2569, $evilTmp, 'shell.php', 'tester', null, $stats, $tmpDir . '/sources.json');
} catch (InvalidArgumentException) {
    $phpRejected = true;
}
ok('importSourceFileForYear rejects .php upload', $phpRejected);

// 6. Data completeness: import > 10 rows (25-row CSV) does NOT truncate at 10 rows
$csvPath = $tmpDir . '/big25.csv';
$csvLines = ['รายการ,หน่วย,ผู้รับผิดชอบ,ม.ค.,ก.พ.'];
for ($i = 1; $i <= 25; $i++) {
    $csvLines[] = "บริการที่ {$i},คน,ผู้รับผิดชอบ {$i}," . ($i * 10) . "," . ($i * 20);
}
file_put_contents($csvPath, implode("\n", $csvLines));

$pdo2 = new PDO('sqlite::memory:');
$pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo2->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$stats2 = new StatsService($pdo2, ['dialect' => 'sqlite', 'workspace' => 'ws-big']);
$entry = WorkspaceStore::importSourceFileForYear('ws-big', 2569, $csvPath, 'big25.csv', 'tester', null, $stats2, $tmpDir . '/sources.json');
eq('25-row CSV imports all 25 services (not capped at 10)', $entry['services'], 25);
eq('25-row CSV imports all 50 cells', $entry['cells'], 50);

// Cleanup temp dir
foreach (glob($tmpDir . '/sources/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmpDir . '/sources');
foreach (glob($tmpDir . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmpDir);

echo "\n=== {$pass} passed · {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);

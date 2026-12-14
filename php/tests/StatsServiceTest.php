<?php
declare(strict_types=1);

require __DIR__ . '/../StatsService.php';

$pass = 0;
$fail = 0;

function ok(string $label, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[ ok ] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

function eq(string $label, mixed $actual, mixed $expected): void
{
    ok($label, $actual === $expected, 'got ' . var_export($actual, true) . ', expected ' . var_export($expected, true));
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$svc = new StatsService($pdo, ['dialect' => 'sqlite']);

// 1. Create services
$s1 = $svc->createService('บริการยืม-คืนหนังสือ', 'ครั้ง', 'สมชาย');
$s2 = $svc->createService('บริการห้องศึกษาค้นคว้า', 'คน', 'สมหญิง');
eq('two services created', count($svc->listServices()), 2);

// 2. Save monthly batches (Jan & Feb 2569)
$savedJan = $svc->saveMonthBatch(2569, 1, [$s1 => '1,102', $s2 => '450'], 'สมชาย');
eq('january saved count', $savedJan, 2);

$savedFeb = $svc->saveMonthBatch(2569, 2, [$s1 => '940', $s2 => '510'], 'สมหญิง');
eq('february saved count', $savedFeb, 2);

// Upsert overwrites cleanly without duplicating
$svc->saveMonthBatch(2569, 1, [$s1 => '1200'], 'สมชาย');

// 3. Matrix & totals
$matrix = $svc->getYearMatrix(2569);
eq('s1 row total (1200 + 940)', $matrix['rows'][0]['total'], 2140.0);
eq('s2 row total (450 + 510)', $matrix['rows'][1]['total'], 960.0);
eq('january total (1200 + 450)', $matrix['month_totals'][1], 1650.0);
eq('february total (940 + 510)', $matrix['month_totals'][2], 1450.0);
eq('grand total (2140 + 960)', $matrix['grand_total'], 3100.0);
eq('last updated_by tracked', $matrix['rows'][0]['last_updated_by'], 'สมหญิง');

// 4. Dashboard summary
$dash = $svc->getDashboardSummary(2569, 1);
eq('dashboard grand total', $dash['grand_total'], 3100.0);
eq('dashboard focus month total', $dash['month_total'], 1650.0);
eq('dashboard filled count', $dash['filled_count'], 2);
eq('dashboard chart has 12 months', count($dash['chart']), 12);

// 5. Validation guards
$negThrew = false;
try {
    $svc->saveMonthBatch(2569, 3, [$s1 => '-5'], 'สมชาย');
} catch (InvalidArgumentException) {
    $negThrew = true;
}
ok('negative value rejected', $negThrew);

$badMonthThrew = false;
try {
    $svc->saveMonthBatch(2569, 13, [$s1 => '10'], 'สมชาย');
} catch (InvalidArgumentException) {
    $badMonthThrew = true;
}
ok('out-of-range month rejected', $badMonthThrew);

// 6. UTF-8 BOM CSV export
$csv = $svc->exportYearCsv(2569);
ok('CSV starts with UTF-8 BOM', str_starts_with($csv, "\xEF\xBB\xBF"));
ok('CSV contains service name and total', str_contains($csv, 'บริการยืม-คืนหนังสือ') && str_contains($csv, '3100'));

// 7. Full 12-month batch save + auto fiscal year calculation (prev Q4 + Jan..Sep)
$svc->saveYearMatrixBatch(2568, [$s1 => [10 => 100, 11 => 200, 12 => 300]], 'สมชาย');
$m2569 = $svc->getYearMatrix(2569);
eq('prev Q4 (Oct+Nov+Dec 2568) = 600', $m2569['rows'][0]['prev_q4'], 600.0);
eq('fiscal total (600 + 1200 + 940) = 2740', $m2569['rows'][0]['fiscal_total'], 2740.0);
eq('monthly avg (2140 / 2) = 1070', $m2569['rows'][0]['avg'], 1070.0);
eq('distinct owners list has 2 owners', count($m2569['owners']), 2);

// 8. Clearing a cell to blank "" deletes saved value from DB (To-Do & Grid)
$svc->saveMonthBatch(2569, 2, [$s1 => ''], 'สมชาย');
eq('saveMonthBatch blank clears DB value to null', $svc->getYearMatrix(2569)['rows'][0]['months'][2], null);
$svc->saveYearMatrixBatch(2569, [$s2 => [2 => '']], 'สมชาย');
eq('saveYearMatrixBatch blank clears DB value to null', $svc->getYearMatrix(2569)['rows'][1]['months'][2], null);

// 9. Cross-workspace IDOR write isolation
$svcOther = new StatsService($pdo, ['dialect' => 'sqlite', 'workspace' => 'ws-other']);
$svcOther->saveMonthBatch(2569, 1, [$s1 => '999999'], 'mallory');
$svcOther->saveYearMatrixBatch(2569, [$s1 => [3 => '888888']], 'mallory');
$mCheck = $svc->getYearMatrix(2569);
eq('other workspace cannot overwrite Jan value', $mCheck['rows'][0]['months'][1], 1200.0);
eq('other workspace cannot insert Mar value', $mCheck['rows'][0]['months'][3], null);

// 10. syncImportedRowsForYear keeps parenthetical service qualifiers distinct
$svcImp = new StatsService($pdo, ['dialect' => 'sqlite', 'workspace' => 'ws-imp-qual']);
$svcImp->syncImportedRowsForYear(2569, [
    ['label' => 'รายการบริการ'],
    ['label' => 'หน่วยนับ'],
    ['label' => 'ผู้รับผิดชอบ'],
    ['label' => 'มกราคม'],
], [
    ['บริการห้องประชุมเฟื่องฟ้า (จำนวนคน)', 'คน', 'ฐานิตา', '120'],
    ['บริการห้องประชุมเฟื่องฟ้า (จำนวนครั้ง)', 'ครั้ง', 'ฐานิตา', '8'],
], 'importer');
$mImp = $svcImp->getYearMatrix(2569);
eq('import keeps both parenthetical rows distinct', count($mImp['rows']), 2);
eq('import preserves first row value (120)', $mImp['rows'][0]['months'][1], 120.0);
eq('import preserves second row value (8)', $mImp['rows'][1]['months'][1], 8.0);

echo "\n=== {$pass} passed · {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);

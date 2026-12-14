<?php
/**
 * ARIT NPRU · บันทึกและคำนวณสถิติรายเดือน (ITA E-Service)
 *
 * รองรับ 2 โหมด:
 * - view=todo (ค่าเริ่มต้น): โหมด List To-Do สำหรับลงข้อมูลประจำเดือน แสดงความคืบหน้า
 *   กรองเฉพาะรายการที่ยังไม่ได้กรอก ปุ่มลัดกรอกเร็ว และคำนวณส่วนต่างเทียบเดือนก่อนแบบเรียลไทม์
 * - view=grid: โหมดตารางละเอียด 12 เดือน (ม.ค.–ธ.ค.) พร้อมสูตรคำนวณอัตโนมัติ
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/StatsService.php';
require __DIR__ . '/WorkspaceStore.php';

DataStorm::$base = '../';
Auth::sendSecurityHeaders();
Auth::start();
$auth = new Auth();
$user = $auth->requireLogin('../index.php?auth=login');

$wsStore   = new WorkspaceStore();
$wsAll     = $wsStore->all();
$wsCurrent = $wsStore->current();
if ($wsCurrent === null) {
    header('Location: ../index.php');
    exit;
}
$stats     = new StatsService(null, ['workspace' => $wsCurrent['id']]);
$stats->seedDefaultsIfEmpty();

$defaultYear = StatsService::currentYearBE();
$yearBe      = isset($_REQUEST['year']) ? max(2560, min(2600, (int) $_REQUEST['year'])) : $defaultYear;
$month       = isset($_REQUEST['month']) ? max(1, min(12, (int) $_REQUEST['month'])) : (int) date('n');
$ownerUserMap = Auth::ownerMap((string) $wsCurrent['id']);
$usersById = [];
foreach ($auth->listUsers() as $uRow) {
    $usersById[(string) $uRow['id']] = $uRow;
}
$myOwners = Auth::ownersForUser((string) $wsCurrent['id'], (string) $user['id']);
$isAdmin  = Auth::isAdmin($user);
$ownerFilter = isset($_REQUEST['owner'])
    ? trim((string) $_REQUEST['owner'])
    : (!empty($myOwners) ? '__mine__' : 'all');
$viewMode    = (string) ((isset($_REQUEST['view']) ? $_REQUEST['view'] : 'todo'));
if (!in_array($viewMode, ['todo', 'grid'], true)) {
    $viewMode = 'todo';
}

$allowedServiceIds = null;
if (!$isAdmin) {
    $allowedServiceIds = [];
    foreach ($stats->listServices(true) as $svcItem) {
        $ow = trim((string) ((isset($svcItem['owner_name']) ? $svcItem['owner_name'] : '')));
        $isMine = ($ow !== '' && in_array($ow, $myOwners, true))
            || ($ow !== '' && mb_stripos($ow, (string) $user['name']) !== false);
        if ($isMine) {
            $allowedServiceIds[(int) $svcItem['id']] = true;
        }
    }
}

$error = null;
$flash = isset($_GET['flash']) ? (string) $_GET['flash'] : null;

if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET')) === 'POST') {
    if (!Auth::verifyCsrf((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } else {
        $action = (string) ((isset($_POST['action']) ? $_POST['action'] : ''));
        try {
            if ($action === 'save_month') {
                $values = is_array((isset($_POST['values']) ? $_POST['values'] : null)) ? $_POST['values'] : [];
                $saved = $stats->saveMonthBatch($yearBe, $month, $values, (string) $user['name'], $allowedServiceIds, $isAdmin, (string) $user['id']);
                $msg = 'บันทึกสถิติเดือน' . StatsService::MONTHS[$month] . ' พ.ศ. ' . $yearBe . ' เรียบร้อยแล้ว (' . $saved . ' รายการ)';
                $qs = http_build_query(['view' => 'todo', 'year' => $yearBe, 'month' => $month, 'owner' => $ownerFilter, 'flash' => $msg]);
                header('Location: monthly.php?' . $qs);
                exit;
            }
            if ($action === 'sync_api_month') {
                $curMaps = (isset($wsCurrent['api_mappings']) && is_array($wsCurrent['api_mappings'])) ? $wsCurrent['api_mappings'] : [];
                $cache = [];
                $vals = [];
                foreach ($curMaps as $am) {
                    $u = (string) (isset($am['url']) ? $am['url'] : '');
                    $mth = (string) (isset($am['method']) ? $am['method'] : 'GET');
                    $hdr = (string) (isset($am['headers']) ? $am['headers'] : '');
                    $ck = $mth . '|' . $u . '|' . $hdr;
                    if (!isset($cache[$ck])) {
                        $cache[$ck] = WorkspaceStore::fetchJsonUrl($u, $mth, $hdr);
                    }
                    if (!empty($cache[$ck]['ok'])) {
                        $rawVal = WorkspaceStore::extractJsonPath($cache[$ck]['data'], (string) (isset($am['json_path']) ? $am['json_path'] : ''));
                        $numClean = str_replace(',', '', (string) $rawVal);
                        if ($rawVal !== null && is_numeric($numClean) && (float) $numClean >= 0) {
                            $vals[(int) $am['service_id']] = (string) $numClean;
                        }
                    }
                }
                $saved = $vals ? $stats->saveMonthBatch($yearBe, $month, $vals, (string) $user['name'], $allowedServiceIds, $isAdmin, (string) $user['id']) : 0;
                $msg = 'ดึงค่าจาก API เข้าเดือน' . StatsService::MONTHS[$month] . ' เรียบร้อยแล้ว (' . $saved . ' รายการ)';
                $qs = http_build_query(['view' => $viewMode, 'year' => $yearBe, 'month' => $month, 'owner' => $ownerFilter, 'flash' => $msg]);
                header('Location: monthly.php?' . $qs);
                exit;
            }
            if ($action === 'save_grid') {
                $grid = is_array((isset($_POST['grid']) ? $_POST['grid'] : null)) ? $_POST['grid'] : [];
                $saved = $stats->saveYearMatrixBatch($yearBe, $grid, (string) $user['name'], $allowedServiceIds, $isAdmin, (string) $user['id']);
                $msg = 'บันทึกตารางสถิติ พ.ศ. ' . $yearBe . ' เรียบร้อยแล้ว (' . $saved . ' ช่องข้อมูล)';
                $qs = http_build_query(['view' => 'grid', 'year' => $yearBe, 'month' => $month, 'owner' => $ownerFilter, 'flash' => $msg]);
                header('Location: monthly.php?' . $qs);
                exit;
            }
            if ($action === 'add_service') {
                $unitPick = (string) ((isset($_POST['svc_unit']) ? $_POST['svc_unit'] : 'คน'));
                if ($unitPick === '__custom__') {
                    $unitPick = trim((string) ((isset($_POST['svc_unit_custom']) ? $_POST['svc_unit_custom'] : 'คน'))) ?: 'คน';
                }
                $ownerPick = (string) ((isset($_POST['svc_owner']) ? $_POST['svc_owner'] : (string) $user['name']));
                if ($ownerPick === '__custom__') {
                    $ownerPick = trim((string) ((isset($_POST['svc_owner_custom']) ? $_POST['svc_owner_custom'] : (string) $user['name'])));
                }
                $stats->createService(
                    (string) ((isset($_POST['svc_name']) ? $_POST['svc_name'] : '')),
                    $unitPick,
                    $ownerPick,
                    (string) ((isset($_POST['svc_category']) ? $_POST['svc_category'] : 'บริการห้องสมุด'))
                );
                $qs = http_build_query(['view' => $viewMode, 'year' => $yearBe, 'month' => $month, 'owner' => $ownerFilter, 'flash' => 'เพิ่มรายการบริการใหม่เรียบร้อยแล้ว']);
                header('Location: monthly.php?' . $qs);
                exit;
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}

$matrix = $stats->getYearMatrix($yearBe);
$prevMatrix = $stats->getYearMatrix($yearBe - 1);
foreach ($matrix['rows'] as $rIdx => &$mRow) {
    $mRow['row_num'] = $rIdx + 1;
}
unset($mRow);
$matrix['rows'] = WorkspaceStore::applyTableFormulas($wsCurrent, $matrix['rows'], $prevMatrix['rows']);
$prevDecMap = [];
if ($month === 1) {
    $prevComputed = WorkspaceStore::applyTableFormulas($wsCurrent, $prevMatrix['rows']);
    foreach ($prevComputed as $pr) {
        $prevDecMap[(int) $pr['service']['id']] = (isset($pr['months'][12]) ? $pr['months'][12] : null);
    }
}
$summaryCols = WorkspaceStore::getTableColumns($wsCurrent);
$allCellMap = [];
$baseInputCellMap = [];
$allFormulaRows = [];
foreach ($matrix['rows'] as $mRow) {
    $rn = (int) $mRow['row_num'];
    $isForm = !empty($mRow['is_formula']);
    if ($isForm) {
        $allFormulaRows[$rn] = (string) ((isset($mRow['formula_expr']) ? $mRow['formula_expr'] : ''));
    }
    for ($m = 1; $m <= 12; $m++) {
        if (isset($mRow['months'][$m]) && $mRow['months'][$m] !== null) {
            $cellKey = WorkspaceStore::MONTH_COLS[$m] . $rn;
            $allCellMap[$cellKey] = (float) $mRow['months'][$m];
            if (!$isForm) {
                $baseInputCellMap[$cellKey] = (float) $mRow['months'][$m];
            }
        }
    }
}
foreach ($matrix['rows'] as &$mRow) {
    $rn = (int) $mRow['row_num'];
    $mRow['summary_vals'] = [];
    $rowPrevQ4 = (float) ((isset($mRow['prev_q4']) ? $mRow['prev_q4'] : 0.0));
    foreach ($summaryCols as $cIdx => $cInfo) {
        $letter = WorkspaceStore::summaryColLetter($cIdx);
        $val = WorkspaceStore::evalColumnFormula((string) $cInfo['formula'], $allCellMap, $rn, $rowPrevQ4);
        $mRow['summary_vals'][$cIdx] = $val;
        if ($val !== null) {
            $allCellMap[$letter . $rn] = $val;
        }
    }
}
unset($mRow);
$monthLocks = $stats->getMonthLocks($yearBe);
$isCurMonthLocked = isset($monthLocks[$month]);
$prevMonth = $month > 1 ? $month - 1 : null;
$csrf = Auth::csrf();
$initials = mb_strtoupper(mb_substr((string) $user['name'], 0, 1));
$yearOptions = [$defaultYear + 1, $defaultYear, $defaultYear - 1, $defaultYear - 2];

$visibleRows = array_values(array_filter($matrix['rows'], static function (array $r) use ($ownerFilter, $user, $myOwners) {
    if ($ownerFilter === 'all' || $ownerFilter === '') {
        return true;
    }
    $owner = trim((string) ((isset($r['service']['owner_name']) ? $r['service']['owner_name'] : '')));
    if ($ownerFilter === '__mine__') {
        if (!empty($myOwners) && in_array($owner, $myOwners, true)) {
            return true;
        }
        return $owner !== '' && mb_stripos($owner, (string) $user['name']) !== false;
    }
    return $owner === $ownerFilter;
}));

$totalVisible = count($visibleRows);
$doneVisible  = 0;
foreach ($visibleRows as $r) {
    if ($r['months'][$month] !== null) {
        $doneVisible++;
    }
}
$pendingVisible = $totalVisible - $doneVisible;
$pctDone = $totalVisible > 0 ? (int) round(($doneVisible / $totalVisible) * 100) : 0;

function fmtCell($n) {
    if ($n === null) {
        return '';
    }
    return fmod((float) $n, 1.0) === 0.0
        ? (string) (int) round((float) $n)
        : rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
}

function fmtDisp($n) {
    return fmod((float) $n, 1.0) === 0.0
        ? number_format((float) $n, 0)
        : number_format((float) $n, 2);
}
?>
<!doctype html>
<html lang="th" data-theme="dark">
<head>
  <?= DataStorm::head('บันทึกสถิติรายเดือน · DATASTORM', ['css' => 'dist/datastorm.css']) ?>
  <?php if (!isset($_REQUEST['view'])): ?>
  <script>(function(){try{if(localStorage.getItem('ds-pref-monthly-view')==='grid'){var u=new URL(location.href);u.searchParams.set('view','grid');location.replace(u.toString());}}catch (e $_e){}})();</script>
  <?php endif; ?>
  <style>
    /* 12-month grid styles */
    .ita-grid-wrap { width: 100%; overflow-x: auto; }
    .ita-grid { width: 100%; border-collapse: collapse; font-size: var(--ds-text-xs); }
    .ita-grid th, .ita-grid td { padding: 0.45rem 0.5rem; white-space: nowrap; border-bottom: 1px solid var(--ds-border); }
    .ita-grid th:not(:last-child), .ita-grid td:not(:last-child) { border-right: 1px solid var(--ds-border); }
    .ita-grid thead th { background: var(--ds-surface-2); color: var(--ds-muted-foreground); font-weight: 600; text-align: right; }
    .ita-grid thead th.is-left { text-align: left; }
    .ita-grid .is-sticky { position: sticky; left: 0; z-index: 2; background: var(--ds-surface-1); min-width: 15.5rem; max-width: 19rem; white-space: normal; }
    @media (max-width: 767px) {
      .ita-grid .is-sticky { min-width: 10.5rem; max-width: 12.5rem; }
    }
    .ita-grid thead .is-sticky, .ita-grid tfoot .is-sticky { background: var(--ds-surface-2); z-index: 3; }
    .ita-grid tbody tr:hover td, .ita-grid tbody tr:hover td.is-sticky { background: var(--ds-surface-2); }
    .ita-grid tbody tr.is-complete td,
    .ita-grid tbody tr.is-complete td.is-sticky {
      background: rgba(34, 197, 94, 0.12);
    }
    .ita-grid tbody tr.is-complete .is-auto {
      background: rgba(34, 197, 94, 0.2);
      color: #16a34a;
    }
    [data-theme="dark"] .ita-grid tbody tr.is-complete .is-auto {
      color: #4ade80;
    }
    .ita-grid tbody tr.is-complete .ita-cell-in {
      background: rgba(34, 197, 94, 0.14);
    }
    .ita-grid .is-auto { background: color-mix(in srgb, var(--ds-primary) 6%, var(--ds-surface-1)); font-weight: 600; font-variant-numeric: tabular-nums; text-align: right; }
    .ita-grid thead .is-auto { background: color-mix(in srgb, var(--ds-primary) 12%, var(--ds-surface-2)); color: var(--ds-primary); }
    .ita-cell-in { width: 4.75rem; height: 2rem; padding: 0 0.45rem; text-align: right; font-size: var(--ds-text-xs); font-variant-numeric: tabular-nums; background: var(--ds-surface-2); border: 0; border-radius: var(--ds-radius-sm); color: var(--ds-foreground); }
    .ita-cell-in:focus { outline: 2px solid var(--ds-ring); background: var(--ds-surface-1); }

    /* Fix icon alignment inside tabs */
    .ds-tab { display: inline-flex; align-items: center; gap: 0.4rem; white-space: nowrap; }

    /* Full-width main area */
    .ds-ent-main { max-width: none; width: 100%; }

    /* Unified Filter + Progress Control Bar */
    .ita-controls-card {
      padding: 0.85rem 1.1rem;
      display: flex;
      flex-direction: column;
      gap: 0.65rem;
    }
    .ita-controls-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.6rem;
      flex-wrap: wrap;
    }
    .ita-page-actions {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
    .ita-export-btns {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
    }
    .ita-controls-card .ds-tabs__list {
      max-width: 100%;
      overflow-x: auto;
    }
    @media (max-width: 767px) {
      .ita-page-actions {
        width: 100%;
        flex-direction: column;
        align-items: stretch;
        gap: 0.5rem;
      }
      .ita-mode-tabs {
        width: 100%;
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
      .ita-mode-tabs .ds-tab {
        justify-content: center;
        padding: 0.45rem 0.5rem;
        font-size: var(--ds-text-xs);
        min-height: 38px;
      }
      .ita-export-btns {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
      }
      .ita-export-btns > button:first-child {
        grid-column: 1 / -1;
      }
      .ita-export-btns .ds-btn {
        width: 100%;
        justify-content: center;
        min-height: 38px;
      }
      .ita-controls-card { padding: 0.75rem; gap: 0.6rem; }
      .ita-controls-card form { width: 100%; display: grid; grid-template-columns: 1fr 1fr; gap: 0.45rem; }
      .ita-controls-card form select:last-child { grid-column: 1 / -1; }
      .ita-controls-card .ds-select--pill {
        width: 100%;
        font-size: var(--ds-text-xs);
        height: 2.15rem;
      }
      .ita-controls-right { width: 100%; flex-direction: column; align-items: stretch; }
      #todo-search { width: 100% !important; height: 2.25rem !important; }
      .ita-controls-card .ds-tabs__list {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
      }
      .ita-controls-card .ds-tab {
        justify-content: center;
        padding: 0.4rem 0.25rem;
        font-size: 0.72rem;
        min-height: 36px;
      }
      .ita-sticky-save {
        position: sticky;
        bottom: 0;
        margin-inline: -0.875rem;
        margin-bottom: -1.5rem;
        padding: 0.65rem 0.875rem calc(0.65rem + var(--ds-safe-bottom));
        border-radius: 0;
        border-left: 0;
        border-right: 0;
        border-bottom: 0;
        background: var(--ds-surface-1);
        gap: 0.4rem;
      }
      .ita-sticky-hint { display: none; }
      .ita-sticky-save .ds-btn--primary {
        width: 100%;
        justify-content: center;
        min-height: 42px;
      }
    }

    /* Linear / Notion Grouped Vertical Checklist */
    .ita-todo-list {
      display: flex;
      flex-direction: column;
      gap: 0.9rem;
    }
    .ita-group {
      background: var(--ds-surface-1);
      border: 1px solid var(--ds-border);
      border-radius: var(--ds-radius-lg);
      overflow: hidden;
    }
    .ita-group__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      padding: 0.7rem 1.1rem;
      background: var(--ds-surface-2);
      cursor: pointer;
      list-style: none;
      user-select: none;
    }
    .ita-group__head::-webkit-details-marker { display: none; }
    .ita-group__chev { transition: transform 150ms ease; color: var(--ds-muted-foreground); }
    .ita-group[open] .ita-group__chev { transform: rotate(90deg); }
    .ita-group__title {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      font-size: var(--ds-text-sm);
      font-weight: 600;
      color: var(--ds-foreground);
    }
    .ita-group__pill {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.2rem 0.65rem;
      border-radius: var(--ds-radius-full);
      background: var(--ds-surface-3);
      color: var(--ds-muted-foreground);
      font-size: var(--ds-text-xs);
      font-weight: 600;
      font-variant-numeric: tabular-nums;
    }
    .ita-group__pill.is-all-done {
      background: rgba(34, 197, 94, 0.16);
      color: #16a34a;
    }
    [data-theme="dark"] .ita-group__pill.is-all-done { color: #4ade80; }
    .ita-group__body {
      display: flex;
      flex-direction: column;
    }
    .ita-todo-item {
      display: grid;
      grid-template-columns: 1.5rem minmax(0, 1fr) 10.5rem 13.5rem;
      align-items: center;
      gap: 0.45rem 1rem;
      padding: 0.85rem 1.2rem;
      border-top: 1px solid color-mix(in srgb, var(--ds-foreground) 5%, transparent);
      border-left: 3px solid rgba(225, 29, 72, 0.42);
      background: var(--ds-surface-1);
      transition: background-color 150ms ease, border-left-color 150ms ease;
    }
    .ita-todo-item:hover {
      background: var(--ds-surface-2);
    }
    .ita-todo-item:focus-within {
      background: var(--ds-surface-1);
      border-left-color: rgba(225, 29, 72, 0.72);
    }
    .ita-todo-item.is-done {
      border-left-color: rgba(22, 163, 74, 0.65);
      background: color-mix(in srgb, #16a34a 2.5%, var(--ds-surface-1));
    }
    .ita-todo-item.is-done:hover {
      background: color-mix(in srgb, #16a34a 4.5%, var(--ds-surface-1));
    }
    .ita-todo-item[hidden] { display: none; }
    .ita-todo-check {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 1.45rem;
      height: 1.45rem;
      border-radius: var(--ds-radius-full);
      background: rgba(225, 29, 72, 0.08);
      color: #e11d48;
      flex: none;
    }
    [data-theme="dark"] .ita-todo-check { background: rgba(251, 113, 133, 0.14); color: #fda4af; }
    .ita-todo-item.is-done .ita-todo-check {
      background: rgba(22, 163, 74, 0.11);
      color: #15803d;
    }
    [data-theme="dark"] .ita-todo-item.is-done .ita-todo-check { background: rgba(74, 222, 128, 0.14); color: #4ade80; }
    .ita-todo-icon-done { display: none; }
    .ita-todo-icon-pending { display: inline-flex; }
    .ita-todo-item.is-done .ita-todo-icon-done { display: inline-flex; }
    .ita-todo-item.is-done .ita-todo-icon-pending { display: none; }
    .ita-todo-info {
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 0.15rem;
    }
    .ita-todo-title {
      font-size: 0.9rem;
      font-weight: 500;
      line-height: 1.35;
      color: var(--ds-foreground);
    }
    .ita-todo-sub {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.35rem 0.65rem;
      font-size: var(--ds-text-xs);
      color: var(--ds-muted-foreground);
    }
    .ita-todo-stats {
      display: flex;
      flex-direction: column;
      align-items: flex-end;
      gap: 0.1rem;
      font-size: var(--ds-text-xs);
      color: var(--ds-muted-foreground);
      font-variant-numeric: tabular-nums;
      white-space: nowrap;
    }
    .ita-todo-stats strong { color: var(--ds-foreground); font-weight: 500; }
    .ita-todo-controls {
      display: flex;
      align-items: center;
      gap: 0.35rem;
    }
    .ita-todo-in {
      flex: 1;
      min-width: 0;
      height: 2.35rem;
      padding: 0 0.75rem;
      text-align: right;
      font-size: var(--ds-text-sm);
      font-weight: 600;
      font-variant-numeric: tabular-nums;
      background: var(--ds-surface-1);
      border: 1px solid color-mix(in srgb, var(--ds-foreground) 13%, transparent);
      border-radius: var(--ds-radius-md);
      color: var(--ds-foreground);
      transition: border-color 140ms ease, box-shadow 140ms ease;
    }
    .ita-todo-in::placeholder {
      color: var(--ds-muted-foreground);
      font-weight: 400;
      font-size: var(--ds-text-xs);
      opacity: 0.5;
    }
    .ita-todo-in:focus {
      outline: none;
      border-color: var(--ds-foreground);
      box-shadow: 0 0 0 3px color-mix(in srgb, var(--ds-foreground) 7%, transparent);
    }
    .ita-todo-foot {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.35rem;
    }
    .ita-todo-foot:empty { display: none; }
    @media (max-width: 899px) {
      .ita-todo-item {
        grid-template-columns: 1.45rem minmax(0, 1fr);
        padding: 0.75rem 0.85rem;
        row-gap: 0.45rem;
      }
      .ita-todo-stats {
        grid-column: 2;
        flex-direction: row;
        align-items: center;
        gap: 0.75rem;
      }
      .ita-todo-controls { grid-column: 2; }
    }
    .ita-diff {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.25rem 0.6rem;
      border-radius: var(--ds-radius-sm);
      font-size: var(--ds-text-xs);
      font-weight: 500;
      font-variant-numeric: tabular-nums;
      line-height: 1.35;
    }
    .ita-diff--up { color: #16a34a; background: rgba(34, 197, 94, 0.14); }
    [data-theme="dark"] .ita-diff--up { color: #4ade80; }
    .ita-diff--down { color: var(--ds-muted-foreground); background: var(--ds-surface-2); }
    .ita-diff--warn { color: #dc2626; background: rgba(239, 68, 68, 0.14); }
    [data-theme="dark"] .ita-diff--warn { color: #f87171; }
    .ita-fx-btn {
      font-family: var(--ds-font-mono);
      font-style: italic;
      font-weight: 600;
      min-width: 2.3rem;
      height: 2.3rem;
      border-radius: var(--ds-radius-md) !important;
      background: var(--ds-background);
      border: 1px solid color-mix(in srgb, var(--ds-foreground) 12%, transparent);
    }
    .ita-fx-btn.is-active {
      background: var(--ds-primary);
      color: var(--ds-primary-foreground);
      border-color: var(--ds-primary);
    }
    .ita-diff--fx { color: var(--ds-primary); background: var(--ds-surface-2); }
    .ita-progress-green .ds-progress__bar { background: #16a34a; }
    [data-theme="dark"] .ita-progress-green .ds-progress__bar { background: #4ade80; }
    .ita-sticky-save {
      position: sticky;
      bottom: 0.75rem;
      z-index: 15;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 0.75rem;
      padding: 0.85rem 1.15rem;
      border-radius: var(--ds-radius-lg);
      background: color-mix(in srgb, var(--ds-surface-1) 88%, transparent);
      backdrop-filter: blur(12px);
      -webkit-backdrop-filter: blur(12px);
      border: 1px solid color-mix(in srgb, var(--ds-foreground) 12%, transparent);
    }
    @media (max-width: 767px) {
      .ita-sticky-save {
        bottom: 0;
        margin-inline: -0.875rem;
        margin-bottom: -1.5rem;
        padding: 0.65rem 0.875rem calc(0.65rem + var(--ds-safe-bottom));
        border-radius: 0;
        border: 0;
        border-top: 1px solid color-mix(in srgb, var(--ds-foreground) 10%, transparent);
        background: var(--ds-surface-1);
        backdrop-filter: none;
        gap: 0.4rem;
      }
      .ita-sticky-hint { display: none; }
      .ita-sticky-save .ds-btn--primary {
        width: 100%;
        justify-content: center;
        min-height: 44px;
      }
    }
  </style>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <div class="ds-ent-shell">
    <?= WorkspaceStore::renderShellHeader($wsAll, $wsCurrent, $user, $csrf, '../') ?>

    <div class="ds-ent-body">
      <?= WorkspaceStore::renderMainSidebar($wsCurrent, 'monthly', $yearBe, $month, '../') ?>

      <main class="ds-ent-main">
        <div class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-md-stack">
          <div>
            <h1 class="ds-text-xl" style="margin:0">
              <?= $viewMode === 'todo' ? ('รายการที่ต้องกรอก · เดือน' . StatsService::MONTHS[$month] . ' พ.ศ. ' . $yearBe) : ('ตารางบันทึกสถิติ 12 เดือน · พ.ศ. ' . $yearBe) ?>
            </h1>
            <p class="ds-text-sm ds-text-muted" style="margin:0.2rem 0 0">แยกหน้าที่ตามผู้รับผิดชอบ · คำนวณส่วนต่างและผลรวมให้อัตโนมัติ</p>
          </div>
          <div class="ita-page-actions">
            <div class="ds-tabs__list ita-mode-tabs" role="group" aria-label="สลับโหมดการบันทึก">
              <a class="ds-tab <?= $viewMode === 'todo' ? 'is-active' : '' ?>" href="monthly.php?view=todo&amp;year=<?= $yearBe ?>&amp;month=<?= $month ?>&amp;owner=<?= urlencode($ownerFilter) ?>"><?= DataStorm::icon('check-circle', ['size' => 'sm']) ?> รายการที่ต้องกรอก</a>
              <a class="ds-tab <?= $viewMode === 'grid' ? 'is-active' : '' ?>" href="monthly.php?view=grid&amp;year=<?= $yearBe ?>&amp;month=<?= $month ?>&amp;owner=<?= urlencode($ownerFilter) ?>"><?= DataStorm::icon('calendar', ['size' => 'sm']) ?> ตาราง 12 เดือน</a>
            </div>
            <div class="ita-export-btns">
              <button type="button" class="ds-btn ds-btn--primary ds-btn--sm" data-ds-toggle="dialog" data-ds-target="#add-service-dialog">
                <?= DataStorm::icon('plus', ['size' => 'sm']) ?> เพิ่มรายการ
              </button>
              <a class="ds-btn ds-btn--secondary ds-btn--sm" href="export_pdf.php?ws=<?= urlencode((string) $wsCurrent['id']) ?>&amp;year=<?= $yearBe ?>" target="_blank" rel="noopener">
                <?= DataStorm::icon('file', ['size' => 'sm']) ?> ส่งออก PDF
              </a>
              <a class="ds-btn ds-btn--secondary ds-btn--sm" href="../index.php?year=<?= $yearBe ?>&amp;export=csv">
                <?= DataStorm::icon('download', ['size' => 'sm']) ?> ส่งออก CSV
              </a>
            </div>
          </div>
        </div>

        <!-- Unified Filter + Progress bar -->
        <div class="ds-card ita-controls-card">
          <div class="ita-controls-row">
            <form method="get" class="ds-row ds-gap-2" style="flex-wrap:wrap">
              <input type="hidden" name="view" value="<?= DataStorm::esc($viewMode) ?>">
              <select class="ds-select ds-select--pill" name="year" aria-label="เลือกปี พ.ศ." onchange="this.form.submit()">
                <?php foreach ($yearOptions as $y): ?>
                  <option value="<?= $y ?>" <?= $y === $yearBe ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($viewMode === 'todo'): ?>
                <select class="ds-select ds-select--pill" name="month" aria-label="เลือกเดือน" onchange="this.form.submit()">
                  <?php foreach (StatsService::MONTHS as $mNum => $mName): ?>
                    <option value="<?= $mNum ?>" <?= $mNum === $month ? 'selected' : '' ?>>เดือน<?= $mName ?></option>
                  <?php endforeach; ?>
                </select>
              <?php endif; ?>
              <select class="ds-select ds-select--pill" name="owner" aria-label="กรองตามผู้รับผิดชอบ" onchange="this.form.submit()">
                <option value="all" <?= $ownerFilter === 'all' ? 'selected' : '' ?>>ผู้รับผิดชอบ: ทั้งหมด</option>
                <option value="__mine__" <?= $ownerFilter === '__mine__' ? 'selected' : '' ?>>เฉพาะงานของฉัน (<?= DataStorm::esc(!empty($myOwners) ? implode(', ', $myOwners) : (string) $user['name']) ?>)</option>
                <?php foreach ($matrix['owners'] as $ow): ?>
                  <option value="<?= DataStorm::esc($ow) ?>" <?= $ownerFilter === $ow ? 'selected' : '' ?>><?= DataStorm::esc($ow) ?></option>
                <?php endforeach; ?>
              </select>
            </form>

            <?php if ($viewMode === 'todo'): ?>
              <div class="ds-row ds-gap-2 ita-controls-right" style="flex-wrap:wrap">
                <input type="search" class="ds-input" id="todo-search" placeholder="ค้นหารายการบริการ..." style="width:12.5rem;height:2.2rem;font-size:var(--ds-text-xs);border-radius:var(--ds-radius-full)">
                <div class="ds-tabs__list" role="group" aria-label="กรองสถานะการกรอก" id="todo-status-filter">
                  <button type="button" class="ds-tab is-active" data-status="pending">ยังไม่ได้กรอก (<span id="cnt-pending"><?= $pendingVisible ?></span>)</button>
                  <button type="button" class="ds-tab" data-status="done">กรอกแล้ว (<span id="cnt-done"><?= $doneVisible ?></span>)</button>
                  <button type="button" class="ds-tab" data-status="all">ทั้งหมด (<?= $totalVisible ?>)</button>
                </div>
                <div class="ds-tabs__list" role="group" aria-label="มุมมองการแสดงผล" id="todo-layout-toggle">
                  <button type="button" class="ds-tab is-active" data-layout="list">List</button>
                  <button type="button" class="ds-tab" data-layout="card">Card</button>
                  <button type="button" class="ds-tab" data-layout="quiz">Quiz</button>
                </div>
                <?php if (!empty($wsCurrent['api_mappings']) && !$isCurMonthLocked): ?>
                  <button type="submit" form="sync-api-month-form" class="ds-btn ds-btn--secondary ds-btn--sm" style="height:2.2rem">
                    <?= DataStorm::icon('download', ['size' => 'sm']) ?> ดึงค่าจาก API
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>

          <?php if ($viewMode === 'todo'): ?>
            <div class="ds-stack" style="gap:0.35rem">
              <div class="ds-flex ds-items-center ds-justify-between ds-gap-2">
                <span class="ds-text-xs ds-text-muted">ความคืบหน้าเดือน<?= StatsService::MONTHS[$month] ?></span>
                <span class="ds-text-xs ds-text-muted" id="todo-progress-text">กรอกแล้ว <?= $doneVisible ?> / <?= $totalVisible ?> รายการ (<?= $pctDone ?>%)</span>
              </div>
              <div class="ds-progress ita-progress-green" style="height:0.425rem">
                <div class="ds-progress__bar" id="todo-progress-bar" style="width:<?= $pctDone ?>%"></div>
              </div>
            </div>
          <?php endif; ?>
        </div>

        <?php if (!$isAdmin && empty($allowedServiceIds)): ?>
          <?= DataStorm::alert('บัญชีของคุณยังไม่ได้จับคู่กับผู้รับผิดชอบรายการใด — สามารถดูข้อมูลได้ทั้งหมด แต่ยังไม่สามารถแก้ไขตัวเลขได้ (ติดต่อผู้ดูแลระบบเพื่อจับคู่ผู้รับผิดชอบในหน้าตั้งค่า)', ['variant' => 'default', 'title' => 'โหมดดูอย่างเดียว', 'icon' => DataStorm::icon('info')]) ?>
        <?php endif; ?>
        <?php if ($isCurMonthLocked && $viewMode === 'todo'): ?>
          <?= DataStorm::alert('เดือน' . StatsService::MONTHS[$month] . ' พ.ศ. ' . $yearBe . ' ถูกล็อกปิดยอดแล้ว' . ($isAdmin ? ' (ผู้ดูแลระบบสามารถแก้ไขหรือปลดล็อกได้ในหน้าตั้งค่า)' : ' (ดูอย่างเดียว — ติดต่อผู้ดูแลระบบเพื่อปลดล็อก)'), ['variant' => 'default', 'title' => 'ปิดยอดประจำเดือนแล้ว', 'icon' => DataStorm::icon('lock')]) ?>
        <?php endif; ?>
        <?php if ($error !== null): ?>
          <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'title' => 'เกิดข้อผิดพลาด', 'icon' => DataStorm::icon('x-circle')]) ?>
        <?php endif; ?>
        <?php if ($flash !== null): ?>
          <?= DataStorm::alert(DataStorm::esc($flash), ['variant' => 'success', 'title' => 'บันทึกสำเร็จ', 'icon' => DataStorm::icon('check-circle')]) ?>
        <?php endif; ?>

        <?php if ($viewMode === 'todo'): ?>
          <!-- ===================== LIST TO-DO MODE ===================== -->
          <?php if (!empty($wsCurrent['api_mappings']) && !$isCurMonthLocked): ?>
            <form method="post" id="sync-api-month-form" style="display:none">
              <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
              <input type="hidden" name="action" value="sync_api_month">
            </form>
          <?php endif; ?>
          <form method="post" class="ds-stack" style="gap:1rem" id="todo-form">
            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
            <input type="hidden" name="action" value="save_month">
            <input type="hidden" name="view" value="todo">
            <input type="hidden" name="year" value="<?= $yearBe ?>">
            <input type="hidden" name="month" value="<?= $month ?>">
            <input type="hidden" name="owner" value="<?= DataStorm::esc($ownerFilter) ?>">

            <?php
              $groupedRows = [];
              foreach ($visibleRows as $vr) {
                  $owKey = trim((string) ((isset($vr['service']['owner_name']) ? $vr['service']['owner_name'] : ''))) ?: 'ไม่ระบุผู้รับผิดชอบ';
                  $groupedRows[$owKey][] = $vr;
              }
            ?>
            <div class="ita-todo-list" id="todo-list">
              <?php foreach ($groupedRows as $owKey => $owItems): ?>
                <?php
                  $owUid = (string) ((isset($ownerUserMap[$owKey]) ? $ownerUserMap[$owKey] : ''));
                  $owHandle = ($owUid !== '' && isset($usersById[$owUid])) ? Auth::userHandle($usersById[$owUid]) : '';
                  $owDoneCount = 0;
                  foreach ($owItems as $oi) {
                      if ($oi['months'][$month] !== null) {
                          $owDoneCount++;
                      }
                  }
                  $owTotalCount = count($owItems);
                ?>
                <details class="ita-group" data-todo-group open>
                  <summary class="ita-group__head">
                    <span class="ita-group__title">
                      <?= DataStorm::icon('chevron-right', ['size' => 'sm', 'class' => 'ita-group__chev']) ?>
                      <?= DataStorm::icon('user', ['size' => 'sm', 'class' => 'ds-text-muted']) ?>
                      <span><?= DataStorm::esc($owKey) ?></span>
                      <?php if ($owHandle !== ''): ?>
                        <span class="ds-text-xs ds-text-muted" style="font-weight:400"><?= DataStorm::esc($owHandle) ?></span>
                      <?php endif; ?>
                    </span>
                    <span class="ita-group__pill <?= $owDoneCount === $owTotalCount ? 'is-all-done' : '' ?>" data-group-pill>
                      <?= $owDoneCount ?> / <?= $owTotalCount ?> รายการ
                    </span>
                  </summary>
                  <div class="ita-group__body">
                    <?php $simGroups = WorkspaceStore::groupSimilarServices($owItems, 80.0); ?>
                    <?php foreach ($simGroups as $sg): ?>
                      <?php if ($sg['is_group']): ?>
                        <details class="ds-subfolder" data-todo-subfolder open>
                          <summary class="ds-subfolder__head">
                            <span class="ds-subfolder__title">
                              <?= DataStorm::icon('chevron-right', ['size' => 'sm', 'class' => 'ds-subfolder__chev']) ?>
                              <?= DataStorm::icon('folder', ['size' => 'sm']) ?>
                              <span class="ds-subfolder__path">
                                <span class="ds-text-muted"><?= DataStorm::esc($owKey) ?> /</span>
                                <strong><?= DataStorm::esc($sg['label']) ?></strong>
                              </span>
                            </span>
                            <span class="ds-subfolder__meta"><?= count($sg['items']) ?> รายการ (<?= DataStorm::esc(implode(' / ', $sg['units'])) ?>)</span>
                          </summary>
                          <div class="ds-subfolder__body">
                      <?php endif; ?>
                    <?php foreach ($sg['items'] as $r): ?>
                      <?php
                        $s = $r['service'];
                        $sid = (int) $s['id'];
                        $curVal = $r['months'][$month];
                        $isDone = $curVal !== null;
                        $isFormulaCard = !empty($r['is_formula']);
                        $prevVal = $prevMonth !== null ? $r['months'][$prevMonth] : ((isset($prevDecMap[$sid]) ? $prevDecMap[$sid] : null));
                        $otherMonths = $r['total'] - ((isset($curVal) ? $curVal : 0.0));
                        $canEditTodoItem = !$isFormulaCard && ($isAdmin || (isset($allowedServiceIds[$sid]) && !$isCurMonthLocked));
                        $subLabel = $sg['is_group'] ? $sg['label'] : '';
                      ?>
                      <div class="ita-todo-item <?= $isDone ? 'is-done' : '' ?>"
                           data-todo-item
                           data-done="<?= $isDone ? '1' : '0' ?>"
                           data-formula-row="<?= $isFormulaCard ? '1' : '0' ?>"
                           data-editable="<?= $canEditTodoItem ? '1' : '0' ?>"
                           data-title="<?= DataStorm::esc((string) $s['name']) ?>"
                           data-unit="<?= DataStorm::esc((string) $s['unit']) ?>"
                           data-owner="<?= DataStorm::esc($owKey) ?>"
                           data-subpath="<?= DataStorm::esc($subLabel) ?>"
                           data-search="<?= DataStorm::esc(mb_strtolower((string) $s['name'] . ' ' . $owKey)) ?>"
                           data-prev="<?= $prevVal !== null ? DataStorm::esc((string) $prevVal) : '' ?>"
                           data-other="<?= DataStorm::esc((string) $otherMonths) ?>">
                        <span class="ita-todo-check" aria-hidden="true" title="<?= $isDone ? 'กรอกแล้ว' : 'รอลงข้อมูล' ?>">
                          <span class="ita-todo-icon-done"><?= DataStorm::icon('check', ['size' => 'sm']) ?></span>
                          <span class="ita-todo-icon-pending"><svg class="ds-icon ds-icon--sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 4v16"/><path d="M5.07 8l13.86 8"/><path d="M18.93 8 5.07 16"/></svg></span>
                        </span>

                        <div class="ita-todo-info">
                          <div class="ita-todo-title"><?= DataStorm::esc((string) $s['name']) ?></div>
                          <div class="ita-todo-sub">
                            <span class="ita-unit-badge">หน่วย: <?= DataStorm::esc((string) $s['unit']) ?></span>
                            <?php if ($isFormulaCard): ?>
                              <span style="font-family:var(--ds-font-mono);font-weight:600" data-todo-status-text>คำนวณอัตโนมัติ (<?= DataStorm::esc((string) ((isset($r['formula_expr']) ? $r['formula_expr'] : ''))) ?>)</span>
                            <?php endif; ?>
                          </div>
                          <div class="ita-todo-foot">
                            <span class="ita-diff ita-diff--fx" data-fx-preview hidden></span>
                            <span class="ita-diff" data-todo-diff hidden></span>
                          </div>
                        </div>

                        <div class="ita-todo-stats">
                          <?php if ($prevVal !== null): ?>
                            <span>เดือนก่อน <strong><?= fmtDisp($prevVal) ?></strong></span>
                          <?php endif; ?>
                          <span>รวมทั้งปี <strong data-todo-year><?= fmtDisp($r['total']) ?></strong></span>
                        </div>

                        <div class="ita-todo-controls">
                          <?php if ($isFormulaCard): ?>
                            <input
                              class="ita-todo-in"
                              type="text"
                              value="<?= DataStorm::esc(fmtCell($curVal)) ?>"
                              readonly
                              title="คำนวณอัตโนมัติจากสูตร <?= DataStorm::esc((string) ((isset($r['formula_expr']) ? $r['formula_expr'] : ''))) ?>"
                              style="opacity:0.85;cursor:default"
                              data-todo-input
                            >
                          <?php else: ?>
                            <?php $canEditTodo = $isAdmin || (isset($allowedServiceIds[$sid]) && !$isCurMonthLocked); ?>
                            <input
                              class="ita-todo-in"
                              type="number"
                              step="any"
                              min="0"
                              name="values[<?= $sid ?>]"
                              value="<?= DataStorm::esc(fmtCell($curVal)) ?>"
                              placeholder="กรอกจำนวน..."
                              <?= $canEditTodo ? '' : 'readonly title="' . ($isCurMonthLocked ? 'เดือนนี้ถูกล็อกปิดยอดแล้ว' : 'แก้ไขได้เฉพาะรายการที่ผูกกับบัญชีของคุณ') . '" style="opacity:0.75;cursor:not-allowed"' ?>
                              data-todo-input
                            >
                            <?php if ($canEditTodo): ?>
                              <button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ita-fx-btn" data-fx-toggle aria-pressed="false" title="โหมดสูตรคำนวณ (เช่น =120+85 หรือ =SUM(10,20))">fx</button>
                            <?php endif; ?>
                          <?php endif; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>
                      <?php if ($sg['is_group']): ?>
                          </div>
                        </details>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                </details>
              <?php endforeach; ?>
            </div>

            <div class="ds-card ds-text-muted ds-text-center ds-text-sm" id="todo-empty" style="padding:2.25rem" hidden>
              <div style="margin-bottom:0.5rem;color:var(--ds-success)"><?= DataStorm::icon('check-circle', ['size' => 'xl']) ?></div>
              กรอกครบทุกรายการในตัวกรองนี้แล้ว
            </div>

            <div class="ds-quiz" id="todo-quiz-stage" hidden></div>

            <div class="ita-sticky-save">
              <div class="ds-row ds-gap-3" style="flex-wrap:wrap">
                <span class="ds-text-xs" id="todo-dirty-count" style="font-weight:600;display:none"></span>
                <span class="ds-text-xs ds-text-muted ita-sticky-hint">
                  กด Enter เพื่อเลื่อนไปรายการถัดไป · ระบบเตือนอัตโนมัติเมื่อส่วนต่างเกิน ±50%
                </span>
              </div>
              <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit" id="todo-save-btn" hidden>
                <?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกสถิติเดือน<?= StatsService::MONTHS[$month] ?>
              </button>
            </div>
          </form>

        <?php else: ?>
          <!-- ===================== 12-MONTH GRID MODE ===================== -->
          <form method="post" class="ds-card" style="padding:0;overflow:hidden" id="ita-grid-form">
            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
            <input type="hidden" name="action" value="save_grid">
            <input type="hidden" name="view" value="grid">
            <input type="hidden" name="year" value="<?= $yearBe ?>">
            <input type="hidden" name="month" value="<?= $month ?>">
            <input type="hidden" name="owner" value="<?= DataStorm::esc($ownerFilter) ?>">

            <div class="ita-grid-wrap">
              <table class="ita-grid">
                <thead>
                  <tr>
                    <th class="is-left is-sticky">แถว · รายการบริการ / ผู้รับผิดชอบ</th>
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                      <th><span style="display:block;font-size:0.65rem;font-family:var(--ds-font-mono);opacity:0.55"><?= WorkspaceStore::MONTH_COLS[$m] ?></span><?= StatsService::MONTHS_SHORT[$m] ?></th>
                    <?php endfor; ?>
                    <?php foreach ($summaryCols as $cIdx => $cInfo): ?>
                      <th class="is-auto" title="สูตร: <?= DataStorm::esc((string) $cInfo['formula']) ?>">
                        <span style="display:block;font-size:0.65rem;font-family:var(--ds-font-mono);opacity:0.65"><?= WorkspaceStore::summaryColLetter($cIdx) ?> · fx</span>
                        <?= DataStorm::esc((string) $cInfo['label']) ?>
                      </th>
                    <?php endforeach; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php $gridGroups = WorkspaceStore::groupSimilarServices($visibleRows, 80.0, true); ?>
                  <?php foreach ($gridGroups as $gg): ?>
                    <?php if ($gg['is_group']): ?>
                      <tr class="ds-group-row">
                        <td colspan="<?= 13 + count($summaryCols) ?>">
                          <?= DataStorm::icon('folder', ['size' => 'sm']) ?>
                          <?= DataStorm::esc($gg['label']) ?>
                          <span class="ds-text-muted" style="font-weight:400"> · <?= count($gg['items']) ?> รายการ (<?= DataStorm::esc(implode(' / ', $gg['units'])) ?>)</span>
                        </td>
                      </tr>
                    <?php endif; ?>
                  <?php foreach ($gg['items'] as $r): ?>
                    <?php
                      $s = $r['service'];
                      $sid = (int) $s['id'];
                      $rowNum = (int) ((isset($r['row_num']) ? $r['row_num'] : 0));
                      $isFormulaRow = !empty($r['is_formula']);
                      $formulaExpr = (string) ((isset($r['formula_expr']) ? $r['formula_expr'] : ''));
                      $filled12 = true;
                      for ($cm = 1; $cm <= 12; $cm++) {
                          if ($r['months'][$cm] === null) {
                              $filled12 = false;
                              break;
                          }
                      }
                    ?>
                    <tr class="<?= $filled12 ? 'is-complete' : '' ?>" data-row-sid="<?= $sid ?>" data-row-num="<?= $rowNum ?>" data-prev-q4="<?= DataStorm::esc((string) $r['prev_q4']) ?>"<?= $isFormulaRow ? ' data-formula-expr="' . DataStorm::esc($formulaExpr) . '"' : '' ?>>
                      <td class="is-sticky">
                        <strong style="font-size:var(--ds-text-sm)"><span class="ds-text-xs ds-text-muted" style="font-family:var(--ds-font-mono);margin-right:0.35rem"><?= $rowNum ?></span><?= DataStorm::esc((string) $s['name']) ?></strong>
                        <span class="ds-table__sub">
                          <?php if ($isFormulaRow): ?>
                            <span style="font-family:var(--ds-font-mono);font-weight:600">fx <?= DataStorm::esc($formulaExpr) ?></span> <span class="ita-unit-badge">หน่วย: <?= DataStorm::esc((string) $s['unit']) ?></span>
                          <?php else: ?>
                            <?= DataStorm::esc((string) ($s['owner_name'] ?: 'ไม่ระบุผู้รับผิดชอบ')) ?> <span class="ita-unit-badge">หน่วย: <?= DataStorm::esc((string) $s['unit']) ?></span>
                          <?php endif; ?>
                        </span>
                      </td>
                      <?php for ($m = 1; $m <= 12; $m++): ?>
                        <td>
                          <?php if ($isFormulaRow): ?>
                            <input class="ita-cell-in" type="text" value="<?= DataStorm::esc(fmtCell($r['months'][$m])) ?>" readonly title="คำนวณอัตโนมัติจากสูตร <?= DataStorm::esc($formulaExpr) ?>" data-m="<?= $m ?>" data-formula-cell="1" style="opacity:0.85;font-weight:600;background:var(--ds-surface-2);cursor:default">
                          <?php else: ?>
                            <?php $canEditCell = $isAdmin || (isset($allowedServiceIds[$sid]) && !isset($monthLocks[$m])); ?>
                            <input class="ita-cell-in" type="number" step="any" min="0" name="grid[<?= $sid ?>][<?= $m ?>]" value="<?= DataStorm::esc(fmtCell($r['months'][$m])) ?>" placeholder="—" data-m="<?= $m ?>"<?= $canEditCell ? '' : ' readonly title="ล็อกปิดยอดหรือไม่มีสิทธิ์แก้ไข" style="opacity:0.7;cursor:not-allowed"' ?>>
                          <?php endif; ?>
                        </td>
                      <?php endfor; ?>
                      <?php foreach ($summaryCols as $cIdx => $cInfo): ?>
                        <?php $sVal = (isset($r['summary_vals'][$cIdx]) ? $r['summary_vals'][$cIdx] : null); ?>
                        <td class="is-auto" data-summary-col="<?= $cIdx ?>" title="สูตร: <?= DataStorm::esc((string) $cInfo['formula']) ?>"><?= $sVal !== null ? fmtDisp($sVal) : '—' ?></td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endforeach; ?>
                  <?php endforeach; ?>
                </tbody>
                <tfoot>
                  <tr style="background:var(--ds-surface-2);font-weight:600">
                    <td class="is-sticky">รวมทั้งหมด (คำนวณอัตโนมัติ)</td>
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                      <?php
                        $mColSum = 0.0;
                        foreach ($visibleRows as $vr) {
                            if (!empty($vr['is_formula'])) {
                                continue;
                            }
                            if (isset($vr['months'][$m]) && $vr['months'][$m] !== null) {
                                $mColSum += (float) $vr['months'][$m];
                            }
                        }
                      ?>
                      <td class="ds-num" data-col-sum="<?= $m ?>"><?= fmtDisp($mColSum) ?></td>
                    <?php endfor; ?>
                    <?php foreach ($summaryCols as $cIdx => $cInfo): ?>
                      <?php
                        $isNonSummableCol = (bool) preg_match('/\b(AVERAGE|AVG|MIN|MAX)\s*\(/i', (string) ((isset($cInfo['formula']) ? $cInfo['formula'] : '')));
                        $colSum = 0.0;
                        if (!$isNonSummableCol) {
                            foreach ($visibleRows as $vr) {
                                if (!empty($vr['is_formula'])) {
                                    continue;
                                }
                                $colSum += (float) ((isset($vr['summary_vals'][$cIdx]) ? $vr['summary_vals'][$cIdx] : 0));
                            }
                        }
                      ?>
                      <td class="is-auto" data-summary-sum="<?= $cIdx ?>"><?= $isNonSummableCol ? '—' : fmtDisp($colSum) ?></td>
                    <?php endforeach; ?>
                  </tr>
                </tfoot>
              </table>
            </div>

            <div class="ds-form-footer" style="padding:1rem">
              <span class="ds-text-xs ds-text-muted">ผู้บันทึก: <?= DataStorm::esc((string) $user['name']) ?> · ปีงบประมาณคำนวณจาก ต.ค.–ธ.ค. ปีก่อน + ม.ค.–ก.ย. ปีนี้</span>
              <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit" id="grid-save-btn" hidden>
                <?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกตารางสถิติทั้งหมด
              </button>
            </div>
          </form>
        <?php endif; ?>
      </main>
    </div>
    <?= WorkspaceStore::renderFooter() ?>
  </div>
  <?php
    $unitOptions = ['คน', 'ครั้ง', 'เล่ม', 'เรื่อง', 'ชิ้น', 'ภาพ', 'รายการ', 'ชั่วโมง'];
    $unitHtml = '';
    foreach ($unitOptions as $uo) {
        $unitHtml .= '<option value="' . DataStorm::esc($uo) . '">' . DataStorm::esc($uo) . '</option>';
    }
    $unitHtml .= '<option value="__custom__">อื่น ๆ (ระบุเอง)...</option>';

    $ownerChoiceList = [];
    foreach ($matrix['owners'] as $ow) {
        $owUid = (string) ((isset($ownerUserMap[$ow]) ? $ownerUserMap[$ow] : ''));
        $owH = ($owUid !== '' && isset($usersById[$owUid])) ? ' · ' . Auth::userHandle($usersById[$owUid]) : '';
        $ownerChoiceList[$ow] = $ow . $owH;
    }
    foreach ($usersById as $uRow) {
        $uName = (string) $uRow['name'];
        if (!isset($ownerChoiceList[$uName])) {
            $ownerChoiceList[$uName] = $uName . ' · ' . Auth::userHandle($uRow);
        }
    }
    $defaultOwnerChoice = !empty($myOwners) ? $myOwners[0] : (string) $user['name'];
    $ownerHtml = '';
    foreach ($ownerChoiceList as $owVal => $owLbl) {
        $sel = $owVal === $defaultOwnerChoice ? ' selected' : '';
        $ownerHtml .= '<option value="' . DataStorm::esc($owVal) . '"' . $sel . '>' . DataStorm::esc($owLbl) . '</option>';
    }
    $ownerHtml .= '<option value="__custom__">ระบุชื่อผู้รับผิดชอบใหม่...</option>';

    $addSvcBody = '<form method="post" class="ds-stack" style="gap:1rem">'
        . '<input type="hidden" name="csrf" value="' . DataStorm::esc($csrf) . '">'
        . '<input type="hidden" name="action" value="add_service">'
        . '<input type="hidden" name="view" value="' . DataStorm::esc($viewMode) . '">'
        . '<input type="hidden" name="year" value="' . $yearBe . '">'
        . '<input type="hidden" name="month" value="' . $month . '">'
        . '<input type="hidden" name="owner" value="' . DataStorm::esc($ownerFilter) . '">'
        . '<div class="ds-field">'
        . '<label class="ds-label" for="svc_name">ชื่อรายการบริการ</label>'
        . '<input class="ds-input" id="svc_name" name="svc_name" placeholder="เช่น บริการห้องประชุมกลุ่มย่อย" required>'
        . '</div>'
        . '<div class="ds-grid ds-grid-cols-2" style="gap:0.85rem">'
        . '<div class="ds-field">'
        . '<label class="ds-label" for="svc_unit">หน่วยนับ</label>'
        . '<select class="ds-select" id="svc_unit" name="svc_unit" onchange="var c=document.getElementById(\'svc_unit_custom\');if(c){c.hidden=this.value!==\'__custom__\';if(!c.hidden)c.focus();}">' . $unitHtml . '</select>'
        . '<input class="ds-input" id="svc_unit_custom" name="svc_unit_custom" placeholder="ระบุหน่วยนับ..." hidden>'
        . '</div>'
        . '<div class="ds-field">'
        . '<label class="ds-label" for="svc_owner">ผู้รับผิดชอบ</label>'
        . '<select class="ds-select" id="svc_owner" name="svc_owner" onchange="var c=document.getElementById(\'svc_owner_custom\');if(c){c.hidden=this.value!==\'__custom__\';if(!c.hidden)c.focus();}">' . $ownerHtml . '</select>'
        . '<input class="ds-input" id="svc_owner_custom" name="svc_owner_custom" placeholder="ระบุชื่อผู้รับผิดชอบ..." hidden>'
        . '</div>'
        . '</div>'
        . '<div class="ds-row ds-gap-2" style="justify-content:flex-end;margin-top:0.25rem">'
        . '<button type="button" class="ds-btn ds-btn--ghost ds-btn--sm" data-ds-close>ยกเลิก</button>'
        . '<button class="ds-btn ds-btn--primary ds-btn--sm" type="submit">' . DataStorm::icon('plus', ['size' => 'sm']) . ' เพิ่มรายการ</button>'
        . '</div>'
        . '</form>';

    echo DataStorm::dialog('add-service-dialog', $addSvcBody, [
        'title' => 'เพิ่มรายการบริการใหม่',
        'desc'  => 'กำหนดชื่อรายการ หน่วยนับ และเลือกผู้รับผิดชอบสำหรับพื้นที่ทำงานนี้',
    ]);
  ?>
  <?= WorkspaceStore::renderCreateDialog($csrf, '../index.php') ?>

  <script>
    // To-Do Mode: live variance, anomaly warning (±50%), quick-fill, Enter-to-next, status filter.
    (() => {
      const list = document.getElementById('todo-list');
      if (!list) return;
      const filterGroup = document.getElementById('todo-status-filter');
      const searchInput = document.getElementById('todo-search');
      const dirtyEl = document.getElementById('todo-dirty-count');
      const saveBtn = document.getElementById('todo-save-btn');
      const emptyEl = document.getElementById('todo-empty');
      const cntPending = document.getElementById('cnt-pending');
      const cntDone = document.getElementById('cnt-done');
      const progText = document.getElementById('todo-progress-text');
      const progBar = document.getElementById('todo-progress-bar');
      const items = Array.from(list.querySelectorAll('[data-todo-item]'));
      const initialVals = new Map(items.map((el) => {
        const inp = el.querySelector('[data-todo-input]');
        return [el, inp ? inp.value.trim() : ''];
      }));
      const fmt = (n) => Number.isInteger(n) ? n.toLocaleString('en-US') : n.toLocaleString('en-US', { maximumFractionDigits: 2 });

      const updateDirty = () => {
        let changed = 0;
        items.forEach((el) => {
          const inp = el.querySelector('[data-todo-input]');
          if (inp && inp.value.trim() !== initialVals.get(el)) changed++;
        });
        if (saveBtn) saveBtn.hidden = changed === 0;
        if (!dirtyEl) return;
        if (changed > 0) {
          dirtyEl.style.display = 'inline';
          dirtyEl.textContent = 'แก้ไขแล้ว ' + changed + ' รายการ (ยังไม่บันทึก)';
        } else {
          dirtyEl.style.display = 'none';
        }
      };

      // Default to 'pending' if there are unfilled items, else 'all'.
      let activeStatus = items.some((el) => el.dataset.done === '0') ? 'pending' : 'all';

      // Safe Excel-like expression evaluator (supports + - * / () and SUM/AVERAGE/MIN/MAX/ROUND)
      const evalExpr = (raw) => {
        let s = String(raw || '').trim();
        if (s === '') return null;
        if (s.startsWith('=')) s = s.slice(1).trim();
        if (s === '') return null;
        // Expand basic Excel functions: SUM(a,b,...), AVERAGE(...), MIN(...), MAX(...), ROUND(x,d)
        const fnRe = /\b(SUM|AVERAGE|AVG|MIN|MAX|ROUND)\s*\(([^()]*)\)/i;
        let guard = 0;
        while (fnRe.test(s) && guard++ < 20) {
          s = s.replace(fnRe, (_, name, argsStr) => {
            const nums = argsStr.split(',').map((a) => evalArith(a)).filter((n) => n !== null);
            if (!nums.length) return '0';
            const fn = name.toUpperCase();
            if (fn === 'SUM') return String(nums.reduce((a, b) => a + b, 0));
            if (fn === 'AVERAGE' || fn === 'AVG') return String(nums.reduce((a, b) => a + b, 0) / nums.length);
            if (fn === 'MIN') return String(Math.min(...nums));
            if (fn === 'MAX') return String(Math.max(...nums));
            if (fn === 'ROUND') {
              const d = nums[1] !== undefined ? Math.round(nums[1]) : 0;
              const f = Math.pow(10, d);
              return String(Math.round(nums[0] * f) / f);
            }
            return '0';
          });
        }
        return evalArith(s);
      };

      const evalArith = (expr) => {
        const cleaned = String(expr || '').replace(/,/g, '').replace(/\s+/g, '');
        if (!cleaned || !/^[0-9+\-*/().]+$/.test(cleaned)) return null;
        try {
          const v = Function('"use strict"; return (' + cleaned + ')')();
          return (typeof v === 'number' && Number.isFinite(v) && v >= 0) ? Math.round(v * 100) / 100 : null;
        } catch {
          return null;
        }
      };

      const updateItem = (item) => {
        const inp = item.querySelector('[data-todo-input]');
        const diffEl = item.querySelector('[data-todo-diff]');
        const fxPreview = item.querySelector('[data-fx-preview]');
        const yearEl = item.querySelector('[data-todo-year]');
        const isFx = item.dataset.fx === '1';
        const raw = inp ? inp.value.trim() : '';
        const computed = isFx ? evalExpr(raw) : (raw !== '' && Number.isFinite(parseFloat(raw)) && parseFloat(raw) >= 0 ? parseFloat(raw) : null);
        const hasVal = computed !== null;
        const val = hasVal ? computed : 0;

        if (fxPreview) {
          if (isFx && raw !== '') {
            fxPreview.hidden = false;
            fxPreview.textContent = hasVal ? ('= ' + fmt(val)) : 'สูตรไม่ถูกต้อง';
          } else {
            fxPreview.hidden = true;
          }
        }

        item.dataset.done = hasVal ? '1' : '0';
        item.classList.toggle('is-done', hasVal);
        const stText = item.querySelector('[data-todo-status-text]');
        if (stText && item.dataset.formulaRow !== '1') {
          stText.textContent = hasVal ? 'กรอกแล้ว' : 'รอลงข้อมูล';
        }

        const other = parseFloat(item.dataset.other || '0') || 0;
        if (yearEl) yearEl.textContent = fmt(other + val);

        if (diffEl) {
          const prevStr = item.dataset.prev || '';
          if (!hasVal || prevStr === '') {
            diffEl.hidden = true;
          } else {
            const prev = parseFloat(prevStr);
            const delta = val - prev;
            const pct = prev > 0 ? Math.round((delta / prev) * 100) : (val > 0 ? 100 : 0);
            const absPct = Math.abs(pct);
            const isAnomaly = prev > 0 && absPct >= 50;
            diffEl.hidden = false;
            diffEl.className = 'ita-diff ' + (isAnomaly ? 'ita-diff--warn' : (delta > 0 ? 'ita-diff--up' : 'ita-diff--down'));

            if (delta === 0) {
              diffEl.textContent = 'เท่ากับเดือนก่อน (' + fmt(prev) + ')';
            } else if (isAnomaly && val === 0) {
              diffEl.textContent = 'เดือนก่อนมี ' + fmt(prev) + ' แต่เดือนนี้กรอก 0 — กรุณาตรวจเช็ก';
            } else if (isAnomaly && delta > 0) {
              diffEl.textContent = 'สูงกว่าเดือนก่อน +' + absPct + '% (เดิม ' + fmt(prev) + ') — กรุณาตรวจเช็ก';
            } else if (isAnomaly && delta < 0) {
              diffEl.textContent = 'ต่ำกว่าเดือนก่อน -' + absPct + '% (เดิม ' + fmt(prev) + ') — กรุณาตรวจเช็ก';
            } else if (delta > 0) {
              diffEl.textContent = 'เพิ่มขึ้นจากเดือนก่อน +' + fmt(delta) + (prev > 0 ? ' (+' + absPct + '%)' : '');
            } else {
              diffEl.textContent = 'ลดลงจากเดือนก่อน ' + fmt(delta) + (prev > 0 ? ' (-' + absPct + '%)' : '');
            }
          }
        }
      };

      const refreshGroups = () => {
        list.querySelectorAll('[data-todo-group]').forEach((grp) => {
          const gItems = Array.from(grp.querySelectorAll('[data-todo-item]'));
          const gDone = gItems.filter((el) => el.dataset.done === '1').length;
          const gShown = gItems.filter((el) => !el.hidden).length;
          grp.hidden = gShown === 0;
          const pill = grp.querySelector('[data-group-pill]');
          if (pill) {
            pill.textContent = gDone + ' / ' + gItems.length + ' รายการ';
            pill.classList.toggle('is-all-done', gItems.length > 0 && gDone === gItems.length);
          }
          grp.querySelectorAll('[data-todo-subfolder]').forEach((sub) => {
            const subShown = Array.from(sub.querySelectorAll('[data-todo-item]')).filter((el) => !el.hidden).length;
            sub.hidden = subShown === 0;
          });
        });
      };

      const layoutBar = document.getElementById('todo-layout-toggle');
      const quizStage = document.getElementById('todo-quiz-stage');
      let currentLayout = 'list';
      let quizQueue = [];
      let quizIdx = 0;

      const buildQuizQueue = () => {
        const editable = items.filter((el) => el.dataset.editable === '1');
        const pending = editable.filter((el) => el.dataset.done !== '1');
        quizQueue = pending.length > 0 ? pending : editable;
        if (quizIdx >= quizQueue.length) quizIdx = 0;
      };

      const renderQuiz = () => {
        if (!quizStage || currentLayout !== 'quiz') return;
        const emptyEl = document.getElementById('todo-empty');
        if (emptyEl) emptyEl.hidden = true;

        if (!quizQueue.length) {
          quizStage.innerHTML = '<div class="ds-quiz__done">'
            + '<div class="ds-text-sm ds-text-muted">ไม่มีรายการที่สามารถกรอกได้ในสิทธิ์ของคุณ</div>'
            + '<button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-quiz-exit>กลับไปมุมมอง List</button>'
            + '</div>';
          return;
        }
        if (quizIdx >= quizQueue.length) {
          const filledNow = quizQueue.filter((el) => {
            const inp = el.querySelector('[data-todo-input]');
            return inp && inp.value.trim() !== '';
          }).length;
          quizStage.innerHTML = '<div class="ds-quiz__done">'
            + '<div style="font-size:1.5rem;font-weight:700">ทำครบทั้งหมด ' + quizQueue.length + ' ข้อแล้ว!</div>'
            + '<p class="ds-text-sm ds-text-muted" style="margin:0">กรอกข้อมูลแล้ว ' + filledNow + ' / ' + quizQueue.length + ' รายการ — กดบันทึกเพื่อส่งข้อมูลเข้าสู่ระบบ</p>'
            + '<div class="ds-row ds-gap-2 ds-wrap" style="justify-content:center;margin-top:0.5rem">'
            + '<button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-quiz-restart>ทบทวนใหม่ตั้งแต่ข้อ 1</button>'
            + '<button type="submit" class="ds-btn ds-btn--primary">บันทึกสถิติทั้งหมด</button>'
            + '</div></div>';
          return;
        }

        const item = quizQueue[quizIdx];
        const origInput = item.querySelector('[data-todo-input]');
        const title = item.dataset.title || '';
        const unit = item.dataset.unit || '';
        const owner = item.dataset.owner || '';
        const subpath = item.dataset.subpath || '';
        const prevVal = item.dataset.prev || '';
        const otherVal = item.dataset.other || '0';
        const pct = Math.round(((quizIdx + 1) / quizQueue.length) * 100);
        const pathStr = subpath ? (owner + ' / ' + subpath) : owner;

        quizStage.innerHTML = ''
          + '<div class="ds-quiz__top">'
          + '  <span class="ds-quiz__step">ข้อที่ ' + (quizIdx + 1) + ' จาก ' + quizQueue.length + '</span>'
          + '  <span class="ds-quiz__path"><span></span></span>'
          + '</div>'
          + '<div class="ds-progress ita-progress-green" style="height:0.35rem"><div class="ds-progress__bar" style="width:' + pct + '%"></div></div>'
          + '<h2 class="ds-quiz__question"></h2>'
          + '<div class="ds-quiz__meta"></div>'
          + '<div class="ds-quiz__input-row">'
          + '  <input class="ds-quiz__input" id="quiz-active-input" type="number" step="any" min="0" placeholder="กรอกจำนวน (' + unit.replace(/"/g, '&quot;') + ')...">'
          + '</div>'
          + '<div class="ds-quiz__nav">'
          + '  <button type="button" class="ds-btn ds-btn--ghost ds-btn--sm" data-quiz-prev ' + (quizIdx === 0 ? 'disabled' : '') + '>← ข้อก่อนหน้า</button>'
          + '  <div class="ds-row ds-gap-2">'
          + '    <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-quiz-skip>ข้าม</button>'
          + '    <button type="button" class="ds-btn ds-btn--primary ds-btn--sm" data-quiz-next>' + (quizIdx === quizQueue.length - 1 ? 'เสร็จสิ้น ✓' : 'ถัดไป →') + '</button>'
          + '  </div>'
          + '</div>';

        quizStage.querySelector('.ds-quiz__path span').textContent = pathStr;
        quizStage.querySelector('.ds-quiz__question').textContent = title;
        const metaEl = quizStage.querySelector('.ds-quiz__meta');
        metaEl.textContent = '';
        const unitBadge = document.createElement('span');
        unitBadge.className = 'ita-unit-badge';
        unitBadge.textContent = 'หน่วย: ' + unit;
        metaEl.appendChild(unitBadge);
        const restMeta = (prevVal !== '' ? (' · เดือนก่อน: ' + Number(prevVal).toLocaleString('en-US')) : '') + ' · เดือนอื่นรวม: ' + Number(otherVal).toLocaleString('en-US');
        metaEl.appendChild(document.createTextNode(restMeta));

        const qInput = document.getElementById('quiz-active-input');
        if (qInput && origInput) {
          qInput.value = origInput.value;
          const syncToForm = () => {
            origInput.value = qInput.value;
            origInput.dispatchEvent(new Event('input', { bubbles: true }));
          };
          qInput.addEventListener('input', syncToForm);
          qInput.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter') {
              ev.preventDefault();
              syncToForm();
              quizIdx++;
              renderQuiz();
            }
          });
          setTimeout(() => qInput.focus(), 10);
        }
      };

      if (quizStage) {
        quizStage.addEventListener('click', (e) => {
          if (e.target.closest('[data-quiz-prev]')) {
            if (quizIdx > 0) { quizIdx--; renderQuiz(); }
          } else if (e.target.closest('[data-quiz-skip]') || e.target.closest('[data-quiz-next]')) {
            quizIdx++;
            renderQuiz();
          } else if (e.target.closest('[data-quiz-restart]')) {
            quizIdx = 0;
            renderQuiz();
          } else if (e.target.closest('[data-quiz-exit]')) {
            const listBtn = layoutBar ? layoutBar.querySelector('[data-layout="list"]') : null;
            if (listBtn) listBtn.click();
          }
        });
      }

      if (layoutBar) {
        const applyLayout = (mode) => {
          currentLayout = (mode === 'card' || mode === 'quiz') ? mode : 'list';
          const isQuiz = currentLayout === 'quiz';
          list.hidden = isQuiz;
          list.classList.toggle('is-card-view', currentLayout === 'card');
          if (quizStage) quizStage.hidden = !isQuiz;
          layoutBar.querySelectorAll('[data-layout]').forEach((b) => {
            b.classList.toggle('is-active', b.dataset.layout === currentLayout);
          });
          try { localStorage.setItem('ds_todo_layout', currentLayout); } catch (e) {}
          if (isQuiz) {
            buildQuizQueue();
            renderQuiz();
          } else {
            applyFilter();
          }
        };
        try {
          const savedLayout = localStorage.getItem('ds_todo_layout');
          if (savedLayout === 'card' || savedLayout === 'list' || savedLayout === 'quiz') applyLayout(savedLayout);
        } catch (e) {}
        layoutBar.addEventListener('click', (e) => {
          const btn = e.target.closest('[data-layout]');
          if (btn) applyLayout(btn.dataset.layout);
        });
      }

      const applyFilter = () => {
        let done = 0;
        let shown = 0;
        const q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        items.forEach((item) => {
          const isDone = item.dataset.done === '1';
          if (isDone) done++;
          const statusOk = activeStatus === 'all' || (activeStatus === 'done' ? isDone : !isDone);
          const searchOk = !q || (item.dataset.search || '').includes(q);
          const visible = statusOk && searchOk;
          item.hidden = !visible;
          if (visible) shown++;
        });
        refreshGroups();
        const total = items.length;
        const pending = total - done;
        const pct = total > 0 ? Math.round((done / total) * 100) : 0;
        if (cntPending) cntPending.textContent = String(pending);
        if (cntDone) cntDone.textContent = String(done);
        if (progText) progText.textContent = 'กรอกแล้ว ' + done + ' / ' + total + ' รายการ (' + pct + '%)';
        if (progBar) progBar.style.width = pct + '%';
        if (emptyEl) emptyEl.hidden = shown > 0;
        if (filterGroup) {
          filterGroup.querySelectorAll('.ds-tab').forEach((b) => {
            b.classList.toggle('is-active', b.dataset.status === activeStatus);
          });
        }
      };

      items.forEach(updateItem);
      applyFilter();

      list.addEventListener('input', (e) => {
        const item = e.target.closest('[data-todo-item]');
        if (!item) return;
        updateItem(item);
        // Update counters without hiding the row while user is typing in it.
        const done = items.filter((el) => el.dataset.done === '1').length;
        const total = items.length;
        const pct = total > 0 ? Math.round((done / total) * 100) : 0;
        if (cntPending) cntPending.textContent = String(total - done);
        if (cntDone) cntDone.textContent = String(done);
        if (progText) progText.textContent = 'กรอกแล้ว ' + done + ' / ' + total + ' รายการ (' + pct + '%)';
        if (progBar) progBar.style.width = pct + '%';
        refreshGroups();
        updateDirty();
      });

      if (searchInput) {
        searchInput.addEventListener('input', applyFilter);
      }

      const setFxMode = (item, on) => {
        const inp = item.querySelector('[data-todo-input]');
        const btn = item.querySelector('[data-fx-toggle]');
        if (!inp || !btn) return;
        if (!on && item.dataset.fx === '1') {
          const computed = evalExpr(inp.value);
          inp.value = computed !== null ? String(computed) : '';
        }
        item.dataset.fx = on ? '1' : '0';
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        inp.type = on ? 'text' : 'number';
        inp.placeholder = on ? '=120+85 หรือ =SUM(10,20)' : 'กรอกจำนวน...';
        if (on && inp.value !== '' && !inp.value.startsWith('=')) {
          inp.value = '=' + inp.value;
        }
        updateItem(item);
      };

      list.addEventListener('click', (e) => {
        const fxBtn = e.target.closest('[data-fx-toggle]');
        const item = e.target.closest('[data-todo-item]');
        if (!fxBtn || !item) return;
        const inp = item.querySelector('[data-todo-input]');
        if (!inp) return;
        const next = item.dataset.fx !== '1';
        setFxMode(item, next);
        inp.focus();
      });

      const todoForm = document.getElementById('todo-form');
      if (todoForm) {
        todoForm.addEventListener('submit', () => {
          items.forEach((item) => {
            if (item.dataset.fx === '1') setFxMode(item, false);
          });
        });
      }

      list.addEventListener('keydown', (e) => {
        if (e.key !== 'Enter' || !e.target.matches('[data-todo-input]')) return;
        e.preventDefault();
        const visibleInputs = items.filter((el) => !el.hidden).map((el) => el.querySelector('[data-todo-input]')).filter(Boolean);
        const idx = visibleInputs.indexOf(e.target);
        if (idx >= 0 && idx + 1 < visibleInputs.length) {
          visibleInputs[idx + 1].focus();
          visibleInputs[idx + 1].select();
        }
      });

      if (filterGroup) {
        filterGroup.addEventListener('click', (e) => {
          const btn = e.target.closest('.ds-tab');
          if (!btn) return;
          activeStatus = btn.dataset.status || 'all';
          applyFilter();
        });
      }
    })();

    // 12-Month Grid Mode live Excel formula recalculation (rows + dynamic summary columns)
    (() => {
      const form = document.getElementById('ita-grid-form');
      if (!form) return;
      const summaryCols = <?= json_encode(array_values($summaryCols), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      const baseInputCells = <?= json_encode($baseInputCellMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?> || {};
      const allFormulaRows = <?= json_encode($allFormulaRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?> || {};
      const monthCols = ['', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L'];
      const fmt = (n) => Number.isInteger(n) ? n.toLocaleString('en-US') : n.toLocaleString('en-US', { maximumFractionDigits: 2 });

      const evalSimpleArith = (raw) => {
        const cleaned = String(raw || '').replace(/\s+/g, '');
        if (!cleaned || !/^[0-9+\-*/().]+$/.test(cleaned)) return null;
        try {
          const v = Function('"use strict"; return (' + cleaned + ')')();
          return (typeof v === 'number' && Number.isFinite(v)) ? Math.round(v * 10000) / 10000 : null;
        } catch {
          return null;
        }
      };

      const hasReferencedData = (expr, cellMap) => {
        let foundRef = false;
        const rangeRe = /\b([A-Z])(\d+):([A-Z])(\d+)\b/g;
        let rm;
        while ((rm = rangeRe.exec(expr)) !== null) {
          foundRef = true;
          const c1 = rm[1].charCodeAt(0), c2 = rm[3].charCodeAt(0);
          const r1 = parseInt(rm[2], 10), r2 = parseInt(rm[4], 10);
          const cMin = Math.min(c1, c2), cMax = Math.max(c1, c2);
          const rMin = Math.min(r1, r2), rMax = Math.max(r1, r2);
          for (const k of Object.keys(cellMap)) {
            const km = k.match(/^([A-Z])(\d+)$/);
            if (!km) continue;
            const kc = km[1].charCodeAt(0), kr = parseInt(km[2], 10);
            if (kc >= cMin && kc <= cMax && kr >= rMin && kr <= rMax) return true;
          }
        }
        const stripped = expr.replace(/\b[A-Z]\d+:[A-Z]\d+\b/g, '');
        const singleRe = /\b([A-Z])(\d+)\b/g;
        let sm;
        while ((sm = singleRe.exec(stripped)) !== null) {
          foundRef = true;
          if (Object.prototype.hasOwnProperty.call(cellMap, sm[1] + sm[2])) return true;
        }
        return foundRef ? false : null;
      };

      const expandArgs = (argsStr, cellMap) => {
        const vals = [];
        argsStr.split(',').forEach((part) => {
          const p = part.trim();
          if (!p) return;
          const rangeM = p.match(/^([A-Z])(\d+):([A-Z])(\d+)$/);
          if (rangeM) {
            const c1 = rangeM[1].charCodeAt(0), c2 = rangeM[3].charCodeAt(0);
            const r1 = parseInt(rangeM[2], 10), r2 = parseInt(rangeM[4], 10);
            const cMin = Math.min(c1, c2), cMax = Math.max(c1, c2);
            const rMin = Math.min(r1, r2), rMax = Math.max(r1, r2);
            Object.keys(cellMap).forEach((k) => {
              const km = k.match(/^([A-Z])(\d+)$/);
              if (!km) return;
              const kc = km[1].charCodeAt(0), kr = parseInt(km[2], 10);
              if (kc >= cMin && kc <= cMax && kr >= rMin && kr <= rMax) vals.push(cellMap[k]);
            });
          } else if (/^[A-Z]\d+$/.test(p)) {
            vals.push(Object.prototype.hasOwnProperty.call(cellMap, p) ? cellMap[p] : 0);
          } else if (!Number.isNaN(Number(p))) {
            vals.push(Number(p));
          } else {
            const sub = p.replace(/\b([A-Z])(\d+)\b/g, (_, c, r) => {
              const k = c + r;
              return String(Object.prototype.hasOwnProperty.call(cellMap, k) ? cellMap[k] : 0);
            });
            const v = evalSimpleArith(sub);
            if (v !== null) vals.push(v);
          }
        });
        return vals;
      };

      const evalExcel = (rawExpr, cellMap, curMonth, curRow, prevQ4 = 0, nullWhenEmpty = false) => {
        let expr = String(rawExpr || '').trim();
        if (!expr) return null;
        if (expr.startsWith('=')) expr = expr.slice(1).trim();
        expr = expr.toUpperCase();
        expr = expr.replace(/\bPREV_Q4@?/g, String(prevQ4 || 0));
        if (curMonth) expr = expr.replace(/@(\d+)/g, (monthCols[curMonth] || 'A') + '$1');
        if (curRow) expr = expr.replace(/([A-Z])@/g, '$1' + String(curRow));
        if (nullWhenEmpty && hasReferencedData(expr, cellMap) === false) return null;
        const fnRe = /\b(SUM|AVERAGE|AVG|MIN|MAX|COUNT)\s*\(([^()]*)\)/;
        let guard = 0;
        while (fnRe.test(expr) && guard++ < 20) {
          expr = expr.replace(fnRe, (_, fn, argsStr) => {
            const vals = expandArgs(argsStr, cellMap);
            if (!vals.length) return '0';
            if (fn === 'SUM') return String(vals.reduce((a, b) => a + b, 0));
            if (fn === 'AVERAGE' || fn === 'AVG') return String(vals.reduce((a, b) => a + b, 0) / vals.length);
            if (fn === 'MIN') return String(Math.min(...vals));
            if (fn === 'MAX') return String(Math.max(...vals));
            if (fn === 'COUNT') return String(vals.length);
            return '0';
          });
        }
        expr = expr.replace(/\b([A-Z])(\d+)\b/g, (_, c, r) => {
          const k = c + r;
          return String(Object.prototype.hasOwnProperty.call(cellMap, k) ? cellMap[k] : 0);
        });
        const v = evalSimpleArith(expr);
        return v !== null ? Math.round(v * 100) / 100 : null;
      };

      const recalc = () => {
        const rows = Array.from(form.querySelectorAll('tbody tr[data-row-sid]'));
        // Start from full unfiltered base input cells so hidden source rows never wipe out formula rows
        const cellMap = Object.assign({}, baseInputCells);

        // 1. Overlay visible input cell values (including clearing a cell back to empty)
        rows.forEach((tr) => {
          const rn = parseInt(tr.dataset.rowNum || '0', 10);
          if (tr.dataset.formulaExpr || rn <= 0) return;
          tr.querySelectorAll('.ita-cell-in').forEach((inp) => {
            const m = parseInt(inp.dataset.m || '0', 10);
            if (m < 1 || m > 12) return;
            const k = monthCols[m] + rn;
            const raw = inp.value.trim();
            if (raw === '') {
              delete cellMap[k];
              return;
            }
            const v = parseFloat(raw);
            if (Number.isFinite(v) && v >= 0) {
              cellMap[k] = v;
            }
          });
        });

        // 2. Evaluate all formula rows until convergence (handles hidden intermediates & >2-deep chains)
        const formulaEntries = Object.entries(allFormulaRows).map(([rnStr, expr]) => [parseInt(rnStr, 10), expr]);
        const maxPasses = Math.min(Math.max(2, formulaEntries.length + 1), 10);
        for (let pass = 0; pass < maxPasses; pass++) {
          let changed = false;
          formulaEntries.forEach(([rn, expr]) => {
            if (!expr || rn <= 0) return;
            for (let m = 1; m <= 12; m++) {
              const k = monthCols[m] + rn;
              const val = evalExcel(expr, cellMap, m, null, 0, true);
              const prev = Object.prototype.hasOwnProperty.call(cellMap, k) ? cellMap[k] : null;
              if (val !== null) {
                if (prev === null || Math.abs(prev - val) > 1e-9) changed = true;
                cellMap[k] = val;
              } else if (prev !== null) {
                delete cellMap[k];
                changed = true;
              }
            }
          });
          if (!changed && pass > 0) break;
        }
        rows.forEach((tr) => {
          if (!tr.dataset.formulaExpr) return;
          const rn = parseInt(tr.dataset.rowNum || '0', 10);
          tr.querySelectorAll('.ita-cell-in').forEach((inp) => {
            const m = parseInt(inp.dataset.m || '0', 10);
            const k = monthCols[m] + rn;
            inp.value = Object.prototype.hasOwnProperty.call(cellMap, k) ? String(cellMap[k]) : '';
          });
        });

        // 3. Column sums (base rows only — no double-counting), row completion, and summary columns (M, N, O, ...)
        const colSums = Array(13).fill(0);
        const summarySums = summaryCols.map(() => 0);
        const isNonSummable = summaryCols.map((col) => /\b(AVERAGE|AVG|MIN|MAX)\s*\(/i.test(String(col.formula || '')));
        rows.forEach((tr) => {
          const rn = parseInt(tr.dataset.rowNum || '0', 10);
          const isFormulaTr = Boolean(tr.dataset.formulaExpr);
          const prevQ4 = parseFloat(tr.dataset.prevQ4 || '0') || 0;
          let filled = 0;
          for (let m = 1; m <= 12; m++) {
            const k = monthCols[m] + rn;
            if (Object.prototype.hasOwnProperty.call(cellMap, k)) {
              if (!isFormulaTr) colSums[m] += cellMap[k];
              filled++;
            }
          }
          tr.classList.toggle('is-complete', filled === 12);
          summaryCols.forEach((col, cIdx) => {
            const letter = String.fromCharCode(77 + cIdx);
            const val = evalExcel(col.formula, cellMap, null, rn, prevQ4, false);
            if (val !== null) {
              cellMap[letter + rn] = val;
              if (!isFormulaTr && !isNonSummable[cIdx]) summarySums[cIdx] += val;
            }
            const td = tr.querySelector('[data-summary-col="' + cIdx + '"]');
            if (td) td.textContent = val !== null ? fmt(val) : '—';
          });
        });

        for (let m = 1; m <= 12; m++) {
          const el = form.querySelector('[data-col-sum="' + m + '"]');
          if (el) el.textContent = fmt(colSums[m]);
        }
        summarySums.forEach((sum, cIdx) => {
          const el = form.querySelector('[data-summary-sum="' + cIdx + '"]');
          if (el) el.textContent = isNonSummable[cIdx] ? '—' : fmt(sum);
        });
      };
      form.addEventListener('input', recalc);
      recalc();

      // Only show Grid Save button when at least one editable cell is modified
      const gridSaveBtn = document.getElementById('grid-save-btn');
      if (gridSaveBtn) {
        const editableCells = Array.from(form.querySelectorAll('.ita-cell-in:not([readonly])'));
        const initCells = new Map(editableCells.map((inp) => [inp, inp.value.trim()]));
        const checkGridDirty = () => {
          const isDirty = editableCells.some((inp) => inp.value.trim() !== initCells.get(inp));
          gridSaveBtn.hidden = !isDirty;
        };
        form.addEventListener('input', checkGridDirty);
        checkGridDirty();
      }
    })();
  </script>
</body>
</html>

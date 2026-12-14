<?php
/**
 * ARIT NPRU · ระบบจัดการสถิติ ITA E-Service (Dashboard + Login / Register)
 * https://arit.npru.ac.th/
 */
require_once __DIR__ . '/php/compat56.php';

require __DIR__ . '/php/DataStorm.php';
require __DIR__ . '/php/Auth.php';
require __DIR__ . '/php/StatsService.php';
require __DIR__ . '/php/WorkspaceStore.php';
require __DIR__ . '/php/XlsxExporter.php';

DataStorm::$base = '';
Auth::sendSecurityHeaders();
Auth::start();
$auth = new Auth();
$wsStore = new WorkspaceStore();

$error = null;
$flash = (string) (isset($_GET['flash']) ? $_GET['flash'] : '');
$next = Auth::safeRedirect((isset($_POST['next']) ? $_POST['next'] : (isset($_GET['next']) ? $_GET['next'] : null)), 'index.php');
$mode = (string) ((isset($_GET['auth']) ? $_GET['auth'] : ''));
if (!in_array($mode, ['', 'login', 'register'], true)) {
    $mode = '';
}

$user = $auth->user();

if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET')) === 'POST') {
    $action = (string) ((isset($_POST['action']) ? $_POST['action'] : ''));
    if (!Auth::verifyCsrf((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } elseif ($action === 'update_chart_config') {
        if ($user === null) {
            header('Location: index.php?auth=login');
            exit;
        }
        $wsCur = $wsStore->current();
        if ($wsCur === null) {
            header('Location: index.php');
            exit;
        }
        $wsStore->updateConfig((string) $wsCur['id'], [
            'chart_type' => (string) ((isset($_POST['chart_type']) ? $_POST['chart_type'] : 'bar')),
        ]);
        $redirY = isset($_POST['year']) ? (int) $_POST['year'] : StatsService::currentYearBE();
        $redirM = isset($_POST['month']) ? (int) $_POST['month'] : (int) date('n');
        $redirYoy = !empty($_POST['yoy']) ? ('&yoy=1&compare_year=' . (int) ((isset($_POST['compare_year']) ? $_POST['compare_year'] : ($redirY - 1)))) : '';
        header('Location: index.php?year=' . $redirY . '&month=' . $redirM . $redirYoy);
        exit;
    } elseif ($action === 'create_workspace') {
        if ($user === null) {
            header('Location: index.php?auth=login');
            exit;
        }
        $prevWsId = (string) ((isset($_SESSION['ds_workspace']) ? $_SESSION['ds_workspace'] : WorkspaceStore::DEFAULT_ID));
        $created = null;
        try {
            $created = $wsStore->create((string) ((isset($_POST['ws_name']) ? $_POST['ws_name'] : '')), (string) ((isset($_POST['ws_desc']) ? $_POST['ws_desc'] : '')));
            $wsYear = isset($_POST['ws_year']) ? max(2560, min(2600, (int) $_POST['ws_year'])) : StatsService::currentYearBE();

            $hasUpload = isset($_FILES['ws_source_file']) && ((isset($_FILES['ws_source_file']['error']) ? $_FILES['ws_source_file']['error'] : UPLOAD_ERR_NO_FILE)) === UPLOAD_ERR_OK;
            if ($hasUpload) {
                WorkspaceStore::importSourceFileForYear(
                    (string) $created['id'],
                    $wsYear,
                    (string) $_FILES['ws_source_file']['tmp_name'],
                    (string) ((isset($_FILES['ws_source_file']['name']) ? $_FILES['ws_source_file']['name'] : 'source.xlsx')),
                    (string) ((isset($user['name']) ? $user['name'] : 'system'))
                );
            }

            header('Location: index.php?ws=' . urlencode($created['id']) . '&year=' . $wsYear);
            exit;
        } catch (Exception $e) {
            if ($created !== null && !empty($created['id'])) {
                $wsStore->delete((string) $created['id'], $prevWsId);
            }
            $error = $e->getMessage();
        }
    } elseif ($action === 'logout') {
        $auth->logout();
        header('Location: index.php');
        exit;
    } elseif ($action === 'notif_read') {
        if ($user !== null) {
            WorkspaceStore::markNotificationRead((string) (isset($_POST['notif_id']) ? $_POST['notif_id'] : ''), $user);
        }
        header('Location: ' . $next);
        exit;
    } elseif ($action === 'notif_read_all') {
        if ($user !== null) {
            WorkspaceStore::markAllNotificationsRead($user);
        }
        header('Location: ' . $next);
        exit;
    } elseif ($action === 'send_due_notifications') {
        if ($user === null) {
            header('Location: index.php?auth=login');
            exit;
        }
        $wsCur = $wsStore->current();
        if ($wsCur === null) {
            header('Location: index.php');
            exit;
        }
        $yBe   = isset($_POST['year']) ? max(2560, min(2600, (int) $_POST['year'])) : StatsService::currentYearBE();
        $fMon  = isset($_POST['month']) ? max(1, min(12, (int) $_POST['month'])) : (int) date('n');
        $st    = new StatsService(null, ['workspace' => $wsCur['id']]);
        $sum   = WorkspaceStore::applyDashboardFormulas($wsCur, $st->getDashboardSummary($yBe, $fMon), $fMon);
        $oMap  = isset($wsCur['owner_map']) ? $wsCur['owner_map'] : [];
        $allUsers = $auth->listUsers();
        $usersByName = [];
        foreach ($allUsers as $uRow) {
            $usersByName[mb_strtolower(trim((string) (isset($uRow['name']) ? $uRow['name'] : '')))] = (string) (isset($uRow['id']) ? $uRow['id'] : '');
        }

        $deadlineD = (int) (isset($wsCur['deadline_day']) ? $wsCur['deadline_day'] : 0);
        if ($deadlineD > 0) {
            $dueInfo = WorkspaceStore::resolveDueDateInfo($deadlineD, $fMon, $yBe);
            $dueText = "กำหนดส่งวันที่ {$dueInfo['due_day']} " . StatsService::MONTHS[$dueInfo['due_month']] . " {$dueInfo['due_year_be']} (เดือนนี้มี {$dueInfo['days_in_month']} วัน)";
        } else {
            $dueText = 'แจ้งเตือนบันทึกข้อมูลประจำเดือน';
        }

        $toSend = [];
        $ownersList = [];
        $sumRows = isset($sum['rows']) ? $sum['rows'] : [];
        foreach ($sumRows as $r) {
            if (!empty($r['is_formula'])) {
                continue;
            }
            $owRaw = isset($r['service']['owner_name']) ? trim((string) $r['service']['owner_name']) : '';
            $ow = $owRaw !== '' ? $owRaw : 'ไม่ระบุ';
            if (!isset($ownersList[$ow])) {
                $ownersList[$ow] = ['total' => 0, 'done' => 0];
            }
            $ownersList[$ow]['total']++;
            if (isset($r['months'][$fMon]) && $r['months'][$fMon] !== null) {
                $ownersList[$ow]['done']++;
            }
        }
        foreach ($ownersList as $owName => $owInfo) {
            $rem = (int) (isset($owInfo['total']) ? $owInfo['total'] : 0) - (int) (isset($owInfo['done']) ? $owInfo['done'] : 0);
            if ($rem <= 0) {
                continue;
            }
            $mappedUid = trim((string) (isset($oMap[$owName]) ? $oMap[$owName] : ''));
            if ($mappedUid === '') {
                $owKey = mb_strtolower(trim((string) $owName));
                $mappedUid = isset($usersByName[$owKey]) ? $usersByName[$owKey] : '';
            }
            $toSend[] = [
                'user_id'        => $mappedUid,
                'target_name'    => (string) $owName,
                'workspace_id'   => (string) $wsCur['id'],
                'workspace_name' => (string) $wsCur['name'],
                'title'          => 'แจ้งเตือนบันทึกสถิติเดือน' . StatsService::MONTHS[$fMon] . ' ' . $yBe,
                'body'           => (string) $wsCur['name'] . " · {$owName} ค้างส่ง {$rem}/{$owInfo['total']} รายการ ({$dueText})",
                'link'           => 'php/monthly.php?view=todo&year=' . $yBe . '&month=' . $fMon,
                'sender_name'    => (string) (isset($user['name']) ? $user['name'] : 'ระบบ'),
            ];
        }
        $sentCount = WorkspaceStore::addNotifications($toSend);
        $msg = $sentCount > 0
            ? "ส่งแจ้งเตือนเข้ากล่องข้อความผู้ค้างส่ง {$sentCount} คนเรียบร้อยแล้ว"
            : 'ไม่พบผู้รับผิดชอบที่ค้างส่งในเดือนนี้';
        header('Location: index.php?year=' . $yBe . '&month=' . $fMon . '&flash=' . urlencode($msg));
        exit;
    } elseif ($action === 'login') {
        $mode = 'login';
        $res = $auth->login((string) ((isset($_POST['email']) ? $_POST['email'] : '')), (string) ((isset($_POST['password']) ? $_POST['password'] : '')), null, null, !empty($_POST['remember']));
        if ($res['ok']) {
            header('Location: ' . $next);
            exit;
        }
        $error = (isset($res['error']) ? $res['error'] : 'ไม่สามารถเข้าสู่ระบบได้');
    } elseif ($action === 'register') {
        $mode = 'register';
        $res = $auth->register(
            (string) ((isset($_POST['name']) ? $_POST['name'] : '')),
            (string) ((isset($_POST['email']) ? $_POST['email'] : '')),
            (string) ((isset($_POST['password']) ? $_POST['password'] : '')),
            (string) ((isset($_POST['confirm']) ? $_POST['confirm'] : ''))
        );
        if ($res['ok']) {
            header('Location: ' . $next);
            exit;
        }
        $error = (isset($res['error']) ? $res['error'] : 'ไม่สามารถสมัครสมาชิกได้');
    }
}

$user = $auth->user();
if ($user !== null) {
    $mode = '';
}
$csrf = Auth::csrf();
$initials = $user !== null ? mb_strtoupper(mb_substr((string) $user['name'], 0, 1)) : '';

$wsAll = $wsStore->all();
$wsCurrent = $wsStore->current();
$defaultYear = StatsService::currentYearBE();
$yearBe = isset($_GET['year']) ? max(2560, min(2600, (int) $_GET['year'])) : $defaultYear;
$focusMonth = isset($_GET['month']) ? max(1, min(12, (int) $_GET['month'])) : (int) date('n');

if ($wsCurrent !== null) {
$stats = new StatsService(null, ['workspace' => $wsCurrent['id']]);
$stats->seedDefaultsIfEmpty();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if ($user === null) {
        header('Location: index.php?auth=login');
        exit;
    }
    $wsSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $wsCurrent['id']);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="datastorm-' . $wsSlug . '-' . $yearBe . '.csv"');
    echo $stats->exportYearCsv($yearBe, $wsCurrent);
    exit;
}
if (isset($_GET['export']) && $_GET['export'] === 'xlsx') {
    if ($user === null) {
        header('Location: index.php?auth=login');
        exit;
    }
    $wsSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $wsCurrent['id']);
    $curMat = $stats->getYearMatrix($yearBe);
    $prvMat = $stats->getYearMatrix($yearBe - 1);
    $prvRowsX = WorkspaceStore::applyTableFormulas($wsCurrent, $prvMat['rows']);
    $curRowsX = WorkspaceStore::applyTableFormulas($wsCurrent, $curMat['rows'], $prvRowsX);
    $targetsX = $stats->getTargets($yearBe);
    $xlsxBytes = XlsxExporter::buildWorkbook($wsCurrent, $yearBe, $curRowsX, $prvRowsX, $targetsX);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="datastorm-' . $wsSlug . '-' . $yearBe . '.xlsx"');
    header('Content-Length: ' . strlen($xlsxBytes));
    echo $xlsxBytes;
    exit;
}

$showYoy = !empty($_GET['yoy']);
$compareYear = isset($_GET['compare_year']) ? max(2560, min(2600, (int) $_GET['compare_year'])) : ($yearBe - 1);
$prevRows = $stats->getYearMatrix($yearBe - 1)['rows'];
$summary = WorkspaceStore::applyDashboardFormulas($wsCurrent, $stats->getDashboardSummary($yearBe, $focusMonth), $focusMonth, $prevRows);
$prevSummary = $showYoy ? WorkspaceStore::applyDashboardFormulas($wsCurrent, $stats->getDashboardSummary($compareYear, $focusMonth), $focusMonth) : null;
$yoyDiffPct = ($prevSummary !== null && $prevSummary['grand_total'] > 0)
    ? round((($summary['grand_total'] - $prevSummary['grand_total']) / $prevSummary['grand_total']) * 100, 1)
    : null;
$targetsMap = $stats->getTargets($yearBe);
$totalTarget = 0.0;
foreach ($targetsMap as $tv) {
    $totalTarget += (float) $tv;
}
$targetPct = $totalTarget > 0 ? min(999, (int) round(($summary['grand_total'] / $totalTarget) * 100)) : null;
$yearOptions = [$defaultYear + 1, $defaultYear, $defaultYear - 1, $defaultYear - 2];

// Bento telemetry: fiscal total, peak month, monthly average, owner progress, top 5 services (base rows only, no double-counting).
$fiscalGrand = 0.0;
$ownerUserMap = Auth::ownerMap((string) $wsCurrent['id']);
$usersById = [];
foreach ($auth->listUsers() as $uRow) {
    $usersById[(string) $uRow['id']] = $uRow;
}
$ownerMap = [];
$baseRows = [];
foreach ($summary['rows'] as $r) {
    if (!empty($r['is_formula'])) {
        continue;
    }
    $baseRows[] = $r;
    $fiscalGrand += (float) ((isset($r['fiscal_total']) ? $r['fiscal_total'] : 0));
    $ow = trim((string) ((isset($r['service']['owner_name']) ? $r['service']['owner_name'] : ''))) ?: 'ไม่ระบุ';
    if (!isset($ownerMap[$ow])) {
        $ownerMap[$ow] = ['name' => $ow, 'total' => 0, 'done' => 0, 'sum' => 0.0];
    }
    $ownerMap[$ow]['total']++;
    if ($r['months'][$focusMonth] !== null) {
        $ownerMap[$ow]['done']++;
    }
    $ownerMap[$ow]['sum'] += (float) $r['total'];
}
uasort($ownerMap, static function ($a, $b) { return (($b['total'] == $a['total']) ? 0 : (($b['total'] < $a['total']) ? -1 : 1)); });

$peakMonth = 1;
$peakVal = -1.0;
$activeMonths = 0;
foreach ($summary['month_totals'] as $mIdx => $mVal) {
    if ($mVal > $peakVal) {
        $peakVal = $mVal;
        $peakMonth = (int) $mIdx;
    }
    if ($mVal > 0) {
        $activeMonths++;
    }
}
$avgMonth = $activeMonths > 0 ? round($summary['grand_total'] / $activeMonths, 0) : 0.0;
$pctDone = $summary['service_count'] > 0 ? (int) round(($summary['filled_count'] / $summary['service_count']) * 100) : 0;

$sortedRows = !empty($baseRows) ? $baseRows : $summary['rows'];
usort($sortedRows, static function ($a, $b) { return (($b['total'] == $a['total']) ? 0 : (($b['total'] < $a['total']) ? -1 : 1)); });
$topServices = array_slice($sortedRows, 0, 5);
$topMax = !empty($topServices) ? max(1.0, (float) $topServices[0]['total']) : 1.0;
} // end if ($wsCurrent !== null)

function fmtNum($n) {
    if ($n === null) {
        return '—';
    }
    return fmod((float) $n, 1.0) === 0.0
        ? number_format((float) $n, 0)
        : number_format((float) $n, 2);
}
?>
<!doctype html>
<html lang="th" data-theme="dark">
<head>
  <?= DataStorm::head('DATASTORM', ['css' => 'dist/datastorm.css']) ?>
  <style>
    .ds-dash-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.85rem;
      flex-wrap: wrap;
    }
    .ds-dash-head__title {
      min-width: 0;
    }
    .ds-dash-actions {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
    .ds-dash-filters,
    .ds-dash-exports {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
    }
    @media (max-width: 767px) {
      .ds-dash-head {
        flex-direction: column;
        align-items: stretch;
        gap: 0.85rem;
      }
      .ds-dash-head__title h1 {
        font-size: var(--ds-text-lg);
        line-height: 1.3;
      }
      .ds-dash-actions {
        width: 100%;
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 0.5rem;
      }
      .ds-dash-filters {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
      }
      .ds-dash-filters .ds-select {
        width: 100%;
        min-height: 40px;
      }
      .ds-dash-cta {
        width: 100%;
        justify-content: center;
        min-height: 44px;
        order: 2;
      }
      .ds-dash-exports {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
        order: 3;
      }
      .ds-dash-exports .ds-btn {
        width: 100%;
        justify-content: center;
        min-height: 40px;
      }
    }
  </style>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <div class="ds-ent-shell">
    <?= WorkspaceStore::renderShellHeader($wsAll, $wsCurrent, $user, $csrf, '') ?>

    <?php if ($user === null && $mode === ''): ?>
      <main class="ds-ent-auth">
        <div class="ds-card ds-stack" style="max-width:460px;width:100%;padding:2.25rem;gap:1.1rem;text-align:center">
          <div class="ds-ent-brand" style="justify-content:center;font-size:1.5rem">DATASTORM</div>
          <h1 class="ds-text-xl" style="margin:0">ระบบจัดการสถิติ ITA E-Service</h1>
          <p class="ds-text-sm ds-text-muted" style="margin:0">
            สำนักวิทยบริการและเทคโนโลยีสารสนเทศ มหาวิทยาลัยราชภัฏนครปฐม<br>
            กรุณาเข้าสู่ระบบเพื่อดูภาพรวม บันทึกสถิติรายเดือน และส่งออกรายงาน
          </p>
          <div class="ds-row ds-gap-2" style="justify-content:center;margin-top:0.5rem">
            <a class="ds-btn ds-btn--primary ds-btn--sm" href="index.php?auth=login"><?= DataStorm::icon('lock', ['size' => 'sm']) ?> เข้าสู่ระบบ</a>
            <a class="ds-btn ds-btn--secondary ds-btn--sm" href="index.php?auth=register"><?= DataStorm::icon('user', ['size' => 'sm']) ?> สมัครสมาชิก</a>
          </div>
        </div>
      </main>
    <?php elseif ($mode === 'login' || $mode === 'register'): ?>
      <main class="ds-ent-auth">
        <div class="ds-ent-auth__wrap">
          <aside class="ds-ent-auth__aside">
            <div class="ds-stack" style="gap:0.75rem">
              <div class="ds-ent-brand">DATASTORM</div>
              <h2 class="ds-text-2xl" style="margin:0.5rem 0 0;line-height:1.3">ระบบจัดการสถิติ ITA E-Service</h2>
              <p class="ds-text-sm ds-text-muted" style="margin:0">
                สำหรับเจ้าหน้าที่ห้องสมุด สำนักวิทยบริการและเทคโนโลยีสารสนเทศ มหาวิทยาลัยราชภัฏนครปฐม เพื่อบันทึก คำนวณ และสรุปสถิติการให้บริการรายเดือน
              </p>
            </div>
            <p class="ds-text-xs ds-text-muted" style="margin:0">สำนักวิทยบริการและเทคโนโลยีสารสนเทศ มรภ.นครปฐม</p>
          </aside>

          <?php if ($mode === 'login'): ?>
            <form method="post" class="ds-card ds-stack" style="gap:1.15rem;padding:2rem">
              <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
              <input type="hidden" name="action" value="login">
              <input type="hidden" name="next" value="<?= DataStorm::esc($next) ?>">
              <div>
                <h1 class="ds-text-xl" style="margin:0">เข้าสู่ระบบเจ้าหน้าที่</h1>
                <p class="ds-text-sm ds-text-muted" style="margin:0.25rem 0 0">เข้าใช้งานระบบบันทึกสถิติ ITA E-Service</p>
              </div>

              <?php if ($error !== null): ?>
                <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'icon' => DataStorm::icon('x-circle')]) ?>
              <?php endif; ?>

              <div class="ds-field">
                <label class="ds-label" for="login-email">อีเมล</label>
                <input class="ds-input" id="login-email" name="email" type="email" autocomplete="email" placeholder="name@npru.ac.th" value="<?= DataStorm::esc((string) ((isset($_POST['email']) ? $_POST['email'] : ''))) ?>" required>
              </div>
              <div class="ds-field">
                <label class="ds-label" for="login-password">รหัสผ่าน</label>
                <div class="ds-input-group">
                  <input class="ds-input" id="login-password" name="password" type="password" autocomplete="current-password" placeholder="••••••••" required>
                  <button class="ds-btn ds-btn--secondary ds-btn--icon" type="button" data-pw-toggle="login-password" aria-label="แสดงหรือซ่อนรหัสผ่าน"><?= DataStorm::icon('eye', ['size' => 'sm']) ?></button>
                </div>
              </div>

              <label class="ds-check" style="margin-top:-0.15rem">
                <input class="ds-checkbox" type="checkbox" name="remember" value="1">
                <span>จดจำการเข้าสู่ระบบ (30 วัน)</span>
              </label>

              <button class="ds-btn ds-btn--primary ds-btn--block" type="submit"><?= DataStorm::icon('lock', ['size' => 'sm']) ?> เข้าสู่ระบบ</button>

              <p class="ds-text-sm ds-text-muted ds-text-center" style="margin:0">
                ยังไม่มีบัญชีเจ้าหน้าที่? <a href="index.php?auth=register">สมัครสมาชิก</a>
              </p>
            </form>
          <?php else: ?>
            <form method="post" class="ds-card ds-stack" style="gap:1.1rem;padding:2rem">
              <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
              <input type="hidden" name="action" value="register">
              <input type="hidden" name="next" value="<?= DataStorm::esc($next) ?>">
              <div>
                <h1 class="ds-text-xl" style="margin:0">สมัครสมาชิกเจ้าหน้าที่</h1>
                <p class="ds-text-sm ds-text-muted" style="margin:0.25rem 0 0">สร้างบัญชีเพื่อบันทึกและคำนวณสถิติประจำเดือน</p>
              </div>

              <?php if ($error !== null): ?>
                <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'icon' => DataStorm::icon('x-circle')]) ?>
              <?php endif; ?>

              <div class="ds-field">
                <label class="ds-label" for="reg-name">ชื่อ-นามสกุล</label>
                <input class="ds-input" id="reg-name" name="name" type="text" autocomplete="name" placeholder="ชื่อเจ้าหน้าที่ห้องสมุด" minlength="2" maxlength="120" value="<?= DataStorm::esc((string) ((isset($_POST['name']) ? $_POST['name'] : ''))) ?>" required>
              </div>
              <div class="ds-field">
                <label class="ds-label" for="reg-email">อีเมล</label>
                <input class="ds-input" id="reg-email" name="email" type="email" autocomplete="email" placeholder="name@npru.ac.th" value="<?= DataStorm::esc((string) ((isset($_POST['email']) ? $_POST['email'] : ''))) ?>" required>
              </div>
              <div class="ds-field">
                <label class="ds-label" for="reg-password">รหัสผ่าน</label>
                <div class="ds-input-group">
                  <input class="ds-input" id="reg-password" name="password" type="password" autocomplete="new-password" placeholder="อย่างน้อย 8 ตัวอักษร" minlength="8" required>
                  <button class="ds-btn ds-btn--secondary ds-btn--icon" type="button" data-pw-toggle="reg-password" aria-label="แสดงหรือซ่อนรหัสผ่าน"><?= DataStorm::icon('eye', ['size' => 'sm']) ?></button>
                </div>
                <span class="ds-hint">ต้องมีอย่างน้อย 8 ตัวอักษร ประกอบด้วยตัวอักษรภาษาอังกฤษและตัวเลข</span>
              </div>
              <div class="ds-field">
                <label class="ds-label" for="reg-confirm">ยืนยันรหัสผ่าน</label>
                <div class="ds-input-group">
                  <input class="ds-input" id="reg-confirm" name="confirm" type="password" autocomplete="new-password" placeholder="กรอกรหัสผ่านอีกครั้ง" minlength="8" required>
                  <button class="ds-btn ds-btn--secondary ds-btn--icon" type="button" data-pw-toggle="reg-confirm" aria-label="แสดงหรือซ่อนรหัสผ่าน"><?= DataStorm::icon('eye', ['size' => 'sm']) ?></button>
                </div>
              </div>

              <button class="ds-btn ds-btn--primary ds-btn--block" type="submit"><?= DataStorm::icon('user', ['size' => 'sm']) ?> สมัครสมาชิก</button>

              <p class="ds-text-sm ds-text-muted ds-text-center" style="margin:0">
                มีบัญชีอยู่แล้ว? <a href="index.php?auth=login">เข้าสู่ระบบ</a>
              </p>
            </form>
          <?php endif; ?>
        </div>
      </main>
    <?php else: ?>
      <div class="ds-ent-body">
        <?= WorkspaceStore::renderMainSidebar($wsCurrent, 'dashboard', $yearBe, $focusMonth, '') ?>

        <main class="ds-ent-main">
          <?php if ($error !== null): ?>
            <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'title' => 'เกิดข้อผิดพลาด', 'icon' => DataStorm::icon('x-circle')]) ?>
          <?php endif; ?>
          <?php if ($wsCurrent === null): ?>
            <section class="ds-bento-card" style="max-width:640px;margin:2.5rem auto;padding:2.5rem 2rem;text-align:center">
              <div style="width:3.5rem;height:3.5rem;margin:0 auto 1rem;border-radius:var(--ds-radius-full);background:var(--ds-surface-2);display:flex;align-items:center;justify-content:center;color:var(--ds-foreground)">
                <?= DataStorm::icon('folder', ['size' => 'lg']) ?>
              </div>
              <h1 class="ds-text-xl" style="margin:0 0 0.45rem">ยังไม่มีพื้นที่ทำงาน (Workspace)</h1>
              <p class="ds-text-sm ds-text-muted" style="margin:0 0 1.4rem;line-height:1.6">
                ขณะนี้ยังไม่มีพื้นที่ทำงานในระบบ คุณสามารถสร้างพื้นที่ทำงานใหม่เพื่อเริ่มต้นบันทึกสถิติรายเดือน นำเข้าไฟล์ Excel/CSV และดูภาพรวมแดชบอร์ดได้ทันที
              </p>
              <div class="ds-row ds-gap-2 ds-wrap" style="justify-content:center">
                <button type="button" class="ds-btn ds-btn--primary" data-ds-toggle="dialog" data-ds-target="#ws-create-dialog">
                  <?= DataStorm::icon('plus', ['size' => 'sm']) ?> สร้างพื้นที่ทำงานแรก
                </button>
                <a class="ds-btn ds-btn--secondary" href="php/settings.php?tab=stats&amp;section=workspaces&amp;year=<?= $yearBe ?>">
                  <?= DataStorm::icon('settings', ['size' => 'sm']) ?> จัดการพื้นที่ทำงาน
                </a>
              </div>
            </section>
          <?php else: ?>
          <div class="ds-dash-head">
            <div class="ds-dash-head__title">
              <h1 class="ds-text-xl" style="margin:0"><?= DataStorm::esc((string) $wsCurrent['name']) ?> · พ.ศ. <?= $yearBe ?></h1>
              <p class="ds-text-sm ds-text-muted" style="margin:0.2rem 0 0"><?= DataStorm::esc((string) ($wsCurrent['desc'] ?: 'พื้นที่จัดการสถิติ DATASTORM')) ?></p>
            </div>
            <div class="ds-dash-actions">
              <form method="get" class="ds-dash-filters">
                <select class="ds-select ds-select--pill" name="year" aria-label="เลือกปี พ.ศ." onchange="this.form.submit()">
                  <?php foreach ($yearOptions as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $yearBe ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
                  <?php endforeach; ?>
                </select>
                <select class="ds-select ds-select--pill" name="month" aria-label="เลือกเดือน" onchange="this.form.submit()">
                  <?php foreach (StatsService::MONTHS as $mNum => $mName): ?>
                    <option value="<?= $mNum ?>" <?= $mNum === $focusMonth ? 'selected' : '' ?>><?= $mName ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
              <div class="ds-dash-exports">
                <a class="ds-btn ds-btn--secondary ds-btn--sm" href="php/export_pdf.php?ws=<?= urlencode((string) $wsCurrent['id']) ?>&amp;year=<?= $yearBe ?>" target="_blank" rel="noopener">
                  <?= DataStorm::icon('file', ['size' => 'sm']) ?> ส่งออก PDF
                </a>
                <a class="ds-btn ds-btn--secondary ds-btn--sm" href="index.php?year=<?= $yearBe ?>&amp;export=csv">
                  <?= DataStorm::icon('download', ['size' => 'sm']) ?> ส่งออก CSV
                </a>
                <a class="ds-btn ds-btn--secondary ds-btn--sm" href="index.php?year=<?= $yearBe ?>&amp;export=xlsx">
                  <?= DataStorm::icon('file', ['size' => 'sm']) ?> ส่งออก Excel
                </a>
                <a class="ds-btn <?= $showYoy ? 'ds-btn--primary' : 'ds-btn--secondary' ?> ds-btn--sm" href="index.php?year=<?= $yearBe ?>&amp;month=<?= $focusMonth ?>&amp;yoy=<?= $showYoy ? '0' : '1' ?>">
                  <?= DataStorm::icon('refresh', ['size' => 'sm']) ?> เทียบปีก่อน
                </a>
              </div>
              <a class="ds-btn ds-btn--primary ds-btn--sm ds-dash-cta" href="php/monthly.php?year=<?= $yearBe ?>&amp;month=<?= $focusMonth ?>">
                <?= DataStorm::icon('edit', ['size' => 'sm']) ?> บันทึกสถิติรายเดือน
              </a>
            </div>
          </div>

          <?php if ($flash !== ''): ?>
            <?= DataStorm::alert(DataStorm::esc($flash), ['variant' => 'success', 'icon' => DataStorm::icon('check-circle')]) ?>
          <?php endif; ?>

          <?php
            $deadlineDay = (int) ((isset($wsCurrent['deadline_day']) ? $wsCurrent['deadline_day'] : 0));
            $pendingOwners = [];
            foreach ($ownerMap as $owName => $owInfo) {
                $rem = $owInfo['total'] - $owInfo['done'];
                if ($rem > 0) {
                    $pendingOwners[] = ['name' => $owName, 'rem' => $rem, 'total' => $owInfo['total']];
                }
            }
            if ($deadlineDay > 0 && !empty($pendingOwners)):
                $dueInfo     = WorkspaceStore::resolveDueDateInfo($deadlineDay, $focusMonth, $yearBe);
                $dueMonth    = $dueInfo['due_month'];
                $actualDueD  = $dueInfo['due_day'];
                $daysInDueM  = $dueInfo['days_in_month'];
                $daysLeft    = $dueInfo['days_left'];
          ?>
            <div class="ds-card ds-flex ds-items-center ds-justify-between ds-gap-3 ds-wrap" style="padding:0.85rem 1.15rem">
              <div class="ds-stack" style="gap:0.2rem">
                <div class="ds-row ds-gap-2 ds-wrap">
                  <strong><?= $daysLeft < 0 ? 'เลยกำหนดส่งข้อมูลเดือน' . StatsService::MONTHS[$focusMonth] : 'กำหนดส่งข้อมูลเดือน' . StatsService::MONTHS[$focusMonth] ?></strong>
                  <span class="ds-owner-pill"><?= $daysLeft < 0 ? ('เลยกำหนด ' . abs($daysLeft) . ' วัน') : ('เหลืออีก ' . $daysLeft . ' วัน · วันที่ ' . $actualDueD . ' ' . StatsService::MONTHS_SHORT[$dueMonth] . ' (' . StatsService::MONTHS_SHORT[$dueMonth] . ' มี ' . $daysInDueM . ' วัน)') ?></span>
                </div>
                <div class="ds-text-xs ds-text-muted">
                  ค้างส่ง <?= count($pendingOwners) ?> คน: <?= DataStorm::esc(implode(', ', array_map(static function ($p) { return $p['name'] . ' (' . $p['rem'] . ')'; }, array_slice($pendingOwners, 0, 5)))) ?><?= count($pendingOwners) > 5 ? ' ...' : '' ?>
                </div>
              </div>
              <form method="post" action="index.php" style="margin:0">
                <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                <input type="hidden" name="action" value="send_due_notifications">
                <input type="hidden" name="year" value="<?= $yearBe ?>">
                <input type="hidden" name="month" value="<?= $focusMonth ?>">
                <button type="submit" class="ds-btn ds-btn--secondary ds-btn--sm">
                  <?= DataStorm::icon('mail', ['size' => 'sm']) ?> ส่งแจ้งเตือนเข้ากล่องข้อความ
                </button>
              </form>
            </div>
          <?php endif; ?>

          <!-- ===================== BENTO GRID DASHBOARD ===================== -->
          <div class="ds-bento">
            <!-- Row 1 Left (4 cols): High-Density Usage & Progress (Highlighted Black Card) -->
            <section class="ds-bento-card ds-bento-card--invert ds-bento-4" style="justify-content:space-between">
              <div class="ds-stack" style="gap:0.85rem">
                <div class="ds-bento-card__head">
                  <h2 class="ds-bento-card__title">สรุปการใช้งาน · พ.ศ. <?= $yearBe ?></h2>
                  <span class="ds-bento-card__sub">เดือน<?= StatsService::MONTHS_SHORT[$focusMonth] ?></span>
                </div>

                <div>
                  <div class="ds-text-3xl" style="font-weight:700;font-variant-numeric:tabular-nums;line-height:1.1"><?= fmtNum($summary['grand_total']) ?></div>
                  <div class="ds-bento-card__sub" style="margin-top:0.2rem">
                    ยอดใช้บริการสะสมตลอดปี (ม.ค.–ธ.ค.)
                    <?php if ($yoyDiffPct !== null): ?>
                      · เทียบปี <?= $compareYear ?>: <strong><?= ($yoyDiffPct >= 0 ? '+' : '') . $yoyDiffPct ?>%</strong>
                    <?php endif; ?>
                    <?php if ($targetPct !== null): ?>
                      · เป้า KPI: <strong><?= $targetPct ?>%</strong>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="ds-metric-list" style="padding-top:0.5rem;border-top:1px solid var(--ds-border)">
                  <div class="ds-metric-row">
                    <span class="ds-metric-row__label"><?= DataStorm::icon('calendar', ['size' => 'sm']) ?> ยอดเดือน<?= StatsService::MONTHS[$focusMonth] ?></span>
                    <span class="ds-metric-row__val"><?= fmtNum($summary['month_total']) ?></span>
                  </div>
                  <div class="ds-metric-row">
                    <span class="ds-metric-row__label"><?= DataStorm::icon('file', ['size' => 'sm']) ?> รวมปีงบประมาณ <?= $yearBe ?></span>
                    <span class="ds-metric-row__val"><?= fmtNum($fiscalGrand) ?></span>
                  </div>
                  <div class="ds-metric-row">
                    <span class="ds-metric-row__label"><?= DataStorm::icon('folder', ['size' => 'sm']) ?> รายการบริการทั้งหมด</span>
                    <span class="ds-metric-row__val"><?= $summary['service_count'] ?> รายการ</span>
                  </div>
                </div>
              </div>

              <div class="ds-stack" style="gap:0.35rem;padding-top:0.75rem;border-top:1px solid var(--ds-border)">
                <div class="ds-metric-row">
                  <span class="ds-metric-row__label">ความคืบหน้าเดือน<?= StatsService::MONTHS_SHORT[$focusMonth] ?></span>
                  <span class="ds-metric-row__val"><?= $summary['filled_count'] ?> / <?= $summary['service_count'] ?> (<?= $pctDone ?>%)</span>
                </div>
                <div class="ds-progress ds-progress--success" style="height:0.3rem">
                  <div class="ds-progress__bar" style="width:<?= $pctDone ?>%"></div>
                </div>
              </div>
            </section>

            <!-- Row 1 Right (8 cols): 12-Month Trend Chart -->
            <section class="ds-bento-card ds-bento-8">
              <div class="ds-bento-card__head" style="flex-wrap:wrap">
                <div>
                  <h2 class="ds-bento-card__title"><?= $showYoy ? ('เทียบแนวโน้มรายเดือน · พ.ศ. ' . $yearBe . ' เทียบ ' . $compareYear) : ('แนวโน้มการใช้บริการรายเดือน · พ.ศ. ' . $yearBe) ?></h2>
                  <span class="ds-bento-card__sub">
                    <?php if ($showYoy): ?>
                      <?php if ($prevSummary !== null && $prevSummary['grand_total'] <= 0): ?>
                        ยังไม่มีข้อมูล พ.ศ. <?= $compareYear ?> สำหรับเปรียบเทียบ
                      <?php else: ?>
                        เลือกปีที่ต้องการเปรียบเทียบได้ทั้ง 2 ฝั่ง
                      <?php endif; ?>
                    <?php else: ?>
                      ยอดรวมทุกประเภทบริการ (ม.ค. – ธ.ค.)
                    <?php endif; ?>
                  </span>
                </div>
                <div class="ds-row ds-gap-2" style="flex-wrap:wrap;align-items:center">
                  <?php if ($showYoy): ?>
                    <form method="get" class="ds-row ds-gap-2" style="flex-wrap:wrap;align-items:center">
                      <input type="hidden" name="month" value="<?= $focusMonth ?>">
                      <input type="hidden" name="yoy" value="1">
                      <label class="ds-row ds-gap-1" style="align-items:center;font-size:var(--ds-text-xs)">
                        <span style="width:10px;height:10px;border-radius:3px;background:<?= DataStorm::esc(WorkspaceStore::resolvedColors($wsCurrent)[0]) ?>;display:inline-block"></span>
                        <select class="ds-select ds-select--pill" name="year" aria-label="ปีหลัก" onchange="this.form.submit()">
                          <?php foreach ($yearOptions as $y): ?>
                            <option value="<?= $y ?>" <?= $y === $yearBe ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
                          <?php endforeach; ?>
                        </select>
                      </label>
                      <span class="ds-text-xs ds-text-muted">เทียบ</span>
                      <label class="ds-row ds-gap-1" style="align-items:center;font-size:var(--ds-text-xs)">
                        <span style="width:10px;height:10px;border-radius:3px;background:currentColor;opacity:0.35;display:inline-block"></span>
                        <select class="ds-select ds-select--pill" name="compare_year" aria-label="ปีที่นำมาเทียบ" onchange="this.form.submit()">
                          <?php foreach ($yearOptions as $y): ?>
                            <option value="<?= $y ?>" <?= $y === $compareYear ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
                          <?php endforeach; ?>
                        </select>
                      </label>
                    </form>
                  <?php else: ?>
                    <span class="ds-text-xs ds-text-muted" style="font-variant-numeric:tabular-nums">สูงสุด: <strong style="color:var(--ds-foreground)"><?= StatsService::MONTHS_SHORT[$peakMonth] ?> (<?= fmtNum($peakVal > 0 ? $peakVal : 0) ?>)</strong> · เฉลี่ย: <strong style="color:var(--ds-foreground)"><?= fmtNum($avgMonth) ?></strong></span>
                  <?php endif; ?>
                  <form method="post" style="display:inline-flex">
                    <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                    <input type="hidden" name="action" value="update_chart_config">
                    <input type="hidden" name="year" value="<?= $yearBe ?>">
                    <input type="hidden" name="month" value="<?= $focusMonth ?>">
                    <input type="hidden" name="yoy" value="<?= $showYoy ? '1' : '0' ?>">
                    <input type="hidden" name="compare_year" value="<?= $compareYear ?>">
                    <select class="ds-select ds-select--pill" name="chart_type" aria-label="เลือกรูปแบบกราฟ" onchange="this.form.submit()">
                      <?php $curChartType = (string) ((isset($wsCurrent['chart_type']) ? $wsCurrent['chart_type'] : 'bar')); ?>
                      <?php foreach (WorkspaceStore::CHART_TYPES as $ctKey => $ctLabel): ?>
                        <option value="<?= $ctKey ?>" <?= $ctKey === $curChartType ? 'selected' : '' ?>><?= $ctLabel ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                </div>
              </div>
              <?= WorkspaceStore::renderChart($wsCurrent, $summary['chart'], 'พ.ศ. ' . $yearBe, $prevSummary !== null ? $prevSummary['chart'] : null, 'พ.ศ. ' . $compareYear) ?>
            </section>

            <!-- Row 2 Left (5 cols): Staff Responsibility Breakdown -->
            <section class="ds-bento-card ds-bento-5">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">ความคืบหน้ารายผู้รับผิดชอบ</h2>
                <span class="ds-bento-card__sub">คลิกเพื่อลงข้อมูล</span>
              </div>
              <div class="ds-metric-list">
                <?php foreach ($ownerMap as $ow): ?>
                  <?php $owPct = $ow['total'] > 0 ? (int) round(($ow['done'] / $ow['total']) * 100) : 0; ?>
                  <?php
                    $owUid = (string) ((isset($ownerUserMap[$ow['name']]) ? $ownerUserMap[$ow['name']] : ''));
                    $owUser = ($owUid !== '' && isset($usersById[$owUid])) ? $usersById[$owUid] : null;
                    $isMe = ($user !== null && $owUid !== '' && $owUid === (string) $user['id']);
                  ?>
                  <a class="ds-metric-link" href="php/monthly.php?view=todo&amp;year=<?= $yearBe ?>&amp;month=<?= $focusMonth ?>&amp;owner=<?= urlencode($ow['name']) ?>">
                    <span class="ds-metric-row__label">
                      <?= DataStorm::icon('user', ['size' => 'sm']) ?>
                      <strong style="color:var(--ds-foreground);font-weight:500"><?= DataStorm::esc($ow['name']) ?></strong>
                      <?php if ($owUser !== null): ?>
                        <span class="ds-text-xs ds-text-muted"><?= DataStorm::esc(Auth::userHandle($owUser)) ?><?= $isMe ? ' (คุณ)' : '' ?></span>
                      <?php endif; ?>
                    </span>
                    <span class="ds-row ds-gap-2" style="flex:none">
                      <span class="ds-text-xs ds-text-muted" style="font-variant-numeric:tabular-nums"><?= $ow['done'] ?>/<?= $ow['total'] ?></span>
                      <span class="ds-rank-bar" style="width:3.5rem"><span class="ds-rank-bar__fill" style="width:<?= $owPct ?>%;background:<?= $owPct === 100 ? 'var(--ds-success)' : 'var(--ds-link)' ?>"></span></span>
                    </span>
                  </a>
                <?php endforeach; ?>
              </div>
            </section>

            <!-- Row 2 Right (7 cols): Top 5 Services -->
            <section class="ds-bento-card ds-bento-7">
              <div class="ds-bento-card__head">
                <h2 class="ds-bento-card__title">5 อันดับบริการที่มีผู้ใช้สูงสุด</h2>
                <span class="ds-bento-card__sub">ยอดสะสม พ.ศ. <?= $yearBe ?></span>
              </div>
              <div class="ds-stack" style="gap:0.7rem">
                <?php foreach ($topServices as $idx => $r): ?>
                  <?php
                    $s = $r['service'];
                    $sid = (int) $s['id'];
                    $barPct = max(2, (int) round(((float) $r['total'] / $topMax) * 100));
                    $svcTgt = (isset($targetsMap[$sid]) ? $targetsMap[$sid] : 0.0);
                    $svcKpiPct = $svcTgt > 0 ? (int) round(((float) $r['total'] / $svcTgt) * 100) : null;
                  ?>
                  <div class="ds-rank-item">
                    <div class="ds-metric-row">
                      <span class="ds-metric-row__label">
                        <span style="color:var(--ds-muted-foreground);font-variant-numeric:tabular-nums"><?= $idx + 1 ?>.</span>
                        <span style="color:var(--ds-foreground)"><?= DataStorm::esc((string) $s['name']) ?></span>
                        <?php if ($svcKpiPct !== null): ?>
                          <span class="ds-owner-pill" style="margin-left:0.25rem">เป้า <?= $svcKpiPct ?>%</span>
                        <?php endif; ?>
                      </span>
                      <span class="ds-metric-row__val"><?= fmtNum($r['total']) ?> <span class="ds-text-muted" style="font-weight:400"><?= DataStorm::esc((string) $s['unit']) ?></span></span>
                    </div>
                    <div class="ds-rank-bar">
                      <div class="ds-rank-bar__fill" style="width:<?= $barPct ?>%"></div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </section>

            <!-- Row 3 (12 cols): Progressive Disclosure — Full 44-Row Table -->
            <details class="ds-bento-card ds-bento-12" style="padding:0;overflow:hidden">
              <summary class="ds-toolbar" style="cursor:pointer;list-style:none">
                <div class="ds-toolbar__left">
                  <?= DataStorm::icon('chevron-right', ['size' => 'sm', 'class' => 'ds-disclosure__chev']) ?>
                  <strong class="ds-text-sm">รายละเอียดครบทั้ง <?= $summary['service_count'] ?> รายการบริการ · พ.ศ. <?= $yearBe ?></strong>
                  <span class="ds-bento-card__sub">คลิกเพื่อขยายตารางเต็ม</span>
                </div>
                <div class="ds-toolbar__right">
                  <span class="ds-text-xs ds-text-muted">รวม <?= fmtNum($summary['grand_total']) ?></span>
                </div>
              </summary>
              <div style="padding:0.75rem 1rem;border-top:1px solid var(--ds-border);display:flex;justify-content:space-between;align-items:center;gap:0.75rem;flex-wrap:wrap">
                <div class="ds-toolbar__search">
                  <?= DataStorm::icon('search', ['size' => 'sm']) ?>
                  <input class="ds-input" type="search" id="dash-search" placeholder="ค้นหาชื่อบริการหรือผู้รับผิดชอบ…" aria-label="ค้นหาบริการ">
                </div>
                <a class="ds-btn ds-btn--secondary ds-btn--sm" href="php/monthly.php?view=todo&amp;year=<?= $yearBe ?>&amp;month=<?= $focusMonth ?>">
                  กรอกข้อมูลเดือน<?= StatsService::MONTHS[$focusMonth] ?> <?= DataStorm::icon('arrow-right', ['size' => 'sm']) ?>
                </a>
              </div>
              <div class="ds-table-wrap" style="border-radius:0">
                <table class="ds-table ds-table--compact" id="dash-table">
                  <thead>
                    <tr>
                      <th>รายการบริการ</th>
                      <th class="ds-sm-hidden">ผู้รับผิดชอบ</th>
                      <th class="ds-num">เดือน<?= StatsService::MONTHS_SHORT[$focusMonth] ?></th>
                      <th class="ds-num">รวมทั้งปี</th>
                      <th class="ds-num ds-sm-hidden">รวมปีงบฯ</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php $dashGroups = WorkspaceStore::groupSimilarServices($summary['rows'], 80.0); ?>
                    <?php foreach ($dashGroups as $dg): ?>
                      <?php if ($dg['is_group']): ?>
                        <tr class="ds-group-row">
                          <td colspan="5">
                            <?= DataStorm::icon('folder', ['size' => 'sm']) ?>
                            <?= DataStorm::esc($dg['label']) ?>
                            <span class="ds-text-muted" style="font-weight:400"> · <?= count($dg['items']) ?> รายการ (<?= DataStorm::esc(implode(' / ', $dg['units'])) ?>)</span>
                          </td>
                        </tr>
                      <?php endif; ?>
                      <?php foreach ($dg['items'] as $r): ?>
                        <?php $s = $r['service']; ?>
                        <tr data-q="<?= DataStorm::esc(mb_strtolower((string) $s['name'] . ' ' . (string) $s['owner_name'])) ?>">
                          <td>
                            <strong><?= DataStorm::esc((string) $s['name']) ?></strong>
                            <span class="ds-table__sub">หน่วย: <?= DataStorm::esc((string) $s['unit']) ?></span>
                          </td>
                          <td class="ds-text-muted ds-sm-hidden"><?= DataStorm::esc((string) ($s['owner_name'] ?: '—')) ?></td>
                          <td class="ds-num"><?= fmtNum($r['months'][$focusMonth]) ?></td>
                          <td class="ds-num" style="font-weight:600"><?= fmtNum($r['total']) ?></td>
                          <td class="ds-num ds-text-muted ds-sm-hidden"><?= fmtNum($r['fiscal_total']) ?></td>
                        </tr>
                      <?php endforeach; ?>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </details>
          </div>
          <?php endif; ?>
        </main>
      </div>
    <?php endif; ?>
    <?= WorkspaceStore::renderFooter() ?>
  </div>
  <?php if ($user !== null): ?>
    <?= WorkspaceStore::renderCreateDialog($csrf, 'index.php') ?>
  <?php endif; ?>
  <script>
    document.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-pw-toggle]');
      if (!btn) return;
      const input = document.getElementById(btn.getAttribute('data-pw-toggle'));
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      const use = btn.querySelector('use');
      if (use) use.setAttribute('href', show ? '#ds-i-eye-off' : '#ds-i-eye');
    });

    const dashSearch = document.getElementById('dash-search');
    const dashTable = document.getElementById('dash-table');
    if (dashSearch && dashTable) {
      const rows = Array.from(dashTable.querySelectorAll('tbody tr'));
      dashSearch.addEventListener('input', () => {
        const q = dashSearch.value.trim().toLowerCase();
        rows.forEach((tr) => { tr.hidden = q !== '' && !(tr.dataset.q || '').includes(q); });
      });
    }
  </script>
</body>
</html>

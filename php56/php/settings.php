<?php
/**
 * DATASTORM · การตั้งค่า (Sidebar ชั้นที่ 2: ข้อมูลส่วนตัว · สถิติ · ออกจากระบบ)
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/DataStorm.php';
require __DIR__ . '/Auth.php';
require __DIR__ . '/CsvToMysql.php';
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
$stats     = $wsCurrent !== null ? new StatsService(null, ['workspace' => $wsCurrent['id']]) : null;

$defaultYear  = StatsService::currentYearBE();
$selectedYear = isset($_REQUEST['year']) ? max(2560, min(2600, (int) $_REQUEST['year'])) : $defaultYear;
$yearOptions  = [$defaultYear + 1, $defaultYear, $defaultYear - 1, $defaultYear - 2, $defaultYear - 3];

$isAdmin = Auth::isAdmin($user);
$tab = (string) ((isset($_REQUEST['tab']) ? $_REQUEST['tab'] : ($isAdmin ? 'stats' : 'profile')));
if (!in_array($tab, ['profile', 'stats', 'users', 'feedback'], true) || (!$isAdmin && $tab !== 'profile')) {
    $tab = $isAdmin ? 'stats' : 'profile';
}
$section = (string) ((isset($_REQUEST['section']) ? $_REQUEST['section'] : 'chart'));
if (!in_array($section, ['chart', 'mapping', 'owners', 'table', 'files', 'manage', 'targets', 'audit', 'workspaces', 'api'], true)) {
    $section = 'chart';
}
if ($wsCurrent === null && $tab === 'stats') {
    $section = 'workspaces';
}

$sourcesFile = __DIR__ . '/storage/year_sources.json';
$loadSources = static function () use ($sourcesFile) {
    if (!is_file($sourcesFile)) {
        return [];
    }
    $raw = @file_get_contents($sourcesFile);
    $data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : [];
    return is_array($data) ? $data : [];
};
$saveSources = static function (array $data) use ($sourcesFile) {
    $dir = dirname($sourcesFile);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $tmp = $sourcesFile . '.tmp.' . bin2hex(random_bytes(4));
    file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    rename($tmp, $sourcesFile);
};

$error = null;
$flash = isset($_GET['flash']) ? (string) $_GET['flash'] : null;

if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET')) === 'POST') {
    if (!Auth::verifyCsrf((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        $error = 'เซสชันหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } else {
        $action = (string) ((isset($_POST['action']) ? $_POST['action'] : ''));
        $profileActions = ['update_profile', 'change_password'];
        if (!$isAdmin && !in_array($action, $profileActions, true)) {
            $error = 'เฉพาะผู้ดูแลระบบ (Admin) เท่านั้นที่สามารถแก้ไขการตั้งค่านี้ได้';
        } elseif ($action === 'upload_year_file') {
            $tab = 'stats';
            $section = 'files';
            $hasUpload = isset($_FILES['source_file']) && ((isset($_FILES['source_file']['error']) ? $_FILES['source_file']['error'] : UPLOAD_ERR_NO_FILE)) === UPLOAD_ERR_OK;
            if (!$hasUpload) {
                $error = 'กรุณาเลือกไฟล์ .xlsx หรือ .csv';
            } else {
                $tmpPath    = (string) $_FILES['source_file']['tmp_name'];
                $origName   = (string) ((isset($_FILES['source_file']['name']) ? $_FILES['source_file']['name'] : 'source.xlsx'));
                $sheetInput = trim((string) ((isset($_POST['sheet_name']) ? $_POST['sheet_name'] : '')));

                try {
                    $entry = WorkspaceStore::importSourceFileForYear(
                        (string) $wsCurrent['id'],
                        $selectedYear,
                        $tmpPath,
                        $origName,
                        (string) $user['name'],
                        $sheetInput !== '' ? $sheetInput : null,
                        $stats
                    );
                    $msg = "ตั้งค่าไฟล์หลัก พ.ศ. {$selectedYear} เรียบร้อยแล้ว ({$entry['filename']} · ซิงก์ {$entry['services']} รายการ / {$entry['cells']} ช่อง)";
                    header('Location: settings.php?tab=stats&section=files&year=' . $selectedYear . '&flash=' . urlencode($msg));
                    exit;
                } catch (Exception $e) {
                    $error = $e->getMessage();
                }
            }
        } elseif ($action === 'save_chart_config') {
            $wsStore->updateConfig((string) $wsCurrent['id'], [
                'chart_type'     => (string) ((isset($_POST['chart_type']) ? $_POST['chart_type'] : 'bar')),
                'show_values'    => !empty($_POST['show_values']),
                'rounded'        => !empty($_POST['rounded']),
                'gradient'       => !empty($_POST['gradient']),
                'chart_height'   => (int) ((isset($_POST['chart_height']) ? $_POST['chart_height'] : 300)),
                'palette_preset' => (string) ((isset($_POST['palette_preset']) ? $_POST['palette_preset'] : 'bright')),
                'chart_colors'   => is_array((isset($_POST['chart_colors']) ? $_POST['chart_colors'] : null)) ? $_POST['chart_colors'] : [],
            ]);
            header('Location: settings.php?tab=stats&section=chart&year=' . $selectedYear . '&flash=' . urlencode('บันทึกการตั้งค่ากราฟและชุดสีเรียบร้อยแล้ว'));
            exit;
        } elseif ($action === 'update_profile') {
            $tab = 'profile';
            $res = $auth->updateProfile(
                (string) $user['id'],
                (string) ((isset($_POST['profile_name']) ? $_POST['profile_name'] : '')),
                (string) ((isset($_POST['profile_email']) ? $_POST['profile_email'] : ''))
            );
            if ($res['ok']) {
                header('Location: settings.php?tab=profile&year=' . $selectedYear . '&flash=' . urlencode('บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว'));
                exit;
            }
            $error = (isset($res['error']) ? $res['error'] : 'ไม่สามารถบันทึกข้อมูลส่วนตัวได้');
        } elseif ($action === 'change_password') {
            $tab = 'profile';
            $res = $auth->changePassword(
                (string) $user['id'],
                (string) ((isset($_POST['current_password']) ? $_POST['current_password'] : '')),
                (string) ((isset($_POST['new_password']) ? $_POST['new_password'] : '')),
                (string) ((isset($_POST['confirm_password']) ? $_POST['confirm_password'] : ''))
            );
            if ($res['ok']) {
                header('Location: settings.php?tab=profile&year=' . $selectedYear . '&flash=' . urlencode('เปลี่ยนรหัสผ่านเรียบร้อยแล้ว'));
                exit;
            }
            $error = (isset($res['error']) ? $res['error'] : 'ไม่สามารถเปลี่ยนรหัสผ่านได้');
        } elseif ($action === 'save_owner_map') {
            Auth::saveOwnerMap((string) $wsCurrent['id'], (array) ((isset($_POST['owner_map']) ? $_POST['owner_map'] : [])));
            header('Location: settings.php?tab=stats&section=mapping&year=' . $selectedYear . '&flash=' . urlencode('บันทึกการจับคู่ผู้รับผิดชอบกับบัญชีผู้ใช้แล้ว'));
            exit;
        } elseif ($action === 'save_service_owners') {
            $stats->updateServiceOwners((array) ((isset($_POST['service_owner']) ? $_POST['service_owner'] : [])));
            header('Location: settings.php?tab=stats&section=owners&year=' . $selectedYear . '&flash=' . urlencode('บันทึกผู้รับผิดชอบแต่ละรายการเรียบร้อยแล้ว'));
            exit;
        } elseif ($action === 'save_table_columns') {
            $labels = is_array((isset($_POST['col_label']) ? $_POST['col_label'] : null)) ? $_POST['col_label'] : [];
            $exprs  = is_array((isset($_POST['col_formula']) ? $_POST['col_formula'] : null)) ? $_POST['col_formula'] : [];
            $cols = [];
            foreach ($labels as $i => $lbl) {
                $lbl = trim((string) $lbl);
                $ex  = trim((string) ((isset($exprs[$i]) ? $exprs[$i] : '')));
                if ($lbl !== '' && $ex !== '') {
                    $cols[] = ['label' => $lbl, 'mode' => 'formula', 'formula' => $ex];
                }
            }
            $wsStore->updateConfig((string) $wsCurrent['id'], ['table_columns' => $cols]);
            header('Location: settings.php?tab=stats&section=table&year=' . $selectedYear . '&flash=' . urlencode('บันทึกคอลัมน์สูตรคำนวณเรียบร้อยแล้ว'));
            exit;
        } elseif ($action === 'save_table_config') {
            $modes = is_array((isset($_POST['row_mode']) ? $_POST['row_mode'] : null)) ? $_POST['row_mode'] : [];
            $exprs = is_array((isset($_POST['row_formula']) ? $_POST['row_formula'] : null)) ? $_POST['row_formula'] : [];
            $cfgPayload = [];
            foreach ($modes as $sid => $mVal) {
                $cfgPayload[$sid] = [
                    'mode'    => (string) $mVal,
                    'formula' => (string) ((isset($exprs[$sid]) ? $exprs[$sid] : '')),
                ];
            }
            $wsStore->updateConfig((string) $wsCurrent['id'], ['table_config' => $cfgPayload]);
            header('Location: settings.php?tab=stats&section=table&year=' . $selectedYear . '&flash=' . urlencode('บันทึกการตั้งค่าตารางและสูตรคำนวณเรียบร้อยแล้ว'));
            exit;
        } elseif ($action === 'clear_year_source') {
            $delKey = (string) ((isset($_POST['target_key']) ? $_POST['target_key'] : ''));
            $sources = $loadSources();
            if (isset($sources[$delKey]) && (((isset($sources[$delKey]['workspace']) ? $sources[$delKey]['workspace'] : WorkspaceStore::DEFAULT_ID)) === (string) $wsCurrent['id'])) {
                unset($sources[$delKey]);
                $saveSources($sources);
            }
            header('Location: settings.php?tab=stats&section=files&year=' . $selectedYear . '&flash=' . urlencode('ลบการผูกไฟล์หลักแล้ว'));
            exit;
        } elseif ($action === 'update_workspace') {
            $wsStore->updateConfig((string) $wsCurrent['id'], [
                'name'         => (string) ((isset($_POST['ws_name']) ? $_POST['ws_name'] : '')),
                'desc'         => (string) ((isset($_POST['ws_desc']) ? $_POST['ws_desc'] : '')),
                'deadline_day' => (int) ((isset($_POST['deadline_day']) ? $_POST['deadline_day'] : 0)),
            ]);
            $stats->logAudit((string) $user['id'], (string) $user['name'], 'update_workspace', 'workspace', (string) $wsCurrent['id']);
            header('Location: settings.php?tab=stats&section=manage&year=' . $selectedYear . '&flash=' . urlencode('บันทึกข้อมูลพื้นที่ทำงานและวันปิดรับข้อมูลแล้ว'));
            exit;
        } elseif ($action === 'delete_workspace') {
            if ($wsCurrent !== null) {
                $wsStore->delete((string) $wsCurrent['id']);
            }
            header('Location: ../index.php');
            exit;
        } elseif ($action === 'create_workspace_item') {
            $section = 'workspaces';
            $prevWsId = $wsCurrent !== null ? (string) $wsCurrent['id'] : null;
            $created = null;
            try {
                $created = $wsStore->create((string) (isset($_POST['ws_name']) ? $_POST['ws_name'] : ''), (string) (isset($_POST['ws_desc']) ? $_POST['ws_desc'] : ''));
                $wsYear = isset($_POST['ws_year']) ? max(2560, min(2600, (int) $_POST['ws_year'])) : $selectedYear;
                $hasUpload = isset($_FILES['ws_source_file']) && (isset($_FILES['ws_source_file']['error']) ? $_FILES['ws_source_file']['error'] : UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
                if ($hasUpload) {
                    WorkspaceStore::importSourceFileForYear(
                        (string) $created['id'],
                        $wsYear,
                        (string) $_FILES['ws_source_file']['tmp_name'],
                        (string) (isset($_FILES['ws_source_file']['name']) ? $_FILES['ws_source_file']['name'] : 'source.xlsx'),
                        (string) (isset($user['name']) ? $user['name'] : 'system')
                    );
                }
                if ($prevWsId !== null) {
                    $_SESSION['ds_workspace'] = $prevWsId;
                }
                if ($stats !== null) {
                    $stats->logAudit((string) $user['id'], (string) $user['name'], 'create_workspace', 'workspace', (string) $created['id']);
                }
                header('Location: settings.php?tab=stats&section=workspaces&year=' . $selectedYear . '&flash=' . urlencode('สร้างพื้นที่ทำงาน "' . $created['name'] . '" เรียบร้อยแล้ว'));
                exit;
            } catch (Exception $e) {
                if ($created !== null && !empty($created['id'])) {
                    $wsStore->delete((string) $created['id'], $prevWsId);
                }
                $error = $e->getMessage();
            }
        } elseif ($action === 'update_workspace_item') {
            $section = 'workspaces';
            $targetWsId = (string) (isset($_POST['ws_id']) ? $_POST['ws_id'] : '');
            if ($targetWsId === '') {
                $error = 'ไม่พบรหัสพื้นที่ทำงาน';
            } else {
                $wsStore->updateConfig($targetWsId, [
                    'name'         => (string) (isset($_POST['ws_name']) ? $_POST['ws_name'] : ''),
                    'desc'         => (string) (isset($_POST['ws_desc']) ? $_POST['ws_desc'] : ''),
                    'deadline_day' => (int) (isset($_POST['deadline_day']) ? $_POST['deadline_day'] : 0),
                ]);
                if ($stats !== null) {
                    $stats->logAudit((string) $user['id'], (string) $user['name'], 'update_workspace', 'workspace', $targetWsId);
                }
                header('Location: settings.php?tab=stats&section=workspaces&year=' . $selectedYear . '&flash=' . urlencode('อัปเดตข้อมูลพื้นที่ทำงานเรียบร้อยแล้ว'));
                exit;
            }
        } elseif ($action === 'delete_workspace_item') {
            $section = 'workspaces';
            $delWsId = (string) (isset($_POST['ws_id']) ? $_POST['ws_id'] : '');
            if ($delWsId === '') {
                $error = 'ไม่พบรหัสพื้นที่ทำงาน';
            } else {
                $wsStore->delete($delWsId);
                if ($stats !== null) {
                    $stats->logAudit((string) $user['id'], (string) $user['name'], 'delete_workspace', 'workspace', $delWsId);
                }
                header('Location: settings.php?tab=stats&section=workspaces&year=' . $selectedYear . '&flash=' . urlencode('ลบพื้นที่ทำงานเรียบร้อยแล้ว'));
                exit;
            }
        } elseif ($action === 'api_probe') {
            header('Content-Type: application/json; charset=UTF-8');
            $res = WorkspaceStore::fetchJsonUrl(
                (string) (isset($_POST['api_url']) ? $_POST['api_url'] : ''),
                (string) (isset($_POST['api_method']) ? $_POST['api_method'] : 'GET'),
                (string) (isset($_POST['api_headers']) ? $_POST['api_headers'] : '')
            );
            if (!$res['ok']) {
                echo json_encode(['ok' => false, 'error' => $res['error'], 'paths' => []], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $paths = WorkspaceStore::flattenJsonPaths($res['data'], '', 120);
            echo json_encode(['ok' => true, 'paths' => $paths, 'error' => ''], JSON_UNESCAPED_UNICODE);
            exit;
        } elseif ($action === 'save_api_mapping') {
            $section = 'api';
            if ($wsCurrent === null) {
                $error = 'ยังไม่มีพื้นที่ทำงาน';
            } else {
                $sid = (int) (isset($_POST['service_id']) ? $_POST['service_id'] : 0);
                $url = trim((string) (isset($_POST['api_url']) ? $_POST['api_url'] : ''));
                $jp  = trim((string) (isset($_POST['json_path']) ? $_POST['json_path'] : ''));
                $mth = strtoupper(trim((string) (isset($_POST['api_method']) ? $_POST['api_method'] : 'GET')));
                $hdr = trim((string) (isset($_POST['api_headers']) ? $_POST['api_headers'] : ''));
                if ($sid <= 0 || $url === '' || $jp === '' || !preg_match('#^https?://#i', $url)) {
                    $error = 'กรุณาเลือกรายการบริการ ระบุ URL (http/https) และเลือก JSON Path ให้ครบถ้วน';
                } else {
                    $curMaps = (isset($wsCurrent['api_mappings']) && is_array($wsCurrent['api_mappings'])) ? $wsCurrent['api_mappings'] : [];
                    $nextMaps = array_values(array_filter($curMaps, static function (array $m) use ($sid) { return (int) (isset($m['service_id']) ? $m['service_id'] : 0) !== $sid; }));
                    $nextMaps[] = [
                        'service_id' => $sid,
                        'url'        => $url,
                        'method'     => in_array($mth, ['GET', 'POST'], true) ? $mth : 'GET',
                        'headers'    => $hdr,
                        'json_path'  => $jp,
                    ];
                    $wsStore->updateConfig((string) $wsCurrent['id'], ['api_mappings' => $nextMaps]);
                    if ($stats !== null) {
                        $stats->logAudit((string) $user['id'], (string) $user['name'], 'save_api_mapping', 'service', (string) $sid, ['json_path' => $jp]);
                    }
                    header('Location: settings.php?tab=stats&section=api&year=' . $selectedYear . '&flash=' . urlencode('บันทึกการดึงค่าจาก API เรียบร้อยแล้ว'));
                    exit;
                }
            }
        } elseif ($action === 'delete_api_mapping') {
            $section = 'api';
            $sid = (int) (isset($_POST['service_id']) ? $_POST['service_id'] : 0);
            if ($wsCurrent !== null && $sid > 0) {
                $curMaps = (isset($wsCurrent['api_mappings']) && is_array($wsCurrent['api_mappings'])) ? $wsCurrent['api_mappings'] : [];
                $nextMaps = array_values(array_filter($curMaps, static function (array $m) use ($sid) { return (int) (isset($m['service_id']) ? $m['service_id'] : 0) !== $sid; }));
                $wsStore->updateConfig((string) $wsCurrent['id'], ['api_mappings' => $nextMaps]);
                header('Location: settings.php?tab=stats&section=api&year=' . $selectedYear . '&flash=' . urlencode('ลบการจับคู่ API แล้ว'));
                exit;
            }
        } elseif ($action === 'sync_api_month') {
            $section = 'api';
            $syncMonth = isset($_POST['sync_month']) ? max(1, min(12, (int) $_POST['sync_month'])) : (int) date('n');
            $curMaps = ($wsCurrent !== null && isset($wsCurrent['api_mappings']) && is_array($wsCurrent['api_mappings'])) ? $wsCurrent['api_mappings'] : [];
            if ($stats !== null && $curMaps) {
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
                $savedCnt = $vals ? $stats->saveMonthBatch($selectedYear, $syncMonth, $vals, (string) $user['name'], [], true, (string) $user['id']) : 0;
                header('Location: settings.php?tab=stats&section=api&year=' . $selectedYear . '&flash=' . urlencode("ดึงค่าจาก API เข้าเดือน" . StatsService::MONTHS[$syncMonth] . " เรียบร้อยแล้ว ({$savedCnt} รายการ)"));
                exit;
            }
            $error = 'ยังไม่มีรายการที่ตั้งค่า API ไว้';
        } elseif ($action === 'update_service') {
            $sid = (int) ((isset($_POST['service_id']) ? $_POST['service_id'] : 0));
            $stats->updateService(
                $sid,
                (string) ((isset($_POST['svc_name']) ? $_POST['svc_name'] : '')),
                (string) ((isset($_POST['svc_unit']) ? $_POST['svc_unit'] : 'คน')),
                (string) ((isset($_POST['svc_owner']) ? $_POST['svc_owner'] : '')),
                (string) ((isset($_POST['svc_category']) ? $_POST['svc_category'] : 'บริการห้องสมุด'))
            );
            $stats->logAudit((string) $user['id'], (string) $user['name'], 'update_service', 'service', (string) $sid);
            header('Location: settings.php?tab=stats&section=manage&year=' . $selectedYear . '&flash=' . urlencode('อัปเดตรายการบริการเรียบร้อยแล้ว'));
            exit;
        } elseif ($action === 'archive_service') {
            $sid = (int) ((isset($_POST['service_id']) ? $_POST['service_id'] : 0));
            $stats->archiveService($sid);
            $stats->logAudit((string) $user['id'], (string) $user['name'], 'archive_service', 'service', (string) $sid);
            header('Location: settings.php?tab=stats&section=manage&year=' . $selectedYear . '&flash=' . urlencode('ซ่อน/เก็บถาวรรายการบริการแล้ว'));
            exit;
        } elseif ($action === 'restore_service') {
            $sid = (int) ((isset($_POST['service_id']) ? $_POST['service_id'] : 0));
            $stats->restoreService($sid);
            $stats->logAudit((string) $user['id'], (string) $user['name'], 'restore_service', 'service', (string) $sid);
            header('Location: settings.php?tab=stats&section=manage&year=' . $selectedYear . '&flash=' . urlencode('กู้คืนรายการบริการเรียบร้อยแล้ว'));
            exit;
        } elseif ($action === 'reorder_services') {
            $ids = is_array((isset($_POST['order_ids']) ? $_POST['order_ids'] : null)) ? $_POST['order_ids'] : [];
            $stats->reorderServices($ids);
            $stats->logAudit((string) $user['id'], (string) $user['name'], 'reorder_services', 'workspace', (string) $wsCurrent['id']);
            header('Location: settings.php?tab=stats&section=manage&year=' . $selectedYear . '&flash=' . urlencode('บันทึกลำดับรายการบริการแล้ว'));
            exit;
        } elseif ($action === 'toggle_month_lock') {
            $lockMonth = (int) ((isset($_POST['lock_month']) ? $_POST['lock_month'] : 0));
            $lockState = !empty($_POST['lock_state']);
            $stats->setMonthLock($selectedYear, $lockMonth, $lockState, (string) $user['name']);
            $stats->logAudit((string) $user['id'], (string) $user['name'], $lockState ? 'lock_month' : 'unlock_month', 'month', "{$selectedYear}-{$lockMonth}");
            header('Location: settings.php?tab=stats&section=manage&year=' . $selectedYear . '&flash=' . urlencode(($lockState ? 'ล็อกปิดยอด' : 'ปลดล็อก') . 'เดือน' . StatsService::MONTHS[$lockMonth] . ' แล้ว'));
            exit;
        } elseif ($action === 'save_targets') {
            $targetsIn = is_array((isset($_POST['targets']) ? $_POST['targets'] : null)) ? $_POST['targets'] : [];
            $cntT = $stats->saveTargets($selectedYear, $targetsIn);
            $stats->logAudit((string) $user['id'], (string) $user['name'], 'save_targets', 'kpi', (string) $selectedYear, ['count' => $cntT]);
            header('Location: settings.php?tab=stats&section=targets&year=' . $selectedYear . '&flash=' . urlencode("บันทึกเป้าหมาย KPI พ.ศ. {$selectedYear} เรียบร้อยแล้ว ({$cntT} รายการ)"));
            exit;
        } elseif ($action === 'set_user_role') {
            $tab = 'users';
            $uid = (string) ((isset($_POST['target_user_id']) ? $_POST['target_user_id'] : ''));
            $role = (string) ((isset($_POST['target_role']) ? $_POST['target_role'] : 'member'));
            if ($uid === (string) $user['id']) {
                $error = 'ไม่สามารถเปลี่ยนบทบาทของบัญชีตัวเองได้';
            } else {
                $auth->setUserRole($uid, $role);
                if ($stats !== null) {
                    $stats->logAudit((string) $user['id'], (string) $user['name'], 'set_user_role', 'user', $uid, ['role' => $role]);
                }
                header('Location: settings.php?tab=users&year=' . $selectedYear . '&flash=' . urlencode('อัปเดตบทบาทผู้ใช้เรียบร้อยแล้ว'));
                exit;
            }
        } elseif ($action === 'toggle_user_suspend') {
            $tab = 'users';
            $uid = (string) ((isset($_POST['target_user_id']) ? $_POST['target_user_id'] : ''));
            $susp = !empty($_POST['suspend_state']);
            if ($uid === (string) $user['id']) {
                $error = 'ไม่สามารถระงับบัญชีของตัวเองได้';
            } else {
                $auth->setUserSuspended($uid, $susp);
                if ($stats !== null) {
                    $stats->logAudit((string) $user['id'], (string) $user['name'], $susp ? 'suspend_user' : 'unsuspend_user', 'user', $uid);
                }
                header('Location: settings.php?tab=users&year=' . $selectedYear . '&flash=' . urlencode($susp ? 'ระงับบัญชีผู้ใช้แล้ว' : 'ปลดระงับบัญชีผู้ใช้แล้ว'));
                exit;
            }
        } elseif ($action === 'admin_reset_pw') {
            $tab = 'users';
            $uid = (string) ((isset($_POST['target_user_id']) ? $_POST['target_user_id'] : ''));
            $newPw = (string) ((isset($_POST['reset_password']) ? $_POST['reset_password'] : ''));
            $res = $auth->adminResetPassword($uid, $newPw);
            if ($res['ok']) {
                if ($stats !== null) {
                    $stats->logAudit((string) $user['id'], (string) $user['name'], 'admin_reset_pw', 'user', $uid);
                }
                header('Location: settings.php?tab=users&year=' . $selectedYear . '&flash=' . urlencode('รีเซ็ตรหัสผ่านผู้ใช้เรียบร้อยแล้ว'));
                exit;
            }
            $error = (isset($res['error']) ? $res['error'] : 'ไม่สามารถรีเซ็ตรหัสผ่านได้');
        } elseif ($action === 'update_feedback_status') {
            $tab = 'feedback';
            $fbFile = __DIR__ . '/storage/feedback.json';
            $fbId = (string) ((isset($_POST['feedback_id']) ? $_POST['feedback_id'] : ''));
            $fbStatus = (string) ((isset($_POST['feedback_status']) ? $_POST['feedback_status'] : 'pending'));
            if (is_file($fbFile)) {
                $fbList = json_decode((string) file_get_contents($fbFile), true) ?: [];
                foreach ($fbList as &$fbItem) {
                    if ((string) ((isset($fbItem['id']) ? $fbItem['id'] : '')) === $fbId) {
                        $fbItem['status'] = $fbStatus;
                    }
                }
                unset($fbItem);
                file_put_contents($fbFile, json_encode($fbList, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }
            header('Location: settings.php?tab=feedback&year=' . $selectedYear . '&flash=' . urlencode('อัปเดตสถานะข้อเสนอแนะแล้ว'));
            exit;
        }
    }
}

$allSources = $loadSources();
$wsSources = $wsCurrent !== null ? array_filter($allSources, static function (array $info) use ($wsCurrent) { return (((isset($info['workspace']) ? $info['workspace'] : 'ita-eservice')) === $wsCurrent['id']); }) : [];
$allUsers = $auth->listUsers();
$ownerMap = $wsCurrent !== null ? Auth::ownerMap((string) $wsCurrent['id']) : [];
$allServices = $stats !== null ? $stats->listServices() : [];
$ownerCounts = [];
foreach ($allServices as $svc) {
    $ow = trim((string) ((isset($svc['owner_name']) ? $svc['owner_name'] : '')));
    if ($ow !== '') {
        $ownerCounts[$ow] = ((isset($ownerCounts[$ow]) ? $ownerCounts[$ow] : 0)) + 1;
    }
}
arsort($ownerCounts);
$csrf = Auth::csrf();
$initials = mb_strtoupper(mb_substr((string) $user['name'], 0, 1));
?>
<!doctype html>
<html lang="th" data-theme="dark">
<head>
  <?= DataStorm::head('การตั้งค่า · DATASTORM', ['css' => 'dist/datastorm.css']) ?>
  <style>
    .ds-settings-grid {
      display: grid;
      grid-template-columns: 224px minmax(0, 1fr);
      gap: 1.5rem;
      align-items: start;
    }
    .ds-settings-nav {
      position: sticky;
      top: 4.5rem;
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
      padding: 0.75rem;
      background: var(--ds-surface-1);
      border: 1px solid var(--ds-border);
      border-radius: var(--ds-radius-lg);
    }
    .ds-settings-nav__group {
      padding: 0.55rem 0.65rem 0.2rem;
      font-size: 0.7rem;
      font-weight: 600;
      letter-spacing: 0.04em;
      color: var(--ds-muted-foreground);
    }
    .ds-settings-nav__sep {
      height: 1px;
      margin: 0.4rem 0.35rem;
      background: var(--ds-border);
    }
    @media (max-width: 900px) {
      .ds-settings-grid { grid-template-columns: 1fr; gap: 1rem; }
      .ds-settings-nav {
        position: static;
        flex-direction: row;
        align-items: center;
        overflow-x: auto;
        gap: 0.3rem;
        padding: 0.5rem;
        white-space: nowrap;
      }
      .ds-settings-nav__group,
      .ds-settings-nav__sep { display: none; }
      .ds-settings-nav form { margin-top: 0 !important; }
    }
    .ds-settings-group summary {
      list-style: none;
      cursor: pointer;
      justify-content: space-between;
    }
    .ds-settings-group summary::-webkit-details-marker { display: none; }
    .ds-settings-group__chev {
      transition: transform 160ms ease;
    }
    .ds-settings-group[open] .ds-settings-group__chev {
      transform: rotate(180deg);
    }
    .ds-settings-sub {
      display: flex;
      flex-direction: column;
      gap: 0.15rem;
      margin: 0.2rem 0 0.25rem 0.65rem;
      padding-left: 0.55rem;
      border-left: 1px solid color-mix(in srgb, var(--ds-foreground) 12%, transparent);
    }
    .ds-settings-sub .ds-ent-nav__item {
      font-size: var(--ds-text-xs);
      padding: 0.4rem 0.6rem;
    }
    .ds-collapse-card {
      padding: 0 !important;
      overflow: hidden;
    }
    .ds-collapse-card__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      padding: 1rem 1.25rem;
      cursor: pointer;
      list-style: none;
      user-select: none;
      transition: background 150ms ease;
    }
    .ds-collapse-card__head::-webkit-details-marker { display: none; }
    .ds-collapse-card__head:hover {
      background: var(--ds-surface-2);
    }
    .ds-collapse-card[open] > .ds-collapse-card__head {
      background: var(--ds-surface-2);
      border-bottom: 1px solid var(--ds-border);
    }
    .ds-collapse-card__left {
      display: flex;
      align-items: center;
      gap: 0.85rem;
      min-width: 0;
    }
    .ds-collapse-card__icon {
      width: 2.25rem;
      height: 2.25rem;
      border-radius: var(--ds-radius-md);
      background: var(--ds-surface-2);
      border: 1px solid var(--ds-border);
      color: var(--ds-foreground);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-family: var(--ds-font-mono);
      font-size: var(--ds-text-xs);
      font-weight: 700;
      flex-shrink: 0;
    }
    .ds-collapse-card[open] .ds-collapse-card__icon {
      background: var(--ds-foreground);
      color: var(--ds-background);
      border-color: var(--ds-foreground);
    }
    .ds-collapse-card__meta {
      display: flex;
      flex-direction: column;
      gap: 0.2rem;
      min-width: 0;
    }
    .ds-collapse-card__title-row {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 0.5rem;
    }
    .ds-collapse-card__toggle {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.4rem 0.85rem;
      border-radius: var(--ds-radius-full);
      border: 1px solid var(--ds-border);
      background: var(--ds-surface-2);
      color: var(--ds-foreground);
      font-size: var(--ds-text-xs);
      font-weight: 500;
      white-space: nowrap;
      flex-shrink: 0;
      transition: background 150ms ease, border-color 150ms ease;
    }
    .ds-collapse-card__head:hover .ds-collapse-card__toggle {
      border-color: color-mix(in srgb, var(--ds-foreground) 30%, transparent);
    }
    .ds-collapse-card[open] .ds-collapse-card__toggle {
      background: var(--ds-foreground);
      color: var(--ds-background);
      border-color: var(--ds-foreground);
    }
    .ds-collapse-card__chev {
      transition: transform 180ms ease;
    }
    .ds-collapse-card[open] .ds-collapse-card__chev {
      transform: rotate(180deg);
    }
    .ds-collapse-card__lbl-open { display: none; }
    .ds-collapse-card[open] .ds-collapse-card__lbl-closed { display: none; }
    .ds-collapse-card[open] .ds-collapse-card__lbl-open { display: inline; }
    .ds-collapse-card__body {
      padding: 1.15rem 1.25rem 1.25rem;
    }
    @media (max-width: 639px) {
      .ds-collapse-card__head {
        flex-direction: column;
        align-items: stretch;
        gap: 0.75rem;
      }
      .ds-collapse-card__toggle {
        justify-content: center;
      }
    }
    .ds-owner-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 0.75rem;
      padding: 0.75rem 1rem;
      border-radius: var(--ds-radius-lg);
      background: var(--ds-surface-2);
    }
    .ds-owner-bar__left,
    .ds-owner-bar__right {
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 0.5rem;
    }
    .ds-owner-pill {
      display: inline-flex;
      align-items: center;
      padding: 0.2rem 0.6rem;
      border-radius: var(--ds-radius-full);
      background: var(--ds-surface-3);
      color: var(--ds-foreground);
      font-size: var(--ds-text-xs);
      font-weight: 500;
      font-variant-numeric: tabular-nums;
    }
    .ds-owner-table {
      border-radius: var(--ds-radius-lg);
      background: var(--ds-surface-2);
      overflow: hidden;
    }
    .ds-owner-table__head {
      display: grid;
      grid-template-columns: 1.5rem 2.25rem minmax(0, 1fr) 13.5rem;
      align-items: center;
      gap: 0.75rem;
      padding: 0.6rem 1rem;
      background: var(--ds-surface-3);
      font-size: var(--ds-text-xs);
      font-weight: 600;
      color: var(--ds-muted-foreground);
    }
    .ds-owner-table__body {
      max-height: 26rem;
      overflow-y: auto;
    }
    .ds-owner-row {
      display: grid;
      grid-template-columns: 1.5rem 2.25rem minmax(0, 1fr) 13.5rem;
      align-items: center;
      gap: 0.75rem;
      padding: 0.55rem 1rem;
      border-top: 1px solid color-mix(in srgb, var(--ds-foreground) 6%, transparent);
      transition: background-color 140ms ease;
    }
    .ds-owner-row:hover {
      background: color-mix(in srgb, var(--ds-foreground) 3%, transparent);
    }
    .ds-owner-row.is-selected {
      background: color-mix(in srgb, var(--ds-foreground) 8%, transparent);
    }
    .ds-owner-row__name {
      display: flex;
      align-items: baseline;
      gap: 0.4rem;
      min-width: 0;
      cursor: pointer;
    }
    .ds-owner-row__title {
      font-size: var(--ds-text-sm);
      font-weight: 500;
      color: var(--ds-foreground);
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }
    .ds-owner-row__unit {
      font-size: var(--ds-text-xs);
      color: var(--ds-muted-foreground);
      flex: none;
    }
    .ds-owner-mgr .ds-checkbox {
      border: 1.5px solid color-mix(in srgb, var(--ds-foreground) 34%, transparent);
      background-color: var(--ds-background);
    }
    .ds-owner-mgr .ds-checkbox:checked,
    .ds-owner-mgr .ds-checkbox:indeterminate {
      border-color: var(--ds-primary);
      background-color: var(--ds-primary);
    }
    .ds-owner-mgr .ds-input--surface {
      height: 2.1rem;
      font-size: var(--ds-text-xs);
      background: var(--ds-background);
      border: 1px solid color-mix(in srgb, var(--ds-foreground) 12%, transparent);
    }
    .ds-owner-mgr .ds-input--surface:focus {
      border-color: var(--ds-foreground);
    }
    .ds-map-table {
      border-radius: var(--ds-radius-lg);
      background: var(--ds-surface-2);
    }
    .ds-map-table__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      padding: 0.6rem 1rem;
      border-radius: var(--ds-radius-lg) var(--ds-radius-lg) 0 0;
      background: var(--ds-surface-3);
      font-size: var(--ds-text-xs);
      font-weight: 600;
      color: var(--ds-muted-foreground);
    }
    .ds-map-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      padding: 0.65rem 1rem;
      border-top: 1px solid color-mix(in srgb, var(--ds-foreground) 6%, transparent);
    }
    .ds-map-row:hover {
      background: color-mix(in srgb, var(--ds-foreground) 3%, transparent);
    }
    .ds-map-row__info {
      display: flex;
      align-items: center;
      gap: 0.55rem;
      min-width: 0;
    }
    .ds-map-row .ds-user-picker__trigger {
      background: var(--ds-background);
      border: 1px solid color-mix(in srgb, var(--ds-foreground) 12%, transparent);
    }
    @media (max-width: 639px) {
      .ds-map-table__head { display: none; }
      .ds-map-row { flex-direction: column; align-items: stretch; gap: 0.5rem; }
      .ds-map-row .ds-user-picker,
      .ds-map-row .ds-user-picker__trigger { width: 100%; max-width: none; }
    }
    .ds-pref-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0.75rem;
      flex: 1;
    }
    .ds-pref-box {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 0.85rem;
      padding: 0.9rem 1rem;
      border-radius: var(--ds-radius-md);
      background: var(--ds-surface-2);
    }
    @media (max-width: 639px) {
      .ds-pref-grid { grid-template-columns: 1fr; }
    }
    .ds-palette-presets {
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem;
    }
    .ds-palette-chip {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      padding: 0.35rem 0.75rem;
      border: 1px solid color-mix(in srgb, var(--ds-foreground) 12%, transparent);
      border-radius: var(--ds-radius-full);
      background: var(--ds-background);
      color: var(--ds-foreground);
      font-size: var(--ds-text-xs);
      font-weight: 500;
      cursor: pointer;
      transition: background-color 140ms ease, border-color 140ms ease;
    }
    .ds-palette-chip.is-active {
      background: var(--ds-primary);
      color: var(--ds-primary-foreground);
      border-color: var(--ds-primary);
    }
    .ds-palette-dots {
      display: inline-flex;
      gap: 2px;
    }
    .ds-palette-dots span {
      width: 0.5rem;
      height: 0.5rem;
      border-radius: 999px;
    }
    .ds-swatch-grid {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 0.5rem;
    }
    @media (max-width: 479px) {
      .ds-swatch-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .ds-swatch-item {
      display: flex;
      align-items: center;
      gap: 0.45rem;
      padding: 0.35rem 0.5rem;
      border-radius: var(--ds-radius-md);
      background: var(--ds-background);
      border: 1px solid color-mix(in srgb, var(--ds-foreground) 10%, transparent);
    }
    .ds-swatch-item input[type="color"] {
      width: 1.5rem;
      height: 1.5rem;
      padding: 0;
      border: 0;
      background: transparent;
      cursor: pointer;
      border-radius: var(--ds-radius-sm);
    }
    .ds-swatch-hex {
      font-size: 0.7rem;
      font-family: var(--ds-font-mono);
      color: var(--ds-muted-foreground);
      text-transform: uppercase;
    }
    @media (max-width: 639px) {
      .ds-owner-table__head { display: none; }
      .ds-owner-row {
        grid-template-columns: 1.5rem minmax(0, 1fr);
        row-gap: 0.45rem;
      }
      .ds-owner-row__idx { display: none; }
      .ds-owner-row__input { grid-column: 2; width: 100% !important; }
    }
  </style>
</head>
<body>
  <?= DataStorm::sprite() ?>
  <div class="ds-ent-shell">
    <?= WorkspaceStore::renderShellHeader($wsAll, $wsCurrent, $user, $csrf, '../', false) ?>

    <div class="ds-ent-body">
      <!-- Sidebar ชั้นที่ 1 (Main Sidebar) -->
      <?= WorkspaceStore::renderMainSidebar($wsCurrent, 'settings', $selectedYear, null, '../') ?>

      <main class="ds-ent-main">
        <div class="ds-flex ds-items-center ds-justify-between ds-gap-3 ds-wrap">
          <div>
            <h1 class="ds-text-xl" style="margin:0">การตั้งค่า</h1>
            <p class="ds-text-sm ds-text-muted" style="margin:0.2rem 0 0"><?= $wsCurrent !== null ? ('จัดการบัญชีผู้ใช้ การแสดงผล รายการบริการ และสิทธิ์ในพื้นที่ทำงาน <strong>' . DataStorm::esc((string) $wsCurrent['name']) . '</strong>') : 'ยังไม่มีพื้นที่ทำงานในระบบ สามารถสร้างพื้นที่ทำงานใหม่หรือจัดการผู้ใช้ได้ที่นี่' ?></p>
          </div>
          <?php if ($isAdmin): ?>
            <form method="get" class="ds-row ds-gap-2" style="align-items:center;flex-wrap:nowrap;white-space:nowrap">
              <input type="hidden" name="tab" value="<?= DataStorm::esc($tab) ?>">
              <input type="hidden" name="section" value="<?= DataStorm::esc($section) ?>">
              <span class="ds-text-xs ds-text-muted">ปีข้อมูล:</span>
              <select class="ds-select ds-select--pill" name="year" aria-label="เลือกปี พ.ศ." onchange="this.form.submit()">
                <?php foreach ($yearOptions as $y): ?>
                  <option value="<?= $y ?>" <?= $y === $selectedYear ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          <?php endif; ?>
        </div>

        <?php if ($error !== null): ?>
          <?= DataStorm::alert(DataStorm::esc($error), ['variant' => 'destructive', 'title' => 'เกิดข้อผิดพลาด', 'icon' => DataStorm::icon('x-circle')]) ?>
        <?php endif; ?>
        <?php if ($flash !== null): ?>
          <?= DataStorm::alert(DataStorm::esc($flash), ['variant' => 'success', 'title' => 'ดำเนินการสำเร็จ', 'icon' => DataStorm::icon('check-circle')]) ?>
        <?php endif; ?>

        <div class="ds-settings-grid">
          <!-- Sidebar ชั้นที่ 2 (Clean Grouped Settings Nav) -->
          <nav class="ds-settings-nav" aria-label="หมวดการตั้งค่า">
            <span class="ds-settings-nav__group">บัญชีของฉัน</span>
            <a class="ds-ent-nav__item <?= $tab === 'profile' ? 'is-active' : '' ?>" href="settings.php?tab=profile&amp;year=<?= $selectedYear ?>">
              <?= DataStorm::icon('user', ['size' => 'sm']) ?> ข้อมูลส่วนตัว
            </a>
            <?php if ($isAdmin): ?>
              <div class="ds-settings-nav__sep"></div>
              <span class="ds-settings-nav__group">ตั้งค่าพื้นที่ทำงาน</span>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'workspaces') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=workspaces&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('folder', ['size' => 'sm']) ?> จัดการพื้นที่ทำงาน
              </a>
              <?php if ($wsCurrent !== null): ?>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'files') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=files&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('upload', ['size' => 'sm']) ?> ไฟล์ข้อมูลหลักประจำปี
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'manage') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=manage&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('lock', ['size' => 'sm']) ?> จัดการรายการ &amp; ล็อกเดือน
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'owners') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=owners&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('user', ['size' => 'sm']) ?> ผู้รับผิดชอบแต่ละแถว
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'mapping') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=mapping&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('link', ['size' => 'sm']) ?> จับคู่ผู้รับผิดชอบ
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'table') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=table&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('file', ['size' => 'sm']) ?> ตารางและสูตรคำนวณ
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'api') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=api&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('globe', ['size' => 'sm']) ?> ดึงค่าจาก API (JSON)
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'targets') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=targets&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('check-circle', ['size' => 'sm']) ?> เป้าหมาย KPI รายปี
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'chart') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=chart&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('settings', ['size' => 'sm']) ?> รูปแบบกราฟ
              </a>
              <a class="ds-ent-nav__item <?= ($tab === 'stats' && $section === 'audit') ? 'is-active' : '' ?>" href="settings.php?tab=stats&amp;section=audit&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('clock', ['size' => 'sm']) ?> ประวัติการแก้ไข
              </a>
              <?php endif; ?>
              <div class="ds-settings-nav__sep"></div>
              <span class="ds-settings-nav__group">ผู้ดูแลระบบ</span>
              <a class="ds-ent-nav__item <?= $tab === 'users' ? 'is-active' : '' ?>" href="settings.php?tab=users&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('users', ['size' => 'sm']) ?> จัดการผู้ใช้
              </a>
              <a class="ds-ent-nav__item <?= $tab === 'feedback' ? 'is-active' : '' ?>" href="settings.php?tab=feedback&amp;year=<?= $selectedYear ?>">
                <?= DataStorm::icon('info', ['size' => 'sm']) ?> ข้อเสนอแนะ
              </a>
            <?php endif; ?>
            <div class="ds-settings-nav__sep"></div>
            <form method="post" action="../index.php" style="margin:0">
              <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
              <input type="hidden" name="action" value="logout">
              <button class="ds-ent-nav__item" type="submit" style="width:100%;border:0;background:transparent;cursor:pointer;text-align:left;color:var(--ds-destructive)">
                <?= DataStorm::icon('arrow-right', ['size' => 'sm']) ?> ออกจากระบบ
              </button>
            </form>
          </nav>

          <div class="ds-stack" style="gap:1rem;min-width:0">
            <?php if ($tab === 'profile'): ?>
              <?php $myLinkedOwners = Auth::ownersForUser((string) $wsCurrent['id'], (string) $user['id']); ?>
              <div class="ds-bento">
                <!-- Card 1: Edit Profile -->
                <form method="post" class="ds-bento-card ds-bento-7">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="update_profile">
                  <input type="hidden" name="tab" value="profile">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">ข้อมูลบัญชีผู้ใช้</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.15rem"><?= DataStorm::esc(Auth::userHandle($user)) ?> · <?= ((isset($user['role']) ? $user['role'] : '')) === 'admin' ? 'ผู้ดูแลระบบ' : 'เจ้าหน้าที่' ?></p>
                    </div>
                    <span class="ds-avatar" style="width:2.6rem;height:2.6rem;font-size:var(--ds-text-base)"><?= DataStorm::esc($initials) ?></span>
                  </div>
                  <div class="ds-stack" style="gap:0.85rem">
                    <div class="ds-field">
                      <label class="ds-label" for="prof-name">ชื่อที่แสดง</label>
                      <input class="ds-input" id="prof-name" name="profile_name" value="<?= DataStorm::esc((string) $user['name']) ?>" minlength="2" required>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="prof-email">อีเมล</label>
                      <input class="ds-input" id="prof-email" name="profile_email" type="email" value="<?= DataStorm::esc((string) $user['email']) ?>" required>
                    </div>
                  </div>
                  <div class="ds-metric-list" style="padding-top:0.25rem">
                    <div class="ds-metric-row">
                      <span class="ds-metric-row__label">พื้นที่ทำงานปัจจุบัน</span>
                      <span class="ds-metric-row__val"><?= DataStorm::esc((string) $wsCurrent['name']) ?></span>
                    </div>
                    <div class="ds-metric-row">
                      <span class="ds-metric-row__label">ผู้รับผิดชอบที่ผูกกับบัญชีนี้</span>
                      <span class="ds-metric-row__val"><?= !empty($myLinkedOwners) ? DataStorm::esc(implode(', ', $myLinkedOwners)) : 'ยังไม่ได้ผูก' ?></span>
                    </div>
                    <?php if (!empty($user['created_at'])): ?>
                      <div class="ds-metric-row">
                        <span class="ds-metric-row__label">สร้างบัญชีเมื่อ</span>
                        <span class="ds-metric-row__val"><?= DataStorm::esc((string) $user['created_at']) ?></span>
                      </div>
                    <?php endif; ?>
                  </div>
                  <div style="display:flex;justify-content:flex-end;margin-top:auto">
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกข้อมูลส่วนตัว</button>
                  </div>
                </form>

                <!-- Card 2: Change Password -->
                <form method="post" class="ds-bento-card ds-bento-5">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="change_password">
                  <input type="hidden" name="tab" value="profile">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">เปลี่ยนรหัสผ่าน</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.15rem">อย่างน้อย 8 ตัวอักษร รวมตัวอักษรและตัวเลข</p>
                    </div>
                  </div>
                  <div class="ds-stack" style="gap:0.8rem">
                    <div class="ds-field">
                      <label class="ds-label" for="pw-cur">รหัสผ่านปัจจุบัน</label>
                      <input class="ds-input" id="pw-cur" name="current_password" type="password" autocomplete="current-password" required>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="pw-new">รหัสผ่านใหม่</label>
                      <input class="ds-input" id="pw-new" name="new_password" type="password" autocomplete="new-password" minlength="8" required>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="pw-cfm">ยืนยันรหัสผ่านใหม่</label>
                      <input class="ds-input" id="pw-cfm" name="confirm_password" type="password" autocomplete="new-password" minlength="8" required>
                    </div>
                  </div>
                  <div style="display:flex;justify-content:flex-end;margin-top:auto">
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('lock', ['size' => 'sm']) ?> อัปเดตรหัสผ่าน</button>
                  </div>
                </form>

                <!-- Card 3: Appearance & Preferences -->
                <section class="ds-bento-card ds-bento-7">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">การแสดงผลและการใช้งาน</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.15rem">บันทึกการตั้งค่าเฉพาะอุปกรณ์นี้โดยอัตโนมัติ</p>
                    </div>
                  </div>
                  <div class="ds-pref-grid">
                    <div class="ds-pref-box">
                      <div>
                        <div class="ds-text-sm" style="font-weight:500">ธีมหน้าจอ</div>
                        <div class="ds-text-xs ds-text-muted" style="margin-top:0.15rem">เลือกรูปแบบโทนสว่างหรือโทนมืด</div>
                      </div>
                      <div class="ds-row ds-gap-2" role="group" aria-label="เลือกธีมหน้าจอ" style="flex-wrap:wrap">
                        <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-pref-theme="light"><?= DataStorm::icon('sun', ['size' => 'sm']) ?> สว่าง</button>
                        <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-pref-theme="dark"><?= DataStorm::icon('moon', ['size' => 'sm']) ?> มืด</button>
                      </div>
                    </div>
                    <div class="ds-pref-box">
                      <div>
                        <div class="ds-text-sm" style="font-weight:500">มุมมองเริ่มต้นหน้าบันทึกสถิติ</div>
                        <div class="ds-text-xs ds-text-muted" style="margin-top:0.15rem">เลือกระหว่างรายการที่ต้องกรอก หรือตาราง 12 เดือน</div>
                      </div>
                      <div class="ds-row ds-gap-2" role="group" aria-label="เลือกมุมมองเริ่มต้น" style="flex-wrap:wrap">
                        <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-pref-view="todo">รายการที่ต้องกรอก</button>
                        <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-pref-view="grid">ตาราง 12 เดือน</button>
                      </div>
                    </div>
                  </div>
                </section>

                <!-- Card 4: Security & Session -->
                <section class="ds-bento-card ds-bento-5" style="justify-content:space-between">
                  <div class="ds-stack" style="gap:0.75rem">
                    <div class="ds-bento-card__head">
                      <h2 class="ds-bento-card__title">ความปลอดภัยและเซสชัน</h2>
                    </div>
                    <div class="ds-metric-list">
                      <div class="ds-metric-row">
                        <span class="ds-metric-row__label">สถานะการเข้าสู่ระบบ</span>
                        <span class="ds-metric-row__val">ใช้งานอยู่</span>
                      </div>
                      <div class="ds-metric-row">
                        <span class="ds-metric-row__label">หมดอายุเซสชัน</span>
                        <span class="ds-metric-row__val">ไม่หมดอายุอัตโนมัติ</span>
                      </div>
                      <div class="ds-metric-row">
                        <span class="ds-metric-row__label">การป้องกัน CSRF</span>
                        <span class="ds-metric-row__val">เปิดใช้งาน</span>
                      </div>
                    </div>
                  </div>
                  <form method="post" action="../index.php" style="padding-top:0.75rem">
                    <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button class="ds-btn ds-btn--secondary ds-btn--block ds-btn--sm" type="submit">
                      <?= DataStorm::icon('arrow-right', ['size' => 'sm']) ?> ออกจากระบบ
                    </button>
                  </form>
                </section>
              </div>
              <script>
                (function () {
                  function syncThemeBtns() {
                    var cur = document.documentElement.getAttribute('data-theme') || 'dark';
                    document.querySelectorAll('[data-pref-theme]').forEach(function (btn) {
                      var active = btn.dataset.prefTheme === cur;
                      btn.classList.toggle('ds-btn--primary', active);
                      btn.classList.toggle('ds-btn--secondary', !active);
                    });
                  }
                  document.querySelectorAll('[data-pref-theme]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                      var t = btn.dataset.prefTheme;
                      document.documentElement.setAttribute('data-theme', t);
                      try { localStorage.setItem('ds-theme', t); } catch (e $_e) {}
                      syncThemeBtns();
                    });
                  });
                  syncThemeBtns();

                  function syncViewBtns() {
                    var cur = 'todo';
                    try { cur = localStorage.getItem('ds-pref-monthly-view') || 'todo'; } catch (e $_e) {}
                    document.querySelectorAll('[data-pref-view]').forEach(function (btn) {
                      var active = btn.dataset.prefView === cur;
                      btn.classList.toggle('ds-btn--primary', active);
                      btn.classList.toggle('ds-btn--secondary', !active);
                    });
                  }
                  document.querySelectorAll('[data-pref-view]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                      try { localStorage.setItem('ds-pref-monthly-view', btn.dataset.prefView); } catch (e $_e) {}
                      syncViewBtns();
                    });
                  });
                  syncViewBtns();
                })();
              </script>
            <?php elseif ($tab === 'stats' && $isAdmin): ?>
              <div class="ds-bento">
                <?php if ($section === 'chart'): ?>
                <?php
                  $curChartType = (string) ((isset($wsCurrent['chart_type']) ? $wsCurrent['chart_type'] : 'bar'));
                  $curShowVals  = !array_key_exists('show_values', $wsCurrent) || (bool) $wsCurrent['show_values'];
                  $curRounded   = !empty($wsCurrent['rounded']);
                  $curGradient  = !array_key_exists('gradient', $wsCurrent) || (bool) $wsCurrent['gradient'];
                  $curHeight    = isset($wsCurrent['chart_height']) ? (int) $wsCurrent['chart_height'] : 300;
                  $curPreset    = (string) ((isset($wsCurrent['palette_preset']) ? $wsCurrent['palette_preset'] : 'bright'));
                  $curColors    = WorkspaceStore::resolvedColors($wsCurrent);
                ?>
                <!-- Advanced Chart Configuration -->
                <form method="post" class="ds-bento-card ds-bento-7" id="chart-cfg-form">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="save_chart_config">
                  <input type="hidden" name="tab" value="stats">
                  <input type="hidden" name="year" value="<?= $selectedYear ?>">
                  <input type="hidden" name="palette_preset" id="cfg-preset-input" value="<?= DataStorm::esc($curPreset) ?>">

                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">ตั้งค่ากราฟและชุดสี · <?= DataStorm::esc((string) $wsCurrent['name']) ?></h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.15rem">ปรับแต่งรูปแบบ ชุดสี และลักษณะการแสดงผล (มีผลทั้ง Dashboard และ iframe)</p>
                    </div>
                  </div>

                  <div class="ds-field">
                    <label class="ds-label">รูปแบบกราฟ</label>
                    <div class="ds-palette-presets" role="radiogroup" aria-label="รูปแบบกราฟ">
                      <?php foreach (WorkspaceStore::CHART_TYPES as $ctKey => $ctLabel): ?>
                        <label class="ds-palette-chip<?= $ctKey === $curChartType ? ' is-active' : '' ?>" data-type-chip>
                          <input type="radio" name="chart_type" value="<?= $ctKey ?>" <?= $ctKey === $curChartType ? 'checked' : '' ?> style="display:none">
                          <?= DataStorm::esc($ctLabel) ?>
                        </label>
                      <?php endforeach; ?>
                    </div>
                  </div>

                  <div class="ds-field" style="padding:0.85rem;border-radius:var(--ds-radius-md);background:var(--ds-surface-2);gap:0.75rem">
                    <div class="ds-between ds-wrap ds-gap-2">
                      <label class="ds-label" style="margin:0">ชุดสีกราฟ (Color Palette)</label>
                      <span class="ds-text-xs ds-text-muted">คลิกเลือกชุดสีสำเร็จรูป หรือจิ้มแก้ทีละสี</span>
                    </div>
                    <div class="ds-palette-presets">
                      <?php foreach (WorkspaceStore::CHART_PALETTES as $pKey => $pInfo): ?>
                        <button type="button"
                                class="ds-palette-chip<?= $curPreset === $pKey ? ' is-active' : '' ?>"
                                data-preset-btn="<?= DataStorm::esc($pKey) ?>"
                                data-preset-colors="<?= DataStorm::esc(json_encode($pInfo['colors'])) ?>">
                          <span class="ds-palette-dots" aria-hidden="true">
                            <?php foreach (array_slice($pInfo['colors'], 0, 4) as $dotCol): ?>
                              <span style="background:<?= DataStorm::esc($dotCol) ?>"></span>
                            <?php endforeach; ?>
                          </span>
                          <?= DataStorm::esc($pInfo['label']) ?>
                        </button>
                      <?php endforeach; ?>
                    </div>
                    <div class="ds-swatch-grid">
                      <?php for ($ci = 0; $ci < 8; $ci++): ?>
                        <?php $hex = (isset($curColors[$ci]) ? $curColors[$ci] : '#60a5fa'); ?>
                        <label class="ds-swatch-item">
                          <input type="color" name="chart_colors[]" value="<?= DataStorm::esc($hex) ?>" data-color-swatch="<?= $ci ?>">
                          <span class="ds-swatch-hex" data-color-hex="<?= $ci ?>"><?= DataStorm::esc($hex) ?></span>
                        </label>
                      <?php endfor; ?>
                    </div>
                  </div>

                  <div class="ds-pref-grid">
                    <div class="ds-pref-box" style="gap:0.65rem">
                      <div class="ds-text-sm" style="font-weight:500">ลักษณะการแสดงผล</div>
                      <label class="ds-check"><input type="checkbox" class="ds-switch" name="show_values" value="1" id="cfg-show-values" <?= $curShowVals ? 'checked' : '' ?>> แสดงตัวเลขบนกราฟ</label>
                      <label class="ds-check"><input type="checkbox" class="ds-switch" name="gradient" value="1" id="cfg-gradient" <?= $curGradient ? 'checked' : '' ?>> ไล่สีโปร่งใส (Gradient)</label>
                      <label class="ds-check"><input type="checkbox" class="ds-switch" name="rounded" value="1" id="cfg-rounded" <?= $curRounded ? 'checked' : '' ?>> มุมแท่งกราฟโค้งมน</label>
                    </div>
                    <div class="ds-pref-box">
                      <div>
                        <div class="ds-text-sm" style="font-weight:500">ความสูงของกราฟ</div>
                        <div class="ds-text-xs ds-text-muted" style="margin-top:0.15rem">ปรับขนาดความสูงให้เหมาะกับจำนวนข้อมูล</div>
                      </div>
                      <div class="ds-palette-presets" role="radiogroup" aria-label="ความสูงของกราฟ">
                        <?php foreach ([240 => 'กะทัดรัด (240px)', 300 => 'มาตรฐาน (300px)', 380 => 'สูง (380px)'] as $hVal => $hLbl): ?>
                          <label class="ds-palette-chip<?= $curHeight === $hVal ? ' is-active' : '' ?>" data-height-chip>
                            <input type="radio" name="chart_height" value="<?= $hVal ?>" <?= $curHeight === $hVal ? 'checked' : '' ?> style="display:none">
                            <?= $hLbl ?>
                          </label>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  </div>

                  <div style="display:flex;justify-content:flex-end;margin-top:auto">
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกการตั้งค่ากราฟ</button>
                  </div>
                </form>

                <!-- Live Chart Preview -->
                <section class="ds-bento-card ds-bento-5">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">ตัวอย่างกราฟแบบเรียลไทม์</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.15rem">อัปเดตทันทีตามค่าที่เลือกด้านซ้าย</p>
                    </div>
                  </div>
                  <div id="cfg-chart-preview" class="ds-chart" style="min-height:240px"></div>
                </section>

                <script>
                  window.addEventListener('DOMContentLoaded', function () {
                    var form = document.getElementById('chart-cfg-form');
                    var preview = document.getElementById('cfg-chart-preview');
                    var presetInput = document.getElementById('cfg-preset-input');
                    if (!form || !preview || !window.DataStorm || !window.DataStorm.chart) return;

                    var sampleData = [
                      { label: 'ม.ค.', value: 85600 },
                      { label: 'ก.พ.', value: 73700 },
                      { label: 'มี.ค.', value: 92800 },
                      { label: 'เม.ย.', value: 96100 },
                      { label: 'พ.ค.', value: 70900 },
                      { label: 'มิ.ย.', value: 96100 },
                      { label: 'ก.ค.', value: 83800 },
                      { label: 'ส.ค.', value: 84900 }
                    ];

                    function currentColors() {
                      return Array.prototype.slice.call(form.querySelectorAll('[data-color-swatch]')).map(function (el) { return el.value; });
                    }

                    function renderPreview() {
                      var typeEl = form.querySelector('input[name="chart_type"]:checked');
                      var heightEl = form.querySelector('input[name="chart_height"]:checked');
                      var type = typeEl ? typeEl.value : 'bar';
                      var height = heightEl ? parseInt(heightEl.value, 10) : 300;
                      var showValues = !!document.getElementById('cfg-show-values').checked;
                      var gradient = !!document.getElementById('cfg-gradient').checked;
                      var rounded = !!document.getElementById('cfg-rounded').checked;
                      var colors = currentColors();

                      if (type === 'line' || type === 'area') {
                        window.DataStorm.chart[type](preview, {
                          labels: sampleData.map(function (d) { return d.label; }),
                          series: [{ name: 'ตัวอย่าง', values: sampleData.map(function (d) { return d.value; }), color: colors[0] }]
                        }, { showDots: true, height: height, colors: colors });
                      } else if (type === 'donut') {
                        window.DataStorm.chart.donut(preview, sampleData, { centerLabel: 'ตัวอย่าง', colors: colors });
                      } else {
                        window.DataStorm.chart[type](preview, sampleData, {
                          showValues: showValues, gradient: gradient, rounded: rounded, height: height, colors: colors
                        });
                      }
                    }

                    form.querySelectorAll('[data-type-chip]').forEach(function (chip) {
                      chip.addEventListener('click', function () {
                        form.querySelectorAll('[data-type-chip]').forEach(function (c) { c.classList.remove('is-active'); });
                        chip.classList.add('is-active');
                        var r = chip.querySelector('input'); if (r) r.checked = true;
                        renderPreview();
                      });
                    });

                    form.querySelectorAll('[data-height-chip]').forEach(function (chip) {
                      chip.addEventListener('click', function () {
                        form.querySelectorAll('[data-height-chip]').forEach(function (c) { c.classList.remove('is-active'); });
                        chip.classList.add('is-active');
                        var r = chip.querySelector('input'); if (r) r.checked = true;
                        renderPreview();
                      });
                    });

                    form.querySelectorAll('[data-preset-btn]').forEach(function (btn) {
                      btn.addEventListener('click', function () {
                        var cols = JSON.parse(btn.dataset.presetColors || '[]');
                        if (presetInput) presetInput.value = btn.dataset.presetBtn;
                        form.querySelectorAll('[data-preset-btn]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                        form.querySelectorAll('[data-color-swatch]').forEach(function (sw, i) {
                          if (cols[i]) {
                            sw.value = cols[i];
                            var hexEl = form.querySelector('[data-color-hex="' + i + '"]');
                            if (hexEl) hexEl.textContent = cols[i];
                          }
                        });
                        renderPreview();
                      });
                    });

                    form.querySelectorAll('[data-color-swatch]').forEach(function (sw) {
                      sw.addEventListener('input', function () {
                        var idx = sw.dataset.colorSwatch;
                        var hexEl = form.querySelector('[data-color-hex="' + idx + '"]');
                        if (hexEl) hexEl.textContent = sw.value;
                        if (presetInput) presetInput.value = 'custom';
                        form.querySelectorAll('[data-preset-btn]').forEach(function (b) { b.classList.remove('is-active'); });
                        renderPreview();
                      });
                    });

                    ['cfg-show-values', 'cfg-gradient', 'cfg-rounded'].forEach(function (id) {
                      var el = document.getElementById(id);
                      if (el) el.addEventListener('change', renderPreview);
                    });

                    renderPreview();
                  });
                </script>

                <?php elseif ($section === 'mapping'): ?>
                <?php if (!empty($ownerCounts)): ?>
                <form method="post" class="ds-bento-card ds-bento-12">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="save_owner_map">
                  <input type="hidden" name="tab" value="stats">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">จับคู่ผู้รับผิดชอบกับบัญชีผู้ใช้ (@user)</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">กำหนดว่าชื่อผู้รับผิดชอบในตารางเป็นของบัญชีใด เพื่อให้ระบบแสดงรายการที่ต้องกรอกให้ตรงคนอัตโนมัติ</p>
                    </div>
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกการจับคู่</button>
                  </div>
                  <div class="ds-map-table">
                    <div class="ds-map-table__head">
                      <span>ผู้รับผิดชอบในตาราง</span>
                      <span>บัญชีผู้ใช้ที่ผูก (@user)</span>
                    </div>
                    <?php foreach ($ownerCounts as $owName => $owCnt): ?>
                      <?php
                        $mappedUid = (string) ((isset($ownerMap[$owName]) ? $ownerMap[$owName] : ''));
                        $mappedLabel = '— ยังไม่ผูกบัญชี —';
                        foreach ($allUsers as $uCheck) {
                            if ((string) $uCheck['id'] === $mappedUid) {
                                $mappedLabel = Auth::userHandle($uCheck) . ' · ' . $uCheck['name'];
                                break;
                            }
                        }
                      ?>
                      <div class="ds-map-row">
                        <div class="ds-map-row__info">
                          <?= DataStorm::icon('user', ['size' => 'sm', 'class' => 'ds-text-muted']) ?>
                          <strong style="font-size:var(--ds-text-sm)"><?= DataStorm::esc($owName) ?></strong>
                          <span class="ds-owner-pill"><?= $owCnt ?> รายการ</span>
                        </div>
                        <div class="ds-dropdown ds-dropdown--right ds-user-picker" data-ds="dropdown" data-user-picker>
                          <input type="hidden" name="owner_map[<?= DataStorm::esc($owName) ?>]" value="<?= DataStorm::esc($mappedUid) ?>" data-picker-input>
                          <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm ds-dropdown__trigger ds-user-picker__trigger" aria-haspopup="menu" aria-expanded="false">
                            <span class="ds-user-picker__label" data-picker-label><?= DataStorm::esc($mappedLabel) ?></span>
                            <?= DataStorm::icon('chevron-down', ['size' => 'sm']) ?>
                          </button>
                          <div class="ds-dropdown__menu ds-user-picker__menu" role="menu">
                            <input type="search" class="ds-input ds-user-picker__search" placeholder="ค้นหา @user หรือชื่อ..." data-picker-search>
                            <div class="ds-user-picker__sorts" role="group" aria-label="เรียงลำดับผู้ใช้">
                              <button type="button" class="ds-user-picker__sort is-active" data-picker-sort="name-asc" data-ds-keep-open>A–Z</button>
                              <button type="button" class="ds-user-picker__sort" data-picker-sort="name-desc" data-ds-keep-open>Z–A</button>
                              <button type="button" class="ds-user-picker__sort" data-picker-sort="date-desc" data-ds-keep-open>วันเวลา ใหม่–เก่า</button>
                              <button type="button" class="ds-user-picker__sort" data-picker-sort="date-asc" data-ds-keep-open>วันเวลา เก่า–ใหม่</button>
                            </div>
                            <div class="ds-user-picker__list" data-picker-list>
                              <button type="button" class="ds-dropdown__item<?= $mappedUid === '' ? ' is-active' : '' ?>" data-picker-option data-value="" data-label="— ยังไม่ผูกบัญชี —" data-fixed="1">
                                <span class="ds-text-muted">— ยังไม่ผูกบัญชี —</span>
                              </button>
                              <?php foreach ($allUsers as $uRow): ?>
                                <?php
                                  $uId = (string) $uRow['id'];
                                  $uHandle = Auth::userHandle($uRow);
                                  $uFull = $uHandle . ' · ' . (string) $uRow['name'];
                                  $uCreated = (string) ((isset($uRow['created_at']) ? $uRow['created_at'] : ''));
                                ?>
                                <button type="button"
                                        class="ds-dropdown__item<?= $mappedUid === $uId ? ' is-active' : '' ?>"
                                        data-picker-option
                                        data-value="<?= DataStorm::esc($uId) ?>"
                                        data-label="<?= DataStorm::esc($uFull) ?>"
                                        data-search="<?= DataStorm::esc(mb_strtolower($uFull . ' ' . (string) $uRow['email'])) ?>"
                                        data-name="<?= DataStorm::esc(mb_strtolower((string) $uRow['name'])) ?>"
                                        data-date="<?= DataStorm::esc($uCreated) ?>">
                                  <span style="min-width:0;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                                    <strong><?= DataStorm::esc($uHandle) ?></strong>
                                    <span class="ds-text-muted"> · <?= DataStorm::esc((string) $uRow['name']) ?></span>
                                  </span>
                                  <?php if ($uCreated !== ''): ?>
                                    <span class="ds-text-xs ds-text-muted" style="flex:none"><?= DataStorm::esc(substr($uCreated, 0, 10)) ?></span>
                                  <?php endif; ?>
                                </button>
                              <?php endforeach; ?>
                            </div>
                            <div class="ds-user-picker__empty" data-picker-empty hidden>ไม่พบบัญชีผู้ใช้ที่ค้นหา</div>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </form>
                <script>
                  (function () {
                    document.querySelectorAll('[data-user-picker]').forEach(function (picker) {
                      var input = picker.querySelector('[data-picker-input]');
                      var label = picker.querySelector('[data-picker-label]');
                      var search = picker.querySelector('[data-picker-search]');
                      var list = picker.querySelector('[data-picker-list]');
                      var empty = picker.querySelector('[data-picker-empty]');
                      var sortBtns = picker.querySelectorAll('[data-picker-sort]');
                      var curSort = 'name-asc';

                      function applyFilterSort() {
                        var q = (search.value || '').trim().toLowerCase();
                        var opts = Array.prototype.slice.call(list.querySelectorAll('[data-picker-option]:not([data-fixed])'));
                        opts.sort(function (a, b) {
                          if (curSort === 'name-asc') return (a.dataset.name || '').localeCompare(b.dataset.name || '', 'th');
                          if (curSort === 'name-desc') return (b.dataset.name || '').localeCompare(a.dataset.name || '', 'th');
                          if (curSort === 'date-asc') return (a.dataset.date || '').localeCompare(b.dataset.date || '');
                          return (b.dataset.date || '').localeCompare(a.dataset.date || '');
                        });
                        var visible = 0;
                        opts.forEach(function (opt) {
                          list.appendChild(opt);
                          var match = !q || (opt.dataset.search || '').indexOf(q) !== -1;
                          opt.hidden = !match;
                          if (match) visible++;
                        });
                        if (empty) empty.hidden = visible > 0 || !q;
                      }

                      search.addEventListener('input', applyFilterSort);
                      search.addEventListener('click', function (e) { e.stopPropagation(); });

                      sortBtns.forEach(function (btn) {
                        btn.addEventListener('click', function (e) {
                          e.stopPropagation();
                          curSort = btn.dataset.pickerSort || 'name-asc';
                          sortBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                          applyFilterSort();
                        });
                      });

                      list.addEventListener('click', function (e) {
                        var opt = e.target.closest('[data-picker-option]');
                        if (!opt) return;
                        e.stopPropagation();
                        input.value = opt.dataset.value || '';
                        label.textContent = opt.dataset.label || '';
                        list.querySelectorAll('[data-picker-option]').forEach(function (o) {
                          o.classList.toggle('is-active', o === opt);
                        });
                        picker.classList.remove('is-open');
                      });
                    });
                  })();
                </script>
                <?php else: ?>
                  <div class="ds-bento-card ds-bento-12"><p class="ds-text-sm ds-text-muted" style="margin:0">ยังไม่มีรายชื่อผู้รับผิดชอบในพื้นที่ทำงานนี้</p></div>
                <?php endif; ?>

                <?php elseif ($section === 'owners'): ?>
                <?php if (!empty($allServices)): ?>
                <form method="post" class="ds-bento-card ds-bento-12 ds-owner-mgr" id="svc-owner-form">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="save_service_owners">
                  <input type="hidden" name="tab" value="stats">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">กำหนดผู้รับผิดชอบแต่ละรายการ (<?= count($allServices) ?> แถว)</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">ติ๊กเลือกหลายรายการเพื่อกำหนดผู้รับผิดชอบพร้อมกัน หรือพิมพ์แก้ไขในแต่ละแถวได้ทันที</p>
                    </div>
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกผู้รับผิดชอบ</button>
                  </div>

                  <div class="ds-owner-bar">
                    <div class="ds-owner-bar__left">
                      <input type="search" class="ds-input ds-input--surface" id="svc-owner-search" placeholder="ค้นหาชื่อรายการหรือผู้รับผิดชอบ..." style="width:15rem">
                      <span class="ds-owner-pill" id="svc-checked-count">เลือกแล้ว 0 รายการ</span>
                    </div>
                    <div class="ds-owner-bar__right">
                      <input type="hidden" id="svc-bulk-owner" value="">
                      <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm ds-user-picker__trigger" data-owner-pick-trigger="bulk" style="min-width:12.5rem">
                        <span class="ds-user-picker__label" data-owner-pick-label>— เลือกผู้รับผิดชอบ —</span>
                        <?= DataStorm::icon('chevron-down', ['size' => 'sm']) ?>
                      </button>
                      <button type="button" class="ds-btn ds-btn--primary ds-btn--sm" id="svc-bulk-apply" disabled>ตั้งให้รายการที่เลือก</button>
                    </div>
                  </div>

                  <?php
                    $ownerChoices = [];
                    $usersByIdMap = [];
                    foreach ($allUsers as $uRow) {
                        $usersByIdMap[(string) $uRow['id']] = $uRow;
                    }
                    foreach (array_keys($ownerCounts) as $owOpt) {
                        $uid = (string) ((isset($ownerMap[$owOpt]) ? $ownerMap[$owOpt] : ''));
                        $handle = ($uid !== '' && isset($usersByIdMap[$uid])) ? Auth::userHandle($usersByIdMap[$uid]) : '';
                        $ownerChoices[$owOpt] = ['name' => $owOpt, 'handle' => $handle, 'count' => (int) $ownerCounts[$owOpt]];
                    }
                    foreach ($allUsers as $uRow) {
                        $uName = (string) $uRow['name'];
                        if (!isset($ownerChoices[$uName])) {
                            $ownerChoices[$uName] = ['name' => $uName, 'handle' => Auth::userHandle($uRow), 'count' => 0];
                        }
                    }
                  ?>

                  <div class="ds-owner-table">
                    <div class="ds-owner-table__head">
                      <input type="checkbox" class="ds-checkbox" id="svc-check-all" aria-label="เลือกทั้งหมด">
                      <span>ลำดับ</span>
                      <span>รายการบริการ</span>
                      <span>ผู้รับผิดชอบ</span>
                    </div>
                    <div class="ds-owner-table__body" id="svc-owner-list">
                      <?php foreach ($allServices as $idx => $svc): ?>
                        <?php
                          $sid = (int) $svc['id'];
                          $sName = (string) $svc['name'];
                          $sUnit = (string) ((isset($svc['unit']) ? $svc['unit'] : ''));
                          $sOwner = (string) ((isset($svc['owner_name']) ? $svc['owner_name'] : ''));
                          $sUid = (string) ((isset($ownerMap[$sOwner]) ? $ownerMap[$sOwner] : ''));
                          $sHandle = ($sUid !== '' && isset($usersByIdMap[$sUid])) ? Auth::userHandle($usersByIdMap[$sUid]) : '';
                        ?>
                        <div class="ds-owner-row" data-svc-row data-search="<?= DataStorm::esc(mb_strtolower($sName . ' ' . $sOwner . ' ' . $sHandle)) ?>">
                          <input type="checkbox" class="ds-checkbox" id="svc-cb-<?= $sid ?>" data-svc-check>
                          <span class="ds-text-xs ds-text-muted ds-owner-row__idx" style="font-variant-numeric:tabular-nums"><?= $idx + 1 ?></span>
                          <label class="ds-owner-row__name" for="svc-cb-<?= $sid ?>">
                            <span class="ds-owner-row__title" title="<?= DataStorm::esc($sName) ?>"><?= DataStorm::esc($sName) ?></span>
                            <?php if ($sUnit !== ''): ?>
                              <span class="ds-owner-row__unit">(<?= DataStorm::esc($sUnit) ?>)</span>
                            <?php endif; ?>
                          </label>
                          <div class="ds-owner-row__input" style="width:100%">
                            <input type="hidden" data-svc-owner-input name="service_owner[<?= $sid ?>]" value="<?= DataStorm::esc($sOwner) ?>">
                            <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm ds-user-picker__trigger" data-owner-pick-trigger="row" style="width:100%;min-width:0;max-width:none">
                              <span class="ds-user-picker__label" data-owner-pick-label>
                                <?php if ($sOwner !== ''): ?>
                                  <?= DataStorm::esc($sOwner) ?><?= $sHandle !== '' ? (' · ' . DataStorm::esc($sHandle)) : '' ?>
                                <?php else: ?>
                                  <span class="ds-text-muted">— ไม่ระบุผู้รับผิดชอบ —</span>
                                <?php endif; ?>
                              </span>
                              <?= DataStorm::icon('chevron-down', ['size' => 'sm']) ?>
                            </button>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </form>

                <!-- Shared Floating Custom CSS Owner Picker -->
                <div class="ds-dropdown__menu ds-user-picker__menu" id="floating-owner-picker" role="menu" hidden style="position:fixed;z-index:120;opacity:1;visibility:visible;transform:none">
                  <input type="search" class="ds-input ds-input--surface ds-user-picker__search" id="fop-search" placeholder="ค้นหาชื่อ หรือพิมพ์ชื่อใหม่...">
                  <div class="ds-user-picker__sorts" role="group" aria-label="ตัวกรองและเรียงลำดับ">
                    <button type="button" class="ds-user-picker__sort is-active" data-fop-filter="all">ทั้งหมด</button>
                    <button type="button" class="ds-user-picker__sort" data-fop-filter="linked">ผูก @user แล้ว</button>
                    <button type="button" class="ds-user-picker__sort" data-fop-sort="asc">A–Z</button>
                    <button type="button" class="ds-user-picker__sort" data-fop-sort="desc">Z–A</button>
                  </div>
                  <div class="ds-user-picker__list" id="fop-list">
                    <button type="button" class="ds-dropdown__item" data-fop-option data-value="" data-label="— ไม่ระบุผู้รับผิดชอบ —" data-fixed="1">
                      <span class="ds-text-muted">— ไม่ระบุผู้รับผิดชอบ —</span>
                    </button>
                    <?php foreach ($ownerChoices as $oc): ?>
                      <?php $lbl = $oc['name'] . ($oc['handle'] !== '' ? (' · ' . $oc['handle']) : ''); ?>
                      <button type="button"
                              class="ds-dropdown__item"
                              data-fop-option
                              data-value="<?= DataStorm::esc($oc['name']) ?>"
                              data-label="<?= DataStorm::esc($lbl) ?>"
                              data-name="<?= DataStorm::esc(mb_strtolower($oc['name'])) ?>"
                              data-linked="<?= $oc['handle'] !== '' ? '1' : '0' ?>"
                              data-search="<?= DataStorm::esc(mb_strtolower($lbl)) ?>">
                        <span style="min-width:0;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                          <strong><?= DataStorm::esc($oc['name']) ?></strong>
                          <?php if ($oc['handle'] !== ''): ?>
                            <span class="ds-text-muted"> · <?= DataStorm::esc($oc['handle']) ?></span>
                          <?php endif; ?>
                        </span>
                        <?php if ($oc['count'] > 0): ?>
                          <span class="ds-text-xs ds-text-muted" style="flex:none"><?= $oc['count'] ?></span>
                        <?php endif; ?>
                      </button>
                    <?php endforeach; ?>
                  </div>
                  <button type="button" class="ds-dropdown__item" id="fop-custom-btn" hidden style="border-top:1px solid var(--ds-border);margin-top:0.25rem;padding-top:0.5rem">
                    <?= DataStorm::icon('plus', ['size' => 'sm']) ?> <span id="fop-custom-label"></span>
                  </button>
                  <div class="ds-user-picker__empty" id="fop-empty" hidden>ไม่พบรายชื่อผู้รับผิดชอบ</div>
                </div>

                <script>
                  (function () {
                    var form = document.getElementById('svc-owner-form');
                    var qInput = document.getElementById('svc-owner-search');
                    var checkAll = document.getElementById('svc-check-all');
                    var countEl = document.getElementById('svc-checked-count');
                    var bulkInput = document.getElementById('svc-bulk-owner');
                    var bulkBtn = document.getElementById('svc-bulk-apply');
                    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-svc-row]'));
                    var picker = document.getElementById('floating-owner-picker');
                    var fopSearch = document.getElementById('fop-search');
                    var fopList = document.getElementById('fop-list');
                    var fopCustom = document.getElementById('fop-custom-btn');
                    var fopCustomLbl = document.getElementById('fop-custom-label');
                    var fopEmpty = document.getElementById('fop-empty');
                    if (!rows.length) return;

                    var activeTrigger = null;
                    var fopFilter = 'all';
                    var fopSort = 'asc';

                    function renderFop() {
                      if (!picker || !fopList) return;
                      var q = (fopSearch.value || '').trim().toLowerCase();
                      var opts = Array.prototype.slice.call(fopList.querySelectorAll('[data-fop-option]:not([data-fixed])'));
                      opts.sort(function (a, b) {
                        var an = a.dataset.name || '';
                        var bn = b.dataset.name || '';
                        return fopSort === 'asc' ? an.localeCompare(bn, 'th') : bn.localeCompare(an, 'th');
                      });
                      var visible = 0;
                      var exact = false;
                      opts.forEach(function (opt) {
                        fopList.appendChild(opt);
                        var filterOk = fopFilter === 'all' || opt.dataset.linked === '1';
                        var searchOk = !q || (opt.dataset.search || '').indexOf(q) !== -1;
                        var show = filterOk && searchOk;
                        opt.hidden = !show;
                        if (show) visible++;
                        if (q && (opt.dataset.value || '').toLowerCase() === q) exact = true;
                      });
                      var rawTrim = (fopSearch.value || '').trim();
                      if (fopCustom && fopCustomLbl) {
                        fopCustom.hidden = !rawTrim || exact;
                        fopCustomLbl.textContent = 'ใช้ชื่อใหม่ "' + rawTrim + '"';
                      }
                      if (fopEmpty) fopEmpty.hidden = visible > 0 || !!(fopCustom && !fopCustom.hidden);
                    }

                    function openPicker(trigger) {
                      if (!picker) return;
                      activeTrigger = trigger;
                      var rect = trigger.getBoundingClientRect();
                      picker.hidden = false;
                      var pw = Math.min(304, window.innerWidth - 24);
                      picker.style.width = pw + 'px';
                      var left = Math.min(Math.max(12, rect.left), window.innerWidth - pw - 12);
                      var top = rect.bottom + 6;
                      if (top + 280 > window.innerHeight && rect.top > 280) {
                        top = Math.max(12, rect.top - 280);
                      }
                      picker.style.left = left + 'px';
                      picker.style.top = top + 'px';

                      var curVal = '';
                      var wrap = trigger.closest('.ds-owner-row__input') || trigger.closest('.ds-owner-bar__right');
                      var hiddenInp = wrap ? wrap.querySelector('input[type="hidden"]') : null;
                      if (hiddenInp) curVal = hiddenInp.value;
                      fopList.querySelectorAll('[data-fop-option]').forEach(function (o) {
                        o.classList.toggle('is-active', (o.dataset.value || '') === curVal);
                      });
                      fopSearch.value = '';
                      renderFop();
                      fopSearch.focus();
                    }

                    function selectValue(val, labelText) {
                      if (!activeTrigger) return;
                      var wrap = activeTrigger.closest('.ds-owner-row__input') || activeTrigger.closest('.ds-owner-bar__right');
                      var hiddenInp = wrap ? wrap.querySelector('input[type="hidden"]') : null;
                      var lbl = activeTrigger.querySelector('[data-owner-pick-label]');
                      if (hiddenInp) {
                        hiddenInp.value = val;
                        hiddenInp.dispatchEvent(new Event('change', { bubbles: true }));
                      }
                      if (lbl) lbl.textContent = labelText || val || '— ไม่ระบุผู้รับผิดชอบ —';
                      picker.hidden = true;
                      activeTrigger = null;
                    }

                    if (picker) {
                      document.addEventListener('click', function (e) {
                        var trig = e.target.closest('[data-owner-pick-trigger]');
                        if (trig) {
                          e.stopPropagation();
                          if (!picker.hidden && activeTrigger === trig) {
                            picker.hidden = true;
                            activeTrigger = null;
                          } else {
                            openPicker(trig);
                          }
                          return;
                        }
                        if (!picker.hidden && !picker.contains(e.target)) {
                          picker.hidden = true;
                          activeTrigger = null;
                        }
                      });
                      fopSearch.addEventListener('input', renderFop);
                      picker.querySelectorAll('[data-fop-filter]').forEach(function (btn) {
                        btn.addEventListener('click', function () {
                          fopFilter = btn.dataset.fopFilter || 'all';
                          picker.querySelectorAll('[data-fop-filter]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                          renderFop();
                        });
                      });
                      picker.querySelectorAll('[data-fop-sort]').forEach(function (btn) {
                        btn.addEventListener('click', function () {
                          fopSort = btn.dataset.fopSort || 'asc';
                          picker.querySelectorAll('[data-fop-sort]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                          renderFop();
                        });
                      });
                      fopList.addEventListener('click', function (e) {
                        var opt = e.target.closest('[data-fop-option]');
                        if (!opt) return;
                        selectValue(opt.dataset.value || '', opt.dataset.label || '');
                      });
                      if (fopCustom) {
                        fopCustom.addEventListener('click', function () {
                          var raw = (fopSearch.value || '').trim();
                          if (raw) selectValue(raw, raw);
                        });
                      }
                    }

                    function refreshCount() {
                      var checked = 0;
                      var visible = 0;
                      var visibleChecked = 0;
                      rows.forEach(function (row) {
                        var cb = row.querySelector('[data-svc-check]');
                        var isChecked = !!(cb && cb.checked);
                        row.classList.toggle('is-selected', isChecked);
                        if (isChecked) checked++;
                        if (!row.hidden) {
                          visible++;
                          if (isChecked) visibleChecked++;
                        }
                      });
                      if (countEl) countEl.textContent = 'เลือกแล้ว ' + checked + ' รายการ';
                      if (bulkBtn) bulkBtn.disabled = checked === 0;
                      if (checkAll) {
                        checkAll.checked = visible > 0 && visibleChecked === visible;
                        checkAll.indeterminate = visibleChecked > 0 && visibleChecked < visible;
                      }
                    }

                    rows.forEach(function (row) {
                      var cb = row.querySelector('[data-svc-check]');
                      if (cb) cb.addEventListener('change', refreshCount);
                    });

                    if (checkAll) {
                      checkAll.addEventListener('change', function () {
                        rows.forEach(function (row) {
                          if (row.hidden) return;
                          var cb = row.querySelector('[data-svc-check]');
                          if (cb) cb.checked = checkAll.checked;
                        });
                        refreshCount();
                      });
                    }

                    if (qInput) {
                      qInput.addEventListener('input', function () {
                        var q = (qInput.value || '').trim().toLowerCase();
                        rows.forEach(function (row) {
                          row.hidden = !!q && (row.dataset.search || '').indexOf(q) === -1;
                        });
                        refreshCount();
                      });
                    }

                    if (bulkBtn && bulkInput) {
                      bulkBtn.addEventListener('click', function () {
                        var val = (bulkInput.value || '').trim();
                        var bulkLblEl = document.querySelector('[data-owner-pick-trigger="bulk"] [data-owner-pick-label]');
                        var dispText = bulkLblEl ? bulkLblEl.textContent.trim() : (val || '— ไม่ระบุผู้รับผิดชอบ —');
                        rows.forEach(function (row) {
                          var cb = row.querySelector('[data-svc-check]');
                          var inp = row.querySelector('[data-svc-owner-input]');
                          var lbl = row.querySelector('[data-owner-pick-label]');
                          if (cb && cb.checked && inp) {
                            inp.value = val;
                            inp.dispatchEvent(new Event('change', { bubbles: true }));
                            if (lbl) lbl.textContent = val ? dispText : '— ไม่ระบุผู้รับผิดชอบ —';
                            cb.checked = false;
                          }
                        });
                        refreshCount();
                      });
                    }
                  })();
                </script>
                <?php else: ?>
                  <div class="ds-bento-card ds-bento-12"><p class="ds-text-sm ds-text-muted" style="margin:0">ยังไม่มีรายการบริการในพื้นที่ทำงานนี้</p></div>
                <?php endif; ?>

                <?php elseif ($section === 'table'): ?>
                <?php
                  $tableCols = WorkspaceStore::getTableColumns($wsCurrent);
                  $tableCfg  = WorkspaceStore::getTableConfig($wsCurrent);
                ?>
                <!-- Primary: Column Formula Configuration (Months A..L = Input, Summary M..Z = Formula) -->
                <form method="post" class="ds-bento-card ds-bento-12 ds-owner-mgr" id="table-cols-form">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="save_table_columns">
                  <input type="hidden" name="tab" value="stats">
                  <input type="hidden" name="year" value="<?= $selectedYear ?>">

                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">ตั้งค่าคอลัมน์ตาราง (กรอกข้อมูล vs สูตรคำนวณ fx)</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">คอลัมน์เดือน A–L เป็นช่องกรอกข้อมูล ส่วนคอลัมน์ M เป็นต้นไปเป็นคอลัมน์ผลรวมที่คำนวณด้วยสูตรแบบ Excel</p>
                    </div>
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกคอลัมน์สูตร</button>
                  </div>

                  <div style="padding:0.75rem 0.9rem;border-radius:var(--ds-radius-md);background:var(--ds-surface-2)">
                    <div class="ds-between ds-wrap ds-gap-2" style="margin-bottom:0.5rem">
                      <span class="ds-text-xs" style="font-weight:600">คอลัมน์กรอกข้อมูล (เดือน ม.ค.–ธ.ค.)</span>
                      <span class="ds-text-xs ds-text-muted">ใช้อักษร <code>A</code>–<code>L</code> อ้างอิงเดือน, <code>@</code> แทนแถวปัจจุบัน และ <code>PREV_Q4</code> แทนยอด ต.ค.–ธ.ค. ปีก่อน เช่น <code>=PREV_Q4+SUM(A@:I@)</code></span>
                    </div>
                    <div class="ds-palette-presets" style="gap:0.35rem">
                      <?php foreach (WorkspaceStore::MONTH_COLS as $mIdx => $colChar): ?>
                        <span class="ds-owner-pill" style="background:var(--ds-background);border:1px solid color-mix(in srgb,var(--ds-foreground) 10%,transparent)">
                          <strong style="font-family:var(--ds-font-mono);margin-right:0.3rem"><?= $colChar ?></strong><?= StatsService::MONTHS_SHORT[$mIdx] ?>
                        </span>
                      <?php endforeach; ?>
                    </div>
                  </div>

                  <div class="ds-owner-table">
                    <div class="ds-owner-table__head" style="grid-template-columns: 3.5rem minmax(0, 1fr) 16rem 2.5rem">
                      <span>คอลัมน์</span>
                      <span>ชื่อคอลัมน์ผลรวม</span>
                      <span>สูตรคำนวณ Excel (fx)</span>
                      <span></span>
                    </div>
                    <div class="ds-owner-table__body" id="summary-cols-body" style="max-height:none">
                      <?php foreach ($tableCols as $cIdx => $cInfo): ?>
                        <?php $letter = WorkspaceStore::summaryColLetter($cIdx); ?>
                        <div class="ds-owner-row" data-col-row style="grid-template-columns: 3.5rem minmax(0, 1fr) 16rem 2.5rem">
                          <span class="ds-owner-pill" data-col-letter style="justify-content:center;font-family:var(--ds-font-mono)"><?= $letter ?></span>
                          <input type="text" class="ds-input ds-input--surface" name="col_label[]" value="<?= DataStorm::esc((string) $cInfo['label']) ?>" placeholder="เช่น รวมครึ่งปีแรก" required style="width:100%">
                          <input type="text" class="ds-input ds-input--surface" name="col_formula[]" value="<?= DataStorm::esc((string) $cInfo['formula']) ?>" placeholder="=SUM(A@:L@)" required style="width:100%;font-family:var(--ds-font-mono)">
                          <button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon" data-remove-col aria-label="ลบคอลัมน์"><?= DataStorm::icon('x', ['size' => 'sm']) ?></button>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>

                  <div class="ds-between ds-wrap ds-gap-2">
                    <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" id="add-summary-col"><?= DataStorm::icon('plus', ['size' => 'sm']) ?> เพิ่มคอลัมน์สูตรคำนวณ</button>
                    <span class="ds-text-xs ds-text-muted">รองรับ <code>SUM</code> · <code>AVERAGE</code> · <code>MIN</code> · <code>MAX</code> · <code>COUNT</code> · <code>+ - * /</code> และอ้างอิงข้ามคอลัมน์ได้ เช่น <code>=M@/12</code></span>
                  </div>
                </form>
                <script>
                  (function () {
                    var body = document.getElementById('summary-cols-body');
                    var addBtn = document.getElementById('add-summary-col');
                    if (!body || !addBtn) return;

                    function reindex() {
                      body.querySelectorAll('[data-col-row]').forEach(function (row, i) {
                        var badge = row.querySelector('[data-col-letter]');
                        if (badge) badge.textContent = String.fromCharCode(77 + i);
                      });
                    }

                    body.addEventListener('click', function (e) {
                      var rm = e.target.closest('[data-remove-col]');
                      if (!rm) return;
                      var row = rm.closest('[data-col-row]');
                      if (row && body.querySelectorAll('[data-col-row]').length > 1) {
                        row.remove();
                        reindex();
                      }
                    });

                    addBtn.addEventListener('click', function () {
                      var count = body.querySelectorAll('[data-col-row]').length;
                      var letter = String.fromCharCode(77 + count);
                      var div = document.createElement('div');
                      div.className = 'ds-owner-row';
                      div.setAttribute('data-col-row', '');
                      div.style.gridTemplateColumns = '3.5rem minmax(0, 1fr) 16rem 2.5rem';
                      div.innerHTML = '<span class="ds-owner-pill" data-col-letter style="justify-content:center;font-family:var(--ds-font-mono)">' + letter + '</span>' +
                        '<input type="text" class="ds-input ds-input--surface" name="col_label[]" placeholder="เช่น รวมครึ่งปีแรก" required style="width:100%">' +
                        '<input type="text" class="ds-input ds-input--surface" name="col_formula[]" value="=SUM(A@:F@)" placeholder="=SUM(A@:L@)" required style="width:100%;font-family:var(--ds-font-mono)">' +
                        '<button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon" data-remove-col aria-label="ลบคอลัมน์"><svg class="ds-icon ds-icon--sm" aria-hidden="true"><use href="#ds-i-x"></use></svg></button>';
                      body.appendChild(div);
                      var firstInput = div.querySelector('input');
                      if (firstInput) firstInput.focus();
                    });
                  })();
                </script>

                <!-- Secondary: Optional Row Formula Overrides -->
                <?php
                  $activeFormulaRowCount = 0;
                  foreach ($allServices as $svcCheck) {
                      $sc = (isset($tableCfg[(string) $svcCheck['id']]) ? $tableCfg[(string) $svcCheck['id']] : null);
                      if ($sc && ((isset($sc['mode']) ? $sc['mode'] : '')) === 'formula') {
                          $activeFormulaRowCount++;
                      }
                  }
                ?>
                <details class="ds-bento-card ds-bento-12 ds-collapse-card">
                  <summary class="ds-collapse-card__head">
                    <div class="ds-collapse-card__left">
                      <span class="ds-collapse-card__icon" aria-hidden="true">fx</span>
                      <div class="ds-collapse-card__meta">
                        <div class="ds-collapse-card__title-row">
                          <span class="ds-bento-card__title" style="font-size:var(--ds-text-sm)">ตั้งค่าสูตรระดับแถว (Row Formulas · ขั้นสูง)</span>
                          <?php if ($activeFormulaRowCount > 0): ?>
                            <span class="ds-owner-pill">ใช้งาน <?= $activeFormulaRowCount ?> แถว</span>
                          <?php endif; ?>
                        </div>
                        <span class="ds-bento-card__sub">ใช้เมื่อต้องการให้แถวใดแถวหนึ่งคำนวณจากแถวอื่น เช่น <code>=SUM(@1:@5)</code> หรือ <code>=@1+@2</code></span>
                      </div>
                    </div>
                    <span class="ds-collapse-card__toggle">
                      <span class="ds-collapse-card__lbl-closed">เปิดตั้งค่า</span>
                      <span class="ds-collapse-card__lbl-open">ซ่อน</span>
                      <?= DataStorm::icon('chevron-down', ['size' => 'sm', 'class' => 'ds-collapse-card__chev']) ?>
                    </span>
                  </summary>
                <div class="ds-collapse-card__body">
                <form method="post" class="ds-stack" style="gap:0.85rem" id="table-cfg-form">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="save_table_config">
                  <input type="hidden" name="tab" value="stats">
                  <input type="hidden" name="year" value="<?= $selectedYear ?>">

                  <div class="ds-owner-bar" style="gap:0.5rem">
                    <div class="ds-owner-bar__left">
                      <input type="search" class="ds-input ds-input--surface" id="tbl-cfg-search" placeholder="ค้นหาแถวหรือชื่อรายการ..." style="width:14rem">
                    </div>
                    <div class="ds-owner-bar__right">
                      <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกสูตรแถว</button>
                    </div>
                  </div>

                  <div class="ds-owner-table">
                    <div class="ds-owner-table__head" style="grid-template-columns: 3rem minmax(0, 1fr) 11.5rem 15rem">
                      <span>แถว</span>
                      <span>รายการบริการ</span>
                      <span>ประเภทแถว</span>
                      <span>สูตรคำนวณ (Excel)</span>
                    </div>
                    <div class="ds-owner-table__body" style="max-height:28rem">
                      <?php foreach ($allServices as $idx => $svc): ?>
                        <?php
                          $sid = (string) $svc['id'];
                          $rowNum = $idx + 1;
                          $sName = (string) $svc['name'];
                          $rCfg = (isset($tableCfg[$sid]) ? $tableCfg[$sid] : null);
                          $rMode = ($rCfg && ((isset($rCfg['mode']) ? $rCfg['mode'] : '')) === 'formula') ? 'formula' : 'input';
                          $rExpr = $rMode === 'formula' ? (string) ((isset($rCfg['formula']) ? $rCfg['formula'] : '')) : '';
                        ?>
                        <div class="ds-owner-row<?= $rMode === 'formula' ? ' is-selected' : '' ?>"
                             data-tbl-row
                             data-search="<?= DataStorm::esc(mb_strtolower($rowNum . ' ' . $sName . ' ' . $rExpr)) ?>"
                             style="grid-template-columns: 3rem minmax(0, 1fr) 11.5rem 15rem">
                          <span class="ds-owner-pill" style="justify-content:center"><?= $rowNum ?></span>
                          <span class="ds-owner-row__title" title="<?= DataStorm::esc($sName) ?>"><?= DataStorm::esc($sName) ?></span>
                          <div class="ds-palette-presets" style="gap:0.25rem">
                            <label class="ds-palette-chip<?= $rMode === 'input' ? ' is-active' : '' ?>" data-mode-chip="input" style="padding:0.25rem 0.6rem">
                              <input type="radio" name="row_mode[<?= DataStorm::esc($sid) ?>]" value="input" <?= $rMode === 'input' ? 'checked' : '' ?> style="display:none">
                              กรอกข้อมูล
                            </label>
                            <label class="ds-palette-chip<?= $rMode === 'formula' ? ' is-active' : '' ?>" data-mode-chip="formula" style="padding:0.25rem 0.6rem">
                              <input type="radio" name="row_mode[<?= DataStorm::esc($sid) ?>]" value="formula" <?= $rMode === 'formula' ? 'checked' : '' ?> style="display:none">
                              สูตร fx
                            </label>
                          </div>
                          <input type="text"
                                 class="ds-input ds-input--surface"
                                 data-formula-input
                                 name="row_formula[<?= DataStorm::esc($sid) ?>]"
                                 value="<?= DataStorm::esc($rExpr) ?>"
                                 placeholder="<?= $rMode === 'formula' ? '=SUM(@1:@5) หรือ =A1+C2' : '— กรอกตัวเลขปกติ —' ?>"
                                 <?= $rMode === 'formula' ? '' : 'disabled' ?>
                                 style="width:100%;font-family:var(--ds-font-mono)">
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </form>
                </div>
                <script>
                  (function () {
                    var q = document.getElementById('tbl-cfg-search');
                    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-tbl-row]'));
                    rows.forEach(function (row) {
                      var inp = row.querySelector('[data-formula-input]');
                      row.querySelectorAll('[data-mode-chip]').forEach(function (chip) {
                        chip.addEventListener('click', function () {
                          var mode = chip.dataset.modeChip;
                          row.querySelectorAll('[data-mode-chip]').forEach(function (c) { c.classList.toggle('is-active', c === chip); });
                          var radio = chip.querySelector('input');
                          if (radio) radio.checked = true;
                          var isFormula = mode === 'formula';
                          row.classList.toggle('is-selected', isFormula);
                          if (inp) {
                            inp.disabled = !isFormula;
                            inp.placeholder = isFormula ? '=SUM(@1:@5) หรือ =A1+C2' : '— กรอกตัวเลขปกติ —';
                            if (isFormula && !inp.value) inp.focus();
                          }
                        });
                      });
                    });
                    if (q) {
                      q.addEventListener('input', function () {
                        var v = (q.value || '').trim().toLowerCase();
                        rows.forEach(function (row) {
                          row.hidden = !!v && (row.dataset.search || '').indexOf(v) === -1;
                        });
                      });
                    }
                  })();
                </script>
                </details>

                <?php elseif ($section === 'files'): ?>
                <form method="post" enctype="multipart/form-data" class="ds-bento-card ds-bento-5">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="upload_year_file">
                  <input type="hidden" name="tab" value="stats">

                  <div class="ds-bento-card__head">
                    <h2 class="ds-bento-card__title">อัปโหลดและผูกไฟล์หลัก</h2>
                    <span class="ds-bento-card__sub">.xlsx / .csv</span>
                  </div>

                  <div class="ds-field">
                    <label class="ds-label" for="set-year">ปี พ.ศ.</label>
                    <select class="ds-select" id="set-year" name="year">
                      <?php foreach ($yearOptions as $y): ?>
                        <option value="<?= $y ?>" <?= $y === $selectedYear ? 'selected' : '' ?>>พ.ศ. <?= $y ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <div class="ds-field">
                    <label class="ds-label" for="set-file">ไฟล์ต้นฉบับ</label>
                    <div class="ds-dropzone" id="set-dropzone" style="padding:1.15rem 1rem">
                      <input class="ds-dropzone__input" id="set-file" name="source_file" type="file" accept=".xlsx,.csv,.tsv,.ods" required>
                      <div id="set-dz-empty">
                        <span class="ds-dropzone__icon" aria-hidden="true"><?= DataStorm::icon('upload', ['size' => 'sm']) ?></span>
                        <div class="ds-dropzone__title" style="margin-top:0.35rem">ลากไฟล์มาวาง หรือคลิกเพื่อเลือกไฟล์</div>
                        <div class="ds-dropzone__hint">รองรับ .xlsx · .csv · .tsv · .ods</div>
                      </div>
                      <div class="ds-dropzone__file" id="set-dz-file" hidden>
                        <span class="ds-dropzone__icon" aria-hidden="true"><?= DataStorm::icon('file', ['size' => 'sm']) ?></span>
                        <div style="min-width:0">
                          <div class="ds-dropzone__filename" id="set-dz-name"></div>
                          <div class="ds-dropzone__meta" id="set-dz-meta"></div>
                        </div>
                      </div>
                    </div>
                  </div>

                  <div class="ds-field">
                    <label class="ds-label" for="set-sheet">ชื่อชีต (ไม่บังคับ)</label>
                    <input class="ds-input" id="set-sheet" name="sheet_name" placeholder="เว้นว่างเพื่อให้ระบบหาชีตที่ตรงกับปี พ.ศ. อัตโนมัติ">
                  </div>

                  <div style="margin-top:auto;padding-top:0.5rem">
                    <button class="ds-btn ds-btn--primary ds-btn--block" type="submit">
                      <?= DataStorm::icon('upload', ['size' => 'sm']) ?> ตั้งเป็นไฟล์หลักและซิงก์ข้อมูล
                    </button>
                  </div>
                </form>

                <section class="ds-bento-card ds-bento-7">
                  <div class="ds-bento-card__head">
                    <h2 class="ds-bento-card__title">ไฟล์หลักที่ตั้งค่าไว้ในแต่ละปี</h2>
                    <span class="ds-bento-card__sub"><?= count($wsSources) ?> ปี</span>
                  </div>

                  <?php if (!$wsSources): ?>
                    <div class="ds-text-sm ds-text-muted" style="padding:2rem 0;text-align:center">
                      ยังไม่ได้ผูกไฟล์หลัก — เลือกปี พ.ศ. และอัปโหลดไฟล์ทางด้านซ้ายเพื่อเริ่มต้น
                    </div>
                  <?php else: ?>
                    <div class="ds-table-wrap">
                      <table class="ds-table ds-table--compact">
                        <thead>
                          <tr>
                            <th>ปี พ.ศ.</th>
                            <th>ไฟล์หลัก / ชีต</th>
                            <th class="ds-num">ซิงก์แล้ว</th>
                            <th class="ds-sm-hidden">อัปเดต</th>
                            <th style="text-align:right">จัดการ</th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php foreach ($wsSources as $sKey => $info): ?>
                            <tr>
                              <td><strong>พ.ศ. <?= (int) ((isset($info['year']) ? $info['year'] : 0)) ?></strong></td>
                              <td>
                                <strong><?= DataStorm::esc((string) ((isset($info['filename']) ? $info['filename'] : ''))) ?></strong>
                                <?php if (!empty($info['sheet'])): ?>
                                  <span class="ds-table__sub">ชีต: <?= DataStorm::esc((string) $info['sheet']) ?></span>
                                <?php endif; ?>
                              </td>
                              <td class="ds-num ds-text-muted"><?= (int) ((isset($info['services']) ? $info['services'] : 0)) ?> รายการ</td>
                              <td class="ds-text-muted ds-sm-hidden" style="white-space:nowrap"><?= DataStorm::esc((string) ((isset($info['updated_at']) ? $info['updated_at'] : ''))) ?></td>
                              <td style="text-align:right;white-space:nowrap">
                                <a class="ds-btn ds-btn--secondary ds-btn--sm" href="../index.php?year=<?= (int) ((isset($info['year']) ? $info['year'] : $selectedYear)) ?>">ดูสถิติ</a>
                                <form method="post" style="display:inline" onsubmit="return confirm('ต้องการยกเลิกการผูกไฟล์หลักปีนี้หรือไม่?')">
                                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                                  <input type="hidden" name="action" value="clear_year_source">
                                  <input type="hidden" name="target_key" value="<?= DataStorm::esc((string) $sKey) ?>">
                                  <button class="ds-btn ds-btn--ghost-danger ds-btn--sm ds-btn--icon" type="submit" aria-label="ลบ"><?= DataStorm::icon('trash', ['size' => 'sm']) ?></button>
                                </form>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </section>
                <?php elseif ($section === 'manage'): ?>
                <?php
                  $monthLocks = $stats->getMonthLocks($selectedYear);
                  $allSvcsAll = $stats->listServices(false);
                  $activeSvcs = array_values(array_filter($allSvcsAll, static function ($s) { return (int) ((isset($s['active']) ? $s['active'] : 1)) === 1; }));
                  $archivedSvcs = array_values(array_filter($allSvcsAll, static function ($s) { return (int) ((isset($s['active']) ? $s['active'] : 1)) === 0; }));
                ?>
                <form method="post" class="ds-bento-card ds-bento-6">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="update_workspace">
                  <input type="hidden" name="tab" value="stats">
                  <input type="hidden" name="section" value="manage">
                  <input type="hidden" name="year" value="<?= $selectedYear ?>">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">ข้อมูลพื้นที่ทำงาน &amp; วันปิดรับข้อมูล</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">แก้ไขชื่อ คำอธิบาย และกำหนดวันปิดรับข้อมูลประจำเดือน</p>
                    </div>
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึก</button>
                  </div>
                  <div class="ds-stack" style="gap:0.75rem">
                    <div class="ds-field">
                      <label class="ds-label" for="ws_edit_name">ชื่อพื้นที่ทำงาน</label>
                      <input class="ds-input ds-input--surface" id="ws_edit_name" name="ws_name" value="<?= DataStorm::esc((string) $wsCurrent['name']) ?>" required>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="ws_edit_desc">คำอธิบาย</label>
                      <input class="ds-input ds-input--surface" id="ws_edit_desc" name="ws_desc" value="<?= DataStorm::esc((string) ((isset($wsCurrent['desc']) ? $wsCurrent['desc'] : ''))) ?>">
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="ws_deadline_day">วันปิดรับข้อมูลประจำเดือน</label>
                      <select class="ds-input ds-input--surface" id="ws_deadline_day" name="deadline_day">
                        <?php $curDl = (int) (isset($wsCurrent['deadline_day']) ? $wsCurrent['deadline_day'] : 0); ?>
                        <option value="0" <?= $curDl === 0 ? 'selected' : '' ?>>ปิดการแจ้งเตือนวันปิดรับ</option>
                        <?php for ($d = 1; $d <= 31; $d++): ?>
                          <option value="<?= $d ?>" <?= $curDl === $d ? 'selected' : '' ?>><?= $d === 31 ? 'วันที่ 31 / สิ้นเดือน (ปรับตามจำนวนวันจริงของเดือน)' : ('วันที่ ' . $d . ' ของเดือนถัดไป') ?></option>
                        <?php endfor; ?>
                      </select>
                      <span class="ds-text-xs ds-text-muted">รองรับวันที่ 1–31 (หากเดือนถัดไปมี 28, 29 หรือ 30 วัน ระบบจะปรับเป็นวันสุดท้ายของเดือนนั้นให้อัตโนมัติ)</span>
                    </div>
                  </div>
                </form>

                <section class="ds-bento-card ds-bento-6">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">ล็อกปิดยอดรายเดือน · พ.ศ. <?= $selectedYear ?></h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">เมื่อล็อกแล้ว Member จะแก้ไขตัวเลขในเดือนนั้นไม่ได้</p>
                    </div>
                  </div>
                  <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0.45rem">
                    <?php foreach (StatsService::MONTHS_SHORT as $mNum => $mShort): ?>
                      <?php $isLk = isset($monthLocks[$mNum]); ?>
                      <form method="post" style="margin:0">
                        <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                        <input type="hidden" name="action" value="toggle_month_lock">
                        <input type="hidden" name="tab" value="stats">
                        <input type="hidden" name="section" value="manage">
                        <input type="hidden" name="year" value="<?= $selectedYear ?>">
                        <input type="hidden" name="lock_month" value="<?= $mNum ?>">
                        <input type="hidden" name="lock_state" value="<?= $isLk ? '0' : '1' ?>">
                        <button type="submit" class="ds-btn <?= $isLk ? 'ds-btn--primary' : 'ds-btn--secondary' ?> ds-btn--sm" style="width:100%;justify-content:center">
                          <?= DataStorm::icon($isLk ? 'lock' : 'check', ['size' => 'sm']) ?> <?= $mShort ?>
                        </button>
                      </form>
                    <?php endforeach; ?>
                  </div>
                  <?php if (true): ?>
                    <form method="post" style="margin-top:1rem;padding-top:0.85rem;border-top:1px solid var(--ds-border)" onsubmit="return confirm('ยืนยันลบพื้นที่ทำงานนี้?')">
                      <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                      <input type="hidden" name="action" value="delete_workspace">
                      <button type="submit" class="ds-btn ds-btn--ghost-danger ds-btn--sm"><?= DataStorm::icon('trash', ['size' => 'sm']) ?> ลบพื้นที่ทำงานนี้</button>
                    </form>
                  <?php endif; ?>
                </section>

                <section class="ds-bento-card ds-bento-12">
                  <div class="ds-bento-card__head ds-wrap" style="gap:0.75rem">
                    <div>
                      <h2 class="ds-bento-card__title">จัดการรายการบริการ (<?= count($activeSvcs) ?> รายการ)</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">แก้ไขชื่อ หน่วยนับ ผู้รับผิดชอบ จัดลำดับ หรือเก็บถาวร (Soft-Delete ไม่กระทบสถิติเก่า)</p>
                    </div>
                    <div class="ds-row ds-gap-2 ds-wrap">
                      <input type="search" class="ds-input ds-input--surface" id="svc-manage-search" placeholder="ค้นหารายการ..." style="width:13rem;height:2.1rem;font-size:var(--ds-text-xs)">
                      <form method="post" id="svc-reorder-form" style="margin:0">
                        <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                        <input type="hidden" name="action" value="reorder_services">
                        <input type="hidden" name="tab" value="stats">
                        <input type="hidden" name="section" value="manage">
                        <input type="hidden" name="year" value="<?= $selectedYear ?>">
                        <div id="svc-reorder-inputs"></div>
                        <button type="submit" class="ds-btn ds-btn--primary ds-btn--sm" id="svc-save-order" style="display:none"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกลำดับใหม่</button>
                      </form>
                    </div>
                  </div>
                  <div class="ds-stack" id="svc-manage-list" style="gap:0.5rem;max-height:30rem;overflow-y:auto">
                    <?php foreach ($activeSvcs as $svc): ?>
                      <div class="ds-owner-row" data-manage-svc-id="<?= (int) $svc['id'] ?>" data-search="<?= DataStorm::esc(mb_strtolower((string) $svc['name'] . ' ' . $svc['owner_name'])) ?>" style="grid-template-columns:auto minmax(0,1fr) auto;gap:0.5rem">
                        <div class="ds-row ds-gap-1">
                          <button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon" data-move-svc="up" title="เลื่อนขึ้น" aria-label="เลื่อนขึ้น">↑</button>
                          <button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon" data-move-svc="down" title="เลื่อนลง" aria-label="เลื่อนลง">↓</button>
                        </div>
                        <form method="post" class="ds-row ds-gap-2 ds-wrap" style="flex:1">
                          <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                          <input type="hidden" name="action" value="update_service">
                          <input type="hidden" name="tab" value="stats">
                          <input type="hidden" name="section" value="manage">
                          <input type="hidden" name="year" value="<?= $selectedYear ?>">
                          <input type="hidden" name="service_id" value="<?= (int) $svc['id'] ?>">
                          <input class="ds-input ds-input--surface" name="svc_name" value="<?= DataStorm::esc((string) $svc['name']) ?>" style="flex:2;min-width:12rem" required>
                          <input class="ds-input ds-input--surface" name="svc_unit" value="<?= DataStorm::esc((string) $svc['unit']) ?>" style="width:5.5rem">
                          <input class="ds-input ds-input--surface" name="svc_owner" value="<?= DataStorm::esc((string) $svc['owner_name']) ?>" placeholder="ผู้รับผิดชอบ" style="width:9rem">
                          <button class="ds-btn ds-btn--secondary ds-btn--sm" type="submit">บันทึก</button>
                        </form>
                        <form method="post" onsubmit="return confirm('ซ่อน/เก็บถาวรรายการนี้?')">
                          <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                          <input type="hidden" name="action" value="archive_service">
                          <input type="hidden" name="tab" value="stats">
                          <input type="hidden" name="section" value="manage">
                          <input type="hidden" name="year" value="<?= $selectedYear ?>">
                          <input type="hidden" name="service_id" value="<?= (int) $svc['id'] ?>">
                          <button class="ds-btn ds-btn--ghost-danger ds-btn--sm ds-btn--icon" type="submit" aria-label="เก็บถาวร"><?= DataStorm::icon('trash', ['size' => 'sm']) ?></button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <script>
                    (function () {
                      var list = document.getElementById('svc-manage-list');
                      var search = document.getElementById('svc-manage-search');
                      var saveBtn = document.getElementById('svc-save-order');
                      var inputsWrap = document.getElementById('svc-reorder-inputs');
                      if (!list || !saveBtn || !inputsWrap) return;
                      if (search) {
                        search.addEventListener('input', function () {
                          var q = (search.value || '').trim().toLowerCase();
                          list.querySelectorAll('[data-manage-svc-id]').forEach(function (row) {
                            row.hidden = !!q && (row.getAttribute('data-search') || '').indexOf(q) === -1;
                          });
                        });
                      }
                      function syncOrderInputs() {
                        inputsWrap.innerHTML = '';
                        list.querySelectorAll('[data-manage-svc-id]').forEach(function (row) {
                          var inp = document.createElement('input');
                          inp.type = 'hidden';
                          inp.name = 'order_ids[]';
                          inp.value = row.getAttribute('data-manage-svc-id');
                          inputsWrap.appendChild(inp);
                        });
                      }
                      list.addEventListener('click', function (e) {
                        var btn = e.target.closest('[data-move-svc]');
                        if (!btn) return;
                        var row = btn.closest('[data-manage-svc-id]');
                        if (!row) return;
                        if (btn.getAttribute('data-move-svc') === 'up' && row.previousElementSibling) {
                          list.insertBefore(row, row.previousElementSibling);
                        } else if (btn.getAttribute('data-move-svc') === 'down' && row.nextElementSibling) {
                          list.insertBefore(row.nextElementSibling, row);
                        } else {
                          return;
                        }
                        syncOrderInputs();
                        saveBtn.style.display = 'inline-flex';
                      });
                    })();
                  </script>
                  <?php if (!empty($archivedSvcs)): ?>
                    <div style="margin-top:1rem;padding-top:0.85rem;border-top:1px solid var(--ds-border)">
                      <strong class="ds-text-xs ds-text-muted">รายการที่เก็บถาวร (<?= count($archivedSvcs) ?>)</strong>
                      <div class="ds-row ds-gap-2 ds-wrap" style="margin-top:0.5rem">
                        <?php foreach ($archivedSvcs as $as): ?>
                          <form method="post" style="display:inline">
                            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                            <input type="hidden" name="action" value="restore_service">
                            <input type="hidden" name="tab" value="stats">
                            <input type="hidden" name="section" value="manage">
                            <input type="hidden" name="year" value="<?= $selectedYear ?>">
                            <input type="hidden" name="service_id" value="<?= (int) $as['id'] ?>">
                            <button class="ds-btn ds-btn--secondary ds-btn--sm" type="submit">+ กู้คืน: <?= DataStorm::esc((string) $as['name']) ?></button>
                          </form>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endif; ?>
                </section>

                <?php elseif ($section === 'targets'): ?>
                <?php $curTargets = $stats->getTargets($selectedYear); ?>
                <form method="post" class="ds-bento-card ds-bento-12 ds-owner-mgr">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="save_targets">
                  <input type="hidden" name="tab" value="stats">
                  <input type="hidden" name="section" value="targets">
                  <input type="hidden" name="year" value="<?= $selectedYear ?>">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">เป้าหมาย KPI รายปี · พ.ศ. <?= $selectedYear ?></h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">กำหนดเป้าหมายทั้งปีของแต่ละรายการ (เว้นว่างหากไม่ตั้งเป้า)</p>
                    </div>
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกเป้าหมาย KPI</button>
                  </div>
                  <div class="ds-owner-table">
                    <div class="ds-owner-table__head" style="grid-template-columns:2.5rem minmax(0,1fr) 6rem 11rem">
                      <span>#</span><span>รายการบริการ</span><span>หน่วย</span><span>เป้าหมายทั้งปี</span>
                    </div>
                    <div class="ds-owner-table__body" style="max-height:30rem">
                      <?php foreach ($allServices as $i => $svc): ?>
                        <?php $sid = (int) $svc['id']; $tVal = (isset($curTargets[$sid]) ? $curTargets[$sid] : null); ?>
                        <div class="ds-owner-row" style="grid-template-columns:2.5rem minmax(0,1fr) 6rem 11rem">
                          <span class="ds-owner-row__idx"><?= $i + 1 ?></span>
                          <span class="ds-owner-row__title"><?= DataStorm::esc((string) $svc['name']) ?></span>
                          <span class="ds-text-xs ds-text-muted"><?= DataStorm::esc((string) $svc['unit']) ?></span>
                          <input class="ds-input ds-input--surface" type="number" step="any" min="0" name="targets[<?= $sid ?>]" value="<?= $tVal !== null ? DataStorm::esc((string) $tVal) : '' ?>" placeholder="เป้าหมาย...">
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </form>

                <?php elseif ($section === 'audit'): ?>
                <?php $auditRows = $stats->getAuditLogs(100); ?>
                <section class="ds-bento-card ds-bento-12">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">ประวัติการแก้ไขข้อมูล (Audit Log)</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">แสดง 100 รายการล่าสุดในพื้นที่ทำงาน <?= DataStorm::esc((string) $wsCurrent['name']) ?></p>
                    </div>
                  </div>
                  <?php if (empty($auditRows)): ?>
                    <p class="ds-text-sm ds-text-muted" style="margin:0">ยังไม่มีประวัติการแก้ไขในพื้นที่ทำงานนี้</p>
                  <?php else: ?>
                    <div class="ds-table-wrap">
                      <table class="ds-table">
                        <thead><tr><th>เวลา</th><th>ผู้ดำเนินการ</th><th>กิจกรรม</th><th>เป้าหมาย</th><th>รายละเอียด</th></tr></thead>
                        <tbody>
                          <?php foreach ($auditRows as $al): ?>
                            <tr>
                              <td class="ds-text-xs"><?= DataStorm::esc((string) $al['created_at']) ?></td>
                              <td><?= DataStorm::esc((string) $al['user_name']) ?></td>
                              <td><span class="ds-owner-pill"><?= DataStorm::esc((string) $al['action']) ?></span></td>
                              <td class="ds-text-xs"><?= DataStorm::esc((string) $al['target_type'] . ' #' . $al['target_id']) ?></td>
                              <td class="ds-text-xs ds-text-muted" style="font-family:var(--ds-font-mono);max-width:20rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= DataStorm::esc((string) $al['detail_json']) ?></td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </section>
                <?php elseif ($section === 'workspaces'): ?>
                <form method="post" enctype="multipart/form-data" class="ds-bento-card ds-bento-12">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="create_workspace_item">
                  <input type="hidden" name="tab" value="stats">
                  <input type="hidden" name="section" value="workspaces">
                  <input type="hidden" name="year" value="<?= $selectedYear ?>">
                  <div class="ds-bento-card__head ds-wrap" style="gap:0.75rem">
                    <div>
                      <h2 class="ds-bento-card__title">สร้างพื้นที่ทำงานใหม่</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">เพิ่มพื้นที่ทำงานเพื่อแยกจัดการชุดสถิติและผู้รับผิดชอบ (รองรับนำเข้าไฟล์เริ่มต้น)</p>
                    </div>
                    <button class="ds-btn ds-btn--primary ds-btn--sm" type="submit"><?= DataStorm::icon('plus', ['size' => 'sm']) ?> สร้างพื้นที่ทำงาน</button>
                  </div>
                  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:0.75rem">
                    <div class="ds-field">
                      <label class="ds-label" for="ws_new_name">ชื่อพื้นที่ทำงาน</label>
                      <input class="ds-input ds-input--surface" id="ws_new_name" name="ws_name" placeholder="เช่น สถิติการบริการ" required>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="ws_new_desc">คำอธิบาย</label>
                      <input class="ds-input ds-input--surface" id="ws_new_desc" name="ws_desc" placeholder="รายละเอียดโดยย่อ">
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="ws_new_year">ปีข้อมูลเริ่มต้น</label>
                      <select class="ds-input ds-input--surface" id="ws_new_year" name="ws_year">
                        <?php foreach ($yearOptions as $yOpt): ?>
                          <option value="<?= $yOpt ?>" <?= $yOpt === $selectedYear ? 'selected' : '' ?>>พ.ศ. <?= $yOpt ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="ws_new_file">ไฟล์เริ่มต้น (ไม่บังคับ)</label>
                      <label class="ds-file-pick" for="ws_new_file" id="ws-new-file-pick">
                        <span class="ds-file-pick__icon"><?= DataStorm::icon('upload', ['size' => 'sm']) ?></span>
                        <span class="ds-file-pick__text" id="ws-new-file-name">เลือกไฟล์ (.xlsx, .csv, .tsv, .ods, .json)</span>
                        <input id="ws_new_file" name="ws_source_file" type="file" accept=".xlsx,.csv,.tsv,.ods,.json" style="display:none" onchange="var p=document.getElementById('ws-new-file-pick'),t=document.getElementById('ws-new-file-name');if(this.files&&this.files[0]){t.textContent=this.files[0].name;p.classList.add('is-selected');}else{t.textContent='เลือกไฟล์ (.xlsx, .csv, .tsv, .ods, .json)';p.classList.remove('is-selected');}">
                      </label>
                    </div>
                  </div>
                </form>

                <section class="ds-bento-card ds-bento-12">
                  <div class="ds-bento-card__head">
                    <div>
                      <h2 class="ds-bento-card__title">รายการพื้นที่ทำงานทั้งหมด (<?= count($wsAll) ?>)</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">แก้ไขชื่อ คำอธิบาย และวันปิดรับข้อมูล (นับจากวันที่ของเดือนถัดไป เพื่อใช้แสดงแถบเตือนและส่งแจ้งเตือนเข้ากล่องข้อความ)</p>
                    </div>
                  </div>
                  <?php if (!$wsAll): ?>
                    <div class="ds-text-sm ds-text-muted" style="padding:1.5rem 0;text-align:center">ยังไม่มีพื้นที่ทำงานในระบบ กรุณาสร้างพื้นที่ทำงานใหม่ด้านบน</div>
                  <?php endif; ?>
                  <div class="ds-stack" style="gap:0.75rem">
                    <?php foreach ($wsAll as $wsItem): ?>
                      <?php
                        $wId = (string) $wsItem['id'];
                        $isCurWs = $wsCurrent !== null && $wId === (string) $wsCurrent['id'];
                        $wDl = (int) (isset($wsItem['deadline_day']) ? $wsItem['deadline_day'] : 0);
                      ?>
                      <div style="border:1px solid var(--ds-border);border-radius:var(--ds-radius-md);padding:0.85rem 1rem">
                        <div class="ds-row ds-justify-between ds-wrap ds-gap-2" style="margin-bottom:0.65rem">
                          <div class="ds-row ds-gap-2 ds-wrap">
                            <strong><?= DataStorm::esc((string) $wsItem['name']) ?></strong>
                            <span class="ds-text-xs ds-text-muted" style="font-family:var(--ds-font-mono)"><?= DataStorm::esc($wId) ?></span>
                            <span class="ds-owner-pill"><?= $wDl === 31 ? 'ปิดรับสิ้นเดือน (ปรับตามวันจริง)' : ($wDl > 0 ? ('ปิดรับวันที่ ' . $wDl . ' ของเดือนถัดไป') : 'ไม่กำหนดวันปิดรับ') ?></span>
                            <?php if ($isCurWs): ?>
                              <span class="ds-owner-pill" style="background:var(--ds-foreground);color:var(--ds-background)">กำลังใช้งาน</span>
                            <?php endif; ?>
                          </div>
                          <div class="ds-row ds-gap-2">
                            <?php if (!$isCurWs): ?>
                              <a class="ds-btn ds-btn--secondary ds-btn--sm" href="../index.php?ws=<?= urlencode($wId) ?>"><?= DataStorm::icon('external-link', ['size' => 'sm']) ?> เปิดใช้งาน</a>
                            <?php endif; ?>
                            <form method="post" style="margin:0" onsubmit="return confirm('ยืนยันลบพื้นที่ทำงานนี้? ข้อมูลภายในจะถูกลบทั้งหมด')">
                              <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                              <input type="hidden" name="action" value="delete_workspace_item">
                              <input type="hidden" name="ws_id" value="<?= DataStorm::esc($wId) ?>">
                              <input type="hidden" name="year" value="<?= $selectedYear ?>">
                              <button type="submit" class="ds-btn ds-btn--ghost-danger ds-btn--sm"><?= DataStorm::icon('trash', ['size' => 'sm']) ?> ลบ</button>
                            </form>
                          </div>
                        </div>
                        <form method="post" class="ds-ws-crud-grid">
                          <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                          <input type="hidden" name="action" value="update_workspace_item">
                          <input type="hidden" name="ws_id" value="<?= DataStorm::esc($wId) ?>">
                          <input type="hidden" name="year" value="<?= $selectedYear ?>">
                          <div class="ds-field" style="margin:0">
                            <label class="ds-label">ชื่อพื้นที่ทำงาน</label>
                            <input class="ds-input ds-input--surface" name="ws_name" value="<?= DataStorm::esc((string) $wsItem['name']) ?>" required>
                          </div>
                          <div class="ds-field" style="margin:0">
                            <label class="ds-label">คำอธิบาย</label>
                            <input class="ds-input ds-input--surface" name="ws_desc" value="<?= DataStorm::esc((string) (isset($wsItem['desc']) ? $wsItem['desc'] : '')) ?>" placeholder="รายละเอียดพื้นที่ทำงาน">
                          </div>
                          <div class="ds-field" style="margin:0">
                            <label class="ds-label">กำหนดวันปิดรับข้อมูล</label>
                            <select class="ds-input ds-input--surface" name="deadline_day">
                              <option value="0" <?= $wDl === 0 ? 'selected' : '' ?>>ปิดการแจ้งเตือนวันปิดรับ</option>
                              <?php for ($d = 1; $d <= 31; $d++): ?>
                                <option value="<?= $d ?>" <?= $wDl === $d ? 'selected' : '' ?>><?= $d === 31 ? 'วันที่ 31 / สิ้นเดือน (ปรับตามวันจริง)' : ('วันที่ ' . $d . ' ของเดือนถัดไป') ?></option>
                              <?php endfor; ?>
                            </select>
                          </div>
                          <button type="submit" class="ds-btn ds-btn--primary ds-btn--sm"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึก</button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </section>
                <?php elseif ($section === 'api' && $wsCurrent !== null): ?>
                <?php $apiMaps = (isset($wsCurrent['api_mappings']) && is_array($wsCurrent['api_mappings'])) ? $wsCurrent['api_mappings'] : []; ?>
                <form method="post" class="ds-bento-card ds-bento-12" id="api-mapping-form">
                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                  <input type="hidden" name="action" value="save_api_mapping">
                  <input type="hidden" name="tab" value="stats">
                  <input type="hidden" name="section" value="api">
                  <input type="hidden" name="year" value="<?= $selectedYear ?>">
                  <div class="ds-bento-card__head ds-wrap" style="gap:0.75rem">
                    <div>
                      <h2 class="ds-bento-card__title">ตั้งค่าดึงค่าอัตโนมัติจาก JSON API</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">ทดสอบเรียก API เพื่อดูโครงสร้าง JSON Response แล้วคลิกเลือก Field ที่ต้องการจับคู่กับรายการบริการ</p>
                    </div>
                    <div class="ds-row ds-gap-2">
                      <button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" id="btn-api-probe"><?= DataStorm::icon('refresh', ['size' => 'sm']) ?> ทดสอบเรียก API</button>
                      <button type="submit" class="ds-btn ds-btn--primary ds-btn--sm"><?= DataStorm::icon('check', ['size' => 'sm']) ?> บันทึกการจับคู่</button>
                    </div>
                  </div>
                  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:0.75rem">
                    <div class="ds-field">
                      <label class="ds-label" for="api_service_id">รายการบริการปลายทาง</label>
                      <select class="ds-input ds-input--surface" id="api_service_id" name="service_id" required>
                        <option value="">-- เลือกรายการบริการ --</option>
                        <?php foreach ($allServices as $svc): ?>
                          <option value="<?= (int) $svc['id'] ?>"><?= DataStorm::esc((string) $svc['name']) ?> (<?= DataStorm::esc((string) $svc['unit']) ?>)</option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="api_url">URL ของ API (JSON)</label>
                      <input class="ds-input ds-input--surface" id="api_url" name="api_url" placeholder="https://example.com/api/stats.json" required>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="api_method">Method</label>
                      <select class="ds-input ds-input--surface" id="api_method" name="api_method">
                        <option value="GET">GET</option>
                        <option value="POST">POST</option>
                      </select>
                    </div>
                    <div class="ds-field">
                      <label class="ds-label" for="api_json_path">JSON Path ที่เลือก</label>
                      <input class="ds-input ds-input--surface" id="api_json_path" name="json_path" placeholder="เช่น data.total หรือคลิกเลือกด้านล่าง" style="font-family:var(--ds-font-mono)" required>
                    </div>
                  </div>
                  <div class="ds-field" style="margin-top:0.65rem">
                    <label class="ds-label" for="api_headers">HTTP Headers เสริม (ไม่บังคับ · 1 บรรทัดต่อ 1 header เช่น Authorization: Bearer ...)</label>
                    <textarea class="ds-input ds-input--surface" id="api_headers" name="api_headers" rows="2" placeholder="Authorization: Bearer your-token" style="font-family:var(--ds-font-mono);font-size:var(--ds-text-xs);height:auto;padding:0.5rem 0.75rem"></textarea>
                  </div>
                  <div id="api-probe-box" style="margin-top:0.85rem" hidden>
                    <div class="ds-text-xs ds-text-muted" id="api-probe-status" style="margin-bottom:0.45rem"></div>
                    <div id="api-probe-results" style="max-height:240px;overflow-y:auto;border:1px solid var(--ds-border);border-radius:var(--ds-radius-md)"></div>
                  </div>
                </form>

                <section class="ds-bento-card ds-bento-12">
                  <div class="ds-bento-card__head ds-wrap" style="gap:0.75rem">
                    <div>
                      <h2 class="ds-bento-card__title">รายการที่จับคู่กับ API แล้ว (<?= count($apiMaps) ?> รายการ)</h2>
                      <p class="ds-bento-card__sub" style="margin-top:0.2rem">กดปุ่มดึงค่าทันทีเพื่อนำตัวเลขจาก API มาเติมในเดือนที่เลือก หรือกดปุ่มในหน้าบันทึกสถิติรายเดือน</p>
                    </div>
                    <?php if ($apiMaps): ?>
                      <form method="post" class="ds-row ds-gap-2" style="margin:0">
                        <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                        <input type="hidden" name="action" value="sync_api_month">
                        <input type="hidden" name="year" value="<?= $selectedYear ?>">
                        <select class="ds-input ds-input--surface" name="sync_month" style="height:2.1rem;font-size:var(--ds-text-xs)">
                          <?php foreach (StatsService::MONTHS as $mNum => $mName): ?>
                            <option value="<?= $mNum ?>" <?= $mNum === (int) date('n') ? 'selected' : '' ?>>เดือน<?= $mName ?></option>
                          <?php endforeach; ?>
                        </select>
                        <button type="submit" class="ds-btn ds-btn--primary ds-btn--sm"><?= DataStorm::icon('download', ['size' => 'sm']) ?> ดึงค่าจาก API ทันที</button>
                      </form>
                    <?php endif; ?>
                  </div>
                  <?php if (!$apiMaps): ?>
                    <p class="ds-text-sm ds-text-muted" style="margin:0">ยังไม่มีรายการที่ผูกกับ API</p>
                  <?php else: ?>
                    <?php $svcNameById = []; foreach ($allServices as $sv) { $svcNameById[(int) $sv['id']] = (string) $sv['name'] . ' (' . $sv['unit'] . ')'; } ?>
                    <div class="ds-table-wrap">
                      <table class="ds-table ds-table--compact">
                        <thead><tr><th>บริการ</th><th>Method &amp; URL</th><th>JSON Path</th><th></th></tr></thead>
                        <tbody>
                          <?php foreach ($apiMaps as $am): ?>
                            <?php $amSid = (int) $am['service_id']; ?>
                            <tr>
                              <td><strong><?= DataStorm::esc(isset($svcNameById[$amSid]) ? $svcNameById[$amSid] : ('#' . $amSid)) ?></strong></td>
                              <td class="ds-text-xs" style="font-family:var(--ds-font-mono);max-width:22rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= DataStorm::esc((string) ((isset($am['method']) ? $am['method'] : 'GET') . ' ' . $am['url'])) ?></td>
                              <td class="ds-text-xs" style="font-family:var(--ds-font-mono)"><?= DataStorm::esc((string) $am['json_path']) ?></td>
                              <td style="text-align:right">
                                <form method="post" style="margin:0">
                                  <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                                  <input type="hidden" name="action" value="delete_api_mapping">
                                  <input type="hidden" name="service_id" value="<?= $amSid ?>">
                                  <input type="hidden" name="year" value="<?= $selectedYear ?>">
                                  <button type="submit" class="ds-btn ds-btn--ghost-danger ds-btn--sm"><?= DataStorm::icon('trash', ['size' => 'sm']) ?></button>
                                </form>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </section>
                <script>
                  (function () {
                    var btn = document.getElementById('btn-api-probe');
                    var box = document.getElementById('api-probe-box');
                    var statusEl = document.getElementById('api-probe-status');
                    var resEl = document.getElementById('api-probe-results');
                    var pathInp = document.getElementById('api_json_path');
                    if (!btn || !box || !resEl) return;

                    btn.addEventListener('click', function () {
                      var urlVal = (document.getElementById('api_url') || {}).value || '';
                      var mthVal = (document.getElementById('api_method') || {}).value || 'GET';
                      var hdrVal = (document.getElementById('api_headers') || {}).value || '';
                      var csrfVal = (document.querySelector('#api-mapping-form input[name="csrf"]') || {}).value || '';
                      if (!urlVal.trim()) { alert('กรุณากรอก URL ของ API ก่อน'); return; }
                      box.hidden = false;
                      statusEl.textContent = 'กำลังเชื่อมต่อ API...';
                      resEl.innerHTML = '';

                      var fd = new FormData();
                      fd.append('csrf', csrfVal);
                      fd.append('action', 'api_probe');
                      fd.append('api_url', urlVal.trim());
                      fd.append('api_method', mthVal);
                      fd.append('api_headers', hdrVal);

                      fetch('settings.php', { method: 'POST', body: fd })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                          if (!data || !data.ok) {
                            statusEl.textContent = 'เกิดข้อผิดพลาด: ' + (data && data.error ? data.error : 'ไม่สามารถอ่าน JSON ได้');
                            return;
                          }
                          var paths = data.paths || [];
                          statusEl.textContent = 'พบข้อมูล JSON ' + paths.length + ' รายการ — คลิกที่แถวเพื่อเลือก JSON Path';
                          if (!paths.length) {
                            resEl.innerHTML = '<div class="ds-text-xs ds-text-muted" style="padding:0.75rem">ไม่พบ field ใน JSON</div>';
                            return;
                          }
                          var html = '<table class="ds-table ds-table--compact"><thead><tr><th>JSON Path</th><th>ค่าตัวอย่าง</th><th></th></tr></thead><tbody>';
                          paths.forEach(function (p) {
                            var safeP = String(p.path || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/"/g,'&quot;');
                            var safeV = String(p.value === null ? 'null' : p.value).replace(/&/g,'&amp;').replace(/</g,'&lt;');
                            html += '<tr><td class="ds-text-xs" style="font-family:var(--ds-font-mono)">' + safeP + '</td>'
                              + '<td class="ds-text-xs">' + safeV + (p.numeric ? ' <span class="ds-owner-pill">ตัวเลข</span>' : '') + '</td>'
                              + '<td style="text-align:right"><button type="button" class="ds-btn ds-btn--secondary ds-btn--sm" data-pick-path="' + safeP + '">เลือก</button></td></tr>';
                          });
                          html += '</tbody></table>';
                          resEl.innerHTML = html;
                        })
                        .catch(function () {
                          statusEl.textContent = 'ไม่สามารถเชื่อมต่อ API ได้';
                        });
                    });

                    resEl.addEventListener('click', function (e) {
                      var pick = e.target.closest('[data-pick-path]');
                      if (pick && pathInp) {
                        pathInp.value = pick.getAttribute('data-pick-path') || '';
                        pathInp.focus();
                      }
                    });
                  })();
                </script>
                <?php endif; ?>
              </div>
            <?php elseif ($tab === 'users' && $isAdmin): ?>
              <section class="ds-bento-card">
                <div class="ds-bento-card__head">
                  <div>
                    <h2 class="ds-bento-card__title">จัดการบัญชีผู้ใช้ (<?= count($allUsers) ?> คน)</h2>
                    <p class="ds-bento-card__sub" style="margin-top:0.2rem">เปลี่ยนบทบาท (Admin / Member), ระงับบัญชีชั่วคราว หรือรีเซ็ตรหัสผ่าน</p>
                  </div>
                </div>
                <div class="ds-stack" style="gap:0.65rem">
                  <?php foreach ($allUsers as $uRow): ?>
                    <?php $isSelf = ((string) $uRow['id'] === (string) $user['id']); $isSusp = !empty($uRow['suspended']); ?>
                    <div class="ds-owner-row" style="grid-template-columns:minmax(0,1fr) auto;gap:0.75rem;padding:0.75rem 1rem">
                      <div>
                        <strong><?= DataStorm::esc((string) $uRow['name']) ?></strong>
                        <span class="ds-text-xs ds-text-muted"> · <?= DataStorm::esc((string) $uRow['email']) ?></span>
                        <?php if ($isSusp): ?><span class="ds-owner-pill" style="margin-left:0.35rem">ถูกระงับ</span><?php endif; ?>
                      </div>
                      <?php if (!$isSelf): ?>
                        <div class="ds-row ds-gap-2 ds-wrap">
                          <form method="post" class="ds-row ds-gap-1">
                            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                            <input type="hidden" name="action" value="set_user_role">
                            <input type="hidden" name="target_user_id" value="<?= DataStorm::esc((string) $uRow['id']) ?>">
                            <select class="ds-select ds-select--pill" name="target_role" onchange="this.form.submit()">
                              <option value="member" <?= ((isset($uRow['role']) ? $uRow['role'] : 'member')) === 'member' ? 'selected' : '' ?>>Member</option>
                              <option value="admin" <?= ((isset($uRow['role']) ? $uRow['role'] : 'member')) === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                          </form>
                          <form method="post">
                            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                            <input type="hidden" name="action" value="toggle_user_suspend">
                            <input type="hidden" name="target_user_id" value="<?= DataStorm::esc((string) $uRow['id']) ?>">
                            <input type="hidden" name="suspend_state" value="<?= $isSusp ? '0' : '1' ?>">
                            <button class="ds-btn <?= $isSusp ? 'ds-btn--secondary' : 'ds-btn--ghost-danger' ?> ds-btn--sm" type="submit"><?= $isSusp ? 'ปลดระงับ' : 'ระงับบัญชี' ?></button>
                          </form>
                          <form method="post" class="ds-row ds-gap-1">
                            <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                            <input type="hidden" name="action" value="admin_reset_pw">
                            <input type="hidden" name="target_user_id" value="<?= DataStorm::esc((string) $uRow['id']) ?>">
                            <input class="ds-input ds-input--surface" type="password" name="reset_password" placeholder="รหัสใหม่ (8+)" minlength="8" style="width:8.5rem" required>
                            <button class="ds-btn ds-btn--secondary ds-btn--sm" type="submit">รีเซ็ต</button>
                          </form>
                        </div>
                      <?php else: ?>
                        <span class="ds-owner-pill">บัญชีของคุณ (Admin)</span>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </section>
            <?php elseif ($tab === 'feedback' && $isAdmin): ?>
              <?php
                $fbFile = __DIR__ . '/storage/feedback.json';
                $fbList = is_file($fbFile) ? (json_decode((string) file_get_contents($fbFile), true) ?: []) : [];
              ?>
              <section class="ds-bento-card">
                <div class="ds-bento-card__head">
                  <div>
                    <h2 class="ds-bento-card__title">ข้อเสนอแนะจากผู้ใช้งาน (<?= count($fbList) ?> รายการ)</h2>
                    <p class="ds-bento-card__sub" style="margin-top:0.2rem">ติดตามและอัปเดตสถานะการแก้ไขข้อเสนอแนะ</p>
                  </div>
                </div>
                <?php if (empty($fbList)): ?>
                  <p class="ds-text-sm ds-text-muted" style="margin:0">ยังไม่มีข้อเสนอแนะส่งเข้ามา</p>
                <?php else: ?>
                  <div class="ds-stack" style="gap:0.65rem">
                    <?php foreach ($fbList as $fb): ?>
                      <?php $stVal = (string) ((isset($fb['status']) ? $fb['status'] : 'new')); ?>
                      <div class="ds-owner-row" style="grid-template-columns:minmax(0,1fr) auto;gap:0.75rem;padding:0.85rem 1rem">
                        <div>
                          <strong><?= DataStorm::esc((string) ((isset($fb['subject']) ? $fb['subject'] : ''))) ?></strong>
                          <span class="ds-text-xs ds-text-muted"> · <?= DataStorm::esc((string) ((isset($fb['user_name']) ? $fb['user_name'] : ''))) ?> · <?= DataStorm::esc((string) ((isset($fb['created_at']) ? $fb['created_at'] : ''))) ?></span>
                          <p class="ds-text-sm" style="margin:0.35rem 0 0"><?= DataStorm::esc((string) ((isset($fb['message']) ? $fb['message'] : ''))) ?></p>
                        </div>
                        <form method="post">
                          <input type="hidden" name="csrf" value="<?= DataStorm::esc($csrf) ?>">
                          <input type="hidden" name="action" value="update_feedback_status">
                          <input type="hidden" name="tab" value="feedback">
                          <input type="hidden" name="year" value="<?= $selectedYear ?>">
                          <input type="hidden" name="feedback_id" value="<?= DataStorm::esc((string) ((isset($fb['id']) ? $fb['id'] : ''))) ?>">
                          <select class="ds-select ds-select--pill" name="feedback_status" onchange="this.form.submit()">
                            <option value="new" <?= $stVal === 'new' ? 'selected' : '' ?>>รอดำเนินการ</option>
                            <option value="reviewing" <?= $stVal === 'reviewing' ? 'selected' : '' ?>>กำลังตรวจสอบ</option>
                            <option value="resolved" <?= $stVal === 'resolved' ? 'selected' : '' ?>>แก้ไขแล้ว</option>
                          </select>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </section>
            <?php endif; ?>
          </div>
        </div>
      </main>
    </div>
    <?= WorkspaceStore::renderFooter() ?>
  </div>
  <?= WorkspaceStore::renderCreateDialog($csrf, '../index.php') ?>
  <script>
    (() => {
      const inp = document.getElementById('set-file');
      const dz = document.getElementById('set-dropzone');
      const empty = document.getElementById('set-dz-empty');
      const fileBox = document.getElementById('set-dz-file');
      const nameEl = document.getElementById('set-dz-name');
      const metaEl = document.getElementById('set-dz-meta');
      if (!inp || !dz) return;
      const fmtSize = (b) => b < 1024 ? b + ' B' : (b < 1048576 ? (b / 1024).toFixed(1) + ' KB' : (b / 1048576).toFixed(1) + ' MB');
      ['dragenter', 'dragover'].forEach((ev) => dz.addEventListener(ev, (e) => { e.preventDefault(); dz.classList.add('is-dragover'); }));
      ['dragleave', 'drop'].forEach((ev) => dz.addEventListener(ev, () => dz.classList.remove('is-dragover')));
      inp.addEventListener('change', () => {
        const f = inp.files && inp.files[0];
        if (!f) {
          dz.classList.remove('has-file');
          empty.hidden = false;
          fileBox.hidden = true;
          return;
        }
        dz.classList.add('has-file');
        empty.hidden = true;
        fileBox.hidden = false;
        nameEl.textContent = f.name;
        metaEl.textContent = fmtSize(f.size);
      });
    })();

    // Show Save buttons in settings only when a form has been modified
    (() => {
      const trackedActions = new Set([
        'update_profile', 'change_password', 'save_chart_config',
        'save_owner_map', 'save_service_owners', 'save_table_columns',
        'save_table_config', 'update_workspace', 'update_service',
        'save_targets', 'upload_year_file', 'admin_reset_pw'
      ]);
      const serializeForm = (form) => {
        const parts = [];
        Array.from(form.elements).forEach((el) => {
          if (!el.name || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return;
          if (el.type === 'checkbox' || el.type === 'radio') {
            parts.push(el.name + '=' + (el.checked ? '1' : '0'));
          } else if (el.type === 'file') {
            parts.push(el.name + '=' + (el.files && el.files[0] ? el.files[0].name + ':' + el.files[0].size : ''));
          } else {
            parts.push(el.name + '=' + el.value);
          }
        });
        return parts.join('&');
      };

      document.querySelectorAll('form[method="post"]').forEach((form) => {
        const act = form.querySelector('input[name="action"]');
        if (!act || !trackedActions.has(act.value)) return;
        const submitBtn = form.querySelector('button[type="submit"]');
        if (!submitBtn) return;

        const initial = serializeForm(form);
        const update = () => {
          submitBtn.hidden = serializeForm(form) === initial;
        };
        submitBtn.hidden = true;

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('click', () => setTimeout(update, 0));
        if (window.MutationObserver) {
          new MutationObserver(() => setTimeout(update, 0)).observe(form, { childList: true, subtree: true });
        }
      });
    })();
  </script>
</body>
</html>

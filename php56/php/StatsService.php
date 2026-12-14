<?php
/**
 * ARIT NPRU · ITA E-Service Monthly Statistics Service (zero dependencies)
 *
 * Manages library service definitions (`ita_services`) and monthly usage
 * statistics (`ita_monthly_stats`) on MariaDB/MySQL, with SQLite support for
 * automated tests and local fallback.
 */
require_once __DIR__ . '/compat56.php';

final class StatsService
{
    const MONTHS = [
        1  => 'มกราคม',
        2  => 'กุมภาพันธ์',
        3  => 'มีนาคม',
        4  => 'เมษายน',
        5  => 'พฤษภาคม',
        6  => 'มิถุนายน',
        7  => 'กรกฎาคม',
        8  => 'สิงหาคม',
        9  => 'กันยายน',
        10 => 'ตุลาคม',
        11 => 'พฤศจิกายน',
        12 => 'ธันวาคม',
    ];

    const MONTHS_SHORT = [
        1  => 'ม.ค.',
        2  => 'ก.พ.',
        3  => 'มี.ค.',
        4  => 'เม.ย.',
        5  => 'พ.ค.',
        6  => 'มิ.ย.',
        7  => 'ก.ค.',
        8  => 'ส.ค.',
        9  => 'ก.ย.',
        10 => 'ต.ค.',
        11 => 'พ.ย.',
        12 => 'ธ.ค.',
    ];

    private $pdo;
    private $dialect;
    private $workspaceId;

    public function __construct($pdo = null, array $options = [])
    {
        $this->pdo         = (isset($pdo) ? $pdo : $this->connect());
        $this->dialect     = (string) ((isset($options['dialect']) ? $options['dialect'] : $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)));
        $this->workspaceId = (string) ((isset($options['workspace']) ? $options['workspace'] : 'ita-eservice'));
        $this->ensureSchema();
    }

    public static function currentYearBE() {
        return (int) date('Y') + 543;
    }

    /** @return array<int, array<string, mixed>> */
    public function listServices($onlyActive = true) {
        $sql = 'SELECT * FROM ita_services WHERE workspace_id = ?' . ($onlyActive ? ' AND active = 1' : '') . ' ORDER BY sort_order ASC, id ASC';
        $st = $this->pdo->prepare($sql);
        $st->execute([$this->workspaceId]);
        return $st->fetchAll() ?: [];
    }

    /** Batch-update owner_name for services in this workspace. */
    public function updateServiceOwners(array $ownersById) {
        $st = $this->pdo->prepare('UPDATE ita_services SET owner_name = ? WHERE id = ? AND workspace_id = ?');
        $updated = 0;
        foreach ($ownersById as $sid => $owner) {
            $id = (int) $sid;
            if ($id <= 0) {
                continue;
            }
            $st->execute([trim((string) $owner), $id, $this->workspaceId]);
            $updated += $st->rowCount();
        }
        return $updated;
    }

    /** Update an existing service's metadata. */
    public function updateService($id, $name, $unit = 'คน', $owner = '', $category = 'บริการห้องสมุด') {
        $name = trim($name);
        if ($id <= 0 || $name === '') {
            throw new InvalidArgumentException('กรุณาระบุชื่อรายการบริการ');
        }
        $unit     = trim($unit) !== '' ? trim($unit) : 'ครั้ง';
        $owner    = trim($owner);
        $category = trim($category) !== '' ? trim($category) : 'บริการห้องสมุด';
        $st = $this->pdo->prepare('UPDATE ita_services SET name = ?, unit = ?, owner_name = ?, category = ? WHERE id = ? AND workspace_id = ?');
        $st->execute([$name, $unit, $owner, $category, $id, $this->workspaceId]);
        return $st->rowCount() > 0;
    }

    /** Soft-delete (archive) a service without losing historical stats. */
    public function archiveService($id) {
        $st = $this->pdo->prepare('UPDATE ita_services SET active = 0 WHERE id = ? AND workspace_id = ?');
        $st->execute([$id, $this->workspaceId]);
        return $st->rowCount() > 0;
    }

    /** Restore an archived service. */
    public function restoreService($id) {
        $st = $this->pdo->prepare('UPDATE ita_services SET active = 1 WHERE id = ? AND workspace_id = ?');
        $st->execute([$id, $this->workspaceId]);
        return $st->rowCount() > 0;
    }

    /** Reorder services according to an ordered list of service IDs. */
    public function reorderServices(array $orderedIds) {
        $st = $this->pdo->prepare('UPDATE ita_services SET sort_order = ? WHERE id = ? AND workspace_id = ?');
        $pos = 1;
        foreach ($orderedIds as $sid) {
            $id = (int) $sid;
            if ($id > 0) {
                $st->execute([$pos++, $id, $this->workspaceId]);
            }
        }
    }

    /* ---------------------------------------------------------- Month Locks */

    public function isMonthLocked($yearBe, $month) {
        $st = $this->pdo->prepare('SELECT 1 FROM ita_month_locks WHERE workspace_id = ? AND year_be = ? AND month = ? LIMIT 1');
        $st->execute([$this->workspaceId, $yearBe, $month]);
        return (bool) $st->fetchColumn();
    }

    /** @return array<int, array{locked_by:string, locked_at:string}> */
    public function getMonthLocks($yearBe) {
        $st = $this->pdo->prepare('SELECT month, locked_by, locked_at FROM ita_month_locks WHERE workspace_id = ? AND year_be = ?');
        $st->execute([$this->workspaceId, $yearBe]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['month']] = [
                'locked_by' => (string) ((isset($r['locked_by']) ? $r['locked_by'] : '')),
                'locked_at' => (string) ((isset($r['locked_at']) ? $r['locked_at'] : '')),
            ];
        }
        return $out;
    }

    public function setMonthLock($yearBe, $month, $locked, $userName) {
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('เดือนต้องอยู่ระหว่าง 1 ถึง 12');
        }
        if ($locked) {
            $now = date('Y-m-d H:i:s');
            if ($this->dialect === 'sqlite') {
                $sql = 'INSERT INTO ita_month_locks (workspace_id, year_be, month, locked_by, locked_at) VALUES (?, ?, ?, ?, ?)
                        ON CONFLICT(workspace_id, year_be, month) DO UPDATE SET locked_by = excluded.locked_by, locked_at = excluded.locked_at';
            } else {
                $sql = 'INSERT INTO ita_month_locks (workspace_id, year_be, month, locked_by, locked_at) VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE locked_by = VALUES(locked_by), locked_at = VALUES(locked_at)';
            }
            $this->pdo->prepare($sql)->execute([$this->workspaceId, $yearBe, $month, $userName, $now]);
        } else {
            $this->pdo->prepare('DELETE FROM ita_month_locks WHERE workspace_id = ? AND year_be = ? AND month = ?')
                ->execute([$this->workspaceId, $yearBe, $month]);
        }
    }

    /* ---------------------------------------------------------- Audit Logs */

    public function logAudit($userId, $userName, $action, $targetType, $targetId, array $detail = []) {
        $st = $this->pdo->prepare(
            'INSERT INTO ita_audit_logs (workspace_id, user_id, user_name, action, target_type, target_id, detail_json, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $this->workspaceId,
            $userId,
            $userName,
            $action,
            $targetType,
            $targetId,
            json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            date('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function getAuditLogs($limit = 100, $actionFilter = null) {
        $limit = max(1, min(500, $limit));
        $sql = 'SELECT * FROM ita_audit_logs WHERE workspace_id = ?';
        $params = [$this->workspaceId];
        if ($actionFilter !== null && $actionFilter !== '' && $actionFilter !== 'all') {
            $sql .= ' AND action = ?';
            $params[] = $actionFilter;
        }
        $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll() ?: [];
    }

    public function createService($name, $unit = 'คน', $owner = '', $category = 'บริการห้องสมุด') {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('กรุณาระบุชื่อรายการบริการ');
        }
        $unit     = trim($unit) !== '' ? trim($unit) : 'ครั้ง';
        $owner    = trim($owner);
        $category = trim($category) !== '' ? trim($category) : 'บริการห้องสมุด';
        $stOrd = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM ita_services WHERE workspace_id = ?');
        $stOrd->execute([$this->workspaceId]);
        $nextOrder = (int) $stOrd->fetchColumn();

        $st = $this->pdo->prepare(
            'INSERT INTO ita_services (workspace_id, name, unit, owner_name, category, sort_order, active, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
        );
        $st->execute([$this->workspaceId, $name, $unit, $owner, $category, $nextOrder, date('Y-m-d H:i:s')]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Save a batch of monthly values for one (year_be, month) inside a single
     * transaction. Negative values are rejected.
     *
     * @param array<int|string, mixed> $valuesByServiceId
     */
    public function saveMonthBatch(
        $yearBe,
        $month,
        array $valuesByServiceId,
        $updatedBy,
        $allowedServiceIds = null,
        $bypassLock = false,
        $userId = ''
    ) {
        if ($yearBe < 2500 || $yearBe > 2700) {
            throw new InvalidArgumentException('ปี พ.ศ. ไม่ถูกต้อง');
        }
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('เดือนต้องอยู่ระหว่าง 1 ถึง 12');
        }
        if (!$bypassLock && $this->isMonthLocked($yearBe, $month)) {
            throw new RuntimeException('เดือน' . self::MONTHS[$month] . ' พ.ศ. ' . $yearBe . ' ถูกล็อกปิดยอดแล้ว (ติดต่อผู้ดูแลระบบเพื่อปลดล็อก)');
        }

        $now = date('Y-m-d H:i:s');
        $saved = 0;
        $validIds = $this->workspaceServiceIds();

        // Fetch existing values for audit diff
        $stOld = $this->pdo->prepare('SELECT service_id, value FROM ita_monthly_stats WHERE year_be = ? AND month = ?');
        $stOld->execute([$yearBe, $month]);
        $oldMap = [];
        foreach ($stOld->fetchAll() as $r) {
            $oldMap[(int) $r['service_id']] = (float) $r['value'];
        }
        $auditChanges = [];

        $this->pdo->beginTransaction();
        try {
            if ($this->dialect === 'sqlite') {
                $sql = 'INSERT INTO ita_monthly_stats (service_id, year_be, month, value, updated_by, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?)
                        ON CONFLICT(service_id, year_be, month) DO UPDATE SET
                            value = excluded.value,
                            updated_by = excluded.updated_by,
                            updated_at = excluded.updated_at';
            } else {
                $sql = 'INSERT INTO ita_monthly_stats (service_id, year_be, month, value, updated_by, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            value = VALUES(value),
                            updated_by = VALUES(updated_by),
                            updated_at = VALUES(updated_at)';
            }
            $st = $this->pdo->prepare($sql);
            $stDel = $this->pdo->prepare('DELETE FROM ita_monthly_stats WHERE service_id = ? AND year_be = ? AND month = ?');

            foreach ($valuesByServiceId as $sid => $raw) {
                $serviceId = (int) $sid;
                if ($serviceId <= 0 || !isset($validIds[$serviceId])) {
                    continue;
                }
                if ($allowedServiceIds !== null && !isset($allowedServiceIds[$serviceId])) {
                    continue;
                }
                $str = trim((string) $raw);
                $prevVal = (isset($oldMap[$serviceId]) ? $oldMap[$serviceId] : null);
                if ($str === '') {
                    $stDel->execute([$serviceId, $yearBe, $month]);
                    if ($stDel->rowCount() > 0) {
                        $saved++;
                        $auditChanges[] = ['sid' => $serviceId, 'old' => $prevVal, 'new' => null];
                    }
                    continue;
                }
                $clean = str_replace(',', '', $str);
                if (!is_numeric($clean)) {
                    throw new InvalidArgumentException("ค่าสถิติของรายการ #{$serviceId} ต้องเป็นตัวเลข");
                }
                $val = (float) $clean;
                if ($val < 0) {
                    throw new InvalidArgumentException("ค่าสถิติของรายการ #{$serviceId} ห้ามติดลบ");
                }
                $st->execute([$serviceId, $yearBe, $month, $val, $updatedBy, $now]);
                $saved++;
                if ($prevVal === null || abs($prevVal - $val) > 1e-6) {
                    $auditChanges[] = ['sid' => $serviceId, 'old' => $prevVal, 'new' => $val];
                }
            }
            $this->pdo->commit();
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if (!empty($auditChanges)) {
            $this->logAudit($userId, $updatedBy, 'save_month', 'stats', "{$yearBe}-{$month}", [
                'year_be' => $yearBe,
                'month'   => $month,
                'changes' => array_slice($auditChanges, 0, 50),
                'count'   => count($auditChanges),
            ]);
        }

        return $saved;
    }

    /**
     * Save a full 12-month grid (`$grid[service_id][month] = value`) in one
     * transaction so staff can edit any month in the detailed table at once.
     *
     * @param array<int|string, array<int|string, mixed>> $grid
     */
    public function saveYearMatrixBatch(
        $yearBe,
        array $grid,
        $updatedBy,
        $allowedServiceIds = null,
        $bypassLock = false,
        $userId = ''
    ) {
        if ($yearBe < 2500 || $yearBe > 2700) {
            throw new InvalidArgumentException('ปี พ.ศ. ไม่ถูกต้อง');
        }
        $now = date('Y-m-d H:i:s');
        $saved = 0;
        $validIds = $this->workspaceServiceIds();
        $locks = $bypassLock ? [] : $this->getMonthLocks($yearBe);
        $auditCount = 0;

        $this->pdo->beginTransaction();
        try {
            if ($this->dialect === 'sqlite') {
                $sql = 'INSERT INTO ita_monthly_stats (service_id, year_be, month, value, updated_by, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?)
                        ON CONFLICT(service_id, year_be, month) DO UPDATE SET
                            value = excluded.value,
                            updated_by = excluded.updated_by,
                            updated_at = excluded.updated_at';
            } else {
                $sql = 'INSERT INTO ita_monthly_stats (service_id, year_be, month, value, updated_by, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            value = VALUES(value),
                            updated_by = VALUES(updated_by),
                            updated_at = VALUES(updated_at)';
            }
            $st = $this->pdo->prepare($sql);
            $stDel = $this->pdo->prepare('DELETE FROM ita_monthly_stats WHERE service_id = ? AND year_be = ? AND month = ?');

            foreach ($grid as $sid => $months) {
                $serviceId = (int) $sid;
                if ($serviceId <= 0 || !is_array($months) || !isset($validIds[$serviceId])) {
                    continue;
                }
                if ($allowedServiceIds !== null && !isset($allowedServiceIds[$serviceId])) {
                    continue;
                }
                foreach ($months as $m => $raw) {
                    $month = (int) $m;
                    if ($month < 1 || $month > 12 || isset($locks[$month])) {
                        continue;
                    }
                    $str = trim((string) $raw);
                    if ($str === '') {
                        $stDel->execute([$serviceId, $yearBe, $month]);
                        if ($stDel->rowCount() > 0) {
                            $saved++;
                            $auditCount++;
                        }
                        continue;
                    }
                    $clean = str_replace(',', '', $str);
                    if (!is_numeric($clean)) {
                        throw new InvalidArgumentException("ค่าสถิติรายการ #{$serviceId} เดือน {$month} ต้องเป็นตัวเลข");
                    }
                    $val = (float) $clean;
                    if ($val < 0) {
                        throw new InvalidArgumentException("ค่าสถิติรายการ #{$serviceId} เดือน {$month} ห้ามติดลบ");
                    }
                    $st->execute([$serviceId, $yearBe, $month, $val, $updatedBy, $now]);
                    $saved++;
                    $auditCount++;
                }
            }
            $this->pdo->commit();
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($auditCount > 0) {
            $this->logAudit($userId, $updatedBy, 'save_grid', 'stats', (string) $yearBe, [
                'year_be' => $yearBe,
                'cells'   => $auditCount,
            ]);
        }

        return $saved;
    }

    /**
     * Full 12-month matrix for a given Buddhist year (พ.ศ.), including
     * auto-calculated calendar total, fiscal year total (Oct–Dec prev year +
     * Jan–Sep current year), monthly average, and distinct owner list.
     */
    public function getYearMatrix($yearBe) {
        $services = $this->listServices(true);
        $st = $this->pdo->prepare('SELECT service_id, month, value, updated_by, updated_at FROM ita_monthly_stats WHERE year_be = ?');
        $st->execute([$yearBe]);

        $map = [];
        foreach ($st->fetchAll() as $r) {
            $map[(int) $r['service_id']][(int) $r['month']] = [
                'value'      => (float) $r['value'],
                'updated_by' => (string) ((isset($r['updated_by']) ? $r['updated_by'] : '')),
                'updated_at' => (string) ((isset($r['updated_at']) ? $r['updated_at'] : '')),
            ];
        }

        // Previous year's Q4 (Oct–Dec) for automatic Thai fiscal year sum.
        $stPrev = $this->pdo->prepare('SELECT service_id, SUM(value) AS q4 FROM ita_monthly_stats WHERE year_be = ? AND month IN (10, 11, 12) GROUP BY service_id');
        $stPrev->execute([$yearBe - 1]);
        $prevQ4Map = [];
        foreach ($stPrev->fetchAll() as $r) {
            $prevQ4Map[(int) $r['service_id']] = (float) $r['q4'];
        }

        $monthTotals = array_fill(1, 12, 0.0);
        $grandTotal  = 0.0;
        $fiscalGrand = 0.0;
        $ownersSet   = [];
        $rows        = [];

        foreach ($services as $svc) {
            $sid = (int) $svc['id'];
            $owner = trim((string) ((isset($svc['owner_name']) ? $svc['owner_name'] : '')));
            if ($owner !== '') {
                $ownersSet[$owner] = true;
            }
            $months = [];
            $rowTotal = 0.0;
            $janToSep = 0.0;
            $filledMonths = 0;
            $lastUpdatedBy = '';
            $lastUpdatedAt = '';
            for ($m = 1; $m <= 12; $m++) {
                $cell = (isset($map[$sid][$m]) ? $map[$sid][$m] : null);
                $v = $cell ? $cell['value'] : null;
                $months[$m] = $v;
                if ($v !== null) {
                    $rowTotal += $v;
                    if ($m <= 9) {
                        $janToSep += $v;
                    }
                    $filledMonths++;
                    $monthTotals[$m] += $v;
                    $grandTotal += $v;
                    if ($cell['updated_at'] >= $lastUpdatedAt) {
                        $lastUpdatedAt = $cell['updated_at'];
                        $lastUpdatedBy = $cell['updated_by'];
                    }
                }
            }
            $prevQ4 = (isset($prevQ4Map[$sid]) ? $prevQ4Map[$sid] : 0.0);
            $fiscalTotal = $prevQ4 + $janToSep;
            $fiscalGrand += $fiscalTotal;
            $avg = $filledMonths > 0 ? round($rowTotal / $filledMonths, 2) : 0.0;

            $rows[] = [
                'service'         => $svc,
                'months'          => $months,
                'total'           => $rowTotal,
                'prev_q4'         => $prevQ4,
                'fiscal_total'    => $fiscalTotal,
                'avg'             => $avg,
                'last_updated_by' => $lastUpdatedBy,
                'last_updated_at' => $lastUpdatedAt,
            ];
        }

        $owners = array_keys($ownersSet);
        sort($owners);

        return [
            'year_be'      => $yearBe,
            'services'     => $services,
            'owners'       => $owners,
            'rows'         => $rows,
            'month_totals' => $monthTotals,
            'grand_total'  => $grandTotal,
            'fiscal_grand' => $fiscalGrand,
        ];
    }

    /** Dashboard KPIs + 12-month bar chart data + top services. */
    public function getDashboardSummary($yearBe, $focusMonth = null) {
        $matrix = $this->getYearMatrix($yearBe);
        $focusMonth = (isset($focusMonth) ? $focusMonth : (int) date('n'));
        if ($focusMonth < 1 || $focusMonth > 12) {
            $focusMonth = 1;
        }

        $filledCount = 0;
        foreach ($matrix['rows'] as $row) {
            if ($row['months'][$focusMonth] !== null) {
                $filledCount++;
            }
        }

        $chart = [];
        for ($m = 1; $m <= 12; $m++) {
            $chart[] = [
                'label' => self::MONTHS_SHORT[$m],
                'value' => round($matrix['month_totals'][$m], 2),
            ];
        }

        return [
            'year_be'        => $yearBe,
            'focus_month'    => $focusMonth,
            'grand_total'    => $matrix['grand_total'],
            'month_total'    => $matrix['month_totals'][$focusMonth],
            'service_count'  => count($matrix['services']),
            'filled_count'   => $filledCount,
            'chart'          => $chart,
            'rows'           => $matrix['rows'],
            'month_totals'   => $matrix['month_totals'],
        ];
    }

    /* ---------------------------------------------------------- KPI Targets */

    /** @return array<int, float> Map of service_id => annual target value */
    public function getTargets($yearBe) {
        $st = $this->pdo->prepare('SELECT service_id, target_value FROM ita_service_targets WHERE workspace_id = ? AND year_be = ?');
        $st->execute([$this->workspaceId, $yearBe]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(int) $r['service_id']] = (float) $r['target_value'];
        }
        return $out;
    }

    public function saveTargets($yearBe, array $targetsBySid) {
        $validIds = $this->workspaceServiceIds();
        $saved = 0;
        if ($this->dialect === 'sqlite') {
            $sql = 'INSERT INTO ita_service_targets (workspace_id, service_id, year_be, target_value) VALUES (?, ?, ?, ?)
                    ON CONFLICT(workspace_id, service_id, year_be) DO UPDATE SET target_value = excluded.target_value';
        } else {
            $sql = 'INSERT INTO ita_service_targets (workspace_id, service_id, year_be, target_value) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE target_value = VALUES(target_value)';
        }
        $st = $this->pdo->prepare($sql);
        $stDel = $this->pdo->prepare('DELETE FROM ita_service_targets WHERE workspace_id = ? AND service_id = ? AND year_be = ?');
        foreach ($targetsBySid as $sid => $raw) {
            $id = (int) $sid;
            if ($id <= 0 || !isset($validIds[$id])) {
                continue;
            }
            $str = trim((string) $raw);
            if ($str === '') {
                $stDel->execute([$this->workspaceId, $id, $yearBe]);
                continue;
            }
            $val = (float) str_replace(',', '', $str);
            if ($val > 0) {
                $st->execute([$this->workspaceId, $id, $yearBe, $val]);
                $saved++;
            }
        }
        return $saved;
    }

    /** Export full 12-month table as UTF-8 BOM CSV for ITA reporting (evaluates formula rows without double-counting). */
    public function exportYearCsv($yearBe, $workspace = null) {
        $matrix = $this->getYearMatrix($yearBe);
        $rows = $matrix['rows'];
        $monthTotals = $matrix['month_totals'];
        $grandTotal  = $matrix['grand_total'];

        if ($workspace !== null && class_exists('WorkspaceStore')) {
            $prevMatrix = $this->getYearMatrix($yearBe - 1);
            $rows = WorkspaceStore::applyTableFormulas($workspace, $rows, $prevMatrix['rows']);
            // Recompute footer totals from non-formula (base input) rows only to prevent double-counting.
            $monthTotals = array_fill(1, 12, 0.0);
            $grandTotal  = 0.0;
            foreach ($rows as $row) {
                if (!empty($row['is_formula'])) {
                    continue;
                }
                for ($m = 1; $m <= 12; $m++) {
                    if ($row['months'][$m] !== null) {
                        $monthTotals[$m] += (float) $row['months'][$m];
                    }
                }
                $grandTotal += (float) $row['total'];
            }
        }

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");

        $header = ['ลำดับ', 'รายการสถิติการให้บริการ', 'หน่วยนับ', 'ผู้รับผิดชอบ'];
        for ($m = 1; $m <= 12; $m++) {
            $header[] = self::MONTHS[$m];
        }
        $header[] = 'รวมทั้งปี';
        fputcsv($fh, $header);

        foreach ($rows as $idx => $row) {
            $s = $row['service'];
            $line = [$idx + 1, $s['name'], $s['unit'], $s['owner_name']];
            for ($m = 1; $m <= 12; $m++) {
                $line[] = $row['months'][$m] !== null ? $row['months'][$m] : '';
            }
            $line[] = $row['total'];
            fputcsv($fh, $line);
        }

        $totals = ['', 'รวมทั้งหมด', '', ''];
        for ($m = 1; $m <= 12; $m++) {
            $totals[] = $monthTotals[$m];
        }
        $totals[] = $grandTotal;
        fputcsv($fh, $totals);

        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);
        return $csv;
    }

    /**
     * Sync an imported tabular result (from CsvToMysql::import) into
     * `ita_services` and `ita_monthly_stats` for the specified Buddhist year.
     * Matches Thai month headers (มกราคม..ธันวาคม) automatically.
     *
     * @param array<int, array<string, mixed>> $columns
     * @param array<int, array<int|string, mixed>> $rows
     * @return array{services:int, cells:int}
     */
    public function syncImportedRowsForYear($yearBe, array $columns, array $rows, $updatedBy = 'นำเข้าไฟล์') {
        if ($yearBe < 2500 || $yearBe > 2700) {
            throw new InvalidArgumentException('ปี พ.ศ. ไม่ถูกต้อง');
        }

        // Helper: detect month column map + label/unit/owner columns from a header array of strings.
        $detectHeaders = static function (array $labels) {
            $mCol = [];
            $lblCol = null;
            $unitCol = null;
            $ownerCol = null;
            foreach ($labels as $idx => $raw) {
                $label = trim((string) $raw);
                if ($label === '') {
                    continue;
                }
                foreach (self::MONTHS as $mNum => $mName) {
                    $short = self::MONTHS_SHORT[$mNum];
                    if ($label === $mName || str_contains($label, $mName) || $label === $short || str_contains($label, $short)) {
                        if (!isset($mCol[$mNum])) {
                            $mCol[$mNum] = (int) $idx;
                        }
                        break;
                    }
                }
                if ($lblCol === null && (str_contains($label, 'รายการ') || str_contains($label, 'สถิติ') || str_contains($label, 'บริการ'))) {
                    $lblCol = (int) $idx;
                }
                if ($unitCol === null && str_contains($label, 'หน่วย')) {
                    $unitCol = (int) $idx;
                }
                if ($ownerCol === null && str_contains($label, 'ผู้รับผิดชอบ')) {
                    $ownerCol = (int) $idx;
                }
            }
            return [$mCol, $lblCol, $unitCol, $ownerCol];
        };

        $colLabels = array_map(static function ($col) { return trim((string) ((isset($col['label']) ? $col['label'] : (isset($col['name']) ? $col['name'] : '')))); }, $columns);
        list($monthCol, $labelCol, $unitCol, $ownerCol) = $detectHeaders($colLabels);

        // Fallback for multi-row title Excel sheets: scan first 5 rows for the actual month header row.
        $startRow = 0;
        if (count($monthCol) < 2) {
            $limit = min(5, count($rows));
            for ($ri = 0; $ri < $limit; $ri++) {
                list($mTry, $lTry, $uTry, $oTry) = $detectHeaders(array_values((array) $rows[$ri]));
                if (count($mTry) >= 2) {
                    $monthCol = $mTry;
                    $labelCol = (isset($lTry) ? $lTry : $labelCol);
                    $unitCol  = (isset($uTry) ? $uTry : $unitCol);
                    $ownerCol = (isset($oTry) ? $oTry : $ownerCol);
                    $startRow = $ri + 1;
                    break;
                }
            }
        }

        if ($labelCol === null) {
            $labelCol = 0;
        }
        if (!$monthCol) {
            return ['services' => 0, 'cells' => 0];
        }

        // Existing services indexed by normalized name+unit (so ": คน" and ": ครั้ง" stay distinct).
        $byName = [];
        foreach ($this->listServices(false) as $s) {
            $nk = mb_strtolower(trim((string) $s['name'])) . "\0" . mb_strtolower(trim((string) (isset($s['unit']) ? $s['unit'] : 'ครั้ง')));
            $byName[$nk] = (int) $s['id'];
        }

        $grid = [];
        $svcTouched = 0;
        $rowsSlice = $startRow > 0 ? array_slice($rows, $startRow) : $rows;
        foreach ($rowsSlice as $row) {
            $rawName = trim((string) ((isset($row[$labelCol]) ? $row[$labelCol] : '')));
            if ($rawName === '' || str_starts_with($rawName, '*')) {
                continue;
            }
            // Extract optional owner in parentheses e.g. "(ปราชญา)" ONLY when no owner column exists
            // and the parenthetical is not a service qualifier/metric (e.g. "(จำนวนคน)", "(จำนวนครั้ง)", "(Overview)").
            $owner = ($ownerCol !== null) ? trim((string) ((isset($row[$ownerCol]) ? $row[$ownerCol] : ''))) : '';
            $unit  = ($unitCol !== null && trim((string) ((isset($row[$unitCol]) ? $row[$unitCol] : ''))) !== '') ? trim((string) ((isset($row[$unitCol]) ? $row[$unitCol] : ''))) : 'ครั้ง';
            $cleanName = $rawName;
            if ($ownerCol === null && $owner === '' && preg_match_all('/\(([^()]{2,40})\)/u', $cleanName, $oms)) {
                for ($oi = count($oms[1]) - 1; $oi >= 0; $oi--) {
                    $cand = trim($oms[1][$oi]);
                    $isQualifier = (bool) preg_match('/^(จำนวน|overview|outmessages|ปี|พ\.ศ\.|ราย|คน|ครั้ง|เล่ม|เรื่อง|ชิ้น|ภาพ|ชั่วโมง|บาท|ชุด|แห่ง)|[\d\/:]/iu', $cand);
                    if (!$isQualifier) {
                        $owner = $cand;
                        $cleanName = trim(str_replace($oms[0][$oi], '', $cleanName));
                        $cleanName = preg_replace('/\((?:outmessages)\)/iu', '', $cleanName);
                        $cleanName = trim((string) preg_replace('/\s{2,}/', ' ', $cleanName));
                        break;
                    }
                }
            }
            if ($unitCol === null && preg_match('/:\s*\(?([^\s:()]{1,20})\)?\s*$/u', $cleanName, $um)) {
                $unit = trim($um[1]);
                $cleanName = trim(substr($cleanName, 0, -strlen($um[0])));
            } elseif ($unitCol === null && preg_match('/:\s*\(([^\s:()]{1,20})\)\s+/u', $cleanName, $um)) {
                $unit = trim($um[1]);
                $cleanName = trim(str_replace($um[0], ' ', $cleanName));
            }
            if ($cleanName === '') {
                continue;
            }

            $key = mb_strtolower($cleanName) . "\0" . mb_strtolower($unit);
            if (!isset($byName[$key])) {
                $byName[$key] = $this->createService($cleanName, $unit, $owner, 'นำเข้าจากไฟล์');
            }
            $sid = $byName[$key];
            $hasAny = false;
            foreach ($monthCol as $mNum => $cIdx) {
                $v = trim((string) ((isset($row[$cIdx]) ? $row[$cIdx] : '')));
                $vClean = str_replace(',', '', $v);
                if ($vClean !== '' && is_numeric($vClean) && (float) $vClean >= 0) {
                    $grid[$sid][$mNum] = (float) $vClean;
                    $hasAny = true;
                }
            }
            if ($hasAny) {
                $svcTouched++;
            }
        }

        $cells = $grid ? $this->saveYearMatrixBatch($yearBe, $grid, $updatedBy) : 0;
        return ['services' => $svcTouched, 'cells' => $cells];
    }

    /**
     * Seed starter library services once when `ita_services` is empty so the
     * workspace is immediately usable for ARIT NPRU staff.
     */
    public function seedDefaultsIfEmpty() {
        if ($this->workspaceId !== 'ita-eservice') {
            return;
        }
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM ita_services WHERE workspace_id = ?');
        $st->execute([$this->workspaceId]);
        if ((int) $st->fetchColumn() > 0) {
            return;
        }
        $defaults = [
            ['บริการยืม-คืนหนังสือและทรัพยากรสารสนเทศ', 'ครั้ง', 'งานบริการยืม-คืน', 'บริการห้องสมุด'],
            ['บริการสืบค้นฐานข้อมูลออนไลน์และ E-Book', 'ครั้ง', 'งานบริการสารสนเทศ', 'บริการออนไลน์'],
            ['บริการห้องศึกษาค้นคว้ากลุ่ม / Co-Working Space', 'คน', 'งานบริการพื้นที่', 'บริการห้องสมุด'],
            ['บริการชมสื่อโสตทัศน์ / VDO on Demand', 'คน', 'งานโสตทัศนูปกรณ์', 'บริการโสตทัศน์'],
            ['บริการคอมพิวเตอร์และอินเทอร์เน็ตเพื่อการเรียนรู้', 'คน', 'งานเทคโนโลยีสารสนเทศ', 'บริการไอที'],
            ['บริการตอบคำถามและช่วยการค้นคว้า', 'ครั้ง', 'งานบริการสารสนเทศ', 'บริการห้องสมุด'],
        ];
        foreach ($defaults as $__ds_it) { $name = $__ds_it[0]; $unit = $__ds_it[1]; $owner = $__ds_it[2]; $cat = $__ds_it[3];
            $this->createService($name, $unit, $owner, $cat);
        }
    }

    /* ---------------------------------------------------------- internals */

    /** @return array<int, true> Service IDs owned by the active workspace. */
    private function workspaceServiceIds() {
        $st = $this->pdo->prepare('SELECT id FROM ita_services WHERE workspace_id = ?');
        $st->execute([$this->workspaceId]);
        $set = [];
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $set[(int) $id] = true;
        }
        return $set;
    }

    private function connect() {
        $name = getenv('DB_NAME') ?: '';
        if ($name !== '') {
            $host = getenv('DB_HOST') ?: '127.0.0.1';
            $port = getenv('DB_PORT') ?: '3306';
            $user = getenv('DB_USER') ?: 'root';
            $pass = getenv('DB_PASS') ?: '';
            try {
                return new PDO(
                    "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                    $user,
                    $pass,
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,
                    ]
                );
            } catch (Exception $_e) {
                // Fall through to local SQLite storage if MySQL is down.
            }
        }
        $dir = __DIR__ . '/storage';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $dir . '/ita_stats.sqlite');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        return $pdo;
    }

    private function ensureSchema() {
        if ($this->dialect === 'sqlite') {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS ita_services (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    workspace_id TEXT NOT NULL DEFAULT "ita-eservice",
                    name TEXT NOT NULL,
                    unit TEXT NOT NULL DEFAULT "ครั้ง",
                    owner_name TEXT NOT NULL DEFAULT "",
                    category TEXT NOT NULL DEFAULT "บริการห้องสมุด",
                    sort_order INTEGER NOT NULL DEFAULT 0,
                    active INTEGER NOT NULL DEFAULT 1,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )'
            );
            $cols = array_column($this->pdo->query('PRAGMA table_info(ita_services)')->fetchAll(), 'name');
            if (!in_array('workspace_id', $cols, true)) {
                $this->pdo->exec('ALTER TABLE ita_services ADD COLUMN workspace_id TEXT NOT NULL DEFAULT "ita-eservice"');
            }
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS ita_monthly_stats (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    service_id INTEGER NOT NULL,
                    year_be INTEGER NOT NULL,
                    month INTEGER NOT NULL,
                    value REAL NOT NULL DEFAULT 0,
                    note TEXT NOT NULL DEFAULT "",
                    updated_by TEXT NOT NULL DEFAULT "",
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE(service_id, year_be, month)
                )'
            );
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS ita_month_locks (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    workspace_id TEXT NOT NULL,
                    year_be INTEGER NOT NULL,
                    month INTEGER NOT NULL,
                    locked_by TEXT NOT NULL DEFAULT "",
                    locked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE(workspace_id, year_be, month)
                )'
            );
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS ita_audit_logs (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    workspace_id TEXT NOT NULL,
                    user_id TEXT NOT NULL DEFAULT "",
                    user_name TEXT NOT NULL DEFAULT "",
                    action TEXT NOT NULL,
                    target_type TEXT NOT NULL DEFAULT "",
                    target_id TEXT NOT NULL DEFAULT "",
                    detail_json TEXT NOT NULL DEFAULT "{}",
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )'
            );
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS ita_service_targets (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    workspace_id TEXT NOT NULL,
                    service_id INTEGER NOT NULL,
                    year_be INTEGER NOT NULL,
                    target_value REAL NOT NULL DEFAULT 0,
                    UNIQUE(workspace_id, service_id, year_be)
                )'
            );
            return;
        }

        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS `ita_services` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `workspace_id` VARCHAR(64) NOT NULL DEFAULT \'ita-eservice\',
                `name` VARCHAR(255) NOT NULL,
                `unit` VARCHAR(60) NOT NULL DEFAULT \'ครั้ง\',
                `owner_name` VARCHAR(120) NOT NULL DEFAULT \'\',
                `category` VARCHAR(120) NOT NULL DEFAULT \'บริการห้องสมุด\',
                `sort_order` INT NOT NULL DEFAULT 0,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_ws` (`workspace_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $hasWsCol = (bool) $this->pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ita_services' AND COLUMN_NAME = 'workspace_id'")->fetchColumn();
        if (!$hasWsCol) {
            $this->pdo->exec("ALTER TABLE `ita_services` ADD COLUMN `workspace_id` VARCHAR(64) NOT NULL DEFAULT 'ita-eservice' AFTER `id`, ADD KEY `idx_ws` (`workspace_id`)");
        }
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS `ita_monthly_stats` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `service_id` INT UNSIGNED NOT NULL,
                `year_be` SMALLINT UNSIGNED NOT NULL,
                `month` TINYINT UNSIGNED NOT NULL,
                `value` DECIMAL(14,2) NOT NULL DEFAULT 0,
                `note` VARCHAR(255) NOT NULL DEFAULT \'\',
                `updated_by` VARCHAR(120) NOT NULL DEFAULT \'\',
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_service_ym` (`service_id`, `year_be`, `month`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS `ita_month_locks` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `workspace_id` VARCHAR(64) NOT NULL,
                `year_be` SMALLINT UNSIGNED NOT NULL,
                `month` TINYINT UNSIGNED NOT NULL,
                `locked_by` VARCHAR(120) NOT NULL DEFAULT \'\',
                `locked_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_ws_ym` (`workspace_id`, `year_be`, `month`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS `ita_audit_logs` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `workspace_id` VARCHAR(64) NOT NULL,
                `user_id` VARCHAR(64) NOT NULL DEFAULT \'\',
                `user_name` VARCHAR(120) NOT NULL DEFAULT \'\',
                `action` VARCHAR(64) NOT NULL,
                `target_type` VARCHAR(64) NOT NULL DEFAULT \'\',
                `target_id` VARCHAR(64) NOT NULL DEFAULT \'\',
                `detail_json` TEXT NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_ws_created` (`workspace_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS `ita_service_targets` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `workspace_id` VARCHAR(64) NOT NULL,
                `service_id` INT UNSIGNED NOT NULL,
                `year_be` SMALLINT UNSIGNED NOT NULL,
                `target_value` DECIMAL(14,2) NOT NULL DEFAULT 0,
                UNIQUE KEY `uq_ws_svc_yr` (`workspace_id`, `service_id`, `year_be`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }
}

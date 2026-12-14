<?php
/**
 * DATASTORM · Multi-Workspace Registry (JSON-backed, zero dependencies)
 *
 * Allows managing multiple statistics workspaces (e.g. ITA E-Service,
 * Green Library, Budget KPIs) from the top navigation selector.
 */
require_once __DIR__ . '/compat56.php';

final class WorkspaceStore
{
    const DEFAULT_ID = 'ita-eservice';

    private $file;

    public function __construct($file = null)
    {
        $this->file = (isset($file) ? $file : (__DIR__ . '/storage/workspaces.json'));
    }

    /** @return array<int, array{id:string, name:string, desc:string, created_at:string}> */
    public function all() {
        if (!is_file($this->file)) {
            $list = [[
                'id'         => self::DEFAULT_ID,
                'name'       => 'สถิติ ITA E-Service',
                'desc'       => 'สำนักวิทยบริการและเทคโนโลยีสารสนเทศ มหาวิทยาลัยราชภัฏนครปฐม',
                'created_at' => date('Y-m-d H:i'),
            ]];
            $this->save($list);
            return $list;
        }
        return $this->load();
    }

    public function get($id) {
        foreach ($this->all() as $ws) {
            if (((isset($ws['id']) ? $ws['id'] : '')) === $id) {
                return $ws;
            }
        }
        return null;
    }

    public function current() {
        $all = $this->all();
        if (!$all) {
            return null;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            if (!empty($_GET['ws'])) {
                $picked = $this->get((string) $_GET['ws']);
                if ($picked !== null) {
                    $_SESSION['ds_workspace'] = $picked['id'];
                    return $picked;
                }
            }
            if (!empty($_SESSION['ds_workspace'])) {
                $saved = $this->get((string) $_SESSION['ds_workspace']);
                if ($saved !== null) {
                    return $saved;
                }
            }
        }
        return $all[0];
    }

    public function create($name, $desc = '') {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) < 2) {
            throw new InvalidArgumentException('กรุณาระบุชื่อพื้นที่ทำงานอย่างน้อย 2 ตัวอักษร');
        }
        $list = $this->all();
        $id = 'ws-' . bin2hex(random_bytes(4));
        $ws = [
            'id'         => $id,
            'name'       => $name,
            'desc'       => trim($desc),
            'created_at' => date('Y-m-d H:i'),
        ];
        $list[] = $ws;
        $this->save($list);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['ds_workspace'] = $id;
        }
        return $ws;
    }

    /** Delete any workspace (all workspaces are deletable; empty list is allowed). */
    public function delete($id, $restoreSessionId = null) {
        if ($id === '') {
            return false;
        }
        $list = $this->all();
        $filtered = array_values(array_filter($list, static function (array $w) use ($id) { return ((isset($w['id']) ? $w['id'] : '')) !== $id; }));
        if (count($filtered) === count($list)) {
            return false;
        }
        $this->save($filtered);
        if (session_status() === PHP_SESSION_ACTIVE && ((isset($_SESSION['ds_workspace']) ? $_SESSION['ds_workspace'] : '')) === $id) {
            $nextId = null;
            if ($restoreSessionId !== null && $restoreSessionId !== '') {
                foreach ($filtered as $w) {
                    if ((isset($w['id']) ? $w['id'] : '') === $restoreSessionId) {
                        $nextId = $restoreSessionId;
                        break;
                    }
                }
            }
            if ($nextId === null && $filtered) {
                $nextId = (string) (isset($filtered[0]['id']) ? $filtered[0]['id'] : '');
            }
            if ($nextId !== null && $nextId !== '') {
                $_SESSION['ds_workspace'] = $nextId;
            } else {
                unset($_SESSION['ds_workspace']);
            }
        }
        return true;
    }

    const CHART_TYPES = [
        'bar'   => 'กราฟแท่งแนวตั้ง',
        'line'  => 'กราฟเส้น',
        'area'  => 'กราฟพื้นที่',
        'hbar'  => 'กราฟแท่งแนวนอน',
        'donut' => 'กราฟโดนัท (สัดส่วน)',
    ];

    const CHART_PALETTES = [
        'bright' => [
            'label'  => 'สดใสโทนสว่าง',
            'colors' => ['#60a5fa', '#34d399', '#fbbf24', '#a78bfa', '#f87171', '#22d3ee', '#f472b6', '#a3e635'],
        ],
        'monochrome' => [
            'label'  => 'โมโนโครม',
            'colors' => ['#27272a', '#52525b', '#71717a', '#a1a1aa', '#3f3f46', '#63636e', '#8b8b94', '#b4b4bc'],
        ],
        'ocean' => [
            'label'  => 'โอเชียน',
            'colors' => ['#38bdf8', '#0ea5e9', '#60a5fa', '#818cf8', '#22d3ee', '#2dd4bf', '#93c5fd', '#67e8f9'],
        ],
        'emerald' => [
            'label'  => 'มรกต',
            'colors' => ['#34d399', '#10b981', '#4ade80', '#2dd4bf', '#a3e635', '#6ee7b7', '#86efac', '#5eead4'],
        ],
        'sunset' => [
            'label'  => 'ซันเซ็ต',
            'colors' => ['#fb923c', '#f87171', '#f472b6', '#fbbf24', '#e879f9', '#fda4af', '#fdba74', '#fcd34d'],
        ],
    ];

    public static function resolvedColors(array $ws) {
        $colors = (isset($ws['chart_colors']) ? $ws['chart_colors'] : null);
        if (is_array($colors) && count($colors) > 0) {
            $clean = [];
            foreach ($colors as $c) {
                $c = trim((string) $c);
                if (preg_match('/^#[0-9a-fA-F]{6}$/', $c)) {
                    $clean[] = strtolower($c);
                }
            }
            if (!empty($clean)) {
                return $clean;
            }
        }
        $preset = (string) ((isset($ws['palette_preset']) ? $ws['palette_preset'] : 'bright'));
        return (($__c = self::CHART_PALETTES[$preset]['colors']) !== null ? $__c : self::CHART_PALETTES['bright']['colors']);
    }

    public function updateConfig($id, array $patch) {
        $list = $this->all();
        $updated = null;
        foreach ($list as &$w) {
            if (((isset($w['id']) ? $w['id'] : '')) === $id) {
                if (isset($patch['name']) && mb_strlen(trim((string) $patch['name'])) >= 2) {
                    $w['name'] = trim((string) $patch['name']);
                }
                if (array_key_exists('desc', $patch)) {
                    $w['desc'] = trim((string) $patch['desc']);
                }
                if (array_key_exists('deadline_day', $patch)) {
                    $d = (int) $patch['deadline_day'];
                    $w['deadline_day'] = ($d >= 1 && $d <= 31) ? $d : 0;
                }
                if (array_key_exists('api_mappings', $patch) && is_array($patch['api_mappings'])) {
                    $cleanMaps = [];
                    foreach ($patch['api_mappings'] as $am) {
                        if (!is_array($am)) {
                            continue;
                        }
                        $sid = (int) (isset($am['service_id']) ? $am['service_id'] : 0);
                        $url = trim((string) (isset($am['url']) ? $am['url'] : ''));
                        $jp  = trim((string) (isset($am['json_path']) ? $am['json_path'] : ''));
                        $mth = strtoupper(trim((string) (isset($am['method']) ? $am['method'] : 'GET')));
                        if (!in_array($mth, ['GET', 'POST'], true)) {
                            $mth = 'GET';
                        }
                        if ($sid > 0 && $url !== '' && $jp !== '' && preg_match('#^https?://#i', $url)) {
                            $cleanMaps[$sid] = [
                                'service_id' => $sid,
                                'url'        => $url,
                                'method'     => $mth,
                                'headers'    => trim((string) (isset($am['headers']) ? $am['headers'] : '')),
                                'json_path'  => $jp,
                            ];
                        }
                    }
                    $w['api_mappings'] = array_values($cleanMaps);
                }
                if (isset($patch['chart_type']) && array_key_exists((string) $patch['chart_type'], self::CHART_TYPES)) {
                    $w['chart_type'] = (string) $patch['chart_type'];
                }
                if (array_key_exists('show_values', $patch)) {
                    $w['show_values'] = (bool) $patch['show_values'];
                }
                if (array_key_exists('rounded', $patch)) {
                    $w['rounded'] = (bool) $patch['rounded'];
                }
                if (array_key_exists('gradient', $patch)) {
                    $w['gradient'] = (bool) $patch['gradient'];
                }
                if (isset($patch['chart_height'])) {
                    $h = (int) $patch['chart_height'];
                    $w['chart_height'] = max(200, min(480, $h));
                }
                if (isset($patch['palette_preset'])) {
                    $p = (string) $patch['palette_preset'];
                    if (array_key_exists($p, self::CHART_PALETTES) || $p === 'custom') {
                        $w['palette_preset'] = $p;
                    }
                }
                if (isset($patch['chart_colors']) && is_array($patch['chart_colors'])) {
                    $clean = [];
                    foreach ($patch['chart_colors'] as $c) {
                        $c = trim((string) $c);
                        if (preg_match('/^#[0-9a-fA-F]{6}$/', $c)) {
                            $clean[] = strtolower($c);
                        }
                    }
                    if (!empty($clean)) {
                        $w['chart_colors'] = array_slice($clean, 0, 8);
                    }
                }
                if (isset($patch['table_config']) && is_array($patch['table_config'])) {
                    $cleanCfg = [];
                    foreach ($patch['table_config'] as $sid => $cfg) {
                        $sidKey = (string) (int) $sid;
                        if ((int) $sidKey <= 0 || !is_array($cfg)) {
                            continue;
                        }
                        $mode = ((isset($cfg['mode']) ? $cfg['mode'] : 'input')) === 'formula' ? 'formula' : 'input';
                        $expr = trim((string) ((isset($cfg['formula']) ? $cfg['formula'] : '')));
                        if ($mode === 'formula' && $expr !== '') {
                            if ($expr[0] !== '=') {
                                $expr = '=' . $expr;
                            }
                            $cleanCfg[$sidKey] = ['mode' => 'formula', 'formula' => $expr];
                        }
                    }
                    $w['table_config'] = $cleanCfg;
                }
                if (isset($patch['table_columns']) && is_array($patch['table_columns'])) {
                    $cleanCols = [];
                    foreach ($patch['table_columns'] as $col) {
                        if (!is_array($col)) {
                            continue;
                        }
                        $label = trim((string) ((isset($col['label']) ? $col['label'] : '')));
                        $expr  = trim((string) ((isset($col['formula']) ? $col['formula'] : '')));
                        if ($label === '' || $expr === '') {
                            continue;
                        }
                        if ($expr[0] !== '=') {
                            $expr = '=' . $expr;
                        }
                        $cleanCols[] = [
                            'label'   => $label,
                            'mode'    => 'formula',
                            'formula' => $expr,
                        ];
                    }
                    $w['table_columns'] = $cleanCols;
                }
                $updated = $w;
                break;
            }
        }
        if ($updated !== null) {
            $this->save($list);
        }
        return $updated;
    }

    const MONTH_COLS = [
        1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'E', 6 => 'F',
        7 => 'G', 8 => 'H', 9 => 'I', 10 => 'J', 11 => 'K', 12 => 'L',
    ];

    const DEFAULT_SUMMARY_COLS = [
        ['label' => 'รวมปีปฏิทิน', 'mode' => 'formula', 'formula' => '=SUM(A@:L@)'],
        ['label' => 'รวมปีงบฯ (ต.ค.–ก.ย.)', 'mode' => 'formula', 'formula' => '=PREV_Q4+SUM(A@:I@)'],
        ['label' => 'เฉลี่ย/เดือน', 'mode' => 'formula', 'formula' => '=AVERAGE(A@:L@)'],
    ];

    /** Return configured formula/summary columns (M, N, O, ...) for this workspace. */
    public static function getTableColumns(array $ws) {
        if (isset($ws['table_columns']) && is_array($ws['table_columns']) && !empty($ws['table_columns'])) {
            return array_values($ws['table_columns']);
        }
        return self::DEFAULT_SUMMARY_COLS;
    }

    /** Convert 0-based summary column index to Excel letter starting at 'M' (12). */
    public static function summaryColLetter($idx) {
        $code = ord('M') + $idx;
        return $code <= ord('Z') ? chr($code) : 'C' . ($idx + 13);
    }

    /**
     * Evaluate a column formula on a specific row (e.g. "=SUM(A@:L@)", "=PREV_Q4+SUM(A@:I@)", "=M@/12")
     * where "@" expands to the current 1-based row number and "PREV_Q4" expands to the row's prev year Q4 total.
     */
    public static function evalColumnFormula($formula, array $cellMap, $curRow, $prevQ4 = 0.0) {
        $expr = trim($formula);
        if ($expr === '') {
            return null;
        }
        if ($expr[0] === '=') {
            $expr = ltrim(substr($expr, 1));
        }
        $expr = strtoupper($expr);
        $expr = preg_replace('/\bPREV_Q4@?/', (string) $prevQ4, $expr);
        $expr = preg_replace('/([A-Z])@/', '${1}' . $curRow, $expr);
        return self::evalExcelFormula('=' . $expr, $cellMap, 1);
    }

    /** Return per-service-id table row config: [sid => ['mode' => 'formula', 'formula' => '=A1+C2']]. */
    public static function getTableConfig(array $ws) {
        return isset($ws['table_config']) && is_array($ws['table_config']) ? $ws['table_config'] : [];
    }

    /**
     * Check whether an expanded formula references at least one cell/range,
     * and if so whether any referenced cell exists in $cellMap.
     * Returns null if the formula has no cell references (pure arithmetic).
     */
    private static function hasReferencedData($expr, array $cellMap) {
        $foundRef = false;
        if (preg_match_all('/\b([A-Z])(\d+):([A-Z])(\d+)\b/', $expr, $rm, PREG_SET_ORDER)) {
            $foundRef = true;
            foreach ($rm as $m) {
                $cMin = min(ord($m[1]), ord($m[3]));
                $cMax = max(ord($m[1]), ord($m[3]));
                $rMin = min((int) $m[2], (int) $m[4]);
                $rMax = max((int) $m[2], (int) $m[4]);
                foreach ($cellMap as $k => $_v) {
                    if (preg_match('/^([A-Z])(\d+)$/', (string) $k, $km)) {
                        $kc = ord($km[1]);
                        $kr = (int) $km[2];
                        if ($kc >= $cMin && $kc <= $cMax && $kr >= $rMin && $kr <= $rMax) {
                            return true;
                        }
                    }
                }
            }
        }
        $withoutRanges = preg_replace('/\b[A-Z]\d+:[A-Z]\d+\b/', '', $expr);
        if (preg_match_all('/\b([A-Z])(\d+)\b/', $withoutRanges, $sm, PREG_SET_ORDER)) {
            $foundRef = true;
            foreach ($sm as $m) {
                if (array_key_exists($m[1] . $m[2], $cellMap)) {
                    return true;
                }
            }
        }
        return $foundRef ? false : null;
    }

    /**
     * Evaluate an Excel-style formula like "=A1+C2", "=SUM(A1:A5)", "=SUM(@1:@5)", or nested "=SUM(A1, MAX(B1:C1))"
     * where A..L = months 1..12, 1..N = 1-based row index, and @ = current month column.
     * When $nullWhenEmpty is true, formulas referencing only empty/unfilled cells return null instead of 0.
     */
    public static function evalExcelFormula($formula, array $cellMap, $curMonth = 1, $nullWhenEmpty = false) {
        $expr = trim($formula);
        if ($expr === '') {
            return null;
        }
        if ($expr[0] === '=') {
            $expr = ltrim(substr($expr, 1));
        }
        $curCol = (($__c = self::MONTH_COLS[$curMonth]) !== null ? $__c : 'A');
        // Replace @<row> shorthand with current month column letter
        $expr = preg_replace('/@(\d+)/', $curCol . '$1', strtoupper($expr));

        if ($nullWhenEmpty && self::hasReferencedData($expr, $cellMap) === false) {
            return null;
        }

        // Expand nested functions iteratively (innermost first): SUM, AVERAGE, AVG, MIN, MAX, COUNT
        $fnRe = '/\b(SUM|AVERAGE|AVG|MIN|MAX|COUNT)\s*\(([^()]*)\)/';
        $guard = 0;
        while (preg_match($fnRe, $expr) && $guard++ < 20) {
            $expr = (string) preg_replace_callback(
                $fnRe,
                static function (array $m) use ($cellMap) {
                    $fn = $m[1];
                    $vals = self::expandFormulaArgs($m[2], $cellMap);
                    if (empty($vals)) {
                        return '0';
                    }
                    switch ($fn) {
                        case 'SUM':            return (string) array_sum($vals);
                        case 'AVERAGE':
                        case 'AVG':            return (string) (array_sum($vals) / count($vals));
                        case 'MIN':            return (string) min($vals);
                        case 'MAX':            return (string) max($vals);
                        case 'COUNT':          return (string) count($vals);
                        default:               return '0';
                    }
                },
                $expr
            );
        }

        // Replace remaining cell references (A1..Z999) with numeric values
        $expr = preg_replace_callback(
            '/\b([A-Z])(\d+)\b/',
            static function (array $m) use ($cellMap) { return (string) ((isset($cellMap[$m[1] . $m[2]]) ? $cellMap[$m[1] . $m[2]] : 0.0)); },
            $expr
        );

        return self::evalArithmetic($expr);
    }

    /** @return list<float> */
    private static function expandFormulaArgs($args, array $cellMap) {
        $vals = [];
        foreach (explode(',', $args) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^([A-Z])(\d+):([A-Z])(\d+)$/', $part, $m)) {
                $cMin = min(ord($m[1]), ord($m[3]));
                $cMax = max(ord($m[1]), ord($m[3]));
                $rMin = min((int) $m[2], (int) $m[4]);
                $rMax = max((int) $m[2], (int) $m[4]);
                foreach ($cellMap as $k => $v) {
                    if (preg_match('/^([A-Z])(\d+)$/', (string) $k, $km)) {
                        $kc = ord($km[1]);
                        $kr = (int) $km[2];
                        if ($kc >= $cMin && $kc <= $cMax && $kr >= $rMin && $kr <= $rMax) {
                            $vals[] = (float) $v;
                        }
                    }
                }
            } elseif (preg_match('/^([A-Z])(\d+)$/', $part, $m)) {
                $vals[] = (float) ((isset($cellMap[$m[1] . $m[2]]) ? $cellMap[$m[1] . $m[2]] : 0.0));
            } elseif (is_numeric($part)) {
                $vals[] = (float) $part;
            } else {
                $sub = preg_replace_callback(
                    '/\b([A-Z])(\d+)\b/',
                    static function (array $m) use ($cellMap) { return (string) ((isset($cellMap[$m[1] . $m[2]]) ? $cellMap[$m[1] . $m[2]] : 0.0)); },
                    $part
                );
                $v = self::evalArithmetic($sub);
                if ($v !== null) {
                    $vals[] = $v;
                }
            }
        }
        return $vals;
    }

    /** Safe shunting-yard arithmetic evaluator (+ - * / parentheses). */
    private static function evalArithmetic($expr) {
        $expr = preg_replace('/\s+/', '', $expr);
        if ($expr === '' || !preg_match('/^[0-9.\+\-\*\/\(\)]+$/', $expr)) {
            return null;
        }
        preg_match_all('/\d+(?:\.\d+)?|[\+\-\*\/\(\)]/', $expr, $m);
        $tokens = (isset($m[0]) ? $m[0] : []);
        $out = [];
        $ops = [];
        $prec = ['+' => 1, '-' => 1, '*' => 2, '/' => 2];
        $prev = null;

        foreach ($tokens as $tok) {
            if (is_numeric($tok)) {
                $out[] = (float) $tok;
            } elseif ($tok === '(') {
                $ops[] = $tok;
            } elseif ($tok === ')') {
                while (!empty($ops) && end($ops) !== '(') {
                    $out[] = array_pop($ops);
                }
                if (empty($ops)) {
                    return null;
                }
                array_pop($ops);
            } elseif (isset($prec[$tok])) {
                if ($tok === '-' && ($prev === null || $prev === '(' || isset($prec[$prev]))) {
                    $out[] = 0.0;
                }
                while (!empty($ops) && isset($prec[end($ops)]) && $prec[end($ops)] >= $prec[$tok]) {
                    $out[] = array_pop($ops);
                }
                $ops[] = $tok;
            }
            $prev = $tok;
        }
        while (!empty($ops)) {
            $op = array_pop($ops);
            if ($op === '(') {
                return null;
            }
            $out[] = $op;
        }

        $stack = [];
        foreach ($out as $item) {
            if (is_float($item)) {
                $stack[] = $item;
            } else {
                if (count($stack) < 2) {
                    return null;
                }
                $b = array_pop($stack);
                $a = array_pop($stack);
                switch ($item) {
                    case '+': $stack[] = $a + $b; break;
                    case '-': $stack[] = $a - $b; break;
                    case '*': $stack[] = $a * $b; break;
                    case '/': $stack[] = ($b != 0.0 ? $a / $b : 0.0); break;
                    default:  $stack[] = 0.0; break;
                }
            }
        }
        return count($stack) === 1 ? round($stack[0], 4) : null;
    }

    /**
     * Compute formula-configured rows across months 1..12 in a StatsService matrix rows array.
     * Mutates each formula row's months[m], total, prev_q4, fiscal_total, avg, and formula metadata.
     * Optionally accepts previous year's matrix rows so formula rows also get accurate prev_q4 / fiscal_total.
     */
    public static function applyTableFormulas(array $ws, array $rows, $prevYearRows = null) {
        $cfg = self::getTableConfig($ws);
        if (empty($cfg)) {
            return $rows;
        }

        // Compute previous year's Q4 (Oct–Dec) for formula rows if prevYearRows is supplied
        $prevFormulaQ4 = [];
        if ($prevYearRows !== null && !empty($prevYearRows)) {
            $prevComputed = self::applyTableFormulas($ws, $prevYearRows, null);
            foreach ($prevComputed as $pr) {
                if (empty($pr['is_formula'])) {
                    continue;
                }
                $psid = (string) ((isset($pr['service']['id']) ? $pr['service']['id'] : ''));
                $q4 = 0.0;
                foreach ([10, 11, 12] as $pm) {
                    if (isset($pr['months'][$pm]) && $pr['months'][$pm] !== null) {
                        $q4 += (float) $pr['months'][$pm];
                    }
                }
                $prevFormulaQ4[$psid] = $q4;
            }
        }

        // Build A1..L{N} map from base (non-formula) input values first
        $cellMap = [];
        $formulaCount = 0;
        foreach (array_values($rows) as $idx => $r) {
            $sid = (string) ((isset($r['service']['id']) ? $r['service']['id'] : ''));
            if (isset($cfg[$sid]) && ((isset($cfg[$sid]['mode']) ? $cfg[$sid]['mode'] : '')) === 'formula') {
                $formulaCount++;
                continue;
            }
            $rowNum = $idx + 1;
            for ($m = 1; $m <= 12; $m++) {
                $col = self::MONTH_COLS[$m];
                if (isset($r['months'][$m]) && $r['months'][$m] !== null) {
                    $cellMap[$col . $rowNum] = (float) $r['months'][$m];
                }
            }
        }
        if ($formulaCount === 0) {
            return $rows;
        }

        // Evaluate formula rows until fixpoint convergence (handles arbitrary chained/reverse-order dependencies)
        $maxPasses = min(max(2, $formulaCount + 1), 10);
        for ($pass = 0; $pass < $maxPasses; $pass++) {
            $changed = false;
            foreach ($rows as $idx => &$r) {
                $sid = (string) ((isset($r['service']['id']) ? $r['service']['id'] : ''));
                if (!isset($cfg[$sid]) || ((isset($cfg[$sid]['mode']) ? $cfg[$sid]['mode'] : '')) !== 'formula') {
                    continue;
                }
                $expr = (string) $cfg[$sid]['formula'];
                $rowNum = $idx + 1;
                $rowTotal = 0.0;
                for ($m = 1; $m <= 12; $m++) {
                    $key = self::MONTH_COLS[$m] . $rowNum;
                    $val = self::evalExcelFormula($expr, $cellMap, $m, true);
                    $prevCell = (isset($cellMap[$key]) ? $cellMap[$key] : null);
                    $r['months'][$m] = $val;
                    if ($val !== null) {
                        if ($prevCell === null || abs($prevCell - $val) > 1e-9) {
                            $changed = true;
                        }
                        $cellMap[$key] = $val;
                        $rowTotal += $val;
                    } else {
                        if ($prevCell !== null) {
                            unset($cellMap[$key]);
                            $changed = true;
                        }
                    }
                }
                $r['total'] = $rowTotal;
                $janSep = 0.0;
                $filled = 0;
                for ($m = 1; $m <= 12; $m++) {
                    if ($r['months'][$m] !== null) {
                        $filled++;
                        if ($m <= 9) {
                            $janSep += (float) $r['months'][$m];
                        }
                    }
                }
                if (array_key_exists($sid, $prevFormulaQ4)) {
                    $r['prev_q4'] = $prevFormulaQ4[$sid];
                }
                $r['fiscal_total'] = ((float) ((isset($r['prev_q4']) ? $r['prev_q4'] : 0.0))) + $janSep;
                $r['avg'] = $filled > 0 ? round($rowTotal / $filled, 2) : 0.0;
                $r['is_formula'] = true;
                $r['formula_expr'] = $expr;
            }
            unset($r);
            if (!$changed && $pass > 0) {
                break;
            }
        }
        return $rows;
    }

    /**
     * Apply row formulas to a StatsService::getDashboardSummary() array and recalculate aggregates.
     * Formula rows are computed for display, but excluded from grand_total / month_totals / chart
     * to prevent double-counting on top of their base input rows.
     */
    public static function applyDashboardFormulas(array $ws, array $summary, $focusMonth = null, $prevYearRows = null) {
        if (empty(self::getTableConfig($ws)) || empty($summary['rows'])) {
            return $summary;
        }
        $rows = self::applyTableFormulas($ws, $summary['rows'], $prevYearRows);
        $monthTotals = array_fill(1, 12, 0.0);
        $grand = 0.0;
        $filledFocus = 0;
        $inputServiceCount = 0;
        $fm = (isset($focusMonth) ? $focusMonth : (int) ((isset($summary['focus_month']) ? $summary['focus_month'] : date('n'))));

        foreach ($rows as $r) {
            if (!empty($r['is_formula'])) {
                continue;
            }
            $inputServiceCount++;
            for ($m = 1; $m <= 12; $m++) {
                if (isset($r['months'][$m]) && $r['months'][$m] !== null) {
                    $monthTotals[$m] += (float) $r['months'][$m];
                }
            }
            $grand += (float) ((isset($r['total']) ? $r['total'] : 0.0));
            if (isset($r['months'][$fm]) && $r['months'][$fm] !== null) {
                $filledFocus++;
            }
        }
        $chart = [];
        for ($m = 1; $m <= 12; $m++) {
            $chart[] = ['label' => StatsService::MONTHS_SHORT[$m], 'value' => $monthTotals[$m]];
        }
        $summary['rows']          = $rows;
        $summary['month_totals']  = $monthTotals;
        $summary['grand_total']   = $grand;
        $summary['month_total']   = (isset($monthTotals[$fm]) ? $monthTotals[$fm] : 0.0);
        $summary['filled_count']  = $filledFocus;
        if ($inputServiceCount > 0) {
            $summary['service_count'] = $inputServiceCount;
        }
        $summary['chart']         = $chart;
        return $summary;
    }

    const ALLOWED_UPLOAD_EXTS = ['xlsx', 'csv', 'tsv', 'ods', 'json'];

    /**
     * Validate, parse ALL rows (not capped at 10-row sample), sync into StatsService,
     * archive the validated source file, and update year_sources.json.
     */
    public static function importSourceFileForYear(
        $workspaceId,
        $yearBe,
        $tmpPath,
        $origName,
        $updatedBy,
        $sheetInput = null,
        $statsInstance = null,
        $sourcesFile = null
    ) {
        require_once __DIR__ . '/CsvToMysql.php';
        require_once __DIR__ . '/StatsService.php';

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_UPLOAD_EXTS, true)) {
            throw new InvalidArgumentException('รองรับเฉพาะไฟล์นามสกุล .xlsx, .csv, .tsv, .ods หรือ .json เท่านั้น');
        }
        if (!is_file($tmpPath)) {
            throw new RuntimeException('ไม่พบไฟล์ชั่วคราวที่อัปโหลด');
        }

        $sheetOpt = ($sheetInput !== null && trim($sheetInput) !== '') ? trim($sheetInput) : null;
        if ($ext === 'xlsx' && $sheetOpt === null) {
            $probe = new CsvToMysql(null, ['table' => 'ws_' . $yearBe]);
            foreach ($probe->sheets($tmpPath) as $sn) {
                if (str_contains($sn, (string) $yearBe)) {
                    $sheetOpt = $sn;
                    break;
                }
            }
        }

        $importer = new CsvToMysql(null, [
            'table'      => 'ws_' . $yearBe,
            'format'     => $ext,
            'sheet'      => $sheetOpt,
            'dryRun'     => true,
            'returnRows' => true,
        ]);
        $res = $importer->import($tmpPath);
        $allRows = (isset($res['rows']) ? $res['rows'] : (isset($res['sample']) ? $res['sample'] : []));

        $stats = (isset($statsInstance) ? $statsInstance : new StatsService(null, ['workspace' => $workspaceId]));
        $synced = $stats->syncImportedRowsForYear(
            $yearBe,
            (isset($res['columns']) ? $res['columns'] : []),
            $allRows,
            $updatedBy
        );

        $safeWs = preg_replace('/[^a-zA-Z0-9_-]/', '', $workspaceId) ?: 'ws';
        $srcFile = (isset($sourcesFile) ? $sourcesFile : (__DIR__ . '/storage/year_sources.json'));
        $storageDir = dirname($srcFile);
        $archiveDir = $storageDir . '/sources';
        if (!is_dir($archiveDir)) {
            mkdir($archiveDir, 0775, true);
        }
        $storedRel = 'sources/' . $safeWs . '-' . $yearBe . '.' . $ext;
        @copy($tmpPath, $storageDir . '/' . $storedRel);

        $sources = is_file($srcFile) ? (json_decode((string) @file_get_contents($srcFile), true) ?: []) : [];
        if (!is_array($sources)) {
            $sources = [];
        }
        $entry = [
            'workspace'  => $workspaceId,
            'year'       => $yearBe,
            'filename'   => basename($origName),
            'stored'     => $storedRel,
            'sheet'      => (string) ((isset($res['sheet']) ? $res['sheet'] : (isset($sheetOpt) ? $sheetOpt : ''))),
            'format'     => $ext,
            'rows_read'  => (int) ((isset($res['rowsRead']) ? $res['rowsRead'] : count($allRows))),
            'services'   => (int) ((isset($synced['services']) ? $synced['services'] : 0)),
            'cells'      => (int) ((isset($synced['cells']) ? $synced['cells'] : 0)),
            'updated_by' => $updatedBy,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $sources[$workspaceId . ':' . $yearBe] = $entry;
        $tmpJson = $srcFile . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tmpJson, json_encode($sources, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        rename($tmpJson, $srcFile);

        return $entry;
    }

    /** Render the configured DataStorm::chart for a 12-month summary (with optional YoY comparison overlay). */
    public static function renderChart(array $ws, array $monthChart, $seriesName = 'ยอดรวม', $prevMonthChart = null, $prevSeriesName = null) {
        $type = (string) ((isset($ws['chart_type']) ? $ws['chart_type'] : 'bar'));
        if (!array_key_exists($type, self::CHART_TYPES)) {
            $type = 'bar';
        }
        $showValues = array_key_exists('show_values', $ws) ? (bool) $ws['show_values'] : true;
        $rounded    = !empty($ws['rounded']);
        $gradient   = array_key_exists('gradient', $ws) ? (bool) $ws['gradient'] : true;
        $height     = isset($ws['chart_height']) ? max(200, min(480, (int) $ws['chart_height'])) : 300;
        $colors     = self::resolvedColors($ws);

        if ($type === 'line' || $type === 'area') {
            $labels = array_column($monthChart, 'label');
            $series = [['name' => $seriesName, 'values' => array_column($monthChart, 'value'), 'color' => $colors[0]]];
            if ($prevMonthChart !== null && !empty($prevMonthChart)) {
                $series[] = ['name' => (isset($prevSeriesName) ? $prevSeriesName : 'ปีก่อน'), 'values' => array_column($prevMonthChart, 'value'), 'color' => (isset($colors[3]) ? $colors[3] : '#94a3b8')];
            }
            return DataStorm::chart($type, [
                'labels' => $labels,
                'series' => $series,
            ], ['showDots' => true, 'height' => $height, 'colors' => $colors]);
        }
        if ($type === 'donut') {
            $nonZero = array_values(array_filter($monthChart, static function ($d) { return (float) ((isset($d['value']) ? $d['value'] : 0)) > 0; }));
            return DataStorm::chart('donut', $nonZero ?: $monthChart, ['centerLabel' => 'รวมทั้งปี', 'colors' => $colors]);
        }
        $opts = [
            'showValues' => $showValues,
            'rounded'    => $rounded,
            'gradient'   => $gradient,
            'height'     => $height,
            'colors'     => $colors,
        ];
        if ($type === 'bar' && $prevMonthChart !== null && !empty($prevMonthChart)) {
            $opts['compare'] = $prevMonthChart;
            $opts['seriesNames'] = [$seriesName . ' · ปีที่เลือก', ((isset($prevSeriesName) ? $prevSeriesName : 'ปีก่อน')) . ' · ปีก่อน'];
        }
        return DataStorm::chart($type, $monthChart, $opts);
    }

    /** Render the top-nav Workspace Selector dropdown with Create as the last option. */
    public static function renderNavSwitcher(array $all, $current) {
        $baseQuery = is_array($_GET) ? $_GET : [];
        unset($baseQuery['flash'], $baseQuery['export']);
        $items = '';
        foreach ($all as $w) {
            $id = (string) ((isset($w['id']) ? $w['id'] : ''));
            $isActive = ($id === (string) ((isset($current['id']) ? $current['id'] : '')));
            $check = $isActive
                ? DataStorm::icon('check', ['size' => 'sm'])
                : '<span style="width:0.875rem;display:inline-block;flex:none"></span>';
            $qs = http_build_query(array_merge($baseQuery, ['ws' => $id]));
            $items .= '<a class="ds-dropdown__item' . ($isActive ? ' is-active' : '') . '" href="?' . DataStorm::esc($qs) . '">'
                . $check
                . '<span class="ds-ws-item-label">' . DataStorm::esc((string) $w['name']) . '</span>'
                . '</a>';
        }
        $items .= ($all ? '<div class="ds-dropdown__separator"></div>' : '')
            . '<button type="button" class="ds-dropdown__item ds-ws-create-item" data-ds-toggle="dialog" data-ds-target="#ws-create-dialog">'
            . DataStorm::icon('plus', ['size' => 'sm'])
            . '<span>สร้างพื้นที่ทำงานใหม่</span>'
            . '</button>';

        return '<span class="ds-text-muted" style="opacity:0.45">/</span>'
            . '<div class="ds-dropdown ds-ws-dropdown" data-ds="dropdown">'
            . '<button type="button" class="ds-btn ds-btn--secondary ds-btn--sm ds-dropdown__trigger ds-ws-trigger" aria-haspopup="menu" aria-expanded="false" aria-label="เลือกพื้นที่ทำงาน">'
            . '<span class="ds-ws-trigger__label">' . DataStorm::esc((string) ((isset($current['name']) ? $current['name'] : 'ยังไม่มีพื้นที่ทำงาน'))) . '</span>'
            . DataStorm::icon('chevron-down', ['size' => 'sm'])
            . '</button>'
            . '<div class="ds-dropdown__menu ds-ws-menu" role="menu">' . $items . '</div>'
            . '</div>';
    }

    /** Render the shared top Enterprise Header across all authenticated pages. */
    public static function renderShellHeader(
        array $wsAll,
        $wsCurrent,
        $user,
        $csrf,
        $basePrefix = '',
        $showLogout = true
    ) {
        $homeHref  = $basePrefix . 'index.php';
        $phpPrefix = $basePrefix === '' ? 'php/' : '';
        $profHref  = $phpPrefix . 'settings.php?tab=profile';
        $setHref   = $phpPrefix . 'settings.php?tab=stats';
        $initials  = $user !== null ? mb_strtoupper(mb_substr((string) $user['name'], 0, 1)) : '';
        $left = '<div class="ds-row ds-gap-2">';
        if ($user !== null) {
            $left .= '<button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon ds-ent-menu-btn" data-ds-sidebar-toggle aria-label="เปิดเมนู" aria-expanded="false">'
                . DataStorm::icon('menu', ['size' => 'sm']) . '</button>';
        }
        $left .= '<a class="ds-ent-brand" href="' . DataStorm::esc($homeHref) . '">DATASTORM</a>';
        if ($user !== null) {
            $left .= self::renderNavSwitcher($wsAll, $wsCurrent);
        }
        $left .= '</div>';

        $right = '<div class="ds-row ds-gap-2">';
        if ($user !== null) {
            $right .= self::renderNotificationInbox($user, $csrf, $homeHref, $phpPrefix);
            $uName  = (string) ((isset($user['name']) ? $user['name'] : ''));
            $uEmail = (string) ((isset($user['email']) ? $user['email'] : ''));
            $menuItems = '<div class="ds-account-menu__head">'
                . '<div class="ds-account-menu__name">' . DataStorm::esc($uName) . '</div>'
                . ($uEmail !== '' ? '<div class="ds-account-menu__email">' . DataStorm::esc($uEmail) . '</div>' : '')
                . '</div>'
                . '<div class="ds-dropdown__separator"></div>'
                . '<a class="ds-dropdown__item" href="' . DataStorm::esc($profHref) . '" role="menuitem">'
                . DataStorm::icon('user', ['size' => 'sm']) . '<span>ข้อมูลส่วนตัว</span></a>'
                . '<a class="ds-dropdown__item" href="' . DataStorm::esc($setHref) . '" role="menuitem">'
                . DataStorm::icon('settings', ['size' => 'sm']) . '<span>การตั้งค่า</span></a>'
                . '<div class="ds-dropdown__separator"></div>'
                . '<form method="post" action="' . DataStorm::esc($homeHref) . '" class="ds-account-logout-form">'
                . '<input type="hidden" name="csrf" value="' . DataStorm::esc($csrf) . '">'
                . '<input type="hidden" name="action" value="logout">'
                . '<button class="ds-dropdown__item ds-dropdown__item--danger" type="submit" role="menuitem">'
                . DataStorm::icon('arrow-right', ['size' => 'sm']) . '<span>ออกจากระบบ</span></button>'
                . '</form>';

            $right .= '<div class="ds-dropdown ds-dropdown--right ds-account-dropdown" data-ds="dropdown">'
                . '<button type="button" class="ds-dropdown__trigger ds-account-trigger" aria-haspopup="menu" aria-expanded="false" aria-label="เมนูบัญชีผู้ใช้">'
                . '<span class="ds-avatar ds-account-trigger__avatar" aria-hidden="true">' . DataStorm::esc($initials) . '</span>'
                . '<span class="ds-account-trigger__name">' . DataStorm::esc($uName) . '</span>'
                . DataStorm::icon('chevron-down', ['size' => 'sm', 'class' => 'ds-account-trigger__chev'])
                . '</button>'
                . '<div class="ds-dropdown__menu ds-account-menu" role="menu">' . $menuItems . '</div>'
                . '</div>';
        } else {
            $right .= '<a class="ds-btn ds-btn--ghost ds-btn--sm" href="' . DataStorm::esc($homeHref) . '?auth=login">' . DataStorm::icon('lock', ['size' => 'sm']) . ' เข้าสู่ระบบ</a>'
                . '<a class="ds-btn ds-btn--primary ds-btn--sm" href="' . DataStorm::esc($homeHref) . '?auth=register">' . DataStorm::icon('user', ['size' => 'sm']) . ' สมัครสมาชิก</a>';
        }
        $right .= DataStorm::button('', [
            'variant' => 'ghost', 'size' => 'icon', 'class' => 'ds-theme-toggle ds-btn--sm',
            'icon' => DataStorm::icon('sun', ['class' => 'ds-icon-sun']) . DataStorm::icon('moon', ['class' => 'ds-icon-moon']),
            'attrs' => ['data-ds-toggle' => 'theme', 'aria-label' => 'สลับธีม'],
        ]);
        $right .= '</div>';

        return '<header class="ds-ent-header">' . $left . $right . '</header>';
    }

    /**
     * Render the shared main Sidebar across all 4 authenticated pages.
     * Note: Settings CTA is intentionally visible on BOTH desktop and mobile drawer.
     *
     * @param string $active 'dashboard'|'monthly'|'iframe'|'settings'
     */
    public static function renderMainSidebar(
        $wsCurrent,
        $active,
        $yearBe,
        $month = null,
        $basePrefix = ''
    ) {
        $phpPrefix = $basePrefix === '' ? 'php/' : '';
        $homeHref  = $basePrefix . 'index.php?year=' . $yearBe . ($month !== null ? '&month=' . $month : '');
        $monHref   = $phpPrefix . 'monthly.php?year=' . $yearBe . ($month !== null ? '&month=' . $month : '');
        $ifmHref   = $phpPrefix . 'iframe-maker.php?year=' . $yearBe;
        $guideHref = $phpPrefix . 'guide.php?year=' . $yearBe;
        $fbHref    = $phpPrefix . 'feedback.php?year=' . $yearBe;
        $setHref   = $phpPrefix . 'settings.php?year=' . $yearBe;
        $setStyle  = $active === 'settings' ? ' style="background:var(--ds-surface-2)"' : '';

        $wsItems = '';
        if ($wsCurrent !== null) {
            $wsItems .= '<a class="ds-ent-nav__item' . ($active === 'dashboard' ? ' is-active' : '') . '" href="' . DataStorm::esc($homeHref) . '">'
                . DataStorm::icon('home', ['size' => 'sm']) . ' ภาพรวมสถิติ</a>'
                . '<a class="ds-ent-nav__item' . ($active === 'monthly' ? ' is-active' : '') . '" href="' . DataStorm::esc($monHref) . '">'
                . DataStorm::icon('edit', ['size' => 'sm']) . ' บันทึกสถิติรายเดือน</a>'
                . '<a class="ds-ent-nav__item' . ($active === 'iframe' ? ' is-active' : '') . '" href="' . DataStorm::esc($ifmHref) . '">'
                . DataStorm::icon('link', ['size' => 'sm']) . ' สร้าง iFrame</a>';
        } else {
            $wsItems .= '<a class="ds-ent-nav__item' . ($active === 'dashboard' ? ' is-active' : '') . '" href="' . DataStorm::esc($homeHref) . '">'
                . DataStorm::icon('home', ['size' => 'sm']) . ' หน้าหลัก</a>';
        }

        return '<aside class="ds-ent-sidebar" aria-label="เมนูหลัก">'
            . '<div class="ds-ent-nav__group">'
            . '<span class="ds-ent-nav__label">' . DataStorm::esc((string) ((isset($wsCurrent['name']) ? $wsCurrent['name'] : 'ยังไม่มีพื้นที่ทำงาน'))) . '</span>'
            . $wsItems
            . '<a class="ds-ent-nav__item' . ($active === 'guide' ? ' is-active' : '') . '" href="' . DataStorm::esc($guideHref) . '">'
            . DataStorm::icon('file', ['size' => 'sm']) . ' คู่มือใช้งาน</a>'
            . '<a class="ds-ent-nav__item' . ($active === 'feedback' ? ' is-active' : '') . '" href="' . DataStorm::esc($fbHref) . '">'
            . DataStorm::icon('mail', ['size' => 'sm']) . ' ข้อเสนอแนะ</a>'
            . '</div>'
            . '<a class="ds-ent-import-cta" href="' . DataStorm::esc($setHref) . '"' . $setStyle . '>'
            . '<span class="ds-row ds-gap-2" style="min-width:0">'
            . '<span class="ds-ent-import-cta__icon" aria-hidden="true">' . DataStorm::icon('settings', ['size' => 'sm']) . '</span>'
            . '<span style="min-width:0"><span class="ds-ent-import-cta__title">การตั้งค่า</span></span>'
            . '</span>'
            . DataStorm::icon('arrow-up-right', ['size' => 'sm'])
            . '</a>'
            . '</aside>';
    }

    /** Render the shared minimal Enterprise Footer attributed to jirathx. */
    public static function renderFooter() {
        $year = date('Y');
        return '<footer class="ds-ent-footer">'
            . '<span>DATASTORM ระบบจัดการสถิติ</span>'
            . '<span>&copy; ' . DataStorm::esc($year) . ' พัฒนาโดย <span class="ds-ent-footer__author">jirathx</span></span>'
            . '</footer>';
    }

    /** Render the Create Workspace modal dialog (with optional XLSX/CSV/TSV/ODS/JSON import). */
    public static function renderCreateDialog($csrf, $postUrl = 'index.php') {
        $curY = (int) date('Y') + 543;
        $yearOpts = '';
        foreach ([$curY + 1, $curY, $curY - 1, $curY - 2] as $y) {
            $sel = $y === $curY ? ' selected' : '';
            $yearOpts .= '<option value="' . $y . '"' . $sel . '>พ.ศ. ' . $y . '</option>';
        }

        $body = '<form method="post" action="' . DataStorm::esc($postUrl) . '" enctype="multipart/form-data" class="ds-stack" style="gap:1.15rem">'
            . '<input type="hidden" name="csrf" value="' . DataStorm::esc($csrf) . '">'
            . '<input type="hidden" name="action" value="create_workspace">'
            . '<div class="ds-field">'
            . '<label class="ds-label" for="ws-name">ชื่อพื้นที่ทำงาน</label>'
            . '<input class="ds-input" id="ws-name" name="ws_name" placeholder="เช่น สถิติห้องสมุดสีเขียว, สถิติงบประมาณ" minlength="2" required>'
            . '</div>'
            . '<div class="ds-field">'
            . '<label class="ds-label" for="ws-desc">คำอธิบายสั้น (ไม่บังคับ)</label>'
            . '<input class="ds-input" id="ws-desc" name="ws_desc" placeholder="รายละเอียดของชุดสถิตินี้">'
            . '</div>'
            . '<div style="height:1px;background:color-mix(in srgb,var(--ds-foreground) 8%,transparent);margin:0.15rem 0"></div>'
            . '<div class="ds-field" style="gap:0.6rem">'
            . '<div style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;width:100%">'
            . '<label class="ds-label" for="ws-source-file" style="margin:0">ไฟล์ข้อมูลตั้งต้น <span class="ds-text-muted" style="font-weight:400">(ไม่บังคับ)</span></label>'
            . '<select class="ds-select ds-select--pill" name="ws_year" aria-label="ปี พ.ศ. ของไฟล์ข้อมูล" style="width:auto;min-width:6.75rem;height:2rem;padding-inline:0.85rem 2rem;font-size:var(--ds-text-xs)">' . $yearOpts . '</select>'
            . '</div>'
            . '<label for="ws-source-file" style="display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:0.45rem;padding:1.25rem 1rem;border-radius:var(--ds-radius-lg);background:var(--ds-surface-2);border:1px dashed color-mix(in srgb,var(--ds-foreground) 18%,transparent);cursor:pointer;transition:background-color 150ms ease">'
            . '<span style="display:inline-flex;align-items:center;justify-content:center;width:2.5rem;height:2.5rem;border-radius:var(--ds-radius-full);background:var(--ds-surface-3);color:var(--ds-foreground)">' . DataStorm::icon('upload', ['size' => 'sm']) . '</span>'
            . '<span id="ws-file-label" style="display:block;max-width:100%;font-size:var(--ds-text-sm);font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">คลิกเพื่อเลือกไฟล์ข้อมูล</span>'
            . '<span class="ds-text-xs ds-text-muted">รองรับ .xlsx · .csv · .tsv · .ods · .json</span>'
            . '<input id="ws-source-file" name="ws_source_file" type="file" accept=".xlsx,.csv,.tsv,.ods,.json" style="display:none" onchange="var l=document.getElementById(\'ws-file-label\');if(l)l.textContent=this.files&&this.files[0]?this.files[0].name:\'คลิกเพื่อเลือกไฟล์ข้อมูล\';">'
            . '</label>'
            . '</div>'
            . '<div class="ds-row ds-gap-2" style="justify-content:flex-end;margin-top:0.25rem">'
            . '<button type="button" class="ds-btn ds-btn--ghost ds-btn--sm" data-ds-close>ยกเลิก</button>'
            . '<button type="submit" class="ds-btn ds-btn--primary ds-btn--sm">' . DataStorm::icon('plus', ['size' => 'sm']) . ' สร้างพื้นที่ทำงาน</button>'
            . '</div>'
            . '</form>';

        return DataStorm::dialog('ws-create-dialog', $body, [
            'title' => 'สร้างพื้นที่ทำงานใหม่',
            'desc'  => 'แยกจัดการชุดสถิติอื่น ๆ เพิ่มเติมในระบบ DATASTORM',
        ]);
    }

    private function load() {
        if (!is_file($this->file)) {
            return [];
        }
        $raw = @file_get_contents($this->file);
        $data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : [];
        return is_array($data) ? $data : [];
    }

    private function save(array $list) {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $tmp = $this->file . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        rename($tmp, $this->file);
    }

    public static function resolveDueDateInfo($deadlineDay, $focusMonth, $yearBe, $now = null) {
        $dueMonth    = $focusMonth === 12 ? 1 : $focusMonth + 1;
        $dueYearCe   = ($focusMonth === 12 ? $yearBe + 1 : $yearBe) - 543;
        $daysInMonth = (int) date('t', mktime(0, 0, 0, $dueMonth, 1, $dueYearCe));
        $reqDay      = max(1, min(31, (int) $deadlineDay));
        $actualDay   = min($reqDay, $daysInMonth);
        $dueTs       = mktime(23, 59, 59, $dueMonth, $actualDay, $dueYearCe);
        $nowTs       = ($now !== null) ? (int) $now : time();
        $daysLeft    = (int) floor(($dueTs - $nowTs) / 86400);
        return [
            'due_day'       => $actualDay,
            'requested_day' => $reqDay,
            'days_in_month' => $daysInMonth,
            'clamped'       => $actualDay < $reqDay,
            'due_month'     => $dueMonth,
            'due_year_be'   => $dueYearCe + 543,
            'due_ts'        => $dueTs,
            'days_left'     => $daysLeft,
        ];
    }

    private static function normalizeServiceNameForGroup($name) {
        $s = mb_strtolower(trim((string) $name));
        $s = (string) preg_replace('/\((?:จำนวน)?(?:คน|ครั้ง|เล่ม|ภาพ|เรื่อง|ชิ้น|ชุด|แห่ง|ชั่วโมง|บาท)\)\s*$/u', '', $s);
        $s = (string) preg_replace('/:\s*(?:คน|ครั้ง|เล่ม|ภาพ|เรื่อง|ชิ้น|ชุด|แห่ง)\s*$/u', '', $s);
        $s = (string) preg_replace('/\s+/u', ' ', trim($s));
        return $s;
    }

    public static function nameSimilarityPercent($a, $b) {
        $na = self::normalizeServiceNameForGroup($a);
        $nb = self::normalizeServiceNameForGroup($b);
        if ($na === '' || $nb === '') {
            return 0.0;
        }
        if ($na === $nb) {
            return 100.0;
        }
        $ca = preg_split('//u', $na, -1, PREG_SPLIT_NO_EMPTY);
        $cb = preg_split('//u', $nb, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($ca)) $ca = [];
        if (!is_array($cb)) $cb = [];
        $la = count($ca);
        $lb = count($cb);
        $maxLen = max($la, $lb);
        if ($maxLen === 0) {
            return 100.0;
        }
        $prev = range(0, $lb);
        for ($i = 1; $i <= $la; $i++) {
            $curr = [$i];
            for ($j = 1; $j <= $lb; $j++) {
                $cost = ($ca[$i - 1] === $cb[$j - 1]) ? 0 : 1;
                $curr[$j] = min($curr[$j - 1] + 1, $prev[$j] + 1, $prev[$j - 1] + $cost);
            }
            $prev = $curr;
        }
        return round((1.0 - ($prev[$lb] / $maxLen)) * 100.0, 2);
    }

    private static function commonGroupLabel(array $items) {
        $names = [];
        foreach ($items as $it) {
            $n = trim((string) (isset($it['service']['name']) ? $it['service']['name'] : ''));
            if ($n !== '') {
                $names[] = $n;
            }
        }
        if (!$names) {
            return 'กลุ่มรายการ';
        }
        $first = preg_split('//u', $names[0], -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($first)) $first = [];
        $prefixLen = count($first);
        for ($k = 1; $k < count($names); $k++) {
            $chars = preg_split('//u', $names[$k], -1, PREG_SPLIT_NO_EMPTY);
            if (!is_array($chars)) $chars = [];
            $lim = min($prefixLen, count($chars));
            $m = 0;
            while ($m < $lim && $first[$m] === $chars[$m]) {
                $m++;
            }
            $prefixLen = $m;
        }
        $label = implode('', array_slice($first, 0, $prefixLen));
        $label = trim((string) preg_replace('/[\s:(\-\/]+$/u', '', $label));
        return mb_strlen($label) >= 4 ? $label : self::normalizeServiceNameForGroup($names[0]);
    }

    public static function groupSimilarServices(array $rows, $threshold = 80.0, $consecutiveOnly = false) {
        $n = count($rows);
        $used = [];
        $groups = [];
        for ($i = 0; $i < $n; $i++) {
            if (isset($used[$i])) {
                continue;
            }
            $used[$i] = true;
            $items = [$rows[$i]];
            $baseName = (string) (isset($rows[$i]['service']['name']) ? $rows[$i]['service']['name'] : '');
            for ($j = $i + 1; $j < $n; $j++) {
                if (isset($used[$j])) {
                    continue;
                }
                $candName = (string) (isset($rows[$j]['service']['name']) ? $rows[$j]['service']['name'] : '');
                if (self::nameSimilarityPercent($baseName, $candName) >= (float) $threshold) {
                    $used[$j] = true;
                    $items[] = $rows[$j];
                } elseif ($consecutiveOnly) {
                    break;
                }
            }
            $units = [];
            foreach ($items as $it) {
                $u = trim((string) (isset($it['service']['unit']) ? $it['service']['unit'] : ''));
                if ($u !== '' && !in_array($u, $units, true)) {
                    $units[] = $u;
                }
            }
            $isGroup = count($items) >= 2;
            $groups[] = [
                'label'    => $isGroup ? self::commonGroupLabel($items) : $baseName,
                'is_group' => $isGroup,
                'units'    => $units,
                'items'    => $items,
            ];
        }
        return $groups;
    }

    /* ==================================================================
     * JSON API Auto-Fetch & Path Picker Helpers
     * ================================================================*/

    public static function fetchJsonUrl($url, $method = 'GET', $headersRaw = '', $body = null) {
        $url = trim((string) $url);
        if (!preg_match('#^https?://#i', $url)) {
            return ['ok' => false, 'data' => null, 'raw' => '', 'error' => 'URL ต้องขึ้นต้นด้วย http:// หรือ https://'];
        }
        $method = strtoupper(trim((string) $method)) === 'POST' ? 'POST' : 'GET';
        $hdrList = ['Accept: application/json', 'User-Agent: DATASTORM/1.0'];
        if (trim((string) $headersRaw) !== '') {
            foreach (preg_split('/\r\n|\r|\n/', (string) $headersRaw) as $line) {
                $line = trim($line);
                if ($line !== '' && strpos($line, ':') !== false && !preg_match('/[\r\n]/', $line)) {
                    $hdrList[] = $line;
                }
            }
        }
        if ($method === 'POST' && $body !== null && $body !== '') {
            $hdrList[] = 'Content-Type: application/json';
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => $method,
                'header'        => implode("\r\n", $hdrList),
                'content'       => ($method === 'POST' && $body !== null) ? $body : '',
                'timeout'       => 10,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return ['ok' => false, 'data' => null, 'raw' => '', 'error' => 'ไม่สามารถเชื่อมต่อ API ปลายทางได้'];
        }
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['ok' => false, 'data' => null, 'raw' => $raw, 'error' => 'ผลลัพธ์ไม่ใช่ JSON ที่ถูกต้อง'];
        }
        return ['ok' => true, 'data' => $decoded, 'raw' => $raw, 'error' => ''];
    }

    public static function extractJsonPath($data, $path) {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        $cur = $data;
        foreach (explode('.', $path) as $seg) {
            if (!is_array($cur)) {
                return null;
            }
            if (array_key_exists($seg, $cur)) {
                $cur = $cur[$seg];
            } elseif (ctype_digit($seg) && array_key_exists((int) $seg, $cur)) {
                $cur = $cur[(int) $seg];
            } else {
                return null;
            }
        }
        return is_scalar($cur) ? $cur : null;
    }

    public static function flattenJsonPaths($data, $prefix = '', $limit = 120) {
        $out = [];
        if (!is_array($data)) {
            return $out;
        }
        foreach ($data as $k => $v) {
            if (count($out) >= $limit) {
                break;
            }
            $p = $prefix === '' ? (string) $k : ($prefix . '.' . $k);
            if (is_array($v)) {
                foreach (self::flattenJsonPaths($v, $p, $limit - count($out)) as $sub) {
                    $out[] = $sub;
                }
            } elseif (is_scalar($v) || $v === null) {
                $isNum = is_numeric(str_replace(',', '', (string) $v));
                $out[] = [
                    'path'    => $p,
                    'value'   => $v,
                    'numeric' => $isNum,
                ];
            }
        }
        return $out;
    }

    /* ==================================================================
     * In-App Notification Inbox (replaces external LINE reminders)
     * ================================================================*/

    private static function notificationsFile() {
        return __DIR__ . '/storage/notifications.json';
    }

    private static function loadNotifications() {
        $f = self::notificationsFile();
        if (!is_file($f)) {
            return [];
        }
        $raw = @file_get_contents($f);
        $data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : [];
        return is_array($data) ? $data : [];
    }

    private static function saveNotifications(array $list) {
        $f = self::notificationsFile();
        $dir = dirname($f);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (count($list) > 300) {
            $list = array_slice($list, 0, 300);
        }
        $tmp = $f . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode(array_values($list), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        rename($tmp, $f);
    }

    public static function addNotifications(array $items) {
        if (!$items) {
            return 0;
        }
        $all = self::loadNotifications();
        $now = date('Y-m-d H:i:s');
        $added = 0;
        foreach ($items as $item) {
            $uid = trim((string) (isset($item['user_id']) ? $item['user_id'] : ''));
            $tname = trim((string) (isset($item['target_name']) ? $item['target_name'] : ''));
            if ($uid === '' && $tname === '') {
                continue;
            }
            array_unshift($all, [
                'id'             => 'ntf-' . bin2hex(random_bytes(6)),
                'user_id'        => $uid,
                'target_name'    => $tname,
                'workspace_id'   => (string) (isset($item['workspace_id']) ? $item['workspace_id'] : ''),
                'workspace_name' => (string) (isset($item['workspace_name']) ? $item['workspace_name'] : ''),
                'title'          => (string) (isset($item['title']) ? $item['title'] : 'แจ้งเตือน'),
                'body'           => (string) (isset($item['body']) ? $item['body'] : ''),
                'link'           => (string) (isset($item['link']) ? $item['link'] : ''),
                'sender_name'    => (string) (isset($item['sender_name']) ? $item['sender_name'] : 'ระบบ'),
                'created_at'     => $now,
                'read_at'        => null,
            ]);
            $added++;
        }
        if ($added > 0) {
            self::saveNotifications($all);
        }
        return $added;
    }

    private static function notificationBelongsToUser(array $n, array $user) {
        $uid = (string) (isset($user['id']) ? $user['id'] : '');
        $uname = mb_strtolower(trim((string) (isset($user['name']) ? $user['name'] : '')));
        $nUid = (string) (isset($n['user_id']) ? $n['user_id'] : '');
        $nName = mb_strtolower(trim((string) (isset($n['target_name']) ? $n['target_name'] : '')));
        if ($uid !== '' && $nUid !== '') {
            return $uid === $nUid;
        }
        return $uname !== '' && $nName !== '' && $uname === $nName;
    }

    public static function getNotificationsForUser(array $user, $limit = 20) {
        $all = self::loadNotifications();
        $mine = [];
        $unread = 0;
        foreach ($all as $n) {
            if (!is_array($n) || !self::notificationBelongsToUser($n, $user)) {
                continue;
            }
            if (empty($n['read_at'])) {
                $unread++;
            }
            if (count($mine) < $limit) {
                $mine[] = $n;
            }
        }
        return ['items' => $mine, 'unread' => $unread];
    }

    public static function markNotificationRead($notifId, array $user) {
        $all = self::loadNotifications();
        $changed = false;
        $now = date('Y-m-d H:i:s');
        foreach ($all as &$n) {
            if (is_array($n) && (string) (isset($n['id']) ? $n['id'] : '') === $notifId && self::notificationBelongsToUser($n, $user)) {
                if (empty($n['read_at'])) {
                    $n['read_at'] = $now;
                    $changed = true;
                }
                break;
            }
        }
        unset($n);
        if ($changed) {
            self::saveNotifications($all);
        }
        return $changed;
    }

    public static function markAllNotificationsRead(array $user) {
        $all = self::loadNotifications();
        $count = 0;
        $now = date('Y-m-d H:i:s');
        foreach ($all as &$n) {
            if (is_array($n) && self::notificationBelongsToUser($n, $user) && empty($n['read_at'])) {
                $n['read_at'] = $now;
                $count++;
            }
        }
        unset($n);
        if ($count > 0) {
            self::saveNotifications($all);
        }
        return $count;
    }

    public static function renderNotificationInbox(array $user, $csrf, $homeHref, $phpPrefix) {
        $res = self::getNotificationsForUser($user, 15);
        $items = $res['items'];
        $unread = (int) $res['unread'];
        $curUri = (string) (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : $homeHref);
        if ($curUri === '' || $curUri[0] !== '/') {
            $curUri = $homeHref;
        }
        $curRedirect = ltrim($curUri, '/');
        if ($curRedirect === '') {
            $curRedirect = $homeHref;
        }

        $badge = $unread > 0
            ? '<span class="ds-notif-badge" aria-label="ยังไม่อ่าน ' . $unread . ' รายการ">' . ($unread > 99 ? '99+' : $unread) . '</span>'
            : '';

        $head = '<div class="ds-notif-menu__head">'
            . '<span>กล่องข้อความแจ้งเตือน' . ($unread > 0 ? ' (' . $unread . ')' : '') . '</span>';
        if ($unread > 0) {
            $head .= '<form method="post" action="' . DataStorm::esc($homeHref) . '" style="margin:0">'
                . '<input type="hidden" name="csrf" value="' . DataStorm::esc($csrf) . '">'
                . '<input type="hidden" name="action" value="notif_read_all">'
                . '<input type="hidden" name="next" value="' . DataStorm::esc($curRedirect) . '">'
                . '<button type="submit" class="ds-notif-readall">อ่านทั้งหมดแล้ว</button>'
                . '</form>';
        }
        $head .= '</div>';

        $listHtml = '';
        if (!$items) {
            $listHtml = '<div class="ds-notif-empty">ไม่มีข้อความแจ้งเตือนในขณะนี้</div>';
        } else {
            $listHtml = '<div class="ds-notif-list">';
            foreach ($items as $n) {
                $isUnread = empty($n['read_at']);
                $rawLink = (string) (isset($n['link']) ? $n['link'] : '');
                $linkHref = '';
                if ($rawLink !== '') {
                    $linkHref = str_starts_with($rawLink, 'php/')
                        ? ($phpPrefix . substr($rawLink, 4))
                        : ($homeHref === 'index.php' ? $rawLink : ('../' . $rawLink));
                }
                $listHtml .= '<div class="ds-notif-item' . ($isUnread ? ' ds-notif-item--unread' : '') . '">'
                    . '<div class="ds-notif-item__top">'
                    . '<strong class="ds-notif-item__title">' . DataStorm::esc((string) $n['title']) . '</strong>'
                    . '<span class="ds-notif-item__time">' . DataStorm::esc(substr((string) (isset($n['created_at']) ? $n['created_at'] : ''), 0, 16)) . '</span>'
                    . '</div>'
                    . '<div class="ds-notif-item__body">' . nl2br(DataStorm::esc((string) (isset($n['body']) ? $n['body'] : ''))) . '</div>'
                    . '<div class="ds-notif-item__foot">'
                    . '<span class="ds-notif-item__meta">โดย ' . DataStorm::esc((string) (isset($n['sender_name']) ? $n['sender_name'] : 'ระบบ')) . '</span>'
                    . '<div class="ds-row ds-gap-2">';
                if ($linkHref !== '') {
                    $listHtml .= '<a class="ds-notif-item__link" href="' . DataStorm::esc($linkHref) . '">ไปบันทึกข้อมูล</a>';
                }
                if ($isUnread) {
                    $listHtml .= '<form method="post" action="' . DataStorm::esc($homeHref) . '" style="margin:0">'
                        . '<input type="hidden" name="csrf" value="' . DataStorm::esc($csrf) . '">'
                        . '<input type="hidden" name="action" value="notif_read">'
                        . '<input type="hidden" name="notif_id" value="' . DataStorm::esc((string) $n['id']) . '">'
                        . '<input type="hidden" name="next" value="' . DataStorm::esc($curRedirect) . '">'
                        . '<button type="submit" class="ds-notif-item__mark">อ่านแล้ว</button>'
                        . '</form>';
                }
                $listHtml .= '</div></div></div>';
            }
            $listHtml .= '</div>';
        }

        return '<div class="ds-dropdown ds-dropdown--right ds-notif-dropdown" data-ds="dropdown">'
            . '<button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon ds-dropdown__trigger ds-notif-trigger" aria-haspopup="menu" aria-expanded="false" aria-label="กล่องข้อความแจ้งเตือน">'
            . DataStorm::icon('bell', ['size' => 'sm']) . $badge
            . '</button>'
            . '<div class="ds-dropdown__menu ds-notif-menu" role="menu">' . $head . $listHtml . '</div>'
            . '</div>';
    }
}

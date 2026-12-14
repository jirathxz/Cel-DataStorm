<?php
require_once __DIR__ . '/compat56.php';

/**
 * LIB-DataStorm · XLSX formula layer
 *
 * Reads the formula part of a worksheet (<f> elements, including shared
 * formulas whose text only exists on a master cell) and evaluates the subset
 * of Excel arithmetic needed to fill cells that carry a formula but no cached
 * result. Excel itself always writes the value it computed next to the
 * formula, but workbooks produced by other tools often do not — such cells
 * would otherwise import as blanks (or vanish as "empty" rows).
 *
 * Supported: cell refs (A1, $A$1), ranges (A1:B3), cross-sheet refs
 * (Sheet1!A1, 'ชื่อ ชีต'!A1:B3), numbers (incl. 1E+3), quoted strings,
 * + - * / ^ % & , comparisons (= <> < > <= >=), parentheses and the functions
 * listed in functions(). Anything else is reported as unsupported so the
 * caller keeps the value Excel cached instead of guessing.
 *
 * Usage:
 *   $fx = new XlsxFormulas(fn (string $sheet, int $r, int $c) => $value);
 *   $res = $fx->evaluate("SUM(D3:O3)", 'ประจำปี 2569');  // ['ok' => true, 'value' => 8948.0]
 *   $res = $fx->evaluate("SUM(D3:O3)", ...);             // ['ok' => false, 'error' => '#NAME?']
 *   XlsxFormulas::shift('SUM(D3:O3)', 1, 0);             // 'SUM(D4:O4)'  (shared formula child)
 */

/** Raised for any Excel error value (#VALUE!, #REF!, #CIRC!, ...). */
final class XlsxFormulaError extends RuntimeException
{
}

/**
 * An Excel error kept as a *value* for the length of one argument list, so
 * IFERROR and ISERROR can see it. Anywhere else it is turned back into the
 * exception above: a cell that holds #N/A must not become a number.
 */
final class XlsxErr
{
    public $code;
    public function __construct($code)
    {
        $this->code = $code;
    }
}

final class XlsxFormulas
{
    /** @var callable(string,int,int):mixed sheet name, 0-based row, 0-based col => value */
    private $cell;

    /** @param callable(string,int,int):mixed $cell */
    public function __construct(callable $cell)
    {
        $this->cell = $cell;
    }

    /**
     * Functions this engine evaluates itself. The names are held in step with
     * the browser engine's FUNCS map (src/js/sheet.js); the two lists are
     * compared name for name by php/tests/CsvToMysqlTest.php, so a name added
     * on one side has to be added on the other. An error is thrown for an
     * error *value* (#N/A, #DIV/0!, …): the caller then keeps the value Excel
     * cached rather than importing a number this engine made up.
     */
    private static function functions() {
        return [
            /* ---------------------------------------------------- arithmetic */
            'SUM' => static function (array $args) {
                $sum = 0.0;
                foreach (self::numbers($args) as $n) {
                    $sum += $n;
                }
                return $sum;
            },
            'AVERAGE' => static function (array $args) {
                $n = self::numbers($args);
                if (!$n) {
                    throw new XlsxFormulaError('#DIV/0!');
                }
                return array_sum($n) / count($n);
            },
            'COUNT' => static function (array $args) {
                return count(self::numbers($args));
            },
            'COUNTA' => static function (array $args) {
                $n = 0;
                foreach ($args as $arg) {
                    foreach (self::flatten($arg) as $v) {
                        if ($v !== '' && $v !== null) {
                            $n++;
                        }
                    }
                }
                return $n;
            },
            'MIN' => static function (array $args) {
                $n = self::numbers($args);
                return $n ? min($n) : 0.0;
            },
            'MAX' => static function (array $args) {
                $n = self::numbers($args);
                return $n ? max($n) : 0.0;
            },
            'PRODUCT' => static function (array $args) {
                $n = self::numbers($args);
                return $n ? array_product($n) : 0.0;
            },
            'MEDIAN' => static function (array $args) {
                $n = self::numbers($args);
                sort($n);
                $c = count($n);
                if ($c === 0) {
                    throw new XlsxFormulaError('#NUM!');
                }
                $m = intdiv($c, 2);
                return $c % 2 === 1 ? $n[$m] : ($n[$m - 1] + $n[$m]) / 2;
            },
            'STDEV' => static function (array $args) {
                $n = self::numbers($args);
                $c = count($n);
                if ($c < 2) {
                    throw new XlsxFormulaError('#DIV/0!');
                }
                $mu = array_sum($n) / $c;
                $v = 0.0;
                foreach ($n as $x) {
                    $v += ($x - $mu) ** 2;
                }
                return sqrt($v / ($c - 1));
            },
            'ROUND' => static function (array $args) {
                $d = 10 ** self::toNumber(self::arg($args, 1, 0.0));
                // Excel rounds a half away from zero, which is PHP's own default.
                return round(self::toNumber($args[0]) * $d) / $d;
            },
            'ROUNDUP' => static function (array $args) {
                $d = 10 ** self::toNumber(self::arg($args, 1, 0.0));
                $x = self::toNumber($args[0]);
                return ($x < 0 ? -ceil(abs($x) * $d) : ceil($x * $d)) / $d;
            },
            'ROUNDDOWN' => static function (array $args) {
                $d = 10 ** self::toNumber(self::arg($args, 1, 0.0));
                $x = self::toNumber($args[0]);
                return ($x < 0 ? -floor(abs($x) * $d) : floor($x * $d)) / $d;
            },
            'ABS' => static function (array $args) {
                return abs(self::toNumber($args[0]));
            },
            'SQRT' => static function (array $args) {
                return sqrt(self::toNumber($args[0]));
            },
            'POWER' => static function (array $args) {
                return self::toNumber($args[0]) ** self::toNumber($args[1]);
            },
            'INT' => static function (array $args) {
                return floor(self::toNumber($args[0]));
            },
            'MOD' => static function (array $args) {
                $b = self::toNumber(self::arg($args, 1, 0.0));
                if ($b === 0.0) {
                    throw new XlsxFormulaError('#DIV/0!');
                }
                $a = self::toNumber($args[0]);
                // Excel's MOD takes the sign of the divisor, PHP's % does not.
                return $a - $b * floor($a / $b);
            },
            'SIGN' => static function (array $args) {
                $x = self::toNumber($args[0]);
                return $x < 0 ? -1.0 : ($x > 0 ? 1.0 : 0.0);
            },
            'EXP' => static function (array $args) {
                return exp(self::toNumber($args[0]));
            },
            'LN' => static function (array $args) {
                return log(self::toNumber($args[0]));
            },
            'LOG' => static function (array $args) {
                $x = self::toNumber($args[0]);
                $base = self::arg($args, 1, null);
                return $base === null ? log10($x) : log($x, self::toNumber($base));
            },
            'PI' => static function (array $args) {
                return M_PI;
            },

            /* -------------------------------------------------- logic, text */
            'IF' => static function (array $args) {
                return self::truthy(self::arg($args, 0, false))
                    ? self::arg($args, 1, 0.0)
                    : self::arg($args, 2, false);
            },
            'IFERROR' => static function (array $args) {
                $v = self::arg($args, 0, null);
                return $v instanceof XlsxErr ? self::arg($args, 1, null) : $v;
            },
            'AND' => static function (array $args) {
                foreach ($args as $arg) {
                    foreach (self::flatten($arg) as $v) {
                        if (!self::truthy($v)) {
                            return false;
                        }
                    }
                }
                return true;
            },
            'OR' => static function (array $args) {
                foreach ($args as $arg) {
                    foreach (self::flatten($arg) as $v) {
                        if (self::truthy($v)) {
                            return true;
                        }
                    }
                }
                return false;
            },
            'NOT' => static function (array $args) {
                return !self::truthy(self::arg($args, 0, false));
            },
            'CONCAT' => static function (array $args) {
                $out = '';
                foreach ($args as $arg) {
                    foreach (self::flatten($arg) as $v) {
                        $out .= self::toText($v);
                    }
                }
                return $out;
            },
            'LEN' => static function (array $args) {
                return self::textLength(self::toText($args[0]));
            },
            'UPPER' => static function (array $args) {
                return mb_strtoupper(self::toText($args[0]), 'UTF-8');
            },
            'LOWER' => static function (array $args) {
                return mb_strtolower(self::toText($args[0]), 'UTF-8');
            },
            'TRIM' => static function (array $args) {
                return trim(self::toText($args[0]));
            },
            'LEFT' => static function (array $args) {
                $n = (int) self::toNumber(self::arg($args, 1, 1.0));
                return mb_substr(self::toText($args[0]), 0, max(0, $n), 'UTF-8');
            },
            'RIGHT' => static function (array $args) {
                $s = self::toText($args[0]);
                $n = (int) self::toNumber(self::arg($args, 1, 1.0));
                return $n <= 0 ? '' : mb_substr($s, -$n, null, 'UTF-8');
            },
            'MID' => static function (array $args) {
                $from = (int) self::toNumber($args[1]) - 1;
                $len = (int) self::toNumber($args[2]);
                return $from < 0 || $len < 0 ? '' : mb_substr(self::toText($args[0]), $from, $len, 'UTF-8');
            },
            'SUMIF' => static function (array $args) {
                $range = self::arg($args, 0, null);
                if (!self::isRange($range)) {
                    return 0.0;
                }
                $crit = self::arg($args, 1, '');
                $sum = self::arg($args, 2, null);
                $total = 0.0;
                foreach ($range['rows'] as $r => $row) {
                    foreach ($row as $c => $v) {
                        if (!self::matches($v, $crit)) {
                            continue;
                        }
                        $target = self::isRange($sum) ? ((isset($sum['rows'][$r][$c]) ? $sum['rows'][$r][$c] : null)) : $v;
                        $n = self::numberOrNull($target);
                        if ($n !== null) {
                            $total += $n;
                        }
                    }
                }
                return $total;
            },
            'COUNTIF' => static function (array $args) {
                $range = self::arg($args, 0, null);
                if (!self::isRange($range)) {
                    return 0;
                }
                $crit = self::arg($args, 1, '');
                $n = 0;
                foreach ($range['rows'] as $row) {
                    foreach ($row as $v) {
                        if (self::matches($v, $crit)) {
                            $n++;
                        }
                    }
                }
                return $n;
            },
            'TODAY' => static function (array $args) {
                return gmdate('Y-m-d');
            },
            'NOW' => static function (array $args) {
                return gmdate('Y-m-d H:i:s');
            },

            /* ------------------------------------------------------ lookup */
            'VLOOKUP' => static function (array $args) {
                $table = self::arg($args, 1, null);
                if (!self::isRange($table)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                $rows = $table['rows'];
                $k = (int) self::toNumber(self::arg($args, 2, 0.0));
                if ($k < 1) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                if (!$rows || $k > count($rows[0])) {
                    throw new XlsxFormulaError('#REF!');
                }
                $v = self::arg($args, 0, '');
                $mode = self::arg($args, 3, null);
                $exact = $mode === false
                    || ((is_int($mode) || is_float($mode)) && (float) $mode === 0.0)
                    || ($mode !== null && strtoupper(self::toText($mode)) === 'FALSE');
                if ($exact) {
                    foreach ($rows as $row) {
                        if ($row && self::compare($row[0], $v) === 0) {
                            return (isset($row[$k - 1]) ? $row[$k - 1] : '');
                        }
                    }
                    throw new XlsxFormulaError('#N/A');
                }
                $found = null;
                foreach ($rows as $row) {
                    if (!$row) {
                        continue;
                    }
                    if (self::compare($row[0], $v) > 0) {
                        break;
                    }
                    $found = (isset($row[$k - 1]) ? $row[$k - 1] : '');
                }
                if ($found === null) {
                    throw new XlsxFormulaError('#N/A');
                }
                return $found;
            },
            'INDEX' => static function (array $args) {
                $range = self::arg($args, 0, null);
                if (!self::isRange($range)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                $rows = $range['rows'];
                if (!$rows) {
                    throw new XlsxFormulaError('#REF!');
                }
                $col = self::arg($args, 2, null);
                $r = (int) self::toNumber(self::arg($args, 1, 0.0));
                $c = $col === null ? 0 : (int) self::toNumber($col);
                // One index is enough for a single row or a single column.
                if ($col === null && count($rows) === 1) {
                    $c = $r;
                    $r = 1;
                } elseif ($col === null) {
                    $c = 1;
                }
                if ($r < 1 || $c < 1 || $r > count($rows) || $c > count($rows[$r - 1])) {
                    throw new XlsxFormulaError('#REF!');
                }
                return $rows[$r - 1][$c - 1];
            },
            'MATCH' => static function (array $args) {
                $range = self::arg($args, 1, null);
                if (!self::isRange($range)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                $flat = self::flatten($range);
                $v = self::arg($args, 0, '');
                $type = self::arg($args, 2, null);
                $t = $type === null ? 1 : (int) self::toNumber($type);
                if ($t === 0) {
                    foreach ($flat as $i => $x) {
                        if (self::compare($x, $v) === 0) {
                            return $i + 1;
                        }
                    }
                    throw new XlsxFormulaError('#N/A');
                }
                $best = -1;
                foreach ($flat as $i => $x) {
                    $cmp = self::compare($x, $v);
                    if ($t > 0) {
                        if ($cmp > 0) {
                            break;
                        }
                        $best = $i;
                    } else {
                        if ($cmp < 0) {
                            break;
                        }
                        $best = $i;
                    }
                }
                if ($best < 0) {
                    throw new XlsxFormulaError('#N/A');
                }
                return $best + 1;
            },
            'SUMIFS' => static function (array $args) {
                $sum = self::arg($args, 0, null);
                if (!self::isRange($sum)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                $vals = self::flatten($sum);
                $ok = self::mask(array_slice($args, 1));
                if (count($ok) !== count($vals)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                $total = 0.0;
                foreach ($vals as $i => $v) {
                    if (!$ok[$i]) {
                        continue;
                    }
                    $n = self::numberOrNull($v);
                    if ($n !== null) {
                        $total += $n;
                    }
                }
                return $total;
            },
            'COUNTIFS' => static function (array $args) {
                return count(array_filter(self::mask($args)));
            },
            'AVERAGEIF' => static function (array $args) {
                $range = self::arg($args, 0, null);
                if (!self::isRange($range)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                $crit = self::arg($args, 1, '');
                $avg = self::arg($args, 2, null);
                $sum = 0.0;
                $n = 0;
                foreach ($range['rows'] as $r => $row) {
                    foreach ($row as $c => $v) {
                        if (!self::matches($v, $crit) || !self::isRange($avg)) {
                            continue;
                        }
                        $x = self::numberOrNull((isset($avg['rows'][$r][$c]) ? $avg['rows'][$r][$c] : null));
                        if ($x !== null) {
                            $sum += $x;
                            $n++;
                        }
                    }
                }
                if ($n === 0) {
                    throw new XlsxFormulaError('#DIV/0!');
                }
                return $sum / $n;
            },
            'SUMPRODUCT' => static function (array $args) {
                $cols = [];
                $n = 0;
                foreach ($args as $i => $arg) {
                    $flat = self::flatten($arg);
                    if ($i > 0 && count($flat) !== $n) {
                        throw new XlsxFormulaError('#VALUE!');
                    }
                    $n = count($flat);
                    $cols[] = $flat;
                }
                $total = 0.0;
                for ($j = 0; $j < $n; $j++) {
                    $p = 1.0;
                    foreach ($cols as $col) {
                        $p *= self::toNumber($col[$j]);
                    }
                    $total += $p;
                }
                return $total;
            },
            'RANK' => static function (array $args) {
                $range = self::arg($args, 1, null);
                if (!self::isRange($range)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                $n = self::toNumber($args[0]);
                $order = self::arg($args, 2, null);
                $descend = $order === null || self::toNumber($order) === 0.0;
                $ranked = [];
                $seen = false;
                foreach (self::flatten($range) as $v) {
                    $x = self::numberOrNull($v);
                    if ($x === null) {
                        continue;
                    }
                    $ranked[] = $x;
                    if ($x === $n) {
                        $seen = true;
                    }
                }
                if (!$seen) {
                    throw new XlsxFormulaError('#N/A');
                }
                $better = 0;
                foreach ($ranked as $x) {
                    if ($descend ? $x > $n : $x < $n) {
                        $better++;
                    }
                }
                return $better + 1;
            },
            'LARGE' => static function (array $args) {
                $n = self::rankedList(self::arg($args, 0, null), true);
                $k = (int) self::toNumber($args[1]);
                if ($k < 1 || $k > count($n)) {
                    throw new XlsxFormulaError('#NUM!');
                }
                return $n[$k - 1];
            },
            'SMALL' => static function (array $args) {
                $n = self::rankedList(self::arg($args, 0, null), false);
                $k = (int) self::toNumber($args[1]);
                if ($k < 1 || $k > count($n)) {
                    throw new XlsxFormulaError('#NUM!');
                }
                return $n[$k - 1];
            },
            'CHOOSE' => static function (array $args) {
                $k = (int) self::toNumber($args[0]);
                $branches = array_slice($args, 1);
                if ($k < 1 || $k > count($branches)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                return $branches[$k - 1];
            },

            /* -------------------------------------------- text and numbers */
            'TEXT' => static function (array $args) {
                $c = trim(self::toText(self::arg($args, 1, '')));
                $v = self::arg($args, 0, '');
                if ($v instanceof XlsxErr) {
                    throw new XlsxFormulaError($v->code);
                }
                if ($c === 'yyyy-mm-dd' || $c === 'd/m/yyyy') {
                    $t = self::dateOf($v);
                    if ($t === null) {
                        throw new XlsxFormulaError('#VALUE!');
                    }
                    return $c === 'yyyy-mm-dd'
                        ? gmdate('Y-m-d', $t)
                        : ((int) gmdate('j', $t)) . '/' . ((int) gmdate('n', $t)) . '/' . gmdate('Y', $t);
                }
                if ($c === '#,##0' || $c === '#,##0.00') {
                    $n = self::toNumber($v);
                    // Excel rounds the last digit it prints, so round as a whole
                    // number of cents first: 1234.999 is "1,235.00", not "1,234.00".
                    $cents = $c === '#,##0.00' ? (int) round(abs($n) * 100) : null;
                    $wholeN = $cents === null ? (int) round(abs($n)) : intdiv($cents, 100);
                    $sign = (($cents === null ? $wholeN : $cents) !== 0 && $n < 0) ? '-' : '';
                    $whole = number_format($wholeN, 0, '.', ',');
                    if ($cents === null) {
                        return $sign . $whole;
                    }
                    $rest = $cents % 100;
                    return $sign . $whole . '.' . str_pad((string) $rest, 2, '0', STR_PAD_LEFT);
                }
                if ($c === '0%') {
                    return (string) (int) round(self::toNumber($v) * 100) . '%';
                }
                // A code this engine does not know: the plain value, the way
                // Excel falls back to General.
                return self::toText($v);
            },
            'SUBSTITUTE' => static function (array $args) {
                $s = self::toText($args[0]);
                $find = self::toText($args[1]);
                $put = self::toText($args[2]);
                $which = self::arg($args, 3, null);
                if ($which === null) {
                    return str_replace($find, $put, $s);
                }
                $n = (int) self::toNumber($which);
                if ($n < 1 || $find === '') {
                    return $s;
                }
                $at = 0;
                for ($i = 0; $i < $n; $i++) {
                    $at = mb_strpos($s, $find, $at, 'UTF-8');
                    if ($at === false) {
                        return $s;
                    }
                    if ($i < $n - 1) {
                        $at += self::textLength($find);
                    }
                }
                return mb_substr($s, 0, $at, 'UTF-8') . $put . mb_substr($s, $at + self::textLength($find), null, 'UTF-8');
            },
            'FIND' => static function (array $args) {
                $from = (int) self::toNumber(self::arg($args, 2, 1.0)) - 1;
                $at = mb_strpos(self::toText($args[1]), self::toText($args[0]), max(0, $from), 'UTF-8');
                if ($at === false) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                return $at + 1;
            },
            'SEARCH' => static function (array $args) {
                $from = (int) self::toNumber(self::arg($args, 2, 1.0)) - 1;
                $at = mb_stripos(self::toText($args[1]), self::toText($args[0]), max(0, $from), 'UTF-8');
                if ($at === false) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                return $at + 1;
            },
            'REPT' => static function (array $args) {
                $n = (int) self::toNumber($args[1]);
                if ($n < 0) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                return str_repeat(self::toText($args[0]), $n);
            },
            'VALUE' => static function (array $args) {
                $s = trim(self::toText($args[0]));
                $pct = str_ends_with($s, '%');
                if ($pct) {
                    $s = trim(substr($s, 0, -1));
                }
                $s = str_replace(',', '', $s);
                if ($s === '' || !is_numeric($s)) {
                    throw new XlsxFormulaError('#VALUE!');
                }
                return $pct ? (float) $s / 100 : (float) $s;
            },

            /* ------------------------------------------------- information */
            'ISNUMBER' => static function (array $args) {
                $v = self::arg($args, 0, '');
                if ($v instanceof XlsxErr) {
                    throw new XlsxFormulaError($v->code);
                }
                return $v !== '' && $v !== null && self::numberOrNull($v) !== null;
            },
            'ISBLANK' => static function (array $args) {
                $v = self::arg($args, 0, '');
                if ($v instanceof XlsxErr) {
                    throw new XlsxFormulaError($v->code);
                }
                return $v === '' || $v === null;
            },
            'ISTEXT' => static function (array $args) {
                $v = self::arg($args, 0, '');
                if ($v instanceof XlsxErr) {
                    throw new XlsxFormulaError($v->code);
                }
                return is_string($v) && $v !== '' && self::numberOrNull($v) === null;
            },
            'ISERROR' => static function (array $args) {
                return self::arg($args, 0, null) instanceof XlsxErr;
            },

            /* ------------------------------------------------------- dates */
            'CEILING' => static function (array $args) {
                $s = self::toNumber(self::arg($args, 1, 1.0));
                $n = self::toNumber($args[0]);
                if ($s === 0.0) {
                    return 0.0;
                }
                if ($n > 0 && $s < 0) {
                    throw new XlsxFormulaError('#NUM!');
                }
                return ceil($n / $s) * $s;
            },
            'FLOOR' => static function (array $args) {
                $s = self::toNumber(self::arg($args, 1, 1.0));
                $n = self::toNumber($args[0]);
                if ($s === 0.0) {
                    return 0.0;
                }
                if ($n > 0 && $s < 0) {
                    throw new XlsxFormulaError('#NUM!');
                }
                return floor($n / $s) * $s;
            },
            'TRUNC' => static function (array $args) {
                $d = 10 ** self::toNumber(self::arg($args, 1, 0.0));
                $n = self::toNumber($args[0]) * $d;
                return ($n < 0 ? ceil($n) : floor($n)) / $d;
            },
            'DATE' => static function (array $args) {
                $t = gmmktime(
                    0,
                    0,
                    0,
                    (int) self::toNumber($args[1]),
                    (int) self::toNumber($args[2]),
                    (int) self::toNumber($args[0])
                );
                if ($t === false) {
                    throw new XlsxFormulaError('#NUM!');
                }
                return round($t / 86400 + 25569);
            },
            'YEAR' => static function (array $args) {
                return (int) gmdate('Y', self::dateArg($args));
            },
            'MONTH' => static function (array $args) {
                return (int) gmdate('n', self::dateArg($args));
            },
            'DAY' => static function (array $args) {
                return (int) gmdate('j', self::dateArg($args));
            },
            'EOMONTH' => static function (array $args) {
                $t = self::dateArg($args);
                $m = (int) self::toNumber(self::arg($args, 1, 0.0));
                // Day 0 of the month after the offset is the last day of this one.
                $end = gmmktime(0, 0, 0, (int) gmdate('n', $t) + $m + 1, 0, (int) gmdate('Y', $t));
                return round($end / 86400 + 25569);
            },
            'WEEKDAY' => static function (array $args) {
                $t = self::dateArg($args);
                $type = self::arg($args, 1, null);
                $kind = $type === null ? 1 : (int) self::toNumber($type);
                $sun = (int) gmdate('w', $t);
                return call_user_func(function ($__mv) use ($sun) {
            switch ($__mv) {
                case 1:
                    return $sun + 1;
                case 2: // Sunday = 1 … Saturday = 7
                    return (($sun + 6) % 7) + 1;
                case 3: // Monday = 1 … Sunday = 7
                    return ($sun + 6) % 7;
                default: // Monday = 0 … Sunday = 6
                    throw new XlsxFormulaError('#NUM!');
            }
            return null;
        }, $kind);
            },

            /* the older spellings of names Excel still accepts */
            'AVG' => static function (array $args) {
                $fns = self::functions();
                return call_user_func($fns['AVERAGE'], $args);
            },
            'CONCATENATE' => static function (array $args) {
                $fns = self::functions();
                return call_user_func($fns['CONCAT'], $args);
            },
            'POW' => static function (array $args) {
                $fns = self::functions();
                return call_user_func($fns['POWER'], $args);
            },
            'LOG10' => static function (array $args) {
                return log10(self::toNumber($args[0]));
            },
        ];
    }

    /** True for a range value (the shape an A1:B2 reference evaluates to). */
    private static function isRange($v) {
        return is_array($v) && ((isset($v['__range']) ? $v['__range'] : false)) === true;
    }

    /**
     * One argument of a call, by position. Excel's optional arguments are why
     * this exists: IF(x) with nothing else is legal, and a missing argument is
     * not the same as a zero.
     */
    private static function arg(array $args, $i, $default = null) {
        return array_key_exists($i, $args) ? $args[$i] : $default;
    }

    /** A value as a float, or null when it is not a number at all. */
    private static function numberOrNull($v) {
        if ($v instanceof XlsxErr) {
            throw new XlsxFormulaError($v->code);
        }
        if (is_bool($v)) {
            return $v ? 1.0 : 0.0;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        if (is_array($v)) {
            $flat = self::flatten($v);
            return $flat ? self::numberOrNull($flat[0]) : null;
        }
        if ($v === null || $v === '') {
            return null;
        }
        $s = str_replace([',', ' '], '', (string) $v);
        return $s !== '' && is_numeric($s) ? (float) $s : null;
    }

    /** Excel's truth: numbers are true when they are not zero, "TRUE"/"FALSE" as text. */
    public static function truthy($v) {
        if ($v instanceof XlsxErr) {
            throw new XlsxFormulaError($v->code);
        }
        if (is_bool($v)) {
            return $v;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v !== 0.0;
        }
        if (is_array($v)) {
            $flat = self::flatten($v);
            return $flat ? self::truthy($flat[0]) : false;
        }
        if ($v === null || $v === '') {
            return false;
        }
        $s = strtoupper((string) $v);
        if ($s === 'TRUE') {
            return true;
        }
        if ($s === 'FALSE') {
            return false;
        }
        return is_numeric($s) ? (float) $s !== 0.0 : true;
    }

    /**
     * Excel's own ordering of two values: numbers before text, text compared
     * without case, a blank after both. VLOOKUP, MATCH and RANK need it, or a
     * column of numbers imported as text would rank as text.
     */
    public static function compare($a, $b) {
        $an = self::numberOrNull($a);
        $bn = self::numberOrNull($b);
        if ($an !== null && $bn !== null) {
            return (($an == $bn) ? 0 : (($an < $bn) ? -1 : 1));
        }
        if (($an !== null) !== ($bn !== null)) {
            return $an !== null ? -1 : 1;
        }
        $cmp = strcmp(mb_strtolower(self::toText($a), 'UTF-8'), mb_strtolower(self::toText($b), 'UTF-8'));
        return $cmp === 0 ? 0 : ($cmp < 0 ? -1 : 1);
    }

    /** Excel's criteria: ">10", "<>x", "a", 3. Mirrors the browser engine. */
    public static function matches($value, $criteria) {
        if (is_string($criteria) && preg_match('/^(>=|<=|<>|=|>|<)\s*(.*)$/s', $criteria, $m) === 1) {
            $left = self::numberOrNull($value);
            $right = self::numberOrNull($m[2]);
            if ($left !== null && $right !== null) {
                $cmp = (($left == $right) ? 0 : (($left < $right) ? -1 : 1));
            } else {
                $sc = strcmp(mb_strtolower(self::toText($value), 'UTF-8'), mb_strtolower($m[2], 'UTF-8'));
                $cmp = ($sc === 0 ? 0 : ($sc < 0 ? -1 : 1));
            }
            return call_user_func(function ($__mv) use ($cmp) {
            switch ($__mv) {
                case '>':
                    return $cmp > 0;
                case '<':
                    return $cmp < 0;
                case '>=':
                    return $cmp >= 0;
                case '<=':
                    return $cmp <= 0;
                case '=':
                    return $cmp === 0;
                default: return $cmp !== 0;
            }
            return null;
        }, $m[1]);
        }
        $target = self::numberOrNull($criteria);
        if ($target !== null) {
            $left = self::numberOrNull($value);
            return $left !== null && ((($left == $target) ? 0 : (($left < $target) ? -1 : 1))) === 0;
        }
        if (is_string($criteria) || is_bool($criteria)) {
            return mb_strtolower(self::toText($value), 'UTF-8') === mb_strtolower(self::toText($criteria), 'UTF-8');
        }
        return self::toText($value) === self::toText($criteria);
    }

    /**
     * Which positions match, for SUMIFS/COUNTIFS/AVERAGEIF: every range must be
     * the same size, because a mask that lines up with the wrong row is a wrong
     * answer.
     *
     * @param array<int,mixed> $pairs range, criteria, range, criteria, …
     * @return list<bool>
     */
    private static function mask(array $pairs) {
        if (!$pairs || count($pairs) % 2 !== 0) {
            throw new XlsxFormulaError('#VALUE!');
        }
        $cols = [];
        $n = 0;
        for ($i = 0; $i < count($pairs); $i += 2) {
            if (!self::isRange($pairs[$i])) {
                throw new XlsxFormulaError('#VALUE!');
            }
            $flat = self::flatten($pairs[$i]);
            if ($i > 0 && count($flat) !== $n) {
                throw new XlsxFormulaError('#VALUE!');
            }
            $n = count($flat);
            $cols[] = $flat;
        }
        $ok = [];
        for ($j = 0; $j < $n; $j++) {
            $ok[$j] = true;
            foreach ($cols as $q => $col) {
                if (!self::matches($col[$j], $pairs[$q * 2 + 1])) {
                    $ok[$j] = false;
                    break;
                }
            }
        }
        return $ok;
    }

    /** The numbers of a range, biggest or smallest first, for LARGE/SMALL. */
    private static function rankedList($range, $descending) {
        if (!self::isRange($range)) {
            throw new XlsxFormulaError('#VALUE!');
        }
        $n = self::numbers([$range]);
        sort($n);
        return $descending ? array_reverse($n) : $n;
    }

    /** Characters in a string, not bytes (the Thai headers are multi-byte). */
    private static function textLength($s) {
        return mb_strlen($s, 'UTF-8');
    }

    /** A date argument as a UTC timestamp, or #VALUE! when it is not a date. */
    private static function dateArg(array $args) {
        $t = self::dateOf(self::arg($args, 0, ''));
        if ($t === null) {
            throw new XlsxFormulaError('#VALUE!');
        }
        return $t;
    }

    /**
     * A date as a UTC timestamp: an Excel serial number (25569 = 1/1/1970) or
     * the text a decoded import carries ("2026-12-13", "13/12/2026").
     */
    private static function dateOf($v) {
        if ($v instanceof XlsxErr) {
            throw new XlsxFormulaError($v->code);
        }
        $n = self::numberOrNull($v);
        if ($n !== null) {
            return (int) round(($n - 25569) * 86400);
        }
        if (!is_string($v)) {
            return null;
        }
        $s = trim($v);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m) === 1) {
            return self::utcDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $s, $m) === 1) {
            return self::utcDate((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        return null;
    }

    /** A calendar day as a timestamp; an out-of-range day rolls over, as in JS. */
    private static function utcDate($y, $m, $d) {
        $t = gmmktime(0, 0, 0, $m, $d, $y);
        return $t === false ? null : $t;
    }

    /** Names of the functions this engine evaluates, for the parity check. */
    public static function functionNames() {
        $names = array_keys(self::functions());
        sort($names);
        return $names;
    }

    /**
     * Evaluate a formula body ("SUM(A1:A3)" or "=SUM(A1:A3)").
     *
     * @return array{ok:bool,value?:mixed,error?:string}
     */
    public function evaluate($formula, $baseSheet = '') {
        $formula = trim($formula);
        if ($formula !== '' && $formula[0] === '=') {
            $formula = substr($formula, 1);
        }
        if (trim($formula) === '') {
            return ['ok' => true, 'value' => ''];
        }
        try {
            $tokens = $this->tokenize($formula);
            $parser = new XlsxFormulaParser($tokens, $baseSheet, $this->cell);
            $value = $parser->parse($this->functionMap());
            if ($value instanceof XlsxErr) {
                // An error that survived to the end of the formula is this
                // cell's answer: report it, so the caller keeps Excel's value.
                return ['ok' => false, 'error' => $value->code];
            }
            return ['ok' => true, 'value' => $value];
        } catch (XlsxFormulaError $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (Exception $e) {
            return ['ok' => false, 'error' => '#ERROR!'];
        }
    }

    /** Function names (upper case) used by a formula, plus 'ARRAY'/'' for plain arithmetic. */
    public function functionsUsed($formula) {
        $formula = ltrim(trim($formula), '=');
        try {
            $tokens = $this->tokenize($formula);
        } catch (XlsxFormulaError $e) {
            return ['#PARSE'];
        }
        $used = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]['t'] === 'name' && ((isset($tokens[$i + 1]['t']) ? $tokens[$i + 1]['t'] : '')) === '(') {
                $used[$tokens[$i]['v']] = true;
            }
        }
        return array_keys($used);
    }

    /**
     * References a formula makes to *other* worksheets. A range keeps its
     * corners so the caller can decide how many cells it can afford to carry.
     *
     * @return list<array{sheet:string,a:string,b:string|null}>
     */
    public function sheetRefs($formula) {
        $formula = ltrim(trim($formula), '=');
        try {
            $tokens = $this->tokenize($formula);
        } catch (XlsxFormulaError $e) {
            return [];
        }
        $out = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (((isset($tokens[$i]['t']) ? $tokens[$i]['t'] : '')) !== 'ref' || ((isset($tokens[$i]['sheet']) ? $tokens[$i]['sheet'] : null)) === null) {
                continue;
            }
            // Excel writes the sheet once, so a range's second ref carries none.
            $sheet = (string) $tokens[$i]['sheet'];
            $a = (string) $tokens[$i]['ref'];
            $b = null;
            if (((isset($tokens[$i + 1]['t']) ? $tokens[$i + 1]['t'] : '')) === ':' && ((isset($tokens[$i + 2]['t']) ? $tokens[$i + 2]['t'] : '')) === 'ref') {
                $b = (string) $tokens[$i + 2]['ref'];
                $i += 2;
            }
            $out[] = ['sheet' => $sheet, 'a' => $a, 'b' => $b];
        }
        return $out;
    }

    /** True when every function in the formula is one this engine can evaluate. */
    public function supported($formula) {
        $funcs = $this->functions();
        foreach ($this->functionsUsed($formula) as $name) {
            if (!isset($funcs[$name])) {
                return false;
            }
        }
        return true;
    }

    /** @return array<string,callable> */
    private function functionMap() {
        return self::functions();
    }

    /** Names of the functions this engine evaluates, for reporting. */
    public static function supportedFunctions() {
        return self::functions();
    }

    /* ------------------------------------------------------- shared formulas */

    /**
     * Re-target a shared formula for another cell: relative refs shift, refs
     * marked with $ stay put. Returns '#REF!' when the shift leaves the sheet.
     */
    public static function shift($formula, $rowDelta, $colDelta) {
        if ($rowDelta === 0 && $colDelta === 0) {
            return $formula;
        }
        $out = '';
        $i = 0;
        $n = strlen($formula);
        while ($i < $n) {
            $ch = $formula[$i];

            // String literals pass through untouched.
            if ($ch === '"') {
                $j = $i + 1;
                while ($j < $n) {
                    if ($formula[$j] === '"') {
                        if (((isset($formula[$j + 1]) ? $formula[$j + 1] : '')) === '"') {
                            $j += 2;
                            continue;
                        }
                        $j++;
                        break;
                    }
                    $j++;
                }
                $out .= substr($formula, $i, $j - $i);
                $i = $j;
                continue;
            }

            // Optional sheet prefix: 'Quoted name'! or Name!
            $prefix = '';
            $j = $i;
            if ($ch === "'") {
                $end = strpos($formula, "'", $i + 1);
                $bang = ($end !== false && ((isset($formula[$end + 1]) ? $formula[$end + 1] : '')) === '!') ? $end + 1 : -1;
                if ($bang === -1) {
                    $out .= $ch;
                    $i++;
                    continue;
                }
                $prefix = substr($formula, $i, $bang - $i + 1);
                $j = $bang + 1;
            } elseif (preg_match('/^[A-Za-z_\x{0E00}-\x{0E7F}][A-Za-z0-9_.\x{0E00}-\x{0E7F}]*!/u', substr($formula, $i), $m) === 1) {
                $prefix = $m[0];
                $j = $i + strlen($m[0]);
            }

            if (preg_match('/^(\$?)([A-Za-z]{1,3})(\$?)([0-9]{1,7})/', substr($formula, $j), $m) === 1) {
                $row = (int) $m[4] + ($m[3] === '' ? $rowDelta : 0);
                $col = self::colIndex($m[2]) + ($m[1] === '' ? $colDelta : 0);
                if ($row < 1 || $col < 0) {
                    return '#REF!';
                }
                $out .= $prefix . $m[1] . self::colName($col) . $m[3] . $row;
                $i = $j + strlen($m[0]);
                continue;
            }

            $out .= $ch;
            $i++;
        }
        return $out;
    }

    /* ------------------------------------------------------------ references */

    public static function colIndex($letters) {
        $letters = strtoupper($letters);
        $c = 0;
        for ($i = 0, $n = strlen($letters); $i < $n; $i++) {
            $c = $c * 26 + (ord($letters[$i]) - 64);
        }
        return $c - 1;
    }

    public static function colName($index) {
        $s = '';
        $c = $index + 1;
        while ($c > 0) {
            $m = ($c - 1) % 26;
            $s = chr(65 + $m) . $s;
            $c = intdiv($c - 1, 26);
        }
        return $s;
    }

    /* --------------------------------------------------------------- lexing */

    /** @return array<int,array<string,mixed>> */
    private function tokenize($src) {
        $tokens = [];
        $i = 0;
        $n = strlen($src);
        while ($i < $n) {
            $ch = $src[$i];
            if ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r") {
                $i++;
                continue;
            }
            if ($ch === '"') {
                $s = '';
                $i++;
                while ($i < $n) {
                    if ($src[$i] === '"') {
                        if (((isset($src[$i + 1]) ? $src[$i + 1] : '')) === '"') {
                            $s .= '"';
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $s .= $src[$i++];
                }
                $tokens[] = ['t' => 'str', 'v' => $s];
                continue;
            }
            if (ctype_digit($ch) || ($ch === '.' && ctype_digit((isset($src[$i + 1]) ? $src[$i + 1] : '')))) {
                preg_match('/^[0-9]*\.?[0-9]+(?:[eE][+-]?[0-9]+)?/', substr($src, $i), $m);
                $tokens[] = ['t' => 'num', 'v' => (float) $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            // sheet-qualified reference: 'Quoted sheet'!A1 or Sheet!A1
            if ($ch === "'") {
                $end = strpos($src, "'", $i + 1);
                if ($end !== false && ((isset($src[$end + 1]) ? $src[$end + 1] : '')) === '!') {
                    $sheet = substr($src, $i + 1, $end - $i - 1);
                    $i = $end + 2;
                    list($token, $i) = $this->readRef($src, $i, $sheet);
                    $tokens[] = $token;
                    continue;
                }
                throw new XlsxFormulaError('#ERROR!');
            }
            // A cell reference, absolute markers ($A$1) included. The lookahead
            // keeps names such as LOG10( from being read as the cell LOG10.
            if (preg_match('/^\$?([A-Za-z]{1,3})\$?([0-9]{1,7})(?![A-Za-z0-9_(])/', substr($src, $i), $m) === 1) {
                $tokens[] = ['t' => 'ref', 'sheet' => null, 'ref' => strtoupper($m[1] . $m[2])];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/^[A-Za-z_\x{0E00}-\x{0E7F}][A-Za-z0-9_.\x{0E00}-\x{0E7F}]*/u', substr($src, $i), $m) === 1) {
                $name = $m[0];
                $after = $i + strlen($name);
                if (((isset($src[$after]) ? $src[$after] : '')) === '!' ) {
                    list($token, $i) = $this->readRef($src, $after + 1, $name);
                    $tokens[] = $token;
                    continue;
                }
                if (preg_match('/^[A-Za-z]{1,3}[0-9]{1,7}$/', $name) === 1) {
                    $tokens[] = ['t' => 'ref', 'sheet' => null, 'ref' => strtoupper($name)];
                } else {
                    $tokens[] = ['t' => 'name', 'v' => strtoupper($name)];
                }
                $i = $after;
                continue;
            }
            if (strpos('+-*/^%(),&:', $ch) !== false) {
                $tokens[] = ['t' => $ch];
                $i++;
                continue;
            }
            if ($ch === '<' || $ch === '>') {
                if (((isset($src[$i + 1]) ? $src[$i + 1] : '')) === '=') {
                    $tokens[] = ['t' => $ch . '='];
                    $i += 2;
                    continue;
                }
                if ($ch === '<' && ((isset($src[$i + 1]) ? $src[$i + 1] : '')) === '>') {
                    $tokens[] = ['t' => '<>'];
                    $i += 2;
                    continue;
                }
                $tokens[] = ['t' => $ch];
                $i++;
                continue;
            }
            if ($ch === '=') {
                $tokens[] = ['t' => '='];
                $i++;
                continue;
            }
            throw new XlsxFormulaError('#ERROR!');
        }
        return $tokens;
    }

    /**
     * Read a cell reference (optionally sheet-qualified) starting at $i.
     *
     * @return array{0:array<string,mixed>,1:int} token and the position after it
     */
    private function readRef($src, $i, $sheet) {
        if (preg_match('/^\$?([A-Za-z]{1,3})\$?([0-9]{1,7})/', substr($src, $i), $m) !== 1) {
            throw new XlsxFormulaError('#REF!');
        }
        return [['t' => 'ref', 'sheet' => $sheet, 'ref' => strtoupper($m[1] . $m[2])], $i + strlen($m[0])];
    }

    /* ------------------------------------------------------------- coercion */

    /** Flatten ranges/arrays into a flat list of values. */
    public static function flatten($value) {
        if ($value instanceof XlsxErr) {
            // An error inside a range spreads, exactly as it does in Excel:
            // a SUM that quietly skipped a #REF! cell would be a wrong total.
            throw new XlsxFormulaError($value->code);
        }
        if (is_array($value) && ((isset($value['__range']) ? $value['__range'] : false)) === true) {
            $out = [];
            foreach ($value['rows'] as $row) {
                foreach ($row as $v) {
                    $out[] = $v;
                }
            }
            return $out;
        }
        if (is_array($value)) {
            $out = [];
            foreach ($value as $v) {
                foreach (self::flatten($v) as $x) {
                    $out[] = $x;
                }
            }
            return $out;
        }
        return [$value];
    }

    /** Numeric values of the arguments, the way SUM ignores text and blanks. */
    public static function numbers(array $args) {
        $out = [];
        foreach ($args as $arg) {
            foreach (self::flatten($arg) as $v) {
                if (is_bool($v)) {
                    $out[] = $v ? 1.0 : 0.0;
                    continue;
                }
                if ($v === '' || $v === null) {
                    continue;
                }
                if (is_int($v) || is_float($v)) {
                    $out[] = (float) $v;
                    continue;
                }
                $s = str_replace([',', ' '], '', (string) $v);
                if ($s !== '' && is_numeric($s)) {
                    $out[] = (float) $s;
                }
            }
        }
        return $out;
    }

    public static function toNumber($v) {
        if ($v instanceof XlsxErr) {
            throw new XlsxFormulaError($v->code);
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        if (is_bool($v)) {
            return $v ? 1.0 : 0.0;
        }
        if (is_array($v)) {
            $flat = self::flatten($v);
            return $flat ? self::toNumber($flat[0]) : 0.0;
        }
        if ($v === null || $v === '') {
            return 0.0;
        }
        $s = str_replace([',', ' '], '', (string) $v);
        if ($s === '' || !is_numeric($s)) {
            throw new XlsxFormulaError('#VALUE!');
        }
        return (float) $s;
    }

    public static function toText($v) {
        if ($v instanceof XlsxErr) {
            throw new XlsxFormulaError($v->code);
        }
        if ($v === null) {
            return '';
        }
        if (is_bool($v)) {
            return $v ? 'TRUE' : 'FALSE';
        }
        if (is_array($v)) {
            $flat = self::flatten($v);
            return $flat ? self::toText($flat[0]) : '';
        }
        if (is_float($v) && floor($v) === $v && abs($v) < 1.0e15) {
            return (string) (int) $v;
        }
        return (string) $v;
    }
}

/**
 * Recursive-descent evaluator for one formula. Mirrors the operator
 * precedence of the browser engine in src/js/sheet.js so both sides agree.
 */
final class XlsxFormulaParser
{
    /** @var array<int,array<string,mixed>> */
    private $tokens;
    private $sheet;
    private $cell;
    private $pos = 0;
    private $funcs = [];

    /**
     * @param array<int,array<string,mixed>> $tokens
     * @param callable(string,int,int):mixed $cell
     */
    public function __construct(array $tokens, $sheet, callable $cell)
    {
        $this->tokens = $tokens;
        $this->sheet = $sheet;
        $this->cell = $cell;
    }

    /** @param array<string,callable> $funcs */
    public function parse(array $funcs) {
        $this->funcs = $funcs;
        $value = $this->expr();
        if ($this->pos < count($this->tokens)) {
            throw new XlsxFormulaError('#ERROR!');
        }
        // Ranges only make sense as function arguments; Excel shows the first cell.
        if (is_array($value) && ((isset($value['__range']) ? $value['__range'] : false)) === true) {
            $flat = XlsxFormulas::flatten($value);
            return $flat ? $flat[0] : '';
        }
        return $value;
    }

    private function peek() {
        return (isset($this->tokens[$this->pos]) ? $this->tokens[$this->pos] : null);
    }

    private function next() {
        $i = $this->pos++;
        return isset($this->tokens[$i]) ? $this->tokens[$i] : null;
    }

    private function type() {
        $p = $this->peek();
        return isset($p['t']) ? $p['t'] : '';
    }

    private function expect($t) {
        if ($this->type() !== $t) {
            throw new XlsxFormulaError('#ERROR!');
        }
        $this->pos++;
    }

    private function expr() {
        return $this->comparison();
    }

    private function comparison() {
        $left = $this->concat();
        while (in_array($this->type(), ['=', '<>', '<', '>', '<=', '>='], true)) {
            $op = $this->next()['t'];
            $right = $this->concat();
            $l = $this->comparable($left);
            $r = $this->comparable($right);
            if (is_numeric($l) && is_numeric($r)) {
                $cmp = (($l == $r) ? 0 : (($l < $r) ? -1 : 1));
            } else {
                $sc = strcmp(XlsxFormulas::toText($l), XlsxFormulas::toText($r));
                $cmp = ($sc === 0 ? 0 : ($sc < 0 ? -1 : 1));
            }
            $left = call_user_func(function ($__mv) use ($cmp) {
            switch ($__mv) {
                case '=':
                    return $cmp === 0;
                case '<>':
                    return $cmp !== 0;
                case '<':
                    return $cmp < 0;
                case '>':
                    return $cmp > 0;
                case '<=':
                    return $cmp <= 0;
                default: return $cmp >= 0;
            }
            return null;
        }, $op);
        }
        return $left;
    }

    private function comparable($v) {
        if (is_array($v)) {
            $flat = XlsxFormulas::flatten($v);
            return $flat ? $this->comparable($flat[0]) : '';
        }
        if (is_bool($v)) {
            return $v ? 1 : 0;
        }
        if (is_string($v) && $v !== '' && is_numeric(trim($v))) {
            return (float) trim($v);
        }
        return $v;
    }

    private function concat() {
        $left = $this->additive();
        while ($this->type() === '&') {
            $this->next();
            $left = XlsxFormulas::toText($left) . XlsxFormulas::toText($this->additive());
        }
        return $left;
    }

    private function additive() {
        $left = $this->multiplicative();
        while ($this->type() === '+' || $this->type() === '-') {
            $op = $this->next()['t'];
            $right = $this->multiplicative();
            $left = $op === '+'
                ? XlsxFormulas::toNumber($left) + XlsxFormulas::toNumber($right)
                : XlsxFormulas::toNumber($left) - XlsxFormulas::toNumber($right);
        }
        return $left;
    }

    private function multiplicative() {
        $left = $this->unary();
        while ($this->type() === '*' || $this->type() === '/') {
            $op = $this->next()['t'];
            $right = $this->unary();
            if ($op === '*') {
                $left = XlsxFormulas::toNumber($left) * XlsxFormulas::toNumber($right);
            } else {
                $divisor = XlsxFormulas::toNumber($right);
                if ($divisor === 0.0) {
                    throw new XlsxFormulaError('#DIV/0!');
                }
                $left = XlsxFormulas::toNumber($left) / $divisor;
            }
        }
        return $left;
    }

    private function unary() {
        if ($this->type() === '-') {
            $this->next();
            return -XlsxFormulas::toNumber($this->unary());
        }
        if ($this->type() === '+') {
            $this->next();
            return XlsxFormulas::toNumber($this->unary());
        }
        return $this->power();
    }

    private function power() {
        $left = $this->postfix();
        if ($this->type() === '^') {
            $this->next();
            return XlsxFormulas::toNumber($left) ** XlsxFormulas::toNumber($this->unary());
        }
        return $left;
    }

    private function postfix() {
        $v = $this->primary();
        while ($this->type() === '%') {
            $this->next();
            $v = XlsxFormulas::toNumber($v) / 100;
        }
        return $v;
    }

    private function primary() {
        $tk = $this->peek();
        if ($tk === null) {
            throw new XlsxFormulaError('#ERROR!');
        }
        switch ($tk['t']) {
            case 'num':
            case 'str':
                $this->next();
                return $tk['v'];
            case '(':
                $this->next();
                $v = $this->expr();
                $this->expect(')');
                return $v;
            case 'ref':
                $this->next();
                $sheet = (isset($tk['sheet']) ? $tk['sheet'] : $this->sheet);
                $rc = self::refToRC($tk['ref']);
                if ($this->type() === ':') {
                    $this->next();
                    $end = $this->peek();
                    if ($end === null || $end['t'] !== 'ref') {
                        throw new XlsxFormulaError('#REF!');
                    }
                    $this->next();
                    $rc2 = self::refToRC($end['ref']);
                    $sheet2 = (isset($end['sheet']) ? $end['sheet'] : $sheet);
                    if (strcasecmp($sheet2, (string) $sheet) !== 0) {
                        throw new XlsxFormulaError('#REF!');
                    }
                    return $this->range($sheet, $rc, $rc2);
                }
                if ($sheet === null || $sheet === '') {
                    throw new XlsxFormulaError('#REF!');
                }
                return $this->value($sheet, $rc[0], $rc[1]);
            case 'name':
                $this->next();
                if ($this->type() === '(') {
                    $this->next();
                    $args = [];
                    if ($this->type() !== ')') {
                        $args[] = $this->argument();
                        while ($this->type() === ',') {
                            $this->next();
                            if ($this->type() === ')') {
                                break;
                            }
                            $args[] = $this->argument();
                        }
                    }
                    $this->expect(')');
                    $fn = (isset($this->funcs[$tk['v']]) ? $this->funcs[$tk['v']] : null);
                    if ($fn === null) {
                        throw new XlsxFormulaError('#NAME?');
                    }
                    return $fn($args);
                }
                return call_user_func(function ($__mv) {
            switch ($__mv) {
                case 'TRUE':
                    return true;
                case 'FALSE':
                    return false;
                default: throw new XlsxFormulaError('#NAME?');
            }
            return null;
        }, $tk['v']);
        }
        throw new XlsxFormulaError('#ERROR!');
    }

    /**
     * An argument of a call. An Excel error is caught here and handed over as a
     * value, so IFERROR and ISERROR get to decide about it; anything else the
     * evaluator throws is a real failure and keeps going up.
     */
    private function argument() {
        try {
            return $this->expr();
        } catch (XlsxFormulaError $e) {
            return new XlsxErr($e->getMessage());
        }
    }

    /** @return array{0:int,1:int} */
    private static function refToRC($ref) {
        if (preg_match('/^([A-Z]{1,3})([0-9]{1,7})$/', strtoupper($ref), $m) !== 1) {
            throw new XlsxFormulaError('#REF!');
        }
        return [(int) $m[2] - 1, XlsxFormulas::colIndex($m[1])];
    }

    /** @param array{0:int,1:int} $a @param array{0:int,1:int} $b */
    private function range($sheet, array $a, array $b) {
        $r0 = min($a[0], $b[0]);
        $r1 = max($a[0], $b[0]);
        $c0 = min($a[1], $b[1]);
        $c1 = max($a[1], $b[1]);
        // A runaway range would mean a broken formula; keep it bounded instead
        // of allocating the whole sheet.
        if (($r1 - $r0 + 1) * ($c1 - $c0 + 1) > 200000) {
            throw new XlsxFormulaError('#REF!');
        }
        $rows = [];
        for ($r = $r0; $r <= $r1; $r++) {
            $row = [];
            for ($c = $c0; $c <= $c1; $c++) {
                $row[] = $this->value($sheet, $r, $c);
            }
            $rows[] = $row;
        }
        return ['__range' => true, 'rows' => $rows];
    }

    private function value($sheet, $row, $col) {
        return call_user_func($this->cell, $sheet, $row, $col);
    }
}

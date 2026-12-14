<?php
/**
 * DATASTORM · Pure-PHP Excel (.xlsx) Exporter with Real Formulas (zero dependencies)
 *
 * Uses ZipArchive to generate a valid OOXML (.xlsx) workbook with:
 * - Sheet 1: สถิติ 12 เดือน (real =SUM / =AVERAGE Excel formulas + row formula translations)
 * - Sheet 2: เทียบข้ามปี YoY & KPI (current year vs previous year + % change + KPI target)
 */
require_once __DIR__ . '/compat56.php';

final class XlsxExporter
{
    public static function buildWorkbook(array $ws, $yearBe, array $curRows, array $prevRows, array $targets) {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive extension is required for .xlsx export');
        }

        // Sheet 1: 12-Month Matrix
        $s1Rows = [];
        $header1 = ['ลำดับ', 'รายการสถิติการให้บริการ', 'หน่วยนับ', 'ผู้รับผิดชอบ'];
        foreach (StatsService::MONTHS as $mName) {
            $header1[] = $mName;
        }
        $header1[] = 'รวมทั้งปี';
        $header1[] = 'เฉลี่ย/เดือน';
        $s1Rows[] = $header1;

        $baseExcelRows = [];
        foreach ($curRows as $idx => $r) {
            $excelRow = $idx + 2; // 1-based header is row 1
            $s = $r['service'];
            $isFormula = !empty($r['is_formula']);
            if (!$isFormula) {
                $baseExcelRows[] = $excelRow;
            }
            $row = [$idx + 1, (string) $s['name'], (string) $s['unit'], (string) ($s['owner_name'] ?: '')];
            for ($m = 1; $m <= 12; $m++) {
                // Columns E..P correspond to months 1..12
                $v = (isset($r['months'][$m]) ? $r['months'][$m] : null);
                $row[] = $v !== null ? (float) $v : '';
            }
            // Q = SUM(E{r}:P{r}), R = AVERAGE(E{r}:P{r})
            $row[] = ['formula' => "SUM(E{$excelRow}:P{$excelRow})", 'val' => (float) ((isset($r['total']) ? $r['total'] : 0))];
            $row[] = ['formula' => "AVERAGE(E{$excelRow}:P{$excelRow})", 'val' => (float) ((isset($r['avg']) ? $r['avg'] : 0))];
            $s1Rows[] = $row;
        }

        // Footer sum row (sums only base input rows to avoid double-counting)
        $foot = ['', 'รวมทั้งหมด (ไม่นับซ้ำแถวสูตร)', '', ''];
        for ($c = 0; $c < 13; $c++) {
            $colLetter = self::colName(4 + $c); // E..Q
            if (!empty($baseExcelRows)) {
                $refs = array_map(static function ($rn) use ($colLetter) { return "{$colLetter}{$rn}"; }, $baseExcelRows);
                $foot[] = ['formula' => 'SUM(' . implode(',', $refs) . ')', 'val' => 0];
            } else {
                $foot[] = 0;
            }
        }
        $foot[] = '';
        $s1Rows[] = $foot;

        // Sheet 2: YoY & KPI Comparison
        $prevById = [];
        foreach ($prevRows as $pr) {
            $prevById[(int) $pr['service']['id']] = (float) ((isset($pr['total']) ? $pr['total'] : 0));
        }
        $s2Rows = [];
        $s2Rows[] = ['ลำดับ', 'รายการสถิติ', 'หน่วย', 'ปี ' . ($yearBe - 1), 'ปี ' . $yearBe, 'ส่วนต่าง YoY', 'เปลี่ยนแปลง %', 'เป้าหมาย KPI ปี ' . $yearBe, 'บรรลุเป้า %'];
        foreach ($curRows as $idx => $r) {
            $er = $idx + 2;
            $sid = (int) $r['service']['id'];
            $curT = (float) ((isset($r['total']) ? $r['total'] : 0));
            $prvT = (isset($prevById[$sid]) ? $prevById[$sid] : 0.0);
            $tgt  = (isset($targets[$sid]) ? $targets[$sid] : 0.0);
            $diff = $curT - $prvT;
            $pct  = $prvT > 0 ? round(($diff / $prvT) * 100, 2) : 0.0;
            $kpiPct = $tgt > 0 ? round(($curT / $tgt) * 100, 2) : 0.0;
            $s2Rows[] = [
                $idx + 1,
                (string) $r['service']['name'],
                (string) $r['service']['unit'],
                $prvT,
                $curT,
                ['formula' => "E{$er}-D{$er}", 'val' => $diff],
                ['formula' => "IF(D{$er}>0,(E{$er}-D{$er})/D{$er}*100,0)", 'val' => $pct],
                $tgt > 0 ? $tgt : '',
                $tgt > 0 ? ['formula' => "IF(H{$er}>0,E{$er}/H{$er}*100,0)", 'val' => $kpiPct] : '',
            ];
        }

        $tmpZip = tempnam(sys_get_temp_dir(), 'ds_xlsx_');
        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Cannot create .xlsx archive');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
        $zip->addFromString('_rels/.rels', self::relsXml());
        $zip->addFromString('xl/workbook.xml', self::workbookXml(['สถิติ 12 เดือน', 'เทียบข้ามปี YoY & KPI']));
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml(2));
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheetXml($s1Rows));
        $zip->addFromString('xl/worksheets/sheet2.xml', self::sheetXml($s2Rows));
        $zip->close();

        $bytes = (string) file_get_contents($tmpZip);
        @unlink($tmpZip);
        return $bytes;
    }

    private static function colName($idx) {
        $name = '';
        $n = $idx + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $name = chr(65 + $rem) . $name;
            $n = intdiv($n - 1, 26);
        }
        return $name;
    }

    private static function esc($s) {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function sheetXml(array $rows) {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $rIdx => $row) {
            $rNum = $rIdx + 1;
            $xml .= '<row r="' . $rNum . '">';
            $style = $rIdx === 0 ? ' s="1"' : '';
            foreach ($row as $cIdx => $cell) {
                $ref = self::colName($cIdx) . $rNum;
                if (is_array($cell) && isset($cell['formula'])) {
                    $xml .= '<c r="' . $ref . '"' . $style . '><f>' . self::esc((string) $cell['formula']) . '</f><v>' . (float) $cell['val'] . '</v></c>';
                } elseif (is_int($cell) || is_float($cell)) {
                    $xml .= '<c r="' . $ref . '"' . $style . '><v>' . $cell . '</v></c>';
                } elseif ((string) $cell !== '') {
                    $xml .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t>' . self::esc((string) $cell) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        return $xml;
    }

    private static function contentTypesXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';
    }

    private static function relsXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(array $names) {
        $sheets = '';
        foreach ($names as $i => $n) {
            $sid = $i + 1;
            $sheets .= '<sheet name="' . self::esc($n) . '" sheetId="' . $sid . '" r:id="rId' . $sid . '"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheets . '</sheets></workbook>';
    }

    private static function workbookRelsXml($count) {
        $rels = '';
        for ($i = 1; $i <= $count; $i++) {
            $rels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $rels .= '<Relationship Id="rId' . ($count + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';
    }

    private static function stylesXml() {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            . '</styleSheet>';
    }
}

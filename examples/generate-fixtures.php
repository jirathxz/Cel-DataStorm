<?php
/**
 * Generate binary spreadsheet fixtures for the test suite / examples:
 *   examples/people.xlsx     single sheet, dates + booleans
 *   examples/stats.xlsx      two sheets, merged headers, style-only rows
 *   examples/formulas.xlsx   two sheets, SUM / shared / cross-sheet formulas
 *   examples/people.ods      ods equivalent of people.xlsx
 *
 * Run: php examples/generate-fixtures.php
 */
declare(strict_types=1);

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "PHP zip extension is required.\n");
    exit(1);
}

$dir = __DIR__;
$epoch = new DateTime('1899-12-30');
$serial = static fn (string $date): int => (int) $epoch->diff(new DateTime($date))->days;

$headers = ['Name', 'Age', 'Joined', 'Active'];
$people = [
    ['Ada Lovelace', 36, '2024-01-15', true],
    ['Alan Turing', 41, '2023-06-22', false],
];
$shared = array_merge($headers, array_map(static fn ($p) => $p[0], $people));

/* ------------------------------------------------------------------ xlsx */
$esc = static fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

$sharedXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($shared) . '" uniqueCount="' . count($shared) . '">';
foreach ($shared as $s) {
    $sharedXml .= '<si><t>' . $esc($s) . '</t></si>';
}
$sharedXml .= '</sst>';

$rowsXml = '';
// header row
$rowsXml .= '<row r="1">';
foreach ($shared as $i => $h) {
    if ($i < count($headers)) {
        $col = chr(65 + $i);
        $rowsXml .= '<c r="' . $col . '1" t="s"><v>' . $i . '</v></c>';
    }
}
$rowsXml .= '</row>';
// data rows
foreach ($people as $r => $p) {
    $rowNo = $r + 2;
    $si = count($headers) + $r;
    $rowsXml .= '<row r="' . $rowNo . '">';
    $rowsXml .= '<c r="A' . $rowNo . '" t="s"><v>' . $si . '</v></c>';
    $rowsXml .= '<c r="B' . $rowNo . '"><v>' . (int) $p[1] . '</v></c>';
    $rowsXml .= '<c r="C' . $rowNo . '" s="1"><v>' . $serial($p[2]) . '</v></c>';
    $rowsXml .= '<c r="D' . $rowNo . '" t="b"><v>' . ($p[3] ? '1' : '0') . '</v></c>';
    $rowsXml .= '</row>';
}

$sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<sheetData>' . $rowsXml . '</sheetData></worksheet>';

$workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
    . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="People" sheetId="1" r:id="rId1"/></sheets></workbook>';

$workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
    . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
    . '</Relationships>';

$stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<fonts count="1"><font/></fonts><fills count="1"><fill/></fills><borders count="1"><border/></borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . '<cellXfs count="2">'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
    . '<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
    . '</cellXfs></styleSheet>';

$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
    . '</Types>';

$rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
    . '</Relationships>';

$xlsxPath = $dir . '/people.xlsx';
$zip = new ZipArchive();
if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot create {$xlsxPath}\n");
    exit(1);
}
$zip->addFromString('[Content_Types].xml', $contentTypes);
$zip->addFromString('_rels/.rels', $rootRels);
$zip->addFromString('xl/workbook.xml', $workbookXml);
$zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
$zip->addFromString('xl/sharedStrings.xml', $sharedXml);
$zip->addFromString('xl/styles.xml', $stylesXml);
$zip->close();

/* ------------------------------------------------- multi-sheet stats.xlsx */
$months = ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
           'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
$colName = static fn (int $i): string => chr(65 + $i);

$statsRow = static function (int $r, array $cells) use ($esc): string {
    $xml = '<row r="' . $r . '">';
    foreach ($cells as $ref => $value) {
        if ($value === null) {
            continue;
        }
        if (is_int($value) || is_float($value)) {
            $xml .= '<c r="' . $ref . '"><v>' . $value . '</v></c>';
        } else {
            $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . $esc((string) $value) . '</t></is></c>';
        }
    }
    return $xml . '</row>';
};

/* Sheet 1: merged title row + merged month header (D1:O1) + a vertical merge
   (P1:P2), then style-only cells far below the data (rows 6-8) that Excel
   writes but that must not become blank imported rows. */
$sheet1Rows = $statsRow(1, [
    'C1' => '***เฉพาะสถิติการให้บริการเท่านั้น***',
    'D1' => 'รายงานสถิติประจำปี 2569',
    'P1' => 'ผลรวมการใช้บริการตลอดปี 2569',
    'Q1' => 'ผลรวม ปีงบฯ 69',
    'R1' => 'ผลรวมปี ศึกษา 68',
]);
$header1 = ['C2' => 'รายการสถิติที่ให้บริการ/เดือน'];
foreach ($months as $i => $m) {
    $header1[$colName(3 + $i) . '2'] = $m; // D2..O2
}
$header1['Q2'] = 'ต.ค.68-ก.ย.69';
$header1['R2'] = 'ก.ค.68-พ.ค.69';
$sheet1Rows .= $statsRow(2, $header1);

foreach ([['บริการ A', 3], ['บริการ B', 4], ['บริการ C', 5]] as [$label, $rowNo]) {
    $cells = ['C' . $rowNo => $label];
    for ($i = 0; $i < 12; $i++) {
        $cells[$colName(3 + $i) . $rowNo] = $i + 1;
    }
    $cells['P' . $rowNo] = 78;
    $cells['Q' . $rowNo] = 80;
    $cells['R' . $rowNo] = 77;
    $sheet1Rows .= $statsRow($rowNo, $cells);
}
// style-only rows (no <v>) — the old reader turned these into blank rows
$sheet1Rows .= '<row r="6"><c r="C6" s="2"/><c r="D6" s="2"/></row>';
$sheet1Rows .= '<row r="7"><c r="C7" s="2"/></row>';
$sheet1Rows .= '<row r="8"><c r="D8" s="2"/></row>';

$sheet1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<sheetData>' . $sheet1Rows . '</sheetData>'
    . '<mergeCells count="2"><mergeCell ref="D1:O1"/><mergeCell ref="P1:P2"/></mergeCells>'
    . '</worksheet>';

/* Sheet 2: plain header row (no title, no merges) */
$header2 = ['C1' => 'รายการสถิติ'];
foreach ($months as $i => $m) {
    $header2[$colName(3 + $i) . '1'] = $m;
}
$header2['P1'] = 'ผลรวม';
$sheet2Rows = $statsRow(1, $header2);
$sheet2Rows .= $statsRow(2, ['C2' => 'บริการ A', 'D2' => 10, 'E2' => 20, 'P2' => 30]);
$sheet2Rows .= $statsRow(3, ['C3' => 'บริการ B', 'D3' => 5, 'E3' => 15, 'P3' => 20]);

$sheet2Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<sheetData>' . $sheet2Rows . '</sheetData></worksheet>';

$statsWorkbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
    . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets>'
    . '<sheet name="ประจำปี 2569" sheetId="1" r:id="rId1"/>'
    . '<sheet name="ประจำปี 2568" sheetId="2" r:id="rId2"/>'
    . '</sheets></workbook>';

$statsRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
    . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
    . '</Relationships>';

$statsTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
    . '</Types>';

$statsPath = $dir . '/stats.xlsx';
$zip = new ZipArchive();
if ($zip->open($statsPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot create {$statsPath}\n");
    exit(1);
}
$zip->addFromString('[Content_Types].xml', $statsTypes);
$zip->addFromString('_rels/.rels', $rootRels);
$zip->addFromString('xl/workbook.xml', $statsWorkbook);
$zip->addFromString('xl/_rels/workbook.xml.rels', $statsRels);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
$zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
$zip->addFromString('xl/styles.xml', $stylesXml);
$zip->close();

/* ----------------------------------------------- formula workbook.xlsx */
/* Two sheets: "รายงาน" holds the formulas, "ฐานข้อมูล" is referenced from
   them. Excel normally caches every result next to its formula — here only
   some cells carry a cached <v>, so the missing ones must be computed by the
   importer (shared formulas, cross-sheet refs, plain arithmetic). */

$fInline = static fn (string $ref, string $text): string => '<c r="' . $ref . '" t="inlineStr"><is><t>' . $esc($text) . '</t></is></c>';
$fNum = static fn (string $ref, int|float $value): string => '<c r="' . $ref . '"><v>' . $value . '</v></c>';
$fFormula = static fn (string $ref, string $formula, int|float|null $cached = null): string =>
    '<c r="' . $ref . '"><f>' . $formula . '</f>' . ($cached === null ? '' : '<v>' . $cached . '</v>') . '</c>';
$fShared = static fn (string $ref, string $range, string $si, string $formula, int|float $cached): string =>
    '<c r="' . $ref . '"><f t="shared" ref="' . $range . '" si="' . $si . '">' . $formula . '</f><v>' . $cached . '</v></c>';
$fSharedChild = static fn (string $ref, string $si): string => '<c r="' . $ref . '"><f t="shared" si="' . $si . '"/></c>';
$fRow = static fn (int $r, array $cells): string => '<row r="' . $r . '">' . implode('', $cells) . '</row>';

// Referenced sheet: three amounts, B2:B4 = 10, 20, 30
$refRows = $fRow(1, [$fInline('A1', 'เดือน'), $fInline('B1', 'ยอด')]);
$refRows .= $fRow(2, [$fInline('A2', 'ม.ค.'), $fNum('B2', 10)]);
$refRows .= $fRow(3, [$fInline('A3', 'ก.พ.'), $fNum('B3', 20)]);
$refRows .= $fRow(4, [$fInline('A4', 'มี.ค.'), $fNum('B4', 30)]);
$refSheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<sheetData>' . $refRows . '</sheetData></worksheet>';

$reportRows = $fRow(1, [
    $fInline('A1', 'เดือน'), $fInline('B1', 'ยอด'), $fInline('C1', 'ยอด×2'),
    $fInline('D1', 'สะสม'), $fInline('E1', 'ข้ามชีต'), $fInline('F1', 'สูตรExcel'),
    $fInline('G1', 'ตรวจสอบ'),
]);
// B2:B4 = 5, 7, 9  →  C = ×2 (last two have no cached value),
// D = running total as a shared formula (only the master has a cached value),
// E = cross-sheet SUM (no cached value), F = a function we do not evaluate,
// G = a deliberately stale cached value (999 where the formula says 12), so the
// disagreement between Excel's cache and our own calculation is exercised.
$reportRows .= $fRow(2, [$fInline('A2', 'ม.ค.'), $fNum('B2', 5), $fFormula('C2', 'B2*2', 10), $fShared('D2', 'D2:D4', '0', 'SUM($B$2:B2)', 5), $fFormula('E2', "SUM('ฐานข้อมูล'!B2:B4)"), $fFormula('F2', 'SLOPE(B2:B4,D2:D4)', 3), $fFormula('G2', 'SUM(B2:B3)', 999)]);
$reportRows .= $fRow(3, [$fInline('A3', 'ก.พ.'), $fNum('B3', 7), $fFormula('C3', 'B3*2'), $fSharedChild('D3', '0')]);
$reportRows .= $fRow(4, [$fInline('A4', 'มี.ค.'), $fNum('B4', 9), $fFormula('C4', 'sum(B4*2)'), $fSharedChild('D4', '0')]);
$reportRows .= $fRow(5, [$fInline('A5', 'รวม'), $fNum('B5', 21), $fFormula('C5', 'SUM(C2:C4)', 42), $fFormula('D5', 'SUM(D2:D4)')]);
// A row whose only content is a formula with no cached value: it used to be
// dropped as "style only" and would have lost the row entirely.
$reportRows .= $fRow(6, [$fFormula('F6', 'SUM(B2:B4)')]);
$reportSheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<sheetData>' . $reportRows . '</sheetData></worksheet>';

$formulaWorkbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
    . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets>'
    . '<sheet name="ฐานข้อมูล" sheetId="1" r:id="rId1"/>'
    . '<sheet name="รายงาน" sheetId="2" r:id="rId2"/>'
    . '</sheets></workbook>';

$formulaPath = $dir . '/formulas.xlsx';
$zip = new ZipArchive();
if ($zip->open($formulaPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot create {$formulaPath}\n");
    exit(1);
}
$zip->addFromString('[Content_Types].xml', $statsTypes);
$zip->addFromString('_rels/.rels', $rootRels);
$zip->addFromString('xl/workbook.xml', $formulaWorkbook);
$zip->addFromString('xl/_rels/workbook.xml.rels', $statsRels);
$zip->addFromString('xl/worksheets/sheet1.xml', $refSheetXml);
$zip->addFromString('xl/worksheets/sheet2.xml', $reportSheetXml);
$zip->addFromString('xl/styles.xml', $stylesXml);
$zip->close();

/* ------------------------------------------------------------------- ods */
$odsRows = '';
$odsRows .= '<table:table-row>';
foreach (['Name', 'Age'] as $h) {
    $odsRows .= '<table:table-cell><text:p>' . $esc($h) . '</text:p></table:table-cell>';
}
$odsRows .= '</table:table-row>';
foreach ($people as $p) {
    $odsRows .= '<table:table-row>'
        . '<table:table-cell><text:p>' . $esc($p[0]) . '</text:p></table:table-cell>'
        . '<table:table-cell office:value-type="float" office:value="' . (int) $p[1] . '"><text:p>' . (int) $p[1] . '</text:p></table:table-cell>'
        . '</table:table-row>';
}

$contentXml = '<?xml version="1.0" encoding="UTF-8"?>'
    . '<office:document-content '
    . 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" '
    . 'xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" '
    . 'xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" '
    . 'office:version="1.2">'
    . '<office:body><office:spreadsheet>'
    . '<table:table table:name="People">' . $odsRows . '</table:table>'
    . '</office:spreadsheet></office:body></office:document-content>';

$manifest = '<?xml version="1.0" encoding="UTF-8"?>'
    . '<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2">'
    . '<manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.spreadsheet"/>'
    . '<manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>'
    . '</manifest:manifest>';

$odsPath = $dir . '/people.ods';
$zip = new ZipArchive();
if ($zip->open($odsPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot create {$odsPath}\n");
    exit(1);
}
$zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.spreadsheet');
$zip->addFromString('content.xml', $contentXml);
$zip->addFromString('META-INF/manifest.xml', $manifest);
$zip->close();

fwrite(STDOUT, "Wrote {$xlsxPath} (" . filesize($xlsxPath) . " bytes)\n");
fwrite(STDOUT, "Wrote {$statsPath} (" . filesize($statsPath) . " bytes)\n");
fwrite(STDOUT, "Wrote {$formulaPath} (" . filesize($formulaPath) . " bytes)\n");
fwrite(STDOUT, "Wrote {$odsPath} (" . filesize($odsPath) . " bytes)\n");
<?php
/**
 * Generate binary spreadsheet fixtures for the test suite / examples:
 *   examples/people.xlsx
 *   examples/people.ods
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
fwrite(STDOUT, "Wrote {$odsPath} (" . filesize($odsPath) . " bytes)\n");
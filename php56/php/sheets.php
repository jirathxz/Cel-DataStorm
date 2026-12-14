<?php
/**
 * LIB-DataStorm · worksheet list endpoint
 *
 * POST multipart field "csv" (an .xlsx workbook) → {"sheets": ["...", ...]}
 * Used by the import form to populate the worksheet picker before importing.
 */
require_once __DIR__ . '/compat56.php';

require __DIR__ . '/CsvToMysql.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$tmp = (isset($_FILES['csv']['tmp_name']) ? $_FILES['csv']['tmp_name'] : '');

if (((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '')) !== 'POST' || !is_string($tmp) || $tmp === '' || !is_uploaded_file($tmp)) {
    http_response_code(400);
    echo json_encode(['error' => 'Upload an .xlsx file as the "csv" field.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $importer = new CsvToMysql(null, ['table' => 'inspect']);
    $sheets = $importer->sheets($tmp);
    echo json_encode(['sheets' => $sheets], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
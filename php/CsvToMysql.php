<?php
/**
 * LIB-DataStorm · CSV / XLSX / ODS / JSON → MySQL
 *
 * A dependency-free tabular importer that:
 *   - reads CSV, TSV, XLSX (Excel), ODS (LibreOffice) and JSON
 *   - auto-detects delimiter, encoding (BOM) and quotes (csv)
 *   - decodes Excel shared strings, booleans and date serials (xlsx)
 *   - infers column types (INT/BIGINT/DECIMAL/BOOLEAN/DATE/DATETIME/TIME/
 *     VARCHAR(n)/TEXT) from a sample of the data
 *   - generates MySQL DDL and bulk-inserts via PDO prepared statements
 *     inside a single transaction
 *
 * Usage:
 *   $pdo = new PDO('mysql:host=127.0.0.1;dbname=app;charset=utf8mb4', $u, $p);
 *   $c2m = new CsvToMysql($pdo, ['table' => 'people', 'ifExists' => 'drop']);
 *   $result = $c2m->import('people.csv');
 *
 * Dry-run (no DB needed):
 *   $preview = (new CsvToMysql(null, ['table' => 'people']))->preview('people.csv');
 */
declare(strict_types=1);

final class CsvToMysql
{
    private ?PDO $pdo;
    /** @var array<string,mixed> */
    private array $options;
    /** @var array<int,array<string,mixed>> */
    private array $columns = [];

    public const DEFAULTS = [
        'table'         => null,      // required
        'format'        => 'auto',    // auto|csv|tsv|xlsx|ods|json
        'delimiter'     => 'auto',    // auto|','|';'|"\t"|'|'
        'enclosure'     => '"',
        'escape'        => '\\',
        'encoding'      => 'auto',    // auto|UTF-8|UTF-16|...
        'hasHeader'     => true,
        'primaryKey'    => 'id',      // 'id' | column name | null (none)
        'ifExists'      => 'fail',    // fail|drop|truncate|append
        'batchSize'     => 500,
        'nullValues'    => ['', 'NULL', 'null', '\\N', 'N/A', 'NA', 'nan'],
        'maxRows'       => 0,         // 0 = all
        'sampleRows'    => 1000,      // rows used for type inference
        'skipEmptyRows' => true,
        'engine'        => 'InnoDB',
        'charset'       => 'utf8mb4',
        'collation'     => 'utf8mb4_unicode_ci',
        'addTimestamps' => false,     // adds created_at / updated_at
        'dialect'       => 'mysql',   // mysql|sqlite (sqlite for testing)
        'dryRun'        => false,
    ];

    public function __construct(?PDO $pdo = null, array $options = [])
    {
        $this->pdo = $pdo;
        $this->options = array_merge(self::DEFAULTS, $options);
        if (empty($this->options['table'])) {
            throw new InvalidArgumentException('Option "table" is required.');
        }
    }

    /* ============================================================ public */

    /** Parse a CSV file and return headers, rows and metadata (no DB). */
    public function preview(string $path): array
    {
        [$headers, $rows, $meta] = $this->readFile($path);
        $columns = $this->buildColumns($headers, $rows);
        $sample = array_slice($rows, 0, 10);
        return [
            'table'     => $this->options['table'],
            'format'    => $meta['format'] ?? null,
            'delimiter' => $meta['delimiter'],
            'encoding'  => $meta['encoding'],
            'headers'   => $headers,
            'columns'   => $columns,
            'ddl'       => $this->createTableSql($columns),
            'rowsRead'  => count($rows),
            'sample'    => $sample,
        ];
    }

    /** Import the CSV into the configured table. Returns a summary array. */
    public function import(string $path): array
    {
        $started = microtime(true);
        [$headers, $rows, $meta] = $this->readFile($path);
        $columns = $this->buildColumns($headers, $rows);
        $this->columns = $columns;
        $ddl = $this->createTableSql($columns);

        $result = [
            'table'        => $this->options['table'],
            'format'       => $meta['format'] ?? null,
            'delimiter'    => $meta['delimiter'],
            'encoding'     => $meta['encoding'],
            'columns'      => $columns,
            'ddl'          => $ddl,
            'rowsRead'     => count($rows),
            'rowsInserted' => 0,
            'rowsSkipped'  => 0,
            'sample'       => array_slice($rows, 0, 10),
            'dryRun'       => $this->options['dryRun'] || $this->pdo === null,
            'duration'     => 0.0,
        ];

        if ($result['dryRun']) {
            $result['duration'] = round(microtime(true) - $started, 3);
            return $result;
        }

        $this->prepareTable($ddl);

        // Columns that receive CSV data (exclude synthetic auto-increment id).
        $insertCols = array_map(static fn (array $c): string => $c['name'], $columns);
        $types = array_map(static fn (array $c): string => $c['type'], $columns);

        $chunkSize = max(1, (int) $this->options['batchSize']);
        $this->pdo->beginTransaction();
        try {
            foreach (array_chunk($rows, $chunkSize) as $chunk) {
                $sql = $this->insertSql($insertCols, count($chunk));
                $stmt = $this->pdo->prepare($sql);
                $flat = [];
                foreach ($chunk as $row) {
                    if ($this->options['skipEmptyRows'] && $this->isBlankRow($row, $headers)) {
                        $result['rowsSkipped']++;
                        continue;
                    }
                    for ($i = 0; $i < count($insertCols); $i++) {
                        $flat[] = $this->castValue($row[$i] ?? null, $types[$i]);
                    }
                }
                if ($flat) {
                    $stmt->execute($flat);
                    $result['rowsInserted'] += (int) (count($flat) / count($insertCols));
                }
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('Import failed: ' . $e->getMessage(), 0, $e);
        }

        $result['duration'] = round(microtime(true) - $started, 3);
        return $result;
    }

    /* ============================================================ parsing */

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function readFile(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("File not found or not readable: {$path}");
        }
        $format = $this->detectFormat($path);
        if ($format === 'xlsx') {
            return $this->readXlsx($path);
        }
        if ($format === 'ods') {
            return $this->readOds($path);
        }
        if ($format === 'json') {
            return $this->readJson($path);
        }
        $content = (string) file_get_contents($path);
        return $this->parseCsv($content, $format === 'tsv' ? "\t" : null);
    }

    private function detectFormat(string $path): string
    {
        $format = strtolower((string) ($this->options['format'] ?? 'auto'));
        if ($format !== '' && $format !== 'auto') {
            return $format;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return match ($ext) {
            'xlsx' => 'xlsx',
            'ods' => 'ods',
            'json', 'jsonl' => 'json',
            'tsv' => 'tsv',
            default => 'csv',
        };
    }

    /** Parse a CSV/TSV string (kept for backwards compatibility / tests). */
    public function parseString(string $content, ?string $format = null): array
    {
        return $this->parseCsv($content, $format === 'tsv' ? "\t" : null);
    }

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function parseCsv(string $content, ?string $forceDelimiter): array
    {
        $encoding = $this->detectEncoding($content);
        if ($encoding !== 'UTF-8') {
            $content = (string) mb_convert_encoding($content, 'UTF-8', $encoding);
        }
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content; // strip BOM

        $delimiter = $forceDelimiter
            ?? ($this->options['delimiter'] === 'auto'
                ? $this->detectDelimiter($content)
                : (string) $this->options['delimiter']);

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);

        $rawRows = [];
        while (($row = fgetcsv($fh, 0, $delimiter, (string) $this->options['enclosure'], (string) $this->options['escape'])) !== false) {
            if ($row === [null] || $row === false) {
                continue;
            }
            $rawRows[] = array_map(static fn ($v) => $v === null ? '' : (string) $v, $row);
        }
        fclose($fh);

        return $this->buildTable($rawRows, ['format' => 'csv', 'delimiter' => $delimiter, 'encoding' => $encoding]);
    }

    /** Turn a raw matrix into [headers, rows, meta] with header normalisation. */
    private function buildTable(array $matrix, array $meta): array
    {
        $matrix = array_values(array_filter($matrix, static fn ($r) => is_array($r)));
        $maxRows = (int) $this->options['maxRows'];
        if ($maxRows > 0 && count($matrix) > $maxRows) {
            $matrix = array_slice($matrix, 0, $maxRows);
        }
        if (!$matrix) {
            return [[], [], $meta];
        }

        if ($this->options['hasHeader']) {
            $headers = $this->normalizeHeaders(array_map(static fn ($v) => (string) $v, $matrix[0]));
            $rows = array_slice($matrix, 1);
        } else {
            $headers = $this->normalizeHeaders(array_map(static fn ($i) => 'column_' . ($i + 1), array_keys($matrix[0])));
            $rows = $matrix;
        }

        $width = count($headers);
        $rows = array_map(static function (array $r) use ($width): array {
            $r = array_slice($r, 0, $width);
            while (count($r) < $width) {
                $r[] = '';
            }
            return array_map(static fn ($v) => $v === null ? '' : (string) $v, $r);
        }, $rows);

        return [$headers, array_values($rows), $meta];
    }

    /* ------------------------------------------------------------ xlsx */

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function readXlsx(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP zip extension is required to read .xlsx files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open .xlsx archive: {$path}");
        }
        try {
            $shared = $this->xlsxSharedStrings($zip);
            $dateStyles = $this->xlsxDateStyles($zip);
            $sheetPath = $this->xlsxFirstSheetPath($zip);
            $xml = $zip->getFromName($sheetPath);
            if ($xml === false) {
                throw new RuntimeException("Worksheet not found inside .xlsx ({$sheetPath}).");
            }
            $matrix = $this->xlsxSheetToMatrix($xml, $shared, $dateStyles);
        } finally {
            $zip->close();
        }
        return $this->buildTable($matrix, ['format' => 'xlsx', 'delimiter' => null, 'encoding' => 'UTF-8']);
    }

    private function xlsxFirstSheetPath(ZipArchive $zip): string
    {
        $path = 'xl/worksheets/sheet1.xml';
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb === false || $rels === false) {
            return $path;
        }
        $dom = new DOMDocument();
        if (!@$dom->loadXML($wb)) {
            return $path;
        }
        $sheets = $dom->getElementsByTagName('sheet');
        if (!$sheets->length) {
            return $path;
        }
        $rid = $sheets->item(0)->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
        if ($rid === '') {
            return $path;
        }
        $rd = new DOMDocument();
        if (!@$rd->loadXML($rels)) {
            return $path;
        }
        foreach ($rd->getElementsByTagName('Relationship') as $rel) {
            if ($rel->getAttribute('Id') === $rid) {
                $target = $rel->getAttribute('Target');
                return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . ltrim($target, '/');
            }
        }
        return $path;
    }

    /** @return array<int,string> */
    private function xlsxSharedStrings(ZipArchive $zip): array
    {
        $data = $zip->getFromName('xl/sharedStrings.xml');
        if ($data === false) {
            return [];
        }
        $dom = new DOMDocument();
        if (!@$dom->loadXML($data)) {
            return [];
        }
        $out = [];
        foreach ($dom->getElementsByTagName('si') as $si) {
            $text = '';
            foreach ($si->getElementsByTagName('t') as $t) {
                $text .= $t->textContent;
            }
            $out[] = $text;
        }
        return $out;
    }

    /** @return array<int,bool> style index => is-date */
    private function xlsxDateStyles(ZipArchive $zip): array
    {
        $data = $zip->getFromName('xl/styles.xml');
        if ($data === false) {
            return [];
        }
        $dom = new DOMDocument();
        if (!@$dom->loadXML($data)) {
            return [];
        }
        $custom = [];
        foreach ($dom->getElementsByTagName('numFmt') as $nf) {
            $id = (int) $nf->getAttribute('numFmtId');
            $code = strtolower($nf->getAttribute('formatCode'));
            $custom[$id] = $code !== ''
                && preg_match('/[ymdhs]/', $code) === 1
                && preg_match('/^[#0.,%\s]+$/', $code) !== 1;
        }
        $styles = [];
        $cellXfs = $dom->getElementsByTagName('cellXfs')->item(0);
        if ($cellXfs) {
            $i = 0;
            foreach ($cellXfs->getElementsByTagName('xf') as $xf) {
                $id = (int) $xf->getAttribute('numFmtId');
                $isDate = ($id >= 14 && $id <= 22) || in_array($id, [45, 46, 47], true) || ($custom[$id] ?? false);
                $styles[$i++] = $isDate;
            }
        }
        return $styles;
    }

    /** @return array<int,array<int,string>> */
    private function xlsxSheetToMatrix(string $xml, array $shared, array $dateStyles): array
    {
        $dom = new DOMDocument();
        if (!@$dom->loadXML($xml)) {
            throw new RuntimeException('Invalid worksheet XML in .xlsx.');
        }
        $rows = [];
        $autoRow = 0;
        foreach ($dom->getElementsByTagName('row') as $rowEl) {
            $rowNumber = (int) $rowEl->getAttribute('r');
            $rowIndex = $rowNumber > 0 ? $rowNumber - 1 : $autoRow;
            $autoRow = $rowIndex + 1;
            $cells = [];
            $autoCol = 0;
            foreach ($rowEl->getElementsByTagName('c') as $c) {
                $ref = $c->getAttribute('r');
                $col = $ref !== '' ? $this->xlsxColIndex($ref) : $autoCol;
                $autoCol = $col + 1;
                $type = $c->getAttribute('t');
                $style = (int) $c->getAttribute('s');
                $vEl = $c->getElementsByTagName('v')->item(0);
                $val = $vEl ? $vEl->textContent : '';
                if ($type === 's') {
                    $val = $shared[(int) $val] ?? '';
                } elseif ($type === 'inlineStr') {
                    $is = $c->getElementsByTagName('is')->item(0);
                    $val = $is ? $is->textContent : '';
                } elseif ($type === 'b') {
                    $val = $val === '1' ? 'TRUE' : 'FALSE';
                } elseif ($type === 'e') {
                    $val = '#ERROR';
                } elseif ($val !== '' && isset($dateStyles[$style]) && $dateStyles[$style]) {
                    $val = $this->xlsxSerialToDate((float) $val);
                }
                $cells[$col] = $val;
            }
            if ($cells) {
                $maxCol = max(array_keys($cells));
                $row = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $row[] = $cells[$i] ?? '';
                }
                $rows[$rowIndex] = $row;
            }
        }
        if (!$rows) {
            return [];
        }
        $maxRow = max(array_keys($rows));
        $matrix = [];
        for ($i = 0; $i <= $maxRow; $i++) {
            $matrix[] = $rows[$i] ?? [];
        }
        return $matrix;
    }

    private function xlsxColIndex(string $ref): int
    {
        if (!preg_match('/^([A-Za-z]+)/', $ref, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $col = 0;
        for ($i = 0, $n = strlen($letters); $i < $n; $i++) {
            $col = $col * 26 + (ord($letters[$i]) - 64);
        }
        return $col - 1;
    }

    private function xlsxSerialToDate(float $serial): string
    {
        $days = (int) floor($serial);
        $frac = $serial - $days;
        $dt = new DateTime('1899-12-30');
        if ($days > 0) {
            $dt->modify("+{$days} days");
        }
        $seconds = (int) round($frac * 86400);
        if ($seconds > 0) {
            $dt->modify("+{$seconds} seconds");
        }
        if ($days === 0) {
            return $dt->format('H:i:s');
        }
        return $frac > 0 ? $dt->format('Y-m-d H:i:s') : $dt->format('Y-m-d');
    }

    /* ------------------------------------------------------------- ods */

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function readOds(string $path): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP zip extension is required to read .ods files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open .ods archive: {$path}");
        }
        $xml = $zip->getFromName('content.xml');
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('content.xml not found inside .ods.');
        }
        $dom = new DOMDocument();
        if (!@$dom->loadXML($xml)) {
            throw new RuntimeException('Invalid content.xml in .ods.');
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('table', 'urn:oasis:names:tc:opendocument:xmlns:table:1.0');
        $xpath->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');
        $xpath->registerNamespace('office', 'urn:oasis:names:tc:opendocument:xmlns:office:1.0');

        $tables = $xpath->query('//table:table');
        if (!$tables->length) {
            return $this->buildTable([], ['format' => 'ods', 'delimiter' => null, 'encoding' => 'UTF-8']);
        }
        $table = $tables->item(0);
        $matrix = [];
        foreach ($xpath->query('.//table:table-row', $table) as $rowEl) {
            $row = [];
            foreach ($xpath->query('./table:table-cell | ./table:covered-table-cell', $rowEl) as $cell) {
                $repeat = (int) ($xpath->evaluate('string(@table:number-columns-repeated)', $cell) ?: 1);
                $repeat = max(1, min($repeat, 1000));
                $texts = [];
                foreach ($xpath->query('.//text:p', $cell) as $p) {
                    $texts[] = $p->textContent;
                }
                $val = implode("\n", $texts);
                $vtype = $xpath->evaluate('string(@office:value-type)', $cell);
                if (in_array($vtype, ['float', 'currency', 'percentage'], true)) {
                    $num = $xpath->evaluate('string(@office:value)', $cell);
                    if ($num !== '') {
                        $val = $num;
                    }
                } elseif ($vtype === 'boolean') {
                    $val = $xpath->evaluate('string(@office:boolean-value)', $cell) === 'true' ? 'TRUE' : 'FALSE';
                } elseif ($vtype === 'date') {
                    $val = $xpath->evaluate('string(@office:date-value)', $cell);
                }
                for ($i = 0; $i < $repeat; $i++) {
                    $row[] = $val;
                }
            }
            $rowsRepeat = (int) ($xpath->evaluate('string(@table:number-rows-repeated)', $rowEl) ?: 1);
            $rowsRepeat = max(1, min($rowsRepeat, 1000));
            for ($i = 0; $i < $rowsRepeat; $i++) {
                $matrix[] = $row;
            }
        }
        return $this->buildTable($matrix, ['format' => 'ods', 'delimiter' => null, 'encoding' => 'UTF-8']);
    }

    /* ------------------------------------------------------------ json */

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function readJson(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid JSON: ' . json_last_error_msg());
        }
        $matrix = [];
        $isList = array_is_list($data);
        $first = $data[0] ?? null;

        if ($isList && is_array($first) && !array_is_list($first)) {
            // array of objects
            $keys = array_keys($first);
            $matrix[] = array_map(static fn ($k) => (string) $k, $keys);
            foreach ($data as $obj) {
                $row = [];
                foreach ($keys as $k) {
                    $row[] = $this->scalar($obj[$k] ?? '');
                }
                $matrix[] = $row;
            }
        } elseif ($isList && is_array($first)) {
            // array of arrays
            foreach ($data as $r) {
                $matrix[] = array_map(fn ($v) => $this->scalar($v), is_array($r) ? $r : [$r]);
            }
        } elseif (!$isList) {
            // single object / key => value
            $matrix[] = array_map(static fn ($k) => (string) $k, array_keys($data));
            $matrix[] = array_map(fn ($v) => $this->scalar($v), array_values($data));
        } else {
            throw new RuntimeException('Unsupported JSON shape (expected array of objects or arrays).');
        }

        return $this->buildTable($matrix, ['format' => 'json', 'delimiter' => null, 'encoding' => 'UTF-8']);
    }

    /** @param mixed $v */
    private function scalar($v): string
    {
        if (is_bool($v)) {
            return $v ? 'TRUE' : 'FALSE';
        }
        if ($v === null) {
            return '';
        }
        if (is_array($v) || is_object($v)) {
            return (string) json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return (string) $v;
    }

    private function detectDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\n");
        if ($firstLine === false) {
            return ',';
        }
        $candidates = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
        $inQuotes = false;
        $len = strlen($firstLine);
        for ($i = 0; $i < $len; $i++) {
            $ch = $firstLine[$i];
            if ($ch === '"') {
                $inQuotes = !$inQuotes;
                continue;
            }
            if (!$inQuotes && isset($candidates[$ch])) {
                $candidates[$ch]++;
            }
        }
        arsort($candidates);
        $best = array_key_first($candidates);
        return $candidates[$best] > 0 ? $best : ',';
    }

    private function detectEncoding(string $content): string
    {
        if ($this->options['encoding'] !== 'auto') {
            return (string) $this->options['encoding'];
        }
        if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
            return 'UTF-8';
        }
        if (strncmp($content, "\xFF\xFE", 2) === 0) {
            return 'UTF-16LE';
        }
        if (strncmp($content, "\xFE\xFF", 2) === 0) {
            return 'UTF-16BE';
        }
        return mb_check_encoding($content, 'UTF-8') ? 'UTF-8' : 'Windows-1252';
    }

    /** @param array<int,string> $raw */
    private function normalizeHeaders(array $raw): array
    {
        $seen = [];
        $out = [];
        foreach ($raw as $i => $h) {
            $name = $this->sanitizeIdentifier((string) $h);
            if ($name === '') {
                $name = 'column_' . ($i + 1);
            }
            $base = $name;
            $n = 2;
            while (isset($seen[$name])) {
                $name = $base . '_' . $n++;
            }
            $seen[$name] = true;
            $out[] = $name;
        }
        return $out;
    }

    private function sanitizeIdentifier(string $name): string
    {
        $name = preg_replace('/^\xEF\xBB\xBF/', '', $name) ?? $name;
        $name = strtolower(trim($name));
        $name = preg_replace('/[^a-z0-9]+/', '_', $name) ?? '';
        $name = trim($name, '_');
        if ($name === '') {
            return '';
        }
        if (ctype_digit($name[0])) {
            $name = 'c_' . $name;
        }
        return $name;
    }

    /* ============================================================ schema */

    /** @param array<int,array<int,string>> $rows */
    private function buildColumns(array $headers, array $rows): array
    {
        $sampleLimit = max(1, (int) $this->options['sampleRows']);
        $columns = [];
        foreach ($headers as $index => $name) {
            $values = [];
            $count = 0;
            foreach ($rows as $row) {
                $values[] = $row[$index] ?? '';
                if (++$count >= $sampleLimit) {
                    break;
                }
            }
            $inferred = $this->detectColumnType($values);
            $columns[] = [
                'name'     => $name,
                'type'     => $inferred['type'],
                'sqlType'  => $this->sqlType($inferred, (string) $this->options['dialect']),
                'length'   => $inferred['length'] ?? null,
                'position' => $index,
            ];
        }
        return $columns;
    }

    /** @param array<int,string> $values */
    public function detectColumnType(array $values): array
    {
        $clean = [];
        foreach ($values as $v) {
            $v = trim((string) $v);
            if ($v === '' || in_array($v, $this->options['nullValues'], true)) {
                continue;
            }
            $clean[] = $v;
        }
        if (!$clean) {
            return ['type' => 'VARCHAR', 'length' => 255];
        }

        $allInt = true;
        $allNum = true;
        $allBool = true;
        $allDate = true;
        $allDateTime = true;
        $allTime = true;
        $maxLen = 0;

        foreach ($clean as $v) {
            if (!preg_match('/^-?\d+$/', $v)) {
                $allInt = false;
            }
            if (!preg_match('/^-?\d+(\.\d+)?([eE][+-]?\d+)?$/', $v)) {
                $allNum = false;
            }
            if (!in_array(strtolower($v), ['true', 'false', 'yes', 'no', 'y', 'n'], true)) {
                $allBool = false;
            }
            if (!preg_match('/^\d{4}[-\/]\d{1,2}[-\/]\d{1,2}$/', $v)) {
                $allDate = false;
            }
            if (!preg_match('/^\d{4}[-\/]\d{1,2}[-\/]\d{1,2}[ T]\d{1,2}:\d{2}(:\d{2})?$/', $v)) {
                $allDateTime = false;
            }
            if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $v)) {
                $allTime = false;
            }
            $maxLen = max($maxLen, mb_strlen($v));
        }

        if ($allDateTime) {
            return ['type' => 'DATETIME'];
        }
        if ($allDate) {
            return ['type' => 'DATE'];
        }
        if ($allTime) {
            return ['type' => 'TIME'];
        }
        if ($allInt) {
            foreach ($clean as $v) {
                if (abs((float) $v) > 2147483647) {
                    return ['type' => 'BIGINT'];
                }
            }
            return ['type' => 'INT'];
        }
        if ($allBool) {
            return ['type' => 'BOOLEAN'];
        }
        if ($allNum) {
            return ['type' => 'DECIMAL'];
        }
        if ($maxLen > 255) {
            return ['type' => 'TEXT'];
        }
        return ['type' => 'VARCHAR', 'length' => max(1, min(255, $maxLen))];
    }

    private function sqlType(array $inferred, string $dialect): string
    {
        $type = $inferred['type'];
        if ($dialect === 'sqlite') {
            return match ($type) {
                'INT', 'BIGINT', 'BOOLEAN' => 'INTEGER',
                'DECIMAL', 'DOUBLE'        => 'NUMERIC',
                'DATE', 'DATETIME', 'TIME' => 'TEXT',
                default                    => 'TEXT',
            };
        }
        return match ($type) {
            'INT'      => 'INT',
            'BIGINT'   => 'BIGINT',
            'DECIMAL'  => 'DECIMAL(18,6)',
            'DOUBLE'   => 'DOUBLE',
            'BOOLEAN'  => 'TINYINT(1)',
            'DATE'     => 'DATE',
            'DATETIME' => 'DATETIME',
            'TIME'     => 'TIME',
            'TEXT'     => 'TEXT',
            default    => 'VARCHAR(' . (int) ($inferred['length'] ?? 255) . ')',
        };
    }

    /** Build the CREATE TABLE statement for the current dialect. */
    public function createTableSql(array $columns): string
    {
        $dialect = (string) $this->options['dialect'];
        $table = (string) $this->options['table'];
        $pk = $this->options['primaryKey'];
        $hasId = false;
        foreach ($columns as $c) {
            if ($c['name'] === 'id') {
                $hasId = true;
            }
        }
        $addSyntheticId = ($pk === 'id' && !$hasId);
        $pkColumn = null;
        if ($pk !== null) {
            $pkColumn = $pk === 'id' ? 'id' : (string) $pk;
            if ($pk !== 'id') {
                $exists = false;
                foreach ($columns as $c) {
                    if ($c['name'] === $pkColumn) {
                        $exists = true;
                    }
                }
                if (!$exists) {
                    throw new InvalidArgumentException("Primary key column '{$pkColumn}' not found in CSV.");
                }
            }
        }

        $lines = [];
        if ($addSyntheticId) {
            $lines[] = $dialect === 'sqlite'
                ? $this->q('id') . ' INTEGER PRIMARY KEY AUTOINCREMENT'
                : $this->q('id') . ' BIGINT UNSIGNED NOT NULL AUTO_INCREMENT';
        }
        foreach ($columns as $c) {
            $line = $this->q($c['name']) . ' ' . $c['sqlType'] . ' NULL';
            if ($dialect === 'sqlite' && $pkColumn === $c['name']) {
                $line .= ' PRIMARY KEY';
            }
            $lines[] = $line;
        }
        if ($this->options['addTimestamps']) {
            $ts = $dialect === 'sqlite' ? 'TEXT' : 'TIMESTAMP';
            $lines[] = $this->q('created_at') . " {$ts} NULL";
            $lines[] = $this->q('updated_at') . " {$ts} NULL";
        }
        if ($dialect === 'mysql' && $pkColumn !== null) {
            $lines[] = 'PRIMARY KEY (' . $this->q($pkColumn) . ')';
        }

        $sql = 'CREATE TABLE ' . $this->q($table) . " (\n  " . implode(",\n  ", $lines) . "\n)";
        if ($dialect === 'mysql') {
            $sql .= ' ENGINE=' . $this->options['engine']
                . ' DEFAULT CHARSET=' . $this->options['charset']
                . ' COLLATE=' . $this->options['collation'];
        }
        return $sql . ';';
    }

    public function insertSql(array $columns, int $rowCount): string
    {
        $cols = implode(', ', array_map([$this, 'q'], $columns));
        $tuple = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        return 'INSERT INTO ' . $this->q((string) $this->options['table']) . " ({$cols}) VALUES "
            . implode(', ', array_fill(0, $rowCount, $tuple));
    }

    /* ============================================================ helpers */

    private function prepareTable(string $ddl): void
    {
        $mode = (string) $this->options['ifExists'];
        $exists = $this->tableExists((string) $this->options['table']);

        if ($exists && $mode === 'fail') {
            throw new RuntimeException("Table '{$this->options['table']}' already exists (ifExists=fail).");
        }
        if ($exists && $mode === 'drop') {
            $this->pdo->exec('DROP TABLE IF EXISTS ' . $this->q((string) $this->options['table']));
            $exists = false;
        }
        if ($exists && $mode === 'truncate') {
            if ($this->options['dialect'] === 'mysql') {
                $this->pdo->exec('TRUNCATE TABLE ' . $this->q((string) $this->options['table']));
            } else {
                $this->pdo->exec('DELETE FROM ' . $this->q((string) $this->options['table']));
            }
        }
        if (!$exists) {
            $this->pdo->exec($ddl);
        }
    }

    private function tableExists(string $table): bool
    {
        if ($this->pdo === null) {
            return false;
        }
        if ($this->options['dialect'] === 'sqlite') {
            $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
            $stmt->execute([$table]);
            return (bool) $stmt->fetchColumn();
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
        );
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function castValue($value, string $type)
    {
        if ($value === null) {
            return null;
        }
        $v = trim((string) $value);
        if ($v === '' || in_array($v, $this->options['nullValues'], true)) {
            return null;
        }
        return match ($type) {
            'INT', 'BIGINT' => (int) $v,
            'DECIMAL', 'DOUBLE' => (float) $v,
            'BOOLEAN' => in_array(strtolower($v), ['true', 'yes', 'y', '1'], true) ? 1 : 0,
            default => $v,
        };
    }

    /** @param array<int,string> $row */
    private function isBlankRow(array $row, array $headers): bool
    {
        foreach ($row as $cell) {
            $cell = trim((string) $cell);
            if ($cell !== '' && !in_array($cell, $this->options['nullValues'], true)) {
                return false;
            }
        }
        return true;
    }

    private function q(string $identifier): string
    {
        $dialect = (string) $this->options['dialect'];
        if ($dialect === 'sqlite') {
            return '"' . str_replace('"', '""', $identifier) . '"';
        }
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
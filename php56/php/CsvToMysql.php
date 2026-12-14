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
require_once __DIR__ . '/compat56.php';

require_once __DIR__ . '/XlsxFormulas.php';

final class CsvToMysql
{
    private $pdo;
    /** @var array<string,mixed> */
    private $options;
    /** @var array<int,array<string,mixed>> */
    private $columns = [];
    /** @var array<int,string> original header labels, aligned with $columns */
    private $labels = [];

    /* Workbook context, alive only while an .xlsx is being read. */
    private $xlsxZip = null;
    private $xlsxEngine = null;
    /** @var array<int,string> */
    private $xlsxShared = [];
    /** @var array<int,bool> */
    private $xlsxDateStyles = [];
    /** @var array<int,array{name:string,path:string}> */
    private $xlsxSheetList = [];
    /** @var array<string,array{values:array<int,array<int,string>>,formulas:array<int,array<int,string>>}> */
    private $xlsxSheetCache = [];
    /** @var array<string,string> computed cell values, keyed sheet!row,col */
    private $xlsxMemo = [];
    /** @var array<string,true> cells currently being computed (circular refs) */
    private $xlsxBusy = [];

    const DEFAULTS = [
        'table'         => null,      // required
        'format'        => 'auto',    // auto|csv|tsv|xlsx|ods|json
        'delimiter'     => 'auto',    // auto|','|';'|"\t"|'|'
        'enclosure'     => '"',
        'escape'        => '\\',
        'encoding'      => 'auto',    // auto|UTF-8|UTF-16|...
        'hasHeader'     => true,
        'sheet'         => null,      // null = first sheet | sheet index | sheet name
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
        'returnRows'    => false,
    ];

    public function __construct($pdo = null, array $options = [])
    {
        $this->pdo = $pdo;
        $this->options = array_merge(self::DEFAULTS, $options);
        if (empty($this->options['table'])) {
            throw new InvalidArgumentException('Option "table" is required.');
        }
    }

    /* ============================================================ public */

    /** Parse a CSV file and return headers, rows and metadata (no DB). */
    public function preview($path) {
        list($headers, $rows, $meta) = $this->readFile($path);
        $columns = $this->buildColumns($headers, $rows);
        $sample = array_slice($rows, 0, 10);
        return [
            'table'          => $this->options['table'],
            'format'         => (isset($meta['format']) ? $meta['format'] : null),
            'sheet'          => (isset($meta['sheet']) ? $meta['sheet'] : null),
            'delimiter'      => $meta['delimiter'],
            'encoding'       => $meta['encoding'],
            'headers'        => $headers,
            'columns'        => $columns,
            'ddl'            => $this->createTableSql($columns),
            'rowsRead'       => count($rows),
            'sample'         => $sample,
            'formulas'       => (isset($meta['formulas']) ? $meta['formulas'] : []),
            'formulaStats'   => (isset($meta['formulaStats']) ? $meta['formulaStats'] : null),
            'formulaRecords' => (isset($meta['formulaRecords']) ? $meta['formulaRecords'] : []),
            'formulaRowBase' => (isset($meta['formulaRowBase']) ? $meta['formulaRowBase'] : null),
            'formulaColMap'  => (isset($meta['formulaColMap']) ? $meta['formulaColMap'] : null),
            'formulaSheets'  => (isset($meta['formulaSheets']) ? $meta['formulaSheets'] : null),
        ];
    }

    /**
     * Worksheet names inside an .xlsx workbook, in workbook order.
     * Returns [] for formats without worksheets (csv/tsv/json/ods) and for
     * files that cannot be opened as a zip archive.
     *
     * @return array<int,string>
     */
    public function sheets($path) {
        if (!is_file($path) || !is_readable($path) || !class_exists('ZipArchive')) {
            return [];
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return [];
        }
        try {
            if ($zip->locateName('xl/workbook.xml') === false) {
                return [];
            }
            return array_map(static function (array $s) { return (string) $s['name']; }, $this->xlsxSheets($zip));
        } finally {
            $zip->close();
        }
    }

    /**
     * Import the file into the configured table. When the workbook option
     * "sheet" is "all", every sheet is imported into its own table and the
     * return value is ['multi' => true, 'results' => [summary, ...]].
     */
    public function import($path) {
        if (((isset($this->options['sheet']) ? $this->options['sheet'] : null)) === 'all') {
            return $this->importAllSheets($path);
        }
        return $this->importOne($path);
    }

    /** Import a single table from a file. */
    private function importOne($path) {
        $started = microtime(true);
        list($headers, $rows, $meta) = $this->readFile($path);
        $columns = $this->buildColumns($headers, $rows);
        $this->columns = $columns;
        $ddl = $this->createTableSql($columns);

        $result = [
            'table'          => $this->options['table'],
            'format'         => (isset($meta['format']) ? $meta['format'] : null),
            'sheet'          => (isset($meta['sheet']) ? $meta['sheet'] : null),
            'delimiter'      => $meta['delimiter'],
            'encoding'       => $meta['encoding'],
            'columns'        => $columns,
            'ddl'            => $ddl,
            'rowsRead'       => count($rows),
            'rowsInserted'   => 0,
            'rowsSkipped'    => 0,
            'sample'         => array_slice($rows, 0, 10),
            'formulas'       => (isset($meta['formulas']) ? $meta['formulas'] : []),
            'formulaStats'   => (isset($meta['formulaStats']) ? $meta['formulaStats'] : null),
            'formulaRecords' => (isset($meta['formulaRecords']) ? $meta['formulaRecords'] : []),
            'formulaRowBase' => (isset($meta['formulaRowBase']) ? $meta['formulaRowBase'] : null),
            'formulaColMap'  => (isset($meta['formulaColMap']) ? $meta['formulaColMap'] : null),
            'formulaSheets'  => (isset($meta['formulaSheets']) ? $meta['formulaSheets'] : null),
            'dryRun'         => $this->options['dryRun'] || $this->pdo === null,
            'duration'       => 0.0,
        ];
        if (!empty($this->options['returnRows'])) {
            $result['rows'] = $rows;
        }

        if ($result['dryRun']) {
            $result['duration'] = round(microtime(true) - $started, 3);
            return $result;
        }

        $this->prepareTable($ddl);

        // Columns that receive CSV data (exclude synthetic auto-increment id).
        $insertCols = array_map(static function (array $c) { return $c['name']; }, $columns);
        $types = array_map(static function (array $c) { return $c['type']; }, $columns);

        $chunkSize = max(1, (int) $this->options['batchSize']);
        $this->pdo->beginTransaction();
        try {
            foreach (array_chunk($rows, $chunkSize) as $chunk) {
                // Drop blank rows before building the statement: the number of
                // placeholders must match the number of bound values exactly.
                $insertRows = [];
                foreach ($chunk as $row) {
                    if ($this->options['skipEmptyRows'] && $this->isBlankRow($row, $headers)) {
                        $result['rowsSkipped']++;
                        continue;
                    }
                    $insertRows[] = $row;
                }
                if (!$insertRows) {
                    continue;
                }

                $stmt = $this->pdo->prepare($this->insertSql($insertCols, count($insertRows)));
                $flat = [];
                foreach ($insertRows as $row) {
                    for ($i = 0; $i < count($insertCols); $i++) {
                        $flat[] = $this->castValue((isset($row[$i]) ? $row[$i] : null), $types[$i]);
                    }
                }
                $stmt->execute($flat);
                $result['rowsInserted'] += count($insertRows);
            }
            $this->pdo->commit();
        } catch (Exception $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('Import failed: ' . $e->getMessage(), 0, $e);
        }

        $result['duration'] = round(microtime(true) - $started, 3);
        return $result;
    }

    /**
     * Import every worksheet of an .xlsx workbook into its own table.
     * Table names are the base name plus the year found in the sheet name
     * (e.g. stats -> stats_2569) so each yearly report stays intact and
     * sheets with different layouts never get mixed together.
     */
    private function importAllSheets($path) {
        if ($this->detectFormat($path) !== 'xlsx') {
            throw new RuntimeException('Importing every sheet is only supported for .xlsx workbooks.');
        }
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP zip extension is required to read .xlsx files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open .xlsx archive: {$path}");
        }
        try {
            $sheets = $this->xlsxSheets($zip);
        } finally {
            $zip->close();
        }
        if (!$sheets) {
            throw new RuntimeException('No worksheets found inside the .xlsx workbook.');
        }

        $results = [];
        $used = [];
        foreach ($sheets as $index => $sheet) {
            $options = $this->options;
            $options['sheet'] = $index + 1; // 1-based sheet index
            $options['table'] = $this->sheetTableName((string) $this->options['table'], (string) $sheet['name'], $index, $used);
            $results[] = (new self($this->pdo, $options))->importOne($path);
        }

        return [
            'multi'   => true,
            'format'  => 'xlsx',
            'sheets'  => array_map(static function (array $s) { return (string) $s['name']; }, $sheets),
            'results' => $results,
        ];
    }

    /** @param array<string,bool> $used */
    private function sheetTableName($base, $sheetName, $index, array &$used) {
        $suffix = '';
        if (preg_match('/(\d{2,4})/u', $sheetName, $m)) {
            $suffix = $m[1];
        }
        if ($suffix === '') {
            $suffix = 's' . ($index + 1);
        }
        $base = mb_substr($base, 0, 55, 'UTF-8');
        $candidate = $base . '_' . $suffix;
        $n = 2;
        while (isset($used[$candidate])) {
            $candidate = $base . '_' . $suffix . '_' . $n++;
        }
        $used[$candidate] = true;
        return $candidate;
    }

    /* ============================================================ parsing */

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function readFile($path) {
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

    private function detectFormat($path) {
        $format = strtolower((string) ((isset($this->options['format']) ? $this->options['format'] : 'auto')));
        if ($format !== '' && $format !== 'auto') {
            return $format;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return call_user_func(function ($__mv) {
            switch ($__mv) {
                case 'xlsx':
                    return 'xlsx';
                case 'ods':
                    return 'ods';
                case 'json':
                case 'jsonl':
                    return 'json';
                case 'tsv':
                    return 'tsv';
                default: return 'csv';
            }
            return null;
        }, $ext);
    }

    /** Parse a CSV/TSV string (kept for backwards compatibility / tests). */
    public function parseString($content, $format = null) {
        return $this->parseCsv($content, $format === 'tsv' ? "\t" : null);
    }

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function parseCsv($content, $forceDelimiter) {
        $encoding = $this->detectEncoding($content);
        if ($encoding !== 'UTF-8') {
            $content = (string) mb_convert_encoding($content, 'UTF-8', $encoding);
        }
        $content = (($__c = preg_replace('/^\xEF\xBB\xBF/', '', $content)) !== null ? $__c : $content); // strip BOM

        $delimiter = (isset($forceDelimiter) ? $forceDelimiter : ($this->options['delimiter'] === 'auto'
                ? $this->detectDelimiter($content)
                : (string) $this->options['delimiter']));

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $content);
        rewind($fh);

        $rawRows = [];
        while (($row = fgetcsv($fh, 0, $delimiter, (string) $this->options['enclosure'], (string) $this->options['escape'])) !== false) {
            if ($row === [null] || $row === false) {
                continue;
            }
            $rawRows[] = array_map(static function ($v) { return $v === null ? '' : (string) $v; }, $row);
        }
        fclose($fh);

        return $this->buildTable($rawRows, ['format' => 'csv', 'delimiter' => $delimiter, 'encoding' => $encoding]);
    }

    /**
     * Turn a raw matrix into [headers, rows, meta] with header normalisation.
     *
     * @param array<int,array<int,string>> $matrix
     * @param array<string,mixed>          $meta
     * @param array{cells:array<int,array<int,string>>,records:array<int,array<string,mixed>>,stats:array<string,mixed>}|null $formulas
     *        formula layer in matrix coordinates, re-based onto the returned rows
     */
    private function buildTable(array $matrix, array $meta, $formulas = null) {
        $matrix = array_filter($matrix, static function ($r) { return is_array($r); });
        $rowKeys = array_keys($matrix);
        $matrix = array_values($matrix);
        $maxRows = (int) $this->options['maxRows'];
        if ($maxRows > 0 && count($matrix) > $maxRows) {
            $matrix = array_slice($matrix, 0, $maxRows);
            $rowKeys = array_slice($rowKeys, 0, $maxRows);
        }
        if (!$matrix) {
            return [[], [], $meta];
        }

        // Spreadsheets commonly carry empty spacer columns (A/B) next to the
        // real table. Drop columns that hold no value at all so they do not
        // turn into meaningless column_N fields.
        $colMap = null;
        if (in_array((isset($meta['format']) ? $meta['format'] : ''), ['xlsx', 'ods'], true)) {
            $matrix = $this->dropEmptyColumns($matrix, $colMap);
        }

        if ($this->options['hasHeader']) {
            $width = 0;
            foreach ($matrix as $r) {
                $width = max($width, count($r));
            }
            $headerIndex = $this->detectHeaderRow($matrix, $width);
            $rawHeader = $this->flattenHeader($matrix, $headerIndex, $width);
            $this->labels = $rawHeader;
            $headers = $this->normalizeHeaders($rawHeader);
            $rows = array_slice($matrix, $headerIndex + 1);
            $firstRow = $headerIndex + 1;
        } else {
            $this->labels = [];
            $headers = $this->normalizeHeaders(array_map(static function ($i) { return 'column_' . ($i + 1); }, array_keys($matrix[0])));
            $rows = $matrix;
            $firstRow = 0;
        }

        $width = count($headers);
        $rows = array_map(static function (array $r) use ($width) {
            $r = array_slice($r, 0, $width);
            while (count($r) < $width) {
                $r[] = '';
            }
            return array_map(static function ($v) { return $v === null ? '' : (string) $v; }, $r);
        }, $rows);

        $rows = array_values($rows);
        if ($formulas !== null) {
            $rebased = $this->rebaseFormulas($formulas['cells'], $rowKeys, $colMap, $firstRow, $width);
            $meta['formulas'] = $rebased['cells'];
            // Where those formulas sit: the viewer shows the table with a header
            // row and (live queries) an id column, so to make a formula usable it
            // must know the workbook row/column its references point at.
            $meta['formulaRowBase'] = $rebased['base'];
            $meta['formulaColMap'] = $colMap;
            $meta['formulaRecords'] = $formulas['records'];
            $meta['formulaStats'] = $formulas['stats'];
            // Cross-sheet formulas need the other worksheets' cells to run.
            $meta['formulaSheets'] = ((isset($formulas['external']) ? $formulas['external'] : [])) ?: null;
        }

        return [$headers, $rows, $meta];
    }

    /**
     * Move the formula layer from raw worksheet coordinates onto the imported
     * table: rows the header detection dropped are gone, and columns removed
     * as empty spacers shift the rest left.
     *
     * @param array<int,array<int,string>> $cells row => col => formula
     * @param array<int,int>               $rowKeys raw row keys, in matrix order
     * @param array<int,int>|null          $colMap  raw column => column after dropping empties
     * @return array{cells:array<int,array<int,string>>,base:int}
     *         table row => column => '=FORMULA', and the worksheet row number
     *         (1-based, as formulas write it) that table row 0 came from.
     */
    private function rebaseFormulas(array $cells, array $rowKeys, $colMap, $firstRow, $width) {
        $position = array_flip($rowKeys);
        $view = [];
        $base = 0;
        foreach ($cells as $rawRow => $columns) {
            $matrixRow = (isset($position[$rawRow]) ? $position[$rawRow] : null);
            if ($matrixRow === null) {
                continue;
            }
            $dataRow = $matrixRow - $firstRow;
            if ($dataRow < 0) {
                continue;
            }
            // A formula keeps the worksheet's row numbers, so this is what turns
            // "D3" into a row of the table.
            if ($base === 0) {
                $base = ((int) $rawRow + 1) - $dataRow;
            }
            foreach ($columns as $rawCol => $formula) {
                $col = $colMap === null ? (int) $rawCol : ((isset($colMap[$rawCol]) ? $colMap[$rawCol] : null));
                if ($col === null || $col >= $width) {
                    continue;
                }
                $text = (string) $formula;
                $view[$dataRow][$col] = str_starts_with($text, '=') ? $text : '=' . $text;
            }
        }
        ksort($view);
        return ['cells' => $view, 'base' => $base];
    }

    /**
     * Flatten a two-level spreadsheet header into one row:
     *   - blanks borrow the nearest value above them (merged group labels),
     *   - duplicated labels are prefixed with their group label so months of
     *     two fiscal years stay distinguishable.
     *
     * @param array<int,array<int,string>> $matrix
     * @return array<int,string>
     */
    private function flattenHeader(array $matrix, $headerIndex, $width) {
        $labels = [];
        for ($c = 0; $c < $width; $c++) {
            $labels[$c] = trim((string) ((isset($matrix[$headerIndex][$c]) ? $matrix[$headerIndex][$c] : '')));
        }
        for ($c = 0; $c < $width; $c++) {
            if ($labels[$c] !== '') {
                continue;
            }
            for ($r = $headerIndex - 1; $r >= 0; $r--) {
                $value = trim((string) ((isset($matrix[$r][$c]) ? $matrix[$r][$c] : '')));
                if ($value !== '') {
                    $labels[$c] = $value;
                    break;
                }
            }
        }
        $counts = array_count_values(array_filter($labels, static function ($v) { return $v !== ''; }));
        foreach ($labels as $c => $label) {
            if ($label === '' || ((isset($counts[$label]) ? $counts[$label] : 0)) < 2) {
                continue;
            }
            for ($r = $headerIndex - 1; $r >= 0; $r--) {
                $group = trim((string) ((isset($matrix[$r][$c]) ? $matrix[$r][$c] : '')));
                if ($group === '' || $group === $label) {
                    continue;
                }
                $labels[$c] = $group . ' ' . $label;
                break;
            }
        }
        return $labels;
    }

    /**
     * Remove columns that contain no value in any row.
     *
     * @param array<int,array<int,string>> $matrix
     * @param array<int,int>|null          $colMap filled with old column => new column
     * @return array<int,array<int,string>>
     */
    private function dropEmptyColumns(array $matrix, &$colMap = null) {
        $width = 0;
        foreach ($matrix as $row) {
            $width = max($width, count($row));
        }
        if ($width === 0) {
            return $matrix;
        }
        $keep = [];
        for ($c = 0; $c < $width; $c++) {
            foreach ($matrix as $row) {
                if (isset($row[$c]) && trim((string) $row[$c]) !== '') {
                    $keep[$c] = true;
                    break;
                }
            }
        }
        if (count($keep) === $width) {
            return $matrix;
        }
        $map = [];
        $next = 0;
        for ($c = 0; $c < $width; $c++) {
            if (isset($keep[$c])) {
                $map[$c] = $next++;
            }
        }
        $colMap = $map;
        $out = [];
        foreach ($matrix as $row) {
            $line = [];
            for ($c = 0; $c < $width; $c++) {
                if (isset($keep[$c])) {
                    $line[] = (isset($row[$c]) ? $row[$c] : '');
                }
            }
            $out[] = $line;
        }
        return $out;
    }

    /**
     * Pick the header row. Spreadsheets often start with a sparse title row
     * (merged cells, a year, a total) before the real column labels, so use
     * the first row that is mostly filled with distinct text rather than
     * numbers. A merged title repeated across the width is skipped too.
     *
     * @param array<int,array<int,string>> $matrix
     */
    private function detectHeaderRow(array $matrix, $width) {
        if ($width < 2) {
            return 0;
        }
        $look = min(count($matrix), 25);
        $minCells = max(2, (int) ceil($width / 2));

        for ($i = 0; $i < $look; $i++) {
            $values = [];
            foreach ($matrix[$i] as $v) {
                $v = trim((string) $v);
                if ($v !== '') {
                    $values[] = $v;
                }
            }
            $nonEmpty = count($values);
            if ($nonEmpty < $minCells) {
                continue;
            }
            $text = count(array_filter($values, static function ($v) { return !is_numeric(str_replace([',', ' '], '', $v)); }));
            if ($text * 2 < $nonEmpty) {
                continue;
            }
            // A title/group cell merged across many columns repeats the same
            // string; a real header row has mostly distinct labels.
            $distinct = count(array_unique($values));
            if ($distinct < max(2, (int) ceil($nonEmpty * 0.6))) {
                continue;
            }
            return $i;
        }

        // Fallback: the first row with any content at all.
        for ($i = 0; $i < $look; $i++) {
            foreach ($matrix[$i] as $v) {
                if (trim((string) $v) !== '') {
                    return $i;
                }
            }
        }
        return 0;
    }

    /* ------------------------------------------------------------ xlsx */

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function readXlsx($path) {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP zip extension is required to read .xlsx files.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open .xlsx archive: {$path}");
        }
        $this->xlsxZip = $zip;
        $this->xlsxSheetCache = [];
        $this->xlsxMemo = [];
        $this->xlsxBusy = [];
        $this->xlsxEngine = new XlsxFormulas(function ($sheet, $r, $c) { return $this->xlsxFormulaCell($sheet, $r, $c); });
        try {
            $this->xlsxShared = $this->xlsxSharedStrings($zip);
            $this->xlsxDateStyles = $this->xlsxDateStyles($zip);
            $this->xlsxSheetList = $this->xlsxSheets($zip);
            $wanted = (isset($this->options['sheet']) ? $this->options['sheet'] : null);
            // "all" is handled by import(); for a preview just show the first sheet.
            $sheet = ($wanted === 'all') ? ((isset($this->xlsxSheetList[0]) ? $this->xlsxSheetList[0] : null)) : $this->resolveSheet($this->xlsxSheetList, $wanted);
            if ($sheet === null) {
                throw new RuntimeException('No worksheets found inside the .xlsx workbook.');
            }
            $data = $this->xlsxSheetData((string) $sheet['name']);
            // Formula cells without a cached result are filled in place, and the
            // cells that do have one are checked against our own evaluation.
            $formulas = $this->xlsxFormulaLayer((string) $sheet['name'], $data);
        } finally {
            $zip->close();
            $this->xlsxZip = null;
            $this->xlsxEngine = null;
        }
        return $this->buildTable($data['values'], [
            'format'    => 'xlsx',
            'delimiter' => null,
            'encoding'  => 'UTF-8',
            'sheet'     => $sheet['name'],
            'sheets'    => array_map(static function (array $s) { return (string) $s['name']; }, $this->xlsxSheetList),
        ], $formulas);
    }

    /**
     * Ordered worksheet list from workbook.xml + relationships.
     *
     * @return array<int,array{name:string,path:string}>
     */
    private function xlsxSheets(ZipArchive $zip) {
        $wb = $zip->getFromName('xl/workbook.xml');
        if ($wb === false) {
            return [];
        }
        $dom = new DOMDocument();
        if (!@$dom->loadXML($wb)) {
            return [];
        }
        $targets = [];
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($rels !== false) {
            $rd = new DOMDocument();
            if (@$rd->loadXML($rels)) {
                foreach ($rd->getElementsByTagName('Relationship') as $rel) {
                    $targets[$rel->getAttribute('Id')] = $rel->getAttribute('Target');
                }
            }
        }
        $out = [];
        $fallback = 0;
        foreach ($dom->getElementsByTagName('sheet') as $sheet) {
            $name = $sheet->getAttribute('name');
            $rid = $sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            $target = (isset($targets[$rid]) ? $targets[$rid] : ('worksheets/sheet' . (++$fallback) . '.xml'));
            $out[] = [
                'name' => $name,
                'path' => str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . ltrim($target, '/'),
            ];
        }
        return $out;
    }

    /**
     * Pick a sheet by 1-based index or by name.
     *
     * @param array<int,array{name:string,path:string}> $sheets
     * @return array{name:string,path:string}|null
     */
    private function resolveSheet(array $sheets, $wanted) {
        if (!$sheets) {
            return null;
        }
        if ($wanted === null || $wanted === '' || $wanted === 'first' || $wanted === 0 || $wanted === '0') {
            return $sheets[0];
        }
        if (is_int($wanted) || (is_string($wanted) && preg_match('/^\d+$/', trim($wanted)) === 1)) {
            $index = max(1, (int) $wanted) - 1;
            if (!isset($sheets[$index])) {
                throw new RuntimeException('Sheet #' . $wanted . ' does not exist — the workbook has ' . count($sheets) . ' sheet(s).');
            }
            return $sheets[$index];
        }
        $needle = mb_strtolower(trim((string) $wanted), 'UTF-8');
        foreach ($sheets as $sheet) {
            if (mb_strtolower(trim($sheet['name']), 'UTF-8') === $needle) {
                return $sheet;
            }
        }
        throw new RuntimeException('Sheet "' . $wanted . '" not found. Available: ' . implode(', ', array_column($sheets, 'name')));
    }

    /** @return array<int,string> */
    private function xlsxSharedStrings(ZipArchive $zip) {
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
    private function xlsxDateStyles(ZipArchive $zip) {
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
                $isDate = ($id >= 14 && $id <= 22) || in_array($id, [45, 46, 47], true) || ((isset($custom[$id]) ? $custom[$id] : false));
                $styles[$i++] = $isDate;
            }
        }
        return $styles;
    }

    /** @return array<int,array<int,string>> */
    private function xlsxSheetToMatrix($xml, array $shared, array $dateStyles) {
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
            $hasFormula = false;
            foreach ($rowEl->getElementsByTagName('c') as $c) {
                $ref = $c->getAttribute('r');
                $col = $ref !== '' ? $this->xlsxColIndex($ref) : $autoCol;
                $autoCol = $col + 1;
                $type = $c->getAttribute('t');
                $style = (int) $c->getAttribute('s');
                $vEl = $c->getElementsByTagName('v')->item(0);
                $val = $vEl ? $vEl->textContent : '';
                if ($vEl === null && $c->getElementsByTagName('f')->item(0) !== null) {
                    // A formula whose result Excel did not cache: the cell is
                    // empty for now, but the row must survive so the formula
                    // layer can fill it instead of dropping the whole row.
                    $hasFormula = true;
                }
                if ($type === 's') {
                    $val = (isset($shared[(int) $val]) ? $shared[(int) $val] : '');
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
            // Excel writes style-only cells (no <v>) far below the data, which
            // would otherwise turn a 45-row report into 1000+ blank rows.
            $hasValue = $hasFormula;
            foreach ($cells as $v) {
                if (trim((string) $v) !== '') {
                    $hasValue = true;
                    break;
                }
            }
            if ($hasValue) {
                $rows[$rowIndex] = $cells;
            }
        }
        if (!$rows) {
            return [];
        }

        // Excel keeps only the top-left value of a merged range. Spread it
        // across the range: grouped headers (months under one title) and
        // merged category cells then survive as ordinary flat values.
        foreach ($dom->getElementsByTagName('mergeCell') as $merge) {
            $ref = $merge->getAttribute('ref');
            if (!preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/i', $ref, $m)) {
                continue;
            }
            $r1 = (int) $m[2] - 1;
            $r2 = (int) $m[4] - 1;
            $c1 = $this->xlsxColIndex($m[1]);
            $c2 = $this->xlsxColIndex($m[3]);
            $value = (isset($rows[$r1][$c1]) ? $rows[$r1][$c1] : '');
            if ($value === '') {
                continue;
            }
            for ($r = $r1; $r <= $r2; $r++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    if (!isset($rows[$r][$c]) || $rows[$r][$c] === '') {
                        $rows[$r][$c] = $value;
                    }
                }
            }
        }

        $maxRow = max(array_keys($rows));
        $maxCol = 0;
        foreach ($rows as $cells) {
            $maxCol = max($maxCol, max(array_keys($cells)));
        }
        $matrix = [];
        for ($i = 0; $i <= $maxRow; $i++) {
            $row = [];
            for ($c = 0; $c <= $maxCol; $c++) {
                $row[] = (isset($rows[$i][$c]) ? $rows[$i][$c] : '');
            }
            $matrix[] = $row;
        }
        return $matrix;
    }

    private function xlsxColIndex($ref) {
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

    private function xlsxSerialToDate($serial) {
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

    /* --------------------------------------------------------- xlsx formulas */

    /**
     * Values and formulas of one worksheet, parsed once per workbook.
     *
     * @return array{values:array<int,array<int,string>>,formulas:array<int,array<int,string>>}
     */
    private function xlsxSheetData($name) {
        $key = mb_strtolower(trim($name), 'UTF-8');
        if (isset($this->xlsxSheetCache[$key])) {
            return $this->xlsxSheetCache[$key];
        }
        if ($this->xlsxZip === null) {
            throw new RuntimeException('No open workbook while reading sheet "' . $name . '".');
        }
        $path = null;
        foreach ($this->xlsxSheetList as $sheet) {
            if (mb_strtolower(trim((string) $sheet['name']), 'UTF-8') === $key) {
                $path = (string) $sheet['path'];
                break;
            }
        }
        if ($path === null) {
            throw new RuntimeException('Sheet "' . $name . '" not found inside the .xlsx workbook.');
        }
        $xml = $this->xlsxZip->getFromName($path);
        if ($xml === false) {
            throw new RuntimeException("Worksheet not found inside .xlsx ({$path}).");
        }
        return $this->xlsxSheetCache[$key] = [
            'values'   => $this->xlsxSheetToMatrix($xml, $this->xlsxShared, $this->xlsxDateStyles),
            'formulas' => $this->xlsxSheetFormulas($xml),
        ];
    }

    /**
     * Formula text of every formula cell, keyed by 0-based row/column.
     * Cells of a shared formula only carry an index — the text lives on the
     * master cell and relative refs shift with the distance from it.
     *
     * @return array<int,array<int,string>>
     */
    private function xlsxSheetFormulas($xml) {
        $dom = new DOMDocument();
        if (!@$dom->loadXML($xml)) {
            return [];
        }
        /** @var array<string,array{row:int,col:int,text:string}> $masters */
        $masters = [];
        $pending = [];
        $out = [];
        $autoRow = 0;
        foreach ($dom->getElementsByTagName('row') as $rowEl) {
            $rowNumber = (int) $rowEl->getAttribute('r');
            $rowIndex = $rowNumber > 0 ? $rowNumber - 1 : $autoRow;
            $autoRow = $rowIndex + 1;
            $autoCol = 0;
            foreach ($rowEl->getElementsByTagName('c') as $cell) {
                $ref = $cell->getAttribute('r');
                $col = $ref !== '' ? $this->xlsxColIndex($ref) : $autoCol;
                $autoCol = $col + 1;
                $fEl = $cell->getElementsByTagName('f')->item(0);
                if ($fEl === null) {
                    continue;
                }
                $text = trim($fEl->textContent);
                $shared = $fEl->getAttribute('t') === 'shared';
                if ($shared && $text === '') {
                    $pending[] = ['si' => $fEl->getAttribute('si'), 'row' => $rowIndex, 'col' => $col];
                    continue;
                }
                if ($shared) {
                    $masters[$fEl->getAttribute('si')] = ['row' => $rowIndex, 'col' => $col, 'text' => $text];
                }
                $out[$rowIndex][$col] = $text;
            }
        }
        foreach ($pending as $child) {
            $master = (isset($masters[$child['si']]) ? $masters[$child['si']] : null);
            if ($master === null) {
                continue;
            }
            $out[$child['row']][$child['col']] = XlsxFormulas::shift(
                $master['text'],
                $child['row'] - $master['row'],
                $child['col'] - $master['col']
            );
        }
        ksort($out);
        return $out;
    }

    /**
     * Evaluate the sheet's formulas and fill the cells Excel left without a
     * cached result, so a formula-only workbook imports with numbers instead
     * of blanks. Cached values stay authoritative — our result only replaces
     * them when Excel wrote none, and differences are reported.
     *
     * @param array{values:array<int,array<int,string>>,formulas:array<int,array<int,string>>} $data filled in place
     * @return array{cells:array<int,array<int,string>>,records:array<int,array<string,mixed>>,stats:array<string,mixed>}
     */
    private function xlsxFormulaLayer($sheetName, array &$data) {
        $records = [];
        $mismatches = [];
        $failures = [];
        $stats = ['total' => 0, 'computed' => 0, 'matched' => 0, 'filled' => 0, 'unsupported' => 0, 'failed' => 0];
        foreach ($data['formulas'] as $row => $columns) {
            foreach ($columns as $col => $formula) {
                $stats['total']++;
                $ref = XlsxFormulas::colName((int) $col) . ((int) $row + 1);
                $expr = str_starts_with($formula, '=') ? $formula : '=' . $formula;
                $cached = trim((string) ((isset($data['values'][$row][$col]) ? $data['values'][$row][$col] : '')));
                $record = [
                    'ref'     => $ref,
                    'formula' => $expr,
                    'excel'   => $cached,
                    'php'     => null,
                    'source'  => $cached !== '' ? 'excel' : null,
                    'error'   => null,
                ];

                if ($formula === '' || str_starts_with($formula, '#')) {
                    $stats['failed']++;
                    $record['error'] = '#REF!';
                    $failures[] = $ref . ' ' . $expr;
                    $records[] = $record;
                    continue;
                }
                if (!$this->xlsxEngine->supported($formula)) {
                    // A function this engine does not know: keep Excel's value.
                    $stats['unsupported']++;
                    $record['error'] = 'unsupported';
                    $records[] = $record;
                    continue;
                }
                $result = $this->xlsxEngine->evaluate($formula, $sheetName);
                if ($result['ok'] !== true) {
                    $stats['failed']++;
                    $record['error'] = (string) $result['error'];
                    $failures[] = $ref . ' ' . $expr . ' → ' . $result['error'];
                    $records[] = $record;
                    continue;
                }

                $value = $this->xlsxNumberText($result['value']);
                $stats['computed']++;
                $record['php'] = $value;
                if ($cached === '') {
                    $data['values'][$row][$col] = $value;
                    $stats['filled']++;
                    $record['source'] = 'php';
                } elseif ($this->xlsxNumbersAgree($cached, $value)) {
                    $stats['matched']++;
                } else {
                    $record['error'] = 'differs';
                    $mismatches[] = ['ref' => $ref, 'excel' => $cached, 'php' => $value];
                }
                $records[] = $record;
            }
        }
        $stats['mismatched'] = count($mismatches);
        $stats['mismatches'] = array_slice($mismatches, 0, 20);
        $stats['failures'] = array_slice($failures, 0, 20);
        $stats['supported'] = array_keys(XlsxFormulas::supportedFunctions());

        return [
            'cells'    => $data['formulas'],
            'records'  => $records,
            'stats'    => $stats,
            'external' => $this->xlsxExternalSheets($sheetName, $data['formulas']),
        ];
    }

    /**
     * Cells formulas read from *other* worksheets, so a viewer can evaluate
     * those references in the browser instead of falling back to Excel's cached
     * number. A sheet is carried only when every referenced cell resolves —
     * half a sheet would produce a wrong total silently.
     *
     * @param array<int,array<int,string>> $formulas worksheet row => col => formula
     * @return array<string,array<string,string>> sheet name => 'A1' => value
     */
    private function xlsxExternalSheets($sheetName, array $formulas) {
        if ($this->xlsxEngine === null) {
            return [];
        }
        $wanted = [];   // canonical sheet => A1 => true
        $broken = [];   // canonical sheet => true (too big, or a cell that failed)
        $canonical = []; // name as written => canonical name, or null when unknown
        $budget = 4000;  // cells carried for the viewer, across all sheets
        foreach ($formulas as $columns) {
            foreach ($columns as $formula) {
                foreach ($this->xlsxEngine->sheetRefs((string) $formula) as $ref) {
                    $written = $ref['sheet'];
                    if (!array_key_exists($written, $canonical)) {
                        try {
                            $canonical[$written] = $this->xlsxCanonicalSheet($written);
                        } catch (XlsxFormulaError $e) {
                            $canonical[$written] = null;
                        }
                    }
                    // The imported sheet's own cells are already in the table.
                    if ($canonical[$written] === null || $canonical[$written] === $sheetName) {
                        continue;
                    }
                    $name = $canonical[$written];
                    $cells = self::xlsxExpandRefs($ref['a'], $ref['b'], max($budget, 1));
                    if ($cells === null) {
                        $broken[$name] = true;
                        continue;
                    }
                    foreach ($cells as $a1) {
                        if (isset($wanted[$name][$a1])) {
                            continue;
                        }
                        if ($budget <= 0) {
                            $broken[$name] = true;
                            break;
                        }
                        $wanted[$name][$a1] = true;
                        $budget--;
                    }
                }
            }
        }
        $out = [];
        foreach ($wanted as $name => $cells) {
            if (!empty($broken[$name])) {
                continue;
            }
            $values = [];
            foreach (array_keys($cells) as $a1) {
                list($row, $col) = self::xlsxRefRC($a1);
                try {
                    $values[$a1] = $this->xlsxNumberText($this->xlsxFormulaCell($name, $row, $col));
                } catch (Exception $e) {
                    $values = [];
                    break;
                }
            }
            if ($values) {
                $out[$name] = $values;
            }
        }
        return $out;
    }

    /** 0-based row and column of an A1 reference, or [0,0] when unreadable. */
    private static function xlsxRefRC($ref) {
        if (preg_match('/^([A-Z]{1,3})([0-9]{1,7})$/', strtoupper($ref), $m) !== 1) {
            return [0, 0];
        }
        return [(int) $m[2] - 1, XlsxFormulas::colIndex($m[1])];
    }

    /**
     * Every cell of an A1 rectangle, or null when it holds more than $budget
     * cells (a whole-column reference, say) so the caller can skip that sheet.
     *
     * @return list<string>|null
     */
    private static function xlsxExpandRefs($a, $b, $budget) {
        list($r0, $c0) = self::xlsxRefRC($a);
        list($r1, $c1) = self::xlsxRefRC((isset($b) ? $b : $a));
        $rows = abs($r1 - $r0) + 1;
        $cols = abs($c1 - $c0) + 1;
        if ($rows * $cols > $budget) {
            return null;
        }
        $out = [];
        for ($row = min($r0, $r1); $row <= max($r0, $r1); $row++) {
            for ($col = min($c0, $c1); $col <= max($c0, $c1); $col++) {
                $out[] = XlsxFormulas::colName($col) . ($row + 1);
            }
        }
        return $out;
    }

    /** Value of one cell while evaluating formulas: cached value, else computed. */
    private function xlsxFormulaCell($sheet, $row, $col) {
        $name = $this->xlsxCanonicalSheet($sheet);
        $key = mb_strtolower($name, 'UTF-8') . '!' . $row . ',' . $col;
        if (array_key_exists($key, $this->xlsxMemo)) {
            return $this->xlsxMemo[$key];
        }
        $data = $this->xlsxSheetData($name);
        $cached = trim((string) ((isset($data['values'][$row][$col]) ? $data['values'][$row][$col] : '')));
        if ($cached !== '') {
            return $this->xlsxMemo[$key] = $cached;
        }
        $formula = (isset($data['formulas'][$row][$col]) ? $data['formulas'][$row][$col] : '');
        if ($formula === '' || str_starts_with($formula, '#')) {
            return '';
        }
        if (isset($this->xlsxBusy[$key])) {
            throw new XlsxFormulaError('#CIRC!');
        }
        $this->xlsxBusy[$key] = true;
        try {
            if (!$this->xlsxEngine->supported($formula)) {
                throw new XlsxFormulaError('#NAME?');
            }
            $result = $this->xlsxEngine->evaluate($formula, $name);
            if ($result['ok'] !== true) {
                throw new XlsxFormulaError((string) $result['error']);
            }
            return $this->xlsxMemo[$key] = $this->xlsxNumberText($result['value']);
        } finally {
            unset($this->xlsxBusy[$key]);
        }
    }

    /** Workbook sheet name as written, matched case- and space-insensitively. */
    private function xlsxCanonicalSheet($name) {
        $key = mb_strtolower(trim($name), 'UTF-8');
        foreach ($this->xlsxSheetList as $sheet) {
            if (mb_strtolower(trim((string) $sheet['name']), 'UTF-8') === $key) {
                return (string) $sheet['name'];
            }
        }
        throw new XlsxFormulaError('#REF!');
    }

    /** Render a computed value the way a spreadsheet cell would show it. */
    private function xlsxNumberText($value) {
        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }
        if (is_string($value)) {
            return $value;
        }
        if (!is_int($value) && !is_float($value)) {
            return (string) $value;
        }
        $float = (float) $value;
        if (is_nan($float) || is_infinite($float)) {
            return '';
        }
        if (floor($float) === $float && abs($float) < 1.0e15) {
            return (string) (int) $float;
        }
        $text = rtrim(rtrim(number_format($float, 10, '.', ''), '0'), '.');
        return $text === '' || $text === '-' ? '0' : $text;
    }

    /** Compare our result with Excel's cached number (tolerance for rounding). */
    private function xlsxNumbersAgree($cached, $computed) {
        if ($cached === $computed) {
            return true;
        }
        if (!is_numeric($cached) || !is_numeric($computed)) {
            return false;
        }
        $a = (float) $cached;
        $b = (float) $computed;
        return abs($a - $b) <= max(1.0e-6, abs($a) * 1.0e-9);
    }

    /* ------------------------------------------------------------- ods */

    /** @return array{0: array<int,string>, 1: array<int,array<int,string>>, 2: array<string,string>} */
    private function readOds($path) {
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
    private function readJson($path) {
        $content = (string) file_get_contents($path);
        $content = (($__c = preg_replace('/^\xEF\xBB\xBF/', '', $content)) !== null ? $__c : $content);
        $data = json_decode($content, true);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid JSON: ' . json_last_error_msg());
        }
        $matrix = [];
        $isList = array_is_list($data);
        $first = (isset($data[0]) ? $data[0] : null);

        if ($isList && is_array($first) && !array_is_list($first)) {
            // array of objects
            $keys = array_keys($first);
            $matrix[] = array_map(static function ($k) { return (string) $k; }, $keys);
            foreach ($data as $obj) {
                $row = [];
                foreach ($keys as $k) {
                    $row[] = $this->scalar((isset($obj[$k]) ? $obj[$k] : ''));
                }
                $matrix[] = $row;
            }
        } elseif ($isList && is_array($first)) {
            // array of arrays
            foreach ($data as $r) {
                $matrix[] = array_map(function ($v) { return $this->scalar($v); }, is_array($r) ? $r : [$r]);
            }
        } elseif (!$isList) {
            // single object / key => value
            $matrix[] = array_map(static function ($k) { return (string) $k; }, array_keys($data));
            $matrix[] = array_map(function ($v) { return $this->scalar($v); }, array_values($data));
        } else {
            throw new RuntimeException('Unsupported JSON shape (expected array of objects or arrays).');
        }

        return $this->buildTable($matrix, ['format' => 'json', 'delimiter' => null, 'encoding' => 'UTF-8']);
    }

    /** @param mixed $v */
    private function scalar($v) {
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

    private function detectDelimiter($content) {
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

    private function detectEncoding($content) {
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
    private function normalizeHeaders(array $raw) {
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

    private function sanitizeIdentifier($name) {
        $name = (($__c = preg_replace('/^\xEF\xBB\xBF/', '', $name)) !== null ? $__c : $name);
        $name = trim($name);
        $name = mb_strtolower($name, 'UTF-8');
        // Keep letters, combining marks and digits from any script: Thai
        // headers must survive instead of collapsing into column_1, column_2.
        $name = (($__c = preg_replace('/[^\p{L}\p{M}\p{N}_]+/u', '_', $name)) !== null ? $__c : '');
        $name = trim($name, '_');
        if ($name === '') {
            return '';
        }
        if (preg_match('/^[0-9]/', $name) === 1) {
            $name = 'c_' . $name;
        }
        // MySQL identifiers max out at 64 characters; leave room for _2 dedupe.
        $name = mb_substr($name, 0, 60, 'UTF-8');
        return rtrim($name, '_');
    }

    /* ============================================================ schema */

    /** @param array<int,array<int,string>> $rows */
    private function buildColumns(array $headers, array $rows) {
        $sampleLimit = max(1, (int) $this->options['sampleRows']);
        $columns = [];
        foreach ($headers as $index => $name) {
            $values = [];
            $count = 0;
            foreach ($rows as $row) {
                $values[] = (isset($row[$index]) ? $row[$index] : '');
                if (++$count >= $sampleLimit) {
                    break;
                }
            }
            $inferred = $this->detectColumnType($values);
            $columns[] = [
                'name'     => $name,
                'label'    => (isset($this->labels[$index]) ? $this->labels[$index] : ''),
                'type'     => $inferred['type'],
                'sqlType'  => $this->sqlType($inferred, (string) $this->options['dialect']),
                'length'   => (isset($inferred['length']) ? $inferred['length'] : null),
                'position' => $index,
            ];
        }
        return $columns;
    }

    /** @param array<int,string> $values */
    public function detectColumnType(array $values) {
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

    private function sqlType(array $inferred, $dialect) {
        $type = $inferred['type'];
        if ($dialect === 'sqlite') {
            return call_user_func(function ($__mv) {
            switch ($__mv) {
                case 'INT':
                case 'BIGINT':
                case 'BOOLEAN':
                    return 'INTEGER';
                case 'DECIMAL':
                case 'DOUBLE':
                    return 'NUMERIC';
                case 'DATE':
                case 'DATETIME':
                case 'TIME':
                    return 'TEXT';
                default: return 'TEXT';
            }
            return null;
        }, $type);
        }
        return call_user_func(function ($__mv) use ($inferred) {
            switch ($__mv) {
                case 'INT':
                    return 'INT';
                case 'BIGINT':
                    return 'BIGINT';
                case 'DECIMAL':
                    return 'DECIMAL(18,6)';
                case 'DOUBLE':
                    return 'DOUBLE';
                case 'BOOLEAN':
                    return 'TINYINT(1)';
                case 'DATE':
                    return 'DATE';
                case 'DATETIME':
                    return 'DATETIME';
                case 'TIME':
                    return 'TIME';
                case 'TEXT':
                    return 'TEXT';
                default: return 'VARCHAR(' . (int) ((isset($inferred['length']) ? $inferred['length'] : 255)) . ')';
            }
            return null;
        }, $type);
    }

    /** Build the CREATE TABLE statement for the current dialect. */
    public function createTableSql(array $columns) {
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

    public function insertSql(array $columns, $rowCount) {
        $cols = implode(', ', array_map([$this, 'q'], $columns));
        $tuple = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        return 'INSERT INTO ' . $this->q((string) $this->options['table']) . " ({$cols}) VALUES "
            . implode(', ', array_fill(0, $rowCount, $tuple));
    }

    /* ============================================================ helpers */

    private function prepareTable($ddl) {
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

    private function tableExists($table) {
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

    private function castValue($value, $type)
    {
        if ($value === null) {
            return null;
        }
        $v = trim((string) $value);
        if ($v === '' || in_array($v, $this->options['nullValues'], true)) {
            return null;
        }
        return call_user_func(function ($__mv) use ($v) {
            switch ($__mv) {
                case 'INT':
                case 'BIGINT':
                    return (int) $v;
                case 'DECIMAL':
                case 'DOUBLE':
                    return (float) $v;
                case 'BOOLEAN':
                    return in_array(strtolower($v), ['true', 'yes', 'y', '1'], true) ? 1 : 0;
                default: return $v;
            }
            return null;
        }, $type);
    }

    /** @param array<int,string> $row */
    private function isBlankRow(array $row, array $headers) {
        foreach ($row as $cell) {
            $cell = trim((string) $cell);
            if ($cell !== '' && !in_array($cell, $this->options['nullValues'], true)) {
                return false;
            }
        }
        return true;
    }

    private function q($identifier) {
        $dialect = (string) $this->options['dialect'];
        if ($dialect === 'sqlite') {
            return '"' . str_replace('"', '""', $identifier) . '"';
        }
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}
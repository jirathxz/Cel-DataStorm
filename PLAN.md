# แผนงาน (Plan) — LIB-DataStorm
## Responsive (Mobile/Tablet) + Icon System + Visual Hierarchy

สถานะ: **ดำเนินการเสร็จแล้ว (P1–P7)** ✅
สไตล์ไอคอน: SVG stroke (Lucide/Feather) · Theme: dark เป็นค่าเริ่มต้น + ปุ่มสลับ
ขอบเขต: `src/css/*`, `src/js/*`, `src/icons/*`, `php/DataStorm.php`, `index.html`, docs

> สรุปผล: เพิ่ม icon sprite 54 ไอคอน (ฝังใน `dist/datastorm.js` + ไฟล์เดี่ยว), responsive
> utilities/breakpoints (sm/md/lg) พร้อม grid ยุบอัตโนมัติ, touch target ≥44px, dialog
> bottom-sheet บนมือถือ, `100dvh` + safe-area, typographic roles + elevation scale,
> และ PHP helper `DataStorm::icon()` / `DataStorm::sprite()`

## รอบที่ 2 — No Shadow + Charts (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

**A. Make No Shadow (flat)**
- ตั้ง `--ds-elevation-1…4` และ `--ds-shadow-*` เป็น `none` ทั้งหมด (คงไว้เพื่อ API stability)
- เอา `box-shadow` ออกทุกจุด: ปุ่ม outline, แบดจ์ outline, การ์ด, input/textarea/select,
  checkbox/radio, switch, avatar-group, ตัวคั่นตาราง, tab ที่ active, dialog, dropdown, toast
- เปลี่ยน focus ring จาก `box-shadow` → **`outline`** (`--ds-focus-ring`, `--ds-focus-offset`)
- องค์ประกอบลอย (dialog/dropdown/toast) ยกระดับด้วย **surface-3** แทนเงา
- utility `.ds-shadow*` เหลือเป็น no-op

**B. Charts & data analysis / presentation**
- ใหม่: `src/js/charts.js` + `src/css/charts.css`
- ชนิดกราฟ: **bar · hbar · line · area · donut/pie · sparkline · gauge**
- palette `--ds-chart-1…8`, grid/axis tokens
- คอมโพเนนต์พรีเซนต์: `.ds-kpi-grid`, `.ds-dashboard(--wide)`, `.ds-stat`, `.ds-chart-card`, `.ds-legend`
- declarative `[data-ds="chart"]` + `data-chart-type` / `data-chart` / `data-chart-options`
- PHP: `DataStorm::chart()`, `stat()`, `legend()`, `chartCard()`
- เดโมเพิ่มเซกชัน “Data analysis & dashboard” (KPI 4 ใบ + 6 กราฟ)

## รอบที่ 3 — Excel-like Sheet + formula engine (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

- ใหม่: `src/js/sheet.js` + `src/css/sheet.css`
- ตารางแก้ไขได้แบบ Excel: หัวคอลัมน์ A,B,C… / หัวแถว 1,2,3… (sticky), formula bar,
  แก้ในเซลล์ (พิมพ์แล้วแทนที่ทันที / Enter / F2), status bar แสดง Sum·Avg·Count·Min·Max ของ selection
- **Formula engine** (เขียนเอง ไม่พึ่ง lib): refs `A1`/`$A$1`, ranges `A1:B3`,
  ops `+ - * / ^ %`, concat `&`, เปรียบเทียบ `= <> < > <= >=`
- ฟังก์ชัน ~40: SUM, AVERAGE, COUNT, COUNTA, MIN, MAX, MEDIAN, PRODUCT, STDEV,
  ROUND/ROUNDUP/ROUNDDOWN, ABS, SQRT, POWER, INT, MOD, SIGN, EXP, LN, LOG, PI,
  IF, IFERROR, AND, OR, NOT, CONCAT, LEN, UPPER, LOWER, TRIM, LEFT, RIGHT, MID,
  SUMIF, COUNTIF, TODAY, NOW
- ตรวจจับวงจร (`#CIRC!`) + คำนวณใหม่ตาม dependency + จัดการ error (#DIV/0! ฯลฯ)
- คัดลอก/วางช่วง (TSV) ด้วย Ctrl+C / Ctrl+V, เลือกช่วงด้วย Shift+ลูกศร/ลาก
- PHP: `DataStorm::sheet($data, $options)`
- declarative: `[data-ds="sheet"]` + `data-sheet='{...}'`
- เดโมเพิ่มเซกชัน “Spreadsheet & functions” พร้อมรายการฟังก์ชันและคีย์ลัด
- **บั๊กที่เจอและแก้จากเทสต์:** (1) `nums()` ใช้ array เดียวกันซ้ำทำให้ค่าทวีคูณ
  (2) ฟังก์ชันแบบหลายอาร์กิวเมนต์ (SUM/CONCAT/AND…) อ่านแค่ argument แรก

## รอบที่ 4 — CSV → MySQL (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

- `php/CsvToMysql.php` — คลาส import CSV→MySQL: auto-detect delimiter/encoding,
  normalize header, infer type, สร้าง DDL, bulk insert แบบ prepared + transaction
- `php/csv2mysql.php` — CLI (`--file --table --mode --delimiter --pk --dry-run`)
- `php/csv-import.php` — เว็บ UI (DataStorm-styled) อัปโหลด + preview + import
- `php/tests/CsvToMysqlTest.php` — **49 assertions ผ่านทั้งหมด** (ทดสอบด้วย SQLite
  in-memory จึงไม่ต้องมี MySQL server)
- `examples/people.csv` — ไฟล์ตัวอย่าง (มี quoted comma + multiline field + ค่าว่าง)
- รองรับ mode `fail|drop|truncate|append`, `dialect` mysql|sqlite
- **บั๊กที่เจอและแก้:** MySQL ต้องมี `PRIMARY KEY (id)` เมื่อเพิ่ม synthetic
  `AUTO_INCREMENT` id (เดิมไม่มี → MySQL จะ error)

## รอบที่ 5 — XLSX/ODS/JSON + MariaDB/phpMyAdmin (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

- **รองรับหลายฟอร์แมต:** CSV, TSV, **XLSX** (shared strings, boolean, แปลง date
  serial → วันที่จริง), **ODS** (LibreOffice), **JSON** (array of objects/arrays)
  เลือกอัตโนมัติจากนามสกุลไฟล์ หรือ `--format`
- **ติดตั้ง MariaDB 13.1** (bind 127.0.0.1:3306) + **phpMyAdmin 5.2** (php -S :9091)
  พร้อม user `datastorm` + DB `datastorm`
- **ทดสอบ end-to-end จริงกับ MariaDB:** import xlsx(2), csv(4), json(3) แล้ว query
  ผ่าน `mariadb` client สำเร็จ; phpMyAdmin login ผ่าน (302 → เห็น DB)
- เทสต์รวม **71 assertions ผ่าน** (เพิ่ม xlsx/ods/json/tsv + import xlsx เข้า SQLite)
- scripts: `~/start-db.sh`, `~/stop-db.sh`, credentials `~/mysql-credentials.txt`
- **บั๊กที่เจอและแก้:** `SHOW TABLES LIKE ?` ใช้ placeholder ไม่ได้เมื่อเปิด native
  prepared statements (`EMULATE_PREPARES=false`) → เปลี่ยนไปใช้ `information_schema`

## รอบที่ 6 — Import workspace (หน้าเว็บ + list) (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

- `php/imports.php` — หน้าเว็บ workspace: อัปโหลด/แปลง → **บันทึกเป็น list**
  อัตโนมัติ แสดงเป็น **ตารางให้เลือก** (Table/Format/Rows/Cols/Status/Created)
- เลือกแถว → หน้า viewer แสดง **ข้อมูลจริงจาก MySQL** (live, LIMIT 50) + schema + DDL
  (ถ้าไม่มี DB จะใช้ preview ที่บันทึกไว้)
- `php/ImportStore.php` — registry แบบ JSON (`php/storage/imports.json`, gitignored)
  รองรับ add/get/list/delete (atomic write)
- ปุ่ม Select / Delete / Open in phpMyAdmin, KPI stats, รองรับ dark/light
- ทดสอบจริงกับ MariaDB: import CSV/XLSX/JSON → เข้า list → เลือกดูข้อมูล live → ลบได้
- ตรวจด้วย headless Chromium: หน้า list + detail เรนเดอร์ถูกต้อง

## รอบที่ 7 — XLSX หลายชีต / merged cells (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

- **อ่านได้ทุกชีต:** `--sheet=NAME|N|all` (CLI) และตัวเลือก **Worksheet** ในหน้าเว็บ
  (`php/sheets.php` ใช้เติมรายชื่อชีต); `all` = แยกตารางต่อชีต (`stats_2569`, …)
- **merged cells ขยายค่า** (`D1:O1`, `P1:P2`, category merges) ก่อนตรวจหัวตาราง
  → หัวคอลัมน์เป็นชื่อเดือนจริง ไม่ใช่ `column_1…`
- **หัวตารางหลายชั้น:** เติมช่องว่างจากแถวบน (group label) + ใส่ prefix กลุ่มเมื่อ
  ชื่อซ้ำ (เดือนของสองปีงบประมาณ)
- **ตัดแถวว่างปลอม:** เซลล์ที่มีแต่ style (ไม่มี `<v>`) ไม่กลายเป็นแถวข้อมูล —
  ไฟล์ 1000+ แถวที่ Excel ใส่ style ไว้ล่างข้อมูลเหลือ 45 แถวจริง
- **คอลัมน์ spacer ว่าง** (A/B) ถูกตัดอัตโนมัติสำหรับ xlsx/ods
- ทดสอบกับไฟล์จริง `รายงานสถิติการให้บริการ สวก.ประจำปี.xlsx` (9 ชีต, 2561–2569):
  เข้า MariaDB ครบทุกชีต (45/43/40/39/40/27/18/16/55 แถว) และเรียกผ่านหน้าเว็บได้
- เทสต์รวม **104 assertions ผ่าน**

---

## รอบที่ 8 — สูตรจากไฟล์ Excel (SUM และสูตรคำนวณ) (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

- **อ่านสูตรจริงจาก `.xlsx`** ไม่ใช่แค่ค่าที่ Excel cache ไว้: `SUM`, บวกลบคูณหาร
  (`+ - * / ^ %`, `&`), อ้าง `$A$1` (ล็อกแถว/คอลัมน์), ช่วง `A1:B3`, และอ้างข้ามชีต
  (`=SUM('ประจำปี 2568'!M3:O3)`)
- **Shared formulas:** Excel เก็บสูตรครั้งเดียวแล้วเลื่อน ref ต่อแถว — ตัว import
  ขยายให้ครบทุกเซลล์ (`XlsxFormulas::shift`)
- **ฐานข้อมูลยังเก็บค่าเดียวเหมือนเดิม:** มี cache ของ Excel ก็ใช้ค่านั้น ถ้าไม่มี
  (สูตรที่ Excel ยังไม่เคยคำนวณ) PHP คำนวณให้ — โครงสร้างตาราง/ชนิดคอลัมน์/DDL ไม่เปลี่ยน
- **ตรวจกับ Excel:** เทียบผลที่คำนวณกับค่า cache (`matched`), รายงาน `mismatched`
  และสูตรที่คำนวณไม่ได้ (`failed`); ฟังก์ชันที่ยังไม่รองรับ (เช่น `SLOPE`)
  ใช้ค่าจาก Excel และรายงานเป็น `unsupported` — ไม่เงียบหาย
- **เอาต์พุต:** `formulas` (แถว/คอลัมน์ → `=สูตร`), `formulaRecords`, `formulaStats`;
  CLI พิมพ์บรรทัด `Formulas: …` ต่อตาราง
- **หน้าเว็บ import workspace:** badge `Formulas: N`, สรุปผลเหนือตาราง, เซลล์สูตร
  ถูกไฮไลต์ + คลิกแล้วเห็นสูตรใน formula bar, เตือนเมื่อผลไม่ตรงกับ Excel
- **เทสต์:** `php/tests/CsvToMysqlTest.php` = **139 assertions ผ่าน**
  (fixture `examples/formulas.xlsx`), ตรวจกับไฟล์จริง 9 ชีต → สูตรตรงกับ Excel
  ทุกชีตที่ทดสอบ (139/139, 129/129, 156/156 เซลล์)

---

## รอบที่ 9 — ตาราง 2 โหมด: Read / Write (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

- **`mode` ในตาราง:** `DataStorm.sheet(el, { mode: 'read' | 'write' })` และ
  `DataStorm::sheet($rows, ['mode' => 'read'])`; `readOnly: true` ยังใช้ได้
  เป็นคำย่อของ `mode: 'read'`
- **สลับสด ๆ:** `sheet.setMode('write')` / `getMode()` ไม่ต้องสร้างตารางใหม่
  (`applyMode()` อัปเดตคลาส, `aria-readonly`, readOnly ของ formula bar และเรียก
  `onModeChange`)
- **โหมด read:** ดูค่าอย่างเดียว — พิมพ์, paste, Delete, F2/dblclick และแก้ใน
  formula bar ถูกปฏิเสธทั้งหมด (formula bar แสดงสูตรที่ import มา)
- **โหมด write:** แก้ค่าได้เต็มรูปแบบพร้อมคำนวณสูตรใหม่ (ค่าเริ่มต้น) —
  **แก้ในเบราว์เซอร์เท่านั้น ไม่เขียนกลับลง MySQL** (ค่าจริงในตารางมาจาก DB,
  แก้ถาวรใช้ phpMyAdmin)
- **ไม่ชุบสูตรเก่าขึ้นมาคำนวณ (แก้ในรอบที่ 10):** annotation จากไฟล์ใช้พิกัดของ
  workbook ซึ่งไม่ตรงกับตาราง (มีคอลัมน์ `id` นำหน้า) — รอบนี้จึงยังไม่คำนวณใหม่
  แก้เซลล์จะทิ้ง annotation ของเซลล์นั้น ส่วนสูตรที่พิมพ์เองคิดตามพิกัดของตาราง
- **หน้า import workspace:** ปุ่ม `Read | Write` บนการ์ด Data (`.ds-tabs__list`
  เดิม, `role="group"` + `aria-pressed`) + ข้อความเตือนตอนอยู่โหมด write
- **เทสต์:** `CsvToMysqlTest.php` **147 assertions ผ่าน**; ตรวจหน้าเว็บที่ PHP
  เรนเดอร์จริงด้วย DOM shim (`sheet-check.mjs`) — หน้าที่มีสูตร 139 เซลล์ 33/33,
  หน้า fixture 46/46 (ตัวเลขชุดนี้ของรอบที่ 9 ก่อนชุบสูตรจริง)

---

## รอบที่ 10 — Write = ใบงานจริง: สูตรจาก Excel คำนวณสด (เพิ่มเติม)

สถานะ: **เสร็จแล้ว** ✅

โจทย์: "Write ต้องจัดการพวก function และอัปเดตแบบ realtime กับใช้งานได้จริง
และตอน Write ห้ามเปลี่ยนสูตร function เป็นตัวเลข"

- **แปลพิกัดสูตร (`rebase`):** PHP เก็บ `formula_row_base` (แถว worksheet ของ
  ตารางแถวแรก) + `formula_col_map` (คอลัมน์ worksheet → คอลัมน์ตาราง) ไว้ตั้งแต่
  ตอน import; `imports.php` แปลงเป็น `{rowShift, cols}` แล้วส่งให้ตาราง
  (แถวแรกของ grid เป็นหัวตาราง → `rowShift = 2 - rowBase`; คอลัมน์จับคู่ **ตามชื่อ**
  เผื่อกรณี view มีคอลัมน์ `id` นำหน้า)
- **ชุบสูตรตอนกด Write ครั้งแรก:** `seedFormulas()` แปลงสูตรทุกเซลล์มาอยู่ในพิกัด
  ของตารางแล้วใส่กลับเข้า `cells` เป็นสูตรจริง — `=SUM(D3:O3)` → `=SUM(D2:O2)`
  แล้วคำนวณสด ๆ ด้วยเอนจินเดิม (`recalc()` ตาม dependency, ตรวจ `#CIRC!`)
  ทำครั้งเดียว: อยู่โหมด read ค่าที่เห็นคือค่าที่ import มาตรง ๆ และแก้หลังจากนั้น
  ไม่ถูกทับ
- **ห้ามกลายเป็นตัวเลข:** formula bar และช่องแก้ไขแสดง `cells[key]` (สูตรจริง) ใน
  โหมด write — กด Enter โดยไม่แก้อะไรจึงไม่ใช่การแก้ (annotation + สูตรยังอยู่),
  และเซลล์สูตรแก้ได้เฉพาะสูตร ไม่มีทางกลายเป็นตัวเลข
- **สูตรที่ตารางรันไม่ได้ → เก็บค่าเดิมพร้อมเหตุผล:** อ้างชีตอื่น (`!`), อ้าง
  คอลัมน์/แถวที่ไม่ได้แสดง, ฟังก์ชันที่เอนจินไม่มี, สูตรที่ไม่ใช่สูตร หรือผลลัพธ์
  เป็น error (`verifySeeded()`) — ค่าที่ import มาไม่ถูกทับ, tooltip บอกเหตุผล,
  status bar สรุป `N imported formula cell(s) · N live here · N kept as imported
  value(s)`; ถ้าไม่มี `rebase` (รายการ import เก่า) จะไม่ชุบเลย คงค่าเดิมทั้งหมด
- **บั๊กเอนจินที่เจอจากงานนี้:** tokenizer เดิมข้าม `$` เดี่ยว ๆ แต่ไม่สร้าง ref
  ให้ `$B$2`/`C$2` → สูตรที่ Excel ใส่ `$` ไว้พังด้วย `#ERROR!`; แก้ให้อ่าน anchor
  แล้วตัด `$` ออกจาก token (`refToRC()` รองรับ `$` อยู่แล้ว) — พิมพ์ `=$C$2` เองก็ใช้ได้
- **เทสต์:** `CsvToMysqlTest.php` **154 assertions ผ่าน**; `sheet-check.mjs` —
  ไฟล์จริง สูตร 139 เซลล์ live ครบ **68/68**, fixture **78/78** รวมชุด unit ของ
  rebase (string literal ที่มีข้อความคล้าย ref, `$` anchor, คอลัมน์/แถวเกิน,
  ฟังก์ชันไม่รู้จัก, ชีตที่ไม่ได้หอบมา, ไม่มี ref) และหน้าเก่าที่ไม่มี `rebase`
  หรือไม่มี `external` อีก 3 หน้า (64/61/37)

#### รอบที่ 10.1 — สูตรที่อ้างชีตอื่นต้องคำนวณจริง (ต่อจากภาพหน้าจอผู้ใช้)

โจทย์: "ทำไมมันยังเป็นตัวเลขเฉยๆ ไม่ใช่คำนวณ formula ที่เป็นสูตร" — ผู้ใช้คลิก
`R2` (พิกัด grid) ของชีต `ประจำปี 2569` แล้ว formula bar ขึ้น `11244` เฉย ๆ
ทั้งที่เป็น `=SUM('ประจำปี 2568'!J4:O4)+(D3+E3+…)` (รอบที่ 10 เก็บสูตรข้ามชีตไว้
เป็น "ค่าเดิมจาก Excel" เพราะไม่มีข้อมูลชีตนั้น)

- **หอบเฉพาะเซลล์ที่สูตรอ้าง:** `XlsxFormulas::sheetRefs()` ดึงคู่ (ชีต, ช่วง)
  จากสูตร — tokenizer ของ PHP เขียนชื่อชีตไว้ครั้งเดียวที่ ref ตัวแรกของช่วง
  (`'X'!M4:O4` → ref ตัวที่สอง `sheet: null`) จึงต้องจำชื่อชีต**ก่อน**ข้ามไปตัวถัดไป;
  `CsvToMysql::xlsxExternalSheets()` ขยายช่วงเป็นรายเซลล์ (เพดาน 4,000 เซลล์)
  แล้วเก็บเป็น meta `formulaSheets` → `formula_sheets` ใน import entry →
  `DataStorm::sheet(['external' => …])` (ชีตที่ resolve เซลล์ใดไม่ได้ = ตัดทั้งชีต
  ดีกว่าหอบมาครึ่งเดียวแล้วยอดรวมเงียบ ๆ ผิด)
- **เอนจิน JS อ้างข้ามชีตได้:** tokenizer รับ `'ชื่อ ชีต'!A1` / `Sheet1!A1` ทั้งช่วง
  และ `$` anchor เก็บชื่อชีตไว้ใน token; `evaluate(src, getCell, getExt)` อ่านผ่าน
  `readerFor(tk)`; `externalCell()` ค้นจากชื่อชีต (trim + lower-case) — ชีตที่ไม่มี
  = `#REF!`, เซลล์ที่ไม่ได้หอบ = ว่าง
- **ห้าม rebase พิกัดของชีตอื่น:** `rebaseFormula()` ดึง ref ข้ามชีตออกเป็น
  placeholder (`\u0001n\u0001`) ก่อนแปลง ref ของตารางตัวเอง แล้วใส่กลับตามเดิม —
  พิกัดนั้นเป็นของชีตปลายทาง ไม่ใช่ของ grid; ชีตที่ไม่ได้หอบ → `frozen = sheet:<ชื่อ>`
- **ห้ามเห็นเป็นตัวเลขเด็ดขาด:** เซลล์ที่ยังต้องเก็บค่าเดิม (เช่นมี SLOPE, ชีตที่
  resolve ไม่ได้) เก็บสูตรที่แปลแล้วไว้ใน `frozenFormula` และ `cellText()` ให้
  formula bar + ช่องแก้ไขแสดง**สูตรนั้น** ไม่ใช่ตัวเลขที่เก็บไว้ — commit โดยไม่แก้
  ยังเป็น no-op (`setActive()` เทียบกับ `cellText()`)
- **ผลจริง:** ชีต `ประจำปี 2569` ที่ผู้ใช้เปิด — สูตร 139 เซลล์ live **139**
  (เดิม 58) และ `R2` = 11,244 เท่ากับที่ Excel cache ไว้ แต่คำนวณสดในบราวเซอร์
  (แก้ `D2` → ยอดขยับทันที ไม่ค้างที่เลขเดิม)

#### รอบที่ 10.2 — ซ่อม entry เก่าที่ไม่มีแผนที่สูตร

`weball_*` ทั้ง 9 รายการถูกนำเข้าก่อนที่ชั้นสูตรจะมีอยู่ จึงไม่มีการแมปสูตรเลย
กด Write แล้วไม่มีอะไรถูกชุบ — ซ่อมโดยแก้แค่ metadata ใน `imports.json`
(dry-run ต้องสร้าง sample เดิมได้ตรงทุกไบต์ก่อนถึงจะเขียน) **ไม่แตะตาราง MySQL**:
ทั้ง 10 รายการที่มาจาก xlsx ตอนนี้ live 100% (139/139 · 141/141 · 129/129 · …)
ตัวที่สมบูรณ์สุดคือ `6527bb0e8ef4` (weball_2569, ชีต ประจำปี 2569, 45 แถว × 18 คอลัมน์)

---

## รอบที่ 11 — Undo/Redo + Ctrl+Space เติมชื่อฟังก์ชัน (เพิ่มเติม)

โจทย์: "add undo/redo and ctrl+space tab autocomplete formula" — ตารางกด Write
แก้ได้แล้ว แต่แก้ผิดแล้วย้อนไม่ได้ และต้องจำชื่อฟังก์ชัน 43 ตัวเอง

- **Undo/Redo:** `snapshot()` คัดลอก 5 map (`cells`, `formulas`, `frozen`,
  `frozenFormula`, `seededCells`) · `pushHistory()` เรียก**ก่อน**การเขียนทุกทาง
  (`setActive`, `setCellRC`, paste, clear) → **1 การกระทำ = 1 step** (paste ทั้งบล็อก
  ย้อนครั้งเดียว, clear ที่ไม่มีอะไรให้ลบไม่นับเป็น step) · `restore()` ลง snapshot
  แล้ว `recalc()`/`syncFormula()`/`updateNote()` ใหม่ → ย้อนแล้วสูตรที่อ้างเซลล์นั้น
  กลับมาพร้อมค่าที่มันคำนวณ ไม่ใช่แค่ข้อความในเซลล์ที่แก้ · เพดาน 100 step
  (`histMax`) · แก้ใหม่หลัง undo = ทิ้ง redo branch
- **ขอบเขต history:** `seedFormulas()` และ `setData()` เรียก `clearHistory()` —
  ย้อนได้ลึกสุดแค่ "ใบงานที่เพิ่งชุบสูตร" ไม่ย้อนข้ามไปเป็นการนำเข้า และโหมด `read`
  ปฏิเสธ undo/redo เหมือนเส้นทางแก้ไขอื่น (step ยังอยู่ กลับไป write แล้วย้อนต่อได้)
- **คีย์:** Ctrl+Z ย้อน · Ctrl+Y หรือ Ctrl+Shift+Z ไปข้างหน้า · ในช่องแก้ไข/ช่องสูตร
  ปล่อยให้เบราว์เซอร์ย้อนข้อความเอง (ไม่ลามไปย้อนตาราง)
- **Ctrl+Space เติมชื่อฟังก์ชัน:** `attachAutoComplete(input)` ใช้ทั้งใน formula bar
  และช่องแก้ไขในเซลล์ · รายชื่อสร้างจากตาราง `FUNCS` ของเอนจินเอง จึงเติมชื่อที่จะ
  กลายเป็น `#NAME?` ไม่ได้ · พิมพ์แล้วกรอง (ตัวที่ขึ้นต้นตรงมาก่อน) · ลูกศรเลื่อน ·
  Tab/Enter รับชื่อแล้วเปิดวงเล็บให้ (caret อยู่ในวงเล็บ พิมพ์อาร์กิวเมนต์ต่อได้เลย) ·
  Escape ปิดรายการเฉย ๆ ยังไม่ยกเลิกการแก้ไข (ต้องกดอีกครั้ง) · ฟิลด์ที่ต้องส่ง
  `handle(e)` ให้ลิสต์ตัดสินก่อน เพื่อให้ความหมายของ Tab ต่างกันเฉพาะตอนลิสต์เปิด
- **วางลิสต์บน `<body>` แบบ `position: fixed`:** viewport ของตารางเป็น `overflow:auto`
  ลิสต์ที่ฝังในเซลล์จะถูกตัดขอบ (และไม่ต้องแย่ง z-index กับ sticky header)
- **ผลจริง:** harness headless (DOM shim + เอนจินจริงจาก `src/js`) ผ่านทุกหน้า —
  หน้า workspace จริง 126/126 · fixture 132/132 · หน้า demo 78/78 · หน้า CSV
  ที่ไม่มีสูตรเลย 102/102 · PHP suite เดิม 154 passed

---

## รอบที่ 12 — ตารางที่ทำงานจริง + เทสต์ในรีโป + ฟังก์ชันสองเอนจินตรงกัน (เพิ่มเติม)

โจทย์: "/plan คิดระบบที่ขาดไปของตาราง Excel นี้และเพิ่มมา /goal Do a plan no mistake" —
ไล่หาว่าอะไรที่ตารางยัง**ทำไม่จบ** เทียบกับงานที่มาจากการนำเข้า Excel จริง รอบนี้เลือก
กลุ่ม "โครงตาราง + แก้ไข" (ยังไม่ทำ number format/align/ความกว้างคอลัมน์, sort/filter,
merged cells, multi-sheet tabs) และคงดีไซน์ **browser-only ไม่เขียนกลับ MySQL**

- **โครงตาราง:** `addRow`/`addCol`/`insertRowAt`/`deleteRowAt`/`insertColAt`/`deleteColAt`
  แก้ DOM ที่มีอยู่ (ไม่สร้างตารางใหม่ → ไม่เสีย scroll) แล้ว `renumber()` เขียน `data-r`/`data-c`
  และป้ายหัวแถว/หัวคอลัมน์ใหม่ · ย้าย 5 map ด้วย `shiftRows`/`shiftCols`/`shiftKeys`/`shiftStale`
  และ `rewriteFormulas` แก้**ข้อความสูตร**ของทุกเซลล์: แทรก → ref ตั้งแต่จุดนั้นเลื่อน,
  ลบ → ref ที่ชี้เข้าไปเป็น `#REF!` (ช่วงที่ยังเหลือเซลล์หดแทน), **ref ที่มีชื่อชีตห้ามแตะ**
  (พิกัดนั้นเป็นของชีตอื่น) · `snapshot()` เก็บ `rows`/`cols` → undo คืนขนาดด้วย ·
  1 การกระทำ = 1 step · แถวหัว (row 0 ของกริด `data-header`) แทรกทับ/ลบไม่ได้ · `read` ปฏิเสธทุกตัว ·
  `grow: true` วาด `.ds-sheet__tools` (**Add row** / **Add column**) และคีย์ Ctrl+Plus/Ctrl+Minus,
  Ctrl+Shift+R, Ctrl+Shift+D
- **Fill handle:** ลากสี่เหลี่ยมมุมขวาล่าง (preview เส้นก่อนปล่อย = commit ครั้งเดียว) +
  Ctrl+D/Ctrl+R · `shiftFormula(text, dRow, dCol, canRead)` เขียนบนข้อความสูตร: ข้ามสตริงลิเทอรัล,
  เคารพ `$A1`/`A$1`/`$A$1` · 1 เซลล์ = copy (ref เลื่อน), 2 เซลล์ขึ้นไป = ต่ออนุกรมเชิงเส้น,
  วันที่ = สเต็ปวัน, ข้อความที่รู้จัก = ต่ออนุกรม (เดือนไทย ม.ค.–ธ.ค., ชื่อเดือนเต็ม, วันในสัปดาห์ ไทย/อังกฤษ)
  · ปลายทางที่อ้างชีตอื่นซึ่ง `external` ไม่มี → **คงสูตรเดิม + เตือนในแถบสถานะ** ไม่ยอมให้ชี้ผิดเซลล์เงียบ ๆ
- **คลิปบอร์ด:** `onCopy()` จำ `{matrix, r0, c0}` → paste ที่มาจากในกริดเลื่อน ref, paste จากนอก
  วางข้อความดิบ (ไม่เดาเจตนา) · Ctrl+X ตัดใน 1 step · Ctrl+Shift+V วางค่าที่คำนวณแล้วเท่านั้น
- **หัวตารางตรึง:** `freezeHeader: true` → `ds-sheet--freeze-header` ให้แถวหัวข้อมูล
  (บรรทัดแรกของ tbody) `sticky` ใต้หัวคอลัมน์ที่ตรึงอยู่แล้ว
- **ออกจากเบราว์เซอร์ได้:** `seedFormulas()` เก็บ `floor = snapshot()` → `revert()` คืนค่า
  ที่นำเข้าทั้งหมด + `clearHistory()` · `isDirty()` = "มี step ให้ย้อน" · `downloadCSV(name)`
  ดาวน์โหลดค่าที่คำนวณแล้วเป็น CSV UTF-8 **มี BOM** (Excel เปิดไทยออกมาเป็นไทย) ·
  `php/imports.php` เพิ่มปุ่ม **Revert to imported** (ปิดจนกว่าจะมีการแก้) + **Export CSV**
  ผ่าน delegated handler แบบเดียวกับ `[data-sheet-mode]` (resolve `host.dsSheet` ตอนคลิก เพราะ bundle เป็น `defer`)
- **ชุดฟังก์ชันสองเอนจิน:** `FUNCS` (JS) และ `XlsxFormulas::functions()` (PHP) เพิ่มชุดเดียวกัน —
  VLOOKUP, INDEX, MATCH, SUMIFS, COUNTIFS, AVERAGEIF, SUMPRODUCT, RANK, LARGE, SMALL, CHOOSE,
  TEXT, SUBSTITUTE, FIND, SEARCH, REPT, VALUE, ISNUMBER/ISTEXT/ISBLANK/ISERROR,
  CEILING/FLOOR/TRUNC, DATE/YEAR/MONTH/DAY/EOMONTH/WEEKDAY → **รวม 73 ชื่อทั้งสองฝั่ง**
  (เดิม PHP มีแค่ SUM ทำให้ไฟล์ที่ใช้ `ROUND`/`IF` ถูกนับ unsupported ตอน import ทั้งที่ตารางคำนวณได้)
- **แก้ข้อผิดของเอนจินที่เจอตอนขยายชุดฟังก์ชัน:** error เป็น *ค่า* แล้ว (เดิม `flatten` **ข้าม**
  เซลล์ที่ error → ยอดรวมผิดเงียบ ๆ) · error ส่งถึง `IFERROR`/`ISERROR` ได้ · `ROUND/ROUNDUP/ROUNDDOWN`
  ครึ่งออกจากศูนย์, `MOD` เอาสัญญาณของตัวหาร, `TEXT` ปัดหลักสุดท้ายที่พิมพ์จริง
  (`1234.999` → `1,235.00` ไม่ใช่ `1,234.00`) · `TEXT` รู้จักแค่ `#,##0`, `#,##0.00`, `0%`,
  `yyyy-mm-dd`, `d/m/yyyy` นอกนั้นคืนค่าเฉย ๆ เหมือน Excel ตกไป General · วันที่ = Excel serial
  (`=DATE(2026,12,13)+7` ได้) — แก้ทั้งสองฝั่งให้ผลตรงกัน
- **เทสต์เข้า repo:** `tests/sheet-check.mjs` (node ล้วน ไม่มี dependency) — fixture ในตัว
  และ `--page <URL|ไฟล์>` ตรวจหน้า PHP จริง (DOM shim + mount config + รัน inline script +
  กดปุ่ม จนถึงตรวจ bytes ของ CSV ที่ดาวน์โหลด) · **parity test** ใน PHP suite อ่าน `FUNCS`
  จาก `src/js/sheet.js` ด้วย regex แล้ว assert เซตชื่อเท่ากับ `XlsxFormulas::functionNames()`
  สองทาง + assert ว่าชื่อที่ต้องมีถูกเจอจริง (กัน regex ตายแล้วผ่านเงียบ)
- **ผลจริง:** `node tests/sheet-check.mjs` 163 passed · 0 failed · `--page` (viewer จริง +
  MariaDB) 23 passed · 0 failed · `php php/tests/CsvToMysqlTest.php` **246 passed · 0 failed**
  (เดิม 154) · `node --check` + `php -l` ผ่าน · fixture ใน PHP suite ยังยืนยัน `matched` = 3,
  `unsupported` = 1 (HYPERLINK ที่จงใจให้ไม่รู้จัก), `mismatched` = 1 → ค่าที่ Excel cache ไว้
  ยังชนะเสมอ (`unsupported` ที่ลดลงกลายเป็น `computed`/`filled` ไม่ใช่ค่าที่เดาขึ้นมา)

#### รอบที่ 12.1 — "ตารางหาย": `heads.map is not a function` (แก้หลังผู้ใช้ส่งภาพหน้าจอ)

ผู้ใช้เปิดหน้า viewer แล้วเห็น **โครงตารางว่างเปล่า** — เส้นตาราง หัวคอลัมน์ A, B, C และแถบ
สถานะขึ้นครบ แต่ **ทุกเซลล์ไม่มีข้อความ และเลขแถวก็หาย** ทั้งที่หัวข้อบอก 45 row(s) · 139 formula

- **สาเหตุ:** `Sheet.prototype.rowEls()` เขียนไว้ว่า
  `return this.table.querySelectorAll(".ds-sheet__rowhead").map(...)` — `querySelectorAll`
  คืน **NodeList** ซึ่ง**ไม่มี `.map`** → `TypeError` ถูกโยนกลาง `renumber()` ทุกครั้งที่
  `render()` ทำงาน → เซลล์ถูกสร้างแล้ว (จึงเห็นเส้นตาราง) แต่การเขียนเลขแถว/ตัวอักษรคอลัมน์/
  ข้อความในเซลล์ไม่เคยไปถึง
- **ทำไมเทสต์ไม่จับ:** DOM shim ของ harness คืน `querySelectorAll` เป็น **array** (มี `.map`)
  → โค้ดเดียวกันผ่านตลอด · แก้ที่ราก: shim คืน `NodeList` ที่มี `length`/`item()`/`forEach()`/
  iterator และ **ไม่มี `map`/`filter`** เหมือนของจริง → รัน fixture ทันทีได้ 26 scenario
  `threw: heads.map is not a function` (ตรงกับ error ในเบราว์เซอร์เป๊ะ) แล้วจึงแก้ `rowEls()`
  ให้วน `for` (ทั้งไฟล์เหลือแต่ indexed loop อยู่แล้ว — จุดนี้จุดเดียวที่พลาด)
- **ปิดรูโหว่ของเทสต์หน้าเว็บด้วย:** เพิ่ม assertion ว่า **ข้อความในทุกเซลล์ = ค่าที่เอนจินถืออยู่
  จริง** และ **มีค่าที่ไม่ว่างอย่างน้อยหนึ่งค่า** + เลขแถวต้องเป็นตัวเลข (เดิมเทสต์นับแต่จำนวน
  เซลล์กับ `getData()` → ตารางที่วาดครบแต่ไม่มีข้อความผ่านได้)
- **วิธีตรวจซ้ำ:** headless Chrome ถ่ายภาพ/อ่าน console ของหน้าจริง
  (`chrome --headless=new --screenshot=… --virtual-time-budget=4000 <url>` และ
  `--enable-logging=stderr --v=1` แล้ว grep `CONSOLE`) — ขึ้นในตาราง Commands ของ `CLAUDE.md`
  แล้ว พร้อมกฎในหัวข้อ Conventions ว่า shim ห้ามเก่งกว่าเบราว์เซอร์
- **ผลหลังแก้:** ภาพหน้าจอจริงแสดงค่าครบ (id/column_1/รายการสถิติ…/มกราคม 1102 …) ·
  fixture 163 · page 23 · PHP 246 ผ่านหมด

---

## รอบที่ 13 — UI/UX/Layout ของหน้า viewer + ตาราง (เพิ่มเติม)

โจทย์: "analysis and fix UI/UX/Layout" — ตรวจ **หน้าจริง** ไม่เดา วิธีคือเพิ่มเครื่องมือวัด
`tests/cdp-probe.mjs` (node ล้วน, ไม่มี dependency: `fetch` + `WebSocket` ของ node คุย
DevTools protocol เอง) พิมพ์ `vw`, `document.scrollWidth`, **element ที่ล้น viewport**,
horizontal scroller และกล่องของชิ้นส่วนในหน้า viewer พร้อม `--pre` (กดปุ่มก่อนวัด) และ
`--eval` (วัดอะไรเจาะจง) แล้วค่อยถ่ายภาพ — ใช้ได้กับ `file://` ด้วย จึงวัดได้โดยไม่ต้องมีเซิร์ฟเวอร์

**สิ่งที่วัดได้ (390×844 = มือถือ / 1128×942 = เดสก์ท็อป):**

| อาการ | หลักฐาน |
| --- | --- |
| ปุ่ม "Revert to imported" โผล่ในโหมด Read ทั้งที่ markup ใส่ `disabled hidden` | probe: `revertDisplay: "flex"` · ภาพหน้าจอเดสก์ท็อปเห็นปุ่มจาง ๆ อยู่ |
| แถวเครื่องมือในหัวการ์ดกระจายเต็มแถวและ **ย้ายที่เมื่อโหมดเปลี่ยน** | Read: revert l=519, export l=947 · Write: revert l=274, export l=456 (hint โผล่แล้วดันกัน) |
| มือถือ: 4 การ์ดสถิติสูง **336px** ทำให้ **ตารางเริ่มที่ y=878** ซึ่งต่ำกว่าจอ (844) ทั้งหมด | probe: `kpi.h=336`, `sheet.t=878` |
| มือถือ: แถวปุ่มของการ์ดตก 3 บรรทัด (tabs 771 · revert 771 · export 828) | `sheetViewport` เหลือ 591px, `sheet` เริ่มที่ 878 |

**ต้นเหตุจริงของปุ่ม Revert (ไม่ใช่แค่ CSS):** `.ds-btn { display: inline-flex }` เป็น author rule
ชนะ `[hidden] { display: none }` ของ UA sheet เสมอไม่ว่า specificity เท่าไร → แก้ที่
`src/css/base.css` ด้วย `[hidden] { display: none !important }` (ที่เดียว ใช้ได้ทั้งโปรเจกต์)
และ **สคริปต์ในหน้า (`php/imports.php`) รันตอนยัง parse อยู่ แต่บันเดิลเป็น `defer`** →
ครั้งแรก `host.dsSheet` ยังไม่มี และโค้ดเดิมตีความว่า "ยังไม่มี instance = โหมด write"
จึง `hidden = false` เอง → เปลี่ยนไปอ่านโหมดจากแท็บที่ active ใน DOM แทนการเดา

**ที่แก้:**

- `src/css/base.css` — `[hidden] { display: none !important; }` + เหตุผลในคอมเมนต์
- `php/DataStorm.php` — `chartCard()` ห่อ `actions` ด้วย `.ds-chart-card__actions` เสมอ
  (เดิมเป็นลูกกระจัดกระจายของ head ที่ `space-between` จึงถูกจัดห่างกันคนละมุม) และห่อ
  title/desc ด้วย `.ds-chart-card__text`
- `src/css/charts.css` — `.ds-chart-card__actions` (flex, `margin-left:auto`, wrap เป็นกลุ่มเดียว),
  `.ds-chart-card__note` (ประโยคหมายเหตุขึ้นบรรทัดของตัวเอง → ปุ่มไม่ขยับเมื่อเปิด/ปิด),
  `.ds-stat__top` ชิดซ้าย + `.ds-stat__icon { order: -1 }` (ไอคอนติดป้าย ไม่ลอยไปคนละมุมการ์ด),
  และบล็อก `max-width: 479px` ให้ `.ds-kpi-grid` เป็น 2 คอลัมน์ + การ์ดสถิติแบบกระทัดรัด
- `src/css/sheet.css` — `--ds-sheet-row-h` ตัวเดียวคุมความสูงแถว และ sticky ของหัวตารางที่ตรึง
  คำนวณจากตัวแปรนี้ (`calc(var(--ds-sheet-row-h) + 1px)`) แทนการเขียน 2rem ซ้ำสองที่ ·
  `@media (pointer: coarse)` เพิ่มความสูงแถวเป็น 2.25rem, ขยาย fill handle และปุ่มเครื่องมือ
- `php/imports.php` — `refresh()` อ่านโหมดจาก DOM, `#sheet-mode-hint` ได้คลาส
  `.ds-chart-card__note`

**ผลหลังแก้ (วัดซ้ำ):** มือถือ `kpi.h` 336 → **115** · `sheet.t` 878 → **603** (ตารางเข้าไปอยู่ใน
จอแรก ~6 แถว) · `revertHidden: true, display: none` ในโหมด Read · `docScrollWidth == vw` ที่ 390
(ไม่มีล้นแนวนอน) · เดสก์ท็อป: Read/Write · Revert · Export CSV จับกลุ่มชิดขวาแถวเดียว และหมายเหตุ
อยู่บรรทัดล่าง — ตรวจทั้งธีมมืด/สว่าง · `fixture 163 · PHP 246` ผ่าน (suite `--page` ต้องมี
เซิร์ฟเวอร์ + MariaDB: เซิร์ฟเวอร์ถูกระบบหยุดเพราะ memory ไม่ได้รันซ้ำในรอบนี้)

**ไม่แก้ (ตั้งใจ):** ความกว้างคอลัมน์แบบ Excel (max-content, เพดาน 22rem) — คอลัมน์ที่ปิดข้อความยาว
จะกว้าง 352px ทำให้เลขในคอลัมน์นั้นดูห่างจากขอบซ้าย นี่คือพฤติกรรม spreadsheet ปกติ และแผนเดิม
ก็กันเรื่อง column width ไว้เป็น non-goal; การลด `min-width: 5.5rem` บนมือถือได้คอลัมน์เพิ่ม
เพียงครึ่งคอลัมน์แต่ตัดข้อความไทยมากขึ้น จึงไม่คุ้ม

---

## 0. Audit — ปัญหาที่พบตอนนี้

| # | ปัญหา | หลักฐาน |
|---|-------|---------|
| R1 | **ไม่มี breakpoint เลย** มี `@media` แค่ `prefers-reduced-motion` | `grep @media src/css` → เจอ 1 ที่ |
| R2 | Utility grid เป็นคอลัมน์ตายตัว ไม่ยุบบนจอเล็ก | `.ds-grid-cols-2/3/4` ใน `utilities.css` |
| R3 | Demo ใช้ `ds-grid-cols-2` ตรง ๆ 3 จุด → แน่นบนมือถือ | `index.html:126,183,245` |
| R4 | ไม่มีระบบ responsive utility (เช่น `sm:`/`md:`) | — |
| R5 | Container gutter คงที่ `1.5rem` ใหญ่ไปบนจอ 320px | `--ds-gutter` |
| R6 | Touch target เล็กเกินไป (sm/icon = ~34px < 44px) | `.ds-btn--sm`, `.ds-btn--icon` |
| R7 | ใช้ `100vh` → ปัญหา address bar บน iOS/Android | `base.css:21`, `.ds-dialog__panel max-height` |
| R8 | ไม่รองรับ safe-area (notch/gesture bar) | ไม่มี `env(safe-area-inset-*)` |
| R9 | ฟอนต์/หัวข้อเป็นค่าคงที่ ไม่ fluid | `--ds-text-*` คงที่ |
| R10 | Header/nav ในเดโมอาจล้นบนจอแคบ | `index.html` header row |
| I1 | ไอคอนใช้ emoji/ตัวอักษร (`◐`, `▾`, `✓`, `×`) — ไม่ consistent, ไม่คมชัด | ทั่วทั้ง `index.html`, PHP |
| V1 | ลำดับสายตา (hierarchy) อ่อน: heading/eyebrow/lead ไม่มีระบบชัด | `base.css` headings เท่านั้น |
| V2 | ระดับ elevation มีแค่ 3 ระดับ (`shadow-sm/shadow-lg`) | `tokens.css` |
| V3 | ไม่มี spacing scale กลาง (ใส่ค่า rem กระจัดกระจาย) | components/utilities |

---

## 1. Responsive — Mobile / Tablet

### 1.1 Tokens ใหม่ (`tokens.css`)
```css
/* breakpoints (เอกสารอ้างอิง; CSS ใช้ค่าจริงใน media query) */
--ds-bp-sm: 480px;  --ds-bp-md: 768px;  --ds-bp-lg: 1024px;  --ds-bp-xl: 1280px;

/* fluid gutter + safe area */
--ds-gutter: clamp(1rem, 4vw, 1.5rem);
--ds-safe-top: env(safe-area-inset-top, 0px);
--ds-safe-bottom: env(safe-area-inset-bottom, 0px);

/* fluid type scale */
--ds-text-3xl: clamp(1.5rem, 1.2rem + 1.6vw, 1.875rem);
--ds-text-4xl: clamp(1.75rem, 1.3rem + 2.4vw, 2.25rem);
```

### 1.2 Responsive utilities (`utilities.css`)
เพิ่ม prefix `.ds-sm-*`, `.ds-md-*`, `.ds-lg-*` พร้อม grid ที่ยุบอัตโนมัติ:
```css
.ds-grid-cols-2 { grid-template-columns: repeat(2, minmax(0,1fr)); }
@media (max-width: 767px){ .ds-md-cols-1{ grid-template-columns:1fr; } }
@media (max-width: 479px){ .ds-sm-stack{ flex-direction:column; } }
```
- `ds-grid-cols-2/3/4` → ยุบเป็น 1 คอลัมน์อัตโนมัติเมื่อ < 768px
- เพิ่ม display toggle: `ds-sm-hidden`, `ds-md-hidden`, `ds-lg-only`

### 1.3 Base fixes (`base.css`)
- `min-height: 100vh` → `100dvh` (มี fallback `100vh`)
- เพิ่ม `padding` safe-area ให้ container/toaster/dialog
- `-webkit-tap-highlight-color: transparent` + `font-size:16px` บน input (กัน iOS zoom)

### 1.4 Touch targets (`components.css`)
```css
@media (pointer: coarse){
  .ds-btn, .ds-btn--sm, .ds-btn--icon { min-height: 44px; min-width: 44px; }
  .ds-tab, .ds-dropdown__item, .ds-pagination__item { min-height: 44px; }
}
```

### 1.5 Component tweaks
- **Dialog**: `max-height: calc(100dvh - 2rem)`; bottom-sheet mode บนมือถือ (panel ชิดล่าง, มุมโค้งบน)
- **Table**: sticky first column (optional) + scroll hint
- **Dropdown**: กันล้นขอบจอ (flip/right-align อัตโนมัติเมื่อชิดขวา) — ปรับ JS เล็กน้อย
- **Toaster**: เต็มความกว้างบนจอเล็ก + safe-area ด้านล่าง
- **Header** ในเดโม: ยุบเป็น hamburger/stack เมื่อ < 768px

### 1.6 Demo (`index.html`)
- เปลี่ยน `ds-grid-cols-2` → stack บนมือถือ
- ทดสอบช่วงความกว้าง: **320 / 360 / 390 / 414 / 768 / 1024**

---

## 2. Icon System (ไม่พึ่ง dependency)

### 2.1 รูปแบบ
- **Inline SVG sprite** ที่ `src/icons/datastorm-icons.svg` ประกอบด้วย `<symbol id="ds-i-*">`
- ใช้งาน: `<svg class="ds-icon ds-icon--sm"><use href="#ds-i-check"/></svg>`
- CSS `.ds-icon` (size 1em, `stroke: currentColor`, linecap round) → ปรับสีตามข้อความ, scale ตาม font

### 2.2 ชุดไอคอนเริ่มต้น (~50)
`check, x, chevron-down/up/left/right, menu, search, settings, user, users, bell,
plus, minus, trash, edit, copy, link, external-link, download, upload, filter,
sun, moon, monitor, home, folder, file, calendar, clock, mail, lock, eye, eye-off,
alert-circle, alert-triangle, check-circle, x-circle, info, star, heart, more-h,
more-v, refresh, play, pause, arrow-right, arrow-left, arrow-up-right, spinner`

### 2.3 PHP helper
```php
DataStorm::icon('check', ['size' => 'sm', 'class' => 'ds-text-success']);
// -> <svg class="ds-icon ds-icon--sm ds-text-success" aria-hidden="true"><use href="#ds-i-check"/></svg>
```
+ `DataStorm::sprite()` ฝัง `<svg style="display:none">` ครั้งเดียวใน layout

### 2.4 แทนที่ของเดิม
- `◐` → `sun`/`moon` (theme toggle)
- `▾` → `chevron-down` (accordion/select/dropdown)
- `✓ / ⚠ / ✕ / ℹ` → alert/check icons
- `&times;` → `x` icon (dialog/toast close)
- ไอคอนในปุ่ม/เมนู (edit, copy, trash, link)

---

## 3. Visual Hierarchy

### 3.1 Spacing scale (`tokens.css`)
```css
--ds-space-1:.25rem; --ds-space-2:.5rem; --ds-space-3:.75rem; --ds-space-4:1rem;
--ds-space-5:1.25rem; --ds-space-6:1.5rem; --ds-space-8:2rem; --ds-space-10:2.5rem; --ds-space-12:3rem;
```

### 3.2 Elevation scale
```css
--ds-elevation-0: none;
--ds-elevation-1: 0 1px 2px rgba(0,0,0,.35);
--ds-elevation-2: 0 4px 12px -2px rgba(0,0,0,.45);
--ds-elevation-3: 0 12px 28px -8px rgba(0,0,0,.55);
--ds-elevation-4: 0 24px 48px -12px rgba(0,0,0,.65);
```
ทับศัพท์ `--ds-shadow-*` เดิม (เก็บ alias ไว้เพื่อความเข้ากันได้)

### 3.3 Typography roles (`base.css`)
- คลาสลำดับสายตา: `.ds-display`, `.ds-h1..h4`, `.ds-lead`, `.ds-body`, `.ds-small`, `.ds-eyebrow`
- `.ds-eyebrow` = label ตัวเล็ก uppercase tracking กว้าง สี muted (ไว้เหนือหัวข้อ)
- ปรับ `letter-spacing`, `line-height`, น้ำหนัก ให้หัวข้อเด่นกว่าร่างชัดเจน

### 3.4 Section header component
```html
<header class="ds-section-header">
  <span class="ds-eyebrow">Components</span>
  <h2 class="ds-section-title">Buttons</h2>
  <p class="ds-section-desc">7 variants · 4 sizes</p>
</header>
```

### 3.5 Contrast & states
- ตรวจคู่สี muted/foreground ให้ผ่าน WCAG AA
- `:focus-visible` ring ให้สม่ำเสมอทุก component
- เพิ่ม `:hover`/`:active` ที่มองเห็นง่ายขึ้น

---

## 4. ลำดับการทำงาน (Phases)

| Phase | งาน | ไฟล์ที่แตะ | ผลลัพธ์ |
|-------|-----|-----------|---------|
| P1 | Tokens: breakpoints, spacing, fluid type, elevation, safe-area | `tokens.css` | ฐานของทั้งระบบ |
| P2 | Base + responsive utilities | `base.css`, `utilities.css` | ยุบ/แสดงผลตามจอ |
| P3 | Touch targets + component responsive (dialog/table/dropdown/toast) | `components.css`, `components.js` | ใช้งานบนมือถือได้ |
| P4 | Icon sprite + `.ds-icon` + PHP `icon()`/`sprite()` | `src/icons/`, `components.css`, `DataStorm.php` | ไอคอนคมชัด ใช้ซ้ำได้ |
| P5 | Visual hierarchy: roles, section-header, elevation | `base.css`, `components.css` | ลำดับสายตาชัด |
| P6 | Rebuild demo (responsive + icons) | `index.html` | ตัวอย่างจริง |
| P7 | Docs + rebuild dist | `README.md`, `build.sh` | ส่งมอบ |

## 5. Acceptance criteria
- ไม่มี horizontal scroll ที่ความกว้าง **320px**
- ทุก interactive element ≥ **44×44px** บน `pointer: coarse`
- ไอคอนทั้งหมดเป็น SVG (ไม่มี emoji เหลือใน component/demo)
- หัวข้อ/eyebrow/lead มองเห็นลำดับชั้นชัดทั้ง dark และ light
- `node --check dist/datastorm.js` ผ่าน, `./build.sh` ทำงานได้
- เดโมผ่านที่ 320/390/768/1024

## 6. ความเสี่ยง / หมายเหตุ
- **Kanit + iOS zoom**: input ต้อง `font-size ≥ 16px` ไม่งั้น iOS ซูม
- **dvh**: เบราว์เซอร์เก่าต้องมี fallback `100vh`
- **SVG sprite + `<use>`**: ต้องเสิร์ฟผ่าน HTTP (มี CORS ถ้าใช้ไฟล์แยก) — หรือฝัง sprite inline ในหน้าเพื่อความชัวร์
- **Borderless**: ต้องระวัง hierarchy ไม่จม ต้องพึ่ง spacing/elevation ให้มากขึ้น

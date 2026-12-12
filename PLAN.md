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
- **ติดตั้ง MariaDB 13.1** (bind 127.0.0.1:3306) + **phpMyAdmin 5.2** (php -S :8082)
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

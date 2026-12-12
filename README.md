# LIB-DataStorm

A small, dependency-free UI framework for **HTML / CSS / JS / PHP**.

- **Theme:** shadcn-inspired
- **Look:** modern dark UI, **borderless**, **flat (no shadows)**
- **Font:** [Kanit](https://fonts.google.com/specimen/Kanit)
- **Zero build step required** — drop in the CSS + JS, use plain `ds-` classes.
- **Server-side helpers** for PHP (`DataStorm::button()`, `DataStorm::card()`, …).

```
LIB-DataStorm/
├── index.html              # full component showcase (HTML)
├── build.sh                # bundles src/ -> dist/
├── dist/
│   ├── datastorm.css       # bundled CSS (generated)
│   ├── datastorm.js        # bundled JS  (generated, sprite embedded)
│   └── datastorm-icons.svg # standalone icon sprite
├── src/
│   ├── css/
│   │   ├── tokens.css      # design tokens + themes + Kanit + chart palette
│   │   ├── base.css        # reset, base elements, type roles
│   │   ├── components.css  # all components + responsive + icons
│   │   ├── charts.css      # charts, legends, stats, dashboards
│   │   ├── sheet.css       # spreadsheet grid
│   │   ├── utilities.css   # layout/utility + responsive classes
│   │   └── datastorm.css   # entry (@imports the above)
│   ├── icons/
│   │   └── datastorm-icons.svg  # icon sprite (source of truth)
│   └── js/
│       ├── core.js         # namespace, utils, theme, toast, clipboard
│       ├── components.js   # dropdown, dialog, tabs, accordion, …
│       ├── icons.js        # sprite injection + DataStorm.icon()
│       ├── charts.js       # SVG charts (bar/line/donut/…)
│       ├── sheet.js        # Excel-like grid + formula engine
│       └── datastorm.js    # auto-init + global bindings
└── php/
    ├── DataStorm.php       # component renderer class
    ├── example.php         # PHP usage example
    ├── CsvToMysql.php      # CSV/XLSX/ODS/JSON → MySQL (class)
    ├── csv2mysql.php       # importer CLI
    ├── csv-import.php      # single-shot import web UI
    ├── imports.php         # import workspace: saved list + data viewer
    ├── ImportStore.php     # JSON registry for saved conversions
    ├── storage/            # runtime list (gitignored)
    └── tests/
        └── CsvToMysqlTest.php
```

## Quick start — plain HTML

```html
<link rel="stylesheet" href="dist/datastorm.css">
<script src="dist/datastorm.js" defer></script>

<button class="ds-btn ds-btn--primary">Get started</button>
<span class="ds-badge ds-badge--success">New</span>
```

During development you can link the modular entry instead:

```html
<link rel="stylesheet" href="src/css/datastorm.css">
```

> `src/css/datastorm.css` uses `@import`, so serve over HTTP (not `file://`)
> or bundle with `./build.sh`.

## Quick start — PHP

```php
<?php require __DIR__ . '/php/DataStorm.php'; ?>
<!doctype html>
<html data-theme="dark">
<head>
  <?= DataStorm::css('dist/datastorm.css') ?>
  <?= DataStorm::js('dist/datastorm.js') ?>
</head>
<body>
  <?= DataStorm::button('Save', ['variant' => 'primary', 'icon' => '💾']) ?>
  <?= DataStorm::card(
        DataStorm::badge('Pro', ['variant' => 'success']),
        'A borderless, dark, shadcn-flavoured card.',
        ['title' => 'DataStorm']
      ) ?>
</body>
</html>
```

## Theming

Themes are driven by CSS custom properties (tokens) in `src/css/tokens.css`.

- Dark is the default (`:root`). Light is available via `data-theme="light"`.
- Set `data-theme="dark"` / `"light"` on `<html>`; a `[data-ds-toggle="theme"]`
  button flips it and remembers the choice in `localStorage`.
- Override any token to re-skin, e.g.:

```css
:root {
  --ds-primary: #7c3aed;
  --ds-radius: 1rem;
  --ds-ring: #a78bfa;
}
```

## JavaScript API

The global `window.DataStorm` exposes:

```js
DataStorm.theme.get();          // "dark" | "light"
DataStorm.theme.set("light");
DataStorm.theme.toggle();

DataStorm.toast("Saved", { variant: "success", title: "Done" });
DataStorm.toast.error("Something went wrong");
DataStorm.toast.success("Copied");

DataStorm.openDialog("#my-dialog");
DataStorm.closeDialog("#my-dialog");

DataStorm.icon("check", { size: "sm" });  // -> <svg class="ds-icon …">
DataStorm.copy("some text");              // clipboard + success toast

DataStorm.init();               // re-scan a dynamically added DOM
DataStorm.init(document.querySelector("#partial"));
```

### Declarative hooks (data attributes)

| Attribute | Purpose |
| --- | --- |
| `data-ds="dialog\|dropdown\|tabs\|accordion\|copy\|chart"` | auto-initialise a component |
| `data-chart-type` + `data-chart` (+ `data-chart-options`) | render a chart on `[data-ds="chart"]` |
| `data-ds="sheet"` + `data-sheet='{...}'` | Excel-like editable grid with formulas |
| `data-ds-toggle="dialog"` + `data-ds-target="#id"` | open a dialog |
| `data-ds-toggle="theme"` | toggle dark/light |
| `data-ds-close` | close the enclosing dialog |
| `data-ds="copy"` / `data-ds-copy="text"` | copy to clipboard + toast |
| `data-ds-tooltip="text"` + `data-ds-tooltip-pos` | CSS tooltip |

## Icons

54 stroke icons (Lucide/Feather style) ship as an SVG sprite. The bundled JS
injects the sprite automatically, so `#ds-i-*` references just work.

```html
<svg class="ds-icon" aria-hidden="true"><use href="#ds-i-check"></use></svg>
<svg class="ds-icon ds-icon--lg"><use href="#ds-i-star"></use></svg>
<svg class="ds-icon ds-btn--icon" role="img" aria-label="Delete"><use href="#ds-i-trash"></use></svg>
```

Sizes: `ds-icon--sm` · default (1rem) · `ds-icon--lg` · `ds-icon--xl`.
Color follows `currentColor`, so `ds-text-success`, buttons, etc. just work.

PHP:

```php
<?= DataStorm::sprite() ?>                       <!-- inline sprite once, no-JS fallback -->
<?= DataStorm::icon('check', ['size' => 'sm']) ?>
<?= DataStorm::icon('trash', ['label' => 'Delete']) ?>
```

JS: `DataStorm.icon("check", { size: "sm", label: "Done" })`.

Want to use the sprite without JS? Reference the standalone file directly
(same-origin / over HTTP):

```html
<svg class="ds-icon"><use href="dist/datastorm-icons.svg#ds-i-check"></use></svg>
```

## Responsive

Dark-first, mobile-first friendly. Breakpoints: **sm 480 · md 768 · lg 1024**.

- `ds-grid-cols-2/3/4` **auto-collapse** to one column below **768px**.
- Direction: `ds-sm-stack`, `ds-md-stack` (column on small screens).
- Width: `ds-sm-full`, `ds-md-full`; text: `ds-sm-text-center`, `ds-md-text-left`.
- Visibility: `ds-sm-hidden`, `ds-md-hidden`, and show-only helpers
  `ds-below-sm`, `ds-below-md`, `ds-below-lg`, `ds-above-sm`, `ds-above-md`, `ds-above-lg`.
- Touch devices get **≥44px** targets (`@media (pointer: coarse)`).
- Dialogs become **bottom sheets** on phones; toasters span the screen width.
- Uses `100dvh` + `env(safe-area-inset-*)` for notches/gesture bars, and keeps
  form controls at 16px on small screens to avoid iOS zoom.

## Visual hierarchy

- Type roles: `ds-display`, `ds-text-3xl/4xl`, `ds-lead`, `ds-small`, `ds-eyebrow`.
- Section pattern:

```html
<div class="ds-section-header">
  <span class="ds-eyebrow">Components</span>
  <h2 class="ds-section-title">Buttons</h2>
  <p class="ds-section-desc">7 variants · 4 sizes</p>
</div>
```

- Elevation/shadow tokens exist for API stability but are **all `none`** (flat
  theme); depth comes from layered surfaces. Focus uses an **outline ring**.
- Spacing scale: `--ds-space-1…16`; fluid type via `clamp()`.

## Charts & data-viz

Dependency-free SVG charts for analysis and dashboards/presentations, in the
flat theme. Types: **bar · hbar · line · area · donut/pie · sparkline · gauge**.

Declarative:

```html
<div class="ds-chart" data-ds="chart" data-chart-type="bar" role="img" aria-label="Revenue"
     data-chart-options='{"showValues":true}'
     data-chart='[{"label":"Jan","value":28},{"label":"Feb","value":34}]'></div>
```

JS API:

```js
DataStorm.chart.bar(el, [{ label: "A", value: 3 }]);
DataStorm.chart.line(el, { labels: ["W1","W2"], series: [{ name: "Hit", values: [10,20] }] });
DataStorm.chart.area(el, data, { showDots: false });
DataStorm.chart.donut(el, [{ label: "Organic", value: 18500 }], { centerLabel: "Sessions" });
DataStorm.chart.sparkline(el, [3,5,2,8,6]);
DataStorm.chart.gauge(el, 72, { label: "load" });
```

Categorical colors come from `--ds-chart-1…8`. Build presentation-ready views
with `.ds-kpi-grid`, `.ds-dashboard` (`.ds-dashboard--wide`), `.ds-stat` and
`.ds-chart-card` + `.ds-legend`.

PHP:

```php
<?= DataStorm::chart('bar', [['label'=>'Jan','value'=>28]], ['showValues' => true]) ?>
<?= DataStorm::stat('$48.2k', ['label'=>'Revenue','delta'=>'+12.5%','trend'=>'up',
      'icon'=>'arrow-up-right','spark'=>[12,18,15,22,26]]) ?>
<?= DataStorm::chartCard('Monthly revenue', DataStorm::chart('area', $series),
      ['desc' => 'Jan – Aug']) ?>
```

## Spreadsheet (Excel-like)

An editable grid with a live formula/function engine — flat, no shadows.

```html
<div data-ds="sheet"
     data-sheet='{"cols":5,"rows":15,"data":[["Item","Qty","Price","Total"],
       ["Widget",12,4.5,"=B2*C2"],["Subtotal","=SUM(D2:D5)"]]}'></div>
```

JS API:

```js
const sheet = DataStorm.sheet("#my-grid", { cols: 6, rows: 20, data: [["=SUM(A1:A5)"]] });
sheet.setCell("B2", 12);      // edit a cell (recalculates dependents)
sheet.getData();              // raw values (formulas)
sheet.getComputed();          // formatted computed values
sheet.toCSV();
```

- **References:** `A1`, absolute `$A$1`, ranges `A1:B3`.
- **Operators:** `+ - * / ^ %` · concat `&` · comparisons `= <> < > <= >=`.
- **Functions:** SUM, AVERAGE/AVG, COUNT, COUNTA, MIN, MAX, MEDIAN, PRODUCT,
  STDEV, ROUND/ROUNDUP/ROUNDDOWN, ABS, SQRT, POWER/POW, INT, MOD, SIGN, EXP,
  LN, LOG, LOG10, PI, IF, IFERROR, AND, OR, NOT, CONCAT/CONCATENATE, LEN,
  UPPER, LOWER, TRIM, LEFT, RIGHT, MID, SUMIF, COUNTIF, TODAY, NOW.
- **Errors:** `#DIV/0!`, `#VALUE!`, `#REF!`, `#NAME?`, `#CIRC!`, `#NUM!`.
- **Keyboard:** arrows move · Shift+arrow extends selection · Enter/F2 edit ·
  Esc cancel · Delete clear · Tab next · Ctrl+C/V copy-paste ranges (TSV).
- **Status bar:** live Sum / Avg / Count / Min / Max of the selection.
- Cycle detection, dependency recalculation, and a formula bar are built in.

PHP:

```php
<?= DataStorm::sheet([
      ['Item', 'Qty', 'Price', 'Total'],
      ['Widget', 12, 4.5, '=B2*C2'],
      ['Subtotal', '=SUM(D2:D5)'],
    ], ['cols' => 5, 'rows' => 15, 'label' => 'Budget']) ?>
```

## CSV → MySQL

A dependency-free importer that auto-detects delimiter/encoding, normalises
headers, infers column types, generates DDL and bulk-inserts via PDO.

- **Class:** `php/CsvToMysql.php`
- **CLI:** `php/csv2mysql.php`
- **Web UI:** `php/csv-import.php` (DataStorm-styled upload form)
- **Tests:** `php/tests/CsvToMysqlTest.php` (49 assertions, no MySQL needed)

```php
require 'php/CsvToMysql.php';

$pdo = new PDO('mysql:host=127.0.0.1;dbname=app;charset=utf8mb4', $user, $pass);
$result = (new CsvToMysql($pdo, [
    'table'    => 'people',
    'ifExists' => 'drop',      // fail | drop | truncate | append
    'primaryKey' => 'id',      // 'id' (auto if missing) | column | null
]))->import('people.csv');

echo $result['rowsInserted'], ' rows inserted';
```

CLI:

```sh
# dry-run: analyse + print DDL (no database needed)
php php/csv2mysql.php --file=examples/people.csv --table=people --dry-run

# import (connection from flags or env DB_*)
DB_HOST=127.0.0.1 DB_USER=root DB_PASS=secret DB_NAME=app \
  php php/csv2mysql.php --file=people.csv --table=people --mode=drop
```

Features:

- Delimiter auto-detect (`,` `;` tab `|`), UTF-8/UTF-16 BOM handling, quoted
  fields with embedded commas and newlines.
- Header normalisation → safe `snake_case` identifiers (deduped, digit-safe).
- Type inference: `INT`/`BIGINT`/`DECIMAL(18,6)`/`TINYINT(1)`/`DATE`/`DATETIME`/
  `TIME`/`VARCHAR(n)`/`TEXT`; empty cells → `NULL`.
- Modes `fail` / `drop` / `truncate` / `append`; single transaction; batched
  prepared inserts (`--batch`).
- Options: `--delimiter`, `--pk`, `--no-header`, `--timestamps`, `--max-rows`,
  `--dry-run`. Programmatic `dialect` (`mysql`|`sqlite`) for testing.

### Supported formats

| Format | Extension | Notes |
| --- | --- | --- |
| CSV | `.csv` | delimiter/encoding auto-detect, quoted & multiline fields |
| TSV | `.tsv` | tab-separated |
| Excel | `.xlsx` | shared/inline strings, booleans, **date serials decoded** |
| OpenDocument | `.ods` | first sheet, repeated cells/rows |
| JSON | `.json` | array of objects (keys → columns) or array of arrays |

`--format=auto` (default) picks the reader from the file extension; override with
`--format=xlsx|csv|...`. The web UI detects the format from the upload name.

## Local MariaDB + phpMyAdmin (Termux)

Installed and running on this machine:

- **MariaDB 13.1** at `127.0.0.1:3306` (localhost only), socket
  `$PREFIX/var/run/mysqld/mysqld.sock`; user `datastorm`, database `datastorm`
  (credentials in `~/mysql-credentials.txt`).
- **phpMyAdmin 5.2** at http://127.0.0.1:8082/

```sh
~/start-db.sh     # start MariaDB + phpMyAdmin (idempotent)
~/stop-db.sh      # stop both
```

End-to-end verified: `.xlsx`, `.csv` and `.json` imported into MariaDB and queried.

Web UI:

```sh
DB_HOST=127.0.0.1 DB_USER=root DB_PASS=secret DB_NAME=app \
  php -S localhost:8080
# single-shot:  http://localhost:8080/php/csv-import.php
# workspace:    http://localhost:8080/php/imports.php
```

**Import workspace** (`php/imports.php`): upload → convert/import → the result is
saved to a **list** (JSON registry in `php/storage/imports.json`) rendered as a
selectable table. Selecting a row opens a viewer with live rows from MySQL
(fallback: the stored preview), the detected schema and the DDL. With no DB
configured, entries are saved as `dry-run` so the list still works.

## Components

Buttons, badges, cards, alerts, inputs/textarea/select, checkbox, radio,
switch, avatar, separator, skeleton, progress, table, tabs, dialog (modal),
dropdown menu, accordion, toast, tooltip, breadcrumb, pagination, kbd, spinner.

See `index.html` for live examples of every component.

## Build

```sh
./build.sh      # regenerates dist/datastorm.css and dist/datastorm.js
```

## License

MIT.

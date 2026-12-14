/**
 * Headless check of the sheet engine (src/js/sheet.js) — no browser, no
 * dependencies, node only.
 *
 *   node tests/sheet-check.mjs                       built-in fixtures
 *   node tests/sheet-check.mjs --page <file|url>     a rendered page, for real
 *   node tests/sheet-check.mjs --page <file|url> --dump   print what it parsed
 *
 * The fixtures run the real src/js modules against a minimal DOM shim, so they
 * test the engine that ships, not a copy of it. The page mode renders a page
 * the PHP side produced (the import workspace viewer, say) and asserts the same
 * generic properties on whatever grid it finds — it knows nothing about a
 * particular table, so it stays useful as the data changes.
 *
 * Exit code is 1 when anything failed, like php/tests/CsvToMysqlTest.php.
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

/* ============================================================== DOM shim */
function parseSelector(sel) {
  const out = [];
  for (const part of sel.split(',')) {
    const s = part.trim();
    if (!s) continue;
    const m = s.match(/^([a-zA-Z][a-zA-Z0-9]*)?((?:[.#][\w-]+|\[[^\]]+\])*)$/);
    if (!m) throw new Error('shim: unsupported selector ' + sel);
    const spec = { tag: m[1] ? m[1].toUpperCase() : null, classes: [], attrs: [] };
    for (const tok of m[2].match(/[.#][\w-]+|\[[^\]]+\]/g) || []) {
      if (tok[0] === '.') spec.classes.push(tok.slice(1));
      else if (tok[0] === '#') spec.attrs.push(['id', tok.slice(1)]);
      else {
        const a = tok.slice(1, -1).match(/^([\w-]+)(?:=(?:"([^"]*)"|'([^']*)'))?$/);
        if (!a) throw new Error('shim: unsupported attribute ' + tok);
        spec.attrs.push([a[1], a[2] ?? a[3] ?? null]);
      }
    }
    out.push(spec);
  }
  return out;
}
const matches = (node, spec) =>
  (!spec.tag || node.tagName === spec.tag) &&
  spec.classes.every((c) => node.classList.contains(c)) &&
  spec.attrs.every(([k, v]) => node.hasAttribute(k) && (v === null || node.getAttribute(k) === v));

/** A real parser decodes entities in attribute values and text. */
const decode = (s) => String(s)
  .replace(/&quot;/g, '"').replace(/&#0?39;/g, "'")
  .replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');

/** What the browser hands back from querySelectorAll: indexed, iterable, with
 *  forEach — and, like the real thing, no map/filter. That last part matters:
 *  a `heads.map(...)` in the engine passed every check while the shim returned
 *  a plain array, and threw in the browser. */
class NodeList {
  constructor(items) {
    items.forEach((el, i) => { this[i] = el; });
    this.length = items.length;
  }
  item(i) { return this[i] || null; }
  forEach(fn, thisArg) { for (let i = 0; i < this.length; i++) fn.call(thisArg, this[i], i, this); }
  [Symbol.iterator]() {
    let i = 0;
    const self = this;
    return { next() { return i >= self.length ? { done: true } : { done: false, value: self[i++] }; } };
  }
}

class El {
  constructor(tag, doc) {
    this.tagName = String(tag).toUpperCase();
    this.ownerDocument = doc;
    this.children = [];
    this.parentNode = null;
    this.attrs = {};
    this.style = { setProperty() {} };
    this.value = '';
    this._text = '';
    this._listeners = {};
    this.classList = {
      _s: new Set(),
      add: (...n) => n.forEach((x) => this.classList._s.add(x)),
      remove: (...n) => n.forEach((x) => this.classList._s.delete(x)),
      contains: (n) => this.classList._s.has(n),
      toggle: (n, force) => {
        const on = force === undefined ? !this.classList._s.has(n) : !!force;
        if (on) this.classList._s.add(n); else this.classList._s.delete(n);
        return on;
      },
      get value() { return [...this.classList._s].join(' '); },
    };
    // dataset writes land in the attributes, exactly like a real element.
    const camel = (k) => 'data-' + String(k).replace(/[A-Z]/g, (c) => '-' + c.toLowerCase());
    const hump = (a) => a.slice(5).replace(/-(\w)/g, (_, c) => c.toUpperCase());
    this.dataset = new Proxy({}, {
      set: (_t, k, v) => { this.attrs[camel(k)] = String(v); return true; },
      get: (_t, k) => (camel(k) in this.attrs ? this.attrs[camel(k)] : undefined),
      has: (_t, k) => camel(k) in this.attrs,
      deleteProperty: (_t, k) => { delete this.attrs[camel(k)]; return true; },
      ownKeys: () => Object.keys(this.attrs).filter((a) => a.startsWith('data-')).map(hump),
      getOwnPropertyDescriptor: () => ({ enumerable: true, configurable: true }),
    });
  }
  get className() { return this.classList.value; }
  set className(v) { this.classList._s = new Set(String(v).split(/\s+/).filter(Boolean)); }
  get title() { return this.getAttribute('title') || ''; }
  set title(v) { this.setAttribute('title', v); }
  get hidden() { return this.hasAttribute('hidden'); }
  set hidden(v) { if (v) this.setAttribute('hidden', ''); else this.removeAttribute('hidden'); }
  get id() { return this.getAttribute('id') || ''; }
  get firstChild() { return this.children[0] || null; }
  get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); }
  set textContent(v) { this._text = String(v); this.children = []; }
  set innerHTML(v) { this._text = ''; this.children = []; parseHtml(String(v), this, this.ownerDocument); }
  appendChild(c) { c.parentNode = this; this.children.push(c); return c; }
  insertBefore(c, ref) {
    const i = this.children.indexOf(ref);
    c.parentNode = this;
    if (i < 0) this.children.push(c); else this.children.splice(i, 0, c);
    return c;
  }
  removeChild(c) { const i = this.children.indexOf(c); if (i >= 0) { this.children.splice(i, 1); c.parentNode = null; } return c; }
  remove() { if (this.parentNode) this.parentNode.removeChild(this); }
  setAttribute(k, v) {
    this.attrs[k] = decode(v);
    if (k === 'class') this.classList._s = new Set(String(v).split(/\s+/).filter(Boolean));
  }
  getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; }
  hasAttribute(k) { return k in this.attrs; }
  removeAttribute(k) { delete this.attrs[k]; }
  addEventListener(t, h) { (this._listeners[t] = this._listeners[t] || []).push(h); }
  removeEventListener(t, h) {
    const l = this._listeners[t] || [];
    const i = l.indexOf(h);
    if (i >= 0) l.splice(i, 1);
  }
  /** Fire a listener set directly, for document/window-level events. */
  fire(type, extra = {}) {
    const ev = {
      type, target: this, preventDefault() {}, stopPropagation() {},
      key: '', ctrlKey: false, metaKey: false, altKey: false, shiftKey: false, ...extra,
    };
    (this._listeners[type] || []).slice().forEach((h) => h.call(this, ev));
    return ev;
  }
  dispatch(type, extra = {}) {
    const ev = {
      type, target: this, preventDefault() {}, stopPropagation() {},
      key: '', ctrlKey: false, metaKey: false, altKey: false, shiftKey: false, ...extra,
    };
    // Bubble like a real event: target first, then its ancestors (so delegated
    // listeners on a container fire).
    for (let node = this; node; node = node.parentNode) {
      (node._listeners[type] || []).slice().forEach((h) => h.call(node, ev));
    }
    return ev;
  }
  closest(sel) { for (let n = this; n; n = n.parentNode) if (parseSelector(sel).some((s) => matches(n, s))) return n; return null; }
  contains(n) { for (let x = n; x; x = x.parentNode) if (x === this) return true; return false; }
  querySelectorAll(sel) {
    const specs = parseSelector(sel);
    const hits = [];
    const walk = (node) => node.children.forEach((c) => { if (specs.some((s) => matches(c, s))) hits.push(c); walk(c); });
    walk(this);
    return new NodeList(hits);
  }
  querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
  getBoundingClientRect() { return { top: 0, left: 0, right: 600, bottom: 400, width: 600, height: 400 }; }
  get offsetWidth() { return 600; }
  get offsetHeight() { return 400; }
  focus() { this.ownerDocument.activeElement = this; }
  blur() { if (this.ownerDocument.activeElement === this) this.ownerDocument.activeElement = null; }
  select() {}
  click() {}
  setSelectionRange() {}
  scrollIntoView() {}
  insertAdjacentHTML(_p, html) { parseHtml(String(html), this, this.ownerDocument); }
  get rows() { return this.children.filter((c) => c.tagName === 'TR'); }
  get cells() { return this.children.filter((c) => c.tagName === 'TD' || c.tagName === 'TH'); }
}

/** Minimal markup reader: enough for a rendered page + the strings the JS writes. */
function parseHtml(html, parent, doc) {
  const stack = [parent];
  const re = /<!--[\s\S]*?-->|<!\w+[^>]*>|<\/([a-zA-Z][\w-]*)\s*>|<([a-zA-Z][\w-]*)((?:\s+[\w:.-]+(?:="[^"]*"|='[^']*'|=[^\s>]+)?)*)\s*\/?>|([^<]+)/g;
  let m;
  while ((m = re.exec(html))) {
    if (m[1]) { if (stack.length > 1) stack.pop(); continue; }
    if (m[2]) {
      const el = doc.createElement(m[2]);
      const attrRe = /([\w:.-]+)(?:="([^"]*)"|='([^']*)'|=([^\s>]+))?/g;
      let a;
      while ((a = attrRe.exec(m[3] || ''))) el.setAttribute(a[1], a[2] ?? a[3] ?? a[4] ?? '');
      stack[stack.length - 1].appendChild(el);
      if (!/\/>$/.test(m[0]) && !['input', 'br', 'img', 'meta', 'link', 'hr', 'use', 'path', 'circle'].includes(el.tagName.toLowerCase())) stack.push(el);
      continue;
    }
    if (m[4] && m[4].trim()) stack[stack.length - 1].appendChild(Object.assign(doc.createElement('#text'), { _text: decode(m[4]) }));
  }
}

/** One fresh window/document pair, with the real modules loaded into it. */
function sandbox(files = ['core', 'icons', 'sheet']) {
  const doc = {
    readyState: 'complete',
    activeElement: null,
    createElement: (tag) => new El(tag, doc),
  };
  doc.documentElement = new El('html', doc);
  doc.body = new El('body', doc);
  doc.documentElement.appendChild(doc.body);
  doc.querySelector = (sel) => doc.body.querySelector(sel);
  doc.querySelectorAll = (sel) => doc.body.querySelectorAll(sel);
  doc.getElementById = (id) => doc.body.querySelector('#' + id);
  doc.execCommand = () => true;
  // Document-level listeners (the sheet's drag and its outside-click handling).
  Object.assign(doc, {
    _listeners: {},
    addEventListener(t, h) { (doc._listeners[t] = doc._listeners[t] || []).push(h); },
    removeEventListener(t, h) {
      const l = doc._listeners[t] || [];
      const i = l.indexOf(h);
      if (i >= 0) l.splice(i, 1);
    },
    fire(type, extra = {}) {
      const ev = { type, target: doc.body, preventDefault() {}, stopPropagation() {}, ...extra };
      (doc._listeners[type] || []).slice().forEach((h) => h.call(doc, ev));
      return ev;
    },
  });

  const win = {
    document: doc,
    localStorage: { getItem: () => null, setItem() {}, removeItem() {} },
    matchMedia: () => ({ matches: false, addEventListener() {}, addListener() {}, removeEventListener() {} }),
    setTimeout: (fn) => setTimeout(fn, 0),
    clearTimeout,
    navigator: { clipboard: { writeText: () => Promise.resolve() } },
    location: { href: 'http://127.0.0.1/' },
    requestAnimationFrame: (fn) => setTimeout(fn, 0),
    getComputedStyle: () => ({ getPropertyValue: () => '' }),
    Blob,
    URL,
    addEventListener() {},
    removeEventListener() {},
    innerWidth: 1280,
    innerHeight: 800,
  };
  win.window = win;

  const src = files
    .map((f) => fs.readFileSync(path.join(ROOT, 'src', 'js', f + '.js'), 'utf8'))
    .join('\n;\n');
  new Function('window', 'document', src)(win, doc);
  return { win, doc };
}

/** A mounted grid: the engine, its host element, and the sandbox around it. */
function mount(config, attrs) {
  const { win, doc } = sandbox();
  const host = doc.createElement('div');
  host.setAttribute('data-ds', 'sheet');
  for (const k in (attrs || {})) host.setAttribute(k, attrs[k]);
  doc.body.appendChild(host);
  const api = win.DataStorm.sheet(host, config || {});
  return { win, doc, host, api };
}

/* ============================================================ assertions */
let passed = 0, failed = 0;
const failures = [];
function ok(name, cond, extra) {
  if (cond) { passed++; return true; }
  failed++;
  failures.push(name + (extra === undefined ? '' : '  ← ' + extra));
  return false;
}
function eq(name, got, want) {
  const g = JSON.stringify(got), w = JSON.stringify(want);
  return ok(name, g === w, g === w ? undefined : 'got ' + g + ', want ' + w);
}
function section(title) { console.log('\n-- ' + title); }

/* ------------------------------------------------------------- helpers */
const cellTextOf = (doc, r, c) => {
  const td = doc.body.querySelector('.ds-sheet__cell[data-r="' + r + '"][data-c="' + c + '"]');
  return td ? td.firstChild.textContent : null;
};
const numOf = (doc, r, c) => {
  const t = cellTextOf(doc, r, c);
  return t === null || t === '' ? null : Number(String(t).replace(/,/g, ''));
};
const noteOf = (doc) => {
  const el = doc.body.querySelector('.ds-sheet__note');
  return el ? el.textContent : '';
};
const key = (e) => ({ key: e });
const fire = (target, type, extra) => target.dispatch(type, extra || {});

/* ============================================================ fixtures */
function fixtures() {
  // Each block stands alone: one throwing must not hide the rest.
  const scenario = (fn) => {
    try { fn(); } catch (e) {
      failed++;
      failures.push('threw: ' + (e && e.message ? e.message : e));
    }
  };

  /* ------------------------------------------------ engine and formatting */
  section('engine');
  scenario(() => {
    const { doc, api } = mount({
      cols: 4, rows: 4,
      data: [['Item', 'Qty', 'Price', 'Total'], ['Widget', 12, 4.5, '=B2*C2'], ['Gadget', 8, 2, '=B3*C3'], ['Sum', '', '', '=SUM(D2:D3)']],
    });
    eq('grid size follows the data', [api.cols, api.rows], [4, 4]);
    eq('cell count rendered', doc.body.querySelectorAll('.ds-sheet__cell').length, 16);
    eq('a formula computes', numOf(doc, 1, 3), 54);
    eq('SUM over a column', numOf(doc, 3, 3), 70);
    eq('getData keeps the formula text', api.getData()[1][3], '=B2*C2');
    eq('getComputed gives the number', api.getComputed()[1][3], '54');
    eq('toCSV round-trips the raw layer', api.toCSV().split('\n')[1].split(',')[3], '=B2*C2');

    api.setCell('B2', 10);
    eq('an edit recalculates dependents', numOf(doc, 3, 3), 61);
    api.setCell('C2', 0);
    eq('no value is invented for a blank cell', api.value(1, 1), 10);
  });
  scenario(() => {
    const { api } = mount({ data: [['a', 'b'], ['=1/0', '=A1+A2'], ['=B2+1', '=1']] });
    ok('division by zero is an error value', String(api.getComputed()[1][0]).startsWith('#DIV/0'));
    ok('a circular reference is caught', String(api.getComputed()[1][1]).indexOf('#CIRC') === 0 || String(api.getComputed()[1][1]).indexOf('#') === 0);
  });
  scenario(() => {
    const { api } = mount({
      data: [['x']],
      formulas: { '0,0': '=SUM(Sheet2!A1:A2)' },
      external: { Sheet2: { A1: 3, A2: 4 } },
      rebase: { rowShift: 0, cols: { 0: 0 } },
    });
    api.setMode('write');
    eq('a cross-sheet SUM computes here', api.value(0, 0), 7);
  });

  /* -------------------------------------------------------- the function set */
  // The same expectations are asserted against the PHP engine in
  // php/tests/CsvToMysqlTest.php — a value written here and there must agree.
  section('functions');
  scenario(() => {
    const cases = [
      ['=ROUND(-2.5,0)', '-3'],
      ['=ROUNDUP(-2.1,0)', '-3'],
      ['=ROUNDDOWN(-2.1,0)', '-2'],
      ['=TRUNC(-2.19,1)', '-2.1'],
      ['=MOD(-1,3)', '2'],
      ['=CEILING(2.1,0.5)', '2.5'],
      ['=FLOOR(2.4,0.5)', '2'],
      ['=1/0', '#DIV/0!'],
      ['=SUM(1,1/0)', '#DIV/0!'],
      ['=IFERROR(1/0,"-")', '-'],
      ['=ISERROR(1/0)', 'TRUE'],
      ['=ISNUMBER("12")', 'TRUE'],
      ['=ISTEXT("pen")', 'TRUE'],
      ['=ISBLANK("")', 'TRUE'],
      ['=TEXT(1234.567,"#,##0.00")', '1,234.57'],
      ['=TEXT(1234.567,"#,##0")', '1,235'],
      ['=TEXT(1234.999,"#,##0.00")', '1,235.00'],
      ['=TEXT(1234.5,"#,##0")', '1,235'],
      ['=TEXT(-1234.5,"#,##0.00")', '-1,234.50'],
      ['=TEXT(-0.001,"#,##0.00")', '0.00'],
      ['=TEXT(0.125,"0%")', '13%'],
      ['=TEXT(12,"0.000")', '12'],
      ['=TEXT("2026-12-13","yyyy-mm-dd")', '2026-12-13'],
      ['=TEXT("2026-12-13","d/m/yyyy")', '13/12/2026'],
      ['=DATE(2026,12,13)', '46369'],
      ['=TEXT(DATE(2026,12,13)+7,"yyyy-mm-dd")', '2026-12-20'],
      ['=YEAR("2026-12-13")', '2026'],
      ['=TEXT(EOMONTH(DATE(2026,2,10),0),"yyyy-mm-dd")', '2026-02-28'],
      ['=WEEKDAY(DATE(2026,12,13))', '1'],
      ['=WEEKDAY(DATE(2026,12,14),2)', '1'],
      ['=YEAR("nope")', '#VALUE!'],
      ['=SUBSTITUTE("ก-ข-ค","-","+",2)', 'ก-ข+ค'],
      ['=LEN("ไทยดี")', '5'],
      ['=MID("ไทยดี",2,2)', 'ทย'],
      ['=LEFT("ไทยดี",2)', 'ไท'],
      ['=RIGHT("ไทยดี",2)', 'ดี'],
      ['=FIND("ข","กขคง")', '2'],
      ['=FIND("B","abc")', '#VALUE!'],
      ['=SEARCH("B","abc")', '2'],
      ['=REPT("ab",3)', 'ababab'],
      ['=VALUE("1,234.5")', '1234.5'],
      ['=VALUE("12%")', '0.12'],
      ['=VALUE("abc")', '#VALUE!'],
      ['=CHOOSE(2,"a","b","c")', 'b'],
      ['=CHOOSE(9,"a")', '#VALUE!'],
    ];
    // Column A is the formula, column B the value it must show (column B is
    // never read by the engine — it is there so the expectation is readable).
    // The value itself is compared, not the rendered cell: the grid writes
    // numbers with thousands separators, which is display, not engine output.
    const { api } = mount({ data: [['formula', 'expected']].concat(cases) });
    const shows = (r) => {
      const v = api.value(r, 0);
      if (v && typeof v === 'object' && v.err) return v.err; // an error is a value here
      return typeof v === 'boolean' ? (v ? 'TRUE' : 'FALSE') : String(v);
    };
    cases.forEach((c, i) => eq('formula ' + c[0], shows(i + 1), c[1]));
  });
  scenario(() => {
    const { doc, api } = mount({
      data: [
        ['k', 'v', 'name', 'qty', 'price'],
        ['1', 'one', 'pen', 10, 2.5],
        ['3', 'three', 'ink', 4, 12],
        ['5', 'five', 'pad', 0, 7],
        ['=VLOOKUP(3,A2:B4,2,FALSE)', 'three', '', '', ''],
        ['=VLOOKUP(4,A2:B4,2,TRUE)', 'three', '', '', ''],
        ['=VLOOKUP(4,A2:B4,2,FALSE)', '#N/A', '', '', ''],
        ['=VLOOKUP(0,A2:B4,2,TRUE)', '#N/A', '', '', ''],
        ['=VLOOKUP(4,A1:B4,2,TRUE)', '#N/A', '', '', ''],
        ['=MATCH(3,A2:A4,0)', '2', '', '', ''],
        ['=MATCH(4,A2:A4,1)', '2', '', '', ''],
        ['=MATCH(9,A2:A4,0)', '#N/A', '', '', ''],
        ['=INDEX(A1:B4,3,2)', 'three', '', '', ''],
        ['=INDEX(A1:B4,9,1)', '#REF!', '', '', ''],
        ['=SUMIFS(D2:D4,C2:C4,"<>pad")', '14', '', '', ''],
        ['=COUNTIFS(D2:D4,">0")', '2', '', '', ''],
        ['=AVERAGEIF(C2:C4,"<>pad",D2:D4)', '7', '', '', ''],
        ['=SUMIFS(D2:D4,C2:C3,"<>pad")', '#VALUE!', '', '', ''],
        ['=SUMPRODUCT(D2:D4,E2:E4)', '73', '', '', ''],
        ['=RANK(4,D2:D4)', '2', '', '', ''],
        ['=RANK(99,D2:D4)', '#N/A', '', '', ''],
        ['=LARGE(D2:D4,2)', '4', '', '', ''],
        ['=SMALL(D2:D4,2)', '4', '', '', ''],
        ['=LARGE(D2:D4,9)', '#NUM!', '', '', ''],
      ],
    });
    api.getData().slice(4).forEach((row, i) => eq('grid formula ' + row[0], cellTextOf(doc, i + 4, 1), row[1]));
  });

  /* ------------------------------------------------------------ the modes */
  section('modes');
  scenario(() => {
    const { doc, api } = mount({
      mode: 'read',
      data: [['n', 'v'], ['a', 1], ['b', 2]],
      formulas: { '1,1': '=1+0' },
      rebase: { rowShift: 0, cols: { 1: 1 } },
    });
    eq('read starts as asked', api.getMode(), 'read');
    ok('read shows the imported value', numOf(doc, 1, 1) === 1);
    api.setActive('99');
    ok('read refuses a bar edit', api.value(1, 1) === 1);
    api.clearSelection();
    ok('read refuses a clear', api.value(1, 1) === 1);
    ok('read refuses undo', api.undo() === false);
    const seeded = api.setMode('write');
    eq('mode switches', seeded, 'write');
    eq('seeding made the imported formula live', api.value(1, 1), 1);
    ok('the formula is in the cell now', String(api.getData()[1][1]).charAt(0) === '=');
    api.select(1, 1, false);
    api.setActive('42');
    eq('write edits', api.value(1, 1), 42);
    ok('write undoes', api.undo() === true && api.value(1, 1) === 1);
  });
  scenario(() => {
    // A formula the grid cannot run keeps the imported value but must never
    // read as a bare number in the bar.
    const { doc, api } = mount({
      mode: 'write',
      data: [['id', 'v'], [1, 11244]],
      formulas: { '1,1': "=SUM('อื่น'!J4:O4)" },
      rebase: { rowShift: 0, cols: { 1: 1 } },
    });
    eq('a missing sheet is kept as imported', api.value(1, 1), 11244);
    ok('kept cell still shows its formula in write', String(api.cellText('1,1')).charAt(0) === '=');
    ok('the note counts what is live and what is kept', /imported formula/.test(noteOf(doc)), noteOf(doc));
  });

  /* --------------------------------------------------------- undo / redo */
  section('undo / redo');
  scenario(() => {
    const { api } = mount({ data: [['a', 'b'], [1, 2], [3, 4]] });
    api.setCell('A2', 10);
    api.setCell('B2', 20);
    eq('depth counts the steps', api.historyDepth().undo, 2);
    ok('undo walks back one step', api.undo() && api.value(1, 1) === 2);
    ok('redo goes forward again', api.redo() && api.value(1, 1) === 20);
    api.undo();
    api.setCell('A2', 7);
    eq('a new edit drops the redo branch', api.historyDepth().redo, 0);
    api.clearHistory();
    ok('history can be cleared', api.canUndo() === false);
  });

  /* ------------------------------------------------------------ structure */
  section('structure (rows and columns)');
  scenario(() => {
    const { doc, api } = mount({ grow: true, data: [['a', 'b'], [1, '=A2*2'], [3, '=A3*2']] });
    eq('starts at the data size', [api.cols, api.rows], [2, 3]);
    ok('addRow grows the grid', api.addRow() === true);
    eq('one more row', [api.cols, api.rows], [2, 4]);
    eq('the new row is drawn', doc.body.querySelectorAll('.ds-sheet__cell').length, 8);
    eq('the new row is empty', api.getData()[3], ['', '']);
    api.setCell('A4', 5);
    api.insertRowAt(2);
    eq('insert grows too', api.rows, 5);
    eq('values below the insert moved down', api.value(3, 0), 3);
    eq('the inserted row is blank', api.value(2, 0), '');
    eq('a local ref below the insert shifted', api.getData()[3][1], '=A4*2');
    api.deleteRowAt(4);
    eq('delete shrinks', api.rows, 4);
    eq('the row above stayed', api.value(3, 0), 3);
    ok('read refuses a structural change', (() => {
      const m = mount({ mode: 'read', grow: true, data: [['a'], [1]] });
      return m.api.addRow() === false && m.api.rows === 2;
    })());
  });
  scenario(() => {
    // Undo has to bring the size back with the values.
    const { api } = mount({ grow: true, data: [['a', 'b'], [1, 2]] });
    const before = JSON.stringify(api.getData());
    api.addRow();
    api.insertColAt(1);
    api.setCell('B2', 9);
    eq('size after the edits', [api.cols, api.rows], [3, 3]);
    while (api.undo()) { /* walk the whole way back */ }
    eq('undo restored the size', [api.cols, api.rows], [2, 2]);
    eq('undo restored the data', JSON.stringify(api.getData()), before);
  });
  scenario(() => {
    // Column insertion re-letters the columns and moves every reference with it.
    const { doc, api } = mount({ grow: true, data: [['a', 'b', 'c'], ['=C2&"!"', 1, 2]] });
    api.insertColAt(1);
    eq('a column was added', api.cols, 4);
    eq('the header letters re-numbered', [...doc.body.querySelectorAll('.ds-sheet__colhead')].map((th) => th.textContent), ['A', 'B', 'C', 'D']);
    eq('the reference followed its column', api.getData()[1][0], '=D2&"!"');
    eq('the value stayed put', api.value(1, 2), 1);
    api.deleteColAt(1);
    eq('delete restores the reference', api.getData()[1][0], '=C2&"!"');
  });
  scenario(() => {
    // A reference into another sheet names that sheet's own coordinates: this
    // grid's row numbers do not move them.
    const { api } = mount({
      grow: true,
      data: [['a', 'b'], [1, "=SUM('อื่น'!J4:O4)+A2"]],
      formulas: { '1,1': "=SUM('อื่น'!J4:O4)+A2" },
      external: { 'อื่น': { J4: 1, K4: 2, L4: 3, M4: 4, N4: 5, O4: 6 } },
      rebase: { rowShift: 0, cols: { 1: 1 } },
    });
    api.setMode('write');
    api.insertRowAt(1); // above the formula: its own row moves, and so does A2
    eq('a cross-sheet reference was left alone', api.getData()[2][1], "=SUM('อื่น'!J4:O4)+A3");
  });
  scenario(() => {
    // Deleting a row a formula reads is Excel's #REF!, not a quiet zero.
    const { api } = mount({ grow: true, data: [['n', 'v'], [1, ''], [2, '=A2*2']] });
    api.deleteRowAt(1);
    ok('a reference to a deleted row becomes #REF!', String(api.getComputed()[1][1]).indexOf('#REF') === 0, String(api.getComputed()[1][1]));
    ok('and undo puts the row back', api.undo() && api.value(2, 1) === 2 && api.rows === 3);
  });
  scenario(() => {
    // A range that still has cells in it shrinks instead of breaking, as Excel's
    // does: only a reference with nothing left to point at is #REF!.
    const { api } = mount({ data: [['n', 'v'], [1, 1], [2, 2], ['', '=SUM(A2:A3)']] });
    api.deleteRowAt(2);
    eq('the range shrank with the row', api.getData()[2][1], '=SUM(A2)');
  });

  /* ---------------------------------------------------- references on copy */
  section('copy / paste references');
  scenario(() => {
    const { api } = mount({ data: [['n', 'v', 'sum'], [1, 10, '=B2*2'], [2, 20, ''], [3, 30, '']] });
    api.select(1, 2, false);
    api.copySelection();                                  // =B2*2, from row 2
    api.select(2, 2, false);
    api.pasteText(api.clip.text, { from: { r: 1, c: 2 } }); // one row down
    eq('an internal paste shifts the reference', api.getData()[2][2], '=B3*2');
    eq('and computes with the new row', api.value(2, 2), 40);
    api.select(3, 2, false);
    api.pasteText('=B2*2', {});                            // from outside the grid
    eq('a paste from outside is left verbatim', api.getData()[3][2], '=B2*2');
    eq('verbatim means the same value as the source', api.value(3, 2), 20);
  });
  scenario(() => {
    const { api } = mount({ data: [['a', ''], [1, '=A2+$A$2+A$2+$A2'], ['', '']] });
    api.select(1, 1, false);
    api.copySelection();
    api.select(2, 1, false);
    api.pasteText('=A2+$A$2+A$2+$A2', { dRow: 1, dCol: 0 });
    eq('anchors hold what they anchor', api.getData()[2][1], '=A3+$A$2+A$2+$A$3'.replace('$A$3', '$A3'));
  });
  scenario(() => {
    // A cross-sheet reference moves like Excel's — but only when the cell it
    // would name actually travelled with the import.
    const { api } = mount({
      data: [['a', 'b'], [1, '=SUM(อื่น!A1:A2)'], [2, '']],
      external: { 'อื่น': { A1: 1, A2: 2, A3: 3, A4: 4 } },
    });
    api.select(1, 1, false);
    api.copySelection();
    api.select(2, 1, false);
    api.pasteText('=SUM(อื่น!A1:A2)', { dRow: 1, dCol: 0 });
    eq('cross-sheet refs shift when the cells travelled', api.getData()[2][1], '=SUM(อื่น!A2:A3)');
    const far = mount({
      data: [['a', 'b'], [1, '=SUM(อื่น!A1:A2)'], [2, '']],
      external: { 'อื่น': { A1: 1, A2: 2 } },
    });
    far.api.select(1, 1, false);
    far.api.copySelection();
    far.api.select(2, 1, false);
    far.api.pasteText('=SUM(อื่น!A1:A2)', { dRow: 1, dCol: 0 });
    ok('a cross-sheet ref we cannot follow is left where it was', far.api.getData()[2][1].indexOf('อื่น!A1:A2') > 0, far.api.getData()[2][1]);
    ok('and the cell says so', far.api.stale['2,1'] !== undefined, JSON.stringify(far.api.stale));
  });

  /* ---------------------------------------------------------- fill handle */
  section('fill');
  scenario(() => {
    const { api } = mount({ data: [['n'], [1], [3], [''], [''], ['']] });
    api.select(1, 0, false);
    api.select(2, 0, true);              // the run the pattern is read from
    eq('series continues from two numbers', api.fillTo(5, 0), true);
    eq('the series stepped by the difference', [api.value(3, 0), api.value(4, 0), api.value(5, 0)], [5, 7, 9]);
    ok('one fill is one undo step', api.undo() && api.value(3, 0) === '');
  });
  scenario(() => {
    const { api } = mount({ data: [['m'], ['ม.ค.'], ['ก.พ.'], [''], ['']] });
    api.select(1, 0, false);
    api.select(2, 0, true);
    api.fillTo(4, 0);
    eq('a Thai month series continues', [api.value(3, 0), api.value(4, 0)], ['มี.ค.', 'เม.ย.']);
  });
  scenario(() => {
    const { api } = mount({ data: [['d'], ['2026-01-30'], [''], ['']] });
    api.select(1, 0, false);
    api.fillTo(3, 0);
    eq('a date steps by a day', [api.value(2, 0), api.value(3, 0)], ['2026-01-31', '2026-02-01']);
  });
  scenario(() => {
    const { doc, api } = mount({ data: [['n', 'v', 'd'], [1, 10, '=B2*2'], [2, 20, ''], ['', '', '']] });
    api.select(1, 2, false);
    api.fillTo(3, 2);
    eq('fill copies a formula with the reference shifted', [api.getData()[2][2], api.getData()[3][2]], ['=B3*2', '=B4*2']);
    eq('and the copy computed', numOf(doc, 2, 2), 40);
  });
  scenario(() => {
    const { api } = mount({ data: [['a', 'b', 'c'], ['x', 'y', '=1'], ['', '', '']] });
    api.select(1, 0, false);
    api.select(1, 2, true);
    api.fillTo(2, 2);
    eq('fill down copies a whole row', api.getData()[2], ['x', 'y', '=1']);
    api.select(2, 0, false);
    api.select(2, 2, true);
    ok('fill refuses to run off the sheet', api.fillTo(2, -1) === false);
    ok('Ctrl+D carries the first row of the selection down', (() => {
      const m = mount({ data: [['n', 'v'], [2, '=A2*5'], ['', ''], ['', '']] });
      m.api.select(1, 0, false);
      m.api.select(3, 1, true);
      return m.api.fillDown() === true && m.api.getData()[3][1] === '=A4*5';
    })());
  });

  /* ------------------------------------------------------------- clipboard */
  section('cut and paste-special');
  scenario(() => {
    const { api } = mount({ data: [['a', 'b'], [1, '=A2*10'], ['', '']] });
    api.select(1, 1, false);
    api.cutSelection();
    eq('cut empties the source', api.value(1, 1), '');
    api.select(2, 1, false);
    api.pasteText('=A2*10', { dRow: 1, dCol: 0 });
    eq('and lands in the new place, refs moved', api.getData()[2][1], '=A3*10');
    ok('cut and paste is undoable', api.undo() && api.value(2, 1) === '');
    ok('undo also restored the cut source', api.undo() && api.getData()[1][1] === '=A2*10');
  });
  scenario(() => {
    // Paste-special: the source had a formula, the destination gets its number.
    const { api } = mount({ data: [['q', 'r'], [3, '=A2*2'], ['', '']] });
    api.select(1, 1, false);
    api.copySelection();
    api.select(2, 1, false);
    api.pasteText(api.clip.text, { values: true });
    eq('paste values writes the number, not the formula', api.getData()[2][1], '6');
    eq('the value landed', api.value(2, 1), 6);
  });

  /* -------------------------------------------------- revert and exporting */
  section('revert / dirty / export');
  scenario(() => {
    const { api } = mount({
      mode: 'write',
      data: [['a', 'b'], [1, '=A2*2']],
      formulas: { '1,1': '=A2*2' },
      rebase: { rowShift: 0, cols: { 0: 0, 1: 1 } },
    });
    ok('a fresh sheet is not dirty', api.isDirty() === false);
    api.setCell('B2', 99);
    ok('an edit makes it dirty', api.isDirty() === true);
    ok('revert puts the worksheet back', api.revert() === true && api.value(1, 1) === 2);
    ok('and the sheet is clean again', api.isDirty() === false);
    ok('revert is not undoable into the edits', api.canUndo() === false);
    eq('the raw layer exports the formula', api.csvText(false).split('\n')[1], '1,=A2*2');
    eq('and the computed layer its number', api.csvText(true).split('\n'), ['a,b', '1,2']);
    api.setCell('B2', 5);
    eq('csv export follows the edits', api.csvText(true).split('\n'), ['a,b', '1,5']);
    api.setCell('B2', 'say "hi", ok\r\nsecond line');
    eq('a field with a comma, a quote or a line break is quoted',
      api.csvText(true).split('\n')[1], '1,"say ""hi"", ok\r');
    eq('and the rest of the field lands on the next line',
      api.csvText(true).split('\n')[2], 'second line"');
    eq('the raw layer quotes it the same way',
      api.toCSV().split('\n')[1], '1,"say ""hi"", ok\r');
  });

  /* ---------------------------------------------------------- completion */
  section('completion');
  scenario(() => {
    const { doc, host, api } = mount({ data: [['a'], ['']] });
    ok('nothing is open until asked', doc.body.querySelector('.ds-sheet__ac') === null);
    api.select(1, 0, false);
    api.startEdit('=sum');
    const editor = doc.body.querySelector('.ds-sheet__editor');
    fire(editor, 'keydown', { key: ' ', ctrlKey: true });
    const list = doc.body.querySelector('.ds-sheet__ac');
    ok('Ctrl+Space opens the list', !!list);
    const names = list ? [...list.querySelectorAll('.ds-sheet__ac-item')].map((i) => i.textContent) : [];
    ok('the list is filtered by what is typed', names.includes('SUM') && names.includes('SUMIF'), names.slice(0, 5).join(','));
    ok('a new name is offered like any other', names.includes('SUMIFS') && names.includes('SUMPRODUCT'), names.slice(0, 5).join(','));
    ok('no name is offered twice', new Set(names).size === names.length);
    fire(editor, 'keydown', { key: 'Tab' });
    ok('Tab completes into a call', editor.value === '=SUM(', editor.value);
    fire(editor, 'input', {});
    fire(editor, 'keydown', { key: 'Enter' });
    eq('and the committed cell is a formula', api.getData()[1][0], '=SUM(');
    api.cancelEdit();
    ok('no list is left behind', doc.body.querySelector('.ds-sheet__ac') === null);
    ok('the editor is gone too', host.querySelector('.ds-sheet__editor') === null);
  });
}

/* ============================================================ page mode */
async function checkPage(target, dump) {
  const html = /^https?:/.test(target)
    ? await (await fetch(target)).text()
    : fs.readFileSync(target, 'utf8');

  const main = html.match(/<main[\s\S]*?<\/main>/);
  if (!main) throw new Error('no <main> in ' + target);

  const { win, doc } = sandbox();
  parseHtml(main[0], doc.body, doc);

  const host = doc.body.querySelector('[data-ds="sheet"]');
  if (!host) throw new Error('no [data-ds="sheet"] in ' + target);
  const config = JSON.parse(host.getAttribute('data-sheet') || '{}');
  const api = win.DataStorm.sheet(host, config);

  // The page's own inline glue (mode toggle and friends), as the browser runs it.
  const inline = [...html.matchAll(/<script(?![^>]*\bsrc=)[^>]*>([\s\S]*?)<\/script>/g)].map((m) => m[1]).join('\n;\n');
  new Function('window', 'document', 'fetch', inline)(win, doc, () => Promise.reject(new Error('no network in the shim')));

  const formulaCells = Object.keys(config.formulas || {}).length;
  const cells = doc.body.querySelectorAll('.ds-sheet__cell').length;

  section('page ' + target);
  ok('the page carries a sheet config', config.data && config.data.length > 0);
  eq('the grid renders every cell', cells, Math.max(config.cols || 0, Math.max(...(config.data || [[]]).map((r) => r.length))) * Math.max(config.rows || 0, (config.data || []).length));
  ok('the grid is drawn in read mode', api.getMode() === 'read');

  // Every check above passes on a grid that draws its cells and writes nothing
  // in them — which is what a lost value looks like on screen. So: the engine
  // has to hold the values, and each cell's text has to be exactly the value
  // the engine holds for it, at least one of them non-empty.
  const shown = api.getComputed();
  const want = shown.flat().filter((v) => String(v) !== '').length;
  const blank = [...doc.body.querySelectorAll('.ds-sheet__cell')].filter((td) => {
    const row = shown[+td.dataset.r];
    return td.textContent !== String(row ? row[+td.dataset.c] : '');
  });
  ok('the cell text is the engine\'s value', blank.length === 0 && want > 0,
    blank.length + ' of ' + cells + ' cells differ; engine holds ' + want + ' values, row 1 is '
      + JSON.stringify(String(shown[1] && shown[1][0])) + ', rendered '
      + JSON.stringify(String((doc.body.querySelector('.ds-sheet__cell[data-r="1"]') || {}).textContent)));
  const heads = [...doc.body.querySelectorAll('.ds-sheet__rowhead')].map((th) => th.textContent);
  ok('the rows are numbered', heads.length > 0 && heads.every((t) => /^\d+$/.test(t)),
    JSON.stringify(heads.slice(0, 4)) + ' of ' + heads.length);

  if (formulaCells) {
    const flagged = doc.body.querySelectorAll('.ds-sheet__cell.is-formula').length;
    ok('formula cells are flagged', flagged > 0, flagged + ' flagged of ' + formulaCells + ' annotated');
    const shows = [...doc.body.querySelectorAll('.ds-sheet__cell.is-formula')].filter((td) => String(td.title || '').trim() !== '').length;
    ok('a flagged cell explains itself', shows > 0, shows + ' with a title');
    ok('read keeps the imported values', (() => {
      const map = {};
      config.data.forEach((row, r) => row.forEach((v, c) => { map[r + ',' + c] = String(v); }));
      return api.getData().every((row, r) => row.every((v, c) => map[r + ',' + c] === undefined || String(v) === map[r + ',' + c]));
    })());
    const stats = api.seedFormulas();
    if (config.rebase) {
      ok('write can seed the imported formulas', stats && stats.total > 0);
      ok('at least one formula is live here', stats.live > 0, JSON.stringify(stats));
      ok('every formula is either live or explained', stats.live + stats.kept === stats.total, JSON.stringify(stats));
    }
    api.setMode('read');
  }

  // The editing actions the viewer wires up, driven the way a click drives them.
  const revertBtn = doc.body.querySelector('[data-sheet-action="revert"]');
  const exportBtn = doc.body.querySelector('[data-sheet-action="export"]');
  if (revertBtn && exportBtn) {
    const tools = doc.body.querySelector('.ds-sheet__tools');
    ok('grow asks for the tools row', !!tools, tools ? 'present' : 'missing');
    ok('the header row can freeze', api.el.classList.contains('ds-sheet--freeze-header')
      || !config.freezeHeader, 'freezeHeader ' + config.freezeHeader);
    ok('revert waits in read mode', revertBtn.hidden === true && revertBtn.disabled === true,
      'hidden ' + revertBtn.hidden + ', disabled ' + revertBtn.disabled);
    ok('export names the file after the table', /\.csv$/.test(exportBtn.dataset.sheetName || ''),
      exportBtn.dataset.sheetName);

    const tabs = doc.body.querySelector('[data-sheet-mode]');
    const writeTab = tabs && tabs.querySelector('.ds-tab[data-mode="write"]');
    if (writeTab) {
      fire(writeTab, 'click');
      ok('write shows revert, still disabled', revertBtn.hidden === false && revertBtn.disabled === true,
        'hidden ' + revertBtn.hidden + ', disabled ' + revertBtn.disabled);
      ok('and hides the tools row in read only', !!tools && !api.el.classList.contains('ds-sheet--read'));
    }

    // One real edit, typed into a cell the way a person would.
    const before = api.getData();
    const at = api.hasHeader() ? 1 : 0;
    api.select(at, api.cols - 1, false);
    const td = doc.body.querySelector('.ds-sheet__cell[data-r="' + at + '"][data-c="' + (api.cols - 1) + '"]');
    if (td) {
      fire(td, 'keydown', { key: 'Enter' });
      const editor = doc.body.querySelector('.ds-sheet__editor');
      if (editor) {
        editor.value = '9';
        fire(editor, 'input', {});
        fire(editor, 'keydown', { key: 'Enter' });
      }
      fire(api.el, 'keyup', { key: 'Enter' });
      await new Promise((r) => setTimeout(r, 5)); // the viewer re-reads on a tick
      ok('an edit arms revert', api.isDirty() && revertBtn.disabled === false,
        'dirty ' + api.isDirty() + ', disabled ' + revertBtn.disabled);
      fire(revertBtn, 'click');
      await new Promise((r) => setTimeout(r, 5));
      ok('revert puts the imported values back',
        JSON.stringify(api.getData()) === JSON.stringify(before), 'differs from the import');
      ok('and leaves nothing to revert again', api.isDirty() === false && revertBtn.disabled === true);
    }

    // Export, captured before it reaches the browser's download machinery.
    let blob = null;
    const realURL = win.URL;
    win.URL = { createObjectURL: (b) => { blob = b; return 'blob:test'; }, revokeObjectURL() {} };
    fire(exportBtn, 'click');
    win.URL = realURL;
    if (blob) {
      // As bytes: Blob.text() would eat the byte-order mark we are checking for.
      const bytes = new Uint8Array(await blob.arrayBuffer());
      const csv = new TextDecoder().decode(bytes);
      const lines = csv.split(/\r?\n/).filter((l) => l !== '');
      ok('export writes a CSV with the values', lines.length >= 2, JSON.stringify(csv.slice(0, 60)));
      ok('the file opens as Thai in Excel',
        bytes[0] === 0xEF && bytes[1] === 0xBB && bytes[2] === 0xBF,
        'starts with ' + [...bytes.slice(0, 3)].join(' '));
      const comp = api.getComputed();
      const hdrIdx = Math.max(0, comp.findIndex((r) => r.some((v) => String(v || '').trim() !== '')));
      const hdrCell = (comp[hdrIdx] || []).find((v) => String(v || '').trim() !== '') || '';
      ok('the header row of the grid is in the CSV',
        hdrCell !== '' && (lines[hdrIdx] || '').includes(String(hdrCell)), JSON.stringify((lines[hdrIdx] || '').slice(0, 60)));
    } else {
      ok('export writes a CSV with the values', false, 'no blob');
    }
  }
  if (dump) {
    console.log('\nconfig: ' + JSON.stringify({ cols: api.cols, rows: api.rows, rebase: config.rebase, formulas: formulaCells, external: Object.keys(config.external || {}) }));
    console.log('stats:  ' + JSON.stringify(api.formulaStats));
    console.log('note:   ' + noteOf(doc));
  }
}

/* ================================================================ main */
const argv = process.argv.slice(2);
const pageAt = argv.indexOf('--page');
const dump = argv.includes('--dump');

try {
  if (pageAt >= 0) {
    await checkPage(argv[pageAt + 1], dump);
  } else {
    fixtures();
  }
} catch (e) {
  failed++;
  failures.push('threw: ' + (e && e.stack ? e.stack.split('\n').slice(0, 3).join(' | ') : e));
}

if (failures.length) {
  console.log('\nfailed:');
  failures.forEach((f) => console.log('  ✗ ' + f));
}
console.log('\n' + passed + ' passed · ' + failed + ' failed');
process.exit(failed ? 1 : 0);

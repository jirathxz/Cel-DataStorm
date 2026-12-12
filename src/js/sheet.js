/* ==========================================================================
   LIB-DataStorm · sheet
   An Excel-like editable grid with a formula/function engine.

   Engine supports: cell refs (A1, $A$1), ranges (A1:B3), operators
   (+ - * / ^ %), string concat (&), comparisons (= <> < > <= >=), and
   functions: SUM, AVERAGE, COUNT, COUNTA, MIN, MAX, MEDIAN, PRODUCT, STDEV,
   ROUND/ROUNDUP/ROUNDDOWN, ABS, SQRT, POWER, INT, MOD, SIGN, EXP, LN, LOG,
   IF, IFERROR, AND, OR, NOT, CONCAT, LEN, UPPER, LOWER, TRIM, LEFT, RIGHT,
   MID, SUMIF, COUNTIF, PI, TODAY, NOW.

   Usage:
     DataStorm.sheet(el, { cols: 6, rows: 10, data: [["=SUM(A1:A3)"]] })
     <div data-ds="sheet" data-sheet='{"cols":6,"rows":8,"data":[[...]]}'></div>
   ========================================================================== */
(function (window, document) {
  "use strict";

  var DataStorm = window.DataStorm;
  var utils = DataStorm.utils;
  var esc = utils.escapeHtml;

  /* ============================================================== refs */
  function colName(c) {
    var s = "";
    c = c + 1;
    while (c > 0) {
      var m = (c - 1) % 26;
      s = String.fromCharCode(65 + m) + s;
      c = Math.floor((c - 1) / 26);
    }
    return s;
  }
  function colIndex(name) {
    var c = 0;
    name = name.toUpperCase();
    for (var i = 0; i < name.length; i++) c = c * 26 + (name.charCodeAt(i) - 64);
    return c - 1;
  }
  function refToRC(ref) {
    var m = /^\$?([A-Za-z]{1,3})\$?([0-9]{1,7})$/.exec(ref);
    if (!m) return null;
    return { r: parseInt(m[2], 10) - 1, c: colIndex(m[1]) };
  }
  function keyOf(r, c) { return r + "," + c; }

  /* ====================================================== value helpers */
  function isErr(v) { return v && typeof v === "object" && typeof v.err === "string"; }
  function isRange(v) { return v && typeof v === "object" && v.__range === true; }
  function err(code) { return { err: code }; }

  function toNum(v) {
    if (isErr(v)) throw new Error(v.err);
    if (isRange(v)) { var flat = flatten(v); return flat.length ? toNum(flat[0]) : 0; }
    if (typeof v === "number") return v;
    if (typeof v === "boolean") return v ? 1 : 0;
    if (v == null || v === "") return 0;
    var n = Number(String(v).replace(/,/g, ""));
    if (isNaN(n)) throw new Error("#VALUE!");
    return n;
  }
  function toStr(v) {
    if (isErr(v)) throw new Error(v.err);
    if (isRange(v)) { var flat = flatten(v); return flat.length ? toStr(flat[0]) : ""; }
    if (v == null) return "";
    if (typeof v === "boolean") return v ? "TRUE" : "FALSE";
    if (typeof v === "number") return String(v);
    return String(v);
  }
  function flatten(v, out) {
    out = out || [];
    if (isRange(v)) { v.rows.forEach(function (row) { row.forEach(function (x) { flatten(x, out); }); }); return out; }
    if (Array.isArray(v)) { v.forEach(function (x) { flatten(x, out); }); return out; }
    out.push(v);
    return out;
  }
  function nums(args) {
    var flat = flatten(args, []);
    var out = [];
    flat.forEach(function (v) {
      if (v === "" || v == null || isErr(v)) return;
      if (typeof v === "number") out.push(v);
      else if (typeof v === "boolean") out.push(v ? 1 : 0);
      else { var n = Number(String(v).replace(/,/g, "")); if (!isNaN(n)) out.push(n); }
    });
    return out;
  }
  function raw(args) { return flatten(args, []); }
  function rest(args) { return Array.prototype.slice.call(args); }

  function matchCriteria(value, criteria) {
    if (typeof criteria === "string") {
      var m = /^(>=|<=|<>|=|>|<)\s*(.*)$/.exec(criteria);
      if (m) {
        var op = m[1], rhs = m[2];
        var rn = Number(String(rhs).replace(/,/g, ""));
        var ln = Number(value);
        var bothNum = !isNaN(rn) && !isNaN(ln) && rhs.trim() !== "";
        var a = bothNum ? ln : String(value).toLowerCase();
        var b = bothNum ? rn : rhs.toLowerCase();
        switch (op) {
          case ">": return a > b;
          case "<": return a < b;
          case ">=": return a >= b;
          case "<=": return a <= b;
          case "=": return a === b;
          case "<>": return a !== b;
        }
      }
      var rn2 = Number(String(criteria).replace(/,/g, ""));
      if (!isNaN(rn2) && String(value) !== "") return Number(value) === rn2;
      return String(value).toLowerCase() === String(criteria).toLowerCase();
    }
    if (typeof criteria === "number") return Number(value) === criteria;
    return String(value) === String(criteria);
  }

  /* ========================================================== functions */
  var FUNCS = {
    SUM: function () { return nums(rest(arguments)).reduce(function (s, n) { return s + n; }, 0); },
    AVERAGE: function () { var n = nums(rest(arguments)); return n.length ? n.reduce(function (s, x) { return s + x; }, 0) / n.length : err("#DIV/0!"); },
    COUNT: function () { return nums(rest(arguments)).length; },
    COUNTA: function () { return raw(rest(arguments)).filter(function (v) { return v !== "" && v != null; }).length; },
    MIN: function () { var n = nums(rest(arguments)); return n.length ? Math.min.apply(null, n) : 0; },
    MAX: function () { var n = nums(rest(arguments)); return n.length ? Math.max.apply(null, n) : 0; },
    PRODUCT: function () { var n = nums(rest(arguments)); return n.length ? n.reduce(function (s, x) { return s * x; }, 1) : 0; },
    MEDIAN: function () { var n = nums(rest(arguments)).sort(function (x, y) { return x - y; }); if (!n.length) return err("#NUM!"); var m = Math.floor(n.length / 2); return n.length % 2 ? n[m] : (n[m - 1] + n[m]) / 2; },
    STDEV: function () { var n = nums(rest(arguments)); if (n.length < 2) return err("#DIV/0!"); var mu = n.reduce(function (s, x) { return s + x; }, 0) / n.length; var v = n.reduce(function (s, x) { return s + (x - mu) * (x - mu); }, 0) / (n.length - 1); return Math.sqrt(v); },
    ROUND: function (a, b) { var d = Math.pow(10, toNum(b == null ? 0 : b)); return Math.round(toNum(a) * d) / d; },
    ROUNDUP: function (a, b) { var d = Math.pow(10, toNum(b == null ? 0 : b)); return Math.ceil(toNum(a) * d) / d; },
    ROUNDDOWN: function (a, b) { var d = Math.pow(10, toNum(b == null ? 0 : b)); return Math.floor(toNum(a) * d) / d; },
    ABS: function (a) { return Math.abs(toNum(a)); },
    SQRT: function (a) { return Math.sqrt(toNum(a)); },
    POWER: function (a, b) { return Math.pow(toNum(a), toNum(b)); },
    INT: function (a) { return Math.floor(toNum(a)); },
    MOD: function (a, b) { return toNum(a) % toNum(b); },
    SIGN: function (a) { return Math.sign(toNum(a)); },
    EXP: function (a) { return Math.exp(toNum(a)); },
    LN: function (a) { return Math.log(toNum(a)); },
    LOG: function (a, b) { return b == null ? Math.log10(toNum(a)) : Math.log(toNum(a)) / Math.log(toNum(b)); },
    PI: function () { return Math.PI; },
    IF: function (a, b, c) { return truthy(a) ? b : (c === undefined ? false : c); },
    IFERROR: function (a, b) { return isErr(a) ? b : a; },
    AND: function () { return raw(rest(arguments)).every(truthy); },
    OR: function () { return raw(rest(arguments)).some(truthy); },
    NOT: function (a) { return !truthy(a); },
    CONCAT: function () { return raw(rest(arguments)).map(toStr).join(""); },
    LEN: function (a) { return toStr(a).length; },
    UPPER: function (a) { return toStr(a).toUpperCase(); },
    LOWER: function (a) { return toStr(a).toLowerCase(); },
    TRIM: function (a) { return toStr(a).trim(); },
    LEFT: function (a, b) { return toStr(a).slice(0, b == null ? 1 : toNum(b)); },
    RIGHT: function (a, b) { var s = toStr(a); var n = b == null ? 1 : toNum(b); return s.slice(Math.max(0, s.length - n)); },
    MID: function (a, b, c) { var s = toStr(a), st = toNum(b) - 1, ln = toNum(c); return s.substr(st, ln); },
    SUMIF: function (range, criteria, sumRange) {
      if (!isRange(range)) return 0;
      var rows = range.rows, sum = 0;
      for (var r = 0; r < rows.length; r++) {
        for (var c = 0; c < rows[r].length; c++) {
          if (matchCriteria(rows[r][c], criteria)) {
            var target = sumRange && isRange(sumRange) ? (sumRange.rows[r] ? sumRange.rows[r][c] : undefined) : rows[r][c];
            var n = Number(target);
            if (!isNaN(n)) sum += n;
          }
        }
      }
      return sum;
    },
    COUNTIF: function (range, criteria) {
      if (!isRange(range)) return 0;
      var count = 0;
      range.rows.forEach(function (row) { row.forEach(function (v) { if (matchCriteria(v, criteria)) count++; }); });
      return count;
    },
    TODAY: function () { var d = new Date(); return d.getFullYear() + "-" + pad2(d.getMonth() + 1) + "-" + pad2(d.getDate()); },
    NOW: function () { return new Date().toISOString().slice(0, 19).replace("T", " "); }
  };
  FUNCS.AVG = FUNCS.AVERAGE;
  FUNCS.CONCATENATE = FUNCS.CONCAT;
  FUNCS.POW = FUNCS.POWER;
  FUNCS.LOG10 = function (a) { return Math.log10(toNum(a)); };

  function pad2(n) { return (n < 10 ? "0" : "") + n; }
  function truthy(v) {
    if (isErr(v)) throw new Error(v.err);
    if (typeof v === "boolean") return v;
    if (typeof v === "number") return v !== 0;
    if (v == null || v === "") return false;
    var s = String(v).toUpperCase();
    if (s === "TRUE") return true;
    if (s === "FALSE") return false;
    var n = Number(s);
    return !isNaN(n) ? n !== 0 : true;
  }

  /* ========================================================== evaluator */
  function tokenize(src) {
    var t = [], i = 0, n = src.length;
    function isD(ch) { return ch >= "0" && ch <= "9"; }
    while (i < n) {
      var ch = src[i];
      if (ch === " " || ch === "\t" || ch === "\n" || ch === "\r" || ch === "$") { i++; continue; }
      if (ch === '"') {
        var s = ""; i++;
        while (i < n) {
          if (src[i] === '"') { if (src[i + 1] === '"') { s += '"'; i += 2; } else { i++; break; } }
          else s += src[i++];
        }
        t.push({ t: "str", v: s }); continue;
      }
      if (isD(ch) || (ch === "." && isD(src[i + 1]))) {
        var num = "";
        while (i < n && /[0-9.]/.test(src[i])) num += src[i++];
        t.push({ t: "num", v: parseFloat(num) }); continue;
      }
      if (/[A-Za-z_]/.test(ch)) {
        var name = "";
        while (i < n && /[A-Za-z0-9_.]/.test(src[i])) name += src[i++];
        if (/^[A-Za-z]{1,3}[0-9]{1,7}$/.test(name)) t.push({ t: "ref", v: name.toUpperCase() });
        else t.push({ t: "name", v: name.toUpperCase() });
        continue;
      }
      if (ch === ":") { t.push({ t: ":" }); i++; continue; }
      if ("+-*/^%(),&".indexOf(ch) >= 0) { t.push({ t: ch }); i++; continue; }
      if (ch === "<" || ch === ">") {
        if (src[i + 1] === "=") { t.push({ t: ch + "=" }); i += 2; continue; }
        if (ch === "<" && src[i + 1] === ">") { t.push({ t: "<>" }); i += 2; continue; }
        t.push({ t: ch }); i++; continue;
      }
      if (ch === "=") { t.push({ t: "=" }); i++; continue; }
      throw new Error("#ERROR!");
    }
    return t;
  }

  function evaluate(src, getCell) {
    var toks = tokenize(src), pos = 0;
    function peek() { return toks[pos]; }
    function next() { return toks[pos++]; }
    function expect(tt) { if (!peek() || peek().t !== tt) throw new Error("#ERROR!"); return next(); }

    function rangeVal(a, b) {
      var ra = refToRC(a), rb = refToRC(b);
      if (!ra || !rb) throw new Error("#REF!");
      var r0 = Math.min(ra.r, rb.r), r1 = Math.max(ra.r, rb.r);
      var c0 = Math.min(ra.c, rb.c), c1 = Math.max(ra.c, rb.c);
      var rows = [];
      for (var r = r0; r <= r1; r++) {
        var row = [];
        for (var c = c0; c <= c1; c++) row.push(getCell(r, c));
        rows.push(row);
      }
      return { __range: true, rows: rows };
    }

    function parseExpr() { return parseCmp(); }
    function parseCmp() {
      var left = parseConcat();
      while (peek() && ["=", "<>", "<", ">", "<=", ">="].indexOf(peek().t) >= 0) {
        var op = next().t, right = parseConcat(), cmp = 0;
        var l = toCmp(left), r = toCmp(right);
        if (typeof l === "number" && typeof r === "number") cmp = l - r;
        else cmp = String(l).localeCompare(String(r));
        left = op === "=" ? cmp === 0 : op === "<>" ? cmp !== 0 : op === "<" ? cmp < 0 : op === ">" ? cmp > 0 : op === "<=" ? cmp <= 0 : cmp >= 0;
      }
      return left;
    }
    function toCmp(v) { if (typeof v === "string" && v !== "" && !isNaN(Number(v))) return Number(v); if (typeof v === "boolean") return v ? 1 : 0; if (isRange(v)) { var f = flatten(v); return f.length ? toCmp(f[0]) : ""; } return v; }
    function parseConcat() {
      var left = parseAdd();
      while (peek() && peek().t === "&") { next(); left = toStr(left) + toStr(parseAdd()); }
      return left;
    }
    function parseAdd() {
      var left = parseMul();
      while (peek() && (peek().t === "+" || peek().t === "-")) {
        var op = next().t, right = parseMul();
        left = op === "+" ? toNum(left) + toNum(right) : toNum(left) - toNum(right);
      }
      return left;
    }
    function parseMul() {
      var left = parseUnary();
      while (peek() && (peek().t === "*" || peek().t === "/")) {
        var op = next().t, right = parseUnary();
        if (op === "*") left = toNum(left) * toNum(right);
        else { var d = toNum(right); if (d === 0) return err("#DIV/0!"); left = toNum(left) / d; }
      }
      return left;
    }
    function parseUnary() {
      if (peek() && peek().t === "-") { next(); return -toNum(parseUnary()); }
      if (peek() && peek().t === "+") { next(); return toNum(parseUnary()); }
      return parsePow();
    }
    function parsePow() {
      var left = parsePostfix();
      if (peek() && peek().t === "^") { next(); return Math.pow(toNum(left), toNum(parseUnary())); }
      return left;
    }
    function parsePostfix() {
      var v = parsePrimary();
      while (peek() && peek().t === "%") { next(); v = toNum(v) / 100; }
      return v;
    }
    function parsePrimary() {
      var tk = peek();
      if (!tk) throw new Error("#ERROR!");
      if (tk.t === "num") { next(); return tk.v; }
      if (tk.t === "str") { next(); return tk.v; }
      if (tk.t === "-") { next(); return -toNum(parseUnary()); }
      if (tk.t === "(") { next(); var e = parseExpr(); expect(")"); return e; }
      if (tk.t === "ref") {
        next();
        if (peek() && peek().t === ":") { next(); var b = peek(); if (!b || b.t !== "ref") throw new Error("#REF!"); next(); return rangeVal(tk.v, b.v); }
        var rc = refToRC(tk.v); if (!rc) throw new Error("#REF!");
        return getCell(rc.r, rc.c);
      }
      if (tk.t === "name") {
        next();
        if (peek() && peek().t === "(") {
          next();
          var args = [];
          if (peek() && peek().t !== ")") {
            args.push(parseExpr());
            while (peek() && peek().t === ",") { next(); if (peek() && peek().t === ")") break; args.push(parseExpr()); }
          }
          expect(")");
          var fn = FUNCS[tk.v];
          if (!fn) return err("#NAME?");
          try { return fn.apply(null, args); } catch (e) { return err(e && e.message && e.message.charAt(0) === "#" ? e.message : "#ERROR!"); }
        }
        if (tk.v === "TRUE") return true;
        if (tk.v === "FALSE") return false;
        return err("#NAME?");
      }
      throw new Error("#ERROR!");
    }

    var result = parseExpr();
    if (pos < toks.length) throw new Error("#ERROR!");
    return result;
  }

  /* ============================================================== Sheet */
  function Sheet(el, options) {
    this.el = el;
    this.opts = options || {};
    this.formulaBar = this.opts.formulaBar !== false;
    this.readOnly = !!this.opts.readOnly;
    this.cells = {};
    this.results = {};
    this.state = {};
    this.sel = { r: 0, c: 0, r2: 0, c2: 0 };
    this.editing = false;

    var data = this.opts.data || [];
    var maxC = (this.opts.cols || 0) - 1, maxR = (this.opts.rows || 0) - 1;
    data.forEach(function (row, r) { maxR = Math.max(maxR, r); (row || []).forEach(function (v, c) { maxC = Math.max(maxC, c); }); });
    this.cols = Math.max((this.opts.cols || 0), maxC + 1, 1);
    this.rows = Math.max((this.opts.rows || 0), maxR + 1, 1);

    for (var r = 0; r < data.length; r++) {
      for (var c = 0; c < (data[r] || []).length; c++) {
        var v = data[r][c];
        if (v !== "" && v != null) this.cells[keyOf(r, c)] = String(v);
      }
    }

    this.build();
    this.select(0, 0);
    this.recalc();
  }

  Sheet.prototype.build = function () {
    var self = this;
    this.el.classList.add("ds-sheet");
    this.el.innerHTML = "";

    if (this.formulaBar) {
      var bar = document.createElement("div");
      bar.className = "ds-sheet__formula";
      bar.innerHTML =
        '<span class="ds-sheet__ref">A1</span>' +
        '<span class="ds-sheet__fx" aria-hidden="true">fx</span>' +
        '<input class="ds-sheet__formula-input" type="text" spellcheck="false" autocomplete="off" aria-label="Cell content">';
      this.el.appendChild(bar);
      this.refEl = bar.querySelector(".ds-sheet__ref");
      this.formulaInput = bar.querySelector(".ds-sheet__formula-input");
      this.formulaInput.addEventListener("keydown", function (e) {
        if (e.key === "Enter") { e.preventDefault(); self.setActive(self.formulaInput.value); self.viewport.focus(); }
        else if (e.key === "Escape") { e.preventDefault(); self.syncFormula(); self.viewport.focus(); }
      });
      this.formulaInput.addEventListener("blur", function () { self.setActive(self.formulaInput.value); });
    }

    var vp = document.createElement("div");
    vp.className = "ds-sheet__viewport";
    vp.tabIndex = 0;
    vp.setAttribute("role", "grid");
    vp.setAttribute("aria-label", this.opts.label || "Spreadsheet");
    this.el.appendChild(vp);
    this.viewport = vp;

    var table = document.createElement("table");
    table.className = "ds-sheet__table";
    var thead = document.createElement("thead");
    var hr = document.createElement("tr");
    hr.innerHTML = '<th class="ds-sheet__corner" scope="col"></th>';
    for (var c = 0; c < this.cols; c++) {
      var th = document.createElement("th");
      th.className = "ds-sheet__colhead";
      th.scope = "col";
      th.textContent = colName(c);
      hr.appendChild(th);
    }
    thead.appendChild(hr);
    table.appendChild(thead);

    var tbody = document.createElement("tbody");
    for (var r = 0; r < this.rows; r++) {
      var tr = document.createElement("tr");
      var rh = document.createElement("th");
      rh.className = "ds-sheet__rowhead";
      rh.scope = "row";
      rh.textContent = r + 1;
      tr.appendChild(rh);
      for (var cc = 0; cc < this.cols; cc++) {
        var td = document.createElement("td");
        td.className = "ds-sheet__cell";
        td.setAttribute("role", "gridcell");
        td.dataset.r = r;
        td.dataset.c = cc;
        var inner = document.createElement("div");
        inner.className = "ds-sheet__cell-inner";
        td.appendChild(inner);
        tr.appendChild(td);
      }
      tbody.appendChild(tr);
    }
    table.appendChild(tbody);
    vp.appendChild(table);
    this.table = table;

    // status bar
    var status = document.createElement("div");
    status.className = "ds-sheet__status";
    status.innerHTML = '<span class="ds-sheet__status-ref"></span><span class="ds-sheet__stats"></span>';
    this.el.appendChild(status);
    this.statusRef = status.querySelector(".ds-sheet__status-ref");
    this.statsEl = status.querySelector(".ds-sheet__stats");

    // events
    vp.addEventListener("mousedown", function (e) { self.onMouseDown(e); });
    vp.addEventListener("dblclick", function (e) { var td = e.target.closest(".ds-sheet__cell"); if (td) { self.select(+td.dataset.r, +td.dataset.c); self.startEdit(); } });
    vp.addEventListener("keydown", function (e) { self.onKeyDown(e); });
    vp.addEventListener("paste", function (e) { self.onPaste(e); });
    vp.addEventListener("copy", function (e) { self.onCopy(e); });
    document.addEventListener("mouseup", function () { self._dragging = false; });
  };

  Sheet.prototype.value = function (r, c) {
    var v = this.results[keyOf(r, c)];
    return v === undefined ? "" : v;
  };

  Sheet.prototype.evalRaw = function (raw) {
    var self = this;
    raw = String(raw == null ? "" : raw);
    if (raw.charAt(0) === "=") {
      return evaluate(raw.slice(1), function (r, c) {
        if (r < 0 || c < 0) return err("#REF!");
        return self.compute(r, c);
      });
    }
    if (raw.trim() === "") return "";
    var n = Number(raw.replace(/,/g, ""));
    if (!isNaN(n)) return n;
    return raw;
  };

  Sheet.prototype.compute = function (r, c) {
    var k = keyOf(r, c);
    if (this.state[k] === 2) return this.results[k];
    if (this.state[k] === 1) { this.results[k] = err("#CIRC!"); this.state[k] = 2; return this.results[k]; }
    this.state[k] = 1;
    var raw = this.cells[k] || "";
    var val;
    try { val = this.evalRaw(raw); } catch (e) { val = err((e && e.message) || "#ERROR!"); }
    this.results[k] = val;
    this.state[k] = 2;
    return val;
  };

  Sheet.prototype.recalc = function () {
    this.results = {};
    this.state = {};
    for (var k in this.cells) { if (this.cells[k] !== "" && this.cells[k] != null) { var p = k.split(","); this.compute(+p[0], +p[1]); } }
    this.render();
  };

  Sheet.prototype.format = function (v) {
    if (isErr(v)) return v.err;
    if (v === "" || v == null) return "";
    if (typeof v === "number") {
      if (!isFinite(v)) return "#NUM!";
      if (Number.isInteger(v)) return v.toLocaleString();
      return (Math.round(v * 1e6) / 1e6).toLocaleString();
    }
    if (typeof v === "boolean") return v ? "TRUE" : "FALSE";
    return String(v);
  };

  Sheet.prototype.render = function () {
    var cells = this.table.querySelectorAll(".ds-sheet__cell");
    for (var i = 0; i < cells.length; i++) {
      var td = cells[i], r = +td.dataset.r, c = +td.dataset.c;
      var raw = this.cells[keyOf(r, c)] || "";
      var val = this.results[keyOf(r, c)];
      if (val === undefined && !(keyOf(r, c) in this.results)) val = "";
      var inner = td.firstChild;
      var text = this.format(val);
      if (inner.textContent !== text) inner.textContent = text;
      td.classList.toggle("is-number", typeof val === "number");
      td.classList.toggle("is-error", isErr(val));
      td.classList.toggle("is-formula", raw.charAt(0) === "=");
    }
  };

  Sheet.prototype.inSel = function (r, c) {
    var s = this.sel;
    return r >= Math.min(s.r, s.r2) && r <= Math.max(s.r, s.r2) && c >= Math.min(s.c, s.c2) && c <= Math.max(s.c, s.c2);
  };

  Sheet.prototype.select = function (r, c, extend) {
    r = Math.max(0, Math.min(this.rows - 1, r));
    c = Math.max(0, Math.min(this.cols - 1, c));
    this.sel.r = r; this.sel.c = c;
    if (!extend) { this.sel.r2 = r; this.sel.c2 = c; }
    this.paintSelection();
    this.syncFormula();
    this.updateStatus();
    this.ensureVisible(r, c);
  };

  Sheet.prototype.paintSelection = function () {
    var cells = this.table.querySelectorAll(".ds-sheet__cell");
    for (var i = 0; i < cells.length; i++) {
      var td = cells[i], r = +td.dataset.r, c = +td.dataset.c;
      td.classList.toggle("is-selected", this.inSel(r, c));
      td.classList.toggle("is-active", r === this.sel.r && c === this.sel.c);
    }
  };

  Sheet.prototype.ensureVisible = function (r, c) {
    var td = this.cellEl(r, c);
    if (!td) return;
    var vp = this.viewport, rect = td.getBoundingClientRect(), vr = vp.getBoundingClientRect();
    if (rect.top < vr.top) vp.scrollTop -= vr.top - rect.top;
    else if (rect.bottom > vr.bottom) vp.scrollTop += rect.bottom - vr.bottom;
    if (rect.left < vr.left) vp.scrollLeft -= vr.left - rect.left;
    else if (rect.right > vr.right) vp.scrollLeft += rect.right - vr.right;
  };

  Sheet.prototype.cellEl = function (r, c) {
    return this.table.querySelector('.ds-sheet__cell[data-r="' + r + '"][data-c="' + c + '"]');
  };

  Sheet.prototype.syncFormula = function () {
    if (!this.formulaBar) return;
    var active = this.sel.r + "," + this.sel.c;
    if (this.formulaInput && document.activeElement !== this.formulaInput) {
      this.formulaInput.value = this.cells[active] || "";
    }
    if (this.refEl) this.refEl.textContent = colName(this.sel.c) + (this.sel.r + 1);
    if (this.statusRef) this.statusRef.textContent = colName(this.sel.c) + (this.sel.r + 1);
  };

  Sheet.prototype.updateStatus = function () {
    var vals = [];
    for (var r = Math.min(this.sel.r, this.sel.r2); r <= Math.max(this.sel.r, this.sel.r2); r++) {
      for (var c = Math.min(this.sel.c, this.sel.c2); c <= Math.max(this.sel.c, this.sel.c2); c++) {
        var v = this.results[keyOf(r, c)];
        if (typeof v === "number") vals.push(v);
      }
    }
    if (!this.statsEl) return;
    if (!vals.length) { this.statsEl.textContent = ""; return; }
    var sum = vals.reduce(function (s, n) { return s + n; }, 0);
    var avg = sum / vals.length;
    var parts = ["Sum: " + this.format(sum), "Avg: " + this.format(avg), "Count: " + vals.length, "Min: " + this.format(Math.min.apply(null, vals)), "Max: " + this.format(Math.max.apply(null, vals))];
    this.statsEl.textContent = parts.join("   ");
  };

  Sheet.prototype.setActive = function (raw) {
    var k = keyOf(this.sel.r, this.sel.c);
    if (this.readOnly) return;
    if (raw === "" || raw == null) delete this.cells[k]; else this.cells[k] = String(raw);
    this.recalc();
  };

  Sheet.prototype.setCell = function (ref, raw) {
    var rc = refToRC(ref); if (!rc) return;
    this.setCellRC(rc.r, rc.c, raw);
  };
  Sheet.prototype.setCellRC = function (r, c, raw) {
    var k = keyOf(r, c);
    if (raw === "" || raw == null) delete this.cells[k]; else this.cells[k] = String(raw);
    this.recalc();
  };

  /* ------------------------------------------------------------- editing */
  Sheet.prototype.startEdit = function (initial) {
    if (this.readOnly) return;
    var td = this.cellEl(this.sel.r, this.sel.c);
    if (!td) return;
    this.editing = true;
    td.classList.add("is-editing");
    var input = document.createElement("input");
    input.className = "ds-sheet__editor";
    input.value = initial != null ? initial : (this.cells[keyOf(this.sel.r, this.sel.c)] || "");
    input.setAttribute("aria-label", "Edit cell " + colName(this.sel.c) + (this.sel.r + 1));
    td.appendChild(input);
    if (initial == null) { input.focus(); input.select(); } else { input.focus(); input.setSelectionRange(input.value.length, input.value.length); }
    var self = this;
    input.addEventListener("keydown", function (e) {
      if (e.key === "Enter") { e.preventDefault(); self.commitEdit(input.value); self.select(self.sel.r + (e.shiftKey ? -1 : 1), self.sel.c, false); self.viewport.focus(); }
      else if (e.key === "Tab") { e.preventDefault(); self.commitEdit(input.value); self.select(self.sel.r, self.sel.c + (e.shiftKey ? -1 : 1), false); self.viewport.focus(); }
      else if (e.key === "Escape") { e.preventDefault(); self.cancelEdit(); self.viewport.focus(); }
      e.stopPropagation();
    });
    input.addEventListener("blur", function () { if (self.editing) { self.commitEdit(input.value); } });
  };

  Sheet.prototype.commitEdit = function (value) {
    if (!this.editing) return;
    var td = this.table.querySelector(".ds-sheet__cell.is-editing");
    if (td) { td.classList.remove("is-editing"); var inp = td.querySelector(".ds-sheet__editor"); if (inp) inp.remove(); }
    this.editing = false;
    this.setActive(value);
  };
  Sheet.prototype.cancelEdit = function () {
    if (!this.editing) return;
    var td = this.table.querySelector(".ds-sheet__cell.is-editing");
    if (td) { td.classList.remove("is-editing"); var inp = td.querySelector(".ds-sheet__editor"); if (inp) inp.remove(); }
    this.editing = false;
  };

  /* -------------------------------------------------------------- events */
  Sheet.prototype.onMouseDown = function (e) {
    var td = e.target.closest(".ds-sheet__cell");
    if (!td) return;
    if (this.editing) { this.commitEdit(this.table.querySelector(".ds-sheet__editor").value); }
    this.viewport.focus();
    this._dragging = true;
    this.select(+td.dataset.r, +td.dataset.c, e.shiftKey);
  };

  Sheet.prototype.onKeyDown = function (e) {
    if (this.editing) return;
    var k = e.key, moved = false;
    var ctrl = e.ctrlKey || e.metaKey;
    if (ctrl && (k === "c" || k === "C")) { return; } // handled by copy event
    if (ctrl && (k === "v" || k === "V")) { return; } // handled by paste event
    switch (k) {
      case "ArrowUp": this.select(this.sel.r - 1, this.sel.c, e.shiftKey); moved = true; break;
      case "ArrowDown": this.select(this.sel.r + 1, this.sel.c, e.shiftKey); moved = true; break;
      case "ArrowLeft": this.select(this.sel.r, this.sel.c - 1, e.shiftKey); moved = true; break;
      case "ArrowRight": this.select(this.sel.r, this.sel.c + 1, e.shiftKey); moved = true; break;
      case "Tab": this.select(this.sel.r, this.sel.c + (e.shiftKey ? -1 : 1), false); moved = true; break;
      case "Enter": if (e.shiftKey) this.select(this.sel.r - 1, this.sel.c, false); else { this.startEdit(); } moved = true; break;
      case "F2": this.startEdit(); moved = true; break;
      case "Home": this.select(this.sel.r, 0, false); moved = true; break;
      case "End": this.select(this.sel.r, this.cols - 1, false); moved = true; break;
      case "Delete": case "Backspace":
        if (!this.readOnly) { this.clearSelection(); moved = true; } break;
      default:
        if (k && k.length === 1 && !ctrl && !e.altKey && !this.readOnly) { this.startEdit(k); moved = true; }
    }
    if (moved) e.preventDefault();
  };

  Sheet.prototype.clearSelection = function () {
    for (var r = Math.min(this.sel.r, this.sel.r2); r <= Math.max(this.sel.r, this.sel.r2); r++) {
      for (var c = Math.min(this.sel.c, this.sel.c2); c <= Math.max(this.sel.c, this.sel.c2); c++) delete this.cells[keyOf(r, c)];
    }
    this.recalc();
  };

  Sheet.prototype.selectionMatrix = function () {
    var out = [];
    for (var r = Math.min(this.sel.r, this.sel.r2); r <= Math.max(this.sel.r, this.sel.r2); r++) {
      var row = [];
      for (var c = Math.min(this.sel.c, this.sel.c2); c <= Math.max(this.sel.c, this.sel.c2); c++) {
        row.push(this.cells[keyOf(r, c)] || "");
      }
      out.push(row);
    }
    return out;
  };

  Sheet.prototype.onCopy = function (e) {
    var text = this.selectionMatrix().map(function (row) { return row.join("\t"); }).join("\n");
    if (e.clipboardData) { e.clipboardData.setData("text/plain", text); e.preventDefault(); }
  };

  Sheet.prototype.onPaste = function (e) {
    if (this.readOnly) return;
    var text = e.clipboardData ? e.clipboardData.getData("text/plain") : "";
    if (!text) return;
    e.preventDefault();
    var startR = Math.min(this.sel.r, this.sel.r2), startC = Math.min(this.sel.c, this.sel.c2);
    var rows = text.replace(/\r/g, "").split("\n");
    if (rows.length && rows[rows.length - 1] === "") rows.pop();
    rows.forEach(function (line, i) {
      line.split("\t").forEach(function (cellRaw, j) {
        var r = startR + i, c = startC + j;
        if (r >= 0 && c >= 0) { if (cellRaw === "") delete this.cells[keyOf(r, c)]; else this.cells[keyOf(r, c)] = cellRaw; }
      }, this);
    }, this);
    this.recalc();
  };

  /* --------------------------------------------------------------- data */
  Sheet.prototype.getData = function () {
    var out = [];
    for (var r = 0; r < this.rows; r++) {
      var row = [];
      for (var c = 0; c < this.cols; c++) row.push(this.cells[keyOf(r, c)] || "");
      out.push(row);
    }
    return out;
  };
  Sheet.prototype.getComputed = function () {
    var out = [];
    for (var r = 0; r < this.rows; r++) { var row = []; for (var c = 0; c < this.cols; c++) row.push(this.format(this.value(r, c))); out.push(row); }
    return out;
  };
  Sheet.prototype.setData = function (matrix) {
    this.cells = {};
    (matrix || []).forEach(function (row, r) { (row || []).forEach(function (v, c) { if (v !== "" && v != null) this.cells[keyOf(r, c)] = String(v); }, this); }, this);
    this.recalc();
  };
  Sheet.prototype.toCSV = function () {
    return this.getData().map(function (row) {
      return row.map(function (v) { return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(",");
    }).join("\n");
  };

  /* --------------------------------------------------------- public API */
  DataStorm.Sheet = Sheet;
  DataStorm.sheet = function (el, options) {
    if (typeof el === "string") el = utils.qs(el);
    if (!el) return null;
    if (el.dsSheet) return el.dsSheet;
    el.dsSheet = new Sheet(el, options || {});
    return el.dsSheet;
  };

  DataStorm.register("sheet", function (el) {
    if (el.dataset.dsBound === "1") return;
    el.dataset.dsBound = "1";
    var opts = {};
    try { opts = JSON.parse(el.getAttribute("data-sheet") || "{}"); } catch (e) { opts = {}; }
    DataStorm.sheet(el, opts);
  });
})(window, document);

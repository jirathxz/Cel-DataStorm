/*! LIB-DataStorm v1.0.0 | bundled JS | MIT */
/* ==========================================================================
   LIB-DataStorm · core
   Namespace, DOM utilities, theme manager and toasts.
   Safe to concatenate with the other src/js files (IIFE + shared namespace).
   ========================================================================== */
(function (window, document) {
  "use strict";

  var DataStorm = (window.DataStorm = window.DataStorm || {});
  DataStorm.version = "1.0.1";

  /* ---------------------------------------------------------------- utils */
  var utils = {
    qs: function (selector, root) {
      return (root || document).querySelector(selector);
    },
    qsa: function (selector, root) {
      return Array.prototype.slice.call((root || document).querySelectorAll(selector));
    },
    each: function (list, fn) {
      Array.prototype.forEach.call(list, fn);
    },
    /** Attach a listener; returns a remove function. */
    on: function (el, type, handler, options) {
      el.addEventListener(type, handler, options);
      return function () { el.removeEventListener(type, handler, options); };
    },
    /** Event delegation on a root element. */
    delegate: function (root, type, selector, handler) {
      return utils.on(root, type, function (event) {
        var target = event.target.closest(selector);
        if (target && root.contains(target)) handler.call(target, event, target);
      });
    },
    ready: function (fn) {
      if (document.readyState !== "loading") fn();
      else document.addEventListener("DOMContentLoaded", fn);
    },
    /** Toggle a class on an element. */
    toggleClass: function (el, name, force) {
      el.classList[force === undefined ? "toggle" : force ? "add" : "remove"](name);
    },
    escapeHtml: function (str) {
      return String(str == null ? "" : str).replace(/[&<>"']/g, function (c) {
        return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
      });
    }
  };
  DataStorm.utils = utils;

  /* ---------------------------------------------------------------- theme */
  var STORAGE_KEY = "ds-theme";
  var media = window.matchMedia ? window.matchMedia("(prefers-color-scheme: light)") : null;

  function applyTheme(theme) {
    var root = document.documentElement;
    if (theme === "system") {
      root.setAttribute("data-theme", media && media.matches ? "light" : "dark");
    } else {
      root.setAttribute("data-theme", theme);
    }
    utils.qsa("[data-ds-toggle='theme']").forEach(function (btn) {
      btn.setAttribute("aria-pressed", String(themeSeen() === "light"));
    });
  }

  function themeSeen() {
    return document.documentElement.getAttribute("data-theme") || "dark";
  }

  var theme = {
    get: function () {
      return themeSeen();
    },
    set: function (value) {
      applyTheme(value);
      try { window.localStorage.setItem(STORAGE_KEY, value); } catch (e) { /* ignore */ }
      return value;
    },
    toggle: function () {
      var next = themeSeen() === "dark" ? "light" : "dark";
      return theme.set(next);
    },
    /** Follow the OS unless the user has made a choice. */
    followSystem: function () {
      var stored = null;
      try { stored = window.localStorage.getItem(STORAGE_KEY); } catch (e) { /* ignore */ }
      applyTheme(stored || "dark");
      if (media && media.addEventListener) {
        media.addEventListener("change", function () {
          var s = null;
          try { s = window.localStorage.getItem(STORAGE_KEY); } catch (e) { /* ignore */ }
          if (!s || s === "system") applyTheme("system");
        });
      }
    }
  };
  DataStorm.theme = theme;

  /* ---------------------------------------------------------------- toast */
  function ensureToaster() {
    var el = utils.qs(".ds-toaster");
    if (!el) {
      el = document.createElement("div");
      el.className = "ds-toaster";
      el.setAttribute("role", "region");
      el.setAttribute("aria-label", "Notifications");
      document.body.appendChild(el);
    }
    return el;
  }

  function toast(message, options) {
    options = options || {};
    var variant = options.variant || "default";
    var duration = options.duration === undefined ? 4000 : options.duration;
    var toaster = ensureToaster();

    var el = document.createElement("div");
    el.className = "ds-toast" + (variant !== "default" ? " ds-toast--" + variant : "");
    el.setAttribute("role", variant === "error" ? "alert" : "status");

    var title = options.title ? '<div class="ds-toast__title">' + utils.escapeHtml(options.title) + "</div>" : "";
    var body = message ? '<div class="ds-toast__body">' + utils.escapeHtml(message) + "</div>" : "";
    el.innerHTML =
      '<span class="ds-toast__dot"></span>' +
      "<div>" + title + body + "</div>" +
      '<button class="ds-toast__close" type="button" aria-label="Dismiss">' +
      '<svg class="ds-icon ds-icon--sm" viewBox="0 0 24 24" aria-hidden="true">' +
      '<path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>';

    toaster.appendChild(el);

    var removed = false;
    function remove() {
      if (removed) return;
      removed = true;
      el.classList.add("is-leaving");
      window.setTimeout(function () { el.remove(); }, 300);
    }
    utils.on(el.querySelector(".ds-toast__close"), "click", remove);
    if (duration > 0) window.setTimeout(remove, duration);
    return { el: el, close: remove };
  }

  /* ----------------------------------------------------------- clipboard */
  DataStorm.copy = function (text, message) {
    if (message === undefined) message = "Copied to clipboard";
    function done() { if (message) toast.success(message); }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(function () { /* ignore */ });
      return;
    }
    var ta = document.createElement("textarea");
    ta.value = text;
    ta.setAttribute("readonly", "");
    ta.style.position = "fixed";
    ta.style.opacity = "0";
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand("copy"); done(); } catch (e) { /* ignore */ }
    ta.remove();
  };

  toast.success = function (m, o) { return toast(m, Object.assign({ variant: "success" }, o)); };
  toast.error = function (m, o) { return toast(m, Object.assign({ variant: "error" }, o)); };
  toast.warning = function (m, o) { return toast(m, Object.assign({ variant: "warning" }, o)); };
  toast.info = function (m, o) { return toast(m, Object.assign({ variant: "info" }, o)); };
  DataStorm.toast = toast;

  /* ------------------------------------------------- component registry */
  var registry = {};
  DataStorm.register = function (name, initializer) {
    registry[name] = initializer;
  };
  DataStorm._registry = registry;

  /* -------------------------------------------------------- global hooks */
  DataStorm.openDialog = function (target) {
    var el = typeof target === "string" ? utils.qs(target) : target;
    if (el && el.dsOpen) el.dsOpen();
  };
  DataStorm.closeDialog = function (target) {
    var el = typeof target === "string" ? utils.qs(target) : target;
    if (el && el.dsClose) el.dsClose();
  };
})(window, document);
/* ==========================================================================
   LIB-DataStorm · components
   Self-registering interactive components. Each yields an initializer that
   receives the matching [data-ds="..."] element and is idempotent.
   ========================================================================== */
(function (window, document) {
  "use strict";

  var DataStorm = window.DataStorm;
  var utils = DataStorm.utils;

  function once(el) {
    if (el.dataset.dsBound === "1") return false;
    el.dataset.dsBound = "1";
    return true;
  }

  /* ------------------------------------------------------------ dropdown */
  DataStorm.register("dropdown", function (el) {
    if (!once(el)) return;
    var trigger = utils.qs(".ds-dropdown__trigger", el);
    var menu = utils.qs(".ds-dropdown__menu", el);
    if (!trigger || !menu) return;

    function setOpen(open) {
      el.classList.toggle("is-open", open);
      trigger.setAttribute("aria-expanded", String(open));
    }
    setOpen(false);

    utils.on(trigger, "click", function (event) {
      event.stopPropagation();
      setOpen(!el.classList.contains("is-open"));
    });
    utils.on(document, "click", function (event) {
      if (!el.contains(event.target)) setOpen(false);
    });
    utils.on(document, "keydown", function (event) {
      if (event.key === "Escape") setOpen(false);
    });
    utils.qsa("[role='menuitem'], a, button", menu).forEach(function (item) {
      utils.on(item, "click", function () { setOpen(false); });
    });

    el.dsOpen = function () { setOpen(true); };
    el.dsClose = function () { setOpen(false); };
  });

  /* -------------------------------------------------------------- dialog */
  DataStorm.register("dialog", function (el) {
    if (!once(el)) return;
    var panel = utils.qs(".ds-dialog__panel", el) || el;
    var focusable = "a[href], button:not([disabled]), textarea, input, select, [tabindex]:not([tabindex='-1'])";
    el.setAttribute("aria-hidden", "true");

    function open() {
      el._lastFocus = document.activeElement;
      el.classList.add("is-open");
      el.setAttribute("aria-hidden", "false");
      document.body.classList.add("ds-no-scroll");
      var f = utils.qs("[autofocus]", panel) || utils.qs(focusable, panel);
      if (f) window.setTimeout(function () { f.focus(); }, 30);
    }
    function close() {
      el.classList.remove("is-open");
      el.setAttribute("aria-hidden", "true");
      if (!utils.qs(".ds-dialog.is-open")) document.body.classList.remove("ds-no-scroll");
      if (el._lastFocus && el._lastFocus.focus) el._lastFocus.focus();
    }

    el.dsOpen = open;
    el.dsClose = close;

    // Click on the backdrop (not the panel) closes.
    utils.on(el, "click", function (event) {
      if (!panel.contains(event.target)) close();
    });
    utils.qsa("[data-ds-close]", el).forEach(function (btn) {
      utils.on(btn, "click", close);
    });
    utils.on(document, "keydown", function (event) {
      if (event.key === "Escape" && el.classList.contains("is-open")) close();
    });
  });

  /* ---------------------------------------------------------------- tabs */
  DataStorm.register("tabs", function (el) {
    if (!once(el)) return;
    var tabs = utils.qsa("[data-tab]", el);
    var panels = utils.qsa("[data-tab-panel]", el);
    if (!tabs.length) return;

    function activate(name) {
      tabs.forEach(function (tab) {
        var active = tab.getAttribute("data-tab") === name;
        tab.classList.toggle("is-active", active);
        tab.setAttribute("aria-selected", String(active));
        tab.setAttribute("tabindex", active ? "0" : "-1");
      });
      panels.forEach(function (p) {
        p.classList.toggle("is-active", p.getAttribute("data-tab-panel") === name);
      });
    }

    tabs.forEach(function (tab) {
      utils.on(tab, "click", function () { activate(tab.getAttribute("data-tab")); });
    });
    var active = tabs.filter(function (t) { return t.classList.contains("is-active"); })[0];
    activate((active || tabs[0]).getAttribute("data-tab"));
  });

  /* ----------------------------------------------------------- accordion */
  DataStorm.register("accordion", function (el) {
    if (!once(el)) return;
    var single = el.getAttribute("data-single") === "true";

    function setItem(item, open) {
      var trigger = utils.qs(".ds-accordion__trigger", item);
      var panel = utils.qs(".ds-accordion__panel", item);
      if (!trigger || !panel) return;
      item.classList.toggle("is-open", open);
      trigger.setAttribute("aria-expanded", String(open));
      panel.style.maxHeight = open ? panel.scrollHeight + "px" : "0px";
    }

    utils.qsa(".ds-accordion__item", el).forEach(function (item) {
      var trigger = utils.qs(".ds-accordion__trigger", item);
      if (!trigger) return;
      setItem(item, item.classList.contains("is-open"));
      utils.on(trigger, "click", function () {
        var isOpen = item.classList.contains("is-open");
        if (single) {
          utils.qsa(".ds-accordion__item", el).forEach(function (other) {
            if (other !== item) setItem(other, false);
          });
        }
        setItem(item, !isOpen);
      });
    });

    // Keep open panels sized correctly on resize.
    utils.on(window, "resize", function () {
      utils.qsa(".ds-accordion__item.is-open .ds-accordion__panel", el).forEach(function (panel) {
        panel.style.maxHeight = panel.scrollHeight + "px";
      });
    });
  });

  /* ------------------------------------------------------------ clipboard */
  DataStorm.register("copy", function (el) {
    if (!once(el)) return;
    utils.on(el, "click", function (event) {
      event.preventDefault();
      var text = el.getAttribute("data-ds-copy");
      if (!text) {
        var sel = el.getAttribute("data-ds-target");
        var target = sel ? utils.qs(sel) : null;
        text = target ? (target.value !== undefined ? target.value : target.textContent) : "";
      }
      DataStorm.copy(text);
    });
  });
})(window, document);
/* ==========================================================================
   LIB-DataStorm · icons
   Injects the SVG sprite (bundled into dist/datastorm.js at build time) and
   exposes DataStorm.icon(name, options) -> <svg><use href="#ds-i-name"></svg>.
   ========================================================================== */
(function (window, document) {
  "use strict";

  var DataStorm = window.DataStorm;
  var utils = DataStorm.utils;

  DataStorm.icons = {
    /** Filled in by build.sh from src/icons/datastorm-icons.svg. */
    sprite: "",
    /** Optional URL to fetch an external sprite from when not bundled. */
    path: "",
    inject: function () {
      if (this.sprite && !document.getElementById("ds-icon-sprite")) {
        var holder = document.createElement("div");
        holder.id = "ds-icon-sprite";
        holder.setAttribute("aria-hidden", "true");
        holder.style.display = "none";
        holder.innerHTML = this.sprite;
        var body = document.body || document.documentElement;
        body.insertBefore(holder, body.firstChild);
      }
    }
  };

  /**
   * Build an icon element string.
   * @param {string} name    icon id without the "ds-i-" prefix
   * @param {object} [options] { size: "sm|lg|xl", class, label }
   */
  DataStorm.icon = function (name, options) {
    options = options || {};
    var cls = "ds-icon";
    if (options.size) cls += " ds-icon--" + options.size;
    if (options.class) cls += " " + options.class;
    var a11y = options.label
      ? ' role="img" aria-label="' + utils.escapeHtml(options.label) + '"'
      : ' aria-hidden="true"';
    return (
      '<svg class="' + cls + '"' + a11y + ">" +
      '<use href="#ds-i-' + utils.escapeHtml(name) + '"></use></svg>'
    );
  };
})(window, document);
/* ==========================================================================
   LIB-DataStorm · charts
   Dependency-free SVG charts for data analysis & dashboards.
   Types: bar · hbar · line · area · donut/pie · sparkline · gauge

   JS API:
     DataStorm.chart.bar(el, [{label,value}], opts)
     DataStorm.chart.line(el, { labels, series:[{name,values}] }, opts)
   Declarative:
     <div data-ds="chart" data-chart-type="bar" data-chart='[{"label":"A","value":3}]'></div>
   ========================================================================== */
(function (window, document) {
  "use strict";

  var DataStorm = window.DataStorm;
  var utils = DataStorm.utils;
  var esc = utils.escapeHtml;

  /* ------------------------------------------------------------- helpers */
  function r(n) { return Math.round(n * 100) / 100; }
  function palette(i) { return "var(--ds-chart-" + ((i % 8) + 1) + ")"; }

  function fmt(v, opts) {
    if (opts && typeof opts.formatter === "function") return opts.formatter(v);
    v = Number(v);
    if (isNaN(v)) return "0";
    var abs = Math.abs(v), s;
    if (abs >= 1e9) s = (v / 1e9).toFixed(1).replace(/\.0$/, "") + "B";
    else if (abs >= 1e6) s = (v / 1e6).toFixed(1).replace(/\.0$/, "") + "M";
    else if (abs >= 1e4) s = (v / 1e3).toFixed(1).replace(/\.0$/, "") + "k";
    else s = v.toLocaleString();
    return s;
  }

  function trunc(s, n) {
    s = String(s == null ? "" : s);
    n = n || 12;
    return s.length > n ? s.slice(0, n - 1) + "\u2026" : s;
  }

  function niceMax(v) {
    if (v <= 0) return 1;
    var e = Math.pow(10, Math.floor(Math.log10(v)));
    var f = v / e;
    var nf = f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10;
    return nf * e;
  }

  function pairs(data) {
    if (!data) return [];
    if (Array.isArray(data)) {
      if (data.length && typeof data[0] === "number") {
        return data.map(function (v, i) { return { label: String(i), value: Number(v) || 0 }; });
      }
      return data.map(function (d) {
        return { label: d.label != null ? d.label : "", value: Number(d.value) || 0, color: d.color };
      });
    }
    if (Array.isArray(data.labels)) {
      return data.labels.map(function (l, i) {
        return { label: l, value: Number((data.values || [])[i]) || 0 };
      });
    }
    return [];
  }

  function series(data) {
    if (data && Array.isArray(data.series)) {
      return {
        labels: data.labels || [],
        series: data.series.map(function (s, i) {
          return { name: s.name || "Series " + (i + 1), values: (s.values || []).map(Number), color: s.color };
        })
      };
    }
    if (data && Array.isArray(data.values) && !data.series) {
      return { labels: data.labels || [], series: [{ name: "Series 1", values: data.values.map(Number), color: data.color }] };
    }
    var p = pairs(data);
    return {
      labels: p.map(function (x) { return x.label; }),
      series: [{ name: "Series 1", values: p.map(function (x) { return x.value; }) }]
    };
  }

  function svg(w, h, opts, inner) {
    var a11y = opts.label
      ? ' role="img" aria-label="' + esc(opts.label) + '"'
      : ' aria-hidden="true"';
    return '<svg class="ds-chart__svg" viewBox="0 0 ' + w + " " + h + '"' +
      ' width="100%" height="100%" preserveAspectRatio="xMidYMid meet"' + a11y + ">" + inner + "</svg>";
  }

  function empty() { return '<div class="ds-chart__empty">No data</div>'; }

  /* ------------------------------------------------------------------ bar */
  function bar(el, data, opts) {
    opts = opts || {};
    var p = pairs(data);
    if (!p.length) { el.innerHTML = empty(); return; }
    var f = function (v) { return fmt(v, opts); };
    var W = opts.width || 640, H = opts.height || 300;
    var pad = { t: 18, r: 16, b: 42, l: 50 };
    var iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
    var max = niceMax(Math.max.apply(null, p.map(function (x) { return x.value; }).concat([0])));

    var grid = "", ticks = 4;
    for (var g = 0; g <= ticks; g++) {
      var gy = pad.t + ih - (ih * g / ticks);
      grid += '<line class="ds-chart__grid" x1="' + pad.l + '" y1="' + r(gy) + '" x2="' + (W - pad.r) + '" y2="' + r(gy) + '"/>';
      grid += '<text class="ds-chart__axis-label" x="' + (pad.l - 8) + '" y="' + r(gy + 4) + '" text-anchor="end">' + esc(f(max * g / ticks)) + "</text>";
    }

    var step = iw / p.length;
    var bw = step * (1 - (opts.gap == null ? 0.36 : opts.gap));
    var bars = p.map(function (d, i) {
      var h = ih * (d.value / max);
      var x = pad.l + i * step + (step - bw) / 2;
      var y = pad.t + ih - h;
      var color = d.color || palette(i);
      var val = opts.showValues
        ? '<text class="ds-chart__value" x="' + r(x + bw / 2) + '" y="' + r(y - 6) + '" text-anchor="middle">' + esc(f(d.value)) + "</text>"
        : "";
      return '<rect class="ds-chart__bar" x="' + r(x) + '" y="' + r(y) + '" width="' + r(bw) + '" height="' + r(Math.max(h, 0)) +
        '" rx="' + (opts.rounded === false ? 0 : 6) + '" style="fill:' + color + '"><title>' + esc(d.label) + ": " + esc(f(d.value)) + "</title></rect>" +
        val +
        '<text class="ds-chart__label" x="' + r(x + bw / 2) + '" y="' + (H - pad.b + 20) + '" text-anchor="middle">' + esc(trunc(d.label)) + "</text>";
    }).join("");

    var axis = '<line class="ds-chart__axis" x1="' + pad.l + '" y1="' + (pad.t + ih) + '" x2="' + (W - pad.r) + '" y2="' + (pad.t + ih) + '"/>';
    el.innerHTML = svg(W, H, opts, grid + axis + bars);
  }

  /* ---------------------------------------------------------- horizontal bar */
  function hbar(el, data, opts) {
    opts = opts || {};
    var p = pairs(data);
    if (!p.length) { el.innerHTML = empty(); return; }
    var f = function (v) { return fmt(v, opts); };
    var W = opts.width || 640;
    var rowH = opts.rowHeight || 38, pad = { t: 8, r: opts.labelWidth ? 64 : 76, b: 8, l: Math.min(160, opts.labelWidth || 110) };
    var H = pad.t + pad.b + p.length * rowH;
    var iw = W - pad.l - pad.r;
    var max = niceMax(Math.max.apply(null, p.map(function (x) { return x.value; }).concat([0])));

    var rows = p.map(function (d, i) {
      var y = pad.t + i * rowH;
      var w = iw * (d.value / max);
      var color = d.color || palette(i);
      return '<text class="ds-chart__label" x="' + (pad.l - 10) + '" y="' + r(y + rowH / 2 + 4) + '" text-anchor="end">' + esc(trunc(d.label, 16)) + "</text>" +
        '<rect class="ds-chart__track" x="' + pad.l + '" y="' + r(y + rowH / 2 - 9) + '" width="' + r(iw) + '" height="18" rx="6"/>' +
        '<rect class="ds-chart__bar" x="' + pad.l + '" y="' + r(y + rowH / 2 - 9) + '" width="' + r(Math.max(w, 0)) + '" height="18" rx="6" style="fill:' + color + '"><title>' + esc(d.label) + ": " + esc(f(d.value)) + "</title></rect>" +
        (opts.showValues ? '<text class="ds-chart__value" x="' + r(pad.l + w + 8) + '" y="' + r(y + rowH / 2 + 4) + '">' + esc(f(d.value)) + "</text>" : "");
    }).join("");

    el.innerHTML = svg(W, H, opts, rows);
  }

  /* ------------------------------------------------------------- line/area */
  function lineLike(el, data, opts, area) {
    opts = opts || {};
    var s = series(data);
    if (!s.series.length || !s.series[0].values.length) { el.innerHTML = empty(); return; }
    var f = function (v) { return fmt(v, opts); };
    var W = opts.width || 640, H = opts.height || 300;
    var pad = { t: 18, r: 18, b: 38, l: 50 };
    var iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
    var all = [].concat.apply([], s.series.map(function (x) { return x.values; })).concat([0]);
    var max = niceMax(Math.max.apply(null, all));
    var n = s.labels.length || s.series[0].values.length || 1;
    var xAt = function (i) { return pad.l + (n <= 1 ? iw / 2 : iw * i / (n - 1)); };
    var yAt = function (v) { return pad.t + ih - ih * (v / max); };

    var grid = "", ticks = 4;
    for (var g = 0; g <= ticks; g++) {
      var gy = pad.t + ih - (ih * g / ticks);
      grid += '<line class="ds-chart__grid" x1="' + pad.l + '" y1="' + r(gy) + '" x2="' + (W - pad.r) + '" y2="' + r(gy) + '"/>';
      grid += '<text class="ds-chart__axis-label" x="' + (pad.l - 8) + '" y="' + r(gy + 4) + '" text-anchor="end">' + esc(f(max * g / ticks)) + "</text>";
    }
    var xlabels = s.labels.map(function (l, i) {
      if (opts.showAllLabels === false && n > 6 && i % Math.ceil(n / 6) !== 0) return "";
      return '<text class="ds-chart__label" x="' + r(xAt(i)) + '" y="' + (H - pad.b + 20) + '" text-anchor="middle">' + esc(trunc(l, 10)) + "</text>";
    }).join("");

    var paths = s.series.map(function (se, si) {
      var col = se.color || palette(si);
      var d = se.values.map(function (v, i) { return (i ? "L" : "M") + r(xAt(i)) + " " + r(yAt(v)); }).join(" ");
      var areaPath = area
        ? '<path class="ds-chart__area" style="fill:' + col + '" d="' + d + " L " + r(xAt(se.values.length - 1)) + " " + r(pad.t + ih) + " L " + r(xAt(0)) + " " + r(pad.t + ih) + ' Z"/>'
        : "";
      var dots = opts.showDots === false ? "" : se.values.map(function (v, i) {
        return '<circle class="ds-chart__dot" style="fill:' + col + '" cx="' + r(xAt(i)) + '" cy="' + r(yAt(v)) + '" r="3.5"><title>' + esc(s.labels[i] || "") + ": " + esc(f(v)) + "</title></circle>";
      }).join("");
      return areaPath + '<path class="ds-chart__line" style="stroke:' + col + '" d="' + d + '"/>' + dots;
    }).join("");

    var axis = '<line class="ds-chart__axis" x1="' + pad.l + '" y1="' + (pad.t + ih) + '" x2="' + (W - pad.r) + '" y2="' + (pad.t + ih) + '"/>';
    el.innerHTML = svg(W, H, opts, grid + axis + paths + xlabels);
  }

  /* ------------------------------------------------------------- donut/pie */
  function donut(el, data, opts) {
    opts = opts || {};
    var p = pairs(data);
    if (!p.length) { el.innerHTML = empty(); return; }
    var f = function (v) { return fmt(v, opts); };
    var size = opts.size || 220, thick = opts.thickness || 26;
    var pie = opts.pie === true;
    var cx = size / 2, cy = size / 2, r0 = (size - thick) / 2 - 4;
    var total = p.reduce(function (a, x) { return a + Math.max(x.value, 0); }, 0) || 1;
    var a0 = -Math.PI / 2;

    var arcs = p.map(function (d, i) {
      var frac = Math.max(d.value, 0) / total;
      var a1 = a0 + frac * Math.PI * 2;
      var large = a1 - a0 > Math.PI ? 1 : 0;
      var x0 = cx + r0 * Math.cos(a0), y0 = cy + r0 * Math.sin(a0);
      var x1 = cx + r0 * Math.cos(a1), y1 = cy + r0 * Math.sin(a1);
      var col = d.color || palette(i);
      var path = pie
        ? "M " + cx + " " + cy + " L " + r(x0) + " " + r(y0) + " A " + r(r0) + " " + r(r0) + " 0 " + large + " 1 " + r(x1) + " " + r(y1) + " Z"
        : "M " + r(x0) + " " + r(y0) + " A " + r(r0) + " " + r(r0) + " 0 " + large + " 1 " + r(x1) + " " + r(y1);
      a0 = a1;
      var fill = pie ? 'style="fill:' + col + '"' : 'style="stroke:' + col + '" stroke-width="' + thick + '" fill="none"';
      return '<path class="ds-chart__arc" ' + fill + ' d="' + path + '"><title>' + esc(d.label) + ": " + esc(f(d.value)) + " (" + Math.round(frac * 100) + '%)</title></path>';
    }).join("");

    var track = pie ? "" : '<circle class="ds-chart__track-ring" cx="' + cx + '" cy="' + cy + '" r="' + r0 + '" stroke-width="' + thick + '" fill="none"/>';
    var center = opts.hideCenter ? "" :
      '<text class="ds-chart__center-value" x="' + cx + '" y="' + (cy + (opts.centerLabel ? -2 : 6)) + '" text-anchor="middle">' +
        esc(opts.centerValue != null ? opts.centerValue : f(total)) + "</text>" +
      (opts.centerLabel ? '<text class="ds-chart__center-label" x="' + cx + '" y="' + (cy + 20) + '" text-anchor="middle">' + esc(opts.centerLabel) + "</text>" : "");

    el.innerHTML = svg(size, size, opts, track + arcs + center);
  }

  /* ------------------------------------------------------------- sparkline */
  function sparkline(el, data, opts) {
    opts = opts || {};
    var vals = Array.isArray(data) ? data.map(Number) : (data && data.values ? data.values.map(Number) : []);
    if (!vals.length) { el.innerHTML = ""; return; }
    var W = opts.width || 160, H = opts.height || 44;
    var min = Math.min.apply(null, vals), max = Math.max.apply(null, vals), range = (max - min) || 1;
    var pad = opts.padding == null ? 3 : opts.padding;
    var xAt = function (i) { return pad + (W - pad * 2) * (vals.length <= 1 ? 0.5 : i / (vals.length - 1)); };
    var yAt = function (v) { return H - pad - (H - pad * 2) * ((v - min) / range); };
    var d = vals.map(function (v, i) { return (i ? "L" : "M") + r(xAt(i)) + " " + r(yAt(v)); }).join(" ");
    var col = opts.color || palette(0);
    var area = opts.area === false ? "" :
      '<path class="ds-chart__area" style="fill:' + col + '" d="' + d + " L " + r(xAt(vals.length - 1)) + " " + H + " L " + r(xAt(0)) + " " + H + ' Z"/>';
    var last = opts.showLastDot === false ? "" :
      '<circle class="ds-chart__dot" style="fill:' + col + '" cx="' + r(xAt(vals.length - 1)) + '" cy="' + r(yAt(vals[vals.length - 1])) + '" r="2.6"/>';
    el.innerHTML = svg(W, H, opts, area + '<path class="ds-chart__line" style="stroke:' + col + '" d="' + d + '"/>' + last);
  }

  /* ----------------------------------------------------------------- gauge */
  function gauge(el, value, opts) {
    if (value && typeof value === "object") { opts = value; value = opts.value; }
    opts = opts || {};
    var v = Math.max(0, Math.min(100, Number(value) || 0));
    var size = opts.size || 190, thick = opts.thickness || 16;
    var cx = size / 2, cy = size / 2, r0 = (size - thick) / 2 - 8;
    var start = Math.PI * 0.75, end = Math.PI * 2.25;
    var ang = start + (end - start) * (v / 100);
    var large = ang - start > Math.PI ? 1 : 0;
    var p0 = { x: cx + r0 * Math.cos(start), y: cy + r0 * Math.sin(start) };
    var p1 = { x: cx + r0 * Math.cos(ang), y: cy + r0 * Math.sin(ang) };
    var pe = { x: cx + r0 * Math.cos(end), y: cy + r0 * Math.sin(end) };
    var col = opts.color || (v >= 75 ? "var(--ds-success)" : v >= 40 ? "var(--ds-warning)" : "var(--ds-destructive)");

    var track = '<path class="ds-chart__track-line" d="M ' + r(p0.x) + " " + r(p0.y) + " A " + r(r0) + " " + r(r0) + " 0 1 1 " + r(pe.x) + " " + r(pe.y) + '" stroke-width="' + thick + '" fill="none" stroke-linecap="round"/>';
    var val = '<path d="M ' + r(p0.x) + " " + r(p0.y) + " A " + r(r0) + " " + r(r0) + " 0 " + large + " 1 " + r(p1.x) + " " + r(p1.y) + '" stroke-width="' + thick + '" fill="none" style="stroke:' + col + '" stroke-linecap="round"/>';
    var text = '<text class="ds-chart__center-value" x="' + cx + '" y="' + (cy + 4) + '" text-anchor="middle">' + v + "%</text>" +
      (opts.label ? '<text class="ds-chart__center-label" x="' + cx + '" y="' + (cy + 26) + '" text-anchor="middle">' + esc(opts.label) + "</text>" : "");
    el.innerHTML = svg(size, size, opts, track + val + text);
  }

  /* --------------------------------------------------------------- expose */
  DataStorm.chart = {
    bar: bar,
    hbar: hbar,
    line: function (el, data, opts) { return lineLike(el, data, opts, false); },
    area: function (el, data, opts) { opts = opts || {}; opts.area = true; return lineLike(el, data, opts, true); },
    donut: donut,
    pie: function (el, data, opts) { opts = opts || {}; opts.pie = true; return donut(el, data, opts); },
    sparkline: sparkline,
    gauge: gauge,
    /** Render a declarative [data-ds="chart"] element. */
    render: function (el) {
      var type = el.getAttribute("data-chart-type") || "bar";
      var data, opts;
      try { data = JSON.parse(el.getAttribute("data-chart") || "[]"); } catch (e) { data = []; }
      try { opts = JSON.parse(el.getAttribute("data-chart-options") || "{}"); } catch (e) { opts = {}; }
      var fn = DataStorm.chart[type];
      if (typeof fn === "function") fn(el, data, opts);
      else el.innerHTML = empty();
    }
  };

  DataStorm.register("chart", function (el) {
    if (el.dataset.dsBound === "1") return;
    el.dataset.dsBound = "1";
    // minimal a11y if the author didn't supply a label
    if (!el.getAttribute("role")) el.setAttribute("role", "img");
    DataStorm.chart.render(el);
  });
})(window, document);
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
/* ==========================================================================
   LIB-DataStorm · init
   Boots the theme and auto-initialises every [data-ds="..."] component,
   including nodes added later via DataStorm.init(root).
   ========================================================================== */
(function (window, document) {
  "use strict";

  var DataStorm = window.DataStorm;
  var utils = DataStorm.utils;

  /** Initialise all registered components found within `root`. */
  DataStorm.init = function (root) {
    root = root || document;
    utils.qsa("[data-ds]", root).forEach(function (el) {
      var name = el.getAttribute("data-ds");
      var initializer = DataStorm._registry[name];
      if (initializer) initializer(el);
    });
  };

  function bindGlobals() {
    // Declarative open / toggle triggers.
    utils.delegate(document, "click", "[data-ds-toggle]", function (event, trigger) {
      var type = trigger.getAttribute("data-ds-toggle");
      var selector = trigger.getAttribute("data-ds-target");

      if (type === "theme") {
        event.preventDefault();
        DataStorm.theme.toggle();
        return;
      }
      var target = selector ? utils.qs(selector) : null;
      if (!target) return;

      if (type === "dialog" && target.dsOpen) {
        event.preventDefault();
        target.dsOpen();
      } else if (type === "dropdown" && target.dsOpen) {
        event.preventDefault();
        target.dsOpen();
      }
    });

    // Copy triggers that aren't full [data-ds="copy"] components.
    utils.delegate(document, "click", "[data-ds-copy]:not([data-ds])", function (event, el) {
      event.preventDefault();
      DataStorm.copy(el.getAttribute("data-ds-copy"));
    });

    // Live-init any component inserted after load.
    if (window.MutationObserver) {
      var observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
          utils.each(mutation.addedNodes, function (node) {
            if (node.nodeType !== 1) return;
            if (node.matches && node.matches("[data-ds]")) {
              var init = DataStorm._registry[node.getAttribute("data-ds")];
              if (init) init(node);
            }
            DataStorm.init(node);
          });
        });
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  utils.ready(function () {
    DataStorm.theme.followSystem();
    DataStorm.init(document);
    bindGlobals();
  });
})(window, document);

DataStorm.icons.sprite = `<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
  <!-- LIB-DataStorm icon sprite · Lucide/Feather stroke style · 24x24 viewBox -->
  <symbol id="ds-i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
  <symbol id="ds-i-x" viewBox="0 0 24 24"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></symbol>
  <symbol id="ds-i-chevron-down" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
  <symbol id="ds-i-chevron-up" viewBox="0 0 24 24"><path d="m18 15-6-6-6 6"/></symbol>
  <symbol id="ds-i-chevron-left" viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></symbol>
  <symbol id="ds-i-chevron-right" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
  <symbol id="ds-i-menu" viewBox="0 0 24 24"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/></symbol>
  <symbol id="ds-i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></symbol>
  <symbol id="ds-i-settings" viewBox="0 0 24 24"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></symbol>
  <symbol id="ds-i-user" viewBox="0 0 24 24"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></symbol>
  <symbol id="ds-i-users" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></symbol>
  <symbol id="ds-i-bell" viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></symbol>
  <symbol id="ds-i-plus" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="M12 5v14"/></symbol>
  <symbol id="ds-i-minus" viewBox="0 0 24 24"><path d="M5 12h14"/></symbol>
  <symbol id="ds-i-trash" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></symbol>
  <symbol id="ds-i-edit" viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></symbol>
  <symbol id="ds-i-copy" viewBox="0 0 24 24"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></symbol>
  <symbol id="ds-i-link" viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></symbol>
  <symbol id="ds-i-external-link" viewBox="0 0 24 24"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></symbol>
  <symbol id="ds-i-download" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/></symbol>
  <symbol id="ds-i-upload" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/><path d="M12 3v12"/></symbol>
  <symbol id="ds-i-filter" viewBox="0 0 24 24"><path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z"/></symbol>
  <symbol id="ds-i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></symbol>
  <symbol id="ds-i-moon" viewBox="0 0 24 24"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></symbol>
  <symbol id="ds-i-monitor" viewBox="0 0 24 24"><rect width="20" height="14" x="2" y="3" rx="2"/><line x1="8" x2="16" y1="21" y2="21"/><line x1="12" x2="12" y1="17" y2="21"/></symbol>
  <symbol id="ds-i-home" viewBox="0 0 24 24"><path d="M3 9.5 12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></symbol>
  <symbol id="ds-i-folder" viewBox="0 0 24 24"><path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/></symbol>
  <symbol id="ds-i-file" viewBox="0 0 24 24"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/></symbol>
  <symbol id="ds-i-calendar" viewBox="0 0 24 24"><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="M8 2v4"/><path d="M16 2v4"/></symbol>
  <symbol id="ds-i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></symbol>
  <symbol id="ds-i-mail" viewBox="0 0 24 24"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></symbol>
  <symbol id="ds-i-lock" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
  <symbol id="ds-i-eye" viewBox="0 0 24 24"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></symbol>
  <symbol id="ds-i-eye-off" viewBox="0 0 24 24"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></symbol>
  <symbol id="ds-i-alert-circle" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></symbol>
  <symbol id="ds-i-alert-triangle" viewBox="0 0 24 24"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></symbol>
  <symbol id="ds-i-check-circle" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></symbol>
  <symbol id="ds-i-x-circle" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></symbol>
  <symbol id="ds-i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></symbol>
  <symbol id="ds-i-star" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></symbol>
  <symbol id="ds-i-heart" viewBox="0 0 24 24"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></symbol>
  <symbol id="ds-i-more-horizontal" viewBox="0 0 24 24"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></symbol>
  <symbol id="ds-i-more-vertical" viewBox="0 0 24 24"><circle cx="12" cy="12" r="1"/><circle cx="12" cy="5" r="1"/><circle cx="12" cy="19" r="1"/></symbol>
  <symbol id="ds-i-refresh" viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></symbol>
  <symbol id="ds-i-play" viewBox="0 0 24 24"><polygon points="6 3 20 12 6 21 6 3"/></symbol>
  <symbol id="ds-i-pause" viewBox="0 0 24 24"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></symbol>
  <symbol id="ds-i-arrow-right" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></symbol>
  <symbol id="ds-i-arrow-left" viewBox="0 0 24 24"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></symbol>
  <symbol id="ds-i-arrow-up-right" viewBox="0 0 24 24"><path d="M7 7h10v10"/><path d="M7 17 17 7"/></symbol>
  <symbol id="ds-i-loader" viewBox="0 0 24 24"><line x1="12" x2="12" y1="2" y2="6"/><line x1="12" x2="12" y1="18" y2="22"/><line x1="4.93" x2="7.76" y1="4.93" y2="7.76"/><line x1="16.24" x2="19.07" y1="16.24" y2="19.07"/><line x1="2" x2="6" y1="12" y2="12"/><line x1="18" x2="22" y1="12" y2="12"/><line x1="4.93" x2="7.76" y1="19.07" y2="16.24"/><line x1="16.24" x2="19.07" y1="7.76" y2="4.93"/></symbol>
  <symbol id="ds-i-save" viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><path d="M17 21v-8H7v8"/><path d="M7 3v5h8"/></symbol>
  <symbol id="ds-i-log-out" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></symbol>
  <symbol id="ds-i-shield" viewBox="0 0 24 24"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></symbol>
  <symbol id="ds-i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/></symbol>
</svg>
`;
DataStorm.icons.inject();

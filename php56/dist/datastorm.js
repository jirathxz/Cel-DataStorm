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
      if (document.documentElement.hasAttribute("data-theme-lock")) return;
      var stored = null;
      try { stored = window.localStorage.getItem(STORAGE_KEY); } catch (e) { /* ignore */ }
      applyTheme(stored || document.documentElement.getAttribute("data-theme") || "dark");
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

  /* ------------------------------------------------ mobile sidebar drawer */
  function initMobileSidebar() {
    var sidebar = document.querySelector(".ds-ent-sidebar");
    if (!sidebar) return;

    var backdrop = document.querySelector(".ds-ent-backdrop");
    if (!backdrop) {
      backdrop = document.createElement("div");
      backdrop.className = "ds-ent-backdrop";
      backdrop.setAttribute("aria-hidden", "true");
      document.body.appendChild(backdrop);
    }

    if (!sidebar.querySelector(".ds-ent-sidebar__mobile-head")) {
      var head = document.createElement("div");
      head.className = "ds-ent-sidebar__mobile-head";
      head.innerHTML = '<span class="ds-ent-brand">DATASTORM</span>' +
        '<button type="button" class="ds-btn ds-btn--ghost ds-btn--sm ds-btn--icon" data-ds-sidebar-close aria-label="ปิดเมนู">' +
        '<svg class="ds-icon ds-icon--sm" aria-hidden="true"><use href="#ds-i-x"></use></svg></button>';
      sidebar.insertBefore(head, sidebar.firstChild);
    }

    function setOpen(open) {
      document.body.classList.toggle("ds-sidebar-open", open);
      document.querySelectorAll("[data-ds-sidebar-toggle]").forEach(function (btn) {
        btn.setAttribute("aria-expanded", open ? "true" : "false");
      });
    }

    document.addEventListener("click", function (e) {
      if (e.target.closest("[data-ds-sidebar-toggle]")) {
        e.preventDefault();
        setOpen(!document.body.classList.contains("ds-sidebar-open"));
      } else if (e.target.closest("[data-ds-sidebar-close]") || e.target === backdrop) {
        setOpen(false);
      } else if (document.body.classList.contains("ds-sidebar-open") && e.target.closest(".ds-ent-sidebar a")) {
        setOpen(false);
      }
    });

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && document.body.classList.contains("ds-sidebar-open")) {
        setOpen(false);
      }
    });

    window.addEventListener("resize", function () {
      if (window.innerWidth > 767 && document.body.classList.contains("ds-sidebar-open")) {
        setOpen(false);
      }
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initMobileSidebar);
  } else {
    initMobileSidebar();
  }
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
    utils.qsa("[role='menuitem'], a, button:not([data-ds-keep-open])", menu).forEach(function (item) {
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

  /* ------------------------------------------------ Formula Autocomplete */
  (function initFormulaAutocomplete() {
    var ITEMS = [
      { code: "SUM(", ins: "SUM()", cursorOffset: -1, desc: "ผลรวมช่วงหรือรายการ" },
      { code: "AVERAGE(", ins: "AVERAGE()", cursorOffset: -1, desc: "ค่าเฉลี่ยเลขคณิต" },
      { code: "AVG(", ins: "AVG()", cursorOffset: -1, desc: "ค่าเฉลี่ย (ย่อ)" },
      { code: "MIN(", ins: "MIN()", cursorOffset: -1, desc: "ค่าน้อยที่สุด" },
      { code: "MAX(", ins: "MAX()", cursorOffset: -1, desc: "ค่ามากที่สุด" },
      { code: "COUNT(", ins: "COUNT()", cursorOffset: -1, desc: "นับจำนวนช่องที่มีข้อมูล" },
      { code: "ROUND(", ins: "ROUND(,0)", cursorOffset: -3, desc: "ปัดเศษทศนิยม" },
      { code: "PREV_Q4", ins: "PREV_Q4", cursorOffset: 0, desc: "ยอด ต.ค.–ธ.ค. ปีก่อน" },
      { code: "A@:L@", ins: "A@:L@", cursorOffset: 0, desc: "ทุกเดือน ม.ค.–ธ.ค. แถวนี้" },
      { code: "A@:I@", ins: "A@:I@", cursorOffset: 0, desc: "เดือน ม.ค.–ก.ย. แถวนี้" },
      { code: "M@", ins: "M@", cursorOffset: 0, desc: "ผลลัพธ์คอลัมน์ M แถวนี้" },
      { code: "N@", ins: "N@", cursorOffset: 0, desc: "ผลลัพธ์คอลัมน์ N แถวนี้" },
      { code: "=SUM(A@:L@)", ins: "=SUM(A@:L@)", cursorOffset: 0, desc: "สูตรรวมทั้งปีปฏิทิน", full: true },
      { code: "=PREV_Q4+SUM(A@:I@)", ins: "=PREV_Q4+SUM(A@:I@)", cursorOffset: 0, desc: "สูตรรวมปีงบประมาณ", full: true },
      { code: "=AVERAGE(A@:L@)", ins: "=AVERAGE(A@:L@)", cursorOffset: 0, desc: "สูตรค่าเฉลี่ยรายเดือน", full: true },
      { code: "=SUM(@1:@5)", ins: "=SUM(@1:@5)", cursorOffset: 0, desc: "สูตรแถว: รวมแถว 1–5", full: true }
    ];

    function isFormulaInput(el) {
      if (!el || el.tagName !== "INPUT") return false;
      if (el.name === "col_formula[]" || el.hasAttribute("data-formula-input")) return true;
      if (el.hasAttribute("data-todo-input")) {
        var item = el.closest("[data-todo-item]");
        return !!(item && item.dataset.fx === "1");
      }
      return false;
    }

    var menu = null;
    var activeInput = null;
    var matches = [];
    var activeIdx = 0;
    var tokenStart = 0;
    var tokenEnd = 0;

    function ensureMenu() {
      if (menu) return menu;
      menu = document.createElement("div");
      menu.className = "ds-fx-ac";
      menu.setAttribute("role", "listbox");
      menu.hidden = true;
      document.body.appendChild(menu);

      menu.addEventListener("mousedown", function (e) {
        var btn = e.target.closest("[data-fx-idx]");
        if (!btn) return;
        e.preventDefault();
        applyChoice(parseInt(btn.getAttribute("data-fx-idx"), 10));
      });
      return menu;
    }

    function closeMenu() {
      if (menu) menu.hidden = true;
      matches = [];
      activeIdx = 0;
    }

    function positionMenu(el) {
      var m = ensureMenu();
      var rect = el.getBoundingClientRect();
      var w = Math.max(260, Math.min(360, rect.width + 60));
      m.style.width = w + "px";
      var left = Math.min(Math.max(10, rect.left), window.innerWidth - w - 10);
      var top = rect.bottom + 4;
      if (top + 230 > window.innerHeight && rect.top > 230) {
        top = Math.max(10, rect.top - 230);
      }
      m.style.left = left + "px";
      m.style.top = top + "px";
    }

    function renderMenu() {
      var m = ensureMenu();
      if (!matches.length || !activeInput) {
        closeMenu();
        return;
      }
      var html = matches.map(function (it, i) {
        return '<button type="button" class="ds-fx-ac__item' + (i === activeIdx ? " is-active" : "") + '" data-fx-idx="' + i + '">' +
          '<span class="ds-fx-ac__code">' + it.code + '</span>' +
          '<span class="ds-fx-ac__desc">' + it.desc + '</span>' +
          "</button>";
      }).join("") + '<div class="ds-fx-ac__hint">กด Tab หรือ Enter เพื่อเลือก · ↑↓ เลื่อน</div>';
      m.innerHTML = html;
      positionMenu(activeInput);
      m.hidden = false;
    }

    function applyChoice(idx) {
      if (!activeInput || !matches[idx]) return;
      var choice = matches[idx];
      var val = activeInput.value;
      var before = choice.full ? "" : val.slice(0, tokenStart);
      var after = choice.full ? "" : val.slice(tokenEnd);
      var nextVal = before + choice.ins + after;
      activeInput.value = nextVal;
      var caret = before.length + choice.ins.length + (choice.cursorOffset || 0);
      try { activeInput.setSelectionRange(caret, caret); } catch (e) {}
      closeMenu();
      activeInput.dispatchEvent(new Event("input", { bubbles: true }));
    }

    function updateFor(el) {
      activeInput = el;
      var val = el.value || "";
      var pos = typeof el.selectionStart === "number" ? el.selectionStart : val.length;
      var left = val.slice(0, pos);
      var isTodoFx = el.hasAttribute("data-todo-input");

      // Just typed "=" at start -> show top suggestions
      if (left === "=") {
        tokenStart = 0;
        tokenEnd = pos;
        matches = ITEMS.filter(function (it) { return isTodoFx ? !it.full : true; }).slice(0, 7);
        activeIdx = 0;
        renderMenu();
        return;
      }

      var m = left.match(/([A-Za-z_@][A-Za-z0-9_@:]*)$/);
      if (!m) {
        closeMenu();
        return;
      }
      var tok = m[1].toUpperCase();
      tokenStart = pos - m[1].length;
      tokenEnd = pos;
      matches = ITEMS.filter(function (it) {
        if (it.full) return false;
        if (isTodoFx && (it.code.indexOf("@") !== -1 || it.code === "PREV_Q4")) return false;
        return it.code.indexOf(tok) === 0 || it.code.indexOf(tok) > -1;
      }).slice(0, 7);
      activeIdx = 0;
      renderMenu();
    }

    utils.on(document, "input", function (e) {
      if (isFormulaInput(e.target)) updateFor(e.target);
    });
    utils.on(document, "focusin", function (e) {
      if (isFormulaInput(e.target) && e.target.value === "=") updateFor(e.target);
    });
    utils.on(document, "keydown", function (e) {
      if (!menu || menu.hidden || !activeInput || e.target !== activeInput) return;
      if (e.key === "ArrowDown") {
        e.preventDefault();
        activeIdx = (activeIdx + 1) % matches.length;
        renderMenu();
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        activeIdx = (activeIdx - 1 + matches.length) % matches.length;
        renderMenu();
      } else if (e.key === "Tab" || e.key === "Enter") {
        e.preventDefault();
        e.stopImmediatePropagation();
        applyChoice(activeIdx);
      } else if (e.key === "Escape") {
        closeMenu();
      }
    }, true);
    utils.on(document, "click", function (e) {
      if (menu && !menu.hidden && !menu.contains(e.target) && e.target !== activeInput) {
        closeMenu();
      }
    });
  })();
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
  function palette(i, opts) {
    if (opts && Array.isArray(opts.colors) && opts.colors.length) {
      return opts.colors[i % opts.colors.length];
    }
    return "var(--ds-chart-" + ((i % 8) + 1) + ")";
  }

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
    var cmp = Array.isArray(opts.compare) ? pairs(opts.compare) : null;
    var hasCmp = cmp && cmp.length === p.length;
    var f = function (v) { return fmt(v, opts); };
    var W = opts.width || (hasCmp ? 760 : 640), H = opts.height || 300;
    var pad = { t: 22, r: 16, b: 42, l: 50 };
    var iw = W - pad.l - pad.r, ih = H - pad.t - pad.b;
    var maxVals = p.map(function (x) { return x.value; }).concat([0]);
    if (hasCmp) maxVals = maxVals.concat(cmp.map(function (x) { return x.value; }));
    var max = niceMax(Math.max.apply(null, maxVals));

    var grid = "", ticks = 4;
    for (var g = 0; g <= ticks; g++) {
      var gy = pad.t + ih - (ih * g / ticks);
      grid += '<line class="ds-chart__grid" x1="' + pad.l + '" y1="' + r(gy) + '" x2="' + (W - pad.r) + '" y2="' + r(gy) + '"/>';
      grid += '<text class="ds-chart__axis-label" x="' + (pad.l - 8) + '" y="' + r(gy + 4) + '" text-anchor="end">' + esc(f(max * g / ticks)) + "</text>";
    }

    var step = iw / p.length;
    var bw = step * (1 - (opts.gap == null ? 0.36 : opts.gap));
    var uid = "dsb" + Math.random().toString(36).slice(2, 7) + "_";
    var defs = "";
    var bars = p.map(function (d, i) {
      var color = d.color || palette(i, opts);
      var useGrad = opts.gradient !== false;
      var gid = uid + i;
      if (useGrad) {
        defs += '<linearGradient id="' + gid + '" x1="0" y1="1" x2="0" y2="0">' +
          '<stop offset="0%" stop-color="' + color + '" stop-opacity="0"/>' +
          '<stop offset="100%" stop-color="' + color + '" stop-opacity="1"/>' +
          "</linearGradient>";
      }
      var x = pad.l + i * step + (step - bw) / 2;
      var cx = x + bw / 2;
      if (hasCmp) {
        var subW = Math.max(4, (bw - 3) / 2);
        var h1 = ih * (d.value / max);
        var y1 = pad.t + ih - h1;
        var cv = cmp[i].value;
        var h2 = ih * (cv / max);
        var y2 = pad.t + ih - h2;
        var val1 = opts.showValues
          ? '<text class="ds-chart__value" x="' + r(x + subW / 2) + '" y="' + r(y1 - 6) + '" text-anchor="middle" style="font-size:10px">' + esc(f(d.value)) + "</text>"
          : "";
        var val2 = opts.showValues && cv > 0
          ? '<text class="ds-chart__value" x="' + r(x + subW + 4 + subW / 2) + '" y="' + r(y2 - 5) + '" text-anchor="middle" fill-opacity="0.58" style="font-size:9px">' + esc(f(cv)) + "</text>"
          : "";
        var curLbl = (Array.isArray(opts.seriesNames) && opts.seriesNames[0]) ? opts.seriesNames[0] : "ปีนี้";
        var cmpLbl = (Array.isArray(opts.seriesNames) && opts.seriesNames[1]) ? opts.seriesNames[1] : "ปีก่อน";
        return '<rect class="ds-chart__bar" x="' + r(x) + '" y="' + r(y1) + '" width="' + r(subW) + '" height="' + r(Math.max(h1, 0)) +
          '" rx="' + (opts.rounded === true ? 4 : 0) + '" fill="' + (useGrad ? 'url(#' + gid + ')' : color) + '"><title>' + esc(d.label + " · " + curLbl) + ": " + esc(f(d.value)) + "</title></rect>" +
          '<rect class="ds-chart__bar" x="' + r(x + subW + 4) + '" y="' + r(y2) + '" width="' + r(subW) + '" height="' + r(Math.max(h2, 0)) +
          '" rx="' + (opts.rounded === true ? 4 : 0) + '" fill="currentColor" fill-opacity="0.22"><title>' + esc(d.label + " · " + cmpLbl) + ": " + esc(f(cv)) + "</title></rect>" +
          val1 + val2 +
          '<text class="ds-chart__label" x="' + r(cx) + '" y="' + (H - pad.b + 20) + '" text-anchor="middle">' + esc(trunc(d.label)) + "</text>";
      }
      var h = ih * (d.value / max);
      var y = pad.t + ih - h;
      var val = opts.showValues
        ? '<text class="ds-chart__value" x="' + r(cx) + '" y="' + r(y - 6) + '" text-anchor="middle">' + esc(f(d.value)) + "</text>"
        : "";
      return '<rect class="ds-chart__bar" x="' + r(x) + '" y="' + r(y) + '" width="' + r(bw) + '" height="' + r(Math.max(h, 0)) +
        '" rx="' + (opts.rounded === true ? 6 : 0) + '" fill="' + (useGrad ? 'url(#' + gid + ')' : color) + '"><title>' + esc(d.label) + ": " + esc(f(d.value)) + "</title></rect>" +
        val +
        '<text class="ds-chart__label" x="' + r(cx) + '" y="' + (H - pad.b + 20) + '" text-anchor="middle">' + esc(trunc(d.label)) + "</text>";
    }).join("");

    var axis = '<line class="ds-chart__axis" x1="' + pad.l + '" y1="' + (pad.t + ih) + '" x2="' + (W - pad.r) + '" y2="' + (pad.t + ih) + '"/>';
    var legendHtml = "";
    if (hasCmp) {
      var curName = (Array.isArray(opts.seriesNames) && opts.seriesNames[0]) ? opts.seriesNames[0] : "ปีนี้";
      var cmpName = (Array.isArray(opts.seriesNames) && opts.seriesNames[1]) ? opts.seriesNames[1] : "ปีก่อน";
      legendHtml = '<div class="ds-chart__legend">' +
        '<span class="ds-chart__legend-item"><i class="ds-chart__swatch" style="background:' + palette(0, opts) + '"></i>' + esc(curName) + "</span>" +
        '<span class="ds-chart__legend-item"><i class="ds-chart__swatch" style="background:currentColor;opacity:0.25"></i>' + esc(cmpName) + "</span>" +
        "</div>";
    }
    el.innerHTML = svg(W, H, opts, "<defs>" + defs + "</defs>" + grid + axis + bars) + legendHtml;
  }

  /* ---------------------------------------------------------- horizontal bar */
  function hbar(el, data, opts) {
    opts = opts || {};
    var p = pairs(data);
    if (!p.length) { el.innerHTML = empty(); return; }
    var f = function (v) { return fmt(v, opts); };
    var W = opts.width || 640;
    var rowH = opts.rowHeight || 38, pad = { t: 8, r: 16, b: 8, l: Math.min(160, opts.labelWidth || 84) };
    var H = pad.t + pad.b + p.length * rowH;
    var iw = W - pad.l - pad.r;
    var max = niceMax(Math.max.apply(null, p.map(function (x) { return x.value; }).concat([0])));

    var uid = "dsh" + Math.random().toString(36).slice(2, 7) + "_";
    var defs = "";
    var rows = p.map(function (d, i) {
      var y = pad.t + i * rowH;
      var w = iw * (d.value / max);
      var color = d.color || palette(i, opts);
      var useGrad = opts.gradient !== false;
      var gid = uid + i;
      if (useGrad) {
        defs += '<linearGradient id="' + gid + '" x1="0" y1="0" x2="1" y2="0">' +
          '<stop offset="0%" stop-color="' + color + '" stop-opacity="0"/>' +
          '<stop offset="100%" stop-color="' + color + '" stop-opacity="1"/>' +
          "</linearGradient>";
      }
      var rx = opts.rounded === true ? 6 : 0;
      var valStyle = w > iw - 64 ? ' style="fill:#141414"' : "";
      return '<text class="ds-chart__label" x="' + (pad.l - 10) + '" y="' + r(y + rowH / 2 + 4) + '" text-anchor="end">' + esc(trunc(d.label, 16)) + "</text>" +
        '<rect class="ds-chart__track" x="' + pad.l + '" y="' + r(y + rowH / 2 - 10) + '" width="' + r(iw) + '" height="20" rx="' + rx + '"/>' +
        '<rect class="ds-chart__bar" x="' + pad.l + '" y="' + r(y + rowH / 2 - 10) + '" width="' + r(Math.max(w, 0)) + '" height="20" rx="' + rx + '" fill="' + (useGrad ? 'url(#' + gid + ')' : color) + '"><title>' + esc(d.label) + ": " + esc(f(d.value)) + "</title></rect>" +
        (opts.showValues ? '<text class="ds-chart__value" x="' + r(pad.l + iw - 8) + '" y="' + r(y + rowH / 2 + 4) + '" text-anchor="end"' + valStyle + ">" + esc(f(d.value)) + "</text>" : "");
    }).join("");

    el.innerHTML = svg(W, H, opts, "<defs>" + defs + "</defs>" + rows);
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
      var col = se.color || palette(si, opts);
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
      var col = d.color || palette(i, opts);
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

   Data views can pass `formulas` — a map of "row,col" (0-based, row 0 is the
   header) to the formula text the cell was imported from.

   Two modes:
     "read"  — the imported values as they are: no typing, no paste, no
               clearing, read-only bar, formula cells annotated with the text
               their workbook had
     "write" — a live worksheet (the default): the imported formulas are
               translated onto this grid and run here, so functions compute,
               dependents update as you type, and a formula cell edits its
               formula, never a number

   `rebase` ({ rowShift, cols }) tells the grid how a workbook's references map
   onto it — a slice of a workbook has a header row in front and may have an id
   column or dropped spacer columns. `external` ({ sheetName: {"A1": value} })
   carries the cells of *other* worksheets that imported formulas read, so
   `='Sheet 2'!A1` computes here; those references keep their own coordinates. A
   formula the grid cannot run (a sheet that did not travel, a column or row it
   does not show, a function the engine lacks, or one that errors) keeps the
   value the import carried and shows its formula, and its tooltip says why.
   Programmatic setCell()/setData() write values, whatever the mode.

   Set the mode with `mode`, or switch at runtime with setMode(); `readOnly` is
   kept as a shorthand for mode "read".

   Edits are undoable: Ctrl+Z steps back, Ctrl+Y (or Ctrl+Shift+Z) forward, and
   undo()/redo() do the same from code. One step is one edit, paste or clear, so
   undoing a paste puts back every cell it wrote. The state "write" started
   from — the imported formulas, once translated — is the floor: there is
   nothing to undo past it, which is what keeps a mode switch out of the
   history.

   Ctrl+Space in a formula field opens the function list (Tab or Enter takes the
   highlighted name, leaving the caret inside its parentheses, and Escape closes
   the list without touching the edit). The list is built from the engine's own
   function table, so it can never suggest a name that would come back #NAME?.

   The grid is a worksheet, not a print-out of the import: `grow` adds the row
   tools (addRow()/insertRowAt()/deleteRowAt()/addCol()/insertColAt()/
   deleteColAt(), one undo step each), and rows and columns can be inserted or
   removed from code. Inserting shifts the references below it, deleting turns
   the references into it into #REF!, and a reference that names another
   worksheet is left alone — its coordinates belong to that sheet, whose shape
   did not change. The header row cannot be inserted over or deleted.

   A dragged fill handle (and Ctrl+D down / Ctrl+R right) continues the
   selection: one cell copies with its references moved, two or more continue a
   linear series, text continues a known series (Thai months, Thai/English
   weekday names, …) and anything else copies. References move the way Excel
   moves them — `$A1` keeps its column and `A$1` its row — and a reference to a
   cell of an `external` sheet that the grid does not carry keeps the formula as
   it was instead of pointing at the wrong cell. Ctrl+C/Ctrl+X copy one cell or
   a range as TSV; a paste inside the grid moves references, a paste from
   outside writes the text as it stands, and Ctrl+Shift+V pastes the computed
   values only.

   `freezeHeader` keeps the first data row under the sticky column headers.
   `revert()` returns to the imported values (the floor of the history) and
   `downloadCSV(name)` saves what the grid shows, so a session that never
   leaves the browser can still end in a file.

   Usage:
     DataStorm.sheet(el, { cols: 6, rows: 10, data: [["=SUM(A1:A3)"]] })
     DataStorm.sheet(el, { mode: "read", data: rows, formulas: {"1,3": "=SUM(D3:O3)"},
                           rebase: { rowShift: -1, cols: {3: 4, 4: 5} },
                           external: {"ปี 2568": {J4: 1614, K4: 1502}} })
     sheet.setMode("write");   // toggle later, e.g. from a Read/Write control
     sheet.undo(); sheet.redo();               // or Ctrl+Z / Ctrl+Y
     sheet.historyDepth();                     // { undo: n, redo: n }
     <div data-ds="sheet" data-sheet='{"cols":6,"rows":8,"mode":"read","data":[[...]]}'></div>

   Keys: arrows move, Home/End jump to the row's edges, Enter or F2 edits,
   Delete clears the selection, Ctrl+C/Ctrl+V copy and paste, Ctrl+Z/Ctrl+Y undo
   and redo, Ctrl+Space then Tab completes a function name.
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

  /** A flat copy of a cell-layer map. Its values are strings, so this is deep. */
  function copyMap(src) {
    var out = {};
    for (var k in src) { if (Object.prototype.hasOwnProperty.call(src, k)) out[k] = src[k]; }
    return out;
  }

  function has(obj, k) { return Object.prototype.hasOwnProperty.call(obj, k); }

  /**
   * Rebuild a cell-layer map with `fn(r, c)` deciding where each key goes: an
   * array of the new coordinates, or null to drop the entry. Used by every
   * structural change, so the five maps can never disagree about where a cell
   * ended up.
   */
  function remap(map, fn) {
    var out = {};
    for (var k in map) {
      if (!has(map, k)) continue;
      var p = k.split(",");
      var at = fn(+p[0], +p[1]);
      if (at) out[at[0] + "," + at[1]] = map[k];
    }
    return out;
  }

  /** A reference's text, anchors and all: $A$1, C2, … */
  function refText(r, c, absRow, absCol) {
    return (absCol ? "$" : "") + colName(c) + (absRow ? "$" : "") + (r + 1);
  }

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
    // An error spreads through a range, as it does in Excel: a SUM that
    // quietly skipped a #REF! cell would be a total that is simply wrong.
    if (isErr(v)) throw new Error(v.err);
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

  /* ------------------------------------------- Excel's own comparisons */
  // A value Excel would treat as a number: a number, a boolean, or the text of
  // one ("1,234"). Imported cells arrive as text, which is why the text of a
  // number counts here — the same reason toNum() accepts it.
  function isNumish(v) {
    if (typeof v === "number" || typeof v === "boolean") return true;
    if (typeof v !== "string" || v.trim() === "") return false;
    return !isNaN(Number(v.replace(/,/g, "")));
  }

  /**
   * Excel's sort order and equality in one: numbers before text, text compared
   * without case, and a blank after both (Excel sorts blanks last on the way
   * up). Used by MATCH, VLOOKUP and friends so they rank numbers as numbers
   * rather than as the text they were imported as.
   */
  function cmpv(a, b) {
    var an = isNumish(a), bn = isNumish(b);
    if (an && bn) { var x = toNum(a), y = toNum(b); return x < y ? -1 : (x > y ? 1 : 0); }
    if (an !== bn) return an ? -1 : 1;
    var sa = toStr(a == null ? "" : a).toLowerCase(), sb = toStr(b == null ? "" : b).toLowerCase();
    return sa < sb ? -1 : (sa > sb ? 1 : 0);
  }

  /** Day one of Excel's 1900 date system is 1899-12-30 (serial 25569 = 1/1/1970). */
  function serialOf(d) { return d.getTime() / 86400000 + 25569; }

  /**
   * A date as a Date, from an Excel serial number or from the text a decoded
   * import carries ("2026-12-13", "13/12/2026"). Read in UTC throughout, so a
   * serial never lands on the day before in a negative-offset timezone.
   */
  function dateOf(v) {
    if (isErr(v)) throw new Error(v.err);
    var s = typeof v === "string" ? v.trim() : v;
    if (typeof s === "number" || (typeof s === "string" && s !== "" && !isNaN(Number(s)))) {
      var d0 = new Date(Math.round((Number(s) - 25569) * 86400000));
      return isNaN(d0.getTime()) ? null : d0;
    }
    if (typeof s !== "string") return null;
    var m = /^(\d{4})-(\d{1,2})-(\d{1,2})/.exec(s) || /^(\d{1,2})\/(\d{1,2})\/(\d{4})/.exec(s);
    if (!m) return null;
    var y, mo, da;
    if (m[1].length === 4) { y = +m[1]; mo = +m[2]; da = +m[3]; } else { da = +m[1]; mo = +m[2]; y = +m[3]; }
    var d = new Date(Date.UTC(y, mo - 1, da));
    return isNaN(d.getTime()) ? null : d;
  }

  /**
   * Which positions of a criteria range match: the (range, criteria) pairs of
   * SUMIFS/COUNTIFS/AVERAGEIF side by side. Every range must be the same size,
   * because a mask that lines up with the wrong row is a wrong answer.
   */
  function maskOf(pairs) {
    var cols = [], n = 0;
    for (var i = 0; i < pairs.length; i += 2) {
      var r = pairs[i];
      if (!isRange(r)) throw new Error("#VALUE!");
      var flat = flatten(r, []);
      if (i > 0 && flat.length !== n) throw new Error("#VALUE!");
      n = flat.length;
      cols.push(flat);
    }
    var ok = [];
    for (var j = 0; j < n; j++) {
      ok[j] = true;
      for (var q = 0; q < cols.length; q++) {
        if (!matchCriteria(cols[q][j], pairs[q * 2 + 1])) { ok[j] = false; break; }
      }
    }
    return ok;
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
    // Excel rounds a half away from zero, and ROUNDUP/ROUNDDOWN move away from
    // or towards zero — not up or down, which is what -2.5 would trip on.
    ROUND: function (a, b) { var d = Math.pow(10, toNum(b == null ? 0 : b)), n = toNum(a) * d; return (n < 0 ? -Math.round(-n) : Math.round(n)) / d; },
    ROUNDUP: function (a, b) { var d = Math.pow(10, toNum(b == null ? 0 : b)), n = toNum(a); return (n < 0 ? -Math.ceil(-n * d) : Math.ceil(n * d)) / d; },
    ROUNDDOWN: function (a, b) { var d = Math.pow(10, toNum(b == null ? 0 : b)), n = toNum(a); return (n < 0 ? -Math.floor(-n * d) : Math.floor(n * d)) / d; },
    ABS: function (a) { return Math.abs(toNum(a)); },
    SQRT: function (a) { return Math.sqrt(toNum(a)); },
    POWER: function (a, b) { return Math.pow(toNum(a), toNum(b)); },
    INT: function (a) { return Math.floor(toNum(a)); },
    // Excel's MOD takes the sign of the divisor: MOD(-1, 3) is 2, not -1.
    MOD: function (a, b) { var d = toNum(b); return d === 0 ? err("#DIV/0!") : toNum(a) - d * Math.floor(toNum(a) / d); },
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
    NOW: function () { return new Date().toISOString().slice(0, 19).replace("T", " "); },

    /* The wider Excel set: the calls an imported workbook is most likely to
       carry, so an =ROUND(...) or =VLOOKUP(...) import is recomputed here
       instead of being left as the stale value Excel cached. The names are
       held in step with php/XlsxFormulas.php, and the two are compared name
       for name by php/tests/CsvToMysqlTest.php. */

    VLOOKUP: function (v, table, i, mode) {
      if (!isRange(table)) return err("#VALUE!");
      var k = toNum(i), rows = table.rows;
      if (k < 1) return err("#VALUE!");
      if (!rows.length || k > rows[0].length) return err("#REF!");
      // The 4th argument is the switch everybody writes as FALSE: an exact
      // match, or the nearest one below on a table sorted ascending.
      var exact = mode === 0 || mode === false || toStr(mode == null ? "" : mode).toUpperCase() === "FALSE";
      if (exact) {
        for (var r = 0; r < rows.length; r++) {
          if (rows[r].length && cmpv(rows[r][0], v) === 0) return rows[r][k - 1];
        }
        return err("#N/A");
      }
      var found = null;
      for (var r2 = 0; r2 < rows.length; r2++) {
        if (!rows[r2].length) continue;
        if (cmpv(rows[r2][0], v) <= 0) found = rows[r2][k - 1]; else break;
      }
      return found === null ? err("#N/A") : found;
    },
    INDEX: function (range, row, col) {
      if (!isRange(range)) return err("#VALUE!");
      var rows = range.rows;
      if (!rows.length) return err("#REF!");
      var r = row == null ? 0 : toNum(row), c = col == null ? 0 : toNum(col);
      // One index is enough for a single row or a single column, as in Excel.
      if (col == null && rows.length === 1) { c = r; r = 1; } else if (col == null) { c = 1; }
      if (r < 1 || c < 1 || r > rows.length || c > rows[r - 1].length) return err("#REF!");
      return rows[r - 1][c - 1];
    },
    MATCH: function (v, range, type) {
      if (!isRange(range)) return err("#VALUE!");
      var flat = flatten(range, []), t = type == null ? 1 : toNum(type), best = -1;
      if (t === 0) {
        for (var i = 0; i < flat.length; i++) if (cmpv(flat[i], v) === 0) return i + 1;
        return err("#N/A");
      }
      for (var j = 0; j < flat.length; j++) {
        var k = cmpv(flat[j], v);
        if (t > 0) { if (k <= 0) best = j; else break; }
        else { if (k >= 0) best = j; else break; }
      }
      return best < 0 ? err("#N/A") : best + 1;
    },
    SUMIFS: function (sumRange) {
      var pairs = Array.prototype.slice.call(arguments, 1);
      if (!isRange(sumRange) || !pairs.length || pairs.length % 2) return err("#VALUE!");
      var vals = flatten(sumRange, []);
      var ok = maskOf(pairs);
      if (ok.length !== vals.length) return err("#VALUE!");
      for (var i = 0; i < vals.length; i++) {
        if (!ok[i] || vals[i] === "" || vals[i] == null) continue;
        var n = Number(String(vals[i]).replace(/,/g, ""));
        if (!isNaN(n)) sum += n;
      }
      return sum;
    },
    COUNTIFS: function () {
      var pairs = Array.prototype.slice.call(arguments);
      if (!pairs.length || pairs.length % 2) return err("#VALUE!");
      return maskOf(pairs).filter(Boolean).length;
    },
    AVERAGEIF: function (range, criteria, avgRange) {
      if (!isRange(range)) return err("#VALUE!");
      var rows = range.rows, sum = 0, n = 0;
      for (var r = 0; r < rows.length; r++) {
        for (var c = 0; c < rows[r].length; c++) {
          if (!matchCriteria(rows[r][c], criteria)) continue;
          if (!avgRange || !isRange(avgRange)) continue;
          var cell = avgRange.rows[r] ? avgRange.rows[r][c] : undefined;
          if (cell === "" || cell == null) continue;
          var x = Number(String(cell).replace(/,/g, ""));
          if (!isNaN(x)) { sum += x; n++; }
        }
      }
      return n ? sum / n : err("#DIV/0!");
    },
    SUMPRODUCT: function () {
      var cols = [], n = 0;
      for (var i = 0; i < arguments.length; i++) {
        var flat = flatten(arguments[i], []);
        if (i > 0 && flat.length !== n) return err("#VALUE!");
        n = flat.length;
        cols.push(flat);
      }
      var sum = 0;
      for (var j = 0; j < n; j++) {
        var p = 1;
        for (var q = 0; q < cols.length; q++) p *= toNum(cols[q][j]);
        sum += p;
      }
      return sum;
    },
    RANK: function (v, range, order) {
      if (!isRange(range)) return err("#VALUE!");
      var flat = flatten(range, []), n = toNum(v), descend = order == null || toNum(order) === 0;
      var ranked = flat.filter(function (x) { return x !== "" && x != null && !isNaN(Number(String(x).replace(/,/g, ""))); })
        .map(function (x) { return Number(String(x).replace(/,/g, "")); });
      if (ranked.indexOf(n) < 0) return err("#N/A");
      var better = ranked.filter(function (x) { return descend ? x > n : x < n; }).length;
      return better + 1;
    },
    LARGE: function (range, k) {
      if (!isRange(range)) return err("#VALUE!");
      var n = nums([range]).sort(function (a, b) { return b - a; }), i = toNum(k);
      return i < 1 || i > n.length ? err("#NUM!") : n[i - 1];
    },
    SMALL: function (range, k) {
      if (!isRange(range)) return err("#VALUE!");
      var n = nums([range]).sort(function (a, b) { return a - b; }), i = toNum(k);
      return i < 1 || i > n.length ? err("#NUM!") : n[i - 1];
    },
    CHOOSE: function (i) {
      var v = Array.prototype.slice.call(arguments, 1), k = toNum(i);
      return k < 1 || k > v.length ? err("#VALUE!") : v[k - 1];
    },

    /* Text. The number formats TEXT knows are listed here on purpose: a code
       outside the list gives the plain value back, the way Excel falls back to
       General, rather than turning a whole column into #VALUE!. */
    TEXT: function (v, code) {
      var c = toStr(code).trim();
      if (isErr(v)) throw new Error(v.err);
      if (c === "yyyy-mm-dd" || c === "d/m/yyyy") {
        var d = dateOf(v);
        if (!d) return err("#VALUE!");
        var y = d.getUTCFullYear(), mo = d.getUTCMonth() + 1, da = d.getUTCDate();
        return c === "yyyy-mm-dd" ? y + "-" + pad2(mo) + "-" + pad2(da) : da + "/" + mo + "/" + y;
      }
      if (c === "#,##0" || c === "#,##0.00") {
        var n = toNum(v);
        // Excel rounds the last digit it prints, so round as a whole number of
        // cents first: 1234.999 is "1,235.00", not "1,234.00".
        var cents = c === "#,##0.00" ? Math.round(Math.abs(n) * 100) : null;
        var wholeN = cents === null ? Math.round(Math.abs(n)) : Math.floor(cents / 100);
        var sign = ((cents === null ? wholeN : cents) !== 0 && n < 0) ? "-" : "";
        var whole = String(wholeN).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        return cents === null ? sign + whole : sign + whole + "." + pad2(cents % 100);
      }
      if (c === "0%") return Math.round(toNum(v) * 100) + "%";
      return toStr(v);
    },
    SUBSTITUTE: function (text, find, put, which) {
      var s = toStr(text), f = toStr(find), p = toStr(put);
      if (which == null) return s.split(f).join(p);
      var n = toNum(which), at = -1;
      if (n < 1 || f === "") return s;
      for (var i = 0; i < n; i++) {
        at = s.indexOf(f, at + 1);
        if (at < 0) return s;
      }
      return s.slice(0, at) + p + s.slice(at + f.length);
    },
    FIND: function (find, text, start) {
      var at = toStr(text).indexOf(toStr(find), start == null ? 0 : toNum(start) - 1);
      return at < 0 ? err("#VALUE!") : at + 1;
    },
    SEARCH: function (find, text, start) {
      var at = toStr(text).toLowerCase().indexOf(toStr(find).toLowerCase(), start == null ? 0 : toNum(start) - 1);
      return at < 0 ? err("#VALUE!") : at + 1;
    },
    REPT: function (text, n) {
      var k = toNum(n);
      if (k < 0) return err("#VALUE!");
      return new Array(Math.floor(k) + 1).join(toStr(text));
    },
    VALUE: function (v) {
      var s = toStr(v).trim().replace(/,/g, "");
      var pct = /%$/.test(s);
      if (pct) s = s.slice(0, -1).trim();
      var n = Number(s);
      if (s === "" || isNaN(n)) return err("#VALUE!");
      return pct ? n / 100 : n;
    },

    /* Information. A number written as text counts as a number: imported cells
       arrive as text, and a FALSE here would disagree with what the grid shows. */
    ISNUMBER: function (a) { if (isErr(a)) throw new Error(a.err); return a !== "" && a != null && isNumish(a); },
    ISBLANK: function (a) { if (isErr(a)) throw new Error(a.err); return a === "" || a == null; },
    ISTEXT: function (a) { if (isErr(a)) throw new Error(a.err); return typeof a === "string" && a !== "" && !isNumish(a); },
    ISERROR: function (a) { return isErr(a); },

    /* Rounding and dates. A date is an Excel serial number, so =DATE(...)+7
       works; the number formats above are how it is written back out. */
    CEILING: function (a, sig) {
      var s = sig == null ? 1 : toNum(sig), n = toNum(a);
      if (s === 0) return 0;
      if (n > 0 && s < 0) return err("#NUM!");
      return Math.ceil(n / s) * s;
    },
    FLOOR: function (a, sig) {
      var s = sig == null ? 1 : toNum(sig), n = toNum(a);
      if (s === 0) return 0;
      if (n > 0 && s < 0) return err("#NUM!");
      return Math.floor(n / s) * s;
    },
    TRUNC: function (a, digits) {
      var d = Math.pow(10, digits == null ? 0 : toNum(digits)), n = toNum(a) * d;
      return (n < 0 ? Math.ceil(n) : Math.floor(n)) / d;
    },
    DATE: function (y, m, d) {
      var dt = new Date(Date.UTC(toNum(y), toNum(m) - 1, toNum(d)));
      return isNaN(dt.getTime()) ? err("#NUM!") : Math.round(serialOf(dt));
    },
    YEAR: function (v) { var d = dateOf(v); return d ? d.getUTCFullYear() : err("#VALUE!"); },
    MONTH: function (v) { var d = dateOf(v); return d ? d.getUTCMonth() + 1 : err("#VALUE!"); },
    DAY: function (v) { var d = dateOf(v); return d ? d.getUTCDate() : err("#VALUE!"); },
    EOMONTH: function (v, months) {
      var d = dateOf(v);
      if (!d) return err("#VALUE!");
      var m = toNum(months == null ? 0 : months);
      // Day 0 of the following month is the last day of this one.
      return Math.round(serialOf(new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + m + 1, 0))));
    },
    WEEKDAY: function (v, type) {
      var d = dateOf(v);
      if (!d) return err("#VALUE!");
      var t = type == null ? 1 : toNum(type), sun = d.getUTCDay();
      if (t === 1) return sun + 1;                      // Sunday = 1 … Saturday = 7
      if (t === 2) return ((sun + 6) % 7) + 1;          // Monday = 1 … Sunday = 7
      if (t === 3) return (sun + 6) % 7;                // Monday = 0 … Sunday = 6
      return err("#NUM!");
    }
  };
  FUNCS.AVG = FUNCS.AVERAGE;
  FUNCS.CONCATENATE = FUNCS.CONCAT;
  FUNCS.POW = FUNCS.POWER;
  FUNCS.LOG10 = function (a) { return Math.log10(toNum(a)); };

  /* --------------------------------------------------- name completion */
  // The names the engine actually runs, sorted so the list never moves under
  // the eye. Taken from FUNCS itself: a suggestion is a name that computes.
  var FUNC_NAMES = (function () {
    var out = [];
    for (var k in FUNCS) { if (Object.prototype.hasOwnProperty.call(FUNCS, k)) out.push(k); }
    return out.sort();
  })();
  var acSeq = 0;

  /** The word the caret sits at the end of — what a suggestion replaces. */
  function acWord(value, caret) {
    var m = /[A-Za-z_][A-Za-z0-9_.]*$/.exec(String(value).slice(0, caret));
    return m ? m[0] : "";
  }

  /** Names matching a half-typed word: the ones starting with it come first. */
  function acFilter(word) {
    var w = String(word).toUpperCase();
    if (!w) return FUNC_NAMES.slice();
    var head = [], tail = [];
    FUNC_NAMES.forEach(function (n) { (n.indexOf(w) === 0 ? head : tail).push(n); });
    return head.concat(tail.filter(function (n) { return n.indexOf(w) > 0; }));
  }

  /**
   * Function-name completion for a formula field (the cell editor and the
   * formula bar both use it).
   *
   * Ctrl+Space opens a list of every name the engine runs, filtered by the word
   * at the caret; typing re-filters it, the arrows walk it, Tab or Enter takes
   * the highlighted name and leaves the caret inside its parentheses so the
   * arguments can be typed straight away. Escape closes the list and leaves the
   * edit alone — the caller keeps that key for "cancel the edit" only when the
   * list was not open. handle(e) answers "did the list use this key?", so the
   * field's own key handling stays in charge of everything else.
   *
   * The list is a fixed-position box on <body>: a cell's editor lives inside a
   * scrolling, clipping viewport, and a list tucked into the cell would be cut
   * off by it.
   */
  function attachAutoComplete(input, opts) {
    opts = opts || {};
    var box = null, list = [], active = 0, seq = ++acSeq;
    var idOf = function (i) { return "ds-sheet-ac-" + seq + "-" + i; };
    input.setAttribute("autocomplete", "off");
    input.setAttribute("spellcheck", "false");
    input.setAttribute("aria-autocomplete", "list");
    input.setAttribute("aria-expanded", "false");

    function caret() {
      var c = input.selectionStart;
      return typeof c === "number" ? c : String(input.value).length;
    }

    function highlight(i) {
      if (!list.length) return;
      active = (i + list.length) % list.length;
      for (var n = 0; n < list.length; n++) {
        var it = box.children[n];
        if (!it) continue;
        it.classList.toggle("is-active", n === active);
        it.setAttribute("aria-selected", n === active ? "true" : "false");
      }
      var cur = box.children[active];
      if (cur) { if (cur.scrollIntoView) cur.scrollIntoView({ block: "nearest" }); }
      input.setAttribute("aria-activedescendant", idOf(active));
    }

    function render() {
      list = acFilter(acWord(input.value, caret()));
      active = 0;
      box.innerHTML = "";
      list.forEach(function (name, i) {
        var it = document.createElement("div");
        it.className = "ds-sheet__ac-item";
        it.setAttribute("role", "option");
        it.setAttribute("id", idOf(i));
        it.textContent = name;
        // Keep the field focused: accepting must not blur it into a commit.
        it.addEventListener("mousedown", function (e) { e.preventDefault(); accept(i); });
        box.appendChild(it);
      });
      if (list.length) highlight(0);
    }

    function place() {
      if (!input.getBoundingClientRect) return;
      var r = input.getBoundingClientRect();
      var h = box.offsetHeight || 0;
      var vh = window.innerHeight || 0;
      box.style.position = "fixed";
      box.style.left = Math.round(r.left) + "px";
      box.style.minWidth = Math.max(150, Math.round(r.width)) + "px";
      // Below the field, unless that would hang off the bottom of the window.
      box.style.top = (vh && h && r.bottom + h > vh - 8
        ? Math.max(8, Math.round(r.top - h - 2))
        : Math.round(r.bottom + 2)) + "px";
    }

    function close() {
      if (box && box.parentNode) box.remove();
      box = null;
      list = [];
      input.setAttribute("aria-expanded", "false");
      input.removeAttribute("aria-activedescendant");
    }

    function accept(i) {
      var name = list[i == null ? active : i];
      if (!name) return false;
      var v = String(input.value), c = caret(), start = c - acWord(v, c).length;
      // An opening parenthesis already there is the one we want.
      var open = v.charAt(c) === "(";
      input.value = v.slice(0, start) + name + (open ? "" : "(") + v.slice(c);
      var pos = start + name.length + 1;
      try { input.setSelectionRange(pos, pos); } catch (e) { /* some fields refuse */ }
      close();
      if (opts.onAccept) opts.onAccept(name, input);
      return true;
    }

    function open() {
      if (input.readOnly) return false;
      if (!box) {
        box = document.createElement("div");
        box.className = "ds-sheet__ac";
        box.setAttribute("role", "listbox");
        box.setAttribute("aria-label", "Functions");
        document.body.appendChild(box);
        document.addEventListener("mousedown", onDocumentDown, true);
        window.addEventListener("scroll", close, true);
        window.addEventListener("resize", close, true);
      }
      render();
      if (!list.length) { close(); return false; }  // nothing matches what is typed
      place();
      input.setAttribute("aria-expanded", "true");
      return true;
    }

    function onDocumentDown(e) {
      var t = e.target;
      if (t === input || (box && box.contains && box.contains(t))) return;
      close();
    }

    function handle(e) {
      if ((e.ctrlKey || e.metaKey) && (e.key === " " || e.key === "Spacebar")) {
        e.preventDefault(); e.stopPropagation(); open(); return true;
      }
      if (!box) return false;
      switch (e.key) {
        case "ArrowDown": e.preventDefault(); e.stopPropagation(); highlight(active + 1); return true;
        case "ArrowUp": e.preventDefault(); e.stopPropagation(); highlight(active - 1); return true;
        // Tab or Enter completes and stays in the field: committing a half-typed
        // formula here would be the one thing worse than not completing at all.
        case "Tab": case "Enter": e.preventDefault(); e.stopPropagation(); accept(active); return true;
        case "Escape": e.preventDefault(); e.stopPropagation(); close(); return true;
        default: return false;
      }
    }

    input.addEventListener("input", function () {
      if (!box) return;
      render();
      if (!list.length) close(); else place();
    });

    return {
      handle: handle,
      close: close,
      accept: accept,
      list: function () { return box ? list.slice() : []; },
      active: function () { return box ? active : -1; },
      /** Drop the list and stop listening: the field is going away. */
      detach: function () {
        close();
        document.removeEventListener("mousedown", onDocumentDown, true);
        window.removeEventListener("scroll", close, true);
        window.removeEventListener("resize", close, true);
      }
    };
  }

  /* ----------------------------------------------- imported formula rebase */
  // A formula from a workbook is written in the workbook's coordinates. When a
  // grid shows a slice of that workbook (a header row in front, an id column,
  // dropped spacer columns) the references must be translated before the cell
  // can be evaluated; `rebase` carries that translation.
  var REF_RE = /(^|[^\w$])(\$?)([A-Za-z]{1,3})(\$?)([0-9]{1,7})(?![\w(])/g;
  var FN_RE = /(^|[^\w$])([A-Za-z_][A-Za-z0-9_.]*)\s*\(/g;
  // A reference into another worksheet, quoted when the name needs it:
  // 'ประจำปี 2568'!M4 or Sheet1!A1, a range keeping both corners. A bare name is
  // any run of characters that is not an operator or a bracket: a worksheet
  // named in Thai is not made of ASCII letters, and a name this cannot read is
  // one whose cells get rewritten as if they were this grid's own.
  var SHEET_BARE = "[^\\s!()\\[\\]{}+\\-*/^%<>=,&\"';:]+";
  var SHEET_NAME_PART = "(?:'(?:[^']|'')*'|" + SHEET_BARE + ")";
  var SHEET_REF_RE = new RegExp("(^|[^\\w$])" + SHEET_NAME_PART + "!\\$?[A-Za-z]{1,3}\\$?[0-9]{1,7}(?::\\$?[A-Za-z]{1,3}\\$?[0-9]{1,7})?", "g");
  var SHEET_NAME_RE = new RegExp("^(?:'((?:[^']|'')*)'|(" + SHEET_BARE + "))!");

  /** Apply fn to the parts of a formula that are not string literals. */
  function mapFormulaParts(src, fn) {
    var out = "", i = 0, n = src.length;
    while (i < n) {
      if (src.charAt(i) === '"') {
        var j = i + 1;
        while (j < n) {
          if (src.charAt(j) === '"') { if (src.charAt(j + 1) === '"') { j += 2; continue; } j++; break; }
          j++;
        }
        out += src.slice(i, j);
        i = j;
      } else {
        var k = src.indexOf('"', i);
        if (k < 0) k = n;
        out += fn(src.slice(i, k));
        i = k;
      }
    }
    return out;
  }

  /** The worksheet a cross-sheet reference names, with quotes undone. */
  function sheetNameOf(ref) {
    var m = SHEET_NAME_RE.exec(ref);
    if (!m) return ref;
    return (m[1] !== undefined ? m[1].replace(/''/g, "'") : m[2]);
  }

  /** Does the import carry this worksheet's referenced cells? */
  function hasSheet(ext, name) {
    if (!ext) return false;
    var want = String(name).trim().toLowerCase();
    for (var k in ext) {
      if (Object.prototype.hasOwnProperty.call(ext, k) && ext[k] && String(k).trim().toLowerCase() === want) return true;
    }
    return false;
  }

  /* ------------------------------------------------- moving references */
  // A reference or a range of them: A1, $A$1, A1:B3, A$1:$B3 (anchors kept).
  var REF_PAIR_RE = /(\$?)([A-Za-z]{1,3})(\$?)([0-9]{1,7})(\s*:\s*(\$?)([A-Za-z]{1,3})(\$?)([0-9]{1,7}))?(?![\w(])/g;
  // The reference part of a sheet-qualified one: 'Sheet 2'!A1:B2 → A1:B2
  var SHEET_TAIL_RE = /(\$?)([A-Za-z]{1,3})(\$?)([0-9]{1,7})(?:\s*:\s*(\$?)([A-Za-z]{1,3})(\$?)([0-9]{1,7}))?$/;

  /**
   * Rewrite the references of a formula and nothing else. String literals are
   * left alone (mapFormulaParts), and a sheet-qualified reference is handed to
   * `sheetFn` rather than rewritten as one of this grid's own: its coordinates
   * belong to another worksheet, which this grid does not lay out.
   *
   * `fn(ref)` gets {r, c, absRow, absCol, to} — `to` is the other corner of a
   * range when there is one — and returns the text to put in its place, or null
   * to keep the reference exactly as it was. `sheetFn(ref, sheetName)` does the
   * same for a sheet-qualified reference, and is asked only when given.
   */
  function mapRefs(text, fn, sheetFn) {
    var held = [];
    var out = mapFormulaParts(text, function (seg) {
      return seg.replace(SHEET_REF_RE, function (whole, pre) {
        var ref = whole.slice(pre.length), put = null;
        if (sheetFn) put = sheetFn(ref, sheetNameOf(ref));
        held.push(put === null || put === undefined ? ref : put);
        return pre + "\u0002" + (held.length - 1) + "\u0002";
      });
    });
    out = mapFormulaParts(out, function (seg) {
      return seg.replace(REF_PAIR_RE, function (whole, a1, l1, a2, d1, rest, b1, m1, b2, d2) {
        var ref = { r: +d1 - 1, c: colIndex(l1), absRow: a2 === "$", absCol: a1 === "$", to: null };
        if (rest !== undefined) ref.to = { r: +d2 - 1, c: colIndex(m1), absRow: b2 === "$", absCol: b1 === "$" };
        var put = fn(ref);
        return put === null || put === undefined ? whole : put;
      });
    });
    return out.replace(/\u0002([0-9]+)\u0002/g, function (whole, i) { return held[+i]; });
  }

  /**
   * Where a row goes when one is inserted at `at` (delta 1) or removed
   * (delta -1). An insertion moves everything at or below the point down; a row
   * that was deleted has nowhere to go, which is null — Excel's #REF!.
   */
  function moveRow(r, at, delta) {
    if (delta > 0) return r >= at ? r + delta : r;
    return r === at ? null : (r > at ? r + delta : r);
  }

  /**
   * A range follows its corners. Inserting a row inside it widens it, deleting
   * one inside it narrows it, and a corner that was deleted collapses onto the
   * neighbour that took its place; null means the whole range went.
   */
  function moveSpan(a, b, at, delta) {
    var na = moveRow(a, at, delta), nb = moveRow(b, at, delta);
    if (na === null && nb === null) return null;
    if (na === null) na = at;
    if (nb === null) nb = at - 1;
    return [na, nb];
  }

  /**
   * A formula after the grid's rows moved: every reference that named a row
   * names the same row's new number. A reference to a row that is gone becomes
   * #REF!, which is the only answer that does not lie about the number.
   * References into another worksheet are left alone — this grid's row numbers
   * are not that worksheet's.
   */
  function shiftRowsInText(text, at, delta) {
    return mapRefs(text, function (ref) {
      if (!ref.to) {
        var r = moveRow(ref.r, at, delta);
        return r === null ? "#REF!" : refText(r, ref.c, ref.absRow, ref.absCol);
      }
      var span = moveSpan(ref.r, ref.to.r, at, delta);
      if (!span) return "#REF!";
      // A range that shrank onto one cell is written as that cell: Excel never
      // shows A2:A2.
      if (span[0] === span[1] && ref.r !== ref.to.r && ref.c === ref.to.c) {
        return refText(span[0], ref.c, ref.absRow, ref.absCol);
      }
      return refText(span[0], ref.c, ref.absRow, ref.absCol) + ":" + refText(span[1], ref.to.c, ref.to.absRow, ref.to.absCol);
    });
  }

  /** The same for a column, which is a letter instead of a number. */
  function shiftColsInText(text, at, delta) {
    return mapRefs(text, function (ref) {
      if (!ref.to) {
        var c = moveRow(ref.c, at, delta);
        return c === null ? "#REF!" : refText(ref.r, c, ref.absRow, ref.absCol);
      }
      var span = moveSpan(ref.c, ref.to.c, at, delta);
      if (!span) return "#REF!";
      if (span[0] === span[1] && ref.c !== ref.to.c && ref.r === ref.to.r) {
        return refText(ref.r, span[0], ref.absRow, ref.absCol);
      }
      return refText(ref.r, span[0], ref.absRow, ref.absCol) + ":" + refText(ref.to.r, span[1], ref.to.absRow, ref.to.absCol);
    });
  }

  /**
   * A formula moved to another cell — what a copy, a cut or a fill does to it.
   * `$` anchors hold the row, the column or both: that is what they are for.
   *
   * A sheet-qualified reference moves like Excel's, but only when every cell it
   * would then name came along with the import (`canRead`). Where it did not,
   * the reference stays where it is and comes back as `unresolved`: aiming a
   * formula at a cell this grid never saw is how a number ends up quietly wrong,
   * which is worse than a reference that plainly did not move.
   *
   * @returns {{text:string, unresolved:string|null}}
   */
  function shiftFormula(text, dRow, dCol, canRead) {
    if (typeof text !== "string" || text.charAt(0) !== "=") return { text: text, unresolved: null };
    var unresolved = null;
    var body = mapRefs(text.slice(1), function (ref) {
      var r = ref.absRow ? ref.r : ref.r + dRow;
      var c = ref.absCol ? ref.c : ref.c + dCol;
      if (r < 0 || c < 0) return "#REF!";
      var out = refText(r, c, ref.absRow, ref.absCol);
      if (ref.to) {
        var r2 = ref.to.absRow ? ref.to.r : ref.to.r + dRow;
        var c2 = ref.to.absCol ? ref.to.c : ref.to.c + dCol;
        if (r2 < 0 || c2 < 0) return "#REF!";
        out += ":" + refText(r2, c2, ref.to.absRow, ref.to.absCol);
      }
      return out;
    }, function (ref, sheetName) {
      var m = SHEET_TAIL_RE.exec(ref);
      if (!m) return null;
      var head = ref.slice(0, ref.length - m[0].length);
      var corners = [{ r: +m[4] - 1, c: colIndex(m[2]), absRow: m[3] === "$", absCol: m[1] === "$" }];
      if (m[5] !== undefined) corners.push({ r: +m[8] - 1, c: colIndex(m[6]), absRow: m[7] === "$", absCol: m[5] === "$" });
      var moved = corners.map(function (x) {
        return {
          r: x.absRow ? x.r : x.r + dRow,
          c: x.absCol ? x.c : x.c + dCol,
          absRow: x.absRow, absCol: x.absCol
        };
      });
      if (!canRead || !everyCell(moved[0], moved[moved.length - 1], function (r, c) { return canRead(sheetName, r, c); })) {
        if (unresolved === null) unresolved = head + m[0];
        return null;
      }
      var out = moved.map(function (x) { return refText(x.r, x.c, x.absRow, x.absCol); });
      return head + out.join(":");
    });
    return { text: "=" + body, unresolved: unresolved };
  }

  /** Is the whole rectangle between two corners something the caller can read? */
  function everyCell(a, b, read) {
    for (var r = Math.min(a.r, b.r); r <= Math.max(a.r, b.r); r++) {
      for (var c = Math.min(a.c, b.c); c <= Math.max(a.c, b.c); c++) {
        if (!read(r, c)) return false;
      }
    }
    return true;
  }

  /**
   * Translate an imported formula onto this grid.
   *
   * References into another worksheet keep the workbook's coordinates — they
   * name cells of that sheet, not of this grid — so they are lifted out before
   * the local references are translated and put back untouched. `ext` is the
   * map of the other worksheets' cells the import carried; a formula reading a
   * sheet that is not in it cannot run (error "sheet:Name").
   *
   * @returns {{formula:string|null, error:string|null}} `formula` is the
   *   translated text whenever the local references could be translated; it is
   *   null when they could not (error "column"/"row"), because a formula still
   *   pointing at the workbook's coordinates would be a lie on screen.
   */
  function rebaseFormula(text, map, cols, rows, ext) {
    if (typeof text !== "string" || text.charAt(0) !== "=") return { formula: null, error: "not-formula" };
    var body = text.slice(1);
    var colsMap = (map && map.cols) || {};
    var shift = (map && typeof map.rowShift === "number") ? map.rowShift : 0;
    var held = [], missing = null;
    body = mapFormulaParts(body, function (seg) {
      return seg.replace(SHEET_REF_RE, function (whole, pre) {
        var ref = whole.slice(pre.length);
        var name = sheetNameOf(ref);
        if (!hasSheet(ext, name) && missing === null) missing = name;
        held.push(ref);
        return pre + "\u0001" + (held.length - 1) + "\u0001";
      });
    });
    var bad = null;
    var out = mapFormulaParts(body, function (seg) {
      return seg.replace(REF_RE, function (whole, pre, d1, letters, d2, digits) {
        if (bad) return whole;
        var gc = colsMap[colIndex(letters)];
        if (gc === undefined || gc === null) { bad = "column"; return whole; }
        var gr = parseInt(digits, 10) + shift;
        if (gr < 1 || gr > rows) { bad = "row"; return whole; }
        return pre + d1 + colName(gc) + d2 + gr;
      });
    });
    if (bad) return { formula: null, error: bad };
    out = out.replace(/\u0001([0-9]+)\u0001/g, function (whole, i) { return held[+i]; });
    return { formula: "=" + out, error: missing === null ? null : "sheet:" + missing };
  }

  /** First function name in the formula that this engine does not implement. */
  function unknownFunction(formula) {
    var missing = null;
    mapFormulaParts(String(formula).slice(1), function (seg) {
      if (missing) return seg;
      seg.replace(FN_RE, function (whole, pre, name) {
        if (!missing && !FUNCS[name.toUpperCase()]) missing = name.toUpperCase();
        return whole;
      });
      return seg;
    });
    return missing;
  }

  /** One line explaining why an imported formula is not recomputed here. */
  function frozenReason(why) {
    if (why.indexOf("function:") === 0) {
      return "uses " + why.slice(9) + "(), which this grid does not compute";
    }
    if (why.indexOf("sheet:") === 0) {
      return "reads '" + why.slice(6) + "', a sheet this grid does not carry";
    }
    if (why.charAt(0) === "#") return "evaluates to " + why + " here, so the imported value is kept";
    if (why === "other-sheet") return "refers to another sheet";
    if (why === "column") return "refers to a column this grid does not show";
    if (why === "row") return "refers to rows this grid does not show";
    if (why === "not-formula") return "is not a formula";
    return "could not be computed here (" + why + ")";
  }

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
    // A "$" anchors a reference ($A$1, C$2). The anchor only matters when a
    // formula is copied, so the token carries the reference without it.
    // Thai letters are name characters too: Excel writes อื่น!A1 without quotes,
    // and a name the tokenizer cannot read is a formula that stops computing.
    function isNameChar(ch) { return ch !== undefined && (/[A-Za-z0-9_.$]/.test(ch) || ch.charCodeAt(0) > 127); }
    function isNameStart(ch) { return ch !== undefined && (/[A-Za-z_]/.test(ch) || ch.charCodeAt(0) > 127); }
    function scanName() {
      var s = "";
      while (i < n && isNameChar(src[i])) s += src[i++];
      return s;
    }
    // A reference that names its sheet ('Sheet name'!A1, Sheet1!A1). The sheet
    // rides on the token so the evaluator reads that sheet's cells instead.
    function scanSheetRef(sheet) {
      if (src[i] === "$") i++;
      var letters = "";
      while (i < n && /[A-Za-z]/.test(src[i])) letters += src[i++];
      if (src[i] === "$") i++;
      var digits = "";
      while (i < n && isD(src[i])) digits += src[i++];
      if (!/^[A-Za-z]{1,3}$/.test(letters) || !/^[0-9]{1,7}$/.test(digits)) throw new Error("#REF!");
      return { t: "ref", v: (letters + digits).toUpperCase(), s: sheet };
    }
    while (i < n) {
      var ch = src[i];
      if (ch === "'") {
        var j = i + 1, nm = "";
        while (j < n) {
          if (src[j] === "'") { if (src[j + 1] === "'") { nm += "'"; j += 2; continue; } j++; break; }
          nm += src[j++];
        }
        if (src[j] !== "!") throw new Error("#ERROR!");
        i = j + 1;
        t.push(scanSheetRef(nm));
        continue;
      }
      if (ch === "$" && isNameStart(src[i + 1])) {
        i++;
        var anchored = scanName().replace(/\$/g, "");
        if (!/^[A-Za-z]{1,3}[0-9]{1,7}$/.test(anchored)) throw new Error("#ERROR!");
        t.push({ t: "ref", v: anchored.toUpperCase() });
        continue;
      }
      if (ch === " " || ch === "\t" || ch === "\n" || ch === "\r" || ch === "$") { i++; continue; }
      if (ch === '"') {
        var s = ""; i++;
        while (i < n) {
          if (src[i] === '"') { if (src[i + 1] === '"') { s += '"'; i += 2; } else { i++; break; } }
          else s += src[i++];
        }
        t.push({ t: "str", v: s }); continue;
      }
      // Excel writes some errors into the formula text itself — #REF! is what
      // is left of a reference whose row was deleted. Reading them back is what
      // lets that formula be fixed instead of sitting there as a value that can
      // never change again.
      if (ch === "#") {
        var lit = /^#(REF!|DIV\/0!|VALUE!|NAME\?|N\/A|NUM!|NULL!)/.exec(src.slice(i));
        if (lit) { i += lit[0].length; t.push({ t: "err", v: lit[0] }); continue; }
      }
      if (isD(ch) || (ch === "." && isD(src[i + 1]))) {
        var num = "";
        while (i < n && /[0-9.]/.test(src[i])) num += src[i++];
        t.push({ t: "num", v: parseFloat(num) }); continue;
      }
      if (isNameStart(ch)) {
        var name = scanName();
        if (src[i] === "!") { i++; t.push(scanSheetRef(name)); continue; }
        var bare = name.replace(/\$/g, "");
        if (/^[A-Za-z]{1,3}[0-9]{1,7}$/.test(bare)) t.push({ t: "ref", v: bare.toUpperCase() });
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

  function evaluate(src, getCell, getExt) {
    var toks = tokenize(src), pos = 0;
    function peek() { return toks[pos]; }
    function next() { return toks[pos++]; }
    function expect(tt) { if (!peek() || peek().t !== tt) throw new Error("#ERROR!"); return next(); }

    // A token names a cell of this grid, or — when it carries a sheet — of a
    // worksheet whose cells the import brought along (getExt).
    function readerFor(tk) {
      var sheet = tk.s || tk.b;
      if (!sheet) return getCell;
      if (!getExt) throw new Error("#REF!");
      return function (r, c) { return getExt(sheet, r, c); };
    }
    function refVal(tk) {
      var rc = refToRC(tk.v);
      if (!rc) throw new Error("#REF!");
      return readerFor(tk)(rc.r, rc.c);
    }
    // Excel writes the sheet once, on the first corner, so a range reads both
    // corners from whichever corner names a sheet.
    function rangeVal(a, b) {
      var read = readerFor({ s: a.s, b: b.s });
      var ra = refToRC(a.v), rb = refToRC(b.v);
      if (!ra || !rb) throw new Error("#REF!");
      var r0 = Math.min(ra.r, rb.r), r1 = Math.max(ra.r, rb.r);
      var c0 = Math.min(ra.c, rb.c), c1 = Math.max(ra.c, rb.c);
      var rows = [];
      for (var r = r0; r <= r1; r++) {
        var row = [];
        for (var c = c0; c <= c1; c++) row.push(read(r, c));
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
    /**
     * One argument of a call. An Excel error is kept as a value here, so
     * IFERROR and ISERROR get to decide about it; anything else the evaluator
     * throws is a real failure and keeps going up.
     */
    function argValue() {
      try { return parseExpr(); }
      catch (e) {
        var m = e && e.message;
        if (typeof m === "string" && /^#(REF!|DIV\/0!|VALUE!|NAME\?|N\/A|NUM!|NULL!)$/.test(m)) return err(m);
        throw e;
      }
    }
    function parsePrimary() {
      var tk = peek();
      if (!tk) throw new Error("#ERROR!");
      if (tk.t === "num") { next(); return tk.v; }
      if (tk.t === "str") { next(); return tk.v; }
      if (tk.t === "err") { next(); return err(tk.v); }
      if (tk.t === "-") { next(); return -toNum(parseUnary()); }
      if (tk.t === "(") { next(); var e = parseExpr(); expect(")"); return e; }
      if (tk.t === "ref") {
        next();
        if (peek() && peek().t === ":") { next(); var b = peek(); if (!b || b.t !== "ref") throw new Error("#REF!"); next(); return rangeVal(tk, b); }
        return refVal(tk);
      }
      if (tk.t === "name") {
        next();
        if (peek() && peek().t === "(") {
          next();
          var args = [];
          if (peek() && peek().t !== ")") {
            args.push(argValue());
            while (peek() && peek().t === ",") { next(); if (peek() && peek().t === ")") break; args.push(argValue()); }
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
    // "read" shows values only, "write" edits. readOnly is the older spelling.
    this.mode = this.opts.mode === "read" || this.opts.mode === "write"
      ? this.opts.mode
      : (this.opts.readOnly ? "read" : "write");
    this.readOnly = this.mode === "read";
    this.cells = {};
    this.formulas = {};     // imported formula text, by cell
    this.frozen = {};       // cell -> why its imported formula is not recomputed
    this.frozenFormula = {};// frozen cell -> the translated formula it shows in "write"
    this.seeded = false;    // whether the formulas were made live (mode "write")
    this.seededCells = {};  // cell -> the value the import carried, before seeding
    this.formulaStats = null;
    this.extCells = null;   // sheet name -> {"A1": value}, the cells of worksheets a formula reads
    this.results = {};
    this.state = {};
    this.sel = { r: 0, c: 0, r2: 0, c2: 0 };
    this.editing = false;
    this.history = [];      // snapshots, oldest first: Ctrl+Z walks back through them
    this.future = [];       // snapshots undone, newest first: Ctrl+Y walks forward
    this.histMax = 100;     // a deep run of edits must not grow without end
    this.floor = null;      // the seeded worksheet: what revert() goes back to
    this.clip = null;       // the last copy/cut out of this grid, for the paste
    this.stale = {};        // cell -> why a reference in it could not be followed
    this.editorAC = null;   // completion for the open cell editor, if any
    this.barAC = null;      // completion for the formula bar
    this.tbody = null;      // <tbody>, kept so rows can be added without a rebuild
    this.headRow = null;    // the <tr> of column letters
    this.toolsEl = null;    // the tools row, when the host asked for one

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

    // Formula text imported from the workbook. In mode "read" the grid shows the
    // values exactly as imported and these are annotations; mode "write" turns
    // them into live formulas where the grid can run them (see seedFormulas).
    var formulas = this.opts.formulas || {};
    for (var fk in formulas) {
      if (Object.prototype.hasOwnProperty.call(formulas, fk) && formulas[fk]) {
        this.formulas[fk] = String(formulas[fk]);
      }
    }

    this.loadExternal();

    this.build();
    this.applyMode();
    this.select(0, 0);
    this.recalc();
    this.updateNote();
  }

  /**
   * The cells of other worksheets that imported formulas read. The import
   * carries only the referenced cells (never a whole worksheet), keyed by
   * sheet name; lookups go through externalCell().
   */
  Sheet.prototype.loadExternal = function () {
    var ext = this.opts.external;
    if (!ext) return;
    var out = {};
    for (var sheet in ext) {
      if (!Object.prototype.hasOwnProperty.call(ext, sheet) || !ext[sheet]) continue;
      var cells = ext[sheet], map = {};
      for (var ref in cells) {
        if (!Object.prototype.hasOwnProperty.call(cells, ref)) continue;
        var v = cells[ref];
        // The engine coerces, but a "1,234" would coerce to text, so numbers
        // that arrive as text are numbers here.
        if (typeof v === "string" && v !== "" && isFinite(Number(v.replace(/,/g, "")))) v = Number(v.replace(/,/g, ""));
        map[String(ref).toUpperCase()] = v;
      }
      out[String(sheet).trim().toLowerCase()] = map;
    }
    this.extCells = out;
  };

  /**
   * A cell of another worksheet, as the import carried it. A cell the import
   * did not carry is blank (Excel's own blank), a sheet it did not carry at
   * all is #REF!.
   */
  Sheet.prototype.externalCell = function (sheet, r, c) {
    if (!this.extCells) throw new Error("#REF!");
    var cells = this.extCells[String(sheet).trim().toLowerCase()];
    if (!cells) throw new Error("#REF!");
    var v = cells[colName(c) + (r + 1)];
    return v === undefined ? "" : v;
  };

  /** Current mode: "read" or "write". */
  Sheet.prototype.getMode = function () { return this.mode; };

  /** Switch between "read" (values only) and "write" (editable) at runtime. */
  Sheet.prototype.setMode = function (mode) {
    if (mode !== "read" && mode !== "write") return this.mode;
    if (mode === this.mode) return this.mode;
    if (mode === "read" && this.editing) this.cancelEdit();
    this.mode = mode;
    this.applyMode();
    return this.mode;
  };

  /** Push the current mode into the DOM and tell the caller about it. */
  Sheet.prototype.applyMode = function () {
    this.readOnly = this.mode === "read";
    this.el.classList.toggle("ds-sheet--read", this.readOnly);
    if (this.formulaInput) this.formulaInput.readOnly = this.readOnly;
    if (this.viewport) this.viewport.setAttribute("aria-readonly", this.readOnly ? "true" : "false");
    // "Write" is the mode where the imported formulas become a live worksheet.
    // Seeding happens once, so edits made afterwards are never thrown away.
    if (this.mode === "write") this.seedFormulas();
    this.syncFormula(); // the bar means different things per mode
    if (typeof this.opts.onModeChange === "function") {
      try { this.opts.onModeChange.call(this, this.mode, this); } catch (e) { /* caller's problem */ }
    }
  };

  /**
   * Make the imported formulas live: translate each one onto the grid and put
   * it in its cell, so functions compute here and edits update dependents in
   * real time. Formulas the grid cannot run (a sheet it does not carry, a
   * column or row it does not show, a function the engine lacks, a result the
   * engine rejects) keep the imported value — but never the formula's place:
   * see cellText(), which keeps showing the formula in "write".
   */
  Sheet.prototype.seedFormulas = function () {
    if (this.seeded) return this.formulaStats;
    // Without a translation the grid cannot know what the workbook's references
    // point at here (see rebaseFormula), so the imported values stay untouched.
    if (!this.opts.rebase) return null;
    this.seeded = true;
    var stats = { total: 0, live: 0, kept: 0 };
    var seeded = {};
    for (var k in this.formulas) {
      if (!Object.prototype.hasOwnProperty.call(this.formulas, k)) continue;
      stats.total++;
      var out = rebaseFormula(this.formulas[k], this.opts.rebase, this.cols, this.rows, this.opts.external);
      var missing = out.formula ? unknownFunction(out.formula) : null;
      var why = out.error || (missing ? "function:" + missing : null);
      if (why) {
        this.frozen[k] = why;
        // The cell keeps its imported number, so the formula would otherwise
        // vanish from the screen; "write" shows it (cellText).
        if (out.formula) this.frozenFormula[k] = out.formula;
        stats.kept++;
        continue;
      }
      seeded[k] = this.cells[k] !== undefined ? this.cells[k] : "";
      this.cells[k] = out.formula;
      stats.live++;
    }
    this.seededCells = seeded;
    this.formulaStats = stats;
    if (stats.live) {
      this.recalc();
      this.verifySeeded();
    }
    // The seeded worksheet is the floor of the history: Ctrl+Z steps back
    // through what the user typed, never out of "write" and back into the
    // imported values. It is kept whole, so revert() can go back to it in one
    // move when the user asks for the import back rather than one step at a time.
    this.floor = this.snapshot();
    this.clearHistory();
    this.updateNote();
    return this.formulaStats;
  };

  /**
   * A formula the engine cannot evaluate (division by zero, a value it cannot
   * read) must not replace the number the import carried: put that value back
   * and record why. Runs once, right after seeding.
   */
  Sheet.prototype.verifySeeded = function () {
    var changed = false;
    for (var k in this.seededCells) {
      if (!Object.prototype.hasOwnProperty.call(this.seededCells, k)) continue;
      var v = this.results[k];
      if (!isErr(v)) continue;
      this.frozen[k] = String(v.err);
      if (typeof this.cells[k] === "string" && this.cells[k].charAt(0) === "=") this.frozenFormula[k] = this.cells[k];
      var orig = this.seededCells[k];
      if (orig === "" || orig == null) delete this.cells[k]; else this.cells[k] = orig;
      delete this.seededCells[k];
      if (this.formulaStats) { this.formulaStats.live--; this.formulaStats.kept++; }
      changed = true;
    }
    if (changed) this.recalc();
  };

  /**
   * What the cell holds in "write". An imported formula the grid cannot run
   * keeps its imported value, but the bar and the editor must still show the
   * formula: a formula cell that reads as a bare number is exactly the
   * confusion this engine exists to avoid.
   */
  Sheet.prototype.cellText = function (k) {
    if (this.mode === "write" && this.frozen[k] !== undefined && this.frozenFormula[k] !== undefined) return this.frozenFormula[k];
    return this.cells[k] === undefined ? "" : this.cells[k];
  };

  /* ------------------------------------------------------------- history */
  /**
   * One undo step: the whole cell layer, and the grid's shape with it — a step
   * that added a row has to take the row away again when it is undone. Values
   * are strings, so copying each map is a real copy — and the maps are small
   * next to the safety of never handing a live object to the caller.
   */
  Sheet.prototype.snapshot = function () {
    return {
      rows: this.rows,
      cols: this.cols,
      cells: copyMap(this.cells),
      formulas: copyMap(this.formulas),
      frozen: copyMap(this.frozen),
      frozenFormula: copyMap(this.frozenFormula),
      seededCells: copyMap(this.seededCells),
      stale: copyMap(this.stale)
    };
  };

  /** Put a snapshot back and redraw, resizing the DOM first if the shape moved. */
  Sheet.prototype.restore = function (s) {
    if (s.rows && s.cols && (s.rows !== this.rows || s.cols !== this.cols)) this.syncSize(s.rows, s.cols);
    this.cells = copyMap(s.cells);
    this.formulas = copyMap(s.formulas);
    this.frozen = copyMap(s.frozen);
    this.frozenFormula = copyMap(s.frozenFormula);
    this.seededCells = copyMap(s.seededCells);
    this.stale = copyMap(s.stale || {});
    var maxR = Math.max(0, this.rows - 1), maxC = Math.max(0, this.cols - 1);
    this.sel = {
      r: Math.min(this.sel.r, maxR), c: Math.min(this.sel.c, maxC),
      r2: Math.min(this.sel.r2, maxR), c2: Math.min(this.sel.c2, maxC)
    };
    this.recalc();
    this.syncFormula();
    this.updateStatus();
    this.updateNote();
    this.placeFill();
  };

  /**
   * Make the grid exactly `rows` by `cols`, adding or dropping nodes at the ends.
   * The maps are not touched: every caller has already moved them, and this only
   * makes the DOM agree with them (undo of a structural step does the same).
   */
  Sheet.prototype.syncSize = function (rows, cols) {
    if (!this.table) { this.rows = rows; this.cols = cols; return; }
    while (this.rows < rows) { this.tbody.appendChild(this.rowNode()); this.rows++; }
    while (this.rows > rows) {
      var trs = this.rowEls();
      var last = trs[trs.length - 1];
      if (last) last.remove();
      this.rows--;
    }
    while (this.cols < cols) {
      this.headRow.appendChild(this.colNode());
      var rs = this.rowEls();
      for (var i = 0; i < rs.length; i++) rs[i].appendChild(this.cellNode());
      this.cols++;
    }
    while (this.cols > cols) {
      var heads = this.table.querySelectorAll(".ds-sheet__colhead");
      if (heads[heads.length - 1]) heads[heads.length - 1].remove();
      var trs2 = this.rowEls();
      for (var j = 0; j < trs2.length; j++) {
        var cells = trs2[j].querySelectorAll(".ds-sheet__cell");
        if (cells[cells.length - 1]) cells[cells.length - 1].remove();
      }
      this.cols--;
    }
    this.renumber();
  };

  /**
   * Remember the state a change is about to overwrite. Every path that writes
   * cells calls this first, so one step is one edit, paste or clear; a new edit
   * made after an undo drops the redo branch, as it should.
   */
  Sheet.prototype.pushHistory = function () {
    this.history.push(this.snapshot());
    if (this.history.length > this.histMax) this.history.shift();
    this.future.length = 0;
  };

  /** Forget both directions — new data, or a freshly seeded worksheet. */
  Sheet.prototype.clearHistory = function () {
    this.history.length = 0;
    this.future.length = 0;
  };

  Sheet.prototype.canUndo = function () { return this.history.length > 0; };
  Sheet.prototype.canRedo = function () { return this.future.length > 0; };
  Sheet.prototype.historyDepth = function () { return { undo: this.history.length, redo: this.future.length }; };

  /**
   * Step one edit back. True when something was undone.
   *
   * "read" refuses it along with every other editing path: the mode shows what
   * the workbook said, and an undo would quietly change that. The steps stay on
   * the stack, so switching back to "write" can still walk them.
   */
  Sheet.prototype.undo = function () {
    if (this.readOnly || !this.history.length) return false;
    this.future.push(this.snapshot());
    this.restore(this.history.pop());
    return true;
  };

  /** Step one undone edit forward again. True when something was redone. */
  Sheet.prototype.redo = function () {
    if (this.readOnly || !this.future.length) return false;
    this.history.push(this.snapshot());
    this.restore(this.future.pop());
    return true;
  };

  /* --------------------------------------------------------- structure */
  /**
   * The grid grows and shrinks like a worksheet, not like a picture of one:
   * "write" is where a table that arrived with exactly as many rows as it had
   * values gets the row the user needs to add to it. Every change moves the
   * five cell-layer maps and the DOM together (renumber), and every reference
   * that pointed into the rows or columns that moved follows them.
   *
   * Inserting above the header row is refused, because the rest of the sheet
   * reads row 0 as the table's labels — in "read" everything is refused.
   */
  Sheet.prototype.hasHeader = function () {
    return this.opts.dataHeader === true || this.el.classList.contains("ds-sheet--data-header");
  };

  /** The first row an insert may land on: below the header, when there is one. */
  Sheet.prototype.firstRow = function () { return this.hasHeader() ? 1 : 0; };

  Sheet.prototype.colNode = function () {
    var th = document.createElement("th");
    th.className = "ds-sheet__colhead";
    th.scope = "col";
    return th;
  };

  Sheet.prototype.cellNode = function () {
    var td = document.createElement("td");
    td.className = "ds-sheet__cell";
    td.setAttribute("role", "gridcell");
    var inner = document.createElement("div");
    inner.className = "ds-sheet__cell-inner";
    td.appendChild(inner);
    return td;
  };

  Sheet.prototype.rowNode = function () {
    var tr = document.createElement("tr");
    var rh = document.createElement("th");
    rh.className = "ds-sheet__rowhead";
    rh.scope = "row";
    tr.appendChild(rh);
    for (var c = 0; c < this.cols; c++) tr.appendChild(this.cellNode());
    return tr;
  };

  /** The <tr> of a row, in order — the DOM's own row numbering. */
  Sheet.prototype.rowEls = function () {
    var heads = this.table.querySelectorAll(".ds-sheet__rowhead");
    // A NodeList has length and item() and nothing else: no map, no filter.
    var rows = [];
    for (var i = 0; i < heads.length; i++) rows.push(heads[i].parentNode);
    return rows;
  };

  /**
   * Write every index back onto the screen: row numbers, column letters, and
   * each cell's data-r/data-c. The maps are the truth; the DOM follows them.
   */
  Sheet.prototype.renumber = function () {
    var heads = this.table.querySelectorAll(".ds-sheet__colhead");
    for (var i = 0; i < heads.length; i++) heads[i].textContent = colName(i);
    var rows = this.rowEls();
    for (var r = 0; r < rows.length; r++) {
      var tr = rows[r];
      if (tr.children[0]) tr.children[0].textContent = r + 1;
      var cells = tr.querySelectorAll(".ds-sheet__cell");
      for (var c = 0; c < cells.length; c++) { cells[c].dataset.r = r; cells[c].dataset.c = c; }
    }
  };

  /** Everything that has to happen after the grid's shape changes. */
  Sheet.prototype.afterStructure = function () {
    this.renumber();
    this.recalc();
    this.paintSelection();
    this.syncFormula();
    this.updateStatus();
    this.updateNote();
    this.placeFill();
  };

  /** Add the nodes a row or a column needs, without touching the maps. */
  Sheet.prototype.growDom = function (rows, cols) {
    while (this.rows < rows) { this.tbody.appendChild(this.rowNode()); this.rows++; }
    while (this.cols < cols) {
      this.headRow.appendChild(this.colNode());
      var trs = this.rowEls();
      for (var i = 0; i < trs.length; i++) trs[i].appendChild(this.cellNode());
      this.cols++;
    }
  };

  Sheet.prototype.insertRowAt = function (r) {
    if (this.readOnly) return false;
    r = Math.round(r);
    if (r < this.firstRow() || r > this.rows) return false;
    if (this.editing) this.cancelEdit();
    this.pushHistory();
    var at = this.rowEls()[r] || null;
    var tr = this.rowNode();
    if (at) at.parentNode.insertBefore(tr, at); else this.tbody.appendChild(tr);
    this.rows++;
    this.shiftRows(r, 1);
    this.afterStructure();
    return true;
  };

  Sheet.prototype.deleteRowAt = function (r) {
    if (this.readOnly) return false;
    r = Math.round(r);
    if (r < this.firstRow() || r >= this.rows || this.rows <= 1) return false;
    if (this.editing) this.cancelEdit();
    this.pushHistory();
    var at = this.rowEls()[r];
    if (at) at.remove();
    this.rows--;
    this.shiftRows(r, -1);
    this.afterStructure();
    return true;
  };

  Sheet.prototype.insertColAt = function (c) {
    if (this.readOnly) return false;
    c = Math.round(c);
    if (c < 0 || c > this.cols) return false;
    if (this.editing) this.cancelEdit();
    this.pushHistory();
    var heads = this.table.querySelectorAll(".ds-sheet__colhead");
    var th = this.colNode();
    if (heads[c]) heads[c].parentNode.insertBefore(th, heads[c]); else this.headRow.appendChild(th);
    var trs = this.rowEls();
    for (var i = 0; i < trs.length; i++) {
      var cells = trs[i].querySelectorAll(".ds-sheet__cell");
      var fresh = this.cellNode();
      if (cells[c]) trs[i].insertBefore(fresh, cells[c]); else trs[i].appendChild(fresh);
    }
    this.cols++;
    this.shiftCols(c, 1);
    this.afterStructure();
    return true;
  };

  Sheet.prototype.deleteColAt = function (c) {
    if (this.readOnly) return false;
    c = Math.round(c);
    if (c < 0 || c >= this.cols || this.cols <= 1) return false;
    if (this.editing) this.cancelEdit();
    this.pushHistory();
    var heads = this.table.querySelectorAll(".ds-sheet__colhead");
    if (heads[c]) heads[c].remove();
    var trs = this.rowEls();
    for (var i = 0; i < trs.length; i++) {
      var cells = trs[i].querySelectorAll(".ds-sheet__cell");
      if (cells[c]) cells[c].remove();
    }
    this.cols--;
    this.shiftCols(c, -1);
    this.afterStructure();
    return true;
  };

  /** One more row at the bottom — what the "Add row" control asks for. */
  Sheet.prototype.addRow = function () { return this.insertRowAt(this.rows); };

  /** One more column on the right. */
  Sheet.prototype.addCol = function () { return this.insertColAt(this.cols); };

  /** Rows moved: the maps follow, and so does every formula that named a row. */
  Sheet.prototype.shiftRows = function (at, delta) {
    this.shiftKeys(function (r, c) {
      var nr = moveRow(r, at, delta);
      return nr === null ? null : [nr, c];
    });
    this.rewriteFormulas(function (text) { return shiftRowsInText(text, at, delta); });
    this.shiftStale(function (k) {
      var p = k.split(","), nr = moveRow(+p[0], at, delta);
      return nr === null ? null : nr + "," + p[1];
    });
  };

  /** Columns moved: the letters shift, and so does every reference that used one. */
  Sheet.prototype.shiftCols = function (at, delta) {
    this.shiftKeys(function (r, c) {
      var nc = moveRow(c, at, delta);
      return nc === null ? null : [r, nc];
    });
    this.rewriteFormulas(function (text) { return shiftColsInText(text, at, delta); });
    this.shiftStale(function (k) {
      var p = k.split(","), nc = moveRow(+p[1], at, delta);
      return nc === null ? null : p[0] + "," + nc;
    });
  };

  /** Move every cell-layer key, so no map is left describing the old shape. */
  Sheet.prototype.shiftKeys = function (fn) {
    this.cells = remap(this.cells, fn);
    this.formulas = remap(this.formulas, fn);
    this.frozen = remap(this.frozen, fn);
    this.frozenFormula = remap(this.frozenFormula, fn);
    this.seededCells = remap(this.seededCells, fn);
  };

  /**
   * Rewrite the formulas the grid runs. The imported annotations in `formulas`
   * are the workbook's own coordinates and stay as the workbook wrote them —
   * they are what the tooltip says, not what computes.
   */
  Sheet.prototype.rewriteFormulas = function (fn) {
    for (var k in this.cells) {
      if (!has(this.cells, k)) continue;
      if (typeof this.cells[k] === "string" && this.cells[k].charAt(0) === "=") this.cells[k] = fn(this.cells[k], k);
    }
    for (var f in this.frozenFormula) {
      if (has(this.frozenFormula, f)) this.frozenFormula[f] = fn(this.frozenFormula[f], f);
    }
  };

  /** The cells whose references this grid could not follow, moved with them. */
  Sheet.prototype.shiftStale = function (fn) {
    this.stale = remap(this.stale, fn);
  };

  /**
   * Note a reference the grid cannot follow, so a number that came from one is
   * never read as if it were beyond doubt.
   */
  Sheet.prototype.markStale = function (k, why) {
    if (why) this.stale[k] = why; else delete this.stale[k];
  };

  /* ----------------------------------------------------- cut and paste */
  /** The selection as tab-separated text, the way the clipboard gets it. */
  Sheet.prototype.clipText = function () {
    return this.selectionMatrix().map(function (row) { return row.join("\t"); }).join("\n");
  };

  /**
   * Write a block of tab-separated text at the selection's top-left corner.
   *
   * `opts.from` ({r, c}) says the block came out of this grid, so its formulas
   * move with it exactly as Excel moves them; without it the text is written
   * verbatim, because text from anywhere else has references this grid knows
   * nothing about. `opts.dRow`/`opts.dCol` do the same job directly, and
   * `opts.values` writes the results of the block instead of its formulas.
   *
   * @returns {boolean} whether anything was written.
   */
  Sheet.prototype.pasteText = function (text, opts) {
    if (this.readOnly) return false;
    text = String(text == null ? "" : text);
    if (text === "") return false;
    opts = opts || {};
    var rows = text.replace(/\r/g, "").split("\n");
    if (rows.length && rows[rows.length - 1] === "") rows.pop();
    var startR = Math.min(this.sel.r, this.sel.r2), startC = Math.min(this.sel.c, this.sel.c2);
    var dRow = 0, dCol = 0;
    if (typeof opts.dRow === "number") dRow = opts.dRow;
    if (typeof opts.dCol === "number") dCol = opts.dCol;
    if (opts.from) { dRow = startR - opts.from.r; dCol = startC - opts.from.c; }

    this.pushHistory(); // one paste is one step, however many cells it writes
    var self = this;
    rows.forEach(function (line, i) {
      line.split("\t").forEach(function (raw, j) {
        var r = startR + i, c = startC + j;
        if (r < 0 || c < 0 || r >= self.rows || c >= self.cols) return;
        var k = keyOf(r, c);
        var value = raw;
        if (opts.values && typeof raw === "string" && raw.charAt(0) === "=") {
          value = self.evalRaw(raw);
          value = isErr(value) ? value.err : self.format(value);
        } else if (raw.charAt(0) === "=" && (dRow || dCol || opts.from)) {
          // A formula from this grid keeps naming what it named: its references
          // move with the block (shiftFormula).
          var moved = shiftFormula(raw, dRow, dCol, function (sheet, er, ec) { return self.externalHas(sheet, er, ec); });
          value = moved.text;
          self.markStale(k, moved.unresolved ? "the worksheet of " + moved.unresolved + " is not part of this import" : null);
        } else {
          self.markStale(k, null);
        }
        if (value === "" || value == null) delete self.cells[k]; else self.cells[k] = String(value);
        delete self.formulas[k];
        delete self.frozen[k];
        delete self.frozenFormula[k];
        delete self.seededCells[k];
      });
    });
    this.recalc();
    return true;
  };

  /**
   * Ctrl+C: hand the selection to the system clipboard and remember where it
   * came from, so a paste back into this grid can move the references.
   *
   * @returns {string} the text that went to the clipboard.
   */
  Sheet.prototype.copySelection = function () {
    var text = this.clipText();
    this.clip = { text: text, r: Math.min(this.sel.r, this.sel.r2), c: Math.min(this.sel.c, this.sel.c2) };
    this._cutHandled = false;
    return text;
  };

  /** Ctrl+X: take the selection out, remembering it for the paste. */
  Sheet.prototype.cutSelection = function () {
    if (this.readOnly) return false;
    this.clip = { text: this.clipText(), r: Math.min(this.sel.r, this.sel.r2), c: Math.min(this.sel.c, this.sel.c2) };
    this.clearSelection();
    return true;
  };

  /** Is the cell of another worksheet among the ones the import brought? */
  Sheet.prototype.externalHas = function (sheet, r, c) {
    if (!this.extCells) return false;
    var cells = this.extCells[String(sheet).trim().toLowerCase()];
    if (!cells) return false;
    return has(cells, colName(c) + (r + 1));
  };

  /* -------------------------------------------------------- fill handle */
  // A drag or a keystroke that carries the selection's pattern into the cells
  // beside it, which is how a column of a 45-row report gets its first row's
  // formula the rest of the way down.
  var MONTHS_TH = ["ม.ค.", "ก.พ.", "มี.ค.", "เม.ย.", "พ.ค.", "มิ.ย.", "ก.ค.", "ส.ค.", "ก.ย.", "ต.ค.", "พ.ย.", "ธ.ค."];
  var MONTHS_EN = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
  var MONTHS_FULL = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
  var DAYS_TH = ["อาทิตย์", "จันทร์", "อังคาร", "พุธ", "พฤหัสบดี", "ศุกร์", "เสาร์"];
  var DAYS_EN = ["Sunday", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday"];
  var LISTS = [MONTHS_TH, MONTHS_EN, MONTHS_FULL, DAYS_TH, DAYS_EN];

  /** A date in the one shape we are sure of: 2026-01-31. */
  function asDate(text) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(text).trim());
    if (!m) return null;
    return { y: +m[1], m: +m[2], d: +m[3] };
  }
  function dateText(days) {
    var t = new Date(Date.UTC(days.y, days.m - 1, days.d) + 0);
    return t.toISOString().slice(0, 10);
  }
  function dateToMs(d) { return Date.UTC(d.y, d.m - 1, d.d); }
  function msToDate(ms) { var t = new Date(ms); return { y: t.getUTCFullYear(), m: t.getUTCMonth() + 1, d: t.getUTCDate() }; }

  /** Which list a value belongs to, and where in it. */
  function inList(text) {
    var s = String(text).trim().toLowerCase();
    for (var i = 0; i < LISTS.length; i++) {
      for (var j = 0; j < LISTS[i].length; j++) {
        if (LISTS[i][j].toLowerCase() === s) return { list: LISTS[i], at: j };
      }
    }
    return null;
  }

  /**
   * What a run of source cells says the next value should be.
   *
   * Two or more numbers define a step and the run continues by it; a single
   * number is copied, which is what Excel does without Ctrl. Dates step by a
   * day, months and weekdays walk their list. Everything else repeats the run,
   * and formulas are copied with their references moved — `shiftFor` says by how
   * much, since only the caller knows where the copy is going.
   *
   * @returns {{kind:string, value:function(number):string}|null}
   */
  function runPattern(values) {
    var i;
    if (!values.length) return null;
    var allNum = values.every(function (v) { return v !== "" && v != null && isFinite(Number(String(v).replace(/,/g, ""))); });
    if (allNum && values.length > 1) {
      var nums = values.map(function (v) { return Number(String(v).replace(/,/g, "")); });
      var step = (nums[nums.length - 1] - nums[0]) / (nums.length - 1);
      var last = nums[nums.length - 1];
      return { kind: "number", value: function (n) { return String(round6(last + step * n)); } };
    }
    var dates = values.map(asDate);
    if (dates.every(function (d) { return d; })) {
      var base = dates[dates.length - 1];
      var dayStep = dates.length > 1 ? (dateToMs(base) - dateToMs(dates[0])) / (dates.length - 1) / 86400000 : 1;
      return { kind: "date", value: function (n) { return dateText(msToDate(dateToMs(base) + dayStep * n * 86400000)); } };
    }
    var found = values.map(inList);
    if (found.every(function (f) { return f; }) && found[0].list === found[found.length - 1].list) {
      var list = found[0].list, at = found[found.length - 1].at;
      var listStep = found.length > 1 ? (at - found[0].at + list.length * found.length) % list.length / (found.length - 1) : 1;
      if (found.length === 1) listStep = 1;
      return {
        kind: "list",
        value: function (n) { return list[((at + Math.round(listStep * n)) % list.length + list.length) % list.length]; }
      };
    }
    return null;
  }

  function round6(n) { return Math.round(n * 1e6) / 1e6; }

  /**
   * Fill from the selection out to (r, c) — what the fill handle does on drag,
   * and what Ctrl+D/Ctrl+R do along one axis. The cells outside the selection
   * within the dragged rectangle are the ones written.
   *
   * @returns {boolean} whether anything was written.
   */
  Sheet.prototype.fillTo = function (r, c) {
    if (this.readOnly) return false;
    r = Math.round(r); c = Math.round(c);
    if (r < 0 || c < 0 || r >= this.rows || c >= this.cols) return false;
    var s = this.sel;
    var r0 = Math.min(s.r, s.r2), r1 = Math.max(s.r, s.r2);
    var c0 = Math.min(s.c, s.c2), c1 = Math.max(s.c, s.c2);
    var down = r > r1, up = r < r0, right = c > c1, left = c < c0;
    if (!down && !up && !right && !left) return false;
    if ((down || up) && (right || left)) return false; // one axis at a time, as Excel
    var self = this;
    this.pushHistory();
    if (down || up) {
      var to = down ? r : r0 - 1;
      var from = down ? r1 + 1 : r;
      for (var col = c0; col <= c1; col++) this.fillAxis(col, from, to, true, down ? 1 : -1);
    } else {
      var toC = right ? c : c0 - 1;
      var fromC = right ? c1 + 1 : c;
      for (var row = r0; row <= r1; row++) this.fillAxis(row, fromC, toC, false, right ? 1 : -1);
    }
    this.recalc();
    this.paintSelection();
    this.placeFill();
    return true;
  };

  /**
   * One line of a fill: `fixed` is the row (when vertical) or the column, and
   * the cells between `from` and `to` are written from the selection's run.
   */
  Sheet.prototype.fillAxis = function (fixed, from, to, vertical, dir) {
    var s = this.sel;
    var r0 = Math.min(s.r, s.r2), r1 = Math.max(s.r, s.r2);
    var c0 = Math.min(s.c, s.c2), c1 = Math.max(s.c, s.c2);
    var a0 = vertical ? r0 : c0, a1 = vertical ? r1 : c1;
    var run = [];
    for (var a = a0; a <= a1; a++) {
      run.push(this.cells[keyOf(vertical ? a : fixed, vertical ? fixed : a)] || "");
    }
    if (!run.length) return;
    var pattern = runPattern(run);
    var self = this;
    var step = dir > 0 ? from : to;
    var stop = dir > 0 ? to : from;
    for (var n = step, i = 0; dir > 0 ? n <= stop : n >= stop; n += dir, i++) {
      var r = vertical ? n : fixed, c = vertical ? fixed : n;
      var k = keyOf(r, c);
      // Which cell of the run this one continues, and how far it has moved.
      var srcIdx = ((vertical ? n - a0 : n - a0) % run.length + run.length) % run.length;
      var srcAt = a0 + srcIdx;
      var dRow = vertical ? n - srcAt : 0;
      var dCol = vertical ? 0 : n - srcAt;
      var from_ = run[srcIdx];
      var value = from_;
      if (pattern && from_ !== "") {
        var stepCount = Math.abs(n - a1) ;
        value = pattern.value(dir > 0 ? stepCount : -(stepCount));
      } else if (typeof from_ === "string" && from_.charAt(0) === "=") {
        var moved = shiftFormula(from_, dRow, dCol, function (sheet, er, ec) { return self.externalHas(sheet, er, ec); });
        value = moved.text;
        self.markStale(k, moved.unresolved ? "the worksheet of " + moved.unresolved + " is not part of this import" : null);
      } else {
        self.markStale(k, null);
      }
      if (value === "" || value == null) delete this.cells[k]; else this.cells[k] = String(value);
      delete this.formulas[k];
      delete this.frozen[k];
      delete this.frozenFormula[k];
      delete this.seededCells[k];
    }
  };

  /** Ctrl+D: carry the selection's top row down through the selection. */
  Sheet.prototype.fillDown = function () { return this.fillWithin(true); };
  /** Ctrl+R: carry the selection's first column across the selection. */
  Sheet.prototype.fillRight = function () { return this.fillWithin(false); };

  /** Repeat the selection's first line over the rest of it, references moved. */
  Sheet.prototype.fillWithin = function (vertical) {
    var s = this.sel;
    var r0 = Math.min(s.r, s.r2), r1 = Math.max(s.r, s.r2);
    var c0 = Math.min(s.c, s.c2), c1 = Math.max(s.c, s.c2);
    var last = vertical ? r1 : c1;
    var first = vertical ? r0 : c0;
    if (last === first) return false;
    if (this.readOnly) return false;
    this.pushHistory();
    var lines = vertical ? (c1 - c0 + 1) : (r1 - r0 + 1);
    for (var i = 0; i < lines; i++) {
      var fixed = vertical ? c0 + i : r0 + i;
      var self = this;
      for (var n = first + 1; n <= last; n++) {
        var srcR = vertical ? first : fixed, srcC = vertical ? fixed : first;
        var dstR = vertical ? n : fixed, dstC = vertical ? fixed : n;
        var k = keyOf(dstR, dstC);
        var value = this.cells[keyOf(srcR, srcC)] || "";
        if (typeof value === "string" && value.charAt(0) === "=") {
          var moved = shiftFormula(value, dstR - srcR, dstC - srcC, function (sheet, er, ec) { return self.externalHas(sheet, er, ec); });
          value = moved.text;
          this.markStale(k, moved.unresolved ? "the worksheet of " + moved.unresolved + " is not part of this import" : null);
        } else {
          this.markStale(k, null);
        }
        if (value === "" || value == null) delete this.cells[k]; else this.cells[k] = String(value);
        delete this.formulas[k];
        delete this.frozen[k];
        delete this.frozenFormula[k];
        delete this.seededCells[k];
      }
    }
    this.recalc();
    this.paintSelection();
    this.placeFill();
    return true;
  };

  /**
   * The little square at the selection's bottom-right corner. It lives on the
   * cell, so it needs no layout of its own and moves with the grid.
   */
  Sheet.prototype.placeFill = function () {
    if (!this.table) return;
    var old = this.table.querySelectorAll(".ds-sheet__fill");
    for (var i = 0; i < old.length; i++) old[i].remove();
    if (this.readOnly) return;
    var s = this.sel;
    var r = Math.max(s.r, s.r2), c = Math.max(s.c, s.c2);
    var td = this.cellEl(r, c);
    if (!td) return;
    var dot = document.createElement("span");
    dot.className = "ds-sheet__fill";
    dot.setAttribute("aria-hidden", "true");
    td.appendChild(dot);
  };

  /** Outline the cells a drag would write, without writing them yet. */
  Sheet.prototype.paintFillTarget = function (r, c) {
    var cells = this.table.querySelectorAll(".ds-sheet__cell");
    var s = this.sel;
    var r0 = Math.min(s.r, s.r2), r1 = Math.max(s.r, s.r2);
    var c0 = Math.min(s.c, s.c2), c1 = Math.max(s.c, s.c2);
    for (var i = 0; i < cells.length; i++) {
      var td = cells[i], tr = +td.dataset.r, tc = +td.dataset.c;
      var inSel = tr >= r0 && tr <= r1 && tc >= c0 && tc <= c1;
      var inBox = tr >= Math.min(r0, r) && tr <= Math.max(r1, r) && tc >= Math.min(c0, c) && tc <= Math.max(c1, c);
      td.classList.toggle("is-fill-target", !inSel && inBox);
    }
  };

  Sheet.prototype.clearFillTarget = function () {
    var cells = this.table.querySelectorAll(".ds-sheet__cell");
    for (var i = 0; i < cells.length; i++) cells[i].classList.remove("is-fill-target");
  };

  /* ------------------------------------------- reverting and exporting */
  /**
   * Put the worksheet back the way "write" started from: the imported formulas,
   * translated, with every edit since then gone. The floor is kept aside for
   * this (see seedFormulas), which is also why this is not an undo — there is
   * nothing on the stack to walk back through afterwards.
   */
  Sheet.prototype.revert = function () {
    if (this.readOnly || !this.floor) return false;
    this.restore(this.floor);
    this.clearHistory();
    return true;
  };

  /** Has anything been edited since the worksheet was seeded? */
  Sheet.prototype.isDirty = function () { return this.history.length > 0; };

  /**
   * The grid as CSV text. `computed` gives the results of the formulas, which is
   * what a spreadsheet you take out of here should hold; without it the raw
   * layer, formulas and all (what toCSV has always returned).
   */
  Sheet.prototype.csvText = function (computed) {
    if (!computed) return this.toCSV();
    var self = this;
    return this.getComputed().map(function (row) {
      return row.map(function (v) { return self.csvCell(v); }).join(",");
    }).join("\n");
  };

  Sheet.prototype.csvCell = function (v) {
    var s = v == null ? "" : String(v);
    // A lone \r is quoted too: text pasted out of Excel arrives with CRLF, and
    // an unquoted \r in the middle of a field breaks the row it lands in.
    return /[",\r\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
  };

  /** Hand the worksheet to the user as a file. Returns false when it cannot. */
  Sheet.prototype.downloadCSV = function (name) {
    if (typeof window.Blob === "undefined" || !window.URL || !window.URL.createObjectURL) return false;
    // A byte-order mark, so Excel opens the Thai headers as Thai.
    var blob = new window.Blob(["﻿" + this.csvText(true)], { type: "text/csv;charset=utf-8" });
    var url = window.URL.createObjectURL(blob);
    var a = document.createElement("a");
    a.href = url;
    a.download = name || "sheet.csv";
    document.body.appendChild(a);
    a.click();
    a.remove();
    window.URL.revokeObjectURL(url);
    return true;
  };

  /** Status-bar sentence about the imported formulas, without changing values. */
  Sheet.prototype.updateNote = function () {
    if (!this.noteEl) return;
    var parts = [];
    var s = this.formulaStats;
    if (!s || !s.total) {
      var n = 0;
      for (var k in this.formulas) { if (Object.prototype.hasOwnProperty.call(this.formulas, k)) n++; }
      if (n) parts.push(n + " imported formula cell(s) · values as imported");
    } else {
      parts.push(s.total + " imported formula cell(s)");
      if (s.live) parts.push(s.live + " live here");
      if (s.kept) parts.push(s.kept + " kept as imported value(s)");
    }
    // A reference the grid could not follow has to be visible from here too: the
    // cell it is in shows a number either way.
    var stale = 0;
    for (var m in this.stale) { if (Object.prototype.hasOwnProperty.call(this.stale, m)) stale++; }
    if (stale) parts.push(stale + " cell(s) with a reference this import cannot follow");
    this.noteEl.textContent = parts.join(" · ");
  };

  Sheet.prototype.build = function () {
    var self = this;
    this.el.classList.add("ds-sheet");
    if (this.opts.freezeHeader) this.el.classList.add("ds-sheet--freeze-header");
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
      // applyMode() below makes the bar read-only in mode "read".
      // The bar is a formula field like the cell editor, so it completes names
      // too; it asks the list first so Ctrl+Space and Tab mean the same here.
      this.barAC = attachAutoComplete(this.formulaInput);
      this.formulaInput.addEventListener("keydown", function (e) {
        if (self.barAC && self.barAC.handle(e)) return;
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
    for (var c = 0; c < this.cols; c++) hr.appendChild(this.colNode());
    thead.appendChild(hr);
    table.appendChild(thead);
    this.headRow = hr;

    var tbody = document.createElement("tbody");
    for (var r = 0; r < this.rows; r++) tbody.appendChild(this.rowNode());
    table.appendChild(tbody);
    vp.appendChild(table);
    this.table = table;
    this.tbody = tbody;
    this.renumber(); // the nodes carry no indices of their own

    // status bar
    var status = document.createElement("div");
    status.className = "ds-sheet__status";
    status.innerHTML = '<span class="ds-sheet__status-ref"></span><span class="ds-sheet__stats"></span><span class="ds-sheet__note"></span>';
    this.el.appendChild(status);
    this.statusRef = status.querySelector(".ds-sheet__status-ref");
    this.statsEl = status.querySelector(".ds-sheet__stats");
    this.noteEl = status.querySelector(".ds-sheet__note");

    // The tools row, when the host asked for one: the grid arrived with exactly
    // as many rows as it had values, so this is the only way to add one.
    if (this.opts.grow) {
      var tools = document.createElement("div");
      tools.className = "ds-sheet__tools";
      var addRow = document.createElement("button");
      addRow.type = "button";
      addRow.className = "ds-sheet__tool";
      addRow.textContent = "Add row";
      addRow.addEventListener("click", function () { if (self.addRow()) self.select(self.rows - 1, self.sel.c, false); });
      var addCol = document.createElement("button");
      addCol.type = "button";
      addCol.className = "ds-sheet__tool";
      addCol.textContent = "Add column";
      addCol.addEventListener("click", function () { if (self.addCol()) self.select(self.sel.r, self.cols - 1, false); });
      tools.appendChild(addRow);
      tools.appendChild(addCol);
      this.el.appendChild(tools);
      this.toolsEl = tools;
    }

    // events
    vp.addEventListener("mousedown", function (e) { self.onMouseDown(e); });
    vp.addEventListener("dblclick", function (e) { var td = e.target.closest(".ds-sheet__cell"); if (td) { self.select(+td.dataset.r, +td.dataset.c); self.startEdit(); } });
    vp.addEventListener("keydown", function (e) { self.onKeyDown(e); });
    vp.addEventListener("paste", function (e) { self.onPaste(e); });
    vp.addEventListener("copy", function (e) { self.onCopy(e); });
    vp.addEventListener("cut", function (e) { self.onCut(e); });
    vp.addEventListener("mousemove", function (e) { self.onMouseMove(e); });
    document.addEventListener("mouseup", function () { self.onMouseUp(); });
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
      }, function (sheet, r, c) {
        if (r < 0 || c < 0) return err("#REF!");
        try { return self.externalCell(sheet, r, c); } catch (e) { return err((e && e.message) || "#REF!"); }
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
      var key = keyOf(r, c);
      td.classList.toggle("is-number", typeof val === "number");
      td.classList.toggle("is-error", isErr(val));
      td.classList.toggle("is-formula", raw.charAt(0) === "=" || this.formulas[key] !== undefined);
      // A reference the grid could not follow: the cell still shows a number,
      // so it has to say out loud that the number may be pointing at nothing.
      td.classList.toggle("is-warn", this.stale[key] !== undefined);
      // The tooltip keeps what the workbook said; a cell that keeps its
      // imported value says so, because editing its inputs will not move it.
      var title = this.formulas[key];
      if (title) title = this.frozen[key] ? title + " — " + frozenReason(this.frozen[key]) : title;
      if (this.stale[key] !== undefined) title = (title ? title + " · " : "") + "not followed: " + this.stale[key];
      if (title) td.title = title;
      else td.removeAttribute("title");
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
    this.placeFill();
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
      // In "read" the bar shows what the workbook said. In "write" it shows the
      // cell's own content, so a formula cell edits its formula (the live one,
      // already translated onto this grid) and never collapses to a number.
      this.formulaInput.value = this.formulas[active] !== undefined && this.mode === "read"
        ? this.formulas[active]
        : this.cellText(active);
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
    // Unchanged content is not an edit, so the imported formula annotation (and
    // the value it froze) survives a focus-and-leave — including on a frozen
    // cell, whose bar holds the formula rather than the value (cellText).
    var current = this.cellText(k);
    if ((raw == null ? "" : String(raw)) === current) { this.syncFormula(); return; }
    this.pushHistory();
    if (raw === "" || raw == null) delete this.cells[k]; else this.cells[k] = String(raw);
    // The imported formula no longer describes this cell.
    delete this.formulas[k];
    delete this.frozen[k];
    delete this.frozenFormula[k];
    delete this.seededCells[k];
    delete this.stale[k];
    this.recalc();
  };

  Sheet.prototype.setCell = function (ref, raw) {
    var rc = refToRC(ref); if (!rc) return;
    this.setCellRC(rc.r, rc.c, raw);
  };
  Sheet.prototype.setCellRC = function (r, c, raw) {
    var k = keyOf(r, c);
    // Writing the value a plain cell already holds is not a step. (A cell with
    // an imported formula is different: the write drops that annotation, which
    // is a change worth undoing.)
    if (raw !== "" && raw != null && String(raw) === this.cells[k]
        && this.formulas[k] === undefined && this.frozen[k] === undefined) return;
    this.pushHistory();
    if (raw === "" || raw == null) delete this.cells[k]; else this.cells[k] = String(raw);
    delete this.formulas[k];
    delete this.frozen[k];
    delete this.frozenFormula[k];
    delete this.seededCells[k];
    delete this.stale[k];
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
    input.value = initial != null ? initial : this.cellText(keyOf(this.sel.r, this.sel.c));
    input.setAttribute("aria-label", "Edit cell " + colName(this.sel.c) + (this.sel.r + 1));
    td.appendChild(input);
    if (initial == null) { input.focus(); input.select(); } else { input.focus(); input.setSelectionRange(input.value.length, input.value.length); }
    var self = this;
    // Ctrl+Space / Tab complete function names here exactly as in the bar: the
    // keys mean the same in both fields of the same worksheet.
    this.editorAC = attachAutoComplete(input);
    input.addEventListener("keydown", function (e) {
      // Escape first shuts the suggestion list, only then the edit: the field
      // must not swallow a half-typed name because the list happened to be open.
      if (self.editorAC && self.editorAC.handle(e)) return;
      if (e.key === "Enter") { e.preventDefault(); self.commitEdit(input.value); self.select(self.sel.r + (e.shiftKey ? -1 : 1), self.sel.c, false); self.viewport.focus(); }
      else if (e.key === "Tab") { e.preventDefault(); self.commitEdit(input.value); self.select(self.sel.r, self.sel.c + (e.shiftKey ? -1 : 1), false); self.viewport.focus(); }
      else if (e.key === "Escape") { e.preventDefault(); self.cancelEdit(); self.viewport.focus(); }
      e.stopPropagation();
    });
    input.addEventListener("blur", function () { if (self.editing) { self.commitEdit(input.value); } });
  };

  /** Tear the open editor's input out of the cell, list and all. */
  Sheet.prototype.dropEditor = function () {
    if (this.editorAC) { this.editorAC.detach(); this.editorAC = null; }
    var td = this.table.querySelector(".ds-sheet__cell.is-editing");
    if (!td) return;
    td.classList.remove("is-editing");
    var inp = td.querySelector(".ds-sheet__editor");
    if (inp) inp.remove();
  };

  Sheet.prototype.commitEdit = function (value) {
    if (!this.editing) return;
    this.dropEditor();
    this.editing = false;
    this.setActive(value);
  };
  Sheet.prototype.cancelEdit = function () {
    if (!this.editing) return;
    this.dropEditor();
    this.editing = false;
  };

  /* -------------------------------------------------------------- events */
  Sheet.prototype.onMouseDown = function (e) {
    // The fill handle sits inside the corner cell, so it has to be recognised
    // before the cell under it takes the click as a new selection.
    if (e.target && e.target.classList && e.target.classList.contains("ds-sheet__fill") && !this.readOnly) {
      this._filling = true;
      this._fillTo = null;
      e.preventDefault();
      return;
    }
    var td = e.target.closest(".ds-sheet__cell");
    if (!td) return;
    if (this.editing) { this.commitEdit(this.table.querySelector(".ds-sheet__editor").value); }
    this.viewport.focus();
    this._dragging = true;
    this.select(+td.dataset.r, +td.dataset.c, e.shiftKey);
  };

  /** While the handle is held, outline what the drop would write. */
  Sheet.prototype.onMouseMove = function (e) {
    if (!this._filling || this.readOnly) return;
    var td = e.target.closest(".ds-sheet__cell");
    if (!td) return;
    this._fillTo = { r: +td.dataset.r, c: +td.dataset.c };
    this.paintFillTarget(this._fillTo.r, this._fillTo.c);
  };

  Sheet.prototype.onMouseUp = function () {
    this._dragging = false;
    if (!this._filling) return;
    this._filling = false;
    this.clearFillTarget();
    if (this._fillTo) this.fillTo(this._fillTo.r, this._fillTo.c);
    this._fillTo = null;
  };

  Sheet.prototype.onKeyDown = function (e) {
    if (this.editing) return;
    var k = e.key, moved = false;
    var ctrl = e.ctrlKey || e.metaKey;
    if (ctrl && (k === "c" || k === "C")) { return; } // handled by copy event
    if (ctrl && (k === "v" || k === "V")) { this._pasteValues = e.shiftKey; return; } // paste event reads the flag
    // Taken out here rather than in the cut event, which some browsers only
    // fire for editable content: the cells have to leave either way. The event,
    // when it comes, finds the work done and only writes the clipboard.
    if (ctrl && (k === "x" || k === "X")) { if (this.cutSelection()) this._cutHandled = true; return; }
    // Undo history, in the two spellings people arrive with: Ctrl+Z is Excel,
    // Ctrl+Shift+Z is most everything else, Ctrl+Y is Excel's redo.
    if (ctrl && (k === "z" || k === "Z")) { if (e.shiftKey) { if (this.redo()) e.preventDefault(); } else if (this.undo()) e.preventDefault(); return; }
    if (ctrl && (k === "y" || k === "Y")) { if (this.redo()) e.preventDefault(); return; }
    // Excel's two fills: down from the top of the selection, right from its
    // left column. Shift turns them into insert/delete of rows and columns.
    if (ctrl && (k === "d" || k === "D")) {
      if (e.shiftKey) { if (this.deleteRowAt(Math.min(this.sel.r, this.sel.r2))) e.preventDefault(); }
      else if (this.fillDown()) e.preventDefault();
      return;
    }
    if (ctrl && (k === "r" || k === "R")) {
      if (e.shiftKey) { if (this.deleteColAt(Math.min(this.sel.c, this.sel.c2))) e.preventDefault(); }
      else if (this.fillRight()) e.preventDefault();
      return;
    }
    // Ctrl+Plus / Ctrl+Minus insert and delete at the active cell, the other
    // half of Excel's structure keys (the "+" is Shift+"=" on most keyboards).
    if (ctrl && (k === "+" || k === "=")) { if (this.insertRowAt(this.sel.r)) e.preventDefault(); return; }
    if (ctrl && (k === "-" || k === "_")) { if (this.deleteRowAt(this.sel.r)) e.preventDefault(); return; }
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
    if (this.readOnly) return;
    var r0 = Math.min(this.sel.r, this.sel.r2), r1 = Math.max(this.sel.r, this.sel.r2);
    var c0 = Math.min(this.sel.c, this.sel.c2), c1 = Math.max(this.sel.c, this.sel.c2);
    var r, c, any = false;
    for (r = r0; r <= r1 && !any; r++) {
      for (c = c0; c <= c1; c++) { if (this.cells[keyOf(r, c)] !== undefined) { any = true; break; } }
    }
    if (!any) return; // nothing to delete, nothing to undo
    this.pushHistory();
    for (r = r0; r <= r1; r++) {
      for (c = c0; c <= c1; c++) {
        delete this.cells[keyOf(r, c)];
        delete this.formulas[keyOf(r, c)];
        delete this.frozen[keyOf(r, c)];
        delete this.frozenFormula[keyOf(r, c)];
        delete this.seededCells[keyOf(r, c)];
        delete this.stale[keyOf(r, c)];
      }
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

  /**
   * Ctrl+C: the selection as text, and a note of where it came from. The note
   * is what lets a later paste move the formulas' references the way Excel
   * does — text off the system clipboard could have come from anywhere, and a
   * reference this grid guesses at is a number this grid gets wrong.
   */
  Sheet.prototype.onCopy = function (e) {
    var text = this.clipText();
    this.clip = { text: text, r: Math.min(this.sel.r, this.sel.r2), c: Math.min(this.sel.c, this.sel.c2) };
    this._cutHandled = false;
    if (e.clipboardData) { e.clipboardData.setData("text/plain", text); e.preventDefault(); }
  };

  /** Ctrl+X, whether it arrives as the key or as the browser's cut event. */
  Sheet.prototype.onCut = function (e) {
    if (this.readOnly) return;
    if (!this._cutHandled) {
      // The context menu's Cut got here without a keydown: do the whole thing.
      if (!this.cutSelection()) return;
    }
    this._cutHandled = false;
    if (e.clipboardData) { e.clipboardData.setData("text/plain", this.clip ? this.clip.text : ""); e.preventDefault(); }
  };

  /**
   * Ctrl+V. Text this grid itself put on the clipboard keeps its formulas and
   * has their references moved to the new place; text from anywhere else is
   * written exactly as it came, because it was not written here.
   */
  Sheet.prototype.onPaste = function (e) {
    if (this.readOnly) return;
    var text = e.clipboardData ? e.clipboardData.getData("text/plain") : "";
    if (!text) return;
    e.preventDefault();
    var opts = this._pasteValues ? { values: true } : null;
    if (!opts && this.clip && this.clip.text === text) opts = { from: { r: this.clip.r, c: this.clip.c } };
    this._pasteValues = false;
    this.pasteText(text, opts);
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
    // New data comes with its own story: the old annotations, the seeding
    // bookkeeping and the history of the old edits no longer describe it.
    this.clearHistory();
    this.formulas = {};
    this.frozen = {};
    this.frozenFormula = {};
    this.seededCells = {};
    this.seeded = false;
    this.formulaStats = null;
    this.floor = null;
    this.clip = null;
    this.stale = {};
    (matrix || []).forEach(function (row, r) { (row || []).forEach(function (v, c) { if (v !== "" && v != null) this.cells[keyOf(r, c)] = String(v); }, this); }, this);
    this.recalc();
    this.updateNote();
  };
  Sheet.prototype.toCSV = function () {
    return this.getData().map(function (row) {
      return row.map(function (v) { return /[",\r\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(",");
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

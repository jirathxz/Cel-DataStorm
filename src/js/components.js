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

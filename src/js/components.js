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

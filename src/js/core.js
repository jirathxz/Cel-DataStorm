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

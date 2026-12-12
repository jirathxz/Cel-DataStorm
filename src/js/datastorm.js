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

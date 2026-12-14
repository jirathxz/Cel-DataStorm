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

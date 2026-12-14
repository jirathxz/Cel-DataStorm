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

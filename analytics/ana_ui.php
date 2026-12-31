<?php

declare(strict_types=1);

/*
 * NextPrime Reports & Analytics: a small SVG chart kit in the browser (v13), no outside libraries: window.NPC
 *   NPC.combo(el, {labels, bars: [{name, values, color}], lines: [{name, values, color}], fmt, onClick(i)})
 *   NPC.donut(el, {items: [{label, value, color}], fmt, center, onClick(i)})
 *   NPC.hbars(el, {items: [{label, value, sub}], fmt, color, onClick(i)})
 *   NPC.spark(el, values, color)
 *   NPC.palette, NPC.short(n) (1.2k, 3.4m)
 * Charts redraw on resize and show a tooltip on hover.
 */

require_once __DIR__ . '/../accounting/acc_ui.php';

function ana_assets(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    acc_assets();
    ?>
<style>
.npc{position:relative;width:100%}.npc svg{display:block;width:100%;height:auto;overflow:visible}
.npc .ax{font:11px Inter,sans-serif;fill:#94a3b8}.npc .grid{stroke:#eef0f6}.npc .bar{transition:opacity .15s;cursor:pointer}.npc .bar:hover{opacity:.8}
.npc-tip{position:fixed;z-index:9999;pointer-events:none;padding:8px 10px;border-radius:10px;background:#0d0f24;color:#fff;font:12px/1.45 Inter,sans-serif;box-shadow:0 10px 30px rgba(0,0,0,.25);max-width:280px}
.npc-tip b{font-weight:700}.npc-tip i{display:inline-block;width:9px;height:9px;border-radius:3px;margin-right:6px}
.npc-legend{display:flex;flex-wrap:wrap;gap:6px 12px;margin:6px 0 2px;font-size:12px;font-weight:600;color:#475569}
.npc-legend button{display:inline-flex;align-items:center;gap:6px;border:0;background:none;padding:2px 4px;border-radius:6px;cursor:pointer;color:inherit;font:inherit}
.npc-legend button.off{opacity:.38}.npc-legend i{width:10px;height:10px;border-radius:3px;display:inline-block}
.npc-hb{display:grid;gap:7px}.npc-hb .r{display:grid;grid-template-columns:minmax(90px,38%) 1fr auto;gap:10px;align-items:center;font-size:12.5px;cursor:pointer;padding:2px 4px;border-radius:8px}
.npc-hb .r:hover{background:#f5f6ff}.npc-hb .lb{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:600}.npc-hb .lb small{display:block;color:#94a3b8;font-weight:500}
.npc-hb .tr{height:10px;border-radius:6px;background:#f1f5f9;overflow:hidden}.npc-hb .tr span{display:block;height:100%;border-radius:6px}
.npc-hb .v{font-variant-numeric:tabular-nums;font-weight:700;white-space:nowrap}
.npc-dn{display:flex;align-items:center;gap:16px;flex-wrap:wrap}.npc-dn svg{width:150px;height:150px;flex:0 0 150px}
.npc-dn ul{list-style:none;margin:0;padding:0;flex:1;min-width:160px;font-size:12.5px}.npc-dn li{display:flex;align-items:center;gap:8px;padding:3px 0;cursor:pointer}
.npc-dn li i{width:10px;height:10px;border-radius:3px}.npc-dn li span{flex:1}.npc-dn li b{font-variant-numeric:tabular-nums}
.dark .npc .grid{stroke:#232842}.dark .npc-hb .tr{background:#232842}.dark .npc-hb .r:hover{background:#171b33}
</style>
<script>
window.NPC = (function () {
  var palette = ['#4f46e5', '#f59e0b', '#10b981', '#ef4444', '#06b6d4', '#8b5cf6', '#ec4899', '#84cc16', '#64748b', '#0ea5e9'];
  var NS = 'http://www.w3.org/2000/svg', tip;
  function short(n) { var a = Math.abs(n), s = n < 0 ? '-' : ''; if (a >= 1e9) return s + (a / 1e9).toFixed(1).replace(/\.0$/, '') + 'bn'; if (a >= 1e6) return s + (a / 1e6).toFixed(1).replace(/\.0$/, '') + 'm'; if (a >= 1e3) return s + (a / 1e3).toFixed(1).replace(/\.0$/, '') + 'k'; return s + Math.round(a); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]; }); }
  function showTip(e, html) { if (!tip) { tip = document.createElement('div'); tip.className = 'npc-tip'; document.body.appendChild(tip); } tip.innerHTML = html; tip.style.display = 'block'; var x = e.clientX + 14, y = e.clientY + 14; if (x + 290 > innerWidth) x = e.clientX - 290; tip.style.left = x + 'px'; tip.style.top = y + 'px'; }
  function hideTip() { if (tip) tip.style.display = 'none'; }
  function niceMax(v) { if (v <= 0) return 1; var p = Math.pow(10, Math.floor(Math.log10(v))), m = v / p; return (m <= 1 ? 1 : m <= 2 ? 2 : m <= 2.5 ? 2.5 : m <= 5 ? 5 : 10) * p; }
  function onResize(el, draw) { draw(); if (window.ResizeObserver) { var w = el.clientWidth; new ResizeObserver(function () { if (Math.abs(el.clientWidth - w) > 20) { w = el.clientWidth; draw(); } }).observe(el); } }

  // Grouped bars and lines over the same labels; legend items switch a series on and off.
  function combo(el, o) {
    var off = {}, fmt = o.fmt || short;
    el.classList.add('npc');
    function draw() {
      var W = Math.max(el.clientWidth, 320), H = o.height || 260, L = 54, R = 12, T = 12, B = 30, n = o.labels.length;
      var bars = (o.bars || []).filter(function (s) { return !off[s.name]; }), lines = (o.lines || []).filter(function (s) { return !off[s.name]; });
      var all = []; bars.concat(lines).forEach(function (s) { all = all.concat(s.values); });
      var max = niceMax(Math.max.apply(null, all.concat([0]))), min = Math.min.apply(null, all.concat([0])); min = min < 0 ? -niceMax(-min) : 0;
      var y = function (v) { return T + (H - T - B) * (1 - (v - min) / (max - min || 1)); }, step = (W - L - R) / n;
      var h = '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img">';
      for (var g = 0; g <= 4; g++) { var gv = min + (max - min) * g / 4; h += '<line class="grid" x1="' + L + '" x2="' + (W - R) + '" y1="' + y(gv) + '" y2="' + y(gv) + '"/><text class="ax" x="' + (L - 8) + '" y="' + (y(gv) + 4) + '" text-anchor="end">' + esc(short(gv)) + '</text>'; }
      var bw = Math.max(Math.min(step * 0.72 / Math.max(bars.length, 1), 26), 3);
      o.labels.forEach(function (lab, i) {
        var x0 = L + step * i + (step - bw * bars.length) / 2;
        bars.forEach(function (s, k) { var v = s.values[i] || 0, y1 = y(Math.max(v, 0)), y2 = y(Math.min(v, 0)); h += '<rect class="bar" data-i="' + i + '" x="' + (x0 + k * bw) + '" y="' + y1 + '" width="' + (bw - 2) + '" height="' + Math.max(y2 - y1, v ? 1 : 0) + '" rx="3" fill="' + s.color + '"/>'; });
        if (n <= 14 || i % Math.ceil(n / 12) === 0) h += '<text class="ax" x="' + (L + step * i + step / 2) + '" y="' + (H - 10) + '" text-anchor="middle">' + esc(lab) + '</text>';
      });
      lines.forEach(function (s) {
        var pts = s.values.map(function (v, i) { return (L + step * i + step / 2) + ',' + y(v || 0); });
        h += '<polyline points="' + pts.join(' ') + '" fill="none" stroke="' + s.color + '" stroke-width="2.5" stroke-linejoin="round"/>';
        s.values.forEach(function (v, i) { h += '<circle cx="' + (L + step * i + step / 2) + '" cy="' + y(v || 0) + '" r="3.5" fill="#fff" stroke="' + s.color + '" stroke-width="2"/>'; });
      });
      h += '<rect class="hit" x="' + L + '" y="' + T + '" width="' + (W - L - R) + '" height="' + (H - T - B) + '" fill="transparent"/></svg>';
      var legend = '<div class="npc-legend">' + (o.bars || []).concat(o.lines || []).map(function (s) { return '<button type="button" data-s="' + esc(s.name) + '" class="' + (off[s.name] ? 'off' : '') + '"><i style="background:' + s.color + '"></i>' + esc(s.name) + '</button>'; }).join('') + '</div>';
      el.innerHTML = legend + h;
      var hit = el.querySelector('.hit');
      hit.addEventListener('mousemove', function (e) {
        var r = hit.getBoundingClientRect(), i = Math.min(n - 1, Math.max(0, Math.floor((e.clientX - r.left) / r.width * n)));
        showTip(e, '<b>' + esc(o.labels[i]) + '</b>' + bars.concat(lines).map(function (s) { return '<div><i style="background:' + s.color + '"></i>' + esc(s.name) + ': ' + esc(fmt(s.values[i] || 0)) + '</div>'; }).join('') + (o.onClick ? '<div style="opacity:.7;margin-top:3px">Click to open this month</div>' : ''));
      });
      hit.addEventListener('mouseleave', hideTip);
      if (o.onClick) { hit.style.cursor = 'pointer'; hit.addEventListener('click', function (e) { var r = hit.getBoundingClientRect(); hideTip(); o.onClick(Math.min(n - 1, Math.floor((e.clientX - r.left) / r.width * n))); }); }
      el.querySelectorAll('[data-s]').forEach(function (b) { b.addEventListener('click', function () { off[b.dataset.s] = !off[b.dataset.s]; draw(); }); });
    }
    onResize(el, draw);
  }

  function donut(el, o) {
    var items = o.items.filter(function (x) { return x.value > 0; }), total = items.reduce(function (a, x) { return a + x.value; }, 0), fmt = o.fmt || short;
    if (!total) { el.innerHTML = '<div class="npa-empty" style="padding:18px"><b>' + esc(o.empty || 'Nothing to show') + '</b></div>'; return; }
    var a0 = -Math.PI / 2, h = '<svg viewBox="0 0 150 150">';
    items.forEach(function (x, i) {
      var c = x.color || palette[i % palette.length], a1 = a0 + x.value / total * Math.PI * 2, large = a1 - a0 > Math.PI ? 1 : 0;
      if (items.length === 1) h += '<circle cx="75" cy="75" r="56" fill="none" stroke="' + c + '" stroke-width="24" data-i="' + i + '"/>';
      else h += '<path data-i="' + i + '" d="M ' + (75 + 56 * Math.cos(a0)) + ' ' + (75 + 56 * Math.sin(a0)) + ' A 56 56 0 ' + large + ' 1 ' + (75 + 56 * Math.cos(a1)) + ' ' + (75 + 56 * Math.sin(a1)) + '" fill="none" stroke="' + c + '" stroke-width="24" style="cursor:pointer"/>';
      a0 = a1;
    });
    h += '<text x="75" y="72" text-anchor="middle" style="font:800 15px Plus Jakarta Sans,sans-serif;fill:currentColor">' + esc(o.center != null ? o.center : short(total)) + '</text><text x="75" y="90" text-anchor="middle" class="ax" style="font:11px Inter,sans-serif;fill:#94a3b8">' + esc(o.centerLabel || 'total') + '</text></svg>';
    h += '<ul>' + items.map(function (x, i) { return '<li data-i="' + i + '"><i style="background:' + (x.color || palette[i % palette.length]) + '"></i><span>' + esc(x.label) + '</span><b>' + esc(fmt(x.value)) + '</b><small style="color:#94a3b8;width:38px;text-align:right">' + Math.round(x.value / total * 100) + '%</small></li>'; }).join('') + '</ul>';
    el.className = 'npc-dn'; el.innerHTML = h;
    el.querySelectorAll('[data-i]').forEach(function (p) {
      var x = items[+p.dataset.i];
      p.addEventListener('mousemove', function (e) { showTip(e, '<b>' + esc(x.label) + '</b><div>' + esc(fmt(x.value)) + ' · ' + Math.round(x.value / total * 100) + '%</div>'); });
      p.addEventListener('mouseleave', hideTip);
      if (o.onClick) p.addEventListener('click', function () { hideTip(); o.onClick(o.items.indexOf(x)); });
    });
  }

  function hbars(el, o) {
    var items = o.items, fmt = o.fmt || short, max = Math.max.apply(null, items.map(function (x) { return Math.abs(x.value); }).concat([0]));
    if (!items.length) { el.innerHTML = '<div class="npa-empty" style="padding:18px"><b>' + esc(o.empty || 'Nothing to show') + '</b></div>'; return; }
    el.className = 'npc-hb';
    el.innerHTML = items.map(function (x, i) { return '<div class="r" data-i="' + i + '"><div class="lb" title="' + esc(x.label) + '">' + esc(x.label) + (x.sub ? '<small>' + esc(x.sub) + '</small>' : '') + '</div><div class="tr"><span style="width:' + (max ? Math.max(Math.abs(x.value) / max * 100, 1.5) : 0) + '%;background:' + (x.color || o.color || palette[0]) + '"></span></div><div class="v">' + esc(fmt(x.value)) + '</div></div>'; }).join('');
    if (o.onClick) el.querySelectorAll('[data-i]').forEach(function (r) { r.addEventListener('click', function () { o.onClick(+r.dataset.i); }); });
  }

  function spark(el, values, color) {
    var W = 120, H = 34, max = Math.max.apply(null, values.concat([0])), min = Math.min.apply(null, values.concat([0])), n = values.length;
    if (n < 2) { el.innerHTML = ''; return; }
    var pts = values.map(function (v, i) { return (i * W / (n - 1)).toFixed(1) + ',' + (H - 3 - (v - min) / ((max - min) || 1) * (H - 6)).toFixed(1); });
    el.innerHTML = '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" style="width:100%;height:34px"><polygon points="0,' + H + ' ' + pts.join(' ') + ' ' + W + ',' + H + '" fill="' + (color || palette[0]) + '" opacity=".12"/><polyline points="' + pts.join(' ') + '" fill="none" stroke="' + (color || palette[0]) + '" stroke-width="2"/></svg>';
  }
  return {combo: combo, donut: donut, hbars: hbars, spark: spark, palette: palette, short: short};
}());
</script>
    <?php
}

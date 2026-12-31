<?php

declare(strict_types=1);

// Reports & Analytics: Sales & Purchase Analysis (v13). One data set of document lines (ana.dataset) is pivoted in the
// browser: rows x columns x measure, top N, heat map, % of total, chart, drill-down to the documents, CSV, saved views.

require_once __DIR__ . '/ana_lib.php';
require_once __DIR__ . '/ana_ui.php';

if (acc_page_start($pdo, 'analysis')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('analysis', 'Sales &amp; purchase <em>analysis</em>', 'Slice sales and purchases any way.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $canPurch = acc_allowed($pdo, 'reports.purchases.view') || acc_allowed($pdo, 'procurement.invoices.view');
    $canExport = acc_allowed($pdo, 'finance.reports.export');
    ana_assets();
    acc_hero('analysis', 'Sales &amp; purchase <em>analysis</em>',
        'Choose what goes down the side, what goes across and what to measure: sales by customer and month, items by margin, categories by quarter, purchases by supplier. Click any figure to see the documents behind it.',
        $company, [], '');
    ?>
<style>
  .an-ctl{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;align-items:end}
  .an-ctl label{display:block;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#64748b;margin-bottom:4px}
  .an-ctl select,.an-ctl input{width:100%;height:36px;padding:0 8px;border:1px solid #e2e8f0;border-radius:10px;background:#fff}
  .an-views{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}.an-views button{padding:5px 11px;border-radius:999px;border:1px solid #e2e8f0;background:#fff;font:600 12px Inter,sans-serif;cursor:pointer}
  .an-views button.on{background:#4338ca;color:#fff;border-color:#4338ca}
  .an-wrap{max-height:62vh;overflow:auto;border-radius:12px;border:1px solid #eef0f6}
  .an-t{border-collapse:separate;border-spacing:0;width:100%;font-size:12.5px}
  .an-t th,.an-t td{padding:7px 10px;border-bottom:1px solid #f1f5f9;white-space:nowrap}
  .an-t thead th{position:sticky;top:0;z-index:2;background:#0d0f24;color:#fff;font-size:11px;letter-spacing:.05em;text-transform:uppercase;cursor:pointer}
  .an-t tbody th{position:sticky;left:0;z-index:1;background:#fff;text-align:left;font-weight:600;max-width:280px;overflow:hidden;text-overflow:ellipsis}
  .an-t td{text-align:right;font-variant-numeric:tabular-nums;cursor:pointer}.an-t td:hover{outline:2px solid #818cf8;outline-offset:-2px}
  .an-t .tot{font-weight:800;background:#f5f6ff}.an-t tfoot td,.an-t tfoot th{position:sticky;bottom:0;background:#eef0ff;font-weight:800}
  .an-t td.neg{color:#b91c1c}
  .dark .an-ctl select,.dark .an-ctl input,.dark .an-views button{background:#171b33;border-color:#232842;color:inherit}.dark .an-t tbody th{background:#12162b}.dark .an-t .tot,.dark .an-t tfoot td,.dark .an-t tfoot th{background:#1e2250}
</style>

<section class="npa-card" style="margin-top:20px">
  <div class="an-ctl">
    <div><label>Data</label><select id="anSrc"><option value="sales">Sales (invoices &amp; credit notes)</option><?php if ($canPurch) : ?><option value="purchases">Purchases (supplier bills)</option><?php endif; ?></select></div>
    <div><label>From</label><input type="date" id="anFrom"></div>
    <div><label>To</label><input type="date" id="anTo"></div>
    <div><label>Down the side</label><select id="anRows"></select></div>
    <div><label>Across</label><select id="anCols"></select></div>
    <div><label>Measure</label><select id="anMeasure"></select></div>
    <div><label>Show</label><select id="anTop"><option value="10">Top 10</option><option value="20" selected>Top 20</option><option value="50">Top 50</option><option value="0">All</option></select></div>
    <div><label>Find</label><input type="search" id="anFind" placeholder="Filter rows..."></div>
  </div>
  <div class="an-views" id="anViews"></div>
  <div style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;margin-top:10px;font-size:13px">
    <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" id="anHeat" checked> Heat map</label>
    <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" id="anPct"> % of total</label>
    <span id="anInfo" class="muted"></span><span style="flex:1"></span>
    <?php if ($canExport) : ?><button class="npa-btn ghost sm" type="button" id="anCsv"><i class="fa-solid fa-file-csv"></i> CSV</button><?php endif; ?>
  </div>
</section>

<div class="npa-grid half" style="margin-top:16px;grid-template-columns:2fr 1fr">
  <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2 id="anTitle">Analysis</h2><p>Click a figure for its documents; click a column title to sort.</p></div></div>
    <div class="an-wrap"><table class="an-t" id="anTable"></table></div>
    <div class="npa-empty" id="anEmpty" hidden><i class="fa-solid fa-table-cells"></i><b>No documents in this period</b><span>Choose other dates.</span></div></section>
  <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>Largest</h2><p id="anChartSub"></p></div></div><div id="anChart"></div></section>
</div>

<script>
(function () {
  var sym = <?= json_encode((string) $company['currency_symbol']) ?>, today = <?= json_encode(date('Y-m-d')) ?>, fy = <?= json_encode(acc_fy_start_for($company, date('Y-m-d'))) ?>, key = 'npAn_' + <?= (int) $company['company_id'] ?>;
  var DIMS = {
    sales: {party: 'Customer', item: 'Item / service', cat: 'Category', wh: 'Warehouse', staff: 'Raised by', state: 'State', month: 'Month', quarter: 'Quarter', weekday: 'Day of week', no: 'Document'},
    purchases: {party: 'Supplier', item: 'Description', cat: 'Ledger', staff: 'Raised by', state: 'State', month: 'Month', quarter: 'Quarter', no: 'Document'}
  };
  var MEASURES = {sales: {val: 'Net sales', q: 'Quantity', margin: 'Gross margin', mpct: 'Margin %', cost: 'Cost of goods', docs: 'Documents', avg: 'Average per document'}, purchases: {val: 'Value', q: 'Quantity', docs: 'Bills', avg: 'Average per bill'}};
  var VIEWS = {
    customers: ['Sales by customer by month', 'sales', 'party', 'month', 'val'], items: ['Items by margin', 'sales', 'item', '', 'margin'], categories: ['Category mix by quarter', 'sales', 'cat', 'quarter', 'val'],
    staff: ['Sales by person', 'sales', 'staff', 'month', 'val'], weekday: ['Busy days', 'sales', 'weekday', '', 'docs'], suppliers: ['Purchases by supplier by month', 'purchases', 'party', 'month', 'val']
  };
  var el = function (id) { return document.getElementById(id); }, src = el('anSrc'), rowsSel = el('anRows'), colsSel = el('anCols'), meas = el('anMeasure');
  var data = [], loaded = '', sort = {col: '__auto', dir: -1}, last = null;
  var WD = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  function dimOf(r, d) {
    if (d === 'month') return r.d.slice(0, 7);
    if (d === 'quarter') return r.d.slice(0, 4) + ' Q' + (Math.floor((+r.d.slice(5, 7) - 1) / 3) + 1);
    if (d === 'weekday') return new Date(r.d + 'T00:00:00').getDay() + '';
    return r[d] == null || r[d] === '' ? '—' : String(r[d]);
  }
  function label(d, k) { if (d === 'month') return new Date(k + '-01T00:00:00').toLocaleString('en-GB', {month: 'short', year: 'numeric'}); if (d === 'weekday') return WD[+k]; return k; }
  function fill(sel, map, keep, blank) { sel.innerHTML = (blank ? '<option value="">' + blank + '</option>' : '') + Object.keys(map).map(function (k) { return '<option value="' + k + '">' + map[k] + '</option>'; }).join(''); if (keep !== undefined && (keep === '' ? blank : map[keep])) sel.value = keep; }
  function controls(v) { var s = src.value; fill(rowsSel, DIMS[s], v ? v[2] : rowsSel.value); fill(colsSel, DIMS[s], v ? v[3] : colsSel.value, '(nothing: one column)'); fill(meas, MEASURES[s], v ? v[4] : meas.value); }
  function agg() { return {val: 0, q: 0, cost: 0, docs: {}}; }
  function add(a, r) { a.val += r.val; a.q += r.q; a.cost += r.cost; a.docs[r.v] = 1; }
  function value(a) {
    if (!a) return null;
    var m = meas.value, n = Object.keys(a.docs).length;
    if (m === 'val') return a.val; if (m === 'q') return a.q; if (m === 'cost') return a.cost; if (m === 'margin') return a.val - a.cost;
    if (m === 'mpct') return a.val ? (a.val - a.cost) / a.val * 100 : null; if (m === 'docs') return n; if (m === 'avg') return n ? a.val / n : 0;
  }
  function fmt(v) { if (v === null || v === undefined) return ''; var m = meas.value; if (m === 'mpct') return v.toFixed(1) + '%'; if (m === 'q' || m === 'docs') return Number(Math.round(v * 1000) / 1000).toLocaleString('en-US'); return NPA.money(v, sym); }
  function pivot() {
    var rd = rowsSel.value, cd = colsSel.value, q = el('anFind').value.trim().toLowerCase(), rows = {}, cols = {}, cells = {}, tot = agg(), colTot = {};
    data.forEach(function (r) {
      var rk = dimOf(r, rd), ck = cd ? dimOf(r, cd) : '__all';
      if (q && label(rd, rk).toLowerCase().indexOf(q) < 0) return;
      rows[rk] = rows[rk] || agg(); add(rows[rk], r);
      cols[ck] = 1; colTot[ck] = colTot[ck] || agg(); add(colTot[ck], r);
      var ck2 = rk + '\u0001' + ck; cells[ck2] = cells[ck2] || agg(); add(cells[ck2], r); add(tot, r);
    });
    var colKeys = Object.keys(cols).sort();
    var rowKeys = Object.keys(rows).sort(function (a, b) {
      if (sort.col === '__auto' && (rd === 'month' || rd === 'quarter' || rd === 'weekday')) return a < b ? -1 : 1;
      if (sort.col === '__label') return (label(rd, a) < label(rd, b) ? -1 : 1) * sort.dir;
      var byTot = sort.col === '__tot' || sort.col === '__auto', av = byTot ? value(rows[a]) : value(cells[a + '\u0001' + sort.col]), bv = byTot ? value(rows[b]) : value(cells[b + '\u0001' + sort.col]);
      return ((av || 0) - (bv || 0)) * sort.dir;
    });
    var top = +el('anTop').value, shown = top ? rowKeys.slice(0, top) : rowKeys, rest = top ? rowKeys.slice(top) : [];
    return {rd: rd, cd: cd, rows: rows, cells: cells, tot: tot, colTot: colTot, colKeys: colKeys, rowKeys: shown, rest: rest};
  }
  function render() {
    var p = last = pivot(), heat = el('anHeat').checked, pct = el('anPct').checked && ['val', 'q', 'cost', 'margin', 'docs'].indexOf(meas.value) > -1;
    var grand = value(p.tot) || 0, max = 0;
    p.rowKeys.forEach(function (rk) { p.colKeys.forEach(function (ck) { var v = value(p.cells[rk + '\u0001' + ck]); if (v !== null) max = Math.max(max, Math.abs(v)); }); });
    var show = function (v) { return pct ? (grand ? (v / grand * 100).toFixed(1) + '%' : '') : fmt(v); };
    var multi = p.cd !== '';
    var h = '<thead><tr><th data-sort="__label" style="left:0;z-index:3">' + NPA.esc(DIMS[src.value][p.rd]) + (multi ? ' \\ ' + NPA.esc(DIMS[src.value][p.cd]) : '') + '</th>';
    if (multi) p.colKeys.forEach(function (ck) { h += '<th class="r" data-sort="' + NPA.esc(ck) + '">' + NPA.esc(label(p.cd, ck)) + '</th>'; });
    h += '<th class="r" data-sort="__tot">' + (multi ? 'Total' : NPA.esc(MEASURES[src.value][meas.value])) + '</th></tr></thead><tbody>';
    p.rowKeys.forEach(function (rk) {
      h += '<tr><th title="' + NPA.esc(label(p.rd, rk)) + '">' + NPA.esc(label(p.rd, rk)) + '</th>';
      if (multi) p.colKeys.forEach(function (ck) {
        var v = value(p.cells[rk + '\u0001' + ck]), a = v === null ? 0 : Math.min(Math.abs(v) / (max || 1), 1);
        h += '<td data-r="' + NPA.esc(rk) + '" data-c="' + NPA.esc(ck) + '" class="' + (v < 0 ? 'neg' : '') + '" style="' + (heat && v ? 'background:rgba(79,70,229,' + (0.06 + a * 0.5).toFixed(2) + ')' + (a > 0.6 ? ';color:#fff' : '') : '') + '">' + (v === null ? '' : show(v)) + '</td>';
      });
      var t = value(p.rows[rk]);
      h += '<td class="tot ' + (t < 0 ? 'neg' : '') + '" data-r="' + NPA.esc(rk) + '">' + show(t) + '</td></tr>';
    });
    if (p.rest.length) {
      var other = agg(); p.rest.forEach(function (rk) { var a = p.rows[rk]; other.val += a.val; other.q += a.q; other.cost += a.cost; Object.assign(other.docs, a.docs); });
      h += '<tr><th class="muted">' + p.rest.length + ' more…</th>' + (multi ? p.colKeys.map(function () { return '<td></td>'; }).join('') : '') + '<td class="tot">' + show(value(other)) + '</td></tr>';
    }
    h += '</tbody><tfoot><tr><th>Total</th>' + (multi ? p.colKeys.map(function (ck) { return '<td data-c="' + NPA.esc(ck) + '">' + show(value(p.colTot[ck])) + '</td>'; }).join('') : '') + '<td>' + (pct ? '100%' : fmt(grand)) + '</td></tr></tfoot>';
    el('anTable').innerHTML = h;
    el('anEmpty').hidden = data.length > 0; el('anTable').hidden = !data.length;
    el('anTitle').textContent = MEASURES[src.value][meas.value] + ' by ' + DIMS[src.value][p.rd].toLowerCase() + (multi ? ' and ' + DIMS[src.value][p.cd].toLowerCase() : '');
    el('anTable').querySelectorAll('th[data-sort]').forEach(function (th) { th.addEventListener('click', function () { var c = th.dataset.sort; sort.dir = sort.col === c ? -sort.dir : (c === '__label' ? 1 : -1); sort.col = c; render(); }); });
    var items = p.rowKeys.slice(0, 10).map(function (rk) { return {label: label(p.rd, rk), value: value(p.rows[rk]) || 0}; });
    el('anChartSub').textContent = MEASURES[src.value][meas.value] + ' by ' + DIMS[src.value][p.rd].toLowerCase();
    NPC.hbars(el('anChart'), {items: items, fmt: fmt, color: meas.value === 'margin' || meas.value === 'mpct' ? '#10b981' : '#4f46e5', onClick: function (i) { drill(p.rowKeys[i], null); }});
    save();
  }
  function drill(rk, ck) {
    var p = last, list = data.filter(function (r) { return (rk === null || dimOf(r, p.rd) === rk) && (ck === null || !p.cd || dimOf(r, p.cd) === ck); });
    var title = [rk !== null ? label(p.rd, rk) : '', ck !== null && p.cd ? label(p.cd, ck) : ''].filter(Boolean).join(' · ') || 'All';
    var h = '<div class="npa-table-wrap" style="max-height:60vh;overflow:auto"><table class="npa-table"><thead><tr><th>Date</th><th>Document</th><th>' + (src.value === 'sales' ? 'Customer' : 'Supplier') + '</th><th>Line</th><th class="r">Qty</th><th class="r">Value</th>' + (src.value === 'sales' ? '<th class="r">Margin</th>' : '') + '</tr></thead><tbody>', s = 0, mg = 0;
    list.slice(0, 500).forEach(function (r) { s += r.val; mg += r.val - r.cost; h += '<tr><td class="num">' + NPA.date(r.d) + '</td><td><a href="#" data-v="' + r.v + '"><span class="npa-code">' + NPA.esc(r.no) + '</span></a></td><td>' + NPA.esc(r.party) + '</td><td>' + NPA.esc(r.item) + '</td><td class="r num">' + Number(r.q).toLocaleString('en-US', {maximumFractionDigits: 3}) + '</td><td class="r num' + (r.val < 0 ? '" style="color:#b91c1c' : '') + '">' + NPA.money(r.val, sym) + '</td>' + (src.value === 'sales' ? '<td class="r num">' + (r.cost ? NPA.money(r.val - r.cost, sym) : '<span class="muted">—</span>') + '</td>' : '') + '</tr>'; });
    h += '</tbody><tfoot><tr><td colspan="5">' + list.length + ' line' + (list.length === 1 ? '' : 's') + (list.length > 500 ? ' (first 500 shown)' : '') + '</td><td class="r num">' + NPA.money(s, sym) + '</td>' + (src.value === 'sales' ? '<td class="r num">' + NPA.money(mg, sym) + '</td>' : '') + '</tr></tfoot></table></div>';
    var d = NPA.openDialog('Analysis', title, MEASURES[src.value][meas.value], h);
    d.querySelectorAll('[data-v]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); d.close(); NPA.view(a.dataset.v); }); });
  }
  el('anTable').addEventListener('click', function (e) { var td = e.target.closest('td[data-r], td[data-c]'); if (td && td.textContent.trim()) drill(td.dataset.r !== undefined ? td.dataset.r : null, td.dataset.c !== undefined ? td.dataset.c : null); });
  function load() {
    var k = src.value + '|' + el('anFrom').value + '|' + el('anTo').value;
    if (k === loaded) return render();
    el('anInfo').innerHTML = '<i class="fa-solid fa-circle-notch fa-spin"></i> Loading…';
    NPA.post('ana.dataset', {source: src.value, from: el('anFrom').value, to: el('anTo').value}).then(function (res) {
      if (res.status !== 'success') { el('anInfo').textContent = ''; return NPA.alert('error', 'Not available', res.message); }
      data = res.rows; loaded = k;
      el('anInfo').textContent = data.length + ' line' + (data.length === 1 ? '' : 's') + (res.capped ? ' (first 20,000: shorten the period)' : '');
      render();
    });
  }
  function save() { try { localStorage.setItem(key, JSON.stringify({s: src.value, f: el('anFrom').value, t: el('anTo').value, r: rowsSel.value, c: colsSel.value, m: meas.value})); } catch (e) {} }
  function applyView(k) {
    var v = VIEWS[k]; if (!v) return;
    src.value = v[1]; controls(v); sort = {col: '__auto', dir: -1};
    document.querySelectorAll('#anViews button').forEach(function (b) { b.classList.toggle('on', b.dataset.v === k); });
    load();
  }
  el('anViews').innerHTML = Object.keys(VIEWS).filter(function (k) { return VIEWS[k][1] === 'sales' || src.querySelector('option[value=purchases]'); }).map(function (k) { return '<button type="button" data-v="' + k + '">' + VIEWS[k][0] + '</button>'; }).join('');
  el('anViews').querySelectorAll('button').forEach(function (b) { b.addEventListener('click', function () { applyView(b.dataset.v); }); });
  src.addEventListener('change', function () { controls(); sort = {col: '__auto', dir: -1}; load(); });
  [el('anFrom'), el('anTo')].forEach(function (x) { x.addEventListener('change', load); });
  [rowsSel, colsSel, meas, el('anTop'), el('anHeat'), el('anPct')].forEach(function (x) { x.addEventListener('change', function () { document.querySelectorAll('#anViews button').forEach(function (b) { b.classList.remove('on'); }); sort = {col: '__auto', dir: -1}; render(); }); });
  el('anFind').addEventListener('input', render);
  var csv = el('anCsv');
  if (csv) csv.addEventListener('click', function () {
    var p = last, multi = p.cd !== '', head = [DIMS[src.value][p.rd]].concat(multi ? p.colKeys.map(function (c) { return label(p.cd, c); }) : []).concat(['Total']);
    var out = [head].concat(p.rowKeys.map(function (rk) { return [label(p.rd, rk)].concat(multi ? p.colKeys.map(function (ck) { var v = value(p.cells[rk + '\u0001' + ck]); return v === null ? '' : Math.round(v * 100) / 100; }) : []).concat([Math.round((value(p.rows[rk]) || 0) * 100) / 100]); }));
    var blob = new Blob(['﻿' + out.map(function (r) { return r.map(function (c) { c = String(c); return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(','); }).join('\r\n')], {type: 'text/csv'});
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'analysis-' + src.value + '-' + el('anFrom').value + '-' + el('anTo').value + '.csv'; a.click();
  });
  // Start: a view asked for in the link, else the last one used, else sales by customer by month this financial year.
  var want = new URLSearchParams(location.search).get('view') || <?= json_encode((string) ($_GET['view'] ?? '')) ?>, saved = null;
  try { saved = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) {}
  el('anFrom').value = saved && saved.f ? saved.f : fy; el('anTo').value = saved && saved.t ? saved.t : today;
  if (want && VIEWS[want]) { el('anFrom').value = fy; el('anTo').value = today; applyView(want); }
  else if (saved) { src.value = saved.s === 'purchases' && src.querySelector('option[value=purchases]') ? 'purchases' : 'sales'; controls([0, 0, saved.r, saved.c, saved.m]); load(); }
  else applyView('customers');
}());
</script>
    <?php
    acc_end();
}

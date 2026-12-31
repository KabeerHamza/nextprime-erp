<?php

declare(strict_types=1);

/*
 * Reports page shared by every menu category (2026-10-17). Server side only checks access and lists the reports;
 * everything else runs in the browser: choose a report, quick periods (this month, last month, this quarter, this
 * financial year), filters that re-run the report as they change, sortable columns, search, totals, a bar chart of the
 * top entries, click-through to vouchers, CSV and print (export needs finance.reports.export).
 */

require_once __DIR__ . '/rpt_lib.php';

function rpt_page(PDO $pdo, string $cat): void
{
    [$catName, $path, $perm, $step] = RPT_CATEGORIES[$cat];
    if (!acc_page_start($pdo, $step)) {
        return;
    }
    $company = acc_company($pdo);
    if (!$company && $cat !== 'admin') {
        acc_hero($step, 'Re<em>ports</em>', 'Reports for ' . $catName . '.', null);
        acc_need_company();
        acc_end();
        return;
    }
    $defs = rpt_definitions($cat);
    $opts = $company ? rpt_filter_options($pdo, (int) $company['company_id']) : [];
    $today = date('Y-m-d');
    $fy = $company ? acc_fy_start_for($company, $today) : date('Y-01-01');
    $canExport = acc_allowed($pdo, 'finance.reports.export');
    $first = (string) ($_GET['r'] ?? '');
    if (!isset($defs[$first])) $first = (string) array_key_first($defs);

    acc_hero($step, 'Re<em>ports</em>', count($defs) . ' reports for ' . $catName . '. Pick one; change the dates or filters and it updates straight away. Click a column to sort it.', $company,
        [['icon' => 'fa-chart-simple', 'label' => 'Reports here', 'value' => (string) count($defs), 'note' => $catName], ['icon' => 'fa-calendar', 'label' => 'Financial year from', 'value' => acc_date($fy)]]);
    ?>
<style>
  .rp-wrap{display:grid;grid-template-columns:260px minmax(0,1fr);gap:18px;margin-top:20px;align-items:start}
  .rp-list{display:grid;gap:6px;position:sticky;top:12px}
  .rp-list button{display:flex;gap:10px;align-items:flex-start;width:100%;padding:11px 13px;border:1px solid var(--line);border-radius:14px;background:var(--card);text-align:left;cursor:pointer;font:inherit;color:inherit}
  .rp-list button i{margin-top:3px;color:var(--indigo);width:16px}
  .rp-list button b{display:block;font-size:13.5px}.rp-list button small{display:block;color:var(--muted);font-size:11.5px;line-height:1.4}
  .rp-list button.on{border-color:var(--indigo);box-shadow:0 0 0 3px rgba(91,87,242,.12)}
  .rp-filters{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:12px 22px;border-bottom:1px solid var(--line);background:var(--soft)}
  .rp-filters input,.rp-filters select{height:36px!important;width:auto!important;font-size:13px!important;min-width:0}
  .rp-chip{padding:6px 11px;border:1px solid var(--line);border-radius:999px;background:var(--card);color:var(--muted);font:600 12px inherit;font-family:inherit;cursor:pointer}
  .rp-chip.on{background:var(--indigo);border-color:var(--indigo);color:#fff}
  .rp-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;padding:14px 22px 0}
  .rp-kpis div{padding:12px 14px;border-radius:14px;background:var(--soft)}.rp-kpis small{display:block;color:var(--muted);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em}.rp-kpis b{font-family:var(--display);font-size:19px}
  .rp-chart{padding:14px 22px 0}
  .rp-bar{display:grid;grid-template-columns:minmax(120px,220px) 1fr auto;gap:10px;align-items:center;margin-bottom:6px;font-size:12.5px}
  .rp-bar span:first-child{overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
  .rp-bar i{display:block;height:12px;border-radius:6px;background:linear-gradient(90deg,#5b57f2,#a06bff);min-width:2px}
  .rp-bar i.neg{background:linear-gradient(90deg,#f87171,#dc2626)}
  .rp-table th{cursor:pointer;user-select:none}.rp-table th.s-asc:after{content:" ▲";font-size:9px}.rp-table th.s-desc:after{content:" ▼";font-size:9px}
  .rp-table tr.b1 td{font-weight:700;background:#fafbff}.rp-table tr.b2 td{font-weight:800;border-top:2px solid var(--line)}.rp-table tr.b3 td{font-weight:800;background:#eef0ff;color:#312e81}
  .rp-meta{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;padding:10px 22px;color:var(--muted);font-size:12.5px}
  @media(max-width:1000px){.rp-wrap{grid-template-columns:minmax(0,1fr)}.rp-list{position:static;grid-template-columns:repeat(auto-fill,minmax(220px,1fr))}}
  @media print{.rp-list,.rp-filters,.npa-hero,.rp-tools{display:none!important}.rp-wrap{display:block}}
</style>
<div class="rp-wrap">
  <nav class="rp-list" id="rpList">
    <?php foreach ($defs as $k => [$t, $ic, $help]) : ?><button type="button" data-r="<?= e($k) ?>"><i class="fa-solid <?= e($ic) ?>"></i><span><b><?= e($t) ?></b><small><?= e($help) ?></small></span></button><?php endforeach; ?>
  </nav>
  <section class="npa-card" id="rpCard">
    <div class="npa-card-h"><div><h2 id="rpTitle"></h2><p id="rpHelp"></p></div>
      <div class="npa-toolbar rp-tools"><input type="search" id="rpSearch" placeholder="Search the results...">
        <?php if ($canExport) : ?><button class="npa-btn ghost sm" type="button" id="rpCsv"><i class="fa-solid fa-file-csv"></i> CSV</button><button class="npa-btn ghost sm" type="button" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button><?php endif; ?></div></div>
    <div class="rp-filters" id="rpFilters">
      <span data-f="period"><button type="button" class="rp-chip" data-preset="month">This month</button> <button type="button" class="rp-chip" data-preset="last">Last month</button> <button type="button" class="rp-chip" data-preset="quarter">This quarter</button> <button type="button" class="rp-chip" data-preset="fy">This financial year</button>
        <input type="date" id="rpFrom" value="<?= e($fy) ?>"> to <input type="date" id="rpTo" value="<?= e($today) ?>"></span>
      <span data-f="as_at">As at <input type="date" id="rpAsAt" value="<?= e($today) ?>"></span>
      <?php foreach (['customer' => 'All customers', 'supplier' => 'All suppliers', 'item' => 'Choose an item', 'warehouse' => 'All warehouses', 'account' => 'Choose a ledger', 'entity' => 'Everything'] as $f => $all) : ?>
        <span data-f="<?= $f ?>"><select id="rp_<?= $f ?>"><option value=""><?= e($all) ?></option><?php foreach ($opts[$f] ?? [] as [$v, $l]) : ?><option value="<?= e((string) $v) ?>"><?= e((string) $l) ?></option><?php endforeach; ?></select></span>
      <?php endforeach; ?>
      <span data-f="days">Idle for <input id="rpDays" type="number" min="7" max="720" value="90" style="width:80px!important"> days</span>
    </div>
    <div id="rpKpis" class="rp-kpis"></div>
    <div id="rpChart" class="rp-chart"></div>
    <div class="npa-table-wrap"><table class="npa-table rp-table" id="rpTable"></table></div>
    <div class="rp-meta"><span id="rpNote"></span><span id="rpCount"></span></div>
  </section>
</div>
<script>
(function () {
  var cat = <?= json_encode($cat) ?>, defs = <?= json_encode(array_map(static fn ($d) => ['t' => $d[0], 'h' => $d[2], 'f' => $d[3]], $defs)) ?>;
  var fyStart = <?= json_encode($fy) ?>, sym = '₦', current = null, data = null, sortKey = null, sortDir = 1, timer = null;
  var $ = function (id) { return document.getElementById(id); };
  function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function preset(p) {
    var t = new Date(), f, e = t;
    if (p === 'month') f = new Date(t.getFullYear(), t.getMonth(), 1);
    if (p === 'last') { f = new Date(t.getFullYear(), t.getMonth() - 1, 1); e = new Date(t.getFullYear(), t.getMonth(), 0); }
    if (p === 'quarter') f = new Date(t.getFullYear(), Math.floor(t.getMonth() / 3) * 3, 1);
    if (p === 'fy') f = new Date(fyStart + 'T00:00:00');
    $('rpFrom').value = iso(f); $('rpTo').value = iso(e);
    document.querySelectorAll('[data-preset]').forEach(function (b) { b.classList.toggle('on', b.dataset.preset === p); });
    run();
  }
  function fmt(v, t) {
    if (v === null || v === undefined || v === '') return '';
    if (t === 'money') return NPA.money(v, sym);
    if (t === 'drcr') return NPA.drcr(v, sym);
    if (t === 'qty') return Number(v).toLocaleString('en-US', {maximumFractionDigits: 3});
    if (t === 'int') return Number(v).toLocaleString('en-US');
    if (t === 'pct') return Number(v).toFixed(1) + '%';
    if (t === 'date') return NPA.date(v);
    if (t === 'code') return '<span class="npa-code">' + NPA.esc(v) + '</span>';
    return NPA.esc(v);
  }
  function pick(key) {
    current = key; var d = defs[key];
    document.querySelectorAll('#rpList button').forEach(function (b) { b.classList.toggle('on', b.dataset.r === key); });
    $('rpTitle').textContent = d.t; $('rpHelp').textContent = d.h;
    document.querySelectorAll('#rpFilters [data-f]').forEach(function (s) { s.hidden = d.f.indexOf(s.dataset.f) < 0; });
    $('rpFilters').hidden = !d.f.length;
    sortKey = null; $('rpSearch').value = '';
    try { localStorage.setItem('npRpt_' + cat, key); } catch (e) {}
    run();
  }
  function run() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var p = {cat: cat, report: current, from: $('rpFrom').value, to: $('rpTo').value, as_at: $('rpAsAt').value, days: $('rpDays').value};
      ['customer', 'supplier', 'item', 'warehouse', 'account', 'entity'].forEach(function (f) { p[f] = $('rp_' + f).value; });
      $('rpTable').style.opacity = '.5';
      NPA.post('rpt.run', p).then(function (res) {
        $('rpTable').style.opacity = '';
        if (res.status !== 'success') { $('rpTable').innerHTML = '<tbody><tr><td><div class="npa-note bad"><i class="fa-solid fa-triangle-exclamation"></i><span>' + NPA.esc(res.message) + '</span></div></td></tr></tbody>'; $('rpChart').innerHTML = $('rpKpis').innerHTML = ''; return; }
        sym = res.symbol || '₦'; data = res.report; render();
      });
    }, 150);
  }
  function rows() {
    if (!data || !data.rows) return [];
    var q = $('rpSearch').value.trim().toLowerCase(), list = data.rows.filter(function (r) { return !q || Object.keys(r).some(function (k) { return k[0] !== '_' && String(r[k] == null ? '' : r[k]).toLowerCase().indexOf(q) > -1; }); });
    if (sortKey && !data.nosort) list = list.slice().sort(function (a, b) { var x = a[sortKey], y = b[sortKey]; if (x === y) return 0; if (x === null || x === undefined) return 1; if (y === null || y === undefined) return -1; return (typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y))) * sortDir; });
    return list;
  }
  function render() {
    var t = $('rpTable');
    if (data.need) { t.innerHTML = '<tbody><tr><td><div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>' + NPA.esc(data.need) + '</span></div></td></tr></tbody>'; $('rpChart').innerHTML = $('rpKpis').innerHTML = $('rpNote').textContent = $('rpCount').textContent = ''; return; }
    if (data.title) $('rpTitle').textContent = defs[current].t + ' · ' + data.title;
    var list = rows(), cols = data.cols, h = '<thead><tr>';
    cols.forEach(function (c) { var right = ['money', 'qty', 'int', 'pct', 'drcr'].indexOf(c.t) > -1; h += '<th class="' + (right ? 'r ' : '') + (sortKey === c.k ? (sortDir > 0 ? 's-asc' : 's-desc') : '') + '" data-k="' + c.k + '">' + NPA.esc(c.l) + '</th>'; });
    h += '</tr></thead><tbody>';
    if (!list.length) h += '<tr><td colspan="' + cols.length + '"><div class="npa-empty" style="padding:30px"><i class="fa-solid fa-magnifying-glass"></i><b>Nothing to show</b><span>Try other dates or filters.</span></div></td></tr>';
    list.forEach(function (r) {
      h += '<tr class="' + (r._b ? 'b' + r._b : '') + '">';
      cols.forEach(function (c) { var right = ['money', 'qty', 'int', 'pct', 'drcr'].indexOf(c.t) > -1, v = fmt(r[c.k], c.t); if (c.t === 'code' && r._v && v) v = '<a href="#" data-v="' + r._v + '">' + v + '</a>'; h += '<td class="' + (right ? 'r num' : '') + '"' + (c.k === 'line' && /^ {4}/.test(r[c.k] || '') ? ' style="padding-left:34px"' : '') + '>' + v + '</td>'; });
      h += '</tr>';
    });
    h += '</tbody>';
    if (data.sum && list.length) {
      h += '<tfoot><tr>';
      cols.forEach(function (c, i) { var s = data.sum.indexOf(c.k) > -1 ? list.reduce(function (a, r) { return a + Number(r[c.k] || 0); }, 0) : null; h += '<td class="' + (s !== null ? 'r num' : '') + '">' + (i === 0 ? 'Total' : (s !== null ? fmt(Math.round(s * 100) / 100, c.t) : '')) + '</td>'; });
      h += '</tr></tfoot>';
    }
    t.innerHTML = h;
    t.querySelectorAll('th[data-k]').forEach(function (th) { th.addEventListener('click', function () { if (data.nosort) return; if (sortKey === th.dataset.k) sortDir = -sortDir; else { sortKey = th.dataset.k; sortDir = -1; } render(); }); });
    t.querySelectorAll('[data-v]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.view(a.dataset.v); }); });
    $('rpKpis').innerHTML = (data.kpi || []).map(function (k) { return '<div><small>' + NPA.esc(k[0]) + '</small><b class="num">' + NPA.money(k[1], sym) + '</b></div>'; }).join('');
    // Bar chart of the top 12 (by the report's chosen column).
    var bars = [];
    if (data.chart) { var lk = data.chart[0], vk = data.chart[1]; bars = list.filter(function (r) { return (data.chart[2] !== 'bold' || r._b === 1) && r[vk] !== null && r[vk] !== undefined && !isNaN(r[vk]); }).map(function (r) { return [String(r[lk] || '').trim(), Number(r[vk])]; }); }
    if (data.chartData) bars = data.chartData.map(function (x) { return [x[0], Number(x[1])]; });
    if (!data.chart || data.chart[0] !== 'date') bars.sort(function (a, b) { return Math.abs(b[1]) - Math.abs(a[1]); });
    bars = bars.slice(0, 12);
    var max = bars.reduce(function (m, b) { return Math.max(m, Math.abs(b[1])); }, 0);
    var money = data.chart && cols.some(function (c) { return c.k === data.chart[1] && c.t === 'money'; });
    $('rpChart').innerHTML = bars.length > 1 && max > 0 ? bars.map(function (b) { return '<div class="rp-bar"><span title="' + NPA.esc(b[0]) + '">' + NPA.esc(b[0] && b[0].match(/^\d{4}-\d\d-\d\d$/) ? NPA.date(b[0]) : b[0]) + '</span><i class="' + (b[1] < 0 ? 'neg' : '') + '" style="width:' + (Math.abs(b[1]) / max * 100) + '%"></i><span class="num">' + (money ? NPA.money(b[1], sym) : Number(b[1]).toLocaleString('en-US', {maximumFractionDigits: 1})) + '</span></div>'; }).join('') : '';
    $('rpNote').textContent = data.note || '';
    $('rpCount').textContent = list.length + ' row' + (list.length === 1 ? '' : 's') + (list.length !== data.rows.length ? ' of ' + data.rows.length : '');
  }
  document.querySelectorAll('#rpList button').forEach(function (b) { b.addEventListener('click', function () { pick(b.dataset.r); }); });
  document.querySelectorAll('[data-preset]').forEach(function (b) { b.addEventListener('click', function () { preset(b.dataset.preset); }); });
  ['rpFrom', 'rpTo', 'rpAsAt', 'rpDays', 'rp_customer', 'rp_supplier', 'rp_item', 'rp_warehouse', 'rp_account', 'rp_entity'].forEach(function (id) { $(id).addEventListener('change', function () { if (id === 'rpFrom' || id === 'rpTo') document.querySelectorAll('[data-preset]').forEach(function (b) { b.classList.remove('on'); }); run(); }); });
  $('rpSearch').addEventListener('input', function () { if (data) render(); });
  var csv = $('rpCsv');
  if (csv) csv.addEventListener('click', function () {
    if (!data || !data.rows) return;
    var out = [data.cols.map(function (c) { return '"' + c.l.replace(/"/g, '""') + '"'; }).join(',')];
    rows().forEach(function (r) { out.push(data.cols.map(function (c) { var v = r[c.k]; return v === null || v === undefined ? '' : (typeof v === 'number' ? v : '"' + String(v).replace(/"/g, '""') + '"'); }).join(',')); });
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + out.join('\r\n')], {type: 'text/csv'})); a.download = current + '-' + $('rpTo').value + '.csv'; a.click();
  });
  var start = <?= json_encode($first) ?>;
  try { var saved = localStorage.getItem('npRpt_' + cat); if (!<?= json_encode(isset($_GET['r'])) ?> && saved && defs[saved]) start = saved; } catch (e) {}
  pick(start);
}());
</script>
    <?php
    acc_end();
}

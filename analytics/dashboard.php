<?php

declare(strict_types=1);

// Reports & Analytics: Business Dashboard (v13). The page is a shell; the figures come from ana.dashboard and are drawn
// in the browser (period chips, comparison, SVG charts, drill-downs). The chosen period is remembered per browser.

require_once __DIR__ . '/ana_lib.php';
require_once __DIR__ . '/ana_ui.php';

if (acc_page_start($pdo, 'dashboard')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('dashboard', 'Business <em>dashboard</em>', 'How the business is doing.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $fyStart = acc_fy_start_for($company, date('Y-m-d'));
    ana_assets();
    acc_hero('dashboard', 'Business <em>dashboard</em>',
        'Sales, margin, profit, cash, what customers owe and what you owe, stock and tax, for any period and compared with an earlier one. Click a chart or a figure to go deeper.',
        $company, [], '');
    ?>
<style>
  .bd-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin-top:20px;padding:12px 14px;border-radius:16px;background:#fff;border:1px solid #e8eaf3;position:sticky;top:8px;z-index:5;box-shadow:0 6px 20px rgba(13,15,36,.05)}
  .bd-chips{display:flex;flex-wrap:wrap;gap:6px}.bd-chips button{padding:6px 12px;border-radius:999px;border:1px solid #e2e8f0;background:#fff;font:600 12.5px Inter,sans-serif;cursor:pointer;color:#334155}
  .bd-chips button.on{background:#4338ca;border-color:#4338ca;color:#fff}
  .bd-bar input[type=date]{height:34px;padding:0 8px;border:1px solid #e2e8f0;border-radius:10px}
  .bd-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;margin-top:16px}
  .bd-k{position:relative;padding:16px 16px 10px;border-radius:18px;background:#fff;border:1px solid #e8eaf3;cursor:pointer;transition:transform .15s,box-shadow .15s;overflow:hidden}
  .bd-k:hover{transform:translateY(-2px);box-shadow:0 12px 28px rgba(13,15,36,.08)}
  .bd-k small{display:block;color:#64748b;font-size:11.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
  .bd-k strong{display:block;margin-top:4px;font:800 22px "Plus Jakarta Sans",sans-serif;font-variant-numeric:tabular-nums}
  .bd-k .d{display:inline-flex;align-items:center;gap:4px;margin-top:4px;padding:2px 8px;border-radius:999px;font-size:11.5px;font-weight:700}
  .bd-k .d.up{background:#ecfdf5;color:#047857}.bd-k .d.down{background:#fef2f2;color:#b91c1c}.bd-k .d.flat{background:#f1f5f9;color:#64748b}
  .bd-k .s{color:#64748b;font-size:12px;margin-top:4px}.bd-k .sp{margin-top:6px}
  .bd-grid{display:grid;grid-template-columns:2fr 1fr;gap:16px;margin-top:16px}.bd-grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:16px}
  @media (max-width:1100px){.bd-grid,.bd-grid3{grid-template-columns:1fr}}
  .bd-att{list-style:none;margin:0;padding:0}.bd-att li{display:flex;gap:10px;align-items:flex-start;padding:10px 4px;border-bottom:1px solid #f1f5f9;cursor:pointer;font-size:13px}
  .bd-att li:hover{background:#fafbff}.bd-att li i{width:30px;height:30px;flex:0 0 30px;display:grid;place-items:center;border-radius:10px;background:#fff7ed;color:#c2410c}
  .bd-att li.bad i{background:#fef2f2;color:#b91c1c}
  .bd-cmp td,.bd-cmp th{padding:8px 10px}.bd-load{opacity:.45;pointer-events:none;transition:opacity .2s}
  .dark .bd-bar,.dark .bd-k{background:#12162b;border-color:#232842}.dark .bd-chips button{background:#171b33;border-color:#232842;color:inherit}.dark .bd-att li{border-color:#232842}.dark .bd-att li:hover{background:#171b33}
</style>

<div class="bd-bar" id="bdBar">
  <div class="bd-chips" id="bdChips">
    <button type="button" data-p="month">This month</button><button type="button" data-p="last">Last month</button><button type="button" data-p="quarter">This quarter</button>
    <button type="button" data-p="fy">This financial year</button><button type="button" data-p="12m">Last 12 months</button>
  </div>
  <input type="date" id="bdFrom"><span class="muted">to</span><input type="date" id="bdTo">
  <span style="flex:1"></span>
  <div class="npa-seg" id="bdCmp"><label><input type="radio" name="bd_cmp" value="prev" checked><span>vs previous period</span></label><label><input type="radio" name="bd_cmp" value="yoy"><span>vs last year</span></label></div>
</div>

<div id="bdBody">
  <div class="bd-kpis" id="bdKpis"></div>
  <div class="bd-grid">
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>12-month trend</h2><p id="bdTrendSub">Click a month to see it on its own.</p></div>
      <div class="npa-seg" id="bdTrendMode"><label><input type="radio" name="bd_tm" value="trade" checked><span>Sales &amp; purchases</span></label><label><input type="radio" name="bd_tm" value="cash"><span>Cash flow</span></label></div></div>
      <div id="bdTrend"></div></section>
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>Needs attention</h2><p>Click one to go there.</p></div></div><ul class="bd-att" id="bdAtt"></ul></section>
  </div>
  <div class="bd-grid3">
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>Customers owe</h2><p>By days past due, today.</p></div></div><div id="bdRecv"></div></section>
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>You owe suppliers</h2><p>By days past due, today.</p></div></div><div id="bdPay"></div></section>
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>Stock value</h2><p id="bdStockSub">By warehouse, at average cost.</p></div></div><div id="bdStock"></div></section>
  </div>
  <div class="bd-grid3">
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>Top customers</h2><p>Net sales in the period.</p></div></div><div id="bdCust"></div></section>
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>Top items &amp; services</h2><p>Net sales in the period.</p></div></div><div id="bdItems"></div></section>
    <section class="npa-card" style="margin:0"><div class="npa-card-h"><div><h2>Sales by category</h2><p>Share of net sales.</p></div></div><div id="bdCats"></div></section>
  </div>
  <section class="npa-card" style="margin-top:16px"><div class="npa-card-h"><div><h2>Side by side</h2><p id="bdCmpSub"></p></div></div>
    <div class="npa-table-wrap"><table class="npa-table bd-cmp"><thead><tr><th>Figure</th><th class="r" id="bdH1">This period</th><th class="r" id="bdH2">Compared with</th><th class="r">Change</th></tr></thead><tbody id="bdCmpBody"></tbody></table></div></section>
</div>

<script>
(function () {
  var sym = <?= json_encode((string) $company['currency_symbol']) ?>, fyStart = <?= json_encode($fyStart) ?>, today = <?= json_encode(date('Y-m-d')) ?>, key = 'npBd_' + <?= (int) $company['company_id'] ?>;
  var fromEl = document.getElementById('bdFrom'), toEl = document.getElementById('bdTo'), body = document.getElementById('bdBody'), data = null, seq = 0;
  function ymd(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); }
  function money(v) { return NPA.money(v, sym); }
  function range(p) {
    var t = new Date(today + 'T00:00:00'), y = t.getFullYear(), m = t.getMonth();
    if (p === 'month') return [ymd(new Date(y, m, 1)), today];
    if (p === 'last') return [ymd(new Date(y, m - 1, 1)), ymd(new Date(y, m, 0))];
    if (p === 'quarter') return [ymd(new Date(y, m - m % 3, 1)), today];
    if (p === 'fy') return [fyStart, today];
    return [ymd(new Date(y, m - 11, 1)), today];
  }
  function setPeriod(p, f, t) {
    if (p) { var r = range(p); f = r[0]; t = r[1]; }
    fromEl.value = f; toEl.value = t;
    document.querySelectorAll('#bdChips button').forEach(function (b) { var r = range(b.dataset.p); b.classList.toggle('on', r[0] === f && r[1] === t); });
    try { localStorage.setItem(key, JSON.stringify({p: p || '', f: f, t: t, c: cmp()})); } catch (e) {}
    load();
  }
  function cmp() { return document.querySelector('[name=bd_cmp]:checked').value; }
  function delta(cur, prev, goodUp) {
    if (prev === null || prev === undefined) return '';
    if (!prev && !cur) return '<span class="d flat">no change</span>';
    if (!prev) return '<span class="d ' + (goodUp === false ? 'down' : 'up') + '"><i class="fa-solid fa-arrow-up"></i> new</span>';
    var pc = (cur - prev) / Math.abs(prev) * 100, up = pc >= 0, good = goodUp === false ? !up : up;
    if (Math.abs(pc) < 0.5) return '<span class="d flat">≈ same</span>';
    return '<span class="d ' + (good ? 'up' : 'down') + '"><i class="fa-solid fa-arrow-' + (up ? 'up' : 'down') + '"></i> ' + Math.abs(pc).toFixed(Math.abs(pc) < 10 ? 1 : 0) + '%</span>';
  }
  function go(page, params) { NPA.reload(page, params || {}); }
  function kpis(d) {
    var c = d.cur, p = d.prev, t = d.trend, r = d.receivables, overdue = r.total - r.current;
    var list = [
      ['Net sales', money(c.sales), delta(c.sales, p.sales), c.invoices + ' invoice' + (c.invoices === 1 ? '' : 's') + ' · ' + c.customers + ' customer' + (c.customers === 1 ? '' : 's'), t.map(function (x) { return x.sales; }), '#4f46e5', ['reports/sales.php', {r: 'invoice_register'}]],
      ['Gross margin', money(c.gross), delta(c.gross, p.gross), c.gross_pct === null ? 'No sales yet' : c.gross_pct + '% of sales (after cost of goods ' + money(c.cogs) + ')', t.map(function (x) { return x.margin; }), '#10b981', ['analytics/analysis.php', {}]],
      [c.profit >= 0 ? 'Net profit' : 'Net loss', money(Math.abs(c.profit)), delta(c.profit, p.profit), 'Income ' + money(c.income) + ' less expenses ' + money(c.expenses), null, '#8b5cf6', ['reports/finance.php', {r: 'profit_loss'}]],
      ['Cash & bank now', money(d.cash), '', 'In ' + money(c.receipts) + ' · out ' + money(c.payments) + ' this period', t.map(function (x) { return x.cash; }), '#06b6d4', ['reports/finance.php', {r: 'cash_bank'}]],
      ['Customers owe', money(r.total), overdue > 0.004 ? '<span class="d down">' + money(overdue) + ' overdue</span>' : '<span class="d up">nothing overdue</span>', c.dso !== null ? 'About ' + c.dso + ' days of sales outstanding' : 'Receipts collected ' + money(c.receipts), null, '#f59e0b', ['reports/sales.php', {r: 'receivables_ageing'}]],
      ['You owe suppliers', money(d.payables.total), d.payables.total - d.payables.current > 0.004 ? '<span class="d down">' + money(d.payables.total - d.payables.current) + ' overdue</span>' : '<span class="d flat">nothing overdue</span>', 'Purchases ' + money(c.purchases) + ' this period', t.map(function (x) { return x.purchases; }), '#ef4444', ['reports/purchases.php', {r: 'payables_ageing'}]],
    ];
    var host = document.getElementById('bdKpis');
    host.innerHTML = list.map(function (k, i) { return '<div class="bd-k" data-i="' + i + '"><small>' + NPA.esc(k[0]) + '</small><strong>' + k[1] + '</strong>' + k[2] + '<div class="s">' + NPA.esc(k[3]) + '</div><div class="sp"></div></div>'; }).join('');
    host.querySelectorAll('.bd-k').forEach(function (el) { var k = list[+el.dataset.i]; if (k[4]) NPC.spark(el.querySelector('.sp'), k[4], k[5]); el.addEventListener('click', function () { go(k[6][0], k[6][1]); }); });
  }
  function trend(d) {
    var t = d.trend, mode = document.querySelector('[name=bd_tm]:checked').value, el = document.getElementById('bdTrend');
    var o = {labels: t.map(function (x) { return x.label; }), fmt: money, height: 270, onClick: function (i) { var m = t[i].month; setPeriod('', m + '-01', ymd(new Date(+m.slice(0, 4), +m.slice(5), 0))); }};
    if (mode === 'trade') { o.bars = [{name: 'Sales', values: t.map(function (x) { return x.sales; }), color: '#4f46e5'}, {name: 'Purchases', values: t.map(function (x) { return x.purchases; }), color: '#f59e0b'}]; o.lines = [{name: 'Gross margin', values: t.map(function (x) { return x.margin; }), color: '#10b981'}]; }
    else { o.bars = [{name: 'Money in', values: t.map(function (x) { return x.in; }), color: '#10b981'}, {name: 'Money out', values: t.map(function (x) { return x.out; }), color: '#ef4444'}]; o.lines = [{name: 'Cash & bank balance', values: t.map(function (x) { return x.cash; }), color: '#06b6d4'}]; }
    el.innerHTML = ''; NPC.combo(el, o);
  }
  function ageing(el, a, page, rep) {
    NPC.donut(el, {items: [{label: 'Not yet due', value: a.current, color: '#10b981'}, {label: '1–30 days late', value: a.d30, color: '#f59e0b'}, {label: '31–60 days', value: a.d60, color: '#f97316'}, {label: '61–90 days', value: a.d90, color: '#ef4444'}, {label: 'Over 90 days', value: a.d90p, color: '#991b1b'}],
      fmt: money, center: NPC.short(a.total), centerLabel: 'owed', empty: 'Nothing owed', onClick: function () { go(page, {r: rep}); }});
  }
  function render(d) {
    data = d;
    kpis(d); trend(d);
    var att = document.getElementById('bdAtt');
    att.innerHTML = d.attention.length ? d.attention.map(function (a, i) { return '<li class="' + a.tone + '" data-i="' + i + '"><i class="fa-solid ' + a.icon + '"></i><span>' + NPA.esc(a.text) + '</span></li>'; }).join('') : '<li style="cursor:default"><i class="fa-solid fa-circle-check" style="background:#ecfdf5;color:#047857"></i><span>All clear: nothing is waiting.</span></li>';
    att.querySelectorAll('[data-i]').forEach(function (li) { li.addEventListener('click', function () { go(d.attention[+li.dataset.i].page); }); });
    ageing(document.getElementById('bdRecv'), d.receivables, 'reports/sales.php', 'receivables_ageing');
    ageing(document.getElementById('bdPay'), d.payables, 'reports/purchases.php', 'payables_ageing');
    document.getElementById('bdStockSub').textContent = money(d.stock.value) + ' in ' + d.stock.items + ' item' + (d.stock.items === 1 ? '' : 's') + ', at average cost.';
    NPC.hbars(document.getElementById('bdStock'), {items: d.stock.by_wh, fmt: money, color: '#06b6d4', empty: 'No stock on hand', onClick: function () { go('inventory/stock_summary.php'); }});
    NPC.hbars(document.getElementById('bdCust'), {items: d.tops.customers.map(function (x) { return {label: x.label, value: x.value, sub: x.n + ' invoice' + (x.n === 1 ? '' : 's')}; }), fmt: money, empty: 'No sales in this period', onClick: function () { go('analytics/analysis.php', {view: 'customers'}); }});
    NPC.hbars(document.getElementById('bdItems'), {items: d.tops.items.map(function (x) { return {label: x.label, value: x.value, sub: INVq(x.qty)}; }), fmt: money, color: '#10b981', empty: 'No sales in this period', onClick: function () { go('analytics/analysis.php', {view: 'items'}); }});
    NPC.donut(document.getElementById('bdCats'), {items: d.tops.categories.slice(0, 8), fmt: money, centerLabel: 'net sales', empty: 'No sales in this period', onClick: function () { go('analytics/analysis.php', {view: 'categories'}); }});
    var c = d.cur, p = d.prev, rows = [['Net sales', c.sales, p.sales], ['Credit notes', c.credits, p.credits, false], ['Gross margin', c.gross, p.gross], ['Income (P&L)', c.income, p.income], ['Expenses (P&L)', c.expenses, p.expenses, false], ['Net profit', c.profit, p.profit],
      ['Money received', c.receipts, p.receipts], ['Purchases', c.purchases, p.purchases, false], ['Paid to suppliers', c.payments, p.payments], ['VAT charged', c.vat_charged, p.vat_charged], ['Invoices', c.invoices, p.invoices, null, true], ['Average invoice', c.avg_invoice, p.avg_invoice]];
    document.getElementById('bdH1').textContent = NPA.date(d.from) + ' – ' + NPA.date(d.to);
    document.getElementById('bdH2').textContent = NPA.date(d.compare.from) + ' – ' + NPA.date(d.compare.to);
    document.getElementById('bdCmpSub').textContent = d.compare.mode === 'yoy' ? 'The same dates a year earlier.' : 'The same length of time just before.';
    document.getElementById('bdCmpBody').innerHTML = rows.map(function (r) { var f = r[4] ? function (v) { return String(v); } : money; return '<tr><td>' + NPA.esc(r[0]) + '</td><td class="r num strong">' + f(r[1]) + '</td><td class="r num">' + f(r[2]) + '</td><td class="r">' + delta(r[1], r[2], r[3]) + '</td></tr>'; }).join('');
  }
  function INVq(q) { return Number(q).toLocaleString('en-US', {maximumFractionDigits: 3}) + ' sold'; }
  function load() {
    var my = ++seq; body.classList.add('bd-load');
    NPA.post('ana.dashboard', {from: fromEl.value, to: toEl.value, compare: cmp()}).then(function (res) {
      if (my !== seq) return; body.classList.remove('bd-load');
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      render(res);
    });
  }
  document.querySelectorAll('#bdChips button').forEach(function (b) { b.addEventListener('click', function () { setPeriod(b.dataset.p); }); });
  [fromEl, toEl].forEach(function (el) { el.addEventListener('change', function () { if (fromEl.value && toEl.value) setPeriod('', fromEl.value, toEl.value); }); });
  document.querySelectorAll('[name=bd_cmp]').forEach(function (r) { r.addEventListener('change', function () { setPeriod('', fromEl.value, toEl.value); }); });
  document.querySelectorAll('[name=bd_tm]').forEach(function (r) { r.addEventListener('change', function () { if (data) trend(data); }); });
  var saved = null; try { saved = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) {}
  if (saved && saved.c === 'yoy') document.querySelector('[name=bd_cmp][value=yoy]').checked = true;
  if (saved && saved.p) setPeriod(saved.p); else if (saved && saved.f) setPeriod('', saved.f, saved.t); else setPeriod('month');
}());
</script>
    <?php
    acc_end();
}

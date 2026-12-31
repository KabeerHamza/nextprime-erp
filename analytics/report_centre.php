<?php

declare(strict_types=1);

// Reports & Analytics: Report Centre (v13). Every report the user may open, from every module, in one searchable list,
// plus the live views (Stock Summary, Trial Balance, VAT Returns ...). Favourites and recently opened are kept per browser.

require_once __DIR__ . '/ana_lib.php';
require_once __DIR__ . '/ana_ui.php';

if (acc_page_start($pdo, 'report_centre')) {
    $company = acc_company($pdo);
    $list = [];
    foreach (RPT_CATEGORIES as $cat => [$module, $path, $perm]) {
        if (!acc_allowed($pdo, $perm)) continue;
        foreach (rpt_definitions($cat) as $key => [$title, $icon, $help, $filters]) {
            $list[] = ['id' => $cat . '.' . $key, 'title' => $title, 'icon' => $icon, 'help' => $help, 'module' => $module, 'page' => $path, 'params' => ['r' => $key], 'kind' => 'Report'];
        }
    }
    // Live pages that work as reports.
    $views = [
        ['Stock Summary', 'fa-chart-column', 'What is on hand in each warehouse and its value, as at any date.', 'Inventory & Warehousing', 'inventory/stock_summary.php', 'inventory.valuation.view'],
        ['Batches & Serials', 'fa-barcode', 'Every batch and serial number in stock, expiry calendar and history.', 'Inventory & Warehousing', 'inventory/lots.php', 'inventory.lots.view'],
        ['Trial Balance', 'fa-scale-balanced', 'Every ledger with debits and credits, and the reconciliation checks.', 'Finance & Accounting', 'accounting/trial_balance.php', 'accounting.trial_balance'],
        ['Bank Reconciliation', 'fa-building-columns', 'Books against the bank statement.', 'Finance & Accounting', 'banking/bank_reconciliation.php', 'banking.reconciliation.view'],
        ['VAT Returns', 'fa-file-contract', 'Prepare, file and pay VAT; every return filed.', 'Tax & Compliance', 'tax/vat_returns.php', 'tax.returns.view'],
        ['Withholding Tax', 'fa-hand-holding-hand', 'WHT deducted, remitted and the schedule.', 'Tax & Compliance', 'tax/withholding.php', 'tax.wht.view'],
        ['Business Dashboard', 'fa-chart-pie', 'Sales, margin, cash, receivables, payables and stock at a glance.', 'Reports & Analytics', 'analytics/dashboard.php', 'analytics.dashboard.view'],
        ['Sales & Purchase Analysis', 'fa-table-cells', 'Pivot sales or purchases any way you like.', 'Reports & Analytics', 'analytics/analysis.php', 'analytics.analysis.view'],
    ];
    foreach ($views as [$title, $icon, $help, $module, $path, $perm]) {
        if (acc_allowed($pdo, $perm)) {
            $list[] = ['id' => 'page.' . $path, 'title' => $title, 'icon' => $icon, 'help' => $help, 'module' => $module, 'page' => $path, 'params' => new stdClass(), 'kind' => 'Live view'];
        }
    }
    $modules = array_values(array_unique(array_column($list, 'module')));

    ana_assets();
    acc_hero('report_centre', 'Report <em>centre</em>',
        'Every report from every part of NextPrime in one place. Search by what you want to know, star the ones you use often, and open them with one click.',
        $company,
        [
            ['icon' => 'fa-chart-simple', 'label' => 'Reports you can open', 'value' => (string) count(array_filter($list, static fn ($r) => $r['kind'] === 'Report'))],
            ['icon' => 'fa-display', 'label' => 'Live views', 'value' => (string) count(array_filter($list, static fn ($r) => $r['kind'] === 'Live view'))],
            ['icon' => 'fa-layer-group', 'label' => 'Modules', 'value' => (string) count($modules)],
        ], '');
    ?>
<style>
  .rc-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:20px}
  .rc-bar input{flex:1;min-width:240px;height:44px;padding:0 14px 0 40px;border:1px solid #e2e8f0;border-radius:14px;font-size:15px;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%2394a3b8' viewBox='0 0 16 16'%3E%3Cpath d='M11.7 10.3a6.5 6.5 0 1 0-1.4 1.4l3.6 3.6 1.4-1.4-3.6-3.6zM6.5 11a4.5 4.5 0 1 1 0-9 4.5 4.5 0 0 1 0 9z'/%3E%3C/svg%3E") no-repeat 14px center}
  .rc-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}.rc-chips button{padding:5px 11px;border-radius:999px;border:1px solid #e2e8f0;background:#fff;font:600 12px Inter,sans-serif;cursor:pointer}
  .rc-chips button.on{background:#4338ca;color:#fff;border-color:#4338ca}
  .rc-sec h3{margin:22px 0 10px;font:800 14px "Plus Jakarta Sans",sans-serif;display:flex;align-items:center;gap:8px}
  .rc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:12px}
  .rc-card{position:relative;display:flex;gap:12px;padding:14px;border-radius:16px;background:#fff;border:1px solid #e8eaf3;cursor:pointer;transition:transform .15s,box-shadow .15s}
  .rc-card:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(13,15,36,.08)}
  .rc-card .ic{width:38px;height:38px;flex:0 0 38px;display:grid;place-items:center;border-radius:12px;background:#eef0ff;color:#4338ca}
  .rc-card b{display:block;font-size:13.5px}.rc-card p{margin:3px 0 0;color:#64748b;font-size:12px;line-height:1.4}.rc-card small{display:block;margin-top:5px;color:#94a3b8;font-size:11px;font-weight:600}
  .rc-card .st{position:absolute;top:8px;right:8px;border:0;background:none;color:#cbd5e1;cursor:pointer;font-size:15px}.rc-card .st.on{color:#f59e0b}
  .rc-card mark{background:#fef08a;border-radius:3px;padding:0 1px}
  .dark .rc-bar input,.dark .rc-chips button,.dark .rc-card{background:#12162b;border-color:#232842;color:inherit}
</style>
<div class="rc-bar"><input type="search" id="rcFind" placeholder="What do you want to know? e.g. who owes us, VAT, slow stock, profit..." autofocus></div>
<div class="rc-chips" id="rcMods"><button type="button" data-m="" class="on">All</button><button type="button" data-m="__fav"><i class="fa-solid fa-star"></i> Favourites</button><?php foreach ($modules as $m) : ?><button type="button" data-m="<?= e($m) ?>"><?= e($m) ?></button><?php endforeach; ?></div>
<div id="rcBody"></div>

<script>
(function () {
  var list = <?= json_encode($list) ?>, key = 'npRc_' + <?= (int) ($_SESSION['staffID'] ?? 0) ?>, store = {fav: [], recent: []}, mod = '';
  try { store = Object.assign(store, JSON.parse(localStorage.getItem(key) || '{}')); } catch (e) {}
  function saveStore() { try { localStorage.setItem(key, JSON.stringify(store)); } catch (e) {} }
  // Plain-language words people search for, mapped onto report words.
  var SYN = {owe: 'receivables payables ageing outstanding ledger', owes: 'receivables ageing outstanding', debtors: 'receivables ageing', creditors: 'payables ageing', profit: 'profit loss income margin', loss: 'profit loss',
    tax: 'vat wht tax', slow: 'slow-moving', expiry: 'expiring batch', expire: 'expiring batch', cash: 'cash bank', bank: 'cash bank reconciliation', stock: 'stock inventory warehouse', sales: 'sales invoice register customer', buy: 'purchase supplier', staff: 'users roles activity'};
  function hl(text, words) { var t = NPA.esc(text); words.forEach(function (w) { if (w.length > 1) t = t.replace(new RegExp('(' + w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'ig'), '<mark>$1</mark>'); }); return t; }
  function score(r, words) {
    if (!words.length) return 1;
    var hay = (r.title + ' ' + r.help + ' ' + r.module).toLowerCase(), s = 0;
    words.forEach(function (w) { var alts = [w, w.replace(/(es|s)$/, '')].concat((SYN[w] || SYN[w.replace(/s$/, '')] || '').split(' ').filter(Boolean)), hit = alts.some(function (a) { return hay.indexOf(a) > -1; }), title = r.title.toLowerCase();
      if (hit) s += alts.filter(function (a) { return a && title.indexOf(a) > -1; }).length * 2 + 1; else s -= 5; });
    return s;
  }
  function card(r, words) {
    return '<div class="rc-card" data-id="' + NPA.esc(r.id) + '"><span class="ic"><i class="fa-solid ' + NPA.esc(r.icon) + '"></i></span><div><b>' + hl(r.title, words) + '</b><p>' + hl(r.help, words) + '</p><small>' + NPA.esc(r.module) + ' · ' + r.kind + '</small></div>' +
      '<button type="button" class="st' + (store.fav.indexOf(r.id) > -1 ? ' on' : '') + '" data-star="' + NPA.esc(r.id) + '" title="Favourite"><i class="fa-solid fa-star"></i></button></div>';
  }
  function render() {
    var STOP = ['who', 'what', 'which', 'how', 'much', 'many', 'the', 'is', 'are', 'us', 'we', 'our', 'my', 'me', 'a', 'an', 'of', 'to', 'for', 'in', 'by', 'show', 'do', 'does', 'did', 'and', 'on'];
    var q = document.getElementById('rcFind').value.trim().toLowerCase(), words = q ? q.split(/\s+/).filter(function (w) { return STOP.indexOf(w) < 0; }) : [], h = '';
    var pool = list.filter(function (r) { return mod === '__fav' ? store.fav.indexOf(r.id) > -1 : (!mod || r.module === mod); });
    if (words.length) {
      var hits = pool.map(function (r) { return [r, score(r, words)]; }).filter(function (x) { return x[1] > 0; }).sort(function (a, b) { return b[1] - a[1]; }).map(function (x) { return x[0]; });
      h = '<div class="rc-sec"><h3><i class="fa-solid fa-magnifying-glass"></i> ' + hits.length + ' match' + (hits.length === 1 ? '' : 'es') + '</h3><div class="rc-grid">' + hits.map(function (r) { return card(r, words); }).join('') + '</div></div>';
      if (!hits.length) h += '<div class="npa-empty"><i class="fa-solid fa-magnifying-glass"></i><b>Nothing found</b><span>Try other words, e.g. "owe", "VAT", "stock", "profit".</span></div>';
    } else {
      if (!mod) {
        var fav = list.filter(function (r) { return store.fav.indexOf(r.id) > -1; }), rec = store.recent.map(function (id) { return list.find(function (r) { return r.id === id; }); }).filter(Boolean).slice(0, 6);
        if (fav.length) h += '<div class="rc-sec"><h3><i class="fa-solid fa-star" style="color:#f59e0b"></i> Favourites</h3><div class="rc-grid">' + fav.map(function (r) { return card(r, []); }).join('') + '</div></div>';
        if (rec.length) h += '<div class="rc-sec"><h3><i class="fa-solid fa-clock-rotate-left"></i> Opened recently</h3><div class="rc-grid">' + rec.map(function (r) { return card(r, []); }).join('') + '</div></div>';
      }
      var groups = {};
      pool.forEach(function (r) { (groups[r.module] = groups[r.module] || []).push(r); });
      Object.keys(groups).forEach(function (m) { h += '<div class="rc-sec"><h3><i class="fa-solid fa-folder-open"></i> ' + NPA.esc(m) + ' <span class="muted" style="font-weight:600">(' + groups[m].length + ')</span></h3><div class="rc-grid">' + groups[m].map(function (r) { return card(r, []); }).join('') + '</div></div>'; });
      if (mod === '__fav' && !pool.length) h = '<div class="npa-empty" style="margin-top:20px"><i class="fa-solid fa-star"></i><b>No favourites yet</b><span>Press the star on any report to keep it here.</span></div>';
    }
    document.getElementById('rcBody').innerHTML = h;
  }
  document.getElementById('rcBody').addEventListener('click', function (e) {
    var st = e.target.closest('[data-star]');
    if (st) { var id = st.dataset.star, i = store.fav.indexOf(id); if (i > -1) store.fav.splice(i, 1); else store.fav.push(id); saveStore(); render(); return; }
    var c = e.target.closest('.rc-card'); if (!c) return;
    var r = list.find(function (x) { return x.id === c.dataset.id; });
    store.recent = [r.id].concat(store.recent.filter(function (x) { return x !== r.id; })).slice(0, 10); saveStore();
    NPA.reload(r.page, Object.keys(r.params).length ? r.params : {});
  });
  document.getElementById('rcFind').addEventListener('input', render);
  document.getElementById('rcFind').addEventListener('keydown', function (e) { if (e.key === 'Enter') { var first = document.querySelector('#rcBody .rc-card'); if (first) first.click(); } });
  document.querySelectorAll('#rcMods button').forEach(function (b) { b.addEventListener('click', function () { mod = b.dataset.m; document.querySelectorAll('#rcMods button').forEach(function (x) { x.classList.toggle('on', x === b); }); render(); }); });
  render();
}());
</script>
    <?php
    acc_end();
}

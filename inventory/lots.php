<?php

declare(strict_types=1);

// Inventory: Batches & Serials (v11, database/accounting_v11.sql). Every batch / serial number of the tracked items:
// where it is, how many, when it expires, and its full history (where it came from, who bought it). Filtering, sorting,
// the expiry chart and CSV run in the browser over one data set.

require_once __DIR__ . '/inv_lib.php';
require_once __DIR__ . '/inv_ui.php';

if (acc_page_start($pdo, 'lots')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('lots', 'Batches &amp; <em>serials</em>', 'Batch and serial numbers in stock.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canManage = acc_allowed($pdo, 'inventory.items.manage');
    $items = array_filter(inv_items($pdo, $cid), static fn ($i) => $i['tracking'] !== 'None');
    $warehouses = inv_warehouses($pdo, $cid);
    $today = date('Y-m-d');

    $st = $pdo->prepare('SELECT l.lot_id, l.item_id, l.lot_no, l.mfg_date, l.expiry_date, m.warehouse_id, ROUND(SUM(ml.qty), 3) AS q
        FROM np_lot l LEFT JOIN np_stock_move_lot ml ON ml.lot_id = l.lot_id LEFT JOIN np_stock_move m ON m.move_id = ml.move_id
        WHERE l.company_id = ? GROUP BY l.lot_id, m.warehouse_id ORDER BY l.expiry_date IS NULL, l.expiry_date, l.lot_no LIMIT 20000');
    $st->execute([$cid]);
    $lots = [];
    foreach ($st->fetchAll() as $r) {
        $id = (int) $r['lot_id'];
        if (!isset($items[(int) $r['item_id']])) continue;
        $lots[$id] ??= ['id' => $id, 'item' => (int) $r['item_id'], 'no' => $r['lot_no'], 'mfg' => $r['mfg_date'], 'exp' => $r['expiry_date'], 'wh' => [], 'q' => 0.0];
        if ($r['warehouse_id'] !== null && abs((float) $r['q']) > 0.0005) {
            $lots[$id]['wh'][(int) $r['warehouse_id']] = (float) $r['q'];
            $lots[$id]['q'] = round($lots[$id]['q'] + (float) $r['q'], 3);
        }
    }
    $lots = array_values($lots);
    $kpi = ['in' => 0, 'soon' => 0, 'soonValue' => 0.0, 'expired' => 0, 'expiredValue' => 0.0];
    foreach ($lots as $l) {
        if ($l['q'] <= 0.0005) continue;
        $kpi['in']++;
        $it = $items[$l['item']];
        $value = $l['q'] * (float) $it['avg_cost'];
        if ($l['exp'] && $l['exp'] < $today) {
            $kpi['expired']++;
            $kpi['expiredValue'] += $value;
        } elseif ($l['exp'] && $l['exp'] <= date('Y-m-d', strtotime('+' . (int) $it['expiry_warn_days'] . ' days'))) {
            $kpi['soon']++;
            $kpi['soonValue'] += $value;
        }
    }
    $itemData = array_map(static fn ($i) => ['code' => $i['code'], 'name' => $i['name'], 'track' => $i['tracking'], 'exp' => (int) $i['track_expiry'], 'warn' => (int) $i['expiry_warn_days'], 'uom' => $i['uom_code'], 'avg' => (float) $i['avg_cost']], $items);
    $mismatch = inv_lot_mismatches($pdo, $cid);
    $startItem = (int) ($_GET['item'] ?? 0);

    inv_assets();
    acc_hero('lots', 'Batches &amp; <em>serials</em>',
        'Every batch and serial number of the items you track: where it is, how many are left, when it expires, and its full history from the supplier to the customer.',
        $company,
        [
            ['icon' => 'fa-barcode', 'label' => 'Numbers in stock', 'value' => (string) $kpi['in'], 'note' => count($items) . ' tracked item' . (count($items) === 1 ? '' : 's')],
            ['icon' => 'fa-hourglass-half', 'label' => 'Expiring soon', 'value' => (string) $kpi['soon'], 'note' => acc_money($kpi['soonValue'], $sym), 'tone' => $kpi['soon'] ? 'bad' : 'good'],
            ['icon' => 'fa-skull-crossbones', 'label' => 'Expired, still in stock', 'value' => (string) $kpi['expired'], 'note' => acc_money($kpi['expiredValue'], $sym) . ($kpi['expired'] ? ' · write off with a count' : ''), 'tone' => $kpi['expired'] ? 'bad' : 'good'],
        ],
        '<button class="npa-btn glass" type="button" id="lotCsv"><i class="fa-solid fa-file-csv"></i> CSV</button>'
    );
    ?>
<?php if ($mismatch) : ?>
<div class="npa-note bad" style="margin-top:16px"><i class="fa-solid fa-triangle-exclamation"></i><span>The batch / serial quantities of <?= e(implode(', ', array_unique(array_column($mismatch, 'name')))) ?> do not add up to the stock on hand. This happens when stock was entered before tracking was switched on; count the item to correct it.</span></div>
<?php endif; ?>

<?php if (!$items) : ?>
<section class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-barcode"></i><b>No item is tracked by batch or serial number yet</b>
  <span>Open <a href="#" data-goto="inventory/items.php">Stock Items</a>, edit an item and set <b>Batch / serial tracking</b>. From then on goods receipts ask for the batch (and expiry date) or the serial numbers, and sales, deliveries and transfers record which ones left.</span></div></section>
<?php else : ?>
<section class="npa-card" style="margin-top:20px" id="lotExpiryCard" hidden>
  <div class="npa-card-h"><div><h2>Expiry calendar</h2><p>Value in stock by the month it expires (next 12 months). Click a month to list its batches.</p></div></div>
  <div id="lotChart" style="display:flex;align-items:flex-end;gap:8px;height:150px;padding:6px 4px 0"></div>
</section>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Batch &amp; serial numbers</h2><p id="lotSub">Click a number to see its history.</p></div>
    <div class="npa-bar"><div class="npa-toolbar">
      <input type="search" id="lotFind" placeholder="Find a batch or serial number…" style="min-width:220px">
      <select id="lotItem"><option value="">All tracked items</option><?php foreach ($items as $i) : ?><option value="<?= (int) $i['item_id'] ?>"<?= $startItem === (int) $i['item_id'] ? ' selected' : '' ?>><?= e($i['code'] . ' · ' . $i['name']) ?></option><?php endforeach; ?></select>
      <select id="lotWh"><option value="">All warehouses</option><?php foreach ($warehouses as $w) : ?><option value="<?= (int) $w['warehouse_id'] ?>"><?= e($w['name']) ?></option><?php endforeach; ?></select>
    </div>
    <div class="npa-seg" id="lotState"><?php foreach (['in' => 'In stock', 'soon' => 'Expiring soon', 'expired' => 'Expired', 'all' => 'All, incl. sold'] as $k => $label) : ?><label><input type="radio" name="lot_state" value="<?= e($k) ?>"<?= $k === 'in' ? ' checked' : '' ?>><span><?= e($label) ?></span></label><?php endforeach; ?></div></div></div>
  <div class="npa-table-wrap"><table class="npa-table" id="lotTable">
    <thead><tr><th data-sort="item" style="cursor:pointer">Item</th><th data-sort="no" style="cursor:pointer">Batch / serial</th><th>Where</th><th class="r" data-sort="q" style="cursor:pointer">Quantity</th><th data-sort="mfg" style="cursor:pointer">Made</th><th data-sort="exp" style="cursor:pointer">Expires</th><th class="r" data-sort="value" style="cursor:pointer">Value</th><th></th></tr></thead>
    <tbody></tbody>
    <tfoot><tr><td colspan="3" id="lotCount"></td><td class="r num" id="lotQty"></td><td colspan="2"></td><td class="r num" id="lotValue"></td><td></td></tr></tfoot>
  </table></div>
  <div class="npa-empty" id="lotEmpty" hidden><i class="fa-solid fa-barcode"></i><b>Nothing matches</b><span>Change the filters above.</span></div>
</section>

<?php if ($canManage) : ?>
<div id="lotDatesWrap" hidden>
  <p class="npa-modal-sub" id="lotDatesSub">Correct the dates printed on the pack. The number itself cannot change once used.</p>
  <form id="lotDatesForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="lot_id" value="0">
    <div class="npa-field"><label>Manufactured</label><input type="date" name="mfg_date"></div>
    <div class="npa-field"><label>Expires</label><input type="date" name="expiry_date"></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save dates</button></div>
  </form>
</div>
<?php endif; ?>
<?php endif; ?>

<script>
(function () {
  var page = 'inventory/lots.php', sym = <?= json_encode($sym) ?>, today = <?= json_encode($today) ?>;
  document.querySelectorAll('[data-goto]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.reload(a.dataset.goto); }); });
  var table = document.getElementById('lotTable');
  if (!table) return;
  var items = <?= json_encode((object) $itemData) ?>, lots = <?= json_encode($lots) ?>, whs = <?= json_encode((object) array_map(static fn ($w) => $w['name'], $warehouses)) ?>, canManage = <?= $canManage ? 'true' : 'false' ?>;
  var body = table.querySelector('tbody'), find = document.getElementById('lotFind'), itemSel = document.getElementById('lotItem'), whSel = document.getElementById('lotWh');
  var sort = {key: 'exp', dir: 1}, month = '';
  function days(exp) { return Math.round((new Date(exp + 'T00:00:00') - new Date(today + 'T00:00:00')) / 86400000); }
  function warnDate(it) { var d = new Date(today + 'T00:00:00'); d.setDate(d.getDate() + (it.warn || 30)); return d.toISOString().slice(0, 10); }
  function stateOf(l) { var it = items[l.item]; if (l.q <= .0005) return 'out'; if (l.exp && l.exp < today) return 'expired'; if (l.exp && l.exp <= warnDate(it)) return 'soon'; return 'ok'; }
  function qtyIn(l) { var w = whSel.value; return w ? (l.wh[w] || 0) : l.q; }
  lots.forEach(function (l) { l.state = stateOf(l); l.itemName = items[l.item].name; });
  function rows() {
    var st = document.querySelector('[name=lot_state]:checked').value, q = find.value.trim().toLowerCase(), it = itemSel.value;
    return lots.filter(function (l) {
      if (it && String(l.item) !== it) return false;
      if (q && l.no.toLowerCase().indexOf(q) < 0) return false;
      if (month && (!l.exp || l.exp.slice(0, 7) !== month || l.q <= .0005)) return false;
      var inWh = qtyIn(l) > .0005;
      if (st === 'all') return whSel.value ? l.wh[whSel.value] !== undefined || !inWh : true;
      if (!inWh) return false;
      if (st === 'soon') return l.state === 'soon';
      if (st === 'expired') return l.state === 'expired';
      return true;
    }).map(function (l) { var x = Object.assign({}, l); x.shown = qtyIn(l); x.value = Math.round(x.shown * items[l.item].avg * 100) / 100; return x; })
      .sort(function (a, b) {
        var k = sort.key, av = k === 'item' ? a.itemName : k === 'q' ? a.shown : a[k], bv = k === 'item' ? b.itemName : k === 'q' ? b.shown : b[k];
        if (av == null || av === '') return 1; if (bv == null || bv === '') return -1;
        return (av < bv ? -1 : av > bv ? 1 : 0) * sort.dir;
      });
  }
  function chip(l) {
    if (!l.exp) return '<span class="muted">—</span>';
    var d = days(l.exp), cls = l.state === 'expired' ? 'out' : l.state === 'soon' ? 'low' : 'ok';
    return '<span class="inv-chip ' + (l.q > .0005 ? cls : '') + '">' + NPA.date(l.exp) + '</span><div class="muted" style="font-size:11.5px">' + (l.q <= .0005 ? '' : d < 0 ? 'expired ' + (-d) + ' day' + (d === -1 ? '' : 's') + ' ago' : d === 0 ? 'expires today' : 'in ' + d + ' day' + (d === 1 ? '' : 's')) + '</div>';
  }
  var shown = [];
  function render() {
    shown = rows();
    var h = '', tq = 0, tv = 0, units = {};
    shown.slice(0, 1500).forEach(function (l) {
      var it = items[l.item], where = Object.keys(l.wh).filter(function (w) { return l.wh[w] > .0005 && (!whSel.value || w === whSel.value); }).map(function (w) { return NPA.esc(whs[w] || '?') + (it.track === 'Serial' ? '' : ' <span class="muted">' + INV.qty(l.wh[w]) + '</span>'); }).join(', ');
      h += '<tr><td><span class="npa-code">' + NPA.esc(it.code) + '</span> ' + NPA.esc(it.name) + '</td><td><a href="#" data-trace="' + l.id + '"><b>' + NPA.esc(l.no) + '</b></a><div class="muted" style="font-size:11.5px">' + (it.track === 'Serial' ? 'Serial' : 'Batch') + '</div></td><td>' + (where || '<span class="muted">' + (l.q > .0005 ? 'Other warehouse' : 'Sold / used') + '</span>') + '</td>' +
        '<td class="r num strong">' + INV.qty(l.shown) + ' ' + NPA.esc(it.uom) + '</td><td class="num">' + (l.mfg ? NPA.date(l.mfg) : '<span class="muted">—</span>') + '</td><td>' + chip(l) + '</td><td class="r num">' + NPA.money(l.value, sym) + '</td>' +
        '<td><div class="npa-row-actions"><button class="npa-btn ghost sm icon" type="button" title="History" data-trace="' + l.id + '"><i class="fa-solid fa-clock-rotate-left"></i></button>' + (canManage && it.track === 'Batch' ? '<button class="npa-btn ghost sm icon" type="button" title="Dates" data-dates="' + l.id + '"><i class="fa-solid fa-calendar-days"></i></button>' : '') + '</div></td></tr>';
      tq += l.shown; tv += l.value; units[it.uom] = 1;
    });
    body.innerHTML = h;
    document.getElementById('lotEmpty').hidden = shown.length > 0;
    table.tFoot.hidden = !shown.length;
    document.getElementById('lotCount').textContent = shown.length + ' number' + (shown.length === 1 ? '' : 's') + (shown.length > 1500 ? ' (first 1,500 shown; use the filters)' : '');
    document.getElementById('lotQty').textContent = Object.keys(units).length === 1 ? INV.qty(tq) + ' ' + Object.keys(units)[0] : '';
    document.getElementById('lotValue').textContent = NPA.money(tv, sym);
    document.getElementById('lotSub').innerHTML = month ? 'Expiring in ' + NPA.esc(month) + ' · <a href="#" id="lotMonthOff">show all months</a>' : 'Click a number to see its history.';
    var off = document.getElementById('lotMonthOff'); if (off) off.addEventListener('click', function (e) { e.preventDefault(); month = ''; render(); chart(); });
    table.querySelectorAll('th[data-sort]').forEach(function (th) { th.style.color = th.dataset.sort === sort.key ? '#4338ca' : ''; });
  }
  function chart() {
    var by = {}, max = 0, keys = [], d = new Date(today.slice(0, 7) + '-01T00:00:00');
    for (var i = 0; i < 12; i++) { keys.push(d.toISOString().slice(0, 7)); d.setMonth(d.getMonth() + 1); }
    lots.forEach(function (l) { if (!l.exp || l.q <= .0005 || (itemSel.value && String(l.item) !== itemSel.value)) return; var k = l.exp < today ? 'expired' : l.exp.slice(0, 7); if (k !== 'expired' && keys.indexOf(k) < 0) return; by[k] = (by[k] || 0) + l.q * items[l.item].avg; });
    var all = ['expired'].concat(keys); all.forEach(function (k) { max = Math.max(max, by[k] || 0); });
    document.getElementById('lotExpiryCard').hidden = !max;
    if (!max) return;
    document.getElementById('lotChart').innerHTML = all.map(function (k) {
      var v = by[k] || 0, hgt = Math.max(v ? 6 : 2, Math.round(v / max * 110)), lab = k === 'expired' ? 'Expired' : new Date(k + '-01T00:00:00').toLocaleString('en-GB', {month: 'short'}) + (k.slice(5) === '01' ? ' ' + k.slice(2, 4) : '');
      return '<button type="button" data-month="' + k + '" title="' + NPA.esc(lab + ': ' + NPA.money(v, sym)) + '" style="flex:1;min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;gap:4px;border:0;background:none;cursor:' + (v ? 'pointer' : 'default') + ';padding:0">' +
        '<span style="font-size:10.5px;color:#64748b;white-space:nowrap">' + (v ? NPA.money(v, '').replace(/\.\d+$/, '') : '') + '</span><span style="display:block;width:100%;max-width:46px;height:' + hgt + 'px;border-radius:8px 8px 3px 3px;background:' + (k === 'expired' ? '#ef4444' : k === month ? '#4338ca' : (k <= keys[1] ? '#f59e0b' : '#a5b4fc')) + '"></span><span style="font-size:11px;font-weight:700;color:#475569">' + lab + '</span></button>';
    }).join('');
    document.querySelectorAll('#lotChart [data-month]').forEach(function (b) { b.addEventListener('click', function () {
      if (b.dataset.month === 'expired') { month = ''; document.querySelector('[name=lot_state][value=expired]').checked = true; }
      else { month = month === b.dataset.month ? '' : b.dataset.month; document.querySelector('[name=lot_state][value=in]').checked = true; }
      render(); chart();
    }); });
  }
  body.addEventListener('click', function (e) {
    var t = e.target.closest('[data-trace]'), dt = e.target.closest('[data-dates]');
    if (t) { e.preventDefault(); INV.trace(t.dataset.trace); }
    if (dt) {
      var l = lots.find(function (x) { return String(x.id) === dt.dataset.dates; }), f = document.getElementById('lotDatesForm');
      f.lot_id.value = l.id; f.mfg_date.value = l.mfg || ''; f.expiry_date.value = l.exp || '';
      document.getElementById('lotDatesSub').textContent = items[l.item].name + ', batch ' + l.no + '. The number itself cannot change once used.';
      NPA.modal('lotDatesWrap', {title: 'Batch dates', width: 520});
    }
  });
  var df = document.getElementById('lotDatesForm'); if (df) NPA.bindForm(df, 'inv.lot.save', page, {successTitle: 'Dates saved'});
  table.querySelectorAll('th[data-sort]').forEach(function (th) { th.addEventListener('click', function () { sort.dir = sort.key === th.dataset.sort ? -sort.dir : 1; sort.key = th.dataset.sort; render(); }); });
  [find, itemSel, whSel].forEach(function (el) { el.addEventListener('input', function () { render(); if (el === itemSel) chart(); }); });
  document.querySelectorAll('[name=lot_state]').forEach(function (r) { r.addEventListener('change', function () { month = ''; render(); chart(); }); });
  // A scanner types the number and presses Enter: open its history straight away when it matches exactly one.
  find.addEventListener('keydown', function (e) { if (e.key !== 'Enter') return; e.preventDefault(); var v = find.value.trim().toLowerCase(), hit = lots.filter(function (l) { return l.no.toLowerCase() === v; }); if (hit.length === 1) INV.trace(hit[0].id); });
  document.getElementById('lotCsv').addEventListener('click', function () {
    var csv = [['Item code', 'Item', 'Tracking', 'Batch / serial', 'Warehouses', 'Quantity', 'Unit', 'Made', 'Expires', 'Value']].concat(shown.map(function (l) { var it = items[l.item]; return [it.code, it.name, it.track, l.no, Object.keys(l.wh).filter(function (w) { return l.wh[w] > .0005; }).map(function (w) { return whs[w] + ' ' + l.wh[w]; }).join('; '), l.shown, it.uom, l.mfg || '', l.exp || '', l.value.toFixed(2)]; }));
    var blob = new Blob(['﻿' + csv.map(function (r) { return r.map(function (c) { c = String(c == null ? '' : c); return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(','); }).join('\r\n')], {type: 'text/csv'});
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'batches-serials-' + today + '.csv'; a.click();
  });
  render(); chart();
}());
</script>
    <?php
    acc_end();
}

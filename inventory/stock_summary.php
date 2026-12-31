<?php

declare(strict_types=1);

// Inventory step 5: Stock Summary (Tally "Stock Summary" / godown summary): quantity per warehouse, weighted average
// cost and value as at a date, with reorder alerts. CSV export follows finance.reports.export.

require_once __DIR__ . '/inv_lib.php';
require_once __DIR__ . '/inv_ui.php';

if (acc_page_start($pdo, 'stock_summary')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('stock_summary', 'Stock <em>summary</em>', 'Stock on hand and its value.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $asAt = acc_valid_date((string) ($_GET['as_at'] ?? '')) ?? date('Y-m-d');
    $warehouses = inv_warehouses($pdo, $cid);
    $whFilter = (int) ($_GET['wh'] ?? 0);
    if (!isset($warehouses[$whFilter])) $whFilter = 0;
    $onlyStock = ($_GET['all'] ?? '') !== '1';
    $items = inv_items($pdo, $cid, false, $asAt);
    $matrix = inv_qty_matrix($pdo, $cid, $asAt);
    $cols = $whFilter ? [$whFilter => $warehouses[$whFilter]] : array_filter($warehouses, static fn ($w) => (int) $w['is_active'] === 1 || array_filter(array_column($matrix, (int) $w['warehouse_id'])));

    $rows = [];
    $totals = ['value' => 0.0, 'by' => []];
    foreach ($items as $id => $i) {
        $qty = $whFilter ? ($matrix[$id][$whFilter] ?? 0.0) : $i['qty'];
        if ($onlyStock && abs($qty) < 0.0005 && !$i['below_reorder']) continue;
        if (!$onlyStock && (int) $i['is_active'] !== 1 && abs($qty) < 0.0005) continue;
        $value = round($qty * $i['avg_cost'], 2);
        $i['shown_qty'] = $qty;
        $i['shown_value'] = $value;
        $i['low'] = (float) $i['reorder_level'] > 0 && $i['qty'] < (float) $i['reorder_level'];
        $rows[] = $i;
        $totals['value'] += $value;
        foreach ($cols as $whId => $_) {
            $totals['by'][$whId] = ($totals['by'][$whId] ?? 0) + ($matrix[$id][$whId] ?? 0) * $i['avg_cost'];
        }
    }
    $low = array_values(array_filter($items, static fn ($i) => (int) $i['is_active'] === 1 && (float) $i['reorder_level'] > 0 && $i['qty'] < (float) $i['reorder_level']));
    $canExport = acc_allowed($pdo, 'finance.reports.export');

    inv_assets();
    acc_hero('stock_summary', 'Stock <em>summary</em>',
        'What is on hand in each warehouse and what it is worth at weighted average cost, as at any date. Items below their reorder level are flagged.',
        $company,
        [
            ['icon' => 'fa-coins', 'label' => 'Stock value', 'value' => acc_money($totals['value'], $sym), 'note' => ($whFilter ? $warehouses[$whFilter]['name'] : 'All warehouses') . ', ' . acc_date($asAt)],
            ['icon' => 'fa-boxes-stacked', 'label' => 'Items listed', 'value' => (string) count($rows)],
            ['icon' => 'fa-triangle-exclamation', 'label' => 'Below reorder level', 'value' => (string) count($low), 'tone' => $low ? 'bad' : 'good'],
        ],
        ($canExport ? '<button class="npa-btn glass" type="button" id="invSsCsv"><i class="fa-solid fa-file-csv"></i> CSV</button><button class="npa-btn glass" type="button" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>' : '')
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Stock on hand</h2><p>Value = quantity x weighted average cost of the item. Click an item for its movements.</p></div>
    <form class="npa-toolbar npa-noprint" id="invSsFilter" data-no-ajax="true">
      <input type="date" name="as_at" value="<?= e($asAt) ?>" title="As at">
      <select name="wh"><option value="0">All warehouses</option><?= inv_warehouse_options($warehouses, $whFilter, false) ?></select>
      <label class="npa-check"><input type="checkbox" name="all" value="1"<?= $onlyStock ? '' : ' checked' ?>> Include items with no stock</label>
      <button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i> Show</button></form></div>
  <?php if (!$rows) : ?>
    <div class="npa-empty"><i class="fa-solid fa-boxes-stacked"></i><b>No stock as at <?= e(acc_date($asAt)) ?></b><span>Add opening stock on Stock Items, or receive goods from a supplier.</span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="invSsTable">
    <thead><tr><th>Item</th><th>Unit</th><?php if (!$whFilter && count($cols) > 1) : foreach ($cols as $w) : ?><th class="r"><?= e($w['name']) ?></th><?php endforeach; endif; ?><th class="r">Quantity</th><th class="r">Avg cost</th><th class="r">Value</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i) : ?>
      <tr><td><a href="#" data-ledger="<?= (int) $i['item_id'] ?>"><span class="npa-code"><?= e($i['code']) ?></span> <b><?= e($i['name']) ?></b></a><div class="muted" style="font-size:12px"><?= e((string) ($i['category'] ?: '')) ?></div></td>
        <td><?= e($i['uom_code']) ?></td>
        <?php if (!$whFilter && count($cols) > 1) : foreach ($cols as $whId => $w) : $q = $matrix[(int) $i['item_id']][$whId] ?? 0; ?><td class="r num<?= abs($q) < 0.0005 ? ' muted' : '' ?>"><?= abs($q) < 0.0005 ? '·' : inv_qty($q) ?></td><?php endforeach; endif; ?>
        <td class="r num strong"><?= inv_qty($i['shown_qty']) ?></td>
        <td class="r num"><?= e(acc_money($i['avg_cost'], $sym)) ?></td>
        <td class="r num strong"><?= e(acc_money($i['shown_value'], $sym)) ?></td>
        <td><?= $i['qty'] <= 0 ? '<span class="inv-chip out">Out of stock</span>' : ($i['low'] ? '<span class="inv-chip low">Reorder (' . inv_qty($i['reorder_level']) . ')</span>' : '<span class="inv-chip ok">OK</span>') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><td colspan="2">Total</td><?php if (!$whFilter && count($cols) > 1) : foreach ($cols as $whId => $w) : ?><td class="r num"><?= e(acc_money($totals['by'][$whId] ?? 0, $sym)) ?></td><?php endforeach; endif; ?><td></td><td></td><td class="r num"><?= e(acc_money($totals['value'], $sym)) ?></td><td></td></tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($low) : ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Reorder list</h2><p>Active items below their reorder level today. Raise a purchase order for these.</p></div>
    <?php if (acc_allowed($pdo, 'procurement.purchase_orders.create')) : ?><a class="npa-btn sm npa-noprint" href="#" data-load-page="procurement/purchase_orders.php"><i class="fa-solid fa-file-signature"></i> Purchase orders</a><?php endif; ?></div>
  <div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">On hand</th><th class="r">Reorder level</th><th class="r">Short by</th><th class="r">Last cost</th></tr></thead><tbody>
    <?php foreach ($low as $i) : ?><tr><td><span class="npa-code"><?= e($i['code']) ?></span> <?= e($i['name']) ?></td><td class="r num"><?= inv_qty($i['qty']) ?> <?= e($i['uom_code']) ?></td><td class="r num"><?= inv_qty($i['reorder_level']) ?></td><td class="r num strong" style="color:#c2410c"><?= inv_qty((float) $i['reorder_level'] - $i['qty']) ?></td><td class="r num"><?= e(acc_money($i['purchase_price'], $sym)) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<script>
(function () {
  var page = 'inventory/stock_summary.php';
  document.getElementById('invSsFilter').addEventListener('submit', function (e) { e.preventDefault(); var p = {as_at: this.as_at.value, wh: this.wh.value}; if (this.all.checked) p.all = '1'; NPA.reload(page, p); });
  document.querySelectorAll('[data-ledger]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); INV.ledger(a.dataset.ledger); }); });
  var csv = document.getElementById('invSsCsv'), table = document.getElementById('invSsTable');
  if (csv && table) csv.addEventListener('click', function () {
    var out = [];
    table.querySelectorAll('tr').forEach(function (tr) { out.push(Array.from(tr.children).map(function (c) { return '"' + c.innerText.replace(/\s+/g, ' ').trim().replace(/"/g, '""') + '"'; }).join(',')); });
    var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['﻿' + out.join('\r\n')], {type: 'text/csv'})); a.download = 'stock-summary-<?= e($asAt) ?>.csv'; a.click();
  });
}());
</script>
    <?php
    acc_end();
}

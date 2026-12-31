<?php

declare(strict_types=1);

// Inventory step 2: Warehouses (Tally "godowns"): every stock movement happens in a warehouse.

require_once __DIR__ . '/inv_lib.php';
require_once __DIR__ . '/inv_ui.php';

if (acc_page_start($pdo, 'warehouses')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('warehouses', 'Ware<em>houses</em>', 'Where your stock is kept.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canManage = acc_allowed($pdo, 'inventory.warehouses.manage');
    $warehouses = inv_warehouses($pdo, $cid);
    $items = inv_items($pdo, $cid);
    $matrix = inv_qty_matrix($pdo, $cid);
    $stats = [];
    foreach ($matrix as $itemId => $byWh) {
        foreach ($byWh as $whId => $q) {
            if (abs($q) < 0.0005) continue;
            $stats[$whId] ??= ['items' => 0, 'value' => 0.0];
            $stats[$whId]['items']++;
            $stats[$whId]['value'] += $q * (float) ($items[$itemId]['avg_cost'] ?? 0);
        }
    }
    $last = $pdo->prepare('SELECT warehouse_id, MAX(move_date) d FROM np_stock_move WHERE company_id = ? GROUP BY warehouse_id');
    $last->execute([$cid]);
    $lastMove = array_column($last->fetchAll(), 'd', 'warehouse_id');
    $total = array_sum(array_column($stats, 'value'));

    inv_assets();
    acc_hero('warehouses', 'Ware<em>houses</em>',
        'Stores, shops, yards or vans where stock is kept. Goods are received into a warehouse, sold from one, and moved between them with a transfer.',
        $company,
        [
            ['icon' => 'fa-warehouse', 'label' => 'Warehouses', 'value' => (string) count($warehouses), 'note' => count(array_filter($warehouses, static fn ($w) => (int) $w['is_active'] === 1)) . ' active'],
            ['icon' => 'fa-coins', 'label' => 'Stock value', 'value' => acc_money($total, $sym), 'note' => 'All warehouses'],
            ['icon' => 'fa-boxes-stacked', 'label' => 'Items in stock', 'value' => (string) count(array_filter($items, static fn ($i) => $i['qty'] > 0))],
        ],
        $canManage ? '<button class="npa-btn gold" type="button" data-wh-new><i class="fa-solid fa-plus"></i> New warehouse</button>' : ''
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Warehouses</h2><p>Value is quantity on hand at each item's weighted average cost.</p></div></div>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Warehouse</th><th>Address</th><th class="r">Items held</th><th class="r">Stock value</th><th class="r">Share</th><th>Last movement</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($warehouses as $w) :
        $active = (int) $w['is_active'] === 1;
        $s = $stats[(int) $w['warehouse_id']] ?? ['items' => 0, 'value' => 0.0];
        $payload = e(json_encode(array_intersect_key($w, array_flip(['warehouse_id', 'code', 'name', 'address'])))); ?>
      <tr<?= $active ? '' : ' style="opacity:.55"' ?>>
        <td><span class="npa-code"><?= e($w['code']) ?></span> <b><?= e($w['name']) ?></b><?= $active ? '' : ' <span class="npa-badge warn">Inactive</span>' ?></td>
        <td class="muted"><?= e((string) ($w['address'] ?? '')) ?></td>
        <td class="r num"><?= (int) $s['items'] ?></td>
        <td class="r num strong"><?= e(acc_money($s['value'], $sym)) ?></td>
        <td class="r num"><?= $total > 0 ? number_format($s['value'] / $total * 100, 1) . '%' : '' ?></td>
        <td class="num"><?= e(acc_date($lastMove[$w['warehouse_id']] ?? null)) ?: '<span class="muted">None</span>' ?></td>
        <td><div class="npa-row-actions">
          <a class="npa-btn ghost sm icon" title="Stock in this warehouse" href="#" data-wh="<?= (int) $w['warehouse_id'] ?>"><i class="fa-solid fa-chart-column"></i></a>
          <?php if ($canManage) : ?>
          <button class="npa-btn ghost sm icon" type="button" title="Edit" data-edit="<?= $payload ?>"><i class="fa-solid fa-pen"></i></button>
          <button class="npa-btn ghost sm icon" type="button" title="<?= $active ? 'Deactivate' : 'Activate' ?>" data-toggle="<?= (int) $w['warehouse_id'] ?>"><i class="fa-solid <?= $active ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php if ($canManage) : ?>
<div id="invWhWrap" hidden>
  <form id="invWhForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="warehouse_id" value="0">
    <div class="npa-field"><label>Code <span class="req">*</span></label><input name="code" maxlength="20" required placeholder="e.g. KANO-1"></div>
    <div class="npa-field"><label>Name <span class="req">*</span></label><input name="name" maxlength="120" required placeholder="e.g. Kano Shop"></div>
    <div class="npa-field full"><label>Address</label><input name="address" maxlength="255"></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save warehouse</button></div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'inventory/warehouses.php';
  document.querySelectorAll('[data-wh]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); NPA.reload('inventory/stock_summary.php', {wh: a.dataset.wh}); }); });
  var form = document.getElementById('invWhForm');
  if (!form) return;
  NPA.bindForm(form, 'inv.warehouse.save', page, {sound: function () { return Number(form.warehouse_id.value) === 0; }});
  function resetForm() { form.reset(); form.warehouse_id.value = 0; }
  document.querySelectorAll('[data-wh-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('invWhWrap', {title: 'New warehouse', width: 620, onClose: resetForm}); }); });
  document.querySelectorAll('[data-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var w = JSON.parse(b.dataset.edit); resetForm();
      Object.keys(w).forEach(function (k) { if (form[k]) form[k].value = w[k] == null ? '' : w[k]; });
      NPA.modal('invWhWrap', {title: 'Edit ' + w.name, width: 620, onClose: resetForm});
    });
  });
  document.querySelectorAll('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('inv.warehouse.toggle', {warehouse_id: b.dataset.toggle}, {title: 'Change this warehouse?', text: 'An inactive warehouse cannot receive or send stock.', button: 'Yes, change', page: page, sound: false, doneTitle: 'Updated'}); });
  });
}());
</script>
    <?php
    acc_end();
}

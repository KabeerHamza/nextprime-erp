<?php

declare(strict_types=1);

// Inventory step 3: Stock Transfers between warehouses (Tally "stock journal / transfer"). Value moves with the goods
// at weighted average cost, so the item's total value is unchanged.

require_once __DIR__ . '/inv_lib.php';
require_once __DIR__ . '/inv_ui.php';

if (acc_page_start($pdo, 'stock_transfers')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('stock_transfers', 'Stock <em>transfers</em>', 'Move stock between warehouses.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canCreate = acc_allowed($pdo, 'inventory.transfers.create');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01', strtotime('-2 months'));
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $warehouses = inv_warehouses($pdo, $cid, true);
    $items = inv_items($pdo, $cid, true);
    $matrix = inv_qty_matrix($pdo, $cid);

    $list = $pdo->prepare(
        "SELECT t.*, f.name AS from_name, w.name AS to_name, s.staffname,
                (SELECT COUNT(*) FROM np_stock_move m WHERE m.source_type = 'Transfer' AND m.source_id = t.transfer_id AND m.qty > 0) AS line_count,
                (SELECT ROUND(SUM(m.qty * m.rate), 2) FROM np_stock_move m WHERE m.source_type = 'Transfer' AND m.source_id = t.transfer_id AND m.qty > 0) AS value
         FROM np_stock_transfer t JOIN np_warehouse f ON f.warehouse_id = t.from_warehouse_id JOIN np_warehouse w ON w.warehouse_id = t.to_warehouse_id
         LEFT JOIN staff s ON s.staffID = t.created_by
         WHERE t.company_id = ? AND t.transfer_date BETWEEN ? AND ? ORDER BY t.transfer_date DESC, t.transfer_id DESC"
    );
    $list->execute([$cid, $from, $to]);
    $transfers = $list->fetchAll();
    $canTransfer = count($warehouses) >= 2 && $items;

    inv_assets();
    acc_hero('stock_transfers', 'Stock <em>transfers</em>',
        'Move goods from one warehouse to another, for example from the main store to a shop. Nothing is posted to the books; the stock follows the goods at their average cost.',
        $company,
        [
            ['icon' => 'fa-right-left', 'label' => 'Transfers', 'value' => (string) count($transfers), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-coins', 'label' => 'Value moved', 'value' => acc_money(array_sum(array_column($transfers, 'value')), $sym)],
            ['icon' => 'fa-warehouse', 'label' => 'Warehouses', 'value' => (string) count($warehouses)],
        ],
        $canCreate && $canTransfer ? '<button class="npa-btn gold" type="button" data-st-new><i class="fa-solid fa-plus"></i> New transfer</button>' : ''
    );

    if (!$canTransfer) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-circle-info"></i>
  <b><?= count($warehouses) < 2 ? 'Add a second warehouse first' : 'Add stock items first' ?></b>
  <span><?= count($warehouses) < 2 ? 'A transfer moves stock between two warehouses.' : 'Only stock items can be transferred.' ?></span>
  <a class="npa-btn" href="#" data-load-page="<?= count($warehouses) < 2 ? 'inventory/warehouses.php' : 'inventory/items.php' ?>" style="margin-top:8px"><i class="fa-solid fa-arrow-right"></i> Go there</a></div></div>
    <?php elseif ($canCreate) : ?>
<div id="invStWrap" hidden>
  <p class="npa-modal-sub">The number (ST-...) is given when you save. Available shows what the "from" warehouse holds now.</p>
  <form id="invStForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-form">
      <div class="npa-field"><label>From <span class="req">*</span></label><select name="from_warehouse_id" id="invStFrom" required><?= inv_warehouse_options($warehouses) ?></select></div>
      <div class="npa-field"><label>To <span class="req">*</span></label><select name="to_warehouse_id" id="invStTo" required><?= inv_warehouse_options($warehouses, (int) array_keys($warehouses)[1]) ?></select></div>
      <div class="npa-field"><label>Date <span class="req">*</span></label><input type="date" name="transfer_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field"><label>Notes</label><input name="notes" maxlength="255" placeholder="e.g. Restock Kano shop"></div>
    </div>
    <div class="npa-table-wrap" style="margin-top:16px"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r" style="width:120px">Available</th><th class="r" style="width:150px">Quantity</th><th style="width:44px"></th></tr></thead><tbody id="invStLines"></tbody></table></div>
    <button class="npa-btn ghost sm" type="button" id="invStAdd" style="margin-top:10px"><i class="fa-solid fa-plus"></i> Add line</button>
    <div class="inv-total"><div><small>Lines</small><b id="invStCount">0</b></div><div><small>Value moved</small><b id="invStValue"><?= e(acc_money(0, $sym)) ?></b></div>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Transfer stock</button></div>
  </form>
  <template id="invStRow"><tr>
    <td><select name="item_id[]"><option value="">Choose an item</option><?= inv_item_options($items) ?></select></td>
    <td class="r num muted" data-avail>—</td>
    <td><input name="qty[]" class="right" inputmode="decimal" placeholder="0"></td>
    <td><button type="button" class="rm" data-rm title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
  </tr></template>
</div>
    <?php endif; ?>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Transfers</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?></p></div>
    <div class="npa-bar"><form class="npa-toolbar" id="invStFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
</div></div>
  <?php if (!$transfers) : ?>
    <div class="npa-empty"><i class="fa-solid fa-right-left"></i><b>No transfers in this period</b></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Transfer</th><th>From</th><th>To</th><th class="r">Lines</th><th class="r">Value</th><th>By</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($transfers as $t) : ?>
      <tr><td><a href="#" data-view="<?= (int) $t['transfer_id'] ?>"><span class="npa-code"><?= e($t['transfer_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($t['transfer_date'])) ?></div></td>
        <td><?= e($t['from_name']) ?></td><td><?= e($t['to_name']) ?><?= $t['notes'] ? '<div class="muted" style="font-size:12px">' . e($t['notes']) . '</div>' : '' ?></td>
        <td class="r num"><?= (int) $t['line_count'] ?></td><td class="r num strong"><?= e(acc_money($t['value'], $sym)) ?></td>
        <td class="muted"><?= e((string) ($t['staffname'] ?? $t['created_by'])) ?></td>
        <td><div class="npa-row-actions"><button class="npa-btn ghost sm icon" type="button" title="View" data-view="<?= (int) $t['transfer_id'] ?>"><i class="fa-solid fa-eye"></i></button></div></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(function () {
  var page = 'inventory/stock_transfers.php', sym = <?= json_encode($sym) ?>, stock = <?= json_encode((object) $matrix) ?>;
  document.getElementById('invStFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });
  document.querySelectorAll('[data-view]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.preventDefault();
      NPA.post('inv.transfer.get', {transfer_id: b.dataset.view}).then(function (res) {
        if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
        var t = res.transfer, h = '<div class="npa-kv"><div><small>Date</small><b>' + NPA.date(t.transfer_date) + '</b></div><div><small>From</small><b>' + NPA.esc(t.from_name) + '</b></div><div><small>To</small><b>' + NPA.esc(t.to_name) + '</b></div></div>';
        h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">Quantity</th><th class="r">Cost / unit</th><th class="r">Value</th></tr></thead><tbody>';
        var total = 0;
        res.lines.forEach(function (l) { var v = Number(l.qty) * Number(l.rate); total += v; h += '<tr><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + INV.lotsText(l.lots_text) + '</td><td class="r num">' + INV.qty(l.qty) + ' ' + NPA.esc(l.uom) + '</td><td class="r num">' + NPA.money(l.rate, res.symbol) + '</td><td class="r num">' + NPA.money(v, res.symbol) + '</td></tr>'; });
        h += '</tbody><tfoot><tr><td colspan="3">Total</td><td class="r num">' + NPA.money(total, res.symbol) + '</td></tr></tfoot></table></div>';
        if (t.notes) h += '<div class="npa-note" style="margin-top:12px"><i class="fa-solid fa-quote-left"></i><span>' + NPA.esc(t.notes) + '</span></div>';
        NPA.openDialog('Stock transfer', t.transfer_no, 'By ' + (t.staffname || t.created_by || 'staff'), h);
      });
    });
  });

  var form = document.getElementById('invStForm');
  if (!form) return;
  var body = document.getElementById('invStLines'), fromSel = document.getElementById('invStFrom'), toSel = document.getElementById('invStTo');
  function calc() {
    var n = 0, value = 0, wh = fromSel.value;
    body.querySelectorAll('tr').forEach(function (tr) {
      var sel = tr.querySelector('select'), opt = sel.selectedOptions[0], cell = tr.querySelector('[data-avail]'), q = INV.num(tr.querySelector('[name="qty[]"]').value);
      if (!sel.value) { cell.textContent = '—'; return; }
      var have = (stock[sel.value] || {})[wh] || 0;
      cell.innerHTML = INV.qty(have) + ' ' + NPA.esc(opt.dataset.uom);
      cell.style.color = q > have + .0005 ? '#dc2626' : '';
      if (q > 0) { n++; value += q * Number(opt.dataset.avg || 0); }
    });
    document.getElementById('invStCount').textContent = n;
    document.getElementById('invStValue').textContent = NPA.money(value, sym);
  }
  var editor = INV.lines(body, document.getElementById('invStRow'), document.getElementById('invStAdd'), calc);
  // Batch / serial items: choose what moves, or leave it to "earliest expiry first" (the same numbers arrive at the other end).
  var lots = INV.lots(body, {mode: 'out', allowExpired: true, item: function (tr) { return tr.querySelector('select'); }, warehouse: function () { return fromSel.value; }});
  fromSel.addEventListener('change', function () { calc(); lots.refresh(); });
  NPA.bindForm(form, 'inv.transfer.save', page, {
    posting: true, successTitle: 'Stock transferred',
    validate: function () {
      if (fromSel.value === toSel.value) return 'Choose two different warehouses.';
      var bad = null, any = false;
      body.querySelectorAll('tr').forEach(function (tr) {
        var sel = tr.querySelector('select'), q = INV.num(tr.querySelector('[name="qty[]"]').value);
        if (!sel.value && !q) return;
        if (!sel.value) bad = 'Choose an item on every line that has a quantity.';
        else if (q <= 0) bad = 'Enter the quantity for ' + sel.selectedOptions[0].dataset.name + '.';
        else if (q > ((stock[sel.value] || {})[fromSel.value] || 0) + .0005) bad = 'Not enough ' + sel.selectedOptions[0].dataset.name + ' in ' + fromSel.selectedOptions[0].textContent + '.';
        any = true;
      });
      return bad || (any ? lots.check() : 'Add at least one item to move.');
    }
  });
  function resetForm() { form.reset(); editor.clear(); editor.add(); editor.add(); lots.reset(); calc(); }
  resetForm();
  document.querySelectorAll('[data-st-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('invStWrap', {title: 'New stock transfer', width: 820, onClose: resetForm}); }); });
}());
</script>
    <?php
    acc_end();
}

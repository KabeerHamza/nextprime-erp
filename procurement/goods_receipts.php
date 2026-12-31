<?php

declare(strict_types=1);

// Procurement step 3: Goods Receipts (GRN, Tally "Receipt Note"). Goods come into a warehouse at the order price,
// either against an approved purchase order (up to what is outstanding) or directly from a supplier.

require_once __DIR__ . '/proc_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

if (acc_page_start($pdo, 'goods_receipts')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('goods_receipts', 'Goods <em>receipts</em>', 'Goods received from suppliers.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canCreate = acc_allowed($pdo, 'procurement.receipts.create');
    $canReverse = acc_allowed($pdo, 'procurement.receipts.reverse');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01', strtotime('-2 months'));
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $suppliers = proc_suppliers($pdo, $cid, true);
    $warehouses = inv_warehouses($pdo, $cid, true);
    $items = inv_items($pdo, $cid, true);
    $openPo = $pdo->prepare("SELECT p.po_id, p.po_no, p.po_date, p.warehouse_id, s.name AS supplier_name FROM np_purchase_order p JOIN np_supplier s ON s.supplier_id = p.supplier_id WHERE p.company_id = ? AND p.status IN ('Approved', 'Partly received') ORDER BY p.po_date, p.po_id");
    $openPo->execute([$cid]);
    $openPos = $openPo->fetchAll();

    $list = $pdo->prepare(
        "SELECT g.*, s.name AS supplier_name, w.name AS warehouse_name, p.po_no, v.voucher_no AS bill_no, c.staffname,
                (SELECT ROUND(SUM(l.quantity * l.rate), 2) FROM np_grn_line l WHERE l.grn_id = g.grn_id) AS value
         FROM np_grn g JOIN np_supplier s ON s.supplier_id = g.supplier_id JOIN np_warehouse w ON w.warehouse_id = g.warehouse_id
         LEFT JOIN np_purchase_order p ON p.po_id = g.po_id LEFT JOIN np_voucher v ON v.voucher_id = g.bill_voucher_id LEFT JOIN staff c ON c.staffID = g.created_by
         WHERE g.company_id = ? AND g.grn_date BETWEEN ? AND ? ORDER BY g.grn_date DESC, g.grn_id DESC"
    );
    $list->execute([$cid, $from, $to]);
    $grns = $list->fetchAll();
    $unbilled = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM((SELECT SUM(l.quantity * l.rate) FROM np_grn_line l WHERE l.grn_id = g.grn_id)), 0) FROM np_grn g WHERE g.company_id = ? AND g.status = 'Posted' AND g.bill_voucher_id IS NULL");
    $unbilled->execute([$cid]);
    [$unbilledCount, $unbilledValue] = $unbilled->fetch(PDO::FETCH_NUM);
    $ready = $suppliers && $warehouses && $items;

    inv_assets();
    acc_hero('goods_receipts', 'Goods <em>receipts</em>',
        'Record goods as they arrive. They enter stock in the warehouse straight away at the order price; the supplier\'s bill is posted later on Purchase Invoices.',
        $company,
        [
            ['icon' => 'fa-dolly', 'label' => 'Receipts', 'value' => (string) count(array_filter($grns, static fn ($g) => $g['status'] === 'Posted')), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-file-signature', 'label' => 'Orders to receive', 'value' => (string) count($openPos)],
            ['icon' => 'fa-file-circle-exclamation', 'label' => 'Received, not billed', 'value' => acc_money((float) $unbilledValue, $sym), 'note' => (int) $unbilledCount . ' receipt' . ((int) $unbilledCount === 1 ? '' : 's'), 'tone' => (int) $unbilledCount ? 'bad' : 'good'],
        ],
        $canCreate && $ready ? '<button class="npa-btn gold" type="button" data-grn-new><i class="fa-solid fa-plus"></i> Receive goods</button>' : ''
    );

    if ($canCreate && $ready) : ?>
<div id="prGrnWrap" hidden>
  <form id="prGrnForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-seg" style="margin-bottom:14px"><label><input type="radio" name="mode" value="po" checked><span>Against an order</span></label><label><input type="radio" name="mode" value="direct"><span>Direct, no order</span></label></div>
    <div class="npa-form">
      <div class="npa-field full" data-mode="po"><label>Purchase order <span class="req">*</span></label><select name="po_id" id="prGrnPo"><option value="">Choose an approved order</option>
        <?php foreach ($openPos as $p) : ?><option value="<?= (int) $p['po_id'] ?>" data-wh="<?= (int) $p['warehouse_id'] ?>"><?= e($p['po_no'] . ' · ' . $p['supplier_name'] . ' · ' . acc_date($p['po_date'])) ?></option><?php endforeach; ?></select>
        <?php if (!$openPos) : ?><small>No approved orders are waiting. Use "Direct, no order", or approve an order first.</small><?php endif; ?></div>
      <div class="npa-field full" data-mode="direct" hidden><label>Supplier <span class="req">*</span></label><select name="supplier_id"><option value="">Choose a supplier</option><?php foreach ($suppliers as $sp) : ?><option value="<?= (int) $sp['supplier_id'] ?>"><?= e($sp['code'] . ' · ' . $sp['name']) ?></option><?php endforeach; ?></select></div>
      <div class="npa-field"><label>Date received <span class="req">*</span></label><input type="date" name="grn_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field"><label>Into warehouse <span class="req">*</span></label><select name="warehouse_id" id="prGrnWh" required><?= inv_warehouse_options($warehouses) ?></select></div>
      <div class="npa-field"><label>Delivery note no.</label><input name="reference" maxlength="100" placeholder="Supplier's delivery note / waybill"></div>
      <div class="npa-field"><label>Notes</label><input name="notes" maxlength="500" placeholder="Condition of goods, driver..."></div>
    </div>
    <div id="prGrnPoLines" data-mode="po" style="margin-top:16px"><div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose an order to see what is still to be delivered.</span></div></div>
    <div data-mode="direct" hidden style="margin-top:16px">
      <div class="npa-table-wrap"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r" style="width:120px">Quantity</th><th class="r" style="width:150px">Rate</th><th class="r" style="width:140px">Amount</th><th style="width:44px"></th></tr></thead><tbody id="prGrnLines"></tbody></table></div>
      <button class="npa-btn ghost sm" type="button" id="prGrnAdd" style="margin-top:10px"><i class="fa-solid fa-plus"></i> Add line</button>
    </div>
    <div class="inv-total"><div><small>Value received</small><b id="prGrnValue"><?= e(acc_money(0, $sym)) ?></b></div>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post goods receipt</button></div>
  </form>
  <template id="prGrnRow"><tr>
    <td><select name="item_id[]"><option value="">Choose an item</option><?= inv_item_options($items) ?></select></td>
    <td><input name="qty[]" class="right" inputmode="decimal" placeholder="0"></td>
    <td><input name="rate[]" data-money class="right" inputmode="decimal" placeholder="0.00"></td>
    <td class="r num strong" data-amt></td>
    <td><button type="button" class="rm" data-rm title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
  </tr></template>
</div>
    <?php elseif (!$ready) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-circle-info"></i><b>Set up suppliers, items and a warehouse first</b><span>Goods are received from a supplier into a warehouse.</span></div></div>
    <?php endif; ?>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Goods receipts</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?>. A receipt can be reversed until it is billed.</p></div>
    <div class="npa-bar"><form class="npa-toolbar" id="prGrnFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
</div></div>
  <?php if (!$grns) : ?>
    <div class="npa-empty"><i class="fa-solid fa-dolly"></i><b>No goods received in this period</b></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Receipt</th><th>Supplier</th><th>Warehouse</th><th class="r">Value</th><th>Bill</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($grns as $g) : $live = $g['status'] === 'Posted'; ?>
      <tr<?= $live ? '' : ' style="opacity:.55"' ?>>
        <td><a href="#" data-view="<?= (int) $g['grn_id'] ?>"><span class="npa-code"><?= e($g['grn_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($g['grn_date'])) ?><?= $g['po_no'] ? ' · ' . e($g['po_no']) : ' · direct' ?></div></td>
        <td><?= e($g['supplier_name']) ?><?= $g['reference'] ? '<div class="muted" style="font-size:12px">DN ' . e($g['reference']) . '</div>' : '' ?></td>
        <td><?= e($g['warehouse_name']) ?></td>
        <td class="r num strong"><?= e(acc_money($g['value'], $sym)) ?></td>
        <td><?= !$live ? '<span class="npa-badge warn">Reversed</span>' : ($g['bill_no'] ? '<span class="npa-badge good">' . e($g['bill_no']) . '</span>' : '<span class="npa-badge info">Not billed</span>') ?></td>
        <td><div class="npa-row-actions">
          <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="procurement/print_doc.php?grn=<?= (int) $g['grn_id'] ?>"><i class="fa-solid fa-print"></i></a>
          <?php if ($live && !$g['bill_no'] && $canReverse) : ?><button class="npa-btn danger sm icon" type="button" title="Reverse" data-reverse="<?= (int) $g['grn_id'] ?>" data-no="<?= e($g['grn_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(function () {
  var page = 'procurement/goods_receipts.php', sym = <?= json_encode($sym) ?>;
  document.getElementById('prGrnFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });
  document.querySelectorAll('[data-reverse]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('proc.grn.reverse', {grn_id: b.dataset.reverse}, {reason: true, danger: true, title: 'Reverse ' + b.dataset.no + '?', text: 'The goods leave stock again and the order reopens for them.', button: 'Reverse it', page: page, doneTitle: 'Reversed'}); });
  });
  document.querySelectorAll('[data-view]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.preventDefault();
      NPA.post('proc.grn.get', {grn_id: b.dataset.view}).then(function (res) {
        if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
        var g = res.grn, s = res.symbol, h = '<div class="npa-kv"><div><small>Supplier</small><b>' + NPA.esc(g.supplier_name) + '</b></div><div><small>Date</small><b>' + NPA.date(g.grn_date) + '</b></div><div><small>Warehouse</small><b>' + NPA.esc(g.warehouse_name) + '</b></div><div><small>Order</small><b>' + NPA.esc(g.po_no || 'Direct') + '</b></div><div><small>Bill</small><b>' + NPA.esc(g.bill_no || (g.status === 'Posted' ? 'Not billed' : '—')) + '</b></div></div>';
        h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">Quantity</th><th class="r">Rate</th><th class="r">Value</th></tr></thead><tbody>';
        g.lines.forEach(function (l) { h += '<tr><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + INV.lotsText(l.lots_text) + '</td><td class="r num">' + INV.qty(l.quantity) + ' ' + NPA.esc(l.uom) + '</td><td class="r num">' + NPA.money(l.rate, s) + '</td><td class="r num">' + NPA.money(Number(l.quantity) * Number(l.rate), s) + '</td></tr>'; });
        h += '</tbody><tfoot><tr><td colspan="3">Total</td><td class="r num">' + NPA.money(g.value, s) + '</td></tr></tfoot></table></div>';
        if (g.status === 'Reversed') h += '<div class="npa-note warn" style="margin-top:12px"><i class="fa-solid fa-rotate-left"></i><span>Reversed on ' + NPA.date(g.reversed_at) + ': ' + NPA.esc(g.reverse_reason || '') + '</span></div>';
        h += '<div style="display:flex;justify-content:flex-end;margin-top:16px"><a class="npa-btn ghost" target="_blank" href="procurement/print_doc.php?grn=' + g.grn_id + '"><i class="fa-solid fa-print"></i> Print</a></div>';
        NPA.openDialog('Goods receipt', g.grn_no, 'Received by ' + (g.created_by_name || g.created_by || 'staff'), h);
      });
    });
  });

  var form = document.getElementById('prGrnForm');
  if (!form) return;
  var poSel = document.getElementById('prGrnPo'), poBox = document.getElementById('prGrnPoLines'), body = document.getElementById('prGrnLines');
  function mode() { return form.querySelector('[name=mode]:checked').value; }
  function calc() {
    var v = 0;
    if (mode() === 'po') poBox.querySelectorAll('[name="qty[]"]').forEach(function (i) { v += INV.num(i.value) * Number(i.dataset.rate); });
    else body.querySelectorAll('tr').forEach(function (tr) { var a = Math.round(INV.num(tr.querySelector('[name="qty[]"]').value) * INV.num(tr.querySelector('[name="rate[]"]').value) * 100) / 100; tr.querySelector('[data-amt]').textContent = a ? NPA.money(a, sym) : ''; v += a; });
    document.getElementById('prGrnValue').textContent = NPA.money(v, sym);
  }
  var editor = INV.lines(body, document.getElementById('prGrnRow'), document.getElementById('prGrnAdd'), calc);
  // Batch / serial numbers of tracked items (v11): one panel per line, in the item cell.
  var directLots = INV.lots(body, {mode: 'in', item: function (tr) { return tr.querySelector('select'); }});
  var poLots = INV.lots(poBox, {mode: 'in', rows: function () { return Array.prototype.filter.call(poBox.querySelectorAll('tbody tr'), function (tr) { return tr.querySelector('[name="qty[]"]'); }); },
    item: function (tr) { return {id: tr.dataset.item, track: tr.dataset.track, exp: tr.dataset.exp === '1', name: tr.dataset.name}; }});
  body.addEventListener('change', function (e) { if (e.target.matches('select')) { var o = e.target.selectedOptions[0], rate = e.target.closest('tr').querySelector('[name="rate[]"]'); if (o && o.value && !INV.num(rate.value) && Number(o.dataset.cost)) rate.value = NPA.moneyText(Number(o.dataset.cost).toFixed(2), true); calc(); } });
  function setMode() {
    var m = mode();
    form.querySelectorAll('[data-mode]').forEach(function (el) { el.hidden = el.dataset.mode !== m; el.querySelectorAll('input,select').forEach(function (f) { f.disabled = el.dataset.mode !== m; }); });
    calc();
  }
  form.querySelectorAll('[name=mode]').forEach(function (r) { r.addEventListener('change', setMode); });
  poBox.addEventListener('input', calc);
  function loadPo() {
    if (!poSel.value) { poBox.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose an order to see what is still to be delivered.</span></div>'; calc(); return; }
    var wh = poSel.selectedOptions[0].dataset.wh; if (wh) document.getElementById('prGrnWh').value = wh;
    poBox.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Loading the order...</span></div>';
    NPA.post('proc.po.get', {po_id: poSel.value}).then(function (res) {
      if (res.status !== 'success') { poBox.innerHTML = '<div class="npa-note bad"><i class="fa-solid fa-triangle-exclamation"></i><span>' + NPA.esc(res.message) + '</span></div>'; return; }
      var h = '<div class="npa-table-wrap"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r">Ordered</th><th class="r">Received</th><th class="r">Outstanding</th><th class="r" style="width:150px">Receive now</th></tr></thead><tbody>';
      res.po.lines.forEach(function (l) {
        var open = Math.max(Number(l.outstanding), 0);
        h += '<tr data-item="' + l.item_id + '" data-track="' + NPA.esc(l.tracking || 'None') + '" data-exp="' + (l.track_expiry || 0) + '" data-name="' + NPA.esc(l.name) + '"><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + '<div class="muted" style="font-size:11.5px">@ ' + NPA.money(l.rate, res.symbol) + '</div></td><td class="r num">' + INV.qty(l.quantity) + ' ' + NPA.esc(l.uom) + '</td><td class="r num">' + INV.qty(l.received_qty) + '</td><td class="r num strong">' + INV.qty(open) + '</td>' +
          '<td>' + (open > 0 ? '<input type="hidden" name="po_line_id[]" value="' + l.line_id + '"><input name="qty[]" class="right" inputmode="decimal" data-rate="' + l.rate + '" data-max="' + open + '" value="' + INV.qty(open).replace(/,/g, '') + '">' : '<span class="inv-chip ok">Received</span>') + '</td></tr>';
      });
      poBox.innerHTML = h + '</tbody></table></div><small class="muted">Filled with everything outstanding. Change a quantity if only part arrived; leave 0 for items not delivered.' + (res.po.lines.some(function (l) { return l.tracking && l.tracking !== 'None'; }) ? ' Items tracked by batch or serial number need those numbers: press the button under the item.' : '') + '</small>';
      poLots.refresh();
      calc();
    });
  }
  poSel.addEventListener('change', loadPo);
  NPA.bindForm(form, 'proc.grn.save', page, {
    posting: true, successTitle: 'Goods received',
    extend: function (d) { if (mode() === 'direct') d.delete('po_id'); },
    validate: function () {
      if (mode() === 'po') {
        if (!poSel.value) return 'Choose the purchase order the goods were delivered against.';
        var over = null, any = false;
        poBox.querySelectorAll('[name="qty[]"]').forEach(function (i) { var q = INV.num(i.value); if (q > 0) any = true; if (q > Number(i.dataset.max) + .0005) over = 'You cannot receive more than is outstanding on the order.'; });
        return over || (any ? poLots.check() : 'Enter the quantity received on at least one line.');
      }
      if (!form.supplier_id.value) return 'Choose the supplier.';
      var bad = null, has = false;
      body.querySelectorAll('tr').forEach(function (tr) { var sel = tr.querySelector('select'), q = INV.num(tr.querySelector('[name="qty[]"]').value), r = INV.num(tr.querySelector('[name="rate[]"]').value); if (!sel.value && !q && !r) return; has = true; if (!sel.value) bad = 'Choose an item on every line.'; else if (q <= 0 || r <= 0) bad = 'Enter the quantity and price for ' + sel.selectedOptions[0].dataset.name + '.'; });
      return bad || (has ? directLots.check() : 'Add at least one item.');
    }
  });
  function resetForm(poId) {
    form.reset(); editor.clear(); editor.add(); editor.add(); directLots.reset(); setMode();
    if (poId) { poSel.value = poId; }
    loadPo();
  }
  function openForm(poId) { resetForm(poId); NPA.modal('prGrnWrap', {title: 'Receive goods', width: 900, onClose: function () { resetForm(); }}); }
  document.querySelectorAll('[data-grn-new]').forEach(function (b) { b.addEventListener('click', function () { openForm(); }); });
  var startPo = <?= (int) ($_GET['po'] ?? 0) ?>;
  if (startPo) setTimeout(function () { openForm(startPo); }, 50);
}());
</script>
    <?php
    acc_end();
}

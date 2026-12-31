<?php

declare(strict_types=1);

// Procurement step 2: Purchase Orders. Draft -> Submitted -> Approved / Rejected (approver is not the maker, SoD-01)
// -> goods received (Partly received / Received). Nothing posts to the books until the supplier's bill.

require_once __DIR__ . '/proc_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

if (acc_page_start($pdo, 'purchase_orders')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('purchase_orders', 'Purchase <em>orders</em>', 'Order goods from suppliers.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canCreate = acc_allowed($pdo, 'procurement.purchase_orders.create');
    $canApprove = acc_allowed($pdo, 'procurement.purchase_orders.approve');
    $suppliers = proc_suppliers($pdo, $cid, true);
    $warehouses = inv_warehouses($pdo, $cid, true);
    $items = inv_items($pdo, $cid, true);
    $status = (string) ($_GET['status'] ?? 'open');
    $filters = ['open' => "p.status IN ('Draft','Submitted','Approved','Partly received','Rejected')", 'Submitted' => "p.status = 'Submitted'", 'closed' => "p.status IN ('Received','Cancelled')", 'all' => '1=1'];
    if (!isset($filters[$status])) $status = 'open';

    $list = $pdo->prepare(
        "SELECT p.*, s.name AS supplier_name, w.name AS warehouse_name, c.staffname AS created_by_name,
                (SELECT SUM(l.quantity) FROM np_po_line l WHERE l.po_id = p.po_id) AS qty_ordered,
                (SELECT SUM(l.received_qty) FROM np_po_line l WHERE l.po_id = p.po_id) AS qty_received
         FROM np_purchase_order p JOIN np_supplier s ON s.supplier_id = p.supplier_id JOIN np_warehouse w ON w.warehouse_id = p.warehouse_id
         LEFT JOIN staff c ON c.staffID = p.created_by
         WHERE p.company_id = ? AND " . $filters[$status] . ' ORDER BY FIELD(p.status, \'Submitted\', \'Draft\', \'Rejected\', \'Approved\', \'Partly received\', \'Received\', \'Cancelled\'), p.po_date DESC, p.po_id DESC LIMIT 300'
    );
    $list->execute([$cid]);
    $orders = $list->fetchAll();
    $sum = $pdo->prepare("SELECT SUM(status = 'Submitted') waiting, SUM(CASE WHEN status IN ('Approved','Partly received') THEN total ELSE 0 END) open_value, SUM(status IN ('Approved','Partly received')) open_count FROM np_purchase_order WHERE company_id = ?");
    $sum->execute([$cid]);
    $s = $sum->fetch();
    $ready = $suppliers && $warehouses && $items;

    inv_assets();
    acc_hero('purchase_orders', 'Purchase <em>orders</em>',
        'Agree what you are buying, from whom and at what price before the goods arrive. An order must be approved by someone other than the person who raised it.',
        $company,
        [
            ['icon' => 'fa-hourglass-half', 'label' => 'Awaiting approval', 'value' => (string) (int) $s['waiting'], 'tone' => (int) $s['waiting'] ? 'bad' : 'good'],
            ['icon' => 'fa-truck-ramp-box', 'label' => 'Approved, not yet received', 'value' => acc_money((float) $s['open_value'], $sym), 'note' => (int) $s['open_count'] . ' order' . ((int) $s['open_count'] === 1 ? '' : 's')],
            ['icon' => 'fa-scale-balanced', 'label' => 'Self-approval', 'value' => (int) $company['allow_self_approval'] === 1 ? 'Allowed' : 'Not allowed', 'note' => 'Company > Security & Controls'],
        ],
        $canCreate && $ready ? '<button class="npa-btn gold" type="button" data-po-new><i class="fa-solid fa-plus"></i> New order</button>' : ''
    );

    if (!$ready) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-circle-info"></i>
  <b><?= !$suppliers ? 'Add a supplier first' : (!$items ? 'Add stock items first' : 'Add a warehouse first') ?></b>
  <span>An order needs a supplier, the items you are buying and the warehouse they go to.</span>
  <a class="npa-btn" href="#" data-load-page="<?= !$suppliers ? 'procurement/suppliers.php' : (!$items ? 'inventory/items.php' : 'inventory/warehouses.php') ?>" style="margin-top:8px"><i class="fa-solid fa-arrow-right"></i> Go there</a></div></div>
    <?php elseif ($canCreate) : ?>
<div id="prPoWrap" hidden>
  <p class="npa-modal-sub" id="prPoSub">Save as a draft to finish later, or submit it for approval now.</p>
  <form id="prPoForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="po_id" value="0"><input type="hidden" name="submit_now" value="0">
    <div class="npa-form">
      <div class="npa-field full"><label>Supplier <span class="req">*</span></label><select name="supplier_id" required><option value="">Choose a supplier</option><?php foreach ($suppliers as $sp) : ?><option value="<?= (int) $sp['supplier_id'] ?>"><?= e($sp['code'] . ' · ' . $sp['name']) ?></option><?php endforeach; ?></select></div>
      <div class="npa-field"><label>Order date <span class="req">*</span></label><input type="date" name="po_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field"><label>Expected delivery</label><input type="date" name="expected_date"></div>
      <div class="npa-field"><label>Deliver to <span class="req">*</span></label><select name="warehouse_id" required><?= inv_warehouse_options($warehouses) ?></select></div>
      <div class="npa-field"><label>Reference</label><input name="reference" maxlength="100" placeholder="Quotation or request no."></div>
    </div>
    <div class="npa-table-wrap" style="margin-top:16px"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r" style="width:120px">Quantity</th><th class="r" style="width:150px">Rate</th><th class="r" style="width:140px">Amount</th><th style="width:44px"></th></tr></thead><tbody id="prPoLines"></tbody></table></div>
    <button class="npa-btn ghost sm" type="button" id="prPoAdd" style="margin-top:10px"><i class="fa-solid fa-plus"></i> Add line</button>
    <div class="npa-form" style="margin-top:14px">
      <div class="npa-field full"><label>Notes to supplier</label><textarea name="notes" maxlength="500" placeholder="Delivery terms, contact on site..."></textarea></div>
      <?php if ((float) $company['vat_rate'] > 0) : ?><div class="full"><label class="npa-check"><input type="checkbox" name="apply_vat" value="1" id="prPoVat"> Add VAT at <?= e(rtrim(rtrim(number_format((float) $company['vat_rate'], 2), '0'), '.')) ?>%</label></div><?php endif; ?>
    </div>
    <div class="inv-total"><div><small>Subtotal</small><b id="prPoSub1"><?= e(acc_money(0, $sym)) ?></b></div><div><small>VAT</small><b id="prPoTax"><?= e(acc_money(0, $sym)) ?></b></div><div><small>Order total</small><b id="prPoTotal"><?= e(acc_money(0, $sym)) ?></b></div>
      <button class="npa-btn ghost" type="submit" data-submit-now="0"><i class="fa-solid fa-floppy-disk"></i> Save draft</button>
      <button class="npa-btn gold" type="submit" data-submit-now="1"><i class="fa-solid fa-paper-plane"></i> Submit for approval</button></div>
  </form>
  <template id="prPoRow"><tr>
    <td><select name="item_id[]"><option value="">Choose an item</option><?= inv_item_options($items) ?></select></td>
    <td><input name="qty[]" class="right" inputmode="decimal" placeholder="0"></td>
    <td><input name="rate[]" data-money class="right" inputmode="decimal" placeholder="0.00"></td>
    <td class="r num strong" data-amt></td>
    <td><button type="button" class="rm" data-rm title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
  </tr></template>
</div>
    <?php endif; ?>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Orders</h2><p>Submitted orders wait for an approver. Approved orders are received on Goods Receipts.</p></div>
    <div class="npa-bar"><div class="npa-seg" id="prPoStatus"><?php foreach (['open' => 'Open', 'Submitted' => 'Awaiting approval', 'closed' => 'Closed', 'all' => 'All'] as $k => $label) : ?><label><input type="radio" name="po_status" value="<?= e($k) ?>"<?= $status === $k ? ' checked' : '' ?>><span><?= e($label) ?></span></label><?php endforeach; ?></div>
</div></div>
  <?php if (!$orders) : ?>
    <div class="npa-empty"><i class="fa-solid fa-file-signature"></i><b>No orders here</b><span>Raise an order to tell a supplier exactly what you want and at what price.</span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Order</th><th>Supplier</th><th>Deliver to</th><th class="r">Received</th><th class="r">Total</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o) : $pct = (float) $o['qty_ordered'] > 0 ? min(100, (float) $o['qty_received'] / (float) $o['qty_ordered'] * 100) : 0; ?>
      <tr<?= $o['status'] === 'Cancelled' ? ' style="opacity:.55"' : '' ?>>
        <td><a href="#" data-view="<?= (int) $o['po_id'] ?>"><span class="npa-code"><?= e($o['po_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($o['po_date'])) ?> · <?= e((string) ($o['created_by_name'] ?? $o['created_by'])) ?></div></td>
        <td><?= e($o['supplier_name']) ?><?= $o['reference'] ? '<div class="muted" style="font-size:12px">Ref ' . e($o['reference']) . '</div>' : '' ?></td>
        <td><?= e($o['warehouse_name']) ?><?= $o['expected_date'] ? '<div class="muted" style="font-size:12px">By ' . e(acc_date($o['expected_date'])) . '</div>' : '' ?></td>
        <td class="r num"><?= in_array($o['status'], ['Approved', 'Partly received', 'Received'], true) ? number_format($pct, 0) . '%' : '<span class="muted">·</span>' ?></td>
        <td class="r num strong"><?= e(acc_money($o['total'], $sym)) ?></td>
        <td><span class="npa-badge <?= PROC_PO_BADGE[$o['status']] ?? 'mute' ?>"><?= e($o['status']) ?></span><?= (int) $o['self_approved'] ? ' <span class="npa-badge warn" title="Approved by its own maker">Self-approved</span>' : '' ?></td>
        <td><div class="npa-row-actions">
          <button class="npa-btn ghost sm" type="button" data-view="<?= (int) $o['po_id'] ?>"><i class="fa-solid fa-eye"></i> <?= $o['status'] === 'Submitted' && $canApprove ? 'Review' : 'Open' ?></button>
          <a class="npa-btn ghost sm icon" title="PDF" href="pdf/download.php?doc=po&amp;id=<?= (int) $o['po_id'] ?>"><i class="fa-solid fa-file-pdf"></i></a>
          <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="procurement/print_doc.php?po=<?= (int) $o['po_id'] ?>"><i class="fa-solid fa-print"></i></a>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(function () {
  var page = 'procurement/purchase_orders.php', sym = <?= json_encode($sym) ?>, vatRate = <?= json_encode((float) $company['vat_rate']) ?>;
  document.querySelectorAll('#prPoStatus input').forEach(function (r) { r.addEventListener('change', function () { NPA.reload(page, {status: r.value}); }); });
  var form = document.getElementById('prPoForm'), editor = null;

  function view(id) {
    NPA.post('proc.po.get', {po_id: id}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      var p = res.po, can = res.can, s = res.symbol, h = '';
      h += '<div class="inv-flow">' + ['Draft', 'Submitted', 'Approved', 'Received'].map(function (st, i) {
        var order = {Draft: 0, Rejected: 0, Submitted: 1, Approved: 2, 'Partly received': 2.5, Received: 3, Cancelled: -1}[p.status];
        return (i ? '<i class="fa-solid fa-chevron-right sep"></i>' : '') + '<span class="' + (order >= i ? 'on' : '') + '">' + st + '</span>';
      }).join('') + '</div>';
      h += '<div class="npa-kv"><div><small>Supplier</small><b>' + NPA.esc(p.supplier_name) + '</b></div><div><small>Order date</small><b>' + NPA.date(p.po_date) + '</b></div><div><small>Deliver to</small><b>' + NPA.esc(p.warehouse_name) + '</b></div><div><small>Status</small><b>' + NPA.esc(p.status) + '</b></div>' +
        (p.expected_date ? '<div><small>Expected</small><b>' + NPA.date(p.expected_date) + '</b></div>' : '') + (p.reference ? '<div><small>Reference</small><b>' + NPA.esc(p.reference) + '</b></div>' : '') + (p.req_no ? '<div><small>From requisition</small><b>' + NPA.esc(p.req_no) + '</b></div>' : '') + '</div>';
      h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">Ordered</th><th class="r">Received</th><th class="r">Outstanding</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>';
      p.lines.forEach(function (l) { h += '<tr><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + '</td><td class="r num">' + INV.qty(l.quantity) + ' ' + NPA.esc(l.uom) + '</td><td class="r num">' + INV.qty(l.received_qty) + '</td><td class="r num strong">' + INV.qty(Math.max(l.outstanding, 0)) + '</td><td class="r num">' + NPA.money(l.rate, s) + '</td><td class="r num">' + NPA.money(l.amount, s) + '</td></tr>'; });
      h += '</tbody><tfoot><tr><td colspan="5">Subtotal' + (Number(p.tax_amount) ? ' + VAT ' + NPA.money(p.tax_amount, s) : '') + '</td><td class="r num">' + NPA.money(p.total, s) + '</td></tr></tfoot></table></div>';
      var trail = ['Raised by ' + NPA.esc(p.created_by_name || p.created_by) + ' on ' + NPA.date(p.created_at)];
      if (p.submitted_by) trail.push('submitted by ' + NPA.esc(p.submitted_by_name || p.submitted_by) + ' on ' + NPA.date(p.submitted_at));
      if (p.decided_by) trail.push(NPA.esc(p.status === 'Rejected' ? 'rejected' : 'approved') + ' by ' + NPA.esc(p.decided_by_name || p.decided_by) + ' on ' + NPA.date(p.decided_at) + (Number(p.self_approved) ? ' <b>(self-approved)</b>' : ''));
      h += '<div class="npa-note" style="margin-top:12px"><i class="fa-solid fa-clock-rotate-left"></i><span>' + trail.join('; ') + '.' + (p.decision_note ? ' Note: ' + NPA.esc(p.decision_note) : '') + '</span></div>';
      if (p.grns.length) h += '<div class="npa-note good" style="margin-top:10px"><i class="fa-solid fa-dolly"></i><span>Goods receipts: ' + p.grns.map(function (g) { return NPA.esc(g.grn_no) + ' (' + NPA.date(g.grn_date) + (g.status !== 'Posted' ? ', ' + g.status.toLowerCase() : '') + ')'; }).join(', ') + '</span></div>';
      if (can.self_blocked) h += '<div class="npa-note warn" style="margin-top:10px"><i class="fa-solid fa-user-lock"></i><span>You raised or submitted this order, so someone else must approve it.</span></div>';
      var btns = '';
      if (can.cancel) btns += '<button class="npa-btn danger" type="button" data-a="cancel"><i class="fa-solid fa-ban"></i> Cancel order</button>';
      if (can.edit) btns += '<button class="npa-btn ghost" type="button" data-a="edit"><i class="fa-solid fa-pen"></i> Edit</button>';
      if (can.submit) btns += '<button class="npa-btn" type="button" data-a="submit"><i class="fa-solid fa-paper-plane"></i> Submit</button>';
      if (can.decide) btns += '<button class="npa-btn danger" type="button" data-a="reject"><i class="fa-solid fa-xmark"></i> Reject</button><button class="npa-btn" type="button" data-a="approve"><i class="fa-solid fa-check"></i> Approve</button>';
      if (can.receive) btns += '<button class="npa-btn gold" type="button" data-a="receive"><i class="fa-solid fa-dolly"></i> Receive goods</button>';
      if (['Approved', 'Partly received', 'Received'].indexOf(p.status) > -1 && <?= acc_allowed($pdo, 'control.mail.send') ? 'true' : 'false' ?>) btns = '<button class="npa-btn ghost" type="button" data-a="mail"><i class="fa-solid fa-envelope"></i> Email to supplier</button>' + btns;
      h += '<div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:16px"><a class="npa-btn ghost" href="pdf/download.php?doc=po&id=' + p.po_id + '"><i class="fa-solid fa-file-pdf"></i> PDF</a><a class="npa-btn ghost" target="_blank" href="procurement/print_doc.php?po=' + p.po_id + '"><i class="fa-solid fa-print"></i> Print</a>' + btns + '</div>';
      var d = NPA.openDialog('Purchase order', p.po_no, NPA.money(p.total, s), h);
      d.querySelectorAll('[data-a]').forEach(function (b) {
        b.addEventListener('click', function () {
          d.close();
          var a = b.dataset.a;
          if (a === 'edit') return edit(p);
          if (a === 'mail') return NPA.mailDoc({title: 'Email ' + p.po_no, intro: 'To ' + p.supplier_name + ': the purchase order as a PDF, asking them to quote ' + p.po_no + ' on their delivery note and invoice.', to: p.supplier_email, task: 'mail.document', data: {doc: 'po', id: p.po_id}, pdf: p.po_no + '.pdf', pdfFixed: true});
          if (a === 'receive') return NPA.reload('procurement/goods_receipts.php', {po: p.po_id});
          if (a === 'submit') return NPA.act('proc.po.submit', {po_id: p.po_id}, {title: 'Submit ' + p.po_no + '?', text: 'It goes to an approver and can no longer be edited unless rejected.', button: 'Submit', page: page, doneTitle: 'Submitted'});
          if (a === 'approve') return NPA.act('proc.po.decide', {po_id: p.po_id, decision: 'approve'}, {reason: true, optional: true, title: 'Approve ' + p.po_no + '?', text: NPA.money(p.total, s) + ' to ' + p.supplier_name + '. Add a note if you like.', placeholder: 'Note (optional)', button: 'Approve', page: page, doneTitle: 'Approved'});
          if (a === 'reject') return NPA.act('proc.po.decide', {po_id: p.po_id, decision: 'reject'}, {reason: true, danger: true, title: 'Reject ' + p.po_no + '?', text: 'The maker can edit and resubmit it.', button: 'Reject', page: page, sound: false, doneTitle: 'Rejected'});
          if (a === 'cancel') return NPA.act('proc.po.cancel', {po_id: p.po_id}, {reason: true, danger: true, title: 'Cancel ' + p.po_no + '?', text: 'A cancelled order cannot be reopened.', button: 'Cancel order', page: page, sound: false, doneTitle: 'Cancelled'});
        });
      });
    });
  }
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); view(b.dataset.view); }); });
  if (<?= json_encode((int) ($_GET['open'] ?? 0)) ?>) view(<?= (int) ($_GET['open'] ?? 0) ?>);

  if (!form) return;
  var body = document.getElementById('prPoLines'), vat = document.getElementById('prPoVat');
  function calc() {
    var sub = 0;
    body.querySelectorAll('tr').forEach(function (tr) {
      var q = INV.num(tr.querySelector('[name="qty[]"]').value), r = INV.num(tr.querySelector('[name="rate[]"]').value), a = Math.round(q * r * 100) / 100;
      tr.querySelector('[data-amt]').textContent = a ? NPA.money(a, sym) : ''; sub += a;
    });
    var tax = vat && vat.checked ? Math.round(sub * vatRate) / 100 : 0;
    document.getElementById('prPoSub1').textContent = NPA.money(sub, sym);
    document.getElementById('prPoTax').textContent = NPA.money(tax, sym);
    document.getElementById('prPoTotal').textContent = NPA.money(sub + tax, sym);
  }
  editor = INV.lines(body, document.getElementById('prPoRow'), document.getElementById('prPoAdd'), calc);
  body.addEventListener('change', function (e) {
    if (e.target.matches('select')) { var o = e.target.selectedOptions[0], rate = e.target.closest('tr').querySelector('[name="rate[]"]'); if (o && o.value && !INV.num(rate.value) && Number(o.dataset.cost)) rate.value = NPA.moneyText(Number(o.dataset.cost).toFixed(2), true); calc(); }
  });
  if (vat) vat.addEventListener('change', calc);
  form.querySelectorAll('[data-submit-now]').forEach(function (b) { b.addEventListener('click', function () { form.submit_now.value = b.dataset.submitNow; }); });
  NPA.bindForm(form, 'proc.po.save', page, {
    posting: true, successTitle: 'Order saved',
    validate: function () {
      if (!form.supplier_id.value) return 'Choose the supplier.';
      var bad = null, any = false;
      body.querySelectorAll('tr').forEach(function (tr) {
        var sel = tr.querySelector('select'), q = INV.num(tr.querySelector('[name="qty[]"]').value), r = INV.num(tr.querySelector('[name="rate[]"]').value);
        if (!sel.value && !q && !r) return;
        if (!sel.value) bad = 'Choose an item on every line.'; else if (q <= 0) bad = 'Enter the quantity for ' + sel.selectedOptions[0].dataset.name + '.'; else if (r <= 0) bad = 'Enter the agreed price for ' + sel.selectedOptions[0].dataset.name + '.';
        any = true;
      });
      return bad || (any ? undefined : 'Add at least one item.');
    }
  });
  function resetForm() {
    form.reset(); form.po_id.value = 0; form.submit_now.value = 0; editor.clear(); editor.add(); editor.add(); calc();
    document.getElementById('prPoSub').textContent = 'Save as a draft to finish later, or submit it for approval now.';
  }
  function edit(p) {
    resetForm(); editor.clear();
    form.po_id.value = p.po_id; form.supplier_id.value = p.supplier_id; form.po_date.value = p.po_date; form.expected_date.value = p.expected_date || '';
    form.warehouse_id.value = p.warehouse_id; form.reference.value = p.reference || ''; form.notes.value = p.notes || '';
    if (vat) vat.checked = Number(p.tax_rate) > 0;
    p.lines.forEach(function (l) { var r = editor.add(); r.querySelector('select').value = l.item_id; r.querySelector('[name="qty[]"]').value = INV.qty(l.quantity); r.querySelector('[name="rate[]"]').value = NPA.moneyText(Number(l.rate).toFixed(2), true); });
    calc();
    document.getElementById('prPoSub').textContent = 'Editing ' + p.po_no + (p.status === 'Rejected' ? ' (rejected: ' + (p.decision_note || 'no reason given') + ')' : '') + '. Saving returns it to draft.';
    NPA.modal('prPoWrap', {title: 'Edit ' + p.po_no, width: 900, onClose: resetForm});
  }
  resetForm();
  document.querySelectorAll('[data-po-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('prPoWrap', {title: 'New purchase order', width: 900, onClose: resetForm}); }); });
}());
</script>
    <?php
    acc_end();
}

<?php

declare(strict_types=1);

// Inventory step 4: Stock Adjustments. A physical count is recorded, then approved by someone else (SoD-04) before
// the stock changes. The variance found at the count (counted - system) is what gets applied.

require_once __DIR__ . '/inv_lib.php';
require_once __DIR__ . '/inv_ui.php';

if (acc_page_start($pdo, 'stock_adjustments')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('stock_adjustments', 'Stock <em>adjustments</em>', 'Stock counts and their approval.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $me = (string) current_staff_id();
    $canCreate = acc_allowed($pdo, 'inventory.adjustments.create');
    $canApprove = acc_allowed($pdo, 'inventory.adjustments.approve');
    $warehouses = inv_warehouses($pdo, $cid, true);
    $items = inv_items($pdo, $cid, true);
    $matrix = inv_qty_matrix($pdo, $cid);
    $status = in_array($_GET['status'] ?? '', ['Pending', 'Approved', 'Rejected'], true) ? $_GET['status'] : '';

    $list = $pdo->prepare(
        "SELECT a.*, w.name AS warehouse_name, s.staffname AS created_by_name, d.staffname AS decided_by_name,
                (SELECT COUNT(*) FROM np_stock_adjustment_line l WHERE l.adjustment_id = a.adjustment_id) AS line_count,
                (SELECT SUM(l.counted_qty - l.system_qty <> 0) FROM np_stock_adjustment_line l WHERE l.adjustment_id = a.adjustment_id) AS variances
         FROM np_stock_adjustment a JOIN np_warehouse w ON w.warehouse_id = a.warehouse_id
         LEFT JOIN staff s ON s.staffID = a.created_by LEFT JOIN staff d ON d.staffID = a.decided_by
         WHERE a.company_id = ?" . ($status ? ' AND a.status = ?' : '') . ' ORDER BY a.status = \'Pending\' DESC, a.adjustment_date DESC, a.adjustment_id DESC LIMIT 200'
    );
    $list->execute($status ? [$cid, $status] : [$cid]);
    $adjustments = $list->fetchAll();
    $pending = $pdo->prepare("SELECT COUNT(*) FROM np_stock_adjustment WHERE company_id = ? AND status = 'Pending'");
    $pending->execute([$cid]);
    $pendingCount = (int) $pending->fetchColumn();
    $awaitingMe = $canApprove ? count(array_filter($adjustments, static fn ($a) => $a['status'] === 'Pending' && ((string) $a['created_by'] !== $me || (int) $company['allow_self_approval'] === 1))) : 0;

    inv_assets();
    acc_hero('stock_adjustments', 'Stock <em>adjustments</em>',
        'Count what is really on the shelf. Differences (damage, loss, miscounts) are recorded for approval; stock changes only when someone else approves the count.',
        $company,
        [
            ['icon' => 'fa-hourglass-half', 'label' => 'Awaiting approval', 'value' => (string) $pendingCount, 'tone' => $pendingCount ? 'bad' : 'good'],
            ['icon' => 'fa-user-check', 'label' => 'You can approve', 'value' => (string) $awaitingMe, 'note' => $canApprove ? 'Not your own counts' : 'No approval rights'],
            ['icon' => 'fa-clipboard-check', 'label' => 'Counts shown', 'value' => (string) count($adjustments)],
        ],
        $canCreate && $items ? '<button class="npa-btn gold" type="button" data-sa-new><i class="fa-solid fa-plus"></i> Record a count</button>' : ''
    );

    if ($canCreate && $items) : ?>
<div id="invSaWrap" hidden>
  <p class="npa-modal-sub">System shows what the books expect in the warehouse now. Enter what you counted; only the differences are adjusted.</p>
  <form id="invSaForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-form">
      <div class="npa-field"><label>Warehouse <span class="req">*</span></label><select name="warehouse_id" id="invSaWh" required><?= inv_warehouse_options($warehouses) ?></select></div>
      <div class="npa-field"><label>Count date <span class="req">*</span></label><input type="date" name="adjustment_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field full"><label>Reason <span class="req">*</span></label><input name="reason" maxlength="255" required placeholder="e.g. Month-end count, 4 bags damaged by rain"></div>
    </div>
    <div class="npa-table-wrap" style="margin-top:16px"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r" style="width:110px">System</th><th class="r" style="width:140px">Counted</th><th class="r" style="width:110px">Difference</th><th style="width:44px"></th></tr></thead><tbody id="invSaLines"></tbody></table></div>
    <div style="display:flex;gap:8px;margin-top:10px"><button class="npa-btn ghost sm" type="button" id="invSaAdd"><i class="fa-solid fa-plus"></i> Add line</button>
      <button class="npa-btn ghost sm" type="button" id="invSaAll"><i class="fa-solid fa-list-check"></i> List everything in this warehouse</button></div>
    <div class="inv-total"><div><small>Lines with a difference</small><b id="invSaCount">0</b></div><div><small>Value of difference</small><b id="invSaValue"><?= e(acc_money(0, $sym)) ?></b></div>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Send for approval</button></div>
  </form>
  <template id="invSaRow"><tr>
    <td><select name="item_id[]"><option value="">Choose an item</option><?= inv_item_options($items) ?></select></td>
    <td class="r num muted" data-sys>—</td>
    <td><input name="counted[]" class="right" inputmode="decimal" placeholder="0"></td>
    <td class="r num" data-diff></td>
    <td><button type="button" class="rm" data-rm title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
  </tr></template>
</div>
    <?php endif; ?>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Stock counts</h2><p>Pending counts first. Self-approval is <?= (int) $company['allow_self_approval'] === 1 ? '<b>allowed</b> for this company (flagged and logged)' : 'not allowed' ?>.</p></div>
    <div class="npa-bar"><div class="npa-seg" id="invSaStatus"><?php foreach (['' => 'All', 'Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected'] as $k => $label) : ?><label><input type="radio" name="sa_status" value="<?= e($k) ?>"<?= $status === $k ? ' checked' : '' ?>><span><?= e($label) ?></span></label><?php endforeach; ?></div>
</div></div>
  <?php if (!$adjustments) : ?>
    <div class="npa-empty"><i class="fa-solid fa-clipboard-check"></i><b>No stock counts<?= $status ? ' ' . strtolower($status) : '' ?></b><span>Record a count when what is on the shelf differs from the system.</span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Count</th><th>Warehouse</th><th>Reason</th><th class="r">Differences</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($adjustments as $a) : ?>
      <tr><td><a href="#" data-view="<?= (int) $a['adjustment_id'] ?>"><span class="npa-code"><?= e($a['adjustment_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($a['adjustment_date'])) ?> · <?= e((string) ($a['created_by_name'] ?? $a['created_by'])) ?></div></td>
        <td><?= e($a['warehouse_name']) ?></td><td><?= e($a['reason']) ?></td>
        <td class="r num"><?= (int) $a['variances'] ?> of <?= (int) $a['line_count'] ?></td>
        <td><span class="npa-badge <?= ['Pending' => 'info', 'Approved' => 'good', 'Rejected' => 'bad'][$a['status']] ?>"><?= e($a['status']) ?></span><?= (int) $a['self_approved'] ? ' <span class="npa-badge warn" title="Approved by the person who recorded it">Self-approved</span>' : '' ?>
          <?= $a['decided_by'] ? '<div class="muted" style="font-size:12px">by ' . e((string) ($a['decided_by_name'] ?? $a['decided_by'])) . '</div>' : '' ?></td>
        <td><div class="npa-row-actions"><button class="npa-btn ghost sm" type="button" data-view="<?= (int) $a['adjustment_id'] ?>"><i class="fa-solid fa-eye"></i> <?= $a['status'] === 'Pending' && $canApprove ? 'Review' : 'View' ?></button></div></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(function () {
  var page = 'inventory/stock_adjustments.php', sym = <?= json_encode($sym) ?>, stock = <?= json_encode((object) $matrix) ?>;
  document.querySelectorAll('#invSaStatus input').forEach(function (r) { r.addEventListener('change', function () { NPA.reload(page, r.value ? {status: r.value} : {}); }); });
  function decide(id, approve) {
    NPA.act('inv.adjustment.decide', {adjustment_id: id, decision: approve ? 'approve' : 'reject'}, approve
      ? {reason: true, optional: true, title: 'Approve this count?', text: 'Stock will change by the differences shown. Add a note if you like.', placeholder: 'Note (optional)', button: 'Approve', page: page, doneTitle: 'Approved'}
      : {reason: true, danger: true, title: 'Reject this count?', text: 'Stock will not change. Say why, so the counter can recount.', button: 'Reject', page: page, sound: false, doneTitle: 'Rejected'});
  }
  document.querySelectorAll('[data-view]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      e.preventDefault();
      NPA.post('inv.adjustment.get', {adjustment_id: b.dataset.view}).then(function (res) {
        if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
        var a = res.adjustment, h = '<div class="npa-kv"><div><small>Count date</small><b>' + NPA.date(a.adjustment_date) + '</b></div><div><small>Warehouse</small><b>' + NPA.esc(a.warehouse_name) + '</b></div><div><small>Status</small><b>' + NPA.esc(a.status) + (Number(a.self_approved) ? ' (self-approved)' : '') + '</b></div><div><small>Recorded by</small><b>' + NPA.esc(a.created_by_name || a.created_by) + '</b></div></div>';
        h += '<div class="npa-note" style="margin-bottom:12px"><i class="fa-solid fa-quote-left"></i><span>' + NPA.esc(a.reason) + '</span></div>';
        h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">System</th><th class="r">Counted</th><th class="r">Difference</th></tr></thead><tbody>';
        res.lines.forEach(function (l) { var d = Number(l.counted_qty) - Number(l.system_qty); h += '<tr><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + INV.lotsText(l.lots_text) + '</td><td class="r num">' + INV.qty(l.system_qty) + '</td><td class="r num">' + INV.qty(l.counted_qty) + ' ' + NPA.esc(l.uom) + '</td><td class="r num strong" style="color:' + (d < 0 ? '#dc2626' : d > 0 ? '#047857' : 'inherit') + '">' + (d > 0 ? '+' : '') + INV.qty(d) + '</td></tr>'; });
        h += '</tbody></table></div>';
        if (a.decided_by) h += '<div class="npa-note ' + (a.status === 'Approved' ? 'good' : 'bad') + '" style="margin-top:12px"><i class="fa-solid fa-user-check"></i><span>' + NPA.esc(a.status) + ' by ' + NPA.esc(a.decided_by_name || a.decided_by) + ' on ' + NPA.date(a.decided_at) + (a.decision_note ? ': ' + NPA.esc(a.decision_note) : '') + '</span></div>';
        if (res.can_decide) h += '<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px"><button class="npa-btn danger" type="button" data-rej><i class="fa-solid fa-xmark"></i> Reject</button><button class="npa-btn" type="button" data-ok><i class="fa-solid fa-check"></i> Approve</button></div>';
        else if (a.status === 'Pending' && <?= $canApprove ? 'true' : 'false' ?>) h += '<div class="npa-note warn" style="margin-top:12px"><i class="fa-solid fa-user-lock"></i><span>You recorded this count, so someone else must approve it.</span></div>';
        var d = NPA.openDialog('Stock count', a.adjustment_no, a.warehouse_name, h);
        var ok = d.querySelector('[data-ok]'), rej = d.querySelector('[data-rej]');
        if (ok) ok.addEventListener('click', function () { d.close(); decide(a.adjustment_id, true); });
        if (rej) rej.addEventListener('click', function () { d.close(); decide(a.adjustment_id, false); });
      });
    });
  });

  var form = document.getElementById('invSaForm');
  if (!form) return;
  var body = document.getElementById('invSaLines'), wh = document.getElementById('invSaWh'), tpl = document.getElementById('invSaRow');
  function calc() {
    var n = 0, value = 0;
    body.querySelectorAll('tr').forEach(function (tr) {
      var sel = tr.querySelector('select'), opt = sel.selectedOptions[0], input = tr.querySelector('[name="counted[]"]'), sys = tr.querySelector('[data-sys]'), diffCell = tr.querySelector('[data-diff]');
      if (!sel.value) { sys.textContent = '—'; diffCell.textContent = ''; return; }
      var have = (stock[sel.value] || {})[wh.value] || 0;
      sys.textContent = INV.qty(have) + ' ' + opt.dataset.uom;
      if (input.value.trim() === '') { diffCell.textContent = ''; return; }
      var d = Math.round((INV.num(input.value) - have) * 1000) / 1000;
      diffCell.textContent = (d > 0 ? '+' : '') + INV.qty(d);
      diffCell.style.color = d < 0 ? '#dc2626' : d > 0 ? '#047857' : '';
      if (Math.abs(d) > .0005) { n++; value += d * Number(opt.dataset.avg || 0); }
    });
    document.getElementById('invSaCount').textContent = n;
    document.getElementById('invSaValue').textContent = NPA.money(value, sym);
  }
  var editor = INV.lines(body, tpl, document.getElementById('invSaAdd'), calc);
  // Batch / serial items: a surplus needs the batch / serial numbers found; a shortage may say which are missing
  // (otherwise earliest expiry first). Expired batches can be written off here.
  function diffOf(tr) { var sel = tr.querySelector('select'), v = tr.querySelector('[name="counted[]"]').value.trim(); if (!sel.value || v === '') return 0; return Math.round((INV.num(v) - ((stock[sel.value] || {})[wh.value] || 0)) * 1000) / 1000; }
  var lots = INV.lots(body, {allowExpired: true, item: function (tr) { return tr.querySelector('select'); }, warehouse: function () { return wh.value; },
    mode: function (tr) { var d = diffOf(tr); return d > .0005 ? 'in' : d < -.0005 ? 'out' : null; }, qty: function (tr) { return Math.abs(diffOf(tr)); }});
  wh.addEventListener('change', function () { calc(); lots.refresh(); });
  document.getElementById('invSaAll').addEventListener('click', function () {
    var held = stock && Object.keys(stock).filter(function (id) { return Math.abs((stock[id] || {})[wh.value] || 0) > .0005; });
    if (!held.length) return NPA.alert('info', 'Nothing held', 'This warehouse holds no stock in the system. Add the items you found.');
    editor.clear();
    held.forEach(function (id) { var row = editor.add(); var sel = row.querySelector('select'); sel.value = id; if (!sel.value) row.remove(); });
    calc(); lots.refresh();
  });
  NPA.bindForm(form, 'inv.adjustment.save', page, {
    posting: true, successTitle: 'Count recorded',
    validate: function () {
      var bad = null, any = false;
      body.querySelectorAll('tr').forEach(function (tr) {
        var sel = tr.querySelector('select'), v = tr.querySelector('[name="counted[]"]').value.trim();
        if (!sel.value && v === '') return;
        if (!sel.value) bad = 'Choose an item on every counted line.'; else if (v === '') bad = 'Enter the counted quantity for ' + sel.selectedOptions[0].dataset.name + ' (0 if none).';
        any = true;
      });
      if (!form.reason.value.trim()) return 'Say why the stock is being adjusted.';
      return bad || (any ? lots.check() : 'Add at least one counted item.');
    }
  });
  function resetForm() { form.reset(); editor.clear(); editor.add(); editor.add(); lots.reset(); calc(); }
  resetForm();
  document.querySelectorAll('[data-sa-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('invSaWrap', {title: 'Record a stock count', width: 860, onClose: resetForm}); }); });
}());
</script>
    <?php
    acc_end();
}

<?php

declare(strict_types=1);

// Procurement & Payables: Purchase Requisitions (tally 2.png). Staff ask for goods; someone else approves; purchasing
// turns the approved request into purchase orders (per supplier, part quantities allowed).

require_once __DIR__ . '/proc_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

if (acc_page_start($pdo, 'requisitions')) {
    $company = acc_company($pdo);
    if (!$company) {
        acc_hero('requisitions', 'Purchase <em>requisitions</em>', 'Requests for goods.', null);
        acc_need_company();
        acc_end();
        return;
    }
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canCreate = acc_allowed($pdo, 'procurement.requisitions.create');
    $items = inv_items($pdo, $cid, true);
    $warehouses = inv_warehouses($pdo, $cid, true);
    $suppliers = proc_suppliers($pdo, $cid, true);
    $list = $pdo->prepare("SELECT r.*, w.name warehouse, s.staffname, (SELECT COUNT(*) FROM np_requisition_line l WHERE l.req_id = r.req_id) line_count,
            (SELECT GROUP_CONCAT(p.po_no SEPARATOR ', ') FROM np_purchase_order p WHERE p.requisition_id = r.req_id AND p.status <> 'Cancelled') orders
        FROM np_requisition r JOIN np_warehouse w ON w.warehouse_id = r.warehouse_id LEFT JOIN staff s ON s.staffID = r.created_by WHERE r.company_id = ? ORDER BY r.req_date DESC, r.req_id DESC LIMIT 500");
    $list->execute([$cid]);
    $reqs = $list->fetchAll();
    $count = array_count_values(array_column($reqs, 'status'));
    $low = array_values(array_filter($items, static fn ($i) => (float) $i['reorder_level'] > 0 && $i['qty'] < (float) $i['reorder_level']));
    $badge = ['Draft' => 'mute', 'Submitted' => 'info', 'Approved' => 'good', 'Rejected' => 'bad', 'Partly ordered' => 'warn', 'Ordered' => 'good', 'Cancelled' => 'bad'];

    inv_assets();
    acc_hero('requisitions', 'Purchase <em>requisitions</em>',
        'Anyone who needs goods asks here: what, how many, by when and why. Someone else approves; purchasing then turns the request into a purchase order with a supplier.',
        $company,
        [
            ['icon' => 'fa-hourglass-half', 'label' => 'Awaiting approval', 'value' => (string) ($count['Submitted'] ?? 0), 'tone' => !empty($count['Submitted']) ? 'bad' : 'good'],
            ['icon' => 'fa-cart-shopping', 'label' => 'Approved, to order', 'value' => (string) (($count['Approved'] ?? 0) + ($count['Partly ordered'] ?? 0))],
            ['icon' => 'fa-triangle-exclamation', 'label' => 'Items below reorder level', 'value' => (string) count($low), 'tone' => $low ? 'bad' : 'good'],
        ],
        $canCreate && $items ? '<button class="npa-btn gold" type="button" data-req-new><i class="fa-solid fa-plus"></i> New requisition</button>' : ''
    );
    ?>
<style>.rq-chips{display:flex;flex-wrap:wrap;gap:6px;padding:12px 22px;border-bottom:1px solid var(--line)}.rq-chips button{padding:6px 12px;border:1px solid var(--line);border-radius:999px;background:var(--card);color:var(--muted);font:600 12.5px inherit;font-family:inherit;cursor:pointer}.rq-chips button.on{background:var(--indigo);border-color:var(--indigo);color:#fff}</style>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Requisitions</h2><p>Click a number to open it.</p></div><input type="search" id="rqSearch" placeholder="Search..." style="height:38px;width:200px"></div>
  <div class="rq-chips" id="rqChips"><button type="button" class="on" data-f="open">Open</button><?php foreach (['Draft', 'Submitted', 'Approved', 'Partly ordered', 'Ordered', 'Rejected', 'Cancelled'] as $s) : ?><button type="button" data-f="<?= e($s) ?>"><?= e($s) ?> <b><?= (int) ($count[$s] ?? 0) ?></b></button><?php endforeach; ?><button type="button" data-f="all">All</button></div>
  <?php if (!$reqs) : ?>
    <div class="npa-empty"><i class="fa-solid fa-clipboard-question"></i><b>No requisitions yet</b><span><?= $canCreate ? 'Use the <b>New requisition</b> button at the top of the page.' : '' ?></span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="rqTable">
    <thead><tr><th>Requisition</th><th>For</th><th>Needed by</th><th class="r">Estimated</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($reqs as $r) : ?>
      <tr data-status="<?= e($r['status']) ?>">
        <td><a href="#" data-view="<?= (int) $r['req_id'] ?>"><span class="npa-code"><?= e($r['req_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($r['req_date'])) ?> · <?= e((string) ($r['staffname'] ?? $r['created_by'])) ?></div></td>
        <td><?= e(mb_strimwidth((string) $r['purpose'], 0, 60, '…')) ?><div class="muted" style="font-size:12px"><?= e(trim(($r['department'] ? $r['department'] . ' · ' : '') . $r['warehouse'])) ?> · <?= (int) $r['line_count'] ?> item<?= (int) $r['line_count'] === 1 ? '' : 's' ?></div></td>
        <td class="num"<?= $r['needed_by'] && $r['needed_by'] < date('Y-m-d') && !in_array($r['status'], ['Ordered', 'Cancelled', 'Rejected'], true) ? ' style="color:#dc2626"' : '' ?>><?= e(acc_date($r['needed_by'])) ?: '<span class="muted">—</span>' ?></td>
        <td class="r num strong"><?= e(acc_money($r['est_total'], $sym)) ?></td>
        <td><span class="npa-badge <?= $badge[$r['status']] ?>"><?= e($r['status']) ?></span><?= (int) $r['self_approved'] ? ' <span class="npa-badge warn">Self-approved</span>' : '' ?><?= $r['orders'] ? '<div class="muted" style="font-size:11.5px">' . e($r['orders']) . '</div>' : '' ?></td>
        <td><div class="npa-row-actions"><button class="npa-btn ghost sm" type="button" data-view="<?= (int) $r['req_id'] ?>"><i class="fa-solid fa-eye"></i> Open</button></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($canCreate && $items) : ?>
<div id="rqWrap" hidden>
  <p class="npa-modal-sub" id="rqSub">Estimated prices come from each item's last purchase price; purchasing agrees the real price on the order.</p>
  <form id="rqForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="req_id" value="0"><input type="hidden" name="submit_now" value="0">
    <div class="npa-form">
      <div class="npa-field full"><label>What is it for? <span class="req">*</span></label><input name="purpose" maxlength="500" required placeholder="e.g. Restock rice for the Kano shop before the festive season"></div>
      <div class="npa-field"><label>Date <span class="req">*</span></label><input type="date" name="req_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field"><label>Needed by</label><input type="date" name="needed_by"></div>
      <div class="npa-field"><label>Department</label><input name="department" maxlength="80" placeholder="e.g. Sales, Store, Admin"></div>
      <div class="npa-field"><label>Deliver to <span class="req">*</span></label><select name="warehouse_id"><?= inv_warehouse_options($warehouses) ?></select></div>
    </div>
    <div class="npa-table-wrap" style="margin-top:14px"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r" style="width:100px">In stock</th><th class="r" style="width:110px">Quantity</th><th class="r" style="width:140px">Est. price</th><th class="r" style="width:120px">Est. amount</th><th style="width:170px">Note</th><th style="width:40px"></th></tr></thead><tbody id="rqLines"></tbody></table></div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px"><button class="npa-btn ghost sm" type="button" id="rqAdd"><i class="fa-solid fa-plus"></i> Add line</button>
      <?php if ($low) : ?><button class="npa-btn ghost sm" type="button" id="rqLow"><i class="fa-solid fa-cart-plus"></i> Add the <?= count($low) ?> item<?= count($low) === 1 ? '' : 's' ?> below reorder level</button><?php endif; ?></div>
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:12px;margin-top:14px;padding:12px 16px;border-radius:14px;background:#f5f6ff;border:1px solid #e3e5fb">
      <span class="muted" style="font-size:12px;font-weight:700;text-transform:uppercase">Estimated total</span><b id="rqTotal" style="font-size:18px"></b>
      <button class="npa-btn ghost" type="submit" data-now="0"><i class="fa-solid fa-floppy-disk"></i> Save draft</button>
      <button class="npa-btn gold" type="submit" data-now="1"><i class="fa-solid fa-paper-plane"></i> Submit for approval</button>
    </div>
  </form>
  <template id="rqRow"><tr>
    <td><select name="item_id[]"><option value="">Choose an item</option><?= inv_item_options($items) ?></select></td>
    <td class="r num muted" data-stock>—</td>
    <td><input name="qty[]" class="right" inputmode="decimal" placeholder="0"></td>
    <td><input name="rate[]" data-money class="right" inputmode="decimal" placeholder="0.00"></td>
    <td class="r num strong" data-amt></td>
    <td><input name="note[]" maxlength="255" placeholder="Brand, size..."></td>
    <td><button type="button" class="rm" data-rm title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
  </tr></template>
</div>
<?php endif; ?>

<div id="rqConvWrap" hidden>
  <p class="npa-modal-sub" id="rqConvSub"></p>
  <form id="rqConvForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="req_id" value="0">
    <div class="npa-form">
      <div class="npa-field"><label>Supplier <span class="req">*</span></label><select name="supplier_id" required><option value="">Choose a supplier</option><?php foreach ($suppliers as $sp) : ?><option value="<?= (int) $sp['supplier_id'] ?>"><?= e($sp['code'] . ' · ' . $sp['name']) ?></option><?php endforeach; ?></select></div>
      <div class="npa-field"><label>Order date <span class="req">*</span></label><input type="date" name="po_date" value="<?= e(date('Y-m-d')) ?>" required></div>
    </div>
    <div id="rqConvLines" style="margin-top:12px"></div>
    <?php if ((float) $company['vat_rate'] > 0) : ?><label class="npa-check" style="margin-top:10px"><input type="checkbox" name="apply_vat" value="1"> Supplier charges VAT at <?= e(rtrim(rtrim(number_format((float) $company['vat_rate'], 2), '0'), '.')) ?>%</label><?php endif; ?>
    <div style="display:flex;justify-content:flex-end;align-items:center;gap:12px;margin-top:14px"><b id="rqConvTotal"></b><button class="npa-btn gold" type="submit"><i class="fa-solid fa-file-signature"></i> Create purchase order</button></div>
    <small class="muted">Order only part now if another supplier will deliver the rest; the requisition stays open for it.</small>
  </form>
</div>

<script>
(function () {
  var page = 'procurement/requisitions.php', sym = <?= json_encode($sym) ?>, low = <?= json_encode(array_map(static fn ($i) => ['id' => (int) $i['item_id'], 'short' => (float) $i['reorder_level'] - $i['qty']], $low)) ?>;
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function q(v) { return Number(Math.round(v * 1000) / 1000).toLocaleString('en-US', {maximumFractionDigits: 3}); }
  var table = document.getElementById('rqTable'), filter = 'open';
  function applyList() { if (!table) return; var s = document.getElementById('rqSearch').value.trim().toLowerCase(); table.querySelectorAll('tbody tr').forEach(function (tr) { var st = tr.dataset.status, ok = filter === 'all' || (filter === 'open' ? ['Ordered', 'Cancelled', 'Rejected'].indexOf(st) < 0 : st === filter); tr.style.display = ok && (!s || tr.textContent.toLowerCase().indexOf(s) > -1) ? '' : 'none'; }); }
  document.querySelectorAll('#rqChips button').forEach(function (b) { b.addEventListener('click', function () { filter = b.dataset.f; document.querySelectorAll('#rqChips button').forEach(function (x) { x.classList.toggle('on', x === b); }); applyList(); }); });
  document.getElementById('rqSearch').addEventListener('input', applyList); applyList();

  var conv = document.getElementById('rqConvForm'), convLines = document.getElementById('rqConvLines');
  function convCalc() { var t = 0; convLines.querySelectorAll('tr[data-l]').forEach(function (tr) { t += num(tr.querySelector('[name="qty[]"]').value) * num(tr.querySelector('[name="rate[]"]').value); }); document.getElementById('rqConvTotal').textContent = NPA.money(t, sym); }
  convLines.addEventListener('input', convCalc);
  NPA.bindForm(conv, 'proc.req.convert', page, {posting: true, successTitle: 'Order created', validate: function () { if (!conv.supplier_id.value) return 'Choose the supplier.'; var over = Array.from(convLines.querySelectorAll('[name="qty[]"]')).find(function (i) { return num(i.value) > Number(i.dataset.max) + .0005; }); if (over) return 'You cannot order more than is still to order.'; },
    onSuccess: function (res) { NPA.reload('procurement/purchase_orders.php', {open: res.po_id}); }});
  function convert(r) {
    conv.reset(); conv.req_id.value = r.req_id;
    document.getElementById('rqConvSub').textContent = 'From ' + r.req_no + ': ' + (r.purpose || '') + '. Deliver to ' + r.warehouse_name + (r.needed_by ? ' by ' + NPA.date(r.needed_by) : '') + '.';
    var h = '<div class="npa-table-wrap"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r">Requested</th><th class="r">Still to order</th><th class="r" style="width:120px">Order now</th><th class="r" style="width:150px">Agreed price</th></tr></thead><tbody>';
    r.lines.forEach(function (l) { if (Number(l.to_order) <= 0) return; h += '<tr data-l><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + (l.note ? '<div class="muted" style="font-size:11.5px">' + NPA.esc(l.note) + '</div>' : '') + '</td><td class="r num">' + q(l.quantity) + ' ' + NPA.esc(l.uom) + '</td><td class="r num strong">' + q(l.to_order) + '</td>' +
      '<td><input type="hidden" name="req_line_id[]" value="' + l.line_id + '"><input name="qty[]" class="right" inputmode="decimal" data-max="' + l.to_order + '" value="' + l.to_order + '"></td><td><input name="rate[]" data-money class="right" inputmode="decimal" value="' + NPA.moneyText(Number(l.est_rate || l.purchase_price || 0).toFixed(2), true) + '"></td></tr>'; });
    convLines.innerHTML = h + '</tbody></table></div>'; convCalc();
    NPA.modal('rqConvWrap', {title: 'Order ' + r.req_no + ' from a supplier', width: 880});
  }
  function view(id) {
    NPA.post('proc.req.get', {req_id: id}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      var r = res.req, can = res.can, s = res.symbol, h = '<div class="npa-kv"><div><small>Requested by</small><b>' + NPA.esc(r.created_by_name || r.created_by) + '</b></div><div><small>Date</small><b>' + NPA.date(r.req_date) + '</b></div><div><small>Needed by</small><b>' + (r.needed_by ? NPA.date(r.needed_by) : '—') + '</b></div><div><small>Deliver to</small><b>' + NPA.esc(r.warehouse_name) + '</b></div><div><small>Status</small><b>' + NPA.esc(r.status) + '</b></div>' + (r.department ? '<div><small>Department</small><b>' + NPA.esc(r.department) + '</b></div>' : '') + '</div>';
      h += '<div class="npa-note" style="margin-bottom:12px"><i class="fa-solid fa-quote-left"></i><span>' + NPA.esc(r.purpose || '') + '</span></div>';
      h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">In stock</th><th class="r">Requested</th><th class="r">Ordered</th><th class="r">Est. price</th><th class="r">Est. amount</th></tr></thead><tbody>';
      var tot = 0; r.lines.forEach(function (l) { var a = Number(l.quantity) * Number(l.est_rate); tot += a; h += '<tr><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + (l.note ? '<div class="muted" style="font-size:11.5px">' + NPA.esc(l.note) + '</div>' : '') + '</td><td class="r num">' + q(l.in_stock) + '</td><td class="r num">' + q(l.quantity) + ' ' + NPA.esc(l.uom) + '</td><td class="r num">' + q(l.ordered_qty) + '</td><td class="r num">' + NPA.money(l.est_rate, s) + '</td><td class="r num">' + NPA.money(a, s) + '</td></tr>'; });
      h += '</tbody><tfoot><tr><td colspan="5">Estimated total</td><td class="r num">' + NPA.money(tot, s) + '</td></tr></tfoot></table></div>';
      if (r.orders.length) h += '<div class="npa-note good" style="margin-top:10px"><i class="fa-solid fa-file-signature"></i><span>Purchase orders: ' + r.orders.map(function (o) { return NPA.esc(o.po_no) + ' (' + NPA.esc(o.supplier) + ', ' + o.status.toLowerCase() + ')'; }).join('; ') + '</span></div>';
      if (r.decided_by) h += '<div class="npa-note ' + (r.status === 'Rejected' ? 'bad' : 'good') + '" style="margin-top:10px"><i class="fa-solid fa-user-check"></i><span>' + (r.status === 'Rejected' ? 'Rejected' : 'Approved') + ' by ' + NPA.esc(r.decided_by_name || r.decided_by) + (Number(r.self_approved) ? ' (self-approved)' : '') + (r.decision_note ? ': ' + NPA.esc(r.decision_note) : '') + '</span></div>';
      if (can.self_blocked) h += '<div class="npa-note warn" style="margin-top:10px"><i class="fa-solid fa-user-lock"></i><span>You raised this requisition, so someone else must approve it.</span></div>';
      var b = '';
      if (can.cancel) b += '<button class="npa-btn danger" type="button" data-a="cancel"><i class="fa-solid fa-ban"></i> Cancel</button>';
      if (can.edit) b += '<button class="npa-btn ghost" type="button" data-a="edit"><i class="fa-solid fa-pen"></i> Edit</button>';
      if (can.submit) b += '<button class="npa-btn" type="button" data-a="submit"><i class="fa-solid fa-paper-plane"></i> Submit</button>';
      if (can.decide) b += '<button class="npa-btn danger" type="button" data-a="reject"><i class="fa-solid fa-xmark"></i> Reject</button><button class="npa-btn" type="button" data-a="approve"><i class="fa-solid fa-check"></i> Approve</button>';
      if (can.convert) b += '<button class="npa-btn gold" type="button" data-a="convert"><i class="fa-solid fa-file-signature"></i> Create purchase order</button>';
      h += '<div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:16px">' + b + '</div>';
      var dlg = NPA.openDialog('Purchase requisition', r.req_no, 'Estimated ' + NPA.money(r.est_total, s), h);
      dlg.querySelectorAll('[data-a]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          dlg.close(); var a = btn.dataset.a, id = {req_id: r.req_id};
          if (a === 'edit') return edit(r);
          if (a === 'convert') return convert(r);
          if (a === 'submit') return NPA.act('proc.req.status', Object.assign({action: 'submit'}, id), {title: 'Submit ' + r.req_no + '?', text: 'It goes to an approver.', button: 'Submit', page: page, doneTitle: 'Submitted'});
          if (a === 'cancel') return NPA.act('proc.req.status', Object.assign({action: 'cancel'}, id), {reason: true, danger: true, title: 'Cancel ' + r.req_no + '?', button: 'Cancel it', page: page, sound: false, doneTitle: 'Cancelled'});
          if (a === 'approve') return NPA.act('proc.req.decide', Object.assign({decision: 'approve'}, id), {reason: true, optional: true, title: 'Approve ' + r.req_no + '?', text: 'Estimated ' + NPA.money(r.est_total, s) + '.', placeholder: 'Note (optional)', button: 'Approve', page: page, doneTitle: 'Approved'});
          if (a === 'reject') return NPA.act('proc.req.decide', Object.assign({decision: 'reject'}, id), {reason: true, danger: true, title: 'Reject ' + r.req_no + '?', text: 'The requester can edit and resubmit it.', button: 'Reject', page: page, sound: false, doneTitle: 'Rejected'});
        });
      });
    });
  }
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); view(b.dataset.view); }); });

  var form = document.getElementById('rqForm');
  if (!form) return;
  var body = document.getElementById('rqLines');
  function calc() {
    var t = 0;
    body.querySelectorAll('tr').forEach(function (tr) {
      var sel = tr.querySelector('select'), o = sel.selectedOptions[0], a = Math.round(num(tr.querySelector('[name="qty[]"]').value) * num(tr.querySelector('[name="rate[]"]').value) * 100) / 100;
      tr.querySelector('[data-amt]').textContent = a ? NPA.money(a, sym) : ''; t += a;
      tr.querySelector('[data-stock]').textContent = sel.value ? q(o.dataset.qty) + ' ' + o.dataset.uom : '—';
    });
    document.getElementById('rqTotal').textContent = NPA.money(t, sym);
  }
  var editor = INV.lines(body, document.getElementById('rqRow'), document.getElementById('rqAdd'), calc);
  body.addEventListener('change', function (e) { if (!e.target.matches('select')) return; var o = e.target.selectedOptions[0], rate = e.target.closest('tr').querySelector('[name="rate[]"]'); if (o.value && !num(rate.value) && Number(o.dataset.cost)) rate.value = NPA.moneyText(Number(o.dataset.cost).toFixed(2), true); calc(); });
  var lowBtn = document.getElementById('rqLow');
  if (lowBtn) lowBtn.addEventListener('click', function () {
    var have = Array.from(body.querySelectorAll('select')).map(function (s) { return s.value; });
    Array.from(body.querySelectorAll('tr')).forEach(function (tr) { if (!tr.querySelector('select').value) tr.remove(); });
    var added = 0;
    low.forEach(function (l) { if (have.indexOf(String(l.id)) > -1) return; var r = editor.add(), sel = r.querySelector('select'); sel.value = l.id; sel.dispatchEvent(new Event('change', {bubbles: true})); r.querySelector('[name="qty[]"]').value = q(Math.ceil(l.short)).replace(/,/g, ''); added++; });
    calc(); NPA.alert('success', added + ' item' + (added === 1 ? '' : 's') + ' added', 'Quantities bring each item back up to its reorder level. Adjust them as needed.');
  });
  form.querySelectorAll('[data-now]').forEach(function (b) { b.addEventListener('click', function () { form.submit_now.value = b.dataset.now; }); });
  NPA.bindForm(form, 'proc.req.save', page, {posting: true, successTitle: 'Saved', validate: function () { var any = Array.from(body.querySelectorAll('select')).some(function (s) { return s.value; }); if (!any) return 'Add at least one item.'; }, onSuccess: function () { NPA.reload(page); }});
  function resetForm() { form.reset(); form.req_id.value = 0; form.submit_now.value = 0; editor.clear(); editor.add(); editor.add(); calc(); document.getElementById('rqSub').textContent = 'Estimated prices come from each item\'s last purchase price; purchasing agrees the real price on the order.'; }
  function edit(r) {
    resetForm(); editor.clear();
    form.req_id.value = r.req_id; form.purpose.value = r.purpose || ''; form.req_date.value = r.req_date; form.needed_by.value = r.needed_by || ''; form.department.value = r.department || ''; form.warehouse_id.value = r.warehouse_id;
    r.lines.forEach(function (l) { var row = editor.add(); row.querySelector('select').value = l.item_id; row.querySelector('[name="qty[]"]').value = q(l.quantity).replace(/,/g, ''); row.querySelector('[name="rate[]"]').value = NPA.moneyText(Number(l.est_rate).toFixed(2), true); row.querySelector('[name="note[]"]').value = l.note || ''; });
    calc(); document.getElementById('rqSub').textContent = 'Editing ' + r.req_no + (r.status === 'Rejected' ? ' (rejected: ' + (r.decision_note || '') + ')' : '') + '.';
    NPA.modal('rqWrap', {title: 'Edit ' + r.req_no, width: 1000, onClose: resetForm});
  }
  resetForm();
  document.querySelectorAll('[data-req-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('rqWrap', {title: 'New purchase requisition', width: 1000, onClose: resetForm}); }); });
}());
</script>
    <?php
    acc_end();
}

<?php

declare(strict_types=1);

// Sales & Receivables: Delivery Notes (GDN, tally 2.png detailed workflow step 4). Pick from an approved sales order,
// choose the warehouse, post: the goods leave stock. A pick list prints for the store; the invoice is raised from the
// delivery note (no second stock movement). A delivery note can be reversed until something on it is invoiced.

require_once __DIR__ . '/sales_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

if (acc_page_start($pdo, 'deliveries')) {
    $company = acc_company($pdo);
    if (!$company) {
        acc_hero('deliveries', 'Delivery <em>notes</em>', 'Goods delivered against sales orders.', null);
        acc_need_company();
        acc_end();
        return;
    }
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canCreate = acc_allowed($pdo, 'sales.deliveries.create');
    $warehouses = inv_warehouses($pdo, $cid, true);
    $matrix = inv_qty_matrix($pdo, $cid);
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01', strtotime('-2 months'));
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');

    // Approved orders with stock still to deliver.
    $os = $pdo->prepare("SELECT d.doc_id, d.doc_no, d.doc_date, d.warehouse_id, c.name customer FROM np_sales_doc d JOIN np_customer c ON c.customer_id = d.customer_id
        WHERE d.company_id = ? AND d.doc_type = 'Order' AND d.status IN ('Approved', 'Partly invoiced') ORDER BY d.doc_date, d.doc_id");
    $os->execute([$cid]);
    $orders = [];
    $trk = $pdo->prepare('SELECT item_id, CONCAT(tracking, "|", track_expiry) FROM np_item WHERE company_id = ?');
    $trk->execute([$cid]);
    $trk = $trk->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($os->fetchAll() as $o) {
        $doc = sales_doc($pdo, $cid, (int) $o['doc_id']);
        $left = array_filter($doc['lines'], static fn ($l) => $l['to_deliver'] > 0);
        if ($left) {
            $o['lines'] = array_values(array_map(static fn ($l) => ['line_id' => (int) $l['line_id'], 'item_id' => (int) $l['item_id'], 'code' => $l['item_code'], 'name' => $l['description'], 'uom' => $l['uom'], 'ordered' => (float) $l['quantity'], 'to_deliver' => $l['to_deliver'], 'track' => explode('|', $trk[(int) $l['item_id']] ?? 'None|0')[0]], $left));
            $orders[(int) $o['doc_id']] = $o;
        }
    }
    $list = $pdo->prepare("SELECT d.*, o.doc_no order_no, c.name customer, w.name warehouse, s.staffname,
            (SELECT SUM(quantity) FROM np_delivery_line l WHERE l.delivery_id = d.delivery_id) qty,
            (SELECT GROUP_CONCAT(v.voucher_no SEPARATOR ', ') FROM np_voucher v WHERE v.delivery_id = d.delivery_id AND v.status = 'Posted') invoices
        FROM np_delivery d JOIN np_sales_doc o ON o.doc_id = d.sales_doc_id JOIN np_customer c ON c.customer_id = d.customer_id JOIN np_warehouse w ON w.warehouse_id = d.warehouse_id
        LEFT JOIN staff s ON s.staffID = d.created_by WHERE d.company_id = ? AND d.delivery_date BETWEEN ? AND ? ORDER BY d.delivery_date DESC, d.delivery_id DESC");
    $list->execute([$cid, $from, $to]);
    $deliveries = $list->fetchAll();
    $notInvoiced = $pdo->prepare("SELECT COUNT(*) FROM np_delivery WHERE company_id = ? AND status IN ('Posted', 'Partly invoiced')");
    $notInvoiced->execute([$cid]);
    $notInvoiced = (int) $notInvoiced->fetchColumn();

    inv_assets();
    acc_hero('deliveries', 'Delivery <em>notes</em>',
        'Deliver goods against an approved sales order. Stock leaves the warehouse when the delivery note is posted; print the pick list for the store and the delivery note for the driver, then invoice from it.',
        $company,
        [
            ['icon' => 'fa-truck', 'label' => 'Delivery notes', 'value' => (string) count($deliveries), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-clipboard-list', 'label' => 'Orders to deliver', 'value' => (string) count($orders)],
            ['icon' => 'fa-file-circle-exclamation', 'label' => 'Delivered, not invoiced', 'value' => (string) $notInvoiced, 'tone' => $notInvoiced ? 'bad' : 'good'],
        ],
        $canCreate && $orders ? '<button class="npa-btn gold" type="button" data-gdn-new><i class="fa-solid fa-truck"></i> New delivery note</button>' : ''
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Delivery notes</h2><p>Click a number to open it: invoice it, print it or its pick list.</p></div>
    <div class="npa-bar"><form class="npa-toolbar" id="gdnFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
      <input type="search" id="gdnSearch" placeholder="Search..." style="height:38px;width:180px"></div></div>
  <?php if (!$deliveries) : ?>
    <div class="npa-empty"><i class="fa-solid fa-truck"></i><b>No delivery notes in this period</b><span><?= $orders ? 'Use the <b>New delivery note</b> button at the top of the page.' : 'Approve a sales order with stock items first.' ?></span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="gdnTable">
    <thead><tr><th>Delivery note</th><th>Customer</th><th>From</th><th class="r">Quantity</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($deliveries as $d) : $badge = ['Posted' => 'info', 'Partly invoiced' => 'warn', 'Invoiced' => 'good', 'Reversed' => 'bad'][$d['status']]; ?>
      <tr<?= $d['status'] === 'Reversed' ? ' style="opacity:.55"' : '' ?>>
        <td><a href="#" data-view="<?= (int) $d['delivery_id'] ?>"><span class="npa-code"><?= e($d['delivery_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($d['delivery_date'])) ?> · <?= e($d['order_no']) ?></div></td>
        <td><?= e($d['customer']) ?><?= $d['driver'] || $d['vehicle'] ? '<div class="muted" style="font-size:12px">' . e(trim(($d['driver'] ?? '') . ' ' . ($d['vehicle'] ?? ''))) . '</div>' : '' ?></td>
        <td><?= e($d['warehouse']) ?></td>
        <td class="r num"><?= e(inv_qty($d['qty'])) ?></td>
        <td><span class="npa-badge <?= $badge ?>"><?= e($d['status'] === 'Posted' ? 'Not invoiced' : $d['status']) ?></span><?= $d['invoices'] ? '<div class="muted" style="font-size:11.5px">' . e($d['invoices']) . '</div>' : '' ?></td>
        <td><div class="npa-row-actions"><button class="npa-btn ghost sm" type="button" data-view="<?= (int) $d['delivery_id'] ?>"><i class="fa-solid fa-eye"></i> Open</button>
          <a class="npa-btn ghost sm icon" title="Print delivery note" target="_blank" href="sales/print_delivery.php?id=<?= (int) $d['delivery_id'] ?>"><i class="fa-solid fa-print"></i></a></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($canCreate && $orders) : ?>
<div id="gdnWrap" hidden>
  <p class="npa-modal-sub">Choose the order; everything still to deliver is filled in. Lower a quantity for a part delivery. Stock leaves the warehouse when you post.</p>
  <form id="gdnForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-form">
      <div class="npa-field full"><label>Sales order <span class="req">*</span></label><select name="sales_doc_id" id="gdnOrder" required><option value="">Choose an approved order</option>
        <?php foreach ($orders as $o) : ?><option value="<?= (int) $o['doc_id'] ?>"><?= e($o['doc_no'] . ' · ' . $o['customer'] . ' · ' . acc_date($o['doc_date'])) ?></option><?php endforeach; ?></select></div>
      <div class="npa-field"><label>Delivery date <span class="req">*</span></label><input type="date" name="delivery_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field"><label>From warehouse <span class="req">*</span></label><select name="warehouse_id" id="gdnWh"><?= inv_warehouse_options($warehouses) ?></select></div>
      <div class="npa-field"><label>Driver</label><input name="driver" maxlength="100" placeholder="Name and phone"></div>
      <div class="npa-field"><label>Vehicle</label><input name="vehicle" maxlength="60" placeholder="Plate number"></div>
      <div class="npa-field full"><label>Deliver to</label><input name="ship_to" maxlength="255" placeholder="Site or shop address (if not the customer's address)"></div>
    </div>
    <div id="gdnLines" style="margin-top:14px"><div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose an order to see what is still to deliver.</span></div></div>
    <div class="npa-field" style="margin-top:12px"><label>Notes</label><input name="notes" maxlength="500" placeholder="Condition, delivery instructions"></div>
    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:12px;margin-top:14px"><span id="gdnState" style="font-size:13px"></span>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-truck"></i> Post delivery note</button></div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'sales/deliveries.php', orders = <?= json_encode((object) $orders) ?>, stock = <?= json_encode((object) $matrix) ?>;
  function q(v) { return Number(Math.round(v * 1000) / 1000).toLocaleString('en-US', {maximumFractionDigits: 3}); }
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  document.getElementById('gdnFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });
  var t = document.getElementById('gdnTable'); if (t) NPA.filterTable(document.getElementById('gdnSearch'), t);

  function view(id) {
    NPA.post('sales.gdn.get', {delivery_id: id}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      var d = res.delivery, can = res.can, h = '<div class="npa-kv"><div><small>Customer</small><b>' + NPA.esc(d.customer_name) + '</b></div><div><small>Date</small><b>' + NPA.date(d.delivery_date) + '</b></div><div><small>Order</small><b>' + NPA.esc(d.order_no) + '</b></div><div><small>From</small><b>' + NPA.esc(d.warehouse_name) + '</b></div><div><small>Status</small><b>' + NPA.esc(d.status) + '</b></div>' + (d.driver || d.vehicle ? '<div><small>Driver / vehicle</small><b>' + NPA.esc((d.driver || '') + ' ' + (d.vehicle || '')) + '</b></div>' : '') + '</div>';
      h += '<div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Item</th><th class="r">Delivered</th><th class="r">Invoiced</th><th class="r">To invoice</th></tr></thead><tbody>';
      d.lines.forEach(function (l) { h += '<tr><td><span class="npa-code">' + NPA.esc(l.item_code) + '</span> ' + NPA.esc(l.description) + INV.lotsText(l.lots_text) + '</td><td class="r num">' + q(l.quantity) + ' ' + NPA.esc(l.uom) + '</td><td class="r num">' + q(l.invoiced_qty) + '</td><td class="r num strong">' + q(l.to_invoice) + '</td></tr>'; });
      h += '</tbody></table></div>';
      if (d.invoices.length) h += '<div class="npa-note good" style="margin-top:10px"><i class="fa-solid fa-file-invoice"></i><span>Invoices: ' + d.invoices.map(function (v) { return NPA.esc(v.voucher_no) + (v.status !== 'Posted' ? ' (' + v.status.toLowerCase() + ')' : ''); }).join(', ') + '</span></div>';
      if (d.status === 'Reversed') h += '<div class="npa-note warn" style="margin-top:10px"><i class="fa-solid fa-rotate-left"></i><span>Reversed: ' + NPA.esc(d.reverse_reason || '') + '. The goods went back into stock.</span></div>';
      var b = '<a class="npa-btn ghost" target="_blank" href="sales/print_delivery.php?id=' + d.delivery_id + '&pick=1"><i class="fa-solid fa-list-check"></i> Pick list</a><a class="npa-btn ghost" target="_blank" href="sales/print_delivery.php?id=' + d.delivery_id + '"><i class="fa-solid fa-print"></i> Delivery note</a>';
      if (can.reverse) b += '<button class="npa-btn danger" type="button" data-a="reverse"><i class="fa-solid fa-rotate-left"></i> Reverse</button>';
      if (can.invoice) b += '<button class="npa-btn gold" type="button" data-a="invoice"><i class="fa-solid fa-file-invoice"></i> Create invoice</button>';
      h += '<div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:16px">' + b + '</div>';
      var dlg = NPA.openDialog('Delivery note', d.delivery_no, d.order_no + ' · ' + d.customer_name, h);
      dlg.querySelectorAll('[data-a]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          dlg.close();
          if (btn.dataset.a === 'invoice') return NPA.reload('accounting/sales_invoice.php', {gdn: d.delivery_id});
          NPA.act('sales.gdn.reverse', {delivery_id: d.delivery_id}, {reason: true, danger: true, title: 'Reverse ' + d.delivery_no + '?', text: 'The goods go back into ' + d.warehouse_name + ' and can be delivered again.', button: 'Reverse it', page: page, doneTitle: 'Reversed'});
        });
      });
    });
  }
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); view(b.dataset.view); }); });

  var form = document.getElementById('gdnForm');
  if (!form) return;
  var sel = document.getElementById('gdnOrder'), wh = document.getElementById('gdnWh'), box = document.getElementById('gdnLines');
  function calc() {
    var short = 0, total = 0;
    box.querySelectorAll('tr[data-item]').forEach(function (tr) {
      var have = (stock[tr.dataset.item] || {})[wh.value] || 0, want = num(tr.querySelector('input[name="qty[]"]').value), cell = tr.querySelector('[data-have]');
      cell.textContent = q(have); cell.style.color = want > have + .0005 ? '#dc2626' : '#047857';
      if (want > have + .0005) short++; total += want;
    });
    document.getElementById('gdnState').innerHTML = short ? '<span style="color:#dc2626"><i class="fa-solid fa-triangle-exclamation"></i> ' + short + ' line' + (short === 1 ? ' is' : 's are') + ' short in this warehouse: lower the quantity or choose another warehouse</span>' : (total ? '<span style="color:#047857"><i class="fa-solid fa-circle-check"></i> ' + q(total) + ' units ready to leave</span>' : '');
    return short;
  }
  function load() {
    var o = orders[sel.value];
    if (!o) { box.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose an order to see what is still to deliver.</span></div>'; calc(); return; }
    if (o.warehouse_id) wh.value = o.warehouse_id;
    var h = '<div class="npa-table-wrap"><table class="npa-table npa-lines"><thead><tr><th>Item</th><th class="r">Ordered</th><th class="r">Still to deliver</th><th class="r">In this warehouse</th><th class="r" style="width:150px">Deliver now</th></tr></thead><tbody>';
    o.lines.forEach(function (l) { h += '<tr data-item="' + l.item_id + '" data-track="' + NPA.esc(l.track || 'None') + '" data-name="' + NPA.esc(l.name) + '"><td><span class="npa-code">' + NPA.esc(l.code) + '</span> ' + NPA.esc(l.name) + '</td><td class="r num">' + q(l.ordered) + ' ' + NPA.esc(l.uom) + '</td><td class="r num strong">' + q(l.to_deliver) + '</td><td class="r num" data-have></td>' +
      '<td><input type="hidden" name="order_line_id[]" value="' + l.line_id + '"><input name="qty[]" class="right" inputmode="decimal" data-max="' + l.to_deliver + '" value="' + l.to_deliver + '"></td></tr>'; });
    box.innerHTML = h + '</tbody></table></div>';
    lots.refresh();
    calc();
  }
  // Batch / serial items (v11): choose what leaves, or "earliest expiry first" (expired batches are never delivered).
  var lots = INV.lots(box, {mode: 'out', rows: function () { return Array.prototype.slice.call(box.querySelectorAll('tr[data-item]')); }, warehouse: function () { return wh.value; },
    item: function (tr) { return {id: tr.dataset.item, track: tr.dataset.track, name: tr.dataset.name}; }});
  sel.addEventListener('change', load); wh.addEventListener('change', function () { calc(); lots.refresh(); }); box.addEventListener('input', calc);
  NPA.bindForm(form, 'sales.gdn.save', page, {
    posting: true, successTitle: 'Delivered',
    validate: function () {
      if (!sel.value) return 'Choose the sales order.';
      var over = null, any = false;
      box.querySelectorAll('input[name="qty[]"]').forEach(function (i) { var v = num(i.value); if (v > 0) any = true; if (v > Number(i.dataset.max) + .0005) over = 'You cannot deliver more than is still to deliver on the order.'; });
      if (over) return over; if (!any) return 'Enter the quantity delivered on at least one line.';
      if (calc()) return 'Some lines are short in this warehouse. Lower the quantity or choose another warehouse.';
      return lots.check();
    },
    onSuccess: function (res) { NPA.reload(page, {}); setTimeout(function () { view(res.delivery_id); }, 900); }
  });
  function open(orderId) { form.reset(); if (orderId) sel.value = orderId; load(); NPA.modal('gdnWrap', {title: 'New delivery note', width: 920}); }
  document.querySelectorAll('[data-gdn-new]').forEach(function (b) { b.addEventListener('click', function () { open(); }); });
  var start = <?= (int) ($_GET['order'] ?? 0) ?>; if (start && orders[start]) setTimeout(function () { open(start); }, 60);
}());
</script>
    <?php
    acc_end();
}

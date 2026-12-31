<?php

declare(strict_types=1);

// Sales & Receivables: Credit Notes / Sales Returns (tally 2.png "Credit Notes / Returns").
// A credit note is raised against a posted sales invoice: returned or over-charged lines, credited at up to the invoice
// rate, with the invoice's discount share and VAT credited back. Returned stock goes back into a warehouse at its
// original cost. The credit settles the invoice first; any excess is held for the customer or refunded now.

require_once __DIR__ . '/sales_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

if (acc_page_start($pdo, 'credit_notes')) {
    $company = acc_company($pdo);
    if (!$company) {
        acc_hero('credit_notes', 'Credit <em>notes</em>', 'Sales returns and credits.', null);
        acc_need_company();
        acc_end();
        return;
    }
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canPost = acc_allowed($pdo, 'sales.credit_notes.post');
    $canReverse = acc_allowed($pdo, 'sales.credit_notes.reverse');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01', strtotime('-2 months'));
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $accounts = acc_accounts($pdo, $cid);
    $cs = $pdo->prepare('SELECT customer_id, account_id, code, name FROM np_customer WHERE company_id = ? AND is_active = 1 ORDER BY name');
    $cs->execute([$cid]);
    $customers = array_map(static function ($c) use ($accounts) { $c['balance'] = (float) ($accounts[(int) $c['account_id']]['balance'] ?? 0); return $c; }, $cs->fetchAll());
    $holding = array_filter($customers, static fn ($c) => $c['balance'] < -0.004);
    $cashBank = acc_cash_bank_accounts($pdo, $cid);
    $warehouses = inv_warehouses($pdo, $cid, true);

    $list = $pdo->prepare("SELECT v.*, c.name customer, a.voucher_no against_no, s.staffname,
            (SELECT COALESCE(SUM(amount), 0) FROM np_receipt_allocation r WHERE r.receipt_voucher_id = v.voucher_id) settled,
            (SELECT GROUP_CONCAT(x.voucher_no) FROM np_voucher x WHERE x.against_voucher_id = v.voucher_id AND x.voucher_type = 'Refund' AND x.status = 'Posted') refunds,
            (SELECT COUNT(*) FROM np_stock_move m WHERE m.source_type = 'Return' AND m.source_id = v.voucher_id) returned
        FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id LEFT JOIN np_voucher a ON a.voucher_id = v.against_voucher_id LEFT JOIN staff s ON s.staffID = v.created_by
        WHERE v.company_id = ? AND v.voucher_type IN ('CreditNote', 'Refund') AND v.voucher_date BETWEEN ? AND ? ORDER BY v.voucher_date DESC, v.voucher_id DESC");
    $list->execute([$cid, $from, $to]);
    $docs = $list->fetchAll();
    $live = array_filter($docs, static fn ($d) => $d['status'] === 'Posted');
    $credited = array_sum(array_map(static fn ($d) => $d['voucher_type'] === 'CreditNote' ? (float) $d['total'] : 0, $live));
    $refunded = array_sum(array_map(static fn ($d) => $d['voucher_type'] === 'Refund' ? (float) $d['total'] : 0, $live));

    inv_assets();
    $actions = '';
    if ($canPost && $customers) {
        $actions = ($holding && $cashBank ? '<button class="npa-btn ghost" type="button" id="rfNew"><i class="fa-solid fa-money-bill-transfer"></i> Refund customer credit</button> ' : '')
            . '<button class="npa-btn gold" type="button" data-cn-new><i class="fa-solid fa-plus"></i> New credit note</button>';
    }
    acc_hero('credit_notes', 'Credit <em>notes</em>',
        'When a customer returns goods, or was over-charged, credit them against the invoice. VAT and any discount are credited back, returned goods go back into stock, and the credit settles the invoice or is refunded.',
        $company,
        [
            ['icon' => 'fa-arrow-rotate-left', 'label' => 'Credited', 'value' => acc_money($credited, $sym), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-money-bill-transfer', 'label' => 'Refunded', 'value' => acc_money($refunded, $sym)],
            ['icon' => 'fa-user-clock', 'label' => 'Customers holding credit', 'value' => (string) count($holding), 'note' => acc_money(-array_sum(array_column($holding, 'balance')), $sym)],
        ],
        $actions
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Credit notes &amp; refunds</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?></p></div>
    <div class="npa-bar"><form class="npa-toolbar" id="cnFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
      <input type="search" id="cnSearch" placeholder="Search..." style="height:38px;width:180px"></div></div>
  <?php if (!$docs) : ?>
    <div class="npa-empty"><i class="fa-solid fa-arrow-rotate-left"></i><b>No credit notes in this period</b><span><?= $canPost && $customers ? 'Use the <b>New credit note</b> button at the top of the page.' : '' ?></span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="cnTable">
    <thead><tr><th>Number</th><th>Customer</th><th>Against</th><th class="r">Amount</th><th>Settled / refunded</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($docs as $d) : $isCn = $d['voucher_type'] === 'CreditNote'; $liveDoc = $d['status'] === 'Posted'; ?>
      <tr<?= $liveDoc ? '' : ' style="opacity:.55"' ?>>
        <td><a href="#" data-view="<?= (int) $d['voucher_id'] ?>"><span class="npa-code"><?= e($d['voucher_no']) ?></span></a> <span class="npa-badge <?= $isCn ? 'info' : 'mute' ?>"><?= $isCn ? 'Credit note' : 'Refund' ?></span><div class="muted" style="font-size:12px"><?= e(acc_date($d['voucher_date'])) ?><?= $liveDoc ? '' : ' · ' . e($d['status']) ?></div></td>
        <td><?= e($d['customer']) ?><div class="muted" style="font-size:12px"><?= e(mb_strimwidth((string) $d['narration'], 0, 60, '…')) ?></div></td>
        <td><?= $d['against_no'] ? '<span class="npa-code">' . e($d['against_no']) . '</span>' : '<span class="muted">—</span>' ?><?= (int) $d['returned'] ? '<div class="muted" style="font-size:12px"><i class="fa-solid fa-box-open"></i> goods returned</div>' : '' ?></td>
        <td class="r num strong"><?= e(acc_money($d['total'], $sym)) ?></td>
        <td><?php if ($isCn) : $left = round((float) $d['total'] - (float) $d['settled'], 2); ?><?= (float) $d['settled'] > 0 ? e(acc_money($d['settled'], $sym)) . ' settled' : '' ?><?= $d['refunds'] ? '<div class="muted" style="font-size:12px">Refunded: ' . e($d['refunds']) . '</div>' : ($left > 0.004 ? '<div class="muted" style="font-size:12px">' . e(acc_money($left, $sym)) . ' held as credit</div>' : '') ?><?php else : ?><span class="muted">Paid out</span><?php endif; ?></td>
        <td><div class="npa-row-actions">
          <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="accounting/print_voucher.php?id=<?= (int) $d['voucher_id'] ?>"><i class="fa-solid fa-print"></i></a>
          <?php if ($liveDoc && $canReverse) : ?><button class="npa-btn danger sm icon" type="button" title="Reverse" data-cancel="<?= (int) $d['voucher_id'] ?>" data-no="<?= e($d['voucher_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($canPost && $customers) : ?>
<div id="cnWrap" hidden>
  <p class="npa-modal-sub">Dr Sales Returns (and VAT) · Cr the customer. Choose the invoice, then how much of each line to credit.</p>
  <form id="cnForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-form">
      <div class="npa-field"><label>Customer <span class="req">*</span></label><select name="customer_id" id="cnCust" required><option value="">Choose a customer</option><?php foreach ($customers as $c) : ?><option value="<?= (int) $c['customer_id'] ?>"><?= e($c['code'] . ' · ' . $c['name']) ?></option><?php endforeach; ?></select><small id="cnCustInfo">&nbsp;</small></div>
      <div class="npa-field"><label>Invoice <span class="req">*</span></label><select name="invoice_id" id="cnInv" required disabled><option value="">Choose the customer first</option></select></div>
      <div class="npa-field"><label>Date <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field"><label>Reason <span class="req">*</span></label><input name="narration" maxlength="500" required placeholder="e.g. 2 bags returned torn"></div>
    </div>
    <div id="cnLines" style="margin-top:14px"></div>
    <div class="npa-form" style="margin-top:12px">
      <div class="npa-field" id="cnStockBox" hidden><label class="npa-check" style="text-transform:none;letter-spacing:0;font-size:13.5px"><input type="checkbox" name="restock" value="1" id="cnRestock" checked> Put returned goods back into stock</label>
        <select name="warehouse_id" id="cnWh" style="margin-top:8px"><?= inv_warehouse_options($warehouses) ?></select><small>Untick for goods that are damaged or not coming back.</small></div>
      <div class="npa-field" id="cnRefundBox" hidden><label class="npa-check" style="text-transform:none;letter-spacing:0;font-size:13.5px"><input type="checkbox" name="refund_now" value="1" id="cnRefund"> Refund the extra now</label>
        <select name="refund_account" style="margin-top:8px"><?php foreach ($cashBank as $a) : ?><option value="<?= (int) $a['account_id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select><small>Otherwise the extra is held as credit for their next invoice.</small></div>
    </div>
    <div class="inv-total" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:10px 22px;margin-top:12px;padding:12px 16px;border-radius:14px;background:#f5f6ff;border:1px solid #e3e5fb">
      <div style="text-align:right"><small class="muted" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase">Returns</small><b id="cnGross"></b></div>
      <div style="text-align:right"><small class="muted" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase">Less discount</small><b id="cnDisc"></b></div>
      <div style="text-align:right"><small class="muted" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase">VAT</small><b id="cnTax"></b></div>
      <div style="text-align:right"><small class="muted" style="display:block;font-size:11px;font-weight:700;text-transform:uppercase">Credit total</small><b id="cnTotal" style="font-size:18px"></b></div>
      <span id="cnSplit" style="flex-basis:100%;text-align:right;font-size:12.5px"></span>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post credit note</button>
    </div>
  </form>
</div>

<div id="rfWrap" hidden>
  <p class="npa-modal-sub">Pay back credit a customer holds (an overpayment or an earlier credit note). Dr the customer · Cr cash or bank.</p>
  <form id="rfForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-field full"><label>Customer <span class="req">*</span></label><select name="customer_id" id="rfCust" required><option value="">Choose a customer</option><?php foreach ($holding as $c) : ?><option value="<?= (int) $c['customer_id'] ?>" data-credit="<?= e((string) -$c['balance']) ?>"><?= e($c['code'] . ' · ' . $c['name'] . ' · holds ' . acc_money(-$c['balance'], $sym)) ?></option><?php endforeach; ?></select></div>
    <div class="npa-field"><label>Amount <span class="req">*</span></label><input name="amount" data-money class="right" inputmode="decimal" required></div>
    <div class="npa-field"><label>Paid from <span class="req">*</span></label><select name="refund_account"><?php foreach ($cashBank as $a) : ?><option value="<?= (int) $a['account_id'] ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
    <div class="npa-field"><label>Date <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e(date('Y-m-d')) ?>" required></div>
    <div class="npa-field"><label>Reference</label><input name="reference" maxlength="100" placeholder="Transfer or cheque no."></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-money-bill-transfer"></i> Post refund</button></div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'sales/credit_notes.php', sym = <?= json_encode($sym) ?>;
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function q(v) { return Number(Math.round(v * 1000) / 1000).toLocaleString('en-US', {maximumFractionDigits: 3}); }
  document.getElementById('cnFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });
  var t = document.getElementById('cnTable'); if (t) NPA.filterTable(document.getElementById('cnSearch'), t);
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); NPA.view(b.dataset.view); }); });
  document.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', function () { NPA.cancel(b.dataset.cancel, b.dataset.no, page); }); });

  var form = document.getElementById('cnForm');
  if (!form) return;
  var cust = document.getElementById('cnCust'), invSel = document.getElementById('cnInv'), box = document.getElementById('cnLines'), invoices = [], current = null;
  function calc() {
    var gross = 0, stockLines = 0;
    box.querySelectorAll('tr[data-src]').forEach(function (tr) {
      var qv = num(tr.querySelector('[name="qty[]"]').value), r = num(tr.querySelector('[name="rate[]"]').value), a = Math.round(qv * r * 100) / 100;
      tr.querySelector('[data-amt]').textContent = a ? NPA.money(a, sym) : ''; gross += a; if (qv > 0 && tr.dataset.stock === '1') stockLines++;
    });
    var disc = current && current.subtotal > 0 ? Math.round(gross * current.discount / current.subtotal * 100) / 100 : 0, net = gross - disc, tax = current ? Math.round(net * current.tax_rate) / 100 : 0, total = Math.round((net + tax) * 100) / 100;
    document.getElementById('cnGross').textContent = NPA.money(gross, sym); document.getElementById('cnDisc').textContent = '-' + NPA.money(disc, sym);
    document.getElementById('cnTax').textContent = NPA.money(tax, sym); document.getElementById('cnTotal').textContent = NPA.money(total, sym);
    var settle = current ? Math.min(total, Math.max(current.outstanding, 0)) : 0, excess = Math.round((total - settle) * 100) / 100;
    document.getElementById('cnSplit').innerHTML = total > 0 ? (settle > 0 ? '<b>' + NPA.money(settle, sym) + '</b> settles ' + NPA.esc(current.voucher_no) : NPA.esc(current.voucher_no) + ' is already paid') + (excess > 0 ? ' · <b>' + NPA.money(excess, sym) + '</b> ' + (document.getElementById('cnRefund').checked ? 'refunded now' : 'held as credit') : '') : '';
    document.getElementById('cnStockBox').hidden = !stockLines;
    document.getElementById('cnRefundBox').hidden = !(excess > 0);
    return total;
  }
  function renderLines() {
    current = invoices.find(function (i) { return String(i.voucher_id) === invSel.value; }) || null;
    if (!current) { box.innerHTML = ''; calc(); return; }
    var h = '<div class="npa-table-wrap"><table class="npa-table npa-lines"><thead><tr><th>Line</th><th class="r">Invoiced</th><th class="r">Credited</th><th class="r" style="width:120px">Credit qty</th><th class="r" style="width:140px">Rate</th><th class="r">Amount</th></tr></thead><tbody>';
    current.lines.forEach(function (l) {
      if (Number(l.creditable) <= 0) return;
      h += '<tr data-src="' + l.src_id + '" data-stock="' + (l.stock_item_id ? 1 : 0) + '" data-item="' + (l.stock_item_id || '') + '" data-track="' + NPA.esc(l.tracking || 'None') + '" data-name="' + NPA.esc(l.description) + '"><td>' + (l.code ? '<span class="npa-code">' + NPA.esc(l.code) + '</span> ' : '') + NPA.esc(l.description) + (l.stock_item_id ? '' : ' <span class="muted" style="font-size:11.5px">(service / allowance)</span>') + '</td>' +
        '<td class="r num">' + q(l.quantity) + ' ' + NPA.esc(l.uom || '') + '</td><td class="r num">' + q(l.credited_qty) + '</td>' +
        '<td><input type="hidden" name="src_item[]" value="' + l.src_id + '"><input name="qty[]" class="right" inputmode="decimal" placeholder="0" data-max="' + l.creditable + '"></td>' +
        '<td><input name="rate[]" data-money class="right" inputmode="decimal" value="' + NPA.moneyText(Number(l.rate).toFixed(2), true) + '" data-max="' + l.rate + '"></td><td class="r num strong" data-amt></td></tr>';
    });
    box.innerHTML = h + '</tbody></table></div><small class="muted">Up to the quantity still creditable; lower the rate for a price allowance (e.g. damaged but kept).' + (current.lines.some(function (l) { return l.tracking && l.tracking !== 'None'; }) ? ' Batch / serial items come back as the numbers sold on this invoice; choose which ones under the item if only some came back.' : '') + '</small>';
    lots.refresh();
    if (current.lines.length && current.lines[0].warehouse_id) document.getElementById('cnWh').value = current.lines.find(function (l) { return l.warehouse_id; }) ? current.lines.find(function (l) { return l.warehouse_id; }).warehouse_id : document.getElementById('cnWh').value;
    calc();
  }
  cust.addEventListener('change', function () {
    invSel.innerHTML = '<option value="">Loading…</option>'; invSel.disabled = true; box.innerHTML = ''; current = null; calc();
    if (!cust.value) { invSel.innerHTML = '<option value="">Choose the customer first</option>'; return; }
    NPA.post('sales.cn.invoices', {customer_id: cust.value}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      invoices = res.invoices;
      document.getElementById('cnCustInfo').textContent = 'Balance ' + NPA.drcr(res.balance, sym) + ' · ' + invoices.length + ' invoice' + (invoices.length === 1 ? '' : 's') + ' can be credited';
      invSel.innerHTML = invoices.length ? '<option value="">Choose the invoice</option>' + invoices.map(function (i) { return '<option value="' + i.voucher_id + '">' + NPA.esc(i.voucher_no) + ' · ' + NPA.date(i.voucher_date) + ' · ' + NPA.money(i.total, sym) + (i.outstanding > 0 ? ' · owes ' + NPA.money(i.outstanding, sym) : ' · paid') + '</option>'; }).join('') : '<option value="">No invoices to credit</option>';
      invSel.disabled = !invoices.length;
      if (invoices.length === 1) { invSel.value = invoices[0].voucher_id; renderLines(); }
    });
  });
  invSel.addEventListener('change', renderLines);
  // Returned batch / serial numbers (v11): chosen from those sold on the invoice; empty = the ones sold, in order.
  var lots = INV.lots(box, {rows: function () { return Array.prototype.slice.call(box.querySelectorAll('tr[data-src]')); },
    item: function (tr) { return tr.dataset.item ? {id: tr.dataset.item, track: tr.dataset.track, name: tr.dataset.name} : null; },
    mode: function () { var rc = document.getElementById('cnRestock'); return !rc || rc.checked ? 'out' : null; },
    source: function (tr, it) { return NPA.post('sales.cn.lots', {invoice_id: invSel.value, item_id: it.id}); },
    availLabel: 'Sold', takeLabel: 'Returned', autoText: 'The numbers sold, in order', emptyText: 'No batch / serial numbers are left to return on this invoice.'});
  var rcBox = document.getElementById('cnRestock'); if (rcBox) rcBox.addEventListener('change', function () { lots.refresh(); });
  box.addEventListener('input', calc);
  document.getElementById('cnRefund').addEventListener('change', calc);
  NPA.bindForm(form, 'sales.cn.save', page, {
    posting: true, successTitle: 'Credit note posted',
    validate: function () {
      if (!current) return 'Choose the customer and the invoice.';
      var bad = null;
      box.querySelectorAll('tr[data-src]').forEach(function (tr) { var qi = tr.querySelector('[name="qty[]"]'), ri = tr.querySelector('[name="rate[]"]'); if (num(qi.value) > Number(qi.dataset.max) + .0005) bad = 'A quantity is more than can still be credited.'; if (num(qi.value) > 0 && (num(ri.value) <= 0 || num(ri.value) > Number(ri.dataset.max) + .004)) bad = 'A rate must be above zero and not above the invoice rate.'; });
      if (bad) return bad;
      if (calc() <= 0) return 'Enter the quantity to credit on at least one line.';
      return lots.check();
    }
  });
  function resetCn() { form.reset(); invSel.innerHTML = '<option value="">Choose the customer first</option>'; invSel.disabled = true; box.innerHTML = ''; current = null; document.getElementById('cnCustInfo').innerHTML = '&nbsp;'; calc(); }
  document.querySelectorAll('[data-cn-new]').forEach(function (b) { b.addEventListener('click', function () { resetCn(); NPA.modal('cnWrap', {title: 'New credit note', width: 980, onClose: resetCn}); }); });

  var rf = document.getElementById('rfForm'), rfBtn = document.getElementById('rfNew');
  if (rf && rfBtn) {
    var rc = document.getElementById('rfCust');
    rc.addEventListener('change', function () { var o = rc.selectedOptions[0]; if (o && o.value) rf.amount.value = NPA.moneyText(Number(o.dataset.credit).toFixed(2), true); });
    NPA.bindForm(rf, 'sales.refund.save', page, {posting: true, successTitle: 'Refund posted', validate: function () { var o = rc.selectedOptions[0]; if (!o || !o.value) return 'Choose the customer.'; if (num(rf.amount.value) > Number(o.dataset.credit) + .004) return 'That is more than the customer holds in credit.'; }});
    rfBtn.addEventListener('click', function () { rf.reset(); NPA.modal('rfWrap', {title: 'Refund customer credit', width: 640}); });
  }
}());
</script>
    <?php
    acc_end();
}

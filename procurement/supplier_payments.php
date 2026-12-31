<?php

declare(strict_types=1);

// Procurement step 5: Supplier Payments (Tally "Payment" voucher). Dr Supplier, Cr Cash/Bank; settle unpaid bills
// bill-wise; payables ageing. The payment form opens in a SweetAlert modal (NPA.modal).

require_once __DIR__ . '/proc_lib.php';
require_once __DIR__ . '/../tax/tax_lib.php';

if (acc_page_start($pdo, 'supplier_payments')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('supplier_payments', 'Supplier <em>payments</em>', 'Pay suppliers and settle their bills.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canPost = acc_allowed($pdo, 'procurement.payments.post');
    $canReverse = acc_allowed($pdo, 'procurement.payments.reverse');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01');
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $today = date('Y-m-d');
    $sources = acc_cash_bank_accounts($pdo, $cid);
    $suppliers = proc_suppliers($pdo, $cid, true);
    $whtCodes = tax_wht_codes($pdo, $cid, true);

    $list = $pdo->prepare(
        "SELECT v.*, s.name AS supplier_name,
                (SELECT a.name FROM np_voucher_line l JOIN np_account a ON a.account_id = l.account_id WHERE l.voucher_id = v.voucher_id AND l.credit > 0 LIMIT 1) AS paid_from,
                COALESCE((SELECT SUM(amount) FROM np_receipt_allocation WHERE receipt_voucher_id = v.voucher_id), 0) AS allocated
         FROM np_voucher v JOIN np_supplier s ON s.supplier_id = v.supplier_id
         WHERE v.company_id = ? AND v.voucher_type = 'Payment' AND v.voucher_date BETWEEN ? AND ?
         ORDER BY v.voucher_date DESC, v.voucher_id DESC"
    );
    $list->execute([$cid, $from, $to]);
    $payments = $list->fetchAll();
    $paid = array_sum(array_map(static fn ($p) => $p['status'] === 'Posted' ? (float) $p['total'] : 0, $payments));

    $ageing = proc_ageing($pdo, $cid, $today);
    $bands = ['current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90p' => 0, 'total' => 0];
    foreach ($ageing as $row) {
        foreach ($bands as $k => $_) {
            $bands[$k] += $row[$k];
        }
    }
    $overdue = $bands['total'] - $bands['current'];
    $ready = $canPost && $suppliers && $sources;

    acc_hero('supplier_payments', 'Supplier <em>payments</em>',
        'Record money paid out, choose the cash or bank account it came from, and settle the supplier\'s bills oldest first. Anything extra is held as an advance.',
        $company,
        [
            ['icon' => 'fa-money-bill-transfer', 'label' => 'Paid', 'value' => acc_money($paid, $sym), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-receipt', 'label' => 'Payments', 'value' => (string) count(array_filter($payments, static fn ($p) => $p['status'] === 'Posted'))],
            ['icon' => 'fa-file-invoice-dollar', 'label' => 'Unpaid bills', 'value' => acc_money($bands['total'], $sym)],
            ['icon' => 'fa-clock', 'label' => 'Overdue', 'value' => acc_money($overdue, $sym), 'tone' => $overdue > 0 ? 'bad' : 'good'],
        ],
        $ready ? '<button class="npa-btn gold" type="button" data-pv-new><i class="fa-solid fa-plus"></i> New payment</button>' : ''
    );

    if ($ready) : ?>
<style>
  .rv-sum{display:flex;flex-wrap:wrap;align-items:center;gap:10px 18px;margin-top:18px;padding:14px 16px;border-radius:16px;background:#f5f6ff;border:1px solid #e3e5fb}
  .rv-sum div{min-width:120px}.rv-sum small{display:block;color:#64748b;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
  .rv-sum b{display:block;font-family:"Plus Jakarta Sans",sans-serif;font-size:18px;font-variant-numeric:tabular-nums}
  .rv-sum .grow{flex:1}.rv-sum .pill{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700}
  .rv-sum .pill.good{background:#ecfdf5;color:#047857}.rv-sum .pill.bad{background:#fef2f2;color:#b91c1c}
</style>
<div id="prPvWrap" hidden>
<p class="npa-modal-sub">Dr the supplier's ledger · Cr the cash or bank ledger. The number (PV-...) is given when you post.</p>
<form id="prPvForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
  <div class="npa-form">
    <div class="npa-field full"><label>Paid to <span class="req">*</span></label><select name="supplier_id" id="prPvSup" required><option value="">Choose a supplier</option>
      <?php foreach ($suppliers as $sp) : ?><option value="<?= (int) $sp['supplier_id'] ?>"><?= e($sp['code'] . ' · ' . $sp['name']) ?><?= $sp['bank_account'] ? ' · ' . e((string) $sp['bank_name']) . ' ' . e(substr((string) $sp['bank_account'], -4)) : '' ?></option><?php endforeach; ?>
    </select><small id="prPvInfo">&nbsp;</small></div>
    <div class="npa-field"><label>Date <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e($today) ?>" min="<?= e($company['books_begin']) ?>" required></div>
    <div class="npa-field"><label>Amount paid <span class="req">*</span></label><input name="amount" id="prPvAmount" class="right" inputmode="decimal" placeholder="0.00" required></div>
    <div class="npa-field"><label>Paid from <span class="req">*</span></label><select name="paid_from" required>
      <?php foreach ($sources as $d) : ?><option value="<?= (int) $d['account_id'] ?>"><?= e($d['name']) ?> (<?= e($d['group_name']) ?>)</option><?php endforeach; ?>
    </select></div>
    <div class="npa-field"><label>Reference</label><input name="reference" maxlength="100" placeholder="Transfer, cheque or teller no."></div>
    <?php if ($whtCodes) : ?>
    <div class="npa-field"><label>Withholding tax</label><select name="wht_code_id" id="prPvWht"><option value="0" data-rate="0">None</option><?php foreach ($whtCodes as $w) : ?><option value="<?= (int) $w['wht_code_id'] ?>" data-rate="<?= e((string) $w['rate']) ?>"><?= e($w['name'] . ' · ' . rtrim(rtrim(number_format((float) $w['rate'], 2), '0'), '.') . '%') ?></option><?php endforeach; ?></select><small id="prPvWhtNote">Kept back and paid to the tax office for the supplier.</small></div>
    <div class="npa-field" id="prPvBaseBox" hidden><label>WHT is worked on</label><input name="wht_base" id="prPvBase" class="right" inputmode="decimal" placeholder="0.00"><small>The bills' value before VAT, filled in from what you settle. Change it if needed.</small></div>
    <?php endif; ?>
  </div>
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin:20px 0 8px">
    <h3 style="font-size:14px">Settle bills</h3>
    <button class="npa-btn ghost sm" type="button" id="prPvAuto"><i class="fa-solid fa-wand-magic-sparkles"></i> Allocate oldest first</button>
  </div>
  <div id="prPvBills"><div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose a supplier to see their unpaid bills.</span></div></div>
  <div class="npa-field" style="margin-top:16px"><label>Narration</label><textarea name="narration" maxlength="500" placeholder="Optional"></textarea></div>
  <div class="rv-sum">
    <div><small>Amount paid</small><b id="prPvSumAmt"><?= e(acc_money(0, $sym)) ?></b></div>
    <div><small>Settles bills</small><b id="prPvSumAlloc"><?= e(acc_money(0, $sym)) ?></b></div>
    <div><small>Advance</small><b id="prPvSumLeft"><?= e(acc_money(0, $sym)) ?></b></div>
    <div id="prPvSumWhtBox" hidden><small>WHT kept back</small><b id="prPvSumWht"><?= e(acc_money(0, $sym)) ?></b></div>
    <div id="prPvSumNetBox" hidden><small>Leaves the bank</small><b id="prPvSumNet" style="color:#4338ca"><?= e(acc_money(0, $sym)) ?></b></div>
    <div class="grow"><span id="prPvState"></span></div>
    <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post payment</button>
  </div>
</form>
</div>
    <?php elseif ($canPost) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-circle-info"></i>
  <b><?= !$suppliers ? 'Add a supplier first' : 'Add a cash or bank ledger first' ?></b>
  <span><?= !$suppliers ? 'Payments are made to a supplier.' : 'Payments come from a ledger under Cash-in-Hand or Bank Accounts.' ?></span></div></div>
    <?php endif; ?>

<div class="npa-grid half">
  <section class="npa-card">
    <div class="npa-card-h"><div><h2>Payments</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?></p></div>
      <div class="npa-bar"><form class="npa-toolbar" id="prPvFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
</div></div>
    <?php if (!$payments) : ?>
      <div class="npa-empty"><i class="fa-solid fa-money-bill-transfer"></i><b>No payments in this period</b></div>
    <?php else : ?>
    <div class="npa-table-wrap"><table class="npa-table">
      <thead><tr><th>Payment</th><th>Supplier</th><th class="r">Amount</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($payments as $p) : $live = $p['status'] === 'Posted'; ?>
        <tr<?= $live ? '' : ' style="opacity:.55"' ?>>
          <td><a href="#" data-view="<?= (int) $p['voucher_id'] ?>"><span class="npa-code"><?= e($p['voucher_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($p['voucher_date'])) ?></div></td>
          <td><?= e($p['supplier_name']) ?><div class="muted" style="font-size:12px">From <?= e((string) $p['paid_from']) ?><?= !$live ? ' · <span style="color:#b45309">' . e($p['status']) . '</span>' : ((float) $p['total'] - (float) $p['allocated'] > 0.004 ? ' · ' . e(acc_money((float) $p['total'] - (float) $p['allocated'], $sym)) . ' advance' : '') ?></div></td>
          <td class="r num strong"><?= e(acc_money($p['total'], $sym)) ?></td>
          <td><div class="npa-row-actions">
            <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="accounting/print_voucher.php?id=<?= (int) $p['voucher_id'] ?>"><i class="fa-solid fa-print"></i></a>
            <?php if ($live && $canReverse) : ?><button class="npa-btn danger sm icon" type="button" title="Reverse" data-cancel="<?= (int) $p['voucher_id'] ?>" data-no="<?= e($p['voucher_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="npa-card">
    <div class="npa-card-h"><div><h2>Payables ageing</h2><p>Unpaid bills by days past due, as at <?= e(acc_date($today)) ?>.</p></div></div>
    <?php if (!$ageing) : ?>
      <div class="npa-empty"><i class="fa-solid fa-circle-check"></i><b>Nothing owed</b><span>Every bill is paid.</span></div>
    <?php else : ?>
    <div class="npa-table-wrap"><table class="npa-table">
      <thead><tr><th>Supplier</th><th class="r">Not due</th><th class="r">1-30</th><th class="r">31-60</th><th class="r">61-90</th><th class="r">90+</th><th class="r">Total</th></tr></thead>
      <tbody>
      <?php foreach ($ageing as $a) : ?>
        <tr><td><b><?= e($a['supplier']) ?></b><div class="muted" style="font-size:12px"><?= (int) $a['count'] ?> bill<?= $a['count'] === 1 ? '' : 's' ?></div></td>
          <?php foreach (['current', 'd30', 'd60', 'd90', 'd90p'] as $k) : ?><td class="r num<?= $k !== 'current' && $a[$k] > 0 ? '" style="color:#dc2626' : '' ?>"><?= e(acc_money($a[$k], '', true)) ?></td><?php endforeach; ?>
          <td class="r num strong"><?= e(acc_money($a['total'], $sym)) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td>Total</td><?php foreach (['current', 'd30', 'd60', 'd90', 'd90p'] as $k) : ?><td class="r num"><?= e(acc_money($bands[$k], '', true)) ?></td><?php endforeach; ?><td class="r num"><?= e(acc_money($bands['total'], $sym)) ?></td></tr></tfoot>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<script>
(function () {
  var page = 'procurement/supplier_payments.php', sym = <?= json_encode($sym) ?>;
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); NPA.view(b.dataset.view); }); });
  document.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', function () { NPA.cancel(b.dataset.cancel, b.dataset.no, page); }); });
  document.getElementById('prPvFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });

  var form = document.getElementById('prPvForm');
  if (!form) return;
  var sup = document.getElementById('prPvSup'), box = document.getElementById('prPvBills'), amount = document.getElementById('prPvAmount');
  var whtSel = document.getElementById('prPvWht'), base = document.getElementById('prPvBase'), baseTouched = false;
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function calc() {
    var amt = Math.round(num(amount.value) * 100) / 100, alloc = 0;
    box.querySelectorAll('[data-alloc]').forEach(function (i) { alloc += num(i.value); });
    alloc = Math.round(alloc * 100) / 100;
    document.getElementById('prPvSumAmt').textContent = NPA.money(amt, sym);
    document.getElementById('prPvSumAlloc').textContent = NPA.money(alloc, sym);
    document.getElementById('prPvSumLeft').textContent = NPA.money(Math.max(amt - alloc, 0), sym);
    // Withholding tax (v12): worked on the ex-VAT part of the bills settled (or the whole amount for an advance).
    var rate = whtSel ? Number(whtSel.selectedOptions[0].dataset.rate || 0) : 0, wht = 0;
    if (whtSel) {
      document.getElementById('prPvBaseBox').hidden = !rate;
      if (rate && !baseTouched) {
        var b = 0; box.querySelectorAll('[data-alloc]').forEach(function (i) { b += num(i.value) * Number(i.dataset.net || 1); });
        b += Math.max(amt - alloc, 0);
        base.value = b ? NPA.moneyText((Math.round(b * 100) / 100).toFixed(2), true) : '';
      }
      wht = rate ? Math.round(Math.min(num(base.value), amt) * rate) / 100 : 0;
      document.getElementById('prPvSumWhtBox').hidden = document.getElementById('prPvSumNetBox').hidden = !rate;
      document.getElementById('prPvSumWht').textContent = NPA.money(wht, sym);
      document.getElementById('prPvSumNet').textContent = NPA.money(amt - wht, sym);
    }
    document.getElementById('prPvState').innerHTML = alloc > amt + .004 ? '<span class="pill bad"><i class="fa-solid fa-triangle-exclamation"></i> Allocated more than paid</span>' : (amt > 0 && alloc > 0 && Math.abs(amt - alloc) < .005 ? '<span class="pill good"><i class="fa-solid fa-circle-check"></i> Fully allocated</span>' : '');
    return {amt: amt, alloc: alloc, wht: wht};
  }
  function autoAllocate() {
    var left = num(amount.value);
    box.querySelectorAll('[data-alloc]').forEach(function (i) { var take = Math.min(left, Number(i.dataset.max)); i.value = take > 0 ? NPA.moneyText(take.toFixed(2), true) : ''; left = Math.round((left - take) * 100) / 100; });
    calc();
  }
  sup.addEventListener('change', function () {
    if (!sup.value) { box.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose a supplier to see their unpaid bills.</span></div>'; calc(); return; }
    box.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Loading unpaid bills...</span></div>';
    NPA.post('proc.supplier.outstanding', {supplier_id: sup.value}).then(function (res) {
      if (res.status !== 'success') { box.innerHTML = '<div class="npa-note bad"><i class="fa-solid fa-triangle-exclamation"></i><span>' + NPA.esc(res.message) + '</span></div>'; return; }
      document.getElementById('prPvInfo').textContent = 'We owe ' + NPA.money(res.owed, sym) + (res.supplier.bank_account ? ' · pay to ' + (res.supplier.bank_name || 'bank') + ' ' + res.supplier.bank_account : '') + (res.supplier.tax_id ? ' · TIN ' + res.supplier.tax_id : '');
      if (whtSel) { whtSel.value = res.supplier.wht_code_id && whtSel.querySelector('option[value="' + res.supplier.wht_code_id + '"]') ? res.supplier.wht_code_id : '0'; baseTouched = false;
        document.getElementById('prPvWhtNote').textContent = Number(whtSel.value) ? 'The supplier\'s usual class. ' + (res.supplier.tax_id ? '' : 'They have no TIN on file: add it for their credit note.') : 'Kept back and paid to the tax office for the supplier.'; }
      if (!res.bills.length) { box.innerHTML = '<div class="npa-note good"><i class="fa-solid fa-circle-check"></i><span>No unpaid bills. The full amount will be held as an advance to the supplier.</span></div>'; calc(); return; }
      var h = '<div class="npa-table-wrap"><table class="npa-table npa-lines"><thead><tr><th>Bill</th><th>Due</th><th class="r">Unpaid</th><th class="r" style="width:160px">Pay now</th></tr></thead><tbody>';
      res.bills.forEach(function (b) {
        var overdue = b.due_date && b.due_date < <?= json_encode($today) ?>;
        h += '<tr><td><span class="npa-code">' + NPA.esc(b.voucher_no) + '</span><div class="muted" style="font-size:12px">Their no. ' + NPA.esc(b.reference || '') + ' · ' + NPA.date(b.voucher_date) + '</div></td><td class="num"' + (overdue ? ' style="color:#dc2626"' : '') + '>' + NPA.date(b.due_date) + '</td>' +
          '<td class="r num strong">' + NPA.money(b.outstanding, sym) + '</td><td><input name="alloc[' + b.voucher_id + ']" data-alloc data-net="' + (b.net_share || 1) + '" data-max="' + b.outstanding + '" class="right" inputmode="decimal" placeholder="0.00"></td></tr>';
      });
      box.innerHTML = h + '</tbody></table></div>';
      if (num(amount.value)) autoAllocate(); else calc();
    });
  });
  amount.addEventListener('change', function () { if (box.querySelector('[data-alloc]')) autoAllocate(); });
  form.addEventListener('input', function (e) { if (e.target === base) baseTouched = !!base.value; calc(); });
  if (whtSel) whtSel.addEventListener('change', function () { baseTouched = false; calc(); });
  document.getElementById('prPvAuto').addEventListener('click', autoAllocate);
  NPA.bindForm(form, 'proc.payment.save', page, {
    posting: true, successTitle: 'Payment posted',
    validate: function () {
      var t = calc();
      if (!sup.value) return 'Choose the supplier you paid.';
      if (t.amt <= 0) return 'Enter the amount paid.';
      if (t.alloc > t.amt + .004) return 'The bills settled add up to more than the amount paid.';
      if (whtSel && Number(whtSel.value) && num(base.value) > t.amt + .004) return 'WHT cannot be worked on more than the amount settled.';
      if (t.wht >= t.amt && t.amt > 0) return 'The withholding tax cannot be the whole payment.';
    }
  });
  function resetForm() { form.reset(); baseTouched = false; sup.value = ''; box.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose a supplier to see their unpaid bills.</span></div>'; document.getElementById('prPvInfo').innerHTML = '&nbsp;'; calc(); }
  function openForm() { NPA.modal('prPvWrap', {title: 'New supplier payment', width: 860, onClose: resetForm}); }
  document.querySelectorAll('[data-pv-new]').forEach(function (b) { b.addEventListener('click', openForm); });
}());
</script>
    <?php
    acc_end();
}

<?php

declare(strict_types=1);

// Accounting step 6: Customer Receipt. Dr Cash/Bank, Cr Customer; settle open invoices bill-wise; receivables ageing.
// The receipt form opens in a SweetAlert modal (NPA.modal) from the New receipt buttons.

require_once __DIR__ . '/acc_lib.php';

if (acc_page_start($pdo, 'receipts')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('receipts', 'Customer <em>receipts</em>', 'Record money received from customers.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01');
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $today = date('Y-m-d');
    $deposits = acc_cash_bank_accounts($pdo, $cid);
    $canPost = acc_allowed($pdo, 'sales.receipts.post');
    $canReverse = acc_allowed($pdo, 'sales.receipts.reverse');

    $stmt = $pdo->prepare('SELECT customer_id, code, name FROM np_customer WHERE company_id = ? AND is_active = 1 ORDER BY name');
    $stmt->execute([$cid]);
    $customers = $stmt->fetchAll();

    $list = $pdo->prepare(
        "SELECT v.*, c.name AS customer_name,
                (SELECT a.name FROM np_voucher_line l JOIN np_account a ON a.account_id = l.account_id WHERE l.voucher_id = v.voucher_id AND l.debit > 0 LIMIT 1) AS deposit_to,
                COALESCE((SELECT SUM(amount) FROM np_receipt_allocation WHERE receipt_voucher_id = v.voucher_id), 0) AS allocated
         FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id
         WHERE v.company_id = ? AND v.voucher_type = 'Receipt' AND v.voucher_date BETWEEN ? AND ?
         ORDER BY v.voucher_date DESC, v.voucher_id DESC"
    );
    $list->execute([$cid, $from, $to]);
    $receipts = $list->fetchAll();
    $received = array_sum(array_map(static fn ($r) => $r['status'] === 'Posted' ? (float) $r['total'] : 0, $receipts));

    $ageing = acc_ageing($pdo, $cid, $today);
    $bands = ['current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90p' => 0, 'total' => 0];
    foreach ($ageing as $row) {
        foreach ($bands as $k => $_) {
            $bands[$k] += $row[$k];
        }
    }
    $overdue = $bands['total'] - $bands['current'];

    acc_hero('receipts', 'Customer <em>receipts</em>',
        'Record money in, choose where it was deposited, and settle the customer\'s open invoices oldest first. Anything left over stays on their account as an advance.',
        $company,
        [
            ['icon' => 'fa-hand-holding-dollar', 'label' => 'Received', 'value' => acc_money($received, $sym), 'tone' => 'good', 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-receipt', 'label' => 'Receipts', 'value' => (string) count(array_filter($receipts, static fn ($r) => $r['status'] === 'Posted'))],
            ['icon' => 'fa-file-invoice-dollar', 'label' => 'Open invoices', 'value' => acc_money($bands['total'], $sym)],
            ['icon' => 'fa-clock', 'label' => 'Overdue', 'value' => acc_money($overdue, $sym), 'tone' => $overdue > 0 ? 'bad' : 'good'],
        ],
        $canPost && $customers && $deposits ? '<button class="npa-btn gold" type="button" data-rv-new><i class="fa-solid fa-plus"></i> New receipt</button>' : ''
    );

    if (!$canPost) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty" style="padding:26px"><i class="fa-solid fa-lock"></i><b>You can view receipts but not post them</b><span>Posting needs "Customer Receipt · Post receipts" (sales.receipts.post).</span></div></div>
    <?php elseif (!$customers || !$deposits) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-circle-info"></i>
  <b><?= !$customers ? 'Add a customer first' : 'Add a cash or bank ledger first' ?></b>
  <span><?= !$customers ? 'Receipts are recorded against a customer.' : 'Receipts are deposited into a ledger under Cash-in-Hand or Bank Accounts.' ?></span></div></div>
    <?php else : ?>
<style>
  .rv-sum{display:flex;flex-wrap:wrap;align-items:center;gap:10px 18px;margin-top:18px;padding:14px 16px;border-radius:16px;background:#f5f6ff;border:1px solid #e3e5fb}
  .rv-sum div{min-width:120px}.rv-sum small{display:block;color:#64748b;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
  .rv-sum b{display:block;font-family:"Plus Jakarta Sans",sans-serif;font-size:18px;font-variant-numeric:tabular-nums}
  .rv-sum .grow{flex:1}.rv-sum .pill{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700}
  .rv-sum .pill.good{background:#ecfdf5;color:#047857}.rv-sum .pill.bad{background:#fef2f2;color:#b91c1c}
</style>
<div id="npaRvWrap" hidden>
<p class="npa-modal-sub">Dr the cash or bank ledger · Cr the customer's ledger. The number is given when you post.</p>
<form id="npaRvForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
  <div class="npa-form">
    <div class="npa-field full"><label>Received from <span class="req">*</span></label><select name="customer_id" id="npaRvCustomer" required>
      <option value="">Choose a customer</option>
      <?php foreach ($customers as $c) : ?><option value="<?= (int) $c['customer_id'] ?>"><?= e($c['code'] . ' · ' . $c['name']) ?></option><?php endforeach; ?>
    </select><small id="npaRvInfo">&nbsp;</small></div>
    <div class="npa-field"><label>Date <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e($today) ?>" min="<?= e($company['books_begin']) ?>" required></div>
    <div class="npa-field"><label>Amount received <span class="req">*</span></label><input name="amount" id="npaRvAmount" class="right" inputmode="decimal" placeholder="0.00" required></div>
    <div class="npa-field"><label>Deposit to <span class="req">*</span></label><select name="deposit_account" required>
      <?php foreach ($deposits as $d) : ?><option value="<?= (int) $d['account_id'] ?>"><?= e($d['name']) ?> (<?= e($d['group_name']) ?>)</option><?php endforeach; ?>
    </select></div>
    <div class="npa-field"><label>Reference</label><input name="reference" maxlength="100" placeholder="Transfer, cheque or teller no."></div>
  </div>

  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin:20px 0 8px">
    <h3 style="font-size:14px">Settle invoices</h3>
    <button class="npa-btn ghost sm" type="button" id="npaRvAuto"><i class="fa-solid fa-wand-magic-sparkles"></i> Allocate oldest first</button>
  </div>
  <div id="npaRvInvoices"><div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose a customer to see their open invoices.</span></div></div>
  <div class="npa-field" style="margin-top:16px"><label>Narration</label><textarea name="narration" maxlength="500" placeholder="Optional"></textarea></div>

  <div class="rv-sum">
    <div><small>Amount received</small><b id="npaRvSumAmt"><?= e($sym) ?>0.00</b></div>
    <div><small>Settles invoices</small><b id="npaRvSumAlloc"><?= e($sym) ?>0.00</b></div>
    <div><small>On account</small><b id="npaRvSumLeft"><?= e($sym) ?>0.00</b></div>
    <div class="grow"><span id="npaRvName" hidden></span><span id="npaRvState"></span></div>
    <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post receipt</button>
  </div>
</form>
</div>
    <?php endif; ?>

<div class="npa-grid half">
  <section class="npa-card">
    <div class="npa-card-h"><div><h2>Receipts</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?></p></div>
      <div class="npa-bar"><form class="npa-toolbar" id="npaRvFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
</div></div>
    <?php if (!$receipts) : ?>
      <div class="npa-empty"><i class="fa-solid fa-receipt"></i><b>No receipts in this period</b></div>
    <?php else : ?>
    <div class="npa-table-wrap"><table class="npa-table">
      <thead><tr><th>Receipt</th><th>Customer</th><th class="r">Amount</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($receipts as $r) : $cancelled = $r['status'] !== 'Posted'; ?>
        <tr<?= $cancelled ? ' style="opacity:.55"' : '' ?>>
          <td><a href="#" data-view="<?= (int) $r['voucher_id'] ?>"><span class="npa-code"><?= e($r['voucher_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($r['voucher_date'])) ?></div></td>
          <td><?= e($r['customer_name']) ?><div class="muted" style="font-size:12px">Into <?= e($r['deposit_to']) ?><?= $cancelled ? ' · <span style="color:#b45309">' . e($r['status']) . '</span>' : ((float) $r['total'] - (float) $r['allocated'] > 0.004 ? ' · ' . e(acc_money((float) $r['total'] - (float) $r['allocated'], $sym)) . ' on account' : '') ?></div></td>
          <td class="r num strong"><?= e(acc_money($r['total'], $sym)) ?></td>
          <td><div class="npa-row-actions">
            <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="accounting/print_voucher.php?id=<?= (int) $r['voucher_id'] ?>"><i class="fa-solid fa-print"></i></a>
            <?php if (!$cancelled && $canReverse) : ?><button class="npa-btn danger sm icon" type="button" title="Reverse" data-cancel="<?= (int) $r['voucher_id'] ?>" data-no="<?= e($r['voucher_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <section class="npa-card">
    <div class="npa-card-h"><div><h2>Receivables ageing</h2><p>Open invoices by days past due, as at <?= e(acc_date($today)) ?>.</p></div></div>
    <?php if (!$ageing) : ?>
      <div class="npa-empty"><i class="fa-solid fa-circle-check"></i><b>Nothing outstanding</b><span>Every invoice is settled.</span></div>
    <?php else : ?>
    <div class="npa-table-wrap"><table class="npa-table">
      <thead><tr><th>Customer</th><th class="r">Not due</th><th class="r">1-30</th><th class="r">31-60</th><th class="r">61-90</th><th class="r">90+</th><th class="r">Total</th></tr></thead>
      <tbody>
      <?php foreach ($ageing as $a) : ?>
        <tr><td><b><?= e($a['customer']) ?></b><div class="muted" style="font-size:12px"><?= (int) $a['count'] ?> invoice<?= $a['count'] === 1 ? '' : 's' ?></div></td>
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
  var page = 'accounting/receipts.php', sym = <?= json_encode($sym) ?>;
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); NPA.view(b.dataset.view); }); });
  document.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', function () { NPA.cancel(b.dataset.cancel, b.dataset.no, page); }); });
  document.getElementById('npaRvFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });

  var form = document.getElementById('npaRvForm');
  if (!form) return;
  var cust = document.getElementById('npaRvCustomer'), box = document.getElementById('npaRvInvoices'), amount = document.getElementById('npaRvAmount');
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function calc() {
    var amt = Math.round(num(amount.value) * 100) / 100, alloc = 0;
    box.querySelectorAll('[data-alloc]').forEach(function (i) { alloc += num(i.value); });
    alloc = Math.round(alloc * 100) / 100;
    document.getElementById('npaRvSumAmt').textContent = NPA.money(amt, sym);
    document.getElementById('npaRvSumAlloc').textContent = NPA.money(alloc, sym);
    document.getElementById('npaRvSumLeft').textContent = NPA.money(Math.max(amt - alloc, 0), sym);
    var state = document.getElementById('npaRvState');
    state.innerHTML = alloc > amt + .004 ? '<span class="pill bad"><i class="fa-solid fa-triangle-exclamation"></i> Allocated more than received</span>' : (amt > 0 && alloc > 0 && Math.abs(amt - alloc) < .005 ? '<span class="pill good"><i class="fa-solid fa-circle-check"></i> Fully allocated</span>' : '');
    return {amt: amt, alloc: alloc};
  }
  function autoAllocate() {
    var left = num(amount.value);
    box.querySelectorAll('[data-alloc]').forEach(function (i) { var take = Math.min(left, Number(i.dataset.max)); i.value = take > 0 ? NPA.moneyText(take.toFixed(2), true) : ''; left = Math.round((left - take) * 100) / 100; });
    calc();
  }
  cust.addEventListener('change', function () {
    var opt = cust.selectedOptions[0];
    document.getElementById('npaRvName').textContent = opt && opt.value ? opt.textContent : 'No customer selected';
    if (!cust.value) { box.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose a customer to see their open invoices.</span></div>'; calc(); return; }
    box.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Loading open invoices...</span></div>';
    NPA.post('customer.outstanding', {customer_id: cust.value}).then(function (res) {
      if (res.status !== 'success') { box.innerHTML = '<div class="npa-note bad"><i class="fa-solid fa-triangle-exclamation"></i><span>' + NPA.esc(res.message) + '</span></div>'; return; }
      document.getElementById('npaRvInfo').textContent = 'Ledger balance ' + NPA.drcr(res.balance, sym);
      if (!res.invoices.length) { box.innerHTML = '<div class="npa-note good"><i class="fa-solid fa-circle-check"></i><span>No open invoices. The full amount will be held on account as an advance.</span></div>'; calc(); return; }
      var h = '<div class="npa-table-wrap"><table class="npa-table npa-lines"><thead><tr><th>Invoice</th><th>Due</th><th class="r">Outstanding</th><th class="r" style="width:160px">Settle now</th></tr></thead><tbody>';
      res.invoices.forEach(function (i) {
        var overdue = i.due_date && i.due_date < <?= json_encode($today) ?>;
        h += '<tr><td><span class="npa-code">' + NPA.esc(i.voucher_no) + '</span><div class="muted" style="font-size:12px">' + NPA.date(i.voucher_date) + '</div></td><td class="num"' + (overdue ? ' style="color:#dc2626"' : '') + '>' + NPA.date(i.due_date) + '</td>' +
          '<td class="r num strong">' + NPA.money(i.outstanding, sym) + '</td><td><input name="alloc[' + i.voucher_id + ']" data-alloc data-max="' + i.outstanding + '" class="right" inputmode="decimal" placeholder="0.00"></td></tr>';
      });
      box.innerHTML = h + '</tbody></table></div>';
      if (num(amount.value)) autoAllocate(); else calc();
    });
  });
  amount.addEventListener('change', function () { if (box.querySelector('[data-alloc]')) autoAllocate(); });
  form.addEventListener('input', calc);
  document.getElementById('npaRvAuto').addEventListener('click', autoAllocate);

  NPA.bindForm(form, 'receipt.save', page, {
    posting: true,
    successTitle: 'Receipt posted',
    validate: function () {
      var t = calc();
      if (!cust.value) return 'Choose the customer who paid.';
      if (t.amt <= 0) return 'Enter the amount received.';
      if (t.alloc > t.amt + .004) return 'The invoices settled add up to more than the amount received.';
    }
  });

  // New receipt opens the form in a modal; closing it clears the form for next time.
  function resetForm() {
    form.reset(); cust.value = '';
    box.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-info"></i><span>Choose a customer to see their open invoices.</span></div>';
    document.getElementById('npaRvInfo').innerHTML = '&nbsp;';
    calc();
  }
  function openForm() { NPA.modal('npaRvWrap', {title: 'New customer receipt', width: 860, onClose: resetForm}); }
  document.querySelectorAll('[data-rv-new]').forEach(function (b) { b.addEventListener('click', openForm); });
  if (<?= isset($_GET['new']) ? 'true' : 'false' ?>) setTimeout(openForm, 50);
}());
</script>
    <?php
    acc_end();
}

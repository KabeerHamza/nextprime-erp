<?php

declare(strict_types=1);

// Accounting step 5: Journal Posting. Balanced multi-line journal vouchers, plus the Day Book of every voucher.

require_once __DIR__ . '/acc_lib.php';

if (acc_page_start($pdo, 'journal')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('journal', 'Journal <em>vouchers</em>', 'Balanced journal vouchers and the day book.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01');
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $type = in_array($_GET['type'] ?? '', ['Sales', 'Purchase', 'Journal', 'Receipt', 'Payment', 'CreditNote', 'Refund', 'VatReturn', 'TaxPayment', 'Reversal'], true) ? (string) $_GET['type'] : '';
    $groups = acc_groups($pdo, $cid);
    $accounts = acc_accounts($pdo, $cid);
    $options = acc_account_options($accounts, $groups);
    $canPost = acc_allowed($pdo, 'finance.journals.post');
    $canReverse = acc_allowed($pdo, 'finance.journals.reverse');

    $sql = "SELECT v.*, COALESCE(c.name, sp.name) AS customer_name,
                   (SELECT GROUP_CONCAT(CONCAT(a.name, IF(l.debit > 0, ' Dr', ' Cr')) ORDER BY l.sort_order SEPARATOR ' · ')
                    FROM np_voucher_line l JOIN np_account a ON a.account_id = l.account_id WHERE l.voucher_id = v.voucher_id) AS accounts
            FROM np_voucher v LEFT JOIN np_customer c ON c.customer_id = v.customer_id LEFT JOIN np_supplier sp ON sp.supplier_id = v.supplier_id
            WHERE v.company_id = ? AND v.voucher_date BETWEEN ? AND ?" . ($type ? ' AND v.voucher_type = ?' : '') . '
            ORDER BY v.voucher_date DESC, v.voucher_id DESC LIMIT 500';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($type ? [$cid, $from, $to, $type] : [$cid, $from, $to]);
    $daybook = $stmt->fetchAll();

    $counts = ['Sales' => 0, 'Purchase' => 0, 'Journal' => 0, 'Receipt' => 0, 'Payment' => 0, 'CreditNote' => 0, 'Refund' => 0, 'VatReturn' => 0, 'TaxPayment' => 0, 'Reversal' => 0];
    $value = 0.0;
    foreach ($daybook as $v) {
        if ($v['status'] !== 'Cancelled') {
            $counts[$v['voucher_type']]++;
            $value += (float) $v['total'];
        }
    }

    acc_hero('journal', 'Journal <em>vouchers</em>',
        'Record adjustments, accruals, capital and anything that is not a sale or a receipt. Debits must equal credits before NextPrime will post.',
        $company,
        [
            ['icon' => 'fa-book', 'label' => 'Journals', 'value' => (string) $counts['Journal'], 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-file-invoice', 'label' => 'Sales vouchers', 'value' => (string) $counts['Sales']],
            ['icon' => 'fa-hand-holding-dollar', 'label' => 'Receipts', 'value' => (string) $counts['Receipt']],
            ['icon' => 'fa-scale-balanced', 'label' => 'Value posted', 'value' => acc_money($value, $sym)],
        ]
    );
    ?>
<?php if (!$canPost) : ?><div class="npa-card" style="margin-top:20px"><div class="npa-empty" style="padding:26px"><i class="fa-solid fa-lock"></i><b>You can view the day book but not post journals</b><span>Posting needs "Journal · Post journals" (finance.journals.post).</span></div></div><?php endif; ?>
<form id="npaJvForm" data-no-ajax="true" autocomplete="off"<?= $canPost ? '' : ' hidden' ?>><?= csrf_field() ?>
<div class="npa-grid two">
  <section class="npa-card">
    <div class="npa-card-h"><div><h2>New journal voucher</h2><p>One account per line, either a debit or a credit.</p></div></div>
    <div class="npa-card-b">
      <div class="npa-form">
        <div class="npa-field"><label>Date <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
        <div class="npa-field"><label>Reference</label><input name="reference" maxlength="100" placeholder="Optional"></div>
      </div>
      <div class="npa-table-wrap" style="margin-top:18px"><table class="npa-table npa-lines" id="npaJvLines">
        <thead><tr><th>Account</th><th class="r" style="width:150px">Debit</th><th class="r" style="width:150px">Credit</th><th style="width:200px">Line note</th><th style="width:44px"></th></tr></thead>
        <tbody></tbody>
      </table></div>
      <button class="npa-btn ghost sm" type="button" id="npaJvAdd" style="margin-top:10px"><i class="fa-solid fa-plus"></i> Add line</button>
      <div class="npa-field" style="margin-top:18px"><label>Narration <span class="req">*</span></label><textarea name="narration" maxlength="500" required placeholder="Why this entry is being made"></textarea></div>
    </div>
  </section>

  <aside class="npa-sticky">
    <div class="npa-summary">
      <div class="top"><small>Balance check</small><h3>Debits must equal credits</h3><p>The difference must be zero to post.</p></div>
      <div class="lines">
        <div class="ln"><span>Total debit</span><b id="npaJvDr" class="num"><?= e($sym) ?>0.00</b></div>
        <div class="ln"><span>Total credit</span><b id="npaJvCr" class="num"><?= e($sym) ?>0.00</b></div>
        <div class="ln total"><span>Difference</span><b id="npaJvDiff" class="num"><?= e($sym) ?>0.00</b></div>
        <div id="npaJvState"></div>
      </div>
      <div class="foot"><button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post journal</button><p class="msg" id="npaJvMsg"></p></div>
    </div>
  </aside>
</div>
</form>

<section class="npa-card" style="margin-top:18px">
  <div class="npa-card-h"><div><h2>Day book</h2><p>Every voucher, <?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?>.</p></div>
    <form class="npa-toolbar" id="npaDbFilter" data-no-ajax="true">
      <select name="type"><option value="">All vouchers</option><?php foreach (['Sales', 'Purchase', 'Journal', 'Receipt', 'Payment', 'CreditNote', 'Refund', 'VatReturn', 'TaxPayment', 'Reversal'] as $t) : ?><option value="<?= $t ?>" <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select>
      <input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i> Show</button></form></div>
  <?php if (!$daybook) : ?>
    <div class="npa-empty"><i class="fa-solid fa-book-open"></i><b>Nothing posted in this period</b></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Date</th><th>Voucher</th><th>Type</th><th>Particulars</th><th class="r">Amount</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($daybook as $v) : $cancelled = $v['status'] !== 'Posted'; ?>
      <tr<?= $cancelled ? ' style="opacity:.55"' : '' ?>>
        <td class="num"><?= e(acc_date($v['voucher_date'])) ?></td>
        <td><a href="#" data-view="<?= (int) $v['voucher_id'] ?>"><span class="npa-code"><?= e($v['voucher_no']) ?></span></a></td>
        <td><span class="npa-badge <?= (['Sales' => 'info', 'Purchase' => 'info', 'Journal' => 'mute', 'Receipt' => 'good', 'Payment' => 'good', 'Reversal' => 'warn'][$v['voucher_type']] ?? 'mute') ?>"><?= e($v['voucher_type']) ?></span><?= $v['status'] === 'Reversed' ? ' <span class="npa-badge warn">Reversed</span>' : ($v['status'] === 'Cancelled' ? ' <span class="npa-badge bad">Cancelled</span>' : '') ?></td>
        <td><?= $v['customer_name'] ? '<b>' . e($v['customer_name']) . '</b><div class="muted" style="font-size:12px">' : '<div>' ?><?= e($v['accounts']) ?></div><?= $v['narration'] ? '<div class="muted" style="font-size:12px;font-style:italic">' . e(mb_strimwidth((string) $v['narration'], 0, 90, '…')) . '</div>' : '' ?></td>
        <td class="r num strong"><?= e(acc_money($v['total'], $sym)) ?></td>
        <td><div class="npa-row-actions">
          <button class="npa-btn ghost sm icon" type="button" title="View" data-view="<?= (int) $v['voucher_id'] ?>"><i class="fa-solid fa-eye"></i></button>
          <?php if (!$cancelled && $v['voucher_type'] === 'Journal' && $canReverse) : ?><button class="npa-btn danger sm icon" type="button" title="Reverse" data-cancel="<?= (int) $v['voucher_id'] ?>" data-no="<?= e($v['voucher_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<template id="npaJvOptions"><option value="">Choose account</option><?= $options ?></template>
<script>
(function () {
  var page = 'accounting/journal.php', sym = <?= json_encode($sym) ?>;
  var form = document.getElementById('npaJvForm'), body = document.querySelector('#npaJvLines tbody');
  var opts = document.getElementById('npaJvOptions').innerHTML;
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function addRow(focus) {
    var tr = document.createElement('tr');
    tr.innerHTML = '<td><select name="line_account[]">' + opts + '</select></td><td><input name="line_debit[]" class="right" inputmode="decimal" placeholder="0.00"></td>' +
      '<td><input name="line_credit[]" class="right" inputmode="decimal" placeholder="0.00"></td><td><input name="line_note[]" maxlength="255" placeholder="Optional"></td>' +
      '<td><button class="rm" type="button" title="Remove"><i class="fa-solid fa-trash-can"></i></button></td>';
    body.appendChild(tr);
    var dr = tr.querySelector('[name="line_debit[]"]'), cr = tr.querySelector('[name="line_credit[]"]');
    // Typing on one side clears the other; a line is either a debit or a credit.
    dr.addEventListener('input', function () { if (num(dr.value)) cr.value = ''; });
    cr.addEventListener('input', function () { if (num(cr.value)) dr.value = ''; });
    tr.querySelector('.rm').addEventListener('click', function () { if (body.children.length > 2) { tr.remove(); calc(); } });
    if (focus) tr.querySelector('select').focus();
  }
  function calc() {
    var dr = 0, cr = 0;
    body.querySelectorAll('tr').forEach(function (tr) { dr += num(tr.querySelector('[name="line_debit[]"]').value); cr += num(tr.querySelector('[name="line_credit[]"]').value); });
    dr = Math.round(dr * 100) / 100; cr = Math.round(cr * 100) / 100;
    var diff = Math.round((dr - cr) * 100) / 100;
    document.getElementById('npaJvDr').textContent = NPA.money(dr, sym);
    document.getElementById('npaJvCr').textContent = NPA.money(cr, sym);
    document.getElementById('npaJvDiff').textContent = NPA.money(Math.abs(diff), sym);
    document.getElementById('npaJvState').innerHTML = dr === 0 ? '' : (diff === 0 ? '<div class="pill good"><i class="fa-solid fa-circle-check"></i> Balanced, ready to post</div>' : '<div class="pill bad"><i class="fa-solid fa-triangle-exclamation"></i> ' + (diff > 0 ? 'Credits short by ' : 'Debits short by ') + NPA.money(Math.abs(diff), sym) + '</div>');
    return {dr: dr, cr: cr, diff: diff};
  }
  form.addEventListener('input', calc);
  document.getElementById('npaJvAdd').addEventListener('click', function () { addRow(true); });
  addRow(false); addRow(false); calc();

  NPA.bindForm(form, 'journal.save', page, {
    posting: true,
    successTitle: 'Journal posted',
    validate: function () {
      var t = calc(), msg = document.getElementById('npaJvMsg'); msg.textContent = '';
      if (!t.dr) { msg.textContent = 'Enter the amounts.'; return false; }
      if (t.diff !== 0) { msg.textContent = 'Debits and credits must be equal.'; return false; }
      if (form.narration.value.trim().length < 3) { msg.textContent = 'Add a narration.'; return false; }
    }
  });

  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); NPA.view(b.dataset.view); }); });
  document.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', function () { NPA.cancel(b.dataset.cancel, b.dataset.no, page); }); });
  document.getElementById('npaDbFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value, type: this.type.value}); });
}());
</script>
    <?php
    acc_end();
}

<?php

declare(strict_types=1);

// Procurement step 4: Purchase Invoices (supplier bills, Tally "Purchase" voucher).
// Dr Purchases / expense ledgers | Dr VAT Input | Cr Supplier. A bill can be matched to a goods receipt (the lines are
// copied from it and any difference in value is reported), and the same supplier invoice number cannot post twice.

require_once __DIR__ . '/proc_lib.php';
require_once __DIR__ . '/../inventory/inv_ui.php';

if (acc_page_start($pdo, 'purchase_invoices')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('purchase_invoices', 'Purchase <em>invoices</em>', 'Supplier bills posted to the books.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canPost = acc_allowed($pdo, 'procurement.invoices.post');
    $canReverse = acc_allowed($pdo, 'procurement.invoices.reverse');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-m-01', strtotime('-2 months'));
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $suppliers = proc_suppliers($pdo, $cid, true);
    $ledgers = proc_bill_ledgers($pdo, $cid);
    $purchases = acc_system_account($pdo, $cid, 'purchases');
    $groups = acc_groups($pdo, $cid);
    $bills = proc_bills($pdo, $cid, ['from' => $from, 'to' => $to]);
    $billed = array_sum(array_map(static fn ($b) => $b['status'] === 'Posted' ? (float) $b['total'] : 0, $bills));
    $allOpen = proc_bills($pdo, $cid, ['posted_only' => true, 'open_only' => true]);
    $unpaid = array_sum(array_column($allOpen, 'outstanding'));
    $dueSoon = array_sum(array_map(static fn ($b) => ($b['due_date'] ?: $b['voucher_date']) <= date('Y-m-d', strtotime('+7 days')) ? $b['outstanding'] : 0, $allOpen));

    $ledgerOptions = '';
    $byGroup = [];
    foreach ($ledgers as $l) {
        $byGroup[acc_group_path($groups, (int) $l['group_id'])][] = $l;
    }
    ksort($byGroup);
    foreach ($byGroup as $g => $list) {
        $ledgerOptions .= '<optgroup label="' . e($g) . '">';
        foreach ($list as $l) {
            $ledgerOptions .= '<option value="' . (int) $l['account_id'] . '"' . ($purchases && (int) $l['account_id'] === (int) $purchases['account_id'] ? ' selected' : '') . '>' . e($l['code'] . ' · ' . $l['name']) . '</option>';
        }
        $ledgerOptions .= '</optgroup>';
    }

    inv_assets();
    acc_hero('purchase_invoices', 'Purchase <em>invoices</em>',
        'Post the supplier\'s bill: it charges Purchases (or an expense) and adds what you owe to the supplier\'s ledger. Match it to a goods receipt when the goods came in on one.',
        $company,
        [
            ['icon' => 'fa-file-invoice-dollar', 'label' => 'Billed', 'value' => acc_money($billed, $sym), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-scale-unbalanced', 'label' => 'Unpaid', 'value' => acc_money($unpaid, $sym), 'note' => count($allOpen) . ' bill' . (count($allOpen) === 1 ? '' : 's')],
            ['icon' => 'fa-calendar-day', 'label' => 'Due within 7 days', 'value' => acc_money($dueSoon, $sym), 'tone' => $dueSoon > 0 ? 'bad' : 'good'],
        ],
        $canPost && $suppliers ? '<button class="npa-btn gold" type="button" data-pi-new><i class="fa-solid fa-plus"></i> New bill</button>' : ''
    );

    if ($canPost && $suppliers) : ?>
<div id="prPiWrap" hidden>
  <p class="npa-modal-sub">Dr the purchase or expense ledger (and VAT Input) · Cr the supplier. The number (PI-...) is given when you post.</p>
  <form id="prPiForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-form">
      <div class="npa-field full"><label>Supplier <span class="req">*</span></label><select name="supplier_id" id="prPiSup" required><option value="">Choose a supplier</option><?php foreach ($suppliers as $sp) : ?><option value="<?= (int) $sp['supplier_id'] ?>" data-days="<?= (int) $sp['credit_days'] ?>"><?= e($sp['code'] . ' · ' . $sp['name']) ?></option><?php endforeach; ?></select><small id="prPiInfo">&nbsp;</small></div>
      <div class="npa-field"><label>Supplier's invoice no. <span class="req">*</span></label><input name="reference" maxlength="100" required placeholder="As printed on their bill"></div>
      <div class="npa-field"><label>Goods receipt</label><select name="grn_id" id="prPiGrn"><option value="">None (services, or no receipt)</option></select></div>
      <div class="npa-field"><label>Bill date <span class="req">*</span></label><input type="date" name="voucher_date" id="prPiDate" value="<?= e(date('Y-m-d')) ?>" min="<?= e($company['books_begin']) ?>" required></div>
      <div class="npa-field"><label>Due date</label><input type="date" name="due_date" id="prPiDue"><small>From the supplier's credit days if left blank.</small></div>
    </div>
    <div class="npa-table-wrap" style="margin-top:16px"><table class="npa-table npa-lines"><thead><tr><th>Description</th><th style="width:210px">Ledger</th><th class="r" style="width:100px">Qty</th><th class="r" style="width:140px">Rate</th><th class="r" style="width:130px">Amount</th><th style="width:44px"></th></tr></thead><tbody id="prPiLines"></tbody></table></div>
    <button class="npa-btn ghost sm" type="button" id="prPiAdd" style="margin-top:10px"><i class="fa-solid fa-plus"></i> Add line</button>
    <div class="npa-form" style="margin-top:14px">
      <div class="npa-field full"><label>Narration</label><textarea name="narration" maxlength="500" placeholder="Optional"></textarea></div>
      <?php if ((float) $company['vat_rate'] > 0) : ?><div class="full"><label class="npa-check"><input type="checkbox" name="apply_vat" value="1" id="prPiVat"> Supplier charged VAT at <?= e(rtrim(rtrim(number_format((float) $company['vat_rate'], 2), '0'), '.')) ?>% (posted to VAT Input)</label></div><?php endif; ?>
    </div>
    <div class="inv-total"><div><small>Subtotal</small><b id="prPiSub"><?= e(acc_money(0, $sym)) ?></b></div><div><small>VAT</small><b id="prPiTax"><?= e(acc_money(0, $sym)) ?></b></div><div><small>Bill total</small><b id="prPiTotal"><?= e(acc_money(0, $sym)) ?></b></div>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post bill</button></div>
    <p class="muted" id="prPiMatch" style="margin:8px 0 0;font-size:12.5px;text-align:right"></p>
  </form>
  <template id="prPiRow"><tr>
    <td><input name="item_desc[]" maxlength="255" placeholder="What was bought"></td>
    <td><select name="item_ledger[]"><?= $ledgerOptions ?></select></td>
    <td><input name="item_qty[]" class="right" inputmode="decimal" value="1"></td>
    <td><input name="item_rate[]" class="right" inputmode="decimal" placeholder="0.00"></td>
    <td class="r num strong" data-amt></td>
    <td><button type="button" class="rm" data-rm title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
  </tr></template>
</div>
    <?php elseif (!$suppliers) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-truck-field"></i><b>Add a supplier first</b><span>A bill is posted to a supplier's ledger.</span>
  <a class="npa-btn" href="#" data-load-page="procurement/suppliers.php" style="margin-top:8px"><i class="fa-solid fa-arrow-right"></i> Suppliers</a></div></div>
    <?php endif; ?>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Bills</h2><p><?= e(acc_date($from)) ?> to <?= e(acc_date($to)) ?></p></div>
    <div class="npa-bar"><form class="npa-toolbar" id="prPiFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
</div></div>
  <?php if (!$bills) : ?>
    <div class="npa-empty"><i class="fa-solid fa-file-invoice-dollar"></i><b>No bills in this period</b></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Bill</th><th>Supplier</th><th>Due</th><th class="r">Total</th><th class="r">Unpaid</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($bills as $b) : $live = $b['status'] === 'Posted'; $overdue = $live && $b['outstanding'] > 0 && ($b['due_date'] ?: $b['voucher_date']) < date('Y-m-d'); ?>
      <tr<?= $live ? '' : ' style="opacity:.55"' ?>>
        <td><a href="#" data-view="<?= (int) $b['voucher_id'] ?>"><span class="npa-code"><?= e($b['voucher_no']) ?></span></a><div class="muted" style="font-size:12px"><?= e(acc_date($b['voucher_date'])) ?><?= $b['grn_no'] ? ' · ' . e($b['grn_no']) : '' ?></div></td>
        <td><?= e($b['supplier_name']) ?><div class="muted" style="font-size:12px">Their no. <?= e((string) $b['reference']) ?><?= $live ? '' : ' · <span style="color:#b45309">' . e($b['status']) . '</span>' ?></div></td>
        <td class="num"<?= $overdue ? ' style="color:#dc2626"' : '' ?>><?= e(acc_date($b['due_date'])) ?></td>
        <td class="r num strong"><?= e(acc_money($b['total'], $sym)) ?></td>
        <td class="r num"><?= $live ? ($b['outstanding'] > 0.004 ? e(acc_money($b['outstanding'], $sym)) : '<span class="npa-badge good">Paid</span>') : '' ?></td>
        <td><div class="npa-row-actions">
          <button class="npa-btn ghost sm icon" type="button" title="View" data-view="<?= (int) $b['voucher_id'] ?>"><i class="fa-solid fa-eye"></i></button>
          <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="accounting/print_voucher.php?id=<?= (int) $b['voucher_id'] ?>"><i class="fa-solid fa-print"></i></a>
          <?php if ($live && $b['paid'] <= 0 && $canReverse) : ?><button class="npa-btn danger sm icon" type="button" title="Reverse" data-cancel="<?= (int) $b['voucher_id'] ?>" data-no="<?= e($b['voucher_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(function () {
  var page = 'procurement/purchase_invoices.php', sym = <?= json_encode($sym) ?>, vatRate = <?= json_encode((float) $company['vat_rate']) ?>, purchasesId = <?= json_encode($purchases ? (int) $purchases['account_id'] : 0) ?>;
  document.getElementById('prPiFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); NPA.view(b.dataset.view); }); });
  document.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', function () { NPA.cancel(b.dataset.cancel, b.dataset.no, page); }); });

  var form = document.getElementById('prPiForm');
  if (!form) return;
  var body = document.getElementById('prPiLines'), sup = document.getElementById('prPiSup'), grn = document.getElementById('prPiGrn'), vat = document.getElementById('prPiVat'), grnValue = null;
  function calc() {
    var sub = 0;
    body.querySelectorAll('tr').forEach(function (tr) { var a = Math.round(INV.num(tr.querySelector('[name="item_qty[]"]').value) * INV.num(tr.querySelector('[name="item_rate[]"]').value) * 100) / 100; tr.querySelector('[data-amt]').textContent = a ? NPA.money(a, sym) : ''; sub += a; });
    var tax = vat && vat.checked ? Math.round(sub * vatRate) / 100 : 0;
    document.getElementById('prPiSub').textContent = NPA.money(sub, sym);
    document.getElementById('prPiTax').textContent = NPA.money(tax, sym);
    document.getElementById('prPiTotal').textContent = NPA.money(sub + tax, sym);
    var m = document.getElementById('prPiMatch');
    m.textContent = grnValue === null ? '' : (Math.abs(grnValue - sub) < .005 ? 'Matches the goods received (' + NPA.money(grnValue, sym) + ').' : 'Goods received were worth ' + NPA.money(grnValue, sym) + ' before VAT; this bill differs by ' + NPA.money(sub - grnValue, sym) + '.');
    m.style.color = grnValue !== null && Math.abs(grnValue - sub) >= .005 ? '#b45309' : '';
  }
  var editor = INV.lines(body, document.getElementById('prPiRow'), document.getElementById('prPiAdd'), calc);
  if (vat) vat.addEventListener('change', calc);
  function dueFromDays() { var o = sup.selectedOptions[0]; if (!o || !o.value) return; var d = new Date(form.voucher_date.value); if (isNaN(d)) return; d.setDate(d.getDate() + Number(o.dataset.days || 0)); form.due_date.value = d.toISOString().slice(0, 10); }
  form.voucher_date.addEventListener('change', dueFromDays);
  sup.addEventListener('change', function () {
    grn.innerHTML = '<option value="">None (services, or no receipt)</option>'; grnValue = null; dueFromDays();
    if (!sup.value) return;
    NPA.post('proc.supplier.outstanding', {supplier_id: sup.value}).then(function (res) {
      if (res.status !== 'success') return;
      document.getElementById('prPiInfo').textContent = 'We owe ' + NPA.money(res.owed, sym) + ' · ' + res.bills.length + ' unpaid bill' + (res.bills.length === 1 ? '' : 's') + (res.grns.length ? ' · ' + res.grns.length + ' receipt' + (res.grns.length === 1 ? '' : 's') + ' not billed' : '');
      res.grns.forEach(function (g) { var o = document.createElement('option'); o.value = g.grn_id; o.textContent = g.grn_no + ' · ' + NPA.date(g.grn_date) + (g.po_no ? ' · ' + g.po_no : '') + ' · ' + NPA.money(g.value, sym); grn.appendChild(o); });
    });
  });
  grn.addEventListener('change', function () {
    grnValue = null;
    if (!grn.value) { calc(); return; }
    NPA.post('proc.grn.get', {grn_id: grn.value}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
      editor.clear();
      res.grn.lines.forEach(function (l) {
        var r = editor.add();
        r.querySelector('[name="item_desc[]"]').value = l.name; r.querySelector('[name="item_qty[]"]').value = INV.qty(l.quantity).replace(/,/g, '');
        r.querySelector('[name="item_rate[]"]').value = NPA.moneyText(Number(l.rate).toFixed(2), true);
        if (purchasesId) r.querySelector('select').value = purchasesId;
      });
      grnValue = Number(res.grn.value);
      if (!form.reference.value && res.grn.reference) form.reference.placeholder = 'Their bill no. (delivery note was ' + res.grn.reference + ')';
      calc();
    });
  });
  NPA.bindForm(form, 'proc.bill.save', page, {
    posting: true, successTitle: 'Bill posted',
    validate: function () {
      if (!sup.value) return 'Choose the supplier.';
      if (!form.reference.value.trim()) return "Enter the supplier's invoice number.";
      var bad = null, any = false;
      body.querySelectorAll('tr').forEach(function (tr) { var d = tr.querySelector('[name="item_desc[]"]').value.trim(), r = INV.num(tr.querySelector('[name="item_rate[]"]').value); if (!d && !r) return; any = true; if (!d) bad = 'Each line needs a description.'; });
      return bad || (any ? undefined : 'Add at least one line.');
    }
  });
  function resetForm() { form.reset(); editor.clear(); editor.add(); grn.innerHTML = '<option value="">None (services, or no receipt)</option>'; grnValue = null; document.getElementById('prPiInfo').innerHTML = '&nbsp;'; calc(); }
  resetForm();
  document.querySelectorAll('[data-pi-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('prPiWrap', {title: 'New purchase invoice', width: 980, onClose: resetForm}); }); });
}());
</script>
    <?php
    acc_end();
}

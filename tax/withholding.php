<?php

declare(strict_types=1);

// Tax & Compliance: Withholding Tax (v12). WHT deducted from supplier payments, the credit note for each supplier, the
// schedule for the tax office, remitting (TP-), and the WHT classes and rates. Filters, selection and CSV run in the browser.

require_once __DIR__ . '/tax_lib.php';

if (acc_page_start($pdo, 'withholding')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('withholding', 'Withholding <em>tax</em>', 'WHT deducted from suppliers and remitted.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canPay = acc_allowed($pdo, 'tax.payments.post');
    $canManage = acc_allowed($pdo, 'tax.wht.manage');
    $today = date('Y-m-d');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? date('Y-01-01');
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? $today;
    $rows = tax_wht_deductions($pdo, $cid, ['from' => $from, 'to' => $to]);
    $openOld = array_filter(tax_wht_deductions($pdo, $cid, ['open_only' => true, 'to' => date('Y-m-d', strtotime($from . ' -1 day'))]));
    $rows = array_merge($openOld, $rows);
    $codes = tax_wht_codes($pdo, $cid);
    $sources = acc_cash_bank_accounts($pdo, $cid);
    $open = array_filter($rows, static fn ($r) => $r['status'] === 'Posted' && !$r['wht_remit_voucher_id']);
    $openTotal = array_sum(array_column($open, 'wht_amount'));
    $month = array_sum(array_map(static fn ($r) => $r['status'] === 'Posted' && substr($r['voucher_date'], 0, 7) === date('Y-m') ? (float) $r['wht_amount'] : 0, $rows));
    $remitted = array_sum(array_map(static fn ($r) => $r['status'] === 'Posted' && $r['wht_remit_voucher_id'] ? (float) $r['wht_amount'] : 0, $rows));
    $noTin = count(array_unique(array_column(array_filter($rows, static fn ($r) => $r['status'] === 'Posted' && !$r['tax_id']), 'supplier_id')));
    $data = array_map(static fn ($r) => ['id' => (int) $r['voucher_id'], 'no' => $r['voucher_no'], 'date' => $r['voucher_date'], 'sup' => $r['supplier'], 'sid' => (int) $r['supplier_id'], 'tin' => (string) $r['tax_id'],
        'code' => (string) $r['wht_code'], 'nature' => (string) $r['wht_name'], 'auth' => (string) ($r['authority'] ?: 'FIRS'), 'gross' => (float) $r['gross'], 'base' => (float) $r['wht_base'], 'rate' => (float) $r['wht_rate'], 'wht' => (float) $r['wht_amount'],
        'live' => $r['status'] === 'Posted', 'remit' => $r['remit_no'], 'remit_date' => $r['remit_date'], 'remit_ref' => $r['remit_ref']], $rows);

    acc_hero('withholding', 'Withholding <em>tax</em>',
        'When you pay a supplier for contracts, rent, professional services or commission, part of the payment is withheld and paid to the tax office for them. Here are those deductions, the credit notes your suppliers need, and the remittances.',
        $company,
        [
            ['icon' => 'fa-hand-holding-hand', 'label' => 'Deducted this month', 'value' => acc_money($month, $sym)],
            ['icon' => 'fa-hourglass-half', 'label' => 'Not yet remitted', 'value' => acc_money($openTotal, $sym), 'note' => count($open) . ' deduction' . (count($open) === 1 ? '' : 's') . ' · usually due by the 21st of the next month', 'tone' => $openTotal > 0 ? 'bad' : 'good'],
            ['icon' => 'fa-building-columns', 'label' => 'Remitted', 'value' => acc_money($remitted, $sym), 'note' => acc_date($from) . ' to ' . acc_date($to)],
            ['icon' => 'fa-id-card', 'label' => 'Suppliers without a TIN', 'value' => (string) $noTin, 'note' => 'Needed on the schedule', 'tone' => $noTin ? 'bad' : 'good'],
        ],
        $canPay && $open && $sources ? '<button class="npa-btn gold" type="button" id="whRemitTop"><i class="fa-solid fa-building-columns"></i> Remit WHT</button>' : ''
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Deductions</h2><p>Made on <a href="#" data-goto="procurement/supplier_payments.php">Supplier Payments</a>. Tick unremitted ones to pay them to the tax office.</p></div>
    <div class="npa-bar"><form class="npa-toolbar" id="whFilter" data-no-ajax="true"><input type="date" name="from" value="<?= e($from) ?>"><input type="date" name="to" value="<?= e($to) ?>"><button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i></button></form>
      <input type="search" id="whFind" placeholder="Supplier or payment..." style="height:36px">
      <div class="npa-seg" id="whState"><?php foreach (['open' => 'Not remitted', 'done' => 'Remitted', 'all' => 'All'] as $k => $l) : ?><label><input type="radio" name="wh_state" value="<?= $k ?>"<?= $k === ($open ? 'open' : 'all') ? ' checked' : '' ?>><span><?= $l ?></span></label><?php endforeach; ?></div>
      <button class="npa-btn ghost sm" type="button" id="whCsv"><i class="fa-solid fa-file-csv"></i> Schedule CSV</button></div></div>
  <div class="npa-table-wrap"><table class="npa-table" id="whTable">
    <thead><tr><th style="width:34px"><input type="checkbox" id="whAll" title="Tick all shown"></th><th>Payment</th><th>Supplier</th><th>Class</th><th class="r">Paid on</th><th class="r">Rate</th><th class="r">WHT</th><th>Remitted</th><th></th></tr></thead>
    <tbody></tbody>
    <tfoot><tr><td></td><td colspan="5" id="whCount"></td><td class="r num" id="whSum"></td><td colspan="2"></td></tr></tfoot>
  </table></div>
  <div class="npa-empty" id="whEmpty" hidden><i class="fa-solid fa-hand-holding-hand"></i><b>No deductions here</b><span>Choose a WHT class when paying a supplier, or set a default class on the supplier.</span></div>
  <div id="whBar" hidden style="position:sticky;bottom:10px;display:flex;align-items:center;gap:14px;margin-top:12px;padding:12px 16px;border-radius:14px;background:#0d0f24;color:#fff">
    <span id="whSel"></span><span style="flex:1"></span><button class="npa-btn gold" type="button" id="whRemit"><i class="fa-solid fa-building-columns"></i> Remit selected</button></div>
</section>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>WHT classes and rates</h2><p>Each class has a rate and the tax office it is paid to (FIRS for companies, the State IRS for individuals). Check the current rates with the tax office; a payment keeps the rate it was made at.</p></div>
    <?php if ($canManage) : ?><div class="npa-bar"><button class="npa-btn ghost sm" type="button" data-wc-new><i class="fa-solid fa-plus"></i> Add class</button></div><?php endif; ?></div>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Code</th><th>Name</th><th class="r">Rate</th><th>Paid to</th><th>Used for</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($codes as $w) : ?>
      <tr<?= (int) $w['is_active'] ? '' : ' style="opacity:.55"' ?>><td><span class="npa-code"><?= e($w['code']) ?></span></td><td><b><?= e($w['name']) ?></b><?= (int) $w['is_active'] ? '' : ' <span class="npa-badge warn">Inactive</span>' ?></td>
        <td class="r num strong"><?= e(rtrim(rtrim(number_format((float) $w['rate'], 2), '0'), '.')) ?>%</td><td><?= e($w['authority']) ?></td><td class="muted"><?= e((string) $w['description']) ?></td>
        <td><div class="npa-row-actions"><?php if ($canManage) : ?>
          <button class="npa-btn ghost sm icon" type="button" title="Edit" data-wc-edit="<?= e(json_encode(array_intersect_key($w, array_flip(['wht_code_id', 'code', 'name', 'rate', 'authority', 'description'])))) ?>"><i class="fa-solid fa-pen"></i></button>
          <button class="npa-btn ghost sm icon" type="button" title="<?= (int) $w['is_active'] ? 'Deactivate' : 'Activate' ?>" data-wc-toggle="<?= (int) $w['wht_code_id'] ?>"><i class="fa-solid <?= (int) $w['is_active'] ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button>
        <?php endif; ?></div></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php if ($canPay && $sources) : ?>
<div id="whRemitWrap" hidden>
  <p class="npa-modal-sub" id="whRemitSub">Dr WHT Payable · Cr the cash or bank ledger.</p>
  <form id="whRemitForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-field"><label>Date paid <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e($today) ?>" required></div>
    <div class="npa-field"><label>Paid from <span class="req">*</span></label><select name="paid_from"><?php foreach ($sources as $s) : ?><option value="<?= (int) $s['account_id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="npa-field full"><label>Reference</label><input name="reference" maxlength="100" placeholder="RRR / receipt no. from the tax office"></div>
    <div class="full" id="whRemitList"></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> Post remittance</button></div>
  </form>
</div>
<?php endif; ?>
<?php if ($canManage) : ?>
<div id="wcWrap" hidden>
  <form id="wcForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="wht_code_id" value="0">
    <div class="npa-field"><label>Code <span class="req">*</span></label><input name="code" maxlength="20" required placeholder="e.g. PROF"></div>
    <div class="npa-field"><label>Rate % <span class="req">*</span></label><input name="rate" class="right" inputmode="decimal" required placeholder="10"></div>
    <div class="npa-field full"><label>Name <span class="req">*</span></label><input name="name" maxlength="100" required placeholder="e.g. Professional & consultancy"></div>
    <div class="npa-field"><label>Paid to</label><input name="authority" maxlength="60" value="FIRS" list="whAuth"><datalist id="whAuth"><option value="FIRS"><option value="Lagos IRS"><option value="Kano IRS"><option value="FCT IRS"></datalist></div>
    <div class="npa-field"><label>Used for</label><input name="description" maxlength="255"></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save class</button></div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'tax/withholding.php', sym = <?= json_encode($sym) ?>, rows = <?= json_encode($data) ?>, canPay = <?= $canPay && $sources ? 'true' : 'false' ?>;
  var body = document.querySelector('#whTable tbody'), find = document.getElementById('whFind'), picked = {};
  document.querySelectorAll('[data-goto]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.reload(a.dataset.goto); }); });
  document.getElementById('whFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {from: this.from.value, to: this.to.value}); });
  function pct(v) { return String(Math.round(v * 100) / 100) + '%'; }
  function shown() {
    var st = document.querySelector('[name=wh_state]:checked').value, q = find.value.trim().toLowerCase();
    return rows.filter(function (r) {
      if (st === 'open' && (!r.live || r.remit)) return false;
      if (st === 'done' && !r.remit) return false;
      return !q || (r.sup + ' ' + r.no + ' ' + r.tin + ' ' + r.code).toLowerCase().indexOf(q) > -1;
    });
  }
  function render() {
    var list = shown(), h = '', sum = 0;
    list.forEach(function (r) {
      var open = r.live && !r.remit;
      sum += r.live ? r.wht : 0;
      h += '<tr' + (r.live ? '' : ' style="opacity:.55"') + '><td>' + (open && canPay ? '<input type="checkbox" data-pick="' + r.id + '"' + (picked[r.id] ? ' checked' : '') + '>' : '') + '</td>' +
        '<td><a href="#" data-v="' + r.id + '"><span class="npa-code">' + NPA.esc(r.no) + '</span></a><div class="muted" style="font-size:12px">' + NPA.date(r.date) + (r.live ? '' : ' · reversed') + '</div></td>' +
        '<td>' + NPA.esc(r.sup) + '<div style="font-size:11.5px" class="' + (r.tin ? 'muted' : '') + '">' + (r.tin ? 'TIN ' + NPA.esc(r.tin) : '<span style="color:#dc2626;font-weight:700"><i class="fa-solid fa-id-card"></i> No TIN</span>') + '</div></td>' +
        '<td>' + NPA.esc(r.nature || r.code) + '<div class="muted" style="font-size:11.5px">' + NPA.esc(r.auth) + '</div></td>' +
        '<td class="r num">' + NPA.money(r.base, sym) + '</td><td class="r num">' + pct(r.rate) + '</td><td class="r num strong">' + NPA.money(r.wht, sym) + '</td>' +
        '<td>' + (r.remit ? '<a href="#" data-vno="' + NPA.esc(r.remit) + '"><span class="npa-badge good">' + NPA.esc(r.remit) + '</span></a><div class="muted" style="font-size:11.5px">' + NPA.date(r.remit_date) + (r.remit_ref ? ' · ' + NPA.esc(r.remit_ref) : '') + '</div>' : (r.live ? '<span class="npa-badge bad">Not yet</span>' : '')) + '</td>' +
        '<td><div class="npa-row-actions"><a class="npa-btn ghost sm icon" target="_blank" title="WHT credit note for the supplier" href="tax/print_wht.php?id=' + r.id + '"><i class="fa-solid fa-print"></i></a></div></td></tr>';
    });
    body.innerHTML = h;
    document.getElementById('whEmpty').hidden = !!list.length;
    document.getElementById('whTable').tFoot.hidden = !list.length;
    document.getElementById('whCount').textContent = list.length + ' deduction' + (list.length === 1 ? '' : 's');
    document.getElementById('whSum').textContent = NPA.money(sum, sym);
    bar();
  }
  function bar() {
    var ids = Object.keys(picked), total = ids.reduce(function (a, id) { return a + rows.find(function (r) { return String(r.id) === id; }).wht; }, 0);
    document.getElementById('whBar').hidden = !ids.length;
    document.getElementById('whSel').innerHTML = '<b>' + ids.length + '</b> selected · <b>' + NPA.money(total, sym) + '</b>';
  }
  body.addEventListener('change', function (e) { var c = e.target.closest('[data-pick]'); if (!c) return; if (c.checked) picked[c.dataset.pick] = 1; else delete picked[c.dataset.pick]; bar(); });
  body.addEventListener('click', function (e) {
    var v = e.target.closest('[data-v]'); if (v) { e.preventDefault(); NPA.view(v.dataset.v); }
  });
  document.getElementById('whAll').addEventListener('change', function () { var on = this.checked; body.querySelectorAll('[data-pick]').forEach(function (c) { c.checked = on; if (on) picked[c.dataset.pick] = 1; else delete picked[c.dataset.pick]; }); bar(); });
  find.addEventListener('input', render);
  document.querySelectorAll('[name=wh_state]').forEach(function (r) { r.addEventListener('change', render); });
  document.getElementById('whCsv').addEventListener('click', function () {
    var list = shown().filter(function (r) { return r.live; });
    var csv = [['Supplier', 'TIN', 'Payment', 'Date', 'Nature of transaction', 'Tax office', 'Amount paid on', 'Rate %', 'WHT deducted', 'Remitted on', 'Receipt']].concat(list.map(function (r) { return [r.sup, r.tin, r.no, r.date, r.nature, r.auth, r.base.toFixed(2), r.rate, r.wht.toFixed(2), r.remit_date || '', r.remit_ref || '']; }));
    var blob = new Blob(['﻿' + csv.map(function (r) { return r.map(function (c) { c = String(c == null ? '' : c); return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c; }).join(','); }).join('\r\n')], {type: 'text/csv'});
    var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'wht-schedule-<?= e($from) ?>-<?= e($to) ?>.csv'; a.click();
  });

  // Remit: the ticked deductions (or every unremitted one shown) of one tax office.
  var rf = document.getElementById('whRemitForm');
  function remit(ids) {
    var list = rows.filter(function (r) { return ids.indexOf(String(r.id)) > -1; }), offices = {};
    list.forEach(function (r) { offices[r.auth] = 1; });
    if (!list.length) return NPA.alert('info', 'Nothing ticked', 'Tick the deductions you are paying.');
    if (Object.keys(offices).length > 1) return NPA.alert('warning', 'Different tax offices', 'These deductions go to ' + Object.keys(offices).join(' and ') + '. Remit each tax office separately (search for it to narrow the list).');
    var total = list.reduce(function (a, r) { return a + r.wht; }, 0);
    rf.reset();
    rf.querySelectorAll('input[name="payment_id[]"]').forEach(function (i) { i.remove(); });
    list.forEach(function (r) { var i = document.createElement('input'); i.type = 'hidden'; i.name = 'payment_id[]'; i.value = r.id; rf.appendChild(i); });
    document.getElementById('whRemitSub').textContent = NPA.money(total, sym) + ' to ' + Object.keys(offices)[0] + ' for ' + list.length + ' deduction' + (list.length === 1 ? '' : 's') + '. Dr WHT Payable · Cr the cash or bank ledger.';
    document.getElementById('whRemitList').innerHTML = '<div class="npa-table-wrap" style="max-height:220px;overflow:auto"><table class="npa-table"><tbody>' + list.map(function (r) { return '<tr><td><span class="npa-code">' + NPA.esc(r.no) + '</span></td><td>' + NPA.esc(r.sup) + '</td><td class="r num">' + NPA.money(r.wht, sym) + '</td></tr>'; }).join('') + '</tbody></table></div>';
    NPA.modal('whRemitWrap', {title: 'Remit withholding tax', width: 700});
  }
  if (rf) NPA.bindForm(rf, 'tax.wht.remit', page, {posting: true, successTitle: 'WHT remitted'});
  document.getElementById('whRemit').addEventListener('click', function () { remit(Object.keys(picked)); });
  var top = document.getElementById('whRemitTop');
  if (top) top.addEventListener('click', function () {
    document.querySelector('[name=wh_state][value=open]').checked = true; render();
    var ids = Object.keys(picked).length ? Object.keys(picked) : shown().map(function (r) { return String(r.id); });
    remit(ids);
  });

  var wf = document.getElementById('wcForm');
  if (wf) {
    NPA.bindForm(wf, 'tax.wht.code.save', page, {successTitle: 'Saved'});
    document.querySelectorAll('[data-wc-new]').forEach(function (b) { b.addEventListener('click', function () { wf.reset(); wf.wht_code_id.value = 0; NPA.modal('wcWrap', {title: 'New WHT class', width: 620}); }); });
    document.querySelectorAll('[data-wc-edit]').forEach(function (b) { b.addEventListener('click', function () { var w = JSON.parse(b.dataset.wcEdit); wf.reset(); Object.keys(w).forEach(function (k) { if (wf[k]) wf[k].value = w[k] == null ? '' : w[k]; }); wf.rate.value = Number(w.rate); NPA.modal('wcWrap', {title: 'Edit ' + w.name, width: 620}); }); });
    document.querySelectorAll('[data-wc-toggle]').forEach(function (b) { b.addEventListener('click', function () { NPA.act('tax.wht.code.toggle', {wht_code_id: b.dataset.wcToggle}, {title: 'Change this class?', text: 'Inactive classes cannot be chosen on new payments; suppliers using it as their default lose it.', button: 'Yes, change', page: page, sound: false, doneTitle: 'Updated'}); }); });
  }
  render();
}());
</script>
    <?php
    acc_end();
}

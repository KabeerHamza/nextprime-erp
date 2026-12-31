<?php

declare(strict_types=1);

// Procurement step 1: Suppliers. Each supplier owns one ledger under Sundry Creditors (created with the supplier).
// Bank-detail changes are always written to the edit log (a common fraud route).

require_once __DIR__ . '/proc_lib.php';
require_once __DIR__ . '/../tax/tax_lib.php';

if (acc_page_start($pdo, 'suppliers')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('suppliers', 'Sup<em>pliers</em>', 'The businesses you buy from.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canManage = acc_allowed($pdo, 'procurement.suppliers.manage');
    $suppliers = proc_suppliers($pdo, $cid);
    $whtCodes = tax_wht_codes($pdo, $cid, true);
    $openBills = [];
    $overdue = 0.0;
    foreach (proc_bills($pdo, $cid, ['posted_only' => true, 'open_only' => true]) as $b) {
        $openBills[(int) $b['supplier_id']] = ($openBills[(int) $b['supplier_id']] ?? 0) + 1;
        if (($b['due_date'] ?: $b['voucher_date']) < date('Y-m-d')) $overdue += $b['outstanding'];
    }
    $payable = array_sum(array_map(static fn ($s) => max($s['owed'], 0), $suppliers));

    acc_hero('suppliers', 'Sup<em>pliers</em>',
        'Each supplier gets a code and their own ledger under Sundry Creditors, so every bill and payment lands on their account automatically.',
        $company,
        [
            ['icon' => 'fa-truck-field', 'label' => 'Suppliers', 'value' => (string) count($suppliers), 'note' => count(array_filter($suppliers, static fn ($s) => (int) $s['is_active'] === 1)) . ' active'],
            ['icon' => 'fa-file-invoice-dollar', 'label' => 'Payable', 'value' => acc_money($payable, $sym), 'note' => 'What we owe suppliers today'],
            ['icon' => 'fa-receipt', 'label' => 'Unpaid bills', 'value' => (string) array_sum($openBills)],
            ['icon' => 'fa-clock', 'label' => 'Overdue', 'value' => acc_money($overdue, $sym), 'tone' => $overdue > 0 ? 'bad' : 'good'],
        ],
        $canManage ? '<button class="npa-btn gold" type="button" data-sup-new><i class="fa-solid fa-plus"></i> New supplier</button>' : ''
    );
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Suppliers</h2><p>Balance is what we owe the supplier (Cr) or what they owe us, e.g. an advance (Dr).</p></div>
    <div class="npa-bar"><div class="npa-toolbar"><input type="search" id="prSupSearch" placeholder="Search name, code, phone..."></div>
</div></div>
  <?php if (!$suppliers) : ?>
    <div class="npa-empty"><i class="fa-solid fa-truck-field"></i><b>No suppliers yet</b><span>Add the businesses you buy from. Their ledger is created for you.</span>
      <?php if ($canManage) : ?><span class="muted" style="margin-top:4px">Use the <b>New supplier</b> button at the top of the page.</span><?php endif; ?></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="prSupTable">
    <thead><tr><th>Supplier</th><th>Contact</th><th>Bank</th><th class="r">Unpaid bills</th><th class="r">Balance</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($suppliers as $s) :
        $active = (int) $s['is_active'] === 1;
        $payload = e(json_encode(array_intersect_key($s, array_flip(['supplier_id', 'name', 'contact_person', 'phone', 'email', 'address', 'city', 'state', 'tax_id', 'wht_code_id', 'bank_name', 'bank_account', 'credit_days', 'opening_balance', 'opening_type'])))); ?>
      <tr<?= $active ? '' : ' style="opacity:.55"' ?>>
        <td><span class="npa-code"><?= e($s['code']) ?></span> <b><?= e($s['name']) ?></b><?= $active ? '' : ' <span class="npa-badge warn">Inactive</span>' ?>
          <div class="muted" style="font-size:12px"><?= e(implode(', ', array_filter([$s['city'], $s['state']]))) ?><?= $s['tax_id'] ? ' · TIN ' . e($s['tax_id']) : '' ?> · <?= (int) $s['credit_days'] ?> days credit</div></td>
        <td><?= e((string) ($s['contact_person'] ?: '')) ?><div class="muted" style="font-size:12px"><?= e(implode(' · ', array_filter([$s['phone'], $s['email']]))) ?></div></td>
        <td><?= e((string) ($s['bank_name'] ?? '')) ?><div class="muted num" style="font-size:12px"><?= $s['bank_account'] ? e(str_repeat('•', max(0, strlen($s['bank_account']) - 4)) . substr($s['bank_account'], -4)) : '' ?></div></td>
        <td class="r num"><?= (int) ($openBills[(int) $s['supplier_id']] ?? 0) ?></td>
        <td class="r num strong"><?= e(acc_drcr(-$s['owed'], $sym)) ?></td>
        <td><div class="npa-row-actions">
          <button class="npa-btn ghost sm icon" type="button" title="Statement" data-statement="<?= (int) $s['account_id'] ?>"><i class="fa-solid fa-list-ul"></i></button>
          <?php if ($canManage) : ?>
          <button class="npa-btn ghost sm icon" type="button" title="Edit" data-edit="<?= $payload ?>"><i class="fa-solid fa-pen"></i></button>
          <button class="npa-btn ghost sm icon" type="button" title="<?= $active ? 'Deactivate' : 'Activate' ?>" data-toggle="<?= (int) $s['supplier_id'] ?>"><i class="fa-solid <?= $active ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<?php if ($canManage) : ?>
<div id="prSupWrap" hidden>
  <p class="npa-modal-sub" id="prSupSub">The code and ledger are created for you.</p>
  <form id="prSupForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="supplier_id" value="0">
    <div class="npa-field full"><label>Supplier name <span class="req">*</span></label><input name="name" maxlength="150" required placeholder="Business name"></div>
    <div class="npa-field"><label>Contact person</label><input name="contact_person" maxlength="120"></div>
    <div class="npa-field"><label>Phone</label><input name="phone" maxlength="40" inputmode="tel"></div>
    <div class="npa-field full"><label>Email</label><input type="email" name="email" maxlength="150"></div>
    <div class="npa-field full"><label>Address</label><input name="address" maxlength="255"></div>
    <div class="npa-field"><label>City</label><input name="city" maxlength="100"></div>
    <div class="npa-field"><label>State</label><input name="state" maxlength="100"></div>
    <div class="npa-field"><label>Tax ID (TIN)</label><input name="tax_id" maxlength="60"><small>Printed on WHT credit notes and the WHT schedule.</small></div>
    <div class="npa-field"><label>Withholding tax</label><select name="wht_code_id"><option value="0">None by default</option><?php foreach ($whtCodes as $w) : if (!(int) $w['is_active']) continue; ?><option value="<?= (int) $w['wht_code_id'] ?>"><?= e($w['name'] . ' · ' . rtrim(rtrim(number_format((float) $w['rate'], 2), '0'), '.') . '% (' . $w['authority'] . ')') ?></option><?php endforeach; ?></select><small>Deducted when you pay them; can be changed on each payment.</small></div>
    <div class="npa-field"><label>Credit days</label><input name="credit_days" class="right" inputmode="numeric" value="30"><small>Sets the due date of their bills.</small></div>
    <div class="npa-field"><label>Bank</label><input name="bank_name" maxlength="100" placeholder="e.g. GTBank"></div>
    <div class="npa-field"><label>Account number</label><input name="bank_account" maxlength="40" inputmode="numeric"><small>Changes are always logged.</small></div>
    <div class="npa-field"><label>Opening balance</label><input name="opening_balance" class="right" inputmode="decimal" value="0.00"></div>
    <div class="npa-field"><div class="npa-seg" style="margin-top:24px"><label><input type="radio" name="opening_type" value="Cr" checked><span>We owe them (Cr)</span></label><label><input type="radio" name="opening_type" value="Dr"><span>They owe us (Dr)</span></label></div></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-plus"></i> Add supplier</button></div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'procurement/suppliers.php';
  var table = document.getElementById('prSupTable');
  if (table) NPA.filterTable(document.getElementById('prSupSearch'), table);
  document.querySelectorAll('[data-statement]').forEach(function (b) { b.addEventListener('click', function () { NPA.statement(b.dataset.statement); }); });
  var form = document.getElementById('prSupForm');
  if (!form) return;
  var submit = form.querySelector('[type=submit]');
  NPA.bindForm(form, 'proc.supplier.save', page, {sound: function () { return Number(form.supplier_id.value) === 0; }});
  function resetForm() {
    form.reset(); form.supplier_id.value = 0;
    document.getElementById('prSupSub').textContent = 'The code and ledger are created for you.';
    submit.innerHTML = '<i class="fa-solid fa-plus"></i> Add supplier';
  }
  document.querySelectorAll('[data-sup-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); NPA.modal('prSupWrap', {title: 'New supplier', width: 700, onClose: resetForm}); }); });
  document.querySelectorAll('[data-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var s = JSON.parse(b.dataset.edit); resetForm();
      Object.keys(s).forEach(function (k) { if (form[k] && !(form[k] instanceof RadioNodeList)) form[k].value = s[k] == null ? '' : s[k]; });
      if (form.wht_code_id) form.wht_code_id.value = s.wht_code_id || '0';
      form.opening_balance.value = NPA.moneyText(Number(s.opening_balance).toFixed(2), true);
      form.querySelector('[name=opening_type][value=' + s.opening_type + ']').checked = true;
      document.getElementById('prSupSub').textContent = 'Renaming also renames the supplier ledger.';
      submit.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save supplier';
      NPA.modal('prSupWrap', {title: 'Edit ' + s.name, width: 700, onClose: resetForm});
    });
  });
  document.querySelectorAll('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('proc.supplier.toggle', {supplier_id: b.dataset.toggle}, {title: 'Change this supplier?', text: 'Inactive suppliers stay in reports but cannot be used on new documents.', button: 'Yes, change', page: page, sound: false, doneTitle: 'Updated'}); });
  });
}());
</script>
    <?php
    acc_end();
}

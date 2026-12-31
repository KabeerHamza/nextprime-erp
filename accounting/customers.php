<?php

declare(strict_types=1);

// Accounting step 3: Customer Setup. Each customer owns one ledger under Sundry Debtors (created with the customer).
// Add / edit open in a SweetAlert modal (NPA.modal). Pricing setup (v6): price list, tax profile, credit control.

require_once __DIR__ . '/acc_lib.php';

if (acc_page_start($pdo, 'customers')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('customers', 'Cus<em>tomers</em>', 'Customers and their ledgers.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $accounts = acc_accounts($pdo, $cid);
    $canManage = acc_allowed($pdo, 'sales.customers.manage');
    $canMail = acc_allowed($pdo, 'control.mail.send');
    $priceLists = $pdo->prepare('SELECT price_list_id, name, is_active FROM np_price_list WHERE company_id = ? ORDER BY name');
    $priceLists->execute([$cid]);
    $priceLists = array_column($priceLists->fetchAll(), null, 'price_list_id');
    $taxCodes = acc_tax_codes($pdo, $cid);
    $defaultTax = current(array_filter($taxCodes, static fn ($t) => (int) $t['is_default'] === 1)) ?: null;

    $stmt = $pdo->prepare('SELECT * FROM np_customer WHERE company_id = ? ORDER BY is_active DESC, name');
    $stmt->execute([$cid]);
    $customers = $stmt->fetchAll();

    $openCount = [];
    foreach (acc_invoices($pdo, $cid, ['posted_only' => true, 'open_only' => true]) as $inv) {
        $openCount[(int) $inv['customer_id']] = ($openCount[(int) $inv['customer_id']] ?? 0) + 1;
    }

    $receivable = 0.0;
    $overLimit = 0;
    foreach ($customers as &$c) {
        $acc = $accounts[(int) $c['account_id']] ?? null;
        $c['balance'] = $acc ? (float) $acc['balance'] : 0.0;
        $c['opening_balance'] = $acc['opening_balance'] ?? 0;
        $c['opening_type'] = $acc['opening_type'] ?? 'Dr';
        $receivable += max($c['balance'], 0);
        if ((float) $c['credit_limit'] > 0 && $c['balance'] > (float) $c['credit_limit']) {
            $overLimit++;
        }
    }
    unset($c);

    acc_hero('customers', 'Cus<em>tomers</em>',
        'Each customer gets a code and their own ledger under Sundry Debtors, so every invoice and receipt lands on their account automatically.',
        $company,
        [
            ['icon' => 'fa-user-group', 'label' => 'Customers', 'value' => (string) count($customers), 'note' => count(array_filter($customers, static fn ($c) => (int) $c['is_active'] === 1)) . ' active'],
            ['icon' => 'fa-hand-holding-dollar', 'label' => 'Receivable', 'value' => acc_money($receivable, $sym), 'note' => 'Owed by customers today'],
            ['icon' => 'fa-file-invoice', 'label' => 'Open invoices', 'value' => (string) array_sum($openCount)],
            ['icon' => 'fa-triangle-exclamation', 'label' => 'Over credit limit', 'value' => (string) $overLimit, 'tone' => $overLimit ? 'bad' : 'good'],
        ],
        $canManage ? '<button class="npa-btn gold" type="button" data-cust-new><i class="fa-solid fa-user-plus"></i> New customer</button>' : ''
    );
    ?>
<section class="npa-card" style="margin-top:20px">
    <div class="npa-card-h"><div><h2>Customers</h2><p>Balance is what the customer owes now (Dr) or holds in credit (Cr).</p></div>
      <div class="npa-bar"><div class="npa-toolbar"><input type="search" id="npaCustSearch" placeholder="Search name, code, phone..."></div>
</div></div>
    <?php if (!$customers) : ?>
      <div class="npa-empty"><i class="fa-solid fa-user-plus"></i><b>No customers yet</b><span>Each customer gets a code and their own ledger under Sundry Debtors.</span>
        <?php if ($canManage) : ?><span class="muted" style="margin-top:4px">Use the <b>New customer</b> button at the top of the page.</span><?php endif; ?></div>
    <?php else : ?>
    <div class="npa-table-wrap"><table class="npa-table" id="npaCustTable">
      <thead><tr><th>Customer</th><th>Contact</th><th class="r">Credit limit</th><th class="r">Open</th><th class="r">Balance</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($customers as $c) :
          $limit = (float) $c['credit_limit'];
          $over = $limit > 0 && $c['balance'] > $limit;
          $payload = e(json_encode(array_intersect_key($c, array_flip(['customer_id', 'name', 'contact_person', 'phone', 'email', 'address', 'city', 'state', 'tax_id', 'credit_limit', 'credit_days', 'opening_balance', 'opening_type', 'price_list_id', 'tax_code_id', 'credit_control'])))); ?>
        <tr<?= (int) $c['is_active'] !== 1 ? ' style="opacity:.55"' : '' ?>>
          <td><span class="npa-code"><?= e($c['code']) ?></span> <b><?= e($c['name']) ?></b><?= (int) $c['is_active'] !== 1 ? ' <span class="npa-badge warn">Inactive</span>' : '' ?>
            <div class="muted" style="font-size:12px"><?= e(implode(', ', array_filter([$c['city'], $c['state']]))) ?><?= $c['tax_id'] ? ' · TIN ' . e($c['tax_id']) : '' ?></div></td>
          <td><?= e($c['contact_person'] ?: '') ?><div class="muted" style="font-size:12px"><?= e(implode(' · ', array_filter([$c['phone'], $c['email']]))) ?></div></td>
          <td class="r num"><?= $limit > 0 ? e(acc_money($limit, $sym)) . ($c['credit_control'] === 'Block' ? ' <i class="fa-solid fa-lock" title="Blocks invoices over the limit" style="color:#b91c1c"></i>' : '') : '<span class="muted">None</span>' ?><div class="muted" style="font-size:12px"><?= (int) $c['credit_days'] ?> days</div>
            <div class="muted" style="font-size:11.5px"><?= e($c['price_list_id'] && isset($priceLists[(int) $c['price_list_id']]) ? $priceLists[(int) $c['price_list_id']]['name'] : 'Standard prices') ?> · <?= e($c['tax_code_id'] && isset($taxCodes[(int) $c['tax_code_id']]) ? $taxCodes[(int) $c['tax_code_id']]['code'] : ($defaultTax ? $defaultTax['code'] . ' (default)' : 'No tax code')) ?></div></td>
          <td class="r num"><?= (int) ($openCount[(int) $c['customer_id']] ?? 0) ?></td>
          <td class="r num strong"><?= e(acc_drcr($c['balance'], $sym)) ?><?= $over ? '<div><span class="npa-badge bad">Over limit</span></div>' : '' ?></td>
          <td><div class="npa-row-actions">
            <button class="npa-btn ghost sm icon" type="button" title="Statement" data-statement="<?= (int) $c['account_id'] ?>"><i class="fa-solid fa-list-ul"></i></button>
            <a class="npa-btn ghost sm icon" title="Statement PDF (this financial year)" href="pdf/download.php?doc=statement&amp;id=<?= (int) $c['customer_id'] ?>"><i class="fa-solid fa-file-pdf"></i></a>
            <?php if ($canMail) : ?><button class="npa-btn ghost sm icon" type="button" title="Email statement" data-mail-stmt="<?= (int) $c['customer_id'] ?>" data-email="<?= e((string) $c['email']) ?>" data-name="<?= e($c['name']) ?>"><i class="fa-solid fa-envelope"></i></button><?php endif; ?>
            <?php if ($canManage) : ?><button class="npa-btn ghost sm icon" type="button" title="Edit" data-edit="<?= $payload ?>"><i class="fa-solid fa-pen"></i></button>
            <button class="npa-btn ghost sm icon" type="button" title="<?= (int) $c['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>" data-toggle="<?= (int) $c['customer_id'] ?>"><i class="fa-solid <?= (int) $c['is_active'] === 1 ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button><?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
</section>

<!-- Form opens in a SweetAlert modal (NPA.modal). -->
<div id="npaCustWrap" hidden>
        <p class="npa-modal-sub" id="npaCustSub">The code and ledger are created for you.</p>
        <form id="npaCustForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
          <input type="hidden" name="customer_id" value="0">
          <div class="npa-field full"><label>Customer name <span class="req">*</span></label><input name="name" maxlength="150" required placeholder="Business or person"></div>
          <div class="npa-field"><label>Contact person</label><input name="contact_person" maxlength="120"></div>
          <div class="npa-field"><label>Phone</label><input name="phone" maxlength="40" inputmode="tel"></div>
          <div class="npa-field full"><label>Email</label><input type="email" name="email" maxlength="150"></div>
          <div class="npa-field full"><label>Address</label><input name="address" maxlength="255"></div>
          <div class="npa-field"><label>City</label><input name="city" maxlength="100"></div>
          <div class="npa-field"><label>State</label><input name="state" maxlength="100"></div>
          <div class="npa-field"><label>Tax ID (TIN)</label><input name="tax_id" maxlength="60"></div>
          <div class="npa-field"><label>Credit days</label><input name="credit_days" class="right" inputmode="numeric" value="0"><small>Sets the invoice due date.</small></div>
          <div class="npa-field"><label>Credit limit</label><input name="credit_limit" class="right" inputmode="decimal" value="0.00"><small>0 means no limit.</small></div>
          <div class="npa-field"><label>Price list</label><select name="price_list_id"><option value="">Standard prices</option><?php foreach ($priceLists as $p) : if ((int) $p['is_active'] !== 1) continue; ?><option value="<?= (int) $p['price_list_id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select><small>Their prices on new invoices.</small></div>
          <div class="npa-field"><label>Tax profile</label><select name="tax_code_id"><option value="">Company default<?= $defaultTax ? ' (' . e($defaultTax['name']) . ')' : '' ?></option><?php foreach ($taxCodes as $t) : ?><option value="<?= (int) $t['tax_code_id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select><small>e.g. Exempt for an embassy or NGO.</small></div>
          <div class="npa-field full"><label>When an invoice goes over the credit limit</label><div class="npa-seg"><label><input type="radio" name="credit_control" value="Warn" checked><span>Warn only</span></label><label><input type="radio" name="credit_control" value="Block"><span>Block the invoice</span></label></div><small id="npaCustCcHelp">The invoice can still be posted; NextPrime shows a warning.</small></div>
          <div class="npa-field"><label>Opening balance</label><input name="opening_balance" class="right" inputmode="decimal" value="0.00"></div>
          <div class="npa-field full"><div class="npa-seg"><label><input type="radio" name="opening_type" value="Dr" checked><span>They owe us (Dr)</span></label><label><input type="radio" name="opening_type" value="Cr"><span>We owe them (Cr)</span></label></div></div>
          <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-user-plus"></i> Add customer</button></div>
        </form>
</div>

<script>
(function () {
  var page = 'accounting/customers.php';
  var form = document.getElementById('npaCustForm'), submit = form.querySelector('[type=submit]');
  var table = document.getElementById('npaCustTable');
  if (table) NPA.filterTable(document.getElementById('npaCustSearch'), table);
  function ccHelp() { var b = form.querySelector('[name=credit_control]:checked').value === 'Block'; document.getElementById('npaCustCcHelp').textContent = b ? 'A credit invoice that takes them over the limit is refused, unless someone with the override permission confirms it (always logged).' : 'The invoice can still be posted; NextPrime shows a warning.'; }
  form.querySelectorAll('[name=credit_control]').forEach(function (r) { r.addEventListener('change', ccHelp); });
  NPA.bindForm(form, 'customer.save', page, {sound: function () { return Number(form.customer_id.value) === 0; }}); // chime when a new customer is added
  function resetForm() {
    form.reset(); form.customer_id.value = 0; ccHelp();
    document.getElementById('npaCustSub').textContent = 'The code and ledger are created for you.';
    submit.innerHTML = '<i class="fa-solid fa-user-plus"></i> Add customer';
  }
  document.querySelectorAll('[data-cust-new]').forEach(function (b) {
    b.addEventListener('click', function () { resetForm(); NPA.modal('npaCustWrap', {title: 'New customer', width: 680, onClose: resetForm}); });
  });
  document.querySelectorAll('[data-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var c = JSON.parse(b.dataset.edit);
      resetForm();
      Object.keys(c).forEach(function (k) { if (form[k] && form[k].type !== 'radio' && !(form[k] instanceof RadioNodeList)) form[k].value = c[k] == null ? '' : c[k]; });
      form.credit_limit.value = Number(c.credit_limit).toFixed(2); form.opening_balance.value = Number(c.opening_balance).toFixed(2);
      form.querySelector('[name=opening_type][value=' + c.opening_type + ']').checked = true;
      form.querySelector('[name=credit_control][value=' + (c.credit_control || 'Warn') + ']').checked = true; ccHelp();
      form.price_list_id.value = c.price_list_id || ''; form.tax_code_id.value = c.tax_code_id || '';
      document.getElementById('npaCustSub').textContent = 'Renaming also renames the customer ledger.';
      submit.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save customer';
      NPA.modal('npaCustWrap', {title: 'Edit ' + c.name, width: 680, onClose: resetForm});
    });
  });
  document.querySelectorAll('[data-statement]').forEach(function (b) { b.addEventListener('click', function () { NPA.statement(b.dataset.statement); }); });
  // Email the statement of account (v15): balance and every open invoice with links.
  document.querySelectorAll('[data-mail-stmt]').forEach(function (b) {
    b.addEventListener('click', function () {
      Swal.fire({title: 'Email statement', width: 540, showCancelButton: true, confirmButtonText: '<i class="fa-solid fa-paper-plane"></i> Send', customClass: {popup: 'npa-swal'},
        html: '<div style="text-align:left;font-size:14px"><p class="muted" style="margin:0 0 10px">' + NPA.esc(b.dataset.name) + ': balance today and every unpaid invoice, each with a link; the full statement for the financial year is attached as a PDF.</p><label style="font-weight:700;font-size:12.5px">To</label><input id="npaStTo" type="email" class="swal2-input" style="margin:4px 0 10px;width:100%" value="' + NPA.esc(b.dataset.email) + '"><label style="font-weight:700;font-size:12.5px">Message (optional)</label><textarea id="npaStNote" class="swal2-textarea" style="margin:4px 0;width:100%;height:70px"></textarea></div>',
        preConfirm: function () { var to = document.getElementById('npaStTo').value.trim(); if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(to)) { Swal.showValidationMessage('Enter the email address.'); return false; } return {to: to, note: document.getElementById('npaStNote').value}; }
      }).then(function (r) { if (r.isConfirmed) NPA.post('mail.statement', {customer_id: b.dataset.mailStmt, to: r.value.to, note: r.value.note}).then(function (res) { NPA.alert(res.status !== 'success' ? 'error' : (res.sent ? 'success' : 'warning'), res.status !== 'success' ? 'Not sent' : (res.sent ? 'Sent' : 'In the outbox'), res.message); }); });
    });
  });
  document.querySelectorAll('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      NPA.post('customer.toggle', {customer_id: b.dataset.toggle}).then(function (res) {
        if (res.status !== 'success') return NPA.alert('error', 'Not changed', res.message);
        NPA.alert('success', 'Updated', res.message); NPA.reload(page);
      });
    });
  });
}());
</script>
    <?php
    acc_end();
}

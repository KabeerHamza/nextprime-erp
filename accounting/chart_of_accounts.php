<?php

declare(strict_types=1);

// Accounting step 2: Chart of Accounts. Group tree with ledgers and balances; add/edit ledgers and sub-groups in modals.

require_once __DIR__ . '/acc_lib.php';

if (acc_page_start($pdo, 'chart')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('chart', 'Chart of <em>accounts</em>', 'Groups and ledgers that every voucher posts to.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $canManage = acc_allowed($pdo, 'finance.accounts.manage');
    $sym = (string) $company['currency_symbol'];
    $groups = acc_groups($pdo, $cid);
    $accounts = acc_accounts($pdo, $cid);
    $sundry = acc_group_id_by_name($pdo, $cid, 'Sundry Debtors');

    // Group subtotals roll up to every ancestor.
    $groupTotal = array_fill_keys(array_keys($groups), 0.0);
    $groupCount = array_fill_keys(array_keys($groups), 0);
    foreach ($accounts as $acc) {
        $gid = (int) $acc['group_id'];
        $guard = 0;
        while ($gid && isset($groups[$gid]) && $guard++ < 20) {
            $groupTotal[$gid] += $acc['balance'];
            $groupCount[$gid]++;
            $gid = $groups[$gid]['parent_id'] === null ? 0 : (int) $groups[$gid]['parent_id'];
        }
    }
    $children = [];
    foreach ($groups as $id => $g) {
        $children[$g['parent_id'] === null ? 0 : (int) $g['parent_id']][] = $id;
    }
    $byGroup = [];
    foreach ($accounts as $acc) {
        $byGroup[(int) $acc['group_id']][] = $acc;
    }

    $dr = 0.0;
    $cr = 0.0;
    foreach ($accounts as $acc) {
        $acc['balance'] > 0 ? $dr += $acc['balance'] : $cr -= $acc['balance'];
    }

    acc_hero('chart', 'Chart of <em>accounts</em>',
        'Every ledger sits in a group, and the group decides where it lands in the trial balance and final accounts. Customer and supplier ledgers are created with the customer or supplier (Setup & Master Data).',
        $company,
        [
            ['icon' => 'fa-book', 'label' => 'Ledgers', 'value' => (string) count($accounts), 'note' => count(array_filter($accounts, static fn ($a) => !$a['is_active'])) . ' inactive'],
            ['icon' => 'fa-layer-group', 'label' => 'Groups', 'value' => (string) count($groups)],
            ['icon' => 'fa-arrow-down', 'label' => 'Debit balances', 'value' => acc_money($dr, $sym)],
            ['icon' => 'fa-arrow-up', 'label' => 'Credit balances', 'value' => acc_money($cr, $sym), 'tone' => abs($dr - $cr) < 0.01 ? 'good' : 'bad', 'note' => abs($dr - $cr) < 0.01 ? 'Books agree' : 'Difference ' . acc_money(abs($dr - $cr), $sym)],
        ]
    );

    $renderGroup = function (int $gid, int $depth) use (&$renderGroup, $groups, $children, $byGroup, $groupTotal, $groupCount, $sym, $sundry, $canManage): void {
        $g = $groups[$gid];
        $pad = $depth * 22;
        echo '<tr class="npa-tree-group' . ($depth === 0 ? ' primary' : '') . '"><td colspan="2"><span class="npa-indent" style="width:' . $pad . 'px"></span>'
            . '<i class="fa-solid ' . ($depth === 0 ? 'fa-folder-open' : 'fa-folder') . '" style="color:#8b87f8;margin-right:8px"></i>' . e($g['name'])
            . ($depth === 0 ? ' <span class="npa-badge mute" style="margin-left:6px">' . e($g['nature']) . '</span>' : '') . '</td>'
            . '<td class="muted" style="font-size:12px">' . (int) $groupCount[$gid] . ' ledger' . ($groupCount[$gid] === 1 ? '' : 's') . '</td>'
            . '<td class="r num">' . e(acc_drcr($groupTotal[$gid], $sym)) . '</td><td></td></tr>';

        foreach ($byGroup[$gid] ?? [] as $acc) {
            $isCustomer = (bool) $acc['customer_id'] || (bool) $acc['supplier_id'];
            $payload = e(json_encode(['account_id' => (int) $acc['account_id'], 'name' => $acc['name'], 'code' => $acc['code'], 'group_id' => (int) $acc['group_id'],
                'opening_balance' => $acc['opening_balance'], 'opening_type' => $acc['opening_type'], 'description' => $acc['description'], 'system' => (bool) $acc['system_key']]));
            echo '<tr' . ((int) $acc['is_active'] !== 1 ? ' style="opacity:.55"' : '') . '><td><span class="npa-indent" style="width:' . ($pad + 22) . 'px"></span><span class="npa-code">' . e($acc['code']) . '</span></td>'
                . '<td><b>' . e($acc['name']) . '</b>'
                . ($acc['system_key'] ? ' <span class="npa-badge info">Built-in</span>' : '')
                . ($acc['customer_id'] ? ' <span class="npa-badge mute">Customer</span>' : ($acc['supplier_id'] ? ' <span class="npa-badge mute">Supplier</span>' : ''))
                . ((int) $acc['is_active'] !== 1 ? ' <span class="npa-badge warn">Inactive</span>' : '') . '</td>'
                . '<td class="muted" style="font-size:12px">' . ((float) $acc['opening_balance'] ? 'Opening ' . e(acc_money($acc['opening_balance'], $sym)) . ' ' . e($acc['opening_type']) : '') . '</td>'
                . '<td class="r num strong">' . e(acc_drcr($acc['balance'], $sym)) . '</td>'
                . '<td><div class="npa-row-actions">'
                . '<button class="npa-btn ghost sm icon" type="button" title="Statement" data-statement="' . (int) $acc['account_id'] . '"><i class="fa-solid fa-list-ul"></i></button>'
                . ($isCustomer || !$canManage ? '' : '<button class="npa-btn ghost sm icon" type="button" title="Edit" data-edit="' . $payload . '"><i class="fa-solid fa-pen"></i></button>')
                . (!$isCustomer && !$acc['system_key'] && $canManage ? '<button class="npa-btn ghost sm icon" type="button" title="' . ((int) $acc['is_active'] === 1 ? 'Deactivate' : 'Activate') . '" data-toggle="' . (int) $acc['account_id'] . '"><i class="fa-solid ' . ((int) $acc['is_active'] === 1 ? 'fa-eye-slash' : 'fa-eye') . '"></i></button>' : '')
                . '</div></td></tr>';
        }

        foreach ($children[$gid] ?? [] as $child) {
            $renderGroup($child, $depth + 1);
        }
    };
    ?>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Groups &amp; ledgers</h2><p>Balances as at today, Dr positive.</p></div>
    <div class="npa-bar"><div class="npa-toolbar"><input type="search" id="npaCoaSearch" placeholder="Search ledgers..."></div>
      <button class="npa-btn ghost" type="button" id="npaGroupNew"<?= $canManage ? '' : ' hidden' ?>><i class="fa-solid fa-folder-plus"></i> New sub-group</button>
      <button class="npa-btn" type="button" id="npaLedgerNew"<?= $canManage ? '' : ' hidden' ?>><i class="fa-solid fa-plus"></i> New ledger</button></div></div>
  <div class="npa-table-wrap"><table class="npa-table" id="npaCoaTable">
    <thead><tr><th style="width:140px">Code</th><th>Ledger</th><th>Opening</th><th class="r">Balance</th><th></th></tr></thead>
    <tbody><?php foreach ($children[0] ?? [] as $root) { $renderGroup($root, 0); } ?></tbody>
  </table></div>
</section>

<!-- Forms open in SweetAlert modals (NPA.modal). -->
<div id="npaLedgerWrap" hidden>
  <p class="npa-modal-sub" id="npaLedgerSub">Pick a group and the code fills itself.</p>
  <form id="npaLedgerForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="account_id" value="0">
    <div class="npa-field full"><label>Ledger name <span class="req">*</span></label><input name="name" maxlength="150" required placeholder="e.g. Zenith Bank, Rent, Office Equipment"></div>
    <div class="npa-field full"><label>Under group <span class="req">*</span></label><select name="group_id" required>
      <option value="">Choose a group</option>
      <?php foreach ($groups as $id => $g) : if ($id === $sundry) continue; ?>
        <option value="<?= (int) $id ?>"><?= e(acc_group_path($groups, $id)) ?></option>
      <?php endforeach; ?>
    </select></div>
    <div class="npa-field"><label>Code <span class="req">*</span></label><input name="code" maxlength="20" required></div>
    <div class="npa-field"><label>Opening balance</label><input name="opening_balance" class="right" inputmode="decimal" value="0.00"></div>
    <div class="npa-field full"><label>Opening is a</label><div class="npa-seg"><label><input type="radio" name="opening_type" value="Dr" checked><span>Debit</span></label><label><input type="radio" name="opening_type" value="Cr"><span>Credit</span></label></div>
      <small>Assets and expenses usually open as Debit; liabilities, capital and income as Credit.</small></div>
    <div class="npa-field full"><label>Description</label><input name="description" maxlength="255"></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-plus"></i> Create ledger</button></div>
  </form>
</div>

<div id="npaGroupWrap" hidden>
  <p class="npa-modal-sub">A sub-group takes its nature (asset, liability, income…) from its parent.</p>
  <form id="npaGroupForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-field full"><label>Group name <span class="req">*</span></label><input name="name" maxlength="120" required placeholder="e.g. Office Equipment"></div>
    <div class="npa-field full"><label>Parent group <span class="req">*</span></label><select name="parent_id" required>
      <option value="">Choose the parent</option>
      <?php foreach ($groups as $id => $g) : ?><option value="<?= (int) $id ?>"><?= e(acc_group_path($groups, $id)) ?> (<?= e($g['nature']) ?>)</option><?php endforeach; ?>
    </select></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn" type="submit"><i class="fa-solid fa-folder-plus"></i> Add group</button></div>
  </form>
</div>

<script>
(function () {
  var page = 'accounting/chart_of_accounts.php';
  var form = document.getElementById('npaLedgerForm');
  var submit = form.querySelector('[type=submit]');
  NPA.filterTable(document.getElementById('npaCoaSearch'), document.getElementById('npaCoaTable'));
  NPA.bindForm(form, 'account.save', page);
  NPA.bindForm(document.getElementById('npaGroupForm'), 'group.save', page);

  form.group_id.addEventListener('change', function () {
    if (Number(form.account_id.value) || !form.group_id.value) return;
    NPA.post('account.next_code', {group_id: form.group_id.value}).then(function (res) { if (res.status === 'success') form.code.value = res.code; });
  });

  function resetForm() {
    form.reset(); form.account_id.value = 0; form.group_id.disabled = false;
    var hidden = form.querySelector('input[name=group_id]'); if (hidden) hidden.remove();
    document.getElementById('npaLedgerSub').textContent = 'Pick a group and the code fills itself.';
    submit.innerHTML = '<i class="fa-solid fa-plus"></i> Create ledger';
  }
  document.getElementById('npaLedgerNew').addEventListener('click', function () {
    resetForm();
    NPA.modal('npaLedgerWrap', {title: 'New ledger', width: 640, onClose: resetForm});
  });
  document.getElementById('npaGroupNew').addEventListener('click', function () {
    document.getElementById('npaGroupForm').reset();
    NPA.modal('npaGroupWrap', {title: 'New sub-group', width: 560});
  });

  document.querySelectorAll('[data-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var a = JSON.parse(b.dataset.edit);
      resetForm();
      form.account_id.value = a.account_id; form.name.value = a.name; form.code.value = a.code; form.group_id.value = a.group_id;
      form.opening_balance.value = Number(a.opening_balance).toFixed(2); form.description.value = a.description || '';
      form.querySelector('[name=opening_type][value=' + a.opening_type + ']').checked = true;
      // Built-in ledgers keep their group; a disabled select is not posted, so mirror it in a hidden field.
      form.group_id.disabled = a.system;
      if (a.system) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'group_id'; h.value = a.group_id; form.appendChild(h); }
      document.getElementById('npaLedgerSub').textContent = a.system ? 'Built-in ledger: name, code and opening can change, the group cannot.' : 'Changes apply from now on; posted entries keep their ledger.';
      submit.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save ledger';
      NPA.modal('npaLedgerWrap', {title: 'Edit ' + a.name, width: 640, onClose: resetForm});
    });
  });
  document.querySelectorAll('[data-statement]').forEach(function (b) { b.addEventListener('click', function () { NPA.statement(b.dataset.statement); }); });
  document.querySelectorAll('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      NPA.post('account.toggle', {account_id: b.dataset.toggle}).then(function (res) {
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

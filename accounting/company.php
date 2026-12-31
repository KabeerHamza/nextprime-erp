<?php

declare(strict_types=1);

// Accounting step 1: Company Creation (form opens in a SweetAlert modal via NPA.modal), following TallyPrime's screen: company details, financial year, base currency
// and Security & Controls (company password like TallyVault, User Access Control, Edit Log). Creating a company seeds
// the standard groups and ledgers (acc_seed_company).

require_once __DIR__ . '/acc_lib.php';

/** TallyPrime-style Yes / No switch. */
function cp_yes_no(string $name, bool $value): string
{
    return '<div class="npa-seg"><label><input type="radio" name="' . e($name) . '" value="1"' . ($value ? ' checked' : '') . '><span>Yes</span></label>'
        . '<label><input type="radio" name="' . e($name) . '" value="0"' . (!$value ? ' checked' : '') . '><span>No</span></label></div>';
}

if (acc_page_start($pdo, 'company')) {
    $company = acc_company($pdo);
    $locked = acc_locked_company();
    $companies = acc_companies($pdo);
    $editing = null;
    $canManage = acc_allowed($pdo, 'company.profiles.manage');
    $canClose = acc_allowed($pdo, 'company.periods.close');
    $canAssign = acc_allowed($pdo, 'security.assignments.manage');
    if (isset($_GET['edit']) && $canManage) {
        foreach ($companies as $c) {
            if ((int) $c['company_id'] === (int) $_GET['edit']) {
                $editing = $c;
            }
        }
    }
    $editLocked = $editing && !acc_company_unlocked($editing);

    $counts = [];
    foreach ($pdo->query("SELECT c.company_id,
            (SELECT COUNT(*) FROM np_account a WHERE a.company_id = c.company_id) AS accounts,
            (SELECT COUNT(*) FROM np_customer u WHERE u.company_id = c.company_id) AS customers,
            (SELECT COUNT(*) FROM np_voucher v WHERE v.company_id = c.company_id AND v.status = 'Posted') AS vouchers
        FROM np_company c")->fetchAll() as $row) {
        $counts[(int) $row['company_id']] = $row;
    }

    $year = (int) date('Y');
    $d = $editing ?: ['company_id' => 0, 'name' => '', 'mailing_name' => '', 'legal_name' => '', 'address' => '', 'city' => '', 'state' => '', 'country' => 'Nigeria',
        'pincode' => '', 'phone' => '', 'mobile' => '', 'fax' => '', 'email' => '', 'website' => '', 'tax_id' => '', 'currency_code' => 'NGN',
        'currency_formal_name' => 'Naira', 'currency_suffix' => 0, 'currency_space' => 0, 'show_millions' => 1, 'decimal_places' => 2, 'decimal_word' => 'Kobo',
        'words_decimal_places' => 2, 'vat_rate' => '7.50', 'fy_start' => $year . '-01-01', 'books_begin' => $year . '-01-01', 'locked_until' => '',
        'vault_enabled' => 0, 'uac_enabled' => 1, 'edit_log_enabled' => 1, 'allow_self_approval' => 0, 'allow_negative_stock' => 0, 'so_auto_approve_limit' => 0, 'po_auto_approve_limit' => 0, 'req_auto_approve_limit' => 0];

    acc_hero('company', $companies ? 'Your <em>companies</em>' : 'Create your <em>company</em>',
        'Each company keeps its own books: chart of accounts, customers, vouchers and reports. NextPrime sets up a standard chart of accounts the moment you create one.',
        $company,
        [],
        $canManage ? '<button class="npa-btn gold" type="button" data-cp-new><i class="fa-solid fa-plus"></i> New company</button>' : ''
    );

    if ($locked && !$editing) {
        acc_unlock_box($locked);
    }
    ?>
<style>
  .cp-sec{grid-column:1/-1;display:flex;align-items:center;gap:10px;margin:14px 0 2px;padding-top:16px;border-top:1px solid var(--line);color:var(--ink);font-family:var(--display);font-size:14.5px;font-weight:800}
  .cp-sec:first-of-type{margin-top:0;padding-top:0;border-top:0}
  .cp-sec i{display:grid;place-items:center;width:28px;height:28px;border-radius:9px;background:#eef0ff;color:var(--indigo);font-size:12px}
  .cp-sec small{margin-left:auto;color:var(--muted);font-family:Inter,sans-serif;font-size:12px;font-weight:500}
  .cp-yn{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 14px;border:1px solid var(--line);border-radius:14px}
  .cp-yn>div:first-child{flex:1;min-width:0}
  .cp-yn b{display:block;font-size:13.5px}.cp-yn span{display:block;color:var(--muted);font-size:12px;line-height:1.45}
  .cp-preview{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;border-radius:14px;background:#0d0f24;color:#fff}
  .cp-preview small{color:#e9c98b;font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}
  .cp-preview b{font-family:var(--display);font-size:20px;font-variant-numeric:tabular-nums}
  .cp-log details summary{cursor:pointer;color:var(--indigo);font-size:12px}
  .cp-log pre{margin:6px 0 0;padding:10px;border-radius:10px;background:#f6f7fb;font-size:11.5px;white-space:pre-wrap;word-break:break-word;max-height:220px;overflow:auto}
</style>

<?php if ($editLocked) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-card-b">
  <div class="npa-note warn"><i class="fa-solid fa-lock"></i><span><?= e($editing['name']) ?> is locked with a company password. Unlock it first to alter its settings.</span></div>
  <?php acc_unlock_box($editing); ?>
</div></div>
<?php endif; ?>

<?php if (!$companies) : ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-building"></i><b>No company yet</b>
  <span>Create your first company. NextPrime sets up <?= count(ACC_DEFAULT_GROUPS) ?> standard account groups and <?= count(ACC_DEFAULT_ACCOUNTS) ?> starter ledgers for it.</span>
  <?php if ($canManage) : ?><span class="muted" style="margin-top:4px">Use the <b>New company</b> button at the top of the page.</span><?php else : ?><span class="muted">Ask an administrator with "Create &amp; alter companies" to create one.</span><?php endif; ?></div></div>
<?php endif; ?>

<?php if (!$editLocked) : ?>
<div id="cpFormWrap" hidden>
      <p class="npa-modal-sub"><?= $editing ? 'Changes apply to ' . e($editing['name']) . ' only.' : 'Fields marked * are required. A standard chart of accounts is created with the company.' ?></p>
      <form id="npaCompanyForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
        <input type="hidden" name="company_id" value="<?= (int) $d['company_id'] ?>">

        <div class="cp-sec"><i class="fa-solid fa-building"></i>Company details</div>
        <div class="npa-field"><label>Company name <span class="req">*</span></label><input name="name" value="<?= e($d['name']) ?>" maxlength="150" required placeholder="e.g. NextPrime Trading Ltd"></div>
        <div class="npa-field"><label>Mailing name</label><input name="mailing_name" value="<?= e((string) $d['mailing_name']) ?>" maxlength="200" placeholder="Printed on documents; defaults to the company name"></div>
        <div class="npa-field full"><label>Legal / registered name</label><input name="legal_name" value="<?= e((string) $d['legal_name']) ?>" maxlength="200" placeholder="As on the CAC certificate"></div>
        <div class="npa-field full"><label>Address</label><input name="address" value="<?= e((string) $d['address']) ?>" maxlength="255"></div>
        <div class="npa-field"><label>City</label><input name="city" value="<?= e((string) $d['city']) ?>" maxlength="100"></div>
        <div class="npa-field"><label>State</label><input name="state" value="<?= e((string) $d['state']) ?>" maxlength="100"></div>
        <div class="npa-field"><label>Country</label><input name="country" value="<?= e((string) $d['country']) ?>" maxlength="100"></div>
        <div class="npa-field"><label>Pincode / postal code</label><input name="pincode" value="<?= e((string) $d['pincode']) ?>" maxlength="20"></div>
        <div class="npa-field"><label>Telephone</label><input name="phone" value="<?= e((string) $d['phone']) ?>" maxlength="40" inputmode="tel"></div>
        <div class="npa-field"><label>Mobile</label><input name="mobile" value="<?= e((string) $d['mobile']) ?>" maxlength="40" inputmode="tel"></div>
        <div class="npa-field"><label>Fax</label><input name="fax" value="<?= e((string) $d['fax']) ?>" maxlength="40"></div>
        <div class="npa-field"><label>E-mail</label><input type="email" name="email" value="<?= e((string) $d['email']) ?>" maxlength="150"></div>
        <div class="npa-field"><label>Website</label><input name="website" value="<?= e((string) $d['website']) ?>" maxlength="150" placeholder="www.example.com"></div>
        <div class="npa-field"><label>Tax ID (TIN)</label><input name="tax_id" value="<?= e((string) $d['tax_id']) ?>" maxlength="60"></div>

        <div class="cp-sec"><i class="fa-solid fa-calendar-days"></i>Financial year &amp; tax</div>
        <div class="npa-field"><label>Financial year beginning from <span class="req">*</span></label><input type="date" name="fy_start" value="<?= e($d['fy_start']) ?>" required></div>
        <div class="npa-field"><label>Books beginning from <span class="req">*</span></label><input type="date" name="books_begin" value="<?= e($d['books_begin']) ?>" required><small>No voucher can be dated earlier.</small></div>
        <div class="npa-field"><label>Books closed up to</label><input type="date" name="locked_until" value="<?= e((string) ($d['locked_until'] ?? '')) ?>" max="<?= e(date('Y-m-d')) ?>"<?= $canClose ? '' : ' readonly title="Needs the Close or reopen a period permission"' ?>><small><?= $canClose ? 'Nothing can be posted or reversed on or before this date.' : 'Only staff with "Close or reopen a period" can change this.' ?></small></div>
        <div class="npa-field"><label>VAT rate (%)</label><input name="vat_rate" class="right" inputmode="decimal" value="<?= e((string) $d['vat_rate']) ?>"><small>Applied when an invoice is marked VATable.</small></div>

        <div class="cp-sec"><i class="fa-solid fa-coins"></i>Base currency information</div>
        <div class="npa-field"><label>Base currency symbol <span class="req">*</span></label><select name="currency_code" id="cpCurrency">
          <?php foreach (ACC_CURRENCIES as $code => $symbol) : ?><option value="<?= e($code) ?>" data-symbol="<?= e($symbol) ?>" <?= $d['currency_code'] === $code ? 'selected' : '' ?>><?= e($code . ' (' . $symbol . ')') ?></option><?php endforeach; ?>
        </select></div>
        <div class="npa-field"><label>Formal name <span class="req">*</span></label><input name="currency_formal_name" value="<?= e((string) $d['currency_formal_name']) ?>" maxlength="40" required></div>
        <div class="npa-field"><label>Number of decimal places</label><select name="decimal_places"><?php foreach ([2, 1, 0] as $n) : ?><option value="<?= $n ?>" <?= (int) $d['decimal_places'] === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
        <div class="npa-field"><label>Word representing amount after decimal</label><input name="decimal_word" value="<?= e((string) $d['decimal_word']) ?>" maxlength="20"></div>
        <div class="npa-field"><label>Decimal places for amount in words</label><select name="words_decimal_places"><?php foreach ([2, 1, 0] as $n) : ?><option value="<?= $n ?>" <?= (int) $d['words_decimal_places'] === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div>
        <div class="npa-field"></div>
        <div class="cp-yn"><div><b>Suffix symbol to amount</b><span>Show the symbol after the amount</span></div><?= cp_yes_no('currency_suffix', (bool) $d['currency_suffix']) ?></div>
        <div class="cp-yn"><div><b>Add space between amount and symbol</b><span>e.g. "₦ 1,000.00"</span></div><?= cp_yes_no('currency_space', (bool) $d['currency_space']) ?></div>
        <div class="cp-yn"><div><b>Show amount in millions</b><span>Yes: 1,234,567 · No: lakhs 12,34,567</span></div><?= cp_yes_no('show_millions', (bool) $d['show_millions']) ?></div>
        <div class="cp-preview"><small>Amounts will look like</small><b id="cpPreview">₦1,234,567.89</b></div>

        <div class="cp-sec"><i class="fa-solid fa-shield-halved"></i>Security &amp; controls</div>
        <div class="cp-yn full"><div><b>Use company password (TallyVault)</b><span>The company stays locked until its password is entered, once per sign-in. 5 wrong tries lock it for 10 minutes. Note: this locks access; unlike TallyVault it does not encrypt the stored data.</span></div><?= cp_yes_no('vault_enabled', (bool) $d['vault_enabled']) ?></div>
        <div class="full npa-form" id="cpVaultFields" style="padding:0;<?= (int) $d['vault_enabled'] ? '' : 'display:none' ?>">
          <?php if ($editing && (int) $editing['vault_enabled']) : ?>
            <div class="npa-field full"><label>Current company password</label><input type="password" name="vault_current" autocomplete="off"><small>Needed only to change or remove the password.</small></div>
          <?php endif; ?>
          <div class="npa-field"><label><?= $editing && (int) $editing['vault_enabled'] ? 'New password (optional)' : 'Company password' ?></label><input type="password" name="vault_password" minlength="6" autocomplete="new-password"></div>
          <div class="npa-field"><label>Repeat password</label><input type="password" name="vault_password_confirm" autocomplete="new-password"></div>
        </div>
        <div class="cp-yn full"><div><b>Use user access control</b><span>Yes: only staff on this company's access list (and company-setup admins) can open it. No: anyone with access to the company modules can.</span></div><?= cp_yes_no('uac_enabled', (bool) $d['uac_enabled']) ?></div>
        <div class="cp-yn full"><div><b>Enable edit log</b><span>Records who created, changed or reversed what, and when, with the values before and after.</span></div><?= cp_yes_no('edit_log_enabled', (bool) $d['edit_log_enabled']) ?></div>
        <div class="cp-yn full"><div><b>Allow self-approval</b><span>No (recommended): a purchase order or stock count must be approved by someone other than the person who raised it. Yes: for small teams; every self-approval is flagged and always written to the edit log.</span></div><?= cp_yes_no('allow_self_approval', (bool) ($d['allow_self_approval'] ?? 0)) ?></div>
        <div class="cp-yn full"><div><b>Approve sales orders automatically up to</b><span>Orders with a total up to this amount are approved the moment they are submitted. Larger orders wait for an approver. 0 means every order needs approval.</span></div><input name="so_auto_approve_limit" data-money class="right" inputmode="decimal" style="max-width:180px" value="<?= e(number_format((float) ($d['so_auto_approve_limit'] ?? 0), 2)) ?>"></div>
<div class="cp-yn full"><div><b>Approve purchase orders automatically up to</b><span>Purchase orders up to this total are approved when submitted; larger ones wait for an approver. 0 means every order needs approval.</span></div><input name="po_auto_approve_limit" data-money class="right" inputmode="decimal" style="max-width:180px" value="<?= e(number_format((float) ($d['po_auto_approve_limit'] ?? 0), 2)) ?>"></div>
<div class="cp-yn full"><div><b>Approve requisitions automatically up to</b><span>Requisitions with an estimated total up to this amount are approved when submitted. 0 means every requisition needs approval.</span></div><input name="req_auto_approve_limit" data-money class="right" inputmode="decimal" style="max-width:180px" value="<?= e(number_format((float) ($d['req_auto_approve_limit'] ?? 0), 2)) ?>"></div>
        <div class="cp-yn full"><div><b>Allow negative stock</b><span>No (recommended): a sale, transfer or count cannot take more than a warehouse holds. Yes: goods can be sold before their receipt is entered.</span></div><?= cp_yes_no('allow_negative_stock', (bool) ($d['allow_negative_stock'] ?? 0)) ?></div>

        <div class="full" style="display:flex;justify-content:flex-end;gap:10px;margin-top:6px"><button class="npa-btn" type="submit"><i class="fa-solid fa-<?= $editing ? 'floppy-disk' : 'wand-magic-sparkles' ?>"></i> <?= $editing ? 'Save changes' : 'Create company' ?></button></div>
      </form>
</div>
<?php endif; ?>

<?php if ($companies) : ?>
<section class="npa-card" style="margin-top:18px">
  <div class="npa-card-h"><div><h2>All companies</h2><p>Switch to change which books you are working in.</p></div></div>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Company</th><th>Currency</th><th>Financial year</th><th>Security</th><th class="r">Ledgers</th><th class="r">Vouchers</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($companies as $c) :
        $n = $counts[(int) $c['company_id']] ?? [];
        $selected = (int) ($_SESSION['np_company_id'] ?? 0) === (int) $c['company_id'];
        $isLocked = !acc_company_unlocked($c); ?>
      <tr>
        <td><b><?= e($c['name']) ?></b><?php if ($selected) : ?> <span class="npa-badge <?= $isLocked ? 'warn' : 'good' ?>"><i class="fa-solid <?= $isLocked ? 'fa-lock' : 'fa-circle-check' ?>"></i> <?= $isLocked ? 'Locked' : 'Working in' ?></span><?php endif; ?>
          <div class="muted" style="font-size:12px"><?= e(implode(', ', array_filter([$c['city'], $c['state']]))) ?><?= $c['tax_id'] ? ' · TIN ' . e($c['tax_id']) : '' ?></div></td>
        <td><?= e($c['currency_code'] . ' ' . $c['currency_symbol']) ?><div class="muted" style="font-size:12px"><?= e($c['currency_formal_name']) ?> · VAT <?= e(rtrim(rtrim((string) $c['vat_rate'], '0'), '.')) ?>%</div></td>
        <td>From <?= e(date('j M', strtotime((string) $c['fy_start']))) ?><div class="muted" style="font-size:12px">Books begin <?= e(acc_date($c['books_begin'])) ?><?= $c['locked_until'] ? ' · closed to ' . e(acc_date($c['locked_until'])) : '' ?></div></td>
        <td><?= (int) $c['vault_enabled'] ? '<span class="npa-badge info" title="Company password"><i class="fa-solid fa-key"></i> Vault</span> ' : '' ?><?= (int) $c['uac_enabled'] ? '<span class="npa-badge info" title="User access control"><i class="fa-solid fa-user-lock"></i> UAC</span> ' : '' ?><?= (int) $c['edit_log_enabled'] ? '<span class="npa-badge info" title="Edit log"><i class="fa-solid fa-clock-rotate-left"></i> Log</span>' : '' ?><?= !(int) $c['vault_enabled'] && !(int) $c['uac_enabled'] && !(int) $c['edit_log_enabled'] ? '<span class="muted">Off</span>' : '' ?></td>
        <td class="r num"><?= (int) ($n['accounts'] ?? 0) ?></td>
        <td class="r num"><?= (int) ($n['vouchers'] ?? 0) ?></td>
        <td><div class="npa-row-actions">
          <?php if (!$selected) : ?><button class="npa-btn sm" type="button" data-switch="<?= (int) $c['company_id'] ?>"><i class="fa-solid fa-right-left"></i> Switch</button><?php endif; ?>
          <?php if ((int) $c['vault_enabled'] && !$isLocked) : ?><button class="npa-btn ghost sm" type="button" data-lock="<?= (int) $c['company_id'] ?>" title="Lock again"><i class="fa-solid fa-lock"></i></button><?php endif; ?>
          <?php if ($canManage) : ?><button class="npa-btn ghost sm" type="button" data-edit="<?= (int) $c['company_id'] ?>"><i class="fa-solid fa-pen"></i> Alter</button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<?php if ($company) :
    $acc = $pdo->prepare('SELECT a.staff_id, s.staffname, s.username, a.created_at FROM np_company_access a LEFT JOIN staff s ON s.staffID = a.staff_id WHERE a.company_id = ? ORDER BY s.staffname');
    $acc->execute([(int) $company['company_id']]);
    $granted = $acc->fetchAll();
    $grantedIds = array_column($granted, 'staff_id');
    $allStaff = $pdo->query("SELECT staffID, staffname, username FROM staff WHERE status = 'ACTIVE' ORDER BY staffname")->fetchAll();
    $uac = (int) $company['uac_enabled'] === 1; ?>
<section class="npa-card" style="margin-top:18px">
  <div class="npa-card-h"><div><h2>Who can open <?= e($company['name']) ?></h2>
      <p><?= $uac ? 'User access control is on: only the staff below and company-setup admins can open this company.' : 'User access control is off: anyone with access to the company modules can open it. The list below applies once it is switched on.' ?></p></div>
    <?php if ($canAssign) : ?><div class="npa-toolbar"><select id="npaAccessStaff"><option value="">Choose staff</option><?php foreach ($allStaff as $s) : if (in_array($s['staffID'], $grantedIds, true)) continue; ?><option value="<?= e($s['staffID']) ?>"><?= e(trim((string) $s['staffname']) . ' (' . $s['username'] . ')') ?></option><?php endforeach; ?></select>
      <button class="npa-btn sm" type="button" id="npaAccessGrant"><i class="fa-solid fa-user-plus"></i> Grant</button></div><?php endif; ?></div>
  <?php if (!$granted) : ?>
    <div class="npa-empty"><i class="fa-solid fa-user-lock"></i><b>Only company-setup admins</b><span>No other staff are on this company's access list yet.</span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Staff</th><th>Since</th><th></th></tr></thead><tbody>
    <?php foreach ($granted as $g) : ?>
      <tr><td><b><?= e(trim((string) $g['staffname']) ?: $g['staff_id']) ?></b> <span class="muted">(<?= e((string) $g['username']) ?>)</span></td><td class="num"><?= e(acc_date($g['created_at'])) ?></td>
        <td><div class="npa-row-actions"><?php if ($canAssign) : ?><button class="npa-btn danger sm" type="button" data-revoke="<?= e($g['staff_id']) ?>"><i class="fa-solid fa-user-minus"></i> Remove</button><?php endif; ?></div></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>

<?php
    $logs = $pdo->prepare('SELECT l.*, s.staffname FROM np_edit_log l LEFT JOIN staff s ON s.staffID = l.staff_id WHERE l.company_id = ? ORDER BY l.log_id DESC LIMIT 100');
    $logs->execute([(int) $company['company_id']]);
    $logs = $logs->fetchAll(); ?>
<section class="npa-card cp-log" style="margin-top:18px">
  <div class="npa-card-h"><div><h2>Edit log</h2><p><?= (int) $company['edit_log_enabled'] ? 'On: every create, change and reversal in ' . e($company['name']) . ' is recorded. Latest 100 shown.' : 'Off for this company. Switch on "Enable edit log" to start recording.' ?></p></div>
    <div class="npa-toolbar"><input type="search" id="cpLogSearch" placeholder="Search the log..."></div></div>
  <?php if (!$logs) : ?>
    <div class="npa-empty"><i class="fa-solid fa-clock-rotate-left"></i><b>Nothing recorded yet</b></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="cpLogTable"><thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th></tr></thead><tbody>
    <?php foreach ($logs as $l) :
        $tone = in_array($l['action'], ['reverse', 'revoke', 'deactivate', 'unlock_failed'], true) ? 'warn' : (in_array($l['action'], ['create', 'post', 'grant', 'activate'], true) ? 'good' : 'info'); ?>
      <tr><td class="num"><?= e(date('d M Y, H:i', strtotime($l['created_at']))) ?></td>
        <td><?= e(trim((string) $l['staffname']) ?: (string) $l['staff_id']) ?><div class="muted" style="font-size:11.5px"><?= e((string) $l['ip_address']) ?></div></td>
        <td><span class="npa-badge <?= $tone ?>"><?= e(ucwords(str_replace('_', ' ', $l['entity'] . ' ' . $l['action']))) ?></span><div style="margin-top:4px"><?= e($l['summary']) ?></div></td>
        <td><?php if ($l['before_json'] || $l['after_json']) : ?><details><summary>Before / after</summary>
          <?php if ($l['before_json']) : ?><pre>Before: <?= e(json_encode(json_decode($l['before_json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre><?php endif; ?>
          <?php if ($l['after_json']) : ?><pre>After: <?= e(json_encode(json_decode($l['after_json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre><?php endif; ?>
        </details><?php else : ?><span class="muted">—</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>

<script>
(function () {
  var page = 'accounting/company.php', companyId = <?= (int) ($company['company_id'] ?? 0) ?>;
  var WORDS = {NGN: ['Naira', 'Kobo'], USD: ['Dollar', 'Cent'], GBP: ['Pound', 'Pence'], EUR: ['Euro', 'Cent'], GHS: ['Cedi', 'Pesewa'], KES: ['Shilling', 'Cent'], ZAR: ['Rand', 'Cent'], XOF: ['Franc', 'Centime']};
  var form = document.getElementById('npaCompanyForm');
  if (form) {
    var val = function (n) { var c = form.querySelector('[name=' + n + ']:checked'); return c ? c.value === '1' : false; };
    var preview = function () {
      var opt = form.currency_code.selectedOptions[0], sym = opt ? opt.dataset.symbol : '', dec = Number(form.decimal_places.value);
      var n = (1234567.89).toLocaleString(val('show_millions') ? 'en-US' : 'en-IN', {minimumFractionDigits: dec, maximumFractionDigits: dec});
      var gap = val('currency_space') ? ' ' : '';
      document.getElementById('cpPreview').textContent = val('currency_suffix') ? n + gap + sym : sym + gap + n;
      document.getElementById('cpVaultFields').style.display = val('vault_enabled') ? '' : 'none';
    };
    form.currency_code.addEventListener('change', function () {
      var w = WORDS[form.currency_code.value]; if (w) { form.currency_formal_name.value = w[0]; form.decimal_word.value = w[1]; }
      preview();
    });
    form.addEventListener('change', preview);
    preview();
    NPA.bindForm(form, 'company.save', page, {
      sound: function (res) { return !!res.company_id; }, // chime when a company is created (not on Alter)
      successTitle: 'Saved',
      validate: function () {
        if (val('vault_enabled') && form.vault_password.value && form.vault_password.value !== form.vault_password_confirm.value) return 'Type the company password the same twice.';
      },
      onSuccess: function () { NPA.reload(page); }
    });
  }
  // New company / Alter open the form in a modal. Alter reloads the page with ?edit=, which arrives pre-filled and opens
  // straight away; closing it returns to the plain page.
  var editing = <?= $editing && !$editLocked ? json_encode('Alter ' . $editing['name']) : 'null' ?>;
  function openForm() {
    NPA.modal('cpFormWrap', {title: editing || 'Company creation', width: 920, onClose: function () { if (editing) NPA.reload(page); }});
  }
  document.querySelectorAll('[data-cp-new]').forEach(function (b) { b.addEventListener('click', function () { if (editing) { NPA.reload(page, {new: 1}); } else openForm(); }); });
  if (editing || <?= isset($_GET['new']) ? 'true' : 'false' ?>) setTimeout(openForm, 50);
  function access(staffId, grant) {
    NPA.post('company.access', {company_id: companyId, staff_id: staffId, grant: grant ? '1' : '0'}).then(function (res) {
      if (res.status !== 'success') return NPA.alert('error', 'Not changed', res.message);
      NPA.alert('success', 'Access updated', res.message); NPA.reload(page);
    });
  }
  var grantBtn = document.getElementById('npaAccessGrant');
  if (grantBtn) grantBtn.addEventListener('click', function () { var v = document.getElementById('npaAccessStaff').value; if (v) access(v, true); });
  document.querySelectorAll('[data-revoke]').forEach(function (b) { b.addEventListener('click', function () { access(b.dataset.revoke, false); }); });
  document.querySelectorAll('[data-switch]').forEach(function (b) {
    b.addEventListener('click', function () {
      NPA.post('company.switch', {company_id: b.dataset.switch}).then(function (res) {
        if (res.status !== 'success') return NPA.alert('error', 'Not switched', res.message);
        NPA.alert(res.locked ? 'info' : 'success', 'Switched', res.message); NPA.reload(page);
      });
    });
  });
  document.querySelectorAll('[data-lock]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.post('company.lock', {company_id: b.dataset.lock}).then(function (res) { NPA.alert('success', 'Locked', res.message); NPA.reload(page); }); });
  });
  document.querySelectorAll('[data-edit]').forEach(function (b) { b.addEventListener('click', function () { NPA.reload(page, {edit: b.dataset.edit}); }); });
  var logSearch = document.getElementById('cpLogSearch'), logTable = document.getElementById('cpLogTable');
  if (logSearch && logTable) NPA.filterTable(logSearch, logTable);
}());
</script>
    <?php
    acc_end();
}

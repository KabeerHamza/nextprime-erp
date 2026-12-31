<?php

declare(strict_types=1);

// Setup & Master Data: Tax Configuration (tally 2.png "Tax Configuration" / Tax engine: tax codes & rates).
// Each code has a kind (Standard, Zero-rated, Exempt), a rate and the ledger its tax posts to. The default code is
// used on sales invoices unless the customer's tax profile says otherwise. A try-it calculator shows the effect.

require_once __DIR__ . '/../accounting/acc_lib.php';

if (acc_page_start($pdo, 'tax_codes')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('tax_codes', 'Tax <em>configuration</em>', 'Tax codes and rates.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canManage = acc_allowed($pdo, 'tax.codes.manage');
    $codes = acc_tax_codes($pdo, $cid, false);
    $usage = [];
    foreach ($pdo->query('SELECT tax_code_id, COUNT(*) n, ROUND(SUM(tax_amount), 2) t FROM np_voucher WHERE company_id = ' . $cid . " AND status = 'Posted' AND tax_code_id IS NOT NULL GROUP BY tax_code_id")->fetchAll() as $u) {
        $usage[(int) $u['tax_code_id']] = $u;
    }
    $custCount = [];
    foreach ($pdo->query('SELECT tax_code_id, COUNT(*) n FROM np_customer WHERE company_id = ' . $cid . ' AND tax_code_id IS NOT NULL GROUP BY tax_code_id')->fetchAll() as $u) {
        $custCount[(int) $u['tax_code_id']] = (int) $u['n'];
    }
    $groups = acc_groups($pdo, $cid);
    $root = acc_group_id_by_name($pdo, $cid, 'Duties & Taxes');
    $tree = $root ? acc_group_subtree($groups, $root) : [];
    $ledgers = array_filter(acc_accounts($pdo, $cid, null, true), static fn ($a) => in_array((int) $a['group_id'], $tree, true));
    $default = current(array_filter($codes, static fn ($c) => (int) $c['is_default'] === 1)) ?: null;

    acc_hero('tax_codes', 'Tax <em>configuration</em>',
        'The tax rates your business charges. Every sales invoice uses a tax code: the default below, or the tax profile set on the customer.',
        $company,
        [
            ['icon' => 'fa-percent', 'label' => 'Tax codes', 'value' => (string) count($codes), 'note' => count(array_filter($codes, static fn ($c) => (int) $c['is_active'] === 1)) . ' active'],
            ['icon' => 'fa-star', 'label' => 'Default', 'value' => $default ? (string) $default['name'] : 'None', 'tone' => $default ? 'good' : 'bad'],
            ['icon' => 'fa-file-invoice', 'label' => 'Tax charged (posted)', 'value' => acc_money(array_sum(array_map(static fn ($u) => (float) $u['t'], $usage)), $sym)],
        ],
        $canManage ? '<button class="npa-btn gold" type="button" data-tax-new><i class="fa-solid fa-plus"></i> New tax code</button>' : ''
    );
    ?>
<style>
  .tx-calc{display:grid;grid-template-columns:minmax(200px,280px) 1fr;gap:16px;align-items:start}
  .tx-res{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px}
  .tx-res div{padding:12px 14px;border:1px solid var(--line);border-radius:14px;background:var(--soft)}
  .tx-res small{display:block;color:var(--muted);font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
  .tx-res b{display:block;margin-top:2px;font-family:var(--display);font-size:18px;font-variant-numeric:tabular-nums}
  .tx-res span{display:block;color:var(--muted);font-size:12px}
  .tx-kind{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700}
  .tx-kind.Standard{background:#eef0ff;color:#4338ca}.tx-kind.Zero-rated{background:#ecfdf5;color:#047857}.tx-kind.Exempt{background:#f1f5f9;color:#475569}
  @media(max-width:760px){.tx-calc{grid-template-columns:minmax(0,1fr)}}
</style>
<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Tax codes</h2><p>A code already used on posted invoices keeps its rate, so old invoices stay exactly as issued. For a new rate, add a new code and make it the default.</p></div></div>
  <div class="npa-table-wrap"><table class="npa-table">
    <thead><tr><th>Code</th><th>Kind</th><th class="r">Rate</th><th>Posts to</th><th class="r">Customers</th><th class="r">Invoices</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($codes as $c) :
        $active = (int) $c['is_active'] === 1;
        $payload = e(json_encode(array_intersect_key($c, array_flip(['tax_code_id', 'code', 'name', 'kind', 'rate', 'account_id', 'is_default', 'description'])))); ?>
      <tr<?= $active ? '' : ' style="opacity:.55"' ?>>
        <td><span class="npa-code"><?= e($c['code']) ?></span> <b><?= e($c['name']) ?></b><?= (int) $c['is_default'] ? ' <span class="npa-badge good"><i class="fa-solid fa-star"></i> Default</span>' : '' ?><?= $active ? '' : ' <span class="npa-badge warn">Inactive</span>' ?>
          <?= $c['description'] ? '<div class="muted" style="font-size:12px">' . e($c['description']) . '</div>' : '' ?></td>
        <td><span class="tx-kind <?= e($c['kind']) ?>"><?= e($c['kind']) ?></span></td>
        <td class="r num strong"><?= e(rtrim(rtrim(number_format((float) $c['rate'], 2), '0'), '.')) ?>%</td>
        <td><?= $c['account_name'] ? '<span class="npa-code">' . e($c['account_code']) . '</span> ' . e($c['account_name']) : '<span class="muted">Not posted</span>' ?></td>
        <td class="r num"><?= (int) ($custCount[(int) $c['tax_code_id']] ?? 0) ?></td>
        <td class="r num"><?= (int) ($usage[(int) $c['tax_code_id']]['n'] ?? 0) ?></td>
        <td><div class="npa-row-actions"><?php if ($canManage) : ?>
          <button class="npa-btn ghost sm icon" type="button" title="Edit" data-edit="<?= $payload ?>"><i class="fa-solid fa-pen"></i></button>
          <button class="npa-btn ghost sm icon" type="button" title="<?= $active ? 'Deactivate' : 'Activate' ?>" data-toggle="<?= (int) $c['tax_code_id'] ?>"><i class="fa-solid <?= $active ? 'fa-eye-slash' : 'fa-eye' ?>"></i></button>
        <?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Try a figure</h2><p>See what each active code adds to a sale, as you type.</p></div></div>
  <div class="npa-card-b tx-calc">
    <div class="npa-field"><label>Amount before tax</label><input id="txAmount" data-money class="right" inputmode="decimal" value="100,000.00"></div>
    <div class="tx-res" id="txRes"></div>
  </div>
</section>

<?php if ($canManage) : ?>
<div id="txWrap" hidden>
  <p class="npa-modal-sub" id="txSub">The name is what customers see on the invoice.</p>
  <form id="txForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="tax_code_id" value="0">
    <div class="npa-field"><label>Code <span class="req">*</span></label><input name="code" maxlength="20" required placeholder="e.g. VAT"></div>
    <div class="npa-field"><label>Name <span class="req">*</span></label><input name="name" maxlength="100" required placeholder="e.g. VAT 7.5%"></div>
    <div class="npa-field full"><label>Kind</label><div class="npa-seg"><label><input type="radio" name="kind" value="Standard" checked><span>Standard rate</span></label><label><input type="radio" name="kind" value="Zero-rated"><span>Zero-rated (0%)</span></label><label><input type="radio" name="kind" value="Exempt"><span>Exempt</span></label></div>
      <small id="txKindHelp">Taxable at the rate below.</small></div>
    <div class="npa-field"><label>Rate (%)</label><input name="rate" class="right" inputmode="decimal" value="7.5"></div>
    <div class="npa-field"><label>Posts to</label><select name="account_id"><option value="">Choose a tax ledger</option><?php foreach ($ledgers as $l) : ?><option value="<?= (int) $l['account_id'] ?>"><?= e($l['code'] . ' · ' . $l['name']) ?></option><?php endforeach; ?></select><small>Ledgers under Duties &amp; Taxes.</small></div>
    <div class="npa-field full"><label>Description</label><input name="description" maxlength="255" placeholder="When to use it"></div>
    <div class="npa-field full"><label class="npa-check" style="text-transform:none;letter-spacing:0;font-size:13.5px"><input type="checkbox" name="is_default" value="1"> Use this code by default on new invoices</label></div>
    <div class="full" style="display:flex;justify-content:space-between;align-items:center;gap:10px"><span class="muted" id="txPreview" style="font-size:13px"></span><button class="npa-btn" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save tax code</button></div>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'tax/tax_codes.php', sym = <?= json_encode($sym) ?>;
  var codes = <?= json_encode(array_values(array_map(static fn ($c) => ['name' => $c['name'], 'code' => $c['code'], 'kind' => $c['kind'], 'rate' => (float) $c['rate'], 'active' => (int) $c['is_active'], 'def' => (int) $c['is_default']], $codes))) ?>;
  var amount = document.getElementById('txAmount'), res = document.getElementById('txRes');
  function num(v) { var n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) ? n : 0; }
  function calc() {
    var a = num(amount.value);
    res.innerHTML = codes.filter(function (c) { return c.active; }).map(function (c) {
      var tax = Math.round(a * c.rate) / 100;
      return '<div><small>' + NPA.esc(c.code) + (c.def ? ' · default' : '') + '</small><b>' + NPA.money(a + tax, sym) + '</b><span>' + (c.kind === 'Exempt' ? 'No VAT: outside the tax' : NPA.money(tax, sym) + ' tax at ' + c.rate + '%') + '</span></div>';
    }).join('');
  }
  amount.addEventListener('input', calc); calc();

  var form = document.getElementById('txForm');
  if (!form) return;
  var help = {Standard: 'Taxable at the rate below.', 'Zero-rated': 'Taxable, but at 0%. It still appears on VAT returns.', Exempt: 'Outside VAT altogether: no tax and no ledger.'};
  function syncKind() {
    var k = form.querySelector('[name=kind]:checked').value;
    form.rate.disabled = k !== 'Standard'; if (k !== 'Standard') form.rate.value = '0';
    form.account_id.disabled = k === 'Exempt';
    document.getElementById('txKindHelp').textContent = help[k];
    preview();
  }
  function preview() { var k = form.querySelector('[name=kind]:checked').value, r = k === 'Standard' ? num(form.rate.value) : 0; document.getElementById('txPreview').textContent = 'On ' + NPA.money(100000, sym) + ': tax ' + NPA.money(100000 * r / 100, sym) + ', total ' + NPA.money(100000 * (1 + r / 100), sym); }
  form.querySelectorAll('[name=kind]').forEach(function (r) { r.addEventListener('change', syncKind); });
  form.rate.addEventListener('input', function () { if (!form.name.value || /^VAT [\d.]+%$/.test(form.name.value)) form.name.value = 'VAT ' + form.rate.value + '%'; preview(); });
  NPA.bindForm(form, 'tax.code.save', page, {validate: function () { var k = form.querySelector('[name=kind]:checked').value; if (k !== 'Exempt' && !form.account_id.value) return 'Choose the ledger the tax is posted to (usually VAT Output).'; }});
  function resetForm() { form.reset(); form.tax_code_id.value = 0; syncKind(); }
  document.querySelectorAll('[data-tax-new]').forEach(function (b) { b.addEventListener('click', function () { resetForm(); var vo = Array.from(form.account_id.options).find(function (o) { return /VAT Output/.test(o.textContent); }); if (vo) form.account_id.value = vo.value; NPA.modal('txWrap', {title: 'New tax code', width: 680, onClose: resetForm}); }); });
  document.querySelectorAll('[data-edit]').forEach(function (b) {
    b.addEventListener('click', function () {
      var c = JSON.parse(b.dataset.edit); resetForm();
      form.tax_code_id.value = c.tax_code_id; form.code.value = c.code; form.name.value = c.name; form.description.value = c.description || '';
      form.querySelector('[name=kind][value="' + c.kind + '"]').checked = true; syncKind();
      form.rate.value = Number(c.rate); form.account_id.value = c.account_id || ''; form.is_default.checked = Number(c.is_default) === 1; preview();
      NPA.modal('txWrap', {title: 'Edit ' + c.name, width: 680, onClose: resetForm});
    });
  });
  document.querySelectorAll('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('tax.code.toggle', {tax_code_id: b.dataset.toggle}, {title: 'Change this tax code?', text: 'An inactive code cannot be chosen on new invoices.', button: 'Yes, change', page: page, sound: false, doneTitle: 'Updated'}); });
  });
  syncKind();
}());
</script>
    <?php
    acc_end();
}

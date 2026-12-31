<?php

declare(strict_types=1);

// Tax & Compliance: VAT Returns (v12). Prepare a return for a period (live preview: supplies by kind, output and input
// VAT, schedules), file it (settlement voucher VR-), pay the tax office (TP-), and see every return with its status.

require_once __DIR__ . '/tax_lib.php';

if (acc_page_start($pdo, 'vat_returns')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('vat_returns', 'VAT <em>returns</em>', 'Output VAT less input VAT, filed and paid.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canFile = acc_allowed($pdo, 'tax.returns.file');
    $canPay = acc_allowed($pdo, 'tax.payments.post');
    $today = date('Y-m-d');
    $from = tax_vat_next_from($pdo, $company);
    $open = tax_vat_position($pdo, $company, $today);
    $balance = tax_vat_payable_balance($pdo, $cid);
    $returns = tax_vat_returns($pdo, $cid);
    $sources = acc_cash_bank_accounts($pdo, $cid);
    $due = array_filter($returns, static fn ($r) => $r['status'] === 'Filed' && $r['to_pay'] > 0);
    $dueTotal = array_sum(array_column($due, 'to_pay'));

    acc_hero('vat_returns', 'VAT <em>returns</em>',
        'Each month, the VAT you charged customers (output) less the VAT you paid suppliers (input) is what you owe the tax office. Prepare the return, check the schedules, file it and record the payment.',
        $company,
        [
            ['icon' => 'fa-arrow-up-right-dots', 'label' => 'Output VAT not yet filed', 'value' => acc_money($open['output_vat'], $sym), 'note' => 'Charged on sales up to today'],
            ['icon' => 'fa-arrow-down-left', 'label' => 'Input VAT not yet filed', 'value' => acc_money($open['input_vat'], $sym), 'note' => 'Paid on purchases up to today'],
            ['icon' => 'fa-scale-unbalanced', 'label' => $open['net_vat'] >= 0 ? 'Would be due' : 'Would be a credit', 'value' => acc_money(abs($open['net_vat']), $sym), 'note' => 'If filed today', 'tone' => $open['net_vat'] > 0 ? 'bad' : 'good'],
            ['icon' => 'fa-building-columns', 'label' => 'Filed, not paid', 'value' => acc_money($dueTotal, $sym), 'note' => $balance < -0.004 ? acc_money(-$balance, $sym) . ' credit carried forward' : count($due) . ' return' . (count($due) === 1 ? '' : 's'), 'tone' => $dueTotal > 0 ? 'bad' : 'good'],
        ],
        $canFile ? '<button class="npa-btn gold" type="button" data-vr-new><i class="fa-solid fa-file-contract"></i> Prepare return</button>' : ''
    );
    ?>
<style>
  .vr-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:14px 0}
  .vr-box{padding:12px 14px;border-radius:14px;border:1px solid #e5e7f3;background:#fafbff}
  .vr-box small{display:block;color:#64748b;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
  .vr-box b{display:block;margin-top:2px;font:800 18px "Plus Jakarta Sans",sans-serif;font-variant-numeric:tabular-nums}
  .vr-box.hl{background:#eef0ff;border-color:#c7cbff}.vr-box.due b{color:#b91c1c}.vr-box.cr b{color:#047857}
  .vr-tabs{display:flex;gap:6px;margin:14px 0 8px}.vr-tabs button{padding:6px 12px;border-radius:10px;border:1px solid #e2e8f0;background:#fff;font-weight:700;font-size:12.5px;cursor:pointer}
  .vr-tabs button.on{background:#4338ca;border-color:#4338ca;color:#fff}
  .vr-late{color:#c2410c;font-weight:700;font-size:11px}
  .dark .vr-box{background:#171b33;border-color:#232842}.dark .vr-box.hl{background:#1e2250}.dark .vr-tabs button{background:#171b33;border-color:#232842;color:inherit}
</style>

<?php if ($canFile) : ?>
<div id="vrWrap" hidden>
  <p class="npa-modal-sub">The return starts the day after the last one (<b><?= e(acc_date($from)) ?></b>). Choose the last day of the period; entries dated earlier that were not in a return are included and marked "late".</p>
  <form id="vrForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <div class="npa-form">
      <div class="npa-field"><label>Period</label><input value="<?= e(acc_date($from)) ?>" disabled></div>
      <div class="npa-field"><label>To <span class="req">*</span></label><input type="date" name="period_to" id="vrTo" value="<?= e(min(tax_default_period_to($from), $today)) ?>" min="<?= e($from) ?>" max="<?= e($today) ?>" required><small id="vrDue">&nbsp;</small></div>
      <div class="npa-field"><label>Filing reference</label><input name="filing_ref" maxlength="100" placeholder="e.g. TaxPro-Max acknowledgement no."></div>
      <div class="npa-field"><label>Notes</label><input name="notes" maxlength="500" placeholder="Optional"></div>
    </div>
    <div id="vrPreview"><div class="npa-note"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Working out the return…</span></div></div>
    <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:14px"><span id="vrState" style="align-self:center;font-size:13px"></span>
      <button class="npa-btn gold" type="submit"><i class="fa-solid fa-paper-plane"></i> File return</button></div>
  </form>
</div>
<?php endif; ?>
<?php if ($canPay && $sources) : ?>
<div id="vpWrap" hidden>
  <p class="npa-modal-sub" id="vpSub">Dr VAT Payable · Cr the cash or bank ledger.</p>
  <form id="vpForm" class="npa-form" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
    <input type="hidden" name="return_id" value="0">
    <div class="npa-field"><label>Date paid <span class="req">*</span></label><input type="date" name="voucher_date" value="<?= e($today) ?>" required></div>
    <div class="npa-field"><label>Amount <span class="req">*</span></label><input name="amount" class="right" inputmode="decimal" required><small id="vpMax">&nbsp;</small></div>
    <div class="npa-field"><label>Paid from <span class="req">*</span></label><select name="paid_from"><?php foreach ($sources as $s) : ?><option value="<?= (int) $s['account_id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
    <div class="npa-field"><label>Reference</label><input name="reference" maxlength="100" placeholder="RRR / receipt no."></div>
    <div class="full" style="display:flex;justify-content:flex-end"><button class="npa-btn gold" type="submit"><i class="fa-solid fa-building-columns"></i> Post payment</button></div>
  </form>
</div>
<?php endif; ?>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Returns</h2><p>VAT is normally due by the 21st of the month after the period. Reverse the latest return to correct and file it again.</p></div>
    <div class="npa-bar"><div class="npa-toolbar"><input type="search" id="vrSearch" placeholder="Search returns..."></div></div></div>
  <?php if (!$returns) : ?>
    <div class="npa-empty"><i class="fa-solid fa-file-contract"></i><b>No VAT returns yet</b><span><?= $canFile ? 'Press <b>Prepare return</b> to work out the first one.' : 'Returns appear here once filed.' ?></span></div>
  <?php else : ?>
  <div class="npa-table-wrap"><table class="npa-table" id="vrTable">
    <thead><tr><th>Return</th><th>Period</th><th class="r">Output VAT</th><th class="r">Input VAT</th><th class="r">Net</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($returns as $r) :
        $net = (float) $r['net_vat'];
        $dueBy = date('Y-m-21', strtotime(date('Y-m-01', strtotime($r['period_to'])) . ' +1 month'));
        $late = $r['status'] === 'Filed' && $r['to_pay'] > 0 && $today > $dueBy;
        [$badge, $label] = $r['status'] === 'Reversed' ? ['warn', 'Reversed'] : ($net < -0.004 ? ['good', 'Credit c/f'] : (abs($net) <= 0.004 ? ['info', 'Nil'] : ($r['status'] === 'Paid' ? ['good', 'Paid'] : ['bad', $r['paid'] > 0 ? 'Part paid' : 'Due']))); ?>
      <tr<?= $r['status'] === 'Reversed' ? ' style="opacity:.55"' : '' ?>>
        <td><a href="#" data-view="<?= (int) $r['return_id'] ?>"><span class="npa-code"><?= e($r['return_no']) ?></span></a><div class="muted" style="font-size:12px">Filed <?= e(acc_date(substr((string) $r['filed_at'], 0, 10))) ?> · <?= e((string) ($r['filed_by_name'] ?? $r['filed_by'])) ?></div></td>
        <td><?= e(acc_date($r['period_from'])) ?> – <?= e(acc_date($r['period_to'])) ?><?= (int) $r['late_lines'] ? '<div class="vr-late">' . (int) $r['late_lines'] . ' late entr' . ((int) $r['late_lines'] === 1 ? 'y' : 'ies') . '</div>' : '' ?></td>
        <td class="r num"><?= e(acc_money($r['output_vat'], $sym)) ?></td><td class="r num"><?= e(acc_money($r['input_vat'], $sym)) ?></td>
        <td class="r num strong"><?= e(acc_money($net, $sym)) ?></td>
        <td><span class="npa-badge <?= $badge ?>"><?= e($label) ?></span><?= $r['status'] === 'Filed' && $r['to_pay'] > 0 ? '<div class="muted" style="font-size:11.5px' . ($late ? ';color:#dc2626;font-weight:700' : '') . '">' . e(acc_money($r['to_pay'], $sym)) . ' by ' . e(acc_date($dueBy)) . ($late ? ' · overdue' : '') . '</div>' : '' ?></td>
        <td><div class="npa-row-actions">
          <a class="npa-btn ghost sm icon" title="Print" target="_blank" href="tax/print_vat_return.php?id=<?= (int) $r['return_id'] ?>"><i class="fa-solid fa-print"></i></a>
          <?php if ($canPay && $r['status'] === 'Filed' && $r['to_pay'] > 0) : ?><button class="npa-btn sm" type="button" data-pay="<?= (int) $r['return_id'] ?>" data-no="<?= e($r['return_no']) ?>" data-max="<?= e((string) $r['to_pay']) ?>"><i class="fa-solid fa-building-columns"></i> Pay</button><?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>

<script>
(function () {
  var page = 'tax/vat_returns.php', sym = <?= json_encode($sym) ?>, balance = <?= json_encode($balance) ?>;
  var t = document.getElementById('vrTable'); if (t) NPA.filterTable(document.getElementById('vrSearch'), t);
  function dueBy(to) { var d = new Date(to + 'T00:00:00'); d.setDate(1); d.setMonth(d.getMonth() + 1); d.setDate(21); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-21'; }
  function box(label, v, cls) { return '<div class="vr-box ' + (cls || '') + '"><small>' + label + '</small><b>' + NPA.money(v, sym) + '</b></div>'; }
  // Summary in the order of the VAT form: supplies, output VAT, purchases, input VAT, net.
  function summary(p) {
    var total = p.sales_standard + p.sales_zero + p.sales_exempt, net = p.net_vat;
    return '<div class="vr-grid">' + box('1 · Standard-rated sales', p.sales_standard) + box('2 · Zero-rated sales', p.sales_zero) + box('3 · Exempt sales', p.sales_exempt) + box('4 · Total supplies', total, 'hl') + '</div>' +
      '<div class="vr-grid">' + box('5 · Output VAT', p.output_vat) + box('6 · Purchases with VAT', p.purchases_taxed) + box('7 · Input VAT', p.input_vat) + box(net >= 0 ? '8 · VAT payable' : '8 · Credit carried forward', Math.abs(net), net > 0 ? 'hl due' : 'hl cr') + '</div>';
  }
  function schedules(p, host) {
    var tabs = {output: 'Output VAT (' + p.output.length + ')', input: 'Input VAT (' + p.input.length + ')'}, cur = 'output';
    function table(rows) {
      if (!rows.length) return '<div class="npa-empty" style="padding:18px"><b>No entries</b></div>';
      var h = '<div class="npa-table-wrap" style="max-height:260px;overflow:auto"><table class="npa-table"><thead><tr><th>Date</th><th>Document</th><th>Customer / supplier</th><th>TIN</th><th>Tax</th><th class="r">VAT</th></tr></thead><tbody>', s = 0;
      rows.forEach(function (r) { s += r.vat; h += '<tr><td class="num">' + NPA.date(r.date) + (r.late ? '<div class="vr-late">late</div>' : '') + '</td><td><a href="#" data-v="' + r.voucher_id + '"><span class="npa-code">' + NPA.esc(r.no) + '</span></a><div class="muted" style="font-size:11px">' + NPA.esc(r.type) + (r.ref ? ' · ' + NPA.esc(r.ref) : '') + '</div></td><td>' + NPA.esc(r.party) + '</td><td class="muted">' + NPA.esc(r.tin || '—') + '</td><td>' + NPA.esc(r.code || '') + '</td><td class="r num' + (r.vat < 0 ? '" style="color:#dc2626' : '') + '">' + NPA.money(r.vat, sym) + '</td></tr>'; });
      return h + '</tbody><tfoot><tr><td colspan="5">Total</td><td class="r num">' + NPA.money(s, sym) + '</td></tr></tfoot></table></div>';
    }
    function draw() {
      host.innerHTML = '<div class="vr-tabs">' + Object.keys(tabs).map(function (k) { return '<button type="button" data-tab="' + k + '" class="' + (k === cur ? 'on' : '') + '">' + tabs[k] + '</button>'; }).join('') + '</div>' + table(p[cur]);
      host.querySelectorAll('[data-tab]').forEach(function (b) { b.addEventListener('click', function () { cur = b.dataset.tab; draw(); }); });
      host.querySelectorAll('[data-v]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); NPA.view(a.dataset.v); }); });
    }
    draw();
  }

  var form = document.getElementById('vrForm');
  if (form) {
    var to = document.getElementById('vrTo'), prev = document.getElementById('vrPreview'), seq = 0, last = null;
    function preview() {
      var my = ++seq;
      document.getElementById('vrDue').textContent = to.value ? 'Due to the tax office by ' + NPA.date(dueBy(to.value)) + '.' : '';
      prev.innerHTML = '<div class="npa-note"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Working out the return…</span></div>';
      NPA.post('tax.vat.preview', {period_to: to.value}).then(function (res) {
        if (my !== seq) return;
        if (res.status !== 'success') { last = null; prev.innerHTML = '<div class="npa-note bad"><i class="fa-solid fa-triangle-exclamation"></i><span>' + NPA.esc(res.message) + '</span></div>'; return; }
        var p = last = res.position;
        var h = summary(p);
        if (p.late) h += '<div class="npa-note warn"><i class="fa-solid fa-clock-rotate-left"></i><span>' + p.late + ' entr' + (p.late === 1 ? 'y is' : 'ies are') + ' dated before this period but were not in an earlier return (posted late, or reversed after filing). They are included here.</span></div>';
        if (res.payable_balance < -0.004) h += '<div class="npa-note good"><i class="fa-solid fa-piggy-bank"></i><span>' + NPA.money(-res.payable_balance, sym) + ' VAT credit from earlier returns will reduce what you pay.</span></div>';
        h += '<div id="vrSched"></div>';
        prev.innerHTML = h;
        schedules(p, document.getElementById('vrSched'));
        document.getElementById('vrState').innerHTML = p.net_vat > 0.004 ? '<b style="color:#b91c1c">' + NPA.money(p.net_vat, sym) + ' due</b>' : (p.net_vat < -0.004 ? '<b style="color:#047857">' + NPA.money(-p.net_vat, sym) + ' credit</b>' : '<b>Nil return</b>');
      });
    }
    to.addEventListener('change', preview);
    NPA.bindForm(form, 'tax.vat.file', page, {
      posting: true, successTitle: 'Return filed',
      validate: function () {
        if (!last) return 'Wait for the return to be worked out, or fix the period.';
        // Filing clears the VAT ledgers: the first press asks, the second (within 6 seconds) files.
        var btn = form.querySelector('[type=submit]');
        if (!form.dataset.ok) {
          form.dataset.ok = '1'; btn.innerHTML = '<i class="fa-solid fa-circle-check"></i> Press again to file ' + NPA.money(last.net_vat, sym);
          document.getElementById('vrState').innerHTML = '<span style="color:#b45309">Check the figures: filing clears VAT Output and Input into VAT Payable.</span>';
          setTimeout(function () { delete form.dataset.ok; btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> File return'; }, 6000);
          return false;
        }
        delete form.dataset.ok;
      }
    });
    document.querySelectorAll('[data-vr-new]').forEach(function (b) { b.addEventListener('click', function () { NPA.modal('vrWrap', {title: 'Prepare VAT return', width: 1000}); preview(); }); });
  }

  var pf = document.getElementById('vpForm');
  function pay(id, no, max) {
    if (!pf) return;
    var amt = Math.max(Math.min(Number(max), balance), 0);
    pf.reset(); pf.return_id.value = id; pf.amount.value = NPA.moneyText(amt.toFixed(2), true);
    document.getElementById('vpSub').textContent = 'Paying ' + no + '. Dr VAT Payable · Cr the cash or bank ledger.';
    document.getElementById('vpMax').textContent = 'Due ' + NPA.money(max, sym) + (balance + .004 < Number(max) ? '; earlier credits reduce it to ' + NPA.money(balance, sym) : '');
    NPA.modal('vpWrap', {title: 'Pay VAT · ' + no, width: 620});
  }
  if (pf) NPA.bindForm(pf, 'tax.vat.pay', page, {posting: true, successTitle: 'VAT paid'});
  document.querySelectorAll('[data-pay]').forEach(function (b) { b.addEventListener('click', function () { pay(b.dataset.pay, b.dataset.no, b.dataset.max); }); });

  document.querySelectorAll('[data-view]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      e.preventDefault();
      NPA.post('tax.vat.get', {return_id: a.dataset.view}).then(function (res) {
        if (res.status !== 'success') return NPA.alert('error', 'Not available', res.message);
        var r = res.vat_return, h = '<div class="npa-kv"><div><small>Period</small><b>' + NPA.date(r.period_from) + ' – ' + NPA.date(r.period_to) + '</b></div><div><small>Status</small><b>' + NPA.esc(r.status) + '</b></div><div><small>Filed</small><b>' + NPA.esc((r.filed_at || '').slice(0, 10)) + ' · ' + NPA.esc(r.filed_by_name || r.filed_by || '') + '</b></div>' + (r.filing_ref ? '<div><small>Filing ref</small><b>' + NPA.esc(r.filing_ref) + '</b></div>' : '') + (r.voucher_no ? '<div><small>Settlement</small><b><a href="#" data-v="' + r.voucher_id + '">' + NPA.esc(r.voucher_no) + '</a></b></div>' : '') + '</div>';
        h += summary({sales_standard: +r.sales_standard, sales_zero: +r.sales_zero, sales_exempt: +r.sales_exempt, purchases_taxed: +r.purchases_taxed, output_vat: +r.output_vat, input_vat: +r.input_vat, net_vat: +r.net_vat});
        if (res.payments.length) h += '<div class="npa-note good"><i class="fa-solid fa-building-columns"></i><span>Payments: ' + res.payments.map(function (p) { return '<a href="#" data-v="' + p.voucher_id + '">' + NPA.esc(p.voucher_no) + '</a> ' + NPA.money(p.total, sym) + ' on ' + NPA.date(p.voucher_date) + (p.status !== 'Posted' ? ' (' + p.status.toLowerCase() + ')' : '') + (p.reference ? ' · ' + NPA.esc(p.reference) : ''); }).join('; ') + '</span></div>';
        if (r.notes) h += '<div class="npa-note"><i class="fa-solid fa-quote-left"></i><span>' + NPA.esc(r.notes) + '</span></div>';
        h += '<div id="vrSchedV"></div><div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:14px"><a class="npa-btn ghost" target="_blank" href="tax/print_vat_return.php?id=' + r.return_id + '"><i class="fa-solid fa-print"></i> Print</a>' +
          (res.can.reverse ? '<button class="npa-btn danger" type="button" data-a="rev"><i class="fa-solid fa-rotate-left"></i> Reverse return</button>' : '') + (res.can.pay ? '<button class="npa-btn gold" type="button" data-a="pay"><i class="fa-solid fa-building-columns"></i> Pay</button>' : '') + '</div>';
        var d = NPA.openDialog('VAT return', r.return_no, NPA.date(r.period_from) + ' – ' + NPA.date(r.period_to), h);
        schedules(res.position, d.querySelector('#vrSchedV'));
        d.querySelectorAll('[data-v]').forEach(function (x) { x.addEventListener('click', function (e) { e.preventDefault(); d.close(); NPA.view(x.dataset.v); }); });
        var bp = d.querySelector('[data-a=pay]'); if (bp) bp.addEventListener('click', function () { d.close(); pay(r.return_id, r.return_no, r.to_pay); });
        var br = d.querySelector('[data-a=rev]'); if (br) br.addEventListener('click', function () {
          d.close();
          if (r.voucher_id) NPA.cancel(r.voucher_id, r.return_no, page);
          else NPA.act('tax.vat.reopen', {return_id: r.return_id}, {reason: true, danger: true, title: 'Reopen ' + r.return_no + '?', text: 'The return is reversed and its period can be filed again.', button: 'Reopen', page: page, doneTitle: 'Reopened'});
        });
      });
    });
  });
}());
</script>
    <?php
    acc_end();
}

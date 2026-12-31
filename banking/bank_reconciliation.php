<?php

declare(strict_types=1);

// Banking: Bank Reconciliation (Tally "Bank Reconciliation"). Give each entry on a bank ledger the date it appeared on
// the bank statement; what is left shows why the books and the bank differ. Statements can be imported (CSV) and
// matched automatically.

require_once __DIR__ . '/bank_lib.php';

if (acc_page_start($pdo, 'bank_reconciliation')) {
    $company = acc_company($pdo);

    if (!$company) {
        acc_hero('bank_reconciliation', 'Bank <em>reconciliation</em>', 'Match the books to the bank statement.', null);
        acc_need_company();
        acc_end();
        return;
    }

    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $canReconcile = acc_allowed($pdo, 'banking.reconciliation.reconcile');
    $canImport = acc_allowed($pdo, 'banking.statements.import');
    $asAt = acc_valid_date((string) ($_GET['as_at'] ?? '')) ?? date('Y-m-d');
    $banks = bank_accounts($pdo, $cid, $asAt);
    $accountId = (int) ($_GET['account'] ?? 0);
    if (!isset($banks[$accountId])) $accountId = (int) (array_key_first($banks) ?? 0);

    if (!$banks) {
        acc_hero('bank_reconciliation', 'Bank <em>reconciliation</em>', 'Match the books to the bank statement.', $company);
        ?>
<div class="npa-card" style="margin-top:20px"><div class="npa-empty"><i class="fa-solid fa-building-columns"></i><b>No bank ledger yet</b><span>Create a ledger under Bank Accounts in the Chart of Accounts, e.g. "GTBank Current 0123".</span>
  <a class="npa-btn" href="#" data-load-page="accounting/chart_of_accounts.php" style="margin-top:8px"><i class="fa-solid fa-sitemap"></i> Chart of accounts</a></div></div>
        <?php
        acc_end();
        return;
    }

    $reco = bank_reconciliation($pdo, $company, $accountId, $asAt, date('Y-m-d', strtotime($asAt . ' -45 days')));
    $unmatched = bank_unmatched_statement($pdo, $cid, $accountId);
    $openById = [];
    foreach ($reco['open'] as $l) {
        $openById[] = ['line_id' => (int) $l['line_id'], 'no' => $l['voucher_no'], 'date' => $l['voucher_date'], 'amount' => round((float) $l['debit'] - (float) $l['credit'], 2), 'party' => $l['party'] ?: ($l['narration'] ?: '')];
    }
    $lockedUntil = (string) ($company['locked_until'] ?? '');

    acc_hero('bank_reconciliation', 'Bank <em>reconciliation</em>',
        'Tick off each entry when it shows on the bank statement by giving it the bank date. Whatever is left explains the difference between your books and the bank.',
        $company,
        [
            ['icon' => 'fa-book', 'label' => 'Balance as per books', 'value' => acc_drcr($reco['books'], $sym), 'note' => acc_date($asAt)],
            ['icon' => 'fa-arrow-down', 'label' => 'Deposits not yet in bank', 'value' => acc_money($reco['not_credited'], $sym)],
            ['icon' => 'fa-arrow-up', 'label' => 'Payments not yet out', 'value' => acc_money($reco['not_debited'], $sym)],
            ['icon' => 'fa-building-columns', 'label' => 'Balance as per bank', 'value' => acc_drcr($reco['bank'], $sym), 'tone' => 'good', 'note' => count($reco['open']) . ' entr' . (count($reco['open']) === 1 ? 'y' : 'ies') . ' not reconciled'],
        ]
    );
    ?>
<style>
  .bk-sum{display:grid;gap:8px;padding:6px 0}
  .bk-sum div{display:flex;justify-content:space-between;gap:10px;font-size:13.5px}
  .bk-sum .tot{padding-top:10px;border-top:1px dashed #cbd5e1;font-weight:800;font-size:15px}
  .bk-diff{margin-top:12px;padding:10px 12px;border-radius:12px;font-size:13px;font-weight:600}
  .bk-diff.good{background:#ecfdf5;color:#047857}.bk-diff.bad{background:#fef2f2;color:#b91c1c}
  .npa-table td input[type=date]{height:36px!important;width:150px!important;font-size:13px!important}
  .bk-drop{display:grid;place-items:center;gap:6px;padding:20px;border:2px dashed #c7cbe8;border-radius:16px;text-align:center;color:#64748b;cursor:pointer}
  .bk-drop:hover{border-color:#5b57f2;color:#4338ca}
</style>

<section class="npa-card" style="margin-top:20px">
  <div class="npa-card-h"><div><h2>Reconcile</h2><p>Choose the bank ledger and the statement date.</p></div>
    <form class="npa-toolbar" id="bkFilter" data-no-ajax="true">
      <select name="account"><?php foreach ($banks as $b) : ?><option value="<?= (int) $b['account_id'] ?>"<?= (int) $b['account_id'] === $accountId ? ' selected' : '' ?>><?= e($b['code'] . ' · ' . $b['name']) ?></option><?php endforeach; ?></select>
      <input type="date" name="as_at" value="<?= e($asAt) ?>" title="Statement date">
      <button class="npa-btn ghost sm" type="submit"><i class="fa-solid fa-filter"></i> Show</button></form></div>
  <div class="npa-grid two" style="margin-top:0;padding:18px 22px">
    <div>
      <h3 style="font-size:14px;margin-bottom:8px">Not yet reconciled <span class="muted" style="font-weight:500">(<?= count($reco['open']) ?>)</span></h3>
      <?php if (!$reco['open']) : ?>
        <div class="npa-note good"><i class="fa-solid fa-circle-check"></i><span>Every entry up to <?= e(acc_date($asAt)) ?> has a bank date. The books agree with the bank.</span></div>
      <?php else : ?>
      <form id="bkForm" data-no-ajax="true" autocomplete="off"><?= csrf_field() ?>
        <?php if ($canReconcile) : ?><div class="npa-toolbar" style="margin-bottom:10px">
          <label class="npa-check"><input type="checkbox" id="bkAll"> Select all</label>
          <input type="date" id="bkBulkDate" value="<?= e($asAt) ?>" title="Bank date for the selected entries">
          <button class="npa-btn ghost sm" type="button" id="bkBulk"><i class="fa-solid fa-calendar-check"></i> Set date on selected</button>
          <input name="statement_ref" maxlength="100" placeholder="Statement ref (optional)" style="min-width:180px">
        </div><?php endif; ?>
        <div class="npa-table-wrap"><table class="npa-table" id="bkOpen">
          <thead><tr><?php if ($canReconcile) : ?><th style="width:32px"></th><?php endif; ?><th>Date</th><th>Voucher</th><th>Particulars</th><th class="r">Deposit</th><th class="r">Withdrawal</th><th>Bank date</th></tr></thead>
          <tbody>
          <?php foreach ($reco['open'] as $l) : ?>
            <tr data-line="<?= (int) $l['line_id'] ?>" data-date="<?= e($l['voucher_date']) ?>">
              <?php if ($canReconcile) : ?><td><input type="checkbox" class="bk-pick" style="width:16px;height:16px"></td><?php endif; ?>
              <td class="num"><?= e(acc_date($l['voucher_date'])) ?></td>
              <td><a href="#" data-view="<?= (int) $l['voucher_id'] ?>"><span class="npa-code"><?= e($l['voucher_no']) ?></span></a><?= $l['reference'] ? '<div class="muted" style="font-size:11.5px">' . e($l['reference']) . '</div>' : '' ?></td>
              <td><?= e((string) ($l['party'] ?: '')) ?><div class="muted" style="font-size:11.5px"><?= e(mb_strimwidth((string) ($l['narration'] ?? ''), 0, 70, '…')) ?></div></td>
              <td class="r num"><?= (float) $l['debit'] ? e(acc_money($l['debit'], $sym)) : '' ?></td>
              <td class="r num"><?= (float) $l['credit'] ? e(acc_money($l['credit'], $sym)) : '' ?></td>
              <td><?php if ($canReconcile) : ?><input type="date" class="bk-date" min="<?= e(max($l['voucher_date'], $lockedUntil ? date('Y-m-d', strtotime($lockedUntil . ' +1 day')) : '')) ?>" max="<?= e(date('Y-m-d')) ?>"><?php else : ?><span class="muted">—</span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
        <?php if ($canReconcile) : ?><div style="display:flex;justify-content:flex-end;margin-top:12px"><button class="npa-btn gold" type="submit"><i class="fa-solid fa-check-double"></i> Save bank dates</button></div><?php endif; ?>
      </form>
      <?php endif; ?>
      <?php if ($reco['skipped_pairs']) : ?><p class="muted" style="font-size:12px;margin-top:8px"><?= (int) $reco['skipped_pairs'] ?> reversed entr<?= $reco['skipped_pairs'] === 1 ? 'y is' : 'ies are' ?> left out: each was cancelled by its reversal before reaching the bank.</p><?php endif; ?>
    </div>

    <div>
      <div class="npa-summary">
        <div class="top"><small>Reconciliation statement</small><h3><?= e($reco['account']['name']) ?></h3><p>As at <?= e(acc_date($asAt)) ?></p></div>
        <div class="lines">
          <div class="ln"><span>Balance as per books</span><b><?= e(acc_drcr($reco['books'], $sym)) ?></b></div>
          <div class="ln"><span>Less: deposits not yet credited by bank</span><b>-<?= e(acc_money($reco['not_credited'], $sym)) ?></b></div>
          <div class="ln"><span>Add: payments not yet debited by bank</span><b>+<?= e(acc_money($reco['not_debited'], $sym)) ?></b></div>
          <div class="ln total"><span>Balance as per bank</span><b><?= e(acc_drcr($reco['bank'], $sym)) ?></b></div>
        </div>
        <div class="foot">
          <label style="display:block;color:rgba(226,230,255,.7);font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;margin-bottom:6px">Closing balance on your bank statement</label>
          <input id="bkStmtBal" data-money inputmode="decimal" placeholder="0.00" style="background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.2);color:#fff;text-align:right">
          <div id="bkDiff" class="msg" style="color:#c7cbe0"></div>
        </div>
      </div>
      <?php if ($reco['cleared']) : ?>
      <div class="npa-card" style="margin-top:16px">
        <div class="npa-card-h"><div><h2 style="font-size:14.5px">Reconciled lately</h2><p>Bank dates from <?= e(acc_date(date('Y-m-d', strtotime($asAt . ' -45 days')))) ?></p></div></div>
        <div class="npa-table-wrap" style="max-height:340px;overflow:auto"><table class="npa-table"><tbody>
          <?php foreach (array_slice($reco['cleared'], 0, 60) as $l) : ?>
            <tr><td><span class="npa-code"><?= e($l['voucher_no']) ?></span><div class="muted" style="font-size:11.5px">Bank <?= e(acc_date($l['cleared_date'])) ?></div></td>
              <td class="r num"><?= e(acc_money((float) $l['debit'] - (float) $l['credit'], $sym)) ?></td>
              <td><?php if ($canReconcile && (!$lockedUntil || $l['cleared_date'] > $lockedUntil)) : ?><button class="npa-btn ghost sm icon" type="button" title="Remove bank date" data-unclear="<?= (int) $l['line_id'] ?>" data-no="<?= e($l['voucher_no']) ?>"><i class="fa-solid fa-rotate-left"></i></button><?php endif; ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if ($canImport || $unmatched) : ?>
<div class="npa-grid half">
  <?php if ($canImport) : ?>
  <section class="npa-card">
    <div class="npa-card-h"><div><h2>Import a bank statement</h2><p>CSV from internet banking. Matching entries get their bank date automatically.</p></div></div>
    <div class="npa-card-b">
      <form id="bkImport" data-no-ajax="true" enctype="multipart/form-data"><?= csrf_field() ?>
        <input type="hidden" name="account_id" value="<?= $accountId ?>">
        <label class="bk-drop"><i class="fa-solid fa-file-csv" style="font-size:24px"></i><b id="bkFileName">Choose the statement file (.csv)</b><span style="font-size:12px">Columns: Date, Description, and Amount (or Debit and Credit)</span>
          <input type="file" name="statement" accept=".csv,.txt,text/csv" hidden></label>
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:12px">
          <span class="muted" style="font-size:12px">Into <b><?= e($reco['account']['name']) ?></b>. Lines already imported are skipped.</span>
          <button class="npa-btn" type="submit"><i class="fa-solid fa-upload"></i> Import</button></div>
      </form>
      <div class="npa-note" style="margin-top:14px"><i class="fa-solid fa-circle-info"></i><span>A match needs the same amount, in the same direction, with the book date up to 15 days before (or 3 days after) the bank date. Dates like 05/10/2026, 2026-10-05 and 05-Oct-26 are read.</span></div>
    </div>
  </section>
  <?php endif; ?>
  <section class="npa-card">
    <div class="npa-card-h"><div><h2>On the statement, not matched <span class="muted" style="font-weight:500">(<?= count($unmatched) ?>)</span></h2><p>Bank charges, interest or transfers you have not recorded yet.</p></div></div>
    <?php if (!$unmatched) : ?>
      <div class="npa-empty"><i class="fa-solid fa-circle-check"></i><b>Nothing waiting</b><span>Every imported line is matched to an entry in the books.</span></div>
    <?php else : ?>
    <div class="npa-table-wrap"><table class="npa-table"><thead><tr><th>Bank date</th><th>Description</th><th class="r">Amount</th><th>Match to</th><th></th></tr></thead><tbody>
      <?php foreach ($unmatched as $sl) : $cands = array_filter($openById, static fn ($o) => abs($o['amount'] - (float) $sl['amount']) < 0.005); ?>
        <tr><td class="num"><?= e(acc_date($sl['txn_date'])) ?></td><td><?= e((string) ($sl['description'] ?? '')) ?></td>
          <td class="r num strong" style="color:<?= (float) $sl['amount'] < 0 ? '#b91c1c' : '#047857' ?>"><?= e(acc_money($sl['amount'], $sym)) ?></td>
          <td><?php if ($cands && $canReconcile) : ?><select data-cand="<?= (int) $sl['stmt_line_id'] ?>" style="height:34px!important;min-width:150px"><?php foreach ($cands as $cnd) : ?><option value="<?= $cnd['line_id'] ?>"><?= e($cnd['no'] . ' · ' . acc_date($cnd['date'])) ?></option><?php endforeach; ?></select><?php else : ?><span class="muted" style="font-size:12px">No entry of this amount. Record it as a journal.</span><?php endif; ?></td>
          <td><div class="npa-row-actions">
            <?php if ($cands && $canReconcile) : ?><button class="npa-btn sm" type="button" data-match="<?= (int) $sl['stmt_line_id'] ?>">Match</button><?php endif; ?>
            <?php if ($canImport) : ?><button class="npa-btn ghost sm icon" type="button" title="Remove" data-rmline="<?= (int) $sl['stmt_line_id'] ?>"><i class="fa-solid fa-trash"></i></button><?php endif; ?>
          </div></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php if (acc_allowed($pdo, 'finance.journals.post')) : ?><div style="padding:12px 22px"><a class="npa-btn ghost sm" href="#" data-load-page="accounting/journal.php"><i class="fa-solid fa-book"></i> Record bank charges or interest (Journal)</a></div><?php endif; ?>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>

<script>
(function () {
  var page = 'banking/bank_reconciliation.php', sym = <?= json_encode($sym) ?>, bankBal = <?= json_encode($reco['bank']) ?>, params = {account: <?= $accountId ?>, as_at: <?= json_encode($asAt) ?>};
  document.getElementById('bkFilter').addEventListener('submit', function (e) { e.preventDefault(); NPA.reload(page, {account: this.account.value, as_at: this.as_at.value}); });
  document.querySelectorAll('[data-view]').forEach(function (b) { b.addEventListener('click', function (e) { e.preventDefault(); NPA.view(b.dataset.view); }); });
  var stmt = document.getElementById('bkStmtBal'), diff = document.getElementById('bkDiff');
  stmt.addEventListener('input', function () {
    var v = parseFloat(stmt.value.replace(/,/g, ''));
    if (!isFinite(v)) { diff.textContent = ''; return; }
    var d = Math.round((v - bankBal) * 100) / 100;
    diff.innerHTML = Math.abs(d) < .005 ? '<span style="color:#7ef0c2"><i class="fa-solid fa-circle-check"></i> Agrees with the bank statement.</span>' : '<span style="color:#ffb4ac"><i class="fa-solid fa-triangle-exclamation"></i> Differs by ' + NPA.money(d, sym) + '. Look for entries missing from the books or wrong bank dates.</span>';
  });

  var form = document.getElementById('bkForm');
  if (form && form.querySelector('.bk-date')) {
    var all = document.getElementById('bkAll');
    all.addEventListener('change', function () { form.querySelectorAll('.bk-pick').forEach(function (c) { c.checked = all.checked; }); });
    document.getElementById('bkBulk').addEventListener('click', function () {
      var d = document.getElementById('bkBulkDate').value, n = 0;
      form.querySelectorAll('tr[data-line]').forEach(function (tr) { if (tr.querySelector('.bk-pick').checked) { tr.querySelector('.bk-date').value = d < tr.dataset.date ? tr.dataset.date : d; n++; } });
      if (!n) NPA.alert('info', 'Nothing selected', 'Tick the entries that appear on the statement first.');
    });
    NPA.bindForm(form, 'bank.clear', page, {
      successTitle: 'Reconciled', sound: true,
      extend: function (data) {
        form.querySelectorAll('tr[data-line]').forEach(function (tr) { var d = tr.querySelector('.bk-date').value; if (d) { data.append('line_id[]', tr.dataset.line); data.append('cleared_date[]', d); } });
      },
      validate: function () { var any = false, bad = null; form.querySelectorAll('tr[data-line]').forEach(function (tr) { var d = tr.querySelector('.bk-date').value; if (d) { any = true; if (d < tr.dataset.date) bad = 'A bank date cannot be before the voucher date.'; } }); return bad || (any ? undefined : 'Enter the bank date of at least one entry.'); },
      onSuccess: function () { NPA.reload(page, params); }
    });
  }
  document.querySelectorAll('[data-unclear]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('bank.clear', {'line_id[]': b.dataset.unclear, 'cleared_date[]': ''}, {title: 'Remove the bank date of ' + b.dataset.no + '?', text: 'It goes back to the list of entries not yet reconciled.', button: 'Remove', sound: false, doneTitle: 'Removed', onSuccess: function () { NPA.reload(page, params); }}); });
  });
  document.querySelectorAll('[data-match]').forEach(function (b) {
    b.addEventListener('click', function () {
      var sel = document.querySelector('[data-cand="' + b.dataset.match + '"]');
      NPA.post('bank.match', {stmt_line_id: b.dataset.match, line_id: sel.value}).then(function (res) { if (res.status !== 'success') return NPA.alert('error', 'Not matched', res.message); NPA.chime(); NPA.alert('success', 'Matched', res.message); NPA.reload(page, params); });
    });
  });
  document.querySelectorAll('[data-rmline]').forEach(function (b) {
    b.addEventListener('click', function () { NPA.act('bank.stmt.remove', {stmt_line_id: b.dataset.rmline}, {title: 'Remove this statement line?', text: 'Only the imported line is removed; nothing in the books changes.', button: 'Remove', sound: false, doneTitle: 'Removed', onSuccess: function () { NPA.reload(page, params); }}); });
  });
  var imp = document.getElementById('bkImport');
  if (imp) {
    var file = imp.querySelector('[type=file]');
    file.addEventListener('change', function () { document.getElementById('bkFileName').textContent = file.files[0] ? file.files[0].name : 'Choose the statement file (.csv)'; });
    NPA.bindForm(imp, 'bank.import', page, {successTitle: 'Statement imported', sound: true, validate: function () { return file.files.length ? undefined : 'Choose the statement file first.'; }, onSuccess: function () { NPA.reload(page, params); }});
  }
}());
</script>
    <?php
    acc_end();
}

<?php

declare(strict_types=1);

/*
 * NextPrime home dashboard (2026-10-17). Replaces the TailAdmin demo (build/landingPage.php) with live figures from
 * the books of the company the user is working in (np_* tables, same rules as the Accounting module):
 *   sales / receipts this month (Posted vouchers), cash & bank balance, owed by customers and overdue (ageing),
 *   expenses this month (live lines on expense ledgers), 6-month sales vs receipts, recent vouchers, top debtors,
 *   reconciliation status, quick actions (by permission) and a getting-started checklist.
 * Staff without Accounting permissions get a welcome with their own menu areas and the User Manual, no figures.
 * Rendered by landingPage.php (landing_home_html) for the "__home" page.
 */

require_once __DIR__ . '/../accounting/acc_lib.php';

$staffId = (string) current_staff_id();
$me = current_staff($pdo);
$firstName = ucwords(strtolower(trim(explode(' ', trim((string) ($me['staffname'] ?? $me['username'] ?? 'there')))[0]))) ?: 'there';
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$hasAccounting = acc_can_any($pdo);
$company = $hasAccounting ? acc_company($pdo) : null;
$locked = $hasAccounting ? acc_locked_company() : null;

acc_assets();
$today = date('Y-m-d');
$monthStart = date('Y-m-01');

$data = null;
if ($company) {
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $live = ACC_LIVE;

    $sum = function (string $type) use ($pdo, $cid, $monthStart, $today): array {
        $st = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total), 0) FROM np_voucher WHERE company_id = ? AND voucher_type = ? AND status = 'Posted' AND voucher_date BETWEEN ? AND ?");
        $st->execute([$cid, $type, $monthStart, $today]);
        return $st->fetch(PDO::FETCH_NUM);
    };
    [$salesCount, $salesTotal] = $sum('Sales');
    [$rcptCount, $rcptTotal] = $sum('Receipt');

    $accounts = acc_accounts($pdo, $cid, $today);
    $cashBank = 0.0;
    foreach (acc_cash_bank_accounts($pdo, $cid) as $cb) {
        $cashBank += (float) ($accounts[(int) $cb['account_id']]['balance'] ?? 0);
    }

    $exp = $pdo->prepare("SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM np_voucher_line l
        JOIN np_voucher v ON v.voucher_id = l.voucher_id AND v.status IN $live
        JOIN np_account a ON a.account_id = l.account_id JOIN np_account_group g ON g.group_id = a.group_id
        WHERE l.company_id = ? AND g.nature = 'Expense' AND v.voucher_date BETWEEN ? AND ?");
    $exp->execute([$cid, $monthStart, $today]);
    $expenses = (float) $exp->fetchColumn();

    $ageing = acc_ageing($pdo, $cid, $today);
    $owed = 0.0;
    $overdue = 0.0;
    $openCount = 0;
    foreach ($ageing as $a) {
        $owed += $a['total'];
        $overdue += $a['total'] - $a['current'];
        $openCount += $a['count'];
    }

    // Last 6 months: sales invoiced vs money received.
    $months = [];
    for ($i = 5; $i >= 0; $i--) {
        $k = date('Y-m', strtotime(date('Y-m-01') . " -$i month"));
        $months[$k] = ['label' => date('M', strtotime($k . '-01')), 'sales' => 0.0, 'receipts' => 0.0];
    }
    $series = $pdo->prepare("SELECT DATE_FORMAT(voucher_date, '%Y-%m') ym, voucher_type, SUM(total) FROM np_voucher
        WHERE company_id = ? AND status = 'Posted' AND voucher_type IN ('Sales', 'Receipt') AND voucher_date >= ? GROUP BY ym, voucher_type");
    $series->execute([$cid, array_key_first($months) . '-01']);
    foreach ($series->fetchAll(PDO::FETCH_NUM) as [$ym, $type, $total]) {
        if (isset($months[$ym])) {
            $months[$ym][$type === 'Sales' ? 'sales' : 'receipts'] = (float) $total;
        }
    }

    $recent = $pdo->prepare('SELECT v.voucher_id, v.voucher_type, v.voucher_no, v.voucher_date, v.total, v.status, c.name AS customer FROM np_voucher v
        LEFT JOIN np_customer c ON c.customer_id = v.customer_id WHERE v.company_id = ? ORDER BY v.voucher_id DESC LIMIT 7');
    $recent->execute([$cid]);

    $counts = $pdo->prepare("SELECT (SELECT COUNT(*) FROM np_customer WHERE company_id = :c1),
        (SELECT COUNT(*) FROM np_voucher WHERE company_id = :c2 AND voucher_type = 'Sales'),
        (SELECT COUNT(*) FROM np_voucher WHERE company_id = :c3 AND voucher_type = 'Receipt'),
        (SELECT COUNT(*) FROM np_account WHERE company_id = :c4 AND (opening_balance <> 0 OR system_key IS NULL))");
    $counts->execute(['c1' => $cid, 'c2' => $cid, 'c3' => $cid, 'c4' => $cid]);
    [$nCustomers, $nInvoices, $nReceipts, $nSetupLedgers] = array_map('intval', $counts->fetch(PDO::FETCH_NUM));

    $checks = acc_trial_balance($pdo, $company, acc_fy_start_for($company, $today), $today);
    $tbOk = abs($checks['totals']['closing_dr'] - $checks['totals']['closing_cr']) < 0.01;
    $recon = acc_reconcile($pdo, $cid, $today);
    $reconOk = count(array_filter($recon, static fn ($c) => $c[1]));

    $data = compact('sym', 'salesCount', 'salesTotal', 'rcptCount', 'rcptTotal', 'cashBank', 'expenses', 'ageing', 'owed', 'overdue', 'openCount',
        'months', 'nCustomers', 'nInvoices', 'nReceipts', 'nSetupLedgers', 'tbOk', 'recon', 'reconOk');
    $data['recent'] = $recent->fetchAll();
}

$quick = [];
foreach ([
    ['sales_invoice', 'accounting/sales_invoice.php', 'fa-file-invoice', 'New invoice', 'Bill a customer'],
    ['receipts', 'accounting/receipts.php', 'fa-hand-holding-dollar', 'New receipt', 'Money received'],
    ['purchase_orders', 'procurement/purchase_orders.php', 'fa-file-signature', 'Purchase order', 'Order from a supplier'],
    ['goods_receipts', 'procurement/goods_receipts.php', 'fa-dolly', 'Receive goods', 'Stock arrives'],
    ['stock_summary', 'inventory/stock_summary.php', 'fa-boxes-stacked', 'Stock summary', 'What is on hand'],
    ['bank_reconciliation', 'banking/bank_reconciliation.php', 'fa-building-columns', 'Bank reconciliation', 'Books vs bank'],
    ['journal', 'accounting/journal.php', 'fa-book', 'Journal', 'Adjustments & expenses'],
    ['customers', 'accounting/customers.php', 'fa-user-plus', 'Customers', 'Add or edit customers'],
    ['trial_balance', 'accounting/trial_balance.php', 'fa-scale-balanced', 'Trial balance', 'Check the books'],
    ['chart', 'accounting/chart_of_accounts.php', 'fa-sitemap', 'Chart of accounts', 'Ledgers & groups'],
] as [$step, $path, $icon, $label, $sub]) {
    if ($hasAccounting && acc_can($pdo, $step)) {
        $quick[] = [$path, $icon, $label, $sub];
    }
}
$money = static fn ($v) => acc_money($v, $data['sym'] ?? '₦');
?>
<style>
.npd{padding:20px clamp(14px,2.2vw,28px) 40px}
.npd-hero{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px}
.npd-hero h1{margin:4px 0 2px;font-size:clamp(22px,2.4vw,30px)}
.npd-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.npd-chip{display:inline-flex;align-items:center;gap:7px;padding:5px 11px;border-radius:999px;background:rgba(255,255,255,.1);color:#fff;font-size:12px;font-weight:600;border:1px solid rgba(255,255,255,.14)}
.npd-chip.good i{color:#7ef0c2}.npd-chip.bad i{color:#ffb4ac}
.npd-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:18px}
.npd-kpi{position:relative;overflow:hidden;padding:16px 18px;border:1px solid var(--line);border-radius:18px;background:var(--card);box-shadow:0 1px 2px rgba(15,23,42,.04),0 10px 26px rgba(15,23,42,.05)}
.npd-kpi i.ic{display:grid;place-items:center;width:38px;height:38px;border-radius:12px;font-size:15px;margin-bottom:10px}
.npd-kpi small{display:block;color:var(--muted);font-size:11.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
.npd-kpi strong{display:block;margin-top:3px;font-family:var(--display);font-size:22px;font-weight:800;letter-spacing:-.02em;font-variant-numeric:tabular-nums}
.npd-kpi span{display:block;margin-top:2px;color:var(--muted);font-size:12px}
.npd-kpi.c1 i.ic{background:#eef0ff;color:#4f46e5}.npd-kpi.c2 i.ic{background:#ecfdf5;color:#059669}.npd-kpi.c3 i.ic{background:#ecfeff;color:#0891b2}
.npd-kpi.c4 i.ic{background:#fff7ed;color:#c2410c}.npd-kpi.c5 i.ic{background:#fef2f2;color:#dc2626}.npd-kpi.c6 i.ic{background:#f5f3ff;color:#7c3aed}
.npd-kpi.alert strong{color:#dc2626}
.npd-grid{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(300px,1fr);gap:18px;margin-top:18px;align-items:start}
.npd-chart{padding:8px 22px 18px}
.npd-chart svg{display:block;width:100%;height:auto}
.npd-legend{display:flex;gap:16px;color:var(--muted);font-size:12.5px}.npd-legend i{display:inline-block;width:10px;height:10px;margin-right:6px;border-radius:3px;vertical-align:-1px}
.npd-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;padding:16px 18px 18px}
.npd-act{display:flex;align-items:center;gap:11px;padding:12px;border:1px solid var(--line);border-radius:14px;background:var(--card);color:var(--ink);text-decoration:none;transition:border-color .15s,transform .15s}
.npd-act:hover{border-color:#c9cbf5;transform:translateY(-1px)}
.npd-act i{display:grid;place-items:center;flex:0 0 36px;width:36px;height:36px;border-radius:11px;background:linear-gradient(135deg,#eef0ff,#f5f3ff);color:#4f46e5;font-size:14px}
.npd-act b{display:block;font-size:13.5px}.npd-act small{display:block;color:var(--muted);font-size:11.5px}
.npd-steps{margin:0;padding:6px 18px 16px;list-style:none}
.npd-steps li{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px dashed var(--line);font-size:13.5px}
.npd-steps li:last-child{border-bottom:0}
.npd-steps li i{display:grid;place-items:center;flex:0 0 24px;width:24px;height:24px;border-radius:50%;font-size:11px;background:#f1f5f9;color:#94a3b8}
.npd-steps li.done i{background:#059669;color:#fff}.npd-steps li.done span{color:var(--muted);text-decoration:line-through}
.npd-steps a{margin-left:auto;font-size:12.5px;font-weight:600;color:#4f46e5;text-decoration:none}
.npd-progress{height:6px;margin:0 18px;border-radius:6px;background:#eef0f6;overflow:hidden}.npd-progress b{display:block;height:100%;border-radius:6px;background:linear-gradient(90deg,#5b57f2,#22c55e)}
.npd-feed{margin:0;padding:0;list-style:none}
.npd-feed li{display:flex;align-items:center;gap:12px;padding:11px 20px;border-bottom:1px solid #f0f2f7}
.npd-feed li:last-child{border-bottom:0}
.npd-feed .dot{display:grid;place-items:center;flex:0 0 34px;width:34px;height:34px;border-radius:11px;font-size:13px}
.npd-feed .t-Sales{background:#eef0ff;color:#4f46e5}.npd-feed .t-Receipt{background:#ecfdf5;color:#059669}.npd-feed .t-Journal{background:#f1f5f9;color:#475569}.npd-feed .t-Reversal{background:#fff7ed;color:#c2410c}
.npd-feed b{display:block;font-size:13.5px}.npd-feed small{display:block;color:var(--muted);font-size:12px}
.npd-feed .amt{margin-left:auto;text-align:right;font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}
.npd-bar{height:6px;margin-top:5px;border-radius:6px;background:#eef0f6;overflow:hidden}.npd-bar b{display:block;height:100%;background:linear-gradient(90deg,#f59e0b,#dc2626)}
.npd-welcome{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;padding:18px}
.dark .npd-steps li i{background:#1e2440}.dark .npd-progress,.dark .npd-bar{background:#1e2440}
@media(max-width:1100px){.npd-grid{grid-template-columns:minmax(0,1fr)}.npd-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.npd-actions,.npd-kpis{grid-template-columns:minmax(0,1fr)}}
</style>
<div class="npa npd">
  <section class="npa-hero">
    <div class="npd-hero">
      <div>
        <div class="npa-crumb"><i class="fa-solid fa-diamond"></i> Dashboard · <?= e(date('l, j F Y')) ?></div>
        <h1><?= e($greeting) ?>, <em><?= e($firstName) ?></em></h1>
        <p class="lead"><?= $company ? 'Here is how ' . e($company['name']) . ' stands today.' : ($locked ? e($locked['name']) . ' is locked. Unlock it to see its figures.' : ($hasAccounting ? 'Create your first company to start keeping your books.' : 'Welcome to NextPrime ERP Suite.')) ?></p>
        <?php if ($data) : ?>
        <div class="npd-chips">
          <span class="npd-chip <?= $data['tbOk'] ? 'good' : 'bad' ?>"><i class="fa-solid <?= $data['tbOk'] ? 'fa-scale-balanced' : 'fa-triangle-exclamation' ?>"></i> Trial balance <?= $data['tbOk'] ? 'agrees' : 'does not agree' ?></span>
          <span class="npd-chip <?= $data['reconOk'] === count($data['recon']) ? 'good' : 'bad' ?>"><i class="fa-solid fa-clipboard-check"></i> Reconciliation <?= $data['reconOk'] ?>/<?= count($data['recon']) ?></span>
          <span class="npd-chip"><i class="fa-solid fa-file-invoice"></i> <?= (int) $data['openCount'] ?> open invoice<?= $data['openCount'] === 1 ? '' : 's' ?></span>
        </div>
        <?php endif; ?>
      </div>
      <?php if ($company) : $f = acc_fmt(); ?>
        <script>NPA.setFmt(<?= json_encode(['dec' => $f['dec'], 'millions' => $f['millions'], 'suffix' => $f['suffix'], 'space' => $f['space']]) ?>);</script>
        <span class="npa-company"><b><?= e(strtoupper(mb_substr((string) $company['name'], 0, 1))) ?></b><span><?= e($company['name']) ?><small><?= e($company['currency_code']) ?> · FY from <?= e(date('j M', strtotime((string) $company['fy_start']))) ?></small></span></span>
      <?php endif; ?>
    </div>
  </section>

<?php if ($locked) : acc_unlock_box($locked);

elseif ($hasAccounting && !$company) : ?>
  <div class="npa-card" style="margin-top:18px"><div class="npa-empty"><i class="fa-solid fa-building"></i><b>No company yet</b>
    <span>Every ledger, customer and invoice belongs to a company. Create yours first; NextPrime sets up a standard chart of accounts for it.</span>
    <?php if (acc_can($pdo, 'company')) : ?><a class="npa-btn" href="landingPage.php?landing_page=accounting%2Fcompany.php" data-load-page="accounting/company.php" style="margin-top:8px"><i class="fa-solid fa-plus"></i> Create company</a><?php endif; ?></div></div>

<?php elseif ($data) :
    $max = 1.0;
    foreach ($data['months'] as $m) {
        $max = max($max, $m['sales'], $m['receipts']);
    }
    $steps = [
        ['Create your company', true, 'accounting/company.php'],
        ['Add opening balances or your own ledgers', $data['nSetupLedgers'] > 0, 'accounting/chart_of_accounts.php'],
        ['Add your first customer', $data['nCustomers'] > 0, 'accounting/customers.php'],
        ['Raise your first sales invoice', $data['nInvoices'] > 0, 'accounting/sales_invoice.php'],
        ['Record your first customer receipt', $data['nReceipts'] > 0, 'accounting/receipts.php'],
    ];
    $stepsDone = count(array_filter($steps, static fn ($s) => $s[1]));
    ?>
  <div class="npd-kpis">
    <div class="npd-kpi c1"><i class="ic fa-solid fa-chart-line"></i><small>Sales this month</small><strong><?= e($money($data['salesTotal'])) ?></strong><span><?= (int) $data['salesCount'] ?> invoice<?= (int) $data['salesCount'] === 1 ? '' : 's' ?> since <?= e(date('j M', strtotime($monthStart))) ?></span></div>
    <div class="npd-kpi c2"><i class="ic fa-solid fa-hand-holding-dollar"></i><small>Received this month</small><strong><?= e($money($data['rcptTotal'])) ?></strong><span><?= (int) $data['rcptCount'] ?> receipt<?= (int) $data['rcptCount'] === 1 ? '' : 's' ?></span></div>
    <div class="npd-kpi c3"><i class="ic fa-solid fa-building-columns"></i><small>Cash &amp; bank</small><strong><?= e($money($data['cashBank'])) ?></strong><span>Balance today</span></div>
    <div class="npd-kpi c4"><i class="ic fa-solid fa-users"></i><small>Owed by customers</small><strong><?= e($money($data['owed'])) ?></strong><span><?= count($data['ageing']) ?> customer<?= count($data['ageing']) === 1 ? '' : 's' ?> with open invoices</span></div>
    <div class="npd-kpi c5<?= $data['overdue'] > 0 ? ' alert' : '' ?>"><i class="ic fa-solid fa-clock"></i><small>Overdue</small><strong><?= e($money($data['overdue'])) ?></strong><span><?= $data['overdue'] > 0 ? 'Past the due date: follow up' : 'Nothing overdue' ?></span></div>
    <div class="npd-kpi c6"><i class="ic fa-solid fa-receipt"></i><small>Expenses this month</small><strong><?= e($money($data['expenses'])) ?></strong><span>Rent, salaries, discounts…</span></div>
  </div>

  <div class="npd-grid">
    <section class="npa-card">
      <div class="npa-card-h"><div><h2>Sales vs receipts</h2><p>Invoiced and received, last 6 months.</p></div>
        <div class="npd-legend"><span><i style="background:#5b57f2"></i>Sales</span><span><i style="background:#22c55e"></i>Received</span></div></div>
      <div class="npd-chart">
        <svg viewBox="0 0 600 240" role="img" aria-label="Sales and receipts for the last six months">
          <?php for ($g = 0; $g <= 4; $g++) : $y = 200 - $g * 45; ?>
            <line x1="40" x2="590" y1="<?= $y ?>" y2="<?= $y ?>" stroke="#eef0f6"/>
            <text x="34" y="<?= $y + 4 ?>" text-anchor="end" font-size="10" fill="#94a3b8"><?= e(acc_number_short($max * $g / 4)) ?></text>
          <?php endfor; ?>
          <?php $i = 0; foreach ($data['months'] as $m) : $x = 60 + $i * 90; $hs = $m['sales'] / $max * 180; $hr = $m['receipts'] / $max * 180; ?>
            <rect x="<?= $x ?>" y="<?= 200 - $hs ?>" width="26" height="<?= max($hs, 0.5) ?>" rx="5" fill="#5b57f2"><title><?= e($m['label'] . ' sales ' . $money($m['sales'])) ?></title></rect>
            <rect x="<?= $x + 30 ?>" y="<?= 200 - $hr ?>" width="26" height="<?= max($hr, 0.5) ?>" rx="5" fill="#22c55e"><title><?= e($m['label'] . ' received ' . $money($m['receipts'])) ?></title></rect>
            <text x="<?= $x + 28 ?>" y="222" text-anchor="middle" font-size="11.5" fill="#64748b"><?= e($m['label']) ?></text>
          <?php $i++; endforeach; ?>
        </svg>
      </div>
    </section>

    <aside>
      <?php if ($quick) : ?>
      <section class="npa-card">
        <div class="npa-card-h"><div><h2>Quick actions</h2><p>Jump straight to a task.</p></div></div>
        <div class="npd-actions">
          <?php foreach ($quick as [$path, $icon, $label, $sub]) : ?>
            <a class="npd-act" href="landingPage.php?landing_page=<?= e(rawurlencode($path)) ?>" data-load-page="<?= e($path) ?>"><i class="fa-solid <?= e($icon) ?>"></i><span><b><?= e($label) ?></b><small><?= e($sub) ?></small></span></a>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
      <?php if ($stepsDone < count($steps)) : ?>
      <section class="npa-card" style="margin-top:16px">
        <div class="npa-card-h"><div><h2>Getting started</h2><p><?= $stepsDone ?> of <?= count($steps) ?> done</p></div></div>
        <div class="npd-progress"><b style="width:<?= round($stepsDone / count($steps) * 100) ?>%"></b></div>
        <ul class="npd-steps">
          <?php foreach ($steps as [$label, $done, $path]) : ?>
            <li class="<?= $done ? 'done' : '' ?>"><i class="fa-solid <?= $done ? 'fa-check' : 'fa-circle' ?>"></i><span><?= e($label) ?></span><?php if (!$done) : ?><a href="#" data-load-page="<?= e($path) ?>">Start</a><?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>
    </aside>
  </div>

  <div class="npa-grid half">
    <section class="npa-card">
      <div class="npa-card-h"><div><h2>Recent activity</h2><p>The latest vouchers posted.</p></div>
        <?php if (acc_can($pdo, 'journal')) : ?><a class="npa-btn ghost sm" href="#" data-load-page="accounting/journal.php">Day book</a><?php endif; ?></div>
      <?php if (!$data['recent']) : ?>
        <div class="npa-empty"><i class="fa-solid fa-stream"></i><b>Nothing posted yet</b><span>Invoices, receipts and journals appear here.</span></div>
      <?php else : ?>
      <ul class="npd-feed">
        <?php foreach ($data['recent'] as $v) :
            $icon = ['Sales' => 'fa-file-invoice', 'Receipt' => 'fa-hand-holding-dollar', 'Journal' => 'fa-book', 'Reversal' => 'fa-rotate-left', 'Purchase' => 'fa-file-invoice-dollar', 'Payment' => 'fa-money-bill-transfer', 'CreditNote' => 'fa-arrow-rotate-left', 'Refund' => 'fa-money-bill-transfer', 'VatReturn' => 'fa-file-contract', 'TaxPayment' => 'fa-building-columns'][$v['voucher_type']] ?? 'fa-file'; ?>
          <li><span class="dot t-<?= e($v['voucher_type']) ?>"><i class="fa-solid <?= $icon ?>"></i></span>
            <div><b><?= e($v['voucher_no']) ?> · <?= e(['Sales' => 'Sales invoice', 'Receipt' => 'Receipt', 'Journal' => 'Journal', 'Reversal' => 'Reversal', 'Purchase' => 'Purchase invoice', 'Payment' => 'Supplier payment', 'CreditNote' => 'Credit note', 'Refund' => 'Customer refund', 'VatReturn' => 'VAT return', 'TaxPayment' => 'Tax payment'][$v['voucher_type']] ?? $v['voucher_type']) ?></b>
              <small><?= e(acc_date($v['voucher_date'])) ?><?= $v['customer'] ? ' · ' . e($v['customer']) : '' ?><?= $v['status'] === 'Reversed' ? ' · reversed' : '' ?></small></div>
            <span class="amt"><?= e($money($v['total'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <section class="npa-card">
      <div class="npa-card-h"><div><h2>Who owes you</h2><p>Customers with the most outstanding.</p></div>
        <?php if (acc_can($pdo, 'receipts')) : ?><a class="npa-btn ghost sm" href="#" data-load-page="accounting/receipts.php">Receipts</a><?php endif; ?></div>
      <?php if (!$data['ageing']) : ?>
        <div class="npa-empty"><i class="fa-solid fa-circle-check"></i><b>Nobody owes you</b><span>Every invoice is settled.</span></div>
      <?php else : $top = array_slice($data['ageing'], 0, 5, true); $big = max(array_column($top, 'total')) ?: 1; ?>
      <ul class="npd-feed">
        <?php foreach ($top as $a) : $late = $a['total'] - $a['current']; ?>
          <li><span class="dot t-Sales"><?= e(strtoupper(mb_substr((string) $a['customer'], 0, 1))) ?></span>
            <div style="flex:1;min-width:0"><b><?= e($a['customer']) ?></b><small><?= (int) $a['count'] ?> open invoice<?= $a['count'] === 1 ? '' : 's' ?><?= $late > 0 ? ' · <span style="color:#dc2626">' . e($money($late)) . ' overdue</span>' : '' ?></small>
              <div class="npd-bar"><b style="width:<?= round($a['total'] / $big * 100) ?>%"></b></div></div>
            <span class="amt"><?= e($money($a['total'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>

<?php else :
    // No Accounting rights: a welcome with the areas this person can open and the User Manual.
    $groups = sidebar_permission_groups($pdo, $staffId); ?>
  <section class="npa-card" style="margin-top:18px">
    <div class="npa-card-h"><div><h2>Your workspace</h2><p>The areas your role gives you. Open the menu on the left to start.</p></div></div>
    <div class="npd-welcome">
      <?php foreach ($groups as $g) : $first = $g['permissions'][0] ?? null; if (!$first) continue; ?>
        <a class="npd-act" href="#" data-load-page="<?= e(normalize_menu_path((string) $first['path'])) ?>"><i class="fa-solid fa-folder-open"></i><span><b><?= e($g['category']) ?></b><small><?= count($g['permissions']) ?> page<?= count($g['permissions']) === 1 ? '' : 's' ?></small></span></a>
      <?php endforeach; ?>
      <?php if (!$groups) : ?><div class="npa-empty"><i class="fa-solid fa-user-lock"></i><b>No pages yet</b><span>Ask your administrator to give your role access.</span></div><?php endif; ?>
    </div>
  </section>
<?php endif; ?>
</div>

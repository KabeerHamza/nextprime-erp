<?php

declare(strict_types=1);

/*
 * NextPrime Accounting: printable documents (2026-10-16). Opens in its own tab outside the portal shell.
 *   ?id=<voucher_id>                      sales / purchase invoice, receipt, payment, journal or reversing entry
 *   ?report=tb&from=&to=&zero=0|1         trial balance
 * Same access rules as the portal: signed in, an Accounting permission, and the voucher must belong to the company
 * the user is working in (acc_company only returns companies the user may open).
 *   ?t=<share token>                      (v15) an invoice or credit note emailed to a customer, without signing in:
 *                                         the 40-character random token is only in that email; nothing else is reachable.
 */

require_once __DIR__ . '/acc_lib.php';

function pv_stop(int $code, string $message): never
{
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><title>NextPrime</title><body style="font-family:Segoe UI,Arial,sans-serif;padding:40px;color:#334155">' . e($message) . '</body>';
    exit;
}

$shared = null;
if (isset($_GET['t'])) {
    // Customer's private link: only Sales / CreditNote vouchers that are not cancelled, found by their exact token.
    $tok = (string) $_GET['t'];
    if (!preg_match('/^[a-f0-9]{40}$/', $tok)) pv_stop(404, 'This link is not valid.');
    $st = $pdo->prepare("SELECT voucher_id, company_id FROM np_voucher WHERE share_token = ? AND voucher_type IN ('Sales', 'CreditNote') AND status <> 'Cancelled'");
    $st->execute([$tok]);
    $shared = $st->fetch();
    if (!$shared) pv_stop(404, 'This link is no longer valid. Ask the sender for a new copy.');
    $st = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ?');
    $st->execute([$shared['company_id']]);
    $company = $st->fetch();
    $_GET_TOKEN = $tok;
    $_GET = ['id' => (string) $shared['voucher_id']];
} else {
    require_auth();
    if (!acc_can_any($pdo)) {
        pv_stop(403, 'You do not have permission to print accounting documents.');
    }
    $company = acc_company($pdo);
    if (!$company) {
        $lockedCo = acc_locked_company();
        pv_stop($lockedCo ? 423 : 404, $lockedCo ? $lockedCo['name'] . ' is locked. Unlock it in NextPrime first.' : 'No company is open.');
    }
}
$sym = (string) $company['currency_symbol'];

/** Amount in words from the company's currency names, e.g. "One hundred and twenty naira, fifty kobo only". */
function pv_words(float $amount, array $company): string
{
    return acc_amount_words($amount, $company);
}

$report = (string) ($_GET['report'] ?? '');
$voucher = null;
$tb = null;

if ($report === 'tb') {
    if (!acc_can($pdo, 'trial_balance') || !acc_allowed($pdo, 'finance.reports.export')) {
        pv_stop(403, 'You do not have permission to print the trial balance (finance.reports.export).');
    }
    $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
    $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? acc_fy_start_for($company, $to);
    $showZero = ($_GET['zero'] ?? '0') === '1';
    $tb = acc_trial_balance($pdo, $company, $from, $to);
    $title = 'Trial Balance';
} else {
    $voucher = acc_voucher($pdo, (int) $company['company_id'], (int) ($_GET['id'] ?? 0));
    if (!$voucher) {
        pv_stop(404, 'Voucher not found in ' . $company['name'] . '.');
    }
    $title = ['Sales' => 'Sales Invoice', 'Receipt' => 'Receipt', 'Journal' => 'Journal Voucher', 'Reversal' => 'Reversing Entry', 'Purchase' => 'Purchase Invoice', 'Payment' => 'Payment Voucher', 'CreditNote' => 'Credit Note', 'Refund' => 'Refund Voucher', 'VatReturn' => 'VAT Settlement', 'TaxPayment' => 'Tax Payment'][$voucher['voucher_type']] ?? 'Voucher';
}

$address = implode(', ', array_filter([$company['address'], $company['city'], $company['state'], $company['country']]));
$address = implode(', ', array_filter([$company['address'], $company['city'], $company['state'], $company['pincode'], $company['country']]));
$contact = implode(' · ', array_filter([$company['phone'], $company['mobile'], $company['email'], $company['website'], $company['tax_id'] ? 'TIN ' . $company['tax_id'] : null]));
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title . ($voucher ? ' ' . $voucher['voucher_no'] : '') . ' | ' . $company['name']) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap">
<style>
  :root{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--soft:#f6f7fb;--indigo:#4f46e5;--gold:#b88a3b}
  *{box-sizing:border-box}
  body{margin:0;background:#eef0f6;color:var(--ink);font:13.5px/1.5 Inter,"Segoe UI",Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .bar{position:sticky;top:0;z-index:2;display:flex;justify-content:center;gap:10px;padding:12px;background:#0d0f24}
  .bar button{height:38px;padding:0 16px;border:0;border-radius:10px;background:linear-gradient(110deg,#5b57f2,#7c5cff);color:#fff;font:600 13.5px Inter,sans-serif;cursor:pointer}
  .bar button.ghost{background:rgba(255,255,255,.12)}
  .bar a.pdf{height:38px;padding:0 16px;border-radius:10px;background:#dc2626;color:#fff;font:600 13.5px Inter,sans-serif;display:inline-flex;align-items:center;text-decoration:none}
  .sheet{position:relative;width:210mm;min-height:297mm;margin:20px auto;padding:16mm 15mm;background:#fff;box-shadow:0 20px 60px rgba(13,15,36,.15);overflow:hidden}
  .sheet.wide{width:297mm;min-height:210mm;padding-bottom:24mm}
  .head{display:flex;justify-content:space-between;gap:24px;padding-bottom:16px;border-bottom:3px solid var(--ink)}
  .brand{display:flex;gap:14px;align-items:center}
  .mark{width:52px;height:52px;display:grid;place-items:center;border-radius:14px;background:linear-gradient(140deg,#4f46e5,#7c5cff);color:#fff;font:800 22px "Plus Jakarta Sans",sans-serif}
  .brand h1{margin:0;font:800 21px/1.15 "Plus Jakarta Sans",sans-serif;letter-spacing:-.02em}
  .brand p{margin:3px 0 0;color:var(--muted);font-size:12px;max-width:330px}
  .doc{text-align:right}
  .doc h2{margin:0;font:800 26px/1 "Plus Jakarta Sans",sans-serif;letter-spacing:-.02em;text-transform:uppercase;color:var(--indigo)}
  .doc .no{margin-top:8px;font:700 15px ui-monospace,Consolas,monospace}
  .doc .st{display:inline-block;margin-top:8px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;background:#ecfdf5;color:#047857}
  .doc .st.rev{background:#fffbeb;color:#b45309}
  .meta{display:grid;grid-template-columns:1.3fr 1fr;gap:18px;margin:20px 0}
  .box{padding:14px 16px;border:1px solid var(--line);border-radius:12px}
  .box small{display:block;margin-bottom:6px;color:var(--gold);font-size:10.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase}
  .box b{font-size:15px}
  .kv{display:grid;grid-template-columns:auto 1fr;gap:5px 14px;font-size:13px}
  .kv span{color:var(--muted)}.kv strong{text-align:right;font-weight:600}
  table{width:100%;border-collapse:collapse}
  th{padding:10px 10px;background:var(--ink);color:#fff;font-size:11px;font-weight:700;letter-spacing:.08em;text-align:left;text-transform:uppercase}
  td{padding:10px;border-bottom:1px solid var(--line);vertical-align:top}
  .r{text-align:right}.num{font-variant-numeric:tabular-nums;white-space:nowrap}
  tbody tr:nth-child(even) td{background:#fafbfd}
  .totals{display:flex;justify-content:space-between;gap:24px;margin-top:18px;align-items:flex-start}
  .words{flex:1;padding:12px 14px;border-left:3px solid var(--gold);background:#fffbf3;font-size:12.5px}
  .words small{display:block;color:var(--gold);font-size:10.5px;font-weight:700;letter-spacing:.14em;text-transform:uppercase}
  .sum{width:300px}
  .sum div{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px dashed var(--line)}
  .sum .grand{margin-top:4px;padding:10px 12px;border:0;border-radius:10px;background:var(--ink);color:#fff;font:800 16px "Plus Jakarta Sans",sans-serif}
  .note{margin-top:18px;padding:12px 14px;border-radius:10px;background:var(--soft);font-size:12.5px}
  .sign{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:46px}
  .sign div{padding-top:8px;border-top:1px solid var(--ink);color:var(--muted);font-size:11.5px;text-align:center}
  .foot{position:absolute;left:15mm;right:15mm;bottom:10mm;display:flex;justify-content:space-between;color:var(--muted);font-size:10.5px}
  .stamp{position:absolute;top:44%;left:50%;transform:translate(-50%,-50%) rotate(-24deg);padding:10px 30px;border:5px solid rgba(180,83,9,.35);border-radius:14px;color:rgba(180,83,9,.35);font:800 64px "Plus Jakarta Sans",sans-serif;letter-spacing:.1em;pointer-events:none}
  .stamp.paid{border-color:rgba(4,120,87,.28);color:rgba(4,120,87,.28)}
  .group td{background:#eef0ff!important;font-weight:700;color:#312e81}
  tfoot td{background:var(--soft);font-weight:800;border-top:2px solid var(--ink)}
  @page{size:A4;margin:0}
  @media print{body{background:#fff}.bar{display:none}.sheet{margin:0;box-shadow:none;width:auto;min-height:auto}}
  <?php if ($tb) : ?>@page{size:A4 landscape;margin:0}<?php endif; ?>
</style>
</head>
<body>
<div class="bar"><?php if ($voucher) : ?><a class="pdf" href="<?= $shared ? '../pdf/download.php?t=' . e((string) $_GET_TOKEN) : '../pdf/download.php?doc=voucher&amp;id=' . (int) $voucher['voucher_id'] ?>">Download PDF</a><?php endif; ?><button type="button" onclick="window.print()">Print</button><button type="button" class="ghost" onclick="window.close()">Close</button></div>
<div class="sheet<?= $tb ? ' wide' : '' ?>">
  <div class="head">
    <div class="brand"><span class="mark"><?= e(strtoupper(mb_substr((string) $company['name'], 0, 1))) ?></span>
      <div><h1><?= e($company['mailing_name'] ?: ($company['legal_name'] ?: $company['name'])) ?></h1><p><?= e($address) ?><?= $contact ? '<br>' . e($contact) : '' ?></p></div></div>
    <div class="doc"><h2><?= e($title) ?></h2>
      <?php if ($voucher) : ?>
        <div class="no"><?= e($voucher['voucher_no']) ?></div>
        <span class="st<?= $voucher['status'] !== 'Posted' || $voucher['voucher_type'] === 'Reversal' ? ' rev' : '' ?>"><?= e($voucher['voucher_type'] === 'Reversal' ? 'Reversal' : $voucher['status']) ?></span>
      <?php else : ?>
        <div class="no"><?= e(acc_date($from)) ?> – <?= e(acc_date($to)) ?></div>
      <?php endif; ?>
    </div>
  </div>

<?php if ($voucher) :
    $v = $voucher;
    $isSale = $v['voucher_type'] === 'Sales';
    $isBill = $isSale || in_array($v['voucher_type'], ['Purchase', 'CreditNote'], true);
    $outstanding = $isBill && $v['voucher_type'] !== 'CreditNote' && $v['status'] === 'Posted' ? round((float) $v['total'] - $v['paid'], 2) : 0.0;
    if ($v['status'] === 'Reversed') : ?><div class="stamp">REVERSED</div><?php elseif ($isBill && $v['voucher_type'] !== 'CreditNote' && $v['status'] === 'Posted' && $outstanding <= 0.004) : ?><div class="stamp paid">PAID</div><?php endif; ?>

  <div class="meta">
    <div class="box">
      <?php if ($v['customer_name']) : ?>
        <small><?= $isSale ? 'Bill to' : ($v['voucher_type'] === 'Receipt' ? 'Received from' : ($v['voucher_type'] === 'CreditNote' ? 'Credit to' : ($v['voucher_type'] === 'Refund' ? 'Refunded to' : 'Party'))) ?></small>
        <b><?= e($v['customer_name']) ?></b> <span style="color:var(--muted)">(<?= e($v['customer_code']) ?>)</span>
        <div style="margin-top:4px;color:var(--muted);font-size:12.5px"><?= e(implode(' · ', array_filter([$v['customer_address'], $v['customer_phone'], $v['customer_email'], $v['customer_tax_id'] ? 'TIN ' . $v['customer_tax_id'] : null]))) ?></div>
      <?php elseif ($v['supplier_name']) : ?>
        <small><?= $v['voucher_type'] === 'Payment' ? 'Paid to' : 'Supplier' ?></small>
        <b><?= e($v['supplier_name']) ?></b> <span style="color:var(--muted)">(<?= e($v['supplier_code']) ?>)</span>
        <div style="margin-top:4px;color:var(--muted);font-size:12.5px"><?= e(implode(' · ', array_filter([$v['supplier_address'], $v['supplier_phone'], $v['supplier_email'], $v['supplier_tax_id'] ? 'TIN ' . $v['supplier_tax_id'] : null]))) ?></div>
      <?php else : ?>
        <small>Narration</small><div><?= e($v['narration'] ?: '—') ?></div>
      <?php endif; ?>
    </div>
    <div class="box kv">
      <span>Date</span><strong><?= e(acc_date($v['voucher_date'])) ?></strong>
      <?php if ($v['voucher_type'] === 'Purchase') : ?><span>Due</span><strong><?= e(acc_date($v['due_date'])) ?></strong><?php endif; ?>
      <?php if ($isSale) : ?><span>Due</span><strong><?= e(acc_date($v['due_date'])) ?></strong><span>Payment</span><strong><?= e($v['payment_mode']) ?></strong><?php endif; ?>
      <?php if ($v['reference']) : ?><span><?= $v['voucher_type'] === 'Purchase' ? "Supplier's invoice" : ($v['voucher_type'] === 'CreditNote' ? 'Against invoice' : 'Reference') ?></span><strong><?= e($v['reference']) ?></strong><?php endif; ?>
      <span>Prepared by</span><strong><?= e($v['created_by_name'] ?: $v['created_by']) ?></strong>
    </div>
  </div>

  <?php if ($isBill) : ?>
    <table><thead><tr><th style="width:36px">#</th><th>Description</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>
      <?php foreach ($v['items'] as $i => $it) : ?>
        <tr><td><?= $i + 1 ?></td><td><?= e($it['description']) ?><?= !empty($it['lots_text']) ? '<div style="font-size:11px;color:#555">' . e($it['lots_text']) . '</div>' : '' ?></td><td class="r num"><?= e(rtrim(rtrim(number_format((float) $it['quantity'], 3), '0'), '.')) ?></td><td class="r num"><?= e(acc_money($it['rate'], '')) ?></td><td class="r num"><?= e(acc_money($it['amount'], '')) ?></td></tr>
      <?php endforeach; ?>
    </tbody></table>
    <div class="totals">
      <div class="words"><small>Amount in words</small><?= e(pv_words((float) $v['total'], $company)) ?></div>
      <div class="sum">
        <div><span>Subtotal</span><b class="num"><?= e(acc_money($v['subtotal'], $sym)) ?></b></div>
        <?php if ((float) $v['discount'] > 0) : ?><div><span>Discount</span><b class="num">-<?= e(acc_money($v['discount'], $sym)) ?></b></div><?php endif; ?>
        <?php if ((float) $v['tax_amount'] > 0) : ?><div><span>VAT <?= e(rtrim(rtrim((string) $v['tax_rate'], '0'), '.')) ?>%</span><b class="num"><?= e(acc_money($v['tax_amount'], $sym)) ?></b></div><?php endif; ?>
        <div class="grand"><span>Total</span><span class="num"><?= e(acc_money($v['total'], $sym)) ?></span></div>
        <?php if ($v['voucher_type'] === 'CreditNote') : ?>
          <div><span>Settles invoice</span><b class="num"><?= e(acc_money(array_sum(array_column($v['allocations'], 'amount')), $sym)) ?></b></div>
        <?php elseif ($v['status'] === 'Posted') : ?>
          <div><span>Paid</span><b class="num"><?= e(acc_money($v['paid'], $sym)) ?></b></div>
          <div><span>Balance due</span><b class="num"><?= e(acc_money($outstanding, $sym)) ?></b></div>
        <?php endif; ?>
      </div>
    </div>
  <?php else : ?>
    <table><thead><tr><th>Account</th><th>Narration</th><th class="r">Debit</th><th class="r">Credit</th></tr></thead><tbody>
      <?php $dr = 0; $cr = 0; foreach ($v['lines'] as $l) : $dr += (float) $l['debit']; $cr += (float) $l['credit']; ?>
        <tr><td><b><?= e($l['code']) ?></b> · <?= e($l['account_name']) ?></td><td style="color:var(--muted)"><?= e((string) $l['narration']) ?></td><td class="r num"><?= (float) $l['debit'] ? e(acc_money($l['debit'], '')) : '' ?></td><td class="r num"><?= (float) $l['credit'] ? e(acc_money($l['credit'], '')) : '' ?></td></tr>
      <?php endforeach; ?>
    </tbody><tfoot><tr><td colspan="2">Total</td><td class="r num"><?= e(acc_money($dr, $sym)) ?></td><td class="r num"><?= e(acc_money($cr, $sym)) ?></td></tr></tfoot></table>
    <?php if (in_array($v['voucher_type'], ['Receipt', 'Payment'], true) && $v['allocations']) : ?>
      <table style="margin-top:16px"><thead><tr><th><?= $v['voucher_type'] === 'Payment' ? 'Bill settled' : 'Invoice settled' ?></th><th>Invoice date</th><th class="r">Amount</th></tr></thead><tbody>
        <?php foreach ($v['allocations'] as $a) : ?><tr><td><?= e($a['voucher_no']) ?></td><td><?= e(acc_date($a['voucher_date'])) ?></td><td class="r num"><?= e(acc_money($a['amount'], $sym)) ?></td></tr><?php endforeach; ?>
      </tbody></table>
    <?php endif; ?>
    <?php if ((float) ($v['wht_amount'] ?? 0) > 0) : ?>
      <div class="note"><b>Withholding tax:</b> <?= e(rtrim(rtrim(number_format((float) $v['wht_rate'], 2), '0'), '.')) ?>% on <?= e(acc_money($v['wht_base'], $sym)) ?> = <?= e(acc_money($v['wht_amount'], $sym)) ?> withheld for the tax office; <?= e(acc_money((float) $v['total'] - (float) $v['wht_amount'], $sym)) ?> paid to the supplier.</div>
    <?php endif; ?>
    <div class="totals"><div class="words"><small>Amount in words</small><?= e(pv_words((float) $v['total'], $company)) ?></div></div>
  <?php endif; ?>

  <?php if ($v['narration'] && ($v['customer_name'] || $v['supplier_name'])) : ?><div class="note"><b>Note:</b> <?= e($v['narration']) ?></div><?php endif; ?>
  <?php if ($v['status'] === 'Reversed') : ?><div class="note" style="background:#fffbeb;color:#92400e"><b>Reversed</b> by <?= e((string) $v['reversed_by_no']) ?><?= $v['cancel_reason'] ? ': ' . e($v['cancel_reason']) : '' ?>.</div><?php endif; ?>

  <div class="sign"><div>Prepared by</div><div>Checked by</div><div><?= $isSale ? 'Customer signature' : ($v['voucher_type'] === 'Payment' ? 'Received by (supplier)' : 'Approved by') ?></div></div>

<?php else :
    $rows = array_values(array_filter($tb['rows'], static fn ($r) => $showZero || abs($r['opening']) > 0.004 || $r['debit'] > 0.004 || $r['credit'] > 0.004 || abs($r['closing']) > 0.004));
    $byPrimary = [];
    foreach ($rows as $r) {
        $byPrimary[$r['primary']][] = $r;
    }
    $m = static fn (float $v): string => abs($v) < 0.005 ? '' : e(acc_money(abs($v), ''));
    $t = $tb['totals'];
    ?>
  <table style="margin-top:18px">
    <thead><tr><th>Particulars</th><th class="r">Opening Dr</th><th class="r">Opening Cr</th><th class="r">Debit</th><th class="r">Credit</th><th class="r">Closing Dr</th><th class="r">Closing Cr</th></tr></thead>
    <tbody>
    <?php foreach ($byPrimary as $primary => $list) : ?>
      <tr class="group"><td colspan="7"><?= e($primary) ?></td></tr>
      <?php foreach ($list as $r) : ?>
        <tr><td style="padding-left:22px"><?= e($r['code'] . ' · ' . $r['name']) ?></td>
          <td class="r num"><?= $r['opening'] > 0 ? $m($r['opening']) : '' ?></td><td class="r num"><?= $r['opening'] < 0 ? $m($r['opening']) : '' ?></td>
          <td class="r num"><?= $m($r['debit']) ?></td><td class="r num"><?= $m($r['credit']) ?></td>
          <td class="r num"><?= $r['closing'] > 0 ? $m($r['closing']) : '' ?></td><td class="r num"><?= $r['closing'] < 0 ? $m($r['closing']) : '' ?></td></tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <?php foreach ($tb['special'] as $r) : ?>
      <tr><td><i><?= e($r['name']) ?></i></td><td class="r num"><?= $r['opening'] > 0 ? $m($r['opening']) : '' ?></td><td class="r num"><?= $r['opening'] < 0 ? $m($r['opening']) : '' ?></td><td></td><td></td>
        <td class="r num"><?= $r['closing'] > 0 ? $m($r['closing']) : '' ?></td><td class="r num"><?= $r['closing'] < 0 ? $m($r['closing']) : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><td>Total</td><td class="r num"><?= e(acc_money($t['opening_dr'], '')) ?></td><td class="r num"><?= e(acc_money($t['opening_cr'], '')) ?></td><td class="r num"><?= e(acc_money($t['debit'], '')) ?></td><td class="r num"><?= e(acc_money($t['credit'], '')) ?></td><td class="r num"><?= e(acc_money($t['closing_dr'], $sym)) ?></td><td class="r num"><?= e(acc_money($t['closing_cr'], $sym)) ?></td></tr></tfoot>
  </table>
  <div class="note"><?= abs($t['closing_dr'] - $t['closing_cr']) < 0.01 ? 'Closing debits equal closing credits.' : 'Out of balance by ' . e(acc_money(abs($t['closing_dr'] - $t['closing_cr']), $sym)) . '.' ?> Financial year from <?= e(acc_date($tb['fy_start'])) ?>.</div>
  <div class="sign"><div>Prepared by</div><div>Reviewed by</div><div>Approved by</div></div>
<?php endif; ?>

  <div class="foot"><span><?= $shared ? 'Viewed ' . e(date('d M Y, H:i')) : 'Printed ' . e(date('d M Y, H:i')) . ' by ' . e(acc_staff_name($pdo)) ?></span><span>NextPrime ERP Suite</span></div>
</div>
</body>
</html>

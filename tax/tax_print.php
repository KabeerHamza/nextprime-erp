<?php

declare(strict_types=1);

/*
 * Printable tax documents (v12), A4, own tab:
 *   print_wht.php?id=       WHT credit note: what was withheld from a supplier's payment and paid on their behalf
 *   print_vat_return.php?id= VAT return summary in the order of the VAT form, with the output and input schedules
 */

require_once __DIR__ . '/tax_lib.php';

if (!defined('TPR_KIND')) {
    http_response_code(404);
    exit;
}

require_auth();

function tpr_stop(int $code, string $message): never
{
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><title>NextPrime</title><body style="font-family:Segoe UI,Arial,sans-serif;padding:40px;color:#334155">' . e($message) . '</body>';
    exit;
}

function tpr_open(array $company, string $title, string $no, bool $reversed): void
{
    $address = implode(', ', array_filter([$company['address'], $company['city'], $company['state'], $company['country']]));
    $contact = implode(' · ', array_filter([$company['phone'], $company['email'], $company['tax_id'] ? 'TIN ' . $company['tax_id'] : '']));
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title . ' ' . $no . ' | ' . $company['name']) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap">
<style>
  :root{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--soft:#f6f7fb;--indigo:#4f46e5;--gold:#b88a3b}
  *{box-sizing:border-box}
  body{margin:0;background:#eef0f6;color:var(--ink);font:13px/1.5 Inter,"Segoe UI",Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .bar{position:sticky;top:0;z-index:2;display:flex;justify-content:center;gap:10px;padding:12px;background:#0d0f24}
  .bar button{height:38px;padding:0 16px;border:0;border-radius:10px;background:linear-gradient(110deg,#5b57f2,#7c5cff);color:#fff;font:600 13.5px Inter,sans-serif;cursor:pointer}
  .bar .ghost{background:rgba(255,255,255,.12)}
  .sheet{position:relative;width:210mm;min-height:297mm;margin:20px auto;padding:16mm 15mm 22mm;background:#fff;box-shadow:0 20px 60px rgba(13,15,36,.15);overflow:hidden}
  .head{display:flex;justify-content:space-between;gap:24px;padding-bottom:16px;border-bottom:3px solid var(--ink)}
  .brand h1{margin:0;font:800 21px/1.15 "Plus Jakarta Sans",sans-serif}.brand p{margin:3px 0 0;color:var(--muted);font-size:12px;max-width:360px}
  .doc{text-align:right}.doc h2{margin:0;font:800 24px/1 "Plus Jakarta Sans",sans-serif;text-transform:uppercase;color:var(--indigo)}
  .doc .no{margin-top:8px;font:700 15px ui-monospace,Consolas,monospace}
  .meta{display:grid;grid-template-columns:1.2fr 1fr;gap:18px;margin:20px 0}
  .box{padding:14px 16px;border:1px solid var(--line);border-radius:12px}
  .box small{display:block;margin-bottom:6px;color:var(--gold);font-size:10.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase}
  .kv{display:grid;grid-template-columns:auto 1fr;gap:5px 14px}.kv span{color:var(--muted)}.kv strong{text-align:right;font-weight:600}
  table{width:100%;border-collapse:collapse;margin-top:6px}
  th{padding:9px 10px;background:var(--ink);color:#fff;font-size:10.5px;font-weight:700;letter-spacing:.08em;text-align:left;text-transform:uppercase}
  td{padding:9px 10px;border-bottom:1px solid var(--line);vertical-align:top}
  .r{text-align:right}.num{font-variant-numeric:tabular-nums;white-space:nowrap}
  tr.total td{font-weight:800;border-top:2px solid var(--ink);border-bottom:0}
  tr.big td{font:800 16px "Plus Jakarta Sans",sans-serif;background:var(--soft)}
  h3{margin:22px 0 4px;font:800 14px "Plus Jakarta Sans",sans-serif}
  .note{margin-top:18px;padding:12px 14px;border-radius:10px;background:var(--soft);font-size:12.5px}
  .sign{display:grid;grid-template-columns:repeat(2,1fr);gap:40px;margin-top:56px}
  .sign div{padding-top:8px;border-top:1px solid var(--ink);color:var(--muted);font-size:11.5px;text-align:center}
  .foot{position:absolute;left:15mm;right:15mm;bottom:9mm;display:flex;justify-content:space-between;color:var(--muted);font-size:10.5px}
  .stamp{position:absolute;top:40%;left:50%;transform:translate(-50%,-50%) rotate(-24deg);padding:10px 30px;border:5px solid rgba(180,83,9,.32);border-radius:14px;color:rgba(180,83,9,.32);font:800 58px "Plus Jakarta Sans",sans-serif;letter-spacing:.1em}
  @page{size:A4;margin:0}
  @media print{body{background:#fff}.bar{display:none}.sheet{margin:0;box-shadow:none;width:auto;min-height:auto}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print / Save as PDF</button><button type="button" class="ghost" onclick="window.close()">Close</button></div>
<div class="sheet">
  <?php if ($reversed) : ?><div class="stamp">REVERSED</div><?php endif; ?>
  <div class="head">
    <div class="brand"><h1><?= e($company['mailing_name'] ?: ($company['legal_name'] ?: $company['name'])) ?></h1><p><?= e($address) ?><?= $contact ? '<br>' . e($contact) : '' ?></p></div>
    <div class="doc"><h2><?= e($title) ?></h2><div class="no"><?= e($no) ?></div></div>
  </div>
    <?php
}

function tpr_close(PDO $pdo): void
{
    ?>
  <div class="foot"><span>Printed <?= e(date('d M Y, H:i')) ?> by <?= e(acc_staff_name($pdo)) ?></span><span>NextPrime ERP Suite</span></div>
</div>
</body>
</html>
    <?php
}

$company = acc_company($pdo);
if (!$company) tpr_stop(404, 'No company is open, or it is locked. Open it in NextPrime first.');
$cid = (int) $company['company_id'];
$sym = (string) $company['currency_symbol'];
$id = (int) ($_GET['id'] ?? 0);

if (TPR_KIND === 'wht') {
    if (!acc_allowed($pdo, 'tax.wht.view') && !acc_allowed($pdo, 'procurement.payments.view')) tpr_stop(403, 'You do not have permission to print WHT credit notes.');
    $st = $pdo->prepare("SELECT v.*, s.name AS supplier, s.code AS supplier_code, s.tax_id, s.address, s.city, s.state, w.code AS wht_code, w.name AS wht_name, w.authority, r.voucher_no AS remit_no, r.voucher_date AS remit_date, r.reference AS remit_ref
        FROM np_voucher v JOIN np_supplier s ON s.supplier_id = v.supplier_id LEFT JOIN np_wht_code w ON w.wht_code_id = v.wht_code_id LEFT JOIN np_voucher r ON r.voucher_id = v.wht_remit_voucher_id AND r.status = 'Posted'
        WHERE v.voucher_id = ? AND v.company_id = ? AND v.voucher_type = 'Payment' AND v.wht_amount > 0");
    $st->execute([$id, $cid]);
    $v = $st->fetch();
    if (!$v) tpr_stop(404, 'No withholding tax was deducted on that payment.');
    tpr_open($company, 'WHT Credit Note', $v['voucher_no'], $v['status'] !== 'Posted');
    ?>
  <div class="meta">
    <div class="box"><small>Deducted from</small><b><?= e($v['supplier']) ?></b> <span style="color:var(--muted)">(<?= e($v['supplier_code']) ?>)</span>
      <div style="margin-top:4px;color:var(--muted);font-size:12.5px"><?= e(implode(', ', array_filter([$v['address'], $v['city'], $v['state']]))) ?></div>
      <div style="margin-top:6px"><b>TIN:</b> <?= e((string) ($v['tax_id'] ?: 'not given')) ?></div></div>
    <div class="box kv">
      <span>Payment</span><strong><?= e($v['voucher_no']) ?></strong>
      <span>Date</span><strong><?= e(acc_date($v['voucher_date'])) ?></strong>
      <span>Nature</span><strong><?= e((string) $v['wht_name']) ?></strong>
      <span>Tax office</span><strong><?= e((string) ($v['authority'] ?: 'FIRS')) ?></strong>
      <?php if ($v['reference']) : ?><span>Payment ref.</span><strong><?= e($v['reference']) ?></strong><?php endif; ?>
    </div>
  </div>
  <table><tbody>
    <tr><td>Amount settled on your account</td><td class="r num"><?= e(acc_money($v['total'], $sym)) ?></td></tr>
    <tr><td>Amount withholding tax is worked on (excluding VAT)</td><td class="r num"><?= e(acc_money($v['wht_base'], $sym)) ?></td></tr>
    <tr><td>Rate</td><td class="r num"><?= e(rtrim(rtrim(number_format((float) $v['wht_rate'], 2), '0'), '.')) ?>%</td></tr>
    <tr class="big"><td>Withholding tax deducted</td><td class="r num"><?= e(acc_money($v['wht_amount'], $sym)) ?></td></tr>
    <tr><td>Paid to you</td><td class="r num"><?= e(acc_money((float) $v['total'] - (float) $v['wht_amount'], $sym)) ?></td></tr>
  </tbody></table>
  <div class="note"><?= $v['remit_no'] ? 'This tax was paid to <b>' . e((string) ($v['authority'] ?: 'FIRS')) . '</b> on <b>' . e(acc_date($v['remit_date'])) . '</b>' . ($v['remit_ref'] ? ', receipt <b>' . e($v['remit_ref']) . '</b>' : '') . ' (' . e($v['remit_no']) . ').' : 'This tax will be paid to <b>' . e((string) ($v['authority'] ?: 'FIRS')) . '</b> on your behalf.' ?>
    Use this credit note to claim the tax withheld against your own income tax.</div>
  <div class="sign"><div>Authorised signatory, <?= e($company['name']) ?></div><div>Received by (supplier)</div></div>
    <?php
    tpr_close($pdo);
    exit;
}

// VAT return
if (!acc_allowed($pdo, 'tax.returns.view')) tpr_stop(403, 'You do not have permission to print VAT returns.');
$ret = null;
foreach (tax_vat_returns($pdo, $cid) as $r) {
    if ((int) $r['return_id'] === $id) $ret = $r;
}
if (!$ret) tpr_stop(404, 'VAT return not found in ' . $company['name'] . '.');
$pos = tax_vat_position($pdo, $company, $ret['period_to'], (int) $ret['return_id']);
tpr_open($company, 'VAT Return', $ret['return_no'], $ret['status'] === 'Reversed');
$net = (float) $ret['net_vat'];
$dueBy = date('Y-m-21', strtotime(date('Y-m-01', strtotime($ret['period_to'])) . ' +1 month'));
?>
  <div class="meta">
    <div class="box kv"><span>Period</span><strong><?= e(acc_date($ret['period_from'])) ?> – <?= e(acc_date($ret['period_to'])) ?></strong>
      <span>Taxpayer TIN</span><strong><?= e((string) ($company['tax_id'] ?: '—')) ?></strong>
      <span>Filing ref.</span><strong><?= e((string) ($ret['filing_ref'] ?: '—')) ?></strong></div>
    <div class="box kv"><span>Filed</span><strong><?= e(acc_date(substr((string) $ret['filed_at'], 0, 10))) ?></strong>
      <span>Due by</span><strong><?= e(acc_date($dueBy)) ?></strong>
      <span>Paid</span><strong><?= e(acc_money($ret['paid'], $sym)) ?></strong></div>
  </div>
  <table><thead><tr><th style="width:36px">#</th><th>Item</th><th class="r">Amount</th></tr></thead><tbody>
    <tr><td>1</td><td>Sales at the standard rate</td><td class="r num"><?= e(acc_money($ret['sales_standard'], $sym)) ?></td></tr>
    <tr><td>2</td><td>Zero-rated sales</td><td class="r num"><?= e(acc_money($ret['sales_zero'], $sym)) ?></td></tr>
    <tr><td>3</td><td>Exempt sales</td><td class="r num"><?= e(acc_money($ret['sales_exempt'], $sym)) ?></td></tr>
    <tr class="total"><td>4</td><td>Total supplies</td><td class="r num"><?= e(acc_money((float) $ret['sales_standard'] + (float) $ret['sales_zero'] + (float) $ret['sales_exempt'], $sym)) ?></td></tr>
    <tr><td>5</td><td>Output VAT charged</td><td class="r num"><?= e(acc_money($ret['output_vat'], $sym)) ?></td></tr>
    <tr><td>6</td><td>Purchases on which VAT was paid</td><td class="r num"><?= e(acc_money($ret['purchases_taxed'], $sym)) ?></td></tr>
    <tr><td>7</td><td>Input VAT claimable</td><td class="r num"><?= e(acc_money($ret['input_vat'], $sym)) ?></td></tr>
    <tr class="big"><td>8</td><td><?= $net >= 0 ? 'VAT payable (5 − 7)' : 'VAT credit carried forward (7 − 5)' ?></td><td class="r num"><?= e(acc_money(abs($net), $sym)) ?></td></tr>
  </tbody></table>
  <?php foreach (['output' => 'Output VAT schedule', 'input' => 'Input VAT schedule'] as $k => $label) : ?>
    <h3><?= e($label) ?> (<?= count($pos[$k]) ?>)</h3>
    <?php if ($pos[$k]) : ?>
    <table><thead><tr><th>Date</th><th>Document</th><th><?= $k === 'output' ? 'Customer' : 'Supplier' ?></th><th>TIN</th><th class="r">VAT</th></tr></thead><tbody>
      <?php $s = 0; foreach ($pos[$k] as $l) : $s += $l['vat']; ?>
        <tr><td class="num"><?= e(acc_date($l['date'])) ?><?= $l['late'] ? ' *' : '' ?></td><td><?= e($l['no']) ?><?= $l['ref'] ? ' · ' . e($l['ref']) : '' ?></td><td><?= e($l['party']) ?></td><td><?= e($l['tin'] ?: '—') ?></td><td class="r num"><?= e(acc_money($l['vat'], '')) ?></td></tr>
      <?php endforeach; ?>
      <tr class="total"><td colspan="4">Total</td><td class="r num"><?= e(acc_money($s, $sym)) ?></td></tr>
    </tbody></table>
    <?php endif; ?>
  <?php endforeach; ?>
  <?php if ((int) $ret['late_lines']) : ?><div class="note">* Dated before this period but not included in an earlier return.</div><?php endif; ?>
  <div class="sign"><div>Prepared by</div><div>Approved by</div></div>
<?php
tpr_close($pdo);

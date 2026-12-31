<?php

declare(strict_types=1);

/*
 * NextPrime Procurement: printable purchase order (?po=) and goods received note (?grn=), A4, own tab.
 * Same access rules as the pages: signed in, the page's view permission, and the document must belong to the company
 * the user is working in.
 */

require_once __DIR__ . '/proc_lib.php';

require_auth();

function pd_stop(int $code, string $message): never
{
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><title>NextPrime</title><body style="font-family:Segoe UI,Arial,sans-serif;padding:40px;color:#334155">' . e($message) . '</body>';
    exit;
}

$company = acc_company($pdo);
if (!$company) {
    pd_stop(404, 'No company is open, or it is locked. Open it in NextPrime first.');
}
$cid = (int) $company['company_id'];
$sym = (string) $company['currency_symbol'];

if (isset($_GET['po'])) {
    if (!acc_allowed($pdo, 'procurement.purchase_orders.view')) pd_stop(403, 'You do not have permission to print purchase orders.');
    $doc = proc_po($pdo, $cid, (int) $_GET['po']);
    if (!$doc) pd_stop(404, 'Purchase order not found in ' . $company['name'] . '.');
    $kind = 'po';
    $title = 'Purchase Order';
    $no = $doc['po_no'];
    $status = $doc['status'];
} else {
    if (!acc_allowed($pdo, 'procurement.receipts.view')) pd_stop(403, 'You do not have permission to print goods receipts.');
    $doc = proc_grn($pdo, $cid, (int) ($_GET['grn'] ?? 0));
    if (!$doc) pd_stop(404, 'Goods receipt not found in ' . $company['name'] . '.');
    $kind = 'grn';
    $title = 'Goods Received Note';
    $no = $doc['grn_no'];
    $status = $doc['status'];
}
$address = implode(', ', array_filter([$company['address'], $company['city'], $company['state'], $company['pincode'], $company['country']]));
$contact = implode(' · ', array_filter([$company['phone'], $company['mobile'], $company['email'], $company['website'], $company['tax_id'] ? 'TIN ' . $company['tax_id'] : null]));
$draft = $kind === 'po' && !in_array($status, ['Approved', 'Partly received', 'Received'], true);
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
  body{margin:0;background:#eef0f6;color:var(--ink);font:13.5px/1.5 Inter,"Segoe UI",Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .bar{position:sticky;top:0;z-index:2;display:flex;justify-content:center;gap:10px;padding:12px;background:#0d0f24}
  .bar button{height:38px;padding:0 16px;border:0;border-radius:10px;background:linear-gradient(110deg,#5b57f2,#7c5cff);color:#fff;font:600 13.5px Inter,sans-serif;cursor:pointer}
  .bar button.ghost{background:rgba(255,255,255,.12)}
  .sheet{position:relative;width:210mm;min-height:297mm;margin:20px auto;padding:16mm 15mm;background:#fff;box-shadow:0 20px 60px rgba(13,15,36,.15);overflow:hidden}
  .head{display:flex;justify-content:space-between;gap:24px;padding-bottom:16px;border-bottom:3px solid var(--ink)}
  .brand{display:flex;gap:14px;align-items:center}
  .mark{width:52px;height:52px;display:grid;place-items:center;border-radius:14px;background:linear-gradient(140deg,#4f46e5,#7c5cff);color:#fff;font:800 22px "Plus Jakarta Sans",sans-serif}
  .brand h1{margin:0;font:800 21px/1.15 "Plus Jakarta Sans",sans-serif;letter-spacing:-.02em}
  .brand p{margin:3px 0 0;color:var(--muted);font-size:12px;max-width:330px}
  .doc{text-align:right}.doc h2{margin:0;font:800 24px/1 "Plus Jakarta Sans",sans-serif;letter-spacing:-.02em;text-transform:uppercase;color:var(--indigo)}
  .doc .no{margin-top:8px;font:700 15px ui-monospace,Consolas,monospace}
  .doc .st{display:inline-block;margin-top:8px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;background:#ecfdf5;color:#047857}
  .doc .st.warn{background:#fffbeb;color:#b45309}
  .meta{display:grid;grid-template-columns:1.3fr 1fr;gap:18px;margin:20px 0}
  .box{padding:14px 16px;border:1px solid var(--line);border-radius:12px}
  .box small{display:block;margin-bottom:6px;color:var(--gold);font-size:10.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase}
  .box b{font-size:15px}
  .kv{display:grid;grid-template-columns:auto 1fr;gap:5px 14px;font-size:13px}.kv span{color:var(--muted)}.kv strong{text-align:right;font-weight:600}
  table{width:100%;border-collapse:collapse}
  th{padding:10px;background:var(--ink);color:#fff;font-size:11px;font-weight:700;letter-spacing:.08em;text-align:left;text-transform:uppercase}
  td{padding:10px;border-bottom:1px solid var(--line);vertical-align:top}
  .r{text-align:right}.num{font-variant-numeric:tabular-nums;white-space:nowrap}
  tbody tr:nth-child(even) td{background:#fafbfd}
  tfoot td{background:var(--soft);font-weight:800;border-top:2px solid var(--ink)}
  .note{margin-top:18px;padding:12px 14px;border-radius:10px;background:var(--soft);font-size:12.5px}
  .sign{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:56px}
  .sign div{padding-top:8px;border-top:1px solid var(--ink);color:var(--muted);font-size:11.5px;text-align:center}
  .foot{position:absolute;left:15mm;right:15mm;bottom:10mm;display:flex;justify-content:space-between;color:var(--muted);font-size:10.5px}
  .stamp{position:absolute;top:44%;left:50%;transform:translate(-50%,-50%) rotate(-24deg);padding:10px 30px;border:5px solid rgba(180,83,9,.32);border-radius:14px;color:rgba(180,83,9,.32);font:800 58px "Plus Jakarta Sans",sans-serif;letter-spacing:.1em;pointer-events:none;white-space:nowrap}
  @page{size:A4;margin:0}
  @media print{body{background:#fff}.bar{display:none}.sheet{margin:0;box-shadow:none;width:auto;min-height:auto}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print / Save as PDF</button><button type="button" class="ghost" onclick="window.close()">Close</button></div>
<div class="sheet">
  <?php if ($draft) : ?><div class="stamp"><?= e(strtoupper($status === 'Submitted' ? 'Not approved' : $status)) ?></div><?php elseif ($status === 'Reversed') : ?><div class="stamp">REVERSED</div><?php endif; ?>
  <div class="head">
    <div class="brand"><span class="mark"><?= e(strtoupper(mb_substr((string) $company['name'], 0, 1))) ?></span>
      <div><h1><?= e($company['mailing_name'] ?: ($company['legal_name'] ?: $company['name'])) ?></h1><p><?= e($address) ?><?= $contact ? '<br>' . e($contact) : '' ?></p></div></div>
    <div class="doc"><h2><?= e($title) ?></h2><div class="no"><?= e($no) ?></div><span class="st<?= $draft || $status === 'Reversed' ? ' warn' : '' ?>"><?= e($status) ?></span></div>
  </div>

  <div class="meta">
    <div class="box"><small><?= $kind === 'po' ? 'Supplier' : 'Received from' ?></small><b><?= e($doc['supplier_name']) ?></b> <span style="color:var(--muted)">(<?= e($doc['supplier_code']) ?>)</span>
      <?php if ($kind === 'po') : ?><div style="margin-top:4px;color:var(--muted);font-size:12.5px"><?= e(implode(' · ', array_filter([$doc['supplier_address'], $doc['supplier_phone'], $doc['supplier_email']]))) ?></div><?php endif; ?></div>
    <div class="box kv">
      <span>Date</span><strong><?= e(acc_date($kind === 'po' ? $doc['po_date'] : $doc['grn_date'])) ?></strong>
      <span><?= $kind === 'po' ? 'Deliver to' : 'Warehouse' ?></span><strong><?= e($doc['warehouse_name']) ?></strong>
      <?php if ($kind === 'po' && $doc['expected_date']) : ?><span>Expected by</span><strong><?= e(acc_date($doc['expected_date'])) ?></strong><?php endif; ?>
      <?php if ($kind === 'grn') : ?><span>Order</span><strong><?= e($doc['po_no'] ?: 'Direct') ?></strong><?php endif; ?>
      <?php if ($doc['reference']) : ?><span><?= $kind === 'po' ? 'Reference' : 'Delivery note' ?></span><strong><?= e($doc['reference']) ?></strong><?php endif; ?>
      <span><?= $kind === 'po' ? 'Raised by' : 'Received by' ?></span><strong><?= e((string) ($doc['created_by_name'] ?: $doc['created_by'])) ?></strong>
      <?php if ($kind === 'po' && $doc['decided_by'] && $status !== 'Rejected') : ?><span>Approved by</span><strong><?= e((string) ($doc['decided_by_name'] ?: $doc['decided_by'])) ?></strong><?php endif; ?>
    </div>
  </div>

  <table><thead><tr><th style="width:36px">#</th><th>Item</th><th class="r">Quantity</th><?= $kind === 'po' ? '<th class="r">Received</th>' : '' ?><th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>
    <?php $sum = 0; foreach ($doc['lines'] as $i => $l) : $amount = round((float) $l['quantity'] * (float) $l['rate'], 2); $sum += $amount; ?>
      <tr><td><?= $i + 1 ?></td><td><b><?= e($l['code']) ?></b> · <?= e($l['name']) ?><?= !empty($l['lots_text']) ? '<div style="font-size:11px;color:#555">' . e($l['lots_text']) . '</div>' : '' ?></td><td class="r num"><?= e(inv_qty($l['quantity'])) ?> <?= e($l['uom']) ?></td>
        <?= $kind === 'po' ? '<td class="r num">' . e(inv_qty($l['received_qty'])) . '</td>' : '' ?>
        <td class="r num"><?= e(acc_money($l['rate'], '')) ?></td><td class="r num"><?= e(acc_money($amount, '')) ?></td></tr>
    <?php endforeach; ?>
  </tbody>
  <tfoot>
    <?php $span = $kind === 'po' ? 5 : 4; ?>
    <?php if ($kind === 'po' && (float) $doc['tax_amount'] > 0) : ?>
      <tr><td colspan="<?= $span ?>">Subtotal</td><td class="r num"><?= e(acc_money($doc['subtotal'], $sym)) ?></td></tr>
      <tr><td colspan="<?= $span ?>">VAT <?= e(rtrim(rtrim((string) $doc['tax_rate'], '0'), '.')) ?>%</td><td class="r num"><?= e(acc_money($doc['tax_amount'], $sym)) ?></td></tr>
    <?php endif; ?>
    <tr><td colspan="<?= $span ?>">Total</td><td class="r num"><?= e(acc_money($kind === 'po' ? $doc['total'] : $sum, $sym)) ?></td></tr>
  </tfoot></table>

  <?php if ($doc['notes']) : ?><div class="note"><b>Notes:</b> <?= e($doc['notes']) ?></div><?php endif; ?>
  <?php if ($kind === 'grn' && $status === 'Reversed') : ?><div class="note" style="background:#fffbeb;color:#92400e"><b>Reversed</b> on <?= e(acc_date($doc['reversed_at'])) ?>: <?= e((string) $doc['reverse_reason']) ?></div><?php endif; ?>
  <?php if ($kind === 'po') : ?><div class="note">Please quote <b><?= e($no) ?></b> on your delivery note and invoice. Goods are accepted only against an approved order.</div><?php endif; ?>

  <div class="sign"><?= $kind === 'po' ? '<div>Prepared by</div><div>Approved by</div><div>Supplier acceptance</div>' : '<div>Delivered by (driver)</div><div>Received by (store)</div><div>Checked by</div>' ?></div>
  <div class="foot"><span>Printed <?= e(date('d M Y, H:i')) ?> by <?= e(acc_staff_name($pdo)) ?></span><span>NextPrime ERP Suite</span></div>
</div>
</body>
</html>

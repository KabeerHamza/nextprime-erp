<?php

declare(strict_types=1);

/*
 * Printable quotation / sales order (?id=), A4, own tab. Signed in, the page's view permission, and the document must
 * belong to the company being worked in. A quotation shows how long its prices hold; an unapproved order is stamped.
 */

require_once __DIR__ . '/sales_lib.php';

require_auth();

function ps_stop(int $code, string $message): never
{
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><title>NextPrime</title><body style="font-family:Segoe UI,Arial,sans-serif;padding:40px;color:#334155">' . e($message) . '</body>';
    exit;
}

$company = acc_company($pdo);
if (!$company) ps_stop(404, 'No company is open, or it is locked. Open it in NextPrime first.');
$doc = sales_doc($pdo, (int) $company['company_id'], (int) ($_GET['id'] ?? 0));
if (!$doc) ps_stop(404, 'Document not found in ' . $company['name'] . '.');
$isOrder = $doc['doc_type'] === 'Order';
if (!acc_allowed($pdo, $isOrder ? 'sales.orders.view' : 'sales.quotations.view')) ps_stop(403, 'You do not have permission to print this document.');
$sym = (string) $company['currency_symbol'];
$title = $isOrder ? 'Sales Order' : 'Quotation';
$address = implode(', ', array_filter([$company['address'], $company['city'], $company['state'], $company['pincode'], $company['country']]));
$contact = implode(' · ', array_filter([$company['phone'], $company['mobile'], $company['email'], $company['website'], $company['tax_id'] ? 'TIN ' . $company['tax_id'] : null]));
$stamp = $doc['status'] === 'Cancelled' ? 'CANCELLED' : ($isOrder && in_array($doc['status'], ['Draft', 'Submitted', 'Rejected'], true) ? 'NOT APPROVED' : (sales_quote_expired($doc) ? 'EXPIRED' : ($doc['status'] === 'Draft' ? 'DRAFT' : '')));
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title . ' ' . $doc['doc_no'] . ' | ' . $company['name']) ?></title>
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
  .brand h1{margin:0;font:800 21px/1.15 "Plus Jakarta Sans",sans-serif}.brand p{margin:3px 0 0;color:var(--muted);font-size:12px;max-width:330px}
  .doc{text-align:right}.doc h2{margin:0;font:800 26px/1 "Plus Jakarta Sans",sans-serif;text-transform:uppercase;color:var(--indigo)}
  .doc .no{margin-top:8px;font:700 15px ui-monospace,Consolas,monospace}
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
  .sum{width:300px;margin:18px 0 0 auto}.sum div{display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px dashed var(--line)}
  .sum .grand{margin-top:4px;padding:10px 12px;border:0;border-radius:10px;background:var(--ink);color:#fff;font:800 16px "Plus Jakarta Sans",sans-serif}
  .note{margin-top:18px;padding:12px 14px;border-radius:10px;background:var(--soft);font-size:12.5px}
  .sign{display:grid;grid-template-columns:repeat(2,1fr);gap:40px;margin-top:56px}
  .sign div{padding-top:8px;border-top:1px solid var(--ink);color:var(--muted);font-size:11.5px;text-align:center}
  .foot{position:absolute;left:15mm;right:15mm;bottom:10mm;display:flex;justify-content:space-between;color:var(--muted);font-size:10.5px}
  .stamp{position:absolute;top:44%;left:50%;transform:translate(-50%,-50%) rotate(-24deg);padding:10px 30px;border:5px solid rgba(180,83,9,.32);border-radius:14px;color:rgba(180,83,9,.32);font:800 58px "Plus Jakarta Sans",sans-serif;letter-spacing:.1em;white-space:nowrap;pointer-events:none}
  @page{size:A4;margin:0}
  @media print{body{background:#fff}.bar{display:none}.sheet{margin:0;box-shadow:none;width:auto;min-height:auto}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print / Save as PDF</button><button type="button" class="ghost" onclick="window.close()">Close</button></div>
<div class="sheet">
  <?php if ($stamp) : ?><div class="stamp"><?= e($stamp) ?></div><?php endif; ?>
  <div class="head">
    <div class="brand"><span class="mark"><?= e(strtoupper(mb_substr((string) $company['name'], 0, 1))) ?></span>
      <div><h1><?= e($company['mailing_name'] ?: ($company['legal_name'] ?: $company['name'])) ?></h1><p><?= e($address) ?><?= $contact ? '<br>' . e($contact) : '' ?></p></div></div>
    <div class="doc"><h2><?= e($title) ?></h2><div class="no"><?= e($doc['doc_no']) ?></div></div>
  </div>
  <div class="meta">
    <div class="box"><small><?= $isOrder ? 'Customer' : 'Prepared for' ?></small><b><?= e($doc['customer_name']) ?></b> <span style="color:var(--muted)">(<?= e($doc['customer_code']) ?>)</span>
      <div style="margin-top:4px;color:var(--muted);font-size:12.5px"><?= e(implode(' · ', array_filter([$doc['customer_address'], $doc['customer_phone'], $doc['customer_email']]))) ?></div></div>
    <div class="box kv">
      <span>Date</span><strong><?= e(acc_date($doc['doc_date'])) ?></strong>
      <?php if (!$isOrder && $doc['valid_until']) : ?><span>Valid until</span><strong><?= e(acc_date($doc['valid_until'])) ?></strong><?php endif; ?>
      <?php if ($isOrder && $doc['expected_date']) : ?><span>Deliver by</span><strong><?= e(acc_date($doc['expected_date'])) ?></strong><?php endif; ?>
      <?php if ($doc['reference']) : ?><span>Your reference</span><strong><?= e($doc['reference']) ?></strong><?php endif; ?>
      <?php if ($doc['source_no']) : ?><span>Quotation</span><strong><?= e($doc['source_no']) ?></strong><?php endif; ?>
      <span>Prepared by</span><strong><?= e((string) ($doc['created_by_name'] ?: $doc['created_by'])) ?></strong>
    </div>
  </div>
  <table><thead><tr><th style="width:36px">#</th><th>Description</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>
    <?php foreach ($doc['lines'] as $i => $l) : ?>
      <tr><td><?= $i + 1 ?></td><td><?= $l['item_code'] ? '<b>' . e($l['item_code']) . '</b> · ' : '' ?><?= e($l['description']) ?></td><td class="r num"><?= e(inv_qty($l['quantity'])) ?> <?= e((string) ($l['uom'] ?? '')) ?></td><td class="r num"><?= e(acc_money($l['rate'], '')) ?></td><td class="r num"><?= e(acc_money($l['amount'], '')) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <div class="sum">
    <div><span>Subtotal</span><b class="num"><?= e(acc_money($doc['subtotal'], $sym)) ?></b></div>
    <?php if ((float) $doc['discount'] > 0) : ?><div><span>Discount</span><b class="num">-<?= e(acc_money($doc['discount'], $sym)) ?></b></div><?php endif; ?>
    <?php if ((float) $doc['tax_amount'] > 0) : ?><div><span><?= e((string) ($doc['tax_name'] ?: 'Tax')) ?></span><b class="num"><?= e(acc_money($doc['tax_amount'], $sym)) ?></b></div><?php endif; ?>
    <div class="grand"><span>Total</span><span class="num"><?= e(acc_money($doc['total'], $sym)) ?></span></div>
  </div>
  <?php if ($doc['notes']) : ?><div class="note"><b>Notes:</b> <?= e($doc['notes']) ?></div><?php endif; ?>
  <?php if (!$isOrder) : ?><div class="note">This quotation is an offer, not an invoice.<?= $doc['valid_until'] ? ' Prices hold until ' . e(acc_date($doc['valid_until'])) . '.' : '' ?> To accept it, sign below or quote <b><?= e($doc['doc_no']) ?></b> on your order.</div><?php endif; ?>
  <div class="sign"><div>For <?= e($company['name']) ?></div><div><?= $isOrder ? 'Customer confirmation' : 'Accepted by (customer)' ?></div></div>
  <div class="foot"><span>Printed <?= e(date('d M Y, H:i')) ?> by <?= e(acc_staff_name($pdo)) ?></span><span>NextPrime ERP Suite</span></div>
</div>
</body>
</html>

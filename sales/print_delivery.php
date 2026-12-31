<?php

declare(strict_types=1);

/*
 * Printable delivery note (?id=) or pick list (?id=&pick=1), A4, own tab.
 * Delivery note: for the driver and the customer to sign ("received in good condition"); no prices.
 * Pick list: for the store, with tick boxes and a "picked" column, item codes in order.
 */

require_once __DIR__ . '/sales_lib.php';

require_auth();

function pdl_stop(int $code, string $message): never
{
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><title>NextPrime</title><body style="font-family:Segoe UI,Arial,sans-serif;padding:40px;color:#334155">' . e($message) . '</body>';
    exit;
}

$company = acc_company($pdo);
if (!$company) pdl_stop(404, 'No company is open, or it is locked. Open it in NextPrime first.');
if (!acc_allowed($pdo, 'sales.deliveries.view')) pdl_stop(403, 'You do not have permission to print delivery notes.');
$d = sales_delivery($pdo, (int) $company['company_id'], (int) ($_GET['id'] ?? 0));
if (!$d) pdl_stop(404, 'Delivery note not found in ' . $company['name'] . '.');
$pick = isset($_GET['pick']);
$title = $pick ? 'Pick List' : 'Delivery Note';
$address = implode(', ', array_filter([$company['address'], $company['city'], $company['state'], $company['country']]));
$contact = implode(' · ', array_filter([$company['phone'], $company['email']]));
$lines = $d['lines'];
if ($pick) {
    usort($lines, static fn ($a, $b) => strcmp((string) $a['item_code'], (string) $b['item_code']));
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title . ' ' . $d['delivery_no'] . ' | ' . $company['name']) ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap">
<style>
  :root{--ink:#0f172a;--muted:#64748b;--line:#e2e8f0;--soft:#f6f7fb;--indigo:#4f46e5;--gold:#b88a3b}
  *{box-sizing:border-box}
  body{margin:0;background:#eef0f6;color:var(--ink);font:13.5px/1.5 Inter,"Segoe UI",Arial,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .bar{position:sticky;top:0;z-index:2;display:flex;justify-content:center;gap:10px;padding:12px;background:#0d0f24}
  .bar button,.bar a{height:38px;padding:0 16px;border:0;border-radius:10px;background:linear-gradient(110deg,#5b57f2,#7c5cff);color:#fff;font:600 13.5px Inter,sans-serif;cursor:pointer;display:inline-flex;align-items:center;text-decoration:none}
  .bar .ghost{background:rgba(255,255,255,.12)}
  .sheet{position:relative;width:210mm;min-height:297mm;margin:20px auto;padding:16mm 15mm;background:#fff;box-shadow:0 20px 60px rgba(13,15,36,.15);overflow:hidden}
  .head{display:flex;justify-content:space-between;gap:24px;padding-bottom:16px;border-bottom:3px solid var(--ink)}
  .brand h1{margin:0;font:800 21px/1.15 "Plus Jakarta Sans",sans-serif}.brand p{margin:3px 0 0;color:var(--muted);font-size:12px;max-width:340px}
  .doc{text-align:right}.doc h2{margin:0;font:800 26px/1 "Plus Jakarta Sans",sans-serif;text-transform:uppercase;color:var(--indigo)}
  .doc .no{margin-top:8px;font:700 15px ui-monospace,Consolas,monospace}
  .meta{display:grid;grid-template-columns:1.3fr 1fr;gap:18px;margin:20px 0}
  .box{padding:14px 16px;border:1px solid var(--line);border-radius:12px}
  .box small{display:block;margin-bottom:6px;color:var(--gold);font-size:10.5px;font-weight:700;letter-spacing:.16em;text-transform:uppercase}
  .kv{display:grid;grid-template-columns:auto 1fr;gap:5px 14px;font-size:13px}.kv span{color:var(--muted)}.kv strong{text-align:right;font-weight:600}
  table{width:100%;border-collapse:collapse}
  th{padding:10px;background:var(--ink);color:#fff;font-size:11px;font-weight:700;letter-spacing:.08em;text-align:left;text-transform:uppercase}
  td{padding:12px 10px;border-bottom:1px solid var(--line);vertical-align:top}
  .r{text-align:right}.num{font-variant-numeric:tabular-nums;white-space:nowrap}
  .tick{display:inline-block;width:18px;height:18px;border:2px solid var(--ink);border-radius:4px}
  .blank{display:inline-block;min-width:70px;border-bottom:1px solid var(--ink)}
  .note{margin-top:18px;padding:12px 14px;border-radius:10px;background:var(--soft);font-size:12.5px}
  .sign{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:56px}
  .sign div{padding-top:8px;border-top:1px solid var(--ink);color:var(--muted);font-size:11.5px;text-align:center}
  .foot{position:absolute;left:15mm;right:15mm;bottom:10mm;display:flex;justify-content:space-between;color:var(--muted);font-size:10.5px}
  .stamp{position:absolute;top:44%;left:50%;transform:translate(-50%,-50%) rotate(-24deg);padding:10px 30px;border:5px solid rgba(180,83,9,.32);border-radius:14px;color:rgba(180,83,9,.32);font:800 58px "Plus Jakarta Sans",sans-serif;letter-spacing:.1em}
  @page{size:A4;margin:0}
  @media print{body{background:#fff}.bar{display:none}.sheet{margin:0;box-shadow:none;width:auto;min-height:auto}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print / Save as PDF</button>
  <a class="ghost" href="?id=<?= (int) $d['delivery_id'] ?><?= $pick ? '' : '&amp;pick=1' ?>"><?= $pick ? 'Delivery note' : 'Pick list' ?></a>
  <button type="button" class="ghost" onclick="window.close()">Close</button></div>
<div class="sheet">
  <?php if ($d['status'] === 'Reversed') : ?><div class="stamp">REVERSED</div><?php endif; ?>
  <div class="head">
    <div class="brand"><h1><?= e($company['mailing_name'] ?: ($company['legal_name'] ?: $company['name'])) ?></h1><p><?= e($address) ?><?= $contact ? '<br>' . e($contact) : '' ?></p></div>
    <div class="doc"><h2><?= e($title) ?></h2><div class="no"><?= e($d['delivery_no']) ?></div></div>
  </div>
  <div class="meta">
    <div class="box"><small><?= $pick ? 'For order' : 'Deliver to' ?></small><b><?= e($d['customer_name']) ?></b> <span style="color:var(--muted)">(<?= e($d['customer_code']) ?>)</span>
      <div style="margin-top:4px;color:var(--muted);font-size:12.5px"><?= e((string) ($d['ship_to'] ?: $d['customer_address'])) ?><?= $d['customer_phone'] ? ' · ' . e($d['customer_phone']) : '' ?></div></div>
    <div class="box kv">
      <span>Date</span><strong><?= e(acc_date($d['delivery_date'])) ?></strong>
      <span>Sales order</span><strong><?= e($d['order_no']) ?></strong>
      <?php if ($d['order_ref']) : ?><span>Customer ref.</span><strong><?= e($d['order_ref']) ?></strong><?php endif; ?>
      <span>From</span><strong><?= e($d['warehouse_name']) ?></strong>
      <?php if ($d['driver']) : ?><span>Driver</span><strong><?= e($d['driver']) ?></strong><?php endif; ?>
      <?php if ($d['vehicle']) : ?><span>Vehicle</span><strong><?= e($d['vehicle']) ?></strong><?php endif; ?>
    </div>
  </div>
  <table><thead><tr><th style="width:36px">#</th><th>Item</th><th class="r">Quantity</th><?= $pick ? '<th class="r">Picked</th><th style="width:44px"></th>' : '<th class="r">Received</th>' ?></tr></thead><tbody>
    <?php foreach ($lines as $i => $l) : ?>
      <tr><td><?= $i + 1 ?></td><td><b><?= e($l['item_code']) ?></b> · <?= e($l['description']) ?><?= !empty($l['lots_text']) ? '<div style="font-size:11px;color:#555">' . e($l['lots_text']) . '</div>' : '' ?></td><td class="r num"><b><?= e(inv_qty($l['quantity'])) ?></b> <?= e($l['uom']) ?></td>
        <?= $pick ? '<td class="r"><span class="blank"></span></td><td><span class="tick"></span></td>' : '<td class="r"><span class="blank"></span></td>' ?></tr>
    <?php endforeach; ?>
  </tbody></table>
  <?php if ($d['notes']) : ?><div class="note"><b>Notes:</b> <?= e($d['notes']) ?></div><?php endif; ?>
  <?php if ($pick) : ?>
    <div class="note">Pick each line from <b><?= e($d['warehouse_name']) ?></b>, write the quantity picked and tick it. Report any shortage before the goods leave.</div>
    <div class="sign"><div>Picked by</div><div>Checked by</div><div>Released by (store)</div></div>
  <?php else : ?>
    <div class="note">Goods listed above were received in good condition and complete, unless noted. This is not an invoice.</div>
    <div class="sign"><div>Released by (store)</div><div>Driver</div><div>Received by (customer): name, signature, date</div></div>
  <?php endif; ?>
  <div class="foot"><span>Printed <?= e(date('d M Y, H:i')) ?> by <?= e(acc_staff_name($pdo)) ?></span><span>NextPrime ERP Suite</span></div>
</div>
</body>
</html>

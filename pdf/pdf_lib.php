<?php

declare(strict_types=1);

/*
 * NextPrime PDF documents (v16), made with Dompdf (composer: dompdf/dompdf, folder vendor/).
 * Real A4 PDF files for download and for email attachments: sales invoices and credit notes, receipts, supplier
 * bills and payments (with withholding tax), refunds, journals, quotations and sales orders, purchase orders and
 * customer statements. Layout uses tables only (Dompdf does not do flexbox or grid) and the DejaVu Sans font, which
 * has the naira sign. Every function returns ['filename' => ..., 'bytes' => ...].
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../accounting/acc_lib.php';

use Dompdf\Dompdf;
use Dompdf\Options;

function pdf_render(string $html): string
{
    $o = new Options();
    $o->set('defaultFont', 'DejaVu Sans');
    $o->set('isRemoteEnabled', false);         // never fetch anything from the internet while rendering
    $o->set('isPhpEnabled', false);
    $o->set('isJavascriptEnabled', false);
    $o->set('tempDir', sys_get_temp_dir());
    $o->set('fontCache', sys_get_temp_dir());
    $o->set('chroot', [realpath(__DIR__ . '/..')]);
    $d = new Dompdf($o);
    $d->loadHtml($html, 'UTF-8');
    $d->setPaper('A4', 'portrait');
    $d->render();
    return (string) $d->output();
}

function pdf_e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function pdf_qty(mixed $q): string
{
    return rtrim(rtrim(number_format((float) $q, 3), '0'), '.');
}

/** A safe file name: "SI-00012 Musa Stores.pdf". */
function pdf_filename(string $no, string $party = ''): string
{
    $name = trim(preg_replace('/[^A-Za-z0-9 ._-]+/', '', $no . ($party !== '' ? ' ' . $party : '')));
    return mb_substr($name ?: 'document', 0, 80) . '.pdf';
}

/**
 * The page: letterhead, title and number, two boxes (party, details), the body, totals, words, notes, signatures.
 * $stamp: big faint word across the page (REVERSED, PAID) or ''.
 */
function pdf_page(array $company, string $title, string $no, array $party, array $meta, string $body, string $totals = '', string $words = '', string $notes = '', array $sign = [], string $stamp = ''): string
{
    $addr = implode(', ', array_filter([$company['address'] ?? '', $company['city'] ?? '', $company['state'] ?? '', $company['country'] ?? '']));
    $contact = implode('  ·  ', array_filter([$company['phone'] ?? '', $company['email'] ?? '', !empty($company['tax_id']) ? 'TIN ' . $company['tax_id'] : '']));
    $metaRows = '';
    foreach ($meta as [$k, $v]) {
        $metaRows .= '<tr><td class="mk">' . pdf_e($k) . '</td><td class="mv">' . pdf_e($v) . '</td></tr>';
    }
    $h = '<!doctype html><html><head><meta charset="utf-8"><style>
      @page{margin:16mm 14mm 18mm}
      body{font-family:"DejaVu Sans",sans-serif;font-size:9.5pt;color:#0f172a}
      .head td{vertical-align:top}.co{font-size:15pt;font-weight:bold}.sub{color:#64748b;font-size:8pt;margin-top:2px}
      .doc{text-align:right}.doc .t{font-size:17pt;font-weight:bold;color:#4f46e5;text-transform:uppercase}.doc .n{font-size:11pt;font-weight:bold;margin-top:4px}
      .rule{border-bottom:2px solid #0f172a;margin:8px 0 12px}
      .box{border:1px solid #e2e8f0;padding:8px 10px;vertical-align:top}.box .lab{color:#b88a3b;font-size:7pt;font-weight:bold;letter-spacing:1px;text-transform:uppercase;margin-bottom:4px}
      .mk{color:#64748b;padding:1px 10px 1px 0}.mv{text-align:right;font-weight:bold;padding:1px 0}
      table.lines{width:100%;border-collapse:collapse;margin-top:12px}
      table.lines th{background:#0f172a;color:#fff;font-size:7.5pt;text-transform:uppercase;letter-spacing:.5px;padding:6px 6px;text-align:left}
      table.lines td{padding:6px;border-bottom:1px solid #e2e8f0;vertical-align:top}
      .r,table.lines th.r{text-align:right}.muted{color:#64748b;font-size:8pt}
      table.tot{border-collapse:collapse;margin-left:auto;margin-top:8px}table.tot td{padding:3px 6px}table.tot .g td{border-top:2px solid #0f172a;font-weight:bold;font-size:11pt;padding-top:6px}
      .words{margin-top:10px;padding:7px 10px;background:#f6f7fb;font-size:8.5pt}
      .notes{margin-top:10px;font-size:8.5pt;color:#334155}
      .sign td{padding-top:40px;text-align:center;color:#64748b;font-size:8pt}.sign span{display:block;border-top:1px solid #0f172a;padding-top:4px;margin:0 12px}
      .stamp{position:fixed;top:300px;left:110px;font-size:58pt;font-weight:bold;color:#b45309;opacity:.18;transform:rotate(-24deg)}
      .foot{position:fixed;bottom:-10mm;left:0;right:0;font-size:7pt;color:#94a3b8}
    </style></head><body>';
    if ($stamp !== '') $h .= '<div class="stamp">' . pdf_e($stamp) . '</div>';
    $h .= '<div class="foot">' . pdf_e($company['name']) . '  ·  ' . pdf_e($title . ' ' . $no) . '  ·  made ' . date('d M Y H:i') . ' with NextPrime</div>';
    $h .= '<table class="head" width="100%"><tr><td width="60%"><div class="co">' . pdf_e($company['mailing_name'] ?: ($company['legal_name'] ?: $company['name'])) . '</div>'
        . ($addr ? '<div class="sub">' . pdf_e($addr) . '</div>' : '') . ($contact ? '<div class="sub">' . pdf_e($contact) . '</div>' : '') . '</td>'
        . '<td class="doc"><div class="t">' . pdf_e($title) . '</div><div class="n">' . pdf_e($no) . '</div></td></tr></table><div class="rule"></div>';
    $h .= '<table width="100%" cellspacing="0"><tr><td class="box" width="56%"><div class="lab">' . pdf_e($party[0]) . '</div><b>' . pdf_e($party[1]) . '</b>'
        . (!empty($party[2]) ? '<div class="sub">' . pdf_e($party[2]) . '</div>' : '') . (!empty($party[3]) ? '<div class="sub">' . pdf_e($party[3]) . '</div>' : '') . '</td>'
        . '<td width="2%"></td><td class="box"><table width="100%">' . $metaRows . '</table></td></tr></table>';
    $h .= $body . $totals;
    if ($words !== '') $h .= '<div class="words"><b>Amount in words:</b> ' . pdf_e($words) . '</div>';
    if ($notes !== '') $h .= '<div class="notes">' . $notes . '</div>';
    if ($sign) {
        $h .= '<table class="sign" width="100%"><tr>' . implode('', array_map(static fn ($s) => '<td><span>' . pdf_e($s) . '</span></td>', $sign)) . '</tr></table>';
    }
    return $h . '</body></html>';
}

function pdf_totals(array $rows, string $sym): string
{
    $h = '<table class="tot">';
    foreach ($rows as $r) {
        [$k, $v] = $r;
        $h .= '<tr' . (!empty($r[2]) ? ' class="g"' : '') . '><td>' . pdf_e($k) . '</td><td class="r">' . pdf_e(is_string($v) ? $v : acc_money((float) $v, $sym)) . '</td></tr>';
    }
    return $h . '</table>';
}

/** Any voucher. Sales / credit notes / bills as itemised documents; receipts, payments, journals as ledger entries. */
function pdf_voucher(PDO $pdo, array $company, int $voucherId): array
{
    $v = acc_voucher($pdo, (int) $company['company_id'], $voucherId);
    if (!$v) throw new RuntimeException('Document not found.');
    $sym = (string) $company['currency_symbol'];
    $type = $v['voucher_type'];
    $title = ['Sales' => 'Invoice', 'CreditNote' => 'Credit Note', 'Purchase' => 'Purchase Invoice', 'Receipt' => 'Receipt', 'Payment' => 'Payment Voucher', 'Refund' => 'Refund Voucher',
        'Journal' => 'Journal Voucher', 'Reversal' => 'Reversing Entry', 'VatReturn' => 'VAT Settlement', 'TaxPayment' => 'Tax Payment'][$type] ?? 'Voucher';
    $isCust = (bool) $v['customer_id'];
    $partyName = $isCust ? $v['customer_name'] : ($v['supplier_name'] ?: '');
    $party = [$type === 'Sales' ? 'Bill to' : ($type === 'CreditNote' ? 'Credit to' : ($type === 'Receipt' ? 'Received from' : ($v['supplier_id'] ? ($type === 'Purchase' ? 'Supplier' : 'Paid to') : 'Narration'))),
        $partyName ?: ($v['narration'] ?: '—'), $isCust ? $v['customer_address'] : ($v['supplier_address'] ?? ''),
        trim(($isCust ? ($v['customer_phone'] ?: '') : ($v['supplier_phone'] ?? '')) . (($isCust ? $v['customer_tax_id'] : ($v['supplier_tax_id'] ?? '')) ? '  ·  TIN ' . ($isCust ? $v['customer_tax_id'] : $v['supplier_tax_id']) : ''))];
    $meta = [['Date', acc_date($v['voucher_date'])]];
    if ($v['due_date'] && in_array($type, ['Sales', 'Purchase'], true)) $meta[] = ['Due', acc_date($v['due_date'])];
    if ($v['reference']) $meta[] = [$type === 'Purchase' ? "Supplier's invoice" : ($type === 'CreditNote' ? 'Against invoice' : 'Reference'), $v['reference']];
    $meta[] = ['Status', $v['status']];
    $itemised = in_array($type, ['Sales', 'CreditNote', 'Purchase'], true) && $v['items'];
    if ($itemised) {
        $body = '<table class="lines"><thead><tr><th width="5%">#</th><th>Description</th><th class="r" width="10%">Qty</th><th class="r" width="16%">Rate</th><th class="r" width="18%">Amount</th></tr></thead><tbody>';
        foreach ($v['items'] as $i => $it) {
            $body .= '<tr><td>' . ($i + 1) . '</td><td>' . pdf_e($it['description']) . (!empty($it['lots_text']) ? '<div class="muted">' . pdf_e($it['lots_text']) . '</div>' : '') . '</td><td class="r">' . pdf_qty($it['quantity']) . '</td><td class="r">' . acc_money($it['rate'], '') . '</td><td class="r">' . acc_money($it['amount'], '') . '</td></tr>';
        }
        $body .= '</tbody></table>';
        $t = [['Subtotal', (float) $v['subtotal']]];
        if ((float) $v['discount'] > 0) $t[] = ['Discount', '-' . acc_money($v['discount'], $sym)];
        if ((float) $v['tax_amount'] > 0) $t[] = ['VAT ' . rtrim(rtrim((string) $v['tax_rate'], '0'), '.') . '%', (float) $v['tax_amount']];
        $t[] = ['Total', (float) $v['total'], true];
        if (in_array($type, ['Sales', 'Purchase'], true) && $v['status'] === 'Posted') {
            $t[] = ['Paid', (float) $v['paid']];
            $t[] = ['Balance due', round((float) $v['total'] - (float) $v['paid'], 2)];
        }
        $totals = pdf_totals($t, $sym);
    } else {
        $body = '<table class="lines"><thead><tr><th>Ledger</th><th>Narration</th><th class="r" width="17%">Debit</th><th class="r" width="17%">Credit</th></tr></thead><tbody>';
        $dr = 0.0;
        $cr = 0.0;
        foreach ($v['lines'] as $l) {
            $dr += (float) $l['debit'];
            $cr += (float) $l['credit'];
            $body .= '<tr><td><b>' . pdf_e($l['code']) . '</b> ' . pdf_e($l['account_name']) . '</td><td class="muted">' . pdf_e((string) $l['narration']) . '</td><td class="r">' . ((float) $l['debit'] ? acc_money($l['debit'], '') : '') . '</td><td class="r">' . ((float) $l['credit'] ? acc_money($l['credit'], '') : '') . '</td></tr>';
        }
        $body .= '<tr><td colspan="2"><b>Total</b></td><td class="r"><b>' . acc_money($dr, $sym) . '</b></td><td class="r"><b>' . acc_money($cr, $sym) . '</b></td></tr></tbody></table>';
        if (!empty($v['allocations'])) {
            $body .= '<table class="lines"><thead><tr><th>' . ($type === 'Payment' ? 'Bill settled' : 'Invoice settled') . '</th><th>Date</th><th class="r">Amount</th></tr></thead><tbody>';
            foreach ($v['allocations'] as $a) {
                $body .= '<tr><td>' . pdf_e($a['voucher_no']) . '</td><td>' . acc_date($a['voucher_date']) . '</td><td class="r">' . acc_money($a['amount'], $sym) . '</td></tr>';
            }
            $body .= '</tbody></table>';
        }
        $totals = (float) ($v['wht_amount'] ?? 0) > 0 ? pdf_totals([['Settled', (float) $v['total']], ['Withholding tax ' . rtrim(rtrim((string) $v['wht_rate'], '0'), '.') . '%', '-' . acc_money($v['wht_amount'], $sym)], ['Paid', round((float) $v['total'] - (float) $v['wht_amount'], 2), true]], $sym) : '';
    }
    $notes = $v['narration'] && $partyName ? '<b>Note:</b> ' . pdf_e($v['narration']) : '';
    if ($v['status'] === 'Reversed') $notes .= ($notes ? '<br>' : '') . '<b>Reversed</b> by ' . pdf_e((string) $v['reversed_by_no']) . ($v['cancel_reason'] ? ': ' . pdf_e($v['cancel_reason']) : '') . '.';
    $paid = $type === 'Sales' && $v['status'] === 'Posted' && (float) $v['total'] - (float) $v['paid'] <= 0.004;
    $sign = in_array($type, ['Receipt', 'Payment', 'Refund', 'Journal', 'TaxPayment'], true) ? ['Prepared by', 'Approved by', $type === 'Receipt' ? 'Received by' : 'Received by (payee)'] : ['Authorised signature'];
    $html = pdf_page($company, $title, $v['voucher_no'], $party, $meta, $body, $totals, acc_amount_words((float) $v['total'], $company), $notes, $sign, $v['status'] === 'Reversed' ? 'REVERSED' : ($paid ? 'PAID' : ''));
    return ['filename' => pdf_filename($v['voucher_no'], (string) $partyName), 'bytes' => pdf_render($html), 'title' => $title . ' ' . $v['voucher_no']];
}

/** Quotation or sales order. */
function pdf_sales_doc(PDO $pdo, array $company, int $docId): array
{
    require_once __DIR__ . '/../sales/sales_lib.php';
    $d = sales_doc($pdo, (int) $company['company_id'], $docId);
    if (!$d) throw new RuntimeException('Document not found.');
    $sym = (string) $company['currency_symbol'];
    $isQ = $d['doc_type'] === 'Quotation';
    $meta = [['Date', acc_date($d['doc_date'])]];
    if ($isQ && $d['valid_until']) $meta[] = ['Valid until', acc_date($d['valid_until'])];
    if (!$isQ && $d['expected_date']) $meta[] = ['Delivery by', acc_date($d['expected_date'])];
    if ($d['reference']) $meta[] = ['Your reference', $d['reference']];
    $meta[] = ['Status', $d['status']];
    $body = '<table class="lines"><thead><tr><th width="5%">#</th><th>Description</th><th class="r" width="10%">Qty</th><th class="r" width="16%">Rate</th><th class="r" width="18%">Amount</th></tr></thead><tbody>';
    foreach ($d['lines'] as $i => $l) {
        $body .= '<tr><td>' . ($i + 1) . '</td><td>' . pdf_e($l['description']) . ($l['item_code'] ? '<div class="muted">' . pdf_e($l['item_code']) . '</div>' : '') . '</td><td class="r">' . pdf_qty($l['quantity']) . ' ' . pdf_e((string) $l['uom']) . '</td><td class="r">' . acc_money($l['rate'], '') . '</td><td class="r">' . acc_money($l['amount'], '') . '</td></tr>';
    }
    $body .= '</tbody></table>';
    $t = [['Subtotal', (float) $d['subtotal']]];
    if ((float) $d['discount'] > 0) $t[] = ['Discount', '-' . acc_money($d['discount'], $sym)];
    if ((float) $d['tax_amount'] > 0) $t[] = [($d['tax_name'] ?: 'VAT'), (float) $d['tax_amount']];
    $t[] = ['Total', (float) $d['total'], true];
    $notes = ($d['notes'] ? '<b>Notes:</b> ' . nl2br(pdf_e($d['notes'])) . '<br>' : '') . ($isQ ? 'Prices are valid until the date above. To accept, reply to this quotation or send us your order.' : 'Thank you for your order.');
    $html = pdf_page($company, $isQ ? 'Quotation' : 'Sales Order', $d['doc_no'], [$isQ ? 'Quotation for' : 'Customer', $d['customer_name'], (string) $d['customer_address'], (string) $d['customer_phone']], $meta, $body, pdf_totals($t, $sym),
        acc_amount_words((float) $d['total'], $company), $notes, ['Authorised signature'], $d['status'] === 'Cancelled' ? 'CANCELLED' : '');
    return ['filename' => pdf_filename($d['doc_no'], $d['customer_name']), 'bytes' => pdf_render($html), 'title' => ($isQ ? 'Quotation ' : 'Sales order ') . $d['doc_no']];
}

/** Purchase order, to send to the supplier. */
function pdf_po(PDO $pdo, array $company, int $poId): array
{
    require_once __DIR__ . '/../procurement/proc_lib.php';
    $p = proc_po($pdo, (int) $company['company_id'], $poId);
    if (!$p) throw new RuntimeException('Purchase order not found.');
    $sym = (string) $company['currency_symbol'];
    $meta = [['Date', acc_date($p['po_date'])]];
    if ($p['expected_date']) $meta[] = ['Deliver by', acc_date($p['expected_date'])];
    $meta[] = ['Deliver to', $p['warehouse_name']];
    if ($p['reference']) $meta[] = ['Reference', $p['reference']];
    $meta[] = ['Status', $p['status']];
    $body = '<table class="lines"><thead><tr><th width="5%">#</th><th>Item</th><th class="r" width="12%">Qty</th><th class="r" width="16%">Rate</th><th class="r" width="18%">Amount</th></tr></thead><tbody>';
    foreach ($p['lines'] as $i => $l) {
        $body .= '<tr><td>' . ($i + 1) . '</td><td><b>' . pdf_e($l['code']) . '</b> ' . pdf_e($l['name']) . '</td><td class="r">' . pdf_qty($l['quantity']) . ' ' . pdf_e($l['uom']) . '</td><td class="r">' . acc_money($l['rate'], '') . '</td><td class="r">' . acc_money($l['amount'], '') . '</td></tr>';
    }
    $body .= '</tbody></table>';
    $t = [['Subtotal', (float) $p['subtotal']]];
    if ((float) $p['tax_amount'] > 0) $t[] = ['VAT ' . rtrim(rtrim((string) $p['tax_rate'], '0'), '.') . '%', (float) $p['tax_amount']];
    $t[] = ['Total', (float) $p['total'], true];
    $notes = ($p['notes'] ? '<b>Notes:</b> ' . nl2br(pdf_e($p['notes'])) . '<br>' : '') . 'Please quote ' . pdf_e($p['po_no']) . ' on your delivery note and invoice. Goods are received only against an approved order.';
    $html = pdf_page($company, 'Purchase Order', $p['po_no'], ['Supplier', $p['supplier_name'], (string) $p['supplier_address'], (string) $p['supplier_phone']], $meta, $body, pdf_totals($t, $sym),
        acc_amount_words((float) $p['total'], $company), $notes, ['Prepared by', 'Approved by'], in_array($p['status'], ['Draft', 'Submitted', 'Rejected'], true) ? 'NOT APPROVED' : ($p['status'] === 'Cancelled' ? 'CANCELLED' : ''));
    return ['filename' => pdf_filename($p['po_no'], $p['supplier_name']), 'bytes' => pdf_render($html), 'title' => 'Purchase order ' . $p['po_no']];
}

/** Customer statement: opening balance, every entry with running balance, closing balance and what is overdue. */
function pdf_statement(PDO $pdo, array $company, int $customerId, string $from, string $to): array
{
    $cid = (int) $company['company_id'];
    $st = $pdo->prepare('SELECT * FROM np_customer WHERE customer_id = ? AND company_id = ?');
    $st->execute([$customerId, $cid]);
    $c = $st->fetch();
    if (!$c) throw new RuntimeException('Customer not found.');
    $s = acc_statement($pdo, $cid, (int) $c['account_id'], $from, $to);
    $sym = (string) $company['currency_symbol'];
    $bal = static fn ($b) => acc_money(abs((float) $b), '') . ((float) $b < -0.004 ? ' Cr' : '');
    $body = '<table class="lines"><thead><tr><th width="15%">Date</th><th width="14%">Document</th><th>Details</th><th class="r" width="14%">Charged</th><th class="r" width="14%">Paid / credited</th><th class="r" width="15%">Balance</th></tr></thead><tbody>'
        . '<tr><td style="white-space:nowrap">' . acc_date($from) . '</td><td></td><td><b>Balance brought forward</b></td><td></td><td></td><td class="r"><b>' . $bal($s['opening']) . '</b></td></tr>';
    $names = ['Sales' => 'Invoice', 'Receipt' => 'Payment received', 'CreditNote' => 'Credit note', 'Refund' => 'Refund', 'Journal' => 'Adjustment', 'Reversal' => 'Reversal'];
    foreach ($s['entries'] as $e) {
        $body .= '<tr><td style="white-space:nowrap">' . acc_date($e['voucher_date']) . '</td><td>' . pdf_e($e['voucher_no']) . '</td><td>' . pdf_e($names[$e['voucher_type']] ?? $e['voucher_type']) . ($e['narration'] ? '<div class="muted">' . pdf_e(mb_strimwidth((string) $e['narration'], 0, 60, '…')) . '</div>' : '') . '</td>'
            . '<td class="r">' . ((float) $e['debit'] ? acc_money($e['debit'], '') : '') . '</td><td class="r">' . ((float) $e['credit'] ? acc_money($e['credit'], '') : '') . '</td><td class="r">' . $bal($e['balance']) . '</td></tr>';
    }
    $body .= '</tbody></table>';
    // What is overdue now, by age.
    $age = ['current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90p' => 0.0];
    foreach (acc_invoices($pdo, $cid, ['customer_id' => $customerId, 'posted_only' => true, 'open_only' => true, 'to' => $to]) as $i) {
        $days = (int) floor((strtotime($to) - strtotime($i['due_date'] ?: $i['voucher_date'])) / 86400);
        $age[$days <= 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'd90p')))] += $i['outstanding'];
    }
    $body .= '<table class="lines"><thead><tr><th class="r">Not yet due</th><th class="r">1-30 days late</th><th class="r">31-60</th><th class="r">61-90</th><th class="r">Over 90</th></tr></thead><tbody><tr>'
        . implode('', array_map(static fn ($k) => '<td class="r">' . acc_money($age[$k], $sym) . '</td>', array_keys($age))) . '</tr></tbody></table>';
    $closing = (float) $s['closing'];
    $html = pdf_page($company, 'Statement', acc_date($to), ['Customer', $c['name'], (string) $c['address'], trim((string) $c['phone'] . ($c['tax_id'] ? '  ·  TIN ' . $c['tax_id'] : ''))],
        [['Period', acc_date($from) . ' to ' . acc_date($to)], ['Credit terms', (int) $c['credit_days'] . ' days'], ['Account', $c['code']]], $body,
        pdf_totals([[$closing >= 0 ? 'Balance due' : 'In your favour', abs($closing), true]], $sym), '',
        'Please check this statement and tell us of any difference within 14 days. Thank you for your business.');
    return ['filename' => pdf_filename('Statement ' . $to, $c['name']), 'bytes' => pdf_render($html), 'title' => 'Statement ' . $c['name']];
}

/** Builds a PDF from a stored reference (used for email attachments): ['doc' => voucher|sales_doc|po|statement, ...]. */
function pdf_from_ref(PDO $pdo, array $company, array $ref): array
{
    return match ($ref['doc'] ?? '') {
        'voucher' => pdf_voucher($pdo, $company, (int) $ref['id']),
        'sales_doc' => pdf_sales_doc($pdo, $company, (int) $ref['id']),
        'po' => pdf_po($pdo, $company, (int) $ref['id']),
        'statement' => pdf_statement($pdo, $company, (int) $ref['id'], (string) $ref['from'], (string) $ref['to']),
        default => throw new RuntimeException('Unknown document for a PDF.'),
    };
}

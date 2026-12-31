<?php

declare(strict_types=1);

/*
 * Downloads a document as a PDF (v16).
 *   ?doc=voucher&id=          any voucher of the open company (same rule as printing: an Accounting permission)
 *   ?doc=sales_doc&id=        quotation / sales order (sales.quotations.view or sales.orders.view)
 *   ?doc=po&id=               purchase order (procurement.purchase_orders.view)
 *   ?doc=statement&id=<customer>&from=&to=   customer statement (sales.customers.view)
 *   ?t=<share token>          the invoice / credit note a customer was emailed, without signing in
 *   &inline=1                 show in the browser instead of saving
 */

require_once __DIR__ . '/pdf_lib.php';

function pdf_stop(int $code, string $msg): never
{
    http_response_code($code);
    echo '<!doctype html><meta charset="utf-8"><title>NextPrime</title><body style="font-family:Segoe UI,Arial,sans-serif;padding:40px;color:#334155">' . htmlspecialchars($msg) . '</body>';
    exit;
}

try {
    if (isset($_GET['t'])) {
        $tok = (string) $_GET['t'];
        if (!preg_match('/^[a-f0-9]{40}$/', $tok)) pdf_stop(404, 'This link is not valid.');
        $st = $pdo->prepare("SELECT voucher_id, company_id FROM np_voucher WHERE share_token = ? AND voucher_type IN ('Sales', 'CreditNote') AND status <> 'Cancelled'");
        $st->execute([$tok]);
        $sh = $st->fetch();
        if (!$sh) pdf_stop(404, 'This link is no longer valid. Ask the sender for a new copy.');
        $st = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ?');
        $st->execute([$sh['company_id']]);
        $pdf = pdf_voucher($pdo, $st->fetch(), (int) $sh['voucher_id']);
    } else {
        require_auth();
        $company = acc_company($pdo);
        if (!$company) pdf_stop(404, 'No company is open, or it is locked. Open it in NextPrime first.');
        $id = (int) ($_GET['id'] ?? 0);
        switch ((string) ($_GET['doc'] ?? '')) {
            case 'voucher':
                if (!acc_can_any($pdo)) pdf_stop(403, 'You do not have permission to print accounting documents.');
                $pdf = pdf_voucher($pdo, $company, $id);
                break;
            case 'sales_doc':
                if (!acc_allowed($pdo, 'sales.quotations.view') && !acc_allowed($pdo, 'sales.orders.view')) pdf_stop(403, 'You do not have permission to see quotations or sales orders.');
                $pdf = pdf_sales_doc($pdo, $company, $id);
                break;
            case 'po':
                if (!acc_allowed($pdo, 'procurement.purchase_orders.view')) pdf_stop(403, 'You do not have permission to see purchase orders.');
                $pdf = pdf_po($pdo, $company, $id);
                break;
            case 'statement':
                if (!acc_allowed($pdo, 'sales.customers.view')) pdf_stop(403, 'You do not have permission to see customers.');
                $to = acc_valid_date((string) ($_GET['to'] ?? '')) ?? date('Y-m-d');
                $from = acc_valid_date((string) ($_GET['from'] ?? '')) ?? acc_fy_start_for($company, $to);
                $pdf = pdf_statement($pdo, $company, $id, min($from, $to), $to);
                break;
            default:
                pdf_stop(404, 'Unknown document.');
        }
    }
} catch (RuntimeException $e) {
    pdf_stop(404, $e->getMessage());
}

header('Content-Type: application/pdf');
header('Content-Disposition: ' . (isset($_GET['inline']) ? 'inline' : 'attachment') . '; filename="' . str_replace('"', '', $pdf['filename']) . '"');
header('Content-Length: ' . strlen($pdf['bytes']));
header('Cache-Control: private, no-store');
echo $pdf['bytes'];

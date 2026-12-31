<?php

declare(strict_types=1);

/*
 * NextPrime Sales & Receivables documents (2026-10-17, database/accounting_v7.sql). Detailed workflow (tally 2.png):
 *   Quotation  QT-  Draft -> Sent -> Accepted (converted to an order) / Declined / Cancelled; valid until a date
 *   Order      SO-  Draft -> Submitted -> Approved (automatically up to the company's limit, else by someone other
 *                   than the maker, SoD) / Rejected -> Partly invoiced -> Invoiced; Cancelled while nothing is invoiced
 *   Invoice    SI-  raised from an approved order (accounting/sales_invoice.php?order=ID); quantities up to what is
 *                   still to invoice on each line.
 *   Delivery   GDN- (v8) goods picked from an approved order leave the warehouse; the invoice is then raised from the
 *                   delivery note and does not move stock again. Once an order has a delivery note, its stock lines are
 *                   invoiced from delivery notes only (service lines can still be invoiced from the order).
 * Quotations and orders do not touch the books or stock; the invoice (or the delivery note, for stock) does.
 */

require_once __DIR__ . '/../inventory/inv_lib.php';

const SALES_BADGE = ['Draft' => 'mute', 'Sent' => 'info', 'Accepted' => 'good', 'Declined' => 'bad', 'Submitted' => 'info', 'Approved' => 'good', 'Rejected' => 'bad', 'Partly invoiced' => 'warn', 'Invoiced' => 'good', 'Cancelled' => 'bad'];

/** One quotation or order with customer, staff names, lines (with what is left to invoice) and linked documents. */
function sales_doc(PDO $pdo, int $cid, int $docId): ?array
{
    $st = $pdo->prepare(
        'SELECT d.*, c.name AS customer_name, c.code AS customer_code, c.address AS customer_address, c.phone AS customer_phone, c.email AS customer_email,
                c.credit_limit, c.credit_control, c.price_list_id, w.name AS warehouse_name, t.name AS tax_name,
                cb.staffname AS created_by_name, sb.staffname AS submitted_by_name, db.staffname AS decided_by_name, src.doc_no AS source_no
         FROM np_sales_doc d JOIN np_customer c ON c.customer_id = d.customer_id
         LEFT JOIN np_warehouse w ON w.warehouse_id = d.warehouse_id LEFT JOIN np_tax_code t ON t.tax_code_id = d.tax_code_id
         LEFT JOIN staff cb ON cb.staffID = d.created_by LEFT JOIN staff sb ON sb.staffID = d.submitted_by LEFT JOIN staff db ON db.staffID = d.decided_by
         LEFT JOIN np_sales_doc src ON src.doc_id = d.source_doc_id
         WHERE d.doc_id = ? AND d.company_id = ?'
    );
    $st->execute([$docId, $cid]);
    $doc = $st->fetch();
    if (!$doc) {
        return null;
    }
    $lines = $pdo->prepare('SELECT l.*, i.code AS item_code, i.name AS item_name, u.code AS uom, u.decimals FROM np_sales_doc_line l LEFT JOIN np_item i ON i.item_id = l.item_id LEFT JOIN np_uom u ON u.uom_id = i.uom_id WHERE l.doc_id = ? ORDER BY l.sort_order');
    $lines->execute([$docId]);
    // Quantity invoiced straight from the order (not through a delivery note): that stock already left with the invoice.
    $direct = $pdo->prepare("SELECT ii.sales_doc_line_id, SUM(ii.quantity) q FROM np_invoice_item ii JOIN np_voucher v ON v.voucher_id = ii.voucher_id AND v.status = 'Posted'
        WHERE v.sales_doc_id = ? AND ii.delivery_line_id IS NULL GROUP BY ii.sales_doc_line_id");
    $direct->execute([$docId]);
    $direct = array_map('floatval', array_column($direct->fetchAll(), 'q', 'sales_doc_line_id'));
    $dl = $pdo->prepare("SELECT COUNT(*) FROM np_delivery WHERE sales_doc_id = ? AND status <> 'Reversed'");
    $dl->execute([$docId]);
    $doc['has_deliveries'] = (int) $dl->fetchColumn() > 0;
    $doc['lines'] = array_map(static function ($l) use ($direct, $doc) {
        $l['direct_invoiced'] = round($direct[(int) $l['line_id']] ?? 0, 3);
        $l['to_deliver'] = $l['item_id'] ? round(max((float) $l['quantity'] - (float) $l['delivered_qty'] - $l['direct_invoiced'], 0), 3) : 0.0;
        // Straight from the order: services always; stock only while the order has no delivery note.
        $l['to_invoice'] = ($l['item_id'] && $doc['has_deliveries']) ? 0.0 : round(max((float) $l['quantity'] - (float) $l['invoiced_qty'], 0), 3);
        return $l;
    }, $lines->fetchAll());
    $dv = $pdo->prepare('SELECT delivery_id, delivery_no, delivery_date, status FROM np_delivery WHERE sales_doc_id = ? ORDER BY delivery_id');
    $dv->execute([$docId]);
    $doc['deliveries'] = $dv->fetchAll();
    $inv = $pdo->prepare("SELECT voucher_id, voucher_no, voucher_date, total, status FROM np_voucher WHERE sales_doc_id = ? AND voucher_type = 'Sales' ORDER BY voucher_id");
    $inv->execute([$docId]);
    $doc['invoices'] = $inv->fetchAll();
    $ord = $pdo->prepare('SELECT doc_id, doc_no, status FROM np_sales_doc WHERE source_doc_id = ?');
    $ord->execute([$docId]);
    $doc['orders'] = $ord->fetchAll();
    return $doc;
}

/** Re-derives an approved order's status from the quantities invoiced (live invoices only). */
function sales_order_refresh(PDO $pdo, int $docId): string
{
    $st = $pdo->prepare("SELECT SUM(invoiced_qty) i, SUM(GREATEST(quantity - invoiced_qty, 0)) o FROM np_sales_doc_line WHERE doc_id = ?");
    $st->execute([$docId]);
    [$done, $open] = array_map('floatval', $st->fetch(PDO::FETCH_NUM));
    $status = $done <= 0.0005 ? 'Approved' : ($open <= 0.0005 ? 'Invoiced' : 'Partly invoiced');
    $pdo->prepare("UPDATE np_sales_doc SET status = ? WHERE doc_id = ? AND status IN ('Approved', 'Partly invoiced', 'Invoiced')")->execute([$status, $docId]);
    return $status;
}

/** One delivery note with order, customer, warehouse and lines (with what is still to invoice). */
function sales_delivery(PDO $pdo, int $cid, int $id): ?array
{
    $st = $pdo->prepare('SELECT d.*, o.doc_no AS order_no, o.reference AS order_ref, o.tax_code_id, o.discount AS order_discount, o.subtotal AS order_subtotal, c.name AS customer_name, c.code AS customer_code, c.address AS customer_address, c.phone AS customer_phone,
            w.name AS warehouse_name, s.staffname AS created_by_name
        FROM np_delivery d JOIN np_sales_doc o ON o.doc_id = d.sales_doc_id JOIN np_customer c ON c.customer_id = d.customer_id JOIN np_warehouse w ON w.warehouse_id = d.warehouse_id
        LEFT JOIN staff s ON s.staffID = d.created_by WHERE d.delivery_id = ? AND d.company_id = ?');
    $st->execute([$id, $cid]);
    $d = $st->fetch();
    if (!$d) {
        return null;
    }
    $lots = inv_doc_lots($pdo, 'Delivery', [$id], true)[$id] ?? [];
    $l = $pdo->prepare('SELECT l.*, i.code AS item_code, i.tracking, u.code AS uom, ol.rate FROM np_delivery_line l JOIN np_item i ON i.item_id = l.item_id JOIN np_uom u ON u.uom_id = i.uom_id JOIN np_sales_doc_line ol ON ol.line_id = l.order_line_id WHERE l.delivery_id = ? ORDER BY l.line_id');
    $l->execute([$id]);
    $d['lines'] = array_map(static function ($x) use ($lots) {
        $x['to_invoice'] = round(max((float) $x['quantity'] - (float) $x['invoiced_qty'], 0), 3);
        $x['lots_text'] = inv_lots_text($lots[(int) $x['item_id']] ?? [], (string) $x['tracking']);
        return $x;
    }, $l->fetchAll());
    $inv = $pdo->prepare("SELECT voucher_id, voucher_no, voucher_date, total, status FROM np_voucher WHERE delivery_id = ? AND voucher_type = 'Sales' ORDER BY voucher_id");
    $inv->execute([$id]);
    $d['invoices'] = $inv->fetchAll();
    return $d;
}

/** A delivery note's status from what has been invoiced on it. */
function sales_delivery_refresh(PDO $pdo, int $id): string
{
    $st = $pdo->prepare('SELECT SUM(invoiced_qty), SUM(GREATEST(quantity - invoiced_qty, 0)) FROM np_delivery_line WHERE delivery_id = ?');
    $st->execute([$id]);
    [$done, $open] = array_map('floatval', $st->fetch(PDO::FETCH_NUM));
    $status = $done <= 0.0005 ? 'Posted' : ($open <= 0.0005 ? 'Invoiced' : 'Partly invoiced');
    $pdo->prepare("UPDATE np_delivery SET status = ? WHERE delivery_id = ? AND status <> 'Reversed'")->execute([$status, $id]);
    return $status;
}

/**
 * Posted sales invoices of a customer that still have something to credit, with their lines (invoiced, already
 * credited, creditable quantity) and outstanding amount. Used by the credit note form.
 */
function sales_creditable_invoices(PDO $pdo, int $cid, int $customerId): array
{
    $out = [];
    foreach (acc_invoices($pdo, $cid, ['customer_id' => $customerId, 'posted_only' => true]) as $inv) {
        $st = $pdo->prepare('SELECT ii.item_id AS src_id, ii.stock_item_id, ii.warehouse_id, ii.description, ii.quantity, ii.rate, ii.amount, ii.credited_qty, it.code, it.tracking, u.code AS uom
            FROM np_invoice_item ii LEFT JOIN np_item it ON it.item_id = ii.stock_item_id LEFT JOIN np_uom u ON u.uom_id = it.uom_id WHERE ii.voucher_id = ? ORDER BY ii.sort_order');
        $st->execute([$inv['voucher_id']]);
        $lines = array_map(static function ($l) {
            $l['creditable'] = round(max((float) $l['quantity'] - (float) $l['credited_qty'], 0), 3);
            return $l;
        }, $st->fetchAll());
        if (!array_filter($lines, static fn ($l) => $l['creditable'] > 0)) continue;
        $out[] = ['voucher_id' => (int) $inv['voucher_id'], 'voucher_no' => $inv['voucher_no'], 'voucher_date' => $inv['voucher_date'], 'total' => (float) $inv['total'], 'outstanding' => $inv['outstanding'],
            'subtotal' => (float) $inv['subtotal'], 'discount' => (float) $inv['discount'], 'tax_rate' => (float) $inv['tax_rate'], 'delivery_id' => $inv['delivery_id'] ?? null, 'lines' => $lines];
    }
    return $out;
}

/** Cost per unit at which an invoiced stock item left the warehouse (sale or delivery move), for returns. */
function sales_original_cost(PDO $pdo, array $invoice, int $itemId): float
{
    $st = $pdo->prepare("SELECT SUM(-qty * rate) / NULLIF(SUM(-qty), 0) FROM np_stock_move WHERE item_id = ? AND qty < 0 AND ((source_type = 'Sale' AND source_id = ?) OR (source_type = 'Delivery' AND source_id = ?))");
    $st->execute([$itemId, $invoice['voucher_id'], (int) ($invoice['delivery_id'] ?? 0)]);
    $rate = $st->fetchColumn();
    return $rate !== null && $rate !== false ? round((float) $rate, 4) : inv_avg_cost($pdo, $itemId);
}

/** Quotations past their "valid until" date that were never answered. */
function sales_quote_expired(array $doc): bool
{
    return $doc['doc_type'] === 'Quotation' && in_array($doc['status'], ['Draft', 'Sent'], true) && $doc['valid_until'] && $doc['valid_until'] < date('Y-m-d');
}

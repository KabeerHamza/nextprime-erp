<?php

declare(strict_types=1);

/*
 * NextPrime Suppliers & Procurement: shared helpers (2026-10-17, database/accounting_v4.sql).
 * Flow (Tally: Purchase Order -> Receipt Note -> Purchase -> Payment):
 *   Purchase order  PO-  Draft -> Submitted -> Approved (by someone else, SoD-01) / Rejected; Cancelled while nothing is received
 *   Goods receipt   GRN- goods into a warehouse (stock moves at the order rate); updates the order's received quantities
 *   Purchase bill   PI-  Dr Purchases / expense ledgers | Dr VAT Input | Cr Supplier   (voucher type Purchase)
 *   Payment         PV-  Dr Supplier | Cr Cash/Bank, allocated to open bills          (voucher type Payment)
 * Supplier ledgers live under Sundry Creditors and carry Cr-positive balances (what we owe).
 */

require_once __DIR__ . '/../inventory/inv_lib.php';

const PROC_PO_BADGE = ['Draft' => 'mute', 'Submitted' => 'info', 'Approved' => 'good', 'Rejected' => 'bad', 'Cancelled' => 'bad', 'Partly received' => 'warn', 'Received' => 'good'];

function proc_suppliers(PDO $pdo, int $companyId, bool $activeOnly = false): array
{
    $accounts = acc_accounts($pdo, $companyId);
    $stmt = $pdo->prepare('SELECT s.*, a.opening_balance, a.opening_type FROM np_supplier s JOIN np_account a ON a.account_id = s.account_id WHERE s.company_id = ?' . ($activeOnly ? ' AND s.is_active = 1' : '') . ' ORDER BY s.name');
    $stmt->execute([$companyId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        // Signed books balance is Dr-positive; "owed" is what we owe the supplier (Cr balance).
        $row['owed'] = round(-($accounts[(int) $row['account_id']]['balance'] ?? 0), 2);
        $rows[(int) $row['supplier_id']] = $row;
    }
    return $rows;
}

function proc_supplier_in_company(PDO $pdo, int $companyId, int $supplierId, bool $mustBeActive = true): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_supplier WHERE supplier_id = ? AND company_id = ?');
    $stmt->execute([$supplierId, $companyId]);
    $row = $stmt->fetch();
    if (!$row || ($mustBeActive && (int) $row['is_active'] !== 1)) {
        throw new RuntimeException('Choose a valid, active supplier.');
    }
    return $row;
}

/** Purchase bills with paid and unpaid amounts. */
function proc_bills(PDO $pdo, int $companyId, array $filters = []): array
{
    $where = ['v.company_id = :cid', "v.voucher_type = 'Purchase'"];
    $params = ['cid' => $companyId];
    foreach (['supplier_id' => 'v.supplier_id = :sup', 'from' => 'v.voucher_date >= :from', 'to' => 'v.voucher_date <= :to'] as $key => $sql) {
        if (!empty($filters[$key])) {
            $where[] = $sql;
            $params[explode(':', $sql)[1]] = $filters[$key];
        }
    }
    if (!empty($filters['posted_only'])) {
        $where[] = "v.status = 'Posted'";
    }
    $stmt = $pdo->prepare(
        "SELECT v.*, s.name AS supplier_name, s.code AS supplier_code,
                (SELECT g.grn_no FROM np_grn g WHERE g.bill_voucher_id = v.voucher_id LIMIT 1) AS grn_no,
                COALESCE((SELECT SUM(a.amount) FROM np_receipt_allocation a
                          JOIN np_voucher p ON p.voucher_id = a.receipt_voucher_id AND p.status = 'Posted'
                          WHERE a.invoice_voucher_id = v.voucher_id), 0) AS paid
         FROM np_voucher v JOIN np_supplier s ON s.supplier_id = v.supplier_id
         WHERE " . implode(' AND ', $where) . ' ORDER BY v.voucher_date DESC, v.voucher_id DESC'
    );
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $row['paid'] = round((float) $row['paid'], 2);
        $row['outstanding'] = $row['status'] === 'Posted' ? round((float) $row['total'] - $row['paid'], 2) : 0.0;
        $rows[] = $row;
    }
    if (!empty($filters['open_only'])) {
        $rows = array_values(array_filter($rows, static fn ($r) => $r['outstanding'] > 0.004));
    }
    return $rows;
}

/** Payables ageing by supplier: not yet due, then 1-30 / 31-60 / 61-90 / 90+ days past due. */
function proc_ageing(PDO $pdo, int $companyId, string $asAt): array
{
    $buckets = [];
    foreach (proc_bills($pdo, $companyId, ['posted_only' => true, 'open_only' => true, 'to' => $asAt]) as $bill) {
        $due = $bill['due_date'] ?: $bill['voucher_date'];
        $days = (int) floor((strtotime($asAt) - strtotime($due)) / 86400);
        $band = $days <= 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'd90p')));
        $key = (int) $bill['supplier_id'];
        $buckets[$key] ??= ['supplier' => $bill['supplier_name'], 'code' => $bill['supplier_code'], 'current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90p' => 0, 'total' => 0, 'count' => 0];
        $buckets[$key][$band] += $bill['outstanding'];
        $buckets[$key]['total'] += $bill['outstanding'];
        $buckets[$key]['count']++;
    }
    uasort($buckets, static fn ($a, $b) => $b['total'] <=> $a['total']);
    return $buckets;
}

/**
 * Submits a purchase order or a requisition (v14): approved at once when the total is within the company's automatic
 * approval limit, otherwise it waits for an approver. Returns the new status.
 */
function proc_submit_doc(PDO $pdo, array $company, string $kind, int $id, float $total, string $no, string $staff): string
{
    [$table, $key, $limitCol, $entity] = $kind === 'po' ? ['np_purchase_order', 'po_id', 'po_auto_approve_limit', 'purchase_order'] : ['np_requisition', 'req_id', 'req_auto_approve_limit', 'requisition'];
    $limit = (float) ($company[$limitCol] ?? 0);
    if ($limit > 0 && $total <= $limit + 0.004) {
        $pdo->prepare("UPDATE $table SET status = 'Approved', submitted_by = ?, submitted_at = NOW(), decided_by = NULL, decided_at = NOW(), decision_note = 'Approved automatically (within the limit)', auto_approved = 1 WHERE $key = ?")->execute([$staff, $id]);
        acc_log($pdo, $company, $entity, $id, 'approve', $no . ' approved automatically: within the limit of ' . number_format($limit, 2));
        return 'Approved';
    }
    $pdo->prepare("UPDATE $table SET status = 'Submitted', submitted_by = ?, submitted_at = NOW(), decided_by = NULL, decided_at = NULL, decision_note = NULL, auto_approved = 0 WHERE $key = ?")->execute([$staff, $id]);
    acc_mail_event($pdo, $company, $kind, $id, 'submitted');
    return 'Submitted';
}

/** Purchase order with supplier, warehouse, staff names and lines (ordered, received, outstanding). */
function proc_po(PDO $pdo, int $companyId, int $poId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT p.*, s.name AS supplier_name, s.code AS supplier_code, s.address AS supplier_address, s.phone AS supplier_phone, s.email AS supplier_email,
                w.name AS warehouse_name, c.staffname AS created_by_name, sb.staffname AS submitted_by_name, d.staffname AS decided_by_name, rq.req_no
         FROM np_purchase_order p JOIN np_supplier s ON s.supplier_id = p.supplier_id JOIN np_warehouse w ON w.warehouse_id = p.warehouse_id
         LEFT JOIN np_requisition rq ON rq.req_id = p.requisition_id
         LEFT JOIN staff c ON c.staffID = p.created_by LEFT JOIN staff sb ON sb.staffID = p.submitted_by LEFT JOIN staff d ON d.staffID = p.decided_by
         WHERE p.po_id = ? AND p.company_id = ?'
    );
    $stmt->execute([$poId, $companyId]);
    $po = $stmt->fetch();
    if (!$po) {
        return null;
    }
    $lines = $pdo->prepare('SELECT l.*, i.code, i.name, i.tracking, i.track_expiry, u.code AS uom, u.decimals FROM np_po_line l JOIN np_item i ON i.item_id = l.item_id JOIN np_uom u ON u.uom_id = i.uom_id WHERE l.po_id = ? ORDER BY l.sort_order');
    $lines->execute([$poId]);
    $po['lines'] = array_map(static function ($l) {
        $l['outstanding'] = round((float) $l['quantity'] - (float) $l['received_qty'], 3);
        return $l;
    }, $lines->fetchAll());
    $grns = $pdo->prepare("SELECT grn_id, grn_no, grn_date, status FROM np_grn WHERE po_id = ? ORDER BY grn_id");
    $grns->execute([$poId]);
    $po['grns'] = $grns->fetchAll();
    return $po;
}

/** One requisition with names, lines (requested, ordered, still to order) and the purchase orders made from it. */
function proc_requisition(PDO $pdo, int $cid, int $id): ?array
{
    $st = $pdo->prepare('SELECT r.*, w.name AS warehouse_name, c.staffname AS created_by_name, sb.staffname AS submitted_by_name, d.staffname AS decided_by_name
        FROM np_requisition r JOIN np_warehouse w ON w.warehouse_id = r.warehouse_id LEFT JOIN staff c ON c.staffID = r.created_by LEFT JOIN staff sb ON sb.staffID = r.submitted_by LEFT JOIN staff d ON d.staffID = r.decided_by
        WHERE r.req_id = ? AND r.company_id = ?');
    $st->execute([$id, $cid]);
    $r = $st->fetch();
    if (!$r) {
        return null;
    }
    $l = $pdo->prepare('SELECT l.*, i.code, i.name, i.purchase_price, u.code AS uom FROM np_requisition_line l JOIN np_item i ON i.item_id = l.item_id JOIN np_uom u ON u.uom_id = i.uom_id WHERE l.req_id = ? ORDER BY l.sort_order');
    $l->execute([$id]);
    $r['lines'] = array_map(static function ($x) {
        $x['to_order'] = round(max((float) $x['quantity'] - (float) $x['ordered_qty'], 0), 3);
        return $x;
    }, $l->fetchAll());
    $po = $pdo->prepare('SELECT p.po_id, p.po_no, p.status, p.total, s.name AS supplier FROM np_purchase_order p JOIN np_supplier s ON s.supplier_id = p.supplier_id WHERE p.requisition_id = ? ORDER BY p.po_id');
    $po->execute([$id]);
    $r['orders'] = $po->fetchAll();
    return $r;
}

/**
 * Re-derives what has been ordered on each requisition line from its live purchase orders (any status except
 * Cancelled), then the requisition's status. Run after converting, editing or cancelling a linked purchase order.
 */
function proc_requisition_refresh(PDO $pdo, int $reqId): string
{
    $pdo->prepare("UPDATE np_requisition_line l SET l.ordered_qty = COALESCE((SELECT SUM(pl.quantity) FROM np_po_line pl JOIN np_purchase_order p ON p.po_id = pl.po_id AND p.status <> 'Cancelled' WHERE pl.requisition_line_id = l.line_id), 0) WHERE l.req_id = ?")->execute([$reqId]);
    $st = $pdo->prepare('SELECT SUM(ordered_qty), SUM(GREATEST(quantity - ordered_qty, 0)) FROM np_requisition_line WHERE req_id = ?');
    $st->execute([$reqId]);
    [$done, $open] = array_map('floatval', $st->fetch(PDO::FETCH_NUM));
    $status = $done <= 0.0005 ? 'Approved' : ($open <= 0.0005 ? 'Ordered' : 'Partly ordered');
    $pdo->prepare("UPDATE np_requisition SET status = ? WHERE req_id = ? AND status IN ('Approved', 'Partly ordered', 'Ordered')")->execute([$status, $reqId]);
    return $status;
}

/** Re-derives an approved order's status from its received quantities. */
function proc_po_refresh_status(PDO $pdo, int $poId): string
{
    $stmt = $pdo->prepare('SELECT SUM(received_qty) r, SUM(GREATEST(quantity - received_qty, 0)) o FROM np_po_line WHERE po_id = ?');
    $stmt->execute([$poId]);
    [$received, $open] = array_map('floatval', $stmt->fetch(PDO::FETCH_NUM));
    $status = $received <= 0.0005 ? 'Approved' : ($open <= 0.0005 ? 'Received' : 'Partly received');
    $pdo->prepare("UPDATE np_purchase_order SET status = ? WHERE po_id = ? AND status IN ('Approved', 'Partly received', 'Received')")->execute([$status, $poId]);
    return $status;
}

function proc_grn(PDO $pdo, int $companyId, int $grnId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT g.*, s.name AS supplier_name, s.code AS supplier_code, w.name AS warehouse_name, p.po_no, v.voucher_no AS bill_no, c.staffname AS created_by_name
         FROM np_grn g JOIN np_supplier s ON s.supplier_id = g.supplier_id JOIN np_warehouse w ON w.warehouse_id = g.warehouse_id
         LEFT JOIN np_purchase_order p ON p.po_id = g.po_id LEFT JOIN np_voucher v ON v.voucher_id = g.bill_voucher_id LEFT JOIN staff c ON c.staffID = g.created_by
         WHERE g.grn_id = ? AND g.company_id = ?'
    );
    $stmt->execute([$grnId, $companyId]);
    $grn = $stmt->fetch();
    if (!$grn) {
        return null;
    }
    $lines = $pdo->prepare('SELECT l.*, i.code, i.name, i.tracking, u.code AS uom FROM np_grn_line l JOIN np_item i ON i.item_id = l.item_id JOIN np_uom u ON u.uom_id = i.uom_id WHERE l.grn_id = ? ORDER BY l.line_id');
    $lines->execute([$grnId]);
    $grn['lines'] = $lines->fetchAll();
    $lots = inv_doc_lots($pdo, 'GRN', [$grnId], true) ?: inv_doc_lots($pdo, 'GRN', [$grnId]);
    $lots = $lots[$grnId] ?? [];
    foreach ($grn['lines'] as &$l) {
        $l['lots_text'] = inv_lots_text($lots[(int) $l['item_id']] ?? [], $l['tracking']);
    }
    unset($l);
    $grn['value'] = round(array_sum(array_map(static fn ($l) => (float) $l['quantity'] * (float) $l['rate'], $grn['lines'])), 2);
    return $grn;
}

/** Ledgers a supplier bill may charge: purchase, direct and indirect expense, and fixed asset ledgers. */
function proc_bill_ledgers(PDO $pdo, int $companyId): array
{
    $groups = acc_groups($pdo, $companyId);
    $allowed = [];
    foreach (['Purchase Accounts', 'Direct Expenses', 'Indirect Expenses', 'Fixed Assets'] as $name) {
        $id = acc_group_id_by_name($pdo, $companyId, $name);
        if ($id) {
            $allowed = array_merge($allowed, acc_group_subtree($groups, $id));
        }
    }
    return array_filter(acc_accounts($pdo, $companyId, null, true), static fn ($a) => in_array((int) $a['group_id'], $allowed, true));
}

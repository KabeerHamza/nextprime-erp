<?php

declare(strict_types=1);

/*
 * NextPrime Administration & Control (v14, database/accounting_v14.sql): approvals inbox and notifications.
 *
 * Notifications are built for the signed-in user from the live state when the bell asks (at most once a minute):
 *   - every document waiting for an approval right they hold (not their own, unless self-approval is allowed);
 *     the notification closes by itself once someone decides it;
 *   - decisions by someone else on documents they raised (last 14 days);
 *   - once a day, the Business Dashboard's "needs attention" items for the modules they can open.
 * Nothing in the posting code has to remember to send them, so none can be missed.
 */

require_once __DIR__ . '/../analytics/ana_lib.php';

/** Kinds of approvals: label, table, key, number, status waiting, approve permission, page, decide task, id field. */
const CTL_APPROVALS = [
    'po' => ['Purchase order', 'np_purchase_order', 'po_id', 'po_no', 'Submitted', 'procurement.purchase_orders.approve', 'procurement/purchase_orders.php', 'proc.po.decide', 'po_id', 'fa-file-signature'],
    'so' => ['Sales order', 'np_sales_doc', 'doc_id', 'doc_no', 'Submitted', 'sales.orders.approve', 'sales/sales_orders.php', 'sales.order.decide', 'doc_id', 'fa-clipboard-list'],
    'req' => ['Requisition', 'np_requisition', 'req_id', 'req_no', 'Submitted', 'procurement.requisitions.approve', 'procurement/requisitions.php', 'proc.req.decide', 'req_id', 'fa-clipboard-question'],
    'adj' => ['Stock count', 'np_stock_adjustment', 'adjustment_id', 'adjustment_no', 'Pending', 'inventory.adjustments.approve', 'inventory/stock_adjustments.php', 'inv.adjustment.decide', 'adjustment_id', 'fa-clipboard-check'],
];

/** Documents of one company waiting for approval, with what the current user may do about each. */
function ctl_pending(PDO $pdo, array $company): array
{
    $cid = (int) $company['company_id'];
    $me = (string) current_staff_id();
    $sym = (string) $company['currency_symbol'];
    $out = [];
    $sql = [
        'po' => "SELECT p.po_id id, p.po_no no, p.po_date d, p.total amount, s.name party, CONCAT(COUNT(l.line_id), ' line', IF(COUNT(l.line_id) = 1, '', 's')) detail, p.created_by, p.submitted_by, p.submitted_at, p.notes note
            FROM np_purchase_order p JOIN np_supplier s ON s.supplier_id = p.supplier_id LEFT JOIN np_po_line l ON l.po_id = p.po_id WHERE p.company_id = ? AND p.status = 'Submitted' GROUP BY p.po_id",
        'so' => "SELECT d.doc_id id, d.doc_no no, d.doc_date d, d.total amount, c.name party, CONCAT(COUNT(l.line_id), ' line', IF(COUNT(l.line_id) = 1, '', 's')) detail, d.created_by, d.submitted_by, d.submitted_at, d.notes note
            FROM np_sales_doc d JOIN np_customer c ON c.customer_id = d.customer_id LEFT JOIN np_sales_doc_line l ON l.doc_id = d.doc_id WHERE d.company_id = ? AND d.doc_type = 'Order' AND d.status = 'Submitted' GROUP BY d.doc_id",
        'req' => "SELECT r.req_id id, r.req_no no, r.req_date d, r.est_total amount, COALESCE(r.department, w.name) party, r.purpose detail, r.created_by, r.submitted_by, r.submitted_at, r.purpose note
            FROM np_requisition r JOIN np_warehouse w ON w.warehouse_id = r.warehouse_id WHERE r.company_id = ? AND r.status = 'Submitted'",
        'adj' => "SELECT a.adjustment_id id, a.adjustment_no no, a.adjustment_date d, NULL amount, w.name party, a.reason detail, a.created_by, a.created_by submitted_by, a.created_at submitted_at, a.reason note
            FROM np_stock_adjustment a JOIN np_warehouse w ON w.warehouse_id = a.warehouse_id WHERE a.company_id = ? AND a.status = 'Pending'",
    ];
    $names = $pdo->query('SELECT staffID, staffname FROM staff')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (CTL_APPROVALS as $kind => [$label, , , , , $perm, $page, $task, $idField, $icon]) {
        if (!acc_allowed($pdo, $perm)) continue;
        $st = $pdo->prepare($sql[$kind]);
        $st->execute([$cid]);
        foreach ($st->fetchAll() as $r) {
            if ($kind === 'adj') {
                // Value of the difference at today's average cost.
                $v = $pdo->prepare('SELECT COALESCE(SUM((l.counted_qty - l.system_qty) * COALESCE((SELECT SUM(m.qty * m.rate) / NULLIF(SUM(m.qty), 0) FROM np_stock_move m WHERE m.item_id = l.item_id), i.purchase_price)), 0), COUNT(*) FROM np_stock_adjustment_line l JOIN np_item i ON i.item_id = l.item_id WHERE l.adjustment_id = ?');
                $v->execute([$r['id']]);
                [$value, $n] = $v->fetch(PDO::FETCH_NUM);
                $r['amount'] = round((float) $value, 2);
                $r['detail'] = $n . ' item' . ((int) $n === 1 ? '' : 's') . ' · ' . $r['detail'];
            }
            $mine = in_array($me, [(string) $r['created_by'], (string) $r['submitted_by']], true);
            $out[] = ['kind' => $kind, 'label' => $label, 'icon' => $icon, 'id' => (int) $r['id'], 'no' => $r['no'], 'date' => $r['d'], 'amount' => $r['amount'] === null ? null : round((float) $r['amount'], 2),
                'party' => (string) $r['party'], 'detail' => (string) $r['detail'], 'by' => $names[$r['submitted_by'] ?: $r['created_by']] ?? (string) $r['created_by'], 'since' => $r['submitted_at'],
                'mine' => $mine, 'can_decide' => !$mine || (int) $company['allow_self_approval'] === 1, 'page' => $page, 'task' => $task, 'id_field' => $idField,
                'days' => $r['submitted_at'] ? (int) floor((time() - strtotime((string) $r['submitted_at'])) / 86400) : 0, 'symbol' => $sym];
        }
    }
    usort($out, static fn ($a, $b) => strcmp((string) $a['since'], (string) $b['since']));
    return $out;
}

/** Adds a notification once (per user and key). */
function ctl_notify(PDO $pdo, string $staff, ?int $cid, string $kind, string $tone, string $title, ?string $body, ?string $link, string $key): void
{
    $pdo->prepare('INSERT IGNORE INTO np_notification (staff_id, company_id, kind, tone, title, body, link, dedupe_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$staff, $cid, $kind, $tone, mb_substr($title, 0, 200), $body === null ? null : mb_substr($body, 0, 500), $link, mb_substr($key, 0, 160)]);
}

/** Brings the signed-in user's notifications up to date with the open company (at most once a minute unless forced). */
function ctl_sync(PDO $pdo, bool $force = false): void
{
    $me = current_staff_id();
    $company = acc_company($pdo);
    if ($me === null || !$company) return;
    $cid = (int) $company['company_id'];
    $stamp = 'ctl_sync_' . $cid;
    if (!$force && isset($_SESSION[$stamp]) && time() - (int) $_SESSION[$stamp] < 60) return;
    $_SESSION[$stamp] = time();
    $sym = (string) $company['currency_symbol'];

    // Approvals waiting for me; close the ones that were decided.
    $open = [];
    foreach (ctl_pending($pdo, $company) as $p) {
        if (!$p['can_decide']) continue;
        $key = 'appr:' . $cid . ':' . $p['kind'] . ':' . $p['id'] . ':' . $p['since'];
        $open[] = $key;
        ctl_notify($pdo, $me, $cid, 'approval', 'warn', $p['label'] . ' ' . $p['no'] . ' needs your approval',
            trim($p['party'] . ($p['amount'] !== null ? ' · ' . acc_money($p['amount'], $sym) : '') . ' · from ' . $p['by']), 'control/approvals.php', $key);
    }
    $st = $pdo->prepare("SELECT notif_id, dedupe_key FROM np_notification WHERE staff_id = ? AND company_id = ? AND kind = 'approval' AND resolved_at IS NULL");
    $st->execute([$me, $cid]);
    $close = $pdo->prepare('UPDATE np_notification SET resolved_at = NOW(), read_at = COALESCE(read_at, NOW()) WHERE notif_id = ?');
    foreach ($st->fetchAll() as $n) {
        if (!in_array($n['dedupe_key'], $open, true)) $close->execute([$n['notif_id']]);
    }

    // Decisions by someone else on what I raised (last 14 days).
    $names = $pdo->query('SELECT staffID, staffname FROM staff')->fetchAll(PDO::FETCH_KEY_PAIR);
    $since = date('Y-m-d H:i:s', strtotime('-14 days'));
    $q = [
        'po' => "SELECT po_id id, po_no no, status, decided_by, decided_at, decision_note FROM np_purchase_order WHERE company_id = ? AND (created_by = ? OR submitted_by = ?) AND status IN ('Approved', 'Rejected') AND auto_approved = 0 AND decided_at >= ?",
        'so' => "SELECT doc_id id, doc_no no, status, decided_by, decided_at, decision_note FROM np_sales_doc WHERE company_id = ? AND doc_type = 'Order' AND (created_by = ? OR submitted_by = ?) AND status IN ('Approved', 'Rejected') AND auto_approved = 0 AND decided_at >= ?",
        'req' => "SELECT req_id id, req_no no, status, decided_by, decided_at, decision_note FROM np_requisition WHERE company_id = ? AND (created_by = ? OR submitted_by = ?) AND status IN ('Approved', 'Rejected') AND auto_approved = 0 AND decided_at >= ?",
        'adj' => "SELECT adjustment_id id, adjustment_no no, status, decided_by, decided_at, decision_note FROM np_stock_adjustment WHERE company_id = ? AND (created_by = ? OR created_by = ?) AND status IN ('Approved', 'Rejected') AND decided_at >= ?",
    ];
    foreach ($q as $kind => $sql) {
        $st = $pdo->prepare($sql);
        $st->execute([$cid, $me, $me, $since]);
        foreach ($st->fetchAll() as $r) {
            if ((string) $r['decided_by'] === $me) continue;
            $ok = $r['status'] === 'Approved';
            ctl_notify($pdo, $me, $cid, 'decision', $ok ? 'good' : 'bad', CTL_APPROVALS[$kind][0] . ' ' . $r['no'] . ' was ' . strtolower($r['status']),
                'By ' . ($names[$r['decided_by']] ?? $r['decided_by']) . ($r['decision_note'] ? ': ' . $r['decision_note'] : ''), CTL_APPROVALS[$kind][6], 'dec:' . $cid . ':' . $kind . ':' . $r['id'] . ':' . $r['decided_at']);
        }
    }

    // Once a day: what needs attention in the modules I can open.
    $paths = [];
    foreach (NP_MODULES as $steps) {
        foreach ($steps as [, $path, , $perm]) {
            $paths[$path] = $perm;
        }
    }
    $paths['accounting/receipts.php'] = 'accounting.receipts';
    $today = date('Y-m-d');
    foreach (ana_attention($pdo, $company) as $a) {
        if (in_array($a['icon'], array_column(CTL_APPROVALS, 9), true)) continue; // approvals have their own notifications
        $perm = $paths[$a['page']] ?? null;
        if ($perm && !acc_allowed($pdo, $perm)) continue;
        ctl_notify($pdo, $me, $cid, 'daily', $a['tone'] === 'bad' ? 'bad' : 'warn', $a['text'], $company['name'] . ' · daily check', $a['page'], 'att:' . $cid . ':' . $a['icon'] . ':' . $today);
    }
}

/** The user's notifications: latest first, optionally unread only. */
function ctl_list(PDO $pdo, int $limit = 15, bool $unreadOnly = false, ?string $kind = null): array
{
    $sql = 'SELECT n.*, c.name AS company FROM np_notification n LEFT JOIN np_company c ON c.company_id = n.company_id WHERE n.staff_id = ?' . ($unreadOnly ? ' AND n.read_at IS NULL' : '') . ($kind ? ' AND n.kind = ?' : '') . ' ORDER BY n.read_at IS NULL DESC, n.created_at DESC, n.notif_id DESC LIMIT ' . max(1, min(500, $limit));
    $st = $pdo->prepare($sql);
    $st->execute($kind ? [(string) current_staff_id(), $kind] : [(string) current_staff_id()]);
    return $st->fetchAll();
}

function ctl_unread(PDO $pdo): int
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM np_notification WHERE staff_id = ? AND read_at IS NULL');
    $st->execute([(string) current_staff_id()]);
    return (int) $st->fetchColumn();
}

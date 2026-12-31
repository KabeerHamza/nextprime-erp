<?php

declare(strict_types=1);

/*
 * NextPrime sales tasks sales.* (2026-10-17). Included by accounting/actions.php inside its try block.
 * Price lists (detailed workflow step 1, "Customer & Pricing Setup"): special prices per stock item; a customer on a
 * list gets those prices on new invoices. Items without a price on the list use their standard sale price.
 * Quotations and sales orders (steps 2-3, v7): see sales/sales_lib.php for the status flow and controls.
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/sales_lib.php';

/** Lines of a quotation / order from the form: [[item|null, desc, qty, rate, amount], ...] */
function sales_read_lines(PDO $pdo, int $cid): array
{
    $lines = [];
    foreach (in_lines(['item_desc', 'item_stock', 'item_qty', 'item_rate']) as $row) {
        $desc = mb_substr(trim((string) $row['item_desc']), 0, 255);
        $itemId = (int) $row['item_stock'];
        $qty = in_qty($row['item_qty']);
        $rate = in_amount($row['item_rate']);
        if ($desc === '' && $rate == 0 && $itemId === 0) continue;
        $item = $itemId ? inv_item_in_company($pdo, $cid, $itemId) : null;
        if ($item && $desc === '') $desc = $item['name'];
        if ($desc === '') acc_fail('Each line needs a description.');
        if ($qty <= 0) acc_fail('Quantity must be more than zero for "' . $desc . '".');
        if ($rate < 0) acc_fail('Rate cannot be negative for "' . $desc . '".');
        if ($item) inv_check_qty_decimals($item, $qty);
        $lines[] = [$item, $desc, $qty, $rate, round($qty * $rate, 2)];
    }
    if (!$lines) acc_fail('Add at least one line.');
    if (count($lines) > 100) acc_fail('A document can have at most 100 lines.');
    return $lines;
}

function sales_lock_doc(PDO $pdo, int $cid, int $id, string $type): array
{
    $st = $pdo->prepare('SELECT * FROM np_sales_doc WHERE doc_id = ? AND company_id = ? AND doc_type = ? FOR UPDATE');
    $st->execute([$id, $cid, $type]);
    $doc = $st->fetch();
    if (!$doc) {
        throw new RuntimeException(($type === 'Order' ? 'Sales order' : 'Quotation') . ' not found.');
    }
    return $doc;
}

/** Submits an order: approved at once when within the company's automatic limit, otherwise waits for an approver. */
function sales_submit_order(PDO $pdo, array $company, array $doc, string $staff): string
{
    $limit = (float) $company['so_auto_approve_limit'];
    if ($limit > 0 && (float) $doc['total'] <= $limit + 0.004) {
        $pdo->prepare("UPDATE np_sales_doc SET status = 'Approved', submitted_by = ?, submitted_at = NOW(), decided_by = NULL, decided_at = NOW(), decision_note = 'Approved automatically (within the limit)', auto_approved = 1 WHERE doc_id = ?")->execute([$staff, $doc['doc_id']]);
        acc_log($pdo, $company, 'sales_order', (int) $doc['doc_id'], 'approve', $doc['doc_no'] . ' approved automatically: within the limit of ' . number_format($limit, 2));
        return 'Approved';
    }
    $pdo->prepare("UPDATE np_sales_doc SET status = 'Submitted', submitted_by = ?, submitted_at = NOW(), decided_by = NULL, decided_at = NULL, decision_note = NULL, auto_approved = 0 WHERE doc_id = ?")->execute([$staff, $doc['doc_id']]);
    acc_log($pdo, $company, 'sales_order', (int) $doc['doc_id'], 'submit', $doc['doc_no'] . ' submitted for approval');
    acc_mail_event($pdo, $company, 'so', (int) $doc['doc_id'], 'submitted');
    return 'Submitted';
}

function sales_price_list_in_company(PDO $pdo, int $cid, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM np_price_list WHERE price_list_id = ? AND company_id = ?');
    $st->execute([$id, $cid]);
    $row = $st->fetch();
    if (!$row) {
        throw new RuntimeException('Price list not found.');
    }
    return $row;
}

switch ($task) {

    // ------------------------------------------------------------ quotations and orders
    case 'sales.doc.save': {
        $type = ($_POST['doc_type'] ?? '') === 'Order' ? 'Order' : 'Quotation';
        acc_need($pdo, $type === 'Order' ? 'sales.orders.create' : 'sales.quotations.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['doc_id'] ?? 0);
        $customer = acc_customer_in_company($pdo, $cid, (int) ($_POST['customer_id'] ?? 0));
        if ((int) $customer['is_active'] !== 1) acc_fail('This customer is inactive.');
        $date = in_date('doc_date', $company);
        $valid = $type === 'Quotation' ? acc_valid_date(in_str('valid_until', 10)) : null;
        $expected = $type === 'Order' ? acc_valid_date(in_str('expected_date', 10)) : null;
        if ($valid && $valid < $date) acc_fail('"Valid until" cannot be before the quotation date.');
        if ($expected && $expected < $date) acc_fail('The delivery date cannot be before the order date.');
        $whId = null;
        if ($type === 'Order') {
            $whId = (int) inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0))['warehouse_id'];
        }
        $lines = sales_read_lines($pdo, $cid);
        $subtotal = round(array_sum(array_column($lines, 4)), 2);
        $discount = in_amount($_POST['discount'] ?? 0);
        if ($discount < 0 || $discount > $subtotal) acc_fail('Discount must be between zero and the subtotal.');
        $taxCode = null;
        if ((int) ($_POST['tax_code_id'] ?? 0)) {
            $taxCode = acc_tax_codes($pdo, $cid)[(int) $_POST['tax_code_id']] ?? null;
            if (!$taxCode) acc_fail('Choose an active tax code.');
        }
        $taxRate = $taxCode ? (float) $taxCode['rate'] : 0.0;
        $tax = round(($subtotal - $discount) * $taxRate / 100, 2);
        $total = round($subtotal - $discount + $tax, 2);
        if ($total <= 0) acc_fail('The total must be more than zero.');
        $submit = ($_POST['submit_now'] ?? '0') === '1';
        $head = ['customer_id' => $customer['customer_id'], 'doc_date' => $date, 'valid_until' => $valid, 'expected_date' => $expected, 'warehouse_id' => $whId,
            'reference' => in_str('reference', 100) ?: null, 'notes' => in_str('notes', 500) ?: null, 'tax_code_id' => $taxCode ? (int) $taxCode['tax_code_id'] : null,
            'tax_rate' => $taxRate, 'subtotal' => $subtotal, 'discount' => $discount, 'tax_amount' => $tax, 'total' => $total];

        $pdo->beginTransaction();
        if ($id > 0) {
            $doc = sales_lock_doc($pdo, $cid, $id, $type);
            $editable = $type === 'Order' ? ['Draft', 'Rejected'] : ['Draft', 'Sent'];
            if (!in_array($doc['status'], $editable, true)) {
                $pdo->rollBack();
                acc_fail($doc['doc_no'] . ' is ' . strtolower($doc['status']) . ' and can no longer be edited.');
            }
            $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($head)));
            $pdo->prepare("UPDATE np_sales_doc SET $set" . ($type === 'Order' ? ", status = 'Draft'" : '') . ' WHERE doc_id = :id')->execute($head + ['id' => $id]);
            $pdo->prepare('DELETE FROM np_sales_doc_line WHERE doc_id = ?')->execute([$id]);
            $no = $doc['doc_no'];
        } else {
            $token = trim((string) ($_POST['post_token'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $token)) {
                $pdo->rollBack();
                acc_fail('This form is out of date. Reload the page and try again.');
            }
            $no = acc_next_number($pdo, $cid, $type === 'Order' ? 'sales_order' : 'quotation', $type === 'Order' ? 'SO-' : 'QT-');
            $cols = array_keys($head);
            $pdo->prepare('INSERT INTO np_sales_doc (company_id, doc_type, doc_no, ' . implode(', ', $cols) . ', post_token, created_by) VALUES (:company_id, :doc_type, :doc_no, :' . implode(', :', $cols) . ', :token, :created_by)')
                ->execute($head + ['company_id' => $cid, 'doc_type' => $type, 'doc_no' => $no, 'token' => $token, 'created_by' => $staff]);
            $id = (int) $pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO np_sales_doc_line (doc_id, item_id, description, quantity, rate, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($lines as $i => [$item, $desc, $qty, $rate, $amount]) {
            $ins->execute([$id, $item ? $item['item_id'] : null, $desc, $qty, $rate, $amount, $i + 1]);
        }
        $status = $type === 'Order' ? 'Draft' : 'Draft';
        if ($submit) {
            if ($type === 'Order') {
                $status = sales_submit_order($pdo, $company, ['doc_id' => $id, 'doc_no' => $no, 'total' => $total], $staff);
            } else {
                $pdo->prepare("UPDATE np_sales_doc SET status = 'Sent' WHERE doc_id = ?")->execute([$id]);
                $status = 'Sent';
            }
        }
        acc_log($pdo, $company, $type === 'Order' ? 'sales_order' : 'quotation', $id, 'save', ($type === 'Order' ? 'Sales order ' : 'Quotation ') . $no . ' saved for ' . $customer['name'] . ' (' . $status . ')', null,
            $head + ['lines' => array_map(static fn ($l) => [$l[1], $l[2], $l[3]], $lines)]);
        $pdo->commit();
        $msg = ['Draft' => ' saved as a draft.', 'Sent' => ' saved and marked as sent to the customer.', 'Submitted' => ' submitted for approval.', 'Approved' => ' approved automatically (within the limit). It can be invoiced now.'][$status];
        acc_out(['message' => $no . $msg, 'doc_id' => $id, 'doc_status' => $status]);
    }

    case 'sales.doc.get': {
        if (!acc_allowed($pdo, 'sales.quotations.view') && !acc_allowed($pdo, 'sales.orders.view') && !acc_allowed($pdo, 'sales.invoices.post')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $doc = sales_doc($pdo, $cid, (int) ($_POST['doc_id'] ?? 0));
        if (!$doc) acc_fail('Document not found.', 404);
        $matrix = inv_qty_matrix($pdo, $cid);
        foreach ($doc['lines'] as &$l) {
            $l['available'] = $l['item_id'] ? ($doc['warehouse_id'] ? ($matrix[(int) $l['item_id']][(int) $doc['warehouse_id']] ?? 0) : array_sum($matrix[(int) $l['item_id']] ?? [])) : null;
        }
        unset($l);
        $isOrder = $doc['doc_type'] === 'Order';
        $mine = in_array($staff, [(string) $doc['created_by'], (string) $doc['submitted_by']], true);
        $create = acc_allowed($pdo, $isOrder ? 'sales.orders.create' : 'sales.quotations.create');
        $approve = acc_allowed($pdo, 'sales.orders.approve');
        $nothingInvoiced = !array_filter($doc['lines'], static fn ($l) => (float) $l['invoiced_qty'] > 0 || (float) $l['delivered_qty'] > 0);
        acc_out(['doc' => $doc, 'expired' => sales_quote_expired($doc), 'symbol' => $company['currency_symbol'], 'can' => [
            'edit' => $create && in_array($doc['status'], $isOrder ? ['Draft', 'Rejected'] : ['Draft', 'Sent'], true),
            'send' => !$isOrder && $create && $doc['status'] === 'Draft',
            'convert' => !$isOrder && acc_allowed($pdo, 'sales.orders.create') && in_array($doc['status'], ['Draft', 'Sent'], true),
            'decline' => !$isOrder && $create && in_array($doc['status'], ['Draft', 'Sent'], true),
            'submit' => $isOrder && $create && in_array($doc['status'], ['Draft', 'Rejected'], true),
            'decide' => $isOrder && $doc['status'] === 'Submitted' && $approve && (!$mine || (int) $company['allow_self_approval'] === 1),
            'self_blocked' => $isOrder && $doc['status'] === 'Submitted' && $approve && $mine && (int) $company['allow_self_approval'] !== 1,
            'invoice' => $isOrder && in_array($doc['status'], ['Approved', 'Partly invoiced'], true) && acc_allowed($pdo, 'sales.invoices.post') && array_filter($doc['lines'], static fn ($l) => $l['to_invoice'] > 0),
            'deliver' => $isOrder && in_array($doc['status'], ['Approved', 'Partly invoiced'], true) && acc_allowed($pdo, 'sales.deliveries.create') && array_filter($doc['lines'], static fn ($l) => $l['to_deliver'] > 0),
            'cancel' => $create && ($isOrder ? in_array($doc['status'], ['Draft', 'Submitted', 'Approved', 'Rejected'], true) && $nothingInvoiced : in_array($doc['status'], ['Draft', 'Sent'], true)),
        ]]);
    }

    case 'sales.doc.status': {
        // Quotation: send / decline / cancel. Order: submit / cancel. (Approval is sales.order.decide.)
        $action = (string) ($_POST['action'] ?? '');
        $type = ($_POST['doc_type'] ?? '') === 'Order' ? 'Order' : 'Quotation';
        acc_need($pdo, $type === 'Order' ? 'sales.orders.create' : 'sales.quotations.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $reason = in_str('reason', 255);
        $pdo->beginTransaction();
        $doc = sales_lock_doc($pdo, $cid, (int) ($_POST['doc_id'] ?? 0), $type);
        $fail = static function (string $m) use ($pdo): never { $pdo->rollBack(); acc_fail($m); };
        if ($type === 'Quotation' && $action === 'send') {
            if ($doc['status'] !== 'Draft') $fail($doc['doc_no'] . ' is already ' . strtolower($doc['status']) . '.');
            $pdo->prepare("UPDATE np_sales_doc SET status = 'Sent' WHERE doc_id = ?")->execute([$doc['doc_id']]);
            $msg = $doc['doc_no'] . ' marked as sent to the customer.';
        } elseif ($type === 'Quotation' && $action === 'decline') {
            if (!in_array($doc['status'], ['Draft', 'Sent'], true)) $fail($doc['doc_no'] . ' is ' . strtolower($doc['status']) . '.');
            if (mb_strlen($reason) < 3) $fail('Say why the customer declined, e.g. "Price too high".');
            $pdo->prepare("UPDATE np_sales_doc SET status = 'Declined', decision_note = ? WHERE doc_id = ?")->execute([$reason, $doc['doc_id']]);
            $msg = $doc['doc_no'] . ' marked as declined.';
        } elseif ($type === 'Order' && $action === 'submit') {
            if (!in_array($doc['status'], ['Draft', 'Rejected'], true)) $fail($doc['doc_no'] . ' is already ' . strtolower($doc['status']) . '.');
            $status = sales_submit_order($pdo, $company, $doc, $staff);
            $msg = $doc['doc_no'] . ($status === 'Approved' ? ' approved automatically (within the limit).' : ' submitted for approval.');
        } elseif ($action === 'cancel') {
            if (mb_strlen($reason) < 3) $fail('Give a short reason for cancelling.');
            $ok = $type === 'Order' ? ['Draft', 'Submitted', 'Approved', 'Rejected'] : ['Draft', 'Sent'];
            if (!in_array($doc['status'], $ok, true)) $fail($doc['doc_no'] . ' is ' . strtolower($doc['status']) . ' and cannot be cancelled.');
            $inv = $pdo->prepare('SELECT SUM(invoiced_qty) FROM np_sales_doc_line WHERE doc_id = ?');
            $inv->execute([$doc['doc_id']]);
            if ((float) $inv->fetchColumn() > 0) $fail('Part of ' . $doc['doc_no'] . ' has been invoiced. Reverse those invoices first.');
            $pdo->prepare("UPDATE np_sales_doc SET status = 'Cancelled', decision_note = ? WHERE doc_id = ?")->execute([$reason, $doc['doc_id']]);
            $msg = $doc['doc_no'] . ' cancelled.';
        } else {
            $fail('Unknown action.');
        }
        acc_log($pdo, $company, $type === 'Order' ? 'sales_order' : 'quotation', (int) $doc['doc_id'], $action, $msg . ($reason ? ' ' . $reason : ''), ['status' => $doc['status']]);
        $pdo->commit();
        acc_out(['message' => $msg]);
    }

    case 'sales.quote.convert': {
        // Quotation accepted: copy it into a new sales order (draft) and mark the quotation Accepted.
        acc_need($pdo, 'sales.orders.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $pdo->beginTransaction();
        $q = sales_lock_doc($pdo, $cid, (int) ($_POST['doc_id'] ?? 0), 'Quotation');
        if (!in_array($q['status'], ['Draft', 'Sent'], true)) {
            $pdo->rollBack();
            acc_fail($q['doc_no'] . ' is ' . strtolower($q['status']) . ' and cannot be converted.');
        }
        $wh = $pdo->prepare('SELECT warehouse_id FROM np_warehouse WHERE company_id = ? AND is_active = 1 ORDER BY warehouse_id LIMIT 1');
        $wh->execute([$cid]);
        $whId = (int) ($_POST['warehouse_id'] ?? 0) ?: (int) $wh->fetchColumn();
        inv_warehouse_in_company($pdo, $cid, $whId);
        $no = acc_next_number($pdo, $cid, 'sales_order', 'SO-');
        $pdo->prepare("INSERT INTO np_sales_doc (company_id, doc_type, doc_no, customer_id, doc_date, warehouse_id, reference, notes, tax_code_id, tax_rate, subtotal, discount, tax_amount, total, source_doc_id, created_by)
            SELECT company_id, 'Order', ?, customer_id, CURDATE(), ?, reference, notes, tax_code_id, tax_rate, subtotal, discount, tax_amount, total, doc_id, ? FROM np_sales_doc WHERE doc_id = ?")
            ->execute([$no, $whId, $staff, $q['doc_id']]);
        $oid = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO np_sales_doc_line (doc_id, item_id, description, quantity, rate, amount, sort_order) SELECT ?, item_id, description, quantity, rate, amount, sort_order FROM np_sales_doc_line WHERE doc_id = ?')->execute([$oid, $q['doc_id']]);
        $pdo->prepare("UPDATE np_sales_doc SET status = 'Accepted' WHERE doc_id = ?")->execute([$q['doc_id']]);
        acc_log($pdo, $company, 'quotation', (int) $q['doc_id'], 'convert', $q['doc_no'] . ' accepted and converted to sales order ' . $no);
        $pdo->commit();
        acc_out(['message' => $q['doc_no'] . ' converted to sales order ' . $no . ' (draft). Check it and submit it for approval.', 'doc_id' => $oid]);
    }

    // ------------------------------------------------------------ delivery notes (GDN)
    case 'sales.gdn.save': {
        acc_need($pdo, 'sales.deliveries.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $date = in_date('delivery_date', $company);
        $token = trim((string) ($_POST['post_token'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $token)) acc_fail('This form is out of date. Reload the page and try again.');
        $pdo->beginTransaction();
        $order = sales_lock_doc($pdo, $cid, (int) ($_POST['sales_doc_id'] ?? 0), 'Order');
        $fail = static function (string $m) use ($pdo): never { $pdo->rollBack(); acc_fail($m); };
        if (!in_array($order['status'], ['Approved', 'Partly invoiced'], true)) $fail($order['doc_no'] . ' is ' . strtolower($order['status']) . '. Goods are delivered against an approved order.');
        if ($date < $order['doc_date']) $fail('The delivery date cannot be before the order date.');
        $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0) ?: (int) $order['warehouse_id']);
        $doc = sales_doc($pdo, $cid, (int) $order['doc_id']);
        $byLine = array_column($doc['lines'], null, 'line_id');
        $lines = [];
        foreach (in_lines(['order_line_id', 'qty', 'lots']) as $row) {
            $q = in_qty($row['qty']);
            if ($q == 0) continue;
            $ol = $byLine[(int) $row['order_line_id']] ?? null;
            if (!$ol || !$ol['item_id']) $fail('A line does not belong to ' . $order['doc_no'] . ' or is not a stock item.');
            if ($q < 0) $fail('Quantities cannot be negative.');
            if ($q > $ol['to_deliver'] + 0.0005) $fail('Only ' . inv_qty($ol['to_deliver']) . ' of "' . $ol['description'] . '" is still to deliver on ' . $order['doc_no'] . '.');
            $item = inv_item_in_company($pdo, $cid, (int) $ol['item_id'], false);
            inv_check_qty_decimals($item, $q);
            $lines[] = [$ol, $q, $item['tracking'] !== 'None' ? inv_lot_spec($row['lots']) : []];
        }
        if (!$lines) $fail('Enter the quantity delivered on at least one line.');
        inv_lock_items($pdo, array_map(static fn ($l) => (int) $l[0]['item_id'], $lines));
        $no = acc_next_number($pdo, $cid, 'delivery', 'GDN-');
        $pdo->prepare('INSERT INTO np_delivery (company_id, delivery_no, sales_doc_id, customer_id, warehouse_id, delivery_date, vehicle, driver, ship_to, notes, post_token, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$cid, $no, $order['doc_id'], $order['customer_id'], $wh['warehouse_id'], $date, in_str('vehicle', 60) ?: null, in_str('driver', 100) ?: null, in_str('ship_to') ?: null, in_str('notes', 500) ?: null, $token, $staff]);
        $did = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO np_delivery_line (delivery_id, order_line_id, item_id, description, quantity) VALUES (?, ?, ?, ?, ?)');
        $upd = $pdo->prepare('UPDATE np_sales_doc_line SET delivered_qty = delivered_qty + ? WHERE line_id = ?');
        foreach ($lines as [$ol, $q, $lots]) {
            $ins->execute([$did, $ol['line_id'], $ol['item_id'], $ol['description'], $q]);
            $upd->execute([$q, $ol['line_id']]);
            inv_issue($pdo, $company, (int) $ol['item_id'], (int) $wh['warehouse_id'], $q, $date, 'Delivery', $did, $no, 'Delivered to ' . $doc['customer_name'], $lots);
        }
        acc_log($pdo, $company, 'delivery', $did, 'post', 'Delivery note ' . $no . ' for ' . $order['doc_no'] . ' (' . $doc['customer_name'] . ') from ' . $wh['name'], null,
            ['lines' => array_map(static fn ($l) => [$l[0]['description'], $l[1]], $lines)]);
        $pdo->commit();
        acc_out(['message' => 'Delivery note ' . $no . ' posted: ' . count($lines) . ' item' . (count($lines) === 1 ? '' : 's') . ' left ' . $wh['name'] . '. Raise the invoice from it when ready.', 'delivery_id' => $did]);
    }

    case 'sales.gdn.get': {
        if (!acc_allowed($pdo, 'sales.deliveries.view') && !acc_allowed($pdo, 'sales.invoices.post')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $d = sales_delivery($pdo, (int) $company['company_id'], (int) ($_POST['delivery_id'] ?? 0));
        if (!$d) acc_fail('Delivery note not found.', 404);
        $open = array_filter($d['lines'], static fn ($l) => $l['to_invoice'] > 0);
        acc_out(['delivery' => $d, 'symbol' => $company['currency_symbol'], 'can' => [
            'invoice' => $d['status'] !== 'Reversed' && $open && acc_allowed($pdo, 'sales.invoices.post'),
            'reverse' => $d['status'] === 'Posted' && acc_allowed($pdo, 'sales.deliveries.reverse'),
        ]]);
    }

    case 'sales.gdn.reverse': {
        acc_need($pdo, 'sales.deliveries.reverse');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $reason = in_str('reason', 255);
        if (mb_strlen($reason) < 3) acc_fail('Give a short reason for the reversal.');
        $date = date('Y-m-d');
        if (!empty($company['locked_until']) && $date <= $company['locked_until']) acc_fail('The books are closed up to ' . acc_date($company['locked_until']) . '.');
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM np_delivery WHERE delivery_id = ? AND company_id = ? FOR UPDATE');
        $st->execute([(int) ($_POST['delivery_id'] ?? 0), $cid]);
        $d = $st->fetch();
        if (!$d) { $pdo->rollBack(); acc_fail('Delivery note not found.', 404); }
        if ($d['status'] !== 'Posted') { $pdo->rollBack(); acc_fail($d['delivery_no'] . ($d['status'] === 'Reversed' ? ' is already reversed.' : ' has been invoiced. Reverse its invoices first.')); }
        sales_lock_doc($pdo, $cid, (int) $d['sales_doc_id'], 'Order');
        // Goods come back: opposite moves at the same cost.
        inv_reverse_source($pdo, $company, 'Delivery', (int) $d['delivery_id'], $date, $d['delivery_no']);
        $pdo->prepare('UPDATE np_sales_doc_line ol JOIN np_delivery_line l ON l.order_line_id = ol.line_id SET ol.delivered_qty = GREATEST(ol.delivered_qty - l.quantity, 0) WHERE l.delivery_id = ?')->execute([$d['delivery_id']]);
        $pdo->prepare("UPDATE np_delivery SET status = 'Reversed', reversed_by = ?, reversed_at = NOW(), reverse_reason = ? WHERE delivery_id = ?")->execute([$staff, $reason, $d['delivery_id']]);
        acc_log($pdo, $company, 'delivery', (int) $d['delivery_id'], 'reverse', $d['delivery_no'] . ' reversed: ' . $reason, ['status' => 'Posted'], ['status' => 'Reversed']);
        $pdo->commit();
        acc_out(['message' => $d['delivery_no'] . ' reversed. The goods are back in stock and can be delivered again.']);
    }

    // ------------------------------------------------------------ credit notes and refunds
    case 'sales.cn.invoices': {
        if (!acc_allowed($pdo, 'sales.credit_notes.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $customer = acc_customer_in_company($pdo, $cid, (int) ($_POST['customer_id'] ?? 0));
        $balance = (float) (acc_accounts($pdo, $cid)[(int) $customer['account_id']]['balance'] ?? 0);
        acc_out(['invoices' => sales_creditable_invoices($pdo, $cid, (int) $customer['customer_id']), 'balance' => $balance, 'symbol' => $company['currency_symbol']]);
    }

    case 'sales.cn.lots': {
        // Batch / serial numbers that left on an invoice (itself or its delivery note), for "which ones came back".
        if (!acc_allowed($pdo, 'sales.credit_notes.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $st = $pdo->prepare("SELECT voucher_id, delivery_id FROM np_voucher WHERE voucher_id = ? AND company_id = ? AND voucher_type = 'Sales'");
        $st->execute([(int) ($_POST['invoice_id'] ?? 0), (int) $company['company_id']]);
        $inv = $st->fetch();
        if (!$inv) acc_fail('Invoice not found.', 404);
        $item = inv_tracking($pdo, (int) ($_POST['item_id'] ?? 0));
        $lots = [];
        foreach (inv_sold_lots($pdo, (int) $inv['voucher_id'], $inv['delivery_id'] ? (int) $inv['delivery_id'] : null, (int) $item['item_id']) as $l) {
            if ($item['tracking'] === 'Serial' && inv_lot_balance($pdo, (int) $l['lot_id']) > 0.0005) continue; // already back in stock
            $lots[] = ['lot_id' => (int) $l['lot_id'], 'lot_no' => $l['lot_no'], 'qty' => (float) $l['qty'], 'expiry_date' => null];
        }
        acc_out(['lots' => $lots, 'known' => []]);
    }

    case 'sales.cn.save': {
        acc_need($pdo, 'sales.credit_notes.post');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $date = in_date('voucher_date', $company);
        $reason = in_str('narration', 500);
        if (mb_strlen($reason) < 3) acc_fail('Say why the customer is being credited, e.g. "2 bags returned damaged".');
        $token = acc_post_token($pdo, $cid);
        $restock = ($_POST['restock'] ?? '1') === '1';
        $refundNow = ($_POST['refund_now'] ?? '0') === '1';

        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM np_voucher WHERE voucher_id = ? AND company_id = ? AND voucher_type = 'Sales' FOR UPDATE");
        $st->execute([(int) ($_POST['invoice_id'] ?? 0), $cid]);
        $inv = $st->fetch();
        $fail = static function (string $m) use ($pdo): never { if ($pdo->inTransaction()) $pdo->rollBack(); acc_fail($m); };
        if (!$inv || $inv['status'] !== 'Posted') $fail('Choose a posted sales invoice.');
        if ($date < $inv['voucher_date']) $fail('A credit note cannot be dated before its invoice (' . acc_date($inv['voucher_date']) . ').');
        $customer = acc_customer_in_company($pdo, $cid, (int) $inv['customer_id']);
        $il = $pdo->prepare('SELECT * FROM np_invoice_item WHERE voucher_id = ? FOR UPDATE');
        $il->execute([$inv['voucher_id']]);
        $src = array_column($il->fetchAll(), null, 'item_id');
        $lines = [];
        $lotSpecs = [];
        foreach (in_lines(['src_item', 'qty', 'rate', 'lots']) as $row) {
            $lotSpecs[(int) $row['src_item']] = $row['lots'];
            $q = in_qty($row['qty']);
            if ($q == 0) continue;
            $o = $src[(int) $row['src_item']] ?? null;
            if (!$o) $fail('A line does not belong to ' . $inv['voucher_no'] . '. Reload and try again.');
            $left = round((float) $o['quantity'] - (float) $o['credited_qty'], 3);
            $rate = in_amount($row['rate']);
            if ($q < 0) $fail('Quantities cannot be negative.');
            if ($q > $left + 0.0005) $fail('Only ' . inv_qty($left) . ' of "' . $o['description'] . '" can still be credited on ' . $inv['voucher_no'] . '.');
            if ($rate <= 0 || $rate > (float) $o['rate'] + 0.004) $fail('The credit rate for "' . $o['description'] . '" must be more than zero and not above the invoice rate (' . number_format((float) $o['rate'], 2) . ').');
            $lines[] = [$o, $q, $rate, round($q * $rate, 2)];
        }
        if (!$lines) $fail('Enter the quantity to credit on at least one line.');
        $wh = null;
        if ($restock && array_filter($lines, static fn ($l) => $l[0]['stock_item_id'])) {
            $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0));
        }
        $gross = round(array_sum(array_column($lines, 3)), 2);
        $discShare = (float) $inv['subtotal'] > 0 ? round($gross * (float) $inv['discount'] / (float) $inv['subtotal'], 2) : 0.0;
        $net = round($gross - $discShare, 2);
        $tax = round($net * (float) $inv['tax_rate'] / 100, 2);
        $total = round($net + $tax, 2);
        $returns = acc_system_account($pdo, $cid, 'sales_returns');
        $discAcc = acc_system_account($pdo, $cid, 'discount');
        $taxAcc = null;
        if ($tax > 0) {
            $tc = $inv['tax_code_id'] ? (acc_tax_codes($pdo, $cid, false)[(int) $inv['tax_code_id']] ?? null) : null;
            $taxAcc = $tc && $tc['account_id'] ? (int) $tc['account_id'] : (int) (acc_system_account($pdo, $cid, 'vat_output')['account_id'] ?? 0);
        }
        if (!$returns || ($discShare > 0 && !$discAcc) || ($tax > 0 && !$taxAcc)) $fail('The built-in Sales Returns, Discount Allowed or VAT ledger is missing.');

        $no = acc_next_number($pdo, $cid, 'credit_note', 'CN-');
        $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, customer_id, against_voucher_id, reference, narration, subtotal, discount, tax_rate, tax_code_id, tax_amount, total, post_token, created_by)
            VALUES (?, 'CreditNote', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$cid, $no, $date, $customer['customer_id'], $inv['voucher_id'], $inv['voucher_no'], $reason, $gross, $discShare, $inv['tax_rate'], $inv['tax_code_id'], $tax, $total, $token, $staff]);
        $cn = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO np_invoice_item (voucher_id, stock_item_id, warehouse_id, source_item_id, description, quantity, rate, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $upd = $pdo->prepare('UPDATE np_invoice_item SET credited_qty = credited_qty + ? WHERE item_id = ?');
        $returned = 0;
        foreach ($lines as $i => [$o, $q, $rate, $amount]) {
            $back = $restock && $o['stock_item_id'];
            $ins->execute([$cn, $o['stock_item_id'], $back ? $wh['warehouse_id'] : null, $o['item_id'], $o['description'], $q, $rate, $amount, $i + 1]);
            $upd->execute([$q, $o['item_id']]);
            if ($back) {
                inv_receive($pdo, $company, (int) $o['stock_item_id'], (int) $wh['warehouse_id'], $q, sales_original_cost($pdo, $inv, (int) $o['stock_item_id']), $date, 'Return', $cn, $no, 'Returned by ' . $customer['name'],
                    inv_return_spec($pdo, (int) $inv['voucher_id'], $inv['delivery_id'] ? (int) $inv['delivery_id'] : null, (int) $o['stock_item_id'], $q, inv_lot_spec($lotSpecs[(int) $o['item_id']] ?? '')));
                $returned++;
            }
        }
        $post = [[(int) $returns['account_id'], $gross, 0, 'Returns / credit on ' . $inv['voucher_no']]];
        if ($discShare > 0) $post[] = [(int) $discAcc['account_id'], 0, $discShare, 'Discount share on ' . $no];
        if ($tax > 0) $post[] = [$taxAcc, $tax, 0, 'VAT credited on ' . $no];
        $post[] = [(int) $customer['account_id'], 0, $total, 'Credit note ' . $no];
        acc_post_lines($pdo, $cid, $cn, $post);

        // The credit settles what is still owed on the invoice first.
        $owed = 0.0;
        foreach (acc_invoices($pdo, $cid, ['customer_id' => $customer['customer_id'], 'posted_only' => true]) as $x) {
            if ((int) $x['voucher_id'] === (int) $inv['voucher_id']) $owed = $x['outstanding'];
        }
        $alloc = round(min($total, max($owed, 0)), 2);
        if ($alloc > 0) {
            $pdo->prepare('INSERT INTO np_receipt_allocation (receipt_voucher_id, invoice_voucher_id, amount) VALUES (?, ?, ?)')->execute([$cn, $inv['voucher_id'], $alloc]);
        }
        $excess = round($total - $alloc, 2);
        $rfNo = null;
        if ($refundNow && $excess > 0) {
            $acc = acc_account_in_company($pdo, $cid, (int) ($_POST['refund_account'] ?? 0));
            if (!in_array($acc['group_name'], ['Cash-in-Hand', 'Bank Accounts'], true)) $fail('Refund from a cash or bank ledger.');
            $rfNo = acc_next_number($pdo, $cid, 'refund', 'RF-');
            $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, customer_id, against_voucher_id, reference, narration, total, payment_mode, created_by) VALUES (?, 'Refund', ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$cid, $rfNo, $date, $customer['customer_id'], $cn, $no, 'Refund of credit note ' . $no, $excess, $acc['group_name'] === 'Cash-in-Hand' ? 'Cash' : 'Bank', $staff]);
            $rf = (int) $pdo->lastInsertId();
            acc_post_lines($pdo, $cid, $rf, [[(int) $customer['account_id'], $excess, 0, 'Refund ' . $rfNo], [(int) $acc['account_id'], 0, $excess, 'Refund to ' . $customer['name']]]);
        }
        acc_log($pdo, $company, 'voucher', $cn, 'post', 'Credit note ' . $no . ' for ' . $customer['name'] . ' against ' . $inv['voucher_no'] . ($returned ? ', ' . $returned . ' line(s) back into ' . $wh['name'] : '') . ($rfNo ? ', refunded on ' . $rfNo : ''), null,
            ['total' => $total, 'gross' => $gross, 'discount' => $discShare, 'tax' => $tax, 'settled' => $alloc, 'refund' => $rfNo ? $excess : 0, 'lines' => array_map(static fn ($l) => [$l[0]['description'], $l[1], $l[2]], $lines)]);
        $pdo->commit();
        $msg = 'Credit note ' . $no . ' posted for ' . acc_money($total, $company['currency_symbol']) . '.';
        if ($alloc > 0) $msg .= ' ' . acc_money($alloc, $company['currency_symbol']) . ' settles ' . $inv['voucher_no'] . '.';
        if ($excess > 0) $msg .= $rfNo ? ' ' . acc_money($excess, $company['currency_symbol']) . ' refunded (' . $rfNo . ').' : ' ' . acc_money($excess, $company['currency_symbol']) . ' is held for the customer as credit.';
        if ($returned) $msg .= ' Returned goods are back in ' . $wh['name'] . '.';
        acc_out(['message' => $msg, 'voucher_id' => $cn]);
    }

    case 'sales.refund.save': {
        // Pays back credit a customer holds (their ledger is in credit), e.g. an overpayment or an earlier credit note.
        acc_need($pdo, 'sales.credit_notes.post');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $customer = acc_customer_in_company($pdo, $cid, (int) ($_POST['customer_id'] ?? 0));
        $date = in_date('voucher_date', $company);
        $amount = in_amount($_POST['amount'] ?? 0);
        $acc = acc_account_in_company($pdo, $cid, (int) ($_POST['refund_account'] ?? 0));
        if (!in_array($acc['group_name'], ['Cash-in-Hand', 'Bank Accounts'], true)) acc_fail('Refund from a cash or bank ledger.');
        $credit = -(float) (acc_accounts($pdo, $cid)[(int) $customer['account_id']]['balance'] ?? 0);
        if ($amount <= 0) acc_fail('Enter the amount to refund.');
        if ($amount > $credit + 0.004) acc_fail($customer['name'] . ' holds ' . acc_money(max($credit, 0), $company['currency_symbol']) . ' in credit. You cannot refund more than that.');
        $token = acc_post_token($pdo, $cid);
        $pdo->beginTransaction();
        $no = acc_next_number($pdo, $cid, 'refund', 'RF-');
        $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, customer_id, reference, narration, total, payment_mode, post_token, created_by) VALUES (?, 'Refund', ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$cid, $no, $date, $customer['customer_id'], in_str('reference', 100) ?: null, in_str('narration', 500) ?: 'Refund of customer credit', $amount, $acc['group_name'] === 'Cash-in-Hand' ? 'Cash' : 'Bank', $token, $staff]);
        $rf = (int) $pdo->lastInsertId();
        acc_post_lines($pdo, $cid, $rf, [[(int) $customer['account_id'], $amount, 0, 'Refund ' . $no], [(int) $acc['account_id'], 0, $amount, 'Refund to ' . $customer['name']]]);
        acc_log($pdo, $company, 'voucher', $rf, 'post', 'Refund ' . $no . ' of ' . number_format($amount, 2) . ' to ' . $customer['name']);
        $pdo->commit();
        acc_out(['message' => 'Refund ' . $no . ' of ' . acc_money($amount, $company['currency_symbol']) . ' posted to ' . $customer['name'] . '.', 'voucher_id' => $rf]);
    }

    case 'sales.order.decide': {
        acc_need($pdo, 'sales.orders.approve');
        $company = acc_need_company_row($pdo);
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $note = in_str('reason', 255);
        if (!$approve && mb_strlen($note) < 3) acc_fail('Say why the order is rejected.');
        $pdo->beginTransaction();
        $doc = sales_lock_doc($pdo, (int) $company['company_id'], (int) ($_POST['doc_id'] ?? 0), 'Order');
        if ($doc['status'] !== 'Submitted') {
            $pdo->rollBack();
            acc_fail($doc['doc_no'] . ' is ' . strtolower($doc['status']) . '. Only submitted orders can be approved or rejected.');
        }
        $self = np_self_approval($company, [$doc['created_by'], $doc['submitted_by']], 'sales order');
        $status = $approve ? 'Approved' : 'Rejected';
        $pdo->prepare('UPDATE np_sales_doc SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ?, self_approved = ? WHERE doc_id = ?')->execute([$status, $staff, $note ?: null, $self ? 1 : 0, $doc['doc_id']]);
        acc_mail_event($pdo, $company, 'so', (int) $doc['doc_id'], 'decided');
        acc_log($pdo, $company, 'sales_order', (int) $doc['doc_id'], $approve ? 'approve' : 'reject', $doc['doc_no'] . ' ' . strtolower($status) . ($self ? ' by its own maker (self-approval allowed by company setting)' : '') . ($note ? ': ' . $note : ''), ['status' => 'Submitted'], ['status' => $status], $self);
        $pdo->commit();
        acc_out(['message' => $doc['doc_no'] . ($approve ? ' approved. It can be invoiced now.' : ' rejected. The maker can edit and resubmit it.')]);
    }

    case 'sales.pricelist.save': {
        // Name, description and all its prices in one save (the page edits the whole grid at once).
        acc_need($pdo, 'sales.price_lists.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['price_list_id'] ?? 0);
        $name = in_str('name', 100);
        if (mb_strlen($name) < 2) acc_fail('Enter the price list name, e.g. "Wholesale" or "Distributors".');
        $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_price_list WHERE company_id = ? AND name = ? AND price_list_id <> ?');
        $dupe->execute([$cid, $name, $id]);
        if ((int) $dupe->fetchColumn() > 0) acc_fail('A price list called "' . $name . '" already exists.');

        $items = inv_items($pdo, $cid);
        $prices = [];
        foreach ((array) ($_POST['price'] ?? []) as $itemId => $value) {
            $itemId = (int) $itemId;
            $raw = trim((string) $value);
            if ($raw === '') continue; // no special price: the standard sale price applies
            if (!isset($items[$itemId])) acc_fail('An item on the list is not in this company. Reload and try again.');
            $rate = in_amount($raw);
            if ($rate < 0) acc_fail('Prices cannot be negative (' . $items[$itemId]['name'] . ').');
            $prices[$itemId] = $rate;
        }

        $pdo->beginTransaction();
        if ($id > 0) {
            $old = sales_price_list_in_company($pdo, $cid, $id);
            $pdo->prepare('UPDATE np_price_list SET name = ?, description = ? WHERE price_list_id = ?')->execute([$name, in_str('description') ?: null, $id]);
            $before = $pdo->prepare('SELECT item_id, rate FROM np_price_list_item WHERE price_list_id = ?');
            $before->execute([$id]);
            $was = array_map('floatval', array_column($before->fetchAll(), 'rate', 'item_id'));
            $pdo->prepare('DELETE FROM np_price_list_item WHERE price_list_id = ?')->execute([$id]);
        } else {
            $pdo->prepare('INSERT INTO np_price_list (company_id, name, description, created_by) VALUES (?, ?, ?, ?)')->execute([$cid, $name, in_str('description') ?: null, $staff]);
            $id = (int) $pdo->lastInsertId();
            $old = null;
            $was = [];
        }
        $ins = $pdo->prepare('INSERT INTO np_price_list_item (price_list_id, item_id, rate) VALUES (?, ?, ?)');
        foreach ($prices as $itemId => $rate) {
            $ins->execute([$id, $itemId, $rate]);
        }
        $changed = 0;
        foreach (array_unique(array_merge(array_keys($was), array_keys($prices))) as $k) {
            if (abs(($was[$k] ?? -1) - ($prices[$k] ?? -1)) > 0.004) $changed++;
        }
        acc_log($pdo, $company, 'price_list', $id, $old ? 'update' : 'create', 'Price list "' . $name . '" ' . ($old ? 'updated' : 'created') . ': ' . count($prices) . ' prices, ' . $changed . ' changed',
            $old ? ['name' => $old['name'], 'prices' => $was] : null, ['name' => $name, 'prices' => $prices]);
        $pdo->commit();
        acc_out(['message' => 'Price list "' . $name . '" saved with ' . count($prices) . ' special price' . (count($prices) === 1 ? '' : 's') . ($old ? ' (' . $changed . ' changed).' : '.'), 'price_list_id' => $id]);
    }

    case 'sales.pricelist.toggle': {
        acc_need($pdo, 'sales.price_lists.manage');
        $company = acc_need_company_row($pdo);
        $pl = sales_price_list_in_company($pdo, (int) $company['company_id'], (int) ($_POST['price_list_id'] ?? 0));
        $new = (int) $pl['is_active'] === 1 ? 0 : 1;
        $pdo->prepare('UPDATE np_price_list SET is_active = ? WHERE price_list_id = ?')->execute([$new, $pl['price_list_id']]);
        acc_log($pdo, $company, 'price_list', (int) $pl['price_list_id'], $new ? 'activate' : 'deactivate', 'Price list "' . $pl['name'] . '" ' . ($new ? 'activated' : 'deactivated'));
        acc_out(['message' => $pl['name'] . ($new ? ' is active again.' : ' is inactive. Its customers get standard prices until it is active again.')]);
    }
}

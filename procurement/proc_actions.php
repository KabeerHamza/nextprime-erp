<?php

declare(strict_types=1);

/*
 * NextPrime Procurement: tasks proc.* (2026-10-17). Included by accounting/actions.php inside its try block.
 * Controls: action permissions per step; SoD-01 (an order is approved by someone other than its maker or submitter,
 * unless the company allows self-approval, which is flagged and logged); a goods receipt cannot exceed what is still
 * outstanding on the order; a supplier's bill number cannot be posted twice; payments cannot settle more than is owed.
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

/** Order lines from the form: [[item, qty, rate, amount], ...] */
function proc_read_po_lines(PDO $pdo, int $cid): array
{
    $lines = [];
    foreach (in_lines(['item_id', 'qty', 'rate', 'lots']) as $row) {
        $itemId = (int) $row['item_id'];
        $qty = in_qty($row['qty']);
        $rate = in_amount($row['rate']);
        if ($itemId === 0 && $qty == 0 && $rate == 0) continue;
        if ($itemId === 0) acc_fail('Choose an item on every line.');
        $item = inv_item_in_company($pdo, $cid, $itemId);
        if ($qty <= 0) acc_fail('Enter the quantity to order for ' . $item['name'] . '.');
        if ($rate <= 0) acc_fail('Enter the agreed price for ' . $item['name'] . '.');
        inv_check_qty_decimals($item, $qty);
        $lines[] = [$item, $qty, $rate, round($qty * $rate, 2), $item['tracking'] !== 'None' ? inv_lot_spec($row['lots']) : []];
    }
    if (!$lines) acc_fail('Add at least one item to the order.');
    if (count($lines) > 100) acc_fail('An order can have at most 100 lines.');
    return $lines;
}

function proc_lock_po(PDO $pdo, int $cid, int $poId): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_purchase_order WHERE po_id = ? AND company_id = ? FOR UPDATE');
    $stmt->execute([$poId, $cid]);
    $po = $stmt->fetch();
    if (!$po) {
        throw new RuntimeException('Purchase order not found.');
    }
    return $po;
}

switch ($task) {

    // ------------------------------------------------------------ suppliers
    case 'proc.supplier.save': {
        acc_need($pdo, 'procurement.suppliers.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['supplier_id'] ?? 0);
        $name = in_str('name', 150);
        $email = in_str('email', 150);
        $opening = in_amount($_POST['opening_balance'] ?? '0');
        $openingType = ($_POST['opening_type'] ?? 'Cr') === 'Dr' ? 'Dr' : 'Cr';
        $creditDays = (int) ($_POST['credit_days'] ?? 0);
        if (mb_strlen($name) < 2) acc_fail('Enter the supplier name.');
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) acc_fail('Enter a valid email address.');
        if ($opening < 0) acc_fail('Opening balance cannot be negative; choose Dr or Cr instead.');
        if ($creditDays < 0 || $creditDays > 365) acc_fail('Credit days must be between 0 and 365.');
        $bankAccount = in_str('bank_account', 40);
        if ($bankAccount !== '' && !preg_match('/^[0-9 \-]{6,40}$/', $bankAccount)) acc_fail('The bank account number should contain digits only.');

        $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_account WHERE company_id = ? AND name = ? AND account_id <> COALESCE((SELECT account_id FROM np_supplier WHERE supplier_id = ?), 0)');
        $dupe->execute([$cid, $name, $id]);
        if ((int) $dupe->fetchColumn() > 0) acc_fail('A ledger called "' . $name . '" already exists (a customer, supplier or other ledger).');

        $fields = [
            'name' => $name, 'contact_person' => in_str('contact_person', 120) ?: null, 'phone' => in_str('phone', 40) ?: null, 'email' => $email ?: null,
            'address' => in_str('address') ?: null, 'city' => in_str('city', 100) ?: null, 'state' => in_str('state', 100) ?: null, 'tax_id' => in_str('tax_id', 60) ?: null,
            'bank_name' => in_str('bank_name', 100) ?: null, 'bank_account' => $bankAccount ?: null, 'credit_days' => $creditDays,
        ];
        if (isset($_POST['wht_code_id'])) {
            // Withholding tax class deducted by default when paying this supplier (v12).
            $wid = (int) $_POST['wht_code_id'];
            if ($wid) {
                $w = $pdo->prepare('SELECT COUNT(*) FROM np_wht_code WHERE wht_code_id = ? AND company_id = ? AND is_active = 1');
                $w->execute([$wid, $cid]);
                if (!(int) $w->fetchColumn()) acc_fail('Choose an active withholding tax class.');
            }
            $fields['wht_code_id'] = $wid ?: null;
        }
        $pdo->beginTransaction();
        if ($id > 0) {
            $sup = proc_supplier_in_company($pdo, $cid, $id, false);
            $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($fields)));
            $pdo->prepare("UPDATE np_supplier SET $set WHERE supplier_id = :id")->execute($fields + ['id' => $id]);
            $pdo->prepare('UPDATE np_account SET name = ?, opening_balance = ?, opening_type = ? WHERE account_id = ?')->execute([$name, $opening, $openingType, $sup['account_id']]);
            // Bank details are a fraud target: a change is always logged.
            $bankChanged = (string) $sup['bank_account'] !== (string) ($fields['bank_account'] ?? '') || (string) $sup['bank_name'] !== (string) ($fields['bank_name'] ?? '');
            acc_log($pdo, $company, 'supplier', $id, 'update', 'Supplier "' . $sup['name'] . '" updated' . ($bankChanged ? ' (bank details changed)' : ''), array_intersect_key($sup, $fields), $fields, $bankChanged);
            $pdo->commit();
            acc_out(['message' => $name . ' updated.' . ($bankChanged ? ' The bank details change is recorded in the edit log.' : '')]);
        }
        $creditors = acc_group_id_by_name($pdo, $cid, 'Sundry Creditors');
        if ($creditors === null) {
            $pdo->rollBack();
            acc_fail('The Sundry Creditors group is missing from the chart of accounts.');
        }
        $code = acc_next_number($pdo, $cid, 'supplier', 'S');
        $pdo->prepare('INSERT INTO np_account (company_id, group_id, code, name, opening_balance, opening_type, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$cid, $creditors, $code, $name, $opening, $openingType, 'Supplier ledger', $staff]);
        $accountId = (int) $pdo->lastInsertId();
        $cols = array_keys($fields);
        $pdo->prepare('INSERT INTO np_supplier (company_id, account_id, code, ' . implode(', ', $cols) . ', created_by) VALUES (:company_id, :account_id, :code, :' . implode(', :', $cols) . ', :created_by)')
            ->execute($fields + ['company_id' => $cid, 'account_id' => $accountId, 'code' => $code, 'created_by' => $staff]);
        acc_log($pdo, $company, 'supplier', (int) $pdo->lastInsertId(), 'create', 'Supplier "' . $name . '" added as ' . $code, null, $fields + ['opening_balance' => $opening, 'opening_type' => $openingType]);
        $pdo->commit();
        acc_out(['message' => $name . ' added as ' . $code . ', with a ledger under Sundry Creditors.']);
    }

    case 'proc.supplier.toggle': {
        acc_need($pdo, 'procurement.suppliers.manage');
        $company = acc_need_company_row($pdo);
        $sup = proc_supplier_in_company($pdo, (int) $company['company_id'], (int) ($_POST['supplier_id'] ?? 0), false);
        $new = (int) $sup['is_active'] === 1 ? 0 : 1;
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE np_supplier SET is_active = ? WHERE supplier_id = ?')->execute([$new, $sup['supplier_id']]);
        $pdo->prepare('UPDATE np_account SET is_active = ? WHERE account_id = ?')->execute([$new, $sup['account_id']]);
        acc_log($pdo, $company, 'supplier', (int) $sup['supplier_id'], $new ? 'activate' : 'deactivate', 'Supplier "' . $sup['name'] . '" ' . ($new ? 'activated' : 'deactivated'));
        $pdo->commit();
        acc_out(['message' => $sup['name'] . ($new ? ' is active again.' : ' is now inactive.')]);
    }

    case 'proc.supplier.outstanding': {
        if (!acc_allowed($pdo, 'procurement.payments.view') && !acc_allowed($pdo, 'procurement.invoices.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $sup = proc_supplier_in_company($pdo, $cid, (int) ($_POST['supplier_id'] ?? 0), false);
        $owed = proc_suppliers($pdo, $cid)[(int) $sup['supplier_id']]['owed'] ?? 0;
        $open = array_map(static fn ($b) => [
            'voucher_id' => (int) $b['voucher_id'], 'voucher_no' => $b['voucher_no'], 'reference' => $b['reference'], 'voucher_date' => $b['voucher_date'],
            'due_date' => $b['due_date'], 'total' => (float) $b['total'], 'paid' => $b['paid'], 'outstanding' => $b['outstanding'],
            'net_share' => (float) $b['total'] > 0 ? round(((float) $b['total'] - (float) $b['tax_amount']) / (float) $b['total'], 6) : 1,
        ], array_reverse(proc_bills($pdo, $cid, ['supplier_id' => $sup['supplier_id'], 'posted_only' => true, 'open_only' => true])));
        $grns = $pdo->prepare("SELECT g.grn_id, g.grn_no, g.grn_date, g.reference, p.po_no, ROUND(SUM(l.quantity * l.rate), 2) AS value
            FROM np_grn g JOIN np_grn_line l ON l.grn_id = g.grn_id LEFT JOIN np_purchase_order p ON p.po_id = g.po_id
            WHERE g.company_id = ? AND g.supplier_id = ? AND g.status = 'Posted' AND g.bill_voucher_id IS NULL GROUP BY g.grn_id ORDER BY g.grn_date");
        $grns->execute([$cid, $sup['supplier_id']]);
        acc_out(['supplier' => $sup, 'owed' => $owed, 'bills' => $open, 'grns' => $grns->fetchAll(), 'symbol' => $company['currency_symbol']]);
    }

    // ------------------------------------------------------------ purchase orders
    case 'proc.po.save': {
        acc_need($pdo, 'procurement.purchase_orders.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['po_id'] ?? 0);
        $sup = proc_supplier_in_company($pdo, $cid, (int) ($_POST['supplier_id'] ?? 0));
        $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0));
        $date = in_date('po_date', $company);
        $expected = acc_valid_date(in_str('expected_date', 10));
        if ($expected !== null && $expected < $date) acc_fail('The expected delivery date cannot be before the order date.');
        $lines = proc_read_po_lines($pdo, $cid);
        $subtotal = round(array_sum(array_column($lines, 3)), 2);
        $taxRate = !empty($_POST['apply_vat']) ? (float) $company['vat_rate'] : 0.0;
        $tax = round($subtotal * $taxRate / 100, 2);
        $total = round($subtotal + $tax, 2);
        $submit = ($_POST['submit_now'] ?? '0') === '1';
        $reqLinks = [];
        $po = null;
        $head = ['supplier_id' => $sup['supplier_id'], 'warehouse_id' => $wh['warehouse_id'], 'po_date' => $date, 'expected_date' => $expected,
            'reference' => in_str('reference', 100) ?: null, 'notes' => in_str('notes', 500) ?: null, 'tax_rate' => $taxRate, 'subtotal' => $subtotal, 'tax_amount' => $tax, 'total' => $total];

        $pdo->beginTransaction();
        if ($id > 0) {
            $po = proc_lock_po($pdo, $cid, $id);
            if (!in_array($po['status'], ['Draft', 'Rejected'], true)) {
                $pdo->rollBack();
                acc_fail($po['po_no'] . ' is ' . strtolower($po['status']) . ' and can no longer be edited.');
            }
            $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($head)));
            $pdo->prepare("UPDATE np_purchase_order SET $set, status = 'Draft', decided_by = NULL, decided_at = NULL, decision_note = NULL WHERE po_id = :id")->execute($head + ['id' => $id]);
            $oldLinks = $pdo->prepare('SELECT item_id, requisition_line_id FROM np_po_line WHERE po_id = ? AND requisition_line_id IS NOT NULL');
            $oldLinks->execute([$id]);
            $reqLinks = array_column($oldLinks->fetchAll(), 'requisition_line_id', 'item_id');
            $pdo->prepare('DELETE FROM np_po_line WHERE po_id = ?')->execute([$id]);
            $no = $po['po_no'];
            $action = 'update';
        } else {
            $token = acc_doc_token($pdo, $cid, 'np_purchase_order', 'po_no');
            $no = acc_next_number($pdo, $cid, 'po', 'PO-');
            $cols = array_keys($head);
            $pdo->prepare('INSERT INTO np_purchase_order (company_id, po_no, ' . implode(', ', $cols) . ', post_token, created_by) VALUES (:company_id, :po_no, :' . implode(', :', $cols) . ', :token, :created_by)')
                ->execute($head + ['company_id' => $cid, 'po_no' => $no, 'token' => $token, 'created_by' => $staff]);
            $id = (int) $pdo->lastInsertId();
            $action = 'create';
        }
        $ins = $pdo->prepare('INSERT INTO np_po_line (po_id, item_id, requisition_line_id, quantity, rate, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($lines as $i => [$item, $qty, $rate, $amount]) {
            $ins->execute([$id, $item['item_id'], $reqLinks[(int) $item['item_id']] ?? null, $qty, $rate, $amount, $i + 1]);
        }
        if (!empty($po['requisition_id'])) {
            proc_requisition_refresh($pdo, (int) $po['requisition_id']);
            $over = $pdo->prepare('SELECT COUNT(*) FROM np_requisition_line WHERE req_id = ? AND ordered_qty > quantity + 0.0005');
            $over->execute([$po['requisition_id']]);
            if ((int) $over->fetchColumn() > 0) {
                $pdo->rollBack();
                acc_fail('This order would buy more than its requisition asked for. Lower the quantities, or raise a new requisition.');
            }
        }
        $status = $submit ? proc_submit_doc($pdo, $company, 'po', $id, $total, $no, $staff) : 'Draft';
        acc_log($pdo, $company, 'purchase_order', $id, $action, 'Purchase order ' . $no . ' ' . ($action === 'create' ? 'raised' : 'edited') . ' for ' . $sup['name'] . ($submit ? ' and submitted for approval' : ''), null,
            $head + ['lines' => array_map(static fn ($l) => [$l[0]['name'], $l[1], $l[2]], $lines)]);
        $pdo->commit();
        acc_out(['message' => $no . ($status === 'Approved' ? ' approved automatically (within the approval limit).' : ($submit ? ' submitted for approval.' : ' saved as a draft.')), 'po_id' => $id]);
    }

    case 'proc.po.submit': {
        acc_need($pdo, 'procurement.purchase_orders.create');
        $company = acc_need_company_row($pdo);
        $pdo->beginTransaction();
        $po = proc_lock_po($pdo, (int) $company['company_id'], (int) ($_POST['po_id'] ?? 0));
        if (!in_array($po['status'], ['Draft', 'Rejected'], true)) {
            $pdo->rollBack();
            acc_fail($po['po_no'] . ' is already ' . strtolower($po['status']) . '.');
        }
        $status = proc_submit_doc($pdo, $company, 'po', (int) $po['po_id'], (float) $po['total'], $po['po_no'], $staff);
        acc_log($pdo, $company, 'purchase_order', (int) $po['po_id'], 'submit', $po['po_no'] . ' submitted for approval', ['status' => $po['status']], ['status' => $status]);
        $pdo->commit();
        acc_out(['message' => $po['po_no'] . ($status === 'Approved' ? ' approved automatically (within the approval limit).' : ' submitted for approval.')]);
    }

    case 'proc.po.decide': {
        acc_need($pdo, 'procurement.purchase_orders.approve');
        $company = acc_need_company_row($pdo);
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $note = in_str('reason', 255);
        if (!$approve && mb_strlen($note) < 3) acc_fail('Say why the order is rejected.');
        $pdo->beginTransaction();
        $po = proc_lock_po($pdo, (int) $company['company_id'], (int) ($_POST['po_id'] ?? 0));
        if ($po['status'] !== 'Submitted') {
            $pdo->rollBack();
            acc_fail($po['po_no'] . ' is ' . strtolower($po['status']) . '. Only submitted orders can be approved or rejected.');
        }
        $self = np_self_approval($company, [$po['created_by'], $po['submitted_by']], 'purchase order');
        $status = $approve ? 'Approved' : 'Rejected';
        $pdo->prepare('UPDATE np_purchase_order SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ?, self_approved = ? WHERE po_id = ?')
            ->execute([$status, $staff, $note ?: null, $self ? 1 : 0, $po['po_id']]);
        acc_mail_event($pdo, $company, 'po', (int) $po['po_id'], 'decided');
        acc_log($pdo, $company, 'purchase_order', (int) $po['po_id'], $approve ? 'approve' : 'reject',
            $po['po_no'] . ' ' . strtolower($status) . ($self ? ' by its own maker (self-approval allowed by company setting)' : '') . ($note ? ': ' . $note : ''),
            ['status' => 'Submitted'], ['status' => $status, 'self_approved' => $self, 'total' => (float) $po['total']], $self);
        $pdo->commit();
        acc_out(['message' => $po['po_no'] . ($approve ? ' approved. Goods can now be received against it.' : ' rejected. The maker can edit and resubmit it.')]);
    }

    case 'proc.po.cancel': {
        acc_need($pdo, 'procurement.purchase_orders.create');
        $company = acc_need_company_row($pdo);
        $reason = in_str('reason', 255);
        if (mb_strlen($reason) < 3) acc_fail('Give a short reason for cancelling.');
        $pdo->beginTransaction();
        $po = proc_lock_po($pdo, (int) $company['company_id'], (int) ($_POST['po_id'] ?? 0));
        if (!in_array($po['status'], ['Draft', 'Submitted', 'Approved', 'Rejected'], true)) {
            $pdo->rollBack();
            acc_fail($po['po_no'] . ' is ' . strtolower($po['status']) . ' and cannot be cancelled.' . ($po['status'] === 'Partly received' ? ' Reverse its goods receipts first.' : ''));
        }
        $pdo->prepare("UPDATE np_purchase_order SET status = 'Cancelled', decision_note = ? WHERE po_id = ?")->execute([$reason, $po['po_id']]);
        if (!empty($po['requisition_id'])) {
            proc_requisition_refresh($pdo, (int) $po['requisition_id']); // the requisition can be ordered again
        }
        acc_log($pdo, $company, 'purchase_order', (int) $po['po_id'], 'cancel', $po['po_no'] . ' cancelled: ' . $reason, ['status' => $po['status']], ['status' => 'Cancelled']);
        $pdo->commit();
        acc_out(['message' => $po['po_no'] . ' cancelled.']);
    }

    case 'proc.po.get': {
        if (!acc_allowed($pdo, 'procurement.purchase_orders.view') && !acc_allowed($pdo, 'procurement.receipts.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $po = proc_po($pdo, (int) $company['company_id'], (int) ($_POST['po_id'] ?? 0));
        if (!$po) acc_fail('Purchase order not found.', 404);
        $mine = in_array($staff, [(string) $po['created_by'], (string) $po['submitted_by']], true);
        acc_out(['po' => $po, 'symbol' => $company['currency_symbol'],
            'can' => [
                'edit' => in_array($po['status'], ['Draft', 'Rejected'], true) && acc_allowed($pdo, 'procurement.purchase_orders.create'),
                'submit' => in_array($po['status'], ['Draft', 'Rejected'], true) && acc_allowed($pdo, 'procurement.purchase_orders.create'),
                'decide' => $po['status'] === 'Submitted' && acc_allowed($pdo, 'procurement.purchase_orders.approve') && (!$mine || (int) $company['allow_self_approval'] === 1),
                'self_blocked' => $po['status'] === 'Submitted' && acc_allowed($pdo, 'procurement.purchase_orders.approve') && $mine && (int) $company['allow_self_approval'] !== 1,
                'cancel' => in_array($po['status'], ['Draft', 'Submitted', 'Approved', 'Rejected'], true) && acc_allowed($pdo, 'procurement.purchase_orders.create'),
                'receive' => in_array($po['status'], ['Approved', 'Partly received'], true) && acc_allowed($pdo, 'procurement.receipts.create'),
            ]]);
    }

    // ------------------------------------------------------------ requisitions
    case 'proc.req.save': {
        acc_need($pdo, 'procurement.requisitions.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['req_id'] ?? 0);
        $date = in_date('req_date', $company);
        $needed = acc_valid_date(in_str('needed_by', 10));
        if ($needed && $needed < $date) acc_fail('"Needed by" cannot be before the request date.');
        $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0));
        $purpose = in_str('purpose', 500);
        if (mb_strlen($purpose) < 3) acc_fail('Say what the goods are for, so the approver can decide.');
        $lines = [];
        foreach (in_lines(['item_id', 'qty', 'rate', 'note']) as $row) {
            $itemId = (int) $row['item_id'];
            $q = in_qty($row['qty']);
            if ($itemId === 0 && $q == 0) continue;
            if ($itemId === 0) acc_fail('Choose an item on every line.');
            $item = inv_item_in_company($pdo, $cid, $itemId);
            if ($q <= 0) acc_fail('Enter the quantity needed of ' . $item['name'] . '.');
            inv_check_qty_decimals($item, $q);
            $rate = in_amount($row['rate']);
            if ($rate < 0) acc_fail('Estimated prices cannot be negative.');
            $lines[] = [$item, $q, $rate, mb_substr(trim((string) $row['note']), 0, 255) ?: null];
        }
        if (!$lines) acc_fail('Add at least one item.');
        $est = round(array_sum(array_map(static fn ($l) => $l[1] * $l[2], $lines)), 2);
        $submit = ($_POST['submit_now'] ?? '0') === '1';
        $head = ['req_date' => $date, 'needed_by' => $needed, 'department' => in_str('department', 80) ?: null, 'warehouse_id' => $wh['warehouse_id'], 'purpose' => $purpose, 'est_total' => $est];
        $pdo->beginTransaction();
        if ($id > 0) {
            $st = $pdo->prepare('SELECT * FROM np_requisition WHERE req_id = ? AND company_id = ? FOR UPDATE');
            $st->execute([$id, $cid]);
            $req = $st->fetch();
            if (!$req || !in_array($req['status'], ['Draft', 'Rejected'], true)) {
                $pdo->rollBack();
                acc_fail('Only draft or rejected requisitions can be edited.');
            }
            $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($head)));
            $pdo->prepare("UPDATE np_requisition SET $set, status = 'Draft' WHERE req_id = :id")->execute($head + ['id' => $id]);
            $pdo->prepare('DELETE FROM np_requisition_line WHERE req_id = ?')->execute([$id]);
            $no = $req['req_no'];
        } else {
            $token = trim((string) ($_POST['post_token'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $token)) {
                $pdo->rollBack();
                acc_fail('This form is out of date. Reload the page and try again.');
            }
            $no = acc_next_number($pdo, $cid, 'requisition', 'PR-');
            $cols = array_keys($head);
            $pdo->prepare('INSERT INTO np_requisition (company_id, req_no, ' . implode(', ', $cols) . ', post_token, created_by) VALUES (:company_id, :req_no, :' . implode(', :', $cols) . ', :token, :created_by)')
                ->execute($head + ['company_id' => $cid, 'req_no' => $no, 'token' => $token, 'created_by' => $staff]);
            $id = (int) $pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO np_requisition_line (req_id, item_id, quantity, est_rate, note, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($lines as $i => [$item, $q, $rate, $note]) {
            $ins->execute([$id, $item['item_id'], $q, $rate, $note, $i + 1]);
        }
        $status = $submit ? proc_submit_doc($pdo, $company, 'req', $id, $est, $no, $staff) : 'Draft';
        acc_log($pdo, $company, 'requisition', $id, 'save', 'Requisition ' . $no . ($submit ? ' submitted for approval' : ' saved'), null, $head + ['lines' => array_map(static fn ($l) => [$l[0]['name'], $l[1], $l[2]], $lines)]);
        $pdo->commit();
        acc_out(['message' => $no . ($status === 'Approved' ? ' approved automatically (within the approval limit).' : ($submit ? ' submitted for approval.' : ' saved as a draft.')), 'req_id' => $id]);
    }

    case 'proc.req.get': {
        if (!acc_allowed($pdo, 'procurement.requisitions.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $r = proc_requisition($pdo, $cid, (int) ($_POST['req_id'] ?? 0));
        if (!$r) acc_fail('Requisition not found.', 404);
        $matrix = inv_qty_matrix($pdo, $cid);
        foreach ($r['lines'] as &$l) {
            $l['in_stock'] = array_sum($matrix[(int) $l['item_id']] ?? []);
        }
        unset($l);
        $mine = in_array($staff, [(string) $r['created_by'], (string) $r['submitted_by']], true);
        $create = acc_allowed($pdo, 'procurement.requisitions.create');
        $approve = acc_allowed($pdo, 'procurement.requisitions.approve');
        acc_out(['req' => $r, 'symbol' => $company['currency_symbol'], 'can' => [
            'edit' => $create && in_array($r['status'], ['Draft', 'Rejected'], true),
            'submit' => $create && in_array($r['status'], ['Draft', 'Rejected'], true),
            'decide' => $r['status'] === 'Submitted' && $approve && (!$mine || (int) $company['allow_self_approval'] === 1),
            'self_blocked' => $r['status'] === 'Submitted' && $approve && $mine && (int) $company['allow_self_approval'] !== 1,
            'convert' => in_array($r['status'], ['Approved', 'Partly ordered'], true) && acc_allowed($pdo, 'procurement.purchase_orders.create'),
            'cancel' => $create && in_array($r['status'], ['Draft', 'Submitted', 'Approved', 'Rejected'], true),
        ]]);
    }

    case 'proc.req.status': {
        // submit / cancel
        acc_need($pdo, 'procurement.requisitions.create');
        $company = acc_need_company_row($pdo);
        $action = (string) ($_POST['action'] ?? '');
        $reason = in_str('reason', 255);
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM np_requisition WHERE req_id = ? AND company_id = ? FOR UPDATE');
        $st->execute([(int) ($_POST['req_id'] ?? 0), $company['company_id']]);
        $r = $st->fetch();
        if (!$r) { $pdo->rollBack(); acc_fail('Requisition not found.', 404); }
        if ($action === 'submit') {
            if (!in_array($r['status'], ['Draft', 'Rejected'], true)) { $pdo->rollBack(); acc_fail($r['req_no'] . ' is already ' . strtolower($r['status']) . '.'); }
            $msg = $r['req_no'] . (proc_submit_doc($pdo, $company, 'req', (int) $r['req_id'], (float) $r['est_total'], $r['req_no'], $staff) === 'Approved' ? ' approved automatically (within the approval limit).' : ' submitted for approval.');
        } elseif ($action === 'cancel') {
            if (mb_strlen($reason) < 3) { $pdo->rollBack(); acc_fail('Give a short reason for cancelling.'); }
            if (!in_array($r['status'], ['Draft', 'Submitted', 'Approved', 'Rejected'], true)) { $pdo->rollBack(); acc_fail($r['req_no'] . ' is ' . strtolower($r['status']) . '. Cancel its purchase orders instead.'); }
            $pdo->prepare("UPDATE np_requisition SET status = 'Cancelled', decision_note = ? WHERE req_id = ?")->execute([$reason, $r['req_id']]);
            $msg = $r['req_no'] . ' cancelled.';
        } else {
            $pdo->rollBack();
            acc_fail('Unknown action.');
        }
        acc_log($pdo, $company, 'requisition', (int) $r['req_id'], $action, $msg . ($reason ? ' ' . $reason : ''), ['status' => $r['status']]);
        $pdo->commit();
        acc_out(['message' => $msg]);
    }

    case 'proc.req.decide': {
        acc_need($pdo, 'procurement.requisitions.approve');
        $company = acc_need_company_row($pdo);
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $note = in_str('reason', 255);
        if (!$approve && mb_strlen($note) < 3) acc_fail('Say why the requisition is rejected.');
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM np_requisition WHERE req_id = ? AND company_id = ? FOR UPDATE');
        $st->execute([(int) ($_POST['req_id'] ?? 0), $company['company_id']]);
        $r = $st->fetch();
        if (!$r || $r['status'] !== 'Submitted') { $pdo->rollBack(); acc_fail('Only submitted requisitions can be approved or rejected.'); }
        $self = np_self_approval($company, [$r['created_by'], $r['submitted_by']], 'requisition');
        $status = $approve ? 'Approved' : 'Rejected';
        $pdo->prepare('UPDATE np_requisition SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ?, self_approved = ? WHERE req_id = ?')->execute([$status, $staff, $note ?: null, $self ? 1 : 0, $r['req_id']]);
        acc_mail_event($pdo, $company, 'req', (int) $r['req_id'], 'decided');
        acc_log($pdo, $company, 'requisition', (int) $r['req_id'], $approve ? 'approve' : 'reject', $r['req_no'] . ' ' . strtolower($status) . ($self ? ' by its own requester (self-approval allowed by company setting)' : '') . ($note ? ': ' . $note : ''), ['status' => 'Submitted'], ['status' => $status], $self);
        $pdo->commit();
        acc_out(['message' => $r['req_no'] . ($approve ? ' approved. Purchasing can now order it.' : ' rejected. The requester can edit and resubmit it.')]);
    }

    case 'proc.req.convert': {
        // Approved requisition -> purchase order (draft) for one supplier; part quantities allowed.
        acc_need($pdo, 'procurement.purchase_orders.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $sup = proc_supplier_in_company($pdo, $cid, (int) ($_POST['supplier_id'] ?? 0));
        $date = in_date('po_date', $company);
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM np_requisition WHERE req_id = ? AND company_id = ? FOR UPDATE');
        $st->execute([(int) ($_POST['req_id'] ?? 0), $cid]);
        $r = $st->fetch();
        if (!$r || !in_array($r['status'], ['Approved', 'Partly ordered'], true)) { $pdo->rollBack(); acc_fail('Only approved requisitions can be ordered.'); }
        $req = proc_requisition($pdo, $cid, (int) $r['req_id']);
        $byLine = array_column($req['lines'], null, 'line_id');
        $lines = [];
        foreach (in_lines(['req_line_id', 'qty', 'rate']) as $row) {
            $q = in_qty($row['qty']);
            if ($q == 0) continue;
            $l = $byLine[(int) $row['req_line_id']] ?? null;
            if (!$l) { $pdo->rollBack(); acc_fail('A line does not belong to ' . $r['req_no'] . '.'); }
            if ($q < 0 || $q > $l['to_order'] + 0.0005) { $pdo->rollBack(); acc_fail('Only ' . inv_qty($l['to_order']) . ' of ' . $l['name'] . ' is still to order on ' . $r['req_no'] . '.'); }
            $rate = in_amount($row['rate']);
            if ($rate <= 0) { $pdo->rollBack(); acc_fail('Enter the agreed price for ' . $l['name'] . '.'); }
            $lines[] = [$l, $q, $rate, round($q * $rate, 2)];
        }
        if (!$lines) { $pdo->rollBack(); acc_fail('Enter the quantity to order on at least one line.'); }
        $subtotal = round(array_sum(array_column($lines, 3)), 2);
        $taxRate = !empty($_POST['apply_vat']) ? (float) $company['vat_rate'] : 0.0;
        $tax = round($subtotal * $taxRate / 100, 2);
        $no = acc_next_number($pdo, $cid, 'po', 'PO-');
        $pdo->prepare('INSERT INTO np_purchase_order (company_id, po_no, supplier_id, warehouse_id, requisition_id, po_date, expected_date, reference, notes, tax_rate, subtotal, tax_amount, total, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$cid, $no, $sup['supplier_id'], $r['warehouse_id'], $r['req_id'], $date, $r['needed_by'], $r['req_no'], $r['purpose'], $taxRate, $subtotal, $tax, round($subtotal + $tax, 2), $staff]);
        $poId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO np_po_line (po_id, item_id, requisition_line_id, quantity, rate, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($lines as $i => [$l, $q, $rate, $amount]) {
            $ins->execute([$poId, $l['item_id'], $l['line_id'], $q, $rate, $amount, $i + 1]);
        }
        $status = proc_requisition_refresh($pdo, (int) $r['req_id']);
        acc_log($pdo, $company, 'requisition', (int) $r['req_id'], 'convert', $r['req_no'] . ' ordered on ' . $no . ' from ' . $sup['name'] . ' (' . strtolower($status) . ')');
        $pdo->commit();
        acc_out(['message' => 'Purchase order ' . $no . ' created from ' . $r['req_no'] . ' as a draft. Check it and submit it for approval.', 'po_id' => $poId]);
    }

    // ------------------------------------------------------------ goods receipts
    case 'proc.grn.save': {
        acc_need($pdo, 'procurement.receipts.create');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $date = in_date('grn_date', $company);
        $poId = (int) ($_POST['po_id'] ?? 0);
        $token = acc_doc_token($pdo, $cid, 'np_grn', 'grn_no');

        $pdo->beginTransaction();
        $poLines = [];
        if ($poId > 0) {
            // Against an approved order: the order fixes supplier, items and price; quantities up to what is outstanding.
            $po = proc_lock_po($pdo, $cid, $poId);
            if (!in_array($po['status'], ['Approved', 'Partly received'], true)) {
                $pdo->rollBack();
                acc_fail($po['po_no'] . ' is ' . strtolower($po['status']) . '. Goods can only be received against an approved order.');
            }
            if ($date < $po['po_date']) {
                $pdo->rollBack();
                acc_fail('Goods cannot be received before the order date (' . acc_date($po['po_date']) . ').');
            }
            $sup = proc_supplier_in_company($pdo, $cid, (int) $po['supplier_id'], false);
            $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0) ?: (int) $po['warehouse_id']);
            $st = $pdo->prepare('SELECT * FROM np_po_line WHERE po_id = ? FOR UPDATE');
            $st->execute([$poId]);
            foreach ($st->fetchAll() as $l) {
                $poLines[(int) $l['line_id']] = $l;
            }
            $lines = [];
            foreach (in_lines(['po_line_id', 'qty', 'lots']) as $row) {
                $lineId = (int) $row['po_line_id'];
                $qty = in_qty($row['qty']);
                if ($qty == 0) continue;
                if (!isset($poLines[$lineId])) {
                    $pdo->rollBack();
                    acc_fail('A line does not belong to ' . $po['po_no'] . '. Reload and try again.');
                }
                $item = inv_item_in_company($pdo, $cid, (int) $poLines[$lineId]['item_id'], false);
                $open = round((float) $poLines[$lineId]['quantity'] - (float) $poLines[$lineId]['received_qty'], 3);
                if ($qty < 0) {
                    $pdo->rollBack();
                    acc_fail('Quantities cannot be negative.');
                }
                if ($qty > $open + 0.0005) {
                    $pdo->rollBack();
                    acc_fail('Only ' . inv_qty($open) . ' ' . $item['uom_code'] . ' of ' . $item['name'] . ' is still outstanding on ' . $po['po_no'] . '. Receive extra goods on a new order.');
                }
                inv_check_qty_decimals($item, $qty);
                $lines[] = [$item, $qty, (float) $poLines[$lineId]['rate'], $lineId, $item['tracking'] !== 'None' ? inv_lot_spec($row['lots']) : []];
            }
        } else {
            // Direct receipt (no order), e.g. an urgent local purchase.
            $sup = proc_supplier_in_company($pdo, $cid, (int) ($_POST['supplier_id'] ?? 0));
            $wh = inv_warehouse_in_company($pdo, $cid, (int) ($_POST['warehouse_id'] ?? 0));
            $lines = [];
            foreach (proc_read_po_lines($pdo, $cid) as [$item, $qty, $rate, , $lots]) {
                $lines[] = [$item, $qty, $rate, null, $lots];
            }
        }
        if (!$lines) {
            $pdo->rollBack();
            acc_fail('Enter the quantity received on at least one line.');
        }
        inv_lock_items($pdo, array_map(static fn ($l) => (int) $l[0]['item_id'], $lines));
        $no = acc_next_number($pdo, $cid, 'grn', 'GRN-');
        $pdo->prepare('INSERT INTO np_grn (company_id, grn_no, po_id, supplier_id, warehouse_id, grn_date, reference, notes, post_token, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$cid, $no, $poId ?: null, $sup['supplier_id'], $wh['warehouse_id'], $date, in_str('reference', 100) ?: null, in_str('notes', 500) ?: null, $token, $staff]);
        $gid = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO np_grn_line (grn_id, po_line_id, item_id, quantity, rate) VALUES (?, ?, ?, ?, ?)');
        $upd = $pdo->prepare('UPDATE np_po_line SET received_qty = received_qty + ? WHERE line_id = ?');
        foreach ($lines as [$item, $qty, $rate, $lineId, $lots]) {
            $ins->execute([$gid, $lineId, $item['item_id'], $qty, $rate]);
            inv_receive($pdo, $company, (int) $item['item_id'], (int) $wh['warehouse_id'], $qty, $rate, $date, 'GRN', $gid, $no, 'From ' . $sup['name'], $lots);
            if ($lineId) {
                $upd->execute([$qty, $lineId]);
            }
        }
        $poStatus = $poId ? proc_po_refresh_status($pdo, $poId) : null;
        $value = round(array_sum(array_map(static fn ($l) => $l[1] * $l[2], $lines)), 2);
        acc_log($pdo, $company, 'grn', $gid, 'post', 'Goods receipt ' . $no . ' from ' . $sup['name'] . ' into ' . $wh['name'] . ($poId ? ' against ' . $po['po_no'] : ''), null,
            ['date' => $date, 'value' => $value, 'lines' => array_map(static fn ($l) => [$l[0]['name'], $l[1], $l[2]], $lines)]);
        $pdo->commit();
        acc_out(['message' => 'Goods receipt ' . $no . ' posted: ' . count($lines) . ' item' . (count($lines) === 1 ? '' : 's') . ' into ' . $wh['name'] . ($poStatus ? ' (' . $po['po_no'] . ' ' . strtolower($poStatus) . ')' : '') . '.', 'grn_id' => $gid]);
    }

    case 'proc.grn.reverse': {
        acc_need($pdo, 'procurement.receipts.reverse');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $reason = in_str('reason', 255);
        if (mb_strlen($reason) < 3) acc_fail('Give a short reason for the reversal.');
        $date = date('Y-m-d');
        if (!empty($company['locked_until']) && $date <= $company['locked_until']) acc_fail('The books are closed up to ' . acc_date($company['locked_until']) . '.');
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM np_grn WHERE grn_id = ? AND company_id = ? FOR UPDATE');
        $st->execute([(int) ($_POST['grn_id'] ?? 0), $cid]);
        $grn = $st->fetch();
        if (!$grn) {
            $pdo->rollBack();
            acc_fail('Goods receipt not found.', 404);
        }
        if ($grn['status'] !== 'Posted') {
            $pdo->rollBack();
            acc_fail($grn['grn_no'] . ' is already reversed.');
        }
        if ($grn['bill_voucher_id']) {
            $pdo->rollBack();
            acc_fail($grn['grn_no'] . ' has been billed. Reverse the purchase invoice first.');
        }
        if ($grn['po_id']) {
            proc_lock_po($pdo, $cid, (int) $grn['po_id']);
        }
        inv_reverse_source($pdo, $company, 'GRN', (int) $grn['grn_id'], $date, $grn['grn_no']);
        $lines = $pdo->prepare('SELECT po_line_id, quantity FROM np_grn_line WHERE grn_id = ? AND po_line_id IS NOT NULL');
        $lines->execute([$grn['grn_id']]);
        $upd = $pdo->prepare('UPDATE np_po_line SET received_qty = GREATEST(received_qty - ?, 0) WHERE line_id = ?');
        foreach ($lines->fetchAll() as $l) {
            $upd->execute([$l['quantity'], $l['po_line_id']]);
        }
        $pdo->prepare("UPDATE np_grn SET status = 'Reversed', reversed_by = ?, reversed_at = NOW(), reverse_reason = ? WHERE grn_id = ?")->execute([$staff, $reason, $grn['grn_id']]);
        if ($grn['po_id']) {
            proc_po_refresh_status($pdo, (int) $grn['po_id']);
        }
        acc_log($pdo, $company, 'grn', (int) $grn['grn_id'], 'reverse', $grn['grn_no'] . ' reversed: ' . $reason, ['status' => 'Posted'], ['status' => 'Reversed']);
        $pdo->commit();
        acc_out(['message' => $grn['grn_no'] . ' reversed. The goods have left stock again' . ($grn['po_id'] ? ' and the order is open for them.' : '.')]);
    }

    case 'proc.grn.get': {
        if (!acc_allowed($pdo, 'procurement.receipts.view') && !acc_allowed($pdo, 'procurement.invoices.view')) acc_fail('You do not have permission for this action.', 403);
        $company = acc_need_company_row($pdo);
        $grn = proc_grn($pdo, (int) $company['company_id'], (int) ($_POST['grn_id'] ?? 0));
        if (!$grn) acc_fail('Goods receipt not found.', 404);
        acc_out(['grn' => $grn, 'symbol' => $company['currency_symbol']]);
    }

    // ------------------------------------------------------------ purchase invoices (supplier bills)
    case 'proc.bill.save': {
        acc_need($pdo, 'procurement.invoices.post');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $sup = proc_supplier_in_company($pdo, $cid, (int) ($_POST['supplier_id'] ?? 0));
        $date = in_date('voucher_date', $company);
        $billNo = in_str('reference', 100);
        if (mb_strlen($billNo) < 1) acc_fail("Enter the supplier's invoice number, as printed on their bill.");
        $due = acc_valid_date(in_str('due_date', 10)) ?? date('Y-m-d', strtotime($date . ' +' . (int) $sup['credit_days'] . ' days'));
        if ($due < $date) acc_fail('The due date cannot be before the bill date.');

        $ledgers = proc_bill_ledgers($pdo, $cid);
        $lines = [];
        foreach (in_lines(['item_desc', 'item_qty', 'item_rate', 'item_ledger']) as $row) {
            $desc = mb_substr(trim((string) $row['item_desc']), 0, 255);
            $qty = in_qty($row['item_qty']);
            $rate = in_amount($row['item_rate']);
            $ledgerId = (int) $row['item_ledger'];
            if ($desc === '' && $rate == 0) continue;
            if ($desc === '') acc_fail('Each line needs a description.');
            if ($qty <= 0) acc_fail('Quantity must be more than zero for "' . $desc . '".');
            if ($rate < 0) acc_fail('Rate cannot be negative for "' . $desc . '".');
            if (!isset($ledgers[$ledgerId])) acc_fail('Choose the purchase or expense ledger for "' . $desc . '".');
            $lines[] = [$desc, $qty, $rate, round($qty * $rate, 2), $ledgerId];
        }
        if (!$lines) acc_fail('Add at least one line.');
        $subtotal = round(array_sum(array_column($lines, 3)), 2);
        $taxRate = !empty($_POST['apply_vat']) ? (float) $company['vat_rate'] : 0.0;
        $tax = round($subtotal * $taxRate / 100, 2);
        $total = round($subtotal + $tax, 2);
        if ($total <= 0) acc_fail('The bill total must be more than zero.');
        $vatIn = acc_system_account($pdo, $cid, 'vat_input');
        if ($tax > 0 && !$vatIn) acc_fail('The VAT Input ledger is missing from the chart of accounts.');

        // The same supplier invoice number cannot be posted twice (a classic duplicate-payment control).
        $dupe = $pdo->prepare("SELECT voucher_no FROM np_voucher WHERE company_id = ? AND voucher_type = 'Purchase' AND supplier_id = ? AND status = 'Posted' AND reference = ?");
        $dupe->execute([$cid, $sup['supplier_id'], $billNo]);
        $dupeNo = $dupe->fetchColumn();
        if ($dupeNo !== false) acc_fail($sup['name'] . ' bill ' . $billNo . ' is already posted as ' . $dupeNo . '.');
        $token = acc_post_token($pdo, $cid);

        $pdo->beginTransaction();
        $grn = null;
        $grnId = (int) ($_POST['grn_id'] ?? 0);
        if ($grnId > 0) {
            $g = $pdo->prepare("SELECT * FROM np_grn WHERE grn_id = ? AND company_id = ? FOR UPDATE");
            $g->execute([$grnId, $cid]);
            $grn = $g->fetch();
            if (!$grn || (int) $grn['supplier_id'] !== (int) $sup['supplier_id'] || $grn['status'] !== 'Posted') {
                $pdo->rollBack();
                acc_fail('Choose a posted goods receipt from this supplier.');
            }
            if ($grn['bill_voucher_id']) {
                $pdo->rollBack();
                acc_fail($grn['grn_no'] . ' has already been billed.');
            }
        }
        $no = acc_next_number($pdo, $cid, 'purchase', 'PI-');
        $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, supplier_id, reference, narration, subtotal, tax_rate, tax_amount, total, due_date, payment_mode, post_token, created_by)
             VALUES (?, 'Purchase', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Credit', ?, ?)")
            ->execute([$cid, $no, $date, $sup['supplier_id'], $billNo, in_str('narration', 500) ?: null, $subtotal, $taxRate, $tax, $total, $due, $token, $staff]);
        $vid = (int) $pdo->lastInsertId();
        $itemStmt = $pdo->prepare('INSERT INTO np_invoice_item (voucher_id, description, quantity, rate, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
        $byLedger = [];
        foreach ($lines as $i => $l) {
            $itemStmt->execute([$vid, $l[0], $l[1], $l[2], $l[3], $i + 1]);
            $byLedger[$l[4]] = round(($byLedger[$l[4]] ?? 0) + $l[3], 2);
        }
        $post = [];
        foreach ($byLedger as $ledgerId => $amount) {
            $post[] = [$ledgerId, $amount, 0, 'Bill ' . $billNo . ' (' . $no . ')'];
        }
        if ($tax > 0) $post[] = [(int) $vatIn['account_id'], $tax, 0, 'VAT ' . rtrim(rtrim(number_format($taxRate, 2), '0'), '.') . '% on ' . $no];
        $post[] = [(int) $sup['account_id'], 0, $total, 'Bill ' . $billNo . ' (' . $no . ')'];
        acc_post_lines($pdo, $cid, $vid, $post);
        $match = '';
        if ($grn) {
            $pdo->prepare('UPDATE np_grn SET bill_voucher_id = ? WHERE grn_id = ?')->execute([$vid, $grn['grn_id']]);
            $gv = proc_grn($pdo, $cid, (int) $grn['grn_id']);
            if (abs($gv['value'] - $subtotal) > 0.004) {
                $match = ' Note: the bill (' . acc_money($subtotal, $company['currency_symbol']) . ' before VAT) differs from the goods received on ' . $grn['grn_no'] . ' (' . acc_money($gv['value'], $company['currency_symbol']) . ').';
            }
        }
        acc_log($pdo, $company, 'voucher', $vid, 'post', 'Purchase invoice ' . $no . ' (' . $sup['name'] . ' bill ' . $billNo . ') posted' . ($grn ? ' against ' . $grn['grn_no'] : ''), null,
            ['voucher_no' => $no, 'date' => $date, 'supplier' => $sup['name'], 'bill_no' => $billNo, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $total, 'lines' => $lines]);
        $pdo->commit();
        acc_out(['message' => 'Purchase invoice ' . $no . ' posted for ' . acc_money($total, $company['currency_symbol']) . '.' . $match, 'voucher_id' => $vid]);
    }

    // ------------------------------------------------------------ supplier payments
    case 'proc.payment.save': {
        acc_need($pdo, 'procurement.payments.post');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $sup = proc_supplier_in_company($pdo, $cid, (int) ($_POST['supplier_id'] ?? 0));
        $date = in_date('voucher_date', $company);
        $amount = in_amount($_POST['amount'] ?? 0);
        if ($amount <= 0) acc_fail('Enter the amount paid.');
        $from = acc_account_in_company($pdo, $cid, (int) ($_POST['paid_from'] ?? 0));
        if (!in_array($from['group_name'], ['Cash-in-Hand', 'Bank Accounts'], true)) acc_fail('Pay from a cash or bank ledger.');
        // Withholding tax (v12): deducted from what the bank pays; the supplier is still settled for the full amount.
        $wht = null;
        $whtBase = 0.0;
        $whtAmount = 0.0;
        if ((int) ($_POST['wht_code_id'] ?? 0) > 0) {
            $w = $pdo->prepare('SELECT * FROM np_wht_code WHERE wht_code_id = ? AND company_id = ? AND is_active = 1');
            $w->execute([(int) $_POST['wht_code_id'], $cid]);
            $wht = $w->fetch();
            if (!$wht) acc_fail('Choose an active withholding tax class.');
            $whtBase = in_amount($_POST['wht_base'] ?? 0) ?: $amount;
            if ($whtBase > $amount + 0.004) acc_fail('The amount WHT is worked on cannot be more than the amount settled.');
            $whtAmount = round($whtBase * (float) $wht['rate'] / 100, 2);
            if ($whtAmount >= $amount) acc_fail('The withholding tax cannot be the whole payment.');
            $whtAcc = acc_system_account($pdo, $cid, 'wht_payable');
            if (!$whtAcc) acc_fail('The built-in WHT Payable ledger is missing.');
        }
        $token = acc_post_token($pdo, $cid);

        $pdo->beginTransaction();
        $open = [];
        foreach (proc_bills($pdo, $cid, ['supplier_id' => $sup['supplier_id'], 'posted_only' => true, 'open_only' => true]) as $bill) {
            $open[(int) $bill['voucher_id']] = $bill;
        }
        if ($open) {
            $pdo->query('SELECT voucher_id FROM np_voucher WHERE voucher_id IN (' . implode(',', array_keys($open)) . ') FOR UPDATE')->fetchAll();
        }
        $alloc = [];
        foreach ((array) ($_POST['alloc'] ?? []) as $billId => $value) {
            $value = in_amount($value);
            if ($value <= 0) continue;
            $billId = (int) $billId;
            if (!isset($open[$billId])) {
                $pdo->rollBack();
                acc_fail('One of the bills is no longer open. Reload and try again.');
            }
            if ($value > $open[$billId]['outstanding'] + 0.004) {
                $pdo->rollBack();
                acc_fail('More than the unpaid amount was allocated to ' . $open[$billId]['voucher_no'] . '.');
            }
            $alloc[$billId] = $value;
        }
        if (array_sum($alloc) > $amount + 0.004) {
            $pdo->rollBack();
            acc_fail('Allocations add up to more than the amount paid.');
        }
        $no = acc_next_number($pdo, $cid, 'payment', 'PV-');
        $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, supplier_id, reference, narration, total, wht_code_id, wht_base, wht_rate, wht_amount, payment_mode, post_token, created_by) VALUES (?, 'Payment', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$cid, $no, $date, $sup['supplier_id'], in_str('reference', 100) ?: null, in_str('narration', 500) ?: null, $amount, $wht ? $wht['wht_code_id'] : null, $wht ? $whtBase : 0, $wht ? $wht['rate'] : 0, $whtAmount, $from['group_name'] === 'Cash-in-Hand' ? 'Cash' : 'Bank', $token, $staff]);
        $vid = (int) $pdo->lastInsertId();
        $post = [[(int) $sup['account_id'], $amount, 0, 'Payment ' . $no], [(int) $from['account_id'], 0, round($amount - $whtAmount, 2), 'Paid to ' . $sup['name']]];
        if ($wht) $post[] = [(int) $whtAcc['account_id'], 0, $whtAmount, 'WHT ' . $wht['code'] . ' ' . rtrim(rtrim(number_format((float) $wht['rate'], 2), '0'), '.') . '% on ' . $no];
        acc_post_lines($pdo, $cid, $vid, $post);
        $allocStmt = $pdo->prepare('INSERT INTO np_receipt_allocation (receipt_voucher_id, invoice_voucher_id, amount) VALUES (?, ?, ?)');
        foreach ($alloc as $billId => $value) {
            $allocStmt->execute([$vid, $billId, $value]);
        }
        acc_log($pdo, $company, 'voucher', $vid, 'post', 'Payment ' . $no . ' to ' . $sup['name'] . ' posted', null, ['voucher_no' => $no, 'date' => $date, 'amount' => $amount, 'paid_from' => $from['name'], 'allocations' => $alloc]);
        $pdo->commit();
        $onAccount = round($amount - array_sum($alloc), 2);
        acc_out(['message' => 'Payment ' . $no . ' posted for ' . acc_money($amount, $company['currency_symbol']) . ($onAccount > 0 ? ' (' . acc_money($onAccount, $company['currency_symbol']) . ' as an advance)' : '')
            . ($wht ? ': ' . acc_money($amount - $whtAmount, $company['currency_symbol']) . ' paid, ' . acc_money($whtAmount, $company['currency_symbol']) . ' withholding tax kept for the tax office.' : '.'), 'voucher_id' => $vid]);
    }
}

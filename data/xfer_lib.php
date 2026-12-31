<?php

declare(strict_types=1);

/*
 * NextPrime Data Import & Export (v14).
 * Import: rows (already mapped to our fields in the browser) for customers, suppliers, ledgers or stock items. Every
 * row is checked and inserted inside one transaction exactly as the normal forms would; a dry run (or any bad row)
 * rolls everything back, so an import is all or nothing and "Check" shows the same errors the import would hit.
 * Export: CSV lists (Excel opens them) of master data and documents, or a ZIP with all of them.
 */

require_once __DIR__ . '/../inventory/inv_lib.php';
require_once __DIR__ . '/../procurement/proc_lib.php';

/** Import kinds: label, permission to create, fields [key => [label, required, help]]. */
function xfer_import_kinds(): array
{
    $party = [
        'name' => ['Name', true, 'Full name as it should appear on documents'], 'contact_person' => ['Contact person', false, ''], 'phone' => ['Phone', false, ''], 'email' => ['Email', false, ''],
        'address' => ['Address', false, ''], 'city' => ['City', false, ''], 'state' => ['State', false, ''], 'tax_id' => ['TIN', false, 'Tax Identification Number'],
    ];
    return [
        'customers' => ['Customers', 'sales.customers.manage', $party + ['credit_limit' => ['Credit limit', false, '0 = no limit'], 'credit_days' => ['Credit days', false, '0 to 365'], 'opening_balance' => ['Opening balance', false, 'What they owed when the books began'], 'opening_type' => ['Dr / Cr', false, 'Dr = they owe you (default)']]],
        'suppliers' => ['Suppliers', 'procurement.suppliers.manage', $party + ['bank_name' => ['Bank', false, ''], 'bank_account' => ['Account number', false, ''], 'credit_days' => ['Credit days', false, '0 to 365'], 'opening_balance' => ['Opening balance', false, 'What you owed them when the books began'], 'opening_type' => ['Dr / Cr', false, 'Cr = you owe them (default)']]],
        'ledgers' => ['Ledgers (chart of accounts)', 'finance.accounts.manage', ['name' => ['Ledger name', true, ''], 'code' => ['Code', false, 'Leave blank for the next number'], 'group' => ['Group', true, 'e.g. Indirect Expenses, Bank Accounts, Fixed Assets'], 'opening_balance' => ['Opening balance', false, ''], 'opening_type' => ['Dr / Cr', false, 'Dr for assets and expenses (default)'], 'description' => ['Description', false, '']]],
        'items' => ['Stock items', 'inventory.items.manage', ['name' => ['Item name', true, ''], 'code' => ['Code', false, 'Leave blank for the next number'], 'category' => ['Category', false, ''], 'unit' => ['Unit', true, 'NOS, PCS, KG ...'], 'purchase_price' => ['Purchase price', false, ''], 'sale_price' => ['Sale price', false, ''], 'reorder_level' => ['Reorder level', false, ''], 'tracking' => ['Tracking', false, 'None, Batch or Serial'], 'opening_qty' => ['Opening quantity', false, 'Into the warehouse chosen on the page']]],
    ];
}

/** Number from a spreadsheet cell: 1,234.50 / ₦1 234 / (500) for negatives. */
function xfer_num(mixed $v): float
{
    $s = trim((string) $v);
    if ($s === '') return 0.0;
    $neg = preg_match('/^\(.*\)$/', $s) === 1;
    $s = preg_replace('/[^0-9.\-]/', '', $s);
    if (!is_numeric($s)) throw new RuntimeException('"' . trim((string) $v) . '" is not a number');
    return round(($neg ? -1 : 1) * (float) $s, 3);
}

/**
 * Checks and inserts rows; returns ['ok' => n, 'errors' => [[row, message]], 'created' => [...]]. Always inside the
 * caller's transaction; the caller commits only when there are no errors and it is not a dry run.
 */
function xfer_import(PDO $pdo, array $company, string $kind, array $rows, array $opt, string $staff): array
{
    $cid = (int) $company['company_id'];
    $fields = xfer_import_kinds()[$kind][2];
    $errors = [];
    $created = [];
    $seen = [];
    $names = array_change_key_case(array_flip(array_map('mb_strtolower', $pdo->query('SELECT name FROM np_account WHERE company_id = ' . $cid)->fetchAll(PDO::FETCH_COLUMN))), CASE_LOWER);
    $groups = [];
    foreach (acc_groups($pdo, $cid) as $g) {
        $groups[mb_strtolower($g['name'])] = (int) $g['group_id'];
    }
    $uoms = [];
    foreach (inv_uoms($pdo, $cid) as $u) {
        $uoms[strtoupper($u['code'])] = $u;
    }
    $wh = null;
    if ($kind === 'items' && array_filter($rows, static fn ($r) => trim((string) ($r['opening_qty'] ?? '')) !== '' && (float) $r['opening_qty'] != 0)) {
        $wh = inv_warehouse_in_company($pdo, $cid, (int) ($opt['warehouse_id'] ?? 0));
        if (!empty($company['locked_until']) && $company['books_begin'] <= $company['locked_until']) throw new RuntimeException('The opening date is in a closed period: import the items without opening stock, or reopen the period.');
    }
    foreach ($rows as $i => $r) {
        $n = $i + 1;
        try {
            $v = [];
            foreach ($fields as $k => [$label, $req]) {
                $v[$k] = mb_substr(trim((string) ($r[$k] ?? '')), 0, 255);
                if ($req && $v[$k] === '') throw new RuntimeException($label . ' is empty');
            }
            $name = mb_substr($v['name'], 0, 150);
            if (mb_strlen($name) < 2) throw new RuntimeException('the name is too short');
            $lname = mb_strtolower($name);
            if (isset($seen[$lname])) throw new RuntimeException('"' . $name . '" is also on row ' . $seen[$lname]);
            $seen[$lname] = $n;
            $opening = isset($v['opening_balance']) ? xfer_num($v['opening_balance']) : 0.0;
            $type = strtoupper($v['opening_type'] ?? '');
            $type = in_array($type, ['DR', 'CR'], true) ? ucfirst(strtolower($type)) : ($kind === 'suppliers' ? 'Cr' : 'Dr');
            if ($opening < 0) { $opening = -$opening; $type = $type === 'Dr' ? 'Cr' : 'Dr'; }
            if (($v['email'] ?? '') !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('"' . $v['email'] . '" is not an email address');
            $days = ($v['credit_days'] ?? '') === '' ? ($kind === 'suppliers' ? 30 : 0) : (int) xfer_num($v['credit_days']);
            if ($days < 0 || $days > 365) throw new RuntimeException('credit days must be 0 to 365');

            if ($kind === 'customers' || $kind === 'suppliers') {
                if (isset($names[$lname])) throw new RuntimeException('a ledger, customer or supplier called "' . $name . '" already exists');
                $group = acc_group_id_by_name($pdo, $cid, $kind === 'customers' ? 'Sundry Debtors' : 'Sundry Creditors');
                if (!$group) throw new RuntimeException('the ' . ($kind === 'customers' ? 'Sundry Debtors' : 'Sundry Creditors') . ' group is missing');
                $code = acc_next_number($pdo, $cid, $kind === 'customers' ? 'customer' : 'supplier', $kind === 'customers' ? 'C' : 'S');
                $pdo->prepare('INSERT INTO np_account (company_id, group_id, code, name, opening_balance, opening_type, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$cid, $group, $code, $name, $opening, $type, $kind === 'customers' ? 'Customer ledger' : 'Supplier ledger', $staff]);
                $acc = (int) $pdo->lastInsertId();
                $common = [$cid, $acc, $code, $name, $v['contact_person'] ?: null, $v['phone'] ?: null, $v['email'] ?: null, $v['address'] ?: null, $v['city'] ?: null, $v['state'] ?: null, $v['tax_id'] ?: null];
                if ($kind === 'customers') {
                    $limit = xfer_num($v['credit_limit']);
                    if ($limit < 0) throw new RuntimeException('the credit limit cannot be negative');
                    $pdo->prepare('INSERT INTO np_customer (company_id, account_id, code, name, contact_person, phone, email, address, city, state, tax_id, credit_limit, credit_days, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute(array_merge($common, [$limit, $days, $staff]));
                } else {
                    $pdo->prepare('INSERT INTO np_supplier (company_id, account_id, code, name, contact_person, phone, email, address, city, state, tax_id, bank_name, bank_account, credit_days, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute(array_merge($common, [$v['bank_name'] ?: null, preg_replace('/\s+/', '', $v['bank_account']) ?: null, $days, $staff]));
                }
                $names[$lname] = true;
                $created[] = $code . ' · ' . $name;
            } elseif ($kind === 'ledgers') {
                if (isset($names[$lname])) throw new RuntimeException('a ledger called "' . $name . '" already exists');
                $gid = $groups[mb_strtolower($v['group'])] ?? null;
                if (!$gid) throw new RuntimeException('group "' . $v['group'] . '" is not in the chart of accounts');
                if (in_array(mb_strtolower($v['group']), ['sundry debtors', 'sundry creditors'], true)) throw new RuntimeException('customers and suppliers are imported as Customers or Suppliers, not as ledgers');
                $code = strtoupper($v['code']);
                if ($code === '') {
                    $code = acc_next_number($pdo, $cid, 'ledger', 'L');
                } elseif (!preg_match('/^[A-Z0-9][A-Z0-9\-\/.]{0,19}$/', $code)) {
                    throw new RuntimeException('code "' . $code . '" should be letters, numbers or dashes');
                }
                $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_account WHERE company_id = ? AND code = ?');
                $dupe->execute([$cid, $code]);
                if ((int) $dupe->fetchColumn()) throw new RuntimeException('code ' . $code . ' is already used');
                $pdo->prepare('INSERT INTO np_account (company_id, group_id, code, name, opening_balance, opening_type, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$cid, $gid, $code, $name, $opening, $type, $v['description'] ?: null, $staff]);
                $names[$lname] = true;
                $created[] = $code . ' · ' . $name;
            } else { // items
                $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_item WHERE company_id = ? AND LOWER(name) = ?');
                $dupe->execute([$cid, $lname]);
                if ((int) $dupe->fetchColumn()) throw new RuntimeException('an item called "' . $name . '" already exists');
                $u = $uoms[strtoupper($v['unit'])] ?? null;
                if (!$u) throw new RuntimeException('unit "' . $v['unit'] . '" is not one of ' . implode(', ', array_keys($uoms)));
                $track = ['' => 'None', 'NONE' => 'None', 'NO' => 'None', 'BATCH' => 'Batch', 'LOT' => 'Batch', 'SERIAL' => 'Serial', 'SN' => 'Serial'][strtoupper($v['tracking'])] ?? null;
                if (!$track) throw new RuntimeException('tracking should be None, Batch or Serial');
                $cost = xfer_num($v['purchase_price']);
                $sale = xfer_num($v['sale_price']);
                $reorder = xfer_num($v['reorder_level']);
                $qty = xfer_num($v['opening_qty']);
                if ($cost < 0 || $sale < 0 || $reorder < 0 || $qty < 0) throw new RuntimeException('numbers cannot be negative');
                if ($qty > 0 && $cost <= 0) throw new RuntimeException('opening stock needs a purchase price (its cost)');
                if ($qty > 0 && $track === 'Serial') throw new RuntimeException('serial-numbered items get their opening stock (with the serial numbers) from the item afterwards');
                inv_check_qty_decimals(['name' => $name, 'uom_code' => $u['code'], 'decimals' => $u['decimals']], $qty);
                $code = strtoupper($v['code']);
                if ($code !== '') {
                    if (!preg_match('/^[A-Z0-9][A-Z0-9\-\/.]{0,29}$/', $code)) throw new RuntimeException('code "' . $code . '" should be letters, numbers or dashes');
                    $dc = $pdo->prepare('SELECT COUNT(*) FROM np_item WHERE company_id = ? AND code = ?');
                    $dc->execute([$cid, $code]);
                    if ((int) $dc->fetchColumn()) throw new RuntimeException('code ' . $code . ' is already used');
                } else {
                    $code = acc_next_number($pdo, $cid, 'item', 'IT-');
                }
                $pdo->prepare('INSERT INTO np_item (company_id, code, name, category, uom_id, sale_price, purchase_price, reorder_level, tracking, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$cid, $code, $name, mb_substr($v['category'], 0, 80) ?: null, $u['uom_id'], $sale, $cost, $reorder, $track, $staff]);
                $itemId = (int) $pdo->lastInsertId();
                if ($qty > 0) {
                    inv_receive($pdo, $company, $itemId, (int) $wh['warehouse_id'], $qty, $cost, (string) $company['books_begin'], 'Opening', null, 'OPENING', 'Opening stock (import)');
                }
                $created[] = $code . ' · ' . $name;
            }
        } catch (RuntimeException $e) {
            $errors[] = [$n, $e->getMessage()];
            if (count($errors) >= 200) break;
        }
    }
    return ['ok' => count($created), 'errors' => $errors, 'created' => $created];
}

/** Export kinds: label, permission needed besides data.export.run, whether a period applies. */
const XFER_EXPORTS = [
    'customers' => ['Customers with balances', 'sales.customers.view', false],
    'suppliers' => ['Suppliers with balances', 'procurement.suppliers.view', false],
    'ledgers' => ['Chart of accounts with balances', 'accounting.chart', false],
    'items' => ['Stock items with stock and value', 'inventory.items.view', false],
    'invoices' => ['Sales invoices and credit notes', 'accounting.sales_invoice', true],
    'bills' => ['Supplier bills', 'procurement.invoices.view', true],
    'cashbook' => ['Receipts and payments', 'accounting.receipts', true],
    'journal' => ['All ledger entries (journal)', 'accounting.journal', true],
    'stock_moves' => ['Stock movements', 'inventory.valuation.view', true],
];

/** One export as [headers, rows]. */
function xfer_export(PDO $pdo, array $company, string $kind, string $from, string $to): array
{
    $cid = (int) $company['company_id'];
    $acc = acc_accounts($pdo, $cid);
    $bal = static fn ($id) => round((float) ($acc[(int) $id]['balance'] ?? 0), 2);
    $q = static function (string $sql, array $p) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchAll(); };
    switch ($kind) {
        case 'customers':
            return [['Code', 'Name', 'Contact person', 'Phone', 'Email', 'Address', 'City', 'State', 'TIN', 'Credit limit', 'Credit days', 'Opening balance', 'Dr/Cr', 'Balance (Dr = owes us)', 'Active'],
                array_map(static fn ($r) => [$r['code'], $r['name'], $r['contact_person'], $r['phone'], $r['email'], $r['address'], $r['city'], $r['state'], $r['tax_id'], $r['credit_limit'], $r['credit_days'], $r['opening_balance'], $r['opening_type'], $bal($r['account_id']), $r['is_active'] ? 'Yes' : 'No'],
                    $q('SELECT c.*, a.opening_balance, a.opening_type FROM np_customer c JOIN np_account a ON a.account_id = c.account_id WHERE c.company_id = ? ORDER BY c.name', [$cid]))];
        case 'suppliers':
            return [['Code', 'Name', 'Contact person', 'Phone', 'Email', 'Address', 'City', 'State', 'TIN', 'Bank', 'Account number', 'Credit days', 'Opening balance', 'Dr/Cr', 'Balance (Cr = we owe)', 'Active'],
                array_map(static fn ($r) => [$r['code'], $r['name'], $r['contact_person'], $r['phone'], $r['email'], $r['address'], $r['city'], $r['state'], $r['tax_id'], $r['bank_name'], $r['bank_account'], $r['credit_days'], $r['opening_balance'], $r['opening_type'], -$bal($r['account_id']), $r['is_active'] ? 'Yes' : 'No'],
                    $q('SELECT s.*, a.opening_balance, a.opening_type FROM np_supplier s JOIN np_account a ON a.account_id = s.account_id WHERE s.company_id = ? ORDER BY s.name', [$cid]))];
        case 'ledgers':
            return [['Code', 'Ledger', 'Group', 'Opening balance', 'Dr/Cr', 'Balance (Dr +, Cr -)', 'Built-in', 'Active'],
                array_map(static fn ($r) => [$r['code'], $r['name'], $r['group_name'], $r['opening_balance'], $r['opening_type'], $bal($r['account_id']), $r['system_key'] ? 'Yes' : '', $r['is_active'] ? 'Yes' : 'No'],
                    $q('SELECT a.*, g.name AS group_name FROM np_account a JOIN np_account_group g ON g.group_id = a.group_id WHERE a.company_id = ? ORDER BY a.code', [$cid]))];
        case 'items':
            return [['Code', 'Name', 'Category', 'Unit', 'Tracking', 'Purchase price', 'Sale price', 'Reorder level', 'On hand', 'Average cost', 'Value', 'Active'],
                array_map(static fn ($i) => [$i['code'], $i['name'], $i['category'], $i['uom_code'], $i['tracking'], $i['purchase_price'], $i['sale_price'], $i['reorder_level'], $i['qty'], $i['avg_cost'], $i['value'], $i['is_active'] ? 'Yes' : 'No'], array_values(inv_items($pdo, $cid)))];
        case 'invoices':
            return [['Date', 'Number', 'Type', 'Customer', 'Customer TIN', 'Reference', 'Subtotal', 'Discount', 'Tax', 'Total', 'Status'],
                array_map(static fn ($r) => [$r['voucher_date'], $r['voucher_no'], $r['voucher_type'] === 'Sales' ? 'Invoice' : 'Credit note', $r['name'], $r['tax_id'], $r['reference'], $r['subtotal'], $r['discount'], $r['tax_amount'], $r['total'], $r['status']],
                    $q("SELECT v.*, c.name, c.tax_id FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id WHERE v.company_id = ? AND v.voucher_type IN ('Sales', 'CreditNote') AND v.voucher_date BETWEEN ? AND ? ORDER BY v.voucher_date, v.voucher_id", [$cid, $from, $to]))];
        case 'bills':
            return [['Date', 'Number', 'Supplier', 'Supplier TIN', "Supplier's invoice", 'Subtotal', 'VAT', 'Total', 'Due', 'Status'],
                array_map(static fn ($r) => [$r['voucher_date'], $r['voucher_no'], $r['name'], $r['tax_id'], $r['reference'], $r['subtotal'], $r['tax_amount'], $r['total'], $r['due_date'], $r['status']],
                    $q("SELECT v.*, s.name, s.tax_id FROM np_voucher v JOIN np_supplier s ON s.supplier_id = v.supplier_id WHERE v.company_id = ? AND v.voucher_type = 'Purchase' AND v.voucher_date BETWEEN ? AND ? ORDER BY v.voucher_date, v.voucher_id", [$cid, $from, $to]))];
        case 'cashbook':
            return [['Date', 'Number', 'Type', 'Customer / supplier', 'Reference', 'Amount', 'WHT withheld', 'Status'],
                array_map(static fn ($r) => [$r['voucher_date'], $r['voucher_no'], $r['voucher_type'], $r['party'], $r['reference'], $r['total'], $r['wht_amount'], $r['status']],
                    $q("SELECT v.*, COALESCE(c.name, s.name) party FROM np_voucher v LEFT JOIN np_customer c ON c.customer_id = v.customer_id LEFT JOIN np_supplier s ON s.supplier_id = v.supplier_id WHERE v.company_id = ? AND v.voucher_type IN ('Receipt', 'Payment', 'Refund', 'TaxPayment') AND v.voucher_date BETWEEN ? AND ? ORDER BY v.voucher_date, v.voucher_id", [$cid, $from, $to]))];
        case 'journal':
            return [['Date', 'Voucher', 'Type', 'Status', 'Ledger code', 'Ledger', 'Debit', 'Credit', 'Narration'],
                array_map(static fn ($r) => [$r['voucher_date'], $r['voucher_no'], $r['voucher_type'], $r['status'], $r['code'], $r['name'], $r['debit'], $r['credit'], $r['narration']],
                    $q("SELECT v.voucher_date, v.voucher_no, v.voucher_type, v.status, a.code, a.name, l.debit, l.credit, l.narration FROM np_voucher_line l JOIN np_voucher v ON v.voucher_id = l.voucher_id JOIN np_account a ON a.account_id = l.account_id WHERE v.company_id = ? AND v.voucher_date BETWEEN ? AND ? AND v.status <> 'Cancelled' ORDER BY v.voucher_date, v.voucher_id, l.sort_order", [$cid, $from, $to]))];
        case 'stock_moves':
            return [['Date', 'Item code', 'Item', 'Warehouse', 'Movement', 'Document', 'In', 'Out', 'Cost per unit', 'Note'],
                array_map(static fn ($r) => [$r['move_date'], $r['code'], $r['name'], $r['wh'], INV_SOURCES[$r['source_type']] ?? $r['source_type'], $r['source_no'], (float) $r['qty'] > 0 ? $r['qty'] : '', (float) $r['qty'] < 0 ? -(float) $r['qty'] : '', $r['rate'], $r['note']],
                    $q('SELECT m.*, i.code, i.name, w.name wh FROM np_stock_move m JOIN np_item i ON i.item_id = m.item_id JOIN np_warehouse w ON w.warehouse_id = m.warehouse_id WHERE m.company_id = ? AND m.move_date BETWEEN ? AND ? ORDER BY m.move_date, m.move_id', [$cid, $from, $to]))];
    }
    throw new RuntimeException('Unknown export.');
}

/** CSV text (UTF-8 with BOM, so Excel shows ₦ and accents correctly). */
function xfer_csv(array $head, array $rows): string
{
    $f = fopen('php://temp', 'w+');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, $head);
    foreach ($rows as $r) {
        fputcsv($f, array_map(static fn ($c) => is_string($c) && preg_match('/^[=+\-@]/', $c) ? "'" . $c : $c, $r)); // no formula injection in Excel
    }
    rewind($f);
    $s = stream_get_contents($f);
    fclose($f);
    return $s;
}

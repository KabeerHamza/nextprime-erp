<?php

declare(strict_types=1);

/*
 * NextPrime Reports (2026-10-17): one "Reports" page at the end of each menu category (owner: "report under each
 * category"), following tally 2.png (Receivables Reports, Payables Reports, Stock Reports, Financial Statements ...).
 * Each report is a definition (title, help, filters) and a runner that returns columns + rows (+ totals, chart).
 * The page (rpt_ui.php) renders them in the browser: sort, search, totals, bar chart, CSV and print.
 * Column types: text, date, money, qty, int, pct, code. Money is in the company currency.
 */

require_once __DIR__ . '/../sales/sales_lib.php';
require_once __DIR__ . '/../procurement/proc_lib.php';

const RPT_CATEGORIES = [
    'master' => ['Setup & Master Data', 'reports/master.php', 'reports.master.view', 'rpt_master'],
    'sales' => ['Sales & Receivables', 'reports/sales.php', 'reports.sales.view', 'rpt_sales'],
    'purchases' => ['Procurement & Payables', 'reports/purchases.php', 'reports.purchases.view', 'rpt_purchases'],
    'stock' => ['Inventory & Warehousing', 'reports/stock.php', 'reports.stock.view', 'rpt_stock'],
    'finance' => ['Finance & Accounting', 'reports/finance.php', 'reports.finance.view', 'rpt_finance'],
    'tax' => ['Tax & Compliance', 'reports/tax.php', 'reports.tax.view', 'rpt_tax'],
    'admin' => ['Administration & Control', 'reports/admin.php', 'reports.admin.view', 'rpt_admin'],
];

/** Reports per category: key => [title, icon, help, filters]. Filters: period, as_at, customer, supplier, item, warehouse, account, days, entity. */
function rpt_definitions(string $cat): array
{
    return [
        'master' => [
            'customer_list' => ['Customer list', 'fa-user-group', 'Every customer with contact, credit terms, price list, tax profile and balance.', []],
            'supplier_list' => ['Supplier list', 'fa-truck-field', 'Every supplier with contact, bank, credit days and what you owe.', []],
            'item_prices' => ['Item price list', 'fa-tags', 'Every stock item with its standard prices and its price on each price list.', []],
            'tax_codes' => ['Tax codes', 'fa-percent', 'Tax codes, rates and how much tax each has charged on posted invoices.', []],
        ],
        'sales' => [
            'invoice_register' => ['Invoice register', 'fa-file-invoice', 'Every sales invoice in the period with what has been paid and what is still owed.', ['period', 'customer']],
            'sales_by_customer' => ['Sales by customer', 'fa-ranking-star', 'Who buys the most: invoices, sales, tax and outstanding per customer.', ['period']],
            'sales_by_item' => ['Sales by item', 'fa-boxes-stacked', 'What sells: quantity, value and average price per item or service.', ['period']],
            'receivables_ageing' => ['Receivables ageing', 'fa-hourglass-half', 'What customers owe, by how late it is.', ['as_at']],
            'customer_statement' => ['Customer ledger', 'fa-list-ul', 'Every entry on one customer\'s account with the running balance.', ['period', 'customer']],
            'credit_notes' => ['Credit notes & returns', 'fa-arrow-rotate-left', 'Every credit note in the period: what was returned or credited, why, and how it was settled or refunded.', ['period', 'customer']],
            'uninvoiced_deliveries' => ['Delivered, not invoiced', 'fa-truck', 'Goods that left on delivery notes but have not been invoiced yet: money not yet billed.', []],
            'quote_conversion' => ['Quotations & orders', 'fa-chart-pie', 'Quotations by outcome and sales orders by status, with values.', ['period']],
        ],
        'purchases' => [
            'purchase_register' => ['Purchase register', 'fa-file-invoice-dollar', 'Every supplier bill in the period with what has been paid and what is still owed.', ['period', 'supplier']],
            'purchases_by_supplier' => ['Purchases by supplier', 'fa-ranking-star', 'How much is bought from each supplier.', ['period']],
            'received_by_item' => ['Goods received by item', 'fa-dolly', 'Quantities and value received per item (goods receipts).', ['period']],
            'payables_ageing' => ['Payables ageing', 'fa-hourglass-half', 'What you owe suppliers, by how late it is.', ['as_at']],
            'open_requisitions' => ['Open requisitions', 'fa-clipboard-question', 'Requisitions waiting for approval or still to be ordered, and how long they have waited.', []],
            'open_orders' => ['Open purchase orders', 'fa-file-signature', 'Approved orders with goods still to arrive.', []],
        ],
        'stock' => [
            'stock_movement' => ['Stock movement', 'fa-arrows-up-down', 'Opening, in, out and closing quantity per item for the period.', ['period', 'warehouse']],
            'stock_by_warehouse' => ['Stock by warehouse', 'fa-warehouse', 'Quantity and value of every item in every warehouse.', ['as_at']],
            'reorder' => ['Reorder report', 'fa-cart-plus', 'Active items below their reorder level, and how many to buy.', []],
            'slow_moving' => ['Slow-moving stock', 'fa-hourglass-end', 'Items in stock that have not been sold or used for a number of days.', ['days']],
            'item_movements' => ['Item movements', 'fa-list-ul', 'Every movement of one item with the running quantity.', ['period', 'item']],
            'batch_stock' => ['Batch & serial stock', 'fa-barcode', 'Every batch and serial number in stock, per warehouse, with its expiry date and value.', ['warehouse']],
            'expiring' => ['Expiring batches', 'fa-hourglass-half', 'Batches in stock that expire within a number of days, or have already expired.', ['days']],
        ],
        'tax' => [
            'vat_summary' => ['VAT summary by month', 'fa-scale-unbalanced', 'Output VAT charged, input VAT paid and the difference for each month, straight from the VAT ledgers.', ['period']],
            'sales_tax' => ['Sales tax register', 'fa-file-invoice', 'Every invoice and credit note with the customer\'s TIN, tax code, value and VAT.', ['period', 'customer']],
            'purchase_tax' => ['Purchase VAT register', 'fa-file-invoice-dollar', 'Every supplier bill with the supplier\'s TIN, their invoice number, value and input VAT.', ['period', 'supplier']],
            'wht_schedule' => ['WHT schedule', 'fa-hand-holding-hand', 'Withholding tax deducted per supplier payment, with TIN, nature, rate and remittance: the schedule for the tax office.', ['period', 'supplier']],
            'vat_returns' => ['VAT returns filed', 'fa-file-contract', 'Every VAT return with its figures, what was paid and what is still due.', []],
            'missing_tin' => ['Missing tax IDs', 'fa-id-card', 'Customers and suppliers with taxable documents in the period but no TIN on file.', ['period']],
        ],
        'finance' => [
            'profit_loss' => ['Profit & Loss', 'fa-chart-line', 'Income less expenses for the period: did the business make a profit?', ['period']],
            'balance_sheet' => ['Balance Sheet', 'fa-scale-balanced', 'What the business owns and owes, and the owner\'s equity, on a date.', ['as_at']],
            'general_ledger' => ['General ledger', 'fa-book', 'Every entry on one ledger with the running balance.', ['period', 'account']],
            'vat_summary' => ['VAT summary', 'fa-percent', 'VAT charged on sales, VAT paid on purchases, and the difference to pay over.', ['period']],
            'cash_bank' => ['Cash & bank book', 'fa-building-columns', 'Money in and out of every cash and bank ledger in the period.', ['period']],
        ],
        'admin' => [
            'edit_log' => ['Activity log', 'fa-clock-rotate-left', 'Who created, changed, approved or reversed what in the company you are working in.', ['period', 'entity']],
            'user_roles' => ['Users & roles', 'fa-users-gear', 'Every staff member with their roles and status.', []],
            'approvals' => ['Approvals', 'fa-user-check', 'Purchase orders, sales orders and stock counts approved or rejected, by whom, including self-approvals.', ['period']],
        ],
    ][$cat] ?? [];
}

/** Choices for the filters (customers, suppliers, items, warehouses, ledgers) of the company. */
function rpt_filter_options(PDO $pdo, int $cid): array
{
    $q = static function (string $sql) use ($pdo, $cid) { $st = $pdo->prepare($sql); $st->execute([$cid]); return $st->fetchAll(PDO::FETCH_NUM); };
    return [
        'customer' => $q('SELECT customer_id, CONCAT(code, " · ", name) FROM np_customer WHERE company_id = ? ORDER BY name'),
        'supplier' => $q('SELECT supplier_id, CONCAT(code, " · ", name) FROM np_supplier WHERE company_id = ? ORDER BY name'),
        'item' => $q('SELECT item_id, CONCAT(code, " · ", name) FROM np_item WHERE company_id = ? ORDER BY name'),
        'warehouse' => $q('SELECT warehouse_id, name FROM np_warehouse WHERE company_id = ? ORDER BY name'),
        'account' => $q('SELECT account_id, CONCAT(code, " · ", name) FROM np_account WHERE company_id = ? ORDER BY code'),
        'entity' => $q('SELECT DISTINCT entity, entity FROM np_edit_log WHERE company_id = ? ORDER BY entity'),
    ];
}

function rpt_col(string $key, string $label, string $type = 'text'): array
{
    return ['k' => $key, 'l' => $label, 't' => $type];
}

/** Runs one report. $p: from, to, as_at, customer, supplier, item, warehouse, account, days, entity. */
function rpt_run(PDO $pdo, ?array $company, string $cat, string $key, array $p): array
{
    $cid = $company ? (int) $company['company_id'] : 0;
    $from = $p['from'];
    $to = $p['to'];
    $asAt = $p['as_at'];
    $live = ACC_LIVE;
    switch ($cat . '.' . $key) {

        // ------------------------------------------------------------ master data
        case 'master.customer_list':
            $acc = acc_accounts($pdo, $cid);
            $st = $pdo->prepare('SELECT c.*, p.name AS price_list, t.code AS tax_code FROM np_customer c LEFT JOIN np_price_list p ON p.price_list_id = c.price_list_id LEFT JOIN np_tax_code t ON t.tax_code_id = c.tax_code_id WHERE c.company_id = ? ORDER BY c.name');
            $st->execute([$cid]);
            $rows = array_map(static fn ($c) => ['code' => $c['code'], 'name' => $c['name'], 'contact' => trim(implode(' · ', array_filter([$c['contact_person'], $c['phone'], $c['email']]))), 'city' => $c['city'],
                'credit_days' => (int) $c['credit_days'], 'credit_limit' => (float) $c['credit_limit'], 'control' => $c['credit_control'], 'price_list' => $c['price_list'] ?: 'Standard', 'tax' => $c['tax_code'] ?: 'Default',
                'balance' => (float) ($acc[(int) $c['account_id']]['balance'] ?? 0), 'status' => (int) $c['is_active'] ? 'Active' : 'Inactive'], $st->fetchAll());
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('name', 'Customer'), rpt_col('contact', 'Contact'), rpt_col('city', 'City'), rpt_col('credit_days', 'Days', 'int'), rpt_col('credit_limit', 'Credit limit', 'money'), rpt_col('control', 'Limit'), rpt_col('price_list', 'Price list'), rpt_col('tax', 'Tax'), rpt_col('balance', 'Balance (Dr)', 'money'), rpt_col('status', 'Status')],
                'rows' => $rows, 'sum' => ['balance'], 'chart' => ['name', 'balance']];
        case 'master.supplier_list':
            $rows = array_map(static fn ($s) => ['code' => $s['code'], 'name' => $s['name'], 'contact' => trim(implode(' · ', array_filter([$s['contact_person'], $s['phone'], $s['email']]))), 'tin' => $s['tax_id'],
                'bank' => trim(($s['bank_name'] ?? '') . ' ' . ($s['bank_account'] ?? '')), 'credit_days' => (int) $s['credit_days'], 'owed' => (float) $s['owed'], 'status' => (int) $s['is_active'] ? 'Active' : 'Inactive'], array_values(proc_suppliers($pdo, $cid)));
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('name', 'Supplier'), rpt_col('contact', 'Contact'), rpt_col('tin', 'TIN'), rpt_col('bank', 'Bank'), rpt_col('credit_days', 'Days', 'int'), rpt_col('owed', 'We owe', 'money'), rpt_col('status', 'Status')],
                'rows' => $rows, 'sum' => ['owed'], 'chart' => ['name', 'owed']];
        case 'master.item_prices':
            $lists = $pdo->prepare('SELECT price_list_id, name FROM np_price_list WHERE company_id = ? AND is_active = 1 ORDER BY name');
            $lists->execute([$cid]);
            $lists = $lists->fetchAll();
            $map = acc_price_map($pdo, $cid);
            $cols = [rpt_col('code', 'Code', 'code'), rpt_col('name', 'Item'), rpt_col('category', 'Category'), rpt_col('uom', 'Unit'), rpt_col('cost', 'Purchase price', 'money'), rpt_col('sale', 'Sale price', 'money'), rpt_col('margin', 'Margin', 'pct')];
            foreach ($lists as $l) {
                $cols[] = rpt_col('pl' . $l['price_list_id'], $l['name'], 'money');
            }
            $rows = [];
            foreach (inv_items($pdo, $cid) as $i) {
                $r = ['code' => $i['code'], 'name' => $i['name'], 'category' => $i['category'], 'uom' => $i['uom_code'], 'cost' => (float) $i['purchase_price'], 'sale' => (float) $i['sale_price'],
                    'margin' => (float) $i['sale_price'] > 0 ? round(((float) $i['sale_price'] - (float) $i['purchase_price']) / (float) $i['sale_price'] * 100, 1) : null];
                foreach ($lists as $l) {
                    $r['pl' . $l['price_list_id']] = $map[(int) $l['price_list_id']][(int) $i['item_id']] ?? null;
                }
                $rows[] = $r;
            }
            return ['cols' => $cols, 'rows' => $rows, 'chart' => ['name', 'margin']];
        case 'master.tax_codes':
            $st = $pdo->prepare("SELECT t.code, t.name, t.kind, t.rate, a.name AS ledger, (SELECT COUNT(*) FROM np_voucher v WHERE v.tax_code_id = t.tax_code_id AND v.status = 'Posted') n,
                (SELECT COALESCE(SUM(v.tax_amount), 0) FROM np_voucher v WHERE v.tax_code_id = t.tax_code_id AND v.status = 'Posted') tax FROM np_tax_code t LEFT JOIN np_account a ON a.account_id = t.account_id WHERE t.company_id = ? ORDER BY t.code");
            $st->execute([$cid]);
            $rows = array_map(static fn ($r) => ['code' => $r['code'], 'name' => $r['name'], 'kind' => $r['kind'], 'rate' => (float) $r['rate'], 'ledger' => $r['ledger'] ?: '—', 'n' => (int) $r['n'], 'tax' => (float) $r['tax']], $st->fetchAll());
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('name', 'Name'), rpt_col('kind', 'Kind'), rpt_col('rate', 'Rate', 'pct'), rpt_col('ledger', 'Posts to'), rpt_col('n', 'Invoices', 'int'), rpt_col('tax', 'Tax charged', 'money')], 'rows' => $rows, 'sum' => ['n', 'tax'], 'chart' => ['code', 'tax']];

        // ------------------------------------------------------------ sales
        case 'sales.invoice_register':
            $rows = array_map(static fn ($i) => ['date' => $i['voucher_date'], 'no' => $i['voucher_no'], '_v' => (int) $i['voucher_id'], 'customer' => $i['customer_name'], 'mode' => $i['payment_mode'],
                'net' => round((float) $i['subtotal'] - (float) $i['discount'], 2), 'tax' => (float) $i['tax_amount'], 'total' => (float) $i['total'], 'paid' => $i['paid'], 'outstanding' => $i['outstanding'], 'status' => $i['status'] === 'Posted' ? ($i['outstanding'] <= 0.004 ? 'Paid' : ($i['paid'] > 0 ? 'Part paid' : 'Unpaid')) : $i['status']],
                acc_invoices($pdo, $cid, ['from' => $from, 'to' => $to, 'customer_id' => $p['customer'] ?: null]));
            return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('no', 'Invoice', 'code'), rpt_col('customer', 'Customer'), rpt_col('mode', 'Payment'), rpt_col('net', 'Net', 'money'), rpt_col('tax', 'Tax', 'money'), rpt_col('total', 'Total', 'money'), rpt_col('paid', 'Paid', 'money'), rpt_col('outstanding', 'Outstanding', 'money'), rpt_col('status', 'Status')],
                'rows' => $rows, 'sum' => ['net', 'tax', 'total', 'paid', 'outstanding'], 'chart' => ['date', 'total'], 'note' => 'Reversed invoices are listed but not counted in Paid / Outstanding.'];
        case 'sales.sales_by_customer':
            $agg = [];
            foreach (acc_invoices($pdo, $cid, ['from' => $from, 'to' => $to, 'posted_only' => true]) as $i) {
                $k = (int) $i['customer_id'];
                $agg[$k] ??= ['customer' => $i['customer_name'], 'n' => 0, 'net' => 0, 'tax' => 0, 'total' => 0, 'outstanding' => 0];
                $agg[$k]['n']++;
                $agg[$k]['net'] += (float) $i['subtotal'] - (float) $i['discount'];
                $agg[$k]['tax'] += (float) $i['tax_amount'];
                $agg[$k]['total'] += (float) $i['total'];
                $agg[$k]['outstanding'] += $i['outstanding'];
            }
            $rows = array_values($agg);
            $sum = array_sum(array_column($rows, 'net')) ?: 1;
            foreach ($rows as &$r) { $r['share'] = round($r['net'] / $sum * 100, 1); }
            unset($r);
            usort($rows, static fn ($a, $b) => $b['net'] <=> $a['net']);
            return ['cols' => [rpt_col('customer', 'Customer'), rpt_col('n', 'Invoices', 'int'), rpt_col('net', 'Net sales', 'money'), rpt_col('share', 'Share', 'pct'), rpt_col('tax', 'Tax', 'money'), rpt_col('total', 'Total', 'money'), rpt_col('outstanding', 'Outstanding', 'money')],
                'rows' => $rows, 'sum' => ['n', 'net', 'tax', 'total', 'outstanding'], 'chart' => ['customer', 'net']];
        case 'sales.sales_by_item':
            $st = $pdo->prepare("SELECT COALESCE(it.code, '') code, COALESCE(it.name, ii.description) item, COALESCE(u.code, '') uom, SUM(ii.quantity) qty, SUM(ii.amount) amount, COUNT(DISTINCT v.voucher_id) n
                FROM np_invoice_item ii JOIN np_voucher v ON v.voucher_id = ii.voucher_id AND v.voucher_type = 'Sales' AND v.status = 'Posted' LEFT JOIN np_item it ON it.item_id = ii.stock_item_id LEFT JOIN np_uom u ON u.uom_id = it.uom_id
                WHERE v.company_id = ? AND v.voucher_date BETWEEN ? AND ? GROUP BY COALESCE(CONCAT('i', ii.stock_item_id), CONCAT('d', ii.description)) ORDER BY amount DESC");
            $st->execute([$cid, $from, $to]);
            $rows = array_map(static fn ($r) => ['code' => $r['code'], 'item' => $r['item'], 'uom' => $r['uom'], 'n' => (int) $r['n'], 'qty' => (float) $r['qty'], 'amount' => (float) $r['amount'], 'avg' => (float) $r['qty'] ? round((float) $r['amount'] / (float) $r['qty'], 2) : 0], $st->fetchAll());
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('item', 'Item / service'), rpt_col('uom', 'Unit'), rpt_col('n', 'Invoices', 'int'), rpt_col('qty', 'Quantity', 'qty'), rpt_col('amount', 'Sales (before discount & tax)', 'money'), rpt_col('avg', 'Average price', 'money')],
                'rows' => $rows, 'sum' => ['amount'], 'chart' => ['item', 'amount']];
        case 'sales.receivables_ageing':
            $rows = array_map(static fn ($a) => ['customer' => $a['customer'], 'n' => $a['count'], 'current' => $a['current'], 'd30' => $a['d30'], 'd60' => $a['d60'], 'd90' => $a['d90'], 'd90p' => $a['d90p'], 'total' => $a['total']], array_values(acc_ageing($pdo, $cid, $asAt)));
            return ['cols' => [rpt_col('customer', 'Customer'), rpt_col('n', 'Invoices', 'int'), rpt_col('current', 'Not due', 'money'), rpt_col('d30', '1-30 days', 'money'), rpt_col('d60', '31-60', 'money'), rpt_col('d90', '61-90', 'money'), rpt_col('d90p', '90+', 'money'), rpt_col('total', 'Total', 'money')],
                'rows' => $rows, 'sum' => ['current', 'd30', 'd60', 'd90', 'd90p', 'total'], 'chart' => ['customer', 'total']];
        case 'sales.customer_statement':
            if (!$p['customer']) return ['need' => 'Choose a customer.'];
            $c = acc_customer_in_company_rpt($pdo, $cid, (int) $p['customer']);
            return rpt_statement($pdo, $cid, (int) $c['account_id'], $from, $to);
        case 'sales.credit_notes':
            $sql = "SELECT v.voucher_id, v.voucher_no, v.voucher_date, v.status, c.name customer, a.voucher_no inv, v.narration, v.subtotal, v.discount, v.tax_amount, v.total,
                    (SELECT COALESCE(SUM(amount), 0) FROM np_receipt_allocation r WHERE r.receipt_voucher_id = v.voucher_id) settled,
                    (SELECT COALESCE(SUM(x.total), 0) FROM np_voucher x WHERE x.against_voucher_id = v.voucher_id AND x.voucher_type = 'Refund' AND x.status = 'Posted') refunded,
                    (SELECT COUNT(*) FROM np_stock_move m WHERE m.source_type = 'Return' AND m.source_id = v.voucher_id) returned
                FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id LEFT JOIN np_voucher a ON a.voucher_id = v.against_voucher_id
                WHERE v.company_id = ? AND v.voucher_type = 'CreditNote' AND v.voucher_date BETWEEN ? AND ?" . ($p['customer'] ? ' AND v.customer_id = ?' : '') . ' ORDER BY v.voucher_date, v.voucher_id';
            $st = $pdo->prepare($sql);
            $st->execute($p['customer'] ? [$cid, $from, $to, $p['customer']] : [$cid, $from, $to]);
            $rows = array_map(static fn ($r) => ['date' => $r['voucher_date'], 'no' => $r['voucher_no'], '_v' => (int) $r['voucher_id'], 'customer' => $r['customer'], 'inv' => $r['inv'], 'reason' => $r['narration'],
                'goods' => (int) $r['returned'] ? 'Returned to stock' : 'No stock back', 'net' => round((float) $r['subtotal'] - (float) $r['discount'], 2), 'tax' => (float) $r['tax_amount'], 'total' => (float) $r['total'],
                'settled' => (float) $r['settled'], 'refunded' => (float) $r['refunded'], 'held' => round((float) $r['total'] - (float) $r['settled'] - (float) $r['refunded'], 2), 'status' => $r['status']], $st->fetchAll());
            $live = array_filter($rows, static fn ($r) => $r['status'] === 'Posted');
            return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('no', 'Credit note', 'code'), rpt_col('customer', 'Customer'), rpt_col('inv', 'Invoice', 'code'), rpt_col('reason', 'Reason'), rpt_col('goods', 'Goods'),
                rpt_col('net', 'Net', 'money'), rpt_col('tax', 'VAT', 'money'), rpt_col('total', 'Total', 'money'), rpt_col('settled', 'Settled invoice', 'money'), rpt_col('refunded', 'Refunded', 'money'), rpt_col('held', 'Held as credit', 'money'), rpt_col('status', 'Status')],
                'rows' => $rows, 'sum' => ['net', 'tax', 'total', 'settled', 'refunded', 'held'], 'chart' => ['customer', 'total'],
                'note' => count($live) . ' posted credit note(s), ' . number_format(array_sum(array_column($live, 'total')), 2) . ' in total. Reversed credit notes are listed with the status Reversed.'];
        case 'sales.uninvoiced_deliveries':
            $st = $pdo->prepare("SELECT d.delivery_no, d.delivery_date, o.doc_no, c.name customer, i.code, l.description, l.quantity - l.invoiced_qty qty, ol.rate, (l.quantity - l.invoiced_qty) * ol.rate value
                FROM np_delivery d JOIN np_delivery_line l ON l.delivery_id = d.delivery_id JOIN np_sales_doc o ON o.doc_id = d.sales_doc_id JOIN np_customer c ON c.customer_id = d.customer_id
                JOIN np_item i ON i.item_id = l.item_id JOIN np_sales_doc_line ol ON ol.line_id = l.order_line_id
                WHERE d.company_id = ? AND d.status IN ('Posted', 'Partly invoiced') AND l.quantity - l.invoiced_qty > 0.0005 ORDER BY d.delivery_date, d.delivery_id");
            $st->execute([$cid]);
            $rows = array_map(static fn ($r) => ['date' => $r['delivery_date'], 'gdn' => $r['delivery_no'], 'order' => $r['doc_no'], 'customer' => $r['customer'], 'item' => trim($r['code'] . ' ' . $r['description']),
                'qty' => (float) $r['qty'], 'rate' => (float) $r['rate'], 'value' => round((float) $r['value'], 2), 'days' => (int) floor((time() - strtotime($r['delivery_date'])) / 86400)], $st->fetchAll());
            return ['cols' => [rpt_col('date', 'Delivered', 'date'), rpt_col('gdn', 'Delivery note', 'code'), rpt_col('order', 'Order', 'code'), rpt_col('customer', 'Customer'), rpt_col('item', 'Item'), rpt_col('qty', 'Not invoiced', 'qty'), rpt_col('rate', 'Order price', 'money'), rpt_col('value', 'Value (before tax)', 'money'), rpt_col('days', 'Days waiting', 'int')],
                'rows' => $rows, 'sum' => ['value'], 'chart' => ['customer', 'value'], 'note' => 'Raise these invoices from Delivery Notes so nothing delivered goes unbilled.'];
        case 'sales.quote_conversion':
            $st = $pdo->prepare('SELECT doc_type, status, valid_until, COUNT(*) n, SUM(total) v FROM np_sales_doc WHERE company_id = ? AND doc_date BETWEEN ? AND ? GROUP BY doc_type, status, (valid_until < CURDATE())');
            $st->execute([$cid, $from, $to]);
            $agg = [];
            foreach ($st->fetchAll() as $r) {
                $status = $r['doc_type'] === 'Quotation' && in_array($r['status'], ['Draft', 'Sent'], true) && $r['valid_until'] && $r['valid_until'] < date('Y-m-d') ? 'Expired' : $r['status'];
                $k = $r['doc_type'] . '|' . $status;
                $agg[$k] ??= ['type' => $r['doc_type'] === 'Order' ? 'Sales order' : 'Quotation', 'status' => $status, 'n' => 0, 'value' => 0];
                $agg[$k]['n'] += (int) $r['n'];
                $agg[$k]['value'] += (float) $r['v'];
            }
            $rows = array_values($agg);
            $q = array_filter($rows, static fn ($r) => $r['type'] === 'Quotation');
            $won = array_sum(array_map(static fn ($r) => $r['status'] === 'Accepted' ? $r['n'] : 0, $q));
            $done = array_sum(array_map(static fn ($r) => in_array($r['status'], ['Accepted', 'Declined', 'Expired'], true) ? $r['n'] : 0, $q));
            return ['cols' => [rpt_col('type', 'Document'), rpt_col('status', 'Status'), rpt_col('n', 'Count', 'int'), rpt_col('value', 'Value', 'money')], 'rows' => $rows, 'sum' => ['n', 'value'], 'chart' => ['status', 'value'],
                'note' => $done ? 'Quotation win rate: ' . round($won / $done * 100) . '% (' . $won . ' of ' . $done . ' answered or expired).' : 'No answered quotations in this period.'];

        // ------------------------------------------------------------ purchases
        case 'purchases.purchase_register':
            $rows = array_map(static fn ($b) => ['date' => $b['voucher_date'], 'no' => $b['voucher_no'], '_v' => (int) $b['voucher_id'], 'supplier' => $b['supplier_name'], 'bill' => $b['reference'], 'grn' => $b['grn_no'],
                'net' => (float) $b['subtotal'], 'tax' => (float) $b['tax_amount'], 'total' => (float) $b['total'], 'paid' => $b['paid'], 'outstanding' => $b['outstanding'], 'due' => $b['due_date'], 'status' => $b['status'] === 'Posted' ? ($b['outstanding'] <= 0.004 ? 'Paid' : ($b['paid'] > 0 ? 'Part paid' : 'Unpaid')) : $b['status']],
                proc_bills($pdo, $cid, ['from' => $from, 'to' => $to, 'supplier_id' => $p['supplier'] ?: null]));
            return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('no', 'Bill', 'code'), rpt_col('supplier', 'Supplier'), rpt_col('bill', 'Their no.'), rpt_col('grn', 'GRN', 'code'), rpt_col('net', 'Net', 'money'), rpt_col('tax', 'VAT', 'money'), rpt_col('total', 'Total', 'money'), rpt_col('paid', 'Paid', 'money'), rpt_col('outstanding', 'Unpaid', 'money'), rpt_col('due', 'Due', 'date'), rpt_col('status', 'Status')],
                'rows' => $rows, 'sum' => ['net', 'tax', 'total', 'paid', 'outstanding'], 'chart' => ['date', 'total']];
        case 'purchases.purchases_by_supplier':
            $agg = [];
            foreach (proc_bills($pdo, $cid, ['from' => $from, 'to' => $to, 'posted_only' => true]) as $b) {
                $k = (int) $b['supplier_id'];
                $agg[$k] ??= ['supplier' => $b['supplier_name'], 'n' => 0, 'net' => 0, 'tax' => 0, 'total' => 0, 'outstanding' => 0];
                $agg[$k]['n']++;
                $agg[$k]['net'] += (float) $b['subtotal'];
                $agg[$k]['tax'] += (float) $b['tax_amount'];
                $agg[$k]['total'] += (float) $b['total'];
                $agg[$k]['outstanding'] += $b['outstanding'];
            }
            $rows = array_values($agg);
            usort($rows, static fn ($a, $b) => $b['total'] <=> $a['total']);
            return ['cols' => [rpt_col('supplier', 'Supplier'), rpt_col('n', 'Bills', 'int'), rpt_col('net', 'Net', 'money'), rpt_col('tax', 'VAT', 'money'), rpt_col('total', 'Total', 'money'), rpt_col('outstanding', 'Unpaid', 'money')], 'rows' => $rows, 'sum' => ['n', 'net', 'tax', 'total', 'outstanding'], 'chart' => ['supplier', 'total']];
        case 'purchases.received_by_item':
            $st = $pdo->prepare("SELECT i.code, i.name, u.code uom, SUM(l.quantity) qty, SUM(l.quantity * l.rate) value, COUNT(DISTINCT g.grn_id) n FROM np_grn_line l JOIN np_grn g ON g.grn_id = l.grn_id AND g.status = 'Posted'
                JOIN np_item i ON i.item_id = l.item_id JOIN np_uom u ON u.uom_id = i.uom_id WHERE g.company_id = ? AND g.grn_date BETWEEN ? AND ? GROUP BY l.item_id ORDER BY value DESC");
            $st->execute([$cid, $from, $to]);
            $rows = array_map(static fn ($r) => ['code' => $r['code'], 'item' => $r['name'], 'uom' => $r['uom'], 'n' => (int) $r['n'], 'qty' => (float) $r['qty'], 'value' => round((float) $r['value'], 2), 'avg' => (float) $r['qty'] ? round((float) $r['value'] / (float) $r['qty'], 2) : 0], $st->fetchAll());
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('item', 'Item'), rpt_col('uom', 'Unit'), rpt_col('n', 'Receipts', 'int'), rpt_col('qty', 'Quantity', 'qty'), rpt_col('value', 'Value', 'money'), rpt_col('avg', 'Average cost', 'money')], 'rows' => $rows, 'sum' => ['value'], 'chart' => ['item', 'value']];
        case 'purchases.payables_ageing':
            $rows = array_map(static fn ($a) => ['supplier' => $a['supplier'], 'n' => $a['count'], 'current' => $a['current'], 'd30' => $a['d30'], 'd60' => $a['d60'], 'd90' => $a['d90'], 'd90p' => $a['d90p'], 'total' => $a['total']], array_values(proc_ageing($pdo, $cid, $asAt)));
            return ['cols' => [rpt_col('supplier', 'Supplier'), rpt_col('n', 'Bills', 'int'), rpt_col('current', 'Not due', 'money'), rpt_col('d30', '1-30 days', 'money'), rpt_col('d60', '31-60', 'money'), rpt_col('d90', '61-90', 'money'), rpt_col('d90p', '90+', 'money'), rpt_col('total', 'Total', 'money')],
                'rows' => $rows, 'sum' => ['current', 'd30', 'd60', 'd90', 'd90p', 'total'], 'chart' => ['supplier', 'total']];
        case 'purchases.open_requisitions':
            $st = $pdo->prepare("SELECT r.req_no, r.req_date, r.needed_by, r.department, r.purpose, r.status, r.est_total, COALESCE(s.staffname, r.created_by) who,
                    (SELECT SUM(GREATEST(l.quantity - l.ordered_qty, 0) * l.est_rate) FROM np_requisition_line l WHERE l.req_id = r.req_id) open_value
                FROM np_requisition r LEFT JOIN staff s ON s.staffID = r.created_by WHERE r.company_id = ? AND r.status IN ('Submitted', 'Approved', 'Partly ordered') ORDER BY r.needed_by IS NULL, r.needed_by, r.req_date");
            $st->execute([$cid]);
            $rows = array_map(static fn ($r) => ['no' => $r['req_no'], 'date' => $r['req_date'], 'needed' => $r['needed_by'], 'late' => $r['needed_by'] && $r['needed_by'] < date('Y-m-d') ? 'Late' : '', 'who' => $r['who'], 'dept' => $r['department'], 'purpose' => $r['purpose'],
                'status' => $r['status'] === 'Submitted' ? 'Awaiting approval' : ($r['status'] === 'Approved' ? 'To order' : 'Partly ordered'), 'open' => round((float) $r['open_value'], 2), 'days' => (int) floor((time() - strtotime($r['req_date'])) / 86400)], $st->fetchAll());
            return ['cols' => [rpt_col('no', 'Requisition', 'code'), rpt_col('date', 'Date', 'date'), rpt_col('needed', 'Needed by', 'date'), rpt_col('late', ''), rpt_col('who', 'Requested by'), rpt_col('dept', 'Department'), rpt_col('purpose', 'For'), rpt_col('status', 'Status'), rpt_col('open', 'Est. still to order', 'money'), rpt_col('days', 'Days waiting', 'int')],
                'rows' => $rows, 'sum' => ['open'], 'chart' => ['status', 'open']];
        case 'purchases.open_orders':
            $st = $pdo->prepare("SELECT p.po_no, p.po_date, p.expected_date, s.name supplier, p.status, SUM(l.quantity) ordered, SUM(l.received_qty) received, SUM(GREATEST(l.quantity - l.received_qty, 0) * l.rate) open_value
                FROM np_purchase_order p JOIN np_supplier s ON s.supplier_id = p.supplier_id JOIN np_po_line l ON l.po_id = p.po_id WHERE p.company_id = ? AND p.status IN ('Approved', 'Partly received') GROUP BY p.po_id ORDER BY p.expected_date IS NULL, p.expected_date, p.po_date");
            $st->execute([$cid]);
            $rows = array_map(static fn ($r) => ['no' => $r['po_no'], 'date' => $r['po_date'], 'expected' => $r['expected_date'], 'supplier' => $r['supplier'], 'status' => $r['status'], 'pct' => (float) $r['ordered'] ? round((float) $r['received'] / (float) $r['ordered'] * 100, 1) : 0, 'open' => round((float) $r['open_value'], 2), 'late' => $r['expected_date'] && $r['expected_date'] < date('Y-m-d') ? 'Late' : ''], $st->fetchAll());
            return ['cols' => [rpt_col('no', 'Order', 'code'), rpt_col('date', 'Date', 'date'), rpt_col('expected', 'Expected', 'date'), rpt_col('late', ''), rpt_col('supplier', 'Supplier'), rpt_col('status', 'Status'), rpt_col('pct', 'Received', 'pct'), rpt_col('open', 'Still to receive', 'money')], 'rows' => $rows, 'sum' => ['open'], 'chart' => ['supplier', 'open']];

        // ------------------------------------------------------------ stock
        case 'stock.stock_movement':
            $wh = (int) $p['warehouse'];
            $whSql = $wh ? ' AND m.warehouse_id = ' . $wh : '';
            $st = $pdo->prepare("SELECT i.item_id, i.code, i.name, u.code uom,
                    COALESCE(SUM(CASE WHEN m.move_date < :f1 THEN m.qty END), 0) opening,
                    COALESCE(SUM(CASE WHEN m.move_date BETWEEN :f2 AND :t1 AND m.qty > 0 THEN m.qty END), 0) qin,
                    COALESCE(SUM(CASE WHEN m.move_date BETWEEN :f3 AND :t2 AND m.qty < 0 THEN -m.qty END), 0) qout,
                    COALESCE(SUM(CASE WHEN m.move_date <= :t3 THEN m.qty END), 0) closing,
                    COALESCE(SUM(CASE WHEN m.move_date <= :t4 THEN m.qty * m.rate END), 0) value
                FROM np_item i JOIN np_uom u ON u.uom_id = i.uom_id LEFT JOIN np_stock_move m ON m.item_id = i.item_id$whSql
                WHERE i.company_id = :cid GROUP BY i.item_id HAVING opening <> 0 OR qin <> 0 OR qout <> 0 OR closing <> 0 ORDER BY i.name");
            $st->execute(['f1' => $from, 'f2' => $from, 't1' => $to, 'f3' => $from, 't2' => $to, 't3' => $to, 't4' => $to, 'cid' => $cid]);
            $avg = inv_items($pdo, $cid, false, $to);
            $rows = array_map(static fn ($r) => ['code' => $r['code'], 'item' => $r['name'], 'uom' => $r['uom'], 'opening' => (float) $r['opening'], 'in' => (float) $r['qin'], 'out' => (float) $r['qout'], 'closing' => (float) $r['closing'],
                'value' => round((float) $r['closing'] * (float) ($avg[(int) $r['item_id']]['avg_cost'] ?? 0), 2)], $st->fetchAll());
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('item', 'Item'), rpt_col('uom', 'Unit'), rpt_col('opening', 'Opening', 'qty'), rpt_col('in', 'In', 'qty'), rpt_col('out', 'Out', 'qty'), rpt_col('closing', 'Closing', 'qty'), rpt_col('value', 'Closing value', 'money')], 'rows' => $rows, 'sum' => ['value'], 'chart' => ['item', 'out']];
        case 'stock.stock_by_warehouse':
            $items = inv_items($pdo, $cid, false, $asAt);
            $whs = inv_warehouses($pdo, $cid);
            $rows = [];
            foreach (inv_qty_matrix($pdo, $cid, $asAt) as $itemId => $byWh) {
                foreach ($byWh as $whId => $q) {
                    if (abs($q) < 0.0005 || !isset($items[$itemId])) continue;
                    $rows[] = ['warehouse' => $whs[$whId]['name'] ?? '?', 'code' => $items[$itemId]['code'], 'item' => $items[$itemId]['name'], 'uom' => $items[$itemId]['uom_code'], 'qty' => $q, 'avg' => $items[$itemId]['avg_cost'], 'value' => round($q * $items[$itemId]['avg_cost'], 2)];
                }
            }
            usort($rows, static fn ($a, $b) => [$a['warehouse'], $a['item']] <=> [$b['warehouse'], $b['item']]);
            return ['cols' => [rpt_col('warehouse', 'Warehouse'), rpt_col('code', 'Code', 'code'), rpt_col('item', 'Item'), rpt_col('uom', 'Unit'), rpt_col('qty', 'Quantity', 'qty'), rpt_col('avg', 'Avg cost', 'money'), rpt_col('value', 'Value', 'money')], 'rows' => $rows, 'sum' => ['value'], 'chart' => ['warehouse', 'value'], 'group' => 'warehouse'];
        case 'stock.reorder':
            $rows = [];
            foreach (inv_items($pdo, $cid, true) as $i) {
                if ((float) $i['reorder_level'] <= 0 || $i['qty'] >= (float) $i['reorder_level']) continue;
                $short = (float) $i['reorder_level'] - $i['qty'];
                $rows[] = ['code' => $i['code'], 'item' => $i['name'], 'uom' => $i['uom_code'], 'qty' => $i['qty'], 'level' => (float) $i['reorder_level'], 'short' => $short, 'cost' => (float) $i['purchase_price'], 'value' => round($short * (float) $i['purchase_price'], 2)];
            }
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('item', 'Item'), rpt_col('uom', 'Unit'), rpt_col('qty', 'On hand', 'qty'), rpt_col('level', 'Reorder level', 'qty'), rpt_col('short', 'Short by', 'qty'), rpt_col('cost', 'Last cost', 'money'), rpt_col('value', 'Cost to restock', 'money')], 'rows' => $rows, 'sum' => ['value'], 'chart' => ['item', 'short']];
        case 'stock.slow_moving':
            $days = max(7, min(720, (int) ($p['days'] ?: 90)));
            $st = $pdo->prepare("SELECT item_id, MAX(CASE WHEN qty < 0 THEN move_date END) last_out FROM np_stock_move WHERE company_id = ? GROUP BY item_id");
            $st->execute([$cid]);
            $lastOut = array_column($st->fetchAll(), 'last_out', 'item_id');
            $cut = date('Y-m-d', strtotime('-' . $days . ' days'));
            $rows = [];
            foreach (inv_items($pdo, $cid) as $id => $i) {
                if ($i['qty'] <= 0) continue;
                $lo = $lastOut[$id] ?? null;
                if ($lo && $lo >= $cut) continue;
                $rows[] = ['code' => $i['code'], 'item' => $i['name'], 'qty' => $i['qty'], 'value' => $i['value'], 'last' => $lo, 'idle' => $lo ? (int) floor((time() - strtotime($lo)) / 86400) : null];
            }
            usort($rows, static fn ($a, $b) => $b['value'] <=> $a['value']);
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('item', 'Item'), rpt_col('qty', 'On hand', 'qty'), rpt_col('value', 'Value tied up', 'money'), rpt_col('last', 'Last sold / used', 'date'), rpt_col('idle', 'Days idle', 'int')], 'rows' => $rows, 'sum' => ['value'], 'chart' => ['item', 'value'], 'note' => 'Items with stock and nothing out for ' . $days . ' days or more (or never).'];
        case 'stock.batch_stock':
        case 'stock.expiring':
            $expiring = $key === 'expiring';
            $days = max(1, min(720, (int) ($p['days'] ?: 90)));
            $items = inv_items($pdo, $cid);
            $st = $pdo->prepare('SELECT l.lot_id, l.item_id, l.lot_no, l.expiry_date, w.name AS wh, ROUND(SUM(ml.qty), 3) AS q FROM np_lot l JOIN np_stock_move_lot ml ON ml.lot_id = l.lot_id JOIN np_stock_move m ON m.move_id = ml.move_id JOIN np_warehouse w ON w.warehouse_id = m.warehouse_id
                WHERE l.company_id = ?' . ($p['warehouse'] ? ' AND m.warehouse_id = ' . (int) $p['warehouse'] : '') . ($expiring ? ' AND l.expiry_date IS NOT NULL AND l.expiry_date <= ?' : '') . ' GROUP BY l.lot_id, m.warehouse_id HAVING q > 0.0005 ORDER BY l.expiry_date IS NULL, l.expiry_date, l.lot_no');
            $st->execute($expiring ? [$cid, date('Y-m-d', strtotime('+' . $days . ' days'))] : [$cid]);
            $rows = [];
            foreach ($st->fetchAll() as $r) {
                $i = $items[(int) $r['item_id']] ?? null;
                if (!$i) continue;
                $left = $r['expiry_date'] ? (int) floor((strtotime($r['expiry_date']) - strtotime(date('Y-m-d'))) / 86400) : null;
                $rows[] = ['code' => $i['code'], 'item' => $i['name'], 'kind' => $i['tracking'], 'lot' => $r['lot_no'], 'wh' => $r['wh'], 'qty' => (float) $r['q'], 'uom' => $i['uom_code'], 'exp' => $r['expiry_date'],
                    'left' => $left, 'state' => $left === null ? '' : ($left < 0 ? 'Expired' : ($left <= (int) $i['expiry_warn_days'] ? 'Expiring soon' : '')), 'value' => round((float) $r['q'] * (float) $i['avg_cost'], 2)];
            }
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('item', 'Item'), rpt_col('kind', 'Tracking'), rpt_col('lot', 'Batch / serial', 'code'), rpt_col('wh', 'Warehouse'), rpt_col('qty', 'Quantity', 'qty'), rpt_col('uom', 'Unit'), rpt_col('exp', 'Expires', 'date'), rpt_col('left', 'Days left', 'int'), rpt_col('state', ''), rpt_col('value', 'Value', 'money')],
                'rows' => $rows, 'sum' => ['value'], 'chart' => ['item', 'value'],
                'note' => $expiring ? 'Batches in stock expiring within ' . $days . ' days, and those already expired (write them off with a stock count). Value at weighted average cost.' : 'Only items tracked by batch or serial number. Value at weighted average cost.'];
        case 'stock.item_movements':
            if (!$p['item']) return ['need' => 'Choose an item.'];
            $item = inv_item_in_company($pdo, $cid, (int) $p['item'], false);
            $lg = inv_item_ledger($pdo, $cid, (int) $item['item_id'], $from, $to);
            $rows = [['date' => null, 'doc' => '', 'type' => 'Opening balance', 'wh' => '', 'in' => null, 'out' => null, 'rate' => null, 'balance' => $lg['opening_qty']]];
            foreach ($lg['entries'] as $e) {
                $rows[] = ['date' => $e['move_date'], 'doc' => (string) $e['source_no'], 'type' => $e['source_label'] . ($e['note'] ? ' · ' . $e['note'] : ''), 'wh' => $e['warehouse_name'], 'in' => (float) $e['qty'] > 0 ? (float) $e['qty'] : null, 'out' => (float) $e['qty'] < 0 ? -(float) $e['qty'] : null, 'rate' => (float) $e['rate'], 'balance' => $e['balance']];
            }
            return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('doc', 'Document', 'code'), rpt_col('type', 'Movement'), rpt_col('wh', 'Warehouse'), rpt_col('in', 'In', 'qty'), rpt_col('out', 'Out', 'qty'), rpt_col('rate', 'Cost / unit', 'money'), rpt_col('balance', 'Balance', 'qty')], 'rows' => $rows, 'sum' => ['in', 'out'], 'nosort' => true, 'title' => $item['code'] . ' · ' . $item['name']];

        // ------------------------------------------------------------ tax (v12)
        case 'tax.vat_summary':
            require_once __DIR__ . '/../tax/tax_lib.php';
            $acc = tax_vat_accounts($pdo, $cid);
            $rows = [];
            if ($acc['output'] || $acc['input']) {
                $st = $pdo->prepare("SELECT DATE_FORMAT(v.voucher_date, '%Y-%m') m,
                        SUM(CASE WHEN l.account_id IN (" . implode(',', $acc['output'] ?: [0]) . ") THEN l.credit - l.debit ELSE 0 END) o,
                        SUM(CASE WHEN l.account_id IN (" . implode(',', $acc['input'] ?: [0]) . ") THEN l.debit - l.credit ELSE 0 END) i
                    FROM np_voucher_line l JOIN np_voucher v ON v.voucher_id = l.voucher_id LEFT JOIN np_voucher o ON o.voucher_id = v.reversal_of
                    WHERE l.company_id = ? AND v.status IN ('Posted', 'Reversed') AND v.voucher_type <> 'VatReturn' AND COALESCE(o.voucher_type, '') <> 'VatReturn'
                      AND l.account_id IN (" . implode(',', array_merge($acc['output'], $acc['input'])) . ') AND v.voucher_date BETWEEN ? AND ? GROUP BY m ORDER BY m');
                $st->execute([$cid, $from, $to]);
                foreach ($st->fetchAll() as $r) {
                    $rows[] = ['month' => date('M Y', strtotime($r['m'] . '-01')), 'output' => round((float) $r['o'], 2), 'input' => round((float) $r['i'], 2), 'net' => round((float) $r['o'] - (float) $r['i'], 2)];
                }
            }
            return ['cols' => [rpt_col('month', 'Month'), rpt_col('output', 'Output VAT', 'money'), rpt_col('input', 'Input VAT', 'money'), rpt_col('net', 'Net (payable)', 'money')], 'rows' => $rows, 'sum' => ['output', 'input', 'net'], 'chart' => ['month', 'net'], 'nosort' => true,
                'note' => 'By the date of each document. A negative net is a VAT credit. Filed returns are on VAT Returns.'];
        case 'tax.sales_tax':
            $st = $pdo->prepare("SELECT v.voucher_date, v.voucher_no, v.voucher_type, v.status, v.subtotal, v.discount, v.tax_amount, v.total, c.name, c.tax_id, t.code, t.kind, r.return_no
                FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id LEFT JOIN np_tax_code t ON t.tax_code_id = v.tax_code_id LEFT JOIN np_vat_return r ON r.return_id = v.vat_return_id
                WHERE v.company_id = ? AND v.voucher_type IN ('Sales', 'CreditNote') AND v.voucher_date BETWEEN ? AND ?" . ($p['customer'] ? ' AND v.customer_id = ' . (int) $p['customer'] : '') . ' ORDER BY v.voucher_date, v.voucher_id');
            $st->execute([$cid, $from, $to]);
            $rows = array_map(static function ($r) {
                $sign = $r['voucher_type'] === 'CreditNote' ? -1 : 1;
                $live = $r['status'] === 'Posted';
                return ['date' => $r['voucher_date'], 'no' => $r['voucher_no'], 'customer' => $r['name'], 'tin' => $r['tax_id'] ?: '—', 'code' => $r['code'] ?: ((float) $r['tax_amount'] > 0 ? 'VAT' : '—'),
                    'net' => $live ? $sign * round((float) $r['subtotal'] - (float) $r['discount'], 2) : 0.0, 'vat' => $live ? $sign * (float) $r['tax_amount'] : 0.0, 'total' => $live ? $sign * (float) $r['total'] : 0.0, 'ret' => $r['return_no'] ?: '', 'status' => $live ? '' : $r['status']];
            }, $st->fetchAll());
            return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('no', 'Document', 'code'), rpt_col('customer', 'Customer'), rpt_col('tin', 'TIN'), rpt_col('code', 'Tax code'), rpt_col('net', 'Value', 'money'), rpt_col('vat', 'VAT', 'money'), rpt_col('total', 'Total', 'money'), rpt_col('ret', 'In return', 'code'), rpt_col('status', '')],
                'rows' => $rows, 'sum' => ['net', 'vat', 'total'], 'chart' => ['customer', 'vat'], 'note' => 'Credit notes are negative. Reversed documents are listed at zero.'];
        case 'tax.purchase_tax':
            $st = $pdo->prepare("SELECT v.voucher_date, v.voucher_no, v.reference, v.status, v.subtotal, v.tax_amount, v.total, s.name, s.tax_id, r.return_no
                FROM np_voucher v JOIN np_supplier s ON s.supplier_id = v.supplier_id LEFT JOIN np_vat_return r ON r.return_id = v.vat_return_id
                WHERE v.company_id = ? AND v.voucher_type = 'Purchase' AND v.voucher_date BETWEEN ? AND ?" . ($p['supplier'] ? ' AND v.supplier_id = ' . (int) $p['supplier'] : '') . ' ORDER BY v.voucher_date, v.voucher_id');
            $st->execute([$cid, $from, $to]);
            $rows = array_map(static function ($r) {
                $live = $r['status'] === 'Posted';
                return ['date' => $r['voucher_date'], 'no' => $r['voucher_no'], 'ref' => $r['reference'], 'supplier' => $r['name'], 'tin' => $r['tax_id'] ?: '—', 'net' => $live ? (float) $r['subtotal'] : 0.0, 'vat' => $live ? (float) $r['tax_amount'] : 0.0, 'total' => $live ? (float) $r['total'] : 0.0, 'ret' => $r['return_no'] ?: '', 'status' => $live ? '' : $r['status']];
            }, $st->fetchAll());
            return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('no', 'Bill', 'code'), rpt_col('ref', 'Their invoice'), rpt_col('supplier', 'Supplier'), rpt_col('tin', 'TIN'), rpt_col('net', 'Value', 'money'), rpt_col('vat', 'Input VAT', 'money'), rpt_col('total', 'Total', 'money'), rpt_col('ret', 'In return', 'code'), rpt_col('status', '')],
                'rows' => $rows, 'sum' => ['net', 'vat', 'total'], 'chart' => ['supplier', 'vat']];
        case 'tax.wht_schedule':
            require_once __DIR__ . '/../tax/tax_lib.php';
            $rows = array_map(static fn ($r) => ['date' => $r['voucher_date'], 'no' => $r['voucher_no'], 'supplier' => $r['supplier'], 'tin' => $r['tax_id'] ?: '—', 'nature' => (string) $r['wht_name'], 'office' => (string) ($r['authority'] ?: 'FIRS'),
                'base' => $r['status'] === 'Posted' ? (float) $r['wht_base'] : 0.0, 'rate' => (float) $r['wht_rate'], 'wht' => $r['status'] === 'Posted' ? (float) $r['wht_amount'] : 0.0, 'remit' => $r['status'] !== 'Posted' ? 'Reversed' : ($r['remit_no'] ? $r['remit_no'] . ' ' . acc_date($r['remit_date']) : 'Not yet')],
                tax_wht_deductions($pdo, $cid, ['from' => $from, 'to' => $to, 'supplier_id' => $p['supplier'] ?: null]));
            return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('no', 'Payment', 'code'), rpt_col('supplier', 'Supplier'), rpt_col('tin', 'TIN'), rpt_col('nature', 'Nature'), rpt_col('office', 'Tax office'), rpt_col('base', 'Paid on', 'money'), rpt_col('rate', 'Rate', 'pct'), rpt_col('wht', 'WHT', 'money'), rpt_col('remit', 'Remitted')],
                'rows' => $rows, 'sum' => ['base', 'wht'], 'chart' => ['supplier', 'wht']];
        case 'tax.vat_returns':
            require_once __DIR__ . '/../tax/tax_lib.php';
            $rows = array_map(static fn ($r) => ['no' => $r['return_no'], 'from' => $r['period_from'], 'to' => $r['period_to'], 'sales' => round((float) $r['sales_standard'] + (float) $r['sales_zero'] + (float) $r['sales_exempt'], 2),
                'output' => (float) $r['output_vat'], 'input' => (float) $r['input_vat'], 'net' => $r['status'] === 'Reversed' ? 0.0 : (float) $r['net_vat'], 'paid' => $r['paid'], 'due' => $r['status'] === 'Filed' ? $r['to_pay'] : 0.0, 'status' => $r['status']], tax_vat_returns($pdo, $cid));
            return ['cols' => [rpt_col('no', 'Return', 'code'), rpt_col('from', 'From', 'date'), rpt_col('to', 'To', 'date'), rpt_col('sales', 'Total supplies', 'money'), rpt_col('output', 'Output VAT', 'money'), rpt_col('input', 'Input VAT', 'money'), rpt_col('net', 'Net', 'money'), rpt_col('paid', 'Paid', 'money'), rpt_col('due', 'Still due', 'money'), rpt_col('status', 'Status')],
                'rows' => $rows, 'sum' => ['net', 'paid', 'due'], 'chart' => ['no', 'net']];
        case 'tax.missing_tin':
            $st = $pdo->prepare("SELECT 'Customer' kind, c.code, c.name, COUNT(*) n, SUM(v.total) total FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id
                    WHERE v.company_id = :c1 AND v.voucher_type IN ('Sales', 'CreditNote') AND v.status = 'Posted' AND v.tax_amount > 0 AND v.voucher_date BETWEEN :f1 AND :t1 AND COALESCE(c.tax_id, '') = '' GROUP BY c.customer_id
                UNION ALL SELECT 'Supplier', s.code, s.name, COUNT(*), SUM(v.total) FROM np_voucher v JOIN np_supplier s ON s.supplier_id = v.supplier_id
                    WHERE v.company_id = :c2 AND ((v.voucher_type = 'Purchase' AND v.tax_amount > 0) OR (v.voucher_type = 'Payment' AND v.wht_amount > 0)) AND v.status = 'Posted' AND v.voucher_date BETWEEN :f2 AND :t2 AND COALESCE(s.tax_id, '') = '' GROUP BY s.supplier_id
                ORDER BY 1, 3");
            $st->execute(['c1' => $cid, 'f1' => $from, 't1' => $to, 'c2' => $cid, 'f2' => $from, 't2' => $to]);
            $rows = array_map(static fn ($r) => ['kind' => $r['kind'], 'code' => $r['code'], 'name' => $r['name'], 'n' => (int) $r['n'], 'total' => round((float) $r['total'], 2)], $st->fetchAll());
            return ['cols' => [rpt_col('kind', 'Type'), rpt_col('code', 'Code', 'code'), rpt_col('name', 'Name'), rpt_col('n', 'Documents', 'int'), rpt_col('total', 'Value', 'money')], 'rows' => $rows, 'sum' => ['n', 'total'],
                'note' => 'Add the TIN on the customer or supplier: it is printed on the schedules and on WHT credit notes.'];

        // ------------------------------------------------------------ finance
        case 'finance.profit_loss':
            $tb = acc_trial_balance($pdo, $company, $from, $to);
            $rows = [];
            $inc = 0.0;
            $exp = 0.0;
            foreach (['Income' => 1, 'Expense' => -1] as $nature => $sign) {
                $part = array_filter($tb['rows'], static fn ($r) => $r['nature'] === $nature && (abs($r['credit'] - $r['debit']) > 0.004));
                $groupTotals = [];
                foreach ($part as $r) {
                    $groupTotals[$r['primary']] = ($groupTotals[$r['primary']] ?? 0) + $sign * ($r['credit'] - $r['debit']);
                }
                foreach ($groupTotals as $g => $total) {
                    $rows[] = ['line' => $g, 'section' => $nature === 'Income' ? 'Income' : 'Expenses', 'amount' => round($total, 2), '_b' => 1];
                    foreach ($part as $r) {
                        if ($r['primary'] === $g) $rows[] = ['line' => '    ' . $r['code'] . ' · ' . $r['name'], 'section' => $nature === 'Income' ? 'Income' : 'Expenses', 'amount' => round($sign * ($r['credit'] - $r['debit']), 2)];
                    }
                }
                $t = array_sum($groupTotals);
                if ($nature === 'Income') $inc = $t; else $exp = $t;
                $rows[] = ['line' => 'Total ' . ($nature === 'Income' ? 'income' : 'expenses'), 'section' => $nature === 'Income' ? 'Income' : 'Expenses', 'amount' => round($t, 2), '_b' => 2];
            }
            $net = round($inc - $exp, 2);
            $rows[] = ['line' => $net >= 0 ? 'Net profit' : 'Net loss', 'section' => 'Result', 'amount' => $net, '_b' => 3];
            return ['cols' => [rpt_col('section', 'Section'), rpt_col('line', 'Account'), rpt_col('amount', 'Amount', 'money')], 'rows' => $rows, 'nosort' => true, 'chart' => ['line', 'amount', 'bold'],
                'note' => 'Margin: ' . ($inc > 0 ? round($net / $inc * 100, 1) . '% of income.' : 'no income in this period.') . ' Stock on hand is not deducted from purchases here (periodic books); see Stock Summary for its value.', 'kpi' => [['Income', $inc], ['Expenses', $exp], [$net >= 0 ? 'Net profit' : 'Net loss', $net]]];
        case 'finance.balance_sheet':
            $fy = acc_fy_start_for($company, $asAt);
            $tb = acc_trial_balance($pdo, $company, $fy, $asAt);
            $profit = 0.0;
            $sections = ['Asset' => [], 'Liability' => [], 'Equity' => []];
            foreach ($tb['rows'] as $r) {
                if (in_array($r['nature'], ['Income', 'Expense'], true)) { $profit += -$r['closing']; continue; }
                if (abs($r['closing']) < 0.005) continue;
                $sections[$r['nature']][] = $r;
            }
            foreach ($tb['special'] as $sp) {
                if ($sp['name'] === 'Profit & Loss A/c (earlier years)') $sections['Equity'][] = ['code' => '', 'name' => 'Retained profit (earlier years)', 'primary' => 'Capital Account', 'closing' => $sp['closing']];
                else $sections['Liability'][] = ['code' => '', 'name' => $sp['name'], 'primary' => 'Suspense', 'closing' => $sp['closing']];
            }
            $sections['Equity'][] = ['code' => '', 'name' => 'Profit for this year to date', 'primary' => 'Capital Account', 'closing' => -$profit];
            $rows = [];
            $tot = [];
            foreach (['Asset' => ['Assets', 1], 'Liability' => ['Liabilities', -1], 'Equity' => ['Equity', -1]] as $nat => [$label, $sign]) {
                $byG = [];
                foreach ($sections[$nat] as $r) {
                    $byG[$r['primary']][] = $r;
                }
                $t = 0.0;
                foreach ($byG as $g => $list) {
                    $gt = array_sum(array_map(static fn ($r) => $sign * $r['closing'], $list));
                    $rows[] = ['section' => $label, 'line' => $g, 'amount' => round($gt, 2), '_b' => 1];
                    foreach ($list as $r) {
                        $rows[] = ['section' => $label, 'line' => '    ' . trim($r['code'] . ' · ' . $r['name'], ' ·'), 'amount' => round($sign * $r['closing'], 2)];
                    }
                    $t += $gt;
                }
                $tot[$nat] = round($t, 2);
                $rows[] = ['section' => $label, 'line' => 'Total ' . strtolower($label), 'amount' => $tot[$nat], '_b' => 2];
            }
            $diff = round($tot['Asset'] - $tot['Liability'] - $tot['Equity'], 2);
            $rows[] = ['section' => 'Check', 'line' => 'Liabilities + Equity', 'amount' => round($tot['Liability'] + $tot['Equity'], 2), '_b' => 3];
            return ['cols' => [rpt_col('section', 'Section'), rpt_col('line', 'Account'), rpt_col('amount', 'Amount', 'money')], 'rows' => $rows, 'nosort' => true,
                'note' => abs($diff) < 0.01 ? 'Balanced: assets equal liabilities plus equity.' : 'Out of balance by ' . number_format($diff, 2) . '. Check the trial balance.', 'kpi' => [['Assets', $tot['Asset']], ['Liabilities', $tot['Liability']], ['Equity', $tot['Equity']]]];
        case 'finance.general_ledger':
            if (!$p['account']) return ['need' => 'Choose a ledger.'];
            return rpt_statement($pdo, $cid, (int) $p['account'], $from, $to);
        case 'finance.vat_summary':
            $st = $pdo->prepare("SELECT v.voucher_type, COALESCE(t.name, CONCAT('VAT ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM v.tax_rate)), '%')) code, COUNT(*) n, SUM(v.subtotal - v.discount) base, SUM(v.tax_amount) tax
                FROM np_voucher v LEFT JOIN np_tax_code t ON t.tax_code_id = v.tax_code_id WHERE v.company_id = ? AND v.status = 'Posted' AND v.voucher_type IN ('Sales', 'Purchase') AND v.voucher_date BETWEEN ? AND ? GROUP BY v.voucher_type, code ORDER BY v.voucher_type DESC, code");
            $st->execute([$cid, $from, $to]);
            $rows = [];
            $out = 0.0;
            $in = 0.0;
            foreach ($st->fetchAll() as $r) {
                $rows[] = ['side' => $r['voucher_type'] === 'Sales' ? 'Output VAT (sales)' : 'Input VAT (purchases)', 'code' => $r['code'], 'n' => (int) $r['n'], 'base' => (float) $r['base'], 'tax' => (float) $r['tax']];
                if ($r['voucher_type'] === 'Sales') $out += (float) $r['tax']; else $in += (float) $r['tax'];
            }
            $rows[] = ['side' => 'Net VAT ' . ($out - $in >= 0 ? 'to pay' : 'to reclaim'), 'code' => '', 'n' => null, 'base' => null, 'tax' => round($out - $in, 2), '_b' => 3];
            return ['cols' => [rpt_col('side', 'Side'), rpt_col('code', 'Tax code'), rpt_col('n', 'Documents', 'int'), rpt_col('base', 'Taxable amount', 'money'), rpt_col('tax', 'VAT', 'money')], 'rows' => $rows, 'nosort' => true,
                'kpi' => [['Output VAT', $out], ['Input VAT', $in], [$out - $in >= 0 ? 'To pay' : 'To reclaim', abs($out - $in)]], 'note' => 'From posted invoices and bills in the period. Use it to prepare the VAT return.'];
        case 'finance.cash_bank':
            $st = $pdo->prepare("SELECT a.code, a.name, g.name grp, a.opening_balance, a.opening_type,
                    COALESCE(SUM(CASE WHEN v.voucher_date < :f1 THEN l.debit - l.credit END), 0) before_p,
                    COALESCE(SUM(CASE WHEN v.voucher_date BETWEEN :f2 AND :t1 THEN l.debit END), 0) money_in,
                    COALESCE(SUM(CASE WHEN v.voucher_date BETWEEN :f3 AND :t2 THEN l.credit END), 0) money_out
                FROM np_account a JOIN np_account_group g ON g.group_id = a.group_id LEFT JOIN np_voucher_line l ON l.account_id = a.account_id LEFT JOIN np_voucher v ON v.voucher_id = l.voucher_id AND v.status IN $live
                WHERE a.company_id = :cid AND g.name IN ('Cash-in-Hand', 'Bank Accounts') GROUP BY a.account_id ORDER BY a.code");
            $st->execute(['f1' => $from, 'f2' => $from, 't1' => $to, 'f3' => $from, 't2' => $to, 'cid' => $cid]);
            $rows = array_map(static function ($r) {
                $open = acc_signed_opening($r) + (float) $r['before_p'];
                return ['code' => $r['code'], 'name' => $r['name'], 'group' => $r['grp'], 'opening' => round($open, 2), 'in' => (float) $r['money_in'], 'out' => (float) $r['money_out'], 'closing' => round($open + (float) $r['money_in'] - (float) $r['money_out'], 2)];
            }, $st->fetchAll());
            return ['cols' => [rpt_col('code', 'Code', 'code'), rpt_col('name', 'Ledger'), rpt_col('group', 'Group'), rpt_col('opening', 'Opening', 'money'), rpt_col('in', 'Money in', 'money'), rpt_col('out', 'Money out', 'money'), rpt_col('closing', 'Closing', 'money')], 'rows' => $rows, 'sum' => ['opening', 'in', 'out', 'closing'], 'chart' => ['name', 'closing']];

        // ------------------------------------------------------------ administration
        case 'admin.edit_log':
            if (!$cid) return ['need' => 'Open a company to see its activity.'];
            $sql = 'SELECT l.created_at, l.entity, l.action, l.summary, COALESCE(s.staffname, l.staff_id) who, l.ip_address FROM np_edit_log l LEFT JOIN staff s ON s.staffID = l.staff_id WHERE l.company_id = ? AND DATE(l.created_at) BETWEEN ? AND ?' . ($p['entity'] ? ' AND l.entity = ?' : '') . ' ORDER BY l.log_id DESC LIMIT 2000';
            $st = $pdo->prepare($sql);
            $st->execute($p['entity'] ? [$cid, $from, $to, $p['entity']] : [$cid, $from, $to]);
            $rows = array_map(static fn ($r) => ['when' => $r['created_at'], 'who' => $r['who'], 'entity' => $r['entity'], 'action' => $r['action'], 'summary' => $r['summary'], 'ip' => $r['ip_address']], $st->fetchAll());
            $byWho = [];
            foreach ($rows as $r) { $byWho[$r['who']] = ($byWho[$r['who']] ?? 0) + 1; }
            return ['cols' => [rpt_col('when', 'When'), rpt_col('who', 'Who'), rpt_col('entity', 'What'), rpt_col('action', 'Action', 'code'), rpt_col('summary', 'Details'), rpt_col('ip', 'From')], 'rows' => $rows, 'chartData' => array_map(null, array_keys($byWho), array_values($byWho)), 'note' => count($rows) . ' events. Latest first, at most 2,000.'];
        case 'admin.user_roles':
            $rows = $pdo->query("SELECT s.staffID id, s.staffname name, s.username, s.status, GROUP_CONCAT(r.roleName ORDER BY r.roleName SEPARATOR ', ') roles FROM staff s LEFT JOIN userrole ur ON ur.userID = s.staffID LEFT JOIN role r ON r.roleID = ur.roleID GROUP BY s.staffID ORDER BY s.staffname")->fetchAll();
            return ['cols' => [rpt_col('id', 'Staff ID', 'code'), rpt_col('name', 'Name'), rpt_col('username', 'Username'), rpt_col('roles', 'Roles'), rpt_col('status', 'Status')], 'rows' => array_map(static fn ($r) => array_map(static fn ($v) => $v === null ? '' : $v, $r), $rows)];
        case 'admin.approvals':
            if (!$cid) return ['need' => 'Open a company to see its approvals.'];
            $q = static function (string $sql) use ($pdo, $cid, $from, $to) { $st = $pdo->prepare($sql); $st->execute([$cid, $from, $to]); return $st->fetchAll(); };
            $rows = array_merge(
                $q("SELECT 'Purchase order' kind, p.po_no no, p.decided_at at, p.status, p.total value, COALESCE(c.staffname, p.created_by) maker, COALESCE(d.staffname, p.decided_by) approver, p.self_approved self, 0 auto FROM np_purchase_order p LEFT JOIN staff c ON c.staffID = p.created_by LEFT JOIN staff d ON d.staffID = p.decided_by WHERE p.company_id = ? AND p.decided_at IS NOT NULL AND DATE(p.decided_at) BETWEEN ? AND ?"),
                $q("SELECT 'Sales order' kind, s.doc_no no, s.decided_at at, s.status, s.total value, COALESCE(c.staffname, s.created_by) maker, COALESCE(d.staffname, s.decided_by, 'Automatic') approver, s.self_approved self, s.auto_approved auto FROM np_sales_doc s LEFT JOIN staff c ON c.staffID = s.created_by LEFT JOIN staff d ON d.staffID = s.decided_by WHERE s.company_id = ? AND s.doc_type = 'Order' AND s.decided_at IS NOT NULL AND DATE(s.decided_at) BETWEEN ? AND ?"),
                $q("SELECT 'Stock count' kind, a.adjustment_no no, a.decided_at at, a.status, NULL value, COALESCE(c.staffname, a.created_by) maker, COALESCE(d.staffname, a.decided_by) approver, a.self_approved self, 0 auto FROM np_stock_adjustment a LEFT JOIN staff c ON c.staffID = a.created_by LEFT JOIN staff d ON d.staffID = a.decided_by WHERE a.company_id = ? AND a.decided_at IS NOT NULL AND DATE(a.decided_at) BETWEEN ? AND ?")
            );
            usort($rows, static fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
            $rows = array_map(static fn ($r) => ['at' => $r['at'], 'kind' => $r['kind'], 'no' => $r['no'], 'status' => $r['status'], 'value' => $r['value'] === null ? null : (float) $r['value'], 'maker' => $r['maker'], 'approver' => $r['approver'], 'flag' => (int) $r['self'] ? 'Self-approved' : ((int) $r['auto'] ? 'Automatic' : '')], $rows);
            return ['cols' => [rpt_col('at', 'When'), rpt_col('kind', 'Document'), rpt_col('no', 'Number', 'code'), rpt_col('status', 'Decision'), rpt_col('value', 'Value', 'money'), rpt_col('maker', 'Raised by'), rpt_col('approver', 'Decided by'), rpt_col('flag', 'Flag')], 'rows' => $rows, 'sum' => ['value'],
                'note' => count(array_filter($rows, static fn ($r) => $r['flag'] === 'Self-approved')) . ' self-approval(s) in the period.'];
    }
    return ['need' => 'Unknown report.'];
}

function acc_customer_in_company_rpt(PDO $pdo, int $cid, int $id): array
{
    $st = $pdo->prepare('SELECT * FROM np_customer WHERE customer_id = ? AND company_id = ?');
    $st->execute([$id, $cid]);
    $row = $st->fetch();
    if (!$row) {
        throw new RuntimeException('Customer not found.');
    }
    return $row;
}

/** Ledger statement as report rows (opening, entries with running balance). */
function rpt_statement(PDO $pdo, int $cid, int $accountId, string $from, string $to): array
{
    $s = acc_statement($pdo, $cid, $accountId, $from, $to);
    if (!$s) return ['need' => 'Ledger not found.'];
    $rows = [['date' => null, 'no' => '', 'type' => 'Opening balance', 'against' => '', 'dr' => null, 'cr' => null, 'balance' => $s['opening']]];
    foreach ($s['entries'] as $e) {
        $rows[] = ['date' => $e['voucher_date'], 'no' => $e['voucher_no'], '_v' => (int) $e['voucher_id'], 'type' => $e['voucher_type'], 'against' => trim(($e['against'] ?? '') . ($e['narration'] ? ' · ' . $e['narration'] : ''), ' ·'), 'dr' => (float) $e['debit'] ?: null, 'cr' => (float) $e['credit'] ?: null, 'balance' => $e['balance']];
    }
    return ['cols' => [rpt_col('date', 'Date', 'date'), rpt_col('no', 'Voucher', 'code'), rpt_col('type', 'Type'), rpt_col('against', 'Particulars'), rpt_col('dr', 'Debit', 'money'), rpt_col('cr', 'Credit', 'money'), rpt_col('balance', 'Balance', 'drcr')],
        'rows' => $rows, 'sum' => ['dr', 'cr'], 'nosort' => true, 'title' => $s['account']['code'] . ' · ' . $s['account']['name'], 'note' => 'Closing balance ' . acc_drcr($s['closing']) . '.'];
}

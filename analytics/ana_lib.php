<?php

declare(strict_types=1);

/*
 * NextPrime Reports & Analytics (v13, database/accounting_v13.sql): the numbers behind the Business Dashboard and the
 * Analysis pivot. Everything is read-only and worked out from posted documents: reversed invoices, bills and delivery
 * notes are left out entirely (with their reversals), credit notes reduce sales.
 * Gross margin = net sales less the cost (at weighted average) of the goods that left on invoices or delivery notes,
 * less goods returned; services carry no cost. It is an estimate for management, not the books.
 */

require_once __DIR__ . '/../reports/rpt_lib.php';

/** The comparison period: the same length just before ('prev'), or the same dates a year earlier ('yoy'). */
function ana_compare_period(string $from, string $to, string $mode): array
{
    if ($mode === 'yoy') {
        return [date('Y-m-d', strtotime($from . ' -1 year')), date('Y-m-d', strtotime($to . ' -1 year'))];
    }
    $days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    $pTo = date('Y-m-d', strtotime($from . ' -1 day'));
    // Whole months compare with whole months (1-31 Oct vs 1-30 Sep).
    if (date('d', strtotime($from)) === '01' && $to === date('Y-m-t', strtotime($to))) {
        $months = ((int) date('Y', strtotime($to)) - (int) date('Y', strtotime($from))) * 12 + (int) date('n', strtotime($to)) - (int) date('n', strtotime($from)) + 1;
        return [date('Y-m-01', strtotime($from . ' -' . $months . ' months')), $pTo];
    }
    return [date('Y-m-d', strtotime($from . ' -' . $days . ' days')), $pTo];
}

/** Headline figures for a period. */
function ana_figures(PDO $pdo, array $company, string $from, string $to): array
{
    $cid = (int) $company['company_id'];
    $q = static function (string $sql, array $p) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetch(PDO::FETCH_NUM); };
    [$sales, $nInv, $vat] = $q("SELECT COALESCE(SUM(subtotal - discount), 0), COUNT(*), COALESCE(SUM(tax_amount), 0) FROM np_voucher WHERE company_id = ? AND voucher_type = 'Sales' AND status = 'Posted' AND voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    [$credits] = $q("SELECT COALESCE(SUM(subtotal - discount), 0) FROM np_voucher WHERE company_id = ? AND voucher_type = 'CreditNote' AND status = 'Posted' AND voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    [$receipts] = $q("SELECT COALESCE(SUM(total), 0) FROM np_voucher WHERE company_id = ? AND voucher_type = 'Receipt' AND status = 'Posted' AND voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    [$purch, $nBills] = $q("SELECT COALESCE(SUM(subtotal), 0), COUNT(*) FROM np_voucher WHERE company_id = ? AND voucher_type = 'Purchase' AND status = 'Posted' AND voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    [$paid] = $q("SELECT COALESCE(SUM(total), 0) FROM np_voucher WHERE company_id = ? AND voucher_type = 'Payment' AND status = 'Posted' AND voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    [$cust] = $q("SELECT COUNT(DISTINCT customer_id) FROM np_voucher WHERE company_id = ? AND voucher_type = 'Sales' AND status = 'Posted' AND voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    $cogs = ana_cogs($pdo, $cid, $from, $to);
    $net = round((float) $sales - (float) $credits, 2);
    $pl = ['Income' => 0.0, 'Expenses' => 0.0, 'net' => 0.0];
    try {
        $r = rpt_run($pdo, $company, 'finance', 'profit_loss', ['from' => $from, 'to' => $to, 'as_at' => $to, 'customer' => 0, 'supplier' => 0, 'item' => 0, 'warehouse' => 0, 'account' => 0, 'days' => 90, 'entity' => '']);
        foreach ($r['kpi'] ?? [] as [$label, $value]) {
            if ($label === 'Income' || $label === 'Expenses') $pl[$label] = (float) $value; else $pl['net'] = (float) $value;
        }
    } catch (Throwable $e) {
        // P&L is optional on the dashboard
    }
    return [
        'sales' => $net, 'invoices' => (int) $nInv, 'avg_invoice' => (int) $nInv ? round((float) $sales / (int) $nInv, 2) : 0.0, 'credits' => round((float) $credits, 2), 'vat_charged' => round((float) $vat, 2),
        'receipts' => round((float) $receipts, 2), 'purchases' => round((float) $purch, 2), 'bills' => (int) $nBills, 'payments' => round((float) $paid, 2), 'customers' => (int) $cust,
        'cogs' => $cogs, 'gross' => round($net - $cogs, 2), 'gross_pct' => $net > 0 ? round(($net - $cogs) / $net * 100, 1) : null,
        'income' => round($pl['Income'], 2), 'expenses' => round($pl['Expenses'], 2), 'profit' => round($pl['net'], 2),
    ];
}

/** Cost of goods that left on posted invoices / live delivery notes, less returns on posted credit notes. */
function ana_cogs(PDO $pdo, int $cid, string $from, string $to): float
{
    $st = $pdo->prepare("SELECT COALESCE(SUM(-m.qty * m.rate), 0) FROM np_stock_move m
        LEFT JOIN np_voucher v ON v.voucher_id = m.source_id AND m.source_type IN ('Sale', 'Return')
        LEFT JOIN np_delivery d ON d.delivery_id = m.source_id AND m.source_type = 'Delivery'
        WHERE m.company_id = ? AND m.move_date BETWEEN ? AND ? AND m.source_type IN ('Sale', 'Delivery', 'Return')
          AND ((m.source_type IN ('Sale', 'Return') AND v.status = 'Posted') OR (m.source_type = 'Delivery' AND d.status <> 'Reversed'))");
    $st->execute([$cid, $from, $to]);
    return round((float) $st->fetchColumn(), 2);
}

/** Month keys (Y-m) of the 12 months ending with $to's month. */
function ana_months(string $to, int $n = 12): array
{
    $out = [];
    $base = strtotime(date('Y-m-01', strtotime($to)));
    for ($i = $n - 1; $i >= 0; $i--) {
        $out[] = date('Y-m', strtotime('-' . $i . ' months', $base));
    }
    return $out;
}

/** Month-by-month sales, purchases, money in and out, and the cash + bank balance at each month end. */
function ana_trend(PDO $pdo, array $company, string $to): array
{
    $cid = (int) $company['company_id'];
    $months = ana_months($to);
    $from = $months[0] . '-01';
    $end = date('Y-m-t', strtotime(end($months) . '-01'));
    $rows = array_fill_keys($months, ['sales' => 0.0, 'purchases' => 0.0, 'in' => 0.0, 'out' => 0.0, 'cash' => 0.0, 'margin' => 0.0]);
    $st = $pdo->prepare("SELECT DATE_FORMAT(voucher_date, '%Y-%m') m, voucher_type t, SUM(CASE WHEN voucher_type IN ('Sales', 'CreditNote') THEN subtotal - discount WHEN voucher_type = 'Purchase' THEN subtotal ELSE total END) a
        FROM np_voucher WHERE company_id = ? AND status = 'Posted' AND voucher_date BETWEEN ? AND ? AND voucher_type IN ('Sales', 'CreditNote', 'Purchase', 'Receipt', 'Payment') GROUP BY m, t");
    $st->execute([$cid, $from, $end]);
    foreach ($st->fetchAll() as $r) {
        if (!isset($rows[$r['m']])) continue;
        $a = (float) $r['a'];
        match ($r['t']) {
            'Sales' => $rows[$r['m']]['sales'] += $a,
            'CreditNote' => $rows[$r['m']]['sales'] -= $a,
            'Purchase' => $rows[$r['m']]['purchases'] += $a,
            'Receipt' => $rows[$r['m']]['in'] += $a,
            'Payment' => $rows[$r['m']]['out'] += $a,
        };
    }
    foreach ($months as $m) {
        $rows[$m]['margin'] = round($rows[$m]['sales'] - ana_cogs($pdo, $cid, $m . '-01', date('Y-m-t', strtotime($m . '-01'))), 2);
    }
    // Cash and bank at each month end: opening balances + every line on those ledgers up to then.
    $ids = array_map(static fn ($a) => (int) $a['account_id'], acc_cash_bank_accounts($pdo, $cid));
    if ($ids) {
        $open = $pdo->query('SELECT COALESCE(SUM(CASE WHEN opening_type = \'Dr\' THEN opening_balance ELSE -opening_balance END), 0) FROM np_account WHERE account_id IN (' . implode(',', $ids) . ')')->fetchColumn();
        $st = $pdo->prepare("SELECT DATE_FORMAT(v.voucher_date, '%Y-%m') m, SUM(l.debit - l.credit) d FROM np_voucher_line l JOIN np_voucher v ON v.voucher_id = l.voucher_id
            WHERE l.account_id IN (" . implode(',', $ids) . ") AND v.status IN ('Posted', 'Reversed') AND v.voucher_date <= ? GROUP BY m ORDER BY m");
        $st->execute([$end]);
        $run = (float) $open;
        $byMonth = [];
        foreach ($st->fetchAll() as $r) {
            $byMonth[$r['m']] = (float) $r['d'];
        }
        foreach ($byMonth as $m => $d) {
            if ($m < $months[0]) $run += $d;
        }
        foreach ($months as $m) {
            $run += $byMonth[$m] ?? 0;
            $rows[$m]['cash'] = round($run, 2);
        }
    }
    $out = [];
    foreach ($rows as $m => $r) {
        $out[] = ['month' => $m, 'label' => date('M y', strtotime($m . '-01'))] + array_map(static fn ($v) => round($v, 2), $r);
    }
    return $out;
}

/** Top customers and items, and sales by category, for a period (posted invoices less credit notes). */
function ana_tops(PDO $pdo, int $cid, string $from, string $to): array
{
    $st = $pdo->prepare("SELECT c.customer_id id, c.name, SUM(CASE WHEN v.voucher_type = 'CreditNote' THEN -(v.subtotal - v.discount) ELSE v.subtotal - v.discount END) a, SUM(v.voucher_type = 'Sales') n
        FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id WHERE v.company_id = ? AND v.status = 'Posted' AND v.voucher_type IN ('Sales', 'CreditNote') AND v.voucher_date BETWEEN ? AND ?
        GROUP BY c.customer_id ORDER BY a DESC LIMIT 8");
    $st->execute([$cid, $from, $to]);
    $customers = array_map(static fn ($r) => ['id' => (int) $r['id'], 'label' => $r['name'], 'value' => round((float) $r['a'], 2), 'n' => (int) $r['n']], $st->fetchAll());
    // Line values carry their share of the invoice discount.
    $st = $pdo->prepare("SELECT COALESCE(i.code, ii.description) label, MAX(i.category) category, SUM(ii.quantity * CASE WHEN v.voucher_type = 'CreditNote' THEN -1 ELSE 1 END) q,
            SUM(ii.amount * CASE WHEN v.subtotal > 0 THEN (v.subtotal - v.discount) / v.subtotal ELSE 1 END * CASE WHEN v.voucher_type = 'CreditNote' THEN -1 ELSE 1 END) a, MAX(i.name) name
        FROM np_invoice_item ii JOIN np_voucher v ON v.voucher_id = ii.voucher_id LEFT JOIN np_item i ON i.item_id = ii.stock_item_id
        WHERE v.company_id = ? AND v.status = 'Posted' AND v.voucher_type IN ('Sales', 'CreditNote') AND v.voucher_date BETWEEN ? AND ? GROUP BY COALESCE(CONCAT('i', ii.stock_item_id), ii.description)");
    $st->execute([$cid, $from, $to]);
    $all = $st->fetchAll();
    usort($all, static fn ($a, $b) => (float) $b['a'] <=> (float) $a['a']);
    $items = array_map(static fn ($r) => ['label' => $r['name'] ?: $r['label'], 'value' => round((float) $r['a'], 2), 'qty' => round((float) $r['q'], 3)], array_slice($all, 0, 8));
    $cats = [];
    foreach ($all as $r) {
        $k = $r['category'] ?: ($r['name'] ? 'No category' : 'Services & other');
        $cats[$k] = ($cats[$k] ?? 0) + (float) $r['a'];
    }
    arsort($cats);
    $categories = [];
    foreach ($cats as $k => $v) {
        $categories[] = ['label' => $k, 'value' => round($v, 2)];
    }
    return ['customers' => $customers, 'items' => $items, 'categories' => $categories];
}

/** What needs someone's attention now. Each: [icon, text, count or amount, page, tone]. */
function ana_attention(PDO $pdo, array $company): array
{
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $one = static function (string $sql) use ($pdo, $cid) { $st = $pdo->prepare($sql); $st->execute([$cid]); return $st->fetchColumn(); };
    $out = [];
    $add = static function (bool $show, string $icon, string $text, string $page, string $tone = 'warn') use (&$out) { if ($show) $out[] = ['icon' => $icon, 'text' => $text, 'page' => $page, 'tone' => $tone]; };
    $n = (int) $one("SELECT COUNT(*) FROM np_purchase_order WHERE company_id = ? AND status = 'Submitted'");
    $add($n > 0, 'fa-file-signature', $n . ' purchase order' . ($n === 1 ? '' : 's') . ' waiting for approval', 'procurement/purchase_orders.php');
    $n = (int) $one("SELECT COUNT(*) FROM np_sales_doc WHERE company_id = ? AND doc_type = 'Order' AND status = 'Submitted'");
    $add($n > 0, 'fa-clipboard-list', $n . ' sales order' . ($n === 1 ? '' : 's') . ' waiting for approval', 'sales/sales_orders.php');
    $n = (int) $one("SELECT COUNT(*) FROM np_requisition WHERE company_id = ? AND status = 'Submitted'");
    $add($n > 0, 'fa-clipboard-question', $n . ' requisition' . ($n === 1 ? '' : 's') . ' waiting for approval', 'procurement/requisitions.php');
    $n = (int) $one("SELECT COUNT(*) FROM np_stock_adjustment WHERE company_id = ? AND status = 'Pending'");
    $add($n > 0, 'fa-clipboard-check', $n . ' stock count' . ($n === 1 ? '' : 's') . ' waiting for approval', 'inventory/stock_adjustments.php');
    $over = 0.0;
    $nOver = 0;
    foreach (acc_invoices($pdo, $cid, ['posted_only' => true, 'open_only' => true]) as $i) {
        if (($i['due_date'] ?: $i['voucher_date']) < date('Y-m-d')) { $over += $i['outstanding']; $nOver++; }
    }
    $add($nOver > 0, 'fa-hourglass-end', $nOver . ' overdue invoice' . ($nOver === 1 ? '' : 's') . ': ' . acc_money($over, $sym) . ' to collect', 'accounting/receipts.php', 'bad');
    $billsDue = 0.0;
    foreach (proc_bills($pdo, $cid, ['posted_only' => true, 'open_only' => true]) as $b) {
        if (($b['due_date'] ?: $b['voucher_date']) <= date('Y-m-d', strtotime('+7 days'))) $billsDue += $b['outstanding'];
    }
    $add($billsDue > 0.004, 'fa-money-bill-transfer', acc_money($billsDue, $sym) . ' of supplier bills due within 7 days', 'procurement/supplier_payments.php');
    $low = count(array_filter(inv_items($pdo, $cid, true), static fn ($i) => $i['below_reorder']));
    $add($low > 0, 'fa-cart-plus', $low . ' item' . ($low === 1 ? '' : 's') . ' below reorder level', 'inventory/stock_summary.php');
    $exp = (int) $one("SELECT COUNT(*) FROM (SELECT l.lot_id FROM np_lot l JOIN np_stock_move_lot ml ON ml.lot_id = l.lot_id WHERE l.company_id = ? AND l.expiry_date < CURDATE() GROUP BY l.lot_id HAVING SUM(ml.qty) > 0.0005) x");
    $add($exp > 0, 'fa-skull-crossbones', $exp . ' expired batch' . ($exp === 1 ? '' : 'es') . ' still in stock', 'inventory/lots.php', 'bad');
    $vatDue = (float) $one("SELECT COALESCE(SUM(r.net_vat - COALESCE((SELECT SUM(p.total) FROM np_voucher p WHERE p.vat_return_id = r.return_id AND p.voucher_type = 'TaxPayment' AND p.status = 'Posted'), 0)), 0) FROM np_vat_return r WHERE r.company_id = ? AND r.status = 'Filed'");
    $add($vatDue > 0.004, 'fa-file-contract', 'VAT filed but not paid: ' . acc_money($vatDue, $sym), 'tax/vat_returns.php', 'bad');
    $lastReturn = $one("SELECT MAX(period_to) FROM np_vat_return WHERE company_id = ? AND status <> 'Reversed'") ?: null;
    $lastMonthEnd = date('Y-m-t', strtotime('first day of last month'));
    $add((!$lastReturn || $lastReturn < $lastMonthEnd) && (float) $one("SELECT COALESCE(SUM(tax_amount), 0) FROM np_voucher WHERE company_id = ? AND voucher_type IN ('Sales', 'Purchase') AND status = 'Posted'") > 0,
        'fa-calendar-xmark', 'VAT return for ' . date('F Y', strtotime($lastMonthEnd)) . ' not filed yet (due ' . acc_date(date('Y-m-21')) . ')', 'tax/vat_returns.php');
    $wht = (float) $one("SELECT COALESCE(SUM(wht_amount), 0) FROM np_voucher WHERE company_id = ? AND voucher_type = 'Payment' AND status = 'Posted' AND wht_amount > 0 AND wht_remit_voucher_id IS NULL");
    $add($wht > 0.004, 'fa-hand-holding-hand', acc_money($wht, $sym) . ' withholding tax not yet remitted', 'tax/withholding.php');
    return $out;
}

/** Ageing totals (receivables or payables): current, 1-30, 31-60, 61-90, 90+. */
function ana_ageing_totals(array $ageing): array
{
    $t = ['current' => 0.0, 'd30' => 0.0, 'd60' => 0.0, 'd90' => 0.0, 'd90p' => 0.0, 'total' => 0.0];
    foreach ($ageing as $row) {
        foreach ($t as $k => $_) {
            $t[$k] += (float) $row[$k];
        }
    }
    return array_map(static fn ($v) => round($v, 2), $t);
}

/**
 * Lines for the Analysis pivot. Sales: invoice and credit note lines (credit notes negative) with customer, item,
 * category, warehouse, staff and month, value net of the invoice discount share, and cost of stock lines.
 * Purchases: supplier bill lines with supplier, ledger and month.
 */
function ana_dataset(PDO $pdo, int $cid, string $source, string $from, string $to): array
{
    if ($source === 'purchases') {
        $st = $pdo->prepare("SELECT v.voucher_id, v.voucher_no, v.voucher_date, s.name AS party, s.state, ii.description, a.name AS ledger, ii.quantity, ii.amount, COALESCE(st.staffname, v.created_by) AS staff
            FROM np_invoice_item ii JOIN np_voucher v ON v.voucher_id = ii.voucher_id JOIN np_supplier s ON s.supplier_id = v.supplier_id
            LEFT JOIN np_voucher_line vl ON vl.voucher_id = v.voucher_id AND vl.sort_order = ii.sort_order AND vl.debit > 0 LEFT JOIN np_account a ON a.account_id = vl.account_id
            LEFT JOIN staff st ON st.staffID = v.created_by
            WHERE v.company_id = ? AND v.voucher_type = 'Purchase' AND v.status = 'Posted' AND v.voucher_date BETWEEN ? AND ? ORDER BY v.voucher_date, v.voucher_id, ii.sort_order LIMIT 20000");
        $st->execute([$cid, $from, $to]);
        return array_map(static fn ($r) => ['v' => (int) $r['voucher_id'], 'no' => $r['voucher_no'], 'd' => $r['voucher_date'], 'party' => $r['party'], 'state' => $r['state'] ?: '—', 'item' => $r['description'],
            'cat' => $r['ledger'] ?: '—', 'staff' => (string) $r['staff'], 'q' => (float) $r['quantity'], 'val' => round((float) $r['amount'], 2), 'cost' => 0.0], $st->fetchAll());
    }
    $st = $pdo->prepare("SELECT v.voucher_id, v.voucher_type, v.voucher_no, v.voucher_date, v.subtotal, v.discount, v.delivery_id, c.name AS party, c.state, ii.item_id AS line_id, ii.stock_item_id, ii.description, ii.quantity, ii.amount,
            i.code, i.name AS item_name, i.category, w.name AS warehouse, COALESCE(st.staffname, v.created_by) AS staff
        FROM np_invoice_item ii JOIN np_voucher v ON v.voucher_id = ii.voucher_id JOIN np_customer c ON c.customer_id = v.customer_id
        LEFT JOIN np_item i ON i.item_id = ii.stock_item_id LEFT JOIN np_warehouse w ON w.warehouse_id = ii.warehouse_id LEFT JOIN staff st ON st.staffID = v.created_by
        WHERE v.company_id = ? AND v.voucher_type IN ('Sales', 'CreditNote') AND v.status = 'Posted' AND v.voucher_date BETWEEN ? AND ? ORDER BY v.voucher_date, v.voucher_id, ii.sort_order LIMIT 20000");
    $st->execute([$cid, $from, $to]);
    $lines = $st->fetchAll();
    // Cost per unit of each stock item on each document, from the stock moves it caused.
    $cost = [];
    $vIds = array_values(array_unique(array_map(static fn ($r) => (int) $r['voucher_id'], array_filter($lines, static fn ($r) => $r['stock_item_id']))));
    $dIds = array_values(array_unique(array_filter(array_map(static fn ($r) => (int) $r['delivery_id'], $lines))));
    foreach ([[['Sale', 'Return'], $vIds], [['Delivery'], $dIds]] as [$types, $ids]) {
        foreach (array_chunk($ids, 500) as $chunk) {
            $c = $pdo->query("SELECT source_type, source_id, item_id, SUM(ABS(qty) * rate) / NULLIF(SUM(ABS(qty)), 0) r FROM np_stock_move
                WHERE source_type IN ('" . implode("','", $types) . "') AND source_id IN (" . implode(',', $chunk) . ') GROUP BY source_type, source_id, item_id');
            foreach ($c->fetchAll() as $r) {
                $cost[$r['source_type'] . '|' . $r['source_id'] . '|' . $r['item_id']] = (float) $r['r'];
            }
        }
    }
    $out = [];
    foreach ($lines as $r) {
        $cn = $r['voucher_type'] === 'CreditNote';
        $share = (float) $r['subtotal'] > 0 ? ((float) $r['subtotal'] - (float) $r['discount']) / (float) $r['subtotal'] : 1;
        $sign = $cn ? -1 : 1;
        $unit = 0.0;
        if ($r['stock_item_id']) {
            $unit = $cost[($cn ? 'Return' : 'Sale') . '|' . $r['voucher_id'] . '|' . $r['stock_item_id']] ?? ($r['delivery_id'] ? ($cost['Delivery|' . $r['delivery_id'] . '|' . $r['stock_item_id']] ?? 0.0) : 0.0);
        }
        $out[] = ['v' => (int) $r['voucher_id'], 'no' => $r['voucher_no'], 'd' => $r['voucher_date'], 'party' => $r['party'], 'state' => $r['state'] ?: '—',
            'item' => $r['stock_item_id'] ? $r['code'] . ' · ' . $r['item_name'] : $r['description'], 'cat' => $r['stock_item_id'] ? ($r['category'] ?: 'No category') : 'Services & other',
            'wh' => $r['warehouse'] ?: '—', 'staff' => (string) $r['staff'], 'q' => $sign * (float) $r['quantity'], 'val' => round($sign * (float) $r['amount'] * $share, 2), 'cost' => round($sign * $unit * (float) $r['quantity'], 2)];
    }
    return $out;
}

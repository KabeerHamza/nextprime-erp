<?php

declare(strict_types=1);

/*
 * NextPrime Smart Insights (v14): automatic checks over a period that point at risks, mistakes and opportunities, in
 * plain words, each with the documents behind it and where to act. Rule based, so every finding can be explained.
 * Optional AI summary: when the OpenAI key is set in System Settings (AI configuration), the findings (not the books)
 * are sent to OpenAI for a short prioritised summary. Nothing is sent unless the user presses the button.
 *
 * A finding: ['id', 'level' (high|medium|low|good), 'area', 'title', 'detail', 'amount', 'docs' => [[no, voucher_id|null, text]], 'page', 'action'].
 */

require_once __DIR__ . '/ctl_lib.php';
require_once __DIR__ . '/../administration/settings/settings_functions.php';

function ins_run(PDO $pdo, array $company, string $from, string $to): array
{
    $cid = (int) $company['company_id'];
    $sym = (string) $company['currency_symbol'];
    $m = static fn ($v) => acc_money((float) $v, $sym);
    $q = static function (string $sql, array $p) use ($pdo) { $st = $pdo->prepare($sql); $st->execute($p); return $st->fetchAll(); };
    $out = [];
    $add = static function (array $f) use (&$out) { $out[] = $f + ['amount' => null, 'docs' => [], 'page' => null, 'action' => null]; };

    // 1. The same supplier bill entered twice.
    $rows = $q("SELECT a.voucher_id a_id, a.voucher_no a_no, b.voucher_id b_id, b.voucher_no b_no, a.total, s.name, a.voucher_date ad, b.voucher_date bd FROM np_voucher a JOIN np_voucher b ON b.supplier_id = a.supplier_id AND b.voucher_id > a.voucher_id AND ABS(b.total - a.total) < 0.01 AND ABS(DATEDIFF(b.voucher_date, a.voucher_date)) <= 7
        JOIN np_supplier s ON s.supplier_id = a.supplier_id WHERE a.company_id = ? AND a.voucher_type = 'Purchase' AND b.voucher_type = 'Purchase' AND a.status = 'Posted' AND b.status = 'Posted' AND b.voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    foreach ($rows as $r) {
        $add(['id' => 'dupbill:' . $r['a_id'] . ':' . $r['b_id'], 'level' => 'high', 'area' => 'Payables', 'title' => 'Possible duplicate bill from ' . $r['name'],
            'detail' => $r['a_no'] . ' and ' . $r['b_no'] . ' are both for ' . $m($r['total']) . ', ' . abs((int) ((strtotime($r['bd']) - strtotime($r['ad'])) / 86400)) . ' day(s) apart. Check the supplier did not bill twice before paying.',
            'amount' => (float) $r['total'], 'docs' => [[$r['a_no'], (int) $r['a_id'], ''], [$r['b_no'], (int) $r['b_id'], '']], 'page' => 'procurement/purchase_invoices.php', 'action' => 'Open purchase invoices']);
    }
    // 2. The same sale invoiced twice on one day.
    $rows = $q("SELECT a.voucher_id a_id, a.voucher_no a_no, b.voucher_id b_id, b.voucher_no b_no, a.total, c.name FROM np_voucher a JOIN np_voucher b ON b.customer_id = a.customer_id AND b.voucher_id > a.voucher_id AND ABS(b.total - a.total) < 0.01 AND b.voucher_date = a.voucher_date
        JOIN np_customer c ON c.customer_id = a.customer_id WHERE a.company_id = ? AND a.voucher_type = 'Sales' AND b.voucher_type = 'Sales' AND a.status = 'Posted' AND b.status = 'Posted' AND a.voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    foreach ($rows as $r) {
        $add(['id' => 'dupinv:' . $r['a_id'] . ':' . $r['b_id'], 'level' => 'medium', 'area' => 'Sales', 'title' => 'Two identical invoices to ' . $r['name'] . ' on one day',
            'detail' => $r['a_no'] . ' and ' . $r['b_no'] . ' are both ' . $m($r['total']) . '. Fine if the customer really bought twice; otherwise reverse one.', 'amount' => (float) $r['total'],
            'docs' => [[$r['a_no'], (int) $r['a_id'], ''], [$r['b_no'], (int) $r['b_id'], '']], 'page' => 'accounting/sales_invoice.php', 'action' => 'Open sales invoices']);
    }
    // 3. Goods sold below what they cost.
    $loss = [];
    foreach (ana_dataset($pdo, $cid, 'sales', $from, $to) as $l) {
        if ($l['cost'] > 0 && $l['val'] > 0 && $l['val'] < $l['cost'] - 0.5) $loss[] = $l;
    }
    if ($loss) {
        $sum = array_sum(array_map(static fn ($l) => $l['cost'] - $l['val'], $loss));
        $add(['id' => 'belowcost', 'level' => 'high', 'area' => 'Sales', 'title' => count($loss) . ' sale line' . (count($loss) === 1 ? '' : 's') . ' below cost',
            'detail' => 'These were sold for less than they cost (after discount), losing ' . $m($sum) . '. Check the prices, the price lists and any discounts.', 'amount' => round($sum, 2),
            'docs' => array_map(static fn ($l) => [$l['no'], $l['v'], $l['item'] . ': sold ' . acc_money($l['val'], '') . ', cost ' . acc_money($l['cost'], '')], array_slice($loss, 0, 12)), 'page' => 'inventory/items.php', 'action' => 'Check item prices']);
    }
    // 4. Unusually large invoices (more than 3 standard deviations above the period's average).
    $inv = $q("SELECT voucher_id, voucher_no, total, c.name FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id WHERE v.company_id = ? AND v.voucher_type = 'Sales' AND v.status = 'Posted' AND v.voucher_date BETWEEN ? AND ?", [$cid, $from, $to]);
    if (count($inv) >= 8) {
        $vals = array_map(static fn ($r) => (float) $r['total'], $inv);
        $mean = array_sum($vals) / count($vals);
        $sd = sqrt(array_sum(array_map(static fn ($v) => ($v - $mean) ** 2, $vals)) / count($vals));
        $big = $sd > 0 ? array_filter($inv, static fn ($r) => ((float) $r['total'] - $mean) / $sd > 3) : [];
        if ($big) {
            $add(['id' => 'bigsale', 'level' => 'low', 'area' => 'Sales', 'title' => count($big) . ' unusually large invoice' . (count($big) === 1 ? '' : 's'),
                'detail' => 'Far above the usual invoice of about ' . $m($mean) . '. Good news if real; worth a second look for a mistyped quantity or price.',
                'docs' => array_map(static fn ($r) => [$r['voucher_no'], (int) $r['voucher_id'], $r['name'] . ' · ' . acc_money($r['total'], '')], array_values($big))]);
        }
    }
    // 5. Customers over their credit limit.
    $accounts = acc_accounts($pdo, $cid);
    $over = [];
    foreach ($q("SELECT customer_id, name, account_id, credit_limit FROM np_customer WHERE company_id = ? AND credit_limit > 0", [$cid]) as $c) {
        $bal = (float) ($accounts[(int) $c['account_id']]['balance'] ?? 0);
        if ($bal > (float) $c['credit_limit'] + 0.004) $over[] = [$c['name'], null, 'owes ' . acc_money($bal, '') . ', limit ' . acc_money($c['credit_limit'], '')];
    }
    if ($over) $add(['id' => 'overlimit', 'level' => 'medium', 'area' => 'Receivables', 'title' => count($over) . ' customer' . (count($over) === 1 ? ' is' : 's are') . ' over the credit limit', 'detail' => 'Collect before selling more on credit, or raise the limit deliberately.', 'docs' => $over, 'page' => 'accounting/customers.php', 'action' => 'Open customers']);
    // 6. One customer holds most of what is overdue.
    $age = acc_ageing($pdo, $cid, min($to, date('Y-m-d')));
    $overdueTotal = array_sum(array_map(static fn ($a) => $a['total'] - $a['current'], $age));
    foreach ($age as $a) {
        $od = $a['total'] - $a['current'];
        if ($overdueTotal > 0 && $od / $overdueTotal >= 0.4 && $od > 0) {
            $add(['id' => 'concentration', 'level' => 'medium', 'area' => 'Receivables', 'title' => $a['customer'] . ' holds ' . round($od / $overdueTotal * 100) . '% of overdue money',
                'detail' => $m($od) . ' of ' . $m($overdueTotal) . ' overdue is from one customer. A call or a statement now protects your cash.', 'amount' => round($od, 2), 'page' => 'accounting/receipts.php', 'action' => 'Record a receipt']);
            break;
        }
    }
    // 7. Cash or bank ledgers in credit (more paid out than there was).
    $neg = [];
    foreach (acc_cash_bank_accounts($pdo, $cid) as $a) {
        $b = (float) ($accounts[(int) $a['account_id']]['balance'] ?? 0);
        if ($b < -0.004) $neg[] = [$a['name'], null, acc_money($b, '')];
    }
    if ($neg) $add(['id' => 'negcash', 'level' => 'high', 'area' => 'Cash', 'title' => 'Cash or bank below zero', 'detail' => 'A cash box cannot hold less than nothing; usually a receipt is missing or a payment went to the wrong ledger. (A bank overdraft is fine if you have one.)', 'docs' => $neg, 'page' => 'banking/bank_reconciliation.php', 'action' => 'Reconcile the bank']);
    // 8. Journals entered long after their date, or on a weekend.
    $late = $q("SELECT voucher_id, voucher_no, voucher_date, created_at, total, DAYOFWEEK(created_at) dow FROM np_voucher WHERE company_id = ? AND voucher_type = 'Journal' AND status = 'Posted' AND voucher_date BETWEEN ? AND ? AND (DATEDIFF(created_at, voucher_date) > 30 OR DAYOFWEEK(created_at) IN (1, 7))", [$cid, $from, $to]);
    if ($late) $add(['id' => 'latejv', 'level' => 'low', 'area' => 'Books', 'title' => count($late) . ' journal' . (count($late) === 1 ? '' : 's') . ' back-dated or posted at the weekend',
        'detail' => 'Not wrong in itself, but back-dated and weekend journals are where mistakes and manipulation hide. Each one should have a clear narration.',
        'docs' => array_map(static fn ($r) => [$r['voucher_no'], (int) $r['voucher_id'], 'dated ' . acc_date($r['voucher_date']) . ', entered ' . acc_date(substr($r['created_at'], 0, 10)) . ' · ' . acc_money($r['total'], '')], array_slice($late, 0, 12)), 'page' => 'accounting/journal.php', 'action' => 'Open journals']);
    // 9. Bank details changed, then paid.
    $chg = $q("SELECT l.entity_id supplier_id, s.name, MAX(l.created_at) changed_at FROM np_edit_log l JOIN np_supplier s ON s.supplier_id = l.entity_id WHERE l.company_id = ? AND l.entity = 'supplier' AND l.summary LIKE '%bank details changed%' AND l.created_at >= ? GROUP BY l.entity_id", [$cid, date('Y-m-d', strtotime($to . ' -60 days'))]);
    foreach ($chg as $c) {
        $paid = $q("SELECT voucher_id, voucher_no, total FROM np_voucher WHERE company_id = ? AND voucher_type = 'Payment' AND status = 'Posted' AND supplier_id = ? AND created_at >= ?", [$cid, $c['supplier_id'], $c['changed_at']]);
        if ($paid) $add(['id' => 'bankchg:' . $c['supplier_id'], 'level' => 'high', 'area' => 'Fraud risk', 'title' => $c['name'] . ' was paid soon after their bank details changed',
            'detail' => 'Changed on ' . acc_date(substr($c['changed_at'], 0, 10)) . '. Fake "new account" letters are a common fraud: confirm the change by phone with someone you know at the supplier.',
            'amount' => round(array_sum(array_column($paid, 'total')), 2), 'docs' => array_map(static fn ($p) => [$p['voucher_no'], (int) $p['voucher_id'], acc_money($p['total'], '')], $paid), 'page' => 'procurement/suppliers.php', 'action' => 'Open suppliers']);
    }
    // 10. Self-approvals.
    $self = (int) $q("SELECT (SELECT COUNT(*) FROM np_purchase_order WHERE company_id = ? AND self_approved = 1 AND decided_at BETWEEN ? AND ?) + (SELECT COUNT(*) FROM np_sales_doc WHERE company_id = ? AND self_approved = 1 AND decided_at BETWEEN ? AND ?)
        + (SELECT COUNT(*) FROM np_stock_adjustment WHERE company_id = ? AND self_approved = 1 AND decided_at BETWEEN ? AND ?) + (SELECT COUNT(*) FROM np_requisition WHERE company_id = ? AND self_approved = 1 AND decided_at BETWEEN ? AND ?) n",
        [$cid, $from, $to . ' 23:59:59', $cid, $from, $to . ' 23:59:59', $cid, $from, $to . ' 23:59:59', $cid, $from, $to . ' 23:59:59'])[0]['n'];
    if ($self) $add(['id' => 'self', 'level' => 'low', 'area' => 'Controls', 'title' => $self . ' document' . ($self === 1 ? ' was' : 's were') . ' approved by the person who raised ' . ($self === 1 ? 'it' : 'them'), 'detail' => 'Allowed by the company setting, but each one skipped a second pair of eyes. Review them in Control Reports › Approvals.', 'page' => 'reports/admin.php', 'action' => 'Open control reports']);
    // 11. Many reversals.
    $rv = $q("SELECT SUM(status = 'Reversed') r, COUNT(*) n FROM np_voucher WHERE company_id = ? AND voucher_type IN ('Sales', 'Purchase', 'Receipt', 'Payment') AND voucher_date BETWEEN ? AND ?", [$cid, $from, $to])[0];
    if ((int) $rv['n'] >= 10 && (int) $rv['r'] / (int) $rv['n'] > 0.1) $add(['id' => 'reversals', 'level' => 'medium', 'area' => 'Books', 'title' => round((int) $rv['r'] / (int) $rv['n'] * 100) . '% of documents were reversed', 'detail' => (int) $rv['r'] . ' of ' . (int) $rv['n'] . ' invoices, bills and payments were reversed. That many corrections usually means a training need or a process problem.', 'page' => 'accounting/journal.php', 'action' => 'Open the day book']);
    // 12. Sales trend this month vs the 3 before, and margin.
    $mon = date('Y-m-01', strtotime($to));
    $cur = ana_figures($pdo, $company, $mon, $to);
    $days = (int) date('j', strtotime($to)) / (int) date('t', strtotime($to));
    $prev = [];
    for ($i = 1; $i <= 3; $i++) {
        $s = date('Y-m-01', strtotime($mon . ' -' . $i . ' months'));
        $prev[] = ana_figures($pdo, $company, $s, date('Y-m-t', strtotime($s)));
    }
    $avg = array_sum(array_column($prev, 'sales')) / 3;
    if ($avg > 0 && $days > 0.3) {
        $pace = $cur['sales'] / $days;
        $chg2 = ($pace - $avg) / $avg * 100;
        if ($chg2 <= -25) $add(['id' => 'salesdrop', 'level' => 'medium', 'area' => 'Sales', 'title' => 'Sales are running ' . round(-$chg2) . '% below the last three months', 'detail' => 'At this pace ' . date('F', strtotime($to)) . ' ends near ' . $m($pace) . ' against an average of ' . $m($avg) . '. Look at which customers have gone quiet in the Analysis.', 'page' => 'analytics/analysis.php', 'action' => 'Open analysis']);
        if ($chg2 >= 25) $add(['id' => 'salesup', 'level' => 'good', 'area' => 'Sales', 'title' => 'Sales are running ' . round($chg2) . '% above the last three months', 'detail' => 'On pace for about ' . $m($pace) . ' this month. Check stock will keep up with demand.', 'page' => 'inventory/stock_summary.php', 'action' => 'Check stock']);
    }
    $prevM = $prev[0];
    if ($cur['gross_pct'] !== null && $prevM['gross_pct'] !== null && $cur['sales'] > 0 && $prevM['gross_pct'] - $cur['gross_pct'] >= 8) {
        $add(['id' => 'margin', 'level' => 'medium', 'area' => 'Profit', 'title' => 'Gross margin fell from ' . $prevM['gross_pct'] . '% to ' . $cur['gross_pct'] . '%', 'detail' => 'Costs rose or prices and discounts slipped. Items by margin in the Analysis shows where.', 'page' => 'analytics/analysis.php', 'action' => 'Open analysis']);
    }
    // 13. Stock: negative, and slow-moving value.
    $items = inv_items($pdo, $cid);
    $negS = array_filter($items, static fn ($i) => $i['qty'] < -0.0005);
    if ($negS) $add(['id' => 'negstock', 'level' => 'high', 'area' => 'Stock', 'title' => count($negS) . ' item' . (count($negS) === 1 ? ' has' : 's have') . ' negative stock', 'detail' => 'More was sold than was received, so a goods receipt is missing or a sale used the wrong item. Count them.', 'docs' => array_map(static fn ($i) => [$i['code'] . ' · ' . $i['name'], null, inv_qty($i['qty']) . ' ' . $i['uom_code']], array_values($negS)), 'page' => 'inventory/stock_adjustments.php', 'action' => 'Record a count']);
    $last = array_column($q("SELECT item_id, MAX(move_date) d FROM np_stock_move WHERE company_id = ? AND qty < 0 GROUP BY item_id", [$cid]), 'd', 'item_id');
    $slow = array_filter($items, static fn ($i) => $i['qty'] > 0 && $i['value'] > 0 && (($last[$i['item_id']] ?? '0000') < date('Y-m-d', strtotime($to . ' -90 days'))));
    if ($slow) {
        $v = array_sum(array_column($slow, 'value'));
        usort($slow, static fn ($a, $b) => $b['value'] <=> $a['value']);
        $add(['id' => 'slow', 'level' => 'low', 'area' => 'Stock', 'title' => $m($v) . ' is tied up in stock that has not moved for 90 days', 'detail' => count($slow) . ' item' . (count($slow) === 1 ? '' : 's') . '. A promotion, a return to the supplier or a write-down frees the cash and the space.', 'amount' => round($v, 2),
            'docs' => array_map(static fn ($i) => [$i['code'] . ' · ' . $i['name'], null, inv_qty($i['qty']) . ' ' . $i['uom_code'] . ' · ' . acc_money($i['value'], '')], array_slice($slow, 0, 10)), 'page' => 'reports/stock.php', 'action' => 'Slow-moving stock report']);
    }
    // 14. Tax: VAT documents without the other side's TIN.
    $noTin = (int) $q("SELECT COUNT(*) n FROM np_voucher v LEFT JOIN np_customer c ON c.customer_id = v.customer_id LEFT JOIN np_supplier s ON s.supplier_id = v.supplier_id WHERE v.company_id = ? AND v.status = 'Posted' AND v.tax_amount > 0 AND v.voucher_date BETWEEN ? AND ? AND COALESCE(c.tax_id, s.tax_id, '') = ''", [$cid, $from, $to])[0]['n'];
    if ($noTin) $add(['id' => 'tin', 'level' => 'low', 'area' => 'Tax', 'title' => $noTin . ' VAT document' . ($noTin === 1 ? ' has' : 's have') . ' no TIN for the customer or supplier', 'detail' => 'The tax office asks for TINs on the VAT schedules. Add them on the customer and supplier records.', 'page' => 'reports/tax.php', 'action' => 'Missing tax IDs report']);

    $rank = ['high' => 0, 'medium' => 1, 'low' => 2, 'good' => 3];
    usort($out, static fn ($a, $b) => [$rank[$a['level']], -((float) ($a['amount'] ?? 0))] <=> [$rank[$b['level']], -((float) ($b['amount'] ?? 0))]);
    return $out;
}

function ins_ai_available(PDO $pdo): bool
{
    try {
        return get_setting($pdo, 'openai.enabled', '0') === '1' && get_setting($pdo, 'openai.api_key', '') !== '' && function_exists('curl_init');
    } catch (Throwable $e) {
        return false;
    }
}

/** A short plain-English summary of the findings from OpenAI. Only the findings are sent, never the books. */
function ins_ai_summary(PDO $pdo, array $company, array $found, string $from, string $to): string
{
    if (!ins_ai_available($pdo)) {
        throw new RuntimeException('AI is not set up. An administrator can add the OpenAI key in System Settings › AI configuration.');
    }
    $facts = array_map(static fn ($f) => ['level' => $f['level'], 'area' => $f['area'], 'finding' => $f['title'], 'detail' => $f['detail']], array_slice($found, 0, 25));
    $payload = [
        'model' => get_setting($pdo, 'openai.model', '') ?: 'gpt-4o-mini',
        'temperature' => (float) (get_setting($pdo, 'openai.temperature', '') ?: 0.2),
        'messages' => [
            ['role' => 'system', 'content' => 'You are a careful management accountant for a Nigerian small business. Write for a busy owner with no accounting training: short, plain English, no jargon. Use only the facts given; never invent numbers.'],
            ['role' => 'user', 'content' => 'Business: ' . $company['name'] . '. Period: ' . $from . ' to ' . $to . '. Currency ' . $company['currency_code'] . ".\nAutomatic check findings (JSON):\n" . json_encode($facts, JSON_UNESCAPED_UNICODE)
                . "\n\nWrite: one sentence on the overall picture; then at most 5 bullet points, most urgent first, each saying what to do this week and why. If there are no findings, say the checks found nothing to worry about."],
        ],
    ];
    $ch = curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . get_setting($pdo, 'openai.api_key', '')], CURLOPT_POSTFIELDS => json_encode($payload)]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new RuntimeException('Could not reach the AI service (' . $err . '). The findings below are still complete.');
    $j = json_decode((string) $raw, true);
    if ($code !== 200 || !isset($j['choices'][0]['message']['content'])) {
        throw new RuntimeException('The AI service refused the request' . (isset($j['error']['message']) ? ': ' . mb_substr((string) $j['error']['message'], 0, 160) : ' (HTTP ' . $code . ')') . '. The findings below are still complete.');
    }
    acc_log($pdo, $company, 'insights', null, 'ai_summary', 'AI summary of ' . count($facts) . ' findings requested (' . $from . ' to ' . $to . ')');
    return trim((string) $j['choices'][0]['message']['content']);
}

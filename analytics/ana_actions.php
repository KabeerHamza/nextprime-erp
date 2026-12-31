<?php

declare(strict_types=1);

/*
 * NextPrime Reports & Analytics: tasks ana.* (v13). Included by accounting/actions.php inside its try block.
 *   ana.dashboard  headline figures for a period and its comparison, 12-month trend, ageing, tops, attention list
 *   ana.dataset    sales or purchase lines for the Analysis pivot (built in the browser)
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/ana_lib.php';

/** Period from the request (default: this month to date), never longer than 3 years. */
function ana_period(array $company): array
{
    $to = acc_valid_date(in_str('to', 10)) ?? date('Y-m-d');
    $from = acc_valid_date(in_str('from', 10)) ?? date('Y-m-01', strtotime($to));
    if ($from > $to) acc_fail('"From" must be on or before "To".');
    if (strtotime($to) - strtotime($from) > 3 * 366 * 86400) acc_fail('Choose a period of at most 3 years.');
    return [$from, $to];
}

switch ($task) {

    case 'ana.dashboard': {
        acc_need($pdo, 'analytics.dashboard.view');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        [$from, $to] = ana_period($company);
        $mode = ($_POST['compare'] ?? 'prev') === 'yoy' ? 'yoy' : 'prev';
        [$pFrom, $pTo] = ana_compare_period($from, $to, $mode);
        $asAt = min($to, date('Y-m-d'));
        $recv = ana_ageing_totals(acc_ageing($pdo, $cid, $asAt));
        $pay = ana_ageing_totals(proc_ageing($pdo, $cid, $asAt));
        $items = inv_items($pdo, $cid, false, $asAt);
        $byWh = [];
        $whs = inv_warehouses($pdo, $cid);
        foreach (inv_qty_matrix($pdo, $cid, $asAt) as $itemId => $per) {
            foreach ($per as $whId => $q) {
                if (abs($q) < 0.0005 || !isset($items[$itemId])) continue;
                $name = $whs[$whId]['name'] ?? '?';
                $byWh[$name] = ($byWh[$name] ?? 0) + $q * (float) $items[$itemId]['avg_cost'];
            }
        }
        arsort($byWh);
        $cur = ana_figures($pdo, $company, $from, $to);
        $days = max(1, (int) round((strtotime($to) - strtotime($from)) / 86400) + 1);
        $cur['dso'] = $cur['sales'] > 0 ? (int) round($recv['total'] / ($cur['sales'] * 1.0 / $days)) : null;
        $cash = 0.0;
        $accounts = acc_accounts($pdo, $cid);
        foreach (acc_cash_bank_accounts($pdo, $cid) as $a) {
            $cash += (float) ($accounts[(int) $a['account_id']]['balance'] ?? 0);
        }
        acc_out([
            'from' => $from, 'to' => $to, 'compare' => ['mode' => $mode, 'from' => $pFrom, 'to' => $pTo],
            'cur' => $cur, 'prev' => ana_figures($pdo, $company, $pFrom, $pTo),
            'trend' => ana_trend($pdo, $company, $to), 'tops' => ana_tops($pdo, $cid, $from, $to),
            'receivables' => $recv, 'payables' => $pay, 'cash' => round($cash, 2),
            'stock' => ['value' => round(array_sum(array_column($items, 'value')), 2), 'items' => count(array_filter($items, static fn ($i) => $i['qty'] > 0.0005)), 'by_wh' => array_map(static fn ($k, $v) => ['label' => $k, 'value' => round($v, 2)], array_keys($byWh), $byWh)],
            'attention' => ana_attention($pdo, $company), 'symbol' => $company['currency_symbol'],
        ]);
    }

    case 'ana.dataset': {
        acc_need($pdo, 'analytics.analysis.view');
        $company = acc_need_company_row($pdo);
        [$from, $to] = ana_period($company);
        $source = ($_POST['source'] ?? 'sales') === 'purchases' ? 'purchases' : 'sales';
        if ($source === 'purchases' && !acc_allowed($pdo, 'reports.purchases.view') && !acc_allowed($pdo, 'procurement.invoices.view')) acc_fail('You do not have permission to analyse purchases.', 403);
        $rows = ana_dataset($pdo, (int) $company['company_id'], $source, $from, $to);
        acc_out(['rows' => $rows, 'source' => $source, 'from' => $from, 'to' => $to, 'capped' => count($rows) >= 20000, 'symbol' => $company['currency_symbol']]);
    }
}

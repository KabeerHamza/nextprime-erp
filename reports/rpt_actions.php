<?php

declare(strict_types=1);

/*
 * NextPrime Reports: task rpt.run (2026-10-17). Included by accounting/actions.php inside its try block.
 * Needs the category's report permission; Administration reports may run without an open company.
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/rpt_lib.php';

switch ($task) {
    case 'rpt.run': {
        $cat = (string) ($_POST['cat'] ?? '');
        $key = (string) ($_POST['report'] ?? '');
        if (!isset(RPT_CATEGORIES[$cat])) acc_fail('Unknown report group.', 400);
        acc_need($pdo, RPT_CATEGORIES[$cat][2]);
        $defs = rpt_definitions($cat);
        if (!isset($defs[$key])) acc_fail('Unknown report.', 400);
        $company = acc_company($pdo);
        if (!$company && $cat !== 'admin') {
            acc_need_company_row($pdo);
        }
        $today = date('Y-m-d');
        $fy = $company ? acc_fy_start_for($company, $today) : date('Y-01-01');
        $p = [
            'from' => acc_valid_date(in_str('from', 10)) ?? $fy,
            'to' => acc_valid_date(in_str('to', 10)) ?? $today,
            'as_at' => acc_valid_date(in_str('as_at', 10)) ?? $today,
            'customer' => (int) ($_POST['customer'] ?? 0), 'supplier' => (int) ($_POST['supplier'] ?? 0), 'item' => (int) ($_POST['item'] ?? 0),
            'warehouse' => (int) ($_POST['warehouse'] ?? 0), 'account' => (int) ($_POST['account'] ?? 0), 'days' => (int) ($_POST['days'] ?? 90), 'entity' => in_str('entity', 40),
        ];
        if ($p['from'] > $p['to']) acc_fail('"From" must be on or before "To".');
        $result = rpt_run($pdo, $company, $cat, $key, $p);
        acc_out(['report' => $result, 'params' => $p, 'symbol' => $company['currency_symbol'] ?? '₦', 'company' => $company['name'] ?? '']);
    }
}

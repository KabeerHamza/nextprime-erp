<?php

declare(strict_types=1);

/*
 * NextPrime Data Import & Export: tasks xfer.* (v14). Included by accounting/actions.php inside its try block.
 *   xfer.import  rows mapped in the browser; dry_run=1 checks only. All rows go in together or none do.
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/xfer_lib.php';

switch ($task) {
    case 'xfer.import': {
        acc_need($pdo, 'data.import.run');
        $company = acc_need_company_row($pdo);
        $kinds = xfer_import_kinds();
        $kind = (string) ($_POST['kind'] ?? '');
        if (!isset($kinds[$kind])) acc_fail('Choose what to import.');
        acc_need($pdo, $kinds[$kind][1]);
        $rows = json_decode((string) ($_POST['rows'] ?? ''), true);
        if (!is_array($rows) || !$rows) acc_fail('There are no rows to import.');
        if (count($rows) > 2000) acc_fail('Import at most 2,000 rows at a time.');
        $dry = ($_POST['dry_run'] ?? '1') === '1';
        if (!$dry && !empty($company['locked_until']) && in_array($kind, ['customers', 'suppliers', 'ledgers'], true)) {
            // Opening balances belong to the day the books begin; a closed period cannot take new ones.
            foreach ($rows as $r) {
                if (trim((string) ($r['opening_balance'] ?? '')) !== '' && (float) preg_replace('/[^0-9.]/', '', (string) $r['opening_balance']) > 0 && $company['books_begin'] <= $company['locked_until']) {
                    acc_fail('The books are closed up to ' . acc_date($company['locked_until']) . ', which includes the opening date. Remove the opening balances or reopen the period.');
                }
            }
        }
        $pdo->beginTransaction();
        try {
            $res = xfer_import($pdo, $company, $kind, array_values($rows), ['warehouse_id' => (int) ($_POST['warehouse_id'] ?? 0)], $staff);
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            acc_fail($e->getMessage());
        }
        if ($dry || $res['errors']) {
            $pdo->rollBack();
            acc_out(['dry_run' => $dry, 'ok' => $res['ok'], 'errors' => $res['errors'], 'message' => $res['errors'] ? count($res['errors']) . ' row' . (count($res['errors']) === 1 ? ' needs' : 's need') . ' attention; nothing was imported.' : 'All ' . $res['ok'] . ' rows are ready to import.']);
        }
        acc_log($pdo, $company, 'import', null, 'import', $res['ok'] . ' ' . strtolower($kinds[$kind][0]) . ' imported', null, ['created' => array_slice($res['created'], 0, 200)], true);
        $pdo->commit();
        acc_out(['dry_run' => false, 'ok' => $res['ok'], 'errors' => [], 'created' => array_slice($res['created'], 0, 50), 'message' => $res['ok'] . ' ' . strtolower($kinds[$kind][0]) . ' imported.']);
    }
}

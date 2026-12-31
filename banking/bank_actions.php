<?php

declare(strict_types=1);

/*
 * NextPrime Banking: tasks bank.* (2026-10-17). Included by accounting/actions.php inside its try block.
 * Bank dates never change the books; they only say when an entry reached the bank. Dates inside a closed period
 * (Company > books closed up to) are kept as they are so a closed month's reconciliation stays fixed.
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/bank_lib.php';

/** A book line on one of the company's bank ledgers. */
function bank_line_in_company(PDO $pdo, int $cid, int $lineId): array
{
    $stmt = $pdo->prepare(
        "SELECT l.*, v.voucher_no, v.voucher_date, v.status, g.name AS group_name, bc.cleared_date
         FROM np_voucher_line l JOIN np_voucher v ON v.voucher_id = l.voucher_id
         JOIN np_account a ON a.account_id = l.account_id JOIN np_account_group g ON g.group_id = a.group_id
         LEFT JOIN np_bank_clearance bc ON bc.line_id = l.line_id
         WHERE l.line_id = ? AND l.company_id = ?"
    );
    $stmt->execute([$lineId, $cid]);
    $row = $stmt->fetch();
    if (!$row || !in_array($row['status'], ['Posted', 'Reversed'], true) || !array_key_exists((int) $row['account_id'], bank_accounts($pdo, $cid))) {
        throw new RuntimeException('That entry is not on a bank ledger of this company.');
    }
    return $row;
}

function bank_check_lock(array $company, ?string $date): void
{
    if ($date !== null && !empty($company['locked_until']) && $date <= $company['locked_until']) {
        throw new RuntimeException('Bank dates up to ' . acc_date($company['locked_until']) . ' are in a closed period and cannot change.');
    }
}

switch ($task) {

    case 'bank.clear': {
        // Sets (or, with an empty date, removes) the bank date on one or more entries.
        acc_need($pdo, 'banking.reconciliation.reconcile');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $ids = array_map('intval', (array) ($_POST['line_id'] ?? []));
        $dates = (array) ($_POST['cleared_date'] ?? []);
        if (!$ids) acc_fail('Choose at least one entry.');
        if (count($ids) > 500) acc_fail('Reconcile at most 500 entries at a time.');
        $ref = in_str('statement_ref', 100) ?: null;
        $set = 0;
        $removed = 0;
        $pdo->beginTransaction();
        foreach ($ids as $i => $lineId) {
            $line = bank_line_in_company($pdo, $cid, $lineId);
            $raw = trim((string) ($dates[$i] ?? ''));
            bank_check_lock($company, $line['cleared_date']);
            if ($raw === '') {
                if ($line['cleared_date'] !== null) {
                    $pdo->prepare('DELETE FROM np_bank_clearance WHERE line_id = ?')->execute([$lineId]);
                    $pdo->prepare('UPDATE np_bank_statement_line SET matched_line_id = NULL WHERE matched_line_id = ?')->execute([$lineId]);
                    $removed++;
                }
                continue;
            }
            $date = acc_valid_date($raw);
            if ($date === null) {
                $pdo->rollBack();
                acc_fail('Enter a valid bank date for ' . $line['voucher_no'] . '.');
            }
            if ($date < $line['voucher_date']) {
                $pdo->rollBack();
                acc_fail('The bank date of ' . $line['voucher_no'] . ' cannot be before its voucher date (' . acc_date($line['voucher_date']) . ').');
            }
            if ($date > date('Y-m-d')) {
                $pdo->rollBack();
                acc_fail('A bank date cannot be in the future.');
            }
            bank_check_lock($company, $date);
            $pdo->prepare('INSERT INTO np_bank_clearance (line_id, company_id, cleared_date, statement_ref, cleared_by) VALUES (?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE cleared_date = VALUES(cleared_date), statement_ref = VALUES(statement_ref), cleared_by = VALUES(cleared_by), cleared_at = NOW()')
                ->execute([$lineId, $cid, $date, $ref, $staff]);
            $set++;
        }
        if ($set || $removed) {
            acc_log($pdo, $company, 'bank', null, 'reconcile', 'Bank dates: ' . $set . ' set, ' . $removed . ' removed' . ($ref ? ' (' . $ref . ')' : ''), null, ['lines' => $ids, 'dates' => $dates]);
        }
        $pdo->commit();
        acc_out(['message' => ($set ? $set . ' entr' . ($set === 1 ? 'y' : 'ies') . ' reconciled' : 'No bank dates set') . ($removed ? ', ' . $removed . ' bank date' . ($removed === 1 ? '' : 's') . ' removed' : '') . '.']);
    }

    case 'bank.import': {
        acc_need($pdo, 'banking.statements.import');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $accountId = (int) ($_POST['account_id'] ?? 0);
        if (!array_key_exists($accountId, bank_accounts($pdo, $cid))) acc_fail('Choose the bank ledger the statement belongs to.');
        $file = $_FILES['statement'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) acc_fail('Choose the statement file (CSV).');
        if ((int) $file['size'] > 5 * 1024 * 1024) acc_fail('The file is larger than 5 MB.');
        if (!preg_match('/\.(csv|txt)$/i', (string) $file['name'])) acc_fail('Save the statement as CSV (Excel: File > Save As > CSV) and import that file.');
        $rows = bank_read_csv((string) $file['tmp_name']);
        $batch = 'IMP-' . date('ymd-His');

        $pdo->beginTransaction();
        // A line already imported (same date, amount and description) is skipped, so a statement can be re-imported.
        $exists = $pdo->prepare('SELECT COUNT(*) FROM np_bank_statement_line WHERE company_id = ? AND account_id = ? AND txn_date = ? AND amount = ? AND IFNULL(description, \'\') = ?');
        $ins = $pdo->prepare('INSERT INTO np_bank_statement_line (company_id, account_id, txn_date, description, amount, batch, imported_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $added = 0;
        $skipped = 0;
        $seen = [];
        foreach ($rows as [$date, $desc, $amount]) {
            $key = $date . '|' . $amount . '|' . $desc;
            $seen[$key] = ($seen[$key] ?? 0) + 1;
            $exists->execute([$cid, $accountId, $date, $amount, $desc]);
            if ((int) $exists->fetchColumn() >= $seen[$key]) {
                $skipped++;
                continue;
            }
            $ins->execute([$cid, $accountId, $date, $desc ?: null, $amount, $batch, $staff]);
            $added++;
        }
        $matched = bank_auto_match($pdo, $company, $accountId);
        acc_log($pdo, $company, 'bank', $accountId, 'import', 'Bank statement imported (' . $batch . '): ' . $added . ' lines, ' . $matched . ' matched automatically', null, ['file' => (string) $file['name'], 'added' => $added, 'skipped' => $skipped, 'matched' => $matched]);
        $pdo->commit();
        $left = count(bank_unmatched_statement($pdo, $cid, $accountId));
        acc_out(['message' => $added . ' statement line' . ($added === 1 ? '' : 's') . ' imported' . ($skipped ? ' (' . $skipped . ' already imported, skipped)' : '') . '. ' . $matched . ' matched to your entries automatically.' . ($left ? ' ' . $left . ' bank line' . ($left === 1 ? ' is' : 's are') . ' not in the books yet.' : '')]);
    }

    case 'bank.match': {
        acc_need($pdo, 'banking.reconciliation.reconcile');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $st = $pdo->prepare('SELECT * FROM np_bank_statement_line WHERE stmt_line_id = ? AND company_id = ?');
        $st->execute([(int) ($_POST['stmt_line_id'] ?? 0), $cid]);
        $s = $st->fetch();
        if (!$s || $s['matched_line_id']) acc_fail('That statement line is not open.');
        $line = bank_line_in_company($pdo, $cid, (int) ($_POST['line_id'] ?? 0));
        if ((int) $line['account_id'] !== (int) $s['account_id']) acc_fail('The entry is on a different bank ledger.');
        if ($line['cleared_date'] !== null) acc_fail($line['voucher_no'] . ' already has a bank date.');
        if (abs(((float) $line['debit'] - (float) $line['credit']) - (float) $s['amount']) > 0.004) acc_fail('The amounts differ. Only an entry of the same amount can be matched.');
        $date = max($s['txn_date'], $line['voucher_date']);
        bank_check_lock($company, $date);
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO np_bank_clearance (line_id, company_id, cleared_date, statement_ref, cleared_by) VALUES (?, ?, ?, ?, ?)')->execute([$line['line_id'], $cid, $date, 'Statement ' . $s['batch'], $staff]);
        $pdo->prepare('UPDATE np_bank_statement_line SET matched_line_id = ? WHERE stmt_line_id = ?')->execute([$line['line_id'], $s['stmt_line_id']]);
        acc_log($pdo, $company, 'bank', (int) $s['account_id'], 'match', 'Statement line of ' . acc_date($s['txn_date']) . ' matched to ' . $line['voucher_no']);
        $pdo->commit();
        acc_out(['message' => 'Matched to ' . $line['voucher_no'] . ', bank date ' . acc_date($date) . '.']);
    }

    case 'bank.stmt.remove': {
        acc_need($pdo, 'banking.statements.import');
        $company = acc_need_company_row($pdo);
        $st = $pdo->prepare('SELECT * FROM np_bank_statement_line WHERE stmt_line_id = ? AND company_id = ? AND matched_line_id IS NULL');
        $st->execute([(int) ($_POST['stmt_line_id'] ?? 0), $company['company_id']]);
        $s = $st->fetch();
        if (!$s) acc_fail('That statement line is not open.');
        $pdo->prepare('DELETE FROM np_bank_statement_line WHERE stmt_line_id = ?')->execute([$s['stmt_line_id']]);
        acc_log($pdo, $company, 'bank', (int) $s['account_id'], 'remove', 'Statement line removed: ' . acc_date($s['txn_date']) . ' ' . ($s['description'] ?? '') . ' ' . number_format((float) $s['amount'], 2));
        acc_out(['message' => 'Statement line removed.']);
    }
}

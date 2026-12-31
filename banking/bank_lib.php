<?php

declare(strict_types=1);

/*
 * NextPrime Banking: bank reconciliation (2026-10-17, database/accounting_v4.sql). Tally "Bank Reconciliation":
 * every entry on a bank ledger gets a bank date (np_bank_clearance) when it appears on the bank statement.
 * As at a date:  balance as per bank = balance as per books
 *                                      - deposits not yet credited by the bank (uncleared debits)
 *                                      + payments not yet debited by the bank (uncleared credits)
 * A reversed voucher and its reversal that never reached the bank cancel out and are left out of the list.
 * Statement import (CSV) stores the bank's lines and matches them to book entries by amount and date.
 */

require_once __DIR__ . '/../accounting/acc_lib.php';

/** Ledgers under Bank Accounts (and its sub-groups) with their balance as at $asAt. */
function bank_accounts(PDO $pdo, int $companyId, ?string $asAt = null): array
{
    $groups = acc_groups($pdo, $companyId);
    $root = acc_group_id_by_name($pdo, $companyId, 'Bank Accounts');
    if (!$root) {
        return [];
    }
    $tree = acc_group_subtree($groups, $root);
    return array_filter(acc_accounts($pdo, $companyId, $asAt), static fn ($a) => in_array((int) $a['group_id'], $tree, true));
}

/** Book lines on a bank ledger up to $asAt, with their bank date (if any). */
function bank_book_lines(PDO $pdo, int $companyId, int $accountId, string $asAt): array
{
    $stmt = $pdo->prepare(
        "SELECT l.line_id, l.debit, l.credit, l.narration AS line_note, v.voucher_id, v.voucher_no, v.voucher_type, v.voucher_date, v.reference, v.narration,
                v.status, v.reversal_of, v.reversed_by, bc.cleared_date, bc.statement_ref,
                COALESCE(cu.name, su.name) AS party
         FROM np_voucher_line l
         JOIN np_voucher v ON v.voucher_id = l.voucher_id AND v.status IN " . ACC_LIVE . "
         LEFT JOIN np_bank_clearance bc ON bc.line_id = l.line_id
         LEFT JOIN np_customer cu ON cu.customer_id = v.customer_id
         LEFT JOIN np_supplier su ON su.supplier_id = v.supplier_id
         WHERE l.company_id = ? AND l.account_id = ? AND v.voucher_date <= ?
         ORDER BY v.voucher_date, v.voucher_id, l.sort_order"
    );
    $stmt->execute([$companyId, $accountId, $asAt]);
    return $stmt->fetchAll();
}

/**
 * Reconciliation as at $asAt: books balance, uncleared entries, cleared since $from, and the bank balance they imply.
 */
function bank_reconciliation(PDO $pdo, array $company, int $accountId, string $asAt, ?string $from = null): array
{
    $cid = (int) $company['company_id'];
    $lines = bank_book_lines($pdo, $cid, $accountId, $asAt);
    $byVoucher = [];
    foreach ($lines as $l) {
        $byVoucher[(int) $l['voucher_id']][] = $l;
    }
    $uncleared = static fn ($l) => $l['cleared_date'] === null || $l['cleared_date'] > $asAt;

    // Reversed voucher + its reversal, both dated by $asAt and neither cleared: they never touched the bank.
    $skip = [];
    foreach ($lines as $l) {
        if ($l['status'] === 'Reversed' && $l['reversed_by'] && isset($byVoucher[(int) $l['reversed_by']])) {
            $pair = array_merge($byVoucher[(int) $l['voucher_id']], $byVoucher[(int) $l['reversed_by']]);
            if (!array_filter($pair, static fn ($p) => !$uncleared($p))) {
                foreach ($pair as $p) {
                    $skip[(int) $p['line_id']] = true;
                }
            }
        }
    }

    $books = 0.0;
    $open = [];
    $cleared = [];
    $notCredited = 0.0;
    $notDebited = 0.0;
    foreach ($lines as $l) {
        $books += (float) $l['debit'] - (float) $l['credit'];
        if (isset($skip[(int) $l['line_id']])) {
            continue;
        }
        if ($uncleared($l)) {
            $open[] = $l;
            $notCredited += (float) $l['debit'];
            $notDebited += (float) $l['credit'];
        } elseif ($from === null || $l['cleared_date'] >= $from) {
            $cleared[] = $l;
        }
    }
    $acc = $pdo->prepare('SELECT * FROM np_account WHERE account_id = ? AND company_id = ?');
    $acc->execute([$accountId, $cid]);
    $account = $acc->fetch();
    $books = round(acc_signed_opening($account) + $books, 2);

    return [
        'account' => $account,
        'books' => $books,
        'not_credited' => round($notCredited, 2),
        'not_debited' => round($notDebited, 2),
        'bank' => round($books - $notCredited + $notDebited, 2),
        'open' => $open,
        'cleared' => array_reverse($cleared),
        'skipped_pairs' => (int) (count($skip) / 2),
    ];
}

/** Bank statement lines not yet matched to a book entry. */
function bank_unmatched_statement(PDO $pdo, int $companyId, int $accountId): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_bank_statement_line WHERE company_id = ? AND account_id = ? AND matched_line_id IS NULL ORDER BY txn_date, stmt_line_id');
    $stmt->execute([$companyId, $accountId]);
    return $stmt->fetchAll();
}

/** Parses a date as banks print it: 2026-10-05, 05/10/2026, 05-10-2026, 05 Oct 2026, 05-Oct-26. */
function bank_parse_date(string $value): ?string
{
    $value = trim($value);
    foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd M Y', 'd-M-Y', 'd-M-y', 'd/m/y', 'j M Y', 'Y/m/d'] as $format) {
        $d = DateTime::createFromFormat('!' . $format, $value);
        if ($d && $d->format($format) === $value) {
            return $d->format('Y-m-d');
        }
    }
    return null;
}

function bank_parse_amount(string $value): ?float
{
    $v = trim(str_replace([',', ' ', '₦', 'NGN'], '', $value));
    if ($v === '' || $v === '-') {
        return null;
    }
    $negative = false;
    if (preg_match('/^\((.*)\)$/', $v, $m)) {
        $negative = true;
        $v = $m[1];
    }
    if (preg_match('/^(.*?)(CR|DR)$/i', $v, $m)) {
        $negative = strtoupper($m[2]) === 'DR';
        $v = $m[1];
    }
    if (!is_numeric($v)) {
        return null;
    }
    return round(($negative ? -1 : 1) * (float) $v, 2);
}

/**
 * Reads a statement CSV. Needs a header row with a date column, a description column and either one amount column
 * (money in positive, money out negative) or separate columns for money out (debit / withdrawal) and money in
 * (credit / deposit / lodgement). Returns [[date, description, amount], ...] or throws with what is wrong.
 */
function bank_read_csv(string $path): array
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        throw new RuntimeException('The file could not be read.');
    }
    $first = fgets($fh);
    rewind($fh);
    $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
    $header = null;
    $rows = [];
    $line = 0;
    while (($cells = fgetcsv($fh, 0, $delimiter)) !== false) {
        $line++;
        if ($line === 1) {
            $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]);
        }
        if ($header === null) {
            $map = [];
            foreach ($cells as $i => $cell) {
                $h = strtolower(trim((string) $cell));
                if (preg_match('/date/', $h) && !isset($map['date']) && !preg_match('/value date/', $h)) $map['date'] = $i;
                elseif (preg_match('/^(description|narration|details|remarks|particulars|transaction details)/', $h)) $map['desc'] = $i;
                elseif (preg_match('/^(debit|withdrawal|money out|paid out|dr)/', $h)) $map['out'] = $i;
                elseif (preg_match('/^(credit|deposit|lodgement|money in|paid in|cr)/', $h)) $map['in'] = $i;
                elseif (preg_match('/^amount/', $h)) $map['amount'] = $i;
            }
            if (isset($map['date']) && (isset($map['amount']) || isset($map['in']) || isset($map['out']))) {
                $header = $map;
            } elseif ($line > 15) {
                break;
            }
            continue;
        }
        if (count(array_filter($cells, static fn ($c) => trim((string) $c) !== '')) === 0) {
            continue;
        }
        $date = bank_parse_date((string) ($cells[$header['date']] ?? ''));
        if ($date === null) {
            continue; // opening / closing balance rows and footers
        }
        if (isset($header['amount'])) {
            $amount = bank_parse_amount((string) ($cells[$header['amount']] ?? ''));
        } else {
            $in = bank_parse_amount((string) ($cells[$header['in'] ?? -1] ?? '')) ?? 0.0;
            $out = bank_parse_amount((string) ($cells[$header['out'] ?? -1] ?? '')) ?? 0.0;
            $amount = round(abs($in) - abs($out), 2);
        }
        if ($amount === null || abs($amount) < 0.005) {
            continue;
        }
        $rows[] = [$date, mb_substr(trim((string) ($cells[$header['desc'] ?? -1] ?? '')), 0, 255), $amount];
        if (count($rows) > 5000) {
            throw new RuntimeException('The statement has more than 5,000 lines. Import one month at a time.');
        }
    }
    fclose($fh);
    if ($header === null) {
        throw new RuntimeException('No header row found. The file needs columns for Date, Description and Amount (or Debit and Credit).');
    }
    if (!$rows) {
        throw new RuntimeException('No transactions with a date and an amount were found in the file.');
    }
    return $rows;
}

/**
 * Matches unmatched statement lines to uncleared book entries on the same ledger: same amount and direction, book date
 * from 15 days before to 3 days after the bank date, closest date first. Sets the bank date on the matched entry.
 */
function bank_auto_match(PDO $pdo, array $company, int $accountId): int
{
    $cid = (int) $company['company_id'];
    $book = [];
    foreach (bank_book_lines($pdo, $cid, $accountId, '9999-12-31') as $l) {
        if ($l['cleared_date'] === null) {
            $book[] = $l;
        }
    }
    $used = [];
    $matched = 0;
    $clear = $pdo->prepare('INSERT INTO np_bank_clearance (line_id, company_id, cleared_date, statement_ref, cleared_by) VALUES (?, ?, ?, ?, ?)');
    $mark = $pdo->prepare('UPDATE np_bank_statement_line SET matched_line_id = ? WHERE stmt_line_id = ?');
    foreach (bank_unmatched_statement($pdo, $cid, $accountId) as $s) {
        $best = null;
        $bestGap = PHP_INT_MAX;
        foreach ($book as $l) {
            if (isset($used[(int) $l['line_id']])) {
                continue;
            }
            $signed = round((float) $l['debit'] - (float) $l['credit'], 2);
            if (abs($signed - (float) $s['amount']) > 0.004) {
                continue;
            }
            $gap = (int) round((strtotime($s['txn_date']) - strtotime($l['voucher_date'])) / 86400);
            if ($gap < -3 || $gap > 15) {
                continue;
            }
            if (abs($gap) < $bestGap) {
                $best = $l;
                $bestGap = abs($gap);
            }
        }
        if ($best) {
            $used[(int) $best['line_id']] = true;
            $date = max($s['txn_date'], $best['voucher_date']);
            if (!empty($company['locked_until']) && $date <= $company['locked_until']) {
                continue;
            }
            $clear->execute([$best['line_id'], $cid, $date, mb_substr('Statement ' . $s['batch'], 0, 100), current_staff_id()]);
            $mark->execute([$best['line_id'], $s['stmt_line_id']]);
            $matched++;
        }
    }
    return $matched;
}

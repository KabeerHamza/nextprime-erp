<?php

declare(strict_types=1);

/*
 * NextPrime Setup > Tax Configuration: tasks tax.* (2026-10-17). Included by accounting/actions.php inside its try block.
 * A tax code is a rate with a kind (Standard, Zero-rated, Exempt) and the ledger its tax posts to (under Duties & Taxes).
 * A code that has been used on a voucher keeps its rate: create a new code for a new rate, so old invoices stay as issued.
 */

if (!function_exists('acc_fail')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/tax_lib.php';

/** A cash or bank ledger of the company to pay tax from. */
function tax_paid_from(PDO $pdo, int $cid): array
{
    $from = acc_account_in_company($pdo, $cid, (int) ($_POST['paid_from'] ?? 0));
    if (!in_array($from['group_name'], ['Cash-in-Hand', 'Bank Accounts'], true)) acc_fail('Pay from a cash or bank ledger.');
    return $from;
}

/** Marks lines / vouchers with a return, in chunks. */
function tax_mark(PDO $pdo, string $table, string $key, array $ids, ?int $returnId): void
{
    foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 500) as $chunk) {
        $pdo->prepare("UPDATE $table SET vat_return_id = ? WHERE $key IN (" . implode(',', $chunk) . ')')->execute([$returnId]);
    }
}

/** Ledgers a tax code may post to: those under Duties & Taxes. */
function tax_ledgers(PDO $pdo, int $cid): array
{
    $groups = acc_groups($pdo, $cid);
    $root = acc_group_id_by_name($pdo, $cid, 'Duties & Taxes');
    $tree = $root ? acc_group_subtree($groups, $root) : [];
    return array_filter(acc_accounts($pdo, $cid, null, true), static fn ($a) => in_array((int) $a['group_id'], $tree, true));
}

switch ($task) {

    case 'tax.code.save': {
        acc_need($pdo, 'tax.codes.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['tax_code_id'] ?? 0);
        $code = strtoupper(in_str('code', 20));
        $name = in_str('name', 100);
        $kind = in_array($_POST['kind'] ?? '', ['Standard', 'Zero-rated', 'Exempt'], true) ? $_POST['kind'] : 'Standard';
        $rate = $kind === 'Standard' ? in_amount($_POST['rate'] ?? 0) : 0.0;
        $accountId = (int) ($_POST['account_id'] ?? 0) ?: null;
        $isDefault = ($_POST['is_default'] ?? '0') === '1' ? 1 : 0;
        if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{0,19}$/', $code)) acc_fail('Enter a short code, e.g. VAT, ZERO, WHT5.');
        if (mb_strlen($name) < 2) acc_fail('Enter the name shown on invoices, e.g. "VAT 7.5%".');
        if ($kind === 'Standard' && ($rate <= 0 || $rate > 50)) acc_fail('A standard rate must be more than 0% and at most 50%.');
        if ($kind !== 'Exempt' && !$accountId) acc_fail('Choose the ledger the tax is posted to (usually VAT Output).');
        if ($accountId && !isset(tax_ledgers($pdo, $cid)[$accountId])) acc_fail('The tax ledger must be under Duties & Taxes.');
        if ($kind === 'Exempt') $accountId = null;
        $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_tax_code WHERE company_id = ? AND code = ? AND tax_code_id <> ?');
        $dupe->execute([$cid, $code, $id]);
        if ((int) $dupe->fetchColumn() > 0) acc_fail('Code ' . $code . ' is already used.');

        $pdo->beginTransaction();
        if ($isDefault) {
            $pdo->prepare('UPDATE np_tax_code SET is_default = 0 WHERE company_id = ?')->execute([$cid]);
        }
        $fields = ['code' => $code, 'name' => $name, 'kind' => $kind, 'rate' => $rate, 'account_id' => $accountId, 'is_default' => $isDefault, 'description' => in_str('description') ?: null];
        if ($id > 0) {
            $st = $pdo->prepare('SELECT * FROM np_tax_code WHERE tax_code_id = ? AND company_id = ? FOR UPDATE');
            $st->execute([$id, $cid]);
            $old = $st->fetch();
            if (!$old) {
                $pdo->rollBack();
                acc_fail('Tax code not found.', 404);
            }
            $used = $pdo->prepare('SELECT COUNT(*) FROM np_voucher WHERE tax_code_id = ?');
            $used->execute([$id]);
            if ((int) $used->fetchColumn() > 0 && (abs((float) $old['rate'] - $rate) > 0.001 || $old['kind'] !== $kind)) {
                $pdo->rollBack();
                acc_fail('This code is already on posted invoices, so its rate and kind cannot change. Add a new code for the new rate and make it the default.');
            }
            $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($fields)));
            $pdo->prepare("UPDATE np_tax_code SET $set WHERE tax_code_id = :id")->execute($fields + ['id' => $id]);
            acc_log($pdo, $company, 'tax_code', $id, 'update', 'Tax code ' . $code . ' updated', array_intersect_key($old, $fields), $fields);
            $pdo->commit();
            acc_out(['message' => $name . ' updated.']);
        }
        $cols = array_keys($fields);
        $pdo->prepare('INSERT INTO np_tax_code (company_id, ' . implode(', ', $cols) . ') VALUES (:company_id, :' . implode(', :', $cols) . ')')->execute($fields + ['company_id' => $cid]);
        acc_log($pdo, $company, 'tax_code', (int) $pdo->lastInsertId(), 'create', 'Tax code ' . $code . ' (' . $name . ') added', null, $fields);
        $pdo->commit();
        acc_out(['message' => $name . ' added.']);
    }

    case 'tax.code.toggle': {
        acc_need($pdo, 'tax.codes.manage');
        $company = acc_need_company_row($pdo);
        $st = $pdo->prepare('SELECT * FROM np_tax_code WHERE tax_code_id = ? AND company_id = ?');
        $st->execute([(int) ($_POST['tax_code_id'] ?? 0), $company['company_id']]);
        $tc = $st->fetch();
        if (!$tc) acc_fail('Tax code not found.', 404);
        $new = (int) $tc['is_active'] === 1 ? 0 : 1;
        if (!$new && (int) $tc['is_default'] === 1) acc_fail('This is the default tax code. Make another code the default first.');
        $pdo->prepare('UPDATE np_tax_code SET is_active = ? WHERE tax_code_id = ?')->execute([$new, $tc['tax_code_id']]);
        if (!$new) {
            $pdo->prepare('UPDATE np_customer SET tax_code_id = NULL WHERE tax_code_id = ?')->execute([$tc['tax_code_id']]);
        }
        acc_log($pdo, $company, 'tax_code', (int) $tc['tax_code_id'], $new ? 'activate' : 'deactivate', 'Tax code ' . $tc['code'] . ($new ? ' activated' : ' deactivated'));
        acc_out(['message' => $tc['name'] . ($new ? ' is active again.' : ' is now inactive. Customers who used it now get the default code.')]);
    }

    // ------------------------------------------------------------ VAT returns (v12)
    case 'tax.vat.preview': {
        acc_need($pdo, 'tax.returns.view');
        $company = acc_need_company_row($pdo);
        $from = tax_vat_next_from($pdo, $company);
        $to = acc_valid_date(in_str('period_to', 10)) ?? tax_default_period_to($from);
        if ($to < $from) acc_fail('The period must end on or after ' . acc_date($from) . ', the day after the last return.');
        $pos = tax_vat_position($pdo, $company, $to);
        unset($pos['line_ids'], $pos['voucher_ids']);
        acc_out(['position' => $pos, 'symbol' => $company['currency_symbol'], 'payable_balance' => tax_vat_payable_balance($pdo, (int) $company['company_id'])]);
    }

    case 'tax.vat.file': {
        acc_need($pdo, 'tax.returns.file');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $token = acc_post_token($pdo, $cid);
        $pdo->beginTransaction();
        $pdo->prepare('SELECT company_id FROM np_company WHERE company_id = ? FOR UPDATE')->execute([$cid]); // one filing at a time
        $from = tax_vat_next_from($pdo, $company);
        $to = acc_valid_date(in_str('period_to', 10));
        $fail = static function (string $m) use ($pdo): never { $pdo->rollBack(); acc_fail($m); };
        if (!$to) $fail('Choose the last day of the period.');
        if ($to < $from) $fail('The period must end on or after ' . acc_date($from) . ', the day after the last return.');
        if ($to > date('Y-m-d')) $fail('A return can only be filed for a period that has ended (up to today).');
        if (!empty($company['locked_until']) && $to <= $company['locked_until']) $fail('The books are closed up to ' . acc_date($company['locked_until']) . '. Reopen the period to post the VAT settlement dated ' . acc_date($to) . '.');
        $pos = tax_vat_position($pdo, $company, $to);
        $no = acc_next_number($pdo, $cid, 'vat_return', 'VR-');
        $pdo->prepare('INSERT INTO np_vat_return (company_id, return_no, period_from, period_to, sales_standard, sales_zero, sales_exempt, purchases_taxed, output_vat, input_vat, net_vat, late_lines, filing_ref, notes, filed_by, filed_at, post_token) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)')
            ->execute([$cid, $no, $from, $to, $pos['sales_standard'], $pos['sales_zero'], $pos['sales_exempt'], $pos['purchases_taxed'], $pos['output_vat'], $pos['input_vat'], $pos['net_vat'], $pos['late'], in_str('filing_ref', 100) ?: null, in_str('notes', 500) ?: null, $staff, $token]);
        $rid = (int) $pdo->lastInsertId();

        // Settlement: clear each VAT ledger's share into VAT Payable.
        $acc = tax_vat_accounts($pdo, $cid);
        $byAcc = [];
        if ($pos['line_ids']) {
            foreach (array_chunk($pos['line_ids'], 500) as $chunk) {
                foreach ($pdo->query('SELECT account_id, SUM(credit - debit) n FROM np_voucher_line WHERE line_id IN (' . implode(',', $chunk) . ') GROUP BY account_id')->fetchAll() as $r) {
                    $byAcc[(int) $r['account_id']] = ($byAcc[(int) $r['account_id']] ?? 0) + (float) $r['n'];
                }
            }
        }
        $post = [];
        foreach ($byAcc as $accountId => $n) {
            $n = round($n, 2);
            if (abs($n) < 0.005) continue;
            $isOut = in_array($accountId, $acc['output'], true);
            $post[] = [$accountId, $n > 0 ? $n : 0, $n < 0 ? -$n : 0, ($isOut ? 'Output VAT' : 'Input VAT') . ' to ' . $no];
        }
        $vid = null;
        if ($post) {
            $payable = acc_system_account($pdo, $cid, 'vat_payable');
            if (!$payable) $fail('The built-in VAT Payable ledger is missing.');
            if (abs($pos['net_vat']) >= 0.005) $post[] = [(int) $payable['account_id'], $pos['net_vat'] < 0 ? -$pos['net_vat'] : 0, $pos['net_vat'] > 0 ? $pos['net_vat'] : 0, $pos['net_vat'] > 0 ? 'VAT due for ' . $no : 'VAT credit carried forward from ' . $no];
            $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, reference, narration, total, tax_kind, vat_return_id, post_token, created_by) VALUES (?, 'VatReturn', ?, ?, ?, ?, ?, 'VAT', ?, ?, ?)")
                ->execute([$cid, $no, $to, in_str('filing_ref', 100) ?: null, 'VAT return ' . acc_date($from) . ' to ' . acc_date($to), abs($pos['net_vat']), $rid, $token, $staff]);
            $vid = (int) $pdo->lastInsertId();
            acc_post_lines($pdo, $cid, $vid, $post);
            $pdo->prepare('UPDATE np_voucher_line SET vat_return_id = ? WHERE voucher_id = ?')->execute([$rid, $vid]);
            $pdo->prepare('UPDATE np_vat_return SET voucher_id = ? WHERE return_id = ?')->execute([$vid, $rid]);
        }
        tax_mark($pdo, 'np_voucher_line', 'line_id', $pos['line_ids'], $rid);
        tax_mark($pdo, 'np_voucher', 'voucher_id', $pos['voucher_ids'], $rid);
        if ($pos['net_vat'] <= 0.004) $pdo->prepare("UPDATE np_vat_return SET status = 'Paid' WHERE return_id = ?")->execute([$rid]);
        $sym = $company['currency_symbol'];
        acc_log($pdo, $company, 'vat_return', $rid, 'file', 'VAT return ' . $no . ' filed for ' . acc_date($from) . ' to ' . acc_date($to) . ': output ' . acc_money($pos['output_vat'], $sym) . ', input ' . acc_money($pos['input_vat'], $sym) . ', net ' . acc_money($pos['net_vat'], $sym), null,
            ['output' => $pos['output_vat'], 'input' => $pos['input_vat'], 'net' => $pos['net_vat'], 'late_lines' => $pos['late']], true);
        $pdo->commit();
        acc_out(['message' => 'VAT return ' . $no . ' filed. ' . ($pos['net_vat'] > 0.004 ? acc_money($pos['net_vat'], $sym) . ' is due to the tax office.' : ($pos['net_vat'] < -0.004 ? acc_money(-$pos['net_vat'], $sym) . ' credit is carried forward.' : 'Nil return.')), 'return_id' => $rid]);
    }

    case 'tax.vat.get': {
        acc_need($pdo, 'tax.returns.view');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $ret = null;
        foreach (tax_vat_returns($pdo, $cid) as $r) {
            if ((int) $r['return_id'] === (int) ($_POST['return_id'] ?? 0)) $ret = $r;
        }
        if (!$ret) acc_fail('VAT return not found.', 404);
        $pos = tax_vat_position($pdo, $company, $ret['period_to'], (int) $ret['return_id']);
        unset($pos['line_ids'], $pos['voucher_ids']);
        $pay = $pdo->prepare("SELECT voucher_id, voucher_no, voucher_date, total, reference, status FROM np_voucher WHERE vat_return_id = ? AND voucher_type = 'TaxPayment' ORDER BY voucher_id");
        $pay->execute([$ret['return_id']]);
        $payments = $pay->fetchAll();
        $later = $pdo->prepare("SELECT COUNT(*) FROM np_vat_return WHERE company_id = ? AND status <> 'Reversed' AND period_to > ?");
        $later->execute([$cid, $ret['period_to']]);
        acc_out(['vat_return' => $ret, 'position' => $pos, 'payments' => $payments, 'symbol' => $company['currency_symbol'], 'payable_balance' => tax_vat_payable_balance($pdo, $cid),
            'can' => ['pay' => $ret['status'] === 'Filed' && $ret['to_pay'] > 0 && acc_allowed($pdo, 'tax.payments.post'),
                'reverse' => $ret['status'] !== 'Reversed' && !(int) $later->fetchColumn() && !array_filter($payments, static fn ($p) => $p['status'] === 'Posted') && acc_allowed($pdo, 'tax.returns.file')]]);
    }

    case 'tax.vat.pay': {
        acc_need($pdo, 'tax.payments.post');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $date = in_date('voucher_date', $company);
        $amount = in_amount($_POST['amount'] ?? 0);
        $from = tax_paid_from($pdo, $cid);
        $token = acc_post_token($pdo, $cid);
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM np_vat_return WHERE return_id = ? AND company_id = ? FOR UPDATE');
        $st->execute([(int) ($_POST['return_id'] ?? 0), $cid]);
        $ret = $st->fetch();
        $fail = static function (string $m) use ($pdo): never { $pdo->rollBack(); acc_fail($m); };
        if (!$ret || $ret['status'] !== 'Filed') $fail('Only a filed, unpaid VAT return can be paid.');
        $paid = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM np_voucher WHERE vat_return_id = ? AND voucher_type = 'TaxPayment' AND status = 'Posted'");
        $paid->execute([$ret['return_id']]);
        $toPay = round((float) $ret['net_vat'] - (float) $paid->fetchColumn(), 2);
        $balance = tax_vat_payable_balance($pdo, $cid);
        if ($amount <= 0) $fail('Enter the amount paid.');
        if ($amount > $toPay + 0.004) $fail('Only ' . acc_money($toPay, $company['currency_symbol']) . ' is still due on ' . $ret['return_no'] . '.');
        if ($amount > $balance + 0.004) $fail('VAT Payable only holds ' . acc_money(max($balance, 0), $company['currency_symbol']) . ' (a credit from an earlier return reduces what is due).');
        if ($date < $ret['period_to']) $fail('The payment cannot be dated before the end of the period (' . acc_date($ret['period_to']) . ').');
        $payable = acc_system_account($pdo, $cid, 'vat_payable');
        $no = acc_next_number($pdo, $cid, 'tax_payment', 'TP-');
        $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, reference, narration, total, payment_mode, tax_kind, vat_return_id, post_token, created_by) VALUES (?, 'TaxPayment', ?, ?, ?, ?, ?, 'Cash', 'VAT', ?, ?, ?)")
            ->execute([$cid, $no, $date, in_str('reference', 100) ?: null, 'VAT paid for ' . $ret['return_no'] . ' (' . acc_date($ret['period_from']) . ' to ' . acc_date($ret['period_to']) . ')', $amount, $ret['return_id'], $token, $staff]);
        $vid = (int) $pdo->lastInsertId();
        acc_post_lines($pdo, $cid, $vid, [[(int) $payable['account_id'], $amount, 0, 'VAT paid, ' . $ret['return_no']], [(int) $from['account_id'], 0, $amount, 'VAT to the tax office, ' . $ret['return_no']]]);
        $left = round($toPay - $amount, 2);
        if ($left <= 0.004 || tax_vat_payable_balance($pdo, $cid) <= 0.004) $pdo->prepare("UPDATE np_vat_return SET status = 'Paid' WHERE return_id = ?")->execute([$ret['return_id']]);
        acc_log($pdo, $company, 'voucher', $vid, 'post', 'VAT payment ' . $no . ' for ' . $ret['return_no'] . ' from ' . $from['name'], null, ['amount' => $amount, 'reference' => in_str('reference', 100)]);
        $pdo->commit();
        acc_out(['message' => 'VAT payment ' . $no . ' posted for ' . acc_money($amount, $company['currency_symbol']) . ($left > 0.004 ? '; ' . acc_money($left, $company['currency_symbol']) . ' still due.' : '. ' . $ret['return_no'] . ' is paid.'), 'voucher_id' => $vid]);
    }

    case 'tax.vat.reopen': {
        // A nil return (no settlement voucher) is reopened here; returns with a voucher are reversed like any voucher.
        acc_need($pdo, 'tax.returns.file');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $reason = in_str('reason', 255);
        if (mb_strlen($reason) < 3) acc_fail('Give a short reason.');
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM np_vat_return WHERE return_id = ? AND company_id = ? FOR UPDATE');
        $st->execute([(int) ($_POST['return_id'] ?? 0), $cid]);
        $ret = $st->fetch();
        $fail = static function (string $m) use ($pdo): never { $pdo->rollBack(); acc_fail($m); };
        if (!$ret || $ret['status'] === 'Reversed') $fail('VAT return not found or already reversed.');
        if ($ret['voucher_id']) $fail('This return posted ' . $ret['return_no'] . '; reverse that voucher instead.');
        $later = $pdo->prepare("SELECT return_no FROM np_vat_return WHERE company_id = ? AND status <> 'Reversed' AND period_to > ? ORDER BY period_to LIMIT 1");
        $later->execute([$cid, $ret['period_to']]);
        if ($l = $later->fetchColumn()) $fail('Reverse the later return ' . $l . ' first.');
        $pdo->prepare('UPDATE np_voucher_line SET vat_return_id = NULL WHERE vat_return_id = ?')->execute([$ret['return_id']]);
        $pdo->prepare('UPDATE np_voucher SET vat_return_id = NULL WHERE vat_return_id = ? AND voucher_type <> \'TaxPayment\'')->execute([$ret['return_id']]);
        $pdo->prepare("UPDATE np_vat_return SET status = 'Reversed', notes = CONCAT(COALESCE(notes, ''), ?) WHERE return_id = ?")->execute([' Reopened: ' . $reason, $ret['return_id']]);
        acc_log($pdo, $company, 'vat_return', (int) $ret['return_id'], 'reverse', 'VAT return ' . $ret['return_no'] . ' reopened: ' . $reason, ['status' => $ret['status']], ['status' => 'Reversed'], true);
        $pdo->commit();
        acc_out(['message' => $ret['return_no'] . ' reopened. Its entries will be in the next return you file.']);
    }

    // ------------------------------------------------------------ withholding tax (v12)
    case 'tax.wht.code.save': {
        acc_need($pdo, 'tax.wht.manage');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $id = (int) ($_POST['wht_code_id'] ?? 0);
        $code = strtoupper(in_str('code', 20));
        $name = in_str('name', 100);
        $rate = in_amount($_POST['rate'] ?? 0);
        $authority = in_str('authority', 60) ?: 'FIRS';
        if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{0,19}$/', $code)) acc_fail('Enter a short code, e.g. CON, PROF, RENT.');
        if (mb_strlen($name) < 2) acc_fail('Enter the name, e.g. "Rent & hire".');
        if ($rate <= 0 || $rate > 50) acc_fail('The rate must be more than 0% and at most 50%.');
        $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_wht_code WHERE company_id = ? AND code = ? AND wht_code_id <> ?');
        $dupe->execute([$cid, $code, $id]);
        if ((int) $dupe->fetchColumn()) acc_fail('Code ' . $code . ' is already used.');
        $fields = [$code, $name, $rate, $authority, in_str('description', 255) ?: null];
        if ($id) {
            $old = tax_wht_codes($pdo, $cid)[$id] ?? null;
            if (!$old) acc_fail('WHT class not found.', 404);
            $pdo->prepare('UPDATE np_wht_code SET code = ?, name = ?, rate = ?, authority = ?, description = ? WHERE wht_code_id = ?')->execute(array_merge($fields, [$id]));
            acc_log($pdo, $company, 'wht_code', $id, 'update', 'WHT class ' . $code . ' updated', ['rate' => (float) $old['rate'], 'name' => $old['name']], ['rate' => $rate, 'name' => $name], (float) $old['rate'] !== $rate);
            acc_out(['message' => $name . ' updated. Payments already posted keep the rate they were made at.']);
        }
        $pdo->prepare('INSERT INTO np_wht_code (company_id, code, name, rate, authority, description) VALUES (?, ?, ?, ?, ?, ?)')->execute(array_merge([$cid], $fields));
        acc_log($pdo, $company, 'wht_code', (int) $pdo->lastInsertId(), 'create', 'WHT class ' . $code . ' (' . $rate . '%) added');
        acc_out(['message' => $name . ' added.']);
    }

    case 'tax.wht.code.toggle': {
        acc_need($pdo, 'tax.wht.manage');
        $company = acc_need_company_row($pdo);
        $w = tax_wht_codes($pdo, (int) $company['company_id'])[(int) ($_POST['wht_code_id'] ?? 0)] ?? null;
        if (!$w) acc_fail('WHT class not found.', 404);
        $new = (int) $w['is_active'] === 1 ? 0 : 1;
        $pdo->prepare('UPDATE np_wht_code SET is_active = ? WHERE wht_code_id = ?')->execute([$new, $w['wht_code_id']]);
        if (!$new) $pdo->prepare('UPDATE np_supplier SET wht_code_id = NULL WHERE wht_code_id = ?')->execute([$w['wht_code_id']]);
        acc_log($pdo, $company, 'wht_code', (int) $w['wht_code_id'], $new ? 'activate' : 'deactivate', 'WHT class ' . $w['code'] . ($new ? ' activated' : ' deactivated'));
        acc_out(['message' => $w['name'] . ($new ? ' is active again.' : ' is now inactive.')]);
    }

    case 'tax.wht.remit': {
        // Pay the withholding tax deducted from suppliers to the tax office, marking each deduction remitted.
        acc_need($pdo, 'tax.payments.post');
        $company = acc_need_company_row($pdo);
        $cid = (int) $company['company_id'];
        $date = in_date('voucher_date', $company);
        $from = tax_paid_from($pdo, $cid);
        $token = acc_post_token($pdo, $cid);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['payment_id'] ?? [])))));
        if (!$ids) acc_fail('Tick the deductions you are paying.');
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT v.voucher_id, v.voucher_no, v.voucher_date, v.wht_amount, v.status, v.wht_remit_voucher_id, COALESCE(w.authority, 'FIRS') AS authority
            FROM np_voucher v LEFT JOIN np_wht_code w ON w.wht_code_id = v.wht_code_id WHERE v.company_id = ? AND v.voucher_type = 'Payment' AND v.wht_amount > 0 AND v.voucher_id IN (" . implode(',', $ids) . ') FOR UPDATE');
        $st->execute([$cid]);
        $rows = $st->fetchAll();
        $fail = static function (string $m) use ($pdo): never { $pdo->rollBack(); acc_fail($m); };
        if (count($rows) !== count($ids)) $fail('A deduction was not found. Reload and try again.');
        foreach ($rows as $r) {
            if ($r['status'] !== 'Posted' || $r['wht_remit_voucher_id']) $fail($r['voucher_no'] . ' is reversed or already remitted. Reload and try again.');
            if ($r['voucher_date'] > $date) $fail('The remittance cannot be dated before ' . $r['voucher_no'] . ' (' . acc_date($r['voucher_date']) . ').');
        }
        $auth = array_unique(array_column($rows, 'authority'));
        if (count($auth) > 1) $fail('These deductions are paid to different tax offices (' . implode(', ', $auth) . '). Remit each one separately.');
        $amount = round(array_sum(array_column($rows, 'wht_amount')), 2);
        $wht = acc_system_account($pdo, $cid, 'wht_payable');
        if (!$wht) $fail('The built-in WHT Payable ledger is missing.');
        $no = acc_next_number($pdo, $cid, 'tax_payment', 'TP-');
        $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, reference, narration, total, payment_mode, tax_kind, post_token, created_by) VALUES (?, 'TaxPayment', ?, ?, ?, ?, ?, 'Cash', 'WHT', ?, ?)")
            ->execute([$cid, $no, $date, in_str('reference', 100) ?: null, 'WHT remitted to ' . $auth[0] . ': ' . count($rows) . ' deduction' . (count($rows) === 1 ? '' : 's'), $amount, $token, $staff]);
        $vid = (int) $pdo->lastInsertId();
        acc_post_lines($pdo, $cid, $vid, [[(int) $wht['account_id'], $amount, 0, 'WHT remitted, ' . $no], [(int) $from['account_id'], 0, $amount, 'WHT to ' . $auth[0]]]);
        $pdo->prepare('UPDATE np_voucher SET wht_remit_voucher_id = ? WHERE voucher_id IN (' . implode(',', $ids) . ')')->execute([$vid]);
        acc_log($pdo, $company, 'voucher', $vid, 'post', 'WHT remittance ' . $no . ' to ' . $auth[0] . ' from ' . $from['name'], null, ['amount' => $amount, 'payments' => array_column($rows, 'voucher_no')]);
        $pdo->commit();
        acc_out(['message' => 'WHT remittance ' . $no . ' posted: ' . acc_money($amount, $company['currency_symbol']) . ' for ' . count($rows) . ' deduction' . (count($rows) === 1 ? '' : 's') . '.', 'voucher_id' => $vid]);
    }
}

<?php

declare(strict_types=1);

/*
 * NextPrime Accounting: JSON endpoint (2026-10-16). POST task=... with csrf_token. Every write runs in a transaction;
 * vouchers post balanced lines via acc_post_lines(). Posting rules:
 *   Sales invoice  Dr Customer (total) | Dr Discount Allowed (discount) | Cr Sales (subtotal) | Cr VAT Output (tax)
 *   Receipt        Dr Cash/Bank (amount) | Cr Customer (amount), optionally allocated to open invoices
 *   Journal        free balanced lines (at least two)
 *   Cash sale      the invoice above plus, in the same transaction, a receipt Dr Cash/Bank | Cr Customer fully allocated
 * Controls (v2): reversal instead of cancel (a Reversal voucher RX- posts the swapped lines; the original keeps its lines
 * and becomes Reversed); post_token makes each form post once; nothing may be dated on or before the company's
 * locked_until; users only reach companies they may open (acc_company / acc_can_open_company).
 * Permissions (v4): every write checks its action permission (module.resource.action, e.g. sales.invoices.post), not
 * just the page. Tasks of the other modules (inv., proc., bank., backup.) are handled by their own files, below.
 */

require_once __DIR__ . '/acc_lib.php';
require_once __DIR__ . '/../procurement/proc_lib.php'; // includes inventory/inv_lib.php
require_once __DIR__ . '/../sales/sales_lib.php';

require_auth();
verify_csrf_token();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$task = (string) ($_POST['task'] ?? '');
$staff = (string) current_staff_id();

function acc_out(array $payload, int $status = 200): never
{
    $payload['status'] ??= 'success';
    $payload['csrf'] = csrf_token();
    json_response($payload, $status);
}

function acc_fail(string $message, int $status = 422): never
{
    acc_out(['status' => 'error', 'message' => $message], $status);
}

/** Stops unless the user holds the action permission, e.g. acc_need($pdo, 'sales.invoices.post'). */
function acc_need(PDO $pdo, string $permissionKey): void
{
    if (!acc_allowed($pdo, $permissionKey)) {
        acc_fail('You do not have permission for this action (' . $permissionKey . '). Ask an administrator to grant it in Create Role.', 403);
    }
}

function acc_need_company_row(PDO $pdo): array
{
    $company = acc_company($pdo);
    if (!$company) {
        $locked = acc_locked_company();
        if ($locked) {
            acc_fail($locked['name'] . ' is locked. Enter its company password to continue.', 423);
        }
        acc_fail('Create a company first.');
    }
    return $company;
}

function in_str(string $key, int $max = 255): string
{
    return mb_substr(trim((string) ($_POST[$key] ?? '')), 0, $max);
}

function in_amount(mixed $value): float
{
    $clean = str_replace([',', ' '], '', trim((string) $value));
    return is_numeric($clean) ? round((float) $clean, 2) : 0.0;
}

function in_date(string $key, array $company, bool $required = true): ?string
{
    $value = acc_valid_date(trim((string) ($_POST[$key] ?? '')));
    if ($value === null) {
        if ($required) {
            acc_fail('Enter a valid date.');
        }
        return null;
    }
    if ($value < $company['books_begin']) {
        acc_fail('The date is before the books begin (' . acc_date($company['books_begin']) . ').');
    }
    if (!empty($company['locked_until']) && $value <= $company['locked_until']) {
        acc_fail('The books are closed up to ' . acc_date($company['locked_until']) . '. Choose a later date, or ask an administrator to reopen the period.');
    }
    if ($value > date('Y-m-d', strtotime('+1 year'))) {
        acc_fail('The date is too far in the future.');
    }
    return $value;
}

/** One-time token from the form; a voucher already posted with it means this submission was a repeat. */
function acc_post_token(PDO $pdo, int $companyId): string
{
    $token = trim((string) ($_POST['post_token'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $token)) {
        acc_fail('This form is out of date. Reload the page and try again.');
    }
    $stmt = $pdo->prepare('SELECT voucher_no FROM np_voucher WHERE company_id = ? AND post_token = ?');
    $stmt->execute([$companyId, $token]);
    $no = $stmt->fetchColumn();
    if ($no !== false) {
        acc_fail('Already posted as ' . $no . '. The same entry was not posted twice.', 409);
    }
    return $token;
}

/** The same one-time token for stock and purchase documents (orders, goods receipts, transfers, counts). */
function acc_doc_token(PDO $pdo, int $companyId, string $table, string $numberColumn): string
{
    $token = trim((string) ($_POST['post_token'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9-]{16,64}$/', $token)) {
        acc_fail('This form is out of date. Reload the page and try again.');
    }
    $tables = ['np_purchase_order' => 'po_no', 'np_grn' => 'grn_no', 'np_stock_transfer' => 'transfer_no', 'np_stock_adjustment' => 'adjustment_no'];
    if (($tables[$table] ?? null) !== $numberColumn) {
        throw new LogicException('Unknown document table');
    }
    $stmt = $pdo->prepare("SELECT $numberColumn FROM $table WHERE company_id = ? AND post_token = ?");
    $stmt->execute([$companyId, $token]);
    $no = $stmt->fetchColumn();
    if ($no !== false) {
        acc_fail('Already saved as ' . $no . '. The same entry was not saved twice.', 409);
    }
    return $token;
}

/** Line arrays from the form, e.g. in_lines(['item_id', 'qty', 'rate']) => [[item_id, qty, rate], ...] keyed by row. */
function in_lines(array $fields): array
{
    $cols = [];
    foreach ($fields as $field) {
        $cols[$field] = (array) ($_POST[$field] ?? []);
    }
    $rows = [];
    foreach (array_keys($cols[$fields[0]]) as $i) {
        $row = [];
        foreach ($fields as $field) {
            $row[$field] = $cols[$field][$i] ?? '';
        }
        $rows[] = $row;
    }
    return $rows;
}

function in_qty(mixed $value): float
{
    $clean = str_replace([',', ' '], '', trim((string) $value));
    return is_numeric($clean) ? round((float) $clean, 3) : 0.0;
}

function acc_account_in_company(PDO $pdo, int $companyId, int $accountId, bool $mustBeActive = true): array
{
    $stmt = $pdo->prepare('SELECT a.*, g.name AS group_name FROM np_account a JOIN np_account_group g ON g.group_id = a.group_id WHERE a.account_id = ? AND a.company_id = ?');
    $stmt->execute([$accountId, $companyId]);
    $row = $stmt->fetch();
    if (!$row || ($mustBeActive && (int) $row['is_active'] !== 1)) {
        acc_fail('Choose a valid, active account.');
    }
    return $row;
}

function acc_customer_in_company(PDO $pdo, int $companyId, int $customerId): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_customer WHERE customer_id = ? AND company_id = ?');
    $stmt->execute([$customerId, $companyId]);
    $row = $stmt->fetch();
    if (!$row) {
        acc_fail('Choose a valid customer.');
    }
    return $row;
}

try {
    // Other modules keep their tasks in their own files; each ends with "Unknown action" for tasks it does not know.
    $moduleFiles = ['inv.' => '/../inventory/inv_actions.php', 'proc.' => '/../procurement/proc_actions.php', 'bank.' => '/../banking/bank_actions.php', 'backup.' => '/../data/backup_actions.php', 'sales.' => '/../sales/sales_actions.php', 'tax.' => '/../tax/tax_actions.php', 'rpt.' => '/../reports/rpt_actions.php', 'ana.' => '/../analytics/ana_actions.php', 'ctl.' => '/../control/ctl_actions.php', 'xfer.' => '/../data/xfer_actions.php', 'mail.' => '/../control/mail_actions.php'];
    foreach ($moduleFiles as $prefix => $file) {
        if (str_starts_with($task, $prefix)) {
            require __DIR__ . $file;
            acc_fail('Unknown action.', 400);
        }
    }

    switch ($task) {

        // ------------------------------------------------------------ company
        case 'company.save': {
            acc_need($pdo, 'company.profiles.manage');
            $id = (int) ($_POST['company_id'] ?? 0);
            $name = in_str('name', 150);
            $currency = strtoupper(in_str('currency_code', 3));
            $fyStart = acc_valid_date(in_str('fy_start', 10));
            $booksBegin = acc_valid_date(in_str('books_begin', 10));
            $vat = in_amount($_POST['vat_rate'] ?? '0');
            $lockRaw = in_str('locked_until', 10);
            $lock = $lockRaw === '' ? null : acc_valid_date($lockRaw);
            if ($lockRaw !== '' && $lock === null) acc_fail('Enter a valid lock date, or leave it blank.');

            if (mb_strlen($name) < 2) acc_fail('Enter the company name.');
            if (!isset(ACC_CURRENCIES[$currency])) acc_fail('Choose a currency.');
            if (!$fyStart || !$booksBegin) acc_fail('Enter the financial year start and the books beginning date.');
            if ($booksBegin < $fyStart) acc_fail('Books cannot begin before the financial year starts.');
            if ($vat < 0 || $vat > 50) acc_fail('VAT rate must be between 0 and 50%.');
            $email = in_str('email', 150);
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) acc_fail('Enter a valid email address.');
            $website = in_str('website', 150);
            if ($website !== '' && !preg_match('~^(https?://)?[a-z0-9.-]+\.[a-z]{2,}(/\S*)?$~i', $website)) acc_fail('Enter a valid website, e.g. www.example.com.');
            $decimals = (int) ($_POST['decimal_places'] ?? 2);
            $wordsDecimals = (int) ($_POST['words_decimal_places'] ?? 2);
            if (!in_array($decimals, [0, 1, 2], true) || !in_array($wordsDecimals, [0, 1, 2], true)) acc_fail('Decimal places can be 0, 1 or 2.');
            $formal = in_str('currency_formal_name', 40);
            if ($formal === '') acc_fail('Enter the formal name of the currency, e.g. Naira.');
            $yes = static fn (string $k): int => ($_POST[$k] ?? '0') === '1' ? 1 : 0;

            $fields = [
                'name' => $name, 'legal_name' => in_str('legal_name', 200) ?: null, 'mailing_name' => in_str('mailing_name', 200) ?: null,
                'address' => in_str('address') ?: null, 'city' => in_str('city', 100) ?: null, 'state' => in_str('state', 100) ?: null,
                'country' => in_str('country', 100) ?: 'Nigeria', 'pincode' => in_str('pincode', 20) ?: null,
                'phone' => in_str('phone', 40) ?: null, 'mobile' => in_str('mobile', 40) ?: null, 'fax' => in_str('fax', 40) ?: null,
                'email' => $email ?: null, 'website' => $website ?: null, 'tax_id' => in_str('tax_id', 60) ?: null,
                'currency_code' => $currency, 'currency_symbol' => ACC_CURRENCIES[$currency], 'currency_formal_name' => $formal,
                'currency_suffix' => $yes('currency_suffix'), 'currency_space' => $yes('currency_space'), 'show_millions' => $yes('show_millions'),
                'decimal_places' => $decimals, 'decimal_word' => in_str('decimal_word', 20) ?: 'Kobo', 'words_decimal_places' => $wordsDecimals,
                'vat_rate' => $vat, 'fy_start' => $fyStart, 'books_begin' => $booksBegin, 'locked_until' => $lock,
                'uac_enabled' => $yes('uac_enabled'), 'edit_log_enabled' => $yes('edit_log_enabled'),
                'allow_self_approval' => $yes('allow_self_approval'), 'allow_negative_stock' => $yes('allow_negative_stock'),
                'so_auto_approve_limit' => max(0, in_amount($_POST['so_auto_approve_limit'] ?? 0)),
            ];
            foreach (['po_auto_approve_limit', 'req_auto_approve_limit'] as $lim) {
                if (isset($_POST[$lim])) $fields[$lim] = max(0, in_amount($_POST[$lim]));
            }
            if ($lock !== null && $lock < $booksBegin) acc_fail('The lock date cannot be before the books begin.');
            if ($lock !== null && $lock > date('Y-m-d')) acc_fail('The lock date cannot be in the future.');

            // Company password (like TallyVault). New password: 6+ characters, typed twice. Changing or removing an
            // existing one needs the current password.
            $vaultOn = $yes('vault_enabled');
            $newPass = (string) ($_POST['vault_password'] ?? '');
            $newPass2 = (string) ($_POST['vault_password_confirm'] ?? '');
            $currentPass = (string) ($_POST['vault_current'] ?? '');
            if ($newPass !== '' && (mb_strlen($newPass) < 6 || $newPass !== $newPass2)) acc_fail('The company password must be at least 6 characters and typed the same twice.');

            $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_company WHERE name = ? AND company_id <> ?');
            $dupe->execute([$name, $id]);
            if ((int) $dupe->fetchColumn() > 0) acc_fail('A company with this name already exists.');

            $pdo->beginTransaction();
            if ($id > 0) {
                $st = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ? FOR UPDATE');
                $st->execute([$id]);
                $old = $st->fetch();
                if (!$old || !acc_can_open_company($pdo, $old)) {
                    $pdo->rollBack();
                    acc_fail('Company not found.', 404);
                }
                if (!acc_company_unlocked($old)) {
                    $pdo->rollBack();
                    acc_fail($old['name'] . ' is locked. Unlock it before changing its settings.', 423);
                }
                $first = $pdo->prepare('SELECT MIN(voucher_date) FROM np_voucher WHERE company_id = ?');
                $first->execute([$id]);
                $earliest = $first->fetchColumn();
                if ($earliest && $booksBegin > $earliest) {
                    $pdo->rollBack();
                    acc_fail('Books cannot begin after the first voucher (' . acc_date((string) $earliest) . ').');
                }
                if ((string) ($old['locked_until'] ?? '') !== (string) ($lock ?? '') && !acc_allowed($pdo, 'company.periods.close')) {
                    $pdo->rollBack();
                    acc_fail('Closing or reopening a period needs the "Close or reopen a period" permission (company.periods.close).', 403);
                }
                $hadVault = (int) $old['vault_enabled'] === 1;
                if ($hadVault && (!$vaultOn || $newPass !== '') && !password_verify($currentPass, (string) $old['vault_hash'])) {
                    $pdo->rollBack();
                    acc_fail('Enter the current company password to change or remove it.');
                }
                if ($vaultOn && !$hadVault && $newPass === '') {
                    $pdo->rollBack();
                    acc_fail('Set a company password (6+ characters) to turn the vault on.');
                }
                $fields['vault_enabled'] = $vaultOn;
                $fields['vault_hash'] = $vaultOn ? ($newPass !== '' ? password_hash($newPass, PASSWORD_DEFAULT) : $old['vault_hash']) : null;
                $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($fields)));
                $pdo->prepare("UPDATE np_company SET $set WHERE company_id = :id")->execute($fields + ['id' => $id]);
                if (abs((float) $old['vat_rate'] - $vat) > 0.001) {
                    // The standard VAT tax code follows the company VAT rate when it still had the old rate.
                    $pdo->prepare("UPDATE np_tax_code SET rate = ?, name = ? WHERE company_id = ? AND code = 'VAT' AND ABS(rate - ?) < 0.001")
                        ->execute([$vat, 'VAT ' . rtrim(rtrim(number_format($vat, 2), '0'), '.') . '%', $id, (float) $old['vat_rate']]);
                }

                // Edit log: list what changed. Switching the log off is itself recorded (forced) before it stops.
                $changed = [];
                $before = [];
                $after = [];
                foreach ($fields as $k => $v) {
                    if ($k === 'vault_hash') continue;
                    $was = $old[$k] ?? null;
                    $same = is_numeric($was) && is_numeric($v) ? (float) $was == (float) $v : (string) ($was ?? '') === (string) ($v ?? '');
                    if (!$same) {
                        $changed[] = $k;
                        $before[$k] = $old[$k];
                        $after[$k] = $v;
                    }
                }
                if ($vaultOn && $newPass !== '') $changed[] = 'company password';
                $logCompany = $old;
                $logCompany['edit_log_enabled'] = max((int) $old['edit_log_enabled'], $fields['edit_log_enabled']);
                if ($changed) acc_log($pdo, $logCompany, 'company', $id, 'update', 'Company settings changed: ' . implode(', ', $changed), $before, $after);
                $pdo->commit();
                if ($vaultOn) $_SESSION['np_unlocked'][$id] = true;
                acc_out(['message' => $name . ' updated.' . ($changed ? '' : ' Nothing had changed.')]);
            }

            if ($vaultOn && $newPass === '') {
                $pdo->rollBack();
                acc_fail('Set a company password (6+ characters) or turn the company password off.');
            }
            if ($lock !== null && !acc_allowed($pdo, 'company.periods.close')) {
                $pdo->rollBack();
                acc_fail('Closing a period needs the "Close or reopen a period" permission (company.periods.close). Leave the date blank.', 403);
            }
            $fields['vault_enabled'] = $vaultOn;
            $fields['vault_hash'] = $vaultOn ? password_hash($newPass, PASSWORD_DEFAULT) : null;
            $cols = array_keys($fields);
            $stmt = $pdo->prepare('INSERT INTO np_company (' . implode(', ', $cols) . ', created_by) VALUES (:' . implode(', :', $cols) . ', :created_by)');
            $stmt->execute($fields + ['created_by' => $staff]);
            $newId = (int) $pdo->lastInsertId();
            acc_seed_company($pdo, $newId, $staff);
            acc_log($pdo, ['company_id' => $newId] + $fields, 'company', $newId, 'create', 'Company "' . $name . '" created with the standard chart of accounts', null, $fields);
            $pdo->commit();
            $_SESSION['np_company_id'] = $newId;
            if ($vaultOn) $_SESSION['np_unlocked'][$newId] = true;
            acc_out(['message' => $name . ' is ready, with a standard chart of accounts.', 'company_id' => $newId]);
        }

        case 'company.switch': {
            if (!acc_can_any($pdo)) acc_fail('You do not have permission for this action.', 403);
            $id = (int) ($_POST['company_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ? AND is_active = 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row || !acc_can_open_company($pdo, $row)) acc_fail('Company not found.', 404);
            $_SESSION['np_company_id'] = $id;
            acc_out(['message' => 'Now working in ' . $row['name'] . '.' . (acc_company_unlocked($row) ? '' : ' Enter its company password to open the books.'), 'locked' => !acc_company_unlocked($row)]);
        }

        case 'company.unlock': {
            // Company password check, limited to 5 wrong tries per company per 10 minutes for this sign-in.
            if (!acc_can_any($pdo)) acc_fail('You do not have permission for this action.', 403);
            $id = (int) ($_POST['company_id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ? AND is_active = 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!$row || !acc_can_open_company($pdo, $row)) acc_fail('Company not found.', 404);
            if ((int) $row['vault_enabled'] !== 1) {
                $_SESSION['np_company_id'] = $id;
                acc_out(['message' => $row['name'] . ' has no company password.']);
            }
            $tries = $_SESSION['np_vault_fail'][$id] ?? ['n' => 0, 'since' => time()];
            if (time() - $tries['since'] > 600) $tries = ['n' => 0, 'since' => time()];
            if ($tries['n'] >= 5) acc_fail('Too many wrong passwords. Try again in ' . max(1, (int) ceil((600 - (time() - $tries['since'])) / 60)) . ' minutes.', 429);
            if (!password_verify((string) ($_POST['vault_password'] ?? ''), (string) $row['vault_hash'])) {
                $tries['n']++;
                $_SESSION['np_vault_fail'][$id] = $tries;
                acc_log($pdo, $row, 'company', $id, 'unlock_failed', 'Wrong company password entered (' . $tries['n'] . ' of 5)');
                acc_fail('That company password is not correct.' . ($tries['n'] >= 3 ? ' ' . (5 - $tries['n']) . ' tries left.' : ''), 401);
            }
            unset($_SESSION['np_vault_fail'][$id]);
            $_SESSION['np_unlocked'][$id] = true;
            $_SESSION['np_company_id'] = $id;
            acc_log($pdo, $row, 'company', $id, 'unlock', 'Company unlocked with its password');
            acc_out(['message' => $row['name'] . ' is unlocked for this sign-in.']);
        }

        case 'company.lock': {
            $id = (int) ($_POST['company_id'] ?? 0);
            unset($_SESSION['np_unlocked'][$id]);
            acc_out(['message' => 'Locked. The company password is needed to open it again.']);
        }

        case 'company.access': {
            acc_need($pdo, 'security.assignments.manage');
            $id = (int) ($_POST['company_id'] ?? 0);
            $staffId = in_str('staff_id', 15);
            $grant = ($_POST['grant'] ?? '1') === '1';
            $c = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ?');
            $c->execute([$id]);
            $crow = $c->fetch();
            if (!$crow) acc_fail('Company not found.', 404);
            $cname = $crow['name'];
            $st = $pdo->prepare('SELECT staffname FROM staff WHERE staffID = ?');
            $st->execute([$staffId]);
            $sname = $st->fetchColumn();
            if ($sname === false) acc_fail('Choose a staff member.');
            if ($grant) {
                $pdo->prepare('INSERT IGNORE INTO np_company_access (company_id, staff_id, granted_by) VALUES (?, ?, ?)')->execute([$id, $staffId, $staff]);
                acc_log($pdo, $crow, 'access', null, 'grant', $sname . ' (' . $staffId . ') may now open the company', null, ['staff_id' => $staffId]);
                acc_out(['message' => $sname . ' can now open ' . $cname . '.']);
            }
            $pdo->prepare('DELETE FROM np_company_access WHERE company_id = ? AND staff_id = ?')->execute([$id, $staffId]);
            acc_log($pdo, $crow, 'access', null, 'revoke', $sname . ' (' . $staffId . ') may no longer open the company', ['staff_id' => $staffId], null);
            acc_out(['message' => $sname . ' can no longer open ' . $cname . '.']);
        }

        // ------------------------------------------------------------ chart of accounts
        case 'group.save': {
            acc_need($pdo, 'finance.accounts.manage');
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $name = in_str('name', 120);
            $parentId = (int) ($_POST['parent_id'] ?? 0);
            if (mb_strlen($name) < 2) acc_fail('Enter the group name.');
            $groups = acc_groups($pdo, $cid);
            if (!isset($groups[$parentId])) acc_fail('Choose the parent group.');
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM np_account_group WHERE company_id = ? AND name = ?');
            $stmt->execute([$cid, $name]);
            if ((int) $stmt->fetchColumn() > 0) acc_fail('A group with this name already exists.');
            $pdo->prepare('INSERT INTO np_account_group (company_id, name, parent_id, nature, sort_order) VALUES (?, ?, ?, ?, ?)')
                ->execute([$cid, $name, $parentId, $groups[$parentId]['nature'], (int) $groups[$parentId]['sort_order']]);
            acc_log($pdo, $company, 'group', (int) $pdo->lastInsertId(), 'create', 'Group "' . $name . '" added under ' . $groups[$parentId]['name'], null, ['name' => $name, 'parent' => $groups[$parentId]['name']]);
            acc_out(['message' => 'Group "' . $name . '" added under ' . $groups[$parentId]['name'] . '.']);
        }

        case 'account.next_code': {
            acc_need($pdo, 'finance.accounts.manage');
            $company = acc_need_company_row($pdo);
            $groups = acc_groups($pdo, (int) $company['company_id']);
            $groupId = (int) ($_POST['group_id'] ?? 0);
            if (!isset($groups[$groupId])) acc_fail('Choose a group.');
            acc_out(['code' => acc_next_account_code($pdo, (int) $company['company_id'], (string) $groups[$groupId]['nature'])]);
        }

        case 'account.save': {
            acc_need($pdo, 'finance.accounts.manage');
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $id = (int) ($_POST['account_id'] ?? 0);
            $name = in_str('name', 150);
            $code = strtoupper(in_str('code', 20));
            $groupId = (int) ($_POST['group_id'] ?? 0);
            $opening = in_amount($_POST['opening_balance'] ?? '0');
            $openingType = ($_POST['opening_type'] ?? 'Dr') === 'Cr' ? 'Cr' : 'Dr';
            $groups = acc_groups($pdo, $cid);

            if (mb_strlen($name) < 2) acc_fail('Enter the ledger name.');
            if (!preg_match('/^[A-Z0-9][A-Z0-9\-\/.]{0,19}$/', $code)) acc_fail('Use a short code of letters, numbers or dashes.');
            if (!isset($groups[$groupId])) acc_fail('Choose the group.');
            if ($opening < 0) acc_fail('Opening balance cannot be negative; choose Dr or Cr instead.');

            $sundry = acc_group_id_by_name($pdo, $cid, 'Sundry Debtors');
            $dupe = $pdo->prepare('SELECT SUM(code = ?), SUM(name = ?) FROM np_account WHERE company_id = ? AND account_id <> ?');
            $dupe->execute([$code, $name, $cid, $id]);
            [$codeTaken, $nameTaken] = array_map('intval', $dupe->fetch(PDO::FETCH_NUM));
            if ($codeTaken) acc_fail('Code ' . $code . ' is already used.');
            if ($nameTaken) acc_fail('A ledger called "' . $name . '" already exists.');

            if ($id > 0) {
                $acc = acc_account_in_company($pdo, $cid, $id, false);
                $isCustomer = $pdo->prepare('SELECT COUNT(*) FROM np_customer WHERE account_id = ?');
                $isCustomer->execute([$id]);
                if ((int) $isCustomer->fetchColumn() > 0) acc_fail('This is a customer ledger. Edit it in Setup & Master Data > Customers.');
                $isSupplier = $pdo->prepare('SELECT COUNT(*) FROM np_supplier WHERE account_id = ?');
                $isSupplier->execute([$id]);
                if ((int) $isSupplier->fetchColumn() > 0) acc_fail('This is a supplier ledger. Edit it in Setup & Master Data > Suppliers.');
                if ($acc['system_key'] && (int) $acc['group_id'] !== $groupId) acc_fail('Built-in ledgers keep their group.');
                if ($groupId === $sundry) acc_fail('Customer ledgers are created in Setup & Master Data > Customers.');
                $pdo->prepare('UPDATE np_account SET name = ?, code = ?, group_id = ?, opening_balance = ?, opening_type = ?, description = ? WHERE account_id = ?')
                    ->execute([$name, $code, $groupId, $opening, $openingType, in_str('description') ?: null, $id]);
                acc_log($pdo, $company, 'ledger', $id, 'update', 'Ledger "' . $acc['name'] . '" updated',
                    array_intersect_key($acc, array_flip(['name', 'code', 'group_id', 'opening_balance', 'opening_type', 'description'])),
                    ['name' => $name, 'code' => $code, 'group_id' => $groupId, 'opening_balance' => $opening, 'opening_type' => $openingType, 'description' => in_str('description') ?: null]);
                acc_out(['message' => 'Ledger "' . $name . '" updated.']);
            }

            if ($groupId === $sundry) acc_fail('Customer ledgers are created in Setup & Master Data > Customers.');
            $pdo->prepare('INSERT INTO np_account (company_id, group_id, code, name, opening_balance, opening_type, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$cid, $groupId, $code, $name, $opening, $openingType, in_str('description') ?: null, $staff]);
            acc_log($pdo, $company, 'ledger', (int) $pdo->lastInsertId(), 'create', 'Ledger "' . $name . '" (' . $code . ') created', null, ['name' => $name, 'code' => $code, 'group_id' => $groupId, 'opening_balance' => $opening, 'opening_type' => $openingType]);
            acc_out(['message' => 'Ledger "' . $name . '" created.']);
        }

        case 'account.toggle': {
            acc_need($pdo, 'finance.accounts.manage');
            $company = acc_need_company_row($pdo);
            $acc = acc_account_in_company($pdo, (int) $company['company_id'], (int) ($_POST['account_id'] ?? 0), false);
            if ($acc['system_key']) acc_fail('Built-in ledgers cannot be deactivated.');
            $new = (int) $acc['is_active'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE np_account SET is_active = ? WHERE account_id = ?')->execute([$new, $acc['account_id']]);
            acc_log($pdo, $company, 'ledger', (int) $acc['account_id'], $new ? 'activate' : 'deactivate', 'Ledger "' . $acc['name'] . '" ' . ($new ? 'activated' : 'deactivated'));
            acc_out(['message' => $acc['name'] . ($new ? ' is active again.' : ' is now inactive. It stays in reports but cannot be used on new vouchers.')]);
        }

        case 'account.statement': {
            if (!acc_can_any($pdo)) acc_fail('You do not have permission for this action.', 403);
            $company = acc_need_company_row($pdo);
            $from = acc_valid_date(in_str('from', 10)) ?? acc_fy_start_for($company, date('Y-m-d'));
            $to = acc_valid_date(in_str('to', 10)) ?? date('Y-m-d');
            $statement = acc_statement($pdo, (int) $company['company_id'], (int) ($_POST['account_id'] ?? 0), $from, $to);
            if (!$statement) acc_fail('Ledger not found.');
            acc_out(['statement' => $statement, 'from' => $from, 'to' => $to, 'symbol' => $company['currency_symbol']]);
        }

        // ------------------------------------------------------------ customers
        case 'customer.save': {
            acc_need($pdo, 'sales.customers.manage');
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $id = (int) ($_POST['customer_id'] ?? 0);
            $name = in_str('name', 150);
            $email = in_str('email', 150);
            $opening = in_amount($_POST['opening_balance'] ?? '0');
            $openingType = ($_POST['opening_type'] ?? 'Dr') === 'Cr' ? 'Cr' : 'Dr';
            $creditLimit = in_amount($_POST['credit_limit'] ?? '0');
            $creditDays = (int) ($_POST['credit_days'] ?? 0);

            if (mb_strlen($name) < 2) acc_fail('Enter the customer name.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) acc_fail('Enter a valid email address.');
            if ($opening < 0 || $creditLimit < 0) acc_fail('Amounts cannot be negative.');
            if ($creditDays < 0 || $creditDays > 365) acc_fail('Credit days must be between 0 and 365.');
            $priceListId = (int) ($_POST['price_list_id'] ?? 0) ?: null;
            if ($priceListId) {
                $pl = $pdo->prepare('SELECT COUNT(*) FROM np_price_list WHERE price_list_id = ? AND company_id = ? AND is_active = 1');
                $pl->execute([$priceListId, $cid]);
                if (!(int) $pl->fetchColumn()) acc_fail('Choose an active price list, or "Standard prices".');
            }
            $taxCodeId = (int) ($_POST['tax_code_id'] ?? 0) ?: null;
            if ($taxCodeId && !isset(acc_tax_codes($pdo, $cid)[$taxCodeId])) acc_fail('Choose an active tax profile.');
            $creditControl = ($_POST['credit_control'] ?? 'Warn') === 'Block' ? 'Block' : 'Warn';

            $dupe = $pdo->prepare('SELECT COUNT(*) FROM np_account WHERE company_id = ? AND name = ? AND account_id <> COALESCE((SELECT account_id FROM np_customer WHERE customer_id = ?), 0)');
            $dupe->execute([$cid, $name, $id]);
            if ((int) $dupe->fetchColumn() > 0) acc_fail('A ledger or customer called "' . $name . '" already exists.');

            $fields = [
                'name' => $name, 'contact_person' => in_str('contact_person', 120) ?: null, 'phone' => in_str('phone', 40) ?: null,
                'email' => $email ?: null, 'address' => in_str('address') ?: null, 'city' => in_str('city', 100) ?: null,
                'state' => in_str('state', 100) ?: null, 'tax_id' => in_str('tax_id', 60) ?: null,
                'credit_limit' => $creditLimit, 'credit_days' => $creditDays,
                'price_list_id' => $priceListId, 'tax_code_id' => $taxCodeId, 'credit_control' => $creditControl,
            ];

            $pdo->beginTransaction();
            if ($id > 0) {
                $customer = acc_customer_in_company($pdo, $cid, $id);
                $set = implode(', ', array_map(static fn ($k) => "$k = :$k", array_keys($fields)));
                $pdo->prepare("UPDATE np_customer SET $set WHERE customer_id = :id")->execute($fields + ['id' => $id]);
                $pdo->prepare('UPDATE np_account SET name = ?, opening_balance = ?, opening_type = ? WHERE account_id = ?')
                    ->execute([$name, $opening, $openingType, $customer['account_id']]);
                acc_log($pdo, $company, 'customer', $id, 'update', 'Customer "' . $customer['name'] . '" updated', array_intersect_key($customer, $fields), $fields);
                $pdo->commit();
                acc_out(['message' => $name . ' updated.']);
            }

            $sundry = acc_group_id_by_name($pdo, $cid, 'Sundry Debtors');
            if ($sundry === null) {
                $pdo->rollBack();
                acc_fail('The Sundry Debtors group is missing from the chart of accounts.');
            }
            $code = acc_next_number($pdo, $cid, 'customer', 'C');
            $pdo->prepare('INSERT INTO np_account (company_id, group_id, code, name, opening_balance, opening_type, description, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$cid, $sundry, $code, $name, $opening, $openingType, 'Customer ledger', $staff]);
            $accountId = (int) $pdo->lastInsertId();
            $cols = array_keys($fields);
            $pdo->prepare('INSERT INTO np_customer (company_id, account_id, code, ' . implode(', ', $cols) . ', created_by) VALUES (:company_id, :account_id, :code, :' . implode(', :', $cols) . ', :created_by)')
                ->execute($fields + ['company_id' => $cid, 'account_id' => $accountId, 'code' => $code, 'created_by' => $staff]);
            acc_log($pdo, $company, 'customer', (int) $pdo->lastInsertId(), 'create', 'Customer "' . $name . '" added as ' . $code, null, $fields + ['opening_balance' => $opening, 'opening_type' => $openingType]);
            $pdo->commit();
            acc_out(['message' => $name . ' added as ' . $code . ', with a ledger under Sundry Debtors.']);
        }

        case 'customer.toggle': {
            acc_need($pdo, 'sales.customers.manage');
            $company = acc_need_company_row($pdo);
            $customer = acc_customer_in_company($pdo, (int) $company['company_id'], (int) ($_POST['customer_id'] ?? 0));
            $new = (int) $customer['is_active'] === 1 ? 0 : 1;
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE np_customer SET is_active = ? WHERE customer_id = ?')->execute([$new, $customer['customer_id']]);
            $pdo->prepare('UPDATE np_account SET is_active = ? WHERE account_id = ?')->execute([$new, $customer['account_id']]);
            $pdo->commit();
            acc_log($pdo, $company, 'customer', (int) $customer['customer_id'], $new ? 'activate' : 'deactivate', 'Customer "' . $customer['name'] . '" ' . ($new ? 'activated' : 'deactivated'));
            acc_out(['message' => $customer['name'] . ($new ? ' is active again.' : ' is now inactive.')]);
        }

        case 'customer.outstanding': {
            if (!acc_can($pdo, 'receipts') && !acc_can($pdo, 'sales_invoice')) acc_fail('You do not have permission for this action.', 403);
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $customer = acc_customer_in_company($pdo, $cid, (int) ($_POST['customer_id'] ?? 0));
            $accounts = acc_accounts($pdo, $cid);
            $balance = $accounts[(int) $customer['account_id']]['balance'] ?? 0;
            $open = array_map(static fn ($i) => [
                'voucher_id' => (int) $i['voucher_id'], 'voucher_no' => $i['voucher_no'], 'voucher_date' => $i['voucher_date'],
                'due_date' => $i['due_date'], 'total' => (float) $i['total'], 'paid' => $i['paid'], 'outstanding' => $i['outstanding'],
            ], array_reverse(acc_invoices($pdo, $cid, ['customer_id' => $customer['customer_id'], 'posted_only' => true, 'open_only' => true])));
            acc_out(['customer' => $customer, 'balance' => $balance, 'invoices' => $open, 'symbol' => $company['currency_symbol']]);
        }

        // ------------------------------------------------------------ sales invoice
        case 'invoice.save': {
            acc_need($pdo, 'sales.invoices.post');
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $customer = acc_customer_in_company($pdo, $cid, (int) ($_POST['customer_id'] ?? 0));
            if ((int) $customer['is_active'] !== 1) acc_fail('This customer is inactive.');
            $date = in_date('voucher_date', $company);
            $due = acc_valid_date(in_str('due_date', 10)) ?? date('Y-m-d', strtotime($date . ' +' . (int) $customer['credit_days'] . ' days'));
            if ($due < $date) acc_fail('The due date cannot be before the invoice date.');

            $items = [];
            $descs = (array) ($_POST['item_desc'] ?? []);
            $qtys = (array) ($_POST['item_qty'] ?? []);
            $rates = (array) ($_POST['item_rate'] ?? []);
            $stockIds = (array) ($_POST['item_stock'] ?? []);
            $stockWh = (array) ($_POST['item_wh'] ?? []);
            $orderLines = (array) ($_POST['item_order_line'] ?? []);
            $dlvLines = (array) ($_POST['item_gdn_line'] ?? []);
            $lotSpecs = (array) ($_POST['item_lots'] ?? []);
            foreach ($descs as $i => $desc) {
                $desc = mb_substr(trim((string) $desc), 0, 255);
                $qty = round((float) str_replace(',', '', (string) ($qtys[$i] ?? 0)), 3);
                $rate = in_amount($rates[$i] ?? 0);
                $stockId = (int) ($stockIds[$i] ?? 0);
                if ($desc === '' && $rate == 0 && $stockId === 0) continue; // spare blank row (the form starts with two rows, quantity 1)
                $stock = null;
                $whId = null;
                if ($stockId > 0) {
                    // A stock item: the goods leave the chosen warehouse when the invoice posts.
                    $stock = inv_item_in_company($pdo, $cid, $stockId);
                    $whId = (int) ($stockWh[$i] ?? 0);
                    inv_warehouse_in_company($pdo, $cid, $whId);
                    if ($desc === '') $desc = $stock['name'];
                    inv_check_qty_decimals($stock, $qty);
                }
                if ($desc === '') acc_fail('Each item needs a description.');
                if ($qty <= 0) acc_fail('Quantity must be more than zero for "' . $desc . '".');
                if ($rate < 0) acc_fail('Rate cannot be negative for "' . $desc . '".');
                $items[] = [$desc, $qty, $rate, round($qty * $rate, 2), $stock ? (int) $stock['item_id'] : null, $whId, (int) ($orderLines[$i] ?? 0) ?: null, (int) ($dlvLines[$i] ?? 0) ?: null, $stock && $stock['tracking'] !== 'None' ? inv_lot_spec($lotSpecs[$i] ?? '') : []];
            }
            if (!$items) acc_fail('Add at least one item.');
            if (count($items) > 100) acc_fail('An invoice can have at most 100 items.');

            $subtotal = round(array_sum(array_column($items, 3)), 2);
            $discount = in_amount($_POST['discount'] ?? 0);
            if ($discount < 0 || $discount > $subtotal) acc_fail('Discount must be between zero and the subtotal.');
            // Tax (v6): the chosen tax code (default: the customer's tax profile). Old forms send apply_vat instead.
            $taxCode = null;
            $taxCodeId = (int) ($_POST['tax_code_id'] ?? 0);
            if ($taxCodeId > 0) {
                $taxCode = acc_tax_codes($pdo, $cid)[$taxCodeId] ?? null;
                if (!$taxCode) acc_fail('Choose an active tax code.');
                $taxRate = (float) $taxCode['rate'];
            } else {
                $taxRate = !empty($_POST['apply_vat']) ? (float) $company['vat_rate'] : 0.0;
            }
            $tax = round(($subtotal - $discount) * $taxRate / 100, 2);
            $total = round($subtotal - $discount + $tax, 2);
            if ($total <= 0) acc_fail('The invoice total must be more than zero.');

            $mode = ($_POST['payment_mode'] ?? 'Credit') === 'Cash' ? 'Cash' : 'Credit';
            $deposit = null;
            if ($mode === 'Cash') {
                $deposit = acc_account_in_company($pdo, $cid, (int) ($_POST['deposit_account'] ?? 0));
                if (!in_array($deposit['group_name'], ['Cash-in-Hand', 'Bank Accounts'], true)) acc_fail('A cash sale is paid into a cash or bank ledger.');
                $due = $date;
            }
            // Credit control (v6): a customer set to "Block" cannot go over the credit limit on a credit invoice, unless
            // the user holds sales.credit_limit.override and confirms; the override is always logged.
            $creditOverride = null;
            if ($mode === 'Credit' && (float) $customer['credit_limit'] > 0) {
                $owes = (float) (acc_accounts($pdo, $cid)[(int) $customer['account_id']]['balance'] ?? 0);
                $after = round($owes + $total, 2);
                if ($after > (float) $customer['credit_limit'] + 0.004 && $customer['credit_control'] === 'Block') {
                    $msg = $customer['name'] . ' would owe ' . acc_money($after, $company['currency_symbol']) . ', over the credit limit of ' . acc_money($customer['credit_limit'], $company['currency_symbol']) . '.';
                    if (!acc_allowed($pdo, 'sales.credit_limit.override')) acc_fail($msg . ' Take payment first, sell for cash, or ask someone who may override the limit.', 403);
                    if (($_POST['credit_override'] ?? '') !== '1') acc_fail($msg . ' Confirm the override to post it.', 409);
                    $creditOverride = $msg;
                }
            }
            $token = acc_post_token($pdo, $cid);
            $sales = acc_system_account($pdo, $cid, 'sales');
            $vatAcc = $taxCode && $taxCode['account_id'] ? ['account_id' => (int) $taxCode['account_id']] : acc_system_account($pdo, $cid, 'vat_output');
            $discAcc = acc_system_account($pdo, $cid, 'discount');
            if (!$sales || ($tax > 0 && !$vatAcc) || ($discount > 0 && !$discAcc)) acc_fail('The built-in Sales, VAT Output or Discount Allowed ledger is missing.');

            $pdo->beginTransaction();
            // From a sales order (v7): the order must be approved and each line may take at most what is left to invoice.
            $order = null;
            if ((int) ($_POST['sales_doc_id'] ?? 0) > 0) {
                $st = $pdo->prepare("SELECT * FROM np_sales_doc WHERE doc_id = ? AND company_id = ? AND doc_type = 'Order' FOR UPDATE");
                $st->execute([(int) $_POST['sales_doc_id'], $cid]);
                $order = $st->fetch();
                if (!$order || !in_array($order['status'], ['Approved', 'Partly invoiced'], true)) {
                    $pdo->rollBack();
                    acc_fail('That sales order is not approved for invoicing.');
                }
                if ((int) $order['customer_id'] !== (int) $customer['customer_id']) {
                    $pdo->rollBack();
                    acc_fail('The invoice must be for the customer on ' . $order['doc_no'] . '.');
                }
                $ol = $pdo->prepare('SELECT * FROM np_sales_doc_line WHERE doc_id = ? FOR UPDATE');
                $ol->execute([$order['doc_id']]);
                $oLines = array_column($ol->fetchAll(), null, 'line_id');
                foreach ($items as $it) {
                    if (!$it[6]) continue;
                    if (!isset($oLines[$it[6]])) {
                        $pdo->rollBack();
                        acc_fail('A line does not belong to ' . $order['doc_no'] . '. Reload and try again.');
                    }
                    $left = round((float) $oLines[$it[6]]['quantity'] - (float) $oLines[$it[6]]['invoiced_qty'], 3);
                    if ($it[1] > $left + 0.0005) {
                        $pdo->rollBack();
                        acc_fail('Only ' . inv_qty($left) . ' of "' . $it[0] . '" is still to invoice on ' . $order['doc_no'] . '.');
                    }
                }
            }
            // From a delivery note (v8): the goods already left with it, so these lines do not move stock again.
            $delivery = null;
            if ((int) ($_POST['delivery_id'] ?? 0) > 0) {
                $st = $pdo->prepare('SELECT * FROM np_delivery WHERE delivery_id = ? AND company_id = ? FOR UPDATE');
                $st->execute([(int) $_POST['delivery_id'], $cid]);
                $delivery = $st->fetch();
                if (!$delivery || !in_array($delivery['status'], ['Posted', 'Partly invoiced'], true)) {
                    $pdo->rollBack();
                    acc_fail('That delivery note is not open for invoicing.');
                }
                if (!$order || (int) $order['doc_id'] !== (int) $delivery['sales_doc_id']) {
                    $pdo->rollBack();
                    acc_fail('The invoice must be for the delivery note\'s sales order.');
                }
                $dl = $pdo->prepare('SELECT * FROM np_delivery_line WHERE delivery_id = ? FOR UPDATE');
                $dl->execute([$delivery['delivery_id']]);
                $dLines = array_column($dl->fetchAll(), null, 'line_id');
                foreach ($items as $it) {
                    if (!$it[7]) continue;
                    $x = $dLines[$it[7]] ?? null;
                    if (!$x) {
                        $pdo->rollBack();
                        acc_fail('A line does not belong to ' . $delivery['delivery_no'] . '. Reload and try again.');
                    }
                    if ($it[1] > (float) $x['quantity'] - (float) $x['invoiced_qty'] + 0.0005) {
                        $pdo->rollBack();
                        acc_fail('Only ' . inv_qty((float) $x['quantity'] - (float) $x['invoiced_qty']) . ' of "' . $it[0] . '" is still to invoice on ' . $delivery['delivery_no'] . '.');
                    }
                }
            }
            if ($order) {
                // Once an order has a delivery note, its stock lines are invoiced from delivery notes only.
                $hasDlv = $pdo->prepare("SELECT COUNT(*) FROM np_delivery WHERE sales_doc_id = ? AND status <> 'Reversed'");
                $hasDlv->execute([$order['doc_id']]);
                if ((int) $hasDlv->fetchColumn() > 0) {
                    foreach ($items as $it) {
                        if ($it[6] && !$it[7] && !empty($oLines[$it[6]]['item_id'])) {
                            $pdo->rollBack();
                            acc_fail('"' . $it[0] . '" was delivered on a delivery note. Raise the invoice from the delivery note, so the stock is not taken out twice.');
                        }
                    }
                }
            }
            $no = acc_next_number($pdo, $cid, 'sales', 'SI-');
            $pdo->prepare(
                "INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, customer_id, sales_doc_id, delivery_id, reference, narration, subtotal, discount, tax_rate, tax_code_id, tax_amount, total, due_date, payment_mode, post_token, created_by)
                 VALUES (?, 'Sales', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$cid, $no, $date, $customer['customer_id'], $order ? (int) $order['doc_id'] : null, $delivery ? (int) $delivery['delivery_id'] : null, in_str('reference', 100) ?: ($order ? $order['doc_no'] : null), in_str('narration', 500) ?: null, $subtotal, $discount, $taxRate, $taxCode ? (int) $taxCode['tax_code_id'] : null, $tax, $total, $due, $mode, $token, $staff]);
            $vid = (int) $pdo->lastInsertId();

            $itemStmt = $pdo->prepare('INSERT INTO np_invoice_item (voucher_id, stock_item_id, warehouse_id, sales_doc_line_id, delivery_line_id, description, quantity, rate, amount, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $dlvUpd = $pdo->prepare('UPDATE np_delivery_line SET invoiced_qty = invoiced_qty + ? WHERE line_id = ?');
            inv_lock_items($pdo, array_filter(array_column($items, 4)));
            $orderUpd = $pdo->prepare('UPDATE np_sales_doc_line SET invoiced_qty = invoiced_qty + ? WHERE line_id = ?');
            foreach ($items as $i => $item) {
                $itemStmt->execute([$vid, $item[4], $item[5], $order ? $item[6] : null, $delivery ? $item[7] : null, $item[0], $item[1], $item[2], $item[3], $i + 1]);
                if ($order && $item[6]) {
                    $orderUpd->execute([$item[1], $item[6]]);
                }
                if ($delivery && $item[7]) {
                    $dlvUpd->execute([$item[1], $item[7]]);
                    continue; // stock already left with the delivery note
                }
                if ($item[4]) {
                    inv_issue($pdo, $company, (int) $item[4], (int) $item[5], (float) $item[1], $date, 'Sale', $vid, $no, 'Sold to ' . $customer['name'], $item[8]);
                }
            }

            $lines = [[(int) $customer['account_id'], $total, 0, 'Invoice ' . $no]];
            if ($discount > 0) $lines[] = [(int) $discAcc['account_id'], $discount, 0, 'Discount on ' . $no];
            $lines[] = [(int) $sales['account_id'], 0, $subtotal, 'Sales ' . $no];
            if ($tax > 0) $lines[] = [(int) $vatAcc['account_id'], 0, $tax, ($taxCode ? $taxCode['name'] : 'VAT ' . rtrim(rtrim(number_format($taxRate, 2), '0'), '.') . '%') . ' on ' . $no];
            acc_post_lines($pdo, $cid, $vid, $lines);
            if ($delivery) {
                sales_delivery_refresh($pdo, (int) $delivery['delivery_id']);
            }
            if ($order) {
                $orderStatus = sales_order_refresh($pdo, (int) $order['doc_id']);
                acc_log($pdo, $company, 'sales_order', (int) $order['doc_id'], 'invoice', $order['doc_no'] . ' invoiced on ' . $no . ' (' . strtolower($orderStatus) . ')');
            }
            if ($creditOverride) {
                acc_log($pdo, $company, 'voucher', $vid, 'credit_override', 'Credit limit overridden on ' . $no . ': ' . $creditOverride, null, ['total' => $total, 'credit_limit' => (float) $customer['credit_limit']], true);
            }

            // Cash sale: the money is received now, so post the receipt and settle the invoice in the same transaction.
            // Revenue is recognised once (by the invoice); the receipt only moves the debt from the customer to cash.
            $rvNo = null;
            if ($mode === 'Cash') {
                $rvNo = acc_next_number($pdo, $cid, 'receipt', 'RV-');
                $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, customer_id, reference, narration, total, payment_mode, created_by) VALUES (?, 'Receipt', ?, ?, ?, ?, ?, ?, 'Cash', ?)")
                    ->execute([$cid, $rvNo, $date, $customer['customer_id'], $no, 'Cash sale ' . $no, $total, $staff]);
                $rvId = (int) $pdo->lastInsertId();
                acc_post_lines($pdo, $cid, $rvId, [
                    [(int) $deposit['account_id'], $total, 0, 'Cash sale ' . $no],
                    [(int) $customer['account_id'], 0, $total, 'Receipt ' . $rvNo],
                ]);
                $pdo->prepare('INSERT INTO np_receipt_allocation (receipt_voucher_id, invoice_voucher_id, amount) VALUES (?, ?, ?)')->execute([$rvId, $vid, $total]);
            }
            acc_log($pdo, $company, 'voucher', $vid, 'post', 'Sales invoice ' . $no . ' posted for ' . $customer['name'] . ($rvNo ? ' (cash, receipt ' . $rvNo . ')' : ''), null,
                ['voucher_no' => $no, 'date' => $date, 'customer' => $customer['name'], 'subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => $total, 'payment_mode' => $mode, 'items' => $items]);
            $pdo->commit();

            acc_out(['message' => 'Invoice ' . $no . ' posted for ' . acc_money($total, $company['currency_symbol']) . ($rvNo ? ' and paid in full (' . $rvNo . ').' : '.'), 'voucher_id' => $vid, 'voucher_no' => $no, 'receipt_no' => $rvNo]);
        }

        // ------------------------------------------------------------ journal
        case 'journal.save': {
            acc_need($pdo, 'finance.journals.post');
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $date = in_date('voucher_date', $company);
            $narration = in_str('narration', 500);
            if (mb_strlen($narration) < 3) acc_fail('Add a narration explaining the entry.');

            $accountsIn = (array) ($_POST['line_account'] ?? []);
            $debits = (array) ($_POST['line_debit'] ?? []);
            $credits = (array) ($_POST['line_credit'] ?? []);
            $notes = (array) ($_POST['line_note'] ?? []);
            $lines = [];
            $used = [];
            foreach ($accountsIn as $i => $accountId) {
                $accountId = (int) $accountId;
                $dr = in_amount($debits[$i] ?? 0);
                $cr = in_amount($credits[$i] ?? 0);
                if ($accountId === 0 && $dr == 0 && $cr == 0) continue;
                if ($accountId === 0) acc_fail('Choose an account on every line that has an amount.');
                if ($dr < 0 || $cr < 0) acc_fail('Amounts cannot be negative.');
                if ($dr > 0 && $cr > 0) acc_fail('A line can be a debit or a credit, not both.');
                if ($dr == 0 && $cr == 0) acc_fail('Every line needs a debit or credit amount.');
                acc_account_in_company($pdo, $cid, $accountId);
                $used[$accountId] = true;
                $lines[] = [$accountId, $dr, $cr, mb_substr(trim((string) ($notes[$i] ?? '')), 0, 255) ?: null];
            }
            if (count($lines) < 2 || count($used) < 2) acc_fail('A journal needs at least two lines on different accounts.');
            $dr = round(array_sum(array_column($lines, 1)), 2);
            $cr = round(array_sum(array_column($lines, 2)), 2);
            if (abs($dr - $cr) > 0.004) acc_fail('Debits and credits must be equal (difference ' . number_format(abs($dr - $cr), 2) . ').');

            $token = acc_post_token($pdo, $cid);
            $pdo->beginTransaction();
            $no = acc_next_number($pdo, $cid, 'journal', 'JV-');
            $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, reference, narration, total, post_token, created_by) VALUES (?, 'Journal', ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$cid, $no, $date, in_str('reference', 100) ?: null, $narration, $dr, $token, $staff]);
            $vid = (int) $pdo->lastInsertId();
            acc_post_lines($pdo, $cid, $vid, $lines);
            acc_log($pdo, $company, 'voucher', $vid, 'post', 'Journal ' . $no . ' posted', null, ['voucher_no' => $no, 'date' => $date, 'narration' => $narration, 'lines' => $lines]);
            $pdo->commit();
            acc_out(['message' => 'Journal ' . $no . ' posted.', 'voucher_id' => $vid]);
        }

        // ------------------------------------------------------------ receipt
        case 'receipt.save': {
            acc_need($pdo, 'sales.receipts.post');
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $customer = acc_customer_in_company($pdo, $cid, (int) ($_POST['customer_id'] ?? 0));
            $date = in_date('voucher_date', $company);
            $amount = in_amount($_POST['amount'] ?? 0);
            if ($amount <= 0) acc_fail('Enter the amount received.');
            $deposit = acc_account_in_company($pdo, $cid, (int) ($_POST['deposit_account'] ?? 0));
            if (!in_array($deposit['group_name'], ['Cash-in-Hand', 'Bank Accounts'], true)) acc_fail('Deposit into a cash or bank ledger.');
            $token = acc_post_token($pdo, $cid);

            $pdo->beginTransaction();
            // Lock the customer's open invoices so two receipts cannot over-settle the same bill.
            $open = [];
            foreach (acc_invoices($pdo, $cid, ['customer_id' => $customer['customer_id'], 'posted_only' => true, 'open_only' => true]) as $inv) {
                $open[(int) $inv['voucher_id']] = $inv;
            }
            if ($open) {
                $pdo->query('SELECT voucher_id FROM np_voucher WHERE voucher_id IN (' . implode(',', array_keys($open)) . ') FOR UPDATE');
            }

            $alloc = [];
            foreach ((array) ($_POST['alloc'] ?? []) as $invoiceId => $value) {
                $value = in_amount($value);
                if ($value <= 0) continue;
                $invoiceId = (int) $invoiceId;
                if (!isset($open[$invoiceId])) {
                    $pdo->rollBack();
                    acc_fail('One of the invoices is no longer open. Reload and try again.');
                }
                if ($value > $open[$invoiceId]['outstanding'] + 0.004) {
                    $pdo->rollBack();
                    acc_fail('More than the outstanding amount was allocated to ' . $open[$invoiceId]['voucher_no'] . '.');
                }
                $alloc[$invoiceId] = $value;
            }
            if (array_sum($alloc) > $amount + 0.004) {
                $pdo->rollBack();
                acc_fail('Allocations add up to more than the amount received.');
            }

            $no = acc_next_number($pdo, $cid, 'receipt', 'RV-');
            $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, customer_id, reference, narration, total, post_token, created_by) VALUES (?, 'Receipt', ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$cid, $no, $date, $customer['customer_id'], in_str('reference', 100) ?: null, in_str('narration', 500) ?: null, $amount, $token, $staff]);
            $vid = (int) $pdo->lastInsertId();
            acc_post_lines($pdo, $cid, $vid, [
                [(int) $deposit['account_id'], $amount, 0, 'Received from ' . $customer['name']],
                [(int) $customer['account_id'], 0, $amount, 'Receipt ' . $no],
            ]);
            $allocStmt = $pdo->prepare('INSERT INTO np_receipt_allocation (receipt_voucher_id, invoice_voucher_id, amount) VALUES (?, ?, ?)');
            foreach ($alloc as $invoiceId => $value) {
                $allocStmt->execute([$vid, $invoiceId, $value]);
            }
            acc_log($pdo, $company, 'voucher', $vid, 'post', 'Receipt ' . $no . ' from ' . $customer['name'] . ' posted', null, ['voucher_no' => $no, 'date' => $date, 'amount' => $amount, 'deposit_to' => $deposit['name'], 'allocations' => $alloc]);
            $pdo->commit();

            $onAccount = round($amount - array_sum($alloc), 2);
            acc_out(['message' => 'Receipt ' . $no . ' posted for ' . acc_money($amount, $company['currency_symbol']) . ($onAccount > 0 ? ' (' . acc_money($onAccount, $company['currency_symbol']) . ' on account).' : '.'), 'voucher_id' => $vid]);
        }

        // ------------------------------------------------------------ vouchers
        case 'voucher.get': {
            if (!acc_can_any($pdo)) acc_fail('You do not have permission for this action.', 403);
            $company = acc_need_company_row($pdo);
            $voucher = acc_voucher($pdo, (int) $company['company_id'], (int) ($_POST['voucher_id'] ?? 0));
            if (!$voucher) acc_fail('Voucher not found.');
            $sentTo = [];
            if (in_array($voucher['voucher_type'], ['Sales', 'CreditNote'], true)) {
                $st = $pdo->prepare("SELECT to_email, status, COALESCE(sent_at, created_at) at FROM np_mail WHERE company_id = ? AND ref_type = 'voucher' AND ref_id = ? ORDER BY mail_id DESC LIMIT 5");
                $st->execute([$company['company_id'], $voucher['voucher_id']]);
                $sentTo = $st->fetchAll();
            }
            acc_out(['voucher' => $voucher, 'symbol' => $company['currency_symbol'], 'can_email' => acc_allowed($pdo, 'control.mail.send'), 'emails' => $sentTo]);
        }

        case 'voucher.cancel':
        case 'voucher.reverse': {
            // Reversal: a new voucher posts the original lines with debits and credits swapped. The original keeps its
            // lines and its number (status Reversed), so the audit trail and earlier reports stay as they were.
            $company = acc_need_company_row($pdo);
            $cid = (int) $company['company_id'];
            $reason = in_str('reason', 255);
            if (mb_strlen($reason) < 3) acc_fail('Give a short reason for the reversal.');
            $revDate = in_date('reversal_date', $company, false) ?? date('Y-m-d');
            if (!empty($company['locked_until']) && $revDate <= $company['locked_until']) {
                acc_fail('The books are closed up to ' . acc_date($company['locked_until']) . '. A reversal must be dated later.');
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT * FROM np_voucher WHERE voucher_id = ? AND company_id = ? FOR UPDATE');
            $stmt->execute([(int) ($_POST['voucher_id'] ?? 0), $cid]);
            $voucher = $stmt->fetch();
            if (!$voucher) {
                $pdo->rollBack();
                acc_fail('Voucher not found.', 404);
            }
            $perm = ['Sales' => 'sales.invoices.reverse', 'Journal' => 'finance.journals.reverse', 'Receipt' => 'sales.receipts.reverse', 'Reversal' => 'finance.journals.reverse',
                'Purchase' => 'procurement.invoices.reverse', 'Payment' => 'procurement.payments.reverse', 'CreditNote' => 'sales.credit_notes.reverse', 'Refund' => 'sales.credit_notes.reverse',
                'VatReturn' => 'tax.returns.file', 'TaxPayment' => 'tax.payments.post'][$voucher['voucher_type']];
            if (!acc_allowed($pdo, $perm)) {
                $pdo->rollBack();
                acc_fail('You do not have permission to reverse this voucher (' . $perm . ').', 403);
            }
            if ($voucher['voucher_type'] === 'Reversal') {
                $pdo->rollBack();
                acc_fail('A reversal cannot itself be reversed. Post the entry again instead.');
            }
            if ($voucher['status'] !== 'Posted') {
                $pdo->rollBack();
                acc_fail($voucher['voucher_no'] . ' is already ' . strtolower($voucher['status']) . '.');
            }
            if ($revDate < $voucher['voucher_date']) {
                $pdo->rollBack();
                acc_fail('The reversal cannot be dated before ' . $voucher['voucher_no'] . ' (' . acc_date($voucher['voucher_date']) . ').');
            }
            if (in_array($voucher['voucher_type'], ['Sales', 'Purchase'], true)) {
                $paid = $pdo->prepare("SELECT GROUP_CONCAT(r.voucher_no SEPARATOR ', ') FROM np_receipt_allocation a JOIN np_voucher r ON r.voucher_id = a.receipt_voucher_id AND r.status = 'Posted' WHERE a.invoice_voucher_id = ?");
                $paid->execute([$voucher['voucher_id']]);
                $receipts = $paid->fetchColumn();
                if ($receipts) {
                    $pdo->rollBack();
                    acc_fail('Payments are recorded against this invoice (' . $receipts . '). Reverse those ' . ($voucher['voucher_type'] === 'Sales' ? 'receipts' : 'payments') . ' first.');
                }
            }

            // Tax (v12): a VAT return is reversed after its payments and after any later return; a supplier payment whose
            // withholding tax was remitted is reversed after the remittance.
            if ($voucher['voucher_type'] === 'VatReturn') {
                $chk = $pdo->prepare("SELECT (SELECT GROUP_CONCAT(voucher_no) FROM np_voucher WHERE vat_return_id = r.return_id AND voucher_type = 'TaxPayment' AND status = 'Posted') pays,
                    (SELECT MIN(return_no) FROM np_vat_return x WHERE x.company_id = r.company_id AND x.status <> 'Reversed' AND x.period_to > r.period_to) later FROM np_vat_return r WHERE r.voucher_id = ?");
                $chk->execute([$voucher['voucher_id']]);
                $c = $chk->fetch() ?: [];
                if (!empty($c['pays'])) { $pdo->rollBack(); acc_fail('VAT was paid on this return (' . $c['pays'] . '). Reverse the payment first.'); }
                if (!empty($c['later'])) { $pdo->rollBack(); acc_fail('Reverse the later return ' . $c['later'] . ' first.'); }
            }
            if ($voucher['voucher_type'] === 'Payment' && $voucher['wht_remit_voucher_id']) {
                $rm = $pdo->prepare("SELECT voucher_no FROM np_voucher WHERE voucher_id = ? AND status = 'Posted'");
                $rm->execute([$voucher['wht_remit_voucher_id']]);
                if ($rmNo = $rm->fetchColumn()) { $pdo->rollBack(); acc_fail('The withholding tax on this payment was remitted on ' . $rmNo . '. Reverse that remittance first.'); }
            }

            // Credit notes (v9): an invoice with a live credit note, or a credit note with a live refund, is reversed after them.
            $dep = $pdo->prepare("SELECT GROUP_CONCAT(voucher_no SEPARATOR ', ') FROM np_voucher WHERE against_voucher_id = ? AND status = 'Posted' AND voucher_type IN ('CreditNote', 'Refund')");
            $dep->execute([$voucher['voucher_id']]);
            $deps = $dep->fetchColumn();
            if ($deps && in_array($voucher['voucher_type'], ['Sales', 'CreditNote'], true)) {
                $pdo->rollBack();
                acc_fail(($voucher['voucher_type'] === 'Sales' ? 'Credit notes are recorded against this invoice (' : 'This credit note was refunded (') . $deps . '). Reverse those first.');
            }

            $lines = $pdo->prepare('SELECT account_id, debit, credit, narration FROM np_voucher_line WHERE voucher_id = ? ORDER BY sort_order');
            $lines->execute([$voucher['voucher_id']]);
            $swapped = array_map(static fn ($l) => [(int) $l['account_id'], (float) $l['credit'], (float) $l['debit'], 'Reversal: ' . ($l['narration'] ?? '')], $lines->fetchAll());

            $no = acc_next_number($pdo, $cid, 'reversal', 'RX-');
            $pdo->prepare("INSERT INTO np_voucher (company_id, voucher_type, voucher_no, voucher_date, customer_id, supplier_id, reference, narration, total, reversal_of, created_by) VALUES (?, 'Reversal', ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$cid, $no, $revDate, $voucher['customer_id'], $voucher['supplier_id'], $voucher['voucher_no'], mb_substr('Reversal of ' . $voucher['voucher_no'] . ': ' . $reason, 0, 500), $voucher['total'], $voucher['voucher_id'], $staff]);
            $rid = (int) $pdo->lastInsertId();
            acc_post_lines($pdo, $cid, $rid, $swapped);
            $pdo->prepare("UPDATE np_voucher SET status = 'Reversed', reversed_by = ?, cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ? WHERE voucher_id = ?")
                ->execute([$rid, $staff, $reason, $voucher['voucher_id']]);
            // Goods sold come back into their warehouses; a reversed supplier bill frees its goods receipts for billing again.
            if ($voucher['voucher_type'] === 'Sales') {
                inv_reverse_source($pdo, $company, 'Sale', (int) $voucher['voucher_id'], $revDate, $no);
                if ($voucher['sales_doc_id']) {
                    $pdo->prepare('UPDATE np_sales_doc_line l JOIN np_invoice_item ii ON ii.sales_doc_line_id = l.line_id SET l.invoiced_qty = GREATEST(l.invoiced_qty - ii.quantity, 0) WHERE ii.voucher_id = ?')->execute([$voucher['voucher_id']]);
                    sales_order_refresh($pdo, (int) $voucher['sales_doc_id']);
                }
                if ($voucher['delivery_id']) {
                    $pdo->prepare('UPDATE np_delivery_line l JOIN np_invoice_item ii ON ii.delivery_line_id = l.line_id SET l.invoiced_qty = GREATEST(l.invoiced_qty - ii.quantity, 0) WHERE ii.voucher_id = ?')->execute([$voucher['voucher_id']]);
                    sales_delivery_refresh($pdo, (int) $voucher['delivery_id']);
                }
            }
            if ($voucher['voucher_type'] === 'Purchase') {
                $pdo->prepare('UPDATE np_grn SET bill_voucher_id = NULL WHERE bill_voucher_id = ?')->execute([$voucher['voucher_id']]);
            }
            if ($voucher['voucher_type'] === 'VatReturn') {
                // The return's entries go back into the next return; the settlement and its reversal stay out of it.
                $retId = (int) $voucher['vat_return_id'];
                $pdo->prepare('UPDATE np_voucher_line SET vat_return_id = NULL WHERE vat_return_id = ? AND voucher_id <> ?')->execute([$retId, $voucher['voucher_id']]);
                $pdo->prepare("UPDATE np_voucher SET vat_return_id = NULL WHERE vat_return_id = ? AND voucher_type NOT IN ('VatReturn', 'TaxPayment')")->execute([$retId]);
                $pdo->prepare('UPDATE np_voucher_line SET vat_return_id = ? WHERE voucher_id = ?')->execute([$retId, $rid]);
                $pdo->prepare("UPDATE np_vat_return SET status = 'Reversed' WHERE return_id = ?")->execute([$retId]);
            }
            if ($voucher['voucher_type'] === 'TaxPayment') {
                if ($voucher['tax_kind'] === 'WHT') $pdo->prepare('UPDATE np_voucher SET wht_remit_voucher_id = NULL WHERE wht_remit_voucher_id = ?')->execute([$voucher['voucher_id']]);
                if ($voucher['vat_return_id']) $pdo->prepare("UPDATE np_vat_return SET status = 'Filed' WHERE return_id = ? AND status = 'Paid'")->execute([$voucher['vat_return_id']]);
            }
            if ($voucher['voucher_type'] === 'CreditNote') {
                // Returned goods leave stock again (if still there) and the invoice lines can be credited again.
                inv_reverse_source($pdo, $company, 'Return', (int) $voucher['voucher_id'], $revDate, $no);
                $pdo->prepare('UPDATE np_invoice_item o JOIN np_invoice_item c ON c.source_item_id = o.item_id SET o.credited_qty = GREATEST(o.credited_qty - c.quantity, 0) WHERE c.voucher_id = ?')->execute([$voucher['voucher_id']]);
            }
            acc_log($pdo, $company, 'voucher', (int) $voucher['voucher_id'], 'reverse', $voucher['voucher_no'] . ' reversed by ' . $no . ': ' . $reason, ['status' => 'Posted'], ['status' => 'Reversed', 'reversal' => $no, 'reversal_date' => $revDate]);
            $pdo->commit();
            acc_out(['message' => $voucher['voucher_no'] . ' reversed by ' . $no . ' dated ' . acc_date($revDate) . '. Both stay on record.', 'reversal_no' => $no, 'reversal_id' => $rid]);
        }

        default:
            acc_fail('Unknown action.', 400);
    }
} catch (PDOException $e) {
    // PDOException extends RuntimeException; keep database details out of the response.
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ((string) $e->getCode() === '23000' && preg_match('/uq_np_\w*token/', $e->getMessage())) {
        acc_fail('This entry was already posted. The same entry was not posted twice.', 409);
    }
    error_log('accounting/actions.php ' . $task . ': ' . $e->getMessage());
    acc_fail('The action could not be completed. Please try again.', 500);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    acc_fail($e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('accounting/actions.php ' . $task . ': ' . $e->getMessage());
    acc_fail('The action could not be completed. Please try again.', 500);
}

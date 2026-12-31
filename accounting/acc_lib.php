<?php

declare(strict_types=1);

/*
 * NextPrime Accounting: shared helpers (2026-10-16).
 * Native double-entry books in the np_* tables (database/accounting.sql, accounting_v2.sql). Every voucher posts balanced
 * lines into np_voucher_line. Balances are signed Dr-positive: opening (Dr +, Cr -) + SUM(debit - credit) of live lines.
 * Live lines belong to vouchers in status Posted or Reversed: a reversal is its own voucher (type Reversal) whose swapped
 * lines offset the original, so history is never rewritten. Status Cancelled (v1 only) is not live.
 * Pages are rendered inside landingPage.php (LANDING_FRONT_CONTROLLER); writes go through accounting/actions.php.
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/acc_ui.php';

// Modules as in "tally 2.png" (Tally Online Accounting ERP, v5 menu). Each page's header shows its module's steps in this
// order: step => [label, path, icon, view permission]. The sidebar groups follow permission.category (accounting_v5.sql).
const NP_MODULES = [
    'Setup & Master Data' => [
        'company' => ['Company', 'accounting/company.php', 'fa-building', 'accounting.company'],
        'chart' => ['Chart of Accounts', 'accounting/chart_of_accounts.php', 'fa-sitemap', 'accounting.chart'],
        'customers' => ['Customers', 'accounting/customers.php', 'fa-user-group', 'accounting.customers'],
        'suppliers' => ['Suppliers', 'procurement/suppliers.php', 'fa-truck-field', 'procurement.suppliers.view'],
        'items' => ['Stock Items', 'inventory/items.php', 'fa-boxes-stacked', 'inventory.items.view'],
        'price_lists' => ['Price Lists', 'sales/price_lists.php', 'fa-tags', 'sales.price_lists.view'],
        'warehouses' => ['Warehouses', 'inventory/warehouses.php', 'fa-warehouse', 'inventory.warehouses.view'],
        'tax_codes' => ['Tax Configuration', 'tax/tax_codes.php', 'fa-percent', 'tax.codes.view'],
        'rpt_master' => ['Reports', 'reports/master.php', 'fa-chart-simple', 'reports.master.view'],
    ],
    'Sales & Receivables' => [
        'quotations' => ['Quotations', 'sales/quotations.php', 'fa-file-lines', 'sales.quotations.view'],
        'sales_orders' => ['Sales Orders', 'sales/sales_orders.php', 'fa-clipboard-list', 'sales.orders.view'],
        'deliveries' => ['Delivery Notes', 'sales/deliveries.php', 'fa-truck', 'sales.deliveries.view'],
        'sales_invoice' => ['Sales Invoice', 'accounting/sales_invoice.php', 'fa-file-invoice', 'accounting.sales_invoice'],
        'credit_notes' => ['Credit Notes', 'sales/credit_notes.php', 'fa-arrow-rotate-left', 'sales.credit_notes.view'],
        'receipts' => ['Customer Receipts', 'accounting/receipts.php', 'fa-hand-holding-dollar', 'accounting.receipts'],
        'rpt_sales' => ['Reports', 'reports/sales.php', 'fa-chart-simple', 'reports.sales.view'],
    ],
    'Procurement & Payables' => [
        'requisitions' => ['Requisitions', 'procurement/requisitions.php', 'fa-clipboard-question', 'procurement.requisitions.view'],
        'purchase_orders' => ['Purchase Orders', 'procurement/purchase_orders.php', 'fa-file-signature', 'procurement.purchase_orders.view'],
        'goods_receipts' => ['Goods Receipts', 'procurement/goods_receipts.php', 'fa-dolly', 'procurement.receipts.view'],
        'purchase_invoices' => ['Purchase Invoices', 'procurement/purchase_invoices.php', 'fa-file-invoice-dollar', 'procurement.invoices.view'],
        'supplier_payments' => ['Supplier Payments', 'procurement/supplier_payments.php', 'fa-money-bill-transfer', 'procurement.payments.view'],
        'rpt_purchases' => ['Reports', 'reports/purchases.php', 'fa-chart-simple', 'reports.purchases.view'],
    ],
    'Inventory & Warehousing' => [
        'stock_transfers' => ['Stock Transfers', 'inventory/stock_transfers.php', 'fa-right-left', 'inventory.transfers.view'],
        'stock_adjustments' => ['Stock Adjustments', 'inventory/stock_adjustments.php', 'fa-clipboard-check', 'inventory.adjustments.view'],
        'stock_summary' => ['Stock Summary', 'inventory/stock_summary.php', 'fa-chart-column', 'inventory.valuation.view'],
        'lots' => ['Batches & Serials', 'inventory/lots.php', 'fa-barcode', 'inventory.lots.view'],
        'rpt_stock' => ['Reports', 'reports/stock.php', 'fa-chart-simple', 'reports.stock.view'],
    ],
    'Finance & Accounting' => [
        'journal' => ['Journal Vouchers', 'accounting/journal.php', 'fa-book', 'accounting.journal'],
        'bank_reconciliation' => ['Bank Reconciliation', 'banking/bank_reconciliation.php', 'fa-building-columns', 'banking.reconciliation.view'],
        'trial_balance' => ['Trial Balance', 'accounting/trial_balance.php', 'fa-scale-balanced', 'accounting.trial_balance'],
        'rpt_finance' => ['Reports', 'reports/finance.php', 'fa-chart-simple', 'reports.finance.view'],
    ],
    'Tax & Compliance' => [
        'vat_returns' => ['VAT Returns', 'tax/vat_returns.php', 'fa-file-contract', 'tax.returns.view'],
        'withholding' => ['Withholding Tax', 'tax/withholding.php', 'fa-hand-holding-hand', 'tax.wht.view'],
        'rpt_tax' => ['Reports', 'reports/tax.php', 'fa-chart-simple', 'reports.tax.view'],
    ],
    'Reports & Analytics' => [
        'dashboard' => ['Business Dashboard', 'analytics/dashboard.php', 'fa-chart-pie', 'analytics.dashboard.view'],
        'analysis' => ['Analysis', 'analytics/analysis.php', 'fa-table-cells', 'analytics.analysis.view'],
        'report_centre' => ['Report Centre', 'analytics/report_centre.php', 'fa-magnifying-glass-chart', 'analytics.reports.view'],
    ],
    'Administration & Control' => [
        'automation' => ['AI & Automation', 'control/automation.php', 'fa-wand-magic-sparkles', 'control.automation.view'],
        'approvals' => ['Approvals Inbox', 'control/approvals.php', 'fa-inbox', 'control.approvals.view'],
        'notifications' => ['Notifications', 'control/notifications.php', 'fa-bell', 'control.notifications.view'],
        'insights' => ['Smart Insights', 'control/insights.php', 'fa-wand-magic-sparkles', 'control.insights.view'],
        'outbox' => ['Email', 'control/outbox.php', 'fa-envelope', 'control.mail.view'],
        'import_export' => ['Import & Export', 'data/import_export.php', 'fa-file-import', 'data.transfer.view'],
        'backups' => ['Backups', 'data/backups.php', 'fa-database', 'data.backups.view'],
        'rpt_admin' => ['Reports', 'reports/admin.php', 'fa-chart-simple', 'reports.admin.view'],
    ],
];

const ACC_NATURES = ['Asset', 'Liability', 'Equity', 'Income', 'Expense'];
const ACC_LIVE = "('Posted','Reversed')"; // SQL list: voucher statuses whose lines count in the books
const ACC_CURRENCIES = ['NGN' => '₦', 'USD' => '$', 'GBP' => '£', 'EUR' => '€', 'GHS' => '₵', 'KES' => 'KSh', 'ZAR' => 'R', 'XOF' => 'CFA'];

// Standard groups seeded for every new company: [name, parent, nature].
const ACC_DEFAULT_GROUPS = [
    ['Capital Account', null, 'Equity'],
    ['Reserves & Surplus', 'Capital Account', 'Equity'],
    ['Loans (Liability)', null, 'Liability'],
    ['Secured Loans', 'Loans (Liability)', 'Liability'],
    ['Unsecured Loans', 'Loans (Liability)', 'Liability'],
    ['Current Liabilities', null, 'Liability'],
    ['Duties & Taxes', 'Current Liabilities', 'Liability'],
    ['Sundry Creditors', 'Current Liabilities', 'Liability'],
    ['Provisions', 'Current Liabilities', 'Liability'],
    ['Fixed Assets', null, 'Asset'],
    ['Investments', null, 'Asset'],
    ['Current Assets', null, 'Asset'],
    ['Bank Accounts', 'Current Assets', 'Asset'],
    ['Cash-in-Hand', 'Current Assets', 'Asset'],
    ['Sundry Debtors', 'Current Assets', 'Asset'],
    ['Stock-in-Hand', 'Current Assets', 'Asset'],
    ['Deposits (Asset)', 'Current Assets', 'Asset'],
    ['Loans & Advances (Asset)', 'Current Assets', 'Asset'],
    ['Sales Accounts', null, 'Income'],
    ['Direct Income', null, 'Income'],
    ['Indirect Income', null, 'Income'],
    ['Purchase Accounts', null, 'Expense'],
    ['Direct Expenses', null, 'Expense'],
    ['Indirect Expenses', null, 'Expense'],
    ['Suspense Account', null, 'Liability'],
];

// Ledgers seeded for every new company: [code, name, group, system_key].
const ACC_DEFAULT_ACCOUNTS = [
    ['1000', 'Cash', 'Cash-in-Hand', 'cash'],
    ['1010', 'Bank Account', 'Bank Accounts', 'bank'],
    ['2100', 'VAT Output', 'Duties & Taxes', 'vat_output'],
    ['2110', 'VAT Input', 'Duties & Taxes', 'vat_input'],
    ['2120', 'WHT Payable', 'Duties & Taxes', 'wht_payable'],
    ['2130', 'VAT Payable', 'Duties & Taxes', 'vat_payable'],
    ['3000', 'Capital', 'Capital Account', 'capital'],
    ['4000', 'Sales', 'Sales Accounts', 'sales'],
    ['4100', 'Sales Returns', 'Sales Accounts', 'sales_returns'],
    ['5000', 'Purchases', 'Purchase Accounts', 'purchases'],
    ['6000', 'General Expenses', 'Indirect Expenses', 'expenses'],
    ['6100', 'Discount Allowed', 'Indirect Expenses', 'discount'],
];

/**
 * Email copies of approval requests and decisions (v15, control/mail_lib.php). $event: 'submitted' or 'decided'.
 * Never throws: an email problem must not stop the document.
 */
function acc_mail_event(PDO $pdo, array $company, string $kind, int $id, string $event): void
{
    try {
        require_once __DIR__ . '/../control/mail_lib.php';
        if ($event === 'submitted') ml_notify_approvers($pdo, $company, $kind, $id); else ml_notify_decision($pdo, $company, $kind, $id);
    } catch (Throwable $e) {
        error_log('acc_mail_event: ' . $e->getMessage());
    }
}

/** Withholding tax classes seeded for a new company: code, name, rate %, description. */
const ACC_DEFAULT_WHT = [
    ['CON', 'Contracts & supplies', 5.00, 'Contracts, supply of goods, construction'],
    ['PROF', 'Professional & consultancy', 10.00, 'Professional, consultancy, technical and management fees'],
    ['RENT', 'Rent & hire', 10.00, 'Rent of property and hire of equipment'],
    ['COMM', 'Commission', 10.00, 'Commission and brokerage'],
    ['DIR', 'Directors\' fees', 10.00, 'Fees paid to directors'],
];

// ---------------------------------------------------------------- guards

/**
 * A workflow step in any module: label, path, icon, view permission, module name and the module's steps (for the rail).
 */
function acc_step_info(string $step): array
{
    foreach (NP_MODULES as $module => $steps) {
        if (isset($steps[$step])) {
            [$label, $path, $icon, $perm] = $steps[$step];
            return ['label' => $label, 'path' => $path, 'icon' => $icon, 'perm' => $perm, 'module' => $module, 'steps' => $steps];
        }
    }
    throw new InvalidArgumentException('Unknown step ' . $step);
}

/** Action permission (module.resource.action, e.g. sales.invoices.post), checked for the signed-in user. */
function acc_allowed(PDO $pdo, string $permissionKey): bool
{
    static $cache = [];
    $staff = current_staff_id();
    if ($staff === null) {
        return false;
    }
    return $cache[$staff . '|' . $permissionKey] ??= hasPermission($pdo, $staff, $permissionKey);
}

/** Starts a module page. Returns false (after printing a notice) when the user lacks the permission. */
function acc_page_start(PDO $pdo, string $step): bool
{
    require_auth();
    $info = acc_step_info($step);
    $path = $info['path'];

    if (!defined('LANDING_FRONT_CONTROLLER')) {
        $_SESSION['landing_page'] = $path;
        header('Location: ../landingPage.php');
        exit;
    }

    if (!acc_can_open_path($pdo, $info)) {
        http_response_code(403);
        echo '<div class="p-4 md:p-6"><div class="rounded-xl border border-error-200 bg-error-50 p-4 text-error-700">You do not have permission to open this page.</div></div>';
        return false;
    }

    return true;
}

/** May open the step's page: its view permission, or any other menu entry for the same page (e.g. Customers sits in
 * Setup & Master Data and, as Customer Management, in Sales & Receivables). */
function acc_can(PDO $pdo, string $step): bool
{
    return acc_can_open_path($pdo, acc_step_info($step));
}

function acc_can_open_path(PDO $pdo, array $info): bool
{
    if (acc_allowed($pdo, $info['perm'])) {
        return true;
    }
    static $byPath = [];
    if (!isset($byPath[$info['path']])) {
        $st = $pdo->prepare('SELECT permission_key FROM permission WHERE path = ? AND is_active = 1');
        $st->execute([$info['path']]);
        $byPath[$info['path']] = $st->fetchAll(PDO::FETCH_COLUMN);
    }
    foreach ($byPath[$info['path']] as $key) {
        if (acc_allowed($pdo, (string) $key)) {
            return true;
        }
    }
    return false;
}

/** Holds any page in the company-based modules (all but Administration & Control): may work in a company. */
function acc_can_any(PDO $pdo): bool
{
    foreach (NP_MODULES as $module => $steps) {
        if ($module === 'Administration & Control') {
            continue;
        }
        foreach ($steps as $info) {
            if (acc_allowed($pdo, $info[3])) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Segregation of duties (SoD-01 purchase orders, SoD-04 stock adjustments): the approver must not be the person who
 * raised or submitted the document. A company may allow self-approval for small teams (Company > Security & Controls);
 * the approval is then flagged and always written to the edit log. Returns true for an allowed self-approval.
 */
function np_self_approval(array $company, array $makers, string $what): bool
{
    $me = (string) current_staff_id();
    $self = in_array($me, array_map('strval', array_filter($makers)), true);
    if ($self && (int) ($company['allow_self_approval'] ?? 0) !== 1) {
        throw new RuntimeException('You raised this ' . $what . ', so someone else must approve it (segregation of duties). An administrator can allow self-approval for small teams in Company > Security & Controls.');
    }
    return $self;
}

// ---------------------------------------------------------------- company

/** Company setup admins hold accounting.company: they administer every company. */
function acc_sees_all_companies(PDO $pdo): bool
{
    return acc_can($pdo, 'company');
}

/**
 * Who may open a company (TallyPrime "Use User Access Control"):
 *   UAC Yes  only staff on np_company_access, plus company-setup admins;
 *   UAC No   anyone with an Accounting permission.
 */
function acc_can_open_company(PDO $pdo, int|array $company): bool
{
    if (is_int($company)) {
        $stmt = $pdo->prepare('SELECT company_id, uac_enabled FROM np_company WHERE company_id = ?');
        $stmt->execute([$company]);
        $company = $stmt->fetch();
        if (!$company) {
            return false;
        }
    }
    if (!acc_can_any($pdo)) {
        return false;
    }
    if ((int) $company['uac_enabled'] !== 1 || acc_sees_all_companies($pdo)) {
        return true;
    }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM np_company_access WHERE company_id = ? AND staff_id = ?');
    $stmt->execute([(int) $company['company_id'], (string) current_staff_id()]);
    return (int) $stmt->fetchColumn() > 0;
}

function acc_companies(PDO $pdo): array
{
    $all = $pdo->query('SELECT * FROM np_company ORDER BY is_active DESC, name')->fetchAll();
    return array_values(array_filter($all, static fn ($c) => acc_can_open_company($pdo, $c)));
}

/** Company password (like TallyVault): unlocked once per sign-in. */
function acc_company_unlocked(array $company): bool
{
    return (int) $company['vault_enabled'] !== 1 || !empty($_SESSION['np_unlocked'][(int) $company['company_id']]);
}

/** A company the user picked but has not unlocked yet (set by acc_company). */
function acc_locked_company(): ?array
{
    return $GLOBALS['acc_locked_company'] ?? null;
}

/**
 * The company the user is working in: the one chosen this session, else the first one they may open. A company with
 * a password returns null until it is unlocked; acc_locked_company() then says which one is waiting.
 */
function acc_company(PDO $pdo): ?array
{
    $GLOBALS['acc_locked_company'] = null;
    $row = null;
    $id = (int) ($_SESSION['np_company_id'] ?? 0);

    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT * FROM np_company WHERE company_id = ? AND is_active = 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch() ?: null;
        if ($row && !acc_can_open_company($pdo, $row)) {
            $row = null;
        }
    }

    if (!$row) {
        foreach (acc_companies($pdo) as $candidate) {
            if ((int) $candidate['is_active'] === 1) {
                $row = $candidate;
                break;
            }
        }
    }

    if (!$row) {
        unset($_SESSION['np_company_id']);
        return null;
    }

    $_SESSION['np_company_id'] = (int) $row['company_id'];
    if (!acc_company_unlocked($row)) {
        $GLOBALS['acc_locked_company'] = $row;
        return null;
    }
    acc_fmt($row);
    return $row;
}

/**
 * Edit log (TallyPrime "Enable Edit Log"): one row per create / change / reversal, with before and after values.
 * Written only when the company has the log on, unless $force (used for switching the log itself off).
 */
function acc_log(PDO $pdo, array $company, string $entity, ?int $entityId, string $action, string $summary, ?array $before = null, ?array $after = null, bool $force = false): void
{
    if (!$force && (int) ($company['edit_log_enabled'] ?? 0) !== 1) {
        return;
    }
    foreach ([&$before, &$after] as &$data) {
        if (is_array($data)) {
            unset($data['vault_hash'], $data['csrf_token'], $data['post_token']);
        }
    }
    unset($data);
    $pdo->prepare('INSERT INTO np_edit_log (company_id, entity, entity_id, action, summary, before_json, after_json, staff_id, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([(int) $company['company_id'], $entity, $entityId, $action, mb_substr($summary, 0, 500),
            $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE), $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
            current_staff_id(), mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
}

/** Seeds the standard groups and ledgers for a new company (caller holds the transaction). */
function acc_seed_company(PDO $pdo, int $companyId, ?string $staff): void
{
    if ($staff) {
        $pdo->prepare('INSERT IGNORE INTO np_company_access (company_id, staff_id, granted_by) VALUES (?, ?, ?)')->execute([$companyId, $staff, $staff]);
    }
    $ids = [];
    $insert = $pdo->prepare('INSERT INTO np_account_group (company_id, name, parent_id, nature, is_system, sort_order) VALUES (?, ?, ?, ?, 1, ?)');

    foreach (ACC_DEFAULT_GROUPS as $i => [$name, $parent, $nature]) {
        $insert->execute([$companyId, $name, $parent === null ? null : $ids[$parent], $nature, $i + 1]);
        $ids[$name] = (int) $pdo->lastInsertId();
    }

    $account = $pdo->prepare('INSERT INTO np_account (company_id, group_id, code, name, system_key, created_by) VALUES (?, ?, ?, ?, ?, ?)');

    foreach (ACC_DEFAULT_ACCOUNTS as [$code, $name, $group, $key]) {
        $account->execute([$companyId, $ids[$group], $code, $name, $key, $staff]);
    }

    // Tax codes (v6): standard VAT at the company rate (default), zero-rated and exempt.
    $rate = (float) $pdo->query('SELECT vat_rate FROM np_company WHERE company_id = ' . $companyId)->fetchColumn();
    $vatOut = $pdo->query("SELECT account_id FROM np_account WHERE company_id = $companyId AND system_key = 'vat_output'")->fetchColumn() ?: null;
    $tax = $pdo->prepare('INSERT INTO np_tax_code (company_id, code, name, kind, rate, account_id, is_default, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $tax->execute([$companyId, 'VAT', 'VAT ' . rtrim(rtrim(number_format($rate, 2), '0'), '.') . '%', 'Standard', $rate, $vatOut, 1, 'Standard rate on most goods and services']);
    $tax->execute([$companyId, 'ZERO', 'Zero-rated (0%)', 'Zero-rated', 0, $vatOut, 0, 'Taxable at 0%, e.g. exports and basic food items']);
    $tax->execute([$companyId, 'EXEMPT', 'Exempt (no VAT)', 'Exempt', 0, null, 0, 'Outside VAT, e.g. medical and educational services']);

    // Withholding tax classes (v12); rates are editable on the Withholding Tax page.
    $wht = $pdo->prepare('INSERT INTO np_wht_code (company_id, code, name, rate, authority, description) VALUES (?, ?, ?, ?, ?, ?)');
    foreach (ACC_DEFAULT_WHT as [$code, $name, $whtRate, $desc]) {
        $wht->execute([$companyId, $code, $name, $whtRate, 'FIRS', $desc]);
    }

    // Inventory starting point, as in Tally: units Nos / Pcs / Kg and the "Main Location" warehouse.
    $pdo->prepare("INSERT IGNORE INTO np_uom (company_id, code, name, decimals) VALUES (?, 'NOS', 'Numbers', 0), (?, 'PCS', 'Pieces', 0), (?, 'KG', 'Kilograms', 3)")->execute([$companyId, $companyId, $companyId]);
    $pdo->prepare("INSERT IGNORE INTO np_warehouse (company_id, code, name) VALUES (?, 'MAIN', 'Main Location')")->execute([$companyId]);
}

// ---------------------------------------------------------------- chart of accounts

function acc_groups(PDO $pdo, int $companyId): array
{
    $stmt = $pdo->prepare('SELECT * FROM np_account_group WHERE company_id = ? ORDER BY sort_order, name');
    $stmt->execute([$companyId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['group_id']] = $row;
    }
    return $rows;
}

/** Top-level (primary) group id for a group. */
function acc_primary_group(array $groups, int $groupId): int
{
    $guard = 0;
    while (isset($groups[$groupId]) && $groups[$groupId]['parent_id'] !== null && $guard++ < 20) {
        $groupId = (int) $groups[$groupId]['parent_id'];
    }
    return $groupId;
}

/** Group path label, e.g. "Current Assets › Sundry Debtors". */
function acc_group_path(array $groups, int $groupId): string
{
    $parts = [];
    $guard = 0;
    while (isset($groups[$groupId]) && $guard++ < 20) {
        array_unshift($parts, (string) $groups[$groupId]['name']);
        if ($groups[$groupId]['parent_id'] === null) {
            break;
        }
        $groupId = (int) $groups[$groupId]['parent_id'];
    }
    return implode(' › ', $parts);
}

function acc_group_id_by_name(PDO $pdo, int $companyId, string $name): ?int
{
    $stmt = $pdo->prepare('SELECT group_id FROM np_account_group WHERE company_id = ? AND name = ?');
    $stmt->execute([$companyId, $name]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

/** All groups at or under the named group (by id). */
function acc_group_subtree(array $groups, int $rootId): array
{
    $ids = [$rootId];
    $changed = true;
    while ($changed) {
        $changed = false;
        foreach ($groups as $id => $group) {
            if ($group['parent_id'] !== null && in_array((int) $group['parent_id'], $ids, true) && !in_array($id, $ids, true)) {
                $ids[] = $id;
                $changed = true;
            }
        }
    }
    return $ids;
}

/** Accounts with group, customer link and signed balance up to $asAt (inclusive). */
function acc_accounts(PDO $pdo, int $companyId, ?string $asAt = null, bool $activeOnly = false): array
{
    $sql = "SELECT a.*, g.name AS group_name, g.nature, c.customer_id, sp.supplier_id,
                   COALESCE(SUM(l.debit), 0) AS dr_total, COALESCE(SUM(l.credit), 0) AS cr_total,
                   COUNT(l.line_id) AS line_count
            FROM np_account a
            JOIN np_account_group g ON g.group_id = a.group_id
            LEFT JOIN np_customer c ON c.account_id = a.account_id
            LEFT JOIN np_supplier sp ON sp.account_id = a.account_id
            LEFT JOIN (
                SELECT vl.line_id, vl.account_id, vl.debit, vl.credit
                FROM np_voucher_line vl
                JOIN np_voucher v ON v.voucher_id = vl.voucher_id AND v.status IN " . ACC_LIVE . "
                WHERE vl.company_id = :cid1" . ($asAt !== null ? ' AND v.voucher_date <= :asat' : '') . "
            ) l ON l.account_id = a.account_id
            WHERE a.company_id = :cid2" . ($activeOnly ? ' AND a.is_active = 1' : '') . "
            GROUP BY a.account_id
            ORDER BY a.code";
    $stmt = $pdo->prepare($sql);
    $params = ['cid1' => $companyId, 'cid2' => $companyId];
    if ($asAt !== null) {
        $params['asat'] = $asAt;
    }
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $opening = acc_signed_opening($row);
        $row['balance'] = round($opening + (float) $row['dr_total'] - (float) $row['cr_total'], 2);
        $rows[(int) $row['account_id']] = $row;
    }
    return $rows;
}

function acc_signed_opening(array $account): float
{
    $amount = (float) $account['opening_balance'];
    return $account['opening_type'] === 'Cr' ? -$amount : $amount;
}

function acc_system_account(PDO $pdo, int $companyId, string $key): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM np_account WHERE company_id = ? AND system_key = ? AND is_active = 1');
    $stmt->execute([$companyId, $key]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Tax codes of a company (Setup > Tax Configuration), default first. */
function acc_tax_codes(PDO $pdo, int $companyId, bool $activeOnly = true): array
{
    $stmt = $pdo->prepare('SELECT t.*, a.name AS account_name, a.code AS account_code FROM np_tax_code t LEFT JOIN np_account a ON a.account_id = t.account_id
        WHERE t.company_id = ?' . ($activeOnly ? ' AND t.is_active = 1' : '') . ' ORDER BY t.is_default DESC, t.is_active DESC, t.rate DESC, t.code');
    $stmt->execute([$companyId]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['tax_code_id']] = $row;
    }
    return $rows;
}

/** Price per stock item on each active price list: [price_list_id => [item_id => rate]]. */
function acc_price_map(PDO $pdo, int $companyId): array
{
    $stmt = $pdo->prepare('SELECT i.price_list_id, i.item_id, i.rate FROM np_price_list_item i JOIN np_price_list p ON p.price_list_id = i.price_list_id WHERE p.company_id = ? AND p.is_active = 1');
    $stmt->execute([$companyId]);
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $map[(int) $r['price_list_id']][(int) $r['item_id']] = (float) $r['rate'];
    }
    return $map;
}

/** Cash and bank ledgers (receipt deposit targets). */
function acc_cash_bank_accounts(PDO $pdo, int $companyId): array
{
    $stmt = $pdo->prepare(
        "SELECT a.account_id, a.code, a.name, g.name AS group_name
         FROM np_account a JOIN np_account_group g ON g.group_id = a.group_id
         WHERE a.company_id = ? AND a.is_active = 1 AND g.name IN ('Cash-in-Hand', 'Bank Accounts')
         ORDER BY g.name DESC, a.code"
    );
    $stmt->execute([$companyId]);
    return $stmt->fetchAll();
}

/** Next free numeric code in the nature's range (Asset 1xxx, Liability 2xxx, Equity 3xxx, Income 4xxx, Expense 5xxx-6xxx). */
function acc_next_account_code(PDO $pdo, int $companyId, string $nature): string
{
    $start = ['Asset' => 1000, 'Liability' => 2000, 'Equity' => 3000, 'Income' => 4000, 'Expense' => 5000][$nature] ?? 9000;
    $end = $nature === 'Expense' ? 6999 : $start + 999;
    $stmt = $pdo->prepare("SELECT code FROM np_account WHERE company_id = ? AND code REGEXP '^[0-9]+$'");
    $stmt->execute([$companyId]);
    $max = $start;
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
        $n = (int) $code;
        if ($n >= $start && $n <= $end && $n >= $max) {
            $max = $n;
        }
    }
    $next = (int) (floor($max / 10) * 10) + 10;
    return (string) min($next, $end);
}

// ---------------------------------------------------------------- vouchers

/** Next document number for a company, e.g. SI-00001. Must run inside a transaction. */
function acc_next_number(PDO $pdo, int $companyId, string $key, string $prefix): string
{
    $pdo->prepare('INSERT IGNORE INTO np_counter (company_id, counter_key, next_no) VALUES (?, ?, 1)')->execute([$companyId, $key]);
    $stmt = $pdo->prepare('SELECT next_no FROM np_counter WHERE company_id = ? AND counter_key = ? FOR UPDATE');
    $stmt->execute([$companyId, $key]);
    $next = (int) $stmt->fetchColumn();
    $pdo->prepare('UPDATE np_counter SET next_no = next_no + 1 WHERE company_id = ? AND counter_key = ?')->execute([$companyId, $key]);
    return $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
}

/** Inserts a voucher's ledger lines after checking they balance. $lines: [[account_id, debit, credit, narration], ...]. */
function acc_post_lines(PDO $pdo, int $companyId, int $voucherId, array $lines): void
{
    $dr = 0.0;
    $cr = 0.0;
    foreach ($lines as $line) {
        $dr += round((float) $line[1], 2);
        $cr += round((float) $line[2], 2);
    }
    if (abs($dr - $cr) > 0.004 || $dr <= 0) {
        throw new RuntimeException('The entry does not balance (debit ' . number_format($dr, 2) . ', credit ' . number_format($cr, 2) . ').');
    }

    $insert = $pdo->prepare('INSERT INTO np_voucher_line (voucher_id, company_id, account_id, debit, credit, narration, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($lines) as $i => $line) {
        $insert->execute([$voucherId, $companyId, (int) $line[0], round((float) $line[1], 2), round((float) $line[2], 2), $line[3] ?? null, $i + 1]);
    }
}

function acc_voucher(PDO $pdo, int $companyId, int $voucherId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT v.*, c.name AS customer_name, c.code AS customer_code, c.address AS customer_address, c.phone AS customer_phone,
                c.email AS customer_email, c.tax_id AS customer_tax_id, s.staffname AS created_by_name, rv.voucher_no AS reversed_by_no,
                sp.name AS supplier_name, sp.code AS supplier_code, sp.address AS supplier_address, sp.phone AS supplier_phone,
                sp.email AS supplier_email, sp.tax_id AS supplier_tax_id
         FROM np_voucher v
         LEFT JOIN np_customer c ON c.customer_id = v.customer_id
         LEFT JOIN np_supplier sp ON sp.supplier_id = v.supplier_id
         LEFT JOIN staff s ON s.staffID = v.created_by
         LEFT JOIN np_voucher rv ON rv.voucher_id = v.reversed_by
         WHERE v.voucher_id = ? AND v.company_id = ?'
    );
    $stmt->execute([$voucherId, $companyId]);
    $voucher = $stmt->fetch();
    if (!$voucher) {
        return null;
    }

    $lines = $pdo->prepare(
        'SELECT l.*, a.code, a.name AS account_name FROM np_voucher_line l JOIN np_account a ON a.account_id = l.account_id
         WHERE l.voucher_id = ? ORDER BY l.sort_order'
    );
    $lines->execute([$voucherId]);
    $voucher['lines'] = $lines->fetchAll();

    $items = $pdo->prepare('SELECT ii.*, it.code AS stock_code, it.tracking, w.name AS warehouse_name FROM np_invoice_item ii LEFT JOIN np_item it ON it.item_id = ii.stock_item_id LEFT JOIN np_warehouse w ON w.warehouse_id = ii.warehouse_id WHERE ii.voucher_id = ? ORDER BY ii.sort_order');
    $items->execute([$voucherId]);
    $voucher['items'] = $items->fetchAll();
    // Batch / serial numbers (v11): what left with the invoice or its delivery note, or came back on a credit note.
    if (array_filter($voucher['items'], static fn ($i) => ($i['tracking'] ?? 'None') !== 'None')) {
        require_once __DIR__ . '/../inventory/inv_lib.php';
        $lots = [];
        if ($voucher['voucher_type'] === 'Sales') {
            $lots = (inv_doc_lots($pdo, 'Sale', [$voucherId])[$voucherId] ?? []) + (!empty($voucher['delivery_id']) ? (inv_doc_lots($pdo, 'Delivery', [(int) $voucher['delivery_id']])[(int) $voucher['delivery_id']] ?? []) : []);
        } elseif ($voucher['voucher_type'] === 'CreditNote') {
            $lots = inv_doc_lots($pdo, 'Return', [$voucherId])[$voucherId] ?? [];
        }
        foreach ($voucher['items'] as &$it) {
            $it['lots_text'] = $it['stock_item_id'] ? inv_lots_text($lots[(int) $it['stock_item_id']] ?? [], (string) $it['tracking']) : '';
        }
        unset($it);
    }

    if (in_array($voucher['voucher_type'], ['Sales', 'Purchase'], true)) {
        $alloc = $pdo->prepare(
            "SELECT a.amount, r.voucher_no, r.voucher_date FROM np_receipt_allocation a
             JOIN np_voucher r ON r.voucher_id = a.receipt_voucher_id AND r.status = 'Posted'
             WHERE a.invoice_voucher_id = ? ORDER BY r.voucher_date, r.voucher_id"
        );
        $alloc->execute([$voucherId]);
        $voucher['allocations'] = $alloc->fetchAll();
    } elseif (in_array($voucher['voucher_type'], ['Receipt', 'Payment', 'CreditNote'], true)) {
        $alloc = $pdo->prepare(
            'SELECT a.amount, i.voucher_no, i.voucher_date, i.total FROM np_receipt_allocation a
             JOIN np_voucher i ON i.voucher_id = a.invoice_voucher_id WHERE a.receipt_voucher_id = ? ORDER BY i.voucher_date'
        );
        $alloc->execute([$voucherId]);
        $voucher['allocations'] = $alloc->fetchAll();
    } else {
        $voucher['allocations'] = [];
    }
    $voucher['paid'] = round(array_sum(array_map(static fn ($a) => (float) $a['amount'], $voucher['allocations'])), 2);

    return $voucher;
}

/** Posted invoices with their paid and outstanding amounts. */
function acc_invoices(PDO $pdo, int $companyId, array $filters = []): array
{
    $where = ["v.company_id = :cid", "v.voucher_type = 'Sales'"];
    $params = ['cid' => $companyId];
    if (!empty($filters['customer_id'])) {
        $where[] = 'v.customer_id = :cust';
        $params['cust'] = (int) $filters['customer_id'];
    }
    if (!empty($filters['from'])) {
        $where[] = 'v.voucher_date >= :from';
        $params['from'] = $filters['from'];
    }
    if (!empty($filters['to'])) {
        $where[] = 'v.voucher_date <= :to';
        $params['to'] = $filters['to'];
    }
    if (!empty($filters['posted_only'])) {
        $where[] = "v.status = 'Posted'";
    }

    $stmt = $pdo->prepare(
        "SELECT v.*, c.name AS customer_name, c.code AS customer_code,
                COALESCE((SELECT SUM(a.amount) FROM np_receipt_allocation a
                          JOIN np_voucher r ON r.voucher_id = a.receipt_voucher_id AND r.status = 'Posted'
                          WHERE a.invoice_voucher_id = v.voucher_id), 0) AS paid
         FROM np_voucher v JOIN np_customer c ON c.customer_id = v.customer_id
         WHERE " . implode(' AND ', $where) . '
         ORDER BY v.voucher_date DESC, v.voucher_id DESC'
    );
    $stmt->execute($params);

    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $row['paid'] = round((float) $row['paid'], 2);
        $row['outstanding'] = $row['status'] === 'Posted' ? round((float) $row['total'] - $row['paid'], 2) : 0.0;
        $rows[] = $row;
    }

    if (!empty($filters['open_only'])) {
        $rows = array_values(array_filter($rows, static fn ($r) => $r['outstanding'] > 0.004));
    }

    return $rows;
}

/** Receivables ageing by customer: current (not yet due) and 1-30 / 31-60 / 61-90 / 90+ days past due. */
function acc_ageing(PDO $pdo, int $companyId, string $asAt): array
{
    $buckets = [];
    foreach (acc_invoices($pdo, $companyId, ['posted_only' => true, 'open_only' => true, 'to' => $asAt]) as $inv) {
        $due = $inv['due_date'] ?: $inv['voucher_date'];
        $days = (int) floor((strtotime($asAt) - strtotime($due)) / 86400);
        $band = $days <= 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'd90p')));
        $key = (int) $inv['customer_id'];
        $buckets[$key] ??= ['customer' => $inv['customer_name'], 'code' => $inv['customer_code'], 'current' => 0, 'd30' => 0, 'd60' => 0, 'd90' => 0, 'd90p' => 0, 'total' => 0, 'count' => 0];
        $buckets[$key][$band] += $inv['outstanding'];
        $buckets[$key]['total'] += $inv['outstanding'];
        $buckets[$key]['count']++;
    }
    uasort($buckets, static fn ($a, $b) => $b['total'] <=> $a['total']);
    return $buckets;
}

// ---------------------------------------------------------------- trial balance

/** Start of the financial year that contains $date, from the company's FY start month/day. */
function acc_fy_start_for(array $company, string $date): string
{
    $md = date('m-d', strtotime((string) $company['fy_start']));
    $year = (int) date('Y', strtotime($date));
    $candidate = $year . '-' . $md;
    return $candidate <= $date ? $candidate : ($year - 1) . '-' . $md;
}

/**
 * Trial balance for [from, to]. Balance-sheet ledgers carry opening + all earlier entries; income and expense
 * ledgers restart at the financial year start, and earlier years' net result is carried as "Profit & Loss A/c".
 * Signed amounts are Dr-positive.
 */
function acc_trial_balance(PDO $pdo, array $company, string $from, string $to): array
{
    $cid = (int) $company['company_id'];
    $fyStart = acc_fy_start_for($company, $from);
    $groups = acc_groups($pdo, $cid);

    $stmt = $pdo->prepare(
        "SELECT a.account_id,
                SUM(CASE WHEN v.voucher_date < :from1 THEN l.debit - l.credit ELSE 0 END) AS before_from,
                SUM(CASE WHEN v.voucher_date < :fy THEN l.debit - l.credit ELSE 0 END) AS before_fy,
                SUM(CASE WHEN v.voucher_date >= :from2 AND v.voucher_date <= :to1 THEN l.debit ELSE 0 END) AS period_dr,
                SUM(CASE WHEN v.voucher_date >= :from3 AND v.voucher_date <= :to2 THEN l.credit ELSE 0 END) AS period_cr
         FROM np_voucher_line l
         JOIN np_voucher v ON v.voucher_id = l.voucher_id AND v.status IN " . ACC_LIVE . "
         JOIN np_account a ON a.account_id = l.account_id
         WHERE l.company_id = :cid AND v.voucher_date <= :to3
         GROUP BY a.account_id"
    );
    $stmt->execute(['from1' => $from, 'fy' => $fyStart, 'from2' => $from, 'to1' => $to, 'from3' => $from, 'to2' => $to, 'cid' => $cid, 'to3' => $to]);
    $moves = [];
    foreach ($stmt->fetchAll() as $row) {
        $moves[(int) $row['account_id']] = $row;
    }

    $accounts = $pdo->prepare('SELECT a.*, g.nature FROM np_account a JOIN np_account_group g ON g.group_id = a.group_id WHERE a.company_id = ? ORDER BY a.code');
    $accounts->execute([$cid]);

    $rows = [];
    $openingDiff = 0.0;
    $priorPl = 0.0;

    foreach ($accounts->fetchAll() as $acc) {
        $m = $moves[(int) $acc['account_id']] ?? ['before_from' => 0, 'before_fy' => 0, 'period_dr' => 0, 'period_cr' => 0];
        $openingSigned = acc_signed_opening($acc);
        $openingDiff += $openingSigned;
        $revenue = in_array($acc['nature'], ['Income', 'Expense'], true);

        if ($revenue) {
            // Earlier financial years close into Profit & Loss A/c.
            $priorPl += $openingSigned + (float) $m['before_fy'];
            $opening = (float) $m['before_from'] - (float) $m['before_fy'];
        } else {
            $opening = $openingSigned + (float) $m['before_from'];
        }

        $dr = (float) $m['period_dr'];
        $cr = (float) $m['period_cr'];
        $closing = round($opening + $dr - $cr, 2);
        $primary = acc_primary_group($groups, (int) $acc['group_id']);

        $rows[] = [
            'account_id' => (int) $acc['account_id'],
            'code' => $acc['code'],
            'name' => $acc['name'],
            'group_id' => (int) $acc['group_id'],
            'group' => $groups[(int) $acc['group_id']]['name'] ?? '',
            'primary_id' => $primary,
            'primary' => $groups[$primary]['name'] ?? 'Other',
            'nature' => $acc['nature'],
            'opening' => round($opening, 2),
            'debit' => round($dr, 2),
            'credit' => round($cr, 2),
            'closing' => $closing,
        ];
    }

    $special = [];
    if (abs($priorPl) > 0.004) {
        $special[] = ['account_id' => 0, 'code' => '', 'name' => 'Profit & Loss A/c (earlier years)', 'group' => 'Capital Account', 'primary' => 'Capital Account',
            'nature' => 'Equity', 'opening' => round($priorPl, 2), 'debit' => 0.0, 'credit' => 0.0, 'closing' => round($priorPl, 2)];
    }
    if (abs($openingDiff) > 0.004) {
        // Opening balances that do not agree, shown on the opposite side so the trial balance still totals.
        $special[] = ['account_id' => 0, 'code' => '', 'name' => 'Difference in opening balances', 'group' => '', 'primary' => 'Opening difference',
            'nature' => '', 'opening' => round(-$openingDiff, 2), 'debit' => 0.0, 'credit' => 0.0, 'closing' => round(-$openingDiff, 2)];
    }

    // Order: primary groups in seeded order.
    $order = [];
    foreach ($groups as $id => $group) {
        if ($group['parent_id'] === null) {
            $order[$group['name']] = (int) $group['sort_order'];
        }
    }
    usort($rows, static fn ($a, $b) => [($order[$a['primary']] ?? 999), $a['code']] <=> [($order[$b['primary']] ?? 999), $b['code']]);

    $totals = ['opening_dr' => 0.0, 'opening_cr' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'closing_dr' => 0.0, 'closing_cr' => 0.0];
    foreach (array_merge($rows, $special) as $row) {
        $totals['opening_dr'] += max($row['opening'], 0);
        $totals['opening_cr'] += max(-$row['opening'], 0);
        $totals['debit'] += $row['debit'];
        $totals['credit'] += $row['credit'];
        $totals['closing_dr'] += max($row['closing'], 0);
        $totals['closing_cr'] += max(-$row['closing'], 0);
    }
    $totals = array_map(static fn ($v) => round($v, 2), $totals);

    return ['rows' => $rows, 'special' => $special, 'totals' => $totals, 'fy_start' => $fyStart, 'opening_difference' => round($openingDiff, 2)];
}

/** Ledger statement for one account between two dates, with running balance. */
function acc_statement(PDO $pdo, int $companyId, int $accountId, string $from, string $to): ?array
{
    $acc = $pdo->prepare('SELECT a.*, g.name AS group_name, g.nature FROM np_account a JOIN np_account_group g ON g.group_id = a.group_id WHERE a.account_id = ? AND a.company_id = ?');
    $acc->execute([$accountId, $companyId]);
    $account = $acc->fetch();
    if (!$account) {
        return null;
    }

    $before = $pdo->prepare("SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM np_voucher_line l JOIN np_voucher v ON v.voucher_id = l.voucher_id AND v.status IN " . ACC_LIVE . " WHERE l.account_id = ? AND v.voucher_date < ?");
    $before->execute([$accountId, $from]);
    $opening = round(acc_signed_opening($account) + (float) $before->fetchColumn(), 2);

    $stmt = $pdo->prepare(
        "SELECT v.voucher_id, v.voucher_type, v.voucher_no, v.voucher_date, v.narration, l.debit, l.credit,
                (SELECT GROUP_CONCAT(DISTINCT a2.name ORDER BY a2.name SEPARATOR ', ') FROM np_voucher_line l2
                 JOIN np_account a2 ON a2.account_id = l2.account_id WHERE l2.voucher_id = v.voucher_id AND l2.account_id <> l.account_id) AS against
         FROM np_voucher_line l JOIN np_voucher v ON v.voucher_id = l.voucher_id AND v.status IN " . ACC_LIVE . "
         WHERE l.account_id = ? AND v.voucher_date BETWEEN ? AND ?
         ORDER BY v.voucher_date, v.voucher_id, l.sort_order"
    );
    $stmt->execute([$accountId, $from, $to]);

    $running = $opening;
    $entries = [];
    foreach ($stmt->fetchAll() as $row) {
        $running = round($running + (float) $row['debit'] - (float) $row['credit'], 2);
        $row['balance'] = $running;
        $entries[] = $row;
    }

    return ['account' => $account, 'opening' => $opening, 'entries' => $entries, 'closing' => $running];
}

/** Amount in words from the company's currency names, e.g. "One hundred and twenty naira, fifty kobo only". */
function acc_amount_words(float $amount, array $company): string
{
    $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
    $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
    $chunk = static function (int $n) use ($ones, $tens): string {
        $out = [];
        if ($n >= 100) {
            $out[] = $ones[intdiv($n, 100)] . ' hundred';
            $n %= 100;
            if ($n) {
                $out[] = 'and';
            }
        }
        if ($n >= 20) {
            $out[] = $tens[intdiv($n, 10)] . ($n % 10 ? '-' . $ones[$n % 10] : '');
        } elseif ($n > 0) {
            $out[] = $ones[$n];
        }
        return implode(' ', $out);
    };
    $places = max(0, min(2, (int) ($company['words_decimal_places'] ?? 2)));
    $amount = round($amount, $places);
    $whole = (int) floor($amount);
    $minor = $places === 0 ? 0 : (int) round(($amount - $whole) * (10 ** $places));
    // Millions system (thousand, million, billion) or, when the company shows amounts in lakhs, the Indian system
    // (thousand, lakh, crore), matching how the figures themselves are grouped.
    $lakhs = (int) ($company['show_millions'] ?? 1) !== 1;
    $words = static function (int $n) use (&$words, $chunk, $lakhs): array {
        $parts = [];
        if ($lakhs) {
            if ($n >= 10000000) {
                $parts[] = implode(', ', $words(intdiv($n, 10000000))) . ' crore';
                $n %= 10000000;
            }
            foreach ([100000 => ' lakh', 1000 => ' thousand'] as $size => $label) {
                if ($n >= $size) {
                    $parts[] = $chunk(intdiv($n, $size)) . $label;
                    $n %= $size;
                }
            }
            if ($n) {
                $parts[] = $chunk($n);
            }
            return $parts;
        }
        $scales = ['', ' thousand', ' million', ' billion', ' trillion'];
        $i = 0;
        while ($n > 0 && $i < count($scales)) {
            if ($n % 1000) {
                array_unshift($parts, $chunk($n % 1000) . $scales[$i]);
            }
            $n = intdiv($n, 1000);
            $i++;
        }
        return $parts;
    };
    $parts = $whole === 0 ? ['zero'] : $words($whole);
    $major = mb_strtolower((string) ($company['currency_formal_name'] ?: $company['currency_code']));
    $minorName = mb_strtolower((string) ($company['decimal_word'] ?: ''));
    $text = implode(', ', $parts) . ' ' . $major . ($minor && $minorName !== '' ? ', ' . $chunk($minor) . ' ' . $minorName : '') . ' only';
    return ucfirst($text);
}

// ---------------------------------------------------------------- reconciliation

/**
 * Cross-checks beyond a balanced trial balance, as at $asAt. Each check: [label, ok, detail].
 *  1. Every live voucher balances (debits = credits).
 *  2. Sundry Debtors control (group total) = sum of individual customer ledgers.
 *  3. Per customer: ledger movement = posted invoices - posted receipts (sales and receipt vouchers only),
 *     and (invoices outstanding) - (receipts not yet allocated) = ledger movement.
 *  4. No invoice is allocated more than its total; no receipt allocates more than it received.
 *  5. Every reversed voucher has exactly one reversal of equal value.
 *  6. Sundry Creditors control (group total) = sum of individual supplier ledgers (v4).
 */
function acc_reconcile(PDO $pdo, int $companyId, string $asAt): array
{
    $checks = [];
    $live = ACC_LIVE;

    $stmt = $pdo->prepare("SELECT v.voucher_no, ROUND(SUM(l.debit), 2) dr, ROUND(SUM(l.credit), 2) cr FROM np_voucher v JOIN np_voucher_line l ON l.voucher_id = v.voucher_id
        WHERE v.company_id = ? AND v.status IN $live AND v.voucher_date <= ? GROUP BY v.voucher_id HAVING ABS(dr - cr) > 0.004");
    $stmt->execute([$companyId, $asAt]);
    $bad = $stmt->fetchAll();
    $checks[] = ['Every voucher balances', !$bad, $bad ? count($bad) . ' unbalanced: ' . implode(', ', array_column($bad, 'voucher_no')) : 'Debits equal credits on every voucher'];

    $accounts = acc_accounts($pdo, $companyId, $asAt);
    $groups = acc_groups($pdo, $companyId);
    $sundry = acc_group_id_by_name($pdo, $companyId, 'Sundry Debtors');
    $tree = $sundry ? acc_group_subtree($groups, $sundry) : [];
    $control = 0.0;
    $customerSum = 0.0;
    foreach ($accounts as $a) {
        if (in_array((int) $a['group_id'], $tree, true)) {
            $control += $a['balance'];
        }
        if ($a['customer_id']) {
            $customerSum += $a['balance'];
        }
    }
    $checks[] = ['Debtors control = customer ledgers', abs($control - $customerSum) < 0.01, 'Sundry Debtors ' . number_format($control, 2) . ' · customers ' . number_format($customerSum, 2)];

    // Payables (v4): Sundry Creditors control = supplier ledgers; each supplier's unpaid bills less unallocated payments
    // equal their ledger movement (bill-wise payables agree with the books).
    $creditors = acc_group_id_by_name($pdo, $companyId, 'Sundry Creditors');
    $ctree = $creditors ? acc_group_subtree($groups, $creditors) : [];
    $cControl = 0.0;
    $supplierSum = 0.0;
    foreach ($accounts as $a) {
        if (in_array((int) $a['group_id'], $ctree, true)) {
            $cControl += $a['balance'];
        }
        if ($a['supplier_id']) {
            $supplierSum += $a['balance'];
        }
    }
    $checks[] = ['Creditors control = supplier ledgers', abs($cControl - $supplierSum) < 0.01, 'Sundry Creditors ' . number_format(-$cControl, 2) . ' Cr · suppliers ' . number_format(-$supplierSum, 2) . ' Cr'];

    // As at $asAt: a voucher counts if dated by then, less any reversal also dated by then (a later reversal does not
    // change history). Allocations count while neither the receipt nor the invoice has been reversed by then.
    $notReversedBy = static fn (string $alias, string $param) => "NOT EXISTS (SELECT 1 FROM np_voucher x WHERE x.reversal_of = $alias.voucher_id AND x.voucher_type = 'Reversal' AND x.voucher_date <= :$param)";
    $cust = $pdo->prepare("SELECT c.customer_id, c.name, c.account_id,
            COALESCE((SELECT SUM(v.total) FROM np_voucher v WHERE v.customer_id = c.customer_id AND v.voucher_type IN ('Sales', 'Refund') AND v.status IN $live AND v.voucher_date <= :a1 AND " . $notReversedBy('v', 'r1') . "), 0) AS invoiced,
            COALESCE((SELECT SUM(v.total) FROM np_voucher v WHERE v.customer_id = c.customer_id AND v.voucher_type IN ('Receipt', 'CreditNote') AND v.status IN $live AND v.voucher_date <= :a2 AND " . $notReversedBy('v', 'r2') . "), 0) AS received,
            COALESCE((SELECT SUM(a.amount) FROM np_receipt_allocation a
                      JOIN np_voucher r ON r.voucher_id = a.receipt_voucher_id AND r.status IN $live AND r.voucher_date <= :a3
                      JOIN np_voucher i ON i.voucher_id = a.invoice_voucher_id
                      WHERE r.customer_id = c.customer_id AND " . $notReversedBy('r', 'r3') . " AND " . $notReversedBy('i', 'r4') . "), 0) AS allocated
        FROM np_customer c WHERE c.company_id = :cid");
    $cust->execute(['a1' => $asAt, 'r1' => $asAt, 'a2' => $asAt, 'r2' => $asAt, 'a3' => $asAt, 'r3' => $asAt, 'r4' => $asAt, 'cid' => $companyId]);
    $mismatch = [];
    foreach ($cust->fetchAll() as $c) {
        $acc = $accounts[(int) $c['account_id']] ?? null;
        $movement = $acc ? round($acc['balance'] - acc_signed_opening($acc), 2) : 0.0;
        $register = round((float) $c['invoiced'] - (float) $c['received'], 2);
        $outstanding = (float) $c['invoiced'] - (float) $c['allocated'];
        $unallocated = (float) $c['received'] - (float) $c['allocated'];
        $bills = round($outstanding - $unallocated, 2);
        if (abs($movement - $register) > 0.004 || abs($movement - $bills) > 0.004) {
            $mismatch[] = $c['name'] . ' (ledger ' . number_format($movement, 2) . ', register ' . number_format($register, 2) . ', bills ' . number_format($bills, 2) . ')';
        }
    }
    $checks[] = ['Customer ledgers = invoice register = bill allocations', !$mismatch, $mismatch ? implode('; ', $mismatch) : 'Every customer agrees across ledger, invoices, receipts and allocations'];

    $over = $pdo->prepare("SELECT i.voucher_no FROM np_voucher i JOIN np_receipt_allocation a ON a.invoice_voucher_id = i.voucher_id JOIN np_voucher r ON r.voucher_id = a.receipt_voucher_id AND r.status = 'Posted'
        WHERE i.company_id = ? GROUP BY i.voucher_id HAVING SUM(a.amount) > MAX(i.total) + 0.004
        UNION SELECT r.voucher_no FROM np_voucher r JOIN np_receipt_allocation a ON a.receipt_voucher_id = r.voucher_id
        WHERE r.company_id = ? AND r.status = 'Posted' GROUP BY r.voucher_id HAVING SUM(a.amount) > MAX(r.total) + 0.004");
    $over->execute([$companyId, $companyId]);
    $overList = $over->fetchAll(PDO::FETCH_COLUMN);
    $checks[] = ['Allocations within limits', !$overList, $overList ? 'Over-allocated: ' . implode(', ', $overList) : 'No invoice or receipt is over-allocated'];

    $rev = $pdo->prepare("SELECT o.voucher_no FROM np_voucher o LEFT JOIN np_voucher x ON x.reversal_of = o.voucher_id AND x.voucher_type = 'Reversal'
        WHERE o.company_id = ? AND o.status = 'Reversed' AND (x.voucher_id IS NULL OR ABS(x.total - o.total) > 0.004)");
    $rev->execute([$companyId]);
    $revBad = $rev->fetchAll(PDO::FETCH_COLUMN);
    $checks[] = ['Reversals complete', !$revBad, $revBad ? 'Missing or unequal reversal: ' . implode(', ', $revBad) : 'Every reversed voucher is offset by an equal reversal'];

    return $checks;
}

// ---------------------------------------------------------------- formatting

/**
 * Number style of the company being worked in (TallyPrime base-currency settings): decimal places, millions
 * (1,234,567) or lakhs (12,34,567) grouping, symbol before or after the amount, with or without a space.
 * acc_company() sets it; acc_fmt() with no argument reads it.
 */
function acc_fmt(?array $company = null): array
{
    static $fmt = ['dec' => 2, 'millions' => true, 'suffix' => false, 'space' => false];
    if ($company !== null) {
        $fmt = ['dec' => max(0, min(2, (int) ($company['decimal_places'] ?? 2))), 'millions' => (int) ($company['show_millions'] ?? 1) === 1,
            'suffix' => (int) ($company['currency_suffix'] ?? 0) === 1, 'space' => (int) ($company['currency_space'] ?? 0) === 1];
    }
    return $fmt;
}

/** Short figure for chart axes: 1.2M, 450K, 900. */
function acc_number_short(float $v): string
{
    $a = abs($v);
    if ($a >= 1e9) return rtrim(rtrim(number_format($v / 1e9, 1), '0'), '.') . 'B';
    if ($a >= 1e6) return rtrim(rtrim(number_format($v / 1e6, 1), '0'), '.') . 'M';
    if ($a >= 1e3) return rtrim(rtrim(number_format($v / 1e3, 1), '0'), '.') . 'K';
    return number_format($v, 0);
}

/** Plain grouped number in the company's style, no symbol. */
function acc_number(float $value): string
{
    $fmt = acc_fmt();
    $text = number_format(abs($value), $fmt['dec'], '.', $fmt['millions'] ? ',' : '');
    if (!$fmt['millions']) {
        // Lakh grouping: last three digits, then pairs.
        [$int, $frac] = array_pad(explode('.', $text, 2), 2, null);
        if (strlen($int) > 3) {
            $head = substr($int, 0, -3);
            $int = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $head) . ',' . substr($int, -3);
        }
        $text = $int . ($frac !== null ? '.' . $frac : '');
    }
    return $text;
}

function acc_with_symbol(string $number, string $symbol): string
{
    if ($symbol === '') {
        return $number;
    }
    $fmt = acc_fmt();
    $gap = $fmt['space'] ? ' ' : '';
    return $fmt['suffix'] ? $number . $gap . $symbol : $symbol . $gap . $number;
}

function acc_money(float|int|string|null $amount, string $symbol = '', bool $blankZero = false): string
{
    $value = round((float) $amount, 2);
    if ($blankZero && abs($value) < 0.005) {
        return '';
    }
    return ($value < 0 ? '-' : '') . acc_with_symbol(acc_number($value), $symbol);
}

/** Signed balance as "1,250.00 Dr" / "Cr". */
function acc_drcr(float $signed, string $symbol = ''): string
{
    if (abs($signed) < 0.005) {
        return acc_with_symbol(acc_number(0), $symbol);
    }
    return acc_with_symbol(acc_number($signed), $symbol) . ($signed > 0 ? ' Dr' : ' Cr');
}

function acc_date(?string $date): string
{
    return $date ? date('d M Y', strtotime($date)) : '';
}

function acc_valid_date(string $value): ?string
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : null;
}

function acc_staff_name(PDO $pdo): string
{
    $staff = current_staff($pdo);
    return (string) ($staff['staffname'] ?? $staff['username'] ?? 'Staff');
}

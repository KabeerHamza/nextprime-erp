<?php

declare(strict_types=1);

/*
 * NextPrime User Manual (2026-10-16, updated 2026-10-17 for the v5 menu). Menu category "User Manual" with eight guides,
 * written for readers who are new to accounting (plain-words boxes and Naira examples); each guide file calls
 * manual_page($pdo, '<topic>'). Content below describes the system as built: keep it in step when features change
 * (owner's standing rule: every portal change updates the manual).
 * The menu follows the 8 modules of "tally 2.png": Setup & Master Data, Sales & Receivables, Procurement & Payables,
 * Inventory & Warehousing, Finance & Accounting, Tax & Compliance (to come), Reports & Analytics (to come),
 * Administration & Control.
 * Client side: search across every guide the reader may open, highlighted matches, table of contents that follows
 * the scroll, "/" to search, collapse / expand sections, jump straight to a section of another guide.
 * Rendered inside landingPage.php (LANDING_FRONT_CONTROLLER) like every module page.
 */

require_once __DIR__ . '/../includes/functions.php';

const MANUAL_TOPICS = [
    'getting_started' => ['Getting Started', 'manual/getting_started.php', 'manual.getting_started', 'fa-rocket', 'Sign in, find your way around the menu and open your company.'],
    'basics' => ['Accounting Basics', 'manual/basics.php', 'manual.basics', 'fa-seedling', 'New to accounting? Every idea NextPrime uses, in plain words with everyday examples.'],
    'walkthrough' => ['First Weeks Walk-through', 'manual/walkthrough.php', 'manual.walkthrough', 'fa-route', 'Follow one small business from creating its company to selling, buying stock and a balanced trial balance.'],
    'accounting' => ['Books & Sales Guide', 'manual/accounting.php', 'manual.accounting', 'fa-book-open', 'Company, chart of accounts, customers, sales invoices, receipts, journals and the trial balance.'],
    'purchasing' => ['Buying & Stock Guide', 'manual/purchasing.php', 'manual.purchasing', 'fa-cart-shopping', 'Suppliers, purchase orders, goods receipts, supplier bills and payments, warehouses and stock.'],
    'banking' => ['Banking & Backups Guide', 'manual/banking.php', 'manual.banking', 'fa-building-columns', 'Matching your books to the bank statement, and keeping a safe copy of all your data.'],
    'tax' => ['Tax Guide', 'manual/tax.php', 'manual.tax', 'fa-file-contract', 'VAT returns, withholding tax on supplier payments, credit notes for suppliers and the tax reports.'],
    'reports' => ['Reports & Analytics Guide', 'manual/reports.php', 'manual.reports', 'fa-chart-simple', 'The Business Dashboard, the Analysis pivot, the Report Centre, and every report at the end of each menu group.'],
    'controls' => ['Controls & Security', 'manual/controls.php', 'manual.controls', 'fa-shield-halved', 'How NextPrime keeps the books safe: permissions, approvals, reversals, closed periods, edit log and passwords.'],
    'administration' => ['Administration Guide', 'manual/administration.php', 'manual.administration', 'fa-user-gear', 'Notifications, the Approvals Inbox, Smart Insights, data import & export, roles and permissions, backups and system settings.'],
];

/** Sections per guide: [id, title, icon, html]. HTML here is trusted, written by the developers. */
function manual_sections(string $topic): array
{
    $open = static fn (string $path, string $label): string => '<a class="mn-open" href="landingPage.php?landing_page=' . rawurlencode($path) . '" data-load-page="' . $path . '"><i class="fa-solid fa-arrow-up-right-from-square"></i> ' . $label . '</a>';
    $steps = static function (array $items): string {
        $h = '<ol class="mn-steps">';
        foreach ($items as $i) {
            $h .= '<li>' . $i . '</li>';
        }
        return $h . '</ol>';
    };
    $plain = static fn (string $text): string => '<div class="mn-plain"><b><i class="fa-solid fa-comment-dots"></i> In plain words</b><p>' . $text . '</p></div>';
    $example = static fn (string $title, string $html): string => '<div class="mn-example"><b><i class="fa-solid fa-lightbulb"></i> Example: ' . $title . '</b>' . $html . '</div>';
    $table = static function (array $head, array $rows): string {
        $h = '<div class="mn-tablewrap"><table class="mn-table mn-grid"><thead><tr>';
        foreach ($head as $c) {
            $h .= '<th>' . $c . '</th>';
        }
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $r) {
            $h .= '<tr>';
            foreach ($r as $c) {
                $h .= '<td>' . $c . '</td>';
            }
            $h .= '</tr>';
        }
        return $h . '</tbody></table></div>';
    };
    $note = static fn (string $kind, string $text): string => '<div class="mn-note ' . $kind . '"><i class="fa-solid ' . ($kind === 'warn' ? 'fa-triangle-exclamation' : ($kind === 'good' ? 'fa-circle-check' : 'fa-lightbulb')) . '"></i><div>' . $text . '</div></div>';
    $flow = static fn (array $items): string => '<div class="mn-flow">' . implode('<i class="fa-solid fa-chevron-right"></i>', array_map(static fn ($s) => '<span>' . $s . '</span>', $items)) . '</div>';
    $menu = static fn (string $module, string $page): string => '<b>' . $module . ' › ' . $page . '</b>';

    switch ($topic) {
        case 'tax':
            return [
                ['overview', 'Tax &amp; Compliance at a glance', 'fa-file-contract',
                    $plain('NextPrime works out VAT on every invoice and bill, so at the end of the month the VAT return is mostly ready. Withholding tax is taken off supplier payments as you pay. This guide shows how to file, pay and keep the records the tax office asks for.')
                    . $table(['Page', 'What it is for'], [
                        [$menu('Tax &amp; Compliance', 'Tax Codes'), 'VAT rates used on invoices and bills: standard, zero-rated, exempt'],
                        [$menu('Tax &amp; Compliance', 'VAT Returns'), 'Prepare, file and pay the monthly VAT return'],
                        [$menu('Tax &amp; Compliance', 'Withholding Tax'), 'WHT deducted from suppliers, their credit notes, remitting to the tax office, WHT rates'],
                        [$menu('Tax &amp; Compliance', 'Tax Reports'), 'Registers, schedules and checks for the tax office'],
                    ])
                    . $flow(['Invoices &amp; bills (VAT)', 'Month end', 'Prepare return', 'File', 'Pay by the 21st'])],
                ['vatreturn', 'Filing a VAT return', 'fa-file-contract',
                    $steps(['In ' . $menu('Tax &amp; Compliance', 'VAT Returns') . ', press <b>Prepare return</b>. The period starts the day after the last return; choose the last day (usually the month end).',
                        'The return is worked out at once, in the order of the VAT form: <b>1</b> standard-rated sales, <b>2</b> zero-rated, <b>3</b> exempt, <b>4</b> total supplies, <b>5</b> output VAT, <b>6</b> purchases with VAT, <b>7</b> input VAT and <b>8</b> VAT payable (or credit).',
                        'Check the <b>Output VAT</b> and <b>Input VAT</b> schedules: every document with the customer or supplier and their TIN. Click a number to open the document.',
                        'Type the acknowledgement number from the tax office\'s portal in <b>Filing reference</b> (optional) and press <b>File return</b>, then press it again to confirm.'])
                    . $example('October', '<p>Output VAT ₦7,650, input VAT ₦3,000: VAT payable <b>₦4,650</b>. NextPrime posts VR-00001: Dr VAT Output ₦7,650 · Cr VAT Input ₦3,000 · Cr VAT Payable ₦4,650.</p>')
                    . $note('tip', 'A document dated in a month already filed (posted late, or reversed after filing) goes into the <b>next</b> return and is marked <b>late</b>, so nothing is missed or counted twice.')
                    . '<p>If input VAT is more than output VAT, the return shows a <b>credit carried forward</b>: it stays on VAT Payable and reduces the next payment.</p>'
                    . $open('tax/vat_returns.php', 'Open VAT Returns')],
                ['vatpay', 'Paying VAT and correcting a return', 'fa-building-columns',
                    $steps(['On a filed return press <b>Pay</b> (or open it and press Pay). The amount due is filled in, less any credit from earlier returns.',
                        'Choose the date, the bank it was paid from and the payment reference (e.g. the RRR), and press <b>Post payment</b>. Part payments are allowed; the return shows <b>Part paid</b> until settled.'])
                    . '<p>The list shows each return\'s status (<b>Due</b>, <b>Part paid</b>, <b>Paid</b>, <b>Nil</b>, <b>Credit c/f</b>) and the date it is due (the 21st of the following month), in red when overdue. <b>Print</b> gives the return with both schedules.</p>'
                    . $note('warn', 'To correct a filed return, reverse its payments first, then open the return and press <b>Reverse return</b> (only the latest return can be reversed). Its entries become free again and are in the next return you file.')],
                ['whtsetup', 'Withholding tax: classes and suppliers', 'fa-hand-holding-hand',
                    '<p>' . $menu('Tax &amp; Compliance', 'Withholding Tax') . ' lists the <b>WHT classes</b>: contracts &amp; supplies, professional &amp; consultancy, rent &amp; hire, commission and directors\' fees, each with a rate and the tax office it is paid to (FIRS for companies, the State IRS for individuals). Edit the rates to the current ones; a payment always keeps the rate it was made at.</p>'
                    . $steps(['On each supplier (Procurement &amp; Payables › Suppliers), enter the <b>TIN</b> and choose their usual <b>Withholding tax</b> class.',
                        'When you pay them, the class is chosen for you and the WHT is worked out on the bills\' value before VAT (see the Buying &amp; Stock Guide › Supplier Payments).',
                        'From the payment, print the <b>WHT credit note</b> and give it to the supplier.'])],
                ['whtremit', 'Remitting WHT and the schedule', 'fa-paper-plane',
                    $steps(['In ' . $menu('Tax &amp; Compliance', 'Withholding Tax') . ' the <b>Not remitted</b> chip lists what you are holding for the tax office.',
                        'Tick the deductions you are paying (or press <b>Remit WHT</b> at the top for all of them). Each remittance is for one tax office.',
                        'Choose the date, bank and receipt reference, and press <b>Post remittance</b>: Dr WHT Payable · Cr bank. The deductions show the remittance number and date.',
                        'Press <b>Schedule CSV</b> for the list the tax office asks for: supplier, TIN, nature, amount, rate and tax.'])
                    . $note('warn', 'A payment whose WHT has been remitted can only be reversed after the remittance is reversed.')],
                ['taxreports', 'Tax reports', 'fa-chart-simple',
                    $table(['Report', 'Use it to'], [['VAT summary by month', 'See the VAT position of each month at a glance'], ['Sales tax register', 'Check every sale\'s tax code and VAT, and which return it went into'], ['Purchase VAT register', 'Check the input VAT claimed against suppliers\' invoices'], ['WHT schedule', 'File the monthly WHT schedule'], ['VAT returns filed', 'See what was filed, paid and is still due'], ['Missing tax IDs', 'Find customers and suppliers without a TIN before you file']])
                    . $open('reports/tax.php', 'Open Tax Reports')],
            ];

        case 'getting_started':
            return [
                ['signin', 'Signing in', 'fa-right-to-bracket',
                    '<p>NextPrime uses a two-step sign-in.</p>'
                    . $steps(['Open the NextPrime address and type your <b>staff username</b>, then press <b>Continue</b>.',
                        'If the account is active, NextPrime shows <i>"Signing in as …"</i> with your username. Type your <b>password</b> and press <b>Sign in to portal</b>.',
                        'Typed the wrong username? Press <b>Change</b> to go back to step 1.'])
                    . $note('tip', 'The eye button shows the password while you type, and a warning appears if Caps Lock is on.')
                    . $note('warn', 'For security, the username check allows 15 tries every 10 minutes from one browser. After that, wait a few minutes.')],
                ['workspace', 'The dashboard', 'fa-gauge-high',
                    '<p>After sign-in NextPrime opens the <b>Dashboard</b>: the company you are working in, this month\'s sales, money received, cash and bank, what customers owe and what is overdue, a 6-month sales chart, quick actions (new invoice, receipt, purchase order, receive goods, stock summary, bank reconciliation and more), recent activity and who owes you. Click the NextPrime logo at the top of the menu to come back to it at any time.</p>'
                    . '<p>Pages open inside the workspace without reloading the whole screen. The page you were on is remembered if you refresh.</p>'],
                ['menu', 'How the menu is organised', 'fa-bars-staggered',
                    $plain('The menu follows the eight parts of a complete accounting system, in the order work usually flows: set up your lists, sell, buy, look after stock, keep the books, and control who does what. You only see the parts and pages your role allows.')
                    . $table(['Menu', 'What it is for', 'Pages'], [
                        ['<b>Setup &amp; Master Data</b>', 'The lists everything else uses. Set them up first.', 'Company, Chart of Accounts, Customers, Suppliers, Stock Items, Price Lists, Warehouses, Tax Configuration, Master Data Reports'],
                        ['<b>Sales &amp; Receivables</b>', 'Selling and collecting money from customers.', 'Customer Management, Quotations, Sales Orders, Delivery Notes, Sales Invoice, Credit Notes, Customer Receipts, Sales Reports'],
                        ['<b>Procurement &amp; Payables</b>', 'Buying from suppliers and paying them.', 'Purchase Requisitions, Purchase Orders, Goods Receipts, Purchase Invoices, Supplier Payments, Payables Reports'],
                        ['<b>Inventory &amp; Warehousing</b>', 'Moving, counting and valuing stock.', 'Stock Items, Warehouses, Stock Transfers, Stock Adjustments, Stock Summary, Batches &amp; Serials, Stock Reports'],
                        ['<b>Finance &amp; Accounting</b>', 'Other entries and checking the books.', 'Journal Vouchers, Bank Reconciliation, Trial Balance, Financial Reports (Profit &amp; Loss, Balance Sheet, VAT…)'],
                        ['<b>Tax &amp; Compliance</b>', 'VAT returns, withholding tax and tax reports.', 'Tax Codes, VAT Returns, Withholding Tax, Tax Reports (see the Tax Guide)'],
                        ['<b>Reports &amp; Analytics</b>', 'How the business is doing, and every report in one place.', 'Business Dashboard, Sales &amp; Purchase Analysis, Report Centre. Every menu group also ends with its own <b>Reports</b> page.'],
                        ['<b>Administration &amp; Control</b>', 'Staff access, settings and safety.', 'AI &amp; Automation, Approvals Inbox, Notifications, Smart Insights, Email, Roles, Permissions, Role Assignment, Delegation, Audit Log, Password Reset, Data Import &amp; Export, Backups, System Settings, Control Reports'],
                        ['<b>User Manual</b>', 'This manual.', 'Ten guides, each with search'],
                    ])
                    . '<p>Customers appear in two places (Setup &amp; Master Data and, as Customer Management, in Sales &amp; Receivables), and Stock Items and Warehouses in two places (Setup and Inventory), as in the system plan. Both open the same page.</p>'
                    . '<p>At the top of every page, the <b>step bar</b> lists the pages of that part of the menu in order, so you can move to the next step in one click.</p>'
                    . $note('tip', 'To create something new (a customer, warehouse, order, bill, receipt…) use the <b>gold button at the top right</b> of the page. It is always in the same place. Shortcut: press <b>N</b> on the keyboard.')
                    . $note('tip', 'If a new page was given to you while you were signed in, <b>sign out and sign in again</b> to see it in the menu.')],
                ['company', 'Choosing and unlocking a company', 'fa-building',
                    '<p>All work happens inside one <b>company</b> (a set of books). The company you are working in is shown at the top right of every page.</p>'
                    . $steps(['To change company, open ' . $menu('Setup &amp; Master Data', 'Company') . ' and press <b>Switch</b> next to the company.',
                        'If the company has a <b>company password</b>, NextPrime asks for it once per sign-in. Enter it and press <b>Unlock</b>.',
                        'You only see companies you are allowed to open. Ask your administrator if one is missing.'])
                    . $open('accounting/company.php', 'Open Company')],
                ['sound', 'The success sound', 'fa-volume-high',
                    '<p>When you complete a notable task (posting an invoice, bill, receipt, payment or journal, receiving goods, approving an order, reversing a voucher, adding a customer) NextPrime plays a short chime so you know it worked.</p>'
                    . '<p>To turn it off or on, press the small <b>speaker</b> button at the top right of any page header. The choice is remembered on that computer.</p>'],
                ['amounts', 'Typing amounts and quantities', 'fa-calculator',
                    '<p>Amount boxes format themselves as you type: <b>1250000</b> becomes <b>1,250,000</b>, and when you leave the box it shows <b>1,250,000.00</b>. Only numbers and one decimal point can be typed, with up to two decimal places (kobo). You never need to type the commas yourself.</p>'
                    . '<p>Quantities follow the item\'s unit: whole numbers for bags or pieces (NOS, PCS), up to three decimals for weights (KG).</p>'],
                ['search', 'Finding things quickly', 'fa-magnifying-glass',
                    '<ul><li>Most lists have a <b>search box</b> that filters as you type.</li>'
                    . '<li>In this manual, press <b>/</b> to jump to the search box. It searches <b>every guide</b>: matches in this guide are highlighted, and matches in other guides are listed so you can jump straight to them.</li>'
                    . '<li>Click a voucher number anywhere to see its full detail, and the printer icon to print it.</li></ul>'],
                ['session', 'Staying signed in and signing out', 'fa-clock',
                    '<p>For safety you are signed out after <b>30 minutes without activity</b>. Any unsaved form is lost, so save your work before stepping away.</p>'
                    . '<p>To sign out, press <b>Logout</b> at the top right, or the power button on your profile card at the bottom of the menu.</p>'],
                ['help', 'Getting help', 'fa-circle-question',
                    '<ul><li>Forgot your password? Your administrator can reset it in ' . $menu('Administration &amp; Control', 'Password Reset') . '.</li>'
                    . '<li>A button you expected is missing, or you see <i>"You do not have permission"</i>? Your role does not include that page or action; your administrator can grant it (see the Administration Guide).</li></ul>'],
            ];

        case 'basics':
            return [
                ['what', 'What is accounting?', 'fa-seedling',
                    $plain('Accounting is keeping a written record of every naira that comes into your business and every naira that goes out, so that at any time you can answer three questions: <b>What do we own? What do we owe? Are we making a profit?</b>')
                    . $example('A small shop', '<p>Mama Ngozi sells provisions. In one day she sells goods for ₦45,000 cash, buys stock for ₦20,000 and pays ₦3,000 for transport. Accounting is simply writing each of these down in the right place, so at month end she can see her total sales, what she spent, and how much cash she should have.</p>')
                    . '<p>NextPrime does the arithmetic and the writing-down for you. You only tell it <b>what happened</b> (a sale, a purchase, a payment) and it records it correctly.</p>'],
                ['company', 'Company (a set of books)', 'fa-building',
                    $plain('A <b>company</b> in NextPrime is one complete set of books for one business. Everything (customers, suppliers, stock, sales, payments, reports) belongs to one company.')
                    . $example('Two businesses', '<p>If you run a supermarket and a separate transport business, create <b>two companies</b>. Their money, stock and reports never mix.</p>')],
                ['ledger', 'Ledger (account)', 'fa-book',
                    $plain('A <b>ledger</b> (also called an <b>account</b>) is like one page in a notebook kept for one thing only. Every time something affects that thing, a line is written on its page.')
                    . $example('Pages in the notebook', '<ul><li><b>Cash</b>: every naira that enters or leaves the cash box.</li><li><b>Bank Account</b>: every deposit and withdrawal at the bank.</li><li><b>Sales</b>: every sale you make.</li><li><b>Purchases</b>: every purchase of goods for resale.</li><li><b>Musa Stores</b> (a customer): what they buy on credit and pay back.</li><li><b>Dangote Foods</b> (a supplier): what you buy from them on credit and pay.</li></ul>')
                    . '<p>The total of all the lines on a page is that ledger\'s <b>balance</b>. For example, the balance of Cash is how much cash you should have.</p>'],
                ['types', 'The five kinds of account', 'fa-shapes',
                    $plain('Every ledger belongs to one of five families. Knowing the family tells you whether money in that ledger is good news or something you owe.')
                    . $table(['Kind', 'In simple words', 'Examples'], [
                        ['<b>Asset</b>', 'Things the business owns, or money others owe the business.', 'Cash, Bank, stock of goods, vehicles, money customers owe you'],
                        ['<b>Liability</b>', 'Money the business owes to others.', 'Money owed to suppliers, bank loans, VAT collected for the government'],
                        ['<b>Capital (Equity)</b>', 'What the owner put into the business, plus profits kept in it.', 'Owner\'s capital'],
                        ['<b>Income</b>', 'Money earned from doing business.', 'Sales, commission received'],
                        ['<b>Expense</b>', 'Money spent to run the business.', 'Purchases, rent, salaries, fuel, bank charges, discounts given'],
                    ])
                    . $note('tip', 'Profit is simply <b>Income minus Expenses</b>.')],
                ['chart', 'Chart of accounts', 'fa-sitemap',
                    $plain('The <b>chart of accounts</b> is the complete list of all your ledgers, arranged in groups, like the table of contents of your books.')
                    . $example('A small chart of accounts', '<ul><li><b>Current Assets</b> › Cash-in-Hand › <i>Cash</i>; Bank Accounts › <i>Zenith Bank</i>; Sundry Debtors › <i>Musa Stores</i></li>'
                        . '<li><b>Current Liabilities</b> › Duties &amp; Taxes › <i>VAT Output</i>, <i>VAT Input</i>; Sundry Creditors › <i>Dangote Foods</i></li>'
                        . '<li><b>Capital Account</b> › <i>Capital</i></li>'
                        . '<li><b>Sales Accounts</b> › <i>Sales</i></li><li><b>Purchase Accounts</b> › <i>Purchases</i></li>'
                        . '<li><b>Indirect Expenses</b> › <i>Rent</i>, <i>Fuel</i>, <i>Salaries</i></li></ul>')
                    . '<p>NextPrime creates a standard chart of accounts for every new company, so you can start straight away and add your own ledgers (like your bank\'s name) later.</p>'],
                ['drcr', 'Debit and credit (Dr / Cr)', 'fa-right-left',
                    $plain('Every transaction touches <b>two ledgers by the same amount</b>: one side is called <b>Debit (Dr)</b> and the other <b>Credit (Cr)</b>. That is why the books always "balance". Debit is not "bad" and credit is not "good"; they are just the two sides.')
                    . $table(['When this goes UP…', 'record it as'], [
                        ['Assets (cash, bank, money owed to you)', '<b>Debit</b>'],
                        ['Expenses (purchases, rent, fuel)', '<b>Debit</b>'],
                        ['Liabilities (what you owe)', '<b>Credit</b>'],
                        ['Capital', '<b>Credit</b>'],
                        ['Income (sales)', '<b>Credit</b>'],
                    ])
                    . $example('Everyday transactions', '<ul>'
                        . '<li>You sell goods for <b>₦10,000 cash</b>: Dr Cash ₦10,000, Cr Sales ₦10,000.</li>'
                        . '<li>You buy goods for resale on credit, <b>₦40,000</b>: Dr Purchases ₦40,000, Cr the supplier ₦40,000.</li>'
                        . '<li>You pay <b>₦50,000 rent</b> from the bank: Dr Rent ₦50,000, Cr Bank ₦50,000.</li></ul>')
                    . $note('good', 'Good news: for invoices, bills, receipts and payments NextPrime chooses the debits and credits for you. You only decide Dr and Cr yourself in a <b>journal</b>.')],
                ['voucher', 'Vouchers and documents', 'fa-file-lines',
                    $plain('A <b>voucher</b> is the record of one transaction in the books. Some documents (orders, goods receipts, stock moves) do not touch the books at all; they record what was agreed or what moved.')
                    . $table(['Document', 'Number', 'Changes the books?', 'Used for'], [
                        ['Sales invoice', 'SI-00001', 'Yes', 'Selling to a customer'],
                        ['Customer receipt', 'RV-00001', 'Yes', 'Money received from a customer'],
                        ['Purchase invoice (bill)', 'PI-00001', 'Yes', 'A supplier\'s bill for what you bought'],
                        ['Supplier payment', 'PV-00001', 'Yes', 'Money paid to a supplier'],
                        ['Journal', 'JV-00001', 'Yes', 'Anything else (rent, capital, corrections)'],
                        ['Reversal', 'RX-00001', 'Yes', 'Cancelling a voucher the correct way'],
                        ['Purchase order', 'PO-00001', 'No', 'What you agreed to buy, at what price'],
                        ['Goods receipt', 'GRN-00001', 'Stock only', 'Goods that arrived into a warehouse'],
                        ['Stock transfer', 'ST-00001', 'Stock only', 'Goods moved between warehouses'],
                        ['Stock adjustment', 'SA-00001', 'Stock only', 'A stock count that differed from the system'],
                    ])
                    . '<p>The <b>narration</b> on a voucher is a short note explaining what it was for, e.g. "Rent for March, Kano shop".</p>'],
                ['opening', 'Opening balance', 'fa-flag-checkered',
                    $plain('An <b>opening balance</b> is what a ledger (or a stock item) already had on the day you start using NextPrime.')
                    . $example('Starting on 1 January', '<p>On 1 January your bank account already had ₦2,000,000, Musa Stores already owed you ₦75,000, and 40 bags of rice were in the store. Enter ₦2,000,000 (Dr) on the bank ledger, ₦75,000 (Dr) on Musa Stores, and 40 bags as the rice\'s opening stock.</p>')],
                ['receivable', 'Customers and receivables (debtors)', 'fa-user-group',
                    $plain('When you sell <b>on credit</b> (pay later), the customer owes you money. That money owed to you is a <b>receivable</b>, and customers who owe you are <b>debtors</b>. NextPrime keeps one ledger for each customer under <b>Sundry Debtors</b>.')
                    . '<p><b>Credit days</b> is how long a customer has to pay; the <b>due date</b> on each invoice comes from it. An invoice not paid by its due date is <b>overdue</b>.</p>'],
                ['payable', 'Suppliers and payables (creditors)', 'fa-truck-field',
                    $plain('It works the other way round when you buy on credit: you owe the supplier. That money is a <b>payable</b>, and suppliers you owe are <b>creditors</b>. NextPrime keeps one ledger for each supplier under <b>Sundry Creditors</b>.')
                    . $example('Buying on credit', '<p>Dangote Foods delivers rice worth ₦400,000 and gives you 30 days. Their ledger shows you owe ₦400,000 (Cr). When you pay ₦250,000, ₦150,000 is still owed.</p>')],
                ['buying', 'Order, delivery, bill: the three buying documents', 'fa-file-signature',
                    $plain('Buying properly uses three documents, so nobody pays for goods that were never ordered or never arrived: the <b>purchase order</b> (what we agreed), the <b>goods receipt</b> (what actually arrived) and the <b>supplier\'s invoice</b> (what they charge). Checking the three agree is called a <b>three-way match</b>.')
                    . $flow(['Requisition (optional)', 'Purchase order', 'Approval', 'Goods receipt (stock in)', 'Supplier bill (books)', 'Payment'])
                    . '<p>A <b>requisition</b> comes first when the person who needs the goods is not the person who buys them: a staff member asks, a manager approves, and purchasing then orders from a supplier.</p>'],
                ['stock', 'Stock, warehouses and average cost', 'fa-boxes-stacked',
                    $plain('<b>Stock</b> (inventory) is the goods you keep to sell. A <b>warehouse</b> is any place stock is kept: a store, a shop, a yard. NextPrime counts every bag in and out of each warehouse.')
                    . '<p>Goods bought at different prices are valued at their <b>weighted average cost</b>: the total cost of what you hold divided by the quantity.</p>'
                    . $example('Average cost', '<p>You hold 100 bags bought at ₦8,000 (₦800,000) and receive 50 more at ₦8,200 (₦410,000). You now hold 150 bags worth ₦1,210,000, so each bag is valued at <b>₦8,066.67</b>.</p>')
                    . '<p>The <b>reorder level</b> is the quantity at which you want to buy more; NextPrime flags items that fall below it.</p>'],
                ['lots', 'Batch and serial numbers', 'fa-barcode',
                    $plain('Some goods must be told apart even though they are the same item. A <b>batch</b> (or lot) is a group made together, printed on the pack with its <b>expiry date</b>: medicines, food, paint. A <b>serial number</b> belongs to one single unit: a phone, a generator, a laptop.')
                    . '<p>For an item tracked this way NextPrime records which batch or serial number comes in on every receipt and which one leaves on every sale, so you can answer: <i>which batch did this customer get?</i>, <i>what expires next month?</i>, <i>where is serial number X now?</i></p>'
                    . $example('First expiry, first out', '<p>You hold 40 packs of batch B2 (expires December) and 60 of batch B1 (expires January). A sale of 50 packs takes all 40 of B2 and 10 of B1, so the older stock leaves first and nothing is left to expire on the shelf.</p>')],
                ['pricelist', 'Price list', 'fa-tags',
                    $plain('A <b>price list</b> is a special set of prices for a group of customers. Traders who buy in bulk may pay less than walk-in customers for the same bag of rice.')
                    . $example('Wholesale prices', '<p>Rice sells at ₦25,000 a bag. On the <b>Wholesale</b> price list it is ₦23,000. Musa Stores is on the Wholesale list, so every new invoice to Musa Stores shows ₦23,000; everyone else still pays ₦25,000.</p>')],
                ['taxcode', 'Tax code', 'fa-percent',
                    $plain('A <b>tax code</b> tells NextPrime how much tax to add: <b>VAT 7.5%</b> for most sales, <b>zero-rated</b> (taxable but at 0%, e.g. exports), or <b>exempt</b> (no VAT at all, e.g. some medical services). Each customer can have their own default, called their <b>tax profile</b>.')],
                ['selling', 'Quotation, order, invoice: the selling documents', 'fa-file-lines',
                    $plain('Selling can use up to three documents: a <b>quotation</b> (our offer, with a price and a date it holds until), a <b>sales order</b> (the customer has said yes; we check stock and get it approved) and the <b>sales invoice</b> (the bill, which goes into the books). Small sales can go straight to an invoice.')
                    . $flow(['Quotation (optional)', 'Sales order', 'Approval', 'Delivery note (optional)', 'Sales invoice', 'Customer receipt'])
                    . '<p>A <b>delivery note</b> goes with the goods when they leave: the customer signs it to say they arrived. The invoice can then be raised from it.</p>'],
                ['invoice', 'Sales invoice: credit or cash', 'fa-file-invoice',
                    $plain('A <b>sales invoice</b> is the bill you give a customer listing what they bought and how much they must pay.')
                    . '<ul><li><b>Credit</b> invoice: the customer pays later; the amount waits on their ledger.</li><li><b>Cash</b> invoice: the customer pays immediately; NextPrime records the sale and the payment together.</li></ul>'],
                ['vat', 'VAT (output and input)', 'fa-percent',
                    $plain('<b>VAT</b> (7.5% in Nigeria) is added on top of prices. VAT you charge customers is <b>VAT Output</b>: government money you must pay over. VAT suppliers charge you is <b>VAT Input</b>: you can usually deduct it from what you pay over.')
                    . $example('Sale with VAT', '<p>Price ₦100,000 + VAT ₦7,500 = customer pays <b>₦107,500</b>. Sales go up by ₦100,000 and VAT Output by ₦7,500.</p>')
                    . '<p>Every month you file a <b>VAT return</b>: VAT Output less VAT Input is what you pay the tax office (if input is more, the difference is a <b>credit</b> that reduces next month\'s payment).</p>'],
                ['wht', 'Withholding tax (WHT)', 'fa-hand-holding-hand',
                    $plain('When a business pays a supplier for contracts, rent, professional services or commission, the law makes it keep back a small part (for example 5% or 10%) and pay that part to the tax office <b>for the supplier</b>. The supplier gets a <b>credit note</b> and uses it to reduce their own income tax.')
                    . $example('Rent', '<p>Rent of ₦500,000 with WHT at 10%: you pay the landlord <b>₦450,000</b>, keep <b>₦50,000</b> in WHT Payable and later pay it to the tax office. The landlord\'s account is fully settled at ₦500,000.</p>')],
                ['creditnote', 'Credit note and sales return', 'fa-arrow-rotate-left',
                    $plain('A <b>credit note</b> is the opposite of an invoice: it reduces what a customer owes, because they returned goods or were over-charged. It is always linked to the invoice it corrects.')
                    . $example('Two bags returned', '<p>Musa Stores bought 10 bags at ₦23,000 + VAT and returns 2 torn bags. A credit note for 2 × ₦23,000 + VAT is posted: their balance goes down, Sales Returns goes up, the VAT is taken back, and the 2 bags go back on the shelf.</p>')
                    . '<p>If the invoice was already paid, the credit is <b>held</b> for their next invoice, or <b>refunded</b> in cash or by transfer.</p>'],
                ['discount', 'Discount', 'fa-tag',
                    $plain('A <b>discount</b> is a reduction you give the customer. NextPrime records the full sale and the discount separately, so you can see how much you gave away.')],
                ['receipt', 'Receipt, payment and allocation', 'fa-hand-holding-dollar',
                    $plain('A <b>receipt</b> records money a customer paid you; a <b>payment</b> records money you paid a supplier. <b>Allocation</b> means saying which invoice or bill the money is for.')
                    . $example('Part payment', '<p>Musa Stores owes ₦107,500 on SI-00001 and pays ₦60,000. Allocate ₦60,000 to SI-00001: it becomes <b>Part paid</b> with ₦47,500 still owed.</p>')
                    . '<p>Money paid before an invoice or bill exists stays <b>on account</b> as an advance.</p>'],
                ['journal', 'Journal', 'fa-book-open',
                    $plain('A <b>journal</b> is the "everything else" voucher. You choose the ledgers and write the debit and credit yourself. Total debit must equal total credit.')
                    . $example('Paying rent by journal', '<p>Rent of ₦100,000 paid from the bank: <b>Dr General Expenses (or Rent) ₦100,000</b>, <b>Cr Bank Account ₦100,000</b>.</p>')],
                ['bankreco', 'Bank reconciliation', 'fa-building-columns',
                    $plain('Your bank ledger and your bank statement rarely show the same balance on the same day: a cheque you deposited may not have cleared yet, or the bank took a charge you have not recorded. <b>Bank reconciliation</b> is ticking off each entry against the statement, so you can explain every naira of difference.')],
                ['tb', 'Trial balance', 'fa-scale-balanced',
                    $plain('The <b>trial balance</b> lists every ledger\'s balance on one page: debit balances in one column, credit balances in the other. Because every transaction had equal debits and credits, <b>the two columns must have the same total</b>.')
                    . $note('tip', 'NextPrime also runs extra checks (Reconciliation) because balanced totals alone can still hide a mistake such as a payment on the wrong customer.')],
                ['year', 'Financial year and closing a period', 'fa-calendar-days',
                    $plain('The <b>financial year</b> is the 12-month period your accounts cover (often 1 January to 31 December). <b>Closing a period</b> means locking it so no one can change figures you have already reported.')],
                ['reversal', 'Reversal', 'fa-rotate-left',
                    $plain('In accounting you never rub out a mistake. You <b>reverse</b> it: write an equal and opposite entry, so both the mistake and its correction remain visible.')
                    . $example('Wrong invoice', '<p>Invoice SI-00003 for ₦10,000 was raised to the wrong customer. Reverse it: NextPrime posts RX-00001, which takes the ₦10,000 back out (and returns any stock sold to the warehouse). Then raise the invoice again for the right customer.</p>')],
                ['glossary', 'Quick glossary', 'fa-spell-check',
                    $table(['Word', 'Meaning'], [
                        ['Ageing', 'How long invoices or bills have been unpaid: not due, 1–30, 31–60, 61–90, 90+ days late.'],
                        ['Average cost', 'Total cost of the stock you hold divided by the quantity held.'],
                        ['Balance', 'The total of a ledger at a date. "Dr" for assets/expenses, "Cr" for liabilities/capital/income.'],
                        ['Bank date', 'The day an entry appeared on the bank statement.'],
                        ['Creditor / payable', 'A supplier you owe, and the money you owe them.'],
                        ['Debtor / receivable', 'A customer who owes you, and the money they owe.'],
                        ['GRN (goods receipt)', 'The record of goods that arrived from a supplier.'],
                        ['Group', 'A folder of similar ledgers, e.g. Bank Accounts, Indirect Expenses.'],
                        ['Ledger / account', 'One page of the books for one thing, e.g. Cash, Sales, a customer.'],
                        ['Narration', 'A short note explaining a voucher.'],
                        ['On account / advance', 'Money received or paid that is not yet matched to an invoice or bill.'],
                        ['Opening balance / stock', 'What a ledger or item had on the day you started using NextPrime.'],
                        ['Purchase order (PO)', 'What you agreed to buy from a supplier, and at what price.'],
                        ['Requisition (PR)', 'An internal request for goods, approved before anything is ordered.'],
                        ['Reorder level', 'The quantity at which an item should be bought again.'],
                        ['Posting', 'Saving a voucher into the books for good.'],
                        ['Quotation (QT)', 'A price offer to a customer, valid until a date.'],
                        ['Delivery note (GDN)', 'The paper that goes with goods leaving the warehouse; the customer signs it.'],
                        ['Pick list', 'The store\'s list of what to take off the shelves for a delivery.'],
                        ['Sales order (SO)', 'A confirmed customer order, approved before it is invoiced.'],
                        ['Price list', 'A set of special prices for a group of customers.'],
                        ['Tax code / tax profile', 'A tax rate (VAT, zero-rated, exempt); a customer\'s usual tax code.'],
                        ['Credit limit', 'The most a customer may owe at once.'],
                        ['Credit note (CN)', 'A document that reduces what a customer owes: returns or over-charges.'],
                        ['Refund (RF)', 'Money paid back to a customer who holds credit.'],
                        ['Sales Returns', 'The ledger that records the value of goods customers returned (it reduces sales).'],
                        ['Self-approval', 'Approving a document you raised yourself; normally not allowed.'],
                        ['TIN', 'Tax Identification Number of a business or person, printed on tax documents.'],
                        ['VAT return', 'The monthly statement of VAT charged less VAT paid, filed with the tax office.'],
                        ['WHT', 'Withholding tax: part of a supplier payment kept back and paid to the tax office for them.'],
                        ['Voucher', 'The record of one transaction in the books.'],
                        ['Warehouse', 'A place stock is kept: store, shop, yard or van.'],
                        ['Batch / lot', 'Goods made together, with one number and (often) an expiry date.'],
                        ['Serial number', 'The number of one single unit, e.g. a phone\'s IMEI.'],
                        ['FEFO', '"First expiry, first out": the batch that expires soonest leaves first.'],
                    ])],
            ];

        case 'walkthrough':
            return [
                ['story', 'Meet Sani Trading', 'fa-store',
                    $plain('This walk-through follows one small business through its first weeks in NextPrime. Do the same steps with your own figures and you will have used every main page.')
                    . '<p>Sani Trading sells rice and other foodstuff in Kano. Its financial year starts on 1 January. The owner, Sani, does most of the work; his manager, Aisha, approves purchases.</p>'],
                ['day1', 'Day 1: create the company and opening balance', 'fa-building',
                    $steps(['In ' . $menu('Setup &amp; Master Data', 'Company') . ', press <b>New company</b>, enter "Sani Trading", financial year from 1 January, and press <b>Create company</b>.',
                        'In <b>Chart of Accounts</b>, edit <i>Bank Account</i> and give it the opening balance <b>₦2,000,000 Debit</b> (money already in the bank).',
                        'Edit <i>Capital</i> and give it <b>₦2,000,000 Credit</b> (the owner\'s money in the business). The books start balanced.'])],
                ['day2', 'Day 2: add a customer', 'fa-user-plus',
                    $steps(['In ' . $menu('Setup &amp; Master Data', 'Customers') . ', press <b>New customer</b>.', 'Enter "Musa Stores", credit days <b>30</b>, and press <b>Add customer</b>. NextPrime gives it code C00001 and its own ledger.'])],
                ['day3', 'Day 3: sell on credit with VAT', 'fa-file-invoice',
                    $steps(['In ' . $menu('Sales &amp; Receivables', 'Sales Invoice') . ', choose Musa Stores and <b>Credit</b>.', 'Item: "Bags of rice", quantity <b>10</b>, rate <b>₦25,000</b>. Tick VAT 7.5%.', 'The summary shows ₦250,000 + VAT ₦18,750 = <b>₦268,750</b>. Press <b>Post invoice</b>: SI-00001 is in the books.'])
                    . $note('tip', 'Behind the scenes: Dr Musa Stores ₦268,750 · Cr Sales ₦250,000 · Cr VAT Output ₦18,750.')],
                ['day4', 'Day 4: Musa Stores pays part', 'fa-hand-holding-dollar',
                    $steps(['In ' . $menu('Sales &amp; Receivables', 'Customer Receipts') . ', press <b>New receipt</b>.', 'Received from Musa Stores, amount <b>₦150,000</b>, deposit to <i>Bank Account</i>.', 'Press <b>Allocate oldest first</b>, then <b>Post receipt</b>.'])
                    . '<p>SI-00001 is now <b>Part paid</b>; ₦118,750 is still owed.</p>'],
                ['day5', 'Day 5: pay rent by journal', 'fa-book',
                    $steps(['In ' . $menu('Finance &amp; Accounting', 'Journal Vouchers') . ', line 1: <i>General Expenses</i> <b>Debit ₦100,000</b>.', 'Line 2: <i>Bank Account</i> <b>Credit ₦100,000</b>.', 'Narration "Shop rent, January". Press <b>Post journal</b>.'])],
                ['day6', 'Day 6: check the trial balance', 'fa-scale-balanced',
                    '<p>Open ' . $menu('Finance &amp; Accounting', 'Trial Balance') . '. You should see:</p>'
                    . $table(['Ledger', 'Debit', 'Credit'], [
                        ['Bank Account (2,000,000 + 150,000 − 100,000)', '2,050,000', ''],
                        ['Musa Stores (268,750 − 150,000)', '118,750', ''],
                        ['General Expenses', '100,000', ''],
                        ['Capital', '', '2,000,000'],
                        ['Sales', '', '250,000'],
                        ['VAT Output', '', '18,750'],
                        ['<b>Total</b>', '<b>2,268,750</b>', '<b>2,268,750</b>'],
                    ])
                    . $note('good', 'Both columns total ₦2,268,750, and all reconciliation checks pass.')],
                ['week2a', 'Week 2: set up a supplier and a stock item', 'fa-truck-field',
                    $steps(['In ' . $menu('Setup &amp; Master Data', 'Suppliers') . ', press <b>New supplier</b>: "Dangote Foods", credit days <b>30</b>, their bank and account number. NextPrime creates their ledger under Sundry Creditors.',
                        'In <b>Stock Items</b>, press <b>New item</b>: "Rice 50kg bag", unit <b>NOS</b>, purchase price ₦20,000, sale price ₦25,000, reorder level 10.',
                        'The <b>Main Location</b> warehouse already exists; add more in <b>Warehouses</b> if you have other stores.'])],
                ['week2b', 'Week 2: order, approve and receive', 'fa-dolly',
                    $steps(['Sani opens ' . $menu('Procurement &amp; Payables', 'Purchase Orders') . ', presses <b>New order</b>: Dangote Foods, deliver to Main Location, 20 bags at ₦20,000 = <b>₦400,000</b>, and presses <b>Submit for approval</b>.',
                        'Sani cannot approve his own order. <b>Aisha</b> signs in, opens the order and presses <b>Approve</b>.',
                        'The rice arrives. In <b>Goods Receipts</b>, Sani presses <b>Receive goods</b>, chooses the order (the 20 bags are filled in) and posts it. Main Location now holds 20 bags, valued at ₦400,000.'])],
                ['week2c', 'Week 2: post the bill and pay part of it', 'fa-file-invoice-dollar',
                    $steps(['Dangote Foods sends invoice <b>DF-1182</b> for ₦400,000. In <b>Purchase Invoices</b>, press <b>New bill</b>, choose Dangote Foods, type DF-1182, choose the goods receipt (the lines fill themselves) and press <b>Post bill</b>.',
                        'In <b>Supplier Payments</b>, press <b>New payment</b>: Dangote Foods, <b>₦250,000</b> from Bank Account, allocate to the bill and post. ₦150,000 is still owed.'])
                    . '<p>The trial balance now shows:</p>'
                    . $table(['Ledger', 'Debit', 'Credit'], [
                        ['Bank Account (2,050,000 − 250,000)', '1,800,000', ''],
                        ['Musa Stores', '118,750', ''],
                        ['General Expenses', '100,000', ''],
                        ['Purchases', '400,000', ''],
                        ['Capital', '', '2,000,000'],
                        ['Sales', '', '250,000'],
                        ['VAT Output', '', '18,750'],
                        ['Dangote Foods (400,000 − 250,000)', '', '150,000'],
                        ['<b>Total</b>', '<b>2,418,750</b>', '<b>2,418,750</b>'],
                    ])
                    . $note('good', 'Still balanced. Stock Summary shows the 20 bags on hand worth ₦400,000; when you sell some on an invoice and pick the stock item, they leave the warehouse.')],
            ];

        case 'accounting':
            return [
                ['overview', 'How the pages fit together', 'fa-diagram-project',
                    $plain('First you open the book (company), list its pages (chart of accounts) and your customers. Then you record sales and money received, other entries by journal, and finally you check that everything adds up (trial balance).')
                    . $flow(['Company', 'Chart of Accounts', 'Tax Configuration', 'Customers &amp; price lists', 'Quotation', 'Sales Order', 'Delivery Note', 'Sales Invoice', 'Credit Note (if needed)', 'Customer Receipts', 'Journal Vouchers', 'Trial Balance'])
                    . '<p>These pages sit in three parts of the menu: <b>Setup &amp; Master Data</b> (company, chart, customers), <b>Sales &amp; Receivables</b> (invoices, receipts) and <b>Finance &amp; Accounting</b> (journals, bank reconciliation, trial balance). Buying and stock are in the <b>Buying &amp; Stock Guide</b>.</p>'],
                ['company', 'Company', 'fa-building',
                    $plain('Create the "book" your business will keep its records in. You do this once per business.')
                    . $steps(['In ' . $menu('Setup &amp; Master Data', 'Company') . ', press <b>New company</b>. The form opens in a window.',
                        'Fill in the <b>company details</b>: name, mailing name (printed on documents), address, phone, e-mail, website and TIN.',
                        'Set the <b>financial year beginning</b> and the date <b>books begin</b> (the day you start recording in NextPrime). No entry can be dated earlier.',
                        'Check the <b>base currency</b>: ₦ Naira with Kobo, 2 decimal places. A preview shows how amounts will look.',
                        'Choose the <b>Security &amp; Controls</b> (company password, user access control, edit log, self-approval, negative stock; see Controls &amp; Security) and press <b>Create company</b>.'])
                    . $note('good', 'NextPrime creates a ready chart of accounts (25 groups and 9 starter ledgers: Cash, Bank Account, VAT Output, VAT Input, Capital, Sales, Purchases, General Expenses, Discount Allowed), the units NOS, PCS and KG, and the warehouse <b>Main Location</b>.')
                    . '<p>To change a company later, press <b>Alter</b>. A company with a password must be unlocked first.</p>'
                    . $open('accounting/company.php', 'Open Company')],
                ['chart', 'Chart of Accounts', 'fa-sitemap',
                    $plain('The list of every "page" (ledger) in your books, arranged in folders (groups), with how much is on each today.')
                    . $example('Adding your bank', '<p>Your money is at Zenith Bank. Press <b>New ledger</b>, name it "Zenith Bank", group <i>Current Assets › Bank Accounts</i>. The code fills itself. If it already had ₦500,000 when you started, enter that as the opening balance, <b>Debit</b>.</p>')
                    . $steps(['Press <b>New ledger</b>, choose the group and type the name. The <b>code fills itself</b> (assets 1xxx, liabilities 2xxx, capital 3xxx, income 4xxx, expenses 5xxx–6xxx).',
                        'Enter any <b>opening balance</b> and whether it is Debit or Credit.',
                        'Need a new folder, e.g. "Office Equipment" under Fixed Assets? Press <b>New sub-group</b>.'])
                    . '<p>On each ledger: the list icon shows its <b>statement</b>, the pen edits it, the eye makes it inactive.</p>'
                    . $note('tip', 'Customer and supplier ledgers are created and edited on the Customers and Suppliers pages, so their names always match.')
                    . $open('accounting/chart_of_accounts.php', 'Open Chart of Accounts')],
                ['tax', 'Tax Configuration', 'fa-percent',
                    $plain('Here you keep the tax rates your business charges. Every sales invoice uses one tax code.')
                    . '<p>Every company starts with three codes: <b>VAT</b> at the company rate (the default), <b>ZERO</b> (zero-rated) and <b>EXEMPT</b>. In ' . $menu('Setup &amp; Master Data', 'Tax Configuration') . ' you can add more (e.g. a 10% luxury rate), choose which is the default, and see the effect in <b>Try a figure</b>, which shows the tax and total for any amount as you type.</p>'
                    . $note('warn', 'A code already used on invoices keeps its rate, so old invoices stay exactly as issued. When the VAT rate changes, add a new code and make it the default. Changing the VAT rate on the company updates the standard VAT code automatically while it has not been used.')
                    . $open('tax/tax_codes.php', 'Open Tax Configuration')],
                ['customers', 'Customers', 'fa-user-group',
                    $plain('List the people and businesses you sell to. Each customer gets their own ledger, so you can always see exactly what they owe you.')
                    . $steps(['In ' . $menu('Setup &amp; Master Data', 'Customers') . ', press <b>New customer</b>.',
                        'Enter the name and contact details.',
                        'Set <b>credit days</b> and, if you like, a <b>credit limit</b>. Choose what happens when an invoice would take them over it: <b>Warn only</b>, or <b>Block the invoice</b>.',
                        'Choose their <b>price list</b> (or Standard prices) and their <b>tax profile</b> (or the company default, e.g. Exempt for an embassy).',
                        'If they already owed you money when you started, enter it as the opening balance: <i>"They owe us (Dr)"</i>. Press <b>Add customer</b>.'])
                    . '<p>The list shows each customer\'s price list and tax code under their credit limit; a lock means the limit blocks invoices.</p>'
                    . $open('accounting/customers.php', 'Open Customers')],
                ['pricelists', 'Price Lists', 'fa-tags',
                    $steps(['In ' . $menu('Setup &amp; Master Data', 'Price Lists') . ', press <b>New price list</b> and name it, e.g. "Wholesale".',
                        'The grid lists every stock item with its standard price. Type a price for the items that differ; leave the others blank (they keep the standard price). The <b>Difference</b> column shows how much cheaper or dearer each one is.',
                        'To fill many at once, use the tool above the grid, e.g. "Fill empty prices with standard price less 5%" and press <b>Apply</b>.',
                        'Press <b>Save price list</b>. Then put customers on it in Customers.'])
                    . $note('tip', 'Search the grid, or tick "Only items with a special price". Changed rows are highlighted and the bar at the bottom counts unsaved changes; NextPrime asks before you leave a list with unsaved changes.')
                    . $open('sales/price_lists.php', 'Open Price Lists')],
                ['invoice', 'Sales Invoice', 'fa-file-invoice',
                    $plain('An invoice is the bill for what a customer bought. Posting it records the sale and, if they have not paid yet, what they owe you.')
                    . $steps(['In ' . $menu('Sales &amp; Receivables', 'Sales Invoice') . ', choose the <b>customer</b>. Their balance and credit limit appear, and the due date follows their credit days.',
                        'Choose <b>Credit</b> or <b>Cash · paid now</b>. For cash, pick where the money went.',
                        'Add the items. To sell <b>stock</b>, pick the item in the <b>Stock item</b> column: the description and sale price fill themselves, choose the warehouse it leaves from, and NextPrime shows how many are in stock there. For a service, leave it as "Not a stock item" and type the description.',
                        'Enter any discount. The <b>Tax</b> box shows the customer\'s tax profile (or the default); change it for this invoice if needed. Check the summary and press <b>Post invoice</b>.'])
                    . '<p>For a batch or serial item a button appears under the item. Leave it on <b>Auto pick</b> (earliest expiry first; serials oldest first), or open it to choose the batches or tick the serial numbers the customer gets. The numbers print on the invoice.</p>'
                    . $note('tip', 'If the customer is on a price list, stock items take the list price, and changing the customer reprices the lines. If a credit invoice would take a customer over a <b>blocking</b> credit limit, it is refused; staff with the override right are asked to confirm, and the override is written to the edit log.')
                    . $example('10 bags of rice', '<p>10 × ₦25,000 = ₦250,000, VAT ₦18,750, total <b>₦268,750</b>. The customer owes ₦268,750, Sales go up by ₦250,000, VAT Output by ₦18,750, and 10 bags leave the warehouse.</p>')
                    . '<p>To send it, open the invoice and press <b>Email to customer</b>: the customer gets the summary, the invoice as a PDF attachment and a private link to view it online (see the Administration Guide › Email). <b>PDF</b> saves it as a file.</p>'
                    . $note('warn', 'You cannot sell more stock than the warehouse holds (unless the company allows negative stock). A posted invoice is never edited; to correct one, <b>reverse</b> it and post a new one. Reversing returns the stock.')
                    . $open('accounting/sales_invoice.php', 'Open Sales Invoice')],
                ['quotes', 'Quotations', 'fa-file-lines',
                    $plain('A quotation is your offer: what the customer would get, at what price, until when. Nothing goes into the books or leaves stock.')
                    . $steps(['In ' . $menu('Sales &amp; Receivables', 'Quotations') . ', press <b>New quotation</b>. Choose the customer: their price list and tax profile are applied.',
                        'Add lines: pick a stock item (description and price fill in) or type a service. Set <b>Valid until</b>.',
                        'Press <b>Save &amp; mark sent</b> (or Save draft), then print it with the printer icon and give it to the customer.',
                        'When they answer, open it: <b>Accepted: make order</b> creates a sales order from it in one click; <b>Declined</b> records why.'])
                    . '<p>The chips above the list filter instantly: Open, Draft, Sent, Expired (past its date), Accepted, Declined. The header shows your <b>win rate</b>.</p>'
                    . $open('sales/quotations.php', 'Open Quotations')],
                ['orders', 'Sales Orders', 'fa-clipboard-list',
                    $plain('A sales order is the customer\'s confirmed order. NextPrime shows the stock available in the warehouse for every line, and larger orders need approval before they can be invoiced.')
                    . $steps(['In ' . $menu('Sales &amp; Receivables', 'Sales Orders') . ', press <b>New order</b> (or convert a quotation). Choose the customer and the warehouse it will be supplied from.',
                        'Add the lines. A red "in stock" note means the warehouse holds less than ordered; a warning shows if the customer would go over their credit limit.',
                        'Press <b>Submit order</b>. Orders up to the company\'s automatic limit are approved at once; larger ones wait for an approver (not the person who raised it).',
                        'An approved order shows <b>Create delivery note</b> (goods leave now, invoice later) and <b>Create invoice</b> (bill and goods leave together). The invoice opens with the customer, tax and every line still to invoice filled in; lower a quantity to invoice part now.'])
                    . $flow(['Draft', 'Submitted', 'Approved', 'Partly invoiced', 'Invoiced'])
                    . $note('tip', 'Set the automatic approval limit in ' . $menu('Setup &amp; Master Data', 'Company') . ' › Alter › Security &amp; Controls. Reversing an invoice gives its quantities back to the order.')
                    . $open('sales/sales_orders.php', 'Open Sales Orders')],
                ['delivery', 'Delivery Notes', 'fa-truck',
                    $plain('Use a delivery note when goods leave before (or separately from) the invoice, for example a truck load to a site. Stock leaves the warehouse when the delivery note is posted; the invoice raised from it does not take the stock out again.')
                    . $steps(['On an approved order press <b>Create delivery note</b>, or in ' . $menu('Sales &amp; Receivables', 'Delivery Notes') . ' press <b>New delivery note</b> and choose the order.',
                        'Everything still to deliver is filled in, with what the warehouse holds; red means it is short. Lower a quantity for a part delivery, add the driver and vehicle, and press <b>Post delivery note</b>.',
                        'Batch / serial items: choose the batches or serial numbers that go, or leave <b>Auto pick</b>. They print on the pick list, so the store knows exactly which to take, and on the delivery note.',
                        'Print the <b>Pick list</b> for the store (tick boxes and a "picked" column) and the <b>Delivery note</b> for the driver: the customer signs it on arrival.',
                        'Open the delivery note and press <b>Create invoice</b>: the delivered lines are filled in at the order prices.'])
                    . $note('warn', 'Once an order has a delivery note, its stock lines are invoiced from delivery notes only (services can still be invoiced from the order), so stock is never taken out twice. A delivery note can be reversed (goods back into stock) until something on it has been invoiced.')
                    . $note('tip', 'Sales Reports › <b>Delivered, not invoiced</b> lists every delivered line still waiting for its invoice, with how many days it has waited.')
                    . $open('sales/deliveries.php', 'Open Delivery Notes')],
                ['creditnotes', 'Credit Notes and refunds', 'fa-arrow-rotate-left',
                    $plain('When goods come back, or a customer was charged too much, credit them against the invoice. Nothing is deleted: the invoice stays, and the credit note sits beside it.')
                    . $steps(['In ' . $menu('Sales &amp; Receivables', 'Credit Notes') . ', press <b>New credit note</b> and choose the customer, then the invoice.',
                        'Type how many of each line to credit. Lower the rate for a <b>price allowance</b> (e.g. damaged but kept). You cannot credit more than was invoiced, or above the invoice price.',
                        'Give the reason. For stock items, tick <b>Put returned goods back into stock</b> and choose the warehouse (untick for goods thrown away).',
                        'Batch / serial items come back as the numbers sold on that invoice. If only some came back, open the button under the item and tick the serial numbers (or batches) returned. A number that was not sold on the invoice cannot be returned against it.',
                        'The panel shows the return value, the share of the invoice discount taken back, the VAT, the credit total, and how much settles the invoice. If there is extra (the invoice was already paid), tick <b>Refund the extra now</b> and choose cash or bank, or leave it as credit for their next invoice.',
                        'Press <b>Post credit note</b>.'])
                    . $example('Posting', '<p>2 bags at ₦23,000 on an invoice with a ₦10,000 discount on ₦230,000 and 10% VAT: Dr Sales Returns ₦46,000 · Dr VAT ₦4,400 · Cr Discount Allowed ₦2,000 · Cr customer ₦48,400. The 2 bags go back at the cost they left at.</p>')
                    . '<p><b>Refund customer credit</b> (top of the page) pays back credit a customer already holds, e.g. an overpayment. You cannot refund more than they hold.</p>'
                    . $note('warn', 'Reverse in order: a refund before its credit note, and credit notes before their invoice. Reversing a credit note takes the returned goods out of stock again.')
                    . $open('sales/credit_notes.php', 'Open Credit Notes')],
                ['receipt', 'Customer Receipts', 'fa-hand-holding-dollar',
                    $plain('When a customer pays you, record it here and say which invoice(s) the money is for.')
                    . $steps(['In ' . $menu('Sales &amp; Receivables', 'Customer Receipts') . ', press <b>New receipt</b>.',
                        'Choose who paid, the date, the amount and the cash or bank ledger it went into. Add the transfer or cheque reference.',
                        'Their <b>unpaid invoices</b> appear. Press <b>Allocate oldest first</b>, or type how much goes to each.',
                        'Anything not allocated stays <b>on account</b>. Press <b>Post receipt</b>.'])
                    . '<p>The <b>Receivables ageing</b> table shows what each customer owes by how late it is, so you know whom to chase first.</p>'
                    . $open('accounting/receipts.php', 'Open Customer Receipts')],
                ['journal', 'Journal Vouchers', 'fa-book',
                    $plain('Use a journal for anything that is not a sale, purchase, receipt or payment: rent, salaries, the owner bringing in money, bank charges, moving money between bank and cash, or correcting a mistake.')
                    . $steps(['In ' . $menu('Finance &amp; Accounting', 'Journal Vouchers') . ', pick an account on each line and enter a debit <b>or</b> a credit.',
                        'Add lines until <b>Total debit = Total credit</b>; the panel turns green.',
                        'Write a <b>narration</b> and press <b>Post journal</b>.'])
                    . '<p>Below the form, the <b>Day book</b> lists every voucher (sales, purchases, receipts, payments, journals, reversals) with a filter by type.</p>'
                    . $open('accounting/journal.php', 'Open Journal Vouchers')],
                ['tb', 'Trial Balance', 'fa-scale-balanced',
                    $plain('Every ledger\'s balance with debits in one column and credits in the other. If the totals agree, every entry was recorded with equal debits and credits.')
                    . '<ul><li>Choose a period: opening balance, the period\'s debits and credits, and the closing balance for each ledger.</li>'
                    . '<li><b>Grouped</b> or <b>Ledgers only</b>; tick <b>Zero balances</b> to include empty ledgers. Click a ledger for its statement.</li>'
                    . '<li><b>Print</b> and <b>CSV</b> need the "Print &amp; export" permission.</li></ul>'
                    . $note('tip', 'The <b>Reconciliation</b> panel runs six checks: every voucher balances; Sundry Debtors equals the customer ledgers; each customer agrees with their invoices and receipts; nothing is over-allocated; every reversal is complete; Sundry Creditors equals the supplier ledgers. All six should show a green tick.')
                    . $open('accounting/trial_balance.php', 'Open Trial Balance')],
                ['printing', 'Printing documents', 'fa-print',
                    '<p>Invoices, bills, receipts, payments, journals, purchase orders and goods received notes print on A4 with your company details, the amount in words, a <b>PAID</b>, <b>REVERSED</b> or <b>NOT APPROVED</b> stamp where it applies, and signature lines. Press <b>Print / Save as PDF</b>; choose "Save as PDF" as the printer to e-mail it.</p>'],
            ];

        case 'purchasing':
            return [
                ['overview', 'How buying and stock fit together', 'fa-diagram-project',
                    $plain('Set up who you buy from and what you buy. Then order it, get the order approved, receive the goods into a warehouse, post the supplier\'s bill and pay it. Stock you hold can be moved between warehouses, counted, and valued at any date.')
                    . $flow(['Suppliers &amp; items', 'Requisition', 'Approval', 'Purchase order', 'Approval', 'Goods receipt', 'Purchase invoice', 'Supplier payment'])
                    . $table(['Menu', 'Pages'], [
                        ['Setup &amp; Master Data', 'Suppliers, Stock Items, Warehouses'],
                        ['Procurement &amp; Payables', 'Purchase Requisitions, Purchase Orders, Goods Receipts, Purchase Invoices, Supplier Payments'],
                        ['Inventory &amp; Warehousing', 'Stock Transfers, Stock Adjustments, Stock Summary, Batches &amp; Serials'],
                    ])
                    . $note('tip', 'How stock and the books relate: the <b>bill</b> posts the purchase to the books (Dr Purchases, Cr supplier) and the <b>sales invoice</b> posts the sale. Stock quantities and their value are kept separately and shown on the Stock Summary. This is how Tally works by default.')],
                ['suppliers', 'Suppliers', 'fa-truck-field',
                    $steps(['In ' . $menu('Setup &amp; Master Data', 'Suppliers') . ', press <b>New supplier</b>.',
                        'Enter the name, contact, TIN, <b>credit days</b> (sets the due date of their bills) and their <b>bank and account number</b>.',
                        'If you already owed them when you started, enter the opening balance as <i>"We owe them (Cr)"</i>. Press <b>Add supplier</b>.'])
                    . '<p>The list shows what you owe each supplier, their unpaid bills, and the last 4 digits of their account. The list icon opens their ledger statement.</p>'
                    . $note('warn', 'A change to a supplier\'s bank details is <b>always</b> written to the edit log, because changing a bank account is a common way to divert payments.')
                    . $open('procurement/suppliers.php', 'Open Suppliers')],
                ['items', 'Stock items, units and opening stock', 'fa-boxes-stacked',
                    $steps(['In ' . $menu('Setup &amp; Master Data', 'Stock Items') . ', press <b>New item</b>. Give it a name; leave the code blank for the next number (IT-00001).',
                        'Choose the <b>unit</b> it is counted in (NOS, PCS, KG…; add more with <b>Units</b>), its purchase and sale prices (defaults on orders and invoices) and a <b>reorder level</b>.',
                        'Already have some? Press the <b>box</b> icon on the item for <b>Opening stock</b>: choose the warehouse, the quantity and the cost per unit.'])
                    . '<p>The list shows on-hand quantity (green OK, orange below reorder level, red out of stock), where it is, the average cost and the value. The list icon opens the item\'s <b>movements</b>: every receipt, sale, transfer and count with the running balance.</p>'
                    . '<p><b>Category</b> is a dropdown of the categories already in use, so names stay consistent; choose <b>+ New category…</b> to add one.</p>'
                    . '<p><b>Batch / serial tracking</b>: choose <b>Batch / lot number</b> for goods with batches (tick <b>Record an expiry date</b> and say how many days before expiry to warn), or <b>Serial number per unit</b> for goods with their own number (counted in whole units). Tracked items show a Batch or Serial badge, and the barcode icon opens their numbers. Tracking can only be switched on or off while the item has no stock.</p>'
                    . '<p>Opening stock of a tracked item asks for its numbers: batch number, dates and quantity (press <b>+ Another batch</b> for several), or the serial numbers one per line. <b>Number them</b> fills a run for you, e.g. prefix "LT-" from 0007 gives LT-0007, LT-0008 …</p>'
                    . '<p><b>Add many</b> opens a sheet for entering many items at once. Type into it, or copy rows from Excel (Name, Code, Category, Unit, Purchase price, Sale price, Reorder level, Opening qty, Tracking) and paste into the first cell. Rows with a problem turn red as you type (hover to see why); <b>Save all</b> saves every row together, with opening stock into the warehouse you choose. A batch item\'s opening stock goes into a batch called OPENING; serial items get their opening stock from the item afterwards, because each unit needs its number.</p>'
                    . $note('tip', 'The unit cannot change once the item has stock movements. An item cannot be made inactive while it still has stock.')
                    . $open('inventory/items.php', 'Open Stock Items')],
                ['warehouses', 'Warehouses', 'fa-warehouse',
                    '<p>' . $menu('Setup &amp; Master Data', 'Warehouses') . ' lists every place stock is kept, with how many items and how much value each holds. Press <b>New warehouse</b> to add one (code and name, e.g. KANO-1, "Kano Shop"). The chart icon opens the Stock Summary for that warehouse.</p>'
                    . $note('tip', 'A warehouse can only be made inactive when it is empty, and at least one must stay active.')
                    . $open('inventory/warehouses.php', 'Open Warehouses')],
                ['requisitions', 'Purchase Requisitions', 'fa-clipboard-question',
                    $plain('A requisition is how staff ask for goods without buying them themselves. It says what is needed, how many, by when and why. A manager approves it; purchasing then orders it from a supplier.')
                    . $steps(['In ' . $menu('Procurement &amp; Payables', 'Purchase Requisitions') . ', press <b>New requisition</b>. Say what it is for, when it is needed and which warehouse it goes to.',
                        'Add the items and quantities. The stock on hand shows on each line, and the estimated price comes from the last purchase price. <b>Add the items below reorder level</b> fills in everything running low, with the quantity to bring it back up.',
                        'Press <b>Submit for approval</b>. Someone other than you opens it and approves or rejects it (a rejected one can be edited and resubmitted).',
                        'On an approved requisition, purchasing presses <b>Create purchase order</b>, chooses the supplier and the agreed prices, and can order only part (e.g. the rest from another supplier). The order is created as a draft linked to the requisition, then goes through its own approval.'])
                    . $flow(['Draft', 'Submitted', 'Approved', 'Partly ordered', 'Ordered'])
                    . $note('tip', 'Orders made from a requisition cannot buy more than it asked for, even when edited. Cancelling such an order gives the quantities back to the requisition so they can be ordered again. Payables Reports › <b>Open requisitions</b> shows what is waiting and for how long.')
                    . $open('procurement/requisitions.php', 'Open Purchase Requisitions')],
                ['po', 'Purchase Orders', 'fa-file-signature',
                    $plain('A purchase order tells the supplier exactly what you want and at what price, before any money is committed. Nothing goes into the books yet.')
                    . $steps(['In ' . $menu('Procurement &amp; Payables', 'Purchase Orders') . ', press <b>New order</b>: supplier, order date, expected delivery, the warehouse to deliver to.',
                        'Add lines: item, quantity and agreed rate (the item\'s purchase price fills in). Tick VAT if the supplier charges it. Totals update as you type.',
                        'Press <b>Save draft</b> to finish later, or <b>Submit for approval</b>.',
                        'An approver opens the order (<b>Review</b>) and presses <b>Approve</b> or <b>Reject</b> with a reason. A rejected order can be edited and submitted again.'])
                    . $flow(['Draft', 'Submitted', 'Approved', 'Partly received', 'Received'])
                    . $note('warn', 'The person who raised or submitted an order <b>cannot approve it</b>. Small teams can allow self-approval in the company settings; it is then flagged "Self-approved" and always logged.')
                    . '<p>An order can be cancelled (with a reason) until goods are received against it. Use the printer icon to send it to the supplier.</p>'
                    . $open('procurement/purchase_orders.php', 'Open Purchase Orders')],
                ['grn', 'Goods Receipts', 'fa-dolly',
                    $plain('Record goods as they arrive. They enter stock in the warehouse straight away, at the order price.')
                    . $steps(['In ' . $menu('Procurement &amp; Payables', 'Goods Receipts') . ', press <b>Receive goods</b> (or <b>Receive goods</b> on an approved order).',
                        '<b>Against an order</b>: choose the order. Everything still outstanding is filled in; change a quantity if only part arrived, leave 0 for items not delivered.',
                        '<b>Direct, no order</b>: for urgent local purchases, choose the supplier and add the items, quantities and prices.',
                        'For an item tracked by batch or serial number, press the button under the item and enter the batch number and expiry date (as printed on the pack), or the serial numbers: type, paste, scan them one after another, or use <b>Number them</b>. A batch number used before fills its dates in. Leave the batch empty (items without expiry dates only) and the receipt number becomes the batch.',
                        'Enter the supplier\'s delivery note number and press <b>Post goods receipt</b>.'])
                    . $note('warn', 'You cannot receive more than is outstanding on an order; extra goods need a new order. A receipt can be reversed (with a reason) until it has been billed; the goods then leave stock again.')
                    . '<p>The header shows <b>Received, not billed</b>: goods you have but no bill for yet.</p>'
                    . $open('procurement/goods_receipts.php', 'Open Goods Receipts')],
                ['bill', 'Purchase Invoices (supplier bills)', 'fa-file-invoice-dollar',
                    $plain('The supplier\'s bill is what goes into the books: it charges Purchases (or an expense) and adds what you owe to the supplier\'s ledger.')
                    . $steps(['In ' . $menu('Procurement &amp; Payables', 'Purchase Invoices') . ', press <b>New bill</b> and choose the supplier. What you owe them and their goods receipts not yet billed appear.',
                        'Type the <b>supplier\'s invoice number</b> exactly as printed on their bill. The due date follows their credit days.',
                        'Choose the <b>goods receipt</b> it is for: the lines fill themselves and NextPrime tells you if the bill differs from what was received (three-way match). For services, leave it blank and type the lines, choosing the ledger (Purchases, an expense, or a fixed asset).',
                        'Tick VAT if they charged it (it goes to VAT Input) and press <b>Post bill</b>.'])
                    . $example('Rice bill', '<p>Bill DF-1182 for 20 bags × ₦20,000 = ₦400,000: Dr Purchases ₦400,000, Cr Dangote Foods ₦400,000.</p>')
                    . $note('warn', 'The same supplier invoice number cannot be posted twice, so a bill is never paid twice by mistake. A bill with payments against it can only be reversed after those payments are reversed.')
                    . $open('procurement/purchase_invoices.php', 'Open Purchase Invoices')],
                ['payment', 'Supplier Payments', 'fa-money-bill-transfer',
                    $steps(['In ' . $menu('Procurement &amp; Payables', 'Supplier Payments') . ', press <b>New payment</b> and choose the supplier. Their bank details and unpaid bills appear.',
                        'Enter the amount, the date and the cash or bank ledger it came from, and the transfer reference.',
                        'Press <b>Allocate oldest first</b> or type how much goes to each bill. Anything extra is an <b>advance</b> to the supplier.',
                        'If withholding tax applies, choose the <b>Withholding tax</b> class (the supplier\'s usual class is chosen for you). NextPrime works it out on the bills\' value before VAT and shows <b>WHT kept back</b> and what <b>leaves the bank</b>. Press <b>Post payment</b>.'])
                    . $example('Payment with WHT', '<p>A bill of ₦43,000 (₦40,000 + VAT ₦3,000), contracts class 5%: WHT ₦2,000 on ₦40,000. Dr supplier ₦43,000 · Cr bank ₦41,000 · Cr WHT Payable ₦2,000. The bill is fully paid; print the <b>WHT credit note</b> for the supplier from the payment.</p>')
                    . '<p>The <b>Payables ageing</b> table shows what you owe each supplier by how late it is.</p>'
                    . $open('procurement/supplier_payments.php', 'Open Supplier Payments')],
                ['transfer', 'Stock Transfers', 'fa-right-left',
                    $steps(['In ' . $menu('Inventory &amp; Warehousing', 'Stock Transfers') . ', press <b>New transfer</b>: from, to and date.',
                        'Add items and quantities; <b>Available</b> shows what the "from" warehouse holds (red if you ask for more).',
                        'Batch / serial items: leave it on <b>Auto pick</b> (earliest expiry first), or press the button under the item and choose the batches or tick the serial numbers (type or scan a number in <b>Find</b> and press Enter to tick it). The same numbers arrive in the other warehouse.',
                        'Press <b>Transfer stock</b>.'])
                    . '<p>Nothing is posted to the books: the goods and their value simply move.</p>'
                    . $open('inventory/stock_transfers.php', 'Open Stock Transfers')],
                ['count', 'Stock Adjustments (stock counts)', 'fa-clipboard-check',
                    $plain('When you count the shelf and it differs from the system (damage, loss, miscount), record the count. Stock changes only after someone else approves it.')
                    . $steps(['In ' . $menu('Inventory &amp; Warehousing', 'Stock Adjustments') . ', press <b>Record a count</b>: warehouse, date and a reason.',
                        'Add the items you counted, or press <b>List everything in this warehouse</b>. Enter what you counted; the difference shows in red (short) or green (extra).',
                        'Batch / serial items: for <b>extra</b> goods enter the batch or serial numbers found; for a <b>shortage</b> say which batches or serials are missing, or leave it to pick the earliest expiry. This is also how <b>expired</b> batches are written off: count them as 0 and choose the expired batch.',
                        'Press <b>Send for approval</b>. An approver opens the count (<b>Review</b>) and approves or rejects it.'])
                    . $note('warn', 'The person who recorded a count cannot approve it (unless the company allows self-approval).')
                    . $open('inventory/stock_adjustments.php', 'Open Stock Adjustments')],
                ['summary', 'Stock Summary', 'fa-chart-column',
                    '<p>' . $menu('Inventory &amp; Warehousing', 'Stock Summary') . ' shows what is on hand in each warehouse and what it is worth at average cost, <b>as at any date</b>. Choose a warehouse to see only that one. Click an item for its movements. The <b>Reorder list</b> shows items below their reorder level and how many you are short. <b>CSV</b> and <b>Print</b> need the "Print &amp; export" permission.</p>'
                    . $open('inventory/stock_summary.php', 'Open Stock Summary')],
                ['lots', 'Batches &amp; Serials', 'fa-barcode',
                    '<p>' . $menu('Inventory &amp; Warehousing', 'Batches &amp; Serials') . ' lists every batch and serial number of the tracked items: where it is, how many are left, when it was made and when it expires (orange: within the item\'s warning days; red: expired).</p>'
                    . $steps(['Use the chips: <b>In stock</b>, <b>Expiring soon</b>, <b>Expired</b>, or <b>All, incl. sold</b>. Choose an item or a warehouse to narrow it; click a column title to sort.',
                        'Type or scan a number in <b>Find</b>. Press Enter on an exact match to open its history at once.',
                        'Click a number for its <b>history</b>: the goods receipt and supplier it came from, transfers, and the invoice or delivery note and customer it went to (and any return).',
                        'The <b>Expiry calendar</b> shows the value expiring in each of the next 12 months, with expired stock in red; click a month to list its batches.'])
                    . '<p>The calendar icon corrects a batch\'s manufacture and expiry dates (the number itself never changes). <b>CSV</b> downloads what is listed.</p>'
                    . $note('warn', 'Expired batches are never sold or delivered, and "earliest expiry first" skips them. Write them off with a stock count. A sale, delivery or transfer of a tracked item can only use numbers that are in that warehouse, so these items never go below zero.')
                    . $open('inventory/lots.php', 'Open Batches &amp; Serials')],
            ];

        case 'banking':
            return [
                ['why', 'Why reconcile the bank?', 'fa-building-columns',
                    $plain('Your bank ledger in NextPrime and your bank statement should tell the same story. On any day they may differ because a deposit has not cleared, a cheque you issued has not been presented, or the bank took charges you have not recorded. Reconciling explains every difference, and catches mistakes and fraud early.')
                    . $example('A typical month end', '<p>Books say ₦115,000. The statement says ₦90,000. The ₦25,000 cheque from a customer you deposited on the 14th is not on the statement yet. Once you mark it, NextPrime shows: books ₦115,000 − deposit not yet credited ₦25,000 = bank <b>₦90,000</b>. Agreed.</p>')],
                ['reconcile', 'Reconciling step by step', 'fa-check-double',
                    $steps(['Open ' . $menu('Finance &amp; Accounting', 'Bank Reconciliation') . '. Choose the bank ledger and the statement date, then <b>Show</b>.',
                        'Under <b>Not yet reconciled</b>, give each entry the <b>bank date</b>: the day it appears on the statement. To do many at once, tick them, choose a date and press <b>Set date on selected</b>.',
                        'Press <b>Save bank dates</b>. The reconciliation statement on the right updates.',
                        'Type the <b>closing balance on your bank statement</b>. NextPrime tells you straight away if it agrees, or by how much it differs.'])
                    . $note('tip', 'Made a mistake? Under <b>Reconciled lately</b>, press the undo arrow to remove a bank date. Bank dates inside a closed period cannot change.')],
                ['import', 'Importing the bank statement', 'fa-file-csv',
                    $plain('Instead of typing bank dates, download your statement from internet banking as a CSV file and import it. NextPrime matches it to your entries for you.')
                    . $steps(['In internet banking (or Excel), save the statement as <b>CSV</b>.',
                        'On the Bank Reconciliation page, under <b>Import a bank statement</b>, choose the file and press <b>Import</b>.',
                        'Entries with the same amount and a close date (up to 15 days before the bank date) get their bank date automatically.',
                        'Lines left under <b>On the statement, not matched</b> are usually bank charges, interest or transfers you have not recorded. Record them with a journal, then press <b>Match</b>; or remove a line that does not belong.'])
                    . $table(['The file needs', 'Example'], [
                        ['A date column', '12/10/2026, 2026-10-12 or 12-Oct-26'],
                        ['A description column', 'TRF FROM MUSA STORES'],
                        ['Either one Amount column (money in positive, money out negative)', '150000.00 / -60000.00'],
                        ['or separate Debit (money out) and Credit (money in) columns', 'Debit 60000.00 · Credit 150000.00'],
                    ])
                    . $note('good', 'Importing the same statement again is safe: lines already imported are skipped.')
                    . $example('Bank charges', '<p>The statement shows "SMS ALERT CHARGES ₦52.50". Post a journal: <b>Dr Bank Charges ₦52.50, Cr Bank Account ₦52.50</b>, then match it.</p>')],
                ['backups', 'What a backup is', 'fa-database',
                    $plain('A backup is a complete copy of everything in NextPrime: companies, books, stock, staff and settings. If the computer or server fails, or data is damaged, a recent backup lets you get it all back.')
                    . '<p>' . $menu('Administration &amp; Control', 'Backups') . ' shows when the last backup was made, whether automatic backups are on, how many are kept and where they are stored.</p>'
                    . $open('data/backups.php', 'Open Backups')],
                ['daily', 'Automatic and manual backups', 'fa-robot',
                    '<ul><li><b>Automatic:</b> once a day NextPrime makes a backup by itself (the first time someone uses the portal after 24 hours, or on a schedule set up by IT). It keeps the newest 14, or the number you choose.</li>'
                    . '<li><b>Back up now:</b> press it before a big change, such as closing the year.</li>'
                    . '<li><b>Verify</b> (stethoscope icon) checks a backup is complete and has not changed since it was made.</li>'
                    . '<li><b>Download</b> saves a copy to your computer. Every download is recorded, because the file holds all your data.</li></ul>'
                    . $note('warn', 'A backup kept only on the same server is lost if the server is. <b>Download one each week</b> and keep it on another device or a cloud drive.')],
                ['restore', 'Getting data back (restore)', 'fa-clock-rotate-left',
                    '<p>Restoring replaces <b>all</b> current data with the copy, so it is deliberately not a button. It is done by your IT administrator, after written approval: they take a fresh backup first, test the chosen backup in a separate database, then restore it. The steps are on the Backups page under "How a backup is restored".</p>'],
            ];

        case 'reports':
            return [
                ['dashboard', 'Business Dashboard', 'fa-chart-pie',
                    $plain('One screen that answers "how are we doing?": sales, margin, profit, cash, who owes us, whom we owe, stock and tax, for the period you choose and compared with an earlier one.')
                    . $steps(['Open ' . $menu('Reports &amp; Analytics', 'Business Dashboard') . '. Choose a period with the chips (This month, Last month, This quarter, This financial year, Last 12 months) or type dates.',
                        'Choose the comparison: <b>vs previous period</b> (the same length just before) or <b>vs last year</b> (the same dates a year earlier). Green arrows are good news, red ones need a look (for costs, down is good).',
                        'Click a figure to open the report behind it, e.g. <b>Customers owe</b> opens the receivables ageing.',
                        'The <b>12-month trend</b> shows sales, purchases and gross margin (switch to <b>Cash flow</b> for money in, money out and the bank balance). Click a legend name to hide or show it; click a month to make it the period.'])
                    . '<p><b>Needs attention</b> lists what is waiting: approvals, overdue invoices, bills due this week, stock below reorder level, expired batches, VAT not filed or paid, WHT not remitted. Click one to go there.</p>'
                    . $note('tip', '<b>Gross margin</b> is net sales less what the goods sold cost you (at average cost); services have no cost. It is a management figure: the books keep purchases as an expense (see Financial Reports).')
                    . $open('analytics/dashboard.php', 'Open the Business Dashboard')],
                ['analysis', 'Sales &amp; Purchase Analysis', 'fa-table-cells',
                    $plain('A table you arrange yourself: pick what goes down the side, what goes across and what to measure. For example customers down the side and months across shows each customer\'s sales every month.')
                    . $steps(['Open ' . $menu('Reports &amp; Analytics', 'Sales &amp; Purchase Analysis') . '. Choose <b>Sales</b> or <b>Purchases</b> and the dates.',
                        '<b>Down the side</b> and <b>Across</b>: customer (or supplier), item, category (or ledger), warehouse, who raised it, state, month, quarter, day of week, document.',
                        '<b>Measure</b>: net sales, quantity, gross margin, margin %, cost of goods, number of documents, average per document.',
                        'Or press a ready view: <i>Sales by customer by month</i>, <i>Items by margin</i>, <i>Category mix by quarter</i>, <i>Sales by person</i>, <i>Busy days</i>, <i>Purchases by supplier by month</i>.',
                        'Click any figure to see the invoice lines behind it, and a document number to open it. Click a column title to sort; <b>Find</b> narrows the rows; <b>Top 20</b> keeps the table short.'])
                    . '<p><b>Heat map</b> shades bigger figures darker; <b>% of total</b> shows each figure as a share. <b>CSV</b> downloads the table as you see it. Your last layout is remembered.</p>'
                    . $open('analytics/analysis.php', 'Open Analysis')],
                ['centre', 'Report Centre', 'fa-magnifying-glass-chart',
                    '<p>' . $menu('Reports &amp; Analytics', 'Report Centre') . ' lists every report you may open, from every part of NextPrime, plus live pages such as the Stock Summary and VAT Returns. Type what you want to know in everyday words ("who owes us", "profit", "slow stock", "VAT") and press Enter to open the best match.</p>'
                    . '<p>Press the <b>star</b> on a report to keep it under <b>Favourites</b>; the reports you opened last appear under <b>Opened recently</b>. The chips show one part of the menu at a time.</p>'
                    . $open('analytics/report_centre.php', 'Open the Report Centre')],
                ['how', 'Using a reports page', 'fa-chart-simple',
                    $plain('Each menu group ends with a <b>Reports</b> page. Pick a report on the left; it appears at once. Change the dates or a filter and it updates by itself.')
                    . '<ul><li><b>Quick periods:</b> This month, Last month, This quarter, This financial year, or type your own dates.</li>'
                    . '<li><b>Sort:</b> click a column heading (click again to reverse). <b>Search</b> narrows the rows as you type; the totals follow.</li>'
                    . '<li>The <b>bar chart</b> shows the biggest entries. Click a voucher number to open it.</li>'
                    . '<li><b>CSV</b> opens the report in Excel and <b>Print</b> gives a paper or PDF copy (both need the "Print &amp; export" right).</li>'
                    . '<li>The report you used last is remembered for next time.</li></ul>'],
                ['master', 'Master Data Reports', 'fa-table-list',
                    $table(['Report', 'Shows'], [['Customer list', 'Contacts, credit terms, price list, tax profile and balance of every customer'], ['Supplier list', 'Contacts, bank and what you owe each supplier'], ['Item price list', 'Standard prices, margin and the price on every price list'], ['Tax codes', 'Rates and the tax each code has charged']])
                    . $open('reports/master.php', 'Open Master Data Reports')],
                ['sales', 'Sales Reports', 'fa-hand-holding-dollar',
                    $table(['Report', 'Shows'], [['Invoice register', 'Every invoice with paid and outstanding'], ['Sales by customer', 'Who buys most, with each customer\'s share'], ['Sales by item', 'What sells, quantities and average price'], ['Receivables ageing', 'What customers owe by how late it is'], ['Customer ledger', 'One customer\'s account line by line'], ['Delivered, not invoiced', 'Goods that left on delivery notes but are not billed yet'], ['Credit notes &amp; returns', 'Every credit note: reason, goods returned, how it was settled or refunded'], ['Quotations &amp; orders', 'Quotations by outcome (win rate) and orders by status']])
                    . $open('reports/sales.php', 'Open Sales Reports')],
                ['purchases', 'Payables Reports', 'fa-cart-shopping',
                    $table(['Report', 'Shows'], [['Purchase register', 'Every supplier bill with paid and unpaid'], ['Purchases by supplier', 'How much is bought from each'], ['Goods received by item', 'Quantities and value received'], ['Payables ageing', 'What you owe by how late it is'], ['Open requisitions', 'Requests waiting for approval or still to order'], ['Open purchase orders', 'Approved orders still to arrive, with late ones marked']])
                    . $open('reports/purchases.php', 'Open Payables Reports')],
                ['stock', 'Stock Reports', 'fa-boxes-stacked',
                    $table(['Report', 'Shows'], [['Stock movement', 'Opening, in, out and closing per item for a period'], ['Stock by warehouse', 'Quantity and value of each item in each warehouse'], ['Reorder report', 'Items below their reorder level and the cost to restock'], ['Slow-moving stock', 'Stock nothing has left for a number of days: money tied up'], ['Item movements', 'Every movement of one item'], ['Batch &amp; serial stock', 'Every batch and serial number in stock, per warehouse, with expiry and value'], ['Expiring batches', 'Batches expiring within a number of days, and those already expired']])
                    . $open('reports/stock.php', 'Open Stock Reports')],
                ['finance', 'Financial Reports', 'fa-chart-line',
                    $plain('<b>Profit &amp; Loss</b> answers "did we make money?" for a period: income less expenses. <b>Balance Sheet</b> answers "what do we own and owe?" on a date: assets = liabilities + equity (equity includes this year\'s profit).')
                    . $table(['Report', 'Shows'], [['Profit &amp; Loss', 'Income and expenses by group, net profit and margin'], ['Balance Sheet', 'Assets, liabilities and equity, with a balance check'], ['General ledger', 'One ledger line by line with running balance'], ['VAT summary', 'Output VAT on sales, input VAT on purchases, and what to pay over'], ['Cash &amp; bank book', 'Money in and out of every cash and bank ledger']])
                    . $note('tip', 'NextPrime keeps periodic books: stock bought is an expense (Purchases) when billed, and the value of stock still on hand is shown on the Stock Summary rather than deducted in the Profit &amp; Loss.')
                    . $open('reports/finance.php', 'Open Financial Reports')],
                ['tax', 'Tax Reports', 'fa-file-contract',
                    $table(['Report', 'Shows'], [['VAT summary by month', 'Output VAT, input VAT and the difference for each month'], ['Sales tax register', 'Every invoice and credit note with customer TIN, tax code, value and VAT, and the return it went into'], ['Purchase VAT register', 'Every supplier bill with TIN, their invoice number and input VAT'], ['WHT schedule', 'Withholding tax per supplier payment with TIN, nature, rate and remittance'], ['VAT returns filed', 'Every return, what was paid and what is still due'], ['Missing tax IDs', 'Customers and suppliers with taxable documents but no TIN']])
                    . $open('reports/tax.php', 'Open Tax Reports')],
                ['admin', 'Control Reports', 'fa-shield-halved',
                    $table(['Report', 'Shows'], [['Activity log', 'Who did what in the company, filtered by kind'], ['Users &amp; roles', 'Every staff member\'s roles and status'], ['Approvals', 'Orders and stock counts approved or rejected, by whom, with self-approvals flagged']])
                    . $open('reports/admin.php', 'Open Control Reports')],
            ];

        case 'controls':
            return [
                ['permissions', 'Who can do what', 'fa-user-shield',
                    $plain('Opening a page and doing something on it are separate rights. Someone may <b>see</b> invoices without being able to <b>post</b> or <b>reverse</b> them. Buttons you are not allowed to use are simply not shown, and NextPrime refuses the action even if someone tries another way.')
                    . $table(['Example right', 'Allows'], [
                        ['Sales Invoice · Post invoices', 'Raising and posting sales invoices'],
                        ['Sales Invoice · Reverse invoices', 'Reversing a posted invoice'],
                        ['Purchase Orders · Approve or reject', 'Approving other people\'s orders'],
                        ['Stock Adjustments · Approve or reject', 'Approving other people\'s stock counts'],
                        ['Company · Close or reopen a period', 'Changing the "books closed up to" date'],
                        ['Backups · Download backups', 'Taking a copy of all data off the server'],
                    ])
                    . '<p>See the Administration Guide for the full list and typical roles.</p>'],
                ['sod', 'No approving your own work', 'fa-people-arrows',
                    $plain('The person who raises a purchase order, or records a stock count, cannot also approve it. A second person checks, so one person alone cannot order goods for themselves or hide missing stock. This is called <b>segregation of duties</b>.')
                    . '<p>Very small teams can switch on <b>Allow self-approval</b> in the company settings (' . $menu('Setup &amp; Master Data', 'Company') . ' › Alter › Security &amp; Controls). Each self-approval is then marked <b>Self-approved</b> on the document and always written to the edit log, even if the log is off.</p>'],
                ['soapproval', 'Sales order approval', 'fa-clipboard-check',
                    '<p>Sales orders above the company\'s <b>automatic approval limit</b> must be approved by someone other than the person who raised or submitted them (unless self-approval is allowed). Orders within the limit are approved automatically and marked <b>Auto</b>. Only approved orders can be invoiced, and never for more than was ordered.</p>'],
                ['lotctl', 'Batch &amp; serial safeguards', 'fa-barcode',
                    '<ul><li>A serial number can be in stock only once; receiving it again while it is in stock is refused, and the same number cannot be sold twice.</li>'
                    . '<li>Batch and serial items never go below zero, whatever the negative-stock setting: every unit that leaves must be a known number in that warehouse.</li>'
                    . '<li>Expired batches cannot be sold or delivered; they leave only through an approved stock count.</li>'
                    . '<li>Returns come back only as numbers sold on that invoice. Reversing a receipt is refused once any of its numbers has been sold or moved.</li>'
                    . '<li>Changing a batch\'s dates is written to the edit log.</li></ul>'],
                ['delivery', 'Delivery safeguards', 'fa-truck',
                    '<ul><li>Goods are delivered only against an <b>approved</b> order, never more than was ordered, and never more than the warehouse holds (unless negative stock is allowed).</li>'
                    . '<li>An invoice from a delivery note cannot bill more than was delivered, and does not move stock again.</li>'
                    . '<li>A delivery note can only be reversed while nothing on it is invoiced; an order with deliveries cannot be cancelled.</li></ul>'],
                ['mailctl', 'Email safeguards', 'fa-envelope',
                    '<ul><li>Sending to customers needs its own right ("Email · Send to customers"); reminder settings and retries need another.</li>'
                    . '<li>The private link in an invoice email opens only that invoice or credit note, read-only, from a random 40-character code that is only in the email. Every other page still needs signing in.</li>'
                    . '<li>Every email is kept in the outbox with its exact content; sending an invoice or statement is also written to the edit log.</li>'
                    . '<li>Staff only get approval emails for documents they are allowed to approve, in companies they may open.</li></ul>'],
                ['csrf', 'Form security tokens', 'fa-shield-halved',
                    '<ul><li>Every form that saves, posts or signs in carries a hidden security token tied to your session, and the server refuses a save that does not have it. This stops another website from quietly submitting forms for a signed-in user.</li>'
                    . '<li>Both steps of the sign-in page (username, then password) carry the token. If the sign-in page was left open too long, it fetches a new token and tries again by itself, so you do not have to reload it.</li>'
                    . '<li>Nothing changes in day-to-day use: the token is added automatically, including to forms that open in pop-up windows.</li></ul>'],
                ['limits', 'Approval limits and the inbox', 'fa-inbox',
                    '<ul><li>Sales orders, purchase orders and requisitions above the company\'s automatic limits always wait for an approver; stock counts always do.</li>'
                    . '<li>Approving from the Approvals Inbox runs the same checks and writes the same log as the document\'s own page.</li>'
                    . '<li>Changing a limit is written to the edit log.</li></ul>'],
                ['taxctl', 'Tax safeguards', 'fa-file-contract',
                    '<ul><li>Every VAT entry goes into exactly one return. Returns follow each other with no gaps or overlaps, and a period can only be filed once it has ended.</li>'
                    . '<li>Entries posted late for a filed month are not lost: they go into the next return and are marked "late".</li>'
                    . '<li>A return is reversed only after its payments, and only the latest one; filing and reversing are written to the edit log.</li>'
                    . '<li>VAT paid cannot be more than is due; withholding tax is remitted only once, and a payment whose WHT was remitted is reversed only after the remittance.</li>'
                    . '<li>Filing returns and paying tax are separate rights from posting invoices and bills.</li></ul>'],
                ['returns', 'Credit note safeguards', 'fa-arrow-rotate-left',
                    '<ul><li>A credit note is always against a posted invoice, for no more than was invoiced and not above the invoice price.</li>'
                    . '<li>It needs a reason, and has its own permission ("Credit Notes · Post credit notes &amp; refunds"); reversing needs another.</li>'
                    . '<li>Refunds cannot exceed the credit a customer holds. An invoice with credit notes, or a credit note with a refund, is reversed only after them.</li></ul>'],
                ['credit', 'Credit limits', 'fa-gauge-high',
                    '<p>Each customer\'s credit limit can <b>warn</b> or <b>block</b>. With block, a credit invoice that takes them over the limit is refused; selling for cash still works. Only staff with "Sales Invoice · Override a blocked credit limit" can post it anyway, after confirming, and the override is always logged.</p>'],
                ['negative', 'Negative stock', 'fa-box-open',
                    '<p>With <b>Allow negative stock</b> off (recommended), nobody can sell, transfer or count away more than a warehouse holds. Switch it on only if you sometimes sell goods before their goods receipt is entered.</p>'],
                ['buying', 'Buying safeguards', 'fa-file-shield',
                    '<ul><li>A requisition is approved by someone other than the person who raised it, and purchase orders made from it cannot order more than it asked for.</li>'
                    . '<li>Goods can only be received against an <b>approved</b> order, and never more than is outstanding.</li>'
                    . '<li>The same supplier invoice number cannot be posted twice.</li>'
                    . '<li>A bill posted against a goods receipt is checked against what was received.</li>'
                    . '<li>Supplier bank-detail changes are always logged.</li>'
                    . '<li>A billed goods receipt cannot be reversed; a paid bill cannot be reversed until its payments are.</li></ul>'],
                ['reverse', 'Reversing instead of deleting', 'fa-rotate-left',
                    '<p>Posted vouchers are never edited or deleted. To undo one, press the <b>reverse</b> button and give a reason.</p>'
                    . '<p>NextPrime posts a <b>reversing entry</b> (RX-00001…) dated today with the debits and credits swapped. The original stays on record, marked <b>Reversed</b>. Reversing a sales invoice returns its stock; reversing a bill frees its goods receipt to be billed again.</p>'
                    . $note('warn', 'An invoice or bill with payments against it must have those payments reversed first. A reversal cannot itself be reversed.')],
                ['period', 'Closing a period', 'fa-calendar-xmark',
                    '<p>In ' . $menu('Setup &amp; Master Data', 'Company') . ' › Alter, set <b>Books closed up to</b>. Nothing can then be posted, reversed, approved or bank-dated on or before that date. Clear the date to reopen the period. Only staff with "Close or reopen a period" can change it.</p>'],
                ['duplicate', 'Protection against double posting', 'fa-clone',
                    '<p>Every posting form can be saved <b>once</b>. A double click, a resend or a slow connection never creates a second copy; NextPrime replies <i>"Already posted as SI-00004"</i>.</p>'],
                ['editlog', 'Edit log', 'fa-clock-rotate-left',
                    '<p>When <b>Enable edit log</b> is Yes, NextPrime records every change to the company, ledgers, customers, suppliers, items, warehouses, vouchers, orders, receipts, counts, approvals, bank dates, access and unlock attempts, with who, when, from where, and the values before and after.</p>'
                    . '<p>See it at the bottom of the Company page, with a search box. Switching the log off is itself recorded.</p>'],
                ['uac', 'User access control', 'fa-user-lock',
                    '<ul><li><b>Yes:</b> only staff on the company\'s <b>access list</b>, plus company-setup administrators, can open the company.</li>'
                    . '<li><b>No:</b> anyone with pages in the company modules can open it.</li></ul>'
                    . '<p>Manage the list under <b>Who can open …</b> on the Company page.</p>'],
                ['vault', 'Company password', 'fa-key',
                    '<p>With <b>Use company password</b> on, the company stays locked until its password is entered, once per sign-in.</p>'
                    . '<ul><li>At least 6 characters, typed twice.</li><li>Five wrong tries lock it for 10 minutes.</li><li>Changing or removing it needs the current password.</li></ul>'
                    . $note('warn', 'Keep the company password safe: it cannot be recovered. It locks access but does not encrypt the stored data.')],
                ['messages', 'Messages you may see', 'fa-message',
                    '<table class="mn-table"><tbody>'
                    . '<tr><td><b>The books are closed up to …</b></td><td>The date is in a closed period. Use a later date or ask an administrator to reopen it.</td></tr>'
                    . '<tr><td><b>Already posted / saved as …</b></td><td>The same form was sent twice; only the first was saved.</td></tr>'
                    . '<tr><td><b>Someone else must approve it</b></td><td>You raised the order or count. Ask an approver.</td></tr>'
                    . '<tr><td><b>Not enough … in …</b></td><td>The warehouse does not hold that many. Check the quantity or receive the goods first.</td></tr>'
                    . '<tr><td><b>Only … is still outstanding on PO-…</b></td><td>More than ordered has arrived. Receive the extra on a new order.</td></tr>'
                    . '<tr><td><b>… bill … is already posted as PI-…</b></td><td>That supplier invoice was entered before.</td></tr>'
                    . '<tr><td><b>… would owe …, over the credit limit</b></td><td>The customer\'s limit blocks the invoice. Take payment first, sell for cash, or ask someone with the override right.</td></tr>'
                    . '<tr><td><b>Payments are recorded against this invoice</b></td><td>Reverse the listed receipts or payments first.</td></tr>'
                    . '<tr><td><b>You do not have permission … (key)</b></td><td>Your role does not include that action. The key in brackets tells your administrator exactly what to grant.</td></tr>'
                    . '</tbody></table>'],
            ];

        case 'administration':
            return [
                ['bell', 'Notifications (the bell)', 'fa-bell',
                    $plain('The bell at the top of every page shows how many notifications you have not read. NextPrime tells you when something waits for <b>your</b> approval, when someone approves or rejects what <b>you</b> raised, and each morning what needs attention in the parts of the business you look after.')
                    . $steps(['Click the bell to see the newest. Click one to go straight to the page where you act on it; it is then marked read.',
                        '<b>Mark all read</b> clears the count. <b>See all notifications</b> opens ' . $menu('Administration &amp; Control', 'Notifications') . ', with filters for approvals, decisions and daily reminders.'])
                    . $note('tip', 'An approval notification closes by itself once someone decides the document, so the bell never asks you to approve something already done.')
                    . '<p><b>Email me a copy</b> (on the Notifications page): enter your email address and choose whether to get approval requests, decisions on what you raised, or both. Leave it empty for no emails.</p>'],
                ['automation', 'AI &amp; Automation: where to find it', 'fa-wand-magic-sparkles',
                    $plain('Much of NextPrime works by itself. ' . $menu('Administration &amp; Control', 'AI &amp; Automation') . ' shows everything it does automatically and where AI helps, whether each is working (green), needs a look (orange) or is switched off (grey), when it last ran, and a button to where you change it.')
                    . $table(['What', 'What it does by itself', 'Where'], [
                        ['Smart Insights (AI)', 'Checks the books for duplicate bills, sales below cost, fraud patterns, credit risk, falling sales and more', 'Administration &amp; Control › Smart Insights'],
                        ['AI summary', 'Turns the findings into a short to-do list in plain English (needs the OpenAI key)', 'Smart Insights › Summarise with AI'],
                        ['Automatic approval', 'Approves orders and requisitions under your limits the moment they are submitted', 'Approvals Inbox'],
                        ['Notifications', 'Tells people what waits for them, decisions, and a daily "needs attention" list', 'The bell, Notifications'],
                        ['Payment reminders', 'Emails customers about overdue invoices, with the invoices attached', 'Email › Payment reminders'],
                        ['Email retries', 'Sends again if the mail server was busy', 'Email › Outbox'],
                        ['Daily backup', 'A full copy of the data every day', 'Backups'],
                        ['Stock', 'Earliest expiry first, never an expired batch; requisitions filled from reorder levels', 'Batches &amp; Serials, Requisitions'],
                        ['Tax', 'VAT on every document, WHT on supplier payments, the VAT return worked out from the ledgers', 'VAT Returns, Withholding Tax'],
                    ])
                    . '<p><b>Run the scheduler now</b> sends waiting emails and the day\'s automatic reminders at once. The scheduler also runs every few minutes while anyone is signed in; to run it at night too, copy the command shown on the page into Windows Task Scheduler.</p>'
                    . $open('control/automation.php', 'Open AI &amp; Automation')],
                ['pdf', 'PDF documents', 'fa-file-pdf',
                    '<p>Every document can be saved as a real PDF file: press <b>PDF</b> in a document\'s window (invoices, credit notes, receipts, payments, bills, journals), on the quotation, sales order and purchase order lists and windows, and the PDF icon on a customer for their <b>statement</b> for the financial year so far. The print pages have a red <b>Download PDF</b> button too.</p>'
                    . '<p>The PDFs carry your letterhead and TIN, the amount in words and, when it applies, a PAID or REVERSED stamp. Emails attach them automatically: invoices and credit notes (you can untick it), statements, quotations, sales orders, purchase orders to suppliers, and the overdue invoices on a payment reminder. A customer who opens the private link in their email can download the PDF as well.</p>'],
                ['email', 'Email: invoices, statements and reminders', 'fa-envelope',
                    $plain('NextPrime can email customers their invoices, credit notes and statements, chase overdue invoices with polite reminders, and email staff when something needs their approval. Every email goes through the outbox, so you can see what was sent, to whom and when.')
                    . $steps(['<b>An invoice or credit note:</b> open it (click its number anywhere) and press <b>Email to customer</b>. The customer\'s address is filled in (or type it and tick <b>Save this address</b>); add a message if you like and press <b>Send</b>. The email shows the amounts and the items, with a private link where the customer can view, print or save the document as a PDF without signing in.',
                        '<b>A statement of account:</b> in ' . $menu('Setup &amp; Master Data', 'Customers') . ' press the envelope on the customer: their balance and every unpaid invoice, each with its link.',
                        '<b>Payment reminders:</b> in ' . $menu('Administration &amp; Control', 'Email') . ' › <b>Payment reminders</b> tick the customers with overdue invoices and press <b>Send reminders</b> (you can add a line such as your bank details). Switch on <b>Send reminders automatically</b> to remind each customer once an invoice is a few days late, then again every week (you choose the days) until it is paid.',
                        '<b>Approval emails for staff:</b> each person enters their address in ' . $menu('Administration &amp; Control', 'Notifications') . ' › <b>Email me a copy</b> and chooses approval requests, decisions, or both.'])
                    . '<p><b>Quotations, sales orders and purchase orders:</b> open the document and press <b>Email</b> (purchase orders: <b>Email to supplier</b>, once approved). The PDF is attached.</p>'
                    . '<p>The <b>Outbox</b> tab lists every email: <b>Sent</b>, <b>Waiting</b>, <b>Failed</b> (with the mail server\'s reason) or <b>Cancelled</b>. Click a subject to see the email exactly as it was sent. If the mail server is busy, NextPrime tries again after 1, 5 and 30 minutes, 2 and 6 hours; <b>Send now</b> tries at once.</p>'
                    . $note('warn', '<b>Setting up:</b> an administrator enters the mail server in System Settings › Notifications (SMTP host, port, username, password, security and the From address), then uses <b>Setup &amp; test</b> › <b>Send test</b>. Common settings: Gmail smtp.gmail.com port 587 with an app password; Microsoft 365 smtp.office365.com port 587; cPanel hosting mail.yourdomain.com port 465. Emails go out in the background every few minutes while anyone is using NextPrime; to send when nobody is signed in, schedule <code>data\\mail_cli.php</code> every 5 minutes in Windows Task Scheduler.')
                    . $open('control/outbox.php', 'Open Email')],
                ['approvals', 'Approvals Inbox and approval limits', 'fa-inbox',
                    '<p>' . $menu('Administration &amp; Control', 'Approvals Inbox') . ' lists every purchase order, sales order, requisition and stock count waiting for your decision, oldest first, with who raised it and how long it has waited (red after 3 days).</p>'
                    . $steps(['Press <b>Approve</b> (add a note if you like) or <b>Reject</b> (say why; the maker is told).',
                        'To decide several at once, tick them and press <b>Approve selected</b> or <b>Reject</b>. Each is decided exactly as on its own page and written to the edit log; if one cannot be approved, the others still are.',
                        'Documents you raised show "Needs another approver" unless the company allows self-approval.'])
                    . '<p><b>Automatic approval</b> (right-hand side): sales orders, purchase orders and requisitions up to the amounts you set are approved the moment they are submitted, so approvers only see the larger ones. 0 means every one needs an approver. Stock counts always need one. The same limits are in Company › Security &amp; Controls.</p>'
                    . $open('control/approvals.php', 'Open the Approvals Inbox')],
                ['insights', 'Smart Insights', 'fa-wand-magic-sparkles',
                    $plain('A set of automatic checks that look for what a sharp accountant would spot, so problems are caught early.')
                    . $table(['Check', 'What it looks for'], [
                        ['Duplicate bills', 'The same supplier billed the same amount twice within 7 days'],
                        ['Sales below cost', 'Goods sold (after discount) for less than they cost'],
                        ['Bank-detail fraud', 'A supplier paid soon after their bank details were changed'],
                        ['Cash below zero, negative stock', 'Usually a missing receipt or goods receipt'],
                        ['Credit risk', 'Customers over their limit; one customer holding most of the overdue money'],
                        ['Trends', 'Sales running well below (or above) the last three months; margin falling'],
                        ['Controls', 'Back-dated or weekend journals, self-approvals, many reversals, missing TINs, slow stock'],
                    ])
                    . '<p>Findings are grouped as <b>Act now</b>, <b>Look soon</b>, <b>Worth a look</b> and <b>Good news</b>. Each shows the documents behind it (click to open) and a button to the page where you fix it. <b>Dismiss</b> hides one you have dealt with.</p>'
                    . $note('tip', '<b>Summarise with AI</b> appears when an administrator has entered an OpenAI key in System Settings › AI configuration. It sends only the findings (titles, names and amounts, never your books) and returns a short to-do list in plain English; you are asked before anything is sent.')
                    . $open('control/insights.php', 'Open Smart Insights')],
                ['import', 'Data Import &amp; Export', 'fa-file-import',
                    $steps(['Open ' . $menu('Administration &amp; Control', 'Data Import &amp; Export') . ' and choose what you are importing: customers, suppliers, ledgers or stock items. <b>Download a template</b> gives the columns with an example row.',
                        'Drop your CSV file on the box (in Excel: File › Save As › CSV), or copy the cells in Excel and press Ctrl+V on the page.',
                        'NextPrime matches your column headings to its fields (e.g. "Supplier name", "TIN", "Account No"). Check the matches and change any that are wrong; fields marked * are required.',
                        'Press <b>Check rows</b>. Rows with a problem turn red with the reason (a duplicate name, an email that is not an email, a group that does not exist…). Fix them in the file and load it again.',
                        'When every row is OK, press <b>Import</b>. All rows go in together, with their ledgers and opening balances, and the import is written to the edit log.'])
                    . '<p><b>Export</b> gives any list (customers, suppliers, chart of accounts, items with stock) or documents for the dates you choose (invoices, bills, receipts and payments, every ledger entry, stock movements) as a file Excel opens, or <b>Everything (ZIP)</b> in one go.</p>'
                    . $note('warn', 'Imports and exports need their own rights ("Import data", "Export data"). Exports contain your customers and figures: keep the files safe.')
                    . $open('data/import_export.php', 'Open Data Import &amp; Export')],
                ['how', 'How access works', 'fa-key',
                    '<p>Every menu page, and every important action on a page, is a <b>permission</b>. Permissions are grouped into <b>roles</b> (for example Storekeeper, Cashier, Manager), and staff are given roles. A staff member can do something if any of their roles has it, or it was granted to them directly, and it was not revoked from them.</p>'
                    . $note('tip', 'After changing someone\'s roles or permissions, they should sign out and in again to see the new menu.')],
                ['roles', 'Create Role and the action rights', 'fa-users-gear',
                    '<p>Create, rename or delete roles, then use <b>Assign Permissions to Role</b> to tick what the role may do. Rights are listed under the same menu groups as the pages. Page rights open a page; action rights look like <b>"Purchase Orders · Approve or reject"</b>.</p>'
                    . $table(['Typical role', 'Give it'], [
                        ['Sales clerk', 'Customers, Sales Invoice (view + post), Customer Receipts (view + post), Stock Summary'],
                        ['Storekeeper', 'Stock Items, Warehouses, Goods Receipts (receive), Stock Transfers, Stock Adjustments (record counts)'],
                        ['Any staff member who needs goods', 'Purchase Requisitions (view + request goods)'],
                        ['Purchasing officer', 'Suppliers, Purchase Requisitions (view), Purchase Orders (create, submit, cancel), Goods Receipts'],
                        ['Manager / approver', 'Purchase Requisitions, Purchase Orders, Sales Orders and Stock Adjustments with "Approve or reject", plus the reports, Business Dashboard and Analysis'],
                        ['Accountant', 'Chart of Accounts, Journal Vouchers, Purchase Invoices, Supplier Payments, Bank Reconciliation, Trial Balance (with Print &amp; export), reversals'],
                        ['Tax officer', 'VAT Returns (file and reverse), Withholding Tax, Tax payments, Tax Reports; WHT rates only for a senior accountant'],
                        ['Administrator', 'Company (create &amp; alter, close periods, access list), Administration &amp; Control, Backups'],
                    ])
                    . $note('warn', 'Keep "raise" and "approve" in different roles, so the same person never does both.')
                    . '<a class="mn-open" href="landingPage.php?landing_page=administration%2Froles%2Fcreaterole.php" data-load-page="administration/roles/createrole.php"><i class="fa-solid fa-arrow-up-right-from-square"></i> Open Create Role</a>'],
                ['permissions', 'Create Permission', 'fa-list-check',
                    '<p>Adds a menu entry or an action right: its label, a unique key, the menu group, the page path (or # for an action) and the sort order. Developers use this when new pages are built.</p>'],
                ['assignment', 'Role Assignment', 'fa-user-tag',
                    '<p>Pick a staff member and tick their roles. The <b>Staff Role Matrix</b> shows everyone\'s current roles and status at a glance.</p>'],
                ['delegated', 'Delegated Permissions', 'fa-user-clock',
                    '<ul><li><b>Direct grant / revoke:</b> give one person a single right, or take one away, without changing their role.</li>'
                    . '<li><b>Temporary delegation:</b> give a right until an expiry date, for example an approver on leave. It stops by itself.</li></ul>'],
                ['audit', 'Permission Audit Log', 'fa-clipboard-check',
                    '<p>Every change to roles, permissions and grants: when, what, who did it and who it affected. Search, sort and export it.</p>'
                    . $note('tip', 'Business changes (vouchers, orders, stock, company settings) are in each company\'s own Edit log; see Controls &amp; Security.')],
                ['password', 'Password Reset', 'fa-unlock-keyhole',
                    '<p>Reset a staff member\'s password, or change your own with your current password.</p>'],
                ['backups', 'Backups', 'fa-database',
                    '<p>' . $menu('Administration &amp; Control', 'Backups') . ': see the Banking &amp; Backups guide. Give "Create &amp; manage backups" and especially "Download backups" only to trusted administrators: a backup holds all company data.</p>'],
                ['settings', 'System Settings', 'fa-sliders',
                    '<p>System-wide settings in groups: Integration &amp; API, AI configuration, Email &amp; notifications, System preferences, Database &amp; backup, Logs &amp; monitoring, Workflow engine, File management, Scheduler, and Audit &amp; compliance. Secret values are stored encrypted; leave a secret field blank to keep its current value.</p>'],
            ];
    }
    return [];
}

/** Renders one guide. Access: signed in and the guide's permission (like every menu page). */
function manual_page(PDO $pdo, string $topic): void
{
    require_auth();
    [$title, $path, $key, $icon, $lead] = MANUAL_TOPICS[$topic];
    if (!defined('LANDING_FRONT_CONTROLLER')) {
        $_SESSION['landing_page'] = $path;
        header('Location: ../landingPage.php');
        exit;
    }
    $staff = (string) current_staff_id();
    if (!hasPermission($pdo, $staff, $key)) {
        http_response_code(403);
        echo '<div class="p-4 md:p-6"><div class="rounded-xl border border-error-200 bg-error-50 p-4 text-error-700">You do not have permission to open this guide.</div></div>';
        return;
    }
    $sections = manual_sections($topic);

    // Search index of every guide this reader may open, for the cross-guide search (client side).
    $allowed = array_filter(MANUAL_TOPICS, static fn ($t) => hasPermission($pdo, $staff, $t[2]));
    $index = [];
    foreach ($allowed as $k => [$t, $p]) {
        foreach (manual_sections($k) as [$id, $st, $sic, $html]) {
            $index[] = ['g' => $k, 'gt' => $t, 'p' => $p, 'id' => 'mn-' . $id, 't' => $st, 'i' => $sic,
                'x' => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES, 'UTF-8')))];
        }
    }
    ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<style>
.mn{--ink:#0f172a;--muted:#64748b;--line:#e6ebe8;--green:#16a34a;--green-d:#15803d;--soft:#f5f8f6;padding:20px clamp(14px,2.2vw,28px) 40px;color:var(--ink);font-size:14.5px;line-height:1.65}
.mn *{box-sizing:border-box}
.mn-hero{position:relative;overflow:hidden;border-radius:24px;padding:26px clamp(20px,3vw,34px);color:#fff;background:radial-gradient(55% 90% at 85% 100%,rgba(34,197,94,.35),transparent 70%),linear-gradient(160deg,#111816,#070b09)}
.mn-hero small{display:flex;align-items:center;gap:10px;color:#4ade80;font-size:11px;font-weight:700;letter-spacing:.24em;text-transform:uppercase}
.mn-hero h1{margin:10px 0 6px;font-family:"Plus Jakarta Sans",sans-serif;font-size:clamp(26px,3vw,36px);font-weight:800;letter-spacing:-.03em;color:#fff}
.mn-hero p{margin:0;max-width:680px;color:rgba(255,255,255,.75)}
.mn-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-top:18px}
.mn-tabs a{display:inline-flex;align-items:center;gap:8px;padding:8px 13px;border:1px solid rgba(255,255,255,.14);border-radius:12px;color:rgba(255,255,255,.75);font-size:13px;font-weight:600;text-decoration:none}
.mn-tabs a:hover{color:#fff;background:rgba(255,255,255,.07)}
.mn-tabs a.on{background:#fff;color:#0b0f0d}
.mn-tools{position:relative;display:flex;flex-wrap:wrap;gap:10px;margin-top:16px}
.mn-tools .q{position:relative;flex:1;min-width:220px}
.mn-tools input{width:100%;height:42px;padding:0 44px 0 14px;border:1px solid rgba(255,255,255,.18);border-radius:12px;background:rgba(255,255,255,.07);color:#fff;font:inherit;outline:none}
.mn-tools input:focus{border-color:#4ade80;background:rgba(255,255,255,.1)}
.mn-tools input::placeholder{color:rgba(255,255,255,.5)}
.mn-tools kbd{position:absolute;right:10px;top:10px;padding:1px 7px;border:1px solid rgba(255,255,255,.25);border-radius:6px;color:rgba(255,255,255,.6);font:600 12px ui-monospace,monospace}
.mn-tools button{height:42px;padding:0 14px;border:1px solid rgba(255,255,255,.18);border-radius:12px;background:transparent;color:#fff;font:600 13px inherit;font-family:inherit;cursor:pointer}
.mn-tools button:hover{background:rgba(255,255,255,.08)}
.mn-count{margin-top:8px;color:rgba(255,255,255,.65);font-size:12.5px;min-height:18px}
.mn-progress{position:sticky;top:0;z-index:5;height:3px;margin:-3px 0 0;background:transparent}
.mn-progress i{display:block;height:100%;width:0;border-radius:3px;background:linear-gradient(90deg,#16a34a,#4ade80);transition:width .15s}
.mn-body{display:grid;grid-template-columns:250px minmax(0,1fr);gap:22px;margin-top:20px;align-items:start}
.mn-toc{position:sticky;top:16px;max-height:calc(100vh - 40px);overflow:auto;padding:14px;border:1px solid var(--line);border-radius:18px;background:#fff}
.mn-toc b{display:block;margin:0 0 8px 6px;color:var(--muted);font-size:11px;letter-spacing:.14em;text-transform:uppercase}
.mn-toc a{display:flex;align-items:center;gap:9px;padding:7px 8px;border-radius:9px;color:#334155;font-size:13px;text-decoration:none;transition:background .15s,color .15s}
.mn-toc a:hover{background:var(--soft);color:var(--green-d)}
.mn-toc a.on{background:#e7f7ec;color:var(--green-d);font-weight:700}
.mn-toc a.dim{opacity:.35}
.mn-toc a i{width:16px;color:var(--green)}
.mn-sec{margin-bottom:16px;padding:20px 24px;border:1px solid var(--line);border-radius:20px;background:#fff;scroll-margin-top:16px;transition:box-shadow .3s}
.mn-sec.flash{box-shadow:0 0 0 3px rgba(34,197,94,.45)}
.mn-sec h2{display:flex;align-items:center;gap:12px;margin:0 0 10px;font-family:"Plus Jakarta Sans",sans-serif;font-size:18px;font-weight:800;letter-spacing:-.01em;cursor:pointer;user-select:none}
.mn-sec h2 i:first-child{display:grid;place-items:center;width:34px;height:34px;border-radius:11px;background:#e7f7ec;color:var(--green-d);font-size:14px}
.mn-sec h2 .tg{margin-left:auto;color:var(--muted);font-size:13px;transition:transform .2s}
.mn-sec.shut h2{margin-bottom:0}.mn-sec.shut h2 .tg{transform:rotate(-90deg)}.mn-sec.shut .mn-in{display:none}
.mn-sec p{margin:0 0 10px}.mn-sec ul{margin:0 0 10px;padding-left:20px}
.mn-steps{counter-reset:s;margin:4px 0 12px;padding:0;list-style:none}
.mn-steps li{position:relative;margin-bottom:8px;padding:10px 12px 10px 48px;border-radius:12px;background:var(--soft)}
.mn-steps li:before{counter-increment:s;content:counter(s);position:absolute;left:12px;top:10px;display:grid;place-items:center;width:24px;height:24px;border-radius:8px;background:linear-gradient(135deg,#22c55e,#15803d);color:#fff;font-size:12px;font-weight:800}
.mn-note{display:flex;gap:10px;margin:10px 0;padding:11px 14px;border-radius:12px;background:#eef6ff;color:#1e40af;font-size:13.5px}
.mn-note.warn{background:#fffbeb;color:#92400e}.mn-note.good{background:#ecfdf5;color:#065f46}
.mn-note i{margin-top:4px}
.mn-open{display:inline-flex;align-items:center;gap:8px;margin-top:6px;padding:8px 13px;border-radius:10px;background:#0b0f0d;color:#fff!important;font-size:13px;font-weight:600;text-decoration:none}
.mn-open:hover{background:#15803d}
.mn-flow{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:6px 0 12px}
.mn-flow span{padding:6px 11px;border-radius:999px;background:#e7f7ec;color:#14532d;font-size:12.5px;font-weight:700}
.mn-flow i{color:#9ca3af;font-size:10px}
.mn-table{width:100%;border-collapse:collapse;font-size:13.5px}.mn-table td{padding:9px 10px;border-bottom:1px solid var(--line);vertical-align:top}.mn-table td:first-child{width:38%}
.mn-plain{margin:2px 0 14px;padding:14px 16px;border-radius:14px;background:linear-gradient(135deg,#f0fdf4,#ecfeff);border:1px solid #c7ecd5}
.mn-plain>b{display:flex;align-items:center;gap:8px;color:#15803d;font-size:12px;letter-spacing:.08em;text-transform:uppercase}
.mn-plain p{margin:6px 0 0;font-size:15px;color:#0f172a}
.mn-example{margin:10px 0 14px;padding:14px 16px;border-radius:14px;background:#fffbeb;border:1px solid #fde68a}
.mn-example>b{display:flex;align-items:center;gap:8px;margin-bottom:6px;color:#92400e;font-size:13px}
.mn-example p:last-child,.mn-example ul:last-child{margin-bottom:0}
.mn-tablewrap{overflow-x:auto;margin:6px 0 12px}
.mn-grid th{padding:9px 10px;background:#f5f8f6;color:#475569;font-size:11.5px;letter-spacing:.06em;text-align:left;text-transform:uppercase;border-bottom:1px solid var(--line)}
.mn-grid td:first-child{width:auto}
.mn-other{display:none;margin-bottom:16px;padding:16px 18px;border:1px solid #c7ecd5;border-radius:18px;background:#f0fdf4}
.mn-other b.h{display:block;margin-bottom:8px;color:#15803d;font-size:12px;letter-spacing:.1em;text-transform:uppercase}
.mn-other a{display:flex;gap:10px;align-items:flex-start;padding:8px 10px;border-radius:10px;color:#0f172a;text-decoration:none}
.mn-other a:hover{background:#dcfce7}
.mn-other a i{margin-top:4px;color:#16a34a;width:16px}
.mn-other a small{display:block;color:#64748b;font-size:12px;line-height:1.45}
.dark .mn-plain{background:#10241a;border-color:#1f4d33}.dark .mn-plain p{color:#e5e7f5}.dark .mn-example{background:#2a2110;border-color:#5c4718}
.dark .mn-other{background:#10241a;border-color:#1f4d33}.dark .mn-other a{color:#e5e7f5}
.mn-empty{display:none;padding:30px;border:1px dashed var(--line);border-radius:18px;color:var(--muted);text-align:center}
.mn mark{background:#fde68a;border-radius:3px;padding:0 2px;color:inherit}
.dark .mn{--ink:#e5e7f5;--muted:#9aa3b8;--line:#232842;--soft:#171b33}.dark .mn-sec,.dark .mn-toc{background:#12152a}
@media(max-width:980px){.mn-body{grid-template-columns:minmax(0,1fr)}.mn-toc{position:static;max-height:none}}
@media print{.mn-hero .mn-tabs,.mn-tools,.mn-count,.mn-toc,.mn-open,.mn-other,.mn-progress{display:none!important}.mn-body{display:block}.mn-sec{break-inside:avoid}.mn-sec.shut .mn-in{display:block!important}}
</style>
<div class="mn" id="mnRoot">
  <section class="mn-hero">
    <small><i class="fa-solid fa-book"></i> User Manual</small>
    <h1><?= e($title) ?></h1>
    <p><?= e($lead) ?></p>
    <nav class="mn-tabs" aria-label="Guides">
      <?php foreach ($allowed as $k => [$t, $p, $permKey, $ic]) : ?>
        <a href="landingPage.php?landing_page=<?= e(rawurlencode($p)) ?>" data-load-page="<?= e($p) ?>" class="<?= $k === $topic ? 'on' : '' ?>"><i class="fa-solid <?= e($ic) ?>"></i><?= e($t) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="mn-tools">
      <div class="q"><input type="search" id="mnSearch" placeholder="Search all guides... e.g. approve, VAT, transfer" aria-label="Search the manual" autocomplete="off"><kbd>/</kbd></div>
      <button type="button" id="mnFold"><i class="fa-solid fa-compress"></i> Collapse all</button>
      <button type="button" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
    </div>
    <div class="mn-count" id="mnCount"></div>
  </section>
  <div class="mn-progress"><i id="mnBar"></i></div>
  <div class="mn-body">
    <nav class="mn-toc" aria-label="On this page"><b>On this page</b>
      <?php foreach ($sections as [$id, $t, $ic]) : ?><a href="#mn-<?= e($id) ?>" data-mn-jump="mn-<?= e($id) ?>"><i class="fa-solid <?= e($ic) ?>"></i><?= e($t) ?></a><?php endforeach; ?>
    </nav>
    <div id="mnSections">
      <div class="mn-other" id="mnOther"></div>
      <?php foreach ($sections as [$id, $t, $ic, $html]) : ?>
        <section class="mn-sec" id="mn-<?= e($id) ?>"><h2><i class="fa-solid <?= e($ic) ?>"></i><?= e($t) ?><i class="fa-solid fa-chevron-down tg" aria-hidden="true"></i></h2><div class="mn-in"><?= $html ?></div></section>
      <?php endforeach; ?>
      <div class="mn-empty" id="mnEmpty">Nothing matches your search. Try another word.</div>
    </div>
  </div>
</div>
<script>
(function () {
  var guide = <?= json_encode($topic) ?>, index = <?= json_encode($index, JSON_UNESCAPED_UNICODE) ?>;
  var root = document.getElementById('mnRoot'), input = document.getElementById('mnSearch'), other = document.getElementById('mnOther');
  var secs = Array.prototype.slice.call(document.querySelectorAll('#mnSections .mn-sec')), toc = Array.prototype.slice.call(document.querySelectorAll('[data-mn-jump]'));
  var original = new Map(secs.map(function (s) { return [s, s.querySelector('.mn-in').innerHTML]; }));
  function esc(v) { return String(v).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[c]; }); }
  function jump(id) { var t = document.getElementById(id); if (!t) return; t.classList.remove('shut'); t.scrollIntoView({behavior: 'smooth', block: 'start'}); t.classList.add('flash'); setTimeout(function () { t.classList.remove('flash'); }, 1600); }

  // Table of contents: scroll inside the workspace; the current section is highlighted as you read.
  toc.forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); jump(a.dataset.mnJump); }); });
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) toc.forEach(function (a) { a.classList.toggle('on', a.dataset.mnJump === en.target.id); }); });
    }, {rootMargin: '-10% 0px -70% 0px'});
    secs.forEach(function (s) { io.observe(s); });
  }
  // Reading progress bar.
  var bar = document.getElementById('mnBar');
  function progress() { var r = root.getBoundingClientRect(), h = r.height - window.innerHeight; bar.style.width = (h > 0 ? Math.min(100, Math.max(0, -r.top / h * 100)) : 100) + '%'; }
  window.addEventListener('scroll', progress, {passive: true}); document.addEventListener('scroll', progress, {passive: true, capture: true}); progress();

  // Collapse / expand: click a heading, or the button for all.
  secs.forEach(function (s) { s.querySelector('h2').addEventListener('click', function () { s.classList.toggle('shut'); }); });
  var fold = document.getElementById('mnFold');
  fold.addEventListener('click', function () {
    var shut = !secs.every(function (s) { return s.classList.contains('shut'); });
    secs.forEach(function (s) { s.classList.toggle('shut', shut); });
    fold.innerHTML = shut ? '<i class="fa-solid fa-expand"></i> Expand all' : '<i class="fa-solid fa-compress"></i> Collapse all';
  });

  // Search: this guide is filtered and highlighted; other guides are listed with a direct jump.
  function highlight(el, words) {
    var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null), nodes = [], n;
    while ((n = walker.nextNode())) nodes.push(n);
    var re = new RegExp('(' + words.map(function (w) { return w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }).join('|') + ')', 'gi');
    nodes.forEach(function (node) {
      if (!re.test(node.nodeValue)) return; re.lastIndex = 0;
      var span = document.createElement('span'); span.innerHTML = esc(node.nodeValue).replace(re, '<mark>$1</mark>'); node.replaceWith(span);
    });
  }
  var timer = null;
  function search() {
    var q = input.value.trim().toLowerCase(), words = q.split(/\s+/).filter(function (w) { return w.length > 1; }), shown = 0;
    secs.forEach(function (s) {
      var inner = s.querySelector('.mn-in'); inner.innerHTML = original.get(s);
      var text = s.textContent.toLowerCase(), hit = !words.length || words.every(function (w) { return text.indexOf(w) > -1; });
      s.style.display = hit ? '' : 'none';
      if (hit && words.length) { s.classList.remove('shut'); highlight(inner, words); }
      if (hit) shown++;
      var link = toc.find(function (a) { return a.dataset.mnJump === s.id; }); if (link) link.classList.toggle('dim', !hit);
    });
    document.getElementById('mnEmpty').style.display = shown ? 'none' : 'block';
    var elsewhere = words.length ? index.filter(function (r) { var t = (r.t + ' ' + r.x).toLowerCase(); return r.g !== guide && words.every(function (w) { return t.indexOf(w) > -1; }); }) : [];
    if (elsewhere.length) {
      other.innerHTML = '<b class="h"><i class="fa-solid fa-book-open"></i> Also in other guides (' + elsewhere.length + ')</b>' + elsewhere.slice(0, 8).map(function (r) {
        var t = r.x.toLowerCase(), pos = t.indexOf(words[0]), snip = r.x.slice(Math.max(0, pos - 50), pos + 90);
        return '<a href="#" data-g="' + esc(r.p) + '" data-id="' + esc(r.id) + '"><i class="fa-solid ' + esc(r.i) + '"></i><span><b>' + esc(r.t) + '</b> · ' + esc(r.gt) + '<small>' + (pos > 50 ? '… ' : '') + esc(snip) + ' …</small></span></a>';
      }).join('');
      other.style.display = 'block';
      other.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); try { sessionStorage.setItem('mnJump', a.dataset.id); sessionStorage.setItem('mnQuery', input.value); } catch (x) {} if (window.loadPage) window.loadPage(a.dataset.g); }); });
    } else { other.style.display = 'none'; other.innerHTML = ''; }
    document.getElementById('mnCount').textContent = words.length ? shown + ' section' + (shown === 1 ? '' : 's') + ' here' + (elsewhere.length ? ', ' + elsewhere.length + ' in other guides' : '') : '';
  }
  input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 120); });
  input.addEventListener('keydown', function (e) { if (e.key === 'Escape') { input.value = ''; search(); input.blur(); } if (e.key === 'Enter') { var first = secs.find(function (s) { return s.style.display !== 'none'; }); if (first) jump(first.id); } });
  // "/" focuses the search (not while typing in another box). Bound once for the whole portal.
  if (!window.npManualKeys) {
    window.npManualKeys = true;
    document.addEventListener('keydown', function (e) {
      var box = document.getElementById('mnSearch');
      if (!box || e.key !== '/' || e.ctrlKey || e.metaKey || /^(input|textarea|select)$/i.test((e.target.tagName || ''))) return;
      e.preventDefault(); box.focus(); box.select();
    });
  }
  // Arriving from a search result in another guide: restore the search and jump to the section.
  try {
    var target = sessionStorage.getItem('mnJump'), query = sessionStorage.getItem('mnQuery');
    sessionStorage.removeItem('mnJump'); sessionStorage.removeItem('mnQuery');
    if (query) { input.value = query; search(); }
    if (target) setTimeout(function () { jump(target); }, 120);
  } catch (x) {}
}());
</script>
    <?php
}

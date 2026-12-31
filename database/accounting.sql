-- NextPrime native accounting (2026-10-16).
-- NextPrime's own double-entry books. Kept apart from the Tally loader tables (mst_*, trn_*, config), which a
-- full Tally sync truncates. Flow: Company -> Chart of Accounts -> Customers -> Sales Invoice -> Journal ->
-- Customer Receipt -> Trial Balance. Every voucher posts balanced lines into np_voucher_line; reports read
-- opening balances + posted lines only (cancelled vouchers are kept for audit but excluded).

CREATE TABLE IF NOT EXISTS np_company (
  company_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name            VARCHAR(150) NOT NULL,
  legal_name      VARCHAR(200) NULL,
  address         VARCHAR(255) NULL,
  city            VARCHAR(100) NULL,
  state           VARCHAR(100) NULL,
  country         VARCHAR(100) NOT NULL DEFAULT 'Nigeria',
  phone           VARCHAR(40)  NULL,
  email           VARCHAR(150) NULL,
  tax_id          VARCHAR(60)  NULL,
  currency_code   CHAR(3)      NOT NULL DEFAULT 'NGN',
  currency_symbol VARCHAR(5)   NOT NULL DEFAULT '₦',
  vat_rate        DECIMAL(5,2) NOT NULL DEFAULT 7.50,
  fy_start        DATE         NOT NULL,
  books_begin     DATE         NOT NULL,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by      VARCHAR(15)  NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (company_id),
  UNIQUE KEY uq_np_company_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Account groups (Tally-style primary groups and sub-groups). nature decides the side of the books.
CREATE TABLE IF NOT EXISTS np_account_group (
  group_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NOT NULL,
  name         VARCHAR(120) NOT NULL,
  parent_id    INT UNSIGNED NULL,
  nature       ENUM('Asset','Liability','Equity','Income','Expense') NOT NULL,
  is_system    TINYINT(1) NOT NULL DEFAULT 0,
  sort_order   INT NOT NULL DEFAULT 0,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (group_id),
  UNIQUE KEY uq_np_group (company_id, name),
  KEY ix_np_group_parent (parent_id),
  CONSTRAINT fk_np_group_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_group_parent  FOREIGN KEY (parent_id)  REFERENCES np_account_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ledger accounts. Every customer also gets one ledger under Sundry Debtors.
CREATE TABLE IF NOT EXISTS np_account (
  account_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id      INT UNSIGNED NOT NULL,
  group_id        INT UNSIGNED NOT NULL,
  code            VARCHAR(20)  NOT NULL,
  name            VARCHAR(150) NOT NULL,
  opening_balance DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  opening_type    ENUM('Dr','Cr') NOT NULL DEFAULT 'Dr',
  system_key      VARCHAR(30)  NULL,
  description     VARCHAR(255) NULL,
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_by      VARCHAR(15)  NULL,
  created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (account_id),
  UNIQUE KEY uq_np_account_code (company_id, code),
  UNIQUE KEY uq_np_account_name (company_id, name),
  UNIQUE KEY uq_np_account_system (company_id, system_key),
  KEY ix_np_account_group (group_id),
  CONSTRAINT fk_np_account_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_account_group   FOREIGN KEY (group_id)   REFERENCES np_account_group (group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_customer (
  customer_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id     INT UNSIGNED NOT NULL,
  account_id     INT UNSIGNED NOT NULL,
  code           VARCHAR(20)  NOT NULL,
  name           VARCHAR(150) NOT NULL,
  contact_person VARCHAR(120) NULL,
  phone          VARCHAR(40)  NULL,
  email          VARCHAR(150) NULL,
  address        VARCHAR(255) NULL,
  city           VARCHAR(100) NULL,
  state          VARCHAR(100) NULL,
  tax_id         VARCHAR(60)  NULL,
  credit_limit   DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  credit_days    INT NOT NULL DEFAULT 0,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_by     VARCHAR(15) NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id),
  UNIQUE KEY uq_np_customer_code (company_id, code),
  UNIQUE KEY uq_np_customer_account (account_id),
  CONSTRAINT fk_np_customer_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_customer_account FOREIGN KEY (account_id) REFERENCES np_account (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Voucher numbering per company and type; rows are locked with SELECT ... FOR UPDATE while posting.
CREATE TABLE IF NOT EXISTS np_counter (
  company_id   INT UNSIGNED NOT NULL,
  counter_key  VARCHAR(20)  NOT NULL,
  next_no      INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (company_id, counter_key),
  CONSTRAINT fk_np_counter_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_voucher (
  voucher_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id     INT UNSIGNED NOT NULL,
  voucher_type   ENUM('Sales','Journal','Receipt') NOT NULL,
  voucher_no     VARCHAR(30)  NOT NULL,
  voucher_date   DATE         NOT NULL,
  customer_id    INT UNSIGNED NULL,
  reference      VARCHAR(100) NULL,
  narration      VARCHAR(500) NULL,
  subtotal       DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  discount       DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  tax_rate       DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
  tax_amount     DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  total          DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  due_date       DATE NULL,
  status         ENUM('Posted','Cancelled') NOT NULL DEFAULT 'Posted',
  created_by     VARCHAR(15) NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancelled_by   VARCHAR(15) NULL,
  cancelled_at   DATETIME NULL,
  cancel_reason  VARCHAR(255) NULL,
  PRIMARY KEY (voucher_id),
  UNIQUE KEY uq_np_voucher_no (company_id, voucher_type, voucher_no),
  KEY ix_np_voucher_date (company_id, voucher_date),
  KEY ix_np_voucher_customer (customer_id),
  CONSTRAINT fk_np_voucher_company  FOREIGN KEY (company_id)  REFERENCES np_company (company_id),
  CONSTRAINT fk_np_voucher_customer FOREIGN KEY (customer_id) REFERENCES np_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The general ledger: every voucher's balanced debit/credit lines.
CREATE TABLE IF NOT EXISTS np_voucher_line (
  line_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  voucher_id  INT UNSIGNED NOT NULL,
  company_id  INT UNSIGNED NOT NULL,
  account_id  INT UNSIGNED NOT NULL,
  debit       DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  credit      DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  narration   VARCHAR(255) NULL,
  sort_order  INT NOT NULL DEFAULT 0,
  PRIMARY KEY (line_id),
  KEY ix_np_line_voucher (voucher_id),
  KEY ix_np_line_account (company_id, account_id),
  CONSTRAINT fk_np_line_voucher FOREIGN KEY (voucher_id) REFERENCES np_voucher (voucher_id),
  CONSTRAINT fk_np_line_account FOREIGN KEY (account_id) REFERENCES np_account (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_invoice_item (
  item_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  voucher_id   INT UNSIGNED NOT NULL,
  description  VARCHAR(255) NOT NULL,
  quantity     DECIMAL(14,3) NOT NULL DEFAULT 1.000,
  rate         DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  amount       DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  sort_order   INT NOT NULL DEFAULT 0,
  PRIMARY KEY (item_id),
  KEY ix_np_item_voucher (voucher_id),
  CONSTRAINT fk_np_item_voucher FOREIGN KEY (voucher_id) REFERENCES np_voucher (voucher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which invoices a customer receipt settles (bill-wise, like Tally's "Agst Ref").
CREATE TABLE IF NOT EXISTS np_receipt_allocation (
  allocation_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_voucher_id  INT UNSIGNED NOT NULL,
  invoice_voucher_id  INT UNSIGNED NOT NULL,
  amount              DECIMAL(18,2) NOT NULL,
  PRIMARY KEY (allocation_id),
  KEY ix_np_alloc_receipt (receipt_voucher_id),
  KEY ix_np_alloc_invoice (invoice_voucher_id),
  CONSTRAINT fk_np_alloc_receipt FOREIGN KEY (receipt_voucher_id) REFERENCES np_voucher (voucher_id),
  CONSTRAINT fk_np_alloc_invoice FOREIGN KEY (invoice_voucher_id) REFERENCES np_voucher (voucher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Menu: the Accounting category, in workflow order, granted to the admin role (roleID 1).
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Accounting','Company Creation','accounting/company.php','solar:buildings-3-linear','accounting.company','Create and manage companies (books).',1,1),
 ('Accounting','Chart of Accounts','accounting/chart_of_accounts.php','solar:buildings-3-linear','accounting.chart','Account groups and ledgers.',2,1),
 ('Accounting','Customer Setup','accounting/customers.php','solar:buildings-3-linear','accounting.customers','Customers and their ledgers.',3,1),
 ('Accounting','Sales Invoice','accounting/sales_invoice.php','solar:buildings-3-linear','accounting.sales_invoice','Raise and cancel sales invoices.',4,1),
 ('Accounting','Journal Posting','accounting/journal.php','solar:buildings-3-linear','accounting.journal','Post journal vouchers; day book.',5,1),
 ('Accounting','Customer Receipt','accounting/receipts.php','solar:buildings-3-linear','accounting.receipts','Receive customer payments against invoices.',6,1),
 ('Accounting','Trial Balance','accounting/trial_balance.php','solar:buildings-3-linear','accounting.trial_balance','Trial balance as at any date.',7,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), sort_order = VALUES(sort_order), is_active = 1;

INSERT IGNORE INTO roleperm (roleID, permID)
SELECT 1, permID FROM permission WHERE category = 'Accounting';

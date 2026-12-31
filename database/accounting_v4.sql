-- NextPrime v4 (2026-10-17): action-level permissions, Inventory & Warehousing, Suppliers & Procurement,
-- Banking reconciliation and Backups. Follows Tally_ERP_Sidebar_Menu_Roles_Permissions_Explained_v0_3.docx:
-- permission names module.resource.action; no self-approval of purchase orders or stock adjustments (SoD-01, SoD-04)
-- unless the company allows it (logged); restore is not an in-app action.
-- Inventory posting policy (Tally default, "periodic"): purchases and sales post to the books; stock quantities and
-- values are kept in np_stock_move and valued at weighted average cost; no automatic cost-of-sales journal.

-- ---------------------------------------------------------------- vouchers: purchases and supplier payments
ALTER TABLE np_voucher
  MODIFY voucher_type ENUM('Sales','Journal','Receipt','Reversal','Purchase','Payment') NOT NULL,
  ADD COLUMN supplier_id INT UNSIGNED NULL AFTER customer_id,
  ADD KEY ix_np_voucher_supplier (supplier_id);

ALTER TABLE np_company
  ADD COLUMN allow_self_approval TINYINT(1) NOT NULL DEFAULT 0 AFTER edit_log_enabled,
  ADD COLUMN allow_negative_stock TINYINT(1) NOT NULL DEFAULT 0 AFTER allow_self_approval;

-- ---------------------------------------------------------------- suppliers
CREATE TABLE IF NOT EXISTS np_supplier (
  supplier_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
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
  bank_name      VARCHAR(100) NULL,
  bank_account   VARCHAR(40)  NULL,
  credit_days    INT NOT NULL DEFAULT 0,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_by     VARCHAR(15) NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (supplier_id),
  UNIQUE KEY uq_np_supplier_code (company_id, code),
  UNIQUE KEY uq_np_supplier_account (account_id),
  CONSTRAINT fk_np_supplier_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_supplier_account FOREIGN KEY (account_id) REFERENCES np_account (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_voucher ADD CONSTRAINT fk_np_voucher_supplier FOREIGN KEY (supplier_id) REFERENCES np_supplier (supplier_id);

-- ---------------------------------------------------------------- inventory masters
CREATE TABLE IF NOT EXISTS np_uom (
  uom_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id  INT UNSIGNED NOT NULL,
  code        VARCHAR(15)  NOT NULL,
  name        VARCHAR(60)  NOT NULL,
  decimals    TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (uom_id),
  UNIQUE KEY uq_np_uom (company_id, code),
  CONSTRAINT fk_np_uom_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_warehouse (
  warehouse_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NOT NULL,
  code         VARCHAR(20)  NOT NULL,
  name         VARCHAR(120) NOT NULL,
  address      VARCHAR(255) NULL,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (warehouse_id),
  UNIQUE KEY uq_np_warehouse_code (company_id, code),
  UNIQUE KEY uq_np_warehouse_name (company_id, name),
  CONSTRAINT fk_np_warehouse_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_item (
  item_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id     INT UNSIGNED NOT NULL,
  code           VARCHAR(30)  NOT NULL,
  name           VARCHAR(150) NOT NULL,
  description    VARCHAR(255) NULL,
  category       VARCHAR(80)  NULL,
  uom_id         INT UNSIGNED NOT NULL,
  sale_price     DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  purchase_price DECIMAL(18,2) NOT NULL DEFAULT 0.00,
  reorder_level  DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_by     VARCHAR(15) NULL,
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (item_id),
  UNIQUE KEY uq_np_item_code (company_id, code),
  UNIQUE KEY uq_np_item_name (company_id, name),
  CONSTRAINT fk_np_item_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_item_uom FOREIGN KEY (uom_id) REFERENCES np_uom (uom_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every stock movement: + into a warehouse, - out of it. rate = cost per unit at the time (weighted average for outs).
CREATE TABLE IF NOT EXISTS np_stock_move (
  move_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NOT NULL,
  item_id      INT UNSIGNED NOT NULL,
  warehouse_id INT UNSIGNED NOT NULL,
  move_date    DATE NOT NULL,
  qty          DECIMAL(14,3) NOT NULL,
  rate         DECIMAL(18,4) NOT NULL DEFAULT 0,
  source_type  ENUM('Opening','GRN','Sale','Transfer','Adjustment','Reversal') NOT NULL,
  source_id    INT UNSIGNED NULL,
  source_no    VARCHAR(30) NULL,
  note         VARCHAR(255) NULL,
  created_by   VARCHAR(15) NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (move_id),
  KEY ix_np_move_item (company_id, item_id, warehouse_id, move_date),
  KEY ix_np_move_source (source_type, source_id),
  CONSTRAINT fk_np_move_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_move_item FOREIGN KEY (item_id) REFERENCES np_item (item_id),
  CONSTRAINT fk_np_move_warehouse FOREIGN KEY (warehouse_id) REFERENCES np_warehouse (warehouse_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_invoice_item
  ADD COLUMN stock_item_id INT UNSIGNED NULL AFTER voucher_id,
  ADD COLUMN warehouse_id INT UNSIGNED NULL AFTER stock_item_id;

CREATE TABLE IF NOT EXISTS np_stock_transfer (
  transfer_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  transfer_no   VARCHAR(30) NOT NULL,
  transfer_date DATE NOT NULL,
  from_warehouse_id INT UNSIGNED NOT NULL,
  to_warehouse_id   INT UNSIGNED NOT NULL,
  notes         VARCHAR(255) NULL,
  created_by    VARCHAR(15) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (transfer_id),
  UNIQUE KEY uq_np_transfer_no (company_id, transfer_no),
  CONSTRAINT fk_np_transfer_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_stock_adjustment (
  adjustment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  adjustment_no VARCHAR(30) NOT NULL,
  adjustment_date DATE NOT NULL,
  warehouse_id  INT UNSIGNED NOT NULL,
  reason        VARCHAR(255) NOT NULL,
  status        ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  created_by    VARCHAR(15) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  decided_by    VARCHAR(15) NULL,
  decided_at    DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  self_approved TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (adjustment_id),
  UNIQUE KEY uq_np_adjustment_no (company_id, adjustment_no),
  CONSTRAINT fk_np_adjustment_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_stock_adjustment_line (
  line_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  adjustment_id INT UNSIGNED NOT NULL,
  item_id       INT UNSIGNED NOT NULL,
  system_qty    DECIMAL(14,3) NOT NULL,
  counted_qty   DECIMAL(14,3) NOT NULL,
  PRIMARY KEY (line_id),
  CONSTRAINT fk_np_adjline_adj FOREIGN KEY (adjustment_id) REFERENCES np_stock_adjustment (adjustment_id),
  CONSTRAINT fk_np_adjline_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- procurement
CREATE TABLE IF NOT EXISTS np_purchase_order (
  po_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  po_no         VARCHAR(30) NOT NULL,
  supplier_id   INT UNSIGNED NOT NULL,
  warehouse_id  INT UNSIGNED NOT NULL,
  po_date       DATE NOT NULL,
  expected_date DATE NULL,
  reference     VARCHAR(100) NULL,
  notes         VARCHAR(500) NULL,
  tax_rate      DECIMAL(5,2) NOT NULL DEFAULT 0,
  subtotal      DECIMAL(18,2) NOT NULL DEFAULT 0,
  tax_amount    DECIMAL(18,2) NOT NULL DEFAULT 0,
  total         DECIMAL(18,2) NOT NULL DEFAULT 0,
  status        ENUM('Draft','Submitted','Approved','Rejected','Cancelled','Partly received','Received') NOT NULL DEFAULT 'Draft',
  created_by    VARCHAR(15) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_by  VARCHAR(15) NULL,
  submitted_at  DATETIME NULL,
  decided_by    VARCHAR(15) NULL,
  decided_at    DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  self_approved TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (po_id),
  UNIQUE KEY uq_np_po_no (company_id, po_no),
  KEY ix_np_po_supplier (supplier_id),
  CONSTRAINT fk_np_po_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_po_supplier FOREIGN KEY (supplier_id) REFERENCES np_supplier (supplier_id),
  CONSTRAINT fk_np_po_warehouse FOREIGN KEY (warehouse_id) REFERENCES np_warehouse (warehouse_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_po_line (
  line_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  po_id        INT UNSIGNED NOT NULL,
  item_id      INT UNSIGNED NOT NULL,
  quantity     DECIMAL(14,3) NOT NULL,
  rate         DECIMAL(18,2) NOT NULL,
  amount       DECIMAL(18,2) NOT NULL,
  received_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
  sort_order   INT NOT NULL DEFAULT 0,
  PRIMARY KEY (line_id),
  CONSTRAINT fk_np_poline_po FOREIGN KEY (po_id) REFERENCES np_purchase_order (po_id),
  CONSTRAINT fk_np_poline_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_grn (
  grn_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NOT NULL,
  grn_no       VARCHAR(30) NOT NULL,
  po_id        INT UNSIGNED NULL,
  supplier_id  INT UNSIGNED NOT NULL,
  warehouse_id INT UNSIGNED NOT NULL,
  grn_date     DATE NOT NULL,
  reference    VARCHAR(100) NULL,
  notes        VARCHAR(500) NULL,
  status       ENUM('Posted','Reversed') NOT NULL DEFAULT 'Posted',
  bill_voucher_id INT UNSIGNED NULL,
  created_by   VARCHAR(15) NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reversed_by  VARCHAR(15) NULL,
  reversed_at  DATETIME NULL,
  reverse_reason VARCHAR(255) NULL,
  PRIMARY KEY (grn_id),
  UNIQUE KEY uq_np_grn_no (company_id, grn_no),
  CONSTRAINT fk_np_grn_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_grn_supplier FOREIGN KEY (supplier_id) REFERENCES np_supplier (supplier_id),
  CONSTRAINT fk_np_grn_po FOREIGN KEY (po_id) REFERENCES np_purchase_order (po_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_grn_line (
  line_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  grn_id     INT UNSIGNED NOT NULL,
  po_line_id INT UNSIGNED NULL,
  item_id    INT UNSIGNED NOT NULL,
  quantity   DECIMAL(14,3) NOT NULL,
  rate       DECIMAL(18,2) NOT NULL,
  PRIMARY KEY (line_id),
  CONSTRAINT fk_np_grnline_grn FOREIGN KEY (grn_id) REFERENCES np_grn (grn_id),
  CONSTRAINT fk_np_grnline_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- banking
CREATE TABLE IF NOT EXISTS np_bank_clearance (
  line_id       INT UNSIGNED NOT NULL,
  company_id    INT UNSIGNED NOT NULL,
  cleared_date  DATE NOT NULL,
  statement_ref VARCHAR(100) NULL,
  cleared_by    VARCHAR(15) NULL,
  cleared_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (line_id),
  CONSTRAINT fk_np_clear_line FOREIGN KEY (line_id) REFERENCES np_voucher_line (line_id),
  CONSTRAINT fk_np_clear_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_bank_statement_line (
  stmt_line_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  account_id    INT UNSIGNED NOT NULL,
  txn_date      DATE NOT NULL,
  description   VARCHAR(255) NULL,
  amount        DECIMAL(18,2) NOT NULL,
  matched_line_id INT UNSIGNED NULL,
  batch         VARCHAR(40) NOT NULL,
  imported_by   VARCHAR(15) NULL,
  imported_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (stmt_line_id),
  KEY ix_np_stmt_account (company_id, account_id, txn_date),
  CONSTRAINT fk_np_stmt_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_stmt_account FOREIGN KEY (account_id) REFERENCES np_account (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- backups
CREATE TABLE IF NOT EXISTS np_backup (
  backup_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  file_name   VARCHAR(120) NOT NULL,
  size_bytes  BIGINT UNSIGNED NOT NULL DEFAULT 0,
  tables      INT NOT NULL DEFAULT 0,
  row_count   BIGINT UNSIGNED NOT NULL DEFAULT 0,
  sha256      CHAR(64) NULL,
  kind        ENUM('Manual','Automatic') NOT NULL DEFAULT 'Manual',
  created_by  VARCHAR(15) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (backup_id),
  UNIQUE KEY uq_np_backup_file (file_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Who ran, downloaded, verified or deleted a backup (backups cover the whole database, so this is not per company).
CREATE TABLE IF NOT EXISTS np_backup_event (
  event_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  backup_id  INT UNSIGNED NULL,
  file_name  VARCHAR(120) NOT NULL,
  action     VARCHAR(30) NOT NULL,
  detail     VARCHAR(255) NULL,
  staff_id   VARCHAR(15) NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (event_id),
  KEY ix_np_backup_event (backup_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backup settings are database-wide: the portal settings table, group "backups".
INSERT IGNORE INTO settings (setting_key, setting_value, setting_group) VALUES
 ('backups.auto_enabled', '1', 'backups'), ('backups.keep_automatic', '14', 'backups');

-- ---------------------------------------------------------------- VAT Input ledger for existing companies
INSERT INTO np_account (company_id, group_id, code, name, system_key)
SELECT c.company_id, g.group_id, '2110', 'VAT Input', 'vat_input'
FROM np_company c JOIN np_account_group g ON g.company_id = c.company_id AND g.name = 'Duties & Taxes'
WHERE NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND a.system_key = 'vat_input')
  AND NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND (a.code = '2110' OR a.name = 'VAT Input'));

-- ---------------------------------------------------------------- one-time form tokens on stock and purchase documents
ALTER TABLE np_purchase_order ADD COLUMN post_token VARCHAR(64) NULL AFTER self_approved, ADD UNIQUE KEY uq_np_po_token (company_id, post_token);
ALTER TABLE np_grn ADD COLUMN post_token VARCHAR(64) NULL AFTER reverse_reason, ADD UNIQUE KEY uq_np_grn_token (company_id, post_token);
ALTER TABLE np_stock_transfer ADD COLUMN post_token VARCHAR(64) NULL AFTER notes, ADD UNIQUE KEY uq_np_transfer_token (company_id, post_token);
ALTER TABLE np_stock_adjustment ADD COLUMN post_token VARCHAR(64) NULL AFTER self_approved, ADD UNIQUE KEY uq_np_adjustment_token (company_id, post_token);

-- ---------------------------------------------------------------- inventory defaults for existing companies
INSERT IGNORE INTO np_uom (company_id, code, name, decimals)
SELECT company_id, u.code, u.name, u.decimals FROM np_company
CROSS JOIN (SELECT 'NOS' code, 'Numbers' name, 0 decimals UNION ALL SELECT 'PCS', 'Pieces', 0 UNION ALL SELECT 'KG', 'Kilograms', 3) u;
INSERT IGNORE INTO np_warehouse (company_id, code, name) SELECT company_id, 'MAIN', 'Main Location' FROM np_company;

-- ---------------------------------------------------------------- menu order: modules in the document's order
UPDATE permission SET sort_order = sort_order + 100 WHERE category = 'Administration' AND sort_order < 100;
UPDATE permission SET sort_order = sort_order + 100 WHERE category = 'User Manual' AND sort_order < 190;

-- ---------------------------------------------------------------- permissions
-- Pages (shown in the menu) and actions (path '#', never in the menu; granted in Create Role like any other).
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Accounting','Company · Create & alter companies','#','solar:buildings-3-linear','company.profiles.manage','Create a company and change its settings and company password.',60,1),
 ('Accounting','Company · Close or reopen a period','#','solar:buildings-3-linear','company.periods.close','Change the "books closed up to" date.',61,1),
 ('Accounting','Company · Who can open a company','#','solar:buildings-3-linear','security.assignments.manage','Grant or remove staff on a company access list.',62,1),
 ('Accounting','Chart of Accounts · Manage ledgers & groups','#','solar:buildings-3-linear','finance.accounts.manage','Create, edit and deactivate ledgers and sub-groups.',63,1),
 ('Accounting','Customers · Add & edit customers','#','solar:buildings-3-linear','sales.customers.manage','Create and change customers and their opening balances.',64,1),
 ('Accounting','Sales Invoice · Post invoices','#','solar:buildings-3-linear','sales.invoices.post','Raise and post sales invoices, credit or cash.',65,1),
 ('Accounting','Sales Invoice · Reverse invoices','#','solar:buildings-3-linear','sales.invoices.reverse','Reverse a posted sales invoice.',66,1),
 ('Accounting','Journal · Post journals','#','solar:buildings-3-linear','finance.journals.post','Post journal vouchers.',67,1),
 ('Accounting','Journal · Reverse journals','#','solar:buildings-3-linear','finance.journals.reverse','Reverse a posted journal.',68,1),
 ('Accounting','Customer Receipt · Post receipts','#','solar:buildings-3-linear','sales.receipts.post','Record money received and allocate it to invoices.',69,1),
 ('Accounting','Customer Receipt · Reverse receipts','#','solar:buildings-3-linear','sales.receipts.reverse','Reverse a posted customer receipt.',70,1),
 ('Accounting','Trial Balance · Print & export','#','solar:buildings-3-linear','finance.reports.export','Print the trial balance and download it as CSV.',71,1),

 ('Procurement','Suppliers','procurement/suppliers.php','solar:cart-large-2-linear','procurement.suppliers.view','Suppliers and their ledgers.',11,1),
 ('Procurement','Purchase Orders','procurement/purchase_orders.php','solar:cart-large-2-linear','procurement.purchase_orders.view','Raise, approve and track purchase orders.',12,1),
 ('Procurement','Goods Receipts','procurement/goods_receipts.php','solar:cart-large-2-linear','procurement.receipts.view','Goods received notes (GRN) into a warehouse.',13,1),
 ('Procurement','Purchase Invoices','procurement/purchase_invoices.php','solar:cart-large-2-linear','procurement.invoices.view','Supplier bills posted to the books.',14,1),
 ('Procurement','Supplier Payments','procurement/supplier_payments.php','solar:cart-large-2-linear','procurement.payments.view','Pay suppliers; payables ageing.',15,1),
 ('Procurement','Suppliers · Add & edit suppliers','#','solar:cart-large-2-linear','procurement.suppliers.manage','Create and change suppliers and their bank details.',80,1),
 ('Procurement','Purchase Orders · Create, submit & cancel','#','solar:cart-large-2-linear','procurement.purchase_orders.create','Draft, edit, submit and cancel purchase orders.',81,1),
 ('Procurement','Purchase Orders · Approve or reject','#','solar:cart-large-2-linear','procurement.purchase_orders.approve','Approve or reject submitted purchase orders (not your own).',82,1),
 ('Procurement','Goods Receipts · Receive goods','#','solar:cart-large-2-linear','procurement.receipts.create','Record goods received into stock.',83,1),
 ('Procurement','Goods Receipts · Reverse receipts','#','solar:cart-large-2-linear','procurement.receipts.reverse','Reverse an unbilled goods receipt.',84,1),
 ('Procurement','Purchase Invoices · Post invoices','#','solar:cart-large-2-linear','procurement.invoices.post','Post supplier bills to the books.',85,1),
 ('Procurement','Purchase Invoices · Reverse invoices','#','solar:cart-large-2-linear','procurement.invoices.reverse','Reverse a posted supplier bill.',86,1),
 ('Procurement','Supplier Payments · Post payments','#','solar:cart-large-2-linear','procurement.payments.post','Record payments to suppliers.',87,1),
 ('Procurement','Supplier Payments · Reverse payments','#','solar:cart-large-2-linear','procurement.payments.reverse','Reverse a posted supplier payment.',88,1),

 ('Inventory','Stock Items','inventory/items.php','solar:box-minimalistic-linear','inventory.items.view','Stock items, units and opening stock.',21,1),
 ('Inventory','Warehouses','inventory/warehouses.php','solar:box-minimalistic-linear','inventory.warehouses.view','Warehouses and stock locations.',22,1),
 ('Inventory','Stock Transfers','inventory/stock_transfers.php','solar:box-minimalistic-linear','inventory.transfers.view','Move stock between warehouses.',23,1),
 ('Inventory','Stock Adjustments','inventory/stock_adjustments.php','solar:box-minimalistic-linear','inventory.adjustments.view','Stock counts and variance adjustments.',24,1),
 ('Inventory','Stock Summary','inventory/stock_summary.php','solar:box-minimalistic-linear','inventory.valuation.view','Stock on hand, value and reorder alerts.',25,1),
 ('Inventory','Stock Items · Add & edit items','#','solar:box-minimalistic-linear','inventory.items.manage','Create and change items, units and opening stock.',90,1),
 ('Inventory','Warehouses · Add & edit warehouses','#','solar:box-minimalistic-linear','inventory.warehouses.manage','Create and change warehouses.',91,1),
 ('Inventory','Stock Transfers · Transfer stock','#','solar:box-minimalistic-linear','inventory.transfers.create','Move stock from one warehouse to another.',92,1),
 ('Inventory','Stock Adjustments · Record counts','#','solar:box-minimalistic-linear','inventory.adjustments.create','Record a stock count for approval.',93,1),
 ('Inventory','Stock Adjustments · Approve or reject','#','solar:box-minimalistic-linear','inventory.adjustments.approve','Approve or reject stock adjustments (not your own).',94,1),

 ('Banking','Bank Reconciliation','banking/bank_reconciliation.php','solar:card-2-linear','banking.reconciliation.view','Match the books to the bank statement.',31,1),
 ('Banking','Bank Reconciliation · Reconcile','#','solar:card-2-linear','banking.reconciliation.reconcile','Set or clear bank dates on entries.',95,1),
 ('Banking','Bank Reconciliation · Import statements','#','solar:card-2-linear','banking.statements.import','Import a bank statement file and match it.',96,1),

 ('Data Management','Backups','data/backups.php','solar:database-linear','data.backups.view','Backup history and status.',41,1),
 ('Data Management','Backups · Create & manage backups','#','solar:database-linear','data.backups.manage','Run a backup now, set automatic backups and delete old ones.',97,1),
 ('Data Management','Backups · Download backups','#','solar:database-linear','data.backups.export','Download a backup file (contains all NextPrime data).',98,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;

INSERT IGNORE INTO roleperm (roleID, permID)
SELECT 1, permID FROM permission WHERE category IN ('Accounting', 'Procurement', 'Inventory', 'Banking', 'Data Management') AND is_active = 1;

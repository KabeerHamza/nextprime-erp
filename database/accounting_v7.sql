-- NextPrime v7 (2026-10-17): detailed workflow steps 2-3 (tally 2.png): Sales Quotation -> Sales Order (with approval
-- by amount) -> Sales Invoice from the order. Sales & Receivables menu gains Customer Management, Quotations, Sales Orders.

CREATE TABLE IF NOT EXISTS np_sales_doc (
  doc_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  doc_type      ENUM('Quotation','Order') NOT NULL,
  doc_no        VARCHAR(30) NOT NULL,
  customer_id   INT UNSIGNED NOT NULL,
  doc_date      DATE NOT NULL,
  valid_until   DATE NULL,
  expected_date DATE NULL,
  warehouse_id  INT UNSIGNED NULL,
  reference     VARCHAR(100) NULL,
  notes         VARCHAR(500) NULL,
  tax_code_id   INT UNSIGNED NULL,
  tax_rate      DECIMAL(5,2) NOT NULL DEFAULT 0,
  subtotal      DECIMAL(18,2) NOT NULL DEFAULT 0,
  discount      DECIMAL(18,2) NOT NULL DEFAULT 0,
  tax_amount    DECIMAL(18,2) NOT NULL DEFAULT 0,
  total         DECIMAL(18,2) NOT NULL DEFAULT 0,
  status        ENUM('Draft','Sent','Accepted','Declined','Submitted','Approved','Rejected','Partly invoiced','Invoiced','Cancelled') NOT NULL DEFAULT 'Draft',
  source_doc_id INT UNSIGNED NULL,
  created_by    VARCHAR(15) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_by  VARCHAR(15) NULL,
  submitted_at  DATETIME NULL,
  decided_by    VARCHAR(15) NULL,
  decided_at    DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  self_approved TINYINT(1) NOT NULL DEFAULT 0,
  auto_approved TINYINT(1) NOT NULL DEFAULT 0,
  post_token    VARCHAR(64) NULL,
  PRIMARY KEY (doc_id),
  UNIQUE KEY uq_np_sales_doc_no (company_id, doc_no),
  UNIQUE KEY uq_np_sales_doc_token (company_id, post_token),
  KEY ix_np_sales_doc (company_id, doc_type, status),
  CONSTRAINT fk_np_sdoc_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_sdoc_customer FOREIGN KEY (customer_id) REFERENCES np_customer (customer_id),
  CONSTRAINT fk_np_sdoc_wh FOREIGN KEY (warehouse_id) REFERENCES np_warehouse (warehouse_id),
  CONSTRAINT fk_np_sdoc_tax FOREIGN KEY (tax_code_id) REFERENCES np_tax_code (tax_code_id),
  CONSTRAINT fk_np_sdoc_source FOREIGN KEY (source_doc_id) REFERENCES np_sales_doc (doc_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_sales_doc_line (
  line_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  doc_id       INT UNSIGNED NOT NULL,
  item_id      INT UNSIGNED NULL,
  description  VARCHAR(255) NOT NULL,
  quantity     DECIMAL(14,3) NOT NULL,
  rate         DECIMAL(18,2) NOT NULL,
  amount       DECIMAL(18,2) NOT NULL,
  invoiced_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
  sort_order   INT NOT NULL DEFAULT 0,
  PRIMARY KEY (line_id),
  CONSTRAINT fk_np_sdl_doc FOREIGN KEY (doc_id) REFERENCES np_sales_doc (doc_id),
  CONSTRAINT fk_np_sdl_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- An invoice raised from an order remembers it, line by line.
ALTER TABLE np_voucher ADD COLUMN sales_doc_id INT UNSIGNED NULL AFTER supplier_id, ADD CONSTRAINT fk_np_voucher_sdoc FOREIGN KEY (sales_doc_id) REFERENCES np_sales_doc (doc_id);
ALTER TABLE np_invoice_item ADD COLUMN sales_doc_line_id INT UNSIGNED NULL AFTER warehouse_id;

-- Approval workflow by amount: orders up to this total are approved automatically on submit; larger ones need an
-- approver (not the maker, unless self-approval is allowed). 0 = every order needs approval.
ALTER TABLE np_company ADD COLUMN so_auto_approve_limit DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER allow_negative_stock;

-- Menu: Sales & Receivables in the order of tally 2.png.
UPDATE permission SET sort_order = 14 WHERE permission_key = 'accounting.sales_invoice';
UPDATE permission SET sort_order = 16 WHERE permission_key = 'accounting.receipts';
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Sales & Receivables','Customer Management','accounting/customers.php','solar:hand-money-linear','sales.customers.view','Customers, their credit limits, price lists and balances.',11,1),
 ('Sales & Receivables','Quotations','sales/quotations.php','solar:hand-money-linear','sales.quotations.view','Price offers to customers, converted to orders.',12,1),
 ('Sales & Receivables','Sales Orders','sales/sales_orders.php','solar:hand-money-linear','sales.orders.view','Confirmed customer orders, approval and invoicing.',13,1),
 ('Sales & Receivables','Quotations · Create, send & convert','#','solar:hand-money-linear','sales.quotations.create','Draft, send, convert, decline and cancel quotations.',268,1),
 ('Sales & Receivables','Sales Orders · Create, submit & cancel','#','solar:hand-money-linear','sales.orders.create','Draft, submit and cancel sales orders.',269,1),
 ('Sales & Receivables','Sales Orders · Approve or reject','#','solar:hand-money-linear','sales.orders.approve','Approve or reject submitted sales orders (not your own).',270,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID)
SELECT 1, permID FROM permission WHERE permission_key IN ('sales.customers.view', 'sales.quotations.view', 'sales.orders.view', 'sales.quotations.create', 'sales.orders.create', 'sales.orders.approve');

-- Reports under each menu category (owner, 2026-10-17): the last entry of each category.
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Setup & Master Data','Master Data Reports','reports/master.php','solar:widget-5-linear','reports.master.view','Customer, supplier, item price and tax code lists.',9,1),
 ('Sales & Receivables','Sales Reports','reports/sales.php','solar:hand-money-linear','reports.sales.view','Invoice register, sales by customer and item, receivables ageing, customer ledger, quotations.',19,1),
 ('Procurement & Payables','Payables Reports','reports/purchases.php','solar:cart-large-2-linear','reports.purchases.view','Purchase register, purchases by supplier, goods received, payables ageing, open orders.',29,1),
 ('Inventory & Warehousing','Stock Reports','reports/stock.php','solar:box-minimalistic-linear','reports.stock.view','Stock movement, stock by warehouse, reorder, slow-moving, item movements.',39,1),
 ('Finance & Accounting','Financial Reports','reports/finance.php','solar:calculator-linear','reports.finance.view','Profit & Loss, Balance Sheet, general ledger, VAT summary, cash & bank book.',49,1),
 ('Administration & Control','Control Reports','reports/admin.php','solar:shield-user-linear','reports.admin.view','Activity log, users & roles, approvals.',185,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key LIKE 'reports.%.view';

-- Inventory & Warehousing also lists Stock Items and Warehouses (as in tally 2.png), alongside Setup & Master Data.
UPDATE permission SET sort_order = 32 WHERE permission_key = 'inventory.transfers.view';
UPDATE permission SET sort_order = 33 WHERE permission_key = 'inventory.adjustments.view';
UPDATE permission SET sort_order = 34 WHERE permission_key = 'inventory.valuation.view';
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Inventory & Warehousing','Stock Items','inventory/items.php','solar:box-minimalistic-linear','inventory.items.list','Stock items, units, opening stock and adding many items at once.',30,1),
 ('Inventory & Warehousing','Warehouses','inventory/warehouses.php','solar:box-minimalistic-linear','inventory.warehouses.list','Warehouses and what each holds.',31,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key IN ('inventory.items.list', 'inventory.warehouses.list');

-- User Manual: Reports Guide, readable by every role.
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('User Manual','Reports Guide','manual/reports.php','solar:book-2-linear','manual.reports','What every report shows and how to use the reports pages.',196,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), sort_order = VALUES(sort_order), is_active = 1;
UPDATE permission SET sort_order = 197 WHERE permission_key = 'manual.controls';
UPDATE permission SET sort_order = 198 WHERE permission_key = 'manual.administration';
INSERT IGNORE INTO roleperm (roleID, permID) SELECT r.roleID, p.permID FROM role r CROSS JOIN permission p WHERE p.category = 'User Manual';

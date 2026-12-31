-- NextPrime v5 (2026-10-17): menu regrouped into the 8 modules of "tally 2.png" (Tally Online Accounting ERP).
-- Pages and their action permissions move together; Tax & Compliance and Reports & Analytics appear once built.
-- Category order = smallest sort_order in the category. Icons are Iconify (Solar) names.

-- 1. Setup & Master Data
UPDATE permission SET category = 'Setup & Master Data', fonts = 'solar:widget-5-linear' WHERE permission_key IN
 ('accounting.company', 'accounting.chart', 'accounting.customers', 'procurement.suppliers.view', 'inventory.items.view', 'inventory.warehouses.view',
  'company.profiles.manage', 'company.periods.close', 'security.assignments.manage', 'finance.accounts.manage', 'sales.customers.manage',
  'procurement.suppliers.manage', 'inventory.items.manage', 'inventory.warehouses.manage');
UPDATE permission SET sort_order = 1, link = 'Company' WHERE permission_key = 'accounting.company';
UPDATE permission SET sort_order = 2 WHERE permission_key = 'accounting.chart';
UPDATE permission SET sort_order = 3, link = 'Customers' WHERE permission_key = 'accounting.customers';
UPDATE permission SET sort_order = 4 WHERE permission_key = 'procurement.suppliers.view';
UPDATE permission SET sort_order = 5 WHERE permission_key = 'inventory.items.view';
UPDATE permission SET sort_order = 6 WHERE permission_key = 'inventory.warehouses.view';

-- 2. Sales & Receivables
UPDATE permission SET category = 'Sales & Receivables', fonts = 'solar:hand-money-linear' WHERE permission_key IN
 ('accounting.sales_invoice', 'accounting.receipts', 'sales.invoices.post', 'sales.invoices.reverse', 'sales.receipts.post', 'sales.receipts.reverse');
UPDATE permission SET sort_order = 11 WHERE permission_key = 'accounting.sales_invoice';
UPDATE permission SET sort_order = 12, link = 'Customer Receipts' WHERE permission_key = 'accounting.receipts';

-- 3. Procurement & Payables
UPDATE permission SET category = 'Procurement & Payables', fonts = 'solar:cart-large-2-linear' WHERE permission_key IN
 ('procurement.purchase_orders.view', 'procurement.receipts.view', 'procurement.invoices.view', 'procurement.payments.view',
  'procurement.purchase_orders.create', 'procurement.purchase_orders.approve', 'procurement.receipts.create', 'procurement.receipts.reverse',
  'procurement.invoices.post', 'procurement.invoices.reverse', 'procurement.payments.post', 'procurement.payments.reverse');
UPDATE permission SET sort_order = 21 WHERE permission_key = 'procurement.purchase_orders.view';
UPDATE permission SET sort_order = 22 WHERE permission_key = 'procurement.receipts.view';
UPDATE permission SET sort_order = 23 WHERE permission_key = 'procurement.invoices.view';
UPDATE permission SET sort_order = 24 WHERE permission_key = 'procurement.payments.view';

-- 4. Inventory & Warehousing
UPDATE permission SET category = 'Inventory & Warehousing', fonts = 'solar:box-minimalistic-linear' WHERE permission_key IN
 ('inventory.transfers.view', 'inventory.adjustments.view', 'inventory.valuation.view', 'inventory.transfers.create', 'inventory.adjustments.create', 'inventory.adjustments.approve');
UPDATE permission SET sort_order = 31 WHERE permission_key = 'inventory.transfers.view';
UPDATE permission SET sort_order = 32 WHERE permission_key = 'inventory.adjustments.view';
UPDATE permission SET sort_order = 33 WHERE permission_key = 'inventory.valuation.view';

-- 5. Finance & Accounting
UPDATE permission SET category = 'Finance & Accounting', fonts = 'solar:calculator-linear' WHERE permission_key IN
 ('accounting.journal', 'accounting.trial_balance', 'banking.reconciliation.view', 'finance.journals.post', 'finance.journals.reverse',
  'finance.reports.export', 'banking.reconciliation.reconcile', 'banking.statements.import');
UPDATE permission SET sort_order = 41, link = 'Journal Vouchers' WHERE permission_key = 'accounting.journal';
UPDATE permission SET sort_order = 42 WHERE permission_key = 'banking.reconciliation.view';
UPDATE permission SET sort_order = 43 WHERE permission_key = 'accounting.trial_balance';

-- 8. Administration & Control (Administration pages + Backups)
UPDATE permission SET category = 'Administration & Control', fonts = 'solar:shield-user-linear'
 WHERE category IN ('Administration', 'Data Management') OR permission_key IN ('data.backups.view', 'data.backups.manage', 'data.backups.export');
UPDATE permission SET sort_order = 175 WHERE permission_key = 'data.backups.view';

-- Action rows (path '#') keep the order after their pages so Create Role lists them under the page.
UPDATE permission SET sort_order = sort_order + 200 WHERE path = '#' AND sort_order < 200;

-- User Manual (v5): guides follow the new menu; two new guides for the new modules, readable by every role.
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('User Manual','Buying & Stock Guide','manual/purchasing.php','solar:book-2-linear','manual.purchasing','Suppliers, purchase orders, goods receipts, bills, payments and stock.',194,1),
 ('User Manual','Banking & Backups Guide','manual/banking.php','solar:book-2-linear','manual.banking','Bank reconciliation, statement import and data backups.',195,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), sort_order = VALUES(sort_order), is_active = 1;
UPDATE permission SET link = 'Books & Sales Guide', description = 'Setup, sales, receipts, journals and the trial balance.' WHERE permission_key = 'manual.accounting';
UPDATE permission SET sort_order = 196 WHERE permission_key = 'manual.controls';
UPDATE permission SET sort_order = 197 WHERE permission_key = 'manual.administration';
INSERT IGNORE INTO roleperm (roleID, permID)
SELECT r.roleID, p.permID FROM role r CROSS JOIN permission p WHERE p.category = 'User Manual';

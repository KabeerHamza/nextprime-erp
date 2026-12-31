-- NextPrime v9 (2026-10-19): Credit Notes / Sales Returns (tally 2.png, Sales & Receivables).
--   Credit note CN- against a posted sales invoice: Dr Sales Returns (+ Dr VAT Output) | Cr Customer, discount share
--   credited back to Discount Allowed; returned stock back into a warehouse at its original cost; the credit settles the
--   invoice's outstanding first; any excess is held for the customer or refunded now (refund voucher RF-: Dr Customer |
--   Cr Cash/Bank).

ALTER TABLE np_voucher
  MODIFY voucher_type ENUM('Sales','Journal','Receipt','Reversal','Purchase','Payment','CreditNote','Refund') NOT NULL,
  ADD COLUMN against_voucher_id INT UNSIGNED NULL AFTER delivery_id,
  ADD KEY ix_np_voucher_against (against_voucher_id);
ALTER TABLE np_invoice_item ADD COLUMN credited_qty DECIMAL(14,3) NOT NULL DEFAULT 0 AFTER amount, ADD COLUMN source_item_id INT UNSIGNED NULL AFTER delivery_line_id;
ALTER TABLE np_stock_move MODIFY source_type ENUM('Opening','GRN','Sale','Transfer','Adjustment','Reversal','Delivery','Return') NOT NULL;

-- Sales Returns ledger (under Sales Accounts) for every company.
INSERT INTO np_account (company_id, group_id, code, name, system_key)
SELECT c.company_id, g.group_id, '4100', 'Sales Returns', 'sales_returns'
FROM np_company c JOIN np_account_group g ON g.company_id = c.company_id AND g.name = 'Sales Accounts'
WHERE NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND a.system_key = 'sales_returns')
  AND NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND (a.code = '4100' OR a.name = 'Sales Returns'));

-- Menu: Credit Notes after Sales Invoice.
UPDATE permission SET sort_order = 17 WHERE permission_key = 'accounting.receipts';
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Sales & Receivables','Credit Notes','sales/credit_notes.php','solar:hand-money-linear','sales.credit_notes.view','Sales returns and credits against invoices, refunds.',16,1),
 ('Sales & Receivables','Credit Notes · Post credit notes & refunds','#','solar:hand-money-linear','sales.credit_notes.post','Raise credit notes (returns, allowances) and refund customers.',273,1),
 ('Sales & Receivables','Credit Notes · Reverse credit notes','#','solar:hand-money-linear','sales.credit_notes.reverse','Reverse a posted credit note or refund.',274,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key LIKE 'sales.credit_notes.%';

-- NextPrime v12 (2026-10-19): Tax & Compliance (tally 2.png module 6).
--   VAT returns: every VAT Output / VAT Input ledger line not yet in a return, up to the period end, is summed; filing
--   posts a settlement voucher (VR-): Dr VAT Output, Cr VAT Input, net to VAT Payable, and marks the lines with the
--   return. Paying the tax office is a tax payment voucher (TP-): Dr VAT Payable, Cr bank. Late entries fall into the
--   next return. A net credit (input > output) stays on VAT Payable as a debit and reduces the next payment.
--   Withholding tax: a supplier payment may deduct WHT at the supplier's WHT rate: Dr supplier (gross), Cr bank (net),
--   Cr WHT Payable. Remitting (TP-): Dr WHT Payable, Cr bank, and the deductions are marked as remitted.

ALTER TABLE np_voucher
  MODIFY voucher_type ENUM('Sales','Journal','Receipt','Reversal','Purchase','Payment','CreditNote','Refund','VatReturn','TaxPayment') NOT NULL,
  ADD COLUMN wht_code_id INT UNSIGNED NULL AFTER tax_amount,
  ADD COLUMN wht_base DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER wht_code_id,
  ADD COLUMN wht_rate DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER wht_base,
  ADD COLUMN wht_amount DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER wht_rate,
  ADD COLUMN wht_remit_voucher_id INT UNSIGNED NULL AFTER wht_amount,
  ADD COLUMN tax_kind ENUM('VAT','WHT') NULL AFTER wht_remit_voucher_id,
  ADD COLUMN vat_return_id INT UNSIGNED NULL AFTER tax_kind,
  ADD KEY ix_np_voucher_wht (company_id, wht_remit_voucher_id);

ALTER TABLE np_voucher_line ADD COLUMN vat_return_id INT UNSIGNED NULL AFTER narration, ADD KEY ix_np_vline_vat (company_id, account_id, vat_return_id);

CREATE TABLE IF NOT EXISTS np_wht_code (
  wht_code_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NOT NULL,
  code         VARCHAR(20) NOT NULL,
  name         VARCHAR(100) NOT NULL,
  rate         DECIMAL(5,2) NOT NULL,
  authority    VARCHAR(60) NOT NULL DEFAULT 'FIRS',
  description  VARCHAR(255) NULL,
  is_active    TINYINT(1) NOT NULL DEFAULT 1,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (wht_code_id),
  UNIQUE KEY uq_np_wht_code (company_id, code),
  CONSTRAINT fk_np_wht_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_supplier ADD COLUMN wht_code_id INT UNSIGNED NULL AFTER tax_id;

CREATE TABLE IF NOT EXISTS np_vat_return (
  return_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id       INT UNSIGNED NOT NULL,
  return_no        VARCHAR(30) NOT NULL,
  period_from      DATE NOT NULL,
  period_to        DATE NOT NULL,
  sales_standard   DECIMAL(18,2) NOT NULL DEFAULT 0,
  sales_zero       DECIMAL(18,2) NOT NULL DEFAULT 0,
  sales_exempt     DECIMAL(18,2) NOT NULL DEFAULT 0,
  purchases_taxed  DECIMAL(18,2) NOT NULL DEFAULT 0,
  output_vat       DECIMAL(18,2) NOT NULL DEFAULT 0,
  input_vat        DECIMAL(18,2) NOT NULL DEFAULT 0,
  net_vat          DECIMAL(18,2) NOT NULL DEFAULT 0,
  late_lines       INT NOT NULL DEFAULT 0,
  voucher_id       INT UNSIGNED NULL,
  status           ENUM('Filed','Paid','Reversed') NOT NULL DEFAULT 'Filed',
  filing_ref       VARCHAR(100) NULL,
  notes            VARCHAR(500) NULL,
  filed_by         VARCHAR(15) NULL,
  filed_at         DATETIME NULL,
  post_token       VARCHAR(64) NULL,
  PRIMARY KEY (return_id),
  UNIQUE KEY uq_np_vat_return_no (company_id, return_no),
  UNIQUE KEY uq_np_vat_return_token (company_id, post_token),
  CONSTRAINT fk_np_vat_return_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ledgers for every company (new companies get them from acc_seed_company).
INSERT INTO np_account (company_id, group_id, code, name, system_key)
SELECT c.company_id, g.group_id, '2120', 'WHT Payable', 'wht_payable'
FROM np_company c JOIN np_account_group g ON g.company_id = c.company_id AND g.name = 'Duties & Taxes'
WHERE NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND a.system_key = 'wht_payable')
  AND NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND (a.code = '2120' OR a.name = 'WHT Payable'));
INSERT INTO np_account (company_id, group_id, code, name, system_key)
SELECT c.company_id, g.group_id, '2130', 'VAT Payable', 'vat_payable'
FROM np_company c JOIN np_account_group g ON g.company_id = c.company_id AND g.name = 'Duties & Taxes'
WHERE NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND a.system_key = 'vat_payable')
  AND NOT EXISTS (SELECT 1 FROM np_account a WHERE a.company_id = c.company_id AND (a.code = '2130' OR a.name = 'VAT Payable'));

-- Usual Nigerian WHT classes; the rates are editable (check the current FIRS / State IRS rates).
INSERT INTO np_wht_code (company_id, code, name, rate, authority, description)
SELECT c.company_id, x.code, x.name, x.rate, 'FIRS', x.descr FROM np_company c
JOIN (SELECT 'CON' code, 'Contracts & supplies' name, 5.00 rate, 'Contracts, supply of goods, construction' descr
      UNION ALL SELECT 'PROF', 'Professional & consultancy', 10.00, 'Professional, consultancy, technical and management fees'
      UNION ALL SELECT 'RENT', 'Rent & hire', 10.00, 'Rent of property and hire of equipment'
      UNION ALL SELECT 'COMM', 'Commission', 10.00, 'Commission and brokerage'
      UNION ALL SELECT 'DIR', 'Directors'' fees', 10.00, 'Fees paid to directors') x
WHERE NOT EXISTS (SELECT 1 FROM np_wht_code w WHERE w.company_id = c.company_id);

-- Menu: a Tax & Compliance category between Finance & Accounting and Administration & Control.
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Tax & Compliance','Tax Codes','tax/tax_codes.php','solar:bill-list-linear','tax.codes.list','Tax codes and rates used on invoices and bills.',50,1),
 ('Tax & Compliance','VAT Returns','tax/vat_returns.php','solar:bill-list-linear','tax.returns.view','Output VAT less input VAT per period, filing and paying the tax office.',51,1),
 ('Tax & Compliance','Withholding Tax','tax/withholding.php','solar:bill-list-linear','tax.wht.view','WHT deducted from supplier payments, credit notes and remittance.',52,1),
 ('Tax & Compliance','Tax Reports','reports/tax.php','solar:bill-list-linear','reports.tax.view','VAT summary, sales and purchase tax registers, WHT schedule, missing tax IDs.',59,1),
 ('Tax & Compliance','VAT Returns · File and reverse returns','#','solar:bill-list-linear','tax.returns.file','Prepare, file and reverse VAT returns.',300,1),
 ('Tax & Compliance','Tax payments · Pay VAT and remit WHT','#','solar:bill-list-linear','tax.payments.post','Pay VAT to the tax office and remit withholding tax.',301,1),
 ('Tax & Compliance','Withholding Tax · Edit WHT rates','#','solar:bill-list-linear','tax.wht.manage','Add and edit withholding tax classes and rates.',302,1),
 ('User Manual','Tax Guide','manual/tax.php','solar:book-2-linear','manual.tax','VAT returns, withholding tax and the tax reports.',196,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key IN ('tax.codes.list', 'tax.returns.view', 'tax.wht.view', 'reports.tax.view', 'tax.returns.file', 'tax.payments.post', 'tax.wht.manage', 'manual.tax');
INSERT IGNORE INTO roleperm (roleID, permID) SELECT r.roleID, p.permID FROM role r CROSS JOIN permission p WHERE p.permission_key = 'manual.tax';

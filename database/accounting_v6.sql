-- NextPrime v6 (2026-10-17): detailed workflow step 1 "Customer & Pricing Setup" (tally 2.png) and Setup > Tax Configuration.
--   Tax codes: a company's tax rates (standard VAT, zero-rated, exempt...) with the ledger they post to.
--   Price lists: special prices per stock item; a customer on a list gets those prices on invoices.
--   Customer: price list, tax profile (default tax code) and credit-limit control (warn or block; block can be
--   overridden only with sales.credit_limit.override, which is always logged).

CREATE TABLE IF NOT EXISTS np_tax_code (
  tax_code_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id  INT UNSIGNED NOT NULL,
  code        VARCHAR(20) NOT NULL,
  name        VARCHAR(100) NOT NULL,
  kind        ENUM('Standard','Zero-rated','Exempt') NOT NULL DEFAULT 'Standard',
  rate        DECIMAL(5,2) NOT NULL DEFAULT 0,
  account_id  INT UNSIGNED NULL,
  is_default  TINYINT(1) NOT NULL DEFAULT 0,
  is_active   TINYINT(1) NOT NULL DEFAULT 1,
  description VARCHAR(255) NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tax_code_id),
  UNIQUE KEY uq_np_tax_code (company_id, code),
  CONSTRAINT fk_np_tax_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_tax_account FOREIGN KEY (account_id) REFERENCES np_account (account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_price_list (
  price_list_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  name          VARCHAR(100) NOT NULL,
  description   VARCHAR(255) NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  created_by    VARCHAR(15) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (price_list_id),
  UNIQUE KEY uq_np_price_list (company_id, name),
  CONSTRAINT fk_np_pl_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_price_list_item (
  price_list_id INT UNSIGNED NOT NULL,
  item_id       INT UNSIGNED NOT NULL,
  rate          DECIMAL(18,2) NOT NULL,
  PRIMARY KEY (price_list_id, item_id),
  CONSTRAINT fk_np_pli_list FOREIGN KEY (price_list_id) REFERENCES np_price_list (price_list_id),
  CONSTRAINT fk_np_pli_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_customer
  ADD COLUMN price_list_id INT UNSIGNED NULL AFTER credit_days,
  ADD COLUMN tax_code_id INT UNSIGNED NULL AFTER price_list_id,
  ADD COLUMN credit_control ENUM('Warn','Block') NOT NULL DEFAULT 'Warn' AFTER tax_code_id,
  ADD CONSTRAINT fk_np_customer_pl FOREIGN KEY (price_list_id) REFERENCES np_price_list (price_list_id),
  ADD CONSTRAINT fk_np_customer_tax FOREIGN KEY (tax_code_id) REFERENCES np_tax_code (tax_code_id);

ALTER TABLE np_voucher
  ADD COLUMN tax_code_id INT UNSIGNED NULL AFTER tax_rate,
  ADD CONSTRAINT fk_np_voucher_tax FOREIGN KEY (tax_code_id) REFERENCES np_tax_code (tax_code_id);

-- Tax codes for existing companies: standard VAT at the company rate (default), zero-rated, exempt.
INSERT IGNORE INTO np_tax_code (company_id, code, name, kind, rate, account_id, is_default, description)
SELECT c.company_id, 'VAT', CONCAT('VAT ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM c.vat_rate)), '%'), 'Standard', c.vat_rate,
       (SELECT a.account_id FROM np_account a WHERE a.company_id = c.company_id AND a.system_key = 'vat_output'), 1, 'Standard rate on most goods and services'
FROM np_company c;
INSERT IGNORE INTO np_tax_code (company_id, code, name, kind, rate, account_id, is_default, description)
SELECT c.company_id, 'ZERO', 'Zero-rated (0%)', 'Zero-rated', 0, (SELECT a.account_id FROM np_account a WHERE a.company_id = c.company_id AND a.system_key = 'vat_output'), 0, 'Taxable at 0%, e.g. exports and basic food items'
FROM np_company c;
INSERT IGNORE INTO np_tax_code (company_id, code, name, kind, rate, account_id, is_default, description)
SELECT c.company_id, 'EXEMPT', 'Exempt (no VAT)', 'Exempt', 0, NULL, 0, 'Outside VAT, e.g. medical and educational services'
FROM np_company c;

-- Menu: Setup & Master Data gains Price Lists and Tax Configuration (order follows tally 2.png).
UPDATE permission SET sort_order = 7 WHERE permission_key = 'inventory.warehouses.view';
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Setup & Master Data','Price Lists','sales/price_lists.php','solar:widget-5-linear','sales.price_lists.view','Special prices per item for groups of customers.',6,1),
 ('Setup & Master Data','Tax Configuration','tax/tax_codes.php','solar:widget-5-linear','tax.codes.view','Tax codes and rates (VAT, zero-rated, exempt).',8,1),
 ('Setup & Master Data','Price Lists · Add & edit price lists','#','solar:widget-5-linear','sales.price_lists.manage','Create price lists and set their prices.',265,1),
 ('Setup & Master Data','Tax Configuration · Add & edit tax codes','#','solar:widget-5-linear','tax.codes.manage','Create and change tax codes and rates.',266,1),
 ('Sales & Receivables','Sales Invoice · Override a blocked credit limit','#','solar:hand-money-linear','sales.credit_limit.override','Post a credit invoice for a customer over a blocking credit limit (always logged).',267,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;

INSERT IGNORE INTO roleperm (roleID, permID)
SELECT 1, permID FROM permission WHERE permission_key IN ('sales.price_lists.view', 'tax.codes.view', 'sales.price_lists.manage', 'tax.codes.manage', 'sales.credit_limit.override');

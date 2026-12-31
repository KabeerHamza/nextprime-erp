-- NextPrime accounting v3 (2026-10-16): the rest of TallyPrime's Company Creation screen.
--  Company details: mailing name, pincode, mobile, fax, website.
--  Base currency:   formal name, suffix symbol, space between amount and symbol, millions vs lakhs grouping,
--                   decimal places, word for the decimal part (kobo), decimal places in amount-in-words.
--  Security & Controls:
--    vault_enabled / vault_hash  company password (like TallyVault): the company stays locked until the password is
--                                entered once per sign-in. It locks access; unlike TallyVault it does not encrypt data.
--    uac_enabled                 Use User Access Control: Yes = only staff on np_company_access (and company-setup
--                                admins) may open it; No = anyone with Accounting permissions.
--    edit_log_enabled            Enable Edit Log: every create / change / reversal is written to np_edit_log.

ALTER TABLE np_company
  ADD COLUMN mailing_name VARCHAR(200) NULL AFTER legal_name,
  ADD COLUMN pincode VARCHAR(20) NULL AFTER country,
  ADD COLUMN mobile VARCHAR(40) NULL AFTER phone,
  ADD COLUMN fax VARCHAR(40) NULL AFTER mobile,
  ADD COLUMN website VARCHAR(150) NULL AFTER email,
  ADD COLUMN currency_formal_name VARCHAR(40) NOT NULL DEFAULT 'Naira' AFTER currency_symbol,
  ADD COLUMN currency_suffix TINYINT(1) NOT NULL DEFAULT 0 AFTER currency_formal_name,
  ADD COLUMN currency_space TINYINT(1) NOT NULL DEFAULT 0 AFTER currency_suffix,
  ADD COLUMN show_millions TINYINT(1) NOT NULL DEFAULT 1 AFTER currency_space,
  ADD COLUMN decimal_places TINYINT NOT NULL DEFAULT 2 AFTER show_millions,
  ADD COLUMN decimal_word VARCHAR(20) NOT NULL DEFAULT 'Kobo' AFTER decimal_places,
  ADD COLUMN words_decimal_places TINYINT NOT NULL DEFAULT 2 AFTER decimal_word,
  ADD COLUMN vault_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER locked_until,
  ADD COLUMN vault_hash VARCHAR(255) NULL AFTER vault_enabled,
  ADD COLUMN uac_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER vault_hash,
  ADD COLUMN edit_log_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER uac_enabled;

CREATE TABLE IF NOT EXISTS np_edit_log (
  log_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id  INT UNSIGNED NOT NULL,
  entity      VARCHAR(30)  NOT NULL,
  entity_id   INT UNSIGNED NULL,
  action      VARCHAR(30)  NOT NULL,
  summary     VARCHAR(500) NOT NULL,
  before_json MEDIUMTEXT   NULL,
  after_json  MEDIUMTEXT   NULL,
  staff_id    VARCHAR(15)  NULL,
  ip_address  VARCHAR(45)  NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY ix_np_log_company (company_id, created_at),
  KEY ix_np_log_entity (company_id, entity, entity_id),
  CONSTRAINT fk_np_log_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

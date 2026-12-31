-- NextPrime accounting v2 (2026-10-16): controls needed for real-world posting.
--  * Reversal instead of silent cancel: a reversing voucher (type Reversal, RX-) posts the swapped lines; the original
--    keeps its lines and becomes status Reversed. Live lines = vouchers in status Posted or Reversed.
--  * post_token: one-time token per form submission; the unique key rejects a second posting of the same form.
--  * payment_mode: Cash sales post the invoice plus a fully allocated receipt in one transaction.
--  * locked_until: no voucher may be dated on or before this date (closed period).
--  * np_company_access: which staff may open which company (holders of accounting.company see every company).

ALTER TABLE np_voucher
  MODIFY voucher_type ENUM('Sales','Journal','Receipt','Reversal') NOT NULL,
  MODIFY status ENUM('Posted','Cancelled','Reversed') NOT NULL DEFAULT 'Posted',
  ADD COLUMN payment_mode ENUM('Credit','Cash') NOT NULL DEFAULT 'Credit' AFTER due_date,
  ADD COLUMN reversal_of INT UNSIGNED NULL AFTER cancel_reason,
  ADD COLUMN reversed_by INT UNSIGNED NULL AFTER reversal_of,
  ADD COLUMN post_token VARCHAR(64) NULL AFTER reversed_by,
  ADD UNIQUE KEY uq_np_voucher_token (company_id, post_token),
  ADD KEY ix_np_voucher_reversal (reversal_of);

ALTER TABLE np_company
  ADD COLUMN locked_until DATE NULL AFTER books_begin;

CREATE TABLE IF NOT EXISTS np_company_access (
  company_id  INT UNSIGNED NOT NULL,
  staff_id    VARCHAR(15)  NOT NULL,
  granted_by  VARCHAR(15)  NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (company_id, staff_id),
  CONSTRAINT fk_np_access_company FOREIGN KEY (company_id) REFERENCES np_company (company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

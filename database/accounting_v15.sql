-- NextPrime v15 (2026-10-20): Email (tally 2.png: "send to customer", payment reminders, approval notices).
--   np_mail: every email NextPrime sends (outbox): queued, sent or failed, with retries. Sent through the SMTP server
--   in System Settings (Notifications). Customer emails: invoices / credit notes (with a private link to view, print
--   or save the document), statements of account, payment reminders (by hand or automatically). Staff emails: a copy
--   of approval requests and decisions, for staff who give their email address and switch it on.

CREATE TABLE IF NOT EXISTS np_mail (
  mail_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NULL,
  kind         VARCHAR(30) NOT NULL,
  to_email     VARCHAR(190) NOT NULL,
  to_name      VARCHAR(190) NULL,
  subject      VARCHAR(250) NOT NULL,
  body_html    MEDIUMTEXT NOT NULL,
  body_text    MEDIUMTEXT NULL,
  ref_type     VARCHAR(30) NULL,
  ref_id       INT UNSIGNED NULL,
  status       ENUM('Queued','Sent','Failed','Cancelled') NOT NULL DEFAULT 'Queued',
  attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error   VARCHAR(500) NULL,
  next_try_at  DATETIME NULL,
  sent_at      DATETIME NULL,
  created_by   VARCHAR(15) NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (mail_id),
  KEY ix_np_mail_queue (status, next_try_at),
  KEY ix_np_mail_ref (company_id, ref_type, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_staff_pref (
  staff_id         VARCHAR(15) NOT NULL,
  email            VARCHAR(190) NULL,
  email_approvals  TINYINT(1) NOT NULL DEFAULT 1,
  email_decisions  TINYINT(1) NOT NULL DEFAULT 1,
  updated_at       TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (staff_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_voucher ADD COLUMN share_token CHAR(40) NULL AFTER post_token, ADD UNIQUE KEY uq_np_voucher_share (share_token);
ALTER TABLE np_company
  ADD COLUMN reminder_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER req_auto_approve_limit,
  ADD COLUMN reminder_after_days SMALLINT UNSIGNED NOT NULL DEFAULT 3 AFTER reminder_enabled,
  ADD COLUMN reminder_every_days SMALLINT UNSIGNED NOT NULL DEFAULT 7 AFTER reminder_after_days,
  ADD COLUMN reminder_last_run DATE NULL AFTER reminder_every_days;

INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Administration & Control','Email Outbox','control/outbox.php','solar:shield-user-linear','control.mail.view','Every email sent: invoices, statements, reminders and staff notices; payment reminders; email settings.',107,1),
 ('Administration & Control','Email · Send to customers','#','solar:shield-user-linear','control.mail.send','Email invoices, statements and payment reminders to customers.',306,1),
 ('Administration & Control','Email · Reminder settings and test','#','solar:shield-user-linear','control.mail.settings','Automatic payment reminders, sending a test email, retrying failed emails.',307,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key IN ('control.mail.view', 'control.mail.send', 'control.mail.settings');

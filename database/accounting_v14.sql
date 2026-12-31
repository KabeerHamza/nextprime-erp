-- NextPrime v14 (2026-10-20): Administration & Control (tally 2.png module 8).
--   Notifications: the bell in the top bar. Built for each user from the live state when they look: approvals waiting
--   for them, decisions on what they raised, and once a day the dashboard's "needs attention" items for their modules.
--   Approvals inbox: everything waiting for the user's approval, across purchase orders, sales orders, requisitions
--   and stock counts. Approval limits: purchase orders and requisitions up to a limit are approved on submission.
--   Data Import & Export, and Smart Insights (rule-based checks, optional AI summary).

CREATE TABLE IF NOT EXISTS np_notification (
  notif_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  staff_id    VARCHAR(15) NOT NULL,
  company_id  INT UNSIGNED NULL,
  kind        VARCHAR(40) NOT NULL,
  tone        ENUM('info','good','warn','bad') NOT NULL DEFAULT 'info',
  title       VARCHAR(200) NOT NULL,
  body        VARCHAR(500) NULL,
  link        VARCHAR(255) NULL,
  dedupe_key  VARCHAR(160) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at     DATETIME NULL,
  resolved_at DATETIME NULL,
  PRIMARY KEY (notif_id),
  UNIQUE KEY uq_np_notif (staff_id, dedupe_key),
  KEY ix_np_notif_staff (staff_id, read_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_company
  ADD COLUMN po_auto_approve_limit DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER so_auto_approve_limit,
  ADD COLUMN req_auto_approve_limit DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER po_auto_approve_limit;
ALTER TABLE np_purchase_order ADD COLUMN auto_approved TINYINT(1) NOT NULL DEFAULT 0 AFTER self_approved;
ALTER TABLE np_requisition ADD COLUMN auto_approved TINYINT(1) NOT NULL DEFAULT 0 AFTER self_approved;

INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Administration & Control','Approvals Inbox','control/approvals.php','solar:shield-user-linear','control.approvals.view','Everything waiting for your approval in one place, with the approval limits.',104,1),
 ('Administration & Control','Notifications','control/notifications.php','solar:shield-user-linear','control.notifications.view','Your notifications: approvals, decisions and daily reminders.',105,1),
 ('Administration & Control','Smart Insights','control/insights.php','solar:shield-user-linear','control.insights.view','Automatic checks for unusual entries, risks and opportunities, with an optional AI summary.',106,1),
 ('Administration & Control','Data Import & Export','data/import_export.php','solar:shield-user-linear','data.transfer.view','Bring customers, suppliers, ledgers and items in from Excel; take any list out.',174,1),
 ('Administration & Control','Data Import & Export · Import data','#','solar:shield-user-linear','data.import.run','Import customers, suppliers, ledgers and stock items.',303,1),
 ('Administration & Control','Data Import & Export · Export data','#','solar:shield-user-linear','data.export.run','Download lists and documents as CSV or a ZIP of everything.',304,1),
 ('Administration & Control','Approvals Inbox · Set approval limits','#','solar:shield-user-linear','control.approvals.settings','Change the automatic approval limits.',305,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key IN ('control.approvals.view', 'control.insights.view', 'data.transfer.view', 'data.import.run', 'data.export.run', 'control.approvals.settings');
-- Everyone gets their own notifications.
INSERT IGNORE INTO roleperm (roleID, permID) SELECT r.roleID, p.permID FROM role r CROSS JOIN permission p WHERE p.permission_key = 'control.notifications.view';

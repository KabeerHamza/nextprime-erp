-- NextPrime v16 (2026-10-20): PDF documents (Dompdf, vendor/) and PDF attachments on emails.
--   np_mail.attachments: what to attach, as references ([{"doc":"voucher","id":12}]); the PDF is made fresh when the
--   email is sent, so the outbox stays small and a retry attaches the same document.

ALTER TABLE np_mail ADD COLUMN attachments TEXT NULL AFTER body_text;

-- AI & Automation: one page listing everything NextPrime does by itself or with AI, with live status.
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Administration & Control','AI & Automation','control/automation.php','solar:shield-user-linear','control.automation.view','Everything NextPrime does by itself or with AI: status, last run, where to change it.',103,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key = 'control.automation.view';

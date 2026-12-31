-- User Manual menu category (2026-10-16): six read-only guides (manual/*.php), granted to every role so all staff
-- can read the manual. Shown after Accounting and Administration (sort 90-93).
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('User Manual','Getting Started','manual/getting_started.php','solar:book-2-linear','manual.getting_started','Signing in, the workspace and companies.',90,1),
 ('User Manual','Accounting Basics','manual/basics.php','solar:book-2-linear','manual.basics','Accounting ideas in plain words.',91,1),
 ('User Manual','First Week Walk-through','manual/walkthrough.php','solar:book-2-linear','manual.walkthrough','A worked example from company to trial balance.',92,1),
 ('User Manual','Accounting Guide','manual/accounting.php','solar:book-2-linear','manual.accounting','The seven Accounting steps.',93,1),
 ('User Manual','Controls & Security','manual/controls.php','solar:book-2-linear','manual.controls','Reversals, closed periods, edit log, access, company password.',94,1),
 ('User Manual','Administration Guide','manual/administration.php','solar:book-2-linear','manual.administration','Roles, permissions, staff access and settings.',95,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), sort_order = VALUES(sort_order), is_active = 1;

INSERT IGNORE INTO roleperm (roleID, permID)
SELECT r.roleID, p.permID FROM role r CROSS JOIN permission p WHERE p.category = 'User Manual';

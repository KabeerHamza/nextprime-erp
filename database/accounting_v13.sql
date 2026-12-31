-- NextPrime v13 (2026-10-19): Reports & Analytics (tally 2.png module 7).
--   Business Dashboard (period KPIs with comparison, 12-month trend, ageing, tops, needs attention),
--   Analysis (pivot of sales / purchase lines in the browser) and the Report Centre (every report in one place).
--   Read-only: no new tables.

INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Reports & Analytics','Business Dashboard','analytics/dashboard.php','solar:chart-2-linear','analytics.dashboard.view','Sales, margin, cash, receivables, payables, stock and tax at a glance, compared with an earlier period.',60,1),
 ('Reports & Analytics','Sales & Purchase Analysis','analytics/analysis.php','solar:chart-2-linear','analytics.analysis.view','Pivot sales or purchases by customer, item, category, month and more; drill into the documents.',61,1),
 ('Reports & Analytics','Report Centre','analytics/report_centre.php','solar:chart-2-linear','analytics.reports.view','Every report of every module in one searchable place, with favourites.',62,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key IN ('analytics.dashboard.view', 'analytics.analysis.view', 'analytics.reports.view');
UPDATE permission SET link = 'Reports & Analytics Guide', description = 'Every report, the Business Dashboard, the Analysis pivot and the Report Centre.' WHERE permission_key = 'manual.reports';

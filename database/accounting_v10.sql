-- NextPrime v10 (2026-10-19): Purchase Requisitions (tally 2.png, Procurement & Payables).
--   Requisition PR-: Draft -> Submitted -> Approved (by someone other than the requester, SoD) / Rejected
--   -> converted to purchase orders (per supplier, part quantities allowed): Partly ordered -> Ordered; Cancelled.
--   Cancelling a purchase order made from a requisition gives the quantities back to it.

CREATE TABLE IF NOT EXISTS np_requisition (
  req_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  req_no        VARCHAR(30) NOT NULL,
  req_date      DATE NOT NULL,
  needed_by     DATE NULL,
  department    VARCHAR(80) NULL,
  warehouse_id  INT UNSIGNED NOT NULL,
  purpose       VARCHAR(500) NULL,
  est_total     DECIMAL(18,2) NOT NULL DEFAULT 0,
  status        ENUM('Draft','Submitted','Approved','Rejected','Partly ordered','Ordered','Cancelled') NOT NULL DEFAULT 'Draft',
  created_by    VARCHAR(15) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_by  VARCHAR(15) NULL,
  submitted_at  DATETIME NULL,
  decided_by    VARCHAR(15) NULL,
  decided_at    DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  self_approved TINYINT(1) NOT NULL DEFAULT 0,
  post_token    VARCHAR(64) NULL,
  PRIMARY KEY (req_id),
  UNIQUE KEY uq_np_req_no (company_id, req_no),
  UNIQUE KEY uq_np_req_token (company_id, post_token),
  CONSTRAINT fk_np_req_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_req_wh FOREIGN KEY (warehouse_id) REFERENCES np_warehouse (warehouse_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_requisition_line (
  line_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  req_id       INT UNSIGNED NOT NULL,
  item_id      INT UNSIGNED NOT NULL,
  quantity     DECIMAL(14,3) NOT NULL,
  est_rate     DECIMAL(18,2) NOT NULL DEFAULT 0,
  ordered_qty  DECIMAL(14,3) NOT NULL DEFAULT 0,
  note         VARCHAR(255) NULL,
  sort_order   INT NOT NULL DEFAULT 0,
  PRIMARY KEY (line_id),
  CONSTRAINT fk_np_reql_req FOREIGN KEY (req_id) REFERENCES np_requisition (req_id),
  CONSTRAINT fk_np_reql_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_purchase_order ADD COLUMN requisition_id INT UNSIGNED NULL AFTER warehouse_id, ADD CONSTRAINT fk_np_po_req FOREIGN KEY (requisition_id) REFERENCES np_requisition (req_id);
ALTER TABLE np_po_line ADD COLUMN requisition_line_id INT UNSIGNED NULL AFTER item_id;

-- Menu: Purchase Requisitions first in Procurement & Payables.
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Procurement & Payables','Purchase Requisitions','procurement/requisitions.php','solar:cart-large-2-linear','procurement.requisitions.view','Requests for goods, approval, and conversion to purchase orders.',20,1),
 ('Procurement & Payables','Purchase Requisitions · Request goods','#','solar:cart-large-2-linear','procurement.requisitions.create','Raise, submit and cancel requisitions.',275,1),
 ('Procurement & Payables','Purchase Requisitions · Approve or reject','#','solar:cart-large-2-linear','procurement.requisitions.approve','Approve or reject requisitions (not your own).',276,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key LIKE 'procurement.requisitions.%';

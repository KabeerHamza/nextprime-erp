-- NextPrime v8 (2026-10-18): detailed workflow step 4 (tally 2.png): Delivery Note (GDN) with pick list.
--   Approved sales order -> delivery note GDN- (stock leaves the warehouse) -> sales invoice from the delivery note
--   (no second stock movement). Once an order has a delivery note, its stock lines are invoiced from delivery notes.

CREATE TABLE IF NOT EXISTS np_delivery (
  delivery_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id    INT UNSIGNED NOT NULL,
  delivery_no   VARCHAR(30) NOT NULL,
  sales_doc_id  INT UNSIGNED NOT NULL,
  customer_id   INT UNSIGNED NOT NULL,
  warehouse_id  INT UNSIGNED NOT NULL,
  delivery_date DATE NOT NULL,
  vehicle       VARCHAR(60) NULL,
  driver        VARCHAR(100) NULL,
  ship_to       VARCHAR(255) NULL,
  notes         VARCHAR(500) NULL,
  status        ENUM('Posted','Partly invoiced','Invoiced','Reversed') NOT NULL DEFAULT 'Posted',
  post_token    VARCHAR(64) NULL,
  created_by    VARCHAR(15) NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reversed_by   VARCHAR(15) NULL,
  reversed_at   DATETIME NULL,
  reverse_reason VARCHAR(255) NULL,
  PRIMARY KEY (delivery_id),
  UNIQUE KEY uq_np_delivery_no (company_id, delivery_no),
  UNIQUE KEY uq_np_delivery_token (company_id, post_token),
  CONSTRAINT fk_np_dlv_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_dlv_order FOREIGN KEY (sales_doc_id) REFERENCES np_sales_doc (doc_id),
  CONSTRAINT fk_np_dlv_customer FOREIGN KEY (customer_id) REFERENCES np_customer (customer_id),
  CONSTRAINT fk_np_dlv_wh FOREIGN KEY (warehouse_id) REFERENCES np_warehouse (warehouse_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_delivery_line (
  line_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  delivery_id   INT UNSIGNED NOT NULL,
  order_line_id INT UNSIGNED NOT NULL,
  item_id       INT UNSIGNED NOT NULL,
  description   VARCHAR(255) NOT NULL,
  quantity      DECIMAL(14,3) NOT NULL,
  invoiced_qty  DECIMAL(14,3) NOT NULL DEFAULT 0,
  PRIMARY KEY (line_id),
  CONSTRAINT fk_np_dlvl_dlv FOREIGN KEY (delivery_id) REFERENCES np_delivery (delivery_id),
  CONSTRAINT fk_np_dlvl_ol FOREIGN KEY (order_line_id) REFERENCES np_sales_doc_line (line_id),
  CONSTRAINT fk_np_dlvl_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE np_sales_doc_line ADD COLUMN delivered_qty DECIMAL(14,3) NOT NULL DEFAULT 0 AFTER invoiced_qty;
ALTER TABLE np_voucher ADD COLUMN delivery_id INT UNSIGNED NULL AFTER sales_doc_id, ADD CONSTRAINT fk_np_voucher_dlv FOREIGN KEY (delivery_id) REFERENCES np_delivery (delivery_id);
ALTER TABLE np_invoice_item ADD COLUMN delivery_line_id INT UNSIGNED NULL AFTER sales_doc_line_id;
ALTER TABLE np_stock_move MODIFY source_type ENUM('Opening','GRN','Sale','Transfer','Adjustment','Reversal','Delivery') NOT NULL;

-- Menu: Delivery Notes between Sales Orders and Sales Invoice.
UPDATE permission SET sort_order = 15 WHERE permission_key = 'accounting.sales_invoice';
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Sales & Receivables','Delivery Notes','sales/deliveries.php','solar:hand-money-linear','sales.deliveries.view','Goods delivered against sales orders, pick lists.',14,1),
 ('Sales & Receivables','Delivery Notes · Deliver goods','#','solar:hand-money-linear','sales.deliveries.create','Post delivery notes (stock leaves the warehouse).',271,1),
 ('Sales & Receivables','Delivery Notes · Reverse deliveries','#','solar:hand-money-linear','sales.deliveries.reverse','Reverse a delivery note that has not been invoiced.',272,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key LIKE 'sales.deliveries.%';

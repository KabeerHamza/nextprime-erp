-- NextPrime v11 (2026-10-19): Batch & serial number tracking (tally 2.png, Inventory & Warehousing).
--   np_item.tracking: None | Batch (lot number, optional manufacture/expiry date) | Serial (one number per unit).
--   np_lot: one row per batch or serial number of an item. np_stock_move_lot: how much of each stock move belongs to
--   which lot (signed like the move), so a lot's balance in a warehouse = SUM(qty) of its rows joined to the moves.
--   Goods in record the batch/serials entered; goods out take the lots chosen, or earliest expiry first; transfers move
--   the same lots; reversals and returns put back exactly the lots that moved.

ALTER TABLE np_item
  ADD COLUMN tracking ENUM('None','Batch','Serial') NOT NULL DEFAULT 'None' AFTER reorder_level,
  ADD COLUMN track_expiry TINYINT(1) NOT NULL DEFAULT 0 AFTER tracking,
  ADD COLUMN expiry_warn_days SMALLINT UNSIGNED NOT NULL DEFAULT 30 AFTER track_expiry;

CREATE TABLE IF NOT EXISTS np_lot (
  lot_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id   INT UNSIGNED NOT NULL,
  item_id      INT UNSIGNED NOT NULL,
  lot_no       VARCHAR(80) NOT NULL,
  mfg_date     DATE NULL,
  expiry_date  DATE NULL,
  created_by   VARCHAR(15) NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (lot_id),
  UNIQUE KEY uq_np_lot (item_id, lot_no),
  KEY ix_np_lot_expiry (company_id, expiry_date),
  CONSTRAINT fk_np_lot_company FOREIGN KEY (company_id) REFERENCES np_company (company_id),
  CONSTRAINT fk_np_lot_item FOREIGN KEY (item_id) REFERENCES np_item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS np_stock_move_lot (
  id       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  move_id  BIGINT UNSIGNED NOT NULL,
  lot_id   INT UNSIGNED NOT NULL,
  qty      DECIMAL(14,3) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_np_ml_move (move_id),
  KEY ix_np_ml_lot (lot_id),
  CONSTRAINT fk_np_ml_move FOREIGN KEY (move_id) REFERENCES np_stock_move (move_id),
  CONSTRAINT fk_np_ml_lot FOREIGN KEY (lot_id) REFERENCES np_lot (lot_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A stock count can say which batch was found or is missing (applied when the adjustment is approved).
ALTER TABLE np_stock_adjustment_line ADD COLUMN lot_spec TEXT NULL AFTER counted_qty;

-- Menu: Batches & Serials in Inventory & Warehousing.
INSERT INTO permission (category, link, path, fonts, permission_key, description, sort_order, is_active) VALUES
 ('Inventory & Warehousing','Batches & Serials','inventory/lots.php','solar:barcode-linear','inventory.lots.view','Batch and serial numbers in stock, expiry dates and the history of each number.',35,1)
ON DUPLICATE KEY UPDATE link = VALUES(link), path = VALUES(path), category = VALUES(category), sort_order = VALUES(sort_order), is_active = 1;
INSERT IGNORE INTO roleperm (roleID, permID) SELECT 1, permID FROM permission WHERE permission_key = 'inventory.lots.view';

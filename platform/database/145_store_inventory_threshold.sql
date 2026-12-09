-- 145 store inventory low-stock threshold (additive only)
ALTER TABLE sc_store_setting
  ADD COLUMN low_stock_threshold SMALLINT UNSIGNED NOT NULL DEFAULT 10 AFTER vacation_until;

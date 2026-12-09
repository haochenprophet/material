-- 146 store service contact/hours (additive only)
ALTER TABLE sc_store_setting
  ADD COLUMN service_hours VARCHAR(120) NOT NULL DEFAULT '' AFTER low_stock_threshold,
  ADD COLUMN service_phone VARCHAR(32) NOT NULL DEFAULT '' AFTER service_hours;

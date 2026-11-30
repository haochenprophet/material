-- 119 demand line standardization: brand/package/params
-- Additive only. No DELETE / TRUNCATE / DROP.

ALTER TABLE sc_rfq_line ADD COLUMN brand VARCHAR(80) NOT NULL DEFAULT '' AFTER material_name;
ALTER TABLE sc_rfq_line ADD COLUMN package_type VARCHAR(64) NOT NULL DEFAULT '' AFTER brand;
ALTER TABLE sc_rfq_line ADD COLUMN params_text VARCHAR(500) NOT NULL DEFAULT '' AFTER package_type;

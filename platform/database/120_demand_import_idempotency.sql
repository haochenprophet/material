-- 120 demand import idempotency
-- Additive only. No DELETE / TRUNCATE / DROP.

ALTER TABLE sc_demand_import_batch ADD COLUMN source_hash VARCHAR(64) NOT NULL DEFAULT '' AFTER filename;
CREATE INDEX idx_sc_demand_import_batch_hash ON sc_demand_import_batch (owner_id, source_hash);

-- 125 demand import job progress
-- Additive only. No DELETE / TRUNCATE / DROP.

ALTER TABLE sc_demand_import_job ADD COLUMN progress INT NOT NULL DEFAULT 0 AFTER attempts;

ALTER TABLE sc_demand_import_job ADD COLUMN progress_total INT NOT NULL DEFAULT 0 AFTER progress;

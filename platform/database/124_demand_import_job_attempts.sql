-- 124 demand import job attempts
-- Additive only. No DELETE / TRUNCATE / DROP.

ALTER TABLE sc_demand_import_job ADD COLUMN attempts INT NOT NULL DEFAULT 0 AFTER status;

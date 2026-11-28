-- 097 quality inspection AQL persistence (additive only)
ALTER TABLE sc_inspection
  ADD COLUMN sample_size INT NULL AFTER quantity,
  ADD COLUMN defect_qty INT NULL AFTER sample_size,
  ADD COLUMN aql DECIMAL(6,3) NULL AFTER defect_qty,
  ADD COLUMN inspection_level VARCHAR(8) NULL AFTER aql,
  ADD COLUMN disposition VARCHAR(24) NULL AFTER result;

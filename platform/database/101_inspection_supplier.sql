-- 101 inspection supplier link (additive)
ALTER TABLE sc_inspection
  ADD COLUMN supplier_id BIGINT NULL AFTER project_id,
  ADD KEY idx_inspection_supplier (supplier_id);

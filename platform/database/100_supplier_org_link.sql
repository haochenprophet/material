-- 100 supplier org/store link (additive)
ALTER TABLE sc_supplier
  ADD COLUMN org_id BIGINT NULL AFTER credit_days,
  ADD COLUMN store_id BIGINT NULL AFTER org_id,
  ADD KEY idx_supplier_org (org_id),
  ADD KEY idx_supplier_store (store_id);

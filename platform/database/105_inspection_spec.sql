-- 105 inspection spec verification persistence (additive)
ALTER TABLE sc_inspection
  ADD COLUMN spec_verified_status VARCHAR(16) NULL AFTER disposition,
  ADD COLUMN spec_file_key VARCHAR(64) NULL AFTER spec_verified_status,
  ADD COLUMN spec_revision INT NULL AFTER spec_file_key,
  ADD COLUMN spec_verified_by BIGINT UNSIGNED NULL AFTER spec_revision,
  ADD COLUMN spec_verified_at DATETIME(3) NULL AFTER spec_verified_by;

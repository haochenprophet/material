-- 152 widen after-sales reason for rich text (widening + generated plain only)
ALTER TABLE sc_after_sales_case MODIFY reason MEDIUMTEXT NOT NULL;
ALTER TABLE sc_after_sales_case ADD COLUMN reason_plain TEXT GENERATED ALWAYS AS (TRIM(REGEXP_REPLACE(COALESCE(reason,''), '<[^>]+>', ' '))) STORED;
ALTER TABLE sc_after_sales_case ADD KEY idx_after_sales_reason_plain (reason_plain(191));

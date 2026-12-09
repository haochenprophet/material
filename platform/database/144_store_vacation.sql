-- 144 store vacation mode (additive only; no destructive statements)
ALTER TABLE sc_store_setting
  ADD COLUMN vacation_mode TINYINT(1) NOT NULL DEFAULT 0 AFTER response_hours,
  ADD COLUMN vacation_note VARCHAR(200) NOT NULL DEFAULT '' AFTER vacation_mode,
  ADD COLUMN vacation_until DATE NULL AFTER vacation_note;

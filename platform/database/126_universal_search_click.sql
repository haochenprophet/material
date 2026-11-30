-- 126 universal search clicks
-- Additive only. No DELETE / TRUNCATE / DROP.

ALTER TABLE sc_universal_search_event ADD COLUMN event_type VARCHAR(16) NOT NULL DEFAULT 'search' AFTER scope;

ALTER TABLE sc_universal_search_event ADD COLUMN result_id VARCHAR(80) NOT NULL DEFAULT '' AFTER event_type;

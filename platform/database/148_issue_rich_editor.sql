-- 148 rich editor resources on issue media (additive only)
ALTER TABLE sc_issue_media ADD COLUMN scope VARCHAR(24) NOT NULL DEFAULT 'description' AFTER issue_id;
ALTER TABLE sc_issue_media ADD COLUMN field_key VARCHAR(64) NULL AFTER scope;
ALTER TABLE sc_issue_media ADD COLUMN note_id BIGINT UNSIGNED NULL AFTER field_key;
ALTER TABLE sc_issue_media ADD INDEX idx_issue_media_scope (issue_id, scope, field_key, id);

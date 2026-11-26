-- 060 comment idempotency token (double-submit safe)
ALTER TABLE sc_comment
  ADD COLUMN client_token VARCHAR(64) NULL AFTER media_json,
  ADD UNIQUE KEY uk_comment_client (entity_type, entity_id, user_id, client_token);

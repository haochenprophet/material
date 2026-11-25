-- 042 message management: status, recall/soft-delete, member preferences, receipts
ALTER TABLE sc_message
  ADD COLUMN status ENUM('sent','delivered','read','recalled','deleted') NOT NULL DEFAULT 'sent',
  ADD COLUMN recalled_at DATETIME(3) NULL,
  ADD COLUMN deleted_at DATETIME(3) NULL,
  ADD COLUMN edited_at DATETIME(3) NULL,
  ADD KEY idx_message_status (conversation_id, status, id);

ALTER TABLE sc_conversation_member
  ADD COLUMN muted TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN pinned TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN archived TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN left_at DATETIME(3) NULL;

CREATE TABLE IF NOT EXISTS sc_message_receipt (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  message_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('delivered','read') NOT NULL DEFAULT 'delivered',
  delivered_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  read_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_message_receipt (message_id, user_id),
  KEY idx_receipt_user (user_id, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='per-user message delivery/read receipt';

-- 072 purchase requirement (M05 F01)
-- Additive only: 采购需求单头 + 需求事件。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。

CREATE TABLE IF NOT EXISTS sc_purchase_requirement (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  req_no VARCHAR(40) NOT NULL COMMENT '需求编号，创建幂等键',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  title VARCHAR(160) NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT '',
  qty DECIMAL(18,4) NOT NULL DEFAULT 0,
  unit VARCHAR(16) NOT NULL DEFAULT '件',
  target_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  priority VARCHAR(12) NOT NULL DEFAULT 'normal',
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  deadline DATE NULL,
  need_date DATE NULL,
  owner VARCHAR(80) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  submitted_at DATETIME(3) NULL,
  decided_at DATETIME(3) NULL,
  closed_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_purchase_requirement_req_no (req_no),
  UNIQUE KEY uk_sc_purchase_requirement_dedupe (dedupe_key),
  KEY idx_sc_purchase_requirement_cursor (id),
  KEY idx_sc_purchase_requirement_buyer_status (buyer_id, status, id),
  KEY idx_sc_purchase_requirement_status_deadline (status, deadline)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='purchase requirement header for M05 F01';

CREATE TABLE IF NOT EXISTS sc_purchase_requirement_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  req_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  from_status VARCHAR(20) NOT NULL DEFAULT '',
  to_status VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NOT NULL COMMENT '事件幂等键',
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_purchase_requirement_event (dedupe_key),
  KEY idx_sc_purchase_requirement_event_cursor (req_no, id),
  KEY idx_sc_purchase_requirement_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='purchase requirement state transitions for M05 F01';

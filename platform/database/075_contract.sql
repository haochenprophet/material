-- 075 contract lifecycle (M05 合同)
-- Additive only: 合同单头 + 合同事件。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_trade_contract 前缀，避免与历史 contract/sc_contract 表冲突。

CREATE TABLE IF NOT EXISTS sc_trade_contract (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_no VARCHAR(40) NOT NULL COMMENT '合同编号，创建幂等键',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  seller_code VARCHAR(40) NOT NULL DEFAULT '',
  seller_name VARCHAR(120) NOT NULL DEFAULT '',
  title VARCHAR(160) NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  source_type VARCHAR(20) NOT NULL DEFAULT 'manual' COMMENT 'rfq/requirement/order/manual',
  source_no VARCHAR(40) NOT NULL DEFAULT '',
  sign_mode VARCHAR(12) NOT NULL DEFAULT 'online' COMMENT 'online/seal',
  start_date DATE NULL,
  end_date DATE NULL,
  owner VARCHAR(80) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  signed_at DATETIME(3) NULL,
  terminated_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_contract_no (contract_no),
  UNIQUE KEY uk_sc_trade_contract_dedupe (dedupe_key),
  KEY idx_sc_trade_contract_cursor (id),
  KEY idx_sc_trade_contract_buyer_status (buyer_id, status, id),
  KEY idx_sc_trade_contract_status_end (status, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade contract header for M05';

CREATE TABLE IF NOT EXISTS sc_trade_contract_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  from_status VARCHAR(20) NOT NULL DEFAULT '',
  to_status VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NOT NULL COMMENT '事件幂等键',
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_contract_event (dedupe_key),
  KEY idx_sc_trade_contract_event_cursor (contract_no, id),
  KEY idx_sc_trade_contract_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade contract state transitions for M05';

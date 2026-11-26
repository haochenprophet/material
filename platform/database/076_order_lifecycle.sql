-- 076 order lifecycle (M05 订单)
-- Additive only: 订单单头 + 订单事件。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_trade_order 前缀，避免与历史 orders/sales_order/stg_order 表冲突。

CREATE TABLE IF NOT EXISTS sc_trade_order (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_no VARCHAR(40) NOT NULL COMMENT '订单编号，创建幂等键',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  seller_code VARCHAR(40) NOT NULL DEFAULT '',
  seller_name VARCHAR(120) NOT NULL DEFAULT '',
  contract_no VARCHAR(40) NOT NULL DEFAULT '',
  title VARCHAR(160) NOT NULL,
  qty DECIMAL(18,4) NOT NULL DEFAULT 0,
  unit VARCHAR(16) NOT NULL DEFAULT '件',
  unit_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status VARCHAR(20) NOT NULL DEFAULT 'pending_confirm',
  source_type VARCHAR(20) NOT NULL DEFAULT 'manual' COMMENT 'contract/rfq/manual',
  source_no VARCHAR(40) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  confirmed_at DATETIME(3) NULL,
  paid_at DATETIME(3) NULL,
  shipped_at DATETIME(3) NULL,
  completed_at DATETIME(3) NULL,
  cancelled_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_order_no (order_no),
  UNIQUE KEY uk_sc_trade_order_dedupe (dedupe_key),
  KEY idx_sc_trade_order_cursor (id),
  KEY idx_sc_trade_order_buyer_status (buyer_id, status, id),
  KEY idx_sc_trade_order_contract (contract_no),
  KEY idx_sc_trade_order_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade order header for M05';

CREATE TABLE IF NOT EXISTS sc_trade_order_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  from_status VARCHAR(20) NOT NULL DEFAULT '',
  to_status VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NOT NULL COMMENT '事件幂等键',
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_order_event (dedupe_key),
  KEY idx_sc_trade_order_event_cursor (order_no, id),
  KEY idx_sc_trade_order_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade order state transitions for M05';

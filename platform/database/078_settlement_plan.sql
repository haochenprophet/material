-- 078 settlement plan (M05 结算分账)
-- Additive only: 结算计划单头 + 结算事件。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_trade_settlement 前缀，避免与历史 settlement/settlement_line 表冲突。

CREATE TABLE IF NOT EXISTS sc_trade_settlement (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_no VARCHAR(40) NOT NULL COMMENT '结算计划编号，创建幂等键',
  order_no VARCHAR(40) NOT NULL DEFAULT '' COMMENT '关联订单编号',
  seller_code VARCHAR(40) NOT NULL DEFAULT '',
  seller_name VARCHAR(120) NOT NULL DEFAULT '',
  gross_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  commission_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  qc_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  logistics_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  refund_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  seller_net DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status VARCHAR(20) NOT NULL DEFAULT 'draft',
  cycle VARCHAR(12) NOT NULL DEFAULT 'T+1' COMMENT 'T+1/T+7/T+30',
  dedupe_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  submitted_at DATETIME(3) NULL,
  approved_at DATETIME(3) NULL,
  released_at DATETIME(3) NULL,
  cancelled_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_settlement_no (plan_no),
  UNIQUE KEY uk_sc_trade_settlement_dedupe (dedupe_key),
  KEY idx_sc_trade_settlement_cursor (id),
  KEY idx_sc_trade_settlement_seller_status (seller_code, status, id),
  KEY idx_sc_trade_settlement_order (order_no),
  KEY idx_sc_trade_settlement_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade settlement plan for M05';

CREATE TABLE IF NOT EXISTS sc_trade_settlement_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  from_status VARCHAR(20) NOT NULL DEFAULT '',
  to_status VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NOT NULL COMMENT '事件幂等键',
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_settlement_event (dedupe_key),
  KEY idx_sc_trade_settlement_event_cursor (plan_no, id),
  KEY idx_sc_trade_settlement_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade settlement state transitions for M05';

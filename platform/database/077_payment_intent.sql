-- 077 payment intent (M05 支付)
-- Additive only: 支付意图单头 + 支付事件。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_trade_payment 前缀，避免与历史 payment/sandbox_payment 表冲突。

CREATE TABLE IF NOT EXISTS sc_trade_payment (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_no VARCHAR(40) NOT NULL COMMENT '支付单号，创建幂等键',
  order_no VARCHAR(40) NOT NULL DEFAULT '' COMMENT '关联订单编号',
  buyer_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  channel VARCHAR(20) NOT NULL DEFAULT 'sandbox' COMMENT 'sandbox/wechat/alipay',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status VARCHAR(20) NOT NULL DEFAULT 'created',
  idempotency_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  external_ref VARCHAR(80) NOT NULL DEFAULT '' COMMENT '渠道流水号',
  failure_reason VARCHAR(255) NOT NULL DEFAULT '',
  refunded_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  note VARCHAR(500) NOT NULL DEFAULT '',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  authorized_at DATETIME(3) NULL,
  captured_at DATETIME(3) NULL,
  failed_at DATETIME(3) NULL,
  refunded_at DATETIME(3) NULL,
  cancelled_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_payment_no (payment_no),
  UNIQUE KEY uk_sc_trade_payment_idem (idempotency_key),
  KEY idx_sc_trade_payment_cursor (id),
  KEY idx_sc_trade_payment_buyer_status (buyer_id, status, id),
  KEY idx_sc_trade_payment_order (order_no),
  KEY idx_sc_trade_payment_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade payment intent for M05';

CREATE TABLE IF NOT EXISTS sc_trade_payment_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  from_status VARCHAR(20) NOT NULL DEFAULT '',
  to_status VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NOT NULL COMMENT '事件幂等键',
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_payment_event (dedupe_key),
  KEY idx_sc_trade_payment_event_cursor (payment_no, id),
  KEY idx_sc_trade_payment_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade payment state transitions for M05';

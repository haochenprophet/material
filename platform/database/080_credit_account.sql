-- 080 credit account (M05 信用与账期)
-- Additive only: 信用账户单头 + 信用事件流水。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_trade_credit_account 前缀，避免与历史 merchant_credit/credit_event 表冲突。

CREATE TABLE IF NOT EXISTS sc_trade_credit_account (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_no VARCHAR(40) NOT NULL COMMENT '信用账户编号，创建幂等键',
  buyer_id INT NOT NULL DEFAULT 0,
  buyer_name VARCHAR(120) NOT NULL DEFAULT '',
  org_name VARCHAR(160) NOT NULL DEFAULT '' COMMENT '企业名称',
  credit_limit DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT '授信额度',
  used_amount DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT '已用额度',
  due_days INT NOT NULL DEFAULT 30 COMMENT '账期天数 0-365',
  status VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active/overdue/frozen/closed',
  risk_level VARCHAR(12) NOT NULL DEFAULT 'low' COMMENT 'low/medium/high',
  score INT NOT NULL DEFAULT 600 COMMENT '信用分 300-950',
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  dedupe_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  opened_at DATETIME(3) NULL,
  frozen_at DATETIME(3) NULL,
  overdue_at DATETIME(3) NULL,
  closed_at DATETIME(3) NULL,
  last_repay_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_credit_account_no (account_no),
  UNIQUE KEY uk_sc_trade_credit_account_dedupe (dedupe_key),
  KEY idx_sc_trade_credit_account_cursor (id),
  KEY idx_sc_trade_credit_account_status_created (status, created_at),
  KEY idx_sc_trade_credit_account_buyer (buyer_id, status),
  KEY idx_sc_trade_credit_account_risk (risk_level, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade credit account for M05';

CREATE TABLE IF NOT EXISTS sc_trade_credit_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  from_status VARCHAR(20) NOT NULL DEFAULT '',
  to_status VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NOT NULL COMMENT '事件幂等键',
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_credit_event (dedupe_key),
  KEY idx_sc_trade_credit_event_cursor (account_no, id),
  KEY idx_sc_trade_credit_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade credit account events for M05';

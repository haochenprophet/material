-- 081 trade risk (M05/M06 交易风控)
-- Additive only: 交易风控事件 + 风控规则。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_trade_risk_ 前缀，避免与历史 risk/supplier_risk 资产冲突。

CREATE TABLE IF NOT EXISTS sc_trade_risk_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_no VARCHAR(40) NOT NULL COMMENT '风控事件编号，创建幂等键',
  order_no VARCHAR(40) NOT NULL DEFAULT '',
  buyer_id INT NOT NULL DEFAULT 0,
  buyer_name VARCHAR(120) NOT NULL DEFAULT '',
  channel VARCHAR(20) NOT NULL DEFAULT 'web' COMMENT 'web/app/api/offline',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  score INT NOT NULL DEFAULT 0 COMMENT '风险分 0-100',
  risk_level VARCHAR(12) NOT NULL DEFAULT 'low' COMMENT 'low/medium/high',
  decision VARCHAR(16) NOT NULL DEFAULT 'allow' COMMENT 'allow/review/block',
  status VARCHAR(20) NOT NULL DEFAULT 'open' COMMENT 'open/reviewing/released/blocked/closed',
  rule_hits VARCHAR(255) NOT NULL DEFAULT '' COMMENT '命中的规则键，逗号分隔',
  reason VARCHAR(255) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  reviewed_at DATETIME(3) NULL,
  released_at DATETIME(3) NULL,
  blocked_at DATETIME(3) NULL,
  closed_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_risk_event_no (event_no),
  UNIQUE KEY uk_sc_trade_risk_event_dedupe (dedupe_key),
  KEY idx_sc_trade_risk_event_cursor (id),
  KEY idx_sc_trade_risk_event_status_created (status, created_at),
  KEY idx_sc_trade_risk_event_decision (decision, id),
  KEY idx_sc_trade_risk_event_order (order_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade risk evaluation event for M05/M06';

CREATE TABLE IF NOT EXISTS sc_trade_risk_rule (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rule_key VARCHAR(40) NOT NULL COMMENT '规则键，唯一',
  name VARCHAR(120) NOT NULL DEFAULT '',
  threshold DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT '阈值（金额/次数）',
  weight INT NOT NULL DEFAULT 10 COMMENT '风险权重 1-100',
  status VARCHAR(16) NOT NULL DEFAULT 'active' COMMENT 'active/disabled',
  description VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_trade_risk_rule_key (rule_key),
  KEY idx_sc_trade_risk_rule_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='trade risk rules for M05/M06';

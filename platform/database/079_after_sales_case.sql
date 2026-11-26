-- 079 after-sales case (M05 售后)
-- Additive only: 售后工单单头 + 售后事件。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_after_sales_case 前缀，避免与历史 sc_service_ticket 表冲突。

CREATE TABLE IF NOT EXISTS sc_after_sales_case (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  case_no VARCHAR(40) NOT NULL COMMENT '售后工单编号，创建幂等键',
  order_no VARCHAR(40) NOT NULL DEFAULT '' COMMENT '关联订单编号',
  buyer_id INT NOT NULL DEFAULT 0,
  seller_code VARCHAR(40) NOT NULL DEFAULT '',
  seller_name VARCHAR(120) NOT NULL DEFAULT '',
  type VARCHAR(16) NOT NULL DEFAULT 'refund' COMMENT 'return/refund/exchange/repair',
  reason_code VARCHAR(32) NOT NULL DEFAULT 'other',
  reason VARCHAR(255) NOT NULL DEFAULT '' COMMENT '问题描述',
  status VARCHAR(20) NOT NULL DEFAULT 'pending',
  priority VARCHAR(12) NOT NULL DEFAULT 'normal' COMMENT 'normal/high/urgent',
  qty DECIMAL(18,4) NOT NULL DEFAULT 1,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT '申请金额',
  refund_amount DECIMAL(18,2) NOT NULL DEFAULT 0 COMMENT '已退金额',
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  dedupe_key VARCHAR(80) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  reviewed_at DATETIME(3) NULL,
  approved_at DATETIME(3) NULL,
  rejected_at DATETIME(3) NULL,
  refunded_at DATETIME(3) NULL,
  closed_at DATETIME(3) NULL,
  cancelled_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_after_sales_case_no (case_no),
  UNIQUE KEY uk_sc_after_sales_case_dedupe (dedupe_key),
  KEY idx_sc_after_sales_case_cursor (id),
  KEY idx_sc_after_sales_case_order (order_no),
  KEY idx_sc_after_sales_case_status_created (status, created_at),
  KEY idx_sc_after_sales_case_seller_status (seller_code, status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='after-sales case for M05';

CREATE TABLE IF NOT EXISTS sc_after_sales_case_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  case_no VARCHAR(40) NOT NULL,
  event_type VARCHAR(32) NOT NULL,
  from_status VARCHAR(20) NOT NULL DEFAULT '',
  to_status VARCHAR(20) NOT NULL DEFAULT '',
  message VARCHAR(255) NOT NULL DEFAULT '',
  actor VARCHAR(80) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NOT NULL COMMENT '事件幂等键',
  occurred_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_after_sales_case_event (dedupe_key),
  KEY idx_sc_after_sales_case_event_cursor (case_no, id),
  KEY idx_sc_after_sales_case_event_type (event_type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='after-sales case state transitions for M05';

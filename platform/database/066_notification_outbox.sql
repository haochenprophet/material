-- 066 notification outbox: 邀请/认证结果通知队列（模板落库、重试、去重）
-- Additive only. 只追加状态与重试次数；不删除行。

CREATE TABLE IF NOT EXISTS sc_notification_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  channel ENUM('email','sms','inapp') NOT NULL,
  template VARCHAR(64) NOT NULL,
  recipient VARCHAR(200) NOT NULL COMMENT '邮箱/手机号（短信/邮件）或 user_id（站内）',
  subject VARCHAR(200) NULL,
  body TEXT NOT NULL,
  payload_json JSON NULL,
  dedupe_key CHAR(64) NOT NULL COMMENT '模板+接收方+业务键，防重复发送',
  status ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(500) NULL,
  next_attempt_at DATETIME(3) NULL,
  sent_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_notification_dedupe (dedupe_key),
  KEY idx_sc_notification_status (status, next_attempt_at, id),
  KEY idx_sc_notification_template (template, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='notification outbox for invitations/KYC results';

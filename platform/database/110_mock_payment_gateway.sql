-- 110 mock payment gateway
-- Additive only. No DELETE / TRUNCATE / DROP.

CREATE TABLE IF NOT EXISTS sc_payment_gateway_order (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(20) NOT NULL COMMENT 'alipay/wechat/unionpay',
  out_trade_no VARCHAR(48) NOT NULL,
  payment_no VARCHAR(40) NOT NULL DEFAULT '',
  bill_no VARCHAR(40) NOT NULL DEFAULT '',
  rfq_no VARCHAR(40) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'CNY',
  status VARCHAR(16) NOT NULL DEFAULT 'created' COMMENT 'created/paid/failed/refunded',
  trade_no VARCHAR(64) NOT NULL DEFAULT '',
  pay_url VARCHAR(500) NOT NULL DEFAULT '',
  raw_request TEXT NOT NULL,
  raw_response TEXT NOT NULL,
  paid_at DATETIME(3) NULL DEFAULT NULL,
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_payment_gateway_out_trade (out_trade_no),
  KEY idx_sc_payment_gateway_provider (provider, status, id),
  KEY idx_sc_payment_gateway_bill (bill_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='mock payment gateway orders';

CREATE TABLE IF NOT EXISTS sc_payment_gateway_notify (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(20) NOT NULL,
  out_trade_no VARCHAR(48) NOT NULL,
  headers_json TEXT NOT NULL,
  payload_json TEXT NOT NULL,
  signature_valid TINYINT NOT NULL DEFAULT 0,
  processed TINYINT NOT NULL DEFAULT 0,
  message VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_sc_payment_gateway_notify_trade (out_trade_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='mock payment gateway notifications';

CREATE TABLE IF NOT EXISTS sc_payment_gateway_refund (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider VARCHAR(20) NOT NULL,
  out_trade_no VARCHAR(48) NOT NULL,
  refund_no VARCHAR(48) NOT NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  status VARCHAR(16) NOT NULL DEFAULT 'success',
  trade_no VARCHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_payment_gateway_refund_no (refund_no),
  KEY idx_sc_payment_gateway_refund_trade (out_trade_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='mock payment gateway refunds';

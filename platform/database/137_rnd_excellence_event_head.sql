-- 137: R&D excellence hash-chain head (additive only).
-- 单行链头表：event() 在事务内锁该行、写事件后推进 last_hash；
-- 解决“尾行 FOR UPDATE 在空表/并发下无法串行化”的链分叉风险。
CREATE TABLE IF NOT EXISTS sc_rnd_excellence_event_head (
  chain_name VARCHAR(32) NOT NULL,
  last_hash CHAR(64) NOT NULL DEFAULT '',
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (chain_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D excellence audit chain head';

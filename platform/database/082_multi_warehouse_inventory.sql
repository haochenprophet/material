-- 082 multi-warehouse inventory (M06 多仓库存)
-- Additive only: 多仓库存余额 + 库存流水。No DELETE / TRUNCATE / DROP statements.
-- Re-runnable (CREATE TABLE IF NOT EXISTS). 不建 ON DELETE CASCADE 外键，避免隐式删除。
-- 表名使用 sc_multi_warehouse_ 前缀，避免与历史 stock_balance/stock_txn/sc_inventory_* 冲突。

CREATE TABLE IF NOT EXISTS sc_multi_warehouse_balance (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  warehouse_code VARCHAR(40) NOT NULL,
  warehouse_name VARCHAR(120) NOT NULL DEFAULT '',
  sku VARCHAR(64) NOT NULL COMMENT '物料编码/SKU',
  on_hand DECIMAL(18,4) NOT NULL DEFAULT 0 COMMENT '在库数量',
  reserved DECIMAL(18,4) NOT NULL DEFAULT 0 COMMENT '已预留数量',
  safety_stock DECIMAL(18,4) NOT NULL DEFAULT 0 COMMENT '安全库存',
  version INT NOT NULL DEFAULT 1 COMMENT '乐观锁版本',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_multi_warehouse_balance (warehouse_code, sku),
  KEY idx_sc_multi_warehouse_balance_cursor (id),
  KEY idx_sc_multi_warehouse_balance_sku (sku, id),
  KEY idx_sc_multi_warehouse_balance_warehouse (warehouse_code, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='multi-warehouse inventory balance for M06';

CREATE TABLE IF NOT EXISTS sc_multi_warehouse_txn (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  txn_no VARCHAR(40) NOT NULL COMMENT '库存流水号，幂等键',
  warehouse_code VARCHAR(40) NOT NULL,
  sku VARCHAR(64) NOT NULL,
  type VARCHAR(16) NOT NULL COMMENT 'in/out/reserve/release/transfer',
  qty DECIMAL(18,4) NOT NULL DEFAULT 0,
  note VARCHAR(255) NOT NULL DEFAULT '',
  dedupe_key VARCHAR(120) NULL DEFAULT NULL COMMENT '客户端幂等键，唯一',
  created_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_multi_warehouse_txn_no (txn_no),
  UNIQUE KEY uk_sc_multi_warehouse_txn_dedupe (dedupe_key),
  KEY idx_sc_multi_warehouse_txn_cursor (id),
  KEY idx_sc_multi_warehouse_txn_balance (warehouse_code, sku, id),
  KEY idx_sc_multi_warehouse_txn_type (type, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='multi-warehouse inventory transactions for M06';

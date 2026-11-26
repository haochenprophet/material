-- 055 database capability optimization tasks and read models
CREATE TABLE IF NOT EXISTS sc_db_optimization_task (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_no VARCHAR(24) NOT NULL,
  database_name VARCHAR(64) NOT NULL,
  table_name VARCHAR(64) NOT NULL,
  capability VARCHAR(40) NOT NULL,
  surface VARCHAR(40) NOT NULL,
  priority ENUM('P0','P1','P2') NOT NULL DEFAULT 'P1',
  status ENUM('pending','running','done','issue','skipped','error') NOT NULL DEFAULT 'pending',
  finding_json JSON NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_db_task_no (task_no),
  KEY idx_db_task_status (status, priority, id),
  KEY idx_db_task_scope (database_name, table_name, capability)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='database capability optimization ledger';

CREATE TABLE IF NOT EXISTS sc_db_optimization_run (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_no VARCHAR(32) NOT NULL,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  checked INT UNSIGNED NOT NULL DEFAULT 0,
  issues INT UNSIGNED NOT NULL DEFAULT 0,
  skipped INT UNSIGNED NOT NULL DEFAULT 0,
  errors INT UNSIGNED NOT NULL DEFAULT 0,
  started_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  finished_at DATETIME(3) NULL,
  meta_json JSON NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_db_run_no (run_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='database capability run';

ALTER TABLE payment ADD INDEX idx_payment_status_created (status, created_at);
ALTER TABLE refund ADD INDEX idx_refund_status_created (status, created_at);
ALTER TABLE payout ADD INDEX idx_payout_status_created (status, created_at);
ALTER TABLE payment_callback ADD INDEX idx_callback_process (process_status, received_at);
ALTER TABLE reconciliation_item ADD INDEX idx_recon_status_date (status, biz_date);

CREATE OR REPLACE VIEW v_order_lifecycle AS
SELECT o.id, o.order_no, o.buyer_org_id, o.seller_org_id, o.status AS order_status,
       o.total, o.paid_amount, o.refund_amount,
       p.payment_no, p.status AS payment_status, p.refunded_amount,
       s.settlement_no, s.status AS settlement_status, s.net_amount
FROM sales_order o
LEFT JOIN payment p ON p.order_id = o.id
LEFT JOIN settlement s ON s.id = (SELECT sl.settlement_id FROM settlement_line sl WHERE sl.order_id = o.id LIMIT 1);

CREATE OR REPLACE VIEW v_inventory_reservation_summary AS
SELECT b.material_id, b.warehouse_id, b.lot_id, b.on_hand, b.reserved,
       (b.on_hand - b.reserved) AS available,
       COALESCE(SUM(CASE WHEN r.status='active' THEN r.qty ELSE 0 END),0) AS active_reserved
FROM stock_balance b
LEFT JOIN stock_reservation r ON r.material_id=b.material_id AND r.warehouse_id=b.warehouse_id AND r.lot_id=b.lot_id
GROUP BY b.material_id,b.warehouse_id,b.lot_id,b.on_hand,b.reserved;

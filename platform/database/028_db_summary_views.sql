-- 028 database optimization: summary table, views, scheduled refresh event
-- Additive only. Event scheduler must be ON. Apply once per database.

CREATE TABLE IF NOT EXISTS sc_inventory_summary (
  material_part VARCHAR(191) NOT NULL,
  warehouse VARCHAR(64) NOT NULL,
  quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
  reserved DECIMAL(18,4) NOT NULL DEFAULT 0,
  available DECIMAL(18,4) NOT NULL DEFAULT 0,
  stock_value DECIMAL(18,4) NOT NULL DEFAULT 0,
  refreshed_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (material_part, warehouse),
  KEY idx_sc_summary_available (available),
  KEY idx_sc_summary_refreshed (refreshed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='inventory KPI summary';

CREATE OR REPLACE VIEW v_sc_inventory_available AS
SELECT id, project_id, material_part, warehouse, lot_no, quantity, reserved,
       (quantity - reserved) AS available, unit_cost, status, created_at
FROM sc_inventory_lot
WHERE status = 'available';

CREATE OR REPLACE VIEW v_sc_open_shortages AS
SELECT s.id, s.project_id, p.code AS project_code, s.demand_id, s.material_part,
       s.gap_qty, s.status, s.source, s.created_at
FROM sc_shortage s
JOIN sc_project p ON p.id = s.project_id
WHERE s.status IN ('open', 'sourcing');

CREATE EVENT IF NOT EXISTS ev_sc_inventory_summary_refresh
ON SCHEDULE EVERY 5 MINUTE
COMMENT 'refresh inventory KPI summary'
DO
REPLACE INTO sc_inventory_summary (material_part, warehouse, quantity, reserved, available, stock_value, refreshed_at)
SELECT material_part, warehouse, SUM(quantity), SUM(reserved), SUM(quantity - reserved),
       SUM(quantity * unit_cost), NOW(3)
FROM sc_inventory_lot
WHERE status = 'available'
GROUP BY material_part, warehouse;

-- 027 database optimization: covering / hot-path indexes
-- Additive only. Target DB selected by caller. Apply once per database.

CREATE INDEX idx_sc_lot_available ON sc_inventory_lot (material_part, status, quantity, reserved, id);
CREATE INDEX idx_sc_txn_lot_time ON sc_inventory_txn (lot_id, txn_type, created_at);
CREATE INDEX idx_sc_event_timeline ON sc_project_event (project_id, event_at, id);
CREATE INDEX idx_sc_demand_material_status ON sc_demand (material_part, status, project_id);
CREATE INDEX idx_sc_shortage_open ON sc_shortage (status, project_id, gap_qty);
CREATE INDEX idx_sc_alloc_project_status ON sc_allocation (project_id, status, demand_id, lot_id);
CREATE INDEX idx_sc_quote_project_date ON sc_quote (project_id, status, created_at);

CREATE INDEX idx_order_buyer_user_status ON sales_order (buyer_user_id, status, created_at);
CREATE INDEX idx_payment_order_time ON payment (order_id, status, created_at);
CREATE INDEX idx_txn_lot_type_time ON stock_txn (lot_id, txn_type, occurred_at);
CREATE INDEX idx_material_lifecycle_category ON material (lifecycle_status, category_id);
CREATE INDEX idx_listing_category_status_time ON listing (category_id, status, published_at);

ANALYZE TABLE sc_inventory_lot, sc_inventory_txn, sc_project_event, sc_demand, sc_shortage, sc_allocation, sc_quote;
ANALYZE TABLE sales_order, payment, stock_txn, material, listing;

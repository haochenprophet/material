-- 031 second optimization batch: additional covering indexes
-- Additive only. Apply once per database.

CREATE INDEX idx_sc_lot_warehouse ON sc_inventory_lot (warehouse, status, material_part, quantity, reserved);
CREATE INDEX idx_sc_bom_line_cover ON sc_bom_line (bom_id, component_part, quantity_per);
CREATE INDEX idx_sc_quote_line_cover ON sc_quote_line (quote_id, material_part, unit_price);
CREATE INDEX idx_sc_supplier_score ON sc_supplier (status, rating, id);
CREATE INDEX idx_sc_customer_recent ON sc_customer (status, created_at, id);
CREATE INDEX idx_sc_opportunity_pipeline ON sc_opportunity (customer_id, status, amount);

ANALYZE TABLE sc_inventory_lot, sc_bom_line, sc_quote_line, sc_supplier, sc_customer, sc_opportunity;

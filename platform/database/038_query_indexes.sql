-- 038 query plan support: finance/settlement hot path indexes
CREATE INDEX idx_settlement_seller_period ON settlement (seller_org_id, status, period_start);
CREATE INDEX idx_payment_status_paid ON payment (status, paid_at);
CREATE INDEX idx_order_status_created ON sales_order (status, created_at);

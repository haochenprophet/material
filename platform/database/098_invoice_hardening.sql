-- 098 invoice hardening (additive only)
ALTER TABLE invoice
  ADD COLUMN direction VARCHAR(16) NULL AFTER type,
  ADD COLUMN kind VARCHAR(16) NULL AFTER direction,
  ADD COLUMN original_invoice_id BIGINT NULL AFTER kind,
  ADD COLUMN settlement_id BIGINT NULL AFTER order_id,
  ADD COLUMN currency VARCHAR(3) NOT NULL DEFAULT 'CNY' AFTER tax_amount,
  ADD COLUMN red_reason VARCHAR(255) NULL AFTER currency,
  ADD COLUMN red_amount DECIMAL(18,4) NULL AFTER red_reason;

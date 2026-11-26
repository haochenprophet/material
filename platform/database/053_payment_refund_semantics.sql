-- 053 payment amount immutability: refunds accumulate separately
ALTER TABLE payment
  ADD COLUMN refunded_amount DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER amount,
  ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 0 AFTER status;

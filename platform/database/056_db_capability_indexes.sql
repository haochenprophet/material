-- 056 database capability DDL batch: additive indexes only (no drops, no deletes)
-- Schema FK-preparation indexes
ALTER TABLE refund             ADD INDEX idx_schema_refund_settlement (settlement_id);
ALTER TABLE payout             ADD INDEX idx_schema_payout_operator (operator_id);
ALTER TABLE audit_log          ADD INDEX idx_schema_audit_org (org_id, created_at);
ALTER TABLE credit_event       ADD INDEX idx_schema_credit_subject (subject_id, created_at);
ALTER TABLE ad_event           ADD INDEX idx_schema_ad_event_listing (listing_id);
ALTER TABLE order_split        ADD INDEX idx_schema_order_split_store (store_id);
ALTER TABLE address            ADD INDEX idx_schema_address_user (user_id);
ALTER TABLE material_comment   ADD INDEX idx_schema_comment_user (user_id);
ALTER TABLE sc_file            ADD INDEX idx_schema_file_enterprise (enterprise_id);
ALTER TABLE sc_file_download   ADD INDEX idx_schema_file_download_user (user_id);
ALTER TABLE sc_followup_case   ADD INDEX idx_schema_followup_case_proj (project_id, supplier_id);
ALTER TABLE sc_service_ticket  ADD INDEX idx_schema_ticket_enterprise (enterprise_id);
ALTER TABLE sc_material_request ADD INDEX idx_schema_request_proj_material (project_id, material_id);
ALTER TABLE stock_reservation  ADD INDEX idx_schema_reservation_lot (lot_id);
ALTER TABLE listing_stock      ADD INDEX idx_schema_listing_stock_lot (lot_id);
ALTER TABLE stocktake_line     ADD INDEX idx_schema_stocktake_line_lot (lot_id);

-- Query/index findings: legacy catalog, listing, category, review
ALTER TABLE legacy_part
  ADD KEY idx_legacy_cat_part (category_key, subcategory_key, part_number),
  ADD KEY idx_legacy_cat_only (category_key, part_number),
  ADD FULLTEXT KEY ft_legacy_search (part_number, component_name, description, value) WITH PARSER ngram;
ALTER TABLE listing
  ADD KEY idx_listing_store_live (store_id, deleted_at, id),
  ADD KEY idx_listing_live (deleted_at, id),
  ADD KEY idx_listing_material_live (material_id, status, deleted_at, price, id);
ALTER TABLE listing_review
  ADD KEY idx_listing_review_latest (listing_id, id);
ALTER TABLE material
  ADD KEY idx_material_cat_live (category_key, deleted_at, subcategory_key, id);

-- Verified 0 duplicates before this migration
ALTER TABLE listing_media  ADD UNIQUE INDEX uk_listing_media_path (listing_id, path);
ALTER TABLE payment_split  ADD UNIQUE INDEX uk_payment_split_acct (payment_id, account_type, account_id);

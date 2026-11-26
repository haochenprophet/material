-- 067 store & product discovery directory (M04 F06)
-- Additive only: creates a denormalized store-product read model for cursor pagination.
-- No DELETE / TRUNCATE / DROP statements. Apply once per database (CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS sc_store_product_directory (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id BIGINT UNSIGNED NOT NULL,
  store_slug VARCHAR(120) NOT NULL,
  store_name VARCHAR(200) NOT NULL,
  part_no VARCHAR(120) NOT NULL,
  title VARCHAR(200) NOT NULL,
  category VARCHAR(120) NULL,
  brand VARCHAR(120) NULL,
  price DECIMAL(18,2) NOT NULL DEFAULT 0,
  quantity INT NOT NULL DEFAULT 0,
  grade VARCHAR(8) NOT NULL DEFAULT 'NA',
  status VARCHAR(16) NOT NULL DEFAULT 'listed',
  updated_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_store_product (store_id, part_no),
  KEY idx_sc_store_product_cursor (status, id),
  KEY idx_sc_store_product_store (store_slug, status, id),
  KEY idx_sc_store_product_category (category, status, id),
  KEY idx_sc_store_product_brand (brand, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='store-product discovery read model for M04 search';

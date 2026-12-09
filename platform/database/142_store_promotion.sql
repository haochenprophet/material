-- 142 store promotions (additive only)
CREATE TABLE IF NOT EXISTS sc_store_promotion (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  type ENUM('sample','bulk','quote','shipping') NOT NULL DEFAULT 'bulk',
  description VARCHAR(500) NOT NULL DEFAULT '',
  benefit VARCHAR(160) NOT NULL DEFAULT '',
  threshold_qty INT NOT NULL DEFAULT 0,
  start_at DATETIME NULL,
  end_at DATETIME NULL,
  status ENUM('active','paused','ended') NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_store_promotion_store (store_id, status, start_at, end_at),
  KEY idx_sc_store_promotion_cursor (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='store procurement promotions';

-- 141 store operations (additive only, no destructive statements)
-- Store profile operations, announcements, featured listings and staff.
CREATE TABLE IF NOT EXISTS sc_store_setting (
  store_id BIGINT UNSIGNED NOT NULL,
  banner VARCHAR(500) NOT NULL DEFAULT '',
  tagline VARCHAR(160) NOT NULL DEFAULT '',
  announcement VARCHAR(500) NOT NULL DEFAULT '',
  service_tags VARCHAR(500) NOT NULL DEFAULT '',
  shipping_policy VARCHAR(500) NOT NULL DEFAULT '',
  after_sales_policy VARCHAR(500) NOT NULL DEFAULT '',
  min_order_qty INT NOT NULL DEFAULT 1,
  response_hours SMALLINT NOT NULL DEFAULT 24,
  updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (store_id),
  KEY idx_sc_store_setting_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='store operations profile';

CREATE TABLE IF NOT EXISTS sc_store_announcement (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  body VARCHAR(1000) NOT NULL DEFAULT '',
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  published_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_store_announcement_store (store_id, status, published_at),
  KEY idx_sc_store_announcement_cursor (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='store announcements';

CREATE TABLE IF NOT EXISTS sc_store_featured (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id BIGINT UNSIGNED NOT NULL,
  listing_id BIGINT UNSIGNED NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_store_featured_listing (store_id, listing_id),
  KEY idx_sc_store_featured_sort (store_id, status, sort, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='store featured listings';

CREATE TABLE IF NOT EXISTS sc_store_staff (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  store_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role ENUM('owner','manager','operator','viewer') NOT NULL DEFAULT 'operator',
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_store_staff (store_id, user_id),
  KEY idx_sc_store_staff_user (user_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='store staff roles';

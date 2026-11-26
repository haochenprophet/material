-- 061 party scale: buyer/seller/merchant/enterprise roles, profiles, shard registry
-- Additive only. 目标：同一 sc_enterprise 主体挂多个商业角色，不拆 4 个库。
-- 删除策略：本文件只新增；角色/档案不提供级联删除，关闭走 status 状态机。

CREATE TABLE IF NOT EXISTS sc_party_role (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  role ENUM('enterprise','buyer','seller','merchant') NOT NULL,
  status ENUM('pending','active','suspended','closed') NOT NULL DEFAULT 'pending',
  activated_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_party_role (enterprise_id, role),
  KEY idx_sc_party_role_list (role, status, id),
  KEY idx_sc_party_role_enterprise (enterprise_id, status),
  CONSTRAINT fk_sc_party_role_enterprise FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='business role of enterprise (buyer/seller/merchant/enterprise)';

CREATE TABLE IF NOT EXISTS sc_party_role_event (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  role ENUM('enterprise','buyer','seller','merchant') NOT NULL,
  from_status VARCHAR(16) NULL,
  to_status VARCHAR(16) NOT NULL,
  actor_id BIGINT UNSIGNED NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_party_role_event_ent (enterprise_id, id),
  KEY idx_sc_party_role_event_role (role, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='role status transition audit';

CREATE TABLE IF NOT EXISTS sc_buyer_profile (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  procurement_categories VARCHAR(1000) NULL,
  monthly_budget_level ENUM('micro','small','medium','large','key') NOT NULL DEFAULT 'small',
  payment_terms_days SMALLINT NOT NULL DEFAULT 0,
  preferred_regions VARCHAR(500) NULL,
  procurement_note VARCHAR(1000) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_buyer_profile (enterprise_id),
  CONSTRAINT fk_sc_buyer_profile_ent FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='buyer-specific profile (10k-100k)';

CREATE TABLE IF NOT EXISTS sc_seller_profile (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  supply_categories VARCHAR(1000) NULL,
  capacity_note VARCHAR(1000) NULL,
  lead_time_days SMALLINT NOT NULL DEFAULT 0,
  delivery_regions VARCHAR(500) NULL,
  supply_note VARCHAR(1000) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_seller_profile (enterprise_id),
  CONSTRAINT fk_sc_seller_profile_ent FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='seller-specific profile';

CREATE TABLE IF NOT EXISTS sc_merchant_profile (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  store_name VARCHAR(200) NULL,
  store_slug VARCHAR(120) NULL,
  commission_plan VARCHAR(64) NOT NULL DEFAULT 'standard',
  settlement_cycle ENUM('weekly','biweekly','monthly') NOT NULL DEFAULT 'monthly',
  store_status ENUM('none','opening','open','paused') NOT NULL DEFAULT 'none',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_merchant_profile (enterprise_id),
  UNIQUE KEY uk_sc_merchant_slug (store_slug),
  CONSTRAINT fk_sc_merchant_profile_ent FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='merchant store profile';

CREATE TABLE IF NOT EXISTS sc_enterprise_profile (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  legal_name VARCHAR(200) NULL,
  registration_no VARCHAR(64) NULL,
  tax_no VARCHAR(64) NULL,
  capital DECIMAL(18,2) NOT NULL DEFAULT 0,
  founded_year SMALLINT NOT NULL DEFAULT 0,
  employee_count INT NOT NULL DEFAULT 0,
  qualification_note VARCHAR(1000) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_enterprise_profile (enterprise_id),
  UNIQUE KEY uk_sc_enterprise_reg_no (registration_no),
  CONSTRAINT fk_sc_enterprise_profile_ent FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='enterprise legal/qualification profile';

CREATE TABLE IF NOT EXISTS sc_shard_map (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  entity_type VARCHAR(32) NOT NULL,
  shard_no SMALLINT UNSIGNED NOT NULL,
  hash_min BIGINT UNSIGNED NOT NULL,
  hash_max BIGINT UNSIGNED NOT NULL,
  dsn_hint VARCHAR(200) NOT NULL,
  status ENUM('planned','online','draining','offline') NOT NULL DEFAULT 'planned',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_shard_map (entity_type, shard_no),
  KEY idx_sc_shard_map_status (entity_type, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='shard registry: entity type to physical shard';

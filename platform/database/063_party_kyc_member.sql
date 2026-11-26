-- 063 party KYC and access audit: enterprise实名认证 + 角色开通审计
-- Additive only. KYC 不等于删除/停用：状态机 none→submitted→verified|rejected。

CREATE TABLE IF NOT EXISTS sc_enterprise_kyc (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  status ENUM('none','submitted','verified','rejected') NOT NULL DEFAULT 'none',
  legal_name VARCHAR(200) NULL,
  registration_no VARCHAR(64) NULL,
  tax_no VARCHAR(64) NULL,
  docs_json JSON NULL,
  submitted_at DATETIME(3) NULL,
  reviewed_at DATETIME(3) NULL,
  reviewer_id BIGINT UNSIGNED NULL,
  reject_reason VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_enterprise_kyc (enterprise_id),
  KEY idx_sc_enterprise_kyc_status (status, id),
  KEY idx_sc_enterprise_kyc_reg (registration_no),
  CONSTRAINT fk_sc_enterprise_kyc_ent FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='enterprise KYC state and legal documents';

CREATE TABLE IF NOT EXISTS sc_party_access_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(64) NOT NULL,
  allowed TINYINT UNSIGNED NOT NULL DEFAULT 0,
  reason VARCHAR(255) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_sc_party_access_ent (enterprise_id, id),
  KEY idx_sc_party_access_user (user_id, id),
  KEY idx_sc_party_access_action (action, allowed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='role activation and profile access decisions (append-only)';

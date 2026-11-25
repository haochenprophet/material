-- 040 enterprise material workflow: requests, approvals, procurement
CREATE TABLE IF NOT EXISTS sc_material_request (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_no VARCHAR(40) NOT NULL,
  enterprise_id BIGINT UNSIGNED NULL,
  requester_user_id BIGINT UNSIGNED NULL,
  project_id BIGINT UNSIGNED NULL,
  material_id BIGINT UNSIGNED NULL,
  part_no VARCHAR(191) NOT NULL,
  name VARCHAR(255) NOT NULL,
  qty DECIMAL(18,4) NOT NULL,
  need_date DATE NULL,
  reason VARCHAR(500) NULL,
  status ENUM('draft','submitted','approved','rejected','ordered','received','cancelled') NOT NULL DEFAULT 'submitted',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_material_request_no (request_no),
  KEY idx_material_request_scope (enterprise_id, status, id),
  KEY idx_material_request_part (part_no, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='enterprise material application';

CREATE TABLE IF NOT EXISTS sc_material_approval (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id BIGINT UNSIGNED NOT NULL,
  step INT UNSIGNED NOT NULL DEFAULT 1,
  approver_user_id BIGINT UNSIGNED NULL,
  decision ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  comment VARCHAR(500) NULL,
  decided_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_material_approval_step (request_id, step),
  KEY idx_material_approval_pending (decision, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='material request approval step';

CREATE TABLE IF NOT EXISTS sc_material_procurement (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NULL,
  qty DECIMAL(18,4) NOT NULL,
  unit_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  status ENUM('ordered','received','cancelled') NOT NULL DEFAULT 'ordered',
  expected_at DATE NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_material_procurement_request (request_id, status),
  KEY idx_material_procurement_supplier (supplier_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='material procurement from approved request';

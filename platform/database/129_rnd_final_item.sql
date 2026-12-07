-- 129 R&D ODM final design items: DVT/PVT/MP gate exit checklists
-- 仅新增表（additive）：本文件仅包含建表、列与索引定义，不含跨表约束或数据变更语句。

CREATE TABLE IF NOT EXISTS sc_rnd_final_item (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  stage VARCHAR(16) NOT NULL,
  item_no INT NOT NULL,
  name VARCHAR(160) NOT NULL,
  item_type VARCHAR(16) NOT NULL,
  owner_discipline VARCHAR(16) NOT NULL,
  artifact VARCHAR(300) NOT NULL DEFAULT '',
  goal VARCHAR(500) NOT NULL DEFAULT '',
  is_block_gate TINYINT(1) NOT NULL DEFAULT 1,
  status VARCHAR(16) NOT NULL DEFAULT 'not_started',
  owner VARCHAR(80) NOT NULL DEFAULT '',
  evidence_ref VARCHAR(300) NOT NULL DEFAULT '',
  evidence_type VARCHAR(32) NOT NULL DEFAULT '',
  due_date DATE NULL DEFAULT NULL,
  verified_at DATETIME(3) NULL DEFAULT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME(3) NOT NULL,
  updated_at DATETIME(3) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_rnd_final_item (program_id, stage, item_no),
  KEY idx_rnd_final_item_stage_status (stage, status),
  KEY idx_rnd_final_item_discipline_status (owner_discipline, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='R&D ODM final design item';

-- 096 file object links: files shared by material/listing/business objects (additive)
CREATE TABLE IF NOT EXISTS sc_file_object_link (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  file_id BIGINT UNSIGNED NOT NULL,
  object_type VARCHAR(32) NOT NULL,
  object_id VARCHAR(80) NOT NULL,
  object_label VARCHAR(255) NULL,
  object_url VARCHAR(500) NULL,
  link_role VARCHAR(32) NOT NULL DEFAULT 'attachment',
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  unlinked_at DATETIME(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_file_object_role (file_id,object_type,object_id,link_role),
  KEY idx_file_object_target (object_type,object_id,unlinked_at,sort,id),
  KEY idx_file_object_file (file_id,unlinked_at),
  CONSTRAINT fk_file_object_link_file FOREIGN KEY (file_id) REFERENCES sc_file (id) ON DELETE RESTRICT ON UPDATE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='links files to material/listing/business objects';

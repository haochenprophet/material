-- 065 party invitation: 企业成员邀请（token 哈希、过期、撤销、接受）
-- Additive only. 邀请不删除；撤销用 status=revoked；接受后写 sc_party_role。

CREATE TABLE IF NOT EXISTS sc_party_invitation (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  enterprise_id BIGINT UNSIGNED NOT NULL,
  invite_email VARCHAR(200) NOT NULL,
  invite_role ENUM('owner','admin','buyer','seller','viewer') NOT NULL DEFAULT 'buyer',
  token_hash CHAR(64) NOT NULL,
  status ENUM('pending','accepted','revoked','expired') NOT NULL DEFAULT 'pending',
  invited_by BIGINT UNSIGNED NULL,
  accepted_user_id BIGINT UNSIGNED NULL,
  expires_at DATETIME(3) NOT NULL,
  accepted_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  UNIQUE KEY uk_sc_party_invitation_token (token_hash),
  KEY idx_sc_party_invitation_ent (enterprise_id, status, id),
  KEY idx_sc_party_invitation_email (invite_email, status),
  CONSTRAINT fk_sc_party_invitation_ent FOREIGN KEY (enterprise_id) REFERENCES sc_enterprise (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='enterprise member invitations (token stored as sha256)';

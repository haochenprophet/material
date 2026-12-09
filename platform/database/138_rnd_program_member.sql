-- 138 R&D program membership (additive, no destructive changes)
-- Human approval required before execution in any shared/production database.
CREATE TABLE IF NOT EXISTS sc_rnd_program_member (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    program_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    member_role VARCHAR(32) NOT NULL DEFAULT 'member',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uk_sc_rnd_program_member (program_id, user_id),
    KEY idx_sc_rnd_program_member_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

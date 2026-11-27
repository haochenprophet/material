-- 记录身份补丁（评审稿，未执行）：bookmark_d.sql
-- 生成：2026-11-27T11:56:45+08:00
-- uuid: BINARY(16) 默认 UUID_TO_BIN(UUID(),1)；时间戳 DATETIME(3)。
-- 仅 additive：ADD COLUMN / ADD UNIQUE INDEX；不含 DROP/DELETE。

ALTER TABLE `patent_law` ADD COLUMN `uuid` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1));
ALTER TABLE `patent_law` ADD UNIQUE INDEX `uk_patent_law_uuid` (`uuid`);
ALTER TABLE `patent_law` ADD COLUMN `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);
ALTER TABLE `patent_law` ADD COLUMN `updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3);

ALTER TABLE `patent_law_implementation_rules` ADD COLUMN `uuid` BINARY(16) NOT NULL DEFAULT (UUID_TO_BIN(UUID(),1));
ALTER TABLE `patent_law_implementation_rules` ADD UNIQUE INDEX `uk_patent_law_implementation_rules_uuid` (`uuid`);
ALTER TABLE `patent_law_implementation_rules` ADD COLUMN `created_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3);
ALTER TABLE `patent_law_implementation_rules` ADD COLUMN `updated_at` DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3);

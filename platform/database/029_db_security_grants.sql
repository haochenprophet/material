-- 029 database security hardening (REFERENCE ONLY — do not execute blindly)
-- 当前 patent@% 拥有 SUPER / GRANT OPTION，属于开发便利账号，禁止用于生产。
-- 生产应按此模板创建应用账号、只读账号、迁移账号，并分别授权。

-- 应用账号：仅 DML，禁止 DDL/DROP/GRANT/SUPER
-- CREATE USER 'mats_app'@'10.%' IDENTIFIED BY '<STRONG_RANDOM>';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON mats_platform_next2.* TO 'mats_app'@'10.%';

-- 只读副本账号：仅 SELECT
-- CREATE USER 'mats_ro'@'10.%' IDENTIFIED BY '<STRONG_RANDOM>';
-- GRANT SELECT ON mats_platform_next2.* TO 'mats_ro'@'10.%';

-- 迁移账号：仅 DDL，限制来源网段/窗口
-- CREATE USER 'mats_migrator'@'10.0.%' IDENTIFIED BY '<STRONG_RANDOM>';
-- GRANT ALTER, CREATE, INDEX, DROP, REFERENCES ON mats_platform_next2.* TO 'mats_migrator'@'10.0.%';

-- 生产审计项：
-- 1) 删除/禁用 patent@% 的远程访问；开发机使用独立低权限账号。
-- 2) 所有账号强制 TLS；禁止 mysql_native_password（升级 caching_sha2_password）。
-- 3) 开启 audit_log 或至少慢查询/错误日志集中采集。
-- 4) 备份账号与业务账号分离；备份加密。
-- 5) 禁止应用账号执行 LOAD DATA LOCAL INFILE / FILE 权限。
-- 6) 每季度复核 mysql.user 与 SHOW GRANTS。

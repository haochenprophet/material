-- 132_rnd_program_project_unique.sql
-- 可选迁移：R&D 程序 project_id 唯一约束（治理 NPI 重复映射 / V14-R1 TOCTOU）。
--
-- 前置条件（必须由 DBA 在目标库执行并确认返回 0 行，否则不要执行本文件）：
--   SELECT project_id, COUNT(*) AS c
--   FROM sc_rnd_program
--   WHERE project_id IS NOT NULL
--   GROUP BY project_id
--   HAVING c > 1;
--
-- 清理重复映射属于数据删除/修改，必须按 docs/DATABASE-DELETE-POLICY.md 人工确认；
-- 本文件只新增唯一索引，不删除/修改任何数据；MySQL 允许多个 NULL，符合“未关联项目”语义。
-- 若目标库为 SQLite，请使用等价语句：
--   CREATE UNIQUE INDEX IF NOT EXISTS uq_rnd_program_project_id ON sc_rnd_program(project_id);
--
-- 执行后请运行：php platform/bin/rnd-excellence-healthcheck.php
-- 预期：PASS NPI project_id 映射唯一性（或 WARN 消失）。

ALTER TABLE sc_rnd_program
  ADD UNIQUE KEY uq_rnd_program_project_id (project_id);

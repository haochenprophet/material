-- 090 issue trace: 可编辑的问题 Trace 表（NO./Timeline/What Item/Type/Trace/Status/Who/When/Stage/Level/Key/Why/How/Remark）
-- 仅新增表：CREATE TABLE IF NOT EXISTS；不含 DROP / DELETE / UPDATE / ALTER。
-- 应用前必须：1) 备份；2) 测试库演练；3) 人工确认后执行。

CREATE TABLE IF NOT EXISTS sc_issue_trace (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  issue_id BIGINT UNSIGNED NOT NULL,
  seq_no INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'NO. 序号',
  timeline_at DATETIME(3) NULL COMMENT 'Timeline 时间点',
  what_item VARCHAR(500) NOT NULL COMMENT 'What Item 事项',
  item_type VARCHAR(32) NOT NULL DEFAULT 'action' COMMENT 'Type 类型',
  trace_ref VARCHAR(500) NULL COMMENT 'Trace 证据/链接/单号',
  status VARCHAR(24) NOT NULL DEFAULT 'todo' COMMENT 'Status 状态（void=作废，软删除）',
  who_leading VARCHAR(200) NULL COMMENT 'Who Leading 负责人',
  when_target DATETIME(3) NULL COMMENT 'When Target 目标时间',
  stage VARCHAR(32) NULL COMMENT 'Stage 阶段',
  trace_level VARCHAR(16) NULL COMMENT 'Level 层级 P0-P3',
  is_key TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Key 是否关键',
  why_do TEXT NULL COMMENT 'Why do this',
  how_do TEXT NULL COMMENT 'How to do',
  remark VARCHAR(1000) NULL COMMENT 'Remark 备注',
  voided_at DATETIME(3) NULL COMMENT '作废时间（软删除，不物理删除）',
  created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (id),
  KEY idx_trace_issue (issue_id, voided_at, seq_no, id),
  KEY idx_trace_status (issue_id, status),
  KEY idx_trace_target (when_target)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='editable issue trace / action plan';

-- 089 issue 5W2H: 5W2H 问题画像 / 追踪 / 闭环质量（additive DDL）
-- 仅新增表：CREATE TABLE IF NOT EXISTS；不含 DROP / DELETE / UPDATE / ALTER。
-- 应用前必须：1) 备份数据库；2) 测试库演练；3) 人工确认后执行。
-- 与 086_issue_management.sql 配套，不修改 sc_issue 主表。

CREATE TABLE IF NOT EXISTS sc_issue_5w2h (
  issue_id BIGINT UNSIGNED NOT NULL,
  -- What：问题是什么（现象/错误码/与期望差距）
  what_issue TEXT NULL,
  -- Why：为什么发生 / 为什么重要
  why_reason TEXT NULL,
  -- Who：谁提报 / 谁受影响 / 谁负责
  who_reporter VARCHAR(200) NULL,
  who_impact VARCHAR(500) NULL,
  who_owner VARCHAR(200) NULL,
  -- When：何时发生 / 何时发现 / 期望何时解决
  when_occurred DATETIME(3) NULL,
  when_detected DATETIME(3) NULL,
  when_expect DATETIME(3) NULL,
  -- Where：发生环节 / 对象类型 / 对象编号
  where_scene VARCHAR(200) NULL,
  where_object_type VARCHAR(32) NULL,
  where_object_id VARCHAR(80) NULL,
  -- How：如何复现 / 如何处理 / 如何验证
  how_repro TEXT NULL,
  how_action TEXT NULL,
  how_verify TEXT NULL,
  -- How much：影响范围 / 数量 / 金额 / 工时
  how_much_scope VARCHAR(500) NULL,
  how_much_qty DECIMAL(14,2) NULL,
  how_much_amount DECIMAL(14,2) NULL,
  how_much_hours DECIMAL(10,2) NULL,
  -- 闭环四要素
  root_cause TEXT NULL,
  corrective_action TEXT NULL,
  preventive_action TEXT NULL,
  verify_result ENUM('pending','passed','failed') NOT NULL DEFAULT 'pending',
  verify_note VARCHAR(2000) NULL,
  closure_note VARCHAR(2000) NULL,
  closed_by BIGINT UNSIGNED NULL,
  closed_at DATETIME(3) NULL,
  -- 门禁与评分（由 Issue5W2H 领域层写入，便于列表/报表筛选）
  gate_stage VARCHAR(16) NOT NULL DEFAULT 'intake',
  completeness TINYINT UNSIGNED NOT NULL DEFAULT 0,
  closure_quality TINYINT UNSIGNED NOT NULL DEFAULT 0,
  analysis_json JSON NULL,
  created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (issue_id),
  KEY idx_5w2h_stage (gate_stage, completeness),
  KEY idx_5w2h_closure (verify_result, closed_at),
  KEY idx_5w2h_updated (updated_at, issue_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue 5W2H profile and closure quality';

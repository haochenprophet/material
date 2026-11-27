-- 095 issue daily metrics (additive)
CREATE TABLE IF NOT EXISTS sc_issue_metric_daily (
  metric_day DATE NOT NULL,
  scope_key VARCHAR(40) NOT NULL DEFAULT 'all',
  issue_type VARCHAR(24) NOT NULL DEFAULT 'all',
  queue_code VARCHAR(32) NOT NULL DEFAULT 'all',
  opened_count INT UNSIGNED NOT NULL DEFAULT 0,
  closed_count INT UNSIGNED NOT NULL DEFAULT 0,
  total_count INT UNSIGNED NOT NULL DEFAULT 0,
  overdue_count INT UNSIGNED NOT NULL DEFAULT 0,
  avg_first_response_hours DECIMAL(8,2) NULL,
  avg_resolution_hours DECIMAL(8,2) NULL,
  csat_avg DECIMAL(3,2) NULL,
  trace_total INT UNSIGNED NOT NULL DEFAULT 0,
  trace_done INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (metric_day,scope_key,issue_type,queue_code),
  KEY idx_issue_metric_type (issue_type,metric_day),
  KEY idx_issue_metric_queue (queue_code,metric_day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci COMMENT='issue daily pre-aggregated metrics';

-- 033 commercial fallback: MySQL full-text search index + enterprise 360 view
-- Additive/local fallback; OpenSearch remains a production option, not required for this fallback.

ALTER TABLE sc_enterprise ADD FULLTEXT INDEX ft_sc_enterprise (name, public_summary, industry);

CREATE OR REPLACE VIEW v_sc_enterprise_360 AS
SELECT e.id, e.code, e.name, e.enterprise_type, e.status, e.industry, e.region, e.scale, e.credit_level,
       (SELECT COUNT(*) FROM sc_enterprise_member m WHERE m.enterprise_id=e.id AND m.status='active') AS active_members,
       (SELECT COUNT(*) FROM sc_enterprise_metric d WHERE d.enterprise_id=e.id) AS metric_days,
       (SELECT COALESCE(SUM(d.gmv),0) FROM sc_enterprise_metric d WHERE d.enterprise_id=e.id) AS total_gmv,
       (SELECT COALESCE(AVG(d.response_rate),0) FROM sc_enterprise_metric d WHERE d.enterprise_id=e.id) AS avg_response,
       (SELECT COALESCE(AVG(d.delivery_score),0) FROM sc_enterprise_metric d WHERE d.enterprise_id=e.id) AS avg_delivery
FROM sc_enterprise e
WHERE e.status='active';

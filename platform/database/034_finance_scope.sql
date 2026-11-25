-- 034 finance scope: link enterprise to commerce org for seller financial views
ALTER TABLE sc_enterprise ADD COLUMN org_id BIGINT UNSIGNED NULL AFTER status;
CREATE INDEX idx_sc_enterprise_org ON sc_enterprise (org_id);

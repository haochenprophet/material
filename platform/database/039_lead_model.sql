-- 039 lead/advertising model: extend opportunity as lead pipeline
ALTER TABLE sc_opportunity
  ADD COLUMN source VARCHAR(64) NULL,
  ADD COLUMN campaign VARCHAR(120) NULL,
  ADD COLUMN score INT NOT NULL DEFAULT 0,
  ADD COLUMN contact_name VARCHAR(120) NULL,
  ADD COLUMN contact_phone VARCHAR(32) NULL,
  ADD COLUMN owner VARCHAR(120) NULL;

CREATE INDEX idx_opportunity_source ON sc_opportunity (source, campaign, status, id);

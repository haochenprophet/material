-- 150 rich text plain-text materialized columns (additive only)
ALTER TABLE sc_issue ADD COLUMN description_plain TEXT GENERATED ALWAYS AS (TRIM(REGEXP_REPLACE(COALESCE(description,''), '<[^>]+>', ' '))) STORED;
ALTER TABLE sc_issue ADD KEY idx_issue_description_plain (description_plain(191));
ALTER TABLE sc_issue_note ADD COLUMN body_plain TEXT GENERATED ALWAYS AS (TRIM(REGEXP_REPLACE(COALESCE(body,''), '<[^>]+>', ' '))) STORED;
ALTER TABLE sc_issue_note ADD KEY idx_issue_note_body_plain (body_plain(191));
ALTER TABLE sc_issue_trace ADD COLUMN search_plain TEXT GENERATED ALWAYS AS (TRIM(REGEXP_REPLACE(CONCAT_WS(' ', COALESCE(what_item,''), COALESCE(why_do,''), COALESCE(how_do,''), COALESCE(remark,'')), '<[^>]+>', ' '))) STORED;
ALTER TABLE sc_issue_trace ADD KEY idx_issue_trace_search_plain (search_plain(191));
ALTER TABLE sc_issue_5w2h ADD COLUMN search_plain TEXT GENERATED ALWAYS AS (TRIM(REGEXP_REPLACE(CONCAT_WS(' ', COALESCE(what_issue,''), COALESCE(why_reason,''), COALESCE(who_impact,''), COALESCE(who_reporter,''), COALESCE(who_owner,''), COALESCE(where_scene,''), COALESCE(where_object_type,''), COALESCE(where_object_id,''), COALESCE(how_repro,''), COALESCE(how_action,''), COALESCE(how_verify,''), COALESCE(how_much_scope,''), COALESCE(root_cause,''), COALESCE(corrective_action,''), COALESCE(preventive_action,''), COALESCE(verify_note,''), COALESCE(closure_note,'')), '<[^>]+>', ' '))) STORED;
ALTER TABLE sc_issue_5w2h ADD KEY idx_issue_5w2h_search_plain (search_plain(191));
ALTER TABLE sc_task_center_trace ADD COLUMN body_plain TEXT GENERATED ALWAYS AS (TRIM(REGEXP_REPLACE(COALESCE(body,''), '<[^>]+>', ' '))) STORED;
ALTER TABLE sc_task_center_trace ADD KEY idx_task_trace_body_plain (body_plain(191));
ALTER TABLE sc_message ADD COLUMN body_plain TEXT GENERATED ALWAYS AS (TRIM(REGEXP_REPLACE(COALESCE(body,''), '<[^>]+>', ' '))) STORED;
ALTER TABLE sc_message ADD KEY idx_message_body_plain (body_plain(191));

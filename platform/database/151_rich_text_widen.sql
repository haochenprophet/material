-- 151 widen rich text columns (widening only, no delete/drop)
ALTER TABLE sc_issue_5w2h MODIFY who_reporter TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY who_owner TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY who_impact TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY where_scene TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY where_object_type TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY where_object_id TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY how_much_scope TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY verify_note TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY closure_note TEXT NULL;
ALTER TABLE sc_issue_5w2h MODIFY search_plain MEDIUMTEXT NULL;
ALTER TABLE sc_issue_trace MODIFY remark TEXT NULL;
ALTER TABLE sc_issue_trace MODIFY search_plain MEDIUMTEXT NULL;

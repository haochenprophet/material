-- 098 demand notification IM channel
-- Additive enum extension only (no data deletion).

ALTER TABLE sc_notification_outbox MODIFY COLUMN channel ENUM('email','sms','inapp','im') NOT NULL;

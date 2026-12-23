-- Records whether the office notification email for each website inquiry was sent.
-- Run once, after 001 and 002:
--   mysql -u USER -p DBNAME < manage/migrations/003_inquiry_email_status.sql
-- New installs get this from install.sql and do not need it.
--
-- email_status: pending = saved, send not finished; sent; failed. NULL = inquiry predates
-- this feature, so no result was recorded. New rows start as 'pending'.

ALTER TABLE `quote_requests`
  ADD COLUMN `email_status` enum('pending','sent','failed') DEFAULT NULL,
  ADD COLUMN `email_error` varchar(255) DEFAULT NULL,
  ADD COLUMN `email_attempted_at` datetime DEFAULT NULL;

-- Existing rows stay NULL (not recorded); only rows inserted from now on default to pending.
ALTER TABLE `quote_requests` ALTER COLUMN `email_status` SET DEFAULT 'pending';

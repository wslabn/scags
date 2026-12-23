-- Employee time clock: clock in and out, timesheets and CSV export for payroll.
-- Adds an optional payroll ID to users and three tables. Run ONCE, after 001 to 006:
--   mysql -u USER -p DBNAME < manage/migrations/007_time_clock.sql
-- (Running it a second time fails on the users column, which is harmless.)
-- New installs get this from install.sql and do not need it.

ALTER TABLE `users` ADD COLUMN `payroll_id` varchar(50) DEFAULT NULL;

-- Small key/value store for settings that are changed from the admin pages
-- (pay period start date, whether time is tracked by job).
CREATE TABLE IF NOT EXISTS `app_settings` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Clock in / clock out entries. Times are stored in UTC to the minute, so hours stay correct
-- whatever time zone the server is in and across daylight saving changes. They are shown in
-- the business time zone (TIMEZONE in config.php). An open entry has no clock_out. Entries are
-- never deleted; an admin voids them, so payroll records stay complete.
CREATE TABLE IF NOT EXISTS `time_entries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `clock_in` datetime NOT NULL,
  `clock_out` datetime DEFAULT NULL,
  `job_id` int(11) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `status` enum('active','void') NOT NULL DEFAULT 'active',
  `void_reason` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `edited_by` int(11) DEFAULT NULL,
  `edited_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_clock_in` (`user_id`,`clock_in`),
  KEY `job_id` (`job_id`),
  CONSTRAINT `time_entries_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `time_entries_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `time_entries_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `time_entries_editor` FOREIGN KEY (`edited_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every change an admin makes to an entry: what it was, what it became, who, when, and why.
CREATE TABLE IF NOT EXISTS `time_entry_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entry_id` int(11) NOT NULL,
  `changed_by` int(11) DEFAULT NULL,
  `action` varchar(20) NOT NULL,
  `old_in` datetime DEFAULT NULL,
  `old_out` datetime DEFAULT NULL,
  `new_in` datetime DEFAULT NULL,
  `new_out` datetime DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `entry_id` (`entry_id`),
  CONSTRAINT `time_log_entry` FOREIGN KEY (`entry_id`) REFERENCES `time_entries` (`id`) ON DELETE CASCADE,
  CONSTRAINT `time_log_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

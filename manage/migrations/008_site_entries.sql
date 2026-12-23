-- Site notes and photos: dated notes and photos kept with a location (or with the customer when
-- it has no locations). Run once, after 001 to 007:
--   mysql -u USER -p DBNAME < manage/migrations/008_site_entries.sql
-- Safe to run twice. New installs get this from install.sql and do not need it.

-- Notes and photos kept with a customer's location (damage, before/after, anything worth recording).
-- An entry belongs to the LOCATION. If the customer has no locations it belongs to the customer.
-- job_id is only a reference: deleting a job never removes the entry.
CREATE TABLE IF NOT EXISTS `site_entries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `location_id` int(11) DEFAULT NULL,
  `job_id` int(11) DEFAULT NULL,
  `category` enum('general','damage','before','after','incident') NOT NULL DEFAULT 'general',
  `note` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `location_id` (`location_id`),
  KEY `customer_id` (`customer_id`),
  KEY `job_id` (`job_id`),
  CONSTRAINT `site_entries_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `site_entries_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `site_entries_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE SET NULL,
  CONSTRAINT `site_entries_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The photos on an entry. The image files live in the private uploads folder (UPLOAD_DIR);
-- only their random names are stored here.
CREATE TABLE IF NOT EXISTS `site_entry_photos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `entry_id` int(11) NOT NULL,
  `file_name` varchar(60) NOT NULL,
  `thumb_name` varchar(60) NOT NULL,
  `mime` varchar(30) NOT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `bytes` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `entry_id` (`entry_id`),
  CONSTRAINT `site_photos_entry` FOREIGN KEY (`entry_id`) REFERENCES `site_entries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

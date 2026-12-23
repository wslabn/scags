-- Scags Exterior Services Management System
-- Import this file via phpMyAdmin or MySQL CLI

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

--
-- Database tables
--

CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `service_properties` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_id` int(11) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `field_label` varchar(150) NOT NULL,
  `field_type` enum('text','number','select','checkbox','textarea') NOT NULL DEFAULT 'text',
  `field_options` text DEFAULT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `service_id` (`service_id`),
  CONSTRAINT `sp_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `job_properties` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_id` int(11) NOT NULL,
  `field_name` varchar(100) NOT NULL,
  `value` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `job_id` (`job_id`),
  CONSTRAINT `jp_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','employee') NOT NULL DEFAULT 'employee',
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `payroll_id` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `customers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` enum('residential','commercial') NOT NULL DEFAULT 'residential',
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(50) DEFAULT NULL,
  `zip` varchar(20) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `locations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `name` varchar(150) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(50) DEFAULT NULL,
  `zip` varchar(20) DEFAULT NULL,
  `contact_name` varchar(150) DEFAULT NULL,
  `contact_phone` varchar(30) DEFAULT NULL,
  `contact_email` varchar(150) DEFAULT NULL,
  `billing_contact` tinyint(1) NOT NULL DEFAULT 0,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  CONSTRAINT `locations_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL,
  `job_name` varchar(255) DEFAULT NULL,
  `service_id` int(11) DEFAULT NULL,
  `location_id` int(11) DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `service_type` varchar(100) NOT NULL,
  `scheduled_date` date DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `status` enum('scheduled','in_progress','complete','invoiced','paid') NOT NULL DEFAULT 'scheduled',
  `price` decimal(10,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `customer_id` (`customer_id`),
  KEY `location_id` (`location_id`),
  KEY `assigned_to` (`assigned_to`),
  CONSTRAINT `jobs_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `jobs_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE SET NULL,
  CONSTRAINT `jobs_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON DELETE SET NULL,
  CONSTRAINT `jobs_user` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `job_crew` (
  `job_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `is_lead` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`job_id`,`user_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `crew_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `crew_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `leads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `inquiry_id` int(11) DEFAULT NULL,
  `customer_id` int(11) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `service` varchar(150) NOT NULL,
  `property_type` enum('residential','commercial') NOT NULL DEFAULT 'residential',
  `est_value` decimal(10,2) DEFAULT NULL,
  `follow_up_date` date DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `status` enum('new','contacted','quoted','won','lost') NOT NULL DEFAULT 'new',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `inquiry_id` (`inquiry_id`),
  KEY `customer_id` (`customer_id`),
  KEY `assigned_to` (`assigned_to`),
  CONSTRAINT `leads_inquiry` FOREIGN KEY (`inquiry_id`) REFERENCES `quote_requests` (`id`) ON DELETE SET NULL,
  CONSTRAINT `leads_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
  CONSTRAINT `leads_user` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `quote_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service` varchar(150) NOT NULL,
  `name` varchar(150) NOT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `status` enum('new','contacted','converted','closed') NOT NULL DEFAULT 'new',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `email_status` enum('pending','sent','failed') DEFAULT 'pending',
  `email_error` varchar(255) DEFAULT NULL,
  `email_attempted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `invoices` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(20) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `issue_date` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `status` enum('draft','open','paid','void') NOT NULL DEFAULT 'open',
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00,
  `tax_rate` decimal(5,2) NOT NULL DEFAULT 0.00,
  `tax_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `notes` text DEFAULT NULL,
  `paid_date` date DEFAULT NULL,
  `payment_method` varchar(30) DEFAULT NULL,
  `payment_reference` varchar(100) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_number` (`invoice_number`),
  KEY `customer_id` (`customer_id`),
  KEY `status` (`status`),
  CONSTRAINT `invoices_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `invoices_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per job on an invoice. The description, date, location and amount are copied from
-- the job when the invoice is created, so the invoice stays the same if the job changes later.
-- job_id is unique, so a job can be on only one invoice at a time. It is set to NULL when an
-- invoice is voided, which frees the job to be billed again.
CREATE TABLE `invoice_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `job_id` int(11) DEFAULT NULL,
  `description` varchar(255) NOT NULL,
  `service_type` varchar(100) DEFAULT NULL,
  `job_date` date DEFAULT NULL,
  `location_name` varchar(150) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  UNIQUE KEY `job_id` (`job_id`),
  KEY `invoice_id` (`invoice_id`),
  CONSTRAINT `invoice_items_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoice_items_job` FOREIGN KEY (`job_id`) REFERENCES `jobs` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per attempt to email an invoice to a customer. The newest row is the invoice's
-- email status (sent or failed). An invoice with no rows has not been emailed.
CREATE TABLE `invoice_emails` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` int(11) NOT NULL,
  `to_email` varchar(150) NOT NULL,
  `status` enum('sent','failed') NOT NULL,
  `error` varchar(255) DEFAULT NULL,
  `sent_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `invoice_id` (`invoice_id`),
  CONSTRAINT `invoice_emails_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `invoice_emails_user` FOREIGN KEY (`sent_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Small key/value store for settings that are changed from the admin pages
-- (pay period start date, whether time is tracked by job).
CREATE TABLE `app_settings` (
  `setting_key` varchar(60) NOT NULL,
  `setting_value` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Clock in / clock out entries. Times are stored in UTC to the minute, so hours stay correct
-- whatever time zone the server is in and across daylight saving changes. They are shown in
-- the business time zone (TIMEZONE in config.php). An open entry has no clock_out. Entries are
-- never deleted; an admin voids them, so payroll records stay complete.
CREATE TABLE `time_entries` (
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
CREATE TABLE `time_entry_log` (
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

-- Notes and photos kept with a customer's location (damage, before/after, anything worth recording).
-- An entry belongs to the LOCATION. If the customer has no locations it belongs to the customer.
-- job_id is only a reference: deleting a job never removes the entry.
CREATE TABLE `site_entries` (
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
CREATE TABLE `site_entry_photos` (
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

CREATE TABLE `expenses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `expense_date` date NOT NULL,
  `category` enum('fuel','equipment','supplies','marketing','labor','misc') NOT NULL DEFAULT 'misc',
  `amount` decimal(10,2) NOT NULL,
  `vendor` varchar(150) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  CONSTRAINT `expenses_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- Default admin user
-- Email: admin@scagspressurewashing.com
-- Password: Admin1234!  (change immediately after first login)
--

INSERT INTO `users` (`name`, `email`, `password`, `role`) VALUES
('Admin', 'admin@scagspressurewashing.com', '$2y$12$0XQ7tvc3FTkkEd/IeZ/ZZeK2BamR1bCzBnaduHf5dSduMB8gIvPZK', 'admin');

--
-- Default services
--

INSERT INTO `services` (`name`, `description`, `icon`, `active`, `sort_order`) VALUES
('Residential Pressure Washing', 'Professional pressure washing for homes', 'bi:house-door-fill', 1, 1),
('Commercial Pressure Washing',  'Pressure washing for commercial properties', 'bi:building', 1, 2),
('Irrigation',                   'Irrigation installation, repair and maintenance', 'bi:droplet', 1, 3),
('Landscape',                    'Landscaping and lawn care services', 'bi:tree-fill', 1, 4),
('Painting',                     'Interior and exterior painting', 'bi:paint-bucket', 1, 5),
('Epoxy Flooring',               'Epoxy floor coatings and finishes', 'bi:grid-3x3-gap-fill', 1, 6);

INSERT INTO `service_properties` (`service_id`, `field_name`, `field_label`, `field_type`, `field_options`, `sort_order`) VALUES
(1, 'stories',          'Stories',              'select',   '1,2,3+',                                                           1),
(1, 'sqft',             'Approx Sqft',          'number',   NULL,                                                               2),
(1, 'house_material',   'House Material',       'select',   'Vinyl,Brick,Stucco,Wood,Other',                                    3),
(1, 'surfaces',         'Surfaces',             'checkbox', 'House,Driveway,Roof,Deck,Fence,Gutters',                           4),
(2, 'sqft',             'Approx Sqft',          'number',   NULL,                                                               1),
(2, 'num_buildings',    'Number of Buildings',  'number',   NULL,                                                               2),
(2, 'surfaces',         'Surfaces',             'checkbox', 'Building Exterior,Parking Lot,Sidewalks,Dumpster Area,Loading Dock',3),
(2, 'frequency',        'Frequency',            'select',   'One-time,Weekly,Bi-weekly,Monthly',                                4),
(3, 'service_type',     'Service Type',         'select',   'New Install,Repair,Inspection,Winterization',                      1),
(3, 'zones',            'Number of Zones',      'number',   NULL,                                                               2),
(3, 'water_source',     'Water Source',         'select',   'City,Well',                                                        3),
(3, 'controller',       'Controller Type',      'text',     NULL,                                                               4),
(4, 'service_type',     'Service Type',         'select',   'Mowing,Trimming,Cleanup,Mulch,Install',                            1),
(4, 'lot_size',         'Lot Size',             'text',     NULL,                                                               2),
(4, 'frequency',        'Frequency',            'select',   'One-time,Weekly,Bi-weekly,Monthly',                                3),
(5, 'interior_exterior','Interior/Exterior',    'select',   'Interior,Exterior,Both',                                          1),
(5, 'sqft',             'Approx Sqft',          'number',   NULL,                                                               2),
(5, 'surfaces',         'Surfaces',             'checkbox', 'Walls,Ceilings,Trim,Doors,Fences',                                 3),
(5, 'num_colors',       'Number of Colors',     'number',   NULL,                                                               4),
(6, 'surface_type',     'Surface Type',         'select',   'Garage,Patio,Warehouse,Commercial Floor',                         1),
(6, 'sqft',             'Approx Sqft',          'number',   NULL,                                                               2),
(6, 'condition',        'Surface Condition',    'select',   'New Concrete,Existing Coating,Bare Concrete',                      3),
(6, 'finish',           'Finish Type',          'select',   'Solid,Flake,Metallic',                                             4);

SET FOREIGN_KEY_CHECKS = 1;

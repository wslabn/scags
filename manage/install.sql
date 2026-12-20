-- Scags Exterior Services Management System
-- Import this file via phpMyAdmin or MySQL CLI

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;

--
-- Database tables
--

CREATE TABLE `services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `icon` varchar(20) DEFAULT NULL,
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
  PRIMARY KEY (`id`)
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
('Residential Pressure Washing', 'Professional pressure washing for homes', '⌂', 1, 1),
('Commercial Pressure Washing',  'Pressure washing for commercial properties', '▦', 1, 2),
('Irrigation',                   'Irrigation installation, repair and maintenance', '💧', 1, 3),
('Landscape',                    'Landscaping and lawn care services', '🌿', 1, 4),
('Painting',                     'Interior and exterior painting', '⚒', 1, 5),
('Epoxy Flooring',               'Epoxy floor coatings and finishes', '◈', 1, 6);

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

-- Service icons: store a Bootstrap Icons name (e.g. "house-door-fill") instead of an emoji.
-- Run once on an existing database:  mysql -u USER -p DBNAME < manage/migrations/001_service_icon_names.sql
-- Safe to run twice. Only touches the six default services, and only when their icon is
-- not already a name. New installs get this from install.sql and do not need it.

SET NAMES utf8mb4;

ALTER TABLE `services` MODIFY `icon` varchar(50) DEFAULT NULL;

UPDATE `services` SET `icon` = 'house-door-fill'   WHERE `name` = 'Residential Pressure Washing' AND (`icon` IS NULL OR `icon` NOT REGEXP '^[a-z0-9-]+$');
UPDATE `services` SET `icon` = 'building'          WHERE `name` = 'Commercial Pressure Washing'  AND (`icon` IS NULL OR `icon` NOT REGEXP '^[a-z0-9-]+$');
UPDATE `services` SET `icon` = 'droplet'           WHERE `name` = 'Irrigation'                   AND (`icon` IS NULL OR `icon` NOT REGEXP '^[a-z0-9-]+$');
UPDATE `services` SET `icon` = 'tree-fill'         WHERE `name` = 'Landscape'                    AND (`icon` IS NULL OR `icon` NOT REGEXP '^[a-z0-9-]+$');
UPDATE `services` SET `icon` = 'paint-bucket'      WHERE `name` = 'Painting'                     AND (`icon` IS NULL OR `icon` NOT REGEXP '^[a-z0-9-]+$');
UPDATE `services` SET `icon` = 'grid-3x3-gap-fill' WHERE `name` = 'Epoxy Flooring'              AND (`icon` IS NULL OR `icon` NOT REGEXP '^[a-z0-9-]+$');

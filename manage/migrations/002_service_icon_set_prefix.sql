-- Service icons now record which icon set they come from: "bi:house-door-fill" (Bootstrap
-- Icons) or "fa:paint-roller" (Font Awesome). This adds the "bi:" prefix to icons saved as a
-- bare name by migration 001. Run once, after 001:
--   mysql -u USER -p DBNAME < manage/migrations/002_service_icon_set_prefix.sql
-- Safe to run twice. Emoji or blank icons are left alone. New installs get this from
-- install.sql and do not need it.

UPDATE `services` SET `icon` = CONCAT('bi:', `icon`) WHERE `icon` REGEXP '^[a-z0-9][a-z0-9-]*$';

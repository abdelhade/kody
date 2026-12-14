-- صفحة Sky Soft: حفظ بيانات اتصال SQL Server + صلاحية الصفحة

CREATE TABLE IF NOT EXISTS `sky_soft_connection` (
  `id` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `server_name` VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'سيرفر SQL Server',
  `port` SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'منفذ اختياري، 0 يعني الافتراضي',
  `database_name` VARCHAR(128) NOT NULL DEFAULT '' COMMENT 'اسم قاعدة بيانات Sky Soft',
  `auth_type` VARCHAR(16) NOT NULL DEFAULT 'windows' COMMENT 'sql أو windows',
  `username` VARCHAR(128) NOT NULL DEFAULT '',
  `password` VARCHAR(255) NOT NULL DEFAULT '',
  `last_ok_at` DATETIME NULL DEFAULT NULL,
  `last_message` VARCHAR(500) NOT NULL DEFAULT '',
  `updated_at` DATETIME NULL DEFAULT NULL,
  `updated_by` INT NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `sky_soft_connection` (`id`) VALUES (1);

INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('settings.sky_soft', 'web', 'اتصال Sky Soft', 'system', 'الإعدادات', 'اتصال Sky Soft', NULL, 2310, NOW(), NOW());

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, 1
FROM `permissions` p
WHERE p.`name` = 'settings.sky_soft'
  AND p.`guard_name` = 'web'
  AND EXISTS (SELECT 1 FROM `roles` WHERE `id` = 1);

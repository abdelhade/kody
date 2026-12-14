-- ربط صفوف Sky Soft بالسجلات المحلية عشان إعادة النقل متكررش

CREATE TABLE IF NOT EXISTS `sky_soft_map` (
  `entity` VARCHAR(20) NOT NULL COMMENT 'group أو item أو customer أو supplier',
  `source_id` INT NOT NULL COMMENT 'رقم الصف في Sky Soft',
  `local_id` INT NOT NULL COMMENT 'رقم الصف في كودي',
  `updated_at` DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (`entity`, `source_id`),
  KEY `idx_sky_soft_map_local` (`entity`, `local_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

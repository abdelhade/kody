-- سجل تعديلات الفواتير: كل تعديل يتسجل فيه إيه اللي اتغيّر (قبل/بعد) ومين عدّل

CREATE TABLE IF NOT EXISTS `invoice_audit_log` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `invoice_id` INT(11) NOT NULL COMMENT 'ot_head.id',
  `action` VARCHAR(20) NOT NULL DEFAULT 'edit' COMMENT 'edit',
  `user_id` INT(11) NOT NULL DEFAULT 0,
  `changes` LONGTEXT DEFAULT NULL COMMENT 'JSON: fields + lines',
  `created_at` TIMESTAMP NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_invoice_audit_invoice` (`invoice_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

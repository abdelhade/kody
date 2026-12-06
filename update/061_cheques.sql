-- موديول الشيكات: جدول + صلاحيات
CREATE TABLE IF NOT EXISTS `cheques` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `direction` ENUM('in','out') NOT NULL COMMENT 'in=شيك وارد (قبض) / out=شيك صادر (صرف)',
  `cheque_no` VARCHAR(64) NOT NULL,
  `bank_name` VARCHAR(120) DEFAULT NULL COMMENT 'اسم البنك المكتوب على الشيك',
  `bank_acc_id` INT DEFAULT NULL COMMENT 'حساب البنك في الدليل (اختياري)',
  `party_acc_id` INT NOT NULL COMMENT 'العميل/المورد',
  `fund_acc_id` INT DEFAULT NULL COMMENT 'الخزنة/البنك المستخدم عند التحصيل',
  `amount` DOUBLE NOT NULL DEFAULT 0,
  `issue_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `status` ENUM('pending','cleared','bounced','cancelled') NOT NULL DEFAULT 'pending',
  `ot_head_id` INT DEFAULT NULL COMMENT 'سند التحصيل/الصرف بعد التقفيل',
  `bounce_ot_head_id` INT DEFAULT NULL COMMENT 'قيد الارتجاع إن وُجد',
  `info` VARCHAR(255) DEFAULT NULL,
  `user_id` INT DEFAULT NULL,
  `cleared_at` DATETIME DEFAULT NULL,
  `cleared_by` INT DEFAULT NULL,
  `bounced_at` DATETIME DEFAULT NULL,
  `bounced_by` INT DEFAULT NULL,
  `crtime` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `mdtime` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `isdeleted` TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_cheques_status_due` (`status`, `due_date`),
  KEY `idx_cheques_party` (`party_acc_id`),
  KEY `idx_cheques_no` (`cheque_no`),
  KEY `idx_cheques_ot` (`ot_head_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('cheques.view', 'web', 'عرض الشيكات', 'vouchers', 'السندات', 'الشيكات', 'view', 1330, NOW(), NOW()),
('cheques.add', 'web', 'إضافة الشيكات', 'vouchers', 'السندات', 'الشيكات', 'add', 1331, NOW(), NOW()),
('cheques.edit', 'web', 'تعديل الشيكات', 'vouchers', 'السندات', 'الشيكات', 'edit', 1332, NOW(), NOW()),
('cheques.delete', 'web', 'إلغاء الشيكات', 'vouchers', 'السندات', 'الشيكات', 'delete', 1333, NOW(), NOW()),
('cheques.clear', 'web', 'تحصيل / صرف الشيكات', 'vouchers', 'السندات', 'الشيكات', NULL, 1334, NOW(), NOW()),
('cheques.bounce', 'web', 'ارتجاع الشيكات', 'vouchers', 'السندات', 'الشيكات', NULL, 1335, NOW(), NOW());

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, 1
FROM `permissions` p
WHERE p.`guard_name` = 'web'
  AND p.`name` IN (
    'cheques.view', 'cheques.add', 'cheques.edit', 'cheques.delete',
    'cheques.clear', 'cheques.bounce'
  )
  AND EXISTS (SELECT 1 FROM `roles` WHERE `id` = 1);

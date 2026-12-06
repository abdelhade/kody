-- موديول الشيكات: أنواع ot_head + أعمدة + صلاحيات
-- العمليات: شيك قبض، شيك دفع، تحصيل قبض، تحصيل دفع، تظهير، تغيير حافظة

INSERT INTO `pro_tybes` (`id`, `pname`, `ptext`, `ptybe`, `info`)
SELECT 24, 'شيك قبض', '', 24, NULL
WHERE NOT EXISTS (SELECT 1 FROM `pro_tybes` WHERE `id` = 24);

INSERT INTO `pro_tybes` (`id`, `pname`, `ptext`, `ptybe`, `info`)
SELECT 25, 'شيك دفع', '', 25, NULL
WHERE NOT EXISTS (SELECT 1 FROM `pro_tybes` WHERE `id` = 25);

INSERT INTO `pro_tybes` (`id`, `pname`, `ptext`, `ptybe`, `info`)
SELECT 26, 'تحصيل شيك قبض', '', 26, NULL
WHERE NOT EXISTS (SELECT 1 FROM `pro_tybes` WHERE `id` = 26);

INSERT INTO `pro_tybes` (`id`, `pname`, `ptext`, `ptybe`, `info`)
SELECT 27, 'تحصيل شيك دفع', '', 27, NULL
WHERE NOT EXISTS (SELECT 1 FROM `pro_tybes` WHERE `id` = 27);

INSERT INTO `pro_tybes` (`id`, `pname`, `ptext`, `ptybe`, `info`)
SELECT 28, 'تظهير شيك', '', 28, NULL
WHERE NOT EXISTS (SELECT 1 FROM `pro_tybes` WHERE `id` = 28);

INSERT INTO `pro_tybes` (`id`, `pname`, `ptext`, `ptybe`, `info`)
SELECT 29, 'تغيير حافظة شيك', '', 29, NULL
WHERE NOT EXISTS (SELECT 1 FROM `pro_tybes` WHERE `id` = 29);

ALTER TABLE `ot_head`
  ADD COLUMN IF NOT EXISTS `cheque_status` VARCHAR(20) NULL
    COMMENT 'open|endorsed|collected|cancelled — لرؤوس 24/25' AFTER `payment_status`,
  ADD COLUMN IF NOT EXISTS `cheque_bank_name` VARCHAR(150) NULL
    COMMENT 'بنك الشيك المكتوب عليه' AFTER `cheque_status`;

ALTER TABLE `settings`
  ADD COLUMN IF NOT EXISTS `cheque_notes_recv_acc` INT NULL DEFAULT NULL
    COMMENT 'حساب أوراق القبض الافتراضي',
  ADD COLUMN IF NOT EXISTS `cheque_notes_pay_acc` INT NULL DEFAULT NULL
    COMMENT 'حساب أوراق الدفع الافتراضي';

-- فهرس تقارير الشيكات (يتجاهل لو موجود في تشغيل لاحق عبر migration مرة واحدة)
ALTER TABLE `ot_head`
  ADD INDEX `idx_ot_cheques_due` (`pro_tybe`, `isdeleted`, `cheque_status`, `accural_date`);

INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('cheques.view', 'web', 'عرض الشيكات', 'vouchers', 'السندات', 'الشيكات', 'view', 1352, NOW(), NOW()),
('cheques.add', 'web', 'إضافة شيك قبض/دفع', 'vouchers', 'السندات', 'الشيكات', 'add', 1353, NOW(), NOW()),
('cheques.edit', 'web', 'تعديل الشيكات', 'vouchers', 'السندات', 'الشيكات', 'edit', 1354, NOW(), NOW()),
('cheques.delete', 'web', 'حذف/إلغاء الشيكات', 'vouchers', 'السندات', 'الشيكات', 'delete', 1355, NOW(), NOW()),
('cheques.collect_receive', 'web', 'تحصيل شيك قبض', 'vouchers', 'السندات', 'الشيكات', 'collect_receive', 1356, NOW(), NOW()),
('cheques.collect_pay', 'web', 'تحصيل شيك دفع', 'vouchers', 'السندات', 'الشيكات', 'collect_pay', 1357, NOW(), NOW()),
('cheques.endorse', 'web', 'تظهير شيك', 'vouchers', 'السندات', 'الشيكات', 'endorse', 1358, NOW(), NOW()),
('cheques.move_portfolio', 'web', 'تغيير حافظة شيك', 'vouchers', 'السندات', 'الشيكات', 'move_portfolio', 1359, NOW(), NOW());

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, 1
FROM `permissions` p
WHERE p.`name` IN (
    'cheques.view',
    'cheques.add',
    'cheques.edit',
    'cheques.delete',
    'cheques.collect_receive',
    'cheques.collect_pay',
    'cheques.endorse',
    'cheques.move_portfolio'
)
AND p.`guard_name` = 'web'
AND EXISTS (SELECT 1 FROM `roles` WHERE `id` = 1);

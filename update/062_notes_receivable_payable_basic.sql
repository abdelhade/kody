-- أوراق القبض (127) وأوراق الدفع (214) ضمن البيانات الأساسية + صلاحيات

-- أب: الأصول المتداولة (code=12) ← أوراق القبض
INSERT INTO `acc_head` (
  `code`, `deletable`, `editable`, `aname`, `constant`, `is_stock`, `is_fund`,
  `parent_id`, `nature`, `kind`, `is_basic`, `start_balance`, `credit`, `debit`, `balance`, `secret`, `isdeleted`
)
SELECT
  '127', 0, 0, 'أوراق القبض', 0, 0, 0,
  p.`id`, 1, 1, 1, 0, 0, 0, 0.000, 0, 0
FROM `acc_head` p
WHERE p.`code` = '12' AND IFNULL(p.`isdeleted`, 0) = 0
  AND NOT EXISTS (SELECT 1 FROM `acc_head` x WHERE x.`code` = '127' AND IFNULL(x.`isdeleted`, 0) = 0)
LIMIT 1;

-- أب: الخصوم المتداولة (code=21) ← أوراق الدفع
INSERT INTO `acc_head` (
  `code`, `deletable`, `editable`, `aname`, `constant`, `is_stock`, `is_fund`,
  `parent_id`, `nature`, `kind`, `is_basic`, `start_balance`, `credit`, `debit`, `balance`, `secret`, `isdeleted`
)
SELECT
  '214', 0, 0, 'أوراق الدفع', 0, 0, 0,
  p.`id`, 2, 1, 1, 0, 0, 0, 0.000, 0, 0
FROM `acc_head` p
WHERE p.`code` = '21' AND IFNULL(p.`isdeleted`, 0) = 0
  AND NOT EXISTS (SELECT 1 FROM `acc_head` x WHERE x.`code` = '214' AND IFNULL(x.`isdeleted`, 0) = 0)
LIMIT 1;

-- حافظة افتراضية تحت أوراق القبض
INSERT INTO `acc_head` (
  `code`, `deletable`, `editable`, `aname`, `constant`, `is_stock`, `is_fund`,
  `parent_id`, `nature`, `kind`, `is_basic`, `start_balance`, `credit`, `debit`, `balance`, `secret`, `isdeleted`
)
SELECT
  '127001', 0, 1, 'حافظة شيكات قبض', 0, 0, 0,
  p.`id`, p.`nature`, p.`kind`, 0, 0, 0, 0, 0.000, 0, 0
FROM `acc_head` p
WHERE p.`code` = '127' AND IFNULL(p.`isdeleted`, 0) = 0
  AND NOT EXISTS (SELECT 1 FROM `acc_head` x WHERE x.`code` = '127001' AND IFNULL(x.`isdeleted`, 0) = 0)
LIMIT 1;

-- حساب افتراضي تحت أوراق الدفع
INSERT INTO `acc_head` (
  `code`, `deletable`, `editable`, `aname`, `constant`, `is_stock`, `is_fund`,
  `parent_id`, `nature`, `kind`, `is_basic`, `start_balance`, `credit`, `debit`, `balance`, `secret`, `isdeleted`
)
SELECT
  '214001', 0, 1, 'أوراق دفع افتراضية', 0, 0, 0,
  p.`id`, p.`nature`, p.`kind`, 0, 0, 0, 0, 0.000, 0, 0
FROM `acc_head` p
WHERE p.`code` = '214' AND IFNULL(p.`isdeleted`, 0) = 0
  AND NOT EXISTS (SELECT 1 FROM `acc_head` x WHERE x.`code` = '214001' AND IFNULL(x.`isdeleted`, 0) = 0)
LIMIT 1;

-- ربط الإعدادات الافتراضية للشيكات إن كانت فاضية
UPDATE `settings` s
SET s.`cheque_notes_recv_acc` = (
  SELECT a.`id` FROM `acc_head` a WHERE a.`code` = '127001' AND IFNULL(a.`isdeleted`, 0) = 0 LIMIT 1
)
WHERE s.`id` = 1
  AND (s.`cheque_notes_recv_acc` IS NULL OR s.`cheque_notes_recv_acc` = 0);

UPDATE `settings` s
SET s.`cheque_notes_pay_acc` = (
  SELECT a.`id` FROM `acc_head` a WHERE a.`code` = '214001' AND IFNULL(a.`isdeleted`, 0) = 0 LIMIT 1
)
WHERE s.`id` = 1
  AND (s.`cheque_notes_pay_acc` IS NULL OR s.`cheque_notes_pay_acc` = 0);

INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('notes_receivable.view', 'web', 'عرض أوراق القبض', 'basic', 'البيانات الأساسية', 'أوراق القبض', 'view', 205, NOW(), NOW()),
('notes_receivable.add', 'web', 'إضافة أوراق القبض', 'basic', 'البيانات الأساسية', 'أوراق القبض', 'add', 206, NOW(), NOW()),
('notes_receivable.edit', 'web', 'تعديل أوراق القبض', 'basic', 'البيانات الأساسية', 'أوراق القبض', 'edit', 207, NOW(), NOW()),
('notes_receivable.delete', 'web', 'حذف أوراق القبض', 'basic', 'البيانات الأساسية', 'أوراق القبض', 'delete', 208, NOW(), NOW()),
('notes_payable.view', 'web', 'عرض أوراق الدفع', 'basic', 'البيانات الأساسية', 'أوراق الدفع', 'view', 209, NOW(), NOW()),
('notes_payable.add', 'web', 'إضافة أوراق الدفع', 'basic', 'البيانات الأساسية', 'أوراق الدفع', 'add', 210, NOW(), NOW()),
('notes_payable.edit', 'web', 'تعديل أوراق الدفع', 'basic', 'البيانات الأساسية', 'أوراق الدفع', 'edit', 211, NOW(), NOW()),
('notes_payable.delete', 'web', 'حذف أوراق الدفع', 'basic', 'البيانات الأساسية', 'أوراق الدفع', 'delete', 212, NOW(), NOW());

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, 1
FROM `permissions` p
WHERE p.`name` IN (
    'notes_receivable.view', 'notes_receivable.add', 'notes_receivable.edit', 'notes_receivable.delete',
    'notes_payable.view', 'notes_payable.add', 'notes_payable.edit', 'notes_payable.delete'
)
AND p.`guard_name` = 'web'
AND EXISTS (SELECT 1 FROM `roles` WHERE `id` = 1);

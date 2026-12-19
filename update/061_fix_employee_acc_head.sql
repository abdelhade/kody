-- إصلاح حسابات الموظفين + ضمان ظهور صلاحيات الموظفين/الحضور للأدمن

-- 1) ربط parent_id بحساب كود 213 (بدل رقم ثابت قديم زي 35)
UPDATE `acc_head` c
INNER JOIN `acc_head` p ON p.`code` = '213' AND COALESCE(p.`isdeleted`, 0) = 0
SET c.`parent_id` = p.`id`
WHERE c.`code` LIKE '213%'
  AND c.`code` <> '213'
  AND COALESCE(c.`isdeleted`, 0) = 0
  AND (c.`parent_id` IS NULL OR c.`parent_id` = 0 OR c.`parent_id` <> p.`id`);

-- 2) إنشاء حساب محاسبي للموظفين اللي ملهمش حساب تحت 213
-- الكود: 213 + رقم الموظف بـ 4 خانات لتفادي التعارض مع الترقيم اليدوي 213001
INSERT INTO `acc_head` (`code`, `aname`, `is_basic`, `rentable`, `is_fund`, `parent_id`, `is_stock`, `secret`, `kind`, `isdeleted`)
SELECT
    CONCAT('213', LPAD(e.`id`, 4, '0')) AS `code`,
    -- aname عليه UNIQUE: لو الاسم موجود كحساب تاني (عميل مثلاً) نضيف لاحقة بدل ما التحديث يفشل
    IF(
        EXISTS (SELECT 1 FROM `acc_head` x WHERE x.`aname` = e.`name`),
        CONCAT(TRIM(e.`name`), ' (موظف)'),
        e.`name`
    ) AS `aname`,
    0, 0, 0,
    p.`id` AS `parent_id`,
    0, 0, 1, 0
FROM `employees` e
INNER JOIN `acc_head` p ON p.`code` = '213' AND COALESCE(p.`isdeleted`, 0) = 0
WHERE COALESCE(e.`isdeleted`, 0) = 0
  AND NOT EXISTS (
      SELECT 1 FROM `acc_head` a
      WHERE a.`aname` = e.`name`
        AND a.`code` LIKE '213%'
        AND a.`code` <> '213'
        AND COALESCE(a.`isdeleted`, 0) = 0
  )
  AND NOT EXISTS (
      SELECT 1 FROM `acc_head` a
      WHERE a.`code` = CONCAT('213', LPAD(e.`id`, 4, '0'))
  );

-- 3) تأكيد مسميات المجموعات في شاشة الأدوار (بعد 055)
UPDATE `permissions`
SET `group_key` = 'job_data', `group_name` = 'بيانات الوظائف', `updated_at` = NOW()
WHERE `guard_name` = 'web' AND (
  `name` LIKE 'employees.%'
  OR `name` LIKE 'jobs.%'
  OR `name` LIKE 'job_levels.%'
  OR `name` LIKE 'job_rules.%'
  OR `name` LIKE 'departments.%'
  OR `name` LIKE 'shifts.%'
  OR `name` LIKE 'hr_operations.%'
  OR `name` LIKE 'employee_operations.%'
);

UPDATE `permissions`
SET `group_name` = 'الحضور والانصراف', `updated_at` = NOW()
WHERE `guard_name` = 'web' AND `group_key` = 'payroll';

-- 4) دور الأدمن ياخد صلاحيات الموظفين / الموارد البشرية / الحضور لو ناقصة
INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, 1
FROM `permissions` p
WHERE p.`guard_name` = 'web'
  AND p.`group_key` IN ('job_data', 'tasks', 'payroll')
  AND EXISTS (SELECT 1 FROM `roles` WHERE `id` = 1);

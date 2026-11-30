-- إضافة صلاحية defaults.change للدور 28
-- تتيح لمستخدمي هذا الدور تغيير العميل/المورد/المخزن/الموظف في الفواتير
INSERT IGNORE INTO `role_has_permissions` (`role_id`, `permission_id`)
SELECT 28, `id` FROM `permissions` WHERE `name` = 'defaults.change';

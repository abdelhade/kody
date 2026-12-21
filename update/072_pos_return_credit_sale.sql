-- صلاحيات الكاشير: مردود كاشير + بيع آجل من الكاشير
INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('pos.return', 'web', 'مردود كاشير (مرتجع مبيعات من شاشة الكاشير)', 'pos', 'نقاط البيع', 'مردود كاشير (مرتجع مبيعات من شاشة الكاشير)', NULL, 1030, NOW(), NOW()),
('pos.credit_sale', 'web', 'بيع آجل من الكاشير', 'pos', 'نقاط البيع', 'بيع آجل من الكاشير', NULL, 1040, NOW(), NOW());

-- البيع الآجل: كان متاحاً أصلاً لكل من يستخدم الكاشير، فنمنحه لأدوار pos.use عشان التحديث ميغيّرش شغل حد
INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT cp.`id`, rp.`role_id`
FROM `role_has_permissions` rp
JOIN `permissions` up ON up.`id` = rp.`permission_id` AND up.`name` = 'pos.use' AND up.`guard_name` = 'web'
JOIN `permissions` cp ON cp.`name` = 'pos.credit_sale' AND cp.`guard_name` = 'web';

-- مردود كاشير: للأدمن (دور 1) ولأدوار مردود المبيعات الموجودة
INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT rp2.`id`, r.`id`
FROM `roles` r
JOIN `permissions` rp2 ON rp2.`name` = 'pos.return' AND rp2.`guard_name` = 'web'
WHERE r.`id` = 1;

INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT cp.`id`, rp.`role_id`
FROM `role_has_permissions` rp
JOIN `permissions` sp ON sp.`id` = rp.`permission_id` AND sp.`name` = 'sales_returns.add' AND sp.`guard_name` = 'web'
JOIN `permissions` cp ON cp.`name` = 'pos.return' AND cp.`guard_name` = 'web';

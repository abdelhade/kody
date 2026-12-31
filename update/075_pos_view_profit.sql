-- صلاحية عرض ربح الفاتورة في الكاشير
INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('pos.view_profit', 'web', 'عرض ربح الفاتورة في الكاشير', 'pos', 'نقاط البيع', 'عرض ربح الفاتورة في الكاشير', NULL, 1060, NOW(), NOW());

-- الأدمن (دور 1) دايماً
INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT dp.`id`, r.`id`
FROM `roles` r
JOIN `permissions` dp ON dp.`name` = 'pos.view_profit' AND dp.`guard_name` = 'web'
WHERE r.`id` = 1;

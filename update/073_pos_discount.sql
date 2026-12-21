-- صلاحية الخصم في الكاشير (خصم على الصنف وخصم على الفاتورة)
INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('pos.discount', 'web', 'خصم على الصنف أو الفاتورة من الكاشير', 'pos', 'نقاط البيع', 'خصم على الصنف أو الفاتورة من الكاشير', NULL, 1050, NOW(), NOW());

-- الخصم كان متاحاً أصلاً في أنواع كاشير تانية، فنمنحه لأدوار pos.use عشان التحديث ميغيّرش شغل حد
INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT dp.`id`, rp.`role_id`
FROM `role_has_permissions` rp
JOIN `permissions` up ON up.`id` = rp.`permission_id` AND up.`name` = 'pos.use' AND up.`guard_name` = 'web'
JOIN `permissions` dp ON dp.`name` = 'pos.discount' AND dp.`guard_name` = 'web';

-- الأدمن (دور 1) دايماً
INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT dp.`id`, r.`id`
FROM `roles` r
JOIN `permissions` dp ON dp.`name` = 'pos.discount' AND dp.`guard_name` = 'web'
WHERE r.`id` = 1;

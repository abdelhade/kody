-- 4 خيارات في الدور للتحكم في البيع بأقل من سعر التكلفة أو سعر الشراء الأخير
INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('sales.warn_below_cost', 'web', 'تنبيه البيع بأقل من سعر التكلفة', 'sales', 'المبيعات', 'تنبيه البيع بأقل من سعر التكلفة', NULL, 807, NOW(), NOW()),
('sales.block_below_cost', 'web', 'منع البيع بأقل من سعر التكلفة', 'sales', 'المبيعات', 'منع البيع بأقل من سعر التكلفة', NULL, 808, NOW(), NOW()),
('sales.warn_below_last_price', 'web', 'تنبيه البيع بأقل من سعر الشراء الأخير', 'sales', 'المبيعات', 'تنبيه البيع بأقل من سعر الشراء الأخير', NULL, 809, NOW(), NOW()),
('sales.block_below_last_price', 'web', 'منع البيع بأقل من سعر الشراء الأخير', 'sales', 'المبيعات', 'منع البيع بأقل من سعر الشراء الأخير', NULL, 810, NOW(), NOW());

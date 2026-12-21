-- صلاحيات تغيير السعر وتغيير القيمة في سطور الفواتير والكاشير
-- + إعداد: تغيير القيمة يؤثر على (السعر / الكمية) لفواتير المبيعات والمشتريات
INSERT IGNORE INTO `permissions` (`name`, `guard_name`, `label`, `group_key`, `group_name`, `entity_label`, `action`, `sort`, `created_at`, `updated_at`) VALUES
('invoices.change_price', 'web', 'تغيير سعر الصنف في فواتير البيع والكاشير', 'sales', 'المبيعات', 'تغيير سعر الصنف في فواتير البيع والكاشير', NULL, 805, NOW(), NOW()),
('invoices.change_value', 'web', 'تغيير قيمة السطر في الفواتير والكاشير', 'sales', 'المبيعات', 'تغيير قيمة السطر في الفواتير والكاشير', NULL, 806, NOW(), NOW());

-- افتراضياً لكل الأدوار عشان التحديث ميغيّرش شغل المستخدمين الحاليين
INSERT IGNORE INTO `role_has_permissions` (`permission_id`, `role_id`)
SELECT p.`id`, r.`id`
FROM `permissions` p
CROSS JOIN `roles` r
WHERE p.`name` IN ('invoices.change_price', 'invoices.change_value');

ALTER TABLE `settings`
  ADD COLUMN `sales_value_affects` ENUM('price','qty') NOT NULL DEFAULT 'price' COMMENT 'تغيير القيمة في فواتير المبيعات يؤثر على',
  ADD COLUMN `purchase_value_affects` ENUM('price','qty') NOT NULL DEFAULT 'price' COMMENT 'تغيير القيمة في فواتير المشتريات يؤثر على';

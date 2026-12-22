-- فهارس وحدات الأصناف وكود الصنف وتسريع توليد الباركود التلقائي مع آلاف الأصناف

ALTER TABLE `item_units`
  ADD INDEX `idx_item_units_barcode` (`unit_barcode`);

ALTER TABLE `item_units`
  ADD INDEX `idx_item_units_item` (`item_id`, `isdeleted`);

ALTER TABLE `myitems`
  ADD INDEX `idx_myitems_code` (`code`);

ALTER TABLE `myitems`
  DROP INDEX `idx_myitems_iname`;

ALTER TABLE `settings`
  ADD COLUMN `last_auto_barcode` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'آخر باركود رقمي لتسريع التوليد التلقائي';

ALTER TABLE `settings`
  ADD COLUMN `last_barcode_item_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'آخر معرف صنف تم فحص باركوده';

ALTER TABLE `settings`
  ADD COLUMN `last_barcode_unit_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'آخر معرف وحدة تم فحص باركودها';

ALTER TABLE `settings`
  ADD COLUMN `last_barcode_extra_id` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'آخر معرف باركود إضافي تم فحصه';

UPDATE `settings`
SET
  `last_auto_barcode` = GREATEST(
    COALESCE((SELECT MAX(CAST(`barcode` AS UNSIGNED)) FROM `myitems` WHERE `barcode` REGEXP '^[0-9]{1,18}$' AND COALESCE(`isdeleted`, 0) = 0), 0),
    COALESCE((SELECT MAX(CAST(iu.`unit_barcode` AS UNSIGNED)) FROM `item_units` iu INNER JOIN `myitems` m ON m.`id` = iu.`item_id` WHERE iu.`unit_barcode` REGEXP '^[0-9]{1,18}$' AND COALESCE(m.`isdeleted`, 0) = 0 AND COALESCE(iu.`isdeleted`, 0) = 0), 0),
    COALESCE((SELECT MAX(CAST(xb.`barcode` AS UNSIGNED)) FROM `barcodes` xb INNER JOIN `myitems` m ON m.`id` = xb.`item_id` WHERE xb.`barcode` REGEXP '^[0-9]{1,18}$' AND COALESCE(m.`isdeleted`, 0) = 0 AND COALESCE(xb.`isdeleted`, 0) = 0), 0)
  ),
  `last_barcode_item_id` = COALESCE((SELECT MAX(`id`) FROM `myitems`), 0),
  `last_barcode_unit_id` = COALESCE((SELECT MAX(`id`) FROM `item_units`), 0),
  `last_barcode_extra_id` = COALESCE((SELECT MAX(`id`) FROM `barcodes`), 0);

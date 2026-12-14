-- باركودات زيادة لكل وحدة صنف

CREATE TABLE IF NOT EXISTS `barcodes` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `item_id` INT(11) NOT NULL,
  `item_unit_id` INT(11) NOT NULL DEFAULT 0 COMMENT 'وحدة الصنف',
  `barcode` VARCHAR(25) NOT NULL,
  `isdeleted` TINYINT(1) DEFAULT 0,
  `tenant` INT(11) DEFAULT 0,
  `branch` INT(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `barcode` (`barcode`),
  KEY `idx_barcodes_item` (`item_id`),
  KEY `idx_barcodes_unit` (`item_unit_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE `barcodes`
  MODIFY `id` INT(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `barcodes`
  ADD COLUMN `item_unit_id` INT(11) NOT NULL DEFAULT 0 COMMENT 'وحدة الصنف' AFTER `item_id`;

ALTER TABLE `barcodes`
  ADD KEY `idx_barcodes_item` (`item_id`);

ALTER TABLE `barcodes`
  ADD KEY `idx_barcodes_unit` (`item_unit_id`);

UPDATE `barcodes` b
INNER JOIN `item_units` iu
  ON iu.item_id = b.item_id
 AND ABS(iu.u_val - 1) < 0.0001
SET b.item_unit_id = iu.id
WHERE b.item_unit_id = 0;

-- التصنيع من شيفت: كمية المنتج المصنّع في الشيفت، ورقم الشيفت رقم التشغيلة

ALTER TABLE `settings`
  ADD COLUMN `mfg_shift_batch` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'ربط التصنيع بالشيفت وتسجيل رقمه كتشغيلة';

CREATE TABLE IF NOT EXISTS `item_batches` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `store_id` int(11) NOT NULL DEFAULT 0,
  `batch_no` varchar(50) NOT NULL COMMENT 'رقم الشيفت',
  `qty` double NOT NULL DEFAULT 0,
  `order_id` int(11) NOT NULL COMMENT 'ot_head.id',
  `pro_date` date DEFAULT NULL,
  `isdeleted` tinyint(1) NOT NULL DEFAULT 0,
  `crtime` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_item_batches_item` (`item_id`),
  KEY `idx_item_batches_batch` (`batch_no`),
  KEY `idx_item_batches_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

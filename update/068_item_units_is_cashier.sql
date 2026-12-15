-- تمييز وحدة كاشير للظهور كأزرار لمس في كاشير السوبر ماركت

ALTER TABLE `item_units`
  ADD COLUMN `is_cashier` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'وحدة كاشير — تظهر في جانب سوبر ماركت' AFTER `price3`;

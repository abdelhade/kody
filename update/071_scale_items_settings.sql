-- إعدادات أصناف الميزان: باركود الميزان = [الرقم الثابت][رقم الصنف][الكمية]
-- الافتراضي بيطابق شكل الباركود القديم في pos_config.json (200 + 4 أرقام صنف + 5 أرقام كمية ÷ 1000)
ALTER TABLE `settings`
  ADD COLUMN `scale_enabled`     TINYINT(1)   NOT NULL DEFAULT 0      COMMENT 'استخدام أصناف الميزان',
  ADD COLUMN `scale_prefix`      VARCHAR(10)  NOT NULL DEFAULT '200'  COMMENT 'الرقم الثابت في بداية باركود الميزان',
  ADD COLUMN `scale_code_digits` TINYINT      NOT NULL DEFAULT 4      COMMENT 'عدد أرقام الصنف في باركود الميزان',
  ADD COLUMN `scale_qty_digits`  TINYINT      NOT NULL DEFAULT 5      COMMENT 'عدد أرقام الكمية في باركود الميزان',
  ADD COLUMN `scale_qty_divisor` INT          NOT NULL DEFAULT 1000   COMMENT 'قسمة رقم الكمية (1000 = جرام إلى كيلو)',
  ADD COLUMN `scale_from`        INT          NOT NULL DEFAULT 1000   COMMENT 'بداية مدى باركودات الميزان',
  ADD COLUMN `scale_to`          INT          NOT NULL DEFAULT 1999   COMMENT 'نهاية مدى باركودات الميزان';

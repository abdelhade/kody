-- تحسين أداء نقاط البيع والعمليات عند كثرة البيانات
-- تسريع العرض والبحث والحفظ وتقفيل الشيفتات

-- 1. فهارس جدول رأس العمليات (ot_head)
ALTER TABLE `ot_head`
  ADD INDEX `idx_ot_head_type_del_id` (`pro_tybe`, `isdeleted`, `id`);

ALTER TABLE `ot_head`
  ADD INDEX `idx_ot_head_type_pro_id` (`pro_tybe`, `pro_id`);

ALTER TABLE `ot_head`
  ADD INDEX `idx_ot_head_op2` (`op2`);

ALTER TABLE `ot_head`
  ADD INDEX `idx_ot_head_shift_del` (`shift_id`, `isdeleted`);

ALTER TABLE `ot_head`
  ADD INDEX `idx_ot_head_user_shift_del` (`user`, `shift_id`, `isdeleted`);

-- 2. فهارس جدول تفاصيل الفواتير (fat_details)
ALTER TABLE `fat_details`
  ADD INDEX `idx_fat_details_fatid` (`fatid`, `isdeleted`);

ALTER TABLE `fat_details`
  ADD INDEX `idx_fat_details_pro_id` (`pro_id`, `isdeleted`);

ALTER TABLE `fat_details`
  ADD INDEX `idx_fat_details_item_store` (`item_id`, `det_store`, `isdeleted`);

ALTER TABLE `fat_details`
  ADD INDEX `idx_fat_details_item_del` (`item_id`, `isdeleted`);

-- 3. فهارس قيود اليومية (journal_heads & journal_entries)
ALTER TABLE `journal_heads`
  ADD INDEX `idx_journal_heads_op_id` (`op_id`, `pro_tybe`, `isdeleted`);

ALTER TABLE `journal_heads`
  ADD INDEX `idx_journal_heads_op2` (`op2`, `isdeleted`);

ALTER TABLE `journal_entries`
  ADD INDEX `idx_journal_entries_op_id` (`op_id`);

ALTER TABLE `journal_entries`
  ADD INDEX `idx_journal_entries_op2` (`op2`);

-- 4. فهارس صور الأصناف
ALTER TABLE `imgs`
  ADD INDEX `idx_imgs_itemid` (`itemid`);

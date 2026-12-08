-- حفظ الفواتير كان بيعمل SELECT MAX(journal_id) FROM journal_heads (مسح كامل للجدول) أكتر من مرة،
-- و trigger قبل إضافة كل سطر قيد كان بيجمع كل قيود الحساب من الأول.
-- الرصيد دلوقتي بيزيد بقيمة القيد الجديد بس؛ التعديل والحذف لسه بيعيدوا الحساب الكامل.

ALTER TABLE `journal_heads`
  ADD KEY `idx_journal_heads_journal_id` (`journal_id`);

-- ضبط الأرصدة مرة واحدة قبل ما الإضافة تبقى تراكمية
UPDATE `acc_head` h
JOIN (
    SELECT account_id, SUM(debit) - SUM(credit) AS s
    FROM journal_entries
    WHERE isdeleted = 0
    GROUP BY account_id
) j ON j.account_id = h.id
SET h.balance = j.s;

DROP TRIGGER IF EXISTS `balance_after_insert`;

DROP TRIGGER IF EXISTS `update_all_ins`;

DELIMITER //

CREATE TRIGGER `update_all_ins` AFTER INSERT ON `journal_entries` FOR EACH ROW BEGIN
    IF NEW.isdeleted = 0 THEN
        UPDATE acc_head
        SET balance = COALESCE(balance, 0) + NEW.debit - NEW.credit
        WHERE id = NEW.account_id;
    END IF;
END //

DELIMITER ;

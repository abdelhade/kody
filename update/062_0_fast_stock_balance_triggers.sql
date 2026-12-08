-- triggers أرصدة الأصناف (myitems.itmqty) والحسابات (acc_head.balance) كانت بتعمل SUM على كل حركات
-- الصنف/الحساب مع أي تعديل في السطر — حتى تعديل profit أو cost_price — فـ 062/063 وإعادة احتساب
-- التكاليف كانوا بياخدوا ساعات، وكل حفظ فاتورة بيستنى مئات الملي ثانية لكل سطر.
-- الرقم 062_0 عشان يتنفذ قبل 062/063 في القواعد اللي لسه متطبقش عليها.
-- نفس الأرصدة بالظبط: إعادة الحساب بتحصل بس لما عمود بيأثر في الرصيد يتغير، والـ index بيغطي الـ SUM.

ALTER TABLE `fat_details`
  ADD KEY `idx_fd_item_qty` (`item_id`, `isdeleted`, `qty_in`, `qty_out`);

ALTER TABLE `journal_entries`
  ADD KEY `idx_je_acc_balance` (`account_id`, `isdeleted`, `debit`, `credit`);

DROP TRIGGER IF EXISTS `update_after_update`;

DELIMITER //

CREATE TRIGGER `update_after_update` AFTER UPDATE ON `fat_details` FOR EACH ROW BEGIN
    IF NOT (OLD.qty_in <=> NEW.qty_in
            AND OLD.qty_out <=> NEW.qty_out
            AND OLD.isdeleted <=> NEW.isdeleted
            AND OLD.item_id <=> NEW.item_id) THEN
        UPDATE myitems
        SET itmqty = (
            SELECT COALESCE(SUM(qty_in), 0) - COALESCE(SUM(qty_out), 0)
            FROM fat_details
            WHERE item_id = NEW.item_id AND isdeleted = 0
        )
        WHERE id = NEW.item_id AND isdeleted = 0;

        IF NOT (OLD.item_id <=> NEW.item_id) THEN
            UPDATE myitems
            SET itmqty = (
                SELECT COALESCE(SUM(qty_in), 0) - COALESCE(SUM(qty_out), 0)
                FROM fat_details
                WHERE item_id = OLD.item_id AND isdeleted = 0
            )
            WHERE id = OLD.item_id AND isdeleted = 0;
        END IF;
    END IF;
END //

DELIMITER ;

DROP TRIGGER IF EXISTS `balance_after_update`;

DELIMITER //

CREATE TRIGGER `balance_after_update` AFTER UPDATE ON `journal_entries` FOR EACH ROW BEGIN
    IF NOT (OLD.debit <=> NEW.debit
            AND OLD.credit <=> NEW.credit
            AND OLD.isdeleted <=> NEW.isdeleted
            AND OLD.account_id <=> NEW.account_id) THEN
        UPDATE acc_head
        SET balance = (
            SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
            FROM journal_entries
            WHERE account_id = NEW.account_id AND isdeleted = 0
        )
        WHERE id = NEW.account_id;

        IF NOT (OLD.account_id <=> NEW.account_id) THEN
            UPDATE acc_head
            SET balance = (
                SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
                FROM journal_entries
                WHERE account_id = OLD.account_id AND isdeleted = 0
            )
            WHERE id = OLD.account_id;
        END IF;
    END IF;
END //

DELIMITER ;

DROP TRIGGER IF EXISTS `update_all_ins`;

DELIMITER //

CREATE TRIGGER `update_all_ins` AFTER INSERT ON `journal_entries` FOR EACH ROW BEGIN
    UPDATE acc_head
    SET balance = balance + NEW.debit - NEW.credit
    WHERE id = NEW.account_id;
END //

DELIMITER ;

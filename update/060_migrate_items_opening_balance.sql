-- ترحيل الأرصدة الافتتاحية القديمة للأصناف (myitems.itmqty بدون حركة في fat_details)
-- ينشئ مستند رصيد افتتاحي مخازن (ot_head + fat_details بـ pro_tybe = 14)
-- وينشئ القيد المحاسبي المقابل (مدين: المخزن / دائن: الحساب المقابل 2211)
-- ثم يعيد حساب متوسط التكلفة والأرباح عند وجود أصناف مرحّلة.

DELIMITER //

DROP PROCEDURE IF EXISTS sp_tmp_migrate_items_opening_balance //

CREATE PROCEDURE sp_tmp_migrate_items_opening_balance()
BEGIN
    DECLARE v_existing_head INT DEFAULT 0;
    DECLARE v_cnt INT DEFAULT 0;
    DECLARE v_store_id INT DEFAULT 0;
    DECLARE v_contra_id INT DEFAULT 0;
    DECLARE v_open_date DATE;
    DECLARE v_pro_id INT DEFAULT 1;
    DECLARE v_op_id INT DEFAULT 0;
    DECLARE v_total_val DECIMAL(18, 2) DEFAULT 0.00;
    DECLARE v_j_num INT DEFAULT 1;
    DECLARE v_jh_id INT DEFAULT 0;
    DECLARE v_j_amt INT DEFAULT 0;
    DECLARE v_abs_amt INT DEFAULT 0;
    DECLARE v_debit_acc INT DEFAULT 0;
    DECLARE v_credit_acc INT DEFAULT 0;

    -- لو يوجد مستند أرصدة افتتاحية مخازن مسجل بالفعل لا نكرر الترحيل
    SELECT COALESCE(MAX(id), 0) INTO v_existing_head
    FROM ot_head
    WHERE pro_tybe = 14
      AND COALESCE(isdeleted, 0) = 0
      AND info IN ('رصيد افتتاحي مخازن', 'أرصدة افتتاحية مخازن (قفل مدة)');

    IF v_existing_head = 0 THEN
        DROP TEMPORARY TABLE IF EXISTS tmp_legacy_open_items;
        CREATE TEMPORARY TABLE tmp_legacy_open_items (
            item_id INT PRIMARY KEY,
            diff_qty DECIMAL(14, 3) NOT NULL,
            unit_cost DECIMAL(14, 4) NOT NULL,
            line_val DECIMAL(18, 4) NOT NULL
        ) ENGINE = MEMORY;

        -- الفرق بين الرصيد المخزّن في myitems وصافي الحركات المسجلة في fat_details
        INSERT INTO tmp_legacy_open_items (item_id, diff_qty, unit_cost, line_val)
        SELECT
            m.id,
            ROUND(COALESCE(m.itmqty, 0) - COALESCE(SUM(
                CASE
                    WHEN COALESCE(d.isdeleted, 0) = 0 AND COALESCE(o.isdeleted, 0) = 0
                    THEN COALESCE(d.qty_in, 0) - COALESCE(d.qty_out, 0)
                    ELSE 0
                END
            ), 0), 3) AS diff_qty,
            GREATEST(0, COALESCE(m.cost_price, 0)) AS unit_cost,
            ROUND(
                (COALESCE(m.itmqty, 0) - COALESCE(SUM(
                    CASE
                        WHEN COALESCE(d.isdeleted, 0) = 0 AND COALESCE(o.isdeleted, 0) = 0
                        THEN COALESCE(d.qty_in, 0) - COALESCE(d.qty_out, 0)
                        ELSE 0
                    END
                ), 0)) * GREATEST(0, COALESCE(m.cost_price, 0)),
                4
            ) AS line_val
        FROM myitems m
        LEFT JOIN fat_details d ON d.item_id = m.id
        LEFT JOIN ot_head o ON o.id = COALESCE(NULLIF(d.pro_id, 0), d.fatid)
        WHERE COALESCE(m.isdeleted, 0) = 0
        GROUP BY m.id
        HAVING ABS(diff_qty) > 0.001;

        SELECT COUNT(*), COALESCE(ROUND(SUM(line_val), 2), 0.00)
        INTO v_cnt, v_total_val
        FROM tmp_legacy_open_items;

        IF v_cnt > 0 THEN
            SELECT COALESCE(MIN(id), 0) INTO v_store_id
            FROM acc_head
            WHERE is_stock = 1 AND COALESCE(isdeleted, 0) = 0;

            SELECT COALESCE(
                (SELECT id FROM acc_head WHERE code = '2211' AND is_basic = 0 AND COALESCE(isdeleted, 0) = 0 ORDER BY id ASC LIMIT 1),
                (SELECT id FROM acc_head WHERE code LIKE '22%' AND is_basic = 0 AND COALESCE(isdeleted, 0) = 0 ORDER BY id ASC LIMIT 1),
                (SELECT id FROM acc_head WHERE is_basic = 0 AND COALESCE(isdeleted, 0) = 0 ORDER BY id ASC LIMIT 1),
                0
            ) INTO v_contra_id;

            IF v_store_id > 0 AND v_contra_id > 0 THEN
                SELECT COALESCE(DATE_SUB(MIN(pro_date), INTERVAL 1 DAY), CURDATE())
                INTO v_open_date
                FROM ot_head
                WHERE COALESCE(isdeleted, 0) = 0
                  AND pro_date IS NOT NULL
                  AND pro_date > '0000-00-00'
                  AND pro_tybe != 14;

                SELECT COALESCE(MAX(pro_id), 0) + 1 INTO v_pro_id
                FROM ot_head
                WHERE pro_tybe = 14;

                INSERT INTO ot_head (
                    pro_id, pro_tybe, is_stock, is_finance, is_journal, journal_tybe,
                    info, pro_date, store_id, emp_id, acc1, acc2,
                    pro_value, fat_total, fat_net, user, isdeleted
                ) VALUES (
                    v_pro_id, 14, 1, 1, 1, 14,
                    'رصيد افتتاحي مخازن', v_open_date, v_store_id, 0, v_store_id, v_contra_id,
                    v_total_val, v_total_val, v_total_val, 1, 0
                );
                SET v_op_id = LAST_INSERT_ID();

                INSERT INTO fat_details (
                    pro_tybe, fat_tybe, det_store, pro_id, fatid, item_id, u_val,
                    qty_in, qty_out, doc_qty, price, cost_price, discount, disc_pct,
                    det_value, profit, crtime, isdeleted
                )
                SELECT
                    14, 14, v_store_id, v_op_id, v_op_id, item_id, 1,
                    CASE WHEN diff_qty > 0 THEN diff_qty ELSE 0 END,
                    CASE WHEN diff_qty < 0 THEN ABS(diff_qty) ELSE 0 END,
                    0, unit_cost, unit_cost, 0, 0,
                    line_val, 0, CONCAT(v_open_date, ' 00:00:00'), 0
                FROM tmp_legacy_open_items;

                SET v_j_amt = ROUND(v_total_val);
                IF v_j_amt != 0 THEN
                    SET v_abs_amt = ABS(v_j_amt);
                    SET v_debit_acc = IF(v_j_amt > 0, v_store_id, v_contra_id);
                    SET v_credit_acc = IF(v_j_amt > 0, v_contra_id, v_store_id);

                    SELECT COALESCE(MAX(journal_id), 0) + 1 INTO v_j_num FROM journal_heads;

                    INSERT INTO journal_heads (
                        journal_id, op_id, pro_tybe, total, jdate, details, user, op2, isdeleted
                    ) VALUES (
                        v_j_num, v_op_id, 14, v_abs_amt, v_open_date, 'قيد الأرصدة الافتتاحية للمخازن', 1, v_op_id, 0
                    );
                    SET v_jh_id = LAST_INSERT_ID();

                    INSERT INTO journal_entries (
                        journal_id, account_id, debit, credit, tybe, info, op_id, op2, isdeleted
                    ) VALUES
                        (v_jh_id, v_debit_acc,  v_abs_amt, 0, 0, 'رصيد أول المدة للمخازن', v_op_id, v_op_id, 0),
                        (v_jh_id, v_credit_acc, 0, v_abs_amt, 1, 'رصيد أول المدة للمخازن', v_op_id, v_op_id, 0);

                    UPDATE acc_head
                    SET balance = (
                        SELECT COALESCE(SUM(debit) - SUM(credit), 0)
                        FROM journal_entries
                        WHERE account_id = acc_head.id AND isdeleted = 0
                    )
                    WHERE id IN (v_store_id, v_contra_id);
                END IF;

                IF EXISTS (
                    SELECT 1 FROM information_schema.ROUTINES
                    WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_recalculate_costs'
                ) THEN
                    CALL sp_recalculate_costs();
                END IF;
            END IF;
        END IF;

        DROP TEMPORARY TABLE IF EXISTS tmp_legacy_open_items;
    END IF;
END //

DELIMITER ;

CALL sp_tmp_migrate_items_opening_balance();
DROP PROCEDURE IF EXISTS sp_tmp_migrate_items_opening_balance;

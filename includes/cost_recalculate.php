<?php
/**
 * تثبيت الإجراء المخزن sp_recalculate_costs من ملف SQL إذا لم يكن موجوداً أو تغيّر الملف
 *
 * @param mysqli $conn
 * @return void
 */
function ensureRecostProcedure(mysqli $conn): void {
    $checkCol = $conn->query("SHOW COLUMNS FROM myitems LIKE 'manual_price_edit'");
    if ($checkCol && $checkCol->num_rows === 0) {
        $conn->query("ALTER TABLE myitems ADD COLUMN manual_price_edit TINYINT(1) DEFAULT 0");
    }

    $spFile = __DIR__ . '/../db/sp_recalculate_costs.sql';
    if (!file_exists($spFile)) {
        return;
    }

    $sql  = file_get_contents($spFile);
    $hash = md5($sql);

    // بصمة الملف تُخزَّن في تعليق الإجراء لإعادة التثبيت تلقائياً عند تعديل الملف
    $res = $conn->query(
        "SELECT ROUTINE_COMMENT FROM information_schema.ROUTINES
         WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME = 'sp_recalculate_costs'"
    );
    $row = $res ? $res->fetch_assoc() : null;
    if ($row && $row['ROUTINE_COMMENT'] === $hash) {
        return;
    }

    $sql   = preg_replace('/DELIMITER\s+[^\r\n]+/i', '', $sql);
    $parts = explode('//', $sql);
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '' && !$conn->query($p)) {
            throw new RuntimeException("Install failed: " . $conn->error);
        }
    }
    $conn->query("ALTER PROCEDURE sp_recalculate_costs COMMENT '" . $hash . "'");
}

/**
 * فرق كمية على كارت الصنف من غير مستند رصيد افتتاحي مخازن.
 * إعادة حساب التكلفة تعيد بناء itmqty من الحركات فقط، فلو اشتغلت قبل حفظ
 * الافتتاحي من الصفحة تضيع الكمية القديمة.
 *
 * @param mysqli $conn
 * @return bool
 */
function hasPendingLegacyOpeningMigration(mysqli $conn): bool {
    $hasOpeningDoc = $conn->query(
        "SELECT 1 FROM ot_head
         WHERE pro_tybe = 14
           AND COALESCE(isdeleted, 0) = 0
           AND info IN ('رصيد افتتاحي مخازن', 'أرصدة افتتاحية مخازن (قفل مدة)')
         LIMIT 1"
    );
    if ($hasOpeningDoc && $hasOpeningDoc->num_rows > 0) {
        return false;
    }

    $diffRes = $conn->query(
        "SELECT 1
         FROM myitems m
         LEFT JOIN fat_details d ON d.item_id = m.id
         LEFT JOIN ot_head o ON o.id = COALESCE(NULLIF(d.pro_id, 0), d.fatid)
         WHERE COALESCE(m.isdeleted, 0) = 0
         GROUP BY m.id
         HAVING ABS(MAX(COALESCE(m.itmqty, 0)) - COALESCE(SUM(
             CASE
                 WHEN COALESCE(d.isdeleted, 0) = 0 AND COALESCE(o.isdeleted, 0) = 0
                 THEN COALESCE(d.qty_in, 0) - COALESCE(d.qty_out, 0)
                 ELSE 0
             END
         ), 0)) > 0.001
         LIMIT 1"
    );

    return $diffRes && $diffRes->num_rows > 0;
}

/**
 * دالة إعادة حساب متوسط التكلفة والأرباح لجميع الأصناف والفواتير
 *
 * @param mysqli $conn
 * @param bool $rebuildCostJournals لو true يعيد بناء قيود تكلفة المبيعات من cost_price بعد الحساب
 * @return bool
 */
function recalculateAverageCosts(mysqli $conn, bool $rebuildCostJournals = false): bool {
    try {
        if (hasPendingLegacyOpeningMigration($conn)) {
            error_log('Recost skipped: legacy item qty has no opening document yet; save it from items_start_balance.php first');
            return false;
        }

        ensureRecostProcedure($conn);

        if (!$conn->query("CALL sp_recalculate_costs()")) {
            throw new RuntimeException("Call failed: " . $conn->error);
        }

        // تنظيف أي نتائج إضافية ناتجة عن الإجراء المخزن (Stored Procedure)
        while ($conn->more_results() && $conn->next_result()) {
            $extra = $conn->use_result();
            if ($extra instanceof mysqli_result) {
                $extra->free();
            }
        }

        if ($rebuildCostJournals) {
            require_once __DIR__ . '/../classes/InvoiceProcessor.php';
            if (InvoiceProcessor::resolveCostOfSalesAccountId($conn) > 0) {
                InvoiceProcessor::rebuildAllCostOfSalesJournals($conn);
            }
        }

        return true;
    } catch (Throwable $e) {
        error_log("Recost Error: " . $e->getMessage());
        return false;
    }
}

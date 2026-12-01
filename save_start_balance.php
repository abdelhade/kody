<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['login'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'غير مصرح — يرجى تسجيل الدخول'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/includes/connect.php';
require_once __DIR__ . '/classes/InvoiceProcessor.php';
require_once __DIR__ . '/classes/UserDefaults.php';

Can::authorize('items.opening_balance');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'طلب غير صحيح'], JSON_UNESCAPED_UNICODE);
    exit;
}

const STOCK_OPENING_INFO = 'رصيد افتتاحي مخازن';
const STOCK_OPENING_CLOSE_INFO = 'أرصدة افتتاحية مخازن (قفل مدة)';
const STOCK_OPENING_JOURNAL_DETAILS = 'قيد الأرصدة الافتتاحية للمخازن';

$new_qty = [];
$new_price = [];
$storeId = 0;
$contraAccId = 0;
$openingDate = '';

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '', true);
if (is_array($payload) && isset($payload['lines']) && is_array($payload['lines'])) {
    foreach ($payload['lines'] as $line) {
        if (!is_array($line)) {
            continue;
        }
        $itemId = (int) ($line['id'] ?? 0);
        if ($itemId < 1) {
            continue;
        }
        $new_qty[$itemId] = $line['qty'] ?? 0;
        $new_price[$itemId] = $line['price'] ?? 0;
    }
    $storeId = (int) ($payload['store_id'] ?? 0);
    $contraAccId = (int) ($payload['contra_acc_id'] ?? 0);
    $openingDate = trim((string) ($payload['opening_date'] ?? ''));
} else {
    $new_qty = $_POST['new_qty'] ?? [];
    $new_price = $_POST['new_price'] ?? [];
    $storeId = isset($_POST['store_id']) ? (int) $_POST['store_id'] : 0;
    $contraAccId = isset($_POST['contra_acc_id']) ? (int) $_POST['contra_acc_id'] : 0;
    $openingDate = trim((string) ($_POST['opening_date'] ?? ''));
}

if (!is_array($new_qty) || empty($new_qty)) {
    echo json_encode(['success' => false, 'message' => 'لا توجد بيانات للحفظ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$itemCountRes = $conn->query('SELECT COUNT(*) AS c FROM myitems WHERE COALESCE(isdeleted, 0) = 0');
$itemCountRow = $itemCountRes ? $itemCountRes->fetch_assoc() : null;
$totalItems = (int) ($itemCountRow['c'] ?? 0);
if ($totalItems > 0 && count($new_qty) < $totalItems) {
    echo json_encode([
        'success' => false,
        'message' => 'لم تصل كل الأصناف (' . count($new_qty) . ' من ' . $totalItems . '). أعد تحميل الصفحة ثم احفظ من غير فلتر بحث حتى لا يتغير رصيد باقي الأصناف.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$storeFields = ['store_id' => (string) $storeId];
UserDefaults::enforce($conn, $storeFields, ['store_id' => 'store']);
$storeId = (int) $storeFields['store_id'];

// التحقق من المخزن
if ($storeId <= 0) {
    $sr = $conn->query('SELECT id FROM acc_head WHERE is_stock = 1 AND isdeleted = 0 ORDER BY id ASC LIMIT 1');
    $storeId = $sr && ($sRow = $sr->fetch_assoc()) ? (int) $sRow['id'] : 0;
}
$stmtStore = $conn->prepare('SELECT id FROM acc_head WHERE id = ? AND is_stock = 1 AND isdeleted = 0 LIMIT 1');
$stmtStore->bind_param('i', $storeId);
$stmtStore->execute();
if (!$stmtStore->get_result()->fetch_assoc()) {
    $stmtStore->close();
    echo json_encode(['success' => false, 'message' => 'المخزن المحدد غير صالح'], JSON_UNESCAPED_UNICODE);
    exit;
}
$stmtStore->close();

// التحقق من الحساب المقابل (افتراضياً المالك / الشريك الرئيسي 2211)
if ($contraAccId <= 0) {
    $cr = $conn->query("SELECT id FROM acc_head WHERE code = '2211' AND is_basic = 0 AND isdeleted = 0 LIMIT 1");
    $contraAccId = $cr && ($cRow = $cr->fetch_assoc()) ? (int) $cRow['id'] : 0;
}
$stmtContra = $conn->prepare('SELECT id FROM acc_head WHERE id = ? AND is_basic = 0 AND isdeleted = 0 LIMIT 1');
$stmtContra->bind_param('i', $contraAccId);
$stmtContra->execute();
if (!$stmtContra->get_result()->fetch_assoc()) {
    $stmtContra->close();
    echo json_encode(['success' => false, 'message' => 'الحساب المقابل للقيد غير صالح'], JSON_UNESCAPED_UNICODE);
    exit;
}
$stmtContra->close();

$userId = isset($_SESSION['userid']) ? (int) $_SESSION['userid'] : 1;

// تاريخ أول المدة: اليوم السابق لأول حركة ليست رصيدًا افتتاحيًا للمخازن
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $openingDate)) {
    $infoForDate = STOCK_OPENING_INFO;
    $infoCloseForDate = STOCK_OPENING_CLOSE_INFO;
    $dateStmt = $conn->prepare(
        "SELECT MIN(pro_date) AS first_date
         FROM ot_head
         WHERE COALESCE(isdeleted, 0) = 0
           AND pro_date IS NOT NULL
           AND pro_date > '0000-00-00'
           AND NOT (pro_tybe = 14 AND info IN (?, ?))"
    );
    $dateStmt->bind_param('ss', $infoForDate, $infoCloseForDate);
    $dateStmt->execute();
    $dateRow = $dateStmt->get_result()->fetch_assoc();
    $dateStmt->close();
    $openingDate = !empty($dateRow['first_date'])
        ? date('Y-m-d', strtotime($dateRow['first_date'] . ' -1 day'))
        : date('Y-m-d');
}
$openingCrtime = $openingDate . ' 00:00:00';

$conn->begin_transaction();

try {
    // 1. البحث عن مستند الأرصدة الافتتاحية للمخازن أو إنشاؤه (pro_tybe = 14)
    $stmtFindHead = $conn->prepare(
        "SELECT id, store_id, acc2 FROM ot_head
         WHERE pro_tybe = 14 AND isdeleted = 0 AND info IN (?, ?)
         ORDER BY id ASC LIMIT 1"
    );
    $infoMain = STOCK_OPENING_INFO;
    $infoClose = STOCK_OPENING_CLOSE_INFO;
    $stmtFindHead->bind_param('ss', $infoMain, $infoClose);
    $stmtFindHead->execute();
    $existingHead = $stmtFindHead->get_result()->fetch_assoc();
    $stmtFindHead->close();

    $oldStoreId = (int) ($existingHead['store_id'] ?? 0);
    $oldContraId = (int) ($existingHead['acc2'] ?? 0);

    if ($existingHead) {
        $opId = (int) $existingHead['id'];
    } else {
        $proId = InvoiceProcessor::getNextInvoiceNumber($conn, 14);
        $stmtNewHead = $conn->prepare(
            "INSERT INTO ot_head (
                pro_id, pro_tybe, is_stock, is_finance, is_journal, journal_tybe,
                info, pro_date, store_id, emp_id, acc1, acc2, pro_value, fat_total, fat_net, user, isdeleted
            ) VALUES (?, 14, 1, 1, 1, 14, ?, ?, ?, 0, ?, ?, 0, 0, 0, ?, 0)"
        );
        $stmtNewHead->bind_param('issiiii', $proId, $infoMain, $openingDate, $storeId, $storeId, $contraAccId, $userId);
        if (!$stmtNewHead->execute()) {
            throw new Exception('فشل إنشاء مستند الأرصدة الافتتاحية: ' . $stmtNewHead->error);
        }
        $opId = (int) $conn->insert_id;
        $stmtNewHead->close();
    }

    // صافي الحركات غير الافتتاحية. الكمية المحفوظة في الصفحة هي الرصيد المطلوب،
    // فسطر الافتتاح = الرصيد المطلوب − باقي الحركات حتى لا يتضاعف رصيد الكارت.
    $otherNet = [];
    $netStmt = $conn->prepare(
        "SELECT d.item_id,
                COALESCE(SUM(
                    CASE
                        WHEN COALESCE(d.isdeleted, 0) = 0
                         AND COALESCE(o.isdeleted, 0) = 0
                         AND COALESCE(NULLIF(d.pro_id, 0), d.fatid, 0) <> ?
                        THEN COALESCE(d.qty_in, 0) - COALESCE(d.qty_out, 0)
                        ELSE 0
                    END
                ), 0) AS net
         FROM fat_details d
         LEFT JOIN ot_head o ON o.id = COALESCE(NULLIF(d.pro_id, 0), d.fatid)
         GROUP BY d.item_id"
    );
    $netStmt->bind_param('i', $opId);
    $netStmt->execute();
    $netRes = $netStmt->get_result();
    while ($netRow = $netRes->fetch_assoc()) {
        $otherNet[(int) $netRow['item_id']] = (float) $netRow['net'];
    }
    $netStmt->close();

    // 2. حذف تفاصيل الافتتاحي السابقة (soft-delete) وإدخال البنود الجديدة في fat_details
    $stmtSoftDelDet = $conn->prepare('UPDATE fat_details SET isdeleted = 1 WHERE (fatid = ? OR pro_id = ?) AND isdeleted = 0');
    $stmtSoftDelDet->bind_param('ii', $opId, $opId);
    $stmtSoftDelDet->execute();
    $stmtSoftDelDet->close();

    $stmtValidItem = $conn->prepare('SELECT id, cost_price FROM myitems WHERE id = ? AND isdeleted = 0 LIMIT 1');
    $stmtInsertDet = $conn->prepare(
        "INSERT INTO fat_details (
            pro_tybe, fat_tybe, det_store, pro_id, fatid, item_id, u_val,
            qty_in, qty_out, doc_qty, price, cost_price, discount, disc_pct, det_value, profit, crtime, isdeleted
        ) VALUES (14, 14, ?, ?, ?, ?, 1, ?, ?, 0, ?, ?, 0, 0, ?, 0, ?, 0)"
    );
    $stmtSyncItem = $conn->prepare(
        "UPDATE myitems m
         SET m.itmqty = (
             SELECT COALESCE(SUM(CASE WHEN COALESCE(d.isdeleted, 0) = 0 AND COALESCE(o.isdeleted, 0) = 0
                                      THEN COALESCE(d.qty_in, 0) - COALESCE(d.qty_out, 0)
                                      ELSE 0 END), 0)
             FROM fat_details d
             LEFT JOIN ot_head o ON o.id = COALESCE(NULLIF(d.pro_id, 0), d.fatid)
             WHERE d.item_id = m.id
         )
         WHERE m.id = ?"
    );
    $stmtSetItemCost = $conn->prepare('UPDATE myitems SET cost_price = ? WHERE id = ?');

    $totalValue = 0.0;
    $activeLines = 0;

    foreach ($new_qty as $rawItemId => $rawQty) {
        $itemId = (int) $rawItemId;
        if ($itemId < 1) {
            continue;
        }
        $stmtValidItem->bind_param('i', $itemId);
        $stmtValidItem->execute();
        $itemRow = $stmtValidItem->get_result()->fetch_assoc();
        if (!$itemRow) {
            continue;
        }

        $desiredQty = round((float) $rawQty, 3);
        $price = round(max(0.0, (float) ($new_price[$rawItemId] ?? 0)), 4);
        $qty = round($desiredQty - ($otherNet[$itemId] ?? 0.0), 3);

        if (abs($qty) > 0.0001) {
            $qtyIn = $qty > 0 ? $qty : 0.0;
            $qtyOut = $qty < 0 ? abs($qty) : 0.0;
            $detValue = round($qty * $price, 4);
            $totalValue += $detValue;
            $activeLines++;

            $stmtInsertDet->bind_param(
                'iiiiddddds',
                $storeId,
                $opId,
                $opId,
                $itemId,
                $qtyIn,
                $qtyOut,
                $price,
                $price,
                $detValue,
                $openingCrtime
            );
            if (!$stmtInsertDet->execute()) {
                throw new Exception("فشل حفظ حركة الصنف رقم $itemId: " . $stmtInsertDet->error);
            }
            if ($price > 0) {
                $stmtSetItemCost->bind_param('di', $price, $itemId);
                $stmtSetItemCost->execute();
            }
        }

        $stmtSyncItem->bind_param('i', $itemId);
        $stmtSyncItem->execute();
    }

    $stmtValidItem->close();
    $stmtInsertDet->close();
    $stmtSyncItem->close();
    $stmtSetItemCost->close();

    $totalValue = round($totalValue, 2);

    // 3. تحديث رأس المستند بالإجمالي والحسابات والتاريخ
    $stmtUpdateHead = $conn->prepare(
        "UPDATE ot_head
         SET info = ?, pro_date = ?, store_id = ?, acc1 = ?, acc2 = ?,
             pro_value = ?, fat_total = ?, fat_net = ?, is_stock = 1, is_journal = 1, user = ?
         WHERE id = ?"
    );
    $stmtUpdateHead->bind_param(
        'ssiiidddii',
        $infoMain,
        $openingDate,
        $storeId,
        $storeId,
        $contraAccId,
        $totalValue,
        $totalValue,
        $totalValue,
        $userId,
        $opId
    );
    $stmtUpdateHead->execute();
    $stmtUpdateHead->close();

    // 4. إنشاء / تحديث القيد المحاسبي في journal_heads و journal_entries
    $stmtFindJh = $conn->prepare(
        "SELECT id FROM journal_heads
         WHERE isdeleted = 0 AND (op_id = ? OR op2 = ? OR details = ?)
         ORDER BY id ASC LIMIT 1"
    );
    $jDetails = STOCK_OPENING_JOURNAL_DETAILS;
    $stmtFindJh->bind_param('iis', $opId, $opId, $jDetails);
    $stmtFindJh->execute();
    $jhRow = $stmtFindJh->get_result()->fetch_assoc();
    $stmtFindJh->close();
    $journalHeadId = $jhRow ? (int) $jhRow['id'] : 0;

    $journalAmount = (int) round($totalValue);

    if ($journalAmount !== 0) {
        $absAmount = abs($journalAmount);
        $debitAcc = $journalAmount > 0 ? $storeId : $contraAccId;
        $creditAcc = $journalAmount > 0 ? $contraAccId : $storeId;

        if ($journalHeadId <= 0) {
            $journalNum = InvoiceProcessor::nextJournalNumber($conn);
            $stmtInsJh = $conn->prepare(
                "INSERT INTO journal_heads (journal_id, op_id, pro_tybe, total, jdate, details, user, op2, isdeleted)
                 VALUES (?, ?, 14, ?, ?, ?, ?, ?, 0)"
            );
            $absFloat = (float) $absAmount;
            $stmtInsJh->bind_param('iidssii', $journalNum, $opId, $absFloat, $openingDate, $jDetails, $userId, $opId);
            if (!$stmtInsJh->execute()) {
                throw new Exception('فشل إنشاء رأس القيد المحاسبي: ' . $stmtInsJh->error);
            }
            $journalHeadId = (int) $conn->insert_id;
            $stmtInsJh->close();
        } else {
            $stmtUpdJh = $conn->prepare(
                'UPDATE journal_heads SET total = ?, jdate = ?, details = ?, op_id = ?, op2 = ?, user = ?, isdeleted = 0 WHERE id = ?'
            );
            $absFloat = (float) $absAmount;
            $stmtUpdJh->bind_param('dssiiii', $absFloat, $openingDate, $jDetails, $opId, $opId, $userId, $journalHeadId);
            $stmtUpdJh->execute();
            $stmtUpdJh->close();
        }

        $stmtDelJe = $conn->prepare('UPDATE journal_entries SET isdeleted = 1, debit = 0, credit = 0 WHERE journal_id = ?');
        $stmtDelJe->bind_param('i', $journalHeadId);
        $stmtDelJe->execute();
        $stmtDelJe->close();

        $jeInfo = 'رصيد أول المدة للمخازن';
        $stmtInsJe = $conn->prepare(
            'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, info, op_id, op2, isdeleted)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)'
        );
        $zero = 0;
        $tybeDebit = 0;
        $stmtInsJe->bind_param('iiiiisii', $journalHeadId, $debitAcc, $absAmount, $zero, $tybeDebit, $jeInfo, $opId, $opId);
        if (!$stmtInsJe->execute()) {
            throw new Exception('فشل تسجيل الطرف المدين في القيد: ' . $stmtInsJe->error);
        }

        $tybeCredit = 1;
        $stmtInsJe->bind_param('iiiiisii', $journalHeadId, $creditAcc, $zero, $absAmount, $tybeCredit, $jeInfo, $opId, $opId);
        if (!$stmtInsJe->execute()) {
            throw new Exception('فشل تسجيل الطرف الدائن في القيد: ' . $stmtInsJe->error);
        }
        $stmtInsJe->close();
    } elseif ($journalHeadId > 0) {
        $stmtDelJe = $conn->prepare('UPDATE journal_entries SET isdeleted = 1, debit = 0, credit = 0 WHERE journal_id = ?');
        $stmtDelJe->bind_param('i', $journalHeadId);
        $stmtDelJe->execute();
        $stmtDelJe->close();

        $stmtDelJh = $conn->prepare('UPDATE journal_heads SET isdeleted = 1, total = 0 WHERE id = ?');
        $stmtDelJh->bind_param('i', $journalHeadId);
        $stmtDelJh->execute();
        $stmtDelJh->close();
    }

    // 5. تحديث أرصدة الحسابات المتأثرة من journal_entries
    $touchedAccounts = array_values(array_unique(array_filter([$storeId, $contraAccId, $oldStoreId, $oldContraId])));
    $stmtRecalcAcc = $conn->prepare(
        'UPDATE acc_head SET balance = (
            SELECT COALESCE(SUM(debit) - SUM(credit), 0)
            FROM journal_entries
            WHERE account_id = ? AND isdeleted = 0
        ) WHERE id = ?'
    );
    foreach ($touchedAccounts as $accId) {
        $stmtRecalcAcc->bind_param('ii', $accId, $accId);
        $stmtRecalcAcc->execute();
    }
    $stmtRecalcAcc->close();

    // تسجيل في سجل العمليات
    $procType = 'تحديث الأرصدة الافتتاحية للمخازن';
    $stmtProc = $conn->prepare('INSERT INTO `process`(`type`) VALUES (?)');
    $stmtProc->bind_param('s', $procType);
    $stmtProc->execute();
    $stmtProc->close();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'تم نقل الأرصدة لحركة مخزون وتحديث القيد الافتتاحي بتاريخ ' . $openingDate
            . ' (' . $activeLines . ' صنف) بقيمة ' . number_format($totalValue, 2) . '. رصيد الكارت كما هو.',
        'op_id' => $opId,
        'journal_id' => $journalHeadId,
        'total_value' => $totalValue,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

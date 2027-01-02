<?php
session_start();
include('../includes/connect.php');

// Debug مؤقت - اعرض الـ POST data
if (isset($_GET['debug'])) {
    header('Content-Type: text/plain');
    print_r($_POST);
    exit;
}



// التحقق من المصادقة والصلاحيات
if (!isset($_SESSION['userid'])) {
    header('Location: ../login.php');
    exit;
}

// التحقق من صحة الطلب
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../sales.php');
    exit;
}

$usid = $_SESSION['userid'];

// إزالة عرض البيانات الحساسة في الإنتاج
// echo "<pre>";
// print_r($_POST);
// echo "</pre>";

// تضمين فئات النظام الجديد
require_once('../classes/InvoiceElementFactory.php');
require_once('../classes/InvoiceProcessor.php');
require_once('../classes/InvoiceAudit.php');

function invoice_fail($message) {
    if (isset($_POST['ajax_save']) && $_POST['ajax_save'] == '1') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    die($message);
}

// تعريف ثوابت أنواع الفواتير


// تعريف أنواع العمليات المحاسبية


// استخراج وتنظيف البيانات المدخلة
$pro_tybe = isset($_POST['pro_tybe']) ? intval($_POST['pro_tybe']) : 0;
if ($pro_tybe === InvoiceProcessor::INVOICE_TYPES['MANUFACTURING']) {
    invoice_fail('أمر التصنيع يتحفظ من شاشة التصنيع');
}
$edit_id_early = isset($_REQUEST['edit_id']) ? intval($_REQUEST['edit_id']) : 0;
// مردود كاشير: مردود مبيعات (11) جاي من شاشة الكاشير — صلاحيته pos.return مش sales_returns.add
$isPosReturn = (
    $pro_tybe === InvoiceProcessor::INVOICE_TYPES['SALES_RETURN']
    && $edit_id_early <= 0
    && (string) ($_POST['pos_return'] ?? '') === '1'
);
if ($isPosReturn) {
    Can::authorize('pos.use');
    Can::authorize('pos.return');
} elseif ($pro_tybe > 0) {
    Can::authorize(InvoiceProcessor::permissionFor($pro_tybe, $edit_id_early > 0 ? 'edit' : 'add'));
}
UserDefaults::enforceInvoice($conn, $_POST, $pro_tybe);
$store_id = isset($_POST['store_id']) ? intval($_POST['store_id']) : 0;
$pro_serial = isset($_POST['pro_serial']) ? htmlspecialchars(trim($_POST['pro_serial']), ENT_QUOTES, 'UTF-8') : '';
$price_list = isset($_POST['price_list']) ? max(1, intval($_POST['price_list'])) : 1;
$pro_date = isset($_POST['pro_date']) ? htmlspecialchars($_POST['pro_date'], ENT_QUOTES, 'UTF-8') : date('Y-m-d');
$accural_date = isset($_POST['accural_date']) ? htmlspecialchars($_POST['accural_date'], ENT_QUOTES, 'UTF-8') : '';
$acc2_id = isset($_POST['acc2_id']) ? intval($_POST['acc2_id']) : 0;
$emp_id = isset($_POST['emp_id']) ? intval($_POST['emp_id']) : 0;
$headtotal = isset($_POST['headtotal']) ? floatval($_POST['headtotal']) : 0;
$headdisc = isset($_POST['headdisc']) ? floatval($_POST['headdisc']) : 0;
$headplus = isset($_POST['headplus']) ? floatval($_POST['headplus']) : 0;
$headnet = isset($_POST['headnet']) ? floatval($_POST['headnet']) : 0;

$fund_id = isset($_POST['fund_id']) ? intval($_POST['fund_id']) : 0;
$info = isset($_POST['info']) ? htmlspecialchars(trim($_POST['info']), ENT_QUOTES, 'UTF-8') : '';

// مستند طباعة باركود: أصناف فقط — بدون طرف/أسعار/مدفوعات/validation
if (InvoiceProcessor::isBarcodePrint($pro_tybe)) {
    if ($store_id <= 0) {
        $store_id = UserDefaults::get($conn, 'store');
    }
    if ($store_id <= 0) {
        $rowStore = $conn->query("SELECT id FROM acc_head WHERE is_stock = 1 AND isdeleted = 0 ORDER BY id LIMIT 1");
        $store_id = $rowStore && ($r = $rowStore->fetch_assoc()) ? (int) $r['id'] : 0;
    }
    if ($emp_id <= 0) {
        $emp_id = UserDefaults::get($conn, 'emp');
    }
    if ($emp_id <= 0) {
        $rowEmp = $conn->query("SELECT id FROM acc_head WHERE code LIKE '213%' AND code <> '213' AND is_basic = 0 AND isdeleted = 0 ORDER BY id LIMIT 1");
        $emp_id = $rowEmp && ($r = $rowEmp->fetch_assoc()) ? (int) $r['id'] : 0;
    }
    if ($emp_id <= 0) {
        $emp_id = 1;
    }
    $acc2_id = $store_id > 0 ? $store_id : 1;
    $_POST['acc2_id'] = $acc2_id;
    $_POST['store_id'] = $store_id;
    $_POST['emp_id'] = $emp_id;
    $headtotal = 0;
    $headdisc = 0;
    $headplus = 0;
    $headnet = 0;
    $price_list = 1;
    if ($pro_date === '') {
        $pro_date = date('Y-m-d');
    }
    if ($info === '') {
        $info = 'مستند طباعة باركود';
    }
}
$submit = isset($_POST['submit_action']) ? htmlspecialchars($_POST['submit_action'], ENT_QUOTES, 'UTF-8') : (isset($_POST['submit']) ? htmlspecialchars($_POST['submit'], ENT_QUOTES, 'UTF-8') : 'save');
$jal_name = isset($_POST['jal_name']) ? htmlspecialchars(trim($_POST['jal_name']), ENT_QUOTES, 'UTF-8') : NULL;
$jal_notes = isset($_POST['jal_notes']) ? htmlspecialchars(trim($_POST['jal_notes']), ENT_QUOTES, 'UTF-8') : NULL;
$jal_amount = isset($_POST['jal_amount']) ? floatval($_POST['jal_amount']) : 0;

// معالجة الدفع المقسم (كاش + صرافة)
$paid_cash = isset($_POST['paid_cash']) ? floatval($_POST['paid_cash']) : 0;
$paid_bank = isset($_POST['paid_bank']) ? floatval($_POST['paid_bank']) : 0;
$payment_fund_id = isset($_POST['payment_fund_id']) && intval($_POST['payment_fund_id']) > 0
    ? intval($_POST['payment_fund_id'])
    : $fund_id;
$payment_bank_id = isset($_POST['payment_bank_id']) ? intval($_POST['payment_bank_id']) : 0;

// fallback: لو paid_cash مش موجود أو صفر، استخدم paid العادي مع fund_id
if ($paid_cash == 0 && $paid_bank == 0) {
    $paid_cash = isset($_POST['paid']) ? floatval($_POST['paid']) : 0;
    $payment_fund_id = $fund_id > 0 ? $fund_id : $payment_fund_id;
}

error_log('=== SPLIT PAYMENT DEBUG ===');
error_log('POST paid_cash: ' . (isset($_POST['paid_cash']) ? $_POST['paid_cash'] : 'NOT SET'));
error_log('POST paid_bank: ' . (isset($_POST['paid_bank']) ? $_POST['paid_bank'] : 'NOT SET'));
error_log('POST payment_fund_id: ' . (isset($_POST['payment_fund_id']) ? $_POST['payment_fund_id'] : 'NOT SET'));
error_log('POST payment_bank_id: ' . (isset($_POST['payment_bank_id']) ? $_POST['payment_bank_id'] : 'NOT SET'));
error_log('Processed: paid_cash=' . $paid_cash . ', paid_bank=' . $paid_bank . ', payment_fund_id=' . $payment_fund_id . ', payment_bank_id=' . $payment_bank_id);
error_log('=========================');

// Get order type from age parameter
$order_type = isset($_POST['age']) ? intval($_POST['age']) : 1; // Default to takeaway (1)

if ($order_type == 3) {
    $posUserId = !empty($_SESSION['pos_user_id']) ? (int) $_SESSION['pos_user_id'] : Can::userId();
    $can_pos_delivery = Can::userCan($conn, $posUserId, 'pos.delivery') && Can::userCan($conn, $posUserId, 'delivery.view');
    if (!$can_pos_delivery) {
        $order_type = 1;
    }
}

// إضافة نوع الطلب إلى حقل info
$order_type_text = '';
switch($order_type) {
    case 1:
        $order_type_text = 'تيك أواي';
        break;
    case 2:
        $order_type_text = 'طاولة';
        break;
    case 3:
        $order_type_text = 'دليفري';
        break;
    default:
        $order_type_text = 'تيك أواي';
}

// إضافة نوع الطلب إلى حقل info
if (!empty($order_type_text)) {
    $info = empty($info) ? "نوع الطلب: $order_type_text" : "$info - نوع الطلب: $order_type_text";
}

// إضافة بيانات العميل للدليفري
$emp2_id = $emp_id;
$delivery_person_id = 0;
if ($order_type == 3) { // دليفري
    $delivery_name = isset($_POST['delivery_customer_name']) ? htmlspecialchars(trim($_POST['delivery_customer_name']), ENT_QUOTES, 'UTF-8') : '';
    $delivery_phone = isset($_POST['delivery_customer_phone']) ? htmlspecialchars(trim($_POST['delivery_customer_phone']), ENT_QUOTES, 'UTF-8') : '';
    $delivery_address = isset($_POST['delivery_customer_address']) ? htmlspecialchars(trim($_POST['delivery_customer_address']), ENT_QUOTES, 'UTF-8') : '';
    $delivery_person_id = isset($_POST['delivery_person_id']) ? intval($_POST['delivery_person_id']) : 0;

    // الطيار يُحفظ في ot_head.emp2_id (رأس العملية)
    if ($delivery_person_id > 0) {
        $emp2_id = $delivery_person_id;
    }
    
    if (!empty($delivery_name) && !empty($delivery_phone) && !empty($delivery_address)) {
        $info .= " - العميل: $delivery_name - الهاتف: $delivery_phone - العنوان: $delivery_address";
        if ($delivery_person_id > 0) {
            $dp_result = $conn->query("SELECT aname FROM acc_head WHERE id = $delivery_person_id");
            if ($dp_result && $dp_row = $dp_result->fetch_assoc()) {
                $info .= " - مندوب التوصيل: " . $dp_row['aname'];
            }
        }

        $delivery_stmt = $conn->prepare(
            "INSERT INTO delivery_clients (client_name, phone, address)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE client_name = VALUES(client_name), address = VALUES(address), isdeleted = 0"
        );
        if ($delivery_stmt) {
            $delivery_stmt->bind_param('sss', $delivery_name, $delivery_phone, $delivery_address);
            $delivery_stmt->execute();
            $delivery_stmt->close();
        }
    }
}

// إضافة اسم الطاولة إلى حقل info إذا كانت موجودة
$table_name = isset($_POST['table_name']) ? htmlspecialchars(trim($_POST['table_name']), ENT_QUOTES, 'UTF-8') : '';
$table_id = isset($_POST['table_id']) ? intval($_POST['table_id']) : 0;
if ($table_id <= 0 && !empty($table_name)) {
    $stmt_tid = $conn->prepare("SELECT id FROM tables WHERE tname = ? AND isdeleted = 0 LIMIT 1");
    if ($stmt_tid) {
        $stmt_tid->bind_param('s', $table_name);
        $stmt_tid->execute();
        $row_tid = $stmt_tid->get_result()->fetch_assoc();
        if ($row_tid) {
            $table_id = intval($row_tid['id']);
        }
        $stmt_tid->close();
    }
}
if (!empty($table_name)) {
    $info = empty($info) ? "طاولة: $table_name" : "$info - طاولة: $table_name";
}

$ajax_save = isset($_POST['ajax_save']) && $_POST['ajax_save'] == '1';
// إغلاق طلب الطاولة بعد الدفع (مسار الدفع الوحيد)
$finalize_order = isset($_POST['finalize_order']) && $_POST['finalize_order'] == '1';

$is_table_order = (
    $pro_tybe == InvoiceProcessor::INVOICE_TYPES['POS']
    && $order_type == 2
    && $table_id > 0
);

// قاعدة موحدة: الدفع = إغلاق. أي سداد يغطي صافي طلب الطاولة يغلقه فوراً،
// فلا يبقى الطلب مفتوحاً ليُدفع مرة ثانية من مكان آخر.
if (!$finalize_order && $is_table_order && $headnet > 0 && ($paid_cash + $paid_bank) >= $headnet) {
    $finalize_order = true;
}

/**
 * طلب طاولة مفتوح = طلب معلّق: تُسجَّل حركة المخزون فقط،
 * ولا تُنشأ أي قيود محاسبية إلا عند السداد (الإيراد يُعترف به وقت الإغلاق).
 */
$is_pending_table_order = ($is_table_order && !$finalize_order);

// تحديد المبلغ المدفوع حسب نوع الفاتورة
// أوامر الشراء/البيع وعروض الأسعار والتحويل المخزني لا تحتاج مدفوعات
if (InvoiceProcessor::isNonCashDocument($pro_tybe)) {
    $paid = 0;
    $paid_cash = 0;
    $paid_bank = 0;
} elseif($pro_tybe == InvoiceProcessor::INVOICE_TYPES['POS']){
    // If paid amount is sent (which is true for our new POS), use it. 
    // Otherwise calculate it (fallback for old behavior)
    if(isset($_POST['paid'])) {
        $paid = floatval($_POST['paid']);
    } else {
        $paid = $headnet;
    }
} else {
    $paid = isset($_POST['paid']) ? floatval($_POST['paid']) : 0;
}

$isBarcodePrintDoc = InvoiceProcessor::isBarcodePrint($pro_tybe);

// التحقق من صحة البيانات الأساسية (مستند الباركود بدون validation)
error_log('Validation check - pro_tybe: ' . $pro_tybe . ', store_id: ' . $store_id . ', acc2_id: ' . $acc2_id . ', emp_id: ' . $emp_id);
if (!$isBarcodePrintDoc && ($pro_tybe == 0 || $store_id == 0 || $acc2_id == 0 || $emp_id == 0)) {
    error_log('VALIDATION FAILED: Required data missing');
    $isTransfer = ($pro_tybe === InvoiceProcessor::INVOICE_TYPES['STORE_TRANSFER']);
    $missing = [];
    if ($pro_tybe == 0) $missing[] = 'نوع الفاتورة';
    if ($store_id == 0) $missing[] = $isTransfer ? 'المخزن المصدر' : 'المخزن';
    if ($acc2_id == 0) $missing[] = $isTransfer ? 'المخزن الهدف' : 'العميل';
    if ($emp_id == 0) $missing[] = 'الموظف';
    $err_msg = 'خطأ: بيانات مطلوبة مفقودة - ' . implode(', ', $missing);
    if ($ajax_save) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $err_msg], JSON_UNESCAPED_UNICODE);
        exit;
    }
    invoice_fail($err_msg);
}

if (!$isBarcodePrintDoc && $pro_tybe === InvoiceProcessor::INVOICE_TYPES['STORE_TRANSFER']) {
    if ($store_id === $acc2_id) {
        invoice_fail('لا يمكن التحويل من وإلى نفس المخزن');
    }
    $stmtStores = $conn->prepare(
        "SELECT COUNT(*) AS c FROM acc_head WHERE id IN (?, ?) AND is_stock = 1 AND isdeleted = 0"
    );
    if ($stmtStores) {
        $stmtStores->bind_param('ii', $store_id, $acc2_id);
        $stmtStores->execute();
        $storeCount = (int) ($stmtStores->get_result()->fetch_assoc()['c'] ?? 0);
        $stmtStores->close();
        if ($storeCount < 2) {
            invoice_fail('المخزن المصدر والهدف يجب أن يكونا مخازن صالحة');
        }
    }
}

// التحقق من وجود أصناف
error_log('Item validation check - itmname set: ' . (isset($_POST['itmname']) ? 'YES' : 'NO'));
if (isset($_POST['itmname'])) {
    error_log('itmname is array: ' . (is_array($_POST['itmname']) ? 'YES' : 'NO'));
    if (is_array($_POST['itmname'])) {
        error_log('itmname array filter count: ' . count(array_filter($_POST['itmname'])));
    }
}
if (!$isBarcodePrintDoc && (!isset($_POST['itmname']) || !is_array($_POST['itmname']) || empty(array_filter($_POST['itmname'])))) {
    error_log('VALIDATION FAILED: No items in order');
    invoice_fail('خطأ: يجب إضافة صنف واحد على الأقل');
}

$prevent_negative_stock = !Can::check('stock.sell_negative');
$lineErrors = $isBarcodePrintDoc
    ? []
    : array_merge(
        InvoiceProcessor::validateInvoiceLines($pro_tybe, $_POST, $conn, $store_id, $prevent_negative_stock),
        InvoiceProcessor::validateLinePrices($conn, $pro_tybe, $_POST, $rowstg ?? [], $edit_id_early),
        InvoiceProcessor::validateBelowCostPrices($conn, $pro_tybe, $_POST)
    );
if ($lineErrors) {
    invoice_fail(implode(' — ', $lineErrors));
}

$cashPartyError = $isBarcodePrintDoc
    ? null
    : InvoiceProcessor::validateCashPartyPayment($conn, $pro_tybe, $acc2_id, $paid_cash + $paid_bank, $headnet);
if ($cashPartyError) {
    invoice_fail($cashPartyError);
}

// الدفع بالبنك: لازم حساب بنك صالح (كود 124 أو من أبنائه)، والمبالغ ماتبقاش سالبة
if (!$isBarcodePrintDoc) {
    if ($paid_cash < -0.0001 || $paid_bank < -0.0001) {
        invoice_fail('المبلغ المدفوع لا يمكن أن يكون سالباً');
    }
    if ($paid_bank > 0.0001) {
        $bankOk = false;
        if ($payment_bank_id > 0) {
            $stmtBank = $conn->prepare(
                "SELECT a.id FROM acc_head a
                 LEFT JOIN acc_head p ON p.id = a.parent_id
                 WHERE a.id = ? AND a.isdeleted = 0 AND a.is_basic = 0
                   AND (a.code LIKE '124%' OR p.code = '124') LIMIT 1"
            );
            if ($stmtBank) {
                $stmtBank->bind_param('i', $payment_bank_id);
                $stmtBank->execute();
                $bankOk = (bool) $stmtBank->get_result()->fetch_assoc();
                $stmtBank->close();
            }
        }
        if (!$bankOk) {
            invoice_fail('اختر حساب البنك للدفع بالبنك');
        }
    }
}

// خصم الصنف / خصم الفاتورة في الكاشير: سلامة القيم + صلاحية pos.discount
if (!$isBarcodePrintDoc && ($pro_tybe === InvoiceProcessor::INVOICE_TYPES['POS'] || $isPosReturn)) {
    $lineDiscSum = 0.0;
    foreach (InvoiceProcessor::linesFromPost($_POST) as $discLine) {
        $lineBase = $discLine['qty'] * $discLine['price'];
        if ($discLine['disc'] < -0.0001 || $discLine['disc'] > $lineBase + 0.01) {
            invoice_fail('خصم الصنف غير صحيح — لازم يكون بين صفر وقيمة السطر');
        }
        $lineDiscSum += max(0.0, $discLine['disc']);
    }
    if ($headdisc < -0.0001 || $headdisc > $headtotal + 0.01) {
        invoice_fail('خصم الفاتورة غير صحيح — لازم يكون بين صفر وإجمالي الفاتورة');
    }

    $newDiscTotal = round($lineDiscSum + max(0.0, $headdisc), 2);
    if ($newDiscTotal > 0.005 && !Can::check('pos.discount')) {
        $oldDiscTotal = 0.0;
        if ($edit_id_early > 0) {
            // التعديل مسموح طالما الخصم ماتزودش عن اللي كان محفوظ
            $stmtOldDisc = $conn->prepare(
                'SELECT COALESCE(h.fat_disc, 0) + COALESCE((SELECT SUM(d.discount) FROM fat_details d WHERE d.pro_id = h.id AND d.isdeleted = 0), 0) AS total_disc
                 FROM ot_head h WHERE h.id = ? LIMIT 1'
            );
            if ($stmtOldDisc) {
                $stmtOldDisc->bind_param('i', $edit_id_early);
                $stmtOldDisc->execute();
                $oldDiscTotal = (float) ($stmtOldDisc->get_result()->fetch_assoc()['total_disc'] ?? 0);
                $stmtOldDisc->close();
            }
        }
        if ($newDiscTotal > round($oldDiscTotal, 2) + 0.005) {
            invoice_fail('غير مسموح لك بعمل خصم من الكاشير');
        }
    }
}

// بيع آجل من الكاشير: المدفوع أقل من الصافي = الباقي على حساب العميل
if ($pro_tybe === InvoiceProcessor::INVOICE_TYPES['POS'] && !$is_pending_table_order) {
    $creditRemaining = round($headnet - ($paid_cash + $paid_bank), 2);
    if ($creditRemaining >= 0.01) {
        if (!Can::check('pos.credit_sale')) {
            invoice_fail('غير مسموح لك بالبيع الآجل من الكاشير — المبلغ المدفوع أقل من الصافي');
        }
        $stmtCredit = $conn->prepare('SELECT aname, cash_only FROM acc_head WHERE id = ? LIMIT 1');
        if ($stmtCredit) {
            $stmtCredit->bind_param('i', $acc2_id);
            $stmtCredit->execute();
            $creditAccount = $stmtCredit->get_result()->fetch_assoc();
            $stmtCredit->close();
            if (!$creditAccount) {
                invoice_fail('العميل غير موجود');
            }
            if (InvoiceProcessor::isCashPartyAccount($creditAccount)) {
                invoice_fail('الحساب "' . $creditAccount['aname'] . '" تعامل نقدي فقط — لا يقبل البيع الآجل');
            }
        }
    }
}







// الحصول على إعدادات الفاتورة
$config = InvoiceProcessor::getInvoiceConfig($pro_tybe);
error_log('Invoice config for pro_tybe ' . $pro_tybe . ': ' . print_r($config, true));
if (!$config) {
    error_log('VALIDATION FAILED: Invalid invoice type');
    invoice_fail('خطأ: نوع فاتورة غير صحيح');
}

// تحديد الحسابات المحاسبية
$accounts = InvoiceProcessor::getAccountingAccounts($pro_tybe, $store_id, $acc2_id, $fund_id);
error_log('Accounting accounts: ' . print_r($accounts, true));

// التحويل المخزني: الصافي = مجموع (كمية × متوسط التكلفة)
if ($pro_tybe === InvoiceProcessor::INVOICE_TYPES['STORE_TRANSFER']) {
    $transferTotal = 0.0;
    $stmtCost = $conn->prepare('SELECT cost_price FROM myitems WHERE id = ? AND isdeleted = 0 LIMIT 1');
    if ($stmtCost && isset($_POST['itmname']) && is_array($_POST['itmname'])) {
        foreach ($_POST['itmname'] as $idx => $itemId) {
            if ($itemId === '' || $itemId === null) {
                continue;
            }
            $itemId = (int) $itemId;
            $qty = (float) ($_POST['itmqty'][$idx] ?? 0);
            $uVal = (float) ($_POST['u_val'][$idx] ?? 1);
            if ($uVal <= 0) {
                $uVal = 1;
            }
            $stmtCost->bind_param('i', $itemId);
            $stmtCost->execute();
            $costRow = $stmtCost->get_result()->fetch_assoc();
            $transferTotal += $qty * $uVal * (float) ($costRow['cost_price'] ?? 0);
        }
        $stmtCost->close();
    }
    $headtotal = $transferTotal;
    $headnet = $transferTotal;
    $headdisc = 0;
    $headplus = 0;
}






// الحصول على أرقام العمليات
try {
    $pro_id = InvoiceProcessor::getNextInvoiceNumber($conn, $pro_tybe);
} catch (Exception $e) {
    invoice_fail('خطأ في الحصول على أرقام العمليات: ' . $e->getMessage());
}
// حساب النسب المئوية للخصم والإضافي
$fat_disc_per = isset($_POST['headdisc_pct']) ? floatval($_POST['headdisc_pct']) : (($headtotal > 0 && $headdisc > 0) ? number_format($headdisc/$headtotal*100, 2) : 0);
$fat_plus_per = ($headtotal > 0 && $headplus > 0) ? number_format($headplus/$headtotal*100, 2) : 0;

// التحقق من وجود متغير الطاولة (اختياري)
$table = isset($_POST['table']) ? intval($_POST['table']) : 0;

// بدء المعاملة لضمان تماسك البيانات
error_log('Starting database transaction');
try {
    error_log('Starting database transaction');
    $conn->begin_transaction();
    error_log('Database transaction started successfully');

    // طلب نوع "طاولة" لا يُحفظ بدون طاولة محددة
    if (
        $pro_tybe == InvoiceProcessor::INVOICE_TYPES['POS']
        && $order_type == 2
        && $table_id <= 0
    ) {
        throw new Exception('لا يمكن حفظ طلب نوع "طاولة" بدون تحديد طاولة');
    }

    // الطلب المعلّق لا يقبل سداداً جزئياً: إما يبقى مفتوحاً بلا نقدية،
    // أو يُسدَّد كاملاً فيُغلق. السداد الجزئي يتم عبر "دفع أصناف".
    if ($is_pending_table_order && ($paid_cash + $paid_bank) > 0) {
        throw new Exception('السداد الجزئي غير مسموح لطلب الطاولة — سدّد المبلغ كاملاً أو استخدم "دفع أصناف"');
    }

    // إغلاق بصافي صفر يُنتج قيداً بقيمة صفر ويقفل الطاولة بلا إيراد
    if ($finalize_order && $headnet <= 0) {
        throw new Exception('لا يمكن الدفع والإغلاق بصافي صفر — تأكد من تحميل أصناف الطلب');
    }
    
    $edit_id = isset($_REQUEST['edit_id']) ? intval($_REQUEST['edit_id']) : 0;
    // حالة الطلب قبل التعديل: بعد إعادة الكتابة نرجّع completed لو الفضل لسه مسدَّد
    $was_completed_order = false;
    if ($edit_id > 0) {
        $stmt_state = $conn->prepare("SELECT order_status FROM ot_head WHERE id = ? LIMIT 1");
        $stmt_state->bind_param('i', $edit_id);
        $stmt_state->execute();
        $row_state = $stmt_state->get_result()->fetch_assoc();
        $stmt_state->close();
        $was_completed_order = $row_state && ($row_state['order_status'] ?? '') === 'completed';
    }

    if ($edit_id > 0) {
        // --- تحديث فاتورة موجودة (UPDATE) ---
        error_log('Updating existing order ID: ' . $edit_id);
        $audit_before = InvoiceAudit::snapshot($conn, (int) $edit_id);

        InvoiceProcessor::updateHeaderForRewrite($conn, (int) $edit_id, [
            'pro_tybe' => $pro_tybe,
            'info' => $info,
            'accural_date' => $accural_date,
            'pro_serial' => $pro_serial,
            'price_list' => $price_list,
            'store_id' => $store_id,
            'emp_id' => $emp_id,
            'emp2_id' => $emp2_id,
            'acc1' => $accounts['acc1'],
            'acc2' => $accounts['acc2'],
            'headtotal' => $headtotal,
            'headdisc' => $headdisc,
            'fat_disc_per' => $fat_disc_per,
            'headplus' => $headplus,
            'fat_plus_per' => $fat_plus_per,
            'headnet' => $headnet,
            'user_id' => $usid,
            'jal_name' => $jal_name,
            'jal_notes' => $jal_notes,
            'jal_amount' => $jal_amount,
        ]);

        InvoiceProcessor::updatePaymentFields(
            $conn,
            (int) $edit_id,
            (float) $paid_cash,
            (float) $paid_bank,
            (int) $payment_fund_id,
            (int) $payment_bank_id,
            (float) $headnet
        );

        if ($table_id > 0 && $order_type == 2) {
            InvoiceProcessor::setTableId($conn, (int) $edit_id, (int) $table_id);
        }

        $stmt_fetch_pro_id = $conn->prepare("SELECT pro_id FROM ot_head WHERE id = ?");
        $stmt_fetch_pro_id->bind_param("i", $edit_id);
        $stmt_fetch_pro_id->execute();
        $result_pro_id = $stmt_fetch_pro_id->get_result();
        $row_pro_id = $result_pro_id->fetch_assoc();
        $stmt_fetch_pro_id->close();

        if ($row_pro_id) {
            $original_pro_id = $row_pro_id['pro_id'];
            InvoiceProcessor::purgeRelatedForRewrite($conn, (int) $edit_id);
        } else {
            throw new Exception('فشل في العثور على رقم الفاتورة الأصلي للتحديث.');
        }

        $last_op = $edit_id;
        error_log('Order header updated successfully for ID: ' . $last_op);

    } else {
        // --- إدخال فاتورة جديدة (INSERT) ---
        $last_op = InvoiceProcessor::insertHeader($conn, [
            'pro_id' => $pro_id,
            'pro_tybe' => $pro_tybe,
            'info' => $info,
            'pro_date' => $pro_date,
            'accural_date' => $accural_date,
            'pro_serial' => $pro_serial,
            'price_list' => $price_list,
            'store_id' => $store_id,
            'emp_id' => $emp_id,
            'emp2_id' => $emp2_id,
            'acc1' => $accounts['acc1'],
            'acc2' => $accounts['acc2'],
            'headtotal' => $headtotal,
            'headdisc' => $headdisc,
            'fat_disc_per' => $fat_disc_per,
            'headplus' => $headplus,
            'fat_plus_per' => $fat_plus_per,
            'headnet' => $headnet,
            'user_id' => $usid,
            'jal_name' => $jal_name,
            'jal_notes' => $jal_notes,
            'jal_amount' => $jal_amount,
        ]);
        error_log('Order header inserted successfully with ID: ' . $last_op);

        InvoiceProcessor::updatePaymentFields(
            $conn,
            (int) $last_op,
            (float) $paid_cash,
            (float) $paid_bank,
            (int) $payment_fund_id,
            (int) $payment_bank_id,
            (float) $headnet
        );

        if ($table_id > 0 && $order_type == 2) {
            InvoiceProcessor::setTableId($conn, (int) $last_op, (int) $table_id);
        }
    }

    if ($table_id > 0 && $pro_tybe == InvoiceProcessor::INVOICE_TYPES['POS'] && $order_type == 2) {
        // المجموعة المدمجة تُشغل كوحدة واحدة مع فاتورتها
        $stmt_tc = $conn->prepare(
            "UPDATE tables SET table_case = 1 WHERE id = ? OR parent_table_id = ?"
        );
        $stmt_tc->bind_param('ii', $table_id, $table_id);
        $stmt_tc->execute();
        $stmt_tc->close();
    }
    
    // علامة الترحيل: الطلب المعلّق / مستند طباعة باركود → is_journal = 0
    $stmt_jf = $conn->prepare("UPDATE ot_head SET is_journal = ? WHERE id = ?");
    $journal_flag = ($is_pending_table_order || InvoiceProcessor::isBarcodePrint($pro_tybe)) ? 0 : 1;
    $stmt_jf->bind_param('ii', $journal_flag, $last_op);
    $stmt_jf->execute();
    $stmt_jf->close();

    if (InvoiceProcessor::isBarcodePrint($pro_tybe)) {
        $stmt_stock = $conn->prepare("UPDATE ot_head SET is_stock = 0 WHERE id = ?");
        if ($stmt_stock) {
            $stmt_stock->bind_param('i', $last_op);
            $stmt_stock->execute();
            $stmt_stock->close();
        }
    }

    // حفظ نوع الطلب + الطيار مباشرة على ot_head
    $ot_order_type = 'takeaway';
    if ($order_type == 2) {
        $ot_order_type = 'table';
    } elseif ($order_type == 3) {
        $ot_order_type = 'delivery';
    }
    $emp2_save = (int) $emp2_id;
    if ($order_type == 3 && $delivery_person_id > 0) {
        $emp2_save = (int) $delivery_person_id;
        $stmt_ot = $conn->prepare(
            "UPDATE ot_head SET order_type = ?, emp2_id = ?, delivery_person_id = ? WHERE id = ?"
        );
        $stmt_ot->bind_param('siii', $ot_order_type, $emp2_save, $delivery_person_id, $last_op);
    } else {
        $stmt_ot = $conn->prepare(
            "UPDATE ot_head SET order_type = ?, emp2_id = ?, delivery_person_id = NULL WHERE id = ?"
        );
        $stmt_ot->bind_param('sii', $ot_order_type, $emp2_save, $last_op);
    }
    $stmt_ot->execute();
    $stmt_ot->close();

    // قيد محاسبي: الفواتير الفعلية + التحويل المخزني (أوامر/عروض/باركود بلا قيد)
    $skipJournal = $is_pending_table_order || in_array($pro_tybe, [
        InvoiceProcessor::INVOICE_TYPES['PURCHASE_ORDER'],
        InvoiceProcessor::INVOICE_TYPES['SALES_ORDER'],
        InvoiceProcessor::INVOICE_TYPES['OFFER'],
        InvoiceProcessor::INVOICE_TYPES['BARCODE_PRINT'],
    ], true);
    if (!$skipJournal) {
        InvoiceProcessor::createMainJournal(
            $conn,
            (int) $last_op,
            (int) $pro_tybe,
            $config,
            $accounts,
            (int) $acc2_id,
            (float) $headnet,
            (string) $pro_date,
            (int) $usid
        );
    }
    
    // سندات دفع: مش للأوامر/العروض/التحويل المخزني
    if (!$is_pending_table_order && !InvoiceProcessor::isNonCashDocument($pro_tybe)) {
        InvoiceProcessor::createSplitPaymentVouchers(
            $conn,
            (int) $last_op,
            $config,
            (string) $info,
            (string) $pro_date,
            (int) $emp_id,
            (int) $usid,
            (int) $acc2_id,
            (float) $paid_cash,
            (float) $paid_bank,
            (int) $payment_fund_id,
            (int) $payment_bank_id,
            (float) $headnet,
            $pro_id
        );
    }

    // معالجة تفاصيل الفواتير
    $lines = InvoiceProcessor::linesFromPost($_POST);
    if (!empty($lines)) {
        $destStoreId = ($pro_tybe === InvoiceProcessor::INVOICE_TYPES['STORE_TRANSFER']) ? (int) $acc2_id : 0;
        InvoiceProcessor::replaceDetails(
            $conn,
            (int) $last_op,
            (int) $pro_tybe,
            (int) $store_id,
            $lines,
            false,
            false,
            $destStoreId
        );
    }
    // تحديث إجمالي الأرباح للمبيعات / المردود / العرض
    if (in_array($pro_tybe, [
        InvoiceProcessor::INVOICE_TYPES['SALES'],
        InvoiceProcessor::INVOICE_TYPES['POS'],
        InvoiceProcessor::INVOICE_TYPES['OFFER'],
        InvoiceProcessor::INVOICE_TYPES['SALES_RETURN'],
    ], true)) {
        InvoiceProcessor::recalcProfit($conn, (int) $last_op);
    }
    InvoiceProcessor::syncCostOfSalesJournal($conn, (int) $last_op);
    
    // إغلاق طلب الطاولة / الإبقاء على فاتورة كاشير معدَّلة كمكتملة لو كانت مسدَّدة
    $mark_completed = $finalize_order
        || ($was_completed_order && !$is_pending_table_order && ($paid_cash + $paid_bank) + 0.0001 >= $headnet);
    if ($mark_completed && $pro_tybe == InvoiceProcessor::INVOICE_TYPES['POS']) {
        /**
         * الإغلاق يُسجَّل في order_status فقط.
         * تغيير pro_tybe محظور: 9 = فاتورة كاشير و2 = سند دفع،
         * فتغييره يُخرج البيع من تقارير المبيعات ويُدرجه في المدفوعات.
         */
        $stmt_fin = $conn->prepare("UPDATE ot_head SET order_status = 'completed' WHERE id = ?");
        $stmt_fin->bind_param('i', $last_op);
        $stmt_fin->execute();
        $stmt_fin->close();

        // تحرير الطاولة عند الإغلاق الفعلي فقط، مش عند تعديل فاتورة مكتملة مسبقاً
        if ($finalize_order && $table_id > 0) {
            /**
             * الطاولات المدمجة: التحرير يبدأ من الطاولة الرئيسية،
             * وإلا حُرِّرت الطاولة التابعة وحدها وبقيت باقي المجموعة مشغولة بلا فاتورة.
             */
            $primary_tid = $table_id;
            $stmt_par = $conn->prepare("SELECT parent_table_id FROM tables WHERE id = ? LIMIT 1");
            $stmt_par->bind_param('i', $table_id);
            $stmt_par->execute();
            $row_par = $stmt_par->get_result()->fetch_assoc();
            $stmt_par->close();
            if ($row_par && intval($row_par['parent_table_id'] ?? 0) > 0) {
                $primary_tid = intval($row_par['parent_table_id']);
            }

            $group_ids = [$primary_tid];
            $stmt_grp = $conn->prepare(
                "SELECT id FROM tables WHERE parent_table_id = ? AND isdeleted = 0"
            );
            $stmt_grp->bind_param('i', $primary_tid);
            $stmt_grp->execute();
            $res_grp = $stmt_grp->get_result();
            while ($row_grp = $res_grp->fetch_assoc()) {
                $group_ids[] = intval($row_grp['id']);
            }
            $stmt_grp->close();

            $in_list = implode(',', array_map('intval', array_unique($group_ids)));
            $res_rem = $conn->query(
                "SELECT COUNT(*) AS c FROM ot_head
                 WHERE table_id IN ($in_list) AND pro_tybe = 9 AND isdeleted = 0
                   AND order_status <> 'completed'
                   AND id <> " . intval($last_op)
            );
            $remaining_open = $res_rem ? intval($res_rem->fetch_assoc()['c'] ?? 0) : 0;

            if ($remaining_open === 0) {
                $stmt_free = $conn->prepare(
                    "UPDATE tables SET is_merged = 0, parent_table_id = NULL, table_case = 0
                     WHERE id = ? OR parent_table_id = ?"
                );
                $stmt_free->bind_param('ii', $primary_tid, $primary_tid);
                $stmt_free->execute();
                $stmt_free->close();
            }
        }
    }

    // إتمام المعاملة
    error_log('Committing transaction');
    $conn->commit();
    error_log('Transaction committed successfully');

    // سجل التعديلات: بيتسجل بعد الـ commit وفشله ما بيأثرش على الحفظ
    if ($edit_id > 0 && isset($audit_before)) {
        InvoiceAudit::logEdit($conn, (int) $edit_id, $audit_before, (int) $usid);
    }
    
    // تحديث كميات الأصناف في جدول myitems بعد المعاملة
    error_log('Updating item quantities in myitems table');
    $update_qty_query = "
        UPDATE myitems mi
        SET itmqty = (
            SELECT COALESCE(SUM(qty_in) - SUM(qty_out), 0)
            FROM fat_details fd
            WHERE fd.item_id = mi.id AND fd.isdeleted = 0
        )
        WHERE mi.id IN (
            SELECT DISTINCT item_id
            FROM fat_details
            WHERE fatid = ? AND isdeleted = 0
        )
    ";
    $stmt_qty = $conn->prepare($update_qty_query);
    if ($stmt_qty) {
        $stmt_qty->bind_param("i", $last_op);
        $stmt_qty->execute();
        $stmt_qty->close();
        error_log('Item quantities updated successfully');
    }
    
    // تسجيل العملية
    $process_types = [
        InvoiceProcessor::INVOICE_TYPES['PURCHASE'] => 'add buy',
        InvoiceProcessor::INVOICE_TYPES['SALES'] => 'add sales',
        InvoiceProcessor::INVOICE_TYPES['POS'] => 'add cash'
    ];
    
    $process_type = $process_types[$pro_tybe] ?? 'add invoice';
    $stmt = $conn->prepare("INSERT INTO process (type) VALUES (?)");
    $stmt->bind_param("s", $process_type);
    $stmt->execute();
    $stmt->close();
    
    // تعيين رسالة نجاح
    $barcodeHtml = '';
    $barcodeUrl = 'inv_operations.php?h=' . md5($last_op) . '&q=' . $last_op . '&t=' . md5($pro_tybe);
    if ($pro_tybe == 4 || InvoiceProcessor::isBarcodePrint($pro_tybe)) {
        $barcodeHtml = '<br><br><a href="' . $barcodeUrl . '" target="_blank" class="btn btn-success"><i class="fa fa-barcode"></i> طباعة باركود الأصناف</a>';
    }
    $_SESSION['success_message'] = 'تم حفظ الطلب بنجاح - رقم الفاتورة: ' . $pro_id . $barcodeHtml;
    
} catch (Exception $e) {
    // إلغاء المعاملة في حالة الخطأ
    error_log('ERROR in transaction: ' . $e->getMessage());
    error_log('ERROR trace: ' . $e->getTraceAsString());
    $conn->rollback();
    error_log('خطأ في معالجة الفاتورة: ' . $e->getMessage());
    if (!empty($ajax_save)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
    invoice_fail('حدث خطأ أثناء معالجة الفاتورة: ' . $e->getMessage());
}

if (!empty($ajax_save)) {
    $ajax_message = $finalize_order
        ? 'تم الدفع وإغلاق الطاولة'
        : ($is_pending_table_order
            ? 'تم الحفظ كطلب معلّق — بلا قيود حتى السداد'
            : ('تم الحفظ بنجاح - رقم الفاتورة: ' . $pro_id));
    unset($_SESSION['success_message']);
    $ajaxPayload = [
        'success' => true,
        'order_id' => $last_op,
        'table_id' => $table_id,
        'pro_id' => $pro_id,
        'pro_tybe' => $pro_tybe,
        'pro_id_md5' => md5($pro_id),
        'order_id_md5' => md5($last_op),
        'pro_tybe_md5' => md5($pro_tybe),
        'finalized' => $finalize_order,
        'pending' => $is_pending_table_order,
        'message' => $ajax_message,
    ];
    if (InvoiceProcessor::isBarcodePrint($pro_tybe)) {
        $ajaxPayload['redirect'] = 'inv_operations.php?h=' . md5($last_op) . '&q=' . $last_op . '&t=' . md5($pro_tybe);
        $ajaxPayload['message'] = 'تم الحفظ — جاري فتح طباعة الباركود';
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($ajaxPayload, JSON_UNESCAPED_UNICODE);
    exit;
}

// إعادة التوجيه حسب نوع العملية
error_log('=== REDIRECT START ===');
error_log('Submit value: ' . $submit);
error_log('Submit raw from POST: ' . (isset($_POST['submit']) ? $_POST['submit'] : 'NOT SET'));
error_log('Invoice type (pro_tybe): ' . $pro_tybe);
error_log('Last operation ID: ' . $last_op);
error_log('All POST keys: ' . implode(', ', array_keys($_POST)));

if ($submit == 'print') {
    if (isset($_POST['from_mobile']) && $_POST['from_mobile'] == '1') {
        $_SESSION['pos_back_page'] = '../pos_mobile.php';
    } elseif (isset($_SERVER['HTTP_REFERER']) && !empty($_SERVER['HTTP_REFERER'])) {
        $_SESSION['pos_back_page'] = $_SERVER['HTTP_REFERER'];
    }
    error_log('CONDITION MATCHED: submit == print');
    $use_cashier = isset($_POST['print_cashier']) && (string) $_POST['print_cashier'] === '1';
    if ($use_cashier) {
        $redirect_url = "../print/receipt.php?id=$last_op&src=invoice";
    } else {
        $redirect_url = "../print/print_sales.php?id=$last_op";
    }
    error_log('Redirecting to: ' . $redirect_url);
    header("Location: $redirect_url");
    error_log('Header sent - this should not appear if redirect works');
    exit;
} elseif ($submit == 'cash') {
    if (isset($_POST['from_mobile']) && $_POST['from_mobile'] == '1') {
        $_SESSION['pos_back_page'] = '../pos_mobile.php';
    } elseif (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'pos_') !== false) {
        $_SESSION['pos_back_page'] = $_SERVER['HTTP_REFERER'];
    }
    error_log('CONDITION MATCHED: submit == cash');

    // التحقق من طلب القفل بعد الحفظ والطباعة
    if (isset($_POST['lock_after_save']) && $_POST['lock_after_save'] == '1') {
        error_log('Lock after save and print requested');
        $_SESSION['lock_after_print'] = true;
    }

    // طباعة مباشرة: ارجع للـ POS واطبع من هناك (من غير صفحة طابور)
    if (!function_exists('kody_receipt_design_load')) {
        require_once __DIR__ . '/../includes/receipt_design.php';
    }
    $cashDesign = kody_receipt_design_load($rowstg ?? []);
    if (!empty($cashDesign['direct_print'])) {
        require_once __DIR__ . '/../includes/pos_type.php';
        $posPage = kody_pos_page_from_type($rowstg['pos_type'] ?? 'barcode', true);
        if (!empty($_SESSION['pos_back_page']) && strpos((string) $_SESSION['pos_back_page'], 'pos_') !== false) {
            $back = (string) $_SESSION['pos_back_page'];
            // لو referer كامل URL خده path فقط نسبياً
            if (preg_match('~/pos_[a-z0-9_]+\.php~i', $back, $m)) {
                $posPage = '..' . $m[0];
            } elseif (strpos($back, 'pos_') !== false) {
                $posPage = $back;
            }
        }
        $sep = (strpos($posPage, '?') !== false) ? '&' : '?';
        header('Location: ' . $posPage . $sep . 'print_id=' . (int) $last_op . '&r=' . time());
        exit;
    }

    $redirect_url = "../print/choose.php?id=$last_op";
    error_log('Redirecting to: ' . $redirect_url);
    header("Location: $redirect_url");
    error_log('Header sent - this should not appear if redirect works');
    exit;
} elseif ($submit == 'save') {
    error_log('Redirecting with save action');
    if (InvoiceProcessor::isBarcodePrint($pro_tybe)) {
        header('Location: ../inv_operations.php?h=' . md5($last_op) . '&q=' . $last_op . '&t=' . md5($pro_tybe));
        exit;
    }
    // For save action, redirect back to POS for POS invoices, or to sales page for others
    if ($pro_tybe == InvoiceProcessor::INVOICE_TYPES['POS'] || $isPosReturn) {
        error_log('Redirecting to POS page');
        
        // التحقق من طلب القفل بعد الحفظ
        require_once __DIR__ . '/../includes/pos_type.php';
        $posPage = kody_pos_page_from_request($rowstg['pos_type'] ?? 'barcode', true);
        if (isset($_POST['lock_after_save']) && $_POST['lock_after_save'] == '1') {
            error_log('Lock after save requested - redirecting to logout');
            header('Location: ' . $posPage . '?logout=1');
        } else {
            if (isset($_POST['from_mobile']) && $_POST['from_mobile'] == '1') {
                error_log('Redirecting to mobile POS');
                header("Location: ../pos_mobile.php?r=" . time());
            } else {
                error_log('Redirecting to POS page');
                header('Location: ' . $posPage . '?r=' . time());
            }
        }
    } else {
        $redirects = [
            InvoiceProcessor::INVOICE_TYPES['PURCHASE'] => '../sales.php?q=purchase',  // مشتريات
            InvoiceProcessor::INVOICE_TYPES['SALES'] => '../sales.php?q=sale',      // مبيعات
            InvoiceProcessor::INVOICE_TYPES['PURCHASE_RETURN'] => '../sales.php?q=resale',  // مردود مشتريات
            InvoiceProcessor::INVOICE_TYPES['SALES_RETURN'] => '../sales.php?q=rebuy',       // مردود مبيعات
            InvoiceProcessor::INVOICE_TYPES['STORE_TRANSFER'] => '../sales.php?q=store_transfer',
            InvoiceProcessor::INVOICE_TYPES['BARCODE_PRINT'] => '../sales.php?q=barcode_print',
        ];
        $redirect = $redirects[$pro_tybe] ?? '../sales.php';
        $redirect .= (strpos($redirect, '?') !== false ? '&' : '?') . 'success=1';
        error_log('Redirecting to: ' . $redirect);
        error_log('Header: Location: ' . $redirect);
        header("Location: $redirect");
    }
} else {
    error_log('Redirecting with default action');
    if (InvoiceProcessor::isBarcodePrint($pro_tybe)) {
        header('Location: ../inv_operations.php?h=' . md5($last_op) . '&q=' . $last_op . '&t=' . md5($pro_tybe));
        exit;
    }
    // إعادة توجيه افتراضية حسب نوع الفاتورة
    require_once __DIR__ . '/../includes/pos_type.php';
    $posDefaultPage = (isset($_POST['from_mobile']) && $_POST['from_mobile'] == '1')
        ? '../pos_mobile.php'
        : kody_pos_page_from_request($rowstg['pos_type'] ?? 'barcode', true);
    $redirects = [
        InvoiceProcessor::INVOICE_TYPES['PURCHASE'] => '../sales.php?q=purchase',
        InvoiceProcessor::INVOICE_TYPES['SALES'] => '../sales.php?q=sale',
        InvoiceProcessor::INVOICE_TYPES['POS'] => $posDefaultPage,
        InvoiceProcessor::INVOICE_TYPES['PURCHASE_RETURN'] => '../sales.php?q=resale',
        InvoiceProcessor::INVOICE_TYPES['SALES_RETURN'] => '../sales.php?q=rebuy',
        InvoiceProcessor::INVOICE_TYPES['STORE_TRANSFER'] => '../sales.php?q=store_transfer',
        InvoiceProcessor::INVOICE_TYPES['BARCODE_PRINT'] => '../sales.php?q=barcode_print',
    ];
    
    $redirect = $isPosReturn ? $posDefaultPage : ($redirects[$pro_tybe] ?? '../sales.php');
    $redirect .= (strpos($redirect, '?') !== false ? '&' : '?') . 'success=1';
    error_log('Redirecting to default: ' . $redirect);
    error_log('Header: Location: ' . $redirect);
    header("Location: $redirect");
}
error_log('Exiting script');
exit;
?>

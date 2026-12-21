<?php 
error_log('[Settings] doedit_settings.php accessed - Method: ' . $_SERVER['REQUEST_METHOD']);
error_log('[Settings] POST data: ' . print_r($_POST, true));

include('../includes/connect.php');
require_once __DIR__ . '/../includes/barcode_design.php';
require_once __DIR__ . '/../includes/backup_path.php';
require_once __DIR__ . '/../includes/receipt_design.php';

// التحقق من طريقة الطلب
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Invalid request method");
}

// التحقق من تسجيل الدخول
if (!isset($_SESSION['login']) || !isset($_SESSION['userid'])) {
    header('location:../index.php');
    exit();
}

// تنظيف وتأمين البيانات المدخلة
$companyname = trim($_POST['companyname'] ?? '');
$companyadd = trim($_POST['companyadd'] ?? '');
$companytel = trim($_POST['companytel'] ?? '');
$edit_pass = trim($_POST['edit_pass'] ?? '');
$lang = trim($_POST['lang'] ?? 'ar');
$showhr = (int)($_POST['showhr'] ?? 0);
$showatt = (int)($_POST['showatt'] ?? 0);
$showclinc = (int)($_POST['showclinc'] ?? 0);
$showrent = (int)($_POST['showrent'] ?? 0);
$showcards = (int)($_POST['showcards'] ?? 0);
$showvisits = (int)($_POST['showvisits'] ?? 0);
$mfg_shift_batch = (int)($_POST['mfg_shift_batch'] ?? 0) === 1 ? 1 : 0;
$mfgShiftCol = $conn->query("SHOW COLUMNS FROM settings LIKE 'mfg_shift_batch'");
$hasMfgShift = $mfgShiftCol && $mfgShiftCol->num_rows > 0;
require_once __DIR__ . '/../includes/theme_helper.php';
$bodycolor = kody_normalize_theme(trim((string) ($_POST['bodycolor'] ?? 'light'))) ?? 'light';
$showpayroll = (int)($_POST['showpayroll'] ?? 0);
$showpulse = (int)($_POST['showpulse'] ?? 0);
$acc_rent = (int)($_POST['acc_rent'] ?? 0);
$def_pos_client = (int)($_POST['def_pos_client'] ?? 0);
$def_pos_store = (int)($_POST['def_pos_store'] ?? 0);
$def_pos_employee = (int)($_POST['def_pos_employee'] ?? 0);
$def_pos_fund = (int)($_POST['def_pos_fund'] ?? 0);
require_once __DIR__ . '/../includes/pos_type.php';
$pos_type = kody_normalize_pos_type($_POST['pos_type'] ?? 'barcode');
if (!in_array($pos_type, ['barcode', 'clothes', 'market'], true)) {
    $pos_type = 'barcode';
}
$pos_has_password = isset($_POST['pos_has_password']) ? 1 : 0;
$pos_blind_close = isset($_POST['pos_blind_close']) ? 1 : 0;
$emp_commission = floatval($_POST['emp_commission'] ?? 0);
$user_commission = floatval($_POST['user_commission'] ?? 0);
$allow_all_accounts = isset($_POST['allow_all_accounts']) ? 1 : 0;
$posIconAllowed = ['small', 'medium', 'large', 'xlarge'];
$pos_icon_size_barcode = trim((string) ($_POST['pos_icon_size_barcode'] ?? 'medium'));
$pos_icon_size_clothes = trim((string) ($_POST['pos_icon_size_clothes'] ?? 'medium'));
$pos_cat_size_tables   = trim((string) ($_POST['pos_cat_size_tables']   ?? 'medium'));
if (!in_array($pos_icon_size_barcode, $posIconAllowed, true)) {
    $pos_icon_size_barcode = 'medium';
}
if (!in_array($pos_icon_size_clothes, $posIconAllowed, true)) {
    $pos_icon_size_clothes = 'medium';
}
if (!in_array($pos_cat_size_tables, $posIconAllowed, true)) {
    $pos_cat_size_tables = 'medium';
}

$receipt_design = kody_receipt_design_from_post($_POST);
$receipt_design_json = kody_receipt_design_json($receipt_design);
$receipt_show_logo = !empty($receipt_design['header']['show_logo']) ? 1 : 0;
$receipt_font_size = (int)$receipt_design['font_size'];
$receipt_paper_width = trim($receipt_design['paper_width']);
$receipt_footer_text = trim($receipt_design['footer']['footer_text']);
$receipt_show_client = !empty($receipt_design['customer']['show']) ? 1 : 0;
$receipt_header_text = trim($receipt_design['header']['header_text']);
$receipt_notes_text  = trim($receipt_design['footer']['notes_text']);

$barcode_design_json = kody_barcode_design_json(kody_barcode_design_from_post($_POST));
$backup_path_raw = trim((string) ($_POST['backup_path'] ?? ''));
$backup_path = kody_normalize_backup_path($backup_path_raw);
if ($backup_path_raw !== '' && $backup_path === '') {
    die('مسار حفظ النسخة الاحتياطية غير صالح. استخدم مساراً كاملاً مثل D:\\kody-backup');
}
if (strlen($backup_path) > 500) {
    die('مسار حفظ النسخة الاحتياطية أطول من المسموح');
}

// رفع اللوجو
$company_logo = '';
if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] === UPLOAD_ERR_OK) {
    $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
    $file_type = mime_content_type($_FILES['company_logo']['tmp_name']);
    if (in_array($file_type, $allowed_types)) {
        $ext = pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION);
        $new_filename = 'company_logo_' . time() . '.' . strtolower($ext);
        $upload_dir = __DIR__ . '/../assets/logo/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $upload_dir . $new_filename)) {
            $company_logo = $new_filename;
        }
    }
}

// التحقق من صحة البيانات المطلوبة
if (empty($companyname)) {
    die("Error: Company name is required");
}


// إضافة أعمدة العمولة إذا لم تكن موجودة (تحديث قاعدة البيانات)
$col_check = $conn->query("SHOW COLUMNS FROM settings LIKE 'emp_commission'");
if ($col_check && $col_check->num_rows === 0) {
    try {
        $conn->query("ALTER TABLE `settings`
            ADD COLUMN `emp_commission` DOUBLE NOT NULL DEFAULT 0,
            ADD COLUMN `user_commission` DOUBLE NOT NULL DEFAULT 0");
    } catch (mysqli_sql_exception $e) {
        if (stripos($e->getMessage(), 'Duplicate column') === false) {
            die('Error adding commission columns: ' . $e->getMessage());
        }
    }
}

// إضافة أعمدة الطباعة إذا لم تكن موجودة (تحديث قاعدة البيانات)
$col_print_check = $conn->query("SHOW COLUMNS FROM settings LIKE 'receipt_show_logo'");
if ($col_print_check && $col_print_check->num_rows === 0) {
    try {
        $conn->query("ALTER TABLE `settings`
            ADD COLUMN `receipt_show_logo` TINYINT(1) NOT NULL DEFAULT 1,
            ADD COLUMN `receipt_font_size` INT NOT NULL DEFAULT 14,
            ADD COLUMN `receipt_paper_width` VARCHAR(20) NOT NULL DEFAULT '78mm',
            ADD COLUMN `receipt_footer_text` VARCHAR(255) NOT NULL DEFAULT '❤ perfect place to grow',
            ADD COLUMN `receipt_show_client` TINYINT(1) NOT NULL DEFAULT 1");
    } catch (mysqli_sql_exception $e) {
        if (stripos($e->getMessage(), 'Duplicate column') === false) {
            die('Error adding print columns: ' . $e->getMessage());
        }
    }
}

// إضافة عمود اللوجو إذا لم يكن موجوداً
$col_logo_check = $conn->query("SHOW COLUMNS FROM settings LIKE 'company_logo'");
if ($col_logo_check && $col_logo_check->num_rows === 0) {
    try {
        $conn->query("ALTER TABLE `settings` ADD COLUMN `company_logo` VARCHAR(255) NOT NULL DEFAULT ''");
    } catch (mysqli_sql_exception $e) {
        if (stripos($e->getMessage(), 'Duplicate column') === false) {
            die('Error adding logo column: ' . $e->getMessage());
        }
    }
}

kody_barcode_design_ensure_column($conn);
kody_receipt_design_ensure_column($conn);
kody_ensure_backup_path_column($conn);

// إضافة أعمدة النصوص الإضافية للفاتورة إذا لم تكن موجودة
$col_extra_check = $conn->query("SHOW COLUMNS FROM settings LIKE 'receipt_header_text'");
if ($col_extra_check && $col_extra_check->num_rows === 0) {
    try {
        $conn->query("ALTER TABLE `settings`
            ADD COLUMN `receipt_header_text` TEXT NOT NULL,
            ADD COLUMN `receipt_notes_text`  TEXT NOT NULL");
    } catch (mysqli_sql_exception $e) {
        if (stripos($e->getMessage(), 'Duplicate column') === false) {
            die('Error adding extra text columns: ' . $e->getMessage());
        }
    }
}

// استخدام prepared statement لتحديث الإعدادات
$sql = "UPDATE settings 
SET company_name = ?, 
    company_add = ?, 
    company_tel = ?, 
    edit_pass = ?, 
    lang = ?, 
    acc_rent = ?, 
    showhr = ?, 
    showatt = ?, 
    showpayroll = ?, 
    bodycolor = ?, 
    showrent = ?, 
    showclinc = ?, 
    showcards = ?,
    showvisits = ?,
    " . ($hasMfgShift ? "mfg_shift_batch = ?," : "") . "
    def_pos_client = ?, 
    def_pos_store = ?, 
    def_pos_employee = ?, 
    def_pos_fund = ?,
    pos_type = ?,
    pos_has_password = ?,
    pos_blind_close = ?,
    showpulse = ?,
    emp_commission = ?,
    user_commission = ?,
    receipt_show_logo = ?,
    receipt_font_size = ?,
    receipt_paper_width = ?,
    receipt_footer_text = ?,
    receipt_show_client = ?,
    receipt_header_text = ?,
    receipt_notes_text  = ?,
    receipt_design = ?,
    barcode_design = ?,
    allow_all_accounts = ?,
    pos_icon_size_barcode = ?,
    pos_icon_size_clothes = ?,
    pos_cat_size_tables = ?
    " . ($company_logo !== '' ? ", company_logo = ?" : "") . ",
    backup_path = ?
WHERE 1";

$stmt = $conn->prepare($sql);

$types = 'sssssiiiisiiii' . ($hasMfgShift ? 'i' : '') . 'iiiisiiiddiississssisss' . ($company_logo !== '' ? 's' : '') . 's';
$values = [
    $companyname, $companyadd, $companytel, $edit_pass, $lang,
    $acc_rent, $showhr, $showatt, $showpayroll, $bodycolor,
    $showrent, $showclinc, $showcards, $showvisits,
];
if ($hasMfgShift) {
    $values[] = $mfg_shift_batch;
}
array_push(
    $values,
    $def_pos_client, $def_pos_store, $def_pos_employee, $def_pos_fund,
    $pos_type, $pos_has_password, $pos_blind_close, $showpulse,
    $emp_commission, $user_commission,
    $receipt_show_logo, $receipt_font_size, $receipt_paper_width,
    $receipt_footer_text, $receipt_show_client,
    $receipt_header_text, $receipt_notes_text,
    $receipt_design_json, $barcode_design_json, $allow_all_accounts,
    $pos_icon_size_barcode, $pos_icon_size_clothes, $pos_cat_size_tables
);
if ($company_logo !== '') {
    $values[] = $company_logo;
}
$values[] = $backup_path;
if (strlen($types) !== count($values)) {
    die('تعذّر حفظ الإعدادات');
}
$refs = [];
foreach ($values as $i => $_) {
    $refs[$i] = &$values[$i];
}
$stmt->bind_param($types, ...$refs);

if ($stmt->execute()) {
    $stmt->close();
    if (array_key_exists('sales_value_affects', $rowstg ?? [])) {
        $sales_value_affects = ($_POST['sales_value_affects'] ?? '') === 'qty' ? 'qty' : 'price';
        $purchase_value_affects = ($_POST['purchase_value_affects'] ?? '') === 'qty' ? 'qty' : 'price';
        $stmtVa = $conn->prepare('UPDATE settings SET sales_value_affects = ?, purchase_value_affects = ? WHERE 1');
        $stmtVa->bind_param('ss', $sales_value_affects, $purchase_value_affects);
        $stmtVa->execute();
        $stmtVa->close();
    }
    if (array_key_exists('scale_enabled', $rowstg ?? [])) {
        $scale_enabled = isset($_POST['scale_enabled']) ? 1 : 0;
        $scale_prefix = preg_replace('/\D/', '', (string) ($_POST['scale_prefix'] ?? '')) ?? '';
        $scale_prefix = substr($scale_prefix, 0, 6);
        $scale_code_digits = max(1, min(9, (int) ($_POST['scale_code_digits'] ?? 4)));
        $scale_qty_digits = max(1, min(9, (int) ($_POST['scale_qty_digits'] ?? 5)));
        $scale_qty_divisor = max(1, (int) ($_POST['scale_qty_divisor'] ?? 1000));
        $scale_from = max(1, (int) ($_POST['scale_from'] ?? 1));
        $scale_to = max($scale_from, (int) ($_POST['scale_to'] ?? $scale_from));
        $scale_max = (int) str_repeat('9', $scale_code_digits);
        if ($scale_enabled && $scale_prefix === '') {
            $scaleMsg = 'تم الحفظ، لكن أصناف الميزان لم تُفعَّل: الرقم الثابت مطلوب';
            $scale_enabled = 0;
        }
        if ($scale_to > $scale_max) {
            $scale_to = $scale_max;
            $scale_from = min($scale_from, $scale_to);
        }
        $stmtSc = $conn->prepare(
            'UPDATE settings SET scale_enabled = ?, scale_prefix = ?, scale_code_digits = ?, scale_qty_digits = ?,
                scale_qty_divisor = ?, scale_from = ?, scale_to = ? WHERE 1'
        );
        $stmtSc->bind_param('isiiiii', $scale_enabled, $scale_prefix, $scale_code_digits, $scale_qty_digits, $scale_qty_divisor, $scale_from, $scale_to);
        $stmtSc->execute();
        $stmtSc->close();
    }
    $_SESSION['settings_saved_message'] = $scaleMsg ?? 'تم حفظ الإعدادات بنجاح';
    header('location:../dashboard.php');
    exit();
}

echo "Error updating settings: " . $conn->error;
$stmt->close();
?>

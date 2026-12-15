<?php
$posBodyClass = 'bg-light supermarket-theme vh-100 overflow-hidden d-flex flex-column';
include('includes/pos_simple_header.php');

// معالجة تسجيل الخروج
if (isset($_GET['logout'])) {
    unset($_SESSION['pos_authenticated']);
    unset($_SESSION['pos_user_id']);
    unset($_SESSION['pos_user_name']);
    header('Location: pos_supermarket.php');
    exit();
}

// نظام الحماية البسيط
if (isset($rowstg['pos_has_password']) && $rowstg['pos_has_password'] == 1) {
    // معالجة تسجيل الدخول
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pos_barcode'])) {
        $barcode = trim($_POST['pos_barcode']);
        if (empty($barcode)) {
            $login_error = 'الرجاء إدخال الباركود';
        } else {
            $stmt = $conn->prepare("SELECT id, uname, password FROM users WHERE isdeleted = 0");
            $stmt->execute();
            $result = $stmt->get_result();
            $user_found = false;
            
            if ($result && $result->num_rows > 0) {
                while ($user = $result->fetch_assoc()) {
                    $stored_password = $user['password'];
                    $is_valid = false;
                    if (strlen($stored_password) == 32) {
                        $is_valid = (md5($barcode) === $stored_password);
                    }
                    elseif (strpos($stored_password, '$2y$') === 0) {
                        $is_valid = password_verify($barcode, $stored_password);
                    }
                    
                    if ($is_valid) {
                        $_SESSION['pos_authenticated'] = true;
                        $_SESSION['pos_user_id'] = $user['id'];
                        $_SESSION['pos_user_name'] = $user['uname'];
                        $stmt->close();
                        header('Location: pos_supermarket.php');
                        exit();
                    }
                }
                $login_error = 'باركود غير صحيح';
            } else {
                $login_error = 'خطأ في قاعدة البيانات';
            }
            $stmt->close();
        }
    }
    if (!isset($_SESSION['pos_authenticated']) || $_SESSION['pos_authenticated'] !== true) {
        // عرض شاشة تسجيل الدخول
        include('includes/pos_login_screen.php');
        exit();
    }
}
$check_tables = $conn->query("SELECT COUNT(*) as count FROM tables WHERE isdeleted = 0");
if ($check_tables) {
    $tables_count = $check_tables->fetch_assoc()['count'];
    if ($tables_count == 0) {
        $stmt = $conn->prepare("INSERT INTO tables (tname, table_case) VALUES (?, 0)");
        for ($i = 1; $i <= 12; $i++) {
            $table_name = "طاولة " . $i;
            $stmt->bind_param("s", $table_name);
            $stmt->execute();
        }
        $stmt->close();
    }
}
$posdate = date('Y-m-d', strtotime('-4 hours'));
if(isset($_GET['edit'])){
    $id = intval($_GET['edit']);
    $stmt = $conn->prepare("SELECT * FROM ot_head WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $rowed = $result->fetch_assoc();
    $stmt->close();
}
$success_message = '';
if(isset($_SESSION['success_message'])){
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>

<!-- Assets (CSS & JS) -->
<?php include('includes/pos_assets.php'); ?>
<link rel="stylesheet" href="css/pos_supermarket.css?v=<?= time() ?>">

<!-- نظام القفل -->
<?php include('includes/pos_lock_system.php'); ?>

<!-- Hidden input for Edit Mode -->
<input type="hidden" id="edit_order_id" value="<?= isset($id) ? $id : '' ?>">

<!-- Navbar (Supermarket Style) -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand me-5 fw-bold" href="dashboard.php">
            <i class="fas fa-shopping-cart me-2 text-warning"></i>
            كاشير السوبر ماركت
        </a>

        <div class="collapse navbar-collapse d-flex justify-content-end" id="navbarNav">
            <ul class="navbar-nav">
                <li class="nav-item d-flex align-items-center">
                    <div class="text-white me-4" style="font-size: 0.9rem;">
                        <i class="fas fa-user-circle me-1"></i> 
                        <?php echo isset($_SESSION['pos_user_name']) ? htmlspecialchars($_SESSION['pos_user_name']) : 'الكاشير'; ?>
                    </div>
                    <button type="button" class="btn btn-outline-light btn-sm me-2 theme-toggle-pos" data-theme-toggle title="تبديل الوضع الفاتح / الداكن" aria-label="تبديل الوضع الفاتح / الداكن">
                        <i class="fas fa-moon" data-theme-icon></i>
                    </button>
                    <button class="btn btn-outline-light btn-sm me-2" id="fullscreenBtn" title="ملء الشاشة">
                        <i class="fas fa-expand-arrows-alt"></i>
                    </button>

                    <button type="button" class="btn btn-outline-warning btn-sm me-2" data-bs-toggle="modal"
                        data-bs-target="#closeShiftModal" title="إغلاق الشيفت">
                        <i class="fas fa-power-off me-1"></i> إغلاق الشيفت
                    </button>
                    <a href="pos_supermarket.php?logout=1" class="btn btn-danger btn-sm">
                        <i class="fas fa-sign-out-alt"></i> 
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- رسالة النجاح -->
<?php include('includes/pos_success_message.php'); ?>

<!-- Main Content -->
<div class="flex-grow-1 d-flex flex-column overflow-hidden">
<?php 
$action_url = "do/doadd_invoice.php";
include('includes/pos_supermarket_content.php');
?>
</div>

<?php
if (!function_exists('kody_receipt_design_load')) {
    require_once __DIR__ . '/includes/receipt_design.php';
}
$_kody_rd_market = kody_receipt_design_load($rowstg ?? []);
?>
<script>
window.KODY_DIRECT_PRINT = <?= !empty($_kody_rd_market['direct_print']) ? 'true' : 'false' ?>;
window.KODY_PRINT_JOBS = <?= json_encode(kody_receipt_print_jobs($_kody_rd_market), JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="js/print_agent_client.js?v=<?= time() ?>"></script>
<script>
$(document).ready(function () {
    try {
        var params = new URLSearchParams(window.location.search || '');
        var printId = parseInt(params.get('print_id') || '0', 10);
        if (printId > 0 && window.KodyPrintAgent && typeof window.KodyPrintAgent.printInvoice === 'function') {
            params.delete('print_id');
            var clean = window.location.pathname + (params.toString() ? ('?' + params.toString()) : '');
            if (window.history && window.history.replaceState) {
                window.history.replaceState({}, '', clean);
            }
            window.KodyPrintAgent.printInvoice(printId, { direct: !!window.KODY_DIRECT_PRINT });
        }
    } catch (e) {}
});
</script>
<?php include('includes/pos_simple_footer.php');?>

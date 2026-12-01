<?php 
include('includes/pos_simple_header.php');

$posdate = date('Y-m-d', strtotime('-4 hours'));
$rowstg = $conn->query("SELECT * FROM settings WHERE id = 1")->fetch_assoc();

$success_message = '';
if(isset($_SESSION['success_message'])){
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl" data-theme="<?= htmlspecialchars($uiTheme ?? 'light', ENT_QUOTES, 'UTF-8') ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام نقاط البيع - الملابس</title>
    
    <script>
        window.onerror = function(message, source, lineno, colno, error) {
            var formData = new FormData();
            formData.append('error', message);
            formData.append('url', source);
            formData.append('line', lineno);
            formData.append('col', colno);
            formData.append('stack', error ? error.stack : '');
            navigator.sendBeacon('ajax/save_js_error.php', formData);
            return false;
        };
        window.addEventListener('unhandledrejection', function(event) {
            var formData = new FormData();
            formData.append('error', 'Unhandled Promise Rejection: ' + event.reason);
            navigator.sendBeacon('ajax/save_js_error.php', formData);
        });
    </script>
    <link href="assets/libs/bootstrap.min.css" rel="stylesheet">
    <link href="assets/libs/fontawesome.min.css" rel="stylesheet">
    <link href="plugins/sweetalert2/sweetalert2.min.css" rel="stylesheet">
    <link href="plugins/select2/css/select2.min.css" rel="stylesheet">
    <link href="plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css" rel="stylesheet">
    <link href="components/pos_clothes/styles.css?v=<?= time() ?>" rel="stylesheet">
    <link href="dist/css/themes.css?v=<?= (int) @filemtime(__DIR__ . '/dist/css/themes.css') ?>" rel="stylesheet">
    <script src="assets/js/theme-toggle.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/theme-toggle.js') ?>"></script>
</head>

<body class="theme-<?= htmlspecialchars($uiTheme ?? 'light', ENT_QUOTES, 'UTF-8') ?>" data-theme="<?= htmlspecialchars($uiTheme ?? 'light', ENT_QUOTES, 'UTF-8') ?>">
    <?php include('components/pos_clothes/header.php'); ?>

    <?php if(!empty($success_message)): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                icon: 'success',
                title: 'تم بنجاح!',
                text: '<?= htmlspecialchars($success_message) ?>',
                timer: 3000,
                timerProgressBar: true,
                showConfirmButton: false
            });
        });
    </script>
    <?php endif; ?>

    <div class="container-fluid py-3">
        <div class="row g-3">
            <div class="col-lg-4">
                <?php include('components/pos_clothes/order_form.php'); ?>
            </div>

            <div class="col-lg-8">
                <?php include('components/pos_clothes/items_section.php'); ?>
            </div>
        </div>
    </div>

    <?php include('components/pos_clothes/payment_modal.php'); ?>
    <?php include('components/pos_clothes/close_shift_modal.php'); ?>

    <script src="assets/libs/jquery/jquery-3.6.0.min.js"></script>
    <script src="assets/libs/bootstrap.bundle.min.js"></script>
    <script src="plugins/sweetalert2/sweetalert2.min.js"></script>
    <script src="plugins/select2/js/select2.full.min.js"></script>
    <script src="js/invoice_price_list.js?v=<?= time() ?>"></script>
    <?php
    if (!function_exists('kody_receipt_design_load')) {
        require_once __DIR__ . '/includes/receipt_design.php';
    }
    $_kody_rd_clothes = kody_receipt_design_load($rowstg ?? []);
    ?>
    <script>
    window.KODY_DIRECT_PRINT = <?= !empty($_kody_rd_clothes['direct_print']) ? 'true' : 'false' ?>;
    window.KODY_PRINT_JOBS = <?= json_encode(kody_receipt_print_jobs($_kody_rd_clothes), JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="js/print_agent_client.js?v=<?= time() ?>"></script>
    <script src="components/pos_clothes/scripts.js?v=<?= time() ?>"></script>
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
</body>

</html>

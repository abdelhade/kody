<?php 
// بدء Output Buffering وقياس الأداء
$page_start_time = microtime(true);
ob_start();

include('includes/header.php');
include('includes/navbar.php');
include('includes/sidebar.php');

// تضمين فئات العناصر مرة واحدة فقط
require_once 'classes/InvoiceElementFactory.php';
require_once 'classes/InvoiceProcessor.php';

// تعريف ثوابت أنواع الفواتير (Cached)
if (!defined('INVOICE_TYPES')) {
    define('INVOICE_TYPES', [
        'purchase' => 4, 'sale' => 3, 'purchase_return' => 10, 'sale_return' => 11,
        // توافق مع الروابط القديمة
        'sale_legacy' => 4, 'buy_legacy' => 3, 'resale' => 10, 'rebuy' => 11,
        'po' => 12, 'so' => 13, 'offer' => 14, 'store_transfer' => 18,
        'barcode_print' => 19
    ]);
    
    define('INVOICE_NAMES', [
        3 => 'فاتورة مبيعات', 4 => 'فاتورة مشتريات',
        10 => 'فاتورة مردود مشتريات', 11 => 'فاتورة مردود مبيعات',
        12 => 'أمر شراء', 13 => 'أمر بيع', 14 => 'عرض سعر',
        18 => 'تحويل مخزني', 19 => 'مستند طباعة باركود'
    ]);
    
    define('EDIT_NAMES', [
        4 => 'تعديل فاتورة المشتريات', 3 => 'تعديل فاتورة المبيعات',
        10 => 'تعديل فاتورة مردود المشتريات', 11 => 'تعديل فاتورة مردود المبيعات',
        14 => 'تعديل عرض السعر', 18 => 'تعديل تحويل مخزني',
        19 => 'تعديل مستند طباعة باركود'
    ]);
}

// معالجة نوع الفاتورة بشكل آمن وسريع
$pro_tybe = null;
$invoice_title = 'غير محدد';
$is_edit_mode = false;
$invoice_data = null;
$opid = null;

// تحسين: معالجة GET parameters مرة واحدة
$q_param = $_GET['q'] ?? null;
$e_param = $_GET['e'] ?? $_GET['edit_id'] ?? null; // دعم e و edit_id

if (!empty($q_param) && isset(INVOICE_TYPES[$q_param])) {
    // وضع إضافة فاتورة جديدة
    $pro_tybe = INVOICE_TYPES[$q_param];
    $invoice_title = INVOICE_NAMES[$pro_tybe] ?? 'نوع فاتورة غير معروف';
    
} elseif (!empty($e_param) && is_numeric($e_param)) {
    // وضع التعديل - استعلام محسّن
    $is_edit_mode = true;
    $opid = intval($e_param);
    
    // استخدام Prepared Statement مع تحسين الاستعلام
    $stmt = $conn->prepare("SELECT * FROM ot_head WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $opid);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result && $result->num_rows > 0) {
            $invoice_data = $result->fetch_assoc();
            $pro_tybe = (int)$invoice_data['pro_tybe'];
            $invoice_title = EDIT_NAMES[$pro_tybe] ?? 'تعديل فاتورة غير معروفة';
        } else {
            $invoice_title = 'لم يتم العثور على السجل';
        }
        $stmt->close();
    }
} elseif (!empty($q_param)) {
    $invoice_title = 'نوع فاتورة غير صحيح';
    error_log("Invalid invoice type: " . $q_param);
} else {
    $invoice_title = 'يرجى تحديد نوع الفاتورة';
}

if (!empty($pro_tybe)) {
    Can::authorize(InvoiceProcessor::permissionFor((int) $pro_tybe, $is_edit_mode ? 'edit' : 'add'));
}

// تحديد لون الخلفية (Optimized with array lookup)
$bg_colors = [
    3 => 'bg-primary', 4 => 'bg-primary-light',
    10 => 'bg-danger', 11 => 'bg-danger',
    12 => 'bg-danger', 13 => 'bg-danger', 14 => 'bg-danger',
    18 => 'bg-primary-light', 19 => 'bg-success'
];
$background_class = $is_edit_mode ? 'bg-danger' : ($bg_colors[$pro_tybe] ?? 'bg-neutral-500');

// Lazy Loading: إنشاء العناصر فقط عند الحاجة
$invoice_elements = null;
function getInvoiceElements() {
    global $invoice_elements, $pro_tybe, $is_edit_mode, $invoice_data, $conn;
    
    if ($invoice_elements === null && $pro_tybe !== null) {
        try {
            $invoice_elements = InvoiceElementFactory::createAllElements(
                $pro_tybe, 
                $is_edit_mode, 
                $invoice_data, 
                $conn
            );
        } catch (Exception $e) {
            error_log("Error creating invoice elements: " . $e->getMessage());
            $invoice_elements = [];
        }
    }
    
    return $invoice_elements;
}
?>

<?php $salesCssVer = filemtime('dist/css/sales.css'); ?>
<!-- Preload Critical CSS -->
<link rel="preload" href="dist/css/sales.css?v=<?= $salesCssVer ?>" as="style">

<!-- Load Critical CSS Inline (for faster First Paint) -->
<style>
    /* Critical CSS - يتم تحميله مباشرة */
    .content-wrapper { background: var(--bg-main, #f1f5f9); }
    .card { border: 1px solid var(--border-color, #e2e8f0); border-radius: 12px; box-shadow: var(--shadow-sm, 0 1px 3px rgba(0,0,0,0.1)); background: var(--bg-surface, #fff); }
    .card-body { padding: 1rem; }
    .bg-neutral-50 { background-color: var(--bg-surface-alt, #EAE0CF); }
    .bg-primary { background-color: #4B5694; }
    .bg-primary-light { background-color: #7288AE; }
    .bg-danger { background-color: #dc2626; }
    .bg-neutral-500 { background-color: #71717a; }
    .hadi-wonder { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
    .invoice-footer-fixed {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 250px;
        z-index: 1020;
        background: var(--bg-surface, #fff);
        border-top: 1px solid var(--border-color, #e2e8f0);
        box-shadow: var(--shadow-md, 0 -6px 16px rgba(15, 23, 42, 0.08));
        padding: 6px 8px 8px;
    }
    @media (min-width: 992px) {
        body.sidebar-mini.sidebar-collapse .invoice-footer-fixed {
            right: 4.6rem;
        }
    }
    @media (max-width: 767.98px) {
        .invoice-footer-fixed { right: 0; }
        body.sidebar-open .invoice-footer-fixed { right: 250px; }
    }
    body.sales-invoice-page .show-keyboard-help {
        bottom: calc(var(--invoice-footer-h, 240px) + 12px);
    }
    @media print {
        .invoice-footer-fixed {
            position: static !important;
            box-shadow: none !important;
            right: auto !important;
        }
    }
</style>

<!-- Load Non-Critical CSS Async -->
<link rel="stylesheet" href="dist/css/sales.css?v=<?= $salesCssVer ?>" media="print" onload="this.media='all'; this.onload=null;">
<link rel="stylesheet" href="dist/css/keyboard-hints.css" media="print" onload="this.media='all'; this.onload=null;">
<noscript>
    <link rel="stylesheet" href="dist/css/sales.css?v=<?= $salesCssVer ?>">
    <link rel="stylesheet" href="dist/css/keyboard-hints.css">
</noscript>

<div class="content-wrapper">
<script>document.body.classList.add('sales-invoice-page');</script>
<section class="content-header">
<div class="container-fluid p-0 m-0">

<input type="hidden" name="pro_tybe" value="<?php echo htmlspecialchars($pro_tybe ?? ''); ?>">

<center>
<h4 class="font-thin text-md <?php echo $background_class; ?> text-white hadi-wonder" style="font-size:2em;padding:10px">
    <?php echo htmlspecialchars($invoice_title); ?>
</h4>
</center>

<?php
// Lazy Loading: تحميل Modal فقط عند الحاجة
$elements = getInvoiceElements();
if (!empty($elements['add_item_modal'])) {
    echo $elements['add_item_modal']->render();
}
?>

<div class="card">
  <div class="card-body p-0 m-0">
          <?php
          // صف الإدخال موجود داخل render() مباشرة تحت هيدر الجدول
          ?>

            <?php 
            // تحديد action الفورم بناءً على الوضع
            $form_action = $is_edit_mode ? 'do/doedit_invoice.php' : 'do/doadd_invoice.php';
            ?>
        
            <form action="<?php echo $form_action; ?>" method="post" id="myForm2" novalidate>
                <input type="hidden" value="<?php echo $opid ?? ''; ?>" name="ot_id">
                
                <?php
                // Lazy Loading: عرض العناصر فقط عند الحاجة
                if (!empty($elements['header'])) {
                    echo $elements['header']->render();
                }
                
                if (!empty($elements['details'])) {
                    echo $elements['details']->render();
                }
                
                if (!empty($elements['footer'])) {
                    echo $elements['footer']->render();
                }
                ?>
            </form>
        </div>    
    </div>    

    <?php include('elements/sales/ops.php'); ?>

</div>
</section>
</div>

<?php if ((int) ($pro_tybe ?? 0) === INVOICE_TYPES['sale'] && Can::check('pos.close_shift')) { ?>
<style>
#closeShiftModal { z-index: 1060; }
#closeShiftModal .btn-close {
    box-sizing: content-box;
    width: 1em;
    height: 1em;
    padding: .25em;
    border: 0;
    opacity: .6;
    background: transparent url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23000'%3e%3cpath d='M.293.293a1 1 0 011.414 0L8 6.586 14.293.293a1 1 0 111.414 1.414L9.414 8l6.293 6.293a1 1 0 01-1.414 1.414L8 9.414l-6.293 6.293a1 1 0 01-1.414-1.414L6.586 8 .293 1.707a1 1 0 010-1.414z'/%3e%3c/svg%3e") center/1em auto no-repeat;
}
</style>
<script>window.shiftCloseReload = false;</script>
<?php include('elements/pos/shift_close_modal.php'); ?>
<?php } ?>

<!-- زر إظهار اختصارات الكيبورد -->
<button class="show-keyboard-help" id="showKeyboardHelp" title="اختصارات الكيبورد">
    ⌨️
</button>

<!-- نافذة المساعدة -->
<div class="keyboard-help" id="keyboardHelp" style="display: none;">
    <button class="close-btn" onclick="document.getElementById('keyboardHelp').style.display='none'">×</button>
    <h4>⌨️ اختصارات الكيبورد</h4>
    <ul style="direction: rtl; text-align: right;">
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">الصنف السابق (نفس الحقل)</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">↑</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">الصنف التالي (نفس الحقل)</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">↓</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">الحقل السابق في الصنف</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">→</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">الحقل التالي في الصنف</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">←</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">الحقل التالي</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">Tab</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">الحقل السابق</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">Shift+Tab</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">الحقل التالي ثم الصنف التالي</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">Enter</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">إلغاء/إغلاق</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">Esc</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">إضافة صف جديد</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">Alt+N</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">حقل الخصم</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">F6</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">حقل المدفوع</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">F7</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">حفظ وطباعة</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">F11</kbd> أو <kbd style="direction: ltr; unicode-bidi: isolate;">Alt+P</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">حفظ</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">F12</kbd> أو <kbd style="direction: ltr; unicode-bidi: isolate;">Alt+S</kbd>
        </li>
        <li style="display: flex; justify-content: space-between; direction: rtl;">
            <span style="direction: rtl;">إظهار/إخفاء المساعدة</span> 
            <kbd style="direction: ltr; unicode-bidi: isolate;">Alt+H</kbd>
        </li>
    </ul>
</div>

<script>
// إظهار/إخفاء نافذة المساعدة بالضغط على الزر
document.getElementById('showKeyboardHelp')?.addEventListener('click', function(e) {
    e.preventDefault();
    e.stopPropagation();
    const helpDiv = document.getElementById('keyboardHelp');
    if (helpDiv.style.display === 'none') {
        helpDiv.style.display = 'block';
    } else {
        helpDiv.style.display = 'none';
    }
});

// تم نقل معالج Alt+H إلى keyboard_navigation.js
</script>

<style>
/* تعطيل أسهم spinner على حقول الأرقام في صفوف الفاتورة */
#itmrow input[type="number"]::-webkit-inner-spin-button,
#itmrow input[type="number"]::-webkit-outer-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
#itmrow input[type="number"] {
    -moz-appearance: textfield;
}
</style>

<?php 
$extra_footer_scripts = '';

if (isset($_GET['success']) && $_GET['success'] == '1') {
    $saved_message = $_SESSION['success_message'] ?? 'تم الحفظ بنجاح';
    unset($_SESSION['success_message']);
    $new_q = $_GET['q'] ?? 'sale';
    $extra_footer_scripts .= "<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof Swal === 'undefined') return;
        Swal.fire({
            type: 'success',
            title: 'تم بنجاح',
            html: " . json_encode($saved_message, JSON_UNESCAPED_UNICODE) . ",
            confirmButtonText: 'حسناً',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(function(result) {
            if (result.value === true || result.isConfirmed === true) {
                window.location.href = 'sales.php?q=' + encodeURIComponent(" . json_encode($new_q, JSON_UNESCAPED_UNICODE) . ");
            }
        });
    });
    </script>";
}

$salesJsVer = filemtime('js/sales.js');
$sales0JsVer = filemtime('js/sales0.js');
$keyboardNavVer = filemtime('js/keyboard_navigation.js');
$extra_footer_scripts .= '
<script>
(function () {
    var footer = document.getElementById("invoiceFooter");
    var table = document.querySelector(".itemtable");
    if (!footer || !table) return;

    function fit() {
        var footerH = footer.offsetHeight || 0;
        document.documentElement.style.setProperty("--invoice-footer-h", footerH + "px");
        var top = table.getBoundingClientRect().top;
        if (top < 80) top = 80;
        var ops = document.getElementById("operations");
        var opsH = 0;
        if (ops && window.getComputedStyle(ops).display !== "none") {
            opsH = ops.offsetHeight || 0;
        }
        var content = document.querySelector(".content-wrapper");
        if (content) content.style.paddingBottom = (opsH > 0 ? footerH + 12 : 8) + "px";
        var h = window.innerHeight - top - footerH - opsH - 10;
        if (h < 140) h = 140;
        table.style.height = h + "px";
    }

    fit();
    window.addEventListener("resize", fit);
    window.addEventListener("load", fit);
    if (window.ResizeObserver) {
        new ResizeObserver(fit).observe(footer);
    }
    document.getElementById("showOps")?.addEventListener("click", function () {
        setTimeout(fit, 30);
    });
    if (window.jQuery) {
        jQuery(document).on("collapsed.lte.pushmenu shown.lte.pushmenu", function () {
            setTimeout(fit, 320);
        });
    }
})();
</script>
<script src="js/sales.js?v=' . $salesJsVer . '"></script>
<script src="js/sales0.js?v=' . $sales0JsVer . '"></script>
<script src="js/keyboard_navigation.js?v=' . $keyboardNavVer . '"></script>
';

include('includes/footer.php');

if (defined('DEBUG_MODE') && DEBUG_MODE) {
    $page_end_time = microtime(true);
    $page_load_time = ($page_end_time - $page_start_time) * 1000;
    error_log("Sales page load time: " . number_format($page_load_time, 2) . " ms");
}

ob_end_flush();

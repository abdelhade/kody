<?php 
include('includes/header.php'); 
include('includes/navbar.php'); 
include('includes/sidebar.php'); 


$q = isset($_GET['q']) ? $_GET['q'] : "all";  // استقبال قيمة q من GET
$today = date('Y-m-d'); // تعريف اليوم الحالي
$strtdate = isset($_GET['strtdate']) ? $conn->real_escape_string($_GET['strtdate']) : null;
$enddate = isset($_GET['enddate']) ? $conn->real_escape_string($_GET['enddate']) : null;
$search = isset($_GET['search']) ? $_GET['search'] : null;
$filter_delivery = isset($_GET['delivery_person']) ? intval($_GET['delivery_person']) : 0;
$filter_order_type = isset($_GET['order_type']) ? trim($_GET['order_type']) : '';
$filter_pro_tybe = isset($_GET['pro_tybe']) ? intval($_GET['pro_tybe']) : 0;
$id_from = isset($_GET['id_from']) ? max(0, intval($_GET['id_from'])) : 0;
$id_to = isset($_GET['id_to']) ? max(0, intval($_GET['id_to'])) : 0;
$date_field = isset($_GET['date_field']) && in_array($_GET['date_field'], ['pro_date', 'crtime']) ? $_GET['date_field'] : 'pro_date';
$allowed_order_types = ['takeaway', 'table', 'delivery', 'dine_in'];
if (!in_array($filter_order_type, $allowed_order_types, true)) {
    $filter_order_type = '';
}

// التحقق من صيغة التاريخ
if ($strtdate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $strtdate)) $strtdate = null;
if ($enddate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $enddate)) $enddate = null;

$dateFilter = "";
// سيتم تعريف dateFilter بـ alias ot. في الأسفل مع الـ JOIN

$searchFilter = "";
if ($search) {
    $search = $conn->real_escape_string($search);
    $searchFilter = "AND (ot.id LIKE '%$search%' OR ot.pro_id LIKE '%$search%' OR ot.info LIKE '%$search%' OR ot.jal_name LIKE '%$search%' OR acc1.aname LIKE '%$search%' OR acc2.aname LIKE '%$search%')";
}

$extraFilter = "";
if ($filter_delivery > 0) {
    $extraFilter .= " AND (
        ot.delivery_person_id = $filter_delivery
        OR (
            (ot.delivery_person_id IS NULL OR ot.delivery_person_id = 0)
            AND ot.emp2_id = $filter_delivery
            AND (ot.order_type = 'delivery' OR ot.info LIKE '%دليفري%' OR ot.info LIKE '%مندوب التوصيل%')
        )
    )";
}
if ($filter_order_type !== '') {
    if ($filter_order_type === 'delivery') {
        $extraFilter .= " AND (ot.order_type = 'delivery' OR ot.info LIKE '%نوع الطلب: دليفري%')";
    } elseif ($filter_order_type === 'table') {
        $extraFilter .= " AND (ot.order_type = 'table' OR ot.info LIKE '%نوع الطلب: طاولة%' OR ot.info LIKE '%طاولة:%')";
    } elseif ($filter_order_type === 'takeaway') {
        $extraFilter .= " AND (
            ot.order_type = 'takeaway'
            OR (
                (ot.order_type IS NULL OR ot.order_type = '')
                AND (ot.info IS NULL OR ot.info = '' OR ot.info LIKE '%تيك أواي%')
            )
        )
        AND (ot.order_type IS NULL OR ot.order_type = '' OR ot.order_type = 'takeaway')
        AND (ot.info IS NULL OR (ot.info NOT LIKE '%نوع الطلب: دليفري%' AND ot.info NOT LIKE '%نوع الطلب: طاولة%'))";
    } elseif ($filter_order_type === 'dine_in') {
        $extraFilter .= " AND ot.order_type = 'dine_in'";
    }
}
if ($filter_pro_tybe > 0 && ($q === 'all' || $q === '')) {
    $extraFilter .= " AND ot.pro_tybe = $filter_pro_tybe";
}
// فلتر المعرّف (ot.id): من فقط = معرّف واحد بالظبط، من + إلى = رينج، إلى فقط = لحد المعرّف ده
if ($id_from > 0 && $id_to > 0) {
    $idLo = min($id_from, $id_to);
    $idHi = max($id_from, $id_to);
    $extraFilter .= " AND ot.id BETWEEN $idLo AND $idHi";
} elseif ($id_from > 0) {
    $extraFilter .= " AND ot.id = $id_from";
} elseif ($id_to > 0) {
    $extraFilter .= " AND ot.id <= $id_to";
}

// Sorting
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : '';
$dir = isset($_GET['dir']) && strtolower($_GET['dir']) === 'asc' ? 'asc' : 'desc';
$dir_sql = strtoupper($dir);

$sort_map = [
    'id' => 'ot.id',
    'date' => 'ot.crtime',
    'crtime' => 'ot.crtime',
    'pro_date' => 'ot.pro_date',
    'type' => 'pt.pname',
    'payment' => 'ot.fat_net',
    'value' => 'ot.pro_value',
    'pro_value' => 'ot.pro_value',
    'net' => 'ot.fat_net',
    'fat_net' => 'ot.fat_net',
    'profit' => 'profit_after_disc',
    'acc1' => 'acc1.aname',
    'acc2' => 'acc2.aname',
    'store' => 'st.aname',
    'emp' => 'emp.aname',
    'driver' => 'drv.aname',
    'user' => 'u.uname',
    'shift' => 'ot.shift_id',
];

$order_by = "ot.id DESC";
if (!empty($sort) && isset($sort_map[$sort])) {
    $order_by = $sort_map[$sort] . " " . $dir_sql . ", ot.id " . $dir_sql;
}

// Pagination
$limit = 9999;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Base JOIN query for search support (acc1 = supplier/client, acc2 = opposite account)
$join_clause = "FROM ot_head ot
    LEFT JOIN acc_head acc1 ON acc1.id = ot.acc1
    LEFT JOIN acc_head acc2 ON acc2.id = ot.acc2
    LEFT JOIN acc_head st ON st.id = ot.store_id
    LEFT JOIN acc_head emp ON emp.id = ot.emp_id
    LEFT JOIN users u ON u.id = ot.user
    LEFT JOIN pro_tybes pt ON pt.id = ot.pro_tybe
    LEFT JOIN acc_head drv ON drv.id = COALESCE(
        NULLIF(ot.delivery_person_id, 0),
        IF(ot.emp2_id IS NOT NULL AND ot.emp2_id <> 0 AND ot.emp2_id <> ot.emp_id AND (ot.order_type = 'delivery' OR ot.info LIKE '%دليفري%' OR ot.info LIKE '%مندوب التوصيل%'), ot.emp2_id, NULL)
    )";

// تكلفة البنود + الربح بعد الخصم (fat_net - التكلفة) بدل ot.profit المخزّن قبل الخصم
$line_cost_sql = "CASE
        WHEN ot.pro_tybe IN (3, 9) THEN COALESCE((
            SELECT SUM(fd.qty_out * fd.cost_price) FROM fat_details fd
            WHERE fd.fatid = ot.id AND fd.isdeleted = 0
        ), 0)
        WHEN ot.pro_tybe IN (10, 11) THEN COALESCE((
            SELECT SUM(fd.qty_in * fd.cost_price) FROM fat_details fd
            WHERE fd.fatid = ot.id AND fd.isdeleted = 0
        ), 0)
        ELSE COALESCE(ot.fat_cost, 0)
    END";
$select_fields = "ot.*, 
    drv.aname AS driver_name, 
    acc1.aname AS acc1_name, 
    acc2.aname AS acc2_name, 
    st.aname AS store_name, 
    emp.aname AS emp_name, 
    u.uname AS user_name, 
    pt.pname AS pro_type_name,
    (CASE
        WHEN ot.pro_tybe IN (3, 9, 11) OR (ot.pro_tybe = 10 AND IFNULL(ot.info, '') LIKE '%مردود مبيعات%') THEN 1
        WHEN ot.pro_tybe IN (1, 2, 16) AND EXISTS (
            SELECT 1 FROM ot_head sd
            WHERE sd.id = ot.op2 AND sd.isdeleted = 0
              AND (sd.pro_tybe IN (3, 9, 11) OR (sd.pro_tybe = 10 AND IFNULL(sd.info, '') LIKE '%مردود مبيعات%'))
        ) THEN 1
        ELSE 0
    END) AS in_shift_scope,
    ($line_cost_sql) AS line_cost,
    (COALESCE(ot.fat_net, 0) - ($line_cost_sql)) AS profit_after_disc";

// Replace date filter to use ot. alias
// يمكن الفلترة حسب تاريخ العملية (pro_date) أو تاريخ الإنشاء (crtime)
$date_column = $date_field === 'crtime' ? 'ot.crtime' : 'ot.pro_date';
$dateFilter = "";
if ($strtdate && $enddate) {
    $dateFilter = "AND DATE($date_column) BETWEEN '$strtdate' AND '$enddate'";
} elseif ($strtdate) {
    $dateFilter = "AND DATE($date_column) >= '$strtdate'";
} elseif ($enddate) {
    $dateFilter = "AND DATE($date_column) <= '$enddate'";
} else {
    $dateFilter = "AND DATE($date_column) = '$today'";
}

switch ($q) {
    case "purchase":
    case "sale_legacy": // للتوافقية
        $report_name = "مشتريات ومردودات المشتريات";
        // 4 مشتريات، 10 مردود مشتريات (من غير مرتجع المبيعات اللي بيتسجل برضه بنوع 10)
        $where_clause = "(ot.pro_tybe = 4 OR (ot.pro_tybe = 10 AND IFNULL(ot.info, '') NOT LIKE '%مردود مبيعات%')) AND ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
        break;
    case "sale":
    case "buy_legacy": // للتوافقية
        $report_name = "مبيعات وكاشير ومردودات";
        // 3 مبيعات، 9 كاشير، 11 مردود مبيعات، 10+مردود مبيعات = مرتجع POS ملابس
        $where_clause = "(ot.pro_tybe IN (3, 9, 11) OR (ot.pro_tybe = 10 AND ot.info LIKE '%مردود مبيعات%')) AND ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
        break;
    case "sales_order":
        $report_name = "أوامر البيع";
        $where_clause = "ot.pro_tybe = 13 AND ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
        break;
    case "price_offer":
        $report_name = "عروض الأسعار";
        $where_clause = "ot.pro_tybe = 14 AND ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
        break;
    case "store_transfer":
        $report_name = "تحويلات مخزنية";
        $where_clause = "ot.pro_tybe = 18 AND ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
        break;
    case "barcode_print":
        $report_name = "مستندات طباعة باركود";
        $where_clause = "ot.pro_tybe = 19 AND ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
        break;
    case "manufacturing":
        $report_name = "أوامر التصنيع";
        $where_clause = "ot.pro_tybe = 20 AND ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
        break;
    case "all":
    default:
        $q = 'all';
        $report_name = "كل العمليات";
        $where_clause = "ot.isdeleted != 1 $dateFilter $searchFilter $extraFilter";
        $resop = $conn->query("SELECT $select_fields $join_clause WHERE $where_clause ORDER BY $order_by LIMIT $limit OFFSET $offset");
}
$is_all_operations_report = ($q === 'all');
$is_sales_order_report = in_array($q, ['sales_order', 'price_offer', 'store_transfer', 'barcode_print', 'manufacturing'], true);
$order_doc_count_label = $q === 'price_offer' ? 'عدد العروض' : ($q === 'manufacturing' ? 'عدد أوامر التصنيع' : 'عدد الأوامر');
$order_doc_total_label = $q === 'price_offer' ? 'إجمالي عروض الأسعار' : ($q === 'manufacturing' ? 'إجمالي تكلفة التصنيع' : 'إجمالي أوامر البيع');

// إجماليات التقرير من السيرفر (مبيعات منفصلة عن المردود — مش جمع الاتنين)
$summary_sales = 0.0;
$summary_sales_net = 0.0;
$summary_returns = 0.0;
$summary_returns_net = 0.0;
$summary_profit = 0.0;
$summary_cost_after_returns = 0.0;
$summary_cost_after_returns_display = '0.00';
$summary_paid = 0.0;
$summary_remaining = 0.0;
// المردود: 11 مردود مبيعات + 10 مردود مشتريات/مرتجع ملابس — مش بيتضاف على المبيعات
$is_return_sql = "(ot.pro_tybe IN (10, 11))";
$is_sales_return_sql = "(ot.pro_tybe = 11 OR (ot.pro_tybe = 10 AND ot.info LIKE '%مردود مبيعات%'))";
$is_sale_sql = "(ot.pro_tybe IN (3, 9))";
if (!class_exists('InvoiceProcessor')) {
    require_once __DIR__ . '/classes/InvoiceProcessor.php';
}
$receiptType = InvoiceProcessor::ACCOUNTING_TYPES['RECEIPT'];
$paymentType = InvoiceProcessor::ACCOUNTING_TYPES['PAYMENT'];
// تقرير المشتريات: المشتريات تتسدد بسند دفع، ومردود المشتريات بيتسدد بسند قبض (عكس المبيعات)
$is_purchase_report = ($q === 'purchase' || $q === 'sale_legacy');
$saleVoucherType = $receiptType;
$returnVoucherType = $paymentType;
if ($is_purchase_report) {
    $is_sale_sql = "(ot.pro_tybe = 4)";
    $is_return_sql = "(ot.pro_tybe = 10)";
    $is_sales_return_sql = "(ot.pro_tybe = 10)"; // هنا = مردود مشتريات (بيتخصم مدفوعه من المدفوع)
    $saleVoucherType = $paymentType;
    $returnVoucherType = $receiptType;
}
if (!$is_sales_order_report && !empty($where_clause)) {
    // التكلفة = كمية × cost_price من بنود الفواتير المفلترة (مبيعات − مردود مبيعات)
    $sale_cost_sql = "COALESCE((
            SELECT SUM(fd.qty_out * fd.cost_price) FROM fat_details fd
            WHERE fd.fatid = ot.id AND fd.isdeleted = 0
        ), 0)";
    $return_cost_sql = "COALESCE((
            SELECT SUM(fd.qty_in * fd.cost_price) FROM fat_details fd
            WHERE fd.fatid = ot.id AND fd.isdeleted = 0
        ), 0)";
    $sum_sql = "SELECT
        COALESCE(SUM(CASE WHEN $is_sale_sql THEN ot.pro_value ELSE 0 END), 0) AS sales_total,
        COALESCE(SUM(CASE WHEN $is_sale_sql THEN ot.fat_net ELSE 0 END), 0) AS sales_net,
        COALESCE(SUM(CASE WHEN $is_return_sql THEN ot.pro_value ELSE 0 END), 0) AS returns_total,
        COALESCE(SUM(CASE WHEN $is_return_sql THEN ot.fat_net ELSE 0 END), 0) AS returns_net,
        COALESCE(SUM(CASE WHEN $is_sale_sql THEN (ot.fat_net - $sale_cost_sql) ELSE 0 END), 0)
          - COALESCE(SUM(CASE WHEN $is_sales_return_sql THEN (ot.fat_net - $return_cost_sql) ELSE 0 END), 0) AS profit_net,
        COALESCE(SUM(CASE WHEN $is_sale_sql THEN $sale_cost_sql ELSE 0 END), 0)
          - COALESCE(SUM(CASE WHEN $is_sales_return_sql THEN $return_cost_sql ELSE 0 END), 0) AS cost_after_returns,
        COALESCE(SUM(CASE WHEN $is_sale_sql THEN
            LEAST(
                GREATEST(COALESCE((
                    SELECT SUM(v.pro_value) FROM ot_head v
                    WHERE v.op2 = ot.id AND v.id <> ot.id
                      AND v.pro_tybe = $saleVoucherType AND v.isdeleted != 1
                ), 0), 0),
                GREATEST(COALESCE(ot.fat_net, 0), 0)
            )
        ELSE 0 END), 0)
        - COALESCE(SUM(CASE WHEN $is_sales_return_sql THEN
            LEAST(
                GREATEST(COALESCE((
                    SELECT SUM(v.pro_value) FROM ot_head v
                    WHERE v.op2 = ot.id AND v.id <> ot.id
                      AND v.pro_tybe = $returnVoucherType AND v.isdeleted != 1
                ), 0), 0),
                GREATEST(COALESCE(ot.fat_net, 0), 0)
            )
        ELSE 0 END), 0) AS paid_total
        $join_clause
        WHERE $where_clause";
    $sum_res = $conn->query($sum_sql);
    if ($sum_res && ($sum_row = $sum_res->fetch_assoc())) {
        $summary_sales = (float) $sum_row['sales_total'];
        $summary_sales_net = (float) $sum_row['sales_net'];
        $summary_returns = (float) $sum_row['returns_total'];
        $summary_returns_net = (float) $sum_row['returns_net'];
        $summary_profit = (float) $sum_row['profit_net'];
        $summary_cost_after_returns = (float) $sum_row['cost_after_returns'];
        $summary_paid = (float) $sum_row['paid_total'];
        $summary_remaining = max(0, $summary_sales_net - $summary_returns_net - $summary_paid);
    }
    $summary_cost_after_returns_display = $summary_cost_after_returns < 0
        ? '(' . number_format(abs($summary_cost_after_returns), 2, '.', '') . ')'
        : number_format($summary_cost_after_returns, 2, '.', '');
}
$summary_net = $summary_sales - $summary_returns;
$summary_net_after = $summary_sales_net - $summary_returns_net;

// خيارات العرض المحفوظة في الكوكيز (أعمدة مخفية / كروت الملخص / عرض مضغوط)
$opsViewCols = 17; // عدد أعمدة الجدول (آخر عمود = معرف/عمليات ومينفعش يتخفى)
$opsView = ['hidden' => [], 'summary' => 1, 'compact' => 0];
if (!empty($_COOKIE['ops_summary_view'])) {
    $opsCookie = json_decode((string) $_COOKIE['ops_summary_view'], true);
    if (is_array($opsCookie)) {
        foreach ((array) ($opsCookie['hidden'] ?? []) as $hiddenIdx) {
            $hiddenIdx = (int) $hiddenIdx;
            if ($hiddenIdx >= 0 && $hiddenIdx < $opsViewCols - 1) {
                $opsView['hidden'][$hiddenIdx] = $hiddenIdx;
            }
        }
        $opsView['hidden'] = array_values($opsView['hidden']);
        $opsView['summary'] = (isset($opsCookie['summary']) && (int) $opsCookie['summary'] === 0) ? 0 : 1;
        $opsView['compact'] = !empty($opsCookie['compact']) ? 1 : 0;
    }
}
$opsViewCss = '';
foreach ($opsView['hidden'] as $hiddenIdx) {
    $opsViewCss .= '#operationsTable tr > :nth-child(' . ($hiddenIdx + 1) . '){display:none !important}';
}
if (!$opsView['summary']) {
    $opsViewCss .= '.summary-cards{display:none !important}';
}
if ($opsView['compact']) {
    $opsViewCss .= '#operationsTable td,#operationsTable th{padding:.15rem .3rem !important;font-size:.82rem}';
}
?>
<style id="opsViewStyle"><?= $opsViewCss ?></style>

<div class="content-wrapper">

<?php if (isset($_GET['success']) && $_GET['success'] == 1): ?>
<div class="alert alert-success alert-dismissible fade show mx-3 mt-2" role="alert" style="border-radius:8px;">
    <i class="fas fa-check-circle me-2"></i> تم التعديل بنجاح
    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
        <span aria-hidden="true">&times;</span>
    </button>
</div>
<?php endif; ?>
    <section class="content-header">
        <div class="container-fluid">
            <div class="card">
                <div class="card-header">
                    <h3><?= $is_all_operations_report ? 'تقرير كل العمليات' : ('محلل العمل اليومي - ' . $report_name) ?>
                    <?php if ($q === 'manufacturing' && Can::check('manufacturing.add')) { ?>
                        <a href="manufacturing.php" class="btn btn-sm btn-primary mr-2">أمر تصنيع</a>
                    <?php } ?>
                    </h3>
                    
                    <?php if (isset($_GET['success']) && $_GET['success'] == 'deleted'): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fa fa-check-circle"></i> تم حذف الفاتورة بنجاح
                            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                    <?php endif; ?>
              
                    <div class="mb-2">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-outline-secondary quick-date" data-range="today">اليوم</button>
                            <button type="button" class="btn btn-outline-secondary quick-date" data-range="7">آخر 7 أيام</button>
                            <button type="button" class="btn btn-outline-secondary quick-date" data-range="30">آخر 30 يوم</button>
                            <button type="button" class="btn btn-outline-secondary quick-date" data-range="all">الإجمالي</button>
                        </div>
                        <?= kody_export_excel_button(
                            '#operationsTable',
                            'تقرير_' . $report_name,
                            'محلل العمل اليومي - ' . $report_name,
                            [
                                'class' => 'btn btn-outline-success btn-sm ml-2',
                                'sheet' => 'العمليات',
                                'summarySelector' => '#dailySalesSummary',
                            ]
                        ) ?>
                        <div class="d-inline-block position-relative ml-2" id="opsViewWrap">
                            <button type="button" class="btn btn-outline-primary btn-sm" id="opsViewBtn" title="اختيار الأعمدة وخيارات العرض (بتتحفظ على الجهاز)">
                                <i class="fa fa-sliders-h"></i> خيارات العرض
                            </button>
                            <div id="opsViewPanel" class="card shadow" style="display:none; position:absolute; z-index:1050; top:100%; right:0; min-width:300px; max-height:70vh; overflow:auto; margin-top:4px;">
                                <div class="card-body p-2 text-right">
                                    <div class="font-weight-bold mb-1">الأعمدة</div>
                                    <div id="opsViewCols" class="row no-gutters"></div>
                                    <hr class="my-2">
                                    <div class="custom-control custom-checkbox mb-1">
                                        <input type="checkbox" class="custom-control-input" id="opsViewSummary">
                                        <label class="custom-control-label" for="opsViewSummary">إظهار كروت الملخص</label>
                                    </div>
                                    <div class="custom-control custom-checkbox mb-2">
                                        <input type="checkbox" class="custom-control-input" id="opsViewCompact">
                                        <label class="custom-control-label" for="opsViewCompact">عرض مضغوط (صفوف أصغر)</label>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="opsViewReset">إعادة الضبط</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <form action="" method="get" id="filterForm">
                    <?php
                        $strtdate_display = $strtdate ?: date("Y-m-d");
                        $enddate_display = $enddate ?: date("Y-m-d");
                        ?>
                        <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                        <input type="hidden" name="sort" id="sortInput" value="<?= htmlspecialchars($sort) ?>">
                        <input type="hidden" name="dir" id="dirInput" value="<?= htmlspecialchars(strtolower($dir)) ?>">
                        <div class="row">
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>نوع التاريخ</label>
                                <select class="form-control" name="date_field">
                                    <option value="pro_date" <?= $date_field === 'pro_date' ? 'selected' : '' ?>>تاريخ العملية</option>
                                    <option value="crtime" <?= $date_field === 'crtime' ? 'selected' : '' ?>>تاريخ الإنشاء</option>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>من تاريخ</label>
                                <input class="form-control" type="date" value="<?= $strtdate_display ?>" name="strtdate">
                            </div>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>إلى تاريخ</label>
                                <input class="form-control" type="date" value="<?= $enddate_display ?>" name="enddate">
                            </div>
                            <?php if ($is_all_operations_report) { ?>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>نوع العملية</label>
                                <select class="form-control" name="pro_tybe">
                                    <option value="">الكل</option>
                                    <?php
                                    $res_types = $conn->query("SELECT id, pname FROM pro_tybes ORDER BY id");
                                    if ($res_types) {
                                        while ($pt = $res_types->fetch_assoc()) {
                                            $sel = ($filter_pro_tybe === (int)$pt['id']) ? 'selected' : '';
                                            echo '<option value="' . (int)$pt['id'] . '" ' . $sel . '>' . htmlspecialchars($pt['pname']) . '</option>';
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                            <?php } ?>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>نوع الأوردر</label>
                                <select class="form-control" name="order_type">
                                    <option value="">الكل</option>
                                    <option value="takeaway" <?= $filter_order_type === 'takeaway' ? 'selected' : '' ?>>تيك أواي</option>
                                    <option value="table" <?= $filter_order_type === 'table' ? 'selected' : '' ?>>طاولة</option>
                                    <option value="delivery" <?= $filter_order_type === 'delivery' ? 'selected' : '' ?>>دليفري</option>
                                    <option value="dine_in" <?= $filter_order_type === 'dine_in' ? 'selected' : '' ?>>صالة</option>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>الدليفري (الطيار)</label>
                                <select class="form-control" name="delivery_person">
                                    <option value="">الكل</option>
                                    <?php
                                    $res_drivers = $conn->query("SELECT id, aname, code FROM acc_head WHERE code LIKE '126%' AND isdeleted = 0 ORDER BY aname");
                                    if ($res_drivers) {
                                        while ($drv = $res_drivers->fetch_assoc()) {
                                            $sel = ($filter_delivery == (int)$drv['id']) ? 'selected' : '';
                                            echo '<option value="' . (int)$drv['id'] . '" ' . $sel . '>' . htmlspecialchars($drv['aname']) . '</option>';
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>المعرّف (رقم أو من)</label>
                                <input class="form-control" type="number" min="1" value="<?= $id_from > 0 ? $id_from : '' ?>" name="id_from" placeholder="مثلاً 2145">
                            </div>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>إلى معرّف (رينج)</label>
                                <input class="form-control" type="number" min="1" value="<?= $id_to > 0 ? $id_to : '' ?>" name="id_to" placeholder="مثلاً 2179">
                            </div>
                            <div class="col-md-2 col-sm-6 col-12 mb-2">
                                <label>بحث (رقم الفاتورة، <?= $q === 'purchase' ? 'المورد' : 'العميل' ?>، البيان)</label>
                                <input class="form-control" type="text" value="<?= htmlspecialchars($search ?? '') ?>" name="search" placeholder="ابحث هنا...">
                            </div>
                            <div class="col-md-2 col-12 mb-2">
                                <label class="d-none d-md-block">&nbsp;</label>
                                <div class="btn-group w-100">
                                    <button class="btn btn-primary" type="submit" style="flex: 2;">
                                        <i class="fa fa-search"></i> بحث
                                    </button>
                                    <button class="btn btn-info" type="button" id="toggleFiltersBtn" style="flex: 1;" title="تصفية الحقول">
                                        <i class="fa fa-filter"></i>
                                    </button>
                                    <button class="btn btn-dark" type="button" onclick="printBrutal()" style="flex: 1;" title="طباعة بتنسيق Brutal">
                                        <i class="fas fa-print"></i>
                                    </button>
                                    <label class="btn btn-outline-secondary mb-0 d-flex align-items-center justify-content-center" style="flex: 1.6; gap: 4px; cursor: pointer;" title="طباعة الفاتورة كإيصال كاشير بدل A4">
                                        <input type="checkbox" id="printCashierCheck">
                                        <span>كاشير</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                    </form>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered table-sm" id="operationsTable" data-page-length="10">
                            <thead>
                                <tr>
                                    <th class="sortable text-nowrap" data-col="0" data-type="number" data-sort-key="num" title="انقر للترتيب"># <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="1" data-type="date" data-sort-key="pro_date" title="التاريخ المحاسبي للعملية (يظهر في التقارير)">تاريخ العملية <i class="fa fa-sort text-muted sort-icon ms-1"></i><br><small class="text-muted" style="font-weight:normal;">(محاسبي)</small></th>
                                    <th class="sortable text-nowrap" data-col="2" data-type="date" data-sort-key="crtime" title="وقت إدخال الفاتورة في النظام">تاريخ الإنشاء <i class="fa fa-sort text-muted sort-icon ms-1"></i><br><small class="text-muted" style="font-weight:normal;">(فعلي)</small></th>
                                    <th class="sortable text-nowrap" data-col="3" data-type="text" data-sort-key="type" title="انقر للترتيب">اسم العملية <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="4" data-type="text" data-sort-key="payment" title="انقر للترتيب">طريقة الدفع <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="5" data-type="number" data-sort-key="pro_value" title="انقر للترتيب">قيمة العملية <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="6" data-type="number" data-sort-key="fat_net" title="انقر للترتيب">صافي العملية <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="7" data-type="number" data-sort-key="paid" title="انقر للترتيب">المدفوع <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="8" data-type="text" data-sort-key="acc1" title="انقر للترتيب">الحساب <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="9" data-type="text" data-sort-key="acc2" title="انقر للترتيب">الحساب المقابل <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="10" data-type="text" data-sort-key="store" title="انقر للترتيب">المخزن <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="11" data-type="text" data-sort-key="emp" title="انقر للترتيب">الموظف <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="12" data-type="text" data-sort-key="driver" title="انقر للترتيب">الطيار <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="13" data-type="number" data-sort-key="profit" title="الربح بعد خصم الفاتورة (الصافي − التكلفة)">الربح بعد الخصم <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="14" data-type="text" data-sort-key="user" title="انقر للترتيب">المستخدم <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="15" data-type="number" data-sort-key="shift" title="رقم الشيفت: أخضر = مفتوح، بني = مقفول">الشيفت <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                    <th class="sortable text-nowrap" data-col="16" data-type="number" data-sort-key="id" title="انقر للترتيب">معرف <i class="fa fa-sort text-muted sort-icon ms-1"></i></th>
                                </tr>
                                <tr id="filterRow" style="display: none;">
                                    <td></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="1" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="2" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="3" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="4" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="5" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="6" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="7" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="8" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="9" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="10" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="11" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="12" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="13" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="14" placeholder="فلتر..."></td>
                                    <td><input type="text" class="form-control form-control-sm column-filter" data-col-idx="15" placeholder="فلتر..."></td>
                                    <td></td>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $x = $offset; // بدء العد من الـ offset
                                if (!class_exists('InvoiceProcessor')) {
                                    require_once __DIR__ . '/classes/InvoiceProcessor.php';
                                }
                                $canInvOperations = Can::check('items.pricing');
                                $canSettleCredit = Can::check('receipts.add');
                                while ($rowop = $resop->fetch_assoc()) {
                                    $x++;
                                    $proid = $rowop['id'];
                                    $tybe = $rowop['pro_tybe'];
                                    // 10/11 مردود — يتخصموا من الصافي ومش يدخلوا في إجمالي المبيعات
                                    $is_return = in_array((int) $tybe, [
                                        InvoiceProcessor::INVOICE_TYPES['PURCHASE_RETURN'],
                                        InvoiceProcessor::INVOICE_TYPES['SALES_RETURN'],
                                    ], true);
                                    $is_sales_return = (int) $tybe === InvoiceProcessor::INVOICE_TYPES['SALES_RETURN']
                                        || ((int) $tybe === InvoiceProcessor::INVOICE_TYPES['PURCHASE_RETURN']
                                            && strpos((string) ($rowop['info'] ?? ''), 'مردود مبيعات') !== false);
                                    $is_sale = in_array((int) $tybe, [
                                        InvoiceProcessor::INVOICE_TYPES['SALES'],
                                        InvoiceProcessor::INVOICE_TYPES['POS'],
                                    ], true);
                                    $is_sales_order = in_array((int) $tybe, [13, 14, 18, 19], true);
                                    $is_purchase = (int) $tybe === InvoiceProcessor::INVOICE_TYPES['PURCHASE'];
                                    $is_purchase_return = (int) $tybe === InvoiceProcessor::INVOICE_TYPES['PURCHASE_RETURN'] && !$is_sales_return;
                                    ?>
                                    <?php
                                    $pro_type_display = !empty($rowop['pro_type_name']) ? $rowop['pro_type_name'] : ($conn->query("SELECT pname FROM pro_tybes WHERE id = $tybe")->fetch_assoc()['pname'] ?? '');
                                    $acc1_display = !empty($rowop['acc1_name']) ? $rowop['acc1_name'] : (!empty($rowop['acc1']) ? ($conn->query("SELECT aname FROM acc_head WHERE id = " . intval($rowop['acc1']))->fetch_assoc()['aname'] ?? '') : '');
                                    $acc2_display = !empty($rowop['acc2_name']) ? $rowop['acc2_name'] : (!empty($rowop['acc2']) ? ($conn->query("SELECT aname FROM acc_head WHERE id = " . intval($rowop['acc2']))->fetch_assoc()['aname'] ?? '') : '');
                                    $store_display = !empty($rowop['store_name']) ? $rowop['store_name'] : ($rowop['store_id'] > 0 ? ($conn->query("SELECT aname FROM acc_head WHERE id = " . intval($rowop['store_id']))->fetch_assoc()['aname'] ?? '') : '');
                                    $emp_display = !empty($rowop['emp_name']) ? $rowop['emp_name'] : ($rowop['emp_id'] > 0 ? ($conn->query("SELECT aname FROM acc_head WHERE id = " . intval($rowop['emp_id']))->fetch_assoc()['aname'] ?? '') : '');
                                    $driver_display = !empty($rowop['driver_name']) ? $rowop['driver_name'] : '';
                                    $user_display = !empty($rowop['user_name']) ? $rowop['user_name'] : (!empty($rowop['user']) ? ($conn->query("SELECT uname FROM users WHERE id = " . intval($rowop['user']))->fetch_assoc()['uname'] ?? '') : '');
                                    $invoice_id = intval($rowop['id']);
                                    $paid_amount = 0;
                                    if (!$is_sales_order) {
                                        // مبيعات: سند قبض | مردود مبيعات: سند دفع | مشتريات: سند دفع | مردود مشتريات: سند قبض
                                        $payment_type_filter = ($is_sale || $is_purchase_return)
                                            ? " AND pro_tybe = $receiptType"
                                            : (($is_sales_return || $is_purchase) ? " AND pro_tybe = $paymentType" : '');
                                        $paid_query = $conn->query("SELECT SUM(pro_value) as paid FROM ot_head WHERE op2 = $invoice_id AND isdeleted != 1$payment_type_filter");
                                        $paid_amount = ($paid_query && $row_paid = $paid_query->fetch_assoc()) ? (float)($row_paid['paid'] ?? 0) : 0;
                                        if ($is_sale || $is_sales_return || $is_purchase || $is_purchase_return) {
                                            $paid_amount = min(max($paid_amount, 0), max((float) $rowop['fat_net'], 0));
                                        }
                                    }
                                    $payment_sort_val = $is_sales_order ? 0 : ($paid_amount < (float)$rowop['fat_net'] ? 1 : 2);
                                    ?>
                                    <tr class="<?= $is_return ? 'table-danger' : '' ?>" data-doc-kind="<?= $is_sales_return ? 'sales-return' : ($is_purchase_return ? 'purchase-return' : ($is_return ? 'return' : ($is_sales_order ? 'order' : 'sale'))) ?>">
                                        <td data-sort="<?= $x ?>"><?= $x ?></td>
                                        <td data-sort="<?= htmlspecialchars($rowop['pro_date'] ?? '') ?>">
                                            <span class="font-weight-bold text-dark">
                                                <?= htmlspecialchars($rowop['pro_date'] ?? '') ?>
                                            </span>
                                        </td>
                                        <td data-sort="<?= htmlspecialchars($rowop['crtime'] ?? '') ?>">
                                            <a href="#" class="op-journals-link text-primary" data-op-id="<?= (int) $rowop['id'] ?>" title="عرض القيود المرتبطة">
                                                <?= htmlspecialchars($rowop['crtime'] ?? '') ?>
                                                <i class="fa fa-book-open ms-1" style="font-size:.75em; opacity:.7;"></i>
                                            </a>
                                        </td>
                                        <td data-sort="<?= htmlspecialchars($pro_type_display) ?>">
                                            <?php
                                            $use_a4 = in_array((int) $tybe, [2, 3, 4, 13, 14, 18], true);
                                            $a4_href = 'print/print_sales.php?id=' . (int) $proid;
                                            $cashier_href = 'print/receipt.php?id=' . (int) $proid . '&src=invoice';
                                            $print_href = $use_a4 ? $a4_href : ('print/receipt.php?id=' . (int) $proid);
                                            ?>
                                            <a class="btn btn-block btn-light border<?= $use_a4 ? ' invoice-print-link' : '' ?>"
                                               href="<?= $print_href ?>"
                                               <?= $use_a4 ? 'data-a4="' . $a4_href . '" data-cashier="' . $cashier_href . '"' : '' ?>
                                               target="_blank">
                                                <?= htmlspecialchars($pro_type_display) ?>
                                            </a>
                                        </td>
                                        <td data-sort="<?= $payment_sort_val ?>">
                                            <?php if ($is_sales_order): ?>
                                                <span class="text-muted">—</span>
                                            <?php elseif ($paid_amount < $rowop['fat_net']): ?>
                                                <span class="badge badge-warning">أجل</span>
                                            <?php else: ?>
                                                <span class="badge badge-success">نقدي</span>
                                            <?php endif; ?>
                                        </td>
                                         <td class="value <?= $is_return ? 'ret-value' : 'sale-value' ?>" data-sort="<?= (float)$rowop['pro_value'] ?>"><?= $rowop['pro_value'] ?></td>
                                        <td class="fatnet <?php if($rowop['pro_value'] != $rowop['fat_net']){echo "bg-yellow-300";} ?>" data-sort="<?= (float)$rowop['fat_net'] ?>">
                                            <?= $rowop['fat_net'] ?>
                                        </td>
                                        <td class="paid-amount" data-sort="<?= (float)$paid_amount ?>" data-paid="<?= (float)$paid_amount ?>" data-remaining="<?= (float)max(0, $rowop['fat_net'] - $paid_amount) ?>">
                                            <?php if ($is_sales_order): ?>
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                            <?= number_format($paid_amount, 2, '.', '') ?>
                                            <?php 
                                            $remaining = $rowop['fat_net'] - $paid_amount;
                                            if ($remaining > 0): 
                                            ?>
                                                <small class="d-block text-muted" style="font-size: 0.65rem;">(أجل: <?= number_format($remaining, 2, '.', '') ?>)</small>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td data-sort="<?= htmlspecialchars($acc1_display) ?>"><?= htmlspecialchars($acc1_display) ?></td>
                                        <td data-sort="<?= htmlspecialchars($acc2_display) ?>"><?= htmlspecialchars($acc2_display) ?></td>
                                        <td data-sort="<?= htmlspecialchars($store_display) ?>"><?= htmlspecialchars($store_display) ?></td>
                                        <td data-sort="<?= htmlspecialchars($emp_display) ?>"><?= htmlspecialchars($emp_display) ?></td>
                                        <td data-sort="<?= htmlspecialchars($driver_display) ?>"><?= htmlspecialchars($driver_display) ?></td>
                                        <?php
                                        $isInvoiceTypeForView = in_array((int) $tybe, [3, 4, 9, 10, 11, 12, 13, 14, 18], true);
                                        $canViewInvoiceProfit = false;
                                        if ($isInvoiceTypeForView) {
                                            $viewPerms = [InvoiceProcessor::permissionFor((int) $tybe, 'view')];
                                            if (in_array((int) $tybe, [3, 9, 11, 13, 14], true)) {
                                                $viewPerms[] = 'reports.sales';
                                                if ((int) $tybe === 9) {
                                                    $viewPerms[] = 'sales.view';
                                                    $viewPerms[] = 'pos.use';
                                                }
                                            } elseif (in_array((int) $tybe, [4, 10, 12], true)) {
                                                $viewPerms[] = 'reports.purchases';
                                            }
                                            $canViewInvoiceProfit = Can::any(...array_values(array_unique($viewPerms)));
                                        }
                                        $invoiceViewHref = 'invoice_view.php?id=' . (int) $rowop['id'] . '&back=' . rawurlencode((string) ($_SERVER['REQUEST_URI'] ?? 'operations_summary.php'));
                                        ?>
                                         <?php
                                         // الربح بعد الخصم = الصافي (fat_net) − تكلفة البنود
                                         $row_profit = isset($rowop['profit_after_disc'])
                                             ? (float) $rowop['profit_after_disc']
                                             : ((float) $rowop['fat_net'] - (float) ($rowop['line_cost'] ?? $rowop['fat_cost'] ?? 0));
                                         ?>
                                         <td class="prft" data-sort="<?= $row_profit ?>">
                                            <?php $profit_display = number_format($row_profit, 2, '.', ''); ?>
                                            <?php if ($canViewInvoiceProfit): ?>
                                                <a href="<?= htmlspecialchars($invoiceViewHref, ENT_QUOTES, 'UTF-8') ?>" class="text-primary font-weight-bold" title="الربح بعد الخصم — عرض تفاصيل الفاتورة">
                                                    <?= $profit_display ?>
                                                </a>
                                            <?php else: ?>
                                                <?= $profit_display ?>
                                            <?php endif; ?>
                                         </td>
                                        <td data-sort="<?= htmlspecialchars($user_display) ?>"><?= htmlspecialchars($user_display) ?></td>
                                        <?php
                                        // الشيفت: أخضر = مفتوح (لسه متقفلش)، بني = مقفول برقمه. مستندات برّه نطاق المبيعات = —
                                        $rowShiftId = (int) ($rowop['shift_id'] ?? 0);
                                        $inShiftScope = (int) ($rowop['in_shift_scope'] ?? 0) === 1;
                                        if ($rowShiftId > 0) {
                                            $shiftSort = $rowShiftId;
                                            $shiftText = 'شيفت #' . $rowShiftId;
                                            $shiftHtml = '<span class="badge" style="background:#795548;color:#fff;" title="شيفت مقفول">' . htmlspecialchars($shiftText) . '</span>';
                                        } elseif ($inShiftScope) {
                                            $shiftSort = 0;
                                            $shiftText = 'مفتوح';
                                            $shiftHtml = '<span class="badge badge-success" style="background:#28a745;color:#fff;" title="شيفت مفتوح لسه ما اتقفلش">مفتوح</span>';
                                        } else {
                                            $shiftSort = -1;
                                            $shiftText = '';
                                            $shiftHtml = '<span class="text-muted">—</span>';
                                        }
                                        ?>
                                        <td class="text-center" data-sort="<?= $shiftSort ?>"><?= $shiftHtml ?></td>
                                        <td data-sort="<?= (int)$rowop['id'] ?>">
                                            <?= $rowop['id'] ?>
                                            <?php if ($canViewInvoiceProfit) { ?>
                                            <a href="<?= htmlspecialchars($invoiceViewHref, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-info" title="عرض الفاتورة وأرباح الأصناف">
                                                <i class="fa fa-eye"></i>
                                            </a>
                                            <?php } ?>
                                            <?php if ($canInvOperations) { ?>
                                            <a href="inv_operations.php?h=<?= md5($proid) ?>&q=<?= $proid ?>&t=<?= md5($tybe) ?>">
                                                <i class="fa fa-barcode"></i>
                                            </a>
                                            <?php } ?>
                                            
                                            <!-- زر التعديل -->
                                            <?php
                                            require_once __DIR__ . '/includes/pos_type.php';
                                            $posEditPage = kody_pos_edit_page($rowstg['pos_type'] ?? 'barcode');
                                            if ((int) $tybe === InvoiceProcessor::INVOICE_TYPES['MANUFACTURING'] && Can::check('manufacturing.edit')) { ?>
                                            <a href="manufacturing.php?e=<?= (int) $rowop['id'] ?>" class="btn btn-sm btn-warning" title="تعديل">
                                                <i class="fa fa-edit"></i>
                                            </a>
                                            <?php } elseif ((int) $tybe === InvoiceProcessor::INVOICE_TYPES['POS']
                                                && Can::check(InvoiceProcessor::permissionFor((int) $tybe, 'edit'))
                                                && Can::canVisit($posEditPage . '?edit=' . (int) $rowop['id'])) { ?>
                                            <a href="<?= htmlspecialchars($posEditPage, ENT_QUOTES, 'UTF-8') ?>?edit=<?= (int) $rowop['id'] ?>" class="btn btn-sm btn-warning" title="تعديل">
                                                <i class="fa fa-edit"></i>
                                            </a>
                                            <?php } elseif (in_array($tybe, [3, 4, 10, 11, 13, 14, 18, 19]) && Can::check(InvoiceProcessor::permissionFor((int) $tybe, 'edit'))) { // مبيعات، مشتريات، مردودات، أمر بيع، عرض سعر، تحويل مخزني، باركود ?>
                                            <a href="sales.php?edit_id=<?= $rowop['id'] ?>" class="btn btn-sm btn-warning" title="تعديل">
                                                <i class="fa fa-edit"></i>
                                            </a>
                                            <?php } ?>

                                            <!-- زر تفاصيل الأجل -->
                                            <?php if (!empty($rowop['jal_amount']) && $rowop['jal_amount'] > 0): ?>
                                            <button type="button" class="btn btn-sm btn-info" data-toggle="modal" data-target="#jalModal<?= $rowop['id']?>" title="تفاصيل الأجل">
                                                <i class="fa fa-clock"></i>
                                            </button>

                                            <div class="modal fade" id="jalModal<?= $rowop['id']?>" tabindex="-1" role="dialog" aria-labelledby="jalModalLabel<?= $rowop['id']?>" aria-hidden="true">
                                                <div class="modal-dialog" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header bg-info text-white">
                                                            <h5 class="modal-title" id="jalModalLabel<?= $rowop['id']?>">
                                                                <i class="fa fa-clock"></i> تفاصيل الأجل - فاتورة #<?= $rowop['id'] ?>
                                                            </h5>
                                                            <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body text-right">
                                                            <div class="form-group border-bottom pb-2">
                                                                <label class="font-weight-bold text-muted">اسم العميل (أجل):</label>
                                                                <p class="h5"><?= !empty($rowop['jal_name']) ? htmlspecialchars($rowop['jal_name']) : '<span class="text-muted">غير محدد</span>' ?></p>
                                                            </div>
                                                            <div class="form-group border-bottom pb-2">
                                                                <label class="font-weight-bold text-muted">قيمة الأجل:</label>
                                                                <p class="h4 text-danger"><?= number_format($rowop['jal_amount'], 2) ?>  </p>
                                                            </div>
                                                            <div class="form-group">
                                                                <label class="font-weight-bold text-muted">ملاحظات:</label>
                                                                <p class="mb-0 bg-light p-2 rounded border"><?= !empty($rowop['jal_notes']) ? nl2br(htmlspecialchars($rowop['jal_notes'])) : 'لا توجد ملاحظات' ?></p>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">إغلاق</button>
                                                            
                                                            <?php if ($canSettleCredit) { ?>
                                                            <form action="do/settle_credit.php" method="POST" onsubmit="return confirm('هل أنت متأكد من تسوية هذا المبلغ؟ سيتم تصفير الأجل واعتباره مدفوعاً.');">
                                                                <input type="hidden" name="id" value="<?= $rowop['id'] ?>">
                                                                <button type="submit" class="btn btn-success">
                                                                    <i class="fa fa-check me-1"></i> تم الدفع (تسوية)
                                                                </button>
                                                            </form>
                                                            <?php } ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endif; ?>

                                            <!-- زر الحذف -->
                                            <?php if (Can::check(InvoiceProcessor::permissionFor((int) $tybe, 'delete'))) { ?>
                                            <a href="#" class="btn btn-sm btn-danger" data-toggle="modal" data-target="#deleteModal<?= $rowop['id']?>" data-id="<?= $id; ?>">
                                                <i class="fa fa-trash"></i>
                                            </a>

                                            <form action="do/dodel_invoice.php?id=<?= $rowop['id'] ?>" method="post">
                                                <input type="hidden" name="q" value="<?= $q ?>">
                                                <input type="hidden" name="return_url" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                                            
                                            <div class="modal fade" id="deleteModal<?= $rowop['id']?>" tabindex="-1" role="dialog" aria-labelledby="deleteModalLabel" aria-hidden="true">
                                                <div class="modal-dialog" role="document">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="deleteModalLabel">تأكيد الحذف <?= $rowop['id']?></h5>
                                                            <button type="button" class="close" data-dismiss="modal" aria-label="إغلاق">
                                                                <span aria-hidden="true">&times;</span>
                                                            </button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <p>هل أنت متأكد من أنك تريد حذف هذه الفاتورة؟</p>
                                                            <p><strong>رقم الفاتورة:</strong> <?= $rowop['id'] ?></p>
                                                            <p><strong>نوع العملية:</strong> <?= $conn->query("SELECT pname FROM pro_tybes WHERE id = $tybe")->fetch_assoc()['pname'] ?></p>
                                                            <label for="pass">كلمة المرور:</label>
                                                            <input type="password" name="pass" class="form-control" placeholder="أدخل كلمة مرور الحذف" required>
                                                            
                                                            <div class="form-check mt-3">
                                                                <input type="checkbox" class="form-check-input" id="forceDelete<?= $rowop['id']?>" name="force_delete" value="1">
                                                                <label class="form-check-label text-warning" for="forceDelete<?= $rowop['id']?>">
                                                                    <small>حذف قسري (تجاهل العمليات المرتبطة)</small>
                                                                </label>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
                                                            <button type="submit" class="btn btn-danger">حذف</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            </form>
                                            <?php } ?>

                                        </td>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </tbody>
                        </table>
                        <?php if($is_sales_order_report): ?>
                        <div class="d-flex flex-wrap mt-3 summary-cards" style="gap: 8px;">
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#6f42c1; min-width:130px;">
                                <small class="d-block"><?= $order_doc_count_label ?></small>
                                <strong id="so_count_val" style="font-size:1.15rem;">0</strong>
                            </div>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#17a2b8; min-width:130px;">
                                <small class="d-block"><?= $order_doc_total_label ?></small>
                                <strong id="so_total_val" style="font-size:1.15rem;">0.00</strong>
                            </div>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#28a745; min-width:130px;">
                                <small class="d-block">الإجمالي بعد الخصم</small>
                                <strong id="so_fatnet_val" style="font-size:1.15rem;">0.00</strong>
                            </div>
                        </div>
                        <?php else: ?>
                        <?php
                        $lbl_total = $is_purchase_report ? 'إجمالي المشتريات' : 'إجمالي المبيعات';
                        $lbl_returns = $is_purchase_report ? 'إجمالي مردودات المشتريات' : 'إجمالي المردودات';
                        $lbl_net = $is_purchase_report ? 'الصافي (مشتريات - مردود)' : 'الصافي (مبيعات - مردود)';
                        $lbl_paid = $is_purchase_report ? 'إجمالي المدفوع (للموردين)' : 'إجمالي المدفوع (المحصل)';
                        $lbl_remaining = $is_purchase_report ? 'إجمالي الآجل (المتبقي للموردين)' : 'إجمالي الآجل (المتبقي)';
                        ?>
                        <div class="d-flex flex-wrap mt-3 summary-cards" style="gap: 8px;"
                             id="dailySalesSummary"
                             data-server-summary="1"
                             data-sales="<?= number_format($summary_sales, 2, '.', '') ?>"
                             data-sales-net="<?= number_format($summary_sales_net, 2, '.', '') ?>"
                             data-returns="<?= number_format($summary_returns, 2, '.', '') ?>"
                             data-returns-net="<?= number_format($summary_returns_net, 2, '.', '') ?>"
                             data-net="<?= number_format($summary_net, 2, '.', '') ?>"
                             data-net-after="<?= number_format($summary_net_after, 2, '.', '') ?>"
                             data-paid="<?= number_format($summary_paid, 2, '.', '') ?>"
                             data-remaining="<?= number_format($summary_remaining, 2, '.', '') ?>"
                             data-cost-after-returns="<?= $summary_cost_after_returns_display ?>"
                             data-profit="<?= number_format($summary_profit, 2, '.', '') ?>">
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#17a2b8; min-width:130px;">
                                <small class="d-block"><?= $lbl_total ?></small>
                                <strong id="total_sales_val" style="font-size:1.15rem;"><?= number_format($summary_sales, 2, '.', '') ?></strong>
                                <small class="d-block text-muted" style="font-size:.7rem;">بعد الخصم: <span id="fatnet_sales"><?= number_format($summary_sales_net, 2, '.', '') ?></span></small>
                            </div>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#dc3545; min-width:130px;">
                                <small class="d-block"><?= $lbl_returns ?></small>
                                <strong id="total_returns_val" style="font-size:1.15rem;"><?= number_format($summary_returns, 2, '.', '') ?></strong>
                            </div>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#28a745; min-width:130px;">
                                <small class="d-block"><?= $lbl_net ?></small>
                                <strong id="net_sales_val" style="font-size:1.15rem;"><?= number_format($summary_net, 2, '.', '') ?></strong>
                                <small class="d-block text-muted" style="font-size:.7rem;">بعد الخصم: <span id="net_after_returns"><?= number_format($summary_net_after, 2, '.', '') ?></span></small>
                            </div>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#007bff; min-width:130px;">
                                <small class="d-block"><?= $lbl_paid ?></small>
                                <strong id="total_paid_val" style="font-size:1.15rem;"><?= number_format($summary_paid, 2, '.', '') ?></strong>
                            </div>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#fd7e14; min-width:130px;">
                                <small class="d-block"><?= $lbl_remaining ?></small>
                                <strong id="total_remaining_val" style="font-size:1.15rem;"><?= number_format($summary_remaining, 2, '.', '') ?></strong>
                            </div>
                            <?php if (!$is_purchase_report): ?>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#dd6b20; min-width:130px;">
                                <small class="d-block">تكلفة البضاعة بعد المردود</small>
                                <strong id="total_cost_after_returns_val" style="font-size:1.15rem;"><?= $summary_cost_after_returns_display ?></strong>

                            </div>
                            <div class="flex-fill text-center py-2 px-3 summary-card" style="--c:#00796b; min-width:130px;">
                                <small class="d-block">صافي الربح بعد الخصومات</small>
                                <strong id="total_profit_val" style="font-size:1.15rem;"><?= number_format($summary_profit, 2, '.', '') ?></strong>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Pagination -->
                <div class="card-footer">
                    <nav aria-label="Page navigation">
                        <ul class="pagination pagination-sm justify-content-center mb-0">
                            <?php
                            // حساب إجمالي السجلات
                            $count_query = $conn->query("SELECT COUNT(*) as total $join_clause WHERE $where_clause");
                            $total_items = $count_query->fetch_assoc()['total'];
                            $total_pages = ceil($total_items / $limit);
                            
                            // بناء query string للفلاتر
                            $filter_params = "q=$q";
                            if (!empty($strtdate)) $filter_params .= "&strtdate=" . urlencode($strtdate);
                            if (!empty($enddate)) $filter_params .= "&enddate=" . urlencode($enddate);
                            if (!empty($search)) $filter_params .= "&search=" . urlencode($search);
                            if ($filter_delivery > 0) $filter_params .= "&delivery_person=" . $filter_delivery;
                            if ($filter_order_type !== '') $filter_params .= "&order_type=" . urlencode($filter_order_type);
                            if ($filter_pro_tybe > 0) $filter_params .= "&pro_tybe=" . $filter_pro_tybe;
                            if ($id_from > 0) $filter_params .= "&id_from=" . $id_from;
                            if ($id_to > 0) $filter_params .= "&id_to=" . $id_to;
                            if ($date_field !== 'pro_date') $filter_params .= "&date_field=" . urlencode($date_field);
                            if (!empty($sort)) $filter_params .= "&sort=" . urlencode($sort);
                            if (!empty($dir)) $filter_params .= "&dir=" . urlencode(strtolower($dir));
                            
                            // زر السابق
                            if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="operations_summary.php?<?= $filter_params ?>&page=<?= $page - 1 ?>" aria-label="Previous">
                                        <span aria-hidden="true">&laquo;</span>
                                    </a>
                                </li>
                            <?php else: ?>
                                <li class="page-item disabled">
                                    <span class="page-link">&laquo;</span>
                                </li>
                            <?php endif;
                            
                            // عرض أرقام الصفحات
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);
                            
                            // الصفحة الأولى
                            if ($start_page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="operations_summary.php?<?= $filter_params ?>&page=1">1</a>
                                </li>
                                <?php if ($start_page > 2): ?>
                                    <li class="page-item disabled"><span class="page-link">...</span></li>
                                <?php endif;
                            endif;
                            
                            // الصفحات المحيطة
                            for ($i = $start_page; $i <= $end_page; $i++): ?>
                                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                    <a class="page-link" href="operations_summary.php?<?= $filter_params ?>&page=<?= $i ?>"><?= $i ?></a>
                                </li>
                            <?php endfor;
                            
                            // الصفحة الأخيرة
                            if ($end_page < $total_pages): 
                                if ($end_page < $total_pages - 1): ?>
                                    <li class="page-item disabled"><span class="page-link">...</span></li>
                                <?php endif; ?>
                                <li class="page-item">
                                    <a class="page-link" href="operations_summary.php?<?= $filter_params ?>&page=<?= $total_pages ?>"><?= $total_pages ?></a>
                                </li>
                            <?php endif;
                            
                            // زر التالي
                            if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="operations_summary.php?<?= $filter_params ?>&page=<?= $page + 1 ?>" aria-label="Next">
                                        <span aria-hidden="true">&raquo;</span>
                                    </a>
                                </li>
                            <?php else: ?>
                                <li class="page-item disabled">
                                    <span class="page-link">&raquo;</span>
                                </li>
                            <?php endif; ?>
                        </ul>
                        <div class="text-center mt-2">
                            <small class="text-muted">
                                عرض <?= ($offset + 1) ?> - <?= min($offset + $limit, $total_items) ?> من <?= $total_items ?> عملية
                            </small>
                        </div>
                    </nav>
                </div>
            </div>
        </div>
    </section>
</div>

<!-- مودال القيود المرتبطة بالعملية -->
<div class="modal fade" id="opJournalsModal" tabindex="-1" role="dialog" aria-labelledby="opJournalsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="opJournalsModalLabel">
                    <i class="fa fa-book"></i> القيود المرتبطة بالعملية <span id="opJournalsOpId"></span>
                </h5>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="إغلاق">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body" id="opJournalsBody">
                <div class="text-center text-muted py-4">
                    <i class="fa fa-spinner fa-spin fa-2x"></i>
                    <p class="mt-2 mb-0">جاري التحميل...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">إغلاق</button>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener("DOMContentLoaded", function () {
        const toggleBtn = document.getElementById("toggleFiltersBtn");
        const filterRow = document.getElementById("filterRow");

        // فتح مودال القيود عند الضغط على التاريخ
        (function initOpJournalsModal() {
            const modalEl = document.getElementById('opJournalsModal');
            const bodyEl = document.getElementById('opJournalsBody');
            const titleOpEl = document.getElementById('opJournalsOpId');
            if (!modalEl || !bodyEl) return;

            function fmt(n) {
                return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function linkBadge(kind, proTypeName) {
                if (kind === 'voucher') {
                    return '<span class="badge badge-info">سند مرتبط</span>';
                }
                if (kind === 'typed' && proTypeName) {
                    return '<span class="badge badge-secondary">' + escapeHtml(proTypeName) + '</span>';
                }
                return '<span class="badge badge-success">قيد العملية</span>';
            }

            function escapeHtml(str) {
                return String(str == null ? '' : str)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function renderJournals(data) {
                if (!data.journals || data.journals.length === 0) {
                    bodyEl.innerHTML = '<div class="alert alert-warning mb-0 text-center">لا توجد قيود مرتبطة بهذه العملية</div>';
                    return;
                }

                let html = '';
                if (data.op && data.op.info) {
                    html += '<p class="text-muted small mb-3">' + escapeHtml(data.op.info) + '</p>';
                }

                data.journals.forEach(function (j) {
                    const balClass = j.balanced ? 'text-success' : 'text-danger';
                    const balLabel = j.balanced ? 'متوازن' : 'غير متوازن';
                    html += '<div class="card mb-3 shadow-sm">';
                    html += '<div class="card-header py-2 d-flex flex-wrap align-items-center justify-content-between" style="gap:6px;">';
                    html += '<div><strong>قيد #' + j.journal_num + '</strong> ';
                    html += '<span class="text-muted small mx-1">' + escapeHtml(j.jdate || '') + '</span> ';
                    html += linkBadge(j.link_kind, j.pro_type_name);
                    html += '</div>';
                    html += '<div class="small ' + balClass + '"><i class="fa fa-' + (j.balanced ? 'check' : 'exclamation-triangle') + '"></i> ' + balLabel + '</div>';
                    html += '</div>';
                    html += '<div class="card-body p-0">';
                    if (j.details) {
                        html += '<div class="px-3 py-2 border-bottom bg-light small">' + escapeHtml(j.details) + '</div>';
                    }
                    html += '<div class="table-responsive"><table class="table table-sm table-bordered mb-0">';
                    html += '<thead class="thead-light"><tr><th>الحساب</th><th class="text-center" style="width:110px;">مدين</th><th class="text-center" style="width:110px;">دائن</th></tr></thead><tbody>';
                    (j.entries || []).forEach(function (e) {
                        html += '<tr>';
                        html += '<td>' + escapeHtml(e.account_name);
                        if (e.account_code) html += ' <small class="text-muted">(' + escapeHtml(e.account_code) + ')</small>';
                        html += '</td>';
                        html += '<td class="text-center">' + (e.debit > 0 ? fmt(e.debit) : '') + '</td>';
                        html += '<td class="text-center">' + (e.credit > 0 ? fmt(e.credit) : '') + '</td>';
                        html += '</tr>';
                    });
                    html += '</tbody><tfoot><tr class="font-weight-bold bg-light">';
                    html += '<td>الإجمالي</td>';
                    html += '<td class="text-center">' + fmt(j.sum_debit) + '</td>';
                    html += '<td class="text-center">' + fmt(j.sum_credit) + '</td>';
                    html += '</tr></tfoot></table></div>';
                    html += '</div></div>';
                });

                bodyEl.innerHTML = html;
            }

            function loadJournals(opId) {
                titleOpEl.textContent = '#' + opId;
                bodyEl.innerHTML = '<div class="text-center text-muted py-4"><i class="fa fa-spinner fa-spin fa-2x"></i><p class="mt-2 mb-0">جاري التحميل...</p></div>';
                $('#opJournalsModal').modal('show');

                $.ajax({
                    url: 'ajax/get_operation_journals.php',
                    method: 'GET',
                    dataType: 'json',
                    data: { op_id: opId },
                    success: function (res) {
                        if (!res || !res.success) {
                            bodyEl.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml((res && res.message) || 'تعذر تحميل القيود') + '</div>';
                            return;
                        }
                        renderJournals(res);
                    },
                    error: function (xhr) {
                        var msg = 'تعذر الاتصال بالخادم';
                        if (xhr.status === 403) msg = 'ليس لديك صلاحية لعرض القيود';
                        bodyEl.innerHTML = '<div class="alert alert-danger mb-0">' + msg + '</div>';
                    }
                });
            }

            document.addEventListener('click', function (e) {
                const link = e.target.closest('.op-journals-link');
                if (!link) return;
                e.preventDefault();
                const opId = parseInt(link.getAttribute('data-op-id'), 10);
                if (opId > 0) loadJournals(opId);
            });
        })();
        
        if (toggleBtn && filterRow) {
            toggleBtn.addEventListener("click", function () {
                if (filterRow.style.display === "none") {
                    filterRow.style.display = "";
                    toggleBtn.classList.add("active");
                } else {
                    filterRow.style.display = "none";
                    toggleBtn.classList.remove("active");
                    // Clear all filters when closing
                    const inputs = filterRow.querySelectorAll("input");
                    inputs.forEach(input => {
                        input.value = "";
                    });
                    filterTable();
                }
            });
        }

        const inputs = document.querySelectorAll(".column-filter");
        inputs.forEach(input => {
            input.addEventListener("input", filterTable);
        });

        function filterTable() {
            const rows = document.querySelectorAll("#operationsTable tbody tr");
            rows.forEach(row => {
                let showRow = true;
                inputs.forEach(input => {
                    const colIdx = parseInt(input.getAttribute("data-col-idx"));
                    const filterVal = input.value.toLowerCase().trim();
                    if (filterVal) {
                        const cell = row.cells[colIdx];
                        if (cell) {
                            const cellText = cell.textContent.toLowerCase().trim();
                            if (!cellText.includes(filterVal)) {
                                showRow = false;
                            }
                        }
                    }
                });
                row.style.display = showRow ? "" : "none";
            });
            
            recalculateTotals(true);
        }

        function applyServerSummary() {
            const box = document.querySelector(".summary-cards[data-server-summary]");
            if (!box) return false;
            const setVal = (id, v) => {
                const el = document.getElementById(id);
                if (el) el.textContent = v;
            };
            setVal("total_sales_val", box.dataset.sales || "0.00");
            setVal("fatnet_sales", box.dataset.salesNet || "0.00");
            setVal("total_returns_val", box.dataset.returns || "0.00");
            setVal("net_after_returns", box.dataset.netAfter || "0.00");
            setVal("net_sales_val", box.dataset.net || "0.00");
            setVal("total_paid_val", box.dataset.paid || "0.00");
            setVal("total_remaining_val", box.dataset.remaining || "0.00");
            setVal("total_cost_after_returns_val", box.dataset.costAfterReturns || "0.00");
            setVal("total_profit_val", box.dataset.profit || "0.00");
            return true;
        }

        function recalculateTotals(fromFilter) {
            // بدون فلتر أعمدة: استخدم إجمالي السيرفر (مبيعات منفصلة عن المردود)
            const hasColumnFilter = Array.from(inputs).some(i => i.value.trim() !== "");
            if (!fromFilter || !hasColumnFilter) {
                if (applyServerSummary()) {
                    const soCountEl = document.getElementById("so_count_val");
                    if (soCountEl) {
                        soCountEl.textContent = document.querySelectorAll("#operationsTable tbody tr").length;
                    }
                    return;
                }
            }

            const visibleRows = Array.from(document.querySelectorAll("#operationsTable tbody tr"))
                .filter(tr => tr.style.display !== "none");
            
            let sales = 0;
            let returns = 0;
            let fatnet_sales = 0;
            let fatnet_returns = 0;
            let paid = 0;
            let remaining = 0;
            
            visibleRows.forEach(row => {
                const kind = row.getAttribute("data-doc-kind") || "";
                const valEl = row.querySelector(":scope > td.value");
                const netEl = row.querySelector(":scope > td.fatnet");
                const paidEl = row.querySelector(":scope > td.paid-amount");
                
                const val = valEl ? parseFloat(valEl.textContent.trim()) || 0 : 0;
                const net = netEl ? parseFloat(netEl.textContent.trim()) || 0 : 0;
                const pd = paidEl ? (parseFloat(paidEl.getAttribute("data-paid") ?? paidEl.getAttribute("data-sort")) || 0) : 0;
                const rem = paidEl ? (parseFloat(paidEl.getAttribute("data-remaining")) || 0) : 0;
                
                const isReturn = kind === "return" || kind === "purchase-return" || (valEl && valEl.classList.contains("ret-value"));
                const isSale = kind === "sale" || (valEl && valEl.classList.contains("sale-value") && !isReturn);

                if (isReturn) {
                    returns += val;
                    fatnet_returns += net;
                    if (kind === "sales-return" || kind === "purchase-return") paid -= pd;
                } else if (isSale) {
                    sales += val;
                    fatnet_sales += net;
                    paid += pd;
                    remaining += rem;
                }
            });
            
            const net = sales - returns;
            const net_after_returns = fatnet_sales - fatnet_returns;

            const setVal = (id, v) => {
                const el = document.getElementById(id);
                if (el) el.textContent = v.toFixed(2);
            };

            setVal("total_sales_val", sales);
            setVal("fatnet_sales", fatnet_sales);
            setVal("total_returns_val", returns);
            setVal("net_after_returns", net_after_returns);
            setVal("net_sales_val", net);
            setVal("total_paid_val", paid);
            setVal("total_remaining_val", remaining);

            setVal("so_total_val", sales);
            setVal("so_fatnet_val", fatnet_sales);
            const soCountEl = document.getElementById("so_count_val");
            if (soCountEl) soCountEl.textContent = visibleRows.length;
        }

        // إجماليات السيرفر أولاً (مبيعات ≠ مبيعات+مردود)
        recalculateTotals(false);

        // Quick date filters
        const strtInput = document.querySelector('input[name="strtdate"]');
        const endInput  = document.querySelector('input[name="enddate"]');
        const form      = document.getElementById('filterForm');

        document.querySelectorAll('.quick-date').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.quick-date').forEach(b => b.classList.remove('active', 'btn-secondary'));
                this.classList.add('active', 'btn-secondary');

                const range = this.dataset.range;
                const today = new Date();
                const fmt = d => {
                    const y = d.getFullYear();
                    const m = String(d.getMonth() + 1).padStart(2, '0');
                    const day = String(d.getDate()).padStart(2, '0');
                    return `${y}-${m}-${day}`;
                };

                if (range === 'today') {
                    strtInput.value = fmt(today);
                    endInput.value  = fmt(today);
                } else if (range === '7') {
                    const d = new Date(today); d.setDate(d.getDate() - 6);
                    strtInput.value = fmt(d);
                    endInput.value  = fmt(today);
                } else if (range === '30') {
                    const d = new Date(today); d.setDate(d.getDate() - 29);
                    strtInput.value = fmt(d);
                    endInput.value  = fmt(today);
                } else if (range === 'all') {
                    strtInput.value = '2000-01-01';
                    endInput.value  = fmt(today);
                }

                form.submit();
            });
        });

        // Highlight active quick-date button based on current URL params
        (function highlightActive() {
            const params = new URLSearchParams(window.location.search);
            const s = params.get('strtdate');
            const e = params.get('enddate');
            if (!s && !e) return;
            const fmt = d => {
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return `${y}-${m}-${day}`;
            };
            const today = fmt(new Date());
            const d7 = new Date(); d7.setDate(d7.getDate() - 6);
            const d30 = new Date(); d30.setDate(d30.getDate() - 29);

            let match = null;
            if (s === today && e === today) match = 'today';
            else if (s === fmt(d7) && e === today) match = '7';
            else if (s === fmt(d30) && e === today) match = '30';
            else if (s === '2000-01-01') match = 'all';

            if (match) {
                const el = document.querySelector(`.quick-date[data-range="${match}"]`);
                if (el) el.classList.add('active', 'btn-secondary');
            }
        })();

        // Sorting initialization
        (function initTableSorting() {
            const table = document.getElementById("operationsTable") || document.querySelector(".table-responsive table");
            if (!table) return;

            const thead = table.querySelector("thead");
            const tbody = table.querySelector("tbody");
            if (!thead || !tbody) return;

            const headers = thead.querySelectorAll("tr:first-child th.sortable");

            function updateIcons(activeTh, direction) {
                headers.forEach(h => {
                    h.removeAttribute("data-sort-dir");
                    h.classList.remove("sorted-asc", "sorted-desc");
                    const icon = h.querySelector(".sort-icon");
                    if (icon) {
                        icon.className = "fa fa-sort text-muted sort-icon ms-1";
                    }
                });
                if (activeTh) {
                    activeTh.setAttribute("data-sort-dir", direction);
                    activeTh.classList.add(direction === "asc" ? "sorted-asc" : "sorted-desc");
                    const icon = activeTh.querySelector(".sort-icon");
                    if (icon) {
                        icon.className = direction === "asc" 
                            ? "fa fa-sort-up text-primary sort-icon ms-1" 
                            : "fa fa-sort-down text-primary sort-icon ms-1";
                    }
                }
            }

            function sortRows(colIdx, type, direction) {
                const rows = Array.from(tbody.querySelectorAll("tr"));
                if (rows.length === 0) return;

                rows.sort((rowA, rowB) => {
                    const cellA = rowA.cells[colIdx];
                    const cellB = rowB.cells[colIdx];
                    if (!cellA || !cellB) return 0;

                    let valA = cellA.getAttribute("data-sort");
                    if (valA === null || valA === undefined) valA = cellA.textContent.trim();
                    let valB = cellB.getAttribute("data-sort");
                    if (valB === null || valB === undefined) valB = cellB.textContent.trim();

                    let cmp = 0;
                    if (type === "number") {
                        const nA = parseFloat(valA) || 0;
                        const nB = parseFloat(valB) || 0;
                        cmp = nA - nB;
                    } else if (type === "date") {
                        const tA = Date.parse((valA + "").replace(" ", "T")) || 0;
                        const tB = Date.parse((valB + "").replace(" ", "T")) || 0;
                        cmp = tA - tB;
                    } else {
                        cmp = (valA + "").localeCompare(valB + "", "ar", { numeric: true, sensitivity: "base" });
                    }

                    if (cmp === 0) {
                        const lastIdx = rowA.cells.length - 1;
                        const idA = parseInt(rowA.cells[lastIdx]?.getAttribute("data-sort") || 0, 10);
                        const idB = parseInt(rowB.cells[lastIdx]?.getAttribute("data-sort") || 0, 10);
                        cmp = idA - idB;
                    }

                    return direction === "asc" ? cmp : -cmp;
                });

                const frag = document.createDocumentFragment();
                rows.forEach((r, i) => {
                    if (colIdx !== 0 && r.cells[0]) {
                        r.cells[0].textContent = (i + 1);
                    }
                    frag.appendChild(r);
                });
                tbody.appendChild(frag);
            }

            headers.forEach(th => {
                th.addEventListener("click", function(e) {
                    if (e.target.closest("button, a, input, select")) return;

                    const colIdx = parseInt(this.getAttribute("data-col"), 10);
                    const type = this.getAttribute("data-type") || "text";
                    const sortKey = this.getAttribute("data-sort-key") || "";
                    const currentDir = this.getAttribute("data-sort-dir") || "none";
                    const newDir = (currentDir === "asc") ? "desc" : "asc";

                    updateIcons(this, newDir);
                    sortRows(colIdx, type, newDir);

                    // Update URL and form inputs without full page reload
                    const url = new URL(window.location.href);
                    if (sortKey) {
                        url.searchParams.set("sort", sortKey);
                    }
                    url.searchParams.set("dir", newDir);
                    window.history.replaceState({}, "", url.toString());

                    const sortInput = document.getElementById("sortInput");
                    const dirInput = document.getElementById("dirInput");
                    if (sortInput && sortKey) sortInput.value = sortKey;
                    if (dirInput) dirInput.value = newDir;
                });
            });

            // Initial highlight if URL had sort
            const currentSort = <?= json_encode($sort) ?>;
            const currentDir = <?= json_encode(strtolower($dir)) ?> || "desc";
            if (currentSort) {
                const matchingTh = Array.from(headers).find(h => h.getAttribute("data-sort-key") === currentSort);
                if (matchingTh) {
                    updateIcons(matchingTh, currentDir);
                }
            } else {
                const idTh = Array.from(headers).find(h => h.getAttribute("data-sort-key") === "id");
                if (idTh) {
                    updateIcons(idTh, "desc");
                }
            }
        })();
    });
</script>
<script>
function printBrutal() {
    window.print();
}
(function() {
    var COOKIE = 'invoice_print_cashier';
    function readCookie() {
        var m = document.cookie.match(/(?:^|; )invoice_print_cashier=([^;]*)/);
        return m ? decodeURIComponent(m[1]) : '0';
    }
    function writeCookie(value) {
        var exp = new Date();
        exp.setFullYear(exp.getFullYear() + 1);
        document.cookie = COOKIE + '=' + encodeURIComponent(value) + '; expires=' + exp.toUTCString() + '; path=/; SameSite=Lax';
    }
    function applyLinks(on) {
        document.querySelectorAll('.invoice-print-link').forEach(function(a) {
            var href = on ? a.getAttribute('data-cashier') : a.getAttribute('data-a4');
            if (href) a.setAttribute('href', href);
        });
    }
    document.addEventListener('DOMContentLoaded', function() {
        var cb = document.getElementById('printCashierCheck');
        var on = readCookie() === '1';
        applyLinks(on);
        if (!cb) return;
        cb.checked = on;
        cb.addEventListener('change', function() {
            writeCookie(cb.checked ? '1' : '0');
            applyLinks(cb.checked);
        });
    });
})();
</script>
<script>
// خيارات العرض (أعمدة / كروت الملخص / مضغوط) محفوظة في كوكي ops_summary_view
(function() {
    var COOKIE = 'ops_summary_view';
    var LOCKED_LAST = true; // آخر عمود (معرف/عمليات) مينفعش يتخفى

    function readState() {
        var state = { hidden: [], summary: 1, compact: 0 };
        try {
            var m = document.cookie.match(/(?:^|; )ops_summary_view=([^;]*)/);
            var v = m ? JSON.parse(decodeURIComponent(m[1])) : null;
            if (v && typeof v === 'object') {
                if (Array.isArray(v.hidden)) {
                    state.hidden = v.hidden.map(Number).filter(function(n) { return n >= 0; });
                }
                state.summary = (v.summary === 0 || v.summary === '0') ? 0 : 1;
                state.compact = (v.compact === 1 || v.compact === '1') ? 1 : 0;
            }
        } catch (e) {}
        return state;
    }

    function writeState(state) {
        var exp = new Date();
        exp.setFullYear(exp.getFullYear() + 1);
        document.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(state)) +
            '; expires=' + exp.toUTCString() + '; path=/; SameSite=Lax';
    }

    function buildCss(state) {
        var css = '';
        state.hidden.forEach(function(i) {
            css += '#operationsTable tr > :nth-child(' + (i + 1) + '){display:none !important}';
        });
        if (!state.summary) css += '.summary-cards{display:none !important}';
        if (state.compact) css += '#operationsTable td,#operationsTable th{padding:.15rem .3rem !important;font-size:.82rem}';
        return css;
    }

    document.addEventListener('DOMContentLoaded', function() {
        var table = document.getElementById('operationsTable');
        var btn = document.getElementById('opsViewBtn');
        var panel = document.getElementById('opsViewPanel');
        var colsBox = document.getElementById('opsViewCols');
        var styleEl = document.getElementById('opsViewStyle');
        if (!table || !btn || !panel || !colsBox || !styleEl) return;

        var state = readState();
        var ths = table.querySelectorAll('thead tr:first-child th');
        var colCount = ths.length - (LOCKED_LAST ? 1 : 0);

        function colLabel(th) {
            var c = th.cloneNode(true);
            c.querySelectorAll('.sort-icon, small, br').forEach(function(n) { n.remove(); });
            return (c.textContent || '').replace(/\s+/g, ' ').trim() || ('عمود ' + (th.cellIndex + 1));
        }

        function save() {
            writeState({ hidden: state.hidden, summary: state.summary, compact: state.compact });
            styleEl.textContent = buildCss(state);
        }

        for (var i = 0; i < colCount; i++) {
            (function(idx) {
                var id = 'opsViewCol' + idx;
                var wrap = document.createElement('div');
                wrap.className = 'col-6 custom-control custom-checkbox';
                wrap.style.paddingRight = '1.5rem';
                var input = document.createElement('input');
                input.type = 'checkbox';
                input.className = 'custom-control-input ops-view-col';
                input.id = id;
                input.setAttribute('data-idx', idx);
                input.checked = state.hidden.indexOf(idx) === -1;
                var label = document.createElement('label');
                label.className = 'custom-control-label';
                label.setAttribute('for', id);
                label.textContent = colLabel(ths[idx]);
                wrap.appendChild(input);
                wrap.appendChild(label);
                colsBox.appendChild(wrap);
            })(i);
        }

        var cbSummary = document.getElementById('opsViewSummary');
        var cbCompact = document.getElementById('opsViewCompact');

        function syncControls() {
            colsBox.querySelectorAll('.ops-view-col').forEach(function(cb) {
                cb.checked = state.hidden.indexOf(parseInt(cb.getAttribute('data-idx'), 10)) === -1;
            });
            cbSummary.checked = !!state.summary;
            cbCompact.checked = !!state.compact;
        }
        syncControls();
        styleEl.textContent = buildCss(state);

        colsBox.addEventListener('change', function(e) {
            var cb = e.target;
            if (!cb.classList || !cb.classList.contains('ops-view-col')) return;
            var idx = parseInt(cb.getAttribute('data-idx'), 10);
            var pos = state.hidden.indexOf(idx);
            if (cb.checked && pos !== -1) state.hidden.splice(pos, 1);
            if (!cb.checked && pos === -1) state.hidden.push(idx);
            save();
        });
        cbSummary.addEventListener('change', function() { state.summary = cbSummary.checked ? 1 : 0; save(); });
        cbCompact.addEventListener('change', function() { state.compact = cbCompact.checked ? 1 : 0; save(); });
        document.getElementById('opsViewReset').addEventListener('click', function() {
            state = { hidden: [], summary: 1, compact: 0 };
            save();
            syncControls();
        });

        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
        });
        document.addEventListener('click', function(e) {
            if (panel.style.display !== 'none' && !panel.contains(e.target) && e.target !== btn) {
                panel.style.display = 'none';
            }
        });
    });
})();
</script>

<style>
.op-journals-link {
    cursor: pointer;
    text-decoration: none !important;
    white-space: nowrap;
}
.op-journals-link:hover {
    text-decoration: underline !important;
}

th.sortable {
    cursor: pointer !important;
    user-select: none !important;
    position: relative;
    transition: background-color .15s ease-in-out, color .15s ease-in-out;
}
th.sortable:hover {
    background-color: rgba(0, 123, 255, 0.08) !important;
}
th.sortable.sorted-asc,
th.sortable.sorted-desc {
    background-color: rgba(0, 123, 255, 0.15) !important;
    color: #0056b3 !important;
}
th.sortable .sort-icon {
    font-size: 0.85em;
    margin-right: 4px;
    vertical-align: middle;
}
.summary-card {
    border: 2px solid var(--c);
    border-radius: 8px;
    background: transparent;
    color: var(--c);
    transition: background-color .15s ease-in-out, color .15s ease-in-out;
}
.summary-card small:not(.text-muted) {
    color: var(--c);
    opacity: .85;
}
.summary-card strong {
    color: var(--c);
}
.summary-card:hover {
    background: var(--c);
    color: #fff;
}
.summary-card:hover small,
.summary-card:hover strong {
    color: #fff !important;
    opacity: 1;
}

@media print {
    body * {
        visibility: hidden;
    }
    #printableTable, #printableTable * {
        visibility: visible;
    }
    #printableTable {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        background: white !important;
        color: black !important;
        padding: 20px;
    }
    
    /* Brutalist Styling for Print */
    .brutal-header {
        border-bottom: 5px solid #000;
        margin-bottom: 20px;
        padding-bottom: 10px;
        text-transform: uppercase;
        font-weight: 900;
        font-size: 32px;
        background: #ffff00 !important;
        -webkit-print-color-adjust: exact;
        padding: 10px;
    }
    
    .brutal-table {
        width: 100%;
        border-collapse: collapse;
        border: 4px solid #000 !important;
    }
    
    .brutal-table th {
        background: #000 !important;
        color: #fff !important;
        border: 2px solid #000;
        padding: 12px;
        font-weight: 900;
        text-transform: uppercase;
        -webkit-print-color-adjust: exact;
    }
    
    .brutal-table td {
        border: 2px solid #000;
        padding: 10px;
        font-weight: 700;
    }
    
    .brutal-table tr:nth-child(even) {
        background: #f0f0f0 !important;
        -webkit-print-color-adjust: exact;
    }
    
    .brutal-summary-box {
        border: 4px solid #000;
        padding: 15px;
        margin-top: 20px;
        display: inline-block;
        min-width: 200px;
        margin-right: 15px;
        background: #fff !important;
        box-shadow: 8px 8px 0px #000;
        -webkit-print-color-adjust: exact;
    }
    
    .brutal-summary-box.bg-info { background: #00ffff !important; }
    .brutal-summary-box.bg-danger { background: #ff00ff !important; color: white !important; }
    .brutal-summary-box.bg-success { background: #ffff00 !important; }
    
    .no-print { display: none !important; }
}

/* Base style for the printable section when visible */
#printableTable {
    display: none;
}
@media print {
    #printableTable {
        display: block;
    }
}
</style>

<!-- Hidden Section for Brutal Print -->
<div id="printableTable">
    <div class="brutal-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <div style="font-size: 40px;"><?= $settings['company_name'] ?? 'FOCUS' ?></div>
            <div style="font-size: 20px;"><?= $report_name ?></div>
        </div>
        <div style="text-align: left; border-left: 5px solid #000; padding-left: 15px;">
            <div style="font-size: 14px;">من: <?= $strtdate_display ?></div>
            <div style="font-size: 14px;">إلى: <?= $enddate_display ?></div>
            <div style="font-size: 12px; margin-top: 5px;">تاريخ الطباعة: <?= date('Y-m-d H:i') ?></div>
        </div>
    </div>
    
    <table class="brutal-table">
        <thead>
            <tr>
                <th>#</th>
                <th>تاريخ العملية</th>
                <th>وقت الإنشاء</th>
                <th>البيان</th>
                <th>القيمة</th>
                <th>الصافي</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            // Re-run query for printing or use original results
            if(isset($resop) && $resop->num_rows > 0) {
                mysqli_data_seek($resop, 0); // Reset pointer
                $i = 1;
                while($row = $resop->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>".$i++."</td>";
                    echo "<td>".$row['pro_date']."</td>";
                    echo "<td>".$row['crtime']."</td>";
                    echo "<td>".$row['info']."</td>";
                    echo "<td>".$row['pro_value']."</td>";
                    echo "<td>".$row['fat_net']."</td>";
                    echo "</tr>";
                }
            }
            ?>
        </tbody>
    </table>
    
    <?php if ($is_sales_order_report): ?>
    <div style="margin-top: 30px;">
        <div class="brutal-summary-box">
            <div style="font-size: 12px;"><?= $order_doc_count_label ?></div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_so_count">0</div>
        </div>
        <div class="brutal-summary-box">
            <div style="font-size: 12px;"><?= $order_doc_total_label ?></div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_so_total">0.00</div>
        </div>
        <div class="brutal-summary-box">
            <div style="font-size: 12px;">الإجمالي بعد الخصم</div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_so_fatnet">0.00</div>
        </div>
    </div>
    <?php else: ?>
    <div style="margin-top: 30px;">
        <div class="brutal-summary-box">
            <div style="font-size: 12px;"><?= $is_purchase_report ? 'إجمالي المشتريات' : 'إجمالي المبيعات' ?></div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_sales">0.00</div>
        </div>
        <div class="brutal-summary-box">
            <div style="font-size: 12px;"><?= $is_purchase_report ? 'إجمالي مردودات المشتريات' : 'إجمالي المردودات' ?></div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_returns">0.00</div>
        </div>
        <div class="brutal-summary-box">
            <div style="font-size: 12px;">الصافي النهائي</div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_net">0.00</div>
        </div>
        <div class="brutal-summary-box">
            <div style="font-size: 12px;"><?= $is_purchase_report ? 'المدفوع (للموردين)' : 'المدفوع (المحصل)' ?></div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_paid">0.00</div>
        </div>
        <div class="brutal-summary-box">
            <div style="font-size: 12px;">الآجل (المتبقي)</div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_remaining">0.00</div>
        </div>
        <?php if (!$is_purchase_report): ?>
        <div class="brutal-summary-box">
            <div style="font-size: 12px;">الأرباح</div>
            <div style="font-size: 24px; font-weight: 900;" id="brutal_profit">0.00</div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<script>
// Update brutal summary values when page loads
$(document).ready(function() {
    setTimeout(function() {
        var copyVal = function (targetId, sourceId, fallback) {
            var target = document.getElementById(targetId);
            if (!target) return;
            target.textContent = document.getElementById(sourceId)?.textContent || fallback;
        };
        copyVal('brutal_sales', 'total_sales_val', '0.00');
        copyVal('brutal_returns', 'total_returns_val', '0.00');
        copyVal('brutal_net', 'net_sales_val', '0.00');
        copyVal('brutal_paid', 'total_paid_val', '0.00');
        copyVal('brutal_remaining', 'total_remaining_val', '0.00');
        copyVal('brutal_profit', 'total_profit_val', '0.00');
        copyVal('brutal_so_count', 'so_count_val', '0');
        copyVal('brutal_so_total', 'so_total_val', '0.00');
        copyVal('brutal_so_fatnet', 'so_fatnet_val', '0.00');
    }, 1000);
});
</script>
<?php include('includes/footer.php'); ?>

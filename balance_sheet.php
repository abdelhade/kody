<?php include('includes/header.php') ?>
<?php include('includes/navbar.php') ?>
<?php include('includes/sidebar.php') ?>

<?php
// تحديد الفترة الزمنية (مع التحقق من صيغة التاريخ)
$startdate = (isset($_POST['startdate']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['startdate']))
    ? $_POST['startdate']
    : date('Y-01-01');
$enddate = (isset($_POST['enddate']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['enddate']))
    ? $_POST['enddate']
    : date('Y-m-d');

// دالة لحساب رصيد حساب رئيسي (مجموع الحسابات الفرعية) حسب تاريخ القيد jdate
function getParentAccountBalance($conn, $parent_code, $startdate, $enddate) {
    $sql = "SELECT COALESCE(SUM(je.debit), 0) AS total_debit, COALESCE(SUM(je.credit), 0) AS total_credit
            FROM journal_entries je
            INNER JOIN journal_heads jh ON jh.id = je.journal_id
            INNER JOIN acc_head ah ON je.account_id = ah.id
            WHERE ah.code LIKE ? AND ah.isdeleted = 0 AND ah.is_basic = 0
              AND je.isdeleted = 0 AND jh.isdeleted = 0
              AND jh.jdate BETWEEN ? AND ?";
    $like_code = $parent_code . '%';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $like_code, $startdate, $enddate);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $result;
}

// دالة لجلب الحسابات الفرعية مع أرصدتها حسب تاريخ القيد jdate
function getSubAccounts($conn, $parent_code, $startdate, $enddate) {
    $sql = "SELECT ah.*,
            COALESCE((
                SELECT SUM(je.debit) - SUM(je.credit)
                FROM journal_entries je
                INNER JOIN journal_heads jh ON jh.id = je.journal_id
                WHERE je.account_id = ah.id
                  AND je.isdeleted = 0
                  AND jh.isdeleted = 0
                  AND jh.jdate BETWEEN ? AND ?
            ), 0) AS balance
            FROM acc_head ah
            WHERE ah.code LIKE ? AND ah.code != ? AND ah.isdeleted = 0 AND ah.is_basic = 0
            ORDER BY ah.code";
    $like_code = $parent_code . '%';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssss", $startdate, $enddate, $like_code, $parent_code);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    return $res;
}

// تنسيق المبلغ المحاسبي مع إظهار القيم السالبة بين قوسين
function formatBalanceValue(float $amount): string {
    if ($amount < -0.001) {
        return '(' . number_format(abs($amount), 2) . ')';
    }
    return number_format(abs($amount) < 0.001 ? 0.0 : $amount, 2);
}

// طباعة صفوف الحسابات الفرعية لقسم محدد
function renderSubAccountRows($conn, string $parentCode, string $startdate, string $enddate, bool $invertSign = false): void {
    $rows = getSubAccounts($conn, $parentCode, $startdate, $enddate);
    while ($row = $rows->fetch_assoc()) {
        $bal = (float) $row['balance'] * ($invertSign ? -1 : 1);
        if (abs($bal) <= 0.001) {
            continue;
        }
        $valClass = $bal >= 0 ? 'positive-value' : 'negative-value';
        ?>
        <tr>
            <td class="account-name"><?= htmlspecialchars($row['code']) ?> - <?= htmlspecialchars($row['aname']) ?></td>
            <td class="account-value <?= $valClass ?>"><?= formatBalanceValue($bal) ?></td>
        </tr>
        <?php
    }
}

// ======= حساب بنود الميزانية =======

// 1. الأصول الثابتة (11)
$assets_fixed = getParentAccountBalance($conn, '11', $startdate, $enddate);
$assets_fixed_balance = (float) $assets_fixed['total_debit'] - (float) $assets_fixed['total_credit'];

// 2. الأصول المتداولة (12: الصناديق، العملاء، المخازن، البنوك، المدينون، الديليفري...)
$current_assets = getParentAccountBalance($conn, '12', $startdate, $enddate);
$current_assets_total = (float) $current_assets['total_debit'] - (float) $current_assets['total_credit'];

// إجمالي الأصول (يشمل أي بنود أخرى تحت 1)
$all_assets = getParentAccountBalance($conn, '1', $startdate, $enddate);
$total_assets = (float) $all_assets['total_debit'] - (float) $all_assets['total_credit'];

// 3. الخصوم (21: الموردون، الدائنون، الموظفون...)
$liabilities = getParentAccountBalance($conn, '21', $startdate, $enddate);
$total_liabilities = (float) $liabilities['total_credit'] - (float) $liabilities['total_debit'];

// 4. حقوق الملكية (22: رأس المال / الشركاء، الأرباح غير الموزعة...)
$equity_accounts = getParentAccountBalance($conn, '22', $startdate, $enddate);
$partners_balance = (float) $equity_accounts['total_credit'] - (float) $equity_accounts['total_debit'];

// حساب صافي الربح أو الخسارة (كافة الإيرادات 3% - كافة التكاليف والمصروفات 4%)
$revenues = getParentAccountBalance($conn, '3', $startdate, $enddate);
$revenues_total = (float) $revenues['total_credit'] - (float) $revenues['total_debit'];

$expenses = getParentAccountBalance($conn, '4', $startdate, $enddate);
$expenses_total = (float) $expenses['total_debit'] - (float) $expenses['total_credit'];

$net_profit = $revenues_total - $expenses_total;

// إجمالي حقوق الملكية
$total_equity = $partners_balance + $net_profit;

// إجمالي الخصوم وحقوق الملكية
$total_liabilities_equity = $total_liabilities + $total_equity;

// اسم الشركة
$company_name = $rowstg['storename'] ?? 'الشركة';
?>

<style>
.balance-sheet-wrapper {
    max-width: 1100px;
    margin: 0 auto;
}
.report-header {
    background: linear-gradient(135deg, #1e3a5f 0%, #2c5282 50%, #2b6cb0 100%);
    color: white;
    padding: 30px;
    border-radius: 12px 12px 0 0;
    text-align: center;
    position: relative;
    overflow: hidden;
}
.report-header::before {
    content: '';
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: radial-gradient(circle, rgba(255,255,255,0.05) 0%, transparent 70%);
    animation: shimmer 8s infinite linear;
}
@keyframes shimmer {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}
.report-header h2 {
    font-size: 1.8rem;
    margin-bottom: 5px;
    position: relative;
    z-index: 1;
}
.report-header h4 {
    font-size: 1.1rem;
    opacity: 0.9;
    position: relative;
    z-index: 1;
}
.report-header .period {
    font-size: 0.9rem;
    opacity: 0.8;
    margin-top: 10px;
    position: relative;
    z-index: 1;
}
.section-title {
    background: linear-gradient(135deg, #ebf4ff, #dbeafe);
    padding: 12px 20px;
    font-weight: bold;
    font-size: 1.1rem;
    color: #1e3a5f;
    border-right: 4px solid #2c5282;
    margin-top: 0;
    transition: all 0.3s ease;
}
.section-title:hover {
    border-right-width: 6px;
    background: linear-gradient(135deg, #dbeafe, #bfdbfe);
}
.section-title i {
    margin-left: 8px;
    font-size: 1rem;
}
.bs-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 0;
}
.bs-table td {
    padding: 10px 20px;
    border-bottom: 1px solid #f0f0f0;
    font-size: 0.95rem;
    transition: background 0.2s ease;
}
.bs-table tr:hover td {
    background-color: #f8fafc;
}
.bs-table .account-name {
    padding-right: 40px;
    color: #4a5568;
}
.bs-table .account-value {
    text-align: left;
    font-weight: 500;
    color: #2d3748;
    width: 200px;
    font-family: 'Courier New', monospace;
}
.bs-table .sub-total td {
    font-weight: bold;
    border-top: 2px solid #e2e8f0;
    border-bottom: 2px solid #e2e8f0;
    background: #f7fafc;
    color: #1e3a5f;
    font-size: 1rem;
}
.bs-table .grand-total td {
    font-weight: bold;
    font-size: 1.1rem;
    border-top: 3px double #2c5282;
    border-bottom: 3px double #2c5282;
    background: linear-gradient(135deg, #ebf8ff, #e6f6ff);
    color: #1e3a5f;
    padding: 14px 20px;
}
.balance-match {
    text-align: center;
    padding: 15px;
    border-radius: 0 0 12px 12px;
    font-weight: bold;
    font-size: 1.05rem;
}
.balance-match.matched {
    background: linear-gradient(135deg, #c6f6d5, #9ae6b4);
    color: #22543d;
}
.balance-match.unmatched {
    background: linear-gradient(135deg, #fed7d7, #feb2b2);
    color: #742a2a;
}
.filter-card {
    border: none;
    box-shadow: 0 2px 15px rgba(0,0,0,0.08);
    border-radius: 12px;
    margin-bottom: 20px;
    overflow: hidden;
}
.filter-card .card-body {
    padding: 15px 20px;
}
.report-card {
    border: none;
    box-shadow: 0 4px 25px rgba(0,0,0,0.1);
    border-radius: 12px;
    overflow: hidden;
}
.two-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0;
}
.column-right {
    border-left: 2px solid #e2e8f0;
}
.positive-value { color: #2f855a; }
.negative-value { color: #c53030; }

@media print {
    .main-sidebar, .navbar, .filter-card, .no-print, .main-footer, .content-header { display: none !important; }
    .content-wrapper { margin-left: 0 !important; padding: 0 !important; }
    .report-card { box-shadow: none !important; }
    .balance-sheet-wrapper { max-width: 100%; }
    body { background: white !important; }
}

@media (max-width: 768px) {
    .two-columns {
        grid-template-columns: 1fr;
    }
    .column-right {
        border-left: none;
        border-top: 2px solid #e2e8f0;
    }
}
</style>

<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="balance-sheet-wrapper">

        <!-- فلتر التاريخ -->
        <div class="card filter-card no-print">
            <div class="card-body">
                <form method="post" class="row align-items-end">
                    <div class="col-md-2">
                        <div class="form-group mb-0">
                            <label><i class="fas fa-filter"></i> الفترة</label>
                            <select id="periodFilter" class="form-control" onchange="updateDateRange()">
                                <option value="">تخصيص</option>
                                <option value="today">اليوم</option>
                                <option value="week">هذا الأسبوع</option>
                                <option value="month">هذا الشهر</option>
                                <option value="all">كل الفترة</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group mb-0">
                            <label><i class="fas fa-calendar-alt"></i> من</label>
                            <input type="date" class="form-control" name="startdate" id="startdate" value="<?= $startdate ?>">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group mb-0">
                            <label><i class="fas fa-calendar-alt"></i> إلى</label>
                            <input type="date" class="form-control" name="enddate" id="enddate" value="<?= $enddate ?>">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-block">
                            <i class="fas fa-search"></i> عرض التقرير
                        </button>
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-outline-secondary btn-block" onclick="window.print()">
                            <i class="fas fa-print"></i> طباعة
                        </button>
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-outline-success btn-block" id="exportExcelBS">
                            <i class="fas fa-file-excel"></i> تصدير Excel
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- التقرير -->
        <div class="card report-card" id="balanceSheetReport">
            <!-- رأس التقرير -->
            <div class="report-header">
                <h2><i class="fas fa-balance-scale"></i> الميزانية العمومية</h2>
                <h4><?= htmlspecialchars($company_name) ?></h4>
                <div class="period">
                    <i class="fas fa-clock"></i> 
                    الفترة من <?= $startdate ?> إلى <?= $enddate ?>
                </div>
            </div>

            <!-- محتوى الميزانية -->
            <div class="two-columns">
                
                <!-- الجانب الأيمن: الأصول -->
                <div class="column-left">
                    <!-- الأصول الثابتة -->
                    <div class="section-title">
                        <i class="fas fa-building"></i> الأصول الثابتة
                    </div>
                    <table class="bs-table">
                        <?php renderSubAccountRows($conn, '11', $startdate, $enddate); ?>
                        <tr class="sub-total">
                            <td>إجمالي الأصول الثابتة</td>
                            <td class="account-value <?= $assets_fixed_balance < 0 ? 'negative-value' : '' ?>"><?= formatBalanceValue($assets_fixed_balance) ?></td>
                        </tr>
                    </table>

                    <!-- الأصول المتداولة -->
                    <div class="section-title">
                        <i class="fas fa-exchange-alt"></i> الأصول المتداولة
                    </div>
                    <table class="bs-table">
                        <?php renderSubAccountRows($conn, '12', $startdate, $enddate); ?>
                        <tr class="sub-total">
                            <td>إجمالي الأصول المتداولة</td>
                            <td class="account-value <?= $current_assets_total < 0 ? 'negative-value' : '' ?>"><?= formatBalanceValue($current_assets_total) ?></td>
                        </tr>
                    </table>

                    <!-- إجمالي الأصول -->
                    <table class="bs-table">
                        <tr class="grand-total">
                            <td><i class="fas fa-coins"></i> إجمالي الأصول</td>
                            <td class="account-value <?= $total_assets < 0 ? 'negative-value' : '' ?>"><?= formatBalanceValue($total_assets) ?></td>
                        </tr>
                    </table>
                </div>

                <!-- الجانب الأيسر: الخصوم وحقوق الملكية -->
                <div class="column-right">
                    <!-- الخصوم المتداولة -->
                    <div class="section-title">
                        <i class="fas fa-file-invoice-dollar"></i> الخصوم المتداولة
                    </div>
                    <table class="bs-table">
                        <?php renderSubAccountRows($conn, '21', $startdate, $enddate, true); ?>
                        <tr class="sub-total">
                            <td>إجمالي الخصوم المتداولة</td>
                            <td class="account-value <?= $total_liabilities < 0 ? 'negative-value' : '' ?>"><?= formatBalanceValue($total_liabilities) ?></td>
                        </tr>
                    </table>

                    <!-- حقوق الملكية -->
                    <div class="section-title">
                        <i class="fas fa-landmark"></i> حقوق الملكية
                    </div>
                    <table class="bs-table">
                        <?php renderSubAccountRows($conn, '22', $startdate, $enddate, true); ?>

                        <tr>
                            <td class="account-name" style="color: <?= $net_profit >= 0 ? '#2f855a' : '#c53030' ?>;">
                                <i class="fas fa-<?= $net_profit >= 0 ? 'arrow-up' : 'arrow-down' ?>"></i>
                                <?= $net_profit >= 0 ? 'صافي الأرباح' : 'صافي الخسائر' ?>
                            </td>
                            <td class="account-value <?= $net_profit >= 0 ? 'positive-value' : 'negative-value' ?>">
                                <?= formatBalanceValue($net_profit) ?>
                            </td>
                        </tr>

                        <tr class="sub-total">
                            <td>إجمالي حقوق الملكية</td>
                            <td class="account-value <?= $total_equity < 0 ? 'negative-value' : '' ?>"><?= formatBalanceValue($total_equity) ?></td>
                        </tr>
                    </table>

                    <!-- إجمالي الخصوم وحقوق الملكية -->
                    <table class="bs-table">
                        <tr class="grand-total">
                            <td><i class="fas fa-balance-scale-right"></i> إجمالي الخصوم وحقوق الملكية</td>
                            <td class="account-value <?= $total_liabilities_equity < 0 ? 'negative-value' : '' ?>"><?= formatBalanceValue($total_liabilities_equity) ?></td>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- حالة التوازن -->
            <?php
            $diff = $total_assets - $total_liabilities_equity;
            $is_balanced = abs($diff) < 0.01;
            ?>
            <div class="balance-match <?= $is_balanced ? 'matched' : 'unmatched' ?>">
                <?php if ($is_balanced) { ?>
                    <i class="fas fa-check-circle"></i> الميزانية متوازنة ✓
                <?php } else { ?>
                    <i class="fas fa-exclamation-triangle"></i> 
                    الميزانية غير متوازنة - الفرق: <?= number_format(abs($diff), 2) ?>
                <?php } ?>
            </div>
        </div>

      </div>
    </div>
  </section>
</div>

<script>
// تصدير Excel
document.getElementById('exportExcelBS')?.addEventListener('click', function() {
    var table = document.getElementById('balanceSheetReport');
    var html = table.outerHTML;
    var url = 'data:application/vnd.ms-excel,' + encodeURIComponent(
        '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:spreadsheet">' +
        '<head><meta charset="UTF-8"><!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet>' +
        '<x:Name>الميزانية</x:Name><x:WorksheetOptions><x:DisplayRightToLeft/></x:WorksheetOptions>' +
        '</x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head>' +
        '<body dir="rtl">' + html + '</body></html>'
    );
    var a = document.createElement('a');
    a.href = url;
    a.download = 'balance_sheet_<?= date("Y-m-d") ?>.xls';
    a.click();
});
</script>

<script>
function updateDateRange() {
    let period = document.getElementById('periodFilter').value;
    let startInput = document.getElementById('startdate');
    let endInput = document.getElementById('enddate');
    
    if (!period) return; // تخصيص

    let today = new Date();
    // Helper to format date to YYYY-MM-DD
    const formatDate = (d) => {
        let month = '' + (d.getMonth() + 1),
            day = '' + d.getDate(),
            year = d.getFullYear();
        if (month.length < 2) month = '0' + month;
        if (day.length < 2) day = '0' + day;
        return [year, month, day].join('-');
    };

    let endStr = formatDate(today);
    endInput.value = endStr;

    if (period === 'today') {
        startInput.value = endStr;
    } else if (period === 'week') {
        let firstDay = new Date(today.setDate(today.getDate() - today.getDay()));
        startInput.value = formatDate(firstDay);
    } else if (period === 'month') {
        let firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
        startInput.value = formatDate(firstDay);
    } else if (period === 'all') {
        startInput.value = '2000-01-01'; 
    }
}
</script>

<?php include('includes/footer.php') ?>

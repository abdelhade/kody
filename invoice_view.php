<?php
include('includes/header.php');
require_once __DIR__ . '/classes/InvoiceProcessor.php';

// فحص مبدئي لأي صلاحية عرض فواتير أو تقارير قبل الاستعلام
Can::authorize(
    'sales.view', 'sales_returns.view', 'sales_orders.view', 'quotations.view',
    'purchases.view', 'purchase_returns.view', 'purchase_orders.view',
    'store_transfers.view', 'barcode_docs.view', 'pos.closed_sessions',
    'pos.use', 'reports.sales', 'reports.purchases', 'items.opening_balance'
);

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$rowfat = null;

if ($id > 0) {
    $stmtInv = $conn->prepare('SELECT * FROM ot_head WHERE id = ? AND isdeleted = 0 LIMIT 1');
    if ($stmtInv) {
        $stmtInv->bind_param('i', $id);
        $stmtInv->execute();
        $rowfat = $stmtInv->get_result()->fetch_assoc() ?: null;
        $stmtInv->close();
    }
}

$tybe = $rowfat ? (int) ($rowfat['pro_tybe'] ?? 0) : 0;
$isStockOpeningDoc = ($tybe === 14 && $rowfat && (mb_strpos((string) ($rowfat['info'] ?? ''), 'افتتاحي') !== false || mb_strpos((string) ($rowfat['info'] ?? ''), 'قفل مدة') !== false));

if ($rowfat) {
    $allowedPerms = [InvoiceProcessor::permissionFor($tybe, 'view')];
    if ($isStockOpeningDoc) {
        $allowedPerms[] = 'items.opening_balance';
        $allowedPerms[] = 'items.view';
    }
    if (in_array($tybe, [3, 9, 11, 13, 14], true)) {
        $allowedPerms[] = 'reports.sales';
        if ($tybe === 9) {
            $allowedPerms[] = 'sales.view';
            $allowedPerms[] = 'pos.use';
        }
    } elseif (in_array($tybe, [4, 10, 12], true)) {
        $allowedPerms[] = 'reports.purchases';
    }
    Can::authorize(...array_values(array_unique($allowedPerms)));
}

include('includes/navbar.php');
include('includes/sidebar.php');

// تحديد رابط الرجوع الآمن (داخلي فقط)
$defaultSummaryQ = match ($tybe) {
    4, 10, 12 => 'purchase',
    13 => 'sales_order',
    14 => 'price_offer',
    18 => 'store_transfer',
    19 => 'barcode_print',
    default => 'sale',
};
$backUrl = 'operations_summary.php?q=' . $defaultSummaryQ;
if (!empty($_GET['back'])) {
    $candidate = trim((string) $_GET['back']);
    if ($candidate !== '' && !preg_match('#^(https?:)?//#i', $candidate) && !str_contains($candidate, "\n") && !str_contains($candidate, "\r")) {
        $backUrl = $candidate;
    }
}

if (!$rowfat) {
    ?>
    <div class="content-wrapper">
        <div class="k-page-wrapper">
            <div class="k-card">
                <div class="k-empty-state">
                    <div class="k-empty-icon"><i class="fas fa-file-invoice"></i></div>
                    <div class="k-empty-title">لم يتم العثور على الفاتورة</div>
                    <div class="k-empty-desc">تأكد من رقم الفاتورة المطلوب أو أنها لم تُحذف.</div>
                    <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="k-btn k-btn-primary">
                        <i class="fas fa-arrow-right"></i> الرجوع لملخص العمليات
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php
    include('includes/footer.php');
    exit;
}

// نوع العملية
$typeName = $isStockOpeningDoc ? 'رصيد افتتاحي مخازن' : 'فاتورة';
if (!$isStockOpeningDoc) {
    $stmtType = $conn->prepare('SELECT pname FROM pro_tybes WHERE id = ? LIMIT 1');
    if ($stmtType) {
        $stmtType->bind_param('i', $tybe);
        $stmtType->execute();
        $tRow = $stmtType->get_result()->fetch_assoc();
        if (!empty($tRow['pname'])) {
            $typeName = (string) $tRow['pname'];
        }
        $stmtType->close();
    }
}

// دوال مساعدة سريعة لأسماء الحسابات والمستخدمين
$getAccName = function (int $accId) use ($conn): string {
    if ($accId <= 0) return '';
    $s = $conn->prepare('SELECT aname FROM acc_head WHERE id = ? LIMIT 1');
    if (!$s) return '';
    $s->bind_param('i', $accId);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    return trim((string) ($r['aname'] ?? ''));
};

$partyId = ($tybe === 18) ? (int) ($rowfat['acc2'] ?? 0) : (int) InvoiceProcessor::partyAccountId($rowfat);
$partyName = $getAccName($partyId);
$partyLabel = in_array($tybe, [4, 10, 12], true) ? 'المورد' : ($tybe === 18 ? 'المخزن المحول إليه' : 'العميل');
if ($tybe === 10 && (int) ($rowfat['store_id'] ?? 0) > 0 && (int) ($rowfat['acc1'] ?? 0) === (int) ($rowfat['store_id'] ?? 0)) {
    $partyLabel = 'العميل';
}

$storeName = $getAccName((int) ($rowfat['store_id'] ?? 0));
$empName = $getAccName((int) ($rowfat['emp_id'] ?? 0));

$userName = '';
$uid = (int) ($rowfat['user'] ?? 0);
if ($uid > 0) {
    $su = $conn->prepare('SELECT uname FROM users WHERE id = ? LIMIT 1');
    if ($su) {
        $su->bind_param('i', $uid);
        $su->execute();
        $ur = $su->get_result()->fetch_assoc();
        $userName = trim((string) ($ur['uname'] ?? ''));
        $su->close();
    }
}

// المبالغ والمدفوع
$fatTotal = (float) ($rowfat['fat_total'] ?? 0);
$fatDisc = (float) ($rowfat['fat_disc'] ?? 0);
$fatPlus = (float) ($rowfat['fat_plus'] ?? 0);
$fatNet = (float) ($rowfat['fat_net'] ?? 0);
$recordedProfit = (float) ($rowfat['profit'] ?? 0);

$paidAmount = 0.0;
$stmtPaid = $conn->prepare('SELECT COALESCE(SUM(pro_value), 0) AS paid FROM ot_head WHERE (pro_tybe = 1 OR pro_tybe = 2) AND op2 = ? AND isdeleted != 1');
if ($stmtPaid) {
    $stmtPaid->bind_param('i', $id);
    $stmtPaid->execute();
    $paidRow = $stmtPaid->get_result()->fetch_assoc();
    $paidAmount = (float) ($paidRow['paid'] ?? 0);
    $stmtPaid->close();
}
$remainingAmount = max(0.0, $fatNet - $paidAmount);

// جلب بنود الفاتورة مع بيانات الصنف والوحدة
$lines = [];
$totalQty = 0.0;
$totalDiscount = 0.0;
$totalSales = 0.0;
$totalCost = 0.0;
$totalItemsProfit = 0.0;

$sqlDet = 'SELECT fd.*, m.iname, m.code AS item_code, m.barcode AS item_barcode
           FROM fat_details fd
           LEFT JOIN myitems m ON m.id = fd.item_id
           WHERE (fd.fatid = ? OR fd.pro_id = ?) AND fd.isdeleted = 0';
if ($tybe === 18) {
    $sqlDet .= ' AND fd.qty_out > 0';
}
$sqlDet .= ' ORDER BY fd.id ASC';

$stmtDet = $conn->prepare($sqlDet);
$stmtUnit = $conn->prepare('SELECT u.uname FROM item_units iu JOIN myunits u ON u.id = iu.unit_id WHERE iu.item_id = ? AND ABS(iu.u_val - ?) < 0.0001 LIMIT 1');

if ($stmtDet) {
    $stmtDet->bind_param('ii', $id, $id);
    $stmtDet->execute();
    $resDet = $stmtDet->get_result();

    while ($d = $resDet->fetch_assoc()) {
        $itemId = (int) ($d['item_id'] ?? 0);
        $uVal = (float) ($d['u_val'] ?? 1);
        if ($uVal <= 0) {
            $uVal = 1.0;
        }

        if (in_array($tybe, [4, 10], true)) {
            $baseQty = (float) ($d['qty_in'] ?? 0);
        } elseif (in_array($tybe, [3, 9, 11, 18], true)) {
            $baseQty = (float) ($d['qty_out'] ?? 0);
        } elseif ($tybe === 14 && ((float) ($d['qty_in'] ?? 0) > 0 || (float) ($d['qty_out'] ?? 0) > 0)) {
            $baseQty = max((float) ($d['qty_in'] ?? 0), (float) ($d['qty_out'] ?? 0));
        } elseif (in_array($tybe, [12, 13, 14], true)) {
            $baseQty = (float) ($d['doc_qty'] ?? 0);
        } else {
            $baseQty = max((float) ($d['qty_out'] ?? 0), (float) ($d['qty_in'] ?? 0), (float) ($d['doc_qty'] ?? 0));
        }

        $displayQty = $baseQty / $uVal;
        $unitSellPrice = (float) ($d['price'] ?? 0) * $uVal;
        $unitCostPrice = (float) ($d['cost_price'] ?? 0) * $uVal;
        $lineDisc = (float) ($d['discount'] ?? 0);
        $lineTotal = (float) ($d['det_value'] ?? 0);
        $lineTotalCost = $baseQty * (float) ($d['cost_price'] ?? 0);
        $lineProfit = (float) ($d['profit'] ?? 0);
        $marginDenom = abs($lineTotal);
        $lineMargin = $marginDenom > 0.0001 ? (($lineProfit / $marginDenom) * 100.0) : 0.0;

        $unitName = '';
        if ($stmtUnit && $itemId > 0) {
            $stmtUnit->bind_param('id', $itemId, $uVal);
            $stmtUnit->execute();
            $uRow = $stmtUnit->get_result()->fetch_assoc();
            $unitName = trim((string) ($uRow['uname'] ?? ''));
        }

        $totalQty += $displayQty;
        $totalDiscount += $lineDisc;
        $totalSales += $lineTotal;
        $totalCost += $lineTotalCost;
        $totalItemsProfit += $lineProfit;

        $lines[] = [
            'item_id' => $itemId,
            'code' => trim((string) ($d['item_barcode'] ?: ($d['item_code'] ?: $itemId))),
            'name' => trim((string) ($d['iname'] ?? 'صنف غير محدد')),
            'notes' => trim((string) ($d['notes'] ?? '')),
            'unit' => $unitName !== '' ? $unitName : 'وحدة',
            'qty' => $displayQty,
            'unit_price' => $unitSellPrice,
            'unit_cost' => $unitCostPrice,
            'discount' => $lineDisc,
            'det_value' => $lineTotal,
            'total_cost' => $lineTotalCost,
            'profit' => $lineProfit,
            'margin' => $lineMargin,
        ];
    }
    $stmtDet->close();
}
if ($stmtUnit) {
    $stmtUnit->close();
}

// الربح بعد الخصم = الصافي − التكلفة (بعد التوزيع يطابق مجموع ربح البنود)
$profitAfterDisc = round($fatNet - $totalCost, 2);
$invoiceMargin = abs($fatNet) > 0.0001 ? (($profitAfterDisc / abs($fatNet)) * 100.0) : 0.0;
$itemsMargin = abs($totalSales) > 0.0001 ? (($totalItemsProfit / abs($totalSales)) * 100.0) : 0.0;
$profitDiff = round($profitAfterDisc - $totalItemsProfit, 2);

// روابط الإجراءات حسب الصلاحيات
$headerActions = [];

if (!$isStockOpeningDoc) {
    $printHref = in_array($tybe, [2, 3, 4, 13, 14, 18], true)
        ? 'print/print_sales.php?id=' . $id
        : 'print/receipt.php?id=' . $id . '&src=invoice';
    if (Can::canVisit($printHref)) {
        $headerActions[] = [
            'label' => 'طباعة الفاتورة',
            'url' => $printHref,
            'class' => 'k-btn-outline',
            'icon' => 'fa-print',
            'attr' => 'target="_blank"',
        ];
    }
}

if ($isStockOpeningDoc && Can::canVisit('items_start_balance.php')) {
    $headerActions[] = [
        'label' => 'تعديل الأرصدة الافتتاحية',
        'url' => 'items_start_balance.php',
        'class' => 'k-btn-secondary',
        'icon' => 'fa-edit',
    ];
} elseif ($tybe === InvoiceProcessor::INVOICE_TYPES['POS']
    && Can::check(InvoiceProcessor::permissionFor($tybe, 'edit'))) {
    require_once __DIR__ . '/includes/pos_type.php';
    $posEditPage = kody_pos_edit_page($rowstg['pos_type'] ?? 'barcode');
    if (!Can::canVisit($posEditPage . '?edit=' . $id)) {
        $posEditPage = '';
    }
    if ($posEditPage !== '') {
        $headerActions[] = [
            'label' => 'تعديل',
            'url' => $posEditPage . '?edit=' . $id,
            'class' => 'k-btn-secondary',
            'icon' => 'fa-edit',
        ];
    }
} elseif (!$isStockOpeningDoc
    && in_array($tybe, [3, 4, 10, 11, 13, 14, 18, 19], true)
    && Can::check(InvoiceProcessor::permissionFor($tybe, 'edit'))
    && Can::canVisit('sales.php?edit_id=' . $id)) {
    $headerActions[] = [
        'label' => 'تعديل',
        'url' => 'sales.php?edit_id=' . $id,
        'class' => 'k-btn-secondary',
        'icon' => 'fa-edit',
    ];
}

if (Can::check('items.pricing')) {
    $invOpsHref = 'inv_operations.php?h=' . md5((string) $id) . '&q=' . $id . '&t=' . md5((string) $tybe);
    $headerActions[] = [
        'label' => 'التسعير والباركود',
        'url' => $invOpsHref,
        'class' => 'k-btn-outline',
        'icon' => 'fa-barcode',
    ];
}

$headerActions[] = [
    'label' => 'رجوع',
    'url' => $backUrl,
    'class' => 'k-btn-primary',
    'icon' => 'fa-arrow-right',
];

$docTitle = 'تفاصيل الفاتورة #' . ($rowfat['pro_id'] ?: $id);
?>

<style>
  .inv-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1rem;
    margin-bottom: 1.25rem;
  }
  @media (max-width: 992px) {
    .inv-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 576px) {
    .inv-kpi-grid { grid-template-columns: 1fr; }
  }
  .inv-kpi-card {
    background: var(--k-bg-card);
    border: 1px solid var(--k-border);
    border-radius: var(--k-radius-lg);
    padding: 1rem 1.25rem;
    box-shadow: var(--k-shadow-xs);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
  }
  .inv-kpi-label {
    font-size: 0.82rem;
    color: var(--k-text-muted);
    margin-bottom: 0.25rem;
  }
  .inv-kpi-value {
    font-size: 1.4rem;
    font-weight: 800;
    color: var(--k-text-main);
    line-height: 1.2;
  }
  .inv-kpi-sub {
    font-size: 0.76rem;
    color: var(--k-text-muted);
    margin-top: 0.2rem;
  }
  .inv-kpi-icon {
    width: 46px;
    height: 46px;
    border-radius: var(--k-radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    flex-shrink: 0;
  }
  .inv-meta-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.75rem 1.25rem;
  }
  @media (max-width: 992px) {
    .inv-meta-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 576px) {
    .inv-meta-grid { grid-template-columns: 1fr; }
  }
  .inv-meta-item {
    display: flex;
    flex-direction: column;
    gap: 0.15rem;
  }
  .inv-meta-label {
    font-size: 0.78rem;
    color: var(--k-text-muted);
  }
  .inv-meta-val {
    font-size: 0.92rem;
    font-weight: 600;
    color: var(--k-text-main);
  }
  .inv-num {
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }
  @media print {
    .no-print, .k-page-actions, .k-toolbar { display: none !important; }
    .content-wrapper { margin: 0 !important; }
  }
</style>

<div class="content-wrapper">
  <div class="k-page-wrapper">
    <?= kody_page_header(
        $docTitle,
        'fa-file-invoice-dollar',
        [
            'الرئيسية' => 'dashboard.php',
            'ملخص العمليات' => $backUrl,
            $docTitle => '',
        ],
        $headerActions,
        $typeName
    ) ?>

    <!-- بطاقات الملخص المالي والربحية -->
    <div class="inv-kpi-grid">
      <div class="inv-kpi-card">
        <div>
          <div class="inv-kpi-label">صافي الفاتورة</div>
          <div class="inv-kpi-value inv-num"><?= number_format($fatNet, 2) ?></div>
          <div class="inv-kpi-sub">
            المدفوع: <?= number_format($paidAmount, 2) ?>
            <?php if ($remainingAmount > 0.009): ?>
              | المتبقي: <span class="text-danger font-weight-bold"><?= number_format($remainingAmount, 2) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="inv-kpi-icon" style="background: var(--k-primary-light); color: var(--k-primary);">
          <i class="fas fa-receipt"></i>
        </div>
      </div>

      <div class="inv-kpi-card">
        <div>
          <div class="inv-kpi-label">إجمالي تكلفة الأصناف</div>
          <div class="inv-kpi-value inv-num"><?= number_format($totalCost, 2) ?></div>
          <div class="inv-kpi-sub">عدد الأصناف: <?= count($lines) ?> | الكمية: <?= number_format($totalQty, 2) ?></div>
        </div>
        <div class="inv-kpi-icon" style="background: var(--k-warning-light); color: var(--k-warning);">
          <i class="fas fa-boxes"></i>
        </div>
      </div>

      <div class="inv-kpi-card">
        <div>
          <div class="inv-kpi-label">الربح بعد الخصم</div>
          <div class="inv-kpi-value inv-num <?= $profitAfterDisc >= 0 ? 'text-success' : 'text-danger' ?>">
            <?= number_format($profitAfterDisc, 2) ?>
          </div>
          <div class="inv-kpi-sub">يشمل نصيب كل صنف من خصم/إضافات الفاتورة</div>
        </div>
        <div class="inv-kpi-icon" style="background: <?= $profitAfterDisc >= 0 ? 'var(--k-success-light)' : 'var(--k-danger-light)' ?>; color: <?= $profitAfterDisc >= 0 ? 'var(--k-success)' : 'var(--k-danger)' ?>;">
          <i class="fas fa-chart-line"></i>
        </div>
      </div>

      <div class="inv-kpi-card">
        <div>
          <div class="inv-kpi-label">هامش الربح</div>
          <div class="inv-kpi-value inv-num <?= $invoiceMargin >= 0 ? 'text-info' : 'text-danger' ?>">
            <?= number_format($invoiceMargin, 1) ?>%
          </div>
          <div class="inv-kpi-sub">من صافي قيمة الفاتورة</div>
        </div>
        <div class="inv-kpi-icon" style="background: var(--k-info-light); color: var(--k-info);">
          <i class="fas fa-percentage"></i>
        </div>
      </div>
    </div>

    <!-- بيانات الفاتورة الأساسية -->
    <div class="k-card">
      <div class="k-card-header">
        <h3 class="k-card-title"><i class="fas fa-info-circle text-primary"></i> بيانات الفاتورة</h3>
        <span class="k-badge k-badge-secondary">ID: <?= $id ?></span>
      </div>
      <div class="k-card-body">
        <div class="inv-meta-grid">
          <div class="inv-meta-item">
            <span class="inv-meta-label">رقم الفاتورة</span>
            <span class="inv-meta-val"><?= htmlspecialchars((string) ($rowfat['pro_id'] ?: $id), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <div class="inv-meta-item">
            <span class="inv-meta-label">التاريخ</span>
            <span class="inv-meta-val"><?= htmlspecialchars((string) ($rowfat['pro_date'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <div class="inv-meta-item">
            <span class="inv-meta-label">وقت الإنشاء</span>
            <span class="inv-meta-val"><?= htmlspecialchars((string) ($rowfat['crtime'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <div class="inv-meta-item">
            <span class="inv-meta-label"><?= htmlspecialchars($partyLabel, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="inv-meta-val"><?= $partyName !== '' ? htmlspecialchars($partyName, ENT_QUOTES, 'UTF-8') : '—' ?></span>
          </div>
          <div class="inv-meta-item">
            <span class="inv-meta-label">المخزن</span>
            <span class="inv-meta-val"><?= $storeName !== '' ? htmlspecialchars($storeName, ENT_QUOTES, 'UTF-8') : '—' ?></span>
          </div>
          <div class="inv-meta-item">
            <span class="inv-meta-label">الموظف</span>
            <span class="inv-meta-val"><?= $empName !== '' ? htmlspecialchars($empName, ENT_QUOTES, 'UTF-8') : '—' ?></span>
          </div>
          <div class="inv-meta-item">
            <span class="inv-meta-label">المستخدم</span>
            <span class="inv-meta-val"><?= $userName !== '' ? htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') : '—' ?></span>
          </div>
          <div class="inv-meta-item">
            <span class="inv-meta-label">ملاحظات</span>
            <span class="inv-meta-val"><?= !empty($rowfat['info']) ? htmlspecialchars((string) $rowfat['info'], ENT_QUOTES, 'UTF-8') : '—' ?></span>
          </div>
        </div>
      </div>
    </div>

    <!-- جدول الأصناف والأرباح -->
    <div class="k-card">
      <div class="k-card-header">
        <h3 class="k-card-title"><i class="fas fa-list-ul text-primary"></i> أصناف الفاتورة وتفاصيل الربح</h3>
        <span class="k-badge k-badge-primary"><?= count($lines) ?> صنف</span>
      </div>

      <div class="k-toolbar no-print">
        <div class="k-toolbar-start">
          <div class="k-search-input-wrap">
            <i class="fas fa-search"></i>
            <input type="text" class="form-control" data-kody-table-search="#invoiceItemsTable" placeholder="ابحث باسم الصنف أو الكود...">
          </div>
        </div>
        <div class="k-toolbar-end">
          <?= kody_export_excel_button(
              '#invoiceItemsTable',
              'تفاصيل_ربح_فاتورة_' . ($rowfat['pro_id'] ?: $id),
              $docTitle . ' - ' . $typeName,
              ['class' => 'k-btn k-btn-sm k-btn-success', 'date' => (string) ($rowfat['pro_date'] ?? '')]
          ) ?>
          <button type="button" class="k-btn k-btn-sm k-btn-outline" onclick="window.print()">
            <i class="fas fa-print"></i> طباعة التقرير
          </button>
        </div>
      </div>

      <div class="k-table-wrap">
        <table class="k-table table-hover" id="invoiceItemsTable">
          <thead>
            <tr>
              <th>#</th>
              <th>الكود</th>
              <th>اسم الصنف</th>
              <th>الوحدة</th>
              <th>الكمية</th>
              <th>سعر الوحدة</th>
              <th>تكلفة الوحدة</th>
              <th>الخصم</th>
              <th>إجمالي البيع</th>
              <th>إجمالي التكلفة</th>
              <th>الربح</th>
              <th>هامش الربح</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($lines)): ?>
              <tr class="k-empty-row">
                <td colspan="12" class="text-center py-4 text-muted">لا توجد بنود مسجلة في هذه الفاتورة</td>
              </tr>
            <?php else: ?>
              <?php foreach ($lines as $idx => $ln): ?>
                <?php
                  $pClass = $ln['profit'] > 0.004
                      ? 'k-badge-success'
                      : ($ln['profit'] < -0.004 ? 'k-badge-danger' : 'k-badge-secondary');
                  $mClass = $ln['margin'] > 0.004
                      ? 'text-success'
                      : ($ln['margin'] < -0.004 ? 'text-danger' : 'text-muted');
                ?>
                <tr>
                  <td class="inv-num"><?= $idx + 1 ?></td>
                  <td class="inv-num text-muted"><?= htmlspecialchars($ln['code'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td>
                    <span class="font-weight-bold"><?= htmlspecialchars($ln['name'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($ln['notes'] !== ''): ?>
                      <small class="d-block text-muted"><?= htmlspecialchars($ln['notes'], ENT_QUOTES, 'UTF-8') ?></small>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars($ln['unit'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="inv-num font-weight-bold"><?= number_format($ln['qty'], 2) ?></td>
                  <td class="inv-num"><?= number_format($ln['unit_price'], 2) ?></td>
                  <td class="inv-num text-muted"><?= number_format($ln['unit_cost'], 2) ?></td>
                  <td class="inv-num"><?= number_format($ln['discount'], 2) ?></td>
                  <td class="inv-num font-weight-bold"><?= number_format($ln['det_value'], 2) ?></td>
                  <td class="inv-num text-muted"><?= number_format($ln['total_cost'], 2) ?></td>
                  <td class="inv-num">
                    <span class="k-badge <?= $pClass ?>"><?= number_format($ln['profit'], 2) ?></span>
                  </td>
                  <td class="inv-num font-weight-bold <?= $mClass ?>"><?= number_format($ln['margin'], 1) ?>%</td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
          <?php if (!empty($lines)): ?>
            <tfoot>
              <tr style="font-weight: 800; background: var(--k-bg-card-header);">
                <td colspan="4">الإجمالي</td>
                <td class="inv-num"><?= number_format($totalQty, 2) ?></td>
                <td colspan="2"></td>
                <td class="inv-num"><?= number_format($totalDiscount, 2) ?></td>
                <td class="inv-num"><?= number_format($totalSales, 2) ?></td>
                <td class="inv-num"><?= number_format($totalCost, 2) ?></td>
                <td class="inv-num <?= $totalItemsProfit >= 0 ? 'text-success' : 'text-danger' ?>">
                  <?= number_format($totalItemsProfit, 2) ?>
                </td>
                <td class="inv-num <?= $itemsMargin >= 0 ? 'text-success' : 'text-danger' ?>">
                  <?= number_format($itemsMargin, 1) ?>%
                </td>
              </tr>
            </tfoot>
          <?php endif; ?>
        </table>
      </div>

      <?php if ($fatDisc > 0 || $fatPlus > 0 || abs($profitDiff) > 0.01): ?>
        <div class="card-footer d-flex flex-wrap justify-content-between align-items-center" style="gap: 1rem;">
          <div class="d-flex flex-wrap" style="gap: 1.5rem;">
            <span>إجمالي قبل الخصم: <strong><?= number_format($fatTotal, 2) ?></strong></span>
            <?php if ($fatDisc > 0): ?>
              <span>خصم الفاتورة: <strong class="text-danger">-<?= number_format($fatDisc, 2) ?></strong></span>
            <?php endif; ?>
            <?php if ($fatPlus > 0): ?>
              <span>إضافات: <strong class="text-info">+<?= number_format($fatPlus, 2) ?></strong></span>
            <?php endif; ?>
            <span>صافي الفاتورة: <strong><?= number_format($fatNet, 2) ?></strong></span>
          </div>
          <div>
            صافي ربح الفاتورة بعد الخصم:
            <strong class="<?= $profitAfterDisc >= 0 ? 'text-success' : 'text-danger' ?>"><?= number_format($profitAfterDisc, 2) ?></strong>
            <?php if (abs($profitDiff) > 0.01): ?>
              <small class="text-muted">(بعد خصم/إضافات الفاتورة مقابل مجموع البنود: <?= number_format($profitDiff, 2) ?>)</small>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include('includes/footer.php'); ?>

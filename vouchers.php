<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/classes/InvoiceProcessor.php';

// Filter parameters (GET or POST)
$filterType = isset($_REQUEST['t']) ? trim((string)$_REQUEST['t']) : (isset($_REQUEST['tybe']) ? trim((string)$_REQUEST['tybe']) : '');
$startDate = isset($_REQUEST['strt']) ? trim((string)$_REQUEST['strt']) : '';
$endDate = isset($_REQUEST['end']) ? trim((string)$_REQUEST['end']) : '';

$where = ["h.isdeleted = 0"];
$params = [];
$types = "";

// 1 = Recive (قبض), 2 = Payment (صرف/دفع), 16 = Transfer، 21/22 = قبض/دفع متعدد
$receiptTypes = InvoiceProcessor::ACCOUNTING_TYPES['RECEIPT'] . ',' . InvoiceProcessor::ACCOUNTING_TYPES['MULTI_RECEIPT'];
$paymentTypes = InvoiceProcessor::ACCOUNTING_TYPES['PAYMENT'] . ',' . InvoiceProcessor::ACCOUNTING_TYPES['MULTI_PAYMENT'];
$allVoucherTypes = $receiptTypes . ',' . $paymentTypes . ',16';
if ($filterType === 'recive' || $filterType === '1') {
    $where[] = "h.pro_tybe IN ($receiptTypes)";
} elseif ($filterType === 'payment' || $filterType === '2') {
    $where[] = "h.pro_tybe IN ($paymentTypes)";
} elseif ($filterType === 'transfer' || $filterType === '16') {
    $where[] = "h.pro_tybe = 16";
} else {
    $where[] = "h.pro_tybe IN ($allVoucherTypes)";
}

if ($startDate !== '') {
    $where[] = "h.pro_date >= ?";
    $params[] = $startDate;
    $types .= "s";
}

if ($endDate !== '') {
    $where[] = "h.pro_date <= ?";
    $params[] = $endDate;
    $types .= "s";
}

$whereSql = implode(" AND ", $where);
$sql = "SELECT h.id, h.pro_date, h.crtime, h.pro_tybe, h.pro_value, h.pro_id, h.info, h.op2, h.shift_id,
               acc1.aname AS acc1_name, acc2.aname AS acc2_name,
               op.id AS linked_op_id, op.pro_id AS linked_op_no, op.pro_tybe AS linked_op_type,
               op.isdeleted AS linked_op_deleted, op.info AS linked_op_info,
               (SELECT pname FROM pro_tybes WHERE id = op.pro_tybe LIMIT 1) AS linked_op_type_name,
               co.user AS shift_user, co.date AS shift_date
        FROM ot_head h
        LEFT JOIN acc_head acc1 ON h.acc1 = acc1.id
        LEFT JOIN acc_head acc2 ON h.acc2 = acc2.id
        LEFT JOIN ot_head op ON h.op2 > 0 AND op.id = h.op2 AND op.id <> h.id
        LEFT JOIN closed_orders co ON h.shift_id > 0 AND co.id = h.shift_id
        WHERE $whereSql
        ORDER BY h.id DESC 
        LIMIT 300";

if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $resvoucher = $stmt->get_result();
} else {
    $resvoucher = $conn->query($sql);
}

$voucherCount = $resvoucher ? $resvoucher->num_rows : 0;

// عدد السندات لكل نوع (بنفس فلتر التاريخ) لعرضه على تابات الفلتر
$countWhere = ["isdeleted = 0", "pro_tybe IN ($allVoucherTypes)"];
$countParams = [];
$countTypes = "";
if ($startDate !== '') {
    $countWhere[] = "pro_date >= ?";
    $countParams[] = $startDate;
    $countTypes .= "s";
}
if ($endDate !== '') {
    $countWhere[] = "pro_date <= ?";
    $countParams[] = $endDate;
    $countTypes .= "s";
}
$countStmt = $conn->prepare("SELECT pro_tybe, COUNT(*) AS cnt FROM ot_head WHERE " . implode(" AND ", $countWhere) . " GROUP BY pro_tybe");
if (!empty($countParams)) {
    $countStmt->bind_param($countTypes, ...$countParams);
}
$countStmt->execute();
$typeCounts = [1 => 0, 2 => 0, 16 => 0, 21 => 0, 22 => 0];
$countRes = $countStmt->get_result();
while ($c = $countRes->fetch_assoc()) {
    $typeCounts[(int)$c['pro_tybe']] = (int)$c['cnt'];
}
$typeCounts[1] += $typeCounts[21];
$typeCounts[2] += $typeCounts[22];
$countStmt->close();

$activeTab = match (true) {
    $filterType === 'recive' || $filterType === '1' => 'recive',
    $filterType === 'payment' || $filterType === '2' => 'payment',
    $filterType === 'transfer' || $filterType === '16' => 'transfer',
    default => '',
};
$dateQuery = array_filter(['strt' => $startDate, 'end' => $endDate], fn ($v) => $v !== '');
$filterTabs = [
    ''         => ['label' => 'الكل',          'icon' => 'fa-list',         'class' => 'k-btn-secondary', 'count' => array_sum([$typeCounts[1], $typeCounts[2], $typeCounts[16]])],
    'recive'   => ['label' => 'سندات القبض',   'icon' => 'fa-arrow-down',   'class' => 'k-btn-success',   'count' => $typeCounts[1]],
    'payment'  => ['label' => 'سندات الدفع',   'icon' => 'fa-arrow-up',     'class' => 'k-btn-danger',    'count' => $typeCounts[2]],
    'transfer' => ['label' => 'تحويلات نقدية', 'icon' => 'fa-exchange-alt', 'class' => 'k-btn-info',      'count' => $typeCounts[16]],
];
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: 'السندات والتحويلات المالية',
      icon: 'fa-money-check-alt',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'الحسابات' => 'accounts.php',
          'السندات المالية' => ''
      ],
      actions: array_values(array_filter([
          [
              'label' => 'سند قبض جديد (وارد)',
              'url'   => 'add_voucher.php?t=recive',
              'class' => 'k-btn-success',
              'icon'  => 'fa-arrow-down'
          ],
          [
              'label' => 'سند صرف جديد (صادر)',
              'url'   => 'add_voucher.php?t=payment',
              'class' => 'k-btn-danger',
              'icon'  => 'fa-arrow-up'
          ],
          [
              'label' => 'تحويل نقدية (من صندوق لصندوق)',
              'url'   => 'add_voucher.php?t=transfer',
              'class' => 'k-btn-info text-white font-weight-bold',
              'icon'  => 'fa-exchange-alt'
          ]
      ], fn ($a) => Can::canVisit($a['url']))),
      badge: $voucherCount . ' عملية'
  ) ?>

  <div class="k-card">
    <div class="d-flex flex-wrap p-3 border-bottom" style="gap: .5rem;">
      <?php foreach ($filterTabs as $tabKey => $tab):
          $tabUrl = 'vouchers.php' . (($q = http_build_query(array_filter(['t' => $tabKey] + $dateQuery, fn ($v) => $v !== ''))) !== '' ? '?' . $q : '');
          $isActive = $activeTab === $tabKey;
      ?>
        <a href="<?= htmlspecialchars($tabUrl) ?>" class="k-btn k-btn-sm <?= $isActive ? $tab['class'] . ' text-white' : 'k-btn-outline' ?>">
          <i class="fas <?= $tab['icon'] ?>"></i> <?= $tab['label'] ?>
          <span class="k-badge <?= $isActive ? 'bg-white text-dark' : 'k-badge-secondary' ?> mr-1"><?= $tab['count'] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="k-toolbar">
      <div class="k-toolbar-start">
        <form method="GET" action="vouchers.php" class="d-flex align-items-center flex-wrap gap-2 m-0">
          <?php if ($activeTab !== ''): ?>
            <input type="hidden" name="t" value="<?= $activeTab ?>">
          <?php endif; ?>

          <input type="date" name="strt" value="<?= htmlspecialchars($startDate) ?>" class="k-input form-control-sm" style="width: 145px;" title="من تاريخ">
          <input type="date" name="end" value="<?= htmlspecialchars($endDate) ?>" class="k-input form-control-sm" style="width: 145px;" title="إلى تاريخ">

          <button type="submit" class="k-btn k-btn-secondary k-btn-sm">
            <i class="fas fa-filter"></i> تصفية
          </button>
          <?php if ($startDate !== '' || $endDate !== '' || $filterType !== ''): ?>
            <a href="vouchers.php" class="k-btn k-btn-outline k-btn-sm text-muted" title="إلغاء الفلتر">إلغاء</a>
          <?php endif; ?>
        </form>
      </div>

      <div class="k-toolbar-end">
        <div class="k-search-input-wrap">
          <i class="fas fa-search"></i>
          <input type="text" placeholder="بحث برقم السند، الحساب، العملية، أو الشيفت..." data-kody-table-search="#vouchersTable">
        </div>
      </div>
    </div>

    <?php if ($voucherCount === 0): ?>
      <?= kody_empty_state(
          title: 'لا توجد سجلات مطابقة لخيارات البحث',
          desc: 'يمكنك إنشاء سندات قبض للمبالغ الواردة، أو سندات صرف للمصروفات، أو تحويل مبالغ نقدية مباشرة بين الصناديق والبنوك.',
          icon: 'fa-money-check-alt',
          cta: Can::canVisit($filterType === 'transfer' ? 'add_voucher.php?t=transfer' : ($filterType === 'payment' ? 'add_voucher.php?t=payment' : 'add_voucher.php?t=recive')) ? [
              'label' => ($filterType === 'transfer' ? 'تحويل نقدية جديد' : ($filterType === 'payment' ? 'سند صرف جديد' : 'سند قبض جديد')),
              'url' => ($filterType === 'transfer' ? 'add_voucher.php?t=transfer' : ($filterType === 'payment' ? 'add_voucher.php?t=payment' : 'add_voucher.php?t=recive')),
              'icon' => ($filterType === 'transfer' ? 'fa-exchange-alt' : ($filterType === 'payment' ? 'fa-arrow-up' : 'fa-arrow-down'))
          ] : null
      ) ?>
    <?php else: ?>
      <?php
      $currentVouchersUrl = 'vouchers.php' . (($qBack = http_build_query(array_filter(['t' => $activeTab] + $dateQuery, fn ($v) => $v !== ''))) !== '' ? '?' . $qBack : '');
      $canPrintShiftReceipt = Can::canVisit('print/closed_session_receipt.php');
      $allInvoiceTypeIds = array_values(InvoiceProcessor::INVOICE_TYPES);
      ?>
      <div class="k-table-wrap">
        <table class="k-table" id="vouchersTable">
          <thead>
            <tr>
              <th style="width: 45px;">#</th>
              <th style="width: 85px;">رقم السند</th>
              <th style="width: 105px;">التاريخ</th>
              <th style="width: 155px;">وقت الإنشاء (crtime)</th>
              <th style="width: 120px;">النوع</th>
              <th>قيمة السند / التحويل</th>
              <th>الطرف الأول (المصدر / الصندوق)</th>
              <th>الطرف الثاني (المستلم / المقابل)</th>
              <th>العملية المرتبطة</th>
              <th style="width: 105px;" class="text-center">الشيفت</th>
              <th>البيان والملاحظات</th>
              <th style="width: 110px;" class="text-center">العمليات</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $x = 0;
            while ($row = $resvoucher->fetch_assoc()):
                $x++;
                $vid = (int)$row['id'];
                $proId = htmlspecialchars($row['pro_id'] ?? $vid, ENT_QUOTES, 'UTF-8');
                $proDate = htmlspecialchars($row['pro_date'] ?? '', ENT_QUOTES, 'UTF-8');
                $crtime = htmlspecialchars($row['crtime'] ?? '', ENT_QUOTES, 'UTF-8');
                $proType = (int)$row['pro_tybe'];
                $val = (float)($row['pro_value'] ?? 0);
                $acc1 = htmlspecialchars($row['acc1_name'] ?? '—', ENT_QUOTES, 'UTF-8');
                $acc2 = htmlspecialchars($row['acc2_name'] ?? '—', ENT_QUOTES, 'UTF-8');
                $info = htmlspecialchars($row['info'] ?? '', ENT_QUOTES, 'UTF-8');

                $rawOp2 = (int)($row['op2'] ?? 0);
                $linkedOpId = (int)($row['linked_op_id'] ?? 0);
                $linkedOpType = (int)($row['linked_op_type'] ?? 0);
                $linkedOpDeleted = (int)($row['linked_op_deleted'] ?? 0);
                $linkedOpNoRaw = ($row['linked_op_no'] !== null && $row['linked_op_no'] !== '') ? (string)$row['linked_op_no'] : (string)$linkedOpId;
                $linkedOpTypeName = trim((string)($row['linked_op_type_name'] ?? '')) ?: 'عملية';
                $isLockedByInvoice = ($linkedOpId > 0 && $linkedOpDeleted === 0 && in_array($linkedOpType, $allInvoiceTypeIds, true));

                $canViewLinkedOp = false;
                if ($linkedOpId > 0 && $linkedOpDeleted === 0 && in_array($linkedOpType, [3, 4, 9, 10, 11, 12, 13, 14, 18, 19], true)) {
                    $opViewPerms = [InvoiceProcessor::permissionFor($linkedOpType, 'view')];
                    if (in_array($linkedOpType, [3, 9, 11, 13, 14], true)) {
                        $opViewPerms[] = 'reports.sales';
                        if ($linkedOpType === 9) {
                            $opViewPerms[] = 'sales.view';
                            $opViewPerms[] = 'pos.use';
                        }
                    } elseif (in_array($linkedOpType, [4, 10, 12], true)) {
                        $opViewPerms[] = 'reports.purchases';
                    }
                    $canViewLinkedOp = Can::any(...array_values(array_unique($opViewPerms)));
                }

                $shiftId = (int)($row['shift_id'] ?? 0);
                $inShiftScope = in_array($proType, [1, 2, 16], true)
                    && $linkedOpId > 0
                    && $linkedOpDeleted === 0
                    && (
                        in_array($linkedOpType, [3, 9, 11], true)
                        || ($linkedOpType === 10 && mb_strpos((string)($row['linked_op_info'] ?? ''), 'مردود مبيعات') !== false)
                    );

                $multiReceipt = InvoiceProcessor::ACCOUNTING_TYPES['MULTI_RECEIPT'];
                $multiPayment = InvoiceProcessor::ACCOUNTING_TYPES['MULTI_PAYMENT'];
                if ($proType === 1 || $proType === $multiReceipt) {
                    $typeKey = 'recive';
                    $valColor = 'text-success';
                    $fromDisplay = '<span class="text-dark font-weight-bold">' . $acc1 . '</span>';
                    $toDisplay = '<span class="text-dark">' . $acc2 . '</span>';
                } elseif ($proType === 16) {
                    $typeKey = 'transfer';
                    $valColor = 'text-info';
                    // في التحويل: acc2 هو الصندوق المحول منه (دائن)، acc1 هو الصندوق المحول إليه (مدين)
                    $fromDisplay = '<span class="text-danger font-weight-bold"><i class="fas fa-arrow-up text-danger small ml-1"></i>من: ' . $acc2 . '</span>';
                    $toDisplay = '<span class="text-success font-weight-bold"><i class="fas fa-arrow-down text-success small ml-1"></i>إلى: ' . $acc1 . '</span>';
                } else {
                    $typeKey = 'payment';
                    $valColor = 'text-danger';
                    $fromDisplay = '<span class="text-dark font-weight-bold">' . $acc2 . '</span>';
                    $toDisplay = '<span class="text-dark">' . $acc1 . '</span>';
                }
            ?>
              <tr>
                <td><span class="text-muted small font-weight-bold"><?= $x ?></span></td>
                <td><span class="k-badge k-badge-secondary font-weight-bold"><?= $proId ?></span></td>
                <td><?= $proDate ?></td>
                <td>
                  <?php if ($crtime !== ''): ?>
                    <span dir="ltr" class="small text-monospace d-inline-block"><?= $crtime ?></span>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($proType === $multiReceipt): ?>
                    <span class="k-badge k-badge-success"><i class="fas fa-arrow-down ml-1"></i> سند قبض متعدد</span>
                  <?php elseif ($proType === 1): ?>
                    <span class="k-badge k-badge-success"><i class="fas fa-arrow-down ml-1"></i> قبض</span>
                  <?php elseif ($proType === 16): ?>
                    <span class="k-badge k-badge-info"><i class="fas fa-exchange-alt ml-1"></i> تحويل نقدية</span>
                  <?php elseif ($proType === $multiPayment): ?>
                    <span class="k-badge k-badge-danger"><i class="fas fa-arrow-up ml-1"></i> سند دفع متعدد</span>
                  <?php else: ?>
                    <span class="k-badge k-badge-danger"><i class="fas fa-arrow-up ml-1"></i> صرف</span>
                  <?php endif; ?>
                </td>
                <td>
                  <strong class="font-size-15 <?= $valColor ?>">
                    <?= number_format($val, 2) ?>
                  </strong>
                </td>
                <td><?= $fromDisplay ?></td>
                <td><?= $toDisplay ?></td>
                <td>
                  <?php if ($linkedOpId > 0):
                      $opLabel = htmlspecialchars($linkedOpTypeName . ' #' . $linkedOpNoRaw, ENT_QUOTES, 'UTF-8');
                      $opTitle = htmlspecialchars('معرّف العملية (op2): ' . $linkedOpId, ENT_QUOTES, 'UTF-8');
                  ?>
                    <?php if ($canViewLinkedOp):
                        $opHref = 'invoice_view.php?id=' . $linkedOpId . '&back=' . rawurlencode($currentVouchersUrl);
                    ?>
                      <a href="<?= htmlspecialchars($opHref, ENT_QUOTES, 'UTF-8') ?>" class="k-badge k-badge-primary font-weight-bold" title="<?= $opTitle ?>">
                        <i class="fas fa-file-invoice ml-1"></i><?= $opLabel ?>
                      </a>
                    <?php else: ?>
                      <span class="k-badge k-badge-secondary" title="<?= $opTitle ?>"><?= $opLabel ?></span>
                    <?php endif; ?>
                    <?php if ($linkedOpDeleted === 1): ?>
                      <span class="k-badge k-badge-danger mr-1">محذوفة</span>
                    <?php endif; ?>
                  <?php elseif ($rawOp2 > 0 && $rawOp2 !== $vid): ?>
                    <span class="k-badge k-badge-warning" title="عملية غير موجودة">#<?= $rawOp2 ?></span>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
                  <?php endif; ?>
                </td>
                <td class="text-center">
                  <?php if ($shiftId > 0):
                      $shiftTitleParts = ['شيفت مقفول #' . $shiftId];
                      if (!empty($row['shift_user'])) {
                          $shiftTitleParts[] = 'الكاشير: ' . $row['shift_user'];
                      }
                      if (!empty($row['shift_date'])) {
                          $shiftTitleParts[] = 'تاريخ الشيفت: ' . $row['shift_date'];
                      }
                      $shiftTitle = htmlspecialchars(implode(' | ', $shiftTitleParts), ENT_QUOTES, 'UTF-8');
                  ?>
                    <?php if ($canPrintShiftReceipt): ?>
                      <a href="print/closed_session_receipt.php?id=<?= $shiftId ?>" target="_blank" class="badge font-weight-bold px-2 py-1" style="background:#795548;color:#fff;text-decoration:none;" title="<?= $shiftTitle ?>">
                        شيفت #<?= $shiftId ?>
                      </a>
                    <?php else: ?>
                      <span class="badge font-weight-bold px-2 py-1" style="background:#795548;color:#fff;" title="<?= $shiftTitle ?>">
                        شيفت #<?= $shiftId ?>
                      </span>
                    <?php endif; ?>
                  <?php elseif ($inShiftScope): ?>
                    <span class="badge badge-success font-weight-bold px-2 py-1" style="background:#28a745;color:#fff;" title="شيفت مفتوح لم يُقفل بعد">مفتوح</span>
                  <?php else: ?>
                    <span class="text-muted small">—</span>
                  <?php endif; ?>
                </td>
                <td><?= $info !== '' ? $info : '<span class="text-muted small">—</span>' ?></td>
                <td class="text-center">
                  <div class="k-actions">
                    <?php if ($proType !== $multiReceipt && $proType !== $multiPayment && Can::canVisit('add_voucher.php?edit=' . $vid . '&t=' . $typeKey)) { ?>
                    <?= kody_action_btn('edit', 'add_voucher.php?edit=' . $vid . '&t=' . $typeKey, ['title' => 'تعديل ' . ($proType === 16 ? 'التحويل' : 'السند')]) ?>
                    <?php } ?>
                    <?php if ($isLockedByInvoice) { ?>
                    <span class="k-btn-action text-muted" title="مرتبط بـ <?= htmlspecialchars($linkedOpTypeName . ' رقم ' . $linkedOpNoRaw, ENT_QUOTES, 'UTF-8') ?> ولا يمكن حذفه"><i class="fas fa-lock"></i></span>
                    <?php } elseif (Can::check(($proType === 1 || $proType === $multiReceipt) ? 'receipts.delete' : 'payments.delete')) { ?>
                    <button type="button" 
                            class="k-btn-action k-btn-action-del btn-delete-voucher" 
                            data-id="<?= $vid ?>" 
                            data-number="<?= $proId ?>" 
                            data-type="<?= $proType ?>" 
                            data-name="<?= ($proType === $multiReceipt ? 'سند قبض متعدد رقم ' : ($proType === $multiPayment ? 'سند دفع متعدد رقم ' : ($proType === 16 ? 'تحويل نقدية رقم ' : ($proType === 1 ? 'سند قبض رقم ' : 'سند صرف رقم ')))) . $proId ?>" 
                            title="حذف <?= ($proType === 16 ? 'التحويل' : 'السند') ?>">
                      <i class="fas fa-trash-alt"></i>
                    </button>
                    <?php } ?>
                  </div>
                </td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
  var isDeletingVoucher = false;

  $(document).on("click", ".btn-delete-voucher", function(e) {
    e.preventDefault();
    if (isDeletingVoucher) return false;

    var $btn = $(this);
    if ($btn.hasClass("disabled") || $btn.prop("disabled")) return false;

    var vid = $btn.data("id");
    var vName = $btn.data("name") || ("سند رقم " + vid);
    var vType = parseInt($btn.data("type"), 10);
    var typeTitle = (vType === 16) ? "التحويل" : (vType === 1 ? "سند القبض" : "سند الصرف");
    var $tr = $btn.closest("tr");

    if (typeof Swal === "undefined") {
      if (confirm("هل أنت متأكد من حذف " + vName + "؟")) {
        window.location.href = "do/dodel_voucher.php?del=" + vid;
      }
      return;
    }

    Swal.fire({
      title: "تأكيد حذف " + typeTitle,
      html: "هل أنت متأكد من رغبتك في حذف <strong>" + vName + "</strong>؟<br><small class=\"text-danger mt-2 d-inline-block\"><i class=\"fas fa-exclamation-triangle ml-1\"></i>سيتم إلغاء أثر هذا السند المالي وحذف كافة قيوده المحاسبية نهائياً.</small>",
      type: "warning",
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#ef4444",
      cancelButtonColor: "#64748b",
      confirmButtonText: "<i class=\"fas fa-trash-alt ml-1\"></i> نعم، احذف",
      cancelButtonText: "إلغاء",
      reverseButtons: true,
      focusCancel: true,
      showLoaderOnConfirm: true,
      preConfirm: function() {
        if (isDeletingVoucher) return false;
        isDeletingVoucher = true;
        $btn.prop("disabled", true).addClass("disabled");

        return $.ajax({
          url: "do/dodel_voucher.php",
          type: "POST",
          data: { del: vid, ajax: 1 },
          dataType: "json"
        }).then(function(res) {
          if (!res || !res.success) {
            isDeletingVoucher = false;
            $btn.prop("disabled", false).removeClass("disabled");
            throw new Error(res && res.error ? res.error : "تعذر حذف السند");
          }
          return res;
        }).catch(function(err) {
          isDeletingVoucher = false;
          $btn.prop("disabled", false).removeClass("disabled");
          var msg = (err.responseJSON && err.responseJSON.error) 
                    ? err.responseJSON.error 
                    : (err.message || "حدث خطأ أثناء الاتصال بالخادم");
          Swal.showValidationMessage(msg);
        });
      },
      allowOutsideClick: function() { return !Swal.isLoading(); }
    }).then(function(result) {
      if (result.value || result.isConfirmed) {
        Swal.fire({
          type: "success",
          icon: "success",
          title: "تم الحذف بنجاح",
          text: "تم حذف " + vName + " بنجاح وتحديث الحسابات المرتبطة.",
          timer: 1600,
          showConfirmButton: false
        });

        $tr.css("background-color", "#fee2e2").fadeOut(400, function() {
          $(this).remove();
          var remaining = $("#vouchersTable tbody tr").length;
          if (remaining === 0) {
            location.reload();
          }
        });
      } else {
        isDeletingVoucher = false;
        $btn.prop("disabled", false).removeClass("disabled");
      }
    });
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

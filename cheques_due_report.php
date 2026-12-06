<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/classes/ChequeProcessor.php';

$mode = isset($_GET['mode']) ? trim((string) $_GET['mode']) : 'due';
$today = date('Y-m-d');
$week = date('Y-m-d', strtotime('+7 days'));

$recv = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE'];
$pay = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_PAY'];

$where = [
    'h.isdeleted = 0',
    "h.pro_tybe IN ($recv, $pay)",
    "h.cheque_status IN ('open','endorsed')",
];

if ($mode === 'overdue') {
    $where[] = "h.accural_date < '$today'";
    $title = 'شيكات متأخرة';
} elseif ($mode === 'week') {
    $where[] = "h.accural_date BETWEEN '$today' AND '$week'";
    $title = 'شيكات تستحق خلال أسبوع';
} else {
    $where[] = "h.accural_date <= '$today'";
    $title = 'شيكات مستحقة اليوم وما قبل';
}

$sql = 'SELECT h.id, h.pro_id, h.pro_tybe, h.pro_serial, h.cheque_bank_name, h.pro_value,
               h.pro_date, h.accural_date, h.cheque_status,
               a1.aname AS acc1_name, a2.aname AS acc2_name
        FROM ot_head h
        LEFT JOIN acc_head a1 ON a1.id = h.acc1
        LEFT JOIN acc_head a2 ON a2.id = h.acc2
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY h.accural_date ASC, h.id ASC
        LIMIT 500';
$res = $conn->query($sql);
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: $title,
      icon: 'fa-calendar-check',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'الشيكات' => 'cheques.php',
          'تقرير الاستحقاق' => '',
      ]
  ) ?>

  <section class="content">
    <div class="container-fluid">
      <div class="mb-3">
        <a class="btn btn-sm <?= $mode === 'due' ? 'btn-primary' : 'btn-outline-primary' ?>" href="?mode=due">مستحق</a>
        <a class="btn btn-sm <?= $mode === 'overdue' ? 'btn-danger' : 'btn-outline-danger' ?>" href="?mode=overdue">متأخر</a>
        <a class="btn btn-sm <?= $mode === 'week' ? 'btn-info' : 'btn-outline-info' ?>" href="?mode=week">خلال أسبوع</a>
        <a class="btn btn-sm btn-secondary" href="cheques.php">القائمة</a>
      </div>

      <div class="k-card">
        <div class="table-responsive">
          <table class="table table-sm table-striped mb-0">
            <thead>
              <tr>
                <th>الاستحقاق</th>
                <th>النوع</th>
                <th>رقم الشيك</th>
                <th>المبلغ</th>
                <th>الحالة</th>
                <th>الأطراف</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php if ($res && $res->num_rows): while ($row = $res->fetch_assoc()):
                  $over = $row['accural_date'] < $today;
                  ?>
                <tr class="<?= $over ? 'table-warning' : '' ?>">
                  <td><?= htmlspecialchars((string) $row['accural_date']) ?></td>
                  <td><?= htmlspecialchars(ChequeProcessor::typeName((int) $row['pro_tybe'])) ?></td>
                  <td><?= htmlspecialchars((string) $row['pro_serial']) ?></td>
                  <td><?= number_format((float) $row['pro_value'], 2) ?></td>
                  <td><?= htmlspecialchars(ChequeProcessor::statusLabel($row['cheque_status'])) ?></td>
                  <td class="small"><?= htmlspecialchars(($row['acc1_name'] ?? '') . ' / ' . ($row['acc2_name'] ?? '')) ?></td>
                  <td><a href="cheque_view.php?id=<?= (int) $row['id'] ?>" class="btn btn-xs btn-outline-primary">فتح</a></td>
                </tr>
              <?php endwhile; else: ?>
                <tr><td colspan="7" class="text-center text-muted py-4">لا توجد شيكات في هذا الفلتر</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

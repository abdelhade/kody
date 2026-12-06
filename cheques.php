<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/classes/ChequeProcessor.php';

$filterType = isset($_REQUEST['t']) ? trim((string) $_REQUEST['t']) : '';
$statusFilter = isset($_REQUEST['status']) ? trim((string) $_REQUEST['status']) : '';
$startDate = isset($_REQUEST['strt']) ? trim((string) $_REQUEST['strt']) : '';
$endDate = isset($_REQUEST['end']) ? trim((string) $_REQUEST['end']) : '';
$q = isset($_REQUEST['q']) ? trim((string) $_REQUEST['q']) : '';

$recv = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE'];
$pay = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_PAY'];

$where = ['h.isdeleted = 0', "h.pro_tybe IN ($recv, $pay)"];
$params = [];
$types = '';

if ($filterType === 'receive' || $filterType === '24') {
    $where[] = 'h.pro_tybe = ' . $recv;
} elseif ($filterType === 'pay' || $filterType === '25') {
    $where[] = 'h.pro_tybe = ' . $pay;
}

if ($statusFilter !== '' && in_array($statusFilter, ['open', 'endorsed', 'collected', 'cancelled'], true)) {
    $where[] = 'h.cheque_status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}

if ($startDate !== '') {
    $where[] = 'h.accural_date >= ?';
    $params[] = $startDate;
    $types .= 's';
}
if ($endDate !== '') {
    $where[] = 'h.accural_date <= ?';
    $params[] = $endDate;
    $types .= 's';
}
if ($q !== '') {
    $where[] = '(h.pro_serial LIKE ? OR h.cheque_bank_name LIKE ? OR h.info LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}

$whereSql = implode(' AND ', $where);
$sql = "SELECT h.id, h.pro_id, h.pro_tybe, h.pro_date, h.accural_date, h.pro_value,
               h.pro_serial, h.cheque_status, h.cheque_bank_name, h.info,
               a1.aname AS acc1_name, a2.aname AS acc2_name, af.aname AS fund_name
        FROM ot_head h
        LEFT JOIN acc_head a1 ON a1.id = h.acc1
        LEFT JOIN acc_head a2 ON a2.id = h.acc2
        LEFT JOIN acc_head af ON af.id = h.acc_fund
        WHERE $whereSql
        ORDER BY h.id DESC
        LIMIT 400";

if ($params) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
} else {
    $res = $conn->query($sql);
}

$canAdd = Can::check('cheques.add');
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: 'الشيكات',
      icon: 'fa-money-check',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'السندات' => 'vouchers.php',
          'الشيكات' => '',
      ],
      actions: array_values(array_filter([
          $canAdd ? [
              'label' => 'شيك قبض',
              'url' => 'add_cheque.php?t=receive',
              'icon' => 'fa-plus',
              'class' => 'k-btn k-btn-success',
          ] : null,
          $canAdd ? [
              'label' => 'شيك دفع',
              'url' => 'add_cheque.php?t=pay',
              'icon' => 'fa-plus',
              'class' => 'k-btn k-btn-danger',
          ] : null,
          [
              'label' => 'تقرير الاستحقاق',
              'url' => 'cheques_due_report.php',
              'icon' => 'fa-calendar-alt',
              'class' => 'k-btn k-btn-secondary',
          ],
      ]))
  ) ?>

  <section class="content">
    <div class="container-fluid">
      <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-success">تم التنفيذ بنجاح</div>
      <?php endif; ?>
      <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-danger"><?= htmlspecialchars((string) $_GET['error'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="k-card mb-3">
        <div class="k-card-body">
          <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2">
              <label class="k-label">النوع</label>
              <select name="t" class="form-control form-control-sm">
                <option value="">الكل</option>
                <option value="receive" <?= $filterType === 'receive' ? 'selected' : '' ?>>شيك قبض</option>
                <option value="pay" <?= $filterType === 'pay' ? 'selected' : '' ?>>شيك دفع</option>
              </select>
            </div>
            <div class="col-md-2">
              <label class="k-label">الحالة</label>
              <select name="status" class="form-control form-control-sm">
                <option value="">الكل</option>
                <?php foreach (['open' => 'مفتوح', 'endorsed' => 'مُظهَّر', 'collected' => 'محصّل', 'cancelled' => 'ملغى'] as $k => $lbl): ?>
                  <option value="<?= $k ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-2">
              <label class="k-label">استحقاق من</label>
              <input type="date" name="strt" value="<?= htmlspecialchars($startDate) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
              <label class="k-label">إلى</label>
              <input type="date" name="end" value="<?= htmlspecialchars($endDate) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
              <label class="k-label">بحث</label>
              <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control form-control-sm" placeholder="رقم شيك / بنك">
            </div>
            <div class="col-md-2">
              <button class="btn btn-primary btn-sm btn-block">تصفية</button>
            </div>
          </form>
        </div>
      </div>

      <div class="k-card">
        <div class="table-responsive">
          <table class="table table-sm table-hover table-striped mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>النوع</th>
                <th>رقم الشيك</th>
                <th>البنك</th>
                <th>التاريخ</th>
                <th>الاستحقاق</th>
                <th>المبلغ</th>
                <th>الحالة</th>
                <th>الأطراف</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php if ($res && $res->num_rows): while ($row = $res->fetch_assoc()): ?>
                <tr>
                  <td><?= (int) $row['pro_id'] ?></td>
                  <td><?= htmlspecialchars(ChequeProcessor::typeName((int) $row['pro_tybe'])) ?></td>
                  <td><?= htmlspecialchars((string) $row['pro_serial']) ?></td>
                  <td><?= htmlspecialchars((string) ($row['cheque_bank_name'] ?? '')) ?></td>
                  <td><?= htmlspecialchars((string) $row['pro_date']) ?></td>
                  <td><?= htmlspecialchars((string) $row['accural_date']) ?></td>
                  <td class="text-nowrap"><?= number_format((float) $row['pro_value'], 2) ?></td>
                  <td>
                    <span class="badge badge-<?= $row['cheque_status'] === 'collected' ? 'success' : ($row['cheque_status'] === 'open' ? 'info' : 'secondary') ?>">
                      <?= htmlspecialchars(ChequeProcessor::statusLabel($row['cheque_status'])) ?>
                    </span>
                  </td>
                  <td class="small">
                    <?= htmlspecialchars((string) ($row['acc1_name'] ?? '')) ?>
                    <span class="text-muted">/</span>
                    <?= htmlspecialchars((string) ($row['acc2_name'] ?? '')) ?>
                  </td>
                  <td>
                    <a class="btn btn-xs btn-outline-primary" href="cheque_view.php?id=<?= (int) $row['id'] ?>">عرض</a>
                  </td>
                </tr>
              <?php endwhile; else: ?>
                <tr><td colspan="10" class="text-center text-muted py-4">لا توجد شيكات</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/classes/ChequeProcessor.php';

$canAdd = Can::check('cheques.add');
$canClear = Can::check('cheques.clear');
$canBounce = Can::check('cheques.bounce');
$canCancel = Can::check('cheques.delete');

$status = isset($_GET['status']) ? trim((string) $_GET['status']) : 'pending';
$direction = isset($_GET['direction']) ? trim((string) $_GET['direction']) : '';
$due = isset($_GET['due']) ? trim((string) $_GET['due']) : '';
$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$allowedStatus = ['', 'pending', 'cleared', 'bounced', 'cancelled', 'overdue'];
if (!in_array($status, $allowedStatus, true)) {
    $status = 'pending';
}
if (!in_array($direction, ['', 'in', 'out'], true)) {
    $direction = '';
}

$where = ['c.isdeleted = 0'];
$params = [];
$types = '';

if ($status === 'overdue') {
    $where[] = "c.status = 'pending' AND c.due_date < CURDATE()";
} elseif ($status !== '') {
    $where[] = 'c.status = ?';
    $params[] = $status;
    $types .= 's';
}
if ($direction !== '') {
    $where[] = 'c.direction = ?';
    $params[] = $direction;
    $types .= 's';
}
if ($due === 'today') {
    $where[] = 'c.due_date = CURDATE()';
} elseif ($due === 'week') {
    $where[] = 'c.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
}
if ($q !== '') {
    $where[] = '(c.cheque_no LIKE ? OR c.bank_name LIKE ? OR c.info LIKE ? OR party.aname LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}

$sql = 'SELECT c.*, party.aname AS party_name, fund.aname AS fund_name
        FROM cheques c
        LEFT JOIN acc_head party ON party.id = c.party_acc_id
        LEFT JOIN acc_head fund ON fund.id = c.fund_acc_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY c.due_date ASC, c.id DESC
        LIMIT 500';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rows = $stmt->get_result();

$counts = ['pending' => 0, 'cleared' => 0, 'bounced' => 0, 'cancelled' => 0, 'overdue' => 0];
$cntRes = $conn->query(
    "SELECT status, COUNT(*) cnt FROM cheques WHERE isdeleted = 0 GROUP BY status"
);
if ($cntRes) {
    while ($c = $cntRes->fetch_assoc()) {
        $counts[$c['status']] = (int) $c['cnt'];
    }
}
$overRes = $conn->query(
    "SELECT COUNT(*) cnt FROM cheques WHERE isdeleted = 0 AND status = 'pending' AND due_date < CURDATE()"
);
if ($overRes) {
    $counts['overdue'] = (int) ($overRes->fetch_assoc()['cnt'] ?? 0);
}

$msg = isset($_GET['msg']) ? (string) $_GET['msg'] : '';
$err = isset($_GET['error']) ? (string) $_GET['error'] : '';
$today = date('Y-m-d');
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
              'label' => 'شيك جديد',
              'url' => 'add_cheque.php',
              'icon' => 'fa-plus',
              'class' => 'k-btn k-btn-primary',
          ] : null,
      ]))
  ) ?>

  <section class="content">
    <div class="container-fluid">
      <?php if ($msg !== ''): ?>
        <div class="alert alert-success"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if ($err !== ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="d-flex flex-wrap mb-3" style="gap:8px;">
        <?php
        $tabs = [
            'pending' => ['معلق', $counts['pending'], 'k-btn-warning'],
            'overdue' => ['متأخر', $counts['overdue'], 'k-btn-danger'],
            'cleared' => ['محصّل', $counts['cleared'], 'k-btn-success'],
            'bounced' => ['مرتد', $counts['bounced'], 'k-btn-secondary'],
            'cancelled' => ['ملغي', $counts['cancelled'], 'k-btn-outline'],
            '' => ['الكل', array_sum([$counts['pending'], $counts['cleared'], $counts['bounced'], $counts['cancelled']]), 'k-btn-secondary'],
        ];
        foreach ($tabs as $key => $tab):
            $active = $status === $key ? ' active text-white' : '';
            $href = 'cheques.php?status=' . urlencode((string) $key)
                . ($direction !== '' ? '&direction=' . urlencode($direction) : '')
                . ($q !== '' ? '&q=' . urlencode($q) : '');
        ?>
          <a href="<?= $href ?>" class="k-btn <?= $tab[2] ?><?= $active ?>">
            <?= htmlspecialchars($tab[0], ENT_QUOTES, 'UTF-8') ?>
            <span class="badge badge-light mr-1"><?= (int) $tab[1] ?></span>
          </a>
        <?php endforeach; ?>
      </div>

      <form method="get" class="card mb-3">
        <div class="card-body row">
          <input type="hidden" name="status" value="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
          <div class="col-md-3 mb-2">
            <label>الاتجاه</label>
            <select name="direction" class="form-control">
              <option value="">الكل</option>
              <option value="in" <?= $direction === 'in' ? 'selected' : '' ?>>وارد (قبض)</option>
              <option value="out" <?= $direction === 'out' ? 'selected' : '' ?>>صادر (صرف)</option>
            </select>
          </div>
          <div class="col-md-3 mb-2">
            <label>الاستحقاق</label>
            <select name="due" class="form-control">
              <option value="">الكل</option>
              <option value="today" <?= $due === 'today' ? 'selected' : '' ?>>اليوم</option>
              <option value="week" <?= $due === 'week' ? 'selected' : '' ?>>خلال 7 أيام</option>
            </select>
          </div>
          <div class="col-md-4 mb-2">
            <label>بحث</label>
            <input type="text" name="q" class="form-control" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>" placeholder="رقم شيك / بنك / طرف / بيان">
          </div>
          <div class="col-md-2 mb-2 d-flex align-items-end">
            <button class="btn btn-primary btn-block" type="submit"><i class="fas fa-search ml-1"></i> بحث</button>
          </div>
        </div>
      </form>

      <div class="card">
        <div class="card-body table-responsive p-0">
          <table class="table table-hover table-striped mb-0">
            <thead>
              <tr>
                <th>#</th>
                <th>الاتجاه</th>
                <th>رقم الشيك</th>
                <th>الطرف</th>
                <th>البنك</th>
                <th>المبلغ</th>
                <th>التحرير</th>
                <th>الاستحقاق</th>
                <th>الحالة</th>
                <th>إجراءات</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$rows || $rows->num_rows === 0): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">لا توجد شيكات</td></tr>
              <?php else: while ($row = $rows->fetch_assoc()):
                  $isOverdue = $row['status'] === 'pending' && $row['due_date'] < $today;
                  $statusClass = match ($row['status']) {
                      'pending' => $isOverdue ? 'badge-danger' : 'badge-warning',
                      'cleared' => 'badge-success',
                      'bounced' => 'badge-secondary',
                      'cancelled' => 'badge-dark',
                      default => 'badge-light',
                  };
              ?>
                <tr class="<?= $isOverdue ? 'table-danger' : '' ?>">
                  <td><?= (int) $row['id'] ?></td>
                  <td><?= htmlspecialchars(ChequeProcessor::directionLabel($row['direction']), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><strong><?= htmlspecialchars($row['cheque_no'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                  <td><?= htmlspecialchars((string) ($row['party_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= htmlspecialchars((string) ($row['bank_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= number_format((float) $row['amount'], 2) ?></td>
                  <td><?= htmlspecialchars($row['issue_date'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= htmlspecialchars($row['due_date'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td>
                    <span class="badge <?= $statusClass ?>">
                      <?= htmlspecialchars(ChequeProcessor::statusLabel($row['status']), ENT_QUOTES, 'UTF-8') ?>
                      <?= $isOverdue ? ' (متأخر)' : '' ?>
                    </span>
                  </td>
                  <td class="text-nowrap">
                    <?php if ($row['status'] === 'pending' && $canClear): ?>
                      <button type="button" class="btn btn-sm btn-success js-clear-cheque"
                              data-id="<?= (int) $row['id'] ?>"
                              data-no="<?= htmlspecialchars($row['cheque_no'], ENT_QUOTES, 'UTF-8') ?>"
                              data-fund="<?= (int) ($row['fund_acc_id'] ?? 0) ?>"
                              data-dir="<?= htmlspecialchars($row['direction'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= $row['direction'] === 'out' ? 'صرف' : 'تحصيل' ?>
                      </button>
                    <?php endif; ?>
                    <?php if (in_array($row['status'], ['pending', 'cleared'], true) && $canBounce): ?>
                      <button type="button" class="btn btn-sm btn-outline-secondary js-bounce-cheque"
                              data-id="<?= (int) $row['id'] ?>"
                              data-no="<?= htmlspecialchars($row['cheque_no'], ENT_QUOTES, 'UTF-8') ?>">
                        ارتجاع
                      </button>
                    <?php endif; ?>
                    <?php if ($row['status'] === 'pending' && $canCancel): ?>
                      <form method="post" action="do/docancel_cheque.php" class="d-inline"
                            onsubmit="return confirm('إلغاء الشيك <?= htmlspecialchars($row['cheque_no'], ENT_QUOTES, 'UTF-8') ?>؟');">
                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">إلغاء</button>
                      </form>
                    <?php endif; ?>
                    <?php if (!empty($row['ot_head_id'])): ?>
                      <a class="btn btn-sm btn-link" href="add_voucher.php?edit=<?= (int) $row['ot_head_id'] ?>" title="السند">سند</a>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endwhile; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</div>

<!-- مودال التحصيل -->
<div class="modal fade" id="clearChequeModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <form method="post" action="do/doclear_cheque.php" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">تحصيل / صرف الشيك <span id="clearChequeNo"></span></h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="clearChequeId">
        <div class="form-group">
          <label>تاريخ التحصيل</label>
          <input type="date" name="clear_date" class="form-control" value="<?= $today ?>" required>
        </div>
        <div class="form-group">
          <label>الخزنة / البنك</label>
          <select name="fund_acc_id" id="clearFundSelect" class="form-control" required>
            <option value="">— اختر —</option>
            <?php
            $funds = $conn->query(
                "SELECT id, aname, code FROM acc_head
                 WHERE isdeleted = 0 AND (is_fund = 1 OR code LIKE '121%' OR code LIKE '124%')
                 ORDER BY code, aname"
            );
            if ($funds) {
                while ($f = $funds->fetch_assoc()) {
                    echo '<option value="' . (int) $f['id'] . '">'
                        . htmlspecialchars($f['aname'] . ' (' . $f['code'] . ')', ENT_QUOTES, 'UTF-8')
                        . '</option>';
                }
            }
            ?>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
        <button type="submit" class="btn btn-success">تأكيد</button>
      </div>
    </form>
  </div>
</div>

<!-- مودال الارتجاع -->
<div class="modal fade" id="bounceChequeModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <form method="post" action="do/dobounce_cheque.php" class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">ارتجاع الشيك <span id="bounceChequeNo"></span></h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="bounceChequeId">
        <div class="alert alert-warning small mb-3">
          لو الشيك محصّل قبل كده هيتعمل سند عكسي تلقائي.
        </div>
        <div class="form-group">
          <label>سبب الارتجاع (اختياري)</label>
          <input type="text" name="note" class="form-control" maxlength="200">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
        <button type="submit" class="btn btn-outline-secondary">تأكيد الارتجاع</button>
      </div>
    </form>
  </div>
</div>

<script>
document.querySelectorAll('.js-clear-cheque').forEach(function (btn) {
  btn.addEventListener('click', function () {
    document.getElementById('clearChequeId').value = btn.dataset.id;
    document.getElementById('clearChequeNo').textContent = btn.dataset.no || '';
    var fund = btn.dataset.fund || '';
    var sel = document.getElementById('clearFundSelect');
    if (fund && sel) sel.value = fund;
    $('#clearChequeModal').modal('show');
  });
});
document.querySelectorAll('.js-bounce-cheque').forEach(function (btn) {
  btn.addEventListener('click', function () {
    document.getElementById('bounceChequeId').value = btn.dataset.id;
    document.getElementById('bounceChequeNo').textContent = btn.dataset.no || '';
    $('#bounceChequeModal').modal('show');
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/classes/ChequeProcessor.php';
require_once __DIR__ . '/classes/UserDefaults.php';

$direction = isset($_GET['direction']) && $_GET['direction'] === 'out' ? 'out' : 'in';
$today = date('Y-m-d');
$err = isset($_GET['error']) ? (string) $_GET['error'] : '';

$partyCode = $direction === 'out' ? '211%' : '122%';
$parties = $conn->query(
    "SELECT id, aname, code FROM acc_head
     WHERE isdeleted = 0 AND (code LIKE '122%' OR code LIKE '211%' OR code LIKE '125%' OR code LIKE '212%')
     ORDER BY code, aname LIMIT 2000"
);
$funds = $conn->query(
    "SELECT id, aname, code FROM acc_head
     WHERE isdeleted = 0 AND (is_fund = 1 OR code LIKE '121%' OR code LIKE '124%')
     ORDER BY code, aname"
);

$defFund = (int) UserDefaults::get($conn, 'fund');
$defParty = (int) UserDefaults::get($conn, $direction === 'out' ? 'supplier' : 'client');
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: 'تسجيل شيك جديد',
      icon: 'fa-money-check',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'الشيكات' => 'cheques.php',
          'شيك جديد' => '',
      ]
  ) ?>

  <section class="content">
    <div class="container-fluid" style="max-width:820px;">
      <?php if ($err !== ''): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="d-flex mb-3" style="gap:8px;">
        <a href="add_cheque.php?direction=in" class="k-btn <?= $direction === 'in' ? 'k-btn-success text-white' : 'k-btn-outline' ?>">
          <i class="fas fa-arrow-down ml-1"></i> شيك وارد (قبض)
        </a>
        <a href="add_cheque.php?direction=out" class="k-btn <?= $direction === 'out' ? 'k-btn-danger text-white' : 'k-btn-outline' ?>">
          <i class="fas fa-arrow-up ml-1"></i> شيك صادر (صرف)
        </a>
      </div>

      <div class="card">
        <div class="card-body">
          <form method="post" action="do/doadd_cheque.php" id="chequeForm">
            <input type="hidden" name="direction" value="<?= htmlspecialchars($direction, ENT_QUOTES, 'UTF-8') ?>">

            <div class="row">
              <div class="col-md-6 mb-3">
                <label>رقم الشيك <span class="text-danger">*</span></label>
                <input type="text" name="cheque_no" class="form-control" required maxlength="64" autofocus>
              </div>
              <div class="col-md-6 mb-3">
                <label>اسم البنك على الشيك</label>
                <input type="text" name="bank_name" class="form-control" maxlength="120" placeholder="مثال: البنك الأهلي">
              </div>
              <div class="col-md-6 mb-3">
                <label><?= $direction === 'out' ? 'المورد / الطرف' : 'العميل / الطرف' ?> <span class="text-danger">*</span></label>
                <select name="party_acc_id" class="form-control select2" required style="width:100%;">
                  <option value="">— اختر —</option>
                  <?php if ($parties) while ($p = $parties->fetch_assoc()): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= $defParty === (int) $p['id'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($p['aname'] . ' (' . $p['code'] . ')', ENT_QUOTES, 'UTF-8') ?>
                    </option>
                  <?php endwhile; ?>
                </select>
              </div>
              <div class="col-md-6 mb-3">
                <label>خزنة/بنك متوقع للتحصيل</label>
                <select name="fund_acc_id" class="form-control select2" style="width:100%;">
                  <option value="">— اختياري، يتحدد عند التحصيل —</option>
                  <?php if ($funds) while ($f = $funds->fetch_assoc()): ?>
                    <option value="<?= (int) $f['id'] ?>" <?= $defFund === (int) $f['id'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($f['aname'] . ' (' . $f['code'] . ')', ENT_QUOTES, 'UTF-8') ?>
                    </option>
                  <?php endwhile; ?>
                </select>
              </div>
              <div class="col-md-4 mb-3">
                <label>المبلغ <span class="text-danger">*</span></label>
                <input type="number" name="amount" class="form-control" step="0.01" min="0.01" required>
              </div>
              <div class="col-md-4 mb-3">
                <label>تاريخ التحرير <span class="text-danger">*</span></label>
                <input type="date" name="issue_date" class="form-control" value="<?= $today ?>" required>
              </div>
              <div class="col-md-4 mb-3">
                <label>تاريخ الاستحقاق <span class="text-danger">*</span></label>
                <input type="date" name="due_date" class="form-control" value="<?= $today ?>" required>
              </div>
              <div class="col-12 mb-3">
                <label>بيان</label>
                <input type="text" name="info" class="form-control" maxlength="255" placeholder="اختياري">
              </div>
            </div>

            <div class="alert alert-info small">
              تسجيل الشيك <strong>لا يأثر على الأرصدة</strong> إلا عند التحصيل/الصرف.
            </div>

            <div class="d-flex justify-content-between">
              <a href="cheques.php" class="btn btn-secondary">رجوع</a>
              <button type="submit" class="btn btn-primary"><i class="fas fa-save ml-1"></i> حفظ الشيك</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </section>
</div>

<script>
if (window.jQuery && jQuery.fn.select2) {
  jQuery('.select2').select2({ width: '100%', dir: 'rtl' });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

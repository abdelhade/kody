<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/classes/ChequeProcessor.php';

$t = isset($_GET['t']) ? trim((string) $_GET['t']) : 'receive';
$isPay = ($t === 'pay' || $t === '25');
$direction = $isPay ? 'pay' : 'receive';
$title = $isPay ? 'إضافة شيك دفع' : 'إضافة شيك قبض';

$defaults = ChequeProcessor::defaultNotesAccounts($conn);
$defPortfolio = $isPay ? $defaults['pay'] : $defaults['recv'];

$accounts = $conn->query(
    "SELECT id, code, aname, is_fund, cash_only
     FROM acc_head
     WHERE IFNULL(isdeleted,0)=0 AND IFNULL(is_basic,0)=0
     ORDER BY aname ASC"
);
$accRows = [];
if ($accounts) {
    while ($a = $accounts->fetch_assoc()) {
        $accRows[] = $a;
    }
}
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: $title,
      icon: 'fa-money-check',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'الشيكات' => 'cheques.php',
          $title => '',
      ]
  ) ?>

  <section class="content">
    <div class="container-fluid">
      <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-danger"><?= htmlspecialchars((string) $_GET['error'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="k-card">
        <div class="k-card-body">
          <form method="post" action="do/doadd_cheque.php" class="row">
            <input type="hidden" name="direction" value="<?= htmlspecialchars($direction) ?>">

            <div class="col-md-4 mb-3">
              <label class="k-label required"><?= $isPay ? 'المورد / الطرف' : 'العميل / الطرف' ?></label>
              <select name="party_id" class="form-control select2" required>
                <option value="">-- اختر --</option>
                <?php foreach ($accRows as $a):
                    if ((int) $a['is_fund'] === 1) continue;
                    ?>
                  <option value="<?= (int) $a['id'] ?>" data-cash="<?= (int) $a['cash_only'] ?>">
                    <?= htmlspecialchars($a['code'] . ' - ' . $a['aname']) ?>
                    <?= (int) $a['cash_only'] === 1 ? ' (نقدي فقط)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-4 mb-3">
              <label class="k-label required"><?= $isPay ? 'حساب أوراق الدفع' : 'الحافظة / أوراق القبض' ?></label>
              <select name="portfolio_id" class="form-control select2" required>
                <option value="">-- اختر --</option>
                <?php
                $portPrefix = $isPay ? '214' : '127';
                $portOpts = [];
                foreach ($accRows as $a) {
                    $code = (string) ($a['code'] ?? '');
                    if ($code !== $portPrefix && str_starts_with($code, $portPrefix)) {
                        $portOpts[] = $a;
                    }
                }
                if (!$portOpts) {
                    $portOpts = $accRows;
                }
                foreach ($portOpts as $a):
                ?>
                  <option value="<?= (int) $a['id'] ?>" <?= $defPortfolio === (int) $a['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($a['code'] . ' - ' . $a['aname']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <?php if ($isPay): ?>
            <div class="col-md-4 mb-3">
              <label class="k-label required">البنك الدافع</label>
              <select name="bank_acc_id" class="form-control select2" required>
                <option value="">-- اختر --</option>
                <?php foreach ($accRows as $a):
                    if ((int) $a['is_fund'] !== 1) continue;
                    ?>
                  <option value="<?= (int) $a['id'] ?>">
                    <?= htmlspecialchars($a['code'] . ' - ' . $a['aname']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <?php endif; ?>

            <div class="col-md-3 mb-3">
              <label class="k-label required">رقم الشيك</label>
              <input type="text" name="cheque_no" class="form-control" required maxlength="64">
            </div>
            <div class="col-md-3 mb-3">
              <label class="k-label">بنك الشيك</label>
              <input type="text" name="cheque_bank_name" class="form-control" maxlength="150" placeholder="البنك المكتوب على الشيك">
            </div>
            <div class="col-md-2 mb-3">
              <label class="k-label required">المبلغ</label>
              <input type="number" step="0.001" min="0.001" name="amount" class="form-control" required>
            </div>
            <div class="col-md-2 mb-3">
              <label class="k-label required">تاريخ التحرير</label>
              <input type="date" name="issue_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-2 mb-3">
              <label class="k-label required">تاريخ الاستحقاق</label>
              <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>

            <div class="col-md-12 mb-3">
              <label class="k-label">البيان</label>
              <input type="text" name="info" class="form-control" maxlength="200">
            </div>

            <div class="col-12">
              <button type="submit" class="btn btn-primary"><i class="fas fa-save ml-1"></i> حفظ الشيك</button>
              <a href="cheques.php" class="btn btn-secondary">رجوع</a>
            </div>
          </form>
        </div>
      </div>
    </div>
  </section>
</div>

<script>
$(function () {
  if ($.fn.select2) {
    $('.select2').select2({ width: '100%', dir: 'rtl' });
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

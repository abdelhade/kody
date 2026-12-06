<?php
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/sidebar.php';
require_once __DIR__ . '/classes/ChequeProcessor.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$head = ChequeProcessor::getHead($conn, $id);
if (!$head) {
    header('Location: cheques.php?error=' . urlencode('الشيك غير موجود'));
    exit;
}

$events = ChequeProcessor::listEvents($conn, $id);
$isReceive = (int) $head['pro_tybe'] === (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE'];
$status = (string) ($head['cheque_status'] ?? '');
$openish = ($status === ChequeProcessor::STATUS_OPEN);

$canCollectRecv = Can::check('cheques.collect_receive');
$canCollectPay = Can::check('cheques.collect_pay');
$canEndorse = Can::check('cheques.endorse');
$canMove = Can::check('cheques.move_portfolio');
$canDelete = Can::check('cheques.delete');

$accRows = [];
$aq = $conn->query("SELECT id, code, aname, is_fund FROM acc_head WHERE IFNULL(isdeleted,0)=0 AND IFNULL(is_basic,0)=0 ORDER BY aname");
if ($aq) {
    while ($a = $aq->fetch_assoc()) {
        $accRows[] = $a;
    }
}

$partyName = '';
$portfolioName = '';
$st = $conn->prepare('SELECT aname FROM acc_head WHERE id = ?');
$partyId = $isReceive ? (int) $head['acc2'] : (int) $head['acc1'];
$st->bind_param('i', $partyId);
$st->execute();
$partyName = (string) ($st->get_result()->fetch_assoc()['aname'] ?? '');
$st->close();

$portId = $isReceive ? (int) ($head['acc_fund'] ?: $head['acc1']) : (int) $head['acc2'];
$st = $conn->prepare('SELECT aname FROM acc_head WHERE id = ?');
$st->bind_param('i', $portId);
$st->execute();
$portfolioName = (string) ($st->get_result()->fetch_assoc()['aname'] ?? '');
$st->close();
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: ChequeProcessor::typeName((int) $head['pro_tybe']) . ' #' . (int) $head['pro_id'],
      icon: 'fa-money-check',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'الشيكات' => 'cheques.php',
          'تفاصيل' => '',
      ],
      badge: ChequeProcessor::statusLabel($status)
  ) ?>

  <section class="content">
    <div class="container-fluid">
      <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-success">تم الحفظ بنجاح</div>
      <?php endif; ?>
      <?php if (!empty($_GET['error'])): ?>
        <div class="alert alert-danger"><?= htmlspecialchars((string) $_GET['error'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <div class="row">
        <div class="col-lg-7">
          <div class="k-card mb-3">
            <div class="k-card-header"><h3 class="k-card-title mb-0">بيانات الشيك</h3></div>
            <div class="k-card-body">
              <table class="table table-sm mb-0">
                <tr><th width="35%">رقم الشيك</th><td><?= htmlspecialchars((string) $head['pro_serial']) ?></td></tr>
                <tr><th>بنك الشيك</th><td><?= htmlspecialchars((string) ($head['cheque_bank_name'] ?? '')) ?></td></tr>
                <tr><th>المبلغ</th><td><?= number_format((float) $head['pro_value'], 3) ?></td></tr>
                <tr><th>تاريخ التحرير</th><td><?= htmlspecialchars((string) $head['pro_date']) ?></td></tr>
                <tr><th>الاستحقاق</th><td><?= htmlspecialchars((string) $head['accural_date']) ?></td></tr>
                <tr><th>الطرف</th><td><?= htmlspecialchars($partyName) ?></td></tr>
                <tr><th>الحافظة / أوراق</th><td><?= htmlspecialchars($portfolioName) ?></td></tr>
                <tr><th>البيان</th><td><?= htmlspecialchars((string) ($head['info'] ?? '')) ?></td></tr>
                <tr><th>الحالة</th><td><?= htmlspecialchars(ChequeProcessor::statusLabel($status)) ?></td></tr>
              </table>
            </div>
          </div>

          <div class="k-card">
            <div class="k-card-header"><h3 class="k-card-title mb-0">سجل العمليات</h3></div>
            <div class="k-card-body p-0">
              <table class="table table-sm mb-0">
                <thead><tr><th>#</th><th>النوع</th><th>التاريخ</th><th>مدين</th><th>دائن</th><th>بيان</th></tr></thead>
                <tbody>
                  <?php if ($events): foreach ($events as $ev): ?>
                    <tr>
                      <td><?= (int) $ev['pro_id'] ?></td>
                      <td><?= htmlspecialchars(ChequeProcessor::typeName((int) $ev['pro_tybe'])) ?></td>
                      <td><?= htmlspecialchars((string) $ev['pro_date']) ?></td>
                      <td><?= htmlspecialchars((string) ($ev['acc1_name'] ?? '')) ?></td>
                      <td><?= htmlspecialchars((string) ($ev['acc2_name'] ?? '')) ?></td>
                      <td><?= htmlspecialchars((string) ($ev['info'] ?? '')) ?></td>
                    </tr>
                  <?php endforeach; else: ?>
                    <tr><td colspan="6" class="text-center text-muted">لا توجد عمليات تابعة بعد</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="col-lg-5">
          <div class="k-card mb-3">
            <div class="k-card-header"><h3 class="k-card-title mb-0">العمليات</h3></div>
            <div class="k-card-body">
              <?php if ($openish && $isReceive && $canCollectRecv): ?>
                <button type="button" class="btn btn-success btn-block mb-2" data-toggle="modal" data-target="#modalCollectReceive">
                  <i class="fas fa-university ml-1"></i> تحصيل شيك قبض
                </button>
              <?php endif; ?>

              <?php if ($openish && !$isReceive && $canCollectPay): ?>
                <button type="button" class="btn btn-danger btn-block mb-2" data-toggle="modal" data-target="#modalCollectPay">
                  <i class="fas fa-money-bill-wave ml-1"></i> تحصيل شيك دفع
                </button>
              <?php endif; ?>

              <?php if ($openish && $isReceive && $canEndorse): ?>
                <button type="button" class="btn btn-warning btn-block mb-2" data-toggle="modal" data-target="#modalEndorse">
                  <i class="fas fa-exchange-alt ml-1"></i> تظهير شيك
                </button>
              <?php endif; ?>

              <?php if ($openish && $canMove): ?>
                <button type="button" class="btn btn-info btn-block mb-2" data-toggle="modal" data-target="#modalMovePortfolio">
                  <i class="fas fa-folder-open ml-1"></i> تغيير حافظة
                </button>
              <?php endif; ?>

              <?php if ($openish && $canDelete && empty($events)): ?>
              <form method="post" action="do/docheque_event.php" onsubmit="return confirm('تأكيد إلغاء وحذف الشيك؟');" class="mb-2">
                <input type="hidden" name="head_id" value="<?= $id ?>">
                <input type="hidden" name="event" value="cancel">
                <button class="btn btn-outline-danger btn-block">إلغاء الشيك</button>
              </form>
              <?php endif; ?>

              <a href="cheques.php" class="btn btn-secondary btn-block">رجوع للقائمة</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</div>

<?php if ($openish && $isReceive && $canCollectRecv): ?>
<div class="modal fade" id="modalCollectReceive" tabindex="-1" role="dialog" aria-labelledby="modalCollectReceiveLabel" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form method="post" action="do/docheque_event.php">
        <input type="hidden" name="head_id" value="<?= $id ?>">
        <input type="hidden" name="event" value="collect_receive">
        <div class="modal-header">
          <h5 class="modal-title" id="modalCollectReceiveLabel">تحصيل شيك قبض</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label>البنك</label>
            <select name="bank_acc_id" class="form-control select2-modal" required style="width:100%">
              <option value="">-- اختر --</option>
              <?php foreach ($accRows as $a): if ((int)$a['is_fund'] !== 1) continue; ?>
                <option value="<?= (int) $a['id'] ?>"><?= htmlspecialchars($a['code'].' - '.$a['aname']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group mb-0">
            <label>التاريخ</label>
            <input type="date" name="event_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
          <button type="submit" class="btn btn-success">تنفيذ التحصيل</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($openish && !$isReceive && $canCollectPay): ?>
<div class="modal fade" id="modalCollectPay" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form method="post" action="do/docheque_event.php">
        <input type="hidden" name="head_id" value="<?= $id ?>">
        <input type="hidden" name="event" value="collect_pay">
        <div class="modal-header">
          <h5 class="modal-title">تحصيل شيك دفع</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label>البنك (اختياري إن كان محفوظًا)</label>
            <select name="bank_acc_id" class="form-control select2-modal" style="width:100%">
              <option value="">-- الافتراضي من الشيك --</option>
              <?php foreach ($accRows as $a): if ((int)$a['is_fund'] !== 1) continue; ?>
                <option value="<?= (int) $a['id'] ?>" <?= (int)$head['acc_fund'] === (int)$a['id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($a['code'].' - '.$a['aname']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group mb-0">
            <label>التاريخ</label>
            <input type="date" name="event_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
          <button type="submit" class="btn btn-danger">تنفيذ الصرف / التحصيل</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($openish && $isReceive && $canEndorse): ?>
<div class="modal fade" id="modalEndorse" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form method="post" action="do/docheque_event.php">
        <input type="hidden" name="head_id" value="<?= $id ?>">
        <input type="hidden" name="event" value="endorse">
        <div class="modal-header">
          <h5 class="modal-title">تظهير شيك</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label>المُظهَّر إليه</label>
            <select name="new_party_id" class="form-control select2-modal" required style="width:100%">
              <option value="">-- اختر --</option>
              <?php foreach ($accRows as $a): if ((int)$a['is_fund'] === 1) continue; ?>
                <option value="<?= (int) $a['id'] ?>"><?= htmlspecialchars($a['code'].' - '.$a['aname']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label>التاريخ</label>
            <input type="date" name="event_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="form-group mb-0">
            <label>ملاحظة</label>
            <input type="text" name="info" class="form-control">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
          <button type="submit" class="btn btn-warning">تظهير</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($openish && $canMove):
  $movePrefix = $isReceive ? '127' : '214';
  $moveOpts = array_filter($accRows, static function ($a) use ($movePrefix) {
      $code = (string) ($a['code'] ?? '');
      return $code !== $movePrefix && str_starts_with($code, $movePrefix);
  });
  if (!$moveOpts) {
      $moveOpts = $accRows;
  }
?>
<div class="modal fade" id="modalMovePortfolio" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form method="post" action="do/docheque_event.php">
        <input type="hidden" name="head_id" value="<?= $id ?>">
        <input type="hidden" name="event" value="move_portfolio">
        <div class="modal-header">
          <h5 class="modal-title">تغيير حافظة</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label>الحافظة الجديدة</label>
            <select name="new_portfolio_id" class="form-control select2-modal" required style="width:100%">
              <option value="">-- اختر --</option>
              <?php foreach ($moveOpts as $a): ?>
                <option value="<?= (int) $a['id'] ?>" <?= $portId === (int)$a['id'] ? 'disabled' : '' ?>>
                  <?= htmlspecialchars($a['code'].' - '.$a['aname']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group mb-0">
            <label>التاريخ</label>
            <input type="date" name="event_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">إلغاء</button>
          <button type="submit" class="btn btn-info">نقل الحافظة</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
$(function () {
  function initModalSelect2(modal) {
    if (!$.fn.select2) return;
    $(modal).find('.select2-modal').each(function () {
      var $el = $(this);
      if ($el.hasClass('select2-hidden-accessible')) {
        $el.select2('destroy');
      }
      $el.select2({
        width: '100%',
        dir: 'rtl',
        dropdownParent: $(modal)
      });
    });
  }

  $('.modal').on('shown.bs.modal', function () {
    initModalSelect2(this);
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

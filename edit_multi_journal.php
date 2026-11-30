<?php
include 'includes/header.php';
include 'includes/navbar.php';
include 'includes/sidebar.php';
require_once __DIR__ . '/classes/InvoiceProcessor.php';

$headId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$headId = $headId === false || $headId === null ? 0 : (int) $headId;
$typeId = InvoiceProcessor::ACCOUNTING_TYPES['MULTI_JOURNAL'];

$journal = null;
$lines = [];
$accounts = [];
if ($headId > 0) {
    $headStmt = $conn->prepare(
        'SELECT id, journal_id, jdate, details
         FROM journal_heads
         WHERE id = ? AND pro_tybe = ? AND isdeleted = 0
         LIMIT 1'
    );
    $headStmt->bind_param('ii', $headId, $typeId);
    $headStmt->execute();
    $journal = $headStmt->get_result()->fetch_assoc();
    $headStmt->close();

    if ($journal) {
        $lineStmt = $conn->prepare(
            'SELECT id, account_id, debit, credit, info
             FROM journal_entries
             WHERE journal_id = ? AND isdeleted = 0
             ORDER BY id'
        );
        $lineStmt->bind_param('i', $headId);
        $lineStmt->execute();
        $lineResult = $lineStmt->get_result();
        while ($line = $lineResult->fetch_assoc()) {
            $lines[] = $line;
        }
        $lineStmt->close();
    }
}

$accountResult = $conn->query('SELECT id, code, aname FROM acc_head WHERE isdeleted = 0 AND is_basic = 0 ORDER BY code');
while ($account = $accountResult->fetch_assoc()) {
    $accounts[] = $account;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$breadcrumbs = ['الرئيسية' => 'dashboard.php'];
if (Can::canVisit('multi_journals.php')) {
    $breadcrumbs['كل القيود المتعددة'] = 'multi_journals.php';
}
$breadcrumbs['تعديل قيد'] = '';

$errorCode = isset($_GET['error']) && is_string($_GET['error']) ? $_GET['error'] : '';
$errorText = '';
if ($errorCode === 'csrf') {
    $errorText = 'انتهت صلاحية الطلب. أعد المحاولة.';
} elseif ($errorCode === 'invalid') {
    $errorText = 'راجع التاريخ والبيان والحسابات، وتأكد أن القيد متوازن.';
} elseif ($errorCode === 'missing') {
    $errorText = 'القيد غير موجود أو تم حذفه بالفعل.';
} elseif ($errorCode === 'failed') {
    $errorText = 'تعذر حفظ القيد. لم يُحفظ أي تغيير.';
}

$accountOptions = '<option value="">اختر حساباً</option>';
foreach ($accounts as $account) {
    $label = (string) $account['code'] . ' — ' . (string) $account['aname'];
    $accountOptions .= '<option value="' . (int) $account['id'] . '">'
        . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
        . '</option>';
}
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: 'تعديل قيد متعدد',
      icon: 'fa-edit',
      breadcrumbs: $breadcrumbs
  ) ?>

  <?php if (!$journal) { ?>
    <div class="alert alert-warning">القيد غير موجود أو تم حذفه بالفعل.</div>
  <?php } else { ?>
    <?php if ($errorText !== '') { ?>
      <div class="alert alert-danger"><?= htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8') ?></div>
    <?php } ?>

    <form method="post" action="do/doedit_multijournal.php" id="editMultiJournalForm">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="head_id" value="<?= (int) $journal['id'] ?>">
      <div class="k-card">
        <div class="k-card-body">
          <div class="form-row">
            <div class="form-group col-md-3">
              <label for="jdate">التاريخ</label>
              <input class="form-control" type="date" id="jdate" name="jdate" value="<?= htmlspecialchars(substr((string) $journal['jdate'], 0, 10), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div class="form-group col-md-9">
              <label for="details">البيان</label>
              <input class="form-control" type="text" id="details" name="details" maxlength="250" value="<?= htmlspecialchars((string) $journal['details'], ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-bordered table-striped">
              <thead>
                <tr>
                  <th>الحساب</th>
                  <th>مدين</th>
                  <th>دائن</th>
                  <th>بيان الطرف</th>
                  <th></th>
                </tr>
              </thead>
              <tbody id="journalLines">
                <?php foreach ($lines as $line) { ?>
                  <tr>
                    <td>
                      <input type="hidden" name="line_id[]" value="<?= (int) $line['id'] ?>">
                      <select class="form-control" name="account_id[]" required>
                        <option value="">اختر حساباً</option>
                        <?php foreach ($accounts as $account) { ?>
                          <option value="<?= (int) $account['id'] ?>" <?= (int) $account['id'] === (int) $line['account_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $account['code'] . ' — ' . (string) $account['aname'], ENT_QUOTES, 'UTF-8') ?>
                          </option>
                        <?php } ?>
                      </select>
                    </td>
                    <td><input class="form-control journal-amount" type="number" name="debit[]" min="0" step="0.01" value="<?= number_format((float) $line['debit'], 2, '.', '') ?>"></td>
                    <td><input class="form-control journal-amount" type="number" name="credit[]" min="0" step="0.01" value="<?= number_format((float) $line['credit'], 2, '.', '') ?>"></td>
                    <td><input class="form-control" type="text" name="info[]" maxlength="150" value="<?= htmlspecialchars((string) ($line['info'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger remove-line" aria-label="حذف السطر"><i class="fas fa-times"></i></button></td>
                  </tr>
                <?php } ?>
              </tbody>
            </table>
          </div>

          <template id="journalLineTemplate">
            <tr>
              <td>
                <input type="hidden" name="line_id[]" value="0">
                <select class="form-control" name="account_id[]" required><?= $accountOptions ?></select>
              </td>
              <td><input class="form-control journal-amount" type="number" name="debit[]" min="0" step="0.01"></td>
              <td><input class="form-control journal-amount" type="number" name="credit[]" min="0" step="0.01"></td>
              <td><input class="form-control" type="text" name="info[]" maxlength="150"></td>
              <td><button type="button" class="btn btn-sm btn-outline-danger remove-line" aria-label="حذف السطر"><i class="fas fa-times"></i></button></td>
            </tr>
          </template>
          <button type="button" class="btn btn-outline-primary btn-sm mb-3" id="addJournalLine">
            <i class="fas fa-plus"></i> إضافة سطر
          </button>

          <div class="row mb-3">
            <div class="col-md-4"><strong>إجمالي المدين:</strong> <span id="debitTotal">0.00</span></div>
            <div class="col-md-4"><strong>إجمالي الدائن:</strong> <span id="creditTotal">0.00</span></div>
            <div class="col-md-4"><strong>الفرق:</strong> <span id="journalDifference">0.00</span></div>
          </div>
          <button type="submit" class="btn btn-primary" id="saveJournal" disabled><i class="fas fa-check"></i> حفظ التعديل</button>
          <?php if (Can::canVisit('multi_journals.php')) { ?>
            <a class="btn btn-secondary" href="multi_journals.php">إلغاء</a>
          <?php } ?>
        </div>
      </div>
    </form>

    <?php
    $extra_footer_scripts = <<<'JS'
<script>
$(function () {
  var $lines = $('#journalLines');
  var $save = $('#saveJournal');

  function recalculate() {
    var debit = 0;
    var credit = 0;
    var valid = true;
    $lines.children('tr').each(function () {
      var $row = $(this);
      var account = $row.find('[name="account_id[]"]').val();
      var d = parseFloat($row.find('[name="debit[]"]').val()) || 0;
      var c = parseFloat($row.find('[name="credit[]"]').val()) || 0;
      if (!account || d < 0 || c < 0 || (d > 0 && c > 0) || (d <= 0 && c <= 0)) {
        valid = false;
      }
      debit += Math.round(d * 100);
      credit += Math.round(c * 100);
    });
    var diff = debit - credit;
    $('#debitTotal').text((debit / 100).toFixed(2));
    $('#creditTotal').text((credit / 100).toFixed(2));
    $('#journalDifference').text((Math.abs(diff) / 100).toFixed(2));
    $save.prop('disabled', !valid || $lines.children('tr').length < 2 || diff !== 0 || debit <= 0 || !$.trim($('#details').val()));
  }

  $('#addJournalLine').on('click', function () {
    $lines.append(document.getElementById('journalLineTemplate').content.cloneNode(true));
    recalculate();
  });
  $lines.on('click', '.remove-line', function () {
    $(this).closest('tr').remove();
    recalculate();
  });
  $lines.on('input change', 'input, select', recalculate);
  $('#details, #jdate').on('input change', recalculate);
  recalculate();
});
</script>
JS;
    ?>
  <?php } ?>
</div>
<?php include 'includes/footer.php'; ?>

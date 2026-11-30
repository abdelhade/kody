<?php
include 'includes/header.php';
include 'includes/navbar.php';
include 'includes/sidebar.php';
require_once __DIR__ . '/classes/InvoiceProcessor.php';

function kody_multi_journal_bind(mysqli_stmt $stmt, string $types, array $values): void
{
    if ($types === '') {
        return;
    }

    $arguments = [$types];
    foreach (array_keys($values) as $key) {
        $arguments[] = &$values[$key];
    }
    if (!call_user_func_array([$stmt, 'bind_param'], $arguments)) {
        throw new RuntimeException('تعذر تجهيز استعلام القيود المتعددة');
    }
}

$typeId = InvoiceProcessor::ACCOUNTING_TYPES['MULTI_JOURNAL'];
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$fromValue = $_GET['from'] ?? '';
$from = is_string($fromValue) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromValue)
    ? $fromValue
    : '';
$toValue = $_GET['to'] ?? '';
$to = is_string($toValue) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toValue)
    ? $toValue
    : '';
$searchValue = $_GET['search'] ?? '';
$search = is_string($searchValue) ? trim($searchValue) : '';
$pageValue = $_GET['page'] ?? 1;
$page = max(1, is_scalar($pageValue) ? (int) $pageValue : 1);
$perPage = 30;

$where = ['jh.isdeleted = 0', 'jh.pro_tybe = ?'];
$filterTypes = 'i';
$filterValues = [$typeId];
if ($from !== '') {
    $where[] = 'jh.jdate >= ?';
    $filterTypes .= 's';
    $filterValues[] = $from;
}
if ($to !== '') {
    $where[] = 'jh.jdate <= ?';
    $filterTypes .= 's';
    $filterValues[] = $to;
}
if ($search !== '') {
    $where[] = '(CAST(jh.journal_id AS CHAR) LIKE ? OR jh.details LIKE ? OR CAST(jh.id AS CHAR) LIKE ?)';
    $searchLike = '%' . $search . '%';
    $filterTypes .= 'sss';
    $filterValues[] = $searchLike;
    $filterValues[] = $searchLike;
    $filterValues[] = $searchLike;
}
$whereSql = implode(' AND ', $where);

$countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM journal_heads jh WHERE ' . $whereSql);
kody_multi_journal_bind($countStmt, $filterTypes, $filterValues);
$countStmt->execute();
$totalRows = (int) ($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
$countStmt->close();

$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$journalStmt = $conn->prepare(
    'SELECT jh.id, jh.journal_id, jh.jdate, jh.details, jh.total, COALESCE(u.uname, \'\') AS uname
     FROM journal_heads jh
     LEFT JOIN users u ON u.id = jh.`user`
     WHERE ' . $whereSql . '
     ORDER BY jh.jdate DESC, jh.id DESC
     LIMIT ? OFFSET ?'
);
$journalTypes = $filterTypes . 'ii';
$journalValues = array_merge($filterValues, [$perPage, $offset]);
kody_multi_journal_bind($journalStmt, $journalTypes, $journalValues);
$journalStmt->execute();
$journals = [];
$journalResult = $journalStmt->get_result();
while ($row = $journalResult->fetch_assoc()) {
    $journals[] = $row;
}
$journalStmt->close();

$linesByJournal = [];
if ($journals) {
    $journalIds = array_map(static function ($journal) {
        return (int) $journal['id'];
    }, $journals);
    $placeholders = implode(',', array_fill(0, count($journalIds), '?'));
    $lineStmt = $conn->prepare(
        'SELECT je.journal_id, je.debit, je.credit, ah.code, ah.aname
         FROM journal_entries je
         LEFT JOIN acc_head ah ON ah.id = je.account_id
         WHERE je.isdeleted = 0 AND je.journal_id IN (' . $placeholders . ')
         ORDER BY je.journal_id, je.id'
    );
    kody_multi_journal_bind($lineStmt, str_repeat('i', count($journalIds)), $journalIds);
    $lineStmt->execute();
    $lineResult = $lineStmt->get_result();
    while ($line = $lineResult->fetch_assoc()) {
        $linesByJournal[(int) $line['journal_id']][] = $line;
    }
    $lineStmt->close();
}

$headerActions = [];
if (Can::canVisit('addmulti_journal.php')) {
    $headerActions[] = [
        'label' => 'إنشاء قيد متعدد',
        'url' => 'addmulti_journal.php',
        'class' => 'k-btn-primary',
        'icon' => 'fa-plus',
    ];
}
$paginationQuery = http_build_query(array_filter([
    'from' => $from,
    'to' => $to,
    'search' => $search,
], static function ($value) {
    return $value !== '';
}));
?>

<div class="content-wrapper k-page-wrapper">
  <?= kody_page_header(
      title: 'كل القيود المتعددة',
      icon: 'fa-list-ol',
      breadcrumbs: [
          'الرئيسية' => 'dashboard.php',
          'الحسابات العامة' => '',
          'كل القيود المتعددة' => '',
      ],
      actions: $headerActions,
      badge: $totalRows
  ) ?>

  <?php if (isset($_GET['saved'])) { ?>
    <div class="alert alert-success">تم تعديل القيد وإعادة حساب أرصدة الحسابات.</div>
  <?php } elseif (isset($_GET['deleted'])) { ?>
    <div class="alert alert-success">تم حذف القيد وإعادة حساب أرصدة الحسابات.</div>
  <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'missing') { ?>
    <div class="alert alert-warning">القيد غير موجود أو تم حذفه بالفعل.</div>
  <?php } elseif (isset($_GET['error']) && $_GET['error'] === 'csrf') { ?>
    <div class="alert alert-warning">انتهت صلاحية الطلب. أعد تحميل الصفحة وحاول مرة أخرى.</div>
  <?php } ?>

  <div class="k-card">
    <div class="k-card-body">
      <form method="get" class="row align-items-end mb-3">
        <div class="col-md-3 mb-2">
          <label class="k-label" for="from">من تاريخ</label>
          <input class="k-input" type="date" id="from" name="from" value="<?= htmlspecialchars($from, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="col-md-3 mb-2">
          <label class="k-label" for="to">إلى تاريخ</label>
          <input class="k-input" type="date" id="to" name="to" value="<?= htmlspecialchars($to, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="col-md-4 mb-2">
          <label class="k-label" for="search">بحث</label>
          <input class="k-input" type="search" id="search" name="search" placeholder="رقم القيد أو البيان" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="col-md-2 d-flex mb-2">
          <button type="submit" class="k-btn k-btn-primary ml-2"><i class="fas fa-search"></i> عرض</button>
          <a href="multi_journals.php" class="k-btn k-btn-secondary">مسح</a>
        </div>
      </form>

      <div class="table-responsive">
        <table class="table table-bordered table-striped table-hover">
          <thead>
            <tr>
              <th>#</th>
              <th>التاريخ</th>
              <th>رقم القيد</th>
              <th>البيان</th>
              <th>التفاصيل</th>
              <th>إجمالي المدين</th>
              <th>إجمالي الدائن</th>
              <th>المستخدم</th>
              <th>إجراءات</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$journals) { ?>
              <tr><td colspan="9" class="text-center text-muted">لا توجد قيود متعددة مطابقة للبحث</td></tr>
            <?php } ?>
            <?php foreach ($journals as $index => $journal) {
                $lines = $linesByJournal[(int) $journal['id']] ?? [];
                $journalHeadId = (int) $journal['id'];
                $debitTotal = 0.0;
                $creditTotal = 0.0;
                foreach ($lines as $line) {
                    $debitTotal += (float) $line['debit'];
                    $creditTotal += (float) $line['credit'];
                }
                ?>
              <tr>
                <td><?= $offset + $index + 1 ?></td>
                <td><?= htmlspecialchars((string) $journal['jdate'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $journal['journal_id'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $journal['details'], ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                  <?php if (!$lines) { ?>
                    <span class="text-muted">لا توجد بنود</span>
                  <?php } else { ?>
                    <details>
                      <summary>عرض التفاصيل (<?= count($lines) ?>)</summary>
                      <?php foreach ($lines as $line) {
                          $accountName = trim((string) ($line['code'] ?? '') . ' — ' . (string) ($line['aname'] ?? ''));
                          if ($accountName === '—') {
                              $accountName = 'حساب غير موجود';
                          }
                          $isDebit = (float) $line['debit'] > 0;
                          $amountText = $isDebit
                              ? 'مدين ' . number_format((float) $line['debit'], 2)
                              : 'دائن ' . number_format((float) $line['credit'], 2);
                          ?>
                        <div><?= htmlspecialchars($accountName . ' — ' . $amountText, ENT_QUOTES, 'UTF-8') ?></div>
                      <?php } ?>
                    </details>
                  <?php } ?>
                </td>
                <td><?= number_format($debitTotal, 2) ?></td>
                <td><?= number_format($creditTotal, 2) ?></td>
                <td><?= htmlspecialchars((string) $journal['uname'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-nowrap">
                  <?php if (Can::canVisit('edit_multi_journal.php?id=' . $journalHeadId)) { ?>
                    <a class="btn btn-sm btn-primary" href="edit_multi_journal.php?id=<?= $journalHeadId ?>">
                      <i class="fas fa-edit"></i> تعديل
                    </a>
                  <?php } ?>
                  <?php if (Can::canVisit('do/dodel_multijournal.php')) { ?>
                    <form method="post" action="do/dodel_multijournal.php" class="d-inline" onsubmit="return confirm('حذف القيد رقم <?= htmlspecialchars((string) $journal['journal_id'], ENT_QUOTES, 'UTF-8') ?>؟');">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="head_id" value="<?= $journalHeadId ?>">
                      <button type="submit" class="btn btn-sm btn-danger">
                        <i class="fas fa-trash"></i> حذف
                      </button>
                    </form>
                  <?php } ?>
                  <?php if (!Can::canVisit('edit_multi_journal.php?id=' . $journalHeadId) && !Can::canVisit('do/dodel_multijournal.php')) { ?>
                    <span class="text-muted">—</span>
                  <?php } ?>
                </td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalPages > 1) { ?>
        <?php
        $paginationPrefix = $paginationQuery === '' ? '' : $paginationQuery . '&';
        $previousPage = $page - 1;
        $nextPage = $page + 1;
        ?>
        <nav class="d-flex justify-content-between align-items-center" aria-label="صفحات القيود المتعددة">
          <span class="text-muted">صفحة <?= $page ?> من <?= $totalPages ?></span>
          <div class="d-flex">
            <?php if ($page > 1) { ?>
              <a class="k-btn k-btn-secondary ml-2" href="?<?= htmlspecialchars($paginationPrefix . 'page=' . $previousPage, ENT_QUOTES, 'UTF-8') ?>">السابق</a>
            <?php } ?>
            <?php if ($page < $totalPages) { ?>
              <a class="k-btn k-btn-secondary" href="?<?= htmlspecialchars($paginationPrefix . 'page=' . $nextPage, ENT_QUOTES, 'UTF-8') ?>">التالي</a>
            <?php } ?>
          </div>
        </nav>
      <?php } ?>
    </div>
  </div>
</div>
<?php include 'includes/footer.php'; ?>

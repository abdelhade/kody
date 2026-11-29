<?php
include('includes/header.php');
include('includes/navbar.php');
include('includes/sidebar.php');

Can::authorize('manufacturing.view');

$batch = trim((string) ($_GET['batch'] ?? ''));
if (mb_strlen($batch) > 50) {
    $batch = mb_substr($batch, 0, 50);
}

$sql = 'SELECT b.batch_no, b.qty, b.pro_date, b.order_id, i.iname, s.aname AS store_name
        FROM item_batches b
        JOIN ot_head o ON o.id = b.order_id AND o.isdeleted = 0
        JOIN myitems i ON i.id = b.item_id
        LEFT JOIN acc_head s ON s.id = b.store_id
        WHERE b.isdeleted = 0';
if ($batch !== '') {
    $sql .= ' AND b.batch_no = ?';
}
$sql .= ' ORDER BY b.id DESC LIMIT 300';

$rows = [];
$tableReady = true;
if ($batch !== '') {
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        $tableReady = false;
    } else {
        $stmt->bind_param('s', $batch);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();
    }
} else {
    $res = $conn->query($sql);
    if (!$res) {
        $tableReady = false;
    } else {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
    }
}
?>
<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <h1 class="m-0">تتبع التشغيلات</h1>
        </div>
    </section>
    <section class="content">
        <div class="container-fluid">
            <?php if (!$tableReady) { ?>
                <div class="alert alert-warning">شغّل تحديث قاعدة البيانات من الإعدادات.</div>
            <?php } ?>
            <form method="get" class="form-inline mb-3">
                <label class="ml-2" for="batch">رقم التشغيلة</label>
                <input type="text" name="batch" id="batch" class="form-control ml-2" value="<?= htmlspecialchars($batch, ENT_QUOTES, 'UTF-8') ?>" placeholder="رقم الشيفت">
                <button type="submit" class="btn btn-primary ml-2">بحث</button>
            </form>
            <div class="card">
                <div class="card-body p-0">
                    <table class="table table-sm table-striped mb-0">
                        <thead>
                            <tr>
                                <th>رقم التشغيلة</th>
                                <th>المنتج</th>
                                <th>الكمية</th>
                                <th>التاريخ</th>
                                <th>المخزن</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($rows === []) { ?>
                            <tr><td colspan="6" class="text-center text-muted">مفيش تشغيلات.</td></tr>
                        <?php } ?>
                        <?php foreach ($rows as $row) { ?>
                            <tr>
                                <td><?= htmlspecialchars((string) $row['batch_no'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) $row['iname'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(rtrim(rtrim(number_format((float) $row['qty'], 4, '.', ''), '0'), '.'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) $row['pro_date'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string) ($row['store_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php if (Can::check('manufacturing.edit')) { ?>
                                        <a href="manufacturing.php?e=<?= (int) $row['order_id'] ?>">الأمر</a>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</div>
<?php include('includes/footer.php'); ?>

<?php
include('includes/header.php');
require_once __DIR__ . '/classes/UserDefaults.php';
include('includes/navbar.php');
include('includes/sidebar.php');

// جلب مستند الأرصدة الافتتاحية للمخازن إن وجد
$openingHead = null;
$stmtHead = $conn->prepare(
    "SELECT id, pro_date, store_id, acc2, pro_value
     FROM ot_head
     WHERE pro_tybe = 14 AND isdeleted = 0 AND info IN ('رصيد افتتاحي مخازن', 'أرصدة افتتاحية مخازن (قفل مدة)')
     ORDER BY id ASC LIMIT 1"
);
if ($stmtHead) {
    $stmtHead->execute();
    $openingHead = $stmtHead->get_result()->fetch_assoc() ?: null;
    $stmtHead->close();
}
$openingOpId = $openingHead ? (int) $openingHead['id'] : 0;

// القيد المحاسبي المرتبط
$openingJournalId = 0;
if ($openingOpId > 0) {
    $stmtJh = $conn->prepare('SELECT id, journal_id FROM journal_heads WHERE isdeleted = 0 AND (op_id = ? OR op2 = ?) LIMIT 1');
    if ($stmtJh) {
        $stmtJh->bind_param('ii', $openingOpId, $openingOpId);
        $stmtJh->execute();
        $jh = $stmtJh->get_result()->fetch_assoc();
        $openingJournalId = $jh ? (int) ($jh['journal_id'] ?: $jh['id']) : 0;
        $stmtJh->close();
    }
}

// تاريخ الرصيد الافتتاحي الافتراضي (يوم قبل أول حركة)
$defaultOpeningDate = date('Y-m-d');
if (!empty($openingHead['pro_date'])) {
    $defaultOpeningDate = (string) $openingHead['pro_date'];
} else {
    $dr = $conn->query(
        "SELECT MIN(pro_date) AS first_date FROM ot_head
         WHERE isdeleted = 0 AND pro_date IS NOT NULL AND pro_date > '0000-00-00' AND pro_tybe != 14"
    );
    if ($dr && ($dRow = $dr->fetch_assoc()) && !empty($dRow['first_date'])) {
        $defaultOpeningDate = date('Y-m-d', strtotime($dRow['first_date'] . ' -1 day'));
    }
}

// المخازن
$stores = [];
$resStores = $conn->query('SELECT id, aname FROM acc_head WHERE is_stock = 1 AND isdeleted = 0 ORDER BY id ASC');
if ($resStores) {
    $stores = $resStores->fetch_all(MYSQLI_ASSOC);
}
$selectedStoreId = !empty($openingHead['store_id'])
    ? (int) $openingHead['store_id']
    : (int) (UserDefaults::get($conn, 'store') ?: ($stores[0]['id'] ?? 0));

// الحسابات المقابلة (حقوق الملكية / الأرصدة الافتتاحية أولاً)
$equityAccounts = [];
$otherAccounts = [];
$defaultContraId = 0;
$resAcc = $conn->query('SELECT id, code, aname FROM acc_head WHERE is_basic = 0 AND isdeleted = 0 ORDER BY code ASC, id ASC');
if ($resAcc) {
    while ($a = $resAcc->fetch_assoc()) {
        $code = (string) ($a['code'] ?? '');
        $name = (string) ($a['aname'] ?? '');
        if ($code === '2211' && $defaultContraId === 0) {
            $defaultContraId = (int) $a['id'];
        }
        if (str_starts_with($code, '22') || mb_strpos($name, 'افتتاح') !== false || mb_strpos($name, 'رأس') !== false) {
            $equityAccounts[] = $a;
        } else {
            $otherAccounts[] = $a;
        }
    }
}
$selectedContraId = !empty($openingHead['acc2']) ? (int) $openingHead['acc2'] : $defaultContraId;

// الأرصدة الافتتاحية المسجلة حالياً في fat_details
$openingMap = [];
if ($openingOpId > 0) {
    $stmtOpenDet = $conn->prepare(
        'SELECT item_id, SUM(qty_in - qty_out) AS open_qty, MAX(price) AS open_price
         FROM fat_details
         WHERE (fatid = ? OR pro_id = ?) AND isdeleted = 0
         GROUP BY item_id'
    );
    if ($stmtOpenDet) {
        $stmtOpenDet->bind_param('ii', $openingOpId, $openingOpId);
        $stmtOpenDet->execute();
        $rOpen = $stmtOpenDet->get_result();
        while ($or = $rOpen->fetch_assoc()) {
            $openingMap[(int) $or['item_id']] = [
                'qty' => (float) $or['open_qty'],
                'price' => (float) $or['open_price'],
            ];
        }
        $stmtOpenDet->close();
    }
}

// صافي الحركات غير الافتتاحية لكل صنف (لاكتشاف أي رصيد افتتاحي يدوي قديم قبل تشغيل التحديث 060)
$otherLedgerQty = [];
$resMoves = $conn->query(
    "SELECT d.item_id,
            COALESCE(SUM(CASE WHEN COALESCE(d.isdeleted, 0) = 0 AND COALESCE(o.isdeleted, 0) = 0
                              THEN COALESCE(d.qty_in, 0) - COALESCE(d.qty_out, 0)
                              ELSE 0 END), 0) AS net_qty
     FROM fat_details d
     LEFT JOIN ot_head o ON o.id = COALESCE(NULLIF(d.pro_id, 0), d.fatid)
     WHERE COALESCE(d.fatid, 0) != $openingOpId
     GROUP BY d.item_id"
);
if ($resMoves) {
    while ($mr = $resMoves->fetch_assoc()) {
        $otherLedgerQty[(int) $mr['item_id']] = (float) $mr['net_qty'];
    }
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="k-card">
                <div class="k-card-header flex-wrap" style="gap: 0.75rem;">
                    <div>
                        <h3 class="k-card-title">
                            <i class="fas fa-boxes text-primary"></i>
                            ضبط الأرصدة الافتتاحية للمخازن
                        </h3>
                        <small class="text-muted">
                            يتم تسجيل الأرصدة الافتتاحية في حركة الأصناف + قيد محاسبي متوازن (مدين: المخزن / دائن: الحساب المقابل) + إعادة حساب متوسط التكلفة.
                        </small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                        <?php if ($openingOpId > 0): ?>
                            <span class="k-badge k-badge-info">
                                مستند افتتاحي #<?= $openingOpId ?>
                                <?php if ($openingJournalId > 0): ?> | قيد #<?= $openingJournalId ?><?php endif; ?>
                            </span>
                        <?php endif; ?>
                        <button type="button" class="btn btn-danger btn-sm" id="btnReset">
                            <i class="fas fa-eraser ml-1"></i> تصفير الرصيد الافتتاحي
                        </button>
                        <button type="button" class="btn btn-warning btn-sm" id="btnEdit">
                            <i class="fas fa-edit ml-1"></i> تعديل بضاعة أول المدة
                        </button>
                        <button type="button" class="btn btn-success btn-sm" id="btnSave" style="display:none;">
                            <i class="fas fa-save ml-1"></i> حفظ وتسجيل القيد
                        </button>
                    </div>
                </div>

                <div class="k-card-body">
                    <!-- إعدادات المستند والقيد المحاسبي -->
                    <div class="row mb-3 p-3 rounded border bg-light">
                        <div class="col-md-3 mb-2 mb-md-0">
                            <label class="small font-weight-bold">المخزن (الطرف المدين)</label>
                            <select id="openingStoreId" class="form-control form-control-sm">
                                <?php foreach ($stores as $st): ?>
                                    <option value="<?= (int) $st['id'] ?>" <?= ((int) $st['id'] === $selectedStoreId) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($st['aname'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-2 mb-md-0">
                            <label class="small font-weight-bold">الحساب المقابل للقيد (الطرف الدائن)</label>
                            <select id="openingContraAccId" class="form-control form-control-sm select2">
                                <?php if (!empty($equityAccounts)): ?>
                                    <optgroup label="حقوق الملكية والأرصدة الافتتاحية">
                                        <?php foreach ($equityAccounts as $acc): ?>
                                            <option value="<?= (int) $acc['id'] ?>" <?= ((int) $acc['id'] === $selectedContraId) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($acc['code'] . ' - ' . $acc['aname'], ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <?php if (!empty($otherAccounts)): ?>
                                    <optgroup label="حسابات أخرى">
                                        <?php foreach ($otherAccounts as $acc): ?>
                                            <option value="<?= (int) $acc['id'] ?>" <?= ((int) $acc['id'] === $selectedContraId) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($acc['code'] . ' - ' . $acc['aname'], ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-2 mb-md-0">
                            <label class="small font-weight-bold">تاريخ الرصيد الافتتاحي</label>
                            <input type="date" id="openingDate" class="form-control form-control-sm" value="<?= htmlspecialchars($defaultOpeningDate, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="col-md-2 d-flex flex-column justify-content-end">
                            <div class="small text-muted">إجمالي قيمة الافتتاحي</div>
                            <div class="h5 mb-0 font-weight-bold text-primary" id="totalOpeningValue">0.00</div>
                        </div>
                    </div>

                    <div class="table-responsive" id="horsTable">
                        <table class="table table-bordered table-hover" id="myTable" data-page-length="50">
                            <thead class="thead-light">
                                <tr>
                                    <th>#</th>
                                    <th>كود الصنف</th>
                                    <th>اسم الصنف</th>
                                    <th>الوحدة</th>
                                    <th>رصيد أول المدة الجديد</th>
                                    <th>المسجل افتتاحي / الرصيد الحالي</th>
                                    <th>سعر أول المدة الجديد</th>
                                    <th>التكلفة الحالية</th>
                                    <th>قيمة الافتتاحي</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $sql = "SELECT id, code, iname, itmqty, cost_price FROM myitems WHERE isdeleted = 0 ORDER BY iname";
                                $result = $conn->query($sql);
                                $count = 0;
                                while ($row = $result->fetch_assoc()) {
                                    $itmid = (int) $row['id'];

                                    $unit_result = $conn->query("SELECT uname FROM myunits WHERE id = (SELECT unit_id FROM item_units WHERE item_id = $itmid LIMIT 1)");
                                    $unit_name = '';
                                    if ($unit_result && $unit_result->num_rows > 0) {
                                        $unit_row = $unit_result->fetch_assoc();
                                        $unit_name = (string) $unit_row['uname'];
                                    }

                                    $currentStockQty = isset($row['itmqty']) ? (float) $row['itmqty'] : 0.0;
                                    $currentCostPrice = isset($row['cost_price']) ? (float) $row['cost_price'] : 0.0;

                                    $unledgeredDiff = round($currentStockQty - ($otherLedgerQty[$itmid] ?? 0.0), 3);

                                    if (isset($openingMap[$itmid])) {
                                        $recordedOpenQty = $openingMap[$itmid]['qty'];
                                        $initQty = $openingMap[$itmid]['qty'];
                                        $initPrice = $openingMap[$itmid]['price'] > 0 ? $openingMap[$itmid]['price'] : $currentCostPrice;
                                    } elseif ($openingOpId === 0 && abs($unledgeredDiff) > 0.001) {
                                        // فرق قديم مخزّن في myitems.itmqty بدون حركة في fat_details (قبل تشغيل migration 060)
                                        $recordedOpenQty = 0.0;
                                        $initQty = $unledgeredDiff;
                                        $initPrice = $currentCostPrice;
                                    } else {
                                        $recordedOpenQty = 0.0;
                                        $initQty = 0.0;
                                        $initPrice = $currentCostPrice;
                                    }

                                    $count++;
                                ?>
                                <tr>
                                    <td><?= $count ?></td>
                                    <td><?= htmlspecialchars((string) $row['code'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <a href="item_summery.php?id=<?= $itmid ?>" target="_blank" title="عرض حركة الصنف">
                                            <?= htmlspecialchars((string) $row['iname'], ENT_QUOTES, 'UTF-8') ?>
                                        </a>
                                    </td>
                                    <td><?= htmlspecialchars($unit_name, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <input type="number"
                                               class="form-control form-control-sm new-qty"
                                               name="new_qty[<?= $itmid ?>]"
                                               step="0.01"
                                               value="<?= number_format($initQty, 2, '.', '') ?>"
                                               data-item-id="<?= $itmid ?>"
                                               readonly
                                               style="width: 120px;">
                                    </td>
                                    <td class="current-qty">
                                        <span class="font-weight-bold"><?= number_format($recordedOpenQty, 2) ?></span>
                                        <small class="d-block text-muted">الإجمالي: <?= number_format($currentStockQty, 2) ?></small>
                                    </td>
                                    <td>
                                        <input type="number"
                                               class="form-control form-control-sm new-price"
                                               name="new_price[<?= $itmid ?>]"
                                               step="0.01"
                                               value="<?= number_format($initPrice, 2, '.', '') ?>"
                                               data-item-id="<?= $itmid ?>"
                                               readonly
                                               style="width: 120px;">
                                    </td>
                                    <td class="current-price"><?= number_format($currentCostPrice, 2) ?></td>
                                    <td class="settlement-<?= $itmid ?>"><?= number_format($initQty * $initPrice, 2) ?></td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

<?php include('includes/footer.php'); ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnEdit = document.getElementById('btnEdit');
    const btnSave = document.getElementById('btnSave');
    const btnReset = document.getElementById('btnReset');
    const totalEl = document.getElementById('totalOpeningValue');
    const tableEl = document.getElementById('myTable');

    function getDt() {
        if (window.jQuery && jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable(tableEl)) {
            return jQuery(tableEl).DataTable();
        }
        return null;
    }

    function getAllInputs(selector) {
        const dt = getDt();
        if (dt) {
            return dt.$(selector).toArray();
        }
        return Array.from(document.querySelectorAll(selector));
    }

    function updateGrandTotal() {
        const qtyInputs = getAllInputs('.new-qty');
        const priceById = {};
        getAllInputs('.new-price').forEach(p => {
            priceById[p.getAttribute('data-item-id')] = parseFloat(p.value) || 0;
        });
        let total = 0;
        qtyInputs.forEach(q => {
            const id = q.getAttribute('data-item-id');
            total += (parseFloat(q.value) || 0) * (priceById[id] || 0);
        });
        if (totalEl) {
            totalEl.textContent = total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    }

    function setInputsReadonly(isReadonly) {
        getAllInputs('.new-qty, .new-price').forEach(input => {
            if (isReadonly) {
                input.setAttribute('readonly', true);
            } else {
                input.removeAttribute('readonly');
            }
        });
    }

    btnEdit.addEventListener('click', function() {
        setInputsReadonly(false);
        btnEdit.style.display = 'none';
        btnSave.style.display = '';
    });

    btnReset.addEventListener('click', function() {
        if (!confirm('هل أنت متأكد من تصفير جميع الأرصدة الافتتاحية؟')) return;
        const qtyInputs = getAllInputs('.new-qty');
        const priceInputs = getAllInputs('.new-price');
        qtyInputs.forEach(input => { input.value = '0.00'; });
        priceInputs.forEach(input => {
            input.value = '0.00';
            const id = input.getAttribute('data-item-id');
            const cell = document.querySelector(`.settlement-${id}`);
            if (cell) cell.textContent = '0.00';
        });
        updateGrandTotal();
    });

    btnSave.addEventListener('click', function() {
        const formData = new FormData();
        formData.append('action', 'save_balances');
        formData.append('store_id', document.getElementById('openingStoreId')?.value || '0');
        formData.append('contra_acc_id', document.getElementById('openingContraAccId')?.value || '0');
        formData.append('opening_date', document.getElementById('openingDate')?.value || '');

        getAllInputs('.new-qty').forEach(input => {
            formData.append(`new_qty[${input.getAttribute('data-item-id')}]`, input.value);
        });
        getAllInputs('.new-price').forEach(input => {
            formData.append(`new_price[${input.getAttribute('data-item-id')}]`, input.value);
        });

        btnSave.disabled = true;
        btnSave.innerHTML = '<i class="fas fa-spinner fa-spin ml-1"></i> جاري الحفظ...';

        fetch('save_start_balance.php', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(res => {
                if (res.success) {
                    if (window.KodyUI && typeof KodyUI.toast === 'function') {
                        KodyUI.toast('success', res.message);
                    } else {
                        alert(res.message);
                    }
                    setInputsReadonly(true);
                    btnSave.style.display = 'none';
                    btnEdit.style.display = '';
                    setTimeout(() => window.location.reload(), 900);
                } else {
                    alert('حدث خطأ: ' + (res.message || 'تعذر الحفظ'));
                }
            })
            .catch(() => alert('فشل الاتصال بالسيرفر'))
            .finally(() => {
                btnSave.disabled = false;
                btnSave.innerHTML = '<i class="fas fa-save ml-1"></i> حفظ وتسجيل القيد';
            });
    });

    function calculateSettlement(itemId) {
        const dt = getDt();
        const scope = dt ? dt.$('.new-qty[data-item-id="' + itemId + '"]')[0] : document.querySelector(`.new-qty[data-item-id="${itemId}"]`);
        const priceEl = dt ? dt.$('.new-price[data-item-id="' + itemId + '"]')[0] : document.querySelector(`.new-price[data-item-id="${itemId}"]`);
        const cell = document.querySelector(`.settlement-${itemId}`);
        const qty = parseFloat(scope ? scope.value : 0) || 0;
        const price = parseFloat(priceEl ? priceEl.value : 0) || 0;
        if (cell) cell.textContent = (qty * price).toFixed(2);
        updateGrandTotal();
    }

    document.addEventListener('input', function(e) {
        const t = e.target;
        if (!t || (!t.classList.contains('new-qty') && !t.classList.contains('new-price'))) return;
        calculateSettlement(t.getAttribute('data-item-id'));
    });

    if (window.jQuery && jQuery.fn.select2) {
        jQuery('#openingContraAccId').select2({ dir: 'rtl', width: '100%' });
    }

    setTimeout(updateGrandTotal, 100);
});
</script>

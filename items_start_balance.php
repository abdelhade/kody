<?php include('includes/header.php') ?>
<?php include('includes/navbar.php') ?>
<?php include('includes/sidebar.php') ?>
<?php
require_once __DIR__ . '/classes/UserDefaults.php';

$openingHead = null;
$stmtOpeningHead = $conn->prepare(
    "SELECT id, store_id, acc2 FROM ot_head
     WHERE pro_tybe = 14 AND isdeleted = 0 AND info IN ('رصيد افتتاحي مخازن', 'أرصدة افتتاحية مخازن (قفل مدة)')
     ORDER BY id ASC LIMIT 1"
);
if ($stmtOpeningHead) {
    $stmtOpeningHead->execute();
    $openingHead = $stmtOpeningHead->get_result()->fetch_assoc() ?: null;
    $stmtOpeningHead->close();
}

$stores = [];
$stmtStores = $conn->prepare('SELECT id, code, aname FROM acc_head WHERE is_stock = 1 AND isdeleted = 0 ORDER BY code ASC, id ASC');
if ($stmtStores) {
    $stmtStores->execute();
    $stores = $stmtStores->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtStores->close();
}
$selectedStoreId = (int) ($openingHead['store_id'] ?? 0);
if ($selectedStoreId < 1) {
    $selectedStoreId = UserDefaults::get($conn, 'store');
}

$contraAccounts = [];
$stmtContra = $conn->prepare('SELECT id, code, aname FROM acc_head WHERE is_basic = 0 AND isdeleted = 0 ORDER BY code ASC, id ASC');
if ($stmtContra) {
    $stmtContra->execute();
    $contraAccounts = $stmtContra->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtContra->close();
}
$selectedContraId = (int) ($openingHead['acc2'] ?? 0);
if ($selectedContraId < 1) {
    foreach ($contraAccounts as $acc) {
        if ((string) ($acc['code'] ?? '') === '2211') {
            $selectedContraId = (int) $acc['id'];
            break;
        }
    }
}
?>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="card">
                <div class="card-header">
                <div class="row">
                    <div class="col">
                <h2 class="hadi-fade-in2 bg-zinc-200">ضبط الارصدة الافتتاحية للمحازن</h2>
                    </div>
                    <div class="col text-left" >
                    <ul style="float: left;">
                    <li>
                                <button class="btn bg-red-400" id="btnReset">تصفير الرصيد الافتتاحي</button>
                                <button class="btn bg-yellow-400" id="btnEdit">تعديل بضاعه اول المدة</button>
                                <button class="btn bg-green-400" id="btnSave" style="display:none;">حفظ</button>
                        </li>
                    </ul>    
                    </div>
                </div>    
            </div>






            <div class="px-3 pt-3">
                <div class="row">
                    <div class="col-md-4 mb-2">
                        <label for="openingStoreId">المخزن (مدين القيد)</label>
                        <select id="openingStoreId" class="form-control">
                            <?php foreach ($stores as $st):
                                if (UserDefaults::hides($conn, 'store', $st['id'])) {
                                    continue;
                                }
                                $storeSelected = ((int) $st['id'] === $selectedStoreId) ? 'selected' : '';
                            ?>
                                <option value="<?= (int) $st['id'] ?>" <?= $storeSelected ?>>
                                    <?= htmlspecialchars((string) $st['code'] . ' - ' . $st['aname'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 mb-2">
                        <label for="openingContraAccId">الحساب المقابل (دائن القيد)</label>
                        <select id="openingContraAccId" class="form-control">
                            <?php foreach ($contraAccounts as $acc): ?>
                                <option value="<?= (int) $acc['id'] ?>" <?= ((int) $acc['id'] === $selectedContraId) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $acc['code'] . ' - ' . $acc['aname'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="card-body">
                <div class="table table-responsive table-stripped" id="horsTable">
                    <table class="table" id="myTable" data-page-length="50">
                        <thead>
                            <tr class="bg-gray-300">
                                <th>#</th>
                                <th>كود الصنف</th>
                                <th>اسم الصنف</th>
                                <th>الوحده</th>
                                <th>رصيد اول المدة الجديد</th>
                                <th>رصيد اول المدة الحالي</th>
                                <th>سعر اول المدة الجديد</th>
                                <th>سعر اول المدة الحالي</th>
                                <th>التسوية</th>   
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sql = "SELECT * FROM myitems WHERE isdeleted = 0 ORDER BY iname";
                            $result = $conn->query($sql);
                            $count = 0;
                            while ($row = $result->fetch_assoc()) {
                                $itmid = $row['id'];
                                
                                // جلب اسم الوحدة
                                $unit_result = $conn->query("SELECT uname FROM myunits WHERE id = (SELECT unit_id FROM item_units WHERE item_id = $itmid LIMIT 1)");
                                $unit_name = '';
                                if ($unit_result && $unit_result->num_rows > 0) {
                                    $unit_row = $unit_result->fetch_assoc();
                                    $unit_name = $unit_row['uname'];
                                }
                                
                                // الرصيد الحالي من جدول myitems
                                $current_qty = isset($row['itmqty']) ? floatval($row['itmqty']) : 0;
                                $current_price = isset($row['cost_price']) ? floatval($row['cost_price']) : 0;
                                
                                $count++;
                            ?>
                            <tr>
                                <td><?= $count ?></td>
                                <td><?= htmlspecialchars($row['code']) ?></td>
                                <td><?= htmlspecialchars($row['iname']) ?></td>
                                <td><?= htmlspecialchars($unit_name) ?></td>
                                <td>
                                    <input type="number" 
                                           class="form-control form-control-sm new-qty" 
                                           name="new_qty[<?= $itmid ?>]" 
                                           step="0.01" 
                                           value="<?= $current_qty ?>"
                                           data-item-id="<?= $itmid ?>"
                                           readonly
                                           style="width: 120px; background-color: #f5f5f5;">
                                </td>
                                <td class="current-qty"><?= number_format($current_qty, 2) ?></td>
                                <td>
                                    <input type="number" 
                                           class="form-control form-control-sm new-price" 
                                           name="new_price[<?= $itmid ?>]" 
                                           step="0.01" 
                                           value="<?= $current_price ?>"
                                           data-item-id="<?= $itmid ?>"
                                           readonly
                                           style="width: 120px; background-color: #f5f5f5;">
                                </td>
                                <td class="current-price"><?= number_format($current_price, 2) ?></td>
                                <td class="settlement-<?= $itmid ?>"><?= number_format($current_qty * $current_price, 2) ?></td>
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

<?php include('includes/footer.php') ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnEdit = document.getElementById('btnEdit');
    const btnSave = document.getElementById('btnSave');
    const btnReset = document.getElementById('btnReset');

    function allInputs(selector) {
        if (window.jQuery && jQuery.fn.DataTable && jQuery.fn.DataTable.isDataTable('#myTable')) {
            return jQuery('#myTable').DataTable().$(selector, { page: 'all', search: 'none' }).toArray();
        }
        return Array.from(document.querySelectorAll(selector));
    }

    // تفعيل التعديل عند الضغط على زر "تعديل بضاعة اول المدة"
    btnEdit.addEventListener('click', function() {
        allInputs('.new-qty, .new-price').forEach(input => {
            input.removeAttribute('readonly');
            input.style.backgroundColor = '';
        });
        btnEdit.style.display = 'none';
        btnSave.style.display = '';
    });

    // تصفير الرصيد الافتتاحي
    btnReset.addEventListener('click', function() {
        if (!confirm('هل أنت متأكد من تصفير جميع الأرصدة الافتتاحية؟')) return;
        allInputs('.new-qty').forEach(input => {
            input.value = '0.00';
        });
        allInputs('.new-price').forEach(input => {
            input.value = '0.00';
            calculateSettlement(input.getAttribute('data-item-id'), input);
        });
    });

    // حفظ البيانات عبر AJAX — كل صفحات الجدول، مش الصفحة الظاهرة فقط
    btnSave.addEventListener('click', function() {
        const prices = {};
        allInputs('.new-price').forEach(input => {
            prices[input.getAttribute('data-item-id')] = input.value;
        });
        const lines = [];
        allInputs('.new-qty').forEach(input => {
            const id = input.getAttribute('data-item-id');
            lines.push({ id: id, qty: input.value, price: prices[id] || '0' });
        });

        btnSave.disabled = true;
        btnSave.textContent = 'جاري الحفظ...';

        fetch('save_start_balance.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                store_id: document.getElementById('openingStoreId')?.value || '0',
                contra_acc_id: document.getElementById('openingContraAccId')?.value || '0',
                lines: lines
            })
        })
            .then(res => res.text())
            .then(text => {
                try {
                    return JSON.parse(text);
                } catch (e) {
                    throw new Error(text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 400) || 'رد غير مفهوم من السيرفر');
                }
            })
            .then(res => {
                if (res.success) {
                    alert(res.message);
                    allInputs('.new-qty, .new-price').forEach(input => {
                        input.setAttribute('readonly', true);
                        input.style.backgroundColor = '#f5f5f5';
                    });
                    btnSave.style.display = 'none';
                    btnEdit.style.display = '';
                    window.location.reload();
                } else {
                    alert('حدث خطأ: ' + res.message);
                }
            })
            .catch(err => alert(err && err.message ? err.message : 'فشل الاتصال بالسيرفر'))
            .finally(() => {
                btnSave.disabled = false;
                btnSave.textContent = 'حفظ';
            });
    });
    function calculateSettlement(itemId, fromInput) {
        const row = fromInput ? fromInput.closest('tr') : null;
        const qtyInput = row ? row.querySelector('.new-qty') : document.querySelector('.new-qty[data-item-id="' + itemId + '"]');
        const priceInput = row ? row.querySelector('.new-price') : document.querySelector('.new-price[data-item-id="' + itemId + '"]');
        const settlementCell = row ? row.querySelector('.settlement-' + itemId) : document.querySelector('.settlement-' + itemId);
        const qty = parseFloat(qtyInput ? qtyInput.value : 0) || 0;
        const price = parseFloat(priceInput ? priceInput.value : 0) || 0;
        if (settlementCell) settlementCell.textContent = (qty * price).toFixed(2);
    }

    document.addEventListener('input', function(e) {
        const t = e.target;
        if (!t || !t.classList) return;
        if (!t.classList.contains('new-qty') && !t.classList.contains('new-price')) return;
        calculateSettlement(t.getAttribute('data-item-id'), t);
    });
});
</script>


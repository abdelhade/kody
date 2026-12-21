<?php
if (!isset($action_url)) {
    $action_url = "do/doadd_invoice.php";
}
if (!class_exists('InvoiceProcessor')) {
    require_once __DIR__ . '/../classes/InvoiceProcessor.php';
}
require_once __DIR__ . '/pos_barcode_lookup.php';
$lineEdit = InvoiceProcessor::lineEditFlags($conn, InvoiceProcessor::INVOICE_TYPES['POS'], $rowstg ?? []);

$isPosEdit = isset($_GET['edit']);
// الأزرار تتلف بنفس صلاحية الملف اللي بيفتحه (rbac_routes.php)
$canPosReturn  = !$isPosEdit && Can::check('pos.return');
$canPosCredit  = Can::check('pos.credit_sale');
$canPosDiscount = Can::check('pos.discount');
// خصم الفاتورة المحفوظ (تعديل فاتورة قديمة) — يفضل محفوظ حتى لو المستخدم معندوش صلاحية الخصم
$savedHeadDisc = ($isPosEdit && isset($_GET['edit']))
    ? (float) ($conn->query('SELECT COALESCE(fat_disc, 0) AS d FROM ot_head WHERE id = ' . (int) $_GET['edit'])->fetch_assoc()['d'] ?? 0)
    : 0.0;
// العميل المقفول على افتراضي المستخدم مينفعش يتغيّر ولا يتضاف عميل جديد
$clientLocked  = UserDefaults::isLocked($conn, 'client');
$canAddPosClient = !$isPosEdit && !$clientLocked && Can::canVisit('ajax/add_client_ajax.php');
?>
<!-- Main Content -->
<form action="<?= $action_url ?>" method="post" id="posForm" class="h-100 d-flex flex-column m-0">
    <div class="container-fluid p-1 flex-grow-1 d-flex flex-column h-100" style="overflow: hidden;">
        <div class="row g-1 m-0 flex-grow-1 h-100 align-items-stretch" style="overflow: hidden;">
            <!-- القسم الأيمن - الفاتورة وإدخال الباركود -->
            <div class="col-lg-8 d-flex flex-column supermarket-invoice-col">
                <div class="card shadow-sm h-100 d-flex flex-column border-0 rounded-3 supermarket-invoice-card">
                    
                    <!-- شريط الإدخال والبحث العلوي -->
                    <div class="card-header bg-white border-bottom p-2 d-flex gap-2">
                        <!-- Hidden Fields -->
                        <input type="hidden" name="pro_tybe" id="posProTybe" value="9">
                        <input type="hidden" name="pos_return" id="posReturnFlag" value="0">
                        <input type="hidden" name="pro_serial" value="0">
                        <input type="hidden" name="pro_id" value="1">
                        <input type="hidden" name="age" value="1"> <!-- تيك اواي افتراضي -->

                        <div class="flex-grow-1 position-relative">
                            <input type="text" class="form-control form-control-lg frst fw-bold"
                                placeholder="امسح الباركود هنا (F1)" id="barcodeInput"
                                style="border: 2px solid #0d6efd; font-size: 1.5rem; background: #f8fbff; text-align: center; border-radius: 10px;" autofocus autocomplete="off">
                            <i class="fas fa-barcode position-absolute top-50 start-0 translate-middle-y ms-3 text-primary fs-3"></i>
                        </div>
                        
                        <div style="width: 250px;">
                            <div class="input-group input-group-lg">
                                <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control scnd" id="searchInput"
                                    placeholder="بحث باسم الصنف (Alt+S)" autocomplete="off">
                            </div>
                        </div>
                        <div style="width: 150px;">
                            <label for="invoicePriceList" class="small text-muted mb-0 d-block">الفئة السعرية</label>
                            <?php
                            $posListId = (isset($rowed['price_list']) && (int) $rowed['price_list'] > 0) ? (int) $rowed['price_list'] : 1;
                            InvoiceProcessor::echoPriceListSelect($conn, $posListId, 'form-select form-select-sm');
                            ?>
                        </div>
                        <?php if ($canPosReturn) { ?>
                        <div class="d-flex align-items-end">
                            <button type="button" class="btn btn-outline-danger fw-bold" id="btnReturnMode" title="تحويل الفاتورة إلى مردود كاشير">
                                <i class="fas fa-undo-alt me-1"></i> مردود
                            </button>
                        </div>
                        <?php } ?>
                    </div>

                    <!-- جدول الفاتورة (كبير وواضح) -->
                    <div class="card-body p-0 d-flex flex-column supermarket-invoice-body">
                        <div id="returnBanner" class="bg-danger text-white text-center fw-bold py-1 d-none">
                            <i class="fas fa-undo-alt me-1"></i> وضع مردود كاشير — الأصناف هترجع للمخزن
                        </div>
                        <div class="table-responsive flex-grow-1" id="itemDataContainer">
                            <table class="table table-hover table-striped table-bordered mb-0 align-middle supermarket-table">
                                <thead class="table-dark sticky-top">
                                    <tr>
                                        <th width="5%" class="text-center">#</th>
                                        <th width="<?= $canPosDiscount ? 25 : 30 ?>%">الصنف</th>
                                        <th width="<?= $canPosDiscount ? 9 : 10 ?>%" class="text-center">الوحدة</th>
                                        <th width="<?= $canPosDiscount ? 16 : 17 ?>%" class="text-center">الكمية</th>
                                        <th width="<?= $canPosDiscount ? 12 : 14 ?>%" class="text-center">السعر</th>
                                        <?php if ($canPosDiscount) { ?>
                                        <th width="10%" class="text-center" title="قيمة أو نسبة (مثال: 5 أو 10%)">خصم</th>
                                        <?php } ?>
                                        <th width="<?= $canPosDiscount ? 16 : 17 ?>%" class="text-center">الإجمالي</th>
                                        <th width="7%" class="text-center">حذف</th>
                                    </tr>
                                </thead>
                                <tbody id="itemData">
                                    <!-- الأصناف تضاف هنا -->
                                    <?php
                                    if (isset($_GET['edit'])){
                                        $id = intval($_GET['edit']);
                                        $sqldet = "SELECT fd.*, m.iname as item_name, m.barcode, m.price1, m.price2, m.price3, m.market_price
                                                  FROM fat_details fd 
                                                  LEFT JOIN myitems m ON m.id = fd.item_id 
                                                  WHERE fd.pro_id = $id AND fd.isdeleted = 0";
                                        $resdet = $conn->query($sqldet);
                                        $x = 0;
                                        while ($rowdet = $resdet->fetch_assoc()) {
                                            $x++;
                                            $item_name = $rowdet['item_name'] ?: 'صنف غير معروف';
                                            $qty = floatval($rowdet['qty_out']) - floatval($rowdet['qty_in']);
                                            $price = floatval($rowdet['price']);
                                            $subtotal = floatval($rowdet['det_value']);
                                            $barcode = $rowdet['barcode'] ?: $rowdet['item_id'];
                                            $u_val = floatval($rowdet['u_val']) ?: 1;
                                            $rowPrice3 = floatval($rowdet['price3'] ?? 0);
                                            if ($rowPrice3 <= 0) {
                                                $rowPrice3 = floatval($rowdet['market_price'] ?? 0);
                                            }
                                    ?>
                                        <tr class="item-card-order" data-itemid="<?= htmlspecialchars($barcode) ?>" data-price1="<?= floatval($rowdet['price1'] ?? $price) ?>" data-price2="<?= floatval($rowdet['price2'] ?? 0) ?>" data-price3="<?= $rowPrice3 ?>">
                                            <td class="text-center fw-bold text-muted"><?= $x ?></td>
                                            <td>
                                                <input type="hidden" value='<?= $rowdet['item_id'] ?>' name="itmname[]">
                                                <input type="hidden" class="barcode" value="<?= htmlspecialchars($barcode) ?>">
                                                <input type="hidden" name="u_val[]" value="<?= $u_val ?>">
                                                <span class="fw-bold fs-6"><?= htmlspecialchars($item_name) ?></span>
                                            </td>
                                            <td class="text-center unit-cell fw-bold text-primary"><?= htmlspecialchars(kody_pos_unit_label($conn, (int) $rowdet['item_id'], $u_val)) ?></td>
                                            <td>
                                                <div class="qty-cell">
                                                    <input type="number" class="form-control form-control-lg text-center quantityInput fw-bold text-primary" 
                                                           value="<?= $qty ?>" name="itmqty[]" min="0.001" step="0.001">
                                                    <button type="button" class="btn btn-outline-secondary qty-frac-btn" title="كسر الكمية" aria-label="كسر الكمية"><i class="fas fa-divide"></i></button>
                                                </div>
                                            </td>
                                            <td>
                                                <input type="number" class="form-control text-center priceInput fw-bold" 
                                                       value="<?= number_format($price, 2, '.', '') ?>" name="itmprice[]" step="any" <?= $lineEdit['price'] ? '' : 'readonly' ?>>
                                            </td>
                                            <?php $rowDisc = floatval($rowdet['discount'] ?? 0); ?>
                                            <?php if ($canPosDiscount) { ?>
                                            <td>
                                                <input type="text" class="form-control text-center lineDiscInput fw-bold" inputmode="decimal" autocomplete="off"
                                                       placeholder="0" value="<?= $rowDisc > 0 ? htmlspecialchars((string) round($rowDisc, 3)) : '' ?>">
                                            </td>
                                            <?php } ?>
                                            <td>
                                                <input type="hidden" name="itmdisc[]" value="<?= $rowDisc > 0 ? round($rowDisc, 3) : 0 ?>">
                                                <input type="hidden" name="itmdisc_pct[]" value="<?= floatval($rowdet['disc_pct'] ?? 0) ?>">
                                                <input type="text" class="form-control text-center subtotal fw-bold bg-light text-danger fs-5 border-0" 
                                                       <?= $lineEdit['value'] ? '' : 'readonly' ?> value="<?= number_format($subtotal, 2, '.', '') ?>" name="itmval[]">
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-danger btn-lg delRow"><i class="fas fa-trash"></i></button>
                                            </td>
                                        </tr>
                                    <?php
                                        }
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- شريط الإجماليات والدفع السريع -->
                    <div class="card-footer bg-white border-top p-2">
                        <div class="row align-items-center">
                            <div class="col-md-3">
                                <div class="bg-light p-2 rounded border">
                                    <small class="text-muted d-block fw-bold mb-1">الكمية الإجمالية</small>
                                    <h4 class="mb-0 text-dark" id="total_qty_display">0</h4>
                                </div>
                            </div>
                            <div class="col-md-5">
                                <div class="bg-success bg-opacity-10 p-2 rounded border border-success d-flex justify-content-between align-items-center h-100">
                                    <div>
                                        <small class="text-success fw-bold d-block mb-1">الإجمالي المطلوب
                                            <span id="head_disc_note" class="text-danger fw-bold d-none"></span>
                                        </small>
                                        <h2 class="mb-0 text-success fw-bolder" id="net_display" style="font-size: 2.5rem;">0.00</h2>
                                    </div>
                                    <span class="fs-4 text-success fw-bold"> </span>
                                    
                                    <input type="hidden" name="headtotal" id="total" value="0.00">
                                    <input type="hidden" name="headnet" id="net_val" value="0.00">
                                    <input type="hidden" name="headdisc" id="discount" value="<?= $savedHeadDisc > 0 ? round($savedHeadDisc, 2) : 0 ?>">
                                    <input type="hidden" name="headdisc_pct" id="discount_pct" value="0">
                                    <input name="headplus" type="hidden">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="d-flex flex-column gap-2 h-100 justify-content-center">
                                    <button type="button" class="btn btn-success btn-lg py-3 fw-bold fs-4" data-bs-toggle="modal" data-bs-target="#paymentModal">
                                        <i class="fas fa-money-bill-wave me-2"></i> دفع (F12)
                                    </button>
                                    <button type="button" class="btn btn-outline-danger" onclick="clearAllItems();">
                                        <i class="fas fa-trash me-2"></i> مسح الفاتورة
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- القسم الأيسر - الإعدادات والمعلومات -->
            <div class="col-lg-4 d-flex flex-column supermarket-side-col">
                <!-- الإعدادات الأساسية (تخفى في السوبر ماركت وتكون افتراضية، لكن نظهرها كمعلومات) -->
                <div class="card shadow-sm mb-1 rounded-3 border-0 supermarket-invoice-meta flex-shrink-0">
                    <div class="card-header bg-dark text-white py-1 px-2">
                        <h6 class="mb-0 small"><i class="fas fa-cogs me-1"></i>بيانات الفاتورة الأساسية</h6>
                    </div>
                    <div class="card-body py-1 px-2 bg-light">
                        <div class="row g-1">
                            <!-- المخزن -->
                            <div class="col-6">
                                <label class="supermarket-meta-label">المخزن</label>
                                <select name="store_id" class="form-select form-select-sm fw-bold" required>
                                    <?php
                                    $resstore = $conn->query("SELECT * FROM `acc_head` WHERE is_stock =1 AND isdeleted = 0;");
                                    $first = true;
                                    while ($rowstore = $resstore->fetch_assoc()) { 
                                        $selected = '';
                                        if($rowstg['def_pos_store'] == $rowstore['id']){ $selected = "selected"; } 
                                        elseif ($first && empty($rowstg['def_pos_store'])) { $selected = "selected"; }
                                        $first = false;
                                        if (($selected = UserDefaults::pick($conn, 'store', $rowstore['id'], $selected, !isset($_GET['edit']))) === null) continue;
                                    ?>
                                    <option <?= $selected ?> value="<?= $rowstore['id'] ?>"><?= $rowstore['aname'] ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <!-- الموظف -->
                            <div class="col-6">
                                <label class="supermarket-meta-label">البائع</label>
                                <select name="emp_id" class="form-select form-select-sm fw-bold" required>
                                    <?php
                                    $resemp = $conn->query("SELECT * FROM `acc_head` WHERE code LIKE '213%' AND code <> '213' AND is_basic = 0 AND isdeleted = 0;");
                                    $first_emp = true;
                                    while ($rowemp = $resemp->fetch_assoc()) { 
                                        $selected = '';
                                        if($rowstg['def_pos_employee'] == $rowemp['id']){ $selected = "selected"; } 
                                        elseif(isset($_GET['edit']) && $rowed['emp_id'] == $rowemp['id']){ $selected = "selected"; } 
                                        elseif ($first_emp && empty($rowstg['def_pos_employee']) && !isset($_GET['edit'])) { $selected = "selected"; }
                                        $first_emp = false;
                                        if (($selected = UserDefaults::pick($conn, 'emp', $rowemp['id'], $selected, !isset($_GET['edit']))) === null) continue;
                                    ?>
                                    <option <?= $selected ?> value="<?= $rowemp['id'] ?>"><?= $rowemp['aname'] ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <!-- العميل -->
                            <div class="col-6">
                                <label class="supermarket-meta-label">العميل</label>
                                <div class="input-group input-group-sm flex-nowrap">
                                <select name="acc2_id" id="posClientSelect" class="form-select form-select-sm fw-bold" required>
                                    <?php
                                    $acc_filter = !empty($rowstg['allow_all_accounts']) ? "(code LIKE '122%' OR code LIKE '211%')" : "code LIKE '122%'";
                                    $resclient = $conn->query("SELECT * FROM `acc_head` WHERE $acc_filter AND is_basic = 0 AND isdeleted = 0 ORDER BY aname;");
                                    if(isset($_GET['edit'])){$rowed = $conn->query("SELECT * FROM ot_head where id = $id")->fetch_assoc();};
                                    $first_client = true;
                                    while ($rowclient = $resclient->fetch_assoc()) { 
                                        $selected = '';
                                        if($rowstg['def_pos_client'] == $rowclient['id']){ $selected = "selected"; } 
                                        elseif(isset($_GET['edit']) && $rowed['acc1'] == $rowclient['id']){ $selected = "selected"; } 
                                        elseif ($first_client && empty($rowstg['def_pos_client']) && !isset($_GET['edit'])) { $selected = "selected"; }
                                        $first_client = false;
                                        if (($selected = UserDefaults::pick($conn, 'client', $rowclient['id'], $selected, !isset($_GET['edit']))) === null) continue;
                                        $isSup = (!empty($rowstg['allow_all_accounts']) && strpos((string)$rowclient['code'], '211') === 0);
                                        $displayName = htmlspecialchars($rowclient['aname']) . ($isSup ? ' (مورد)' : '');
                                    ?>
                                    <option <?= $selected ?> value="<?= $rowclient['id'] ?>" data-code="<?= htmlspecialchars((string) ($rowclient['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-phone="<?= htmlspecialchars((string) ($rowclient['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-cash-only="<?= !empty($rowclient['cash_only']) ? 1 : 0 ?>" data-price-list="<?= max(1, (int) ($rowclient['price_list'] ?? 1)) ?>"><?= $displayName ?></option>
                                    <?php } ?>
                                </select>
                                <?php if ($canAddPosClient) { ?>
                                <button type="button" class="btn btn-success" id="btnNewPosClient" data-bs-toggle="modal" data-bs-target="#newClientModal" title="عميل جديد" aria-label="عميل جديد"><i class="fas fa-plus"></i></button>
                                <?php } ?>
                                </div>
                                <small id="clientBalanceLabel" class="d-block mt-1 fw-bold text-muted">المتبقي: —</small>
                            </div>
                            <!-- الصندوق -->
                            <div class="col-6">
                                <label class="supermarket-meta-label">الصندوق</label>
                                <select name="fund_id" class="form-select form-select-sm fw-bold" required>
                                    <?php
                                    if(isset($_GET['edit'])){$rowed = $conn->query("SELECT * FROM ot_head where id = $id")->fetch_assoc();};
                                    $resfund = $conn->query("SELECT * FROM `acc_head` WHERE is_fund =1 AND is_basic = 0 AND isdeleted = 0;");
                                    $first_fund = true;
                                    while ($rowfund = $resfund->fetch_assoc()) { 
                                        $selected = '';
                                        if($rowstg['def_pos_fund'] == $rowfund['id']){ $selected = "selected"; } 
                                        elseif((isset($_GET['edit'])) && $rowed['acc_fund'] == $rowfund['id']){ $selected = "selected"; } 
                                        elseif ($first_fund && empty($rowstg['def_pos_fund']) && !isset($_GET['edit'])) { $selected = "selected"; }
                                        $first_fund = false;
                                        if (($selected = UserDefaults::pick($conn, 'fund', $rowfund['id'], $selected, !isset($_GET['edit']))) === null) continue;
                                    ?>
                                    <option <?= $selected ?> value="<?= $rowfund['id'] ?>"><?= $rowfund['aname'] ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                        </div>
                        <!-- التواريخ مخفية -->
                        <input type="hidden" name="pro_date" value="<?= $posdate ?>">
                        <input type="hidden" name="accural_date" value="<?php echo isset($_GET['edit']) ? $rowed['accural_date'] : date('Y-m-d'); ?>">
                        <input type="hidden" name="table_id" value="0">
                    </div>
                </div>

                <!-- وحدات الكاشير للمس -->
                <div class="card shadow-sm flex-grow-1 border-0 rounded-3 d-flex flex-column supermarket-cashier-card min-h-0">
                    <div class="card-header bg-primary text-white py-1 px-2 d-flex justify-content-between align-items-center flex-shrink-0 gap-2">
                        <h6 class="mb-0 small text-nowrap"><i class="fas fa-cash-register me-1"></i>وحدات الكاشير</h6>
                        <div class="cashier-touch-search input-group input-group-sm">
                            <span class="input-group-text py-0 px-1"><i class="fas fa-search"></i></span>
                            <input type="search" class="form-control form-control-sm" id="cashierTouchSearch"
                                   placeholder="بحث..." autocomplete="off">
                        </div>
                    </div>
                    <div class="card-body p-2 d-flex flex-column flex-grow-1 position-relative supermarket-cashier-body">
                        <div id="cashierTouchGrid" class="cashier-touch-grid">
                            <?php
                            $cashierUnitsSql = "SELECT m.id, m.iname, m.barcode AS item_barcode, m.market_price,
                                                       iu.unit_barcode, iu.u_val, iu.price1, iu.price2, iu.price3,
                                                       COALESCE(u.uname, '') AS unit_name
                                                FROM item_units iu
                                                INNER JOIN myitems m ON m.id = iu.item_id AND m.isdeleted = 0
                                                LEFT JOIN myunits u ON u.id = iu.unit_id
                                                WHERE iu.is_cashier = 1
                                                  AND COALESCE(iu.isdeleted, 0) = 0
                                                ORDER BY m.iname, iu.u_val";
                            $cashierUnitsRes = @$conn->query($cashierUnitsSql);
                            $cashierCount = 0;
                            if ($cashierUnitsRes) {
                                while ($cu = $cashierUnitsRes->fetch_assoc()) {
                                    $cashierCount++;
                                    $touchBarcode = trim((string) ($cu['unit_barcode'] ?? ''));
                                    if ($touchBarcode === '') {
                                        $touchBarcode = trim((string) ($cu['item_barcode'] ?? ''));
                                    }
                                    $price3 = (float) ($cu['price3'] ?? 0);
                                    if ($price3 <= 0) {
                                        $price3 = (float) ($cu['market_price'] ?? 0);
                                    }
                                    $touchItem = [
                                        'id' => (int) $cu['id'],
                                        'name' => (string) $cu['iname'],
                                        'barcode' => $touchBarcode,
                                        'price1' => (float) ($cu['price1'] ?? 0),
                                        'price2' => (float) ($cu['price2'] ?? 0),
                                        'price3' => $price3,
                                        'price' => (float) ($cu['price1'] ?? 0),
                                        'u_val' => (float) ($cu['u_val'] ?? 1),
                                        'unit_name' => (string) ($cu['unit_name'] ?? ''),
                                        'unit_label' => (string) ($cu['unit_name'] ?? ''),
                                    ];
                                    $label = htmlspecialchars($cu['iname'], ENT_QUOTES, 'UTF-8');
                                    $unitLabel = trim((string) $cu['unit_name']);
                                    $priceLabel = number_format((float) $touchItem['price1'], 2);
                            ?>
                            <button type="button" class="cashier-touch-btn"
                                    data-item="<?= htmlspecialchars(json_encode($touchItem, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>">
                                <span class="cashier-touch-name"><?= $label ?></span>
                                <?php if ($unitLabel !== '') { ?>
                                <span class="cashier-touch-unit"><?= htmlspecialchars($unitLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                <?php } ?>
                                <span class="cashier-touch-price"><?= $priceLabel ?></span>
                            </button>
                            <?php
                                }
                            }
                            if ($cashierCount === 0) {
                            ?>
                            <div class="p-3 text-center text-muted d-flex flex-column align-items-center justify-content-center h-100 w-100">
                                <i class="fas fa-cash-register fa-3x mb-2 opacity-50"></i>
                                <p class="mb-0 small">لا توجد وحدات كاشير بعد.<br>فعّل أيقونة الكاشير من شاشة الصنف.</p>
                            </div>
                            <?php } ?>
                        </div>

                        <div id="searchResults" class="position-absolute w-100 bg-white border rounded shadow-lg z-3" style="display:none; max-height: 400px; overflow-y: auto; top: 0; left: 0;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Modal الدفع (نسخ من الأساسي مع تعديلات طفيفة للحجم) -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-success text-white py-3">
                <h4 class="modal-title fw-bold">
                   <i class="fas fa-cash-register me-2"></i> شاشة الدفع
                </h4>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body bg-light p-4">
                <div class="row g-4">
                    <!-- الإجمالي والصافي -->
                    <div class="col-12">
                        <div class="card border-0 shadow-sm bg-success bg-opacity-10">
                            <div class="card-body py-4 text-center">
                                <h5 class="text-success fw-bold mb-2" id="modal_net_title">المبلغ المطلوب للدفع</h5>
                                <h1 class="display-3 fw-bolder text-success mb-0" id="modal_net_large">0.00  </h1>
                            </div>
                        </div>
                    </div>

                    <?php if ($canPosDiscount) { ?>
                    <!-- خصم الفاتورة -->
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark"><i class="fas fa-tags me-1"></i> خصم الفاتورة</span>
                                    <small class="text-muted">الإجمالي قبل الخصم: <strong id="modal_gross_total">0.00</strong></small>
                                </div>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <div class="input-group">
                                            <span class="input-group-text">%</span>
                                            <input type="number" class="form-control text-center fw-bold" id="modal_discperc" min="0" max="100" step="0.01" placeholder="نسبة" value="0">
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-minus"></i></span>
                                            <input type="number" class="form-control text-center fw-bold" id="modal_discount" min="0" step="0.01" placeholder="قيمة" value="<?= $savedHeadDisc > 0 ? round($savedHeadDisc, 2) : 0 ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php } ?>

                    <!-- العميل + نوع البيع (نقدي / آجل) -->
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark"><i class="fas fa-user me-1"></i> العميل:</span>
                                    <span class="fw-bolder text-primary fs-5" id="modal_client_name">—</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold text-dark">المتبقي على العميل:</span>
                                    <span class="fw-bolder text-muted" id="modal_client_balance">—</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold text-dark">المتبقي بعد الفاتورة:</span>
                                    <span class="fw-bolder text-muted" id="modal_client_balance_after">—</span>
                                </div>
                                <div class="btn-group w-100" role="group" aria-label="نوع الدفع">
                                    <input type="radio" class="btn-check" name="pay_mode" id="payModeCash" value="cash" autocomplete="off" checked>
                                    <label class="btn btn-outline-success fw-bold" for="payModeCash" id="payModeCashLabel"><i class="fas fa-money-bill-wave me-1"></i> نقدي</label>
                                    <?php if ($canPosCredit || $canPosReturn) { ?>
                                    <input type="radio" class="btn-check" name="pay_mode" id="payModeCredit" value="credit" autocomplete="off">
                                    <label class="btn btn-outline-warning fw-bold" for="payModeCredit" id="payModeCreditLabel"><i class="fas fa-book me-1"></i> آجل (على حساب العميل)</label>
                                    <?php } ?>
                                </div>
                                <small class="text-danger d-block mt-2 d-none" id="payModeWarn"></small>
                            </div>
                        </div>
                    </div>

                    <!-- المدفوع -->
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-body p-4">
                                <h5 class="fw-bold text-dark mb-3" id="modal_paid_title">المبلغ المدفوع (نقدياً)</h5>
                                <div class="input-group input-group-lg">
                                    <span class="input-group-text bg-primary text-white"><i class="fas fa-money-bill-wave"></i></span>
                                    <input class="form-control text-center fw-bolder fs-2" type="number" 
                                           id="modal_paid_cash" placeholder="0.00" step="0.01" min="0" style="color: #0d6efd;">
                                    <span class="input-group-text fw-bold"> </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- الباقي -->
                    <div class="col-12">
                        <div class="card border-0 shadow-sm bg-danger bg-opacity-10">
                            <div class="card-body p-3 text-center">
                                <h6 class="text-danger fw-bold mb-1" id="modal_change_title">الباقي للعميل (الصرف)</h6>
                                <h2 class="fw-bolder text-danger mb-0" id="modal_change">0.00  </h2>
                            </div>
                        </div>
                    </div>
                    
                    <!-- حقول مخفية للدفع (الصندوق والبنك) -->
                    <div class="d-none">
                        <select id="payment_fund_id">
                            <?php
                            $resfund = $conn->query("SELECT * FROM `acc_head` WHERE is_fund = 1 AND is_basic = 0 AND isdeleted = 0 LIMIT 1");
                            if($rowfund = $resfund->fetch_assoc()) { 
                                echo "<option value='{$rowfund['id']}' selected></option>";
                            }
                            ?>
                        </select>
                        <input type="number" id="modal_paid_bank" value="0">
                        <select id="payment_bank_id"><option value="" selected></option></select>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-white border-top p-3 d-flex justify-content-between">
                <button type="button" class="btn btn-secondary btn-lg px-4" data-bs-dismiss="modal">إلغاء</button>
                <div class="d-flex gap-2">
                    <button type="button" id="btn_save" class="btn btn-primary btn-lg px-4 fw-bold" onclick="submitSupermarketPOS('save');">
                        <i class="fas fa-save me-2"></i> حفظ (Enter)
                    </button>
                    <button type="button" id="btn_save_print" class="btn btn-success btn-lg px-4 fw-bold" onclick="submitSupermarketPOS('cash');">
                        <i class="fas fa-print me-2"></i> حفظ + طباعة
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- قائمة كسور الكمية -->
<div id="qtyFracMenu" class="qty-frac-menu" hidden>
    <button type="button" class="qty-frac" data-qty="0.125">1/8</button>
    <button type="button" class="qty-frac" data-qty="0.25">1/4</button>
    <button type="button" class="qty-frac" data-qty="0.5">1/2</button>
    <button type="button" class="qty-frac" data-qty="0.333">1/3</button>
</div>

<?php if ($canAddPosClient) { ?>
<!-- Modal عميل جديد -->
<div class="modal fade" id="newClientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i>عميل جديد</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="newClientForm" autocomplete="off">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="newClientName">اسم العميل <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="newClientName" name="name" required maxlength="150">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="newClientPhone">الهاتف</label>
                        <input type="text" class="form-control" id="newClientPhone" name="phone" maxlength="30">
                    </div>
                    <div class="mb-1">
                        <label class="form-label fw-bold" for="newClientAddress">العنوان</label>
                        <input type="text" class="form-control" id="newClientAddress" name="address" maxlength="255">
                    </div>
                    <div class="text-danger small mt-2 d-none" id="newClientError"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-success fw-bold" id="newClientSave"><i class="fas fa-save me-1"></i> حفظ واختيار</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php } ?>

<!-- Modal إغلاق الشيفت -->
<div class="modal fade" id="closeShiftModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title"><i class="fas fa-power-off me-2"></i>إغلاق الشيفت</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <i class="fas fa-exclamation-triangle fa-3x text-warning mb-3"></i>
                <h5>هل أنت متأكد من إغلاق الشيفت؟</h5>
            </div>
            <div class="modal-footer justify-content-center">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                <a href="z_report.php" class="btn btn-warning fw-bold">الانتقال للإغلاق</a>
            </div>
        </div>
    </div>
</div>

<!-- Scripts (local only) -->
<script>if (typeof jQuery === 'undefined') { document.write('<script src="assets/libs/jquery/jquery-3.6.0.min.js"><\/script>'); }</script>
<link rel="stylesheet" href="plugins/select2/css/select2.min.css">
<style>
    .supermarket-invoice-meta .input-group > .select2-container { flex: 1 1 auto; width: 1% !important; }
    .supermarket-invoice-meta .select2-container .select2-selection--single { height: 31px; border-color: #dee2e6; font-weight: 700; }
    .supermarket-invoice-meta .select2-container .select2-selection__rendered { line-height: 29px; }
    .supermarket-invoice-meta .select2-container .select2-selection__arrow { height: 29px; }
    .select2-container--open .select2-dropdown { z-index: 1060; }
</style>
<script src="plugins/select2/js/select2.full.min.js"></script>
<script src="plugins/select2/js/i18n/ar.js"></script>
<script src="js/pos_config_loader.js?v=<?= time() ?>"></script>
<script src="js/invoice_price_list.js?v=<?= time() ?>"></script>
<script>window.KODY_LINE_EDIT = <?= json_encode($lineEdit) ?>;</script>
<script>window.KODY_POS_PERMS = <?= json_encode(['credit' => $canPosCredit, 'return' => $canPosReturn, 'discount' => $canPosDiscount]) ?>;</script>
<script src="js/pos_supermarket.js?v=<?= time() ?>"></script>

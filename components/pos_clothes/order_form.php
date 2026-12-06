<?php
// جلب المخزن الافتراضي
$default_store_id = 1;

if (!empty($rowstg['def_pos_store'])) {
    $default_store_id = $rowstg['def_pos_store'];
} else {
    $resstore = $conn->query("SELECT id FROM `acc_head` WHERE is_stock = 1 AND isdeleted = 0 LIMIT 1;");
    if ($resstore && $resstore->num_rows > 0) {
        $rowstore = $resstore->fetch_assoc();
        $default_store_id = $rowstore['id'];
    }
}
$default_store_id = UserDefaults::get($conn, 'store') ?: $default_store_id;
?>

<form action="do/doadd_invoice_clothes.php" method="post" id="posForm">
    <div class="order-section">
        <div class="order-header">
            <h6 class="mb-0">
                <i class="fas fa-shopping-cart me-2"></i>معلومات الطلب
            </h6>
        </div>
        
        <div class="order-items">
            <input type="hidden" name="pro_tybe" value="9">
            <input type="hidden" name="pro_serial" value="0">
            <input type="hidden" name="pro_id" value="1">
            
            <div class="mb-2">
                <div class="input-group input-group-sm barcode-wrapper" style="border: 2px solid var(--primary-violet); border-radius: 4px; overflow: hidden;">
                    <span class="input-group-text fw-bold barcode-header-span" style="background-color: var(--primary-violet); color: white; border: none;">
                        <i class="fas fa-barcode me-1"></i>باركود
                    </span>
                    <input type="text" class="frst form-control" id="barcodeSearch" placeholder="امسح أو اكتب الباركود..." autocomplete="off" style="border: none;">
                </div>
            </div>
            
            <div class="mb-2">
                <label for="invoicePriceList" class="form-label" style="font-size: 0.75rem;">الفئة السعرية</label>
                <?php
                if (!class_exists('InvoiceProcessor')) {
                    require_once __DIR__ . '/../../classes/InvoiceProcessor.php';
                }
                InvoiceProcessor::echoPriceListSelect($conn, UserDefaults::get($conn, 'price_list') ?: 1, 'form-select form-select-sm', 'font-size: 0.75rem;');
                ?>
            </div>

            <div class="mb-2">
                <div class="btn-group w-100" role="group">
                    <input type="radio" class="btn-check" id="age1" name="age" value="1" checked>
                    <label class="btn btn-outline-secondary btn-sm" for="age1">
                        <i class="fas fa-shopping-bag me-1"></i>بيع
                    </label>
                    
                    <input type="radio" class="btn-check" id="age2" name="age" value="2">
                    <label class="btn btn-outline-secondary btn-sm" for="age2">
                        <i class="fas fa-bookmark me-1"></i>حجز
                    </label>
                    
                    <input type="radio" class="btn-check" id="age3" name="age" value="3">
                    <label class="btn btn-outline-secondary btn-sm" for="age3">
                        <i class="fas fa-truck me-1"></i>توصيل
                    </label>

                    <input type="radio" class="btn-check" id="age4" name="age" value="4">
                    <label class="btn btn-outline-danger btn-sm" for="age4">
                        <i class="fas fa-undo me-1"></i>مردود
                    </label>
                </div>
            </div>

            <div class="row g-1 mb-2">
                <div class="col-4">
                    <label class="form-label" style="font-size: 0.75rem;">التاريخ</label>
                    <input type="date" name="pro_date" class="form-control form-control-sm" value="<?= $posdate ?>" style="font-size: 0.75rem; padding: 0.25rem 0.4rem;">
                </div>
                <div class="col-4">
                    <label class="form-label" style="font-size: 0.75rem;">الموظف</label>
                    <select name="emp_id" class="form-select form-select-sm select2-select" required style="font-size: 0.75rem; padding: 0.25rem 0.4rem;">
                        <?php
                        $resemp = $conn->query("SELECT * FROM `acc_head` WHERE code LIKE '213%' AND code <> '213' AND is_basic = 0 AND isdeleted = 0;");
                        $first_emp = true;
                        while ($rowemp = $resemp->fetch_assoc()) { 
                            $selected = '';
                            if($rowstg['def_pos_employee'] == $rowemp['id']){
                                $selected = "selected";
                            } elseif ($first_emp && empty($rowstg['def_pos_employee'])) {
                                $selected = "selected";
                            }
                            $first_emp = false;
                            if (($selected = UserDefaults::pick($conn, 'emp', $rowemp['id'], $selected, !isset($_GET['edit']))) === null) continue;
                        ?>
                        <option <?= $selected ?> value="<?= $rowemp['id'] ?>"><?= $rowemp['aname'] ?></option>
                        <?php } ?>
                    </select>
                </div>
                <div class="col-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label mb-0" style="font-size: 0.75rem;">العميل</label>
                        <button type="button" class="btn btn-sm btn-primary py-0 px-1" style="font-size: 0.7rem; line-height: 1; min-height: auto;" data-bs-toggle="modal" data-bs-target="#addClientModal" title="إضافة عميل جديد">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                    <select name="acc2_id" id="clientSelect" class="form-select form-select-sm select2-client" required style="font-size: 0.75rem; padding: 0.25rem 0.4rem;">
                        <?php
                        $acc_filter = !empty($rowstg['allow_all_accounts']) ? "(code LIKE '122%' OR code LIKE '211%')" : "code LIKE '122%'";
                        $resclient = $conn->query("SELECT id, code, aname, phone, price_list FROM `acc_head` WHERE $acc_filter AND is_basic = 0 AND isdeleted = 0 ORDER BY aname");
                        $first_client = true;
                        while ($rowclient = $resclient->fetch_assoc()) { 
                            $selected = '';
                            if($rowstg['def_pos_client'] == $rowclient['id']){
                                $selected = "selected";
                            } elseif ($first_client && empty($rowstg['def_pos_client'])) {
                                $selected = "selected";
                            }
                            $first_client = false;
                            if (($selected = UserDefaults::pick($conn, 'client', $rowclient['id'], $selected, !isset($_GET['edit']))) === null) continue;
                            $isSup = (!empty($rowstg['allow_all_accounts']) && strpos((string)$rowclient['code'], '211') === 0);
                            $phone = htmlspecialchars($rowclient['phone'] ?? '');
                            $displayName = htmlspecialchars($rowclient['aname']) . ($isSup ? ' (مورد)' : '');
                        ?>
                        <option <?= $selected ?> value="<?= $rowclient['id'] ?>" data-phone="<?= $phone ?>" data-price-list="<?= max(1, (int) ($rowclient['price_list'] ?? 1)) ?>"><?= $displayName ?><?= $phone ? ' - ' . $phone : '' ?></option>
                        <?php } ?>
                    </select>
                </div>
                <input type="hidden" name="accural_date" value="<?= date('Y-m-d') ?>">
            </div>

            <input type="hidden" name="store_id" value="<?= $default_store_id ?>">
        </div>

        <div class="order-items-list">
            <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                <span class="fw-bold text-muted" style="font-size: 0.85rem;">
                    <i class="fas fa-boxes me-1 text-secondary"></i>عدد الأصناف: <span class="badge" id="itemCount" style="background-color: #64748b !important; color: #fff !important; font-size: 0.85rem;">0</span>
                </span>
                <span class="fw-bold text-muted" style="font-size: 0.85rem;">
                    <i class="fas fa-layer-group me-1" style="color: var(--primary-violet);"></i>العدد الإجمالي: <span class="badge" id="totalQty" style="background-color: var(--primary-violet) !important; color: #fff !important; font-size: 0.85rem;">0</span>
                </span>
            </div>
            <div id="itemData">
                <p class="text-muted text-center" style="font-size: 0.8rem;">لا توجد أصناف</p>
            </div>
        </div>

        <div class="order-footer">
            <div class="mb-2">
                <textarea class="form-control form-control-sm" name="info" rows="1" placeholder="ملاحظات..." style="font-size: 0.75rem;"></textarea>
            </div>

            <div class="row mb-2">
                <div class="col-6 text-center">
                    <small class="text-muted" style="font-size: 0.85rem; font-weight: bold;">الإجمالي</small>
                    <h6 class="mb-0 mt-1" style="color: var(--primary-navy); font-size: 1.35rem; font-weight: 800;" id="total_display">0.00  </h6>
                    <input type="hidden" name="headtotal" id="total" value="0.00">
                    <input name="headplus" type="hidden" value="0">
                </div>
                <div class="col-6 text-center">
                    <small class="text-muted" style="font-size: 0.85rem; font-weight: bold;">الصافي</small>
                    <h6 class="mb-0 mt-1" style="color: var(--primary-violet); font-size: 1.35rem; font-weight: 800;" id="net_display">0.00  </h6>
                    <input type="hidden" name="headnet" id="net_val" value="0">
                    <input type="hidden" name="headdisc" id="discount" value="0">
                </div>
            </div>

            <div class="d-grid gap-1">
                <button type="button" id="payBtn" class="btn btn-violet py-2" data-bs-toggle="modal" data-bs-target="#paymentModal" style="font-size: 1.15rem; font-weight: bold;">
                    <i class="fas fa-money-bill-wave me-1"></i>دفع وحفظ
                    <div style="font-size: 0.95rem; font-weight: bold;" id="total_display_btn">0.00  </div>
                </button>
                <button type="button" class="btn btn-outline-danger py-2" onclick="clearItems();" style="font-size: 0.95rem; font-weight: bold;">
                    <i class="fas fa-eraser me-1"></i>مسح الكل
                </button>
            </div>
        </div>
    </div>
</form>

<!-- مودال إضافة عميل جديد -->
<div class="modal fade" id="addClientModal" tabindex="-1" aria-labelledby="addClientModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background-color: var(--primary-navy); color: white;">
                <h5 class="modal-title" id="addClientModalLabel">
                    <i class="fas fa-user-plus me-2"></i>إضافة عميل جديد
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="ajaxAddClientForm">
                    <div class="mb-3">
                        <label for="ajax_client_name" class="form-label fw-bold" style="font-size: 0.85rem;">اسم العميل <span class="text-danger">*</span></label>
                        <input type="text" class="form-control form-control-sm" id="ajax_client_name" name="name" required placeholder="مثال: محمد أحمد" style="font-size: 0.85rem;">
                    </div>
                    <div class="mb-3">
                        <label for="ajax_client_phone" class="form-label fw-bold" style="font-size: 0.85rem;">الهاتف</label>
                        <input type="text" class="form-control form-control-sm" id="ajax_client_phone" name="phone" placeholder="مثال: 010xxxxxxxx" style="font-size: 0.85rem;">
                    </div>
                    <div class="mb-3">
                        <label for="ajax_client_address" class="form-label fw-bold" style="font-size: 0.85rem;">العنوان</label>
                        <input type="text" class="form-control form-control-sm" id="ajax_client_address" name="address" placeholder="مثال: القاهرة، مصر" style="font-size: 0.85rem;">
                    </div>
                    <div class="mb-3">
                        <label for="ajax_client_price_list" class="form-label fw-bold" style="font-size: 0.85rem;">الفئة السعرية</label>
                        <select class="form-control form-control-sm" id="ajax_client_price_list" name="price_list" style="font-size: 0.85rem;">
                            <?php
                            if (!class_exists('InvoiceProcessor')) {
                                require_once __DIR__ . '/../../classes/InvoiceProcessor.php';
                            }
                            InvoiceProcessor::echoPriceListOptions($conn, 1);
                            ?>
                        </select>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">إلغاء</button>
                <button type="button" class="btn btn-violet btn-sm" id="saveAjaxClientBtn">حفظ العميل</button>
            </div>
        </div>
    </div>
</div>

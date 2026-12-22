<?php include('includes/header.php') ?>
<?php
require_once __DIR__ . '/includes/item_unit_sync.php';
$isEdit = isset($_GET['edit']);
$editId = $isEdit ? (int) $_GET['edit'] : 0;
if ($isEdit && $editId < 1) {
    header('Location: dashboard.php');
    exit;
}
if ($isEdit) {
    $rowitm = $conn->query("SELECT * FROM myitems WHERE id = " . $editId)->fetch_assoc();
    if ($rowitm == null) {
        header('Location: dashboard.php');
        exit;
    }
}

$existingImg = null;
if ($isEdit) {
    $resImg = $conn->query("SELECT iname FROM imgs WHERE itemid = " . $editId . " LIMIT 1");
    if ($resImg && ($rowImg = $resImg->fetch_assoc())) {
        $existingImg = 'uploads/' . $rowImg['iname'];
    }
}

$addItemCssVer = is_file(__DIR__ . '/dist/css/add_item.css')
    ? (string) filemtime(__DIR__ . '/dist/css/add_item.css')
    : '1';
?>
<link rel="stylesheet" href="dist/css/add_item.css?v=<?= htmlspecialchars($addItemCssVer, ENT_QUOTES, 'UTF-8') ?>">
<?php
require_once __DIR__ . '/includes/barcode_design.php';
$unitBarcodeAdd = '0';
if (isset($rowstg) && is_array($rowstg)) {
    $unitBarcodeAdd = (string) (kody_barcode_design_load($rowstg)['unit_barcode_add'] ?? '0');
}
?>
<?php include('includes/navbar.php') ?>
<?php include('includes/sidebar.php') ?>

<div class="content-wrapper add-item-page">
    <section class="content-header py-2">
        <div class="item-page-wrap">
            <div class="row align-items-center">
                <div class="col">
                    <h1 class="m-0 text-dark page-title-compact">
                        <i class="fas fa-<?= $isEdit ? 'pen' : 'plus-circle' ?> text-primary ml-1"></i>
                        <?= $isEdit ? 'تعديل صنف' : 'إضافة صنف' ?>
                    </h1>
                </div>
                <div class="col-auto d-flex align-items-center" style="gap:0.5rem;">
                    <?php if ($isEdit && Can::check('items.add')): ?>
                        <a href="add_item.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus ml-1"></i> صنف جديد
                        </a>
                    <?php endif; ?>
                    <ol class="breadcrumb m-0 bg-transparent p-0 breadcrumb-xs d-none d-lg-flex">
                        <li class="breadcrumb-item"><a href="dashboard.php">الرئيسية</a></li>
                        <li class="breadcrumb-item"><a href="myitems.php">الأصناف</a></li>
                        <li class="breadcrumb-item active"><?= $isEdit ? 'تعديل' : 'إضافة' ?></li>
                    </ol>
                </div>
            </div>
        </div>
    </section>

    <section class="content pt-0">
        <div class="item-page-wrap">

            <?php
            $importReport = (isset($_GET['imported']) && is_array($_SESSION['import_report'] ?? null))
                ? $_SESSION['import_report']
                : null;
            ?>
            <?php if ($importReport): ?>
                <?php
                $importOk = (int) ($importReport['ok'] ?? 0);
                $importFailed = (int) ($importReport['failed'] ?? 0);
                $importErrors = is_array($importReport['errors'] ?? null) ? $importReport['errors'] : [];
                ?>
                <div class="alert alert-info alert-dismissible fade show shadow-sm" role="alert">
                    <button type="button" class="close" data-dismiss="alert" aria-label="إغلاق">&times;</button>
                    <div class="d-flex flex-wrap align-items-center" style="gap:0.75rem;">
                        <span><i class="fas fa-check-circle text-success ml-1"></i> اترفعت: <strong><?= $importOk ?></strong></span>
                        <span><i class="fas fa-times-circle text-danger ml-1"></i> ما اترفعوش: <strong><?= $importFailed ?></strong></span>
                        <?php if ($importErrors !== []): ?>
                            <a href="do/import_errors.php" class="btn btn-sm btn-outline-danger">
                                <i class="fas fa-file-excel"></i> تحميل الأصناف اللي فيها خطأ
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php if ($importErrors !== []): ?>
                        <ul class="mb-0 mt-2">
                            <?php foreach (array_slice($importErrors, 0, 15) as $importError): ?>
                                <li>
                                    <?php if (is_array($importError)): ?>
                                        صف <?= htmlspecialchars((string) ($importError['row'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                        — <?= htmlspecialchars((string) ($importError['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>:
                                        <?= htmlspecialchars((string) ($importError['reason'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars((string) $importError, ENT_QUOTES, 'UTF-8') ?>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                            <?php if (count($importErrors) > 15): ?>
                                <li>و <?= count($importErrors) - 15 ?> صنف آخر في ملف الإكسل.</li>
                            <?php endif; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if (isset($_GET['saved']) && $_GET['saved'] === '1'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                    <button type="button" class="close" data-dismiss="alert" aria-label="إغلاق">&times;</button>
                    <i class="fas fa-check-circle ml-1"></i>
                    تم الحفظ بنجاح.
                </div>
            <?php endif; ?>
            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                    <button type="button" class="close" data-dismiss="alert" aria-label="إغلاق">&times;</button>
                    <i class="fas fa-exclamation-triangle ml-1"></i>
                    <?php
                    $err = isset($_GET['error']) ? $_GET['error'] : '';
                    if ($err === 'duplicate_barcode') {
                        echo 'الباركود مستخدم مسبقاً، يرجى إدخال باركود فريد.';
                    } elseif ($err === 'duplicate_name') {
                        echo 'يوجد صنف بنفس الاسم، اختر اسماً مختلفاً.';
                    } elseif ($err === 'save_failed') {
                        echo 'تعذّر حفظ البيانات. حاول مرة أخرى.';
                    } elseif ($err === 'invalid_image') {
                        echo 'صيغة الصورة غير مسموحة. استخدم jpg أو png أو gif أو jpeg أو webp.';
                    } elseif ($err === 'no_units') {
                        echo 'لا يمكن حفظ صنف بدون وحدات.';
                    } elseif ($err === 'duplicate_unit') {
                        echo 'لا يمكن تكرار نفس الوحدة أو نفس المعامل.';
                    } elseif ($err === 'invalid_unit') {
                        echo 'بيانات الوحدة غير صالحة. اختر وحدة ومعاملاً أكبر من صفر.';
                    } elseif ($err === 'no_base_unit') {
                        echo 'يجب أن يحتوي الصنف على وحدة أساسية واحدة بمعامل 1.';
                    } elseif ($err === 'barcode_length') {
                        echo 'باركود الصنف حتى 25 حرفاً، وباركود الوحدة والباركود الزيادة حتى 20 حرفاً.';
                    } elseif ($err === 'unit_in_use') {
                        echo 'لا يمكن حذف هذه الوحدة أو تغيير معاملها لأنها مستخدمة في فواتير.';
                    } elseif ($err === 'import_type') {
                        echo 'صيغة الملف غير مدعومة. استخدم xlsx أو csv من النموذج.';
                    } elseif ($err === 'import_failed') {
                        echo 'تعذّر سحب الأصناف من الملف.';
                    } else {
                        echo 'حدث خطأ أثناء الحفظ.';
                    }
                    ?>
                </div>
            <?php endif; ?>

            <?php
            $canUseItemForm = $isEdit
                ? Can::any('items.edit', 'items.add')
                : Can::check('items.add');
            ?>
            <?php if ($canUseItemForm): ?>

                <?php if (!$isEdit): ?>
                    <form action="do/doadd_item.php" method="post" enctype="multipart/form-data" id="item-main-form">
                <?php else: ?>
                    <form action="do/doedit_item.php?edit=<?= $editId ?>" method="post" enctype="multipart/form-data" id="item-main-form">
                <?php endif; ?>

                <?php
                if ($isEdit && isset($rowitm['code']) && $rowitm['code'] !== '' && $rowitm['code'] !== null) {
                    $itmid = $rowitm['code'];
                } else {
                    $rowlstitm = $conn->query('SELECT MAX(code) AS max_code FROM myitems')->fetch_assoc();
                    $maxCode = $rowlstitm['max_code'] ?? null;
                    $itmid = $maxCode === null ? 1 : ((int) $maxCode + 1);
                }
                
                // آخر باركود عموماً (أصناف + وحدات + باركودات إضافية) ثم +1
                if ($isEdit) {
                    $newBarcode = $rowitm['barcode'];
                } else {
                    $newBarcode = kody_next_barcode($conn);
                }

                $allUnits = [];
                $resAllUnits = $conn->query('SELECT * FROM myunits ORDER BY id');
                while ($u = $resAllUnits->fetch_assoc()) {
                    $allUnits[] = $u;
                }

                $itemUnitRows = [];
                $extraByUnit = $isEdit ? kody_load_item_extra_barcodes($conn, $editId) : [];
                if (!$isEdit) {
                    $itemUnitRows[] = [
                        'id' => 0,
                        'unit_id' => (int) ($allUnits[0]['id'] ?? 0),
                        'u_val' => '1',
                        'unit_barcode' => (string) $newBarcode,
                        'cost_price' => '0',
                        'price1' => '0',
                        'price2' => '0',
                        'market_price' => '0',
                        'is_cashier' => 0,
                    ];
                } else {
                    $resunt = $conn->query('SELECT * FROM item_units WHERE item_id = ' . $editId . ' ORDER BY id');
                    while ($rowunt = $resunt->fetch_assoc()) {
                        $unitRowId = (int) $rowunt['id'];
                        $itemUnitRows[] = [
                            'id' => $unitRowId,
                            'unit_id' => (int) $rowunt['unit_id'],
                            'u_val' => (string) $rowunt['u_val'],
                            'unit_barcode' => (string) $rowunt['unit_barcode'],
                            'cost_price' => (string) $rowunt['cost_price'],
                            'price1' => (string) $rowunt['price1'],
                            'price2' => (string) $rowunt['price2'],
                            'market_price' => (string) $rowunt['price3'],
                            'is_cashier' => (int) ($rowunt['is_cashier'] ?? 0),
                            'extra_barcodes' => $extraByUnit[$unitRowId] ?? [],
                        ];
                    }
                }
                ?>

                <div class="card modern-card compact-card">
                    <div class="card-body">
                        <div class="item-fields-inline">
                            <div class="ifld ifld-code">
                                <label>كود</label>
                                <input readonly value="<?= htmlspecialchars((string) $itmid, ENT_QUOTES, 'UTF-8') ?>" class="form-control form-control-sm bg-light text-center" type="text" name="code">
                            </div>
                            <div class="ifld ifld-barcode">
                                <label for="barcode">باركود<span class="text-danger">*</span></label>
                                <input id="barcode" required maxlength="25" value="<?= htmlspecialchars((string) $newBarcode, ENT_QUOTES, 'UTF-8') ?>" class="form-control form-control-sm text-center" type="text" name="barcode" data-id="<?= $isEdit ? $editId : 0 ?>">
                                <small class="text-danger d-none" id="barcodeError"></small>
                                <?php
                                require_once __DIR__ . '/includes/scale_barcode.php';
                                $scaleCfgItem = kody_scale_config($rowstg);
                                $nextScaleBarcode = kody_next_scale_barcode($conn, $scaleCfgItem);
                                ?>
                                <?php if ($nextScaleBarcode !== null) { ?>
                                    <button type="button" class="btn btn-link btn-sm p-0" id="useScaleBarcode"
                                            data-barcode="<?= htmlspecialchars($nextScaleBarcode, ENT_QUOTES, 'UTF-8') ?>"
                                            title="مدى الميزان <?= $scaleCfgItem['from'] ?> - <?= $scaleCfgItem['to'] ?>">صنف ميزان</button>
                                    <script>
                                    document.getElementById('useScaleBarcode').addEventListener('click', function () {
                                        var $b = $('#barcode');
                                        $b.val(this.getAttribute('data-barcode')).trigger('input').trigger('keyup');
                                    });
                                    </script>
                                <?php } ?>
                                <?php if ($nextScaleBarcode === null && $scaleCfgItem['enabled']) { ?>
                                    <small class="text-warning d-block">مدى باركودات الميزان مليان</small>
                                <?php } ?>
                            </div>
                            <div class="ifld ifld-name">
                                <label for="iname">الاسم<span class="text-danger">*</span></label>
                                <input id="iname" required class="form-control form-control-sm" type="text" name="iname"
                                       value="<?= $isEdit ? htmlspecialchars($rowitm['iname'], ENT_QUOTES, 'UTF-8') : '' ?>"
                                       placeholder="اسم الصنف" data-id="<?= $isEdit ? $editId : 0 ?>" autofocus>
                                <small class="text-danger d-none" id="inameError"></small>
                            </div>
                            <div class="ifld ifld-name2">
                                <label for="name2">ثاني</label>
                                <input id="name2" class="form-control form-control-sm" type="text" name="name2"
                                       value="<?= $isEdit ? htmlspecialchars((string) ($rowitm['name2'] ?? ''), ENT_QUOTES, 'UTF-8') : '' ?>">
                            </div>
                            <div class="ifld ifld-group">
                                <label for="group1">مجموعة</label>
                                <select id="group1" name="group1" class="form-control form-control-sm select2-item">
                                    <option value="">—</option>
                                    <?php
                                    $resgroup1 = $conn->query('SELECT * FROM item_group WHERE isdeleted = 0');
                                    while ($rowgroup1 = $resgroup1->fetch_assoc()) { ?>
                                        <option value="<?= (int) $rowgroup1['id'] ?>" <?= ($isEdit && (int) $rowgroup1['id'] === (int) $rowitm['group1']) ? 'selected' : '' ?>><?= htmlspecialchars($rowgroup1['gname'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="ifld ifld-group">
                                <label for="group2">تصنيف</label>
                                <select id="group2" name="group2" class="form-control form-control-sm select2-item">
                                    <option value="">—</option>
                                    <?php
                                    $resgroup2 = $conn->query('SELECT * FROM item_group2 WHERE isdeleted = 0');
                                    while ($rowgroup2 = $resgroup2->fetch_assoc()) { ?>
                                        <option value="<?= (int) $rowgroup2['id'] ?>" <?= ($isEdit && (int) $rowgroup2['id'] === (int) $rowitm['group2']) ? 'selected' : '' ?>><?= htmlspecialchars($rowgroup2['gname'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="ifld ifld-info">
                                <label for="info">ملاحظات</label>
                                <input id="info" class="form-control form-control-sm" type="text" name="info"
                                       value="<?= $isEdit ? htmlspecialchars((string) ($rowitm['info'] ?? ''), ENT_QUOTES, 'UTF-8') : '' ?>">
                            </div>
                            <div class="ifld ifld-img" id="itemImagePanel">
                                <div class="item-thumb" id="itemImagePreview">
                                    <?php if ($existingImg): ?>
                                        <img src="<?= htmlspecialchars($existingImg, ENT_QUOTES, 'UTF-8') ?>" alt="" id="itemPreviewImg" onerror="this.style.display='none';">
                                    <?php else: ?>
                                        <span class="thumb-empty" id="itemImagePlaceholder"><i class="fas fa-image"></i></span>
                                        <img src="" alt="" id="itemPreviewImg" class="d-none">
                                    <?php endif; ?>
                                </div>
                                <label for="imgs" class="btn-img-pick" title="اختر صورة"><i class="fas fa-camera"></i></label>
                                <input type="file" name="imgs[]" class="d-none" id="imgs" multiple accept="image/*,.jpg,.jpeg,.png,.gif,.webp">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card modern-card units-card mt-2">
                    <div class="card-header card-header-compact d-flex align-items-center justify-content-between">
                        <span class="card-title-compact"><i class="fas fa-layer-group ml-1"></i> الوحدات والأسعار</span>
                        <button type="button" id="addUnit" class="btn btn-xs btn-primary py-0">
                            <i class="fas fa-plus"></i> وحدة
                        </button>
                    </div>
                    <div class="card-body p-0">
                        <div class="units-table-wrap">
                            <table class="table table-sm table-bordered mb-0 units-table text-center">
                                <colgroup>
                                    <col class="c-unit"><col class="c-val"><col class="c-bc">
                                    <col class="c-price"><col class="c-price"><col class="c-price"><col class="c-price">
                                    <col class="c-cashier"><col class="c-del">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>وحدة</th>
                                        <th>المعامل</th>
                                        <th>باركود</th>
                                        <th>التكلفة</th>
                                        <th>قطاعي</th>
                                        <th>جملة</th>
                                        <th>السوق</th>
                                        <th title="وحدة كاشير"><i class="fas fa-cash-register"></i></th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody id="unitsContainer">
                                <?php
                                $baseUnitIndex = 0;
                                foreach ($itemUnitRows as $baseIdx => $baseRow) {
                                    if (abs((float) $baseRow['u_val'] - 1) < 0.0001) {
                                        $baseUnitIndex = $baseIdx;
                                        break;
                                    }
                                }
                                foreach ($itemUnitRows as $unitIdx => $unitRow) {
                                    $isBaseUnit = $unitIdx === $baseUnitIndex;
                                ?>
                                    <tr class="urow<?= $isBaseUnit ? ' urow-base' : '' ?>">
                                        <td>
                                            <input type="hidden" name="iu_id[]" value="<?= (int) ($unitRow['id'] ?? 0) ?>">
                                            <select name="unit_id[]" class="form-control form-control-sm">
                                                <?php foreach ($allUnits as $rowunit) { ?>
                                                    <option <?= ((int) $rowunit['id'] === (int) $unitRow['unit_id']) ? 'selected' : '' ?> value="<?= (int) $rowunit['id'] ?>"><?= htmlspecialchars($rowunit['uname'], ENT_QUOTES, 'UTF-8') ?></option>
                                                <?php } ?>
                                            </select>
                                        </td>
                                        <td>
                                            <input class="form-control form-control-sm text-center" type="number" name="u_val[]"
                                                   value="<?= htmlspecialchars($unitRow['u_val'], ENT_QUOTES, 'UTF-8') ?>" step="0.001"
                                                   <?= $isBaseUnit ? 'readonly' : '' ?>>
                                        </td>
                                        <td>
                                            <?php
                                            $extraList = is_array($unitRow['extra_barcodes'] ?? null) ? $unitRow['extra_barcodes'] : [];
                                            $extraJson = htmlspecialchars(json_encode(array_values($extraList), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                                            $extraCount = count($extraList);
                                            $extraLabel = $extraCount > 0 ? ('باركودات زيادة للوحدة (' . $extraCount . ')') : 'باركودات زيادة للوحدة';
                                            ?>
                                            <div class="unit-bc-cell">
                                                <input class="form-control form-control-sm unit-barcode-input" type="text" name="unit_barcode[]" maxlength="20"
                                                       dir="ltr" value="<?= htmlspecialchars($unitRow['unit_barcode'], ENT_QUOTES, 'UTF-8') ?>"
                                                       data-id="<?= $isEdit ? $editId : 0 ?>">
                                                <button type="button" class="btn btn-xs btn-outline-secondary unit-extra-bc-btn<?= $extraCount > 0 ? ' has-extras' : '' ?>" title="<?= htmlspecialchars($extraLabel, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($extraLabel, ENT_QUOTES, 'UTF-8') ?>">
                                                    <i class="fas fa-barcode"></i>
                                                    <span class="unit-extra-bc-count<?= $extraCount > 0 ? '' : ' d-none' ?>"><?= $extraCount ?></span>
                                                </button>
                                            </div>
                                            <input type="hidden" name="unit_extra_barcodes[]" class="unit-extra-barcodes" value="<?= $extraJson ?>">
                                            <small class="text-danger d-none unit-barcode-error" style="font-size:0.85rem;">مستخدم</small>
                                        </td>
                                        <td><input type="number" name="cost_price[]" class="form-control form-control-sm" value="<?= htmlspecialchars($unitRow['cost_price'], ENT_QUOTES, 'UTF-8') ?>" step="0.001" min="0"></td>
                                        <td><input type="number" name="price1[]" class="form-control form-control-sm" value="<?= htmlspecialchars($unitRow['price1'], ENT_QUOTES, 'UTF-8') ?>" step="0.001" min="0"></td>
                                        <td><input type="number" name="price2[]" class="form-control form-control-sm" value="<?= htmlspecialchars($unitRow['price2'], ENT_QUOTES, 'UTF-8') ?>" step="0.001" min="0"></td>
                                        <td><input type="number" name="market_price[]" class="form-control form-control-sm" value="<?= htmlspecialchars($unitRow['market_price'], ENT_QUOTES, 'UTF-8') ?>" step="0.001" min="0"></td>
                                        <td class="text-center align-middle unit-cashier-cell">
                                            <input type="hidden" name="is_cashier[]" class="unit-is-cashier-val" value="<?= !empty($unitRow['is_cashier']) ? '1' : '0' ?>">
                                            <label class="unit-cashier-check mb-0" title="وحدة كاشير">
                                                <input type="checkbox" class="unit-is-cashier" value="1" <?= !empty($unitRow['is_cashier']) ? 'checked' : '' ?>>
                                                <i class="fas fa-cash-register"></i>
                                            </label>
                                        </td>
                                        <td class="text-center align-middle p-0">
                                            <button type="button" class="btn btn-link btn-del-row deleteRow" title="حذف"><i class="fas fa-times text-danger"></i></button>
                                        </td>
                                    </tr>
                                <?php } ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="units-tip mb-0" title="السطر الأول = الوحدة الأساسية"><i class="fas fa-info-circle ml-1"></i> الأسعار تُحسب تلقائياً حسب المعامل<?php if ($unitBarcodeAdd !== '' && $unitBarcodeAdd !== '0'): ?>، وباركود الوحدة الثانية = باركود الأولى + <?= htmlspecialchars($unitBarcodeAdd, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></p>
                        <div class="px-2 py-2 border-top d-flex align-items-center flex-wrap" style="gap:.75rem;">
                            <div class="custom-control custom-checkbox mb-0">
                                <input type="checkbox" class="custom-control-input" id="is_assembly" name="is_assembly" value="1" <?= ($isEdit && !empty($rowitm['is_assembly'])) ? 'checked' : '' ?>>
                                <label class="custom-control-label" for="is_assembly">صنف مجمع</label>
                            </div>
                            <?php if ($isEdit) { ?>
                                <a href="item_recipe.php?id=<?= $editId ?>">وصفة التصنيع</a>
                            <?php } else { ?>
                                <small class="text-muted">بعد الحفظ افتح الوصفة من تعديل الصنف</small>
                            <?php } ?>
                        </div>
                    </div>
                    <div class="item-form-actions is-sticky">
                        <div class="d-flex align-items-center flex-wrap" style="gap:0.3rem;">
                            <a href="myitems.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-right"></i> رجوع</a>
                            <?php if (!$isEdit): ?>
                            <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#importItemsModal">
                                <i class="fas fa-file-excel"></i> سحب الاصناف
                            </button>
                            <a href="do/items_template.php" class="btn btn-outline-success btn-sm">
                                <i class="fas fa-download"></i> تحميل النموذج
                            </a>
                            <?php endif; ?>
                            <small class="text-muted d-none d-md-inline">F2</small>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm btn-save-item">
                            <i class="fas fa-save ml-1"></i> <?= $isEdit ? 'تحديث' : 'حفظ' ?>
                        </button>
                    </div>
                </div>

                </form>

                <div class="modal fade" id="unitExtraBarcodesModal" tabindex="-1" role="dialog" aria-labelledby="unitExtraBarcodesModalTitle" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header py-2">
                                <h5 class="modal-title" id="unitExtraBarcodesModalTitle">باركودات زيادة للوحدة</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="إغلاق">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                            <div class="modal-body py-3">
                                <p class="mb-2 small text-muted" id="unitExtraBarcodesUnitName"></p>
                                <div class="input-group input-group-sm mb-2">
                                    <input type="text" class="form-control" id="unitExtraBarcodeInput" maxlength="20" placeholder="باركود زيادة" autocomplete="off">
                                    <div class="input-group-append">
                                        <button type="button" class="btn btn-primary" id="unitExtraBarcodeAdd">إضافة</button>
                                    </div>
                                </div>
                                <small class="text-danger d-none" id="unitExtraBarcodeError"></small>
                                <ul class="list-group list-group-flush unit-extra-bc-list" id="unitExtraBarcodesList"></ul>
                                <small class="text-muted d-block mt-2">الحفظ النهائي يتم مع حفظ الصنف.</small>
                            </div>
                            <div class="modal-footer py-2">
                                <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">إلغاء</button>
                                <button type="button" class="btn btn-primary btn-sm" id="unitExtraBarcodesSave">
                                    <i class="fas fa-save ml-1"></i> حفظ
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!$isEdit): ?>
                <div class="modal fade" id="importItemsModal" tabindex="-1" role="dialog" aria-labelledby="importItemsModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-sm" role="document">
                        <div class="modal-content">
                            <form action="do/uploaditems.php" method="post" enctype="multipart/form-data" id="import-items-form">
                                <div class="modal-header py-2">
                                    <h5 class="modal-title" id="importItemsModalLabel">
                                        <i class="fas fa-file-excel text-success ml-1"></i> استيراد أصناف
                                    </h5>
                                    <button type="button" class="close" data-dismiss="modal" aria-label="إغلاق">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                                <div class="modal-body py-3">
                                    <label for="excel-file" class="lbl-sm d-block mb-1">ملف Excel</label>
                                    <div class="custom-file custom-file-sm">
                                        <input type="file" class="custom-file-input" name="file" id="excel-file" required accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv">
                                        <label class="custom-file-label" for="excel-file" data-browse="استعراض">اختر ملف</label>
                                    </div>
                                    <small class="text-muted d-block mt-2">xlsx أو csv بنفس أعمدة النموذج</small>
                                    <a href="do/items_template.php" class="btn btn-outline-success btn-sm btn-block mt-2">
                                        <i class="fas fa-download ml-1"></i> تحميل النموذج
                                    </a>
                                </div>
                                <div class="modal-footer py-2">
                                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">إلغاء</button>
                                    <button type="submit" class="btn btn-info btn-sm">
                                        <i class="fas fa-upload ml-1"></i> رفع واستيراد
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            <?php else: ?>
                <div class="card card-outline card-danger shadow-sm">
                    <div class="card-body text-center py-5">
                        <i class="fas fa-ban fa-3x text-danger mb-3"></i>
                        <h4>ليس لديك صلاحية</h4>
                        <p class="text-muted mb-0">لا يمكنك إضافة أو تعديل الأصناف. راجع مدير النظام.</p>
                        <a href="dashboard.php" class="btn btn-primary mt-3">الرئيسية</a>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </section>
</div>

<script>window.kodyUnitBarcodeAdd = <?= json_encode($unitBarcodeAdd, JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="js/additem.js?v=<?= (int) (@filemtime(__DIR__ . '/js/additem.js') ?: time()) ?>"></script>
<?php include('includes/footer.php') ?>

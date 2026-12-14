<?php include('includes/header.php') ?>
<?php require_once __DIR__ . '/includes/item_unit_sync.php'; ?>
<?php include('includes/navbar.php') ?>
<?php include('includes/sidebar.php') ?>

<style>
    .price-col-active { background: #fff7ed; }
    #msg{
        display: none;
        position: absolute;
        bottom: 20px;
        left: 20px;
        width: 350px;
        height: 70px;
        padding: 20px;
        font-size: 25px;
        background: #00000080;
        color: white;
        text-align: center;
        line-height: 30px;
        z-index: 1000;
        
    }
</style>
<div id="msg" class="btn btn-xl btn-light border"></div>

<div class="content-wrapper">
    <section class="content-header">
        <div class="container-fluid">
            <div class="card">

            <?php
                $q = isset($_GET['q']) ? $_GET['q'] : '';
                $isAll = ($q === 'all');
                $search = isset($_GET['search']) ? trim((string) $_GET['search']) : '';
                $groupFilter = isset($_GET['group']) ? (int) $_GET['group'] : 0;
                $filtersOpen = ($search !== '' || $groupFilter > 0);

                $invListParams = ['q' => $isAll ? 'all' : $q];
                if (!$isAll && isset($_GET['h'])) {
                    $invListParams['h'] = (string) $_GET['h'];
                }
                if ($search !== '') {
                    $invListParams['search'] = $search;
                }
                if ($groupFilter > 0) {
                    $invListParams['group'] = $groupFilter;
                }

                if (!$isAll) {
                    // الوضع الأصلي: فاتورة محددة بـ hash
                    if (!(isset($_GET['q']) && isset($_GET['h']))) {
                        echo $userErrorMassage;
                    } else {
                        $id   = $_GET['q'];
                        $hash = md5($id);
                        $h    = $_GET['h'];
                        if ($hash != $h) {
                            echo $userErrorMassage;
                        } else {
                            $resop = $conn->query("SELECT * FROM fat_details WHERE fatid = " . (int)$id . " AND isdeleted = 0");
                        }
                    }
                }

                if ($isAll || isset($resop)):
                    // بناء مصفوفة الصفوف
                    $rows = [];
                    if ($isAll) {
                        $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
                        $limit = 500;
                        $offset = ($page - 1) * $limit;

                        $where = 'm.isdeleted = 0';
                        $types = '';
                        $params = [];
                        if ($groupFilter > 0) {
                            $where .= ' AND m.group1 = ?';
                            $types .= 'i';
                            $params[] = $groupFilter;
                        }
                        if ($search !== '') {
                            $like = '%' . $search . '%';
                            $extraSql = kody_barcodes_unit_ready($conn)
                                ? ' OR EXISTS (SELECT 1 FROM barcodes xb WHERE xb.item_id = m.id AND COALESCE(xb.isdeleted, 0) = 0 AND xb.barcode LIKE ?)'
                                : '';
                            $where .= ' AND (m.iname LIKE ? OR m.barcode LIKE ? OR m.code LIKE ? OR EXISTS (SELECT 1 FROM item_units iu WHERE iu.item_id = m.id AND iu.unit_barcode LIKE ?)' . $extraSql . ')';
                            $types .= 'ssss';
                            $params[] = $like;
                            $params[] = $like;
                            $params[] = $like;
                            $params[] = $like;
                            if ($extraSql !== '') {
                                $types .= 's';
                                $params[] = $like;
                            }
                        }

                        $bindFilter = function ($stmt) use ($types, &$params) {
                            if ($types === '') {
                                return;
                            }
                            $stmt->bind_param($types, ...$params);
                        };

                        $stmtCount = $conn->prepare("SELECT COUNT(*) AS cnt FROM myitems m WHERE $where");
                        $bindFilter($stmtCount);
                        $stmtCount->execute();
                        $totalRow = $stmtCount->get_result()->fetch_assoc();
                        $totalPages = (int) ceil(((int) $totalRow['cnt']) / $limit);
                        if ($totalPages > 0 && $page > $totalPages) {
                            $page = $totalPages;
                            $offset = ($page - 1) * $limit;
                        }

                        $stmtAll = $conn->prepare("SELECT m.* FROM myitems m WHERE $where ORDER BY m.id DESC LIMIT ? OFFSET ?");
                        $listTypes = $types . 'ii';
                        $listParams = $params;
                        $listParams[] = $limit;
                        $listParams[] = $offset;
                        $stmtAll->bind_param($listTypes, ...$listParams);
                        $stmtAll->execute();
                        $resAll = $stmtAll->get_result();
                        while ($r = $resAll->fetch_assoc()) {
                            $rows[] = ['item' => $r, 'qty_in' => 1];
                        }
                    } else {
                        while ($rowop = $resop->fetch_assoc()) {
                            $itm  = (int)$rowop['item_id'];
                            $res2 = $conn->query("SELECT * FROM myitems WHERE id = $itm");
                            $r2   = $res2->fetch_assoc();
                            if (!$r2) {
                                continue;
                            }
                            if ($groupFilter > 0 && (int) $r2['group1'] !== $groupFilter) {
                                continue;
                            }
                            if ($search !== '') {
                                $rowunt = $conn->query("SELECT unit_barcode FROM item_units WHERE item_id = $itm LIMIT 1")->fetch_assoc();
                                $dispCode = !empty($rowunt['unit_barcode']) ? $rowunt['unit_barcode'] : $r2['barcode'];
                                $hay = $r2['iname'] . ' ' . $r2['barcode'] . ' ' . ($r2['code'] ?? '') . ' ' . $dispCode;
                                $found = function_exists('mb_stripos')
                                    ? mb_stripos($hay, $search, 0, 'UTF-8') !== false
                                    : stripos($hay, $search) !== false;
                                if (!$found) {
                                    continue;
                                }
                            }
                            // أوامر/مستند باركود: الكمية في doc_qty لأن qty_in = 0 (بلا حركة مخزون)
                            $labelQty = (float) ($rowop['qty_in'] ?? 0);
                            if ($labelQty <= 0) {
                                $labelQty = (float) ($rowop['doc_qty'] ?? 0);
                            }
                            if ($labelQty <= 0) {
                                $labelQty = 1;
                            }
                            $rows[] = ['item' => $r2, 'qty_in' => $labelQty];
                        }
                    }
            ?>

                <?php
                    if (!class_exists('InvoiceProcessor')) {
                        require_once __DIR__ . '/classes/InvoiceProcessor.php';
                    }
                    $opPriceLists = InvoiceProcessor::priceLists($conn);
                    $invPriceCols = [];
                    foreach ($opPriceLists as $plist) {
                        $plistId = (int) $plist['id'];
                        if ($plistId >= 1 && $plistId <= 3) {
                            $invPriceCols[$plistId] = (string) $plist['pname'];
                        }
                    }
                    if (!$invPriceCols) {
                        $invPriceCols = [1 => 'سعر 1', 2 => 'سعر 2', 3 => 'سعر 3'];
                    }
                    ksort($invPriceCols);
                ?>
                <div class="card-header d-flex align-items-center gap-3 flex-wrap justify-content-between">
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <h3 class="mb-0"><?= $isAll ? 'كل الأصناف' : 'العمليات علي الفاتورة' ?></h3>
                        <div style="min-width: 160px;">
                            <label for="printPriceSource" class="small text-muted mb-0 d-block">سعر الطباعة</label>
                            <select id="printPriceSource" class="form-control form-control-sm mb-2">
                                <?php foreach ($invPriceCols as $plistId => $plistName): ?>
                                    <option value="price<?= (int) $plistId ?>"><?= htmlspecialchars($plistName, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="invPriceList" class="small text-muted mb-0 d-block">الفئة السعرية</label>
                            <select id="invPriceList" class="form-control form-control-sm">
                                <?php foreach ($invPriceCols as $plistId => $plistName): ?>
                                    <option value="<?= (int) $plistId ?>"><?= htmlspecialchars($plistName, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn-sm btn-outline-info btn-toggle-panel" type="button" data-target="#filtersPanel">
                            <i class="fas fa-filter"></i> فلاتر
                        </button>
                        <button class="btn btn-sm btn-outline-primary btn-toggle-panel" type="button" data-target="#bulkPricingPanel">
                            <i class="fas fa-tags"></i> تسعير مجمع
                        </button>
                    </div>
                </div>
                
                <div id="filtersPanel"<?= $filtersOpen ? '' : ' style="display: none;"' ?>>
                    <form method="get" action="inv_operations.php" id="invFiltersForm" class="card-body border-bottom bg-light">
                        <?php foreach ($invListParams as $paramKey => $paramVal):
                            if ($paramKey === 'search' || $paramKey === 'group') {
                                continue;
                            }
                        ?>
                            <input type="hidden" name="<?= htmlspecialchars($paramKey, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string) $paramVal, ENT_QUOTES, 'UTF-8') ?>">
                        <?php endforeach; ?>
                        <div class="row align-items-end">
                            <div class="col-md-4 mb-2">
                                <label class="small text-muted mb-1" for="inv-search">بحث</label>
                                <input type="text" name="search" id="inv-search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" class="form-control form-control-sm" placeholder="بحث باسم الصنف أو الباركود...">
                            </div>
                            <div class="col-md-4 mb-2">
                                <label class="small text-muted mb-1" for="inv-group-filter">المجموعة</label>
                                <select name="group" id="inv-group-filter" class="form-control form-control-sm">
                                    <option value="">-- كل المجموعات --</option>
                                    <?php
                                    $resgroup = $conn->query('SELECT * FROM item_group WHERE isdeleted = 0');
                                    while ($rowgroup = $resgroup->fetch_assoc()) {
                                        $gid = (int) $rowgroup['id'];
                                        $sel = ($gid === $groupFilter) ? ' selected' : '';
                                        echo '<option value="' . $gid . '"' . $sel . '>' . htmlspecialchars($rowgroup['gname'], ENT_QUOTES) . '</option>';
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <button type="submit" class="btn btn-sm btn-primary">بحث</button>
                                <a class="btn btn-sm btn-outline-secondary" href="?<?= htmlspecialchars(http_build_query(array_diff_key($invListParams, ['search' => 1, 'group' => 1])), ENT_QUOTES, 'UTF-8') ?>">مسح</a>
                            </div>
                        </div>
                    </form>
                </div>

                <div style="display: none;" id="bulkPricingPanel">
                    <div class="card-body border-bottom bg-light">
                        <div class="row align-items-end">
                            <div class="col-md-2 mb-2">
                                <label class="small text-muted mb-1">السعر المرجعي</label>
                                <select id="bp-base-price" class="form-control form-control-sm">
                                    <option value="last_price">سعر الشراء الأخير</option>
                                    <option value="cost_price">سعر الشراء المتوسط</option>
                                    <?php foreach ($opPriceLists as $plist):
                                        $plistId = (int) $plist['id'];
                                        if ($plistId < 1 || $plistId > 3) {
                                            continue;
                                        }
                                        $baseField = $plistId === 2 ? 'price2' : ($plistId === 3 ? 'price3' : 'price1');
                                    ?>
                                        <option value="<?= $baseField ?>"><?= htmlspecialchars($plist['pname'], ENT_QUOTES, 'UTF-8') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 mb-2">
                                <label class="small text-muted mb-1">سعر النتيجة</label>
                                <select id="bp-target-price" class="form-control form-control-sm">
                                    <option value="price1">قطاعي</option>
                                </select>
                            </div>
                            <div class="col-md-2 mb-2">
                                <label class="small text-muted mb-1">طريقة التسعير</label>
                                <select id="bp-method" class="form-control form-control-sm">
                                    <option value="percent">نسبة مئوية (%)</option>
                                    <option value="value">قيمة ثابتة</option>
                                </select>
                            </div>
                            <div class="col-md-2 mb-2">
                                <label class="small text-muted mb-1">القيمة المضافة</label>
                                <input type="number" id="bp-amount" class="form-control form-control-sm" step="0.01" value="0">
                            </div>
                            <div class="col-md-4 mb-2">
                                <button type="button" id="btn-bp-apply" class="btn btn-sm btn-primary"><i class="fas fa-calculator"></i> تطبيق</button>
                                <button type="button" id="btn-bp-confirm" class="btn btn-sm btn-success"><i class="fas fa-save"></i> تأكيد وحفظ</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                    <form action="print/br2538.php" method="post" target="_blank" id="barcodePrintForm">
    <input type="hidden" name="print_price_source" id="printPriceSourceField" value="price1">
    <div class="mb-2"><button type="submit" class="btn btn-success btn-sm">طباعة الباركود</button></div>
    <table class="font-thin table table-hover table-bordered table-sm" id="inv-table">
        <thead>
            <tr>
                <th>#</th>
                <th>كود الصنف</th>
                <th>barcode</th>
                <th>اسم الصنف</th>
                <th>سعر الشراء الاخير</th>
                <th>سعر الشراء المتوسط</th>
                <?php foreach ($invPriceCols as $plistId => $plistName): ?>
                <th class="price-head" data-field="price<?= (int) $plistId ?>">
                    <?= htmlspecialchars($plistName, ENT_QUOTES, 'UTF-8') ?>
                    <span class="text-slate-500 font-thin text-sm">(قابل للتغيير)</span>
                    <span class="print-mark text-success small" style="display:none">للطباعة</span>
                </th>
                <?php endforeach; ?>
                <th>الكمية</th>
                <th>العدد المطلوب طباعته</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $x => $row):
                $rowop2 = $row['item'];
                $iid    = (int)$rowop2['id'];
                $rowunt = $conn->query("SELECT unit_barcode FROM item_units WHERE item_id = $iid LIMIT 1")->fetch_assoc();
                $dispCode = !empty($rowunt['unit_barcode']) ? $rowunt['unit_barcode'] : $rowop2['barcode'];
                $searchVal = strtolower($rowop2['iname'] . ' ' . $rowop2['barcode'] . ' ' . $dispCode);
                $sell1 = (float) $rowop2['price1'];
                $sell2 = (float) ($rowop2['price2'] ?? 0);
                $sell3 = (float) ($rowop2['price3'] ?? 0);
                if ($sell3 <= 0) {
                    $sell3 = (float) ($rowop2['market_price'] ?? 0);
                }
            ?>
            <tr id="item-<?= $iid ?>" class="inv-row" data-search="<?= htmlspecialchars($searchVal, ENT_QUOTES) ?>" data-group="<?= (int)$rowop2['group1'] ?>" data-item-id="<?= $iid ?>" data-price1="<?= $sell1 ?>" data-price2="<?= $sell2 ?>" data-price3="<?= $sell3 ?>">
                <th><?= $x + 1 ?></th>
                <th><input readonly type="text" value="<?= htmlspecialchars($dispCode) ?>" name="code[]" class="form-control form-control-sm border-0 bg-transparent"></th>
                <th><input readonly type="text" value="<?= htmlspecialchars($rowop2['barcode']) ?>" name="barcode[]" class="form-control form-control-sm border-0 bg-transparent"></th>
                <th><input readonly type="text" value="<?= htmlspecialchars($rowop2['iname']) ?>" name="iname[]" class="form-control form-control-sm border-0 bg-transparent"></th>
                <th><input readonly type="text" value="<?= (float)$rowop2['last_price'] ?>" name="last_price[]" class="form-control form-control-sm border-0 bg-transparent base-last-price"></th>
                <th><input readonly type="text" value="<?= (float)$rowop2['cost_price'] ?>" name="cost_price[]" class="form-control form-control-sm border-0 bg-transparent base-cost-price"></th>
                <?php
                  $sellVals = ['price1' => $sell1, 'price2' => $sell2, 'price3' => $sell3];
                  foreach ($invPriceCols as $plistId => $plistName):
                    $field = 'price' . (int) $plistId;
                ?>
                <th>
                  <input type="number" step="0.01" value="<?= $sellVals[$field] ?>" data-field="<?= $field ?>" onchange="updatePrice(<?= $iid ?>, this)" class="form-control form-control-sm price price-col">
                </th>
                <?php endforeach; ?>
                <th>
                  <input readonly type="text" value="<?= (float)$rowop2['itmqty'] ?>" class="form-control form-control-sm border-0 bg-transparent text-center">
                  <input type="hidden" name="price[]" class="print-price" value="<?= $sell1 ?>">
                  <input type="hidden" name="plist1[]" class="plist-price1" value="<?= $sell1 ?>">
                  <input type="hidden" name="plist2[]" class="plist-price2" value="<?= $sell2 ?>">
                  <input type="hidden" name="plist3[]" class="plist-price3" value="<?= $sell3 ?>">
                </th>
                <th><input type="number" value="<?= $isAll ? 0 : (int)$row['qty_in'] ?>" name="qty[]" class="form-control form-control-sm"></th>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</form>

<?php if ($isAll && isset($totalPages) && $totalPages > 1): ?>
    <nav aria-label="Page navigation" class="mt-3">
      <ul class="pagination justify-content-center flex-wrap">
        <?php
          $invPageHref = function ($pageNum) use ($invListParams) {
              $params = $invListParams;
              $params['page'] = $pageNum;
              return '?' . htmlspecialchars(http_build_query($params), ENT_QUOTES, 'UTF-8');
          };
        ?>
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= $invPageHref($page - 1) ?>">السابق</a>
        </li>
        
        <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
            <li class="page-item <?= ($p == $page) ? 'active' : '' ?>">
              <a class="page-link" href="<?= $invPageHref($p) ?>"><?= $p ?></a>
            </li>
        <?php endfor; ?>
        
        <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= $invPageHref($page + 1) ?>">التالي</a>
        </li>
      </ul>
    </nav>
<?php endif; ?>

                    </div>
                </div>

                <?php endif; ?>



            
        </div>
    </section>
</div>
<?php include('includes/footer.php') ?>


<script>
    function invPriceField() {
        var id = parseInt($('#invPriceList').val(), 10) || 1;
        if (id === 2) return 'price2';
        if (id === 3) return 'price3';
        return 'price1';
    }

    function updatePrice(itemId, input) {
    var field = $(input).data('field') || invPriceField();
    var newPrice = $(input).val();
    var row = $('#item-' + itemId);
    row.data(field, parseFloat(newPrice) || 0);
    row.find('.plist-' + field).val(newPrice);
    $.ajax({
        url: 'js/ajax/update_price.php',
        method: 'POST',
        data: { id: itemId, price: newPrice, field: field },
        success: function(response) {
            console.log('Price updated successfully');
            $('#msg').html("تم تغيير السعر بنجاح").show();
            setTimeout(function() {
            $('#msg').hide();}, 3000);
        },
        error: function(xhr, status, error) {
            console.error('Error updating price:', error);
        }
    });
}
$(document).ready(function() {
    $('.btn-toggle-panel').on('click', function() {
        var target = $(this).data('target');
        $(target).slideToggle();
    });

    function syncPrintMarks() {
        var src = $('#printPriceSource').val() || 'price1';
        $('#printPriceSourceField').val(src);
        $('#inv-table .print-mark').hide();
        $('#inv-table .price-head[data-field="' + src + '"] .print-mark').show();
    }

    function syncRowPrices($row) {
        $row.find('.price-col').each(function() {
            var field = $(this).data('field');
            var value = $(this).val();
            $row.find('.plist-' + field).val(value);
            $row.data(field, parseFloat(value) || 0);
        });
        var src = $('#printPriceSource').val() || 'price1';
        $row.find('.print-price').val($row.find('.price-col[data-field="' + src + '"]').val());
    }

    function markActivePrice() {
        var field = invPriceField();
        $('#inv-table .price-col, #inv-table .price-head').removeClass('price-col-active');
        $('#inv-table .price-col[data-field="' + field + '"], #inv-table .price-head[data-field="' + field + '"]').addClass('price-col-active');
    }

    $('.price-col').on('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            var field = $(this).data('field');
            var nextRow = $(this).closest('tr').next('tr');
            if (nextRow.length) {
                nextRow.find('.price-col[data-field="' + field + '"]').focus();
            }
        }
    });

    $('#printPriceSource').on('change', syncPrintMarks);
    $('#barcodePrintForm').on('submit', function() {
        syncPrintMarks();
        $('#inv-table tbody tr.inv-row').each(function() {
            syncRowPrices($(this));
        });
    });
    syncPrintMarks();
    markActivePrice();
    $('#bp-target-price option').text($('#invPriceList option:selected').text());

    $('#invFiltersForm').on('submit', function() {
        $(this).find('[name="search"], [name="group"]').each(function() {
            if ($(this).val() === '') {
                $(this).prop('disabled', true);
            }
        });
    });
    $('#inv-group-filter').on('change', function() {
        $('#invFiltersForm').trigger('submit');
    });
    $('#bp-amount').on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#btn-bp-apply').click();
        }
    });

    $('#invPriceList').on('change', function() {
        var label = $(this).find('option:selected').text();
        $('#bp-target-price option').text(label);
        markActivePrice();
    });

    // Bulk Pricing Logic
    $('#btn-bp-apply').on('click', function() {
        var basePriceField = $('#bp-base-price').val();
        var method = $('#bp-method').val();
        var amount = parseFloat($('#bp-amount').val()) || 0;

        $('#inv-table tbody tr.inv-row:visible').each(function() {
            var baseVal = 0;
            if (basePriceField === 'last_price') {
                baseVal = parseFloat($(this).find('.base-last-price').val()) || 0;
            } else if (basePriceField === 'cost_price') {
                baseVal = parseFloat($(this).find('.base-cost-price').val()) || 0;
            } else {
                baseVal = parseFloat($(this).find('.price-col[data-field="' + basePriceField + '"]').val()) || 0;
            }
            var newPrice = baseVal;
            
            if (method === 'percent') {
                newPrice = baseVal + (baseVal * (amount / 100));
            } else {
                newPrice = baseVal + amount;
            }
            
            var targetField = invPriceField();
            $(this).find('.price-col[data-field="' + targetField + '"]').val(newPrice.toFixed(2));
            $(this).find('.plist-' + targetField).val(newPrice.toFixed(2));
            $(this).data(targetField, newPrice);
        });
        
        $('#msg').html("تم تطبيق الحسابات على الجدول، اضغط تأكيد للحفظ").show();
        setTimeout(function() { $('#msg').hide(); }, 4000);
    });

    $('#btn-bp-confirm').on('click', function() {
        if (!confirm("سيتم تغيير جميع الأصناف الظاهرة في الفلتر، هل أنت متأكد؟")) return;

        var field = invPriceField();
        var itemsToUpdate = [];
        $('#inv-table tbody tr.inv-row:visible').each(function() {
            var id = $(this).data('item-id');
            var price = parseFloat($(this).find('.price-col[data-field="' + field + '"]').val()) || 0;
            $(this).data(field, price);
            $(this).find('.plist-' + field).val(price);
            itemsToUpdate.push({ id: id, price: price });
        });

        if (itemsToUpdate.length === 0) {
            alert("لا توجد أصناف ظاهرة لتحديثها.");
            return;
        }

        $.ajax({
            url: 'js/ajax/bulk_update_prices.php',
            method: 'POST',
            data: { items: itemsToUpdate, field: field },
            success: function(res) {
                console.log(res);
                var data = JSON.parse(res);
                if (data.status === 'success') {
                    $('#msg').html("تم حفظ " + data.updated_count + " صنف بنجاح").show();
                    setTimeout(function() { $('#msg').hide(); }, 3000);
                } else {
                    alert("حدث خطأ: " + data.message);
                }
            },
            error: function(xhr) {
                alert("تعذر الاتصال بالخادم.");
            }
        });
    });
});
</script>
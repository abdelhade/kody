<?php

require_once 'InvoiceElementBase.php';

/**
 * فئة تفاصيل الفاتورة - تطبيق polymorphism
 * Invoice Details class - implementing polymorphism
 */
class InvoiceDetails extends InvoiceElementBase
{
    private $items = [];
    private $existingDetails = [];
    private $units = [];
    private $lineEdit = null;

    /** صلاحيات تعديل السعر/القيمة في سطور الفاتورة */
    private function lineEdit(): array
    {
        if ($this->lineEdit === null) {
            require_once __DIR__ . '/InvoiceProcessor.php';
            $this->lineEdit = $this->conn
                ? InvoiceProcessor::lineEditFlags($this->conn, (int) $this->invoiceType, $GLOBALS['rowstg'] ?? [])
                : ['price' => true, 'value' => false, 'affects' => 'price'];
        }
        return $this->lineEdit;
    }

    public function __construct($invoiceType, $isEditMode = false, $data = null, $conn = null)
    {
        parent::__construct($invoiceType, $isEditMode, $data, $conn);
        $this->loadItems();
        $this->loadUnits();
        if ($this->isEditMode) {
            $this->loadExistingDetails();
        }
    }

    /**
     * تحميل الأصناف
     */
    private function loadItems()
    {
        // تم تعطيل تحميل الأصناف - يتم استخدام Live Search بدلاً منه
        // Items are now loaded via AJAX on-demand
        $this->items = [];
        return;
    }

    /**
     * تحميل الوحدات لاقتراح الصنف الجديد من الباركود
     */
    private function loadUnits()
    {
        $this->units = [];
        if (!$this->conn) {
            return;
        }
        try {
            $result = $this->conn->query('SELECT id, uname FROM myunits ORDER BY id ASC');
            if ($result) {
                while ($row = $result->fetch_assoc()) {
                    $this->units[] = [
                        'id' => (int) $row['id'],
                        'uname' => (string) $row['uname'],
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('Error loading units for InvoiceDetails: ' . $e->getMessage());
        }
    }

    /**
     * تحميل التفاصيل الموجودة (في حالة التعديل)
     */
    private function loadExistingDetails()
    {
        if (!$this->conn || !$this->data) return;

        try {
            $invoiceId = intval($this->data['id'] ?? 0);
            if ($invoiceId > 0) {
                $query = "SELECT fd.*, mi.iname, mi.cost_price AS item_cost,
                                mi.price1 AS item_price1, mi.price2 AS item_price2, mi.price3 AS item_price3,
                                (SELECT iu.price1 FROM item_units iu WHERE iu.item_id = fd.item_id AND ABS(iu.u_val - fd.u_val) < 0.0001 LIMIT 1) AS unit_price1,
                                (SELECT iu.price2 FROM item_units iu WHERE iu.item_id = fd.item_id AND ABS(iu.u_val - fd.u_val) < 0.0001 LIMIT 1) AS unit_price2,
                                (SELECT iu.price3 FROM item_units iu WHERE iu.item_id = fd.item_id AND ABS(iu.u_val - fd.u_val) < 0.0001 LIMIT 1) AS unit_price3
                         FROM fat_details fd 
                         JOIN myitems mi ON fd.item_id = mi.id 
                         WHERE fd.pro_id = ? AND fd.isdeleted = 0";
                $result = $this->executeSecureQuery($query, [$invoiceId], 'i');
                $rows = $result->fetch_all(MYSQLI_ASSOC);
                // التحويل المخزني له سطرين لكل صنف؛ نعرض سطر الخروج من المصدر فقط
                if ((int) $this->invoiceType === 18) {
                    $rows = array_values(array_filter($rows, static function ($d) {
                        return (float) ($d['qty_out'] ?? 0) > 0;
                    }));
                }
                $this->existingDetails = $rows;
            }
        } catch (Exception $e) {
            error_log("Error loading existing details: " . $e->getMessage());
        }
    }

    /**
     * عرض تفاصيل الفاتورة
     */
    public function render()
    {
        // عمودا نسبة الربح وسعر البيع يظهران في فاتورة المشتريات فقط
        require_once __DIR__ . '/InvoiceProcessor.php';
        $showProfit = ((int) $this->invoiceType === 4);
        $isBarcodePrint = InvoiceProcessor::isBarcodePrint((int) $this->invoiceType);
        $searchColspan = $isBarcodePrint ? 4 : ($showProfit ? 11 : 9);
        ob_start();
        ?>
        <div class="row">
            <div class="col">
                <div class="table-responsive itemtable" style="height: 300px">
                    <table id="fatTable" class="table table-hover table-striped table-bordered">
                        <thead class="bg-light">
                            <tr class="bg- border">
                                <th>م</th>
                                <th class="col-5">اسم الصنف</th>
                                <th>الوحدة</th>
                                <th>كمية</th>
                                <?php if (!$isBarcodePrint): ?>
                                <th>سعر</th>
                                <th>نسبة %</th>
                                <th>خصم</th>
                                <?php if ($showProfit): ?>
                                <th title="نسبة الربح - قابل للتعديل">ر. ربح %</th>
                                <th title="سعر البيع - قابل للتعديل">س. بيع</th>
                                <?php endif; ?>
                                <th>القيمة</th>
                                <?php endif; ?>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="itmrow">
                            <?php $this->renderExistingRows(); ?>
                        </tbody>
                        <tfoot id="searchTable" style="position:relative;">
                            <tr>
                                <td class="col-1">
                                    <div class="tool">
                                        <button type="button" id="addNewElement" class="btn bg-lime-200 btn-sm hadi-white-flash"
                                           data-toggle="modal" data-target="#addItemModal">+</button>
                                        <div class="tooltext">إضافة صنف جديد</div>
                                    </div>
                                </td>
                                <td colspan="<?php echo $searchColspan; ?>" style="position:relative; overflow:visible;">
                                    <div style="display:flex; gap:10px; align-items:center;">
                                        <input type="text"
                                               id="itemSearchInput"
                                               class="form-control form-control-sm frst"
                                               placeholder="ابحث عن صنف..."
                                               autocomplete="off"
                                               style="width:260px;">
                                        <div class="barcode-scan-box">
                                            <i class="fas fa-barcode"></i>
                                            <input type="text"
                                                   id="barcodeSearchInput"
                                                   class="form-control form-control-sm scnd"
                                                   placeholder="امسح الباركود أو اكتبه ثم Enter"
                                                   autocomplete="off">
                                        </div>
                                        <span id="barcodeStatus" class="barcode-status"></span>
                                    </div>
                                    <input type="hidden" id="selectedItemId">
                                    <!-- searchResults خارج الجدول - بيتحرك بـ JS -->
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- حقول مخفية يستخدمها addNewRow() - خارج الجدول -->
        <input id="itmprice"      type="number" hidden value="0" step="any">
        <input id="itmqty"        type="number" hidden value="1" step="any">
        <input id="itmdisc_pct"   type="number" hidden value="0" step="any">
        <input id="itmdisc"       type="number" hidden value="0" step="any">
        <input id="itmval"        type="number" hidden value="0" step="any">
        <input id="itmprofit"     type="number" hidden>
        <input id="itmsprice_stg" type="number" hidden value="0" step="any">
        <select id="inputUnitSelect" hidden><option value="">اختر وحدة</option></select>
        <button type="button" id="addRow" hidden>إضافة</button>
        <!-- dropdown البحث - خارج الجدول عشان مش يتقطع بالـ overflow -->
        <div id="searchResults" style="position:fixed; z-index:9999; background:white; border:1px solid #ddd; max-height:250px; overflow-y:auto; display:none; box-shadow:0 4px 12px rgba(0,0,0,0.15);"></div>
<!-- Live Search Script -->
<style>
    #searchResults .search-result-item.search-result-active {
        background: #dbeafe !important;
    }

    .barcode-scan-box {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 0 8px;
        border: 2px solid #4B5694;
        border-radius: 6px;
        background: #f8fafc;
    }
    .barcode-scan-box i {
        color: #4B5694;
        font-size: 1.1rem;
    }
    .barcode-scan-box input {
        width: 240px;
        border: 0;
        background: transparent;
        box-shadow: none;
        font-weight: 600;
        letter-spacing: .5px;
    }
    .barcode-scan-box input:focus {
        border: 0;
        background: transparent;
        box-shadow: none;
        outline: 0;
    }
    .barcode-scan-box.is-error {
        border-color: #dc2626;
        background: #fef2f2;
    }
    .barcode-scan-box.is-ok {
        border-color: #16a34a;
        background: #f0fdf4;
    }
    .barcode-status {
        font-size: .8rem;
        font-weight: 600;
        white-space: nowrap;
    }
    .invoice-warn-price {
        border-color: #dc2626 !important;
        background-color: #fef2f2 !important;
    }
    .price-below-warn {
        color: #dc2626 !important;
        border-color: #dc2626 !important;
        background-color: #fef2f2 !important;
        font-weight: 700 !important;
    }
</style>
<script>
window.SHOW_PROFIT_COLS = <?php echo $showProfit ? 'true' : 'false'; ?>;
window.INVOICE_LINE_EDIT = <?php echo json_encode($this->lineEdit()); ?>;
window.INVOICE_PRICE_GUARD = <?php echo json_encode($this->conn ? InvoiceProcessor::sellPriceGuardFlags($this->conn, (int) $this->invoiceType) : ['warn_cost' => false, 'block_cost' => false, 'warn_last' => false, 'block_last' => false]); ?>;
window.BARCODE_PRINT_MODE = <?php echo $isBarcodePrint ? 'true' : 'false'; ?>;
window.INVOICE_AUTO_NEW_ITEM = <?php echo Can::check('items.auto_invoice') ? 'true' : 'false'; ?>;
window.INVOICE_UNITS = <?php echo json_encode($this->units, JSON_UNESCAPED_UNICODE); ?>;

window.currentInvoicePriceList = function() {
    return parseInt($('#invoicePriceList').val(), 10) || 1;
};

window.invoicePriceFor = function(source, listId, isUnit) {
    listId = parseInt(listId, 10) || 1;
    var key = isUnit
        ? ({1: 'uprice1', 2: 'uprice2', 3: 'uprice3', 4: 'uprice4'}[listId] || 'uprice1')
        : ({1: 'price1', 2: 'price2', 3: 'price3', 4: 'price4'}[listId] || 'price1');
    var val = parseFloat(source && source[key]);
    if (!(val > 0) && listId === 3 && source) {
        val = parseFloat(isUnit ? source.uprice3 : (source.market_price || source.price3));
    }
    if (!(val > 0) && source) {
        val = parseFloat(isUnit ? source.uprice1 : source.price1) || 0;
    }
    return val || 0;
};

window.isPurchaseInvoice = function() {
    var t = parseInt($('input[name="pro_tybe"]').val(), 10);
    return t === 4 || t === 10 || t === 12;
};

/** سعر التكلفة (متوسط الشراء) — مشتريات/مردود مشتريات/أمر شراء/تحويل مخزني */
window.usesCostPrice = function() {
    var t = parseInt($('input[name="pro_tybe"]').val(), 10);
    return t === 4 || t === 10 || t === 12 || t === 18;
};

window.isSalesReturn = function() {
    return parseInt($('input[name="pro_tybe"]').val(), 10) === 11;
};

window.fetchLastSaleBases = function(itemIds, done) {
    var clientId = $('#mySelectEmp').val();
    var ids = (itemIds || []).map(function(id) { return parseInt(id, 10); }).filter(function(id) { return id > 0; });
    if (!clientId || !ids.length) {
        done({});
        return;
    }
    $.getJSON('ajax/last_sale_price.php', { client_id: clientId, item_ids: ids.join(',') })
        .done(function(res) { done((res && res.prices) || {}); })
        .fail(function() { done({}); });
};

window.findInvoiceUnit = function(units, unitVal) {
    var target = parseFloat(unitVal);
    if (!isFinite(target)) return null;
    return (units || []).find(function(u) {
        return Math.abs((parseFloat(u.unit_value) || 0) - target) < 0.0001;
    }) || null;
};

window.formatInvoiceMoney = function(n) {
    var v = parseFloat(n);
    if (!isFinite(v)) return '0';
    return String(parseFloat(v.toFixed(3)));
};

// أسعار وبيانات الصنف أسفل الفاتورة وحساب الربح المتوقع
window.applyUnitItemInfo = function(data, unit, $row) {
    if (!data) return;
    window.lastSelectedUnitItemData = { data: data, unit: unit };
    var label = data.iname || '';
    if (data.barcode) label += (label ? ' — ' : '') + data.barcode;
    $('#selectedLineName').text(label);
    var itemId = parseInt(data.id, 10);
    if (itemId > 0) {
        $('#selectedItemMovement').attr('href', 'item_summery.php?id=' + itemId);
        $('#selectedItemEdit').attr('href', 'add_item.php?edit=' + itemId);
        $('#selectedItemLinks').removeClass('d-none');
    } else {
        $('#selectedItemLinks').addClass('d-none');
    }
    var factor = unit ? (parseFloat(unit.unit_value) || 1) : 1;
    var sell = unit ? parseFloat(unit.uprice1) : NaN;
    if (!(sell > 0)) sell = (parseFloat(data.price1) || 0) * factor;
    var market = unit ? parseFloat(unit.uprice3) : NaN;
    if (!(market > 0)) market = (parseFloat(data.market_price) || parseFloat(data.price3) || 0) * factor;
    var cost = unit ? parseFloat(unit.ucost) : NaN;
    if (!(cost > 0)) cost = (parseFloat(data.cost_price) || 0) * factor;
    var last = (parseFloat(data.last_price) || 0) * factor;
    var qty = (parseFloat(data.itmqty) || 0) / factor;

    $('#storeqty').text(window.formatInvoiceMoney(qty) + (unit ? ' (' + factor + ')' : ''));
    $('#price1').text(window.formatInvoiceMoney(sell));
    $('#market_price').text(window.formatInvoiceMoney(market));
    $('#storemdtime').text(data.mdtime || '');
    $('#cost_price').text(window.formatInvoiceMoney(cost));
    $('#last_price').text(window.formatInvoiceMoney(last));

    if ($row && $row.length) {
        $row.attr('data-base-cost', parseFloat(data.cost_price) || 0);
        $row.attr('data-base-last-price', parseFloat(data.last_price) || 0);
        if (typeof window.paintSalesPriceGuardRow === 'function') {
            window.paintSalesPriceGuardRow($row);
        }
    }

    window.calculateItemProfit(data, unit, $row);
};

// حساب وعرض الربح المتوقع للصنف المحدد في الفاتورة
window.calculateItemProfit = function(data, unit, $row) {
    if (!data) {
        $('#unit_profit').text('-');
        $('#item_total_profit').text('-');
        return;
    }

    var $activeRow = ($row && $row.length) ? $row : $('#itmrow tr.item-row-active');
    if ($activeRow.length && parseInt($activeRow.find('input[name="itmname[]"]').val(), 10) !== parseInt(data.id, 10)) {
        var foundRow = $('#itmrow tr').filter(function() {
            return parseInt($(this).find('input[name="itmname[]"]').val(), 10) === parseInt(data.id, 10);
        }).last();
        $activeRow = foundRow.length ? foundRow : $();
    } else if (!$activeRow.length) {
        var foundRow = $('#itmrow tr').filter(function() {
            return parseInt($(this).find('input[name="itmname[]"]').val(), 10) === parseInt(data.id, 10);
        }).last();
        $activeRow = foundRow.length ? foundRow : $();
    }

    var factor = unit ? (parseFloat(unit.unit_value) || 1) : 1;
    var cost = unit ? parseFloat(unit.ucost) : NaN;
    if (!(cost > 0)) cost = (parseFloat(data.cost_price) || parseFloat(data.last_price) || 0) * factor;

    var isPurchase = typeof window.isPurchaseInvoice === 'function' && window.isPurchaseInvoice();
    var hasActiveRow = $activeRow && $activeRow.length > 0;

    var rowQty = hasActiveRow ? (parseFloat($activeRow.find('.itmqty').val()) || 0) : 1;
    var rowPrice = hasActiveRow ? (parseFloat($activeRow.find('.itmprice').val()) || 0) : 0;
    var rowDisc = hasActiveRow ? (parseFloat($activeRow.find('.itmdisc').val()) || 0) : 0;
    var rowVal = hasActiveRow ? (parseFloat($activeRow.find('.itmval').val()) || ((rowQty * rowPrice) - rowDisc)) : 0;

    var unitProfit = 0;
    var totalProfit = 0;
    var profitPct = 0;

    if (isPurchase) {
        var rawSellPrice = hasActiveRow && $activeRow.find('.itmsellprice').length 
            ? parseFloat($activeRow.find('.itmsellprice').val()) 
            : NaN;
        var sellPrice = (rawSellPrice > 0)
            ? rawSellPrice
            : (unit ? (parseFloat(unit.uprice1) || 0) : (parseFloat(data.price1) || 0) * factor);
        if (!(sellPrice > 0)) sellPrice = cost > 0 ? cost : purchasePrice;
        var purchasePrice = hasActiveRow ? rowPrice : cost;
        unitProfit = sellPrice - purchasePrice;
        totalProfit = unitProfit * (rowQty > 0 ? rowQty : 1);
        profitPct = purchasePrice > 0 ? ((unitProfit / purchasePrice) * 100) : 0;
    } else {
        var sellPrice = hasActiveRow ? rowPrice : (unit ? (parseFloat(unit.uprice1) || 0) : (parseFloat(data.price1) || 0) * factor);
        if (hasActiveRow && rowQty > 0) {
            var netUnitPrice = rowVal / rowQty;
            unitProfit = netUnitPrice - cost;
            totalProfit = rowVal - (cost * rowQty);
        } else {
            unitProfit = sellPrice - cost;
            totalProfit = unitProfit * (rowQty > 0 ? rowQty : 1);
        }
        profitPct = cost > 0 ? ((unitProfit / cost) * 100) : 0;
    }

    var sign = unitProfit > 0 ? '+' : '';
    var unitColor = unitProfit > 0 ? 'var(--profit-pos,#16a34a)' : (unitProfit < 0 ? 'var(--profit-neg,#dc2626)' : 'var(--profit-zero,#64748b)');
    var totalColor = totalProfit > 0 ? 'var(--profit-pos,#16a34a)' : (totalProfit < 0 ? 'var(--profit-neg,#dc2626)' : 'var(--profit-zero,#64748b)');

    var unitHtml = '<span style="color:' + unitColor + '; font-weight:700;">' + 
                   sign + window.formatInvoiceMoney(unitProfit) + 
                   ' <small style="font-size:0.8em;">(' + (profitPct >= 0 ? '+' : '') + profitPct.toFixed(1) + '%)</small></span>';

    var totalHtml = '<span style="color:' + totalColor + '; font-weight:700;">' + 
                    (totalProfit > 0 ? '+' : '') + window.formatInvoiceMoney(totalProfit) + 
                    (hasActiveRow ? ' <small class="text-muted" style="font-size:0.8em;">(لـ ' + window.formatInvoiceMoney(rowQty) + ')</small>' : '') + 
                    '</span>';

    $('#unit_profit').html(unitHtml);
    $('#item_total_profit').html(totalHtml);

    if (hasActiveRow) {
        $activeRow.attr('data-unit-profit', unitProfit);
        $activeRow.attr('data-total-profit', totalProfit);
        if (!isNaN(cost) && cost > 0) {
            $activeRow.attr('data-cost', cost);
        }
        $activeRow.find('.itmval').attr('title', 'الربح المتوقع: ' + window.formatInvoiceMoney(totalProfit) + ' (ربح القطعة: ' + window.formatInvoiceMoney(unitProfit) + ')');
        
        if (typeof window.updateInvoiceTotalProfit === 'function') {
            window.updateInvoiceTotalProfit();
        }
    }
};

// حساب وعرض إجمالي ربح الفاتورة ككل
window.updateInvoiceTotalProfit = function() {
    var $target = $('#invoice_total_profit');
    if (!$target.length) return;

    var $rows = $('#itmrow tr');
    if (!$rows.length) {
        $target.text('-');
        return;
    }

    var isPurchase = typeof window.isPurchaseInvoice === 'function' && window.isPurchaseInvoice();
    var isSalesReturn = typeof window.isSalesReturn === 'function' && window.isSalesReturn();
    var sumRowsProfit = 0;
    var calculatedRowsCount = 0;

    $rows.each(function() {
        var $row = $(this);
        var itemId = $row.find('input[name="itmname[]"]').val();
        if (!itemId) return;

        var qty = parseFloat($row.find('.itmqty').val()) || 0;
        var price = parseFloat($row.find('.itmprice').val()) || 0;
        var disc = parseFloat($row.find('.itmdisc').val()) || 0;
        var val = parseFloat($row.find('.itmval').val());
        if (isNaN(val) || val === 0) {
            val = (qty * price) - disc;
        }

        // تكلفة الوحدة
        var cost = parseFloat($row.attr('data-cost'));
        if (isNaN(cost) || cost <= 0) {
            var $opt = $row.find('select[name="u_val[]"] option:selected');
            if ($opt.length) {
                var ucost = parseFloat($opt.attr('data-ucost'));
                if (!isNaN(ucost) && ucost > 0) {
                    cost = ucost;
                }
            }
        }
        if ((isNaN(cost) || cost <= 0) && $row.data('itemInfo')) {
            var cachedInfo = $row.data('itemInfo');
            var unitVal = parseFloat($row.find('select[name="u_val[]"]').val()) || 1;
            cost = (parseFloat(cachedInfo.cost_price) || parseFloat(cachedInfo.last_price) || 0) * unitVal;
        }

        var rowProfit = 0;
        if (isPurchase) {
            var rawSell = $row.find('.itmsellprice').length ? parseFloat($row.find('.itmsellprice').val()) : NaN;
            var sellPrice = (rawSell > 0) ? rawSell : (cost > 0 ? cost : price);
            rowProfit = (sellPrice - price) * qty;
            calculatedRowsCount++;
        } else {
            if (!isNaN(cost) && cost > 0) {
                rowProfit = val - (cost * qty);
                if (isSalesReturn) {
                    rowProfit = -rowProfit;
                }
                calculatedRowsCount++;
            } else if ($row.attr('data-total-profit') !== undefined) {
                rowProfit = parseFloat($row.attr('data-total-profit')) || 0;
                calculatedRowsCount++;
            }
        }

        sumRowsProfit += rowProfit;
    });

    if (calculatedRowsCount === 0) {
        $target.text('-');
        return;
    }

    // خصم أو إضافات إجمالية على الفاتورة
    var headdisc = parseFloat($('#headdisc').val()) || 0;
    var headplus = parseFloat($('#headplus').val()) || 0;
    var totalInvoiceProfit = sumRowsProfit - headdisc + headplus;
    var net = parseFloat($('#headnet').val()) || 0;

    var sign = totalInvoiceProfit > 0 ? '+' : '';
    var color = totalInvoiceProfit > 0 ? 'var(--profit-pos,#16a34a)' : (totalInvoiceProfit < 0 ? 'var(--profit-neg,#dc2626)' : 'var(--profit-zero,#64748b)');
    var marginPct = (net > 0) ? ((totalInvoiceProfit / net) * 100) : 0;
    var pctHtml = (net > 0) 
        ? ' <small style="font-size:0.8em; color:' + color + ';">(' + (marginPct >= 0 ? '+' : '') + marginPct.toFixed(1) + '%)</small>'
        : '';

    var html = '<span style="color:' + color + '; font-weight:700;">' + 
               sign + window.formatInvoiceMoney(totalInvoiceProfit) + 
               '</span>' + pctHtml;

    $target.html(html);
};

$(document).ready(function() {
    const searchInput = document.getElementById('itemSearchInput');
    const searchResults = document.getElementById('searchResults');
    const selectedItemId = document.getElementById('selectedItemId');
    const priceInput = document.getElementById('itmprice');
    const barcodeInput = document.getElementById('barcodeSearchInput');

    if (!searchInput || !searchResults || !barcodeInput) return;

    // تحديث موضع الـ dropdown تحت الـ input (position: fixed يعتمد على إحداثيات viewport المباشرة)
    function positionDropdown() {
        const rect = searchInput.getBoundingClientRect();
        searchResults.style.top   = (rect.bottom + 2) + 'px';
        searchResults.style.left  = rect.left + 'px';
        searchResults.style.width = Math.max(rect.width, 360) + 'px';
    }

    // إعادة ضبط الموضع عند التمرير أو تغيير حجم الشاشة طالما القائمة ظاهرة
    window.addEventListener('scroll', function() {
        if (searchResults.style.display !== 'none') {
            positionDropdown();
        }
    }, true);

    window.addEventListener('resize', function() {
        if (searchResults.style.display !== 'none') {
            positionDropdown();
        }
    });

    // إغلاق القائمة عند النقر خارجها
    document.addEventListener('click', function(e) {
        if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
            searchResults.style.display = 'none';
            clearHighlight();
        }
    });

    let searchTimeout;
    let selectedItem = null;
    let highlightIndex = -1;
    let autoCreateBusy = false;
    let searchCacheBust = 0;

    function clearInvoiceItemCaches() {
        // يكسر كاش بحث الأصناف في نفس السيشن بعد إنشاء صنف جديد
        searchCacheBust = Date.now();
        try {
            if (window.jQuery && $.fn.select2) {
                const $sel = $('#mySelectitm');
                if ($sel.length && $sel.hasClass('select2-hidden-accessible') && typeof initializeSelect2 === 'function') {
                    $sel.select2('destroy');
                    initializeSelect2();
                }
            }
        } catch (err) {
            console.warn('clearInvoiceItemCaches:', err);
        }
    }

    function focusLastQty() {
        setTimeout(function() {
            const $qty = $('#itmrow tr:last .itmqty');
            if ($qty.length) {
                $qty.focus().select();
            }
        }, 50);
    }

    function showAutoCreatedAlert() {
        if (typeof Swal === 'undefined') {
            focusLastQty();
            return;
        }
        Swal.fire({
            type: 'success',
            title: 'تم انشاء صنف جديد',
            confirmButtonText: 'موافق',
            allowOutsideClick: false,
            allowEscapeKey: true,
            allowEnterKey: true,
            focusConfirm: true
        }).then(function() {
            focusLastQty();
        });
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function buildUnitOptionsHtml(selectedId) {
        const units = Array.isArray(window.INVOICE_UNITS) ? window.INVOICE_UNITS : [];
        if (!units.length) {
            return '<option value="">لا توجد وحدات</option>';
        }
        const sel = parseInt(selectedId, 10) || parseInt(units[0].id, 10) || 0;
        return units.map(function(u) {
            const id = parseInt(u.id, 10) || 0;
            const selected = id === sel ? ' selected' : '';
            return '<option value="' + id + '"' + selected + '>' + escapeHtml(u.uname) + '</option>';
        }).join('');
    }

    /**
     * اقتراح إنشاء صنف جديد: اسم + وحدة (بعد باركود غير موجود أو بحث بلا نتائج)
     */
    function promptNewItemSuggestion(opts, done) {
        opts = opts || {};
        const barcode = String(opts.barcode || '').trim();
        const suggestedName = String(opts.iname || '').trim();

        if (!barcode || !window.INVOICE_AUTO_NEW_ITEM) {
            if (typeof done === 'function') done(null);
            return;
        }

        if (typeof Swal === 'undefined') {
            // بدون SweetAlert: إنشاء مباشر بالاسم المقترح وأول وحدة
            const units = Array.isArray(window.INVOICE_UNITS) ? window.INVOICE_UNITS : [];
            const unitId = units.length ? units[0].id : 0;
            const iname = suggestedName || barcode;
            autoCreateItemFromBarcode(barcode, done, { iname: iname, unit_id: unitId });
            return;
        }

        Swal.fire({
            title: 'صنف غير موجود',
            html:
                '<p style="margin:0 0 12px;color:#64748b;font-size:14px;">الباركود <b dir="ltr">' + escapeHtml(barcode) + '</b> غير مسجل.<br>أدخل اسم الصنف والوحدة لإنشائه.</p>' +
                '<label style="display:block;text-align:right;font-size:13px;margin-bottom:4px;">اسم الصنف</label>' +
                '<input id="swalNewItemName" class="swal2-input" style="margin:0 0 12px;width:100%;" placeholder="اسم الصنف" value="' + escapeHtml(suggestedName) + '">' +
                '<label style="display:block;text-align:right;font-size:13px;margin-bottom:4px;">الوحدة</label>' +
                '<select id="swalNewItemUnit" class="swal2-select" style="margin:0;width:100%;display:block;">' + buildUnitOptionsHtml() + '</select>',
            showCancelButton: true,
            confirmButtonText: 'إنشاء وإضافة',
            cancelButtonText: 'إلغاء',
            focusConfirm: false,
            allowOutsideClick: false,
            preConfirm: function() {
                const nameEl = document.getElementById('swalNewItemName');
                const unitEl = document.getElementById('swalNewItemUnit');
                const iname = nameEl ? nameEl.value.trim() : '';
                const unitId = unitEl ? parseInt(unitEl.value, 10) || 0 : 0;
                if (!iname) {
                    Swal.showValidationMessage('اسم الصنف مطلوب');
                    return false;
                }
                if (!unitId) {
                    Swal.showValidationMessage('اختر الوحدة');
                    return false;
                }
                return { iname: iname, unit_id: unitId };
            },
            onOpen: function() {
                const nameEl = document.getElementById('swalNewItemName');
                if (nameEl) {
                    nameEl.focus();
                    nameEl.select();
                }
            },
            didOpen: function() {
                const nameEl = document.getElementById('swalNewItemName');
                if (nameEl) {
                    nameEl.focus();
                    nameEl.select();
                }
            }
        }).then(function(result) {
            // v8: result.value من preConfirm؛ v9+: isConfirmed + value
            const data = (result && result.value && typeof result.value === 'object' && result.value.iname)
                ? result.value
                : null;
            if (!data) {
                if (typeof done === 'function') done(null);
                barcodeInput.focus();
                return;
            }
            autoCreateItemFromBarcode(barcode, done, data);
        });
    }

    function autoCreateItemFromBarcode(barcode, done, extra) {
        barcode = String(barcode || '').trim();
        extra = extra || {};
        const iname = String(extra.iname || '').trim();
        const unitId = parseInt(extra.unit_id, 10) || 0;

        if (!barcode || !window.INVOICE_AUTO_NEW_ITEM) {
            if (typeof done === 'function') done(null);
            return;
        }
        if (!iname) {
            promptNewItemSuggestion({ barcode: barcode, iname: '' }, done);
            return;
        }
        if (autoCreateBusy) {
            if (typeof done === 'function') done(null);
            return;
        }
        autoCreateBusy = true;

        const body = new FormData();
        body.append('barcode', barcode);
        body.append('iname', iname);
        if (unitId > 0) {
            body.append('unit_id', String(unitId));
        }

        fetch('ajax/auto_create_item.php', {
            method: 'POST',
            body: body,
            cache: 'no-store',
            credentials: 'same-origin'
        })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                // مسح الكاش فوراً عشان تقدر تدخل أصناف تانية في نفس السيشن
                clearInvoiceItemCaches();
                searchResults.style.display = 'none';
                searchResults.innerHTML = '';
                clearHighlight();

                if (!res || !res.success) {
                    if (typeof Swal !== 'undefined') {
                        Swal.fire({
                            type: 'error',
                            icon: 'error',
                            title: 'تعذّر إنشاء الصنف',
                            text: (res && res.error) ? res.error : 'حدث خطأ',
                            confirmButtonText: 'موافق'
                        });
                    }
                    if (typeof done === 'function') done(null);
                    return;
                }

                if (typeof done === 'function') {
                    done(res);
                } else {
                    selectItem(
                        { id: res.id, name: res.iname, price: res.price || 0, barcode: res.barcode || barcode },
                        {
                            noFocus: true,
                            fresh: true,
                            skipSearchFocus: true,
                            onReady: function() { showAutoCreatedAlert(); }
                        }
                    );
                }
            })
            .catch(function() {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        type: 'error',
                        icon: 'error',
                        title: 'خطأ في الاتصال',
                        confirmButtonText: 'موافق'
                    });
                }
                if (typeof done === 'function') done(null);
            })
            .finally(function() {
                autoCreateBusy = false;
            });
    }

    function getResultItems() {
        return searchResults.querySelectorAll('.search-result-item');
    }

    function setHighlight(index) {
        const items = getResultItems();
        if (!items.length) {
            highlightIndex = -1;
            return;
        }
        highlightIndex = Math.max(0, Math.min(index, items.length - 1));
        items.forEach(function (el, i) {
            el.classList.toggle('search-result-active', i === highlightIndex);
        });
        items[highlightIndex].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    function clearHighlight() {
        highlightIndex = -1;
        getResultItems().forEach(function (el) {
            el.classList.remove('search-result-active');
        });
    }

    function bindResultItems() {
        clearHighlight();
        document.querySelectorAll('#searchResults .search-result-item').forEach(function (item, idx) {
            item.addEventListener('click', function(e) {
                e.stopPropagation();
                selectItem({
                    id: this.dataset.id,
                    name: this.dataset.name,
                    price: this.dataset.price,
                    barcode: this.dataset.barcode
                });
            });

            item.addEventListener('mouseenter', function() {
                highlightIndex = idx;
                getResultItems().forEach(function (el, i) {
                    el.classList.toggle('search-result-active', i === idx);
                });
            });
        });
    }

    // فتح القائمة عند التركيز على الحقل إذا كان يحتوي على نص
    searchInput.addEventListener('focus', function() {
        const query = this.value.trim();
        if (query.length >= 1) {
            positionDropdown();
            if (searchResults.children.length > 0) {
                searchResults.style.display = 'block';
            } else {
                this.dispatchEvent(new Event('input'));
            }
        }
    });

    // البحث المباشر
    searchInput.addEventListener('input', function() {
        const query = this.value.trim();

        clearTimeout(searchTimeout);

        if (query.length < 1) {
            searchResults.style.display = 'none';
            delete searchResults.dataset.emptyQuery;
            clearHighlight();
            return;
        }

        searchTimeout = setTimeout(() => {
            positionDropdown();
            searchResults.innerHTML = '<div style="padding:10px; text-align:center;">جاري البحث...</div>';
            searchResults.style.display = 'block';
            delete searchResults.dataset.emptyQuery;
            clearHighlight();

            const bust = searchCacheBust ? ('&_=' + searchCacheBust) : '';
            fetch(`ajax/load_items_lazy.php?search=${encodeURIComponent(query)}&limit=20${bust}`, { cache: 'no-store' })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.items.length > 0) {
                        let html = '';
                        data.items.forEach(item => {
                            const listPrice = window.isPurchaseInvoice()
                                ? (parseFloat(item.price1) || 0)
                                : window.invoicePriceFor(item, window.currentInvoicePriceList(), false);
                            html += `
                                <div class="search-result-item"
                                     data-id="${item.id}"
                                     data-name="${item.iname}"
                                     data-price="${listPrice}"
                                     data-barcode="${item.barcode}"
                                     style="padding:10px; cursor:pointer; border-bottom:1px solid #eee;">
                                    <strong>${item.iname}</strong>
                                    ${item.name2 ? ' // ' + item.name2 : ''}
                                    <span class="search-result-price" style="float:left; color:#10b981;">${listPrice}  </span>
                                </div>
                            `;
                        });
                        searchResults.innerHTML = html;
                        delete searchResults.dataset.emptyQuery;
                        bindResultItems();
                        if (window.isSalesReturn()) {
                            window.fetchLastSaleBases(data.items.map(function(item) { return item.id; }), function(map) {
                                document.querySelectorAll('#searchResults .search-result-item').forEach(function(el) {
                                    var base = parseFloat(map[el.dataset.id]);
                                    if (!(base > 0)) return;
                                    el.dataset.price = base;
                                    var label = el.querySelector('.search-result-price');
                                    if (label) label.textContent = base + '  ';
                                });
                            });
                        }
                    } else {
                        var noResMsg = 'لا توجد نتائج';
                        if (window.INVOICE_AUTO_NEW_ITEM) {
                            noResMsg += '<br><small style="color:var(--accent-color,#4B5694);">Enter = اقتراح إنشاء صنف جديد</small>';
                        }
                        searchResults.innerHTML = '<div style="padding:10px; text-align:center; color:#999;">' + noResMsg + '</div>';
                        searchResults.dataset.emptyQuery = query;
                        clearHighlight();
                    }
                })
                .catch(error => {
                    console.error('Search error:', error);
                    searchResults.innerHTML = '<div style="padding:10px; text-align:center; color:#ef4444;">خطأ في البحث</div>';
                    clearHighlight();
                });
        }, 300);
    });

    searchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (searchResults.style.display !== 'none') {
                e.preventDefault();
                searchResults.style.display = 'none';
                clearHighlight();
            }
            return;
        }

        if (e.key === 'Enter') {
            const items = getResultItems();
            if (items.length) {
                e.preventDefault();
                var idx = highlightIndex >= 0 ? highlightIndex : 0;
                var row = items[idx];
                selectItem({
                    id: row.dataset.id,
                    name: row.dataset.name,
                    price: row.dataset.price,
                    barcode: row.dataset.barcode
                });
                return;
            }

            // لا توجد نتائج (بعد اكتمال البحث) → اقتراح صنف جديد (اسم + وحدة)
            if (window.INVOICE_AUTO_NEW_ITEM) {
                const query = searchInput.value.trim();
                if (!query) return;
                if (searchResults.dataset.emptyQuery !== query) return;
                e.preventDefault();
                promptNewItemSuggestion({ barcode: query, iname: query }, function(res) {
                    if (!res) return;
                    selectItem(
                        { id: res.id, name: res.iname, price: res.price || 0, barcode: res.barcode || query },
                        {
                            noFocus: true,
                            fresh: true,
                            skipSearchFocus: true,
                            onReady: function() { showAutoCreatedAlert(); }
                        }
                    );
                });
            }
            return;
        }

        if (searchResults.style.display === 'none') {
            return;
        }
        const items = getResultItems();
        if (!items.length) {
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (highlightIndex < 0) {
                setHighlight(0);
            } else if (highlightIndex < items.length - 1) {
                setHighlight(highlightIndex + 1);
            }
            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (highlightIndex <= 0) {
                clearHighlight();
            } else {
                setHighlight(highlightIndex - 1);
            }
        }
    });

    // مسح صف الإدخال (مطلوب عند دمج الكمية بدل إضافة صف جديد)
    function clearInputRow() {
        searchInput.value = '';
        selectedItemId.value = '';
        $('#itmprice').val('0');
        $('#itmqty').val('1');
        $('#itmdisc').val('0');
        $('#itmval').val('0');
        $('#itmsprice_stg').val('0');
        $('#inputUnitSelect').empty().append('<option value="">اختر وحدة</option>');
    }

    // البحث عن صف موجود بنفس الصنف ونفس الوحدة
    function findExistingRow(itemId, unitVal) {
        var found = null;
        $('#itmrow tr').each(function() {
            var $row = $(this);
            if (String($row.find('input[name="itmname[]"]').val()) !== String(itemId)) return;
            var rowUnit = parseFloat($row.find('select[name="u_val[]"]').val()) || 1;
            if (Math.abs(rowUnit - unitVal) > 0.0001) return;
            found = $row;
            return false;
        });
        return found;
    }

    // إضافة صف جديد أو زيادة كمية الصف الموجود
    function addRowOrMerge(merge) {
        var itemId  = selectedItemId.value;
        var unitVal = parseFloat($('#inputUnitSelect').val()) || 1;

        if (merge && itemId) {
            var $row = findExistingRow(itemId, unitVal);
            if ($row) {
                var $qty = $row.find('.itmqty');
                $qty.val((parseFloat($qty.val()) || 0) + 1).trigger('input');
                $row.addClass('table-warning');
                setTimeout(function() { $row.removeClass('table-warning'); }, 700);
                clearInputRow();
                return true;
            }
        }

        $('#addRow').click();
        return false;
    }

    // اختيار الوحدة المطابقة للباركود الممسوح (قيم الوحدات عشرية مثل "12.000")
    function selectUnitByValue(unitSelect, unitVal) {
        if (unitVal === null || unitVal === undefined) return false;
        var matched = false;
        unitSelect.find('option').each(function() {
            if (Math.abs((parseFloat(this.value) || 0) - unitVal) < 0.0001) {
                unitSelect.val(this.value).trigger('change');
                matched = true;
                return false;
            }
        });
        return matched;
    }

    // اختيار صنف
    // opts: { unitVal, merge, focusBarcode }
    function selectItem(item, opts) {
        opts = opts || {};
        selectedItem = item;
        searchInput.value = item.name;
        selectedItemId.value = item.id;
        priceInput.value = item.price;
        searchResults.style.display = 'none';
        clearHighlight();

        // جلب بيانات الصنف الكاملة وتحديث الحقول مباشرة
        const isPurchase = window.isPurchaseInvoice();

        $.ajax({
            url: 'get/get_iteminfo.php?id=' + item.id,
            method: 'GET',
            dataType: 'json',
            cache: !opts.fresh,
            success: function(data) {
                if (data.error) {
                    console.error('get_iteminfo error:', data.error, '| item id:', item.id);
                    return;
                }
                // في المشتريات: تكلفة الوحدة | في المبيعات: سعر الفئة المختارة على الفاتورة
                const defaultUnitCost = (data.units && data.units.length) ? (parseFloat(data.units[0].ucost) || 0) : 0;
                const listId = window.currentInvoicePriceList();
                const listPrice = (data.units && data.units.length)
                    ? window.invoicePriceFor(data.units[0], listId, true)
                    : window.invoicePriceFor(data, listId, false);
                const price = isPurchase
                    ? (defaultUnitCost || parseFloat(data.cost_price) || 0)
                    : listPrice;
                const defaultUnit = (data.units && data.units.length) ? (parseFloat(data.units[0].unit_value) || 1) : 1;

                function renderSelection(activePrice) {
                    $('#itmprice').val(activePrice);
                    $('#itmqty').val(1);
                    $('#itmdisc').val('0');
                    $('#itmval').val(activePrice);
                    $('#itmsprice_stg').val(listPrice || 0);

                    window.applyUnitItemInfo(data, (data.units && data.units.length) ? data.units[0] : null);

                    const unitSelect = $('#inputUnitSelect');
                    unitSelect.empty();
                    if (data.units && data.units.length) {
                        data.units.forEach(function(unit) {
                            var opt = document.createElement('option');
                            opt.value = unit.unit_value;
                            opt.textContent = unit.unit_name;
                            opt.dataset.ucost = unit.ucost || 0;
                            opt.dataset.uprice1 = unit.uprice1 || 0;
                            opt.dataset.uprice2 = unit.uprice2 || 0;
                            opt.dataset.uprice3 = unit.uprice3 || 0;
                            opt.dataset.uprice4 = unit.uprice4 || 0;
                            unitSelect.append(opt);
                        });

                        unitSelect.off('change').on('change', function() {
                            const selectedUnit = window.findInvoiceUnit(data.units, $(this).val());
                            if (!selectedUnit) return;
                            const unitListPrice = window.invoicePriceFor(selectedUnit, window.currentInvoicePriceList(), true);
                            const unitVal = parseFloat(selectedUnit.unit_value) || 1;
                            const returnBase = parseFloat(window._returnPriceBase) || 0;
                            const newPrice = (window.isSalesReturn() && returnBase > 0)
                                ? (returnBase * unitVal)
                                : (isPurchase ? (parseFloat(selectedUnit.ucost) || 0) : unitListPrice);
                            $('#itmprice').val(newPrice);
                            $('#itmqty').val(1);
                            $('#itmval').val(newPrice);
                            $('#itmsprice_stg').val(unitListPrice || 0);
                            window.applyUnitItemInfo(data, selectedUnit);
                        });
                    } else {
                        unitSelect.append('<option value="">لا توجد وحدات</option>');
                    }

                    selectUnitByValue(unitSelect, opts.unitVal);

                    window._pendingItemUnits = data.units || [];
                    var merged = addRowOrMerge(opts.merge);
                    if (typeof opts.onReady === 'function') {
                        opts.onReady({ merged: merged });
                    }
                    if (opts.noFocus) {
                        searchInput.value = '';
                        if (!opts.skipSearchFocus) {
                            searchInput.focus();
                        }
                        return;
                    }
                    setTimeout(function() {
                        if (opts.focusBarcode) {
                            barcodeInput.focus();
                            barcodeInput.select();
                        } else if (!merged) {
                            $('#itmrow tr:last .itmqty').focus().select();
                        }
                    }, 50);
                }

                if (window.isSalesReturn()) {
                    window.fetchLastSaleBases([item.id], function(map) {
                        var base = parseFloat(map[item.id]) || 0;
                        window._returnPriceBase = base;
                        renderSelection(base > 0 ? (base * defaultUnit) : price);
                    });
                } else {
                    window._returnPriceBase = 0;
                    renderSelection(price);
                }
            },
            error: function() {
                var merged = addRowOrMerge(opts.merge);
                if (typeof opts.onReady === 'function') {
                    opts.onReady({ merged: merged });
                }
                if (opts.noFocus) {
                    searchInput.value = '';
                    if (!opts.skipSearchFocus) {
                        searchInput.focus();
                    }
                    return;
                }
                setTimeout(function() {
                    if (opts.focusBarcode) {
                        barcodeInput.focus();
                    } else {
                        $('#itmrow tr:last .itmqty').focus().select();
                    }
                }, 50);
            }
        });
    }

    window.selectInvoiceItem = selectItem;

    // إخفاء النتائج عند الضغط خارجها
    document.addEventListener('click', function(e) {
        if (!searchInput.contains(e.target) && !searchResults.contains(e.target)) {
            searchResults.style.display = 'none';
        }
    });

    // مسح عند focus
    searchInput.addEventListener('focus', function() {
        if (this.value && searchResults.children.length > 0) {
            searchResults.style.display = 'block';
        }
    });

    // ===== الإدخال بالباركود =====
    const barcodeBox    = barcodeInput.closest('.barcode-scan-box');
    const barcodeStatus = document.getElementById('barcodeStatus');
    let barcodeTimeout;
    let barcodeBusy = false;

    function setBarcodeState(state, message) {
        if (barcodeBox) {
            barcodeBox.classList.toggle('is-error', state === 'error');
            barcodeBox.classList.toggle('is-ok', state === 'ok');
        }
        if (barcodeStatus) {
            barcodeStatus.textContent = message || '';
            barcodeStatus.style.color = state === 'error' ? '#dc2626'
                                      : state === 'ok'    ? '#16a34a'
                                      : '#6b7280';
        }
    }

    function resetBarcodeState(delay) {
        setTimeout(function() { setBarcodeState('', ''); }, delay || 1500);
    }

    function processBarcode() {
        clearTimeout(barcodeTimeout);
        const barcode = barcodeInput.value.trim();
        if (!barcode) return;

        // مسح سريع متتالٍ: أجّل الكود الحالي بدل إسقاطه
        if (barcodeBusy) {
            barcodeTimeout = setTimeout(processBarcode, 150);
            return;
        }

        barcodeBusy = true;
        setBarcodeState('', 'جاري البحث...');

        fetch('ajax/lookup_barcode.php?barcode=' + encodeURIComponent(barcode))
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    barcodeInput.value = '';
                    setBarcodeState('ok', '✓ ' + data.item.iname);
                    resetBarcodeState();
                    selectItem(
                        { id: data.item.id, name: data.item.iname, price: data.item.price1, barcode: data.item.barcode },
                        { unitVal: data.item.u_val, merge: true, focusBarcode: true }
                    );
                } else if (window.INVOICE_AUTO_NEW_ITEM) {
                    setBarcodeState('', 'صنف غير موجود — أدخل الاسم والوحدة');
                    barcodeBusy = false;
                    promptNewItemSuggestion({ barcode: barcode, iname: '' }, function(res) {
                        if (!res) {
                            setBarcodeState('error', 'تم الإلغاء');
                            barcodeInput.select();
                            resetBarcodeState(2000);
                            return;
                        }
                        barcodeInput.value = '';
                        setBarcodeState('ok', '✓ صنف جديد: ' + res.iname);
                        resetBarcodeState();
                        selectItem(
                            { id: res.id, name: res.iname, price: res.price || 0, barcode: res.barcode || barcode },
                            {
                                noFocus: true,
                                fresh: true,
                                skipSearchFocus: true,
                                onReady: function() { showAutoCreatedAlert(); }
                            }
                        );
                    });
                    return;
                } else {
                    setBarcodeState('error', 'باركود غير موجود: ' + barcode);
                    barcodeInput.select();
                    resetBarcodeState(2500);
                }
                barcodeBusy = false;
            })
            .catch(() => {
                setBarcodeState('error', 'خطأ في الاتصال');
                resetBarcodeState(2500);
                barcodeBusy = false;
            });
    }

    // الباركود: Enter فقط (سلوك قارئ الباركود) — بدون إضافة أثناء الكتابة
    barcodeInput.addEventListener('input', function() {
        clearTimeout(barcodeTimeout);
        if (!this.value.trim()) {
            setBarcodeState('', '');
        }
    });

    barcodeInput.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        e.stopPropagation();
        processBarcode();
    });

    // F2 للانتقال السريع لحقل الباركود
    document.addEventListener('keydown', function(e) {
        if (e.key !== 'F2') return;
        e.preventDefault();
        barcodeInput.focus();
    });

    // تحديث إجمالي ربح الفاتورة عند التحميل
    setTimeout(function() {
        if (typeof window.updateInvoiceTotalProfit === 'function') {
            window.updateInvoiceTotalProfit();
        }
    }, 600);
}); // end document.ready
</script>

        <?php
        return ob_get_clean();
    }

    /**
     * عرض الصفوف الموجودة (في حالة التعديل)
     */
    private function renderExistingRows()
    {
        if (!$this->isEditMode || empty($this->existingDetails)) {
            return;
        }

        foreach ($this->existingDetails as $index => $detail) {
            $rowNumber = $index + 1;
            $this->renderDetailRow($detail, $rowNumber);
        }
    }

    /**
     * عرض صف تفاصيل واحد
     */
    private function renderDetailRow($detail, $rowNumber)
    {
        $baseQty = abs($detail['qty_in'] - $detail['qty_out']);
        if ($baseQty <= 0) {
            $baseQty = abs((float) ($detail['doc_qty'] ?? 0));
        }
        $quantity = ($detail['u_val'] > 0) ? $baseQty / $detail['u_val'] : $baseQty;
        $price = $detail['price'] * ($detail['u_val'] > 0 ? $detail['u_val'] : 1);
        $showProfit = ((int) $this->invoiceType === 4);
        require_once __DIR__ . '/InvoiceProcessor.php';
        $isBarcodePrint = InvoiceProcessor::isBarcodePrint((int) $this->invoiceType);
        ?>
        <tr>
            <td class="col-1">
                <?php echo $rowNumber; ?>
                <input type="text" name="det_id[]" hidden value="<?php echo $detail['id']; ?>">
                <input type="text" name="detcrtime[]" hidden value="<?php echo $detail['crtime']; ?>">
            </td>
            
            <!-- الصنف -->
            <td id="itmTd" class="col-lg-5">
                <p><?php echo $this->sanitizeInput($detail['iname']); ?></p>
                <input id="itmprice2" type="number" name="itmname[]" hidden 
                       onclick="sT(this)" value="<?php echo $detail['item_id']; ?>">
            </td>
            
            <!-- الوحدة -->
            <td>
                <?php $this->renderUnitSelect($detail['item_id'], $detail['u_val']); ?>
            </td>
            
            <!-- الكمية -->
            <td>
                <input value="<?php echo floatval($quantity); ?>" type="number" step="any"
                       name="itmqty[]" onclick="sT(this)" 
                       class="itmqty form-control form-control-sm" style="width:90px;">
            </td>

            <?php if ($isBarcodePrint): ?>
            <td class="d-none">
                <input type="hidden" name="itmprice[]" value="0">
                <input type="hidden" name="itmdisc_pct[]" value="0">
                <input type="hidden" name="itmdisc[]" value="0">
                <input type="hidden" name="itmval[]" value="0">
            </td>
            <?php else: ?>
            <!-- السعر -->
            <td>
                <input type="number" step="any" name="itmprice[]" onclick="sT(this)" 
                       class="itmprice form-control form-control-sm" style="width:90px;" 
                       value="<?php echo floatval($price); ?>" <?php echo $this->lineEdit()['price'] ? '' : 'readonly'; ?>>
            </td>

            <!-- نسبة الخصم -->
            <td>
                <?php
                $disc_pct = isset($detail['disc_pct']) ? $detail['disc_pct'] : 0;
                if ($disc_pct == 0 && !empty($detail['price']) && !empty($detail['qty_in']) - !empty($detail['qty_out'])) {
                    $base = $price * $quantity;
                    if ($base > 0) {
                        $disc_pct = round(($detail['discount'] / $base) * 100, 2);
                    }
                }
                ?>
                <input type="number" name="itmdisc_pct[]" value="<?php echo $disc_pct; ?>"
                       class="itmdisc_pct form-control form-control-sm" style="width:80px;"
                       step="any" placeholder="%" onclick="sT(this)">
            </td>

            <!-- الخصم -->
            <td>
                <input value="<?php echo floatval($detail['discount']); ?>" 
                       type="number" step="any" name="itmdisc[]" onclick="sT(this)" 
                       class="itmdisc form-control form-control-sm" style="width:90px;">
            </td>

            <?php if ($showProfit): ?>
            <?php
            // الأساس = سعر الشراء (عمود السعر) | سعر البيع = سعر الفئة المختارة أعلى الفاتورة
            $sellList = (int) ($this->data['price_list'] ?? 1);
            if ($sellList < 1 || $sellList > 3) {
                $sellList = 1;
            }
            $uValRow = ($detail['u_val'] > 0) ? (float) $detail['u_val'] : 1;
            $sellPrice = floatval($detail['unit_price' . $sellList] ?? 0);
            if ($sellPrice <= 0) {
                $sellPrice = floatval($detail['item_price' . $sellList] ?? 0) * $uValRow;
            }
            if ($sellPrice <= 0) {
                $sellPrice = $price;
            }
            $profitPct = ($price > 0) ? round(($sellPrice - $price) / $price * 100, 1) : 0;
            ?>
            <!-- نسبة الربح -->
            <td>
                <input type="number" class="itmprofit_pct form-control form-control-sm"
                       value="<?php echo $profitPct; ?>"
                       style="width:70px; background:#f0fdf4; color:#16a34a; font-weight:600;"
                       step="any" onclick="sT(this)" title="نسبة الربح - غيّرها لتحديث سعر البيع">
            </td>

            <!-- سعر البيع -->
            <td>
                <input type="number" name="itmsellprice[]" class="itmsellprice form-control form-control-sm"
                       value="<?php echo $sellPrice; ?>"
                       style="width:90px;" step="any" onclick="sT(this)"
                       title="سعر البيع - يُحفظ في سعر الصنف حسب الاختيار أعلى الفاتورة">
            </td>
            <?php endif; ?>

            <!-- القيمة -->
            <td>
                <input <?php echo $this->lineEdit()['value'] ? '' : 'readonly'; ?> value="<?php echo floatval($detail['det_value']); ?>" 
                       type="number" step="any" name="itmval[]" 
                       class="itmval bg-light form-control form-control-sm" style="width:150px;">
            </td>
            <?php endif; ?>
            
            <td class="td-delete">
                <button type="button" class="deleteRow btn btn-danger" title="حذف">X</button>
            </td>
        </tr>
        <?php
    }

    /**
     * عرض قائمة الوحدات للصنف
     */
    private function renderUnitSelect($itemId, $selectedUnitVal = null)
    {
        if (!$this->conn) {
            echo '<select name="u_val[]" class="form-control form-control-sm" style="width:100px;"><option value="">لا توجد وحدات</option></select>';
            return;
        }

        try {
            $query = "SELECT iu.*, mu.uname 
                     FROM item_units iu 
                     JOIN myunits mu ON iu.unit_id = mu.id 
                     WHERE iu.item_id = ?";
            $result = $this->executeSecureQuery($query, [$itemId], 'i');
            $units = $result->fetch_all(MYSQLI_ASSOC);

            echo '<select name="u_val[]" class="form-control form-control-sm" style="width:100px;">';
            foreach ($units as $unit) {
                $selected = ($selectedUnitVal && abs((float)$unit['u_val'] - (float)$selectedUnitVal) < 0.0001) ? 'selected' : '';
                $uval = htmlspecialchars((string)$unit['u_val'], ENT_QUOTES, 'UTF-8');
                $ucost = htmlspecialchars((string)($unit['cost_price'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $p1 = htmlspecialchars((string)($unit['price1'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $p2 = htmlspecialchars((string)($unit['price2'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $p3 = htmlspecialchars((string)($unit['price3'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $p4 = htmlspecialchars((string)($unit['price4'] ?? '0'), ENT_QUOTES, 'UTF-8');
                echo "<option value='{$uval}' data-ucost='{$ucost}' data-uprice1='{$p1}' data-uprice2='{$p2}' data-uprice3='{$p3}' data-uprice4='{$p4}' {$selected}>{$this->sanitizeInput($unit['uname'])}</option>";
            }
            echo '</select>';

        } catch (Exception $e) {
            echo '<select name="u_val[]" class="form-control form-control-sm" style="width:100px;"><option value="">خطأ في التحميل</option></select>';
        }
    }

    /**
     * التحقق من صحة البيانات
     */
    public function validate()
    {
        $errors = [];
        require_once __DIR__ . '/InvoiceProcessor.php';
        if (InvoiceProcessor::isBarcodePrint((int) $this->invoiceType)) {
            return $errors;
        }

        // التحقق من وجود أصناف
        if (empty($_POST['itmname']) || !is_array($_POST['itmname'])) {
            $errors[] = 'يجب إضافة صنف واحد على الأقل';
            return $errors;
        }

        // التحقق من كل صنف
        foreach ($_POST['itmname'] as $index => $itemId) {
            if (empty($itemId)) {
                continue; // تجاهل الصفوف الفارغة
            }

            // التحقق من الكمية
            $quantity = $_POST['itmqty'][$index] ?? 0;
            if ($quantity <= 0) {
                $errors[] = "الكمية غير صحيحة في الصف " . ($index + 1);
            }

            // التحقق من السعر
            $price = $_POST['itmprice'][$index] ?? 0;
            if ($price < 0) {
                $errors[] = "السعر غير صحيح في الصف " . ($index + 1);
            }
        }

        return $errors;
    }

    /**
     * إنشاء صف جديد فارغ لإضافة صنف
     */
    public function renderNewRow()
    {
        ob_start();
        ?>
        <div class="row">
            <div class="table-responsive">
                <table class="table table-condensed table-hover table-striped table-bordered" id="searchTable">
                    <tbody>
                        <tr>
                            <td class="col-1">
                                <div class="tool">
                                    <a id="addNewElement" class="btn bg-lime-200 btn-sm hadi-white-flash" 
                                       href="add_item.php" target="_blank">+</a>
                                    <div class="tooltext">إضافة صنف جديد</div>  
                                </div>
                            </td>
                             
                            <!-- الصنف -->
                            <td id="itmTd" class="col-lg-5">
                                <select style="width:100%" name="myitm[]" id="mySelectitm" 
                                        class="frst mySelectitm form-control">
                                    <option value="">اختر صنف</option>
                                    <?php $this->renderItemOptions(); ?>
                                </select>
                                <input id="itmprice2" type="number" hidden onclick="sT(this)">
                            </td>
                            
                            <!-- الوحدة -->
                            <td>
                                <select id="inputUnitSelect" class="form-control form-control-sm" style="width:100px;">
                                    <option value="">اختر وحدة</option>
                                </select>
                            </td>
                            
                            <!-- الكمية -->
                            <td>
                                <input type="number" hidden>
                                <input id="itmqty" value="1" type="number" step="any"
                                       onclick="sT(this)" class="itmqty form-control form-control-sm nozero" 
                                       style="width:90px;">
                            </td>
                            
                            <!-- السعر -->
                            <td>
                                <input id="itmprice" value="0" type="number"
                                       onclick="sT(this)" class="itmprice form-control form-control-sm nozero" 
                                       style="width:90px;" step="any">
                            </td>
                            
                            <!-- الخصم -->
                            <td>
                                <input id="itmdisc" value="0" type="number"
                                       onclick="sT(this)" class="itmdisc form-control form-control-sm nozero" 
                                       style="width:120px;" step="any">
                            </td>
                            
                            <!-- القيمة -->
                            <td>
                                <input readonly id="itmval" value="0" type="number"
                                       class="itmval bg-light form-control form-control-sm nozero" 
                                       style="width:150px;" step="any">
                            </td>
                            
                            <td>
                                <input id="itmprofit" name="itmprofit" hidden>
                                <button type="button" id="addRow" class="btn btn-light">إضافة</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * عرض خيارات الأصناف
     */
    private function renderItemOptions()
    {
        foreach ($this->items as $item) {
            $displayName = $item['iname'];
            if (!empty($item['name2'])) {
                $displayName .= ' // ' . $item['name2'];
            }
            echo "<option value='{$item['id']}'>{$this->sanitizeInput($displayName)}</option>";
        }
    }
}
$(document).ready(function() {
    let currentQty = 1;
    // مصدر خصم الفاتورة: 'val' = قيمة، 'pct' = نسبة (آخر حقل اتعدّل)
    let headDiscSource = 'val';
    // رصيد العميل المختار (مدين − دائن): موجب = عليه، سالب = له، null = لسه بيتحمّل
    let clientBalance = null;
    const balanceCache = {};

    // Focus on barcode input initially and continually
    $('#barcodeInput').focus();
    
    $(document).on('click', function(e) {
        if (!$(e.target).closest('input, button, select, a, .modal, .select2-container, .select2-dropdown').length) {
            $('#barcodeInput').focus();
        }
    });

    // Keyboard Shortcuts
    $(document).keydown(function(e) {
        if (e.key === 'F12') {
            e.preventDefault();
            $('#paymentModal').modal('show');
        } else if (e.key === 'F1') {
            e.preventDefault();
            $('#barcodeInput').focus().select();
        } else if (e.altKey && e.key === 's') {
            e.preventDefault();
            $('#searchInput').focus();
        }
    });

    // الباركود: يُقرأ ثم Enter فقط (سلوك قارئ الباركود) — بدون إضافة أثناء الكتابة
    $('#barcodeInput').on('keydown', function(e) {
        if (e.key !== 'Enter' && e.which !== 13) {
            return;
        }
        e.preventDefault();
        let barcode = $(this).val().trim();
        $(this).val('');
        if (barcode === '+') {
            if ($('.item-card-order').length === 0) {
                Swal.fire('تنبيه', 'الفاتورة فارغة', 'warning');
                return;
            }
            window.openedByPlus = true;
            $('#paymentModal').modal('show');
        } else if (barcode) {
            searchItemSupermarket(barcode);
        }
    });

    // Handle Enter key on Search Input
    $('#searchInput').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            let query = $(this).val().trim();
            if (query) {
                $.ajax({
                    url: 'ajax/search_items_autocomplete.php',
                    method: 'GET',
                    data: { term: query },
                    success: function(response) {
                        try {
                            let items = typeof response === 'string' ? JSON.parse(response) : response;
                            if (items && items.length > 0) {
                                // Add the first matched item
                                addItemToTable(items[0].item, 1);
                                $('#searchInput').val('');
                                $('#barcodeInput').focus();
                                // Close autocomplete if open
                                if ($('#searchInput').data('ui-autocomplete')) {
                                    $('#searchInput').autocomplete('close');
                                }
                            } else {
                                Swal.fire({
                                    icon: 'warning',
                                    title: 'غير موجود',
                                    text: 'لم يتم العثور على أي صنف مطابق',
                                    timer: 1500,
                                    showConfirmButton: false
                                });
                            }
                        } catch (e) {
                            console.error(e);
                        }
                    }
                });
            }
        }
    });

    // Autocomplete on searchInput
    if ($.fn.autocomplete) {
        $('#searchInput').autocomplete({
            source: function(request, response) {
                $.ajax({
                    url: 'ajax/search_items_autocomplete.php',
                    method: 'GET',
                    dataType: 'json',
                    data: { term: request.term },
                    success: function(data) {
                        response(data);
                    }
                });
            },
            minLength: 1,
            select: function(event, ui) {
                if (ui.item && ui.item.item) {
                    addItemToTable(ui.item.item, 1);
                    $(this).val('');
                    $('#barcodeInput').focus();
                    return false;
                }
            }
        });

        // Customize autocomplete layout
        if ($('#searchInput').data('ui-autocomplete')) {
            $('#searchInput').autocomplete('instance')._renderItem = function(ul, item) {
                return $('<li>')
                    .append(`<div class="d-flex justify-content-between align-items-center w-100 p-2 border-bottom">
                                <div class="text-end">
                                    <strong class="text-dark d-block">${item.item.name}</strong>
                                    <small class="text-muted">${item.item.barcode || 'بدون باركود'}</small>
                                </div>
                                <span class="badge bg-primary fs-6">${priceFromItem(item.item).toFixed(2)}  </span>
                             </div>`)
                    .appendTo(ul);
            };
        }
    }


    // Payment Modal Calculation
    // ==========================================
    // مردود كاشير + نوع الدفع (نقدي / آجل) + عميل جديد
    // ==========================================
    const POS_PERMS = window.KODY_POS_PERMS || {};
    const MONEY_EPS = 0.009;

    function isReturnMode() { return $('#posReturnFlag').val() === '1'; }
    function currentPayMode() { return $('input[name="pay_mode"]:checked').val() || 'cash'; }
    function getNet() { return parseFloat($('#net_val').val()) || 0; }
    function selectedClient() {
        const $opt = $('#posClientSelect option:selected');
        return {
            id: $opt.val() || '',
            name: ($opt.text() || '').replace(/\s+/g, ' ').trim(),
            cashOnly: String($opt.attr('data-cash-only')) === '1'
        };
    }

    // المدفوع الافتراضي: نقدي = الصافي كله، آجل = صفر (والكاشير يقدر يعدّل لسداد جزئي)
    function setPaidDefault() {
        const paid = currentPayMode() === 'credit' ? 0 : getNet();
        $('#modal_paid_cash').val(paid.toFixed(2));
    }

    function fmtBalance(b) {
        if (b === null) return '—';
        if (b > 0.004) return b.toFixed(2) + ' (عليه)';
        if (b < -0.004) return Math.abs(b).toFixed(2) + ' (له)';
        return '0.00';
    }

    function balanceClass(b) {
        if (b === null || Math.abs(b) <= 0.004) return 'text-muted';
        return b > 0 ? 'text-danger' : 'text-success';
    }

    function setBalanceLabel($el, text, b) {
        $el.text(text).removeClass('text-muted text-danger text-success').addClass(balanceClass(b));
    }

    // المتبقي تحت العميل وفي شاشة الدفع (وبعد الفاتورة الحالية)
    function paintBalance() {
        const b = clientBalance;
        setBalanceLabel($('#clientBalanceLabel'), 'المتبقي: ' + fmtBalance(b), b);
        setBalanceLabel($('#modal_client_balance'), fmtBalance(b), b);

        let after = null;
        if (b !== null) {
            const net = getNet();
            const paid = Math.min(Math.max(parseFloat($('#modal_paid_cash').val()) || 0, 0), net);
            const unpaid = net - paid;
            after = isReturnMode() ? b - unpaid : b + unpaid;
        }
        setBalanceLabel($('#modal_client_balance_after'), fmtBalance(after), after);
    }

    function loadClientBalance() {
        const id = $('#posClientSelect').val();
        clientBalance = null;
        paintBalance();
        if (!id) return;
        const editId = $('#edit_order_id').val() || 0;
        const key = id + ':' + editId;
        const req = balanceCache[key] || (balanceCache[key] = $.getJSON('ajax/account_balance.php', { id: id, exclude_op: editId }));
        req.done(function(res) {
            if ($('#posClientSelect').val() !== id) return;
            clientBalance = (res && res.success) ? (parseFloat(res.balance) || 0) : null;
            paintBalance();
        }).fail(function() {
            delete balanceCache[key];
        });
    }

    $(document).on('change', '#posClientSelect', loadClientBalance);

    function refreshChange() {
        const ret = isReturnMode();
        const mode = currentPayMode();
        const paid = parseFloat($('#modal_paid_cash').val()) || 0;
        const net = getNet();
        let value;
        if (mode === 'credit') {
            value = Math.max(net - paid, 0);
        } else {
            value = Math.max(paid - net, 0);
        }
        $('#modal_change').text(value.toFixed(2) + '  ');
        paintBalance();
        // مردود نقدي: مفيش "باقي" يتصرف
        $('#modal_change').closest('.col-12').toggleClass('d-none', ret && mode === 'cash');
    }

    function applyPayModeUI() {
        const ret = isReturnMode();
        const client = selectedClient();
        const canCredit = ret ? !!POS_PERMS['return'] : !!POS_PERMS.credit;
        const $credit = $('#payModeCredit');
        const $creditLabel = $('#payModeCreditLabel');
        const $warn = $('#payModeWarn');
        let warn = '';

        $('#modal_client_name').text(client.name || '—');

        if ($credit.length) {
            const creditBlocked = !canCredit || client.cashOnly;
            $credit.prop('disabled', creditBlocked);
            $creditLabel.toggleClass('disabled', creditBlocked).toggleClass('d-none', !canCredit);
            if (canCredit && client.cashOnly) {
                warn = 'العميل ده تعامل نقدي فقط — الآجل غير متاح';
            }
            if (creditBlocked && $credit.is(':checked')) {
                $('#payModeCash').prop('checked', true);
            }
        }
        $warn.text(warn).toggleClass('d-none', warn === '');

        const mode = currentPayMode();
        $('#modal_net_title').text(ret ? 'المبلغ المرتجع للعميل' : 'المبلغ المطلوب للدفع');
        $('#payModeCashLabel').html('<i class="fas fa-money-bill-wave me-1"></i> ' + (ret ? 'رد نقدي' : 'نقدي'));
        $creditLabel.html('<i class="fas fa-book me-1"></i> ' + (ret ? 'على حساب العميل' : 'آجل (على حساب العميل)'));

        if (mode === 'credit') {
            $('#modal_paid_title').text(ret ? 'المردود نقداً الآن (اختياري)' : 'المدفوع الآن (اختياري)');
            $('#modal_change_title').text(ret ? 'يُخصم من حساب العميل' : 'المتبقي آجل على العميل');
        } else {
            $('#modal_paid_title').text(ret ? 'المبلغ المردود نقداً' : 'المبلغ المدفوع (نقدياً)');
            $('#modal_change_title').text('الباقي للعميل (الصرف)');
        }
        refreshChange();
    }

    $('#paymentModal').on('shown.bs.modal', function() {
        let net = getNet();
        $('#modal_net_large').text(net.toFixed(2) + '  ');
        $('#payModeCash').prop('checked', true);
        setPaidDefault();
        applyPayModeUI();
        if (window.openedByPlus) {
            $('#btn_save_print').focus();
            window.openedByPlus = false;
        } else {
            $('#modal_paid_cash').focus().select();
        }
    });

    $(document).on('change', 'input[name="pay_mode"]', function() {
        setPaidDefault();
        applyPayModeUI();
        $('#modal_paid_cash').focus().select();
    });

    $('#modal_paid_cash').on('input', refreshChange);

    // خصم الفاتورة من شاشة الدفع: الصافي والمدفوع الافتراضي بيتحدّثوا فوراً
    function refreshModalAmounts() {
        $('#modal_net_large').text(getNet().toFixed(2) + '  ');
        setPaidDefault();
        applyPayModeUI();
    }
    $('#modal_discperc').on('input', function() {
        headDiscSource = 'pct';
        updateTotal();
        refreshModalAmounts();
    });
    $('#modal_discount').on('input', function() {
        headDiscSource = 'val';
        updateTotal();
        refreshModalAmounts();
    });

    // تبديل وضع المردود
    function setReturnMode(on) {
        $('#posReturnFlag').val(on ? '1' : '0');
        $('#posProTybe').val(on ? '11' : '9');
        $('#returnBanner').toggleClass('d-none', !on);
        $('.supermarket-invoice-card').toggleClass('border border-3 border-danger', on);
        $('#btnReturnMode')
            .toggleClass('btn-danger', on)
            .toggleClass('btn-outline-danger', !on)
            .html(on
                ? '<i class="fas fa-undo-alt me-1"></i> إلغاء المردود'
                : '<i class="fas fa-undo-alt me-1"></i> مردود');
        $('#btn_save').html(on
            ? '<i class="fas fa-save me-2"></i> حفظ المردود (Enter)'
            : '<i class="fas fa-save me-2"></i> حفظ (Enter)');
        $('#btn_save_print').html(on
            ? '<i class="fas fa-print me-2"></i> حفظ المردود + طباعة'
            : '<i class="fas fa-print me-2"></i> حفظ + طباعة');
    }

    $('#btnReturnMode').on('click', function() {
        setReturnMode(!isReturnMode());
        $('#barcodeInput').focus();
    });

    // بحث في العملاء بالاسم أو الكود أو الهاتف
    (function initClientSearch() {
        const $sel = $('#posClientSelect');
        if (!$sel.length || !$.fn.select2) return;
        $sel.select2({
            dir: 'rtl',
            language: 'ar',
            width: '100%',
            placeholder: 'ابحث عن عميل...',
            matcher: function(params, data) {
                const term = $.trim(params.term || '').toLowerCase();
                if (term === '') return data;
                const el = data.element;
                const hay = [
                    data.text || '',
                    el ? (el.getAttribute('data-code') || '') : '',
                    el ? (el.getAttribute('data-phone') || '') : ''
                ].join(' ').toLowerCase();
                return term.split(/\s+/).every(function(w) { return hay.indexOf(w) !== -1; }) ? data : null;
            }
        });
        $sel.on('select2:close', function() {
            setTimeout(function() { $('#barcodeInput').focus(); }, 0);
        });
    })();

    loadClientBalance();

    // عميل جديد من الفاتورة (+)
    $('#newClientModal').on('shown.bs.modal', function() {
        $('#newClientName').trigger('focus');
    });
    $('#newClientModal').on('hidden.bs.modal', function() {
        $('#newClientForm')[0].reset();
        $('#newClientError').addClass('d-none').text('');
        $('#barcodeInput').focus();
    });
    $('#newClientForm').on('submit', function(e) {
        e.preventDefault();
        const $err = $('#newClientError');
        const $btn = $('#newClientSave');
        const name = $.trim($('#newClientName').val());
        if (name === '') {
            $err.text('اسم العميل مطلوب').removeClass('d-none');
            return;
        }
        $err.addClass('d-none');
        $btn.prop('disabled', true);
        $.ajax({
            url: 'ajax/add_client_ajax.php',
            method: 'POST',
            data: $(this).serialize(),
            dataType: 'json'
        }).done(function(res) {
            if (res && res.success) {
                const $sel = $('#posClientSelect');
                const $opt = $('<option>')
                    .val(res.id)
                    .text(res.name)
                    .attr('data-cash-only', '0')
                    .attr('data-code', res.code || '')
                    .attr('data-phone', res.phone || '')
                    .attr('data-price-list', res.price_list || 1);
                $sel.append($opt).val(res.id).trigger('change');
                const el = document.getElementById('newClientModal');
                if (window.bootstrap && bootstrap.Modal) {
                    bootstrap.Modal.getOrCreateInstance(el).hide();
                } else {
                    $(el).modal('hide');
                }
            } else {
                $err.text((res && res.message) || 'تعذر حفظ العميل').removeClass('d-none');
            }
        }).fail(function() {
            $err.text('تعذر الاتصال بالسيرفر').removeClass('d-none');
        }).always(function() {
            $btn.prop('disabled', false);
        });
    });

    // Submit on Enter in Payment Modal
    $('#modal_paid_cash').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            submitSupermarketPOS('save');
        }
    });

    // Dynamic Row Calculations
    // خصم السطر: قيمة (5) أو نسبة (10%) من قيمة السطر. بيتخزّن في itmdisc[] كقيمة إجمالية للسطر.
    function lineDiscount($row, base) {
        const $input = $row.find('.lineDiscInput');
        let disc;
        let pct;
        if ($input.length) {
            const raw = ($input.val() || '').toString().trim().replace(',', '.');
            if (raw.slice(-1) === '%') {
                pct = parseFloat(raw) || 0;
                disc = base * pct / 100;
            } else {
                disc = parseFloat(raw) || 0;
                pct = base > 0 ? disc / base * 100 : 0;
            }
        } else {
            // مفيش خانة خصم (مفيش صلاحية): نحافظ على الخصم المحفوظ في فاتورة التعديل
            disc = parseFloat($row.find('input[name="itmdisc[]"]').val()) || 0;
            pct = base > 0 ? disc / base * 100 : 0;
        }
        disc = Math.min(Math.max(disc, 0), Math.max(base, 0));
        pct = base > 0 ? Math.min(Math.max(disc / base * 100, 0), 100) : 0;
        return { disc: disc, pct: pct };
    }

    // إعادة حساب سطر: الإجمالي = الكمية × السعر − الخصم
    function recalcRow($row) {
        const qty = parseFloat($row.find('.quantityInput').val()) || 0;
        const price = parseFloat($row.find('.priceInput').val()) || 0;
        const base = qty * price;
        const d = lineDiscount($row, base);
        $row.find('input[name="itmdisc[]"]').val(d.disc.toFixed(3));
        $row.find('input[name="itmdisc_pct[]"]').val(d.pct.toFixed(2));
        $row.find('.subtotal').val((base - d.disc).toFixed(2));
    }

    $(document).on('input', '.quantityInput, .priceInput, .lineDiscInput', function() {
        recalcRow($(this).closest('tr'));
        updateTotal();
    });

    // تغيير القيمة: يعدّل السعر أو الكمية حسب الإعدادات (القيمة = كمية × سعر − خصم)
    const lineEdit = window.KODY_LINE_EDIT || { price: false, value: false, affects: 'price' };
    $(document).on('input', '.subtotal:not([readonly])', function() {
        let row = $(this).closest('tr');
        let value = parseFloat($(this).val()) || 0;
        let disc = parseFloat(row.find('input[name="itmdisc[]"]').val()) || 0;
        let qtyInput = row.find('.quantityInput');
        let priceInput = row.find('.priceInput');
        if (lineEdit.affects === 'qty') {
            let price = parseFloat(priceInput.val()) || 0;
            if (price > 0) qtyInput.val(parseFloat(((value + disc) / price).toFixed(3)));
        } else {
            let qty = parseFloat(qtyInput.val()) || 0;
            if (qty > 0) priceInput.val(parseFloat(((value + disc) / qty).toFixed(4)));
        }
        updateTotal();
    });
    $(document).on('change', '.subtotal:not([readonly])', function() {
        recalcRow($(this).closest('tr'));
        updateTotal();
    });

    function closeQtyFracMenu() {
        $('#qtyFracMenu').attr('hidden', true).removeData('row');
    }

    function openQtyFracMenu(btn) {
        let menu = $('#qtyFracMenu');
        let rect = btn.getBoundingClientRect();
        let menuWidth = 168;
        let left = rect.left + (rect.width / 2) - (menuWidth / 2);
        left = Math.max(8, Math.min(left, window.innerWidth - menuWidth - 8));
        let top = rect.bottom + 4;
        if (top + 48 > window.innerHeight) {
            top = Math.max(8, rect.top - 52);
        }
        menu.css({ top: top + 'px', left: left + 'px' }).removeAttr('hidden').data('row', $(btn).closest('tr'));
    }

    $(document).on('click', '.qty-frac-btn', function(e) {
        e.preventDefault();
        e.stopPropagation();
        let menu = $('#qtyFracMenu');
        let sameRow = menu.data('row') && menu.data('row')[0] === $(this).closest('tr')[0];
        if (!menu.attr('hidden') && sameRow) {
            closeQtyFracMenu();
            return;
        }
        openQtyFracMenu(this);
    });

    $(document).on('click', '.qty-frac', function(e) {
        e.preventDefault();
        e.stopPropagation();
        let row = $('#qtyFracMenu').data('row');
        let qty = parseFloat($(this).data('qty')) || 0;
        if (row && row.length && qty > 0) {
            let qtyInput = row.find('.quantityInput');
            qtyInput.val(qty.toFixed(3));
            qtyInput.trigger('input');
        }
        closeQtyFracMenu();
        $('#barcodeInput').focus();
    });

    $(document).on('click', function(e) {
        if (!$(e.target).closest('.qty-frac-btn, #qtyFracMenu').length) {
            closeQtyFracMenu();
        }
    });

    $(window).on('scroll resize', closeQtyFracMenu);
    $('#itemDataContainer').on('scroll', closeQtyFracMenu);

    // Delete Row
    $(document).on('click', '.delRow', function() {
        $(this).closest('tr').remove();
        updateTotal();
        $('#barcodeInput').focus();
    });

    // وحدات الكاشير — بحث محلي صغير
    $('#cashierTouchSearch').on('input', function() {
        let q = ($(this).val() || '').toString().trim().toLowerCase();
        $('#cashierTouchGrid .cashier-touch-btn').each(function() {
            let name = ($(this).find('.cashier-touch-name').text() || '').toLowerCase();
            let unit = ($(this).find('.cashier-touch-unit').text() || '').toLowerCase();
            let show = !q || name.indexOf(q) !== -1 || unit.indexOf(q) !== -1;
            $(this).toggleClass('is-hidden', !show);
        });
    });

    // وحدات الكاشير — لمس للإضافة
    $(document).on('click', '.cashier-touch-btn', function() {
        let raw = $(this).attr('data-item');
        if (!raw) return;
        try {
            let item = typeof raw === 'string' ? JSON.parse(raw) : raw;
            if (!item || !item.id) return;
            $(this).addClass('is-pressed');
            setTimeout(() => $(this).removeClass('is-pressed'), 120);
            addItemToTable(item, 1);
            $('#barcodeInput').focus();
        } catch (e) {
            console.error('cashier touch parse error', e);
        }
    });

    function searchItemSupermarket(barcode) {
        // باركود الميزان بيتفكّ في السيرفر (item.scale_qty)
        $.ajax({
            url: 'ajax/search_item_supermarket.php',
            method: 'POST',
            data: { barcode: barcode },
            success: function(response) {
                try {
                    let data = typeof response === 'string' ? JSON.parse(response) : response;
                    if (data.success) {
                        let qtyToAdd = parseFloat(data.item.scale_qty) > 0 ? parseFloat(data.item.scale_qty) : 1;
                        addItemToTable(data.item, qtyToAdd);
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'غير موجود',
                            text: 'الصنف غير موجود أو محذوف',
                            timer: 1500,
                            showConfirmButton: false
                        });
                    }
                } catch (e) {
                    console.error("Parse error:", e);
                }
            },
            error: function() {
                Swal.fire('خطأ', 'فشل الاتصال بالخادم', 'error');
            }
        });
    }

    function addItemToTable(item, qtyToAdd) {
        let table = $('#itemData');
        let existingRow = table.find(`tr[data-itemid="${item.barcode}"]`);

        if (existingRow.length > 0) {
            let qtyInput = existingRow.find('.quantityInput');
            let newQty = parseFloat(qtyInput.val()) + qtyToAdd;
            qtyInput.val(newQty.toFixed(3)); // allow 3 decimals for weights
            recalcRow(existingRow);
            updateTotal();
        } else {
            let rowCount = table.find('tr').length + 1;
            let linePrice = priceFromItem(item);
            let subtotal = qtyToAdd * linePrice;
            
            let html = `
                <tr class="item-card-order" data-itemid="${item.barcode}" data-price1="${parseFloat(item.price1 != null ? item.price1 : item.price) || 0}" data-price2="${parseFloat(item.price2) || 0}" data-price3="${parseFloat(item.price3) || 0}">
                    <td class="text-center fw-bold text-muted">${rowCount}</td>
                    <td>
                        <input type="hidden" value='${item.id}' name="itmname[]">
                        <input type="hidden" class="barcode" value="${item.barcode}">
                        <input type="hidden" name="u_val[]" value="${item.u_val || 1}">
                        <span class="fw-bold fs-6">${item.name}</span>
                    </td>
                    <td class="text-center unit-cell fw-bold text-primary">${item.unit_label || item.unit_name || ''}</td>
                    <td>
                        <div class="qty-cell">
                            <input type="number" class="form-control form-control-lg text-center quantityInput fw-bold text-primary" 
                                   value="${qtyToAdd}" name="itmqty[]" min="0.001" step="0.001">
                            <button type="button" class="btn btn-outline-secondary qty-frac-btn" title="كسر الكمية" aria-label="كسر الكمية"><i class="fas fa-divide"></i></button>
                        </div>
                    </td>
                    <td>
                        <input type="number" class="form-control text-center priceInput fw-bold" 
                               value="${linePrice.toFixed(2)}" name="itmprice[]" step="any" ${lineEdit.price ? '' : 'readonly'}>
                    </td>
                    ${POS_PERMS.discount ? `<td>
                        <input type="text" class="form-control text-center lineDiscInput fw-bold" inputmode="decimal" autocomplete="off" placeholder="0">
                    </td>` : ''}
                    <td>
                        <input type="hidden" name="itmdisc[]" value="0">
                        <input type="hidden" name="itmdisc_pct[]" value="0">
                        <input type="text" class="form-control text-center subtotal fw-bold bg-light text-danger fs-5 border-0" 
                               ${lineEdit.value ? '' : 'readonly'} value="${subtotal.toFixed(2)}" name="itmval[]">
                    </td>
                    <td class="text-center">
                        <button type="button" class="btn btn-danger btn-lg delRow"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
            `;
            table.prepend(html); // add to top
            updateTotal();
            initUnitSelect(table.find('tr.item-card-order').first());
        }
    }

    // ==========================================
    // تغيير وحدة الصنف في سطر الفاتورة
    // ==========================================
    const unitsCache = {};

    function fetchItemUnits(itemId) {
        if (!unitsCache[itemId]) {
            unitsCache[itemId] = $.getJSON('ajax/item_units.php', { item_id: itemId }).then(
                function(res) { return (res && res.success) ? res.units : []; },
                function() { delete unitsCache[itemId]; return []; }
            );
        }
        return unitsCache[itemId];
    }

    function rowUVal($row) {
        return parseFloat($row.find('input[name="u_val[]"]').val()) || 1;
    }

    // لو الصنف له أكتر من وحدة نحوّل خلية الوحدة لقائمة اختيار
    function initUnitSelect($row) {
        const itemId = $row.find('input[name="itmname[]"]').val();
        if (!itemId) return;
        fetchItemUnits(itemId).done(function(units) {
            if (!units || units.length < 2) return;
            const current = rowUVal($row);
            const $cell = $row.find('td.unit-cell');
            const $sel = $('<select class="form-select form-select-sm unit-select fw-bold text-primary" style="min-width:90px;"></select>');
            let matched = false;
            units.forEach(function(u) {
                const $opt = $('<option>').val(u.u_val).text(u.name).data('unit', u);
                if (Math.abs(u.u_val - current) < 0.0001) {
                    $opt.prop('selected', true);
                    matched = true;
                }
                $sel.append($opt);
            });
            if (!matched) {
                $sel.prepend($('<option>').val(current).text($cell.text().trim() || ('× ' + current)).prop('selected', true));
            }
            $cell.empty().append($sel);
        });
    }

    $(document).on('change', '.unit-select', function() {
        const $row = $(this).closest('tr');
        const u = $(this).find('option:selected').data('unit');
        if (!u) return;

        const itemId = $row.find('input[name="itmname[]"]').val();
        const oldUVal = rowUVal($row);
        const oldPrice = parseFloat($row.find('.priceInput').val()) || 0;
        const qty = parseFloat($row.find('.quantityInput').val()) || 0;

        // نفس الصنف بنفس الوحدة موجود في سطر تاني: ندمج الكمية فيه
        const $dup = $('#itemData tr.item-card-order').not($row).filter(function() {
            return $(this).find('input[name="itmname[]"]').val() === itemId
                && Math.abs(rowUVal($(this)) - u.u_val) < 0.0001;
        }).first();
        if ($dup.length) {
            const $dupQty = $dup.find('.quantityInput');
            const newQty = (parseFloat($dupQty.val()) || 0) + qty;
            $dupQty.val(newQty.toFixed(3));
            $dup.find('.quantityInput').trigger('input');
            $row.remove();
            updateTotal();
            $('#barcodeInput').focus();
            return;
        }

        $row.find('input[name="u_val[]"]').val(u.u_val);
        if (u.barcode) {
            $row.find('input.barcode').val(u.barcode);
            $row.attr('data-itemid', u.barcode);
        }
        $row.attr({ 'data-price1': u.price1, 'data-price2': u.price2, 'data-price3': u.price3 });
        $row.data({ price1: u.price1, price2: u.price2, price3: u.price3 });

        let price = priceFromValues(u.price1, u.price2, u.price3, selectedInvoicePriceList());
        if (!(price > 0) && oldUVal > 0) {
            // الوحدة الجديدة مالهاش سعر: نحسبه بنسبة المعامل من سعر الوحدة القديمة
            price = oldPrice / oldUVal * u.u_val;
        }
        $row.find('.priceInput').val(price.toFixed(2)).trigger('input');
        $('#barcodeInput').focus();
    });

    // أسطر فاتورة التعديل (جاية من السيرفر)
    $('#itemData tr.item-card-order').each(function() {
        initUnitSelect($(this));
        recalcRow($(this));
    });
    updateTotal();

    $(document).on('change', '#invoicePriceList', function() {
        $('#itemData tr').each(function() {
            var row = $(this);
            var price = priceFromValues(row.data('price1'), row.data('price2'), row.data('price3'), selectedInvoicePriceList());
            row.find('.priceInput').val(price.toFixed(2)).trigger('input');
        });
    });

    function updateTotal() {
        let total = 0;
        let totalQty = 0;
        
        $('.subtotal').each(function() {
            total += parseFloat($(this).val()) || 0;
        });
        
        $('.quantityInput').each(function() {
            totalQty += parseFloat($(this).val()) || 0;
        });

        // خصم الفاتورة: آخر حقل اتعدّل (نسبة أو قيمة) هو اللي بيحدد
        let headDisc = 0;
        let headPct = 0;
        const $discVal = $('#modal_discount');
        const $discPct = $('#modal_discperc');
        if ($discVal.length) {
            if (headDiscSource === 'pct') {
                headPct = Math.min(Math.max(parseFloat($discPct.val()) || 0, 0), 100);
                headDisc = total * headPct / 100;
            } else {
                headDisc = Math.max(parseFloat($discVal.val()) || 0, 0);
            }
        } else {
            // مفيش صلاحية خصم: نحافظ على خصم الفاتورة المحفوظ (فاتورة التعديل)
            headDisc = Math.max(parseFloat($('#discount').val()) || 0, 0);
        }
        headDisc = Math.min(headDisc, Math.max(total, 0));
        headPct = total > 0 ? headDisc / total * 100 : 0;
        if ($discVal.length) {
            if (headDiscSource === 'pct') {
                $discVal.val(headDisc ? headDisc.toFixed(2) : 0);
            } else {
                $discPct.val(headPct ? headPct.toFixed(2) : 0);
                if (headDisc !== (parseFloat($discVal.val()) || 0)) {
                    $discVal.val(headDisc.toFixed(2)); // اتقصّ لحد إجمالي الفاتورة
                }
            }
        }
        const net = total - headDisc;

        $('#total').val(total.toFixed(2));
        $('#discount').val(headDisc.toFixed(2));
        $('#discount_pct').val(headPct.toFixed(2));
        $('#net_val').val(net.toFixed(2));
        $('#net_display').text(net.toFixed(2));
        $('#head_disc_note').text(headDisc > 0 ? '(بعد خصم ' + headDisc.toFixed(2) + ')' : '')
            .toggleClass('d-none', !(headDisc > 0));
        $('#modal_gross_total').text(total.toFixed(2));
        $('#total_qty_display').text(totalQty.toFixed(2));
        
        // update row numbers
        $('#itemData tr').each(function(index) {
            $(this).find('td:first').text(index + 1);
        });
    }

    window.clearAllItems = function() {
        Swal.fire({
            title: 'هل أنت متأكد؟',
            text: "سيتم مسح جميع الأصناف من الفاتورة",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'نعم، امسح',
            cancelButtonText: 'إلغاء'
        }).then((result) => {
            if (result.isConfirmed) {
                $('#itemData').empty();
                updateTotal();
                $('#barcodeInput').focus();
            }
        });
    }

    // Submit Logic overrides
    window.submitSupermarketPOS = function(action) {
        if ($('.item-card-order').length === 0) {
            Swal.fire('تنبيه', 'الفاتورة فارغة', 'warning');
            return false;
        }

        const form = document.getElementById('posForm');
        
        const ret = isReturnMode();
        const mode = currentPayMode();
        const client = selectedClient();
        let paidCash = parseFloat($('#modal_paid_cash').val()) || 0;
        let net = getNet();

        const warnPay = function(msg) {
            Swal.fire('تنبيه', msg, 'warning');
            return false;
        };

        if (!client.id) {
            return warnPay('اختر العميل أولاً');
        }
        if (paidCash < 0) {
            return warnPay('المبلغ المدفوع لا يمكن أن يكون سالباً');
        }

        if (ret) {
            if (paidCash > net + MONEY_EPS) {
                return warnPay('الرد النقدي أكبر من قيمة المردود');
            }
            if (mode === 'credit') {
                if (client.cashOnly) {
                    return warnPay('العميل ده تعامل نقدي فقط — لازم رد نقدي كامل');
                }
            } else if (paidCash < net - MONEY_EPS) {
                return warnPay('الرد النقدي لازم يساوي قيمة المردود، أو اختر "على حساب العميل"');
            }
        } else if (paidCash < net - MONEY_EPS) {
            if (mode !== 'credit') {
                return warnPay('المبلغ المدفوع أقل من الإجمالي. اختر "آجل" لو عايز تبيع بالآجل');
            }
            if (client.cashOnly) {
                return warnPay('العميل ده تعامل نقدي فقط — لا يقبل البيع الآجل');
            }
        }

        // مردود: الرد النقدي ميزيدش عن قيمة المردود
        if (ret && paidCash > net) {
            paidCash = net;
        }

        // الصندوق: اللي اختاره الكاشير في الفاتورة، وإلا أول صندوق
        let fundId = $('select[name="fund_id"]').val() || $('#payment_fund_id').val();

        // Setup hidden fields for the backend `doadd_invoice.php`
        $(form).find('input.pos-pay-field').remove();
        const addField = function(name, value) {
            $('<input>').addClass('pos-pay-field').attr({type: 'hidden', name: name, value: value}).appendTo(form);
        };
        addField('paid_cash', paidCash);
        addField('paid', paidCash); // compatibility
        addField('payment_fund_id', fundId);
        addField('submit', action);

        // form.submit();
        HTMLFormElement.prototype.submit.call(form);
    }
});

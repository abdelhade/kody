$(document).ready(function() {
    let currentQty = 1;
    // مصدر خصم الفاتورة: 'val' = قيمة، 'pct' = نسبة (آخر حقل اتعدّل)
    let headDiscSource = 'val';
    // رصيد العميل المختار (مدين − دائن): موجب = عليه، سالب = له، null = لسه بيتحمّل
    let clientBalance = null;
    const balanceCache = {};

    // Focus on barcode input initially and continually
    $('#barcodeInput').focus();

    $('#toggle_invoice_profit').on('change', function() {
        $('#invoice_profit_display').toggleClass('d-none', !this.checked);
    });
    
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
        } else if (e.key === 'F2' || (e.altKey && e.key === 's')) {
            // بحث الأصناف بالاسم
            e.preventDefault();
            $('#searchInput').focus().select();
        } else if (e.key === 'F3') {
            // بحث وحدات الكاشير
            e.preventDefault();
            $('#cashierTouchSearch').focus().select();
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
                    data: { term: query, store_id: $('select[name="store_id"]').val() || 0 },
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
                    data: { term: request.term, store_id: $('select[name="store_id"]').val() || 0 },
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
    function currentPayMode() { return $('#payModeSelect').val() || 'cash'; }
    function getNet() { return parseFloat($('#net_val').val()) || 0; }
    function selectedClient() {
        const $opt = $('#posClientSelect option:selected');
        return {
            id: $opt.val() || '',
            name: ($opt.text() || '').replace(/\s+/g, ' ').trim(),
            cashOnly: String($opt.attr('data-cash-only')) === '1'
        };
    }

    // أنواع الدفع: cash نقدي | bank بنك | mixed مختلط (كاش + بنك) | credit آجل
    function usesCash(mode) { return mode === 'cash' || mode === 'mixed' || mode === 'credit'; }
    function usesBank(mode) { return mode === 'bank' || mode === 'mixed'; }
    function readAmount(sel) { return Math.max(parseFloat($(sel).val()) || 0, 0); }
    function getPaidCash() { return usesCash(currentPayMode()) ? readAmount('#modal_paid_cash') : 0; }
    function getPaidBank() { return usesBank(currentPayMode()) ? readAmount('#modal_paid_bank') : 0; }
    function getPaidTotal() { return getPaidCash() + getPaidBank(); }

    // المدفوع الافتراضي: نقدي = الصافي كله، بنك = الصافي كله بالبنك، مختلط = كاش بالكامل (ويتوزّع عند التعديل)، آجل = صفر
    function setPaidDefault() {
        const mode = currentPayMode();
        const net = getNet();
        $('#modal_paid_cash').val((mode === 'credit' || mode === 'bank' ? 0 : net).toFixed(2));
        $('#modal_paid_bank').val((mode === 'bank' ? net : 0).toFixed(2));
    }

    // المختلط: تعديل أحد المبلغين يكمّل التاني تلقائياً لحد الصافي
    function balanceMixed(changed) {
        if (currentPayMode() !== 'mixed') return;
        const net = getNet();
        if (changed === 'cash') {
            $('#modal_paid_bank').val(Math.max(net - readAmount('#modal_paid_cash'), 0).toFixed(2));
        } else {
            $('#modal_paid_cash').val(Math.max(net - readAmount('#modal_paid_bank'), 0).toFixed(2));
        }
    }

    // قائمة الصناديق في شاشة الدفع من نفس قائمة الصندوق في الفاتورة (فيها قيود الافتراضيات)
    function syncFundOptions() {
        const $src = $('select[name="fund_id"]');
        $('#payment_fund_id').html($src.html()).val($src.val());
    }
    $(document).on('change', '#payment_fund_id', function() {
        $('select[name="fund_id"]').val($(this).val());
    });

    function focusPaidField() {
        const mode = currentPayMode();
        $(usesCash(mode) ? '#modal_paid_cash' : '#modal_paid_bank').focus().select();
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
            const paid = Math.min(getPaidTotal(), net);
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
        const paid = getPaidTotal();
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
        $('#modal_change').closest('.col-12').toggleClass('d-none', ret && mode !== 'credit');
    }

    function applyPayModeUI() {
        const ret = isReturnMode();
        const client = selectedClient();
        const canCredit = ret ? !!POS_PERMS['return'] : !!POS_PERMS.credit;
        const $credit = $('#payModeSelect option[value="credit"]');
        const $warn = $('#payModeWarn');
        let warn = '';

        $('#modal_client_name').text(client.name || '—');

        if ($credit.length) {
            const creditBlocked = !canCredit || client.cashOnly;
            $credit.prop('disabled', creditBlocked).prop('hidden', !canCredit);
            if (canCredit && client.cashOnly) {
                warn = 'العميل ده تعامل نقدي فقط — الآجل غير متاح';
            }
            if (creditBlocked && currentPayMode() === 'credit') {
                $('#payModeSelect').val('cash');
            }
        }
        $warn.text(warn).toggleClass('d-none', warn === '');

        const mode = currentPayMode();
        $('#modal_net_title').text(ret ? 'المبلغ المرتجع للعميل' : 'المبلغ المطلوب للدفع');
        $('#payModeSelect option[value="cash"]').text(ret ? 'رد نقدي' : 'نقدي');
        $('#payModeSelect option[value="bank"]').text(ret ? 'رد بنك' : 'بنك');
        $('#payModeSelect option[value="mixed"]').text('مختلط (كاش + بنك)');
        $credit.text(ret ? 'على حساب العميل' : 'آجل (على حساب العميل)');

        // إظهار حقول الكاش (الصندوق + المبلغ) و/أو البنك (الحساب + المبلغ) حسب نوع الدفع
        $('#payCashBlock').toggleClass('d-none', !usesCash(mode));
        $('#payBankBlock').toggleClass('d-none', !usesBank(mode)).toggleClass('mt-3', usesCash(mode));

        if (mode === 'credit') {
            $('#modal_paid_title').text(ret ? 'المردود نقداً الآن (اختياري)' : 'المدفوع الآن (اختياري)');
            $('#modal_change_title').text(ret ? 'يُخصم من حساب العميل' : 'المتبقي آجل على العميل');
        } else {
            const titles = {
                cash: ret ? 'المبلغ المردود نقداً' : 'المبلغ المدفوع (نقدياً)',
                bank: ret ? 'المبلغ المردود بالبنك' : 'المبلغ المدفوع (بنك / شبكة)',
                mixed: ret ? 'المردود (كاش + بنك)' : 'المبلغ المدفوع (كاش + بنك)'
            };
            $('#modal_paid_title').text(titles[mode] || titles.cash);
            $('#modal_change_title').text('الباقي للعميل (الصرف)');
        }
        refreshChange();
    }

    $('#paymentModal').on('shown.bs.modal', function() {
        let net = getNet();
        $('#modal_net_large').text(net.toFixed(2) + '  ');
        $('#payModeSelect').val('cash');
        syncFundOptions();
        setPaidDefault();
        applyPayModeUI();
        if (window.openedByPlus) {
            $('#btn_save_print').focus();
            window.openedByPlus = false;
        } else {
            focusPaidField();
        }
    });

    $(document).on('change', '#payModeSelect', function() {
        setPaidDefault();
        applyPayModeUI();
        focusPaidField();
    });

    $('#modal_paid_cash').on('input', function() { balanceMixed('cash'); refreshChange(); });
    $('#modal_paid_bank').on('input', function() { balanceMixed('bank'); refreshChange(); });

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
    $('#modal_paid_cash, #modal_paid_bank').on('keypress', function(e) {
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

    // تنبيه على مستوى الصف لو سعر البيع الصافي للوحدة أقل من سعر التكلفة
    function updateBelowCostBadge($row) {
        const cost = parseFloat($row.attr('data-cost')) || 0;
        const $badge = $row.find('.below-cost-badge');
        if (!$badge.length) return;
        if (cost <= 0) {
            $badge.addClass('d-none');
            return;
        }
        const qty = parseFloat($row.find('.quantityInput').val()) || 0;
        const price = parseFloat($row.find('.priceInput').val()) || 0;
        const disc = parseFloat($row.find('input[name="itmdisc[]"]').val()) || 0;
        const effectivePrice = qty > 0 ? ((qty * price - disc) / qty) : price;
        $badge.toggleClass('d-none', !(effectivePrice < cost - 0.0001));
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
        updateBelowCostBadge($row);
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
        updateBelowCostBadge(row);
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
            data: { barcode: barcode, store_id: $('select[name="store_id"]').val() || 0 },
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

    function getItemUsedBaseQty(itemId, excludeRow) {
        let total = 0;
        $('#itemData tr.item-card-order').each(function() {
            if (excludeRow && this === excludeRow[0]) return;
            const rid = $(this).find('input[name="itmname[]"]').val();
            if (String(rid) === String(itemId)) {
                const q = parseFloat($(this).find('.quantityInput').val()) || 0;
                const uv = parseFloat($(this).find('input[name="u_val[]"]').val()) || 1;
                total += q * (uv > 0 ? uv : 1);
            }
        });
        return total;
    }

    function warnNegativeStock(itemName, needed, available) {
        const fmt = n => parseFloat(Number(n).toFixed(3));
        return Swal.fire({
            icon: 'warning',
            title: 'رصيد المخزن لا يكفي',
            text: `الصنف "${itemName}" — الكمية المطلوبة (${fmt(needed)}) أكبر من الرصيد المتاح في المخزن (${fmt(available)})`,
            confirmButtonText: 'حسناً'
        });
    }

    function addItemToTable(item, qtyToAdd) {
        let table = $('#itemData');
        let existingRow = table.find(`tr[data-itemid="${item.barcode}"]`);
        const preventNeg = !POS_PERMS.sell_negative && !isReturnMode();
        const itemUVal = parseFloat(item.u_val) > 0 ? parseFloat(item.u_val) : 1;

        if (existingRow.length > 0) {
            let qtyInput = existingRow.find('.quantityInput');
            let newQty = parseFloat(qtyInput.val()) + qtyToAdd;
            if (preventNeg) {
                const rawStoreQty = existingRow.attr('data-store-qty');
                if (rawStoreQty !== undefined && rawStoreQty !== '') {
                    const available = parseFloat(rawStoreQty);
                    const rowUv = parseFloat(existingRow.find('input[name="u_val[]"]').val()) || 1;
                    const needed = getItemUsedBaseQty(item.id, existingRow) + (newQty * (rowUv > 0 ? rowUv : 1));
                    if (!isNaN(available) && needed > available + 0.0000001) {
                        warnNegativeStock(item.name, needed, available);
                        return;
                    }
                }
            }
            qtyInput.val(newQty.toFixed(3)); // allow 3 decimals for weights
            recalcRow(existingRow);
            updateTotal();
        } else {
            let hasStoreQty = item.store_qty !== undefined && item.store_qty !== null && item.store_qty !== '';
            let storeQtyVal = hasStoreQty ? parseFloat(item.store_qty) : null;
            if (preventNeg && storeQtyVal !== null && !isNaN(storeQtyVal)) {
                const needed = getItemUsedBaseQty(item.id, null) + (qtyToAdd * itemUVal);
                if (needed > storeQtyVal + 0.0000001) {
                    warnNegativeStock(item.name, needed, storeQtyVal);
                    return;
                }
            }
            let rowCount = table.find('tr').length + 1;
            let linePrice = priceFromItem(item);
            let subtotal = qtyToAdd * linePrice;
            let stockBadgeHtml = '';
            if (storeQtyVal !== null && !isNaN(storeQtyVal)) {
                if (storeQtyVal < -0.0005) {
                    stockBadgeHtml = `<span class="badge bg-warning text-dark ms-1 neg-stock-badge" title="رصيد الصنف في المخزن أقل من الصفر">رصيد المخزن سالب (${parseFloat(storeQtyVal.toFixed(3))})</span>`;
                } else if (storeQtyVal <= 0.0005) {
                    stockBadgeHtml = `<span class="badge bg-warning text-dark ms-1 zero-stock-badge" title="رصيد الصنف في المخزن صفر">المخزون مصفر</span>`;
                }
            }
            if (!stockBadgeHtml) {
                stockBadgeHtml = `<span class="badge bg-warning text-dark ms-1 neg-stock-badge d-none" title="رصيد الصنف في المخزن أقل من الصفر"></span>`;
            }
            
            let html = `
                <tr class="item-card-order" data-itemid="${item.barcode}" data-price1="${parseFloat(item.price1 != null ? item.price1 : item.price) || 0}" data-price2="${parseFloat(item.price2) || 0}" data-price3="${parseFloat(item.price3) || 0}" data-cost="${parseFloat(item.cost_price) || 0}" data-last-price="${parseFloat(item.last_price) || 0}" data-store-qty="${hasStoreQty ? storeQtyVal : ''}">
                    <td class="text-center fw-bold text-muted">${rowCount}</td>
                    <td>
                        <input type="hidden" value='${item.id}' name="itmname[]">
                        <input type="hidden" class="barcode" value="${item.barcode}">
                        <input type="hidden" name="u_val[]" value="${item.u_val || 1}">
                        <span class="fw-bold fs-6">${item.name}</span>
                        <span class="badge bg-danger ms-1 below-cost-badge d-none" title="سعر البيع أقل من سعر التكلفة">أقل من التكلفة</span>
                        ${stockBadgeHtml}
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
            const $newRow = table.find('tr.item-card-order').first();
            updateBelowCostBadge($newRow);
            paintPosPriceGuardRow($newRow);
            updateTotal();
            initUnitSelect($newRow);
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
        $row.attr({ 'data-price1': u.price1, 'data-price2': u.price2, 'data-price3': u.price3, 'data-cost': parseFloat(u.cost_price) || 0 });
        $row.data({ price1: u.price1, price2: u.price2, price3: u.price3, cost: parseFloat(u.cost_price) || 0 });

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

        const $profitBadge = $('#invoice_profit_display');
        if ($profitBadge.length) {
            let totalCost = 0;
            $('#itemData tr.item-card-order').each(function() {
                const q = parseFloat($(this).find('.quantityInput').val()) || 0;
                const c = parseFloat($(this).attr('data-cost')) || 0;
                totalCost += q * c;
            });
            const profit = (typeof isReturnMode === 'function' && isReturnMode())
                ? -(net - totalCost)
                : (net - totalCost);
            $profitBadge.text('الربح: ' + profit.toFixed(2));
            $profitBadge.toggleClass('bg-danger text-white', profit < 0)
                        .toggleClass('bg-info text-dark', profit >= 0);
        }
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

    // ==========================================
    // آخر 25 فاتورة (مودال)
    // ==========================================
    function loadLastInvoices() {
        const $body = $('#lastInvoicesBody');
        $body.html('<tr><td colspan="7" class="text-muted py-4">جاري التحميل...</td></tr>');
        $.getJSON('ajax/pos_last_invoices.php', { limit: 25 }).done(function(res) {
            $body.empty();
            const list = (res && res.success && res.invoices) ? res.invoices : [];
            if (!list.length) {
                $body.html('<tr><td colspan="7" class="text-muted py-4">لا توجد فواتير</td></tr>');
                return;
            }
            list.forEach(function(inv) {
                const $tr = $('<tr>');
                $tr.append($('<td>').addClass('fw-bold').text(inv.number));
                $tr.append($('<td>').text(inv.date + (inv.time ? ' ' + inv.time : '')));
                $tr.append($('<td>').text(inv.client || '—'));
                $tr.append($('<td>').addClass('fw-bold').text(Number(inv.net).toFixed(2)));
                $tr.append($('<td>').text(Number(inv.paid).toFixed(2)));
                $tr.append($('<td>').addClass(inv.remaining > 0.004 ? 'text-danger fw-bold' : 'text-muted').text(Number(inv.remaining).toFixed(2)));
                const $actions = $('<td>').addClass('text-nowrap');
                if (inv.print_url) {
                    $actions.append($('<a>').addClass('btn btn-sm btn-outline-primary me-1').attr({ href: inv.print_url, target: '_blank', rel: 'noopener', title: 'طباعة' })
                        .html('<i class="fas fa-print"></i>'));
                }
                if (inv.edit_url) {
                    $actions.append($('<a>').addClass('btn btn-sm btn-outline-warning').attr({ href: inv.edit_url, title: 'فتح للتعديل' })
                        .html('<i class="fas fa-edit"></i>'));
                }
                $tr.append($actions);
                $body.append($tr);
            });
        }).fail(function() {
            $body.html('<tr><td colspan="7" class="text-danger py-4">تعذر تحميل الفواتير</td></tr>');
        });
    }
    $('#lastInvoicesModal').on('show.bs.modal', loadLastInvoices);
    $('#btnReloadLastInvoices').on('click', loadLastInvoices);

    function paintPosPriceGuardRow($row) {
        if (!$row || !$row.length) return [];
        const priceGuard = window.KODY_PRICE_GUARD || {};
        const $priceInput = $row.find('.priceInput');
        const isPosReturnMode = ($('#pos_return').val() === '1') || (typeof isReturnMode !== 'undefined' && isReturnMode);
        if (isPosReturnMode || (!priceGuard.warn_cost && !priceGuard.block_cost && !priceGuard.warn_last && !priceGuard.block_last)) {
            $priceInput.removeClass('price-below-warn');
            if ($priceInput.attr('data-price-guard-hint')) {
                $priceInput.removeAttr('title data-price-guard-hint');
            }
            return [];
        }
        const name = $.trim($row.find('.item-name, td:eq(1)').first().text()) || 'صنف';
        const qty = parseFloat($row.find('input[name="itmqty[]"]').val()) || 0;
        const price = parseFloat($priceInput.val()) || 0;
        const disc = Math.max(0, parseFloat($row.find('input[name="itmdisc[]"]').val()) || 0);
        const effectivePrice = qty > 0 ? (price - (disc / qty)) : price;
        const unitCost = parseFloat($row.attr('data-cost')) || 0;
        const unitLast = parseFloat($row.attr('data-last-price')) || 0;

        const blocks = [];
        const hints = [];
        if (unitCost > 0 && effectivePrice < unitCost - 0.0001) {
            if (priceGuard.block_cost) {
                blocks.push('الصنف "' + name + '" سعر البيع أقل من سعر التكلفة (' + unitCost.toFixed(2) + ')');
                hints.push('ممنوع: أقل من سعر التكلفة (' + unitCost.toFixed(2) + ')');
            } else if (priceGuard.warn_cost) {
                hints.push('تنبيه: أقل من سعر التكلفة (' + unitCost.toFixed(2) + ')');
            }
        }
        if (unitLast > 0 && effectivePrice < unitLast - 0.0001) {
            if (priceGuard.block_last) {
                blocks.push('الصنف "' + name + '" سعر البيع أقل من سعر الشراء الأخير (' + unitLast.toFixed(2) + ')');
                hints.push('ممنوع: أقل من سعر الشراء الأخير (' + unitLast.toFixed(2) + ')');
            } else if (priceGuard.warn_last) {
                hints.push('تنبيه: أقل من سعر الشراء الأخير (' + unitLast.toFixed(2) + ')');
            }
        }

        if (hints.length) {
            $priceInput.addClass('price-below-warn').attr('title', hints.join(' | ')).attr('data-price-guard-hint', '1');
        } else {
            $priceInput.removeClass('price-below-warn');
            if ($priceInput.attr('data-price-guard-hint')) {
                $priceInput.removeAttr('title data-price-guard-hint');
            }
        }
        return blocks;
    }

    $(document).on('input change', '.item-card-order .priceInput, .item-card-order .qtyInput, .item-card-order .lineDiscInput, .item-card-order .subtotal', function() {
        paintPosPriceGuardRow($(this).closest('.item-card-order'));
    });

    // Submit Logic overrides
    window.submitSupermarketPOS = function(action) {
        if ($('.item-card-order').length === 0) {
            Swal.fire('تنبيه', 'الفاتورة فارغة', 'warning');
            return false;
        }

        const blocks = [];
        $('.item-card-order').each(function() {
            const rowBlocks = paintPosPriceGuardRow($(this));
            if (rowBlocks.length) {
                blocks.push.apply(blocks, rowBlocks);
            }
        });
        if (blocks.length) {
            const html = blocks.map(function(t) { return '<div style="text-align:right;margin:4px 0;">' + $('<div>').text(t).html() + '</div>'; }).join('');
            Swal.fire({ title: 'غير مسموح بالبيع', html: html, icon: 'error', type: 'error', confirmButtonText: 'حسناً' });
            return false;
        }

        let invalidQtyInput = null;
        let invalidRowNum = 0;
        $('input[name="itmqty[]"]').each(function(idx) {
            const val = parseFloat($(this).val());
            if (isNaN(val) || val <= 0) {
                invalidQtyInput = $(this);
                invalidRowNum = idx + 1;
                return false;
            }
        });
        if (invalidQtyInput) {
            Swal.fire('تنبيه', 'الكمية في الصف رقم ' + invalidRowNum + ' لا يمكن أن تكون صفراً أو فارغة', 'warning').then(() => {
                invalidQtyInput.focus().select();
            });
            return false;
        }

        const ret = isReturnMode();
        if (!POS_PERMS.sell_negative && !ret) {
            const usedByItem = {};
            let negStockErr = null;
            $('#itemData tr.item-card-order').each(function() {
                const $row = $(this);
                const rawStoreQty = $row.attr('data-store-qty');
                if (rawStoreQty === undefined || rawStoreQty === '') return;
                const available = parseFloat(rawStoreQty);
                if (isNaN(available)) return;
                const itemId = String($row.find('input[name="itmname[]"]').val() || '');
                const qty = parseFloat($row.find('.quantityInput').val()) || 0;
                const uv = parseFloat($row.find('input[name="u_val[]"]').val()) || 1;
                const totalNeeded = (usedByItem[itemId] || 0) + (qty * (uv > 0 ? uv : 1));
                usedByItem[itemId] = totalNeeded;
                if (totalNeeded > available + 0.0000001) {
                    const itemName = $row.find('td').eq(1).find('span.fw-bold').first().text().trim() || 'الصنف';
                    negStockErr = { $input: $row.find('.quantityInput'), name: itemName, needed: totalNeeded, available: available };
                    return false;
                }
            });
            if (negStockErr) {
                warnNegativeStock(negStockErr.name, negStockErr.needed, negStockErr.available).then(() => {
                    negStockErr.$input.focus().select();
                });
                return false;
            }
        }

        const form = document.getElementById('posForm');
        
        const mode = currentPayMode();
        const client = selectedClient();
        const paidCash = getPaidCash();
        const paidBank = getPaidBank();
        const paidTotal = paidCash + paidBank;
        const net = getNet();

        const warnPay = function(msg) {
            Swal.fire('تنبيه', msg, 'warning');
            return false;
        };

        if (!client.id) {
            return warnPay('اختر العميل أولاً');
        }
        if (usesBank(mode)) {
            if (!$('#payment_bank_id').val()) {
                return warnPay('اختر حساب البنك');
            }
            if (paidBank <= MONEY_EPS && mode === 'bank') {
                return warnPay('اكتب المبلغ المدفوع بالبنك');
            }
            if (paidBank > net + MONEY_EPS) {
                return warnPay('مبلغ البنك أكبر من إجمالي الفاتورة — الباقي بيترد كاش بس');
            }
        }

        if (ret) {
            if (paidTotal > net + MONEY_EPS) {
                return warnPay('المبلغ المردود أكبر من قيمة المردود');
            }
            if (mode === 'credit') {
                if (client.cashOnly) {
                    return warnPay('العميل ده تعامل نقدي فقط — لازم رد كامل');
                }
            } else if (paidTotal < net - MONEY_EPS) {
                return warnPay('المبلغ المردود لازم يساوي قيمة المردود، أو اختر "على حساب العميل"');
            }
        } else if (paidTotal < net - MONEY_EPS) {
            if (mode !== 'credit') {
                return warnPay('المبلغ المدفوع أقل من الإجمالي. اختر "آجل" لو عايز تبيع بالآجل');
            }
            if (client.cashOnly) {
                return warnPay('العميل ده تعامل نقدي فقط — لا يقبل البيع الآجل');
            }
        }

        // الصندوق: اللي اختاره الكاشير (شاشة الدفع أو الفاتورة)، والبنك لو فيه دفع بنكي
        const fundId = $('#payment_fund_id').val() || $('select[name="fund_id"]').val();
        const bankId = usesBank(mode) ? ($('#payment_bank_id').val() || '') : '';

        // Setup hidden fields for the backend `doadd_invoice.php`
        $(form).find('input.pos-pay-field').remove();
        const addField = function(name, value) {
            $('<input>').addClass('pos-pay-field').attr({type: 'hidden', name: name, value: value}).appendTo(form);
        };
        addField('paid_cash', paidCash);
        addField('paid_bank', paidBank);
        addField('paid', paidTotal); // compatibility
        addField('payment_fund_id', fundId);
        addField('payment_bank_id', bankId);
        addField('submit', action);
        // form.submit();
        HTMLFormElement.prototype.submit.call(form);
    }
});

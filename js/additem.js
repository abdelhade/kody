$(document).ready(function() {

    // ── Select2 للمجموعات ───────────────────────────────────────────────────
    if ($.fn.select2) {
        $('.select2-item').select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: '— اختر —',
            allowClear: true
        });
    }

    // ── Custom file labels + معاينة الصورة ───────────────────────────────────
    $('#imgs').on('change', function() {
        if (!this.files || !this.files[0]) return;
        var reader = new FileReader();
        reader.onload = function(e) {
            var $img = $('#itemPreviewImg');
            var $placeholder = $('#itemImagePlaceholder');
            $img.attr('src', e.target.result).removeClass('d-none').show();
            $placeholder.addClass('d-none').hide();
            $('#itemImagePanel').addClass('has-image');
        };
        reader.readAsDataURL(this.files[0]);
    });

    $('.custom-file-input').on('change', function() {
        if (this.id === 'imgs') return;
        var fileName = $(this).val().split('\\').pop();
        $(this).siblings('.custom-file-label').addClass('selected').html(fileName || 'اختر ملفاً');
    });

    $('#importItemsModal').on('hidden.bs.modal', function() {
        var $form = $('#import-items-form');
        if ($form.length) {
            $form[0].reset();
            $form.find('.custom-file-label').removeClass('selected').html('اختر ملف');
        }
    });

    // ── حساب الأسعار حسب المعامل ─────────────────────────────────────────────
    var priceFields = ['cost_price', 'price1', 'price2', 'market_price'];

    function itemBaseRow() {
        var $base = $('.urow-base');
        return $base.length ? $base.first() : $('.urow').first();
    }

    function nextUnitFactor() {
        var used = {};
        $('input[name="u_val[]"]').each(function() {
            var coeff = parseFloat($(this).val());
            if (isFinite(coeff)) used[coeff.toFixed(3)] = true;
        });
        var factor = 6;
        while (used[factor.toFixed(3)]) factor += 1;
        return factor;
    }

    priceFields.forEach(function(fieldName) {
        $(document).on('input', '.urow-base input[name="' + fieldName + '[]"]', function() {
            var firstRowValue = parseFloat($(this).val()) || 0;
            $('.urow').not('.urow-base').each(function() {
                var u_val = parseFloat($(this).find('input[name="u_val[]"]').val()) || 1;
                $(this).find('input[name="' + fieldName + '[]"]').val((firstRowValue * u_val).toFixed(3));
            });
        });
    });

    $(document).on('input', 'input[name="u_val[]"]', function() {
        var currentRow = $(this).closest('.urow');
        if (currentRow.hasClass('urow-base')) return;
        var u_val = parseFloat($(this).val()) || 1;
        priceFields.forEach(function(fieldName) {
            var firstRowValue = parseFloat(itemBaseRow().find('input[name="' + fieldName + '[]"]').val()) || 0;
            currentRow.find('input[name="' + fieldName + '[]"]').val((firstRowValue * u_val).toFixed(3));
        });
    });

    // ── التحقق من الوحدات عند الحفظ ─────────────────────────────────────────
    $('#item-main-form').on('submit', function(e) {
        var selectedValues = [];
        var duplicateFound = false;
        var validUnitFound = false;
        $('select[name="unit_id[]"]').each(function() {
            var val = $(this).val();
            if (val) {
                validUnitFound = true;
                if (selectedValues.indexOf(val) !== -1) duplicateFound = true;
                selectedValues.push(val);
            }
        });
        if ($('.urow').length === 0 || !validUnitFound) {
            e.preventDefault();
            alert('لا يمكن حفظ صنف بدون وحدات');
            return;
        }
        if (duplicateFound) {
            e.preventDefault();
            alert('غير مسموح بتكرار الوحدات');
            return;
        }
        var coeffValues = [];
        var duplicateCoeff = false;
        $('input[name="u_val[]"]').each(function() {
            var coeff = parseFloat($(this).val());
            if (!isFinite(coeff) || coeff <= 0) {
                duplicateCoeff = true;
                return;
            }
            var key = coeff.toFixed(3);
            if (coeffValues.indexOf(key) !== -1) duplicateCoeff = true;
            coeffValues.push(key);
        });
        if (duplicateCoeff) {
            e.preventDefault();
            alert('غير مسموح بتكرار معامل الوحدة، ويجب أن يكون أكبر من صفر');
            return;
        }
        var $base = itemBaseRow();
        if (!$base.length || $('.urow-base').length !== 1) {
            e.preventDefault();
            alert('يجب أن يحتوي الصنف على وحدة أساسية واحدة بمعامل 1');
            return;
        }
        $base.find('input[name="u_val[]"]').val('1');
        var $baseBarcode = $base.find('.unit-barcode-input');
        if (!$baseBarcode.val().trim()) {
            $baseBarcode.val($('#barcode').val().trim());
        }
    });

    // ── منع Enter من إرسال النموذج ───────────────────────────────────────────
    $('#item-main-form').on('keydown', function(e) {
        if (e.key !== 'Enter') return;
        var $target = $(e.target);
        if ($target.is('textarea, button, [type="submit"]')) return;
        e.preventDefault();
    });

    // ── اختصار F2 للحفظ ─────────────────────────────────────────────────────
    $(document).on('keydown', function(e) {
        if (e.key === 'F2') {
            if ($('#unitExtraBarcodesModal').hasClass('show')) return;
            e.preventDefault();
            $('#item-main-form').trigger('submit');
        }
    });

    // ── تعطيل السكرول والكيبورد على جميع حقول الأرقام في جدول الوحدات ──────
    $(document).on('wheel', '#unitsContainer input[type="number"]', function(e) {
        e.preventDefault();
    });
    $(document).on('keydown', '#unitsContainer input[type="number"]', function(e) {
        if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
            e.preventDefault();
        }
    });
    // ─────────────────────────────────────────────────────────────────────────

    // Add new row
    $('#addUnit').click(function() {
        var factor = nextUnitFactor();
        var usedUnits = {};
        $('select[name="unit_id[]"]').each(function() {
            usedUnits[$(this).val()] = true;
        });

        var clone = itemBaseRow().clone();
        clone.removeClass('urow-base');
        clone.find('input[name="iu_id[]"]').val('0');
        clone.find('input[name="u_val[]"]').val(String(factor)).prop('readonly', false);
        clone.find('input[name="unit_barcode[]"]').val('').removeClass('is-valid is-invalid').removeData('invalid').removeData('linked').removeData('lastChecked').removeData('unitTimer');
        clone.find('.unit-barcode-error').addClass('d-none');
        clone.find('.unit-extra-barcodes').val('[]');
        clone.find('.unit-extra-bc-count').text('0').addClass('d-none');
        clone.find('.unit-extra-bc-btn').removeClass('has-extras');
        clone.find('.unit-is-cashier-val').val('0');
        clone.find('.unit-is-cashier').prop('checked', false);

        var $unitSelect = clone.find('select[name="unit_id[]"]');
        $unitSelect.find('option').each(function() {
            if (!usedUnits[$(this).val()]) {
                $unitSelect.val($(this).val());
                return false;
            }
        });

        priceFields.forEach(function(fieldName) {
            var base = parseFloat(itemBaseRow().find('input[name="' + fieldName + '[]"]').val()) || 0;
            clone.find('input[name="' + fieldName + '[]"]').val((base * factor).toFixed(3));
        });

        $('.urow').last().after(clone);
        refreshSecondUnitBarcode();
        var $secondBarcode = secondUnitBarcodeInput();
        if ($secondBarcode.length && ($secondBarcode.val() || '').trim() !== '') {
            validateUnitBarcode($secondBarcode);
        }
    });

    $(document).on('change', '.unit-is-cashier', function() {
        $(this).closest('.unit-cashier-cell').find('.unit-is-cashier-val').val(this.checked ? '1' : '0');
    });

    $(document).on('click', '.deleteRow', function() {
        var $row = $(this).closest('.urow');
        if ($row.hasClass('urow-base') || $('.urow').length <= 1) {
            alert('لا يمكن حذف الوحدة الأساسية');
            return;
        }
        $row.remove();
    });

    // Real-time validations
    let validationErrors = {
        barcode: false,
        iname: false
    };

    const fieldTimers = {};
    const doneTypingInterval = 500;

    // تخزين القيم المبدئية الصحيحة لتفادي طلبات AJAX مكررة عند التنقل بالحقول دون تعديل
    $('#barcode, #iname').each(function() {
        const initVal = ($(this).val() || '').trim();
        if (initVal !== '') {
            $(this).data('lastChecked', initVal).data('lastValid', true);
        }
    });
    $('.unit-barcode-input').each(function() {
        const initVal = ($(this).val() || '').trim();
        if (initVal !== '') {
            $(this).data('lastChecked', initVal).data('invalid', false);
        }
    });

    function validateField(fieldId, fieldName) {
        const input = $('#' + fieldId);
        const value = input.val().trim();
        const excludeId = input.data('id') || 0;
        const errorSpan = $('#' + fieldId + 'Error');

        if (!value) {
            input.removeClass('is-invalid is-valid').removeData('lastChecked');
            errorSpan.addClass('d-none');
            validationErrors[fieldId] = false;
            return;
        }

        if (input.data('lastChecked') === value) {
            const wasValid = input.data('lastValid') !== false;
            input.toggleClass('is-invalid', !wasValid).toggleClass('is-valid', wasValid);
            errorSpan.toggleClass('d-none', wasValid);
            validationErrors[fieldId] = !wasValid;
            return;
        }

        $.ajax({
            url: 'ajax/validate_item.php',
            type: 'POST',
            data: {
                field: fieldName,
                value: value,
                exclude_id: excludeId
            },
            dataType: 'json',
            success: function(response) {
                input.data('lastChecked', value);
                if (response.valid === false) {
                    input.removeClass('is-valid').addClass('is-invalid').data('lastValid', false);
                    errorSpan.text(response.message).removeClass('d-none');
                    validationErrors[fieldId] = true;
                } else {
                    input.removeClass('is-invalid').addClass('is-valid').data('lastValid', true);
                    errorSpan.addClass('d-none');
                    validationErrors[fieldId] = false;
                }
            }
        });
    }

    itemBaseRow().find('.unit-barcode-input').data('linked', ($('#barcode').val() || '').trim());

    function followItemBarcode(next) {
        var $input = itemBaseRow().find('.unit-barcode-input');
        var linked = $input.data('linked');
        var current = ($input.val() || '').trim();
        if (current === '' || current === linked) {
            $input.val(next);
        }
        $input.data('linked', next);
        refreshSecondUnitBarcode();
    }

    function addBarcodeNumbers(barcode, addend) {
        barcode = String(barcode || '').replace(/\D/g, '');
        addend = String(addend || '').replace(/\D/g, '');
        if (!barcode || !addend || /^0+$/.test(addend)) return '';
        var i = barcode.length - 1;
        var j = addend.length - 1;
        var carry = 0;
        var out = '';
        while (i >= 0 || j >= 0 || carry > 0) {
            var sum = carry;
            if (i >= 0) sum += barcode.charCodeAt(i) - 48;
            if (j >= 0) sum += addend.charCodeAt(j) - 48;
            out = String(sum % 10) + out;
            carry = Math.floor(sum / 10);
            i--;
            j--;
        }
        return out.replace(/^0+(?=\d)/, '');
    }

    function secondUnitBarcodeInput() {
        var $row = $('.urow').not('.urow-base').first();
        return $row.find('.unit-barcode-input');
    }

    function refreshSecondUnitBarcode() {
        var $input = secondUnitBarcodeInput();
        if (!$input.length) return;
        var addend = String(window.kodyUnitBarcodeAdd || '').replace(/\D/g, '');
        var base = (itemBaseRow().find('.unit-barcode-input').val() || '').trim();
        if (!/^\d+$/.test(base)) base = ($('#barcode').val() || '').trim();
        var next = addBarcodeNumbers(base, addend);
        var current = ($input.val() || '').trim();
        var linked = $input.data('linked');
        if (next === '' || next.length > 20) return;
        if (current === next) {
            $input.data('linked', next);
            return;
        }
        if (current === '' || current === linked) {
            $input.val(next);
            $input.data('linked', next);
        }
    }

    $(document).on('input', '.urow-base .unit-barcode-input', function() {
        refreshSecondUnitBarcode();
    });

    refreshSecondUnitBarcode();

    $('#barcode').on('input', function() {
        followItemBarcode(($(this).val() || '').trim());
    });

    $('#barcode').on('keyup', function() {
        clearTimeout(fieldTimers.barcode);
        const input = $(this);
        if (input.val().trim() !== input.data('lastChecked')) {
            input.removeClass('is-valid is-invalid');
        }
        fieldTimers.barcode = setTimeout(() => validateField('barcode', 'barcode'), doneTypingInterval);
    });

    $('#iname').on('keyup', function() {
        clearTimeout(fieldTimers.iname);
        const input = $(this);
        if (input.val().trim() !== input.data('lastChecked')) {
            input.removeClass('is-valid is-invalid');
        }
        fieldTimers.iname = setTimeout(() => validateField('iname', 'iname'), doneTypingInterval);
    });

    $('#barcode, #iname').on('blur', function() {
        const id = $(this).attr('id');
        clearTimeout(fieldTimers[id]);
        validateField(id, $(this).attr('name'));
    });

    function validateUnitBarcode(input) {
        const value = input.val().trim();
        const excludeId = input.data('id') || 0;
        const errorSpan = input.siblings('.unit-barcode-error');

        if (!value) {
            input.removeClass('is-invalid is-valid').removeData('lastChecked');
            errorSpan.addClass('d-none');
            input.data('invalid', false);
            return;
        }

        // تحقق من التكرار في نفس الشاشة (مقارنة مع الباركودات الأخرى)
        let localDuplicate = false;
        const mainBarcode = $('#barcode').val().trim();
        const isBase = input.closest('.urow').hasClass('urow-base');
        if (value === mainBarcode && !isBase) {
            localDuplicate = true;
        }

        $('.unit-barcode-input').not(input).each(function() {
            if ($(this).val().trim() === value) {
                localDuplicate = true;
            }
        });

        if (localDuplicate) {
            input.removeClass('is-valid').addClass('is-invalid').removeData('lastChecked');
            errorSpan.text('الباركود مكرر في نفس الصنف').removeClass('d-none');
            input.data('invalid', true);
            return;
        }

        if (input.data('lastChecked') === value) {
            const wasInvalid = Boolean(input.data('invalid'));
            input.toggleClass('is-invalid', wasInvalid).toggleClass('is-valid', !wasInvalid);
            errorSpan.toggleClass('d-none', !wasInvalid);
            return;
        }

        $.ajax({
            url: 'ajax/validate_item.php',
            type: 'POST',
            data: {
                field: 'barcode',
                value: value,
                exclude_id: excludeId
            },
            dataType: 'json',
            success: function(response) {
                input.data('lastChecked', value);
                if (response.valid === false) {
                    input.removeClass('is-valid').addClass('is-invalid');
                    errorSpan.text(response.message).removeClass('d-none');
                    input.data('invalid', true);
                } else {
                    input.removeClass('is-invalid').addClass('is-valid');
                    errorSpan.addClass('d-none');
                    input.data('invalid', false);
                }
            }
        });
    }

    $(document).on('keyup', '.unit-barcode-input', function() {
        const input = $(this);
        clearTimeout(input.data('unitTimer'));
        if (input.val().trim() !== input.data('lastChecked')) {
            input.removeClass('is-valid is-invalid');
        }
        input.data('unitTimer', setTimeout(() => validateUnitBarcode(input), doneTypingInterval));
    });

    $(document).on('blur', '.unit-barcode-input', function() {
        const input = $(this);
        clearTimeout(input.data('unitTimer'));
        validateUnitBarcode(input);
    });

    $('#item-main-form').on('submit', function(e) {
        if (validationErrors.barcode) {
            e.preventDefault();
            $('#barcode').focus();
            alert('يرجى تصحيح خطأ الباركود قبل الحفظ');
            return false;
        }
        if (validationErrors.iname) {
            e.preventDefault();
            $('#iname').focus();
            alert('يرجى تصحيح خطأ اسم الصنف قبل الحفظ');
            return false;
        }
        
        let hasUnitError = false;
        var seenBarcodes = {};
        var mainBarcode = ($('#barcode').val() || '').trim();
        $('.unit-barcode-input').each(function() {
            var value = ($(this).val() || '').trim();
            var isBase = $(this).closest('.urow').hasClass('urow-base');
            if (value && ((!isBase && value === mainBarcode) || seenBarcodes[value])) {
                $(this).addClass('is-invalid').data('invalid', true);
                $(this).siblings('.unit-barcode-error').text('الباركود مكرر في نفس الصنف').removeClass('d-none');
            }
            if (value) seenBarcodes[value] = true;
            if ($(this).data('invalid')) {
                hasUnitError = true;
                $(this).focus();
            }
        });

        if (hasUnitError) {
            e.preventDefault();
            alert('يرجى تصحيح أخطاء باركود الوحدات قبل الحفظ');
            return false;
        }

        var extraDup = false;
        $('.unit-extra-barcodes').each(function() {
            var extras = readUnitExtras($(this).closest('.urow'));
            extras.forEach(function(bc) {
                if (seenBarcodes[bc] || (mainBarcode && bc === mainBarcode)) {
                    extraDup = true;
                }
                seenBarcodes[bc] = true;
            });
        });
        if (extraDup) {
            e.preventDefault();
            alert('باركود زيادة مكرر في نفس الصنف');
            return false;
        }
    });

    function readUnitExtras($row) {
        var raw = $row.find('.unit-extra-barcodes').val() || '[]';
        try {
            var list = JSON.parse(raw);
            return Array.isArray(list) ? list.map(function(v) { return String(v || '').trim(); }).filter(Boolean) : [];
        } catch (e) {
            return [];
        }
    }

    function writeUnitExtras($row, extras) {
        $row.find('.unit-extra-barcodes').val(JSON.stringify(extras));
        var $count = $row.find('.unit-extra-bc-count');
        $count.text(String(extras.length));
        $count.toggleClass('d-none', extras.length === 0);
        var extraLabel = extras.length > 0
            ? ('باركودات زيادة للوحدة (' + extras.length + ')')
            : 'باركودات زيادة للوحدة';
        $row.find('.unit-extra-bc-btn')
            .toggleClass('has-extras', extras.length > 0)
            .attr('aria-label', extraLabel)
            .attr('title', extraLabel);
    }

    function collectFormBarcodes(exceptRow) {
        var seen = {};
        var main = ($('#barcode').val() || '').trim();
        if (main) seen[main] = true;
        $('.urow').each(function() {
            var $row = $(this);
            var unitBc = ($row.find('.unit-barcode-input').val() || '').trim();
            if (unitBc) seen[unitBc] = true;
            if (exceptRow && $row.is(exceptRow)) return;
            readUnitExtras($row).forEach(function(bc) { seen[bc] = true; });
        });
        return seen;
    }

    var extraModalRow = null;
    var extraModalList = [];

    function renderExtraModalList() {
        var $list = $('#unitExtraBarcodesList');
        if (!extraModalList.length) {
            $list.html('<li class="list-group-item text-muted">مفيش باركودات زيادة للوحدة دي</li>');
            return;
        }
        var html = extraModalList.map(function(bc, idx) {
            return '<li class="list-group-item">'
                + '<span>' + $('<div>').text(bc).html() + '</span>'
                + '<button type="button" class="btn btn-link btn-sm text-danger p-0 unit-extra-bc-del" data-idx="' + idx + '" title="حذف"><i class="fas fa-times"></i></button>'
                + '</li>';
        }).join('');
        $list.html(html);
    }

    function showExtraError(msg) {
        $('#unitExtraBarcodeError').text(msg || '').toggleClass('d-none', !msg);
    }

    $(document).on('click', '.unit-extra-bc-btn', function() {
        extraModalRow = $(this).closest('.urow');
        extraModalList = readUnitExtras(extraModalRow);
        var unitName = extraModalRow.find('select[name="unit_id[]"] option:selected').text() || 'الوحدة';
        $('#unitExtraBarcodesModalTitle').text('باركودات زيادة — ' + unitName);
        $('#unitExtraBarcodesUnitName').text('الباركود الأساسي: ' + ((extraModalRow.find('.unit-barcode-input').val() || '').trim() || '—'));
        $('#unitExtraBarcodeInput').val('');
        showExtraError('');
        renderExtraModalList();
        $('#unitExtraBarcodesModal').modal('show');
        setTimeout(function() { $('#unitExtraBarcodeInput').trigger('focus'); }, 300);
    });

    function addExtraBarcodeFromModal() {
        var value = ($('#unitExtraBarcodeInput').val() || '').trim();
        showExtraError('');
        if (!value) {
            showExtraError('اكتب الباركود الزيادة');
            return;
        }
        if (value.length > 20) {
            showExtraError('باركود الوحدة حتى 20 حرفاً');
            return;
        }
        if (extraModalList.indexOf(value) !== -1) {
            showExtraError('الباركود موجود في القائمة');
            return;
        }
        var seen = collectFormBarcodes(extraModalRow);
        extraModalList.forEach(function(bc) { seen[bc] = true; });
        if (seen[value]) {
            showExtraError('الباركود مكرر في نفس الصنف');
            return;
        }

        var excludeId = extraModalRow.find('.unit-barcode-input').data('id') || 0;
        $.ajax({
            url: 'ajax/validate_item.php',
            type: 'POST',
            data: { field: 'barcode', value: value, exclude_id: excludeId },
            dataType: 'json',
            success: function(response) {
                if (response.valid === false) {
                    showExtraError(response.message || 'الباركود مستخدم');
                    return;
                }
                extraModalList.push(value);
                $('#unitExtraBarcodeInput').val('').trigger('focus');
                renderExtraModalList();
            },
            error: function() {
                showExtraError('تعذّر التحقق من الباركود');
            }
        });
    }

    $('#unitExtraBarcodeAdd').on('click', addExtraBarcodeFromModal);
    $('#unitExtraBarcodeInput').on('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            addExtraBarcodeFromModal();
        }
    });

    $(document).on('click', '.unit-extra-bc-del', function() {
        var idx = parseInt($(this).attr('data-idx'), 10);
        if (!isFinite(idx)) return;
        extraModalList.splice(idx, 1);
        renderExtraModalList();
    });

    $('#unitExtraBarcodesSave').on('click', function() {
        if (!extraModalRow) return;
        var pending = ($('#unitExtraBarcodeInput').val() || '').trim();
        if (pending) {
            showExtraError('اضغط إضافة قبل الحفظ، أو امسح الباركود المكتوب');
            return;
        }
        writeUnitExtras(extraModalRow, extraModalList);
        $('#unitExtraBarcodesModal').modal('hide');
    });

});

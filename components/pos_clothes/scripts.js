let selectedItems = [];
let allItems = [];
let searchTimeout;
let barcodeTimeout;
let isSubmitting = false;

// إعدادات الستايل لكل تاب
const TAB_STYLES = {
    '1': { // بيع
        name: 'بيع',
        headerBg: 'linear-gradient(135deg, var(--primary-navy) 0%, #2A3356 100%)',
        barcodeBorder: 'var(--primary-violet)',
        barcodeHeaderBg: 'var(--primary-violet)',
        payBtnBg: 'linear-gradient(135deg, #635BFF 0%, #4A41E1 100%)',
        payBtnShadow: '0 4px 12px rgba(99, 91, 255, 0.3)',
        payBtnHoverBg: 'linear-gradient(135deg, #4A41E1 0%, #3A31D1 100%)',
        orderItemBorder: 'rgba(99, 91, 255, 0.2)',
        footerBg: 'rgba(255,255,255,0.95)',
        totalColor: 'var(--primary-navy)',
        netColor: 'var(--primary-violet)',
        headerIcon: 'fa-shopping-cart',
        headerText: 'معلومات الطلب',
    },
    '2': { // حجز
        name: 'حجز',
        headerBg: 'linear-gradient(135deg, #1a6b3a 0%, #145c31 100%)',
        barcodeBorder: '#198754',
        barcodeHeaderBg: '#198754',
        payBtnBg: 'linear-gradient(135deg, #198754 0%, #145c31 100%)',
        payBtnShadow: '0 4px 12px rgba(25, 135, 84, 0.3)',
        payBtnHoverBg: 'linear-gradient(135deg, #145c31 0%, #0f4a27 100%)',
        orderItemBorder: 'rgba(25, 135, 84, 0.2)',
        footerBg: 'rgba(240,255,248,0.97)',
        totalColor: '#145c31',
        netColor: '#198754',
        headerIcon: 'fa-bookmark',
        headerText: 'معلومات الحجز',
    },
    '3': { // توصيل
        name: 'توصيل',
        headerBg: 'linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%)',
        barcodeBorder: '#0d6efd',
        barcodeHeaderBg: '#0d6efd',
        payBtnBg: 'linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%)',
        payBtnShadow: '0 4px 12px rgba(13, 110, 253, 0.3)',
        payBtnHoverBg: 'linear-gradient(135deg, #0a58ca 0%, #084298 100%)',
        orderItemBorder: 'rgba(13, 110, 253, 0.2)',
        footerBg: 'rgba(240,245,255,0.97)',
        totalColor: '#0a58ca',
        netColor: '#0d6efd',
        headerIcon: 'fa-truck',
        headerText: 'معلومات التوصيل',
    },
    '4': { // مردود
        name: 'مردود',
        headerBg: 'linear-gradient(135deg, #b91c1c 0%, #991b1b 100%)',
        barcodeBorder: '#dc3545',
        barcodeHeaderBg: '#dc3545',
        payBtnBg: 'linear-gradient(135deg, #dc3545 0%, #b91c1c 100%)',
        payBtnShadow: '0 4px 12px rgba(220, 53, 69, 0.3)',
        payBtnHoverBg: 'linear-gradient(135deg, #b91c1c 0%, #991b1b 100%)',
        orderItemBorder: 'rgba(220, 53, 69, 0.2)',
        footerBg: 'rgba(255,242,242,0.97)',
        totalColor: '#991b1b',
        netColor: '#dc3545',
        headerIcon: 'fa-undo',
        headerText: 'معلومات المردود',
        payBtnLabel: 'رد وحفظ',
    }
};

function applyTabStyle(tabVal) {
    const style = TAB_STYLES[tabVal] || TAB_STYLES['1'];

    // 1. تغيير header الطلب (اللون والأيقونة والنص)
    const orderHeader = document.querySelector('.order-header');
    if (orderHeader) {
        orderHeader.style.background = style.headerBg;
        const icon = orderHeader.querySelector('i');
        if (icon) icon.className = `fas ${style.headerIcon} me-2`;
        const h6 = orderHeader.querySelector('h6');
        if (h6) {
            // النص الموجود بعد الأيقونة مباشرة (TextNode)
            const textNodes = Array.from(h6.childNodes).filter(n => n.nodeType === 3);
            if (textNodes.length > 0) {
                textNodes[0].textContent = style.headerText;
            } else {
                // fallback: استبدال النص بالكامل مع الحفاظ على الأيقونة
                h6.innerHTML = `<i class="fas ${style.headerIcon} me-2"></i>${style.headerText}`;
            }
        }
    }

    // 2. تغيير إطار ولون حقل الباركود
    const barcodeWrapper = document.querySelector('.barcode-wrapper');
    if (barcodeWrapper) {
        barcodeWrapper.style.borderColor = style.barcodeBorder;
        const barcodeSpan = barcodeWrapper.querySelector('.barcode-header-span');
        if (barcodeSpan) barcodeSpan.style.backgroundColor = style.barcodeHeaderBg;
    }

    // 3. تغيير زر الدفع - استخدام inline style لتجنب مشاكل CSS specificity
    const payBtn = document.getElementById('payBtn');
    if (payBtn) {
        payBtn.style.background = style.payBtnBg;
        payBtn.style.boxShadow = style.payBtnShadow;
        payBtn.style.border = 'none';
        payBtn.style.color = 'white';
        const amountHtml = document.getElementById('total_display_btn')
            ? document.getElementById('total_display_btn').outerHTML
            : '<div style="font-size: 0.95rem; font-weight: bold;" id="total_display_btn">0.00  </div>';
        const label = style.payBtnLabel || 'دفع وحفظ';
        payBtn.innerHTML = `<i class="fas fa-money-bill-wave me-1"></i>${label}${amountHtml}`;
    }

    // 4. تغيير ألوان إجمالي وصافي
    const totalDisplay = document.getElementById('total_display');
    const netDisplay = document.getElementById('net_display');
    if (totalDisplay) totalDisplay.style.color = style.totalColor;
    if (netDisplay) netDisplay.style.color = style.netColor;

    // 5. تغيير خلفية footer
    const orderFooter = document.querySelector('.order-footer');
    if (orderFooter) orderFooter.style.background = style.footerBg;

    // 6. تغيير لون border الأصناف المختارة
    document.querySelectorAll('.order-item').forEach(el => {
        el.style.borderColor = style.orderItemBorder;
    });

    // تغيير لون بادج العدد الإجمالي
    const totalQtyBadge = document.getElementById('totalQty');
    if (totalQtyBadge) {
        totalQtyBadge.style.backgroundColor = style.netColor;
    }

    // 7. مودال الرد/الدفع حسب التاب
    const payModalTitle = document.getElementById('paymentModalLabel');
    if (payModalTitle) {
        payModalTitle.textContent = tabVal === '4' ? 'رد المبلغ والإجماليات' : 'الدفع والإجماليات';
    }
    const cashLbl = document.querySelector('label[for="modal_paid_cash"]');
    if (cashLbl) {
        cashLbl.innerHTML = tabVal === '4'
            ? '<i class="fas fa-money-bill"></i> المردود كاش'
            : '<i class="fas fa-money-bill"></i> المدفوع كاش';
    }
    const bankLbl = document.querySelector('label[for="modal_paid_bank"]');
    if (bankLbl) {
        bankLbl.innerHTML = tabVal === '4'
            ? '<i class="fas fa-credit-card"></i> المردود شبكة'
            : '<i class="fas fa-credit-card"></i> المدفوع شبكة';
    }

    // 8. حفظ الستايل الحالي ليُطبَّق على الأصناف الجديدة لاحقاً
    window._currentTabStyle = style;
}

// بحث بالباركود
function searchByBarcode() {
    const barcode = document.getElementById('barcodeSearch').value.trim();
    
    if (barcode === '') {
        return;
    }
    
    clearTimeout(barcodeTimeout);
    barcodeTimeout = setTimeout(function() {
        const storeId = document.querySelector('input[name="store_id"]')?.value || 0;
        
        $.ajax({
            url: 'ajax/search_item.php',
            type: 'POST',
            data: { barcode: barcode, store_id: storeId },
            dataType: 'json',
            success: function(data) {
                console.log('Barcode response:', data);
                if (data.success && data.item) {
                    const item = data.item;
                    applyClothesLinePrice(item, priceFromItem(item), function(price) {
                        addItemToOrder(item.id, item.name, price, item.balance, item);
                    });
                    document.getElementById('barcodeSearch').value = '';
                    document.getElementById('barcodeSearch').focus();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'غير موجود',
                        text: data.message || 'الصنف غير موجود',
                        timer: 1500,
                        showConfirmButton: false,
                        toast: true,
                        position: 'top-end'
                    });
                    document.getElementById('barcodeSearch').value = '';
                }
            },
            error: function(xhr, status, error) {
                console.error('Barcode Search Error:', error);
                console.error('Response:', xhr.responseText);
                Swal.fire({
                    icon: 'error',
                    title: 'خطأ',
                    text: 'حدث خطأ في البحث',
                    timer: 1500,
                    showConfirmButton: false,
                    toast: true,
                    position: 'top-end'
                });
                document.getElementById('barcodeSearch').value = '';
            }
        });
    }, 300);
}

// تحميل كل الأصناف
function loadAllItems() {
    document.getElementById('itemsGrid').innerHTML = `
        <div class="col-12 text-center py-3">
            <div class="spinner-border spinner-border-sm" style="color: var(--primary-navy);" role="status">
                <span class="visually-hidden">جاري التحميل...</span>
            </div>
        </div>
    `;
    document.getElementById('itemsContainer').classList.add('show');
    document.getElementById('noItemsMessage').style.display = 'none';

    const storeId = document.querySelector('input[name="store_id"]')?.value || 0;
    
    $.ajax({
        url: 'ajax/search_items.php',
        type: 'GET',
        data: { search: '', store_id: storeId },
        dataType: 'json',
        success: function(data) {
            if (data.success && data.items.length > 0) {
                allItems = data.items;
                displayItems(data.items);
            } else {
                document.getElementById('itemsGrid').innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-box-open fa-3x mb-3" style="color: var(--soft-gray);"></i>
                        <h5>لا توجد أصناف</h5>
                    </div>
                `;
            }
        },
        error: function() {
            document.getElementById('itemsGrid').innerHTML = `
                <div class="col-12 text-center py-5 text-danger">
                    <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
                    <h5>حدث خطأ في تحميل الأصناف</h5>
                </div>
            `;
        }
    });
}

// بحث عن الأصناف
function searchItems() {
    const searchTerm = document.getElementById('searchItems').value.trim().toLowerCase();
    
    // الحصول على معرف المجموعة النشطة
    const activeCategoryCard = document.querySelector('.category-card.active');
    const categoryId = activeCategoryCard ? activeCategoryCard.getAttribute('data-category') : null;
    
    if (searchTerm === '') {
        if (categoryId) {
            loadCategoryItems(categoryId);
        } else {
            loadAllItems();
        }
        return;
    }
    
    if (searchTerm.length < 1) {
        return;
    }
    
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(function() {
        document.getElementById('itemsGrid').innerHTML = `
            <div class="col-12 text-center py-3">
                <div class="spinner-border spinner-border-sm" style="color: var(--primary-navy);" role="status">
                    <span class="visually-hidden">جاري البحث...</span>
                </div>
            </div>
        `;
        
        document.getElementById('itemsContainer').classList.add('show');
        document.getElementById('noItemsMessage').style.display = 'none';
        
        const storeId = document.querySelector('input[name="store_id"]')?.value || 0;
        
        $.ajax({
            url: 'ajax/search_items.php',
            type: 'GET',
            data: { search: searchTerm, store_id: storeId, category_id: categoryId || 0 },
            dataType: 'json',
            success: function(data) {
                if (data.success && data.items.length > 0) {
                    allItems = data.items;
                    displayItems(data.items);
                } else {
                    document.getElementById('itemsGrid').innerHTML = `
                        <div class="col-12 text-center py-5">
                            <i class="fas fa-search fa-3x mb-3" style="color: var(--soft-gray);"></i>
                            <h5>لا توجد نتائج للبحث</h5>
                            <p class="text-muted">جرب كلمة بحث أخرى</p>
                        </div>
                    `;
                }
            },
            error: function(xhr, status, error) {
                console.error('Search Error:', error);
                console.error('Status:', status);
                console.error('Response Text:', xhr.responseText);
                console.error('Response Status:', xhr.status);
                
                let errorMsg = 'حدث خطأ في البحث';
                if (xhr.responseText) {
                    errorMsg += '<br><small class="text-muted">' + xhr.responseText.substring(0, 200) + '</small>';
                }
                
                document.getElementById('itemsGrid').innerHTML = `
                    <div class="col-12 text-center py-5 text-danger">
                        <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
                        <h5>${errorMsg}</h5>
                    </div>
                `;
            }
        });
    }, 300);
}

// تحميل أصناف المجموعة
function loadCategoryItems(categoryId) {
    document.querySelectorAll('.category-card').forEach(card => {
        card.classList.remove('active');
    });
    
    document.querySelector(`[data-category="${categoryId}"]`).classList.add('active');
    
    // تفريغ مربع البحث لتفادي اللبس عند تغيير المجموعة
    const searchInput = document.getElementById('searchItems');
    if (searchInput) {
        searchInput.value = '';
    }
    
    document.getElementById('itemsGrid').innerHTML = `
        <div class="col-12 text-center py-5">
            <div class="spinner-border" style="color: var(--primary-navy);" role="status">
                <span class="visually-hidden">جاري التحميل...</span>
            </div>
            <p class="mt-2">جاري تحميل الأصناف...</p>
        </div>
    `;
    
    document.getElementById('itemsContainer').classList.add('show');
    document.getElementById('noItemsMessage').style.display = 'none';
    
    const storeId = document.querySelector('input[name="store_id"]')?.value || 0;
    
    fetch(`ajax/get_category_items.php?category_id=${categoryId}&store_id=${storeId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                displayItems(data.items);
            } else {
                document.getElementById('itemsGrid').innerHTML = `
                    <div class="col-12 text-center py-5">
                        <i class="fas fa-exclamation-circle fa-3x mb-3" style="color: var(--soft-gray);"></i>
                        <h5>لا توجد أصناف في هذه المجموعة</h5>
                    </div>
                `;
            }
        })
        .catch(error => {
            console.error('Error:', error);
            document.getElementById('itemsGrid').innerHTML = `
                <div class="col-12 text-center py-5 text-danger">
                    <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
                    <h5>حدث خطأ في تحميل الأصناف</h5>
                </div>
            `;
        });
}

// عرض الأصناف
function displayItems(items) {
    const itemsGrid = document.getElementById('itemsGrid');
    
    if (items.length === 0) {
        itemsGrid.innerHTML = `
            <div class="col-12 text-center py-5">
                <i class="fas fa-box-open fa-3x mb-3" style="color: var(--soft-gray);"></i>
                <h5>لا توجد أصناف في هذه المجموعة</h5>
            </div>
        `;
        return;
    }
    
    window._clothesCatalog = window._clothesCatalog || {};
    window._clothesLastItems = items;
    let html = '';
    items.forEach(item => {
        window._clothesCatalog[item.id] = item;
        html += `
            <div class="clothes-item-tile">
                <div class="item-card" data-item-id="${item.id}" onclick="addClothesItem(${item.id})">
                    <div class="item-image">
                        <i class="fas fa-tshirt" style="color: var(--soft-gray);"></i>
                    </div>
                    <div class="item-details">
                        <div class="item-name">${item.name}</div>
                        <div class="item-price">${priceFromItem(item).toFixed(2)}  </div>
                        <div class="item-balance text-muted" style="font-size: 0.85rem; font-weight: bold; color: var(--primary-violet) !important;">الرصيد: ${item.balance}</div>
                    </div>
                </div>
            </div>
        `;
    });
    
    itemsGrid.innerHTML = html;
    paintClothesReturnPrices(items);
}

function isClothesReturn() {
    const el = document.querySelector('input[name="age"]:checked');
    return !!(el && el.value === '4');
}

function clothesClientId() {
    const el = document.getElementById('clientSelect');
    return el ? el.value : '';
}

function applyClothesLinePrice(item, listPrice, done) {
    if (!isClothesReturn() || !item) {
        done(listPrice);
        return;
    }
    $.getJSON('ajax/last_sale_price.php', { client_id: clothesClientId(), item_id: item.id })
        .done(function(res) {
            const base = res && res.prices ? parseFloat(res.prices[item.id]) : 0;
            done(base > 0 ? base : listPrice);
        })
        .fail(function() { done(listPrice); });
}

function addClothesItem(itemId) {
    const item = window._clothesCatalog && window._clothesCatalog[itemId];
    if (!item) return;
    applyClothesLinePrice(item, priceFromItem(item), function(price) {
        addItemToOrder(item.id, item.name, price, item.balance, item);
    });
}

function paintClothesReturnPrices(items) {
    if (!isClothesReturn() || !items || !items.length) return;
    const ids = items.map(function(item) { return item.id; }).join(',');
    $.getJSON('ajax/last_sale_price.php', { client_id: clothesClientId(), item_ids: ids })
        .done(function(res) {
            const prices = (res && res.prices) || {};
            items.forEach(function(item) {
                const base = parseFloat(prices[item.id]);
                if (!(base > 0)) return;
                const card = document.querySelector('.item-card[data-item-id="' + item.id + '"] .item-price');
                if (card) card.textContent = base.toFixed(2) + '  ';
            });
        });
}

function repriceClothesOrder() {
    const restoreList = function() {
        selectedItems.forEach(function(line) {
            line.price = priceFromValues(line.price1, line.price2, line.price3, selectedInvoicePriceList());
        });
        if (typeof updateOrderDisplay === 'function') updateOrderDisplay();
    };

    if (!isClothesReturn()) {
        restoreList();
        if (window._clothesLastItems && typeof displayItems === 'function') {
            displayItems(window._clothesLastItems);
        }
        return;
    }

    if (!selectedItems.length) {
        if (window._clothesLastItems && typeof displayItems === 'function') {
            displayItems(window._clothesLastItems);
        }
        return;
    }

    const ids = selectedItems.map(function(line) { return line.id; }).join(',');
    $.getJSON('ajax/last_sale_price.php', { client_id: clothesClientId(), item_ids: ids })
        .done(function(res) {
            const prices = (res && res.prices) || {};
            selectedItems.forEach(function(line) {
                const base = parseFloat(prices[line.id]);
                line.price = base > 0
                    ? base
                    : priceFromValues(line.price1, line.price2, line.price3, selectedInvoicePriceList());
            });
            if (typeof updateOrderDisplay === 'function') updateOrderDisplay();
        })
        .fail(restoreList);

    if (window._clothesLastItems && typeof displayItems === 'function') {
        displayItems(window._clothesLastItems);
    }
}

// إضافة صنف للطلب
function addItemToOrder(itemId, itemName, itemPrice, itemBalance = 0, source) {
    const existingItemIndex = selectedItems.findIndex(item => item.id === itemId);
    
    if (existingItemIndex !== -1) {
        selectedItems[existingItemIndex].quantity += 1;
        if (isClothesReturn()) {
            selectedItems[existingItemIndex].price = parseFloat(itemPrice);
        }
    } else {
        selectedItems.push({
            id: itemId,
            name: itemName,
            price: parseFloat(itemPrice),
            price1: source ? parseFloat(source.price1 != null ? source.price1 : source.price) || 0 : parseFloat(itemPrice),
            price2: source ? parseFloat(source.price2) || 0 : 0,
            price3: source ? parseFloat(source.price3) || 0 : 0,
            quantity: 1,
            discount: 0,
            discountPercent: 0,
            balance: parseFloat(itemBalance) || 0
        });
    }
    
    updateOrderDisplay();
    
    Swal.fire({
        icon: 'success',
        title: 'تم الإضافة',
        text: `تم إضافة ${itemName} للطلب`,
        timer: 1000,
        showConfirmButton: false,
        toast: true,
        position: 'top-end'
    });
}

// تحديث عرض الطلب
function updateOrderDisplay() {
    const itemData = document.getElementById('itemData');
    const itemCount = document.getElementById('itemCount');
    const totalQty = document.getElementById('totalQty');
    
    if (selectedItems.length === 0) {
        itemData.innerHTML = '<p class="text-muted text-center" style="font-size: 0.8rem;">لا توجد أصناف</p>';
        if (itemCount) itemCount.textContent = '0';
        if (totalQty) totalQty.textContent = '0';
        updateTotals();
        return;
    }
    
    const currentStyle = window._currentTabStyle || TAB_STYLES['1'];

    let html = '';
    let totalQuantity = 0;
    selectedItems.forEach((item, index) => {
        const itemPrice = parseFloat(item.price) || 0;
        const itemQty = parseFloat(item.quantity) || 1;
        const itemDisc = parseFloat(item.discount) || 0;
        const effectivePrice = Math.max(0, itemPrice - itemDisc);
        const subtotal = itemQty * effectivePrice;
        totalQuantity += itemQty;

        const hasDiscount = itemDisc > 0;
        const totalDiscount = itemDisc * itemQty;

        html += `
            <div class="order-item p-2 mb-2" 
                 data-index="${index}"
                 style="border-color: ${currentStyle.orderItemBorder}; cursor: pointer;" 
                 ondblclick="openItemDiscountModal(${index})" 
                 title="اضغط مرتين لإضافة أو تعديل خصم على الصنف">
                <div class="flex-grow-1">
                    <div class="fw-bold text-dark" style="font-size: 1.4rem;">${item.name}</div>
                    <div class="d-flex align-items-center flex-wrap gap-2 mt-2">
                        <div class="d-flex align-items-center gap-1" ondblclick="event.stopPropagation();">
                            <span class="text-muted fw-bold" style="font-size: 1rem;">السعر:</span>
                            <input type="number" 
                                   step="any" 
                                   min="0"
                                   class="form-control form-control-sm text-center fw-bold item-price-input" 
                                   data-index="${index}" 
                                   value="${itemPrice}" 
                                   onclick="event.stopPropagation(); this.select();" 
                                   ondblclick="event.stopPropagation();" 
                                   title="تعديل السعر للبيع" 
                                   style="width: 95px; font-size: 1.25rem; font-weight: 800; color: var(--primary-navy); padding: 2px 4px; display: inline-block;">
                        </div>
                        <span class="text-muted mx-1" style="font-size: 1.3rem;">×</span>
                        <span style="font-size: 1.4rem; color: var(--primary-violet); font-weight: 800;">${itemQty}</span>
                        <span class="badge bg-light text-dark border ms-2" style="font-size: 1.1rem; padding: 0.25rem 0.5rem;">الرصيد: ${item.balance}</span>
                    </div>
                    ${hasDiscount ? `
                        <div class="mt-2 d-flex align-items-center gap-1" ondblclick="event.stopPropagation();">
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle item-discount-tag" 
                                  onclick="event.stopPropagation(); openItemDiscountModal(${index})" 
                                  title="اضغط لتعديل الخصم"
                                  style="font-size: 0.95rem; padding: 3px 8px;">
                                <i class="fas fa-tag me-1"></i>خصم: ${totalDiscount.toFixed(2)}   (${itemDisc.toFixed(2)} للقطعة)
                            </span>
                            <button type="button" class="btn btn-sm text-danger p-0 ms-1" onclick="event.stopPropagation(); removeItemDiscount(${index});" title="إلغاء الخصم" style="line-height: 1;">
                                <i class="fas fa-times-circle" style="font-size: 1.1rem;"></i>
                            </button>
                        </div>
                    ` : ''}
                </div>
                <div class="text-end d-flex flex-column align-items-end justify-content-between h-100 ms-2">
                    <div class="fw-bold mb-1 item-subtotal-display" style="color: var(--primary-violet); font-size: 1.4rem;">${subtotal.toFixed(2)}</div>
                    ${hasDiscount ? `<small class="text-muted text-decoration-line-through mb-1" style="font-size: 0.9rem;">${(itemPrice * itemQty).toFixed(2)}</small>` : ''}
                    <div class="btn-group btn-group-sm mt-1" ondblclick="event.stopPropagation();">
                        <button type="button" class="btn btn-outline-secondary" onclick="event.stopPropagation(); decreaseQuantity(${index})" style="padding: 0.35rem 0.8rem; font-size: 1.1rem;">
                            <i class="fas fa-minus"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" onclick="event.stopPropagation(); increaseQuantity(${index})" style="padding: 0.35rem 0.8rem; font-size: 1.1rem;">
                            <i class="fas fa-plus"></i>
                        </button>
                        <button type="button" class="btn btn-outline-danger" onclick="event.stopPropagation(); removeItem(${index})" style="padding: 0.35rem 0.8rem; font-size: 1.1rem;">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
                <input type="hidden" name="itmname[]" value="${item.id}">
                <input type="hidden" name="itmqty[]" value="${itemQty}">
                <input type="hidden" name="itmprice[]" value="${itemPrice}">
                <input type="hidden" name="itmdisc[]" value="${itemDisc.toFixed(2)}">
                <input type="hidden" name="u_val[]" value="1">
                <input type="hidden" name="itmval[]" value="${subtotal.toFixed(2)}">
            </div>
        `;
    });
    
    itemData.innerHTML = html;
    if (itemCount) itemCount.textContent = selectedItems.length;
    if (totalQty) totalQty.textContent = totalQuantity;
    updateTotals();
}

function increaseQuantity(index) {
    if (selectedItems[index]) {
        selectedItems[index].quantity += 1;
        updateOrderDisplay();
    }
}

function decreaseQuantity(index) {
    if (selectedItems[index] && selectedItems[index].quantity > 1) {
        selectedItems[index].quantity -= 1;
        updateOrderDisplay();
    }
}

function removeItem(index) {
    if (selectedItems[index]) {
        selectedItems.splice(index, 1);
        updateOrderDisplay();
    }
}

function removeItemDiscount(index) {
    if (selectedItems[index]) {
        selectedItems[index].discount = 0;
        selectedItems[index].discountPercent = 0;
        updateOrderDisplay();
    }
}

// نافذة خصم الصنف عند الضغط مرتين
function openItemDiscountModal(index) {
    const item = selectedItems[index];
    if (!item) return;

    const currentPrice = parseFloat(item.price) || 0;
    const currentQty = parseFloat(item.quantity) || 1;
    const currentDisc = parseFloat(item.discount) || 0;
    const currentDiscPct = currentPrice > 0 ? ((currentDisc / currentPrice) * 100).toFixed(2) : '0';
    const currentTotalDisc = (currentDisc * currentQty).toFixed(2);

    Swal.fire({
        title: `<div style="font-size: 1.3rem; font-weight: bold; color: var(--primary-navy);"><i class="fas fa-tag me-2 text-danger"></i>خصم على الصنف</div><div style="font-size: 1.1rem; color: var(--primary-violet); margin-top: 6px;">${item.name}</div>`,
        html: `
            <div class="text-start" style="font-size: 0.95rem; direction: rtl;">
                <div class="mb-3 p-2 bg-light rounded text-center border">
                    <span class="mx-2">السعر: <b class="text-primary">${currentPrice.toFixed(2)}  </b></span> | 
                    <span class="mx-2">الكمية: <b class="text-success">${currentQty}</b></span> | 
                    <span class="mx-2">الإجمالي: <b>${(currentPrice * currentQty).toFixed(2)}  </b></span>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold mb-1"><i class="fas fa-money-bill me-1 text-success"></i>قيمة الخصم للقطعة ( ):</label>
                    <input type="number" 
                           id="swal_item_disc_val" 
                           class="form-control form-control-lg text-center fw-bold" 
                           data-price="${currentPrice}" 
                           data-qty="${currentQty}" 
                           step="any" min="0" max="${currentPrice}" 
                           value="${currentDisc > 0 ? currentDisc : ''}" 
                           placeholder="0.00">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold mb-1"><i class="fas fa-percent me-1 text-primary"></i>أو نسبة الخصم (%):</label>
                    <input type="number" 
                           id="swal_item_disc_pct" 
                           class="form-control form-control-lg text-center fw-bold" 
                           data-price="${currentPrice}" 
                           data-qty="${currentQty}" 
                           step="any" min="0" max="100" 
                           value="${currentDisc > 0 ? currentDiscPct : ''}" 
                           placeholder="0 %">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold mb-1"><i class="fas fa-calculator me-1 text-warning"></i>إجمالي خصم الصنف للكمية كاملة ( ):</label>
                    <input type="number" 
                           id="swal_item_disc_total" 
                           class="form-control form-control-lg text-center fw-bold" 
                           data-price="${currentPrice}" 
                           data-qty="${currentQty}" 
                           step="any" min="0" max="${(currentPrice * currentQty).toFixed(2)}" 
                           value="${currentDisc > 0 ? currentTotalDisc : ''}" 
                           placeholder="0.00">
                </div>
                <div class="text-center p-2 rounded border mb-2" style="background: #eef2ff; color: #4338ca; font-size: 1.1rem;">
                    صافي الصنف بعد الخصم: <b id="swal_item_net_preview" style="font-size: 1.3rem;">${(currentQty * Math.max(0, currentPrice - currentDisc)).toFixed(2)}</b>  
                </div>
                ${currentDisc > 0 ? `
                    <div class="mt-2">
                        <button type="button" class="btn btn-outline-danger btn-sm w-100" id="swal_clear_disc_btn">
                            <i class="fas fa-trash me-1"></i>إلغاء الخصم عن هذا الصنف
                        </button>
                    </div>
                ` : ''}
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: '<i class="fas fa-check me-1"></i>تطبيق الخصم',
        cancelButtonText: 'إلغاء',
        confirmButtonColor: '#635BFF',
        cancelButtonColor: '#6c757d',
        focusConfirm: false,
        onOpen: function() {
            var input = document.getElementById('swal_item_disc_val');
            if (input) {
                setTimeout(function() {
                    input.focus();
                    input.select();
                }, 50);
            }
        },
        preConfirm: function() {
            var valInput = document.getElementById('swal_item_disc_val');
            var pctInput = document.getElementById('swal_item_disc_pct');
            var val = parseFloat(valInput ? valInput.value : 0) || 0;
            var pct = parseFloat(pctInput ? pctInput.value : 0) || 0;
            if (val < 0 || val > currentPrice) {
                Swal.showValidationMessage('قيمة الخصم للقطعة يجب أن تكون بين 0 و ' + currentPrice);
                return false;
            }
            return { discount: val, discountPercent: pct };
        }
    }).then(function(result) {
        if (result && result.value) {
            item.discount = result.value.discount;
            item.discountPercent = result.value.discountPercent;
            updateOrderDisplay();
        }
    });
}

// مزامنة الخصم في نافذة خصم الصنف على keyup و input (عبر event delegation)
$(document).on('keyup input', '#swal_item_disc_pct', function() {
    const price = parseFloat($(this).data('price')) || 0;
    const qty = parseFloat($(this).data('qty')) || 1;
    let raw = $(this).val();
    let pct = parseFloat(raw) || 0;
    if (pct < 0) { pct = 0; $(this).val(0); }
    if (pct > 100) { pct = 100; $(this).val(100); }

    const unitDisc = (price * pct) / 100;
    const totalDisc = unitDisc * qty;

    $('#swal_item_disc_val').val(raw !== '' && unitDisc > 0 ? parseFloat(unitDisc.toFixed(2)) : (raw === '' ? '' : 0));
    $('#swal_item_disc_total').val(raw !== '' && totalDisc > 0 ? parseFloat(totalDisc.toFixed(2)) : (raw === '' ? '' : 0));

    const net = qty * Math.max(0, price - unitDisc);
    $('#swal_item_net_preview').text(net.toFixed(2));
});

$(document).on('keyup input', '#swal_item_disc_val', function() {
    const price = parseFloat($(this).data('price')) || 0;
    const qty = parseFloat($(this).data('qty')) || 1;
    let raw = $(this).val();
    let unitDisc = parseFloat(raw) || 0;
    if (unitDisc < 0) { unitDisc = 0; $(this).val(0); }
    if (unitDisc > price && price > 0) { unitDisc = price; $(this).val(price); }

    const pct = price > 0 ? (unitDisc / price) * 100 : 0;
    const totalDisc = unitDisc * qty;

    $('#swal_item_disc_pct').val(raw !== '' && pct > 0 ? parseFloat(pct.toFixed(2)) : (raw === '' ? '' : 0));
    $('#swal_item_disc_total').val(raw !== '' && totalDisc > 0 ? parseFloat(totalDisc.toFixed(2)) : (raw === '' ? '' : 0));

    const net = qty * Math.max(0, price - unitDisc);
    $('#swal_item_net_preview').text(net.toFixed(2));
});

$(document).on('keyup input', '#swal_item_disc_total', function() {
    const price = parseFloat($(this).data('price')) || 0;
    const qty = parseFloat($(this).data('qty')) || 1;
    let raw = $(this).val();
    let totalDisc = parseFloat(raw) || 0;
    const maxTotal = price * qty;
    if (totalDisc < 0) { totalDisc = 0; $(this).val(0); }
    if (totalDisc > maxTotal && maxTotal > 0) { totalDisc = maxTotal; $(this).val(maxTotal); }

    const unitDisc = qty > 0 ? (totalDisc / qty) : 0;
    const pct = price > 0 ? (unitDisc / price) * 100 : 0;

    $('#swal_item_disc_val').val(raw !== '' && unitDisc > 0 ? parseFloat(unitDisc.toFixed(2)) : (raw === '' ? '' : 0));
    $('#swal_item_disc_pct').val(raw !== '' && pct > 0 ? parseFloat(pct.toFixed(2)) : (raw === '' ? '' : 0));

    const net = Math.max(0, maxTotal - totalDisc);
    $('#swal_item_net_preview').text(net.toFixed(2));
});

$(document).on('click', '#swal_clear_disc_btn', function() {
    $('#swal_item_disc_val').val(0);
    $('#swal_item_disc_pct').val(0);
    $('#swal_item_disc_total').val(0);
    if (typeof Swal !== 'undefined' && Swal.clickConfirm) {
        Swal.clickConfirm();
    }
});

// تعديل سعر البيع مباشرة من سطر الصنف في الطلب
$(document).on('input change', '.item-price-input', function(e) {
    const index = parseInt($(this).data('index'));
    if (isNaN(index) || !selectedItems[index]) return;
    
    let newPrice = parseFloat($(this).val());
    if (isNaN(newPrice) || newPrice < 0) newPrice = 0;
    
    selectedItems[index].price = newPrice;
    
    // إذا كان الخصم أكبر من السعر الجديد، نقيد الخصم
    if (selectedItems[index].discount > newPrice) {
        selectedItems[index].discount = newPrice;
    }
    
    const item = selectedItems[index];
    const itemQty = parseFloat(item.quantity) || 1;
    const itemDisc = parseFloat(item.discount) || 0;
    const effectivePrice = Math.max(0, newPrice - itemDisc);
    const subtotal = itemQty * effectivePrice;
    
    const $row = $(this).closest('.order-item');
    $row.find('.item-subtotal-display').text(subtotal.toFixed(2));
    $row.find('input[name="itmprice[]"]').val(newPrice);
    $row.find('input[name="itmval[]"]').val(subtotal.toFixed(2));
    
    updateTotals();
});

function clearItems() {
    selectedItems = [];
    document.getElementById('itemData').innerHTML = '<p class="text-muted text-center" style="font-size: 0.8rem;">لا توجد أصناف</p>';
    const itemCount = document.getElementById('itemCount');
    const totalQty = document.getElementById('totalQty');
    if (itemCount) itemCount.textContent = '0';
    if (totalQty) totalQty.textContent = '0';
    updateTotals();
}

function updateTotals() {
    let total = 0;
    let totalQty = 0;
    selectedItems.forEach(item => {
        const itemPrice = parseFloat(item.price) || 0;
        const itemQty = parseFloat(item.quantity) || 0;
        const itemDisc = parseFloat(item.discount) || 0;
        const effectivePrice = Math.max(0, itemPrice - itemDisc);
        total += itemQty * effectivePrice;
        totalQty += itemQty;
    });
    
    const discount = parseFloat(document.getElementById('modal_discount')?.value || 0);
    const net = Math.max(0, total - discount);
    
    const totalDisplay = document.getElementById('total_display');
    const netDisplay = document.getElementById('net_display');
    const totalDisplayBtn = document.getElementById('total_display_btn');
    if (totalDisplay) totalDisplay.textContent = total.toFixed(2) + '  ';
    if (netDisplay) netDisplay.textContent = net.toFixed(2) + '  ';
    if (totalDisplayBtn) totalDisplayBtn.textContent = net.toFixed(2) + '  ';
    
    const totalInput = document.getElementById('total');
    const netInput = document.getElementById('net_val');
    if (totalInput) totalInput.value = total.toFixed(2);
    if (netInput) netInput.value = net.toFixed(2);
    
    const itemCountEl = document.getElementById('itemCount');
    const totalQtyEl = document.getElementById('totalQty');
    if (itemCountEl) itemCountEl.textContent = selectedItems.length;
    if (totalQtyEl) totalQtyEl.textContent = totalQty;
    
    if (document.getElementById('modal_total')) {
        document.getElementById('modal_total').textContent = total.toFixed(2) + '  ';
        document.getElementById('modal_net').textContent = net.toFixed(2) + '  ';
        if (typeof refreshPaymentAmountsAfterNetChange === 'function') {
            refreshPaymentAmountsAfterNetChange();
        } else if (typeof applyPayMethod === 'function') {
            applyPayMethod(true);
        } else {
            calculateChange();
        }
    }
}

function hideItems() {
    document.getElementById('itemsContainer').classList.remove('show');
    document.getElementById('noItemsMessage').style.display = 'block';
    
    document.querySelectorAll('.category-card').forEach(card => {
        card.classList.remove('active');
    });
}

window.getPaymentDueAmount = function getPaymentDueAmount() {
    return Math.max(0, parseFloat(document.getElementById('net_val')?.value) || 0);
};

window.syncMixedBankFromCash = function syncMixedBankFromCash(formatCash) {
    if (($('#pay_method').val() || 'cash') !== 'mixed') return;
    if (formatCash === undefined) formatCash = true;
    const due = getPaymentDueAmount();
    const $cash = $('#modal_paid_cash');
    let cash = parseFloat($cash.val());
    if (isNaN(cash) || cash < 0) cash = 0;
    if (cash > due) {
        cash = due;
        $cash.val(cash.toFixed(2));
    } else if (formatCash) {
        $cash.val(cash.toFixed(2));
    }
    $('#modal_paid_bank').val(Math.max(0, due - cash).toFixed(2));
};

window.refreshPaymentAmountsAfterNetChange = function refreshPaymentAmountsAfterNetChange() {
    const method = $('#pay_method').val() || 'cash';
    if (method === 'mixed') {
        syncMixedBankFromCash();
        calculateChange();
    } else if (typeof applyPayMethod === 'function') {
        applyPayMethod(true);
    } else {
        calculateChange();
    }
};

window.calculateChange = function calculateChange() {
    const net = parseFloat(document.getElementById('net_val')?.value) || 0;
    const paidCash = parseFloat(document.getElementById('modal_paid_cash')?.value) || 0;
    const paidBank = parseFloat(document.getElementById('modal_paid_bank')?.value) || 0;
    const change = (paidCash + paidBank) - net;
    const changeEl = document.getElementById('modal_change');
    if (changeEl) {
        changeEl.textContent = change.toFixed(2) + '  ';
        changeEl.className = 'pay-stat-val ' + (change < 0 ? 'text-danger' : 'text-success');
    }
};

function updateChange() {
    calculateChange();
}

function updateDiscountFromPercent() {
    const total = parseFloat(document.getElementById('total')?.value) || 0;
    const discPercEl = document.getElementById('modal_discperc');
    const discValEl = document.getElementById('modal_discount');
    const discHidden = document.getElementById('discount');
    
    const pct = parseFloat(discPercEl?.value) || 0;
    let val = 0;
    if (total > 0 && pct > 0) {
        val = (total * pct) / 100;
        if (val > total) val = total;
    }
    
    if (discValEl) {
        discValEl.value = pct > 0 ? parseFloat(val.toFixed(2)) : '';
    }
    if (discHidden) {
        discHidden.value = val.toFixed(2);
    }
    
    updateTotals();
}

function updateDiscountFromValue() {
    const total = parseFloat(document.getElementById('total')?.value) || 0;
    const discPercEl = document.getElementById('modal_discperc');
    const discValEl = document.getElementById('modal_discount');
    const discHidden = document.getElementById('discount');
    
    let val = parseFloat(discValEl?.value) || 0;
    if (val < 0) val = 0;
    if (val > total && total > 0) val = total;
    
    let pct = 0;
    if (total > 0 && val > 0) {
        pct = (val / total) * 100;
    }
    
    if (discPercEl) {
        discPercEl.value = val > 0 ? parseFloat(pct.toFixed(2)) : '';
    }
    if (discHidden) {
        discHidden.value = val.toFixed(2);
    }
    
    updateTotals();
}

function updateDiscount() {
    updateDiscountFromPercent();
}

function ensureHiddenInput(form, name) {
    let input = form.querySelector('input[name="' + name + '"]');
    if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        form.appendChild(input);
    }
    return input;
}

function submitPOS(action) {
    if (selectedItems.length === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'تنبيه',
            text: 'يجب إضافة صنف واحد على الأقل للطلب',
            confirmButtonText: 'حسناً'
        });
        return false;
    }

    const invalidRowIdx = selectedItems.findIndex(item => {
        const q = parseFloat(item.qty);
        return isNaN(q) || q <= 0;
    });
    if (invalidRowIdx !== -1) {
        Swal.fire({
            icon: 'warning',
            title: 'تنبيه',
            text: 'الكمية في الصف رقم ' + (invalidRowIdx + 1) + ' لا يمكن أن تكون صفراً أو فارغة',
            confirmButtonText: 'حسناً'
        });
        return false;
    }
    
    const clientId = document.querySelector('select[name="acc2_id"]')?.value;
    if (!clientId) {
        Swal.fire({
            icon: 'warning',
            title: 'تنبيه',
            text: 'يجب اختيار العميل أو إضافة عميل جديد أولاً',
            confirmButtonText: 'حسناً'
        });
        $('#paymentModal').modal('hide');
        return false;
    }

    const payMethod = $('#pay_method').val() || 'cash';
    if (payMethod === 'mixed' && typeof syncMixedBankFromCash === 'function') {
        syncMixedBankFromCash();
    }

    let paidCash = parseFloat($('#modal_paid_cash').val()) || 0;
    let paidBank = parseFloat($('#modal_paid_bank').val()) || 0;
    let fundId = $('#payment_fund_id').val();
    let bankId = $('#payment_bank_id').val();

    if (payMethod === 'cash') {
        paidBank = 0;
        bankId = '';
    } else if (payMethod === 'bank') {
        paidCash = 0;
        fundId = '';
    }

    if (paidCash > 0 && (!fundId || fundId == '0')) {
        Swal.fire({ icon: 'warning', title: 'تنبيه', text: 'يجب اختيار الصندوق عند الدفع كاش', confirmButtonText: 'حسناً' });
        return false;
    }
    if (paidBank > 0 && (!bankId || bankId == '0')) {
        Swal.fire({ icon: 'warning', title: 'تنبيه', text: 'يجب اختيار البنك عند الدفع شبكة', confirmButtonText: 'حسناً' });
        return false;
    }
    if (payMethod === 'mixed' && paidCash <= 0 && paidBank <= 0) {
        Swal.fire({ icon: 'warning', title: 'تنبيه', text: 'يجب توزيع المبلغ بين الكاش والشبكة', confirmButtonText: 'حسناً' });
        return false;
    }
    
    if (isSubmitting) {
        return false;
    }
    isSubmitting = true;
    
    const buttons = document.querySelectorAll('#paymentSaveBtn, #paymentPrintBtn');
    buttons.forEach(btn => {
        btn.disabled = true;
        if (!btn.dataset.originalText) {
            btn.dataset.originalText = btn.innerHTML;
        }
        btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>جاري الحفظ...';
    });
    
    const form = document.getElementById('posForm');
    ensureHiddenInput(form, 'submit').value = action;
    ensureHiddenInput(form, 'pay_method').value = payMethod;
    ensureHiddenInput(form, 'paid_cash').value = paidCash;
    ensureHiddenInput(form, 'paid_bank').value = paidBank;
    ensureHiddenInput(form, 'payment_fund_id').value = fundId || '';
    ensureHiddenInput(form, 'payment_bank_id').value = bankId || '';
    ensureHiddenInput(form, 'paid').value = (paidCash + paidBank);

    // للتوافق مع مسار الفاتورة القديم: fund_id = الصندوق أو البنك حسب المتاح
    const accountingFund = fundId || bankId || $('#payment_fund_id option:selected').val() || '';
    ensureHiddenInput(form, 'fund_id').value = accountingFund;
    
    $('#paymentModal').modal('hide');
    
    setTimeout(function() {
        HTMLFormElement.prototype.submit.call(form);
    }, 500);
    
    return true;
}

// تبديل وضع الشاشة الكاملة
function toggleFullscreen() {
    if (!document.fullscreenElement && !document.webkitFullscreenElement && 
        !document.mozFullScreenElement && !document.msFullscreenElement) {
        const elem = document.documentElement;
        if (elem.requestFullscreen) {
            elem.requestFullscreen();
        } else if (elem.webkitRequestFullscreen) {
            elem.webkitRequestFullscreen();
        } else if (elem.mozRequestFullScreen) {
            elem.mozRequestFullScreen();
        } else if (elem.msRequestFullscreen) {
            elem.msRequestFullscreen();
        }
    } else {
        if (document.exitFullscreen) {
            document.exitFullscreen();
        } else if (document.webkitExitFullscreen) {
            document.webkitExitFullscreen();
        } else if (document.mozCancelFullScreen) {
            document.mozCancelFullScreen();
        } else if (document.msExitFullscreen) {
            document.msExitFullscreen();
        }
    }
}

function updateFullscreenIcon() {
    const icon = document.getElementById('fullscreenIcon');
    if (document.fullscreenElement || document.webkitFullscreenElement || 
        document.mozFullScreenElement || document.msFullscreenElement) {
        icon.className = 'fas fa-compress';
    } else {
        icon.className = 'fas fa-expand';
    }
}

// منطق طريقة الدفع (كاش / شبكة / مختلط) — نفس pos_barcode
(function () {
    function setPayMethodUi(method, resetAmounts) {
        method = method || 'cash';
        $('#pay_method').val(method);

        $('#pay_method_btns [data-pay-method]').each(function () {
            var m = $(this).data('pay-method');
            $(this).removeClass('btn-success btn-primary btn-warning active btn-outline-success btn-outline-primary btn-outline-warning');
            if (m === method) {
                if (m === 'cash') $(this).addClass('btn-success active');
                else if (m === 'bank') $(this).addClass('btn-primary active');
                else $(this).addClass('btn-warning active');
            } else {
                if (m === 'cash') $(this).addClass('btn-outline-success');
                else if (m === 'bank') $(this).addClass('btn-outline-primary');
                else $(this).addClass('btn-outline-warning');
            }
        });

        var due = (typeof getPaymentDueAmount === 'function')
            ? getPaymentDueAmount()
            : Math.max(0, (parseFloat($('#net_val').val()) || 0));

        var $fundCol = $('#pay_fund_col');
        var $bankCol = $('#pay_bank_col');
        var $cashAmt = $('#pay_cash_amount_col');
        var $bankAmt = $('#pay_bank_amount_col');
        var $paidCash = $('#modal_paid_cash');
        var $paidBank = $('#modal_paid_bank');

        if (method === 'cash') {
            $fundCol.removeClass('col-6 d-none').addClass('col-12');
            $bankCol.addClass('d-none');
            $cashAmt.removeClass('col-6 d-none').addClass('col-12');
            $bankAmt.addClass('d-none');
            $paidCash.prop('readonly', false);
            $paidBank.prop('readonly', true);
            if (resetAmounts !== false) {
                $paidCash.val(due.toFixed(2));
                $paidBank.val('0.00');
            }
        } else if (method === 'bank') {
            $fundCol.addClass('d-none');
            $bankCol.removeClass('col-6 d-none').addClass('col-12');
            $cashAmt.addClass('d-none');
            $bankAmt.removeClass('col-6 d-none').addClass('col-12');
            $paidCash.prop('readonly', true);
            $paidBank.prop('readonly', true);
            if (resetAmounts !== false) {
                $paidCash.val('0.00');
                $paidBank.val(due.toFixed(2));
            }
            ensureBankSelected();
        } else {
            $fundCol.removeClass('col-12 d-none').addClass('col-6');
            $bankCol.removeClass('col-12 d-none').addClass('col-6');
            $cashAmt.removeClass('col-12 d-none').addClass('col-6');
            $bankAmt.removeClass('col-12 d-none').addClass('col-6');
            $paidCash.prop('readonly', false);
            $paidBank.prop('readonly', true);
            if (resetAmounts !== false) {
                $paidCash.val(due.toFixed(2));
                $paidBank.val('0.00');
            } else if (typeof syncMixedBankFromCash === 'function') {
                syncMixedBankFromCash();
            }
            ensureBankSelected();
        }

        if (typeof calculateChange === 'function') calculateChange();
    }

    function ensureBankSelected() {
        var $sel = $('#payment_bank_id');
        if (!$sel.length) return;
        if (!$sel.val()) {
            var $first = $sel.find('option[value!=""]').first();
            if ($first.length) $sel.val($first.val());
        }
    }

    window.setPayMethodUi = setPayMethodUi;
    window.applyPayMethod = function (resetAmounts) {
        setPayMethodUi($('#pay_method').val() || 'cash', resetAmounts);
    };

    $(document).on('click', '#pay_method_btns [data-pay-method]', function (e) {
        e.preventDefault();
        setPayMethodUi($(this).data('pay-method'), true);
    });

    $(document).on('shown.bs.modal', '#paymentModal', function () {
        setPayMethodUi($('#pay_method').val() || 'cash', true);
    });
})();

// Event listeners
document.addEventListener('DOMContentLoaded', function() {
    // تفعيل select2 للموظفين وغيرهم
    if (typeof $.fn.select2 !== 'undefined') {
        $('.select2-select').select2({
            theme: 'bootstrap4',
            width: '100%',
            dir: 'rtl'
        });

        // تفعيل select2 للعملاء مع دعم البحث بالاسم أو رقم الهاتف
        function clientMatcher(params, data) {
            if (!params.term || params.term.trim() === '') {
                return data;
            }
            if (!data) {
                return null;
            }
            const term = params.term.trim().toLowerCase();
            const name = (data.text || '').toLowerCase();
            
            let phone = '';
            if (data.element) {
                phone = ($(data.element).data('phone') || '').toString().toLowerCase();
            }

            if (name.indexOf(term) > -1 || phone.indexOf(term) > -1) {
                return data;
            }
            
            // دعم المجموعات (optgroups) في حال وجودها
            if (data.children && data.children.length > 0) {
                const matchedChildren = [];
                for (let i = 0; i < data.children.length; i++) {
                    const matchedChild = clientMatcher(params, data.children[i]);
                    if (matchedChild !== null) {
                        matchedChildren.push(matchedChild);
                    }
                }
                if (matchedChildren.length > 0) {
                    const clonedData = $.extend({}, data, true);
                    clonedData.children = matchedChildren;
                    return clonedData;
                }
            }
            return null;
        }

        $('#clientSelect').select2({
            theme: 'bootstrap4',
            width: '100%',
            dir: 'rtl',
            matcher: clientMatcher,
            placeholder: 'ابحث بالاسم أو الهاتف...',
            allowClear: false,
            language: {
                noResults: function() { return 'لا يوجد عملاء'; },
                searching: function() { return 'جاري البحث...'; }
            }
        });
    }

    // تحميل كل الأصناف عند فتح الصفحة
    loadAllItems();
    
    // focus على حقل الباركود
    document.getElementById('barcodeSearch')?.focus();
    
    // بحث بالباركود
    document.getElementById('barcodeSearch')?.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            searchByBarcode();
        }
    });
    
    // بحث عن الأصناف
    document.getElementById('searchItems')?.addEventListener('input', function(e) {
        searchItems();
    });
    
    document.getElementById('searchItems')?.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            searchItems();
        }
    });
    
    // مودال الدفع - مزامنة الخصم (نسبة وقيمة)
    $(document).off('keyup.posDisc input.posDisc', '#modal_discperc').on('keyup.posDisc input.posDisc', '#modal_discperc', function() {
        updateDiscountFromPercent();
    });
    $(document).off('keyup.posDisc input.posDisc', '#modal_discount').on('keyup.posDisc input.posDisc', '#modal_discount', function() {
        updateDiscountFromValue();
    });

    $(document).on('input', '#paymentModal .pay-num', function() {
        let v = String(this.value || '');
        v = v.replace(/[^\d.]/g, '');
        const parts = v.split('.');
        if (parts.length > 2) {
            v = parts[0] + '.' + parts.slice(1).join('');
        }
        if (this.value !== v) this.value = v;
    });

    $(document).on('keypress', '#paymentModal .pay-num', function(e) {
        const ch = String.fromCharCode(e.which);
        if (!/[0-9.]/.test(ch)) {
            e.preventDefault();
            return;
        }
        if (ch === '.' && String(this.value).indexOf('.') !== -1) {
            e.preventDefault();
        }
    });

    $(document).on('focus', '#modal_paid_cash', function() {
        if (this.readOnly) return;
        const el = this;
        setTimeout(function() { try { el.select(); } catch (e) {} }, 0);
    });

    $('#modal_paid_cash').on('input', function() {
        if (($('#pay_method').val() || 'cash') === 'mixed') {
            syncMixedBankFromCash(false);
        }
        calculateChange();
    });

    $('#modal_paid_cash').on('blur', function() {
        if (($('#pay_method').val() || 'cash') === 'mixed') {
            syncMixedBankFromCash(true);
        } else {
            let cash = parseFloat($(this).val());
            if (isNaN(cash) || cash < 0) cash = 0;
            $(this).val(cash.toFixed(2));
        }
        calculateChange();
    });
    
    $('#paymentModal').on('show.bs.modal', function() {
        updateTotals();
    });

    $('#paymentModal').on('shown.bs.modal', function() {
        $('#old_payment_container').hide();
        $('#paymentModal input[type="number"], #paymentModal input[type="text"]').off('click.selectAll focus.selectAll').on('click.selectAll focus.selectAll', function() {
            const el = this;
            setTimeout(function() { el.select(); }, 0);
        });
    });
    
    // تحديث أيقونة الشاشة الكاملة
    document.addEventListener('fullscreenchange', updateFullscreenIcon);
    document.addEventListener('webkitfullscreenchange', updateFullscreenIcon);
    document.addEventListener('mozfullscreenchange', updateFullscreenIcon);
    document.addEventListener('MSFullscreenChange', updateFullscreenIcon);

    // تغيير ستايل الصفحة كاملاً حسب نوع التاب المختار
    $('input[name="age"]').on('change', function() {
        applyTabStyle($(this).val());
        repriceClothesOrder();
    });

    $('#clientSelect').on('change', function() {
        if (isClothesReturn()) repriceClothesOrder();
    });

    // تطبيق الستايل الافتراضي عند تحميل الصفحة (بيع)
    applyTabStyle($('input[name="age"]:checked').val() || '1');

    // حفظ العميل الجديد عبر AJAX
    $('#saveAjaxClientBtn').on('click', function() {
        const name = $('#ajax_client_name').val().trim();
        const phone = $('#ajax_client_phone').val().trim();
        const address = $('#ajax_client_address').val().trim();
        const priceList = $('#ajax_client_price_list').val() || '1';

        if (name === '') {
            Swal.fire({
                icon: 'warning',
                title: 'تنبيه',
                text: 'يرجى إدخال اسم العميل',
                confirmButtonText: 'حسناً'
            });
            return;
        }

        $.ajax({
            url: 'ajax/add_client_ajax.php',
            type: 'POST',
            data: {
                name: name,
                phone: phone,
                address: address,
                price_list: priceList
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'تم بنجاح!',
                        text: response.message || 'تم إضافة العميل الجديد بنجاح',
                        timer: 3000,
                        showConfirmButton: false
                    });

                    // إضافة العميل الجديد لقائمة الاختيار وتحديده مع بيانات الهاتف للبحث
                    const displayPhone = response.phone ? response.phone : '';
                    const displayText = displayPhone ? response.name + ' - ' + displayPhone : response.name;
                    const $newOption = $('<option>', {
                        value: response.id,
                        text: displayText,
                        selected: true
                    }).attr('data-phone', displayPhone).attr('data-price-list', response.price_list || priceList);
                    
                    $('#clientSelect').append($newOption).trigger('change');

                    // إغلاق المودال وتصفير الفورم
                    $('#addClientModal').modal('hide');
                    $('#ajaxAddClientForm')[0].reset();
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ',
                        text: response.message || 'حدث خطأ أثناء إضافة العميل',
                        confirmButtonText: 'حسناً'
                    });
                }
            },
            error: function(xhr, status, error) {
                console.error(xhr.responseText);
                Swal.fire({
                    icon: 'error',
                    title: 'خطأ',
                    text: 'حدث خطأ في الاتصال بالخادم، يرجى المحاولة مرة أخرى.',
                    confirmButtonText: 'حسناً'
                });
            }
        });
    });
});

document.addEventListener('change', function(e) {
    if (!e.target || e.target.id !== 'invoicePriceList') return;
    if (isClothesReturn()) return;
    selectedItems.forEach(function(line) {
        line.price = priceFromValues(line.price1, line.price2, line.price3, selectedInvoicePriceList());
    });
    if (typeof updateOrderDisplay === 'function') updateOrderDisplay();
    if (window._clothesLastItems && typeof displayItems === 'function') {
        displayItems(window._clothesLastItems);
    }
});

// معالجات تغيير سعر البيع للصنف
$(document).on('input', '.item-price-input', function(e) {
    const idx = parseInt($(this).data('index'), 10);
    const val = parseFloat($(this).val());
    if (!isNaN(val) && val >= 0 && selectedItems[idx]) {
        selectedItems[idx].price = val;
        
        const item = selectedItems[idx];
        const disc = parseFloat(item.discount) || 0;
        const effectivePrice = Math.max(0, item.price - disc);
        const subtotal = item.quantity * effectivePrice;
        
        const $row = $(this).closest('.order-item');
        $row.find('.item-subtotal-display').text(subtotal.toFixed(2));
        $row.find('input[name="itmval[]"]').val(subtotal.toFixed(2));
        $row.find('input[name="itmprice[]"]').val(item.price);
        
        updateTotals();
    }
});

$(document).on('change', '.item-price-input', function(e) {
    const idx = parseInt($(this).data('index'), 10);
    const val = parseFloat($(this).val());
    if (isNaN(val) || val < 0) {
        if (selectedItems[idx]) {
            $(this).val(selectedItems[idx].price);
        }
    } else if (selectedItems[idx]) {
        selectedItems[idx].price = val;
        updateOrderDisplay();
    }
});

$(document).on('keypress', '.item-price-input', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        $(this).blur();
        document.getElementById('barcodeSearch')?.focus();
    }
});

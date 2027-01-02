<?php

/**
 * Invoice Processor Class
 * يجمع المنطق المشترك بين الإضافة والتعديل والحذف للفواتير
 */
class InvoiceProcessor {
    
    // تعريف ثوابت أنواع الفواتير
    const INVOICE_TYPES = [
        'PURCHASE' => 4,          // مشتريات
        'SALES' => 3,             // مبيعات  
        'POS' => 9,               // كاشير
        'PURCHASE_RETURN' => 10,  // مردود مشتريات
        'SALES_RETURN' => 11,     // مردود مبيعات
        'PURCHASE_ORDER' => 12,   // أمر شراء
        'SALES_ORDER' => 13,      // أمر بيع
        'OFFER' => 14,            // عرض سعر
        'STORE_TRANSFER' => 18,   // تحويل مخزني
        'BARCODE_PRINT' => 19,    // مستند طباعة باركود
        'MANUFACTURING' => 20,    // أمر تصنيع
    ];

    // تعريف أنواع العمليات المحاسبية
    const ACCOUNTING_TYPES = [
        'RECEIPT' => 1,           // سند قبض
        'PAYMENT' => 2,           // سند دفع
        'MULTI_RECEIPT' => 21,    // سند قبض متعدد
        'MULTI_PAYMENT' => 22,    // سند دفع متعدد
        'MULTI_JOURNAL' => 23,    // قيد متعدد
        'SALES_DISC' => 7,        // خصم مبيعات
        'PURCHASE_DISC' => 6,     // خصم مشتريات
        'COST_OF_SALES' => 20,    // قيد تكلفة مبيعات (journal_heads.pro_tybe)
        'CHEQUE_RECEIVE' => 24,         // شيك قبض
        'CHEQUE_PAY' => 25,             // شيك دفع
        'CHEQUE_COLLECT_RECEIVE' => 26, // تحصيل شيك قبض
        'CHEQUE_COLLECT_PAY' => 27,     // تحصيل شيك دفع
        'CHEQUE_ENDORSE' => 28,         // تظهير شيك
        'CHEQUE_PORTFOLIO_MOVE' => 29,  // تغيير حافظة شيك
    ];

    // كيان الصلاحية لكل نوع فاتورة (sales.add, purchases.edit ...)
    const TYPE_PERMISSION = [
        3  => 'sales',
        4  => 'purchases',
        9  => 'pos',
        10 => 'purchase_returns',
        11 => 'sales_returns',
        12 => 'purchase_orders',
        13 => 'sales_orders',
        14 => 'quotations',
        18 => 'store_transfers',
        19 => 'barcode_docs',
        20 => 'manufacturing',
    ];

    /** مستند طباعة باركود (أصناف فقط، بدون قيد/مخزون) */
    public static function isBarcodePrint(int $proTybe): bool
    {
        return $proTybe === self::INVOICE_TYPES['BARCODE_PRINT'];
    }

    /** مستندات بلا سداد نقدي (أوامر / عرض سعر / تحويل مخزني / طباعة باركود) */
    public static function isNonCashDocument(int $proTybe): bool
    {
        return in_array($proTybe, [
            self::INVOICE_TYPES['PURCHASE_ORDER'],
            self::INVOICE_TYPES['SALES_ORDER'],
            self::INVOICE_TYPES['OFFER'],
            self::INVOICE_TYPES['STORE_TRANSFER'],
            self::INVOICE_TYPES['BARCODE_PRINT'],
            self::INVOICE_TYPES['MANUFACTURING'],
        ], true);
    }

    /**
     * الصلاحية المطلوبة لفعل (view/add/edit/delete) على نوع فاتورة.
     * الكاشير: الإضافة pos.use، والعرض الجلسات المقفولة، والتعديل/الحذف صلاحيات المبيعات.
     */
    public static function permissionFor(int $type, string $action): string {
        $entity = self::TYPE_PERMISSION[$type] ?? null;
        if ($entity === null) {
            return 'unknown_invoice_type.' . $type;
        }
        if ($entity === 'pos') {
            return match ($action) {
                'add'    => 'pos.use',
                'view'   => 'pos.closed_sessions',
                default  => 'sales.' . $action,
            };
        }
        return $entity . '.' . $action;
    }

    public static function isCashPartyAccount($account) {
        return !empty($account['cash_only']);
    }

    /**
     * الحساب المعلَّم "تعامل نقدي فقط" لا يقبل الآجل: المدفوع يجب أن يساوي صافي الفاتورة.
     * يرجع رسالة الخطأ أو null.
     */
    public static function validateCashPartyPayment($conn, $pro_tybe, $acc_id, $paid, $net) {
        $types = [
            self::INVOICE_TYPES['SALES'],
            self::INVOICE_TYPES['PURCHASE'],
            self::INVOICE_TYPES['SALES_RETURN'],
            self::INVOICE_TYPES['PURCHASE_RETURN'],
        ];
        if (!in_array((int) $pro_tybe, $types, true) || (int) $acc_id <= 0) {
            return null;
        }

        $stmt = $conn->prepare("SELECT aname, cash_only FROM acc_head WHERE id = ? LIMIT 1");
        $acc_id = (int) $acc_id;
        $stmt->bind_param('i', $acc_id);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!self::isCashPartyAccount($account)) {
            return null;
        }
        if (abs(round((float) $paid - (float) $net, 2)) >= 0.01) {
            return 'الحساب "' . $account['aname'] . '" تعامل نقدي فقط — يجب أن يكون المدفوع مساوياً لصافي الفاتورة (' . round((float) $net, 2) . ')';
        }
        return null;
    }

    /** حساب الطرف (عميل/مورد) في الفاتورة حسب نوعها. */
    public static function partyAccountId(array $invoice): int
    {
        $proTybe = (int) ($invoice['pro_tybe'] ?? 0);
        $storeId = (int) ($invoice['store_id'] ?? 0);
        $acc1 = (int) ($invoice['acc1'] ?? 0);
        $acc2 = (int) ($invoice['acc2'] ?? 0);

        if ($proTybe === self::INVOICE_TYPES['PURCHASE_RETURN']) {
            // مردود مبيعات كاشير ملابس القديم: المخزن في acc1 والعميل في acc2
            if ($acc1 > 0 && $storeId > 0 && $acc1 === $storeId && $acc2 > 0 && $acc2 !== $storeId) {
                return $acc2;
            }
            return $acc1;
        }

        // مبيعات / كاشير ملابس قديمة: العميل في acc1 والمخزن في acc2
        if (in_array($proTybe, [self::INVOICE_TYPES['SALES'], self::INVOICE_TYPES['POS']], true)
            && $acc2 > 0 && $storeId > 0 && $acc2 === $storeId
            && $acc1 > 0 && $acc1 !== $storeId
        ) {
            return $acc1;
        }

        return $acc2;
    }

    /**
     * رصيد الطرف وقت الفاتورة (مدين - دائن: موجب = عليه، سالب = له) للطباعة.
     * السابق = حركات الحساب قبل الفاتورة (بالتاريخ ثم ترتيب القيد)، والحالي = السابق + أثر الفاتورة وسداداتها.
     * يرجع null لو الطرف "تعامل نقدي فقط" أو النوع مش فاتورة بطرف أو الفاتورة ملهاش قيد على الطرف.
     *
     * @return array{account_id:int, before:float, net:float, paid:float, after:float}|null
     */
    public static function partyBalanceSnapshot(mysqli $conn, array $invoice): ?array
    {
        $proTybe = (int) ($invoice['pro_tybe'] ?? 0);
        $partyDebitTypes = [
            self::INVOICE_TYPES['SALES'],
            self::INVOICE_TYPES['POS'],
            self::INVOICE_TYPES['PURCHASE_RETURN'],
        ];
        $partyCreditTypes = [
            self::INVOICE_TYPES['PURCHASE'],
            self::INVOICE_TYPES['SALES_RETURN'],
        ];
        if (!in_array($proTybe, array_merge($partyDebitTypes, $partyCreditTypes), true) || !empty($invoice['isdeleted'])) {
            return null;
        }

        $invoiceId = (int) ($invoice['id'] ?? 0);
        $accId = self::partyAccountId($invoice);
        if ($invoiceId <= 0 || $accId <= 0) {
            return null;
        }

        $stmt = $conn->prepare('SELECT cash_only FROM acc_head WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $accId);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$account || self::isCashPartyAccount($account)) {
            return null;
        }

        $ownEntry = '(COALESCE(je.op_id, 0) = ? OR COALESCE(je.op2, 0) = ? OR COALESCE(jh.op_id, 0) = ? OR COALESCE(jh.op2, 0) = ?)';

        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS cnt, MIN(je.id) AS first_id,
                    COALESCE(SUM(je.debit), 0) - COALESCE(SUM(je.credit), 0) AS effect
             FROM journal_entries je
             LEFT JOIN journal_heads jh ON jh.id = je.journal_id
             WHERE je.account_id = ? AND je.isdeleted = 0 AND $ownEntry"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('iiiii', $accId, $invoiceId, $invoiceId, $invoiceId, $invoiceId);
        $stmt->execute();
        $own = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$own || (int) $own['cnt'] === 0) {
            return null;
        }
        $firstEntryId = (int) $own['first_id'];
        $effect = (float) $own['effect'];

        $proDate = (string) ($invoice['pro_date'] ?? date('Y-m-d'));
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(je.debit), 0) - COALESCE(SUM(je.credit), 0) AS bal
             FROM journal_entries je
             LEFT JOIN journal_heads jh ON jh.id = je.journal_id
             WHERE je.account_id = ? AND je.isdeleted = 0
               AND NOT $ownEntry
               AND (COALESCE(jh.jdate, DATE(je.crtime)) < ?
                    OR (COALESCE(jh.jdate, DATE(je.crtime)) = ? AND je.id < ?))"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('iiiiissi', $accId, $invoiceId, $invoiceId, $invoiceId, $invoiceId, $proDate, $proDate, $firstEntryId);
        $stmt->execute();
        $before = (float) ($stmt->get_result()->fetch_assoc()['bal'] ?? 0);
        $stmt->close();

        $net = (float) ($invoice['fat_net'] ?? 0);
        $netSign = in_array($proTybe, $partyDebitTypes, true) ? 1 : -1;
        $paid = round($net - $netSign * $effect, 2);

        return [
            'account_id' => $accId,
            'before'     => round($before, 2),
            'net'        => round($net, 2),
            'paid'       => abs($paid) < 0.01 ? 0.0 : $paid,
            'after'      => round($before + $effect, 2),
        ];
    }

    /**
     * دالة الحصول على إعدادات نوع الفاتورة
     */
    public static function getInvoiceConfig($pro_tybe) {
        $configs = [
            self::INVOICE_TYPES['PURCHASE'] => [
                'note' => 'فاتورة مشتريات',
                'paid_note' => 'سند دفع',
                'disc_type' => self::ACCOUNTING_TYPES['PURCHASE_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['PAYMENT'],
                'cost_account' => 97
            ],
            self::INVOICE_TYPES['SALES'] => [
                'note' => 'فاتورة مبيعات',
                'paid_note' => 'سند قبض',
                'disc_type' => self::ACCOUNTING_TYPES['SALES_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['RECEIPT'],
                'cost_account' => 91
            ],
            self::INVOICE_TYPES['POS'] => [
                'note' => 'فاتورة ريسيت',
                'paid_note' => 'سند قبض',
                'disc_type' => self::ACCOUNTING_TYPES['SALES_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['RECEIPT'],
                'cost_account' => 91
            ],
            self::INVOICE_TYPES['PURCHASE_RETURN'] => [
                'note' => 'مردود مشتريات',
                'paid_note' => 'سند قبض',
                'disc_type' => self::ACCOUNTING_TYPES['PURCHASE_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['RECEIPT'],
                'cost_account' => 97
            ],
            self::INVOICE_TYPES['SALES_RETURN'] => [
                'note' => 'مردود مبيعات',
                'paid_note' => 'سند دفع',
                'disc_type' => self::ACCOUNTING_TYPES['SALES_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['PAYMENT'],
                'cost_account' => 91
            ],
            self::INVOICE_TYPES['PURCHASE_ORDER'] => [
                'note' => 'أمر شراء',
                'paid_note' => 'سند دفع',
                'disc_type' => self::ACCOUNTING_TYPES['PURCHASE_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['PAYMENT'],
                'cost_account' => 97
            ],
            self::INVOICE_TYPES['SALES_ORDER'] => [
                'note' => 'أمر بيع',
                'paid_note' => 'سند قبض',
                'disc_type' => self::ACCOUNTING_TYPES['SALES_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['RECEIPT'],
                'cost_account' => 91
            ],
            self::INVOICE_TYPES['OFFER'] => [
                'note' => 'عرض سعر',
                'paid_note' => 'سند قبض',
                'disc_type' => self::ACCOUNTING_TYPES['SALES_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['RECEIPT'],
                'cost_account' => 91
            ],
            self::INVOICE_TYPES['STORE_TRANSFER'] => [
                'note' => 'تحويل مخزني',
                'paid_note' => 'سند',
                'disc_type' => self::ACCOUNTING_TYPES['PURCHASE_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['PAYMENT'],
                'cost_account' => 0
            ],
            self::INVOICE_TYPES['BARCODE_PRINT'] => [
                'note' => 'مستند طباعة باركود',
                'paid_note' => 'سند',
                'disc_type' => self::ACCOUNTING_TYPES['PURCHASE_DISC'],
                'paid_type' => self::ACCOUNTING_TYPES['PAYMENT'],
                'cost_account' => 0
            ],
        ];
        
        return isset($configs[$pro_tybe]) ? $configs[$pro_tybe] : null;
    }

    /**
     * دالة تحديد الحسابات المحاسبية
     */
    public static function getAccountingAccounts($pro_tybe, $store_id, $acc2_id, $fund_id) {
        switch($pro_tybe) {
            case self::INVOICE_TYPES['PURCHASE']:
                return [
                    'acc1' => $store_id,
                    'acc2' => $acc2_id,
                    'acc3' => $acc2_id,
                    'acc4' => 97,
                    'acc5' => $acc2_id,
                    'acc6' => $fund_id
                ];
                
            case self::INVOICE_TYPES['SALES']:
            case self::INVOICE_TYPES['POS']:
                return [
                    'acc1' => $fund_id,      // الصندوق (مدين)
                    'acc2' => $acc2_id,      // العميل (دائن)
                    'acc3' => 91,            // حساب المبيعات
                    'acc4' => $acc2_id,      // العميل
                    'acc5' => $fund_id,      // الصندوق (للدفع)
                    'acc6' => $acc2_id       // العميل (للدفع الآجل)
                ];
                
            case self::INVOICE_TYPES['PURCHASE_RETURN']:
                return [
                    'acc1' => $acc2_id,
                    'acc2' => $store_id,
                    'acc3' => $acc2_id,
                    'acc4' => 97,
                    'acc5' => $fund_id,
                    'acc6' => $acc2_id
                ];
                
            case self::INVOICE_TYPES['SALES_RETURN']:
                return [
                    'acc1' => $store_id,
                    'acc2' => $acc2_id,
                    'acc3' => 91,
                    'acc4' => $acc2_id,
                    'acc5' => $acc2_id,
                    'acc6' => $fund_id
                ];
                
            case self::INVOICE_TYPES['PURCHASE_ORDER']:
                return [
                    'acc1' => $store_id,
                    'acc2' => $acc2_id,
                    'acc3' => $acc2_id,
                    'acc4' => 97,
                    'acc5' => $acc2_id,
                    'acc6' => $fund_id
                ];
                
            case self::INVOICE_TYPES['STORE_TRANSFER']:
                // مدين: المخزن الهدف | دائن: المخزن المصدر
                return [
                    'acc1' => $acc2_id,
                    'acc2' => $store_id,
                    'acc3' => $acc2_id,
                    'acc4' => $store_id,
                    'acc5' => $fund_id,
                    'acc6' => $acc2_id,
                ];

            case self::INVOICE_TYPES['BARCODE_PRINT']:
                // بلا قيد محاسبي — نملأ الحسابات بالمخزن فقط
                return [
                    'acc1' => $store_id,
                    'acc2' => $store_id,
                    'acc3' => $store_id,
                    'acc4' => $store_id,
                    'acc5' => $fund_id,
                    'acc6' => $store_id,
                ];

            case self::INVOICE_TYPES['SALES_ORDER']:
            case self::INVOICE_TYPES['OFFER']:
                return [
                    'acc1' => $acc2_id,
                    'acc2' => $store_id,
                    'acc3' => 91,
                    'acc4' => $acc2_id,
                    'acc5' => $fund_id,
                    'acc6' => $acc2_id
                ];
                
            default:
                throw new InvalidArgumentException('نوع فاتورة غير مدعوم');
        }
    }

    /**
     * الحصول على رقم الفاتورة التالي
     */
    public static function getNextInvoiceNumber($conn, $invoice_type) {
        $stmt = $conn->prepare("SELECT MAX(pro_id) as max_id FROM ot_head WHERE pro_tybe = ?");
        if (!$stmt) {
            throw new Exception('فشل في تحضير الاستعلام: ' . $conn->error);
        }
        
        $stmt->bind_param("i", $invoice_type);
        $stmt->execute();
        
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        return $row && $row['max_id'] ? ($row['max_id'] + 1) : 1;
    }

    /**
     * التحقق من توفر المخزون
     */
    public static function checkStockAvailability($conn, $item_id, $store_id, $required_qty) {
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(qty_in) - SUM(qty_out), 0) AS available 
             FROM fat_details 
             WHERE item_id = ? AND det_store = ? AND isdeleted = 0"
        );
        $stmt->bind_param("ii", $item_id, $store_id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $result['available'] >= $required_qty;
    }

    /**
     * الحصول على الرصيد الفعلي للصنف (عبر كل المخازن أو مخزن محدد)
     */
    public static function getRealStockQuantity($conn, $item_id, $store_id = null) {
        if ($store_id) {
            $stmt = $conn->prepare(
                "SELECT COALESCE(SUM(qty_in) - SUM(qty_out), 0) AS real_qty 
                 FROM fat_details 
                 WHERE item_id = ? AND det_store = ? AND isdeleted = 0"
            );
            $stmt->bind_param("ii", $item_id, $store_id);
        } else {
            $stmt = $conn->prepare(
                "SELECT COALESCE(SUM(qty_in) - SUM(qty_out), 0) AS real_qty 
                 FROM fat_details 
                 WHERE item_id = ? AND isdeleted = 0"
            );
            $stmt->bind_param("i", $item_id);
        }
        
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        return (float)($result['real_qty'] ?? 0);
    }

    /**
     * Soft-delete كامل لوحدة عملية على ot_head:
     * الرأس + البنود + القيود (op_id) + السندات المرتبطة (op2) وقيودها.
     *
     * @param bool $manageTransaction true = begin/commit داخل الدالة
     */
    public static function softDelete(mysqli $conn, int $id, bool $manageTransaction = true): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('معرّف فاتورة غير صالح');
        }

        if ($manageTransaction) {
            $conn->begin_transaction();
        }

        try {
            $relatedIds = self::fetchIds(
                $conn,
                'SELECT id FROM ot_head WHERE op2 = ? AND id <> ? AND isdeleted = 0',
                'ii',
                [$id, $id]
            );
            $opIds = array_merge([$id], $relatedIds);
            $journalIds = self::fetchJournalHeadIds($conn, $opIds);
            $accountIds = self::fetchJournalAccountIds($conn, $journalIds, $opIds);

            self::softDeleteJournalEntries($conn, $journalIds, $opIds);
            self::softDeleteJournalHeadsByIds($conn, $journalIds);
            foreach ($relatedIds as $relatedId) {
                self::softDeleteHeader($conn, $relatedId);
            }
            self::softDeleteDetails($conn, $id);
            self::softDeleteHeader($conn, $id);
            foreach (array_unique($accountIds) as $accountId) {
                self::recalcAccountBalance($conn, (int) $accountId);
            }

            if ($manageTransaction) {
                $conn->commit();
            }
        } catch (Throwable $e) {
            if ($manageTransaction) {
                $conn->rollback();
            }
            throw $e;
        }
    }

    /**
     * الفاتورة القائمة اللي السند (ot_head.op2) مربوط بيها، أو null لو السند مستقل.
     * @return array{id:int,pro_tybe:int,pro_id:mixed}|null
     */
    public static function linkedInvoiceOfVoucher(mysqli $conn, int $voucherId): ?array
    {
        $types = array_values(self::INVOICE_TYPES);
        $ph = implode(',', array_fill(0, count($types), '?'));
        $stmt = $conn->prepare(
            "SELECT p.id, p.pro_tybe, p.pro_id
             FROM ot_head v
             JOIN ot_head p ON p.id = v.op2 AND p.id <> v.id
             WHERE v.id = ? AND v.op2 > 0 AND p.isdeleted = 0 AND p.pro_tybe IN ($ph)
             LIMIT 1"
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير فحص ربط السند: ' . $conn->error);
        }
        $params = array_merge([$voucherId], $types);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        return ['id' => (int) $row['id'], 'pro_tybe' => (int) $row['pro_tybe'], 'pro_id' => $row['pro_id']];
    }

    /**
     * حذف نهائي للفاتورة: القيود وتفاصيلها، البنود، والسندات المرتبطة، ثم إعادة الأرصدة والكميات.
     */
    public static function hardDelete(mysqli $conn, int $id, bool $manageTransaction = true): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('معرّف فاتورة غير صالح');
        }

        if ($manageTransaction) {
            $conn->begin_transaction();
        }

        try {
            $recalcItemId = 0;
            $tyStmt = $conn->prepare('SELECT pro_tybe FROM ot_head WHERE id = ? LIMIT 1');
            if ($tyStmt) {
                $tyStmt->bind_param('i', $id);
                $tyStmt->execute();
                $tyRow = $tyStmt->get_result()->fetch_assoc();
                $tyStmt->close();
                if ($tyRow && (int) $tyRow['pro_tybe'] === self::INVOICE_TYPES['MANUFACTURING']) {
                    require_once __DIR__ . '/Manufacturing.php';
                    $recalcItemId = Manufacturing::finishedItemId($conn, $id);
                }
            }

            $relatedIds = self::fetchIds(
                $conn,
                'SELECT id FROM ot_head WHERE op2 = ? AND id <> ?',
                'ii',
                [$id, $id]
            );
            $opIds = array_values(array_unique(array_merge([$id], $relatedIds)));
            $journalIds = self::fetchLinkedJournalHeadIds($conn, $opIds);
            $accountIds = self::fetchLinkedJournalAccountIds($conn, $journalIds, $opIds);
            $itemIds = self::fetchLinkedItemIds($conn, $opIds);

            self::deleteLinkedJournalEntries($conn, $journalIds, $opIds);
            self::deleteLinkedJournalHeads($conn, $journalIds, $opIds);
            self::deleteLinkedDetails($conn, $opIds);
            self::deleteLinkedHeaders($conn, $opIds);

            foreach (array_unique($accountIds) as $accountId) {
                self::recalcAccountBalance($conn, (int) $accountId);
            }
            self::syncItemQuantitiesByIds($conn, $itemIds);
            if ($recalcItemId > 0) {
                require_once __DIR__ . '/Manufacturing.php';
                Manufacturing::recalcItemCost($conn, $recalcItemId);
            }

            if ($manageTransaction) {
                $conn->commit();
            }
        } catch (Throwable $e) {
            if ($manageTransaction) {
                $conn->rollback();
            }
            throw $e;
        }
    }

    /** Soft-delete رأس ot_head */
    public static function softDeleteHeader(mysqli $conn, int $id): void
    {
        $stmt = $conn->prepare('UPDATE ot_head SET isdeleted = 1, crtime = crtime WHERE id = ?');
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف الرأس: ' . $conn->error);
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
    }

    /** Soft-delete بنود fat_details المرتبطة بالفاتورة (pro_id = ot_head.id) */
    public static function softDeleteDetails(mysqli $conn, int $invoiceId): void
    {
        $stmt = $conn->prepare('UPDATE fat_details SET isdeleted = 1 WHERE pro_id = ?');
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف البنود: ' . $conn->error);
        }
        $stmt->bind_param('i', $invoiceId);
        $stmt->execute();
        $stmt->close();

        // بعض المسارات القديمة تربط عبر fatid
        $stmt = $conn->prepare('UPDATE fat_details SET isdeleted = 1 WHERE fatid = ? AND isdeleted = 0');
        if ($stmt) {
            $stmt->bind_param('i', $invoiceId);
            $stmt->execute();
            $stmt->close();
        }
    }

    /** Soft-delete سندات القبض/الدفع المرتبطة (ot_head.op2) */
    public static function softDeleteLinkedPayments(mysqli $conn, int $invoiceId, ?int $proTybe = null): void
    {
        if ($proTybe !== null) {
            $stmt = $conn->prepare(
                'UPDATE ot_head SET isdeleted = 1, crtime = crtime WHERE op2 = ? AND pro_tybe = ?'
            );
            if (!$stmt) {
                throw new Exception('فشل تحضير حذف السندات: ' . $conn->error);
            }
            $stmt->bind_param('ii', $invoiceId, $proTybe);
        } else {
            $stmt = $conn->prepare(
                'UPDATE ot_head SET isdeleted = 1, crtime = crtime WHERE op2 = ?'
            );
            if (!$stmt) {
                throw new Exception('فشل تحضير حذف السندات: ' . $conn->error);
            }
            $stmt->bind_param('i', $invoiceId);
        }
        $stmt->execute();
        $stmt->close();
    }

    /** Soft-delete قيود مرتبطة بـ op_id */
    public static function softDeleteJournalsByOpId(mysqli $conn, int $opId): void
    {
        $stmt = $conn->prepare('UPDATE journal_entries SET isdeleted = 1 WHERE op_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $opId);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conn->prepare('UPDATE journal_heads SET isdeleted = 1 WHERE op_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $opId);
            $stmt->execute();
            $stmt->close();
        }
    }

    /** Soft-delete قيود مرتبطة بـ op2 (سندات) */
    public static function softDeleteJournalsByOp2(mysqli $conn, int $op2): void
    {
        $stmt = $conn->prepare('UPDATE journal_entries SET isdeleted = 1 WHERE op2 = ?');
        if ($stmt) {
            $stmt->bind_param('i', $op2);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $conn->prepare('UPDATE journal_heads SET isdeleted = 1 WHERE op2 = ?');
        if ($stmt) {
            $stmt->bind_param('i', $op2);
            $stmt->execute();
            $stmt->close();
        }

        // بعض السجلات تربط journal_entries عبر journal_id فقط
        $stmt = $conn->prepare('SELECT id FROM journal_heads WHERE op2 = ?');
        if ($stmt) {
            $stmt->bind_param('i', $op2);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $jid = (int) $row['id'];
                $s2 = $conn->prepare('UPDATE journal_entries SET isdeleted = 1 WHERE journal_id = ?');
                if ($s2) {
                    $s2->bind_param('i', $jid);
                    $s2->execute();
                    $s2->close();
                }
            }
            $stmt->close();
        }
    }

    /** @param array<int,int|string> $params */
    private static function fetchIds(mysqli $conn, string $sql, string $types, array $params): array
    {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('فشل تحضير استعلام الحذف: ' . $conn->error);
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int) reset($row);
        }
        $stmt->close();
        return $ids;
    }

    /** @param int[] $opIds */
    private static function fetchJournalHeadIds(mysqli $conn, array $opIds): array
    {
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        if (empty($opIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($opIds), '?'));
        $types = str_repeat('i', count($opIds) * 2);
        $sql = "SELECT id FROM journal_heads
                WHERE isdeleted = 0 AND (op_id IN ($placeholders) OR op2 IN ($placeholders))";
        return self::fetchIds($conn, $sql, $types, array_merge($opIds, $opIds));
    }

    /**
     * @param int[] $journalIds
     * @param int[] $opIds
     * @return int[]
     */
    private static function fetchJournalAccountIds(mysqli $conn, array $journalIds, array $opIds): array
    {
        $journalIds = array_values(array_filter(array_map('intval', $journalIds)));
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        $parts = [];
        $params = [];
        if (!empty($journalIds)) {
            $parts[] = 'journal_id IN (' . implode(',', array_fill(0, count($journalIds), '?')) . ')';
            $params = array_merge($params, $journalIds);
        }
        if (!empty($opIds)) {
            $ph = implode(',', array_fill(0, count($opIds), '?'));
            $parts[] = "op_id IN ($ph)";
            $parts[] = "op2 IN ($ph)";
            $params = array_merge($params, $opIds, $opIds);
        }
        if (empty($parts)) {
            return [];
        }
        $sql = 'SELECT DISTINCT account_id FROM journal_entries WHERE isdeleted = 0 AND (' . implode(' OR ', $parts) . ')';
        return self::fetchIds($conn, $sql, str_repeat('i', count($params)), $params);
    }

    /** @param int[] $journalIds @param int[] $opIds */
    private static function softDeleteJournalEntries(mysqli $conn, array $journalIds, array $opIds): void
    {
        $journalIds = array_values(array_filter(array_map('intval', $journalIds)));
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        $parts = [];
        $params = [];
        if (!empty($journalIds)) {
            $parts[] = 'journal_id IN (' . implode(',', array_fill(0, count($journalIds), '?')) . ')';
            $params = array_merge($params, $journalIds);
        }
        if (!empty($opIds)) {
            $ph = implode(',', array_fill(0, count($opIds), '?'));
            $parts[] = "op_id IN ($ph)";
            $parts[] = "op2 IN ($ph)";
            $params = array_merge($params, $opIds, $opIds);
        }
        if (empty($parts)) {
            return;
        }
        $sql = 'UPDATE journal_entries SET isdeleted = 1 WHERE isdeleted = 0 AND (' . implode(' OR ', $parts) . ')';
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف تفاصيل القيود: ' . $conn->error);
        }
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute();
        $stmt->close();
    }

    /** @param int[] $journalIds */
    private static function softDeleteJournalHeadsByIds(mysqli $conn, array $journalIds): void
    {
        $journalIds = array_values(array_filter(array_map('intval', $journalIds)));
        if (empty($journalIds)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($journalIds), '?'));
        $stmt = $conn->prepare("UPDATE journal_heads SET isdeleted = 1 WHERE id IN ($placeholders)");
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف القيود: ' . $conn->error);
        }
        $stmt->bind_param(str_repeat('i', count($journalIds)), ...$journalIds);
        $stmt->execute();
        $stmt->close();
    }

    /** @param int[] $opIds @return int[] */
    private static function fetchLinkedJournalHeadIds(mysqli $conn, array $opIds): array
    {
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        if (empty($opIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($opIds), '?'));
        $types = str_repeat('i', count($opIds) * 2);
        $sql = "SELECT id FROM journal_heads WHERE op_id IN ($placeholders) OR op2 IN ($placeholders)";
        return self::fetchIds($conn, $sql, $types, array_merge($opIds, $opIds));
    }

    /**
     * @param int[] $journalIds
     * @param int[] $opIds
     * @return int[]
     */
    private static function fetchLinkedJournalAccountIds(mysqli $conn, array $journalIds, array $opIds): array
    {
        $journalIds = array_values(array_filter(array_map('intval', $journalIds)));
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        $parts = [];
        $params = [];
        if (!empty($journalIds)) {
            $parts[] = 'journal_id IN (' . implode(',', array_fill(0, count($journalIds), '?')) . ')';
            $params = array_merge($params, $journalIds);
        }
        if (!empty($opIds)) {
            $ph = implode(',', array_fill(0, count($opIds), '?'));
            $parts[] = "op_id IN ($ph)";
            $parts[] = "op2 IN ($ph)";
            $params = array_merge($params, $opIds, $opIds);
        }
        if (empty($parts)) {
            return [];
        }
        $sql = 'SELECT DISTINCT account_id FROM journal_entries WHERE ' . implode(' OR ', $parts);
        return self::fetchIds($conn, $sql, str_repeat('i', count($params)), $params);
    }

    /** @param int[] $opIds @return int[] */
    private static function fetchLinkedItemIds(mysqli $conn, array $opIds): array
    {
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        if (empty($opIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($opIds), '?'));
        $types = str_repeat('i', count($opIds) * 2);
        $sql = "SELECT DISTINCT item_id FROM fat_details WHERE fatid IN ($placeholders) OR pro_id IN ($placeholders)";
        return self::fetchIds($conn, $sql, $types, array_merge($opIds, $opIds));
    }

    /** @param int[] $journalIds @param int[] $opIds */
    private static function deleteLinkedJournalEntries(mysqli $conn, array $journalIds, array $opIds): void
    {
        $journalIds = array_values(array_filter(array_map('intval', $journalIds)));
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        $parts = [];
        $params = [];
        if (!empty($journalIds)) {
            $parts[] = 'journal_id IN (' . implode(',', array_fill(0, count($journalIds), '?')) . ')';
            $params = array_merge($params, $journalIds);
        }
        if (!empty($opIds)) {
            $ph = implode(',', array_fill(0, count($opIds), '?'));
            $parts[] = "op_id IN ($ph)";
            $parts[] = "op2 IN ($ph)";
            $params = array_merge($params, $opIds, $opIds);
        }
        if (empty($parts)) {
            return;
        }
        $sql = 'DELETE FROM journal_entries WHERE ' . implode(' OR ', $parts);
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف تفاصيل القيود: ' . $conn->error);
        }
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute();
        $stmt->close();
    }

    /** @param int[] $journalIds @param int[] $opIds */
    private static function deleteLinkedJournalHeads(mysqli $conn, array $journalIds, array $opIds): void
    {
        $journalIds = array_values(array_filter(array_map('intval', $journalIds)));
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        $parts = [];
        $params = [];
        if (!empty($journalIds)) {
            $parts[] = 'id IN (' . implode(',', array_fill(0, count($journalIds), '?')) . ')';
            $params = array_merge($params, $journalIds);
        }
        if (!empty($opIds)) {
            $ph = implode(',', array_fill(0, count($opIds), '?'));
            $parts[] = "op_id IN ($ph)";
            $parts[] = "op2 IN ($ph)";
            $params = array_merge($params, $opIds, $opIds);
        }
        if (empty($parts)) {
            return;
        }
        $sql = 'DELETE FROM journal_heads WHERE ' . implode(' OR ', $parts);
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف القيود: ' . $conn->error);
        }
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute();
        $stmt->close();
    }

    /** @param int[] $opIds */
    private static function deleteLinkedDetails(mysqli $conn, array $opIds): void
    {
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        if (empty($opIds)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($opIds), '?'));
        $sql = "DELETE FROM fat_details WHERE fatid IN ($placeholders) OR pro_id IN ($placeholders)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف البنود: ' . $conn->error);
        }
        $params = array_merge($opIds, $opIds);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute();
        $stmt->close();
    }

    /** @param int[] $opIds */
    private static function deleteLinkedHeaders(mysqli $conn, array $opIds): void
    {
        $opIds = array_values(array_filter(array_map('intval', $opIds)));
        if (empty($opIds)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($opIds), '?'));
        $sql = "DELETE FROM ot_head WHERE id IN ($placeholders)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف الفاتورة: ' . $conn->error);
        }
        $stmt->bind_param(str_repeat('i', count($opIds)), ...$opIds);
        $stmt->execute();
        $stmt->close();
    }

    /** @param int[] $itemIds */
    private static function syncItemQuantitiesByIds(mysqli $conn, array $itemIds): void
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));
        if (empty($itemIds)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
        $sql = "
            UPDATE myitems mi
            SET itmqty = (
                SELECT COALESCE(SUM(qty_in) - SUM(qty_out), 0)
                FROM fat_details fd
                WHERE fd.item_id = mi.id AND fd.isdeleted = 0
            )
            WHERE mi.id IN ($placeholders)
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('فشل تحضير تحديث الكميات: ' . $conn->error);
        }
        $stmt->bind_param(str_repeat('i', count($itemIds)), ...$itemIds);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * إعادة حساب ربح البنود من السعر/التكلفة/خصم السطر،
     * ثم توزيع خصم وإضافات رأس الفاتورة نسبيًا حسب قيمة كل بند (det_value)،
     * وتحديث fat_details.profit و ot_head.profit.
     * آمنة للتكرار: بتعيد الحساب من المكوّنات مش من الربح المخزّن.
     */
    public static function recalcProfit(mysqli $conn, int $invoiceId): float
    {
        $invoiceId = (int) $invoiceId;
        if ($invoiceId <= 0) {
            return 0.0;
        }

        $stmtHead = $conn->prepare(
            'SELECT pro_tybe,
                    COALESCE(fat_disc, 0) AS fat_disc,
                    COALESCE(fat_plus, 0) AS fat_plus,
                    COALESCE(fat_total, 0) AS fat_total
             FROM ot_head
             WHERE id = ? AND COALESCE(isdeleted, 0) = 0
             LIMIT 1'
        );
        if (!$stmtHead) {
            throw new Exception('فشل تحضير قراءة رأس الفاتورة للربح: ' . $conn->error);
        }
        $stmtHead->bind_param('i', $invoiceId);
        $stmtHead->execute();
        $head = $stmtHead->get_result()->fetch_assoc();
        $stmtHead->close();
        if (!$head) {
            return 0.0;
        }

        $proTybe = (int) ($head['pro_tybe'] ?? 0);
        $fatDisc = (float) ($head['fat_disc'] ?? 0);
        $fatPlus = (float) ($head['fat_plus'] ?? 0);
        $fatTotal = (float) ($head['fat_total'] ?? 0);
        $headerAdj = $fatPlus - $fatDisc;

        $salesTypes = [
            self::INVOICE_TYPES['SALES'],
            self::INVOICE_TYPES['POS'],
            self::INVOICE_TYPES['OFFER'],
            self::INVOICE_TYPES['SALES_ORDER'],
        ];
        $returnTypes = [
            self::INVOICE_TYPES['SALES_RETURN'],
        ];
        $isSales = in_array($proTybe, $salesTypes, true);
        $isReturn = in_array($proTybe, $returnTypes, true);
        if (!$isSales && !$isReturn) {
            // أنواع بلا ربح بنود: صفّر رأس الربح من مجموع البنود الحالي
            $stmtSum = $conn->prepare(
                'SELECT COALESCE(SUM(profit), 0) AS tprofit
                 FROM fat_details
                 WHERE (fatid = ? OR pro_id = ?) AND COALESCE(isdeleted, 0) = 0'
            );
            if (!$stmtSum) {
                throw new Exception('فشل تحضير مجموع الربح: ' . $conn->error);
            }
            $stmtSum->bind_param('ii', $invoiceId, $invoiceId);
            $stmtSum->execute();
            $profit = (float) (($stmtSum->get_result()->fetch_assoc()['tprofit'] ?? 0));
            $stmtSum->close();
            $stmtUp = $conn->prepare('UPDATE ot_head SET profit = ?, crtime = crtime WHERE id = ?');
            if ($stmtUp) {
                $stmtUp->bind_param('di', $profit, $invoiceId);
                $stmtUp->execute();
                $stmtUp->close();
            }
            return $profit;
        }

        $stmtLines = $conn->prepare(
            'SELECT id,
                    COALESCE(det_value, 0) AS det_value,
                    COALESCE(qty_in, 0) AS qty_in,
                    COALESCE(qty_out, 0) AS qty_out,
                    COALESCE(price, 0) AS price,
                    COALESCE(cost_price, 0) AS cost_price,
                    COALESCE(discount, 0) AS discount
             FROM fat_details
             WHERE (fatid = ? OR pro_id = ?) AND COALESCE(isdeleted, 0) = 0
             ORDER BY id ASC'
        );
        if (!$stmtLines) {
            throw new Exception('فشل تحضير بنود الربح: ' . $conn->error);
        }
        $stmtLines->bind_param('ii', $invoiceId, $invoiceId);
        $stmtLines->execute();
        $res = $stmtLines->get_result();
        $lines = [];
        $sumDet = 0.0;
        while ($row = $res->fetch_assoc()) {
            $detValue = (float) ($row['det_value'] ?? 0);
            $price = (float) ($row['price'] ?? 0);
            $cost = (float) ($row['cost_price'] ?? 0);
            $disc = (float) ($row['discount'] ?? 0);
            $qtyOut = (float) ($row['qty_out'] ?? 0);
            $qtyIn = (float) ($row['qty_in'] ?? 0);

            if ($isReturn) {
                $baseProfit = -(($qtyIn * ($price - $cost)) - $disc);
            } else {
                $baseProfit = ($qtyOut * ($price - $cost)) - $disc;
            }

            $lines[] = [
                'id' => (int) $row['id'],
                'det_value' => $detValue,
                'base' => $baseProfit,
            ];
            $sumDet += $detValue;
        }
        $stmtLines->close();

        if ($lines === []) {
            $profit = 0.0;
            $stmtUp = $conn->prepare('UPDATE ot_head SET profit = ?, crtime = crtime WHERE id = ?');
            if ($stmtUp) {
                $stmtUp->bind_param('di', $profit, $invoiceId);
                $stmtUp->execute();
                $stmtUp->close();
            }
            return $profit;
        }

        // أساس التوزيع: إجمالي الفاتورة قبل خصم الرأس، أو مجموع قيم البنود
        $basis = $fatTotal > 0.0001 ? $fatTotal : $sumDet;
        $stmtUpLine = $conn->prepare('UPDATE fat_details SET profit = ? WHERE id = ?');
        if (!$stmtUpLine) {
            throw new Exception('فشل تحضير تحديث ربح البند: ' . $conn->error);
        }

        $count = count($lines);
        $allocatedAdj = 0.0;
        $totalProfit = 0.0;
        foreach ($lines as $idx => $line) {
            if ($basis > 0.0001 && abs($headerAdj) > 0.0000001) {
                if ($idx === $count - 1) {
                    // آخر بند ياخد الباقي لتفادي فرق التقريب
                    $share = round($headerAdj - $allocatedAdj, 2);
                } else {
                    $share = round($headerAdj * ($line['det_value'] / $basis), 2);
                    $allocatedAdj += $share;
                }
            } else {
                $share = 0.0;
            }
            $lineProfit = round($line['base'] + $share, 2);
            $stmtUpLine->bind_param('di', $lineProfit, $line['id']);
            if (!$stmtUpLine->execute()) {
                $stmtUpLine->close();
                throw new Exception('فشل تحديث ربح البند #' . $line['id']);
            }
            $totalProfit += $lineProfit;
        }
        $stmtUpLine->close();

        $totalProfit = round($totalProfit, 2);
        $stmtUp = $conn->prepare('UPDATE ot_head SET profit = ?, crtime = crtime WHERE id = ?');
        if ($stmtUp) {
            $stmtUp->bind_param('di', $totalProfit, $invoiceId);
            $stmtUp->execute();
            $stmtUp->close();
        }
        return $totalProfit;
    }

    /**
     * Hard-purge للقيود والسندات والبنود قبل إعادة كتابة فاتورة عند التعديل.
     * Soft-delete لا يُستخدم هنا لأن triggers على journal_entries تحدّث acc_head.balance عند DELETE.
     * مسار مسح الفاتورة من المستخدم هو hardDelete().
     */
    public static function purgeRelatedForRewrite(mysqli $conn, int $invoiceId): void
    {
        $invoiceId = (int) $invoiceId;
        if ($invoiceId <= 0) {
            throw new InvalidArgumentException('معرّف فاتورة غير صالح');
        }

        $stmt = $conn->prepare('DELETE FROM fat_details WHERE fatid = ? OR pro_id = ?');
        if ($stmt) {
            $stmt->bind_param('ii', $invoiceId, $invoiceId);
            $stmt->execute();
            $stmt->close();
        }

        $journalIds = [];
        $stmt = $conn->prepare('SELECT id FROM journal_heads WHERE op_id = ? OR op2 = ?');
        if ($stmt) {
            $stmt->bind_param('ii', $invoiceId, $invoiceId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $journalIds[] = (int) $row['id'];
            }
            $stmt->close();
        }

        if (!empty($journalIds)) {
            $placeholders = implode(',', array_fill(0, count($journalIds), '?'));
            $types = str_repeat('i', count($journalIds));
            $stmt = $conn->prepare("DELETE FROM journal_entries WHERE journal_id IN ($placeholders)");
            if ($stmt) {
                $stmt->bind_param($types, ...$journalIds);
                $stmt->execute();
                $stmt->close();
            }
            $stmt = $conn->prepare("DELETE FROM journal_heads WHERE id IN ($placeholders)");
            if ($stmt) {
                $stmt->bind_param($types, ...$journalIds);
                $stmt->execute();
                $stmt->close();
            }
        }

        $stmt = $conn->prepare('DELETE FROM ot_head WHERE op2 = ?');
        if ($stmt) {
            $stmt->bind_param('i', $invoiceId);
            $stmt->execute();
            $stmt->close();
        }
    }

    // ─── Save helpers (header / journal / payments / details) ───

    public static function nextJournalNumber(mysqli $conn): int
    {
        $stmt = $conn->prepare('SELECT MAX(journal_id) as max_id FROM journal_heads');
        if (!$stmt) {
            throw new Exception('فشل تحضير رقم القيد: ' . $conn->error);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row && $row['max_id'] ? ((int) $row['max_id'] + 1) : 1;
    }

    /**
     * حساب المبيعات التشغيلي تحت 3111 — مش إيرادات التأجير (32%).
     * لو مفيش فرع، شغّل تحديثات قاعدة البيانات (043).
     */
    public static function resolveSalesAccountId(mysqli $conn): int
    {
        $stmt = $conn->prepare(
            "SELECT id FROM acc_head
             WHERE code LIKE '3111%' AND is_basic = 0 AND isdeleted = 0
             ORDER BY code LIMIT 1"
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : 0;
    }

    /**
     * تحديث حقول الدفع على رأس الفاتورة (paid_amount / status / notes).
     */
    public static function updatePaymentFields(
        mysqli $conn,
        int $invoiceId,
        float $paidCash,
        float $paidBank,
        int $paymentFundId,
        int $paymentBankId,
        float $headnet
    ): array {
        $totalPaid = $paidCash + $paidBank;
        $change = max(0, $totalPaid - $headnet);
        // ملاحظة: الحقل remaining_amount في المسار الأصلي كان يُخزَّن فيه الباقي (change) وليس المتبقي على العميل
        $status = ($totalPaid >= $headnet) ? 'paid' : (($totalPaid > 0) ? 'partial' : 'unpaid');
        $notes = json_encode([
            'paid_cash' => $paidCash,
            'paid_bank' => $paidBank,
            'payment_fund_id' => $paymentFundId,
            'payment_bank_id' => $paymentBankId,
            'change_amount' => $change,
        ], JSON_UNESCAPED_UNICODE);

        $stmt = $conn->prepare(
            'UPDATE ot_head SET paid_amount = ?, remaining_amount = ?, payment_status = ?, payment_notes = ? WHERE id = ?'
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير تحديث الدفع: ' . $conn->error);
        }
        $stmt->bind_param('ddssi', $totalPaid, $change, $status, $notes, $invoiceId);
        if (!$stmt->execute()) {
            throw new Exception('فشل تحديث حقول الدفع: ' . $stmt->error);
        }
        $stmt->close();

        return [
            'total_paid' => $totalPaid,
            'change' => $change,
            'status' => $status,
        ];
    }

    /**
     * حساب المبلغ الفعلي للكاش/البنك بعد خصم الباقي (الرجوع من الكاش أولاً).
     */
    public static function calcSplitPayment(float $paidCash, float $paidBank, float $headnet): array
    {
        $totalPaid = $paidCash + $paidBank;
        $change = max(0, $totalPaid - $headnet);
        $actualCash = max(0, $paidCash - $change);
        $actualBank = $paidBank;
        if ($change > $paidCash) {
            $remainingChange = $change - $paidCash;
            $actualCash = 0;
            $actualBank = max(0, $paidBank - $remainingChange);
        }
        return [
            'total_paid' => $totalPaid,
            'change' => $change,
            'actual_cash' => $actualCash,
            'actual_bank' => $actualBank,
        ];
    }

    /**
     * طرفا سند القبض/الدفع.
     * سند دفع: مدين الطرف (مورد/عميل) ودائن الصندوق أو البنك.
     * سند قبض: مدين الصندوق أو البنك ودائن الطرف.
     *
     * @return array{debit:int,credit:int}
     */
    public static function voucherSides(int $paidType, int $partyAccId, int $cashAccId): array
    {
        if ($paidType === self::ACCOUNTING_TYPES['PAYMENT']) {
            return ['debit' => $partyAccId, 'credit' => $cashAccId];
        }
        return ['debit' => $cashAccId, 'credit' => $partyAccId];
    }

    /**
     * إنشاء سند قبض/دفع مرتبط بفاتورة (ot_head.op2) + قيوده.
     *
     * @return int insert_id للسند
     */
    public static function createPaymentVoucher(mysqli $conn, array $opts): int
    {
        $paidType = (int) $opts['paid_type'];
        $amount = (float) $opts['amount'];
        $debitAcc = (int) $opts['debit_account'];
        $creditAcc = (int) $opts['credit_account'];
        $invoiceId = (int) $opts['invoice_id'];
        $proDate = (string) $opts['pro_date'];
        $empId = (int) ($opts['emp_id'] ?? 0);
        $userId = (int) ($opts['user_id'] ?? 0);
        $info = (string) ($opts['info'] ?? '');
        $details = (string) ($opts['details'] ?? '');

        if ($amount <= 0 || $debitAcc <= 0 || $creditAcc <= 0) {
            return 0;
        }

        $proId = self::getNextInvoiceNumber($conn, $paidType);
        $stmt = $conn->prepare(
            "INSERT INTO ot_head (
                pro_id, pro_tybe, is_journal, journal_tybe, info, pro_date,
                emp_id, acc1, acc2, pro_value, cost_center, profit, user, op2
            ) VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, ?, 1, 0, ?, ?)"
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير سند الدفع: ' . $conn->error);
        }
        $stmt->bind_param(
            'iiissiiidii',
            $proId,
            $paidType,
            $paidType,
            $info,
            $proDate,
            $empId,
            $debitAcc,
            $creditAcc,
            $amount,
            $userId,
            $invoiceId
        );
        if (!$stmt->execute()) {
            throw new Exception('فشل إدخال سند الدفع: ' . $stmt->error);
        }
        $voucherId = (int) $conn->insert_id;
        $stmt->close();

        $journalNum = self::nextJournalNumber($conn);
        $stmt = $conn->prepare(
            'INSERT INTO journal_heads (journal_id, op_id, total, jdate, details, user, op2)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير رأس قيد السند: ' . $conn->error);
        }
        $stmt->bind_param(
            'iidssii',
            $journalNum,
            $voucherId,
            $amount,
            $proDate,
            $details,
            $userId,
            $invoiceId
        );
        if (!$stmt->execute()) {
            throw new Exception('فشل إدخال رأس قيد السند: ' . $stmt->error);
        }
        $journalLastId = (int) $conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare(
            'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, op2)
             VALUES (?, ?, ?, 0, 0, ?)'
        );
        $stmt->bind_param('iidi', $journalLastId, $debitAcc, $amount, $invoiceId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare(
            'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, op2)
             VALUES (?, ?, 0, ?, 1, ?)'
        );
        $stmt->bind_param('iidi', $journalLastId, $creditAcc, $amount, $invoiceId);
        $stmt->execute();
        $stmt->close();

        return $voucherId;
    }

    /**
     * إنشاء سندات كاش + بنك لفاتورة جديدة (مسار doadd).
     */
    public static function createSplitPaymentVouchers(
        mysqli $conn,
        int $invoiceId,
        array $config,
        string $info,
        string $proDate,
        int $empId,
        int $userId,
        int $partyAccId,
        float $paidCash,
        float $paidBank,
        int $paymentFundId,
        int $paymentBankId,
        float $headnet,
        $proDisplayId = null
    ): array {
        $calc = self::calcSplitPayment($paidCash, $paidBank, $headnet);
        $created = ['cash' => 0, 'bank' => 0];
        $display = $proDisplayId ?? $invoiceId;
        $paidType = (int) $config['paid_type'];
        $paidNote = (string) ($config['paid_note'] ?? 'سند');
        $cashSides = self::voucherSides($paidType, $partyAccId, $paymentFundId);
        $cashMove = ($paidType === self::ACCOUNTING_TYPES['PAYMENT']) ? 'دفع كاش' : 'قبض كاش';
        $bankMove = ($paidType === self::ACCOUNTING_TYPES['PAYMENT']) ? 'دفع صرافة' : 'قبض صرافة';

        if ($calc['actual_cash'] > 0 && $paymentFundId > 0) {
            $created['cash'] = self::createPaymentVoucher($conn, [
                'paid_type' => $paidType,
                'amount' => $calc['actual_cash'],
                'debit_account' => $cashSides['debit'],
                'credit_account' => $cashSides['credit'],
                'invoice_id' => $invoiceId,
                'pro_date' => $proDate,
                'emp_id' => $empId,
                'user_id' => $userId,
                'info' => $info . ' - ' . $cashMove,
                'details' => $paidNote . ' كاش _ ' . $display,
            ]);
        }

        if ($calc['actual_bank'] > 0 && $paymentBankId > 0) {
            $bankSides = self::voucherSides($paidType, $partyAccId, $paymentBankId);
            $created['bank'] = self::createPaymentVoucher($conn, [
                'paid_type' => $paidType,
                'amount' => $calc['actual_bank'],
                'debit_account' => $bankSides['debit'],
                'credit_account' => $bankSides['credit'],
                'invoice_id' => $invoiceId,
                'pro_date' => $proDate,
                'emp_id' => $empId,
                'user_id' => $userId,
                'info' => $info . ' - ' . $bankMove,
                'details' => $paidNote . ' صرافة _ ' . $display,
            ]);
        }

        return $created + $calc;
    }

    /**
     * مزامنة دفعة واحدة بسيطة (مسار doedit التقليدي: paid واحد).
     */
    public static function syncSimplePayment(
        mysqli $conn,
        int $invoiceId,
        int $proTybe,
        array $config,
        array $accounts,
        string $info,
        string $proDate,
        int $empId,
        int $userId,
        float $paid
    ): void {
        $paidType = (int) $config['paid_type'];
        $partyAccId = (int) ($paidType === self::ACCOUNTING_TYPES['PAYMENT'] ? $accounts['acc5'] : $accounts['acc6']);
        $cashAccId = (int) ($paidType === self::ACCOUNTING_TYPES['PAYMENT'] ? $accounts['acc6'] : $accounts['acc5']);
        $sides = self::voucherSides($paidType, $partyAccId, $cashAccId);
        $debitAcc = $sides['debit'];
        $creditAcc = $sides['credit'];

        $stmt = $conn->prepare(
            'SELECT id FROM ot_head WHERE op2 = ? AND pro_tybe IN (1, 2) AND isdeleted = 0 ORDER BY id ASC'
        );
        $stmt->bind_param('i', $invoiceId);
        $stmt->execute();
        $res = $stmt->get_result();
        $voucherIds = [];
        while ($row = $res->fetch_assoc()) {
            $voucherIds[] = (int) $row['id'];
        }
        $stmt->close();

        if ($paid <= 0) {
            if (!empty($voucherIds)) {
                self::softDeleteLinkedPayments($conn, $invoiceId, self::ACCOUNTING_TYPES['RECEIPT']);
                self::softDeleteLinkedPayments($conn, $invoiceId, self::ACCOUNTING_TYPES['PAYMENT']);
                self::softDeleteJournalsByOp2($conn, $invoiceId);
            }
            return;
        }

        if (empty($voucherIds)) {
            self::createPaymentVoucher($conn, [
                'paid_type' => $paidType,
                'amount' => $paid,
                'debit_account' => $debitAcc,
                'credit_account' => $creditAcc,
                'invoice_id' => $invoiceId,
                'pro_date' => $proDate,
                'emp_id' => $empId,
                'user_id' => $userId,
                'info' => $info,
                'details' => ($config['paid_note'] ?? 'سند') . ' _ ' . $invoiceId,
            ]);
            return;
        }

        $keepId = $voucherIds[0];
        $stmt = $conn->prepare(
            'UPDATE ot_head SET info = ?, pro_date = ?, emp_id = ?, acc1 = ?, acc2 = ?, pro_value = ?, pro_tybe = ?, journal_tybe = ?, crtime = crtime
             WHERE id = ?'
        );
        $stmt->bind_param('ssiiidiii', $info, $proDate, $empId, $debitAcc, $creditAcc, $paid, $paidType, $paidType, $keepId);
        if (!$stmt->execute()) {
            throw new Exception('فشل تحديث سند الدفع: ' . $stmt->error);
        }
        $stmt->close();

        $touched = [$debitAcc, $creditAcc];
        $stmt = $conn->prepare('SELECT id FROM journal_heads WHERE op_id = ? AND isdeleted = 0');
        $stmt->bind_param('i', $keepId);
        $stmt->execute();
        $jres = $stmt->get_result();
        $journalIds = [];
        while ($row = $jres->fetch_assoc()) {
            $journalIds[] = (int) $row['id'];
        }
        $stmt->close();

        if (empty($journalIds)) {
            $stmt = $conn->prepare('SELECT id FROM journal_heads WHERE op2 = ? AND op_id <> ? AND isdeleted = 0');
            $stmt->bind_param('ii', $invoiceId, $invoiceId);
            $stmt->execute();
            $jres = $stmt->get_result();
            while ($row = $jres->fetch_assoc()) {
                $journalIds[] = (int) $row['id'];
            }
            $stmt->close();
        }

        foreach ($journalIds as $jr) {
            $stmt = $conn->prepare('SELECT account_id FROM journal_entries WHERE journal_id = ? AND isdeleted = 0');
            $stmt->bind_param('i', $jr);
            $stmt->execute();
            $eres = $stmt->get_result();
            while ($erow = $eres->fetch_assoc()) {
                $touched[] = (int) $erow['account_id'];
            }
            $stmt->close();

            $stmt = $conn->prepare('UPDATE journal_heads SET total = ?, jdate = ? WHERE id = ?');
            $stmt->bind_param('dsi', $paid, $proDate, $jr);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare(
                'UPDATE journal_entries SET account_id = ?, debit = ?, credit = 0 WHERE journal_id = ? AND tybe = 0'
            );
            $stmt->bind_param('idi', $debitAcc, $paid, $jr);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare(
                'UPDATE journal_entries SET account_id = ?, debit = 0, credit = ? WHERE journal_id = ? AND tybe = 1'
            );
            $stmt->bind_param('idi', $creditAcc, $paid, $jr);
            $stmt->execute();
            $stmt->close();
        }

        foreach (array_slice($voucherIds, 1) as $extraId) {
            $stmt = $conn->prepare('UPDATE ot_head SET isdeleted = 1, crtime = crtime WHERE id = ?');
            $stmt->bind_param('i', $extraId);
            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare('SELECT id FROM journal_heads WHERE op_id = ? AND isdeleted = 0');
            $stmt->bind_param('i', $extraId);
            $stmt->execute();
            $xres = $stmt->get_result();
            while ($xrow = $xres->fetch_assoc()) {
                $xid = (int) $xrow['id'];
                $s2 = $conn->prepare('SELECT account_id FROM journal_entries WHERE journal_id = ? AND isdeleted = 0');
                $s2->bind_param('i', $xid);
                $s2->execute();
                $ar = $s2->get_result();
                while ($arow = $ar->fetch_assoc()) {
                    $touched[] = (int) $arow['account_id'];
                }
                $s2->close();
                $s3 = $conn->prepare('UPDATE journal_entries SET isdeleted = 1 WHERE journal_id = ?');
                $s3->bind_param('i', $xid);
                $s3->execute();
                $s3->close();
                $s4 = $conn->prepare('UPDATE journal_heads SET isdeleted = 1 WHERE id = ?');
                $s4->bind_param('i', $xid);
                $s4->execute();
                $s4->close();
            }
            $stmt->close();
        }

        foreach (array_unique($touched) as $accId) {
            self::recalcAccountBalance($conn, (int) $accId);
        }
    }

    /** إعادة حساب رصيد حساب من قيوده غير المحذوفة. */
    public static function recalcAccountBalance(mysqli $conn, int $accountId): void
    {
        if ($accountId <= 0) {
            return;
        }
        $stmt = $conn->prepare(
            'UPDATE acc_head SET balance = (
                SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0)
                FROM journal_entries
                WHERE account_id = ? AND isdeleted = 0
             ) WHERE id = ?'
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ii', $accountId, $accountId);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * إنشاء قيد الفاتورة الرئيسي (op_id) — مسار الإضافة.
     */
    public static function createMainJournal(
        mysqli $conn,
        int $invoiceId,
        int $proTybe,
        array $config,
        array $accounts,
        int $partyAccId,
        float $headnet,
        string $proDate,
        int $userId
    ): int {
        $journalNum = self::nextJournalNumber($conn);
        $details = ($config['note'] ?? 'فاتورة') . ' _ ' . $invoiceId;
        $stmt = $conn->prepare(
            'INSERT INTO journal_heads (journal_id, total, jdate, details, user, op_id)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير رأس القيد: ' . $conn->error);
        }
        $stmt->bind_param('idssii', $journalNum, $headnet, $proDate, $details, $userId, $invoiceId);
        if (!$stmt->execute()) {
            throw new Exception('فشل إدخال رأس القيد: ' . $stmt->error);
        }
        $journalLastId = (int) $conn->insert_id;
        $stmt->close();

        [$debitAcc, $creditAcc] = self::mainJournalSides($conn, $proTybe, $accounts, $partyAccId);
        if ($debitAcc <= 0 || $creditAcc <= 0) {
            throw new Exception(
                'لا يوجد حساب فرعي تحت 3111 (المبيعات) أو حساب طرف غير صالح — شغّل «تحديث قاعدة البيانات» أولاً'
            );
        }

        $stmt = $conn->prepare(
            'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, op_id)
             VALUES (?, ?, ?, 0, 0, ?)'
        );
        $stmt->bind_param('iidi', $journalLastId, $debitAcc, $headnet, $invoiceId);
        if (!$stmt->execute()) {
            throw new Exception('فشل إدخال القيد المدين: ' . $stmt->error);
        }
        $stmt->close();

        $stmt = $conn->prepare(
            'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, op_id)
             VALUES (?, ?, 0, ?, 1, ?)'
        );
        $stmt->bind_param('iidi', $journalLastId, $creditAcc, $headnet, $invoiceId);
        if (!$stmt->execute()) {
            throw new Exception('فشل إدخال القيد الدائن: ' . $stmt->error);
        }
        $stmt->close();

        return $journalLastId;
    }

    /**
     * تحديث قيد الفاتورة الرئيسي عند التعديل.
     */
    public static function updateMainJournal(
        mysqli $conn,
        int $invoiceId,
        int $proTybe,
        array $config,
        array $accounts,
        int $partyAccId,
        float $headnet,
        string $proDate
    ): void {
        $details = ($config['note'] ?? 'فاتورة') . ' _ ' . $invoiceId;
        $costType = self::ACCOUNTING_TYPES['COST_OF_SALES'];
        $stmt = $conn->prepare(
            'UPDATE journal_heads SET total = ?, jdate = ?, details = ?
             WHERE op_id = ? AND isdeleted = 0 AND COALESCE(pro_tybe, 0) <> ?'
        );
        $stmt->bind_param('dssii', $headnet, $proDate, $details, $invoiceId, $costType);
        if (!$stmt->execute()) {
            throw new Exception('فشل تحديث رأس القيد: ' . $stmt->error);
        }
        $stmt->close();

        $stmt = $conn->prepare(
            'SELECT id FROM journal_heads
             WHERE op_id = ? AND isdeleted = 0 AND COALESCE(pro_tybe, 0) <> ?
             ORDER BY id LIMIT 1'
        );
        $stmt->bind_param('ii', $invoiceId, $costType);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return;
        }
        $journalId = (int) $row['id'];

        [$debitAcc, $creditAcc] = self::mainJournalSides($conn, $proTybe, $accounts, $partyAccId);
        if ($debitAcc <= 0 || $creditAcc <= 0) {
            throw new Exception(
                'لا يوجد حساب فرعي تحت 3111 (المبيعات) أو حساب طرف غير صالح — شغّل «تحديث قاعدة البيانات» أولاً'
            );
        }

        $stmt = $conn->prepare(
            'UPDATE journal_entries SET account_id = ?, debit = ?, credit = 0 WHERE journal_id = ? AND tybe = 0'
        );
        $stmt->bind_param('idi', $debitAcc, $headnet, $journalId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare(
            'UPDATE journal_entries SET account_id = ?, debit = 0, credit = ? WHERE journal_id = ? AND tybe = 1'
        );
        $stmt->bind_param('idi', $creditAcc, $headnet, $journalId);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * طرفا القيد الرئيسي [مدين، دائن].
     * مردود المبيعات: المبيعات مدين / العميل دائن — رجوع البضاعة للمخزن في قيد التكلفة.
     *
     * @return array{0:int,1:int}
     */
    private static function mainJournalSides(mysqli $conn, int $proTybe, array $accounts, int $partyAccId): array
    {
        if (in_array($proTybe, [self::INVOICE_TYPES['SALES'], self::INVOICE_TYPES['POS']], true)) {
            return [$partyAccId, self::resolveSalesAccountId($conn)];
        }
        if ($proTybe === self::INVOICE_TYPES['SALES_RETURN']) {
            return [self::resolveSalesAccountId($conn), $partyAccId];
        }
        return [(int) $accounts['acc1'], (int) $accounts['acc2']];
    }

    /** أول حساب فرعي تحت 42 (تكلفة البضاعة المباعة)، أو 0 لو مش موجود. */
    public static function resolveCostOfSalesAccountId(mysqli $conn): int
    {
        $stmt = $conn->prepare(
            "SELECT id FROM acc_head
             WHERE code LIKE '42%' AND is_basic = 0 AND isdeleted = 0
             ORDER BY code LIMIT 1"
        );
        if (!$stmt) {
            return 0;
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? (int) $row['id'] : 0;
    }

    /**
     * إعادة بناء قيد تكلفة المبيعات للفاتورة من بنودها (كمية × cost_price لكل مخزن).
     * مبيعات/كاشير: تكلفة البضاعة المباعة مدين / المخزن دائن. مردود مبيعات: العكس.
     * يُنشأ فقط لو للفاتورة قيد رئيسي قائم (الطلب المعلّق بلا قيود).
     * يُستدعى بعد حفظ البنود.
     *
     * @return int[] الحسابات المتأثرة (لو $recalcBalances = false يعيد حساب أرصدتها المستدعي)
     */
    public static function syncCostOfSalesJournal(mysqli $conn, int $invoiceId, bool $recalcBalances = true): array
    {
        $costType = self::ACCOUNTING_TYPES['COST_OF_SALES'];
        $touched = self::deleteCostOfSalesJournal($conn, $invoiceId);

        $stmt = $conn->prepare('SELECT pro_tybe, pro_date, user, isdeleted FROM ot_head WHERE id = ? LIMIT 1');
        if (!$stmt) {
            throw new Exception('فشل تحضير قراءة الفاتورة: ' . $conn->error);
        }
        $stmt->bind_param('i', $invoiceId);
        $stmt->execute();
        $head = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $proTybe = (int) ($head['pro_tybe'] ?? 0);
        $isReturn = $proTybe === self::INVOICE_TYPES['SALES_RETURN'];
        $types = [self::INVOICE_TYPES['SALES'], self::INVOICE_TYPES['POS'], self::INVOICE_TYPES['SALES_RETURN']];
        $amounts = [];

        if ($head && empty($head['isdeleted']) && in_array($proTybe, $types, true)
            && self::hasMainJournal($conn, $invoiceId)
        ) {
            $qtyCol = $isReturn ? 'qty_in' : 'qty_out';
            $stmt = $conn->prepare(
                "SELECT det_store, SUM($qtyCol * cost_price) AS cost
                 FROM fat_details
                 WHERE (fatid = ? OR pro_id = ?) AND isdeleted = 0 AND det_store > 0
                 GROUP BY det_store"
            );
            if (!$stmt) {
                throw new Exception('فشل تحضير حساب التكلفة: ' . $conn->error);
            }
            $stmt->bind_param('ii', $invoiceId, $invoiceId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $cost = round((float) $row['cost'], 2);
                if ($cost > 0) {
                    $amounts[(int) $row['det_store']] = $cost;
                }
            }
            $stmt->close();
        }

        $total = array_sum($amounts);
        $cogsAcc = $total > 0 ? self::resolveCostOfSalesAccountId($conn) : 0;
        if ($total > 0 && $cogsAcc <= 0) {
            error_log('قيد تكلفة المبيعات: لا يوجد حساب فرعي تحت 42 — شغّل تحديثات قاعدة البيانات (فاتورة ' . $invoiceId . ')');
        }

        if ($total > 0 && $cogsAcc > 0) {
            $journalNum = self::nextJournalNumber($conn);
            $details = 'قيد تكلفة ' . ($isReturn ? 'مردود مبيعات' : 'مبيعات') . ' _ ' . $invoiceId;
            $proDate = (string) $head['pro_date'];
            $userId = (int) $head['user'];
            $stmt = $conn->prepare(
                'INSERT INTO journal_heads (journal_id, total, jdate, details, user, op_id, pro_tybe)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            if (!$stmt) {
                throw new Exception('فشل تحضير رأس قيد التكلفة: ' . $conn->error);
            }
            $stmt->bind_param('idssiii', $journalNum, $total, $proDate, $details, $userId, $invoiceId, $costType);
            if (!$stmt->execute()) {
                throw new Exception('فشل إدخال رأس قيد التكلفة: ' . $stmt->error);
            }
            $journalId = (int) $conn->insert_id;
            $stmt->close();

            $entries = [];
            if ($isReturn) {
                foreach ($amounts as $storeId => $amount) {
                    $entries[] = [$storeId, $amount, 0.0, 0];
                }
                $entries[] = [$cogsAcc, 0.0, $total, 1];
            } else {
                $entries[] = [$cogsAcc, $total, 0.0, 0];
                foreach ($amounts as $storeId => $amount) {
                    $entries[] = [$storeId, 0.0, $amount, 1];
                }
            }

            $stmt = $conn->prepare(
                'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, op_id)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            if (!$stmt) {
                throw new Exception('فشل تحضير بنود قيد التكلفة: ' . $conn->error);
            }
            foreach ($entries as [$accountId, $debit, $credit, $tybe]) {
                $stmt->bind_param('iiddii', $journalId, $accountId, $debit, $credit, $tybe, $invoiceId);
                if (!$stmt->execute()) {
                    throw new Exception('فشل إدخال بند قيد التكلفة: ' . $stmt->error);
                }
                $touched[] = $accountId;
            }
            $stmt->close();
        }

        $touched = array_values(array_unique(array_map('intval', $touched)));
        if ($recalcBalances) {
            foreach ($touched as $accountId) {
                self::recalcAccountBalance($conn, $accountId);
            }
        }
        return $touched;
    }

    /**
     * بأثر رجعي: إعادة بناء قيود تكلفة المبيعات لكل فواتير المبيعات/الكاشير/مردود المبيعات
     * من cost_price المسجّل على البنود، وحذف قيود التكلفة لفواتير اتحذفت.
     * والقيود الرئيسية القديمة اللي بتقيد المخزن بقيمة البيع (مبيعات: المخزن دائن،
     * مردود: المخزن مدين) تتحوّل لحساب المبيعات، عشان المخزن ميتحركش غير بالتكلفة.
     *
     * @return array{invoices:int,journals:int,total_cost:float,main_fixed:int}
     */
    public static function rebuildAllCostOfSalesJournals(mysqli $conn): array
    {
        if (self::resolveCostOfSalesAccountId($conn) <= 0) {
            throw new Exception('لا يوجد حساب فرعي تحت 42 (تكلفة البضاعة المباعة) — شغّل "تحديث قاعدة البيانات" أولاً');
        }
        $salesAcc = self::resolveSalesAccountId($conn);
        if ($salesAcc <= 0) {
            throw new Exception('لا يوجد حساب فرعي تحت 3111 (المبيعات) — شغّل "تحديث قاعدة البيانات" أولاً');
        }

        $costType = self::ACCOUNTING_TYPES['COST_OF_SALES'];
        $sales = self::INVOICE_TYPES['SALES'];
        $pos = self::INVOICE_TYPES['POS'];
        $salesReturn = self::INVOICE_TYPES['SALES_RETURN'];

        $invoiceIds = self::fetchIds(
            $conn,
            'SELECT id FROM ot_head WHERE isdeleted = 0 AND pro_tybe IN (?, ?, ?)
             UNION
             SELECT DISTINCT op_id FROM journal_heads WHERE pro_tybe = ? AND op_id > 0',
            'iiii',
            [$sales, $pos, $salesReturn, $costType]
        );

        $conn->begin_transaction();
        try {
            $touched = [];

            // طرف المبيعات في القيد الرئيسي: كان بيتقيد غلط على مخزن أو إيرادات تأجير (32%)
            $stmt = $conn->prepare(
                'SELECT e.id, e.account_id, h.id AS invoice_id
                 FROM journal_entries e
                 JOIN journal_heads j ON j.id = e.journal_id
                 JOIN ot_head h ON h.id = j.op_id
                 WHERE h.isdeleted = 0 AND j.isdeleted = 0 AND e.isdeleted = 0
                   AND COALESCE(j.pro_tybe, 0) <> ? AND e.account_id <> ?
                   AND ((h.pro_tybe IN (?, ?) AND e.tybe = 1) OR (h.pro_tybe = ? AND e.tybe = 0))'
            );
            if (!$stmt) {
                throw new Exception('فشل تحضير تصحيح القيود الرئيسية: ' . $conn->error);
            }
            $stmt->bind_param('iiiii', $costType, $salesAcc, $sales, $pos, $salesReturn);
            $stmt->execute();
            $wrongEntries = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $fixedInvoices = [];
            if (!empty($wrongEntries)) {
                $fix = $conn->prepare('UPDATE journal_entries SET account_id = ? WHERE id = ?');
                if (!$fix) {
                    throw new Exception('فشل تحضير تصحيح القيود الرئيسية: ' . $conn->error);
                }
                foreach ($wrongEntries as $row) {
                    $entryId = (int) $row['id'];
                    $fix->bind_param('ii', $salesAcc, $entryId);
                    $fix->execute();
                    $touched[] = (int) $row['account_id'];
                    $touched[] = $salesAcc;
                    $fixedInvoices[(int) $row['invoice_id']] = true;
                }
                $fix->close();
            }

            foreach ($invoiceIds as $invoiceId) {
                $touched = array_merge($touched, self::syncCostOfSalesJournal($conn, (int) $invoiceId, false));
            }
            foreach (array_unique($touched) as $accountId) {
                self::recalcAccountBalance($conn, (int) $accountId);
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }

        $stmt = $conn->prepare(
            'SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS total
             FROM journal_heads WHERE pro_tybe = ? AND isdeleted = 0'
        );
        $stmt->bind_param('i', $costType);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return [
            'invoices' => count($invoiceIds),
            'journals' => (int) $stats['n'],
            'total_cost' => (float) $stats['total'],
            'main_fixed' => count($fixedInvoices),
        ];
    }

    /** هل للفاتورة قيد رئيسي قائم (غير قيد التكلفة)؟ */
    private static function hasMainJournal(mysqli $conn, int $invoiceId): bool
    {
        $costType = self::ACCOUNTING_TYPES['COST_OF_SALES'];
        $stmt = $conn->prepare(
            'SELECT 1 FROM journal_heads
             WHERE op_id = ? AND isdeleted = 0 AND COALESCE(pro_tybe, 0) <> ?
             LIMIT 1'
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $invoiceId, $costType);
        $stmt->execute();
        $found = (bool) $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $found;
    }

    /**
     * حذف نهائي لقيد التكلفة الحالي للفاتورة.
     *
     * @return int[] الحسابات اللي كانت عليه (لإعادة حساب أرصدتها)
     */
    private static function deleteCostOfSalesJournal(mysqli $conn, int $invoiceId): array
    {
        $costType = self::ACCOUNTING_TYPES['COST_OF_SALES'];
        $journalIds = self::fetchIds(
            $conn,
            'SELECT id FROM journal_heads WHERE op_id = ? AND pro_tybe = ?',
            'ii',
            [$invoiceId, $costType]
        );
        if (empty($journalIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($journalIds), '?'));
        $types = str_repeat('i', count($journalIds));
        $accountIds = self::fetchIds(
            $conn,
            "SELECT DISTINCT account_id FROM journal_entries WHERE journal_id IN ($placeholders)",
            $types,
            $journalIds
        );

        $stmt = $conn->prepare("DELETE FROM journal_entries WHERE journal_id IN ($placeholders)");
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف بنود قيد التكلفة: ' . $conn->error);
        }
        $stmt->bind_param($types, ...$journalIds);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("DELETE FROM journal_heads WHERE id IN ($placeholders)");
        if (!$stmt) {
            throw new Exception('فشل تحضير حذف قيد التكلفة: ' . $conn->error);
        }
        $stmt->bind_param($types, ...$journalIds);
        $stmt->execute();
        $stmt->close();

        return $accountIds;
    }

    /**
     * فئات السعر: قطاعي / جملة / السوق.
     * يعيد تسمية القيم الافتراضية القديمة (سعر 1 / سعر 2) ويضيف الناقص.
     */
    public static function priceLists(mysqli $conn): array
    {
        $defaults = [1 => 'قطاعي', 2 => 'جملة', 3 => 'السوق'];
        $legacy = [1 => 'سعر 1', 2 => 'سعر 2'];
        $fallback = [
            ['id' => 1, 'pname' => 'قطاعي'],
            ['id' => 2, 'pname' => 'جملة'],
            ['id' => 3, 'pname' => 'السوق'],
        ];

        try {
            foreach ($defaults as $id => $name) {
                $stmt = $conn->prepare('SELECT pname FROM price_lists WHERE id = ? LIMIT 1');
                if (!$stmt) {
                    return $fallback;
                }
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$row) {
                    $ins = $conn->prepare('INSERT INTO price_lists (id, pname, isdeleted) VALUES (?, ?, 0)');
                    if ($ins) {
                        $ins->bind_param('is', $id, $name);
                        $ins->execute();
                        $ins->close();
                    }
                } elseif (isset($legacy[$id]) && trim((string) $row['pname']) === $legacy[$id]) {
                    $upd = $conn->prepare('UPDATE price_lists SET pname = ? WHERE id = ?');
                    if ($upd) {
                        $upd->bind_param('si', $name, $id);
                        $upd->execute();
                        $upd->close();
                    }
                }
            }

            $res = $conn->query('SELECT id, pname FROM price_lists WHERE isdeleted = 0 ORDER BY id');
            if (!$res) {
                return $fallback;
            }
            $rows = $res->fetch_all(MYSQLI_ASSOC);
            return $rows ?: $fallback;
        } catch (Throwable $e) {
            return $fallback;
        }
    }

    public static function echoPriceListOptions(mysqli $conn, int $selected = 1): void
    {
        foreach (self::priceLists($conn) as $plist) {
            $id = (int) ($plist['id'] ?? 0);
            if ($id < 1 || $id > 3) {
                continue;
            }
            $sel = $id === $selected ? ' selected' : '';
            echo '<option value="' . $id . '"' . $sel . '>' . htmlspecialchars((string) $plist['pname'], ENT_QUOTES, 'UTF-8') . '</option>';
        }
    }

    public static function echoPriceListSelect(mysqli $conn, int $selected = 1, string $class = 'form-control form-control-sm', string $style = ''): void
    {
        $styleAttr = $style !== '' ? ' style="' . htmlspecialchars($style, ENT_QUOTES, 'UTF-8') . '"' : '';
        echo '<select name="price_list" id="invoicePriceList" class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' . $styleAttr . '>';
        self::echoPriceListOptions($conn, $selected);
        echo '</select>';
    }

    public static function tierPrice(array $row, int $listId): float
    {
        $p1 = (float) ($row['price1'] ?? 0);
        $p2 = (float) ($row['price2'] ?? 0);
        $p3 = (float) ($row['price3'] ?? 0);
        if ($p3 <= 0) {
            $p3 = (float) ($row['market_price'] ?? 0);
        }
        $picked = $p1;
        if ($listId === 2) {
            $picked = $p2;
        } elseif ($listId >= 3) {
            $picked = $p3;
        }
        if ($picked <= 0) {
            $picked = $p1;
        }
        return $picked;
    }

    /**
     * إدخال رأس فاتورة جديدة — يُرجع insert_id.
     */
    public static function insertHeader(mysqli $conn, array $d): int
    {
        $stmt = $conn->prepare(
            "INSERT INTO ot_head (
                pro_id, pro_tybe, is_stock, is_journal, journal_tybe, info, pro_date,
                accural_date, pro_pattren, pro_serial, price_list, store_id, emp_id,
                emp2_id, acc1, acc2, pro_value, fat_cost, cost_center, profit,
                fat_total, fat_disc, fat_disc_per, fat_plus, fat_plus_per,
                fat_tax, fat_tax_per, fat_net, user, jal_name, jal_notes, jal_amount
            ) VALUES (
                ?, ?, 1, 1, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 0,
                ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?
            )"
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير إدخال الفاتورة: ' . $conn->error);
        }

        $proId = $d['pro_id'];
        $proTybe = $d['pro_tybe'];
        $info = $d['info'] ?? '';
        $proDate = $d['pro_date'];
        $accural = $d['accural_date'] ?? '';
        $serial = $d['pro_serial'] ?? '';
        $priceList = (string) max(1, (int) ($d['price_list'] ?? 1));
        $storeId = $d['store_id'];
        $empId = $d['emp_id'];
        $emp2Id = $d['emp2_id'] ?? $empId;
        $acc1 = $d['acc1'];
        $acc2 = $d['acc2'];
        $headtotal = $d['headtotal'];
        $headdisc = $d['headdisc'];
        $discPer = $d['fat_disc_per'];
        $headplus = $d['headplus'];
        $plusPer = $d['fat_plus_per'];
        $headnet = $d['headnet'];
        $userId = $d['user_id'];
        $jalName = (string) ($d['jal_name'] ?? '');
        $jalNotes = (string) ($d['jal_notes'] ?? '');
        $jalAmount = $d['jal_amount'] ?? 0;

        // مطابق لـ doadd الأصلي (كل المعاملات كـ strings في bind)
        $stmt->bind_param(
            'ssssssssssssssssssssssss',
            $proId,
            $proTybe,
            $proTybe,
            $info,
            $proDate,
            $accural,
            $serial,
            $priceList,
            $storeId,
            $empId,
            $emp2Id,
            $acc1,
            $acc2,
            $headtotal,
            $headtotal,
            $headdisc,
            $discPer,
            $headplus,
            $plusPer,
            $headnet,
            $userId,
            $jalName,
            $jalNotes,
            $jalAmount
        );
        if (!$stmt->execute()) {
            throw new Exception('فشل إدخال الفاتورة: ' . $stmt->error);
        }
        $id = (int) $conn->insert_id;
        $stmt->close();
        return $id;
    }

    public static function updateHeader(mysqli $conn, int $invoiceId, array $d): void
    {
        $stmt = $conn->prepare(
            "UPDATE ot_head SET
                info = ?, pro_date = ?, accural_date = ?, pro_serial = ?, price_list = ?, store_id = ?,
                emp_id = ?, acc1 = ?, acc2 = ?, pro_value = ?, fat_cost = 0,
                fat_total = ?, fat_disc = ?, fat_disc_per = ?, fat_plus = ?, fat_plus_per = ?,
                fat_net = ?, acc_fund = ?, crtime = crtime
             WHERE id = ?"
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير تحديث الفاتورة: ' . $conn->error);
        }
        $info = $d['info'] ?? '';
        $proDate = $d['pro_date'];
        $accural = $d['accural_date'] ?? '';
        $serial = $d['pro_serial'] ?? '';
        $priceList = max(1, (int) ($d['price_list'] ?? 1));
        $storeId = (int) $d['store_id'];
        $empId = (int) $d['emp_id'];
        $acc1 = (int) $d['acc1'];
        $acc2 = (int) $d['acc2'];
        $headtotal = (float) $d['headtotal'];
        $headdisc = (float) $d['headdisc'];
        $discPer = (float) $d['fat_disc_per'];
        $headplus = (float) $d['headplus'];
        $plusPer = (float) $d['fat_plus_per'];
        $headnet = (float) $d['headnet'];
        $fundId = (int) ($d['fund_id'] ?? 0);

        $stmt->bind_param(
            'ssssiiiiidddddddii',
            $info,
            $proDate,
            $accural,
            $serial,
            $priceList,
            $storeId,
            $empId,
            $acc1,
            $acc2,
            $headtotal,
            $headtotal,
            $headdisc,
            $discPer,
            $headplus,
            $plusPer,
            $headnet,
            $fundId,
            $invoiceId
        );
        if (!$stmt->execute()) {
            throw new Exception('فشل تحديث الفاتورة: ' . $stmt->error);
        }
        $stmt->close();
    }

    /**
     * تحديث رأس فاتورة عند إعادة الكتابة من doadd (edit_id / POS).
     * يحافظ على pro_date الأصلي ويحدّث pro_tybe + jal_* + user.
     */
    public static function updateHeaderForRewrite(mysqli $conn, int $invoiceId, array $d): void
    {
        $stmt = $conn->prepare(
            "UPDATE ot_head SET
                pro_tybe = ?, info = ?, accural_date = ?,
                pro_serial = ?, price_list = ?, store_id = ?, emp_id = ?, emp2_id = ?,
                acc1 = ?, acc2 = ?, pro_value = ?, fat_total = ?,
                fat_disc = ?, fat_disc_per = ?, fat_plus = ?, fat_plus_per = ?,
                fat_net = ?, user = ?, jal_name = ?, jal_notes = ?, jal_amount = ?
             WHERE id = ?"
        );
        if (!$stmt) {
            throw new Exception('فشل تحضير تحديث رأس الفاتورة: ' . $conn->error);
        }

        $proTybe = $d['pro_tybe'];
        $info = $d['info'] ?? '';
        $accural = $d['accural_date'] ?? '';
        $serial = $d['pro_serial'] ?? '';
        $priceList = (string) max(1, (int) ($d['price_list'] ?? 1));
        $storeId = $d['store_id'];
        $empId = $d['emp_id'];
        $emp2Id = $d['emp2_id'] ?? $empId;
        $acc1 = $d['acc1'];
        $acc2 = $d['acc2'];
        $headtotal = $d['headtotal'];
        $headdisc = $d['headdisc'];
        $discPer = $d['fat_disc_per'];
        $headplus = $d['headplus'];
        $plusPer = $d['fat_plus_per'];
        $headnet = $d['headnet'];
        $userId = $d['user_id'];
        $jalName = $d['jal_name'] ?? '';
        $jalNotes = $d['jal_notes'] ?? '';
        $jalAmount = $d['jal_amount'] ?? 0;

        $stmt->bind_param(
            'ssssssssssssssssssssss',
            $proTybe,
            $info,
            $accural,
            $serial,
            $priceList,
            $storeId,
            $empId,
            $emp2Id,
            $acc1,
            $acc2,
            $headtotal,
            $headtotal,
            $headdisc,
            $discPer,
            $headplus,
            $plusPer,
            $headnet,
            $userId,
            $jalName,
            $jalNotes,
            $jalAmount,
            $invoiceId
        );
        if (!$stmt->execute()) {
            throw new Exception('فشل تحديث رأس الفاتورة: ' . $stmt->error);
        }
        $stmt->close();
    }

    public static function setTableId(mysqli $conn, int $invoiceId, int $tableId): void
    {
        if ($tableId <= 0 || $invoiceId <= 0) {
            return;
        }
        $stmt = $conn->prepare('UPDATE ot_head SET table_id = ? WHERE id = ?');
        if ($stmt) {
            $stmt->bind_param('ii', $tableId, $invoiceId);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Soft-delete البنود ثم إعادة إدراجها من مصفوفة أسطر موحّدة.
     * للتحويل المخزني: سطر خروج من المصدر + سطر دخول للهدف (destStoreId).
     *
     * @param list<array{item_id:int,qty:float,price:float,disc:float,disc_pct:float,sell_price?:float,u_val:float,notes?:string,crtime?:string}> $lines
     */
    public static function replaceDetails(
        mysqli $conn,
        int $invoiceId,
        int $proTybe,
        int $storeId,
        array $lines,
        bool $softDeleteFirst = true,
        bool $withCrtime = false,
        int $destStoreId = 0
    ): void {
        if ($softDeleteFirst) {
            self::softDeleteDetails($conn, $invoiceId);
        }

        if ($withCrtime) {
            $stmtDetails = $conn->prepare(
                "INSERT INTO fat_details (
                    pro_tybe, pro_id, item_id, u_val, qty_in, qty_out, doc_qty, price,
                    discount, disc_pct, det_value, fatid, fat_tybe, det_store, cost_price, profit, notes, crtime
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
        } else {
            $stmtDetails = $conn->prepare(
                "INSERT INTO fat_details (
                    pro_tybe, pro_id, item_id, u_val, qty_in, qty_out, doc_qty, price,
                    discount, disc_pct, det_value, fatid, fat_tybe, det_store, cost_price, profit, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
        }
        if (!$stmtDetails) {
            throw new Exception('فشل تحضير تفاصيل الفاتورة: ' . $conn->error);
        }

        $stmtItem = $conn->prepare('SELECT cost_price, itmqty, price1, price2, price3 FROM myitems WHERE id = ?');
        $stmtUpdate = [];
        $stmtUnitUpdate = [];
        foreach ([1, 2, 3] as $n) {
            $stmtUpdate[$n] = $conn->prepare("UPDATE myitems SET last_price = ?, cost_price = ?, price{$n} = ? WHERE id = ?");
            $stmtUnitUpdate[$n] = $conn->prepare("UPDATE item_units SET price{$n} = ? WHERE item_id = ? AND ABS(u_val - ?) < 0.0001");
            if (!$stmtUpdate[$n] || !$stmtUnitUpdate[$n]) {
                throw new Exception('فشل تحضير استعلامات الصنف: ' . $conn->error);
            }
        }
        if (!$stmtItem) {
            throw new Exception('فشل تحضير استعلامات الصنف: ' . $conn->error);
        }

        // خصم/إضافة رأس الفاتورة لتوزيعها على صافي تكلفة بنود المشتريات
        $fatDisc = 0.0;
        $fatPlus = 0.0;
        $fatTotal = 0.0;
        $stmtHeadCost = $conn->prepare(
            'SELECT COALESCE(fat_disc, 0) AS fat_disc,
                    COALESCE(fat_plus, 0) AS fat_plus,
                    COALESCE(fat_total, 0) AS fat_total
             FROM ot_head WHERE id = ? LIMIT 1'
        );
        if ($stmtHeadCost) {
            $stmtHeadCost->bind_param('i', $invoiceId);
            $stmtHeadCost->execute();
            $headCost = $stmtHeadCost->get_result()->fetch_assoc();
            $stmtHeadCost->close();
            if ($headCost) {
                $fatDisc = (float) ($headCost['fat_disc'] ?? 0);
                $fatPlus = (float) ($headCost['fat_plus'] ?? 0);
                $fatTotal = (float) ($headCost['fat_total'] ?? 0);
            }
        }

        foreach ($lines as $line) {
            $itemId = (int) ($line['item_id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }
            $qty = (float) ($line['qty'] ?? 1);
            $price = (float) ($line['price'] ?? 0);
            $disc = (float) ($line['disc'] ?? 0);
            $discPct = (float) ($line['disc_pct'] ?? 0);
            $sellPrice = (float) ($line['sell_price'] ?? 0);
            $uVal = (float) ($line['u_val'] ?? 1);
            if ($uVal <= 0) {
                $uVal = 1;
            }
            $lineNotes = trim((string) ($line['notes'] ?? ''));
            if (mb_strlen($lineNotes) > 255) {
                $lineNotes = mb_substr($lineNotes, 0, 255);
            }

            $stmtItem->bind_param('i', $itemId);
            $stmtItem->execute();
            $rowbl = $stmtItem->get_result()->fetch_assoc();
            if (!$rowbl) {
                throw new Exception('صنف غير موجود: ' . $itemId);
            }

            $oldPrice = (float) $rowbl['cost_price'];
            $sellList = (int) ($line['sell_list'] ?? 1);
            if ($sellList < 1 || $sellList > 3) {
                $sellList = 1;
            }
            $existingSell = (float) $rowbl['price' . $sellList];
            $costPrice = $oldPrice;
            $itmProfit = 0.0;

            // التحويل المخزني: السعر = متوسط تكلفة الشراء (cost_price)
            if ($proTybe === self::INVOICE_TYPES['STORE_TRANSFER']) {
                $price = $oldPrice * $uVal;
                $disc = 0.0;
                $discPct = 0.0;
            }

            [$qtyIn, $qtyOut] = self::resolveLineQty($proTybe, $qty, $uVal);
            $docQty = $qty * $uVal;
            // خصم السطر قيمة إجمالية للسطر (زي واجهة الفواتير والربح): القيمة = الكمية × السعر − الخصم
            $detValue = ($qty * $price) - $disc;

            $costUpdateTypes = $withCrtime
                ? [self::INVOICE_TYPES['PURCHASE']]
                : [self::INVOICE_TYPES['PURCHASE'], self::INVOICE_TYPES['PURCHASE_ORDER']];

            if (in_array($proTybe, $costUpdateTypes, true)) {
                // doadd: رصيد حقيقي؛ doedit (withCrtime): itmqty كما كان
                $oldQty = $withCrtime
                    ? (float) ($rowbl['itmqty'] ?? 0)
                    : self::getRealStockQuantity($conn, $itemId);
                // السعر المخزّن = وحدة أساسية قبل توزيع خصم الرأس؛ المتوسط من صافي السطر
                $grossUnit = $price / $uVal;
                $lineNet = $detValue;
                if ($fatTotal > 0.0001) {
                    $lineNet += ($fatPlus - $fatDisc) * ($detValue / $fatTotal);
                }
                $netUnit = ($qtyIn > 0.0000001) ? ($lineNet / $qtyIn) : 0.0;
                if ($netUnit < 0) {
                    $netUnit = 0.0;
                }
                $oldBalance = $oldPrice * $oldQty;
                $newBalance = $qtyIn * $netUnit;
                $totalBalance = $oldBalance + $newBalance;
                $totalQty = $oldQty + $qtyIn;
                if ($totalQty > 0) {
                    $costPrice = $totalBalance / $totalQty;
                }
                $sellUnit = ($sellPrice > 0) ? ($sellPrice / $uVal) : $existingSell;
                $stmtUpdate[$sellList]->bind_param('dddi', $netUnit, $costPrice, $sellUnit, $itemId);
                if (!$stmtUpdate[$sellList]->execute()) {
                    throw new Exception('فشل تحديث الصنف ' . $itemId);
                }
                if ($sellPrice > 0) {
                    $stmtUnitUpdate[$sellList]->bind_param('did', $sellPrice, $itemId, $uVal);
                    $stmtUnitUpdate[$sellList]->execute();
                }
                $price = $grossUnit;
            } elseif (in_array($proTybe, [
                self::INVOICE_TYPES['SALES'],
                self::INVOICE_TYPES['POS'],
                self::INVOICE_TYPES['OFFER'],
                self::INVOICE_TYPES['SALES_RETURN'],
            ], true)) {
                $unitPrice = $price / $uVal;
                // التكلفة = متوسط الصنف فقط (بدون خصم البيع)؛ الخصم يخصم من الربح
                $itmProfit = ($qty * $uVal * ($unitPrice - $oldPrice)) - $disc;
                if ($proTybe === self::INVOICE_TYPES['SALES_RETURN']) {
                    $itmProfit = -$itmProfit;
                }
                $price = $unitPrice;
                $costPrice = $oldPrice;
            } elseif ($proTybe === self::INVOICE_TYPES['STORE_TRANSFER']) {
                $price = $oldPrice;
            }

            $lineStores = [[$storeId, $qtyIn, $qtyOut, $detValue]];
            if ($proTybe === self::INVOICE_TYPES['STORE_TRANSFER']) {
                if ($destStoreId <= 0) {
                    throw new Exception('المخزن الهدف مطلوب للتحويل المخزني');
                }
                $baseQty = $qty * $uVal;
                // القيمة على سطر الخروج فقط عشان التقارير/الطباعة ما تتضاعفش
                $lineStores = [
                    [$storeId, 0.0, $baseQty, $detValue],
                    [$destStoreId, $baseQty, 0.0, 0.0],
                ];
            }

            foreach ($lineStores as [$lineStoreId, $lineQtyIn, $lineQtyOut, $lineDetValue]) {
                if ($withCrtime) {
                    $crtime = !empty($line['crtime']) ? (string) $line['crtime'] : date('Y-m-d H:i:s');
                    $stmtDetails->bind_param(
                        'iiiiddddddiiiiddss',
                        $proTybe,
                        $invoiceId,
                        $itemId,
                        $uVal,
                        $lineQtyIn,
                        $lineQtyOut,
                        $docQty,
                        $price,
                        $disc,
                        $discPct,
                        $lineDetValue,
                        $invoiceId,
                        $proTybe,
                        $lineStoreId,
                        $costPrice,
                        $itmProfit,
                        $lineNotes,
                        $crtime
                    );
                } else {
                    $stmtDetails->bind_param(
                        'iiiiddddddiiiidds',
                        $proTybe,
                        $invoiceId,
                        $itemId,
                        $uVal,
                        $lineQtyIn,
                        $lineQtyOut,
                        $docQty,
                        $price,
                        $disc,
                        $discPct,
                        $lineDetValue,
                        $invoiceId,
                        $proTybe,
                        $lineStoreId,
                        $costPrice,
                        $itmProfit,
                        $lineNotes
                    );
                }
                if (!$stmtDetails->execute()) {
                    throw new Exception('فشل إدخال تفاصيل الصنف ' . $itemId);
                }
            }
        }

        $stmtDetails->close();
        $stmtItem->close();
        foreach ([1, 2, 3] as $n) {
            $stmtUpdate[$n]->close();
            $stmtUnitUpdate[$n]->close();
        }
    }

    /** @return array{0:float,1:float} [qty_in, qty_out] */
    public static function resolveLineQty(int $proTybe, float $qty, float $uVal): array
    {
        if (in_array($proTybe, [
            self::INVOICE_TYPES['PURCHASE_ORDER'],
            self::INVOICE_TYPES['SALES_ORDER'],
            self::INVOICE_TYPES['OFFER'],
            self::INVOICE_TYPES['BARCODE_PRINT'],
        ], true)) {
            return [0.0, 0.0];
        }
        if (in_array($proTybe, [self::INVOICE_TYPES['PURCHASE'], self::INVOICE_TYPES['SALES_RETURN']], true)) {
            return [$qty * $uVal, 0.0];
        }
        if ($proTybe === self::INVOICE_TYPES['PURCHASE_RETURN']) {
            return [0.0, $qty * $uVal];
        }
        if (in_array($proTybe, [self::INVOICE_TYPES['SALES'], self::INVOICE_TYPES['POS'], self::INVOICE_TYPES['STORE_TRANSFER']], true)) {
            return [0.0, $qty * $uVal];
        }
        return [0.0, 0.0];
    }

    public static function syncItemQuantities(mysqli $conn, int $invoiceId): void
    {
        $sql = "
            UPDATE myitems mi
            SET itmqty = (
                SELECT COALESCE(SUM(qty_in) - SUM(qty_out), 0)
                FROM fat_details fd
                WHERE fd.item_id = mi.id AND fd.isdeleted = 0
            )
            WHERE mi.id IN (
                SELECT DISTINCT item_id FROM fat_details WHERE fatid = ?
            )
        ";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('i', $invoiceId);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * يمنع الكمية السالبة، وسعر البيع صفر في فواتير البيع.
     *
     * @return list<string>
     */
    public static function validateInvoiceLines(int $proTybe, array $post, $conn = null, $store_id = null, $prevent_negative_stock = false, $editing_invoice_id = null): array
    {
        $errors = [];
        if (self::isBarcodePrint($proTybe)) {
            return $errors;
        }
        $names = $post['itmname'] ?? null;
        if (!is_array($names)) {
            return $errors;
        }

        $salePriceOnLine = in_array($proTybe, [
            self::INVOICE_TYPES['SALES'],
            self::INVOICE_TYPES['POS'],
            self::INVOICE_TYPES['SALES_RETURN'],
            self::INVOICE_TYPES['SALES_ORDER'],
            self::INVOICE_TYPES['OFFER'],
        ], true);

        $needsSourceStock = in_array($proTybe, [
            self::INVOICE_TYPES['SALES'],
            self::INVOICE_TYPES['POS'],
            self::INVOICE_TYPES['STORE_TRANSFER'],
        ], true);

        $rowNo = 0;
        $usedStockByItem = [];
        foreach ($names as $index => $itemId) {
            if ($itemId === '' || $itemId === null) {
                continue;
            }
            $rowNo++;
            $qty = (float) ($post['itmqty'][$index] ?? 0);
            $uVal = (float) ($post['u_val'][$index] ?? 1);
            if ($uVal <= 0) {
                $uVal = 1;
            }
            $baseQty = $qty * $uVal;
            if ($qty < 0) {
                $errors[] = 'سطر ' . $rowNo . ': الكمية سالبة';
            } elseif ($proTybe === self::INVOICE_TYPES['POS'] && abs($qty) < 0.0000001) {
                $errors[] = 'سطر ' . $rowNo . ': الكمية صفر';
            }

            if ($salePriceOnLine) {
                $sale = (float) ($post['itmprice'][$index] ?? 0);
                if (abs($sale) < 0.0000001) {
                    $errors[] = 'سطر ' . $rowNo . ': البيع صفر';
                }
            }

            if ($prevent_negative_stock && $conn && $store_id && $needsSourceStock) {
                $available = self::getRealStockQuantity($conn, $itemId, $store_id);
                if ($editing_invoice_id) {
                    $stmtOld = $conn->prepare("SELECT COALESCE(SUM(qty_out), 0) AS old_qty FROM fat_details WHERE item_id = ? AND det_store = ? AND fatid = ? AND isdeleted = 0");
                    if ($stmtOld) {
                        $stmtOld->bind_param("iii", $itemId, $store_id, $editing_invoice_id);
                        $stmtOld->execute();
                        $resOld = $stmtOld->get_result()->fetch_assoc();
                        $available += (float)($resOld['old_qty'] ?? 0);
                        $stmtOld->close();
                    }
                }

                $itemKey = (string) $itemId;
                $totalNeeded = ($usedStockByItem[$itemKey] ?? 0.0) + $baseQty;
                $usedStockByItem[$itemKey] = $totalNeeded;
                if ($available + 0.0000001 < $totalNeeded) {
                    $label = $proTybe === self::INVOICE_TYPES['STORE_TRANSFER'] ? 'الكمية المحوّلة' : 'الكمية المباعة';
                    $errors[] = 'سطر ' . $rowNo . ': ' . $label . ' (' . $totalNeeded . ') أكبر من رصيد المخزن المصدر (' . $available . ')';
                }
            }
        }

        return $errors;
    }

    /**
     * بناء مصفوفة أسطر من $_POST القياسي للفواتير.
     */
    public static function linesFromPost(array $post): array
    {
        $lines = [];
        if (!isset($post['itmname'], $post['itmqty'], $post['itmprice'], $post['itmdisc'])) {
            return $lines;
        }
        $sellList = (int) ($post['price_list'] ?? 1);
        if ($sellList < 1 || $sellList > 3) {
            $sellList = 1;
        }
        foreach ($post['itmname'] as $index => $itmname) {
            if ($itmname === '' || $itmname === null) {
                continue;
            }
            $notes = trim((string) ($post['itmnotes'][$index] ?? ''));
            if (mb_strlen($notes) > 255) {
                $notes = mb_substr($notes, 0, 255);
            }
            $lines[] = [
                'sell_list' => $sellList,
                'item_id' => (int) $itmname,
                'qty' => (float) ($post['itmqty'][$index] ?? 1),
                'price' => (float) ($post['itmprice'][$index] ?? 0),
                'disc' => (float) ($post['itmdisc'][$index] ?? 0),
                'disc_pct' => (float) ($post['itmdisc_pct'][$index] ?? 0),
                'sell_price' => isset($post['itmsellprice'][$index]) ? (float) $post['itmsellprice'][$index] : 0,
                'u_val' => (float) ($post['u_val'][$index] ?? 1),
                'notes' => $notes,
                'crtime' => $post['detcrtime'][$index] ?? null,
            ];
        }
        return $lines;
    }

    /** أنواع البيع اللي تغيير سعر السطر فيها محتاج invoices.change_price */
    public static function isSalesSide(int $proTybe): bool
    {
        return in_array($proTybe, [
            self::INVOICE_TYPES['SALES'],
            self::INVOICE_TYPES['POS'],
            self::INVOICE_TYPES['SALES_RETURN'],
            self::INVOICE_TYPES['SALES_ORDER'],
            self::INVOICE_TYPES['OFFER'],
        ], true);
    }

    /** مستندات البيع الفعلية (بدون مردود المبيعات) */
    public static function isSellingDocument(int $proTybe): bool
    {
        return in_array($proTybe, [
            self::INVOICE_TYPES['SALES'],
            self::INVOICE_TYPES['POS'],
            self::INVOICE_TYPES['SALES_ORDER'],
            self::INVOICE_TYPES['OFFER'],
        ], true);
    }

    /**
     * خيارات الدور للتنبيه/المنع عند البيع بأقل من سعر التكلفة أو سعر الشراء الأخير.
     *
     * @return array{warn_cost:bool,block_cost:bool,warn_last:bool,block_last:bool}
     */
    public static function sellPriceGuardFlags(mysqli $conn, int $proTybe): array
    {
        if (!self::isSellingDocument($proTybe)) {
            return [
                'warn_cost' => false,
                'block_cost' => false,
                'warn_last' => false,
                'block_last' => false,
            ];
        }
        $userId = self::actingUserId($proTybe);
        return [
            'warn_cost'  => Can::userCan($conn, $userId, 'sales.warn_below_cost'),
            'block_cost' => Can::userCan($conn, $userId, 'sales.block_below_cost'),
            'warn_last'  => Can::userCan($conn, $userId, 'sales.warn_below_last_price'),
            'block_last' => Can::userCan($conn, $userId, 'sales.block_below_last_price'),
        ];
    }

    /**
     * التحقق على السيرفر من منع البيع بأقل من سعر التكلفة أو سعر الشراء الأخير حسب خيارات الدور.
     *
     * @return list<string>
     */
    public static function validateBelowCostPrices(mysqli $conn, int $proTybe, array $post): array
    {
        $flags = self::sellPriceGuardFlags($conn, $proTybe);
        if (!$flags['block_cost'] && !$flags['block_last']) {
            return [];
        }
        $names = $post['itmname'] ?? [];
        if (!is_array($names) || !$names) {
            return [];
        }

        $itemIds = [];
        foreach ($names as $itm) {
            $id = (int) $itm;
            if ($id > 0) {
                $itemIds[$id] = $id;
            }
        }
        if (!$itemIds) {
            return [];
        }

        $ids = array_values($itemIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT id, iname, COALESCE(cost_price, 0) AS cost_price, COALESCE(last_price, 0) AS last_price FROM myitems WHERE id IN ($placeholders)");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param(str_repeat('i', count($ids)), ...$ids);
        $stmt->execute();
        $res = $stmt->get_result();
        $itemsMap = [];
        while ($row = $res->fetch_assoc()) {
            $itemsMap[(int) $row['id']] = [
                'iname'      => (string) ($row['iname'] ?? ''),
                'cost_price' => (float) ($row['cost_price'] ?? 0),
                'last_price' => (float) ($row['last_price'] ?? 0),
            ];
        }
        $stmt->close();

        $errors = [];
        foreach ($names as $idx => $itm) {
            $itemId = (int) $itm;
            if ($itemId <= 0 || !isset($itemsMap[$itemId])) {
                continue;
            }
            $info = $itemsMap[$itemId];
            $uVal = (float) ($post['u_val'][$idx] ?? 1);
            if ($uVal <= 0) {
                $uVal = 1.0;
            }
            $qty = (float) ($post['itmqty'][$idx] ?? 1);
            $price = (float) ($post['itmprice'][$idx] ?? 0);
            $disc = max(0.0, (float) ($post['itmdisc'][$idx] ?? 0));
            $effectiveUnitPrice = $qty > 0 ? ($price - ($disc / $qty)) : $price;
            $effectiveBasePrice = $effectiveUnitPrice / $uVal;

            $label = $info['iname'] !== '' ? $info['iname'] : ('صنف #' . $itemId);
            if ($flags['block_cost'] && $info['cost_price'] > 0 && $effectiveBasePrice < $info['cost_price'] - 0.0001) {
                $minUnit = round($info['cost_price'] * $uVal, 2);
                $errors[] = "لا يمكن بيع الصنف \"{$label}\" بسعر أقل من سعر التكلفة ({$minUnit})";
            }
            if ($flags['block_last'] && $info['last_price'] > 0 && $effectiveBasePrice < $info['last_price'] - 0.0001) {
                $minUnit = round($info['last_price'] * $uVal, 2);
                $errors[] = "لا يمكن بيع الصنف \"{$label}\" بسعر أقل من سعر الشراء الأخير ({$minUnit})";
            }
        }
        return $errors;
    }

    public static function isPurchaseSide(int $proTybe): bool
    {
        return in_array($proTybe, [
            self::INVOICE_TYPES['PURCHASE'],
            self::INVOICE_TYPES['PURCHASE_RETURN'],
            self::INVOICE_TYPES['PURCHASE_ORDER'],
        ], true);
    }

    /** المستخدم الفعلي للسطر: في الكاشير بباركود الدخول هو pos_user_id */
    public static function actingUserId(int $proTybe): int
    {
        if ($proTybe === self::INVOICE_TYPES['POS'] && !empty($_SESSION['pos_user_id'])) {
            return (int) $_SESSION['pos_user_id'];
        }
        return Can::userId();
    }

    /**
     * صلاحيات تعديل سطر الفاتورة (للواجهة والسيرفر).
     * affects: تغيير القيمة بيعدّل السعر ولا الكمية (من الإعدادات).
     * في وضع "السعر" تغيير القيمة = تغيير سعر، فمحتاج الصلاحيتين في فواتير البيع.
     *
     * @return array{price:bool,value:bool,affects:string}
     */
    public static function lineEditFlags(mysqli $conn, int $proTybe, array $rowstg): array
    {
        $salesSide = self::isSalesSide($proTybe);
        $affects = ($rowstg[$salesSide ? 'sales_value_affects' : 'purchase_value_affects'] ?? 'price') === 'qty' ? 'qty' : 'price';
        // قبل تشغيل migration 070 الصلاحيات مش موجودة: نسيب السلوك القديم
        if (!array_key_exists('sales_value_affects', $rowstg)) {
            return ['price' => true, 'value' => false, 'affects' => $affects];
        }
        $userId = self::actingUserId($proTybe);
        $canPrice = !$salesSide || Can::userCan($conn, $userId, 'invoices.change_price');
        $canValue = ($salesSide || self::isPurchaseSide($proTybe))
            && Can::userCan($conn, $userId, 'invoices.change_value')
            && ($affects === 'qty' || $canPrice);
        return ['price' => $canPrice, 'value' => $canValue, 'affects' => $affects];
    }

    /**
     * آخر سعر بيع (وحدة أساسية) لكل صنف عند عميل.
     *
     * @param list<int> $itemIds
     * @return array<int, float>
     */
    public static function lastSaleBasePrices(mysqli $conn, int $clientId, array $itemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), fn ($id) => $id > 0)));
        if ($clientId <= 0 || !$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare(
            "SELECT fd.item_id, fd.price, fd.u_val, h.pro_tybe, h.acc1, h.acc2
             FROM fat_details fd
             INNER JOIN ot_head h ON h.id = fd.pro_id
             WHERE fd.item_id IN ($placeholders)
               AND COALESCE(fd.isdeleted, 0) = 0
               AND COALESCE(h.isdeleted, 0) = 0
               AND h.pro_tybe IN (3, 9)
               AND (h.acc2 = ? OR (h.pro_tybe = 9 AND h.acc1 = ?))
             ORDER BY h.id DESC, fd.id DESC"
        );
        if (!$stmt) {
            return [];
        }
        $params = array_merge($ids, [$clientId, $clientId]);
        $stmt->bind_param(str_repeat('i', count($params)), ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $prices = [];
        while ($row = $result->fetch_assoc()) {
            $itemId = (int) $row['item_id'];
            if (isset($prices[$itemId])) {
                continue;
            }
            // كاشير الملابس بيحفظ سعر الوحدة المختارة مش الأساسية
            $clothesSale = (int) $row['pro_tybe'] === 9
                && (int) $row['acc1'] === $clientId
                && (int) $row['acc2'] !== $clientId;
            $base = (float) $row['price'];
            if ($clothesSale) {
                $unit = (float) $row['u_val'];
                $base = $base / ($unit > 0 ? $unit : 1);
            }
            if ($base > 0) {
                $prices[$itemId] = round($base, 4);
            }
        }
        $stmt->close();
        return $prices;
    }

    /**
     * فواتير البيع: سعر السطر لازم يساوي سعر قائمة الصنف لو المستخدم معندوش invoices.change_price.
     * المقبول كمان: السعر المحفوظ في الفاتورة وقت التعديل، وآخر سعر بيع للعميل في مردود المبيعات.
     */
    public static function validateLinePrices(mysqli $conn, int $proTybe, array $post, array $rowstg, int $editingInvoiceId = 0): array
    {
        if (!self::isSalesSide($proTybe) || self::lineEditFlags($conn, $proTybe, $rowstg)['price']) {
            return [];
        }
        $names = $post['itmname'] ?? [];
        if (!is_array($names)) {
            return [];
        }
        $listId = max(1, (int) ($post['price_list'] ?? 1));

        $oldPrices = [];
        if ($editingInvoiceId > 0) {
            $stmtOld = $conn->prepare('SELECT item_id, price, u_val FROM fat_details WHERE fatid = ? AND isdeleted = 0');
            $stmtOld->bind_param('i', $editingInvoiceId);
            $stmtOld->execute();
            $resOld = $stmtOld->get_result();
            while ($old = $resOld->fetch_assoc()) {
                $oldUVal = (float) $old['u_val'] > 0 ? (float) $old['u_val'] : 1;
                $oldPrices[(int) $old['item_id']][] = (float) $old['price'];
                $oldPrices[(int) $old['item_id']][] = (float) $old['price'] * $oldUVal;
            }
            $stmtOld->close();
        }

        $lastSale = [];
        if ($proTybe === self::INVOICE_TYPES['SALES_RETURN']) {
            $lastSale = self::lastSaleBasePrices($conn, (int) ($post['acc2_id'] ?? 0), array_values($names));
        }

        $stmtItem = $conn->prepare('SELECT price1, price2, price3, market_price FROM myitems WHERE id = ? LIMIT 1');
        $stmtUnits = $conn->prepare(
            'SELECT price1, price2, price3 FROM item_units
             WHERE item_id = ? AND ABS(u_val - ?) < 0.0001 AND COALESCE(isdeleted, 0) = 0'
        );

        $errors = [];
        $rowNo = 0;
        foreach ($names as $index => $itemId) {
            if ($itemId === '' || $itemId === null) {
                continue;
            }
            $rowNo++;
            $itemId = (int) $itemId;
            $price = (float) ($post['itmprice'][$index] ?? 0);
            $uVal = (float) ($post['u_val'][$index] ?? 1);
            if ($uVal <= 0) {
                $uVal = 1;
            }

            $allowed = $oldPrices[$itemId] ?? [];
            if (isset($lastSale[$itemId])) {
                $allowed[] = $lastSale[$itemId] * $uVal;
            }
            $stmtUnits->bind_param('id', $itemId, $uVal);
            $stmtUnits->execute();
            $resUnits = $stmtUnits->get_result();
            while ($unit = $resUnits->fetch_assoc()) {
                $allowed[] = self::tierPrice($unit, $listId);
            }
            $stmtItem->bind_param('i', $itemId);
            $stmtItem->execute();
            $item = $stmtItem->get_result()->fetch_assoc();
            if ($item) {
                $allowed[] = self::tierPrice($item, $listId) * $uVal;
            }

            $matched = false;
            foreach ($allowed as $allowedPrice) {
                if (abs($allowedPrice - $price) < 0.01) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                $errors[] = 'سطر ' . $rowNo . ': غير مسموح لك بتغيير سعر الصنف';
            }
        }
        $stmtItem->close();
        $stmtUnits->close();
        return $errors;
    }

    /**
     * جلب فاتورة نشطة أو رمي استثناء
     */
    public static function getActiveInvoice(mysqli $conn, int $id): array
    {
        $stmt = $conn->prepare('SELECT * FROM ot_head WHERE id = ? AND isdeleted = 0');
        if (!$stmt) {
            throw new Exception('فشل تحضير استعلام الفاتورة: ' . $conn->error);
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $invoice = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$invoice) {
            throw new RuntimeException('invoice_not_found');
        }
        return $invoice;
    }
}

<?php
/**
 * سجل تعديلات الفواتير (invoice_audit_log).
 * الاستخدام: $before = InvoiceAudit::snapshot($conn, $id);  ...التعديل...  InvoiceAudit::logEdit($conn, $id, $before, $userId);
 * فشل التسجيل ما بيوقفش حفظ الفاتورة.
 */
class InvoiceAudit
{
    /** الحقول المراقبة في رأس الفاتورة */
    public const HEADER_FIELDS = [
        'pro_date' => 'التاريخ',
        'accural_date' => 'تاريخ الاستحقاق',
        'pro_serial' => 'الرقم التسلسلي',
        'info' => 'الملاحظات',
        'price_list' => 'قائمة الأسعار',
        'store_id' => 'المخزن',
        'emp_id' => 'الموظف',
        'acc1' => 'الحساب الأول',
        'acc2' => 'الحساب الثاني (العميل/المورد)',
        'fat_total' => 'الإجمالي',
        'fat_disc' => 'الخصم',
        'fat_plus' => 'الإضافات',
        'fat_net' => 'الصافي',
        'paid_amount' => 'المدفوع',
    ];

    /** حقول قيمتها id حساب/مخزن/موظف (اسمها بيتجاب وقت العرض) */
    public const ACCOUNT_FIELDS = ['store_id', 'emp_id', 'acc1', 'acc2'];

    /** لقطة من الفاتورة (رأس + بنود) — null لو فشل */
    public static function snapshot(mysqli $conn, int $invoiceId): ?array
    {
        try {
            $stmt = $conn->prepare('SELECT * FROM ot_head WHERE id = ? LIMIT 1');
            if (!$stmt) {
                return null;
            }
            $stmt->bind_param('i', $invoiceId);
            $stmt->execute();
            $head = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$head) {
                return null;
            }

            $fields = [];
            foreach (array_keys(self::HEADER_FIELDS) as $f) {
                $fields[$f] = $head[$f] ?? null;
            }

            $lines = [];
            $stmt = $conn->prepare(
                'SELECT item_id, u_val, qty_in, qty_out, doc_qty, price, discount, det_value
                 FROM fat_details WHERE (fatid = ? OR pro_id = ?) AND isdeleted = 0 ORDER BY id ASC'
            );
            if ($stmt) {
                $stmt->bind_param('ii', $invoiceId, $invoiceId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($d = $res->fetch_assoc()) {
                    $uVal = (float) ($d['u_val'] ?? 1);
                    if ($uVal <= 0) {
                        $uVal = 1.0;
                    }
                    $base = max((float) $d['qty_in'], (float) $d['qty_out'], (float) $d['doc_qty']);
                    $key = (int) $d['item_id'] . '|' . rtrim(rtrim(number_format($uVal, 4, '.', ''), '0'), '.');
                    if (!isset($lines[$key])) {
                        $lines[$key] = [
                            'item_id' => (int) $d['item_id'],
                            'qty' => 0.0,
                            'price' => round((float) $d['price'] * $uVal, 4),
                            'discount' => 0.0,
                            'total' => 0.0,
                        ];
                    }
                    $lines[$key]['qty'] += $base / $uVal;
                    $lines[$key]['discount'] += (float) $d['discount'];
                    $lines[$key]['total'] += (float) $d['det_value'];
                }
                $stmt->close();
            }

            return ['fields' => $fields, 'lines' => $lines];
        } catch (Throwable $e) {
            error_log('InvoiceAudit::snapshot ' . $e->getMessage());
            return null;
        }
    }

    /** يقارن لقطتين ويرجع التغييرات (فاضي لو مفيش) */
    public static function diff(array $before, array $after): array
    {
        $out = ['fields' => [], 'lines' => ['added' => [], 'removed' => [], 'changed' => []]];

        foreach (self::HEADER_FIELDS as $f => $label) {
            $o = $before['fields'][$f] ?? null;
            $n = $after['fields'][$f] ?? null;
            if (self::same($f, $o, $n)) {
                continue;
            }
            $out['fields'][] = ['k' => $f, 'old' => $o, 'new' => $n];
        }

        foreach ($after['lines'] as $key => $ln) {
            if (!isset($before['lines'][$key])) {
                $out['lines']['added'][] = $ln;
                continue;
            }
            $old = $before['lines'][$key];
            $diffs = [];
            foreach (['qty', 'price', 'discount'] as $c) {
                if (abs((float) $old[$c] - (float) $ln[$c]) > 0.0001) {
                    $diffs[$c] = ['old' => round((float) $old[$c], 4), 'new' => round((float) $ln[$c], 4)];
                }
            }
            if ($diffs) {
                $out['lines']['changed'][] = ['item_id' => $ln['item_id'], 'diffs' => $diffs];
            }
        }
        foreach ($before['lines'] as $key => $ln) {
            if (!isset($after['lines'][$key])) {
                $out['lines']['removed'][] = $ln;
            }
        }

        return $out;
    }

    public static function isEmpty(array $changes): bool
    {
        return empty($changes['fields'])
            && empty($changes['lines']['added'])
            && empty($changes['lines']['removed'])
            && empty($changes['lines']['changed']);
    }

    /** يسجّل تعديل لو فيه فرق بين اللقطة القديمة والحالية */
    public static function logEdit(mysqli $conn, int $invoiceId, ?array $before, int $userId): void
    {
        if ($before === null) {
            return;
        }
        try {
            $after = self::snapshot($conn, $invoiceId);
            if ($after === null) {
                return;
            }
            $changes = self::diff($before, $after);
            if (self::isEmpty($changes)) {
                return;
            }
            $json = json_encode($changes, JSON_UNESCAPED_UNICODE);
            $stmt = $conn->prepare('INSERT INTO invoice_audit_log (invoice_id, action, user_id, changes) VALUES (?, \'edit\', ?, ?)');
            if (!$stmt) {
                return;
            }
            $stmt->bind_param('iis', $invoiceId, $userId, $json);
            $stmt->execute();
            $stmt->close();
        } catch (Throwable $e) {
            error_log('InvoiceAudit::logEdit ' . $e->getMessage());
        }
    }

    /** سجل التعديلات لفاتورة (الأقدم أولاً) */
    public static function history(mysqli $conn, int $invoiceId): array
    {
        $rows = [];
        try {
            $stmt = $conn->prepare('SELECT id, user_id, changes, created_at FROM invoice_audit_log WHERE invoice_id = ? ORDER BY created_at ASC, id ASC');
            if (!$stmt) {
                return [];
            }
            $stmt->bind_param('i', $invoiceId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $r['changes'] = json_decode((string) $r['changes'], true) ?: [];
                $rows[] = $r;
            }
            $stmt->close();
        } catch (Throwable $e) {
            error_log('InvoiceAudit::history ' . $e->getMessage());
        }
        return $rows;
    }

    private static function same(string $field, $a, $b): bool
    {
        $numeric = ['price_list', 'store_id', 'emp_id', 'acc1', 'acc2', 'fat_total', 'fat_disc', 'fat_plus', 'fat_net', 'paid_amount'];
        if (in_array($field, $numeric, true)) {
            return abs((float) $a - (float) $b) < 0.005;
        }
        return trim((string) $a) === trim((string) $b);
    }
}

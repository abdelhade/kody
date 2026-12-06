<?php

/**
 * منطق الشيكات: تسجيل / تحصيل / ارتجاع / إلغاء
 * التحصيل يعمل سند قبض (وارد) أو سند صرف (صادر) ويربطه بالشيك.
 */
class ChequeProcessor
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CLEARED = 'cleared';
    public const STATUS_BOUNCED = 'bounced';
    public const STATUS_CANCELLED = 'cancelled';

    public const DIR_IN = 'in';
    public const DIR_OUT = 'out';

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'معلق',
            self::STATUS_CLEARED => 'محصّل',
            self::STATUS_BOUNCED => 'مرتد',
            self::STATUS_CANCELLED => 'ملغي',
            default => $status,
        };
    }

    public static function directionLabel(string $direction): string
    {
        return $direction === self::DIR_OUT ? 'صادر (صرف)' : 'وارد (قبض)';
    }

    /** @return array<string,mixed>|null */
    public static function find(mysqli $conn, int $id): ?array
    {
        $stmt = $conn->prepare(
            'SELECT c.*,
                    party.aname AS party_name,
                    fund.aname AS fund_name
             FROM cheques c
             LEFT JOIN acc_head party ON party.id = c.party_acc_id
             LEFT JOIN acc_head fund ON fund.id = c.fund_acc_id
             WHERE c.id = ? AND c.isdeleted = 0
             LIMIT 1'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $row;
    }

    /**
     * @param array{
     *   direction:string,cheque_no:string,bank_name?:string,party_acc_id:int,
     *   fund_acc_id?:int,amount:float,issue_date:string,due_date:string,
     *   info?:string,user_id?:int
     * } $data
     */
    public static function create(mysqli $conn, array $data): int
    {
        $direction = ($data['direction'] ?? '') === self::DIR_OUT ? self::DIR_OUT : self::DIR_IN;
        $chequeNo = trim((string) ($data['cheque_no'] ?? ''));
        $bankName = trim((string) ($data['bank_name'] ?? ''));
        $partyId = (int) ($data['party_acc_id'] ?? 0);
        $fundId = (int) ($data['fund_acc_id'] ?? 0);
        $amount = (float) ($data['amount'] ?? 0);
        $issueDate = (string) ($data['issue_date'] ?? date('Y-m-d'));
        $dueDate = (string) ($data['due_date'] ?? $issueDate);
        $info = trim((string) ($data['info'] ?? ''));
        $userId = (int) ($data['user_id'] ?? 0);

        if ($chequeNo === '' || $partyId < 1 || $amount <= 0) {
            throw new InvalidArgumentException('بيانات الشيك غير مكتملة');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $issueDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
            throw new InvalidArgumentException('تاريخ الشيك غير صالح');
        }

        $status = self::STATUS_PENDING;
        $bankSql = $bankName !== '' ? $bankName : null;
        $infoSql = $info !== '' ? $info : null;

        if ($fundId > 0) {
            $stmt = $conn->prepare(
                'INSERT INTO cheques
                 (direction, cheque_no, bank_name, party_acc_id, fund_acc_id, amount,
                  issue_date, due_date, status, info, user_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            if (!$stmt) {
                throw new RuntimeException('فشل تحضير إدخال الشيك: ' . $conn->error);
            }
            $stmt->bind_param(
                'sssiidsissi',
                $direction,
                $chequeNo,
                $bankSql,
                $partyId,
                $fundId,
                $amount,
                $issueDate,
                $dueDate,
                $status,
                $infoSql,
                $userId
            );
        } else {
            $stmt = $conn->prepare(
                'INSERT INTO cheques
                 (direction, cheque_no, bank_name, party_acc_id, fund_acc_id, amount,
                  issue_date, due_date, status, info, user_id)
                 VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)'
            );
            if (!$stmt) {
                throw new RuntimeException('فشل تحضير إدخال الشيك: ' . $conn->error);
            }
            $stmt->bind_param(
                'sssidsissi',
                $direction,
                $chequeNo,
                $bankSql,
                $partyId,
                $amount,
                $issueDate,
                $dueDate,
                $status,
                $infoSql,
                $userId
            );
        }
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('فشل حفظ الشيك: ' . $err);
        }
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id;
    }

    /**
     * تحصيل/صرف الشيك: ينشئ سند قبض أو صرف ويحدّث الحالة.
     */
    public static function clear(mysqli $conn, int $chequeId, int $fundAccId, string $clearDate, int $userId): array
    {
        if (!class_exists('InvoiceProcessor')) {
            require_once __DIR__ . '/InvoiceProcessor.php';
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('SELECT * FROM cheques WHERE id = ? AND isdeleted = 0 LIMIT 1 FOR UPDATE');
            $stmt->bind_param('i', $chequeId);
            $stmt->execute();
            $cheque = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$cheque) {
                throw new RuntimeException('الشيك غير موجود');
            }
            if ($cheque['status'] !== self::STATUS_PENDING) {
                throw new RuntimeException('لا يمكن تحصيل شيك حالته: ' . self::statusLabel((string) $cheque['status']));
            }

            $fundAccId = $fundAccId > 0 ? $fundAccId : (int) ($cheque['fund_acc_id'] ?? 0);
            if ($fundAccId < 1) {
                throw new InvalidArgumentException('اختر خزنة/بنك للتحصيل');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $clearDate)) {
                $clearDate = date('Y-m-d');
            }

            $direction = (string) $cheque['direction'];
            $paidType = $direction === self::DIR_OUT
                ? InvoiceProcessor::ACCOUNTING_TYPES['PAYMENT']
                : InvoiceProcessor::ACCOUNTING_TYPES['RECEIPT'];
            $partyId = (int) $cheque['party_acc_id'];
            $amount = (float) $cheque['amount'];
            $sides = InvoiceProcessor::voucherSides($paidType, $partyId, $fundAccId);

            $info = 'شيك رقم ' . $cheque['cheque_no']
                . ($cheque['bank_name'] ? ' — ' . $cheque['bank_name'] : '')
                . ($cheque['info'] ? ' — ' . $cheque['info'] : '');

            $voucherId = InvoiceProcessor::createPaymentVoucher($conn, [
                'paid_type' => $paidType,
                'amount' => $amount,
                'debit_account' => $sides['debit'],
                'credit_account' => $sides['credit'],
                'invoice_id' => 0,
                'pro_date' => $clearDate,
                'emp_id' => 0,
                'user_id' => $userId,
                'info' => $info,
                'details' => ($direction === self::DIR_OUT ? 'صرف شيك رقم ' : 'تحصيل شيك رقم ') . $cheque['cheque_no'],
            ]);
            if ($voucherId < 1) {
                throw new RuntimeException('فشل إنشاء سند التحصيل');
            }

            $status = self::STATUS_CLEARED;
            $stmt = $conn->prepare(
                'UPDATE cheques
                 SET status = ?, fund_acc_id = ?, ot_head_id = ?, cleared_at = NOW(), cleared_by = ?
                 WHERE id = ?'
            );
            $stmt->bind_param('siiii', $status, $fundAccId, $voucherId, $userId, $chequeId);
            if (!$stmt->execute()) {
                throw new RuntimeException('فشل تحديث حالة الشيك: ' . $stmt->error);
            }
            $stmt->close();

            $conn->commit();
            return [
                'success' => true,
                'message' => ($direction === self::DIR_OUT ? 'تم صرف الشيك وسند الدفع رقم ' : 'تم تحصيل الشيك وسند القبض رقم ') . $voucherId,
                'ot_head_id' => $voucherId,
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    /** ارتجاع شيك معلق (قبل التحصيل) أو محصّل (مع قيد عكسي مبسّط عبر سند معاكس) */
    public static function bounce(mysqli $conn, int $chequeId, int $userId, string $note = ''): array
    {
        if (!class_exists('InvoiceProcessor')) {
            require_once __DIR__ . '/InvoiceProcessor.php';
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('SELECT * FROM cheques WHERE id = ? AND isdeleted = 0 LIMIT 1 FOR UPDATE');
            $stmt->bind_param('i', $chequeId);
            $stmt->execute();
            $cheque = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$cheque) {
                throw new RuntimeException('الشيك غير موجود');
            }
            if (!in_array($cheque['status'], [self::STATUS_PENDING, self::STATUS_CLEARED], true)) {
                throw new RuntimeException('لا يمكن ارتجاع شيك حالته: ' . self::statusLabel((string) $cheque['status']));
            }

            $bounceVoucherId = 0;
            if ($cheque['status'] === self::STATUS_CLEARED && (int) $cheque['ot_head_id'] > 0) {
                // سند عكسي: لو كان قبض نعمل صرف والعكس
                $direction = (string) $cheque['direction'];
                $reverseType = $direction === self::DIR_OUT
                    ? InvoiceProcessor::ACCOUNTING_TYPES['RECEIPT']
                    : InvoiceProcessor::ACCOUNTING_TYPES['PAYMENT'];
                $partyId = (int) $cheque['party_acc_id'];
                $fundId = (int) $cheque['fund_acc_id'];
                if ($fundId < 1) {
                    throw new RuntimeException('حساب التحصيل غير معروف لعمل قيد الارتجاع');
                }
                $sides = InvoiceProcessor::voucherSides($reverseType, $partyId, $fundId);
                $info = 'ارتجاع شيك رقم ' . $cheque['cheque_no'] . ($note !== '' ? ' — ' . $note : '');
                $bounceVoucherId = InvoiceProcessor::createPaymentVoucher($conn, [
                    'paid_type' => $reverseType,
                    'amount' => (float) $cheque['amount'],
                    'debit_account' => $sides['debit'],
                    'credit_account' => $sides['credit'],
                    'invoice_id' => (int) $cheque['ot_head_id'],
                    'pro_date' => date('Y-m-d'),
                    'emp_id' => 0,
                    'user_id' => $userId,
                    'info' => $info,
                    'details' => $info,
                ]);
            }

            $status = self::STATUS_BOUNCED;
            $newInfo = (string) ($cheque['info'] ?? '');
            if ($note !== '') {
                $newInfo = trim($newInfo . ($newInfo !== '' ? ' — ' : '') . 'ارتجاع: ' . $note);
            }
            if ($bounceVoucherId > 0) {
                $stmt = $conn->prepare(
                    'UPDATE cheques
                     SET status = ?, bounce_ot_head_id = ?, bounced_at = NOW(), bounced_by = ?, info = ?
                     WHERE id = ?'
                );
                $stmt->bind_param('siisi', $status, $bounceVoucherId, $userId, $newInfo, $chequeId);
            } else {
                $stmt = $conn->prepare(
                    'UPDATE cheques
                     SET status = ?, bounce_ot_head_id = NULL, bounced_at = NOW(), bounced_by = ?, info = ?
                     WHERE id = ?'
                );
                $stmt->bind_param('sisi', $status, $userId, $newInfo, $chequeId);
            }
            if (!$stmt->execute()) {
                throw new RuntimeException('فشل تحديث حالة الارتجاع: ' . $stmt->error);
            }
            $stmt->close();

            $conn->commit();
            return [
                'success' => true,
                'message' => 'تم تسجيل ارتجاع الشيك',
                'bounce_ot_head_id' => $bounceVoucherId,
            ];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    public static function cancel(mysqli $conn, int $chequeId, int $userId): array
    {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare('SELECT * FROM cheques WHERE id = ? AND isdeleted = 0 LIMIT 1 FOR UPDATE');
            $stmt->bind_param('i', $chequeId);
            $stmt->execute();
            $cheque = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$cheque) {
                throw new RuntimeException('الشيك غير موجود');
            }
            if ($cheque['status'] !== self::STATUS_PENDING) {
                throw new RuntimeException('الإلغاء متاح للشيكات المعلقة فقط');
            }

            $status = self::STATUS_CANCELLED;
            $stmt = $conn->prepare(
                'UPDATE cheques SET status = ?, mdtime = CURRENT_TIMESTAMP WHERE id = ?'
            );
            $stmt->bind_param('si', $status, $chequeId);
            if (!$stmt->execute()) {
                throw new RuntimeException('فشل إلغاء الشيك: ' . $stmt->error);
            }
            $stmt->close();

            $conn->commit();
            return ['success' => true, 'message' => 'تم إلغاء الشيك'];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }
}

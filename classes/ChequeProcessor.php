<?php

require_once __DIR__ . '/InvoiceProcessor.php';

/**
 * معالج عمليات الشيكات على ot_head حسب pro_tybe
 * 24 شيك قبض | 25 شيك دفع | 26 تحصيل قبض | 27 تحصيل دفع | 28 تظهير | 29 تغيير حافظة
 */
class ChequeProcessor
{
    public const STATUS_OPEN = 'open';
    public const STATUS_ENDORSED = 'endorsed';
    public const STATUS_COLLECTED = 'collected';
    public const STATUS_CANCELLED = 'cancelled';

    public const HEAD_TYPES = [24, 25];
    public const EVENT_TYPES = [26, 27, 28, 29];

    public static function typeName(int $proTybe): string
    {
        return match ($proTybe) {
            24 => 'شيك قبض',
            25 => 'شيك دفع',
            26 => 'تحصيل شيك قبض',
            27 => 'تحصيل شيك دفع',
            28 => 'تظهير شيك',
            29 => 'تغيير حافظة شيك',
            default => 'عملية شيك',
        };
    }

    public static function statusLabel(?string $status): string
    {
        return match ((string) $status) {
            self::STATUS_OPEN => 'مفتوح',
            self::STATUS_ENDORSED => 'مُظهَّر',
            self::STATUS_COLLECTED => 'محصّل',
            self::STATUS_CANCELLED => 'ملغى',
            default => $status ?: '—',
        };
    }

    public static function isHeadType(int $proTybe): bool
    {
        return in_array($proTybe, self::HEAD_TYPES, true);
    }

    public static function defaultNotesAccounts(mysqli $conn): array
    {
        $recv = 0;
        $pay = 0;
        $res = $conn->query('SELECT cheque_notes_recv_acc, cheque_notes_pay_acc FROM settings WHERE id = 1 LIMIT 1');
        if ($res && ($row = $res->fetch_assoc())) {
            $recv = (int) ($row['cheque_notes_recv_acc'] ?? 0);
            $pay = (int) ($row['cheque_notes_pay_acc'] ?? 0);
        }
        return ['recv' => $recv, 'pay' => $pay];
    }

    public static function assertPartyAllowsCheque(mysqli $conn, int $partyId): void
    {
        if ($partyId <= 0) {
            throw new InvalidArgumentException('الطرف غير محدد');
        }
        $stmt = $conn->prepare('SELECT cash_only, aname FROM acc_head WHERE id = ? AND IFNULL(isdeleted,0)=0 LIMIT 1');
        $stmt->bind_param('i', $partyId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            throw new InvalidArgumentException('حساب الطرف غير موجود');
        }
        if ((int) ($row['cash_only'] ?? 0) === 1) {
            throw new InvalidArgumentException('الحساب «' . $row['aname'] . '» نقدي فقط ولا يقبل شيكات');
        }
    }

    public static function getHead(mysqli $conn, int $id): ?array
    {
        $stmt = $conn->prepare(
            'SELECT * FROM ot_head WHERE id = ? AND IFNULL(isdeleted,0)=0 LIMIT 1'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row || !self::isHeadType((int) $row['pro_tybe'])) {
            return null;
        }
        return $row;
    }

    public static function listEvents(mysqli $conn, int $headId): array
    {
        $types = implode(',', self::EVENT_TYPES);
        $stmt = $conn->prepare(
            "SELECT h.*, a1.aname AS acc1_name, a2.aname AS acc2_name
             FROM ot_head h
             LEFT JOIN acc_head a1 ON a1.id = h.acc1
             LEFT JOIN acc_head a2 ON a2.id = h.acc2
             WHERE h.op2 = ? AND h.id <> ? AND IFNULL(h.isdeleted,0)=0
               AND h.pro_tybe IN ($types)
             ORDER BY h.id ASC"
        );
        $stmt->bind_param('ii', $headId, $headId);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
        return $rows;
    }

    /**
     * إنشاء رأس شيك قبض (24) أو دفع (25)
     *
     * @param array $data keys: direction receive|pay, party_id, portfolio_id, bank_acc_id (pay),
     *   amount, cheque_no, cheque_bank_name, issue_date, due_date, info, ref_ot_id, user_id
     */
    public static function createHead(mysqli $conn, array $data): int
    {
        $direction = (string) ($data['direction'] ?? 'receive');
        $proTybe = $direction === 'pay'
            ? (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_PAY']
            : (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE'];

        $partyId = (int) ($data['party_id'] ?? 0);
        $portfolioId = (int) ($data['portfolio_id'] ?? 0);
        $bankAccId = (int) ($data['bank_acc_id'] ?? 0);
        $amount = (float) ($data['amount'] ?? 0);
        $chequeNo = trim((string) ($data['cheque_no'] ?? ''));
        $chequeBank = trim((string) ($data['cheque_bank_name'] ?? ''));
        $issueDate = trim((string) ($data['issue_date'] ?? date('Y-m-d')));
        $dueDate = trim((string) ($data['due_date'] ?? $issueDate));
        $info = trim((string) ($data['info'] ?? ''));
        $refOtId = (int) ($data['ref_ot_id'] ?? 0);
        $userId = (int) ($data['user_id'] ?? 1);

        if ($amount <= 0) {
            throw new InvalidArgumentException('مبلغ الشيك يجب أن يكون أكبر من صفر');
        }
        if ($chequeNo === '') {
            throw new InvalidArgumentException('رقم الشيك مطلوب');
        }
        if ($issueDate === '' || $dueDate === '') {
            throw new InvalidArgumentException('تاريخ التحرير والاستحقاق مطلوبان');
        }

        self::assertPartyAllowsCheque($conn, $partyId);

        $defaults = self::defaultNotesAccounts($conn);
        if ($proTybe === (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE']) {
            if ($portfolioId <= 0) {
                $portfolioId = $defaults['recv'];
            }
            if ($portfolioId <= 0) {
                throw new InvalidArgumentException('حدد حافظة / حساب أوراق القبض');
            }
            // مدين الحافظة — دائن العميل
            $debitAcc = $portfolioId;
            $creditAcc = $partyId;
            $accFund = $portfolioId;
            $descPrefix = 'شيك قبض رقم ';
        } else {
            $notesPay = $portfolioId > 0 ? $portfolioId : $defaults['pay'];
            if ($notesPay <= 0) {
                throw new InvalidArgumentException('حدد حساب أوراق الدفع');
            }
            if ($bankAccId <= 0) {
                throw new InvalidArgumentException('حدد البنك الدافع');
            }
            // مدين المورد — دائن أوراق دفع
            $debitAcc = $partyId;
            $creditAcc = $notesPay;
            $accFund = $bankAccId;
            $portfolioId = $notesPay;
            $descPrefix = 'شيك دفع رقم ';
        }

        $conn->begin_transaction();
        try {
            $proId = self::nextProId($conn, $proTybe);
            $status = self::STATUS_OPEN;
            $branchId = 1;
            $isFinance = 1;
            $isJournal = 1;
            $proNum = (string) $proId;
            $op2 = $refOtId > 0 ? $refOtId : 0;

            $stmt = $conn->prepare(
                'INSERT INTO ot_head (
                    pro_id, branch_id, pro_tybe, is_finance, is_journal, journal_tybe,
                    info, pro_date, accural_date, pro_num, pro_serial,
                    acc1, acc2, acc_fund, pro_value, op2, user,
                    cheque_status, cheque_bank_name, payment_notes
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $paymentNotes = $chequeBank;
            $stmt->bind_param(
                'iiiiiisssssiiidiisss',
                $proId,
                $branchId,
                $proTybe,
                $isFinance,
                $isJournal,
                $proTybe,
                $info,
                $issueDate,
                $dueDate,
                $proNum,
                $chequeNo,
                $debitAcc,
                $creditAcc,
                $accFund,
                $amount,
                $op2,
                $userId,
                $status,
                $chequeBank,
                $paymentNotes
            );
            if (!$stmt->execute()) {
                throw new RuntimeException('فشل حفظ رأس الشيك: ' . $stmt->error);
            }
            $headId = (int) $conn->insert_id;
            $stmt->close();

            $journalDesc = $descPrefix . $chequeNo . ($info !== '' ? ' - ' . $info : '');
            self::postJournal($conn, $headId, $proTybe, $amount, $issueDate, $journalDesc, $debitAcc, $creditAcc, $userId);

            $conn->query("INSERT INTO `process` (`type`) VALUES ('add cheque')");
            $conn->commit();
            return $headId;
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    /**
     * حدث تابع: collect_receive | collect_pay | endorse | move_portfolio
     */
    public static function createEvent(mysqli $conn, array $data): int
    {
        $headId = (int) ($data['head_id'] ?? 0);
        $event = (string) ($data['event'] ?? '');
        $userId = (int) ($data['user_id'] ?? 1);
        $eventDate = trim((string) ($data['event_date'] ?? date('Y-m-d')));
        $info = trim((string) ($data['info'] ?? ''));
        $bankAccId = (int) ($data['bank_acc_id'] ?? 0);
        $newPartyId = (int) ($data['new_party_id'] ?? 0);
        $newPortfolioId = (int) ($data['new_portfolio_id'] ?? 0);

        $head = self::getHead($conn, $headId);
        if (!$head) {
            throw new InvalidArgumentException('الشيك غير موجود');
        }

        $status = (string) ($head['cheque_status'] ?? '');
        if ($status === self::STATUS_COLLECTED || $status === self::STATUS_CANCELLED) {
            throw new RuntimeException('لا يمكن تنفيذ العملية على شيك محصّل أو ملغى');
        }

        $headTybe = (int) $head['pro_tybe'];
        $amount = (float) $head['pro_value'];
        $chequeNo = (string) ($head['pro_serial'] ?? '');
        $currentPortfolio = (int) ($head['acc1'] ?? 0);
        if ($headTybe === (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE']) {
            $currentPortfolio = (int) ($head['acc_fund'] ?: $head['acc1']);
        } else {
            // شيك دفع: أوراق الدفع في acc2
            $currentPortfolio = (int) ($head['acc2'] ?? 0);
        }

        $proTybe = 0;
        $debitAcc = 0;
        $creditAcc = 0;
        $newStatus = $status;
        $updateFund = null;
        $updateAcc1 = null;
        $updateAcc2 = null;
        $desc = '';

        switch ($event) {
            case 'collect_receive':
                if ($headTybe !== (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE']) {
                    throw new InvalidArgumentException('تحصيل شيك القبض لرؤوس القبض فقط');
                }
                if ($status === self::STATUS_ENDORSED) {
                    throw new RuntimeException('الشيك مُظهَّر ولا يُحصَّل من هنا');
                }
                if ($bankAccId <= 0) {
                    throw new InvalidArgumentException('حدد حساب البنك للتحصيل');
                }
                $proTybe = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_COLLECT_RECEIVE'];
                $debitAcc = $bankAccId;
                $creditAcc = $currentPortfolio;
                $newStatus = self::STATUS_COLLECTED;
                $desc = 'تحصيل شيك قبض رقم ' . $chequeNo;
                break;

            case 'collect_pay':
                if ($headTybe !== (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_PAY']) {
                    throw new InvalidArgumentException('تحصيل شيك الدفع لرؤوس الدفع فقط');
                }
                $bankAccId = $bankAccId > 0 ? $bankAccId : (int) $head['acc_fund'];
                if ($bankAccId <= 0) {
                    throw new InvalidArgumentException('حدد حساب البنك للصرف');
                }
                $proTybe = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_COLLECT_PAY'];
                $debitAcc = $currentPortfolio; // أوراق دفع
                $creditAcc = $bankAccId;
                $newStatus = self::STATUS_COLLECTED;
                $desc = 'تحصيل شيك دفع رقم ' . $chequeNo;
                break;

            case 'endorse':
                if ($headTybe !== (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE']) {
                    throw new InvalidArgumentException('التظهير لشيكات القبض فقط');
                }
                if ($newPartyId <= 0) {
                    throw new InvalidArgumentException('حدد الطرف المُظهَّر إليه');
                }
                self::assertPartyAllowsCheque($conn, $newPartyId);
                $proTybe = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_ENDORSE'];
                $debitAcc = $newPartyId;
                $creditAcc = $currentPortfolio;
                $newStatus = self::STATUS_ENDORSED;
                $desc = 'تظهير شيك رقم ' . $chequeNo;
                break;

            case 'move_portfolio':
                if ($newPortfolioId <= 0) {
                    throw new InvalidArgumentException('حدد الحافظة الجديدة');
                }
                if ($newPortfolioId === $currentPortfolio) {
                    throw new InvalidArgumentException('الحافظة الجديدة مطابقة للحالية');
                }
                if ($status === self::STATUS_ENDORSED) {
                    throw new RuntimeException('لا يمكن تغيير حافظة شيك مُظهَّر');
                }
                $proTybe = (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_PORTFOLIO_MOVE'];
                $debitAcc = $newPortfolioId;
                $creditAcc = $currentPortfolio;
                $newStatus = self::STATUS_OPEN;
                $updateFund = $newPortfolioId;
                if ($headTybe === (int) InvoiceProcessor::ACCOUNTING_TYPES['CHEQUE_RECEIVE']) {
                    $updateAcc1 = $newPortfolioId;
                } else {
                    $updateAcc2 = $newPortfolioId;
                }
                $desc = 'تغيير حافظة شيك رقم ' . $chequeNo;
                break;

            default:
                throw new InvalidArgumentException('نوع العملية غير معروف');
        }

        if ($info !== '') {
            $desc .= ' - ' . $info;
        }

        $conn->begin_transaction();
        try {
            $proId = self::nextProId($conn, $proTybe);
            $branchId = 1;
            $isFinance = 1;
            $isJournal = 1;
            $proNum = (string) $proId;
            $serial = $chequeNo;
            $emptyStatus = '';
            $bankName = (string) ($head['cheque_bank_name'] ?? '');

            $stmt = $conn->prepare(
                'INSERT INTO ot_head (
                    pro_id, branch_id, pro_tybe, is_finance, is_journal, journal_tybe,
                    info, pro_date, accural_date, pro_num, pro_serial,
                    acc1, acc2, acc_fund, pro_value, op2, user,
                    cheque_status, cheque_bank_name
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $accFundEvent = $bankAccId > 0 ? $bankAccId : ($newPortfolioId > 0 ? $newPortfolioId : $currentPortfolio);
            $stmt->bind_param(
                'iiiiiisssssiiidiiss',
                $proId,
                $branchId,
                $proTybe,
                $isFinance,
                $isJournal,
                $proTybe,
                $info,
                $eventDate,
                $eventDate,
                $proNum,
                $serial,
                $debitAcc,
                $creditAcc,
                $accFundEvent,
                $amount,
                $headId,
                $userId,
                $emptyStatus,
                $bankName
            );
            if (!$stmt->execute()) {
                throw new RuntimeException('فشل حفظ العملية: ' . $stmt->error);
            }
            $eventId = (int) $conn->insert_id;
            $stmt->close();

            self::postJournal($conn, $eventId, $proTybe, $amount, $eventDate, $desc, $debitAcc, $creditAcc, $userId);

            // تحديث الرأس
            if ($updateFund !== null || $updateAcc1 !== null || $updateAcc2 !== null || $newStatus !== $status) {
                $sql = 'UPDATE ot_head SET cheque_status = ?';
                $types = 's';
                $params = [$newStatus];
                if ($updateFund !== null) {
                    $sql .= ', acc_fund = ?';
                    $types .= 'i';
                    $params[] = $updateFund;
                }
                if ($updateAcc1 !== null) {
                    $sql .= ', acc1 = ?';
                    $types .= 'i';
                    $params[] = $updateAcc1;
                }
                if ($updateAcc2 !== null) {
                    $sql .= ', acc2 = ?';
                    $types .= 'i';
                    $params[] = $updateAcc2;
                }
                $sql .= ' WHERE id = ?';
                $types .= 'i';
                $params[] = $headId;
                $u = $conn->prepare($sql);
                $u->bind_param($types, ...$params);
                $u->execute();
                $u->close();
            } else {
                $u = $conn->prepare('UPDATE ot_head SET cheque_status = ? WHERE id = ?');
                $u->bind_param('si', $newStatus, $headId);
                $u->execute();
                $u->close();
            }

            $conn->query("INSERT INTO `process` (`type`) VALUES ('cheque event')");
            $conn->commit();
            return $eventId;
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    }

    public static function cancelHead(mysqli $conn, int $headId): void
    {
        $head = self::getHead($conn, $headId);
        if (!$head) {
            throw new InvalidArgumentException('الشيك غير موجود');
        }
        $status = (string) ($head['cheque_status'] ?? '');
        if ($status === self::STATUS_COLLECTED) {
            throw new RuntimeException('لا يمكن إلغاء شيك محصّل');
        }
        $events = self::listEvents($conn, $headId);
        if (!empty($events)) {
            throw new RuntimeException('يوجد عمليات تابعة على الشيك؛ ألغِها أو راجعها أولاً');
        }

        require_once __DIR__ . '/InvoiceProcessor.php';
        InvoiceProcessor::hardDelete($conn, $headId, true);
    }

    private static function nextProId(mysqli $conn, int $proTybe): int
    {
        $stmtLock = $conn->prepare('SELECT id FROM ot_head WHERE pro_tybe = ? ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $stmtLock->bind_param('i', $proTybe);
        $stmtLock->execute();
        $stmtLock->get_result()->fetch_assoc();
        $stmtLock->close();

        $stmt = $conn->prepare(
            'SELECT COALESCE(MAX(CAST(pro_id AS UNSIGNED)), 0) + 1 AS next_id FROM ot_head WHERE pro_tybe = ?'
        );
        $stmt->bind_param('i', $proTybe);
        $stmt->execute();
        $next = (int) ($stmt->get_result()->fetch_assoc()['next_id'] ?? 1);
        $stmt->close();
        return $next;
    }

    private static function postJournal(
        mysqli $conn,
        int $opId,
        int $proTybe,
        float $amount,
        string $jdate,
        string $details,
        int $debitAcc,
        int $creditAcc,
        int $userId
    ): void {
        $row = $conn->query('SELECT COALESCE(MAX(journal_id), 0) AS max_id FROM journal_heads')->fetch_assoc();
        $journalId = ((int) ($row['max_id'] ?? 0)) + 1;

        $stmtJh = $conn->prepare(
            'INSERT INTO journal_heads (journal_id, op_id, total, jdate, details, pro_tybe, op2, user)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmtJh->bind_param('iidssiii', $journalId, $opId, $amount, $jdate, $details, $proTybe, $opId, $userId);
        if (!$stmtJh->execute()) {
            throw new RuntimeException('فشل رأس القيد: ' . $stmtJh->error);
        }
        $jhId = (int) $conn->insert_id;
        $stmtJh->close();

        $stmtJe = $conn->prepare(
            'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, op2)
             VALUES (?, ?, ?, 0, 0, ?)'
        );
        $stmtJe->bind_param('iidi', $jhId, $debitAcc, $amount, $opId);
        if (!$stmtJe->execute()) {
            throw new RuntimeException('فشل طرف مدين: ' . $stmtJe->error);
        }
        $stmtJe->close();

        $stmtJe = $conn->prepare(
            'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, op2)
             VALUES (?, ?, 0, ?, 1, ?)'
        );
        $stmtJe->bind_param('iidi', $jhId, $creditAcc, $amount, $opId);
        if (!$stmtJe->execute()) {
            throw new RuntimeException('فشل طرف دائن: ' . $stmtJe->error);
        }
        $stmtJe->close();

        self::recalcBalance($conn, $debitAcc);
        self::recalcBalance($conn, $creditAcc);
    }

    private static function recalcBalance(mysqli $conn, int $accId): void
    {
        if ($accId <= 0) {
            return;
        }
        $stmt = $conn->prepare(
            'UPDATE acc_head SET balance = (
                SELECT COALESCE(SUM(debit) - SUM(credit), 0) FROM journal_entries
                WHERE account_id = ? AND isdeleted = 0
             ) WHERE id = ?'
        );
        $stmt->bind_param('ii', $accId, $accId);
        $stmt->execute();
        $stmt->close();
    }
}

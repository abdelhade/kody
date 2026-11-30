<?php
require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../classes/InvoiceProcessor.php';

Can::authorize('journals.edit');

$typeId = InvoiceProcessor::ACCOUNTING_TYPES['MULTI_JOURNAL'];
$headIdValue = $_POST['head_id'] ?? null;
$headId = is_scalar($headIdValue) ? filter_var((string) $headIdValue, FILTER_VALIDATE_INT) : false;
$headId = $headId === false || $headId === null ? 0 : (int) $headId;
$redirectEdit = static function (string $error) use ($headId): void {
    header('Location: ../edit_multi_journal.php?id=' . $headId . '&error=' . rawurlencode($error));
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $headId < 1) {
    header('Location: ../multi_journals.php?error=missing');
    exit;
}

$postedTokenValue = $_POST['csrf_token'] ?? '';
$postedToken = is_string($postedTokenValue) ? $postedTokenValue : '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
    $redirectEdit('csrf');
}

$jdateValue = $_POST['jdate'] ?? '';
$jdate = is_string($jdateValue) ? $jdateValue : '';
$dateParts = explode('-', $jdate);
$dateIsValid = count($dateParts) === 3
    && preg_match('/^\d{4}-\d{2}-\d{2}$/', $jdate)
    && checkdate((int) $dateParts[1], (int) $dateParts[2], (int) $dateParts[0]);
$detailsValue = $_POST['details'] ?? '';
$details = is_string($detailsValue) ? mb_substr(trim($detailsValue), 0, 250) : '';
$lineIds = isset($_POST['line_id']) && is_array($_POST['line_id']) ? array_values($_POST['line_id']) : [];
$accountIds = isset($_POST['account_id']) && is_array($_POST['account_id']) ? array_values($_POST['account_id']) : [];
$debits = isset($_POST['debit']) && is_array($_POST['debit']) ? array_values($_POST['debit']) : [];
$credits = isset($_POST['credit']) && is_array($_POST['credit']) ? array_values($_POST['credit']) : [];
$infos = isset($_POST['info']) && is_array($_POST['info']) ? array_values($_POST['info']) : [];
$count = count($accountIds);

if (!$dateIsValid || $details === '' || $count < 2 || count($lineIds) !== $count || count($debits) !== $count || count($credits) !== $count) {
    $redirectEdit('invalid');
}

$postedLines = [];
$debitCents = 0;
$creditCents = 0;
for ($i = 0; $i < $count; $i++) {
    if (!is_scalar($lineIds[$i]) || !is_scalar($accountIds[$i]) || !is_scalar($debits[$i]) || !is_scalar($credits[$i])) {
        $redirectEdit('invalid');
    }

    $lineId = filter_var((string) $lineIds[$i], FILTER_VALIDATE_INT);
    $accountId = filter_var((string) $accountIds[$i], FILTER_VALIDATE_INT);
    $debitValue = trim((string) $debits[$i]);
    $creditValue = trim((string) $credits[$i]);
    if ($lineId === false || $accountId === false || $lineId < 0 || $accountId < 1 || !is_numeric($debitValue) || !is_numeric($creditValue)) {
        $redirectEdit('invalid');
    }

    $debit = (float) $debitValue;
    $credit = (float) $creditValue;
    if (!is_finite($debit) || !is_finite($credit) || $debit < 0 || $credit < 0) {
        $redirectEdit('invalid');
    }
    $debit = round($debit, 2);
    $credit = round($credit, 2);
    if ($debit < 0 || $credit < 0 || $debit > 0 && $credit > 0 || $debit <= 0 && $credit <= 0) {
        $redirectEdit('invalid');
    }
    if (isset($infos[$i]) && !is_scalar($infos[$i])) {
        $redirectEdit('invalid');
    }

    $debitCents += (int) round($debit * 100);
    $creditCents += (int) round($credit * 100);
    $postedLines[] = [
        'id' => $lineId,
        'account_id' => $accountId,
        'debit' => $debit,
        'credit' => $credit,
        'tybe' => $debit > 0 ? 0 : 1,
        'info' => mb_substr(trim((string) ($infos[$i] ?? '')), 0, 150),
    ];
}
if ($debitCents <= 0 || $debitCents !== $creditCents) {
    $redirectEdit('invalid');
}
$total = $debitCents / 100;

$conn->begin_transaction();
try {
    $headStmt = $conn->prepare(
        'SELECT id, op_id, op2
         FROM journal_heads
         WHERE id = ? AND pro_tybe = ? AND isdeleted = 0
         FOR UPDATE'
    );
    $headStmt->bind_param('ii', $headId, $typeId);
    $headStmt->execute();
    $head = $headStmt->get_result()->fetch_assoc();
    $headStmt->close();
    if (!$head) {
        $conn->rollback();
        $redirectEdit('missing');
    }

    $validAccounts = [];
    $accountResult = $conn->query('SELECT id FROM acc_head WHERE isdeleted = 0 AND is_basic = 0');
    while ($account = $accountResult->fetch_assoc()) {
        $validAccounts[(int) $account['id']] = true;
    }

    $existingLines = [];
    $existingAccounts = [];
    $existingStmt = $conn->prepare(
        'SELECT id, account_id FROM journal_entries WHERE journal_id = ? AND isdeleted = 0'
    );
    $existingStmt->bind_param('i', $headId);
    $existingStmt->execute();
    $existingResult = $existingStmt->get_result();
    while ($line = $existingResult->fetch_assoc()) {
        $existingLines[(int) $line['id']] = true;
        $existingAccounts[(int) $line['account_id']] = (int) $line['account_id'];
    }
    $existingStmt->close();

    $keptLines = [];
    $touchedAccounts = $existingAccounts;
    foreach ($postedLines as $line) {
        if (!isset($validAccounts[$line['account_id']])) {
            throw new InvalidArgumentException('invalid');
        }
        if ($line['id'] > 0 && (!isset($existingLines[$line['id']]) || isset($keptLines[$line['id']]))) {
            throw new InvalidArgumentException('invalid');
        }
        $touchedAccounts[$line['account_id']] = $line['account_id'];
        if ($line['id'] > 0) {
            $lineId = $line['id'];
            $accountId = $line['account_id'];
            $debit = $line['debit'];
            $credit = $line['credit'];
            $tybe = $line['tybe'];
            $info = $line['info'];
            $updateStmt = $conn->prepare(
                'UPDATE journal_entries
                 SET account_id = ?, debit = ?, credit = ?, tybe = ?, info = ?
                 WHERE id = ? AND journal_id = ? AND isdeleted = 0'
            );
            $updateStmt->bind_param('iddisii', $accountId, $debit, $credit, $tybe, $info, $lineId, $headId);
            $updateStmt->execute();
            $updateStmt->close();
            $keptLines[$lineId] = true;
        } else {
            $accountId = $line['account_id'];
            $debit = $line['debit'];
            $credit = $line['credit'];
            $tybe = $line['tybe'];
            $info = $line['info'];
            $opId = (int) ($head['op_id'] ?? 0);
            $op2 = (int) ($head['op2'] ?? 0);
            $insertStmt = $conn->prepare(
                'INSERT INTO journal_entries (journal_id, account_id, debit, credit, tybe, info, op_id, op2)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insertStmt->bind_param('iiddisii', $headId, $accountId, $debit, $credit, $tybe, $info, $opId, $op2);
            $insertStmt->execute();
            $insertStmt->close();
        }
    }

    $deleteStmt = $conn->prepare(
        'UPDATE journal_entries SET isdeleted = 1, debit = 0, credit = 0
         WHERE id = ? AND journal_id = ? AND isdeleted = 0'
    );
    foreach (array_keys($existingLines) as $oldLineId) {
        if (!isset($keptLines[$oldLineId])) {
            $deleteStmt->bind_param('ii', $oldLineId, $headId);
            $deleteStmt->execute();
        }
    }
    $deleteStmt->close();

    $firstDebitAccount = 0;
    $firstCreditAccount = 0;
    foreach ($postedLines as $line) {
        if ($line['debit'] > 0 && $firstDebitAccount === 0) {
            $firstDebitAccount = $line['account_id'];
        }
        if ($line['credit'] > 0 && $firstCreditAccount === 0) {
            $firstCreditAccount = $line['account_id'];
        }
    }

    $updateHead = $conn->prepare(
        'UPDATE journal_heads
         SET total = ?, jdate = ?, details = ?
         WHERE id = ? AND pro_tybe = ? AND isdeleted = 0'
    );
    $updateHead->bind_param('dssii', $total, $jdate, $details, $headId, $typeId);
    $updateHead->execute();
    $updateHead->close();

    $opId = (int) ($head['op_id'] ?? 0);
    if ($opId > 0) {
        $updateOperation = $conn->prepare(
            'UPDATE ot_head
             SET info = ?, pro_date = ?, acc1 = ?, acc2 = ?, pro_value = ?
             WHERE id = ? AND pro_tybe = ? AND isdeleted = 0'
        );
        $updateOperation->bind_param(
            'ssiidii',
            $details,
            $jdate,
            $firstDebitAccount,
            $firstCreditAccount,
            $total,
            $opId,
            $typeId
        );
        $updateOperation->execute();
        $updateOperation->close();
    }

    $balanceStmt = $conn->prepare(
        'UPDATE acc_head SET balance = (
            SELECT COALESCE(SUM(debit) - SUM(credit), 0)
            FROM journal_entries
            WHERE account_id = ? AND isdeleted = 0
         ) WHERE id = ?'
    );
    foreach ($touchedAccounts as $accountId) {
        $balanceStmt->bind_param('ii', $accountId, $accountId);
        $balanceStmt->execute();
    }
    $balanceStmt->close();

    $conn->commit();
} catch (InvalidArgumentException $e) {
    $conn->rollback();
    $redirectEdit('invalid');
} catch (Throwable $e) {
    $conn->rollback();
    throw $e;
}

header('Location: ../multi_journals.php?saved=1');
exit;

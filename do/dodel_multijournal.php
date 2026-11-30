<?php
require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../classes/InvoiceProcessor.php';

Can::authorize('journals.delete');

$typeId = InvoiceProcessor::ACCOUNTING_TYPES['MULTI_JOURNAL'];
$headIdValue = $_POST['head_id'] ?? null;
$headId = is_scalar($headIdValue) ? filter_var((string) $headIdValue, FILTER_VALIDATE_INT) : false;
$headId = $headId === false || $headId === null ? 0 : (int) $headId;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $headId < 1) {
    header('Location: ../multi_journals.php?error=missing');
    exit;
}

$postedTokenValue = $_POST['csrf_token'] ?? '';
$postedToken = is_string($postedTokenValue) ? $postedTokenValue : '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $postedToken)) {
    header('Location: ../multi_journals.php?error=csrf');
    exit;
}

$conn->begin_transaction();
try {
    $headStmt = $conn->prepare(
        'SELECT id, op_id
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
        header('Location: ../multi_journals.php?error=missing');
        exit;
    }

    $accountStmt = $conn->prepare(
        'SELECT DISTINCT account_id FROM journal_entries WHERE journal_id = ? AND isdeleted = 0'
    );
    $accountStmt->bind_param('i', $headId);
    $accountStmt->execute();
    $accountResult = $accountStmt->get_result();
    $accountIds = [];
    while ($row = $accountResult->fetch_assoc()) {
        $accountId = (int) $row['account_id'];
        if ($accountId > 0) {
            $accountIds[$accountId] = $accountId;
        }
    }
    $accountStmt->close();

    $deleteLines = $conn->prepare(
        'UPDATE journal_entries SET isdeleted = 1 WHERE journal_id = ? AND isdeleted = 0'
    );
    $deleteLines->bind_param('i', $headId);
    $deleteLines->execute();
    $deleteLines->close();

    $deleteHead = $conn->prepare(
        'UPDATE journal_heads SET isdeleted = 1 WHERE id = ? AND pro_tybe = ? AND isdeleted = 0'
    );
    $deleteHead->bind_param('ii', $headId, $typeId);
    $deleteHead->execute();
    $deleteHead->close();

    $opId = (int) ($head['op_id'] ?? 0);
    if ($opId > 0) {
        $deleteOperation = $conn->prepare(
            'UPDATE ot_head SET isdeleted = 1 WHERE id = ? AND pro_tybe = ? AND isdeleted = 0'
        );
        $deleteOperation->bind_param('ii', $opId, $typeId);
        $deleteOperation->execute();
        $deleteOperation->close();
    }

    $balanceStmt = $conn->prepare(
        'UPDATE acc_head SET balance = (
            SELECT COALESCE(SUM(debit) - SUM(credit), 0)
            FROM journal_entries
            WHERE account_id = ? AND isdeleted = 0
         ) WHERE id = ?'
    );
    foreach ($accountIds as $accountId) {
        $balanceStmt->bind_param('ii', $accountId, $accountId);
        $balanceStmt->execute();
    }
    $balanceStmt->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    throw $e;
}

header('Location: ../multi_journals.php?deleted=1');
exit;

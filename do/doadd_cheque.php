<?php
require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../classes/ChequeProcessor.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$direction = isset($_POST['direction']) ? trim((string) $_POST['direction']) : 'receive';
if ($direction !== 'pay') {
    $direction = 'receive';
}

Can::authorize('cheques.add');

$userId = isset($_SESSION['userid']) ? (int) $_SESSION['userid'] : 1;
$redirectT = $direction === 'pay' ? 'pay' : 'receive';

try {
    $headId = ChequeProcessor::createHead($conn, [
        'direction' => $direction,
        'party_id' => (int) ($_POST['party_id'] ?? 0),
        'portfolio_id' => (int) ($_POST['portfolio_id'] ?? 0),
        'bank_acc_id' => (int) ($_POST['bank_acc_id'] ?? 0),
        'amount' => (float) ($_POST['amount'] ?? 0),
        'cheque_no' => trim((string) ($_POST['cheque_no'] ?? '')),
        'cheque_bank_name' => trim((string) ($_POST['cheque_bank_name'] ?? '')),
        'issue_date' => trim((string) ($_POST['issue_date'] ?? date('Y-m-d'))),
        'due_date' => trim((string) ($_POST['due_date'] ?? date('Y-m-d'))),
        'info' => trim((string) ($_POST['info'] ?? '')),
        'ref_ot_id' => (int) ($_POST['ref_ot_id'] ?? 0),
        'user_id' => $userId,
    ]);
    header('Location: ../cheque_view.php?id=' . $headId . '&msg=saved');
    exit;
} catch (Throwable $e) {
    $msg = urlencode($e->getMessage());
    header('Location: ../add_cheque.php?t=' . $redirectT . '&error=' . $msg);
    exit;
}

<?php
include('../includes/connect.php');
require_once __DIR__ . '/../classes/ChequeProcessor.php';

Can::authorize('cheques.add');

$userId = (int) ($_SESSION['userid'] ?? 0);
$direction = isset($_POST['direction']) && $_POST['direction'] === 'out' ? 'out' : 'in';

try {
    $id = ChequeProcessor::create($conn, [
        'direction' => $direction,
        'cheque_no' => trim((string) ($_POST['cheque_no'] ?? '')),
        'bank_name' => trim((string) ($_POST['bank_name'] ?? '')),
        'party_acc_id' => (int) ($_POST['party_acc_id'] ?? 0),
        'fund_acc_id' => (int) ($_POST['fund_acc_id'] ?? 0),
        'amount' => (float) ($_POST['amount'] ?? 0),
        'issue_date' => trim((string) ($_POST['issue_date'] ?? '')),
        'due_date' => trim((string) ($_POST['due_date'] ?? '')),
        'info' => trim((string) ($_POST['info'] ?? '')),
        'user_id' => $userId,
    ]);
    header('Location: ../cheques.php?status=pending&msg=' . urlencode('تم تسجيل الشيك رقم ' . $id));
    exit;
} catch (Throwable $e) {
    header('Location: ../add_cheque.php?direction=' . urlencode($direction) . '&error=' . urlencode($e->getMessage()));
    exit;
}

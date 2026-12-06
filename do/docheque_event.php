<?php
require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../classes/ChequeProcessor.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$event = isset($_POST['event']) ? trim((string) $_POST['event']) : '';
$headId = isset($_POST['head_id']) ? (int) $_POST['head_id'] : 0;
$userId = isset($_SESSION['userid']) ? (int) $_SESSION['userid'] : 1;

$permMap = [
    'collect_receive' => 'cheques.collect_receive',
    'collect_pay' => 'cheques.collect_pay',
    'endorse' => 'cheques.endorse',
    'move_portfolio' => 'cheques.move_portfolio',
    'cancel' => 'cheques.delete',
];

if (!isset($permMap[$event])) {
    header('Location: ../cheques.php?error=' . urlencode('عملية غير معروفة'));
    exit;
}

Can::authorize($permMap[$event]);

try {
    if ($event === 'cancel') {
        ChequeProcessor::cancelHead($conn, $headId);
        header('Location: ../cheques.php?msg=cancelled');
        exit;
    }

    ChequeProcessor::createEvent($conn, [
        'head_id' => $headId,
        'event' => $event,
        'user_id' => $userId,
        'event_date' => trim((string) ($_POST['event_date'] ?? date('Y-m-d'))),
        'info' => trim((string) ($_POST['info'] ?? '')),
        'bank_acc_id' => (int) ($_POST['bank_acc_id'] ?? 0),
        'new_party_id' => (int) ($_POST['new_party_id'] ?? 0),
        'new_portfolio_id' => (int) ($_POST['new_portfolio_id'] ?? 0),
    ]);
    header('Location: ../cheque_view.php?id=' . $headId . '&msg=event_ok');
    exit;
} catch (Throwable $e) {
    header('Location: ../cheque_view.php?id=' . $headId . '&error=' . urlencode($e->getMessage()));
    exit;
}

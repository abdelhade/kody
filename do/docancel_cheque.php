<?php
include('../includes/connect.php');
require_once __DIR__ . '/../classes/ChequeProcessor.php';

Can::authorize('cheques.delete');

$id = (int) ($_POST['id'] ?? 0);
$userId = (int) ($_SESSION['userid'] ?? 0);

try {
    $result = ChequeProcessor::cancel($conn, $id, $userId);
    header('Location: ../cheques.php?status=cancelled&msg=' . urlencode($result['message'] ?? 'تم الإلغاء'));
    exit;
} catch (Throwable $e) {
    header('Location: ../cheques.php?status=pending&error=' . urlencode($e->getMessage()));
    exit;
}

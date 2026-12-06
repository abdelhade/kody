<?php
include('../includes/connect.php');
require_once __DIR__ . '/../classes/ChequeProcessor.php';

Can::authorize('cheques.clear');

$id = (int) ($_POST['id'] ?? 0);
$fundId = (int) ($_POST['fund_acc_id'] ?? 0);
$clearDate = trim((string) ($_POST['clear_date'] ?? date('Y-m-d')));
$userId = (int) ($_SESSION['userid'] ?? 0);

try {
    $result = ChequeProcessor::clear($conn, $id, $fundId, $clearDate, $userId);
    header('Location: ../cheques.php?status=cleared&msg=' . urlencode($result['message'] ?? 'تم التحصيل'));
    exit;
} catch (Throwable $e) {
    header('Location: ../cheques.php?status=pending&error=' . urlencode($e->getMessage()));
    exit;
}

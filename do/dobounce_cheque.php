<?php
include('../includes/connect.php');
require_once __DIR__ . '/../classes/ChequeProcessor.php';

Can::authorize('cheques.bounce');

$id = (int) ($_POST['id'] ?? 0);
$note = trim((string) ($_POST['note'] ?? ''));
$userId = (int) ($_SESSION['userid'] ?? 0);

try {
    $result = ChequeProcessor::bounce($conn, $id, $userId, $note);
    header('Location: ../cheques.php?status=bounced&msg=' . urlencode($result['message'] ?? 'تم الارتجاع'));
    exit;
} catch (Throwable $e) {
    header('Location: ../cheques.php?error=' . urlencode($e->getMessage()));
    exit;
}

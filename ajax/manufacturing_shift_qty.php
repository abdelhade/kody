<?php
session_start();
include('../includes/connect.php');
require_once('../classes/Manufacturing.php');

Can::authorize('manufacturing.add', 'manufacturing.edit');

header('Content-Type: application/json; charset=utf-8');

if (!Manufacturing::shiftBatchEnabled($conn)) {
    echo json_encode(['enabled' => false, 'qty' => 0], JSON_UNESCAPED_UNICODE);
    exit;
}

$itemId = (int) ($_GET['item_id'] ?? 0);
$shiftId = (int) ($_GET['shift_id'] ?? 0);
$orderId = (int) ($_GET['order_id'] ?? 0);
$qty = Manufacturing::producedQtyInShift($conn, $itemId, $shiftId, $orderId);

echo json_encode(['enabled' => true, 'qty' => $qty], JSON_UNESCAPED_UNICODE);

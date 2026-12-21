<?php
/**
 * آخر سعر بيع لصنف (أو عدة أصناف) لدى عميل محدد.
 * السعر المُرجَع هو سعر الوحدة الأساسية.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../classes/InvoiceProcessor.php';

$clientId = isset($_REQUEST['client_id']) ? (int) $_REQUEST['client_id'] : 0;
$raw = '';
if (isset($_REQUEST['item_ids'])) {
    $raw = (string) $_REQUEST['item_ids'];
} elseif (isset($_REQUEST['item_id'])) {
    $raw = (string) $_REQUEST['item_id'];
}

$ids = [];
foreach (explode(',', $raw) as $part) {
    $id = (int) trim($part);
    if ($id > 0) {
        $ids[$id] = $id;
    }
}
$ids = array_values($ids);
if (count($ids) > 200) {
    $ids = array_slice($ids, 0, 200);
}

if ($clientId <= 0 || !$ids) {
    echo json_encode(['success' => false, 'prices' => new stdClass()], JSON_UNESCAPED_UNICODE);
    exit;
}

$prices = [];
foreach (InvoiceProcessor::lastSaleBasePrices($conn, $clientId, $ids) as $itemId => $base) {
    $prices[(string) $itemId] = $base;
}

echo json_encode(['success' => true, 'prices' => $prices ?: new stdClass()], JSON_UNESCAPED_UNICODE);

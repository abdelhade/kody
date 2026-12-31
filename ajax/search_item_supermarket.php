<?php
session_start();
include('../includes/connect.php');
require_once('../includes/pos_barcode_lookup.php');

header('Content-Type: application/json; charset=utf-8');

if (isset($_POST['barcode'])) {
    $item = kody_pos_lookup_barcode($conn, (string) $_POST['barcode']);
    if ($item !== null) {
        $storeId = isset($_POST['store_id']) ? (int) $_POST['store_id'] : 0;
        if ($storeId > 0) {
            $item['store_qty'] = kody_pos_store_qty($conn, (int) $item['id'], $storeId);
        }
        echo json_encode(['success' => true, 'item' => $item], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Item not found'], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['success' => false, 'message' => 'No barcode provided'], JSON_UNESCAPED_UNICODE);
}

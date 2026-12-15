<?php
session_start();
include('../includes/connect.php');
require_once('../includes/pos_barcode_lookup.php');

header('Content-Type: application/json; charset=utf-8');

if (isset($_POST['barcode'])) {
    $barcode = trim((string) $_POST['barcode']);

    if ($barcode === '') {
        echo json_encode(['success' => false, 'message' => 'Empty barcode'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $item = kody_pos_lookup_barcode($conn, $barcode);
    if ($item !== null) {
        echo json_encode(['success' => true, 'item' => $item], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Item not found'], JSON_UNESCAPED_UNICODE);
} else {
    echo json_encode(['success' => false, 'message' => 'No barcode provided'], JSON_UNESCAPED_UNICODE);
}

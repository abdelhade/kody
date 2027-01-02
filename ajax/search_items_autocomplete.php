<?php
session_start();
include('../includes/connect.php');
require_once('../includes/pos_barcode_lookup.php');

header('Content-Type: application/json; charset=utf-8');

$term = isset($_GET['term']) ? trim((string) $_GET['term']) : '';
$items = [];

if ($term !== '') {
    $storeId = isset($_GET['store_id']) ? (int) $_GET['store_id'] : 0;
    $exact = kody_pos_lookup_barcode($conn, $term);
    if ($exact !== null) {
        if ($storeId > 0) {
            $exact['store_qty'] = kody_pos_store_qty($conn, (int) $exact['id'], $storeId);
        }
        $items[] = [
            'id' => $exact['id'],
            'label' => $exact['name'] . ' (' . ($exact['barcode'] ?: $exact['id']) . ') - ' . $exact['price'] . '  ',
            'value' => $exact['name'],
            'item' => $exact,
        ];
    }

    $words = preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $nameSql = "SELECT id, iname AS name, barcode, price1, price2, price3, market_price, cost_price, last_price,
                price1 AS price, 1 AS u_val, '' AS unit_name
         FROM myitems
         WHERE isdeleted = 0";
    $types = '';
    $params = [];
    foreach ($words as $word) {
        $nameSql .= ' AND iname LIKE ?';
        $types .= 's';
        $params[] = '%' . $word . '%';
    }
    $nameSql .= ' LIMIT 15';
    $stmt = $words ? $conn->prepare($nameSql) : false;
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $row = kody_pos_with_unit_label($conn, kody_pos_normalize_lookup_row($row, false));
            if ($storeId > 0) {
                $row['store_qty'] = kody_pos_store_qty($conn, (int) $row['id'], $storeId);
            }
            $exists = false;
            foreach ($items as $it) {
                if ((string) $it['id'] === (string) $row['id']) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $items[] = [
                    'id' => $row['id'],
                    'label' => $row['name'] . ' (' . ($row['barcode'] ?: $row['id']) . ') - ' . $row['price'] . '  ',
                    'value' => $row['name'],
                    'item' => $row,
                ];
            }
        }
        $stmt->close();
    }
}

echo json_encode($items, JSON_UNESCAPED_UNICODE);

<?php
session_start();
include('../includes/connect.php');

header('Content-Type: application/json; charset=utf-8');

// وحدات الصنف (للتبديل بين الوحدات في سطر فاتورة الكاشير)
$itemId = isset($_GET['item_id']) ? (int) $_GET['item_id'] : 0;
if ($itemId < 1) {
    echo json_encode(['success' => false, 'message' => 'الصنف غير محدد'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $conn->prepare(
    "SELECT iu.id, iu.unit_id, COALESCE(u.uname, '') AS unit_name, iu.u_val,
            COALESCE(NULLIF(iu.unit_barcode, ''), m.barcode) AS barcode,
            iu.price1, iu.price2, iu.price3, m.market_price,
            COALESCE(NULLIF(iu.cost_price, 0), m.cost_price * COALESCE(NULLIF(iu.u_val, 0), 1)) AS cost_price
     FROM item_units iu
     INNER JOIN myitems m ON m.id = iu.item_id AND m.isdeleted = 0
     LEFT JOIN myunits u ON u.id = iu.unit_id
     WHERE iu.item_id = ? AND COALESCE(iu.isdeleted, 0) = 0
     ORDER BY iu.u_val, iu.id"
);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'تعذر تحميل الوحدات'], JSON_UNESCAPED_UNICODE);
    exit;
}
$stmt->bind_param('i', $itemId);
$stmt->execute();
$res = $stmt->get_result();

$units = [];
$seen = [];
while ($row = $res->fetch_assoc()) {
    $uVal = (float) $row['u_val'];
    if ($uVal <= 0) {
        $uVal = 1.0;
    }
    $key = (string) round($uVal, 4);
    if (isset($seen[$key])) {
        continue;
    }
    $seen[$key] = true;
    $price3 = (float) $row['price3'];
    if ($price3 <= 0) {
        $price3 = (float) ($row['market_price'] ?? 0);
    }
    $units[] = [
        'unit_id' => (int) $row['unit_id'],
        'name' => $row['unit_name'] !== '' ? $row['unit_name'] : ('وحدة × ' . rtrim(rtrim(number_format($uVal, 4, '.', ''), '0'), '.')),
        'u_val' => $uVal,
        'barcode' => (string) $row['barcode'],
        'price1' => (float) $row['price1'],
        'price2' => (float) $row['price2'],
        'price3' => $price3,
        'cost_price' => (float) ($row['cost_price'] ?? 0),
    ];
}
$stmt->close();

echo json_encode(['success' => true, 'units' => $units], JSON_UNESCAPED_UNICODE);

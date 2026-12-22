<?php
session_start();
include('../includes/connect.php');
require_once __DIR__ . '/../classes/InvoiceProcessor.php';
if (!class_exists('Can')) {
    require_once __DIR__ . '/../classes/Can.php';
}

header('Content-Type: application/json; charset=utf-8');

// آخر فواتير الكاشير فقط (نوع 9) لعرضها في مودال الكاشير
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 25;
$limit = max(1, min($limit, 100));

$typePos = InvoiceProcessor::INVOICE_TYPES['POS'];

$stmt = $conn->prepare(
    "SELECT h.id, h.pro_id, h.pro_tybe, h.pro_date, h.crtime,
            COALESCE(h.fat_net, 0) AS net,
            COALESCE(h.paid_amount, 0) AS paid,
            COALESCE(a.aname, '') AS client_name
     FROM ot_head h
     LEFT JOIN acc_head a ON a.id = h.acc2
     WHERE h.isdeleted = 0 AND h.pro_tybe = ?
     ORDER BY h.id DESC
     LIMIT ?"
);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'تعذر تحميل الفواتير'], JSON_UNESCAPED_UNICODE);
    exit;
}
$stmt->bind_param('ii', $typePos, $limit);
$stmt->execute();
$res = $stmt->get_result();

$invoices = [];
while ($row = $res->fetch_assoc()) {
    $id = (int) $row['id'];
    $net = (float) $row['net'];
    $paid = min((float) $row['paid'], $net);
    $printUrl = 'print/receipt.php?id=' . $id . '&src=invoice';
    $editUrl = 'pos_supermarket.php?edit=' . $id;
    $invoices[] = [
        'id' => $id,
        'number' => $row['pro_id'] !== null ? (string) $row['pro_id'] : (string) $id,
        'date' => (string) $row['pro_date'],
        'time' => $row['crtime'] ? date('H:i', strtotime($row['crtime'])) : '',
        'client' => (string) $row['client_name'],
        'net' => round($net, 2),
        'paid' => round($paid, 2),
        'remaining' => round(max($net - $paid, 0), 2),
        'print_url' => Can::canVisit($printUrl) ? $printUrl : null,
        'edit_url' => Can::canVisit($editUrl) ? $editUrl : null,
    ];
}
$stmt->close();

echo json_encode(['success' => true, 'invoices' => $invoices], JSON_UNESCAPED_UNICODE);

<?php
// إيقاف الأخطاء لضمان استجابة JSON سليمة
error_reporting(0);
ini_set('display_errors', 0);

include('../includes/connect.php');
require_once('../includes/item_unit_sync.php');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['valid' => false, 'message' => 'Invalid request']);
    exit;
}

$field = isset($_POST['field']) ? $_POST['field'] : '';
$value = isset($_POST['value']) ? trim($_POST['value']) : '';
$exclude_id = isset($_POST['exclude_id']) ? intval($_POST['exclude_id']) : 0;

if (empty($value)) {
    echo json_encode(['valid' => false, 'message' => 'القيمة مطلوبة']);
    exit;
}

if ($field === 'barcode') {
    if (kody_barcode_taken($conn, $value, $exclude_id)) {
        echo json_encode(['valid' => false, 'message' => 'الباركود مستخدم بالفعل لصنف آخر']);
    } else {
        echo json_encode(['valid' => true]);
    }
} elseif ($field === 'iname') {
    $sql = "SELECT id FROM myitems WHERE iname = ? AND id != ? AND isdeleted = 0 LIMIT 1";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("si", $value, $exclude_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        echo json_encode(['valid' => false, 'message' => 'اسم الصنف مسجل بالفعل']);
    } else {
        echo json_encode(['valid' => true]);
    }
} else {
    echo json_encode(['valid' => false, 'message' => 'حقل غير مدعوم']);
}
?>

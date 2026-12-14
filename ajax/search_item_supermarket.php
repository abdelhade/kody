<?php
session_start();
include('../includes/connect.php');
require_once('../includes/item_unit_sync.php');

if(isset($_POST['barcode'])) {
    $barcode = mysqli_real_escape_string($conn, $_POST['barcode']);
    
    // أولاً: البحث في الجدول الرئيسي
    // البحث بالباركود أو الكود
    $sql = "SELECT id, iname as name, barcode, price1, price2, price3, market_price, price1 as price, 1 as u_val, '' as unit_name 
            FROM myitems 
            WHERE (barcode = '$barcode' OR code = '$barcode') AND isdeleted = 0 LIMIT 1";
            
    $result = $conn->query($sql);
    
    if($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        if ((float) ($row['price3'] ?? 0) <= 0) {
            $row['price3'] = $row['market_price'] ?? 0;
        }
        echo json_encode(['success' => true, 'item' => $row]);
        exit;
    }
    
    // ثانياً: إذا لم نجد في الرئيسي، نبحث في جدول الوحدات المتعددة
    // نفترض أن جدول item_units يحتوي على: item_id, unit_barcode, price1, u_val, unit_id
    // وجدول units (إذا وجد) يحتوي على اسم الوحدة
    $sql_units = "SELECT iu.item_id as id, m.iname as name, iu.unit_barcode as barcode, 
                         iu.price1, iu.price2, iu.price3, iu.price1 as price, iu.u_val as u_val
                  FROM item_units iu
                  JOIN myitems m ON m.id = iu.item_id
                  WHERE " . kody_unit_barcode_eq_sql_escaped($conn, $barcode) . " AND m.isdeleted = 0 LIMIT 1";
                  
    $result_units = $conn->query($sql_units);
    if($result_units && $result_units->num_rows > 0) {
        $row = $result_units->fetch_assoc();
        // Set unit_name visually if possible (optional)
        $row['unit_name'] = 'وحدة فرعية'; 
        echo json_encode(['success' => true, 'item' => $row]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Item not found']);
} else {
    echo json_encode(['success' => false, 'message' => 'No barcode provided']);
}
?>

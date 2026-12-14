<?php
/**
 * Lazy Load Items - AJAX
 * تحميل الأصناف بشكل تدريجي
 */

header('Content-Type: application/json');
require_once '../includes/connect.php';
require_once '../includes/item_unit_sync.php';

if (isset($_GET['action']) && $_GET['action'] === 'next_barcode') {
    require_once '../includes/item_unit_sync.php';
    $barcode = kody_next_barcode($conn);
    $codeRow = $conn->query('SELECT MAX(code) AS max_code FROM myitems')->fetch_assoc();
    $code = ($codeRow && $codeRow['max_code'] !== null) ? ((int) $codeRow['max_code'] + 1) : 1;
    echo json_encode(['barcode' => $barcode, 'code' => $code], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    // معاملات البحث والصفحات
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
    $offset = ($page - 1) * $limit;
    
    $by = isset($_GET['by']) ? trim($_GET['by']) : '';

    // بناء الاستعلام
    $where = "isdeleted = 0";
    $params = [];
    $types = '';
    
    if (!empty($search)) {
        if ($by === 'barcode') {
            $where .= " AND (barcode = ? OR EXISTS (SELECT 1 FROM item_units iu WHERE iu.item_id = myitems.id AND iu.unit_barcode = ?)";
            $params = [$search, $search];
            $types = 'ss';
            if (kody_barcodes_unit_ready($conn)) {
                $where .= " OR EXISTS (SELECT 1 FROM barcodes xb WHERE xb.item_id = myitems.id AND COALESCE(xb.isdeleted, 0) = 0 AND xb.barcode = ?)";
                $params[] = $search;
                $types .= 's';
            }
            $where .= ")";
        } else {
            $search_terms = explode(' ', $search);
            $name_conds = [];
            $name2_conds = [];
            foreach ($search_terms as $t) {
                $t = trim($t);
                if (!empty($t)) {
                    $name_conds[] = "iname LIKE ?";
                    $name2_conds[] = "name2 LIKE ?";
                }
            }
            $iname_cond = implode(' AND ', $name_conds);
            $name2_cond = implode(' AND ', $name2_conds);
            if (empty($iname_cond)) $iname_cond = "1=1";
            if (empty($name2_cond)) $name2_cond = "1=1";
            
            $where .= " AND (($iname_cond) OR ($name2_cond) OR barcode LIKE ? OR EXISTS (SELECT 1 FROM item_units iu WHERE iu.item_id = myitems.id AND iu.unit_barcode LIKE ?)";
            if (kody_barcodes_unit_ready($conn)) {
                $where .= " OR EXISTS (SELECT 1 FROM barcodes xb WHERE xb.item_id = myitems.id AND COALESCE(xb.isdeleted, 0) = 0 AND xb.barcode LIKE ?)";
            }
            $where .= ")";
            
            foreach ($search_terms as $t) {
                $t = trim($t);
                if (!empty($t)) {
                    $params[] = "%{$t}%";
                    $types .= 's';
                }
            }
            foreach ($search_terms as $t) {
                $t = trim($t);
                if (!empty($t)) {
                    $params[] = "%{$t}%";
                    $types .= 's';
                }
            }
            $params[] = "%{$search}%";
            $types .= 's';
            $params[] = "%{$search}%";
            $types .= 's';
            if (kody_barcodes_unit_ready($conn)) {
                $params[] = "%{$search}%";
                $types .= 's';
            }
        }
    }
    
    // استعلام محسّن - جلب الأعمدة المطلوبة فقط
    $query = "SELECT id, iname, name2, price1, price2, price3, market_price, barcode 
              FROM myitems 
              WHERE {$where} 
              ORDER BY iname 
              LIMIT ? OFFSET ?";
    
    $count_params = $params;
    $count_types = $types;

    $params[] = $limit;
    $params[] = $offset;
    $types .= 'ii';
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        throw new Exception('فشل في تحضير الاستعلام');
    }
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = [
            'id' => $row['id'],
            'iname' => $row['iname'],
            'name2' => $row['name2'] ?? '',
            'price1' => floatval($row['price1'] ?? 0),
            'price2' => floatval($row['price2'] ?? 0),
            'price3' => floatval($row['price3'] ?? 0) > 0 ? floatval($row['price3']) : floatval($row['market_price'] ?? 0),
            'market_price' => floatval($row['market_price'] ?? 0),
            'barcode' => $row['barcode'] ?? ''
        ];
    }
    
    // حساب إجمالي العدد
    $count_query = "SELECT COUNT(*) as total FROM myitems WHERE {$where}";
    $count_stmt = $conn->prepare($count_query);
    
    if (!empty($search)) {
        if ($by === 'barcode') {
            $count_stmt->bind_param('s', $search);
        } else {
            if (!empty($count_params)) {
                $count_stmt->bind_param($count_types, ...$count_params);
            }
        }
    }
    
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total = $count_result->fetch_assoc()['total'];
    
    $stmt->close();
    $count_stmt->close();
    
    echo json_encode([
        'success' => true,
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'limit' => $limit,
        'has_more' => ($offset + $limit) < $total
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

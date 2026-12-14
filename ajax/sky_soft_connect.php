<?php
/**
 * اختبار اتصال SQL Server لصفحة Sky Soft وحفظ البيانات بعد النجاح.
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../classes/SkySoftSqlServer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'الطريقة غير مسموحة'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!Can::settingsUnlocked()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'الإعدادات مقفولة — افتحها بكلمة المرور أولاً'], JSON_UNESCAPED_UNICODE);
    exit;
}

$token = (string) ($_POST['csrf_token'] ?? '');
$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'انتهت صلاحية الصفحة، حدّث الصفحة وحاول تاني'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!SkySoftSqlServer::tableReady($conn)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'جدول اتصال Sky Soft مش موجود. شغّل تحديث قاعدة البيانات من الإعدادات.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $saved = SkySoftSqlServer::load($conn);
    $cfg = SkySoftSqlServer::normalize($_POST, $saved);
    $result = SkySoftSqlServer::test($cfg);
    SkySoftSqlServer::save($conn, $cfg, Can::userId(), !empty($result['ok']), (string) ($result['message'] ?? ''));
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'حصل خطأ أثناء الاتصال'], JSON_UNESCAPED_UNICODE);
}

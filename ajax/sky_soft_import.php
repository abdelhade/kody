<?php
/**
 * نقل بيانات Sky Soft: مجموعات أو أصناف أو موردين أو عملاء.
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../classes/SkySoftSqlServer.php';
require_once __DIR__ . '/../classes/SkySoftImport.php';

@set_time_limit(0);
@ini_set('max_execution_time', '0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'الطريقة غير مسموحة'], JSON_UNESCAPED_UNICODE);
    exit;
}

Can::authorize('settings.sky_soft', 'settings.manage', 'system.manage');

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

$kind = (string) ($_POST['kind'] ?? '');
if (!in_array($kind, ['groups', 'items', 'customers', 'suppliers'], true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'اختار نوع النقل'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $cfg = SkySoftSqlServer::load($conn);
    $result = SkySoftImport::run($conn, $cfg, $kind, Can::userId());
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

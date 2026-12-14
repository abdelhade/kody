<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/classes/SkySoftSqlServer.php';

echo 'drivers=' . implode(',', SkySoftSqlServer::availableDrivers()) . PHP_EOL;

$cases = [
    ['server_name' => 'localhost\\HADI', 'port' => '', 'database_name' => 'master', 'auth_type' => 'windows', 'username' => '', 'password' => '', 'expect_ok' => true],
    ['server_name' => 'localhost\\HADI', 'port' => '', 'database_name' => 'Rayan26', 'auth_type' => 'windows', 'username' => '', 'password' => '', 'expect_ok' => true],
    ['server_name' => 'localhost\\HADI', 'port' => '', 'database_name' => 'no_such_db_xyz', 'auth_type' => 'windows', 'username' => '', 'password' => '', 'expect_ok' => false],
];

$failed = 0;
foreach ($cases as $input) {
    $expectOk = !empty($input['expect_ok']);
    unset($input['expect_ok']);
    $cfg = SkySoftSqlServer::normalize($input);
    $r = SkySoftSqlServer::test($cfg);
    $ok = !empty($r['ok']) === $expectOk;
    if (!$expectOk && !str_contains((string) ($r['message'] ?? ''), 'مش موجودة')) {
        $ok = false;
    }
    if (!$ok) {
        $failed++;
    }
    echo json_encode([
        'pass' => $ok,
        'db' => $cfg['database_name'],
        'ok' => $r['ok'] ?? false,
        'driver' => $r['driver'] ?? null,
        'message' => $r['message'] ?? '',
        'table_count' => $r['table_count'] ?? null,
    ], JSON_UNESCAPED_UNICODE) . PHP_EOL;
}

exit($failed > 0 ? 1 : 0);

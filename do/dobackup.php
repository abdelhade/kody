<?php
require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../includes/mysqldump_backup.php';

@set_time_limit(0);
@ini_set('max_execution_time', '0');
@ini_set('max_input_time', '0');
@ignore_user_abort(true);

// سيّب قفل السيشن عشان باقي الصفحات متتعلقش أثناء النسخ
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

/** @var mysqli $conn */
/** @var string $dbname */

$result = kody_create_mysqldump_backup($conn, (string) $dbname);

if (!$result['success']) {
    http_response_code(500);
    echo $result['message'];
    exit;
}

echo $result['message'];

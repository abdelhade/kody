<?php
// ajax/db_setup.php - Database Setup Backend (Single Source of Truth Controller)
header('Content-Type: application/json; charset=utf-8');
// أي Notice بيبوّظ الـ JSON؛ الأخطاء بتتسجّل في اللوج بدل ما تتطبع
@ini_set('display_errors', '0');

require_once __DIR__ . '/../includes/load_env.php';
require_once __DIR__ . '/../includes/db_name.php';
require_once __DIR__ . '/../includes/PeriodManager.php';
require_once __DIR__ . '/../includes/MigrationRunner.php';
require_once __DIR__ . '/../includes/mysqldump_backup.php';
require_once __DIR__ . '/../includes/php_limits.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

@set_time_limit(0);
@ini_set('max_execution_time', '0');
@ini_set('max_input_time', '0');
@ignore_user_abort(true);

$dbhost = env('DB_HOST', 'localhost');
$dbuser = env('DB_USER', 'root');
$dbpass = env('DB_PASS', '');

mysqli_report(MYSQLI_REPORT_OFF);

// مفتوح من غير دخول للتجهيز أول مرة بس (مفيش قاعدة بيانات). لو فيه قاعدة شغّالة لازم system.manage
$probe = @new mysqli($dbhost, $dbuser, $dbpass);
$hasDatabase = !$probe->connect_error && kody_select_existing_db($probe) !== null;
$probe->close();
if ($hasDatabase) {
    require_once __DIR__ . '/../classes/Can.php';
    Can::authorize('system.manage');
}

// مهم: سيّب قفل السيشن قبل العمليات الطويلة، وإلا setting.php/header.php هيتعلقوا لحد max_execution_time
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$action = $_POST['action'] ?? ($_GET['action'] ?? '');

/**
 * لما post_max_size يتعدّى، PHP بيفضّي $_POST و $_FILES من غير error واضح.
 */
function kody_db_setup_post_too_large(): ?string
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return null;
    }
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength <= 0) {
        return null;
    }
    if (!empty($_POST) || !empty($_FILES)) {
        return null;
    }
    $postMax = ini_get('post_max_size') ?: '0';
    $uploadMax = ini_get('upload_max_filesize') ?: '0';
    return 'حجم الطلب أكبر من حد PHP (post_max_size=' . $postMax
        . ' / upload_max_filesize=' . $uploadMax
        . '). اختر ملف النسخة من مجلد السيرفر بدل الرفع، أو زِد الحد في php.ini.';
}

function kody_db_setup_upload_error_message(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'حجم الملف أكبر من المسموح في PHP (upload_max_filesize='
            . (ini_get('upload_max_filesize') ?: '?')
            . '). استخدم ملف من مجلد النسخ على السيرفر.',
        UPLOAD_ERR_PARTIAL => 'تم رفع جزء من الملف فقط — أعد المحاولة أو اختر الملف من السيرفر',
        UPLOAD_ERR_NO_FILE => 'لم يتم اختيار ملف',
        UPLOAD_ERR_NO_TMP_DIR => 'مجلد الملفات المؤقتة غير موجود على السيرفر',
        UPLOAD_ERR_CANT_WRITE => 'تعذر كتابة الملف المؤقت على السيرفر',
        UPLOAD_ERR_EXTENSION => 'امتداد PHP أوقف رفع الملف',
        default => 'خطأ في رفع الملف (كود ' . $code . ')',
    };
}

function kody_db_setup_settings_conn(string $dbhost, string $dbuser, string $dbpass): mysqli
{
    $conn = @new mysqli($dbhost, $dbuser, $dbpass);
    if ($conn->connect_error) {
        throw new RuntimeException('فشل الاتصال: ' . $conn->connect_error);
    }
    $selected = kody_select_existing_db($conn);
    if ($selected === null) {
        throw new RuntimeException('قاعدة البيانات غير موجودة');
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}

try {
    $tooLarge = kody_db_setup_post_too_large();
    if ($tooLarge !== null) {
        echo json_encode(['success' => false, 'message' => $tooLarge], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $pm = PeriodManager::fromEnv();

    if ($action === 'list_backups') {
        $conn = kody_db_setup_settings_conn($dbhost, $dbuser, $dbpass);
        $files = kody_list_backup_files($conn);
        $dir = kody_backup_directory($conn);
        echo json_encode([
            'success' => true,
            'directory' => $dir,
            'files' => $files,
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'php_limits_status') {
        echo json_encode(kody_php_limits_status(), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'php_limits_apply') {
        echo json_encode(kody_php_limits_apply(), JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'create') {
        $requested = trim((string) ($_POST['db_name'] ?? ''));
        $label = trim((string) ($_POST['label'] ?? ''));
        if ($requested === '') {
            echo json_encode(['success' => false, 'message' => 'أدخل اسم قاعدة البيانات'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result = $pm->createFresh($requested, $label);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'restore_progress') {
        $jobId = trim((string) ($_GET['job'] ?? $_POST['job'] ?? ''));
        $data = kody_restore_progress_read($jobId);
        if ($data === null) {
            echo json_encode([
                'success' => true,
                'phase' => 'waiting',
                'phase_label' => 'في الانتظار...',
                'percent' => 0,
                'done' => false,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode(['success' => true] + $data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'restore_local') {
        $requested = trim((string) ($_POST['db_name'] ?? ''));
        $label = trim((string) ($_POST['label'] ?? ''));
        $basename = trim((string) ($_POST['backup_name'] ?? ''));
        $jobId = trim((string) ($_POST['progress_job'] ?? ''));
        if ($requested === '') {
            echo json_encode(['success' => false, 'message' => 'أدخل اسم قاعدة البيانات المراد الاستعادة إليها'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($basename === '') {
            echo json_encode(['success' => false, 'message' => 'اختر ملف النسخة من مجلد السيرفر'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $conn = kody_db_setup_settings_conn($dbhost, $dbuser, $dbpass);
        $filePath = kody_resolve_backup_file($conn, $basename);
        $result = $pm->restoreBackup($requested, $filePath, $label, $jobId !== '' ? $jobId : null);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'restore') {
        if (!isset($_FILES['backup_file'])) {
            echo json_encode([
                'success' => false,
                'message' => 'لم يتم رفع أي ملف. لو الملف كبير استخدم «نسخ السيرفر» بدل الرفع.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $file = $_FILES['backup_file'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            echo json_encode([
                'success' => false,
                'message' => kody_db_setup_upload_error_message((int) $file['error']),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $requested = trim((string) ($_POST['db_name'] ?? ''));
        $label = trim((string) ($_POST['label'] ?? ''));
        $jobId = trim((string) ($_POST['progress_job'] ?? ''));
        if ($requested === '') {
            echo json_encode(['success' => false, 'message' => 'أدخل اسم قاعدة البيانات المراد الاستعادة إليها'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result = $pm->restoreBackup($requested, $file['tmp_name'], $label, $jobId !== '' ? $jobId : null);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'migrate') {
        $conn = @new mysqli($dbhost, $dbuser, $dbpass);
        if ($conn->connect_error) {
            echo json_encode(['success' => false, 'message' => 'فشل الاتصال: ' . $conn->connect_error], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $selected = kody_select_existing_db($conn);
        if ($selected === null) {
            echo json_encode(['success' => false, 'message' => 'قاعدة البيانات غير موجودة'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $runner = new MigrationRunner($conn);
        $result = $runner->runPending();
        echo json_encode([
            'success' => $result['success'],
            'message' => $result['message'],
            'results' => $result['results'],
            'status' => $runner->status(),
        ], JSON_UNESCAPED_UNICODE);
        $conn->close();
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'إجراء غير صالح'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

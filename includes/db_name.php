<?php
/**
 * اسم قاعدة البيانات — مصدر واحد.
 *
 * المصدر الدائم الوحيد: config/db_registry.json → current
 * تجاوز مؤقت للجلسة: $_SESSION['active_dbname'] (تبديل المستخدم / وكيل الطباعة)
 * .env DB_NAME: بذرة أولية فقط لما السجل مش موجود، ومش مصدر منافس.
 */

function kody_registry_path(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'db_registry.json';
}

/**
 * @return array{group_id?:string,current?:string,databases?:list<array<string,mixed>>}
 */
function kody_read_registry(): array
{
    $path = kody_registry_path();
    if (!is_readable($path)) {
        return [];
    }
    $reg = json_decode((string) file_get_contents($path), true);
    return is_array($reg) ? $reg : [];
}

function kody_write_registry(array $reg): void
{
    $path = kody_registry_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    file_put_contents(
        $path,
        json_encode($reg, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );
}

/** الاسم الافتراضي للنظام من السجل (أو بذرة .env لو السجل فاضي) */
function kody_global_dbname(): string
{
    $reg = kody_read_registry();
    $current = trim((string) ($reg['current'] ?? ''));
    if ($current !== '' && preg_match('/^[A-Za-z0-9_]{2,64}$/', $current)) {
        return $current;
    }

    $envName = function_exists('env') ? (string) env('DB_NAME', 'kody2') : 'kody2';
    if (preg_match('/^[A-Za-z0-9_]{2,64}$/', $envName)) {
        return $envName;
    }
    return 'kody2';
}

/**
 * تعيين المدة/القاعدة الافتراضية للنظام كله.
 * يكتب في db_registry.json فقط كمصدر حقيقة، ويُزامِن .env كبذرة تشغيل.
 */
function kody_set_global_dbname(string $dbName, ?string $label = null): void
{
    $dbName = kody_validate_dbname($dbName);
    $reg = kody_read_registry();
    if ($reg === []) {
        $reg = [
            'group_id' => 'default',
            'current' => $dbName,
            'databases' => [],
        ];
    }

    $names = array_column($reg['databases'] ?? [], 'name');
    if (!in_array($dbName, $names, true)) {
        $reg['databases'][] = [
            'name' => $dbName,
            'label' => ($label !== null && $label !== '') ? $label : $dbName,
            'created_at' => date('Y-m-d H:i:s'),
            'closed_at' => null,
            'parent' => null,
        ];
    } elseif ($label !== null && $label !== '') {
        foreach ($reg['databases'] as &$row) {
            if (($row['name'] ?? '') === $dbName) {
                $row['label'] = $label;
                break;
            }
        }
        unset($row);
    }

    $reg['current'] = $dbName;
    kody_write_registry($reg);
    kody_sync_env_dbname($dbName);
}

/** تجاوز مؤقت لهذه الجلسة فقط — null يمسحه */
function kody_session_dbname(): ?string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return null;
    }
    $name = trim((string) ($_SESSION['active_dbname'] ?? ''));
    if ($name !== '' && preg_match('/^[A-Za-z0-9_]{2,64}$/', $name)) {
        return $name;
    }
    return null;
}

function kody_set_session_dbname(?string $dbName): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    if ($dbName === null || $dbName === '') {
        unset($_SESSION['active_dbname']);
        return;
    }
    $_SESSION['active_dbname'] = kody_validate_dbname($dbName);
}

/**
 * مزامنة بذرة .env مع السجل — مش مصدر قراءة منافس.
 * لو الملف مش موجود/مش قابل للكتابة نحدّث $_ENV فقط للعملية الحالية.
 */
function kody_sync_env_dbname(string $dbName): void
{
    $dbName = kody_validate_dbname($dbName);
    $_ENV['DB_NAME'] = $dbName;
    putenv('DB_NAME=' . $dbName);

    $envPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($envPath) && !file_exists($envPath)) {
        return;
    }
    if (!is_writable($envPath) && file_exists($envPath)) {
        return;
    }
    if (!file_exists($envPath)) {
        return;
    }

    $content = file_get_contents($envPath);
    if ($content === false) {
        return;
    }
    if (preg_match('/^DB_NAME\s*=.*$/m', $content)) {
        $content = preg_replace('/^DB_NAME\s*=.*$/m', 'DB_NAME=' . $dbName, $content, 1);
    } else {
        $content = rtrim($content) . "\nDB_NAME=" . $dbName . "\n";
    }
    @file_put_contents($envPath, $content);
}

/**
 * ترتيب الاختيار للطلب الحالي:
 * force (طباعة) → session (تبديل صريح) → registry.current → .env بذرة
 *
 * @return list<string>
 */
function kody_db_candidates(): array
{
    $candidates = [];

    if (defined('KODY_FORCE_DBNAME')
        && preg_match('/^[A-Za-z0-9_]{2,64}$/', (string) KODY_FORCE_DBNAME)
    ) {
        $candidates[] = (string) KODY_FORCE_DBNAME;
    }

    $session = kody_session_dbname();
    if ($session !== null) {
        $candidates[] = $session;
    }

    $global = kody_global_dbname();
    if ($global !== '') {
        $candidates[] = $global;
    }

    return array_values(array_unique($candidates));
}

/**
 * يختار أول قاعدة موجودة فعلياً.
 * مهم: مش بيكتب على السيشن — السيشن بتتحط بس من تبديل صريح.
 *
 * @return string|null selected db name, or null if none exist
 */
function kody_select_existing_db(mysqli $conn): ?string
{
    $session = kody_session_dbname();
    foreach (kody_db_candidates() as $name) {
        if (@$conn->select_db($name)) {
            // لو السيشن كانت بتورّي على قاعدة ناقصة واتخطيناها — امسحه
            if ($session !== null && $session !== $name) {
                kody_set_session_dbname(null);
            }
            return $name;
        }
    }

    if ($session !== null) {
        kody_set_session_dbname(null);
    }

    return null;
}

function kody_preferred_dbname(): string
{
    $candidates = kody_db_candidates();
    return $candidates[0] ?? 'kody2';
}

/**
 * Validate MySQL database name: letters, digits, underscore — length 2–64.
 *
 * @return string validated name
 * @throws InvalidArgumentException
 */
function kody_validate_dbname(string $name): string
{
    $name = trim($name);
    if ($name === '') {
        throw new InvalidArgumentException('أدخل اسم قاعدة البيانات');
    }
    if (!preg_match('/^[A-Za-z0-9_]{2,64}$/', $name)) {
        throw new InvalidArgumentException('اسم القاعدة غير صالح (حروف إنجليزية/أرقام/_ فقط، من 2 إلى 64 حرفاً)');
    }
    $reserved = ['mysql', 'information_schema', 'performance_schema', 'sys'];
    if (in_array(strtolower($name), $reserved, true)) {
        throw new InvalidArgumentException('لا يمكن استخدام اسم محجوز للنظام');
    }
    return $name;
}

/**
 * Ensure restored/created DB appears in period registry and becomes current.
 */
function kody_register_dbname(string $dbName, string $label = ''): void
{
    require_once __DIR__ . '/PeriodManager.php';
    $pm = PeriodManager::fromEnv();
    $pm->registerDatabase($dbName, $label, null, true);
}

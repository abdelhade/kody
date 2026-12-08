<?php

/**
 * حدود PHP الموصى بها للنسخ/الاستعادة (ملفات ~100MB).
 *
 * @return array<string,string>
 */
function kody_php_limits_recommended(): array
{
    return [
        'upload_max_filesize' => '256M',
        'post_max_size' => '256M',
        'max_execution_time' => '0',
        'max_input_time' => '0',
        'memory_limit' => '512M',
    ];
}

/**
 * @return array<string,string>
 */
function kody_php_limits_current(): array
{
    $keys = array_keys(kody_php_limits_recommended());
    $out = [];
    foreach ($keys as $key) {
        $out[$key] = (string) ini_get($key);
    }
    return $out;
}

function kody_php_limits_to_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1' || $value === '0') {
        // 0 لـ max_execution_time = بلا حدود؛ نعتبره كافي
        return $value === '0' || $value === '-1' ? PHP_INT_MAX : 0;
    }
    if (!preg_match('/^(\d+)\s*([KMG])?B?$/i', $value, $m)) {
        return (int) $value;
    }
    $n = (int) $m[1];
    $u = strtoupper($m[2] ?? '');
    return match ($u) {
        'K' => $n * 1024,
        'M' => $n * 1024 * 1024,
        'G' => $n * 1024 * 1024 * 1024,
        default => $n,
    };
}

/**
 * هل القيم الحالية كافية للموصى به؟
 *
 * @return array{ok:bool,issues:list<string>}
 */
function kody_php_limits_adequate(?array $current = null, ?array $recommended = null): array
{
    $current = $current ?? kody_php_limits_current();
    $recommended = $recommended ?? kody_php_limits_recommended();
    $issues = [];

    foreach (['upload_max_filesize', 'post_max_size', 'memory_limit'] as $key) {
        $have = kody_php_limits_to_bytes((string) ($current[$key] ?? '0'));
        $need = kody_php_limits_to_bytes((string) ($recommended[$key] ?? '0'));
        if ($have < $need) {
            $issues[] = $key . ': الحالي ' . ($current[$key] ?? '?') . ' — المطلوب ≥ ' . $recommended[$key];
        }
    }

    foreach (['max_execution_time', 'max_input_time'] as $key) {
        $raw = trim((string) ($current[$key] ?? '0'));
        // 0 أو -1 = بلا حدود
        if ($raw === '0' || $raw === '-1') {
            continue;
        }
        $have = (int) $raw;
        $need = (int) $recommended[$key];
        // لو المطلوب 0 (بلا حدود) وأي رقم موجب أقل كفاية سيئة للعمليات الطويلة
        if ($need === 0 && $have > 0 && $have < 600) {
            $issues[] = $key . ': الحالي ' . $raw . 'ث — الموصى به بلا حدود (0) أو ≥ 600';
        }
    }

    return ['ok' => $issues === [], 'issues' => $issues];
}

function kody_php_limits_htaccess_block(array $limits): string
{
    $lines = [
        '# PHP Settings (managed by Kody settings)',
        '<IfModule mod_php.c>',
    ];
    foreach ($limits as $key => $value) {
        $lines[] = '    php_value ' . $key . ' ' . $value;
    }
    $lines[] = '</IfModule>';
    $lines[] = '<IfModule mod_php7.c>';
    foreach ($limits as $key => $value) {
        $lines[] = '    php_value ' . $key . ' ' . $value;
    }
    $lines[] = '</IfModule>';
    $lines[] = '<IfModule mod_php8.c>';
    foreach ($limits as $key => $value) {
        $lines[] = '    php_value ' . $key . ' ' . $value;
    }
    $lines[] = '</IfModule>';
    return implode("\n", $lines) . "\n";
}

function kody_php_limits_user_ini(array $limits): string
{
    $lines = ['; PHP limits managed by Kody settings'];
    foreach ($limits as $key => $value) {
        $lines[] = $key . ' = ' . $value;
    }
    return implode("\n", $lines) . "\n";
}

/**
 * يحدّث مقطع php_value داخل .htaccess (أو يضيفه).
 */
function kody_php_limits_update_htaccess(string $htaccessPath, array $limits): array
{
    $block = kody_php_limits_htaccess_block($limits);
    $exists = is_file($htaccessPath);
    $content = $exists ? (string) file_get_contents($htaccessPath) : "";

    $pattern = '/# PHP Settings.*?(?:<\/IfModule>\s*)+/s';
    // أوسع: من تعليق PHP Settings أو أول IfModule mod_php لآخر إغلاق متتابع
    $pattern = '/(?:#\s*PHP Settings[^\n]*\n)?(?:<IfModule\s+mod_php(?:7|8)?\.c>\s*.*?<\/IfModule>\s*)+/is';

    if (preg_match($pattern, $content)) {
        $content = preg_replace($pattern, $block, $content, 1);
    } else {
        $content = rtrim($content) . "\n\n" . $block;
    }

    if (@file_put_contents($htaccessPath, $content) === false) {
        return ['ok' => false, 'path' => $htaccessPath, 'message' => 'تعذر كتابة .htaccess'];
    }
    return ['ok' => true, 'path' => $htaccessPath, 'message' => 'تم تحديث .htaccess'];
}

function kody_php_limits_update_user_ini(string $userIniPath, array $limits): array
{
    if (@file_put_contents($userIniPath, kody_php_limits_user_ini($limits)) === false) {
        return ['ok' => false, 'path' => $userIniPath, 'message' => 'تعذر كتابة .user.ini'];
    }
    return ['ok' => true, 'path' => $userIniPath, 'message' => 'تم تحديث .user.ini'];
}

/**
 * يحدّث مفاتيح في php.ini الحالي لو الملف قابل للكتابة.
 */
function kody_php_limits_update_php_ini(?string $iniPath, array $limits): array
{
    $iniPath = $iniPath ?: (string) php_ini_loaded_file();
    if ($iniPath === '' || !is_file($iniPath)) {
        return ['ok' => false, 'path' => $iniPath, 'message' => 'مسار php.ini غير معروف'];
    }
    if (!is_writable($iniPath)) {
        return ['ok' => false, 'path' => $iniPath, 'message' => 'php.ini غير قابل للكتابة من PHP'];
    }

    $content = (string) file_get_contents($iniPath);
    $original = $content;
    foreach ($limits as $key => $value) {
        $re = '/^\s*[;#]?\s*' . preg_quote($key, '/') . '\s*=\s*.*$/mi';
        $line = $key . '=' . $value;
        if (preg_match($re, $content)) {
            $content = preg_replace($re, $line, $content, 1);
        } else {
            $content = rtrim($content) . "\n\n; Added by Kody\n" . $line . "\n";
        }
    }

    if ($content === $original) {
        return ['ok' => true, 'path' => $iniPath, 'message' => 'php.ini بدون تغيير ظاهر'];
    }
    if (@file_put_contents($iniPath, $content) === false) {
        return ['ok' => false, 'path' => $iniPath, 'message' => 'فشل حفظ php.ini'];
    }
    return [
        'ok' => true,
        'path' => $iniPath,
        'message' => 'تم تحديث php.ini — أعد تشغيل Apache من XAMPP لتفعيل التغيير',
        'needs_restart' => true,
    ];
}

/**
 * يطبّق الحدود الموصى بها على ملفات المشروع + php.ini إن أمكن.
 *
 * @return array{success:bool,message:string,recommended:array,current:array,results:list<array>,needs_restart:bool}
 */
function kody_php_limits_apply(?string $projectRoot = null): array
{
    $root = $projectRoot ?: dirname(__DIR__);
    $limits = kody_php_limits_recommended();
    $results = [];
    $needsRestart = false;

    $results[] = kody_php_limits_update_htaccess($root . DIRECTORY_SEPARATOR . '.htaccess', $limits);
    $results[] = kody_php_limits_update_user_ini($root . DIRECTORY_SEPARATOR . '.user.ini', $limits);

    // XAMPP ممكن يكون على أكثر من قرص — نحدّث كل php.ini موجود وقابل للكتابة
    $iniSeen = [];
    $iniList = [];
    foreach (array_merge([(string) php_ini_loaded_file()], [
        'C:\\xampp\\php\\php.ini',
        'D:\\xampp\\php\\php.ini',
        'C:\\xampp\\php\\phpForApache.ini',
        'D:\\xampp\\php\\phpForApache.ini',
    ]) as $iniPath) {
        if ($iniPath === '' || !is_file($iniPath)) {
            continue;
        }
        $key = strtolower($iniPath);
        if (isset($iniSeen[$key])) {
            continue;
        }
        $iniSeen[$key] = true;
        $iniList[] = $iniPath;
    }
    foreach ($iniList as $iniPath) {
        $iniResult = kody_php_limits_update_php_ini($iniPath, $limits);
        $results[] = $iniResult;
        if (!empty($iniResult['needs_restart'])) {
            $needsRestart = true;
        }
    }

    $ok = true;
    $messages = [];
    foreach ($results as $r) {
        $ok = $ok && !empty($r['ok']);
        $messages[] = ($r['message'] ?? '') . (!empty($r['path']) ? ' (' . $r['path'] . ')' : '');
    }

    return [
        'success' => $ok,
        'message' => implode("\n", $messages)
            . ($needsRestart ? "\n\nلازم تعمل Stop/Start لـ Apache من لوحة XAMPP." : ''),
        'recommended' => $limits,
        'current' => kody_php_limits_current(),
        'results' => $results,
        'needs_restart' => $needsRestart,
        'php_ini' => (string) php_ini_loaded_file(),
    ];
}

/**
 * @return array{success:bool,current:array,recommended:array,adequate:array,php_ini:string,htaccess:string,user_ini:string}
 */
function kody_php_limits_status(?string $projectRoot = null): array
{
    $root = $projectRoot ?: dirname(__DIR__);
    $current = kody_php_limits_current();
    $recommended = kody_php_limits_recommended();
    return [
        'success' => true,
        'current' => $current,
        'recommended' => $recommended,
        'adequate' => kody_php_limits_adequate($current, $recommended),
        'php_ini' => (string) php_ini_loaded_file(),
        'htaccess' => $root . DIRECTORY_SEPARATOR . '.htaccess',
        'user_ini' => $root . DIRECTORY_SEPARATOR . '.user.ini',
    ];
}

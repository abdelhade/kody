<?php

require_once __DIR__ . '/load_env.php';
require_once __DIR__ . '/backup_path.php';

/**
 * بيانات الاتصال من .env / البيئة، مع اسم القاعدة النشطة.
 *
 * @return array{host:string,port:int,user:string,pass:string,name:string}
 */
function kody_backup_db_credentials(string $dbname): array
{
    $host = trim((string) env('DB_HOST', 'localhost'));
    if ($host === '') {
        $host = 'localhost';
    }

    $port = (int) env('DB_PORT', 3306);
    if ($port <= 0) {
        $port = 3306;
    }

    $name = trim($dbname);
    if ($name === '' || !preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        throw new RuntimeException('اسم قاعدة البيانات غير صالح للنسخ الاحتياطي');
    }

    return [
        'host' => $host,
        'port' => $port,
        'user' => (string) env('DB_USER', 'root'),
        'pass' => (string) env('DB_PASS', ''),
        'name' => $name,
    ];
}

/**
 * مسار mysqldump: MYSQLDUMP_PATH ثم PATH ثم مسارات شائعة (XAMPP/Linux).
 */
function kody_resolve_mysqldump_path(): string
{
    $configured = trim((string) env('MYSQLDUMP_PATH', ''));
    if ($configured !== '' && kody_mysqldump_path_usable($configured)) {
        return $configured;
    }

    $fromPath = kody_find_mysqldump_on_path();
    if ($fromPath !== '') {
        return $fromPath;
    }

    $isWin = PHP_OS_FAMILY === 'Windows';
    $bin = $isWin ? 'mysqldump.exe' : 'mysqldump';
    $xamppRoot = dirname(__DIR__, 3); // .../xampp/htdocs/kody → xampp

    $candidates = [
        $xamppRoot . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $bin,
        $xamppRoot . DIRECTORY_SEPARATOR . 'mariadb' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $bin,
        'C:\\xampp\\mysql\\bin\\mysqldump.exe',
        'C:\\xampp\\mariadb\\bin\\mysqldump.exe',
        'D:\\xampp\\mysql\\bin\\mysqldump.exe',
        'D:\\xampp\\mariadb\\bin\\mysqldump.exe',
        'C:\\Program Files\\MySQL\\MySQL Server 8.4\\bin\\mysqldump.exe',
        'C:\\Program Files\\MySQL\\MySQL Server 8.0\\bin\\mysqldump.exe',
        'C:\\Program Files\\MySQL\\MySQL Server 5.7\\bin\\mysqldump.exe',
        'C:\\Program Files\\MariaDB 11.4\\bin\\mysqldump.exe',
        'C:\\Program Files\\MariaDB 10.11\\bin\\mysqldump.exe',
        '/usr/bin/mysqldump',
        '/usr/local/bin/mysqldump',
        '/usr/local/mysql/bin/mysqldump',
        '/opt/homebrew/bin/mysqldump',
    ];

    foreach ($candidates as $path) {
        if (kody_mysqldump_path_usable($path)) {
            return $path;
        }
    }

    throw new RuntimeException(
        'تعذر العثور على mysqldump. ثبّت MySQL/MariaDB أو عيّن MYSQLDUMP_PATH في ملف .env'
    );
}

function kody_mysqldump_path_usable(string $path): bool
{
    $path = trim($path);
    if ($path === '' || !is_file($path)) {
        return false;
    }
    // على ويندوز is_executable غالباً مش موثوق لـ .exe
    if (PHP_OS_FAMILY === 'Windows') {
        return true;
    }
    return is_executable($path);
}

function kody_find_mysqldump_on_path(): string
{
    $pathEnv = getenv('PATH');
    if ($pathEnv === false || $pathEnv === '') {
        $pathEnv = (string) ($_ENV['PATH'] ?? $_SERVER['PATH'] ?? '');
    }
    if ($pathEnv === '') {
        return '';
    }

    $names = PHP_OS_FAMILY === 'Windows'
        ? ['mysqldump.exe', 'mysqldump']
        : ['mysqldump'];

    foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
        $dir = trim($dir, " \t\"'");
        if ($dir === '') {
            continue;
        }
        foreach ($names as $name) {
            $candidate = rtrim($dir, "\\/") . DIRECTORY_SEPARATOR . $name;
            if (kody_mysqldump_path_usable($candidate)) {
                return $candidate;
            }
        }
    }

    return '';
}

/**
 * بيئة للعملية الفرعية بدون تمرير كلمة المرور في سطر الأوامر.
 *
 * @param array<string,string> $extra
 * @return array<string,string>
 */
function kody_backup_child_env(array $extra = []): array
{
    $env = [];
    $sources = [$_ENV, $_SERVER];
    foreach ($sources as $source) {
        foreach ($source as $key => $value) {
            if (!is_string($key) || !is_string($value)) {
                continue;
            }
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                continue;
            }
            $env[$key] = $value;
        }
    }

    foreach (['PATH', 'SystemRoot', 'SYSTEMROOT', 'WINDIR', 'ComSpec', 'TEMP', 'TMP', 'HOME', 'LANG', 'LC_ALL', 'PATHEXT'] as $key) {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            $env[$key] = $value;
        }
    }

    foreach ($extra as $key => $value) {
        $env[$key] = $value;
    }

    return $env;
}

function kody_format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $value = (float) $bytes;
    foreach ($units as $unit) {
        $value /= 1024;
        if ($value < 1024) {
            return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . ' ' . $unit;
        }
    }
    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') . ' PB';
}

/**
 * نسخ احتياطي سريع عبر mysqldump إلى ملف .sql مؤرّخ.
 *
 * @return array{success:bool,path:string,size:int,size_human:string,seconds:float,message:string,stderr?:string}
 */
function kody_create_mysqldump_backup(mysqli $conn, string $dbname): array
{
    $started = microtime(true);
    $outfile = '';

    try {
        $creds = kody_backup_db_credentials($dbname);
        $mysqldump = kody_resolve_mysqldump_path();
        $dir = kody_backup_directory($conn);

        $stamp = date('Ymd_His');
        $outfile = $dir . DIRECTORY_SEPARATOR . 'backup_' . $stamp . '.sql';

        // لا نمرّر كلمة المرور في argv — MYSQL_PWD فقط على العملية الفرعية
        $cmd = [
            $mysqldump,
            '--host=' . $creds['host'],
            '--port=' . (string) $creds['port'],
            '--user=' . $creds['user'],
            '--single-transaction',
            '--quick',
            '--opt',
            '--routines',
            '--triggers',
            '--default-character-set=utf8mb4',
            '--result-file=' . $outfile,
            $creds['name'],
        ];

        $envExtra = [];
        if ($creds['pass'] !== '') {
            $envExtra['MYSQL_PWD'] = $creds['pass'];
        }
        $env = kody_backup_child_env($envExtra);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($cmd, $descriptors, $pipes, null, $env, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('تعذر تشغيل mysqldump');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        while (true) {
            $status = proc_get_status($process);
            $stdout .= stream_get_contents($pipes[1]) ?: '';
            $stderr .= stream_get_contents($pipes[2]) ?: '';
            if (!$status['running']) {
                break;
            }
            usleep(20000);
        }

        $stdout .= stream_get_contents($pipes[1]) ?: '';
        $stderr .= stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        $stderr = trim($stderr . ($stdout !== '' ? "\n" . trim($stdout) : ''));

        if ($exitCode !== 0) {
            if ($outfile !== '' && is_file($outfile)) {
                @unlink($outfile);
            }
            $detail = $stderr !== '' ? $stderr : ('exit code ' . $exitCode);
            // لا تُرجع كلمة المرور لو ظهرت بالغلط
            $detail = str_replace($creds['pass'], '***', $detail);
            throw new RuntimeException('فشل mysqldump: ' . $detail);
        }

        if (!is_file($outfile) || filesize($outfile) === 0) {
            if ($outfile !== '' && is_file($outfile)) {
                @unlink($outfile);
            }
            $detail = $stderr !== '' ? $stderr : 'الملف فارغ أو غير موجود';
            throw new RuntimeException('فشل التحقق من ملف النسخة الاحتياطية: ' . $detail);
        }

        clearstatcache(true, $outfile);
        $size = (int) filesize($outfile);
        $seconds = microtime(true) - $started;
        $message = sprintf(
            'تم حفظ النسخة الاحتياطية في: %s — الحجم: %s — الوقت: %.2f ث',
            $outfile,
            kody_format_bytes($size),
            $seconds
        );

        kody_log_backup_event($message, [
            'path' => $outfile,
            'size' => $size,
            'seconds' => round($seconds, 3),
            'database' => $creds['name'],
        ]);

        return [
            'success' => true,
            'path' => $outfile,
            'size' => $size,
            'size_human' => kody_format_bytes($size),
            'seconds' => round($seconds, 3),
            'message' => $message,
        ];
    } catch (Throwable $e) {
        if ($outfile !== '' && is_file($outfile)) {
            @unlink($outfile);
        }
        $seconds = microtime(true) - $started;
        $message = $e->getMessage();
        kody_log_backup_event($message, [
            'success' => false,
            'seconds' => round($seconds, 3),
            'database' => $dbname,
        ], 'error');

        return [
            'success' => false,
            'path' => '',
            'size' => 0,
            'size_human' => '0 B',
            'seconds' => round($seconds, 3),
            'message' => $message,
            'stderr' => $message,
        ];
    }
}

/**
 * @param array<string,mixed> $context
 */
function kody_log_backup_event(string $message, array $context = [], string $level = 'info'): void
{
    $logFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'backup.log';
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $line = '[' . date('Y-m-d H:i:s') . '] ' . strtoupper($level) . ' ' . $message;
    if ($context !== []) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $line .= PHP_EOL;
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

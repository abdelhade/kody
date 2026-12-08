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

/**
 * مسار عميل mysql (للاستيراد): MYSQL_PATH ثم جنب mysqldump ثم PATH.
 */
function kody_resolve_mysql_client_path(): string
{
    $configured = trim((string) env('MYSQL_PATH', ''));
    if ($configured !== '' && kody_mysqldump_path_usable($configured)) {
        return $configured;
    }

    try {
        $dump = kody_resolve_mysqldump_path();
        $sibling = dirname($dump) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'mysql.exe' : 'mysql');
        if (kody_mysqldump_path_usable($sibling)) {
            return $sibling;
        }
    } catch (Throwable $e) {
        // نكمّل بالبحث العادي
    }

    $isWin = PHP_OS_FAMILY === 'Windows';
    $bin = $isWin ? 'mysql.exe' : 'mysql';
    $pathEnv = getenv('PATH');
    if ($pathEnv === false || $pathEnv === '') {
        $pathEnv = (string) ($_ENV['PATH'] ?? $_SERVER['PATH'] ?? '');
    }
    foreach (explode(PATH_SEPARATOR, (string) $pathEnv) as $dir) {
        $dir = trim($dir, " \t\"'");
        if ($dir === '') {
            continue;
        }
        $candidate = rtrim($dir, "\\/") . DIRECTORY_SEPARATOR . $bin;
        if (kody_mysqldump_path_usable($candidate)) {
            return $candidate;
        }
    }

    $xamppRoot = dirname(__DIR__, 3);
    $candidates = [
        $xamppRoot . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $bin,
        $xamppRoot . DIRECTORY_SEPARATOR . 'mariadb' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $bin,
        'C:\\xampp\\mysql\\bin\\mysql.exe',
        'D:\\xampp\\mysql\\bin\\mysql.exe',
        '/usr/bin/mysql',
        '/usr/local/bin/mysql',
    ];
    foreach ($candidates as $path) {
        if (kody_mysqldump_path_usable($path)) {
            return $path;
        }
    }

    throw new RuntimeException('تعذر العثور على mysql client. عيّن MYSQL_PATH في .env');
}

function kody_restore_progress_dir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'restore_progress';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function kody_restore_progress_job_id(string $jobId): string
{
    $jobId = trim($jobId);
    if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $jobId)) {
        throw new InvalidArgumentException('معرّف تقدّم الاستعادة غير صالح');
    }
    return $jobId;
}

/**
 * @param array<string,mixed> $data
 */
function kody_restore_progress_write(string $jobId, array $data): void
{
    try {
        $jobId = kody_restore_progress_job_id($jobId);
    } catch (Throwable $e) {
        return;
    }
    $data['updated_at'] = date('Y-m-d H:i:s');
    $path = kody_restore_progress_dir() . DIRECTORY_SEPARATOR . $jobId . '.json';
    @file_put_contents(
        $path,
        json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        LOCK_EX
    );
}

/**
 * @return array<string,mixed>|null
 */
function kody_restore_progress_read(string $jobId): ?array
{
    try {
        $jobId = kody_restore_progress_job_id($jobId);
    } catch (Throwable $e) {
        return null;
    }
    $path = kody_restore_progress_dir() . DIRECTORY_SEPARATOR . $jobId . '.json';
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

final class KodyMysqlPipeClosed extends RuntimeException
{
}

/**
 * يقيس وقت كل مقطع في الدامب (بيانات جدول / فهارس / قيود ...) أثناء بثّه لـ mysql.
 * الكتابة في الـ pipe بتقف لحد ما mysql يقرا، فالوقت بين بداية مقطع واللي بعده ≈ وقت تنفيذه.
 */
final class KodyRestoreStepTracker
{
    private const MARKER_RE = '/^(?:--\s+(Indexes|AUTO_INCREMENT|Constraints) for dumped tables'
        . '|(?:\/\*!\d+\s+)?(CREATE TABLE|INSERT INTO|ALTER TABLE|LOCK TABLES|DROP TABLE IF EXISTS)\s+`([^`]+)`'
        . '|(DELIMITER)\s)/mi';

    private const SECTION_LABELS = [
        'header' => 'مقدمة الملف',
        'data' => 'إنشاء الجداول وإدخال البيانات',
        'indexes' => 'إنشاء الفهارس (Indexes)',
        'autoinc' => 'ضبط AUTO_INCREMENT',
        'constraints' => 'قيود الربط (Foreign Keys)',
        'routines' => 'الإجراءات والتريجرز المخزنة',
    ];

    private string $section = 'data';
    private string $curKey = 'header';
    private string $curLabel = 'مقدمة الملف';
    private string $curSection = 'header';
    private float $curStart;
    private int $curBytes = 0;
    /** @var list<array{key:string,label:string,section:string,seconds:float,bytes:int}> */
    private array $steps = [];
    /** @var array<string,float> */
    private array $sectionSeconds = [];
    /** @var array<string,int> */
    private array $sectionBytes = [];
    /** @var callable|null */
    private $onSwitch = null;
    private bool $finished = false;

    public function __construct()
    {
        $this->curStart = microtime(true);
    }

    public function onSwitch(callable $cb): void
    {
        $this->onSwitch = $cb;
    }

    /**
     * يكتب القطعة عبر $write ويقسمها عند بداية كل مقطع جديد.
     */
    public function feed(string $chunk, callable $write): void
    {
        $matches = [];
        if (!preg_match_all(self::MARKER_RE, $chunk, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            $write($chunk);
            $this->curBytes += strlen($chunk);
            return;
        }
        $pos = 0;
        foreach ($matches as $m) {
            $next = $this->classify($m);
            if ($next === null || $next[0] === $this->curKey) {
                continue;
            }
            $off = (int) $m[0][1];
            if ($off > $pos) {
                $piece = substr($chunk, $pos, $off - $pos);
                $write($piece);
                $this->curBytes += strlen($piece);
                $pos = $off;
            }
            $this->switchTo($next[0], $next[1], $next[2]);
        }
        if ($pos < strlen($chunk)) {
            $piece = substr($chunk, $pos);
            $write($piece);
            $this->curBytes += strlen($piece);
        }
    }

    /**
     * @return array{0:string,1:string,2:string}|null
     */
    private function classify(array $m): ?array
    {
        if (isset($m[1]) && $m[1][1] >= 0 && $m[1][0] !== '') {
            $s = strtolower($m[1][0]);
            $this->section = $s === 'indexes' ? 'indexes' : ($s === 'auto_increment' ? 'autoinc' : 'constraints');
            return null;
        }
        if (isset($m[4]) && $m[4][1] >= 0 && $m[4][0] !== '') {
            return ['routines', self::SECTION_LABELS['routines'], 'routines'];
        }
        if (!isset($m[2], $m[3]) || $m[2][1] < 0) {
            return null;
        }
        $stmt = strtoupper(preg_replace('/\s+/', ' ', $m[2][0]) ?? '');
        $table = $m[3][0];
        if ($stmt === 'CREATE TABLE') {
            $this->section = 'data';
        }
        if ($stmt === 'ALTER TABLE' && $m[0][0][0] !== '/') {
            if ($this->section === 'indexes') {
                return ['idx:' . $table, 'فهارس `' . $table . '`', 'indexes'];
            }
            if ($this->section === 'autoinc') {
                return ['autoinc', self::SECTION_LABELS['autoinc'], 'autoinc'];
            }
            if ($this->section === 'constraints') {
                return ['fk:' . $table, 'قيود `' . $table . '`', 'constraints'];
            }
        }
        return ['data:' . $table, 'بيانات جدول `' . $table . '`', 'data'];
    }

    private function closeCurrent(): void
    {
        $sec = microtime(true) - $this->curStart;
        $last = count($this->steps) - 1;
        if ($last >= 0 && $this->steps[$last]['key'] === $this->curKey) {
            $this->steps[$last]['seconds'] += $sec;
            $this->steps[$last]['bytes'] += $this->curBytes;
        } else {
            $this->steps[] = [
                'key' => $this->curKey,
                'label' => $this->curLabel,
                'section' => $this->curSection,
                'seconds' => $sec,
                'bytes' => $this->curBytes,
            ];
        }
        $this->sectionSeconds[$this->curSection] = ($this->sectionSeconds[$this->curSection] ?? 0) + $sec;
        $this->sectionBytes[$this->curSection] = ($this->sectionBytes[$this->curSection] ?? 0) + $this->curBytes;
    }

    private function switchTo(string $key, string $label, string $section): void
    {
        $this->closeCurrent();
        $this->curKey = $key;
        $this->curLabel = $label;
        $this->curSection = $section;
        $this->curStart = microtime(true);
        $this->curBytes = 0;
        if ($this->onSwitch !== null) {
            ($this->onSwitch)();
        }
    }

    public function finish(): void
    {
        if (!$this->finished) {
            $this->closeCurrent();
            $this->finished = true;
        }
    }

    public function currentLabel(): string
    {
        return $this->curLabel;
    }

    public function currentSectionLabel(): string
    {
        return self::SECTION_LABELS[$this->curSection] ?? $this->curSection;
    }

    public function currentSeconds(): float
    {
        return round(microtime(true) - $this->curStart, 2);
    }

    /**
     * @return list<array{label:string,seconds:float,bytes:int}>
     */
    public function recent(int $n): array
    {
        $out = [];
        foreach (array_slice($this->steps, -$n) as $s) {
            $out[] = ['label' => $s['label'], 'seconds' => round($s['seconds'], 2), 'bytes' => $s['bytes']];
        }
        return $out;
    }

    /**
     * @return list<array{key:string,label:string,seconds:float,bytes:int}>
     */
    public function sections(): array
    {
        $sec = $this->sectionSeconds;
        $bytes = $this->sectionBytes;
        if (!$this->finished) {
            $sec[$this->curSection] = ($sec[$this->curSection] ?? 0) + (microtime(true) - $this->curStart);
            $bytes[$this->curSection] = ($bytes[$this->curSection] ?? 0) + $this->curBytes;
        }
        $out = [];
        foreach (self::SECTION_LABELS as $key => $label) {
            if (!isset($sec[$key])) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'label' => $label,
                'seconds' => round($sec[$key], 2),
                'bytes' => (int) ($bytes[$key] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * @return array{sections:list<array>,top:list<array>,steps_count:int}
     */
    public function report(int $top = 12): array
    {
        $byKey = [];
        foreach ($this->steps as $s) {
            if (!isset($byKey[$s['key']])) {
                $byKey[$s['key']] = ['label' => $s['label'], 'section' => $s['section'], 'seconds' => 0.0, 'bytes' => 0];
            }
            $byKey[$s['key']]['seconds'] += $s['seconds'];
            $byKey[$s['key']]['bytes'] += $s['bytes'];
        }
        usort($byKey, static function ($a, $b) {
            return $b['seconds'] <=> $a['seconds'];
        });
        $topList = [];
        foreach (array_slice($byKey, 0, $top) as $s) {
            $topList[] = [
                'label' => $s['label'],
                'section' => self::SECTION_LABELS[$s['section']] ?? $s['section'],
                'seconds' => round($s['seconds'], 2),
                'bytes' => $s['bytes'],
            ];
        }
        return [
            'sections' => $this->sections(),
            'top' => $topList,
            'steps_count' => count($byKey),
        ];
    }
}

/**
 * دامب phpMyAdmin بيعمل الجداول من غير مفاتيح وبعدين في الآخر ALTER TABLE ADD PRIMARY KEY / MODIFY AUTO_INCREMENT،
 * وده بيعيد بناء كل جدول كبير. الخطة دي بتقرا الأقسام دي من آخر الملف عشان تتحط جوه CREATE TABLE.
 *
 * @return array{skip_from:int,skip_to:int,tables:array<string,array{keys:list<string>,modify:array<string,string>,auto_increment:?string}>,statements:list<array{0:string,1:string}>}|null
 */
function kody_dump_inline_plan(string $sqlFile): ?array
{
    $size = (int) @filesize($sqlFile);
    $fh = @fopen($sqlFile, 'rb');
    if ($size <= 0 || $fh === false) {
        return null;
    }

    $needles = [
        'idx' => "\n-- Indexes for dumped tables",
        'ai' => "\n-- AUTO_INCREMENT for dumped tables",
        'fk' => "\n-- Constraints for dumped tables",
    ];
    $found = [];
    $block = 4 * 1024 * 1024;
    $overlap = 64;
    $offset = 0;
    $carry = '';
    while (!feof($fh)) {
        $buf = fread($fh, $block);
        if ($buf === false || $buf === '') {
            break;
        }
        $hay = $carry . $buf;
        $base = $offset - strlen($carry);
        foreach ($needles as $key => $needle) {
            if (isset($found[$key])) {
                continue;
            }
            $p = strpos($hay, $needle);
            if ($p !== false) {
                $found[$key] = $base + $p + 1;
            }
        }
        $offset += strlen($buf);
        $carry = substr($hay, -$overlap);
    }
    if (!isset($found['idx'])) {
        fclose($fh);
        return null;
    }

    $skipFrom = $found['idx'];
    if (isset($found['fk']) && $found['fk'] > $skipFrom) {
        $skipTo = $found['fk'];
    } else {
        fseek($fh, $skipFrom);
        $rest = (string) stream_get_contents($fh, 8 * 1024 * 1024);
        $c = preg_match('/^COMMIT;/m', $rest, $mm, PREG_OFFSET_CAPTURE) ? $mm[0][1] : strlen($rest);
        $skipTo = $skipFrom + $c;
    }
    if ($skipTo - $skipFrom > 8 * 1024 * 1024) {
        fclose($fh);
        return null;
    }
    fseek($fh, $skipFrom);
    $region = (string) fread($fh, $skipTo - $skipFrom);
    fclose($fh);

    $re = '/^ALTER TABLE `([^`]+)`[ \t]*\r?\n(.*?);[ \t]*\r?$/ms';
    if (!preg_match_all($re, $region, $stmts, PREG_SET_ORDER)) {
        return null;
    }
    // أي حاجة غير ALTER وتعليقات في المنطقة دي = منقدرش نتخطاها بأمان
    $leftover = preg_replace($re, '', $region) ?? 'x';
    $leftover = preg_replace('/^--.*$/m', '', $leftover) ?? 'x';
    if (trim($leftover) !== '') {
        return null;
    }

    $tables = [];
    $statements = [];
    foreach ($stmts as $s) {
        $table = $s[1];
        if (!isset($tables[$table])) {
            $tables[$table] = ['keys' => [], 'modify' => [], 'auto_increment' => null];
        }
        foreach (preg_split('/,[ \t]*\r?\n/', trim($s[2])) ?: [] as $clause) {
            $clause = trim($clause);
            if (preg_match('/^ADD\s+((?:PRIMARY|UNIQUE|FULLTEXT|SPATIAL)\s+)?(?:KEY|INDEX)\b(.*)$/is', $clause, $m)) {
                $kind = trim($m[1]) !== '' ? strtoupper(trim($m[1])) . ' ' : '';
                $tables[$table]['keys'][] = $kind . 'KEY' . rtrim($m[2]);
            } elseif (preg_match('/^MODIFY\s+`([^`]+)`\s+(.+?)(?:,\s*AUTO_INCREMENT=(\d+))?$/is', $clause, $m)) {
                $tables[$table]['modify'][$m[1]] = trim($m[2]);
                if (isset($m[3]) && $m[3] !== '') {
                    $tables[$table]['auto_increment'] = $m[3];
                }
            } elseif (preg_match('/^AUTO_INCREMENT=(\d+)$/i', $clause, $m)) {
                $tables[$table]['auto_increment'] = $m[1];
            } else {
                return null;
            }
        }
        $statements[] = [$table, rtrim($s[0]) . "\n"];
    }

    return [
        'skip_from' => $skipFrom,
        'skip_to' => $skipTo,
        'tables' => $tables,
        'statements' => $statements,
    ];
}

/**
 * بيحط الفهارس و AUTO_INCREMENT جوه CREATE TABLE أثناء البث (حسب kody_dump_inline_plan).
 */
final class KodyDumpIndexInliner
{
    private const MAX_PENDING = 1048576;

    private array $plan;
    private bool $deferSecondary;
    private string $pending = '';
    /** @var array<string,true> */
    private array $applied = [];
    /** @var array<string,list<string>> */
    private array $deferred = [];

    /**
     * @param bool $deferSecondary الفهارس الثانوية تتضاف بعد البيانات (in-place) بدل ما تتحدّث مع كل INSERT
     */
    public function __construct(array $plan, bool $deferSecondary = true)
    {
        $this->plan = $plan;
        $this->deferSecondary = $deferSecondary;
    }

    public function transform(string $chunk): string
    {
        $data = $this->pending . $chunk;
        $this->pending = '';
        $out = '';
        $pos = 0;
        $startRe = '/^CREATE TABLE (?:IF NOT EXISTS )?`([^`]+)`\s*\(/m';
        while (preg_match($startRe, $data, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $start = (int) $m[0][1];
            $table = $m[1][0];
            if (!preg_match('/\n\)[^\n]*;[ \t]*\r?\n/', $data, $e, PREG_OFFSET_CAPTURE, $start)) {
                $out .= substr($data, $pos, $start - $pos);
                $tail = substr($data, $start);
                if (strlen($tail) > self::MAX_PENDING) {
                    // تعريف غريب: نبعته زي ما هو والجدول ياخد الـ ALTER الأصلي
                    return $out . $tail;
                }
                $this->pending = $tail;
                return $out;
            }
            $end = (int) $e[0][1] + strlen($e[0][0]);
            $out .= substr($data, $pos, $start - $pos);
            $out .= $this->rewrite($table, substr($data, $start, $end - $start));
            $pos = $end;
        }
        return $out . substr($data, $pos);
    }

    public function flushPending(): string
    {
        $p = $this->pending;
        $this->pending = '';
        return $p;
    }

    /**
     * الـ ALTER الأصلي للجداول اللي ملقيناش CREATE TABLE بتاعها أو مقدرناش نعدّله.
     */
    public function fallbackSql(): string
    {
        $sql = '';
        foreach ($this->plan['statements'] as [$table, $stmt]) {
            if (!isset($this->applied[$table])) {
                $sql .= $stmt;
            }
        }
        foreach ($this->deferred as $table => $keys) {
            $sql .= 'ALTER TABLE `' . $table . "`\n  ADD " . implode(",\n  ADD ", $keys) . ";\n";
        }
        return $sql;
    }

    public function appliedCount(): int
    {
        return count($this->applied);
    }

    private function rewrite(string $table, string $sql): string
    {
        $info = $this->plan['tables'][$table] ?? null;
        if ($info === null) {
            return $sql;
        }
        $lines = explode("\n", $sql);
        $close = null;
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (trim($lines[$i]) !== '' && $lines[$i][0] === ')') {
                $close = $i;
                break;
            }
        }
        if ($close === null || $close < 2) {
            return $sql;
        }

        foreach ($info['modify'] as $col => $def) {
            $hit = false;
            $colRe = '/^\s*`' . preg_quote($col, '/') . '`\s/';
            for ($i = 1; $i < $close; $i++) {
                if (preg_match($colRe, $lines[$i])) {
                    $comma = substr(rtrim($lines[$i]), -1) === ',' ? ',' : '';
                    $lines[$i] = '  `' . $col . '` ' . $def . $comma;
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                return $sql;
            }
        }

        $keys = $info['keys'];
        $later = [];
        if ($this->deferSecondary) {
            $primary = array_values(array_filter($keys, static function ($k) {
                return stripos($k, 'PRIMARY KEY') === 0;
            }));
            // عمود AUTO_INCREMENT لازم يكون عليه مفتاح وقت الإنشاء
            $hasAutoInc = false;
            foreach ($info['modify'] as $def) {
                if (stripos($def, 'AUTO_INCREMENT') !== false) {
                    $hasAutoInc = true;
                }
            }
            if ($primary !== [] || !$hasAutoInc) {
                $later = array_values(array_diff($keys, $primary));
                $keys = $primary;
            }
        }

        if ($keys !== []) {
            $info['keys'] = $keys;
            $last = $close - 1;
            $lines[$last] = rtrim($lines[$last]);
            if (substr($lines[$last], -1) !== ',') {
                $lines[$last] .= ',';
            }
            $keyLines = [];
            $n = count($info['keys']);
            foreach ($info['keys'] as $k => $def) {
                $keyLines[] = '  ' . $def . ($k < $n - 1 ? ',' : '');
            }
            array_splice($lines, $close, 0, $keyLines);
            $close += $n;
        }

        if ($info['auto_increment'] !== null) {
            $lines[$close] = preg_replace('/;\s*$/', ' AUTO_INCREMENT=' . $info['auto_increment'] . ';', rtrim($lines[$close])) ?? $lines[$close];
        }

        $this->applied[$table] = true;
        if ($later !== []) {
            $this->deferred[$table] = $later;
        }
        return implode("\n", $lines);
    }
}

/**
 * يكبّر إعدادات InnoDB مؤقتاً أثناء الاستعادة (إعدادات XAMPP الافتراضية: buffer pool 16MB).
 * بيرجع القيم الأصلية عشان kody_restore_untune_server ترجّعها.
 *
 * @return array{original:array<string,int>,applied:array<string,int>,notes:list<string>}
 */
function kody_restore_tune_server(mysqli $admin): array
{
    $targets = [
        'innodb_buffer_pool_size' => 1024 * 1024 * 1024,
        'innodb_flush_log_at_trx_commit' => 2,
        'innodb_io_capacity' => 2000,
    ];
    $out = ['original' => [], 'applied' => [], 'notes' => []];
    foreach ($targets as $var => $target) {
        $res = @$admin->query('SELECT @@GLOBAL.' . $var);
        if (!$res) {
            continue;
        }
        $cur = (int) ($res->fetch_row()[0] ?? 0);
        $res->free();
        $needs = $var === 'innodb_flush_log_at_trx_commit' ? $cur === 1 : $cur < $target;
        if (!$needs) {
            continue;
        }
        if (@$admin->query('SET GLOBAL ' . $var . ' = ' . (int) $target)) {
            $out['original'][$var] = $cur;
            $out['applied'][$var] = $target;
        } else {
            $out['notes'][] = $var . ': ' . $admin->error;
        }
    }

    // تكبير الـ buffer pool بيتم في الخلفية؛ نستنى يخلص قبل الاستيراد
    if (isset($out['applied']['innodb_buffer_pool_size'])) {
        $deadline = microtime(true) + 15;
        while (microtime(true) < $deadline) {
            $res = @$admin->query("SHOW STATUS LIKE 'Innodb_buffer_pool_resize_status'");
            $st = $res ? (string) ($res->fetch_row()[1] ?? '') : '';
            if ($st === '' || stripos($st, 'Completed') !== false) {
                break;
            }
            usleep(200000);
        }
    }
    return $out;
}

function kody_restore_untune_server(mysqli $admin, array $tuned): void
{
    foreach ($tuned['original'] ?? [] as $var => $val) {
        @$admin->query('SET GLOBAL ' . $var . ' = ' . (int) $val);
    }
}

/**
 * نص تقرير أوقات الاستعادة: الخطوات الكبيرة + أقسام الاستيراد + أبطأ الجداول.
 *
 * @param list<array{label:string,seconds:float,note?:string}> $outer
 * @param array{sections?:list<array>,top?:list<array>}|null $import
 */
function kody_restore_format_timing(array $outer, ?array $import, float $totalSeconds): string
{
    $fmt = static function (float $s): string {
        return number_format($s, 2) . ' ث';
    };
    $lines = ['⏱ تفاصيل الوقت لكل خطوة:'];
    $n = 0;
    foreach ($outer as $step) {
        $n++;
        $note = !empty($step['note']) ? ' — ' . $step['note'] : '';
        $pct = $totalSeconds > 0 ? ' (' . (int) round($step['seconds'] / $totalSeconds * 100) . '%)' : '';
        $lines[] = $n . ') ' . $step['label'] . ': ' . $fmt((float) $step['seconds']) . $pct . $note;
    }

    if (!empty($import['sections'])) {
        $lines[] = '';
        $lines[] = 'أقسام الاستيراد:';
        foreach ($import['sections'] as $s) {
            $lines[] = '  • ' . $s['label'] . ': ' . $fmt((float) $s['seconds'])
                . ($s['bytes'] > 0 ? ' — ' . kody_format_bytes((int) $s['bytes']) : '');
        }
    }
    if (!empty($import['top'])) {
        $lines[] = '';
        $lines[] = 'أبطأ الخطوات (عنق الزجاجة):';
        foreach ($import['top'] as $s) {
            $lines[] = '  • ' . $s['label'] . ': ' . $fmt((float) $s['seconds'])
                . ($s['bytes'] > 0 ? ' — ' . kody_format_bytes((int) $s['bytes']) : '');
        }
    }
    $lines[] = '';
    $lines[] = 'الإجمالي: ' . $fmt($totalSeconds);
    return implode("\n", $lines);
}

/**
 * يهوّن دامب phpMyAdmin أثناء البث: يشيل START TRANSACTION ومعرّفات DEFINER.
 */
function kody_mysql_cli_speed_transform(string $chunk): string
{
    // معاملة واحدة على 80MB بتبطّئ InnoDB جداً
    // السطر اللي في أول العمود بس؛ جوه الإجراءات المخزنة لازم يفضل زي ما هو
    $chunk = preg_replace('/^START TRANSACTION;[ \t]*(?=\r?$)/mi', '', $chunk) ?? $chunk;
    $chunk = preg_replace('/\bCREATE\s+DEFINER=`[^`]+`@`[^`]+`\s+/i', 'CREATE ', $chunk) ?? $chunk;
    $chunk = preg_replace('/\bDEFINER=`[^`]+`@`[^`]+`\s*/i', '', $chunk) ?? $chunk;
    return $chunk;
}

/**
 * استيراد ملف SQL بسرعة عبر mysql مع تتبّع التقدّم (بايتات الملف).
 *
 * @param callable|null $onProgress function(array $p): void
 * @return array{success:bool,message:string,seconds:float,method:string}
 */
function kody_mysql_cli_import(string $dbname, string $sqlFile, ?callable $onProgress = null): array
{
    $started = microtime(true);
    $total = is_file($sqlFile) ? (int) filesize($sqlFile) : 0;
    if ($total <= 0) {
        return [
            'success' => false,
            'message' => 'ملف SQL غير موجود أو فارغ',
            'seconds' => 0.0,
            'method' => 'mysql_cli',
        ];
    }

    $emit = static function (array $p) use ($onProgress, $total, $started): void {
        if ($onProgress === null) {
            return;
        }
        $p['total_bytes'] = $total;
        $p['elapsed'] = round(microtime(true) - $started, 2);
        $onProgress($p);
    };

    try {
        $creds = kody_backup_db_credentials($dbname);
        $mysql = kody_resolve_mysql_client_path();

        $init = 'SET SESSION FOREIGN_KEY_CHECKS=0;'
            . 'SET SESSION UNIQUE_CHECKS=0;'
            . 'SET SESSION sql_notes=0;';
        $cmd = [
            $mysql,
            '--host=' . $creds['host'],
            '--port=' . (string) $creds['port'],
            '--user=' . $creds['user'],
            '--default-character-set=utf8mb4',
            '--max_allowed_packet=1G',
            '--net_buffer_length=16M',
            '--init-command=' . $init,
            '--force',
            $creds['name'],
        ];

        $envExtra = [];
        if ($creds['pass'] !== '') {
            $envExtra['MYSQL_PWD'] = $creds['pass'];
        }
        $env = kody_backup_child_env($envExtra);

        // مخرجات mysql على ملفات مش pipes: قراءة pipe على ويندوز بتقفل وmysql يفضل مستني stdin
        $outFile = tempnam(sys_get_temp_dir(), 'kody_imp_out_');
        $errFile = tempnam(sys_get_temp_dir(), 'kody_imp_err_');
        $pipes = [];
        $process = @proc_open($cmd, [
            0 => ['pipe', 'r'],
            1 => ['file', $outFile, 'w'],
            2 => ['file', $errFile, 'w'],
        ], $pipes, null, $env, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            @unlink($outFile);
            @unlink($errFile);
            throw new RuntimeException('تعذر تشغيل mysql client');
        }

        stream_set_blocking($pipes[0], true);

        $in = fopen($sqlFile, 'rb');
        if ($in === false) {
            fclose($pipes[0]);
            proc_close($process);
            @unlink($outFile);
            @unlink($errFile);
            throw new RuntimeException('تعذر فتح ملف SQL للقراءة');
        }

        // مقدمة تسريع قبل محتوى الدامب
        $preface = "SET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET sql_notes=0;\n";
        fwrite($pipes[0], $preface);

        $read = 0;
        $inlined = 0;
        $brokenAt = null;
        $lastEmit = 0.0;
        $chunkSize = 1024 * 1024;
        $tracker = new KodyRestoreStepTracker();

        $emitImport = static function (bool $force = false) use (&$lastEmit, &$read, $total, $tracker, $emit): void {
            $now = microtime(true);
            if (!$force && ($now - $lastEmit) < 0.25) {
                return;
            }
            $lastEmit = $now;
            $pctFile = $total > 0 ? ($read / $total) : 1;
            // الاستيراد من 5% إلى 92%
            $emit([
                'phase' => 'import',
                'phase_label' => 'جاري استيراد البيانات',
                'percent' => min(92, 5 + (int) floor($pctFile * 87)),
                'bytes_done' => $read,
                'bytes_left' => max(0, $total - $read),
                'current_step' => $tracker->currentLabel(),
                'current_section' => $tracker->currentSectionLabel(),
                'current_seconds' => $tracker->currentSeconds(),
                'steps_recent' => $tracker->recent(8),
                'sections' => $tracker->sections(),
            ]);
        };

        $write = static function (string $data) use (&$pipes): void {
            $len = strlen($data);
            $off = 0;
            while ($off < $len) {
                @set_time_limit(0);
                $w = @fwrite($pipes[0], substr($data, $off, 65536));
                if ($w === false || $w === 0) {
                    throw new KodyMysqlPipeClosed('انقطع الاتصال بـ mysql أثناء الاستيراد');
                }
                $off += $w;
            }
        };

        $tracker->onSwitch(static function () use ($emitImport): void {
            $emitImport(true);
        });
        $emitImport(true);

        $plan = kody_dump_inline_plan($sqlFile);
        $inliner = $plan !== null ? new KodyDumpIndexInliner($plan) : null;
        $skipFrom = $plan['skip_from'] ?? PHP_INT_MAX;

        while (!feof($in)) {
            @set_time_limit(0);
            $pos = (int) ftell($in);
            if ($inliner !== null && $pos >= $skipFrom) {
                // وصلنا لقسم الفهارس/AUTO_INCREMENT اللي اتحط جوه CREATE TABLE
                $extra = $inliner->flushPending() . $inliner->fallbackSql();
                try {
                    if ($extra !== '') {
                        $tracker->feed($extra, $write);
                    }
                } catch (KodyMysqlPipeClosed $e) {
                    $brokenAt = $tracker->currentLabel();
                    break;
                }
                fseek($in, $plan['skip_to']);
                $read = $plan['skip_to'];
                $inlined = $inliner->appliedCount();
                $inliner = null;
                continue;
            }
            $want = $inliner !== null ? min($chunkSize, $skipFrom - $pos) : $chunkSize;
            $chunk = fread($in, $want);
            if ($chunk === false || $chunk === '') {
                break;
            }
            // نكمّل لآخر السطر عشان علامات الجداول متتقسمش بين قطعتين
            if (!feof($in) && substr($chunk, -1) !== "\n" && ($inliner === null || ftell($in) < $skipFrom)) {
                $rest = fgets($in);
                if ($rest !== false) {
                    $chunk .= $rest;
                }
            }
            $read += strlen($chunk);
            $chunk = kody_mysql_cli_speed_transform($chunk);
            if ($inliner !== null) {
                $chunk = $inliner->transform($chunk);
            }
            try {
                $tracker->feed($chunk, $write);
            } catch (KodyMysqlPipeClosed $e) {
                $brokenAt = $tracker->currentLabel();
                break;
            }
            $emitImport();
        }
        if ($inliner !== null && $brokenAt === null) {
            // الملف خلص قبل قسم الفهارس (مش متوقع) — نبعت أي حاجة متعلقة
            try {
                $tracker->feed($inliner->flushPending() . $inliner->fallbackSql(), $write);
            } catch (KodyMysqlPipeClosed $e) {
                $brokenAt = $tracker->currentLabel();
            }
        }
        fclose($in);
        @fclose($pipes[0]);
        $emitImport(true);

        $exitCode = -1;
        while (true) {
            @set_time_limit(0);
            $status = proc_get_status($process);
            if (!$status['running']) {
                $exitCode = (int) $status['exitcode'];
                break;
            }
            $emitImport();
            usleep(30000);
        }
        $closeCode = proc_close($process);
        if ($exitCode === -1) {
            $exitCode = $closeCode;
        }
        $stdout = (string) @file_get_contents($outFile);
        $stderr = (string) @file_get_contents($errFile);
        @unlink($outFile);
        @unlink($errFile);
        $tracker->finish();
        $report = $tracker->report();

        $detail = trim($stderr . ($stdout !== '' ? "\n" . trim($stdout) : ''));
        if ($creds['pass'] !== '') {
            $detail = str_replace($creds['pass'], '***', $detail);
        }
        $seconds = round(microtime(true) - $started, 3);

        if ($brokenAt !== null || $exitCode !== 0) {
            $why = $detail !== '' ? $detail : ('exit ' . $exitCode);
            if ($brokenAt !== null) {
                $why = 'برنامج mysql اتقفل أثناء: ' . $brokenAt
                    . ' (بعد ' . kody_format_bytes($read) . ' من ' . kody_format_bytes($total) . ', exit ' . $exitCode . ')'
                    . ($detail !== '' ? "\n" . $detail : "\nمفيش رسالة خطأ من mysql — غالباً اتقفل من برّه أو السيرفر وقع");
            }
            return [
                'success' => false,
                'message' => 'فشل استيراد mysql: ' . $why,
                'seconds' => $seconds,
                'method' => 'mysql_cli',
                'steps' => $report,
            ];
        }

        $emit([
            'phase' => 'import_done',
            'phase_label' => 'اكتمل الاستيراد',
            'percent' => 93,
            'bytes_done' => $total,
            'bytes_left' => 0,
            'steps_recent' => $tracker->recent(8),
            'sections' => $report['sections'],
        ]);

        return [
            'success' => true,
            'message' => sprintf('تم الاستيراد عبر mysql خلال %.2f ث', $seconds),
            'seconds' => $seconds,
            'method' => 'mysql_cli',
            'steps' => $report,
            'inlined_tables' => $inlined,
            // مع --force الأخطاء مبتوقفش الاستيراد، فلازم تظهر للمستخدم
            'warnings' => $detail,
        ];
    } catch (Throwable $e) {
        return [
            'success' => false,
            'message' => $e->getMessage(),
            'seconds' => round(microtime(true) - $started, 3),
            'method' => 'mysql_cli',
        ];
    }
}

/**
 * قائمة ملفات .sql داخل مجلد النسخ الاحتياطية.
 *
 * @return list<array{name:string,path:string,size:int,size_human:string,mtime:int,mtime_label:string}>
 */
function kody_list_backup_files(mysqli $conn): array
{
    $dir = kody_backup_directory($conn);
    $files = glob($dir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    $out = [];
    foreach ($files as $path) {
        if (!is_file($path)) {
            continue;
        }
        $size = (int) filesize($path);
        $mtime = (int) filemtime($path);
        $out[] = [
            'name' => basename($path),
            'path' => $path,
            'size' => $size,
            'size_human' => kody_format_bytes($size),
            'mtime' => $mtime,
            'mtime_label' => date('Y-m-d H:i', $mtime),
        ];
    }
    usort($out, static function ($a, $b) {
        return ($b['mtime'] <=> $a['mtime']);
    });
    return $out;
}

/**
 * يحوّل اسم ملف فقط إلى مسار آمن داخل مجلد النسخ (يمنع path traversal).
 */
function kody_resolve_backup_file(mysqli $conn, string $basename): string
{
    $basename = basename(str_replace(["\0", '\\', '/'], '', $basename));
    if ($basename === '' || !preg_match('/^[\p{L}\p{N}._-]+\.sql$/iu', $basename)) {
        throw new RuntimeException('اسم ملف النسخة غير صالح');
    }
    $dir = realpath(kody_backup_directory($conn));
    if ($dir === false) {
        throw new RuntimeException('مجلد النسخ الاحتياطية غير موجود');
    }
    $full = realpath($dir . DIRECTORY_SEPARATOR . $basename);
    if ($full === false || !is_file($full)) {
        throw new RuntimeException('ملف النسخة غير موجود في مجلد النسخ');
    }
    $dirNorm = strtolower(rtrim(str_replace('\\', '/', $dir), '/'));
    $fullNorm = strtolower(str_replace('\\', '/', $full));
    if (!str_starts_with($fullNorm, $dirNorm . '/')) {
        throw new RuntimeException('مسار الملف خارج مجلد النسخ المسموح');
    }
    return $full;
}

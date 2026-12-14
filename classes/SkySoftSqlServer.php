<?php
/**
 * اتصال SQL Server لصفحة Sky Soft.
 * بيجرّب sqlsrv ثم pdo_sqlsrv ثم pdo_odbc، ولو مش متاحين يستخدم sqlcmd على ويندوز.
 */
final class SkySoftSqlServer
{
    public static function defaults(): array
    {
        return [
            'server_name'   => '',
            'port'          => '',
            'database_name' => '',
            'auth_type'     => 'windows',
            'username'      => '',
            'password'      => '',
            'has_password'  => false,
            'last_ok_at'    => null,
            'last_message'  => '',
        ];
    }

    public static function tableReady(mysqli $conn): bool
    {
        $res = $conn->query("SHOW TABLES LIKE 'sky_soft_connection'");
        return $res instanceof mysqli_result && $res->num_rows > 0;
    }

    public static function load(mysqli $conn): array
    {
        $cfg = self::defaults();
        if (!self::tableReady($conn)) {
            return $cfg;
        }
        $res = $conn->query('SELECT server_name, port, database_name, auth_type, username, password, last_ok_at, last_message FROM sky_soft_connection WHERE id = 1 LIMIT 1');
        $row = $res ? $res->fetch_assoc() : null;
        if (!$row) {
            return $cfg;
        }
        $cfg['server_name'] = (string) ($row['server_name'] ?? '');
        $port = (int) ($row['port'] ?? 0);
        $cfg['port'] = $port > 0 ? (string) $port : '';
        $cfg['database_name'] = (string) ($row['database_name'] ?? '');
        $cfg['auth_type'] = ((string) ($row['auth_type'] ?? 'windows')) === 'sql' ? 'sql' : 'windows';
        $cfg['username'] = (string) ($row['username'] ?? '');
        $cfg['password'] = (string) ($row['password'] ?? '');
        $cfg['has_password'] = $cfg['password'] !== '';
        $cfg['last_ok_at'] = $row['last_ok_at'] ?? null;
        $cfg['last_message'] = (string) ($row['last_message'] ?? '');
        return $cfg;
    }

    public static function save(mysqli $conn, array $cfg, int $userId, bool $ok, string $message): void
    {
        if (!self::tableReady($conn)) {
            throw new RuntimeException('جدول اتصال Sky Soft مش موجود. شغّل تحديث قاعدة البيانات.');
        }
        $server = (string) $cfg['server_name'];
        $port = (int) ($cfg['port'] !== '' ? $cfg['port'] : 0);
        $db = (string) $cfg['database_name'];
        $auth = $cfg['auth_type'] === 'sql' ? 'sql' : 'windows';
        $user = (string) $cfg['username'];
        $pass = (string) $cfg['password'];
        $msg = mb_substr($message, 0, 500);

        $stmt = $conn->prepare(
            'INSERT INTO sky_soft_connection
                (id, server_name, port, database_name, auth_type, username, password, last_message, updated_at, updated_by)
             VALUES (1, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE
                server_name = VALUES(server_name),
                port = VALUES(port),
                database_name = VALUES(database_name),
                auth_type = VALUES(auth_type),
                username = VALUES(username),
                password = VALUES(password),
                last_message = VALUES(last_message),
                updated_at = VALUES(updated_at),
                updated_by = VALUES(updated_by)'
        );
        $stmt->bind_param('sisssssi', $server, $port, $db, $auth, $user, $pass, $msg, $userId);
        $stmt->execute();
        $stmt->close();

        if ($ok) {
            $conn->query('UPDATE sky_soft_connection SET last_ok_at = NOW() WHERE id = 1');
        }
    }

    /** @return array{server_name:string,port:string,database_name:string,auth_type:string,username:string,password:string} */
    public static function normalize(array $input, array $saved = []): array
    {
        $server = trim((string) ($input['server_name'] ?? ''));
        $port = trim((string) ($input['port'] ?? ''));
        $db = trim((string) ($input['database_name'] ?? ''));
        $auth = ((string) ($input['auth_type'] ?? 'windows')) === 'sql' ? 'sql' : 'windows';
        $user = trim((string) ($input['username'] ?? ''));
        $pass = (string) ($input['password'] ?? '');

        if ($server === '') {
            throw new InvalidArgumentException('اكتب اسم السيرفر');
        }
        if (!preg_match('/^[A-Za-z0-9._\\\\,-]+$/', $server)) {
            throw new InvalidArgumentException('اسم السيرفر فيه حروف غير مسموحة');
        }
        if ($port !== '' && (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535)) {
            throw new InvalidArgumentException('المنفذ لازم يكون رقم بين 1 و 65535');
        }
        if ($db === '') {
            throw new InvalidArgumentException('اكتب اسم قاعدة البيانات');
        }
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $db)) {
            throw new InvalidArgumentException('اسم قاعدة البيانات فيه حروف غير مسموحة');
        }
        if ($auth === 'sql') {
            if ($user === '') {
                throw new InvalidArgumentException('اكتب اسم مستخدم SQL Server');
            }
            if (!preg_match('/^[A-Za-z0-9._@\\\\-]+$/', $user)) {
                throw new InvalidArgumentException('اسم المستخدم فيه حروف غير مسموحة');
            }
            if ($pass === '' && !empty($saved['password'])) {
                $pass = (string) $saved['password'];
            }
            if ($pass === '') {
                throw new InvalidArgumentException('اكتب كلمة مرور SQL Server');
            }
        } else {
            $user = '';
            $pass = '';
        }

        return [
            'server_name'   => $server,
            'port'          => $port,
            'database_name' => $db,
            'auth_type'     => $auth,
            'username'      => $user,
            'password'      => $pass,
        ];
    }

    public static function target(array $cfg): string
    {
        $server = (string) $cfg['server_name'];
        $port = (string) $cfg['port'];
        if ($port !== '' && !str_contains($server, ',')) {
            $server .= ',' . $port;
        }
        return $server;
    }

    /**
     * قراءة صفوف من قاعدة Sky Soft. الأعمدة لازم تكون أسماء لاتينية بسيطة.
     * sqlcmd بيتقدّم على pdo_odbc لأن الأخير بيرجّع العربي علامات استفهام.
     *
     * @param list<string> $columns
     * @return list<array<string,string>>
     */
    public static function select(array $cfg, string $sql, array $columns): array
    {
        $sql = trim($sql);
        if ($sql === '' || !preg_match('/^SELECT\b/i', $sql)) {
            throw new InvalidArgumentException('استعلام Sky Soft غير صالح');
        }
        if ($columns === []) {
            throw new InvalidArgumentException('أعمدة الاستعلام ناقصة');
        }
        foreach ($columns as $column) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
                throw new InvalidArgumentException('اسم عمود غير صالح');
            }
        }

        $target = self::target($cfg);
        $errors = [];

        if (function_exists('sqlsrv_connect')) {
            try {
                return self::selectSqlsrv($cfg, $target, $sql, $columns);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
                if (self::isAuthFailure($e->getMessage())) {
                    throw new RuntimeException(self::friendlyError($e->getMessage()));
                }
            }
        }

        if (self::sqlcmdPath() !== null) {
            try {
                return self::selectSqlcmd($cfg, $target, $sql, $columns);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
                if (self::isAuthFailure($e->getMessage())) {
                    throw new RuntimeException(self::friendlyError($e->getMessage()));
                }
            }
        }

        if (extension_loaded('pdo_sqlsrv') || extension_loaded('pdo_odbc')) {
            try {
                return self::selectPdo($cfg, $target, $sql, $columns);
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
                if (self::isAuthFailure($e->getMessage())) {
                    throw new RuntimeException(self::friendlyError($e->getMessage()));
                }
            }
        }

        $last = $errors !== [] ? $errors[count($errors) - 1] : 'مفيش طريقة قراءة من SQL Server';
        throw new RuntimeException(self::friendlyError($last));
    }

    public static function availableDrivers(): array
    {
        $drivers = [];
        if (function_exists('sqlsrv_connect')) {
            $drivers[] = 'sqlsrv';
        }
        if (extension_loaded('pdo_sqlsrv')) {
            $drivers[] = 'pdo_sqlsrv';
        }
        if (extension_loaded('pdo_odbc')) {
            $drivers[] = 'pdo_odbc';
        }
        if (self::sqlcmdPath() !== null) {
            $drivers[] = 'sqlcmd';
        }
        return $drivers;
    }

    /**
     * @return array{ok:bool,message:string,driver?:string,server?:string,database?:string,version?:string,table_count?:int,tables?:list<string>}
     */
    public static function test(array $cfg): array
    {
        $target = self::target($cfg);
        $errors = [];

        if (function_exists('sqlsrv_connect')) {
            $result = self::testSqlsrv($cfg, $target);
            if (!empty($result['ok'])) {
                return $result;
            }
            $errors[] = $result['message'];
            if (self::isAuthFailure($result['message'])) {
                return self::failedResult($cfg, $result['message']);
            }
        }

        if (extension_loaded('pdo_sqlsrv') || extension_loaded('pdo_odbc')) {
            $result = self::testPdo($cfg, $target);
            if (!empty($result['ok'])) {
                return $result;
            }
            $errors[] = $result['message'];
            if (self::isAuthFailure($result['message'])) {
                return self::failedResult($cfg, $result['message']);
            }
        }

        if (self::sqlcmdPath() !== null) {
            $result = self::testSqlcmd($cfg, $target);
            if (!empty($result['ok'])) {
                return $result;
            }
            $errors[] = $result['message'];
            if (self::isAuthFailure($result['message'])) {
                return self::failedResult($cfg, $result['message']);
            }
        }

        if ($errors === []) {
            return [
                'ok' => false,
                'message' => 'مفيش طريقة اتصال بـ SQL Server على السيرفر. فعّل pdo_odbc أو ثبّت أدوات SQL Server.',
            ];
        }

        return self::failedResult($cfg, $errors[count($errors) - 1]);
    }

    /** @return array{ok:false,message:string} */
    private static function failedResult(array $cfg, string $message): array
    {
        $hint = self::missingDatabaseHint($cfg);
        return [
            'ok' => false,
            'message' => $hint ?? $message,
        ];
    }

    /** لو الدخول فشل بسبب اسم قاعدة غلط، نوضّح ده بدل رسالة تسجيل الدخول */
    private static function missingDatabaseHint(array $cfg): ?string
    {
        $wanted = (string) $cfg['database_name'];
        if (strcasecmp($wanted, 'master') === 0) {
            return null;
        }
        $probe = $cfg;
        $probe['database_name'] = 'master';
        $ok = self::test($probe);
        if (empty($ok['ok'])) {
            return null;
        }
        $exists = self::databaseExists($probe, $wanted);
        if ($exists === false) {
            return 'السيرفر متصل، لكن قاعدة البيانات "' . $wanted . '" مش موجودة.';
        }
        if ($exists === true) {
            return 'قاعدة البيانات موجودة، لكن الحساب الحالي مالوش صلاحية يفتحها.';
        }
        return null;
    }

    private static function databaseExists(array $cfg, string $dbName): ?bool
    {
        $target = self::target($cfg);
        $safe = str_replace("'", "''", $dbName);
        $sql = "SELECT CASE WHEN DB_ID(N'" . $safe . "') IS NULL THEN 0 ELSE 1 END AS db_exists";

        if (extension_loaded('pdo_odbc') || extension_loaded('pdo_sqlsrv')) {
            foreach (self::pdoDsnList($cfg, $target) as $dsn) {
                try {
                    if ($cfg['auth_type'] === 'sql') {
                        $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    } else {
                        $pdo = new PDO($dsn, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    }
                    $val = $pdo->query($sql)->fetchColumn();
                    return ((int) $val) === 1;
                } catch (Throwable $e) {
                    continue;
                }
            }
        }

        $bin = self::sqlcmdPath();
        if ($bin === null) {
            return null;
        }
        $sqlFile = tempnam(sys_get_temp_dir(), 'kody_sky_');
        if ($sqlFile === false || file_put_contents($sqlFile, "SET NOCOUNT ON;\r\n" . $sql . "\r\n") === false) {
            return null;
        }
        $cmd = [$bin, '-S', $target, '-d', 'master', '-l', '8', '-W', '-h', '-1', '-i', $sqlFile];
        if ($cfg['auth_type'] === 'windows') {
            $cmd[] = '-E';
        } else {
            $cmd[] = '-U';
            $cmd[] = $cfg['username'];
        }
        $env = self::processEnv();
        if ($cfg['auth_type'] === 'sql') {
            $env['SQLCMDPASSWORD'] = $cfg['password'];
        }
        $run = self::runSqlcmd($cmd, $env);
        @unlink($sqlFile);
        if ($run === null) {
            return null;
        }
        $stdout = trim($run['stdout']);
        if ($stdout === '0' || $stdout === '1') {
            return $stdout === '1';
        }
        return null;
    }

    private static function isAuthFailure(string $message): bool
    {
        $m = mb_strtolower($message);
        return str_contains($m, 'login failed')
            || str_contains($m, 'فشل تسجيل الدخول')
            || str_contains($m, '18456');
    }

    private static function testSqlsrv(array $cfg, string $target): array
    {
        $info = [
            'Database' => $cfg['database_name'],
            'CharacterSet' => 'UTF-8',
            'LoginTimeout' => 8,
            'TrustServerCertificate' => true,
        ];
        if ($cfg['auth_type'] === 'sql') {
            $info['UID'] = $cfg['username'];
            $info['PWD'] = $cfg['password'];
        }
        $conn = @sqlsrv_connect($target, $info);
        if ($conn === false) {
            return ['ok' => false, 'message' => self::sqlsrvError()];
        }
        try {
            $infoRow = self::sqlsrvFetch($conn, 'SELECT @@SERVERNAME AS server_name, DB_NAME() AS database_name, @@VERSION AS version_text');
            $countRow = self::sqlsrvFetch($conn, 'SELECT COUNT(*) AS table_count FROM sys.tables WHERE is_ms_shipped = 0');
            $tables = [];
            $stmt = sqlsrv_query($conn, 'SELECT TOP 40 name FROM sys.tables WHERE is_ms_shipped = 0 ORDER BY name');
            if ($stmt) {
                while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                    $tables[] = (string) $row['name'];
                }
                sqlsrv_free_stmt($stmt);
            }
            sqlsrv_close($conn);
            return self::successPayload('sqlsrv', $infoRow, (int) ($countRow['table_count'] ?? 0), $tables);
        } catch (Throwable $e) {
            sqlsrv_close($conn);
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    private static function sqlsrvFetch($conn, string $sql): array
    {
        $stmt = sqlsrv_query($conn, $sql);
        if ($stmt === false) {
            throw new RuntimeException(self::sqlsrvError());
        }
        $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC) ?: [];
        sqlsrv_free_stmt($stmt);
        return $row;
    }

    private static function sqlsrvError(): string
    {
        $errors = sqlsrv_errors(SQLSRV_ERR_ERRORS);
        if (!is_array($errors) || $errors === []) {
            return 'فشل الاتصال بـ SQL Server';
        }
        $parts = [];
        foreach ($errors as $err) {
            $parts[] = trim((string) ($err['message'] ?? ''));
        }
        return implode(' ', array_filter($parts)) ?: 'فشل الاتصال بـ SQL Server';
    }

    private static function testPdo(array $cfg, string $target): array
    {
        $last = 'فشل الاتصال بـ SQL Server';
        foreach (self::pdoDsnList($cfg, $target) as $driver => $dsn) {
            try {
                if ($cfg['auth_type'] === 'sql') {
                    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 8,
                    ]);
                } else {
                    $pdo = new PDO($dsn, '', '', [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 8,
                    ]);
                }
                $infoRow = $pdo->query('SELECT @@SERVERNAME AS server_name, DB_NAME() AS database_name, @@VERSION AS version_text')->fetch(PDO::FETCH_ASSOC) ?: [];
                $count = (int) $pdo->query('SELECT COUNT(*) FROM sys.tables WHERE is_ms_shipped = 0')->fetchColumn();
                $tables = $pdo->query('SELECT TOP 40 name FROM sys.tables WHERE is_ms_shipped = 0 ORDER BY name')->fetchAll(PDO::FETCH_COLUMN) ?: [];
                $pdo = null;
                return self::successPayload($driver, $infoRow, $count, array_map('strval', $tables));
            } catch (Throwable $e) {
                $last = $e->getMessage();
                if (self::isAuthFailure($last)) {
                    return ['ok' => false, 'message' => self::friendlyError($last)];
                }
            }
        }
        return ['ok' => false, 'message' => self::friendlyError($last)];
    }

    /** @return array<string,string> */
    private static function pdoDsnList(array $cfg, string $target): array
    {
        $list = [];
        $db = $cfg['database_name'];
        if (extension_loaded('pdo_sqlsrv')) {
            $dsn = 'sqlsrv:Server=' . $target . ';Database=' . $db . ';TrustServerCertificate=1;LoginTimeout=8';
            if ($cfg['auth_type'] === 'windows') {
                $dsn .= ';Authentication=ActiveDirectoryIntegrated';
            }
            $list['pdo_sqlsrv'] = $dsn;
        }
        if (extension_loaded('pdo_odbc')) {
            foreach (self::odbcDrivers() as $odbc) {
                $dsn = 'odbc:Driver={' . $odbc . '};Server=' . $target . ';Database=' . $db . ';TrustServerCertificate=yes;';
                if ($cfg['auth_type'] === 'windows') {
                    $dsn .= 'Trusted_Connection=Yes;';
                }
                $list['pdo_odbc:' . $odbc] = $dsn;
            }
        }
        return $list;
    }

    /** @return list<string> */
    private static function odbcDrivers(): array
    {
        return [
            'ODBC Driver 18 for SQL Server',
            'ODBC Driver 17 for SQL Server',
            'ODBC Driver 13 for SQL Server',
            'ODBC Driver 11 for SQL Server',
            'SQL Server Native Client 11.0',
            'SQL Server',
        ];
    }

    private static function testSqlcmd(array $cfg, string $target): array
    {
        $bin = self::sqlcmdPath();
        if ($bin === null) {
            return ['ok' => false, 'message' => 'أداة sqlcmd مش موجودة'];
        }

        $sql = "SET NOCOUNT ON;\r\n"
            . "SELECT 'KODY_SERVER=' + CONVERT(varchar(200), @@SERVERNAME);\r\n"
            . "SELECT 'KODY_DB=' + CONVERT(varchar(128), DB_NAME());\r\n"
            . "SELECT 'KODY_VER=' + REPLACE(REPLACE(CONVERT(varchar(400), @@VERSION), CHAR(13), ' '), CHAR(10), ' ');\r\n"
            . "SELECT 'KODY_COUNT=' + CONVERT(varchar(20), COUNT(*)) FROM sys.tables WHERE is_ms_shipped = 0;\r\n"
            . "SELECT 'KODY_TABLE=' + name FROM sys.tables WHERE is_ms_shipped = 0 ORDER BY name;\r\n";
        $sqlFile = tempnam(sys_get_temp_dir(), 'kody_sky_');
        if ($sqlFile === false || file_put_contents($sqlFile, $sql) === false) {
            return ['ok' => false, 'message' => 'تعذّر تجهيز استعلام الاتصال'];
        }

        $cmd = [
            $bin,
            '-S', $target,
            '-d', $cfg['database_name'],
            '-l', '8',
            '-W',
            '-h', '-1',
            '-i', $sqlFile,
        ];
        if ($cfg['auth_type'] === 'windows') {
            $cmd[] = '-E';
        } else {
            $cmd[] = '-U';
            $cmd[] = $cfg['username'];
        }

        $env = self::processEnv();
        if ($cfg['auth_type'] === 'sql') {
            $env['SQLCMDPASSWORD'] = $cfg['password'];
        }

        $run = self::runSqlcmd($cmd, $env, 20);
        @unlink($sqlFile);
        if ($run === null) {
            return ['ok' => false, 'message' => 'تعذّر تشغيل sqlcmd'];
        }
        $code = $run['code'];
        $out = trim($run['stdout']);
        $err = trim($run['stderr']);
        if ($code !== 0 || ($out === '' && $err !== '')) {
            $msg = $err !== '' ? $err : ($out !== '' ? $out : 'فشل الاتصال بـ SQL Server');
            return ['ok' => false, 'message' => self::friendlyError($msg)];
        }

        $info = ['server_name' => '', 'database_name' => '', 'version_text' => ''];
        $count = 0;
        $tables = [];
        foreach (self::splitLines($out) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, 'Msg ')) {
                continue;
            }
            if (str_starts_with($line, 'KODY_SERVER=')) {
                $info['server_name'] = substr($line, 12);
            } elseif (str_starts_with($line, 'KODY_DB=')) {
                $info['database_name'] = substr($line, 8);
            } elseif (str_starts_with($line, 'KODY_VER=')) {
                $info['version_text'] = substr($line, 9);
            } elseif (str_starts_with($line, 'KODY_COUNT=')) {
                $count = (int) substr($line, 11);
            } elseif (str_starts_with($line, 'KODY_TABLE=')) {
                if (count($tables) < 40) {
                    $tables[] = substr($line, 11);
                }
            }
        }

        if ($info['database_name'] === '' && $info['server_name'] === '') {
            return ['ok' => false, 'message' => self::friendlyError($out !== '' ? $out : 'sqlcmd مرجعش نتيجة الاتصال')];
        }

        return self::successPayload('sqlcmd', $info, $count, $tables);
    }

    private static function successPayload(string $driver, array $info, int $count, array $tables): array
    {
        $server = trim((string) ($info['server_name'] ?? ''));
        $db = trim((string) ($info['database_name'] ?? ''));
        $version = trim(preg_replace('/\s+/', ' ', (string) ($info['version_text'] ?? '')) ?? '');
        return [
            'ok' => true,
            'message' => 'تم الاتصال بقاعدة بيانات Sky Soft بنجاح',
            'driver' => $driver,
            'server' => $server,
            'database' => $db,
            'version' => $version,
            'table_count' => $count,
            'tables' => array_values($tables),
        ];
    }

    private static function friendlyError(string $message): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $message) ?? $message);
        if (self::isAuthFailure($message)) {
            return 'فشل تسجيل الدخول إلى SQL Server. راجع اسم المستخدم وكلمة المرور أو صلاحية ويندوز.';
        }
        if (stripos($message, 'Cannot open database') !== false || stripos($message, 'unable to open') !== false) {
            return 'السيرفر اترد عليه، لكن قاعدة البيانات المطلوبة مش موجودة أو المستخدم مالوش صلاحية عليها.';
        }
        if (stripos($message, 'server was not found') !== false || stripos($message, 'network-related') !== false || stripos($message, 'SQL Server does not exist') !== false) {
            return 'مش لاقي سيرفر SQL Server بالاسم ده. تأكد إن الخدمة شغالة واسم السيرفر صح.';
        }
        return $message !== '' ? $message : 'فشل الاتصال بـ SQL Server';
    }

    private static function sqlcmdPath(): ?string
    {
        static $found = false;
        static $path = null;
        if ($found) {
            return $path;
        }
        $found = true;
        $candidates = [
            'C:\\Program Files\\Microsoft SQL Server\\Client SDK\\ODBC\\170\\Tools\\Binn\\SQLCMD.EXE',
            'C:\\Program Files\\Microsoft SQL Server\\Client SDK\\ODBC\\130\\Tools\\Binn\\SQLCMD.EXE',
            'C:\\Program Files\\Microsoft SQL Server\\110\\Tools\\Binn\\SQLCMD.EXE',
            'C:\\Program Files (x86)\\Microsoft SQL Server\\110\\Tools\\Binn\\SQLCMD.EXE',
            'C:\\Program Files (x86)\\Microsoft SQL Server\\Client SDK\\ODBC\\110\\Tools\\Binn\\SQLCMD.EXE',
            'C:\\Program Files (x86)\\Microsoft SQL Server\\100\\Tools\\Binn\\SQLCMD.EXE',
        ];
        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $path = $candidate;
                return $path;
            }
        }
        $which = stripos(PHP_OS, 'WIN') === 0 ? 'where sqlcmd' : 'command -v sqlcmd';
        $out = [];
        @exec($which, $out);
        foreach ($out as $line) {
            $line = trim($line);
            if ($line !== '' && is_file($line)) {
                $path = $line;
                return $path;
            }
        }
        return null;
    }

    /**
     * تشغيل sqlcmd. على ويندوز لازم سلسلة أوامر متقتبسة لأن proc_open بالمصفوفة بيبوّظ -S.
     *
     * @param list<string> $args
     * @param array<string,string> $env
     * @return array{code:int,stdout:string,stderr:string}|null
     */
    private static function runSqlcmd(array $args, array $env, int $timeout = 15): ?array
    {
        $cmd = stripos(PHP_OS, 'WIN') === 0
            ? self::windowsCommand($args)
            : $args;
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($proc)) {
            return null;
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], $timeout);
        stream_set_timeout($pipes[2], $timeout);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [
            'code' => proc_close($proc),
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];
    }

    /**
     * sqlcmd القديم بيرفض الخيارات لو اتكتبت بين علامات تنصيص زي "-S".
     *
     * @param list<string> $args
     */
    private static function windowsCommand(array $args): string
    {
        $parts = [];
        foreach ($args as $arg) {
            if ($arg !== '' && !preg_match('/[\s"&<>|^]/', $arg)) {
                $parts[] = $arg;
                continue;
            }
            $parts[] = '"' . str_replace('"', '""', $arg) . '"';
        }
        return implode(' ', $parts);
    }

    /**
     * @param list<string> $columns
     * @return list<array<string,string>>
     */
    private static function selectSqlsrv(array $cfg, string $target, string $sql, array $columns): array
    {
        $info = [
            'Database' => $cfg['database_name'],
            'CharacterSet' => 'UTF-8',
            'LoginTimeout' => 8,
            'TrustServerCertificate' => true,
        ];
        if ($cfg['auth_type'] === 'sql') {
            $info['UID'] = $cfg['username'];
            $info['PWD'] = $cfg['password'];
        }
        $conn = @sqlsrv_connect($target, $info);
        if ($conn === false) {
            throw new RuntimeException(self::sqlsrvError());
        }
        $stmt = sqlsrv_query($conn, $sql);
        if ($stmt === false) {
            $msg = self::sqlsrvError();
            sqlsrv_close($conn);
            throw new RuntimeException($msg);
        }
        $rows = [];
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $rows[] = self::stringifyRow($row, $columns);
        }
        sqlsrv_free_stmt($stmt);
        sqlsrv_close($conn);
        return $rows;
    }

    /**
     * @param list<string> $columns
     * @return list<array<string,string>>
     */
    private static function selectPdo(array $cfg, string $target, string $sql, array $columns): array
    {
        $last = 'فشل قراءة SQL Server';
        foreach (self::pdoDsnList($cfg, $target) as $dsn) {
            try {
                if ($cfg['auth_type'] === 'sql') {
                    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 8,
                    ]);
                } else {
                    $pdo = new PDO($dsn, '', '', [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_TIMEOUT => 8,
                    ]);
                }
                $rows = [];
                foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $rows[] = self::stringifyRow($row, $columns);
                }
                return $rows;
            } catch (Throwable $e) {
                $last = $e->getMessage();
                if (self::isAuthFailure($last)) {
                    throw new RuntimeException(self::friendlyError($last));
                }
            }
        }
        throw new RuntimeException($last);
    }

    /**
     * @param list<string> $columns
     * @return list<array<string,string>>
     */
    private static function selectSqlcmd(array $cfg, string $target, string $sql, array $columns): array
    {
        $bin = self::sqlcmdPath();
        if ($bin === null) {
            throw new RuntimeException('أداة sqlcmd مش موجودة');
        }

        $parts = ["N'KODYROW'"];
        foreach ($columns as $column) {
            $parts[] = "REPLACE(REPLACE(REPLACE(ISNULL(CONVERT(nvarchar(400), q.[" . $column . "]), N''), NCHAR(31), N' '), CHAR(13), N' '), CHAR(10), N' ')";
        }
        $inner = rtrim($sql, " \t\n\r\0\x0B;");
        $wrapped = "SET NOCOUNT ON;\r\nSELECT " . implode(" + CHAR(31) + ", $parts) . "\r\nFROM (\r\n" . $inner . "\r\n) q;\r\n";

        $sqlFile = tempnam(sys_get_temp_dir(), 'kody_sky_');
        $outFile = tempnam(sys_get_temp_dir(), 'kody_sky_out_');
        if ($sqlFile === false || $outFile === false || file_put_contents($sqlFile, $wrapped) === false) {
            throw new RuntimeException('تعذّر تجهيز استعلام النقل');
        }

        $cmd = [
            $bin,
            '-S', $target,
            '-d', $cfg['database_name'],
            '-l', '8',
            '-W',
            '-h', '-1',
            '-w', '4000',
            '-f', '65001',
            '-i', $sqlFile,
            '-o', $outFile,
        ];
        if ($cfg['auth_type'] === 'windows') {
            $cmd[] = '-E';
        } else {
            $cmd[] = '-U';
            $cmd[] = $cfg['username'];
        }

        $env = self::processEnv();
        if ($cfg['auth_type'] === 'sql') {
            $env['SQLCMDPASSWORD'] = $cfg['password'];
        }

        $run = self::runSqlcmd($cmd, $env, 180);
        @unlink($sqlFile);
        if ($run === null) {
            @unlink($outFile);
            throw new RuntimeException('تعذّر تشغيل sqlcmd');
        }

        $raw = is_file($outFile) ? (string) file_get_contents($outFile) : '';
        @unlink($outFile);
        $text = self::decodeSqlcmdOutput($raw);
        $err = trim($run['stderr'] . "\n" . $run['stdout']);
        if ($run['code'] !== 0 || (str_contains($text, 'Msg ') && !str_contains($text, 'KODYROW'))) {
            $msg = $err !== '' ? $err : ($text !== '' ? $text : 'فشل قراءة بيانات Sky Soft');
            throw new RuntimeException(self::friendlyError($msg));
        }

        $rows = [];
        foreach (self::splitLines($text) as $line) {
            $line = trim($line, "\r\n");
            if ($line === '' || !str_starts_with($line, 'KODYROW')) {
                continue;
            }
            $cells = explode("\x1F", $line);
            array_shift($cells);
            $row = [];
            foreach ($columns as $i => $column) {
                $row[$column] = trim((string) ($cells[$i] ?? ''));
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /** @return list<string> */
    private static function splitLines(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        return explode("\n", $normalized);
    }

    private static function decodeSqlcmdOutput(string $raw): string
    {
        if (str_starts_with($raw, "\xFF\xFE")) {
            $converted = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE');
            return is_string($converted) ? $converted : '';
        }
        if (str_starts_with($raw, "\xFE\xFF")) {
            $converted = mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE');
            return is_string($converted) ? $converted : '';
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        if ($raw !== '' && !mb_check_encoding($raw, 'UTF-8')) {
            $converted = mb_convert_encoding($raw, 'UTF-8', 'Windows-1256');
            return is_string($converted) ? $converted : $raw;
        }
        return $raw;
    }

    /**
     * @param array<string,mixed> $row
     * @param list<string> $columns
     * @return array<string,string>
     */
    private static function stringifyRow(array $row, array $columns): array
    {
        $out = [];
        foreach ($columns as $column) {
            $value = $row[$column] ?? '';
            if ($value instanceof DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }
            $out[$column] = trim((string) $value);
        }
        return $out;
    }

    /** @return array<string,string> */
    private static function processEnv(): array
    {
        $env = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && is_string($value) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                $env[$key] = $value;
            }
        }
        foreach ($_ENV as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $env[$key] = $value;
            }
        }
        $path = getenv('PATH');
        if (is_string($path) && $path !== '') {
            $env['PATH'] = $path;
            $env['Path'] = $path;
        }
        $systemRoot = getenv('SystemRoot');
        if (is_string($systemRoot) && $systemRoot !== '') {
            $env['SystemRoot'] = $systemRoot;
        }
        return $env;
    }
}

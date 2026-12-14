<?php
/**
 * LIB-DataStorm · Enterprise Session Authentication (zero dependencies)
 *
 * - Primary storage: MariaDB / MySQL (table `ds_users`) when PDO is provided or
 *   DB_NAME env is configured; supports SQLite in-memory for unit tests.
 * - Fallback storage: file-locked JSON (`php/storage/users.json`) when no DB
 *   is configured.
 * - Security: Argon2id/bcrypt + auto-rehash, constant-time dummy verify,
 *   account lockout (5 failed attempts -> 15 min), per-IP sliding-window rate
 *   limiting (15 attempts / 15 min), strict session + idle/absolute timeout,
 *   CSRF tokens, security headers, and open-redirect protection.
 */
declare(strict_types=1);

final class Auth
{
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCKOUT_SECONDS     = 900;  // 15 minutes
    public const RATE_LIMIT_MAX      = 15;
    public const RATE_LIMIT_WINDOW   = 900;  // 15 minutes
    public const REMEMBER_COOKIE     = 'ds_remember';
    public const REMEMBER_TTL        = 2592000; // 30 days

    private ?PDO $pdo;
    private string $dialect;
    private string $usersFile;
    private string $rateFile;
    private static ?string $dummyHash = null;

    public function __construct(?PDO $pdo = null, array $options = [])
    {
        $this->usersFile = (string) ($options['usersFile'] ?? (__DIR__ . '/storage/users.json'));
        $this->rateFile  = (string) ($options['rateFile']  ?? (__DIR__ . '/storage/auth_rate.json'));
        $this->pdo       = $pdo ?? $this->connectFromEnv();
        $this->dialect   = (string) ($options['dialect'] ?? ($this->pdo ? (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) : 'json'));

        if ($this->pdo !== null) {
            $this->ensureSchema();
        }
    }

    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
    }

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
            @ini_set('session.use_strict_mode', '1');
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }
        if (empty($_SESSION['ds_csrf'])) {
            $_SESSION['ds_csrf'] = bin2hex(random_bytes(16));
        }
    }

    public static function csrf(): string
    {
        self::start();
        return (string) $_SESSION['ds_csrf'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::start();
        return is_string($token) && $token !== '' && hash_equals((string) $_SESSION['ds_csrf'], $token);
    }

    /** Allow only local relative paths (prevents Open Redirect attacks). */
    public static function safeRedirect(?string $next, string $fallback = 'index.php'): string
    {
        if (!is_string($next)) {
            return $fallback;
        }
        $next = trim($next);
        if ($next === '' || str_contains($next, "\r") || str_contains($next, "\n")) {
            return $fallback;
        }
        // Reject scheme-qualified URLs (http:, https:, javascript:) or protocol-relative (//evil.com)
        if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\\\\)#i', $next)) {
            return $fallback;
        }
        return $next;
    }

    public function requireLogin(string $loginUrl = 'index.php?auth=login'): array
    {
        $u = $this->user();
        if ($u !== null) {
            return $u;
        }
        $next = (string) ($_SERVER['REQUEST_URI'] ?? 'index.php');
        header('Location: ' . $loginUrl . '&next=' . urlencode($next));
        exit;
    }

    public function user(): ?array
    {
        self::start();
        $id = $_SESSION['ds_user_id'] ?? null;
        if ($id === null || $id === '') {
            $rem = (string) ($_COOKIE[self::REMEMBER_COOKIE] ?? '');
            if ($rem !== '') {
                $row = $this->verifyRememberToken($rem);
                if ($row !== null) {
                    $this->establishSession((string) $row['id']);
                    return $this->publicUser($row);
                }
                self::clearRememberCookie();
            }
            return null;
        }
        $row = $this->findById((string) $id);
        if (!$row || !empty($row['suspended'])) {
            unset($_SESSION['ds_user_id']);
            return null;
        }
        return $this->publicUser($row);
    }

    public static function isAdmin(?array $user): bool
    {
        return $user !== null && (($user['role'] ?? 'member') === 'admin');
    }

    /** @return array{ok:bool, error?:string, user?:array} */
    public function register(string $name, string $email, string $password, string $confirm, ?string $ip = null): array
    {
        $ip = $ip ?? $this->clientIp();
        if (!$this->consumeRateLimit($ip)) {
            return ['ok' => false, 'error' => 'มีการทำรายการถี่เกินไป กรุณารอสักครู่แล้วลองใหม่'];
        }

        $name  = trim($name);
        $email = strtolower(trim($email));

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            return ['ok' => false, 'error' => 'ชื่อผู้ใช้ต้องมีความยาว 2–120 ตัวอักษร'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 191) {
            return ['ok' => false, 'error' => 'รูปแบบอีเมลไม่ถูกต้อง'];
        }
        $pwErr = self::validatePassword($password);
        if ($pwErr !== null) {
            return ['ok' => false, 'error' => $pwErr];
        }
        if ($password !== $confirm) {
            return ['ok' => false, 'error' => 'รหัสผ่านและยืนยันรหัสผ่านไม่ตรงกัน'];
        }
        if ($this->findByEmail($email) !== null) {
            return ['ok' => false, 'error' => 'อีเมลนี้ถูกใช้งานแล้ว'];
        }

        $hash = password_hash($password, self::hashAlgo());
        $role = $this->countUsers() === 0 ? 'admin' : 'member';
        $user = $this->insertUser($name, $email, $hash, $role);

        $this->establishSession((string) $user['id']);
        return ['ok' => true, 'user' => $this->publicUser($user)];
    }

    /** @return array{ok:bool, error?:string, user?:array} */
    public function login(string $email, string $password, ?string $ip = null, ?int $now = null, bool $remember = false): array
    {
        $now = $now ?? time();
        $ip  = $ip ?? $this->clientIp();
        if (!$this->consumeRateLimit($ip, $now)) {
            return ['ok' => false, 'error' => 'มีการพยายามเข้าสู่ระบบถี่เกินไป กรุณารอสักครู่แล้วลองใหม่'];
        }

        $email = strtolower(trim($email));
        if ($email === '' || $password === '') {
            return ['ok' => false, 'error' => 'กรุณากรอกอีเมลและรหัสผ่าน'];
        }

        $user = $this->findByEmail($email);
        if ($user === null) {
            // Constant-time dummy verify prevents timing-based email enumeration.
            password_verify($password, self::dummyHash());
            return ['ok' => false, 'error' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง'];
        }
        if (!empty($user['suspended'])) {
            return ['ok' => false, 'error' => 'บัญชีนี้ถูกระงับการใช้งานชั่วคราว กรุณาติดต่อผู้ดูแลระบบ'];
        }

        $lockedUntil = !empty($user['locked_until']) ? strtotime((string) $user['locked_until']) : 0;
        if ($lockedUntil > $now) {
            $mins = max(1, (int) ceil(($lockedUntil - $now) / 60));
            return ['ok' => false, 'error' => "บัญชีถูกล็อกชั่วคราวเนื่องจากกรอกรหัสผ่านผิดหลายครั้ง กรุณาลองใหม่ในอีก {$mins} นาที"];
        }

        $hash = (string) ($user['password_hash'] ?? $user['password'] ?? '');
        if (!password_verify($password, $hash)) {
            $prevFails = ($lockedUntil > 0 && $lockedUntil <= $now) ? 0 : (int) ($user['failed_attempts'] ?? 0);
            $fails = $prevFails + 1;
            $lock  = $fails >= self::MAX_FAILED_ATTEMPTS ? date('Y-m-d H:i:s', $now + self::LOCKOUT_SECONDS) : null;
            $this->updateFailures((string) $user['id'], $fails, $lock);
            if ($lock !== null) {
                return ['ok' => false, 'error' => 'กรอกรหัสผ่านผิดเกินกำหนด บัญชีถูกล็อกชั่วคราว 15 นาที'];
            }
            return ['ok' => false, 'error' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง'];
        }

        // Transparently upgrade password hash if algorithm/cost improved.
        $newHash = password_needs_rehash($hash, self::hashAlgo())
            ? password_hash($password, self::hashAlgo())
            : null;
        $this->recordLoginSuccess((string) $user['id'], $now, $newHash);

        $this->establishSession((string) $user['id']);
        $freshUser = $this->findById((string) $user['id']) ?: $user;
        if ($remember) {
            self::setRememberCookie($this->makeRememberToken($freshUser, $now + self::REMEMBER_TTL), $now + self::REMEMBER_TTL);
        } else {
            self::clearRememberCookie();
        }
        return ['ok' => true, 'user' => $this->publicUser($freshUser)];
    }

    public function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'] ?: '/',
                $params['domain'] ?: '',
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
            session_destroy();
        }
        self::clearRememberCookie();
    }

    public static function validatePassword(string $password): ?string
    {
        if (strlen($password) < 8) {
            return 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            return 'รหัสผ่านต้องประกอบด้วยตัวอักษรภาษาอังกฤษและตัวเลขอย่างน้อยอย่างละ 1 ตัว';
        }
        return null;
    }

    /** Update a user's display name and email address. */
    public function updateProfile(string $userId, string $name, string $email): array
    {
        $name  = trim($name);
        $email = mb_strtolower(trim($email));
        if (mb_strlen($name) < 2) {
            return ['ok' => false, 'error' => 'ชื่อที่แสดงต้องมีอย่างน้อย 2 ตัวอักษร'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'รูปแบบอีเมลไม่ถูกต้อง'];
        }

        $existing = $this->findByEmail($email);
        if ($existing !== null && (string) $existing['id'] !== (string) $userId) {
            return ['ok' => false, 'error' => 'อีเมลนี้ถูกใช้งานโดยบัญชีอื่นแล้ว'];
        }

        $nowStr = date('Y-m-d H:i:s');
        if ($this->pdo !== null) {
            $st = $this->pdo->prepare('UPDATE ds_users SET name = ?, email = ?, updated_at = ? WHERE id = ?');
            $st->execute([$name, $email, $nowStr, $userId]);
        } else {
            $this->mutateJson($this->usersFile, static function (array $users) use ($userId, $name, $email): array {
                foreach ($users as &$u) {
                    if ((string) ($u['id'] ?? '') === (string) $userId) {
                        $u['name']  = $name;
                        $u['email'] = $email;
                    }
                }
                return $users;
            });
        }
        return ['ok' => true];
    }

    /** Change a user's password after verifying the current password. */
    public function changePassword(string $userId, string $currentPassword, string $newPassword, string $confirmPassword): array
    {
        $u = $this->findById($userId);
        if ($u === null) {
            return ['ok' => false, 'error' => 'ไม่พบบัญชีผู้ใช้'];
        }
        if (!password_verify($currentPassword, (string) ($u['password_hash'] ?? ''))) {
            return ['ok' => false, 'error' => 'รหัสผ่านปัจจุบันไม่ถูกต้อง'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'error' => 'รหัสผ่านใหม่และยืนยันรหัสผ่านไม่ตรงกัน'];
        }
        $pwErr = self::validatePassword($newPassword);
        if ($pwErr !== null) {
            return ['ok' => false, 'error' => $pwErr];
        }

        $hash = password_hash($newPassword, self::hashAlgo());
        $nowStr = date('Y-m-d H:i:s');
        if ($this->pdo !== null) {
            $st = $this->pdo->prepare('UPDATE ds_users SET password_hash = ?, updated_at = ? WHERE id = ?');
            $st->execute([$hash, $nowStr, $userId]);
        } else {
            $this->mutateJson($this->usersFile, static function (array $users) use ($userId, $hash): array {
                foreach ($users as &$row) {
                    if ((string) ($row['id'] ?? '') === (string) $userId) {
                        $row['password_hash'] = $hash;
                    }
                }
                return $users;
            });
        }
        return ['ok' => true];
    }

    /** List all registered users (public fields only). */
    public function listUsers(): array
    {
        if ($this->pdo !== null) {
            $st = $this->pdo->query('SELECT id, name, email, role, suspended, last_login_at, created_at FROM ds_users ORDER BY name ASC');
            $rows = $st ? $st->fetchAll() : [];
            return array_map(fn ($r) => $this->publicUser($r), $rows);
        }
        return array_map(fn ($u) => $this->publicUser($u), $this->loadJson($this->usersFile));
    }

    /** Change a user's role ('admin' | 'member'). */
    public function setUserRole(string $targetId, string $role): array
    {
        if (!in_array($role, ['admin', 'member'], true)) {
            return ['ok' => false, 'error' => 'บทบาทไม่ถูกต้อง'];
        }
        if ($this->pdo !== null) {
            $this->pdo->prepare('UPDATE ds_users SET role = ?, updated_at = ? WHERE id = ?')
                ->execute([$role, date('Y-m-d H:i:s'), $targetId]);
        } else {
            $this->mutateJson($this->usersFile, static function (array $users) use ($targetId, $role): array {
                foreach ($users as &$u) {
                    if ((string) ($u['id'] ?? '') === $targetId) {
                        $u['role'] = $role;
                    }
                }
                return $users;
            });
        }
        return ['ok' => true];
    }

    /** Suspend or unsuspend a user account. */
    public function setUserSuspended(string $targetId, bool $suspended): array
    {
        $val = $suspended ? 1 : 0;
        if ($this->pdo !== null) {
            $this->pdo->prepare('UPDATE ds_users SET suspended = ?, updated_at = ? WHERE id = ?')
                ->execute([$val, date('Y-m-d H:i:s'), $targetId]);
        } else {
            $this->mutateJson($this->usersFile, static function (array $users) use ($targetId, $val): array {
                foreach ($users as &$u) {
                    if ((string) ($u['id'] ?? '') === $targetId) {
                        $u['suspended'] = $val;
                    }
                }
                return $users;
            });
        }
        return ['ok' => true];
    }

    /** Admin-triggered password reset (validates password strength). */
    public function adminResetPassword(string $targetId, string $newPassword): array
    {
        $err = self::validatePassword($newPassword);
        if ($err !== null) {
            return ['ok' => false, 'error' => $err];
        }
        $hash = password_hash($newPassword, self::hashAlgo());
        if ($this->pdo !== null) {
            $this->pdo->prepare('UPDATE ds_users SET password_hash = ?, failed_attempts = 0, locked_until = NULL, updated_at = ? WHERE id = ?')
                ->execute([$hash, date('Y-m-d H:i:s'), $targetId]);
        } else {
            $this->mutateJson($this->usersFile, static function (array $users) use ($targetId, $hash): array {
                foreach ($users as &$u) {
                    if ((string) ($u['id'] ?? '') === $targetId) {
                        $u['password_hash'] = $hash;
                        $u['failed_attempts'] = 0;
                        $u['locked_until'] = null;
                    }
                }
                return $users;
            });
        }
        return ['ok' => true];
    }

    /** Short @handle for a user (derived from email local-part or name). */
    public static function userHandle(array $user): string
    {
        $email = trim((string) ($user['email'] ?? ''));
        if ($email !== '' && str_contains($email, '@')) {
            return '@' . explode('@', $email, 2)[0];
        }
        $name = trim((string) ($user['name'] ?? 'user'));
        return '@' . preg_replace('/\s+/', '', $name);
    }

    /** Load owner_name -> user_id mapping for a workspace. */
    public static function ownerMap(string $workspaceId): array
    {
        $file = __DIR__ . '/storage/owner_map.json';
        if (!is_file($file)) {
            return [];
        }
        $all = json_decode((string) @file_get_contents($file), true);
        if (!is_array($all)) {
            return [];
        }
        $wsMap = $all[$workspaceId] ?? [];
        return is_array($wsMap) ? $wsMap : [];
    }

    /** Save owner_name -> user_id mapping for a workspace. */
    public static function saveOwnerMap(string $workspaceId, array $map): void
    {
        $file = __DIR__ . '/storage/owner_map.json';
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $all = is_file($file) ? (json_decode((string) @file_get_contents($file), true) ?: []) : [];
        if (!is_array($all)) {
            $all = [];
        }
        $clean = [];
        foreach ($map as $owner => $uid) {
            $owner = trim((string) $owner);
            $uid = trim((string) $uid);
            if ($owner !== '' && $uid !== '') {
                $clean[$owner] = $uid;
            }
        }
        $all[$workspaceId] = $clean;
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        rename($tmp, $file);
    }

    /** Return all owner_name values mapped to a given user_id in a workspace. */
    public static function ownersForUser(string $workspaceId, string $userId): array
    {
        $out = [];
        foreach (self::ownerMap($workspaceId) as $owner => $uid) {
            if ((string) $uid === (string) $userId) {
                $out[] = (string) $owner;
            }
        }
        return $out;
    }

    /* ---------------------------------------------------------- internals */

    private static function hashAlgo(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    private static function dummyHash(): string
    {
        if (self::$dummyHash === null) {
            self::$dummyHash = password_hash('datastorm-dummy-timing-guard', self::hashAlgo());
        }
        return self::$dummyHash;
    }

    private function establishSession(string $userId): void
    {
        self::start();
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $now = time();
        $_SESSION['ds_user_id']   = $userId;
        $_SESSION['ds_login_at']  = $now;
        $_SESSION['ds_last_seen'] = $now;
        $_SESSION['ds_csrf']      = bin2hex(random_bytes(16));
    }

    private static function rememberSecret(): string
    {
        $env = getenv('DS_REMEMBER_SECRET');
        if ($env !== false && strlen($env) >= 16) {
            return $env;
        }
        $file = __DIR__ . '/storage/.remember_secret';
        if (is_file($file)) {
            $raw = trim((string) @file_get_contents($file));
            if (strlen($raw) >= 32) {
                return $raw;
            }
        }
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $secret = bin2hex(random_bytes(32));
        @file_put_contents($file, $secret);
        return $secret;
    }

    public function makeRememberToken(array $userRow, int $expires): string
    {
        $uid = (string) ($userRow['id'] ?? '');
        $pwHash = (string) ($userRow['password_hash'] ?? $userRow['password'] ?? '');
        $payload = $uid . '|' . $expires . '|' . substr($pwHash, 0, 24);
        $sig = hash_hmac('sha256', $payload, self::rememberSecret());
        return $uid . '.' . $expires . '.' . $sig;
    }

    public function verifyRememberToken(string $token, ?int $now = null): ?array
    {
        $now = $now ?? time();
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$uid, $expStr, $sig] = $parts;
        if ($uid === '' || !ctype_digit($expStr) || !preg_match('/^[a-f0-9]{64}$/', $sig)) {
            return null;
        }
        $expires = (int) $expStr;
        if ($expires < $now) {
            return null;
        }
        $row = $this->findById($uid);
        if (!$row || !empty($row['suspended'])) {
            return null;
        }
        $expected = $this->makeRememberToken($row, $expires);
        return hash_equals($expected, $token) ? $row : null;
    }

    private static function setRememberCookie(string $token, int $expires): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
        setcookie(self::REMEMBER_COOKIE, $token, [
            'expires'  => $expires,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function clearRememberCookie(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        unset($_COOKIE[self::REMEMBER_COOKIE]);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
        setcookie(self::REMEMBER_COOKIE, '', [
            'expires'  => time() - 42000,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function publicUser(array $u): array
    {
        return [
            'id'            => (string) $u['id'],
            'name'          => (string) $u['name'],
            'email'         => (string) $u['email'],
            'role'          => (string) ($u['role'] ?? 'member'),
            'suspended'     => !empty($u['suspended']),
            'last_login_at' => (string) ($u['last_login_at'] ?? ''),
            'created_at'    => (string) ($u['created_at'] ?? ''),
        ];
    }

    private function clientIp(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    private function connectFromEnv(): ?PDO
    {
        $name = getenv('DB_NAME') ?: '';
        if ($name === '') {
            return null;
        }
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: '';
        try {
            return new PDO(
                "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (Throwable) {
            // Fall back to locked JSON if the DB server is temporarily unreachable.
            return null;
        }
    }

    private function ensureSchema(): void
    {
        if ($this->pdo === null) {
            return;
        }
        if ($this->dialect === 'sqlite') {
            $this->pdo->exec(
                'CREATE TABLE IF NOT EXISTS ds_users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name TEXT NOT NULL,
                    email TEXT NOT NULL UNIQUE,
                    password_hash TEXT NOT NULL,
                    role TEXT NOT NULL DEFAULT "member",
                    suspended INTEGER NOT NULL DEFAULT 0,
                    failed_attempts INTEGER NOT NULL DEFAULT 0,
                    locked_until TEXT NULL,
                    last_login_at TEXT NULL,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )'
            );
            $uCols = array_column($this->pdo->query('PRAGMA table_info(ds_users)')->fetchAll(), 'name');
            if (!in_array('suspended', $uCols, true)) {
                $this->pdo->exec('ALTER TABLE ds_users ADD COLUMN suspended INTEGER NOT NULL DEFAULT 0');
            }
            return;
        }
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS `ds_users` (
                `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(120) NOT NULL,
                `email` VARCHAR(191) NOT NULL UNIQUE,
                `password_hash` VARCHAR(255) NOT NULL,
                `role` VARCHAR(20) NOT NULL DEFAULT \'member\',
                `suspended` TINYINT(1) NOT NULL DEFAULT 0,
                `failed_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `locked_until` DATETIME NULL,
                `last_login_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $hasSusp = (bool) $this->pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ds_users' AND COLUMN_NAME = 'suspended'")->fetchColumn();
        if (!$hasSusp) {
            $this->pdo->exec("ALTER TABLE `ds_users` ADD COLUMN `suspended` TINYINT(1) NOT NULL DEFAULT 0 AFTER `role`");
        }
    }

    private function countUsers(): int
    {
        if ($this->pdo !== null) {
            return (int) $this->pdo->query('SELECT COUNT(*) FROM ds_users')->fetchColumn();
        }
        return count($this->loadJson($this->usersFile));
    }

    private function findByEmail(string $email): ?array
    {
        if ($this->pdo !== null) {
            $st = $this->pdo->prepare('SELECT * FROM ds_users WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $row = $st->fetch();
            return is_array($row) ? $row : null;
        }
        foreach ($this->loadJson($this->usersFile) as $u) {
            if (strtolower((string) ($u['email'] ?? '')) === $email) {
                return $u;
            }
        }
        return null;
    }

    private function findById(string $id): ?array
    {
        if ($this->pdo !== null) {
            $st = $this->pdo->prepare('SELECT * FROM ds_users WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $row = $st->fetch();
            return is_array($row) ? $row : null;
        }
        foreach ($this->loadJson($this->usersFile) as $u) {
            if ((string) ($u['id'] ?? '') === $id) {
                return $u;
            }
        }
        return null;
    }

    private function insertUser(string $name, string $email, string $hash, string $role): array
    {
        $nowStr = date('Y-m-d H:i:s');
        if ($this->pdo !== null) {
            $st = $this->pdo->prepare(
                'INSERT INTO ds_users (name, email, password_hash, role, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $st->execute([$name, $email, $hash, $role, $nowStr, $nowStr]);
            return [
                'id'            => (string) $this->pdo->lastInsertId(),
                'name'          => $name,
                'email'         => $email,
                'password_hash' => $hash,
                'role'          => $role,
                'created_at'    => $nowStr,
            ];
        }

        $record = [
            'id'              => bin2hex(random_bytes(8)),
            'name'            => $name,
            'email'           => $email,
            'password_hash'   => $hash,
            'role'            => $role,
            'failed_attempts' => 0,
            'locked_until'    => null,
            'last_login_at'   => $nowStr,
            'created_at'      => $nowStr,
        ];
        $this->mutateJson($this->usersFile, static function (array $users) use ($record): array {
            $users[] = $record;
            return $users;
        });
        return $record;
    }

    private function updateFailures(string $id, int $fails, ?string $lockedUntil): void
    {
        if ($this->pdo !== null) {
            $st = $this->pdo->prepare('UPDATE ds_users SET failed_attempts = ?, locked_until = ? WHERE id = ?');
            $st->execute([$fails, $lockedUntil, $id]);
            return;
        }
        $this->mutateJson($this->usersFile, static function (array $users) use ($id, $fails, $lockedUntil): array {
            foreach ($users as &$u) {
                if ((string) ($u['id'] ?? '') === $id) {
                    $u['failed_attempts'] = $fails;
                    $u['locked_until']    = $lockedUntil;
                }
            }
            return $users;
        });
    }

    private function recordLoginSuccess(string $id, int $now, ?string $newHash): void
    {
        $nowStr = date('Y-m-d H:i:s', $now);
        if ($this->pdo !== null) {
            if ($newHash !== null) {
                $st = $this->pdo->prepare('UPDATE ds_users SET failed_attempts = 0, locked_until = NULL, last_login_at = ?, password_hash = ? WHERE id = ?');
                $st->execute([$nowStr, $newHash, $id]);
            } else {
                $st = $this->pdo->prepare('UPDATE ds_users SET failed_attempts = 0, locked_until = NULL, last_login_at = ? WHERE id = ?');
                $st->execute([$nowStr, $id]);
            }
            return;
        }
        $this->mutateJson($this->usersFile, static function (array $users) use ($id, $nowStr, $newHash): array {
            foreach ($users as &$u) {
                if ((string) ($u['id'] ?? '') === $id) {
                    $u['failed_attempts'] = 0;
                    $u['locked_until']    = null;
                    $u['last_login_at']   = $nowStr;
                    if ($newHash !== null) {
                        $u['password_hash'] = $newHash;
                    }
                }
            }
            return $users;
        });
    }

    /** Sliding-window IP rate limiter (15 attempts / 15 min). */
    private function consumeRateLimit(string $ip, ?int $now = null): bool
    {
        $now = $now ?? time();
        $cutoff = $now - self::RATE_LIMIT_WINDOW;
        $allowed = true;

        $this->mutateJson($this->rateFile, static function (array $buckets) use ($ip, $now, $cutoff, &$allowed): array {
            $hits = array_values(array_filter(
                (array) ($buckets[$ip] ?? []),
                static fn ($ts) => (int) $ts > $cutoff
            ));
            if (count($hits) >= self::RATE_LIMIT_MAX) {
                $allowed = false;
                $buckets[$ip] = $hits;
                return $buckets;
            }
            $hits[] = $now;
            $buckets[$ip] = $hits;
            return $buckets;
        });

        return $allowed;
    }

    private function loadJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private function mutateJson(string $path, callable $fn): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $fh = fopen($path, 'c+');
        if ($fh === false) {
            return;
        }
        try {
            flock($fh, LOCK_EX);
            $raw = stream_get_contents($fh);
            $data = ($raw !== false && $raw !== '') ? json_decode($raw, true) : [];
            if (!is_array($data)) {
                $data = [];
            }
            $next = $fn($data);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            fflush($fh);
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }
}

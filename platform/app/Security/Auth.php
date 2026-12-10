<?php
declare(strict_types=1);

/**
 * 演示账号/会话认证。生产必须改为 users 表 + Argon2id + 登录限流 + MFA。
 * 密码哈希为 demo123 的 bcrypt，仅用于本地演示。
 */
final class Auth
{
    private const DEMO_HASH = '$2y$12$FFJ/MRmox79HrNMdK37pKuZF0glhaUgCtNDNU7yGqW4hrteYh7M9y';
    private const DUMMY_HASH = '$2y$12$cbyyJVWtkXqocOaLJx/w7eP/XSL.LZGuVD3jk9B3E4huZTIIXHOoS';

    /** @var array<string,int> Demo account -> stable synthetic/DB id cache. */
    private static array $resolvedIds = [];

    /** @var array<string, array{name:string, role:string}> */
    private const USERS = [
        'buyer@demo' => ['name' => '李采购', 'role' => 'buyer'],
        'seller@demo' => ['name' => '华强北-01', 'role' => 'seller'],
        'qc@demo' => ['name' => '王质检', 'role' => 'qc'],
        'finance@demo' => ['name' => '陈财务', 'role' => 'finance'],
        'rd@demo' => ['name' => '周研发', 'role' => 'rd'],
        'npi@demo' => ['name' => '林 NPI', 'role' => 'npi'],
        'dbadmin@demo' => ['name' => '数据库管理员', 'role' => 'admin'],
        'admin@demo' => ['name' => '平台运营', 'role' => 'admin'],
    ];

    public static function attempt(string $account, string $password): bool
    {
        $throttle = new LoginThrottle(STORAGE_PATH . '/cache/login');
        $throttleKey = strtolower(trim($account)) . '|' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
        if ($throttle->blocked($throttleKey)) {
            return false;
        }
        if (self::source() === 'db') {
            if (!Database::configured()) {
                throw new RuntimeException('AUTH_SOURCE=db 但 DB_USER 未配置');
            }
            $user = (new PdoAuthRepository(Database::pdo()))->attempt($account, $password);
            if ($user === null) {
                $throttle->fail($throttleKey);
                return false;
            }
            if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION['auth_user'] = [
                'id' => (int) $user['id'],
                'account' => $user['account'],
                'name' => $user['name'],
                'role' => $user['role'],
            ];
            $throttle->clear($throttleKey);
            return true;
        }

        $account = strtolower(trim($account));
        $user = self::USERS[$account] ?? null;
        $hash = $user !== null ? self::DEMO_HASH : self::DUMMY_HASH;
        $verified = password_verify($password, $hash);
        if ($user === null || !$verified) {
            // 演示模式仍允许数据库自助注册账号登录，保证注册入口不是死路。
            if (Database::configured()) {
                try {
                    $dbUser = (new PdoAuthRepository(Database::pdo()))->attempt($account, $password);
                    if ($dbUser !== null) {
                        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                            session_regenerate_id(true);
                        }
                        $_SESSION['auth_user'] = [
                            'id' => (int) $dbUser['id'],
                            'account' => $dbUser['account'],
                            'name' => $dbUser['name'],
                            'role' => $dbUser['role'],
                        ];
                        $throttle->clear($throttleKey);
                        return true;
                    }
                } catch (Throwable) {
                    // fall through to normal demo failure
                }
            }
            $throttle->fail($throttleKey);
            return false;
        }
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
        $_SESSION['auth_user'] = [
            'id' => self::resolveDemoId($account),
            'account' => $account,
            'name' => $user['name'],
            'role' => $user['role'],
        ];
        $throttle->clear($throttleKey);
        return true;
    }

    /**
     * 演示账号默认没有数据库 id，但全站很多页面用 Auth::id() > 0 判断登录。
     * - 若 DB 中有同邮箱账号（如 dbadmin@demo），使用真实 user.id，保证问题/消息归属正确；
     * - 否则分配稳定的 9 亿段演示 id，避免登录后仍被页面当成游客。
     */
    private static function resolveDemoId(string $account): int
    {
        $account = strtolower(trim($account));
        if ($account === '') { return 0; }
        if (isset(self::$resolvedIds[$account])) { return self::$resolvedIds[$account]; }

        $id = 0;
        if (Database::configured()) {
            try {
                $stmt = Database::pdo()->prepare("SELECT id FROM `user` WHERE (email = ? OR phone = ?) AND status = 'active' AND deleted_at IS NULL LIMIT 1");
                $stmt->execute([$account, $account]);
                $id = (int) ($stmt->fetchColumn() ?: 0);
            } catch (Throwable) {
                // table unavailable -> synthetic fallback below
            }
        }
        if ($id < 1) {
            $id = 900000000 + (int) (hexdec(substr(hash('sha256', $account), 0, 8)) % 90000000);
        }
        self::$resolvedIds[$account] = $id;
        return $id;
    }

    /** @return array{id:int|null,account:string,name:string,role:string}|null */
    public static function user(): ?array
    {
        $user = $_SESSION['auth_user'] ?? null;
        if (!is_array($user) || !isset($user['account'], $user['name'], $user['role'])) {
            return null;
        }
        $id = isset($user['id']) ? (int) $user['id'] : 0;
        if ($id < 1) {
            // 兼容升级前已登录、但 session 中 id 为 null 的演示会话。
            $id = self::resolveDemoId((string) $user['account']);
            $_SESSION['auth_user']['id'] = $id;
        }
        return [
            'id' => $id,
            'account' => (string) $user['account'],
            'name' => (string) $user['name'],
            'role' => (string) $user['role'],
        ];
    }

    public static function id(): ?int
    {
        return self::user()['id'] ?? null;
    }

    /** 演示会话即使已登录，也可能没有真实数据库 user.id（9 亿段为本地合成 id）。 */
    public static function hasDatabaseIdentity(): bool
    {
        $id = self::id();
        return $id !== null && $id > 0 && $id < 900000000;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function role(): string
    {
        return self::user()['role'] ?? 'guest';
    }

    public static function can(string $permission): bool
    {
        return self::check() && Rbac::can(self::role(), $permission);
    }

    public static function logout(): void
    {
        unset($_SESSION['auth_user']);
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    /** @return array<string, array{name:string, role:string}> */
    public static function demoAccounts(): array
    {
        return self::USERS;
    }

    public static function source(): string
    {
        return getenv('AUTH_SOURCE') === 'db' ? 'db' : 'demo';
    }
}

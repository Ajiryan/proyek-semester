<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * AuthMiddleware
 * Manajemen terpusat untuk Session (Expiration, Regeneration, Destruction),
 * CSRF Token, Protected Routes (401 Unauthorized), dan RBAC (403 Forbidden: donatur vs admin).
 */
class AuthMiddleware {
    public const ROLE_ADMIN   = 'admin';
    public const ROLE_DONATUR = 'donatur';
    public const ALLOWED_ROLES = [self::ROLE_DONATUR, self::ROLE_ADMIN];

    public const MAX_LOGIN_ATTEMPTS    = 5;
    public const LOGIN_LOCKOUT_SECONDS = 300;

    /**
     * Mengirim baseline security headers untuk perlindungan MIME-sniffing, Clickjacking, dan XS-Leaks
     */
    public static function sendSecurityHeaders(): void {
        if (!headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
        }
    }

    /**
     * Masa berlaku sesi dalam detik (diambil dari .env SESSION_LIFETIME, default 3600 detik / 1 jam)
     */
    public static function getSessionLifetime(): int {
        $raw = (int)($_ENV['SESSION_LIFETIME'] ?? 3600);
        return $raw >= 300 ? $raw : 3600;
    }

    /**
     * Memulai sesi PHP yang aman beserta validasi kedaluwarsa (expiration) otomatis
     */
    public static function startSecureSession(): void {
        $lifetime = self::getSessionLifetime();

        if (session_status() === PHP_SESSION_NONE) {
            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.use_only_cookies', '1');
            @ini_set('session.gc_maxlifetime', (string)$lifetime);

            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
                || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

            if (!headers_sent()) {
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path'     => '/',
                    'secure'   => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }

            session_start();
        }

        // Cek masa berlaku sesi (expiration) jika user sedang login
        if (!empty($_SESSION['user_id'])) {
            $now = time();
            if (isset($_SESSION['expires_at']) && $now > (int)$_SESSION['expires_at']) {
                // Sesi telah kedaluwarsa -> hapus penuh
                self::destroySession();
                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }
            } else {
                // Perbarui sliding expiration
                $_SESSION['last_activity'] = $now;
                $_SESSION['expires_at']    = $now + $lifetime;
            }
        }
    }

    /**
     * Menetapkan sesi login pengguna baru disertai regenerasi Session ID (mencegah Session Fixation)
     */
    public static function establishLoginSession(array $user): string {
        self::startSecureSession();

        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        $lifetime = self::getSessionLifetime();
        $now      = time();
        $role     = strtolower((string)($user['role'] ?? self::ROLE_DONATUR));
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            $role = self::ROLE_DONATUR;
        }

        $csrfToken = bin2hex(random_bytes(32));

        $_SESSION['user_id']       = (int)$user['id'];
        $_SESSION['user_name']     = (string)($user['nama_lengkap'] ?? $user['nama'] ?? 'Pengguna');
        $_SESSION['user_email']    = (string)($user['email'] ?? '');
        $_SESSION['user_avatar']   = (string)($user['foto_profil'] ?? '');
        $_SESSION['role']          = $role;
        $_SESSION['login_at']      = $now;
        $_SESSION['last_activity'] = $now;
        $_SESSION['expires_at']    = $now + $lifetime;
        $_SESSION['csrf_token']    = $csrfToken;

        return $csrfToken;
    }

    /**
     * Menghapus dan menginvalidasi sesi login serta cookie secara menyeluruh saat logout
     */
    public static function destroySession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'] ?: '/',
                $params['domain'] ?? '',
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        if (!headers_sent()) {
            header('Clear-Site-Data: "cookies", "storage", "cache"');
        }
    }

    /**
     * Memastikan pengguna sudah terautentikasi; mengembalikan data sesi atau null
     */
    public static function currentUser(): ?array {
        self::startSecureSession();
        if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
            return null;
        }

        $role = (string)$_SESSION['role'];
        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            return null;
        }

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return [
            'id'           => (int)$_SESSION['user_id'],
            'nama'         => (string)($_SESSION['user_name'] ?? 'Pengguna'),
            'nama_lengkap' => (string)($_SESSION['user_name'] ?? 'Pengguna'),
            'email'        => (string)($_SESSION['user_email'] ?? ''),
            'foto_profil'  => (string)($_SESSION['user_avatar'] ?? ''),
            'role'         => $role,
            'expires_at'   => (int)($_SESSION['expires_at'] ?? (time() + self::getSessionLifetime())),
            'csrf_token'   => (string)$_SESSION['csrf_token'],
        ];
    }

    /**
     * Guard API untuk route yang membutuhkan login (role apa pun: donatur atau admin).
     * Mengembalikan HTTP 401 Unauthorized jika belum login.
     */
    public static function requireApiAuth(): array {
        $user = self::currentUser();
        if ($user === null) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status'  => 'unauthenticated',
                'message' => 'Autentikasi diperlukan (401 Unauthorized). Silakan login terlebih dahulu.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $user;
    }

    /**
     * Guard API khusus role tertentu (misalnya 'admin' atau 'donatur').
     * - Belum login -> HTTP 401 Unauthorized
     * - Sudah login tapi role tidak sesuai -> HTTP 403 Forbidden
     */
    public static function requireApiRole(string $requiredRole): array {
        $user = self::requireApiAuth();
        if ($user['role'] !== $requiredRole) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status'  => 'forbidden',
                'message' => sprintf(
                    'Akses ditolak (403 Forbidden): Halaman atau endpoint ini hanya untuk peran "%s".',
                    $requiredRole
                )
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        return $user;
    }

    /**
     * Validasi CSRF token + Fetch Metadata isolation pada request mutasi (POST/PUT/PATCH/DELETE)
     */
    public static function verifyCsrfToken(?string $submittedToken): bool {
        self::startSecureSession();
        if (!headers_sent()) {
            header('Vary: Sec-Fetch-Dest, Sec-Fetch-Mode, Sec-Fetch-Site');
        }
        $fetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        if ($fetchSite === 'cross-site') {
            return false;
        }
        $sessionToken = (string)($_SESSION['csrf_token'] ?? '');
        $submitted    = (string)($submittedToken ?? '');
        return $sessionToken !== '' && $submitted !== '' && hash_equals($sessionToken, $submitted);
    }

    /**
     * Menghasilkan path file penyimpanan sementara rate-limit login berdasarkan IP + identifier akun
     */
    private static function getRateLimitFilePath(string $identifier): string {
        $ip  = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $key = hash('sha256', $ip . '|' . strtolower(trim($identifier)));
        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'donasi_rl_' . $key . '.json';
    }

    /**
     * Mengecek apakah kombinasi IP + akun sedang dalam masa penangguhan (lockout) akibat brute-force.
     * Mengembalikan sisa detik penangguhan (> 0 jika terkunci, 0 jika diizinkan).
     */
    public static function getLoginLockoutRemaining(string $identifier): int {
        $file = self::getRateLimitFilePath($identifier);
        if (!is_file($file)) {
            return 0;
        }

        $raw = @file_get_contents($file);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || empty($data['attempts']) || !is_array($data['attempts'])) {
            return 0;
        }

        $now = time();
        $windowStart = $now - self::LOGIN_LOCKOUT_SECONDS;
        $recent = array_values(array_filter(
            array_map('intval', $data['attempts']),
            static fn(int $ts): bool => $ts > $windowStart
        ));

        if (count($recent) >= self::MAX_LOGIN_ATTEMPTS) {
            $oldest = min($recent);
            return max(1, ($oldest + self::LOGIN_LOCKOUT_SECONDS) - $now);
        }

        return 0;
    }

    /**
     * Mencatat percobaan login gagal ke penyimpanan rate-limit
     */
    public static function recordFailedLogin(string $identifier): int {
        $file = self::getRateLimitFilePath($identifier);
        $now  = time();
        $windowStart = $now - self::LOGIN_LOCKOUT_SECONDS;
        $recent = [];

        if (is_file($file)) {
            $raw = @file_get_contents($file);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data) && !empty($data['attempts']) && is_array($data['attempts'])) {
                $recent = array_values(array_filter(
                    array_map('intval', $data['attempts']),
                    static fn(int $ts): bool => $ts > $windowStart
                ));
            }
        }

        $recent[] = $now;
        @file_put_contents($file, json_encode(['attempts' => $recent]), LOCK_EX);
        return count($recent);
    }

    /**
     * Menghapus catatan kegagalan login setelah autentikasi berhasil
     */
    public static function clearFailedLogins(string $identifier): void {
        $file = self::getRateLimitFilePath($identifier);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * Render halaman HTML 403 Forbidden standar ketika user non-admin mengakses halaman UI admin
     */
    public static function renderForbiddenPage(string $currentRole = 'donatur'): never {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        $safeRole = htmlspecialchars($currentRole, ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 Forbidden - Akses Ditolak</title>
    <link rel="stylesheet" href="../html/css/lenis.css">
    <link rel="stylesheet" href="../html/css/admin.css">
</head>
<body class="login-body">
    <div class="login-wrapper">
        <div class="login-card text-center">
            <div class="alert-box alert-danger" role="alert">
                <strong>403 Forbidden &mdash; Akses Ditolak</strong>
            </div>
            <h1>Izin Tidak Mencukupi</h1>
            <p class="panel-desc">Akun Anda saat ini masuk sebagai <strong>{$safeRole}</strong> dan tidak memiliki otorisasi untuk mengakses Portal Administrator.</p>
            <div class="login-footer">
                <a href="../html/donasi.html">&larr; Kembali ke Halaman Donatur</a>
            </div>
        </div>
    </div>
    <script src="../html/js/lenis.min.js"></script>
    <script src="../html/js/smooth-scroll.js"></script>
</body>
</html>
HTML;
        exit;
    }
}

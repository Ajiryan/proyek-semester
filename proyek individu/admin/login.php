<?php
declare(strict_types=1);

require_once __DIR__ . '/../classes/AuthMiddleware.php';
AuthMiddleware::sendSecurityHeaders();
AuthMiddleware::startSecureSession();

$existingUser = AuthMiddleware::currentUser();
if ($existingUser !== null && $existingUser['role'] === AuthMiddleware::ROLE_ADMIN) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errorMessage = '';
$successMessage = '';

if (isset($_GET['logout'])) {
    $successMessage = 'Anda telah berhasil keluar (logout) dari sistem.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'unauthorized') {
    $errorMessage = 'Akses terbatas! Silakan masuk menggunakan akun administrator terlebih dahulu.';
}

// Proses Form Login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string)($_POST['csrf_token'] ?? '');
    if ($submittedToken === '' || !hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $errorMessage = 'Sesi formulir tidak valid (CSRF token tidak cocok). Silakan muat ulang halaman.';
    } else {
        require_once __DIR__ . '/../classes/UserRepository.php';

        $email    = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        $demoEmail    = trim((string)($_ENV['DEMO_ADMIN_EMAIL'] ?? 'admin1@example.com'));
        $demoPassword = (string)($_ENV['DEMO_ADMIN_PASSWORD'] ?? '');
        $isLocalDemoAllowed = in_array((string)($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true)
            && strtolower(trim((string)($_ENV['APP_ENV'] ?? 'local'))) !== 'production'
            && strtolower(trim((string)($_ENV['ALLOW_DEMO_ADMIN'] ?? 'false'))) === 'true'
            && $demoEmail !== ''
            && $demoPassword !== '';

        // Fitur Quick Demo Admin Login (fail-closed: nonaktif kecuali diaktifkan eksplisit via .env di localhost)
        if (isset($_POST['quick_demo_login'])) {
            if ($isLocalDemoAllowed) {
                $email = $demoEmail;
                $password = $demoPassword;
            } else {
                $errorMessage = 'Fitur masuk cepat demo dinonaktifkan.';
            }
        }

        if ($errorMessage !== '') {
            // Biarkan pesan error demo dinonaktifkan tetap tampil
        } elseif ($email === '' || $password === '') {
            $errorMessage = 'Email dan kata sandi wajib diisi.';
        } else {
            $normalizedEmail = strtolower($email);
            $lockoutRemaining = AuthMiddleware::getLoginLockoutRemaining($normalizedEmail);

            if ($lockoutRemaining > 0) {
                if (!headers_sent()) {
                    header('Retry-After: ' . $lockoutRemaining);
                    http_response_code(429);
                }
                $errorMessage = "Terlalu banyak percobaan login gagal. Silakan tunggu {$lockoutRemaining} detik sebelum mencoba kembali.";
            } else {
                try {
                    $userRepo = new UserRepository();
                    $user = $userRepo->verifyLogin($normalizedEmail, $password);

                    if ($user) {
                        if (($user['role'] ?? '') !== 'admin') {
                            AuthMiddleware::recordFailedLogin($normalizedEmail);
                            $errorMessage = 'Akses ditolak (403): Akun Anda berperan sebagai donatur dan tidak memiliki otorisasi administrator.';
                        } else {
                            AuthMiddleware::clearFailedLogins($normalizedEmail);
                            AuthMiddleware::establishLoginSession($user);
                            header('Location: index.php');
                            exit;
                        }
                    } else {
                        AuthMiddleware::recordFailedLogin($normalizedEmail);
                        $errorMessage = 'Email atau kata sandi tidak cocok.';
                    }
                } catch (\Throwable $e) {
                    $errorMessage = 'Gagal memproses autentikasi database. Silakan coba kembali.';
                }
            }
        }
    }
}

$csrfToken = $_SESSION['csrf_token'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Administrator - Platform Donasi &amp; Tanggap Bencana</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&amp;family=JetBrains+Mono:wght@400;500;600;700&amp;family=Newsreader:opsz,wght@6..72,400;6..72,500;6..72,600&amp;display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../html/css/lenis.css">
    <link rel="stylesheet" href="../html/css/admin.css?v=20261125_rowan2">
</head>
<body class="login-body" data-page="admin-login">

    <div class="login-wrapper">
        <div class="login-card">
            <div class="login-brand">
                <div class="login-icon-box">
                    <svg width="28" height="28" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path>
                    </svg>
                </div>
                <h1>Admin Portal</h1>
                <p>Platform Donasi &amp; Penyaluran Logistik Bencana</p>
            </div>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert-box alert-danger" role="alert">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($successMessage !== ''): ?>
                <div class="alert-box alert-success" role="status">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST" class="auth-form" aria-label="Formulir Masuk Administrator">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="form-field">
                    <label for="email">Alamat Email Administrator</label>
                    <input type="email" id="email" name="email" required placeholder="admin1@example.com" autocomplete="email" autocorrect="off" autocapitalize="none" spellcheck="false" class="input-control">
                </div>

                <div class="form-field">
                    <label for="password">Kata Sandi</label>
                    <input type="password" id="password" name="password" required placeholder="Masukkan kata sandi" autocomplete="current-password" class="input-control">
                </div>

                <button type="submit" class="btn-primary-block">
                    Masuk ke Dashboard
                </button>
            </form>

<?php
            $showQuickDemo = in_array((string)($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true)
                && strtolower(trim((string)($_ENV['APP_ENV'] ?? 'local'))) !== 'production'
                && strtolower(trim((string)($_ENV['ALLOW_DEMO_ADMIN'] ?? 'false'))) === 'true'
                && trim((string)($_ENV['DEMO_ADMIN_PASSWORD'] ?? '')) !== '';
            if ($showQuickDemo):
?>
            <div class="login-divider">
                <span>ATAU PENGUJIAN CEPAT</span>
            </div>

            <form action="login.php" method="POST" aria-label="Masuk Cepat Demo Admin">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <button type="submit" name="quick_demo_login" value="1" class="btn-demo-quick">
                    Masuk Cepat Akun Demo Admin
                </button>
            </form>
<?php endif; ?>

            <div class="login-footer">
                <span>PORTAL INTERNAL ADMINISTRATOR POSKO</span>
            </div>
        </div>
    </div>

    <script src="../html/js/lenis.min.js"></script>
    <script src="../html/js/smooth-scroll.js"></script>
    <script src="../html/js/admin.js?v=20261125_rowan2"></script>
</body>
</html>

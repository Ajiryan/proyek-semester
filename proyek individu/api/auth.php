<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../classes/AuthMiddleware.php';
require_once __DIR__ . '/../classes/UserRepository.php';

AuthMiddleware::startSecureSession();

$method = $_SERVER['REQUEST_METHOD'];

// =======================================================
// METHOD POST: Login, Register, Logout, Update Profile
// =======================================================
if ($method === 'POST') {
    try {
        $fetchSite = strtolower(trim((string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        if ($fetchSite === 'cross-site') {
            http_response_code(403);
            echo json_encode([
                'status'  => 'forbidden',
                'message' => 'Permintaan autentikasi lintas situs (cross-site) ditolak.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }
        $action = trim((string)($payload['action'] ?? $_GET['action'] ?? 'login'));

        // 1. Aksi LOGOUT: Hapus & invalidasi penuh sesi server + cookie
        if ($action === 'logout') {
            AuthMiddleware::destroySession();
            http_response_code(200);
            echo json_encode([
                'status'  => 'success',
                'message' => 'Anda telah berhasil keluar (logout). Sesi telah diakhiri.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userRepo = new UserRepository();

        // 2. Aksi REGISTER: Hanya boleh membuat akun ber-role default 'donatur' (Dilengkapi Rate-Limit IP)
        if ($action === 'register') {
            $regLockout = AuthMiddleware::getLoginLockoutRemaining('register_rate_limit');
            if ($regLockout > 0) {
                if (!headers_sent()) {
                    header('Retry-After: ' . $regLockout);
                }
                http_response_code(429);
                echo json_encode([
                    'status'      => 'too_many_requests',
                    'retry_after' => $regLockout,
                    'message'     => "Terlalu banyak percobaan pendaftaran. Silakan tunggu {$regLockout} detik."
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $nama     = trim((string)($payload['nama_lengkap'] ?? $payload['nama'] ?? ''));
            $email    = strtolower(trim((string)($payload['email'] ?? '')));
            $password = (string)($payload['password'] ?? '');
            $alamat   = trim((string)($payload['alamat'] ?? ''));

            $errors = [];
            if (mb_strlen($nama) < 2 || mb_strlen($nama) > 100) {
                $errors[] = 'Nama lengkap wajib diisi (2–100 karakter).';
            }
            if ($email === '' || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Format alamat email tidak valid.';
            }
            if (strlen($password) < 8 || strlen($password) > 255) {
                $errors[] = 'Kata sandi harus antara 8–255 karakter.';
            }
            if (mb_strlen($alamat) > 255) {
                $errors[] = 'Alamat maksimal 255 karakter.';
            }

            if (!empty($errors)) {
                http_response_code(422);
                echo json_encode([
                    'status'  => 'fail',
                    'message' => implode(' ', $errors),
                    'errors'  => $errors
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Batasi frekuensi pendaftaran per IP (baik sukses maupun gagal/duplikat)
            AuthMiddleware::recordFailedLogin('register_rate_limit');

            // PENTING: Abaikan input 'role' dari request publik; paksa selalu 'donatur'
            $newId = $userRepo->register($nama, $email, $password, AuthMiddleware::ROLE_DONATUR, $alamat !== '' ? $alamat : null);

            if ($newId === false) {
                http_response_code(409);
                echo json_encode([
                    'status'  => 'fail',
                    'message' => 'Alamat email sudah terdaftar. Silakan gunakan email lain atau masuk ke akun Anda.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            http_response_code(201);
            echo json_encode([
                'status'  => 'success',
                'message' => 'Pendaftaran akun donatur berhasil! Silakan masuk menggunakan email dan kata sandi Anda.',
                'user'    => [
                    'id'           => $newId,
                    'nama'         => $nama,
                    'nama_lengkap' => $nama,
                    'email'        => $email,
                    'role'         => AuthMiddleware::ROLE_DONATUR
                ]
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 2b. Aksi GOOGLE AUTH: Hanya untuk fallback lokal bila OAuth 2.0 server (.env) belum dikonfigurasi
        if ($action === 'google_auth') {
            $remoteIp        = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $appEnv          = strtolower(trim((string)($_ENV['APP_ENV'] ?? 'local')));
            $realOAuthActive = trim((string)($_ENV['GOOGLE_CLIENT_ID'] ?? '')) !== ''
                && trim((string)($_ENV['GOOGLE_CLIENT_SECRET'] ?? '')) !== '';
            $isLocalReq      = in_array($remoteIp, ['127.0.0.1', '::1'], true) && $appEnv !== 'production' && !$realOAuthActive;

            if (!$isLocalReq) {
                http_response_code(403);
                echo json_encode([
                    'status'  => 'forbidden',
                    'message' => 'Autentikasi Google wajib melalui alur OAuth 2.0 resmi (/api/google_oauth.php?action=start).'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $email      = strtolower(trim((string)($payload['email'] ?? '')));
            $nama       = trim((string)($payload['nama_lengkap'] ?? $payload['nama'] ?? ''));
            $fotoProfil = isset($payload['foto_profil']) ? trim((string)$payload['foto_profil']) : '';

            if ($email === '' || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                http_response_code(422);
                echo json_encode([
                    'status'  => 'fail',
                    'message' => 'Alamat email akun Google tidak valid.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Jika belum ada URL foto spesifik, gunakan resolver avatar publik Google untuk email tersebut
            if ($fotoProfil === '') {
                $fotoProfil = 'https://unavatar.io/google/' . rawurlencode($email) . '?fallback=false';
            }

            $lockoutRemaining = AuthMiddleware::getLoginLockoutRemaining($email);
            if ($lockoutRemaining > 0) {
                if (!headers_sent()) {
                    header('Retry-After: ' . $lockoutRemaining);
                }
                http_response_code(429);
                echo json_encode([
                    'status'      => 'too_many_requests',
                    'retry_after' => $lockoutRemaining,
                    'message'     => "Terlalu banyak percobaan autentikasi. Silakan tunggu {$lockoutRemaining} detik."
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $googleUser = $userRepo->findOrCreateGoogleDonatur($nama, $email, $fotoProfil, false);

            if ($googleUser === 'ADMIN_RESTRICTED' || $googleUser === 'PASSWORD_ACCOUNT_PROTECTED') {
                AuthMiddleware::recordFailedLogin($email);
                http_response_code(403);
                echo json_encode([
                    'status'  => 'forbidden',
                    'message' => 'Akun ini dilindungi kata sandi. Silakan masuk menggunakan email dan kata sandi resmi Anda.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if (!is_array($googleUser)) {
                http_response_code(500);
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Gagal memproses akun Google di database.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            AuthMiddleware::clearFailedLogins($email);
            $csrfToken = AuthMiddleware::establishLoginSession($googleUser);

            http_response_code(200);
            echo json_encode([
                'status'       => 'success',
                'message'      => 'Berhasil masuk dengan akun Google sebagai Donatur.',
                'redirect_url' => 'donasi.html',
                'csrf_token'   => $csrfToken,
                'expires_at'   => (int)$_SESSION['expires_at'],
                'user'         => [
                    'id'           => (int)$googleUser['id'],
                    'nama'         => (string)$googleUser['nama_lengkap'],
                    'nama_lengkap' => (string)$googleUser['nama_lengkap'],
                    'email'        => (string)$googleUser['email'],
                    'foto_profil'  => (string)($googleUser['foto_profil'] ?? ''),
                    'role'         => AuthMiddleware::ROLE_DONATUR
                ]
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 3. Aksi LOGIN: Verifikasi password_verify + regenerasi Session ID
        if ($action === 'login') {
            $rawIdentifier = trim((string)($payload['email'] ?? $payload['username'] ?? ''));
            $password      = (string)($payload['password'] ?? '');

            if ($rawIdentifier === '' || $password === '') {
                http_response_code(422);
                echo json_encode([
                    'status'  => 'fail',
                    'message' => 'Email dan kata sandi wajib diisi.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $email = (strtolower($rawIdentifier) === 'admin')
                ? 'admin1@example.com'
                : strtolower($rawIdentifier);

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                http_response_code(422);
                echo json_encode([
                    'status'  => 'fail',
                    'message' => 'Format alamat email tidak valid.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Proteksi Brute-Force: batasi maksimal 5 percobaan gagal dalam 5 menit per IP + email
            $lockoutRemaining = AuthMiddleware::getLoginLockoutRemaining($email);
            if ($lockoutRemaining > 0) {
                if (!headers_sent()) {
                    header('Retry-After: ' . $lockoutRemaining);
                }
                http_response_code(429);
                echo json_encode([
                    'status'      => 'too_many_requests',
                    'retry_after' => $lockoutRemaining,
                    'message'     => "Terlalu banyak percobaan login gagal. Silakan coba kembali dalam {$lockoutRemaining} detik."
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $user = $userRepo->verifyLogin($email, $password);

            if ($user === null) {
                AuthMiddleware::recordFailedLogin($email);
                // Pesan generik yang aman tanpa membocorkan apakah email terdaftar atau tidak
                http_response_code(401);
                echo json_encode([
                    'status'  => 'fail',
                    'message' => 'Email atau kata sandi tidak valid.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            AuthMiddleware::clearFailedLogins($email);
            $csrfToken    = AuthMiddleware::establishLoginSession($user);
            $detectedRole = (string)$_SESSION['role'];
            $redirectUrl  = ($detectedRole === AuthMiddleware::ROLE_ADMIN) ? 'admin.html' : 'donasi.html';

            http_response_code(200);
            echo json_encode([
                'status'       => 'success',
                'message'      => 'Login berhasil.',
                'redirect_url' => $redirectUrl,
                'csrf_token'   => $csrfToken,
                'expires_at'   => (int)$_SESSION['expires_at'],
                'user'         => [
                    'id'           => (int)$user['id'],
                    'nama'         => (string)$user['nama_lengkap'],
                    'nama_lengkap' => (string)$user['nama_lengkap'],
                    'email'        => (string)$user['email'],
                    'foto_profil'  => (string)($user['foto_profil'] ?? ''),
                    'role'         => $detectedRole
                ]
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 4. Aksi UPDATE PROFILE (Protected Route + Ownership Check)
        if ($action === 'update_profile') {
            $authUser = AuthMiddleware::requireApiAuth();

            $submittedCsrf = (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
            if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
                http_response_code(403);
                echo json_encode([
                    'status'  => 'forbidden',
                    'message' => 'Token keamanan CSRF tidak valid.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Cegah donatur A mengubah profil milik donatur B
            $targetUserId = isset($payload['user_id']) ? (int)$payload['user_id'] : $authUser['id'];
            if ($targetUserId !== $authUser['id']) {
                http_response_code(403);
                echo json_encode([
                    'status'  => 'forbidden',
                    'message' => 'Akses ditolak (403 Forbidden): Anda tidak diizinkan mengubah profil pengguna lain.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $namaBaru   = trim((string)($payload['nama_lengkap'] ?? $payload['nama'] ?? ''));
            $alamatBaru = trim((string)($payload['alamat'] ?? ''));

            if (mb_strlen($namaBaru) < 2 || mb_strlen($namaBaru) > 100) {
                http_response_code(422);
                echo json_encode([
                    'status'  => 'fail',
                    'message' => 'Nama lengkap harus antara 2–100 karakter.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $userRepo->updateProfile($authUser['id'], $namaBaru, $alamatBaru !== '' ? $alamatBaru : null);
            $_SESSION['user_name'] = $namaBaru;

            http_response_code(200);
            echo json_encode([
                'status'  => 'success',
                'message' => 'Profil berhasil diperbarui.',
                'user'    => $userRepo->findById($authUser['id'])
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // 5. Aksi VERIFY ROLE (hanya membaca sesi aktif)
        if ($action === 'verify_role') {
            $authUser = AuthMiddleware::requireApiRole(AuthMiddleware::ROLE_ADMIN);
            http_response_code(200);
            echo json_encode([
                'status'     => 'success',
                'isAdmin'    => true,
                'role'       => $authUser['role'],
                'email'      => $authUser['email'],
                'csrf_token' => $authUser['csrf_token']
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(400);
        echo json_encode([
            'status'  => 'fail',
            'message' => 'Aksi autentikasi tidak dikenali.'
        ], JSON_UNESCAPED_UNICODE);
        exit;

    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Terjadi kesalahan internal server saat memproses autentikasi.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// =======================================================
// METHOD GET: check_session, profile, logout, users (admin)
// =======================================================
if ($method === 'GET') {
    $action = trim((string)($_GET['action'] ?? ''));

    if ($action === 'check_session') {
        $user = AuthMiddleware::currentUser();
        if ($user !== null) {
            http_response_code(200);
            echo json_encode([
                'status'        => 'success',
                'authenticated' => true,
                'csrf_token'    => $user['csrf_token'],
                'expires_at'    => $user['expires_at'],
                'user'          => [
                    'id'           => $user['id'],
                    'nama'         => $user['nama_lengkap'],
                    'nama_lengkap' => $user['nama_lengkap'],
                    'email'        => $user['email'],
                    'foto_profil'  => $user['foto_profil'],
                    'role'         => $user['role']
                ]
            ], JSON_UNESCAPED_UNICODE);
        } else {
            http_response_code(401);
            echo json_encode([
                'status'        => 'unauthenticated',
                'authenticated' => false,
                'message'       => 'Tidak ada sesi login aktif (401 Unauthorized).'
            ], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    if ($action === 'profile') {
        $authUser = AuthMiddleware::requireApiAuth();
        $requestedId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : $authUser['id'];

        if ($authUser['role'] !== AuthMiddleware::ROLE_ADMIN && $requestedId !== $authUser['id']) {
            http_response_code(403);
            echo json_encode([
                'status'  => 'forbidden',
                'message' => 'Akses ditolak (403 Forbidden): Anda tidak dapat melihat profil pengguna lain.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userRepo = new UserRepository();
        $profile = $userRepo->findById($requestedId);
        if (!$profile) {
            http_response_code(404);
            echo json_encode(['status' => 'fail', 'message' => 'Profil tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(200);
        echo json_encode([
            'status'     => 'success',
            'csrf_token' => $authUser['csrf_token'],
            'data'       => $profile
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'logout') {
        $submittedCsrf = (string)($_GET['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
            header('Allow: POST');
            http_response_code(405);
            echo json_encode([
                'status'  => 'fail',
                'message' => 'Gunakan method POST atau sertakan CSRF token yang valid untuk mengakhiri sesi.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        AuthMiddleware::destroySession();
        http_response_code(200);
        echo json_encode(['status' => 'success', 'message' => 'Sesi berakhir.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Default GET /api/auth.php (daftar seluruh pengguna): khusus Admin (401 untuk Guest, 403 untuk Donatur)
    AuthMiddleware::requireApiRole(AuthMiddleware::ROLE_ADMIN);

    try {
        $userRepo = new UserRepository();
        $users = $userRepo->getAllUsers();
        http_response_code(200);
        echo json_encode(['status' => 'success', 'data' => $users], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Gagal memuat data pengguna.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

header('Allow: GET, POST');
http_response_code(405);
echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan'], JSON_UNESCAPED_UNICODE);
exit;

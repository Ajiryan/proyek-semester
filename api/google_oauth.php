<?php
declare(strict_types=1);

require_once __DIR__ . '/../classes/AuthMiddleware.php';
require_once __DIR__ . '/../classes/UserRepository.php';

AuthMiddleware::sendSecurityHeaders();
AuthMiddleware::startSecureSession();

$clientId     = trim((string)($_ENV['GOOGLE_CLIENT_ID'] ?? ''));
$clientSecret = trim((string)($_ENV['GOOGLE_CLIENT_SECRET'] ?? ''));
$oauthEnabled = ($clientId !== '' && $clientSecret !== '');

$forwardedProto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
    || ($forwardedProto === 'https')
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on');
$scheme  = $isHttps ? 'https' : 'http';

$rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
$allowedHosts = ['localhost', '127.0.0.1', '[::1]'];
$configuredHost = strtolower(trim((string)($_ENV['APP_HOST'] ?? '')));
if ($configuredHost !== '') {
    $allowedHosts[] = $configuredHost;
}
$serverName = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? '')));
if ($serverName !== '' && preg_match('/^[a-z0-9.\-\[\]:]+$/', $serverName)) {
    $allowedHosts[] = $serverName;
}
$hostWithoutPort = preg_replace('/:\d+$/', '', $rawHost);
$isValidHost = preg_match('/^(localhost|127\.0\.0\.1|\[::1\]|[a-z0-9.-]+)(:\d{1,5})?$/', $rawHost) === 1
    && (in_array($rawHost, $allowedHosts, true) || in_array($hostWithoutPort, $allowedHosts, true));
$host = $isValidHost ? $rawHost : 'localhost';

$rawScriptPath   = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/api/google_oauth.php'));
$encodedSegments = array_map(static fn(string $seg): string => rawurlencode(rawurldecode($seg)), explode('/', ltrim($rawScriptPath, '/')));
$redirectUri     = "{$scheme}://{$host}/" . implode('/', $encodedSegments);

$action = trim((string)($_GET['action'] ?? ''));

/**
 * Helper HTTP klien menggunakan ekstensi cURL (dengan CA bundle Laragon) atau fallback stream
 */
function googleHttpRequest(string $url, string $method = 'GET', array $headers = [], ?string $body = null): ?array {
    if (extension_loaded('curl')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER     => $headers,
            ];
            if ($method === 'POST') {
                $opts[CURLOPT_POST]       = true;
                $opts[CURLOPT_POSTFIELDS] = $body ?? '';
            }
            curl_setopt_array($ch, $opts);
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if (is_string($raw) && $code >= 200 && $code < 300) {
                $decoded = json_decode($raw, true);
                return is_array($decoded) ? $decoded : null;
            }
            return null;
        }
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => $method,
            'header'        => implode("\r\n", $headers) . "\r\n",
            'content'       => $body ?? '',
            'timeout'       => 12,
            'ignore_errors' => true,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if (!is_string($raw)) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Render halaman penutup popup yang mengirim hasil login ke tab utama (BroadcastChannel + postMessage)
 */
function renderPopupResult(bool $ok, string $message, ?array $userPayload = null): never {
    header('Content-Type: text/html; charset=utf-8');
    $jsonPayload = json_encode([
        'type'    => 'GOOGLE_OAUTH_RESULT',
        'success' => $ok,
        'message' => $message,
        'user'    => $userPayload,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

    echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Memproses Login Google...</title>
</head>
<body>
    <script>
        (function () {
            var payload = {$jsonPayload};
            var delivered = false;

            try {
                if ('BroadcastChannel' in window) {
                    var bc = new BroadcastChannel('donasi_google_oauth_channel');
                    bc.postMessage(payload);
                    bc.close();
                    delivered = true;
                }
            } catch (e) {}

            try {
                if (window.opener && !window.opener.closed) {
                    window.opener.postMessage(payload, window.location.origin);
                    delivered = true;
                }
            } catch (e) {}

            if (delivered) {
                window.close();
                setTimeout(function () {
                    window.location.replace(payload.success ? '../html/donasi.html' : '../html/login.html');
                }, 450);
            } else {
                window.location.replace(payload.success ? '../html/donasi.html' : '../html/login.html');
            }
        })();
    </script>
</body>
</html>
HTML;
    exit;
}

// 1. Cek status konfigurasi OAuth (GET ?action=config)
if ($action === 'config') {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate, private');
    echo json_encode([
        'status'       => 'success',
        'oauth_active' => $oauthEnabled,
        'redirect_uri' => $redirectUri,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 2. Mulai alur OAuth 2.0 langsung dengan state baru setiap klik (GET ?action=start)
if ($action === 'start') {
    if (!$oauthEnabled) {
        renderPopupResult(false, 'GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET belum diisi pada file .env.');
    }

    // Jika dibuka melalui 127.0.0.1 padahal Google Console umumnya mendaftarkan localhost, arahkan ke localhost
    if ($host === '127.0.0.1') {
        $localhostStart = "{$scheme}://localhost/" . implode('/', $encodedSegments) . '?action=start';
        header('Location: ' . $localhostStart);
        exit;
    }

    $state = bin2hex(random_bytes(24));
    $_SESSION['google_oauth_state'] = $state;

    $params = [
        'client_id'     => $clientId,
        'redirect_uri'  => $redirectUri,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'access_type'   => 'offline',
        'prompt'        => 'select_account',
        'state'         => $state,
    ];

    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
    exit;
}

// 3. Callback dari Google Account Chooser (GET ?code=...&state=... atau ?error=...)
if (isset($_GET['error'])) {
    renderPopupResult(false, 'Login dengan akun Google dibatalkan.');
}

if (isset($_GET['code'])) {
    if (!$oauthEnabled) {
        renderPopupResult(false, 'Konfigurasi Google OAuth di server belum lengkap.');
    }

    $sessionState  = (string)($_SESSION['google_oauth_state'] ?? '');
    $incomingState = (string)($_GET['state'] ?? '');
    unset($_SESSION['google_oauth_state']);

    if ($sessionState === '' || $incomingState === '' || !hash_equals($sessionState, $incomingState)) {
        renderPopupResult(false, 'Sesi keamanan OAuth kedaluwarsa atau tidak cocok. Silakan klik tombol Google kembali.');
    }

    // Tukar authorization code menjadi access_token ke endpoint resmi Google
    $tokenData = googleHttpRequest(
        'https://oauth2.googleapis.com/token',
        'POST',
        [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
        ],
        http_build_query([
            'code'          => (string)$_GET['code'],
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri'  => $redirectUri,
            'grant_type'    => 'authorization_code',
        ])
    );

    $accessToken = is_array($tokenData) ? (string)($tokenData['access_token'] ?? '') : '';
    if ($accessToken === '') {
        renderPopupResult(false, 'Gagal memverifikasi kode otorisasi dengan Google. Pastikan Redirect URI di Google Cloud Console sudah sesuai.');
    }

    // Ambil profil & foto profil asli akun Google pada perangkat (userinfo.picture)
    $profileData = googleHttpRequest(
        'https://www.googleapis.com/oauth2/v3/userinfo',
        'GET',
        [
            "Authorization: Bearer {$accessToken}",
            'Accept: application/json',
        ]
    );

    $email         = strtolower(trim((string)($profileData['email'] ?? '')));
    $emailVerified = ($profileData['email_verified'] ?? false) === true;
    $name          = trim((string)($profileData['name'] ?? ''));
    $picture       = trim((string)($profileData['picture'] ?? ''));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$emailVerified) {
        renderPopupResult(false, 'Email akun Google tidak valid atau belum terverifikasi oleh Google.');
    }

    try {
        $userRepo   = new UserRepository();
        $googleUser = $userRepo->findOrCreateGoogleDonatur($name, $email, $picture !== '' ? $picture : null, true);
    } catch (\Throwable $e) {
        renderPopupResult(false, 'Gagal terhubung ke database saat memproses login Google.');
    }

    if ($googleUser === 'ADMIN_RESTRICTED') {
        renderPopupResult(false, 'Akun Administrator wajib masuk menggunakan kata sandi resmi.');
    }
    if (!is_array($googleUser)) {
        renderPopupResult(false, 'Gagal menyimpan data akun Google ke database.');
    }

    AuthMiddleware::establishLoginSession($googleUser);

    renderPopupResult(true, 'Login Google berhasil.', [
        'id'           => (int)$googleUser['id'],
        'nama'         => (string)$googleUser['nama_lengkap'],
        'nama_lengkap' => (string)$googleUser['nama_lengkap'],
        'email'        => (string)$googleUser['email'],
        'foto_profil'  => (string)($googleUser['foto_profil'] ?? ''),
        'role'         => AuthMiddleware::ROLE_DONATUR,
        'redirect_url' => 'donasi.html',
    ]);
}

header('Location: ../html/login.html');
exit;

<?php
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../classes/AuthMiddleware.php';
AuthMiddleware::startSecureSession();

$acceptHeader = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
$xhrHeader    = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
$wantsJson    = str_contains($acceptHeader, 'application/json') || $xhrHeader === 'xmlhttprequest';

// 1. Proteksi Autentikasi (401) & Otorisasi Admin (403) SEBELUM koneksi/query apa pun
$currentUser = AuthMiddleware::currentUser();
if ($currentUser === null) {
    if ($wantsJson) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'unauthenticated',
            'message' => 'Autentikasi diperlukan (401 Unauthorized). Silakan login terlebih dahulu.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: login.php?error=unauthorized');
    }
    exit;
}

if ($currentUser['role'] !== AuthMiddleware::ROLE_ADMIN) {
    if ($wantsJson) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'forbidden',
            'message' => 'Akses ditolak (403 Forbidden): Hanya administrator yang dapat mengubah status donasi.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    AuthMiddleware::renderForbiddenPage($currentUser['role']);
}

// 2. Hanya izinkan metode POST untuk perubahan state
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    if ($wantsJson) {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'error',
            'message' => 'Metode tidak diizinkan. Gunakan metode POST.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: index.php');
    }
    exit;
}

// 3. Validasi CSRF Token & Sec-Fetch-Site SEBELUM menjalankan query apa pun
$submittedCsrf = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
    if ($wantsJson) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'fail',
            'message' => 'Validasi keamanan CSRF gagal. Silakan muat ulang halaman dan coba lagi.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Validasi keamanan CSRF gagal. Silakan muat ulang halaman dan coba lagi.';
        header('Location: index.php', true, 303);
    }
    exit;
}

// 4. Ambil ID Admin langsung dari $_SESSION['user_id'] (BUKAN dari $_POST)
$adminId = (int)$_SESSION['user_id'];

$donasiId     = isset($_POST['donasi_id']) ? (int)$_POST['donasi_id'] : (int)($_POST['id'] ?? 0);
$newStatus    = trim((string)($_POST['status_btn'] ?? $_POST['status'] ?? ''));
$catatanInput = trim((string)($_POST['catatan_admin'] ?? ''));
$catatanValue = ($catatanInput !== '') ? mb_substr($catatanInput, 0, 1000) : null;

// 5. Validasi nilai status dengan whitelist khusus Admin: hanya ['disetujui', 'ditolak']
$allowedStatuses = ['disetujui', 'ditolak'];

if ($donasiId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
    if ($wantsJson) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'fail',
            'message' => 'Input tidak valid. Status yang diizinkan hanya "disetujui" atau "ditolak".'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Status tidak valid. Pilih antara Disetujui atau Ditolak.';
        header('Location: index.php', true, 303);
    }
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/DonasiRepository.php';
require_once __DIR__ . '/../classes/EmailNotificationService.php';

try {
    $pdo = Database::getConnection();

    // Cek keberadaan pengajuan donasi
    $checkStmt = $pdo->prepare("SELECT id, nama_pengirim, status FROM donasi WHERE id = ? LIMIT 1");
    $checkStmt->execute([$donasiId]);
    $existing = $checkStmt->fetch();

    if (!$existing) {
        if ($wantsJson) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'fail',
                'message' => "Pengajuan donasi #{$donasiId} tidak ditemukan."
            ], JSON_UNESCAPED_UNICODE);
        } else {
            $_SESSION['flash_error'] = "Pengajuan donasi #{$donasiId} tidak ditemukan.";
            header('Location: index.php', true, 303);
        }
        exit;
    }

    $prevStatus = strtolower(trim((string)($existing['status'] ?? '')));

    // 6. Eksekusi Query Update Status melalui DonasiRepository (Prepared Statement)
    $donasiRepo = new DonasiRepository();
    $updatedOk = $donasiRepo->updateStatusDonasi($donasiId, $newStatus, $catatanValue, $adminId);

    if (!$updatedOk) {
        throw new \RuntimeException('Gagal memperbarui status donasi.');
    }

    $updatedRow = $donasiRepo->getDonasiById($donasiId);
    $statistik  = $donasiRepo->getStatistikDonasi();

    // Kirim email bukti persetujuan HANYA jika status baru 'disetujui' dan sebelumnya belum 'disetujui'
    $emailResult = null;
    if ($newStatus === 'disetujui' && $prevStatus !== 'disetujui' && is_array($updatedRow)) {
        $emailResult = EmailNotificationService::sendApprovalEmail($updatedRow);
    }

    $successMsg = sprintf(
        'Status donasi #%d (%s) berhasil diperbarui menjadi "%s".',
        $donasiId,
        (string)$existing['nama_pengirim'],
        ucfirst($newStatus)
    );
    if (is_array($emailResult) && $emailResult['sent'] === true) {
        $successMsg .= ' Bukti persetujuan telah dikirim ke Gmail donatur.';
    }

    if ($wantsJson) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'success',
            'message' => $successMsg,
            'email_notification' => $emailResult,
            'data'    => [
                'id'            => $donasiId,
                'status'        => $updatedRow['status'] ?? $newStatus,
                'catatan_admin' => $updatedRow['catatan_admin'] ?? $catatanValue,
                'dipantau_oleh' => $updatedRow['dipantau_oleh'] ?? ($_SESSION['user_name'] ?? 'Admin'),
                'updated_at'    => isset($updatedRow['updated_at'])
                    ? date('d M Y H:i', strtotime((string)$updatedRow['updated_at']))
                    : date('d M Y H:i'),
                'statistik'     => $statistik
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $_SESSION['flash_success'] = $successMsg;
    header('Location: index.php', true, 303);
    exit;

} catch (\Throwable $e) {
    if ($wantsJson) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'error',
            'message' => 'Terjadi kesalahan saat memperbarui status donasi.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Terjadi kesalahan server saat menyimpan perubahan status.';
        header('Location: index.php', true, 303);
    }
    exit;
}

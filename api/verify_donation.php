<?php
declare(strict_types=1);

require_once __DIR__ . '/../classes/ApiResponse.php';
require_once __DIR__ . '/../classes/AuthMiddleware.php';

ApiResponse::setJsonHeaders();

// 1. Validasi Method HTTP
ApiResponse::requireMethod('POST', 'Method tidak diizinkan. Gunakan method POST.');

// 2. Proteksi Autentikasi (401 bagi Guest) & Otorisasi Admin (403 bagi Donatur) SEBELUM query apa pun
$adminUser = AuthMiddleware::requireApiRole(AuthMiddleware::ROLE_ADMIN);

// 3. Ekstraksi Payload JSON atau Form POST
$payload = ApiResponse::getRequestPayload();

// 4. Validasi CSRF Token & Sec-Fetch-Site SEBELUM menjalankan query apa pun
$submittedCsrf = ApiResponse::extractCsrfToken($payload);

if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
    ApiResponse::json([
        'status'  => 'fail',
        'message' => 'Token keamanan CSRF tidak valid atau kedaluwarsa. Silakan muat ulang halaman.'
    ], 403);
}

// 5. Ambil ID Admin langsung dari $_SESSION['user_id']
$adminId = (int)$_SESSION['user_id'];

$donationId   = isset($payload['donasi_id']) ? (int)$payload['donasi_id'] : (int)($payload['donation_id'] ?? $payload['id'] ?? 0);
$newStatus    = trim((string)($payload['status'] ?? ''));
$catatanInput = trim((string)($payload['catatan_admin'] ?? $payload['catatan'] ?? ''));
$catatanValue = ($catatanInput !== '') ? mb_substr($catatanInput, 0, 1000) : null;

// 6. Validasi Status dengan Whitelist Resmi Admin: hanya ['disetujui', 'ditolak']
$allowedStatuses = ['disetujui', 'ditolak'];
if ($donationId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
    http_response_code(422);
    echo json_encode([
        'status' => 'fail',
        'message' => 'Parameter tidak valid. Status harus salah satu dari: disetujui, ditolak.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/DonasiRepository.php';
require_once __DIR__ . '/../classes/EmailNotificationService.php';

try {
    $pdo = Database::getConnection();

    $checkStmt = $pdo->prepare("SELECT id, nama_pengirim, status FROM donasi WHERE id = ? LIMIT 1");
    $checkStmt->execute([$donationId]);
    $donation = $checkStmt->fetch();

    if (!$donation) {
        http_response_code(404);
        echo json_encode([
            'status' => 'fail',
            'message' => "Data pengajuan donasi #{$donationId} tidak ditemukan."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $prevStatus = strtolower(trim((string)($donation['status'] ?? '')));

    $donasiRepo = new DonasiRepository();
    $donasiRepo->updateStatusDonasi($donationId, $newStatus, $catatanValue, $adminId);

    $updatedRow = $donasiRepo->getDonasiById($donationId);
    $stats      = $donasiRepo->getStatistikDonasi();

    // Kirim email bukti persetujuan HANYA jika status baru 'disetujui' dan sebelumnya belum 'disetujui'
    $emailResult = null;
    if ($newStatus === 'disetujui' && $prevStatus !== 'disetujui' && is_array($updatedRow)) {
        $emailResult = EmailNotificationService::sendApprovalEmail($updatedRow);
    }

    $responseMessage = sprintf(
        'Status donasi #%d (%s) berhasil diperbarui menjadi "%s".',
        $donationId,
        (string)$donation['nama_pengirim'],
        ucfirst($newStatus)
    );
    if (is_array($emailResult) && $emailResult['sent'] === true) {
        $responseMessage .= ' Bukti persetujuan telah dikirim ke Gmail donatur.';
    }

    http_response_code(200);
    echo json_encode([
        'status'  => 'success',
        'message' => $responseMessage,
        'email_notification' => $emailResult,
        'data'    => [
            'id'            => $donationId,
            'status'        => $updatedRow['status'] ?? $newStatus,
            'catatan_admin' => $updatedRow['catatan_admin'] ?? $catatanValue,
            'dipantau_oleh' => $updatedRow['dipantau_oleh'] ?? ($_SESSION['user_name'] ?? 'Admin'),
            'updated_at'    => isset($updatedRow['updated_at'])
                ? date('d M Y H:i', strtotime((string)$updatedRow['updated_at']))
                : date('d M Y H:i'),
            'statistik'     => $stats
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Terjadi kesalahan server saat memperbarui status donasi.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

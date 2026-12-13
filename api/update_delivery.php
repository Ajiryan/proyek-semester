<?php
declare(strict_types=1);

require_once __DIR__ . '/../classes/ApiResponse.php';
require_once __DIR__ . '/../classes/AuthMiddleware.php';

ApiResponse::setJsonHeaders();
ApiResponse::requireMethod('POST', 'Method tidak diizinkan. Gunakan method POST.');

// Proteksi Autentikasi (401 bagi Guest) & Otorisasi Admin (403 bagi Donatur)
$adminUser = AuthMiddleware::requireApiRole(AuthMiddleware::ROLE_ADMIN);

$payload       = ApiResponse::getRequestPayload();
$submittedCsrf = ApiResponse::extractCsrfToken($payload);

if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
    ApiResponse::json([
        'status'  => 'fail',
        'message' => 'Token keamanan CSRF tidak valid atau kedaluwarsa.'
    ], 403);
}

$adminId      = (int)$_SESSION['user_id'];
$donasiId     = isset($payload['donasi_id']) ? (int)$payload['donasi_id'] : (int)($payload['delivery_id'] ?? $payload['id'] ?? 0);
$newStatus    = trim((string)($payload['status'] ?? ''));
$catatanInput = trim((string)($payload['catatan_admin'] ?? $payload['catatan'] ?? ''));

$allowedStatuses = ['disetujui', 'ditolak'];
if ($donasiId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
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

    $checkStmt = $pdo->prepare("SELECT id, nama_pengirim, status, catatan_admin FROM donasi WHERE id = ? LIMIT 1");
    $checkStmt->execute([$donasiId]);
    $existing = $checkStmt->fetch();

    if (!$existing) {
        http_response_code(404);
        echo json_encode([
            'status' => 'fail',
            'message' => "Pengajuan donasi #{$donasiId} tidak ditemukan."
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $catatanValue = array_key_exists('catatan_admin', $payload) || array_key_exists('catatan', $payload)
        ? ($catatanInput !== '' ? mb_substr($catatanInput, 0, 1000) : null)
        : $existing['catatan_admin'];

    $prevStatus = strtolower(trim((string)($existing['status'] ?? '')));

    $donasiRepo = new DonasiRepository();
    $donasiRepo->updateStatusDonasi($donasiId, $newStatus, $catatanValue, $adminId);

    $updatedRow = $donasiRepo->getDonasiById($donasiId);
    $stats      = $donasiRepo->getStatistikDonasi();

    // Kirim email bukti persetujuan HANYA jika status baru 'disetujui' dan sebelumnya belum 'disetujui'
    $emailResult = null;
    if ($newStatus === 'disetujui' && $prevStatus !== 'disetujui' && is_array($updatedRow)) {
        $emailResult = EmailNotificationService::sendApprovalEmail($updatedRow);
    }

    $responseMessage = "Status donasi #{$donasiId} berhasil diubah menjadi '{$newStatus}'.";
    if (is_array($emailResult) && $emailResult['sent'] === true) {
        $responseMessage .= ' Bukti persetujuan telah dikirim ke Gmail donatur.';
    }

    http_response_code(200);
    echo json_encode([
        'status'  => 'success',
        'message' => $responseMessage,
        'email_notification' => $emailResult,
        'data'    => [
            'id'            => $donasiId,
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

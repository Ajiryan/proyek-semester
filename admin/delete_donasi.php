<?php
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../classes/AuthMiddleware.php';
AuthMiddleware::startSecureSession();

$acceptHeader = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
$xhrHeader    = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
$wantsJson    = str_contains($acceptHeader, 'application/json') || $xhrHeader === 'xmlhttprequest';

// 1. Proteksi Autentikasi (401) & Otorisasi Admin (403)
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
            'message' => 'Akses ditolak (403 Forbidden): Hanya administrator yang dapat menghapus riwayat donasi.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    AuthMiddleware::renderForbiddenPage($currentUser['role']);
}

// 2. Hanya izinkan metode POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    if ($wantsJson) {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'error',
            'message' => 'Metode tidak diizinkan. Gunakan metode POST.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: index.php');
    }
    exit;
}

// 3. Validasi CSRF Token
$submittedCsrf = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
    if ($wantsJson) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'fail',
            'message' => 'Validasi keamanan CSRF gagal. Silakan muat ulang halaman dan coba lagi.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Validasi keamanan CSRF gagal. Silakan muat ulang halaman dan coba lagi.';
        header('Location: index.php', true, 303);
    }
    exit;
}

// 4. Validasi ID Donasi
$donasiId = isset($_POST['donasi_id']) ? (int)$_POST['donasi_id'] : (int)($_POST['id'] ?? 0);
if ($donasiId <= 0) {
    if ($wantsJson) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'fail',
            'message' => 'ID pengajuan donasi tidak valid.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'ID pengajuan donasi tidak valid.';
        header('Location: index.php', true, 303);
    }
    exit;
}

require_once __DIR__ . '/../classes/DonasiRepository.php';

try {
    $donasiRepo = new DonasiRepository();
    $deletedRow = $donasiRepo->hapusDonasiByAdmin($donasiId);

    if ($deletedRow === null) {
        if ($wantsJson) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status'  => 'fail',
                'message' => "Pengajuan donasi #{$donasiId} tidak ditemukan atau sudah dihapus."
            ], JSON_UNESCAPED_UNICODE);
        } else {
            $_SESSION['flash_error'] = "Pengajuan donasi #{$donasiId} tidak ditemukan.";
            header('Location: index.php', true, 303);
        }
        exit;
    }

    // Hapus file foto lokal jika valid dan berada di direktori uploads/donasi
    $rawFoto = trim((string)($deletedRow['foto_barang'] ?? ''));
    if ($rawFoto !== '' && preg_match('#^(?:\.\./)?uploads/donasi/([A-Za-z0-9._-]+)$#', $rawFoto, $m)) {
        $uploadsDir = realpath(__DIR__ . '/../uploads/donasi');
        if ($uploadsDir !== false) {
            $candidate = realpath($uploadsDir . DIRECTORY_SEPARATOR . $m[1]);
            if ($candidate !== false && str_starts_with($candidate, $uploadsDir . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                @unlink($candidate);
            }
        }
    }

    $statistik  = $donasiRepo->getStatistikDonasi();
    $kodeResi   = 'DNS-' . str_pad((string)$donasiId, 4, '0', STR_PAD_LEFT);
    $namaDonor  = (string)($deletedRow['nama_pengirim'] ?? 'Donatur');
    $successMsg = sprintf('Riwayat donasi %s (%s) berhasil dihapus.', $kodeResi, $namaDonor);

    if ($wantsJson) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'success',
            'message' => $successMsg,
            'data'    => [
                'deleted_id' => $donasiId,
                'statistik'  => $statistik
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
            'message' => 'Terjadi kesalahan saat menghapus riwayat donasi.'
        ], JSON_UNESCAPED_UNICODE);
    } else {
        $_SESSION['flash_error'] = 'Terjadi kesalahan server saat menghapus riwayat donasi.';
        header('Location: index.php', true, 303);
    }
    exit;
}

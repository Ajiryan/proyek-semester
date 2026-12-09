<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../classes/AuthMiddleware.php';
require_once __DIR__ . '/../classes/DonasiRepository.php';

$currentUser = AuthMiddleware::currentUser();

try {
    $donasiRepo = new DonasiRepository();
    $statistik  = $donasiRepo->getStatistikDonasi();

    http_response_code(200);
    echo json_encode([
        'status'        => 'success',
        'message'       => 'Platform API Donasi & Tanggap Bencana Aktif',
        'authenticated' => $currentUser !== null,
        'role'          => $currentUser['role'] ?? 'guest',
        'endpoints'     => [
            'POST /api/auth.php (action=register)' => 'Pendaftaran akun donatur baru (role terkunci donatur)',
            'POST /api/auth.php (action=login)'    => 'Login akun donatur & admin dengan session regeneration',
            'POST /api/auth.php (action=logout)'   => 'Logout & invalidasi penuh sesi',
            'GET /api/auth.php?action=check_session' => 'Cek status sesi aktif (401 jika belum login)',
            'GET /api/donasi.php'                  => 'Protected: Riwayat donasi milik donatur sendiri / monitoring admin',
            'POST /api/donasi.php'                 => 'Protected: Kirim pengajuan donasi baru',
            'PUT /api/donasi.php'                  => 'Protected (Ownership): Ubah pengajuan donasi milik sendiri',
            'DELETE /api/donasi.php'               => 'Protected (Ownership): Batalkan pengajuan donasi milik sendiri',
            'POST /api/verify_donation.php'        => 'Protected (Admin Only): Setujui atau tolak pengajuan donasi',
            'GET /api/health.php'                  => 'Public: Pemeriksaan kesehatan server API'
        ],
        'statistik_publik' => [
            'total_transaksi'      => $statistik['total_transaksi'],
            'total_unit_terkumpul' => $statistik['total_unit_terkumpul']
        ],
        'waktu' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Gagal memuat informasi layanan API.'
    ], JSON_UNESCAPED_UNICODE);
}
exit;

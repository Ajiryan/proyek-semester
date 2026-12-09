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
require_once __DIR__ . '/../classes/DonasiRepository.php';
require_once __DIR__ . '/../classes/UserRepository.php';

/**
 * Seluruh akses ke /api/donasi.php merupakan Protected Route:
 * - Guest (belum login) -> HTTP 401 Unauthorized
 */
$authUser = AuthMiddleware::requireApiAuth();

/**
 * Menyimpan foto barang (base64 data URI atau multipart upload) ke folder uploads/donasi/
 */
function simpanFotoBarang(?string $fotoInput): string {
    $uploadDir = __DIR__ . '/../uploads/donasi';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    if (!empty($_FILES['foto_barang']['tmp_name']) && is_uploaded_file($_FILES['foto_barang']['tmp_name'])) {
        $tmpPath = $_FILES['foto_barang']['tmp_name'];
        $size = (int)($_FILES['foto_barang']['size'] ?? 0);
        if ($size > 0 && $size <= 5 * 1024 * 1024) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$finfo->file($tmpPath);
            $extMap = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                'image/gif'  => 'gif'
            ];
            if (isset($extMap[$mime])) {
                $fileName = 'donasi_' . date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.' . $extMap[$mime];
                if (move_uploaded_file($tmpPath, $uploadDir . '/' . $fileName)) {
                    return 'uploads/donasi/' . $fileName;
                }
            }
        }
    }

    if ($fotoInput === null || trim($fotoInput) === '') {
        return '';
    }

    $fotoInput = trim($fotoInput);

    if (preg_match('/^data:image\/(jpeg|jpg|png|webp|gif);base64,(.+)$/i', $fotoInput, $matches)) {
        $binary = base64_decode($matches[2], true);

        if ($binary !== false && strlen($binary) <= 5 * 1024 * 1024 && @getimagesizefromstring($binary) !== false) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$finfo->buffer($binary);
            $extMap = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
                'image/gif'  => 'gif',
            ];
            if (isset($extMap[$mime])) {
                $fileName = 'donasi_' . date('Ymd_His') . '_' . bin2hex(random_bytes(16)) . '.' . $extMap[$mime];
                if (file_put_contents($uploadDir . '/' . $fileName, $binary) !== false) {
                    return 'uploads/donasi/' . $fileName;
                }
            }
        }
        return '';
    }

    // Hanya izinkan referensi ke file hasil unggahan lokal yang benar-benar ada di uploads/donasi/
    if (preg_match('/^uploads\/donasi\/donasi_\d{8}_\d{6}_[a-f0-9]{8,32}\.(jpg|png|webp|gif)$/i', $fotoInput)) {
        $candidatePath = __DIR__ . '/../' . $fotoInput;
        if (is_file($candidatePath)) {
            return $fotoInput;
        }
    }

    return '';
}

$method = $_SERVER['REQUEST_METHOD'];

// =======================================================
// METHOD GET: Riwayat Donasi Donatur (Ownership) atau Monitoring Admin
// =======================================================
if ($method === 'GET') {
    $mode = trim((string)($_GET['mode'] ?? ''));

    // Mode monitoring seluruh donasi hanya boleh diakses oleh role 'admin' (403 untuk 'donatur')
    if ($mode === 'admin') {
        $adminUser = AuthMiddleware::requireApiRole(AuthMiddleware::ROLE_ADMIN);

        try {
            $donasiRepo   = new DonasiRepository();
            $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : null;
            $searchFilter = isset($_GET['q']) ? trim((string)$_GET['q']) : null;
            $data         = $donasiRepo->getAllDonasi($statusFilter, $searchFilter);
            $statistik    = $donasiRepo->getStatistikDonasi();

            http_response_code(200);
            echo json_encode([
                'status'     => 'success',
                'message'    => 'Data pemantauan donasi berhasil dimuat.',
                'csrf_token' => $adminUser['csrf_token'],
                'admin'      => [
                    'id'           => $adminUser['id'],
                    'nama_lengkap' => $adminUser['nama_lengkap'],
                    'email'        => $adminUser['email']
                ],
                'statistik'  => $statistik,
                'data'       => $data,
                'waktu'      => date('Y-m-d H:i:s')
            ], JSON_UNESCAPED_UNICODE);
            exit;
        } catch (\Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Gagal memuat data pemantauan.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    try {
        $donasiRepo = new DonasiRepository();

        // Detail satu donasi (?id=...) disertai pengecekan kepemilikan data untuk donatur
        if (isset($_GET['id'])) {
            $singleId = (int)$_GET['id'];
            $item = $donasiRepo->getDonasiById($singleId);
            if (!$item) {
                http_response_code(404);
                echo json_encode(['status' => 'fail', 'message' => 'Data donasi tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($authUser['role'] !== AuthMiddleware::ROLE_ADMIN && (int)$item['user_id'] !== $authUser['id']) {
                http_response_code(403);
                echo json_encode([
                    'status'  => 'forbidden',
                    'message' => 'Akses ditolak (403 Forbidden): Anda tidak diizinkan melihat pengajuan donasi milik donatur lain.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            http_response_code(200);
            echo json_encode([
                'status'     => 'success',
                'csrf_token' => $authUser['csrf_token'],
                'data'       => $item
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Cek parameter donatur_id / user_id jika dikirim
        $requestedUserId = isset($_GET['donatur_id'])
            ? (int)$_GET['donatur_id']
            : (isset($_GET['user_id']) ? (int)$_GET['user_id'] : null);

        if ($authUser['role'] === AuthMiddleware::ROLE_DONATUR) {
            if ($requestedUserId !== null && $requestedUserId !== $authUser['id']) {
                http_response_code(403);
                echo json_encode([
                    'status'  => 'forbidden',
                    'message' => 'Akses ditolak (403 Forbidden): Anda hanya dapat melihat riwayat donasi milik Anda sendiri.'
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            // Donatur hanya mendapatkan data miliknya sendiri (WHERE d.user_id = ?)
            $data      = $donasiRepo->getDonasiByDonatur($authUser['id']);
            $statistik = $donasiRepo->getStatistikDonasi($authUser['id']);
        } else {
            // Admin dapat memfilter per donatur_id atau mengambil keseluruhan
            if ($requestedUserId !== null && $requestedUserId > 0) {
                $data      = $donasiRepo->getDonasiByDonatur($requestedUserId);
                $statistik = $donasiRepo->getStatistikDonasi($requestedUserId);
            } else {
                $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : null;
                $searchFilter = isset($_GET['q']) ? trim((string)$_GET['q']) : null;
                $data         = $donasiRepo->getAllDonasi($statusFilter, $searchFilter);
                $statistik    = $donasiRepo->getStatistikDonasi();
            }
        }

        http_response_code(200);
        echo json_encode([
            'status'     => 'success',
            'message'    => 'Data donasi berhasil dimuat.',
            'csrf_token' => $authUser['csrf_token'],
            'statistik'  => $statistik,
            'data'       => $data,
            'waktu'      => date('Y-m-d H:i:s')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Gagal mengambil data donasi.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// =======================================================
// METHOD POST: Pengajuan Donasi Baru oleh Pengguna Login
// =======================================================
if ($method === 'POST') {
    try {
        $raw = (string)file_get_contents('php://input');
        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        // Validasi wajib CSRF Token untuk mencegah Cross-Site Request Forgery pada pengajuan donasi
        $submittedCsrf = (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
            http_response_code(403);
            echo json_encode([
                'status'  => 'forbidden',
                'message' => 'Akses ditolak (403 Forbidden): Token keamanan CSRF tidak valid atau tidak disertakan.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Cegah donatur memalsukan user_id milik donatur lain
        if (isset($payload['user_id']) && $authUser['role'] === AuthMiddleware::ROLE_DONATUR && (int)$payload['user_id'] !== $authUser['id']) {
            http_response_code(403);
            echo json_encode([
                'status'  => 'forbidden',
                'message' => 'Akses ditolak (403 Forbidden): Tidak diizinkan mengirim donasi atas nama akun pengguna lain.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $nama   = trim((string)($payload['nama_pengirim'] ?? $payload['nama'] ?? $authUser['nama_lengkap']));
        $email  = trim((string)($payload['email_pengirim'] ?? $payload['email'] ?? $authUser['email']));
        $alamat = trim((string)($payload['alamat_pengirim'] ?? $payload['alamat'] ?? ''));
        $jumlah = (int)($payload['jumlah_donasi'] ?? $payload['jumlah'] ?? $payload['jumlahUnit'] ?? 0);

        $namaBarang  = trim((string)($payload['nama_barang'] ?? $payload['kategori'] ?? 'Barang Bantuan Logistik'));
        $satuan      = trim((string)($payload['satuan'] ?? 'unit'));
        $spesifikasi = trim((string)($payload['spesifikasi'] ?? $payload['detail'] ?? ''));
        $poskoInput  = $payload['posko_id'] ?? $payload['posko'] ?? 1;
        $estimasiRaw = trim((string)($payload['estimasi_pengiriman'] ?? $payload['tanggal'] ?? date('Y-m-d')));
        $fotoRaw     = isset($payload['foto_barang']) ? (string)$payload['foto_barang'] : (isset($payload['foto']) ? (string)$payload['foto'] : null);

        $errors = [];
        if ($nama === '' || mb_strlen($nama) < 2 || mb_strlen($nama) > 100) {
            $errors[] = 'Nama pengirim wajib diisi (2–100 karakter).';
        }
        if ($email === '' || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email pengirim tidak valid (maksimal 100 karakter).';
        }
        if ($jumlah < 1 || $jumlah > 5000) {
            $errors[] = 'Jumlah unit barang harus antara 1 sampai 5000.';
        }
        if (mb_strlen($namaBarang) < 2 || mb_strlen($namaBarang) > 150) {
            $errors[] = 'Jenis/nama barang donasi harus antara 2–150 karakter.';
        }
        if (mb_strlen($satuan) > 30) {
            $errors[] = 'Satuan barang maksimal 30 karakter.';
        }
        if (mb_strlen($alamat) > 500) {
            $errors[] = 'Alamat pengirim maksimal 500 karakter.';
        }
        if (mb_strlen($spesifikasi) > 2000) {
            $errors[] = 'Spesifikasi dan kondisi barang maksimal 2000 karakter.';
        }
        if (is_string($poskoInput) && mb_strlen(trim($poskoInput)) > 150) {
            $errors[] = 'Nama posko tujuan maksimal 150 karakter.';
        }

        $dateObj = \DateTime::createFromFormat('Y-m-d', $estimasiRaw);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $estimasiRaw) {
            if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $estimasiRaw, $dm)) {
                $candidate = sprintf('%04d-%02d-%02d', (int)$dm[3], (int)$dm[2], (int)$dm[1]);
                $dateObj = \DateTime::createFromFormat('Y-m-d', $candidate);
                $estimasiRaw = ($dateObj && $dateObj->format('Y-m-d') === $candidate) ? $candidate : '';
            }
        }
        $estimasiPengiriman = ($dateObj && $estimasiRaw !== '' && $dateObj->format('Y-m-d') === $estimasiRaw)
            ? $estimasiRaw
            : date('Y-m-d');

        if (!empty($errors)) {
            http_response_code(422);
            echo json_encode([
                'status'  => 'fail',
                'message' => implode(' ', $errors),
                'errors'  => $errors
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $userRepo = new UserRepository();
        $dbUser   = $userRepo->findById($authUser['id']);
        if ($alamat === '' && $dbUser && !empty($dbUser['alamat'])) {
            $alamat = (string)$dbUser['alamat'];
        }
        if ($alamat === '') {
            $alamat = 'Kota Tarakan (Pengiriman ke Posko)';
        }

        $donasiRepo = new DonasiRepository();
        $poskoId    = $donasiRepo->resolvePoskoId($poskoInput);
        $fotoPath   = simpanFotoBarang($fotoRaw);

        // user_id selalu diambil dari sesi pengguna yang terautentikasi
        $donasiId = $donasiRepo->tambahDonasiBaru(
            [
                'user_id'             => $authUser['id'],
                'posko_id'            => $poskoId,
                'nama_pengirim'       => $nama,
                'email_pengirim'      => $email,
                'alamat_pengirim'     => $alamat,
                'estimasi_pengiriman' => $estimasiPengiriman,
            ],
            [
                'nama_barang' => $namaBarang,
                'jumlah'      => $jumlah,
                'satuan'      => $satuan !== '' ? $satuan : 'unit',
                'spesifikasi' => $spesifikasi,
                'foto_barang' => $fotoPath,
            ]
        );

        if ($donasiId === false) {
            throw new \RuntimeException('Gagal menyimpan pengajuan donasi.');
        }

        $noResi = 'DNS-' . date('Ymd') . '-' . str_pad((string)$donasiId, 4, '0', STR_PAD_LEFT);

        http_response_code(201);
        echo json_encode([
            'status'  => 'success',
            'message' => 'Pengajuan donasi berhasil dikirim dan berstatus Menunggu.',
            'data'    => [
                'donasi_id'           => $donasiId,
                'user_id'             => $authUser['id'],
                'no_resi'             => $noResi,
                'nama'                => $nama,
                'email'               => $email,
                'posko_id'            => $poskoId,
                'kategori'            => $namaBarang,
                'posko'               => (string)$poskoInput,
                'jumlah_donasi'       => $jumlah,
                'estimasi_pengiriman' => $estimasiPengiriman,
                'foto_barang'         => $fotoPath,
                'status'              => 'menunggu',
                'tanggal_donasi'      => date('Y-m-d H:i:s')
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Terjadi kesalahan sistem saat menyimpan pengajuan donasi.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// =======================================================
// METHOD PUT / PATCH: Donatur Mengubah Pengajuan Miliknya Sendiri (Ownership Check)
// =======================================================
if ($method === 'PUT' || $method === 'PATCH') {
    try {
        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $submittedCsrf = (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['status' => 'forbidden', 'message' => 'Token keamanan CSRF tidak valid.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $donasiId = isset($payload['donasi_id']) ? (int)$payload['donasi_id'] : (int)($payload['id'] ?? $_GET['id'] ?? 0);
        $alamat   = trim((string)($payload['alamat_pengirim'] ?? ''));
        $estimasi = trim((string)($payload['estimasi_pengiriman'] ?? ''));
        $spek     = array_key_exists('spesifikasi', $payload) ? trim((string)$payload['spesifikasi']) : null;

        $dateObj = \DateTime::createFromFormat('Y-m-d', $estimasi);
        if (
            $donasiId <= 0 ||
            mb_strlen($alamat) < 5 ||
            mb_strlen($alamat) > 500 ||
            ($spek !== null && mb_strlen($spek) > 2000) ||
            !$dateObj ||
            $dateObj->format('Y-m-d') !== $estimasi
        ) {
            http_response_code(422);
            echo json_encode([
                'status'  => 'fail',
                'message' => 'ID donasi, alamat pengirim (5–500 karakter), spesifikasi (maks 2000 karakter), dan tanggal estimasi (YYYY-MM-DD) wajib valid.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $donasiRepo = new DonasiRepository();
        $result     = $donasiRepo->updateDonasiMilikDonatur($donasiId, $authUser['id'], $alamat, $estimasi, $spek);

        if ($result === 'not_found') {
            http_response_code(404);
            echo json_encode(['status' => 'fail', 'message' => 'Data donasi tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($result === 'forbidden') {
            http_response_code(403);
            echo json_encode([
                'status'  => 'forbidden',
                'message' => 'Akses ditolak (403 Forbidden): Anda tidak diizinkan mengubah donasi milik donatur lain.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($result === 'locked') {
            http_response_code(409);
            echo json_encode([
                'status'  => 'fail',
                'message' => 'Pengajuan donasi yang sudah diproses admin tidak dapat diubah lagi.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(200);
        echo json_encode([
            'status'  => 'success',
            'message' => 'Data pengajuan donasi Anda berhasil diperbarui.',
            'data'    => $donasiRepo->getDonasiById($donasiId)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Gagal memperbarui pengajuan donasi.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// =======================================================
// METHOD DELETE: Donatur Membatalkan Pengajuan Miliknya Sendiri (Ownership Check)
// =======================================================
if ($method === 'DELETE') {
    try {
        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $submittedCsrf = (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
            http_response_code(403);
            echo json_encode(['status' => 'forbidden', 'message' => 'Token keamanan CSRF tidak valid.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $donasiId = isset($payload['donasi_id']) ? (int)$payload['donasi_id'] : (int)($payload['id'] ?? $_GET['id'] ?? 0);
        if ($donasiId <= 0) {
            http_response_code(422);
            echo json_encode(['status' => 'fail', 'message' => 'ID donasi tidak valid.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $donasiRepo = new DonasiRepository();
        $result     = $donasiRepo->hapusDonasiMilikDonatur($donasiId, $authUser['id']);

        if ($result === 'not_found') {
            http_response_code(404);
            echo json_encode(['status' => 'fail', 'message' => 'Data donasi tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($result === 'forbidden') {
            http_response_code(403);
            echo json_encode([
                'status'  => 'forbidden',
                'message' => 'Akses ditolak (403 Forbidden): Anda tidak diizinkan membatalkan donasi milik donatur lain.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($result === 'locked') {
            http_response_code(409);
            echo json_encode([
                'status'  => 'fail',
                'message' => 'Pengajuan donasi yang sudah diproses admin tidak dapat dibatalkan.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(200);
        echo json_encode([
            'status'  => 'success',
            'message' => 'Pengajuan donasi berhasil dibatalkan.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Gagal membatalkan pengajuan donasi.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

header('Allow: GET, POST, PUT, PATCH, DELETE');
http_response_code(405);
echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
exit;

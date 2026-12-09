<?php
declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

require_once __DIR__ . '/../classes/AuthMiddleware.php';
AuthMiddleware::startSecureSession();

// =======================================================
// 1. PROTEKSI AUTENTIKASI (401 -> Login) & OTORISASI ADMIN (403 Forbidden)
// =======================================================
$currentUser = AuthMiddleware::currentUser();
if ($currentUser === null) {
    header('Location: login.php?error=unauthorized');
    exit;
}
if ($currentUser['role'] !== AuthMiddleware::ROLE_ADMIN) {
    AuthMiddleware::renderForbiddenPage($currentUser['role']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/update_status.php';
    exit;
}

$csrfToken  = $currentUser['csrf_token'];
$adminId    = $currentUser['id'];
$adminName  = $currentUser['nama_lengkap'];
$adminEmail = $currentUser['email'];

$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// =======================================================
// 2. KONEKSI DATABASE & QUERY PEMANTAUAN DONASI
// =======================================================
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/DonasiRepository.php';

$allStatuses         = DonasiRepository::ALL_STATUSES;
$adminUpdateStatuses = DonasiRepository::ADMIN_UPDATE_STATUSES;

$filterStatus = isset($_GET['status']) ? trim((string)$_GET['status']) : 'ALL';
if ($filterStatus !== 'ALL' && !in_array($filterStatus, $allStatuses, true)) {
    $filterStatus = 'ALL';
}
$searchQuery = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

$donasiList = [];
$stats = [
    'total_transaksi'      => 0,
    'total_menunggu'       => 0,
    'total_disetujui'      => 0,
    'total_ditolak'        => 0,
    'total_donatur'        => 0,
    'total_unit_terkumpul' => 0,
];

try {
    $pdo = Database::getConnection();

    $sql = "SELECT
                d.id,
                d.user_id,
                d.posko_id,
                d.admin_id,
                d.nama_pengirim,
                d.email_pengirim,
                d.alamat_pengirim,
                d.estimasi_pengiriman,
                d.status,
                d.catatan_admin,
                d.created_at,
                d.updated_at,
                p.nama_posko,
                p.kota AS kota_posko,
                dd.nama_barang,
                dd.jumlah,
                dd.satuan,
                dd.spesifikasi,
                dd.foto_barang,
                a.nama_lengkap AS dipantau_oleh
            FROM donasi d
            JOIN posko p ON d.posko_id = p.id
            LEFT JOIN detail_donasi dd ON d.id = dd.donasi_id
            LEFT JOIN users a ON d.admin_id = a.id
            WHERE 1 = 1";

    $queryParams = [];
    if ($filterStatus !== 'ALL') {
        $sql .= " AND d.status = ?";
        $queryParams[] = $filterStatus;
    }
    if ($searchQuery !== '') {
        $like = '%' . $searchQuery . '%';
        $sql .= " AND (d.nama_pengirim LIKE ? OR d.email_pengirim LIKE ? OR p.nama_posko LIKE ? OR COALESCE(dd.nama_barang, '') LIKE ?)";
        $queryParams[] = $like;
        $queryParams[] = $like;
        $queryParams[] = $like;
        $queryParams[] = $like;
    }

    $sql .= " ORDER BY d.created_at DESC, d.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($queryParams);
    $donasiList = $stmt->fetchAll();

    $donasiRepo = new DonasiRepository();
    $stats = $donasiRepo->getStatistikDonasi();
} catch (\PDOException $e) {
    $dbError = 'Gagal memuat data pemantauan dari database.';
}

function e(?string $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function resolveFotoBarangUrl(?string $rawFoto): ?string {
    $foto = trim((string)($rawFoto ?? ''));
    if ($foto === '') {
        return null;
    }
    if (preg_match('#^uploads/donasi/[a-zA-Z0-9._-]+\.(jpg|jpeg|png|webp|gif)$#i', $foto)) {
        return '../' . $foto;
    }
    if (preg_match('#^\.\./uploads/donasi/[a-zA-Z0-9._-]+\.(jpg|jpeg|png|webp|gif)$#i', $foto)) {
        return $foto;
    }
    return null;
}

function statusBadgeClass(string $status): string {
    return match ($status) {
        'disetujui' => 'badge-status-verified',
        'ditolak'   => 'badge-status-rejected',
        default     => 'badge-status-pending',
    };
}

function statusLabel(string $status): string {
    return match ($status) {
        'disetujui' => '✓ DISETUJUI',
        'ditolak'   => '⚠ DITOLAK',
        default     => '• MENUNGGU',
    };
}

$firstItem = !empty($donasiList) ? $donasiList[0] : null;
$firstId   = $firstItem ? (int)$firstItem['id'] : 0;
$firstKode = $firstId > 0 ? ('DNS-' . str_pad((string)$firstId, 4, '0', STR_PAD_LEFT)) : 'DNS-0000';
$firstFoto = $firstItem ? resolveFotoBarangUrl(isset($firstItem['foto_barang']) ? (string)$firstItem['foto_barang'] : null) : null;
$firstStatus = $firstItem ? (string)($firstItem['status'] ?? 'menunggu') : 'menunggu';
$firstBarang = $firstItem ? (string)($firstItem['nama_barang'] ?? 'Pengajuan Donasi') : 'Pilih Pengajuan';
$firstQty    = $firstItem ? ((int)($firstItem['jumlah'] ?? 0) . ' ' . (string)($firstItem['satuan'] ?? 'pcs')) : '0 unit';
$firstPosko  = $firstItem ? (string)($firstItem['nama_posko'] ?? '-') : '-';
$firstKota   = $firstItem && !empty($firstItem['kota_posko']) ? (string)$firstItem['kota_posko'] : 'Tarakan';
$firstDonor  = $firstItem ? (string)($firstItem['nama_pengirim'] ?? '-') : '-';
$firstEmail  = $firstItem ? (string)($firstItem['email_pengirim'] ?? '-') : '-';
$firstAlamat = $firstItem ? (string)($firstItem['alamat_pengirim'] ?? '-') : '-';
$firstAdmin  = $firstItem && !empty($firstItem['dipantau_oleh']) ? (string)$firstItem['dipantau_oleh'] : 'BELUM DIPANTAU';
$firstNote   = $firstItem ? (string)($firstItem['catatan_admin'] ?? '') : '';
$firstEta    = $firstItem && !empty($firstItem['estimasi_pengiriman']) ? date('d M Y', strtotime((string)$firstItem['estimasi_pengiriman'])) : '-';
$firstUpd    = $firstItem && !empty($firstItem['updated_at']) ? date('d M Y H:i', strtotime((string)$firstItem['updated_at'])) : '-';
$firstSpec   = $firstItem && !empty($firstItem['spesifikasi']) ? (string)$firstItem['spesifikasi'] : '-';
$firstDecisionVal = ($firstStatus === 'ditolak') ? 'ditolak' : 'disetujui';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken); ?>">
    <title>Verifikasi Donasi &mdash; Admin Peduli</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;600;700;800&amp;family=JetBrains+Mono:wght@500;600;700&amp;family=Newsreader:opsz,wght@6..72,500;6..72,600;6..72,700&amp;display=swap" rel="stylesheet">

    <link rel="stylesheet" href="../html/css/lenis.css">
    <link rel="stylesheet" href="../html/css/admin.css?v=20261126_2btn">
</head>
<body class="admin-app" data-page="admin-php">

    <div id="adminDrawerBackdrop" class="drawer-backdrop is-hidden" aria-hidden="true"></div>

    <!-- =======================================================
         WORKSPACE 3 KOLOM EDITORIAL-UTILITARIAN (100% TERISOLASI ADMIN)
         ======================================================= -->
    <div class="admin-workspace" id="adminWorkspace">

        <!-- 1. SIDEBAR KIRI INTERAKTIF (FIXED ~242PX, #F5F4F0, TANPA LINK HALAMAN USER) -->
        <aside class="admin-sidebar" id="adminSidebar" aria-label="Sidebar Navigasi Admin">
            <div class="sidebar-brand">
                <a href="index.php" class="brand-serif-link">Admin Peduli</a>
                <button type="button" class="sidebar-collapse-icon" id="btnCloseSidebarMobile" aria-label="Tutup panel navigasi">
                    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2" stroke-width="1.6"></rect>
                        <line x1="9" y1="4" x2="9" y2="20" stroke-width="1.6"></line>
                    </svg>
                </button>
            </div>

            <nav class="sidebar-menu" aria-label="Menu Section Administrator">
                <!-- Grup 1: PEMANTAUAN -->
                <div class="nav-group">
                    <div class="nav-group-header">
                        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke-width="1.6"></circle>
                            <polyline points="10 8 16 12 10 16" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></polyline>
                        </svg>
                        <span class="menu-label">PEMANTAUAN</span>
                    </div>
                    <button type="button" class="sidebar-item" data-admin-section="overview" data-status-filter="ALL" data-label="RINGKASAN-DATA">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">RINGKASAN DATA</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                        <span class="sidebar-meta-num" id="cardTotalTransaksi"><?= (int)$stats['total_transaksi']; ?></span>
                    </button>
                    <button type="button" class="sidebar-item" data-admin-section="activity-log" data-status-filter="ALL" data-label="RIWAYAT-VERIFIKASI">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">RIWAYAT VERIFIKASI</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                    </button>
                    <button type="button" class="sidebar-item" data-admin-section="unit-value" data-status-filter="ALL" data-label="JUMLAH-UNIT">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">JUMLAH &amp; UNIT</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                        <span class="sidebar-meta-num" id="cardTotalUnit"><?= (int)$stats['total_unit_terkumpul']; ?></span>
                    </button>
                </div>

                <!-- Grup 2: DATA ISIAN FORM (Sesuai 3 Bagian Form Ketikan Donatur) -->
                <div class="nav-group">
                    <div class="nav-group-header">
                        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <rect x="9" y="3" width="6" height="5" rx="1" stroke-width="1.6"></rect>
                            <rect x="3" y="15" width="6" height="5" rx="1" stroke-width="1.6"></rect>
                            <rect x="15" y="15" width="6" height="5" rx="1" stroke-width="1.6"></rect>
                            <path d="M12 8v4M6 15v-3h12v3" stroke-width="1.6" stroke-linecap="round"></path>
                        </svg>
                        <span class="menu-label">DATA ISIAN FORM</span>
                    </div>
                    <button type="button" class="sidebar-item" data-admin-section="posko" data-status-filter="ALL" data-label="DATA-PENGIRIM">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">DATA PENGIRIM</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                    </button>
                    <button type="button" class="sidebar-item" data-admin-section="logistik" data-status-filter="ALL" data-label="RINCIAN-BARANG">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">RINCIAN BARANG</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                    </button>
                    <button type="button" class="sidebar-item" data-admin-section="jadwal" data-status-filter="ALL" data-label="POSKO-JADWAL">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">POSKO &amp; JADWAL</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                    </button>
                </div>

                <!-- Grup 3: KONTROL STATUS (Keputusan Status Tersinkron dengan Panel Kanan) -->
                <div class="nav-group">
                    <div class="nav-group-header">
                        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke-width="1.6"></circle>
                            <path d="M9.5 12h5M12.5 9.5L15 12l-2.5 2.5" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></path>
                        </svg>
                        <span class="menu-label">KONTROL STATUS</span>
                    </div>
                    <button type="button" class="sidebar-item" data-admin-section="menunggu" data-status-filter="menunggu" data-label="MENUNGGU">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">MENUNGGU</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                        <span class="sidebar-meta-num" id="sidebarPendingCount"><?= (int)$stats['total_menunggu']; ?></span>
                    </button>
                    <button type="button" class="sidebar-item" data-admin-section="disetujui" data-status-filter="disetujui" data-label="DISETUJUI" data-sync-decision="disetujui">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">DISETUJUI</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                        <span class="sidebar-meta-num" id="cardTotalDisetujui"><?= (int)$stats['total_disetujui']; ?></span>
                    </button>
                    <button type="button" class="sidebar-item" data-admin-section="ditolak" data-status-filter="ditolak" data-label="DITOLAK" data-sync-decision="ditolak">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text">DITOLAK</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                        <span class="sidebar-meta-num" id="cardTotalDitolak"><?= (int)$stats['total_ditolak']; ?></span>
                    </button>
                    <button type="button" class="sidebar-item active" aria-current="page" data-admin-section="verifikasi" data-status-filter="ALL" data-label="VERIFIKASI">
                        <span class="sidebar-item-label-wrap">
                            <span class="sidebar-item-text terminal-active-path">../VERIFIKASI</span>
                            <span class="terminal-cursor-box" aria-hidden="true">&#9608;</span>
                        </span>
                    </button>
                </div>
            </nav>

            <div class="sidebar-footer">
                <div class="user-profile-badge">
                    <div class="avatar-circle" aria-hidden="true">
                        <?= e(strtoupper(substr($adminName, 0, 1))); ?>
                    </div>
                    <div class="user-info">
                        <strong class="user-name">Hi, <?= e($adminName); ?></strong>
                        <span class="user-role"><?= e($adminEmail); ?></span>
                    </div>
                </div>
                <form action="logout.php" method="POST" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken); ?>">
                    <button type="submit" class="btn-logout" title="Keluar dari sesi admin">
                        <span>KELUAR</span>
                    </button>
                </form>
            </div>
        </aside>

        <!-- SHELL UTAMA: CANVAS TENGAH + INSPECTOR KANAN -->
        <div class="admin-surface-shell" id="adminSurfaceShell">

            <!-- 2. AREA KONTEN UTAMA (TENGAH, FLUID, #FFFFFF) -->
            <div class="admin-main-wrapper">

                <header class="admin-mobile-bar">
                    <button type="button" class="btn-toggle-sidebar" id="btnToggleSidebar" aria-label="Buka menu navigasi">
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                        <span>MENU</span>
                    </button>

                    <span class="mobile-bar-status">ADMIN: <strong><?= e($adminName); ?></strong> (#<?= $adminId; ?>)</span>

                    <button type="button" class="btn-toggle-inspector" id="btnToggleInspectorMobile" aria-label="Buka panel detail item">
                        <span>DETAIL ITEM</span>
                    </button>
                </header>

                <main class="admin-content-area">

                    <?php if (isset($dbError)): ?>
                        <div class="alert-box alert-danger" role="alert">
                            <strong>KESALAHAN DATABASE:</strong>
                            <span><?= e($dbError); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($flashSuccess !== null): ?>
                        <div class="alert-box alert-success" role="status">
                            <span><?= e((string)$flashSuccess); ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($flashError !== null): ?>
                        <div class="alert-box alert-danger" role="alert">
                            <span><?= e((string)$flashError); ?></span>
                        </div>
                    <?php endif; ?>

                    <div class="editorial-page-header">
                        <div class="editorial-header-copy">
                            <p class="editorial-breadcrumb" id="sectionBreadcrumb">KONTROL STATUS <span>/</span> VERIFIKASI DONASI</p>
                            <h1 class="editorial-h1" id="panelDonasiTitle">Verifikasi Donasi</h1>
                            <p class="editorial-subtitle" id="sectionSubtitle">Paket logistik bantuan yang diajukan donatur ke posko darurat. Keputusan verifikasi diatur per pengajuan di panel detail kanan.</p>
                        </div>
                        <div class="editorial-header-actions">
                            <a href="index.php" class="btn-cta-primary">
                                <span>SINKRONKAN DATA POSKO</span>
                                <span aria-hidden="true">&#8599;</span>
                            </a>
                        </div>
                    </div>

                    <div class="section-context-bar" id="sectionContextBar">
                        <div class="context-metrics-row" id="contextMetricsRow">
                            <div class="context-metric-pill">
                                <span class="context-metric-label">TOTAL PENGAJUAN:</span>
                                <strong class="context-metric-val" id="ctxTotalPengajuan"><?= (int)$stats['total_transaksi']; ?></strong>
                            </div>
                            <div class="context-metric-pill">
                                <span class="context-metric-label">TOTAL UNIT BARANG:</span>
                                <strong class="context-metric-val" id="ctxTotalUnit"><?= (int)$stats['total_unit_terkumpul']; ?></strong>
                            </div>
                            <div class="context-metric-pill">
                                <span class="context-metric-label">MENUNGGU VERIFIKASI:</span>
                                <strong class="context-metric-val" id="ctxTotalMenunggu"><?= (int)$stats['total_menunggu']; ?></strong>
                            </div>
                        </div>
                        <span class="status-badge badge-status-pending" id="ctxModeBadge">MODE: VERIFIKASI DONASI</span>
                    </div>

                    <div class="editorial-filter-bar">
                        <div class="filter-tabs-list" role="tablist" aria-label="Filter Status Pengajuan Donasi">
                            <button type="button" role="tab" class="filter-tab-item <?= $filterStatus === 'ALL' ? 'active' : ''; ?>" aria-selected="<?= $filterStatus === 'ALL' ? 'true' : 'false'; ?>" data-status-tab="ALL">
                                <span>SEMUA</span>
                                <span class="tab-dot" aria-hidden="true">&middot;</span>
                                <span class="tab-count" id="tabCountAll"><?= (int)$stats['total_transaksi']; ?></span>
                            </button>
                            <button type="button" role="tab" class="filter-tab-item <?= $filterStatus === 'disetujui' ? 'active' : ''; ?>" aria-selected="<?= $filterStatus === 'disetujui' ? 'true' : 'false'; ?>" data-status-tab="disetujui">
                                <span>DISETUJUI</span>
                                <span class="tab-dot" aria-hidden="true">&middot;</span>
                                <span class="tab-count" id="tabCountApproved"><?= (int)$stats['total_disetujui']; ?></span>
                            </button>
                            <button type="button" role="tab" class="filter-tab-item <?= $filterStatus === 'ditolak' ? 'active' : ''; ?>" aria-selected="<?= $filterStatus === 'ditolak' ? 'true' : 'false'; ?>" data-status-tab="ditolak">
                                <span>DITOLAK</span>
                                <span class="tab-dot" aria-hidden="true">&middot;</span>
                                <span class="tab-count" id="tabCountRejected"><?= (int)$stats['total_ditolak']; ?></span>
                            </button>
                            <button type="button" role="tab" class="filter-tab-item <?= $filterStatus === 'menunggu' ? 'active' : ''; ?>" aria-selected="<?= $filterStatus === 'menunggu' ? 'true' : 'false'; ?>" data-status-tab="menunggu">
                                <span>MENUNGGU</span>
                                <span class="tab-dot" aria-hidden="true">&middot;</span>
                                <span class="tab-count" id="tabCountPending"><?= (int)$stats['total_menunggu']; ?></span>
                            </button>
                        </div>

                        <search aria-label="Filter dan Pencarian Pengajuan Donasi" class="editorial-search-region">
                            <form action="index.php" method="GET" class="panel-controls" id="filterFormAdmin">
                                <div class="search-input-box">
                                    <label for="searchDonaturInput" class="visually-hidden">Cari pengirim, barang, atau posko</label>
                                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <circle cx="11" cy="11" r="7" stroke-width="1.8"></circle>
                                        <path stroke-linecap="round" stroke-width="1.8" d="M20 20l-4-4"></path>
                                    </svg>
                                    <input type="search" id="searchDonaturInput" name="q" value="<?= e($searchQuery); ?>" placeholder="Cari pengirim, barang, posko..." autocorrect="off" autocapitalize="none" spellcheck="false" class="form-search">
                                </div>

                                <div class="visually-hidden">
                                    <label for="filterStatusDonasi">Filter Status Donasi</label>
                                    <select id="filterStatusDonasi" name="status" class="form-select-filter">
                                        <option value="ALL" <?= $filterStatus === 'ALL' ? 'selected' : ''; ?>>Semua Status</option>
                                        <option value="menunggu" <?= $filterStatus === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                                        <option value="disetujui" <?= $filterStatus === 'disetujui' ? 'selected' : ''; ?>>Disetujui</option>
                                        <option value="ditolak" <?= $filterStatus === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                                    </select>
                                    <button type="submit">Terapkan</button>
                                </div>
                            </form>
                        </search>
                    </div>

                    <span id="cardTotalMenunggu" class="visually-hidden"><?= (int)$stats['total_menunggu']; ?></span>

                    <!-- GRID KARTU 3 KOLOM SSR -->
                    <section class="editorial-cards-section" aria-label="Daftar Kartu Pengajuan Donasi">
                        <div id="donasiCardGrid" class="donasi-card-grid">
                            <?php if (empty($donasiList)): ?>
                                <article class="donasi-card donasi-card-empty">
                                    <div class="card-strip">
                                        <span class="strip-category">KOSONG</span>
                                        <span class="strip-meta">0 DATA</span>
                                    </div>
                                    <div class="card-main-body">
                                        <div class="card-title-row">
                                            <div class="card-icon-box" aria-hidden="true"><span>&mdash;</span></div>
                                            <div class="card-heading-group">
                                                <h3 class="card-item-title">Tidak Ada Pengajuan</h3>
                                                <p class="card-item-subtitle">Belum ada data sesuai filter</p>
                                            </div>
                                        </div>
                                        <p class="card-item-desc">Ubah kata kunci pencarian atau pilih tab ALL untuk menampilkan seluruh pengajuan donasi.</p>
                                    </div>
                                    <footer class="card-footer-row">
                                        <span class="status-badge badge-status-pending">&bull; IDLE</span>
                                        <span class="card-footer-meta">READY</span>
                                    </footer>
                                </article>
                            <?php else: ?>
                                <?php foreach ($donasiList as $idx => $d): ?>
                                    <?php
                                        $idDonasi     = (int)$d['id'];
                                        $kodeResi     = 'DNS-' . str_pad((string)$idDonasi, 4, '0', STR_PAD_LEFT);
                                        $fotoUrl      = resolveFotoBarangUrl(isset($d['foto_barang']) ? (string)$d['foto_barang'] : null);
                                        $statusVal    = (string)($d['status'] ?? 'menunggu');
                                        $dipantauOleh = !empty($d['dipantau_oleh']) ? (string)$d['dipantau_oleh'] : 'BELUM DIPANTAU';
                                        $catatanAdmin = (string)($d['catatan_admin'] ?? '');
                                        $estimasiFmt  = !empty($d['estimasi_pengiriman']) ? date('d M Y', strtotime((string)$d['estimasi_pengiriman'])) : '-';
                                        $updatedFmt   = !empty($d['updated_at']) ? date('d M Y H:i', strtotime((string)$d['updated_at'])) : '-';
                                        $createdFmt   = !empty($d['created_at']) ? date('d M Y H:i', strtotime((string)$d['created_at'])) : '-';
                                        $namaBarang   = (string)($d['nama_barang'] ?? 'Logistik Bantuan');
                                        $jumlahBarang = (int)($d['jumlah'] ?? 0);
                                        $satuanBarang = (string)($d['satuan'] ?? 'pcs');
                                        $spesifikasi  = (string)($d['spesifikasi'] ?? '');
                                        $namaPosko    = (string)($d['nama_posko'] ?? 'Posko Bencana');
                                        $kotaPosko    = !empty($d['kota_posko']) ? (string)$d['kota_posko'] : 'Tarakan';
                                        $namaDonor    = (string)($d['nama_pengirim'] ?? 'Donatur');
                                        $emailDonor   = (string)($d['email_pengirim'] ?? '-');
                                        $alamatDonor  = (string)($d['alamat_pengirim'] ?? '-');
                                        $donorInitial = strtoupper(substr(trim($namaDonor), 0, 1)) ?: 'D';
                                        $searchIndex  = strtolower($kodeResi . ' ' . $namaDonor . ' ' . $emailDonor . ' ' . $namaPosko . ' ' . $namaBarang);
                                        $stripMetaCls = ($statusVal === 'ditolak') ? 'strip-meta is-alert' : 'strip-meta';
                                        $stripMetaTxt = ($statusVal === 'ditolak') ? ('PERLU TINJAUAN · ' . $estimasiFmt) : ('EST. ' . $estimasiFmt);
                                    ?>
                                    <article class="donasi-card donasi-row <?= $idx === 0 ? 'is-selected' : ''; ?>"
                                        tabindex="0"
                                        data-id="<?= $idDonasi; ?>"
                                        data-kode="<?= e($kodeResi); ?>"
                                        data-status="<?= e($statusVal); ?>"
                                        data-barang="<?= e($namaBarang); ?>"
                                        data-jumlah="<?= $jumlahBarang; ?>"
                                        data-satuan="<?= e($satuanBarang); ?>"
                                        data-spesifikasi="<?= e($spesifikasi); ?>"
                                        data-pengirim="<?= e($namaDonor); ?>"
                                        data-email="<?= e($emailDonor); ?>"
                                        data-alamat="<?= e($alamatDonor); ?>"
                                        data-posko="<?= e($namaPosko); ?>"
                                        data-kota="<?= e($kotaPosko); ?>"
                                        data-estimasi="<?= e($estimasiFmt); ?>"
                                        data-created="<?= e($createdFmt); ?>"
                                        data-updated="<?= e($updatedFmt); ?>"
                                        data-admin="<?= e($dipantauOleh); ?>"
                                        data-catatan="<?= e($catatanAdmin); ?>"
                                        data-foto="<?= e($fotoUrl ?? ''); ?>"
                                        data-search="<?= e($searchIndex); ?>">

                                        <div class="card-strip">
                                            <span class="strip-category"><?= e($kodeResi); ?></span>
                                            <span class="<?= e($stripMetaCls); ?>" id="strip-meta-<?= $idDonasi; ?>"><?= e($stripMetaTxt); ?></span>
                                        </div>

                                        <div class="card-main-body">
                                            <div class="card-title-row">
                                                <div class="card-icon-box">
                                                    <?php if ($fotoUrl !== null): ?>
                                                        <img src="<?= e($fotoUrl); ?>" alt="Foto <?= e($namaBarang); ?>" class="card-thumb-img" loading="lazy">
                                                    <?php else: ?>
                                                        <span aria-hidden="true"><?= e(strtoupper(substr($namaBarang, 0, 2))); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="card-heading-group">
                                                    <h3 class="card-item-title"><?= e($namaBarang); ?></h3>
                                                    <p class="card-item-subtitle"><?= $jumlahBarang; ?> <?= e($satuanBarang); ?> &middot; <?= e($namaDonor); ?></p>
                                                </div>
                                            </div>

                                            <p class="card-item-desc">
                                                <?= e($namaPosko); ?><?= $spesifikasi !== '' ? ' &mdash; ' . e($spesifikasi) : ''; ?>
                                            </p>
                                        </div>

                                        <footer class="card-footer-row">
                                            <span class="status-badge <?= statusBadgeClass($statusVal); ?>" id="badge-donasi-<?= $idDonasi; ?>">
                                                <?= e(statusLabel($statusVal)); ?>
                                            </span>

                                            <div class="card-footer-right">
                                                <?php if ($fotoUrl !== null): ?>
                                                    <button type="button"
                                                        class="btn-proof-preview card-photo-trigger"
                                                        data-img="<?= e($fotoUrl); ?>"
                                                        data-donor="<?= e($namaDonor); ?>"
                                                        data-barang="<?= e($namaBarang . ' (' . $jumlahBarang . ' ' . $satuanBarang . ')'); ?>"
                                                        data-posko="<?= e($namaPosko); ?>"
                                                        data-kode="<?= e($kodeResi); ?>">
                                                        FOTO &#8599;
                                                    </button>
                                                <?php endif; ?>
                                                <span class="card-avatar-chip" title="Donatur: <?= e($namaDonor); ?>"><?= e($donorInitial); ?></span>
                                            </div>
                                        </footer>
                                    </article>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </section>

                </main>
            </div>

            <!-- 3. PANEL DETAIL / INSPECTOR KANAN (FIXED ~336PX, #F9F8F6) -->
            <aside class="admin-inspector" id="adminInspector" aria-label="Panel Detail Pengajuan Terpilih">
                <div class="inspector-top-bar">
                    <span class="inspector-eyebrow">PENGAJUAN TERPILIH</span>
                    <button type="button" class="inspector-close-btn" id="btnCloseInspector" aria-label="Tutup panel detail">&times;</button>
                </div>

                <div class="inspector-hero">
                    <div class="inspector-icon-box" id="inspectorIconBox">
                        <?php if ($firstFoto !== null): ?>
                            <img id="inspectorThumbImg" src="<?= e($firstFoto); ?>" alt="Thumbnail barang donasi" class="inspector-thumb-img">
                            <span id="inspectorIconFallback" class="inspector-icon-fallback is-hidden" aria-hidden="true">DNS</span>
                        <?php else: ?>
                            <img id="inspectorThumbImg" src="data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA=" alt="Thumbnail barang donasi" class="inspector-thumb-img is-hidden">
                            <span id="inspectorIconFallback" class="inspector-icon-fallback" aria-hidden="true"><?= e(strtoupper(substr($firstBarang, 0, 2))); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="inspector-hero-text">
                        <h2 class="inspector-serif-title" id="inspectorItemTitle"><?= e($firstBarang); ?></h2>
                        <p class="inspector-sub-meta" id="inspectorItemSubtitle"><?= e($firstKode . ' · ' . $firstQty); ?></p>
                    </div>
                </div>

                <?php
                    $alertClass = match ($firstStatus) {
                        'disetujui' => 'inspector-alert-box alert-approved',
                        'ditolak'   => 'inspector-alert-box alert-rejected',
                        default     => 'inspector-alert-box alert-neutral',
                    };
                    $alertTitle = match ($firstStatus) {
                        'disetujui' => '✓ PENGAJUAN DISETUJUI POSKO',
                        'ditolak'   => '⚠ PENGAJUAN DITOLAK / PERLU PERHATIAN',
                        default     => '• MENUNGGU VERIFIKASI PETUGAS',
                    };
                    $alertDesc = match ($firstStatus) {
                        'disetujui' => 'Pengajuan logistik telah disetujui dan siap disalurkan ke posko tujuan.',
                        'ditolak'   => 'Pengajuan tidak memenuhi kriteria kelayakan logistik posko.',
                        default     => 'Tinjau kelayakan barang dan jadwal pengiriman, lalu klik tombol Disetujui atau Ditolak di bawah ini.',
                    };
                ?>
                <div class="<?= e($alertClass); ?>" id="inspectorAlertBox">
                    <p class="inspector-alert-label" id="inspectorAlertTitle"><?= e($alertTitle); ?></p>
                    <p class="inspector-alert-desc" id="inspectorAlertDesc"><?= e($alertDesc); ?></p>
                </div>

                <form action="update_status.php" method="POST" class="form-update-donasi inspector-form" id="inspectorUpdateForm" data-donasi-id="<?= $firstId; ?>" aria-label="Form keputusan verifikasi pengajuan">
                    <input type="hidden" name="csrf_token" id="inspectorCsrfInput" value="<?= e($csrfToken); ?>">
                    <input type="hidden" name="donasi_id" id="inspectorDonasiIdInput" value="<?= $firstId; ?>">
                    <input type="hidden" name="status" id="inspectorStatusInput" value="<?= e($firstDecisionVal); ?>">

                    <div class="inspector-form-grid">
                        <div class="update-field-group">
                            <span class="update-field-label">KEPUTUSAN STATUS</span>
                            <div class="decision-switch-grid" role="group" aria-label="Pilih Keputusan Status Verifikasi">
                                <button type="submit" name="status_btn" value="disetujui" class="decision-option-btn <?= $firstDecisionVal === 'disetujui' ? 'is-active' : ''; ?>" id="btnDecisionApprove" data-decision-val="disetujui">
                                    <span class="decision-label-text"><?= $firstDecisionVal === 'disetujui' ? '../DISETUJUI' : 'DISETUJUI'; ?></span>
                                    <span class="decision-cursor" aria-hidden="true">&#9608;</span>
                                </button>
                                <button type="submit" name="status_btn" value="ditolak" class="decision-option-btn <?= $firstDecisionVal === 'ditolak' ? 'is-active' : ''; ?>" id="btnDecisionReject" data-decision-val="ditolak">
                                    <span class="decision-label-text"><?= $firstDecisionVal === 'ditolak' ? '../DITOLAK' : 'DITOLAK'; ?></span>
                                    <span class="decision-cursor" aria-hidden="true">&#9608;</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>

                <div class="inspector-section">
                    <h3 class="inspector-section-label">RINCIAN BARANG &amp; TUJUAN (KETIKAN FORM)</h3>

                    <div class="inspector-mini-card">
                        <div class="mini-card-avatar" aria-hidden="true">P</div>
                        <div class="mini-card-copy">
                            <strong id="inspectorPoskoName"><?= e($firstPosko); ?></strong>
                            <span id="inspectorPoskoKota">POSKO TUJUAN (KETIKAN DONATUR)</span>
                        </div>
                        <span class="status-badge <?= statusBadgeClass($firstStatus); ?>" id="inspectorStatusBadge"><?= e(statusLabel($firstStatus)); ?></span>
                    </div>

                    <div class="inspector-mini-card">
                        <div class="mini-card-avatar" aria-hidden="true">Q</div>
                        <div class="mini-card-copy">
                            <strong id="inspectorQtyInfo"><?= e($firstQty); ?></strong>
                            <span id="inspectorEtaInfo">EST. <?= e($firstEta); ?></span>
                        </div>
                        <span class="status-badge badge-status-pending" id="inspectorCodeBadge"><?= e($firstKode); ?></span>
                    </div>
                </div>

                <div class="inspector-section">
                    <h3 class="inspector-section-label">IDENTITAS PENGIRIM &amp; SPESIFIKASI</h3>

                    <dl class="inspector-kv-list">
                        <div class="kv-row">
                            <dt>Nama Donatur</dt>
                            <dd id="inspectorDonorName"><?= e($firstDonor); ?></dd>
                        </div>
                        <div class="kv-row">
                            <dt>Email / Gmail</dt>
                            <dd id="inspectorDonorEmail"><?= e($firstEmail); ?></dd>
                        </div>
                        <div class="kv-row">
                            <dt>Alamat Pengirim</dt>
                            <dd id="inspectorDonorAddress"><?= e($firstAlamat); ?></dd>
                        </div>
                        <div class="kv-row">
                            <dt>Spesifikasi</dt>
                            <dd id="inspectorSpecText"><?= e($firstSpec); ?></dd>
                        </div>
                        <div class="kv-row">
                            <dt>Dipantau Oleh</dt>
                            <dd id="inspectorAdminName"><?= e($firstAdmin); ?></dd>
                        </div>
                        <div class="kv-row">
                            <dt>Waktu Update</dt>
                            <dd id="inspectorUpdatedTime"><?= e($firstUpd); ?></dd>
                        </div>
                    </dl>
                </div>

                <div class="inspector-footer">
                    <button type="button"
                        class="inspector-footer-link btn-proof-preview"
                        id="btnInspectorOpenPhoto"
                        data-img="<?= e($firstFoto ?? ''); ?>"
                        data-donor="<?= e($firstDonor); ?>"
                        data-barang="<?= e($firstBarang . ' (' . $firstQty . ')'); ?>"
                        data-posko="<?= e($firstPosko); ?>"
                        data-kode="<?= e($firstKode); ?>">
                        <span>LIHAT BUKTI FOTO BARANG</span>
                        <span aria-hidden="true">&#8599;</span>
                    </button>
                </div>
            </aside>

        </div>
    </div>

    <!-- MODAL PRATINJAU FOTO BARANG DONASI -->
    <div id="modalBuktiTransfer" class="modal-backdrop is-hidden" role="dialog" aria-modal="true" aria-labelledby="modalTitleProof">
        <div class="modal-window">
            <div class="modal-header">
                <div>
                    <p class="editorial-breadcrumb">INSPECTOR <span>/</span> BUKTI FOTO FISIK</p>
                    <h3 id="modalTitleProof" class="modal-title">Pratinjau Foto Kondisi Barang</h3>
                    <p class="modal-subtitle">Kode Pengajuan: <strong id="modalKodeDonasi">-</strong></p>
                </div>
                <button type="button" class="modal-btn-close" id="btnCloseModalProof" aria-label="Tutup Pratinjau">&times;</button>
            </div>

            <div class="modal-body">
                <div class="modal-image-wrapper">
                    <img id="modalImgProof" src="data:image/gif;base64,R0lGODlhAQABAAAAACwAAAAAAQABAAA=" alt="Foto Barang Donasi" class="modal-proof-img">
                </div>
                <div class="modal-details-bar">
                    <div class="modal-detail-item">
                        <span>PENGIRIM</span>
                        <strong id="modalDonorName">-</strong>
                    </div>
                    <div class="modal-detail-item">
                        <span>BARANG &amp; JUMLAH</span>
                        <strong id="modalBarangInfo">-</strong>
                    </div>
                    <div class="modal-detail-item">
                        <span>POSKO TUJUAN</span>
                        <strong id="modalPoskoInfo">-</strong>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <a id="btnBukaGambarTab" href="index.php" target="_blank" rel="noopener noreferrer" class="btn-open-tab">
                    BUKA UKURAN PENUH &#8599;
                </a>
                <button type="button" class="btn-close-secondary" id="btnCloseModalProofBottom">TUTUP</button>
            </div>
        </div>
    </div>

    <!-- NOTIFIKASI STATUS LIVE -->
    <div id="toastContainer" class="toast-stack" role="status" aria-live="polite"></div>

    <script src="../html/js/lenis.min.js"></script>
    <script src="../html/js/smooth-scroll.js"></script>
    <script src="../html/js/admin.js?v=20261126_idmenu"></script>
</body>
</html>

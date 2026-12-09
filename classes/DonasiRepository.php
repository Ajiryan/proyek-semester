<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class DonasiRepository {
    /**
     * Seluruh status valid di tabel `donasi` (status awal donatur + hasil keputusan admin)
     */
    public const ALL_STATUSES = ['menunggu', 'disetujui', 'ditolak'];

    /**
     * Whitelist status yang boleh dipilih/diubah oleh Admin
     */
    public const ADMIN_UPDATE_STATUSES = ['disetujui', 'ditolak'];

    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * Mengambil daftar pengajuan donasi lengkap (khusus Admin)
     */
    public function getAllDonasi(?string $statusFilter = null, ?string $search = null): array {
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
                    p.alamat_posko,
                    p.kota AS kota_posko,
                    dd.id AS detail_id,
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

        $params = [];

        if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'ALL') {
            if (in_array($statusFilter, self::ALL_STATUSES, true)) {
                $sql .= " AND d.status = ?";
                $params[] = $statusFilter;
            }
        }

        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $sql .= " AND (d.nama_pengirim LIKE ? OR d.email_pengirim LIKE ? OR p.nama_posko LIKE ? OR COALESCE(dd.nama_barang, '') LIKE ?)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= " ORDER BY d.created_at DESC, d.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Mengambil satu baris donasi berdasarkan ID
     */
    public function getDonasiById(int $id): ?array {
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
                WHERE d.id = ?
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Mengambil riwayat donasi milik donatur tertentu (Pengecekan kepemilikan: WHERE d.user_id = ?)
     */
    public function getDonasiByDonatur(int $userId): array {
        $sql = "SELECT
                    d.id,
                    d.user_id,
                    d.posko_id,
                    d.nama_pengirim,
                    d.email_pengirim,
                    d.alamat_pengirim,
                    d.estimasi_pengiriman,
                    d.status,
                    d.catatan_admin,
                    d.created_at,
                    d.updated_at,
                    p.nama_posko,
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
                WHERE d.user_id = ?
                ORDER BY d.created_at DESC, d.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Memperbarui jadwal/alamat pengajuan donasi milik donatur sendiri (Ownership Enforcement: WHERE id = ? AND user_id = ?)
     * Mengembalikan: 'ok' | 'not_found' | 'forbidden' | 'locked'
     */
    public function updateDonasiMilikDonatur(int $donasiId, int $ownerUserId, string $alamatPengirim, string $estimasiPengiriman, ?string $spesifikasi = null): string {
        $this->db->beginTransaction();
        try {
            $check = $this->db->prepare("SELECT id, user_id, status FROM donasi WHERE id = ? LIMIT 1 FOR UPDATE");
            $check->execute([$donasiId]);
            $existing = $check->fetch();

            if (!$existing) {
                $this->db->rollBack();
                return 'not_found';
            }
            if ((int)$existing['user_id'] !== $ownerUserId) {
                $this->db->rollBack();
                return 'forbidden';
            }
            if ((string)$existing['status'] !== 'menunggu') {
                $this->db->rollBack();
                return 'locked';
            }

            $upd = $this->db->prepare("UPDATE donasi SET alamat_pengirim = ?, estimasi_pengiriman = ? WHERE id = ? AND user_id = ? AND status = 'menunggu'");
            $upd->execute([$alamatPengirim, $estimasiPengiriman, $donasiId, $ownerUserId]);

            if ($spesifikasi !== null) {
                $updDetail = $this->db->prepare("UPDATE detail_donasi SET spesifikasi = ? WHERE donasi_id = ?");
                $updDetail->execute([$spesifikasi !== '' ? $spesifikasi : null, $donasiId]);
            }

            $this->db->commit();
            return 'ok';
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Membatalkan/menghapus pengajuan donasi milik donatur sendiri selama masih 'menunggu' (WHERE id = ? AND user_id = ?)
     * Mengembalikan: 'ok' | 'not_found' | 'forbidden' | 'locked'
     */
    public function hapusDonasiMilikDonatur(int $donasiId, int $ownerUserId): string {
        $check = $this->db->prepare("SELECT id, user_id, status FROM donasi WHERE id = ? LIMIT 1");
        $check->execute([$donasiId]);
        $existing = $check->fetch();

        if (!$existing) {
            return 'not_found';
        }
        if ((int)$existing['user_id'] !== $ownerUserId) {
            return 'forbidden';
        }
        if ((string)$existing['status'] !== 'menunggu') {
            return 'locked';
        }

        $del = $this->db->prepare("DELETE FROM donasi WHERE id = ? AND user_id = ? AND status = 'menunggu'");
        $del->execute([$donasiId, $ownerUserId]);
        if ($del->rowCount() === 0) {
            return 'locked';
        }
        return 'ok';
    }

    /**
     * Memetakan nama/slug posko dari form donatur ke ID tabel `posko`
     */
    public function resolvePoskoId(int|string $poskoInput): int {
        if (is_int($poskoInput) || ctype_digit((string)$poskoInput)) {
            $id = (int)$poskoInput;
            if ($id > 0) {
                $check = $this->db->prepare("SELECT id FROM posko WHERE id = ? LIMIT 1");
                $check->execute([$id]);
                $found = $check->fetchColumn();
                if ($found !== false) {
                    return (int)$found;
                }
            }
        }

        $trimmedPosko = (string)preg_replace('/\s+/u', ' ', trim((string)$poskoInput));
        $raw = mb_strtolower($trimmedPosko);
        if ($raw !== '') {
            // 1. Cek kecocokan persis dengan nama posko yang diketik donatur
            $exactStmt = $this->db->prepare("SELECT id FROM posko WHERE LOWER(nama_posko) = ? LIMIT 1");
            $exactStmt->execute([$raw]);
            $exactFound = $exactStmt->fetchColumn();
            if ($exactFound !== false) {
                return (int)$exactFound;
            }

            // 2. Simpan langsung teks ketikan posko dari donatur dengan batas kuota tabel posko agar tidak terjadi table flooding
            if (mb_strlen($trimmedPosko) >= 2) {
                $countStmt = $this->db->query("SELECT COUNT(*) FROM posko");
                $totalPoskoRows = $countStmt ? (int)$countStmt->fetchColumn() : 0;
                if ($totalPoskoRows < 500) {
                    $cleanPoskoName = mb_substr($trimmedPosko, 0, 150);
                    $insCustom = $this->db->prepare("INSERT INTO posko (nama_posko, alamat_posko, kota, status) VALUES (?, ?, ?, 'aktif')");
                    $insCustom->execute([$cleanPoskoName, 'Input ketikan langsung dari form donatur', 'Sesuai Ketikan Donatur']);
                    return (int)$this->db->lastInsertId();
                }
            }
        }

        $fallbackStmt = $this->db->prepare("SELECT id FROM posko WHERE status = 'aktif' ORDER BY id ASC LIMIT 1");
        $fallbackStmt->execute();
        $fallback = $fallbackStmt->fetchColumn();
        if ($fallback !== false) {
            return (int)$fallback;
        }

        $ins = $this->db->prepare("INSERT INTO posko (nama_posko, alamat_posko, kota, status) VALUES (?, ?, ?, 'aktif')");
        $ins->execute(['Posko 1: Mako BPBD Kota Tarakan', 'Jl. Pangeran Diponegoro, Sebengkok', 'Tarakan']);
        return (int)$this->db->lastInsertId();
    }

    /**
     * Menyimpan pengajuan donasi baru beserta detail_donasi dalam satu transaksi (status awal: 'menunggu')
     */
    public function tambahDonasiBaru(array $donasiData, array $detailData): int|false {
        $this->db->beginTransaction();
        try {
            $sqlDonasi = "INSERT INTO donasi (user_id, posko_id, admin_id, nama_pengirim, email_pengirim, alamat_pengirim, estimasi_pengiriman, status, catatan_admin)
                          VALUES (?, ?, NULL, ?, ?, ?, ?, 'menunggu', NULL)";
            $stmtDonasi = $this->db->prepare($sqlDonasi);
            $stmtDonasi->execute([
                (int)$donasiData['user_id'],
                (int)$donasiData['posko_id'],
                (string)$donasiData['nama_pengirim'],
                (string)$donasiData['email_pengirim'],
                (string)$donasiData['alamat_pengirim'],
                (string)$donasiData['estimasi_pengiriman']
            ]);

            $donasiId = (int)$this->db->lastInsertId();

            $sqlDetail = "INSERT INTO detail_donasi (donasi_id, nama_barang, jumlah, satuan, spesifikasi, foto_barang)
                          VALUES (?, ?, ?, ?, ?, ?)";
            $stmtDetail = $this->db->prepare($sqlDetail);
            $stmtDetail->execute([
                $donasiId,
                (string)$detailData['nama_barang'],
                (int)$detailData['jumlah'],
                (string)($detailData['satuan'] ?? 'unit'),
                $detailData['spesifikasi'] !== '' ? (string)$detailData['spesifikasi'] : null,
                (string)($detailData['foto_barang'] ?? '')
            ]);

            $this->db->commit();
            return $donasiId;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mengubah status pengajuan donasi oleh Admin menggunakan Prepared Statement.
     * Hanya menerima nilai status dari whitelist ADMIN_UPDATE_STATUSES: ['disetujui', 'ditolak'].
     */
    public function updateStatusDonasi(int $donasiId, string $status, ?string $catatanAdmin, int $adminId): bool {
        if ($donasiId <= 0 || $adminId <= 0 || !in_array($status, self::ADMIN_UPDATE_STATUSES, true)) {
            return false;
        }

        $catatanClean = ($catatanAdmin !== null && trim($catatanAdmin) !== '') ? trim($catatanAdmin) : null;

        $sql = "UPDATE donasi SET status = ?, catatan_admin = ?, admin_id = ? WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$status, $catatanClean, $adminId, $donasiId]);
    }

    /**
     * Menghapus pengajuan/riwayat donasi oleh Admin secara permanen (Prepared Statement + Transaksi).
     * Mengembalikan array info donasi yang dihapus (termasuk foto_barang), atau null jika tidak ditemukan.
     */
    public function hapusDonasiByAdmin(int $donasiId): ?array {
        if ($donasiId <= 0) {
            return null;
        }

        $this->db->beginTransaction();
        try {
            $check = $this->db->prepare(
                "SELECT d.id, d.nama_pengirim, dd.nama_barang, dd.foto_barang
                 FROM donasi d
                 LEFT JOIN detail_donasi dd ON d.id = dd.donasi_id
                 WHERE d.id = ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $check->execute([$donasiId]);
            $existing = $check->fetch();

            if (!$existing) {
                $this->db->rollBack();
                return null;
            }

            $delDetail = $this->db->prepare("DELETE FROM detail_donasi WHERE donasi_id = ?");
            $delDetail->execute([$donasiId]);

            $delDonasi = $this->db->prepare("DELETE FROM donasi WHERE id = ?");
            $delDonasi->execute([$donasiId]);

            $this->db->commit();
            return $existing;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Menghitung ringkasan statistik pengajuan donasi
     */
    public function getStatistikDonasi(?int $onlyUserId = null): array {
        $sql = "SELECT
                    COUNT(DISTINCT d.id) AS total_transaksi,
                    COUNT(DISTINCT CASE WHEN d.status = 'menunggu' THEN d.id END) AS total_menunggu,
                    COUNT(DISTINCT CASE WHEN d.status = 'disetujui' THEN d.id END) AS total_disetujui,
                    COUNT(DISTINCT CASE WHEN d.status = 'ditolak' THEN d.id END) AS total_ditolak,
                    COUNT(DISTINCT d.email_pengirim) AS total_donatur,
                    COALESCE(SUM(dd.jumlah), 0) AS total_unit_terkumpul
                FROM donasi d
                LEFT JOIN detail_donasi dd ON d.id = dd.donasi_id";

        $params = [];
        if ($onlyUserId !== null && $onlyUserId > 0) {
            $sql .= " WHERE d.user_id = ?";
            $params[] = $onlyUserId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return [
            'total_transaksi'      => (int)($row['total_transaksi'] ?? 0),
            'total_menunggu'       => (int)($row['total_menunggu'] ?? 0),
            'total_disetujui'      => (int)($row['total_disetujui'] ?? 0),
            'total_ditolak'        => (int)($row['total_ditolak'] ?? 0),
            'total_donatur'        => (int)($row['total_donatur'] ?? 0),
            'total_unit_terkumpul' => (int)($row['total_unit_terkumpul'] ?? 0)
        ];
    }
}

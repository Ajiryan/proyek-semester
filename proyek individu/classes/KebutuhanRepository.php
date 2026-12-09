<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Class KebutuhanRepository
 * Lapisan akses data (Data Access Layer) untuk tabel `kebutuhan`
 * Mengimplementasikan Prepared Statements (PDO) untuk mencegah SQL Injection
 */
class KebutuhanRepository {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * Memeriksa apakah data kebutuhan dengan ID tertentu ada di database
     */
    public function exists(int $id): bool {
        $stmt = $this->db->prepare("SELECT 1 FROM kebutuhan WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Mengambil seluruh data kebutuhan dengan filter pencarian, kategori, dan status
     * Mendukung Prepared Statement dinamis yang aman
     */
    public function getAllKebutuhan(?string $status = null, ?string $kategori = null, ?string $search = null): array {
        $sql = "SELECT k.id, k.user_id, k.nama_barang, k.jumlah, k.kategori, k.status, k.created_at,
                       COALESCE(u.nama, 'Posko Resmi BPBD Tarakan') AS pemohon, 
                       COALESCE(u.email, 'posko@example.com') AS email_pemohon
                FROM kebutuhan k
                LEFT JOIN users u ON k.user_id = u.id
                WHERE 1=1";
        
        $params = [];

        if ($status !== null && $status !== '' && $status !== 'semua') {
            $sql .= " AND k.status = :status";
            $params[':status'] = $status;
        }

        if ($kategori !== null && $kategori !== '' && $kategori !== 'semua') {
            $sql .= " AND k.kategori = :kategori";
            $params[':kategori'] = $kategori;
        }

        if ($search !== null && trim($search) !== '') {
            $sql .= " AND (k.nama_barang LIKE :search OR COALESCE(u.nama, '') LIKE :search_user)";
            $params[':search'] = '%' . trim($search) . '%';
            $params[':search_user'] = '%' . trim($search) . '%';
        }

        $sql .= " ORDER BY k.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mengambil single data kebutuhan berdasarkan ID
     */
    public function getKebutuhanById(int $id): ?array {
        $sql = "SELECT k.id, k.user_id, k.nama_barang, k.jumlah, k.kategori, k.status, k.created_at,
                       COALESCE(u.nama, 'Posko Resmi BPBD Tarakan') AS pemohon, 
                       COALESCE(u.email, 'posko@example.com') AS email_pemohon
                FROM kebutuhan k
                LEFT JOIN users u ON k.user_id = u.id
                WHERE k.id = :id 
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Menambahkan kebutuhan logistik bencana baru
     * Mengembalikan ID data yang baru dibuat atau false jika gagal
     */
    public function tambahKebutuhan(int $userId, string $namaBarang, int $jumlah, string $kategori, string $status = 'menunggu'): int|false {
        $sql = "INSERT INTO kebutuhan (user_id, nama_barang, jumlah, kategori, status, created_at) 
                VALUES (:user_id, :nama_barang, :jumlah, :kategori, :status, NOW())";
        
        $stmt = $this->db->prepare($sql);
        $success = $stmt->execute([
            ':user_id'     => $userId,
            ':nama_barang' => $namaBarang,
            ':jumlah'      => $jumlah,
            ':kategori'    => $kategori,
            ':status'      => $status
        ]);

        return $success ? (int)$this->db->lastInsertId() : false;
    }

    /**
     * Memperbarui data kebutuhan (Full Update / PUT)
     */
    public function updateKebutuhan(int $id, string $namaBarang, int $jumlah, string $kategori, string $status): bool {
        $sql = "UPDATE kebutuhan 
                SET nama_barang = :nama_barang,
                    jumlah = :jumlah,
                    kategori = :kategori,
                    status = :status
                WHERE id = :id";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':nama_barang' => $namaBarang,
            ':jumlah'      => $jumlah,
            ':kategori'    => $kategori,
            ':status'      => $status,
            ':id'          => $id
        ]);
    }

    /**
     * Memperbarui hanya status kebutuhan (Partial Update / PATCH)
     */
    public function updateStatus(int $id, string $status): bool {
        $sql = "UPDATE kebutuhan SET status = :status WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':status' => $status,
            ':id'     => $id
        ]);
    }

    /**
     * Menghapus data kebutuhan berdasarkan ID (DELETE)
     */
    public function deleteKebutuhan(int $id): bool {
        $sql = "DELETE FROM kebutuhan WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Memperbarui sisa kebutuhan jumlah barang setelah ada donasi
     */
    public function kurangiJumlah(int $id, int $jumlahDonasi): bool {
        $sql = "UPDATE kebutuhan 
                SET jumlah = GREATEST(0, jumlah - :jumlah_donasi),
                    status = CASE WHEN (jumlah - :jumlah_donasi) <= 0 THEN 'terpenuhi' ELSE status END
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':jumlah_donasi' => $jumlahDonasi,
            ':id'            => $id
        ]);
    }
}

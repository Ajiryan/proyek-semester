<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class AdminLogRepository {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function catatAktivitas(int $adminId, string $aktivitas): bool {
        $sql = "INSERT INTO admin_logs (admin_id, aktivitas, created_at) VALUES (?, ?, NOW())";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([$adminId, $aktivitas]);
    }

    public function getAllLogs(int $limit = 50): array {
        $sql = "SELECT l.id, l.admin_id, l.aktivitas, l.created_at, u.nama_lengkap AS nama_admin, u.email AS email_admin
                FROM admin_logs l
                JOIN users u ON l.admin_id = u.id
                ORDER BY l.created_at DESC
                LIMIT :limit";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class UserRepository {
    private PDO $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // Mencari user berdasarkan Email (Prepared Statement)
    public function findByEmail(string $email): ?array {
        $normalizedEmail = strtolower(trim($email));
        $sql = "SELECT id, nama_lengkap, nama_lengkap AS nama, email, password, alamat, foto_profil, role, created_at
                FROM users
                WHERE email = ?
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$normalizedEmail]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    // Mencari user berdasarkan ID tanpa mengekspos hash password (Prepared Statement)
    public function findById(int $id): ?array {
        $sql = "SELECT id, nama_lengkap, nama_lengkap AS nama, email, alamat, foto_profil, role, created_at
                FROM users
                WHERE id = ?
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    // Mengambil seluruh user khusus untuk admin (tanpa hash password)
    public function getAllUsers(): array {
        $sql = "SELECT id, nama_lengkap, nama_lengkap AS nama, email, alamat, foto_profil, role, created_at
                FROM users
                ORDER BY created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Mendaftarkan user baru dengan password_hash(PASSWORD_DEFAULT) & Prepared Statement
    public function register(string $namaLengkap, string $email, string $password, string $role = 'donatur', ?string $alamat = null): int|false {
        $normalizedEmail = strtolower(trim($email));
        if ($this->findByEmail($normalizedEmail) !== null) {
            return false;
        }

        $validRole = in_array($role, ['donatur', 'admin'], true) ? $role : 'donatur';
        $hash = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users (nama_lengkap, email, password, alamat, role) VALUES (?, ?, ?, ?, ?)";
        $stmt = $this->db->prepare($sql);
        $success = $stmt->execute([trim($namaLengkap), $normalizedEmail, $hash, $alamat, $validRole]);

        return $success ? (int)$this->db->lastInsertId() : false;
    }

    // Verifikasi kredensial login dengan password_verify() & auto-rehash bila diperlukan
    public function verifyLogin(string $email, string $password): ?array {
        $user = $this->findByEmail($email);
        if (!$user) {
            return null;
        }

        $storedHash = (string)$user['password'];
        if (!password_verify($password, $storedHash)) {
            return null;
        }

        if (password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $upd = $this->db->prepare("UPDATE users SET password = ? WHERE id = ?");
            $upd->execute([$newHash, (int)$user['id']]);
        }

        unset($user['password']);
        return $user;
    }

    // Memperbarui profil milik pengguna sendiri (WHERE id = ?)
    public function updateProfile(int $userId, string $namaLengkap, ?string $alamat): bool {
        $sql = "UPDATE users SET nama_lengkap = ?, alamat = ? WHERE id = ?";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([trim($namaLengkap), $alamat, $userId]);
    }

    /**
     * Masuk atau mendaftarkan otomatis akun Google sebagai 'donatur' beserta foto profilnya.
     * Menolak eskalasi ke akun ber-role 'admin' serta melindungi akun donatur ber-password
     * dari pengambilalihan tanpa verifikasi token server OAuth Google.
     *
     * @return array|string Data user (tanpa hash password) atau kode error 'ADMIN_RESTRICTED' | 'PASSWORD_ACCOUNT_PROTECTED' | 'DB_ERROR'
     */
    public function findOrCreateGoogleDonatur(string $namaLengkap, string $email, ?string $fotoProfil = null, bool $verifiedByGoogleServer = false): array|string {
        $normalizedEmail = strtolower(trim($email));
        $cleanName = trim($namaLengkap);
        if (mb_strlen($cleanName) < 2) {
            $cleanName = explode('@', $normalizedEmail)[0];
        }
        if (mb_strlen($cleanName) > 100) {
            $cleanName = mb_substr($cleanName, 0, 100);
        }

        $safeAvatar = self::sanitizeAvatarUrl($fotoProfil);
        $existing   = $this->findByEmail($normalizedEmail);

        if ($existing !== null) {
            if (($existing['role'] ?? '') === 'admin') {
                return 'ADMIN_RESTRICTED';
            }
            // Tanpa verifikasi OAuth server-side Google, tolak semua pengambilalihan akun eksisting
            if (!$verifiedByGoogleServer) {
                return 'PASSWORD_ACCOUNT_PROTECTED';
            }
            if ($safeAvatar !== null && $safeAvatar !== ($existing['foto_profil'] ?? null)) {
                $upd = $this->db->prepare("UPDATE users SET foto_profil = ? WHERE id = ?");
                $upd->execute([$safeAvatar, (int)$existing['id']]);
                $existing['foto_profil'] = $safeAvatar;
            }
            unset($existing['password']);
            return $existing;
        }

        $randomSecret = bin2hex(random_bytes(32));
        $hash = password_hash($randomSecret, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users (nama_lengkap, email, password, alamat, foto_profil, role) VALUES (?, ?, ?, NULL, ?, 'donatur')";
        $stmt = $this->db->prepare($sql);
        $ok = $stmt->execute([$cleanName, $normalizedEmail, $hash, $safeAvatar]);

        if (!$ok) {
            return 'DB_ERROR';
        }

        $newId = (int)$this->db->lastInsertId();
        return $this->findById($newId) ?: 'DB_ERROR';
    }

    public static function sanitizeAvatarUrl(?string $rawUrl): ?string {
        if ($rawUrl === null) {
            return null;
        }
        $trimmed = trim($rawUrl);
        if ($trimmed === '' || strlen($trimmed) > 500) {
            return null;
        }
        if (preg_match('#^img/avatars/[a-zA-Z0-9._-]+\.(png|jpg|jpeg|webp)$#', $trimmed)) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, 'https://') && filter_var($trimmed, FILTER_VALIDATE_URL)) {
            $host = strtolower((string)parse_url($trimmed, PHP_URL_HOST));
            if ($host === 'googleusercontent.com' || str_ends_with($host, '.googleusercontent.com')) {
                return $trimmed;
            }
        }
        return null;
    }
}

<?php

declare(strict_types=1);

// Fungsi untuk memuat file .env tanpa hard-coded secret dan tanpa menimpa env sistem yang sudah diset
if (!function_exists('loadEnv')) {
    function loadEnv(string $filePath): void
    {
        if (!file_exists($filePath)) return;
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) return;
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            if (!str_contains($line, '=')) continue;
            [$name, $value] = explode('=', $line, 2);
            $key = trim($name);
            if ($key !== '' && !array_key_exists($key, $_ENV) && getenv($key) === false) {
                $_ENV[$key] = trim($value, " \t\n\r\0\x0B\"'");
            }
        }
    }
}

// Panggil file .env di root direktori
loadEnv(__DIR__ . '/../.env');

class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;

    private function __construct()
    {
        $appEnv  = strtolower(trim((string)($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production')));
        $host    = $_ENV['DB_HOST'] ?? '127.0.0.1';
        $port    = $_ENV['DB_PORT'] ?? '3306';
        $db      = $_ENV['DB_NAME'] ?? 'db_donasi_barang';
        $user    = (string)($_ENV['DB_USER'] ?? '');
        $pass    = (string)($_ENV['DB_PASS'] ?? '');
        $charset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';

        // Least privilege: tolak akun 'root' / tanpa user pada lingkungan selain local, dan tolak root tanpa password di mana pun
        $isRootUser = ($user === '' || strtolower($user) === 'root');
        if ($user === '' || ($isRootUser && ($pass === '' || $appEnv === 'production'))) {
            error_log('[Database Config Error] DB_USER tidak aman/kosong. Gunakan akun MySQL khusus aplikasi dengan hak SELECT, INSERT, UPDATE, DELETE.');
            throw new \PDOException('Konfigurasi database belum aman. Hubungi administrator sistem.', 0);
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // Keamanan ekstra untuk prepared statements
        ];

        try {
            $this->pdo = new PDO($dsn, $user, $pass, $options);
        } catch (\PDOException $e) {
            // Pada lingkungan lokal non-production (localhost / 127.0.0.1), inisialisasi otomatis db_donasi_barang dari schema.sql bila belum dibuat (Error 1049)
            $appEnv      = strtolower(trim((string)($_ENV['APP_ENV'] ?? 'local')));
            $isLocalHost = in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true) && $appEnv !== 'production';
            $isMissingDb = ((int)$e->getCode() === 1049) || str_contains($e->getMessage(), 'Unknown database');

            if ($isLocalHost && $isMissingDb && self::bootstrapLocalSchema($host, (string)$port, $db, $user, $pass, $charset)) {
                $this->pdo = new PDO($dsn, $user, $pass, $options);
                return;
            }

            error_log('[Database Connection Error] ' . $e->getMessage());
            $isDebug = strtolower((string)($_ENV['APP_ENV'] ?? 'production')) === 'debug';
            $safeMessage = $isDebug
                ? 'Koneksi Database Gagal: ' . $e->getMessage()
                : 'Koneksi ke server database gagal. Silakan hubungi administrator sistem.';
            throw new \PDOException($safeMessage, (int)$e->getCode());
        }
    }

    /**
     * Mengimpor otomatis database/schema.sql pada server MySQL lokal bila database belum tersedia
     */
    private static function bootstrapLocalSchema(string $host, string $port, string $db, string $user, string $pass, string $charset): bool
    {
        $schemaPath = __DIR__ . '/../database/schema.sql';
        if (!is_file($schemaPath) || !preg_match('/^[a-zA-Z0-9_]+$/', $db)) {
            return false;
        }

        try {
            $serverDsn = "mysql:host={$host};port={$port};charset={$charset}";
            $initPdo = new PDO($serverDsn, $user, $pass, [
                PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => true,
            ]);

            $initPdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
            $initPdo->exec("USE `{$db}`");

            $rawSql = (string)file_get_contents($schemaPath);
            // Hapus komentar baris penuh agar pemisahan statement bersih
            $cleanLines = [];
            foreach (preg_split('/\R/', $rawSql) ?: [] as $line) {
                if (str_starts_with(ltrim($line), '--')) {
                    continue;
                }
                $cleanLines[] = $line;
            }
            $cleanSql = implode("\n", $cleanLines);
            foreach (explode(';', $cleanSql) as $stmtSql) {
                $trimmed = trim($stmtSql);
                if ($trimmed === '' || stripos($trimmed, 'CREATE DATABASE') === 0 || stripos($trimmed, 'USE ') === 0) {
                    continue;
                }
                $initPdo->exec($trimmed);
            }
            return true;
        } catch (\Throwable $initErr) {
            error_log('[Database Auto-Bootstrap Error] ' . $initErr->getMessage());
            return false;
        }
    }

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance->pdo;
    }
}

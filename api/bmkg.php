<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$cacheFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'donasi_bmkg_live_cache.json';
$force     = isset($_GET['force']) && $_GET['force'] === '1';
$ttl       = $force ? 5 : 15; // Cache singkat 15 detik agar respons instan sekaligus real-time

if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < $ttl) {
    $cachedRaw = @file_get_contents($cacheFile);
    if (is_string($cachedRaw) && $cachedRaw !== '') {
        echo $cachedRaw;
        exit;
    }
}

/**
 * Mengambil JSON dari endpoint resmi BMKG TEWS menggunakan cURL atau fallback stream
 */
function fetchBmkgJson(string $endpoint): ?array {
    $url = 'https://data.bmkg.go.id/DataMKG/TEWS/' . ltrim($endpoint, '/');
    $ua  = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) PlatformDonasiPeduli/1.0';

    if (extension_loaded('curl')) {
        $ch = curl_init($url);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER     => [
                    'Accept: application/json',
                    'User-Agent: ' . $ua,
                ],
            ]);
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if (is_string($raw) && $code >= 200 && $code < 300) {
                $decoded = json_decode($raw, true);
                return is_array($decoded) ? $decoded : null;
            }
        }
    }

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'header'  => "Accept: application/json\r\nUser-Agent: {$ua}\r\n",
            'timeout' => 8,
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if (!is_string($raw)) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

$autoData      = fetchBmkgJson('autogempa.json');
$dirasakanData = fetchBmkgJson('gempadirasakan.json');

$autogempa = $autoData['Infogempa']['gempa'] ?? null;
$dirasakan = $dirasakanData['Infogempa']['gempa'] ?? [];

if (!is_array($autogempa) && empty($dirasakan)) {
    // Jika BMKG sedang gangguan sesaat, gunakan cache terakhir bila tersedia
    if (is_file($cacheFile)) {
        $staleRaw = @file_get_contents($cacheFile);
        if (is_string($staleRaw) && $staleRaw !== '') {
            echo $staleRaw;
            exit;
        }
    }

    http_response_code(502);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Sumber data BMKG sedang tidak dapat dijangkau sementara waktu.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$responsePayload = json_encode([
    'status'     => 'success',
    'fetched_at' => gmdate('c'),
    'autogempa'  => is_array($autogempa) ? $autogempa : null,
    'dirasakan'  => is_array($dirasakan) ? array_slice($dirasakan, 0, 5) : [],
], JSON_UNESCAPED_UNICODE);

if (is_string($responsePayload)) {
    @file_put_contents($cacheFile, $responsePayload, LOCK_EX);
    echo $responsePayload;
    exit;
}

http_response_code(500);
echo json_encode(['status' => 'error', 'message' => 'Gagal memformat data gempa.'], JSON_UNESCAPED_UNICODE);

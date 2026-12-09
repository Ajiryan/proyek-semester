<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, private');

require_once __DIR__ . '/../classes/AuthMiddleware.php';
AuthMiddleware::requireApiAuth();

$method = $_SERVER['REQUEST_METHOD'];

// Method GET
if ($method === 'GET') {
    http_response_code(200);
    echo json_encode([
        'data' => [
            ['id' => 1, 'nama' => 'Router', 'jumlah' => 4],
            ['id' => 2, 'nama' => 'Multimeter', 'jumlah' => 6]
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Method POST
if ($method === 'POST') {
    try {
        $payload = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        $submittedCsrf = (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
            http_response_code(403);
            echo json_encode([
                'status'  => 'forbidden',
                'message' => 'Token CSRF tidak valid atau hilang.'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    } catch (JsonException $e) {
        http_response_code(400);
        echo json_encode(['error' => 'Format JSON tidak valid']);
        exit;
    }

    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['error' => 'Body JSON harus berupa object']);
        exit;
    }

    $nama = trim((string) ($payload['nama'] ?? ''));
    $jumlah = filter_var($payload['jumlah'] ?? null, FILTER_VALIDATE_INT);

    // Validasi aturan bisnis (Latihan 2: Tambahkan maksimal 100 karakter)
    if ($nama === '' || strlen($nama) > 100 || $jumlah === false || $jumlah < 0) {
        http_response_code(422);
        echo json_encode(['error' => 'Data tidak valid']);
        exit;
    }

    http_response_code(201);
    echo json_encode(['message' => 'Data diterima', 'data' => compact('nama', 'jumlah')]);
    exit;
}

// Method selain GET dan POST (misal DELETE)
header('Allow: GET, POST');
http_response_code(405);
echo json_encode(['error' => 'Method tidak diizinkan']);
exit;
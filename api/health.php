<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    http_response_code(200);
    echo json_encode(["status" => "ok"]);
    exit;
}

header('Allow: GET');
http_response_code(405);
echo json_encode(['error' => 'Method tidak diizinkan']);
exit;
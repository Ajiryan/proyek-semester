<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

http_response_code(200);
echo json_encode([
    "message" => "API Pemweb OBE Berjalan",
    "waktu" => date('Y-m-d H:i:s')
]);
exit;
<?php
declare(strict_types=1);

require_once __DIR__ . '/../classes/AuthMiddleware.php';
AuthMiddleware::startSecureSession();

$submittedCsrf = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && AuthMiddleware::verifyCsrfToken($submittedCsrf)) {
    AuthMiddleware::destroySession();
    header('Location: login.php?logout=1');
    exit;
}

http_response_code(403);
header('Content-Type: text/plain; charset=utf-8');
echo 'Permintaan keluar ditolak: wajib POST dengan token CSRF yang valid.';
exit;

<?php
declare(strict_types=1);

/**
 * Helper terpusat untuk header keamanan JSON, ekstraksi payload,
 * token CSRF, dan pengiriman respons JSON standar di layer REST API.
 */
final class ApiResponse
{
    public static function setJsonHeaders(bool $noStore = true): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        if ($noStore) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }
    }

    public static function json(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function requireMethod(string $expectedMethod, string $errorMessage): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== $expectedMethod) {
            header('Allow: ' . $expectedMethod);
            self::json([
                'status'  => 'error',
                'message' => $errorMessage,
            ], 405);
        }
    }

    public static function getRequestPayload(): array
    {
        $rawInput = (string)file_get_contents('php://input');
        $payload  = json_decode($rawInput, true);
        return is_array($payload) ? $payload : $_POST;
    }

    public static function extractCsrfToken(array $payload): string
    {
        return (string)($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    }
}

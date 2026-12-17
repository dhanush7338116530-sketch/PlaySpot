<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

function jsonOut($data, int $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function getJsonBody(): array {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function requireAuth(?string $role = null): array {
    if (empty($_SESSION['user'])) {
        jsonOut(['error' => 'Please login first'], 401);
    }
    if ($role && ($_SESSION['user']['role'] ?? '') !== $role) {
        jsonOut(['error' => 'Access denied for this role'], 403);
    }
    return $_SESSION['user'];
}
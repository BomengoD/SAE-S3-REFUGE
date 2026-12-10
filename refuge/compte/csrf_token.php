<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Authentification requise']);
    exit;
}
if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
echo json_encode(['token' => $_SESSION['csrf_token']], JSON_UNESCAPED_SLASHES);

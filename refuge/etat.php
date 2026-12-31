<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$connecte = isset($_SESSION['user_id']);
$role = $connecte ? (string)($_SESSION['user_role'] ?? '') : null;
$statutAgent = ($connecte && is_string($_SESSION['affiliated_status'] ?? null))
    ? $_SESSION['affiliated_status']
    : null;
$espaceUrl = $connecte ? page_accueil_pour_role($role, $statutAgent) : null;

echo json_encode([
    'connecte' => $connecte,
    'email' => $_SESSION['user_email'] ?? '',
    'role' => $role,
    'espace_url' => ($espaceUrl !== null && $espaceUrl !== 'index.html') ? $espaceUrl : null,
]);

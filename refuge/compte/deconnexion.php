<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
    auth_page('Action refusée', 'Le formulaire a expiré. Rechargez la page puis réessayez.', 'index.html', 'Accueil', 403);
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $params['path'], 'domain' => $params['domain'], 'secure' => $params['secure'], 'httponly' => $params['httponly'], 'samesite' => $params['samesite'] ?? 'Lax']);
}
session_destroy();
header('Location: connexion.html', true, 303);
exit;
?>
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">

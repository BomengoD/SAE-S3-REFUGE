<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();

$email = strtolower(trim((string)($_POST['email'] ?? '')));
$password = (string)($_POST['mdp'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || strlen($password) > 4096) {
    auth_page('Connexion impossible', 'Adresse e-mail ou mot de passe incorrect.', 'connexion.html', 'Réessayer', 401);
}

$stmt = $pdo->prepare('SELECT id, email, password_hash FROM users WHERE email = :email LIMIT 1');
$stmt->execute(['email' => $email]);
$account = $stmt->fetch();
if (!$account || !password_verify($password, $account['password_hash'])) {
    auth_page('Connexion impossible', 'Adresse e-mail ou mot de passe incorrect.', 'connexion.html', 'Réessayer', 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$account['id'];
$_SESSION['user_email'] = $account['email'];
auth_page('Connexion réussie', 'Vous êtes connecté.', 'index.html', 'Continuer vers l’accueil');

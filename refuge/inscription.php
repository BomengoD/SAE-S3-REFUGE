<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();

$email = strtolower(trim((string)($_POST['email'] ?? '')));
$password = (string)($_POST['mdp'] ?? '');
$confirmation = (string)($_POST['mdp2'] ?? '');
$consent = isset($_POST['rgpd']);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    auth_page('Inscription impossible', 'Veuillez fournir une adresse e-mail valide.', 'inscription.html', 'Retour à l’inscription', 400);
}
if (strlen($password) < 12 || strlen($password) > 4096) {
    auth_page('Inscription impossible', 'Le mot de passe doit contenir au moins 12 caractères.', 'inscription.html', 'Retour à l’inscription', 400);
}
if (!hash_equals($password, $confirmation)) {
    auth_page('Inscription impossible', 'Les mots de passe ne correspondent pas.', 'inscription.html', 'Retour à l’inscription', 400);
}
if (!$consent) {
    auth_page('Inscription impossible', 'Le consentement au traitement des données est requis.', 'inscription.html', 'Retour à l’inscription', 400);
}

try {
    $stmt = $pdo->prepare('INSERT INTO users (email, password_hash) VALUES (:email, :hash)');
    $stmt->execute(['email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000' || str_contains(strtolower($e->getMessage()), 'unique')) {
        auth_page('Inscription impossible', 'Un compte existe déjà pour cette adresse e-mail.', 'connexion.html', 'Se connecter', 409);
    }
    auth_page('Service indisponible', 'Impossible de traiter votre demande pour le moment.', 'inscription.html', 'Réessayer', 500);
}

auth_page('Compte créé', 'Votre compte a été créé. Vous pouvez maintenant vous connecter.', 'connexion.html', 'Connexion', 201);

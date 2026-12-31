<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();

$email = strtolower(trim((string)($_POST['email'] ?? '')));
$password = (string)($_POST['mdp'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || strlen($password) > 4096) {
    auth_page('Connexion impossible', 'Adresse e-mail ou mot de passe incorrect.', 'connexion.html', 'Réessayer', 401);
}

$stmt = $pdo->prepare(
    'SELECT u.user_id, u.group_id, u.user_email, u.user_mdp, u.user_state,
            u.affiliated_status, g.group_name
     FROM app_users u
     JOIN user_groups g ON g.group_id = u.group_id
     WHERE LOWER(u.user_email) = :email
     LIMIT 1'
);
$stmt->execute(['email' => $email]);
$account = $stmt->fetch();

if (
    !$account
    || $account['user_state'] !== 'Actif'
    || !is_string($account['user_mdp'])
    || !password_verify($password, $account['user_mdp'])
) {
    auth_page('Connexion impossible', 'Adresse e-mail ou mot de passe incorrect.', 'connexion.html', 'Réessayer', 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$account['user_id'];
$_SESSION['group_id'] = (int)$account['group_id'];
$_SESSION['user_email'] = $account['user_email'];
$_SESSION['user_role'] = $account['group_name'];
$_SESSION['affiliated_status'] = $account['affiliated_status'];

$destination = page_accueil_pour_role(
    $account['group_name'],
    $account['affiliated_status']
);
header('Location: ' . $destination, true, 303);
exit;

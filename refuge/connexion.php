<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (isset($_SESSION['user_id'], $_SESSION['user_role'])) {
    $statutAgent = is_string($_SESSION['affiliated_status'] ?? null) ? $_SESSION['affiliated_status'] : null;
    header('Location: ' . page_accueil_pour_role((string)$_SESSION['user_role'], $statutAgent), true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('connexion.php');

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['mdp'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || strlen($password) > 4096) {
        $_SESSION['flash_connexion'] = 'Adresse e-mail ou mot de passe incorrect.';
        $_SESSION['flash_connexion_email'] = $email;
        header('Location: connexion.php', true, 303);
        exit;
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
        || $account['user_mdp'] === 'ANONYMIZED'
        || !password_verify($password, $account['user_mdp'])
    ) {
        $_SESSION['flash_connexion'] = 'Adresse e-mail ou mot de passe incorrect.';
        $_SESSION['flash_connexion_email'] = $email;
        header('Location: connexion.php', true, 303);
        exit;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$account['user_id'];
    $_SESSION['group_id'] = (int)$account['group_id'];
    $_SESSION['user_email'] = $account['user_email'];
    $_SESSION['user_role'] = $account['group_name'];
    $_SESSION['affiliated_status'] = $account['affiliated_status'];

    $destination = page_accueil_pour_role(
        (string)$account['group_name'],
        is_string($account['affiliated_status']) ? $account['affiliated_status'] : null
    );
    header('Location: ' . $destination, true, 303);
    exit;
}

$erreur = $_SESSION['flash_connexion'] ?? null;
$emailPrecedent = (string)($_SESSION['flash_connexion_email'] ?? '');
unset($_SESSION['flash_connexion'], $_SESSION['flash_connexion_email']);
$csrf = csrf_token();
$pageActive = 'connexion';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion – REFUGE</title>
    <link href="css/style.css" rel="stylesheet">
    <link href="css/connexion.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body>
    <?php require __DIR__ . '/includes/nav.php'; ?>

    <main id="contenu">
        <h1>Connexion</h1>
        <div class="connexion-conteneur">
            <form class="connexion-formulaire" action="connexion.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

                <?php if (is_string($erreur) && $erreur !== ''): ?>
                    <p role="alert" style="padding:.7rem .9rem;border-radius:6px;background:#f8d7da;color:#842029;margin:0 0 1rem;">
                        <?= h($erreur) ?>
                    </p>
                <?php endif; ?>

                <div class="champ">
                    <label for="email">Adresse e-mail</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= h($emailPrecedent) ?>"
                        required
                        autocomplete="username">
                </div>

                <div class="champ">
                    <label for="mdp">Mot de passe</label>
                    <input
                        type="password"
                        id="mdp"
                        name="mdp"
                        required
                        autocomplete="current-password">
                </div>

                <button type="submit" class="bouton-connexion">Se connecter</button>

                <p class="connexion-inscription">Pas de compte ?
                    <a href="inscription.php">Inscription</a>
                    <small>(Le compte est facultatif pour consulter la carte)</small>
                </p>
            </form>
        </div>
    </main>

    <footer>
        <span>REFUGE – Groupe 07 – SAE BUT2 S3 – IUT Amiens 2026/2027</span>
        <div>
            <a href="legal.php">Légal et vie privée</a> ·
            <a href="aide.php">Aide</a> ·
            <a href="plan.php">Plan du site</a>
        </div>
    </footer>
</body>
</html>

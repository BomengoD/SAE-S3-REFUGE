<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Enregistré']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function longueur_texte(string $texte): int
{
    return function_exists('mb_strlen') ? mb_strlen($texte, 'UTF-8') : strlen($texte);
}

function flash_compte(string $type, string $texte): never
{
    $_SESSION['flash_mon_compte'] = ['type' => $type, 'text' => $texte];
    header('Location: mon-compte.php', true, 303);
    exit;
}

$userId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('mon-compte.php');
    $operation = (string)($_POST['operation'] ?? '');

    try {
        if ($operation === 'update_profile') {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $current = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['mdp'] ?? '');

            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                flash_compte('err', 'Adresse e-mail invalide (150 caractères maximum).');
            }
            if ($current === '' || strlen($current) > 4096) {
                flash_compte('err', 'Saisissez votre mot de passe actuel pour confirmer.');
            }
            if ($newPassword !== '' && (longueur_texte($newPassword) < 12 || strlen($newPassword) > 4096)) {
                flash_compte('err', 'Le nouveau mot de passe doit contenir au moins 12 caractères.');
            }

            $stmt = $pdo->prepare('SELECT user_mdp FROM app_users WHERE user_id = :u LIMIT 1');
            $stmt->execute(['u' => $userId]);
            $hash = $stmt->fetchColumn();
            if (!is_string($hash) || !password_verify($current, $hash)) {
                flash_compte('err', 'Mot de passe actuel incorrect.');
            }

            try {
                if ($newPassword === '') {
                    $pdo->prepare('UPDATE app_users SET user_email = :e WHERE user_id = :u')
                        ->execute(['e' => $email, 'u' => $userId]);
                } else {
                    $pdo->prepare('UPDATE app_users SET user_email = :e, user_mdp = :m WHERE user_id = :u')
                        ->execute([
                            'e' => $email,
                            'm' => password_hash($newPassword, PASSWORD_DEFAULT),
                            'u' => $userId,
                        ]);
                }
            } catch (PDOException $e) {
                if ($e->getCode() === '23000' && (($e->errorInfo[1] ?? null) === 1062)) {
                    flash_compte('err', 'Cette adresse e-mail est déjà utilisée.');
                }
                throw $e;
            }
            $_SESSION['user_email'] = $email;
            flash_compte('ok', 'Vos informations ont été mises à jour.');
        }

        if ($operation === 'delete_account') {
            $current = (string)($_POST['current_password'] ?? '');
            $stmt = $pdo->prepare('SELECT user_mdp FROM app_users WHERE user_id = :u LIMIT 1');
            $stmt->execute(['u' => $userId]);
            $hash = $stmt->fetchColumn();
            if (!is_string($hash) || $current === '' || !password_verify($current, $hash)) {
                flash_compte('err', 'Mot de passe actuel incorrect : suppression annulée.');
            }

            $pdo->beginTransaction();
            $qZones = $pdo->prepare('SELECT DISTINCT zone_id FROM user_interest_zones WHERE user_id = :u');
            $qZones->execute(['u' => $userId]);
            $zoneIds = $qZones->fetchAll(PDO::FETCH_COLUMN);

            $pdo->prepare('DELETE FROM user_interest_zones WHERE user_id = :u')->execute(['u' => $userId]);
            $pdo->prepare('DELETE FROM favorite_centers WHERE user_id = :u')->execute(['u' => $userId]);
            $pdo->prepare('DELETE FROM user_needs WHERE user_id = :u')->execute(['u' => $userId]);

            $delZone = $pdo->prepare(
                'DELETE FROM geographic_zones
                 WHERE zone_id = :z
                   AND NOT EXISTS (SELECT 1 FROM user_interest_zones u WHERE u.zone_id = :z1)
                   AND NOT EXISTS (SELECT 1 FROM incident_zones iz WHERE iz.zone_id = :z2)
                   AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.zone_id = :z3)'
            );
            foreach ($zoneIds as $zid) {
                $idInt = (int)$zid;
                $delZone->execute(['z' => $idInt, 'z1' => $idInt, 'z2' => $idInt, 'z3' => $idInt]);
            }

            $pdo->prepare(
                "UPDATE app_users
                 SET user_pseudo = NULL,
                     user_email = :anon_email,
                     user_mdp = 'ANONYMIZED',
                     user_state = 'Inactif',
                     affiliated_status = NULL
                 WHERE user_id = :u"
            )->execute([
                'anon_email' => 'anonyme-' . $userId . '@refuge.invalid',
                'u' => $userId,
            ]);
            $pdo->commit();

            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            }
            session_destroy();
            auth_page(
                'Compte supprimé',
                'Vos données personnelles ont été supprimées et votre compte anonymisé.',
                '../index.html',
                'Retour à l’accueil'
            );
        }

        flash_compte('err', 'Opération inconnue.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('compte/mon-compte.php : ' . $e->getMessage());
        flash_compte('err', 'Erreur serveur lors du traitement.');
    }
}

$flash = $_SESSION['flash_mon_compte'] ?? null;
unset($_SESSION['flash_mon_compte']);
$csrf = csrf_token();

$qUser = $pdo->prepare('SELECT user_email FROM app_users WHERE user_id = :u LIMIT 1');
$qUser->execute(['u' => $userId]);
$emailActuel = (string)($qUser->fetchColumn() ?: ($_SESSION['user_email'] ?? ''));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gérer mon compte / supprimer mes données – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/compte/mon_compte.css" rel="stylesheet">
</head>
<body>
    <a class="lien-accessibilite" href="#contenu">Aller au contenu</a>
    <nav class="navigation">
        <a class="logo" href="../index.html">
            <i class="bi bi-fire"></i> REFUGE
        </a>

        <details class="menu">
            <summary>Menu</summary>
            <div class="liens">
                <a href="../index.html">Carte</a>
                <a href="../centres.html">Trouver un centre</a>
                <a href="../alertes.html">Alertes</a>
                <a href="../aide.html">Aide</a>
                <a class="actif" href="mon-espace.php">Mon espace</a>
                <form method="post" action="../deconnexion.php" style="margin:0;">
                    <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
                </form>
            </div>
        </details>

        <div class="navigation-liens">
            <a href="../index.html">Carte</a>
            <a href="../centres.html">Trouver un centre</a>
            <a href="../alertes.html">Alertes</a>
            <a href="../aide.html">Aide</a>
        </div>

        <div class="compte">
            <a class="actif" href="mon-espace.php">Mon espace</a>
            <form method="post" action="../deconnexion.php" style="display:inline;margin:0;">
                <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
            </form>
        </div>
    </nav>

    <main id="contenu" class="contenu">
        <div class="fil-ariane">
            <a href="../index.html">Accueil</a>
            <span>/</span>
            <a href="mon-espace.php">Mon espace</a>
            <span>/</span>
            <span>Gérer mon compte / supprimer mes données</span>
        </div>

        <h1>Gérer mon compte / supprimer mes données</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <div class="compte-grille">
            <form class="bloc" action="mon-compte.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="operation" value="update_profile">
                <h2>Mes informations</h2>
                <div class="champ">
                    <label for="email">Adresse e-mail</label>
                    <input type="email" id="email" name="email" maxlength="150" value="<?= h($emailActuel) ?>" required autocomplete="email">
                </div>
                <div class="champ">
                    <label for="mdp">Nouveau mot de passe</label>
                    <input type="password" id="mdp" name="mdp" minlength="12" autocomplete="new-password">
                    <p class="aide-champ">12 caractères minimum. Laissez vide pour ne pas le changer.</p>
                </div>
                <div class="champ">
                    <label for="current_password">Mot de passe actuel</label>
                    <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
                </div>
                <button type="submit" class="bouton-enregistrer">Enregistrer</button>
            </form>

            <section class="bloc bloc-danger">
                <h2>Supprimer mes données</h2>
                <p>Suppression des zones, des favoris et anonymisation définitive du compte.</p>
                <button type="button" class="bouton-danger" onclick="ouvrirModal('modal-suppression')">
                    <i class="bi bi-trash"></i> Supprimer mon compte
                </button>
            </section>
        </div>

        <div class="modal" id="modal-suppression" role="dialog" aria-modal="true" aria-labelledby="modal-suppression-titre">
            <div class="modal-contenu">
                <h2 id="modal-suppression-titre">Supprimer le compte ?</h2>
                <p>Cette action est définitive. Saisissez votre mot de passe pour confirmer.</p>
                <form method="post" action="mon-compte.php">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="operation" value="delete_account">
                    <div class="champ">
                        <label for="del_password">Mot de passe actuel</label>
                        <input type="password" id="del_password" name="current_password" required autocomplete="current-password">
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="bouton-annuler" onclick="fermerModal('modal-suppression')">Annuler</button>
                        <button type="submit" class="bouton-confirmer" style="border:0;cursor:pointer;font:inherit;">Supprimer définitivement</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <footer class="pied-page">
        <span>REFUGE – Groupe 07 – SAE BUT2 S3 – IUT Amiens 2026/2027</span>
        <div>
            <a href="../legal.html">Légal et vie privée</a>
            <span>·</span>
            <a href="../aide.html">Aide</a>
            <span>·</span>
            <a href="../plan.html">Plan du site</a>
        </div>
    </footer>

    <script src="../js/modal.js"></script>
</body>
</html>

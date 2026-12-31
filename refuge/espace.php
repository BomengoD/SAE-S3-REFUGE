<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_role(['Enregistré']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function longueur_texte(string $texte): int
{
    return function_exists('mb_strlen') ? mb_strlen($texte, 'UTF-8') : strlen($texte);
}

function flash_redirect(string $type, string $texte): never
{
    $_SESSION['flash_espace'] = ['type' => $type, 'text' => $texte];
    header('Location: espace.php', true, 303);
    exit;
}

$userId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('espace.php');
    $operation = (string)($_POST['operation'] ?? '');

    try {
        if ($operation === 'favorite_add') {
            $centerId = filter_var($_POST['center_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($centerId === false) {
                flash_redirect('err', 'Centre sélectionné invalide.');
            }
            $chk = $pdo->prepare('SELECT 1 FROM centers WHERE center_id = :id LIMIT 1');
            $chk->execute(['id' => $centerId]);
            if (!$chk->fetchColumn()) {
                flash_redirect('err', 'Ce centre n’existe pas.');
            }
            $dup = $pdo->prepare('SELECT 1 FROM favorite_centers WHERE user_id = :u AND center_id = :c LIMIT 1');
            $dup->execute(['u' => $userId, 'c' => $centerId]);
            if ($dup->fetchColumn()) {
                flash_redirect('err', 'Ce centre est déjà dans vos favoris.');
            }
            $ins = $pdo->prepare('INSERT INTO favorite_centers (user_id, center_id) VALUES (:u, :c)');
            $ins->execute(['u' => $userId, 'c' => $centerId]);
            flash_redirect('ok', 'Centre ajouté à vos favoris.');
        }

        if ($operation === 'favorite_remove') {
            $centerId = filter_var($_POST['center_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($centerId === false) {
                flash_redirect('err', 'Identifiant de centre invalide.');
            }
            $del = $pdo->prepare('DELETE FROM favorite_centers WHERE user_id = :u AND center_id = :c');
            $del->execute(['u' => $userId, 'c' => $centerId]);
            flash_redirect('ok', 'Centre retiré de vos favoris.');
        }

        if ($operation === 'save_needs') {
            $pmr = isset($_POST['pmr']) ? 1 : 0;
            $animal = isset($_POST['animal']) ? 1 : 0;
            $chk = $pdo->prepare('SELECT un_id FROM user_needs WHERE user_id = :u LIMIT 1');
            $chk->execute(['u' => $userId]);
            if ($chk->fetchColumn()) {
                $stmt = $pdo->prepare('UPDATE user_needs SET un_isprm = :pmr, un_isanimal = :ani WHERE user_id = :u');
            } else {
                $stmt = $pdo->prepare('INSERT INTO user_needs (user_id, un_isprm, un_isanimal) VALUES (:u, :pmr, :ani)');
            }
            $stmt->execute(['u' => $userId, 'pmr' => $pmr, 'ani' => $animal]);
            flash_redirect('ok', 'Vos besoins particuliers ont été enregistrés.');
        }

        if ($operation === 'update_profile') {
            $pseudo = trim((string)($_POST['pseudo'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $current = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['mdp'] ?? '');

            if (longueur_texte($pseudo) > 100) {
                flash_redirect('err', 'Le pseudo ne doit pas dépasser 100 caractères.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                flash_redirect('err', 'Adresse e-mail invalide (150 caractères maximum).');
            }
            if ($current === '' || strlen($current) > 4096) {
                flash_redirect('err', 'Saisissez votre mot de passe actuel.');
            }
            if ($newPassword !== '' && (longueur_texte($newPassword) < 12 || strlen($newPassword) > 4096)) {
                flash_redirect('err', 'Le nouveau mot de passe doit contenir au moins 12 caractères.');
            }

            $stmt = $pdo->prepare('SELECT user_mdp FROM app_users WHERE user_id = :u LIMIT 1');
            $stmt->execute(['u' => $userId]);
            $hash = $stmt->fetchColumn();
            if (!is_string($hash) || !password_verify($current, $hash)) {
                flash_redirect('err', 'Mot de passe actuel incorrect.');
            }

            $pseudoSql = ($pseudo === '') ? null : $pseudo;
            try {
                if ($newPassword === '') {
                    $upd = $pdo->prepare('UPDATE app_users SET user_pseudo = :p, user_email = :e WHERE user_id = :u');
                    $upd->execute(['p' => $pseudoSql, 'e' => $email, 'u' => $userId]);
                } else {
                    $upd = $pdo->prepare('UPDATE app_users SET user_pseudo = :p, user_email = :e, user_mdp = :m WHERE user_id = :u');
                    $upd->execute([
                        'p' => $pseudoSql,
                        'e' => $email,
                        'm' => password_hash($newPassword, PASSWORD_DEFAULT),
                        'u' => $userId,
                    ]);
                }
            } catch (PDOException $e) {
                // Pour PostgreSQL : ($e->getCode() === '23505')
                if ($e->getCode() === '23000' && (($e->errorInfo[1] ?? null) === 1062)) {
                    flash_redirect('err', 'Cette adresse e-mail est déjà utilisée.');
                }
                throw $e;
            }
            $_SESSION['user_email'] = $email;
            flash_redirect('ok', 'Profil mis à jour.');
        }

        if ($operation === 'delete_account') {
            $current = (string)($_POST['current_password'] ?? '');
            $confirm = isset($_POST['confirm_delete']);
            if (!$confirm || $current === '' || strlen($current) > 4096) {
                flash_redirect('err', 'Cochez la case de confirmation et saisissez votre mot de passe.');
            }
            $stmt = $pdo->prepare('SELECT user_mdp FROM app_users WHERE user_id = :u LIMIT 1');
            $stmt->execute(['u' => $userId]);
            $hash = $stmt->fetchColumn();
            if (!is_string($hash) || !password_verify($current, $hash)) {
                flash_redirect('err', 'Mot de passe actuel incorrect.');
            }

            // Anonymisation RGPD conforme au schéma REFUGE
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
            auth_page('Compte supprimé', 'Vos données personnelles ont été supprimées et votre compte anonymisé.', 'index.html', 'Retour à l’accueil');
        }

        flash_redirect('err', 'Opération inconnue.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('espace.php : ' . $e->getMessage());
        flash_redirect('err', 'Erreur serveur lors du traitement de votre demande.');
    }
}

$flash = $_SESSION['flash_espace'] ?? null;
unset($_SESSION['flash_espace']);
$csrf = csrf_token();

$qUser = $pdo->prepare('SELECT user_pseudo, user_email FROM app_users WHERE user_id = :u LIMIT 1');
$qUser->execute(['u' => $userId]);
$profil = $qUser->fetch() ?: ['user_pseudo' => '', 'user_email' => $_SESSION['user_email'] ?? ''];

$qNeeds = $pdo->prepare('SELECT un_isprm, un_isanimal FROM user_needs WHERE user_id = :u LIMIT 1');
$qNeeds->execute(['u' => $userId]);
$besoins = $qNeeds->fetch() ?: ['un_isprm' => 0, 'un_isanimal' => 0];

$qFavs = $pdo->prepare(
    'SELECT c.center_id, c.center_name, t.town_name, c.center_display_state,
            c.center_available_place, c.center_capacity, c.center_upd_date
     FROM favorite_centers f
     JOIN v_centers c ON c.center_id = f.center_id
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     WHERE f.user_id = :u
     ORDER BY t.town_name, c.center_name'
);
$qFavs->execute(['u' => $userId]);
$favoris = $qFavs->fetchAll();
$favIds = array_column($favoris, 'center_id');

$tousCentres = $pdo->query(
    'SELECT c.center_id, c.center_name, t.town_name, c.center_display_state
     FROM v_centers c
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     ORDER BY t.town_name, c.center_name'
)->fetchAll();
$centresDisponibles = array_values(array_filter(
    $tousCentres,
    static fn(array $c): bool => !in_array($c['center_id'], $favIds, true)
));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mon espace – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="css/style.css" rel="stylesheet">
    <style>
        .page-wrap { max-width: 1000px; margin: 1.5rem auto; padding: 0 1rem; display: grid; gap: 1.25rem; }
        .card { background: #fff; border: 1px solid #d9dee3; border-radius: 8px; padding: 1.25rem; }
        .card h2 { margin-top: 0; font-size: 1.2rem; }
        .msg-ok { background: #d1e7dd; color: #0f5132; padding: .75rem 1rem; border-radius: 6px; }
        .msg-err { background: #f8d7da; color: #842029; padding: .75rem 1rem; border-radius: 6px; }
        .field { display: grid; gap: .3rem; margin-bottom: .75rem; max-width: 420px; }
        .field input[type="text"], .field input[type="email"], .field input[type="password"], select {
            padding: .45rem .6rem; border: 1px solid #b6bec7; border-radius: 4px; font: inherit;
        }
        .row-inline { display: flex; flex-wrap: wrap; gap: .6rem; align-items: center; }
        .btn { padding: .45rem .85rem; border: 1px solid #1b314b; background: #1b314b; color: #fff; border-radius: 4px; cursor: pointer; font: inherit; }
        .btn-danger { background: #b02a37; border-color: #b02a37; }
        .btn-sec { background: #fff; color: #1b314b; }
        table { width: 100%; border-collapse: collapse; font-size: .95rem; }
        th, td { padding: .55rem; border-bottom: 1px solid #e4e8ec; text-align: left; vertical-align: middle; }
        .table-wrap { overflow-x: auto; }
        .badge { display: inline-block; padding: .15rem .5rem; border-radius: 12px; font-size: .82rem; font-weight: 600; }
        .badge-Ouvert { background: #d1e7dd; color: #0f5132; }
        .badge-Complet { background: #fff3cd; color: #664d03; }
        .badge-Fermé { background: #e2e3e5; color: #41464b; }
        .danger-zone { border-color: #f1aeb5; }
    </style>
</head>
<body>
<nav class="navigation">
    <a href="index.html" class="logo"><i class="bi bi-fire"></i> REFUGE</a>
    <details class="menu">
        <summary>Menu</summary>
        <div class="liens">
            <a href="index.html">Carte</a>
            <a href="centres.html">Trouver un centre</a>
            <a href="alertes.html">Alertes</a>
            <a href="aide.html">Aide</a>
            <a href="espace.php" class="actif">Mon espace</a>
            <form method="post" action="deconnexion.php"><button type="submit">Déconnexion</button></form>
        </div>
    </details>
    <div class="navigation-liens">
        <a href="index.html">Carte</a>
        <a href="centres.html">Trouver un centre</a>
        <a href="alertes.html">Alertes</a>
        <a href="aide.html">Aide</a>
    </div>
    <div class="compte">
        <a href="espace.php" class="actif">Mon espace</a>
        <span><?= h($profil['user_email']) ?></span>
        <form method="post" action="deconnexion.php"><button type="submit">Déconnexion</button></form>
    </div>
</nav>

<main class="page-wrap">
    <h1>Mon espace</h1>

    <?php if (is_array($flash)): ?>
        <div class="<?= $flash['type'] === 'ok' ? 'msg-ok' : 'msg-err' ?>"><?= h($flash['text']) ?></div>
    <?php endif; ?>

    <section class="card">
        <h2>Mes centres favoris</h2>
        <?php if ($favoris === []): ?>
            <p>Aucun centre mémorisé pour le moment.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Centre</th><th>Commune</th><th>État</th><th>Places</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($favoris as $f): ?>
                        <tr>
                            <td><a href="centre.html?id=<?= (int)$f['center_id'] ?>"><?= h($f['center_name']) ?></a></td>
                            <td><?= h($f['town_name']) ?></td>
                            <td><span class="badge badge-<?= h($f['center_display_state']) ?>"><?= h($f['center_display_state']) ?></span></td>
                            <td><?= (int)$f['center_available_place'] ?> / <?= (int)$f['center_capacity'] ?></td>
                            <td>
                                <form method="post" action="espace.php">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="operation" value="favorite_remove">
                                    <input type="hidden" name="center_id" value="<?= (int)$f['center_id'] ?>">
                                    <button type="submit" class="btn btn-sec">Retirer</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($centresDisponibles !== []): ?>
            <form method="post" action="espace.php" class="row-inline" style="margin-top:.9rem;">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="operation" value="favorite_add">
                <label for="center_id">Ajouter un centre :</label>
                <select id="center_id" name="center_id" required>
                    <option value="">-- Choisir un centre --</option>
                    <?php foreach ($centresDisponibles as $c): ?>
                        <option value="<?= (int)$c['center_id'] ?>">
                            <?= h($c['town_name']) ?> – <?= h($c['center_name']) ?> (<?= h($c['center_display_state']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn">Ajouter aux favoris</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Mes besoins particuliers</h2>
        <form method="post" action="espace.php">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="operation" value="save_needs">
            <p><label><input type="checkbox" name="pmr" <?= ((int)$besoins['un_isprm'] === 1) ? 'checked' : '' ?>> Accessibilité PMR requise</label></p>
            <p><label><input type="checkbox" name="animal" <?= ((int)$besoins['un_isanimal'] === 1) ? 'checked' : '' ?>> Accompagné d’un animal</label></p>
            <button type="submit" class="btn">Enregistrer mes besoins</button>
        </form>
    </section>

    <section class="card">
        <h2>Mon compte</h2>
        <form method="post" action="espace.php">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="operation" value="update_profile">
            <div class="field">
                <label for="pseudo">Pseudo (facultatif)</label>
                <input id="pseudo" name="pseudo" type="text" maxlength="100" value="<?= h($profil['user_pseudo']) ?>">
            </div>
            <div class="field">
                <label for="email">Adresse e-mail</label>
                <input id="email" name="email" type="email" maxlength="150" required value="<?= h($profil['user_email']) ?>">
            </div>
            <div class="field">
                <label for="mdp">Nouveau mot de passe (laisser vide pour conserver l’actuel, 12 car. min.)</label>
                <input id="mdp" name="mdp" type="password" autocomplete="new-password">
            </div>
            <div class="field">
                <label for="current_password">Mot de passe actuel (requis pour valider)</label>
                <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn">Mettre à jour</button>
        </form>
    </section>

    <section class="card danger-zone">
        <h2>Supprimer mes données (RGPD)</h2>
        <p>Cette action supprime vos favoris, vos besoins particuliers et vos zones d’intérêt, puis anonymise et désactive définitivement votre compte.</p>
        <form method="post" action="espace.php">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="operation" value="delete_account">
            <div class="field">
                <label for="del_password">Mot de passe actuel</label>
                <input id="del_password" name="current_password" type="password" required autocomplete="current-password">
            </div>
            <p><label><input type="checkbox" name="confirm_delete" required> Je confirme vouloir supprimer mes données et désactiver mon compte.</label></p>
            <button type="submit" class="btn btn-danger">Supprimer mon compte</button>
        </form>
    </section>
</main>

<footer>
    <span>REFUGE – Groupe 07 – SAE BUT2 S3 – IUT Amiens 2026/2027</span>
    <div>
        <a href="legal.html">Légal et vie privée</a> ·
        <a href="aide.html">Aide</a> ·
        <a href="plan.html">Plan du site</a>
    </div>
</footer>
</body>
</html>

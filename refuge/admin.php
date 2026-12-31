<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_role(['Admin']);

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
    $_SESSION['flash_admin'] = ['type' => $type, 'text' => $texte];
    header('Location: admin.php', true, 303);
    exit;
}

$adminId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('admin.php');
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create_user') {
            $pseudo = trim((string)($_POST['pseudo'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['mdp'] ?? '');
            $role = (string)($_POST['role'] ?? 'Agent');
            $service = trim((string)($_POST['affiliated_service'] ?? ''));
            $status = (string)($_POST['affiliated_status'] ?? 'Actif');

            if (longueur_texte($pseudo) > 100) {
                flash_redirect('err', 'Pseudo limité à 100 caractères.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
                flash_redirect('err', 'Adresse e-mail invalide (150 car. max).');
            }
            if (longueur_texte($password) < 12 || strlen($password) > 4096) {
                flash_redirect('err', 'Mot de passe : 12 caractères minimum.');
            }
            if (!in_array($role, ['Agent', 'Admin'], true)) {
                flash_redirect('err', 'Rôle invalide.');
            }

            if ($role === 'Agent') {
                if ($service === '' || longueur_texte($service) > 50 || !in_array($status, ['Actif', 'Suspendu'], true)) {
                    flash_redirect('err', 'Pour un agent, le service (50 car. max) et le statut sont obligatoires.');
                }
                $serviceSql = $service;
                $statusSql = $status;
            } else {
                $serviceSql = null;
                $statusSql = null;
            }

            $qGrp = $pdo->prepare('SELECT group_id FROM user_groups WHERE group_name = :g LIMIT 1');
            $qGrp->execute(['g' => $role]);
            $groupId = $qGrp->fetchColumn();
            if ($groupId === false) {
                flash_redirect('err', 'Groupe introuvable en base.');
            }

            try {
                $pdo->prepare(
                    'INSERT INTO app_users (group_id, user_pseudo, user_email, user_mdp, user_first_login, user_state, affiliated_service, affiliated_status)
                     VALUES (:g, :p, :e, :m, 0, \'Actif\', :s, :st)'
                )->execute([
                    'g' => (int)$groupId,
                    'p' => ($pseudo === '') ? null : $pseudo,
                    'e' => $email,
                    'm' => password_hash($password, PASSWORD_DEFAULT),
                    's' => $serviceSql,
                    'st' => $statusSql,
                ]);
            } catch (PDOException $e) {
                // Pour PostgreSQL : ($e->getCode() === '23505')
                if ($e->getCode() === '23000' && (($e->errorInfo[1] ?? null) === 1062)) {
                    flash_redirect('err', 'Un compte existe déjà avec cette adresse e-mail.');
                }
                throw $e;
            }
            flash_redirect('ok', 'Compte ' . $role . ' créé : ' . $email);
        }

        if ($action === 'toggle_state') {
            $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($targetId === false || $targetId === $adminId) {
                flash_redirect('err', 'Opération impossible sur ce compte.');
            }
            $q = $pdo->prepare('SELECT user_state, user_mdp FROM app_users WHERE user_id = :id LIMIT 1');
            $q->execute(['id' => $targetId]);
            $u = $q->fetch();
            if (!$u) {
                flash_redirect('err', 'Utilisateur introuvable.');
            }
            if ($u['user_mdp'] === 'ANONYMIZED') {
                flash_redirect('err', 'Un compte anonymisé (RGPD) ne peut pas être réactivé.');
            }
            $newState = ($u['user_state'] === 'Actif') ? 'Inactif' : 'Actif';
            $pdo->prepare('UPDATE app_users SET user_state = :st WHERE user_id = :id')->execute(['st' => $newState, 'id' => $targetId]);
            flash_redirect('ok', 'État du compte passé à : ' . $newState . '.');
        }

        if ($action === 'toggle_agent_status') {
            $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($targetId === false) {
                flash_redirect('err', 'Identifiant invalide.');
            }
            $q = $pdo->prepare(
                'SELECT u.affiliated_status, u.user_mdp, g.group_name
                 FROM app_users u
                 JOIN user_groups g ON g.group_id = u.group_id
                 WHERE u.user_id = :id LIMIT 1'
            );
            $q->execute(['id' => $targetId]);
            $u = $q->fetch();
            if (!$u || $u['group_name'] !== 'Agent' || $u['user_mdp'] === 'ANONYMIZED') {
                flash_redirect('err', 'Habilitation modifiable uniquement pour un agent non anonymisé.');
            }
            $newStatus = ($u['affiliated_status'] === 'Actif') ? 'Suspendu' : 'Actif';
            $pdo->prepare('UPDATE app_users SET affiliated_status = :st WHERE user_id = :id')->execute(['st' => $newStatus, 'id' => $targetId]);
            flash_redirect('ok', 'Habilitation agent passée à : ' . $newStatus . '.');
        }

        if ($action === 'save_setting') {
            $paramId = filter_var($_POST['param_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $value = trim((string)($_POST['param_value'] ?? ''));
            if ($paramId === false || $value === '' || longueur_texte($value) > 100) {
                flash_redirect('err', 'Valeur de paramètre invalide.');
            }
            $q = $pdo->prepare('SELECT param_name FROM settings WHERE param_id = :id LIMIT 1');
            $q->execute(['id' => $paramId]);
            $name = $q->fetchColumn();
            if ($name === false) {
                flash_redirect('err', 'Paramètre introuvable.');
            }
            if ($name === 'delai_obsolescence_heures') {
                $v = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]);
                if ($v === false) {
                    flash_redirect('err', 'Le délai d’obsolescence doit être un entier entre 1 et 720 heures.');
                }
            }
            if ($name === 'conservation_donnees_mois') {
                $v = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 120]]);
                if ($v === false) {
                    flash_redirect('err', 'La durée de conservation doit être un entier entre 1 et 120 mois.');
                }
            }
            $pdo->prepare(
                'UPDATE settings
                 SET param_value = :val, admin_id = :aid, param_upd_date = CURRENT_TIMESTAMP
                 WHERE param_id = :id'
            )->execute(['val' => $value, 'aid' => $adminId, 'id' => $paramId]);
            flash_redirect('ok', 'Paramètre « ' . $name . ' » mis à jour.');
        }

        flash_redirect('err', 'Action inconnue.');
    } catch (Throwable $e) {
        error_log('admin.php : ' . $e->getMessage());
        flash_redirect('err', 'Erreur serveur lors de l’enregistrement.');
    }
}

$flash = $_SESSION['flash_admin'] ?? null;
unset($_SESSION['flash_admin']);
$csrf = csrf_token();

$utilisateurs = $pdo->query(
    'SELECT u.user_id, u.user_pseudo, u.user_email, u.user_state, u.user_mdp,
            u.affiliated_service, u.affiliated_status, u.user_creation_date, g.group_name
     FROM app_users u
     JOIN user_groups g ON g.group_id = u.group_id
     ORDER BY g.group_name, u.user_id'
)->fetchAll();

$parametres = $pdo->query(
    'SELECT s.param_id, s.param_name, s.param_value, s.param_upd_date, u.user_email AS admin_email
     FROM settings s
     JOIN app_users u ON u.user_id = s.admin_id
     ORDER BY s.param_name'
)->fetchAll();

$historique = $pdo->query(
    'SELECT h.ch_date, c.center_name, u.user_email, h.ch_action_completed,
            h.ch_property_upd, h.ch_old_value, h.ch_new_value
     FROM center_history h
     JOIN centers c ON c.center_id = h.ch_center_id
     JOIN app_users u ON u.user_id = h.ch_agent_id
     ORDER BY h.ch_id DESC
     LIMIT 15'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administration – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="css/style.css" rel="stylesheet">
    <style>
        .page-wrap { max-width: 1150px; margin: 1.5rem auto; padding: 0 1rem; display: grid; gap: 1.25rem; }
        .card { background: #fff; border: 1px solid #d9dee3; border-radius: 8px; padding: 1.25rem; }
        .card h2 { margin-top: 0; font-size: 1.2rem; }
        .msg-ok { background: #d1e7dd; color: #0f5132; padding: .75rem 1rem; border-radius: 6px; }
        .msg-err { background: #f8d7da; color: #842029; padding: .75rem 1rem; border-radius: 6px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: .75rem; }
        .field { display: grid; gap: .3rem; margin-bottom: .65rem; }
        .field input, .field select, td input[type="text"] {
            padding: .4rem .55rem; border: 1px solid #b6bec7; border-radius: 4px; font: inherit;
        }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .92rem; }
        th, td { padding: .48rem; border-bottom: 1px solid #e4e8ec; text-align: left; vertical-align: middle; }
        .btn { padding: .38rem .75rem; border: 1px solid #1b314b; background: #1b314b; color: #fff; border-radius: 4px; cursor: pointer; font: inherit; }
        .btn-sec { background: #fff; color: #1b314b; }
        .actions { display: flex; flex-wrap: wrap; gap: .35rem; }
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
            <a href="admin.php" class="actif">Administration</a>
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
        <a href="admin.php" class="actif">Administration</a>
        <span><?= h($_SESSION['user_email'] ?? '') ?></span>
        <form method="post" action="deconnexion.php"><button type="submit">Déconnexion</button></form>
    </div>
</nav>

<main class="page-wrap">
    <h1>Administration</h1>

    <?php if (is_array($flash)): ?>
        <div class="<?= $flash['type'] === 'ok' ? 'msg-ok' : 'msg-err' ?>"><?= h($flash['text']) ?></div>
    <?php endif; ?>

    <section class="card">
        <h2>Créer un compte agent ou administrateur</h2>
        <form method="post" action="admin.php">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="create_user">
            <div class="grid-2">
                <div class="field">
                    <label for="role">Rôle</label>
                    <select id="role" name="role">
                        <option value="Agent" selected>Agent</option>
                        <option value="Admin">Admin</option>
                    </select>
                </div>
                <div class="field">
                    <label for="pseudo">Nom / Pseudo</label>
                    <input id="pseudo" name="pseudo" type="text" maxlength="100">
                </div>
                <div class="field">
                    <label for="email">Adresse e-mail</label>
                    <input id="email" name="email" type="email" maxlength="150" required>
                </div>
                <div class="field">
                    <label for="mdp">Mot de passe (12 car. min.)</label>
                    <input id="mdp" name="mdp" type="password" required autocomplete="new-password">
                </div>
                <div class="field agent-only">
                    <label for="affiliated_service">Service de rattachement (Agent)</label>
                    <input id="affiliated_service" name="affiliated_service" type="text" maxlength="50" placeholder="Ex. SDIS 80">
                </div>
                <div class="field agent-only">
                    <label for="affiliated_status">Habilitation (Agent)</label>
                    <select id="affiliated_status" name="affiliated_status">
                        <option value="Actif" selected>Actif</option>
                        <option value="Suspendu">Suspendu</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn">Créer le compte</button>
        </form>
    </section>

    <section class="card">
        <h2>Comptes utilisateurs (<?= count($utilisateurs) ?>)</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>ID</th><th>E-mail</th><th>Pseudo</th><th>Rôle</th><th>Service</th><th>Habilitation</th><th>État</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($utilisateurs as $u): $estAnonyme = ($u['user_mdp'] === 'ANONYMIZED'); ?>
                    <tr>
                        <td><?= (int)$u['user_id'] ?></td>
                        <td><?= h($u['user_email']) ?></td>
                        <td><?= h($u['user_pseudo'] ?? '–') ?></td>
                        <td><?= h($u['group_name']) ?></td>
                        <td><?= h($u['affiliated_service'] ?? '–') ?></td>
                        <td><?= h($u['affiliated_status'] ?? '–') ?></td>
                        <td><?= h($u['user_state']) ?></td>
                        <td class="actions">
                            <?php if ((int)$u['user_id'] !== $adminId && !$estAnonyme): ?>
                                <form method="post" action="admin.php">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="toggle_state">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                    <button type="submit" class="btn btn-sec">
                                        <?= $u['user_state'] === 'Actif' ? 'Désactiver' : 'Activer' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($u['group_name'] === 'Agent' && !$estAnonyme): ?>
                                <form method="post" action="admin.php">
                                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                    <input type="hidden" name="action" value="toggle_agent_status">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                    <button type="submit" class="btn">
                                        <?= $u['affiliated_status'] === 'Actif' ? 'Suspendre' : 'Rétablir' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if ($estAnonyme): ?>
                                <span>Anonymisé</span>
                            <?php elseif ((int)$u['user_id'] === $adminId): ?>
                                <span>(Vous)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Paramètres généraux</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Paramètre</th><th>Valeur</th><th>Modifié par</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($parametres as $p): ?>
                    <tr>
                        <td><?= h($p['param_name']) ?></td>
                        <td>
                            <form method="post" action="admin.php" style="display:flex; gap:.4rem;">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="save_setting">
                                <input type="hidden" name="param_id" value="<?= (int)$p['param_id'] ?>">
                                <input type="text" name="param_value" maxlength="100" value="<?= h($p['param_value']) ?>" required>
                                <button type="submit" class="btn">Sauver</button>
                            </form>
                        </td>
                        <td><?= h($p['admin_email']) ?></td>
                        <td><?= h($p['param_upd_date']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Dernières modifications de centres (15)</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Centre</th><th>Agent</th><th>Action</th><th>Champ</th><th>Ancienne</th><th>Nouvelle</th></tr></thead>
                <tbody>
                <?php foreach ($historique as $row): ?>
                    <tr>
                        <td><?= h($row['ch_date']) ?></td>
                        <td><?= h($row['center_name']) ?></td>
                        <td><?= h($row['user_email']) ?></td>
                        <td><?= h($row['ch_action_completed']) ?></td>
                        <td><?= h($row['ch_property_upd'] ?? '–') ?></td>
                        <td><?= h($row['ch_old_value'] ?? '–') ?></td>
                        <td><?= h($row['ch_new_value'] ?? '–') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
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

<script>
const selRole = document.getElementById('role');
const blocsAgent = document.querySelectorAll('.agent-only');
if (selRole) {
    const sync = () => blocsAgent.forEach(el => { el.hidden = selRole.value !== 'Agent'; });
    selRole.addEventListener('change', sync);
    sync();
}
</script>
</body>
</html>

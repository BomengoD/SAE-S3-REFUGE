<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function longueur_texte(string $texte): int
{
    return function_exists('mb_strlen') ? mb_strlen($texte, 'UTF-8') : strlen($texte);
}

function flash_agent_form(string $type, string $texte, string $cible = 'agent-form.php'): never
{
    $_SESSION['flash_agent_form'] = ['type' => $type, 'text' => $texte];
    header('Location: ' . $cible, true, 303);
    exit;
}

$adminId = (int)$_SESSION['user_id'];

$rolesRows = $pdo->query(
    "SELECT group_id, group_name
     FROM user_groups
     WHERE group_name IN ('Agent', 'Admin')
     ORDER BY group_name"
)->fetchAll();

$rolesMap = [];
foreach ($rolesRows as $r) {
    $rolesMap[(string)$r['group_name']] = (int)$r['group_id'];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('agent-form.php');

    $rawId = trim((string)($_POST['user_id'] ?? ''));
    $targetId = ($rawId === '') ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $retour = ($targetId !== null && $targetId !== false) ? 'agent-form.php?id=' . $targetId : 'agent-form.php';

    $nom = trim((string)($_POST['nom'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $mdp = (string)($_POST['mdp'] ?? '');
    $role = (string)($_POST['role'] ?? 'Agent');
    $userState = isset($_POST['actif']) ? 'Actif' : 'Inactif';
    $affInput = (string)($_POST['affiliated_status'] ?? 'Actif');

    if ($targetId === false) {
        flash_agent_form('err', 'Identifiant de compte invalide.', 'index.php');
    }
    if (!isset($rolesMap['Agent'], $rolesMap['Admin'])) {
        flash_agent_form('err', 'Les groupes Agent/Admin sont absents de la table user_groups.', $retour);
    }
    if ($nom === '' || longueur_texte($nom) > 100) {
        flash_agent_form('err', 'Saisissez un nom valide (100 caractères maximum).', $retour);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        flash_agent_form('err', 'Adresse e-mail invalide (150 caractères maximum).', $retour);
    }
    if (!in_array($role, ['Agent', 'Admin'], true)) {
        flash_agent_form('err', 'Rôle invalide.', $retour);
    }
    if ($targetId === $adminId && $role !== 'Admin') {
        flash_agent_form('err', 'Vous ne pouvez pas retirer votre propre rôle d’administrateur.', $retour);
    }
    if ($targetId === $adminId && $userState !== 'Actif') {
        flash_agent_form('err', 'Vous ne pouvez pas désactiver votre propre compte.', $retour);
    }

    if ($targetId === null) {
        if ($mdp === '' || longueur_texte($mdp) < 12 || strlen($mdp) > 4096) {
            flash_agent_form('err', 'Le mot de passe provisoire doit contenir au moins 12 caractères.', $retour);
        }
    } elseif ($mdp !== '' && (longueur_texte($mdp) < 12 || strlen($mdp) > 4096)) {
        flash_agent_form('err', 'Le nouveau mot de passe doit contenir au moins 12 caractères.', $retour);
    }

    $affiliatedStatus = null;
    if ($role === 'Agent') {
        if (!in_array($affInput, ['Actif', 'Suspendu'], true)) {
            flash_agent_form('err', 'Statut d’affiliation invalide.', $retour);
        }
        $affiliatedStatus = $affInput;
    }

    $groupId = $rolesMap[$role];

    try {
        if ($targetId === null) {
            $pdo->prepare(
                'INSERT INTO app_users (user_pseudo, user_email, user_mdp, group_id, user_state, affiliated_status)
                 VALUES (:pseudo, :email, :mdp, :gid, :state, :aff)'
            )->execute([
                'pseudo' => $nom,
                'email' => $email,
                'mdp' => password_hash($mdp, PASSWORD_DEFAULT),
                'gid' => $groupId,
                'state' => $userState,
                'aff' => $affiliatedStatus,
            ]);

            $_SESSION['flash_admin_index'] = ['type' => 'ok', 'text' => 'Compte « ' . $nom . ' » créé.'];
            header('Location: index.php', true, 303);
            exit;
        }

        $qEx = $pdo->prepare(
            "SELECT u.user_id, u.user_mdp
             FROM app_users u
             JOIN user_groups g ON g.group_id = u.group_id
             WHERE u.user_id = :id
               AND g.group_name IN ('Agent', 'Admin')
             LIMIT 1"
        );
        $qEx->execute(['id' => $targetId]);
        $existant = $qEx->fetch();
        if (!$existant || $existant['user_mdp'] === 'ANONYMIZED') {
            $_SESSION['flash_admin_index'] = ['type' => 'err', 'text' => 'Compte introuvable ou non modifiable.'];
            header('Location: index.php', true, 303);
            exit;
        }

        if ($mdp === '') {
            $pdo->prepare(
                'UPDATE app_users
                 SET user_pseudo = :pseudo,
                     user_email = :email,
                     group_id = :gid,
                     user_state = :state,
                     affiliated_status = :aff
                 WHERE user_id = :id'
            )->execute([
                'pseudo' => $nom,
                'email' => $email,
                'gid' => $groupId,
                'state' => $userState,
                'aff' => $affiliatedStatus,
                'id' => $targetId,
            ]);
        } else {
            $pdo->prepare(
                'UPDATE app_users
                 SET user_pseudo = :pseudo,
                     user_email = :email,
                     user_mdp = :mdp,
                     group_id = :gid,
                     user_state = :state,
                     affiliated_status = :aff
                 WHERE user_id = :id'
            )->execute([
                'pseudo' => $nom,
                'email' => $email,
                'mdp' => password_hash($mdp, PASSWORD_DEFAULT),
                'gid' => $groupId,
                'state' => $userState,
                'aff' => $affiliatedStatus,
                'id' => $targetId,
            ]);
        }

        if ($targetId === $adminId) {
            $_SESSION['user_email'] = $email;
        }

        $_SESSION['flash_admin_index'] = ['type' => 'ok', 'text' => 'Compte « ' . $nom . ' » mis à jour.'];
        header('Location: index.php', true, 303);
        exit;
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' && (($e->errorInfo[1] ?? null) === 1062)) {
            flash_agent_form('err', 'Cette adresse e-mail est déjà utilisée.', $retour);
        }
        error_log('admin/agent-form.php : ' . $e->getMessage());
        flash_agent_form('err', 'Erreur serveur lors de l’enregistrement (vérifiez le schéma de app_users).', $retour);
    } catch (Throwable $e) {
        error_log('admin/agent-form.php : ' . $e->getMessage());
        flash_agent_form('err', 'Erreur serveur lors de l’enregistrement.', $retour);
    }
}

$compteEdit = null;
if (isset($_GET['id']) && $_GET['id'] !== '') {
    $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editId === false) {
        $_SESSION['flash_admin_index'] = ['type' => 'err', 'text' => 'Identifiant de compte invalide.'];
        header('Location: index.php', true, 303);
        exit;
    }
    $q = $pdo->prepare(
        "SELECT u.user_id, u.user_pseudo, u.user_email, u.user_state, u.user_mdp,
                u.affiliated_status, g.group_name
         FROM app_users u
         JOIN user_groups g ON g.group_id = u.group_id
         WHERE u.user_id = :id
           AND g.group_name IN ('Agent', 'Admin')
         LIMIT 1"
    );
    $q->execute(['id' => $editId]);
    $compteEdit = $q->fetch();
    if (!$compteEdit || $compteEdit['user_mdp'] === 'ANONYMIZED') {
        $_SESSION['flash_admin_index'] = ['type' => 'err', 'text' => 'Compte introuvable ou anonymisé.'];
        header('Location: index.php', true, 303);
        exit;
    }
}

$estSoiMeme = ($compteEdit !== null && (int)$compteEdit['user_id'] === $adminId);
$roleValeur = $compteEdit ? (string)$compteEdit['group_name'] : 'Agent';
$affValeur = ($compteEdit && $compteEdit['affiliated_status'] === 'Suspendu') ? 'Suspendu' : 'Actif';
$actifValeur = ($compteEdit === null || $compteEdit['user_state'] === 'Actif');

$flash = $_SESSION['flash_agent_form'] ?? null;
unset($_SESSION['flash_agent_form']);
$csrf = csrf_token();
$titrePage = $compteEdit ? 'Modifier le compte : ' . ($compteEdit['user_pseudo'] ?? $compteEdit['user_email']) : 'Créer un agent';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titrePage) ?> – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/admin/creer_agent.css" rel="stylesheet">
</head>
<body>
    <nav class="navigation">
        <a class="logo" href="index.php">
            <i class="bi bi-fire"></i> REFUGE
            <span class="badge-admin">Admin</span>
        </a>
        <details class="menu">
            <summary>Menu</summary>
            <div class="liens">
                <a class="active" href="index.php">Comptes agents</a>
                <a href="../agent/index.php">Espace agent</a>
                <a href="parametres.php">Paramètres</a>
                <a href="../index.html">Site public</a>
                <form method="post" action="../deconnexion.php" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
                </form>
            </div>
        </details>
        <div class="navigation-liens">
            <a class="active" href="index.php">Comptes agents</a>
            <a href="../agent/index.php">Espace agent</a>
            <a href="parametres.php">Paramètres</a>
            <a href="../index.html">Site public</a>
            <form method="post" action="../deconnexion.php" style="display:inline;margin:0;">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
            </form>
        </div>
    </nav>

    <main id="contenu">
        <div class="fil-ariane">
            <a href="index.php">Comptes agents</a>
            <span> / </span>
            <span><?= h($titrePage) ?></span>
        </div>

        <h1><?= h($titrePage) ?></h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="form-agent" action="agent-form.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <?php if ($compteEdit): ?>
                <input type="hidden" name="user_id" value="<?= (int)$compteEdit['user_id'] ?>">
            <?php endif; ?>

            <div class="champ">
                <label for="nom">Nom complet</label>
                <input type="text" id="nom" name="nom" maxlength="100" required value="<?= h($compteEdit['user_pseudo'] ?? '') ?>">
            </div>

            <div class="champ">
                <label for="email">Adresse e-mail</label>
                <input type="email" id="email" name="email" maxlength="150" required autocomplete="email" value="<?= h($compteEdit['user_email'] ?? '') ?>">
            </div>

            <div class="champ">
                <label for="mdp"><?= $compteEdit ? 'Nouveau mot de passe' : 'Mot de passe provisoire' ?></label>
                <input
                    type="password"
                    id="mdp"
                    name="mdp"
                    minlength="12"
                    autocomplete="new-password"
                    <?= $compteEdit ? '' : 'required' ?>>
                <p class="aide-champ">
                    <?= $compteEdit
                        ? '12 caractères minimum. Laissez vide pour conserver le mot de passe actuel.'
                        : 'Le mot de passe doit contenir au moins 12 caractères.' ?>
                </p>
            </div>

            <div class="champ">
                <label for="role">Rôle</label>
                <?php if ($estSoiMeme): ?>
                    <input type="hidden" name="role" value="Admin">
                    <select id="role" disabled>
                        <option value="Admin" selected>Administrateur</option>
                    </select>
                    <p class="aide-champ">Vous ne pouvez pas modifier votre propre rôle.</p>
                <?php else: ?>
                    <select id="role" name="role" required>
                        <option value="Agent" <?= $roleValeur === 'Agent' ? 'selected' : '' ?>>Agent</option>
                        <option value="Admin" <?= $roleValeur === 'Admin' ? 'selected' : '' ?>>Administrateur</option>
                    </select>
                <?php endif; ?>
            </div>

            <div class="champ" id="bloc-affiliation" <?= $roleValeur === 'Agent' ? '' : 'hidden' ?>>
                <label for="affiliated_status">Statut d’affiliation (agent)</label>
                <select id="affiliated_status" name="affiliated_status" <?= $roleValeur === 'Agent' ? '' : 'disabled' ?>>
                    <option value="Actif" <?= $affValeur === 'Actif' ? 'selected' : '' ?>>Actif</option>
                    <option value="Suspendu" <?= $affValeur === 'Suspendu' ? 'selected' : '' ?>>Suspendu</option>
                </select>
            </div>

            <div class="champ-actif">
                <?php if ($estSoiMeme): ?>
                    <input type="hidden" name="actif" value="1">
                    <input type="checkbox" id="actif" checked disabled>
                    <label for="actif">Compte actif (non désactivable pour votre propre compte)</label>
                <?php else: ?>
                    <input type="checkbox" id="actif" name="actif" <?= $actifValeur ? 'checked' : '' ?>>
                    <label for="actif">Compte actif</label>
                <?php endif; ?>
            </div>

            <div class="boutons-formulaire">
                <button type="submit" class="bouton-enregistrer">Enregistrer</button>
                <a href="index.php" class="bouton-annuler">Annuler</a>
            </div>
        </form>
    </main>

    <footer>
        <span>REFUGE – Groupe 07 – SAE BUT2 S3 – IUT Amiens 2026/2027</span>
        <div>
            <a href="../legal.html">Légal et vie privée</a> ·
            <a href="../aide.html">Aide</a> ·
            <a href="../plan.html">Plan du site</a>
        </div>
    </footer>

    <script>
        const selRole = document.getElementById('role');
        const blocAffiliation = document.getElementById('bloc-affiliation');
        const selAffiliation = document.getElementById('affiliated_status');

        if (selRole && blocAffiliation && selAffiliation && !selRole.disabled) {
            function syncAffiliation() {
                const estAgent = (selRole.value === 'Agent');
                blocAffiliation.hidden = !estAgent;
                selAffiliation.disabled = !estAgent;
            }
            selRole.addEventListener('change', syncAffiliation);
            syncAffiliation();
        }
    </script>
</body>
</html>

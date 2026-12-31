<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_admin(string $type, string $texte): never
{
    $_SESSION['flash_admin_index'] = ['type' => $type, 'text' => $texte];
    header('Location: index.php', true, 303);
    exit;
}

$adminId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('index.php');
    $action = (string)($_POST['action'] ?? '');
    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($action === 'toggle_state' && $targetId !== false && $targetId !== $adminId) {
        $q = $pdo->prepare('SELECT user_state, user_mdp FROM app_users WHERE user_id = :id LIMIT 1');
        $q->execute(['id' => $targetId]);
        $u = $q->fetch();
        if (!$u || $u['user_mdp'] === 'ANONYMIZED') {
            flash_admin('err', 'Impossible de modifier ce compte.');
        }
        $nouvelEtat = ($u['user_state'] === 'Actif') ? 'Inactif' : 'Actif';
        $pdo->prepare('UPDATE app_users SET user_state = :st WHERE user_id = :id')
            ->execute(['st' => $nouvelEtat, 'id' => $targetId]);
        flash_admin('ok', 'Compte passé à : ' . $nouvelEtat . '.');
    }

    flash_admin('err', 'Action non autorisée.');
}

$flash = $_SESSION['flash_admin_index'] ?? null;
unset($_SESSION['flash_admin_index']);
$csrf = csrf_token();

$comptes = $pdo->query(
    "SELECT u.user_id, u.user_pseudo, u.user_email, u.user_state, u.user_mdp,
            u.affiliated_status, g.group_name
     FROM app_users u
     JOIN user_groups g ON g.group_id = u.group_id
     WHERE g.group_name IN ('Agent', 'Admin')
     ORDER BY g.group_name, u.user_id"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Comptes agents – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/admin/index.css" rel="stylesheet">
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

    <main class="contenu">
        <h1>Comptes agents</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <a href="agent-form.php" class="bouton-principal">
            <i class="bi bi-person-plus"></i> Créer un agent
        </a>
        <div class="tableau-container">
            <table class="tableau-agents">
                <thead>
                    <tr>
                        <th>Nom</th>
                        <th>E-mail</th>
                        <th>Rôle</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($comptes as $u):
                    $estActif = ($u['user_state'] === 'Actif' && ($u['group_name'] !== 'Agent' || $u['affiliated_status'] === 'Actif'));
                    $libelleStatut = ($u['user_state'] !== 'Actif')
                        ? 'Désactivé'
                        : (($u['group_name'] === 'Agent' && $u['affiliated_status'] === 'Suspendu') ? 'Suspendu' : 'Actif');
                    $estSoiMeme = ((int)$u['user_id'] === $adminId);
                    $estAnonyme = ($u['user_mdp'] === 'ANONYMIZED');
                ?>
                    <tr>
                        <td><?= h($u['user_pseudo'] ?? '–') ?></td>
                        <td><?= h($u['user_email']) ?></td>
                        <td><?= h($u['group_name']) ?></td>
                        <td>
                            <span class="statut <?= $estActif ? 'actif' : 'desactive' ?>"><?= h($libelleStatut) ?></span>
                        </td>
                        <td class="actions">
                            <a href="agent-form.php?id=<?= (int)$u['user_id'] ?>" class="bouton-modifier">
                                <i class="bi bi-pencil"></i> Modifier / rôles
                            </a>
                            <?php if (!$estSoiMeme && !$estAnonyme): ?>
                                <?php if ($u['user_state'] === 'Actif'): ?>
                                    <button type="button" class="bouton-desactiver" onclick="ouvrirModal(<?= (int)$u['user_id'] ?>)">
                                        <i class="bi bi-person-x"></i> Désactiver
                                    </button>
                                <?php else: ?>
                                    <form method="post" action="index.php" style="display:inline;margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="toggle_state">
                                        <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                        <button type="submit" class="bouton-modifier">
                                            <i class="bi bi-person-check"></i> Réactiver
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>

    <footer>
        <span>REFUGE – Groupe 07 – SAE BUT2 S3 – IUT Amiens 2026/2027</span>
        <div>
            <a href="../legal.html">Légal et vie privée</a> ·
            <a href="../aide.html">Aide</a> ·
            <a href="../plan.html">Plan du site</a>
        </div>
    </footer>

    <div class="modal" id="modal-desactivation">
        <div class="modal-contenu">
            <h2>Désactiver ce compte ?</h2>
            <p>L'utilisateur ne pourra plus se connecter.</p>
            <form method="post" action="index.php">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="toggle_state">
                <input type="hidden" name="user_id" id="modal-user-id" value="">
                <div class="modal-actions">
                    <button type="button" class="bouton-annuler" onclick="fermerModal()">Annuler</button>
                    <button type="submit" class="bouton-confirmer">Désactiver</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function ouvrirModal(id) {
            document.getElementById("modal-user-id").value = id;
            document.getElementById("modal-desactivation").style.display = "flex";
        }
        function fermerModal() {
            document.getElementById("modal-desactivation").style.display = "none";
        }
    </script>
</body>
</html>

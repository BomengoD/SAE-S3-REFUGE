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

function flash_parametres(string $type, string $texte): never
{
    $_SESSION['flash_admin_parametres'] = ['type' => $type, 'text' => $texte];
    header('Location: parametres.php', true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('parametres.php');

    $seuil = filter_var($_POST['seuil'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]);
    $sess = filter_var($_POST['sess'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 5, 'max_range' => 1440]]);
    $exo = trim((string)($_POST['exo'] ?? ''));

    if ($seuil === false) {
        flash_parametres('err', 'Le seuil « information ancienne » doit être un entier entre 1 et 720 heures.');
    }
    if ($sess === false) {
        flash_parametres('err', 'La durée de session doit être un entier entre 5 et 1440 minutes.');
    }
    if ($exo === '' || longueur_texte($exo) > 100) {
        flash_parametres('err', 'Le libellé du mode exercice est requis (100 caractères maximum).');
    }

    $aSauvegarder = [
        'delai_obsolescence_heures' => (string)$seuil,
        'duree_session_minutes' => (string)$sess,
        'libelle_exercice' => $exo,
    ];

    try {
        $pdo->beginTransaction();
        $qChk = $pdo->prepare('SELECT 1 FROM settings WHERE param_name = :n LIMIT 1');
        $qUpd = $pdo->prepare('UPDATE settings SET param_value = :v WHERE param_name = :n');
        $qIns = $pdo->prepare('INSERT INTO settings (param_name, param_value) VALUES (:n, :v)');

        foreach ($aSauvegarder as $nom => $valeur) {
            $qChk->execute(['n' => $nom]);
            if ($qChk->fetchColumn() !== false) {
                $qUpd->execute(['n' => $nom, 'v' => $valeur]);
            } else {
                $qIns->execute(['n' => $nom, 'v' => $valeur]);
            }
        }

        $pdo->commit();
        flash_parametres('ok', 'Paramètres enregistrés dans la table settings.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('admin/parametres.php : ' . $e->getMessage());
        flash_parametres('err', 'Impossible d’enregistrer les paramètres (vérifiez les colonnes obligatoires de la table settings).');
    }
}

$paramsDb = [];
try {
    $rows = $pdo->query('SELECT param_name, param_value FROM settings ORDER BY param_name')->fetchAll();
    foreach ($rows as $row) {
        $paramsDb[(string)$row['param_name']] = (string)$row['param_value'];
    }
} catch (Throwable $e) {
    error_log('admin/parametres.php (lecture) : ' . $e->getMessage());
}

$seuilValeur = isset($paramsDb['delai_obsolescence_heures']) && is_numeric($paramsDb['delai_obsolescence_heures'])
    ? (int)$paramsDb['delai_obsolescence_heures']
    : 6;
$sessValeur = isset($paramsDb['duree_session_minutes']) && is_numeric($paramsDb['duree_session_minutes'])
    ? (int)$paramsDb['duree_session_minutes']
    : 30;
$exoValeur = $paramsDb['libelle_exercice'] ?? 'EXERCICE SAE';

$clesGerees = ['delai_obsolescence_heures', 'duree_session_minutes', 'libelle_exercice'];
$autresParams = array_diff_key($paramsDb, array_flip($clesGerees));

$flash = $_SESSION['flash_admin_parametres'] ?? null;
unset($_SESSION['flash_admin_parametres']);
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paramètres généraux – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/admin/parametres.css" rel="stylesheet">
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
                <a href="index.php">Comptes agents</a>
                <a href="../agent/index.php">Espace agent</a>
                <a class="active" href="parametres.php">Paramètres</a>
                <a href="../index.html">Site public</a>
                <form method="post" action="../deconnexion.php" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
                </form>
            </div>
        </details>
        <div class="navigation-liens">
            <a href="index.php">Comptes agents</a>
            <a href="../agent/index.php">Espace agent</a>
            <a class="active" href="parametres.php">Paramètres</a>
            <a href="../index.html">Site public</a>
            <form method="post" action="../deconnexion.php" style="display:inline;margin:0;">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
            </form>
        </div>
    </nav>

    <main class="contenu">
        <h1>Paramètres généraux</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="formulaire-parametres" action="parametres.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

            <div class="champ">
                <label for="seuil">Seuil « information ancienne » (heures)</label>
                <input
                    type="number"
                    id="seuil"
                    name="seuil"
                    min="1"
                    max="720"
                    value="<?= $seuilValeur ?>"
                    required>
                <p class="description">
                    Clé <code>delai_obsolescence_heures</code>. Détermine à partir de combien d'heures une information est signalée comme ancienne.
                </p>
            </div>

            <div class="champ">
                <label for="sess">Durée de session (minutes)</label>
                <input
                    type="number"
                    id="sess"
                    name="sess"
                    min="5"
                    max="1440"
                    value="<?= $sessValeur ?>"
                    required>
                <p class="description">
                    Clé <code>duree_session_minutes</code>. Durée avant expiration automatique de la session (à relire dans <code>auth_core.php</code> si vous voulez l’appliquer dynamiquement).
                </p>
            </div>

            <div class="champ">
                <label for="exo">Libellé du mode exercice</label>
                <input
                    type="text"
                    id="exo"
                    name="exo"
                    maxlength="100"
                    value="<?= h($exoValeur) ?>"
                    required>
                <p class="description">
                    Clé <code>libelle_exercice</code>. Texte affiché lorsque le site fonctionne en mode exercice.
                </p>
            </div>

            <div class="actions-formulaire">
                <button type="submit" class="bouton-enregistrer">
                    <i class="bi bi-check-circle"></i> Enregistrer
                </button>
            </div>
        </form>

        <?php if ($autresParams !== []): ?>
            <section style="margin-top:2rem;">
                <h2>Autres clés présentes dans <code>settings</code></h2>
                <div class="tableau-container">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th>Clé (<code>param_name</code>)</th>
                                <th>Valeur (<code>param_value</code>)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($autresParams as $k => $v): ?>
                            <tr>
                                <td><code><?= h($k) ?></code></td>
                                <td><?= h($v) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <footer>
        <span>
            REFUGE – Groupe 07 – SAE BUT2 S3 – IUT Amiens 2026/2027
        </span>
        <div>
            <a href="../legal.html">Légal et vie privée</a> ·
            <a href="../aide.html">Aide</a> ·
            <a href="../plan.html">Plan du site</a>
        </div>
    </footer>
</body>
</html>

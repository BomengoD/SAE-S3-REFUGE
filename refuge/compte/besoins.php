<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Enregistré']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_besoins(string $type, string $texte): never
{
    $_SESSION['flash_besoins'] = ['type' => $type, 'text' => $texte];
    header('Location: besoins.php', true, 303);
    exit;
}

$userId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('besoins.php');
    $pmr = isset($_POST['pmr']) ? 1 : 0;
    $ani = isset($_POST['ani']) ? 1 : 0;

    try {
        $chk = $pdo->prepare('SELECT un_id FROM user_needs WHERE user_id = :u LIMIT 1');
        $chk->execute(['u' => $userId]);
        if ($chk->fetchColumn() !== false) {
            $stmt = $pdo->prepare('UPDATE user_needs SET un_isprm = :pmr, un_isanimal = :ani WHERE user_id = :u');
        } else {
            $stmt = $pdo->prepare('INSERT INTO user_needs (user_id, un_isprm, un_isanimal) VALUES (:u, :pmr, :ani)');
        }
        $stmt->execute(['u' => $userId, 'pmr' => $pmr, 'ani' => $ani]);
        flash_besoins('ok', 'Vos besoins particuliers ont été enregistrés.');
    } catch (Throwable $e) {
        error_log('compte/besoins.php : ' . $e->getMessage());
        flash_besoins('err', 'Impossible d’enregistrer vos besoins pour le moment.');
    }
}

$flash = $_SESSION['flash_besoins'] ?? null;
unset($_SESSION['flash_besoins']);
$csrf = csrf_token();

$qNeeds = $pdo->prepare('SELECT un_isprm, un_isanimal FROM user_needs WHERE user_id = :u LIMIT 1');
$qNeeds->execute(['u' => $userId]);
$besoins = $qNeeds->fetch() ?: ['un_isprm' => 0, 'un_isanimal' => 0];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mes besoins particuliers – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/compte/besoins.css" rel="stylesheet">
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
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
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
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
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
            <span>Mes besoins particuliers</span>
        </div>

        <h1>Mes besoins particuliers</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="formulaire formulaire-besoins" action="besoins.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <p class="description">
                Facultatif. Ces informations servent uniquement à classer les centres.
            </p>

            <fieldset class="groupe-champs">
                <legend>Je suis concerné(e) par</legend>
                <div class="champ-case">
                    <input type="checkbox" id="pmr" name="pmr" <?= ((int)$besoins['un_isprm'] === 1) ? 'checked' : '' ?>>
                    <label for="pmr">Accessibilité PMR</label>
                </div>
                <div class="champ-case">
                    <input type="checkbox" id="enf" name="enf" disabled>
                    <label for="enf">Présence d'enfants <small>(non pris en charge par la base actuelle)</small></label>
                </div>
                <div class="champ-case">
                    <input type="checkbox" id="ani" name="ani" <?= ((int)$besoins['un_isanimal'] === 1) ? 'checked' : '' ?>>
                    <label for="ani">Animaux</label>
                </div>
            </fieldset>

            <div class="champ">
                <label for="autre">Autres besoins <small>(non pris en charge par la base actuelle)</small></label>
                <textarea id="autre" name="autre" rows="3" maxlength="200" disabled placeholder="Non enregistré dans le schéma user_needs actuel"></textarea>
            </div>

            <div class="boutons-formulaire">
                <button type="submit" class="bouton-enregistrer">Enregistrer</button>
                <a href="mon-espace.php" class="bouton-annuler">Annuler</a>
            </div>
        </form>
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
</body>
</html>

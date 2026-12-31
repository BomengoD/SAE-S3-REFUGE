<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Agent', 'Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$agentId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('centres.php');
    $centerId = filter_var($_POST['center_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($centerId === false) {
        $_SESSION['flash_agent_centres'] = ['type' => 'err', 'text' => 'Identifiant de centre invalide.'];
        header('Location: centres.php', true, 303);
        exit;
    }

    $nouvelles = [
        'center_isprm' => isset($_POST['pmr']) ? 1 : 0,
        'center_isanimal' => isset($_POST['ani']) ? 1 : 0,
        'center_isplumbing' => isset($_POST['san']) ? 1 : 0,
        'center_iscatering' => isset($_POST['res']) ? 1 : 0,
    ];

    try {
        $pdo->beginTransaction();
        $qOld = $pdo->prepare(
            'SELECT center_name, center_isprm, center_isanimal, center_isplumbing, center_iscatering
             FROM centers
             WHERE center_id = :id
             FOR UPDATE'
        );
        $qOld->execute(['id' => $centerId]);
        $old = $qOld->fetch();
        if (!$old) {
            $pdo->rollBack();
            $_SESSION['flash_agent_centres'] = ['type' => 'err', 'text' => 'Centre introuvable.'];
            header('Location: centres.php', true, 303);
            exit;
        }

        $changements = [];
        foreach ($nouvelles as $col => $val) {
            if ((int)$old[$col] !== $val) {
                $changements[$col] = [(string)$old[$col], (string)$val];
            }
        }

        if ($changements === []) {
            $pdo->rollBack();
            $_SESSION['flash_agent_centres'] = ['type' => 'ok', 'text' => 'Aucune caractéristique modifiée.'];
            header('Location: centres.php', true, 303);
            exit;
        }

        $pdo->prepare(
            'UPDATE centers
             SET center_isprm = :pmr,
                 center_isanimal = :ani,
                 center_isplumbing = :san,
                 center_iscatering = :res,
                 center_upd_date = CURRENT_TIMESTAMP
             WHERE center_id = :id'
        )->execute([
            'pmr' => $nouvelles['center_isprm'],
            'ani' => $nouvelles['center_isanimal'],
            'san' => $nouvelles['center_isplumbing'],
            'res' => $nouvelles['center_iscatering'],
            'id' => $centerId,
        ]);

        $insHist = $pdo->prepare(
            "INSERT INTO center_history (ch_center_id, ch_agent_id, ch_action_completed, ch_property_upd, ch_old_value, ch_new_value)
             VALUES (:cid, :aid, 'Modification', :prop, :oldv, :newv)"
        );
        foreach ($changements as $col => [$oldVal, $newVal]) {
            $insHist->execute([
                'cid' => $centerId,
                'aid' => $agentId,
                'prop' => $col,
                'oldv' => $oldVal,
                'newv' => $newVal,
            ]);
        }

        $pdo->commit();
        $_SESSION['flash_agent_centres'] = ['type' => 'ok', 'text' => 'Caractéristiques de « ' . $old['center_name'] . ' » enregistrées.'];
        header('Location: centres.php', true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('agent/centre-caracteristiques.php : ' . $e->getMessage());
        $_SESSION['flash_centre_carac'] = ['type' => 'err', 'text' => 'Impossible d’enregistrer les caractéristiques.'];
        header('Location: centre-caracteristiques.php?id=' . $centerId, true, 303);
        exit;
    }
}

$centerId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($centerId === false) {
    $_SESSION['flash_agent_centres'] = ['type' => 'err', 'text' => 'Sélectionnez un centre pour modifier ses caractéristiques.'];
    header('Location: centres.php', true, 303);
    exit;
}

$q = $pdo->prepare(
    'SELECT c.center_id, c.center_name, t.town_name,
            c.center_isprm, c.center_isanimal, c.center_isplumbing, c.center_iscatering
     FROM centers c
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     WHERE c.center_id = :id
     LIMIT 1'
);
$q->execute(['id' => $centerId]);
$centre = $q->fetch();
if (!$centre) {
    $_SESSION['flash_agent_centres'] = ['type' => 'err', 'text' => 'Centre introuvable.'];
    header('Location: centres.php', true, 303);
    exit;
}

$flash = $_SESSION['flash_centre_carac'] ?? null;
unset($_SESSION['flash_centre_carac']);
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Caractéristiques : <?= h($centre['center_name']) ?> – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/centre_caracteristiques.css" rel="stylesheet">
</head>
<body>
    <a class="lien-accessibilite" href="#contenu">Aller au contenu</a>
    <nav class="navigation">
        <a class="logo" href="index.php">
            <i class="bi bi-fire"></i> REFUGE
            <span class="badge-agent">Agent</span>
        </a>

        <details class="menu">
            <summary>Menu</summary>
            <div class="liens">
                <a href="index.php">Tableau de bord</a>
                <a class="actif" href="centres.php">Centres</a>
                <a href="incendies.php">Incendies</a>
                <a href="alertes.php">Alertes</a>
                <a href="../index.html">Site public</a>
                <form method="post" action="../deconnexion.php" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
                </form>
            </div>
        </details>

        <div class="navigation-liens">
            <a href="index.php">Tableau de bord</a>
            <a class="actif" href="centres.php">Centres</a>
            <a href="incendies.php">Incendies</a>
            <a href="alertes.php">Alertes</a>
            <a href="../index.html">Site public</a>
            <form method="post" action="../deconnexion.php" style="display:inline;margin:0;">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
            </form>
        </div>
    </nav>

    <main id="contenu" class="contenu">
        <div class="fil-ariane">
            <a href="index.php">Tableau de bord</a>
            <span>/</span>
            <a href="centres.php">Centres</a>
            <span>/</span>
            <span><?= h($centre['center_name']) ?></span>
        </div>

        <h1>Caractéristiques : <?= h($centre['center_name']) ?> (<?= h($centre['town_name']) ?>)</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="formulaire formulaire-caracteristiques" action="centre-caracteristiques.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="center_id" value="<?= (int)$centre['center_id'] ?>">

            <fieldset class="groupe-champs">
                <legend>Services proposés</legend>
                <div class="champ-case">
                    <input type="checkbox" id="pmr" name="pmr" <?= ((int)$centre['center_isprm'] === 1) ? 'checked' : '' ?>>
                    <label for="pmr">Accessible PMR</label>
                </div>
                <div class="champ-case">
                    <input type="checkbox" id="ani" name="ani" <?= ((int)$centre['center_isanimal'] === 1) ? 'checked' : '' ?>>
                    <label for="ani">Accueil des animaux</label>
                </div>
                <div class="champ-case">
                    <input type="checkbox" id="san" name="san" <?= ((int)$centre['center_isplumbing'] === 1) ? 'checked' : '' ?>>
                    <label for="san">Sanitaires</label>
                </div>
                <div class="champ-case">
                    <input type="checkbox" id="res" name="res" <?= ((int)$centre['center_iscatering'] === 1) ? 'checked' : '' ?>>
                    <label for="res">Restauration</label>
                </div>
            </fieldset>

            <div class="champ">
                <label for="rem">Remarques <small>(non pris en charge par la table centers actuelle)</small></label>
                <textarea id="rem" name="rem" rows="3" maxlength="300" disabled placeholder="Non enregistré dans le schéma centers actuel"></textarea>
            </div>

            <div class="boutons-formulaire">
                <button type="submit" class="bouton-enregistrer">Enregistrer</button>
                <a href="centres.php" class="bouton-annuler">Annuler</a>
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

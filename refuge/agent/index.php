<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Agent', 'Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$nbCentresOuverts = (int)$pdo->query("SELECT COUNT(*) FROM v_centers WHERE center_display_state = 'Ouvert'")->fetchColumn();
$placesDispo = (int)$pdo->query("SELECT COALESCE(SUM(center_available_place), 0) FROM v_centers WHERE center_state = 'Ouvert'")->fetchColumn();
$nbIncidentsEnCours = (int)$pdo->query("SELECT COUNT(*) FROM incidents WHERE idt_state = 'En cours'")->fetchColumn();
$nbAlertesActives = (int)$pdo->query(
    'SELECT COUNT(*) FROM alerts
     WHERE alert_publication_date <= CURRENT_TIMESTAMP
       AND alert_expiration_date > CURRENT_TIMESTAMP'
)->fetchColumn();

$seuilHeures = 12;
try {
    $valSeuil = $pdo->query("SELECT param_value FROM settings WHERE param_name = 'delai_obsolescence_heures' LIMIT 1")->fetchColumn();
    if ($valSeuil !== false && is_numeric($valSeuil) && (int)$valSeuil > 0) {
        $seuilHeures = (int)$valSeuil;
    }
} catch (Throwable $e) {
    // Valeur par défaut : 12 h
}

$nowDb = new DateTimeImmutable((string)$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn());
$centresMaj = $pdo->query(
    'SELECT c.center_name, t.town_name, c.center_upd_date
     FROM v_centers c
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     ORDER BY c.center_upd_date ASC
     LIMIT 5'
)->fetchAll();

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tableau de bord – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/index.css" rel="stylesheet">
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
                <a class="actif" href="index.php">Tableau de bord</a>
                <a href="centres.php">Centres</a>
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
            <a class="actif" href="index.php">Tableau de bord</a>
            <a href="centres.php">Centres</a>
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
        <h1>Tableau de bord</h1>

        <section class="stats" aria-label="Chiffres clés">
            <div class="stat">
                <span class="stat-valeur"><?= $nbCentresOuverts ?></span>
                <span class="stat-libelle">Centres ouverts</span>
            </div>
            <div class="stat">
                <span class="stat-valeur"><?= $placesDispo ?></span>
                <span class="stat-libelle">Places disponibles</span>
            </div>
            <div class="stat">
                <span class="stat-valeur"><?= $nbIncidentsEnCours ?></span>
                <span class="stat-libelle">Incidents en cours</span>
            </div>
            <div class="stat">
                <span class="stat-valeur"><?= $nbAlertesActives ?></span>
                <span class="stat-libelle">Alertes actives</span>
            </div>
        </section>

        <div class="tableau-bord">
            <section class="bloc">
                <h2>Centres à mettre à jour</h2>
                <div class="tableau-container">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th>Centre</th>
                                <th>Dernière MAJ</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($centresMaj as $c):
                            $maj = new DateTimeImmutable((string)$c['center_upd_date']);
                            $heures = max(0, (int)floor(($nowDb->getTimestamp() - $maj->getTimestamp()) / 3600));
                            if ($heures < 1) {
                                $texteMaj = 'mis à jour il y a moins d’une heure';
                            } elseif ($heures < 24) {
                                $texteMaj = 'mis à jour il y a ' . $heures . ' heure' . ($heures > 1 ? 's' : '');
                            } else {
                                $jours = (int)floor($heures / 24);
                                $texteMaj = 'mis à jour il y a ' . $jours . ' jour' . ($jours > 1 ? 's' : '');
                            }
                            $estAncienne = ($heures >= $seuilHeures);
                        ?>
                            <tr>
                                <td><?= h($c['center_name']) ?> (<?= h($c['town_name']) ?>)</td>
                                <td>
                                    <span class="mise-a-jour <?= $estAncienne ? 'ancienne' : '' ?>">
                                        <i class="bi bi-clock"></i> <?= h($texteMaj) ?>
                                        <?php if ($estAncienne): ?>
                                            <span class="information-ancienne">Information ancienne</span>
                                        <?php endif; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="bloc">
                <h2>Actions rapides</h2>
                <div class="actions-rapides">
                    <a href="centres.php" class="action-rapide action-centre">
                        <i class="bi bi-building"></i> Modifier l'état d'un centre
                    </a>
                    <a href="incendie-form.php" class="action-rapide action-incendie">
                        <i class="bi bi-fire"></i> Déclarer un incendie
                    </a>
                    <a href="alerte-form.php" class="action-rapide action-alerte">
                        <i class="bi bi-megaphone"></i> Publier une alerte
                    </a>
                </div>
            </section>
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
</body>
</html>

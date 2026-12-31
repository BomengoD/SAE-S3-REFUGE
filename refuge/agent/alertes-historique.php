<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Agent', 'Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function court_texte(string $texte, int $max = 65): string
{
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($texte, 'UTF-8') > $max ? mb_substr($texte, 0, $max, 'UTF-8') . '…' : $texte;
    }
    return strlen($texte) > $max ? substr($texte, 0, $max) . '…' : $texte;
}

$csrf = csrf_token();
$nowDb = new DateTimeImmutable((string)$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn());

$alertes = $pdo->query(
    'SELECT a.alert_id, a.alert_publication_date, a.alert_expiration_date,
            a.alert_text, a.alert_level, a.alert_provenance,
            at.at_name, u.user_pseudo, u.user_email,
            t.town_name, i.idt_reference
     FROM alerts a
     JOIN alert_types at ON at.at_id = a.at_id
     JOIN app_users u ON u.user_id = a.agent_id
     LEFT JOIN towns t ON t.town_insee_code = a.town_insee_code
     LEFT JOIN incidents i ON i.idt_id = a.idt_id
     ORDER BY a.alert_publication_date DESC, a.alert_id DESC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Historique des alertes – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/alertes_historique.css" rel="stylesheet">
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
                <a href="centres.php">Centres</a>
                <a href="incendies.php">Incendies</a>
                <a class="actif" href="alertes.php">Alertes</a>
                <a href="../index.html">Site public</a>
                <form method="post" action="../deconnexion.php" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
                </form>
            </div>
        </details>

        <div class="navigation-liens">
            <a href="index.php">Tableau de bord</a>
            <a href="centres.php">Centres</a>
            <a href="incendies.php">Incendies</a>
            <a class="actif" href="alertes.php">Alertes</a>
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
            <a href="alertes.php">Alertes</a>
            <span>/</span>
            <span>Historique des alertes</span>
        </div>

        <h1>Historique des alertes</h1>
        <p><small>Liste complète de la table <code>alerts</code> (actives, planifiées et expirées).</small></p>

        <div class="tableau-container">
            <table class="tableau tableau-historique">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Message</th>
                        <th>Agent</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($alertes === []): ?>
                    <tr><td colspan="5">Aucune alerte enregistrée.</td></tr>
                <?php else: ?>
                    <?php foreach ($alertes as $a):
                        $pub = new DateTimeImmutable((string)$a['alert_publication_date']);
                        $exp = new DateTimeImmutable((string)$a['alert_expiration_date']);
                        $classeType = match ($a['at_name']) {
                            'Consigne officielle' => 'type-consigne',
                            'Recommandation' => 'type-recommandation',
                            'Alerte' => 'type-alerte',
                            default => 'type-information',
                        };
                        if ($pub > $nowDb) {
                            [$clsStatut, $icone, $libelle] = ['action-modification', 'bi-clock', 'Planifiée'];
                        } elseif ($exp <= $nowDb) {
                            [$clsStatut, $icone, $libelle] = ['action-modification', 'bi-archive', 'Expirée'];
                        } else {
                            [$clsStatut, $icone, $libelle] = ['action-publication', 'bi-send', 'Active'];
                        }
                        $agentNom = trim((string)($a['user_pseudo'] ?? '')) !== '' ? $a['user_pseudo'] : $a['user_email'];
                    ?>
                        <tr>
                            <td><?= h($pub->format('d/m/Y H:i')) ?></td>
                            <td><span class="type-message <?= h($classeType) ?>"><?= h($a['at_name']) ?></span></td>
                            <td><?= h(court_texte((string)$a['alert_text'])) ?></td>
                            <td><?= h($agentNom) ?></td>
                            <td><span class="action-historique <?= h($clsStatut) ?>"><i class="bi <?= h($icone) ?>"></i> <?= h($libelle) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="barre-actions retour">
            <a href="alertes.php" class="bouton-contour">
                <i class="bi bi-arrow-left"></i> Retour à la gestion des alertes
            </a>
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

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

function flash_alertes(string $type, string $texte): never
{
    $_SESSION['flash_agent_alertes'] = ['type' => $type, 'text' => $texte];
    header('Location: alertes.php', true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('alertes.php');
    $action = (string)($_POST['action'] ?? '');
    $alertId = filter_var($_POST['alert_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($action !== 'delete_alert' || $alertId === false) {
        flash_alertes('err', 'Demande de suppression invalide.');
    }

    try {
        $pdo->beginTransaction();
        $q = $pdo->prepare('SELECT zone_id FROM alerts WHERE alert_id = :id FOR UPDATE');
        $q->execute(['id' => $alertId]);
        $row = $q->fetch();
        if (!$row) {
            $pdo->rollBack();
            flash_alertes('err', 'Alerte introuvable.');
        }

        $pdo->prepare('DELETE FROM alerts WHERE alert_id = :id')->execute(['id' => $alertId]);

        if ($row['zone_id'] !== null) {
            $zid = (int)$row['zone_id'];
            $pdo->prepare(
                'DELETE FROM geographic_zones
                 WHERE zone_id = :z
                   AND NOT EXISTS (SELECT 1 FROM user_interest_zones u WHERE u.zone_id = :z1)
                   AND NOT EXISTS (SELECT 1 FROM incident_zones iz WHERE iz.zone_id = :z2)
                   AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.zone_id = :z3)'
            )->execute(['z' => $zid, 'z1' => $zid, 'z2' => $zid, 'z3' => $zid]);
        }

        $pdo->commit();
        flash_alertes('ok', 'Alerte supprimée.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('agent/alertes.php : ' . $e->getMessage());
        flash_alertes('err', 'Impossible de supprimer cette alerte.');
    }
}

$flash = $_SESSION['flash_agent_alertes'] ?? null;
unset($_SESSION['flash_agent_alertes']);
$csrf = csrf_token();

$nowDb = new DateTimeImmutable((string)$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn());

$alertes = $pdo->query(
    'SELECT a.alert_id, at.at_name, a.alert_level, a.alert_provenance, a.alert_text,
            a.alert_publication_date, a.alert_expiration_date,
            t.town_name, a.zone_id, i.idt_reference
     FROM alerts a
     JOIN alert_types at ON at.at_id = a.at_id
     LEFT JOIN towns t ON t.town_insee_code = a.town_insee_code
     LEFT JOIN incidents i ON i.idt_id = a.idt_id
     WHERE a.alert_expiration_date > CURRENT_TIMESTAMP
     ORDER BY a.alert_publication_date DESC, a.alert_id DESC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestion des alertes – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/alertes.css" rel="stylesheet">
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
            <span>Gestion des alertes</span>
        </div>

        <h1>Gestion des alertes</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <div class="barre-actions">
            <a href="alerte-form.php" class="bouton-alerte">
                <i class="bi bi-megaphone"></i> Publier une alerte
            </a>
            <a href="alertes-historique.php" class="bouton-contour">
                <i class="bi bi-clock-history"></i> Historique
            </a>
        </div>

        <div class="tableau-container">
            <table class="tableau tableau-alertes">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Message</th>
                        <th>Rattachée à</th>
                        <th>Publiée</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($alertes === []): ?>
                    <tr><td colspan="5">Aucune alerte active pour le moment.</td></tr>
                <?php else: ?>
                    <?php foreach ($alertes as $a):
                        $classeType = match ($a['at_name']) {
                            'Consigne officielle' => 'type-consigne',
                            'Recommandation' => 'type-recommandation',
                            'Alerte' => 'type-alerte',
                            default => 'type-information',
                        };
                        $cible = $a['idt_reference']
                            ? $a['idt_reference'] . ($a['town_name'] ? ' (' . $a['town_name'] . ')' : '')
                            : ($a['town_name'] ?: ('Zone #' . $a['zone_id']));
                        $pub = new DateTimeImmutable((string)$a['alert_publication_date']);
                        $diffMin = (int)floor(($nowDb->getTimestamp() - $pub->getTimestamp()) / 60);
                        if ($diffMin < 0) {
                            $textePub = 'planifiée (' . $pub->format('d/m H:i') . ')';
                        } elseif ($diffMin < 60) {
                            $textePub = 'il y a ' . $diffMin . ' min';
                        } elseif ($diffMin < 1440) {
                            $textePub = 'il y a ' . (int)floor($diffMin / 60) . ' h';
                        } else {
                            $textePub = 'le ' . $pub->format('d/m/Y H:i');
                        }
                    ?>
                        <tr>
                            <td><span class="type-message <?= h($classeType) ?>"><?= h($a['at_name']) ?></span></td>
                            <td>
                                <?= h(court_texte((string)$a['alert_text'])) ?>
                                <?php if ($a['alert_provenance'] === 'EXERCICE SAE'): ?>
                                    <br><small>EXERCICE SAE · Niveau <?= h($a['alert_level']) ?></small>
                                <?php else: ?>
                                    <br><small>Niveau <?= h($a['alert_level']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= h($cible) ?></td>
                            <td><?= h($textePub) ?></td>
                            <td>
                                <div class="actions">
                                    <a href="alerte-form.php?id=<?= (int)$a['alert_id'] ?>" class="bouton-contour">
                                        <i class="bi bi-pencil"></i> Modifier
                                    </a>
                                    <form method="post" action="alertes.php" style="display:inline;margin:0;" onsubmit="return confirm('Supprimer définitivement cette alerte ?');">
                                        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_alert">
                                        <input type="hidden" name="alert_id" value="<?= (int)$a['alert_id'] ?>">
                                        <button type="submit" class="bouton-contour">
                                            <i class="bi bi-trash"></i> Supprimer
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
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

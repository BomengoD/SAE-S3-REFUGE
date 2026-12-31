<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Enregistré']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_zones(string $type, string $texte): never
{
    $_SESSION['flash_zones'] = ['type' => $type, 'text' => $texte];
    header('Location: zones.php', true, 303);
    exit;
}

function distance_km(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return 2 * $r * asin(sqrt(min(1.0, max(0.0, $a))));
}

function commune_la_plus_proche(float $lat, float $lng, array $communes): ?array
{
    $meilleure = null;
    $minDist = INF;
    foreach ($communes as $co) {
        $d = distance_km($lat, $lng, (float)$co['town_latitude'], (float)$co['town_longitude']);
        if ($d < $minDist) {
            $minDist = $d;
            $meilleure = $co;
        }
    }
    return $meilleure;
}

$userId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('zones.php');
    $operation = (string)($_POST['operation'] ?? '');
    $zoneId = filter_var($_POST['zone_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($operation !== 'zone_delete' || $zoneId === false) {
        flash_zones('err', 'Demande de suppression invalide.');
    }

    try {
        $pdo->beginTransaction();
        $del = $pdo->prepare('DELETE FROM user_interest_zones WHERE user_id = :u AND zone_id = :z');
        $del->execute(['u' => $userId, 'z' => $zoneId]);
        if ($del->rowCount() === 0) {
            $pdo->rollBack();
            flash_zones('err', 'Zone introuvable ou non autorisée.');
        }

        $pdo->prepare(
            'DELETE FROM geographic_zones
             WHERE zone_id = :z
               AND NOT EXISTS (SELECT 1 FROM user_interest_zones u WHERE u.zone_id = :z1)
               AND NOT EXISTS (SELECT 1 FROM incident_zones iz WHERE iz.zone_id = :z2)
               AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.zone_id = :z3)'
        )->execute(['z' => $zoneId, 'z1' => $zoneId, 'z2' => $zoneId, 'z3' => $zoneId]);

        $pdo->commit();
        flash_zones('ok', 'Zone d’intérêt supprimée.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('compte/zones.php : ' . $e->getMessage());
        flash_zones('err', 'Impossible de supprimer cette zone pour le moment.');
    }
}

$flash = $_SESSION['flash_zones'] ?? null;
unset($_SESSION['flash_zones']);
$csrf = csrf_token();

$communes = $pdo->query('SELECT town_insee_code, town_name, town_latitude, town_longitude FROM towns')->fetchAll();

$qZones = $pdo->prepare(
    'SELECT gz.zone_id, gz.zone_latitude, gz.zone_longitude, gz.zone_radius
     FROM user_interest_zones uiz
     JOIN geographic_zones gz ON gz.zone_id = uiz.zone_id
     WHERE uiz.user_id = :u
     ORDER BY gz.zone_id ASC'
);
$qZones->execute(['u' => $userId]);
$zones = $qZones->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mes zones d'intérêt – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/compte/zones.css" rel="stylesheet">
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
            <span>Mes zones d'intérêt</span>
        </div>

        <h1>Mes zones d'intérêt</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <div class="barre-actions">
            <a href="zone-form.php" class="bouton-principal">
                <i class="bi bi-plus-circle"></i> Ajouter une zone
            </a>
        </div>

        <?php if ($zones === []): ?>
            <p>Aucune zone d’intérêt enregistrée pour le moment.</p>
        <?php else: ?>
            <div class="tableau-container">
                <table class="tableau tableau-zones">
                    <thead>
                        <tr>
                            <th>Nom</th>
                            <th>Commune</th>
                            <th>Rayon</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($zones as $z):
                        $proche = commune_la_plus_proche((float)$z['zone_latitude'], (float)$z['zone_longitude'], $communes);
                        $rayonKm = rtrim(rtrim(number_format(((int)$z['zone_radius']) / 1000, 1, ',', ''), '0'), ',');
                    ?>
                        <tr>
                            <td>Zone #<?= (int)$z['zone_id'] ?></td>
                            <td><?= h($proche['town_name'] ?? 'Secteur personnalisé') ?></td>
                            <td><?= h($rayonKm) ?> km</td>
                            <td>
                                <div class="actions">
                                    <a href="zone-form.php?id=<?= (int)$z['zone_id'] ?>" class="bouton-contour">
                                        <i class="bi bi-pencil"></i> Modifier
                                    </a>
                                    <button
                                        type="button"
                                        class="bouton-contour-danger"
                                        data-id="<?= (int)$z['zone_id'] ?>"
                                        onclick="ouvrirModalZone(this.dataset.id)">
                                        <i class="bi bi-trash"></i> Supprimer
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="modal" id="modal-zone" role="dialog" aria-modal="true" aria-labelledby="modal-zone-titre">
            <div class="modal-contenu">
                <h2 id="modal-zone-titre">Supprimer la zone ?</h2>
                <p>Vous ne recevrez plus d'alertes pour cette zone.</p>
                <form method="post" action="zones.php">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="operation" value="zone_delete">
                    <input type="hidden" name="zone_id" id="modal-zone-id" value="">
                    <div class="modal-actions">
                        <button type="button" class="bouton-annuler" onclick="fermerModal('modal-zone')">Annuler</button>
                        <button type="submit" class="bouton-confirmer" style="border:0;cursor:pointer;font:inherit;">Supprimer</button>
                    </div>
                </form>
            </div>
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

    <script src="../js/modal.js"></script>
    <script>
        function ouvrirModalZone(id) {
            document.getElementById('modal-zone-id').value = id;
            ouvrirModal('modal-zone');
        }
    </script>
</body>
</html>

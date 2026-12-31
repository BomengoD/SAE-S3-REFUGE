<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Enregistré']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_zone_form(string $type, string $texte, string $cible = 'zone-form.php'): never
{
    $_SESSION['flash_zone_form'] = ['type' => $type, 'text' => $texte];
    header('Location: ' . $cible, true, 303);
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
    require_csrf('zone-form.php');

    $rawId = trim((string)($_POST['zone_id'] ?? ''));
    $zoneId = ($rawId === '') ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $retour = ($zoneId !== null && $zoneId !== false) ? 'zone-form.php?id=' . $zoneId : 'zone-form.php';

    $townCode = trim((string)($_POST['town_insee_code'] ?? ''));
    $rayonKm = filter_var($_POST['rayon'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);

    if ($zoneId === false || $townCode === '' || $rayonKm === false) {
        flash_zone_form('err', 'Choisissez une commune et un rayon entier compris entre 1 et 50 km.', $retour);
    }

    $qTown = $pdo->prepare('SELECT town_latitude, town_longitude FROM towns WHERE town_insee_code = :c LIMIT 1');
    $qTown->execute(['c' => $townCode]);
    $town = $qTown->fetch();
    if (!$town) {
        flash_zone_form('err', 'Commune introuvable.', $retour);
    }

    $lat = (float)$town['town_latitude'];
    $lng = (float)$town['town_longitude'];
    $radiusMeters = $rayonKm * 1000;

    try {
        $pdo->beginTransaction();

        if ($zoneId === null) {
            $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radiusMeters]);
            $newZoneId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO user_interest_zones (user_id, zone_id) VALUES (:u, :z)')
                ->execute(['u' => $userId, 'z' => $newZoneId]);

            $pdo->commit();
            $_SESSION['flash_zones'] = ['type' => 'ok', 'text' => 'Zone d’intérêt ajoutée.'];
            header('Location: zones.php', true, 303);
            exit;
        }

        $qOwn = $pdo->prepare('SELECT 1 FROM user_interest_zones WHERE user_id = :u AND zone_id = :z LIMIT 1');
        $qOwn->execute(['u' => $userId, 'z' => $zoneId]);
        if ($qOwn->fetchColumn() === false) {
            $pdo->rollBack();
            $_SESSION['flash_zones'] = ['type' => 'err', 'text' => 'Zone introuvable ou non autorisée.'];
            header('Location: zones.php', true, 303);
            exit;
        }

        $qShared = $pdo->prepare(
            'SELECT (
                EXISTS (SELECT 1 FROM user_interest_zones WHERE zone_id = :z1 AND user_id <> :u)
                OR EXISTS (SELECT 1 FROM incident_zones WHERE zone_id = :z2)
                OR EXISTS (SELECT 1 FROM alerts WHERE zone_id = :z3)
            )'
        );
        $qShared->execute(['z1' => $zoneId, 'u' => $userId, 'z2' => $zoneId, 'z3' => $zoneId]);
        $estPartagee = ((int)$qShared->fetchColumn() === 1);

        if (!$estPartagee) {
            $pdo->prepare(
                'UPDATE geographic_zones
                 SET zone_latitude = :lat, zone_longitude = :lng, zone_radius = :rad
                 WHERE zone_id = :z'
            )->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radiusMeters, 'z' => $zoneId]);
        } else {
            $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radiusMeters]);
            $newZoneId = (int)$pdo->lastInsertId();

            $pdo->prepare('UPDATE user_interest_zones SET zone_id = :nz WHERE user_id = :u AND zone_id = :oz')
                ->execute(['nz' => $newZoneId, 'u' => $userId, 'oz' => $zoneId]);
        }

        $pdo->commit();
        $_SESSION['flash_zones'] = ['type' => 'ok', 'text' => 'Zone d’intérêt mise à jour.'];
        header('Location: zones.php', true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('compte/zone-form.php : ' . $e->getMessage());
        flash_zone_form('err', 'Impossible d’enregistrer la zone (vérifiez le schéma de user_interest_zones).', $retour);
    }
}

$communes = $pdo->query('SELECT town_insee_code, town_name, town_latitude, town_longitude FROM towns ORDER BY town_name')->fetchAll();

$zoneEdit = null;
$communeChoisie = '';
$rayonValeur = 5;

if (isset($_GET['id']) && $_GET['id'] !== '') {
    $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editId === false) {
        $_SESSION['flash_zones'] = ['type' => 'err', 'text' => 'Identifiant de zone invalide.'];
        header('Location: zones.php', true, 303);
        exit;
    }
    $qZone = $pdo->prepare(
        'SELECT gz.zone_id, gz.zone_latitude, gz.zone_longitude, gz.zone_radius
         FROM user_interest_zones uiz
         JOIN geographic_zones gz ON gz.zone_id = uiz.zone_id
         WHERE uiz.user_id = :u AND uiz.zone_id = :z
         LIMIT 1'
    );
    $qZone->execute(['u' => $userId, 'z' => $editId]);
    $zoneEdit = $qZone->fetch();
    if (!$zoneEdit) {
        $_SESSION['flash_zones'] = ['type' => 'err', 'text' => 'Zone introuvable ou non autorisée.'];
        header('Location: zones.php', true, 303);
        exit;
    }
    $proche = commune_la_plus_proche((float)$zoneEdit['zone_latitude'], (float)$zoneEdit['zone_longitude'], $communes);
    $communeChoisie = $proche['town_insee_code'] ?? '';
    $rayonValeur = max(1, min(50, (int)round(((int)$zoneEdit['zone_radius']) / 1000)));
}

$flash = $_SESSION['flash_zone_form'] ?? null;
unset($_SESSION['flash_zone_form']);
$csrf = csrf_token();
$titrePage = $zoneEdit ? 'Modifier la zone #' . (int)$zoneEdit['zone_id'] : 'Ajouter une zone';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titrePage) ?> – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/compte/zone_formulaire.css" rel="stylesheet">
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
            <a href="zones.php">Mes zones</a>
            <span>/</span>
            <span><?= h($titrePage) ?></span>
        </div>

        <h1><?= h($titrePage) ?></h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="formulaire formulaire-zone" action="zone-form.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <?php if ($zoneEdit): ?>
                <input type="hidden" name="zone_id" value="<?= (int)$zoneEdit['zone_id'] ?>">
            <?php endif; ?>

            <div class="champ">
                <label for="nom">Nom de la zone <small>(non enregistré sans colonne dédiée en base)</small></label>
                <input type="text" id="nom" name="nom" maxlength="50" disabled placeholder="<?= $zoneEdit ? 'Zone #' . (int)$zoneEdit['zone_id'] : 'Nom attribué automatiquement' ?>">
            </div>
            <div class="champ">
                <label for="town_insee_code">Commune</label>
                <select id="town_insee_code" name="town_insee_code" required style="width:100%;padding:.5rem;border:1px solid #b6bec7;border-radius:4px;font:inherit;">
                    <option value="">-- Choisir une commune --</option>
                    <?php foreach ($communes as $co): ?>
                        <option value="<?= h($co['town_insee_code']) ?>" <?= $communeChoisie === $co['town_insee_code'] ? 'selected' : '' ?>>
                            <?= h($co['town_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="champ">
                <label for="rayon">Rayon (km)</label>
                <input type="number" id="rayon" name="rayon" min="1" max="50" value="<?= (int)$rayonValeur ?>" required>
            </div>

            <div class="boutons-formulaire">
                <button type="submit" class="bouton-enregistrer">Enregistrer</button>
                <a href="zones.php" class="bouton-annuler">Annuler</a>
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

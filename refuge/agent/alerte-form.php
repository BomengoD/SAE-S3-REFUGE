<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Agent', 'Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function longueur_texte(string $texte): int
{
    return function_exists('mb_strlen') ? mb_strlen($texte, 'UTF-8') : strlen($texte);
}

function flash_alerte_form(string $type, string $texte, string $cible = 'alerte-form.php'): never
{
    $_SESSION['flash_alerte_form'] = ['type' => $type, 'text' => $texte];
    header('Location: ' . $cible, true, 303);
    exit;
}

$agentId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('alerte-form.php');

    $rawId = trim((string)($_POST['alert_id'] ?? ''));
    $alertId = ($rawId === '') ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $retour = ($alertId !== null && $alertId !== false) ? 'alerte-form.php?id=' . $alertId : 'alerte-form.php';

    $atId = filter_var($_POST['at_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $level = (string)($_POST['alert_level'] ?? '');
    $msg = trim((string)($_POST['msg'] ?? ''));
    $cible = (string)($_POST['cible'] ?? 'commune');
    $dureeHeures = filter_var($_POST['duree_heures'] ?? 24, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]);
    $provenance = isset($_POST['exo']) ? 'EXERCICE SAE' : 'OFFICIEL';

    if ($alertId === false || $atId === false || $dureeHeures === false
        || !in_array($level, ['Faible', 'Moyen', 'Élevé', 'Critique'], true)
        || !in_array($cible, ['commune', 'zone', 'incendie'], true)
        || $msg === '' || longueur_texte($msg) > 500) {
        flash_alerte_form('err', 'Vérifiez le type, le niveau, le message (500 car. max) et la durée (1 à 720 h).', $retour);
    }

    $qType = $pdo->prepare('SELECT 1 FROM alert_types WHERE at_id = :id LIMIT 1');
    $qType->execute(['id' => $atId]);
    if ($qType->fetchColumn() === false) {
        flash_alerte_form('err', 'Type d’alerte invalide.', $retour);
    }

    $nowStr = (string)$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn();
    $pubDate = new DateTimeImmutable($nowStr);
    $expDate = $pubDate->modify('+' . $dureeHeures . ' hours');

    try {
        $pdo->beginTransaction();

        $oldZoneId = null;
        if ($alertId !== null) {
            $qOld = $pdo->prepare('SELECT zone_id FROM alerts WHERE alert_id = :id FOR UPDATE');
            $qOld->execute(['id' => $alertId]);
            $oldRow = $qOld->fetch();
            if (!$oldRow) {
                $pdo->rollBack();
                $_SESSION['flash_agent_alertes'] = ['type' => 'err', 'text' => 'Alerte introuvable.'];
                header('Location: alertes.php', true, 303);
                exit;
            }
            $oldZoneId = ($oldRow['zone_id'] !== null) ? (int)$oldRow['zone_id'] : null;
        }

        $townCode = null;
        $zoneId = null;
        $idtId = null;

        if ($cible === 'commune') {
            $townCode = trim((string)($_POST['town_insee_code'] ?? ''));
            $qTown = $pdo->prepare('SELECT 1 FROM towns WHERE town_insee_code = :c LIMIT 1');
            $qTown->execute(['c' => $townCode]);
            if ($qTown->fetchColumn() === false) {
                $pdo->rollBack();
                flash_alerte_form('err', 'Sélectionnez une commune valide.', $retour);
            }
        } elseif ($cible === 'incendie') {
            $idtId = filter_var($_POST['idt_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($idtId === false) {
                $pdo->rollBack();
                flash_alerte_form('err', 'Sélectionnez un incident valide.', $retour);
            }
            $qInc = $pdo->prepare('SELECT town_insee_code FROM incidents WHERE idt_id = :id LIMIT 1');
            $qInc->execute(['id' => $idtId]);
            $incTown = $qInc->fetchColumn();
            if ($incTown === false) {
                $pdo->rollBack();
                flash_alerte_form('err', 'Incident introuvable.', $retour);
            }
            // Associe la commune de l'incident pour respecter le XOR (town_insee_code vs zone_id)
            $townCode = (string)$incTown;
        } else {
            $latRaw = trim((string)($_POST['zone_lat'] ?? ''));
            $lngRaw = trim((string)($_POST['zone_lng'] ?? ''));
            $radius = filter_var($_POST['zone_radius'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 50000]]);
            if (!is_numeric($latRaw) || !is_numeric($lngRaw) || $radius === false) {
                $pdo->rollBack();
                flash_alerte_form('err', 'Indiquez latitude, longitude et rayon (100 à 50 000 m).', $retour);
            }
            $lat = (float)$latRaw;
            $lng = (float)$lngRaw;
            if (!is_finite($lat) || !is_finite($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                $pdo->rollBack();
                flash_alerte_form('err', 'Coordonnées de zone hors limites.', $retour);
            }

            if ($oldZoneId !== null) {
                $qShared = $pdo->prepare(
                    'SELECT (
                        EXISTS (SELECT 1 FROM alerts WHERE zone_id = :z1 AND alert_id <> :aid)
                        OR EXISTS (SELECT 1 FROM user_interest_zones WHERE zone_id = :z2)
                        OR EXISTS (SELECT 1 FROM incident_zones WHERE zone_id = :z3)
                    )'
                );
                $qShared->execute(['z1' => $oldZoneId, 'aid' => $alertId, 'z2' => $oldZoneId, 'z3' => $oldZoneId]);
                if ((int)$qShared->fetchColumn() === 0) {
                    $pdo->prepare('UPDATE geographic_zones SET zone_latitude = :lat, zone_longitude = :lng, zone_radius = :rad WHERE zone_id = :z')
                        ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radius, 'z' => $oldZoneId]);
                    $zoneId = $oldZoneId;
                }
            }
            if ($zoneId === null) {
                $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                    ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radius]);
                $zoneId = (int)$pdo->lastInsertId();
            }
        }

        if ($alertId === null) {
            $pdo->prepare(
                'INSERT INTO alerts (
                    agent_id, at_id, idt_id, town_insee_code, zone_id,
                    alert_text, alert_level, alert_provenance,
                    alert_publication_date, alert_expiration_date
                 ) VALUES (
                    :aid, :atid, :idt, :town, :zone,
                    :txt, :lvl, :prov,
                    :pub, :exp
                 )'
            )->execute([
                'aid' => $agentId,
                'atid' => $atId,
                'idt' => $idtId,
                'town' => $townCode,
                'zone' => $zoneId,
                'txt' => $msg,
                'lvl' => $level,
                'prov' => $provenance,
                'pub' => $pubDate->format('Y-m-d H:i:s'),
                'exp' => $expDate->format('Y-m-d H:i:s'),
            ]);
            $messageOk = 'Alerte publiée.';
        } else {
            $pdo->prepare(
                'UPDATE alerts
                 SET agent_id = :aid,
                     at_id = :atid,
                     idt_id = :idt,
                     town_insee_code = :town,
                     zone_id = :zone,
                     alert_text = :txt,
                     alert_level = :lvl,
                     alert_provenance = :prov,
                     alert_expiration_date = :exp
                 WHERE alert_id = :id'
            )->execute([
                'aid' => $agentId,
                'atid' => $atId,
                'idt' => $idtId,
                'town' => $townCode,
                'zone' => $zoneId,
                'txt' => $msg,
                'lvl' => $level,
                'prov' => $provenance,
                'exp' => $expDate->format('Y-m-d H:i:s'),
                'id' => $alertId,
            ]);

            if ($oldZoneId !== null && $oldZoneId !== $zoneId) {
                $pdo->prepare(
                    'DELETE FROM geographic_zones
                     WHERE zone_id = :z
                       AND NOT EXISTS (SELECT 1 FROM user_interest_zones u WHERE u.zone_id = :z1)
                       AND NOT EXISTS (SELECT 1 FROM incident_zones iz WHERE iz.zone_id = :z2)
                       AND NOT EXISTS (SELECT 1 FROM alerts a WHERE a.zone_id = :z3)'
                )->execute(['z' => $oldZoneId, 'z1' => $oldZoneId, 'z2' => $oldZoneId, 'z3' => $oldZoneId]);
            }
            $messageOk = 'Alerte mise à jour.';
        }

        $pdo->commit();
        $_SESSION['flash_agent_alertes'] = ['type' => 'ok', 'text' => $messageOk];
        header('Location: alertes.php', true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('agent/alerte-form.php : ' . $e->getMessage());
        flash_alerte_form('err', 'Erreur serveur lors de la publication de l’alerte.', $retour);
    }
}

$typesAlertes = $pdo->query('SELECT at_id, at_name FROM alert_types ORDER BY at_id')->fetchAll();
$communes = $pdo->query('SELECT town_insee_code, town_name FROM towns ORDER BY town_name')->fetchAll();
$incidents = $pdo->query(
    'SELECT i.idt_id, i.idt_reference, t.town_name, i.idt_state
     FROM incidents i
     JOIN towns t ON t.town_insee_code = i.town_insee_code
     ORDER BY i.idt_id DESC'
)->fetchAll();

$alerteEdit = null;
$valeurs = [
    'at_id' => $typesAlertes[0]['at_id'] ?? '',
    'alert_level' => 'Élevé',
    'msg' => '',
    'cible' => 'commune',
    'town_insee_code' => '',
    'idt_id' => '',
    'zone_lat' => '',
    'zone_lng' => '',
    'zone_radius' => '3000',
    'duree_heures' => 24,
    'exo' => true,
];

if (isset($_GET['id']) && $_GET['id'] !== '') {
    $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editId === false) {
        $_SESSION['flash_agent_alertes'] = ['type' => 'err', 'text' => 'Identifiant d’alerte invalide.'];
        header('Location: alertes.php', true, 303);
        exit;
    }
    $q = $pdo->prepare(
        'SELECT a.alert_id, a.at_id, a.idt_id, a.town_insee_code, a.zone_id,
                a.alert_text, a.alert_level, a.alert_provenance, a.alert_expiration_date,
                gz.zone_latitude, gz.zone_longitude, gz.zone_radius
         FROM alerts a
         LEFT JOIN geographic_zones gz ON gz.zone_id = a.zone_id
         WHERE a.alert_id = :id
         LIMIT 1'
    );
    $q->execute(['id' => $editId]);
    $alerteEdit = $q->fetch();
    if (!$alerteEdit) {
        $_SESSION['flash_agent_alertes'] = ['type' => 'err', 'text' => 'Alerte introuvable.'];
        header('Location: alertes.php', true, 303);
        exit;
    }

    $nowDb = new DateTimeImmutable((string)$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn());
    $exp = new DateTimeImmutable((string)$alerteEdit['alert_expiration_date']);
    $restant = (int)round(($exp->getTimestamp() - $nowDb->getTimestamp()) / 3600);
    $dureeInit = ($restant > 0) ? min(720, $restant) : 24;

    $cibleInit = ($alerteEdit['idt_id'] !== null)
        ? 'incendie'
        : (($alerteEdit['zone_id'] !== null) ? 'zone' : 'commune');

    $valeurs = [
        'at_id' => $alerteEdit['at_id'],
        'alert_level' => $alerteEdit['alert_level'],
        'msg' => $alerteEdit['alert_text'],
        'cible' => $cibleInit,
        'town_insee_code' => (string)($alerteEdit['town_insee_code'] ?? ''),
        'idt_id' => (string)($alerteEdit['idt_id'] ?? ''),
        'zone_lat' => (string)($alerteEdit['zone_latitude'] ?? ''),
        'zone_lng' => (string)($alerteEdit['zone_longitude'] ?? ''),
        'zone_radius' => (string)($alerteEdit['zone_radius'] ?? '3000'),
        'duree_heures' => $dureeInit,
        'exo' => ($alerteEdit['alert_provenance'] === 'EXERCICE SAE'),
    ];
}

$flash = $_SESSION['flash_alerte_form'] ?? null;
unset($_SESSION['flash_alerte_form']);
$csrf = csrf_token();
$titrePage = $alerteEdit ? 'Modifier l’alerte #' . (int)$alerteEdit['alert_id'] : 'Publier une alerte';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titrePage) ?> – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/alerte_formulaire.css" rel="stylesheet">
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
            <span><?= h($titrePage) ?></span>
        </div>

        <h1><?= h($titrePage) ?></h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="formulaire-alerte" action="alerte-form.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <?php if ($alerteEdit): ?>
                <input type="hidden" name="alert_id" value="<?= (int)$alerteEdit['alert_id'] ?>">
            <?php endif; ?>

            <div class="champ">
                <label for="at_id">Type de message</label>
                <select id="at_id" name="at_id" required>
                    <?php foreach ($typesAlertes as $ta): ?>
                        <option value="<?= (int)$ta['at_id'] ?>" <?= ((string)$valeurs['at_id'] === (string)$ta['at_id']) ? 'selected' : '' ?>>
                            <?= h($ta['at_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="champ">
                <label for="alert_level">Niveau</label>
                <select id="alert_level" name="alert_level" required>
                    <?php foreach (['Faible', 'Moyen', 'Élevé', 'Critique'] as $n): ?>
                        <option value="<?= h($n) ?>" <?= ($valeurs['alert_level'] === $n) ? 'selected' : '' ?>><?= h($n) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="champ">
                <label for="titre">Titre <small>(non stocké dans la table alerts actuelle)</small></label>
                <input type="text" id="titre" name="titre" maxlength="100" disabled placeholder="Non enregistré dans le schéma alerts actuel">
            </div>

            <div class="champ">
                <label for="msg">Message</label>
                <textarea id="msg" name="msg" rows="4" maxlength="500" required><?= h($valeurs['msg']) ?></textarea>
                <p class="description">Le message doit être clair et compréhensible. 500 caractères maximum.</p>
            </div>

            <div class="champ">
                <label for="cible">Rattachée à</label>
                <select id="cible" name="cible" required>
                    <option value="commune" <?= ($valeurs['cible'] === 'commune') ? 'selected' : '' ?>>Une commune</option>
                    <option value="zone" <?= ($valeurs['cible'] === 'zone') ? 'selected' : '' ?>>Une zone géographique</option>
                    <option value="incendie" <?= ($valeurs['cible'] === 'incendie') ? 'selected' : '' ?>>Un incendie</option>
                </select>
            </div>

            <div class="champ" id="bloc-commune">
                <label for="town_insee_code">Commune ciblée</label>
                <select id="town_insee_code" name="town_insee_code">
                    <option value="">-- Choisir une commune --</option>
                    <?php foreach ($communes as $co): ?>
                        <option value="<?= h($co['town_insee_code']) ?>" <?= ($valeurs['town_insee_code'] === $co['town_insee_code']) ? 'selected' : '' ?>>
                            <?= h($co['town_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="champ" id="bloc-incendie" hidden>
                <label for="idt_id">Incident associé</label>
                <select id="idt_id" name="idt_id">
                    <option value="">-- Choisir un incident --</option>
                    <?php foreach ($incidents as $inc): ?>
                        <option value="<?= (int)$inc['idt_id'] ?>" <?= ((string)$valeurs['idt_id'] === (string)$inc['idt_id']) ? 'selected' : '' ?>>
                            <?= h($inc['idt_reference']) ?> – <?= h($inc['town_name']) ?> (<?= h($inc['idt_state']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="champ" id="bloc-zone" hidden>
                <label>Zone géographique (latitude, longitude, rayon en m)</label>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;">
                    <input type="number" id="zone_lat" name="zone_lat" step="any" min="-90" max="90" placeholder="49.7564" value="<?= h($valeurs['zone_lat']) ?>">
                    <input type="number" id="zone_lng" name="zone_lng" step="any" min="-180" max="180" placeholder="2.3264" value="<?= h($valeurs['zone_lng']) ?>">
                    <input type="number" id="zone_radius" name="zone_radius" min="100" max="50000" placeholder="3000" value="<?= h($valeurs['zone_radius']) ?>">
                </div>
            </div>

            <div class="champ">
                <label for="duree_heures">Durée de validité (heures, à partir de maintenant)</label>
                <input type="number" id="duree_heures" name="duree_heures" min="1" max="720" value="<?= (int)$valeurs['duree_heures'] ?>" required>
            </div>

            <div class="option-exercice">
                <input type="checkbox" id="exo" name="exo" <?= $valeurs['exo'] ? 'checked' : '' ?>>
                <label for="exo">Message d'exercice (afficher « EXERCICE SAE »)</label>
            </div>

            <div class="actions-formulaire">
                <button type="submit" class="bouton-publier">
                    <i class="bi bi-send"></i> <?= $alerteEdit ? 'Enregistrer' : 'Publier' ?>
                </button>
                <a href="alertes.php" class="bouton-annuler">Annuler</a>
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

    <script>
        const selCible = document.getElementById('cible');
        const blocCommune = document.getElementById('bloc-commune');
        const blocIncendie = document.getElementById('bloc-incendie');
        const blocZone = document.getElementById('bloc-zone');
        const champCommune = document.getElementById('town_insee_code');
        const champIncendie = document.getElementById('idt_id');
        const champsZone = [
            document.getElementById('zone_lat'),
            document.getElementById('zone_lng'),
            document.getElementById('zone_radius'),
        ];

        function syncCible() {
            const v = selCible.value;
            blocCommune.hidden = (v !== 'commune');
            blocIncendie.hidden = (v !== 'incendie');
            blocZone.hidden = (v !== 'zone');

            champCommune.disabled = (v !== 'commune');
            champCommune.required = (v === 'commune');

            champIncendie.disabled = (v !== 'incendie');
            champIncendie.required = (v === 'incendie');

            champsZone.forEach(el => {
                el.disabled = (v !== 'zone');
                el.required = (v === 'zone');
            });
        }
        selCible.addEventListener('change', syncCible);
        syncCible();
    </script>
</body>
</html>

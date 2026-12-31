<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_role(['Agent']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function longueur_texte(string $texte): int
{
    return function_exists('mb_strlen') ? mb_strlen($texte, 'UTF-8') : strlen($texte);
}

function flash_redirect(string $type, string $texte): never
{
    $_SESSION['flash_agent'] = ['type' => $type, 'text' => $texte];
    header('Location: agent.php', true, 303);
    exit;
}

$agentId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('agent.php');
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'center_update') {
            $centerId = filter_var($_POST['center_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $state = (string)($_POST['center_state'] ?? '');
            $avail = filter_var($_POST['available_place'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $catering = isset($_POST['iscatering']) ? 1 : 0;
            $prm = isset($_POST['isprm']) ? 1 : 0;
            $animal = isset($_POST['isanimal']) ? 1 : 0;
            $plumbing = isset($_POST['isplumbing']) ? 1 : 0;

            if ($centerId === false || !in_array($state, ['Ouvert', 'Fermé'], true) || $avail === false) {
                flash_redirect('err', 'Valeurs invalides pour la mise à jour du centre.');
            }

            $pdo->beginTransaction();
            $qOld = $pdo->prepare(
                'SELECT center_capacity, center_available_place, center_state,
                        center_iscatering, center_isprm, center_isanimal, center_isplumbing
                 FROM centers
                 WHERE center_id = :id
                 FOR UPDATE'
            );
            $qOld->execute(['id' => $centerId]);
            $old = $qOld->fetch();
            if (!$old) {
                $pdo->rollBack();
                flash_redirect('err', 'Centre introuvable.');
            }
            if ($avail > (int)$old['center_capacity']) {
                $pdo->rollBack();
                flash_redirect('err', 'Les places disponibles ne peuvent pas dépasser la capacité (' . (int)$old['center_capacity'] . ').');
            }

            $nouvelles = [
                'center_state' => $state,
                'center_available_place' => $avail,
                'center_iscatering' => $catering,
                'center_isprm' => $prm,
                'center_isanimal' => $animal,
                'center_isplumbing' => $plumbing,
            ];

            $changements = [];
            foreach ($nouvelles as $col => $val) {
                if ((string)$old[$col] !== (string)$val) {
                    $changements[$col] = [(string)$old[$col], (string)$val];
                }
            }

            if ($changements === []) {
                $pdo->rollBack();
                flash_redirect('ok', 'Aucune modification détectée sur ce centre.');
            }

            $upd = $pdo->prepare(
                'UPDATE centers
                 SET center_state = :st,
                     center_available_place = :av,
                     center_iscatering = :cat,
                     center_isprm = :prm,
                     center_isanimal = :ani,
                     center_isplumbing = :plu,
                     center_upd_date = CURRENT_TIMESTAMP
                 WHERE center_id = :id'
            );
            $upd->execute([
                'st' => $state,
                'av' => $avail,
                'cat' => $catering,
                'prm' => $prm,
                'ani' => $animal,
                'plu' => $plumbing,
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
            flash_redirect('ok', 'Centre mis à jour et historisé (' . count($changements) . ' champ(s) modifié(s)).');
        }

        if ($action === 'incident_create') {
            $typeId = filter_var($_POST['idt_type_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $townCode = trim((string)($_POST['town_insee_code'] ?? ''));
            $ref = strtoupper(trim((string)($_POST['idt_reference'] ?? '')));
            $level = (string)($_POST['idt_danger_level'] ?? '');
            $desc = trim((string)($_POST['idt_description'] ?? ''));
            $radius = filter_var($_POST['zone_radius'] ?? 2000, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 50000]]);
            $latRaw = trim((string)($_POST['zone_lat'] ?? ''));
            $lngRaw = trim((string)($_POST['zone_lng'] ?? ''));

            if ($typeId === false || !in_array($level, ['Faible', 'Moyen', 'Élevé', 'Critique'], true) || $desc === '' || longueur_texte($desc) > 500 || $radius === false) {
                flash_redirect('err', 'Vérifiez le type, le niveau, la description (500 car. max) et le rayon (100 à 50 000 m).');
            }
            if ($ref === '') {
                $ref = 'INC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(2)));
            } elseif (strlen($ref) > 30 || !preg_match('/^[A-Z0-9-]+$/', $ref)) {
                flash_redirect('err', 'Référence invalide (lettres majuscules, chiffres et tirets, 30 car. max).');
            }

            $qTown = $pdo->prepare('SELECT town_latitude, town_longitude FROM towns WHERE town_insee_code = :c LIMIT 1');
            $qTown->execute(['c' => $townCode]);
            $town = $qTown->fetch();
            if (!$town) {
                flash_redirect('err', 'Commune introuvable.');
            }

            if ($latRaw !== '' || $lngRaw !== '') {
                if (!is_numeric($latRaw) || !is_numeric($lngRaw)) {
                    flash_redirect('err', 'Coordonnées de zone invalides.');
                }
                $lat = (float)$latRaw;
                $lng = (float)$lngRaw;
                if (!is_finite($lat) || !is_finite($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                    flash_redirect('err', 'Coordonnées de zone hors limites.');
                }
            } else {
                $lat = (float)$town['town_latitude'];
                $lng = (float)$town['town_longitude'];
            }

            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radius]);
            $zoneId = (int)$pdo->lastInsertId();

            try {
                $pdo->prepare(
                    "INSERT INTO incidents (idt_type_id, idt_reference, idt_agent_id, idt_description, idt_danger_level, idt_state, town_insee_code)
                     VALUES (:tid, :ref, :aid, :descr, :lvl, 'En cours', :town)"
                )->execute([
                    'tid' => $typeId,
                    'ref' => $ref,
                    'aid' => $agentId,
                    'descr' => $desc,
                    'lvl' => $level,
                    'town' => $townCode,
                ]);
            } catch (PDOException $e) {
                $pdo->rollBack();
                // Pour PostgreSQL : ($e->getCode() === '23505')
                if ($e->getCode() === '23000' && (($e->errorInfo[1] ?? null) === 1062)) {
                    flash_redirect('err', 'Cette référence d’incident existe déjà.');
                }
                throw $e;
            }
            $idtId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO incident_zones (idt_id, zone_id, zone_level) VALUES (:idt, :z, 1)')
                ->execute(['idt' => $idtId, 'z' => $zoneId]);
            $pdo->commit();

            flash_redirect('ok', 'Incident ' . $ref . ' déclaré et affiché sur la carte.');
        }

        if ($action === 'incident_state') {
            $idtId = filter_var($_POST['idt_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $state = (string)($_POST['idt_state'] ?? '');
            if ($idtId === false || !in_array($state, ['En cours', 'Maîtrisé', 'Terminé'], true)) {
                flash_redirect('err', 'État d’incident invalide.');
            }
            if ($state === 'Terminé') {
                $stmt = $pdo->prepare('UPDATE incidents SET idt_state = :st, idt_end_date = CURRENT_TIMESTAMP, idt_upd_date = CURRENT_TIMESTAMP WHERE idt_id = :id');
            } else {
                $stmt = $pdo->prepare('UPDATE incidents SET idt_state = :st, idt_end_date = NULL, idt_upd_date = CURRENT_TIMESTAMP WHERE idt_id = :id');
            }
            $stmt->execute(['st' => $state, 'id' => $idtId]);
            flash_redirect('ok', 'État de l’incident mis à jour.');
        }

        if ($action === 'alert_create') {
            $atId = filter_var($_POST['at_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $level = (string)($_POST['alert_level'] ?? '');
            $prov = (string)($_POST['alert_provenance'] ?? 'EXERCICE SAE');
            $text = trim((string)($_POST['alert_text'] ?? ''));
            $hours = filter_var($_POST['duree_heures'] ?? 24, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 720]]);
            $targetMode = (string)($_POST['target_mode'] ?? 'commune');
            $idtRaw = trim((string)($_POST['idt_id'] ?? ''));
            $idtId = ($idtRaw === '') ? null : filter_var($idtRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($atId === false || $idtId === false || $hours === false
                || !in_array($level, ['Faible', 'Moyen', 'Élevé', 'Critique'], true)
                || !in_array($prov, ['OFFICIEL', 'EXERCICE SAE'], true)
                || $text === '' || longueur_texte($text) > 500
                || !in_array($targetMode, ['commune', 'zone'], true)) {
                flash_redirect('err', 'Champs d’alerte invalides (texte limité à 500 car., durée de 1 à 720 h).');
            }

            // Utilise l'horloge du SGBD pour rester cohérent avec api/alertes.php
            $nowStr = (string)$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn();
            $pubDate = new DateTimeImmutable($nowStr);
            $expDate = $pubDate->modify('+' . $hours . ' hours');

            $pdo->beginTransaction();
            $townCode = null;
            $zoneId = null;

            if ($targetMode === 'commune') {
                $townCode = trim((string)($_POST['town_insee_code'] ?? ''));
                $qTown = $pdo->prepare('SELECT 1 FROM towns WHERE town_insee_code = :c LIMIT 1');
                $qTown->execute(['c' => $townCode]);
                if (!$qTown->fetchColumn()) {
                    $pdo->rollBack();
                    flash_redirect('err', 'Sélectionnez une commune valide.');
                }
            } else {
                $latRaw = trim((string)($_POST['zone_lat'] ?? ''));
                $lngRaw = trim((string)($_POST['zone_lng'] ?? ''));
                $radius = filter_var($_POST['zone_radius'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 50000]]);
                if (!is_numeric($latRaw) || !is_numeric($lngRaw) || $radius === false) {
                    $pdo->rollBack();
                    flash_redirect('err', 'Indiquez une latitude, une longitude et un rayon (100 à 50 000 m) pour la zone.');
                }
                $lat = (float)$latRaw;
                $lng = (float)$lngRaw;
                if (!is_finite($lat) || !is_finite($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                    $pdo->rollBack();
                    flash_redirect('err', 'Coordonnées de zone hors limites.');
                }
                $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                    ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radius]);
                $zoneId = (int)$pdo->lastInsertId();
            }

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
                'txt' => $text,
                'lvl' => $level,
                'prov' => $prov,
                'pub' => $pubDate->format('Y-m-d H:i:s'),
                'exp' => $expDate->format('Y-m-d H:i:s'),
            ]);
            $pdo->commit();
            flash_redirect('ok', 'Alerte publiée.');
        }

        if ($action === 'alert_delete') {
            $alertId = filter_var($_POST['alert_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($alertId === false) {
                flash_redirect('err', 'Identifiant d’alerte invalide.');
            }
            $pdo->prepare('DELETE FROM alerts WHERE alert_id = :id')->execute(['id' => $alertId]);
            flash_redirect('ok', 'Alerte supprimée.');
        }

        flash_redirect('err', 'Action inconnue.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('agent.php : ' . $e->getMessage());
        flash_redirect('err', 'Erreur serveur lors de l’enregistrement.');
    }
}

$flash = $_SESSION['flash_agent'] ?? null;
unset($_SESSION['flash_agent']);
$csrf = csrf_token();

$communes = $pdo->query('SELECT town_insee_code, town_name FROM towns ORDER BY town_name')->fetchAll();
$typesIncidents = $pdo->query('SELECT idt_type_id, idt_type_name FROM incident_types ORDER BY idt_type_name')->fetchAll();
$typesAlertes = $pdo->query('SELECT at_id, at_name FROM alert_types ORDER BY at_id')->fetchAll();

$centres = $pdo->query(
    'SELECT c.center_id, c.center_name, t.town_name, c.center_capacity,
            c.center_available_place, c.center_state, c.center_display_state,
            c.center_iscatering, c.center_isprm, c.center_isanimal, c.center_isplumbing
     FROM v_centers c
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     ORDER BY t.town_name, c.center_name'
)->fetchAll();

$incidents = $pdo->query(
    'SELECT i.idt_id, i.idt_reference, it.idt_type_name, t.town_name,
            i.idt_danger_level, i.idt_state, i.idt_description
     FROM incidents i
     JOIN incident_types it ON it.idt_type_id = i.idt_type_id
     JOIN towns t ON t.town_insee_code = i.town_insee_code
     ORDER BY i.idt_id DESC'
)->fetchAll();

$alertes = $pdo->query(
    'SELECT a.alert_id, at.at_name, a.alert_level, a.alert_provenance, a.alert_text,
            a.alert_publication_date, a.alert_expiration_date, t.town_name, a.zone_id
     FROM alerts a
     JOIN alert_types at ON at.at_id = a.at_id
     LEFT JOIN towns t ON t.town_insee_code = a.town_insee_code
     ORDER BY a.alert_id DESC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Espace agent – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="css/style.css" rel="stylesheet">
    <style>
        .page-wrap { max-width: 1200px; margin: 1.5rem auto; padding: 0 1rem; display: grid; gap: 1.25rem; }
        .card { background: #fff; border: 1px solid #d9dee3; border-radius: 8px; padding: 1.25rem; }
        .card h2 { margin-top: 0; font-size: 1.2rem; }
        .msg-ok { background: #d1e7dd; color: #0f5132; padding: .75rem 1rem; border-radius: 6px; }
        .msg-err { background: #f8d7da; color: #842029; padding: .75rem 1rem; border-radius: 6px; }
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: .75rem; }
        .field { display: grid; gap: .3rem; margin-bottom: .65rem; }
        .field input, .field select, .field textarea, td select, td input[type="number"] {
            padding: .4rem .55rem; border: 1px solid #b6bec7; border-radius: 4px; font: inherit;
        }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { padding: .45rem; border-bottom: 1px solid #e4e8ec; text-align: left; vertical-align: middle; }
        .btn { padding: .4rem .75rem; border: 1px solid #1b314b; background: #1b314b; color: #fff; border-radius: 4px; cursor: pointer; font: inherit; }
        .btn-danger { background: #b02a37; border-color: #b02a37; }
        .badge { display: inline-block; padding: .12rem .45rem; border-radius: 12px; font-size: .8rem; font-weight: 600; }
        .badge-Ouvert { background: #d1e7dd; color: #0f5132; }
        .badge-Complet { background: #fff3cd; color: #664d03; }
        .badge-Fermé { background: #e2e3e5; color: #41464b; }
        .services label { margin-right: .45rem; white-space: nowrap; font-size: .85rem; }
    </style>
</head>
<body>
<nav class="navigation">
    <a href="index.html" class="logo"><i class="bi bi-fire"></i> REFUGE</a>
    <details class="menu">
        <summary>Menu</summary>
        <div class="liens">
            <a href="index.html">Carte</a>
            <a href="centres.html">Trouver un centre</a>
            <a href="alertes.html">Alertes</a>
            <a href="agent.php" class="actif">Espace agent</a>
            <form method="post" action="deconnexion.php"><button type="submit">Déconnexion</button></form>
        </div>
    </details>
    <div class="navigation-liens">
        <a href="index.html">Carte</a>
        <a href="centres.html">Trouver un centre</a>
        <a href="alertes.html">Alertes</a>
        <a href="aide.html">Aide</a>
    </div>
    <div class="compte">
        <a href="agent.php" class="actif">Espace agent</a>
        <span><?= h($_SESSION['user_email'] ?? '') ?></span>
        <form method="post" action="deconnexion.php"><button type="submit">Déconnexion</button></form>
    </div>
</nav>

<main class="page-wrap">
    <h1>Tableau de bord agent</h1>

    <?php if (is_array($flash)): ?>
        <div class="<?= $flash['type'] === 'ok' ? 'msg-ok' : 'msg-err' ?>"><?= h($flash['text']) ?></div>
    <?php endif; ?>

    <section class="card">
        <h2>Publier une alerte</h2>
        <form method="post" action="agent.php">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="alert_create">
            <div class="grid-2">
                <div class="field">
                    <label for="at_id">Type</label>
                    <select id="at_id" name="at_id" required>
                        <?php foreach ($typesAlertes as $ta): ?>
                            <option value="<?= (int)$ta['at_id'] ?>"><?= h($ta['at_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="alert_level">Niveau</label>
                    <select id="alert_level" name="alert_level" required>
                        <option value="Faible">Faible</option>
                        <option value="Moyen">Moyen</option>
                        <option value="Élevé" selected>Élevé</option>
                        <option value="Critique">Critique</option>
                    </select>
                </div>
                <div class="field">
                    <label for="alert_provenance">Provenance</label>
                    <select id="alert_provenance" name="alert_provenance" required>
                        <option value="EXERCICE SAE" selected>EXERCICE SAE</option>
                        <option value="OFFICIEL">OFFICIEL</option>
                    </select>
                </div>
                <div class="field">
                    <label for="duree_heures">Durée de validité (heures)</label>
                    <input id="duree_heures" name="duree_heures" type="number" min="1" max="720" value="24" required>
                </div>
                <div class="field">
                    <label for="idt_id">Incident lié (facultatif)</label>
                    <select id="idt_id" name="idt_id">
                        <option value="">-- Aucun --</option>
                        <?php foreach ($incidents as $inc): ?>
                            <option value="<?= (int)$inc['idt_id'] ?>"><?= h($inc['idt_reference']) ?> – <?= h($inc['town_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="target_mode">Cible (commune OU zone)</label>
                    <select id="target_mode" name="target_mode">
                        <option value="commune" selected>Commune</option>
                        <option value="zone">Zone circulaire (lat/lng/rayon)</option>
                    </select>
                </div>
                <div class="field" id="bloc-commune">
                    <label for="alert_town">Commune ciblée</label>
                    <select id="alert_town" name="town_insee_code">
                        <?php foreach ($communes as $co): ?>
                            <option value="<?= h($co['town_insee_code']) ?>"><?= h($co['town_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" id="bloc-zone" hidden>
                    <label>Zone circulaire (latitude, longitude, rayon en m)</label>
                    <div style="display:flex; gap:.4rem;">
                        <input name="zone_lat" type="number" step="0.000001" placeholder="49.7564">
                        <input name="zone_lng" type="number" step="0.000001" placeholder="2.3264">
                        <input name="zone_radius" type="number" min="100" max="50000" placeholder="3000">
                    </div>
                </div>
            </div>
            <div class="field">
                <label for="alert_text">Message (500 caractères max.)</label>
                <textarea id="alert_text" name="alert_text" rows="2" maxlength="500" required></textarea>
            </div>
            <button type="submit" class="btn">Publier l’alerte</button>
        </form>

        <h3 style="margin-top:1.25rem;">Alertes enregistrées (<?= count($alertes) ?>)</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Type</th><th>Niveau</th><th>Provenance</th><th>Cible</th><th>Message</th><th>Expire</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($alertes as $a): ?>
                    <tr>
                        <td><?= h($a['at_name']) ?></td>
                        <td><?= h($a['alert_level']) ?></td>
                        <td><?= h($a['alert_provenance']) ?></td>
                        <td><?= h($a['town_name'] ?? ('Zone #' . $a['zone_id'])) ?></td>
                        <td><?= h($a['alert_text']) ?></td>
                        <td><?= h($a['alert_expiration_date']) ?></td>
                        <td>
                            <form method="post" action="agent.php">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="alert_delete">
                                <input type="hidden" name="alert_id" value="<?= (int)$a['alert_id'] ?>">
                                <button type="submit" class="btn btn-danger">Supprimer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Déclarer un incident (zone affichée sur la carte)</h2>
        <form method="post" action="agent.php">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="incident_create">
            <div class="grid-2">
                <div class="field">
                    <label for="idt_type_id">Type</label>
                    <select id="idt_type_id" name="idt_type_id" required>
                        <?php foreach ($typesIncidents as $ti): ?>
                            <option value="<?= (int)$ti['idt_type_id'] ?>"><?= h($ti['idt_type_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="idt_town">Commune principale</label>
                    <select id="idt_town" name="town_insee_code" required>
                        <?php foreach ($communes as $co): ?>
                            <option value="<?= h($co['town_insee_code']) ?>"><?= h($co['town_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="idt_danger_level">Dangerosité</label>
                    <select id="idt_danger_level" name="idt_danger_level" required>
                        <option value="Faible">Faible</option>
                        <option value="Moyen">Moyen</option>
                        <option value="Élevé" selected>Élevé</option>
                        <option value="Critique">Critique</option>
                    </select>
                </div>
                <div class="field">
                    <label for="inc_radius">Rayon en mètres</label>
                    <input id="inc_radius" name="zone_radius" type="number" min="100" max="50000" value="2000" required>
                </div>
                <div class="field">
                    <label for="idt_reference">Référence (vide = auto)</label>
                    <input id="idt_reference" name="idt_reference" type="text" maxlength="30" placeholder="INC-2026-002">
                </div>
                <div class="field">
                    <label>Lat / Lng (vide = centre de la commune)</label>
                    <div style="display:flex; gap:.4rem;">
                        <input name="zone_lat" type="number" step="0.000001" placeholder="auto">
                        <input name="zone_lng" type="number" step="0.000001" placeholder="auto">
                    </div>
                </div>
            </div>
            <div class="field">
                <label for="idt_description">Description</label>
                <textarea id="idt_description" name="idt_description" rows="2" maxlength="500" required></textarea>
            </div>
            <button type="submit" class="btn">Déclarer l’incident</button>
        </form>

        <h3 style="margin-top:1.25rem;">Incidents (<?= count($incidents) ?>)</h3>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Réf.</th><th>Commune</th><th>Niveau</th><th>Description</th><th>État</th></tr></thead>
                <tbody>
                <?php foreach ($incidents as $inc): ?>
                    <tr>
                        <td><?= h($inc['idt_reference']) ?></td>
                        <td><?= h($inc['town_name']) ?></td>
                        <td><?= h($inc['idt_danger_level']) ?></td>
                        <td><?= h($inc['idt_description']) ?></td>
                        <td>
                            <form method="post" action="agent.php" style="display:flex; gap:.35rem;">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="incident_state">
                                <input type="hidden" name="idt_id" value="<?= (int)$inc['idt_id'] ?>">
                                <select name="idt_state">
                                    <?php foreach (['En cours', 'Maîtrisé', 'Terminé'] as $st): ?>
                                        <option value="<?= h($st) ?>" <?= $inc['idt_state'] === $st ? 'selected' : '' ?>><?= h($st) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn">OK</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Centres d’accueil (<?= count($centres) ?>) — historisation automatique</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Commune</th><th>Centre</th><th>Affichage</th><th>État</th><th>Places dispo / Cap.</th><th>Services</th><th>Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($centres as $c): $fid = 'cf-' . (int)$c['center_id']; ?>
                    <tr>
                        <td><?= h($c['town_name']) ?></td>
                        <td><?= h($c['center_name']) ?></td>
                        <td><span class="badge badge-<?= h($c['center_display_state']) ?>"><?= h($c['center_display_state']) ?></span></td>
                        <td>
                            <select form="<?= $fid ?>" name="center_state">
                                <option value="Ouvert" <?= $c['center_state'] === 'Ouvert' ? 'selected' : '' ?>>Ouvert</option>
                                <option value="Fermé" <?= $c['center_state'] === 'Fermé' ? 'selected' : '' ?>>Fermé</option>
                            </select>
                        </td>
                        <td>
                            <input form="<?= $fid ?>" type="number" name="available_place" min="0" max="<?= (int)$c['center_capacity'] ?>" value="<?= (int)$c['center_available_place'] ?>" style="width:70px;">
                            / <?= (int)$c['center_capacity'] ?>
                        </td>
                        <td class="services">
                            <label><input form="<?= $fid ?>" type="checkbox" name="isprm" <?= (int)$c['center_isprm'] === 1 ? 'checked' : '' ?>> PMR</label>
                            <label><input form="<?= $fid ?>" type="checkbox" name="isanimal" <?= (int)$c['center_isanimal'] === 1 ? 'checked' : '' ?>> Anim.</label>
                            <label><input form="<?= $fid ?>" type="checkbox" name="iscatering" <?= (int)$c['center_iscatering'] === 1 ? 'checked' : '' ?>> Rest.</label>
                            <label><input form="<?= $fid ?>" type="checkbox" name="isplumbing" <?= (int)$c['center_isplumbing'] === 1 ? 'checked' : '' ?>> San.</label>
                        </td>
                        <td>
                            <form id="<?= $fid ?>" method="post" action="agent.php">
                                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                                <input type="hidden" name="action" value="center_update">
                                <input type="hidden" name="center_id" value="<?= (int)$c['center_id'] ?>">
                                <button type="submit" class="btn">Enregistrer</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<footer>
    <span>REFUGE – Groupe 07 – SAE BUT2 S3 – IUT Amiens 2026/2027</span>
    <div>
        <a href="legal.html">Légal et vie privée</a> ·
        <a href="aide.html">Aide</a> ·
        <a href="plan.html">Plan du site</a>
    </div>
</footer>

<script>
const selMode = document.getElementById('target_mode');
const blocCommune = document.getElementById('bloc-commune');
const blocZone = document.getElementById('bloc-zone');
if (selMode && blocCommune && blocZone) {
    selMode.addEventListener('change', () => {
        const isZone = selMode.value === 'zone';
        blocCommune.hidden = isZone;
        blocZone.hidden = !isZone;
    });
}
</script>
</body>
</html>

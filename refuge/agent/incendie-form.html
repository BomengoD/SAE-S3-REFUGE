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

function flash_incendie_form(string $type, string $texte, string $cible = 'incendie-form.php'): never
{
    $_SESSION['flash_incendie_form'] = ['type' => $type, 'text' => $texte];
    header('Location: ' . $cible, true, 303);
    exit;
}

$agentId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('incendie-form.php');

    $rawId = trim((string)($_POST['idt_id'] ?? ''));
    $idtId = ($rawId === '') ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $retour = ($idtId !== null && $idtId !== false) ? 'incendie-form.php?id=' . $idtId : 'incendie-form.php';

    $ref = strtoupper(trim((string)($_POST['ref'] ?? '')));
    $typeId = filter_var($_POST['idt_type_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $desc = trim((string)($_POST['desc'] ?? ''));
    $niv = (string)($_POST['niv'] ?? '');
    $townCode = trim((string)($_POST['town_insee_code'] ?? ''));
    $zoneText = trim((string)($_POST['zone'] ?? ''));
    $rayonRaw = str_replace(',', '.', trim((string)($_POST['rayon'] ?? '')));
    $etat = (string)($_POST['etat'] ?? 'En cours');
    $confirmerDoublon = isset($_POST['dbl']);

    if ($idtId === false || $typeId === false || $desc === '' || longueur_texte($desc) > 500) {
        flash_incendie_form('err', 'Vérifiez le type et la description (500 car. max).', $retour);
    }
    if (!in_array($niv, ['Faible', 'Moyen', 'Élevé', 'Critique'], true) || !in_array($etat, ['En cours', 'Maîtrisé', 'Terminé'], true)) {
        flash_incendie_form('err', 'Niveau ou état invalide.', $retour);
    }
    if (!is_numeric($rayonRaw)) {
        flash_incendie_form('err', 'Le rayon doit être numérique (en km).', $retour);
    }
    $rayonKm = (float)$rayonRaw;
    if (!is_finite($rayonKm) || $rayonKm < 0.1 || $rayonKm > 50) {
        flash_incendie_form('err', 'Le rayon doit être compris entre 0,1 et 50 km.', $retour);
    }
    $radiusMeters = (int)round($rayonKm * 1000);

    if ($idtId === null && ($ref === '' || strlen($ref) > 30 || !preg_match('/^[A-Z0-9-]+$/', $ref))) {
        flash_incendie_form('err', 'Référence invalide (majuscules, chiffres et tirets, 30 car. max).', $retour);
    }

    $qTown = $pdo->prepare('SELECT town_name, town_latitude, town_longitude FROM towns WHERE town_insee_code = :c LIMIT 1');
    $qTown->execute(['c' => $townCode]);
    $town = $qTown->fetch();
    if (!$town) {
        flash_incendie_form('err', 'Sélectionnez une commune valide.', $retour);
    }

    $qType = $pdo->prepare('SELECT idt_type_name FROM incident_types WHERE idt_type_id = :t LIMIT 1');
    $qType->execute(['t' => $typeId]);
    $typeName = $qType->fetchColumn();
    if ($typeName === false) {
        flash_incendie_form('err', 'Type d’incident invalide.', $retour);
    }

    if ($zoneText === '') {
        $lat = (float)$town['town_latitude'];
        $lng = (float)$town['town_longitude'];
    } elseif (preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $zoneText, $m)) {
        $lat = (float)$m[1];
        $lng = (float)$m[2];
        if (!is_finite($lat) || !is_finite($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            flash_incendie_form('err', 'Coordonnées hors limites (ex. 49.7500, 2.3667).', $retour);
        }
    } else {
        flash_incendie_form('err', 'Format de coordonnées invalide (attendu : latitude, longitude).', $retour);
    }

    // Détection de doublon réel lors d'une création
    if ($idtId === null && !$confirmerDoublon) {
        $qDup = $pdo->prepare(
            "SELECT i.idt_reference, it.idt_type_name, t.town_name
             FROM incidents i
             JOIN incident_types it ON it.idt_type_id = i.idt_type_id
             JOIN towns t ON t.town_insee_code = i.town_insee_code
             WHERE i.town_insee_code = :town
               AND i.idt_type_id = :tid
               AND i.idt_state IN ('En cours', 'Maîtrisé')
             ORDER BY i.idt_id DESC
             LIMIT 1"
        );
        $qDup->execute(['town' => $townCode, 'tid' => $typeId]);
        $existant = $qDup->fetch();
        if ($existant) {
            $_SESSION['incendie_doublon'] = [
                'existant' => $existant,
                'saisie' => [
                    'ref' => $ref,
                    'idt_type_id' => $typeId,
                    'desc' => $desc,
                    'niv' => $niv,
                    'town_insee_code' => $townCode,
                    'zone' => $zoneText,
                    'rayon' => $rayonKm,
                    'etat' => $etat,
                ],
            ];
            header('Location: incendie-form.php', true, 303);
            exit;
        }
    }

    try {
        $pdo->beginTransaction();

        if ($idtId === null) {
            $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radiusMeters]);
            $zoneId = (int)$pdo->lastInsertId();

            try {
                if ($etat === 'Terminé') {
                    $pdo->prepare(
                        'INSERT INTO incidents (idt_type_id, idt_reference, idt_agent_id, idt_description, idt_danger_level, idt_state, town_insee_code, idt_end_date)
                         VALUES (:tid, :ref, :aid, :descr, :lvl, :st, :town, CURRENT_TIMESTAMP)'
                    )->execute([
                        'tid' => $typeId,
                        'ref' => $ref,
                        'aid' => $agentId,
                        'descr' => $desc,
                        'lvl' => $niv,
                        'st' => $etat,
                        'town' => $townCode,
                    ]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO incidents (idt_type_id, idt_reference, idt_agent_id, idt_description, idt_danger_level, idt_state, town_insee_code)
                         VALUES (:tid, :ref, :aid, :descr, :lvl, :st, :town)'
                    )->execute([
                        'tid' => $typeId,
                        'ref' => $ref,
                        'aid' => $agentId,
                        'descr' => $desc,
                        'lvl' => $niv,
                        'st' => $etat,
                        'town' => $townCode,
                    ]);
                }
            } catch (PDOException $e) {
                $pdo->rollBack();
                if ($e->getCode() === '23000' && (($e->errorInfo[1] ?? null) === 1062)) {
                    flash_incendie_form('err', 'Cette référence d’incident existe déjà.', $retour);
                }
                throw $e;
            }
            $newIdtId = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO incident_zones (idt_id, zone_id, zone_level) VALUES (:idt, :z, 1)')
                ->execute(['idt' => $newIdtId, 'z' => $zoneId]);

            $pdo->commit();
            $_SESSION['flash_agent_incendies'] = ['type' => 'ok', 'text' => 'Incident ' . $ref . ' déclaré.'];
            header('Location: incendies.php', true, 303);
            exit;
        }

        $qChk = $pdo->prepare('SELECT idt_id, idt_reference FROM incidents WHERE idt_id = :id FOR UPDATE');
        $qChk->execute(['id' => $idtId]);
        $ex = $qChk->fetch();
        if (!$ex) {
            $pdo->rollBack();
            $_SESSION['flash_agent_incendies'] = ['type' => 'err', 'text' => 'Incident introuvable.'];
            header('Location: incendies.php', true, 303);
            exit;
        }

        if ($etat === 'Terminé') {
            $pdo->prepare(
                'UPDATE incidents
                 SET idt_type_id = :tid,
                     idt_description = :descr,
                     idt_danger_level = :lvl,
                     idt_state = :st,
                     town_insee_code = :town,
                     idt_end_date = CURRENT_TIMESTAMP,
                     idt_upd_date = CURRENT_TIMESTAMP
                 WHERE idt_id = :id'
            )->execute([
                'tid' => $typeId,
                'descr' => $desc,
                'lvl' => $niv,
                'st' => $etat,
                'town' => $townCode,
                'id' => $idtId,
            ]);
        } else {
            $pdo->prepare(
                'UPDATE incidents
                 SET idt_type_id = :tid,
                     idt_description = :descr,
                     idt_danger_level = :lvl,
                     idt_state = :st,
                     town_insee_code = :town,
                     idt_end_date = NULL,
                     idt_upd_date = CURRENT_TIMESTAMP
                 WHERE idt_id = :id'
            )->execute([
                'tid' => $typeId,
                'descr' => $desc,
                'lvl' => $niv,
                'st' => $etat,
                'town' => $townCode,
                'id' => $idtId,
            ]);
        }

        $qZone = $pdo->prepare('SELECT zone_id FROM incident_zones WHERE idt_id = :id ORDER BY zone_level ASC LIMIT 1');
        $qZone->execute(['id' => $idtId]);
        $existingZoneId = $qZone->fetchColumn();

        if ($existingZoneId === false) {
            $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radiusMeters]);
            $newZoneId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO incident_zones (idt_id, zone_id, zone_level) VALUES (:idt, :z, 1)')
                ->execute(['idt' => $idtId, 'z' => $newZoneId]);
        } else {
            $zid = (int)$existingZoneId;
            $qShared = $pdo->prepare(
                'SELECT (
                    EXISTS (SELECT 1 FROM incident_zones WHERE zone_id = :z1 AND idt_id <> :idt)
                    OR EXISTS (SELECT 1 FROM user_interest_zones WHERE zone_id = :z2)
                    OR EXISTS (SELECT 1 FROM alerts WHERE zone_id = :z3)
                )'
            );
            $qShared->execute(['z1' => $zid, 'idt' => $idtId, 'z2' => $zid, 'z3' => $zid]);
            if ((int)$qShared->fetchColumn() === 0) {
                $pdo->prepare('UPDATE geographic_zones SET zone_latitude = :lat, zone_longitude = :lng, zone_radius = :rad WHERE zone_id = :z')
                    ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radiusMeters, 'z' => $zid]);
            } else {
                $pdo->prepare('INSERT INTO geographic_zones (zone_latitude, zone_longitude, zone_radius) VALUES (:lat, :lng, :rad)')
                    ->execute(['lat' => $lat, 'lng' => $lng, 'rad' => $radiusMeters]);
                $newZoneId = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE incident_zones SET zone_id = :nz WHERE idt_id = :idt AND zone_id = :oz')
                    ->execute(['nz' => $newZoneId, 'idt' => $idtId, 'oz' => $zid]);
            }
        }

        $pdo->commit();
        $_SESSION['flash_agent_incendies'] = ['type' => 'ok', 'text' => 'Incident ' . $ex['idt_reference'] . ' mis à jour.'];
        header('Location: incendies.php', true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('agent/incendie-form.php : ' . $e->getMessage());
        flash_incendie_form('err', 'Erreur serveur lors de l’enregistrement de l’incident.', $retour);
    }
}

$communes = $pdo->query('SELECT town_insee_code, town_name FROM towns ORDER BY town_name')->fetchAll();
$typesIncidents = $pdo->query('SELECT idt_type_id, idt_type_name FROM incident_types ORDER BY idt_type_name')->fetchAll();

$doublon = $_SESSION['incendie_doublon'] ?? null;
unset($_SESSION['incendie_doublon']);

$incidentEdit = null;
$valeurs = [
    'ref' => 'INC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(2))),
    'idt_type_id' => $typesIncidents[0]['idt_type_id'] ?? '',
    'desc' => '',
    'niv' => 'Élevé',
    'town_insee_code' => '',
    'zone' => '',
    'rayon' => '2.0',
    'etat' => 'En cours',
];

if (is_array($doublon) && isset($doublon['saisie'])) {
    $valeurs = array_merge($valeurs, $doublon['saisie']);
}

if (isset($_GET['id']) && $_GET['id'] !== '') {
    $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editId === false) {
        $_SESSION['flash_agent_incendies'] = ['type' => 'err', 'text' => 'Identifiant d’incident invalide.'];
        header('Location: incendies.php', true, 303);
        exit;
    }
    $q = $pdo->prepare(
        'SELECT i.idt_id, i.idt_type_id, i.idt_reference, i.idt_description,
                i.idt_danger_level, i.idt_state, i.town_insee_code,
                gz.zone_latitude, gz.zone_longitude, gz.zone_radius
         FROM incidents i
         LEFT JOIN incident_zones iz ON iz.idt_id = i.idt_id AND iz.zone_level = 1
         LEFT JOIN geographic_zones gz ON gz.zone_id = iz.zone_id
         WHERE i.idt_id = :id
         LIMIT 1'
    );
    $q->execute(['id' => $editId]);
    $incidentEdit = $q->fetch();
    if (!$incidentEdit) {
        $_SESSION['flash_agent_incendies'] = ['type' => 'err', 'text' => 'Incident introuvable.'];
        header('Location: incendies.php', true, 303);
        exit;
    }
    $valeurs = [
        'ref' => $incidentEdit['idt_reference'],
        'idt_type_id' => $incidentEdit['idt_type_id'],
        'desc' => $incidentEdit['idt_description'],
        'niv' => $incidentEdit['idt_danger_level'],
        'town_insee_code' => $incidentEdit['town_insee_code'],
        'zone' => ($incidentEdit['zone_latitude'] !== null && $incidentEdit['zone_longitude'] !== null)
            ? $incidentEdit['zone_latitude'] . ', ' . $incidentEdit['zone_longitude']
            : '',
        'rayon' => ($incidentEdit['zone_radius'] !== null)
            ? (string)round(((int)$incidentEdit['zone_radius']) / 1000, 1)
            : '2.0',
        'etat' => $incidentEdit['idt_state'],
    ];
}

$flash = $_SESSION['flash_incendie_form'] ?? null;
unset($_SESSION['flash_incendie_form']);
$csrf = csrf_token();
$titrePage = $incidentEdit ? 'Modifier l’incident ' . $incidentEdit['idt_reference'] : 'Déclarer un incendie';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titrePage) ?> – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/incendie_formulaire.css" rel="stylesheet">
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
                <a class="actif" href="incendies.php">Incendies</a>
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
            <a href="centres.php">Centres</a>
            <a class="actif" href="incendies.php">Incendies</a>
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
            <a href="incendies.php">Incendies</a>
            <span>/</span>
            <span><?= h($titrePage) ?></span>
        </div>

        <h1><?= h($titrePage) ?></h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="formulaire formulaire-incendie" action="incendie-form.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <?php if ($incidentEdit): ?>
                <input type="hidden" name="idt_id" value="<?= (int)$incidentEdit['idt_id'] ?>">
            <?php endif; ?>

            <?php if (is_array($doublon) && isset($doublon['existant'])): ?>
                <div class="alerte" role="alert">
                    <div class="alerte-titre">
                        <i class="bi bi-exclamation-triangle"></i> Avertissement doublon
                    </div>
                    <p>
                        Un incident similaire actif (<strong><?= h($doublon['existant']['idt_reference']) ?></strong>,
                        <?= h($doublon['existant']['idt_type_name']) ?>,
                        <?= h($doublon['existant']['town_name']) ?>) existe déjà.
                    </p>
                    <div class="champ-case">
                        <input type="checkbox" id="dbl" name="dbl" required>
                        <label for="dbl">Je confirme qu'il s'agit d'un incident différent</label>
                    </div>
                </div>
            <?php endif; ?>

            <div class="formulaire-grille">
                <div>
                    <div class="champ">
                        <label for="ref">Référence</label>
                        <input type="text" id="ref" name="ref" maxlength="30" required value="<?= h($valeurs['ref']) ?>" <?= $incidentEdit ? 'readonly' : '' ?>>
                    </div>
                    <div class="champ">
                        <label for="idt_type_id">Type</label>
                        <select id="idt_type_id" name="idt_type_id" required>
                            <?php foreach ($typesIncidents as $ti): ?>
                                <option value="<?= (int)$ti['idt_type_id'] ?>" <?= ((string)$valeurs['idt_type_id'] === (string)$ti['idt_type_id']) ? 'selected' : '' ?>>
                                    <?= h($ti['idt_type_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="desc">Description</label>
                        <textarea id="desc" name="desc" rows="3" required maxlength="500"><?= h($valeurs['desc']) ?></textarea>
                    </div>
                    <div class="champ">
                        <label for="date">Date de début <small>(horodatée automatiquement par la base)</small></label>
                        <input type="date" id="date" name="date" disabled>
                    </div>
                </div>

                <div>
                    <div class="champ">
                        <label for="niv">Niveau</label>
                        <select id="niv" name="niv" required>
                            <?php foreach (['Faible', 'Moyen', 'Élevé', 'Critique'] as $n): ?>
                                <option value="<?= h($n) ?>" <?= ($valeurs['niv'] === $n) ? 'selected' : '' ?>><?= h($n) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="town_insee_code">Commune</label>
                        <select id="town_insee_code" name="town_insee_code" required>
                            <option value="">-- Choisir une commune --</option>
                            <?php foreach ($communes as $co): ?>
                                <option value="<?= h($co['town_insee_code']) ?>" <?= ($valeurs['town_insee_code'] === $co['town_insee_code']) ? 'selected' : '' ?>>
                                    <?= h($co['town_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="zone">Centre de la zone (latitude, longitude)</label>
                        <input type="text" id="zone" name="zone" placeholder="49.7500, 2.3667 (vide = centre commune)" value="<?= h($valeurs['zone']) ?>">
                    </div>
                    <div class="champ">
                        <label for="rayon">Rayon de la zone (km)</label>
                        <input type="number" id="rayon" name="rayon" min="0.1" max="50" step="0.1" required value="<?= h($valeurs['rayon']) ?>">
                    </div>
                    <div class="champ">
                        <label for="etat">État</label>
                        <select id="etat" name="etat" required>
                            <option value="En cours" <?= ($valeurs['etat'] === 'En cours') ? 'selected' : '' ?>>En cours</option>
                            <option value="Maîtrisé" <?= ($valeurs['etat'] === 'Maîtrisé') ? 'selected' : '' ?>>Maîtrisé</option>
                            <option value="Terminé" <?= ($valeurs['etat'] === 'Terminé') ? 'selected' : '' ?>>Terminé (clôturé)</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="boutons-formulaire">
                <button type="submit" class="bouton-danger">
                    <?= $incidentEdit ? 'Enregistrer les modifications' : 'Valider la déclaration' ?>
                </button>
                <a href="incendies.php" class="bouton-annuler">Annuler</a>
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

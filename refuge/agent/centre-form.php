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

function flash_centre_form(string $type, string $texte, string $cible = 'centre-form.php'): never
{
    $_SESSION['flash_centre_form'] = ['type' => $type, 'text' => $texte];
    header('Location: ' . $cible, true, 303);
    exit;
}

$agentId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('centre-form.php');

    $rawId = trim((string)($_POST['center_id'] ?? ''));
    $centerId = ($rawId === '') ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $retour = ($centerId !== null && $centerId !== false) ? 'centre-form.php?id=' . $centerId : 'centre-form.php';

    $nom = trim((string)($_POST['nom'] ?? ''));
    $adr = trim((string)($_POST['adr'] ?? ''));
    $townCode = trim((string)($_POST['town_insee_code'] ?? ''));
    $latRaw = trim((string)($_POST['lat'] ?? ''));
    $lngRaw = trim((string)($_POST['lng'] ?? ''));
    $cap = filter_var($_POST['cap'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
    $dispoRaw = trim((string)($_POST['dispo'] ?? ''));
    $etat = (string)($_POST['etat'] ?? 'Fermé');

    if ($centerId === false || $nom === '' || longueur_texte($nom) > 100 || $adr === '' || longueur_texte($adr) > 255) {
        flash_centre_form('err', 'Vérifiez le nom (100 car. max) et l’adresse (255 car. max).', $retour);
    }
    if (!is_numeric($latRaw) || !is_numeric($lngRaw)) {
        flash_centre_form('err', 'Latitude et longitude doivent être numériques.', $retour);
    }
    $lat = (float)$latRaw;
    $lng = (float)$lngRaw;
    if (!is_finite($lat) || !is_finite($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        flash_centre_form('err', 'Coordonnées hors limites (latitude : -90 à 90, longitude : -180 à 180).', $retour);
    }
    if ($cap === false || !in_array($etat, ['Ouvert', 'Fermé'], true)) {
        flash_centre_form('err', 'Capacité maximale (min. 1) ou état invalide.', $retour);
    }

    if ($dispoRaw === '') {
        $dispo = ($etat === 'Ouvert') ? $cap : 0;
    } else {
        $dispoVal = filter_var($dispoRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($dispoVal === false || $dispoVal > $cap) {
            flash_centre_form('err', 'Les places disponibles doivent être comprises entre 0 et la capacité (' . $cap . ').', $retour);
        }
        $dispo = $dispoVal;
    }

    $qTown = $pdo->prepare('SELECT 1 FROM towns WHERE town_insee_code = :c LIMIT 1');
    $qTown->execute(['c' => $townCode]);
    if ($qTown->fetchColumn() === false) {
        flash_centre_form('err', 'Sélectionnez une commune valide.', $retour);
    }

    try {
        $pdo->beginTransaction();

        if ($centerId === null) {
            $pdo->prepare(
                'INSERT INTO centers (
                    town_insee_code, center_name, center_address,
                    center_latitude, center_longitude,
                    center_capacity, center_available_place, center_state,
                    center_iscatering, center_isprm, center_isanimal, center_isplumbing,
                    center_upd_date
                 ) VALUES (
                    :town, :nom, :adr,
                    :lat, :lng,
                    :cap, :dispo, :etat,
                    0, 0, 0, 0,
                    CURRENT_TIMESTAMP
                 )'
            )->execute([
                'town' => $townCode,
                'nom' => $nom,
                'adr' => $adr,
                'lat' => $lat,
                'lng' => $lng,
                'cap' => $cap,
                'dispo' => $dispo,
                'etat' => $etat,
            ]);
            $newId = (int)$pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO center_history (ch_center_id, ch_agent_id, ch_action_completed, ch_property_upd, ch_old_value, ch_new_value)
                 VALUES (:cid, :aid, 'Création', NULL, NULL, :newv)"
            )->execute([
                'cid' => $newId,
                'aid' => $agentId,
                'newv' => $nom,
            ]);

            $pdo->commit();
            $_SESSION['flash_agent_centres'] = ['type' => 'ok', 'text' => 'Centre « ' . $nom . ' » ajouté.'];
            header('Location: centres.php', true, 303);
            exit;
        }

        $qOld = $pdo->prepare(
            'SELECT town_insee_code, center_name, center_address,
                    center_latitude, center_longitude,
                    center_capacity, center_available_place, center_state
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

        $nouvelles = [
            'town_insee_code' => $townCode,
            'center_name' => $nom,
            'center_address' => $adr,
            'center_latitude' => $lat,
            'center_longitude' => $lng,
            'center_capacity' => $cap,
            'center_available_place' => $dispo,
            'center_state' => $etat,
        ];

        $changements = [];
        foreach ($nouvelles as $col => $val) {
            if (is_float($val)) {
                if (abs((float)$old[$col] - $val) > 1e-7) {
                    $changements[$col] = [(string)$old[$col], (string)$val];
                }
            } elseif ((string)$old[$col] !== (string)$val) {
                $changements[$col] = [(string)$old[$col], (string)$val];
            }
        }

        if ($changements === []) {
            $pdo->rollBack();
            $_SESSION['flash_agent_centres'] = ['type' => 'ok', 'text' => 'Aucune modification détectée.'];
            header('Location: centres.php', true, 303);
            exit;
        }

        $pdo->prepare(
            'UPDATE centers
             SET town_insee_code = :town,
                 center_name = :nom,
                 center_address = :adr,
                 center_latitude = :lat,
                 center_longitude = :lng,
                 center_capacity = :cap,
                 center_available_place = :dispo,
                 center_state = :etat,
                 center_upd_date = CURRENT_TIMESTAMP
             WHERE center_id = :id'
        )->execute([
            'town' => $townCode,
            'nom' => $nom,
            'adr' => $adr,
            'lat' => $lat,
            'lng' => $lng,
            'cap' => $cap,
            'dispo' => $dispo,
            'etat' => $etat,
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
        $_SESSION['flash_agent_centres'] = ['type' => 'ok', 'text' => 'Centre « ' . $nom . ' » mis à jour (historisé).'];
        header('Location: centres.php', true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('agent/centre-form.php : ' . $e->getMessage());
        flash_centre_form('err', 'Erreur serveur lors de l’enregistrement du centre.', $retour);
    }
}

$communes = $pdo->query('SELECT town_insee_code, town_name FROM towns ORDER BY town_name')->fetchAll();

$centreEdit = null;
if (isset($_GET['id']) && $_GET['id'] !== '') {
    $editId = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($editId === false) {
        $_SESSION['flash_agent_centres'] = ['type' => 'err', 'text' => 'Identifiant de centre invalide.'];
        header('Location: centres.php', true, 303);
        exit;
    }
    $q = $pdo->prepare(
        'SELECT center_id, town_insee_code, center_name, center_address,
                center_latitude, center_longitude,
                center_capacity, center_available_place, center_state
         FROM centers
         WHERE center_id = :id
         LIMIT 1'
    );
    $q->execute(['id' => $editId]);
    $centreEdit = $q->fetch();
    if (!$centreEdit) {
        $_SESSION['flash_agent_centres'] = ['type' => 'err', 'text' => 'Centre introuvable.'];
        header('Location: centres.php', true, 303);
        exit;
    }
}

$flash = $_SESSION['flash_centre_form'] ?? null;
unset($_SESSION['flash_centre_form']);
$csrf = csrf_token();
$titrePage = $centreEdit ? 'Modifier le centre : ' . $centreEdit['center_name'] : 'Ajouter un centre';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titrePage) ?> – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/centre_formulaire.css" rel="stylesheet">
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
            <span><?= h($titrePage) ?></span>
        </div>

        <h1><?= h($titrePage) ?></h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <form class="formulaire formulaire-centre" action="centre-form.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
            <?php if ($centreEdit): ?>
                <input type="hidden" name="center_id" value="<?= (int)$centreEdit['center_id'] ?>">
            <?php endif; ?>

            <div class="formulaire-grille">
                <div>
                    <div class="champ">
                        <label for="nom">Nom</label>
                        <input type="text" id="nom" name="nom" required maxlength="100" value="<?= h($centreEdit['center_name'] ?? '') ?>">
                    </div>
                    <div class="champ">
                        <label for="adr">Adresse</label>
                        <input type="text" id="adr" name="adr" required maxlength="255" value="<?= h($centreEdit['center_address'] ?? '') ?>">
                    </div>
                    <div class="champ">
                        <label for="town_insee_code">Commune</label>
                        <select id="town_insee_code" name="town_insee_code" required>
                            <option value="">-- Choisir une commune --</option>
                            <?php foreach ($communes as $co): ?>
                                <option value="<?= h($co['town_insee_code']) ?>" <?= (($centreEdit['town_insee_code'] ?? '') === $co['town_insee_code']) ? 'selected' : '' ?>>
                                    <?= h($co['town_name']) ?> (<?= h($co['town_insee_code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="champ">
                        <label for="cp">Code postal <small>(non stocké dans la table centers)</small></label>
                        <input type="text" id="cp" name="cp" disabled placeholder="Déterminé par le code INSEE de la commune">
                    </div>
                </div>

                <div>
                    <div class="champ">
                        <label for="lat">Latitude</label>
                        <input type="number" id="lat" name="lat" step="any" min="-90" max="90" required value="<?= h($centreEdit['center_latitude'] ?? '') ?>">
                    </div>
                    <div class="champ">
                        <label for="lng">Longitude</label>
                        <input type="number" id="lng" name="lng" step="any" min="-180" max="180" required value="<?= h($centreEdit['center_longitude'] ?? '') ?>">
                    </div>
                    <div class="champ">
                        <label for="cap">Capacité maximale</label>
                        <input type="number" id="cap" name="cap" min="1" required value="<?= h($centreEdit['center_capacity'] ?? '') ?>">
                    </div>
                    <div class="champ">
                        <label for="dispo">Places disponibles <small>(vide = capacité si Ouvert, 0 si Fermé)</small></label>
                        <input type="number" id="dispo" name="dispo" min="0" value="<?= h($centreEdit['center_available_place'] ?? '') ?>">
                    </div>
                    <div class="champ">
                        <label for="etat">État</label>
                        <select id="etat" name="etat">
                            <option value="Fermé" <?= (($centreEdit['center_state'] ?? 'Fermé') === 'Fermé') ? 'selected' : '' ?>>Fermé</option>
                            <option value="Ouvert" <?= (($centreEdit['center_state'] ?? '') === 'Ouvert') ? 'selected' : '' ?>>Ouvert</option>
                        </select>
                    </div>
                </div>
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

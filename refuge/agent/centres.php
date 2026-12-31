<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Agent', 'Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_centres(string $type, string $texte): never
{
    $_SESSION['flash_agent_centres'] = ['type' => $type, 'text' => $texte];
    header('Location: centres.php', true, 303);
    exit;
}

$agentId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('centres.php');
    $action = (string)($_POST['action'] ?? '');

    if ($action !== 'center_status') {
        flash_centres('err', 'Action inconnue.');
    }

    $centerId = filter_var($_POST['center_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $etat = (string)($_POST['etat'] ?? '');
    $dispo = filter_var($_POST['dispo'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

    if ($centerId === false || !in_array($etat, ['Ouvert', 'Fermé'], true) || $dispo === false) {
        flash_centres('err', 'Paramètres invalides pour la mise à jour du centre.');
    }

    try {
        $pdo->beginTransaction();
        $qOld = $pdo->prepare(
            'SELECT center_capacity, center_available_place, center_state
             FROM centers
             WHERE center_id = :id
             FOR UPDATE'
        );
        $qOld->execute(['id' => $centerId]);
        $old = $qOld->fetch();

        if (!$old) {
            $pdo->rollBack();
            flash_centres('err', 'Centre introuvable.');
        }

        if ($dispo > (int)$old['center_capacity']) {
            $pdo->rollBack();
            flash_centres('err', 'Les places disponibles ne peuvent pas dépasser la capacité (' . (int)$old['center_capacity'] . ').');
        }

        $changements = [];
        if ((string)$old['center_state'] !== $etat) {
            $changements['center_state'] = [(string)$old['center_state'], $etat];
        }
        if ((int)$old['center_available_place'] !== $dispo) {
            $changements['center_available_place'] = [(string)$old['center_available_place'], (string)$dispo];
        }

        if ($changements === []) {
            $pdo->rollBack();
            flash_centres('ok', 'Aucune modification détectée sur ce centre.');
        }

        $pdo->prepare(
            'UPDATE centers
             SET center_state = :st,
                 center_available_place = :av,
                 center_upd_date = CURRENT_TIMESTAMP
             WHERE center_id = :id'
        )->execute([
            'st' => $etat,
            'av' => $dispo,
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
        flash_centres('ok', 'État et places du centre mis à jour (historisés).');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('agent/centres.php : ' . $e->getMessage());
        flash_centres('err', 'Impossible de mettre à jour ce centre pour le moment.');
    }
}

$flash = $_SESSION['flash_agent_centres'] ?? null;
unset($_SESSION['flash_agent_centres']);
$csrf = csrf_token();

$seuilHeures = 12;
try {
    $valSeuil = $pdo->query("SELECT param_value FROM settings WHERE param_name = 'delai_obsolescence_heures' LIMIT 1")->fetchColumn();
    if ($valSeuil !== false && is_numeric($valSeuil) && (int)$valSeuil > 0) {
        $seuilHeures = (int)$valSeuil;
    }
} catch (Throwable $e) {
    // Repli par défaut : 12 h
}

$nowDb = new DateTimeImmutable((string)$pdo->query('SELECT CURRENT_TIMESTAMP')->fetchColumn());

$centres = $pdo->query(
    'SELECT c.center_id, c.center_name, t.town_name, c.center_capacity,
            c.center_available_place, c.center_state, c.center_display_state,
            c.center_upd_date
     FROM v_centers c
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     ORDER BY t.town_name, c.center_name'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestion des centres – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/centres.css" rel="stylesheet">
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
            <span>Gestion des centres</span>
        </div>

        <h1>Gestion des centres</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <div class="barre-actions">
            <a href="centre-form.php" class="bouton-principal">
                <i class="bi bi-plus-circle"></i> Ajouter un centre
            </a>
        </div>

        <div class="tableau-container">
            <table class="tableau tableau-centres">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Centre</th>
                        <th>Commune</th>
                        <th>Places</th>
                        <th>État</th>
                        <th>MAJ</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($centres as $c):
                    [$classeStatut, $iconeStatut, $libelleStatut] = match ($c['center_display_state']) {
                        'Ouvert' => ['ouvert', 'bi-check-circle', 'OUVERT'],
                        'Complet' => ['complet', 'bi-exclamation-circle', 'COMPLET'],
                        default => ['ferme', 'bi-x-circle', 'FERMÉ'],
                    };
                    $maj = new DateTimeImmutable((string)$c['center_upd_date']);
                    $minutes = max(0, (int)floor(($nowDb->getTimestamp() - $maj->getTimestamp()) / 60));
                    $heures = (int)floor($minutes / 60);
                    if ($minutes < 60) {
                        $texteMaj = 'mis à jour il y a ' . $minutes . ' minute' . ($minutes > 1 ? 's' : '');
                    } elseif ($heures < 24) {
                        $texteMaj = 'mis à jour il y a ' . $heures . ' heure' . ($heures > 1 ? 's' : '');
                    } else {
                        $jours = (int)floor($heures / 24);
                        $texteMaj = 'mis à jour il y a ' . $jours . ' jour' . ($jours > 1 ? 's' : '');
                    }
                    $estAncienne = ($heures >= $seuilHeures);
                ?>
                    <tr>
                        <td>#<?= (int)$c['center_id'] ?></td>
                        <td><?= h($c['center_name']) ?></td>
                        <td><?= h($c['town_name']) ?></td>
                        <td><?= (int)$c['center_available_place'] ?>/<?= (int)$c['center_capacity'] ?></td>
                        <td><span class="statut <?= h($classeStatut) ?>"><i class="bi <?= h($iconeStatut) ?>"></i> <?= h($libelleStatut) ?></span></td>
                        <td>
                            <span class="mise-a-jour <?= $estAncienne ? 'ancienne' : '' ?>">
                                <i class="bi bi-clock"></i> <?= h($texteMaj) ?>
                                <?php if ($estAncienne): ?>
                                    <span class="information-ancienne">Information ancienne</span>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td>
                            <div class="actions">
                                <button
                                    type="button"
                                    class="bouton-principal"
                                    data-id="<?= (int)$c['center_id'] ?>"
                                    data-nom="<?= h($c['center_name']) ?>"
                                    data-etat="<?= h($c['center_state']) ?>"
                                    data-dispo="<?= (int)$c['center_available_place'] ?>"
                                    data-cap="<?= (int)$c['center_capacity'] ?>"
                                    onclick="ouvrirModalCentre(this)">
                                    <i class="bi bi-toggles"></i> État / places
                                </button>
                                <a href="centre-form.php?id=<?= (int)$c['center_id'] ?>" class="bouton-contour">
                                    <i class="bi bi-pencil"></i> Modifier
                                </a>
                                <a href="centre-caracteristiques.php?id=<?= (int)$c['center_id'] ?>" class="bouton-contour">
                                    <i class="bi bi-list-check"></i> Caractéristiques
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="modal" id="modal-etat" role="dialog" aria-modal="true" aria-labelledby="modal-etat-titre">
            <form class="modal-contenu" action="centres.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="action" value="center_status">
                <input type="hidden" name="center_id" id="modal-center-id" value="">
                <h2 id="modal-etat-titre">Modifier l'état du centre</h2>

                <div class="champ">
                    <label for="etat">État</label>
                    <select id="etat" name="etat">
                        <option value="Ouvert">Ouvert</option>
                        <option value="Fermé">Fermé</option>
                    </select>
                    <p class="aide-champ">Un centre ouvert avec 0 place s’affiche automatiquement « COMPLET ».</p>
                </div>

                <div class="champ">
                    <label for="dispo">Places disponibles</label>
                    <input type="number" id="dispo" name="dispo" min="0" required>
                    <p class="aide-champ" id="aide-capacite">Entre 0 et la capacité maximale.</p>
                </div>

                <div class="modal-actions">
                    <button type="button" class="bouton-annuler" onclick="fermerModal('modal-etat')">Annuler</button>
                    <button type="submit" class="bouton-enregistrer">Enregistrer</button>
                </div>
            </form>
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
        function ouvrirModalCentre(btn) {
            document.getElementById('modal-center-id').value = btn.dataset.id;
            document.getElementById('modal-etat-titre').textContent = 'État : ' + btn.dataset.nom;
            document.getElementById('etat').value = btn.dataset.etat;
            const champDispo = document.getElementById('dispo');
            champDispo.max = btn.dataset.cap;
            champDispo.value = btn.dataset.dispo;
            document.getElementById('aide-capacite').textContent = 'Entre 0 et ' + btn.dataset.cap + ' places.';
            ouvrirModal('modal-etat');
        }
    </script>
</body>
</html>

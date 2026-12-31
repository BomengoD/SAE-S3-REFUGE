<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Agent', 'Admin']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_incendies(string $type, string $texte): never
{
    $_SESSION['flash_agent_incendies'] = ['type' => $type, 'text' => $texte];
    header('Location: incendies.php', true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('incendies.php');
    $action = (string)($_POST['action'] ?? '');
    $idtId = filter_var($_POST['idt_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($action !== 'close_incident' || $idtId === false) {
        flash_incendies('err', 'Demande de clôture invalide.');
    }

    try {
        $q = $pdo->prepare('SELECT idt_reference FROM incidents WHERE idt_id = :id LIMIT 1');
        $q->execute(['id' => $idtId]);
        $ref = $q->fetchColumn();
        if ($ref === false) {
            flash_incendies('err', 'Incident introuvable.');
        }

        $pdo->prepare(
            "UPDATE incidents
             SET idt_state = 'Terminé',
                 idt_end_date = CURRENT_TIMESTAMP,
                 idt_upd_date = CURRENT_TIMESTAMP
             WHERE idt_id = :id"
        )->execute(['id' => $idtId]);

        flash_incendies('ok', 'Incident ' . $ref . ' clôturé (sa zone ne s’affiche plus sur la carte).');
    } catch (Throwable $e) {
        error_log('agent/incendies.php : ' . $e->getMessage());
        flash_incendies('err', 'Impossible de clôturer cet incident.');
    }
}

$flash = $_SESSION['flash_agent_incendies'] ?? null;
unset($_SESSION['flash_agent_incendies']);
$csrf = csrf_token();

$incidents = $pdo->query(
    'SELECT i.idt_id, i.idt_reference, it.idt_type_name, t.town_name,
            i.idt_danger_level, i.idt_state
     FROM incidents i
     JOIN incident_types it ON it.idt_type_id = i.idt_type_id
     JOIN towns t ON t.town_insee_code = i.town_insee_code
     ORDER BY i.idt_id DESC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestion des incendies – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/agent/incendies.css" rel="stylesheet">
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
            <span>Gestion des incendies</span>
        </div>

        <h1>Gestion des incendies</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <div class="barre-actions">
            <a href="incendie-form.php" class="bouton-danger">
                <i class="bi bi-fire"></i> Déclarer un incendie
            </a>
        </div>

        <div class="tableau-container">
            <table class="tableau tableau-incendies">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Type</th>
                        <th>Commune</th>
                        <th>Niveau</th>
                        <th>État</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($incidents === []): ?>
                    <tr><td colspan="6">Aucun incident enregistré.</td></tr>
                <?php else: ?>
                    <?php foreach ($incidents as $inc):
                        $classeNiveau = match ($inc['idt_danger_level']) {
                            'Faible' => 'niveau-faible',
                            'Moyen' => 'niveau-moyen',
                            'Critique' => 'niveau-critique',
                            default => 'niveau-eleve',
                        };
                        $classeEtat = match ($inc['idt_state']) {
                            'En cours' => 'etat-en-cours',
                            'Maîtrisé' => 'etat-maitrise',
                            default => 'etat-cloture',
                        };
                    ?>
                        <tr>
                            <td><?= h($inc['idt_reference']) ?></td>
                            <td><?= h($inc['idt_type_name']) ?></td>
                            <td><?= h($inc['town_name']) ?></td>
                            <td><span class="niveau <?= h($classeNiveau) ?>"><?= h($inc['idt_danger_level']) ?></span></td>
                            <td><span class="statut <?= h($classeEtat) ?>"><?= h($inc['idt_state']) ?></span></td>
                            <td>
                                <div class="actions">
                                    <a href="incendie-form.php?id=<?= (int)$inc['idt_id'] ?>" class="bouton-contour">
                                        <i class="bi bi-pencil"></i> Modifier
                                    </a>
                                    <?php if ($inc['idt_state'] !== 'Terminé'): ?>
                                        <button
                                            type="button"
                                            class="bouton-contour-danger"
                                            data-id="<?= (int)$inc['idt_id'] ?>"
                                            data-ref="<?= h($inc['idt_reference']) ?>"
                                            onclick="ouvrirModalCloture(this.dataset.id, this.dataset.ref)">
                                            <i class="bi bi-check2"></i> Clôturer
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="modal" id="modal-cloture" role="dialog" aria-modal="true" aria-labelledby="modal-cloture-titre">
            <div class="modal-contenu">
                <h2 id="modal-cloture-titre">Clôturer l'incendie ?</h2>
                <p>L’incident <strong id="modal-cloture-ref"></strong> passera à l’état « Terminé » et sa zone disparaîtra de la carte.</p>
                <form method="post" action="incendies.php">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="action" value="close_incident">
                    <input type="hidden" name="idt_id" id="modal-cloture-id" value="">
                    <div class="modal-actions">
                        <button type="button" class="bouton-annuler" onclick="fermerModal('modal-cloture')">Annuler</button>
                        <button type="submit" class="bouton-confirmer" style="border:0;cursor:pointer;font:inherit;">Clôturer</button>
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
        function ouvrirModalCloture(id, ref) {
            document.getElementById('modal-cloture-id').value = id;
            document.getElementById('modal-cloture-ref').textContent = ref;
            ouvrirModal('modal-cloture');
        }
    </script>
</body>
</html>

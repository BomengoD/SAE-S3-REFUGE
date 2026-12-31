<?php
declare(strict_types=1);
require __DIR__ . '/../auth_core.php';
require_role(['Enregistré']);

function h(string|int|float|null $valeur): string
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function flash_favoris(string $type, string $texte): never
{
    $_SESSION['flash_favoris'] = ['type' => $type, 'text' => $texte];
    header('Location: favoris.php', true, 303);
    exit;
}

$userId = (int)$_SESSION['user_id'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    require_csrf('favoris.php');
    $operation = (string)($_POST['operation'] ?? '');
    $centerId = filter_var($_POST['center_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($centerId === false) {
        flash_favoris('err', 'Identifiant de centre invalide.');
    }

    try {
        if ($operation === 'favorite_remove') {
            $del = $pdo->prepare('DELETE FROM favorite_centers WHERE user_id = :u AND center_id = :c');
            $del->execute(['u' => $userId, 'c' => $centerId]);
            flash_favoris('ok', 'Centre retiré de vos favoris.');
        }

        if ($operation === 'favorite_add') {
            $chk = $pdo->prepare('SELECT 1 FROM centers WHERE center_id = :c LIMIT 1');
            $chk->execute(['c' => $centerId]);
            if ($chk->fetchColumn() === false) {
                flash_favoris('err', 'Ce centre n’existe pas.');
            }
            $dup = $pdo->prepare('SELECT 1 FROM favorite_centers WHERE user_id = :u AND center_id = :c LIMIT 1');
            $dup->execute(['u' => $userId, 'c' => $centerId]);
            if ($dup->fetchColumn() !== false) {
                flash_favoris('err', 'Ce centre est déjà dans vos favoris.');
            }
            $ins = $pdo->prepare('INSERT INTO favorite_centers (user_id, center_id) VALUES (:u, :c)');
            $ins->execute(['u' => $userId, 'c' => $centerId]);
            flash_favoris('ok', 'Centre ajouté à vos favoris.');
        }

        flash_favoris('err', 'Opération inconnue.');
    } catch (Throwable $e) {
        error_log('compte/favoris.php : ' . $e->getMessage());
        flash_favoris('err', 'Impossible de traiter votre demande pour le moment.');
    }
}

$flash = $_SESSION['flash_favoris'] ?? null;
unset($_SESSION['flash_favoris']);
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

$qFavs = $pdo->prepare(
    'SELECT c.center_id, c.center_name, t.town_name, c.center_display_state,
            c.center_available_place, c.center_capacity,
            c.center_isprm, c.center_isanimal, c.center_isplumbing, c.center_iscatering,
            c.center_upd_date
     FROM favorite_centers f
     JOIN v_centers c ON c.center_id = f.center_id
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     WHERE f.user_id = :u
     ORDER BY t.town_name, c.center_name'
);
$qFavs->execute(['u' => $userId]);
$favoris = $qFavs->fetchAll();
$favIds = array_map('intval', array_column($favoris, 'center_id'));

$tousCentres = $pdo->query(
    'SELECT c.center_id, c.center_name, t.town_name, c.center_display_state
     FROM v_centers c
     JOIN towns t ON t.town_insee_code = c.town_insee_code
     ORDER BY t.town_name, c.center_name'
)->fetchAll();
$centresDisponibles = array_values(array_filter(
    $tousCentres,
    static fn(array $c): bool => !in_array((int)$c['center_id'], $favIds, true)
));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mes centres mémorisés – REFUGE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../css/style.css" rel="stylesheet">
    <link href="../css/compte/favoris.css" rel="stylesheet">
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
            <span>Mes centres mémorisés</span>
        </div>

        <h1>Mes centres mémorisés</h1>

        <?php if (is_array($flash)): ?>
            <p style="padding:.75rem 1rem;border-radius:6px;background:<?= $flash['type'] === 'ok' ? '#d1e7dd;color:#0f5132' : '#f8d7da;color:#842029' ?>;">
                <?= h($flash['text']) ?>
            </p>
        <?php endif; ?>

        <?php if ($centresDisponibles !== []): ?>
            <form method="post" action="favoris.php" style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;margin-bottom:1.25rem;">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="operation" value="favorite_add">
                <label for="center_id_add">Ajouter un centre :</label>
                <select id="center_id_add" name="center_id" required style="padding:.45rem .6rem;border:1px solid #b6bec7;border-radius:4px;font:inherit;max-width:100%;">
                    <option value="">-- Choisir un centre --</option>
                    <?php foreach ($centresDisponibles as $c): ?>
                        <option value="<?= (int)$c['center_id'] ?>">
                            <?= h($c['town_name']) ?> – <?= h($c['center_name']) ?> (<?= h($c['center_display_state']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="lien-centre" style="cursor:pointer;font:inherit;">
                    <i class="bi bi-star"></i> Ajouter
                </button>
            </form>
        <?php endif; ?>

        <section class="liste-favoris">
            <?php if ($favoris === []): ?>
                <p>Aucun centre mémorisé pour le moment. Choisissez-en un ci-dessus ou depuis <a href="../centres.html">la liste des centres</a>.</p>
            <?php else: ?>
                <?php foreach ($favoris as $f):
                    [$classeStatut, $iconeStatut, $libelleStatut] = match ($f['center_display_state']) {
                        'Ouvert' => ['ouvert', 'bi-check-circle', 'OUVERT'],
                        'Complet' => ['complet', 'bi-exclamation-circle', 'COMPLET'],
                        default => ['ferme', 'bi-x-circle', 'FERMÉ'],
                    };
                    $maj = new DateTimeImmutable((string)$f['center_upd_date']);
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
                    $services = [
                        ['label' => 'PMR', 'ok' => ((int)$f['center_isprm'] === 1)],
                        ['label' => 'Animaux', 'ok' => ((int)$f['center_isanimal'] === 1)],
                        ['label' => 'Sanitaires', 'ok' => ((int)$f['center_isplumbing'] === 1)],
                        ['label' => 'Repas', 'ok' => ((int)$f['center_iscatering'] === 1)],
                    ];
                ?>
                    <article class="centre-card">
                        <div class="centre-entete">
                            <h2>
                                <?= h($f['center_name']) ?>
                                <small>- <?= h($f['town_name']) ?></small>
                            </h2>
                            <span class="statut <?= h($classeStatut) ?>"><i class="bi <?= h($iconeStatut) ?>"></i> <?= h($libelleStatut) ?></span>
                        </div>
                        <p>
                            <i class="bi bi-people"></i> <strong><?= (int)$f['center_available_place'] ?></strong> places disponibles sur <?= (int)$f['center_capacity'] ?>
                        </p>

                        <div class="services">
                            <?php foreach ($services as $s): ?>
                                <span class="service <?= $s['ok'] ? 'service-ok' : 'service-non' ?>">
                                    <i class="bi <?= $s['ok'] ? 'bi-check-circle' : 'bi-x-circle' ?>"></i> <?= h($s['label']) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>

                        <p class="mise-a-jour <?= $estAncienne ? 'ancienne' : '' ?>">
                            <i class="bi bi-clock"></i> <?= h($texteMaj) ?>
                            <?php if ($estAncienne): ?>
                                <span class="information-ancienne">Information ancienne</span>
                            <?php endif; ?>
                        </p>

                        <div class="actions-favori">
                            <a href="../detail_centre.html?id=<?= (int)$f['center_id'] ?>" class="lien-centre">
                                <i class="bi bi-info-circle"></i> Voir la fiche
                            </a>
                            <button
                                type="button"
                                class="bouton-contour-danger"
                                data-id="<?= (int)$f['center_id'] ?>"
                                data-nom="<?= h($f['center_name']) ?>"
                                onclick="ouvrirModalFavori(this.dataset.id, this.dataset.nom)">
                                <i class="bi bi-trash"></i> Retirer
                            </button>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <div class="modal" id="modal-favori" role="dialog" aria-modal="true" aria-labelledby="modal-favori-titre">
            <div class="modal-contenu">
                <h2 id="modal-favori-titre">Retirer ce centre ?</h2>
                <p><strong id="modal-favori-nom"></strong> ne sera plus dans vos favoris.</p>
                <form method="post" action="favoris.php">
                    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                    <input type="hidden" name="operation" value="favorite_remove">
                    <input type="hidden" name="center_id" id="modal-favori-id" value="">
                    <div class="modal-actions">
                        <button type="button" class="bouton-annuler" onclick="fermerModal('modal-favori')">Annuler</button>
                        <button type="submit" class="bouton-confirmer" style="border:0;cursor:pointer;font:inherit;">Retirer</button>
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
        function ouvrirModalFavori(id, nom) {
            document.getElementById('modal-favori-id').value = id;
            document.getElementById('modal-favori-nom').textContent = nom;
            ouvrirModal('modal-favori');
        }
    </script>
</body>
</html>

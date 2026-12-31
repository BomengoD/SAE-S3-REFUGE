<?php
// Barre de navigation publique partagée (à inclure après require '.../auth_core.php';)
// Optionnel avant l'include : $pageActive = 'carte' | 'centres' | 'alertes' | 'aide' | 'connexion' | 'inscription' | 'mon-espace';

$navPrefix = app_prefix();
$navPage = $pageActive ?? '';
$navEsc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$navConnecte = isset($_SESSION['user_id'], $_SESSION['user_role']);
$navRole = $navConnecte ? (string)$_SESSION['user_role'] : null;
$navAgentStatut = is_string($_SESSION['affiliated_status'] ?? null) ? $_SESSION['affiliated_status'] : null;
$navCsrf = $navConnecte ? csrf_token() : '';
?>
<nav class="navigation">
    <a class="logo" href="<?= $navEsc($navPrefix) ?>index.php">
        <i class="bi bi-fire"></i> REFUGE
    </a>

    <details class="menu">
        <summary>Menu</summary>
        <div class="liens">
            <a<?= $navPage === 'carte' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>index.php">Carte</a>
            <a<?= $navPage === 'centres' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>centres.php">Trouver un centre</a>
            <a<?= $navPage === 'alertes' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>alertes.php">Alertes</a>
            <a<?= $navPage === 'aide' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>aide.php">Aide</a>

            <?php if (!$navConnecte): ?>
                <a<?= $navPage === 'connexion' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>connexion.php">Connexion</a>
                <a<?= $navPage === 'inscription' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>inscription.php">Inscription</a>
            <?php else: ?>
                <?php if ($navRole === 'Enregistré'): ?>
                    <a class="lien-espace<?= $navPage === 'mon-espace' ? ' actif' : '' ?>" href="<?= $navEsc($navPrefix) ?>compte/mon-espace.php">Mon espace</a>
                <?php elseif ($navRole === 'Agent'): ?>
                    <?php if ($navAgentStatut === 'Actif'): ?>
                        <a class="lien-espace" href="<?= $navEsc($navPrefix) ?>agent/index.php">Espace agent</a>
                    <?php else: ?>
                        <span>Compte suspendu</span>
                    <?php endif; ?>
                <?php elseif ($navRole === 'Admin'): ?>
                    <a class="lien-espace" href="<?= $navEsc($navPrefix) ?>admin/index.php">Administration</a>
                    <a class="lien-espace" href="<?= $navEsc($navPrefix) ?>agent/index.php">Espace agent</a>
                <?php endif; ?>
                <form method="post" action="<?= $navEsc($navPrefix) ?>deconnexion.php" style="margin:0;">
                    <input type="hidden" name="csrf_token" value="<?= $navEsc($navCsrf) ?>">
                    <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
                </form>
            <?php endif; ?>
        </div>
    </details>

    <div class="navigation-liens">
        <a<?= $navPage === 'carte' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>index.php">Carte</a>
        <a<?= $navPage === 'centres' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>centres.php">Trouver un centre</a>
        <a<?= $navPage === 'alertes' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>alertes.php">Alertes</a>
        <a<?= $navPage === 'aide' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>aide.php">Aide</a>
    </div>

    <div class="compte">
        <?php if (!$navConnecte): ?>
            <a<?= $navPage === 'connexion' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>connexion.php">Connexion</a>
            <a<?= $navPage === 'inscription' ? ' class="actif"' : '' ?> href="<?= $navEsc($navPrefix) ?>inscription.php">Inscription</a>
        <?php else: ?>
            <?php if ($navRole === 'Enregistré'): ?>
                <a class="lien-espace<?= $navPage === 'mon-espace' ? ' actif' : '' ?>" href="<?= $navEsc($navPrefix) ?>compte/mon-espace.php">Mon espace</a>
            <?php elseif ($navRole === 'Agent'): ?>
                <?php if ($navAgentStatut === 'Actif'): ?>
                    <a class="lien-espace" href="<?= $navEsc($navPrefix) ?>agent/index.php">Espace agent</a>
                <?php else: ?>
                    <span>Compte suspendu</span>
                <?php endif; ?>
            <?php elseif ($navRole === 'Admin'): ?>
                <a class="lien-espace" href="<?= $navEsc($navPrefix) ?>admin/index.php">Administration</a>
                <a class="lien-espace" href="<?= $navEsc($navPrefix) ?>agent/index.php">Espace agent</a>
            <?php endif; ?>
            <form method="post" action="<?= $navEsc($navPrefix) ?>deconnexion.php" style="display:inline;margin:0;">
                <input type="hidden" name="csrf_token" value="<?= $navEsc($navCsrf) ?>">
                <button type="submit" style="background:none;border:0;color:inherit;font:inherit;cursor:pointer;padding:0;">Déconnexion</button>
            </form>
        <?php endif; ?>
    </div>
</nav>

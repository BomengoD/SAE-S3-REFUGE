<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();
if (!isset($_SESSION['user_id'])) {
    auth_page('Connexion requise', 'Veuillez vous connecter pour gérer votre espace.', 'connexion.html', 'Se connecter', 401);
}
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
    auth_page('Action refusée', 'Le formulaire a expiré. Rechargez la page puis réessayez.', 'index.html', 'Accueil', 403);
}
$userId = (int)$_SESSION['user_id'];
$operation = (string)($_POST['operation'] ?? '');
try {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_zones (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, name VARCHAR(50) NOT NULL, place VARCHAR(255) NOT NULL, radius INT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_needs (user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY, pmr TINYINT(1) NOT NULL DEFAULT 0, enf TINYINT(1) NOT NULL DEFAULT 0, ani TINYINT(1) NOT NULL DEFAULT 0, autre VARCHAR(200) NOT NULL DEFAULT '') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_favorites (user_id BIGINT UNSIGNED NOT NULL, center_id VARCHAR(64) NOT NULL, PRIMARY KEY (user_id, center_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } else {
        $pdo->exec('CREATE TABLE IF NOT EXISTS user_zones (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, name TEXT NOT NULL, place TEXT NOT NULL, radius INTEGER NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_needs (user_id INTEGER PRIMARY KEY, pmr INTEGER NOT NULL DEFAULT 0, enf INTEGER NOT NULL DEFAULT 0, ani INTEGER NOT NULL DEFAULT 0, autre TEXT NOT NULL DEFAULT '')");
        $pdo->exec('CREATE TABLE IF NOT EXISTS user_favorites (user_id INTEGER NOT NULL, center_id TEXT NOT NULL, PRIMARY KEY (user_id, center_id))');
    }

    if ($operation === 'zone_save') {
        $name = trim((string)($_POST['nom'] ?? ''));
        $place = trim((string)($_POST['lieu'] ?? ''));
        $radius = filter_var($_POST['rayon'] ?? null, FILTER_VALIDATE_INT);
        $zoneId = filter_var($_POST['zone_id'] ?? '', FILTER_VALIDATE_INT);
        if ($name === '' || strlen($name) > 50 || $place === '' || strlen($place) > 255 || $radius === false || $radius < 1 || $radius > 50) {
            auth_page('Zone invalide', 'Vérifiez le nom, le lieu et le rayon (1 à 50 km).', 'compte/zone-form.html', 'Corriger', 400);
        }
        if ($zoneId && $zoneId > 0) {
            $stmt = $pdo->prepare('UPDATE user_zones SET name = :name, place = :place, radius = :radius WHERE id = :id AND user_id = :user_id');
            $stmt->execute(['name' => $name, 'place' => $place, 'radius' => $radius, 'id' => $zoneId, 'user_id' => $userId]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO user_zones (user_id, name, place, radius) VALUES (:user_id, :name, :place, :radius)');
            $stmt->execute(['user_id' => $userId, 'name' => $name, 'place' => $place, 'radius' => $radius]);
        }
        header('Location: compte/zones.html', true, 303); exit;
    }
    if ($operation === 'zone_delete') {
        $zoneId = filter_var($_POST['zone_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$zoneId || $zoneId < 1) auth_page('Zone invalide', 'La zone demandée est invalide.', 'compte/zones.html', 'Retour', 400);
        $stmt = $pdo->prepare('DELETE FROM user_zones WHERE id = :id AND user_id = :user_id');
        $stmt->execute(['id' => $zoneId, 'user_id' => $userId]);
        header('Location: compte/zones.html', true, 303); exit;
    }
    if ($operation === 'save_needs') {
        $pmr = isset($_POST['pmr']) ? 1 : 0; $enf = isset($_POST['enf']) ? 1 : 0; $ani = isset($_POST['ani']) ? 1 : 0;
        $autre = trim((string)($_POST['autre'] ?? ''));
        if (strlen($autre) > 200) auth_page('Informations invalides', 'Le champ autres besoins est limité à 200 caractères.', 'compte/besoins.html', 'Corriger', 400);
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare('INSERT INTO user_needs (user_id, pmr, enf, ani, autre) VALUES (:user_id, :pmr, :enf, :ani, :autre) ON DUPLICATE KEY UPDATE pmr = VALUES(pmr), enf = VALUES(enf), ani = VALUES(ani), autre = VALUES(autre)');
        } else {
            $stmt = $pdo->prepare('INSERT INTO user_needs (user_id, pmr, enf, ani, autre) VALUES (:user_id, :pmr, :enf, :ani, :autre) ON CONFLICT(user_id) DO UPDATE SET pmr=excluded.pmr, enf=excluded.enf, ani=excluded.ani, autre=excluded.autre');
        }
        $stmt->execute(['user_id' => $userId, 'pmr' => $pmr, 'enf' => $enf, 'ani' => $ani, 'autre' => $autre]);
        header('Location: compte/besoins.html', true, 303); exit;
    }
    if ($operation === 'favorite_remove') {
        $centerId = trim((string)($_POST['center_id'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $centerId)) auth_page('Favori invalide', 'Le centre demandé est invalide.', 'compte/favoris.html', 'Retour', 400);
        $stmt = $pdo->prepare('DELETE FROM user_favorites WHERE user_id = :user_id AND center_id = :center_id');
        $stmt->execute(['user_id' => $userId, 'center_id' => $centerId]);
        header('Location: compte/favoris.html', true, 303); exit;
    }
    if ($operation === 'update_profile') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $current = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['mdp'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || $current === '' || strlen($current) > 4096) auth_page('Modification refusée', 'Vérifiez l’adresse e-mail et le mot de passe actuel.', 'compte/mon-compte.html', 'Retour', 400);
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]); $account = $stmt->fetch();
        if (!$account || !password_verify($current, $account['password_hash'])) auth_page('Modification refusée', 'Mot de passe actuel incorrect.', 'compte/mon-compte.html', 'Réessayer', 403);
        if ($newPassword !== '' && (strlen($newPassword) < 12 || strlen($newPassword) > 4096)) auth_page('Mot de passe invalide', 'Le nouveau mot de passe doit contenir au moins 12 caractères.', 'compte/mon-compte.html', 'Corriger', 400);
        try {
            if ($newPassword === '') { $stmt = $pdo->prepare('UPDATE users SET email = :email WHERE id = :id'); $stmt->execute(['email' => $email, 'id' => $userId]); }
            else { $stmt = $pdo->prepare('UPDATE users SET email = :email, password_hash = :hash WHERE id = :id'); $stmt->execute(['email' => $email, 'hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $userId]); }
        } catch (PDOException $e) { auth_page('Adresse indisponible', 'Cette adresse e-mail est déjà utilisée.', 'compte/mon-compte.html', 'Retour', 409); }
        $_SESSION['user_email'] = $email;
        header('Location: compte/mon-compte.html', true, 303); exit;
    }
    if ($operation === 'delete_account') {
        $current = (string)($_POST['current_password'] ?? '');
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1'); $stmt->execute(['id' => $userId]); $account = $stmt->fetch();
        if (!$account || $current === '' || !password_verify($current, $account['password_hash'])) auth_page('Suppression refusée', 'Mot de passe actuel incorrect.', 'compte/mon-compte.html', 'Réessayer', 403);
        $pdo->beginTransaction();
        foreach (['user_zones', 'user_needs', 'user_favorites'] as $table) { $stmt = $pdo->prepare("DELETE FROM {$table} WHERE user_id = :user_id"); $stmt->execute(['user_id' => $userId]); }
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id'); $stmt->execute(['id' => $userId]);
        $pdo->commit();
        $_SESSION = []; session_destroy();
        auth_page('Compte supprimé', 'Votre compte et les données associées ont été supprimés.', 'index.html', 'Accueil');
    }
    auth_page('Opération inconnue', 'Cette opération n’est pas disponible.', 'compte/mon-espace.html', 'Mon espace', 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    auth_page('Service indisponible', 'Impossible de traiter votre demande pour le moment.', 'compte/mon-espace.html', 'Mon espace', 500);
}

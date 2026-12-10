<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();

if (!isset($_SESSION['user_id'])) {
    auth_page('Connexion requise', 'Connectez-vous avant de réaliser cette action.', 'connexion.html', 'Se connecter', 401);
}
// La connexion actuelle ne renseigne pas le rôle. Si un rôle est présent en session,
// seules les valeurs administrateur sont autorisées.
if (isset($_SESSION['user_role']) && !in_array($_SESSION['user_role'], ['admin', 'administrateur'], true)) {
    auth_page('Accès refusé', 'Cette action est réservée aux administrateurs.', 'admin/admin-index.html', 'Retour', 403);
}
$token = (string)($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
    auth_page('Action refusée', 'Le formulaire a expiré. Rechargez la page puis réessayez.', 'admin/admin-index.html', 'Retour', 403);
}

function admin_fail(string $message, int $status = 422): never
{
    auth_page('Données invalides', $message, 'admin/admin-index.html', 'Retour', $status);
}

$action = (string)($_POST['action'] ?? '');
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
try {
    if ($action === 'create_agent') {
        $name = trim((string)($_POST['nom'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['mdp'] ?? '');
        $role = (string)($_POST['role'] ?? 'agent');
        $active = isset($_POST['actif']) ? 1 : 0;
        if ($name === '' || preg_match_all('/./us', $name) > 160) admin_fail('Le nom complet est obligatoire et limité à 160 caractères.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) admin_fail('Veuillez fournir une adresse e-mail valide.');
        if (strlen($password) < 12 || strlen($password) > 4096) admin_fail('Le mot de passe doit contenir au moins 12 caractères.');
        if (!in_array($role, ['agent', 'administrateur'], true)) admin_fail('Le rôle sélectionné est invalide.');

        // Preserve compatibility with auth_core.php's users table while adding admin-managed metadata.
        if ($driver === 'mysql') {
            $columns = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
            $types = ['display_name' => "VARCHAR(160) NOT NULL DEFAULT ''", 'role' => "VARCHAR(32) NOT NULL DEFAULT 'agent'", 'is_active' => 'TINYINT(1) NOT NULL DEFAULT 1'];
            foreach ($types as $column => $type) {
                if (!in_array($column, $columns, true)) $pdo->exec("ALTER TABLE users ADD COLUMN {$column} {$type}");
            }
        } else {
            $columns = $pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_COLUMN, 1);
            $types = ['display_name' => "TEXT NOT NULL DEFAULT ''", 'role' => "TEXT NOT NULL DEFAULT 'agent'", 'is_active' => 'INTEGER NOT NULL DEFAULT 1'];
            foreach ($types as $column => $type) {
                if (!in_array($column, $columns, true)) $pdo->exec("ALTER TABLE users ADD COLUMN {$column} {$type}");
            }
        }
        $stmt = $pdo->prepare('INSERT INTO users (email, password_hash, display_name, role, is_active) VALUES (:email, :hash, :name, :role, :active)');
        $stmt->execute([
            'email' => $email,
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'name' => $name,
            'role' => $role,
            'active' => $active,
        ]);
        header('Location: admin/admin-index.html', true, 303);
        exit;
    }

    if ($action === 'save_settings') {
        $threshold = filter_var($_POST['seuil'] ?? null, FILTER_VALIDATE_INT);
        $sessionMinutes = filter_var($_POST['sess'] ?? null, FILTER_VALIDATE_INT);
        $exerciseLabel = trim((string)($_POST['exo'] ?? ''));
        if ($threshold === false || $threshold < 1 || $threshold > 8760) admin_fail('Le seuil doit être compris entre 1 et 8760 heures.');
        if ($sessionMinutes === false || $sessionMinutes < 5 || $sessionMinutes > 1440) admin_fail('La durée de session doit être comprise entre 5 et 1440 minutes.');
        if ($exerciseLabel === '' || preg_match_all('/./us', $exerciseLabel) > 100) admin_fail('Le libellé d’exercice est obligatoire et limité à 100 caractères.');
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS admin_settings (setting_key VARCHAR(64) NOT NULL PRIMARY KEY, setting_value TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $stmt = $pdo->prepare('INSERT INTO admin_settings (setting_key, setting_value) VALUES (:key, :value) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        } else {
            $pdo->exec('CREATE TABLE IF NOT EXISTS admin_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');
            $stmt = $pdo->prepare('INSERT INTO admin_settings (setting_key, setting_value) VALUES (:key, :value) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
        }
        foreach (['seuil' => (string)$threshold, 'sess' => (string)$sessionMinutes, 'exo' => $exerciseLabel] as $key => $value) {
            $stmt->execute(['key' => $key, 'value' => $value]);
        }
        header('Location: admin/parametres.html', true, 303);
        exit;
    }
    admin_fail('Cette action n’est pas reconnue.', 400);
} catch (PDOException $e) {
    if ($action === 'create_agent' && ($e->getCode() === '23000' || str_contains(strtolower($e->getMessage()), 'unique'))) {
        auth_page('Création impossible', 'Un compte existe déjà pour cette adresse e-mail.', 'admin/agent-form.html', 'Réessayer', 409);
    }
    auth_page('Enregistrement impossible', 'La base de données a refusé l’opération. Vérifiez les données et réessayez.', 'admin/admin-index.html', 'Retour', 500);
}

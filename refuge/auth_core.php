<?php
declare(strict_types=1);

// Configuration MySQL / MariaDB (portable vers PostgreSQL via REFUGE_DB_DSN).
// En production, définissez REFUGE_DB_DSN, REFUGE_DB_USER et REFUGE_DB_PASS.
// Valeurs par défaut : XAMPP / Laragon en local (base "refuge", utilisateur "root", sans mot de passe).
$dsn = getenv('REFUGE_DB_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=refuge;charset=utf8mb4';

$envUser = getenv('REFUGE_DB_USER');
$user = ($envUser === false) ? 'root' : $envUser;

$envPass = getenv('REFUGE_DB_PASS');
$pass = ($envPass === false) ? '' : $envPass;

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$isJsonRequest = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
    || str_starts_with($scriptName, 'api/')
    || str_contains($scriptName, '/api/')
    || basename($scriptName) === 'etat.php';

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    error_log('auth_core.php (connexion BDD) : ' . $e->getMessage());
    http_response_code(500);
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['erreur' => 'Service indisponible. Vérifiez la configuration de la base de données.']));
    }
    exit('Service indisponible. Vérifiez la configuration de la base de données.');
}

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function auth_page(string $title, string $message, string $link, string $linkText, int $status = 200): never
{
    http_response_code($status);
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeLink = htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeLinkText = htmlspecialchars($linkText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . $safeTitle . '</title><main><h1>' . $safeTitle . '</h1><p>' . $safeMessage . '</p><a href="' . $safeLink . '">' . $safeLinkText . '</a></main></html>';
    exit;
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        auth_page('Méthode non autorisée', 'Cette opération nécessite une soumission de formulaire.', 'index.html', 'Accueil', 405);
    }
}

function app_prefix(): string
{
    $root = realpath(__DIR__);
    $scriptDir = isset($_SERVER['SCRIPT_FILENAME'])
        ? realpath(dirname((string)$_SERVER['SCRIPT_FILENAME']))
        : false;
    if ($root === false || $scriptDir === false || $root === $scriptDir) {
        return '';
    }
    $rootNorm = str_replace('\\', '/', rtrim($root, '/\\')) . '/';
    $scriptNorm = str_replace('\\', '/', rtrim($scriptDir, '/\\')) . '/';
    if (str_starts_with(strtolower($scriptNorm), strtolower($rootNorm))) {
        $rel = trim(substr($scriptNorm, strlen($rootNorm)), '/');
        if ($rel === '') {
            return '';
        }
        return str_repeat('../', substr_count($rel, '/') + 1);
    }
    return '';
}

function page_accueil_pour_role(?string $role, ?string $affiliatedStatus = null): string
{
    $cible = match ($role) {
        'Enregistré' => 'compte/mon-espace.php',
        'Agent'      => ($affiliatedStatus === 'Actif') ? 'agent/index.php' : 'index.html',
        'Admin'      => 'admin/index.php',
        default      => 'index.html',
    };

    if ($cible !== 'index.html' && !is_file(__DIR__ . '/' . $cible)) {
        return 'index.html';
    }

    return $cible;
}

function require_role(array $rolesAutorises, bool $exigerAgentActif = true): void
{
    $prefix = app_prefix();

    if (!isset($_SESSION['user_id'], $_SESSION['user_role'])) {
        header('Location: ' . $prefix . 'connexion.html');
        exit;
    }

    $role = (string)$_SESSION['user_role'];
    $statutAgent = is_string($_SESSION['affiliated_status'] ?? null)
        ? $_SESSION['affiliated_status']
        : null;

    if (!in_array($role, $rolesAutorises, true)) {
        $retour = page_accueil_pour_role($role, $statutAgent);
        $libelle = ($retour === 'index.html') ? 'Retour à l’accueil' : 'Retourner à mon espace';
        auth_page(
            'Accès refusé',
            'Vous n’avez pas les droits nécessaires pour accéder à cette page.',
            $prefix . $retour,
            $libelle,
            403
        );
    }

    if ($exigerAgentActif && $role === 'Agent' && $statutAgent !== 'Actif') {
        auth_page(
            'Accès suspendu',
            'Votre habilitation agent est actuellement suspendue.',
            $prefix . 'index.html',
            'Retour à l’accueil',
            403
        );
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf(string $lienRetour = 'index.html'): void
{
    $token = (string)($_POST['csrf_token'] ?? '');
    if (empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $token)) {
        auth_page(
            'Action refusée',
            'Le formulaire a expiré. Rechargez la page puis réessayez.',
            $lienRetour,
            'Retour',
            403
        );
    }
}


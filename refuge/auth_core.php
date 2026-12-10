<?php
declare(strict_types=1);

// Shared, minimal account handling for the static registration/login pages.
// Override REFUGE_DB_DSN (and optionally REFUGE_DB_USER/REFUGE_DB_PASS) in production.
$defaultDb = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'refuge-' . substr(hash('sha256', __DIR__), 0, 16) . '.sqlite';
$dsn = getenv('REFUGE_DB_DSN') ?: 'sqlite:' . $defaultDb;
$user = getenv('REFUGE_DB_USER') ?: null;
$pass = getenv('REFUGE_DB_PASS') ?: null;

try {
    if (str_starts_with($dsn, 'sqlite:')) {
        umask(0077);
        $directory = dirname(substr($dsn, 7));
        if ($directory !== '.' && !is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
    }
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (str_starts_with($dsn, 'sqlite:')) {
        @chmod(substr($dsn, 7), 0600);
    }
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $pdo->exec('CREATE TABLE IF NOT EXISTS users (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } else {
        $pdo->exec('CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
    }
} catch (Throwable $e) {
    http_response_code(500);
    exit('Service indisponible. Vérifiez la configuration de la base de données.');
}

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();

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

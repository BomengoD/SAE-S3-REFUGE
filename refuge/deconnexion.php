<?php
declare(strict_types=1);
require __DIR__ . '/auth_core.php';
require_post();

$_SESSION = [];
session_destroy();
header('Location: index.html');
exit;

?>

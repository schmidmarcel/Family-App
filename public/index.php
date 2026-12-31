<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('familie');
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '2592000');
$sessionDir = ROOT . '/storage/sessions';
if (is_dir($sessionDir) || mkdir($sessionDir, 0700, true)) session_save_path($sessionDir);
session_set_cookie_params(['lifetime' => 2592000, 'path' => '/', 'httponly' => true, 'secure' => $https, 'samesite' => 'Lax']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Leeres $_POST bei POST = Upload grösser als post_max_size
    if (!$_POST) { flash('Die Datei ist zu gross.'); redirect('rezepte'); }
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Ungültige Anfrage, Seite neu laden.'); }
}

require ROOT . '/modules/konto.php';
require ROOT . '/modules/unterhalt.php';
require ROOT . '/modules/rezepte.php';

$routes = [
    'login' => 'page_login', 'setup' => 'page_setup', 'konto' => 'page_konto',
    'unterhalt' => 'page_unterhalt', 'unterhalt_edit' => 'page_unterhalt_edit',
    'rezepte' => 'page_rezepte', 'rezepte_view' => 'page_rezepte_view', 'rezepte_edit' => 'page_rezepte_edit', 'rezepte_bild' => 'page_rezepte_bild',
];
$page = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'unterhalt';

if (!(int)q('SELECT COUNT(*) FROM users')->fetchColumn()) $page = 'setup';
elseif (!user()) $page = 'login';

if (!isset($routes[$page])) { http_response_code(404); layout('Nicht gefunden', ''); exit; }
$routes[$page]();

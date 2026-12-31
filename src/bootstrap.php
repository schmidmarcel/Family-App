<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';
date_default_timezone_set('Europe/Zurich');

if (!is_file(ROOT . '/config.php')) {
    http_response_code(503);
    exit('config.php fehlt: config.example.php kopieren und ausfüllen.');
}
$config = require ROOT . '/config.php';

function config(string $key): string { global $config; return (string)($config[$key] ?? ''); }

require ROOT . '/src/db.php';
require ROOT . '/src/helpers.php';
migrate();

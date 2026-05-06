<?php

declare(strict_types=1);

/**
 * Windows / IDE shells often export DB_* (e.g. DB_CONNECTION=sqlite). Laravel keeps existing env vars and
 * skips those keys from .env, which can point php artisan serve at an empty SQLite DB while .env uses Postgres.
 *
 * When APP_ENV in .env is "local", drop inherited DB_* if DB_CONNECTION differs from .env so Dotenv can apply .env.
 */
$envPath = dirname(__DIR__).DIRECTORY_SEPARATOR.'.env';
if (! is_readable($envPath)) {
    return;
}

$content = file_get_contents($envPath);
if ($content === false) {
    return;
}

if (! preg_match('/^APP_ENV\s*=\s*(.+)$/m', $content, $em)) {
    return;
}

$appEnv = strtolower(trim(trim($em[1]), " \t\r\n\"'"));
if ($appEnv !== 'local') {
    return;
}

if (! preg_match('/^DB_CONNECTION\s*=\s*(.+)$/m', $content, $dm)) {
    return;
}

$wantedDb = strtolower(trim(trim($dm[1]), " \t\r\n\"'"));

$current = getenv('DB_CONNECTION');
if ($current === false && isset($_SERVER['DB_CONNECTION'])) {
    $current = (string) $_SERVER['DB_CONNECTION'];
}
if ($current === false && isset($_ENV['DB_CONNECTION'])) {
    $current = (string) $_ENV['DB_CONNECTION'];
}
if ($current === false) {
    $current = '';
}
$current = strtolower(trim($current));

if ($current === '' || $current === $wantedDb) {
    return;
}

foreach ([
    'DB_CONNECTION',
    'DB_HOST',
    'DB_PORT',
    'DB_DATABASE',
    'DB_USERNAME',
    'DB_PASSWORD',
    'DB_SOCKET',
    'DB_URL',
] as $key) {
    putenv($key);
    unset($_ENV[$key], $_SERVER[$key]);
}

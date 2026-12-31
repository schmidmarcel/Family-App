<?php
declare(strict_types=1);

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host=' . config('db_host') . ';dbname=' . config('db_name') . ';charset=utf8mb4',
            config('db_user'), config('db_pass'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

// Neue Änderungen am Schema IMMER hinten als neue Nummer anfügen, nie bestehende ändern.
function migrate(): void {
    $migrations = require ROOT . '/src/migrations.php';
    db()->exec('CREATE TABLE IF NOT EXISTS schema_version (version INT PRIMARY KEY) ENGINE=InnoDB');
    $current = (int)q('SELECT COALESCE(MAX(version),0) FROM schema_version')->fetchColumn();
    if ($current >= max(array_keys($migrations))) return;
    if (!q("SELECT GET_LOCK('familyapp_migrate', 10)")->fetchColumn()) return;
    $current = (int)q('SELECT COALESCE(MAX(version),0) FROM schema_version')->fetchColumn();
    foreach ($migrations as $version => $statements) {
        if ($version <= $current) continue;
        foreach ($statements as $sql) db()->exec($sql);
        q('INSERT INTO schema_version (version) VALUES (?)', [$version]);
    }
    q("SELECT RELEASE_LOCK('familyapp_migrate')");
}

<?php

declare(strict_types=1);

/*
 * Shared bootstrap for the performance scripts (seeder + EXPLAIN). Returns a
 * PDO connection to the PostgreSQL database configured in .env (DATABASE_URL).
 *
 * These scripts run inside the PHP container:
 *   docker compose exec php php bin/seed_performance_data.php
 *   docker compose exec php php bin/explain_metrics.php
 */

function perf_pdo(): PDO
{
    $url = 'postgresql://symfony:symfony@db:5432/symfony';

    $envFile = __DIR__.'/../.env';
    if (is_file($envFile)) {
        $contents = (string) file_get_contents($envFile);
        if (1 === preg_match('/^DATABASE_URL="?([^"\r\n]+)"?/m', $contents, $matches)) {
            $url = $matches[1];
        }
    }

    $parts = parse_url($url);
    $host = $parts['host'] ?? 'db';
    $port = $parts['port'] ?? 5432;
    $db = ltrim((string) ($parts['path'] ?? 'symfony'), '/');
    $user = $parts['user'] ?? 'symfony';
    $pass = $parts['pass'] ?? 'symfony';

    return new PDO(
        sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $db),
        (string) $user,
        (string) $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

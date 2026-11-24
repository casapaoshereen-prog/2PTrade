<?php
/**
 * 2PTrade database connection.
 *
 * bootstrap.php loads .env into $_ENV even when putenv() is disabled (common
 * on shared hosting), so config/database.php must go through it instead of
 * reading getenv() directly.
 */

require_once __DIR__ . '/bootstrap.php';

$host = env_value('DB_HOST', 'localhost');
$port = env_value('DB_PORT', '3306');
$dbname = env_value('DB_NAME', '2ptrade_db');
$dbUsername = env_value('DB_USER', 'root');
$dbPassword = env_value('DB_PASS', 'root');
$charset = env_value('DB_CHARSET', 'utf8mb4');

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}",
        $dbUsername,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log('2PTrade database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to connect to the database. Please try again later.');
}

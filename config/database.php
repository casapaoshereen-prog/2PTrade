<?php

require_once __DIR__ . '/bootstrap.php';

$host = env_value('DB_HOST', 'localhost');
$port = env_value('DB_PORT', '3306');
$dbname = env_value('DB_NAME', '2ptrade_db');
$dbUsername = env_value('DB_USER', 'root');
$dbPassword = env_value('DB_PASS', 'root');
$charset = env_value('DB_CHARSET', 'utf8mb4');
$sslCa = env_value('DB_SSL_CA', '');

try {
    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    // Enable SSL when a CA certificate path is configured.
    if ($sslCa !== '') {
        if (!defined('PDO::MYSQL_ATTR_SSL_CA')) {
            throw new RuntimeException(
                'PDO MySQL SSL support is not available.'
            );
        }

        $pdoOptions[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;

        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $pdoOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    }

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}",
        $dbUsername,
        $dbPassword,
        $pdoOptions
    );

} catch (PDOException $e) {
    error_log('2PTrade database connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to connect to the database. Please try again later.');

} catch (RuntimeException $e) {
    error_log('2PTrade database configuration error: ' . $e->getMessage());
    http_response_code(500);
    exit('Database configuration error. Please contact the administrator.');
}

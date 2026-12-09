<?php
/**
 * BagHub Database Configuration Template
 *
 * Copy this file to config/database.php and update with your local MySQL credentials.
 * config/database.php is excluded via .gitignore so credentials are never committed.
 */

declare(strict_types=1);

if (!defined('DB_HOST')) {
    define('DB_HOST', '127.0.0.1');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'baghub_db');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'YOUR_DB_USERNAME');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', 'YOUR_DB_PASSWORD');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

/**
 * Returns a shared PDO connection to baghub_db.
 *
 * @throws RuntimeException When the connection cannot be established.
 */
function getDbConnection(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $connection = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $connection;
    } catch (PDOException $e) {
        error_log('[BagHub DB Error] ' . $e->getMessage());
        throw new RuntimeException('Database connection failed. Please check your database configuration.');
    }
}

$pdo = null;
$dbConnectionError = null;

try {
    $pdo = getDbConnection();
} catch (RuntimeException $e) {
    $dbConnectionError = $e->getMessage();
}

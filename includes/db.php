<?php
// Koneksi PDO (UTF8MB4, ERRMODE_EXCEPTION)

require_once __DIR__ . '/helpers.php';
if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} else {
    require_once __DIR__ . '/config.php.example';
}

function get_pdo() {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host    = defined('DB_HOST') ? DB_HOST : '127.0.0.1';
    $port    = defined('DB_PORT') ? (int)DB_PORT : 3306;
    $db      = defined('DB_NAME') ? DB_NAME : 'keuku';
    $user    = defined('DB_USER') ? DB_USER : 'root';
    $pass    = defined('DB_PASS') ? DB_PASS : '';
    $charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';

    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
    } catch (PDOException $e) {
        if (defined('APP_DEBUG') && APP_DEBUG) {
            die('DB Connection failed: ' . e($e->getMessage()));
        }
        die('Terjadi kesalahan pada koneksi database.');
    }

    return $pdo;
}

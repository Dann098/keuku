<?php
// Helper utilitas umum (procedural, tanpa class)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pastikan config terbaca lebih awal (require_once aman dipanggil berkali-kali)
$configFile  = __DIR__ . '/config.php';
$exampleFile = __DIR__ . '/config.php.example';
if (file_exists($configFile)) {
    require_once $configFile;
} elseif (file_exists($exampleFile)) {
    require_once $exampleFile;
}

// Timezone default
date_default_timezone_set('Asia/Jakarta');

// Error reporting mengikuti APP_DEBUG
if (defined('APP_DEBUG') && APP_DEBUG) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(0);
}

/**
 * Escape HTML (mencegah XSS)
 */
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Format rupiah (tanpa desimal)
 */
function rupiah($num) {
    $num = is_numeric($num) ? (float)$num : 0;
    return 'Rp ' . number_format($num, 0, ',', '.');
}

/**
 * Tanggal hari ini (YYYY-MM-DD)
 */
function today_id() {
    return date('Y-m-d');
}

/**
 * Ambil input dari POST/GET
 */
function input($key, $default = '') {
    if (array_key_exists($key, $_POST)) {
        return is_string($_POST[$key]) ? trim($_POST[$key]) : $_POST[$key];
    }
    if (array_key_exists($key, $_GET)) {
        return is_string($_GET[$key]) ? trim($_GET[$key]) : $_GET[$key];
    }
    return $default;
}

/**
 * Redirect dan stop eksekusi
 */
function redirect($url) {
    header('Location: ' . $url);
    exit;
}

/**
 * Flash message sekali pakai
 */
function flash_set($key, $val) {
    $_SESSION['_flash'][$key] = $val;
}

function flash_get($key) {
    if (!empty($_SESSION['_flash'][$key])) {
        $val = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $val;
    }
    return null;
}

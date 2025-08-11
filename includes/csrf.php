<?php
// Proteksi CSRF sederhana

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';

/**
 * Pastikan token CSRF ada di session
 */
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Field hidden untuk disisipkan di <form>
 */
function csrf_field() {
    $token = generate_csrf_token();
    return '<input type="hidden" name="_token" value="' . e($token) . '">';
}

/**
 * Validasi CSRF untuk permintaan POST
 * Panggil fungsi ini saat memproses form POST
 */
function check_csrf_token() {
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return; // hanya validasi pada POST
    }
    $token = $_POST['_token'] ?? '';
    $sess  = $_SESSION['csrf_token'] ?? '';
    if (!$token || !$sess || !hash_equals($sess, $token)) {
        http_response_code(400);
        die('CSRF token tidak valid.');
    }
}

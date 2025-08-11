<?php
// Autentikasi procedural (tanpa class)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';

/**
 * Cek status login
 */
function is_logged_in() {
    return !empty($_SESSION['user']) && is_array($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

/**
 * Ambil user saat ini dari session
 * @return array|null
 */
function current_user() {
    return is_logged_in() ? $_SESSION['user'] : null;
}

/**
 * Set session login untuk user yang sudah diverifikasi
 * @param array $user_assoc (id, name, email, role)
 */
function login_user($user_assoc) {
    $u = [
        'id'    => isset($user_assoc['id']) ? (int)$user_assoc['id'] : null,
        'name'  => $user_assoc['name']  ?? '',
        'email' => $user_assoc['email'] ?? '',
        'role'  => $user_assoc['role']  ?? 'user',
    ];
    session_regenerate_id(true);
    $_SESSION['user'] = $u;
}

/**
 * Logout dan bersihkan session user
 */
function logout_user() {
    unset($_SESSION['user']);
    // Biarkan flash tetap ada
    $flash = $_SESSION['_flash'] ?? null;
    $_SESSION = [];
    if ($flash !== null) {
        $_SESSION['_flash'] = $flash;
    }
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_regenerate_id(true);
}

/**
 * Coba login berdasarkan email & password (password_hash BCRYPT)
 * @return bool
 */
function login_attempt($email, $password) {
    $email = trim((string)$email);
    if ($email === '' || $password === '') {
        return false;
    }

    $pdo = get_pdo();
    $stmt = $pdo->prepare("SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        return false;
    }

    if (!password_verify($password, $user['password_hash'])) {
        return false;
    }

    login_user([
        'id'    => $user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'] ?? 'user',
    ]);

    return true;
}

/**
 * Wajib login untuk mengakses halaman
 * Redirect ke login.php bila belum login
 */
function require_login() {
    if (!is_logged_in()) {
        $next = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'index.php';
        flash_set('error', 'Silakan login untuk melanjutkan.');
        redirect('login.php?next=' . urlencode($next));
    }
}

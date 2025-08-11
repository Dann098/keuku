<?php
// Proses register (procedural + CSRF + validasi)
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';

// Jika pendaftaran dimatikan
if (defined('ALLOW_REGISTER') && !ALLOW_REGISTER) {
    $title = 'Register Ditutup';
    require_once __DIR__ . '/includes/header.php';
    echo '<div class="alert alert-warning">Pendaftaran pengguna baru sedang dinonaktifkan.</div>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf_token();

    $name     = trim((string)input('name'));
    $email    = trim((string)input('email'));
    $password = (string)input('password');

    // Validasi sederhana
    $errors = [];
    if ($name === '') {
        $errors[] = 'Nama wajib diisi.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Password minimal 8 karakter dan mengandung huruf serta angka.';
    }

    if (!$errors) {
        try {
            $pdo = get_pdo();

            // Cek email unik
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = 'Email sudah terdaftar.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())");
                $stmt->execute([$name, $email, $hash]);

                flash_set('success', 'Registrasi berhasil. Silakan login.');
                redirect('login.php');
            }
        } catch (Exception $e) {
            $errors[] = defined('APP_DEBUG') && APP_DEBUG
                ? ('Gagal mendaftar: ' . $e->getMessage())
                : 'Terjadi kesalahan. Coba lagi.';
        }
    }

    if ($errors) {
        flash_set('error', implode(' ', $errors));
        redirect('register.php');
    }
}

$title = 'Register';
require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-6">
    <h1 class="h3 mb-3">Register</h1>
    <form method="post" action="register.php" novalidate>
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label">Nama</label>
        <input name="name" type="text" class="form-control" required value="<?= e(input('name', '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label">Email</label>
        <input name="email" type="email" class="form-control" required value="<?= e(input('email', '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label">Password</label>
        <input name="password" type="password" class="form-control" required minlength="8" placeholder="Min 8 karakter, huruf & angka">
      </div>
      <div class="d-grid">
        <button type="submit" class="btn btn-success">Daftar</button>
      </div>
    </form>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
// Proses login (procedural + CSRF)
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('index.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf_token();

    $email    = trim((string)input('email'));
    $password = (string)input('password');
    $next     = input('next', 'index.php');

    if ($email === '' || $password === '') {
        flash_set('error', 'Email dan password wajib diisi.');
        redirect('login.php?next=' . urlencode($next));
    }

    if (login_attempt($email, $password)) {
        flash_set('success', 'Berhasil login.');
        redirect($next);
    } else {
        flash_set('error', 'Email atau password salah.');
        redirect('login.php?next=' . urlencode($next));
    }
}

$title = 'Login';
$next = input('next', 'index.php');
require_once __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-md-5">
    <h1 class="h3 mb-3">Login</h1>
    <form method="post" action="login.php">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <div class="mb-3">
        <label class="form-label">Email</label>
        <input name="email" type="email" class="form-control" required value="<?= e(input('email', '')) ?>">
      </div>
      <div class="mb-3">
        <label class="form-label">Password</label>
        <input name="password" type="password" class="form-control" required>
      </div>
      <div class="d-grid">
        <button type="submit" class="btn btn-primary">Masuk</button>
      </div>
    </form>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

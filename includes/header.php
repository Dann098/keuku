<?php
// Header + navbar

// Muat config (fallback ke example bila belum ada)
if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} else {
    require_once __DIR__ . '/config.php.example';
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auth.php';

// Siapkan token CSRF
generate_csrf_token();

$title = isset($title) ? $title : (defined('APP_NAME') ? APP_NAME : 'KeuKu');
$active = basename($_SERVER['PHP_SELF'] ?? '');
$user = current_user();

function nav_active($file, $activeFile) {
    return $file === $activeFile ? ' active' : '';
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Optional: custom CSS -->
  <link href="assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
  <div class="container">
    <a class="navbar-brand" href="index.php"><?= e(defined('APP_NAME') ? APP_NAME : 'KeuKu') ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div id="mainNav" class="collapse navbar-collapse">
      <ul class="navbar-nav me-auto">
        <?php if (is_logged_in()): ?>
          <li class="nav-item"><a class="nav-link<?= nav_active('index.php', $active) ?>" href="index.php">Dashboard</a></li>
          <li class="nav-item"><a class="nav-link<?= nav_active('transactions.php', $active) ?>" href="transactions.php">Transaksi</a></li>
          <li class="nav-item"><a class="nav-link<?= nav_active('transfer.php', $active) ?>" href="transfer.php">Transfer</a></li>
          <li class="nav-item"><a class="nav-link<?= nav_active('wallets.php', $active) ?>" href="wallets.php">Dompet</a></li>
          <li class="nav-item"><a class="nav-link<?= nav_active('report_monthly.php', $active) ?>" href="report_monthly.php">Laporan</a></li>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav ms-auto">
        <?php if (is_logged_in()): ?>
          <li class="nav-item">
            <span class="navbar-text me-2">Halo, <?= e($user['name'] ?? 'Pengguna') ?></span>
          </li>
          <li class="nav-item"><a class="nav-link<?= nav_active('logout.php', $active) ?>" href="logout.php">Logout</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link<?= nav_active('login.php', $active) ?>" href="login.php">Login</a></li>
          <?php if (defined('ALLOW_REGISTER') && ALLOW_REGISTER): ?>
          <li class="nav-item"><a class="nav-link<?= nav_active('register.php', $active) ?>" href="register.php">Register</a></li>
          <?php endif; ?>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<div class="container mb-4">
  <?php if ($msg = flash_get('success')): ?>
    <div class="alert alert-success"><?= e($msg) ?></div>
  <?php endif; ?>
  <?php if ($msg = flash_get('error')): ?>
    <div class="alert alert-danger"><?= e($msg) ?></div>
  <?php endif; ?>

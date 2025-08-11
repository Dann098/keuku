<?php
// Logout (tanpa output HTML sebelum redirect)
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

logout_user();
flash_set('success', 'Anda telah keluar.');
redirect('login.php');

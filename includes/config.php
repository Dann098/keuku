<?php
// Konfigurasi dasar aplikasi KeuKu (salinan dari example).
// Ubah nilai sesuai lingkungan Anda.

// Database
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'keuku');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// App
define('APP_ENV', 'local');        // local | production
define('APP_DEBUG', true);         // set false di produksi
define('ALLOW_REGISTER', true);    // izinkan halaman register
define('PDF_ENGINE', 'dompdf');    // opsional, untuk cetak PDF
define('APP_NAME', 'KeuKu');

KeuKu — Aplikasi Pencatatan Keuangan (PHP procedural, tanpa framework)

PRASYARAT
- Apache + PHP 8.2 (atau lebih baru)
- Ekstensi: PDO MySQL
- MySQL/MariaDB
- (Opsional) Dompdf untuk ekspor PDF laporan

STRUKTUR SINGKAT
htdocs/
  keuku/
    includes/ (config, helper, koneksi, auth, csrf, header/footer)
    assets/ (css/js)
    sql/ (migrate.sql, seed.sql)
    storage/reports/ (output PDF)
    storage/logs/
    *.php (halaman aplikasi)

SETUP DATABASE
1) Buat database dan tabel:
   mysql -u root -p < sql/migrate.sql

2) (Opsional) Seed contoh data:
   mysql -u root -p < sql/seed.sql

KONFIGURASI APLIKASI
1) Salin `includes/config.php.example` menjadi `includes/config.php`
   atau gunakan `includes/config.php` yang sudah disediakan, lalu sesuaikan:
   - DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS
   - APP_ENV, APP_DEBUG, ALLOW_REGISTER, APP_NAME
2) Pastikan folder `storage/reports` bisa ditulis oleh PHP (permissions sesuai OS).

MENJALANKAN
- Letakkan folder `keuku` di htdocs.
- Buka di browser: http://localhost/keuku
- Jika ALLOW_REGISTER=true, Anda bisa daftar akun baru.
  Atau gunakan kredensial demo di bawah.

KREDENSIAL DEMO (dari seed.sql)
- Email: admin@example.com
- Password: Admin123!

DOMPDF (OPSIONAL)
- Untuk ekspor PDF laporan bulanan:
  1) Unduh paket Dompdf (ZIP) dari repositori resmi.
  2) Ekstrak ke: `keuku/libs/dompdf/`
     sehingga file autoloader tersedia di:
     `keuku/libs/dompdf/autoload.inc.php`
  3) Buka menu Laporan Bulanan dan klik Generate.
     Jika Dompdf terdeteksi, file PDF akan dibuat di `storage/reports/`
     lalu otomatis ditawarkan untuk diunduh.
  4) Jika Dompdf tidak ada, aplikasi menampilkan HTML report dengan tombol "Print to PDF".

KEAMANAN
- Semua form POST menggunakan CSRF token (lihat includes/csrf.php).
- Semua output HTML di-escape via helper `e()` (lihat includes/helpers.php).

LISENSI
- Contoh proyek edukasi; gunakan sesuai kebutuhan.

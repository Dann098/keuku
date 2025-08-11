-- Seed contoh KeuKu
USE keuku;

SET time_zone = '+07:00';

-- 1) Admin user
-- Hash BCRYPT untuk password "Admin123!" (contoh, cost=10)
-- Dihasilkan via password_hash di PHP (format $2y$)
SET @admin_name  := 'Admin';
SET @admin_email := 'admin@example.com';
SET @admin_hash  := '$2y$10$.iD55HNFk8tfXCj4CIAkBeyUgmepwn9g/1u1s/skJjQMIqfOWldRC';

INSERT INTO users (name, email, password_hash, role, created_at, updated_at)
VALUES (@admin_name, @admin_email, @admin_hash, 'admin', NOW(), NOW());

SET @admin_id := LAST_INSERT_ID();

-- 2) Dompet default untuk admin
INSERT INTO wallets (user_id, name, initial_balance, created_at, updated_at) VALUES
(@admin_id, 'DANA',       0.00, NOW(), NOW()),
(@admin_id, 'ShopeePay',  0.00, NOW(), NOW()),
(@admin_id, 'GoPay',      0.00, NOW(), NOW());

-- Ambil id dompet
SET @dana_id      := (SELECT id FROM wallets WHERE user_id=@admin_id AND name='DANA' LIMIT 1);
SET @shopee_id    := (SELECT id FROM wallets WHERE user_id=@admin_id AND name='ShopeePay' LIMIT 1);
SET @gopay_id     := (SELECT id FROM wallets WHERE user_id=@admin_id AND name='GoPay' LIMIT 1);

-- 3) Transaksi contoh bulan berjalan
SET @first_day := DATE_FORMAT(CURDATE(), '%Y-%m-01');

-- Gaji (income) ke DANA pada hari pertama
INSERT INTO transactions (user_id, wallet_id, type, amount, date, note, transfer_group_id, created_at, updated_at)
VALUES
(@admin_id, @dana_id, 'income', 5000000.00, @first_day, 'Gaji bulanan', NULL, NOW(), NOW());

-- Belanja harian (expense) dari DANA, tgl 5
INSERT INTO transactions (user_id, wallet_id, type, amount, date, note, transfer_group_id, created_at, updated_at)
VALUES
(@admin_id, @dana_id, 'expense', 250000.00, DATE_ADD(@first_day, INTERVAL 4 DAY), 'Belanja harian', NULL, NOW(), NOW());

-- Transport (expense) dari GoPay, tgl 6
INSERT INTO transactions (user_id, wallet_id, type, amount, date, note, transfer_group_id, created_at, updated_at)
VALUES
(@admin_id, @gopay_id, 'expense', 50000.00, DATE_ADD(@first_day, INTERVAL 5 DAY), 'Transport', NULL, NOW(), NOW());

-- Cashback (income) ke ShopeePay, tgl 10
INSERT INTO transactions (user_id, wallet_id, type, amount, date, note, transfer_group_id, created_at, updated_at)
VALUES
(@admin_id, @shopee_id, 'income', 10000.00, DATE_ADD(@first_day, INTERVAL 9 DAY), 'Cashback', NULL, NOW(), NOW());

-- Contoh transfer: pindah 100.000 dari DANA ke GoPay (2 baris: expense & income) pada tgl 12
SET @tg := UUID();
INSERT INTO transactions (user_id, wallet_id, type, amount, date, note, transfer_group_id, created_at, updated_at) VALUES
(@admin_id, @dana_id,  'expense', 100000.00, DATE_ADD(@first_day, INTERVAL 11 DAY), 'Transfer ke GoPay', @tg, NOW(), NOW()),
(@admin_id, @gopay_id, 'income',  100000.00, DATE_ADD(@first_day, INTERVAL 11 DAY), 'Transfer dari DANA', @tg, NOW(), NOW());

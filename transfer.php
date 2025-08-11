<?php
// Transfer antar dompet (procedural)
// - Validasi: sumber ≠ tujuan, jumlah > 0, wallet harus milik user
// - Cegah saldo minus: cek saldo dompet sumber per tanggal transfer
// - Simpan sebagai 2 baris transaksi (expense & income) dalam 1 transaksi DB
// - Kedua baris memiliki transfer_group_id yang sama (UUID v4)

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
$user = current_user();
$uid  = (int)$user['id'];
$pdo  = get_pdo();

$title = 'Transfer Antar Dompet';

// ===== Utilities lokal =====
function uuidv4_simple() {
    $data = random_bytes(16);
    // Set versi ke 0100 (4)
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    // Set variant ke 10xx
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    $hex = bin2hex($data);
    return sprintf('%s-%s-%s-%s-%s',
        substr($hex, 0, 8),
        substr($hex, 8, 4),
        substr($hex, 12, 4),
        substr($hex, 16, 4),
        substr($hex, 20, 12)
    );
}
function parse_decimal_transfer($val) {
    if ($val === null) return 0.00;
    $s = trim((string)$val);
    $s = str_replace([' ', '.'], ['', ''], $s);
    $s = str_replace(',', '.', $s);
    if (!is_numeric($s)) return NAN;
    return round((float)$s, 2);
}
function is_valid_date_ymd_transfer($d) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d)) return false;
    [$y,$m,$day] = explode('-', $d);
    return checkdate((int)$m, (int)$day, (int)$y);
}

/**
 * Hitung saldo dompet sampai (<=) tanggal tertentu.
 * saldo = initial_balance + sum(income) - sum(expense)
 */
function get_wallet_balance_as_of(PDO $pdo, int $userId, int $walletId, string $asOfDate): float {
    $sql = "
      SELECT
        w.initial_balance
        + COALESCE((SELECT SUM(t.amount) FROM transactions t
                    WHERE t.user_id = ? AND t.wallet_id = w.id
                      AND t.type='income' AND t.date <= ?), 0)
        - COALESCE((SELECT SUM(t.amount) FROM transactions t
                    WHERE t.user_id = ? AND t.wallet_id = w.id
                      AND t.type='expense' AND t.date <= ?), 0) AS balance
      FROM wallets w
      WHERE w.id = ? AND w.user_id = ?
      LIMIT 1
    ";
    $st = $pdo->prepare($sql);
    $st->execute([$userId, $asOfDate, $userId, $asOfDate, $walletId, $userId]);
    $row = $st->fetch();
    return $row ? (float)$row['balance'] : 0.0;
}

// Ambil dompet milik user
$wstmt = $pdo->prepare("SELECT id, name FROM wallets WHERE user_id = ? ORDER BY name ASC");
$wstmt->execute([$uid]);
$wallets = $wstmt->fetchAll();
$walletIds = array_map(fn($w) => (int)$w['id'], $wallets);
$walletMap = [];
foreach ($wallets as $w) $walletMap[(int)$w['id']] = $w['name'];

// ===== Proses POST =====
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf_token();

    $from_id = (int)input('source_wallet', 0);
    $to_id   = (int)input('target_wallet', 0);
    $date    = input('date', today_id());
    $amount  = parse_decimal_transfer(input('amount', ''));
    $note    = trim((string)input('note', ''));

    $errors = [];
    if (!in_array($from_id, $walletIds, true)) $errors[] = 'Dompet sumber tidak valid.';
    if (!in_array($to_id,   $walletIds, true)) $errors[] = 'Dompet tujuan tidak valid.';
    if ($from_id === $to_id) $errors[] = 'Dompet sumber dan tujuan harus berbeda.';
    if (!is_valid_date_ymd_transfer($date)) $errors[] = 'Tanggal tidak valid.';
    if (!is_finite($amount) || $amount <= 0) $errors[] = 'Jumlah harus lebih dari 0.';
    if (strlen($note) > 255) $errors[] = 'Catatan maksimal 255 karakter.';

    if ($errors) {
        flash_set('error', implode(' ', $errors));
        redirect('transfer.php');
    }

    // ===== Cegah saldo minus: cek saldo dompet sumber per tanggal =====
    $available = get_wallet_balance_as_of($pdo, $uid, $from_id, $date);
    if ($amount > $available) {
        flash_set('error', 'Saldo dompet sumber tidak mencukupi. Tersedia: ' . e(rupiah($available)));
        redirect('transfer.php');
    }

    $group = uuidv4_simple();

    // Catatan masing-masing baris (maks 255)
    $note_from = trim('Transfer ke ' . ($walletMap[$to_id] ?? 'Tujuan') . ($note !== '' ? (': ' . $note) : ''));
    $note_to   = trim('Transfer dari ' . ($walletMap[$from_id] ?? 'Sumber') . ($note !== '' ? (': ' . $note) : ''));
    if (strlen($note_from) > 255) $note_from = substr($note_from, 0, 255);
    if (strlen($note_to)   > 255) $note_to   = substr($note_to,   0, 255);

    try {
        $pdo->beginTransaction();

        $ins = $pdo->prepare("
            INSERT INTO transactions (user_id, wallet_id, type, amount, date, note, transfer_group_id, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");

        // Baris A: pengeluaran dari dompet sumber
        $ins->execute([$uid, $from_id, 'expense', $amount, $date, $note_from ?: null, $group]);

        // Baris B: pemasukan ke dompet tujuan
        $ins->execute([$uid, $to_id, 'income',  $amount, $date, $note_to   ?: null, $group]);

        $pdo->commit();

        flash_set('success', 'Transfer berhasil: ' . e(rupiah($amount)) . ' dari ' . e($walletMap[$from_id]) . ' ke ' . e($walletMap[$to_id]) . '.');
        redirect('transfer.php');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = (defined('APP_DEBUG') && APP_DEBUG) ? ('Gagal transfer: ' . $e->getMessage()) : 'Gagal melakukan transfer.';
        flash_set('error', $msg);
        redirect('transfer.php');
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="row">
  <div class="col-lg-6">
    <h1 class="h4 mb-3">Transfer Antar Dompet</h1>

    <?php if (!$wallets): ?>
      <div class="alert alert-warning">Anda belum memiliki dompet. Silakan buat dompet terlebih dahulu.</div>
    <?php else: ?>
      <form method="post" action="transfer.php">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label">Dompet Sumber</label>
          <select name="source_wallet" class="form-select" required>
            <?php foreach ($wallets as $w): ?>
              <option value="<?= e($w['id']) ?>"><?= e($w['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Dompet Tujuan</label>
          <select name="target_wallet" class="form-select" required>
            <?php foreach ($wallets as $w): ?>
              <option value="<?= e($w['id']) ?>"><?= e($w['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="row">
          <div class="col-md-6 mb-3">
            <label class="form-label">Tanggal</label>
            <input type="date" name="date" class="form-control" required value="<?= e(today_id()) ?>">
          </div>
          <div class="col-md-6 mb-3">
            <label class="form-label">Jumlah</label>
            <input type="number" name="amount" class="form-control" step="0.01" min="0.01" required placeholder="0.00">
            <div class="form-text">Gunakan titik (.) untuk desimal.</div>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label">Catatan</label>
          <input type="text" name="note" class="form-control" maxlength="255" placeholder="Opsional">
        </div>

        <button type="submit" class="btn btn-success">Transfer</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="col-lg-6">
    <div class="alert alert-info mt-4 mt-lg-0">
      Setelah transfer, dua baris transaksi akan tercatat: <strong>expense</strong> di dompet sumber dan <strong>income</strong> di dompet tujuan, keduanya ditandai sebagai <em>Transfer</em>.
    </div>
    <!-- (Opsional) Riwayat transfer bisa ditambahkan di sini di iterasi berikutnya -->
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

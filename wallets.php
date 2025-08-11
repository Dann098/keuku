<?php
// Halaman Dompet (CRUD procedural 1 file)
// - List dompet + saldo terkini
// - Tambah / Edit / Hapus (via query string edit/delete + form POST) dilindungi CSRF
// - Validasi: name wajib & unik per user, initial_balance >= 0

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
$user = current_user();
$uid  = (int)$user['id'];
$pdo  = get_pdo();

// Utility lokal untuk parse angka desimal "18,2"
function parse_decimal($val) {
    if ($val === null) return 0.00;
    // Hilangkan spasi, titik ribuan, ganti koma ke titik
    $s = trim((string)$val);
    $s = str_replace(['.', ' '], ['', ''], $s);
    $s = str_replace(',', '.', $s);
    if (!is_numeric($s)) return NAN;
    return round((float)$s, 2);
}

// ====== PROSES POST (create/update/delete) ======
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf_token();

    $action = input('action', '');
    if ($action === 'create' || $action === 'update') {
        $name  = trim((string)input('name'));
        $init  = parse_decimal(input('initial_balance', '0'));
        $id    = (int)input('id', 0);

        $errors = [];
        if ($name === '') {
            $errors[] = 'Nama dompet wajib diisi.';
        }
        if (!is_finite($init) || $init < 0) {
            $errors[] = 'Saldo awal harus angka dan tidak boleh negatif.';
        }

        // Cek unik per user (exclude id saat update)
        if (!$errors) {
            if ($action === 'create') {
                $stmt = $pdo->prepare("SELECT id FROM wallets WHERE user_id = ? AND name = ? LIMIT 1");
                $stmt->execute([$uid, $name]);
                if ($stmt->fetch()) $errors[] = 'Nama dompet sudah digunakan.';
            } else { // update
                $stmt = $pdo->prepare("SELECT id FROM wallets WHERE user_id = ? AND name = ? AND id <> ? LIMIT 1");
                $stmt->execute([$uid, $name, $id]);
                if ($stmt->fetch()) $errors[] = 'Nama dompet sudah digunakan.';
            }
        }

        if ($errors) {
            flash_set('error', implode(' ', $errors));
            if ($action === 'update') {
                redirect('wallets.php?edit=' . $id);
            } else {
                redirect('wallets.php');
            }
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare("INSERT INTO wallets (user_id, name, initial_balance, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())");
                $stmt->execute([$uid, $name, $init]);
                flash_set('success', 'Dompet berhasil ditambahkan.');
            } else { // update
                // Pastikan dompet milik user
                $chk = $pdo->prepare("SELECT id FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
                $chk->execute([$id, $uid]);
                if (!$chk->fetch()) {
                    flash_set('error', 'Dompet tidak ditemukan.');
                    redirect('wallets.php');
                }
                $stmt = $pdo->prepare("UPDATE wallets SET name = ?, initial_balance = ?, updated_at = NOW() WHERE id = ? AND user_id = ?");
                $stmt->execute([$name, $init, $id, $uid]);
                flash_set('success', 'Dompet berhasil diperbarui.');
            }
            redirect('wallets.php');
        } catch (Exception $e) {
            $msg = (defined('APP_DEBUG') && APP_DEBUG) ? ('Kesalahan: ' . $e->getMessage()) : 'Terjadi kesalahan saat menyimpan.';
            flash_set('error', $msg);
            redirect('wallets.php');
        }
    }

    if ($action === 'delete') {
        $id = (int)input('id', 0);
        try {
            // Pastikan milik user
            $chk = $pdo->prepare("SELECT id FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
            $chk->execute([$id, $uid]);
            if (!$chk->fetch()) {
                flash_set('error', 'Dompet tidak ditemukan.');
                redirect('wallets.php');
            }
            $del = $pdo->prepare("DELETE FROM wallets WHERE id = ? AND user_id = ?");
            $del->execute([$id, $uid]);
            flash_set('success', 'Dompet berhasil dihapus.');
            redirect('wallets.php');
        } catch (Exception $e) {
            $msg = (defined('APP_DEBUG') && APP_DEBUG) ? ('Gagal menghapus: ' . $e->getMessage()) : 'Gagal menghapus dompet.';
            flash_set('error', $msg);
            redirect('wallets.php');
        }
    }

    // Aksi tak dikenal
    flash_set('error', 'Aksi tidak dikenal.');
    redirect('wallets.php');
}

// ====== DATA UNTUK TAMPILAN ======
$edit_id   = (int)input('edit', 0);
$delete_id = (int)input('delete', 0);
$editing   = null;
$deleting  = null;

if ($edit_id > 0) {
    $stmt = $pdo->prepare("SELECT id, name, initial_balance FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$edit_id, $uid]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash_set('error', 'Dompet tidak ditemukan.');
        redirect('wallets.php');
    }
}

if ($delete_id > 0) {
    $stmt = $pdo->prepare("SELECT id, name FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$delete_id, $uid]);
    $deleting = $stmt->fetch();
    if (!$deleting) {
        flash_set('error', 'Dompet tidak ditemukan.');
        redirect('wallets.php');
    }
}

// Ambil daftar dompet + hitung saldo berjalan (income - expense)
$listStmt = $pdo->prepare("
    SELECT
      w.id,
      w.name,
      w.initial_balance,
      COALESCE((SELECT SUM(t.amount) FROM transactions t WHERE t.wallet_id = w.id AND t.type = 'income'), 0) AS income_sum,
      COALESCE((SELECT SUM(t.amount) FROM transactions t WHERE t.wallet_id = w.id AND t.type = 'expense'), 0) AS expense_sum
    FROM wallets w
    WHERE w.user_id = ?
    ORDER BY w.name ASC
");
$listStmt->execute([$uid]);
$wallets = $listStmt->fetchAll();

$title = 'Dompet';
require_once __DIR__ . '/includes/header.php';
?>
<div class="row">
  <div class="col-lg-7">
    <h1 class="h4 mb-3">Daftar Dompet</h1>
    <div class="table-responsive">
      <table class="table table-striped align-middle">
        <thead>
          <tr>
            <th>Nama</th>
            <th class="text-end">Saldo Awal</th>
            <th class="text-end">Total Masuk</th>
            <th class="text-end">Total Keluar</th>
            <th class="text-end">Saldo Terkini</th>
            <th class="text-center" style="width:140px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$wallets): ?>
          <tr><td colspan="6" class="text-center text-muted">Belum ada dompet.</td></tr>
        <?php else: ?>
          <?php foreach ($wallets as $w): 
              $income  = (float)$w['income_sum'];
              $expense = (float)$w['expense_sum'];
              $current = (float)$w['initial_balance'] + $income - $expense;
          ?>
          <tr>
            <td><?= e($w['name']) ?></td>
            <td class="text-end"><?= e(rupiah($w['initial_balance'])) ?></td>
            <td class="text-end"><?= e(rupiah($income)) ?></td>
            <td class="text-end"><?= e(rupiah($expense)) ?></td>
            <td class="text-end fw-semibold"><?= e(rupiah($current)) ?></td>
            <td class="text-center">
              <a class="btn btn-sm btn-outline-primary" href="wallets.php?edit=<?= e($w['id']) ?>">Edit</a>
              <a class="btn btn-sm btn-outline-danger" href="wallets.php?delete=<?= e($w['id']) ?>">Hapus</a>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-lg-5">
    <?php if ($editing): ?>
      <h2 class="h5 mb-3">Edit Dompet</h2>
      <form method="post" action="wallets.php?edit=<?= e($editing['id']) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= e($editing['id']) ?>">
        <div class="mb-3">
          <label class="form-label">Nama</label>
          <input type="text" name="name" class="form-control" required value="<?= e($editing['name']) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label">Saldo Awal</label>
          <input type="number" name="initial_balance" class="form-control" step="0.01" min="0" required value="<?= e(number_format((float)$editing['initial_balance'], 2, '.', '')) ?>">
          <div class="form-text">Gunakan titik (.) untuk desimal.</div>
        </div>
        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
          <a href="wallets.php" class="btn btn-outline-secondary">Batal</a>
        </div>
      </form>
    <?php else: ?>
      <h2 class="h5 mb-3">Tambah Dompet</h2>
      <form method="post" action="wallets.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div class="mb-3">
          <label class="form-label">Nama</label>
          <input type="text" name="name" class="form-control" required value="<?= e(input('name','')) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label">Saldo Awal</label>
          <input type="number" name="initial_balance" class="form-control" step="0.01" min="0" required value="<?= e(input('initial_balance','0.00')) ?>">
          <div class="form-text">Gunakan titik (.) untuk desimal.</div>
        </div>
        <button type="submit" class="btn btn-success">Tambah</button>
      </form>
    <?php endif; ?>

    <?php if ($deleting): ?>
      <div class="alert alert-warning mt-4">
        <div class="mb-2"><strong>Hapus Dompet:</strong> <?= e($deleting['name']) ?></div>
        <p class="mb-3">Tindakan ini akan menghapus dompet beserta transaksi terkait (jika ada). Lanjutkan?</p>
        <form method="post" action="wallets.php?delete=<?= e($deleting['id']) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= e($deleting['id']) ?>">
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-danger">Ya, Hapus</button>
            <a href="wallets.php" class="btn btn-outline-secondary">Batal</a>
          </div>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

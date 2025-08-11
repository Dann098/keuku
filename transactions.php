<?php
// Halaman Transaksi (CRUD + Filter + Pagination + Export link)
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
$user = current_user();
$uid  = (int)$user['id'];
$pdo  = get_pdo();

$title = 'Transaksi';

// ===== Utilities lokal =====
function parse_decimal_local($val) {
    if ($val === null) return 0.00;
    $s = trim((string)$val);
    // Hilangkan spasi & pemisah ribuan (titik/koma), ganti koma menjadi titik.
    $s = str_replace([' ', '.'], ['', ''], $s);
    $s = str_replace(',', '.', $s);
    if (!is_numeric($s)) return NAN;
    return round((float)$s, 2);
}
function is_valid_date_ymd($d) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d)) return false;
    $parts = explode('-', $d);
    return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]);
}
function keep_filters_qs(array $extra = []) {
    // Pertahankan filter pada query string
    $keep = [
        'from'   => input('from', ''),
        'to'     => input('to', ''),
        'wallet' => input('wallet', ''),
        'type'   => input('type', ''),
        'q'      => input('q', ''),
        'page'   => input('page', ''),
    ];
    $merged = array_merge($keep, $extra);
    // Hapus kosong
    foreach ($merged as $k => $v) {
        if ($v === '' || $v === null) unset($merged[$k]);
    }
    $qs = http_build_query($merged);
    return $qs ? ('?' . $qs) : '';
}

// ===== Data pembantu =====
$walletStmt = $pdo->prepare("SELECT id, name FROM wallets WHERE user_id = ? ORDER BY name ASC");
$walletStmt->execute([$uid]);
$wallets = $walletStmt->fetchAll();
$walletIds = array_map(fn($w) => (int)$w['id'], $wallets);

// ===== Proses POST (create/update/delete) =====
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    check_csrf_token();

    $action = input('action', '');
    if ($action === 'create' || $action === 'update') {
        $id     = (int)input('id', 0);
        $type   = input('type', '');
        $date   = input('date', today_id());
        $wallet_id = (int)input('wallet_id', 0);
        $amount = parse_decimal_local(input('amount', ''));
        $note   = trim((string)input('note', ''));

        $errors = [];
        if (!in_array($type, ['income','expense'], true)) $errors[] = 'Tipe transaksi tidak valid.';
        if (!is_valid_date_ymd($date)) $errors[] = 'Tanggal tidak valid (format YYYY-MM-DD).';
        if (!in_array($wallet_id, $walletIds, true)) $errors[] = 'Dompet tidak valid.';
        if (!is_finite($amount) || $amount <= 0) $errors[] = 'Jumlah harus angka dan > 0.';
        if (strlen($note) > 255) $errors[] = 'Catatan maksimal 255 karakter.';

        if ($errors) {
            flash_set('error', implode(' ', $errors));
            if ($action === 'update') {
                redirect('transactions.php' . keep_filters_qs(['edit' => $id]));
            } else {
                redirect('transactions.php' . keep_filters_qs());
            }
        }

        try {
            if ($action === 'create') {
                $stmt = $pdo->prepare("INSERT INTO transactions (user_id, wallet_id, type, amount, date, note, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                $stmt->execute([$uid, $wallet_id, $type, $amount, $date, $note ?: null]);
                flash_set('success', 'Transaksi berhasil ditambahkan.');
            } else {
                // Pastikan transaksi milik user
                $chk = $pdo->prepare("SELECT id FROM transactions WHERE id = ? AND user_id = ? LIMIT 1");
                $chk->execute([$id, $uid]);
                if (!$chk->fetch()) {
                    flash_set('error', 'Transaksi tidak ditemukan.');
                    redirect('transactions.php' . keep_filters_qs());
                }
                $stmt = $pdo->prepare("UPDATE transactions SET wallet_id = ?, type = ?, amount = ?, date = ?, note = ?, updated_at = NOW() WHERE id = ? AND user_id = ?");
                $stmt->execute([$wallet_id, $type, $amount, $date, $note ?: null, $id, $uid]);
                flash_set('success', 'Transaksi berhasil diperbarui.');
            }
            redirect('transactions.php' . keep_filters_qs());
        } catch (Exception $e) {
            $msg = (defined('APP_DEBUG') && APP_DEBUG) ? ('Kesalahan: ' . $e->getMessage()) : 'Terjadi kesalahan saat menyimpan.';
            flash_set('error', $msg);
            redirect('transactions.php' . keep_filters_qs());
        }
    }

    if ($action === 'delete') {
        $id = (int)input('id', 0);
        try {
            $chk = $pdo->prepare("SELECT id FROM transactions WHERE id = ? AND user_id = ? LIMIT 1");
            $chk->execute([$id, $uid]);
            if (!$chk->fetch()) {
                flash_set('error', 'Transaksi tidak ditemukan.');
                redirect('transactions.php' . keep_filters_qs());
            }
            $del = $pdo->prepare("DELETE FROM transactions WHERE id = ? AND user_id = ?");
            $del->execute([$id, $uid]);
            flash_set('success', 'Transaksi berhasil dihapus.');
            redirect('transactions.php' . keep_filters_qs());
        } catch (Exception $e) {
            $msg = (defined('APP_DEBUG') && APP_DEBUG) ? ('Gagal menghapus: ' . $e->getMessage()) : 'Gagal menghapus transaksi.';
            flash_set('error', $msg);
            redirect('transactions.php' . keep_filters_qs());
        }
    }

    flash_set('error', 'Aksi tidak dikenal.');
    redirect('transactions.php' . keep_filters_qs());
}

// ===== Tampilan & Data listing =====
$edit_id   = (int)input('edit', 0);
$delete_id = (int)input('delete', 0);
$editing   = null;
$deleting  = null;

if ($edit_id > 0) {
    $stmt = $pdo->prepare("SELECT id, wallet_id, type, amount, date, note FROM transactions WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$edit_id, $uid]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash_set('error', 'Transaksi tidak ditemukan.');
        redirect('transactions.php' . keep_filters_qs());
    }
}
if ($delete_id > 0) {
    $stmt = $pdo->prepare("SELECT id, wallet_id, type, amount, date, note FROM transactions WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$delete_id, $uid]);
    $deleting = $stmt->fetch();
    if (!$deleting) {
        flash_set('error', 'Transaksi tidak ditemukan.');
        redirect('transactions.php' . keep_filters_qs());
    }
}

// Filters
$filter_from   = input('from', '');
$filter_to     = input('to', '');
$filter_wallet = input('wallet', '');
$filter_type   = input('type', '');
$filter_q      = input('q', '');

$conds = ["t.user_id = ?"];
$params = [$uid];

if ($filter_from && is_valid_date_ymd($filter_from)) { $conds[] = "t.date >= ?"; $params[] = $filter_from; }
if ($filter_to   && is_valid_date_ymd($filter_to))   { $conds[] = "t.date <= ?"; $params[] = $filter_to; }
if ($filter_type && in_array($filter_type, ['income','expense'], true)) { $conds[] = "t.type = ?"; $params[] = $filter_type; }
if ($filter_wallet !== '' && ctype_digit((string)$filter_wallet)) {
    $wid = (int)$filter_wallet;
    if (in_array($wid, $walletIds, true)) { $conds[] = "t.wallet_id = ?"; $params[] = $wid; }
}
if ($filter_q !== '') { $conds[] = "t.note LIKE ?"; $params[] = '%' . $filter_q . '%'; }

$where = $conds ? ('WHERE ' . implode(' AND ', $conds)) : '';

// Pagination
$perPage = 20;
$page = max(1, (int)input('page', 1));
$offset = ($page - 1) * $perPage;

// Count total
$countSql = "SELECT COUNT(*) AS c FROM transactions t $where";
$cstmt = $pdo->prepare($countSql);
$cstmt->execute($params);
$totalRows = (int)$cstmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

// Data list (tambahkan info transfer)
$listSql = "
SELECT
  t.id, t.date, t.type, t.amount, t.note, t.wallet_id, w.name AS wallet_name,
  t.transfer_group_id,
  CASE
    WHEN t.transfer_group_id IS NOT NULL AND EXISTS (
      SELECT 1 FROM transactions t2
      WHERE t2.user_id = t.user_id AND t2.transfer_group_id = t.transfer_group_id AND t2.id <> t.id
    ) THEN 1 ELSE 0
  END AS is_transfer
FROM transactions t
JOIN wallets w ON w.id = t.wallet_id
$where
ORDER BY t.date DESC, t.id DESC
LIMIT $perPage OFFSET $offset";
$lstmt = $pdo->prepare($listSql);
$lstmt->execute($params);
$rows = $lstmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>
<div class="row">
  <div class="col-lg-8">
    <div class="d-flex align-items-center justify-content-between">
      <h1 class="h4 mb-3">Transaksi</h1>
      <div>
        <a class="btn btn-outline-secondary btn-sm" href="export_csv.php<?= e(keep_filters_qs()) ?>">Export CSV</a>
      </div>
    </div>

    <form class="row g-2 mb-3" method="get" action="transactions.php">
      <div class="col-md-2">
        <label class="form-label">Dari</label>
        <input type="date" class="form-control" name="from" value="<?= e($filter_from) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Sampai</label>
        <input type="date" class="form-control" name="to" value="<?= e($filter_to) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Dompet</label>
        <select name="wallet" class="form-select">
          <option value="">Semua</option>
          <?php foreach ($wallets as $w): ?>
            <option value="<?= e($w['id']) ?>" <?= ($filter_wallet !== '' && (int)$filter_wallet === (int)$w['id']) ? 'selected' : '' ?>>
              <?= e($w['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">Tipe</label>
        <select name="type" class="form-select">
          <option value="">Semua</option>
          <option value="income"  <?= $filter_type==='income'  ? 'selected':'' ?>>Pemasukan</option>
          <option value="expense" <?= $filter_type==='expense' ? 'selected':'' ?>>Pengeluaran</option>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label">Catatan</label>
        <input type="text" name="q" class="form-control" placeholder="Cari catatan..." value="<?= e($filter_q) ?>">
      </div>
      <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Filter</button>
        <a class="btn btn-outline-secondary" href="transactions.php">Reset</a>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-striped align-middle">
        <thead>
          <tr>
            <th style="width:110px;">Tanggal</th>
            <th>Dompet</th>
            <th style="width:110px;">Tipe</th>
            <th class="text-end" style="width:150px;">Jumlah</th>
            <th>Catatan</th>
            <th class="text-center" style="width:140px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="6" class="text-center text-muted">Tidak ada data.</td></tr>
          <?php else: ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td><?= e($r['date']) ?></td>
                <td><?= e($r['wallet_name']) ?></td>
                <td>
                  <?php if ($r['type'] === 'income'): ?>
                    <span class="badge bg-success">income</span>
                  <?php else: ?>
                    <span class="badge bg-danger">expense</span>
                  <?php endif; ?>
                  <?php if (!empty($r['is_transfer'])): ?>
                    <span class="badge bg-secondary ms-1">Transfer</span>
                  <?php endif; ?>
                </td>
                <td class="text-end"><?= e(rupiah($r['amount'])) ?></td>
                <td><?= e($r['note']) ?></td>
                <td class="text-center">
                  <a class="btn btn-sm btn-outline-primary" href="transactions.php<?= e(keep_filters_qs(['edit'=>$r['id']])) ?>">Edit</a>
                  <a class="btn btn-sm btn-outline-danger" href="transactions.php<?= e(keep_filters_qs(['delete'=>$r['id']])) ?>">Hapus</a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <nav>
        <ul class="pagination">
          <?php
            $prev = max(1, $page - 1);
            $next = min($totalPages, $page + 1);
          ?>
          <li class="page-item <?= $page <= 1 ? 'disabled':'' ?>">
            <a class="page-link" href="transactions.php<?= e(keep_filters_qs(['page'=>$prev])) ?>">«</a>
          </li>
          <?php
            $start = max(1, $page - 2);
            $end   = min($totalPages, $page + 2);
            for ($p=$start; $p <= $end; $p++):
          ?>
            <li class="page-item <?= $p===$page ? 'active':'' ?>">
              <a class="page-link" href="transactions.php<?= e(keep_filters_qs(['page'=>$p])) ?>"><?= e($p) ?></a>
            </li>
          <?php endfor; ?>
          <li class="page-item <?= $page >= $totalPages ? 'disabled':'' ?>">
            <a class="page-link" href="transactions.php<?= e(keep_filters_qs(['page'=>$next])) ?>">»</a>
          </li>
        </ul>
      </nav>
    <?php endif; ?>
  </div>

  <div class="col-lg-4">
    <?php if ($editing): ?>
      <h2 class="h5 mb-3">Edit Transaksi</h2>
      <form method="post" action="transactions.php<?= e(keep_filters_qs(['edit'=>$editing['id']])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= e($editing['id']) ?>">

        <div class="mb-3">
          <label class="form-label">Tanggal</label>
          <input type="date" class="form-control" name="date" required value="<?= e($editing['date']) ?>">
        </div>

        <div class="mb-3">
          <label class="form-label">Dompet</label>
          <select name="wallet_id" class="form-select" required>
            <?php foreach ($wallets as $w): ?>
              <option value="<?= e($w['id']) ?>" <?= ((int)$editing['wallet_id']===(int)$w['id'])?'selected':'' ?>><?= e($w['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Tipe</label>
          <select name="type" class="form-select" required>
            <option value="income"  <?= $editing['type']==='income' ? 'selected':'' ?>>Pemasukan</option>
            <option value="expense" <?= $editing['type']==='expense' ? 'selected':'' ?>>Pengeluaran</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Jumlah</label>
          <input type="number" class="form-control" name="amount" required step="0.01" min="0.01" value="<?= e(number_format((float)$editing['amount'], 2, '.', '')) ?>">
        </div>

        <div class="mb-3">
          <label class="form-label">Catatan</label>
          <input type="text" class="form-control" name="note" maxlength="255" value="<?= e($editing['note']) ?>">
        </div>

        <div class="d-flex gap-2">
          <button type="submit" class="btn btn-primary">Simpan</button>
          <a class="btn btn-outline-secondary" href="transactions.php<?= e(keep_filters_qs()) ?>">Batal</a>
        </div>
      </form>
    <?php else: ?>
      <h2 class="h5 mb-3">Tambah Transaksi</h2>
      <form method="post" action="transactions.php<?= e(keep_filters_qs()) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">

        <div class="mb-3">
          <label class="form-label">Tanggal</label>
          <input type="date" class="form-control" name="date" required value="<?= e(input('date', today_id())) ?>">
        </div>

        <div class="mb-3">
          <label class="form-label">Dompet</label>
          <select name="wallet_id" class="form-select" required>
            <?php foreach ($wallets as $w): ?>
              <option value="<?= e($w['id']) ?>"><?= e($w['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Tipe</label>
          <select name="type" class="form-select" required>
            <option value="income">Pemasukan</option>
            <option value="expense">Pengeluaran</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Jumlah</label>
          <input type="number" class="form-control" name="amount" required step="0.01" min="0.01" placeholder="0.00">
          <div class="form-text">Gunakan titik (.) untuk desimal.</div>
        </div>

        <div class="mb-3">
          <label class="form-label">Catatan</label>
          <input type="text" class="form-control" name="note" maxlength="255" placeholder="Opsional">
        </div>

        <button type="submit" class="btn btn-success">Tambah</button>
      </form>
    <?php endif; ?>

    <?php if ($deleting): ?>
      <div class="alert alert-warning mt-4">
        <div class="mb-2"><strong>Hapus Transaksi</strong></div>
        <ul class="small mb-3">
          <li>Tanggal: <?= e($deleting['date']) ?></li>
          <li>Tipe: <?= e($deleting['type']) ?></li>
          <li>Jumlah: <?= e(rupiah($deleting['amount'])) ?></li>
          <li>Catatan: <?= e($deleting['note']) ?></li>
        </ul>
        <form method="post" action="transactions.php<?= e(keep_filters_qs(['delete'=>$deleting['id']])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= e($deleting['id']) ?>">
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-danger">Ya, Hapus</button>
            <a href="transactions.php<?= e(keep_filters_qs()) ?>" class="btn btn-outline-secondary">Batal</a>
          </div>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

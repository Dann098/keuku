<?php
// Laporan Bulanan (HTML/PDF) - tanpa composer, procedural
// - Form pilih bulan (YYYY-MM) + filter dompet
// - action=generate => hitung saldo awal/akhir per dompet, total income/expense/net, tabel transaksi bulan tsb
// - Jika Dompdf tersedia (libs/dompdf/autoload.inc.php), render PDF ke storage/reports/... lalu kirim download
// - Jika tidak, tampilkan HTML dengan CSS print-friendly + tombol "Print to PDF" (browser)

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
$user = current_user();
$uid  = (int)$user['id'];
$pdo  = get_pdo();

$title = 'Laporan Bulanan';

function is_valid_month($m) {
    return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string)$m);
}
function slugify_filename($s) {
    $s = strtolower(trim($s));
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    $s = preg_replace('/[^a-z0-9]+/i', '-', $s);
    $s = trim($s, '-');
    return $s ?: 'user';
}

// Ambil daftar dompet milik user (untuk filter)
$wstmt = $pdo->prepare("SELECT id, name FROM wallets WHERE user_id = ? ORDER BY name ASC");
$wstmt->execute([$uid]);
$allWallets = $wstmt->fetchAll();

// Input GET
$action    = input('action', '');
$month     = input('month', date('Y-m'));
$walletSel = input('wallet_id', ''); // '' atau ID

// === FORM MODE (tanpa generate) ===
if ($action !== 'generate' || !is_valid_month($month)) {
    require_once __DIR__ . '/includes/header.php';
    if ($action === 'generate' && !is_valid_month($month)) {
        echo '<div class="alert alert-danger">Format bulan tidak valid. Gunakan YYYY-MM.</div>';
    }
    ?>
    <h1 class="h4 mb-3">Laporan Bulanan</h1>
    <form class="row g-3" method="get" action="report_monthly.php">
      <div class="col-md-3">
        <label class="form-label">Bulan</label>
        <input type="month" name="month" class="form-control" value="<?= e($month) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">Dompet</label>
        <select name="wallet_id" class="form-select">
          <option value="">Semua Dompet</option>
          <?php foreach ($allWallets as $w): ?>
            <option value="<?= e($w['id']) ?>" <?= ($walletSel !== '' && (int)$walletSel === (int)$w['id']) ? 'selected':'' ?>>
              <?= e($w['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-5 d-flex align-items-end gap-2">
        <input type="hidden" name="action" value="generate">
        <button type="submit" class="btn btn-primary">Generate</button>
      </div>
    </form>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// === GENERATE MODE ===
$monthStart = $month . '-01';
$monthEnd   = date('Y-m-t', strtotime($monthStart));

// Validasi dompet terpilih
$walletFilter = null; // null = semua
if ($walletSel !== '') {
    if (ctype_digit((string)$walletSel)) {
        $wid = (int)$walletSel;
        $check = $pdo->prepare("SELECT id, name FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
        $check->execute([$wid, $uid]);
        $walletFilter = $check->fetch();
        if (!$walletFilter) {
            // Jika tidak valid, kembali ke form
            require_once __DIR__ . '/includes/header.php';
            echo '<div class="alert alert-danger">Dompet tidak valid.</div>';
            require_once __DIR__ . '/includes/footer.php';
            exit;
        }
    }
}

// Ambil dompet yang akan dihitung
if ($walletFilter) {
    $wallets = [ $walletFilter ];
} else {
    $wallets = $allWallets;
}

// Hitung ringkasan per dompet
$walletSummaries = [];
$totalIncomeMonth = 0.0;
$totalExpenseMonth = 0.0;

$priorStmt = $pdo->prepare("
  SELECT
    COALESCE(SUM(CASE WHEN type='income'  THEN amount ELSE 0 END),0) AS inc_prior,
    COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) AS exp_prior
  FROM transactions
  WHERE user_id = ? AND wallet_id = ? AND date < ?
");
$monthStmt = $pdo->prepare("
  SELECT
    COALESCE(SUM(CASE WHEN type='income'  THEN amount ELSE 0 END),0) AS inc_month,
    COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) AS exp_month
  FROM transactions
  WHERE user_id = ? AND wallet_id = ? AND date BETWEEN ? AND ?
");

foreach ($wallets as $w) {
    // Ambil data dompet (dengan initial_balance)
    $wfull = $pdo->prepare("SELECT id, name, initial_balance FROM wallets WHERE id = ? AND user_id = ? LIMIT 1");
    $wfull->execute([(int)$w['id'], $uid]);
    $wd = $wfull->fetch();
    if (!$wd) continue;

    $priorStmt->execute([$uid, (int)$wd['id'], $monthStart]);
    $prior = $priorStmt->fetch() ?: ['inc_prior'=>0,'exp_prior'=>0];

    $monthStmt->execute([$uid, (int)$wd['id'], $monthStart, $monthEnd]);
    $mon = $monthStmt->fetch() ?: ['inc_month'=>0,'exp_month'=>0];

    $opening = (float)$wd['initial_balance'] + (float)$prior['inc_prior'] - (float)$prior['exp_prior'];
    $income  = (float)$mon['inc_month'];
    $expense = (float)$mon['exp_month'];
    $closing = $opening + $income - $expense;

    $walletSummaries[] = [
        'id'            => (int)$wd['id'],
        'name'          => $wd['name'],
        'initial'       => (float)$wd['initial_balance'],
        'opening'       => $opening,
        'income_month'  => $income,
        'expense_month' => $expense,
        'closing'       => $closing,
    ];

    $totalIncomeMonth  += $income;
    $totalExpenseMonth += $expense;
}

$totalNetMonth = $totalIncomeMonth - $totalExpenseMonth;

// Tabel transaksi bulan tsb
$params = [$uid, $monthStart, $monthEnd];
$whereWallet = '';
if ($walletFilter) {
    $whereWallet = " AND t.wallet_id = ? ";
    $params[] = (int)$walletFilter['id'];
}
$txSql = "
SELECT
  t.date, w.name AS wallet_name, t.type, t.amount, t.note, t.transfer_group_id,
  CASE
    WHEN t.transfer_group_id IS NOT NULL AND EXISTS (
      SELECT 1 FROM transactions t2
      WHERE t2.user_id = t.user_id AND t2.transfer_group_id = t.transfer_group_id AND t2.id <> t.id
    ) THEN 1 ELSE 0
  END AS is_transfer
FROM transactions t
JOIN wallets w ON w.id = t.wallet_id
WHERE t.user_id = ? AND t.date BETWEEN ? AND ? $whereWallet
ORDER BY t.date ASC, t.id ASC
";
$txStmt = $pdo->prepare($txSql);
$txStmt->execute($params);
$txRows = $txStmt->fetchAll();

// === Siapkan HTML Report ===
$reportTitle = 'Laporan Keuangan Bulan ' . date('F Y', strtotime($monthStart));
if ($walletFilter) $reportTitle .= ' — Dompet: ' . $walletFilter['name'];

$generatedAt = date('Y-m-d H:i:s');
$username    = $user['name'] ?? 'User';
$usernameSlug = slugify_filename($username);

// CSS print-friendly untuk A4 portrait
$reportStyles = '
<style>
@page { size: A4 portrait; margin: 16mm; }
body { font-family: Arial, Helvetica, sans-serif; color: #222; }
h1,h2,h3 { margin: 0 0 8px 0; }
.small { font-size: 12px; color: #666; }
.table { width: 100%; border-collapse: collapse; }
.table th, .table td { border: 1px solid #CCC; padding: 6px 8px; font-size: 13px; }
.table th { background: #f2f2f2; text-align: left; }
.text-end { text-align: right; }
.text-center { text-align: center; }
.mt-16 { margin-top: 16px; }
.mb-8 { margin-bottom: 8px; }
.mb-16 { margin-bottom: 16px; }
.summary-cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 8px; }
.card { border: 1px solid #ddd; padding: 8px; border-radius: 6px; }
.badge { display:inline-block; padding: 2px 6px; border-radius: 4px; font-size: 11px; border:1px solid #bbb; color:#555; }
.badge.transfer { background:#eee; }
@media print {
  .no-print { display: none; }
}
</style>
';

$reportBody = '
<div>
  <div class="mb-8">
    <h1>'.e($reportTitle).'</h1>
    <div class="small">Dibuat pada: '.e($generatedAt).' • Pengguna: '.e($username).'</div>
  </div>

  <div class="summary-cards">
    <div class="card">
      <div class="small">Total Pemasukan ('.e(date('M Y', strtotime($monthStart))).')</div>
      <div style="font-size:18px;font-weight:bold;">'.e(rupiah($totalIncomeMonth)).'</div>
    </div>
    <div class="card">
      <div class="small">Total Pengeluaran ('.e(date('M Y', strtotime($monthStart))).')</div>
      <div style="font-size:18px;font-weight:bold;">'.e(rupiah($totalExpenseMonth)).'</div>
    </div>
    <div class="card">
      <div class="small">Neto Bulan Ini</div>
      <div style="font-size:18px;font-weight:bold;'.($totalNetMonth>=0?'color:#0a7a2d':'color:#a10000').'">'.e(rupiah($totalNetMonth)).'</div>
    </div>
  </div>

  <h2 class="mt-16 mb-8">Ringkasan Per Dompet</h2>
  <table class="table">
    <thead>
      <tr>
        <th>Dompet</th>
        <th class="text-end">Saldo Awal</th>
        <th class="text-end">Pemasukan</th>
        <th class="text-end">Pengeluaran</th>
        <th class="text-end">Saldo Akhir</th>
      </tr>
    </thead>
    <tbody>';

foreach ($walletSummaries as $ws) {
    $reportBody .= '
      <tr>
        <td>'.e($ws['name']).'</td>
        <td class="text-end">'.e(rupiah($ws['opening'])).'</td>
        <td class="text-end">'.e(rupiah($ws['income_month'])).'</td>
        <td class="text-end">'.e(rupiah($ws['expense_month'])).'</td>
        <td class="text-end">'.e(rupiah($ws['closing'])).'</td>
      </tr>';
}
if (!$walletSummaries) {
    $reportBody .= '<tr><td colspan="5" class="text-center">Tidak ada dompet.</td></tr>';
}

$reportBody .= '
    </tbody>
  </table>

  <h2 class="mt-16 mb-8">Transaksi Bulan Ini</h2>
  <table class="table">
    <thead>
      <tr>
        <th style="width:90px;">Tanggal</th>
        <th>Dompet</th>
        <th style="width:90px;">Tipe</th>
        <th class="text-end" style="width:120px;">Jumlah</th>
        <th>Catatan</th>
      </tr>
    </thead>
    <tbody>';

if ($txRows) {
    foreach ($txRows as $tx) {
        $badge = !empty($tx['is_transfer']) ? ' <span class="badge transfer">Transfer</span>' : '';
        $reportBody .= '
      <tr>
        <td>'.e($tx['date']).'</td>
        <td>'.e($tx['wallet_name']).'</td>
        <td>'.e($tx['type']).$badge.'</td>
        <td class="text-end">'.e(rupiah($tx['amount'])).'</td>
        <td>'.e($tx['note']).'</td>
      </tr>';
    }
} else {
    $reportBody .= '<tr><td colspan="5" class="text-center">Tidak ada transaksi pada bulan ini.</td></tr>';
}

$reportBody .= '
    </tbody>
  </table>
</div>
';

$fullReportHtml = '<!doctype html><html lang="id"><head><meta charset="utf-8">'.$reportStyles.'</head><body>'.$reportBody.'</body></html>';

// === Coba gunakan Dompdf jika tersedia ===
// Catatan: Letakkan ZIP Dompdf ke folder libs/dompdf/ lalu include autoload.inc.php
$dompdfAutoload = __DIR__ . '/libs/dompdf/autoload.inc.php';
if (file_exists($dompdfAutoload)) {
    require_once $dompdfAutoload;
}
if (class_exists('\\Dompdf\\Dompdf')) {
    try {
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true]);
        $dompdf->loadHtml($fullReportHtml);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $pdf = $dompdf->output();

        $reportsDir = __DIR__ . '/storage/reports';
        if (!is_dir($reportsDir)) {
            @mkdir($reportsDir, 0775, true);
        }

        $filename = 'laporan-keuangan-' . $month . '-' . $usernameSlug . '.pdf';
        $savePath = $reportsDir . '/' . $filename;
        file_put_contents($savePath, $pdf);

        // Kirim download
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($savePath));
        readfile($savePath);
        exit;
    } catch (Throwable $e) {
        // Jika gagal render PDF, fallback ke HTML di bawah
        if (defined('APP_DEBUG') && APP_DEBUG) {
            // tampilkan alasan kegagalan di HTML di bawah
            $reportBody = '<div class="small" style="color:#a00;margin-bottom:8px;">Gagal menghasilkan PDF: '.e($e->getMessage()).'</div>' . $reportBody;
            $fullReportHtml = '<!doctype html><html lang="id"><head><meta charset="utf-8">'.$reportStyles.'</head><body>'.$reportBody.'</body></html>';
        }
    }
}

// === Fallback: tampilkan HTML + tombol Print ===
require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex align-items-center justify-content-between">
  <h1 class="h4 mb-3">Preview Laporan (<?= e($month) ?>)</h1>
  <div class="no-print d-flex gap-2">
    <a class="btn btn-outline-secondary" href="report_monthly.php">Kembali</a>
    <button class="btn btn-primary" onclick="window.print()">Print to PDF</button>
  </div>
</div>

<!-- HTML Report -->
<?= $reportStyles ?>
<div class="card shadow-sm">
  <div class="card-body">
    <?= $reportBody ?>
  </div>
</div>

<div class="alert alert-info mt-3 no-print">
  <strong>Dompdf tidak tersedia.</strong> Untuk ekspor PDF otomatis, letakkan paket Dompdf ke <code>libs/dompdf/</code> dan pastikan file <code>autoload.inc.php</code> ada. 
  Kemudian buka ulang laporan untuk mengunduh PDF otomatis.
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

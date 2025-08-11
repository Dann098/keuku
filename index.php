<?php
// Dashboard (hanya untuk user login)
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
$user = current_user();
$uid  = (int)$user['id'];
$pdo  = get_pdo();

$title = 'Dashboard';

// ====== Ringkasan bulan berjalan ======
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');

$sumStmt = $pdo->prepare("
  SELECT
    COALESCE(SUM(CASE WHEN type='income'  THEN amount ELSE 0 END),0) AS total_income,
    COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) AS total_expense
  FROM transactions
  WHERE user_id = ? AND date BETWEEN ? AND ?
");
$sumStmt->execute([$uid, $monthStart, $monthEnd]);
$sumRow = $sumStmt->fetch() ?: ['total_income'=>0, 'total_expense'=>0];
$sumIncome  = (float)$sumRow['total_income'];
$sumExpense = (float)$sumRow['total_expense'];
$sumNet     = $sumIncome - $sumExpense;

// ====== 5 transaksi terakhir ======
$lastStmt = $pdo->prepare("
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
  WHERE t.user_id = ?
  ORDER BY t.date DESC, t.id DESC
  LIMIT 5
");
$lastStmt->execute([$uid]);
$lastTx = $lastStmt->fetchAll();

// ====== Ringkasan saldo per dompet ======
$walletStmt = $pdo->prepare("
  SELECT
    w.id,
    w.name,
    w.initial_balance,
    COALESCE(SUM(CASE WHEN t.type='income'  THEN t.amount ELSE 0 END),0) AS income_sum,
    COALESCE(SUM(CASE WHEN t.type='expense' THEN t.amount ELSE 0 END),0) AS expense_sum
  FROM wallets w
  LEFT JOIN transactions t
    ON t.wallet_id = w.id
   AND t.user_id = ?
  WHERE w.user_id = ?
  GROUP BY w.id, w.name, w.initial_balance
  ORDER BY w.name ASC
");
$walletStmt->execute([$uid, $uid]);
$walletRows = $walletStmt->fetchAll();

// ====== Data grafik 30 hari terakhir ======
$rangeEnd   = date('Y-m-d');
$rangeStart = date('Y-m-d', strtotime('-29 days'));

$chartStmt = $pdo->prepare("
  SELECT
    date,
    COALESCE(SUM(CASE WHEN type='income'  THEN amount ELSE 0 END),0) AS income_sum,
    COALESCE(SUM(CASE WHEN type='expense' THEN amount ELSE 0 END),0) AS expense_sum
  FROM transactions
  WHERE user_id = ? AND date BETWEEN ? AND ?
  GROUP BY date
  ORDER BY date ASC
");
$chartStmt->execute([$uid, $rangeStart, $rangeEnd]);
$chartRows = $chartStmt->fetchAll();
$byDate = [];
foreach ($chartRows as $r) {
    $byDate[$r['date']] = [
        'income'  => (float)$r['income_sum'],
        'expense' => (float)$r['expense_sum'],
    ];
}

$labels = [];
$incomeSeries = [];
$expenseSeries = [];
for ($i = 0; $i < 30; $i++) {
    $d = date('Y-m-d', strtotime($rangeStart . " +{$i} days"));
    $labels[] = date('d M', strtotime($d)); // label singkat
    $incomeSeries[]  = isset($byDate[$d]) ? (float)$byDate[$d]['income']  : 0.0;
    $expenseSeries[] = isset($byDate[$d]) ? (float)$byDate[$d]['expense'] : 0.0;
}

$chartData = [
    'labels'  => $labels,
    'income'  => $incomeSeries,
    'expense' => $expenseSeries,
];

require_once __DIR__ . '/includes/header.php';
?>
<div class="row g-3">
  <div class="col-md-4">
    <div class="card shadow-sm">
      <div class="card-body">
        <div class="text-muted">Pemasukan (<?= e(date('M Y')) ?>)</div>
        <div class="display-6"><?= e(rupiah($sumIncome)) ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card shadow-sm">
      <div class="card-body">
        <div class="text-muted">Pengeluaran (<?= e(date('M Y')) ?>)</div>
        <div class="display-6"><?= e(rupiah($sumExpense)) ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card shadow-sm">
      <div class="card-body">
        <div class="text-muted">Neto (<?= e(date('M Y')) ?>)</div>
        <div class="display-6 <?= $sumNet >= 0 ? 'text-success' : 'text-danger' ?>"><?= e(rupiah($sumNet)) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mt-1">
  <div class="col-lg-7">
    <div class="card shadow-sm h-100">
      <div class="card-body">
        <h5 class="card-title mb-3">Grafik 30 Hari Terakhir</h5>
        <canvas id="chart30" height="120"></canvas>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card shadow-sm h-100">
      <div class="card-body">
        <h5 class="card-title mb-3">Saldo per Dompet</h5>
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th>Dompet</th>
                <th class="text-end">Awal</th>
                <th class="text-end">Masuk</th>
                <th class="text-end">Keluar</th>
                <th class="text-end">Saldo</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$walletRows): ?>
                <tr><td colspan="5" class="text-center text-muted">Belum ada dompet.</td></tr>
              <?php else: ?>
                <?php foreach ($walletRows as $w): 
                  $income  = (float)$w['income_sum'];
                  $expense = (float)$w['expense_sum'];
                  $balance = (float)$w['initial_balance'] + $income - $expense;
                ?>
                  <tr>
                    <td><?= e($w['name']) ?></td>
                    <td class="text-end"><?= e(rupiah($w['initial_balance'])) ?></td>
                    <td class="text-end"><?= e(rupiah($income)) ?></td>
                    <td class="text-end"><?= e(rupiah($expense)) ?></td>
                    <td class="text-end fw-semibold"><?= e(rupiah($balance)) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mt-1">
  <div class="col-12">
    <div class="card shadow-sm">
      <div class="card-body">
        <h5 class="card-title mb-3">5 Transaksi Terakhir</h5>
        <div class="table-responsive">
          <table class="table table-striped align-middle">
            <thead>
              <tr>
                <th style="width:110px;">Tanggal</th>
                <th>Dompet</th>
                <th style="width:110px;">Tipe</th>
                <th class="text-end" style="width:150px;">Jumlah</th>
                <th>Catatan</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$lastTx): ?>
                <tr><td colspan="5" class="text-center text-muted">Belum ada transaksi.</td></tr>
              <?php else: ?>
                <?php foreach ($lastTx as $r): ?>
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
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <a class="btn btn-sm btn-outline-primary" href="transactions.php">Lihat semua transaksi</a>
      </div>
    </div>
  </div>
</div>

<!-- Data grafik dikirim ke JS -->
<script>
  window.__dashboardChart = <?= json_encode($chartData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

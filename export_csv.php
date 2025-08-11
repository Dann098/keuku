<?php
// Export CSV berdasarkan filter GET (sama seperti transactions.php)
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
$user = current_user();
$uid  = (int)$user['id'];
$pdo  = get_pdo();

// Ambil dompet user (untuk validasi filter wallet)
$walletStmt = $pdo->prepare("SELECT id, name FROM wallets WHERE user_id = ? ORDER BY name ASC");
$walletStmt->execute([$uid]);
$wallets = $walletStmt->fetchAll();
$walletIds = array_map(fn($w) => (int)$w['id'], $wallets);

// Filters dari GET
$filter_from   = input('from', '');
$filter_to     = input('to', '');
$filter_wallet = input('wallet', '');
$filter_type   = input('type', '');
$filter_q      = input('q', '');

function is_valid_date_ymd_local($d) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d)) return false;
    $p = explode('-', $d);
    return checkdate((int)$p[1], (int)$p[2], (int)$p[0]);
}

$conds = ["t.user_id = ?"];
$params = [$uid];

if ($filter_from && is_valid_date_ymd_local($filter_from)) { $conds[] = "t.date >= ?"; $params[] = $filter_from; }
if ($filter_to   && is_valid_date_ymd_local($filter_to))   { $conds[] = "t.date <= ?"; $params[] = $filter_to; }
if ($filter_type && in_array($filter_type, ['income','expense'], true)) { $conds[] = "t.type = ?"; $params[] = $filter_type; }
if ($filter_wallet !== '' && ctype_digit((string)$filter_wallet)) {
    $wid = (int)$filter_wallet;
    if (in_array($wid, $walletIds, true)) { $conds[] = "t.wallet_id = ?"; $params[] = $wid; }
}
if ($filter_q !== '') { $conds[] = "t.note LIKE ?"; $params[] = '%' . $filter_q . '%'; }

$where = $conds ? ('WHERE ' . implode(' AND ', $conds)) : '';

$sql = "
SELECT t.date, w.name AS wallet_name, t.type, t.amount, t.note
FROM transactions t
JOIN wallets w ON w.id = t.wallet_id
{$where}
ORDER BY t.date ASC, t.id ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);

// Nama file
$fname_parts = ['transactions'];
if ($filter_from) $fname_parts[] = preg_replace('/[^0-9\-]/', '', $filter_from);
if ($filter_to)   $fname_parts[] = preg_replace('/[^0-9\-]/', '', $filter_to);
$filename = implode('_', $fname_parts) . '.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// Tulis BOM UTF-8 agar Excel nyaman (opsional)
echo "\xEF\xBB\xBF";

$fp = fopen('php://output', 'w');
// Header kolom
fputcsv($fp, ['Tanggal', 'Dompet', 'Tipe', 'Jumlah', 'Catatan'], ',');

// Baris data
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($fp, [
        $row['date'],
        $row['wallet_name'],
        $row['type'],
        number_format((float)$row['amount'], 2, '.', ''),
        $row['note'],
    ], ',');
}
fclose($fp);
exit;

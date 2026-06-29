<?php
// POST handler HARUS sebelum include header.php agar header() redirect masih bisa dipanggil
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$conn  = getConnection();
$uid   = $_SESSION['user_id'];
$month = $_GET['month'] ?? date('Y-m');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postMonth = $_POST['month'] ?? $month;
    $amounts   = $_POST['budget'] ?? [];
    $stmtIns = $conn->prepare("INSERT INTO budgets (user_id,category,amount,month) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)");
    $stmtDel = $conn->prepare("DELETE FROM budgets WHERE user_id=? AND category=? AND month=?");
    foreach ($amounts as $cat => $amt) {
        $amt = (int)preg_replace('/\D/', '', $amt);
        if (!array_key_exists($cat, CATEGORIES)) continue;
        if ($amt > 0) {
            $stmtIns->bind_param('isis', $uid, $cat, $amt, $postMonth);
            $stmtIns->execute();
        } else {
            $stmtDel->bind_param('iss', $uid, $cat, $postMonth);
            $stmtDel->execute();
        }
    }
    $stmtIns->close();
    $stmtDel->close();
    flash('success','Anggaran berhasil disimpan!');
    header('Location:'.BASE_URL.'anggaran.php?month='.urlencode($postMonth)); exit;
}

$pageTitle = 'Anggaran';
require_once __DIR__ . '/includes/header.php';

// Load budgets & actual spending
$budgets  = [];
$bs       = $conn->prepare("SELECT category, amount FROM budgets WHERE user_id=? AND month=?");
$bs->bind_param('is', $uid, $month);
$bs->execute();
$bsResult = $bs->get_result();
while ($r = $bsResult->fetch_assoc()) $budgets[$r['category']] = (int)$r['amount'];
$bsResult->free();
$bs->close();

$spents   = [];
$ss       = $conn->prepare("SELECT category, SUM(amount) AS spent FROM transactions WHERE user_id=? AND type='expense' AND DATE_FORMAT(date,'%Y-%m')=? GROUP BY category");
$ss->bind_param('is', $uid, $month);
$ss->execute();
$ssResult = $ss->get_result();
while ($r = $ssResult->fetch_assoc()) $spents[$r['category']] = (int)$r['spent'];
$ssResult->free();
$ss->close();

$totalBudget = array_sum($budgets);
$totalSpent  = 0;
foreach ($budgets as $cat => $b) $totalSpent += ($spents[$cat] ?? 0);
?>

<!-- Filter bulan -->
<div class="card" style="padding:12px 18px;margin-bottom:18px;">
    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <form method="GET" style="display:flex;align-items:center;gap:10px;">
            <label style="font-size:12.5px;font-weight:700;color:var(--text-lo);text-transform:uppercase;letter-spacing:.06em;">Bulan:</label>
            <input type="month" name="month" class="form-control" style="width:170px;" value="<?php echo esc($month); ?>">
            <button type="submit" class="btn btn-outline btn-sm">Pilih</button>
        </form>
        <?php if ($totalBudget > 0): ?>
        <div style="margin-left:auto;text-align:right;">
            <div style="font-size:11.5px;color:var(--text-lo);margin-bottom:3px;">Total anggaran terpakai</div>
            <strong style="font-size:16px;color:<?php echo $totalSpent>$totalBudget?'var(--danger)':'var(--accent-green)'; ?>">
                <?php echo formatRupiah($totalSpent); ?> / <?php echo formatRupiah($totalBudget); ?>
            </strong>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid-2">
    <!-- Form atur anggaran -->
    <div class="card">
        <div class="card-header"><h3>Atur Anggaran</h3></div>
        <form method="POST" action="">
            <input type="hidden" name="month" value="<?php echo esc($month); ?>">
            <?php foreach (CATEGORIES as $k => $cat): ?>
            <div class="form-group" style="margin-bottom:12px;">
                <label style="display:flex;align-items:center;gap:8px;">
                    <span><?php echo $cat['icon']; ?></span> <?php echo esc($cat['label']); ?>
                </label>
                <input type="text" name="budget[<?php echo $k; ?>]" class="form-control"
                    value="<?php echo isset($budgets[$k]) ? $budgets[$k] : ''; ?>"
                    placeholder="0 = tidak ada batas" inputmode="numeric">
            </div>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">💾 Simpan Anggaran</button>
        </form>
    </div>

    <!-- Progress bars -->
    <div class="card">
        <div class="card-header"><h3>Status Anggaran <?php echo esc($month); ?></h3></div>
        <?php if (empty($budgets)): ?>
            <div class="chart-empty">
                <div style="font-size:40px;margin-bottom:12px;">🎯</div>
                Belum ada anggaran bulan ini.<br>Atur di form sebelah kiri.
            </div>
        <?php else: ?>
        <div class="budget-list">
            <?php foreach (CATEGORIES as $k => $cat):
                if (!isset($budgets[$k])) continue;
                $budget = $budgets[$k];
                $spent  = $spents[$k] ?? 0;
                $pct    = $budget > 0 ? min(100, round($spent / $budget * 100)) : 0;
                $color  = $pct >= 100 ? 'var(--danger)' : ($pct >= 80 ? 'var(--warning)' : 'var(--accent-green)');
                $remaining = max(0, $budget - $spent);
                $over      = max(0, $spent - $budget);
            ?>
            <div class="budget-row">
                <div class="budget-row-top">
                    <div class="budget-cat-icon" style="background:<?php echo esc($cat['color']); ?>22;color:<?php echo esc($cat['color']); ?>;">
                        <?php echo $cat['icon']; ?>
                    </div>
                    <div class="budget-meta">
                        <div class="bm-name"><?php echo esc($cat['label']); ?></div>
                        <div class="bm-sub"><?php echo formatRupiah($spent); ?> dari <?php echo formatRupiah($budget); ?></div>
                    </div>
                    <div>
                        <?php if ($pct >= 100): ?>
                            <span class="badge badge-danger">OVER</span>
                        <?php elseif ($pct >= 80): ?>
                            <span class="badge badge-warning">HAMPIR</span>
                        <?php else: ?>
                            <span class="badge badge-success">AMAN</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="progress-track">
                    <div class="progress-fill" style="width:<?php echo $pct; ?>%;background:<?php echo $color; ?>"></div>
                </div>
                <div class="progress-labels">
                    <span><?php echo $pct; ?>% terpakai</span>
                    <span>
                        <?php if ($over > 0): ?>
                            <span style="color:var(--danger);">Lebih <?php echo formatRupiah($over); ?></span>
                        <?php else: ?>
                            Sisa <?php echo formatRupiah($remaining); ?>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

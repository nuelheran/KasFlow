<?php
$pageTitle = 'Analisis';
require_once __DIR__ . '/includes/header.php';

$conn  = getConnection();
$uid   = $_SESSION['user_id'];
$month = $_GET['month'] ?? date('Y-m');

// Stats bulan ini
$stmt = $conn->prepare("
    SELECT
        SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS total_exp,
        SUM(CASE WHEN type='income'  THEN amount ELSE 0 END) AS total_inc,
        COUNT(CASE WHEN type='expense' THEN 1 END)           AS count_exp,
        COUNT(CASE WHEN type='income'  THEN 1 END)           AS count_inc,
        AVG(CASE WHEN type='expense' THEN amount END)        AS avg_exp
    FROM transactions WHERE user_id=? AND DATE_FORMAT(date,'%Y-%m')=?
");
$stmt->bind_param('is', $uid, $month);
$stmt->execute();
$s   = $stmt->get_result()->fetch_assoc();
$exp = (int)($s['total_exp'] ?? 0);
$inc = (int)($s['total_inc'] ?? 0);
$avg = (int)($s['avg_exp']   ?? 0);

// Category breakdown bulan ini
$catData = getCategoryData($uid, $month);

// Monthly trend 12 bulan
$monthly12 = getMonthlyData($uid, 12);

// Top categories
$topCats = $conn->prepare("
    SELECT category, SUM(amount) AS total, COUNT(*) AS tx_count
    FROM transactions WHERE user_id=? AND type='expense' AND DATE_FORMAT(date,'%Y-%m')=?
    GROUP BY category ORDER BY total DESC LIMIT 5
");
$topCats->bind_param('is', $uid, $month);
$topCats->execute();
$topCatsResult = $topCats->get_result();

// Top stores bulan ini
$topStores = $conn->prepare("
    SELECT store, SUM(amount) AS total, COUNT(*) AS tx_count
    FROM transactions WHERE user_id=? AND type='expense' AND DATE_FORMAT(date,'%Y-%m')=?
    GROUP BY store ORDER BY total DESC LIMIT 5
");
$topStores->bind_param('is', $uid, $month);
$topStores->execute();
$topStoresResult = $topStores->get_result();

// Insights
$insights = [];
$surplus = $inc - $exp;
if ($surplus < 0)      $insights[] = ['⚠️', 'Pengeluaran melebihi pemasukan bulan ini sebesar '.formatRupiah(abs($surplus)).'.', 'danger'];
elseif ($surplus > 0)  $insights[] = ['✅', 'Surplus '.formatRupiah($surplus).' bulan ini — bagus!', 'success'];
if ($avg > 200000)     $insights[] = ['💡', 'Rata-rata pengeluaran per transaksi '.formatRupiah($avg).'. Pertimbangkan batasan pengeluaran harian.', 'info'];

$budgetCheck = $conn->prepare("
    SELECT b.category, b.amount AS budget, COALESCE(SUM(t.amount),0) AS spent
    FROM budgets b
    LEFT JOIN transactions t ON t.user_id=b.user_id AND t.category=b.category AND DATE_FORMAT(t.date,'%Y-%m')=b.month AND t.type='expense'
    WHERE b.user_id=? AND b.month=?
    GROUP BY b.category, b.amount
    HAVING spent > budget * 0.8
");
$budgetCheck->bind_param('is', $uid, $month);
$budgetCheck->execute();
while ($bc = $budgetCheck->get_result()->fetch_assoc()) {
    $cat   = getCat($bc['category']);
    $pct   = $bc['budget'] > 0 ? round($bc['spent']/$bc['budget']*100) : 0;
    $emoji = $pct >= 100 ? '🔴' : '🟡';
    $insights[] = [$emoji, "Anggaran {$cat['label']} sudah {$pct}% terpakai bulan ini.", $pct >= 100 ? 'danger' : 'warning'];
}
?>

<!-- Filter bulan -->
<div class="card" style="padding:12px 18px;margin-bottom:18px;">
    <form method="GET" style="display:flex;align-items:center;gap:12px;">
        <label style="font-size:12.5px;font-weight:700;color:var(--text-lo);text-transform:uppercase;letter-spacing:.06em;">Bulan:</label>
        <input type="month" name="month" class="form-control" style="width:180px;" value="<?php echo esc($month); ?>">
        <button type="submit" class="btn btn-outline btn-sm">Terapkan</button>
    </form>
</div>

<!-- Stat cards analisis -->
<div class="stat-grid" style="grid-template-columns:repeat(3,1fr);margin-bottom:20px;">
    <div class="stat-card c-expense">
        <div class="corner-glow"></div>
        <div class="label">Total Pengeluaran</div>
        <div class="value"><?php echo formatRupiah($exp); ?></div>
        <div class="sub"><?php echo number_format($s['count_exp']); ?> transaksi</div>
        <div class="stat-icon">📤</div>
    </div>
    <div class="stat-card c-income">
        <div class="corner-glow"></div>
        <div class="label">Total Pemasukan</div>
        <div class="value"><?php echo formatRupiah($inc); ?></div>
        <div class="sub"><?php echo number_format($s['count_inc']); ?> transaksi</div>
        <div class="stat-icon">📥</div>
    </div>
    <div class="stat-card <?php echo $surplus >= 0 ? 'c-surplus' : 'c-deficit'; ?>">
        <div class="corner-glow"></div>
        <div class="label"><?php echo $surplus >= 0 ? 'Surplus' : 'Defisit'; ?></div>
        <div class="value"><?php echo formatRupiah(abs($surplus)); ?></div>
        <div class="sub">Rata-rata pengeluaran: <?php echo formatRupiah($avg); ?>/tx</div>
        <div class="stat-icon"><?php echo $surplus >= 0 ? '📈' : '📉'; ?></div>
    </div>
</div>

<!-- Insights -->
<?php if (!empty($insights)): ?>
<div style="margin-bottom:20px;display:flex;flex-direction:column;gap:10px;">
    <?php foreach ($insights as [$icon, $msg, $type]): ?>
    <div class="alert alert-<?php echo $type; ?>" style="margin:0;">
        <?php echo $icon; ?> <?php echo esc($msg); ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Charts row -->
<div class="grid-2-3">
    <div class="card">
        <div class="card-header"><h3>Tren 12 Bulan</h3></div>
        <div class="chart-container">
            <?php echo barChartSVG($monthly12, 520, 200); ?>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Distribusi Kategori</h3></div>
        <?php if (!empty($catData)): ?>
            <div style="display:flex;justify-content:center;margin-bottom:14px;">
                <?php echo donutSVG($catData, 150); ?>
            </div>
            <div class="chart-legend">
                <?php $tot = array_sum(array_column($catData,'value')); foreach ($catData as $c): $p = $tot>0?round($c['value']/$tot*100):0; ?>
                <div class="legend-item">
                    <div class="legend-dot" style="background:<?php echo esc($c['color']); ?>"></div>
                    <div style="flex:1;min-width:0">
                        <div style="display:flex;justify-content:space-between">
                            <span class="legend-name"><?php echo esc($c['label']); ?></span>
                            <span class="legend-val"><?php echo $p; ?>%</span>
                        </div>
                        <div class="legend-bar" style="width:<?php echo $p; ?>%;background:<?php echo esc($c['color']); ?>"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="chart-empty">Belum ada data bulan ini</div>
        <?php endif; ?>
    </div>
</div>

<!-- Top kategori & toko -->
<div class="grid-2">
    <div class="card">
        <div class="card-header"><h3>Top Kategori Pengeluaran</h3></div>
        <?php if ($topCatsResult->num_rows === 0): ?>
            <div class="chart-empty">Belum ada data</div>
        <?php endif; ?>
        <?php
        $maxTopCat = 0;
        $topCatsArr = [];
        while ($r = $topCatsResult->fetch_assoc()) { $topCatsArr[] = $r; if ($r['total'] > $maxTopCat) $maxTopCat = $r['total']; }
        foreach ($topCatsArr as $r):
            $cat = getCat($r['category']);
            $w   = $maxTopCat > 0 ? round($r['total']/$maxTopCat*100) : 0;
        ?>
        <div style="margin-bottom:14px;">
            <div style="display:flex;justify-content:space-between;margin-bottom:5px;align-items:center;">
                <span style="font-size:13.5px;color:var(--text-hi);font-weight:600;"><?php echo $cat['icon']; ?> <?php echo esc($cat['label']); ?></span>
                <span style="font-size:12px;font-family:var(--font-mono);color:var(--accent-emerald);"><?php echo formatRupiah($r['total']); ?></span>
            </div>
            <div class="progress-track">
                <div class="progress-fill" style="width:<?php echo $w; ?>%;background:<?php echo esc($cat['color']); ?>"></div>
            </div>
            <div style="font-size:11px;color:var(--text-faint);margin-top:3px;"><?php echo $r['tx_count']; ?> transaksi</div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card">
        <div class="card-header"><h3>Top Toko</h3></div>
        <?php if ($topStoresResult->num_rows === 0): ?>
            <div class="chart-empty">Belum ada data</div>
        <?php endif; ?>
        <?php
        $maxStore = 0; $storesArr = [];
        while ($r = $topStoresResult->fetch_assoc()) { $storesArr[] = $r; if ($r['total'] > $maxStore) $maxStore = $r['total']; }
        foreach ($storesArr as $r):
            $w = $maxStore > 0 ? round($r['total']/$maxStore*100) : 0;
        ?>
        <div style="margin-bottom:14px;">
            <div style="display:flex;justify-content:space-between;margin-bottom:5px;align-items:center;">
                <span style="font-size:13.5px;color:var(--text-hi);font-weight:600;"><?php echo esc($r['store']); ?></span>
                <span style="font-size:12px;font-family:var(--font-mono);color:var(--accent-emerald);"><?php echo formatRupiah($r['total']); ?></span>
            </div>
            <div class="progress-track">
                <div class="progress-fill" style="width:<?php echo $w; ?>%;background:var(--accent-green)"></div>
            </div>
            <div style="font-size:11px;color:var(--text-faint);margin-top:3px;"><?php echo $r['tx_count']; ?> transaksi</div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

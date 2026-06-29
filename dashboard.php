<?php
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';

$conn   = getConnection();
$uid    = $_SESSION['user_id'];
$month  = date('Y-m');
$prevM  = date('Y-m', strtotime('first day of last month'));

// ── Stats bulan ini ──
$stmt = $conn->prepare("
    SELECT
        SUM(CASE WHEN type='expense' AND DATE_FORMAT(date,'%Y-%m')=? THEN amount ELSE 0 END) AS cur_expense,
        SUM(CASE WHEN type='income'  AND DATE_FORMAT(date,'%Y-%m')=? THEN amount ELSE 0 END) AS cur_income,
        SUM(CASE WHEN type='expense' AND DATE_FORMAT(date,'%Y-%m')=? THEN amount ELSE 0 END) AS prev_expense,
        SUM(CASE WHEN type='income'  THEN amount ELSE -amount END) AS balance
    FROM transactions WHERE user_id=?
");
$stmt->bind_param('sssi', $month, $month, $prevM, $uid);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$curExp  = (int)($stats['cur_expense']  ?? 0);
$curIn   = (int)($stats['cur_income']   ?? 0);
$prevExp = (int)($stats['prev_expense'] ?? 0);
$balance = (int)($stats['balance']      ?? 0) + 5000000; // initial balance
$surplus = $curIn - $curExp;

// trend vs bulan lalu
$trend = ($prevExp > 0) ? round(($curExp - $prevExp) / $prevExp * 100) : 0;

// ── Recent transactions ──
$recent = $conn->prepare("
    SELECT t.*, GROUP_CONCAT(ti.name ORDER BY ti.id SEPARATOR ', ') AS item_names
    FROM transactions t
    LEFT JOIN transaction_items ti ON ti.transaction_id = t.id
    WHERE t.user_id = ?
    GROUP BY t.id
    ORDER BY t.date DESC, t.id DESC
    LIMIT 8
");
$recent->bind_param('i', $uid);
$recent->execute();
$recentResult = $recent->get_result();

// ── Chart data ──
$monthly = getMonthlyData($uid, 6);
$catData = getCategoryData($uid, $month);
?>

<!-- Stat Cards -->
<div class="stat-grid">
    <div class="stat-card c-balance">
        <div class="corner-glow"></div>
        <div class="tooltip-bubble">Total saldo bersih dari seluruh riwayat pemasukan dikurangi pengeluaran</div>
        <div class="label">Saldo Saat Ini</div>
        <div class="value"><?php echo formatRupiah($balance); ?></div>
        <div class="sub">Total semua akun</div>
        <div class="stat-icon">💰</div>
    </div>
    <div class="stat-card c-expense">
        <div class="corner-glow"></div>
        <div class="tooltip-bubble">
            Total pengeluaran bulan ini<?php if ($trend !== 0): ?> — <?php echo ($trend > 0 ? '↑' : '↓') . abs($trend); ?>% vs bulan lalu<?php endif; ?>
        </div>
        <div class="label">Pengeluaran Bulan Ini</div>
        <div class="value"><?php echo formatRupiah($curExp); ?></div>
        <div class="sub">
            <?php if ($trend !== 0): ?>
                <span style="color:<?php echo $trend > 0 ? 'var(--danger)' : 'var(--success)'; ?>">
                    <?php echo ($trend > 0 ? '↑ ' : '↓ ') . abs($trend); ?>% vs bulan lalu
                </span>
            <?php else: ?>
                Bulan ini
            <?php endif; ?>
        </div>
        <div class="stat-icon">📤</div>
    </div>
    <div class="stat-card c-income">
        <div class="corner-glow"></div>
        <div class="tooltip-bubble">Total pemasukan yang masuk bulan ini dari semua sumber</div>
        <div class="label">Pemasukan Bulan Ini</div>
        <div class="value"><?php echo formatRupiah($curIn); ?></div>
        <div class="sub">Bulan ini</div>
        <div class="stat-icon">📥</div>
    </div>
    <div class="stat-card <?php echo $surplus >= 0 ? 'c-surplus' : 'c-deficit'; ?>">
        <div class="corner-glow"></div>
        <div class="tooltip-bubble"><?php echo $surplus >= 0 ? 'Selisih positif — kamu berhasil menabung bulan ini!' : 'Pengeluaran melebihi pemasukan bulan ini.'; ?></div>
        <div class="label"><?php echo $surplus >= 0 ? 'Surplus' : 'Defisit'; ?></div>
        <div class="value"><?php echo formatRupiah(abs($surplus)); ?></div>
        <div class="sub"><?php echo $surplus >= 0 ? '🎉 Kamu hemat!' : '⚠️ Over budget'; ?></div>
        <div class="stat-icon"><?php echo $surplus >= 0 ? '✅' : '⚠️'; ?></div>
    </div>
</div>

<!-- Charts row -->
<div class="grid-2-3">
    <div class="card">
        <div class="card-header">
            <h3>Tren 6 Bulan Terakhir</h3>
        </div>
        <div class="chart-container">
            <?php echo barChartSVG($monthly, 520, 210); ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Kategori Bulan Ini</h3>
        </div>
        <?php if (!empty($catData)): ?>
            <div style="display:flex;justify-content:center;margin-bottom:16px;">
                <?php echo donutSVG($catData, 150); ?>
            </div>
            <div class="chart-legend">
                <?php
                $totalCat = array_sum(array_column($catData, 'value'));
                foreach (array_slice($catData, 0, 5) as $c):
                    $pct = $totalCat > 0 ? round($c['value'] / $totalCat * 100) : 0;
                ?>
                <div class="legend-item">
                    <div class="legend-dot" style="background:<?php echo esc($c['color']); ?>"></div>
                    <div style="flex:1;min-width:0">
                        <div style="display:flex;justify-content:space-between">
                            <span class="legend-name"><?php echo esc($c['label']); ?></span>
                            <span class="legend-val"><?php echo $pct; ?>%</span>
                        </div>
                        <div class="legend-bar" style="width:<?php echo $pct; ?>%;background:<?php echo esc($c['color']); ?>"></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="chart-empty">Belum ada pengeluaran bulan ini</div>
        <?php endif; ?>
    </div>
</div>

<!-- Recent transactions -->
<div class="card">
    <div class="card-header">
        <h3>Transaksi Terbaru</h3>
        <a href="<?php echo BASE_URL; ?>transactions.php" class="btn btn-sm btn-outline">Lihat Semua</a>
    </div>
    <div class="table-responsive">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Toko / Sumber</th>
                <th>Kategori</th>
                <th>Tipe</th>
                <th style="text-align:right">Jumlah</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($recentResult->num_rows === 0): ?>
            <tr><td colspan="5" class="table-empty">Belum ada transaksi. <a href="<?php echo BASE_URL; ?>transaction_form.php">Tambah sekarang</a></td></tr>
        <?php endif; ?>
        <?php while ($row = $recentResult->fetch_assoc()):
            $cat = getCat($row['category']);
        ?>
            <tr data-href="<?php echo BASE_URL; ?>transaction_form.php?id=<?php echo $row['id']; ?>">
                <td class="mono"><?php echo formatDate($row['date'],'d M Y'); ?></td>
                <td><strong><?php echo esc($row['store']); ?></strong><?php if ($row['source']==='scan'): ?> <span class="text-muted" title="Dari scan nota">📸</span><?php endif; ?></td>
                <td><?php echo categoryBadge($row['category']); ?></td>
                <td><?php echo typeBadge($row['type']); ?></td>
                <td style="text-align:right">
                    <span class="<?php echo $row['type']==='income'?'amount-income':'amount-expense'; ?>">
                        <?php echo ($row['type']==='income'?'+':'-') . formatRupiah($row['amount']); ?>
                    </span>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- CTA tambah transaksi -->
<div class="card flex-between" style="background:linear-gradient(135deg,rgba(34,197,94,0.85),rgba(13,148,136,0.8));border:none;margin-bottom:0;">
    <div>
        <h3 style="color:#fff;margin-bottom:4px;">Catat transaksi baru</h3>
        <div style="color:rgba(255,255,255,.85);font-size:13.5px;">Atau scan nota belanjamu untuk mencatat otomatis.</div>
    </div>
    <div class="flex-gap">
        <a href="<?php echo BASE_URL; ?>scan.php" class="btn btn-outline" style="color:#fff;border-color:rgba(255,255,255,.5);">📸 Scan Nota</a>
        <a href="<?php echo BASE_URL; ?>transaction_form.php" class="btn" style="background:#fff;color:#052e0a;font-weight:700;">+ Tambah Manual</a>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
$pageTitle = 'Transaksi';
require_once __DIR__ . '/includes/header.php';

$conn  = getConnection();
$uid   = $_SESSION['user_id'];

// Filter params
$search  = trim($_GET['q']      ?? '');
$catF    = $_GET['category']    ?? '';
$typeF   = $_GET['type']        ?? '';
$monthF  = $_GET['month']       ?? '';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;

// Build WHERE clause
$where  = "t.user_id = ?";
$params = [$uid]; $types = 'i';

if ($search) { $where .= " AND (t.store LIKE ? OR t.notes LIKE ?)"; $like = "%$search%"; $params[] = $like; $params[] = $like; $types .= 'ss'; }
if ($catF)   { $where .= " AND t.category = ?"; $params[] = $catF; $types .= 's'; }
if ($typeF)  { $where .= " AND t.type = ?";     $params[] = $typeF; $types .= 's'; }
if ($monthF) { $where .= " AND DATE_FORMAT(t.date,'%Y-%m') = ?"; $params[] = $monthF; $types .= 's'; }

// Count
$countStmt = $conn->prepare("SELECT COUNT(*) FROM transactions t WHERE $where");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total     = (int)$countStmt->get_result()->fetch_row()[0];
$totalPages = ceil($total / $perPage);
$offset     = ($page - 1) * $perPage;

// Fetch
$params[] = $perPage; $params[] = $offset; $types .= 'ii';
$stmt = $conn->prepare("
    SELECT t.* FROM transactions t
    WHERE $where
    ORDER BY t.date DESC, t.id DESC
    LIMIT ? OFFSET ?
");
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result();

// Total jumlah filtered
$sumStmt = $conn->prepare("SELECT SUM(CASE WHEN type='income' THEN amount ELSE -amount END) AS net FROM transactions t WHERE $where");
array_pop($params); array_pop($params); $types = substr($types, 0, -2);
$sumStmt->bind_param($types, ...$params);
$sumStmt->execute();
$net = (int)$sumStmt->get_result()->fetch_assoc()['net'];
?>

<!-- Filter & aksi -->
<div class="card" style="padding:16px 20px;margin-bottom:18px;">
    <form method="GET" action="" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
        <div style="flex:1;min-width:180px;">
            <input type="text" name="q" class="form-control" placeholder="Cari toko / catatan…" value="<?php echo esc($search); ?>">
        </div>
        <select name="category" class="form-control" style="width:140px;" data-autosubmit>
            <option value="">Semua Kategori</option>
            <?php foreach (CATEGORIES as $k => $v): ?>
                <option value="<?php echo $k; ?>" <?php echo $catF===$k?'selected':''; ?>><?php echo $v['label']; ?></option>
            <?php endforeach; ?>
        </select>
        <select name="type" class="form-control" style="width:130px;" data-autosubmit>
            <option value="">Semua Tipe</option>
            <option value="expense" <?php echo $typeF==='expense'?'selected':''; ?>>Pengeluaran</option>
            <option value="income"  <?php echo $typeF==='income' ?'selected':''; ?>>Pemasukan</option>
        </select>
        <input type="month" name="month" class="form-control" style="width:150px;" value="<?php echo esc($monthF); ?>">
        <button type="submit" class="btn btn-outline">Cari</button>
        <?php if ($search || $catF || $typeF || $monthF): ?>
            <a href="<?php echo BASE_URL; ?>transactions.php" class="btn btn-outline" style="color:var(--danger);border-color:var(--danger-border);">✕ Reset</a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>transaction_form.php" class="btn btn-primary" style="margin-left:auto;">+ Tambah</a>
    </form>
</div>

<!-- Ringkasan -->
<?php if ($search || $catF || $typeF || $monthF): ?>
<div class="flex-between" style="margin-bottom:12px;padding:0 4px;">
    <span class="text-muted" style="font-size:13px;"><?php echo number_format($total); ?> transaksi ditemukan</span>
    <span style="font-weight:700;font-size:13.5px;<?php echo $net>=0?'color:var(--success)':'color:var(--danger)'; ?>">
        Net: <?php echo ($net >= 0 ? '+' : '') . formatRupiah($net); ?>
    </span>
</div>
<?php endif; ?>

<!-- Tabel -->
<div class="card" style="padding:0;overflow:hidden;">
    <div class="table-responsive">
    <table class="data-table">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Toko / Keterangan</th>
                <th>Kategori</th>
                <th>Tipe</th>
                <th>Sumber</th>
                <th style="text-align:right">Jumlah</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($rows->num_rows === 0): ?>
            <tr><td colspan="7" class="table-empty" style="padding:44px;">
                Tidak ada transaksi<?php echo ($search||$catF||$typeF||$monthF)?' yang sesuai filter':''; ?>.
                <a href="<?php echo BASE_URL; ?>transaction_form.php">Tambah baru</a>
            </td></tr>
        <?php endif; ?>
        <?php while ($row = $rows->fetch_assoc()): ?>
            <tr data-href="<?php echo BASE_URL; ?>transaction_form.php?id=<?php echo $row['id']; ?>">
                <td class="mono"><?php echo formatDate($row['date'],'d M Y'); ?></td>
                <td>
                    <strong><?php echo esc($row['store']); ?></strong>
                    <?php if ($row['notes']): ?>
                        <br><small class="text-muted"><?php echo esc(mb_substr($row['notes'],0,50)); ?></small>
                    <?php endif; ?>
                </td>
                <td><?php echo categoryBadge($row['category']); ?></td>
                <td><?php echo typeBadge($row['type']); ?></td>
                <td>
                    <?php if ($row['source']==='scan'): ?>
                        <span title="Dari scan nota OCR" style="font-size:16px;">📸</span>
                    <?php else: ?>
                        <span class="text-muted" style="font-size:12px;">Manual</span>
                    <?php endif; ?>
                </td>
                <td style="text-align:right">
                    <span class="<?php echo $row['type']==='income'?'amount-income':'amount-expense'; ?>">
                        <?php echo ($row['type']==='income'?'+':'-') . formatRupiah($row['amount']); ?>
                    </span>
                </td>
                <td>
                    <div style="display:flex;gap:6px;" onclick="event.stopPropagation()">
                        <a href="<?php echo BASE_URL; ?>transaction_form.php?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-outline">Edit</a>
                        <form method="POST" action="<?php echo BASE_URL; ?>transaction_delete.php">
                            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-danger"
                                data-confirm="Hapus transaksi dari <?php echo esc($row['store']); ?>?">Hapus</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endwhile; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- Pagination -->
<?php if ($totalPages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['page'=>$page-1])); ?>">‹</a>
    <?php endif; ?>
    <?php for ($p = max(1,$page-2); $p <= min($totalPages,$page+2); $p++): ?>
        <?php if ($p === $page): ?>
            <span class="current"><?php echo $p; ?></span>
        <?php else: ?>
            <a href="?<?php echo http_build_query(array_merge($_GET, ['page'=>$p])); ?>"><?php echo $p; ?></a>
        <?php endif; ?>
    <?php endfor; ?>
    <?php if ($page < $totalPages): ?>
        <a href="?<?php echo http_build_query(array_merge($_GET, ['page'=>$page+1])); ?>">›</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

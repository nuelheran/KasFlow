<?php
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$conn = getConnection();
$uid  = $_SESSION['user_id'];

// ── Filter params ──
$fromMonth = $_GET['from_month'] ?? date('Y-m', strtotime('-5 months'));
$toMonth   = $_GET['to_month']   ?? date('Y-m');
if ($fromMonth > $toMonth) $fromMonth = $toMonth;

// ── SpreadsheetML (XML Spreadsheet 2003) builder ──
// Format XML satu file — tidak butuh ZipArchive. Excel, LibreOffice, Google Sheets semua support.
// $sheets: [['name'=>string, 'rows'=>[[cell,…],…], 'headerRows'=>[ri,…]]]
function buildXLS(array $sheets): string {
    $e = fn($v) => htmlspecialchars((string)$v, ENT_XML1, 'UTF-8');

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
    $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
          . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"'
          . ' xmlns:o="urn:schemas-microsoft-com:office:office">' . "\n";

    // Styles: s0=normal, s1=bold text, s2=bold number (ribuan), s3=number, s4=persen
    $xml .= '<Styles>'
          . '<Style ss:ID="s0"/>'
          . '<Style ss:ID="s1"><Font ss:Bold="1"/></Style>'
          . '<Style ss:ID="s2"><Font ss:Bold="1"/><NumberFormat ss:Format="#,##0"/></Style>'
          . '<Style ss:ID="s3"><NumberFormat ss:Format="#,##0"/></Style>'
          . '<Style ss:ID="s4"><NumberFormat ss:Format="0.0&quot;%&quot;"/></Style>'
          . '</Styles>' . "\n";

    foreach ($sheets as $sh) {
        $headerRows = $sh['headerRows'] ?? [];
        $xml .= '<Worksheet ss:Name="' . $e($sh['name']) . '"><Table>' . "\n";
        foreach ($sh['rows'] as $ri => $row) {
            $isBold = in_array($ri, $headerRows);
            $xml .= '<Row>';
            foreach ($row as $cell) {
                if ($cell === null || $cell === '') {
                    $xml .= '<Cell><Data ss:Type="String"></Data></Cell>';
                } elseif (is_float($cell)) {
                    $style = $isBold ? 's2' : 's4';
                    $xml .= '<Cell ss:StyleID="' . $style . '"><Data ss:Type="Number">' . $cell . '</Data></Cell>';
                } elseif (is_int($cell)) {
                    $style = $isBold ? 's2' : 's3';
                    $xml .= '<Cell ss:StyleID="' . $style . '"><Data ss:Type="Number">' . $cell . '</Data></Cell>';
                } else {
                    $style = $isBold ? 's1' : 's0';
                    $xml .= '<Cell ss:StyleID="' . $style . '"><Data ss:Type="String">' . $e($cell) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>' . "\n";
        }
        $xml .= '</Table></Worksheet>' . "\n";
    }
    $xml .= '</Workbook>';
    return $xml;
}

// ────────────────────────────────────────────────────────────
// Export handler — stream file XLSX dan exit
// ────────────────────────────────────────────────────────────
if (isset($_GET['export'])) {
    $monthNames = ['01'=>'Januari','02'=>'Februari','03'=>'Maret','04'=>'April',
                   '05'=>'Mei','06'=>'Juni','07'=>'Juli','08'=>'Agustus',
                   '09'=>'September','10'=>'Oktober','11'=>'November','12'=>'Desember'];

    // 1. Ringkasan bulanan
    $stM = $conn->prepare("
        SELECT DATE_FORMAT(date,'%Y-%m') AS mo,
               SUM(CASE WHEN type='income'  THEN amount ELSE 0 END) AS income,
               SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS expense
        FROM transactions WHERE user_id=? AND DATE_FORMAT(date,'%Y-%m') BETWEEN ? AND ?
        GROUP BY mo ORDER BY mo
    ");
    $stM->bind_param('iss', $uid, $fromMonth, $toMonth);
    $stM->execute();
    $mRows = $stM->get_result()->fetch_all(MYSQLI_ASSOC);
    $stM->close();

    // 2. Detail transaksi
    $stT = $conn->prepare("
        SELECT date, store, category, type, amount, notes, source
        FROM transactions WHERE user_id=? AND DATE_FORMAT(date,'%Y-%m') BETWEEN ? AND ?
        ORDER BY date DESC, id DESC
    ");
    $stT->bind_param('iss', $uid, $fromMonth, $toMonth);
    $stT->execute();
    $txRows = $stT->get_result()->fetch_all(MYSQLI_ASSOC);
    $stT->close();

    // 3. Kategori
    $stC = $conn->prepare("
        SELECT category, SUM(amount) AS total
        FROM transactions WHERE user_id=? AND type='expense' AND DATE_FORMAT(date,'%Y-%m') BETWEEN ? AND ?
        GROUP BY category ORDER BY total DESC
    ");
    $stC->bind_param('iss', $uid, $fromMonth, $toMonth);
    $stC->execute();
    $catRows = $stC->get_result()->fetch_all(MYSQLI_ASSOC);
    $stC->close();

    // ── Sheet 1: Ringkasan ──
    $totalIn  = (int)array_sum(array_column($mRows, 'income'));
    $totalOut = (int)array_sum(array_column($mRows, 'expense'));
    $s1 = [
        ['KasFlow — Laporan Keuangan Pribadi'],
        ['Periode : ' . $fromMonth . ' s.d. ' . $toMonth],
        ['Diekspor: ' . date('d M Y, H:i')],
        [],
        ['RINGKASAN BULANAN'],
        ['Bulan', 'Pemasukan (Rp)', 'Pengeluaran (Rp)', 'Surplus / Defisit (Rp)'],
    ];
    $hdr1 = [0, 4, 5];
    foreach ($mRows as $m) {
        [$y, $mo] = explode('-', $m['mo']);
        $s1[] = [
            ($monthNames[$mo] ?? $mo) . ' ' . $y,
            (int)$m['income'],
            (int)$m['expense'],
            (int)$m['income'] - (int)$m['expense'],
        ];
    }
    $s1[] = [];
    $s1[] = ['TOTAL', $totalIn, $totalOut, $totalIn - $totalOut];
    $hdr1[] = count($s1) - 1;

    // ── Sheet 2: Detail Transaksi ──
    $s2 = [
        ['DETAIL TRANSAKSI'],
        ['No', 'Tanggal', 'Toko / Sumber', 'Kategori', 'Tipe', 'Jumlah (Rp)', 'Catatan', 'Sumber Data'],
    ];
    foreach ($txRows as $i => $tx) {
        $cat  = getCat($tx['category']);
        $s2[] = [
            $i + 1,
            $tx['date'],
            $tx['store'],
            $cat['label'],
            $tx['type'] === 'income' ? 'Pemasukan' : 'Pengeluaran',
            (int)$tx['amount'],
            $tx['notes'] ?? '',
            $tx['source'] === 'scan' ? 'Scan OCR' : 'Manual',
        ];
    }

    // ── Sheet 3: Kategori ──
    $totalCat = (int)array_sum(array_column($catRows, 'total'));
    $s3 = [
        ['ANALISIS PENGELUARAN PER KATEGORI'],
        ['Kategori', 'Total Pengeluaran (Rp)', 'Persentase (%)'],
    ];
    foreach ($catRows as $c) {
        $cat  = getCat($c['category']);
        $pct  = $totalCat > 0 ? round((int)$c['total'] / $totalCat * 100, 1) : 0.0;
        $s3[] = [$cat['label'], (int)$c['total'], $pct];
    }
    $s3[] = [];
    $s3[] = ['TOTAL', $totalCat, 100.0];
    $hdr3 = [0, 1, count($s3) - 1];

    $sheets = [
        ['name'=>'Ringkasan',        'rows'=>$s1, 'headerRows'=>$hdr1, 'colWidths'=>[30,18,18,22]],
        ['name'=>'Detail Transaksi', 'rows'=>$s2, 'headerRows'=>[0,1], 'colWidths'=>[5,14,30,20,14,16,32,12]],
        ['name'=>'Per Kategori',     'rows'=>$s3, 'headerRows'=>$hdr3, 'colWidths'=>[26,22,16]],
    ];

    $xlsContent = buildXLS($sheets);
    $filename   = 'KasFlow_Laporan_' . $fromMonth . '_sd_' . $toMonth . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($xlsContent));
    header('Cache-Control: max-age=0');
    echo $xlsContent;
    exit;
}

// ────────────────────────────────────────────────────────────
// Preview data untuk tampilan halaman
// ────────────────────────────────────────────────────────────
$stPrev = $conn->prepare("
    SELECT DATE_FORMAT(date,'%Y-%m') AS mo,
           SUM(CASE WHEN type='income'  THEN amount ELSE 0 END) AS income,
           SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS expense
    FROM transactions WHERE user_id=? AND DATE_FORMAT(date,'%Y-%m') BETWEEN ? AND ?
    GROUP BY mo ORDER BY mo
");
$stPrev->bind_param('iss', $uid, $fromMonth, $toMonth);
$stPrev->execute();
$prevR    = $stPrev->get_result();
$prevRows = $prevR->fetch_all(MYSQLI_ASSOC);
$prevR->free(); $stPrev->close();

$totalIn  = (int)array_sum(array_column($prevRows, 'income'));
$totalOut = (int)array_sum(array_column($prevRows, 'expense'));
$net      = $totalIn - $totalOut;

$stCnt = $conn->prepare("SELECT COUNT(*) AS c FROM transactions WHERE user_id=? AND DATE_FORMAT(date,'%Y-%m') BETWEEN ? AND ?");
$stCnt->bind_param('iss', $uid, $fromMonth, $toMonth);
$stCnt->execute();
$cntR     = $stCnt->get_result();
$txCount  = (int)$cntR->fetch_assoc()['c'];
$cntR->free(); $stCnt->close();

$monthNames = ['01'=>'Jan','02'=>'Feb','03'=>'Mar','04'=>'Apr','05'=>'Mei','06'=>'Jun',
               '07'=>'Jul','08'=>'Agu','09'=>'Sep','10'=>'Okt','11'=>'Nov','12'=>'Des'];

$pageTitle = 'Report';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Filter & Export bar -->
<div class="card" style="padding:14px 18px;margin-bottom:18px;">
    <form method="GET" action="" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
        <label style="font-size:12px;font-weight:700;color:var(--text-lo);text-transform:uppercase;letter-spacing:.06em;white-space:nowrap;">Dari</label>
        <input type="month" name="from_month" class="form-control" style="width:160px;" value="<?php echo esc($fromMonth); ?>">
        <label style="font-size:12px;font-weight:700;color:var(--text-lo);text-transform:uppercase;letter-spacing:.06em;white-space:nowrap;">Sampai</label>
        <input type="month" name="to_month"   class="form-control" style="width:160px;" value="<?php echo esc($toMonth); ?>">
        <button type="submit" class="btn btn-outline btn-sm">🔍 Filter</button>
        <a href="?from_month=<?php echo esc($fromMonth); ?>&to_month=<?php echo esc($toMonth); ?>&export=1"
           class="btn btn-primary btn-sm" style="margin-left:auto;">
            📥 Export Excel (.xls)
        </a>
    </form>
</div>

<!-- Stat cards -->
<div class="stat-grid" style="margin-bottom:18px;">
    <div class="stat-card">
        <div class="label">Total Pemasukan</div>
        <div class="value c-income"><?php echo formatRupiah($totalIn); ?></div>
        <div class="sub-label">Periode <?php echo esc($fromMonth); ?> – <?php echo esc($toMonth); ?></div>
    </div>
    <div class="stat-card">
        <div class="label">Total Pengeluaran</div>
        <div class="value c-expense"><?php echo formatRupiah($totalOut); ?></div>
        <div class="sub-label">Periode <?php echo esc($fromMonth); ?> – <?php echo esc($toMonth); ?></div>
    </div>
    <div class="stat-card">
        <div class="label"><?php echo $net >= 0 ? 'Surplus' : 'Defisit'; ?></div>
        <div class="value <?php echo $net >= 0 ? 'c-income' : 'c-expense'; ?>"><?php echo formatRupiah(abs($net)); ?></div>
        <div class="sub-label">Selisih pemasukan & pengeluaran</div>
    </div>
    <div class="stat-card">
        <div class="label">Jumlah Transaksi</div>
        <div class="value c-balance"><?php echo number_format($txCount); ?></div>
        <div class="sub-label">Dalam rentang periode</div>
    </div>
</div>

<!-- Tabel ringkasan bulanan -->
<div class="card">
    <div class="card-header">
        <h3>📅 Ringkasan Bulanan</h3>
        <span style="font-size:12px;color:var(--text-lo);"><?php echo count($prevRows); ?> bulan</span>
    </div>
    <?php if (empty($prevRows)): ?>
    <div class="chart-empty">
        <div style="font-size:36px;margin-bottom:10px;">📭</div>
        Tidak ada transaksi pada periode yang dipilih.
    </div>
    <?php else: ?>
    <div class="table-responsive">
    <table class="data-table">
        <thead>
            <tr>
                <th>Bulan</th>
                <th style="text-align:right;">Pemasukan</th>
                <th style="text-align:right;">Pengeluaran</th>
                <th style="text-align:right;">Surplus / Defisit</th>
                <th style="text-align:right;">% Pengeluaran</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($prevRows as $m):
            [$y, $mo] = explode('-', $m['mo']);
            $in   = (int)$m['income'];
            $out  = (int)$m['expense'];
            $diff = $in - $out;
            $pct  = $in > 0 ? round($out / $in * 100) : 0;
        ?>
            <tr>
                <td><strong><?php echo esc(($monthNames[$mo] ?? $mo) . ' ' . $y); ?></strong></td>
                <td style="text-align:right;color:var(--accent-green);"><?php echo formatRupiah($in); ?></td>
                <td style="text-align:right;color:var(--danger);"><?php echo formatRupiah($out); ?></td>
                <td style="text-align:right;font-weight:600;color:<?php echo $diff>=0?'var(--accent-green)':'var(--danger)'; ?>">
                    <?php echo ($diff >= 0 ? '+' : '') . formatRupiah($diff); ?>
                </td>
                <td style="text-align:right;">
                    <span style="font-size:12px;color:<?php echo $pct>80?'var(--danger)':($pct>60?'var(--warning)':'var(--text-lo)'); ?>;">
                        <?php echo $pct; ?>%
                    </span>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr style="font-weight:700;border-top:2px solid var(--glass-border);">
                <td>TOTAL</td>
                <td style="text-align:right;color:var(--accent-green);"><?php echo formatRupiah($totalIn); ?></td>
                <td style="text-align:right;color:var(--danger);"><?php echo formatRupiah($totalOut); ?></td>
                <td style="text-align:right;color:<?php echo $net>=0?'var(--accent-green)':'var(--danger)'; ?>;">
                    <?php echo ($net>=0?'+':'') . formatRupiah($net); ?>
                </td>
                <td style="text-align:right;color:var(--text-lo);">
                    <?php echo $totalIn>0 ? round($totalOut/$totalIn*100) : 0; ?>%
                </td>
            </tr>
        </tfoot>
    </table>
    </div>

    <div style="margin-top:18px;padding-top:16px;border-top:1px solid var(--glass-border-soft);display:flex;justify-content:flex-end;">
        <a href="?from_month=<?php echo esc($fromMonth); ?>&to_month=<?php echo esc($toMonth); ?>&export=1"
           class="btn btn-primary">
            📥 Download Laporan Excel (.xlsx)
        </a>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

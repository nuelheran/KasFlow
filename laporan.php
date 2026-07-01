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
// Tidak butuh ZipArchive. Support: table header styling, AutoFilter, column widths, total rows.
// $sheets: [
//   'name'       => string,
//   'rows'       => [[cell, …], …],
//   'titleRows'  => [ri, …]   — baris judul/section (bold, tanpa bg khusus)
//   'tableHeader'=> ri        — index baris header tabel (dark bg + green text + filter)
//   'totalRows'  => [ri, …]   — baris TOTAL (bold + bg gelap)
//   'colWidths'  => [pt, …]   — lebar kolom dalam points
// ]
function buildXLS(array $sheets): string {
    $e = fn($v) => htmlspecialchars((string)$v, ENT_XML1, 'UTF-8');

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
    $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
          . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"'
          . ' xmlns:o="urn:schemas-microsoft-com:office:office"'
          . ' xmlns:x="urn:schemas-microsoft-com:office:excel">' . "\n";

    // Border helper — thin border semua sisi
    $border = '<Borders>'
            . '<Border ss:Position="Top"    ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#2d4a2d"/>'
            . '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#2d4a2d"/>'
            . '<Border ss:Position="Left"   ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#2d4a2d"/>'
            . '<Border ss:Position="Right"  ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#2d4a2d"/>'
            . '</Borders>';
    $borderHeader = '<Borders>'
            . '<Border ss:Position="Top"    ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#4ade80"/>'
            . '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#4ade80"/>'
            . '<Border ss:Position="Left"   ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#4ade80"/>'
            . '<Border ss:Position="Right"  ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#4ade80"/>'
            . '</Borders>';
    $borderTotal = '<Borders>'
            . '<Border ss:Position="Top"    ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#4ade80"/>'
            . '<Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#4ade80"/>'
            . '<Border ss:Position="Left"   ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#4ade80"/>'
            . '<Border ss:Position="Right"  ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#4ade80"/>'
            . '</Borders>';

    $xml .= '<Styles>'
          // normal + border
          . '<Style ss:ID="s0">' . $border . '</Style>'
          // bold text (judul section) — tanpa border
          . '<Style ss:ID="s1"><Font ss:Bold="1" ss:Size="12"/></Style>'
          // table header: bg gelap + text hijau + bold + center + border hijau tebal
          . '<Style ss:ID="sH">'
          .   '<Font ss:Bold="1" ss:Color="#4ade80" ss:Size="11"/>'
          .   '<Interior ss:Color="#0d1f0f" ss:Pattern="Solid"/>'
          .   '<Alignment ss:Horizontal="Center" ss:Vertical="Center"/>'
          .   $borderHeader
          . '</Style>'
          // data number (ribuan) + border
          . '<Style ss:ID="s3"><NumberFormat ss:Format="#,##0"/>' . $border . '</Style>'
          // data persen + border
          . '<Style ss:ID="s4"><NumberFormat ss:Format="0.0&quot;%&quot;"/>' . $border . '</Style>'
          // total row number: bg gelap + teks putih terang + bold + border hijau
          . '<Style ss:ID="sT">'
          .   '<Font ss:Bold="1" ss:Color="#ffffff" ss:Size="11"/>'
          .   '<Interior ss:Color="#0a2010" ss:Pattern="Solid"/>'
          .   '<NumberFormat ss:Format="#,##0"/>'
          .   $borderTotal
          . '</Style>'
          // total row text: bg gelap + teks putih terang + bold
          . '<Style ss:ID="sTx">'
          .   '<Font ss:Bold="1" ss:Color="#ffffff" ss:Size="11"/>'
          .   '<Interior ss:Color="#0a2010" ss:Pattern="Solid"/>'
          .   $borderTotal
          . '</Style>'
          // total row persen: bg gelap + teks putih terang + bold
          . '<Style ss:ID="sTp">'
          .   '<Font ss:Bold="1" ss:Color="#ffffff" ss:Size="11"/>'
          .   '<Interior ss:Color="#0a2010" ss:Pattern="Solid"/>'
          .   '<NumberFormat ss:Format="0.0&quot;%&quot;"/>'
          .   $borderTotal
          . '</Style>'
          . '</Styles>' . "\n";

    foreach ($sheets as $sh) {
        $titleRows   = $sh['titleRows']   ?? [];
        $tableHeader = $sh['tableHeader'] ?? -1;
        $totalRows   = $sh['totalRows']   ?? [];
        $colWidths   = $sh['colWidths']   ?? [];

        $xml .= '<Worksheet ss:Name="' . $e($sh['name']) . '">' . "\n";
        $xml .= '<Table>' . "\n";

        if ($colWidths) {
            foreach ($colWidths as $w) {
                $xml .= '<Column ss:Width="' . $w . '"/>' . "\n";
            }
        }

        // Hitung jumlah kolom dari baris header (untuk mengisi baris kosong)
        $numCols = 0;
        foreach ($sh['rows'] as $r) { if (count($r) > $numCols) $numCols = count($r); }

        foreach ($sh['rows'] as $ri => $row) {
            $isTitle  = in_array($ri, $titleRows);
            $isHeader = ($ri === $tableHeader);
            $isTotal  = in_array($ri, $totalRows);

            // Pad baris pendek agar jumlah cell sama dengan kolom terlebar
            while (count($row) < $numCols) $row[] = '';

            $rowH = $isHeader ? ' ss:Height="22"' : ($isTitle ? ' ss:Height="20"' : '');
            $xml .= '<Row' . $rowH . '>';

            foreach ($row as $cell) {
                $isFormula = is_string($cell) && isset($cell[0]) && $cell[0] === '=';

                if ($isHeader) {
                    $xml .= '<Cell ss:StyleID="sH"><Data ss:Type="String">' . $e((string)$cell) . '</Data></Cell>';
                } elseif ($isTotal) {
                    if ($isFormula) {
                        // formula di baris total — pakai sT (number bold putih), cached value 0
                        $xml .= '<Cell ss:StyleID="sT" ss:Formula="' . $e($cell) . '"><Data ss:Type="Number">0</Data></Cell>';
                    } elseif (is_int($cell))     $xml .= '<Cell ss:StyleID="sT"><Data ss:Type="Number">' . $cell . '</Data></Cell>';
                    elseif (is_float($cell))      $xml .= '<Cell ss:StyleID="sTp"><Data ss:Type="Number">' . $cell . '</Data></Cell>';
                    else                          $xml .= '<Cell ss:StyleID="sTx"><Data ss:Type="String">' . $e((string)$cell) . '</Data></Cell>';
                } elseif ($isTitle) {
                    $xml .= '<Cell ss:StyleID="s1"><Data ss:Type="String">' . $e((string)$cell) . '</Data></Cell>';
                } elseif ($cell === null || $cell === '') {
                    $xml .= '<Cell ss:StyleID="s0"><Data ss:Type="String"></Data></Cell>';
                } elseif ($isFormula) {
                    $xml .= '<Cell ss:StyleID="s3" ss:Formula="' . $e($cell) . '"><Data ss:Type="Number">0</Data></Cell>';
                } elseif (is_int($cell)) {
                    $xml .= '<Cell ss:StyleID="s3"><Data ss:Type="Number">' . $cell . '</Data></Cell>';
                } elseif (is_float($cell)) {
                    $xml .= '<Cell ss:StyleID="s4"><Data ss:Type="Number">' . $cell . '</Data></Cell>';
                } else {
                    $xml .= '<Cell ss:StyleID="s0"><Data ss:Type="String">' . $e((string)$cell) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>' . "\n";
        }

        $xml .= '</Table>' . "\n";

        // AutoFilter pada baris tableHeader (1-based)
        if ($tableHeader >= 0 && !empty($sh['rows'][$tableHeader])) {
            $nCols  = count($sh['rows'][$tableHeader]);
            $r1base = $tableHeader + 1;
            $xml .= '<x:AutoFilter x:Range="R' . $r1base . 'C1:R' . $r1base . 'C' . $nCols . '"/>' . "\n";
        }

        $xml .= '</Worksheet>' . "\n";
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
    // row 0=judul, 1=periode, 2=tanggal ekspor, 3=kosong, 4=section, 5=header tabel, 6+=data, last=total
    $s1 = [
        ['KasFlow — Laporan Keuangan Pribadi'],   // 0
        ['Periode : ' . $fromMonth . ' s.d. ' . $toMonth], // 1
        ['Diekspor : ' . date('d M Y, H:i')],    // 2
        [],                                        // 3
        ['RINGKASAN BULANAN'],                     // 4
        ['Bulan', 'Pemasukan (Rp)', 'Pengeluaran (Rp)', 'Surplus / Defisit (Rp)'], // 5 ← table header
    ];
    foreach ($mRows as $m) {
        [$y, $mo] = explode('-', $m['mo']);
        $s1[] = [
            ($monthNames[$mo] ?? $mo) . ' ' . $y,
            (int)$m['income'],
            (int)$m['expense'],
            (int)$m['income'] - (int)$m['expense'],
        ];
    }
    // Baris TOTAL Sheet 1 — formula R1C1 (SpreadsheetML tidak support A1 notation)
    // Header tabel di baris ke-6 (1-based), data mulai baris ke-7
    $s1DataFirst = 7;
    $s1DataLast  = 6 + count($mRows);
    $s1TotalRow  = $s1DataLast + 1; // baris TOTAL itu sendiri (1-based)
    $s1[] = [
        'TOTAL',
        '=SUM(R' . $s1DataFirst . 'C2:R' . $s1DataLast . 'C2)',   // Pemasukan (col B=C2)
        '=SUM(R' . $s1DataFirst . 'C3:R' . $s1DataLast . 'C3)',   // Pengeluaran (col C=C3)
        '=R' . $s1TotalRow . 'C2-R' . $s1TotalRow . 'C3',         // Surplus = B_total - C_total
    ];

    // ── Sheet 2: Detail Transaksi ──
    // row 0=section, 1=header tabel, 2+=data
    $s2 = [
        ['DETAIL TRANSAKSI'],  // 0
        ['No', 'Tanggal', 'Toko / Sumber', 'Kategori', 'Tipe', 'Jumlah (Rp)', 'Catatan', 'Sumber Data'], // 1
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

    // ── Sheet 3: Per Kategori ──
    // row 0=section, 1=header tabel, 2+=data, last=total
    $totalCat = (int)array_sum(array_column($catRows, 'total'));
    $s3 = [
        ['ANALISIS PENGELUARAN PER KATEGORI'], // 0
        ['Kategori', 'Total Pengeluaran (Rp)', 'Persentase (%)'], // 1
    ];
    foreach ($catRows as $c) {
        $cat  = getCat($c['category']);
        $pct  = $totalCat > 0 ? round((int)$c['total'] / $totalCat * 100, 1) : 0.0;
        $s3[] = [$cat['label'], (int)$c['total'], $pct];
    }
    // Baris TOTAL Sheet 3 — formula R1C1
    // Header tabel di baris ke-2 (1-based), data mulai baris ke-3
    $s3DataFirst = 3;
    $s3DataLast  = 2 + count($catRows);
    $s3[] = [
        'TOTAL',
        '=SUM(R' . $s3DataFirst . 'C2:R' . $s3DataLast . 'C2)',   // Total Pengeluaran (col B=C2)
        '=SUM(R' . $s3DataFirst . 'C3:R' . $s3DataLast . 'C3)',   // Persentase (col C=C3)
    ];

    $sheets = [
        [
            'name'        => 'Ringkasan',
            'rows'        => $s1,
            'titleRows'   => [0, 1, 2, 4],
            'tableHeader' => 5,
            'totalRows'   => [count($s1) - 1],
            'colWidths'   => [160, 130, 130, 150],
        ],
        [
            'name'        => 'Detail Transaksi',
            'rows'        => $s2,
            'titleRows'   => [0],
            'tableHeader' => 1,
            'totalRows'   => [],
            'colWidths'   => [40, 80, 180, 110, 90, 110, 200, 80],
        ],
        [
            'name'        => 'Per Kategori',
            'rows'        => $s3,
            'titleRows'   => [0],
            'tableHeader' => 1,
            'totalRows'   => [count($s3) - 1],
            'colWidths'   => [160, 140, 100],
        ],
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

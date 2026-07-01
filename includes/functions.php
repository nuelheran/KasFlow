<?php
/**
 * KasFlow — Helper Functions
 */

require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ----------------------------------------------------------------
// Auth helpers
// ----------------------------------------------------------------
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . 'login.php');
        exit;
    }
}

function currentUser() {
    static $user = null;
    if ($user === null && isLoggedIn()) {
        $conn = getConnection();
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param('i', $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $user   = $result->fetch_assoc();
        $result->free();
        $stmt->close();
    }
    return $user;
}

// ----------------------------------------------------------------
// General helpers
// ----------------------------------------------------------------
function esc($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function formatRupiah($amount) {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function formatDate($date, $format = 'd M Y') {
    if (empty($date)) return '-';
    return date($format, strtotime($date));
}

function formatDateTime($date, $format = 'd M Y H:i') {
    if (empty($date)) return '-';
    return date($format, strtotime($date));
}

function flash($key, $message = null) {
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return;
    }
    if (isset($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    return null;
}

// ----------------------------------------------------------------
// KasFlow-specific helpers
// ----------------------------------------------------------------
define('CATEGORIES', [
    'makanan'       => ['label' => 'Makanan & Minuman', 'icon' => '🍽️',  'color' => '#f97316'],
    'belanja'       => ['label' => 'Belanja Harian',    'icon' => '🛒',  'color' => '#3b82f6'],
    'transportasi'  => ['label' => 'Transportasi',      'icon' => '🚗',  'color' => '#8b5cf6'],
    'kesehatan'     => ['label' => 'Kesehatan',         'icon' => '💊',  'color' => '#ef4444'],
    'hiburan'       => ['label' => 'Hiburan',           'icon' => '🎮',  'color' => '#ec4899'],
    'pendidikan'    => ['label' => 'Pendidikan',        'icon' => '📚',  'color' => '#0ea5e9'],
    'tagihan'       => ['label' => 'Tagihan & Utilitas','icon' => '💡',  'color' => '#eab308'],
    'fashion'       => ['label' => 'Fashion',           'icon' => '👗',  'color' => '#a855f7'],
    'rumah'         => ['label' => 'Rumah Tangga',      'icon' => '🏠',  'color' => '#14b8a6'],
    'lainnya'       => ['label' => 'Lainnya',           'icon' => '📦',  'color' => '#6b7280'],
]);

function getUserCategories(int $uid): array {
    $conn = getConnection();
    $conn->query("CREATE TABLE IF NOT EXISTS user_categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        slug VARCHAR(64) NOT NULL,
        label VARCHAR(100) NOT NULL,
        icon VARCHAR(20) NOT NULL DEFAULT '📦',
        color VARCHAR(7) NOT NULL DEFAULT '#6b7280',
        UNIQUE KEY uniq_user_slug (user_id, slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $stmt = $conn->prepare("SELECT slug, label, icon, color FROM user_categories WHERE user_id=? ORDER BY id");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $result = $stmt->get_result();
    $cats = [];
    while ($r = $result->fetch_assoc()) {
        $cats[$r['slug']] = ['label'=>$r['label'], 'icon'=>$r['icon'], 'color'=>$r['color']];
    }
    $result->free(); $stmt->close();
    return $cats;
}

function getAllCategories(int $uid): array {
    return CATEGORIES + getUserCategories($uid);
}

function getCat($id, array $extra = []) {
    static $userCats = null;
    if ($userCats === null) {
        $userCats = isLoggedIn() ? getUserCategories((int)$_SESSION['user_id']) : [];
    }
    $cats = CATEGORIES + $userCats + $extra;
    return $cats[$id] ?? $cats['lainnya'];
}

function categoryBadge($id) {
    $cat = getCat($id);
    return '<span class="cat-tag">' . $cat['icon'] . ' ' . esc($cat['label']) . '</span>';
}

function typeBadge($type) {
    if ($type === 'income') {
        return '<span class="badge badge-success" style="white-space:nowrap;">📥 Pemasukan</span>';
    }
    return '<span class="badge badge-danger" style="white-space:nowrap;">📤 Pengeluaran</span>';
}

// ----------------------------------------------------------------
// SVG Chart Generators
// ----------------------------------------------------------------
function barChartSVG($data, $w = 520, $h = 210) {
    if (empty($data)) return '<div class="chart-empty">Belum ada data</div>';
    $pad = ['l' => 58, 'r' => 10, 't' => 14, 'b' => 26];
    $cw  = $w - $pad['l'] - $pad['r'];
    $ch  = $h - $pad['t'] - $pad['b'];
    $max = 1;
    foreach ($data as $d) {
        $max = max($max, $d['income'] ?? 0, $d['expense'] ?? 0);
    }
    $n   = count($data);
    $gap = $cw / max($n, 1);
    $bw  = max(6, floor($gap * 0.28));
    $svg = '<svg width="100%" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" xmlns="http://www.w3.org/2000/svg">';
    // Grid lines
    for ($i = 0; $i <= 4; $i++) {
        $y = $pad['t'] + $ch - ($ch * $i / 4);
        $v = $max * $i / 4;
        $lbl = $v >= 1000000 ? number_format($v/1000000,1).'Jt' : ($v >= 1000 ? number_format($v/1000,0).'K' : $v);
        $svg .= '<line x1="' . $pad['l'] . '" y1="' . $y . '" x2="' . ($w - $pad['r']) . '" y2="' . $y . '" stroke="rgba(255,255,255,0.07)" stroke-width="1"/>';
        $svg .= '<text x="' . ($pad['l'] - 5) . '" y="' . ($y + 4) . '" text-anchor="end" font-size="9" fill="#5d6a89">' . esc($lbl) . '</text>';
    }
    foreach ($data as $i => $d) {
        $cx = $pad['l'] + $i * $gap + $gap / 2;
        $ih = $max > 0 ? ($d['income'] ?? 0) / $max * $ch : 0;
        $eh = $max > 0 ? ($d['expense'] ?? 0) / $max * $ch : 0;
        // Income bar
        $iy = $pad['t'] + $ch - $ih;
        $svg .= '<rect x="' . ($cx - $bw - 2) . '" y="' . $iy . '" width="' . $bw . '" height="' . max(2, $ih) . '" rx="4" fill="#4ade80" opacity="0.85"/>';
        // Expense bar
        $ey = $pad['t'] + $ch - $eh;
        $svg .= '<rect x="' . ($cx + 2) . '" y="' . $ey . '" width="' . $bw . '" height="' . max(2, $eh) . '" rx="4" fill="#fb7185" opacity="0.85"/>';
        // Label
        $svg .= '<text x="' . $cx . '" y="' . ($h - 5) . '" text-anchor="middle" font-size="9" fill="#5d6a89">' . esc($d['label'] ?? '') . '</text>';
    }
    // Legend
    $svg .= '<circle cx="' . ($w - 100) . '" cy="' . ($pad['t'] + 5) . '" r="5" fill="#4ade80"/>';
    $svg .= '<text x="' . ($w - 92) . '" y="' . ($pad['t'] + 9) . '" font-size="9" fill="#8b97b3">Pemasukan</text>';
    $svg .= '<circle cx="' . ($w - 42) . '" cy="' . ($pad['t'] + 5) . '" r="5" fill="#fb7185"/>';
    $svg .= '<text x="' . ($w - 34) . '" y="' . ($pad['t'] + 9) . '" font-size="9" fill="#8b97b3">Pengeluaran</text>';
    $svg .= '</svg>';
    return $svg;
}

function donutSVG($data, $size = 160) {
    if (empty($data)) return '<div class="chart-empty">Belum ada data</div>';
    $total = array_sum(array_column($data, 'value'));
    if ($total <= 0) return '<div class="chart-empty">Belum ada pengeluaran</div>';
    $cx = $size / 2; $cy = $size / 2;
    $r  = $size * 0.38; $ri = $size * 0.22;
    $svg = '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '" xmlns="http://www.w3.org/2000/svg">';
    $angle = -M_PI / 2;
    foreach ($data as $d) {
        $frac  = $d['value'] / $total;
        $sweep = $frac * 2 * M_PI;
        if ($sweep < 0.01) { $angle += $sweep; continue; }
        $x1 = $cx + $r  * cos($angle); $y1 = $cy + $r  * sin($angle);
        $x2 = $cx + $r  * cos($angle + $sweep); $y2 = $cy + $r * sin($angle + $sweep);
        $xi1= $cx + $ri * cos($angle); $yi1= $cy + $ri * sin($angle);
        $xi2= $cx + $ri * cos($angle + $sweep); $yi2= $cy + $ri * sin($angle + $sweep);
        $lg = $sweep > M_PI ? 1 : 0;
        $svg .= '<path d="M' . round($xi1,2) . ',' . round($yi1,2) . ' L' . round($x1,2) . ',' . round($y1,2)
              . ' A' . $r . ',' . $r . ',0,' . $lg . ',1,' . round($x2,2) . ',' . round($y2,2)
              . ' L' . round($xi2,2) . ',' . round($yi2,2)
              . ' A' . $ri . ',' . $ri . ',0,' . $lg . ',0,' . round($xi1,2) . ',' . round($yi1,2) . ' Z"'
              . ' fill="' . esc($d['color']) . '"/>';
        $angle += $sweep;
    }
    $svg .= '</svg>';
    return $svg;
}

// ----------------------------------------------------------------
// Data helpers
// ----------------------------------------------------------------
function getMonthlyData($userId, $months = 6) {
    $conn = getConnection();
    $stmt = $conn->prepare("
        SELECT DATE_FORMAT(date,'%Y-%m') AS mo,
               SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS income,
               SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS expense
        FROM transactions WHERE user_id=?
        GROUP BY mo ORDER BY mo DESC LIMIT ?
    ");
    $stmt->bind_param('ii', $userId, $months);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows   = array_reverse($result->fetch_all(MYSQLI_ASSOC));
    $result->free();
    $stmt->close();
    $months_id = ['01'=>'Jan','02'=>'Feb','03'=>'Mar','04'=>'Apr','05'=>'Mei','06'=>'Jun',
                  '07'=>'Jul','08'=>'Agu','09'=>'Sep','10'=>'Okt','11'=>'Nov','12'=>'Des'];
    foreach ($rows as &$r) {
        list($y, $m) = explode('-', $r['mo']);
        $r['label'] = ($months_id[$m] ?? $m) . "'" . substr($y, 2);
    }
    return $rows;
}

function getCategoryData($userId, $month = null) {
    $conn = getConnection();
    $where = $month ? "AND DATE_FORMAT(date,'%Y-%m')=?" : '';
    $sql   = "SELECT category, SUM(amount) AS total FROM transactions WHERE user_id=? AND type='expense' $where GROUP BY category ORDER BY total DESC";
    $stmt  = $conn->prepare($sql);
    if ($month) $stmt->bind_param('is', $userId, $month);
    else        $stmt->bind_param('i',  $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows   = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
    $stmt->close();
    foreach ($rows as &$r) {
        $cat = getCat($r['category']);
        $r['label'] = $cat['icon'] . ' ' . $cat['label'];
        $r['color'] = $cat['color'];
        $r['value'] = (int) $r['total'];
    }
    return $rows;
}

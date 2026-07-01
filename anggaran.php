<?php
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$conn  = getConnection();
$uid   = $_SESSION['user_id'];
$month = $_GET['month'] ?? date('Y-m');

// ── Load custom categories ──
$userCats = getUserCategories($uid);
$allCats  = CATEGORIES + $userCats;

// ── POST: simpan anggaran ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postMonth = $_POST['month'] ?? $month;
    $amounts   = $_POST['budget'] ?? [];
    $stmtIns = $conn->prepare("INSERT INTO budgets (user_id,category,amount,month) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)");
    $stmtDel = $conn->prepare("DELETE FROM budgets WHERE user_id=? AND category=? AND month=?");
    foreach ($amounts as $cat => $amt) {
        $amt = (int)preg_replace('/\D/', '', $amt);
        if (!array_key_exists($cat, $allCats)) continue;
        if ($amt > 0) {
            $stmtIns->bind_param('isis', $uid, $cat, $amt, $postMonth);
            $stmtIns->execute();
        } else {
            $stmtDel->bind_param('iss', $uid, $cat, $postMonth);
            $stmtDel->execute();
        }
    }
    $stmtIns->close(); $stmtDel->close();
    flash('success','Anggaran berhasil disimpan!');
    header('Location:'.BASE_URL.'anggaran.php?month='.urlencode($postMonth)); exit;
}

$pageTitle = 'Anggaran';
require_once __DIR__ . '/includes/header.php';

// ── Load budgets & actual spending ──
$budgets = [];
$bs = $conn->prepare("SELECT category, amount FROM budgets WHERE user_id=? AND month=?");
$bs->bind_param('is', $uid, $month);
$bs->execute();
$bsR = $bs->get_result();
while ($r = $bsR->fetch_assoc()) $budgets[$r['category']] = (int)$r['amount'];
$bsR->free(); $bs->close();

$spents = [];
$ss = $conn->prepare("SELECT category, SUM(amount) AS spent FROM transactions WHERE user_id=? AND type='expense' AND DATE_FORMAT(date,'%Y-%m')=? GROUP BY category");
$ss->bind_param('is', $uid, $month);
$ss->execute();
$ssR = $ss->get_result();
while ($r = $ssR->fetch_assoc()) $spents[$r['category']] = (int)$r['spent'];
$ssR->free(); $ss->close();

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

    <!-- ── Form Atur Anggaran ── -->
    <div class="card">
        <div class="card-header"><h3>Atur Anggaran</h3></div>
        <form method="POST" action="" id="budgetForm">
            <input type="hidden" name="month" value="<?php echo esc($month); ?>">

            <!-- Kategori bawaan (collapse >5) -->
            <?php
            $FORM_SHOW  = 5;
            $formIdx    = 0;
            $totalBuilt = count(CATEGORIES);
            $formHidden = max(0, $totalBuilt - $FORM_SHOW);
            foreach (CATEGORIES as $k => $cat):
                $isExtra = $formIdx >= $FORM_SHOW;
                $formIdx++;
            ?>
            <div class="form-group form-cat-row<?php echo $isExtra ? ' form-cat-extra' : ''; ?>"
                 style="margin-bottom:12px;<?php echo $isExtra ? 'display:none;' : ''; ?>">
                <label style="display:flex;align-items:center;gap:8px;">
                    <span><?php echo $cat['icon']; ?></span> <?php echo esc($cat['label']); ?>
                </label>
                <input type="text" name="budget[<?php echo $k; ?>]" class="form-control"
                    value="<?php echo isset($budgets[$k]) ? $budgets[$k] : ''; ?>"
                    placeholder="0 = tidak ada batas" inputmode="numeric">
            </div>
            <?php endforeach; ?>

            <?php if ($formHidden > 0): ?>
            <div style="text-align:center;margin:4px 0 14px;border-top:1px solid var(--glass-border-soft);padding-top:10px;">
                <button type="button" id="formToggleBtn" onclick="toggleFormRows()"
                    style="background:none;border:none;cursor:pointer;font-size:13px;font-weight:600;
                           color:var(--accent-green);display:inline-flex;align-items:center;gap:6px;
                           padding:6px 14px;border-radius:8px;transition:background .18s;"
                    onmouseover="this.style.background='rgba(74,222,128,.1)'"
                    onmouseout="this.style.background='none'">
                    <span id="formToggleIcon" style="transition:transform .28s;display:inline-block;">▼</span>
                    <span id="formToggleLabel">Lihat <?php echo $formHidden; ?> kategori lainnya</span>
                </button>
            </div>
            <script>
            var _formExpanded = false;
            function toggleFormRows() {
                _formExpanded = !_formExpanded;
                var rows  = document.querySelectorAll('.form-cat-extra');
                var icon  = document.getElementById('formToggleIcon');
                var label = document.getElementById('formToggleLabel');
                rows.forEach(function(r) {
                    if (_formExpanded) {
                        r.style.display = '';
                        r.style.opacity = '0';
                        setTimeout(function(){ r.style.transition='opacity .22s'; r.style.opacity='1'; }, 10);
                    } else {
                        r.style.display = 'none';
                        r.style.opacity = ''; r.style.transition = '';
                    }
                });
                icon.style.transform = _formExpanded ? 'rotate(180deg)' : 'rotate(0deg)';
                label.textContent    = _formExpanded ? 'Sembunyikan' : 'Lihat <?php echo $formHidden; ?> kategori lainnya';
            }
            </script>
            <?php endif; ?>

            <!-- Kategori kustom -->
            <?php if (!empty($userCats)): ?>
            <div style="border-top:1px solid var(--glass-border-soft);margin:8px 0 12px;padding-top:14px;">
                <div style="font-size:11px;font-weight:700;color:var(--text-lo);text-transform:uppercase;
                            letter-spacing:.08em;margin-bottom:10px;">Kategori Kustom</div>
                <?php foreach ($userCats as $slug => $cat): ?>
                <div class="form-group" style="margin-bottom:10px;">
                    <label style="display:flex;align-items:center;gap:7px;margin-bottom:5px;">
                        <span style="font-size:16px;"><?php echo esc($cat['icon']); ?></span>
                        <span><?php echo esc($cat['label']); ?></span>
                        <span style="display:inline-block;width:10px;height:10px;border-radius:50%;
                                     background:<?php echo esc($cat['color']); ?>;"></span>
                    </label>
                    <input type="text" name="budget[<?php echo esc($slug); ?>]" class="form-control"
                        value="<?php echo isset($budgets[$slug]) ? $budgets[$slug] : ''; ?>"
                        placeholder="0 = tidak ada batas" inputmode="numeric">
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">💾 Simpan Anggaran</button>
        </form>

        <div style="border-top:1px solid var(--glass-border-soft);margin-top:14px;padding-top:12px;text-align:center;">
            <a href="<?php echo BASE_URL; ?>kategori.php"
               style="font-size:13px;font-weight:600;color:var(--accent-green);text-decoration:none;
                      display:inline-flex;align-items:center;gap:6px;">
                🏷️ Kelola Kategori Kustom →
            </a>
        </div>
    </div>

    <!-- ── Status Anggaran ── -->
    <div class="card">
        <div class="card-header"><h3>Status Anggaran <?php echo esc($month); ?></h3></div>
        <?php if (empty($budgets)): ?>
            <div class="chart-empty">
                <div style="font-size:40px;margin-bottom:12px;">🎯</div>
                Belum ada anggaran bulan ini.<br>Atur di form sebelah kiri.
            </div>
        <?php else:
            $SHOW_DEFAULT = 5;
            $budgetIdx    = 0;
        ?>
        <div class="budget-list" id="budgetList">
            <?php foreach ($allCats as $k => $cat):
                if (!isset($budgets[$k])) continue;
                $budget    = $budgets[$k];
                $spent     = $spents[$k] ?? 0;
                $pct       = $budget > 0 ? min(100, round($spent / $budget * 100)) : 0;
                $color     = $pct >= 100 ? 'var(--danger)' : ($pct >= 80 ? 'var(--warning)' : 'var(--accent-green)');
                $remaining = max(0, $budget - $spent);
                $over      = max(0, $spent - $budget);
                $isHidden  = $budgetIdx >= $SHOW_DEFAULT;
                $budgetIdx++;
            ?>
            <div class="budget-row<?php echo $isHidden ? ' budget-row-extra' : ''; ?>"<?php echo $isHidden ? ' style="display:none;"' : ''; ?>>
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

        <?php $hiddenCount = max(0, $budgetIdx - $SHOW_DEFAULT); ?>
        <?php if ($hiddenCount > 0): ?>
        <div style="padding:12px 0 4px;text-align:center;border-top:1px solid var(--glass-border-soft);margin-top:8px;">
            <button type="button" id="budgetToggleBtn" onclick="toggleBudgetRows()"
                style="background:none;border:none;cursor:pointer;font-size:13px;font-weight:600;
                       color:var(--accent-green);display:inline-flex;align-items:center;gap:6px;
                       padding:6px 14px;border-radius:8px;transition:background .18s;"
                onmouseover="this.style.background='rgba(74,222,128,.1)'"
                onmouseout="this.style.background='none'">
                <span id="budgetToggleIcon" style="transition:transform .28s;display:inline-block;">▼</span>
                <span id="budgetToggleLabel">Lihat <?php echo $hiddenCount; ?> kategori lainnya</span>
            </button>
        </div>
        <script>
        var _budgetExpanded = false;
        function toggleBudgetRows() {
            _budgetExpanded = !_budgetExpanded;
            var rows  = document.querySelectorAll('.budget-row-extra');
            var icon  = document.getElementById('budgetToggleIcon');
            var label = document.getElementById('budgetToggleLabel');
            var hidden = <?php echo $hiddenCount; ?>;
            rows.forEach(function(r) {
                if (_budgetExpanded) {
                    r.style.display = '';
                    r.style.opacity = '0';
                    setTimeout(function(){ r.style.transition='opacity .22s'; r.style.opacity='1'; }, 10);
                } else {
                    r.style.display = 'none';
                    r.style.opacity = ''; r.style.transition = '';
                }
            });
            icon.style.transform = _budgetExpanded ? 'rotate(180deg)' : 'rotate(0deg)';
            label.textContent    = _budgetExpanded ? 'Sembunyikan' : 'Lihat ' + hidden + ' kategori lainnya';
        }
        </script>
        <?php endif; ?>
        <?php endif; ?>
    </div>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

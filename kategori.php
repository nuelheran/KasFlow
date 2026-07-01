<?php
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$conn = getConnection();
$uid  = $_SESSION['user_id'];
$conn->set_charset('utf8mb4');

// Pastikan tabel ada
$conn->query("CREATE TABLE IF NOT EXISTS user_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    slug VARCHAR(64) NOT NULL,
    label VARCHAR(100) NOT NULL,
    icon VARCHAR(20) NOT NULL DEFAULT '📦',
    color VARCHAR(7) NOT NULL DEFAULT '#6b7280',
    UNIQUE KEY uniq_user_slug (user_id, slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// ── POST: tambah ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $label = trim($_POST['label'] ?? '');
    $icon  = trim($_POST['icon']  ?? '') ?: '📦';
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#6b7280';
    if ($label) {
        $base = preg_replace('/[^a-z0-9]+/', '_', strtolower($label));
        $slug = 'custom_' . substr(trim($base, '_'), 0, 24) . '_' . substr(md5($label . $uid . time()), 0, 6);
        $st   = $conn->prepare("INSERT INTO user_categories (user_id,slug,label,icon,color) VALUES (?,?,?,?,?)");
        if ($st) {
            $st->bind_param('issss', $uid, $slug, $label, $icon, $color);
            $st->execute()
                ? flash('success', 'Kategori "' . htmlspecialchars($label) . '" berhasil ditambahkan!')
                : flash('error', 'Gagal menyimpan: ' . $st->error);
            $st->close();
        } else {
            flash('error', 'DB error: ' . $conn->error);
        }
    } else {
        flash('error', 'Nama kategori tidak boleh kosong.');
    }
    header('Location:' . BASE_URL . 'kategori.php'); exit;
}

// ── POST: edit ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit') {
    $slug  = $_POST['slug']  ?? '';
    $label = trim($_POST['label'] ?? '');
    $icon  = trim($_POST['icon']  ?? '') ?: '📦';
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#6b7280';
    if ($slug && $label) {
        $st = $conn->prepare("UPDATE user_categories SET label=?,icon=?,color=? WHERE user_id=? AND slug=?");
        if ($st) {
            $st->bind_param('sssis', $label, $icon, $color, $uid, $slug);
            $st->execute()
                ? flash('success', 'Kategori berhasil diperbarui!')
                : flash('error', 'Gagal: ' . $st->error);
            $st->close();
        }
    }
    header('Location:' . BASE_URL . 'kategori.php'); exit;
}

// ── POST: hapus ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $slug = $_POST['slug'] ?? '';
    if ($slug) {
        $st = $conn->prepare("DELETE FROM user_categories WHERE user_id=? AND slug=?");
        $st->bind_param('is', $uid, $slug);
        $st->execute(); $st->close();
        flash('success', 'Kategori berhasil dihapus.');
    }
    header('Location:' . BASE_URL . 'kategori.php'); exit;
}

$userCats  = getUserCategories($uid);
$pageTitle = 'Kategori';
require_once __DIR__ . '/includes/header.php';
?>

<div class="grid-2" style="align-items:start;">

    <!-- ── Form Tambah Kategori ── -->
    <div class="card">
        <div class="card-header">
            <h3>Tambah Kategori Baru</h3>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="action" value="add">

            <div class="form-group" style="margin-bottom:14px;">
                <label style="font-size:12px;font-weight:700;color:var(--text-lo);text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px;display:block;">Ikon Emoji</label>
                <input type="text" name="icon" class="form-control" value="📦"
                    maxlength="4" placeholder="Emoji"
                    style="text-align:center;font-size:24px;padding:8px 4px;width:70px;">
                <div class="hint">Ketik atau paste emoji, misal: 🎸 💼 🌿</div>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label style="font-size:12px;font-weight:700;color:var(--text-lo);text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px;display:block;">Nama Kategori</label>
                <input type="text" name="label" id="newCatLabel" class="form-control"
                    placeholder="Contoh: Travel, Investasi, Hobi…" maxlength="50" required>
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label style="font-size:12px;font-weight:700;color:var(--text-lo);text-transform:uppercase;letter-spacing:.06em;margin-bottom:6px;display:block;">Warna</label>
                <div style="display:flex;align-items:center;gap:10px;">
                    <input type="color" name="color" id="newCatColor" value="#4ade80"
                        style="width:46px;height:38px;border-radius:8px;border:1px solid var(--glass-border);cursor:pointer;background:transparent;padding:2px;">
                    <!-- Preset warna cepat -->
                    <?php
                    $presets = ['#4ade80','#f97316','#3b82f6','#ec4899','#a855f7','#eab308','#ef4444','#14b8a6'];
                    foreach ($presets as $hex): ?>
                    <button type="button" onclick="document.getElementById('newCatColor').value='<?php echo $hex; ?>'"
                        style="width:22px;height:22px;border-radius:50%;background:<?php echo $hex; ?>;border:2px solid transparent;
                               cursor:pointer;transition:transform .15s;flex-shrink:0;"
                        onmouseover="this.style.transform='scale(1.25)'"
                        onmouseout="this.style.transform='scale(1)'"
                        title="<?php echo $hex; ?>"></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block">＋ Tambah Kategori</button>
        </form>
    </div>

    <!-- ── Kategori Bawaan ── -->
    <div class="card">
        <div class="card-header">
            <h3>Kategori Bawaan</h3>
            <span class="badge" style="background:rgba(74,222,128,.15);color:var(--accent-green);"><?php echo count(CATEGORIES); ?></span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
            <?php foreach (CATEGORIES as $k => $cat): ?>
            <div style="display:inline-flex;align-items:center;gap:7px;padding:7px 12px;border-radius:10px;
                        background:<?php echo $cat['color']; ?>18;border:1px solid <?php echo $cat['color']; ?>40;
                        font-size:13px;font-weight:500;">
                <span style="font-size:16px;line-height:1;"><?php echo $cat['icon']; ?></span>
                <span style="color:var(--text-hi);"><?php echo esc($cat['label']); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="hint" style="font-size:12px;">
            🔒 Kategori bawaan tidak dapat diubah atau dihapus.
        </div>
    </div>

</div>

<!-- ── Kategori Kustom ── -->
<div class="card" style="margin-top:0;">
    <div class="card-header">
        <h3>Kategori Kustom Saya</h3>
        <?php if (!empty($userCats)): ?>
        <span class="badge" style="background:rgba(74,222,128,.15);color:var(--accent-green);"><?php echo count($userCats); ?></span>
        <?php endif; ?>
    </div>

    <?php if (empty($userCats)): ?>
    <div class="chart-empty">
        <div style="font-size:40px;margin-bottom:12px;">🏷️</div>
        Belum ada kategori kustom.<br>
        <span style="font-size:13px;color:var(--text-faint);">Tambahkan di form di atas untuk mulai menggunakannya pada transaksi dan anggaran.</span>
    </div>
    <?php else: ?>
    <div>
        <?php $isFirst = true; foreach ($userCats as $slug => $cat):
            $safeSlug = preg_replace('/[^a-zA-Z0-9_]/', '_', $slug);
        ?>
        <div id="item-<?php echo $safeSlug; ?>"
             style="<?php echo $isFirst ? '' : 'border-top:1px solid var(--glass-border-soft);'; ?>padding:14px 0;">

            <!-- View mode -->
            <div id="view-<?php echo $safeSlug; ?>" style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
                <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                    <div style="width:40px;height:40px;border-radius:12px;flex-shrink:0;
                                background:<?php echo esc($cat['color']); ?>22;
                                border:1px solid <?php echo esc($cat['color']); ?>44;
                                display:flex;align-items:center;justify-content:center;font-size:20px;">
                        <?php echo $cat['icon']; ?>
                    </div>
                    <div style="min-width:0;">
                        <div style="font-weight:600;font-size:14px;"><?php echo esc($cat['label']); ?></div>
                        <div style="font-size:12px;color:var(--text-lo);display:flex;align-items:center;gap:5px;margin-top:2px;">
                            <span style="display:inline-block;width:10px;height:10px;border-radius:50%;
                                         background:<?php echo esc($cat['color']); ?>;flex-shrink:0;"></span>
                            <?php echo esc($cat['color']); ?> &nbsp;·&nbsp; slug: <code style="font-size:11px;"><?php echo esc($slug); ?></code>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-shrink:0;">
                    <button type="button" onclick="showEdit('<?php echo $safeSlug; ?>')"
                        class="btn btn-sm btn-outline">✏️ Edit</button>
                    <form method="POST" style="display:inline;"
                          onsubmit="return confirm('Hapus kategori \'<?php echo esc(addslashes($cat['label'])); ?>\'?\n\nKategori tidak akan terhapus dari transaksi yang sudah ada.')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="slug" value="<?php echo esc($slug); ?>">
                        <button type="submit" class="btn btn-sm"
                            style="background:rgba(248,113,113,.12);color:var(--danger);border:1px solid rgba(248,113,113,.25);">
                            🗑️ Hapus
                        </button>
                    </form>
                </div>
            </div>

            <!-- Edit mode (hidden) -->
            <div id="edit-<?php echo $safeSlug; ?>" style="display:none;">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="slug" value="<?php echo esc($slug); ?>">
                    <div style="display:grid;grid-template-columns:70px 1fr 56px;gap:10px;align-items:end;margin-bottom:12px;">
                        <div>
                            <label style="font-size:11px;color:var(--text-lo);font-weight:700;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:5px;">Ikon</label>
                            <input type="text" name="icon" class="form-control"
                                value="<?php echo esc($cat['icon']); ?>" maxlength="4"
                                style="text-align:center;font-size:22px;padding:6px 4px;">
                        </div>
                        <div>
                            <label style="font-size:11px;color:var(--text-lo);font-weight:700;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:5px;">Nama Kategori</label>
                            <input type="text" name="label" class="form-control edit-label-<?php echo $safeSlug; ?>"
                                value="<?php echo esc($cat['label']); ?>" maxlength="50" required>
                        </div>
                        <div>
                            <label style="font-size:11px;color:var(--text-lo);font-weight:700;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:5px;">Warna</label>
                            <input type="color" name="color"
                                value="<?php echo esc($cat['color']); ?>"
                                style="width:56px;height:40px;border-radius:8px;border:1px solid var(--glass-border);cursor:pointer;background:transparent;padding:2px;">
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button type="submit" class="btn btn-primary btn-sm">💾 Simpan Perubahan</button>
                        <button type="button" onclick="hideEdit('<?php echo $safeSlug; ?>')" class="btn btn-sm btn-outline">Batal</button>
                    </div>
                </form>
            </div>

        </div>
        <?php $isFirst = false; endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<div class="hint" style="text-align:center;font-size:12.5px;padding:8px 0 4px;">
    Kategori kustom akan tersedia di <a href="<?php echo BASE_URL; ?>transaction_form.php" style="color:var(--accent-green);">form transaksi</a> dan <a href="<?php echo BASE_URL; ?>anggaran.php" style="color:var(--accent-green);">halaman anggaran</a>.
</div>

<script>
function showEdit(slug) {
    document.getElementById('view-' + slug).style.display = 'none';
    var editEl = document.getElementById('edit-' + slug);
    editEl.style.display = '';
    var lbl = editEl.querySelector('.edit-label-' + slug);
    if (lbl) setTimeout(function(){ lbl.focus(); lbl.select(); }, 30);
}
function hideEdit(slug) {
    document.getElementById('view-' + slug).style.display = 'flex';
    document.getElementById('edit-' + slug).style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

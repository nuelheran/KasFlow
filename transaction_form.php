<?php
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$conn = getConnection();
$uid  = $_SESSION['user_id'];
$id   = (int)($_GET['id'] ?? 0);
$tx   = null;
$items = [];
$errors = [];

// Load existing transaction
if ($id) {
    $s = $conn->prepare("SELECT * FROM transactions WHERE id=? AND user_id=?");
    $s->bind_param('ii', $id, $uid);
    $s->execute();
    $sResult = $s->get_result();
    $tx      = $sResult->fetch_assoc();
    $sResult->free();
    $s->close();
    if (!$tx) { flash('error','Transaksi tidak ditemukan.'); header('Location:'.BASE_URL.'transactions.php'); exit; }

    // Migrasi kolom tag (idempoten — abaikan error jika kolom sudah ada)
    try { $conn->query("ALTER TABLE transaction_items ADD COLUMN tag VARCHAR(30) NULL DEFAULT NULL"); }
    catch (mysqli_sql_exception $e) { if ($e->getCode() !== 1060) throw $e; }

    $si       = $conn->prepare("SELECT * FROM transaction_items WHERE transaction_id=? ORDER BY id");
    $si->bind_param('i', $id);
    $si->execute();
    $siResult = $si->get_result();
    while ($r = $siResult->fetch_assoc()) $items[] = $r;
    $siResult->free();
    $si->close();
}

// POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date     = $_POST['date']     ?? '';
    $store    = trim($_POST['store']    ?? '');
    $cat      = $_POST['category'] ?? 'lainnya';
    $amount   = (int)preg_replace('/\D/','',$_POST['amount'] ?? '');
    $type     = $_POST['type']     ?? 'expense';
    $notes    = trim($_POST['notes']   ?? '');
    $source   = $_POST['source']   ?? 'manual';

    if (!$date)    $errors[] = 'Tanggal wajib diisi.';
    if (!$store)   $errors[] = 'Nama toko/sumber wajib diisi.';
    if ($amount <= 0) $errors[] = 'Jumlah harus lebih dari 0.';
    if (!in_array($type,['expense','income'])) $type = 'expense';
    $allCats = getAllCategories($uid);
    if (!array_key_exists($cat, $allCats)) $cat = 'lainnya';

    if (empty($errors)) {
        if ($tx) {
            $u = $conn->prepare("UPDATE transactions SET date=?,store=?,category=?,amount=?,type=?,notes=?,source=? WHERE id=? AND user_id=?");
            $u->bind_param('sssisssii', $date,$store,$cat,$amount,$type,$notes,$source,$id,$uid);
            $u->execute();
            // Replace items
            $stmtDel = $conn->prepare("DELETE FROM transaction_items WHERE transaction_id=?");
            $stmtDel->bind_param('i', $id);
            $stmtDel->execute();
            $stmtDel->close();
        } else {
            $ins = $conn->prepare("INSERT INTO transactions (user_id,date,store,category,amount,type,notes,source) VALUES (?,?,?,?,?,?,?,?)");
            $ins->bind_param('isssisss',$uid,$date,$store,$cat,$amount,$type,$notes,$source);
            $ins->execute();
            $id = $conn->insert_id;
        }

        // Items
        $iNames  = $_POST['item_name']  ?? [];
        $iPrices = $_POST['item_price'] ?? [];
        $iQtys   = $_POST['item_qty']   ?? [];
        $iTags   = $_POST['item_tag']   ?? [];
        $siIns   = $conn->prepare("INSERT INTO transaction_items (transaction_id,name,price,qty,tag) VALUES (?,?,?,?,?)");
        foreach ($iNames as $k => $iName) {
            $iName  = trim($iName);
            $iPrice = (int)preg_replace('/\D/','',$iPrices[$k] ?? '');
            $iQty   = max(1,(int)($iQtys[$k] ?? 1));
            $iTag   = ($iTags[$k] ?? '') ?: null;
            if ($iName && $iPrice > 0) { $siIns->bind_param('isiis',$id,$iName,$iPrice,$iQty,$iTag); $siIns->execute(); }
        }

        flash('success', $tx ? 'Transaksi berhasil diperbarui.' : 'Transaksi berhasil ditambahkan.');
        header('Location:'.BASE_URL.'transactions.php'); exit;
    }
}

$pageTitle = $tx ? 'Edit Transaksi' : 'Tambah Transaksi';
require_once __DIR__ . '/includes/header.php';

// Prefill values from POST or DB
$v = [
    'date'     => $_POST['date']     ?? ($tx['date']        ?? date('Y-m-d')),
    'store'    => $_POST['store']    ?? ($tx['store']       ?? ''),
    'category' => $_POST['category'] ?? ($tx['category']    ?? 'lainnya'),
    'amount'   => $_POST['amount']   ?? ($tx ? $tx['amount'] : ''),
    'type'     => $_POST['type']     ?? ($tx['type']        ?? 'expense'),
    'notes'    => $_POST['notes']    ?? ($tx['notes']       ?? ''),
    'source'   => $_POST['source']   ?? ($tx['source']      ?? 'manual'),
];
?>

<?php if ($errors): ?>
<div class="alert alert-danger"><?php echo implode('<br>', array_map('esc', $errors)); ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3><?php echo $pageTitle; ?></h3>
        <a href="<?php echo BASE_URL; ?>transactions.php" class="btn btn-sm btn-outline">← Kembali</a>
    </div>

    <form method="POST" action="" id="txForm">
        <input type="hidden" name="source" value="<?php echo esc($v['source']); ?>">

        <div class="form-row">
            <div class="form-group">
                <label for="date">Tanggal</label>
                <input type="date" id="date" name="date" class="form-control" value="<?php echo esc($v['date']); ?>" required>
            </div>
            <div class="form-group">
                <label for="store">Toko / Sumber</label>
                <input type="text" id="store" name="store" class="form-control" value="<?php echo esc($v['store']); ?>" placeholder="Nama toko atau sumber dana" required>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="category">Kategori</label>
                <select id="category" name="category" class="form-control">
                    <?php foreach (CATEGORIES as $k => $cat): ?>
                        <option value="<?php echo $k; ?>" <?php echo $v['category']===$k?'selected':''; ?>>
                            <?php echo $cat['icon']; ?> <?php echo $cat['label']; ?>
                        </option>
                    <?php endforeach; ?>
                    <?php $userCats = getUserCategories($uid); if (!empty($userCats)): ?>
                    <option disabled value=""
                        style="font-weight:700;color:#4ade80;background:#0d1f0f;
                               letter-spacing:.06em;font-size:11px;padding:6px 0;">
                        ── Kategori Saya ──
                    </option>
                    <?php foreach ($userCats as $k => $cat): ?>
                    <option value="<?php echo esc($k); ?>" <?php echo $v['category']===$k?'selected':''; ?>>
                        <?php echo $cat['icon']; ?> <?php echo esc($cat['label']); ?>
                    </option>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="type">Tipe</label>
                <select id="type" name="type" class="form-control">
                    <option value="expense" <?php echo $v['type']==='expense'?'selected':''; ?>>📤 Pengeluaran</option>
                    <option value="income"  <?php echo $v['type']==='income' ?'selected':''; ?>>📥 Pemasukan</option>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="amount">Total Jumlah (Rp)</label>
            <input type="text" id="amount" name="amount" class="form-control" value="<?php echo esc($v['amount']); ?>" placeholder="contoh: 50000" required inputmode="numeric">
            <div class="hint">Hanya angka. Misal: 75000 untuk Rp 75.000</div>
        </div>

        <div class="form-group">
            <label for="notes">Catatan (opsional)</label>
            <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="Catatan tambahan…"><?php echo esc($v['notes']); ?></textarea>
        </div>

        <!-- Item belanja -->
        <div class="card" style="margin-bottom:18px;background:rgba(0,0,0,.18);">
            <div class="card-header" style="margin-bottom:12px;">
                <h3 style="font-size:14px;">Item Belanja <span class="text-muted">(opsional)</span></h3>
                <button type="button" class="btn btn-sm btn-outline" id="addItemBtn">+ Tambah Item</button>
            </div>
            <div id="itemsContainer">
                <?php foreach ($items as $idx => $item):
                    $itemTag = $item['tag'] ?? null;
                    $tagBadgeHtml = '';
                    if ($itemTag === 'service_fee') {
                        $tagBadgeHtml = '<div style="margin-bottom:3px;"><span style="font-size:10px;font-weight:700;color:#4ade80;background:rgba(74,222,128,.12);border:1px solid rgba(74,222,128,.3);border-radius:5px;padding:2px 9px;">🚚 Biaya Layanan</span></div>';
                    } elseif ($itemTag === 'tax') {
                        $tagBadgeHtml = '<div style="margin-bottom:3px;"><span style="font-size:10px;font-weight:700;color:#eab308;background:rgba(234,179,8,.12);border:1px solid rgba(234,179,8,.3);border-radius:5px;padding:2px 9px;">💰 Pajak / Tax</span></div>';
                    } elseif ($itemTag === 'discount') {
                        $tagBadgeHtml = '<div style="margin-bottom:3px;"><span style="font-size:10px;font-weight:700;color:#fb7185;background:rgba(251,113,133,.12);border:1px solid rgba(251,113,133,.3);border-radius:5px;padding:2px 9px;">🏷️ Diskon</span></div>';
                    }
                ?>
                <div style="margin-bottom:8px;">
                    <?php echo $tagBadgeHtml; ?>
                    <div class="item-entry" style="display:grid;grid-template-columns:1fr 120px 60px 36px;gap:8px;align-items:center;">
                        <input type="hidden" name="item_tag[]"  value="<?php echo esc($itemTag ?? ''); ?>">
                        <input type="text"   name="item_name[]" class="form-control" placeholder="Nama item" value="<?php echo esc($item['name']); ?>">
                        <input type="number" name="item_price[]" class="form-control" placeholder="Harga" value="<?php echo $item['price']; ?>" min="0">
                        <input type="number" name="item_qty[]"   class="form-control" placeholder="Qty"   value="<?php echo $item['qty']; ?>"  min="1">
                        <button type="button" class="btn btn-sm btn-danger remove-item" style="padding:8px 10px;" title="Hapus item">✕</button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div id="noItems" style="font-size:13px;color:var(--text-faint);<?php echo count($items)?'display:none':''; ?>">Belum ada item. Klik "+ Tambah Item" untuk menambah.</div>
        </div>

        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <a href="<?php echo BASE_URL; ?>transactions.php" class="btn btn-outline">Batal</a>
            <button type="submit" class="btn btn-primary"><?php echo $tx ? '💾 Simpan Perubahan' : '✚ Simpan Transaksi'; ?></button>
        </div>
    </form>
</div>

<script>
(function(){
    var container = document.getElementById('itemsContainer');
    var noItems   = document.getElementById('noItems');
    var addBtn    = document.getElementById('addItemBtn');

    function addRow(name, price, qty) {
        noItems.style.display = 'none';
        var div = document.createElement('div');
        div.className = 'item-entry';
        div.style.cssText = 'display:grid;grid-template-columns:1fr 120px 60px 36px;gap:8px;margin-bottom:8px;align-items:center;';
        div.innerHTML =
            '<input type="hidden" name="item_tag[]"  value="">' +
            '<input type="text"   name="item_name[]"  class="form-control" placeholder="Nama item" value="'+(name||'')+'">' +
            '<input type="number" name="item_price[]" class="form-control" placeholder="Harga" value="'+(price||'')+'" min="0">' +
            '<input type="number" name="item_qty[]"   class="form-control" placeholder="Qty" value="'+(qty||1)+'" min="1">' +
            '<button type="button" class="btn btn-sm btn-danger remove-item" style="padding:8px 10px;" title="Hapus item">✕</button>';
        container.appendChild(div);
        div.querySelector('input').focus();
        attachRemove(div.querySelector('.remove-item'));
    }

    function attachRemove(btn) {
        btn.addEventListener('click', function() {
            btn.closest('.item-entry').remove();
            if (!container.querySelector('.item-entry')) noItems.style.display = 'block';
        });
    }

    document.querySelectorAll('.remove-item').forEach(attachRemove);
    addBtn.addEventListener('click', function(){ addRow(); });

    // Format amount
    var amtInput = document.getElementById('amount');
    amtInput.addEventListener('input', function(){
        this.value = this.value.replace(/\D/g,'');
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

<?php
$pageTitle = 'Scan Nota';

// ── Handle POST — simpan hasil OCR ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['v_amount'])) {
    require_once __DIR__ . '/config/database.php';
    require_once __DIR__ . '/includes/functions.php';
    requireLogin();

    $uid    = $_SESSION['user_id'];
    $conn   = getConnection();
    $date   = $_POST['v_date']     ?? date('Y-m-d');
    $store  = trim($_POST['v_store']    ?? 'Tidak Diketahui');
    $cat    = $_POST['v_category'] ?? 'lainnya';
    $amount = (int)preg_replace('/\D/', '', $_POST['v_amount'] ?? '');
    $notes  = trim($_POST['v_notes']   ?? '');

    if (!$store) $store = 'Toko dari scan';
    if ($amount <= 0) { flash('error', 'Jumlah tidak valid. Isi ulang manual.'); header('Location:' . BASE_URL . 'scan.php'); exit; }
    if (!array_key_exists($cat, CATEGORIES)) $cat = 'lainnya';

    // Migrasi kolom tag (idempoten — abaikan error jika kolom sudah ada)
    try { $conn->query("ALTER TABLE transaction_items ADD COLUMN tag VARCHAR(30) NULL DEFAULT NULL"); }
    catch (mysqli_sql_exception $e) { if ($e->getCode() !== 1060) throw $e; }

    // Simpan transaksi utama
    $stmt = $conn->prepare("INSERT INTO transactions (user_id,date,store,category,amount,type,notes,source) VALUES (?,?,?,?,?,'expense',?,'scan')");
    $stmt->bind_param('isssis', $uid, $date, $store, $cat, $amount, $notes);
    $stmt->execute();
    $txId = $conn->insert_id;

    // ── Simpan item belanja (termasuk item bertag service_fee dari OCR) ──
    $iNames  = $_POST['item_name']  ?? [];
    $iPrices = $_POST['item_price'] ?? [];
    $iQtys   = $_POST['item_qty']   ?? [];
    $iTags   = $_POST['item_tag']   ?? [];
    $siIns   = $conn->prepare("INSERT INTO transaction_items (transaction_id,name,price,qty,tag) VALUES (?,?,?,?,?)");
    foreach ($iNames as $k => $nm) {
        $nm   = trim($nm);
        $ip   = (int)preg_replace('/\D/', '', $iPrices[$k] ?? '');
        $iq   = max(1, (int)($iQtys[$k] ?? 1));
        $itag = ($iTags[$k] ?? '') ?: null;
        if ($nm && $ip > 0) { $siIns->bind_param('isiis', $txId, $nm, $ip, $iq, $itag); $siIns->execute(); }
    }

    // bind_param() requires variables (not literals) for by-reference passing
    $qty1 = 1;

    // ── Simpan pajak/tax sebagai item bertag 'tax' ──
    $taxAmt = (int)preg_replace('/\D/', '', $_POST['v_tax'] ?? '');
    if ($taxAmt > 0) {
        $taxLabel = trim($_POST['v_tax_label'] ?? 'Pajak/PPN') ?: 'Pajak/PPN';
        $tagTax   = 'tax';
        $siIns->bind_param('isiis', $txId, $taxLabel, $taxAmt, $qty1, $tagTax);
        $siIns->execute();
    }

    // ── Simpan service charge sebagai item bertag 'service_fee' ──
    $svcAmt = (int)preg_replace('/\D/', '', $_POST['v_service'] ?? '');
    if ($svcAmt > 0) {
        $svcLabel = trim($_POST['v_service_label'] ?? 'Service Charge') ?: 'Service Charge';
        $tagSvc   = 'service_fee';
        $siIns->bind_param('isiis', $txId, $svcLabel, $svcAmt, $qty1, $tagSvc);
        $siIns->execute();
    }

    // ── Simpan diskon sebagai item negatif bertag 'discount' ──
    $discAmt = (int)preg_replace('/\D/', '', $_POST['v_discount'] ?? '');
    if ($discAmt > 0) {
        $discLabel = trim($_POST['v_discount_label'] ?? 'Diskon') ?: 'Diskon';
        $discNeg   = -$discAmt;
        $tagDisc   = 'discount';
        $siIns->bind_param('isiis', $txId, $discLabel, $discNeg, $qty1, $tagDisc);
        $siIns->execute();
    }

    flash('success', 'Nota berhasil disimpan! Transaksi ditambahkan.');
    header('Location:' . BASE_URL . 'transactions.php');
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- ── Area Upload (hilang saat verifikasi tampil) ── -->
<div class="grid-2" id="scanUploadArea">
    <div>
        <div class="card">
            <div class="card-header"><h3>📸 Upload Foto Nota</h3></div>

            <div id="dropZoneWrap">
                <div class="drop-zone" id="dropZone">
                    <input type="file" id="fileInput" accept="image/*" capture="environment">
                    <div class="drop-icon">📷</div>
                    <div style="font-size:15px;font-weight:700;color:var(--text-hi);margin-bottom:8px;">Foto atau seret nota di sini</div>
                    <div style="font-size:13px;color:var(--text-lo);">JPG, PNG, HEIC — maks. 10MB</div>
                </div>
            </div>

            <!-- Progress OCR -->
            <div id="ocrWrap" style="display:none;">
                <img id="ocrPreview" style="width:100%;border-radius:var(--radius-sm);margin-bottom:16px;display:none;object-fit:contain;max-height:320px;" alt="Preview nota">
                <div class="ocr-progress-wrap">
                    <div style="font-size:22px;margin-bottom:12px;">🔍</div>
                    <div style="font-size:15px;font-weight:700;color:var(--text-hi);margin-bottom:6px;" id="ocrLabel">Mempersiapkan OCR...</div>
                    <div class="ocr-bar-bg">
                        <div class="ocr-bar" id="ocrBar" style="width:0%"></div>
                    </div>
                    <div style="font-size:12px;color:var(--text-lo);" id="ocrPct">0%</div>
                    <div style="margin-top:14px;font-size:12.5px;color:var(--text-faint);">OCR berjalan di browser — data tidak dikirim ke server.</div>
                </div>
            </div>
        </div>
    </div>

    <div>
        <div class="card tip-box" style="border:1px solid rgba(52,211,153,0.2);">
            <h3>💡 Tips hasil scan terbaik</h3>
            <ul style="padding:0;margin:0;list-style:none;">
                <li style="display:flex;gap:8px;margin-bottom:8px;font-size:13px;color:var(--text-lo);"><span>✓</span> Foto dari atas, tegak lurus</li>
                <li style="display:flex;gap:8px;margin-bottom:8px;font-size:13px;color:var(--text-lo);"><span>✓</span> Pencahayaan cukup & merata</li>
                <li style="display:flex;gap:8px;margin-bottom:8px;font-size:13px;color:var(--text-lo);"><span>✓</span> Teks terlihat jelas, tidak buram</li>
                <li style="display:flex;gap:8px;font-size:13px;color:var(--text-lo);"><span>✓</span> Seluruh nota masuk dalam frame</li>
            </ul>
        </div>
        <div class="card" style="margin-top:0;border-top:none;border-radius:0 0 var(--radius-lg) var(--radius-lg);background:rgba(0,0,0,.15);">
            <div style="font-size:12px;color:var(--text-faint);line-height:1.7;">
                <strong style="color:var(--text-lo);">Yang terdeteksi otomatis:</strong><br>
                🏪 Nama toko &nbsp;·&nbsp; 📅 Tanggal transaksi<br>
                🛒 Item belanja & harga satuan<br>
                💰 Pajak / PPN &nbsp;·&nbsp; 🛎 Service charge<br>
                🏷️ Diskon / promo &nbsp;·&nbsp; 💵 Total pembayaran
            </div>
        </div>
    </div>
</div>

<!-- ── Form Verifikasi (full-width, muncul setelah OCR selesai) ── -->
<div id="verifyWrap" style="display:none;">
    <form method="POST" action="" id="scanForm">
        <input type="hidden" name="ocr_text" id="ocrText">

        <div class="grid-2" style="align-items:start;">
            <!-- Kolom kiri: preview + info dasar -->
            <div>
                <!-- Preview nota -->
                <div class="card" style="padding:12px;">
                    <img id="ocrPreviewVerify" style="width:100%;border-radius:var(--radius-sm);object-fit:contain;max-height:380px;display:none;" alt="Foto nota">
                    <div id="noPreviewMsg" style="text-align:center;padding:30px;color:var(--text-faint);font-size:13px;">📷 Pratinjau foto nota</div>
                </div>

                <!-- Info dasar -->
                <div class="card" style="margin-top:0;border-top:none;border-radius:0 0 var(--radius-lg) var(--radius-lg);">
                    <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--text-faint);font-weight:700;margin-bottom:14px;">Informasi Nota</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="v_date">Tanggal</label>
                            <input type="date" id="v_date" name="v_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="v_store">Nama Toko</label>
                            <input type="text" id="v_store" name="v_store" class="form-control" placeholder="Nama toko" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="v_category">Kategori</label>
                            <select id="v_category" name="v_category" class="form-control">
                                <?php foreach (CATEGORIES as $k => $cat): ?>
                                    <option value="<?php echo $k; ?>"><?php echo $cat['icon']; ?> <?php echo $cat['label']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="v_amount">Total Pembayaran (Rp)</label>
                            <input type="text" id="v_amount" name="v_amount" class="form-control" placeholder="Total akhir" required inputmode="numeric">
                        </div>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="v_notes">Catatan (opsional)</label>
                        <textarea id="v_notes" name="v_notes" class="form-control" rows="2" placeholder="Catatan tambahan…"></textarea>
                    </div>
                </div>
            </div>

            <!-- Kolom kanan: items + tax/charge/diskon -->
            <div>
                <!-- ── Daftar Item Belanja ── -->
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div style="font-weight:700;color:var(--text-hi);font-size:14.5px;">🛒 Item Belanja</div>
                            <div style="font-size:11.5px;color:var(--text-lo);margin-top:2px;">Edit nama, qty, atau harga jika ada yang kurang tepat</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline" id="scanAddItemBtn">+ Tambah Item</button>
                    </div>

                    <!-- Header kolom -->
                    <div class="scan-items-header">
                        <span>Nama Item</span>
                        <span style="text-align:center;">Qty</span>
                        <span style="text-align:right;">Harga Satuan</span>
                        <span></span>
                    </div>

                    <div id="scanItemsContainer"></div>

                    <div id="scanNoItems" style="text-align:center;padding:22px 10px;color:var(--text-faint);font-size:13px;border-top:1px solid var(--glass-border-soft);">
                        Tidak ada item terdeteksi.<br>
                        <span style="font-size:12px;">Klik <strong>+ Tambah Item</strong> untuk mengisi manual.</span>
                    </div>

                    <!-- Subtotal item (kalkulasi live) -->
                    <div id="scanItemSubtotal" style="display:none;border-top:1px solid var(--glass-border-soft);padding-top:12px;margin-top:8px;text-align:right;font-size:13px;color:var(--text-lo);">
                        Subtotal item: <strong id="scanItemSubtotalVal" style="color:var(--text-hi);font-family:var(--font-mono);">Rp 0</strong>
                    </div>
                </div>

                <!-- ── Pajak / Charge / Diskon ── -->
                <div class="card" style="margin-top:0;border-top:none;border-radius:0 0 var(--radius-lg) var(--radius-lg);background:rgba(0,0,0,.12);">
                    <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:var(--text-faint);font-weight:700;margin-bottom:14px;">Pajak, Biaya & Diskon</div>

                    <!-- Tax -->
                    <div style="display:grid;grid-template-columns:1fr 140px;gap:8px;margin-bottom:12px;align-items:end;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="v_tax_label" style="display:flex;align-items:center;gap:5px;">
                                <span style="font-size:14px;">💰</span> Label Pajak
                            </label>
                            <input type="text" id="v_tax_label" name="v_tax_label" class="form-control" value="Pajak/PPN" placeholder="Pajak/PPN">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="v_tax">Jumlah (Rp)</label>
                            <input type="text" id="v_tax" name="v_tax" class="form-control" placeholder="0" inputmode="numeric">
                        </div>
                    </div>

                    <!-- Service Charge -->
                    <div style="display:grid;grid-template-columns:1fr 140px;gap:8px;margin-bottom:12px;align-items:end;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="v_service_label" style="display:flex;align-items:center;gap:5px;">
                                <span style="font-size:14px;">🛎</span> Label Biaya Layanan
                            </label>
                            <input type="text" id="v_service_label" name="v_service_label" class="form-control" value="Service Charge" placeholder="Service Charge">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="v_service">Jumlah (Rp)</label>
                            <input type="text" id="v_service" name="v_service" class="form-control" placeholder="0" inputmode="numeric">
                        </div>
                    </div>

                    <!-- Diskon -->
                    <div style="display:grid;grid-template-columns:1fr 140px;gap:8px;align-items:end;">
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="v_discount_label" style="display:flex;align-items:center;gap:5px;">
                                <span style="font-size:14px;">🏷️</span> Label Diskon
                            </label>
                            <input type="text" id="v_discount_label" name="v_discount_label" class="form-control" value="Diskon" placeholder="Diskon / Promo">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label for="v_discount">Jumlah (Rp)</label>
                            <input type="text" id="v_discount" name="v_discount" class="form-control" placeholder="0" inputmode="numeric" style="border-color:rgba(251,113,133,.35);">
                        </div>
                    </div>
                </div>

                <!-- Aksi -->
                <div style="display:flex;gap:10px;margin-top:16px;justify-content:flex-end;">
                    <button type="button" class="btn btn-outline" id="scanRetryBtn">← Ulang Scan</button>
                    <button type="submit" class="btn btn-primary" style="flex:1;justify-content:center;">💾 Simpan Transaksi</button>
                </div>
            </div>
        </div>
    </form>
</div>

<style>
.scan-items-header {
    display: grid;
    grid-template-columns: 1fr 70px 130px 38px;
    gap: 8px;
    padding: 6px 0 8px;
    font-size: 10.8px;
    text-transform: uppercase;
    letter-spacing: .07em;
    color: var(--text-faint);
    font-weight: 700;
    border-bottom: 1px solid var(--glass-border-soft);
    margin-bottom: 6px;
}
.scan-item-row {
    display: grid;
    grid-template-columns: 1fr 70px 130px 38px;
    gap: 8px;
    margin-bottom: 6px;
    align-items: center;
}
.scan-item-row .form-control { margin-bottom: 0; }
.scan-item-row input[type="number"] { font-family: var(--font-mono); font-size: 13px; }
@media (max-width: 640px) {
    .scan-items-header { display: none; }
    .scan-item-row { grid-template-columns: 1fr 60px; grid-template-rows: auto auto; }
    .scan-item-row input[name="item_name[]"] { grid-column: 1 / -1; }
    .scan-item-row .scan-item-remove { grid-row: 1; grid-column: 2; }
}
</style>

<script>
(function () {
    /* ── Retry scan ── */
    var retryBtn = document.getElementById('scanRetryBtn');
    if (retryBtn) retryBtn.addEventListener('click', function () {
        document.getElementById('scanUploadArea').style.display = '';
        document.getElementById('verifyWrap').style.display = 'none';
        var fi = document.getElementById('fileInput'); if (fi) fi.value = '';
        var bar = document.getElementById('ocrBar'); if (bar) bar.style.width = '0%';
        var ocrW = document.getElementById('ocrWrap'); if (ocrW) ocrW.style.display = 'none';
        var dropW = document.getElementById('dropZoneWrap'); if (dropW) dropW.style.display = 'block';
    });

    /* ── + Tambah Item ── */
    var addBtn = document.getElementById('scanAddItemBtn');
    if (addBtn) addBtn.addEventListener('click', function () { addItemRow('', 1, ''); });

    /* ── Numeric-only pada field harga ── */
    document.querySelectorAll('#v_tax,#v_service,#v_discount').forEach(function (inp) {
        inp.addEventListener('input', function () { this.value = this.value.replace(/\D/g, ''); });
    });

    /* ── Fungsi tambah baris item ── */
    window.addItemRow = function (name, qty, price) {
        var container = document.getElementById('scanItemsContainer');
        var noItems   = document.getElementById('scanNoItems');
        var subtotalWrap = document.getElementById('scanItemSubtotal');
        if (!container) return;
        if (noItems) noItems.style.display = 'none';
        if (subtotalWrap) subtotalWrap.style.display = 'block';

        var row = document.createElement('div');
        row.className = 'scan-item-row';
        row.innerHTML =
            '<input type="hidden" name="item_tag[]" value="">' +
            '<input type="text"   name="item_name[]"  class="form-control" placeholder="Nama item" value="' + escHtml(name || '') + '">' +
            '<input type="number" name="item_qty[]"   class="form-control" placeholder="Qty"   value="' + (qty  || 1) + '" min="1">' +
            '<input type="number" name="item_price[]" class="form-control" placeholder="Harga" value="' + (price || '') + '" min="0">' +
            '<button type="button" class="btn btn-sm btn-danger scan-item-remove" title="Hapus">✕</button>';

        row.querySelector('.scan-item-remove').addEventListener('click', function () {
            row.remove();
            if (!container.querySelector('.scan-item-row')) {
                if (noItems) noItems.style.display = 'block';
                if (subtotalWrap) subtotalWrap.style.display = 'none';
            }
            recalcSubtotal();
        });

        /* Recalc on change */
        row.querySelectorAll('input[type="number"]').forEach(function (inp) {
            inp.addEventListener('input', function () {
                this.value = this.value.replace(/[^\d]/g, '');
                recalcSubtotal();
            });
        });

        container.appendChild(row);
        recalcSubtotal();
        row.querySelector('input').focus();
    };

    /* ── Recalculate subtotal ── */
    function recalcSubtotal() {
        var rows  = document.querySelectorAll('#scanItemsContainer .scan-item-row');
        var total = 0;
        rows.forEach(function (r) {
            var price = parseInt(r.querySelector('input[name="item_price[]"]').value) || 0;
            var qty   = parseInt(r.querySelector('input[name="item_qty[]"]').value)   || 1;
            total += price * qty;
        });
        var el = document.getElementById('scanItemSubtotalVal');
        if (el) el.textContent = 'Rp ' + total.toLocaleString('id-ID');
    }

    /* ── Render items dari array ── */
    window.renderScanItems = function (items) {
        var container = document.getElementById('scanItemsContainer');
        if (container) container.innerHTML = '';
        var noItems = document.getElementById('scanNoItems');
        var subtotalWrap = document.getElementById('scanItemSubtotal');
        if (items.length === 0) {
            if (noItems) noItems.style.display = 'block';
            if (subtotalWrap) subtotalWrap.style.display = 'none';
            return;
        }
        items.forEach(function (it) { addItemRow(it.name, it.qty, it.price); });
    };

    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

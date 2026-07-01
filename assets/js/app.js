/* ==========================================================
   KASFLOW — app.js
   Interaktivitas: sidebar mobile, modal konfirmasi custom,
   auto-dismiss alert, ripple button, scan OCR, dll.
   ========================================================== */
(function () {
    'use strict';

    /* ── Sidebar mobile (off-canvas) ── */
    var sidebar    = document.getElementById('sidebar');
    var overlay    = document.getElementById('sidebarOverlay');
    var toggleBtn  = document.getElementById('sidebarToggle');
    var closeBtn   = document.getElementById('sidebarClose');

    function openSidebar()  { if (!sidebar) return; sidebar.classList.add('open'); overlay.classList.add('visible'); document.body.classList.add('sidebar-locked'); if (toggleBtn) toggleBtn.setAttribute('aria-expanded','true'); }
    function closeSidebar() { if (!sidebar) return; sidebar.classList.remove('open'); overlay.classList.remove('visible'); document.body.classList.remove('sidebar-locked'); if (toggleBtn) toggleBtn.setAttribute('aria-expanded','false'); }
    if (toggleBtn) toggleBtn.addEventListener('click', function () { sidebar.classList.contains('open') ? closeSidebar() : openSidebar(); });
    if (closeBtn)  closeBtn.addEventListener('click', closeSidebar);
    if (overlay)   overlay.addEventListener('click', closeSidebar);
    document.querySelectorAll('.sidebar-nav a').forEach(function (a) { a.addEventListener('click', function () { closeSidebar(); }); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeSidebar(); });

    /* ── Baris tabel bisa diklik (data-href) ── */
    document.querySelectorAll('table.data-table tbody tr[data-href]').forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, select, textarea, label')) return;
            window.location.href = row.getAttribute('data-href');
        });
    });

    /* ── Auto-dismiss alert sukses ── */
    document.querySelectorAll('.alert-success').forEach(function (el) {
        setTimeout(function () { el.classList.add('alert-fade-out'); setTimeout(function () { el.style.display = 'none'; }, 400); }, 4500);
    });

    /* ── Ripple pada tombol ── */
    document.querySelectorAll('.btn').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            var rect   = btn.getBoundingClientRect();
            var ripple = document.createElement('span');
            ripple.className = 'btn-ripple';
            ripple.style.left = (e.clientX - rect.left) + 'px';
            ripple.style.top  = (e.clientY - rect.top)  + 'px';
            btn.appendChild(ripple);
            setTimeout(function () { ripple.remove(); }, 600);
        });
    });

    /* ── Modal konfirmasi custom ── */
    var confirmModal  = document.getElementById('appConfirmModal');
    var confirmMsg    = document.getElementById('appConfirmMessage');
    var confirmOk     = document.getElementById('appConfirmOk');
    var confirmCancel = document.getElementById('appConfirmCancel');
    var pendingAction = null;

    function showConfirm(msg, onOk) { if (!confirmModal) { if (onOk) onOk(); return; } confirmMsg.textContent = msg; confirmModal.classList.add('visible'); pendingAction = onOk; confirmOk.focus(); }
    function hideConfirm()          { if (!confirmModal) return; confirmModal.classList.remove('visible'); pendingAction = null; }
    if (confirmOk)     confirmOk.addEventListener('click', function () { var a = pendingAction; hideConfirm(); if (a) a(); });
    if (confirmCancel) confirmCancel.addEventListener('click', hideConfirm);
    if (confirmModal)  confirmModal.addEventListener('click', function (e) { if (e.target === confirmModal) hideConfirm(); });

    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            var msg  = el.getAttribute('data-confirm');
            var form = (el.tagName === 'BUTTON' && el.type === 'submit') ? el.closest('form') : null;
            var href = el.tagName === 'A' ? el.getAttribute('href') : null;
            e.preventDefault();
            showConfirm(msg, function () { if (form) form.submit(); else if (href) window.location.href = href; });
        });
    });

    /* ── Auto-submit select filter ── */
    document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
        sel.addEventListener('change', function () { sel.form.submit(); });
    });

    /* ── Loading state submit form ── */
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) { btn.classList.add('btn-loading'); btn.disabled = true; }
        });
    });

    /* ── Counter animasi stat-card ── */
    document.querySelectorAll('.stat-card .value[data-count]').forEach(function (el) {
        var target = parseInt(el.getAttribute('data-count'), 10) || 0;
        var cur = 0, dur = 700;
        var step = Math.max(Math.floor(dur / Math.max(target, 1)), 20);
        if (target === 0) { el.textContent = '0'; return; }
        var t = setInterval(function () { cur += Math.ceil(target / (dur / step)); if (cur >= target) { cur = target; clearInterval(t); } el.textContent = cur.toLocaleString('id-ID'); }, step);
    });

    /* ── Sembunyikan mobile topbar saat scroll ke bawah ── */
    var mobileTopbar = document.querySelector('.mobile-topbar');
    var lastY = window.scrollY;
    if (mobileTopbar) {
        window.addEventListener('scroll', function () {
            var y = window.scrollY;
            if (y > lastY && y > 60) mobileTopbar.classList.add('topbar-hidden');
            else mobileTopbar.classList.remove('topbar-hidden');
            lastY = y;
        }, { passive: true });
    }

    /* ── Drag & drop scan zona ── */
    var dropZone = document.getElementById('dropZone');
    if (dropZone) {
        dropZone.addEventListener('dragover', function (e) { e.preventDefault(); dropZone.classList.add('over'); });
        dropZone.addEventListener('dragleave', function ()  { dropZone.classList.remove('over'); });
        dropZone.addEventListener('drop', function (e) {
            e.preventDefault(); dropZone.classList.remove('over');
            var f = e.dataTransfer.files[0];
            if (f) { document.getElementById('fileInput').files = e.dataTransfer.files; startOCR(f); }
        });
        var fileInput = document.getElementById('fileInput');
        if (fileInput) fileInput.addEventListener('change', function () { if (this.files[0]) startOCR(this.files[0]); });
    }

    var _ocrFileURL = null; // simpan URL untuk preview di verifyWrap

    function startOCR(file) {
        if (!file.type.startsWith('image/')) { alert('Pilih file gambar (JPG/PNG/HEIC)'); return; }
        _ocrFileURL = URL.createObjectURL(file);

        var uploadArea = document.getElementById('scanUploadArea');
        var wrap = document.getElementById('ocrWrap');
        var drop = document.getElementById('dropZoneWrap');
        var bar  = document.getElementById('ocrBar');
        var pct  = document.getElementById('ocrPct');
        var lbl  = document.getElementById('ocrLabel');
        var prev = document.getElementById('ocrPreview');
        if (drop) drop.style.display = 'none';
        if (wrap) wrap.style.display = 'block';
        if (prev) { prev.src = _ocrFileURL; prev.style.display = 'block'; }

        function runOCR() {
            Tesseract.recognize(file, 'ind+eng', {
                logger: function (m) {
                    if (m.status === 'recognizing text') {
                        var p = Math.round(m.progress * 100);
                        if (bar) bar.style.width = p + '%';
                        if (pct) pct.textContent = p + '%';
                        if (lbl) lbl.textContent = 'Membaca teks nota...';
                    } else if (m.status === 'loading language traineddata') {
                        if (lbl) lbl.textContent = 'Memuat model bahasa...';
                        if (bar) bar.style.width = '15%';
                    } else if (m.status === 'initializing api') {
                        if (lbl) lbl.textContent = 'Menginisialisasi OCR...';
                        if (bar) bar.style.width = '5%';
                    }
                }
            }).then(function (result) {
                if (bar) bar.style.width = '100%';
                if (lbl) lbl.textContent = 'Selesai! Menganalisis hasil...';

                var ocrText = document.getElementById('ocrText');
                if (ocrText) ocrText.value = result.data.text;

                // Set preview di form verifikasi
                var pv2 = document.getElementById('ocrPreviewVerify');
                var noP = document.getElementById('noPreviewMsg');
                if (pv2 && _ocrFileURL) { pv2.src = _ocrFileURL; pv2.style.display = 'block'; if (noP) noP.style.display = 'none'; }

                parseAndFill(result.data.text);

                // Tampilkan form verifikasi, sembunyikan upload
                if (uploadArea) uploadArea.style.display = 'none';
                if (wrap) wrap.style.display = 'none';
                var verify = document.getElementById('verifyWrap');
                if (verify) verify.style.display = 'block';
            }).catch(function () {
                alert('Gagal membaca nota. Coba gunakan gambar yang lebih jelas.');
                if (drop) drop.style.display = 'block';
                if (wrap) wrap.style.display = 'none';
            });
        }

        if (typeof Tesseract !== 'undefined') { runOCR(); return; }
        if (lbl) lbl.textContent = 'Memuat OCR engine...';
        var s = document.createElement('script');
        s.src = 'https://unpkg.com/tesseract.js@4/dist/tesseract.min.js';
        s.onload  = runOCR;
        s.onerror = function () {
            if (drop) drop.style.display = 'block';
            if (wrap) wrap.style.display = 'none';
            // Tetap tampilkan form verifikasi agar bisa isi manual
            if (uploadArea) uploadArea.style.display = 'none';
            var verify = document.getElementById('verifyWrap');
            if (verify) { verify.style.display = 'block'; }
            var pv2 = document.getElementById('ocrPreviewVerify');
            var noP = document.getElementById('noPreviewMsg');
            if (pv2 && _ocrFileURL) { pv2.src = _ocrFileURL; pv2.style.display = 'block'; if (noP) noP.style.display = 'none'; }
            alert('OCR tidak dapat dimuat (butuh koneksi internet).\nSilakan isi data secara manual.');
        };
        document.head.appendChild(s);
    }

    /* ═══════════════════════════════════════════════════════════════
       PARSER OCR — Ekstrak total, tanggal, toko, items, tax, charge, diskon
       ═══════════════════════════════════════════════════════════════ */

    /** Parse angka dari string format Indonesia: "1.500" / "1,500" / "15000" → 15000 */
    function parseRupiah(str) {
        str = String(str).replace(/\s/g, '');
        // Format: 1.500,50 → desimal koma → buang bagian desimal
        if (/^\d{1,3}(\.\d{3})+,\d+$/.test(str)) str = str.replace(/\./g, '').replace(/,\d+$/, '');
        // Format: 1.500 atau 1,500 → ribuan dengan titik/koma
        else str = str.replace(/[.,]/g, '');
        return parseInt(str) || 0;
    }

    function pad2(n) { return ('0' + n).slice(-2); }

    /**
     * Hapus artefak harga (Rp, angka) dari string label agar nama bersih.
     * "Handling and delivery fee Rp45" → "Handling and delivery fee"
     */
    function cleanLabel(s) {
        return s
            .replace(/\b[Rr][Pp]\.?\s*[\d.,]+/g, '')   // "Rp45", "Rp 30.300"
            .replace(/\b[\d.,]{2,}\b/g, '')              // angka bebas ≥ 2 digit
            .replace(/[^\w\s\/\%\(\)&\-]/g, '')          // simbol asing
            .trim().replace(/\s+/g, ' ');
    }

    /**
     * Koreksi nama toko hasil OCR ke nama platform yang benar.
     * Algoritma: normalisasi karakter OCR-prone → Levenshtein distance per kata.
     * Toleransi ≤ 30% karakter berbeda (mis. "grabfoo" → "GrabFood" karena 1/8 beda).
     */
    function fixOcrStoreName(rawStore) {
        if (!rawStore) return rawStore;

        // Substitusi karakter yang sering keliru dibaca OCR
        function ocrNorm(s) {
            return s.toLowerCase()
                .replace(/0/g, 'o').replace(/1/g, 'l').replace(/3/g, 'e')
                .replace(/4/g, 'a').replace(/5/g, 's').replace(/8/g, 'b')
                .replace(/[^a-z]/g, '');
        }

        // Levenshtein distance
        function lev(a, b) {
            var m = a.length, n = b.length, d = [], i, j;
            for (i = 0; i <= m; i++) d[i] = [i];
            for (j = 1; j <= n; j++) d[0][j] = j;
            for (i = 1; i <= m; i++)
                for (j = 1; j <= n; j++)
                    d[i][j] = a[i-1] === b[j-1] ? d[i-1][j-1]
                             : 1 + Math.min(d[i-1][j], d[i][j-1], d[i-1][j-1]);
            return d[m][n];
        }

        // Urutan: spesifik dulu (grabfood sebelum grab) agar tidak salah cocok
        var platforms = [
            { key: 'shopeefood', display: 'ShopeeFood' },
            { key: 'grabfood',   display: 'GrabFood'   },
            { key: 'gofood',     display: 'GoFood'      },
            { key: 'tokopedia',  display: 'Tokopedia'   },
            { key: 'shopee',     display: 'Shopee'      },
            { key: 'gojek',      display: 'GoJek'       },
            { key: 'grab',       display: 'Grab'        },
        ];

        var words = rawStore.trim().split(/\s+/);

        // Cek 1 kata dan 2 kata berurutan (menangkap "Grab Food" → "grabfood")
        for (var wi = 0; wi < words.length; wi++) {
            var combos = [ ocrNorm(words[wi]) ];
            if (wi + 1 < words.length) combos.push(ocrNorm(words[wi] + words[wi + 1]));

            for (var ci = 0; ci < combos.length; ci++) {
                var combo = combos[ci];
                if (combo.length < 3) continue;
                for (var pi = 0; pi < platforms.length; pi++) {
                    var p = platforms[pi];
                    // Toleransi maksimal 30% karakter berbeda, minimal 1
                    var maxDist = Math.max(1, Math.floor(p.key.length * 0.3));
                    if (lev(combo, p.key) <= maxDist) return p.display;
                }
            }
        }
        return rawStore;
    }

    /**
     * Baris yang PASTI adalah item menu/belanja — deteksi ini menang atas SKIP_LINE_RE.
     * Cocok jika baris DIMULAI dengan kata-kata modifier makanan/minuman,
     * atau diawali angka lalu diikuti kata-kata tersebut (mis. "2 Iced Latte @Rp35.000").
     */
    var FORCE_ITEM_RE = new RegExp(
        '^(?:\\d+\\s+)?(?:' + [
            // Suhu & kondisi minuman
            'iced?','hot','cold','warm','frozen','chilled',
            // Ukuran
            'large','medium','small','regular','extra\\s+large','xl','xxl','mini',
            // Modifier makanan umum
            'extra','add[\\-\\s]?on','original','special','premium','classic',
            'crispy','grilled','fried','steamed','baked','smoked','roasted',
            'spicy','sweet','salty?','sour','savory','creamy',
            // Bahan / rasa populer
            'vanilla','chocolate','caramel','matcha','taro','strawberry',
            'mango','lemon','lychee','peach','orange','pineapple',
            'hazelnut','mocha','cappuccino','latte','americano','espresso',
            'green\\s+tea','black\\s+tea','milk\\s+tea','thai\\s+tea',
            'fresh','double','triple','half',
            // Bahasa Indonesia
            'es\\s','panas\\s','hangat\\s','dingin\\s',
            'kecil\\s','besar\\s','sedang\\s','jumbo',
            'pedas','manis','asin','gurih','crispy',
        ].join('|') + ')\\s+',
        'i'
    );

    /**
     * Baris yang mengandung biaya layanan (handling, delivery, fee, dll.)
     * dan punya harga → deteksi sebagai item bertag 'service_fee'.
     * Lebih prioritas dari SKIP_LINE_RE untuk baris yang cocok keduanya.
     */
    var SERVICE_FEE_ITEM_RE = new RegExp(
        '(?:' + [
            'handling(?:\\s+fee|\\s+charge)?',
            'delivery(?:\\s+fee|\\s+charge)?',
            'ongkir','ongkos\\s+kirim',
            'biaya\\s+(?:kirim|pengiriman|layanan|antar)',
            'shipping(?:\\s+fee|\\s+charge)?',
            'admin(?:istrasi)?\\s+fee',
            'platform\\s+fee',
            'service\\s+fee',
            'biaya\\s+admin',
        ].join('|') + ')',
        'i'
    );

    /**
     * Baris yang PASTI bukan item belanja.
     * FORCE_ITEM_RE lebih prioritas — jika keduanya cocok, baris tetap dianggap item.
     */
    var SKIP_LINE_RE = new RegExp(
        '(?:' + [
            // Ringkasan pembayaran
            'total','subtotal','sub\\s+total','grand\\s+total',
            'jumlah','bayar','tunai','cash','kembalian','change','kembali',
            // Pajak
            'ppn','pajak','vat','\\btax\\b',
            // Biaya layanan (yang bukan item)
            'service\\s+charge','biaya\\s+layanan','cover\\s+charge',
            'admin(?:istrasi)?\\s+fee','platform\\s+fee',
            // ── BARU: handling, delivery, fee, paid ──
            'handling\\s+fee','handling\\s+charge','handling',
            'delivery\\s+fee','delivery\\s+charge','delivery',
            'ongkos\\s+kirim','ongkir','biaya\\s+kirim','biaya\\s+pengiriman','shipping',
            '\\bfees?\\b','fee\\(s\\)',
            'paid\\s+by','paid\\s+with','\\bpaid\\b',
            'payment\\s+method','payment\\s+by',
            'platform','aplikasi',
            // Diskon
            'diskon?','discount','\\bdisc\\.?\\b','potongan','promo','cashback',
            // Membership / poin
            'poin','point','member',
            // Identitas toko
            'alamat','jalan','jl\\.\\s','no\\.\\s','telp','\\bhp\\s*:',
            'www\\.','https?://',
            // Penutup nota
            'terima\\s*kasih','thank\\s*you','struk','nota\\s+ini',
            'invoice','receipt','kasir','teller','operator',
            'halaman','printed','tanda\\s*tangan','signature',
        ].join('|') + ')',
        'i'
    );

    function parseAndFill(text) {
        var lines   = text.split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
        var allText = lines.join(' ').toLowerCase();
        var total   = 0;
        var store   = '';
        var dateStr = new Date().toISOString().split('T')[0];
        var tax = 0, taxLabel = 'Pajak/PPN';
        var service = 0, serviceLabel = 'Service Charge';
        var discount = 0, discountLabel = 'Diskon';
        var items   = [];

        /* ── 1. Total ── */
        var totalPatterns = [
            /(?:grand\s*total|total\s*bayar|total\s*pembayaran|jumlah\s*bayar)[^\d]*([\d.,]+)/i,
            /(?:total)[^\d]*([\d.,]+)/i,
            /(?:jumlah|bayar|dibayar)[^\d]*([\d.,]+)/i,
        ];
        outer1: for (var tp = 0; tp < totalPatterns.length; tp++) {
            for (var i = 0; i < lines.length; i++) {
                var tm = lines[i].match(totalPatterns[tp]);
                if (tm) { total = parseRupiah(tm[1]); if (total > 0) break outer1; }
            }
        }
        if (!total) {
            // Fallback: ambil nilai Rp terbesar yang ≥ 1000
            var amts = [], reRp = /(?:rp\.?\s*)([\d.,]+)/gi, mmRp;
            for (var ri = 0; ri < lines.length; ri++) { while ((mmRp = reRp.exec(lines[ri])) !== null) { var v = parseRupiah(mmRp[1]); if (v >= 1000) amts.push(v); } }
            if (amts.length) total = Math.max.apply(null, amts);
        }

        /* ── 2. Tanggal ── */
        var datePatterns = [
            /(\d{4})[\/\-\.](\d{1,2})[\/\-\.](\d{1,2})/,     // YYYY-MM-DD
            /(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})/,     // DD/MM/YYYY
            /(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2})\b/,   // DD/MM/YY
        ];
        outer2: for (var dp2 = 0; dp2 < datePatterns.length; dp2++) {
            for (var di = 0; di < lines.length; di++) {
                var dm = lines[di].match(datePatterns[dp2]);
                if (dm) {
                    if (dp2 === 0) dateStr = dm[1] + '-' + pad2(dm[2]) + '-' + pad2(dm[3]);
                    else { var yr = dm[3].length===2?'20'+dm[3]:dm[3]; dateStr = yr+'-'+pad2(dm[2])+'-'+pad2(dm[1]); }
                    break outer2;
                }
            }
        }

        /* ── 3. Nama toko (baris pertama yang punya huruf cukup, bukan angka semua) ── */
        for (var si2 = 0; si2 < Math.min(lines.length, 8); si2++) {
            var ln = lines[si2];
            var letters = (ln.match(/[a-zA-Z]/g) || []).length;
            if (letters >= 3 && !/^\d+$/.test(ln) && ln.length >= 3) {
                store = ln.replace(/[^\w\s&'\.\/\-]/g, '').trim().substring(0, 50);
                break;
            }
        }

        // Koreksi fuzzy: "ofood" → "GoFood", "grabfoo" → "GrabFood", dll.
        store = fixOcrStoreName(store);

        // Fallback: jika toko masih kosong, cari nama platform di seluruh teks
        if (!store) {
            var _pf = [['gofood','GoFood'],['grabfood','GrabFood'],['shopeefood','ShopeeFood'],
                       ['gojek','GoJek'],['grab','Grab'],['shopee','Shopee']];
            for (var _pi = 0; _pi < _pf.length; _pi++) {
                if (allText.indexOf(_pf[_pi][0]) !== -1) { store = _pf[_pi][1]; break; }
            }
        }

        /* ── 4. Pajak / Tax ── */
        for (var xi = 0; xi < lines.length; xi++) {
            var lx = lines[xi];
            var taxM = lx.match(/(?:ppn|pajak|vat|tax)[^\d]*([\d.,]+)/i);
            if (taxM && !tax) {
                tax      = parseRupiah(taxM[1]);
                taxLabel = cleanLabel(lx).substring(0, 30) || 'Pajak/PPN';
            }
        }

        /* ── 5. Service Charge / Biaya Layanan — akumulasi semua baris yang cocok ──
         * Keyword: handling, delivery, ongkir, shipping, other, lain-lain, dll.
         * Jika >1 baris ditemukan: jumlahkan amount, gabungkan label.
         */
        var _svcAmts = [], _svcLbls = [];
        var SVC_RE = /(?:service\s*charge|biaya\s*layanan|admin(?:istrasi)?\s*fee|cover\s*charge|platform\s*fee|handling(?:\s*(?:fee|charge|and))?|delivery(?:\s*(?:fee|charge))?|ongkir|ongkos\s*kirim|biaya\s*(?:kirim|pengiriman|antar|layanan)|shipping(?:\s*(?:fee|charge))?|\bother(?:\s*(?:fee|charge|biaya))?\b|lain[\-\s]+lain|miscellaneous)[^\d]*([\d.,]+)/i;
        for (var yi = 0; yi < lines.length; yi++) {
            var ly = lines[yi];
            var svcM = ly.match(SVC_RE);
            if (svcM) {
                var _sa = parseRupiah(svcM[1]);
                if (_sa > 0) {
                    _svcAmts.push(_sa);
                    var _sl = cleanLabel(ly).substring(0, 40);
                    if (_sl) _svcLbls.push(_sl);
                }
            }
        }
        if (_svcAmts.length > 0) {
            service = _svcAmts.reduce(function (s, v) { return s + v; }, 0);
            if (_svcLbls.length === 0) {
                serviceLabel = 'Biaya Layanan';
            } else if (_svcLbls.length === 1) {
                serviceLabel = _svcLbls[0] || 'Biaya Layanan';
            } else {
                // Lebih dari 1 baris: gabungkan label, atau gunakan generic jika terlalu panjang
                var _joined = _svcLbls.join(' + ');
                serviceLabel = _joined.length <= 45 ? _joined : 'Biaya Layanan';
            }
        }

        /* ── 6. Diskon / Promo ── */
        for (var zi = 0; zi < lines.length; zi++) {
            var lz = lines[zi];
            var discM = lz.match(/(?:diskon?|discount|disc\.?|potongan|promo|cashback)[^\d]*([\d.,]+)/i);
            if (discM && !discount) {
                discount      = parseRupiah(discM[1]);
                discountLabel = cleanLabel(lz).substring(0, 30) || 'Diskon';
            }
        }

        /* ── 6.5. Pre-process: gabungkan baris force-item (tanpa harga) dengan baris harga di bawahnya ──
         * Tesseract kadang memisahkan "2 Iced Latte" dan "@Rp35.000 Rp70.000" menjadi 2 baris.
         * Deteksi: baris force-item tanpa angka, diikuti baris yang isinya hampir semua angka/simbol harga.
         */
        var processedLines = [];
        for (var pi = 0; pi < lines.length; pi++) {
            var pLine = lines[pi];
            var pNext = pi + 1 < lines.length ? lines[pi + 1] : '';
            var lineHasForce = FORCE_ITEM_RE.test(pLine);
            // Baris punya angka ≥4 digit jika ada harga
            var lineHasPrice = /[\d.,]{4,}/.test(pLine);
            // Baris berikutnya adalah "baris harga murni": mulai @/Rp/digit, nyaris tidak ada huruf selain "Rp"
            var cleanedNext  = pNext.replace(/[Rr][Pp]/gi, '').replace(/[@.,\s\d*]/g, '');
            var nextIsPrice  = pNext.length > 2
                && /^[@\d]|^[Rr][Pp]/i.test(pNext)
                && cleanedNext.length < 4;
            if (lineHasForce && !lineHasPrice && nextIsPrice) {
                processedLines.push(pLine + ' ' + pNext);
                pi++; // lewati baris harga yang sudah digabung
            } else {
                processedLines.push(pLine);
            }
        }

        /* ── 7. Item belanja ── */
        for (var ii = 0; ii < processedLines.length; ii++) {
            var line = processedLines[ii];
            if (!line || line.length < 3) continue;
            // Butuh setidaknya satu huruf supaya bukan baris angka murni
            if (!(line.match(/[a-zA-Z]/g) || []).length) continue;

            var isForced = FORCE_ITEM_RE.test(line); // pasti item menu
            var isSkip   = SKIP_LINE_RE.test(line);  // pasti bukan item

            // FORCE_ITEM_RE menang: kalau dipaksa jadi item, abaikan skip
            if (isSkip && !isForced) continue;

            var nm = '', qty = 1, price = 0;

            // Pola A: "2x Nama Item    15.000" / "2 x Nama    15.000"
            var mA = line.match(/^(\d+)\s*[xX]\s*([A-Za-z][^0-9]{2,}?)\s{2,}([\d.,]{3,})\s*$/);
            // Pola B: "Nama Item  2  15.000" (qty di tengah)
            var mB = line.match(/^([A-Za-z][^\d]{2,}?)\s+(\d{1,2})\s{2,}([\d.,]{3,})\s*$/);
            // Pola C: "Nama Item    15.000" (2+ spasi sebelum harga)
            var mC = line.match(/^([A-Za-z].{2,}?)\s{2,}([\d.,]{3,})\s*$/);
            // Pola D: "Nama Item Rp 15.000"
            var mD = line.match(/^([A-Za-z].{2,}?)\s+[Rr][Pp]\.?\s*([\d.,]{3,})\s*$/);
            // Pola E (force): "Iced Americano 32000" — 1 spasi pun OK, awalan huruf
            var mE = isForced
                ? line.match(/^([A-Za-z].{1,}?)\s+([\d.,]{3,})\s*$/)
                : null;
            // Pola F: GoFood/GrabFood — qty + nama + [opsional: @RpSatuan + pemisah —] + RpTotal
            // Menangkap harga TOTAL (Rp paling kanan), bukan harga satuan.
            // Pemisah em-dash "—" antara satuan dan total ikut dikonsumsi agar tidak masuk nama.
            // mF[1]=qty, mF[2]=nama, mF[3]=harga total
            var mF = line.match(/^(\d+)\s+([A-Za-z].+?)(?:\s+@\s*[Rr][Pp]\.?\s*[\d.,]+(?:\s*[—–\-])?)?(?:\s+[—–\-])?\s+[Rr][Pp]\.?\s*([\d.,]+)\s*$/i);
            // Pola G (force): "2 Iced Pandan Latte  31.000" — qty + force-item + harga (tanpa Rp)
            // Hanya berlaku jika isForced agar tidak salah tangkap baris non-item
            var mG = (isForced && !mF)
                ? line.match(/^(\d+)\s+([A-Za-z].+?)\s+([\d.,]{3,})\s*$/)
                : null;

            if (mF)      { qty = parseInt(mF[1]) || 1; nm = mF[2].trim(); var mFTotal = parseRupiah(mF[3]); price = qty > 1 ? Math.round(mFTotal / qty) : mFTotal; }
            else if (mA) { qty = parseInt(mA[1]) || 1; nm = mA[2].trim(); price = parseRupiah(mA[3]); }
            else if (mB) { nm = mB[1].trim(); qty = parseInt(mB[2]) || 1; price = parseRupiah(mB[3]); }
            else if (mD) { nm = mD[1].trim(); price = parseRupiah(mD[2]); }
            else if (mC) { nm = mC[1].trim(); price = parseRupiah(mC[2]); }
            else if (mE) { nm = mE[1].trim(); price = parseRupiah(mE[2]); }
            else if (mG) { qty = parseInt(mG[1]) || 1; nm = mG[2].trim(); price = parseRupiah(mG[3]); }

            // Bersihkan artefak OCR dari nama item: tidak boleh ada angka, Rp, pemisah di nama
            if (nm) {
                nm = nm.replace(/\s+@\s*[Rr][Pp]\.?\s*[\d.,]+(?:\s*[—–\-x×])?\s*$/i, '').trim();
                nm = nm.replace(/\s+[—–\-]\s*$/, '').trim();
                nm = nm.replace(/\b[Rr][Pp]\.?\s*[\d.,]+/gi, '').trim(); // "Rp45", "Rp 5.000"
                nm = nm.replace(/\s+[\d.,]+\s*$/, '').trim();             // angka di akhir nama
                nm = nm.replace(/\s+/g, ' ').trim();
            }

            // Validasi akhir: ada nama, harga masuk akal (≥ 100)
            if (nm && price >= 100 && (!total || price <= total * 2 + 1000)) {
                items.push({ name: nm.substring(0, 60), qty: qty, price: price });
            }
        }

        /* ── Fill form fields ── */
        var fDate  = document.getElementById('v_date');         if (fDate)  fDate.value  = dateStr;
        var fStore = document.getElementById('v_store');        if (fStore) fStore.value = store || '';
        var fTotal = document.getElementById('v_amount');       if (fTotal) fTotal.value = total || '';
        var fTax   = document.getElementById('v_tax');          if (fTax)   fTax.value   = tax || '';
        var fTaxL  = document.getElementById('v_tax_label');    if (fTaxL && tax)   fTaxL.value   = taxLabel;
        var fSvc   = document.getElementById('v_service');      if (fSvc)   fSvc.value   = service || '';
        var fSvcL  = document.getElementById('v_service_label');if (fSvcL && service) fSvcL.value = serviceLabel;
        var fDisc  = document.getElementById('v_discount');     if (fDisc)  fDisc.value  = discount || '';
        var fDiscL = document.getElementById('v_discount_label');if (fDiscL && discount) fDiscL.value = discountLabel;

        /* ── Tebak kategori ── */
        var text2 = (store + ' ' + allText).toLowerCase();
        var catMap = {
            makanan:     ['makan','kopi','cafe','coffee','resto','warung','bakso','nasi','pizza','burger','boba','starbucks','kfc','mcd','kentucky','mcdonald','dunkin','richeese','geprek','ayam','sate','mie','roti','bread','bakery','donut','sushi','thai','chinese','western','es krim','ice cream','bubble','shabu','grill','bbq','seafood'],
            belanja:     ['alfamart','indomaret','supermarket','hypermart','carrefour','swalayan','minimarket','giant','hero','lottemart','ranch','transmart'],
            transportasi:['gojek','grab','ojek','taksi','bensin','parkir','tol','busway','mrt','lrt','krl','commuter','pertamina','shell','vivo','bp'],
            kesehatan:   ['apotek','klinik','dokter','rumah sakit','rs ','obat','vitamin','kimia farma','guardian','watson','century','kf ','prodia'],
            hiburan:     ['netflix','spotify','youtube','disney','bioskop','game','cgv','cinepolis','xxi','21','steam','playstation','nintendo','tix'],
            pendidikan:  ['sekolah','kampus','kursus','buku','bimbel','gramedia','toga mas','toga','library','perpustakaan'],
            tagihan:     ['listrik','air','pdam','internet','wifi','telkom','indihome','first media','pulsa','token','pln','myrepublic'],
            fashion:     ['baju','sepatu','tas','fashion','zara','uniqlo','h&m','cotton','shop','matahari','polo','adidas','nike','puma','converse','vans'],
            rumah:       ['ikea','informa','ace hardware','deterjen','sabun','perabot','home','furniture','depo','bangunan'],
        };
        var detectedCat = 'lainnya';
        for (var cat in catMap) {
            if (catMap[cat].some(function (kw) { return text2.indexOf(kw) !== -1; })) { detectedCat = cat; break; }
        }
        var fCat = document.getElementById('v_category'); if (fCat) fCat.value = detectedCat;

        /* ── Render items ── */
        if (typeof window.renderScanItems === 'function') window.renderScanItems(items);
    }

    /* ── Preview gambar nota saat dipilih ── */
    var fileInput2 = document.getElementById('fileInput');
    if (fileInput2) {
        fileInput2.addEventListener('change', function () {
            var prev = document.getElementById('ocrPreview');
            if (prev && this.files[0]) prev.src = URL.createObjectURL(this.files[0]);
        });
    }

})();

/* ══════════════════════════════════════════════════════════════
   SPLASH SCREEN
   Tampil sekali per sesi browser. Gunakan sessionStorage agar
   tidak muncul lagi saat navigasi antar halaman dalam sesi yang sama.
   ══════════════════════════════════════════════════════════════ */
(function () {
    var splash = document.getElementById('kfSplash');
    if (!splash) return;

    // Jika sudah pernah tampil di sesi ini, langsung sembunyikan
    if (sessionStorage.getItem('kfSplashDone')) {
        splash.classList.add('splash-hidden');
        return;
    }

    // Tampilkan: animasi masuk sudah di CSS (.splash-inner splashIn)
    // Setelah 1.8 detik → mulai animasi keluar
    var SHOW_DURATION = 1800;  // ms tampil (termasuk animasi masuk 550ms)
    var OUT_DURATION  = 420;   // ms animasi keluar (harus cocok dengan CSS)

    setTimeout(function () {
        splash.classList.add('splash-out');
        setTimeout(function () {
            splash.classList.add('splash-hidden');
            sessionStorage.setItem('kfSplashDone', '1');
        }, OUT_DURATION);
    }, SHOW_DURATION);
})();

<?php
require_once __DIR__ . '/functions.php';
requireLogin();
$user        = currentUser();
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,viewport-fit=cover">
<title><?php echo isset($pageTitle) ? esc($pageTitle) . ' — ' : ''; ?>KasFlow</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">
</head>
<body>

<!-- ── Splash Screen (muncul sekali per sesi) ── -->
<div id="kfSplash" aria-hidden="true" role="presentation">
    <div class="splash-inner">
        <div class="splash-mark">K</div>
        <div class="splash-title">KasFlow</div>
        <div class="splash-sub">Keuangan Pribadi</div>
        <div class="splash-bar"><div class="splash-bar-fill"></div></div>
    </div>
</div>

<!-- Mobile top bar -->
<div class="mobile-topbar no-desktop">
    <button class="hamburger-btn" id="sidebarToggle" aria-label="Buka menu" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
    <div class="mobile-brand">
        <span class="mark mark-sm">K</span>
        <span class="mobile-brand-title">KasFlow</span>
    </div>
    <div class="avatar-sm"><?php echo esc(strtoupper(substr($user['name'],0,1))); ?></div>
</div>

<div class="sidebar-overlay" id="sidebarOverlay"></div>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <button class="sidebar-close no-desktop" id="sidebarClose" aria-label="Tutup menu">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
        <div class="sidebar-brand">
            <div class="flex-gap">
                <span class="mark">K</span>
                <div>
                    <div class="title">KasFlow</div>
                    <div class="subtitle">Keuangan Pribadi</div>
                </div>
            </div>
        </div>
        <nav class="sidebar-nav">
            <a href="<?php echo BASE_URL; ?>dashboard.php" class="<?php echo $currentPage==='dashboard.php'?'active':''; ?>" data-tooltip="Dashboard">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg></span>
                <span class="nav-label">Dashboard</span>
            </a>
            <a href="<?php echo BASE_URL; ?>scan.php" class="<?php echo $currentPage==='scan.php'?'active':''; ?>" data-tooltip="Scan Nota">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><line x1="7" y1="12" x2="17" y2="12"/></svg></span>
                <span class="nav-label">Scan Nota</span>
                <span class="nav-badge">OCR</span>
            </a>

            <div class="nav-section-label">Catatan</div>
            <a href="<?php echo BASE_URL; ?>transactions.php" class="<?php echo in_array($currentPage,['transactions.php','transaction_form.php'])?'active':''; ?>" data-tooltip="Transaksi">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><circle cx="3" cy="6" r="1" fill="currentColor"/><circle cx="3" cy="12" r="1" fill="currentColor"/><circle cx="3" cy="18" r="1" fill="currentColor"/></svg></span>
                <span class="nav-label">Transaksi</span>
            </a>
            <a href="<?php echo BASE_URL; ?>analisis.php" class="<?php echo $currentPage==='analisis.php'?'active':''; ?>" data-tooltip="Analisis">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg></span>
                <span class="nav-label">Analisis</span>
            </a>
            <a href="<?php echo BASE_URL; ?>anggaran.php" class="<?php echo $currentPage==='anggaran.php'?'active':''; ?>" data-tooltip="Anggaran">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4z"/></svg></span>
                <span class="nav-label">Anggaran</span>
            </a>
            <a href="<?php echo BASE_URL; ?>kategori.php" class="<?php echo $currentPage==='kategori.php'?'active':''; ?>" data-tooltip="Kategori">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7" stroke-width="3"/></svg></span>
                <span class="nav-label">Kategori</span>
            </a>
            <a href="<?php echo BASE_URL; ?>laporan.php" class="<?php echo $currentPage==='laporan.php'?'active':''; ?>" data-tooltip="Report">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg></span>
                <span class="nav-label">Report</span>
                <span class="nav-badge" style="background:rgba(74,222,128,.18);color:var(--accent-green);">XLS</span>
            </a>

            <div class="nav-section-label">Akun</div>
            <a href="<?php echo BASE_URL; ?>profile.php" class="<?php echo $currentPage==='profile.php'?'active':''; ?>" data-tooltip="Profil">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
                <span class="nav-label">Profil</span>
            </a>
            <a href="<?php echo BASE_URL; ?>logout.php" data-tooltip="Keluar">
                <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg></span>
                <span class="nav-label">Keluar</span>
            </a>
        </nav>
        <div class="sidebar-footer">
            &copy; <?php echo date('Y'); ?> KasFlow
        </div>
    </aside>

    <div class="main">
        <div class="topbar no-mobile">
            <div>
                <div class="page-eyebrow">Panel Keuangan</div>
                <div class="page-title"><?php echo isset($pageTitle) ? esc($pageTitle) : 'Dashboard'; ?></div>
            </div>
            <div class="user-chip">
                <div>
                    <div style="font-weight:600;"><?php echo esc($user['name']); ?></div>
                    <div class="role-tag">Akun Pribadi</div>
                </div>
                <div class="avatar"><?php echo esc(strtoupper(substr($user['name'],0,1))); ?></div>
            </div>
        </div>
        <div class="mobile-page-heading no-desktop">
            <div class="page-eyebrow">Panel Keuangan</div>
            <div class="page-title"><?php echo isset($pageTitle) ? esc($pageTitle) : 'Dashboard'; ?></div>
        </div>
        <div class="content">
<?php
$flashSuccess = flash('success');
$flashError   = flash('error');
if ($flashSuccess): ?>
            <div class="alert alert-success" role="status"><?php echo esc($flashSuccess); ?></div>
<?php endif;
if ($flashError): ?>
            <div class="alert alert-danger" role="alert"><?php echo esc($flashError); ?></div>
<?php endif; ?>

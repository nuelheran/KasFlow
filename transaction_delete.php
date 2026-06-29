<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id  = (int)($_POST['id'] ?? 0);
    $uid = $_SESSION['user_id'];
    if ($id) {
        $conn = getConnection();
        $stmt = $conn->prepare("DELETE FROM transactions WHERE id=? AND user_id=?");
        $stmt->bind_param('ii', $id, $uid);
        $stmt->execute();
        flash('success', 'Transaksi berhasil dihapus.');
    }
}
header('Location: ' . BASE_URL . 'transactions.php');
exit;

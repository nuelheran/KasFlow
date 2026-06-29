<?php
/**
 * fix_password.php — Jalankan SEKALI untuk memperbaiki hash password demo.
 * Setelah berhasil, HAPUS file ini dari server.
 */
require_once __DIR__ . '/config/database.php';

$conn     = getConnection();
$email    = 'manuel@kasflow.id';
$password = 'kasflow123';
$hash     = password_hash($password, PASSWORD_DEFAULT);

$stmt = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
$stmt->bind_param('ss', $hash, $email);
$stmt->execute();

if ($stmt->affected_rows > 0) {
    echo '<p style="font-family:monospace;font-size:16px;color:green;">✅ Password berhasil diperbarui.<br>Hash baru: ' . htmlspecialchars($hash) . '</p>';
    echo '<p style="font-family:monospace;font-size:14px;">Sekarang login dengan:<br>Email: <b>' . $email . '</b><br>Password: <b>' . $password . '</b></p>';
    echo '<p style="color:red;font-family:monospace;font-size:13px;">⚠️ Hapus file <b>fix_password.php</b> ini setelah selesai.</p>';
    echo '<p><a href="/kasflow/login.php" style="font-family:monospace;">→ Ke halaman login</a></p>';
} else {
    echo '<p style="color:orange;font-family:monospace;">Tidak ada baris yang diupdate. Pastikan email ' . $email . ' ada di database.</p>';
}

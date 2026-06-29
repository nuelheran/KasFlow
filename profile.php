<?php
require_once __DIR__ . '/includes/functions.php';
requireLogin();

$conn   = getConnection();
$uid    = $_SESSION['user_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name   = trim($_POST['name'] ?? '');
    $newPw  = $_POST['new_password'] ?? '';
    $confPw = $_POST['confirm_password'] ?? '';

    if (!$name) $errors[] = 'Nama tidak boleh kosong.';
    if ($newPw && strlen($newPw) < 6) $errors[] = 'Password minimal 6 karakter.';
    if ($newPw && $newPw !== $confPw) $errors[] = 'Konfirmasi password tidak sesuai.';

    if (empty($errors)) {
        if ($newPw) {
            $hash  = password_hash($newPw, PASSWORD_DEFAULT);
            $stmtP = $conn->prepare("UPDATE users SET name=?,password=? WHERE id=?");
            $stmtP->bind_param('ssi', $name, $hash, $uid);
            $stmtP->execute();
            $stmtP->close();
        } else {
            $stmtN = $conn->prepare("UPDATE users SET name=? WHERE id=?");
            $stmtN->bind_param('si', $name, $uid);
            $stmtN->execute();
            $stmtN->close();
        }
        $_SESSION['name'] = $name;
        flash('success','Profil berhasil diperbarui!');
        header('Location:'.BASE_URL.'profile.php'); exit;
    }
}

$pageTitle = 'Profil';
require_once __DIR__ . '/includes/header.php';

$user = currentUser();
?>

<?php if ($errors): ?>
<div class="alert alert-danger"><?php echo implode('<br>',array_map('esc',$errors)); ?></div>
<?php endif; ?>

<div class="card" style="max-width:500px;">
    <div class="card-header"><h3>Edit Profil</h3></div>
    <form method="POST">
        <div class="form-group">
            <label>Nama</label>
            <input type="text" name="name" class="form-control" value="<?php echo esc($_POST['name'] ?? $user['name']); ?>" required>
        </div>
        <div class="form-group">
            <label>Email <span class="text-muted">(tidak bisa diubah)</span></label>
            <input type="email" class="form-control" value="<?php echo esc($user['email']); ?>" disabled>
        </div>
        <div class="form-group">
            <label>Password Baru <span class="text-muted">(kosongkan jika tidak diubah)</span></label>
            <input type="password" name="new_password" class="form-control" placeholder="••••••••">
        </div>
        <div class="form-group">
            <label>Konfirmasi Password Baru</label>
            <input type="password" name="confirm_password" class="form-control" placeholder="••••••••">
        </div>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <button type="submit" class="btn btn-primary">💾 Simpan Profil</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

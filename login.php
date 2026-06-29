<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if (isLoggedIn()) {
    header('Location: ' . BASE_URL . 'dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email && $password) {
        $conn = getConnection();
        $stmt = $conn->prepare("SELECT id, name, password FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name']    = $user['name'];
            header('Location: ' . BASE_URL . 'dashboard.php');
            exit;
        }
        $error = 'Email atau password salah. Silakan coba lagi.';
    } else {
        $error = 'Harap isi email dan password.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Login — KasFlow</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <div class="mark-lg">K</div>
        <h1>KasFlow</h1>
        <p class="lead">Alirkan keuanganmu dengan mudah 💚</p>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo esc($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" class="form-control"
                    value="<?php echo esc($_POST['email'] ?? ''); ?>"
                    placeholder="email@kamu.com" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="form-control"
                    placeholder="••••••••" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">
                Masuk ke KasFlow
            </button>
        </form>

        <div class="demo-box">
            <strong>Demo akun:</strong><br>
            Email: <strong>manuel@kasflow.id</strong><br>
            Password: <strong>kasflow123</strong>
        </div>
    </div>
</div>
<script src="<?php echo BASE_URL; ?>assets/js/app.js"></script>
</body>
</html>

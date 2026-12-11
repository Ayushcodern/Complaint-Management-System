<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT admin_id, name, password_hash, role, category_id FROM admins WHERE email = ?');
    $stmt->execute([$email]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);           // new session id on login
        $_SESSION['admin_id'] = (int)$admin['admin_id'];
        $_SESSION['admin_name'] = $admin['name'];
        $_SESSION['admin_role'] = $admin['role'];
        $_SESSION['admin_category_id'] = $admin['category_id'] !== null ? (int)$admin['category_id'] : null;
        header('Location: dashboard.php');
        exit;
    }
    $error = 'Wrong email or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Login — Complaint Management System</title>
<link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>
<body>
<header class="top"><span class="brand">Complaint Management System</span><a href="../index.php">Home</a><a href="../login.php">Citizen Login</a></header>
<div class="container">
  <div class="card auth-card">
    <h1>Admin login</h1>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label for="email">Email</label>
      <input type="email" id="email" name="email" required value="<?= h($_POST['email'] ?? '') ?>">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" required>
      <p><button type="submit">Log in</button></p>
    </form>
    <p class="muted">Authorized department personnel only. <a href="../index.php">Return to portal</a></p>
  </div>
</div>
</body>
</html>

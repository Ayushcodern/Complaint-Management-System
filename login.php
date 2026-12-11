<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare('SELECT user_id, name, password_hash FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);           // new session id on login
        $_SESSION['user_id'] = (int)$user['user_id'];
        $_SESSION['user_name'] = $user['name'];
        header('Location: citizen/dashboard.php');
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
<title>Citizen Login — Complaint Management System</title>
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header class="top"><span class="brand">Complaint Management System</span><a href="index.php">Home</a><a href="register.php">Register</a><a href="admin/login.php">Admin Login</a></header>
<div class="container">
  <div class="card auth-card">
    <h1>Citizen login</h1>
    <?php if (isset($_GET['registered'])): ?><div class="success">Account created. Please log in.</div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label for="email">Email</label>
      <input type="email" id="email" name="email" required value="<?= h($_POST['email'] ?? '') ?>">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" required>
      <p><button type="submit">Log in</button></p>
    </form>
    <p class="muted"><a href="forgot_password.php">Forgot password?</a></p>
    <p class="muted">No account yet? <a href="register.php">Register as a citizen</a></p>
  </div>
</div>
</body>
</html>

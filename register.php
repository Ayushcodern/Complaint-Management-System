<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $address  = trim($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    if ($name === '' || $email === '' || $password === '') {
        $error = 'Name, email and password are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, phone, password_hash, address)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $name, $email, $phone ?: null,
                password_hash($password, PASSWORD_DEFAULT),
                $address ?: null,
            ]);
            header('Location: login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            // 23000 = duplicate key: this email is already registered
            $error = ($e->getCode() === '23000')
                ? 'This email is already registered. Try logging in instead.'
                : public_error('Could not register. Please try again.', $e);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register — Complaint Management System</title>
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header class="top"><span class="brand">Complaint Management System</span><a href="index.php">Home</a><a href="login.php">Citizen Login</a></header>
<div class="container">
  <div class="card auth-card auth-card-wide">
    <h1>Register as a citizen</h1>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label for="name">Full name *</label>
      <input type="text" id="name" name="name" required value="<?= h($_POST['name'] ?? '') ?>">

      <label for="email">Email *</label>
      <input type="email" id="email" name="email" required value="<?= h($_POST['email'] ?? '') ?>">

      <label for="phone">Phone</label>
      <input type="tel" id="phone" name="phone" value="<?= h($_POST['phone'] ?? '') ?>">

      <label for="address">Address</label>
      <textarea id="address" name="address"><?= h($_POST['address'] ?? '') ?></textarea>

      <label for="password">Password * (min 6 characters)</label>
      <input type="password" id="password" name="password" required>

      <label for="confirm">Confirm password *</label>
      <input type="password" id="confirm" name="confirm" required>

      <p><button type="submit">Create account</button></p>
    </form>
    <p class="muted">Already registered? <a href="login.php">Log in</a></p>
  </div>
</div>
</body>
</html>

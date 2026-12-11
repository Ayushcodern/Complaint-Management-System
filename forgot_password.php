<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (APP_BASE_URL === '') {
        $error = 'Password reset is not configured. Please contact the administrator.';
    } else {
        // Same reply whether or not the email exists, so nobody can probe for accounts.
        $message = 'If that email is registered, a reset link has been sent. It is valid for 30 minutes.';
        try {
            $s = $pdo->prepare('SELECT user_id, name FROM users WHERE email = ?');
            $s->execute([$email]);
            $user = $s->fetch();
            if ($user) {
                // Limit: 3 requests per user per hour.
                $r = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
                $r->execute([$user['user_id']]);
                if ((int)$r->fetchColumn() < 3) {
                    $token = bin2hex(random_bytes(32));
                    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))')
                        ->execute([$user['user_id'], hash('sha256', $token)]);
                    $link = APP_BASE_URL . '/reset_password.php?token=' . $token;
                    send_mail($email, 'Reset your password',
                        "Hello " . $user['name'] . ",\n\nUse this link to set a new password (valid for 30 minutes):\n" . $link .
                        "\n\nIf you did not ask for this, ignore this email.");
                }
            }
        } catch (Exception $e) {
            log_error('forgot_password', $e);   // keep the generic message
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Forgot password — Complaint Management System</title>
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header class="top"><span class="brand">Complaint Management System</span><a href="index.php">Home</a><a href="login.php">Citizen Login</a></header>
<div class="container">
  <div class="card auth-card">
    <h1>Forgot password</h1>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($message): ?><div class="success"><?= h($message) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <label for="email">Your registered email</label>
      <input type="email" id="email" name="email" required>
      <p><button type="submit">Send reset link</button></p>
    </form>
    <p class="muted"><a href="login.php">Back to login</a></p>
  </div>
</div>
</body>
</html>

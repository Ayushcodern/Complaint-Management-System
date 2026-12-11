<?php
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$done = false;
$reset = null;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $s = $pdo->prepare('SELECT reset_id, user_id FROM password_resets
                         WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
    $s->execute([hash('sha256', $token)]);
    $reset = $s->fetch();
}

if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (strlen($new) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($new !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        try {
            $pdo->beginTransaction();
            // Mark used first; only one request can win this race.
            $mark = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE reset_id = ? AND used_at IS NULL');
            $mark->execute([$reset['reset_id']]);
            if ($mark->rowCount() !== 1) { throw new Exception('Reset link already used'); }
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $reset['user_id']]);
            // Invalidate any other open reset links for this user.
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
                ->execute([$reset['user_id']]);
            $pdo->commit();
            $done = true;
        } catch (Exception $e) {
            try { $pdo->rollBack(); } catch (Exception $ignored) {}
            log_error('reset_password', $e);
            $error = 'Could not reset the password. Please request a new link.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reset password — Complaint Management System</title>
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header class="top"><span class="brand">Complaint Management System</span><a href="index.php">Home</a><a href="login.php">Citizen Login</a></header>
<div class="container">
  <div class="card auth-card">
    <h1>Set a new password</h1>
    <?php if ($done): ?>
      <div class="success">Your password was changed. You can log in now.</div>
      <p><a href="login.php">Go to login</a></p>
    <?php elseif (!$reset): ?>
      <div class="error">This reset link is invalid or has expired.</div>
      <p><a href="forgot_password.php">Request a new link</a></p>
    <?php else: ?>
      <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= h($token) ?>">
        <label for="new_password">New password (min 8 characters)</label>
        <input type="password" id="new_password" name="new_password" required minlength="8">
        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" required minlength="8">
        <p><button type="submit">Change password</button></p>
      </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>

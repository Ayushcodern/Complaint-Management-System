<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_citizen();

$uid = citizen_id();
$error = '';
$success = '';
$pw_error = '';
$pw_success = '';

$load = $pdo->prepare('SELECT name, email, phone, address FROM users WHERE user_id = ?');
$load->execute([$uid]);
$user = $load->fetch();
if (!$user) { header('Location: ../logout.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name    = trim($_POST['name'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        if ($name === '') {
            $error = 'Name is required.';
        } elseif (mb_strlen($name) > 100 || mb_strlen($phone) > 20 || mb_strlen($address) > 500) {
            $error = 'One of the fields is too long.';
        } elseif ($phone !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $phone)) {
            $error = 'Please enter a valid phone number.';
        } else {
            try {
                $pdo->prepare('UPDATE users SET name = ?, phone = ?, address = ? WHERE user_id = ?')
                    ->execute([$name, $phone ?: null, $address ?: null, $uid]);
                $_SESSION['user_name'] = $name;
                $user['name'] = $name; $user['phone'] = $phone ?: null; $user['address'] = $address ?: null;
                $success = 'Profile updated.';
            } catch (PDOException $e) {
                $error = public_error('Could not update your profile.', $e);
            }
        }
    } elseif ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        $q = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ?');
        $q->execute([$uid]);
        $hash = $q->fetchColumn();
        if (!$hash || !password_verify($current, $hash)) {
            $pw_error = 'Your current password is wrong.';
        } elseif (strlen($new) < 8) {
            $pw_error = 'New password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $pw_error = 'The two new passwords do not match.';
        } elseif ($new === $current) {
            $pw_error = 'New password must be different from the current one.';
        } else {
            try {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
                session_regenerate_id(true);
                $pw_success = 'Password changed.';
            } catch (PDOException $e) {
                $pw_error = public_error('Could not change your password.', $e);
            }
        }
    }
}

$stats = user_stats($pdo, $uid);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Profile — Complaint Management System</title>
<link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>
<body>
<header class="top">
  <span class="brand">Complaint Management System</span>
  <a href="dashboard.php">My Complaints</a>
  <a href="file_complaint.php">File a Complaint</a>
  <a href="feedback.php">Give Feedback</a>
  <a href="profile.php">My Profile</a>
  <span class="right">Hi, <?= h(citizen_name()) ?> · <a href="../logout.php">Logout</a></span>
</header>
<div class="container">
  <div class="card">
    <h1>My profile</h1>
    <div class="grid">
      <div class="stat"><b><?= $stats['total'] ?></b>Complaints filed</div>
      <div class="stat"><b><?= $stats['resolved'] ?></b>Resolved</div>
      <div class="stat"><b><?= $stats['rejected'] ?></b>Rejected</div>
      <div class="stat"><b><?= $stats['open'] ?></b>Open</div>
    </div>
  </div>

  <div class="card">
    <h2>Personal details</h2>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="success"><?= h($success) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="profile">
      <label for="email">Email (cannot be changed)</label>
      <input type="email" id="email" value="<?= h($user['email']) ?>" disabled>
      <label for="name">Full name *</label>
      <input type="text" id="name" name="name" required maxlength="100" value="<?= h($user['name']) ?>">
      <label for="phone">Phone</label>
      <input type="tel" id="phone" name="phone" maxlength="20" value="<?= h($user['phone'] ?? '') ?>">
      <label for="address">Address</label>
      <textarea id="address" name="address" maxlength="500"><?= h($user['address'] ?? '') ?></textarea>
      <p><button type="submit">Save changes</button></p>
    </form>
  </div>

  <div class="card">
    <h2>Change password</h2>
    <?php if ($pw_error): ?><div class="error"><?= h($pw_error) ?></div><?php endif; ?>
    <?php if ($pw_success): ?><div class="success"><?= h($pw_success) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password">
      <label for="current_password">Current password</label>
      <input type="password" id="current_password" name="current_password" required>
      <label for="new_password">New password (min 8 characters)</label>
      <input type="password" id="new_password" name="new_password" required minlength="8">
      <label for="confirm_password">Confirm new password</label>
      <input type="password" id="confirm_password" name="confirm_password" required minlength="8">
      <p><button type="submit">Change password</button></p>
    </form>
  </div>
</div>
</body>
</html>

<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_citizen();

// The citizen's Resolved complaints that have no feedback yet.
$open = $pdo->prepare(
    'SELECT c.complaint_id, c.tracking_code, c.title
     FROM complaints c JOIN statuses s ON s.status_id = c.status_id
     WHERE c.user_id = ? AND s.status_name = \'Resolved\'
       AND NOT EXISTS (SELECT 1 FROM feedback f WHERE f.complaint_id = c.complaint_id)
     ORDER BY c.filed_at DESC'
);
$open->execute([citizen_id()]);
$pending = $open->fetchAll();

$error = '';
$success = '';
$selected = (int)($_GET['complaint_id'] ?? $_POST['complaint_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $complaint_id = (int)($_POST['complaint_id'] ?? 0);
    $rating = (int)($_POST['rating'] ?? 0);
    $comments = trim($_POST['comments'] ?? '');

    if ($rating < 1 || $rating > 5) {
        $error = 'Rating must be between 1 and 5.';
    } else {
        // Re-check ownership + Resolved + no feedback yet (never trust the form alone).
        $chk = $pdo->prepare(
            'SELECT 1 FROM complaints c JOIN statuses s ON s.status_id = c.status_id
             WHERE c.complaint_id = ? AND c.user_id = ? AND s.status_name = \'Resolved\'
               AND NOT EXISTS (SELECT 1 FROM feedback f WHERE f.complaint_id = c.complaint_id)'
        );
        $chk->execute([$complaint_id, citizen_id()]);
        if (!$chk->fetch()) {
            $error = 'That complaint cannot take feedback (not yours, not Resolved, or feedback already given).';
        } else {
            try {
                $pdo->prepare('INSERT INTO feedback (complaint_id, rating, comments) VALUES (?, ?, ?)')
                    ->execute([$complaint_id, $rating, $comments ?: null]);
                $success = 'Thank you — your feedback is saved.';
                // Refresh the list so the just-rated complaint disappears.
                $open->execute([citizen_id()]);
                $pending = $open->fetchAll();
                $selected = 0;
            } catch (PDOException $e) {
                // The page already blocks feedback on non-Resolved complaints,
                // and the UNIQUE rule blocks a second feedback for the same complaint.
                $error = public_error('Could not save feedback.', $e);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Give Feedback — Complaint Management System</title>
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
    <h1>Give feedback</h1>
    <p class="muted">Feedback is allowed only for complaints that are Resolved, and only once per complaint.</p>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="success"><?= h($success) ?></div><?php endif; ?>
    <?php if (!$pending): ?>
      <p class="muted">No resolved complaints are waiting for feedback right now.</p>
    <?php else: ?>
    <form method="post">
      <?= csrf_field() ?>
      <label for="complaint_id">Complaint</label>
      <select id="complaint_id" name="complaint_id" required>
        <?php foreach ($pending as $p): ?>
        <option value="<?= (int)$p['complaint_id'] ?>" <?= $selected === (int)$p['complaint_id'] ? 'selected' : '' ?>>
          <?= h($p['tracking_code']) ?> — <?= h($p['title']) ?>
        </option>
        <?php endforeach; ?>
      </select>
      <label for="rating">Rating (1 = poor, 5 = excellent) *</label>
      <select id="rating" name="rating" required>
        <?php for ($r = 1; $r <= 5; $r++): ?>
        <option value="<?= $r ?>" <?= (($_POST['rating'] ?? '') == $r) ? 'selected' : '' ?>><?= $r ?></option>
        <?php endfor; ?>
      </select>
      <label for="comments">Comments</label>
      <textarea id="comments" name="comments"><?= h($_POST['comments'] ?? '') ?></textarea>
      <p><button type="submit">Submit feedback</button></p>
    </form>
    <?php endif; ?>
    <p><a href="dashboard.php">Back to My Complaints</a></p>
  </div>
</div>
</body>
</html>

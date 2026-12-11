<?php
// track.php — PUBLIC complaint tracking. No login needed.
// A visitor types a tracking code (e.g. CMP-2026-0014) and sees only:
// status, due date, category/area, timeline and the 1-5 rating.
// It never shows the citizen's name, email, phone, the complaint text,
// photos, admin names or the feedback comment.
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';   // starts the session (used for a small lookup limit)

$code_in = strtoupper(trim((string)($_GET['code'] ?? '')));
$searched = ($code_in !== '');
$error = '';
$c = null;

if ($searched) {
    // Light brute-force guard: 15 lookups per 5 minutes per visitor session.
    $now = time();
    $_SESSION['track_hits'] = array_values(array_filter($_SESSION['track_hits'] ?? [], function ($t) use ($now) { return $t > $now - 300; }));
    if (count($_SESSION['track_hits']) >= 15) {
        $error = 'Too many lookups. Please wait a few minutes and try again.';
    } elseif (!preg_match('/^CMP-\d{4}-\d{3,8}$/', $code_in)) {
        $_SESSION['track_hits'][] = $now;
        $error = 'That does not look like a tracking code. It looks like CMP-2026-0014.';
    } else {
        $_SESSION['track_hits'][] = $now;
        try {
            $s = $pdo->prepare(
                'SELECT c.complaint_id, c.tracking_code, c.priority, c.filed_at, c.due_date, c.resolved_at,
                        cat.category_name, a.area_name, st.status_name,
                        CASE WHEN st.status_name IN (\'Pending\', \'In Progress\') AND c.due_date < CURDATE()
                             THEN 1 ELSE 0 END AS is_overdue
                 FROM complaints c
                 JOIN categories cat ON cat.category_id = c.category_id
                 JOIN areas a ON a.area_id = c.area_id
                 JOIN statuses st ON st.status_id = c.status_id
                 WHERE c.tracking_code = ?'
            );
            $s->execute([$code_in]);
            $c = $s->fetch();
            if (!$c) {
                $error = 'No complaint found with that code. Check the code and try again.';
            } else {
                $hs = $pdo->prepare(
                    'SELECT h.changed_at, os.status_name AS old_status, ns.status_name AS new_status, h.remarks
                     FROM status_history h
                     LEFT JOIN statuses os ON os.status_id = h.old_status_id
                     JOIN statuses ns ON ns.status_id = h.new_status_id
                     WHERE h.complaint_id = ? ORDER BY h.history_id'
                );
                $hs->execute([$c['complaint_id']]);
                $history = $hs->fetchAll();
                // Rating only. The comment text is deliberately NOT selected.
                $fs = $pdo->prepare('SELECT rating FROM feedback WHERE complaint_id = ?');
                $fs->execute([$c['complaint_id']]);
                $rating = $fs->fetchColumn();
            }
        } catch (PDOException $e) {
            // Works with both the old and the new db.php: never show the raw SQL error.
            if (function_exists('log_error')) { log_error('track', $e); } else { error_log('track.php: ' . $e->getMessage()); }
            $error = 'Could not look that up right now. Please try again later.';
            $c = null;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Track a Complaint — Complaint Management System</title>
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="index.php">Civic Portal</a>
  <a href="index.php">Overview</a>
  <a href="citizen/file_complaint.php">File Complaint</a>
  <a href="track.php">Track Complaint</a>
  <a href="admin/login.php">Admin</a>
  <span class="right">
    <a href="register.php">Register</a>
    <a class="btn btn-sm" href="login.php">Sign in</a>
  </span>
</header>
<div class="container">
  <div class="card">
    <h1>Track a complaint</h1>
    <p class="muted">Enter the tracking code you received when you filed the complaint. No login needed.</p>
    <form method="get" action="track.php">
      <label for="code">Tracking code</label>
      <input type="text" id="code" name="code" required maxlength="20" placeholder="CMP-2026-0014" value="<?= h($code_in) ?>" autocomplete="off">
      <p><button type="submit">Track</button></p>
    </form>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
  </div>

<?php if ($c): ?>
  <div class="card">
    <h2><?= h($c['tracking_code']) ?></h2>
    <p><?= status_badge($c['status_name']) ?>
      <?php if ($c['is_overdue']): ?><span class="badge badge-overdue">Overdue</span><?php endif; ?></p>
    <table>
      <tr><th style="width:180px">Category</th><td><?= h($c['category_name']) ?></td></tr>
      <tr><th>Area</th><td><?= h($c['area_name']) ?></td></tr>
      <tr><th>Priority</th><td><?= h($c['priority']) ?></td></tr>
      <tr><th>Filed on</th><td><?= h(date('d M Y', strtotime($c['filed_at']))) ?></td></tr>
      <tr><th>Due by</th><td><?= h($c['due_date']) ?></td></tr>
      <tr><th>Resolved on</th><td><?= $c['resolved_at'] ? h(date('d M Y', strtotime($c['resolved_at']))) : '—' ?></td></tr>
      <tr><th>Citizen rating</th><td>
        <?php if ($rating !== false && $rating !== null): ?>
          <?= str_repeat('★', (int)$rating) . str_repeat('☆', 5 - (int)$rating) ?> (<?= (int)$rating ?> / 5)
        <?php elseif ($c['status_name'] === 'Resolved'): ?>
          <span class="muted">Not rated yet</span>
        <?php else: ?>
          <span class="muted">Available once the complaint is resolved</span>
        <?php endif; ?>
      </td></tr>
    </table>
  </div>
  <div class="card">
    <h2>Status timeline</h2>
    <?php if (!$history): ?><p class="muted">No updates yet.</p>
    <?php else: ?>
    <ol class="timeline">
      <?php foreach ($history as $row): ?>
      <li class="tl-<?= h(str_replace(' ', '', $row['new_status'])) ?>">
        <div class="tl-change"><?= $row['old_status'] ? h($row['old_status']) . ' &rarr; ' : '' ?><?= h($row['new_status']) ?></div>
        <?php if (!empty($row['remarks'])): ?><div class="tl-remarks"><?= h($row['remarks']) ?></div><?php endif; ?>
        <div class="tl-meta"><?= h($row['changed_at']) ?></div>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </div>
<?php endif; ?>
</div>
<script src="app.js" defer></script>
</body>
</html>

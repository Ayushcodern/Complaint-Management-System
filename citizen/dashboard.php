<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_citizen();

// Optional status filter (?status=Pending / In Progress / Resolved / Rejected)
$status_filter = $_GET['status'] ?? '';
$valid_statuses = ['Pending', 'In Progress', 'Resolved', 'Rejected'];
if (!in_array($status_filter, $valid_statuses, true)) {
    $status_filter = '';
}

$sql = complaint_details_sql() . ' WHERE c.user_id = ?';
$params = [citizen_id()];
if ($status_filter !== '') {
    $sql .= ' AND status_name = ?';
    $params[] = $status_filter;
}
$sql .= ' ORDER BY filed_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

// Counts for the filter links
$cnt = $pdo->prepare(
    'SELECT status_name, COUNT(*) AS total FROM (' . complaint_details_sql() . ') v
     WHERE user_id = ? GROUP BY status_name'
);
$cnt->execute([citizen_id()]);
$counts = [];
foreach ($cnt->fetchAll() as $row) {
    $counts[$row['status_name']] = (int)$row['total'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Complaints — Complaint Management System</title>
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
    <h1>My complaints</h1>
    <div class="filter-pills">
      <a href="dashboard.php" class="<?= $status_filter === '' ? 'active' : '' ?>">All (<?= array_sum($counts) ?>)</a>
      <?php foreach ($valid_statuses as $s): ?>
        <a href="dashboard.php?status=<?= urlencode($s) ?>" class="<?= $status_filter === $s ? 'active' : '' ?>"><?= h($s) ?> (<?= $counts[$s] ?? 0 ?>)</a>
      <?php endforeach; ?>
      <a class="btn btn-sm" href="file_complaint.php">+ File a Complaint</a>
    </div>
    <?php if (!$complaints): ?>
      <p class="muted">No complaints<?= $status_filter ? ' with status ' . h($status_filter) : '' ?> yet.</p>
    <?php else: ?>
    <table>
      <tr><th>Tracking Code</th><th>Title</th><th>Category / Area</th><th>Status</th><th>Priority</th><th>Filed</th><th>Due</th><th></th></tr>
      <?php foreach ($complaints as $c): ?>
      <tr>
        <td><button type="button" class="copy-code" data-copy="<?= h($c['tracking_code']) ?>" title="Copy tracking code"><?= h($c['tracking_code']) ?></button></td>
        <td><?= h($c['title']) ?></td>
        <td><?= h($c['category_name']) ?><br><span class="muted"><?= h($c['area_name']) ?></span></td>
        <td><?= status_badge($c['status_name']) ?>
          <?php if ($c['is_overdue']): ?><br><span class="badge badge-overdue">Overdue</span><?php endif; ?></td>
        <td class="priority-<?= h($c['priority']) ?>"><?= h($c['priority']) ?></td>
        <td><?= h(date('d M Y', strtotime($c['filed_at']))) ?></td>
        <td><?= h($c['due_date']) ?></td>
        <td><a href="track.php?id=<?= (int)$c['complaint_id'] ?>">Track</a></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>
  <footer class="site-footer"><b>Complaint Management System</b> · DBMS Mini Project · Team InnerJoin</footer>
</div>
<script src="../app.js" defer></script>
</body>
</html>

<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_admin();

$is_super = (admin_role() === 'super_admin');
$cat_filter = $is_super ? null : admin_category_id();   // category admins see only their category

// Overall summary (all complaints, or only this admin's category)
$sql = 'SELECT COUNT(*) AS total,
               COALESCE(SUM(s.status_name = \'Pending\'), 0) AS pending,
               COALESCE(SUM(s.status_name = \'In Progress\'), 0) AS in_progress,
               COALESCE(SUM(s.status_name = \'Resolved\'), 0) AS resolved,
               COALESCE(SUM(s.status_name = \'Rejected\'), 0) AS rejected,
               COALESCE(SUM(s.status_name IN (\'Pending\', \'In Progress\') AND c.due_date < CURDATE()), 0) AS overdue
        FROM complaints c JOIN statuses s ON s.status_id = c.status_id';
$params = [];
if ($cat_filter !== null) { $sql .= ' WHERE c.category_id = ?'; $params[] = $cat_filter; }
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sum = $stmt->fetch();
$closed = (int)$sum['resolved'] + (int)$sum['rejected'];
$resolution_rate = $closed > 0 ? round(100 * (int)$sum['resolved'] / $closed, 1) : null;
$rejection_rate  = $closed > 0 ? round(100 * (int)$sum['rejected'] / $closed, 1) : null;// 7.2 Category-wise report
$sql = 'SELECT cat.category_name, COUNT(*) AS total,
               SUM(s.status_name = \'Resolved\') AS resolved
        FROM complaints c
        JOIN categories cat ON cat.category_id = c.category_id
        JOIN statuses s ON s.status_id = c.status_id';
$params = [];
if ($cat_filter !== null) { $sql .= ' WHERE cat.category_id = ?'; $params[] = $cat_filter; }
$sql .= ' GROUP BY cat.category_id, cat.category_name';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$by_category = $stmt->fetchAll();

// 7.3 Area-wise report
$sql = 'SELECT a.area_name, COUNT(*) AS total
        FROM complaints c JOIN areas a ON a.area_id = c.area_id';
$params = [];
if ($cat_filter !== null) { $sql .= ' WHERE c.category_id = ?'; $params[] = $cat_filter; }
$sql .= ' GROUP BY a.area_id, a.area_name ORDER BY total DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$by_area = $stmt->fetchAll();

// 7.4 Average resolution time (hours) per category
$sql = 'SELECT cat.category_name,
               ROUND(AVG(TIMESTAMPDIFF(HOUR, c.filed_at, c.resolved_at)), 1) AS avg_hours
        FROM complaints c JOIN categories cat ON cat.category_id = c.category_id
        WHERE c.resolved_at IS NOT NULL';
$params = [];
if ($cat_filter !== null) { $sql .= ' AND cat.category_id = ?'; $params[] = $cat_filter; }
$sql .= ' GROUP BY cat.category_id, cat.category_name';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$resolution_time = $stmt->fetchAll();

// 7.6 Admin workload (open complaints per category admin)
if ($is_super) {
    $workload = $pdo->query(
        "SELECT ad.name, COUNT(c.complaint_id) AS open_complaints
         FROM admins ad
         LEFT JOIN complaints c ON c.assigned_admin_id = ad.admin_id AND c.status_id IN (1,2)
         WHERE ad.role = 'category_admin'
         GROUP BY ad.admin_id, ad.name"
    )->fetchAll();
} else {
    $w = $pdo->prepare(
        "SELECT ad.name, COUNT(c.complaint_id) AS open_complaints
         FROM admins ad
         LEFT JOIN complaints c ON c.assigned_admin_id = ad.admin_id AND c.status_id IN (1,2)
         WHERE ad.admin_id = ?
         GROUP BY ad.admin_id, ad.name"
    );
    $w->execute([admin_id()]);
    $workload = $w->fetchAll();
}

// 7.7 Average feedback rating per category
$sql = 'SELECT cat.category_name, ROUND(AVG(f.rating), 2) AS avg_rating, COUNT(*) AS responses
        FROM feedback f
        JOIN complaints c ON c.complaint_id = f.complaint_id
        JOIN categories cat ON cat.category_id = c.category_id';
$params = [];
if ($cat_filter !== null) { $sql .= ' WHERE cat.category_id = ?'; $params[] = $cat_filter; }
$sql .= ' GROUP BY cat.category_id, cat.category_name';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ratings = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reports — Complaint Management System</title>
<link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>
<body>
<header class="top">
  <span class="brand">Complaint Management System</span>
  <a href="dashboard.php">Dashboard</a>
  <a href="complaints.php">Complaints</a>
  <a href="reports.php">Reports</a><a href="impact.php">Impact</a><?php if ($is_super): ?><a href="citizens.php">Citizens</a><?php endif; ?>
  <span class="right"><?= h(admin_name()) ?> (<?= h(admin_role()) ?>) · <a href="../logout.php">Logout</a></span>
</header>
<div class="container">
  <div class="card">
    <h1>Reports<?= $is_super ? '' : ' — your category only' ?></h1>
    <p class="muted">All figures come from the live database (same queries as section 7 of the database script).</p>
  </div>

  <div class="card">
    <h2>Overall summary</h2>
    <div class="grid">
      <div class="stat"><b><?= (int)$sum['total'] ?></b>Raised</div>
      <div class="stat"><b><?= (int)$sum['resolved'] ?></b>Resolved</div>
      <div class="stat"><b><?= (int)$sum['rejected'] ?></b>Rejected</div>
      <div class="stat"><b><?= (int)$sum['pending'] + (int)$sum['in_progress'] ?></b>Still open</div>
      <div class="stat"><b><?= (int)$sum['overdue'] ?></b>Overdue</div>
    </div>
    <p class="muted">
      Of <?= $closed ?> closed complaints:
      <?= $resolution_rate === null ? 'no data yet' : h($resolution_rate) . '% resolved, ' . h($rejection_rate) . '% rejected' ?>.
    </p>
  </div>  <div class="card">
    <h2>Complaints per category</h2>
    <table>
      <tr><th>Category</th><th>Total</th><th>Resolved</th></tr>
      <?php foreach ($by_category as $r): ?>
      <tr><td><?= h($r['category_name']) ?></td><td><?= (int)$r['total'] ?></td><td><?= (int)$r['resolved'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  </div>

  <div class="card">
    <h2>Complaints per area</h2>
    <table>
      <tr><th>Area</th><th>Total</th></tr>
      <?php foreach ($by_area as $r): ?>
      <tr><td><?= h($r['area_name']) ?></td><td><?= (int)$r['total'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  </div>

  <div class="card">
    <h2>Average resolution time per category</h2>
    <?php if (!$resolution_time): ?><p class="muted">No resolved complaints yet.</p>
    <?php else: ?>
    <table>
      <tr><th>Category</th><th>Average Hours (filed → resolved)</th></tr>
      <?php foreach ($resolution_time as $r): ?>
      <tr><td><?= h($r['category_name']) ?></td><td><?= h($r['avg_hours']) ?></td></tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Admin workload (open complaints)</h2>
    <table>
      <tr><th>Admin</th><th>Open Complaints</th></tr>
      <?php foreach ($workload as $r): ?>
      <tr><td><?= h($r['name']) ?></td><td><?= (int)$r['open_complaints'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  </div>

  <div class="card">
    <h2>Average feedback rating per category</h2>
    <?php if (!$ratings): ?><p class="muted">No feedback given yet.</p>
    <?php else: ?>
    <table>
      <tr><th>Category</th><th>Average Rating (out of 5)</th><th>Responses</th></tr>
      <?php foreach ($ratings as $r): ?>
      <tr><td><?= h($r['category_name']) ?></td><td><?= h($r['avg_rating']) ?></td><td><?= (int)$r['responses'] ?></td></tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>
</div>
</body>
</html>

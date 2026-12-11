<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_admin();
// Citizen statistics and legitimacy scores are for super admins only.
if (admin_role() !== 'super_admin') {
    http_response_code(403);
    die('Only a super admin can view citizen statistics.');
}

$per_page = 25;
$page = max(1, (int)($_GET['page'] ?? 1));
$q = trim($_GET['q'] ?? '');
$detail_id = (int)($_GET['user'] ?? 0);

// ---- One citizen's detail view ----
$detail = null;
if ($detail_id > 0) {
    $s = $pdo->prepare('SELECT user_id, name, email, phone FROM users WHERE user_id = ?');
    $s->execute([$detail_id]);
    $detail = $s->fetch();
    if ($detail) {
        $detail_stats = user_stats($pdo, $detail_id);
        $detail_leg = legitimacy($detail_stats['resolved'], $detail_stats['rejected']);
        $r = $pdo->prepare(
            'SELECT c.complaint_id, c.tracking_code, c.title, c.filed_at,
                    (SELECT h.remarks FROM status_history h
                     WHERE h.complaint_id = c.complaint_id AND h.new_status_id = c.status_id
                     ORDER BY h.history_id DESC LIMIT 1) AS reason
             FROM complaints c JOIN statuses s ON s.status_id = c.status_id
             WHERE c.user_id = ? AND s.status_name = \'Rejected\'
             ORDER BY c.filed_at DESC'
        );
        $r->execute([$detail_id]);
        $rejected_list = $r->fetchAll();
    }
}

// ---- List of citizens ----
$where = '';
$params = [];
if ($q !== '') {
    $where = ' WHERE (u.name LIKE ? OR u.email LIKE ?)';
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $params = [$like, $like];
}
$cnt = $pdo->prepare('SELECT COUNT(*) FROM users u' . $where);
$cnt->execute($params);
$total_users = (int)$cnt->fetchColumn();
$pages = max(1, (int)ceil($total_users / $per_page));
$page = min($page, $pages);
$offset = ($page - 1) * $per_page;

$sql = 'SELECT u.user_id, u.name, u.email,
               COUNT(c.complaint_id) AS total,
               COALESCE(SUM(s.status_name = \'Resolved\'), 0) AS resolved,
               COALESCE(SUM(s.status_name = \'Rejected\'), 0) AS rejected,
               COALESCE(SUM(s.status_name IN (\'Pending\', \'In Progress\')), 0) AS open_count
        FROM users u
        LEFT JOIN complaints c ON c.user_id = u.user_id
        LEFT JOIN statuses s ON s.status_id = c.status_id'
     . $where . '
        GROUP BY u.user_id, u.name, u.email
        ORDER BY total DESC, u.name
        LIMIT ' . (int)$per_page . ' OFFSET ' . (int)$offset;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

function page_link($p, $q) { return 'citizens.php?page=' . (int)$p . ($q !== '' ? '&q=' . urlencode($q) : ''); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Citizens — Complaint Management System</title>
<link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>
<body>
<header class="top">
  <span class="brand">Complaint Management System</span>
  <a href="dashboard.php">Dashboard</a>
  <a href="complaints.php">Complaints</a>
  <a href="reports.php">Reports</a><a href="impact.php">Impact</a>
  <a href="citizens.php">Citizens</a>
  <span class="right"><?= h(admin_name()) ?> (<?= h(admin_role()) ?>) · <a href="../logout.php">Logout</a></span>
</header>
<div class="container">
<?php if ($detail): ?>
  <div class="card">
    <h1><?= h($detail['name']) ?></h1>
    <p class="muted"><?= h($detail['email']) ?><?= $detail['phone'] ? ' · ' . h($detail['phone']) : '' ?></p>
    <div class="grid">
      <div class="stat"><b><?= $detail_stats['total'] ?></b>Filed</div>
      <div class="stat"><b><?= $detail_stats['resolved'] ?></b>Resolved</div>
      <div class="stat"><b><?= $detail_stats['rejected'] ?></b>Rejected</div>
      <div class="stat"><b><?= $detail_stats['open'] ?></b>Open</div>
      <div class="stat"><b><?= $detail_leg['score'] === null ? '—' : (int)$detail_leg['score'] . '%' ?></b><?= h($detail_leg['label']) ?></div>
    </div>
    <p class="muted">Legitimacy score = Resolved ÷ (Resolved + Rejected). It is shown once a citizen has at least 3 closed complaints.</p>
  </div>
  <div class="card">
    <h2>Rejected complaints</h2>
    <?php if (!$rejected_list): ?><p class="muted">None.</p>
    <?php else: ?>
    <table>
      <tr><th>Tracking Code</th><th>Title</th><th>Filed</th><th>Rejection reason</th><th></th></tr>
      <?php foreach ($rejected_list as $rj): ?>
      <tr>
        <td><?= h($rj['tracking_code']) ?></td>
        <td><?= h($rj['title']) ?></td>
        <td><?= h(date('d M Y', strtotime($rj['filed_at']))) ?></td>
        <td><?= h($rj['reason'] ?? '—') ?></td>
        <td><a href="update_status.php?id=<?= (int)$rj['complaint_id'] ?>">Open</a></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
    <p><a href="citizens.php">&lsaquo; Back to all citizens</a></p>
  </div>
<?php else: ?>
  <div class="card">
    <h1>Citizens</h1>
    <form method="get">
      <label for="q">Search by name or email</label>
      <input type="text" id="q" name="q" value="<?= h($q) ?>" maxlength="100">
      <p><button type="submit">Search</button></p>
    </form>
    <?php if (!$rows): ?>
      <p class="muted">No citizens found.</p>
    <?php else: ?>
    <table>
      <tr><th>Citizen</th><th>Filed</th><th>Resolved</th><th>Rejected</th><th>Open</th><th>Legitimacy</th></tr>
      <?php foreach ($rows as $r): ?>
      <?php $leg = legitimacy($r['resolved'], $r['rejected']); ?>
      <tr>
        <td><a href="citizens.php?user=<?= (int)$r['user_id'] ?>"><?= h($r['name']) ?></a><br><span class="muted"><?= h($r['email']) ?></span></td>
        <td><?= (int)$r['total'] ?></td>
        <td><?= (int)$r['resolved'] ?></td>
        <td><?= (int)$r['rejected'] ?></td>
        <td><?= (int)$r['open_count'] ?></td>
        <td><?= $leg['score'] === null ? '<span class="muted">' . h($leg['label']) . '</span>' : (int)$leg['score'] . '% · ' . h($leg['label']) ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <p class="muted">
      Page <?= (int)$page ?> of <?= (int)$pages ?> (<?= (int)$total_users ?> citizens)
      <?php if ($page > 1): ?> · <a href="<?= h(page_link($page - 1, $q)) ?>">&lsaquo; Previous</a><?php endif; ?>
      <?php if ($page < $pages): ?> · <a href="<?= h(page_link($page + 1, $q)) ?>">Next &rsaquo;</a><?php endif; ?>
    </p>
    <?php endif; ?>
  </div>
<?php endif; ?>
</div>
</body>
</html>

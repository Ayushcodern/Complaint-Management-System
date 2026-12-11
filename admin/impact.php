<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_admin();
$is_super = (admin_role() === 'super_admin');
$cat_filter = $is_super ? null : admin_category_id();   // category admins see only their category

// Optional " AND c.category_id = ?" for every query below.
$cf = ($cat_filter !== null) ? ' AND c.category_id = ?' : '';
$cp = ($cat_filter !== null) ? [$cat_filter] : [];

function q_one($pdo, $sql, $params) { $s = $pdo->prepare($sql); $s->execute($params); return $s->fetch(); }
function q_all($pdo, $sql, $params) { $s = $pdo->prepare($sql); $s->execute($params); return $s->fetchAll(); }
function pct($num, $den) { return $den > 0 ? round(100 * $num / $den, 1) : null; }
function fmt_pct($v) { return $v === null ? '—' : $v . '%'; }
function fmt_hours($h) {
    if ($h === null) { return '—'; }
    return $h >= 48 ? round($h / 24, 1) . ' days' : round($h, 1) . ' hrs';
}

// ---- Headline numbers: all resolved complaints ----
$head = q_one($pdo,
    'SELECT COUNT(*) AS resolved,
            AVG(TIMESTAMPDIFF(HOUR, c.filed_at, c.resolved_at)) AS avg_hours,
            COALESCE(SUM(DATE(c.resolved_at) <= c.due_date), 0) AS on_time
     FROM complaints c JOIN statuses s ON s.status_id = c.status_id
     WHERE s.status_name = \'Resolved\' AND c.resolved_at IS NOT NULL' . $cf, $cp);
$rate = q_one($pdo,
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(s.status_name = \'Resolved\'), 0) AS resolved,
            COALESCE(SUM(s.status_name = \'Rejected\'), 0) AS rejected,
            COALESCE(SUM(s.status_name IN (\'Pending\', \'In Progress\') AND c.due_date < CURDATE()), 0) AS overdue
     FROM complaints c JOIN statuses s ON s.status_id = c.status_id WHERE 1 = 1' . $cf, $cp);
$fb = q_one($pdo,
    'SELECT COUNT(*) AS n, AVG(f.rating) AS avg_rating, COALESCE(SUM(f.rating >= 4), 0) AS happy
     FROM feedback f JOIN complaints c ON c.complaint_id = f.complaint_id WHERE 1 = 1' . $cf, $cp);

// ---- Last 30 days vs the 30 days before (is it getting better?) ----
function period($pdo, $from_days, $to_days, $cf, $cp) {
    // Complaints RESOLVED between (today - from_days) and (today - to_days).
    $r = q_one($pdo,
        'SELECT COUNT(*) AS resolved,
                AVG(TIMESTAMPDIFF(HOUR, c.filed_at, c.resolved_at)) AS avg_hours,
                COALESCE(SUM(DATE(c.resolved_at) <= c.due_date), 0) AS on_time
         FROM complaints c JOIN statuses s ON s.status_id = c.status_id
         WHERE s.status_name = \'Resolved\' AND c.resolved_at >= (NOW() - INTERVAL ' . (int)$from_days . ' DAY)
           AND c.resolved_at < (NOW() - INTERVAL ' . (int)$to_days . ' DAY)' . $cf, $cp);
    $f = q_one($pdo,
        'SELECT COUNT(*) AS filed FROM complaints c
         WHERE c.filed_at >= (NOW() - INTERVAL ' . (int)$from_days . ' DAY)
           AND c.filed_at < (NOW() - INTERVAL ' . (int)$to_days . ' DAY)' . $cf, $cp);
    $rt = q_one($pdo,
        'SELECT AVG(f.rating) AS avg_rating FROM feedback f JOIN complaints c ON c.complaint_id = f.complaint_id
         WHERE f.given_at >= (NOW() - INTERVAL ' . (int)$from_days . ' DAY)
           AND f.given_at < (NOW() - INTERVAL ' . (int)$to_days . ' DAY)' . $cf, $cp);
    return [
        'filed'     => (int)$f['filed'],
        'resolved'  => (int)$r['resolved'],
        'avg_hours' => $r['avg_hours'] !== null ? (float)$r['avg_hours'] : null,
        'on_time'   => pct((int)$r['on_time'], (int)$r['resolved']),
        'rating'    => $rt['avg_rating'] !== null ? round((float)$rt['avg_rating'], 2) : null,
    ];
}
$now  = period($pdo, 30, 0, $cf, $cp);
$prev = period($pdo, 60, 30, $cf, $cp);

// Arrow + wording. $higher_is_better tells us whether up is good.
function change($now, $prev, $higher_is_better, $unit = '') {
    if ($now === null || $prev === null) { return '<span class="muted">not enough data</span>'; }
    $d = round($now - $prev, 1);
    if ($d == 0) { return '<span class="muted">no change</span>'; }
    $good = ($d > 0) === $higher_is_better;
    return '<b>' . ($d > 0 ? '▲ +' : '▼ ') . h($d) . h($unit) . '</b> ' . ($good ? '(better)' : '(worse)');
}

// ---- Monthly trend: last 6 months, filed vs resolved ----
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("first day of -$i month"));
    $months[$key] = ['filed' => 0, 'resolved' => 0];
}
foreach (q_all($pdo, 'SELECT DATE_FORMAT(c.filed_at, \'%Y-%m\') AS m, COUNT(*) AS n FROM complaints c
                      WHERE c.filed_at >= DATE_FORMAT(NOW() - INTERVAL 5 MONTH, \'%Y-%m-01\')' . $cf . ' GROUP BY m', $cp) as $r) {
    if (isset($months[$r['m']])) { $months[$r['m']]['filed'] = (int)$r['n']; }
}
foreach (q_all($pdo, 'SELECT DATE_FORMAT(c.resolved_at, \'%Y-%m\') AS m, COUNT(*) AS n FROM complaints c
                      WHERE c.resolved_at IS NOT NULL
                        AND c.resolved_at >= DATE_FORMAT(NOW() - INTERVAL 5 MONTH, \'%Y-%m-01\')' . $cf . ' GROUP BY m', $cp) as $r) {
    if (isset($months[$r['m']])) { $months[$r['m']]['resolved'] = (int)$r['n']; }
}
$max_bar = 1;
foreach ($months as $m) { $max_bar = max($max_bar, $m['filed'], $m['resolved']); }

// ---- Per category ----
$by_cat = q_all($pdo,
    'SELECT cat.category_name, COUNT(c.complaint_id) AS filed,
            COALESCE(SUM(s.status_name = \'Resolved\'), 0) AS resolved,
            COALESCE(SUM(s.status_name = \'Resolved\' AND DATE(c.resolved_at) <= c.due_date), 0) AS on_time,
            AVG(CASE WHEN s.status_name = \'Resolved\' THEN TIMESTAMPDIFF(HOUR, c.filed_at, c.resolved_at) END) AS avg_hours
     FROM categories cat
     LEFT JOIN complaints c ON c.category_id = cat.category_id
     LEFT JOIN statuses s ON s.status_id = c.status_id
     WHERE 1 = 1' . ($cat_filter !== null ? ' AND cat.category_id = ?' : '') . '
     GROUP BY cat.category_id, cat.category_name ORDER BY resolved DESC', $cp);
$cat_rating = [];
foreach (q_all($pdo, 'SELECT c.category_id, AVG(f.rating) AS r FROM feedback f JOIN complaints c ON c.complaint_id = f.complaint_id GROUP BY c.category_id', []) as $r) {
    $cat_rating[(int)$r['category_id']] = round((float)$r['r'], 2);
}
$cat_ids = [];
foreach ($pdo->query('SELECT category_id, category_name FROM categories')->fetchAll() as $r) { $cat_ids[$r['category_name']] = (int)$r['category_id']; }

// ---- Per admin (who is delivering) ----
$admin_sql = 'SELECT ad.name,
        COUNT(c.complaint_id) AS handled,
        COALESCE(SUM(s.status_name = \'Resolved\'), 0) AS resolved,
        COALESCE(SUM(s.status_name = \'Rejected\'), 0) AS rejected,
        AVG(CASE WHEN s.status_name = \'Resolved\' THEN TIMESTAMPDIFF(HOUR, c.filed_at, c.resolved_at) END) AS avg_hours,
        (SELECT AVG(f.rating) FROM feedback f JOIN complaints c2 ON c2.complaint_id = f.complaint_id
         WHERE c2.assigned_admin_id = ad.admin_id) AS avg_rating
     FROM admins ad
     LEFT JOIN complaints c ON c.assigned_admin_id = ad.admin_id
     LEFT JOIN statuses s ON s.status_id = c.status_id
     WHERE ad.role = \'category_admin\'' . ($cat_filter !== null ? ' AND ad.category_id = ?' : '') . '
     GROUP BY ad.admin_id, ad.name ORDER BY resolved DESC';
$by_admin = q_all($pdo, $admin_sql, $cp);

$resolved_total = (int)$head['resolved'];
$closed = (int)$rate['resolved'] + (int)$rate['rejected'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Impact — Complaint Management System</title>
<link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
</head>
<body>
<header class="top">
  <span class="brand">Complaint Management System</span>
  <a href="dashboard.php">Dashboard</a>
  <a href="complaints.php">Complaints</a>
  <a href="reports.php">Reports</a>
  <a href="impact.php">Impact</a>
  <?php if ($is_super): ?><a href="citizens.php">Citizens</a><?php endif; ?>
  <span class="right"><?= h(admin_name()) ?> (<?= h(admin_role()) ?>) · <a href="../logout.php">Logout</a></span>
</header>
<div class="container">
  <div class="card">
    <h1>Impact<?= $is_super ? '' : ' — your category only' ?></h1>
    <p class="muted">What the resolved complaints achieved: how many were fixed, how fast, whether on time, and how citizens rated the result.</p>
    <div class="grid">
      <div class="stat"><b><?= $resolved_total ?></b>Problems solved</div>
      <div class="stat"><b><?= fmt_pct(pct((int)$head['on_time'], $resolved_total)) ?></b>Solved within deadline</div>
      <div class="stat"><b><?= h(fmt_hours($head['avg_hours'] !== null ? (float)$head['avg_hours'] : null)) ?></b>Average time to solve</div>
      <div class="stat"><b><?= $fb['avg_rating'] !== null ? h(round((float)$fb['avg_rating'], 1)) . ' / 5' : '—' ?></b>Citizen rating</div>
      <div class="stat"><b><?= fmt_pct(pct((int)$fb['happy'], (int)$fb['n'])) ?></b>Rated 4★ or more</div>
    </div>
    <p class="muted">
      <?= fmt_pct(pct((int)$rate['resolved'], $closed)) ?> of closed complaints were resolved (the rest were rejected).
      <?= (int)$rate['overdue'] ?> open complaint(s) are past their deadline right now.
      Ratings come from <?= (int)$fb['n'] ?> feedback response(s).
    </p>
  </div>

  <div class="card">
    <h2>Last 30 days vs the 30 days before</h2>
    <table>
      <tr><th>Measure</th><th>Last 30 days</th><th>Previous 30 days</th><th>Change</th></tr>
      <tr><td>Complaints filed</td><td><?= $now['filed'] ?></td><td><?= $prev['filed'] ?></td><td><span class="muted">demand</span></td></tr>
      <tr><td>Complaints resolved</td><td><?= $now['resolved'] ?></td><td><?= $prev['resolved'] ?></td><td><?= change($now['resolved'], $prev['resolved'], true) ?></td></tr>
      <tr><td>Resolved within deadline</td><td><?= fmt_pct($now['on_time']) ?></td><td><?= fmt_pct($prev['on_time']) ?></td><td><?= change($now['on_time'], $prev['on_time'], true, ' pts') ?></td></tr>
      <tr><td>Average time to solve</td><td><?= h(fmt_hours($now['avg_hours'])) ?></td><td><?= h(fmt_hours($prev['avg_hours'])) ?></td><td><?= change($now['avg_hours'] !== null ? round($now['avg_hours'], 1) : null, $prev['avg_hours'] !== null ? round($prev['avg_hours'], 1) : null, false, ' hrs') ?></td></tr>
      <tr><td>Average rating</td><td><?= $now['rating'] ?? '—' ?></td><td><?= $prev['rating'] ?? '—' ?></td><td><?= change($now['rating'], $prev['rating'], true) ?></td></tr>
    </table>
  </div>

  <div class="card">
    <h2>Monthly trend (last 6 months)</h2>
    <table>
      <tr><th>Month</th><th>Filed</th><th>Resolved</th><th style="width:40%">Resolved vs filed</th></tr>
      <?php foreach ($months as $key => $m): ?>
      <tr>
        <td><?= h(date('M Y', strtotime($key . '-01'))) ?></td>
        <td><?= $m['filed'] ?></td>
        <td><?= $m['resolved'] ?></td>
        <td>
          <div style="background:var(--gallery,#eee);border-radius:6px;height:10px;margin-bottom:4px;"><div style="width:<?= round(100 * $m['filed'] / $max_bar) ?>%;height:10px;border-radius:6px;background:#9bb3a6;"></div></div>
          <div style="background:var(--gallery,#eee);border-radius:6px;height:10px;"><div style="width:<?= round(100 * $m['resolved'] / $max_bar) ?>%;height:10px;border-radius:6px;background:#1b6b4a;"></div></div>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
    <p class="muted">Light bar = filed, dark bar = resolved. Resolved is counted in the month it was resolved.</p>
  </div>

  <div class="card">
    <h2>Impact by category</h2>
    <table>
      <tr><th>Category</th><th>Filed</th><th>Solved</th><th>Within deadline</th><th>Avg time to solve</th><th>Rating</th></tr>
      <?php foreach ($by_cat as $r): ?>
      <tr>
        <td><?= h($r['category_name']) ?></td>
        <td><?= (int)$r['filed'] ?></td>
        <td><?= (int)$r['resolved'] ?></td>
        <td><?= fmt_pct(pct((int)$r['on_time'], (int)$r['resolved'])) ?></td>
        <td><?= h(fmt_hours($r['avg_hours'] !== null ? (float)$r['avg_hours'] : null)) ?></td>
        <td><?= $cat_rating[$cat_ids[$r['category_name']] ?? 0] ?? '—' ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <div class="card">
    <h2>Impact by admin</h2>
    <table>
      <tr><th>Admin</th><th>Handled</th><th>Solved</th><th>Rejected</th><th>Avg time to solve</th><th>Rating</th></tr>
      <?php foreach ($by_admin as $r): ?>
      <tr>
        <td><?= h($r['name']) ?></td>
        <td><?= (int)$r['handled'] ?></td>
        <td><?= (int)$r['resolved'] ?></td>
        <td><?= (int)$r['rejected'] ?></td>
        <td><?= h(fmt_hours($r['avg_hours'] !== null ? (float)$r['avg_hours'] : null)) ?></td>
        <td><?= $r['avg_rating'] !== null ? h(round((float)$r['avg_rating'], 2)) : '—' ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>
</body>
</html>

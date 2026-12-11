<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_admin();

$is_super = (admin_role() === 'super_admin');
$cat_filter = $is_super ? null : admin_category_id();   // category admins see only their category

// 7.1 Complaints per status (LEFT JOIN keeps statuses with 0)
$sql = 'SELECT s.status_name, COUNT(c.complaint_id) AS total
        FROM statuses s LEFT JOIN complaints c
          ON c.status_id = s.status_id' . ($cat_filter !== null ? ' AND c.category_id = ?' : '') . '
        GROUP BY s.status_id, s.status_name ORDER BY s.status_id';
$stmt = $pdo->prepare($sql);
$stmt->execute($cat_filter !== null ? [$cat_filter] : []);
$counts = [];
foreach ($stmt->fetchAll() as $row) {
    $counts[$row['status_name']] = (int)$row['total'];
}

// 7.5 Overdue complaints (same columns the old view had)
$sql = 'SELECT tracking_code, title, category_name, status_name, due_date,
               DATEDIFF(CURDATE(), due_date) AS days_overdue
        FROM (' . complaint_details_sql() . ') v WHERE is_overdue = 1';
$params = [];
if ($cat_filter !== null) { $sql .= ' AND category_id = ?'; $params[] = $cat_filter; }
$sql .= ' ORDER BY days_overdue DESC LIMIT 10';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$overdue = $stmt->fetchAll();

// Latest 10 complaints
$sql = complaint_details_sql();
$params = [];
if ($cat_filter !== null) { $sql .= ' WHERE c.category_id = ?'; $params[] = $cat_filter; }
$sql .= ' ORDER BY filed_at DESC LIMIT 10';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$recent = $stmt->fetchAll();

// 7.6 Admin workload — super admin sees every category admin; a category admin
// sees only their own open-complaint count.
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
        'SELECT COUNT(*) FROM complaints WHERE assigned_admin_id = ? AND status_id IN (1,2)'
    );
    $w->execute([admin_id()]);
    $my_open = (int)$w->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Dashboard — Complaint Management System</title>
<link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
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
    <h1>Admin dashboard<?= $is_super ? '' : ' — ' . h($_SESSION['admin_name']) ?></h1>
    <div class="grid">
      <?php foreach (['Pending', 'In Progress', 'Resolved', 'Rejected'] as $s): ?>
      <div class="stat"><b><?= $counts[$s] ?? 0 ?></b><?= h($s) ?></div>
      <?php endforeach; ?>
    </div>
    <?php if (!$is_super): ?>
      <p class="muted">You handle one category only. Open complaints assigned to you: <b><?= $my_open ?></b></p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Overdue complaints</h2>
    <?php if (!$overdue): ?><p class="muted">Nothing overdue. Good.</p>
    <?php else: ?>
    <table>
      <tr><th>Tracking Code</th><th>Title</th><th>Category</th><th>Status</th><th>Due</th><th>Days Overdue</th></tr>
      <?php foreach ($overdue as $o): ?>
      <tr>
        <td><?= h($o['tracking_code']) ?></td>
        <td><?= h($o['title']) ?></td>
        <td><?= h($o['category_name']) ?></td>
        <td><?= status_badge($o['status_name']) ?></td>
        <td><?= h($o['due_date']) ?></td>
        <td><?= (int)$o['days_overdue'] ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>

  <?php if ($is_super): ?>
  <div class="card">
    <h2>Admin workload (open complaints per category admin)</h2>
    <table>
      <tr><th>Admin</th><th>Open Complaints</th></tr>
      <?php foreach ($workload as $w): ?>
      <tr><td><?= h($w['name']) ?></td><td><?= (int)$w['open_complaints'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>Latest complaints</h2>
    <table>
      <tr><th>Tracking Code</th><th>Title</th><th>Category / Location</th><th>Citizen</th><th>Status</th><th>Priority</th><th>Filed</th><th>Assigned To</th><th></th></tr>
      <?php foreach ($recent as $c): ?>
      <?php $loc = parse_location_coords($c['location_detail'] ?? ''); ?>
      <tr>
        <td><?= h($c['tracking_code']) ?></td>
        <td><?= h($c['title']) ?><?php if (!empty($c['photo_count'])): ?><br><a class="muted" href="update_status.php?id=<?= (int)$c['complaint_id'] ?>">&#128247; <?= (int)$c['photo_count'] ?> photo(s)</a><?php endif; ?></td>
        <td><?= h($c['category_name']) ?><br><span class="muted"><?= h($c['area_name']) ?><?= $loc['text'] !== '' ? ' · ' . h($loc['text']) : '' ?></span></td>
        <td><?= h($c['citizen_name']) ?></td>
        <td><?= status_badge($c['status_name']) ?></td>
        <td><?= h($c['priority']) ?></td>
        <td><?= h(date('d M Y', strtotime($c['filed_at']))) ?></td>
        <td><?= h($c['assigned_admin'] ?? '—') ?></td>
        <td><a href="update_status.php?id=<?= (int)$c['complaint_id'] ?>">Update</a></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <p><a href="complaints.php">View all complaints →</a></p>
  </div>

  <?php
  $map_pins = [];
  foreach ($recent as $r) {
      $p = parse_location_coords($r['location_detail'] ?? '');
      if ($p['lat'] !== null && $p['lng'] !== null) {
          $map_pins[] = [
              'id'     => (int)$r['complaint_id'],
              'code'   => $r['tracking_code'],
              'title'  => $r['title'],
              'status' => $r['status_name'],
              'lat'    => $p['lat'],
              'lng'    => $p['lng'],
          ];
      }
  }
  ?>
  <div class="card">
    <h2>Pinned complaint locations</h2>
    <p class="muted" style="margin-top:-6px;margin-bottom:14px;">
      <?= $map_pins ? count($map_pins) . ' recent complaint(s) with map pins.' : 'No recent complaints have map pins yet — pins dropped by citizens appear here automatically.' ?>
    </p>
    <div id="admin-overview-map" class="map-box"></div>
  </div>
</div>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (typeof L === 'undefined') return;
  var pins = <?= json_encode($map_pins) ?>;
  var center = pins.length ? [pins[0].lat, pins[0].lng] : [22.7196, 75.8577];
  var map = L.map('admin-overview-map').setView(center, pins.length ? 13 : 12);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  if (pins.length) {
    var bounds = [];
    pins.forEach(function (p) {
      var m = L.marker([p.lat, p.lng]).addTo(map);
      m.bindPopup('<strong>' + p.code + '</strong><br>' + p.title + '<br><em>' + p.status + '</em><br><a href="update_status.php?id=' + p.id + '">Open &rsaquo;</a>');
      bounds.push([p.lat, p.lng]);
    });
    if (bounds.length > 1) map.fitBounds(bounds, { padding: [30, 30] });
  }
});
</script>
</body>
</html>

<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_citizen();

// Accept ?id= (from the dashboard) or ?code=CMP-2026-0001 (after filing).
$complaint = null;
if (isset($_GET['id'])) {
    $stmt = $pdo->prepare(
        complaint_details_sql() . ' WHERE complaint_id = ? AND c.user_id = ?'
    );
    $stmt->execute([(int)$_GET['id'], citizen_id()]);
    $complaint = $stmt->fetch();
} elseif (isset($_GET['code'])) {
    $stmt = $pdo->prepare(
        complaint_details_sql() . ' WHERE tracking_code = ? AND c.user_id = ?'
    );
    $stmt->execute([trim($_GET['code']), citizen_id()]);
    $complaint = $stmt->fetch();
}

if ($complaint) {
    $cid = (int)$complaint['complaint_id'];
    // Description + location detail are not in the view, so fetch them here.
    $det = $pdo->prepare('SELECT description, location_detail FROM complaints WHERE complaint_id = ?');
    $det->execute([$cid]);
    $details = $det->fetch();
    // Status history (demo query 7.9 from the database script)
    $hist = $pdo->prepare(
        'SELECT h.changed_at, os.status_name AS old_status, ns.status_name AS new_status,
                IFNULL(ad.name, \'System / Citizen\') AS changed_by, h.remarks
         FROM status_history h
         LEFT JOIN statuses os ON os.status_id = h.old_status_id
         JOIN statuses ns ON ns.status_id = h.new_status_id
         LEFT JOIN admins ad ON ad.admin_id = h.changed_by
         WHERE h.complaint_id = ? ORDER BY h.history_id'
    );
    $hist->execute([$cid]);
    $history = $hist->fetchAll();

    $att = $pdo->prepare('SELECT file_path FROM attachments WHERE complaint_id = ?');
    $att->execute([$cid]);
    $attachments = $att->fetchAll();

    $fb = $pdo->prepare('SELECT rating, comments, given_at FROM feedback WHERE complaint_id = ?');
    $fb->execute([$cid]);
    $feedback = $fb->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Track Complaint — Complaint Management System</title>
<link rel="stylesheet" href="../style.css?v=<?= @filemtime(__DIR__ . '/../style.css') ?>">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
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
<?php if (!$complaint): ?>
  <div class="card"><h1>Complaint not found</h1>
  <p>It may not exist, or it may belong to another citizen. <a href="dashboard.php">Back to My Complaints</a></p></div>
<?php else: ?>
  <div class="card">
    <h1><?= h($complaint['title']) ?></h1>
    <p><?= status_badge($complaint['status_name']) ?>
      <?php if ($complaint['is_overdue']): ?><span class="badge badge-overdue">Overdue</span><?php endif; ?>
      &nbsp; <span class="track-code"><?= h($complaint['tracking_code']) ?></span>
      <button type="button" class="copy-code" data-copy="<?= h($complaint['tracking_code']) ?>" title="Copy tracking code">Copy</button></p>
    <table>
      <tr><th style="width:180px">Category</th><td><?= h($complaint['category_name']) ?></td></tr>
      <tr><th>Area</th><td><?= h($complaint['area_name']) ?></td></tr>
      <tr><th>Priority</th><td><?= h($complaint['priority']) ?></td></tr>
      <?php $loc = parse_location_coords($details['location_detail'] ?? ''); ?>
      <tr><th>Description</th><td><?= h($details['description'] ?? '') ?><?php if ($loc['text'] !== ''): ?><br><span class="muted"><?= h($loc['text']) ?></span><?php endif; ?></td></tr>
      <tr><th>Filed by</th><td><?= h($complaint['citizen_name']) ?> (<?= h($complaint['citizen_email']) ?>)</td></tr>
      <tr><th>Assigned admin</th><td><?= h($complaint['assigned_admin'] ?? 'Not assigned yet') ?></td></tr>
      <tr><th>Filed on</th><td><?= h($complaint['filed_at']) ?></td></tr>
      <tr><th>Due by</th><td><?= h($complaint['due_date']) ?></td></tr>
      <tr><th>Resolved on</th><td><?= h($complaint['resolved_at'] ?? '—') ?></td></tr>
    </table>
    <?php if ($loc['lat'] !== null && $loc['lng'] !== null): ?>
      <hr class="soft">
      <h2>Pinned location</h2>
      <div id="track-map" class="map-box map-box-sm"></div>
      <p class="muted" style="margin-top:10px;">
        Coordinates: <?= h(sprintf('%.5f, %.5f', $loc['lat'], $loc['lng'])) ?> ·
        <a href="https://www.google.com/maps?q=<?= urlencode($loc['lat'] . ',' . $loc['lng']) ?>" target="_blank" rel="noopener">Open in Google Maps &rsaquo;</a>
      </p>
    <?php endif; ?>
    <?php if ($attachments): ?>
      <hr class="soft">
      <h2>Photos</h2>
      <div class="photo-grid">
        <?php foreach ($attachments as $a): ?>
          <a class="photo-thumb" href="../photo.php?f=<?= urlencode(basename($a['file_path'])) ?>" target="_blank" rel="noopener">
            <img src="../photo.php?f=<?= urlencode(basename($a['file_path'])) ?>" alt="Complaint attachment">
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Status timeline</h2>
    <?php if (!$history): ?><p class="muted">No history yet.</p>
    <?php else: ?>
    <ol class="timeline">
      <?php foreach ($history as $row): ?>
      <li class="tl-<?= str_replace(' ', '', $row['new_status']) ?>">
        <div class="tl-change"><?= $row['old_status'] ? h($row['old_status']) . ' &rarr; ' : '' ?><?= h($row['new_status']) ?></div>
        <?php if (!empty($row['remarks'])): ?><div class="tl-remarks"><?= h($row['remarks']) ?></div><?php endif; ?>
        <div class="tl-meta"><?= h($row['changed_by']) ?> &middot; <?= h($row['changed_at']) ?></div>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Feedback</h2>
    <?php if ($feedback): ?>
      <p>Rating: <b><?= (int)$feedback['rating'] ?> / 5</b> · <?= h($feedback['given_at']) ?><br>
      <?= h($feedback['comments'] ?? '') ?></p>
    <?php elseif ($complaint['status_name'] === 'Resolved'): ?>
      <p>This complaint is resolved — how was it handled?</p>
      <p><a class="btn" href="feedback.php?complaint_id=<?= (int)$complaint['complaint_id'] ?>">Give feedback</a></p>
    <?php else: ?>
      <p class="muted">You can give feedback once the complaint is Resolved.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>
  <footer class="site-footer"><b>Complaint Management System</b> · DBMS Mini Project · Team InnerJoin</footer>
</div>
<script src="../app.js" defer></script>
<?php if (!empty($loc) && $loc['lat'] !== null && $loc['lng'] !== null): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (typeof L === 'undefined') return;
  var lat = <?= json_encode($loc['lat']) ?>, lng = <?= json_encode($loc['lng']) ?>;
  var map = L.map('track-map').setView([lat, lng], 16);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  L.marker([lat, lng]).addTo(map).bindPopup(<?= json_encode($complaint['title']) ?>).openPopup();
});
</script>
<?php endif; ?>
</body>
</html>

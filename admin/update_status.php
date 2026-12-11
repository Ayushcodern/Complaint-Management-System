<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_admin();

$id = (int)($_GET['id'] ?? $_POST['complaint_id'] ?? 0);
$stmt = $pdo->prepare(complaint_details_sql() . ' WHERE complaint_id = ?');
$stmt->execute([$id]);
$c = $stmt->fetch();

$is_super = (admin_role() === 'super_admin');
$error = '';
$success = '';
$allowed = [];
$needs_assign = false;
$cat_admins = [];

// A category admin may only touch complaints of their own category.
if ($c && !$is_super && (int)$c['category_id'] !== admin_category_id()) {
    die('This complaint belongs to another category.');
}

$compute_allowed = function ($row) {
    $transitions = [
        'Pending'     => ['In Progress', 'Rejected'],
        'In Progress' => ['Resolved', 'Rejected'],
        'Resolved'    => [],
        'Rejected'    => [],
    ];
    $list = $transitions[$row['status_name']] ?? [];
    $needs = ($row['status_name'] === 'Pending' && empty($row['assigned_admin']));
    if ($needs) {
        $list = array_values(array_diff($list, ['In Progress']));
    }
    return [$list, $needs];
};

if ($c) {
    [$allowed, $needs_assign] = $compute_allowed($c);
    if ($is_super && in_array($c['status_name'], ['Pending', 'In Progress'], true)) {
        $ca = $pdo->prepare("SELECT admin_id, name FROM admins WHERE role = 'category_admin' AND category_id = ? ORDER BY name");
        $ca->execute([(int)$c['category_id']]);
        $cat_admins = $ca->fetchAll();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $c) {
    csrf_check();
    $action = $_POST['action'] ?? 'status';

    if ($action === 'assign') {
        if (!$is_super) {
            $error = 'Only a super admin can assign complaints.';
        } else {
            try {
                assign_complaint($pdo, $id, (int)($_POST['admin_id'] ?? 0), admin_id());
                $success = 'Complaint assigned. You can now move it to In Progress.';
                $stmt = $pdo->prepare(complaint_details_sql() . ' WHERE complaint_id = ?');
                $stmt->execute([$id]);
                $c = $stmt->fetch();
                [$allowed, $needs_assign] = $compute_allowed($c);
            } catch (Exception $e) {
                $error = ($e instanceof PDOException) ? public_error('Could not assign.', $e) : 'Could not assign: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'claim') {
        try {
            claim_complaint($pdo, $id, admin_id());
            $success = 'You have taken this complaint. You can now update its status.';
            $stmt = $pdo->prepare(complaint_details_sql() . ' WHERE complaint_id = ?');
            $stmt->execute([$id]);
            $c = $stmt->fetch();
            [$allowed, $needs_assign] = $compute_allowed($c);
        } catch (Exception $e) {
            $error = ($e instanceof PDOException) ? public_error('Could not take the complaint.', $e) : 'Could not take it: ' . $e->getMessage();
        }
    } elseif ($action === 'delete') {
        $typed  = trim($_POST['confirm_code'] ?? '');
        $reason = trim($_POST['delete_reason'] ?? '');
        if (!$is_super) {
            $error = 'Only a super admin can delete complaints.';
        } elseif (!hash_equals((string)$c['tracking_code'], $typed)) {
            $error = 'The tracking code you typed does not match. Nothing was deleted.';
        } elseif ($reason === '') {
            $error = 'Please give a reason for deleting this complaint.';
        } else {
            try {
                $code = delete_complaint($pdo, $id, admin_id(), $reason);
                header('Location: complaints.php?deleted=' . urlencode($code));
                exit;
            } catch (PDOException $e) {
                $error = public_error('Could not delete the complaint.', $e);
            } catch (Exception $e) {
                $error = 'Could not delete: ' . $e->getMessage();
            }
        }
    } else {
        $new_status = $_POST['new_status'] ?? '';
        $remarks = trim($_POST['remarks'] ?? '');

        if (!in_array($new_status, $allowed, true)) {
            $error = 'That status change is not allowed from ' . $c['status_name'] . '.';
        } elseif ($new_status === 'Rejected' && $remarks === '') {
            $error = 'A reason (remarks) is required to reject a complaint.';
        } else {
            try {
                update_complaint_status($pdo, $id, $new_status, admin_id(), $remarks ?: null);
                $success = 'Status updated to ' . $new_status . '.';
                $stmt = $pdo->prepare(complaint_details_sql() . ' WHERE complaint_id = ?');
                $stmt->execute([$id]);
                $c = $stmt->fetch();
                [$allowed, $needs_assign] = $compute_allowed($c);
            } catch (Exception $e) {
                $error = ($e instanceof PDOException) ? public_error('Could not update.', $e) : 'Could not update: ' . $e->getMessage();
            }
        }
    }
}

if ($c) {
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
    $hist->execute([$id]);
    $history = $hist->fetchAll();

    $att = $pdo->prepare('SELECT file_path FROM attachments WHERE complaint_id = ?');
    $att->execute([$id]);
    $attachments = $att->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Update Status — Complaint Management System</title>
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
<?php if (!$c): ?>
  <div class="card"><h1>Complaint not found</h1><p><a href="complaints.php">Back to Complaints</a></p></div>
<?php else: ?>
  <div class="card">
    <h1><?= h($c['title']) ?></h1>
    <p><b><?= h($c['tracking_code']) ?></b> · <?= status_badge($c['status_name']) ?>
      <?php if ($c['is_overdue']): ?><span class="badge badge-overdue">Overdue</span><?php endif; ?></p>
    <table>
      <tr><th style="width:180px">Filed by</th><td><?= h($c['citizen_name']) ?> (<?= h($c['citizen_email']) ?>)</td></tr>
      <tr><th>Category / Area</th><td><?= h($c['category_name']) ?> / <?= h($c['area_name']) ?></td></tr>
      <tr><th>Priority</th><td><?= h($c['priority']) ?></td></tr>
      <tr><th>Description</th><td><?= h($c['description'] ?? '') ?></td></tr>
      <tr><th>Assigned admin</th><td><?= h($c['assigned_admin'] ?? 'Not assigned yet') ?></td></tr>
      <tr><th>Filed on</th><td><?= h($c['filed_at']) ?> · due <?= h($c['due_date']) ?></td></tr>
      <?php $loc = parse_location_coords($c['location_detail'] ?? ''); ?>
      <?php if ($loc['text'] !== ''): ?><tr><th>Location</th><td><?= h($loc['text']) ?></td></tr><?php endif; ?>
      <tr><th>Resolved on</th><td><?= h($c['resolved_at'] ?? '—') ?></td></tr>
    </table>
    <?php if ($loc['lat'] !== null && $loc['lng'] !== null): ?>
      <hr class="soft">
      <h2>Pinned location</h2>
      <div id="admin-track-map" class="map-box map-box-sm"></div>
      <p class="muted" style="margin-top:10px;">
        Coordinates: <?= h(sprintf('%.5f, %.5f', $loc['lat'], $loc['lng'])) ?> ·
        <a href="https://www.google.com/maps?q=<?= urlencode($loc['lat'] . ',' . $loc['lng']) ?>" target="_blank" rel="noopener">Open in Google Maps &rsaquo;</a>
      </p>
    <?php endif; ?>
    <?php if (!empty($attachments)): ?>
      <hr class="soft">
      <h2>Photos</h2>
      <div class="photo-grid">
        <?php foreach ($attachments as $a): ?>
          <?php $rel = ltrim((string)$a['file_path'], '/'); ?>
          <?php if (is_file(__DIR__ . '/../' . $rel)): ?>
            <a class="photo-thumb" href="../photo.php?f=<?= urlencode(basename($rel)) ?>" target="_blank" rel="noopener">
              <img src="../photo.php?f=<?= urlencode(basename($rel)) ?>" alt="Complaint attachment">
            </a>
          <?php else: ?>
            <div class="muted" style="padding:14px;border-radius:16px;background:var(--gallery);border:1px solid var(--hairline);">
              File missing on disk:<br><code><?= h(basename($rel)) ?></code>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($is_super && $cat_admins && in_array($c['status_name'], ['Pending', 'In Progress'], true)): ?>
  <div class="card">
    <h2>Assign to category admin</h2>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="assign">
      <input type="hidden" name="complaint_id" value="<?= (int)$c['complaint_id'] ?>">
      <label for="assign_admin_id">Category admin (<?= h($c['category_name']) ?>)</label>
      <select id="assign_admin_id" name="admin_id" required>
        <?php foreach ($cat_admins as $ca_row): ?>
        <option value="<?= (int)$ca_row['admin_id'] ?>" <?= ($c['assigned_admin'] === $ca_row['name']) ? 'selected' : '' ?>><?= h($ca_row['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <p><button type="submit" class="btn-secondary"><?= empty($c['assigned_admin']) ? 'Assign admin' : 'Reassign admin' ?></button></p>
    </form>
  </div>
  <?php endif; ?>

  <?php if (!$is_super && empty($c['assigned_admin']) && in_array($c['status_name'], ['Pending', 'In Progress'], true)): ?>
  <div class="card">
    <h2>Take this complaint</h2>
    <p class="muted">This complaint is in your category and not assigned to anyone yet. Take it to start working on it.</p>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="claim">
      <input type="hidden" name="complaint_id" value="<?= (int)$c['complaint_id'] ?>">
      <p><button type="submit">Take this complaint</button></p>
    </form>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2>Update status</h2>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="success"><?= h($success) ?></div><?php endif; ?>
    <?php if (!$is_super && empty($c['assigned_admin']) && in_array($c['status_name'], ['Pending', 'In Progress'], true)): ?>
      <p class="muted">Take this complaint above to update its status.</p>
    <?php elseif (!$allowed): ?>
      <p class="muted">This complaint is <?= h($c['status_name']) ?> — closed complaints cannot change status.</p>
    <?php else: ?>
      <?php if ($needs_assign): ?>
        <p class="muted">Assign this complaint to a category admin above first to unlock <b>In Progress</b>.</p>
      <?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="complaint_id" value="<?= (int)$c['complaint_id'] ?>">
        <label for="new_status">New status</label>
        <select id="new_status" name="new_status" required>
          <?php foreach ($allowed as $s): ?>
          <option><?= h($s) ?></option>
          <?php endforeach; ?>
        </select>
        <label for="remarks">Remarks<?= ' (required when rejecting)' ?></label>
        <textarea id="remarks" name="remarks" placeholder="e.g. Field team sent, repair in progress"></textarea>
        <p><button type="submit">Update status</button></p>
      </form>
      <p class="muted">Rules: Pending → In Progress or Rejected; In Progress → Resolved or Rejected. Rejecting needs a reason. Every change is written to the status history with your name.</p>
    <?php endif; ?>
  </div>

  <?php if ($is_super): ?>
  <div class="card">
    <h2>Delete complaint</h2>
    <p class="muted">Permanently removes this complaint, its history, feedback and photos. The deletion is recorded in the audit log. This cannot be undone.</p>
    <form method="post" onsubmit="return confirm('Permanently delete this complaint?');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="complaint_id" value="<?= (int)$c['complaint_id'] ?>">
      <label for="delete_reason">Reason for deleting *</label>
      <textarea id="delete_reason" name="delete_reason" required maxlength="500" placeholder="e.g. Duplicate complaint / spam / filed by mistake"></textarea>
      <label for="confirm_code">Type the tracking code <b><?= h($c['tracking_code']) ?></b> to confirm</label>
      <input type="text" id="confirm_code" name="confirm_code" required autocomplete="off">
      <p><button type="submit" class="btn-secondary">Delete complaint</button></p>
    </form>
  </div>
  <?php endif; ?>
  <div class="card">
    <h2>Status timeline</h2>
    <?php if (!$history): ?><p class="muted">No history yet.</p>
    <?php else: ?>
    <table>
      <tr><th>When</th><th>Change</th><th>By</th><th>Remarks</th></tr>
      <?php foreach ($history as $row): ?>
      <tr>
        <td><?= h($row['changed_at']) ?></td>
        <td><?= $row['old_status'] ? h($row['old_status']) . ' → ' : '' ?><?= h($row['new_status']) ?></td>
        <td><?= h($row['changed_by']) ?></td>
        <td><?= h($row['remarks'] ?? '') ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
  </div>
<?php endif; ?>
</div>
<?php if (!empty($loc) && $loc['lat'] !== null && $loc['lng'] !== null): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  if (typeof L === 'undefined') return;
  var lat = <?= json_encode($loc['lat']) ?>, lng = <?= json_encode($loc['lng']) ?>;
  var map = L.map('admin-track-map').setView([lat, lng], 16);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  L.marker([lat, lng]).addTo(map).bindPopup(<?= json_encode($c['tracking_code'] . ' — ' . $c['title']) ?>).openPopup();
});
</script>
<?php endif; ?>
</body>
</html>

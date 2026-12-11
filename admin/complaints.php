<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_admin();

$is_super = (admin_role() === 'super_admin');
$cat_filter = $is_super ? null : admin_category_id();

$error = '';
$deleted_code = preg_match('/^CMP-\d{4}-\d+$/', $_GET['deleted'] ?? '') ? $_GET['deleted'] : '';
$success = '';

// --- Assign a complaint (super admin only) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign') {
    csrf_check();
    if (!$is_super) {
        $error = 'Only a super admin can assign complaints.';
    } else {
        try {
            assign_complaint($pdo, (int)$_POST['complaint_id'], (int)$_POST['admin_id'], admin_id());
            $success = 'Complaint assigned.';
        } catch (Exception $e) {
            $error = ($e instanceof PDOException) ? public_error('Could not assign.', $e) : 'Could not assign: ' . $e->getMessage();
        }
    }
}

// --- Filters ---
$status_filter = $_GET['status'] ?? '';
$valid_statuses = ['Pending', 'In Progress', 'Resolved', 'Rejected'];
if (!in_array($status_filter, $valid_statuses, true)) { $status_filter = ''; }
$category_filter = $is_super ? (int)($_GET['category'] ?? 0) : $cat_filter;

$sql = complaint_details_sql() . ' WHERE 1 = 1';
$params = [];
if ($status_filter !== '') { $sql .= ' AND status_name = ?'; $params[] = $status_filter; }
if ($category_filter) { $sql .= ' AND c.category_id = ?'; $params[] = $category_filter; }
$sql .= ' ORDER BY filed_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

$categories = $pdo->query('SELECT category_id, category_name FROM categories ORDER BY category_name')->fetchAll();

// All category admins, grouped by category (for the assign dropdowns)
$admin_rows = $pdo->query(
    "SELECT admin_id, name, category_id FROM admins WHERE role = 'category_admin' ORDER BY name"
)->fetchAll();
$admins_by_cat = [];
foreach ($admin_rows as $a) { $admins_by_cat[(int)$a['category_id']][] = $a; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Complaints — Complaint Management System</title>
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
    <h1>Complaints</h1>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="success"><?= h($success) ?></div><?php endif; ?>
<?php if ($deleted_code): ?><div class="success">Complaint <?= h($deleted_code) ?> was deleted.</div><?php endif; ?>
    <form method="get">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="">All</option>
        <?php foreach ($valid_statuses as $s): ?>
        <option <?= $status_filter === $s ? 'selected' : '' ?>><?= h($s) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($is_super): ?>
      <label for="category">Category</label>
      <select id="category" name="category">
        <option value="0">All</option>
        <?php foreach ($categories as $cat): ?>
        <option value="<?= (int)$cat['category_id'] ?>" <?= $category_filter === (int)$cat['category_id'] ? 'selected' : '' ?>><?= h($cat['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <?php endif; ?>
      <p><button type="submit">Filter</button></p>
    </form>

    <?php if (!$complaints): ?>
      <p class="muted">No complaints match these filters.</p>
    <?php else: ?>
    <table>
      <tr><th>Tracking Code</th><th>Title</th><th>Category / Area</th><th>Citizen</th><th>Status</th><th>Priority</th><th>Filed / Due</th><th>Assigned To</th><th></th></tr>
      <?php foreach ($complaints as $c): ?>
      <?php $loc = parse_location_coords($c['location_detail'] ?? ''); ?>
      <tr>
        <td><?= h($c['tracking_code']) ?></td>
        <td><?= h($c['title']) ?><?php if (!empty($c['photo_count'])): ?><br><a class="muted" href="update_status.php?id=<?= (int)$c['complaint_id'] ?>">&#128247; <?= (int)$c['photo_count'] ?> photo(s)</a><?php endif; ?></td>
        <td>
          <?= h($c['category_name']) ?><br>
          <span class="muted"><?= h($c['area_name']) ?><?= $loc['text'] !== '' ? ' · ' . h($loc['text']) : '' ?></span>
          <?php if ($loc['lat'] !== null): ?><br><a class="muted" href="update_status.php?id=<?= (int)$c['complaint_id'] ?>">Pinned on map &rsaquo;</a><?php endif; ?>
        </td>
        <td><?= h($c['citizen_name']) ?><br><span class="muted"><?= h($c['citizen_email']) ?></span></td>
        <td><?= status_badge($c['status_name']) ?>
          <?php if ($c['is_overdue']): ?><br><span class="badge badge-overdue">Overdue</span><?php endif; ?></td>
        <td><?= h($c['priority']) ?></td>
        <td><?= h(date('d M Y', strtotime($c['filed_at']))) ?><br><span class="muted">due <?= h($c['due_date']) ?></span></td>
        <td>
          <?= h($c['assigned_admin'] ?? '—') ?>
          <?php if ($is_super && in_array($c['status_name'], ['Pending', 'In Progress'], true)
                    && !empty($admins_by_cat[(int)$c['category_id']])): ?>
          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign">
            <input type="hidden" name="complaint_id" value="<?= (int)$c['complaint_id'] ?>">
            <select name="admin_id" required>
              <?php foreach ($admins_by_cat[(int)$c['category_id']] as $a): ?>
              <option value="<?= (int)$a['admin_id'] ?>"><?= h($a['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit">Assign</button>
          </form>
          <?php endif; ?>
        </td>
        <td><a href="update_status.php?id=<?= (int)$c['complaint_id'] ?>">Update</a></td>
      </tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
    <p class="muted">Assigning is super-admin only, and only to an admin of the same category — both rules are enforced.</p>
  </div>
</div>
</body>
</html>

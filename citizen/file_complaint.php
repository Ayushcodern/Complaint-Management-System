<?php
require __DIR__ . '/../db.php';
require __DIR__ . '/../auth.php';
require_citizen();

$categories = $pdo->query('SELECT category_id, category_name, sla_days FROM categories ORDER BY category_name')->fetchAll();
$areas = $pdo->query('SELECT area_id, area_name FROM areas ORDER BY area_name')->fetchAll();
// Category can be preselected from the home page cards: ?category=1 (Water),
// 2 (Electricity), 3 (Roads), 4 (Sanitation).
$preselect_cat = (int)($_GET['category'] ?? $_POST['category_id'] ?? 0);

$error = '';
$success_code = '';
$upload_note = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $category_id = (int)($_POST['category_id'] ?? 0);
    $area_id     = (int)($_POST['area_id'] ?? 0);
    $title       = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location    = trim($_POST['location_detail'] ?? '');
    $lat         = trim($_POST['lat'] ?? '');
    $lng         = trim($_POST['lng'] ?? '');
    if ($lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
        $coord_tag = sprintf('@%.5f,%.5f', (float)$lat, (float)$lng);
        $max_text  = 200 - strlen($coord_tag) - 1;
        $location_text = $location !== '' ? mb_substr($location, 0, max(0, $max_text)) . ' ' : '';
        $location = $location_text . $coord_tag;
    }
    $priority    = $_POST['priority'] ?? 'Medium';
    if (!in_array($priority, ['Low', 'Medium', 'High'], true)) {
        $priority = 'Medium';
    }

    if ($title === '' || $description === '' || $category_id <= 0 || $area_id <= 0) {
        $error = 'Title, description, category and area are all required.';
    } else {
        try {
            // Builds a unique tracking code safely (no duplicates even if two
            // citizens file at the same second) and returns it.
            $success_code = file_complaint($pdo, citizen_id(), $category_id, $area_id, $title, $description, $location ?: null, $priority);

            // Optional photo: saved only if it is a real image under 2 MB.
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $tmp = $_FILES['photo']['tmp_name'];
                if ($_FILES['photo']['size'] <= 2 * 1024 * 1024 && getimagesize($tmp) !== false) {
                    $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                        $file_name = 'uploads/' . uniqid('cmp_', true) . '.' . $ext;
                        if (move_uploaded_file($tmp, __DIR__ . '/../' . $file_name)) {
                            $cid = $pdo->prepare('SELECT complaint_id FROM complaints WHERE tracking_code = ?');
                            $cid->execute([$success_code]);
                            $complaint_id = (int)$cid->fetchColumn();
                            $pdo->prepare('INSERT INTO attachments (complaint_id, file_path) VALUES (?, ?)')
                                ->execute([$complaint_id, $file_name]);
                        } else {
                            $upload_note = 'Complaint filed, but the photo could not be saved.';
                        }
                    } else {
                        $upload_note = 'Complaint filed, but the photo was not a JPG/PNG/WebP image.';
                    }
                } else {
                    $upload_note = 'Complaint filed, but the photo was not a valid image under 2 MB.';
                }
            }
        } catch (Exception $e) {
            $error = ($e instanceof PDOException) ? public_error('Could not file the complaint.', $e) : 'Could not file the complaint: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>File a Complaint — Complaint Management System</title>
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
  <div class="card">
    <h1>File a complaint</h1>
    <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($success_code): ?>
      <div class="success">
        Complaint filed! Your tracking code is <span class="track-code"><?= h($success_code) ?></span>
        <button type="button" class="copy-code" data-copy="<?= h($success_code) ?>" title="Copy tracking code">Copy</button>
        — save it to track your complaint.
        <?php if ($upload_note): ?><br><?= h($upload_note) ?><?php endif; ?>
      </div>
      <p><a class="btn" href="track.php?code=<?= urlencode($success_code) ?>">Track this complaint</a>
      <a class="btn btn-secondary" href="dashboard.php">My Complaints</a></p>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <label for="title">Title *</label>
      <input type="text" id="title" name="title" required maxlength="200" value="<?= h($_POST['title'] ?? '') ?>" placeholder="e.g. Water leakage near main gate">

      <label for="category_id">Category *</label>
      <select id="category_id" name="category_id" required>
        <option value="">— Select —</option>
        <?php foreach ($categories as $cat): ?>
        <option value="<?= (int)$cat['category_id'] ?>" <?= ($preselect_cat === (int)$cat['category_id']) ? 'selected' : '' ?>>
          <?= h($cat['category_name']) ?> (resolved within <?= (int)$cat['sla_days'] ?> days)
        </option>
        <?php endforeach; ?>
      </select>

      <label for="area_id">Area / Ward *</label>
      <select id="area_id" name="area_id" required>
        <option value="">— Select —</option>
        <?php foreach ($areas as $a): ?>
        <option value="<?= (int)$a['area_id'] ?>" <?= (($_POST['area_id'] ?? '') == $a['area_id']) ? 'selected' : '' ?>><?= h($a['area_name']) ?></option>
        <?php endforeach; ?>
      </select>

      <label for="description">Description *</label>
      <textarea id="description" name="description" required><?= h($_POST['description'] ?? '') ?></textarea>

      <label for="location_detail">Location detail (street, landmark)</label>
      <input type="text" id="location_detail" name="location_detail" maxlength="175" value="<?= h($_POST['location_detail'] ?? '') ?>" placeholder="e.g. Near Vijay Nagar Square">

      <label>Pin exact location on map (optional)</label>
      <div class="map-toolbar">
        <button type="button" id="locate-me" class="btn btn-light btn-sm">Use my current location</button>
        <button type="button" id="clear-pin" class="btn btn-light btn-sm">Clear pin</button>
        <span id="pin-status" class="muted">Click anywhere on the map to drop a pin.</span>
      </div>
      <div id="picker-map" class="map-box"></div>
      <input type="hidden" id="lat" name="lat" value="<?= h($_POST['lat'] ?? '') ?>">
      <input type="hidden" id="lng" name="lng" value="<?= h($_POST['lng'] ?? '') ?>">

      <label for="priority">Priority</label>
      <select id="priority" name="priority">
        <?php foreach (['Low', 'Medium', 'High'] as $p): ?>
        <option <?= (($_POST['priority'] ?? 'Medium') === $p) ? 'selected' : '' ?>><?= $p ?></option>
        <?php endforeach; ?>
      </select>

      <label for="photo">Photo (optional, JPG/PNG/WebP, max 2 MB)</label>
      <input type="file" id="photo" name="photo" accept="image/*">

      <p><button type="submit">Submit complaint</button></p>
    </form>
    <?php endif; ?>
  </div>
</div>
<script src="../app.js" defer></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var mapEl = document.getElementById('picker-map');
  if (!mapEl || typeof L === 'undefined') return;
  var latInput = document.getElementById('lat');
  var lngInput = document.getElementById('lng');
  var statusEl = document.getElementById('pin-status');

  var startLat = parseFloat(latInput.value) || 22.7196;
  var startLng = parseFloat(lngInput.value) || 75.8577;
  var map = L.map('picker-map').setView([startLat, startLng], latInput.value ? 15 : 12);

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  var marker = null;
  function setPin(lat, lng) {
    latInput.value = lat.toFixed(5);
    lngInput.value = lng.toFixed(5);
    if (marker) {
      marker.setLatLng([lat, lng]);
    } else {
      marker = L.marker([lat, lng], { draggable: true }).addTo(map);
      marker.on('dragend', function (ev) {
        var pos = ev.target.getLatLng();
        setPin(pos.lat, pos.lng);
      });
    }
    statusEl.textContent = 'Pinned: ' + lat.toFixed(5) + ', ' + lng.toFixed(5);
  }

  if (latInput.value && lngInput.value) {
    setPin(parseFloat(latInput.value), parseFloat(lngInput.value));
  }

  map.on('click', function (e) {
    setPin(e.latlng.lat, e.latlng.lng);
  });

  document.getElementById('locate-me').addEventListener('click', function () {
    if (!navigator.geolocation) {
      statusEl.textContent = 'Geolocation is not supported by your browser.';
      return;
    }
    statusEl.textContent = 'Finding your location...';
    navigator.geolocation.getCurrentPosition(function (pos) {
      var lat = pos.coords.latitude;
      var lng = pos.coords.longitude;
      map.setView([lat, lng], 16);
      setPin(lat, lng);
    }, function () {
      statusEl.textContent = 'Could not access location. Click on the map instead.';
    });
  });

  document.getElementById('clear-pin').addEventListener('click', function () {
    latInput.value = '';
    lngInput.value = '';
    if (marker) { map.removeLayer(marker); marker = null; }
    statusEl.textContent = 'Click anywhere on the map to drop a pin.';
  });
});
</script>
</body>
</html>

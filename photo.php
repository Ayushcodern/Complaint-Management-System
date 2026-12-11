<?php
// photo.php?f=cmp_xxx.jpg — serves a complaint photo only to people allowed to
// see it: the citizen who filed it, a super admin, or the admin of that
// complaint's category. Files in uploads/ are not reachable directly.
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';

function photo_deny($code = 404) {
    http_response_code($code);
    exit('Not found');
}

$name = basename((string)($_GET['f'] ?? ''));
if ($name === '' || !preg_match('/^[A-Za-z0-9._-]+\.(jpe?g|png|webp)$/i', $name)) {
    photo_deny();
}

$stmt = $pdo->prepare(
    'SELECT c.user_id, c.category_id FROM attachments a
     JOIN complaints c ON c.complaint_id = a.complaint_id
     WHERE a.file_path = ? OR a.file_path = ?'
);
$stmt->execute(['uploads/' . $name, $name]);
$row = $stmt->fetch();
if (!$row) { photo_deny(); }

$allowed = false;
if (admin_id()) {
    $allowed = (admin_role() === 'super_admin') || ((int)admin_category_id() === (int)$row['category_id']);
} elseif (citizen_id()) {
    $allowed = ((int)citizen_id() === (int)$row['user_id']);
}
if (!$allowed) { photo_deny(403); }

$path = __DIR__ . '/uploads/' . $name;
if (!is_file($path)) { photo_deny(); }

$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($path);

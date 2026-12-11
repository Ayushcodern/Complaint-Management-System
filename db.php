<?php
// db.php — database connection (PDO).
// Connection settings come from config.php. Included by every page.
// It also defines h() for safe output.
// Settings live in config.php (separate for local XAMPP and the live host).
$CONFIG_FILE = __DIR__ . '/config.php';
if (!is_file($CONFIG_FILE)) {
    http_response_code(500);
    die('Site is not configured: config.php is missing (copy config.sample.php to config.php).');
}
$CONFIG = require $CONFIG_FILE;
define('APP_DEBUG', !empty($CONFIG['debug']));
define('APP_BASE_URL', rtrim((string)($CONFIG['base_url'] ?? ''), '/'));
define('APP_MAIL_FROM', (string)($CONFIG['mail_from'] ?? ''));

// Write the real error to a private log; show users a generic message.
function log_error($context, $e) {
    $msg = date('Y-m-d H:i:s') . ' [' . $context . '] ' . (($e instanceof Throwable) ? $e->getMessage() : (string)$e) . "\n";
    @file_put_contents(__DIR__ . '/error.log', $msg, FILE_APPEND);
}
// Message safe to show a user: details only in debug mode.
function public_error($generic, $e) {
    log_error($generic, $e);
    return APP_DEBUG ? $generic . ' (' . $e->getMessage() . ')' : $generic;
}

try {
    $pdo = new PDO(
        "mysql:host={$CONFIG['db_host']};dbname={$CONFIG['db_name']};charset=utf8mb4",
        $CONFIG['db_user'],
        $CONFIG['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    log_error('db connect', $e);
    http_response_code(500);
    die(APP_DEBUG
        ? 'Database connection failed: ' . $e->getMessage()
        : 'The service is temporarily unavailable. Please try again later.');
}
unset($CONFIG);

// h() — escape text before printing it in HTML (stops stored XSS).
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// badge class for a status name ("In Progress" -> "badge-InProgress")
function status_badge($status_name) {
    $cls = str_replace(' ', '', $status_name);
    return '<span class="badge badge-' . h($cls) . '">' . h($status_name) . '</span>';
}

// ---------------------------------------------------------------------------
// Hosting-safe helpers.
// InfinityFree's free MySQL user cannot CREATE VIEW, CREATE/DROP PROCEDURE or
// CREATE TRIGGER, so the pages do all of that work in plain PHP instead.
// Behaviour is identical to the old complaint_details_view, the three stored
// procedures and the five triggers.
// ---------------------------------------------------------------------------

// The old complaint_details_view, as a plain SELECT. Returns the SELECT ...
// FROM ... fragment; pages append their own WHERE / ORDER BY.
function complaint_details_sql() {
    return 'SELECT c.complaint_id, c.tracking_code, c.title, c.description, c.location_detail, c.priority,
                   u.user_id, u.name AS citizen_name, u.email AS citizen_email,
                   cat.category_id, cat.category_name, a.area_name, s.status_name,
                   ad.name AS assigned_admin, c.filed_at, c.due_date, c.resolved_at,
                   (SELECT COUNT(*) FROM attachments att WHERE att.complaint_id = c.complaint_id) AS photo_count,
                   CASE WHEN s.status_name IN (\'Pending\', \'In Progress\') AND c.due_date < CURDATE()
                        THEN 1 ELSE 0 END AS is_overdue
            FROM complaints c
            JOIN users u ON u.user_id = c.user_id
            JOIN categories cat ON cat.category_id = c.category_id
            JOIN areas a ON a.area_id = c.area_id
            JOIN statuses s ON s.status_id = c.status_id
            LEFT JOIN admins ad ON ad.admin_id = c.assigned_admin_id';
}

// File a complaint. Same logic as the old sp_file_complaint plus the two
// insert triggers: a per-year counter (row-locked, so two filings in the
// same second cannot collide) builds a unique CMP-YYYY-NNNN tracking code,
// due_date is the filing date + the category's SLA days, and the first
// status-history row is written. Returns the code.
function file_complaint($pdo, $user_id, $category_id, $area_id, $title, $description, $location, $priority) {
    $year = (int)date('Y');
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO tracking_counters (`year`, last_seq) VALUES (?, 0) ON DUPLICATE KEY UPDATE last_seq = last_seq')
            ->execute([$year]);
        $seq = $pdo->prepare('SELECT last_seq + 1 FROM tracking_counters WHERE `year` = ? FOR UPDATE');
        $seq->execute([$year]);
        $seq = (int)$seq->fetchColumn();
        $pdo->prepare('UPDATE tracking_counters SET last_seq = ? WHERE `year` = ?')
            ->execute([$seq, $year]);
        $code = sprintf('CMP-%d-%04d', $year, $seq);

        $sla = $pdo->prepare('SELECT sla_days FROM categories WHERE category_id = ?');
        $sla->execute([$category_id]);
        $sla = (int)$sla->fetchColumn();

        $pdo->prepare('INSERT INTO complaints (tracking_code, user_id, category_id, area_id, title, description, location_detail, priority, due_date)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL ? DAY))')
            ->execute([$code, $user_id, $category_id, $area_id, $title, $description, $location ?: null, $priority ?: 'Medium', $sla]);
        $new_id = (int)$pdo->lastInsertId();

        // Auto-assign to the category admin with the fewest open complaints.
        // If the category has no admin, it stays unassigned for the super admin.
        $pick = $pdo->prepare(
            'SELECT a.admin_id FROM admins a
             LEFT JOIN complaints c ON c.assigned_admin_id = a.admin_id AND c.status_id IN (1, 2)
             WHERE a.role = \'category_admin\' AND a.category_id = ?
             GROUP BY a.admin_id
             ORDER BY COUNT(c.complaint_id), a.admin_id
             LIMIT 1'
        );
        $pick->execute([$category_id]);
        $auto_admin = $pick->fetchColumn();
        if ($auto_admin !== false) {
            $pdo->prepare('UPDATE complaints SET assigned_admin_id = ? WHERE complaint_id = ?')
                ->execute([$auto_admin, $new_id]);
        }

        $pdo->prepare('INSERT INTO status_history (complaint_id, old_status_id, new_status_id, changed_by, changed_at, remarks)
                        VALUES (?, NULL, 1, NULL, NOW(), ?)')
            ->execute([$new_id, 'Complaint filed by citizen']);
        $pdo->commit();
        return $code;
    } catch (Exception $e) {
        try { $pdo->rollBack(); } catch (Exception $ignored) {}
        throw $e;
    }
}

// Assign a complaint to a category admin. Same rules as sp_assign_complaint:
// only a super admin may assign, only to an admin of the complaint's own
// category, and never a closed (Resolved/Rejected) complaint.
function assign_complaint($pdo, $complaint_id, $admin_id, $acting_admin_id) {
    $pdo->beginTransaction();
    try {
        $role = $pdo->prepare('SELECT role FROM admins WHERE admin_id = ?');
        $role->execute([$acting_admin_id]);
        $role = $role->fetchColumn();
        if ($role === false || $role !== 'super_admin') {
            throw new Exception('Only a super admin can assign complaints');
        }
        $stmt = $pdo->prepare('SELECT c.category_id, s.status_name FROM complaints c
                                JOIN statuses s ON s.status_id = c.status_id
                                WHERE c.complaint_id = ? FOR UPDATE');
        $stmt->execute([$complaint_id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new Exception('Complaint not found');
        }
        if (in_array($row['status_name'], ['Resolved', 'Rejected'], true)) {
            throw new Exception('A closed complaint cannot be assigned');
        }
        $acat = $pdo->prepare('SELECT category_id FROM admins WHERE admin_id = ?');
        $acat->execute([$admin_id]);
        $acat = $acat->fetchColumn();
        if ($acat === false || (int)$acat !== (int)$row['category_id']) {
            throw new Exception('Admin does not handle the category of this complaint');
        }
        $pdo->prepare('UPDATE complaints SET assigned_admin_id = ? WHERE complaint_id = ?')
            ->execute([$admin_id, $complaint_id]);
        $pdo->commit();
    } catch (Exception $e) {
        try { $pdo->rollBack(); } catch (Exception $ignored) {}
        throw $e;
    }
}

// Change a complaint's status. Same rules as sp_update_status, plus the two
// update triggers: resolved_at is stamped when a complaint becomes Resolved
// (cleared otherwise), and the change is written to the status history with
// the admin's name and remarks.
function update_complaint_status($pdo, $complaint_id, $new_status, $admin_id, $remarks) {
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT s.status_name, c.status_id, c.assigned_admin_id FROM complaints c
                                JOIN statuses s ON s.status_id = c.status_id
                                WHERE c.complaint_id = ? FOR UPDATE');
        $stmt->execute([$complaint_id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new Exception('Complaint not found');
        }
        $old = $row['status_name'];
        $old_status_id = (int)$row['status_id'];
        $assigned = $row['assigned_admin_id'];

        $role = $pdo->prepare('SELECT role FROM admins WHERE admin_id = ?');
        $role->execute([$admin_id]);
        $role = $role->fetchColumn();
        if ($role === false) {
            throw new Exception('Unknown admin');
        }
        if ($role === 'category_admin' && (int)($assigned ?? 0) !== (int)$admin_id) {
            throw new Exception('Complaint is not assigned to this admin');
        }

        $new_id = $pdo->prepare('SELECT status_id FROM statuses WHERE status_name = ?');
        $new_id->execute([$new_status]);
        $new_id = $new_id->fetchColumn();
        if ($new_id === false) {
            throw new Exception('Invalid status name');
        }

        $allowed = ($old === 'Pending' && in_array($new_status, ['In Progress', 'Rejected'], true))
                || ($old === 'In Progress' && in_array($new_status, ['Resolved', 'Rejected'], true));
        if (!$allowed) {
            throw new Exception('This status change is not allowed');
        }
        if ($new_status === 'In Progress' && $assigned === null) {
            throw new Exception('Assign the complaint before starting work');
        }
        if ($new_status === 'Rejected' && trim($remarks ?? '') === '') {
            throw new Exception('A reason (remarks) is required to reject a complaint');
        }

        if ($new_status === 'Resolved') {
            $pdo->prepare('UPDATE complaints SET status_id = ?, resolved_at = NOW() WHERE complaint_id = ?')
                ->execute([$new_id, $complaint_id]);
        } else {
            $pdo->prepare('UPDATE complaints SET status_id = ?, resolved_at = NULL WHERE complaint_id = ?')
                ->execute([$new_id, $complaint_id]);
        }
        $pdo->prepare('INSERT INTO status_history (complaint_id, old_status_id, new_status_id, changed_by, remarks)
                        VALUES (?, ?, ?, ?, ?)')
            ->execute([$complaint_id, $old_status_id, $new_id, $admin_id, $remarks ?: null]);
        $pdo->commit();
    } catch (Exception $e) {
        try { $pdo->rollBack(); } catch (Exception $ignored) {}
        throw $e;
    }
}

// Extract optional "@lat,lng" coordinates appended to location_detail.
function parse_location_coords($location) {
    $raw = trim((string)$location);
    if (preg_match('/^(.*?)@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)\s*$/', $raw, $m)) {
        return [
            'text' => trim($m[1]),
            'lat'  => (float)$m[2],
            'lng'  => (float)$m[3],
        ];
    }
    return ['text' => $raw, 'lat' => null, 'lng' => null];
}

// ---------------------------------------------------------------------------
// Citizen statistics and "legitimate complainer" score.
// ---------------------------------------------------------------------------

// Counts for one citizen: total filed, resolved, rejected, still open.
function user_stats($pdo, $user_id) {
    $st = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(s.status_name = \'Resolved\'), 0) AS resolved,
                COALESCE(SUM(s.status_name = \'Rejected\'), 0) AS rejected,
                COALESCE(SUM(s.status_name IN (\'Pending\', \'In Progress\')), 0) AS open_count
         FROM complaints c JOIN statuses s ON s.status_id = c.status_id
         WHERE c.user_id = ?'
    );
    $st->execute([$user_id]);
    $r = $st->fetch();
    return [
        'total'    => (int)$r['total'],
        'resolved' => (int)$r['resolved'],
        'rejected' => (int)$r['rejected'],
        'open'     => (int)$r['open_count'],
    ];
}

// Legitimacy score = Resolved / (Resolved + Rejected) x 100, shown only once
// the citizen has at least 3 closed complaints (otherwise one rejection would
// unfairly give a 0% score).
function legitimacy($resolved, $rejected) {
    $closed = (int)$resolved + (int)$rejected;
    if ($closed < 3) {
        return ['score' => null, 'label' => 'New (not enough data)', 'class' => 'muted', 'closed' => $closed];
    }
    $score = (int)round(($resolved / $closed) * 100);
    if ($score >= 80)      { $label = 'Trusted'; }
    elseif ($score >= 50)  { $label = 'Average'; }
    else                   { $label = 'Frequently rejected'; }
    return ['score' => $score, 'label' => $label, 'closed' => $closed];
}

// ---------------------------------------------------------------------------
// Delete a complaint (super admin only). Writes an audit_log row first, inside
// the same transaction, then removes the complaint and everything attached to
// it. Photo files are removed from disk after the database commit.
// ---------------------------------------------------------------------------
function delete_complaint($pdo, $complaint_id, $acting_admin_id, $reason) {
    $reason = trim((string)$reason);
    if ($reason === '') {
        throw new Exception('A reason is required to delete a complaint');
    }
    $files = [];
    $pdo->beginTransaction();
    try {
        $role = $pdo->prepare('SELECT role FROM admins WHERE admin_id = ?');
        $role->execute([$acting_admin_id]);
        if ($role->fetchColumn() !== 'super_admin') {
            throw new Exception('Only a super admin can delete complaints');
        }
        $stmt = $pdo->prepare('SELECT c.tracking_code, c.title, u.name AS citizen_name, u.email AS citizen_email, s.status_name
                                FROM complaints c
                                JOIN users u ON u.user_id = c.user_id
                                JOIN statuses s ON s.status_id = c.status_id
                                WHERE c.complaint_id = ? FOR UPDATE');
        $stmt->execute([$complaint_id]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new Exception('Complaint not found');
        }
        $att = $pdo->prepare('SELECT file_path FROM attachments WHERE complaint_id = ?');
        $att->execute([$complaint_id]);
        $files = $att->fetchAll(PDO::FETCH_COLUMN);

        $details = sprintf('Title: %s | Citizen: %s <%s> | Status: %s | Photos: %d',
            $row['title'], $row['citizen_name'], $row['citizen_email'], $row['status_name'], count($files));
        $pdo->prepare('INSERT INTO audit_log (admin_id, action, tracking_code, details, reason) VALUES (?, ?, ?, ?, ?)')
            ->execute([$acting_admin_id, 'delete_complaint', $row['tracking_code'], $details, mb_substr($reason, 0, 500)]);

        foreach (['feedback', 'status_history', 'attachments'] as $t) {
            $pdo->prepare("DELETE FROM $t WHERE complaint_id = ?")->execute([$complaint_id]);
        }
        $pdo->prepare('DELETE FROM complaints WHERE complaint_id = ?')->execute([$complaint_id]);
        $pdo->commit();
    } catch (Exception $e) {
        try { $pdo->rollBack(); } catch (Exception $ignored) {}
        throw $e;
    }
    // Database is done; now remove photo files (only inside uploads/).
    $base = realpath(__DIR__ . '/uploads');
    foreach ($files as $f) {
        $p = realpath(__DIR__ . '/' . ltrim((string)$f, '/'));
        if ($base && $p && strpos($p, $base . DIRECTORY_SEPARATOR) === 0 && is_file($p)) {
            @unlink($p);
        }
    }
    return $row['tracking_code'];
}
// Send a plain-text email. Uses PHP mail() (works if the host allows it).
// In debug mode (local), the message is written to error.log instead so the
// reset link can be tested without a mail server.
function send_mail($to, $subject, $body) {
    if (APP_DEBUG) {
        log_error('mail to ' . $to, $subject . ' | ' . $body);
        return true;
    }
    if (APP_MAIL_FROM === '') { return false; }
    $headers = "From: " . APP_MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8\r\nX-Mailer: PHP";
    return @mail($to, $subject, $body, $headers);
}
// A category admin takes an unassigned open complaint of their OWN category.
function claim_complaint($pdo, $complaint_id, $admin_id) {
    $pdo->beginTransaction();
    try {
        $a = $pdo->prepare('SELECT role, category_id FROM admins WHERE admin_id = ?');
        $a->execute([$admin_id]);
        $adm = $a->fetch();
        if (!$adm || $adm['role'] !== 'category_admin') {
            throw new Exception('Only a category admin can take a complaint');
        }
        $c = $pdo->prepare('SELECT c.category_id, c.assigned_admin_id, s.status_name FROM complaints c
                             JOIN statuses s ON s.status_id = c.status_id
                             WHERE c.complaint_id = ? FOR UPDATE');
        $c->execute([$complaint_id]);
        $row = $c->fetch();
        if (!$row) { throw new Exception('Complaint not found'); }
        if ((int)$row['category_id'] !== (int)$adm['category_id']) {
            throw new Exception('This complaint belongs to another category');
        }
        if ($row['assigned_admin_id'] !== null) {
            throw new Exception('This complaint is already assigned');
        }
        if (!in_array($row['status_name'], ['Pending', 'In Progress'], true)) {
            throw new Exception('A closed complaint cannot be taken');
        }
        $pdo->prepare('UPDATE complaints SET assigned_admin_id = ? WHERE complaint_id = ?')
            ->execute([$admin_id, $complaint_id]);
        $pdo->commit();
    } catch (Exception $e) {
        try { $pdo->rollBack(); } catch (Exception $ignored) {}
        throw $e;
    }
}
<?php
require __DIR__ . '/db.php';

// Live numbers for the hero showcase. The four statuses are mutually
// exclusive, so Pending + In Progress + Resolved + Rejected = Filed always.
// Statuses are matched by NAME (not id). LEFT JOIN keeps a 0 for empty ones.
$by_status = ['Pending' => 0, 'In Progress' => 0, 'Resolved' => 0, 'Rejected' => 0];
$rows = $pdo->query(
    "SELECT s.status_name, COUNT(c.complaint_id) AS n
     FROM statuses s LEFT JOIN complaints c ON c.status_id = s.status_id
     WHERE s.status_name IN ('Pending', 'In Progress', 'Resolved', 'Rejected')
     GROUP BY s.status_id, s.status_name"
)->fetchAll();
foreach ($rows as $r) { $by_status[$r['status_name']] = (int)$r['n']; }
$total    = array_sum($by_status);
$pending  = $by_status['Pending'];
$inprog   = $by_status['In Progress'];
$resolved = $by_status['Resolved'];
$rejected = $by_status['Rejected'];
// Overdue is a SUBSET of the open complaints (Pending + In Progress).
$open    = $pending + $inprog;
$overdue = (int)$pdo->query(
    "SELECT COUNT(*) FROM complaints c JOIN statuses s ON s.status_id = c.status_id
     WHERE c.due_date < CURDATE() AND s.status_name IN ('Pending', 'In Progress')"
)->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Complaint Management System — Civic Grievance Portal</title>
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="index.php">Civic Portal</a>
  <a href="index.php">Overview</a>
  <a href="citizen/file_complaint.php">File Complaint</a>
  <a href="admin/login.php">Admin</a>
  <span class="right">
    <a href="register.php">Register</a>
    <a class="btn btn-sm" href="login.php">Sign in</a>
  </span>
</header>

<!-- Gallery White Hero Stage -->
<section class="hero-stage">
  <p class="hero-kicker">Complaint Management System</p>
  <h1>Report an issue. Track every step.</h1>
  <p class="hero-sub">Water, electricity, roads, and sanitation. File a civic complaint in under a minute, receive a tracking code, and follow every department update until resolved.</p>
  <div class="hero-cta">
    <a class="btn" href="citizen/file_complaint.php">File a Complaint</a>
    <a class="btn btn-light" href="track.php">Track a Complaint</a>
    <a class="btn btn-light" href="register.php">Create Citizen Account</a>
    <a class="hero-link" href="admin/login.php">Admin Portal &rsaquo;</a>
  </div>

  <!-- Studio Mist Showcase Frame + Floating Capsule -->
  <div class="showcase-frame">
    <div class="hero-stats hero-stats-5">
      <div class="hero-stat"><b><?= $total ?></b><span>Filed</span></div>
      <div class="hero-stat"><b><?= $pending ?></b><span>Pending</span></div>
      <div class="hero-stat"><b><?= $inprog ?></b><span>In progress</span></div>
      <div class="hero-stat"><b><?= $resolved ?></b><span>Resolved</span></div>
      <div class="hero-stat"><b><?= $rejected ?></b><span>Rejected</span></div>
    </div>
    <p class="hero-sub" style="text-align:center;margin:0 auto 18px;">
      <?php if ($open === 0): ?>
        No open complaints right now.
      <?php else: ?>
        <?= $overdue ?> of <?= $open ?> open complaint<?= $open === 1 ? ' is' : 's are' ?> past their due date.
      <?php endif; ?>
    </p>
    <div class="floating-capsule">
      <span><strong>Instant tracking</strong> · Automatic SLA deadlines per department</span>
      <a class="btn btn-sm" href="register.php">Get started</a>
    </div>
  </div>
</section>

<!-- Studio Mist Highlights Band -->
<section class="band-mist">
  <div class="band-inner">
    <div class="band-header">
      <h2>Departments &amp; SLAs.</h2>
      <a href="citizen/file_complaint.php">File a complaint &rsaquo;</a>
    </div>
    <div class="cat-grid">
      <a class="cat-card" href="citizen/file_complaint.php?category=1">
        <div class="cat-icon"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.7s6.5 7.1 6.5 11.3a6.5 6.5 0 1 1-13 0C5.5 9.8 12 2.7 12 2.7z"/></svg></div>
        <span class="launch-label">5-DAY SLA</span>
        <h3>Water</h3>
        <p>Leaks, no supply, contaminated water, and broken pipelines.</p>
        <span class="go">Report water issue &rsaquo;</span>
      </a>
      <a class="cat-card" href="citizen/file_complaint.php?category=2">
        <div class="cat-icon"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2 4.5 13.5H11L9.5 22 19 10h-6.5L13 2z"/></svg></div>
        <span class="launch-label">3-DAY SLA</span>
        <h3>Electricity</h3>
        <p>Streetlights, power outages, faulty wiring, and damaged poles.</p>
        <span class="go">Report power issue &rsaquo;</span>
      </a>
      <a class="cat-card" href="citizen/file_complaint.php?category=3">
        <div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M7 3 10.5 21M17 3 13.5 21M12 4.5v3M12 10.5v3M12 16.5v3"/></svg></div>
        <span class="launch-label">14-DAY SLA</span>
        <h3>Roads</h3>
        <p>Potholes, broken footpaths, and damaged road dividers.</p>
        <span class="go">Report road issue &rsaquo;</span>
      </a>
      <a class="cat-card" href="citizen/file_complaint.php?category=4">
        <div class="cat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 19C5 9.5 11.5 4 20 4c0 8.5-5.5 15-15 15z"/><path d="M5 19c2.5-4.5 6-8 11-11"/></svg></div>
        <span class="launch-label">7-DAY SLA</span>
        <h3>Sanitation</h3>
        <p>Garbage collection, blocked drains, and public cleanliness.</p>
        <span class="go">Report sanitation issue &rsaquo;</span>
      </a>
    </div>
  </div>
</section>

<!-- Gallery White Editorial Process Section -->
<section class="band-white">
  <div class="band-inner">
    <div class="band-header">
      <h2>How it works.</h2>
      <a href="register.php">Create an account &rsaquo;</a>
    </div>
    <div class="steps">
      <div class="step">
        <span class="step-num">01</span>
        <h3>File it</h3>
        <p>Describe the issue, select the ward, and attach a photo if available. A unique tracking code is generated immediately.</p>
      </div>
      <div class="step">
        <span class="step-num">02</span>
        <h3>Track it</h3>
        <p>Follow the live status timeline from assignment to resolution, with due dates and department remarks on record.</p>
        <p><a href="track.php">Track a complaint &rsaquo;</a></p>
      </div>
      <div class="step">
        <span class="step-num">03</span>
        <h3>Rate it</h3>
        <p>Once marked resolved, submit a 1–5 rating. Your feedback is reflected in department performance reports.</p>
      </div>
    </div>
  </div>
</section>

<footer class="site-footer site-footer-home"><b>Complaint Management System</b> · Civic Grievance &amp; Resolution Portal</footer>
<script src="app.js" defer></script>
</body>
</html>

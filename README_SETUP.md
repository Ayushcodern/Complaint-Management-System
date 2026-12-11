# Complaint Management System — PHP pages

Built for Claude's improved database (`complaint_management_db.sql` — 10 tables).
These pages do **not** match the older 6-table `complaint_db.sql`; use them only
with the new database. The filing / assigning / status-change logic lives in
`db.php` as plain PHP (free hosts such as InfinityFree do not allow CREATE VIEW,
stored procedures, or triggers), and the complaint list queries use the same
JOINs the old `complaint_details_view` had — behaviour is identical.

## Install (on your laptop)

1. Make sure XAMPP's **Apache and MySQL are both green**, and
   `complaint_management_db.sql` is already imported (you did this — test.php
   showed the 12 sample complaints).
2. Copy this whole `complaint-system` folder into
   `d:\ayush data\college stuff\dbms\xampp\htdocs\`
   (replace the `db.php` / `test.php` you already have there — the `db.php`
   here connects to the same database).
3. Open http://localhost/complaint-system/ in your browser.

## Files

| File | What it does |
|---|---|
| `db.php` | PDO connection (root, no password) + `h()` output escaping + status badges |
| `auth.php` | Sessions, citizen/admin login guards, CSRF token |
| `style.css` | The whole look: deep-green civic theme, hero, category cards, timeline, pills, badges |
| `app.js` | Copy tracking codes to clipboard; fades success/error messages away (linked from the citizen pages) |
| `index.php` | Home page: hero, category cards, how-it-works, live counts, demo accounts |
| `register.php` | Citizen registration (password hashed with `password_hash()`) |
| `login.php` | Citizen login (`password_verify()`, new session id on login) |
| `logout.php` | Logs out citizens and admins |
| `citizen/dashboard.php` | My complaints, filter pills + copy tracking code + overdue badges |
| `citizen/file_complaint.php` | File a complaint — builds the tracking code; optional photo upload (JPG/PNG/WebP, max 2 MB) saved to `uploads/` |
| `citizen/track.php` | One complaint: details, vertical status timeline, copy code, photos, feedback |
| `citizen/feedback.php` | Rate a Resolved complaint 1–5 (once only; the page enforces Resolved-only) |
| `admin/login.php` | Admin login |
| `admin/dashboard.php` | Counts per status, overdue list, latest 10, admin workload |
| `admin/complaints.php` | All complaints with filters; super admin assigns to a category admin |
| `admin/update_status.php` | Change status (Pending → In Progress/Rejected; In Progress → Resolved/Rejected; rejecting needs a reason) + full history |
| `admin/reports.php` | Category-wise, area-wise, avg resolution time, workload, avg rating |
| `uploads/` | Folder for complaint photos |

## Demo accounts (password for all: Pass@123)

- Citizens: `rohan@example.com`, `priya@example.com`, `aman@example.com`
- Super admin: `superadmin@cms.local` (sees everything, assigns, reports)
- Category admins: `water@cms.local`, `power@cms.local`, `roads@cms.local`,
  `sanitation@cms.local` (see only their own category)

## Demo flow to show in the viva

1. Log in as `rohan@example.com` → file a complaint → note the tracking code
   (CMP-2026-0013).
2. Log in as `superadmin@cms.local` → Complaints → assign it to the matching
   category admin.
3. Log in as that category admin → Update → In Progress (with remarks) →
   Resolved.
4. Log back in as Rohan → Track → timeline shows every step → Give feedback
   (5 stars).
5. Reports page shows the new complaint in the counts and the feedback rating.

## Rules enforced (so the pages show real errors)

- A complaint can only be assigned to an admin of its own category.
- Only a super admin can assign.
- Status can only move Pending → In Progress/Rejected, In Progress →
  Resolved/Rejected. In Progress needs an assigned admin first.
- Rejecting needs a reason (remarks).
- Feedback only on Resolved complaints, once per complaint, rating 1–5.
- `tracking_code` can never be changed; `due_date` comes from the category
  SLA automatically; `resolved_at` is stamped automatically when a complaint
  is resolved.

## Notes

- Every form has a CSRF token and every database query uses prepared
  statements; all user text is escaped on output.
- The pages were syntax-checked with `php -l` (PHP 8.3). They were not run
  against a live MySQL here — test the demo flow above once on your XAMPP
  and report any error message you see.

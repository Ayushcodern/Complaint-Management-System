<div align="center">

# 🏛️ Complaint Management System

**A civic grievance portal where citizens report water, electricity, road and sanitation problems, get a tracking code, and follow every update until it is fixed.**

![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?logo=mysql&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-vanilla-F7DF1E?logo=javascript&logoColor=black)
![Leaflet](https://img.shields.io/badge/Maps-Leaflet%20%2B%20OpenStreetMap-199900?logo=leaflet&logoColor=white)
![Hosting](https://img.shields.io/badge/Runs%20on-InfinityFree%20%7C%20XAMPP-blue)

**DBMS mini project · Team InnerJoin**

[🌐 Live demo](https://complaint-management.kesug.com/) · [🔍 Track a complaint](https://complaint-management.kesug.com/track.php) · [⚙️ Setup](#-getting-started)

<br>

<img src="docs/screenshots/home.png" alt="Home page" width="860">

</div>

---

## ✨ What it does

| For citizens | For admins |
|---|---|
| Register, log in, reset a forgotten password | Two roles: **super admin** and **category admin** (Water, Electricity, Roads, Sanitation) |
| File a complaint with category, ward, priority, description, a **photo**, and an **exact map pin** | New complaints are **auto-assigned** to the category admin with the lightest workload |
| Get a unique code like `CMP-2026-0014` and an automatic **SLA due date** | Move complaints through **Pending → In Progress → Resolved / Rejected**, with a required reason for rejections |
| Watch a **status timeline** with department remarks | **Reports**: per category, per area, resolution time, workload, ratings |
| Rate resolved complaints from 1 to 5 stars | **Impact** page: solved count, on-time rate, trend vs last month, per-admin results |
| Edit profile and change password | **Citizens** page: filed / resolved / rejected counts and a **legitimacy score** |
| **Track any complaint without logging in** | Super admin can **delete** a complaint, with a reason saved to an audit log |

<div align="center">
<img src="docs/screenshots/track-public.png" alt="Public tracking page" width="420">
<img src="docs/screenshots/admin-impact.png" alt="Admin impact page" width="420">
</div>

---

## 🔍 Public tracking

Anyone can open `/track.php`, type a code such as `CMP-2026-0014`, and see the status, due date, timeline and rating.
The page **never shows** the citizen's name, email, complaint text, photos, admin names or feedback comment.
Each visitor is limited to 15 lookups per 5 minutes.

## 📊 Metrics and the legitimacy score

The **Citizens** page (super admin only) lists how many complaints each person raised and how they ended.

```
legitimacy score = Resolved ÷ (Resolved + Rejected) × 100
```

The score appears once a citizen has **at least 3 closed complaints**, so one rejection never gives an unfair 0%.

| Score | Label |
|---|---|
| 80 or more | Trusted |
| 50 to 79 | Average |
| Below 50 | Frequently rejected |

Citizens see only their own counts on their profile. The label is for admins.

---

## 🖼️ Screenshots

| Citizen dashboard | Admin dashboard |
|---|---|
| <img src="docs/screenshots/citizen-dashboard.png" width="420"> | <img src="docs/screenshots/admin-dashboard.png" width="420"> |

| Citizens and scores |
|---|
| <img src="docs/screenshots/admin-citizens.png" width="860"> |

---

## 🧱 Tech stack

- **Backend:** plain PHP 8 with PDO and prepared statements. No framework.
- **Database:** MySQL or MariaDB, plain tables only. There are no views, triggers or stored procedures, so it runs on free hosts such as InfinityFree. All the workflow logic lives in `db.php`.
- **Frontend:** hand-written CSS and a small vanilla JS helper (`app.js`).
- **Maps:** [Leaflet](https://leafletjs.com/) with OpenStreetMap tiles.

## 🗄️ Database

Thirteen tables. `database/schema.sql` creates all of them and adds the starter data.

| Table | Purpose |
|---|---|
| `users` | Citizen accounts (password stored with `password_hash`) |
| `admins` | Super admin and category admins |
| `categories` | Water, Electricity, Roads, Sanitation, each with its SLA in days |
| `areas` | Wards |
| `statuses` | Pending, In Progress, Resolved, Rejected |
| `complaints` | The complaints |
| `status_history` | Every status change, who made it, and the remarks |
| `attachments` | Photo file names |
| `feedback` | One 1 to 5 rating per resolved complaint |
| `tracking_counters` | Per-year counter behind the `CMP-YYYY-NNNN` codes |
| `audit_log` | Record of deleted complaints: who, when and why |
| `password_resets` | Hashed, expiring reset tokens |
| `login_attempts` | Reserved for login throttling (not switched on yet) |

> The app expects the status ids from the starter data: `1 = Pending`, `2 = In Progress`, `3 = Resolved`, `4 = Rejected`.

---

## 🚀 Getting started

### Run it locally with XAMPP

1. **Install [XAMPP](https://www.apachefriends.org/)** and start **Apache** and **MySQL**.
2. **Copy the project** into `htdocs`, for example `htdocs/complaint-system-hosting`.
3. **Create the database.** Open <http://localhost/phpmyadmin>, create an empty database named `complaint_db`, then use **Import** to load `database/schema.sql`.
4. **Add your settings.** Copy `config.sample.php` to `config.php` and edit it for XAMPP:
   ```php
   return [
       'db_host'   => 'localhost',
       'db_name'   => 'complaint_db',
       'db_user'   => 'root',
       'db_pass'   => '',
       'base_url'  => 'http://localhost/complaint-system-hosting',
       'mail_from' => 'no-reply@localhost',
       'debug'     => true,
   ];
   ```
5. **Open** <http://localhost/complaint-system-hosting/>.

With `debug => true`, password-reset emails are written to `error.log` instead of being sent, so you can copy the reset link from there.

### Demo logins

`database/schema.sql` creates these admin accounts. **All use the password `Pass@123`. Change them before going public.**

| Role | Email | Sees |
|---|---|---|
| Super admin | `superadmin@cms.local` | Everything, assigns, deletes, reports |
| Water admin | `water@cms.local` | Water complaints |
| Electricity admin | `power@cms.local` | Electricity complaints |
| Roads admin | `roads@cms.local` | Roads complaints |
| Sanitation admin | `sanitation@cms.local` | Sanitation complaints |

Citizens register themselves at `/register.php`.

### Already have an older database?

Run these in phpMyAdmin, in order. They only add things and never change existing data.

| File | What it does |
|---|---|
| `migrations/001_new_features.sql` | Adds `audit_log`, `login_attempts`, `password_resets` |
| `migrations/002_assign_existing.sql` | Assigns open complaints that have no admin to their category admin |

### Deploy to InfinityFree

1. Back up the live database and files first.
2. Run the migrations above if the database is older.
3. On the host, create `config.php` from `config.sample.php` with your real database details, your site URL, and `'debug' => false`. **Never upload your local `config.php` over it.**
4. Upload the project files. Upload `photo.php` and `uploads/.htaccess` together, because photos are only served through `photo.php`.
5. Free hosts may block PHP `mail()`. If reset emails do not arrive, the reset flow needs an SMTP sender.

---

## 🔒 Security

- Prepared statements for every query, and all output escaped with `h()`
- CSRF token on every form
- Passwords hashed with `password_hash` / `password_verify`; new session id on login
- Citizens can only open their own complaints; category admins only their own category
- Photos are served by `photo.php` after a permission check, and `uploads/` blocks direct access and script execution
- Image uploads: JPG, PNG or WebP, 2 MB maximum, checked with `getimagesize`
- Raw database errors are logged to `error.log` and never shown to users
- `.htaccess` blocks web access to `config.php`, `db.php`, `auth.php`, `.sql`, `.md` and `.log` files
- Password-reset tokens are random, stored hashed, expire after 30 minutes, work once, and are limited to 3 requests an hour per user

## 🗂️ Project structure

```
.
├── index.php                 Home page and live status counts
├── track.php                 Public tracking (no login)
├── login.php, register.php   Citizen sign in and sign up
├── forgot_password.php       Password reset request
├── reset_password.php        Set a new password from the emailed link
├── photo.php                 Permission-checked photo delivery
├── db.php                    Database connection and all workflow logic
├── auth.php                  Sessions, login guards, CSRF
├── config.sample.php         Settings template (copy to config.php)
├── style.css, app.js         Styles and small UI helpers
├── citizen/                  Dashboard, file complaint, track, feedback, profile
├── admin/                    Login, dashboard, complaints, update status,
│                             reports, impact, citizens
├── database/schema.sql       Tables and starter data
├── migrations/               Additive SQL for existing databases
├── uploads/                  Complaint photos (not tracked by git)
└── docs/screenshots/         README images
```

## 🛣️ Roadmap

- [ ] Limit repeated failed logins (the `login_attempts` table is ready)
- [ ] Harden session cookies (`HttpOnly`, `SameSite`, `Secure`)
- [ ] Redirect after filing a complaint, so a refresh cannot file it twice
- [ ] Add integrity hashes to the Leaflet script and stylesheet
- [ ] Email notifications when a status changes
- [ ] SMTP support for password-reset emails

## 👥 Team

Built by **Team InnerJoin** as a DBMS mini project.

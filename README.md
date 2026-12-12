# Job & Internship Portal

A complete job and internship portal for **students**, **employers** and an **admin**, built from scratch with plain HTML5, CSS3, vanilla JavaScript, PHP 8 and MySQL (PDO) — no frameworks, no Composer.

---

## 1. Features

### Students
- Register / log in / log out
- Profile with phone, education and skills
- Resume upload — **PDF only, max 2 MB**, stored with a random filename
- Search & filter by keyword, location, category and job/internship type (with pagination)
- Apply to a listing **once** (enforced by a database unique key) and track the status
  (`applied → shortlisted / rejected / selected`)

### Employers
- Register and manage a company profile (starts as *pending* until the admin approves it)
- Post, edit, close / reopen and delete their own listings
- View applicants **for their own listings only** — plus resumes through a permission-checked script
- Mark applicants as **shortlisted**, **rejected** or **selected**

### Admin
- Dashboard with totals for users, listings and applications + two approval queues
- Approve / reject employers (companies) and approve / close / reopen / delete listings
- Block / unblock / delete users (cannot block or delete their own admin account)
- Manage categories (add, rename, delete — deletion blocked while listings use them)

### Public rules
- Only **open** listings from **approved** companies with an **active owner** and a **future deadline** are visible
- Closed / expired / pending listings return a friendly "not available" page
- Closed or expired listings cannot receive applications

---

## 2. Tech stack

| Layer | Technology |
|---|---|
| Frontend | HTML5, CSS3 (CSS variables theme), vanilla JavaScript |
| Backend | Plain PHP 8 (no framework, no Composer) |
| Database | MySQL 8 with PDO prepared statements |
| Server | MAMP (Apache + MySQL) |
| Database name | `job_portal` |

---

## 3. MAMP setup (Mac)

1. **Install / start MAMP** and open the MAMP control panel.
2. **Put the project in the web root** (this is already done in this workspace):
   ```
   /Applications/MAMP/htdocs/Job-portal-
   ```
3. **Ports** — check `MAMP → Preferences → Ports`:
   - Apache: your installation runs on **port 80** → site URL is `http://localhost/Job-portal-/`
     (if you switch MAMP to the default Mac port **8888**, use `http://localhost:8888/Job-portal-/`)
   - MySQL: **8889** (MAMP Mac default; Windows MAMP uses 3306)
4. **PHP version**: PHP 8.x (tested with MAMP's PHP 8.3.36).
5. Start **both** Apache and MySQL in MAMP.

> All database credentials live in **one file only**: `config/db.php`
> (default MAMP values: user `root`, password `root`, port `8889`).

---

## 4. Database import

### Option A — phpMyAdmin (easiest)
1. Open `http://localhost/phpMyAdmin` (or `http://localhost:8888/phpMyAdmin`)
2. **Import → Choose file → select `database.sql` → Go**
3. The file creates the `job_portal` database, all 6 tables, foreign keys and realistic Indian sample data.

### Option B — command line
```bash
/Applications/MAMP/Library/bin/mysql80/bin/mysql -h127.0.0.1 -P8889 -uroot -proot < database.sql
```

---

## 5. Demo logins

**Password for every demo account: `password123`**

| Role | Email | Notes |
|---|---|---|
| Admin | `admin@jobportal.in` | Full admin dashboard |
| Employer | `rahul.verma@techmint.in` | Approved company, 4 listings, 5 applicants |
| Employer | `priya.nair@bharatfintech.in` | Second company (for ownership tests) |
| Employer | `vikram.singh@nimbusdigital.in` | Company **pending** approval (admin test) |
| Employer | `sneha.iyer@kaverimotors.in` | Approved company |
| Employer | `sanjay.mehta@shreyapharma.in` | Approved company |
| Employer | `fatima.khan@vistamedia.in` | Approved company, 1 pending listing |
| Student | `arjun.patel@example.com` | 3 applications + sample resume |
| Student | `kavya.reddy@example.com` | 2 applications + sample resume |
| Student | `rohit.gupta@example.com` | 2 applications (one rejected) |
| Student | `meera.krishnan@example.com` | 2 applications |
| Student | `neha.chawla@example.com` | 1 application |
| Student | `aditya.joshi@example.com` | **Blocked** account (test the refusal message) |

Quick checks to try:
- As admin → *Users* → approve **Nimbus Digital**, then `view_job.php?id=7` becomes public
- As admin → *Listings* → approve the pending **Graphic Designer** listing
- As student → apply twice to the same job → second attempt is blocked
- Direct URL to `uploads/resumes/...` → **403 Forbidden**

---

## 6. Folder structure

```
Job-portal-/
├── database.sql            # Schema + foreign keys + sample data
├── index.php               # Home: hero search, categories, latest listings
├── view_job.php            # Public listing detail + apply box
├── resume.php              # Resume downloads (permission checked)
├── logout.php
├── config/
│   └── db.php              # ONLY file with DB credentials (PDO)
├── includes/
│   ├── functions.php       # e(), url(), CSRF, flash, require_role(), visibility rule
│   ├── header.php          # Shared navbar + flash messages
│   └── footer.php
├── assets/
│   ├── css/style.css       # Single stylesheet, CSS-variable theme, responsive
│   ├── js/main.js          # Mobile menu, alerts, validateForm()
│   └── images/
├── uploads/
│   ├── .htaccess           # Denies ALL direct web access
│   └── resumes/            # PDFs stored under random names
├── auth/                   # register.php, login.php
├── student/                # index, search, profile, apply
├── employer/               # index, company, job_form, manage_jobs, applicants
└── admin/                  # index, users, listings, categories
```

---

## 7. Security highlights (viva talking points)

| Threat | Protection |
|---|---|
| SQL injection | PDO prepared statements everywhere; `EMULATE_PREPARES = false`; no string-built SQL with user input |
| XSS | `htmlspecialchars(..., ENT_QUOTES)` via `e()` on **every** output; `json_encode()` + `e()` for values inside inline JS |
| CSRF | Per-session token in every form (`csrf_field()`), verified on every POST (`csrf_verify()`); empty tokens rejected |
| Password theft | `password_hash()` (bcrypt) + `password_verify()`; never stored or logged in plain text |
| Privilege escalation | Role whitelist on registration (`student`/`employer` only — admin impossible); `require_role()` on every protected page |
| Broken access control | Ownership checks in SQL itself (`c.user_id = :uid`); admins can never block/delete themselves |
| File upload abuse | Server-side size (2 MB), extension **and** `finfo` MIME checks; random filename; stored outside web access; `.htaccess` deny; served only through `resume.php` after a role + ownership check; `realpath()` blocks path traversal |
| Session attacks | `session_regenerate_id(true)` on login; blocked/deleted users are re-checked in the DB and kicked out mid-session |
| Open redirects | `?next=` only accepts local paths (no `://`, no `//`) |
| User enumeration | Identical "Invalid email or password" message for wrong email and wrong password |

---

## 8. How the project was built (6 phases)

1. **Database & config** — `database.sql`, `config/db.php`, shared helpers, theme
2. **Authentication** — register/login/logout, CSRF, role + status checks
3. **Employer module** — company profile, listings CRUD, applicants, resumes
4. **Student module** — profile, resume upload, search + filters, apply-once, tracking
5. **Admin module** — dashboard, approvals, blocking, categories
6. **Polish & testing** — link crawling, XSS audit, README

---

## 9. Troubleshooting

| Problem | Fix |
|---|---|
| "Database connection failed" | Start MySQL in MAMP and import `database.sql` (see §4) |
| Wrong port / connection refused | Check `config/db.php` — MAMP Mac MySQL = `8889`, Windows = `3306` |
| 404 on the whole site | Project must live at `/Applications/MAMP/htdocs/Job-portal-` |
| Site on port 80 vs 8888 | Check MAMP → Preferences → Ports; adjust the URL accordingly |
| Resume will not upload | Must be a real PDF ≤ 2 MB (a `.txt` renamed to `.pdf` is rejected on purpose) |
| "Invalid or missing CSRF token" | Refresh the page (the token belongs to your session) and submit again |



trying to change my logo
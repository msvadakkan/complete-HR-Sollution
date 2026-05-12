# HR Portal — Leave Management System

> **Designed for small-scale companies** — single admin user manages the entire portal. All employees share one system with role-based access: one admin account, unlimited employee accounts.

A lightweight HR portal built with PHP + SQLite. Supports employee leave requests, admin approval, document control, expiry tracking, bulk import, and facility management. Runs entirely on PHP's built-in server — no Apache, Nginx, or external database server required.

---

## Screenshots

> To add screenshots: run the portal, take screenshots of each page, save them to `docs/screenshots/`, then push. Update the paths below to match your filenames.

| Login & Setup | Admin Dashboard |
|---|---|
| ![Login](docs/screenshots/login.png) | ![Dashboard](docs/screenshots/admin-dashboard.png) |

| Employee Management | Leave Requests |
|---|---|
| ![Employees](docs/screenshots/admin-employees.png) | ![Leaves](docs/screenshots/admin-leaves.png) |

| Document Control | Employee Portal |
|---|---|
| ![Documents](docs/screenshots/document-control.png) | ![Employee](docs/screenshots/employee-dashboard.png) |

---

## Quick Start (Single Command)

The startup scripts **automatically install PHP, SQLite, and all required dependencies** if they are not already present. No manual setup needed.

### Windows

```bat
git clone https://github.com/msvadakkan/hr-portal.git hr-portal && cd hr-portal && start.bat
```

Or if you already have the folder:

```bat
start.bat
```

> **What it installs automatically:** PHP (via winget → Chocolatey → installs Chocolatey if needed), enables the PDO SQLite extension in `php.ini`.
> Requires an internet connection on first run. May prompt for admin rights to install packages.

### Linux / macOS

```bash
git clone https://github.com/msvadakkan/hr-portal.git hr-portal && cd hr-portal && chmod +x start.sh && ./start.sh
```

Or if you already have the folder:

```bash
chmod +x start.sh && ./start.sh
```

> **What it installs automatically:** PHP + SQLite extension using the detected package manager (`apt`, `dnf`, `yum`, `apk`, `brew`, or `pacman`).
> May prompt for your sudo password on first run.

The portal starts on **http://localhost:2408**

---

## Supported Platforms

| Platform | Auto-install method |
|----------|-------------------|
| Windows 10 / 11 | winget → Chocolatey (auto-installed if needed) |
| Ubuntu / Debian | `apt-get install php-cli php-sqlite3` |
| Fedora / RHEL / CentOS | `dnf install php-cli php-pdo` |
| Alpine Linux | `apk add php-cli php-pdo_sqlite` |
| macOS (Homebrew) | `brew install php` |
| Arch Linux | `pacman -Sy php php-sqlite` |

---

## Database Connection

HR Portal uses **SQLite** — a lightweight, file-based database. There is no separate database server to install, configure, or connect to.

### How it works

| Step | What happens |
|------|-------------|
| 1. Server starts | PHP built-in server launches from the `public/` directory |
| 2. First request | `src/db.php` checks for `data/hr_data.db` |
| 3. File missing | The `data/` folder and `hr_data.db` file are **created automatically** |
| 4. Schema applied | All tables (`employees`, `facilities`, `leave_requests`, `settings`) are created |
| 5. First-run setup | Browser redirects to `setup.html` to create an admin password |
| 6. Ready | Full portal is available — no further configuration needed |

### Database file location

```
hr-portal/
└── data/
    └── hr_data.db    ← SQLite database (auto-created, git-ignored)
```

The `data/` directory is listed in `.gitignore` — the database is never committed to version control. Each deployment starts fresh.

### No credentials required

SQLite is a file-based database engine embedded directly in PHP. There is no:

- Database server (no MySQL, PostgreSQL, or MSSQL to install)
- Host / port to configure
- Username or password for the database itself

The only credential in the system is the **admin password** you set during first-run setup.

### First-run setup

On the very first visit to `http://localhost:2408`, the portal automatically detects that no admin password has been set and redirects to the setup page:

```
http://localhost:2408/setup.html
```

Enter and confirm your admin password (minimum 6 characters). After submitting, you are redirected to the login page. Setup can only be completed once — the page is inaccessible after an admin password is saved.

### Resetting the database

To wipe all data and start over:

1. Stop the server (`Ctrl+C`)
2. Delete `data/hr_data.db`
3. Restart the server
4. Visit `http://localhost:2408` — the setup wizard will appear again

### Changing the admin password

Log in as admin → **Settings** → **Change Admin Password**.

---

## Who Is This For?

HR Portal is purpose-built for **small and medium clinics, medical centres, and facilities** — typically 5–200 staff — where a single HR administrator manages the system. There is **one admin account** and any number of employee accounts.

| Role | What they can do |
|------|-----------------|
| **Admin** (1 account) | Full access: manage employees, approve leaves, add facilities, view all documents and expiry alerts |
| **Employee** (unlimited) | View own profile, submit leave requests, track own request status |

---

## Features

- **Employee Portal** — Submit and track leave requests (Annual, Sick, Maternity, Paternity, Paid, Unpaid, Other), view own profile with document expiry alerts, leave balance tracker
- **Admin Dashboard** — Stats overview, document expiry alerts (Emirates ID & Passport), quick approve/decline recent leaves
- **Leave Management** — Full filter/search table with approve, decline, detail view; Excel export
- **Employee Management** — Add, edit, resign, delete employees; custom Employee ID; change facility; document control per employee; bulk import via Excel; leave balance per employee
- **Document Control** — Per-employee: Passport, Emirates ID, Residence Visa, Medical License, Degree Certificate, Experience Certificate, CV — with issue/expiry dates, notes, and file upload (PDF, JPG, PNG, DOC)
- **Leave Balance** — Auto-calculated from join date using UAE Labour Law (2.5 days/month in first year, 30 days/year thereafter); shows entitlement, taken, and remaining
- **Facility Management** — Add, edit, delete facilities; employees see facilities in read-only mode
- **Bulk Import** — Import employees from Excel (.xlsx) with drag-drop, preview, and per-row error reporting
- **Expiry Tracking** — Color-coded alerts (red ≤ 30 days, orange 30–60 days, yellow 60–90 days)
- **First-run Setup** — One-time admin password wizard; no hardcoded credentials

---

## Directory Structure

```
hr-portal/
├── public/                        ← Web root (served by PHP)
│   ├── index.html                 ← Login page
│   ├── setup.html                 ← First-run admin setup
│   ├── employee-dashboard.html    ← Employee portal
│   ├── admin-dashboard.html       ← Admin overview
│   ├── admin-leaves.html          ← Leave management
│   ├── admin-employees.html       ← Employee management
│   ├── admin-facilities.html      ← Facility management
│   ├── portfolio.html             ← Developer portfolio
│   ├── assets/
│   │   ├── css/main.css           ← Design system
│   │   └── js/api.js              ← Frontend API client
│   └── api/
│       └── index.php              ← REST API (all endpoints)
├── src/
│   └── db.php                     ← SQLite connection, schema & init
├── data/                          ← Auto-created; stores hr_data.db (git-ignored)
├── start.bat                      ← Windows startup script
├── start.sh                       ← Linux/macOS startup script
└── .gitignore
```

---

## Port

The server runs on port **2408**. To change it, edit the last line of `start.bat` or `start.sh` and replace `2408` with your preferred port.

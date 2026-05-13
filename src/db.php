<?php
/* hr-portal/src/db.php — SQLite connection + schema + seed data */
define('DB_FILE', __DIR__ . '/../data/hr_data.db');

function getDB(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    // Ensure data directory exists and is writable
    $dataDir = dirname(DB_FILE);
    if (!is_dir($dataDir)) mkdir($dataDir, 0755, true);
    $pdo = new PDO('sqlite:' . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE,            PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON;');
    initDB($pdo);
    return $pdo;
}

function initDB(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key   TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS facilities (
            id      TEXT PRIMARY KEY,
            name    TEXT NOT NULL,
            license TEXT NOT NULL DEFAULT ''
        );
        CREATE TABLE IF NOT EXISTS employees (
            id              TEXT PRIMARY KEY,
            password        TEXT NOT NULL,
            name            TEXT NOT NULL,
            department      TEXT NOT NULL DEFAULT '',
            facility_id     TEXT NOT NULL DEFAULT '',
            status          TEXT NOT NULL DEFAULT 'active',
            eid_number      TEXT NOT NULL DEFAULT '',
            eid_expiry      TEXT NOT NULL DEFAULT '',
            passport_number TEXT NOT NULL DEFAULT '',
            passport_expiry TEXT NOT NULL DEFAULT '',
            bayanti_number  TEXT NOT NULL DEFAULT '',
            visa_emirate             TEXT NOT NULL DEFAULT '',
            visa_status              TEXT NOT NULL DEFAULT '',
            facility_license_status  TEXT NOT NULL DEFAULT '',
            join_date                TEXT NOT NULL DEFAULT '',
            job_position             TEXT NOT NULL DEFAULT '',
            nationality              TEXT NOT NULL DEFAULT '',
            residence_address        TEXT NOT NULL DEFAULT '',
            ref_label                TEXT NOT NULL DEFAULT 'Bayanti Number'
        );
        CREATE TABLE IF NOT EXISTS employee_custom_fields (
            id          TEXT PRIMARY KEY,
            employee_id TEXT NOT NULL,
            field_name  TEXT NOT NULL,
            field_value TEXT NOT NULL DEFAULT '',
            order_num   INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS employee_documents (
            id            TEXT PRIMARY KEY,
            employee_id   TEXT NOT NULL,
            doc_type      TEXT NOT NULL,
            doc_number    TEXT NOT NULL DEFAULT '',
            issue_date    TEXT NOT NULL DEFAULT '',
            expiry_date   TEXT NOT NULL DEFAULT '',
            notes         TEXT NOT NULL DEFAULT '',
            file_path     TEXT NOT NULL DEFAULT '',
            file_name     TEXT NOT NULL DEFAULT '',
            updated_at    TEXT NOT NULL
        );
        -- Migration: add file columns to existing databases
        CREATE TABLE IF NOT EXISTS leave_requests (
            id            TEXT PRIMARY KEY,
            employee_id   TEXT NOT NULL,
            employee_name TEXT NOT NULL,
            facility_id   TEXT NOT NULL DEFAULT '',
            department    TEXT NOT NULL DEFAULT '',
            leave_type    TEXT NOT NULL,
            start_date    TEXT NOT NULL,
            rejoin_date   TEXT NOT NULL,
            pending_al    TEXT NOT NULL DEFAULT '0',
            remarks       TEXT NOT NULL DEFAULT '',
            status        TEXT NOT NULL DEFAULT 'pending',
            submitted_at  TEXT NOT NULL,
            reviewed_at   TEXT
        );
        CREATE TABLE IF NOT EXISTS onboarding_records (
            id            TEXT PRIMARY KEY,
            employee_id   TEXT NOT NULL,
            start_date    TEXT NOT NULL DEFAULT '',
            probation_end TEXT NOT NULL DEFAULT '',
            target_date   TEXT NOT NULL DEFAULT '',
            status        TEXT NOT NULL DEFAULT 'in_progress',
            notes         TEXT NOT NULL DEFAULT '',
            created_at    TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS onboarding_tasks (
            id           TEXT PRIMARY KEY,
            record_id    TEXT NOT NULL,
            employee_id  TEXT NOT NULL,
            category     TEXT NOT NULL DEFAULT 'General',
            title        TEXT NOT NULL,
            status       TEXT NOT NULL DEFAULT 'pending',
            completed_at TEXT,
            order_num    INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS offboarding_records (
            id              TEXT PRIMARY KEY,
            employee_id     TEXT NOT NULL,
            last_day        TEXT NOT NULL DEFAULT '',
            reason          TEXT NOT NULL DEFAULT 'resignation',
            notice_days     INTEGER NOT NULL DEFAULT 30,
            basic_salary    REAL NOT NULL DEFAULT 0,
            gratuity_amount REAL NOT NULL DEFAULT 0,
            exit_notes      TEXT NOT NULL DEFAULT '',
            status          TEXT NOT NULL DEFAULT 'in_progress',
            created_at      TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS offboarding_tasks (
            id           TEXT PRIMARY KEY,
            record_id    TEXT NOT NULL,
            employee_id  TEXT NOT NULL,
            category     TEXT NOT NULL DEFAULT 'General',
            title        TEXT NOT NULL,
            status       TEXT NOT NULL DEFAULT 'pending',
            completed_at TEXT,
            order_num    INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS payroll_records (
            id             TEXT PRIMARY KEY,
            employee_id    TEXT NOT NULL,
            period         TEXT NOT NULL,
            basic_salary   REAL NOT NULL DEFAULT 0,
            allowances     REAL NOT NULL DEFAULT 0,
            deductions     REAL NOT NULL DEFAULT 0,
            net_salary     REAL NOT NULL DEFAULT 0,
            payment_date   TEXT NOT NULL DEFAULT '',
            status         TEXT NOT NULL DEFAULT 'draft',
            notes          TEXT NOT NULL DEFAULT '',
            created_at     TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS company_documents (
            id           TEXT PRIMARY KEY,
            title        TEXT NOT NULL,
            category     TEXT NOT NULL DEFAULT 'General',
            description  TEXT NOT NULL DEFAULT '',
            file_path    TEXT NOT NULL DEFAULT '',
            file_name    TEXT NOT NULL DEFAULT '',
            file_size    INTEGER NOT NULL DEFAULT 0,
            is_public    INTEGER NOT NULL DEFAULT 1,
            uploaded_at  TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS attendance_records (
            id          TEXT PRIMARY KEY,
            employee_id TEXT NOT NULL,
            date        TEXT NOT NULL,
            check_in    TEXT NOT NULL DEFAULT '',
            check_out   TEXT NOT NULL DEFAULT '',
            status      TEXT NOT NULL DEFAULT 'present',
            notes       TEXT NOT NULL DEFAULT '',
            created_at  TEXT NOT NULL,
            UNIQUE(employee_id, date)
        );
        CREATE TABLE IF NOT EXISTS duty_rotas (
            id          TEXT PRIMARY KEY,
            title       TEXT NOT NULL,
            facility_id TEXT NOT NULL DEFAULT '',
            department  TEXT NOT NULL DEFAULT '',
            start_date  TEXT NOT NULL DEFAULT '',
            end_date    TEXT NOT NULL DEFAULT '',
            notes       TEXT NOT NULL DEFAULT '',
            created_at  TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS duty_rota_shifts (
            id          TEXT PRIMARY KEY,
            rota_id     TEXT NOT NULL,
            employee_id TEXT NOT NULL,
            shift_date  TEXT NOT NULL,
            shift_type  TEXT NOT NULL DEFAULT 'off',
            start_time  TEXT NOT NULL DEFAULT '',
            end_time    TEXT NOT NULL DEFAULT '',
            notes       TEXT NOT NULL DEFAULT '',
            created_at  TEXT NOT NULL,
            UNIQUE(rota_id, employee_id, shift_date)
        );
        CREATE TABLE IF NOT EXISTS driver_schedules (
            id          TEXT PRIMARY KEY,
            title       TEXT NOT NULL,
            facility_id TEXT NOT NULL DEFAULT '',
            start_date  TEXT NOT NULL DEFAULT '',
            end_date    TEXT NOT NULL DEFAULT '',
            notes       TEXT NOT NULL DEFAULT '',
            created_at  TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS driver_shifts (
            id               TEXT PRIMARY KEY,
            schedule_id      TEXT NOT NULL,
            employee_id      TEXT NOT NULL,
            shift_date       TEXT NOT NULL,
            shift_type       TEXT NOT NULL DEFAULT 'off',
            start_time       TEXT NOT NULL DEFAULT '',
            end_time         TEXT NOT NULL DEFAULT '',
            pickup_location  TEXT NOT NULL DEFAULT '',
            drop_location    TEXT NOT NULL DEFAULT '',
            vehicle          TEXT NOT NULL DEFAULT '',
            notes            TEXT NOT NULL DEFAULT '',
            created_at       TEXT NOT NULL,
            UNIQUE(schedule_id, employee_id, shift_date)
        );
    ");
    // Migrations for existing databases
    try { $db->exec("ALTER TABLE leave_requests ADD COLUMN department TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employee_documents ADD COLUMN file_path TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employee_documents ADD COLUMN file_name TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employees ADD COLUMN facility_license_status TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employees ADD COLUMN phone TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employees ADD COLUMN job_position TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employees ADD COLUMN nationality TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employees ADD COLUMN residence_address TEXT NOT NULL DEFAULT ''"); } catch (\Throwable $e) {}
    try { $db->exec("ALTER TABLE employees ADD COLUMN ref_label TEXT NOT NULL DEFAULT 'Bayanti Number'"); } catch (\Throwable $e) {}
    seedDB($db);
}

function seedDB(PDO $db): void {
    // Ensure key exists first (INSERT OR IGNORE won't touch existing rows)
    $db->exec("INSERT OR IGNORE INTO settings VALUES ('admin_pass','')");
    // If the password is still empty (never set up), apply the default demo password
    $db->exec("UPDATE settings SET value='admin123' WHERE key='admin_pass' AND value=''");

    // Demo facility
    $db->exec("INSERT OR IGNORE INTO facilities (id,name,license) VALUES ('FAC_DEMO','Main Clinic','LIC-DEMO-001')");

    // Demo employee — employee login: ID = DEMO001, Password = demo123
    $db->prepare(
        "INSERT OR IGNORE INTO employees
         (id,password,name,department,facility_id,status,
          eid_number,eid_expiry,passport_number,passport_expiry,
          bayanti_number,visa_emirate,visa_status,facility_license_status,
          join_date,phone,job_position,nationality,residence_address,ref_label)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
    )->execute([
        'DEMO001','demo123','Demo Employee','General','FAC_DEMO','active',
        '','','','',
        '','','','',
        date('Y-m-d'),'','Staff','','','Bayanti Number',
    ]);
}

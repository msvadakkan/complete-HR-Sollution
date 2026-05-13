<?php
/* hr-portal/public/api/index.php — REST-style API over SQLite */
require_once __DIR__ . '/../../src/db.php';
session_start();
header('Content-Type: application/json; charset=utf-8');

/* ── Helpers ──────────────────────────────────────────────────── */
function ok(array $extra = []): void {
    echo json_encode(['ok' => true] + $extra, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
function auth(string $role = ''): array {
    $u = $_SESSION['user'] ?? null;
    if (!$u) fail('Not authenticated.', 401);
    if ($role && $u['role'] !== $role) fail('Forbidden.', 403);
    return $u;
}
function uid(string $pfx): string {
    return $pfx . strtoupper(base_convert((int)(microtime(true) * 1000), 10, 36))
                . strtoupper(substr(uniqid('', true), -4));
}
function str(string $k, $val = ''): string {
    return trim((string)($k ? ($GLOBALS['body'][$k] ?? $val) : $val));
}

$body   = (array)(json_decode(file_get_contents('php://input'), true) ?? []);
$action = $_GET['action'] ?? $body['action'] ?? '';
$db     = getDB();

switch ($action):

/* ── First-run Setup ──────────────────────────────────────────── */
case 'needs_setup':
    $pass = $db->query("SELECT value FROM settings WHERE key='admin_pass'")->fetchColumn();
    ok(['needs_setup' => ($pass === false || $pass === '')]);

case 'initial_setup':
    $pass = $db->query("SELECT value FROM settings WHERE key='admin_pass'")->fetchColumn();
    if ($pass !== false && $pass !== '') fail('Setup already completed.', 403);
    $pw = trim($body['password'] ?? '');
    if (strlen($pw) < 6) fail('Password must be at least 6 characters.');
    $db->prepare("UPDATE settings SET value=? WHERE key='admin_pass'")->execute([$pw]);
    ok();

/* ── Session & Auth ───────────────────────────────────────────── */
case 'session':
    ok(['session' => $_SESSION['user'] ?? null]);

case 'login_employee':
    $id = strtoupper(trim($body['id'] ?? ''));
    $pw = $body['password'] ?? '';
    if (!$id || !$pw) fail('ID and password required.');
    $s = $db->prepare("SELECT * FROM employees WHERE id = ? AND password = ?");
    $s->execute([$id, $pw]);
    $emp = $s->fetch();
    if (!$emp)                        fail('Incorrect Employee ID or password.');
    if ($emp['status'] === 'resigned') fail('This account is inactive. Contact HR.');
    $_SESSION['user'] = ['role' => 'employee', 'id' => $emp['id'], 'name' => $emp['name']];
    ok(['session' => $_SESSION['user']]);

case 'login_admin':
    $pw = $body['password'] ?? '';
    if (!$pw) fail('Password required.');
    $saved = $db->query("SELECT value FROM settings WHERE key='admin_pass'")->fetchColumn();
    if ($pw !== $saved) fail('Incorrect password.');
    $_SESSION['user'] = ['role' => 'admin', 'name' => 'Administrator'];
    ok(['session' => $_SESSION['user']]);

case 'logout':
    session_destroy();
    ok();

case 'change_admin_pass':
    auth('admin');
    $pw = trim($body['password'] ?? '');
    if (strlen($pw) < 4) fail('Password must be at least 4 characters.');
    $db->prepare("UPDATE settings SET value=? WHERE key='admin_pass'")->execute([$pw]);
    ok();

/* ── Facilities ───────────────────────────────────────────────── */
case 'get_facilities':
    auth();
    ok(['data' => $db->query("SELECT * FROM facilities ORDER BY name")->fetchAll()]);

case 'add_facility':
    auth('admin');
    $name = trim($body['name'] ?? '');
    $lic  = trim($body['license'] ?? '');
    if (!$name || !$lic) fail('Name and license number are required.');
    $id = uid('FAC');
    $db->prepare("INSERT INTO facilities VALUES (?,?,?)")->execute([$id, $name, $lic]);
    ok(['id' => $id]);

case 'update_facility':
    auth('admin');
    $id   = $body['id'] ?? '';
    $name = trim($body['name'] ?? '');
    $lic  = trim($body['license'] ?? '');
    if (!$id || !$name || !$lic) fail('Missing fields.');
    $db->prepare("UPDATE facilities SET name=?, license=? WHERE id=?")->execute([$name, $lic, $id]);
    ok();

case 'delete_facility':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Facility ID required.');
    $db->prepare("DELETE FROM facilities WHERE id=?")->execute([$id]);
    ok();

/* ── Employees ────────────────────────────────────────────────── */
case 'get_employees':
    auth('admin');
    ok(['data' => $db->query("SELECT * FROM employees ORDER BY name")->fetchAll()]);

case 'get_me':
    $u = auth('employee');
    $s = $db->prepare("SELECT * FROM employees WHERE id=?");
    $s->execute([$u['id']]);
    $emp = $s->fetch();
    if (!$emp) fail('Employee not found.', 404);
    ok(['data' => $emp]);

case 'add_employee':
    auth('admin');
    $name = trim($body['name'] ?? '');
    $pw   = trim($body['password'] ?? '');
    if (!$name || !$pw) fail('Name and password are required.');
    $customId = strtoupper(trim($body['employee_id'] ?? ''));
    if (!$customId) fail('Employee ID is required.');
    if (!preg_match('/^[A-Z0-9_-]{2,20}$/', $customId)) fail('Employee ID must be 2–20 characters: letters, numbers, hyphens, underscores.');
    $exists = $db->prepare("SELECT 1 FROM employees WHERE id = ?");
    $exists->execute([$customId]);
    if ($exists->fetch()) fail('Employee ID "' . $customId . '" is already taken. Choose a different ID.');
    $id = $customId;
    $db->prepare("INSERT INTO employees (id,password,name,department,facility_id,status,eid_number,eid_expiry,passport_number,passport_expiry,bayanti_number,visa_emirate,visa_status,facility_license_status,join_date,phone,job_position,nationality,residence_address,ref_label) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([
        $id, $pw, $name,
        trim($body['department'] ?? ''),     trim($body['facility_id'] ?? ''),
        'active',
        trim($body['eid_number'] ?? ''),     trim($body['eid_expiry'] ?? ''),
        trim($body['passport_number'] ?? ''),trim($body['passport_expiry'] ?? ''),
        trim($body['bayanti_number'] ?? ''), trim($body['visa_emirate'] ?? ''),
        trim($body['visa_status'] ?? ''),    trim($body['facility_license_status'] ?? ''),
        trim($body['join_date'] ?? date('Y-m-d')),
        trim($body['phone'] ?? ''),
        trim($body['job_position'] ?? ''),
        trim($body['nationality'] ?? ''),
        trim($body['residence_address'] ?? ''),
        trim($body['ref_label'] ?? 'Bayanti Number'),
    ]);
    ok(['id' => $id]);

case 'update_employee':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Employee ID required.');
    $db->prepare("UPDATE employees SET password=?,name=?,department=?,facility_id=?,
        eid_number=?,eid_expiry=?,passport_number=?,passport_expiry=?,
        bayanti_number=?,visa_emirate=?,visa_status=?,facility_license_status=?,join_date=?,phone=?,
        job_position=?,nationality=?,residence_address=?,ref_label=? WHERE id=?")->execute([
        trim($body['password'] ?? ''),       trim($body['name'] ?? ''),
        trim($body['department'] ?? ''),     trim($body['facility_id'] ?? ''),
        trim($body['eid_number'] ?? ''),     trim($body['eid_expiry'] ?? ''),
        trim($body['passport_number'] ?? ''),trim($body['passport_expiry'] ?? ''),
        trim($body['bayanti_number'] ?? ''), trim($body['visa_emirate'] ?? ''),
        trim($body['visa_status'] ?? ''),    trim($body['facility_license_status'] ?? ''),
        trim($body['join_date'] ?? ''),      trim($body['phone'] ?? ''),
        trim($body['job_position'] ?? ''),
        trim($body['nationality'] ?? ''),
        trim($body['residence_address'] ?? ''),
        trim($body['ref_label'] ?? 'Bayanti Number'),
        $id,
    ]);
    ok();

case 'delete_employee':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Employee ID required.');
    $db->prepare("DELETE FROM employees WHERE id=?")->execute([$id]);
    ok();

case 'resign_employee':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Employee ID required.');
    $db->prepare("UPDATE employees SET status='resigned' WHERE id=?")->execute([$id]);
    ok();

/* ── Employee Custom Fields ───────────────────────────────────── */
case 'get_custom_fields':
    auth('admin');
    $empId = $body['employee_id'] ?? $_GET['employee_id'] ?? '';
    if (!$empId) fail('Employee ID required.');
    $s = $db->prepare("SELECT * FROM employee_custom_fields WHERE employee_id=? ORDER BY order_num, id");
    $s->execute([$empId]);
    ok(['data' => $s->fetchAll()]);

case 'replace_custom_fields':
    auth('admin');
    $empId  = trim($body['employee_id'] ?? '');
    $fields = $body['fields'] ?? [];
    if (!$empId) fail('Employee ID required.');
    $db->prepare("DELETE FROM employee_custom_fields WHERE employee_id=?")->execute([$empId]);
    $ins = $db->prepare("INSERT INTO employee_custom_fields (id,employee_id,field_name,field_value,order_num) VALUES (?,?,?,?,?)");
    foreach (array_values($fields) as $i => $f) {
        $fname = trim($f['name'] ?? '');
        if (!$fname) continue;
        $ins->execute([uid('CF'), $empId, $fname, trim($f['value'] ?? ''), $i]);
    }
    ok();

/* ── Employee Documents ───────────────────────────────────────── */
case 'get_documents':
    auth('admin');
    $empId = $body['employee_id'] ?? $_GET['employee_id'] ?? '';
    if (!$empId) fail('Employee ID required.');
    $s = $db->prepare("SELECT * FROM employee_documents WHERE employee_id=? ORDER BY doc_type");
    $s->execute([$empId]);
    ok(['data' => $s->fetchAll()]);

case 'save_document':
    auth('admin');
    $empId   = trim($body['employee_id'] ?? '');
    $docType = trim($body['doc_type'] ?? '');
    if (!$empId || !$docType) fail('Employee ID and document type are required.');
    $existing = $db->prepare("SELECT id FROM employee_documents WHERE employee_id=? AND doc_type=?");
    $existing->execute([$empId, $docType]);
    $row = $existing->fetch();
    $now = date(DATE_ATOM);
    if ($row) {
        $db->prepare("UPDATE employee_documents SET doc_number=?,issue_date=?,expiry_date=?,notes=?,updated_at=? WHERE id=?")->execute([
            trim($body['doc_number'] ?? ''),
            trim($body['issue_date'] ?? ''),
            trim($body['expiry_date'] ?? ''),
            trim($body['notes'] ?? ''),
            $now, $row['id'],
        ]);
        ok(['id' => $row['id']]);
    } else {
        $docId = uid('DOC');
        $db->prepare("INSERT INTO employee_documents (id,employee_id,doc_type,doc_number,issue_date,expiry_date,notes,file_path,file_name,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)")->execute([
            $docId, $empId, $docType,
            trim($body['doc_number'] ?? ''),
            trim($body['issue_date'] ?? ''),
            trim($body['expiry_date'] ?? ''),
            trim($body['notes'] ?? ''),
            '', '', $now,
        ]);
        ok(['id' => $docId]);
    }

case 'upload_document':
    auth('admin');
    $docId = trim($_POST['doc_id'] ?? '');
    if (!$docId) fail('Document ID required.');
    $doc = $db->prepare("SELECT * FROM employee_documents WHERE id=?");
    $doc->execute([$docId]);
    $doc = $doc->fetch();
    if (!$doc) fail('Document not found.', 404);
    if (empty($_FILES['file']['tmp_name'])) fail('No file uploaded.');
    $file = $_FILES['file'];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf','jpg','jpeg','png','doc','docx'];
    if (!in_array($ext, $allowed)) fail('Allowed file types: ' . implode(', ', $allowed));
    if ($file['size'] > 10 * 1024 * 1024) fail('File must be under 10 MB.');
    $uploadDir = __DIR__ . '/../../data/uploads/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
    // Remove old file if exists
    if ($doc['file_path'] && file_exists(__DIR__ . '/../../' . $doc['file_path'])) {
        @unlink(__DIR__ . '/../../' . $doc['file_path']);
    }
    $newName  = $docId . '_' . time() . '.' . $ext;
    $destPath = $uploadDir . $newName;
    if (!move_uploaded_file($file['tmp_name'], $destPath)) fail('Failed to save file.');
    $relPath = 'data/uploads/' . $newName;
    $db->prepare("UPDATE employee_documents SET file_path=?,file_name=?,updated_at=? WHERE id=?")->execute([$relPath, $file['name'], date(DATE_ATOM), $docId]);
    ok(['file_path' => $relPath, 'file_name' => $file['name']]);

case 'delete_document_file':
    auth('admin');
    $docId = trim($body['doc_id'] ?? '');
    if (!$docId) fail('Document ID required.');
    $doc = $db->prepare("SELECT file_path FROM employee_documents WHERE id=?");
    $doc->execute([$docId]);
    $doc = $doc->fetch();
    if ($doc && $doc['file_path'] && file_exists(__DIR__ . '/../../' . $doc['file_path'])) {
        @unlink(__DIR__ . '/../../' . $doc['file_path']);
    }
    $db->prepare("UPDATE employee_documents SET file_path='',file_name='' WHERE id=?")->execute([$docId]);
    ok();

case 'delete_document':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Document ID required.');
    $doc = $db->prepare("SELECT file_path FROM employee_documents WHERE id=?");
    $doc->execute([$id]);
    $doc = $doc->fetch();
    if ($doc && $doc['file_path'] && file_exists(__DIR__ . '/../../' . $doc['file_path'])) {
        @unlink(__DIR__ . '/../../' . $doc['file_path']);
    }
    $db->prepare("DELETE FROM employee_documents WHERE id=?")->execute([$id]);
    ok();

/* ── Bulk Import ──────────────────────────────────────────────── */
case 'bulk_import_employees':
    auth('admin');
    $rows = $body['rows'] ?? [];
    if (!is_array($rows) || !count($rows)) fail('No data rows provided.');
    $inserted = 0; $skipped = 0; $errors = [];
    $ins = $db->prepare("INSERT OR IGNORE INTO employees (id,password,name,department,facility_id,status,eid_number,eid_expiry,passport_number,passport_expiry,bayanti_number,visa_emirate,visa_status,facility_license_status,join_date) VALUES (?,?,?,?,?,'active',?,?,?,?,?,?,?,?,?)");
    foreach ($rows as $i => $r) {
        $cid = strtoupper(trim($r['employee_id'] ?? ''));
        $nm  = trim($r['name'] ?? '');
        $pw  = trim($r['password'] ?? '');
        if (!$cid || !$nm || !$pw) { $errors[] = "Row ".($i+1).": Employee ID, Name and Password are required."; $skipped++; continue; }
        if (!preg_match('/^[A-Z0-9_-]{2,20}$/', $cid)) { $errors[] = "Row ".($i+1).": Invalid Employee ID format '{$cid}'."; $skipped++; continue; }
        $result = $ins->execute([$cid, $pw, $nm,
            trim($r['department'] ?? ''),        trim($r['facility_id'] ?? ''),
            trim($r['eid_number'] ?? ''),        trim($r['eid_expiry'] ?? ''),
            trim($r['passport_number'] ?? ''),   trim($r['passport_expiry'] ?? ''),
            trim($r['bayanti_number'] ?? ''),    trim($r['visa_emirate'] ?? ''),
            trim($r['visa_status'] ?? ''),       trim($r['facility_license_status'] ?? ''),
            trim($r['join_date'] ?? date('Y-m-d')),
        ]);
        if ($ins->rowCount() > 0) $inserted++; else { $skipped++; $errors[] = "Row ".($i+1).": Employee ID '{$cid}' already exists."; }
    }
    ok(compact('inserted','skipped','errors'));

/* ── Bulk Import Facilities ───────────────────────────────────── */
case 'bulk_import_facilities':
    auth('admin');
    $rows = $body['rows'] ?? [];
    if (!is_array($rows) || !count($rows)) fail('No data rows provided.');
    $inserted = 0; $skipped = 0; $errors = [];
    foreach ($rows as $i => $r) {
        $name = trim($r['name'] ?? '');
        $lic  = trim($r['license'] ?? $r['license_number'] ?? '');
        if (!$name || !$lic) {
            $errors[] = "Row ".($i+1).": Name and License are required.";
            $skipped++; continue;
        }
        $exists = $db->prepare("SELECT 1 FROM facilities WHERE name = ?");
        $exists->execute([$name]);
        if ($exists->fetch()) {
            $errors[] = "Row ".($i+1).": Facility \"{$name}\" already exists.";
            $skipped++; continue;
        }
        $id = uid('FAC');
        $db->prepare("INSERT INTO facilities (id,name,license) VALUES (?,?,?)")->execute([$id, $name, $lic]);
        $inserted++;
    }
    ok(compact('inserted','skipped','errors'));

/* ── Leave Requests ───────────────────────────────────────────── */
case 'get_leaves':
    $u = auth();
    if ($u['role'] === 'employee') {
        $s = $db->prepare("SELECT * FROM leave_requests WHERE employee_id=? ORDER BY submitted_at DESC");
        $s->execute([$u['id']]);
    } else {
        $empId = $body['employee_id'] ?? $_GET['employee_id'] ?? null;
        if ($empId) {
            $s = $db->prepare("SELECT * FROM leave_requests WHERE employee_id=? ORDER BY submitted_at DESC");
            $s->execute([$empId]);
        } else {
            $s = $db->query("SELECT * FROM leave_requests ORDER BY submitted_at DESC");
        }
    }
    ok(['data' => $s->fetchAll()]);

case 'add_leave':
    $u     = auth('employee');
    $ltype  = trim($body['leave_type'] ?? '');
    $start  = trim($body['start_date'] ?? '');
    $rejoin = trim($body['rejoin_date'] ?? '');
    if (!$ltype || !$start || !$rejoin) fail('Leave type, start date and rejoin date are required.');
    $empRow = $db->prepare("SELECT name, facility_id, department FROM employees WHERE id=?");
    $empRow->execute([$u['id']]);
    $empRow = $empRow->fetch();
    if (!$empRow) fail('Employee not found.', 404);
    $id = uid('LV');
    $db->prepare("INSERT INTO leave_requests (id,employee_id,employee_name,facility_id,department,leave_type,start_date,rejoin_date,pending_al,remarks,status,submitted_at,reviewed_at) VALUES (?,?,?,?,?,?,?,?,?,?,'pending',?,NULL)")->execute([
        $id, $u['id'], $empRow['name'], $empRow['facility_id'], $empRow['department'],
        $ltype, $start, $rejoin,
        trim($body['pending_al'] ?? '0'),
        trim($body['remarks'] ?? ''),
        date(DATE_ATOM),
    ]);
    ok(['id' => $id]);

case 'approve_leave':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Leave request ID required.');
    $db->prepare("UPDATE leave_requests SET status='approved', reviewed_at=? WHERE id=?")->execute([date(DATE_ATOM), $id]);
    ok();

case 'decline_leave':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Leave request ID required.');
    $db->prepare("UPDATE leave_requests SET status='declined', reviewed_at=? WHERE id=?")->execute([date(DATE_ATOM), $id]);
    ok();

/* ── Expiry Notifications ─────────────────────────────────────── */
case 'get_expiring_docs':
    auth('admin');
    $days   = max(1, (int)($body['days'] ?? $_GET['days'] ?? 90));
    $cutoff = (new DateTime())->modify("+{$days} days")->format('Y-m-d');
    $today  = date('Y-m-d');

    $stmt = $db->prepare("
        SELECT e.*, f.name AS facility_name
        FROM employees e
        LEFT JOIN facilities f ON e.facility_id = f.id
        WHERE e.status = 'active'
          AND (
               (e.eid_expiry      != '' AND e.eid_expiry      <= :c)
            OR (e.passport_expiry != '' AND e.passport_expiry <= :c)
          )
    ");
    $stmt->execute([':c' => $cutoff]);
    $rows = $stmt->fetchAll();

    $result = [];
    foreach ($rows as $emp) {
        foreach ([['Emirates ID', $emp['eid_expiry']], ['Passport', $emp['passport_expiry']]] as [$type, $expiry]) {
            if (!$expiry || $expiry > $cutoff) continue;
            $di   = (new DateTime($today))->diff(new DateTime($expiry));
            $diff = $di->invert ? -$di->days : $di->days;
            $result[] = [
                'emp'      => $emp,
                'facName'  => $emp['facility_name'] ?? '—',
                'type'     => $type,
                'expiry'   => $expiry,
                'diffDays' => $diff,
            ];
        }
    }
    usort($result, fn($a, $b) => $a['diffDays'] - $b['diffDays']);
    ok(['data' => $result]);

/* ── Stats (dashboard summary) ───────────────────────────────── */
case 'get_stats':
    auth('admin');
    $total    = (int)$db->query("SELECT COUNT(*) FROM employees")->fetchColumn();
    $active   = (int)$db->query("SELECT COUNT(*) FROM employees WHERE status='active'")->fetchColumn();
    $resigned = (int)$db->query("SELECT COUNT(*) FROM employees WHERE status='resigned'")->fetchColumn();
    $facs     = (int)$db->query("SELECT COUNT(*) FROM facilities")->fetchColumn();
    $pending  = (int)$db->query("SELECT COUNT(*) FROM leave_requests WHERE status='pending'")->fetchColumn();
    $approved = (int)$db->query("SELECT COUNT(*) FROM leave_requests WHERE status='approved'")->fetchColumn();
    $declined = (int)$db->query("SELECT COUNT(*) FROM leave_requests WHERE status='declined'")->fetchColumn();
    $total_lv = (int)$db->query("SELECT COUNT(*) FROM leave_requests")->fetchColumn();
    ok(compact('total','active','resigned','facs','pending','approved','declined','total_lv'));

/* ── Onboarding ───────────────────────────────────────────────── */
case 'get_onboardings':
    $u = auth();
    if ($u['role'] === 'employee') {
        $s = $db->prepare("SELECT o.*, e.name AS employee_name, e.department, e.facility_id, e.join_date,
            COALESCE(SUM(CASE WHEN t.status='done' THEN 1 ELSE 0 END),0) AS done_tasks,
            COALESCE(COUNT(t.id),0) AS total_tasks
            FROM onboarding_records o
            JOIN employees e ON o.employee_id = e.id
            LEFT JOIN onboarding_tasks t ON t.record_id = o.id
            WHERE o.employee_id = ? GROUP BY o.id ORDER BY o.created_at DESC");
        $s->execute([$u['id']]);
    } else {
        $s = $db->query("SELECT o.*, e.name AS employee_name, e.department, e.facility_id, e.join_date,
            COALESCE(SUM(CASE WHEN t.status='done' THEN 1 ELSE 0 END),0) AS done_tasks,
            COALESCE(COUNT(t.id),0) AS total_tasks
            FROM onboarding_records o
            JOIN employees e ON o.employee_id = e.id
            LEFT JOIN onboarding_tasks t ON t.record_id = o.id
            GROUP BY o.id ORDER BY o.created_at DESC");
    }
    ok(['data' => $s->fetchAll()]);

case 'create_onboarding':
    auth('admin');
    $empId = trim($body['employee_id'] ?? '');
    if (!$empId) fail('Employee ID required.');
    $empRow = $db->prepare("SELECT id FROM employees WHERE id=?");
    $empRow->execute([$empId]);
    if (!$empRow->fetch()) fail('Employee not found.', 404);
    $id = uid('OBD');
    $db->prepare("INSERT INTO onboarding_records (id,employee_id,start_date,probation_end,target_date,status,notes,created_at) VALUES (?,?,?,?,'',  'in_progress',?,?)")->execute([
        $id, $empId,
        trim($body['start_date'] ?? date('Y-m-d')),
        trim($body['probation_end'] ?? ''),
        trim($body['notes'] ?? ''),
        date(DATE_ATOM),
    ]);
    $tasks = [
        ['Documents',    'Submit original Emirates ID (or confirm EID application)'],
        ['Documents',    'Submit passport copy with valid visa'],
        ['Documents',    'Submit Bayanti / GDRFA number'],
        ['Documents',    'Submit bank account details (WPS-enabled)'],
        ['Documents',    'Sign employment contract (Arabic & English)'],
        ['HR Admin',     'MOHRE registration / labour card application submitted'],
        ['HR Admin',     'Employee enrolled in Wage Protection System (WPS)'],
        ['HR Admin',     'Probation period dates acknowledged (max 6 months, UAE Art. 9)'],
        ['HR Admin',     'Emirates ID number entered in HR system'],
        ['HR Admin',     'Employment visa stamped / entry permit issued'],
        ['Health',       'Medical fitness certificate obtained'],
        ['Health',       'Medical insurance card issued (mandatory UAE)'],
        ['Health',       'DHA / HAAD registration (if healthcare sector)'],
        ['IT & Access',  'Company email account created'],
        ['IT & Access',  'Required system / software access granted'],
        ['IT & Access',  'Access card / building entry issued'],
        ['Orientation',  'Welcome meeting with HR completed'],
        ['Orientation',  'Company facilities tour conducted'],
        ['Orientation',  'Introduction to team and line manager'],
        ['Orientation',  'Company policies and employee handbook reviewed'],
        ['Orientation',  'UAE Labour Law rights and obligations briefed'],
        ['Training',     'Orientation training session completed'],
        ['Training',     'Job-specific training scheduled'],
        ['Training',     'Safety and compliance training completed'],
    ];
    $ins = $db->prepare("INSERT INTO onboarding_tasks (id,record_id,employee_id,category,title,status,completed_at,order_num) VALUES (?,?,?,?,?,'pending',NULL,?)");
    foreach ($tasks as $i => [$cat, $title]) {
        $ins->execute([uid('OBT'), $id, $empId, $cat, $title, $i]);
    }
    ok(['id' => $id]);

case 'update_onboarding':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Onboarding record ID required.');
    $db->prepare("UPDATE onboarding_records SET start_date=?,probation_end=?,target_date=?,status=?,notes=? WHERE id=?")->execute([
        trim($body['start_date'] ?? ''),
        trim($body['probation_end'] ?? ''),
        trim($body['target_date'] ?? ''),
        trim($body['status'] ?? 'in_progress'),
        trim($body['notes'] ?? ''),
        $id,
    ]);
    ok();

case 'delete_onboarding':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Onboarding record ID required.');
    $db->prepare("DELETE FROM onboarding_tasks WHERE record_id=?")->execute([$id]);
    $db->prepare("DELETE FROM onboarding_records WHERE id=?")->execute([$id]);
    ok();

case 'get_onboarding_tasks':
    auth();
    $recId = $body['record_id'] ?? $_GET['record_id'] ?? '';
    if (!$recId) fail('Record ID required.');
    $s = $db->prepare("SELECT * FROM onboarding_tasks WHERE record_id=? ORDER BY category, order_num");
    $s->execute([$recId]);
    ok(['data' => $s->fetchAll()]);

case 'toggle_onboarding_task':
    auth('admin');
    $taskId = $body['id'] ?? '';
    $done   = (bool)($body['done'] ?? false);
    if (!$taskId) fail('Task ID required.');
    $db->prepare("UPDATE onboarding_tasks SET status=?,completed_at=? WHERE id=?")->execute([
        $done ? 'done' : 'pending',
        $done ? date(DATE_ATOM) : null,
        $taskId,
    ]);
    ok();

case 'add_onboarding_task':
    auth('admin');
    $recId = trim($body['record_id'] ?? '');
    $title = trim($body['title'] ?? '');
    $empId = trim($body['employee_id'] ?? '');
    if (!$recId || !$title || !$empId) fail('Record ID, employee ID and title are required.');
    $maxOrd = $db->prepare("SELECT COALESCE(MAX(order_num),0) FROM onboarding_tasks WHERE record_id=?");
    $maxOrd->execute([$recId]);
    $ord = (int)$maxOrd->fetchColumn() + 1;
    $tid = uid('OBT');
    $db->prepare("INSERT INTO onboarding_tasks (id,record_id,employee_id,category,title,status,completed_at,order_num) VALUES (?,?,?,?,?,'pending',NULL,?)")->execute([
        $tid, $recId, $empId,
        trim($body['category'] ?? 'General'),
        $title, $ord,
    ]);
    ok(['id' => $tid]);

case 'delete_onboarding_task':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Task ID required.');
    $db->prepare("DELETE FROM onboarding_tasks WHERE id=?")->execute([$id]);
    ok();

/* ── Offboarding ──────────────────────────────────────────────── */
case 'get_offboardings':
    auth('admin');
    $s = $db->query("SELECT o.*, e.name AS employee_name, e.department, e.facility_id, e.join_date,
        COALESCE(SUM(CASE WHEN t.status='done' THEN 1 ELSE 0 END),0) AS done_tasks,
        COALESCE(COUNT(t.id),0) AS total_tasks
        FROM offboarding_records o
        JOIN employees e ON o.employee_id = e.id
        LEFT JOIN offboarding_tasks t ON t.record_id = o.id
        GROUP BY o.id ORDER BY o.created_at DESC");
    ok(['data' => $s->fetchAll()]);

case 'create_offboarding':
    auth('admin');
    $empId = trim($body['employee_id'] ?? '');
    if (!$empId) fail('Employee ID required.');
    $empRow = $db->prepare("SELECT id FROM employees WHERE id=?");
    $empRow->execute([$empId]);
    if (!$empRow->fetch()) fail('Employee not found.', 404);
    $id = uid('OFB');
    $db->prepare("INSERT INTO offboarding_records (id,employee_id,last_day,reason,notice_days,basic_salary,gratuity_amount,exit_notes,status,created_at) VALUES (?,?,?,?,?,?,?,'','in_progress',?)")->execute([
        $id, $empId,
        trim($body['last_day'] ?? ''),
        trim($body['reason'] ?? 'resignation'),
        (int)($body['notice_days'] ?? 30),
        (float)($body['basic_salary'] ?? 0),
        (float)($body['gratuity_amount'] ?? 0),
        date(DATE_ATOM),
    ]);
    $tasks = [
        ['Legal & HR',   'Resignation / termination letter formally accepted'],
        ['Legal & HR',   'Notice period confirmed (minimum 30 days per UAE Art. 43)'],
        ['Legal & HR',   'End-of-service gratuity calculated (UAE Federal Decree-Law 33/2021)'],
        ['Legal & HR',   'Knowledge transfer and handover document completed'],
        ['Legal & HR',   'Exit interview conducted'],
        ['Finance',      'Final salary processed via WPS (within 14 days of last day)'],
        ['Finance',      'Pending expense claims settled'],
        ['Finance',      'End-of-service gratuity disbursed'],
        ['Finance',      'All outstanding loans / advances deducted'],
        ['IT & Systems', 'Company email account deactivated'],
        ['IT & Systems', 'All system access and credentials revoked'],
        ['IT & Systems', 'Company data retrieved / accounts transferred'],
        ['Assets',       'Laptop / workstation returned and verified'],
        ['Assets',       'Access card and building keys returned'],
        ['Assets',       'Company mobile phone / SIM returned'],
        ['Assets',       'All company property cleared'],
        ['Visa & MOHRE', 'Employment visa cancellation initiated'],
        ['Visa & MOHRE', 'Labour card cancellation submitted to MOHRE'],
        ['Visa & MOHRE', 'MOHRE deregistration completed'],
        ['Visa & MOHRE', 'Grace period notification given (30 days to change status)'],
        ['Visa & MOHRE', 'Airline ticket provided (if contractually obligated)'],
        ['Documents',    'NOC / experience letter issued'],
        ['Documents',    'Final settlement letter / service certificate prepared'],
        ['Documents',    'Emirates ID deregistered from company records'],
        ['Health',       'Medical insurance cancelled with insurer'],
        ['Health',       'Medical insurance card returned'],
    ];
    $ins = $db->prepare("INSERT INTO offboarding_tasks (id,record_id,employee_id,category,title,status,completed_at,order_num) VALUES (?,?,?,?,?,'pending',NULL,?)");
    foreach ($tasks as $i => [$cat, $title]) {
        $ins->execute([uid('OFT'), $id, $empId, $cat, $title, $i]);
    }
    ok(['id' => $id]);

case 'update_offboarding':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Offboarding record ID required.');
    $db->prepare("UPDATE offboarding_records SET last_day=?,reason=?,notice_days=?,basic_salary=?,gratuity_amount=?,exit_notes=?,status=? WHERE id=?")->execute([
        trim($body['last_day'] ?? ''),
        trim($body['reason'] ?? 'resignation'),
        (int)($body['notice_days'] ?? 30),
        (float)($body['basic_salary'] ?? 0),
        (float)($body['gratuity_amount'] ?? 0),
        trim($body['exit_notes'] ?? ''),
        trim($body['status'] ?? 'in_progress'),
        $id,
    ]);
    ok();

case 'delete_offboarding':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Offboarding record ID required.');
    $db->prepare("DELETE FROM offboarding_tasks WHERE record_id=?")->execute([$id]);
    $db->prepare("DELETE FROM offboarding_records WHERE id=?")->execute([$id]);
    ok();

case 'get_offboarding_tasks':
    auth('admin');
    $recId = $body['record_id'] ?? $_GET['record_id'] ?? '';
    if (!$recId) fail('Record ID required.');
    $s = $db->prepare("SELECT * FROM offboarding_tasks WHERE record_id=? ORDER BY category, order_num");
    $s->execute([$recId]);
    ok(['data' => $s->fetchAll()]);

case 'toggle_offboarding_task':
    auth('admin');
    $taskId = $body['id'] ?? '';
    $done   = (bool)($body['done'] ?? false);
    if (!$taskId) fail('Task ID required.');
    $db->prepare("UPDATE offboarding_tasks SET status=?,completed_at=? WHERE id=?")->execute([
        $done ? 'done' : 'pending',
        $done ? date(DATE_ATOM) : null,
        $taskId,
    ]);
    ok();

case 'add_offboarding_task':
    auth('admin');
    $recId = trim($body['record_id'] ?? '');
    $title = trim($body['title'] ?? '');
    $empId = trim($body['employee_id'] ?? '');
    if (!$recId || !$title || !$empId) fail('Record ID, employee ID and title are required.');
    $maxOrd = $db->prepare("SELECT COALESCE(MAX(order_num),0) FROM offboarding_tasks WHERE record_id=?");
    $maxOrd->execute([$recId]);
    $ord = (int)$maxOrd->fetchColumn() + 1;
    $tid = uid('OFT');
    $db->prepare("INSERT INTO offboarding_tasks (id,record_id,employee_id,category,title,status,completed_at,order_num) VALUES (?,?,?,?,?,'pending',NULL,?)")->execute([
        $tid, $recId, $empId,
        trim($body['category'] ?? 'General'),
        $title, $ord,
    ]);
    ok(['id' => $tid]);

case 'delete_offboarding_task':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Task ID required.');
    $db->prepare("DELETE FROM offboarding_tasks WHERE id=?")->execute([$id]);
    ok();

/* ── Payroll ──────────────────────────────────────────────────── */
case 'get_payroll':
    $u = auth();
    if ($u['role'] === 'employee') {
        $s = $db->prepare("SELECT p.*, e.name AS employee_name, e.department, e.facility_id
            FROM payroll_records p JOIN employees e ON p.employee_id = e.id
            WHERE p.employee_id = ? AND p.status = 'paid' ORDER BY p.period DESC");
        $s->execute([$u['id']]);
    } else {
        $empId = $body['employee_id'] ?? $_GET['employee_id'] ?? null;
        if ($empId) {
            $s = $db->prepare("SELECT p.*, e.name AS employee_name, e.department, e.facility_id
                FROM payroll_records p JOIN employees e ON p.employee_id = e.id
                WHERE p.employee_id = ? ORDER BY p.period DESC");
            $s->execute([$empId]);
        } else {
            $s = $db->query("SELECT p.*, e.name AS employee_name, e.department, e.facility_id
                FROM payroll_records p JOIN employees e ON p.employee_id = e.id
                ORDER BY p.period DESC, e.name");
        }
    }
    ok(['data' => $s->fetchAll()]);

case 'add_payroll':
    auth('admin');
    $empId  = trim($body['employee_id'] ?? '');
    $period = trim($body['period'] ?? '');
    if (!$empId || !$period) fail('Employee and period are required.');
    $dup = $db->prepare("SELECT id FROM payroll_records WHERE employee_id=? AND period=?");
    $dup->execute([$empId, $period]);
    if ($dup->fetch()) fail('A payroll record for this employee and period already exists.');
    $basic  = (float)($body['basic_salary'] ?? 0);
    $allow  = (float)($body['allowances'] ?? 0);
    $deduct = (float)($body['deductions'] ?? 0);
    $id     = uid('PAY');
    $db->prepare("INSERT INTO payroll_records (id,employee_id,period,basic_salary,allowances,deductions,net_salary,payment_date,status,notes,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)")->execute([
        $id, $empId, $period, $basic, $allow, $deduct, $basic + $allow - $deduct,
        trim($body['payment_date'] ?? ''),
        trim($body['status'] ?? 'draft'),
        trim($body['notes'] ?? ''),
        date(DATE_ATOM),
    ]);
    ok(['id' => $id]);

case 'update_payroll':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Payroll record ID required.');
    $basic  = (float)($body['basic_salary'] ?? 0);
    $allow  = (float)($body['allowances'] ?? 0);
    $deduct = (float)($body['deductions'] ?? 0);
    $db->prepare("UPDATE payroll_records SET period=?,basic_salary=?,allowances=?,deductions=?,net_salary=?,payment_date=?,status=?,notes=? WHERE id=?")->execute([
        trim($body['period'] ?? ''),
        $basic, $allow, $deduct, $basic + $allow - $deduct,
        trim($body['payment_date'] ?? ''),
        trim($body['status'] ?? 'draft'),
        trim($body['notes'] ?? ''),
        $id,
    ]);
    ok();

case 'delete_payroll':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Payroll record ID required.');
    $db->prepare("DELETE FROM payroll_records WHERE id=?")->execute([$id]);
    ok();

/* ── Company Documents ────────────────────────────────────────── */
case 'get_company_docs':
    $u = auth();
    if ($u['role'] === 'admin') {
        $s = $db->query("SELECT * FROM company_documents ORDER BY uploaded_at DESC");
    } else {
        $s = $db->query("SELECT * FROM company_documents WHERE is_public=1 ORDER BY uploaded_at DESC");
    }
    ok(['data' => $s->fetchAll()]);

case 'add_company_doc':
    auth('admin');
    $title = trim($body['title'] ?? '');
    if (!$title) fail('Title is required.');
    $id = uid('CDO');
    $db->prepare("INSERT INTO company_documents (id,title,category,description,file_path,file_name,file_size,is_public,uploaded_at) VALUES (?,?,?,?,?,?,?,?,?)")->execute([
        $id, $title,
        trim($body['category'] ?? 'General'),
        trim($body['description'] ?? ''),
        '', '', 0,
        (int)($body['is_public'] ?? 1),
        date(DATE_ATOM),
    ]);
    ok(['id' => $id]);

case 'update_company_doc':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Document ID required.');
    $title = trim($body['title'] ?? '');
    if (!$title) fail('Title is required.');
    $db->prepare("UPDATE company_documents SET title=?,category=?,description=?,is_public=? WHERE id=?")->execute([
        $title,
        trim($body['category'] ?? 'General'),
        trim($body['description'] ?? ''),
        (int)($body['is_public'] ?? 1),
        $id,
    ]);
    ok();

case 'upload_company_doc':
    auth('admin');
    $docId = trim($_POST['doc_id'] ?? '');
    if (!$docId) fail('Document ID required.');
    $doc = $db->prepare("SELECT * FROM company_documents WHERE id=?");
    $doc->execute([$docId]);
    $doc = $doc->fetch();
    if (!$doc) fail('Document not found.', 404);
    if (empty($_FILES['file']['tmp_name'])) fail('No file uploaded.');
    $file = $_FILES['file'];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf','jpg','jpeg','png','doc','docx','xls','xlsx','ppt','pptx','txt'];
    if (!in_array($ext, $allowed)) fail('Allowed types: ' . implode(', ', $allowed));
    if ($file['size'] > 20 * 1024 * 1024) fail('File must be under 20 MB.');
    $uploadDir = __DIR__ . '/../../data/uploads/docs/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
    if ($doc['file_path'] && file_exists(__DIR__ . '/../../' . $doc['file_path'])) {
        @unlink(__DIR__ . '/../../' . $doc['file_path']);
    }
    $newName  = $docId . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) fail('Failed to save file.');
    $relPath = 'data/uploads/docs/' . $newName;
    $db->prepare("UPDATE company_documents SET file_path=?,file_name=?,file_size=? WHERE id=?")->execute([
        $relPath, $file['name'], $file['size'], $docId,
    ]);
    ok(['file_path' => $relPath, 'file_name' => $file['name']]);

case 'delete_company_doc':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Document ID required.');
    $doc = $db->prepare("SELECT file_path FROM company_documents WHERE id=?");
    $doc->execute([$id]);
    $doc = $doc->fetch();
    if ($doc && $doc['file_path'] && file_exists(__DIR__ . '/../../' . $doc['file_path'])) {
        @unlink(__DIR__ . '/../../' . $doc['file_path']);
    }
    $db->prepare("DELETE FROM company_documents WHERE id=?")->execute([$id]);
    ok();

case 'serve_company_doc':
    $u = auth();
    $docId = $_GET['doc_id'] ?? '';
    if (!$docId) fail('Document ID required.');
    $doc = $db->prepare("SELECT * FROM company_documents WHERE id=?");
    $doc->execute([$docId]);
    $doc = $doc->fetch();
    if (!$doc) fail('Document not found.', 404);
    if ($u['role'] !== 'admin' && !$doc['is_public']) fail('Access denied.', 403);
    if (!$doc['file_path']) fail('No file uploaded for this document.');
    $filePath = __DIR__ . '/../../' . $doc['file_path'];
    if (!file_exists($filePath)) fail('File not found on server.', 404);
    $ext = strtolower(pathinfo($doc['file_name'], PATHINFO_EXTENSION));
    $mimes = [
        'pdf'=>'application/pdf','txt'=>'text/plain',
        'jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png',
        'doc'=>'application/msword',
        'docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'=>'application/vnd.ms-excel',
        'xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt'=>'application/vnd.ms-powerpoint',
        'pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];
    header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . addslashes($doc['file_name']) . '"');
    header('Content-Length: ' . filesize($filePath));
    readfile($filePath);
    exit;

/* ── Attendance ───────────────────────────────────────────────── */
case 'get_attendance':
    $u = auth();
    $empId    = $body['employee_id']  ?? $_GET['employee_id']  ?? null;
    $dateFrom = $body['date_from']    ?? $_GET['date_from']    ?? null;
    $dateTo   = $body['date_to']      ?? $_GET['date_to']      ?? null;
    $status   = $body['status']       ?? $_GET['status']       ?? null;
    if ($u['role'] === 'employee') $empId = $u['id'];
    $where = ['1=1']; $params = [];
    if ($empId)    { $where[] = 'a.employee_id = ?'; $params[] = $empId; }
    if ($dateFrom) { $where[] = 'a.date >= ?';        $params[] = $dateFrom; }
    if ($dateTo)   { $where[] = 'a.date <= ?';        $params[] = $dateTo; }
    if ($status)   { $where[] = 'a.status = ?';       $params[] = $status; }
    $s = $db->prepare("SELECT a.*, e.name AS employee_name, e.department, e.facility_id, e.phone
        FROM attendance_records a JOIN employees e ON a.employee_id = e.id
        WHERE " . implode(' AND ', $where) . " ORDER BY a.date DESC, e.name");
    $s->execute($params);
    ok(['data' => $s->fetchAll()]);

case 'get_attendance_stats':
    auth('admin');
    $date  = $body['date'] ?? $_GET['date'] ?? date('Y-m-d');
    $month = substr($date, 0, 7);
    $ts = $db->prepare("SELECT status, COUNT(*) AS cnt FROM attendance_records WHERE date=? GROUP BY status");
    $ts->execute([$date]);
    $today = [];
    foreach ($ts->fetchAll() as $r) $today[$r['status']] = (int)$r['cnt'];
    $ms = $db->prepare("SELECT status, COUNT(*) AS cnt FROM attendance_records WHERE strftime('%Y-%m',date)=? GROUP BY status");
    $ms->execute([$month]);
    $month_data = [];
    foreach ($ms->fetchAll() as $r) $month_data[$r['status']] = (int)$r['cnt'];
    ok(['today' => $today, 'month' => $month_data]);

case 'mark_attendance':
    auth('admin');
    $empId = trim($body['employee_id'] ?? '');
    $date  = trim($body['date'] ?? '');
    if (!$empId || !$date) fail('Employee and date are required.');
    $ex = $db->prepare("SELECT id FROM attendance_records WHERE employee_id=? AND date=?");
    $ex->execute([$empId, $date]);
    $row = $ex->fetch();
    if ($row) {
        $db->prepare("UPDATE attendance_records SET check_in=?,check_out=?,status=?,notes=? WHERE id=?")->execute([
            trim($body['check_in']  ?? ''), trim($body['check_out'] ?? ''),
            trim($body['status']    ?? 'present'), trim($body['notes'] ?? ''), $row['id'],
        ]);
        ok(['id' => $row['id']]);
    } else {
        $id = uid('ATT');
        $db->prepare("INSERT INTO attendance_records (id,employee_id,date,check_in,check_out,status,notes,created_at) VALUES (?,?,?,?,?,?,?,?)")->execute([
            $id, $empId, $date,
            trim($body['check_in']  ?? ''), trim($body['check_out'] ?? ''),
            trim($body['status']    ?? 'present'), trim($body['notes'] ?? ''), date(DATE_ATOM),
        ]);
        ok(['id' => $id]);
    }

case 'bulk_mark_attendance':
    auth('admin');
    $rows = $body['rows'] ?? [];
    if (!is_array($rows) || !count($rows)) fail('No rows provided.');
    $inserted = 0; $updated = 0;
    foreach ($rows as $r) {
        $empId = trim($r['employee_id'] ?? '');
        $date  = trim($r['date'] ?? '');
        if (!$empId || !$date) continue;
        $ex = $db->prepare("SELECT id FROM attendance_records WHERE employee_id=? AND date=?");
        $ex->execute([$empId, $date]);
        $existing = $ex->fetch();
        if ($existing) {
            $db->prepare("UPDATE attendance_records SET check_in=?,check_out=?,status=?,notes=? WHERE id=?")->execute([
                trim($r['check_in'] ?? ''), trim($r['check_out'] ?? ''),
                trim($r['status'] ?? 'present'), trim($r['notes'] ?? ''), $existing['id'],
            ]);
            $updated++;
        } else {
            $db->prepare("INSERT INTO attendance_records (id,employee_id,date,check_in,check_out,status,notes,created_at) VALUES (?,?,?,?,?,?,?,?)")->execute([
                uid('ATT'), $empId, $date,
                trim($r['check_in'] ?? ''), trim($r['check_out'] ?? ''),
                trim($r['status'] ?? 'present'), trim($r['notes'] ?? ''), date(DATE_ATOM),
            ]);
            $inserted++;
        }
    }
    ok(compact('inserted', 'updated'));

case 'delete_attendance':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Attendance record ID required.');
    $db->prepare("DELETE FROM attendance_records WHERE id=?")->execute([$id]);
    ok();

/* ── Nurse Duty Rotas ─────────────────────────────────────────── */
case 'get_rotas':
    auth('admin');
    $s = $db->query("SELECT r.*, COUNT(DISTINCT rs.employee_id) AS nurse_count
        FROM duty_rotas r LEFT JOIN duty_rota_shifts rs ON rs.rota_id = r.id
        GROUP BY r.id ORDER BY r.start_date DESC");
    ok(['data' => $s->fetchAll()]);

case 'create_rota':
    auth('admin');
    $title = trim($body['title'] ?? '');
    $start = trim($body['start_date'] ?? '');
    $end   = trim($body['end_date']   ?? '');
    if (!$title || !$start || !$end) fail('Title, start date and end date are required.');
    if ($end < $start) fail('End date must be on or after start date.');
    $id = uid('ROT');
    $db->prepare("INSERT INTO duty_rotas (id,title,facility_id,department,start_date,end_date,notes,created_at) VALUES (?,?,?,?,?,?,?,?)")->execute([
        $id, $title,
        trim($body['facility_id'] ?? ''), trim($body['department'] ?? ''),
        $start, $end, trim($body['notes'] ?? ''), date(DATE_ATOM),
    ]);
    ok(['id' => $id]);

case 'update_rota':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Rota ID required.');
    $db->prepare("UPDATE duty_rotas SET title=?,facility_id=?,department=?,start_date=?,end_date=?,notes=? WHERE id=?")->execute([
        trim($body['title'] ?? ''),        trim($body['facility_id'] ?? ''),
        trim($body['department'] ?? ''),   trim($body['start_date'] ?? ''),
        trim($body['end_date']   ?? ''),   trim($body['notes'] ?? ''), $id,
    ]);
    ok();

case 'delete_rota':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Rota ID required.');
    $db->prepare("DELETE FROM duty_rota_shifts WHERE rota_id=?")->execute([$id]);
    $db->prepare("DELETE FROM duty_rotas WHERE id=?")->execute([$id]);
    ok();

case 'get_rota_shifts':
    auth('admin');
    $rotaId = $body['rota_id'] ?? $_GET['rota_id'] ?? '';
    if (!$rotaId) fail('Rota ID required.');
    $s = $db->prepare("SELECT rs.*, e.name AS employee_name, e.department, e.phone
        FROM duty_rota_shifts rs JOIN employees e ON rs.employee_id = e.id
        WHERE rs.rota_id=? ORDER BY e.name, rs.shift_date");
    $s->execute([$rotaId]);
    ok(['data' => $s->fetchAll()]);

case 'set_rota_shift':
    auth('admin');
    $rotaId = trim($body['rota_id']     ?? '');
    $empId  = trim($body['employee_id'] ?? '');
    $date   = trim($body['shift_date']  ?? '');
    $type   = trim($body['shift_type']  ?? 'off');
    if (!$rotaId || !$empId || !$date) fail('Rota ID, employee ID and date are required.');
    $ex = $db->prepare("SELECT id FROM duty_rota_shifts WHERE rota_id=? AND employee_id=? AND shift_date=?");
    $ex->execute([$rotaId, $empId, $date]);
    $row = $ex->fetch();
    if ($row) {
        $db->prepare("UPDATE duty_rota_shifts SET shift_type=?,start_time=?,end_time=?,notes=? WHERE id=?")->execute([
            $type, trim($body['start_time'] ?? ''), trim($body['end_time'] ?? ''),
            trim($body['notes'] ?? ''), $row['id'],
        ]);
        ok(['id' => $row['id']]);
    } else {
        $id = uid('RSH');
        $db->prepare("INSERT INTO duty_rota_shifts (id,rota_id,employee_id,shift_date,shift_type,start_time,end_time,notes,created_at) VALUES (?,?,?,?,?,?,?,?,?)")->execute([
            $id, $rotaId, $empId, $date, $type,
            trim($body['start_time'] ?? ''), trim($body['end_time'] ?? ''),
            trim($body['notes'] ?? ''), date(DATE_ATOM),
        ]);
        ok(['id' => $id]);
    }

case 'add_rota_nurse':
    auth('admin');
    $rotaId = trim($body['rota_id']     ?? '');
    $empId  = trim($body['employee_id'] ?? '');
    if (!$rotaId || !$empId) fail('Rota ID and employee ID are required.');
    $rota = $db->prepare("SELECT * FROM duty_rotas WHERE id=?");
    $rota->execute([$rotaId]);
    $rota = $rota->fetch();
    if (!$rota) fail('Rota not found.', 404);
    $ex = $db->prepare("SELECT COUNT(*) FROM duty_rota_shifts WHERE rota_id=? AND employee_id=?");
    $ex->execute([$rotaId, $empId]);
    if ($ex->fetchColumn() > 0) fail('This nurse is already in the rota.');
    $ins = $db->prepare("INSERT OR IGNORE INTO duty_rota_shifts (id,rota_id,employee_id,shift_date,shift_type,start_time,end_time,notes,created_at) VALUES (?,?,?,?,'off','','','',?)");
    $now = date(DATE_ATOM);
    $cur = new DateTime($rota['start_date']); $end = new DateTime($rota['end_date']);
    while ($cur <= $end) { $ins->execute([uid('RSH'), $rotaId, $empId, $cur->format('Y-m-d'), $now]); $cur->modify('+1 day'); }
    ok();

case 'remove_rota_nurse':
    auth('admin');
    $rotaId = trim($body['rota_id']     ?? '');
    $empId  = trim($body['employee_id'] ?? '');
    if (!$rotaId || !$empId) fail('Rota ID and employee ID are required.');
    $db->prepare("DELETE FROM duty_rota_shifts WHERE rota_id=? AND employee_id=?")->execute([$rotaId, $empId]);
    ok();

/* ── Driver Schedules ─────────────────────────────────────────── */
case 'get_driver_schedules':
    auth('admin');
    $s = $db->query("SELECT d.*, COUNT(DISTINCT ds.employee_id) AS driver_count
        FROM driver_schedules d LEFT JOIN driver_shifts ds ON ds.schedule_id = d.id
        GROUP BY d.id ORDER BY d.start_date DESC");
    ok(['data' => $s->fetchAll()]);

case 'create_driver_schedule':
    auth('admin');
    $title = trim($body['title']      ?? '');
    $start = trim($body['start_date'] ?? '');
    $end   = trim($body['end_date']   ?? '');
    if (!$title || !$start || !$end) fail('Title, start date and end date are required.');
    if ($end < $start) fail('End date must be on or after start date.');
    $id = uid('DSC');
    $db->prepare("INSERT INTO driver_schedules (id,title,facility_id,start_date,end_date,notes,created_at) VALUES (?,?,?,?,?,?,?)")->execute([
        $id, $title, trim($body['facility_id'] ?? ''),
        $start, $end, trim($body['notes'] ?? ''), date(DATE_ATOM),
    ]);
    ok(['id' => $id]);

case 'update_driver_schedule':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Schedule ID required.');
    $db->prepare("UPDATE driver_schedules SET title=?,facility_id=?,start_date=?,end_date=?,notes=? WHERE id=?")->execute([
        trim($body['title']      ?? ''), trim($body['facility_id'] ?? ''),
        trim($body['start_date'] ?? ''), trim($body['end_date']    ?? ''),
        trim($body['notes']      ?? ''), $id,
    ]);
    ok();

case 'delete_driver_schedule':
    auth('admin');
    $id = $body['id'] ?? '';
    if (!$id) fail('Schedule ID required.');
    $db->prepare("DELETE FROM driver_shifts WHERE schedule_id=?")->execute([$id]);
    $db->prepare("DELETE FROM driver_schedules WHERE id=?")->execute([$id]);
    ok();

case 'get_driver_shifts':
    auth('admin');
    $schedId = $body['schedule_id'] ?? $_GET['schedule_id'] ?? '';
    if (!$schedId) fail('Schedule ID required.');
    $s = $db->prepare("SELECT ds.*, e.name AS employee_name, e.department, e.phone
        FROM driver_shifts ds JOIN employees e ON ds.employee_id = e.id
        WHERE ds.schedule_id=? ORDER BY e.name, ds.shift_date");
    $s->execute([$schedId]);
    ok(['data' => $s->fetchAll()]);

case 'set_driver_shift':
    auth('admin');
    $schedId = trim($body['schedule_id'] ?? '');
    $empId   = trim($body['employee_id'] ?? '');
    $date    = trim($body['shift_date']  ?? '');
    $type    = trim($body['shift_type']  ?? 'off');
    if (!$schedId || !$empId || !$date) fail('Schedule ID, employee ID and date are required.');
    $ex = $db->prepare("SELECT id FROM driver_shifts WHERE schedule_id=? AND employee_id=? AND shift_date=?");
    $ex->execute([$schedId, $empId, $date]);
    $row = $ex->fetch();
    if ($row) {
        $db->prepare("UPDATE driver_shifts SET shift_type=?,start_time=?,end_time=?,pickup_location=?,drop_location=?,vehicle=?,notes=? WHERE id=?")->execute([
            $type,
            trim($body['start_time']      ?? ''), trim($body['end_time']       ?? ''),
            trim($body['pickup_location'] ?? ''), trim($body['drop_location']  ?? ''),
            trim($body['vehicle']         ?? ''), trim($body['notes']          ?? ''), $row['id'],
        ]);
        ok(['id' => $row['id']]);
    } else {
        $id = uid('DSH');
        $db->prepare("INSERT INTO driver_shifts (id,schedule_id,employee_id,shift_date,shift_type,start_time,end_time,pickup_location,drop_location,vehicle,notes,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")->execute([
            $id, $schedId, $empId, $date, $type,
            trim($body['start_time']      ?? ''), trim($body['end_time']      ?? ''),
            trim($body['pickup_location'] ?? ''), trim($body['drop_location'] ?? ''),
            trim($body['vehicle']         ?? ''), trim($body['notes']         ?? ''), date(DATE_ATOM),
        ]);
        ok(['id' => $id]);
    }

case 'add_schedule_driver':
    auth('admin');
    $schedId = trim($body['schedule_id'] ?? '');
    $empId   = trim($body['employee_id'] ?? '');
    if (!$schedId || !$empId) fail('Schedule ID and employee ID are required.');
    $sched = $db->prepare("SELECT * FROM driver_schedules WHERE id=?");
    $sched->execute([$schedId]);
    $sched = $sched->fetch();
    if (!$sched) fail('Schedule not found.', 404);
    $ex = $db->prepare("SELECT COUNT(*) FROM driver_shifts WHERE schedule_id=? AND employee_id=?");
    $ex->execute([$schedId, $empId]);
    if ($ex->fetchColumn() > 0) fail('This driver is already in the schedule.');
    $ins = $db->prepare("INSERT OR IGNORE INTO driver_shifts (id,schedule_id,employee_id,shift_date,shift_type,start_time,end_time,pickup_location,drop_location,vehicle,notes,created_at) VALUES (?,?,?,?,'off','','','','','','',?)");
    $now = date(DATE_ATOM);
    $cur = new DateTime($sched['start_date']); $end = new DateTime($sched['end_date']);
    while ($cur <= $end) { $ins->execute([uid('DSH'), $schedId, $empId, $cur->format('Y-m-d'), $now]); $cur->modify('+1 day'); }
    ok();

case 'remove_schedule_driver':
    auth('admin');
    $schedId = trim($body['schedule_id'] ?? '');
    $empId   = trim($body['employee_id'] ?? '');
    if (!$schedId || !$empId) fail('Schedule ID and employee ID are required.');
    $db->prepare("DELETE FROM driver_shifts WHERE schedule_id=? AND employee_id=?")->execute([$schedId, $empId]);
    ok();

case 'serve_document':
    auth('admin');
    $docId = $_GET['doc_id'] ?? '';
    if (!$docId) fail('Document ID required.');
    $doc = $db->prepare("SELECT * FROM employee_documents WHERE id=?");
    $doc->execute([$docId]);
    $doc = $doc->fetch();
    if (!$doc) fail('Document not found.', 404);
    if (!$doc['file_path']) fail('No file uploaded for this document.');
    $filePath = __DIR__ . '/../../' . $doc['file_path'];
    if (!file_exists($filePath)) fail('File not found on server.', 404);
    $ext = strtolower(pathinfo($doc['file_name'], PATHINFO_EXTENSION));
    $mimes = [
        'pdf'=>'application/pdf','txt'=>'text/plain',
        'jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png',
        'doc'=>'application/msword',
        'docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];
    header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
    header('Content-Disposition: attachment; filename="' . addslashes($doc['file_name']) . '"');
    header('Content-Length: ' . filesize($filePath));
    readfile($filePath);
    exit;

default:
    fail("Unknown action: {$action}");

endswitch;

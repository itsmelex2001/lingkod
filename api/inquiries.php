<?php
/**
 * api/inquiries.php
 * Asynchronous Online Inquiry System (ticket/thread-based pre-screening & triage)
 *
 * Patient endpoints (requires patient session):
 *   GET  ?scope=patient                  -> list patient's inquiries + counts
 *   GET  ?scope=patient&id=<id>          -> fetch single inquiry + thread messages (clears patient_unread)
 *   POST { action: 'create', department, subject, message }
 *   POST { action: 'patient_reply', inquiry_id, message }
 *
 * Staff endpoints (requires staff/admin session):
 *   GET  ?scope=staff                    -> list inquiries routed to staff's department (+ General Inquiry)
 *   GET  ?scope=staff&id=<id>            -> fetch single inquiry + thread messages + patient profile (clears staff_unread)
 *   POST { action: 'staff_reply', inquiry_id, message, status?, recommended_department? }
 *   POST { action: 'transfer', inquiry_id, department }
 *   POST { action: 'update_status', inquiry_id, status }
 */

date_default_timezone_set('Asia/Manila');
@ini_set('display_errors', '0');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/patient_remember.php';

const INQ_ALLOWED_DEPTS = ['General Medical', 'Psychiatry', 'Neurology', 'General Inquiry'];
const INQ_CLINICAL_DEPTS = ['General Medical', 'Psychiatry', 'Neurology'];
const INQ_MAX_ACTIVE_OPEN = 2;

function inqNormalizeDept(string $raw, bool $allowGeneralInquiry = true): ?string
{
    $d = strtolower(trim($raw));
    if ($d === '') return null;
    if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'Psychiatry';
    if (str_contains($d, 'neuro')) return 'Neurology';
    if (str_contains($d, 'general inquiry') || $d === 'inquiry') {
        return $allowGeneralInquiry ? 'General Inquiry' : null;
    }
    if (str_contains($d, 'general') || str_contains($d, 'medical')) return 'General Medical';
    return null;
}

function inqDeptBucket(string $dept): string
{
    $d = strtolower(trim($dept));
    if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'psychiatry';
    if (str_contains($d, 'neuro')) return 'neurology';
    if (str_contains($d, 'general inquiry')) return 'general_inquiry';
    if (str_contains($d, 'general') || str_contains($d, 'medical')) return 'general';
    return $d;
}

function ensureOnlineInquiryTables(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) return;

    if (dbIsPgsql()) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS online_inquiries (
                id SERIAL PRIMARY KEY,
                reference_no VARCHAR(32) NOT NULL UNIQUE,
                patient_key VARCHAR(191) NOT NULL,
                user_id INTEGER NULL,
                patient_id VARCHAR(64) NULL,
                patient_name VARCHAR(180) NOT NULL,
                patient_email VARCHAR(191) NULL,
                patient_contact VARCHAR(40) NULL,
                department VARCHAR(64) NOT NULL DEFAULT 'General Inquiry',
                recommended_department VARCHAR(64) NULL,
                subject VARCHAR(180) NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'open',
                patient_unread SMALLINT NOT NULL DEFAULT 0,
                staff_unread SMALLINT NOT NULL DEFAULT 1,
                last_message_preview VARCHAR(260) NULL,
                last_message_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_oi_patient_key ON online_inquiries (patient_key)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_oi_dept_status ON online_inquiries (department, status)");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS online_inquiry_messages (
                id SERIAL PRIMARY KEY,
                inquiry_id INTEGER NOT NULL REFERENCES online_inquiries(id) ON DELETE CASCADE,
                sender_role VARCHAR(20) NOT NULL,
                sender_name VARCHAR(160) NOT NULL,
                message TEXT NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_oim_inquiry_id ON online_inquiry_messages (inquiry_id)");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS online_inquiries (
                id INT AUTO_INCREMENT PRIMARY KEY,
                reference_no VARCHAR(32) NOT NULL UNIQUE,
                patient_key VARCHAR(191) NOT NULL,
                user_id INT NULL,
                patient_id VARCHAR(64) NULL,
                patient_name VARCHAR(180) NOT NULL,
                patient_email VARCHAR(191) NULL,
                patient_contact VARCHAR(40) NULL,
                department VARCHAR(64) NOT NULL DEFAULT 'General Inquiry',
                recommended_department VARCHAR(64) NULL,
                subject VARCHAR(180) NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'open',
                patient_unread TINYINT(1) NOT NULL DEFAULT 0,
                staff_unread TINYINT(1) NOT NULL DEFAULT 1,
                last_message_preview VARCHAR(260) NULL,
                last_message_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_oi_patient_key (patient_key),
                INDEX idx_oi_dept_status (department, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS online_inquiry_messages (
                id INT AUTO_INCREMENT PRIMARY KEY,
                inquiry_id INT NOT NULL,
                sender_role VARCHAR(20) NOT NULL,
                sender_name VARCHAR(160) NOT NULL,
                message TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_oim_inquiry_id (inquiry_id),
                CONSTRAINT fk_oim_inquiry FOREIGN KEY (inquiry_id) REFERENCES online_inquiries(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    $ensured = true;
}

function inqGenerateReference(PDO $pdo): string
{
    $year = date('Y');
    $prefix = "INQ-{$year}-";
    $maxNum = 0;

    foreach (['online_inquiries', 'patients'] as $tbl) {
        try {
            $stmt = $pdo->prepare("SELECT reference_no FROM {$tbl} WHERE reference_no LIKE ? ORDER BY id DESC LIMIT 40");
            $stmt->execute([$prefix . '%']);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $ref) {
                if (preg_match('/^INQ-' . preg_quote($year, '/') . '-(\d+)$/', (string)$ref, $m)) {
                    $n = (int)$m[1];
                    if ($n > $maxNum) $maxNum = $n;
                }
            }
        } catch (Throwable $ignore) {}
    }

    for ($attempt = 1; $attempt <= 25; $attempt++) {
        $candidate = $prefix . str_pad((string)($maxNum + $attempt), 4, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare("SELECT 1 FROM online_inquiries WHERE reference_no = ? LIMIT 1");
        $chk->execute([$candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
    }
    return $prefix . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
}

function inqResolvePatientContext(PDO $pdo): ?array
{
    if (empty($_SESSION['patient_logged_in']) && !empty($_COOKIE['lingkod_patient_remember'])) {
        tryAutoLoginPatientFromCookie($pdo);
    }
    if (empty($_SESSION['patient_logged_in']) || (empty($_SESSION['patient_id']) && empty($_SESSION['patient_email']))) {
        return null;
    }

    $patientId    = trim((string)($_SESSION['patient_id'] ?? ''));
    $patientEmail = strtolower(trim((string)($_SESSION['patient_email'] ?? '')));
    $hasStaffSess = !empty($_SESSION['user']) && in_array(strtolower(trim((string)($_SESSION['role'] ?? ''))), ['admin', 'superadmin', 'staff'], true);
    $userId       = $_SESSION['patient_user_id'] ?? ($hasStaffSess ? null : ($_SESSION['user_id'] ?? null));
    $userId       = ($userId !== null && $userId !== '') ? (int)$userId : null;
    $patientName  = trim((string)($_SESSION['patient_name'] ?? 'Patient'));
    $patientPhone = '';

    // Enrich name/contact from canonical patient profile if available
    try {
        $clauses = [];
        $params  = [];
        if ($userId) { $clauses[] = 'user_id = ?'; $params[] = $userId; }
        if ($patientId !== '') { $clauses[] = 'patient_id = ?'; $params[] = $patientId; }
        if ($patientEmail !== '') { $clauses[] = 'LOWER(TRIM(email)) = ?'; $params[] = $patientEmail; }
        if ($clauses) {
            $stmt = $pdo->prepare("
                SELECT full_name, contact_number, email, patient_id
                FROM patients
                WHERE (" . implode(' OR ', $clauses) . ")
                  AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
                ORDER BY id ASC LIMIT 1
            ");
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                if (!empty($row['full_name'])) $patientName = trim((string)$row['full_name']);
                if (!empty($row['contact_number'])) $patientPhone = trim((string)$row['contact_number']);
                if ($patientEmail === '' && !empty($row['email'])) $patientEmail = strtolower(trim((string)$row['email']));
                if ($patientId === '' && !empty($row['patient_id'])) $patientId = trim((string)$row['patient_id']);
            }
        }
    } catch (Throwable $ignore) {}

    $patientKey = $userId ? "uid:{$userId}" : ($patientEmail !== '' ? "email:{$patientEmail}" : "pid:" . strtolower($patientId));

    return [
        'user_id'     => $userId,
        'patient_id'  => $patientId,
        'email'       => $patientEmail,
        'name'        => $patientName !== '' ? $patientName : 'Patient',
        'contact'     => $patientPhone,
        'patient_key' => $patientKey,
    ];
}

function inqBuildPatientOwnershipWhere(array $pCtx): array
{
    $clauses = ['patient_key = ?'];
    $params  = [$pCtx['patient_key']];
    if (!empty($pCtx['user_id'])) {
        $clauses[] = 'user_id = ?';
        $params[]  = $pCtx['user_id'];
    }
    if (!empty($pCtx['patient_id'])) {
        $clauses[] = 'patient_id = ?';
        $params[]  = $pCtx['patient_id'];
    }
    if (!empty($pCtx['email'])) {
        $clauses[] = 'LOWER(TRIM(patient_email)) = ?';
        $params[]  = $pCtx['email'];
    }
    return ['(' . implode(' OR ', $clauses) . ')', $params];
}

function inqResolveStaffContext(PDO $pdo): ?array
{
    $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
    if (empty($_SESSION['user']) || !in_array($role, ['staff', 'admin', 'superadmin'], true)) {
        return null;
    }
    $username = (string)$_SESSION['user'];
    $fullName = trim((string)($_SESSION['full_name'] ?? ''));
    $dept     = trim((string)($_SESSION['department'] ?? ''));

    if ($fullName === '' || ($role === 'staff' && $dept === '')) {
        try {
            $stmt = $pdo->prepare("SELECT full_name, department FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $u = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                if ($fullName === '' && !empty($u['full_name'])) $fullName = trim((string)$u['full_name']);
                if ($dept === '' && !empty($u['department'])) $dept = trim((string)$u['department']);
            }
        } catch (Throwable $ignore) {}
    }

    return [
        'username'    => $username,
        'name'        => $fullName !== '' ? $fullName : ucwords(str_replace(['.', '_'], ' ', $username)),
        'role'        => $role,
        'department'  => $dept !== '' ? (inqNormalizeDept($dept, false) ?: $dept) : '',
        'dept_bucket' => $role === 'staff' ? inqDeptBucket($dept) : '',
    ];
}

function inqFormatRow(array $r): array
{
    $createdTs = strtotime((string)($r['created_at'] ?? '')) ?: time();
    $lastTs    = strtotime((string)($r['last_message_at'] ?? $r['created_at'] ?? '')) ?: $createdTs;
    $st        = strtolower(trim((string)($r['status'] ?? 'open')));
    $stLabel   = $st === 'answered' ? 'Answered' : ($st === 'closed' ? 'Closed' : 'Open');
    $dept      = trim((string)($r['department'] ?? 'General Inquiry'));
    $recDept   = trim((string)($r['recommended_department'] ?? ''));
    if ($recDept === '' && in_array($dept, INQ_CLINICAL_DEPTS, true)) {
        $recDept = $dept;
    }

    return [
        'id'                     => (int)$r['id'],
        'reference_no'           => (string)$r['reference_no'],
        'patient_id'             => (string)($r['patient_id'] ?? ''),
        'patient_name'           => (string)($r['patient_name'] ?? 'Patient'),
        'patient_email'          => (string)($r['patient_email'] ?? ''),
        'patient_contact'        => (string)($r['patient_contact'] ?? ''),
        'department'             => $dept,
        'recommended_department' => $recDept !== '' ? $recDept : null,
        'subject'                => (string)($r['subject'] ?? ''),
        'status'                 => $stLabel,
        'status_key'             => $st,
        'patient_unread'         => !empty($r['patient_unread']),
        'staff_unread'           => !empty($r['staff_unread']),
        'last_message_preview'   => (string)($r['last_message_preview'] ?? ''),
        'created_at'             => (string)($r['created_at'] ?? ''),
        'submitted_date'         => date('M j, Y', $createdTs),
        'submitted_time'         => date('g:i A', $createdTs),
        'month'                  => strtoupper(date('M', $createdTs)),
        'day'                    => date('j', $createdTs),
        'last_activity_date'     => date('M j, Y', $lastTs),
        'last_activity_time'     => date('g:i A', $lastTs),
        'last_message_at'        => (string)($r['last_message_at'] ?? $r['created_at'] ?? ''),
    ];
}

function inqFormatMessage(array $m): array
{
    $ts = strtotime((string)($m['created_at'] ?? '')) ?: time();
    return [
        'id'          => (int)$m['id'],
        'inquiry_id'  => (int)$m['inquiry_id'],
        'sender_role' => (string)$m['sender_role'],
        'sender_name' => (string)$m['sender_name'],
        'message'     => (string)$m['message'],
        'created_at'  => (string)($m['created_at'] ?? ''),
        'date_label'  => date('M j, Y · g:i A', $ts),
    ];
}

function inqPreview(string $text): string
{
    $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    return mb_strlen($clean) > 180 ? mb_substr($clean, 0, 177) . '...' : $clean;
}

function inqFetchPatientSnapshot(PDO $pdo, array $inqRow): ?array
{
    try {
        $clauses = [];
        $params  = [];
        if (!empty($inqRow['user_id'])) { $clauses[] = 'user_id = ?'; $params[] = (int)$inqRow['user_id']; }
        if (!empty($inqRow['patient_id'])) { $clauses[] = 'patient_id = ?'; $params[] = $inqRow['patient_id']; }
        if (!empty($inqRow['patient_email'])) { $clauses[] = 'LOWER(TRIM(email)) = LOWER(TRIM(?))'; $params[] = $inqRow['patient_email']; }
        if (!$clauses) return null;
        $stmt = $pdo->prepare("
            SELECT full_name, first_name, last_name, middle_initial, gender, birthdate, contact_number, email, address
            FROM patients
            WHERE (" . implode(' OR ', $clauses) . ")
              AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $ignore) {
        return null;
    }
}

try {
    ensureOnlineInquiryTables($pdo);
    $method = $_SERVER['REQUEST_METHOD'];

    // ── GET ─────────────────────────────────────────────────────────────────
    if ($method === 'GET') {
        $scope = strtolower(trim((string)($_GET['scope'] ?? '')));
        $id    = isset($_GET['id']) ? (int)$_GET['id'] : 0;

        if ($scope === 'staff') {
            $staff = inqResolveStaffContext($pdo);
            if (!$staff) {
                http_response_code(401);
                echo json_encode(['success' => false, 'message' => 'Staff authentication required.']);
                exit;
            }
            session_write_close();

            if ($id > 0) {
                $stmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? LIMIT 1");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'message' => 'Inquiry not found.']);
                    exit;
                }
                if ($staff['role'] === 'staff' && $staff['dept_bucket'] !== '') {
                    $rowBucket = inqDeptBucket((string)$row['department']);
                    if ($rowBucket !== $staff['dept_bucket'] && $rowBucket !== 'general_inquiry') {
                        http_response_code(403);
                        echo json_encode(['success' => false, 'message' => 'This inquiry belongs to another department.']);
                        exit;
                    }
                }

                // Mark read by staff
                if (!empty($row['staff_unread'])) {
                    $pdo->prepare("UPDATE online_inquiries SET staff_unread = 0 WHERE id = ?")->execute([$id]);
                    $row['staff_unread'] = 0;
                }

                $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
                $mStmt->execute([$id]);
                $messages = array_map('inqFormatMessage', $mStmt->fetchAll(PDO::FETCH_ASSOC));
                $snapshot = inqFetchPatientSnapshot($pdo, $row);

                echo json_encode([
                    'success'          => true,
                    'inquiry'          => inqFormatRow($row),
                    'messages'         => $messages,
                    'patient_snapshot' => $snapshot,
                ]);
                exit;
            }

            // Staff list
            if ($staff['role'] === 'staff' && $staff['department'] !== '') {
                $stmt = $pdo->prepare("
                    SELECT * FROM online_inquiries
                    WHERE department = ? OR department = 'General Inquiry'
                    ORDER BY CASE WHEN status = 'open' THEN 0 WHEN status = 'answered' THEN 1 ELSE 2 END,
                             staff_unread DESC,
                             last_message_at DESC,
                             id DESC
                ");
                $stmt->execute([$staff['department']]);
            } else {
                $stmt = $pdo->query("
                    SELECT * FROM online_inquiries
                    ORDER BY CASE WHEN status = 'open' THEN 0 WHEN status = 'answered' THEN 1 ELSE 2 END,
                             staff_unread DESC,
                             last_message_at DESC,
                             id DESC
                ");
            }
            $rows = array_map('inqFormatRow', $stmt->fetchAll(PDO::FETCH_ASSOC));
            $openCount   = count(array_filter($rows, static fn($x) => $x['status_key'] === 'open'));
            $unreadCount = count(array_filter($rows, static fn($x) => $x['staff_unread']));

            echo json_encode([
                'success'      => true,
                'inquiries'    => $rows,
                'open_count'   => $openCount,
                'unread_count' => $unreadCount,
            ]);
            exit;
        }

        // Default / patient scope
        $patient = inqResolvePatientContext($pdo);
        if (!$patient) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Please sign in to the patient portal.']);
            exit;
        }
        session_write_close();
        [$ownWhere, $ownParams] = inqBuildPatientOwnershipWhere($patient);

        if ($id > 0) {
            $stmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? AND {$ownWhere} LIMIT 1");
            $stmt->execute(array_merge([$id], $ownParams));
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Inquiry not found.']);
                exit;
            }
            if (!empty($row['patient_unread'])) {
                $pdo->prepare("UPDATE online_inquiries SET patient_unread = 0 WHERE id = ?")->execute([$id]);
                $row['patient_unread'] = 0;
            }
            $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
            $mStmt->execute([$id]);
            $messages = array_map('inqFormatMessage', $mStmt->fetchAll(PDO::FETCH_ASSOC));

            echo json_encode([
                'success'  => true,
                'inquiry'  => inqFormatRow($row),
                'messages' => $messages,
            ]);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT * FROM online_inquiries
            WHERE {$ownWhere}
            ORDER BY last_message_at DESC, id DESC
        ");
        $stmt->execute($ownParams);
        $rows = array_map('inqFormatRow', $stmt->fetchAll(PDO::FETCH_ASSOC));
        $activeOpenCount = count(array_filter($rows, static fn($x) => $x['status_key'] === 'open'));
        $unreadCount     = count(array_filter($rows, static fn($x) => $x['patient_unread']));

        echo json_encode([
            'success'           => true,
            'inquiries'         => $rows,
            'active_open_count' => $activeOpenCount,
            'max_active_open'   => INQ_MAX_ACTIVE_OPEN,
            'unread_count'      => $unreadCount,
        ]);
        exit;
    }

    // ── POST ────────────────────────────────────────────────────────────────
    if ($method === 'POST') {
        $raw  = file_get_contents('php://input');
        $body = json_decode($raw, true);
        if (!is_array($body)) $body = $_POST;
        requireCsrfToken($body);

        $action = strtolower(trim((string)($body['action'] ?? '')));
        $nowStr = date('Y-m-d H:i:s');

        // 1. Patient creates a new inquiry
        if ($action === 'create') {
            $patient = inqResolvePatientContext($pdo);
            if (!$patient) {
                http_response_code(401);
                echo json_encode(['success' => false, 'message' => 'Please sign in to submit an inquiry.']);
                exit;
            }

            $dept    = inqNormalizeDept((string)($body['department'] ?? ''), true);
            $subject = trim(strip_tags((string)($body['subject'] ?? '')));
            $message = trim(strip_tags((string)($body['message'] ?? '')));

            if ($dept === null) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Please select a valid target department.']);
                exit;
            }
            if ($subject === '' || mb_strlen($subject) > 160) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Please enter a subject/concern (up to 160 characters).']);
                exit;
            }
            if ($message === '' || mb_strlen($message) > 2000) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Please enter your inquiry message (up to 2,000 characters).']);
                exit;
            }

            // Anti-spam guard: max 2 active (Open) inquiries per patient account
            [$ownWhere, $ownParams] = inqBuildPatientOwnershipWhere($patient);
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM online_inquiries WHERE {$ownWhere} AND status = 'open'");
            $cntStmt->execute($ownParams);
            $openNow = (int)$cntStmt->fetchColumn();
            if ($openNow >= INQ_MAX_ACTIVE_OPEN) {
                http_response_code(429);
                echo json_encode([
                    'success' => false,
                    'message' => 'You already have 2 active (Open) inquiries. Please wait for clinic staff to answer or close an existing inquiry before submitting another.'
                ]);
                exit;
            }

            $pdo->beginTransaction();
            $refNo   = inqGenerateReference($pdo);
            $recDept = in_array($dept, INQ_CLINICAL_DEPTS, true) ? $dept : null;
            $preview = inqPreview($message);

            $inqId = dbInsertGetId(
                $pdo,
                "INSERT INTO online_inquiries (
                    reference_no, patient_key, user_id, patient_id, patient_name, patient_email, patient_contact,
                    department, recommended_department, subject, status, patient_unread, staff_unread,
                    last_message_preview, last_message_at, created_at, updated_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', 0, 1, ?, ?, ?, ?)",
                [
                    $refNo,
                    $patient['patient_key'],
                    $patient['user_id'],
                    $patient['patient_id'] !== '' ? $patient['patient_id'] : null,
                    $patient['name'],
                    $patient['email'] !== '' ? $patient['email'] : null,
                    $patient['contact'] !== '' ? $patient['contact'] : null,
                    $dept,
                    $recDept,
                    $subject,
                    $preview,
                    $nowStr,
                    $nowStr,
                    $nowStr,
                ]
            );

            $pdo->prepare("
                INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
                VALUES (?, 'patient', ?, ?, ?)
            ")->execute([$inqId, $patient['name'], $message, $nowStr]);

            $pdo->commit();

            $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? LIMIT 1");
            $rowStmt->execute([$inqId]);
            $createdRow = $rowStmt->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'message' => "Inquiry {$refNo} submitted. Standard response time is within 24–48 business hours.",
                'inquiry' => inqFormatRow($createdRow),
            ]);
            exit;
        }

        // 2. Patient sends a follow-up message on an existing non-closed inquiry
        if ($action === 'patient_reply') {
            $patient = inqResolvePatientContext($pdo);
            if (!$patient) {
                http_response_code(401);
                echo json_encode(['success' => false, 'message' => 'Please sign in to reply.']);
                exit;
            }

            $inqId   = (int)($body['inquiry_id'] ?? 0);
            $message = trim(strip_tags((string)($body['message'] ?? '')));
            if ($inqId <= 0 || $message === '' || mb_strlen($message) > 2000) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Please enter a valid follow-up message (up to 2,000 characters).']);
                exit;
            }

            [$ownWhere, $ownParams] = inqBuildPatientOwnershipWhere($patient);
            $stmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? AND {$ownWhere} LIMIT 1");
            $stmt->execute(array_merge([$inqId], $ownParams));
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Inquiry not found.']);
                exit;
            }
            if (strtolower((string)$row['status']) === 'closed') {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'This inquiry is closed and can no longer receive replies.']);
                exit;
            }

            $pdo->beginTransaction();
            $pdo->prepare("
                INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
                VALUES (?, 'patient', ?, ?, ?)
            ")->execute([$inqId, $patient['name'], $message, $nowStr]);

            $pdo->prepare("
                UPDATE online_inquiries
                SET status = 'open',
                    staff_unread = 1,
                    patient_unread = 0,
                    last_message_preview = ?,
                    last_message_at = ?,
                    updated_at = ?
                WHERE id = ?
            ")->execute([inqPreview($message), $nowStr, $nowStr, $inqId]);
            $pdo->commit();

            $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? LIMIT 1");
            $rowStmt->execute([$inqId]);
            $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
            $mStmt->execute([$inqId]);

            echo json_encode([
                'success'  => true,
                'message'  => 'Follow-up message sent.',
                'inquiry'  => inqFormatRow($rowStmt->fetch(PDO::FETCH_ASSOC)),
                'messages' => array_map('inqFormatMessage', $mStmt->fetchAll(PDO::FETCH_ASSOC)),
            ]);
            exit;
        }

        // 3. Staff actions (reply, transfer, update_status)
        if (in_array($action, ['staff_reply', 'transfer', 'update_status'], true)) {
            $staff = inqResolveStaffContext($pdo);
            if (!$staff) {
                http_response_code(401);
                echo json_encode(['success' => false, 'message' => 'Staff authentication required.']);
                exit;
            }

            $inqId = (int)($body['inquiry_id'] ?? 0);
            if ($inqId <= 0) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Valid inquiry_id is required.']);
                exit;
            }

            $stmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? LIMIT 1");
            $stmt->execute([$inqId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Inquiry not found.']);
                exit;
            }
            if ($staff['role'] === 'staff' && $staff['dept_bucket'] !== '') {
                $rowBucket = inqDeptBucket((string)$row['department']);
                if ($rowBucket !== $staff['dept_bucket'] && $rowBucket !== 'general_inquiry') {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'This inquiry is assigned to another department.']);
                    exit;
                }
            }

            if ($action === 'staff_reply') {
                $message = trim(strip_tags((string)($body['message'] ?? '')));
                if ($message === '' || mb_strlen($message) > 2500) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'message' => 'Please enter a response message (up to 2,500 characters).']);
                    exit;
                }
                $nextStatus = strtolower(trim((string)($body['status'] ?? 'answered')));
                if (!in_array($nextStatus, ['answered', 'closed'], true)) {
                    $nextStatus = 'answered';
                }
                $recDeptInput = trim((string)($body['recommended_department'] ?? ''));
                $recDept = $recDeptInput !== ''
                    ? inqNormalizeDept($recDeptInput, false)
                    : ($row['recommended_department'] ?: (in_array($row['department'], INQ_CLINICAL_DEPTS, true) ? $row['department'] : null));

                $pdo->beginTransaction();
                $pdo->prepare("
                    INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
                    VALUES (?, 'staff', ?, ?, ?)
                ")->execute([$inqId, $staff['name'], $message, $nowStr]);

                $pdo->prepare("
                    UPDATE online_inquiries
                    SET status = ?,
                        recommended_department = COALESCE(?, recommended_department),
                        patient_unread = 1,
                        staff_unread = 0,
                        last_message_preview = ?,
                        last_message_at = ?,
                        updated_at = ?
                    WHERE id = ?
                ")->execute([$nextStatus, $recDept, inqPreview($message), $nowStr, $nowStr, $inqId]);
                $pdo->commit();

                $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? LIMIT 1");
                $rowStmt->execute([$inqId]);
                $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
                $mStmt->execute([$inqId]);

                echo json_encode([
                    'success'  => true,
                    'message'  => $nextStatus === 'closed' ? 'Reply posted and inquiry closed.' : 'Reply sent to patient.',
                    'inquiry'  => inqFormatRow($rowStmt->fetch(PDO::FETCH_ASSOC)),
                    'messages' => array_map('inqFormatMessage', $mStmt->fetchAll(PDO::FETCH_ASSOC)),
                ]);
                exit;
            }

            if ($action === 'transfer') {
                $targetDept = inqNormalizeDept((string)($body['department'] ?? ''), false);
                if ($targetDept === null) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'message' => 'Select General Medical, Psychiatry, or Neurology.']);
                    exit;
                }
                $oldDept = (string)$row['department'];
                if ($oldDept === $targetDept) {
                    echo json_encode(['success' => true, 'message' => "Inquiry is already assigned to {$targetDept}.", 'inquiry' => inqFormatRow($row)]);
                    exit;
                }

                $sysMsg = "Inquiry rerouted from {$oldDept} to {$targetDept} by {$staff['name']}.";
                $pdo->beginTransaction();
                $pdo->prepare("
                    INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
                    VALUES (?, 'system', ?, ?, ?)
                ")->execute([$inqId, $staff['name'], $sysMsg, $nowStr]);

                $pdo->prepare("
                    UPDATE online_inquiries
                    SET department = ?,
                        recommended_department = ?,
                        staff_unread = 1,
                        updated_at = ?
                    WHERE id = ?
                ")->execute([$targetDept, $targetDept, $nowStr, $inqId]);
                $pdo->commit();

                $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? LIMIT 1");
                $rowStmt->execute([$inqId]);
                $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
                $mStmt->execute([$inqId]);

                echo json_encode([
                    'success'  => true,
                    'message'  => "Inquiry transferred to {$targetDept}.",
                    'inquiry'  => inqFormatRow($rowStmt->fetch(PDO::FETCH_ASSOC)),
                    'messages' => array_map('inqFormatMessage', $mStmt->fetchAll(PDO::FETCH_ASSOC)),
                ]);
                exit;
            }

            if ($action === 'update_status') {
                $nextStatus = strtolower(trim((string)($body['status'] ?? '')));
                if (!in_array($nextStatus, ['open', 'answered', 'closed'], true)) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'message' => 'Status must be open, answered, or closed.']);
                    exit;
                }

                $pdo->beginTransaction();
                if ($nextStatus !== strtolower((string)$row['status'])) {
                    $label = ucfirst($nextStatus);
                    $pdo->prepare("
                        INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
                        VALUES (?, 'system', ?, ?, ?)
                    ")->execute([$inqId, $staff['name'], "Status updated to {$label} by {$staff['name']}.", $nowStr]);
                }
                $pdo->prepare("
                    UPDATE online_inquiries
                    SET status = ?,
                        patient_unread = CASE WHEN ? IN ('answered', 'closed') THEN 1 ELSE patient_unread END,
                        staff_unread = 0,
                        updated_at = ?
                    WHERE id = ?
                ")->execute([$nextStatus, $nextStatus, $nowStr, $inqId]);
                $pdo->commit();

                $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ? LIMIT 1");
                $rowStmt->execute([$inqId]);
                $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
                $mStmt->execute([$inqId]);

                echo json_encode([
                    'success'  => true,
                    'message'  => 'Inquiry marked as ' . ucfirst($nextStatus) . '.',
                    'inquiry'  => inqFormatRow($rowStmt->fetch(PDO::FETCH_ASSOC)),
                    'messages' => array_map('inqFormatMessage', $mStmt->fetchAll(PDO::FETCH_ASSOC)),
                ]);
                exit;
            }
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
        exit;
    }

    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Online inquiry API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not process inquiry request.']);
}

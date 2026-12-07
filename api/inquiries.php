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
 *   GET  ?scope=staff                    -> list inquiries strictly matching staff's designated department
 *   GET  ?scope=staff&id=<id>            -> fetch single inquiry + thread messages + patient profile (clears staff_unread)
 *   POST { action: 'staff_reply', inquiry_id, message, status?, recommended_department? }
 *   POST { action: 'transfer', inquiry_id, department }
 *   POST { action: 'update_status', inquiry_id, status }
 */

date_default_timezone_set('Asia/Manila');
@ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/patient_remember.php';
require_once __DIR__ . '/config/inquiry_helper.php';

function inqResolveStaffContext(PDO $pdo): ?array
{
    if (empty($_SESSION['user']) && function_exists('restoreSessionFromSignedCookie')) {
        restoreSessionFromSignedCookie($pdo, 'staff_or_admin');
    }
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

function inqFormatRow(array $r, ?string $latestPatientMsgAt = null, ?int $nowTs = null): array
{
    $now       = $nowTs ?? time();
    $createdTs = strtotime((string)($r['created_at'] ?? '')) ?: $now;
    $lastTs    = strtotime((string)($r['last_message_at'] ?? $r['created_at'] ?? '')) ?: $createdTs;
    $st        = strtolower(trim((string)($r['status'] ?? 'open')));
    if ($st === 'resolved') $st = 'closed';
    $stLabel   = $st === 'answered' ? 'Answered' : ($st === 'closed' ? 'Resolved' : 'Open');
    $dept      = trim((string)($r['department'] ?? 'General Inquiry'));
    $recDept   = trim((string)($r['recommended_department'] ?? ''));
    if ($recDept === '' && in_array($dept, INQ_CLINICAL_DEPTS, true)) {
        $recDept = $dept;
    }

    $patientMsgRaw = ($latestPatientMsgAt !== null && trim($latestPatientMsgAt) !== '')
        ? trim($latestPatientMsgAt)
        : (string)($r['last_message_at'] ?? $r['created_at'] ?? '');
    $patientMsgTs  = strtotime($patientMsgRaw) ?: $lastTs;
    $refElapsedSec = max(0, $now - ($st === 'open' ? $patientMsgTs : $lastTs));
    $slaOverdue    = ($st === 'open') && ($refElapsedSec >= (INQ_SLA_OPEN_HOURS * 3600));

    return [
        'id'                        => (int)$r['id'],
        'reference_no'              => (string)$r['reference_no'],
        'patient_id'                => (string)($r['patient_id'] ?? ''),
        'patient_name'              => (string)($r['patient_name'] ?? 'Patient'),
        'patient_email'             => (string)($r['patient_email'] ?? ''),
        'patient_contact'           => (string)($r['patient_contact'] ?? ''),
        'department'                => $dept,
        'recommended_department'    => $recDept !== '' ? $recDept : null,
        'subject'                   => (string)($r['subject'] ?? ''),
        'status'                    => $stLabel,
        'status_key'                => $st,
        'patient_unread'            => !empty($r['patient_unread']),
        'staff_unread'              => !empty($r['staff_unread']),
        'last_message_preview'      => (string)($r['last_message_preview'] ?? ''),
        'created_at'                => (string)($r['created_at'] ?? ''),
        'submitted_date'            => date('M j, Y', $createdTs),
        'submitted_time'            => date('g:i A', $createdTs),
        'month'                     => strtoupper(date('M', $createdTs)),
        'day'                       => date('j', $createdTs),
        'last_activity_date'        => date('M j, Y', $lastTs),
        'last_activity_time'        => date('g:i A', $lastTs),
        'last_message_at'           => (string)($r['last_message_at'] ?? $r['created_at'] ?? ''),
        'latest_patient_message_at' => $patientMsgRaw,
        'elapsed_hours'             => round($refElapsedSec / 3600, 1),
        'relative_time'             => inqFormatRelativeTime($refElapsedSec),
        'sla_overdue'               => $slaOverdue,
        'sla_label'                 => $slaOverdue ? 'Needs Reply · >24h' : null,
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
        // Safely auto-resolve only Answered inquiries with >72h of patient inactivity after staff reply
        inqAutoResolveInactiveAnswered($pdo);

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
                if ($staff['role'] === 'staff') {
                    $rowBucket = inqDeptBucket((string)$row['department']);
                    if ($staff['dept_bucket'] === '' || $rowBucket !== $staff['dept_bucket']) {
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
                $rawMsgs = $mStmt->fetchAll(PDO::FETCH_ASSOC);
                $messages = array_map('inqFormatMessage', $rawMsgs);
                $latestPatientAt = null;
                foreach ($rawMsgs as $rm) {
                    if (strtolower(trim((string)($rm['sender_role'] ?? ''))) === 'patient') {
                        $latestPatientAt = (string)($rm['created_at'] ?? '');
                    }
                }
                $snapshot = inqFetchPatientSnapshot($pdo, $row);

                echo json_encode([
                    'success'          => true,
                    'inquiry'          => inqFormatRow($row, $latestPatientAt),
                    'messages'         => $messages,
                    'patient_snapshot' => $snapshot,
                ]);
                exit;
            }

            // Staff list: strictly restricted to the staff member's designated department
            if ($staff['role'] === 'staff') {
                if ($staff['department'] === '' || $staff['dept_bucket'] === '') {
                    $rawRows = [];
                } else {
                    $allowedDeptLower = match ($staff['dept_bucket']) {
                        'psychiatry' => ['psychiatry', 'opu psychiatry'],
                        'neurology'  => ['neurology'],
                        'general'    => ['general medical', 'general'],
                        default      => [strtolower($staff['department'])],
                    };
                    $ph = implode(',', array_fill(0, count($allowedDeptLower), '?'));
                    $stmt = $pdo->prepare("
                        SELECT * FROM online_inquiries
                        WHERE LOWER(TRIM(department)) IN ({$ph})
                        ORDER BY CASE WHEN status = 'open' THEN 0 WHEN status = 'answered' THEN 1 ELSE 2 END,
                                 staff_unread DESC,
                                 last_message_at DESC,
                                 id DESC
                    ");
                    $stmt->execute($allowedDeptLower);
                    $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
            } else {
                $stmt = $pdo->query("
                    SELECT * FROM online_inquiries
                    ORDER BY CASE WHEN status = 'open' THEN 0 WHEN status = 'answered' THEN 1 ELSE 2 END,
                             staff_unread DESC,
                             last_message_at DESC,
                             id DESC
                ");
                $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
            $patientMsgMap = inqLatestPatientMessageMap($pdo, array_column($rawRows, 'id'));
            $rows = array_map(
                static fn($r) => inqFormatRow($r, $patientMsgMap[(int)$r['id']] ?? null),
                $rawRows
            );
            $openCount        = count(array_filter($rows, static fn($x) => $x['status_key'] === 'open'));
            $overdueOpenCount = count(array_filter($rows, static fn($x) => !empty($x['sla_overdue'])));
            $unreadCount      = count(array_filter($rows, static fn($x) => $x['staff_unread']));

            echo json_encode([
                'success'            => true,
                'inquiries'          => $rows,
                'open_count'         => $openCount,
                'overdue_open_count' => $overdueOpenCount,
                'unread_count'       => $unreadCount,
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
            $rawMsgs = $mStmt->fetchAll(PDO::FETCH_ASSOC);
            $messages = array_map('inqFormatMessage', $rawMsgs);
            $latestPatientAt = null;
            foreach ($rawMsgs as $rm) {
                if (strtolower(trim((string)($rm['sender_role'] ?? ''))) === 'patient') {
                    $latestPatientAt = (string)($rm['created_at'] ?? '');
                }
            }

            echo json_encode([
                'success'  => true,
                'inquiry'  => inqFormatRow($row, $latestPatientAt),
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
        $rawOwnRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $ownPatientMsgMap = inqLatestPatientMessageMap($pdo, array_column($rawOwnRows, 'id'));
        $rows = array_map(
            static fn($r) => inqFormatRow($r, $ownPatientMsgMap[(int)$r['id']] ?? null),
            $rawOwnRows
        );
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
                    'message' => 'You already have 2 active (Open) inquiries. Please wait for clinic staff to answer or resolve an existing inquiry before submitting another.'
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

            $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ?");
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
            if (in_array(strtolower((string)$row['status']), ['closed', 'resolved'], true)) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'This inquiry has been marked as resolved and can no longer receive replies.']);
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

            $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ?");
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
            if ($staff['role'] === 'staff') {
                $rowBucket = inqDeptBucket((string)$row['department']);
                if ($staff['dept_bucket'] === '' || $rowBucket !== $staff['dept_bucket']) {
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
                if ($nextStatus === 'resolved') $nextStatus = 'closed';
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

                $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ?");
                $rowStmt->execute([$inqId]);
                $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
                $mStmt->execute([$inqId]);

                // Flush JSON response immediately before non-blocking Inquiry Reply Alert email
                respondOkAndContinue([
                    'message'  => $nextStatus === 'closed' ? 'Reply posted and inquiry resolved.' : 'Reply sent to patient.',
                    'inquiry'  => inqFormatRow($rowStmt->fetch(PDO::FETCH_ASSOC)),
                    'messages' => array_map('inqFormatMessage', $mStmt->fetchAll(PDO::FETCH_ASSOC)),
                ]);

                if (!empty($row['patient_email'])) {
                    try {
                        require_once __DIR__ . '/config/settings_helper.php';
                        if ((bool)getSettingValue($pdo, 'email_inquiry_reply_enabled', true)) {
                            require_once __DIR__ . '/services/EmailService.php';
                            EmailService::sendInquiryReplyEmail(
                                (string)$row['patient_email'],
                                (string)($row['patient_name'] ?? 'Patient'),
                                (string)($row['reference_no'] ?? ('INQ-' . $inqId)),
                                (string)($row['subject'] ?? 'Outpatient Inquiry'),
                                inqPreview($message),
                                $pdo
                            );
                        }
                    } catch (Throwable $emailErr) {
                        error_log('[inquiries.php staff_reply] Email alert error: ' . $emailErr->getMessage());
                    }
                }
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

                $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ?");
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
                if ($nextStatus === 'resolved') $nextStatus = 'closed';
                if (!in_array($nextStatus, ['open', 'answered', 'closed'], true)) {
                    http_response_code(422);
                    echo json_encode(['success' => false, 'message' => 'Status must be open, answered, or resolved.']);
                    exit;
                }

                $statusLabel = $nextStatus === 'closed' ? 'Resolved' : ucfirst($nextStatus);
                $pdo->beginTransaction();
                if ($nextStatus !== strtolower((string)$row['status'])) {
                    $pdo->prepare("
                        INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
                        VALUES (?, 'system', ?, ?, ?)
                    ")->execute([$inqId, $staff['name'], "Status updated to {$statusLabel} by {$staff['name']}.", $nowStr]);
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

                $rowStmt = $pdo->prepare("SELECT * FROM online_inquiries WHERE id = ?");
                $rowStmt->execute([$inqId]);
                $mStmt = $pdo->prepare("SELECT * FROM online_inquiry_messages WHERE inquiry_id = ? ORDER BY id ASC");
                $mStmt->execute([$inqId]);

                echo json_encode([
                    'success'  => true,
                    'message'  => 'Inquiry marked as ' . $statusLabel . '.',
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

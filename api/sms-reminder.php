<?php
declare(strict_types=1);

/**
 * api/sms-reminder.php
 * Hardware-Ready SMS Appointment Reminder & Transmission Log API (MMWGH LINGKOD).
 *
 * GET  /sdn/api/sms-reminder.php?scope=upcoming|tomorrow|all&logs_only=0|1&department=&q=
 * POST /sdn/api/sms-reminder.php
 *      { action: 'send_single', appointment_id, message_body? }
 *      { action: 'send_bulk_tomorrow' }
 */

date_default_timezone_set('Asia/Manila');
@ini_set('display_errors', '0');

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/services/SmsService.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function smsEnsureLogsTable(PDO $pdo): void
{
    if (function_exists('dbIsPgsql') && dbIsPgsql()) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sms_logs (
                id BIGSERIAL PRIMARY KEY,
                appointment_id INTEGER NULL,
                patient_id VARCHAR(64) NOT NULL,
                reference_no VARCHAR(64) NULL,
                recipient_name VARCHAR(160) NOT NULL,
                mobile_number VARCHAR(24) NOT NULL,
                department VARCHAR(100) NULL,
                appointment_date DATE NULL,
                time_slot VARCHAR(80) NULL,
                message_body TEXT NOT NULL,
                gateway_mode VARCHAR(32) NOT NULL DEFAULT 'SIMULATION',
                status VARCHAR(40) NOT NULL DEFAULT 'Sent (Simulated)',
                gateway_response VARCHAR(255) NULL,
                sent_by_staff_id VARCHAR(100) NULL,
                sent_by_name VARCHAR(160) NULL,
                sent_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
            )
        ");
        @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_sms_logs_appt_sent ON sms_logs (appointment_id, sent_at DESC)");
        @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_sms_logs_patient_sent ON sms_logs (patient_id, sent_at DESC)");
        @$pdo->exec("CREATE INDEX IF NOT EXISTS idx_sms_logs_sent_at ON sms_logs (sent_at DESC)");
        return;
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sms_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            appointment_id INT NULL,
            patient_id VARCHAR(64) NOT NULL,
            reference_no VARCHAR(64) NULL,
            recipient_name VARCHAR(160) NOT NULL,
            mobile_number VARCHAR(24) NOT NULL,
            department VARCHAR(100) NULL,
            appointment_date DATE NULL,
            time_slot VARCHAR(80) NULL,
            message_body TEXT NOT NULL,
            gateway_mode VARCHAR(32) NOT NULL DEFAULT 'SIMULATION',
            status VARCHAR(40) NOT NULL DEFAULT 'Sent (Simulated)',
            gateway_response VARCHAR(255) NULL,
            sent_by_staff_id VARCHAR(100) NULL,
            sent_by_name VARCHAR(160) NULL,
            sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sms_logs_appt_sent (appointment_id, sent_at),
            INDEX idx_sms_logs_patient_sent (patient_id, sent_at),
            INDEX idx_sms_logs_sent_at (sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function smsResolveDeptBucket(string $dept): string
{
    $d = strtolower(trim($dept));
    if ($d === '') return '';
    if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'psychiatry';
    if (str_contains($d, 'neuro')) return 'neurology';
    if (str_contains($d, 'general') || str_contains($d, 'med')) return 'general';
    return $d;
}

function smsFormatDeptLabel(string $dept): string
{
    $bucket = smsResolveDeptBucket($dept);
    return match ($bucket) {
        'psychiatry' => 'Psychiatry',
        'neurology'  => 'Neurology',
        'general'    => 'General Medical',
        default      => trim($dept) !== '' ? trim($dept) : 'Outpatient Department',
    };
}

/**
 * Normalize Philippine mobile numbers into E.164 format (+639XXXXXXXXX).
 */
function normalizePhMobileToE164(?string $raw): ?string
{
    if ($raw === null) return null;
    $digits = preg_replace('/[^0-9]/', '', $raw);
    if (!is_string($digits) || $digits === '') return null;

    if (strlen($digits) === 11 && str_starts_with($digits, '09')) {
        return '+63' . substr($digits, 1);
    }
    if (strlen($digits) === 12 && str_starts_with($digits, '639')) {
        return '+' . $digits;
    }
    if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
        return '+63' . $digits;
    }
    return null;
}

function smsIsOtherPatient(array $row): bool
{
    $rec = strtolower(trim((string)($row['appointment_recipient'] ?? '')));
    return in_array($rec, ['other patient', 'someone else / dependent'], true);
}

/**
 * Resolve the standardized MMWGH reminder message for a confirmed appointment.
 */
function buildMmWghReminderMessage(array $appt): string
{
    $patientName = trim((string)($appt['full_name'] ?? 'Patient')) ?: 'Patient';
    $deptLabel   = smsFormatDeptLabel((string)($appt['department'] ?? ''));
    $refNo       = trim((string)($appt['reference_no'] ?? '')) ?: trim((string)($appt['patient_id'] ?? ''));
    $dateRaw     = trim((string)($appt['appointment_date'] ?? ''));
    $dateFmt     = $dateRaw !== '' ? date('M j, Y', strtotime($dateRaw)) : 'your scheduled date';
    $timeSlot    = trim((string)($appt['preferred_time_slot'] ?? ''));
    if ($timeSlot === '') {
        $schedTime = trim((string)($appt['scheduled_time'] ?? ''));
        $timeSlot  = $schedTime !== '' ? date('g:i A', strtotime($schedTime)) : '8:00 AM';
    }

    return "MMWGH LINGKOD Reminder: Good day {$patientName}, your {$deptLabel} consultation ({$refNo}) is scheduled on {$dateFmt}, {$timeSlot}. Please arrive 15 mins early and bring your Patient ID / Slip.";
}

function smsGatewayInfo(): array
{
    $rawMode = strtoupper(trim((string)(envValue('SMS_GATEWAY_MODE', 'SIMULATION') ?? 'SIMULATION')));
    if (!in_array($rawMode, ['SIMULATION', 'GSM_MODEM', 'SMS_API'], true)) {
        $rawMode = 'SIMULATION';
    }

    if ($rawMode === 'GSM_MODEM') {
        return [
            'mode'    => 'GSM_MODEM',
            'label'   => 'Ready (GSM Hardware Modem)',
            'tooltip' => 'Connected to local USB GSM serial modem transport via sendViaGateway().',
        ];
    }
    if ($rawMode === 'SMS_API') {
        $apiKey = trim((string)(envValue('SMS_API_KEY', envValue('SEMAPHORE_API_KEY', '')) ?? ''));
        $live = $apiKey !== '' && !str_starts_with($apiKey, 'PLACEHOLDER');
        return [
            'mode'    => $live ? 'SMS_API' : 'SIMULATION',
            'label'   => $live ? 'Ready (Cloud SMS API)' : 'Ready (Simulation / Outbox Mode)',
            'tooltip' => $live
                ? 'Active cloud SMS API gateway via SmsService.'
                : 'Hardware-ready simulation outbox. Physical USB GSM modem or SMS API can be plugged into sendViaGateway() without changing UI or database code.',
        ];
    }

    return [
        'mode'    => 'SIMULATION',
        'label'   => 'Ready (Simulation / Outbox Mode)',
        'tooltip' => 'Hardware-ready simulation outbox. Physical USB GSM modem or SMS API can be plugged into sendViaGateway() without changing UI or database code.',
    ];
}

/**
 * Modular Hardware-Ready Gateway Adapter.
 * Swap or configure physical USB GSM modem (AT commands) or Cloud SMS API here alone.
 *
 * @return array{ok:bool, gateway_mode:string, status:string, gateway_response:string}
 */
function sendViaGateway(string $number, string $message): array
{
    $e164 = normalizePhMobileToE164($number);
    if ($e164 === null) {
        return [
            'ok'               => false,
            'gateway_mode'     => 'SIMULATION',
            'status'           => 'Failed',
            'gateway_response' => 'Invalid Philippine mobile number (expected +639XXXXXXXXX).',
        ];
    }

    $info = smsGatewayInfo();
    $mode = $info['mode'];

    if ($mode === 'SMS_API') {
        $ok = SmsService::sendSms($e164, $message);
        return [
            'ok'               => $ok,
            'gateway_mode'     => 'SMS_API',
            'status'           => $ok ? 'Sent' : 'Failed',
            'gateway_response' => $ok ? 'API-200 · Accepted by SMS provider' : 'API-ERR · Provider rejected or unreachable',
        ];
    }

    if ($mode === 'GSM_MODEM') {
        try {
            require_once __DIR__ . '/sms/bootstrap.php';
            $queueId = sms_enqueue_outgoing(sms_db(), $e164, $message);
            return [
                'ok'               => true,
                'queue_id'         => $queueId,
                'gateway_mode'     => 'GSM_MODEM',
                'status'           => 'Queued',
                'gateway_response' => "GSM-Q#{$queueId} · Queued for USB GSM modem dispatch",
            ];
        } catch (Throwable $e) {
            error_log('[api/sms-reminder.php] GSM queue insert failed: ' . $e->getMessage());
            return [
                'ok'               => false,
                'gateway_mode'     => 'GSM_MODEM',
                'status'           => 'Failed',
                'gateway_response' => 'GSM-ERR · Failed to queue message in outgoing_sms',
            ];
        }
    }

    // Hardware-Ready Simulation / Outbox Mode
    $simRef = 'SIM-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    $logLine = sprintf('[%s] [SMS-OUTBOX %s] To: %s | Len: %d | %s', date('Y-m-d H:i:s'), $simRef, $e164, strlen($message), $message);
    if (getenv('VERCEL') === '1') {
        error_log($logLine);
    } else {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }
        @file_put_contents($logDir . '/sms_simulated.log', $logLine . "\n", FILE_APPEND);
    }

    return [
        'ok'               => true,
        'gateway_mode'     => 'SIMULATION',
        'status'           => 'Sent (Simulated)',
        'gateway_response' => "{$simRef} · Recorded in hardware-ready outbox",
    ];
}

function smsResolveActorContext(PDO $pdo): array
{
    requireAuth();
    $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
    if (!in_array($role, ['staff', 'admin', 'superadmin'], true)) {
        respondErr('Access denied. Staff or Administrator authentication required.', 403);
    }
    $username = trim((string)($_SESSION['user'] ?? 'staff'));
    $userId   = isset($_SESSION['user_id']) ? (string)$_SESSION['user_id'] : $username;
    $fullName = trim((string)($_SESSION['full_name'] ?? ''));
    $dept     = trim((string)($_SESSION['department'] ?? ''));

    if ($fullName === '' || ($role === 'staff' && $dept === '')) {
        try {
            $stmt = $pdo->prepare("SELECT id, full_name, department FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $u = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                if ($fullName === '' && !empty($u['full_name'])) $fullName = trim((string)$u['full_name']);
                if ($dept === '' && !empty($u['department'])) $dept = trim((string)$u['department']);
                if (!empty($u['id'])) $userId = (string)$u['id'];
            }
        } catch (Throwable $ignore) {}
    }

    return [
        'role'        => $role,
        'username'    => $username,
        'staff_id'    => $userId !== '' ? $userId : $username,
        'name'        => $fullName !== '' ? $fullName : ucwords(str_replace(['.', '_'], ' ', $username)),
        'department'  => $dept,
        'dept_bucket' => $role === 'staff' ? smsResolveDeptBucket($dept) : '',
    ];
}

/**
 * Batch-resolve guardian/account-holder phone numbers for dependent ("Other Patient") rows.
 */
function smsResolveGuardianContacts(PDO $pdo, array $rows): array
{
    $needUserIds = [];
    $needEmails  = [];
    foreach ($rows as $r) {
        if (normalizePhMobileToE164($r['contact_number'] ?? null) !== null) continue;
        if (!empty($r['user_id'])) $needUserIds[(int)$r['user_id']] = true;
        $em = strtolower(trim((string)($r['email'] ?? '')));
        if ($em !== '') $needEmails[$em] = true;
    }
    if (!$needUserIds && !$needEmails) {
        return ['by_user_id' => [], 'by_email' => []];
    }

    $byUserId = [];
    $byEmail  = [];
    $clauses  = [];
    $params   = [];
    if ($needUserIds) {
        $uids = array_keys($needUserIds);
        $clauses[] = 'user_id IN (' . implode(',', array_fill(0, count($uids), '?')) . ')';
        $params = array_merge($params, $uids);
    }
    if ($needEmails) {
        $ems = array_keys($needEmails);
        $clauses[] = 'LOWER(TRIM(email)) IN (' . implode(',', array_fill(0, count($ems), '?')) . ')';
        $params = array_merge($params, $ems);
    }

    try {
        $stmt = $pdo->prepare("
            SELECT user_id, email, full_name, contact_number
            FROM patients
            WHERE (" . implode(' OR ', $clauses) . ")
              AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
              AND contact_number IS NOT NULL AND contact_number <> ''
            ORDER BY id DESC
        ");
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $g) {
            $e164 = normalizePhMobileToE164($g['contact_number'] ?? null);
            if ($e164 === null) continue;
            $uid = !empty($g['user_id']) ? (int)$g['user_id'] : 0;
            $em  = strtolower(trim((string)($g['email'] ?? '')));
            $meta = ['mobile' => $e164, 'name' => trim((string)($g['full_name'] ?? ''))];
            if ($uid > 0 && !isset($byUserId[$uid])) $byUserId[$uid] = $meta;
            if ($em !== '' && !isset($byEmail[$em])) $byEmail[$em] = $meta;
        }
    } catch (Throwable $ignore) {}

    return ['by_user_id' => $byUserId, 'by_email' => $byEmail];
}

function smsResolveRowMobile(array $row, array $guardianLookup): array
{
    $direct = normalizePhMobileToE164($row['contact_number'] ?? null);
    if ($direct !== null) {
        return [
            'mobile'         => $direct,
            'contact_source' => smsIsOtherPatient($row) ? 'dependent' : 'patient',
            'guardian_name'  => null,
        ];
    }

    $uid = !empty($row['user_id']) ? (int)$row['user_id'] : 0;
    $em  = strtolower(trim((string)($row['email'] ?? '')));
    if ($uid > 0 && isset($guardianLookup['by_user_id'][$uid])) {
        $g = $guardianLookup['by_user_id'][$uid];
        return [
            'mobile'         => $g['mobile'],
            'contact_source' => 'guardian',
            'guardian_name'  => $g['name'] ?: 'Account Holder',
        ];
    }
    if ($em !== '' && isset($guardianLookup['by_email'][$em])) {
        $g = $guardianLookup['by_email'][$em];
        return [
            'mobile'         => $g['mobile'],
            'contact_source' => 'guardian',
            'guardian_name'  => $g['name'] ?: 'Account Holder',
        ];
    }

    return [
        'mobile'         => null,
        'contact_source' => 'missing',
        'guardian_name'  => null,
    ];
}

function smsBuildReminderItem(array $row, array $guardianLookup, array $logStatsByApptId, array $logStatsByPid, string $tomorrowYmd): array
{
    $apptId = (int)$row['id'];
    $pid    = trim((string)($row['patient_id'] ?? ''));
    $refNo  = trim((string)($row['reference_no'] ?? '')) ?: $pid;
    $dept   = smsFormatDeptLabel((string)($row['department'] ?? ''));
    $dateRaw = substr(trim((string)($row['appointment_date'] ?? '')), 0, 10);
    $timeSlot = trim((string)($row['preferred_time_slot'] ?? ''));
    if ($timeSlot === '') {
        $st = trim((string)($row['scheduled_time'] ?? ''));
        $timeSlot = $st !== '' ? date('g:i A', strtotime($st)) : '8:00 AM';
    }
    $mode = trim((string)($row['consultation_mode'] ?? 'Face-to-Face'));
    if ($mode === '' || strcasecmp($mode, 'In-Person') === 0) $mode = 'Face-to-Face';

    $contact = smsResolveRowMobile($row, $guardianLookup);
    $stat    = $logStatsByApptId[$apptId] ?? ($pid !== '' ? ($logStatsByPid[$pid] ?? null) : null);
    $remindedAt = $stat['last_sent_at'] ?? (!empty($row['reminder_sent_at']) ? (string)$row['reminder_sent_at'] : null);
    $isReminded = ($stat !== null && (int)$stat['sent_count'] > 0)
        || strcasecmp(trim((string)($row['reminder_status'] ?? '')), 'Sent') === 0;

    $defaultMsg = buildMmWghReminderMessage($row);
    $smsUri = $contact['mobile'] !== null
        ? ('sms:' . $contact['mobile'] . '?body=' . rawurlencode($defaultMsg))
        : null;

    return [
        'appointment_id'     => $apptId,
        'patient_id'         => $pid,
        'reference_no'       => $refNo,
        'patient_name'       => trim((string)($row['full_name'] ?? 'Patient')),
        'is_other_patient'   => smsIsOtherPatient($row),
        'mobile_number'      => $contact['mobile'],
        'raw_contact'        => trim((string)($row['contact_number'] ?? '')),
        'contact_source'     => $contact['contact_source'],
        'guardian_name'      => $contact['guardian_name'],
        'department'         => $dept,
        'appointment_date'   => $dateRaw,
        'appointment_date_formatted' => $dateRaw !== '' ? date('M j, Y', strtotime($dateRaw)) : '',
        'is_tomorrow'        => ($dateRaw === $tomorrowYmd),
        'time_slot'          => $timeSlot,
        'consultation_mode'  => $mode,
        'assigned_doctor'    => trim((string)($row['assigned_doctor'] ?? '')),
        'status'             => strtolower(trim((string)($row['status'] ?? 'approved'))),
        'is_reminded'        => $isReminded,
        'reminder_count'     => $stat ? (int)$stat['sent_count'] : ($isReminded ? 1 : 0),
        'last_reminded_at'   => $remindedAt,
        'last_reminded_label'=> $remindedAt ? date('M j, Y g:i A', strtotime($remindedAt)) : null,
        'default_message'    => $defaultMsg,
        'sms_uri'            => $smsUri,
    ];
}

function smsRecordAndSend(PDO $pdo, array $row, array $guardianLookup, array $actor, ?string $customMessage = null): array
{
    $contact = smsResolveRowMobile($row, $guardianLookup);
    if ($contact['mobile'] === null) {
        return [
            'ok'      => false,
            'message' => 'No valid Philippine mobile number (+639XXXXXXXXX) on file for this patient or guardian.',
        ];
    }

    $messageBody = trim((string)($customMessage ?? ''));
    if ($messageBody === '') {
        $messageBody = buildMmWghReminderMessage($row);
    }
    $messageBody = mb_substr(strip_tags($messageBody), 0, 600);
    if ($messageBody === '') {
        return ['ok' => false, 'message' => 'Reminder message cannot be empty.'];
    }

    $dispatch = sendViaGateway($contact['mobile'], $messageBody);
    $nowStr   = date('Y-m-d H:i:s');
    $apptId   = (int)$row['id'];
    $pid      = trim((string)($row['patient_id'] ?? ''));
    $refNo    = trim((string)($row['reference_no'] ?? '')) ?: $pid;
    $dept     = smsFormatDeptLabel((string)($row['department'] ?? ''));
    $dateRaw  = substr(trim((string)($row['appointment_date'] ?? '')), 0, 10) ?: null;
    $timeSlot = trim((string)($row['preferred_time_slot'] ?? ''));
    if ($timeSlot === '') {
        $st = trim((string)($row['scheduled_time'] ?? ''));
        $timeSlot = $st !== '' ? date('g:i A', strtotime($st)) : '8:00 AM';
    }
    $recipientName = trim((string)($row['full_name'] ?? 'Patient'));

    $logId = dbInsertGetId(
        $pdo,
        "INSERT INTO sms_logs (
            appointment_id, patient_id, reference_no, recipient_name, mobile_number,
            department, appointment_date, time_slot, message_body,
            gateway_mode, status, gateway_response, sent_by_staff_id, sent_by_name, sent_at
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        [
            $apptId > 0 ? $apptId : null,
            $pid,
            $refNo,
            $recipientName,
            $contact['mobile'],
            $dept,
            $dateRaw,
            $timeSlot,
            $messageBody,
            $dispatch['gateway_mode'],
            $dispatch['status'],
            $dispatch['gateway_response'],
            $actor['staff_id'],
            $actor['name'],
            $nowStr,
        ]
    );

    if (!empty($dispatch['queue_id']) && $logId > 0) {
        try {
            $pdo->prepare('UPDATE outgoing_sms SET sms_log_id = ? WHERE id = ?')
                ->execute([$logId, (int)$dispatch['queue_id']]);
        } catch (Throwable $ignoreLink) {}
    }

    if ($dispatch['ok']) {
        try {
            $pCols = dbTableColumns($pdo, 'patients');
            $updSets = [];
            $updVals = [];
            if (in_array('reminder_status', $pCols, true)) {
                $updSets[] = 'reminder_status = ?';
                $updVals[] = 'Sent';
            }
            if (in_array('reminder_sent_at', $pCols, true)) {
                $updSets[] = 'reminder_sent_at = ?';
                $updVals[] = $nowStr;
            }
            if ($updSets) {
                $updVals[] = $apptId;
                $pdo->prepare("UPDATE patients SET " . implode(', ', $updSets) . " WHERE id = ?")->execute($updVals);
            }
        } catch (Throwable $ignorePatUpd) {}

        // Mirror to activity_logs for Admin Audit Trail visibility
        try {
            $pdo->prepare("INSERT INTO activity_logs (type, action, actor, details) VALUES (?, ?, ?, ?)")
                ->execute([
                    'info',
                    'SMS Reminder Sent',
                    $actor['name'],
                    "Sent SMS reminder ({$dispatch['status']}) to {$recipientName} ({$contact['mobile']}) for {$dept} visit {$refNo} on " . ($dateRaw ?: 'N/A') . ".",
                ]);
        } catch (Throwable $ignoreAudit) {}
    }

    return [
        'ok'               => $dispatch['ok'],
        'log_id'           => $logId,
        'appointment_id'   => $apptId,
        'patient_id'       => $pid,
        'reference_no'     => $refNo,
        'recipient_name'   => $recipientName,
        'mobile_number'    => $contact['mobile'],
        'department'       => $dept,
        'appointment_date' => $dateRaw,
        'time_slot'        => $timeSlot,
        'message_body'     => $messageBody,
        'gateway_mode'     => $dispatch['gateway_mode'],
        'status'           => $dispatch['status'],
        'gateway_response' => $dispatch['gateway_response'],
        'sent_by_staff_id' => $actor['staff_id'],
        'sent_by_name'     => $actor['name'],
        'sent_at'          => $nowStr,
        'sent_at_label'    => date('M j, Y g:i A', strtotime($nowStr)),
    ];
}

if (defined('SMS_REMINDER_LIBRARY_ONLY') && SMS_REMINDER_LIBRARY_ONLY === true) {
    return;
}

try {
    $actor = smsResolveActorContext($pdo);
    smsEnsureLogsTable($pdo);

    $method      = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $todayYmd    = date('Y-m-d');
    $tomorrowYmd = date('Y-m-d', strtotime('+1 day'));

    // ── GET: Upcoming confirmed appointments + SMS transmission logs ────────
    if ($method === 'GET') {
        session_write_close();

        $scope      = strtolower(trim((string)($_GET['scope'] ?? 'upcoming')));
        $deptFilter = trim((string)($_GET['department'] ?? ''));
        $searchQ    = strtolower(trim((string)($_GET['q'] ?? '')));
        $logsOnly   = !empty($_GET['logs_only']);
        $limitLogs  = min(200, max(20, (int)($_GET['limit'] ?? 100)));

        $effectiveBucket = $actor['role'] === 'staff'
            ? $actor['dept_bucket']
            : ($deptFilter !== '' && strtolower($deptFilter) !== 'all' ? smsResolveDeptBucket($deptFilter) : '');

        $deptFilterMatches = static function(string $rowDept) use ($effectiveBucket): bool {
            if ($effectiveBucket === '') return true;
            return smsResolveDeptBucket($rowDept) === $effectiveBucket;
        };

        // Fetch SMS logs
        $logStmt = $pdo->query("SELECT * FROM sms_logs ORDER BY sent_at DESC, id DESC LIMIT {$limitLogs}");
        $rawLogs = $logStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $logs = [];
        $sentTodayCount = 0;
        $logStatsByApptId = [];
        $logStatsByPid    = [];

        // Aggregate all successful/simulated reminder stats for upcoming window
        $statStmt = $pdo->query("
            SELECT appointment_id, patient_id, COUNT(*) AS sent_count, MAX(sent_at) AS last_sent_at
            FROM sms_logs
            WHERE LOWER(COALESCE(status, '')) <> 'failed'
            GROUP BY appointment_id, patient_id
        ");
        foreach ($statStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $stRow) {
            $aId = !empty($stRow['appointment_id']) ? (int)$stRow['appointment_id'] : 0;
            $pId = trim((string)($stRow['patient_id'] ?? ''));
            $entry = [
                'sent_count'   => (int)$stRow['sent_count'],
                'last_sent_at' => (string)$stRow['last_sent_at'],
            ];
            if ($aId > 0) $logStatsByApptId[$aId] = $entry;
            if ($pId !== '' && (!isset($logStatsByPid[$pId]) || $entry['last_sent_at'] > $logStatsByPid[$pId]['last_sent_at'])) {
                $logStatsByPid[$pId] = $entry;
            }
        }

        foreach ($rawLogs as $lg) {
            if (!$deptFilterMatches((string)($lg['department'] ?? ''))) continue;
            $sentTs = strtotime((string)($lg['sent_at'] ?? '')) ?: time();
            if (date('Y-m-d', $sentTs) === $todayYmd && strtolower((string)($lg['status'] ?? '')) !== 'failed') {
                $sentTodayCount++;
            }
            if ($searchQ !== '') {
                $hay = strtolower(
                    ($lg['recipient_name'] ?? '') . ' ' .
                    ($lg['mobile_number'] ?? '') . ' ' .
                    ($lg['reference_no'] ?? '') . ' ' .
                    ($lg['patient_id'] ?? '') . ' ' .
                    ($lg['department'] ?? '') . ' ' .
                    ($lg['sent_by_name'] ?? '') . ' ' .
                    ($lg['message_body'] ?? '')
                );
                if (!str_contains($hay, $searchQ)) continue;
            }
            $logs[] = [
                'id'               => (int)$lg['id'],
                'appointment_id'   => !empty($lg['appointment_id']) ? (int)$lg['appointment_id'] : null,
                'patient_id'       => (string)($lg['patient_id'] ?? ''),
                'reference_no'     => (string)($lg['reference_no'] ?? ($lg['patient_id'] ?? '')),
                'recipient_name'   => (string)($lg['recipient_name'] ?? ''),
                'mobile_number'    => (string)($lg['mobile_number'] ?? ''),
                'department'       => smsFormatDeptLabel((string)($lg['department'] ?? '')),
                'appointment_date' => !empty($lg['appointment_date']) ? substr((string)$lg['appointment_date'], 0, 10) : null,
                'appointment_date_formatted' => !empty($lg['appointment_date']) ? date('M j, Y', strtotime((string)$lg['appointment_date'])) : '—',
                'time_slot'        => (string)($lg['time_slot'] ?? ''),
                'message_body'     => (string)($lg['message_body'] ?? ''),
                'gateway_mode'     => (string)($lg['gateway_mode'] ?? 'SIMULATION'),
                'status'           => (string)($lg['status'] ?? 'Sent (Simulated)'),
                'gateway_response' => (string)($lg['gateway_response'] ?? ''),
                'sent_by_staff_id' => (string)($lg['sent_by_staff_id'] ?? ''),
                'sent_by_name'     => (string)($lg['sent_by_name'] ?? ($lg['sent_by_staff_id'] ?? 'Staff')),
                'sent_at'          => (string)($lg['sent_at'] ?? ''),
                'sent_at_label'    => date('M j, Y g:i A', $sentTs),
            ];
        }

        if ($logsOnly) {
            respondOk([
                'gateway'    => smsGatewayInfo(),
                'sent_today' => $sentTodayCount,
                'logs'       => $logs,
            ]);
        }

        // Fetch upcoming confirmed appointments
        $pCols = dbTableColumns($pdo, 'patients');
        $hasInquiryOnly   = in_array('inquiry_only', $pCols, true);
        $hasRemStatus     = in_array('reminder_status', $pCols, true);
        $hasRemSentAt     = in_array('reminder_sent_at', $pCols, true);
        $hasRecipient     = in_array('appointment_recipient', $pCols, true);
        $hasRefNo         = in_array('reference_no', $pCols, true);

        $selExtra = [
            $hasRefNo ? 'reference_no' : 'NULL AS reference_no',
            $hasRecipient ? 'appointment_recipient' : "'Patient (Me)' AS appointment_recipient",
            $hasRemStatus ? 'reminder_status' : 'NULL AS reminder_status',
            $hasRemSentAt ? 'reminder_sent_at' : 'NULL AS reminder_sent_at',
        ];
        $inqWhere = $hasInquiryOnly
            ? "AND COALESCE(inquiry_only, 0) = 0 AND LOWER(COALESCE(consultation_nature, '')) <> 'general inquiry'"
            : "AND LOWER(COALESCE(consultation_nature, '')) <> 'general inquiry'";

        $stmtAppts = $pdo->prepare("
            SELECT id, patient_id, user_id, full_name, email, contact_number, department,
                   appointment_date, scheduled_time, preferred_time_slot, consultation_mode,
                   assigned_doctor, status, " . implode(', ', $selExtra) . "
            FROM patients
            WHERE LOWER(COALESCE(status, '')) IN ('approved', 'confirmed', 'scheduled', 'rescheduled')
              AND appointment_date >= ?
              {$inqWhere}
            ORDER BY appointment_date ASC, scheduled_time ASC, id ASC
        ");
        $stmtAppts->execute([$todayYmd]);
        $rawAppts = array_values(array_filter(
            $stmtAppts->fetchAll(PDO::FETCH_ASSOC) ?: [],
            static fn($r) => $deptFilterMatches((string)($r['department'] ?? ''))
        ));

        $guardianLookup = smsResolveGuardianContacts($pdo, $rawAppts);
        $appointments   = [];
        $tomorrowUnreminded = 0;
        $pendingCount   = 0;
        $remindedCount  = 0;

        foreach ($rawAppts as $r) {
            $item = smsBuildReminderItem($r, $guardianLookup, $logStatsByApptId, $logStatsByPid, $tomorrowYmd);
            if ($item['is_reminded']) {
                $remindedCount++;
            } else {
                $pendingCount++;
                if ($item['is_tomorrow'] && $item['mobile_number'] !== null) {
                    $tomorrowUnreminded++;
                }
            }
            if ($scope === 'tomorrow' && !$item['is_tomorrow']) continue;
            if ($scope === 'pending' && $item['is_reminded']) continue;
            if ($scope === 'reminded' && !$item['is_reminded']) continue;
            $appointments[] = $item;
        }

        respondOk([
            'gateway' => smsGatewayInfo(),
            'today'   => $todayYmd,
            'tomorrow'=> $tomorrowYmd,
            'counts'  => [
                'total_confirmed'     => count($rawAppts),
                'tomorrow_unreminded' => $tomorrowUnreminded,
                'pending_count'       => $pendingCount,
                'reminded_count'      => $remindedCount,
                'sent_today'          => $sentTodayCount,
            ],
            'appointments' => $appointments,
            'logs'         => $logs,
        ]);
    }

    // ── POST: Dispatch single or bulk SMS reminder ──────────────────────────
    if ($method === 'POST') {
        $raw  = file_get_contents('php://input');
        $body = json_decode((string)$raw, true);
        if (!is_array($body)) $body = $_POST;
        requireCsrfToken($body);

        $action = strtolower(trim((string)($body['action'] ?? 'send_single')));

        if ($action === 'send_single') {
            $apptId    = (int)($body['appointment_id'] ?? 0);
            $patientId = trim((string)($body['patient_id'] ?? ''));
            $customMsg = isset($body['message_body']) ? (string)$body['message_body'] : null;

            if ($apptId <= 0 && $patientId === '') {
                respondErr('appointment_id or patient_id is required.', 422);
            }

            if ($apptId > 0) {
                $stmt = $pdo->prepare("SELECT * FROM patients WHERE id = ? LIMIT 1");
                $stmt->execute([$apptId]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM patients WHERE patient_id = ? ORDER BY id DESC LIMIT 1");
                $stmt->execute([$patientId]);
            }
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                respondErr('Confirmed appointment record not found.', 404);
            }
            if ($actor['role'] === 'staff' && $actor['dept_bucket'] !== '' && smsResolveDeptBucket((string)($row['department'] ?? '')) !== $actor['dept_bucket']) {
                respondErr('This appointment belongs to another department.', 403);
            }
            $stLower = strtolower(trim((string)($row['status'] ?? '')));
            if (!in_array($stLower, ['approved', 'confirmed', 'scheduled', 'rescheduled'], true)) {
                respondErr('SMS reminders can only be sent for confirmed appointments.', 422);
            }

            $guardianLookup = smsResolveGuardianContacts($pdo, [$row]);
            $result = smsRecordAndSend($pdo, $row, $guardianLookup, $actor, $customMsg);
            if (!$result['ok']) {
                respondErr($result['message'] ?? $result['gateway_response'] ?? 'Failed to send SMS reminder.', 422);
            }

            respondOk([
                'message' => "Reminder dispatched ({$result['status']}) to {$result['recipient_name']} ({$result['mobile_number']}).",
                'log'     => $result,
            ]);
        }

        if ($action === 'send_selected') {
            $rawIds = $body['appointment_ids'] ?? [];
            if (!is_array($rawIds)) $rawIds = [];
            $apptIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn($v) => $v > 0)));
            if (empty($apptIds)) {
                respondErr('Select at least one confirmed appointment to send reminders.', 422);
            }
            if (count($apptIds) > 100) {
                $apptIds = array_slice($apptIds, 0, 100);
            }

            $placeholders = implode(',', array_fill(0, count($apptIds), '?'));
            $stmt = $pdo->prepare("SELECT * FROM patients WHERE id IN ({$placeholders}) ORDER BY appointment_date ASC, scheduled_time ASC, id ASC");
            $stmt->execute($apptIds);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            if ($actor['role'] === 'staff' && $actor['dept_bucket'] !== '') {
                $rows = array_values(array_filter(
                    $rows,
                    static fn($r) => smsResolveDeptBucket((string)($r['department'] ?? '')) === $actor['dept_bucket']
                ));
            }
            $rows = array_values(array_filter(
                $rows,
                static fn($r) => in_array(strtolower(trim((string)($r['status'] ?? ''))), ['approved', 'confirmed', 'scheduled', 'rescheduled'], true)
            ));

            $guardianLookup = smsResolveGuardianContacts($pdo, $rows);
            $sentCount = 0;
            $skippedNoPhone = 0;
            $failedCount = 0;
            $dispatched = [];

            foreach ($rows as $row) {
                $contact = smsResolveRowMobile($row, $guardianLookup);
                if ($contact['mobile'] === null) {
                    $skippedNoPhone++;
                    continue;
                }
                $res = smsRecordAndSend($pdo, $row, $guardianLookup, $actor, null);
                if ($res['ok']) {
                    $sentCount++;
                    $dispatched[] = $res;
                } else {
                    $failedCount++;
                }
            }

            $summaryMsg = $sentCount > 0
                ? "Dispatched {$sentCount} selected SMS reminder" . ($sentCount === 1 ? '' : 's') . '.'
                : 'No reminders dispatched. Ensure selected patients have valid +639XXXXXXXXX mobile numbers.';

            respondOk([
                'message'          => $summaryMsg,
                'sent_count'       => $sentCount,
                'skipped_no_phone' => $skippedNoPhone,
                'failed_count'     => $failedCount,
                'dispatched'       => $dispatched,
            ]);
        }

        if ($action === 'send_bulk_tomorrow' || $action === 'send_bulk') {
            $pCols = dbTableColumns($pdo, 'patients');
            $hasInquiryOnly = in_array('inquiry_only', $pCols, true);
            $inqWhere = $hasInquiryOnly
                ? "AND COALESCE(inquiry_only, 0) = 0 AND LOWER(COALESCE(consultation_nature, '')) <> 'general inquiry'"
                : "AND LOWER(COALESCE(consultation_nature, '')) <> 'general inquiry'";

            $stmt = $pdo->prepare("
                SELECT * FROM patients
                WHERE LOWER(COALESCE(status, '')) IN ('approved', 'confirmed', 'scheduled', 'rescheduled')
                  AND appointment_date = ?
                  {$inqWhere}
                ORDER BY scheduled_time ASC, id ASC
            ");
            $stmt->execute([$tomorrowYmd]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if ($actor['role'] === 'staff' && $actor['dept_bucket'] !== '') {
                $rows = array_values(array_filter(
                    $rows,
                    static fn($r) => smsResolveDeptBucket((string)($r['department'] ?? '')) === $actor['dept_bucket']
                ));
            }

            // Determine already-reminded appointments so bulk send never spams patients
            $alreadySet = [];
            $statStmt = $pdo->prepare("
                SELECT appointment_id, patient_id
                FROM sms_logs
                WHERE appointment_date = ?
                  AND LOWER(COALESCE(status, '')) <> 'failed'
            ");
            $statStmt->execute([$tomorrowYmd]);
            foreach ($statStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $s) {
                if (!empty($s['appointment_id'])) $alreadySet['id:' . (int)$s['appointment_id']] = true;
                if (!empty($s['patient_id'])) $alreadySet['pid:' . trim((string)$s['patient_id'])] = true;
            }

            $guardianLookup = smsResolveGuardianContacts($pdo, $rows);
            $sentCount      = 0;
            $skippedReminded = 0;
            $skippedNoPhone  = 0;
            $failedCount    = 0;
            $dispatched     = [];

            foreach ($rows as $row) {
                $aId = (int)$row['id'];
                $pid = trim((string)($row['patient_id'] ?? ''));
                $already = isset($alreadySet['id:' . $aId])
                    || ($pid !== '' && isset($alreadySet['pid:' . $pid]))
                    || strcasecmp(trim((string)($row['reminder_status'] ?? '')), 'Sent') === 0;
                if ($already) {
                    $skippedReminded++;
                    continue;
                }
                $contact = smsResolveRowMobile($row, $guardianLookup);
                if ($contact['mobile'] === null) {
                    $skippedNoPhone++;
                    continue;
                }

                $res = smsRecordAndSend($pdo, $row, $guardianLookup, $actor, null);
                if ($res['ok']) {
                    $sentCount++;
                    $dispatched[] = $res;
                } else {
                    $failedCount++;
                }
            }

            $summaryMsg = $sentCount > 0
                ? "Dispatched {$sentCount} SMS reminder" . ($sentCount === 1 ? '' : 's') . " for tomorrow ({$tomorrowYmd})."
                : "No unreminded confirmed appointments with valid mobile numbers found for tomorrow ({$tomorrowYmd}).";

            respondOk([
                'message'          => $summaryMsg,
                'sent_count'       => $sentCount,
                'skipped_reminded' => $skippedReminded,
                'skipped_no_phone' => $skippedNoPhone,
                'failed_count'     => $failedCount,
                'dispatched'       => $dispatched,
            ]);
        }

        respondErr('Unsupported action.', 400);
    }

    respondErr('Method not allowed.', 405);
} catch (Throwable $e) {
    error_log('[api/sms-reminder.php] ' . $e->getMessage());
    respondErr('Unable to process SMS reminder request.', 500);
}

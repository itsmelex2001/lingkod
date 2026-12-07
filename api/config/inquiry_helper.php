<?php
/**
 * api/config/inquiry_helper.php
 * Shared online inquiry schema, normalization, reference generation, and creation helpers.
 * Used by both api/inquiries.php (My Inquiries / Staff Inquiries) and api/patient_book_appointment.php (Inquiry Only).
 */

if (!defined('INQ_ALLOWED_DEPTS')) {
    define('INQ_ALLOWED_DEPTS', ['General Medical', 'Psychiatry', 'Neurology', 'General Inquiry']);
}
if (!defined('INQ_CLINICAL_DEPTS')) {
    define('INQ_CLINICAL_DEPTS', ['General Medical', 'Psychiatry', 'Neurology']);
}
if (!defined('INQ_MAX_ACTIVE_OPEN')) {
    define('INQ_MAX_ACTIVE_OPEN', 2);
}
if (!defined('INQ_SLA_OPEN_HOURS')) {
    define('INQ_SLA_OPEN_HOURS', 24);
}
if (!defined('INQ_AUTO_RESOLVE_HOURS')) {
    define('INQ_AUTO_RESOLVE_HOURS', 72);
}
if (!defined('INQ_AUTO_RESOLVE_NOTE')) {
    define('INQ_AUTO_RESOLVE_NOTE', 'Auto-resolved after 72 hours of inactivity following staff response.');
}

if (!function_exists('inqNormalizeDept')) {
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
}

if (!function_exists('inqDeptBucket')) {
    function inqDeptBucket(string $dept): string
    {
        $d = strtolower(trim($dept));
        if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'psychiatry';
        if (str_contains($d, 'neuro')) return 'neurology';
        if (str_contains($d, 'general inquiry')) return 'general_inquiry';
        if (str_contains($d, 'general') || str_contains($d, 'medical')) return 'general';
        return $d;
    }
}

if (!function_exists('ensureOnlineInquiryTables')) {
    function ensureOnlineInquiryTables(PDO $pdo): void
    {
        static $ensured = false;
        if ($ensured) return;

        $driver = '';
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Throwable $ignore) {}

        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS online_inquiries (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    reference_no TEXT NOT NULL UNIQUE,
                    patient_key TEXT NOT NULL,
                    user_id INTEGER NULL,
                    patient_id TEXT NULL,
                    patient_name TEXT NOT NULL,
                    patient_email TEXT NULL,
                    patient_contact TEXT NULL,
                    department TEXT NOT NULL DEFAULT 'General Inquiry',
                    recommended_department TEXT NULL,
                    subject TEXT NOT NULL,
                    status TEXT NOT NULL DEFAULT 'open',
                    patient_unread INTEGER NOT NULL DEFAULT 0,
                    staff_unread INTEGER NOT NULL DEFAULT 1,
                    last_message_preview TEXT NULL,
                    last_message_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS online_inquiry_messages (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    inquiry_id INTEGER NOT NULL,
                    sender_role TEXT NOT NULL,
                    sender_name TEXT NOT NULL,
                    message TEXT NOT NULL,
                    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
                )
            ");
        } elseif (function_exists('dbIsPgsql') && dbIsPgsql()) {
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
}

if (!function_exists('inqGenerateReference')) {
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
}

if (!function_exists('inqPreview')) {
    function inqPreview(string $text): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        return mb_strlen($clean) > 180 ? mb_substr($clean, 0, 177) . '...' : $clean;
    }
}

if (!function_exists('inqResolvePatientContext')) {
    function inqResolvePatientContext(PDO $pdo): ?array
    {
        if (empty($_SESSION['patient_logged_in']) && function_exists('restoreSessionFromSignedCookie')) {
            restoreSessionFromSignedCookie($pdo, 'patient');
        }
        if (empty($_SESSION['patient_logged_in']) && !empty($_COOKIE['lingkod_patient_remember']) && function_exists('tryAutoLoginPatientFromCookie')) {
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
}

if (!function_exists('inqBuildPatientOwnershipWhere')) {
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
}

if (!function_exists('inqBuildBookingInquirySubjectAndMessage')) {
    function inqBuildBookingInquirySubjectAndMessage(
        string $chiefConcern,
        string $deptName,
        bool $isOtherPatient,
        string $patientFullName,
        string $relationship,
        string $contactNumber,
        string $gender,
        string $birthdate,
        string $existingConditions,
        string $currentMedications,
        string $referralSource
    ): array {
        $cleanConcern = trim(strip_tags($chiefConcern));
        $firstLine = trim(preg_replace('/\s+/', ' ', strtok($cleanConcern, "\r\n") ?: $cleanConcern) ?? $cleanConcern);
        $subjectBase = $firstLine !== '' ? $firstLine : "{$deptName} Inquiry";
        if (mb_strlen($subjectBase) > 120) {
            $cut = mb_substr($subjectBase, 0, 117);
            $lastSpace = mb_strrpos($cut, ' ');
            $subjectBase = ($lastSpace !== false && $lastSpace > 60 ? mb_substr($cut, 0, $lastSpace) : $cut) . '...';
        }
        if ($isOtherPatient && $patientFullName !== '' && mb_strlen($subjectBase) <= 115) {
            $subject = "{$subjectBase} (for {$patientFullName})";
            if (mb_strlen($subject) > 160) {
                $subject = mb_substr($subject, 0, 157) . '...';
            }
        } else {
            $subject = mb_substr($subjectBase, 0, 160);
        }

        $msgParts = [];
        if ($isOtherPatient && $patientFullName !== '') {
            $metaBits = [$patientFullName . ($relationship !== '' ? " ({$relationship})" : '')];
            if ($gender !== '') $metaBits[] = $gender;
            if ($birthdate !== '') $metaBits[] = "DOB: {$birthdate}";
            if ($contactNumber !== '') $metaBits[] = "Contact: {$contactNumber}";
            $msgParts[] = 'Inquiring for: ' . implode(' · ', $metaBits);
        }
        $msgParts[] = $cleanConcern;

        $extraLines = [];
        if ($existingConditions !== '') {
            $extraLines[] = 'Existing Conditions: ' . trim(strip_tags($existingConditions));
        }
        if ($currentMedications !== '') {
            $extraLines[] = 'Current Medications: ' . trim(strip_tags($currentMedications));
        }
        if ($referralSource !== '') {
            $extraLines[] = 'Referral Source: ' . trim(strip_tags($referralSource));
        }
        if (!empty($extraLines)) {
            $msgParts[] = implode("\n", $extraLines);
        }

        $message = implode("\n\n", $msgParts);
        if (mb_strlen($message) > 2000) {
            $message = mb_substr($message, 0, 1997) . '...';
        }

        return [
            'subject' => $subject,
            'message' => $message,
            'preview' => inqPreview($cleanConcern !== '' ? $cleanConcern : $message),
        ];
    }
}

if (!function_exists('inqInsertOnlineInquiry')) {
    function inqInsertOnlineInquiry(PDO $pdo, array $patientCtx, string $dept, string $subject, string $message, ?string $previewOverride = null): array
    {
        ensureOnlineInquiryTables($pdo);
        $nowStr  = date('Y-m-d H:i:s');
        $refNo   = inqGenerateReference($pdo);
        $recDept = in_array($dept, INQ_CLINICAL_DEPTS, true) ? $dept : null;
        $preview = $previewOverride !== null && $previewOverride !== '' ? $previewOverride : inqPreview($message);

        $sql = "INSERT INTO online_inquiries (
            reference_no, patient_key, user_id, patient_id, patient_name, patient_email, patient_contact,
            department, recommended_department, subject, status, patient_unread, staff_unread,
            last_message_preview, last_message_at, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', 0, 1, ?, ?, ?, ?)";

        $params = [
            $refNo,
            $patientCtx['patient_key'],
            $patientCtx['user_id'] ?? null,
            !empty($patientCtx['patient_id']) ? $patientCtx['patient_id'] : null,
            $patientCtx['name'] !== '' ? $patientCtx['name'] : 'Patient',
            !empty($patientCtx['email']) ? $patientCtx['email'] : null,
            !empty($patientCtx['contact']) ? $patientCtx['contact'] : null,
            $dept,
            $recDept,
            $subject,
            $preview,
            $nowStr,
            $nowStr,
            $nowStr,
        ];

        if (function_exists('dbInsertGetId')) {
            $inqId = dbInsertGetId($pdo, $sql, $params);
        } else {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $inqId = (int)$pdo->query("SELECT id FROM online_inquiries WHERE reference_no = " . $pdo->quote($refNo) . " LIMIT 1")->fetchColumn();
        }

        $pdo->prepare("
            INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
            VALUES (?, 'patient', ?, ?, ?)
        ")->execute([
            $inqId,
            $patientCtx['name'] !== '' ? $patientCtx['name'] : 'Patient',
            $message,
            $nowStr,
        ]);

        return [
            'id'           => (int)$inqId,
            'reference_no' => $refNo,
            'department'   => $dept,
            'status'       => 'open',
        ];
    }
}

if (!function_exists('inqFormatRelativeTime')) {
    function inqFormatRelativeTime(int $elapsedSeconds): string
    {
        $secs = max(0, $elapsedSeconds);
        if ($secs < 60) return 'Just now';
        $mins = (int)floor($secs / 60);
        if ($mins < 60) return $mins . 'm ago';
        $hours = (int)floor($secs / 3600);
        if ($hours < 24) return $hours . 'h ago';
        $days = (int)floor($hours / 24);
        $remHours = $hours % 24;
        return $remHours > 0 ? "{$days}d {$remHours}h ago" : "{$days}d ago";
    }
}

if (!function_exists('inqLatestPatientMessageMap')) {
    /**
     * Fetch the latest patient-authored message timestamp for each inquiry ID.
     *
     * @param int[] $inquiryIds
     * @return array<int, string>
     */
    function inqLatestPatientMessageMap(PDO $pdo, array $inquiryIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $inquiryIds), static fn($v) => $v > 0)));
        if (empty($ids)) return [];
        $map = [];
        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("
                SELECT inquiry_id, MAX(created_at) AS latest_patient_at
                FROM online_inquiry_messages
                WHERE inquiry_id IN ({$ph})
                  AND LOWER(TRIM(sender_role)) = 'patient'
                GROUP BY inquiry_id
            ");
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $id = (int)($r['inquiry_id'] ?? 0);
                $ts = trim((string)($r['latest_patient_at'] ?? ''));
                if ($id > 0 && $ts !== '') {
                    $map[$id] = $ts;
                }
            }
        } catch (Throwable $ignore) {}
        return $map;
    }
}

if (!function_exists('inqAutoResolveInactiveAnswered')) {
    /**
     * Auto-resolve ONLY 'answered' inquiries where the latest non-system message
     * was sent by 'staff' more than 72 hours ago with no patient follow-up.
     * Never expires or closes 'open' (unanswered) patient inquiries.
     */
    function inqAutoResolveInactiveAnswered(PDO $pdo, ?int $nowTs = null): int
    {
        $now = $nowTs ?? time();
        $cutoffTs = $now - (INQ_AUTO_RESOLVE_HOURS * 3600);
        $cutoffStr = date('Y-m-d H:i:s', $cutoffTs);
        $nowStr = date('Y-m-d H:i:s', $now);
        $resolvedCount = 0;

        try {
            $candStmt = $pdo->prepare("
                SELECT id, last_message_at
                FROM online_inquiries
                WHERE LOWER(TRIM(status)) = 'answered'
                  AND last_message_at <= ?
                ORDER BY id ASC
                LIMIT 100
            ");
            $candStmt->execute([$cutoffStr]);
            $candidates = $candStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (empty($candidates)) return 0;

            $lastMsgStmt = $pdo->prepare("
                SELECT sender_role, created_at
                FROM online_inquiry_messages
                WHERE inquiry_id = ?
                  AND LOWER(TRIM(sender_role)) <> 'system'
                ORDER BY id DESC
                LIMIT 1
            ");
            $updStmt = $pdo->prepare("
                UPDATE online_inquiries
                SET status = 'closed',
                    patient_unread = 1,
                    staff_unread = 0,
                    last_message_preview = ?,
                    updated_at = ?
                WHERE id = ?
                  AND LOWER(TRIM(status)) = 'answered'
            ");
            $insSysStmt = $pdo->prepare("
                INSERT INTO online_inquiry_messages (inquiry_id, sender_role, sender_name, message, created_at)
                VALUES (?, 'system', 'System', ?, ?)
            ");

            foreach ($candidates as $cand) {
                $inqId = (int)$cand['id'];
                if ($inqId <= 0) continue;

                $lastMsgStmt->execute([$inqId]);
                $lastMsg = $lastMsgStmt->fetch(PDO::FETCH_ASSOC);
                if (!$lastMsg) continue;

                $lastRole = strtolower(trim((string)($lastMsg['sender_role'] ?? '')));
                $lastMsgTs = strtotime((string)($lastMsg['created_at'] ?? '')) ?: 0;
                if ($lastRole !== 'staff' || $lastMsgTs <= 0 || $lastMsgTs > $cutoffTs) {
                    continue;
                }

                $ownTx = !$pdo->inTransaction();
                if ($ownTx) $pdo->beginTransaction();
                try {
                    $updStmt->execute([INQ_AUTO_RESOLVE_NOTE, $nowStr, $inqId]);
                    if ($updStmt->rowCount() > 0) {
                        $insSysStmt->execute([$inqId, INQ_AUTO_RESOLVE_NOTE, $nowStr]);
                        $resolvedCount++;
                    }
                    if ($ownTx) $pdo->commit();
                } catch (Throwable $txErr) {
                    if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
                }
            }
        } catch (Throwable $ignore) {}

        return $resolvedCount;
    }
}

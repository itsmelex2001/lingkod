<?php
/**
 * api/staff_walkin.php
 * OPD Walk-in Appointment workflow for MMWGH LINGKOD Staff Dashboard:
 *  - GET  ?action=search&q=...          : Search existing patient records (name, username, DOB, ID, phone)
 *  - GET  ?action=quota&department=...  : Same-day slot/quota availability & duplicate active booking check
 *  - POST { action: 'admit', ... }      : Direct walk-in confirmation (existing link or new quick-reg + auto username)
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

// ── Pure helpers (also usable by unit/self-check scripts) ───────────────────

function walkinCanonicalDepartment(string $raw): ?string
{
    $norm = strtolower(trim($raw));
    if ($norm === '' || $norm === 'all') return null;
    if (str_contains($norm, 'psych')) return 'Psychiatry';
    if (str_contains($norm, 'neuro')) return 'Neurology';
    if (str_contains($norm, 'general') || $norm === 'opd' || $norm === 'medical') return 'General Medical';
    return null;
}

function walkinDepartmentAliases(string $canonical): array
{
    return match ($canonical) {
        'General Medical' => ['general', 'general medical', 'general medicine'],
        'Psychiatry'      => ['psychiatry', 'opu psychiatry'],
        'Neurology'       => ['neurology'],
        default           => [strtolower($canonical)],
    };
}

function walkinDepartmentPrefix(string $canonical): string
{
    return match ($canonical) {
        'Psychiatry' => 'PSY',
        'Neurology'  => 'NEU',
        default      => 'GM',
    };
}

function walkinNormalizeTimeBlock(string $raw): array
{
    $norm = strtolower(trim($raw));
    if ($norm === 'afternoon' || str_contains($norm, 'pm') || str_contains($norm, '1:00')) {
        return [
            'key'        => 'afternoon',
            'label'      => 'Afternoon (1:00 PM - 5:00 PM)',
            'short'      => 'PM',
            'start_time' => '13:00:00',
            'end_time'   => '17:00:00',
        ];
    }
    return [
        'key'        => 'morning',
        'label'      => 'Morning (8:00 AM - 12:00 PM)',
        'short'      => 'AM',
        'start_time' => '08:00:00',
        'end_time'   => '12:00:00',
    ];
}

function walkinNormalizePriority(string $raw): string
{
    $norm = strtolower(trim($raw));
    return match ($norm) {
        'senior', 'senior citizen', 'senior_citizen' => 'Senior Citizen',
        'pwd', 'person with disability'              => 'PWD',
        'pregnant', 'maternal', 'expectant'          => 'Pregnant',
        default                                      => 'Regular',
    };
}

function walkinBuildUsernameBase(string $firstName, string $lastName): string
{
    $clean = static function (string $v): string {
        $v = strtolower(trim($v));
        $v = preg_replace('/[^a-z0-9]+/', '', $v) ?? '';
        return $v;
    };
    $f = $clean($firstName);
    $l = $clean($lastName);
    $base = trim($f . ($f !== '' && $l !== '' ? '.' : '') . $l, '.');
    if ($base === '') $base = 'patient';
    if (!preg_match('/^[a-z]/', $base)) {
        $base = 'p' . $base;
    }
    if (strlen($base) < 4) {
        $base = str_pad($base, 4, '0');
    }
    return substr($base, 0, 18);
}

function walkinGenerateUniqueUsername(PDO $pdo, string $firstName, string $lastName): string
{
    $base = walkinBuildUsernameBase($firstName, $lastName);
    $existsStmt = $pdo->prepare("SELECT 1 FROM patients WHERE LOWER(username) = ? LIMIT 1");

    $candidates = [$base, $base . date('y')];
    for ($i = 1; $i <= 30; $i++) {
        $candidates[] = substr($base, 0, 14) . random_int(100, 9999);
    }

    foreach ($candidates as $cand) {
        $cand = strtolower(trim($cand, '._-'));
        if (strlen($cand) < 4) $cand .= '01';
        $existsStmt->execute([$cand]);
        if (!$existsStmt->fetchColumn()) {
            return $cand;
        }
    }
    return 'pt' . date('ymd') . random_int(1000, 9999);
}

function walkinComputeQuota(int $dailyCap, ?int $amCap, ?int $pmCap, int $totalUsed, int $amUsed, int $pmUsed, string $blockKey): array
{
    $dailyCap = max(1, $dailyCap);
    $effAmCap = ($amCap !== null && $amCap > 0) ? $amCap : max(1, (int)ceil($dailyCap / 2));
    $effPmCap = ($pmCap !== null && $pmCap > 0) ? $pmCap : max(1, (int)floor($dailyCap / 2));

    $dailyRemaining = max(0, $dailyCap - $totalUsed);
    $isAm = ($blockKey === 'morning');
    $blockCap = $isAm ? $effAmCap : $effPmCap;
    $blockUsed = $isAm ? $amUsed : $pmUsed;
    $blockRemaining = max(0, min($dailyRemaining, $blockCap - $blockUsed));

    return [
        'daily_cap'       => $dailyCap,
        'daily_used'      => $totalUsed,
        'daily_remaining' => $dailyRemaining,
        'am_cap'          => $effAmCap,
        'am_used'         => $amUsed,
        'am_remaining'    => max(0, min($dailyRemaining, $effAmCap - $amUsed)),
        'pm_cap'          => $effPmCap,
        'pm_used'         => $pmUsed,
        'pm_remaining'    => max(0, min($dailyRemaining, $effPmCap - $pmUsed)),
        'block_key'       => $blockKey,
        'block_cap'       => $blockCap,
        'block_used'      => $blockUsed,
        'block_remaining' => $blockRemaining,
        'is_full'         => ($dailyRemaining <= 0 || $blockRemaining <= 0),
    ];
}

function walkinDeduplicatePatientRows(array $rows): array
{
    $grouped = [];
    $keyAliases = [];
    $backfillFields = ['hrn', 'username', 'gender', 'birthdate', 'contact_number', 'email', 'address', 'first_name', 'last_name', 'middle_initial'];

    foreach ($rows as $r) {
        $rawFull = trim((string)($r['full_name'] ?? ''));
        $first = trim((string)($r['first_name'] ?? ''));
        $last = trim((string)($r['last_name'] ?? ''));
        $mi = trim((string)($r['middle_initial'] ?? ''));
        if ($rawFull === '') {
            $rawFull = trim(implode(' ', array_filter([$first, $mi !== '' ? rtrim($mi, '.') . '.' : '', $last])));
        }
        $nameNorm = strtolower(preg_replace('/\s+/', ' ', $rawFull));
        $firstNorm = strtolower(preg_replace('/\s+/', ' ', $first));
        $lastNorm = strtolower(preg_replace('/\s+/', ' ', $last));
        $dobVal = trim((string)($r['birthdate'] ?? ''));
        if ($dobVal === '0000-00-00') $dobVal = '';
        $uVal = strtolower(trim((string)($r['username'] ?? '')));
        $hrnVal = strtolower(trim((string)($r['hrn'] ?? '')));
        $emailVal = strtolower(trim((string)($r['email'] ?? '')));
        $uidVal = (int)($r['user_id'] ?? 0);

        $aliases = [];
        if ($uidVal > 0) $aliases[] = 'uid:' . $uidVal;
        if ($uVal !== '') $aliases[] = 'usr:' . $uVal;
        if ($hrnVal !== '') $aliases[] = 'hrn:' . $hrnVal;
        if ($emailVal !== '') $aliases[] = 'eml:' . $emailVal;
        if ($nameNorm !== '' && $dobVal !== '') $aliases[] = 'nb:' . $nameNorm . '|' . $dobVal;
        if ($firstNorm !== '' && $lastNorm !== '' && $dobVal !== '') {
            $aliases[] = 'flb:' . $firstNorm . '|' . $lastNorm . '|' . $dobVal;
        }
        if (empty($aliases)) {
            $aliases[] = 'row:' . (string)($r['id'] ?? $r['patient_id'] ?? count($grouped));
        }

        // Resolve all existing canonical buckets referenced by any alias of this row
        $matchedKeys = [];
        foreach ($aliases as $a) {
            if (isset($keyAliases[$a]) && isset($grouped[$keyAliases[$a]])) {
                $matchedKeys[$keyAliases[$a]] = true;
            }
        }
        $matchedList = array_keys($matchedKeys);
        $canonicalKey = !empty($matchedList) ? $matchedList[0] : $aliases[0];

        // If this row bridges multiple previously separate buckets, merge them into $canonicalKey
        if (count($matchedList) > 1) {
            for ($i = 1, $n = count($matchedList); $i < $n; $i++) {
                $mergeKey = $matchedList[$i];
                if (!isset($grouped[$mergeKey])) continue;
                $src = $grouped[$mergeKey];
                $grouped[$canonicalKey]['visit_count'] += (int)$src['visit_count'];
                if (!empty($src['last_visit']) && (empty($grouped[$canonicalKey]['last_visit']) || $src['last_visit'] > $grouped[$canonicalKey]['last_visit'])) {
                    $grouped[$canonicalKey]['last_visit'] = $src['last_visit'];
                }
                foreach ($backfillFields as $f) {
                    if (empty($grouped[$canonicalKey][$f]) && !empty($src[$f])) {
                        $grouped[$canonicalKey][$f] = $src[$f];
                    }
                }
                if (empty($grouped[$canonicalKey]['user_id']) && !empty($src['user_id'])) {
                    $grouped[$canonicalKey]['user_id'] = $src['user_id'];
                }
                if ($grouped[$canonicalKey]['age'] === null && $src['age'] !== null) {
                    $grouped[$canonicalKey]['age'] = $src['age'];
                }
                foreach ($keyAliases as $ak => $av) {
                    if ($av === $mergeKey) {
                        $keyAliases[$ak] = $canonicalKey;
                    }
                }
                unset($grouped[$mergeKey]);
            }
        }

        foreach ($aliases as $a) {
            $keyAliases[$a] = $canonicalKey;
        }

        $stLower = strtolower(trim((string)($r['status'] ?? '')));
        $isRealVisit = !in_array($stLower, ['registered', 'cancelled', 'canceled', 'rejected', 'declined', 'cancelled_by_patient'], true)
            && !empty($r['appointment_date'])
            && $r['appointment_date'] !== '0000-00-00';

        if (!isset($grouped[$canonicalKey])) {
            $grouped[$canonicalKey] = [
                'patient_id'     => $r['patient_id'] ?? '',
                'user_id'        => $uidVal > 0 ? $uidVal : null,
                'hrn'            => !empty($r['hrn']) ? $r['hrn'] : null,
                'username'       => !empty($r['username']) ? $r['username'] : null,
                'full_name'      => $rawFull,
                'first_name'     => $first,
                'last_name'      => $last,
                'middle_initial' => $mi,
                'gender'         => !empty($r['gender']) ? $r['gender'] : '',
                'birthdate'      => $dobVal,
                'age'            => isset($r['age']) && $r['age'] !== null ? (int)$r['age'] : null,
                'contact_number' => !empty($r['contact_number']) ? $r['contact_number'] : '',
                'email'          => !empty($r['email']) ? $r['email'] : '',
                'address'        => !empty($r['address']) ? $r['address'] : '',
                'visit_count'    => $isRealVisit ? 1 : 0,
                'last_visit'     => $isRealVisit ? $r['appointment_date'] : null,
            ];
        } else {
            if ($isRealVisit) {
                $grouped[$canonicalKey]['visit_count']++;
                if (empty($grouped[$canonicalKey]['last_visit']) || $r['appointment_date'] > $grouped[$canonicalKey]['last_visit']) {
                    $grouped[$canonicalKey]['last_visit'] = $r['appointment_date'];
                }
            }
            foreach ($backfillFields as $f) {
                if (empty($grouped[$canonicalKey][$f]) && !empty($r[$f]) && $r[$f] !== '0000-00-00') {
                    $grouped[$canonicalKey][$f] = $r[$f];
                }
            }
            if (empty($grouped[$canonicalKey]['user_id']) && $uidVal > 0) {
                $grouped[$canonicalKey]['user_id'] = $uidVal;
            }
            if ($grouped[$canonicalKey]['age'] === null && isset($r['age']) && $r['age'] !== null) {
                $grouped[$canonicalKey]['age'] = (int)$r['age'];
            }
        }
    }

    return array_values($grouped);
}

// Allow CLI self-test harnesses to require this file without running HTTP routing
if (defined('WALKIN_API_LIBRARY_ONLY') && WALKIN_API_LIBRARY_ONLY === true) {
    return;
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/settings_helper.php';

// ── HTTP Bootstrap & Auth ───────────────────────────────────────────────────

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function walkinJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

if (empty($_SESSION['user'])) {
    walkinJson(['success' => false, 'message' => 'Unauthorized: staff session required.'], 401);
}

$staffRole = strtolower((string)($_SESSION['role'] ?? 'staff'));
if (!in_array($staffRole, ['staff', 'admin', 'superadmin'], true)) {
    walkinJson(['success' => false, 'message' => 'Forbidden: medical staff access required.'], 403);
}

$staffUser = (string)($_SESSION['name'] ?? $_SESSION['user']);
$staffDept = (string)($_SESSION['department'] ?? 'General Medical');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$body = [];
if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $decoded = json_decode((string)$raw, true);
    $body = is_array($decoded) ? $decoded : $_POST;

    requireCsrfToken($body);
}

session_write_close();

try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        $pdo = createPdoConnection();
    }
} catch (Throwable $e) {
    error_log('[staff_walkin.php] DB connect failed: ' . $e->getMessage());
    walkinJson(['success' => false, 'message' => 'Database connection error.'], 500);
}

function ensureWalkinSchema(PDO $pdo): array
{
    $cols = dbTableColumns($pdo, 'patients');
    if (!empty($cols) && !in_array('priority_category', $cols, true)) {
        try {
            $sql = dbIsPgsql()
                ? "ALTER TABLE patients ADD COLUMN IF NOT EXISTS priority_category VARCHAR(32) NULL"
                : "ALTER TABLE patients ADD COLUMN priority_category VARCHAR(32) NULL";
            $pdo->exec($sql);
            $cols[] = 'priority_category';
        } catch (Throwable $e) {
            error_log('[staff_walkin.php] add priority_category failed: ' . $e->getMessage());
        }
    }
    if (!empty($cols) && !in_array('reference_no', $cols, true)) {
        try {
            $sql = dbIsPgsql()
                ? "ALTER TABLE patients ADD COLUMN IF NOT EXISTS reference_no VARCHAR(24) NULL"
                : "ALTER TABLE patients ADD COLUMN reference_no VARCHAR(24) NULL";
            $pdo->exec($sql);
            $cols[] = 'reference_no';
        } catch (Throwable $ignore) {}
    }
    return $cols;
}

function fetchWalkinQuotaAndDoctors(PDO $pdo, string $canonicalDept, string $today, string $blockKey): array
{
    $aliases = walkinDepartmentAliases($canonicalDept);
    $placeholders = implode(',', array_fill(0, count($aliases), '?'));

    $rule = getDepartmentRule($pdo, $canonicalDept);
    $dailyCap = ($rule && (int)($rule['daily_capacity_limit'] ?? 0) > 0) ? (int)$rule['daily_capacity_limit'] : 40;
    $amCap = ($rule && $rule['am_slot_limit'] !== null && (int)$rule['am_slot_limit'] > 0) ? (int)$rule['am_slot_limit'] : null;
    $pmCap = ($rule && $rule['pm_slot_limit'] !== null && (int)$rule['pm_slot_limit'] > 0) ? (int)$rule['pm_slot_limit'] : null;

    // Fallback to today's explicit doctor_schedule_dates or active department doctors' total_slots if no department rule exists
    if (!$rule) {
        $schedApplied = false;
        try {
            $sdStmt = $pdo->prepare(
                "SELECT dsd.shift, COALESCE(dsd.total_slots, 20) AS total_slots
                 FROM doctor_schedule_dates dsd
                 INNER JOIN doctors d ON d.id = dsd.doctor_id
                 WHERE dsd.schedule_date = ?
                   AND LOWER(COALESCE(d.department, '')) IN ({$placeholders})
                   AND LOWER(COALESCE(d.status, 'in')) IN ('in', 'available', 'active', 'on duty')"
            );
            $sdStmt->execute(array_merge([$today], $aliases));
            $sdRows = $sdStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($sdRows)) {
                $sumDaily = 0;
                $sumAm = 0;
                $sumPm = 0;
                foreach ($sdRows as $sr) {
                    $slots = max(1, (int)$sr['total_slots']);
                    $sh = strtolower(trim((string)($sr['shift'] ?? 'whole_day')));
                    $sumDaily += $slots;
                    if ($sh === 'morning') {
                        $sumAm += $slots;
                    } elseif ($sh === 'afternoon') {
                        $sumPm += $slots;
                    } else {
                        $sumAm += (int)ceil($slots / 2);
                        $sumPm += (int)floor($slots / 2);
                    }
                }
                if ($sumDaily > 0) {
                    $dailyCap = $sumDaily;
                    if ($sumAm > 0) $amCap = $sumAm;
                    if ($sumPm > 0) $pmCap = $sumPm;
                    $schedApplied = true;
                }
            }
        } catch (Throwable $ignore) {}

        if (!$schedApplied) {
            try {
                $dStmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(COALESCE(total_slots, 20)), 0)
                     FROM doctors
                     WHERE LOWER(COALESCE(department, '')) IN ({$placeholders})
                       AND LOWER(COALESCE(status, 'in')) IN ('in', 'available', 'active', 'on duty')"
                );
                $dStmt->execute($aliases);
                $docSlots = (int)$dStmt->fetchColumn();
                if ($docSlots > 0) $dailyCap = $docSlots;
            } catch (Throwable $ignore) {}
        }
    }

    $hourExpr = dbIsPgsql()
        ? "EXTRACT(HOUR FROM COALESCE(scheduled_time, TIME '08:00:00'))"
        : "HOUR(COALESCE(scheduled_time, '08:00:00'))";

    $sql = "SELECT
                COUNT(*) AS total_cnt,
                SUM(CASE WHEN LOWER(COALESCE(preferred_time_slot, '')) LIKE '%afternoon%' OR {$hourExpr} >= 12 THEN 0 ELSE 1 END) AS am_cnt,
                SUM(CASE WHEN LOWER(COALESCE(preferred_time_slot, '')) LIKE '%afternoon%' OR {$hourExpr} >= 12 THEN 1 ELSE 0 END) AS pm_cnt,
                SUM(CASE WHEN COALESCE(unscheduled_walkin, 0) = 1 THEN 1 ELSE 0 END) AS walkin_cnt
            FROM patients
            WHERE appointment_date = ?
              AND COALESCE(inquiry_only, 0) = 0
              AND LOWER(COALESCE(department, '')) IN ({$placeholders})
              AND LOWER(COALESCE(status, '')) NOT IN ('registered', 'cancelled', 'rejected', 'cancelled_by_patient', 'no-show', 'no_show', 'transferred')";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$today], $aliases));
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total_cnt' => 0, 'am_cnt' => 0, 'pm_cnt' => 0, 'walkin_cnt' => 0];

    $quota = walkinComputeQuota(
        $dailyCap,
        $amCap,
        $pmCap,
        (int)($row['total_cnt'] ?? 0),
        (int)($row['am_cnt'] ?? 0),
        (int)($row['pm_cnt'] ?? 0),
        $blockKey
    );
    $quota['walkin_used'] = (int)($row['walkin_cnt'] ?? 0);
    $quota['online_used'] = max(0, $quota['daily_used'] - $quota['walkin_used']);
    $quota['department'] = $canonicalDept;
    $quota['date'] = $today;
    $quota['rule_active'] = $rule ? !empty($rule['is_active']) : true;

    return $quota;
}

function findActiveDuplicateBooking(PDO $pdo, string $canonicalDept, string $today, array $identity): ?array
{
    $aliases = walkinDepartmentAliases($canonicalDept);
    $placeholders = implode(',', array_fill(0, count($aliases), '?'));

    $clauses = [];
    $params = [$today];
    foreach ($aliases as $a) $params[] = $a;

    $userId = isset($identity['user_id']) && (int)$identity['user_id'] > 0 ? (int)$identity['user_id'] : 0;
    $username = strtolower(trim((string)($identity['username'] ?? '')));
    $hrn = trim((string)($identity['hrn'] ?? ''));
    $fullName = strtolower(preg_replace('/\s+/', ' ', trim((string)($identity['full_name'] ?? ''))));
    $birthdate = trim((string)($identity['birthdate'] ?? ''));

    if ($userId > 0) {
        $clauses[] = "user_id = ?";
        $params[] = $userId;
    }
    if ($username !== '') {
        $clauses[] = "LOWER(COALESCE(username, '')) = ?";
        $params[] = $username;
    }
    if ($hrn !== '') {
        $clauses[] = "hrn = ?";
        $params[] = $hrn;
    }
    if ($fullName !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
        $clauses[] = "(LOWER(TRIM(COALESCE(full_name, ''))) = ? AND birthdate = ?)";
        $params[] = $fullName;
        $params[] = $birthdate;
    }

    if (empty($clauses)) {
        return null;
    }

    $idFilter = '(' . implode(' OR ', $clauses) . ')';
    $sql = "SELECT id, patient_id, reference_no, full_name, department, status, preferred_time_slot,
                   scheduled_time, assigned_doctor, appointment_type, unscheduled_walkin
            FROM patients
            WHERE appointment_date = ?
              AND COALESCE(inquiry_only, 0) = 0
              AND COALESCE(appointment_recipient, 'Patient (Me)') <> 'Other Patient'
              AND LOWER(COALESCE(department, '')) IN ({$placeholders})
              AND LOWER(COALESCE(status, '')) IN ('pending', 'for_approval', 'for_processing', 'for approval', 'approved', 'confirmed', 'arrived', 'ongoing', 'in_clinic')
              AND {$idFilter}
            ORDER BY id DESC
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $hit = $stmt->fetch(PDO::FETCH_ASSOC);
    return $hit ?: null;
}

// ── GET Handlers ────────────────────────────────────────────────────────────

if ($method === 'GET') {
    $action = strtolower(trim((string)($_GET['action'] ?? 'search')));

    if ($action === 'search') {
        $q = trim((string)($_GET['q'] ?? ''));
        if (strlen($q) < 2) {
            walkinJson(['success' => true, 'patients' => []]);
        }

        $like = '%' . strtolower($q) . '%';
        $dobExpr = dbIsPgsql()
            ? "COALESCE(TO_CHAR(birthdate, 'YYYY-MM-DD'), '')"
            : "COALESCE(DATE_FORMAT(birthdate, '%Y-%m-%d'), '')";

        try {
            $stmt = $pdo->prepare("
                SELECT id, patient_id, user_id, hrn, username, full_name, first_name, last_name, middle_initial,
                       gender, birthdate, age, contact_number, email, address, appointment_date, created_at,
                       appointment_recipient, status
                FROM patients
                WHERE COALESCE(appointment_recipient, 'Patient (Me)') <> 'Other Patient'
                  AND (
                      LOWER(COALESCE(full_name, '')) LIKE ?
                      OR LOWER(COALESCE(username, '')) LIKE ?
                      OR LOWER(COALESCE(patient_id, '')) LIKE ?
                      OR {$dobExpr} LIKE ?
                      OR COALESCE(contact_number, '') LIKE ?
                  )
                ORDER BY id DESC
                LIMIT 250
            ");
            $stmt->execute([$like, $like, $like, $like, '%' . $q . '%']);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $deduped = walkinDeduplicatePatientRows($rows);

            walkinJson([
                'success'  => true,
                'patients' => array_slice($deduped, 0, 12),
            ]);
        } catch (Throwable $e) {
            error_log('[staff_walkin.php search] ' . $e->getMessage());
            walkinJson(['success' => false, 'message' => 'Could not search patient records.'], 500);
        }
    }

    if ($action === 'quota') {
        $rawDept = trim((string)($_GET['department'] ?? $staffDept));
        $canonicalDept = walkinCanonicalDepartment($rawDept) ?? 'General Medical';
        $block = walkinNormalizeTimeBlock((string)($_GET['time_block'] ?? 'morning'));
        $today = date('Y-m-d');

        try {
            $quota = fetchWalkinQuotaAndDoctors($pdo, $canonicalDept, $today, $block['key']);

            $identity = [
                'user_id'   => isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0,
                'username'  => trim((string)($_GET['username'] ?? '')),
                'hrn'       => trim((string)($_GET['hrn'] ?? '')),
                'full_name' => trim((string)($_GET['full_name'] ?? '')),
                'birthdate' => trim((string)($_GET['birthdate'] ?? '')),
            ];
            $duplicate = findActiveDuplicateBooking($pdo, $canonicalDept, $today, $identity);

            walkinJson([
                'success'   => true,
                'today'     => $today,
                'quota'     => $quota,
                'duplicate' => $duplicate,
            ]);
        } catch (Throwable $e) {
            error_log('[staff_walkin.php quota] ' . $e->getMessage());
            walkinJson(['success' => false, 'message' => 'Unable to load department slot quota.'], 500);
        }
    }

    walkinJson(['success' => false, 'message' => 'Unknown GET action.'], 400);
}

// ── POST Handler: Direct Walk-in Admission ──────────────────────────────────

if ($method !== 'POST') {
    walkinJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$pCols = ensureWalkinSchema($pdo);

$mode             = strtolower(trim((string)($body['mode'] ?? 'new')));
$existingPid      = trim((string)($body['existing_patient_id'] ?? ''));
$rawDept          = trim((string)($body['department'] ?? $staffDept));
$canonicalDept    = walkinCanonicalDepartment($rawDept);
$block            = walkinNormalizeTimeBlock((string)($body['time_block'] ?? 'morning'));
$chiefComplaints  = trim((string)($body['chief_complaints'] ?? ''));
$priorityCategory = walkinNormalizePriority((string)($body['priority_category'] ?? 'Regular'));
$assignedDoctor   = trim((string)($body['assigned_doctor'] ?? ''));
$statusRaw        = strtolower(trim((string)($body['status'] ?? 'confirmed')));
$targetStatus     = in_array($statusRaw, ['arrived', 'in_clinic'], true) ? 'arrived' : 'confirmed';
$today            = date('Y-m-d');

if (!$canonicalDept) {
    walkinJson(['success' => false, 'message' => 'Please select a valid clinical department (General Medical, Psychiatry, or Neurology).'], 422);
}
if ($chiefComplaints === '') {
    walkinJson(['success' => false, 'message' => 'Chief complaint is required for OPD triage.'], 422);
}
if ($assignedDoctor === '') {
    walkinJson(['success' => false, 'message' => 'Please assign an attending physician.'], 422);
}

// Step 1: Resolve patient identity (Existing vs New quick-registration)
$isNewPatient = ($mode !== 'existing');
$linkedUserId = null;
$hrn = null;
$username = null;
$passwordHash = null;
$isVerified = 1;
$email = null;
$firstName = '';
$lastName = '';
$middleInitial = '';
$fullName = '';
$gender = '';
$birthdate = '';
$age = null;
$contactNumber = '';
$address = '';
$guardianName = null;
$guardianRelationship = null;
$generatedUsername = null;

if (!$isNewPatient) {
    if ($existingPid === '') {
        walkinJson(['success' => false, 'message' => 'Select an existing patient profile first.'], 422);
    }
    $exStmt = $pdo->prepare("SELECT * FROM patients WHERE patient_id = ? LIMIT 1");
    $exStmt->execute([$existingPid]);
    $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        walkinJson(['success' => false, 'message' => 'Selected patient profile was not found.'], 404);
    }

    $linkedUserId  = !empty($existing['user_id']) ? (int)$existing['user_id'] : null;
    $hrn           = !empty($existing['hrn']) ? (string)$existing['hrn'] : ('HRN-' . date('Y') . '-' . str_pad((string)random_int(10000, 99999), 5, '0', STR_PAD_LEFT));
    $username      = !empty($existing['username']) ? (string)$existing['username'] : null;
    $passwordHash  = !empty($existing['password']) ? (string)$existing['password'] : null;
    $isVerified    = isset($existing['is_verified']) ? (int)$existing['is_verified'] : 1;
    $email         = !empty($existing['email']) ? (string)$existing['email'] : null;
    $firstName     = trim((string)($existing['first_name'] ?? ''));
    $lastName      = trim((string)($existing['last_name'] ?? ''));
    $middleInitial = trim((string)($existing['middle_initial'] ?? ''));
    $fullName      = trim((string)($existing['full_name'] ?? ''));
    if ($fullName === '') {
        $fullName = trim(implode(' ', array_filter([$firstName, $middleInitial ? rtrim($middleInitial, '.') . '.' : '', $lastName])));
    }
    $gender        = trim((string)($existing['gender'] ?? 'Other')) ?: 'Other';
    $birthdate     = (!empty($existing['birthdate']) && $existing['birthdate'] !== '0000-00-00') ? (string)$existing['birthdate'] : '';
    $contactNumber = trim((string)($body['contact_number'] ?? '')) ?: trim((string)($existing['contact_number'] ?? ''));
    $address       = trim((string)($body['address'] ?? '')) ?: trim((string)($existing['address'] ?? ''));
    $guardianName  = !empty($existing['guardian_name']) ? trim((string)$existing['guardian_name']) : null;
    $guardianRelationship = !empty($existing['relationship_to_patient']) ? trim((string)$existing['relationship_to_patient']) : null;

    // Generate username for legacy existing record that never had one so online booking works later
    if ($username === null || $username === '') {
        $username = walkinGenerateUniqueUsername($pdo, $firstName ?: $fullName, $lastName);
        $generatedUsername = $username;
    }
} else {
    $firstName     = trim((string)($body['first_name'] ?? ''));
    $lastName      = trim((string)($body['last_name'] ?? ''));
    $middleInitial = strtoupper(preg_replace('/[^A-Za-z]/', '', trim((string)($body['middle_initial'] ?? ''))));
    $middleInitial = substr($middleInitial, 0, 2);
    $gender        = trim((string)($body['gender'] ?? ''));
    $birthdate     = trim((string)($body['birthdate'] ?? ''));
    $contactNumber = trim((string)($body['contact_number'] ?? ''));
    $address       = trim((string)($body['address'] ?? ''));
    $rawGuardianName = trim((string)($body['guardian_name'] ?? ''));
    $rawGuardianRel  = trim((string)($body['guardian_relationship'] ?? ($body['relationship_to_patient'] ?? '')));

    if ($firstName === '' || $lastName === '') {
        walkinJson(['success' => false, 'message' => 'First name and surname are required for new walk-in patients.'], 422);
    }
    if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
        walkinJson(['success' => false, 'message' => 'Please select a valid sex/gender.'], 422);
    }
    $tz = new DateTimeZone('Asia/Manila');
    $bDateObj = ($birthdate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate))
        ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthdate, $tz)
        : false;
    $todayObj = new DateTimeImmutable('today', $tz);
    if (!$bDateObj || $bDateObj->format('Y-m-d') !== $birthdate || $bDateObj > $todayObj) {
        walkinJson(['success' => false, 'message' => 'Please enter a valid birth date (not in the future).'], 422);
    }
    $age = (int)$bDateObj->diff($todayObj)->y;
    if ($age < 18) {
        if ($rawGuardianName === '') {
            walkinJson(['success' => false, 'message' => 'Parent or legal guardian full name is required for walk-in patients under 18 years old.'], 422);
        }
        if ($rawGuardianRel === '') {
            walkinJson(['success' => false, 'message' => 'Relationship to patient is required for walk-in patients under 18 years old.'], 422);
        }
        $guardianName = mb_substr($rawGuardianName, 0, 120);
        $guardianRelationship = mb_substr($rawGuardianRel, 0, 50);
    }
    if ($contactNumber === '') {
        walkinJson(['success' => false, 'message' => 'Contact number is required for new walk-in patients.'], 422);
    }
    if ($address === '') {
        walkinJson(['success' => false, 'message' => 'Home address is required for new walk-in patients.'], 422);
    }

    $fullName = trim(implode(' ', array_filter([
        $firstName,
        $middleInitial !== '' ? $middleInitial . '.' : '',
        $lastName,
    ])));
    $username = walkinGenerateUniqueUsername($pdo, $firstName, $lastName);
    $generatedUsername = $username;
    $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 10]);
    $hrn = 'HRN-' . date('Y') . '-' . str_pad((string)random_int(10000, 99999), 5, '0', STR_PAD_LEFT);
}

if ($birthdate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
    try {
        $age = (new DateTime($today))->diff(new DateTime($birthdate))->y;
    } catch (Throwable $ignore) {}
}

// Step 2: Re-verify Same-Day Quota & Duplicate Booking Server-Side
try {
    $quota = fetchWalkinQuotaAndDoctors($pdo, $canonicalDept, $today, $block['key']);
    if (!empty($quota['is_full'])) {
        walkinJson([
            'success' => false,
            'code'    => 'QUOTA_FULL',
            'quota'   => $quota,
            'message' => "{$canonicalDept} ({$block['label']}) has no remaining slots for today ({$today}).",
        ], 409);
    }

    $duplicate = findActiveDuplicateBooking($pdo, $canonicalDept, $today, [
        'user_id'   => $linkedUserId,
        'username'  => $username,
        'hrn'       => $hrn,
        'full_name' => $fullName,
        'birthdate' => $birthdate,
    ]);
    if ($duplicate) {
        $dupRef = $duplicate['reference_no'] ?: $duplicate['patient_id'];
        walkinJson([
            'success'   => false,
            'code'      => 'DUPLICATE_BOOKING',
            'duplicate' => $duplicate,
            'message'   => "This patient already has an active {$canonicalDept} booking today ({$dupRef}). Locate the existing record in the queue instead.",
        ], 409);
    }

    // Step 3: Insert confirmed/in-clinic Walk-in record
    $year = date('Y');
    $randSuffix = str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
    $newPatientId = "PT-{$year}-{$randSuffix}";
    $chk = $pdo->prepare("SELECT 1 FROM patients WHERE patient_id = ? LIMIT 1");
    for ($i = 0; $i < 10; $i++) {
        $chk->execute([$newPatientId]);
        if (!$chk->fetchColumn()) break;
        $newPatientId = "PT-{$year}-" . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }

    $hasPriorityCol = in_array('priority_category', $pCols, true);
    $hasAssignedDateCol = in_array('assigned_date', $pCols, true);
    $hasGuardianNameCol = in_array('guardian_name', $pCols, true);
    $hasRelationshipCol = in_array('relationship_to_patient', $pCols, true);
    $hasWithCompanionCol = in_array('with_companion', $pCols, true);
    $hasProfileImageCol = in_array('profile_image', $pCols, true);
    $guardianNoteSuffix = $guardianName !== null
        ? ' Guardian: ' . $guardianName . ($guardianRelationship ? " ({$guardianRelationship})" : '') . '.'
        : '';

    $cols = [
        'patient_id', 'user_id', 'department', 'full_name', 'first_name', 'last_name', 'middle_initial',
        'gender', 'birthdate', 'age', 'contact_number', 'email', 'username', 'password', 'is_verified',
        'address', 'appointment_recipient', 'chief_complaints', 'consultation_nature',
        'patient_type', 'appointment_type', 'consultation_mode', 'appointment_date',
        'scheduled_time', 'preferred_time_slot', 'status', 'assigned_doctor', 'receiver',
        'unscheduled_walkin', 'inquiry_only', 'select_type', 'hrn', 'specialty',
    ];
    $vals = [
        $newPatientId, $linkedUserId, $canonicalDept, $fullName, $firstName, $lastName, $middleInitial,
        $gender, $birthdate !== '' ? $birthdate : null, $age, $contactNumber, $email, $username, $passwordHash, $isVerified,
        $address, 'Patient (Me)', $chiefComplaints, 'Walk-in Consultation',
        $isNewPatient ? 'first-time' : 'returning', 'walk-in', 'Face-to-Face', $today,
        $block['start_time'], $block['label'], $targetStatus, $assignedDoctor, $staffUser,
        1, 0, 'Walk-in', $hrn, $canonicalDept . ' Consultation',
    ];

    if ($hasPriorityCol) {
        $cols[] = 'priority_category';
        $vals[] = $priorityCategory;
    }
    if ($hasAssignedDateCol) {
        $cols[] = 'assigned_date';
        $vals[] = $today;
    }
    if ($hasProfileImageCol) {
        // Walk-in records always use the default initials avatar (never inherit an online profile photo)
        $cols[] = 'profile_image';
        $vals[] = null;
    }
    if ($hasGuardianNameCol && $guardianName !== null) {
        $cols[] = 'guardian_name';
        $vals[] = $guardianName;
    }
    if ($hasRelationshipCol && $guardianRelationship !== null) {
        $cols[] = 'relationship_to_patient';
        $vals[] = $guardianRelationship;
    }
    if ($hasWithCompanionCol && $age !== null && $age < 18 && $guardianName !== null) {
        $cols[] = 'with_companion';
        $vals[] = 1;
    }

    $colSql = implode(', ', $cols);
    $phSql = implode(', ', array_fill(0, count($cols), '?'));
    $insertedRowId = dbInsertGetId($pdo, "INSERT INTO patients ({$colSql}) VALUES ({$phSql})", $vals);

    $referenceNo = sprintf('APT-%s-%04d', $year, $insertedRowId);
    if (in_array('reference_no', $pCols, true)) {
        try {
            $pdo->prepare("UPDATE patients SET reference_no = ? WHERE id = ?")->execute([$referenceNo, $insertedRowId]);
        } catch (Throwable $ignore) {}
    }

    // Mirror into appointments table so schedule/calendar/workload views stay unified
    try {
        $pdo->prepare("
            INSERT INTO appointments (patient_id, department, appointment_date, start_time, end_time, status, notes, consultation_mode, preferred_time_slot, reference_no)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Face-to-Face', ?, ?)
        ")->execute([
            $newPatientId,
            $canonicalDept,
            $today,
            $block['start_time'],
            $block['end_time'],
            $targetStatus === 'arrived' ? 'arrived' : 'confirmed',
            "OPD Walk-in ({$priorityCategory}) encoded by {$staffUser}. Attending: {$assignedDoctor}.{$guardianNoteSuffix}",
            $block['label'],
            $referenceNo,
        ]);
    } catch (Throwable $e) {
        try {
            $pdo->prepare("
                INSERT INTO appointments (patient_id, department, appointment_date, start_time, end_time, status, notes)
                VALUES (?, ?, ?, ?, ?, 'confirmed', ?)
            ")->execute([
                $newPatientId,
                $canonicalDept,
                $today,
                $block['start_time'],
                $block['end_time'],
                "OPD Walk-in ({$priorityCategory}) encoded by {$staffUser}.{$guardianNoteSuffix}",
            ]);
        } catch (Throwable $ignore) {}
    }

    // Initial triage progress note
    try {
        $statusLabel = $targetStatus === 'arrived' ? 'In Clinic' : 'Confirmed';
        $note = "OPD Walk-in Admitted ({$canonicalDept} • {$block['label']}, Priority: {$priorityCategory}, Attending: {$assignedDoctor}, Ref: {$referenceNo}). Status: {$statusLabel}.{$guardianNoteSuffix}";
        $pdo->prepare("INSERT INTO progress_notes (patient_id, note, noted_by, created_at) VALUES (?, ?, ?, NOW())")
            ->execute([$newPatientId, $note, $staffUser]);
    } catch (Throwable $ignore) {}

    // Audit log
    try {
        $pdo->prepare("INSERT INTO system_logs (action, actor, details, created_at) VALUES ('walkin_admit', ?, ?, NOW())")
            ->execute([$staffUser, "Walk-in {$referenceNo} ({$fullName}, {$canonicalDept}, {$priorityCategory}, {$assignedDoctor})"]);
    } catch (Throwable $ignore) {}

    $queueSeq = (int)($quota['block_used'] ?? 0) + 1;
    $deptPrefix = walkinDepartmentPrefix($canonicalDept);
    $queueNumber = sprintf('%s-%s-%03d', $deptPrefix, $block['short'], $queueSeq);

    walkinJson([
        'success' => true,
        'message' => "Walk-in appointment {$referenceNo} confirmed.",
        'slip'    => [
            'id'                 => $insertedRowId,
            'patient_id'         => $newPatientId,
            'reference_no'       => $referenceNo,
            'queue_number'       => $queueNumber,
            'hrn'                => $hrn,
            'patient_name'       => $fullName,
            'is_new_patient'     => $isNewPatient,
            'generated_username' => $generatedUsername,
            'username'           => $username,
            'department'         => $canonicalDept,
            'appointment_date'   => $today,
            'time_block_key'     => $block['key'],
            'time_block_label'   => $block['label'],
            'assigned_doctor'    => $assignedDoctor,
            'priority_category'  => $priorityCategory,
            'status'             => $targetStatus,
            'chief_complaints'   => $chiefComplaints,
            'guardian_name'      => $guardianName,
            'guardian_relationship' => $guardianRelationship,
            'admitted_by'        => $staffUser,
            'admitted_at'        => date('Y-m-d h:i A'),
        ],
    ], 201);
} catch (Throwable $e) {
    error_log('[staff_walkin.php admit] ' . $e->getMessage());
    walkinJson(['success' => false, 'message' => 'Failed to save walk-in appointment. Please try again.'], 500);
}

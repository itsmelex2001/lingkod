<?php
/**
 * api/patient_book_appointment.php
 * Handles 4-step appointment booking submissions (logged-in patients or direct bookings):
 * - Validates department, personal, medical, and appointment details
 * - Generates unique PT-YYYY-XXX ID and APT-YYYY-XXXX reference number
 * - Links to existing patient account if matching email/session exists
 * - Inserts into `patients` (status 'for_approval') and mirrors to `appointments`
 * - Records initial audit note into `progress_notes` and `system_logs`
 */

date_default_timezone_set('Asia/Manila');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/settings_helper.php';
require_once __DIR__ . '/config/patient_remember.php';
require_once __DIR__ . '/config/inquiry_helper.php';

function normalizeBookingDeptBucket(string $dept): string {
    $d = strtolower(trim($dept));
    if ($d === '') return '';
    if (str_contains($d, 'general') || str_contains($d, 'medical')) return 'general';
    if (str_contains($d, 'neuro')) return 'neurology';
    if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'psychiatry';
    return $d;
}

function getPatientCompletedDepartments(PDO $pdo, string $sessionPatientId, string $email, string $firstName, string $lastName, string $birthdate, bool $isOtherPatient): array {
    $baseWhere = "COALESCE(inquiry_only, 0) = 0
        AND LOWER(COALESCE(status, '')) IN ('completed', 'attended')";

    $firstName = trim($firstName);
    $lastName  = trim($lastName);
    $birthdate = trim($birthdate);
    $email     = trim(strtolower($email));
    $sessionPatientId = trim($sessionPatientId);

    $conditions = [];
    $params     = [];

    if ($firstName !== '' && $lastName !== '') {
        $simpleFull = trim("$firstName $lastName");
        $nameSql = "((LOWER(TRIM(COALESCE(first_name, ''))) = LOWER(?) AND LOWER(TRIM(COALESCE(last_name, ''))) = LOWER(?)) OR LOWER(TRIM(COALESCE(full_name, ''))) = LOWER(?))";
        $nameParams = [$firstName, $lastName, $simpleFull];
        if ($birthdate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
            $nameSql = "($nameSql AND (birthdate IS NULL OR birthdate = ?))";
            $nameParams[] = $birthdate;
        }
        $conditions[] = $nameSql;
        array_push($params, ...$nameParams);
    }

    if (!$isOtherPatient && ($sessionPatientId !== '' || $email !== '')) {
        $acctClauses = [];
        $acctParams  = [];
        if ($sessionPatientId !== '') {
            $acctClauses[] = 'patient_id = ?';
            $acctParams[]  = $sessionPatientId;
        }
        if ($email !== '') {
            $acctClauses[] = 'LOWER(TRIM(email)) = LOWER(?)';
            $acctParams[]  = $email;
        }
        $conditions[] = "(COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent') AND (" . implode(' OR ', $acctClauses) . '))';
        array_push($params, ...$acctParams);
    }

    if (empty($conditions)) {
        return [];
    }

    $sql = "SELECT DISTINCT department FROM patients WHERE ($baseWhere) AND (" . implode(' OR ', $conditions) . ')';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rawDepts = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

    $buckets = [];
    foreach ($rawDepts as $rd) {
        $b = normalizeBookingDeptBucket((string)$rd);
        if ($b !== '' && !in_array($b, $buckets, true)) {
            $buckets[] = $b;
        }
    }
    return $buckets;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'check_patient_status') {
    $rawRecipient = trim((string)($_GET['recipient'] ?? $_GET['booking_for'] ?? 'Patient (Me)'));
    $isOther = in_array(strtolower($rawRecipient), ['other patient', 'someone else / dependent', 'someone_else'], true);
    $qSessionPid = trim((string)($_SESSION['patient_id'] ?? ''));
    $qEmail      = trim(strtolower((string)($_GET['email'] ?? ($_SESSION['patient_email'] ?? ''))));
    $qFirst      = trim((string)($_GET['first_name'] ?? ''));
    $qLast       = trim((string)($_GET['last_name'] ?? ''));
    $qBirth      = trim((string)($_GET['birthdate'] ?? ''));
    $qDept       = trim((string)($_GET['department'] ?? ''));

    $completedDepts = getPatientCompletedDepartments($pdo, $qSessionPid, $qEmail, $qFirst, $qLast, $qBirth, $isOther);
    $firstTime = empty($completedDepts);
    $deptBucket = normalizeBookingDeptBucket($qDept);
    $teleAllowed = $deptBucket !== '' ? in_array($deptBucket, $completedDepts, true) : !$firstTime;

    echo json_encode([
        'success'               => true,
        'is_first_time'         => $firstTime,
        'patient_type'          => $firstTime ? 'first-time' : 'returning',
        'completed_departments' => $completedDepts,
        'teleconsult_allowed'   => $teleAllowed,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

rejectIfBookingDisabled($pdo ?? null);

$sessionPatientId = trim((string)($_SESSION['patient_id'] ?? ''));
$sessionEmail     = trim((string)($_SESSION['patient_email'] ?? ''));

// Parse input data
$raw = file_get_contents('php://input');
$b = json_decode($raw, true);
if (!is_array($b)) {
    $b = $_POST;
}

// Extract and sanitize fields
$department     = trim((string)($b['department'] ?? ''));
$inquiryOnly    = !empty($b['inquiry_only']) ? 1 : 0;
$firstName      = trim((string)($b['first_name'] ?? ''));
$lastName       = trim((string)($b['last_name'] ?? ''));
$middleInitial  = trim((string)($b['middle_initial'] ?? ''));
$suffix         = trim((string)($b['suffix'] ?? ''));
if (strlen($middleInitial) > 5) {
    $middleInitial = substr($middleInitial, 0, 5);
}
if (strlen($suffix) > 10) {
    $suffix = substr($suffix, 0, 10);
}
$gender         = trim((string)($b['gender'] ?? ''));
$birthdate      = trim((string)($b['birthdate'] ?? ''));
$contactNumber  = trim((string)($b['contact_number'] ?? ''));
$email          = trim(strtolower((string)($b['email'] ?? $sessionEmail)));
$address        = trim((string)($b['address'] ?? ''));

$rawRecipient   = trim((string)($b['appointment_recipient'] ?? $b['booking_for'] ?? 'Patient (Me)'));
$isOtherPatient = in_array(strtolower($rawRecipient), ['other patient', 'someone else / dependent', 'someone_else'], true)
    || !empty($b['booking_for_someone_else']);
$appointmentRecipient  = $isOtherPatient ? 'Other Patient' : 'Patient (Me)';
$relationshipToPatient = strip_tags(trim((string)($b['relationship_to_patient'] ?? '')));
$relationshipToPatient = preg_replace('/\s+/', ' ', $relationshipToPatient) ?? '';
$withCompanion         = (!empty($b['with_companion']) && in_array(strtolower((string)$b['with_companion']), ['1', 'true', 'yes'], true)) ? 1 : 0;

// Server-side identity guard: for signed-in Patient (Me) bookings, enforce verified owner identity
// so client-side edits cannot decouple email or attach another person's name/DOB to the owner's HRN.
$isSignedInPatient = !empty($_SESSION['patient_logged_in']) && ($sessionPatientId !== '' || $sessionEmail !== '');
if ($isSignedInPatient && !$isOtherPatient) {
    $ownerProfile = null;
    try {
        $sessUid = $_SESSION['user_id'] ?? $_SESSION['patient_user_id'] ?? null;
        if ($sessUid) {
            $uOwnerStmt = $pdo->prepare("SELECT patient_id FROM users WHERE id = ? LIMIT 1");
            $uOwnerStmt->execute([$sessUid]);
            $ownerRowId = $uOwnerStmt->fetchColumn();
            if ($ownerRowId && is_numeric($ownerRowId)) {
                $stmtOwner = $pdo->prepare("
                    SELECT first_name, last_name, middle_initial, full_name, gender, birthdate, email
                    FROM patients
                    WHERE id = ?
                    LIMIT 1
                ");
                $stmtOwner->execute([(int)$ownerRowId]);
                $ownerProfile = $stmtOwner->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        }
        if (!$ownerProfile) {
            $stmtOwner = $pdo->prepare("
                SELECT first_name, last_name, middle_initial, full_name, gender, birthdate, email
                FROM patients
                WHERE ((patient_id != '' AND patient_id = :pid) OR (email != '' AND LOWER(TRIM(email)) = LOWER(:pemail)))
                  AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
                ORDER BY (password IS NOT NULL AND password <> '') DESC, id ASC
                LIMIT 1
            ");
            $stmtOwner->execute([':pid' => $sessionPatientId, ':pemail' => $sessionEmail]);
            $ownerProfile = $stmtOwner->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    } catch (Throwable $ignoreOwner) {
        $ownerProfile = null;
    }

    if ($ownerProfile) {
        $oFirst = trim((string)($ownerProfile['first_name'] ?? ''));
        $oLast  = trim((string)($ownerProfile['last_name'] ?? ''));
        $oMi    = trim((string)($ownerProfile['middle_initial'] ?? ''));
        if ($oFirst === '' && $oLast === '' && !empty($ownerProfile['full_name'])) {
            $parts = preg_split('/\s+/', trim((string)$ownerProfile['full_name'])) ?: [];
            if (count($parts) === 1) {
                $oFirst = $parts[0];
            } elseif (count($parts) === 2) {
                $oFirst = $parts[0];
                $oLast  = $parts[1];
            } elseif (count($parts) >= 3) {
                $oFirst = $parts[0];
                $oLast  = end($parts);
                $oMi    = $parts[1];
            }
        }
        if ($oFirst !== '') $firstName = $oFirst;
        if ($oLast !== '') $lastName = $oLast;
        if ($oFirst !== '' && $oLast !== '') $middleInitial = $oMi;
        $oGender = trim((string)($ownerProfile['gender'] ?? ''));
        if ($oGender !== '') $gender = $oGender;
        $oBirth = trim((string)($ownerProfile['birthdate'] ?? ''));
        if ($oBirth !== '') $birthdate = $oBirth;
        $oEmail = trim(strtolower((string)($ownerProfile['email'] ?? $sessionEmail)));
        if ($oEmail !== '') $email = $oEmail;
    } elseif ($sessionEmail !== '') {
        $email = strtolower($sessionEmail);
    }
}

$chiefComplaints          = trim((string)($b['chief_complaints'] ?? ''));
$existingConditions       = trim((string)($b['existing_medical_conditions'] ?? ''));
$currentMedications       = trim((string)($b['current_medications'] ?? ''));
$consultationNature       = trim((string)($b['consultation_nature'] ?? ($inquiryOnly ? 'General Inquiry' : 'Routine Consultation')));
$illnessDescriptionInput  = trim((string)($b['illness_description'] ?? ''));
$referralSource           = trim((string)($b['referral_source'] ?? ''));
$originatingInquiryId     = substr(trim(strip_tags((string)($b['originating_inquiry_id'] ?? $b['inquiry_id'] ?? ''))), 0, 40);

$illnessParts = [];
if ($existingConditions !== '') {
    $illnessParts[] = 'Existing Conditions: ' . $existingConditions;
}
if ($currentMedications !== '') {
    $illnessParts[] = 'Current Medications: ' . $currentMedications;
}
$illnessDescription = $illnessDescriptionInput !== ''
    ? $illnessDescriptionInput
    : implode(' | ', $illnessParts);

$consultationMode  = trim((string)($b['consultation_mode'] ?? 'Face-to-Face'));
if ($consultationMode === '' || strcasecmp($consultationMode, 'In-Person') === 0 || strcasecmp($consultationMode, 'Face-to-Face') === 0) {
    $consultationMode = 'Face-to-Face';
} elseif (strcasecmp($consultationMode, 'Online Teleconsultation') === 0) {
    $consultationMode = 'Teleconsultation';
}

$appointmentDate   = trim((string)($b['appointment_date'] ?? ''));
$preferredTimeSlot = trim((string)($b['preferred_time_slot'] ?? ''));
$scheduledTime     = trim((string)($b['scheduled_time'] ?? ''));

if ($preferredTimeSlot !== '' && $scheduledTime === '') {
    $scheduledTime = stripos($preferredTimeSlot, 'afternoon') !== false ? '13:00:00' : '08:00:00';
}
if ($scheduledTime === '') {
    $scheduledTime = '08:00:00';
}
if (strpos($scheduledTime, '-') !== false) {
    $timeStart = trim(explode('-', $scheduledTime)[0]);
    $parsedTs = strtotime($timeStart);
    if ($parsedTs !== false) {
        $scheduledTime = date('H:i:s', $parsedTs);
    }
}
if ($preferredTimeSlot === '' && !$inquiryOnly) {
    $reqHour = (int)date('H', strtotime($scheduledTime));
    $preferredTimeSlot = ($reqHour < 12) ? 'Morning (8:00 AM - 12:00 PM)' : 'Afternoon (1:00 PM - 5:00 PM)';
}

// Validation
$deptCheck = strtolower($department);
if ($department === '' || $deptCheck === 'null' || $deptCheck === 'unassigned' || $deptCheck === 'triage pending') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Please select a department.']);
    exit;
}

if ($firstName === '' || $lastName === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'First Name and Last Name are required.']);
    exit;
}

if ($gender === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Please select a gender.']);
    exit;
}

if (strcasecmp($relationshipToPatient, 'Other') === 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Specify the relationship when Other is selected.']);
    exit;
}
if (mb_strlen($relationshipToPatient) > 50) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Relationship must be 50 characters or fewer.']);
    exit;
}

if ($contactNumber === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Contact number is required.']);
    exit;
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'A valid email address is required.']);
    exit;
}

if ($address === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Home address is required.']);
    exit;
}

if ($chiefComplaints === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Please enter your inquiry question or chief complaint.']);
    exit;
}

if (!$inquiryOnly) {
    if ($appointmentDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $appointmentDate)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Please select a valid preferred date.']);
        exit;
    }

    $ruleErr = validateBookingAgainstRules($pdo, $department, $appointmentDate, $scheduledTime);
    if ($ruleErr !== null) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $ruleErr]);
        exit;
    }
} else {
    if ($appointmentDate === '') {
        $appointmentDate = date('Y-m-d', strtotime('+1 day'));
    }
}

function buildIdentityCondition(string $sessionPatientId, string $email): array {
    $clauses = [];
    $params  = [];
    if ($sessionPatientId !== '') {
        $clauses[] = 'patient_id = ?';
        $params[]  = $sessionPatientId;
    }
    if ($email !== '') {
        $clauses[] = 'email = ?';
        $params[]  = $email;
    }
    return [implode(' OR ', $clauses), $params];
}

// Determine patient_type (first-time vs returning) and per-department teleconsultation eligibility
$completedDeptBuckets = getPatientCompletedDepartments($pdo, $sessionPatientId, $email, $firstName, $lastName, $birthdate, $isOtherPatient);
$isFirstTimePatient = empty($completedDeptBuckets);
$requestedDeptBucket = normalizeBookingDeptBucket($department);
$hasDeptRecord = $requestedDeptBucket !== '' && in_array($requestedDeptBucket, $completedDeptBuckets, true);

if (!$inquiryOnly && !$hasDeptRecord && strcasecmp($consultationMode, 'Teleconsultation') === 0) {
    $deptDisplayErr = $requestedDeptBucket === 'general' ? 'General Medical'
        : ($requestedDeptBucket === 'neurology' ? 'Neurology'
        : ($requestedDeptBucket === 'psychiatry' ? 'Psychiatry' : ($department ?: 'this department')));
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => "Face-to-Face consultation is required for {$deptDisplayErr} because you have no prior completed record in this department. Teleconsultation is only available for returning patients of the same department."
    ]);
    exit;
}

// Clean and format middle initial & optional suffix
$cleanMI = null;
if ($middleInitial !== '') {
    $cleanMI = str_ends_with($middleInitial, '.') ? strtoupper($middleInitial) : strtoupper($middleInitial) . '.';
}
$ownerVerifiedFull = (!empty($isSignedInPatient) && !$isOtherPatient && !empty($ownerProfile['full_name']))
    ? trim((string)$ownerProfile['full_name'])
    : '';
if ($ownerVerifiedFull !== '') {
    $fullName = $ownerVerifiedFull;
} else {
    $nameParts = array_filter([$firstName, $cleanMI ?? '', $lastName, $suffix], static fn($v) => $v !== '');
    $fullName = trim(implode(' ', $nameParts));
}

// Calculate age
$age = null;
if ($birthdate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
    $birthObj = new DateTime($birthdate);
    $todayObj = new DateTime();
    $age = $todayObj->diff($birthObj)->y;
} elseif (isset($b['age']) && is_numeric($b['age'])) {
    $age = (int)$b['age'];
}

// Retrieve existing patient record by email/session (works even before post-booking credentials are issued)
$existingAccount = null;
if (!$isOtherPatient && ($sessionPatientId !== '' || $email !== '')) {
    [$idSql, $idParams] = buildIdentityCondition($sessionPatientId, $email);
    $stmtExisting = $pdo->prepare("
        SELECT id, patient_id, user_id, hrn, username, password, is_verified
        FROM patients
        WHERE ($idSql)
          AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
        ORDER BY (password IS NOT NULL AND password <> '') DESC, id ASC
        LIMIT 1
    ");
    $stmtExisting->execute($idParams);
    $existingAccount = $stmtExisting->fetch(PDO::FETCH_ASSOC);
}

$originalPatientId = !empty($existingAccount['patient_id']) ? $existingAccount['patient_id'] : null;
$userPassword = $existingAccount['password'] ?? null;
$username     = $existingAccount['username'] ?? null;
$isVerified   = !empty($existingAccount['is_verified']) ? 1 : 0;
$hrn          = !empty($existingAccount['hrn']) ? $existingAccount['hrn'] : null;

// Normalize department name
$rawDept = strtolower($department);
if (str_contains($rawDept, 'general') || str_contains($rawDept, 'medical')) {
    $deptName = 'General Medical';
} elseif (str_contains($rawDept, 'psychiatry') || str_contains($rawDept, 'opu')) {
    $deptName = 'Psychiatry';
} elseif (str_contains($rawDept, 'neuro')) {
    $deptName = 'Neurology';
} else {
    $deptName = $department;
}

// ── Unified Inquiry Only Pipeline (routes to online_inquiries + online_inquiry_messages) ──
if ($inquiryOnly) {
    try {
        ensureOnlineInquiryTables($pdo);

        $inqDept = inqNormalizeDept($deptName, true) ?: 'General Inquiry';
        $patientCtx = inqResolvePatientContext($pdo);
        if ($patientCtx) {
            if ($patientCtx['contact'] === '' && $contactNumber !== '') {
                $patientCtx['contact'] = $contactNumber;
            }
        } else {
            $guestUserId = $_SESSION['user_id'] ?? $_SESSION['patient_user_id'] ?? ($existingAccount['user_id'] ?? null);
            $guestUserId = ($guestUserId !== null && $guestUserId !== '') ? (int)$guestUserId : null;
            if (!$guestUserId && $email !== '') {
                try {
                    $uStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
                    $uStmt->execute([$email]);
                    $foundUid = $uStmt->fetchColumn();
                    if ($foundUid) $guestUserId = (int)$foundUid;
                } catch (Throwable $ignoreUid) {}
            }
            $guestPid = $originalPatientId ?: $sessionPatientId;
            $patientKey = $guestUserId
                ? "uid:{$guestUserId}"
                : ($email !== '' ? "email:" . strtolower($email) : "pid:" . strtolower($guestPid ?: 'guest'));
            $patientCtx = [
                'user_id'     => $guestUserId,
                'patient_id'  => $guestPid,
                'email'       => strtolower($email),
                'name'        => $fullName !== '' ? $fullName : 'Patient',
                'contact'     => $contactNumber,
                'patient_key' => $patientKey,
            ];
        }

        // Enforce same anti-spam guard as My Inquiries (max 2 active Open inquiries)
        [$ownWhere, $ownParams] = inqBuildPatientOwnershipWhere($patientCtx);
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM online_inquiries WHERE {$ownWhere} AND status = 'open'");
        $cntStmt->execute($ownParams);
        if ((int)$cntStmt->fetchColumn() >= INQ_MAX_ACTIVE_OPEN) {
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'message' => 'You already have 2 active (Open) inquiries. Please wait for clinic staff to answer or close an existing inquiry before submitting another.'
            ]);
            exit;
        }

        $built = inqBuildBookingInquirySubjectAndMessage(
            $chiefComplaints,
            $inqDept,
            $isOtherPatient,
            $fullName,
            $relationshipToPatient,
            $contactNumber,
            $gender,
            $birthdate,
            $existingConditions,
            $currentMedications,
            $referralSource
        );

        $pdo->beginTransaction();
        $created = inqInsertOnlineInquiry(
            $pdo,
            $patientCtx,
            $inqDept,
            $built['subject'],
            $built['message'],
            $built['preview']
        );

        try {
            $uCol = dbQuoteIdent('user');
            $pdo->prepare("
                INSERT INTO system_logs (level, action, {$uCol}, details, created_at)
                VALUES ('info', ?, ?, ?, CURRENT_TIMESTAMP)
            ")->execute([
                'PATIENT_INQUIRY_SUBMITTED',
                substr($patientCtx['email'] ?: $email, 0, 60),
                "Patient {$patientCtx['name']} submitted online inquiry {$created['reference_no']} to {$inqDept} via booking form."
            ]);
        } catch (Throwable $ignoreInqLog) {}

        $pdo->commit();

        echo json_encode([
            'success'      => true,
            'inquiry_only' => true,
            'inquiry_id'   => $created['id'],
            'reference_no' => $created['reference_no'],
            'department'   => $inqDept,
            'status'       => 'Open',
            'message'      => "Inquiry {$created['reference_no']} submitted. Standard response time is within 24–48 business hours.",
            'redirect'     => $isSignedInPatient ? '/sdn/pages/patient-dashboard.php?tab=inquiry' : '/sdn/index.php',
        ]);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        error_log("Patient inquiry submission DB error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'Failed to submit inquiry. Please try again.'
        ]);
        exit;
    }
}

function resolveBookingPeriod(?string $preferredSlot, ?string $scheduledTime): string {
    $slot = trim((string)$preferredSlot);
    if ($slot !== '') {
        return stripos($slot, 'afternoon') !== false ? 'Afternoon' : 'Morning';
    }
    $time = trim((string)$scheduledTime) ?: '08:00:00';
    $hour = (int)date('H', strtotime($time));
    return ($hour < 12) ? 'Morning' : 'Afternoon';
}

function findSameDayBookingConflict(array $existingDayBookings, string $requestedDeptBucket, string $deptName, string $reqPeriod): ?string {
    foreach ($existingDayBookings as $eb) {
        $ebDeptBucket = normalizeBookingDeptBucket((string)($eb['department'] ?? ''));
        if ($ebDeptBucket !== '' && $ebDeptBucket === $requestedDeptBucket) {
            return "You already have a {$deptName} appointment on this date. Only one booking per department per day is allowed for yourself. You may choose another date, another department in a different time block, or book for another patient.";
        }

        $ebPeriod = resolveBookingPeriod($eb['preferred_time_slot'] ?? null, $eb['scheduled_time'] ?? null);
        if ($ebPeriod === $reqPeriod) {
            return "You already have an appointment scheduled for the {$reqPeriod} time block on this date. Please choose a different time block or date.";
        }
    }
    return null;
}

// Anti-Double Booking / Same-Day Department & Time-Block Conflict Validation (only for Patient (Me); Other Patient bookings always proceed)
if (!$inquiryOnly && !$isOtherPatient && $appointmentDate !== '') {
    $conflictUserId = $_SESSION['user_id'] ?? $_SESSION['patient_user_id'] ?? ($existingAccount['user_id'] ?? null);
    $conflictClauses = [];
    $conflictParams  = [];
    if (!empty($conflictUserId)) {
        $conflictClauses[] = 'user_id = ?';
        $conflictParams[]  = $conflictUserId;
    }
    if ($sessionPatientId !== '') {
        $conflictClauses[] = 'patient_id = ?';
        $conflictParams[]  = $sessionPatientId;
    }
    if ($email !== '') {
        $conflictClauses[] = 'LOWER(TRIM(email)) = LOWER(TRIM(?))';
        $conflictParams[]  = $email;
    }

    if (!empty($conflictClauses)) {
        $reqPeriod = resolveBookingPeriod($preferredTimeSlot, $scheduledTime);
        $idSql = implode(' OR ', $conflictClauses);
        $stmtConflict = $pdo->prepare("
            SELECT id, department, scheduled_time, preferred_time_slot, status
            FROM patients
            WHERE ($idSql)
              AND appointment_date = ?
              AND COALESCE(inquiry_only, 0) = 0
              AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
              AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'rejected', 'declined', 'cancelled_by_patient', 'no-show', 'no_show', 'missed', 'transferred')
        ");
        $stmtConflict->execute(array_merge($conflictParams, [$appointmentDate]));
        $existingDayBookings = $stmtConflict->fetchAll(PDO::FETCH_ASSOC);

        $conflictMsg = findSameDayBookingConflict($existingDayBookings, $requestedDeptBucket, $deptName, $reqPeriod);
        if ($conflictMsg !== null) {
            http_response_code(409);
            echo json_encode([
                'success' => false,
                'error'   => 'Conflict',
                'message' => $conflictMsg
            ]);
            exit;
        }
    }
}

function generateNewPatientId(PDO $pdo): string {
    return dbNextPatientId($pdo);
}

try {
    $pdo->beginTransaction();

    $newPatientId = generateNewPatientId($pdo);
    if (!$hrn) {
        $hrn = 'HRN-' . substr($newPatientId, 3);
    }

    $userId = $_SESSION['user_id'] ?? $_SESSION['patient_user_id'] ?? ($existingAccount['user_id'] ?? null);
    if (!$userId && $email !== '') {
        $uStmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        $uStmt->execute([$email]);
        $userId = $uStmt->fetchColumn() ?: null;
    }

    $sql = "INSERT INTO patients (
        patient_id, user_id, department, full_name, first_name, last_name, middle_initial,
        gender, birthdate, age, contact_number, email, username, password, is_verified,
        address, with_companion, relationship_to_patient, appointment_recipient,
        chief_complaints, consultation_nature, illness_description,
        existing_medical_conditions, current_medications,
        patient_type, appointment_type, consultation_mode, appointment_date, scheduled_time, preferred_time_slot,
        referral_source, status, unscheduled_walkin, inquiry_only, mode_of_inquiry,
        select_type, hrn, specialty
    ) VALUES (
        ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?,
        ?, ?, ?,
        ?, ?,
        ?, ?, ?, ?, ?, ?,
        ?, ?, ?, ?, ?,
        ?, ?, ?
    )";

    $insertedPatientRowId = dbInsertGetId($pdo, $sql, [
        $newPatientId,
        $userId,
        $deptName,
        $fullName,
        $firstName,
        $lastName,
        $cleanMI,
        $gender,
        $birthdate ?: null,
        $age,
        $contactNumber,
        $email,
        $username,
        $userPassword,
        $isVerified,
        $address,
        $withCompanion,
        $relationshipToPatient ?: null,
        $appointmentRecipient,
        $chiefComplaints,
        $consultationNature,
        $illnessDescription ?: null,
        $existingConditions ?: null,
        $currentMedications ?: null,
        $isFirstTimePatient ? 'first-time' : 'returning',
        'online',
        $consultationMode,
        $appointmentDate,
        $scheduledTime,
        $preferredTimeSlot ?: null,
        $referralSource !== '' ? $referralSource : null,
        'for_approval',
        0,
        $inquiryOnly,
        $inquiryOnly ? 'Online Portal' : null,
        'Scheduled',
        $hrn,
        $deptName . ' Consultation'
    ]);
    $prefix = $inquiryOnly ? 'INQ' : 'APT';
    $referenceNo = sprintf('%s-%s-%04d', $prefix, date('Y'), $insertedPatientRowId);

    try {
        if (in_array('reference_no', dbTableColumns($pdo, 'patients'), true)) {
            $pdo->prepare("UPDATE patients SET reference_no = ? WHERE id = ?")
                ->execute([$referenceNo, $insertedPatientRowId]);
        }
    } catch (Throwable $ignoreRefCol) {}

    // Initial Progress Note
    $slotNoteLabel = $preferredTimeSlot ?: date('h:i A', strtotime($scheduledTime));
    $inqOriginNote = $originatingInquiryId !== '' ? " (From Inquiry: {$originatingInquiryId})" : '';
    $noteText = $inquiryOnly
        ? "Online Department Inquiry submitted (Ref: {$referenceNo}). Status: For Approval."
        : "Online Appointment Booked ({$deptName} on {$appointmentDate} • {$slotNoteLabel}, Mode: {$consultationMode}, Recipient: {$appointmentRecipient}, Ref: {$referenceNo}){$inqOriginNote}. Status: For Approval.";

    try {
        $stmtNote = $pdo->prepare("
            INSERT INTO progress_notes (patient_id, note, noted_by, created_at)
            VALUES (?, ?, 'Patient Portal', NOW())
        ");
        $stmtNote->execute([$newPatientId, $noteText]);
    } catch (Throwable $ignoreNote) {}

    // Mirror booking into appointments table
    if (!$inquiryOnly && $appointmentDate !== '') {
        try {
            $start = date('H:i:s', strtotime($scheduledTime));
            $end = stripos($preferredTimeSlot, 'afternoon') !== false ? '17:00:00' : '12:00:00';
            $pdo->prepare("
                INSERT INTO appointments (patient_id, department, appointment_date, start_time, end_time, status, notes, relationship_to_patient, consultation_mode, preferred_time_slot, reference_no)
                VALUES (?, ?, ?, ?, ?, 'scheduled', ?, ?, ?, ?, ?)
            ")->execute([
                $newPatientId,
                $deptName,
                $appointmentDate,
                $start,
                $end,
                'Booked from appointment registration form. Waiting for department approval.',
                $relationshipToPatient ?: null,
                $consultationMode,
                $preferredTimeSlot ?: null,
                $referenceNo
            ]);
        } catch (Throwable $e) {
            // Fallback insert if some optional columns don't exist on appointments
            try {
                $start = date('H:i:s', strtotime($scheduledTime));
                $end = date('H:i:s', strtotime($scheduledTime . ' +30 minutes'));
                $pdo->prepare("
                    INSERT INTO appointments (patient_id, department, appointment_date, start_time, end_time, status, notes)
                    VALUES (?, ?, ?, ?, ?, 'scheduled', ?)
                ")->execute([
                    $newPatientId,
                    $deptName,
                    $appointmentDate,
                    $start,
                    $end,
                    'Booked from appointment registration form. Waiting for department approval.'
                ]);
            } catch (Throwable $ignoreAppt) {}
        }
    }

    // System log
    try {
        $uCol = dbQuoteIdent('user');
        $stmtLog = $pdo->prepare("
            INSERT INTO system_logs (level, action, {$uCol}, details, created_at)
            VALUES ('info', ?, ?, ?, CURRENT_TIMESTAMP)
        ");
        $stmtLog->execute([
            'PATIENT_BOOK_APPOINTMENT',
            substr($email, 0, 60),
            "Patient {$fullName} (Ref: {$referenceNo}) booked {$deptName} appointment for {$appointmentDate} ({$slotNoteLabel})"
        ]);
    } catch (Throwable $e) {
        // Fallback for older system_logs schemas
        try {
            $pdo->prepare("
                INSERT INTO system_logs (action, description, performed_by, created_at)
                VALUES (?, ?, ?, CURRENT_TIMESTAMP)
            ")->execute([
                'PATIENT_BOOK_APPOINTMENT',
                "Patient {$fullName} (Ref: {$referenceNo}) booked {$deptName} appointment for {$appointmentDate}",
                $email
            ]);
        } catch (Throwable $ignoreLog) {}
    }

    $pdo->commit();

    $accountPatientId = '';
    if ($userId) {
        try {
            if (in_array('account_patient_id', dbTableColumns($pdo, 'users'), true)) {
                $apStmt = $pdo->prepare("SELECT account_patient_id FROM users WHERE id = ? LIMIT 1");
                $apStmt->execute([$userId]);
                $accountPatientId = trim((string)($apStmt->fetchColumn() ?: ''));
            }
        } catch (Throwable $ignoreAcct) {}
    }

    echo json_encode([
        'success'             => true,
        'message'             => $inquiryOnly ? 'Inquiry submitted successfully!' : 'Appointment booked successfully!',
        'patient_id'          => $accountPatientId !== '' ? $accountPatientId : ($originalPatientId ?: $newPatientId),
        'reference_no'        => $referenceNo,
        'booking_code'        => $newPatientId,
        'department'          => $deptName,
        'appointment_date'    => $appointmentDate,
        'preferred_time_slot' => $preferredTimeSlot,
        'scheduled_time'      => date('h:i A', strtotime($scheduledTime)),
        'redirect'            => '/sdn/pages/patient-dashboard.php'
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log("Patient appointment booking DB error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Failed to book appointment: ' . $e->getMessage()
    ]);
}

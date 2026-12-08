<?php
/**
 * api/patients.php
 *
 * GET                                     → list all patients (admin only)
 * GET ?id=PT-2026-XXX                     → single patient full detail
 * POST {action:'approve', patient_id}     → approve a patient
 * POST {action:'reject',  patient_id}     → reject a patient
 * POST {action:'assign',  patient_id, doctor} → assign a doctor
 * POST {action:'no-show', patient_id}     → mark patient as no-show
 * POST {action:'completed', patient_id}   → mark patient as completed
 * POST {action:'reschedule', patient_id, date} → reschedule appointment
 * POST {action:'referral', patient_id, department} → refer to another department
 */

date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireAuth();

$authRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
if (!in_array($authRole, ['admin', 'superadmin', 'staff'], true)) {
    respondErr('Forbidden. Clinical staff or administrator access required.', 403);
}

/**
 * Walk-in patients and "Other Patient" (dependent) bookings always display the
 * default initials avatar rather than inheriting an online account holder's photo.
 */
function isNoPhotoPatientRow(array $r): bool
{
    $recip = strtolower(trim((string)($r['appointment_recipient'] ?? '')));
    if ($recip === 'other patient' || $recip === 'someone else / dependent') {
        return true;
    }
    if (!empty($r['unscheduled_walkin']) && (string)$r['unscheduled_walkin'] !== '0') {
        return true;
    }
    if (strtolower(trim((string)($r['appointment_type'] ?? ''))) === 'walk-in') {
        return true;
    }
    return false;
}

/**
 * Ensure soft-delete cancellation audit columns exist on patients and appointments.
 */
function ensureCancellationAuditColumns(PDO $pdo): void
{
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $isPg = dbIsPgsql();
    $tsType = $isPg ? 'TIMESTAMPTZ' : 'DATETIME';
    foreach (['patients', 'appointments'] as $tbl) {
        try {
            $cols = dbTableColumns($pdo, $tbl);
            if (empty($cols)) continue;
            if (!in_array('cancelled_at', $cols, true)) {
                $sql = $isPg
                    ? "ALTER TABLE {$tbl} ADD COLUMN IF NOT EXISTS cancelled_at {$tsType} NULL"
                    : "ALTER TABLE {$tbl} ADD COLUMN cancelled_at {$tsType} NULL";
                try { $pdo->exec($sql); } catch (Throwable $ignore) {}
            }
            if (!in_array('cancellation_reason', $cols, true)) {
                $sql = $isPg
                    ? "ALTER TABLE {$tbl} ADD COLUMN IF NOT EXISTS cancellation_reason VARCHAR(255) NULL"
                    : "ALTER TABLE {$tbl} ADD COLUMN cancellation_reason VARCHAR(255) NULL";
                try { $pdo->exec($sql); } catch (Throwable $ignore) {}
            }
        } catch (Throwable $ignoreTbl) {}
    }
}

/**
 * Automatically dispatch a standardized "Appointment Confirmed" SMS via sendViaGateway()
 * and record it in sms_logs when a Pending appointment is approved.
 */
function dispatchAutomatedApprovalSms(
    PDO $pdo,
    array $patient,
    string $dateFormatted,
    string $timeFormatted,
    string $consultMode,
    string $actor
): bool {
    $mobile = trim((string)($patient['contact_number'] ?? ''));
    if ($mobile === '') return false;

    if (!defined('SMS_REMINDER_LIBRARY_ONLY')) {
        define('SMS_REMINDER_LIBRARY_ONLY', true);
    }
    require_once __DIR__ . '/sms-reminder.php';

    $ref = trim((string)($patient['reference_no'] ?? '')) ?: (string)($patient['patient_id'] ?? '');
    $dept = trim((string)($patient['department'] ?? 'OPD')) ?: 'OPD';
    $modeLabel = (strcasecmp($consultMode, 'Teleconsultation') === 0) ? 'Teleconsultation' : 'Face-to-Face';
    $message = "MMWGH LINGKOD: Your {$dept} ({$modeLabel}) appointment (Ref: {$ref}) on {$dateFormatted}, {$timeFormatted} is CONFIRMED. Please arrive 15 mins early with valid ID. Do not reply.";

    $dispatch = sendViaGateway($mobile, $message);
    try {
        smsEnsureLogsTable($pdo);
        $e164 = normalizePhMobileToE164($mobile) ?: $mobile;
        $logId = dbInsertGetId(
            $pdo,
            "INSERT INTO sms_logs (
                appointment_id, patient_id, reference_no, recipient_name, mobile_number,
                department, appointment_date, time_slot, message_body,
                gateway_mode, status, gateway_response, sent_by_staff_id, sent_by_name, sent_at
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                (int)($patient['id'] ?? 0) ?: null,
                (string)($patient['patient_id'] ?? ''),
                $ref,
                trim((string)($patient['full_name'] ?? 'Patient')) ?: 'Patient',
                $e164,
                $dept,
                !empty($patient['appointment_date']) ? substr((string)$patient['appointment_date'], 0, 10) : null,
                trim((string)($patient['preferred_time_slot'] ?? '')) ?: $timeFormatted,
                $message,
                $dispatch['gateway_mode'],
                $dispatch['status'],
                $dispatch['gateway_response'],
                $actor,
                $actor . ' (Auto-Confirm)',
                date('Y-m-d H:i:s'),
            ]
        );
        if (!empty($dispatch['queue_id']) && $logId > 0) {
            $pdo->prepare('UPDATE outgoing_sms SET sms_log_id = ? WHERE id = ?')
                ->execute([$logId, (int)$dispatch['queue_id']]);
        }
    } catch (Throwable $ignoreLog) {}

    return !empty($dispatch['ok']);
}

$method = $_SERVER['REQUEST_METHOD'];

// ── GET ─────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    session_write_close(); // release session lock so parallel dashboard fetches don't queue
    $stripSensitiveFields = static function (array $row): array {
        static $sensitive = [
            'password', 'otp_code', 'otp_hash', 'otp_expires_at', 'otp_attempts',
            'reset_token', 'reset_token_expires_at', 'verification_token', 'remember_token',
        ];
        foreach ($sensitive as $col) {
            unset($row[$col]);
        }
        return $row;
    };

    $normalizeDeptBucket = static function (?string $dept): string {
        $d = strtolower(trim((string)$dept));
        if ($d === '' || str_contains($d, 'triage')) return '';
        if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'psychiatry';
        if (str_contains($d, 'neuro')) return 'neurology';
        if (str_contains($d, 'general') || str_contains($d, 'medical') || str_contains($d, 'cardio')) return 'general';
        return $d;
    };

    $resolveStaffDeptBucket = static function (PDO $pdo) use ($authRole, $normalizeDeptBucket): string {
        if ($authRole !== 'staff') return '';
        $dept = trim((string)($_SESSION['department'] ?? ''));
        if ($dept !== '') {
            return $normalizeDeptBucket($dept);
        }
        $username = (string)($_SESSION['user'] ?? '');
        if ($username !== '') {
            try {
                $stmtDept = $pdo->prepare("SELECT department FROM users WHERE username = ? LIMIT 1");
                $stmtDept->execute([$username]);
                $fetchedDept = trim((string)($stmtDept->fetchColumn() ?: ''));
                if ($fetchedDept !== '') {
                    $_SESSION['department'] = $fetchedDept;
                    $dept = $fetchedDept;
                }
            } catch (Throwable $ignore) {}
        }
        return $normalizeDeptBucket($dept);
    };

    // Helper: attach previous appointments & visit count for a single patient or list
    $attachPreviousHistory = function(PDO $pdo, array &$rows, bool $includeFullHistory = false): void {
        if (empty($rows)) return;

        // Fetch only columns needed for history linking instead of SELECT *
        try {
            $pTableCols = dbTableColumns($pdo, 'patients');
            $hasProfileImgCol = in_array('profile_image', $pTableCols, true);
            $hasRefNoColHist = in_array('reference_no', $pTableCols, true);
            $hasConsultModeCol = in_array('consultation_mode', $pTableCols, true);
            $hasPrefSlotCol = in_array('preferred_time_slot', $pTableCols, true);
            $extraHistCols = ($hasProfileImgCol ? ', profile_image' : '')
                . ($hasRefNoColHist ? ', reference_no' : '')
                . ($hasConsultModeCol ? ', consultation_mode' : '')
                . ($hasPrefSlotCol ? ', preferred_time_slot' : '')
                . (in_array('appointment_recipient', $pTableCols, true) ? ', appointment_recipient' : '')
                . (in_array('unscheduled_walkin', $pTableCols, true) ? ', unscheduled_walkin' : '')
                . (in_array('appointment_type', $pTableCols, true) ? ', appointment_type' : '');

            $histCols = $includeFullHistory
                ? "id, user_id, patient_id, full_name, first_name, last_name, birthdate, email, hrn, status, department, appointment_date, scheduled_time, created_at, assigned_doctor, chief_complaints, medical_history_diagnosis, medical_history_treatment, medical_history_prescription, active_medications{$extraHistCols}"
                : "id, user_id, patient_id, full_name, first_name, last_name, birthdate, email, hrn, status, department, appointment_date, scheduled_time, created_at{$extraHistCols}";

            if (count($rows) === 1) {
                $target = $rows[0];
                $conds = [];
                $params = [];
                $tEmail = strtolower(trim((string)($target['email'] ?? '')));
                $tBirth = trim((string)($target['birthdate'] ?? ''));
                $tHrn   = strtolower(trim((string)($target['hrn'] ?? '')));
                $tName  = strtolower(trim((string)($target['full_name'] ?? '')));
                $tLast  = strtolower(trim((string)($target['last_name'] ?? '')));
                $tPid   = trim((string)($target['patient_id'] ?? ''));

                if ($tEmail !== '') { $conds[] = "LOWER(COALESCE(email, '')) = ?"; $params[] = $tEmail; }
                if ($tBirth !== '' && $tBirth !== '0000-00-00') { $conds[] = "birthdate = ?"; $params[] = $tBirth; }
                if ($tHrn !== '')   { $conds[] = "LOWER(COALESCE(hrn, '')) = ?"; $params[] = $tHrn; }
                if ($tName !== '')  { $conds[] = "LOWER(COALESCE(full_name, '')) = ?"; $params[] = $tName; }
                if ($tLast !== '')  { $conds[] = "LOWER(COALESCE(last_name, '')) = ?"; $params[] = $tLast; }
                if ($tPid !== '')   { $conds[] = "patient_id = ?"; $params[] = $tPid; }

                if (!empty($conds)) {
                    $allStmt = $pdo->prepare("SELECT {$histCols} FROM patients WHERE " . implode(' OR ', $conds) . " ORDER BY id ASC");
                    $allStmt->execute($params);
                    $allRecords = $allStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                } else {
                    $allRecords = [$target];
                }
            } else {
                $allStmt = $pdo->query("SELECT {$histCols} FROM patients ORDER BY id DESC LIMIT 1500");
                $allRecords = $allStmt ? array_reverse($allStmt->fetchAll(PDO::FETCH_ASSOC)) : [];
            }
        } catch (Throwable $e) {
            $allRecords = [];
        }

        // Normalize patient name (also stripping optional single-letter middle initial)
        // so same-person variants ("Alex Gallardo" vs "Alex B. Gallardo") link cleanly,
        // while dependents ("Andrea Anque") sharing an account owner's email/user_id stay isolated.
        $normalizePersonName = static function (array $r): string {
            $raw = trim((string)($r['full_name'] ?? ''));
            if ($raw === '') {
                $raw = trim(implode(' ', array_filter([
                    trim((string)($r['first_name'] ?? '')),
                    trim((string)($r['last_name'] ?? '')),
                ])));
            }
            $clean = strtolower(preg_replace('/\s+/', ' ', $raw));
            $parts = $clean !== '' ? explode(' ', $clean) : [];
            if (count($parts) >= 3) {
                $filtered = [$parts[0]];
                for ($i = 1; $i < count($parts) - 1; $i++) {
                    if (!preg_match('/^[a-z]\.?$/', $parts[$i])) {
                        $filtered[] = $parts[$i];
                    }
                }
                $filtered[] = end($parts);
                return implode(' ', $filtered);
            }
            return $clean;
        };

        $buildPersonKeys = static function (array $r) use ($normalizePersonName): array {
            $nameKey = $normalizePersonName($r);
            $birth   = trim((string)($r['birthdate'] ?? ''));
            $email   = strtolower(trim((string)($r['email'] ?? '')));
            $keys = [];
            if ($nameKey !== '') {
                if ($birth !== '' && $birth !== '0000-00-00') {
                    $keys[] = 'nb:' . $nameKey . '|' . $birth;
                }
                if ($email !== '') {
                    $keys[] = 'ne:' . $nameKey . '|' . $email;
                }
                if (empty($keys)) {
                    $keys[] = 'n:' . $nameKey;
                }
            } else {
                if (!empty($r['hrn']))   $keys[] = 'h:' . strtolower(trim((string)$r['hrn']));
                if (!empty($r['email'])) $keys[] = 'e:' . $email;
            }
            return $keys;
        };

        // Group records by person-scoped identity (never unioning different people on shared email/user_id)
        $byIdentity = [];
        foreach ($allRecords as $rec) {
            foreach ($buildPersonKeys($rec) as $k) {
                $byIdentity[$k][$rec['id']] = $rec;
            }
        }

        foreach ($rows as &$row) {
            $rowId = (int)($row['id'] ?? 0);
            $rowPid = $row['patient_id'] ?? '';
            if (!$rowId && $rowPid) {
                foreach ($allRecords as $ar) {
                    if ($ar['patient_id'] === $rowPid) {
                        $rowId = (int)$ar['id'];
                        break;
                    }
                }
            }

            $rowNameKey = $normalizePersonName($row);
            $matchedMap = [];
            foreach ($buildPersonKeys($row) as $lk) {
                if (!empty($byIdentity[$lk])) {
                    foreach ($byIdentity[$lk] as $cid => $crec) {
                        $cNameKey = $normalizePersonName($crec);
                        if ($rowNameKey !== '' && $cNameKey !== '' && $cNameKey !== $rowNameKey) {
                            continue;
                        }
                        $matchedMap[$cid] = $crec;
                    }
                }
            }

            // Sort matched records by id ASC (chronological booking order)
            ksort($matchedMap);
            $earliestRec = !empty($matchedMap) ? reset($matchedMap) : null;
            $canonicalPid = ($earliestRec && !empty($earliestRec['patient_id']))
                ? $earliestRec['patient_id']
                : $rowPid;

            $priorList = [];
            $allVisitsList = [];
            $completedVisitsCount = 0;
            $rowHasNoPhoto = isNoPhotoPatientRow($row);
            $resolvedProfileImage = (!$rowHasNoPhoto && !empty($row['profile_image'])) ? (string)$row['profile_image'] : '';
            $matchedUserId = !empty($row['user_id']) ? (int)$row['user_id'] : 0;

            foreach ($matchedMap as $cid => $crec) {
                if (!$rowHasNoPhoto && !isNoPhotoPatientRow($crec) && !empty($crec['profile_image'])) {
                    $resolvedProfileImage = (string)$crec['profile_image'];
                }
                if (!$matchedUserId && !empty($crec['user_id'])) {
                    $matchedUserId = (int)$crec['user_id'];
                }
                $crecStatus = strtolower(trim($crec['status'] ?? ''));
                if ($crecStatus === 'completed') {
                    $completedVisitsCount++;
                }

                $isBookedEncounter = $crecStatus !== 'registered' && (
                    !empty($crec['appointment_date']) || !empty($crec['department']) || !empty($crec['chief_complaints'])
                );
                if ($includeFullHistory && $isBookedEncounter) {
                    $timeFormatted = !empty($crec['preferred_time_slot'])
                        ? (string)$crec['preferred_time_slot']
                        : (!empty($crec['scheduled_time'])
                            ? date('g:i A', strtotime((string)$crec['scheduled_time']))
                            : '8:00 AM');
                    $dateFormatted = !empty($crec['appointment_date'])
                        ? date('M j, Y', strtotime((string)$crec['appointment_date']))
                        : (!empty($crec['created_at']) ? date('M j, Y', strtotime((string)$crec['created_at'])) : '');
                    $priorDept = (string)($crec['department'] ?? '');
                    if (stripos($priorDept, 'opu') !== false && stripos($priorDept, 'psych') !== false) {
                        $priorDept = 'Psychiatry';
                    }
                    $rawMode = strtolower(trim((string)($crec['consultation_mode'] ?? '')));
                    $modeLabel = str_contains($rawMode, 'tele') ? 'Teleconsultation' : 'Face-to-Face';
                    $entry = [
                        'id'                => (int)($crec['id'] ?? 0),
                        'patient_id'        => $crec['patient_id'] ?? null,
                        'reference_no'      => $crec['reference_no'] ?? null,
                        'department'        => $priorDept,
                        'appointment_date'  => $crec['appointment_date'] ?? null,
                        'date_formatted'    => $dateFormatted,
                        'scheduled_time'    => $crec['scheduled_time'] ?? null,
                        'time_formatted'    => $timeFormatted,
                        'status'            => $crec['status'] ?? null,
                        'consultation_mode' => $modeLabel,
                        'assigned_doctor'   => $crec['assigned_doctor'] ?? null,
                        'chief_complaints'  => $crec['chief_complaints'] ?? null,
                        'diagnosis'         => $crec['medical_history_diagnosis'] ?? null,
                        'treatment'         => $crec['medical_history_treatment'] ?? null,
                        'prescription'      => $crec['medical_history_prescription'] ?? null,
                        'medications'       => $crec['active_medications'] ?? null,
                        'is_current'        => ($crec['patient_id'] === $rowPid)
                    ];
                    $allVisitsList[] = $entry;
                    if ($cid < $rowId && $crec['patient_id'] !== $rowPid && $crecStatus === 'completed') {
                        $priorList[] = $entry;
                    }
                } elseif (!$includeFullHistory && $cid < $rowId && $crec['patient_id'] !== $rowPid && $crecStatus === 'completed') {
                    $timeFormatted = !empty($crec['scheduled_time'])
                        ? date('g:i A', strtotime((string)$crec['scheduled_time']))
                        : '8:00 AM';
                    $dateFormatted = !empty($crec['appointment_date'])
                        ? date('M j, Y', strtotime((string)$crec['appointment_date']))
                        : (!empty($crec['created_at']) ? date('M j, Y', strtotime((string)$crec['created_at'])) : '');
                    $priorDept = (string)($crec['department'] ?? '');
                    if (stripos($priorDept, 'opu') !== false && stripos($priorDept, 'psych') !== false) {
                        $priorDept = 'Psychiatry';
                    }
                    $rawMode = strtolower(trim((string)($crec['consultation_mode'] ?? '')));
                    $priorList[] = [
                        'id'                => (int)($crec['id'] ?? 0),
                        'patient_id'        => $crec['patient_id'] ?? null,
                        'reference_no'      => $crec['reference_no'] ?? null,
                        'department'        => $priorDept,
                        'appointment_date'  => $crec['appointment_date'] ?? null,
                        'date_formatted'    => $dateFormatted,
                        'scheduled_time'    => $crec['scheduled_time'] ?? null,
                        'time_formatted'    => $timeFormatted,
                        'status'            => $crec['status'] ?? null,
                        'consultation_mode' => str_contains($rawMode, 'tele') ? 'Teleconsultation' : 'Face-to-Face',
                        'assigned_doctor'   => $crec['assigned_doctor'] ?? null,
                    ];
                }
            }

            if ($rowHasNoPhoto) {
                $row['profile_image'] = null;
            } else {
                if ($resolvedProfileImage === '' && $matchedUserId > 0) {
                    try {
                        static $userAvatarCache = [];
                        if (!array_key_exists($matchedUserId, $userAvatarCache)) {
                            $uCols = dbTableColumns($pdo, 'users');
                            if (in_array('profile_image', $uCols, true)) {
                                $uImgSt = $pdo->prepare("SELECT profile_image FROM users WHERE id = ? LIMIT 1");
                                $uImgSt->execute([$matchedUserId]);
                                $userAvatarCache[$matchedUserId] = trim((string)($uImgSt->fetchColumn() ?: ''));
                            } else {
                                $userAvatarCache[$matchedUserId] = '';
                            }
                        }
                        $resolvedProfileImage = $userAvatarCache[$matchedUserId];
                    } catch (Throwable $ignoreAvatar) {}
                }
                if ($resolvedProfileImage !== '') {
                    $row['profile_image'] = $resolvedProfileImage;
                }
            }

            // Reverse so most recent previous appointment is first
            $priorList = array_reverse($priorList);
            $allVisitsList = array_reverse($allVisitsList);
            $latestPrev = $priorList[0] ?? null;

            if (isset($row['department']) && stripos((string)$row['department'], 'opu') !== false && stripos((string)$row['department'], 'psych') !== false) {
                $row['department'] = 'Psychiatry';
            }
            $row['canonical_patient_id']      = $canonicalPid;
            $row['visit_count']               = count($matchedMap) ?: 1;
            $row['completed_visit_count']     = $completedVisitsCount;
            $row['previous_appointment_date'] = $latestPrev ? $latestPrev['date_formatted'] : null;
            $row['previous_appointment_raw']  = $latestPrev ? $latestPrev['appointment_date'] : null;
            $row['previous_appointment_time'] = $latestPrev ? $latestPrev['time_formatted'] : null;
            $row['previous_department']       = $latestPrev ? $latestPrev['department'] : null;
            $row['previous_patient_id']       = $latestPrev ? $latestPrev['patient_id'] : null;
            $row['previous_status']           = $latestPrev ? $latestPrev['status'] : null;
            if ($includeFullHistory) {
                $row['previous_appointments'] = $priorList;
                $row['visit_history']         = $allVisitsList;
            }
        }
        unset($row);
    };

    // Search patients by name (or ID) for QR Scanner / quick lookup (demographics only; no auth secrets or clinical notes)
    if (isset($_GET['q']) && trim((string)$_GET['q']) !== '') {
        $q = trim((string)$_GET['q']);
        $like = '%' . $q . '%';
        try {
            $stmt = $pdo->prepare(
                "SELECT id, user_id, patient_id, reference_no, hrn, full_name, first_name, last_name, middle_initial,
                        gender, birthdate, age, contact_number, email, address, department, status,
                        appointment_date, preferred_time_slot, consultation_mode, patient_type,
                        appointment_recipient, unscheduled_walkin, appointment_type, profile_image, created_at
                 FROM patients
                 WHERE LOWER(COALESCE(full_name, '')) LIKE LOWER(?)
                    OR LOWER(CONCAT_WS(' ', first_name, middle_initial, last_name)) LIKE LOWER(?)
                    OR LOWER(COALESCE(patient_id, '')) = LOWER(?)
                 ORDER BY id DESC
                 LIMIT 60"
            );
            $stmt->execute([$like, $like, $q]);
            $rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log("Error searching patients for '$q': " . $e->getMessage());
            $rawRows = [];
        }

        // Deduplicate by person-scoped identity (keep latest record, preserve non-empty profile_image)
        $staffDeptBucketQ = $resolveStaffDeptBucket($pdo);
        $byKey = [];
        foreach ($rawRows as $r) {
            if ($authRole === 'staff') {
                $rDeptBucket = $normalizeDeptBucket($r['department'] ?? '');
                $rIsUnbooked = strtolower(trim((string)($r['status'] ?? ''))) === 'registered' && $rDeptBucket === '';
                if (!$rIsUnbooked && $staffDeptBucketQ !== '' && $rDeptBucket !== '' && $rDeptBucket !== $staffDeptBucketQ) {
                    continue;
                }
            }
            $r = $stripSensitiveFields($r);
            if (isNoPhotoPatientRow($r)) {
                $r['profile_image'] = null;
            }
            $nameKey = strtolower(preg_replace('/\s+/', ' ', trim((string)($r['full_name'] ?? ''))));
            $birthKey = trim((string)($r['birthdate'] ?? ''));
            $emailKey = strtolower(trim((string)($r['email'] ?? '')));
            $key = ($nameKey !== '' && $birthKey !== '' && $birthKey !== '0000-00-00')
                ? 'nb:' . $nameKey . '|' . $birthKey
                : (($nameKey !== '' && $emailKey !== '')
                    ? 'ne:' . $nameKey . '|' . $emailKey
                    : 'id:' . ($r['id'] ?? '0'));

            if (!isset($byKey[$key])) {
                $byKey[$key] = $r;
            } else {
                if (!isNoPhotoPatientRow($byKey[$key]) && !isNoPhotoPatientRow($r) && empty($byKey[$key]['profile_image']) && !empty($r['profile_image'])) {
                    $byKey[$key]['profile_image'] = $r['profile_image'];
                }
                // Prefer a booked appointment row over an unbooked 'registered' stub when opening details
                if (strtolower((string)($byKey[$key]['status'] ?? '')) === 'registered' && strtolower((string)($r['status'] ?? '')) !== 'registered') {
                    $keepImg = $byKey[$key]['profile_image'] ?? null;
                    $byKey[$key] = $r;
                    if (!isNoPhotoPatientRow($byKey[$key]) && empty($byKey[$key]['profile_image']) && !empty($keepImg)) {
                        $byKey[$key]['profile_image'] = $keepImg;
                    }
                }
            }
        }

        $matches = array_values(array_slice($byKey, 0, 20));
        respondOk(['data' => $matches]);
    }

    // Single patient by ?id=
    if (!empty($_GET['id'])) {
        $id = trim($_GET['id']);
        $staffDeptBucket = $resolveStaffDeptBucket($pdo);
        try {
            $idCast = dbIsPgsql() ? 'CAST(id AS TEXT)' : 'CAST(id AS CHAR)';
            $stmt = $pdo->prepare(
                "SELECT * FROM patients
                 WHERE patient_id = ? OR reference_no = ? OR {$idCast} = ?
                 ORDER BY id DESC LIMIT 1"
            );
            $stmt->execute([$id, $id, $id]);
            $patient = $stmt->fetch();
            if (!$patient && stripos($id, 'PT-') === 0) {
                $uStmt = $pdo->prepare("SELECT id, patient_id FROM users WHERE account_patient_id = ? LIMIT 1");
                $uStmt->execute([$id]);
                $uRow = $uStmt->fetch();
                if ($uRow) {
                    $fbStmt = $pdo->prepare("SELECT * FROM patients WHERE user_id = ? OR id = ? ORDER BY id DESC LIMIT 1");
                    $fbStmt->execute([$uRow['id'], (int)($uRow['patient_id'] ?? 0)]);
                    $patient = $fbStmt->fetch();
                }
            }
        } catch (Throwable $e) {
            error_log("Error fetching patient $id: " . $e->getMessage());
            $patient = null;
        }

        if (!$patient) respondErr("Patient $id not found.", 404);

        // Enforce department isolation for clinical staff (allow neutral unbooked 'registered' profile stubs for QR intake)
        if ($authRole === 'staff') {
            $patientDeptBucket = $normalizeDeptBucket($patient['department'] ?? '');
            $isUnbookedProfile = strtolower(trim((string)($patient['status'] ?? ''))) === 'registered' && $patientDeptBucket === '';
            if (!$isUnbookedProfile && ($staffDeptBucket === '' || ($patientDeptBucket !== '' && $patientDeptBucket !== $staffDeptBucket))) {
                respondErr('Forbidden. This patient record belongs to another department.', 403);
            }
        }

        $patient = $stripSensitiveFields($patient);

        try {
            $notePid = $patient['patient_id'] ?? $id;
            $noteStmt = $pdo->prepare("SELECT note, noted_by, created_at FROM progress_notes WHERE patient_id = ? ORDER BY created_at DESC LIMIT 50");
            $noteStmt->execute([$notePid]);
            $allNotes = $noteStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $patient['progress_notes'] = $allNotes;
            $patient['latest_progress_note'] = $allNotes[0] ?? null;
        } catch (Throwable $e) {
            $patient['progress_notes'] = [];
            $patient['latest_progress_note'] = null;
        }

        try {
            $singleWrap = [$patient];
            $attachPreviousHistory($pdo, $singleWrap, true);
            $patient = $singleWrap[0];
            // Scope prior clinical history to the staff user's own department
            if ($authRole === 'staff' && !empty($patient['previous_appointments']) && is_array($patient['previous_appointments'])) {
                $patient['previous_appointments'] = array_values(array_filter(
                    $patient['previous_appointments'],
                    static fn(array $prev): bool => $normalizeDeptBucket($prev['department'] ?? '') === $staffDeptBucket
                ));
            }
            if ($authRole === 'staff' && !empty($patient['visit_history']) && is_array($patient['visit_history'])) {
                $patient['visit_history'] = array_values(array_filter(
                    $patient['visit_history'],
                    static fn(array $prev): bool => $normalizeDeptBucket($prev['department'] ?? '') === $staffDeptBucket
                ));
            }
        } catch (Throwable $e) {
            error_log("Error attaching patient history: " . $e->getMessage());
        }

        respondOk(['data' => $patient]);
    }

    // All patients (list view)
    $role = $_SESSION['role'] ?? 'staff';
    $username = $_SESSION['user'] ?? '';
    $dept = $_SESSION['department'] ?? '';
    $filter = $_GET['filter'] ?? 'all';

    // Dynamically fetch department if missing or to ensure it's up to date
    if ($role === 'staff' && $username) {
        $stmtDept = $pdo->prepare("SELECT department FROM users WHERE username = ?");
        $stmtDept->execute([$username]);
        $fetchedDept = $stmtDept->fetchColumn();
        if ($fetchedDept) $dept = $fetchedDept;
    }
    
    $bookedOnlySql = "LOWER(COALESCE(p.status, '')) <> 'registered' AND (p.appointment_date IS NOT NULL OR (p.department IS NOT NULL AND p.department <> '') OR (p.chief_complaints IS NOT NULL AND p.chief_complaints <> '') OR (p.consultation_nature IS NOT NULL AND p.consultation_nature <> '') OR p.unscheduled_walkin = 1)";

    date_default_timezone_set('Asia/Manila');
    $pCreatedDateExpr = dbIsPgsql() ? 'CAST(p.created_at AS DATE)' : 'DATE(p.created_at)';
    $pWeekStart = date('Y-m-d', strtotime('monday this week'));
    $pWeekEnd   = date('Y-m-d', strtotime($pWeekStart . ' +6 days'));
    $pMonthStart = date('Y-m-01');
    $pMonthEnd   = date('Y-m-t');
    $pYearStart  = date('Y-01-01');
    $pYearEnd    = date('Y-12-31');

    $buildOptionalSelects = static function (PDO $pdo): array {
        $pCols = [];
        $dCols = [];
        try {
            $pCols = dbTableColumns($pdo, 'patients');
            $dCols = dbTableColumns($pdo, 'doctors');
            if (!in_array('follow_up_mode', $pCols, true)) {
                try {
                    $sqlAlter = dbIsPgsql()
                        ? "ALTER TABLE patients ADD COLUMN IF NOT EXISTS follow_up_mode VARCHAR(40) NULL"
                        : "ALTER TABLE patients ADD COLUMN follow_up_mode VARCHAR(40) NULL";
                    $pdo->exec($sqlAlter);
                    $pCols[] = 'follow_up_mode';
                } catch (Throwable $ignoreAlter) {}
            }
            if (!dbIsPgsql()) {
                if (!in_array('vitals_json', $pCols, true)) {
                    try { $pdo->exec("ALTER TABLE patients ADD COLUMN vitals_json TEXT NULL"); $pCols[] = 'vitals_json'; } catch (Throwable $ignore) {}
                }
                if (!in_array('follow_up_notes', $pCols, true)) {
                    try { $pdo->exec("ALTER TABLE patients ADD COLUMN follow_up_notes TEXT NULL"); $pCols[] = 'follow_up_notes'; } catch (Throwable $ignore) {}
                }
                if (!in_array('title', $dCols, true)) {
                    try { $pdo->exec("ALTER TABLE doctors ADD COLUMN title VARCHAR(80) NULL"); $dCols[] = 'title'; } catch (Throwable $ignore) {}
                }
                if (!in_array('license_number', $dCols, true)) {
                    try { $pdo->exec("ALTER TABLE doctors ADD COLUMN license_number VARCHAR(100) NULL"); $dCols[] = 'license_number'; } catch (Throwable $ignore) {}
                }
            }
        } catch (Throwable $ignoreCols) {}

        $pHas = static fn(string $c): bool => empty($pCols) || in_array($c, $pCols, true);
        $dHas = static fn(string $c): bool => empty($dCols) || in_array($c, $dCols, true);
        return [
            'ref'       => $pHas('reference_no') ? 'p.reference_no,' : 'NULL AS reference_no,',
            'img'       => (!empty($pCols) && in_array('profile_image', $pCols, true)) ? 'p.profile_image,' : 'NULL AS profile_image,',
            'prio'      => (!empty($pCols) && in_array('priority_category', $pCols, true)) ? 'p.priority_category,' : 'NULL AS priority_category,',
            'fu_mode'   => (!empty($pCols) && in_array('follow_up_mode', $pCols, true)) ? 'p.follow_up_mode,' : 'NULL AS follow_up_mode,',
            'vitals'        => $pHas('vitals_json') ? 'p.vitals_json,' : 'NULL AS vitals_json,',
            'fu_notes'      => $pHas('follow_up_notes') ? 'p.follow_up_notes,' : 'NULL AS follow_up_notes,',
            'cancelled_at'  => (!empty($pCols) && in_array('cancelled_at', $pCols, true)) ? 'p.cancelled_at,' : 'NULL AS cancelled_at,',
            'cancel_reason' => (!empty($pCols) && in_array('cancellation_reason', $pCols, true)) ? 'p.cancellation_reason,' : 'NULL AS cancellation_reason,',
            'doc_title'     => $dHas('title') ? 'd.title AS doctor_title,' : 'NULL AS doctor_title,',
            'doc_lic'       => $dHas('license_number') ? 'd.license_number AS doctor_license' : 'NULL AS doctor_license',
        ];
    };

    $walkinQueueOnly = !empty($_GET['walkin_queue']);
    $includeCancelledWalkins = !empty($_GET['include_cancelled']);
    $walkinActiveQueueSql = "(COALESCE(p.unscheduled_walkin, 0) = 1 OR LOWER(COALESCE(p.appointment_type, '')) = 'walk-in')";
    $excludeCancelledSql = "LOWER(COALESCE(p.status, '')) NOT IN ('cancelled', 'canceled', 'cancelled_by_patient', 'rejected', 'declined', 'no-show', 'no_show')";

    if (in_array(strtolower((string)$role), ['admin', 'superadmin'], true)) {
        $isPmiGlobal = !empty($_GET['deduplicate']);
        $filterSql = $isPmiGlobal ? '' : "AND $bookedOnlySql";
        if ($walkinQueueOnly) {
            $filterSql .= " AND {$walkinActiveQueueSql}";
            if (!$includeCancelledWalkins) {
                $filterSql .= " AND {$excludeCancelledSql}";
            }
        }
        if ($filter === 'week') {
            $filterSql .= " AND {$pCreatedDateExpr} BETWEEN '{$pWeekStart}' AND '{$pWeekEnd}'";
        } elseif ($filter === 'month') {
            $filterSql .= " AND {$pCreatedDateExpr} BETWEEN '{$pMonthStart}' AND '{$pMonthEnd}'";
        } elseif ($filter === 'year') {
            $filterSql .= " AND {$pCreatedDateExpr} BETWEEN '{$pYearStart}' AND '{$pYearEnd}'";
        }

        $opt = $buildOptionalSelects($pdo);
        $listLimit = isset($_GET['limit']) && is_numeric($_GET['limit'])
            ? max(1, min(2000, (int)$_GET['limit']))
            : ($isPmiGlobal ? 2000 : 500);
        // For PMI global registry, order booked encounters before 'registered' account stubs so latest real visit leads
        $orderSql = $isPmiGlobal
            ? "ORDER BY CASE WHEN ({$bookedOnlySql}) THEN 0 ELSE 1 END ASC, p.created_at DESC, p.id DESC"
            : "ORDER BY p.created_at DESC";
        try {
            $stmt = $pdo->prepare(
                "SELECT p.id, p.user_id, p.patient_id, {$opt['ref']} {$opt['img']} p.department, p.full_name, p.first_name, p.last_name, p.middle_initial,
                        p.gender, p.birthdate, p.age, p.contact_number, p.email,
                        p.address, p.with_companion, p.relationship_to_patient, p.appointment_recipient,
                        p.chief_complaints, p.consultation_nature, p.illness_description,
                        p.existing_medical_conditions, p.current_medications, p.referral_source,
                        p.patient_type, p.appointment_type, p.consultation_mode, p.appointment_date,
                        p.status, p.assigned_doctor, p.unscheduled_walkin, p.inquiry_only, p.mode_of_inquiry,
                        p.recommendation_remarks, p.receiver, p.hrn, p.scheduled_time, p.preferred_time_slot,
                        p.medical_history_diagnosis, p.medical_history_treatment, p.medical_history_prescription, p.active_medications,
                        p.medical_history_recorded_by, p.medical_history_date,
                        p.next_visit_date, {$opt['vitals']} {$opt['fu_notes']} {$opt['fu_mode']} {$opt['prio']}
                        p.rescheduled_by_staff, p.rescheduled_from_date, p.rescheduled_at,
                        p.teleconsult_platform, p.teleconsult_link, p.teleconsult_notes,
                        p.reminder_status, p.reminder_sent_at, {$opt['cancelled_at']} {$opt['cancel_reason']} p.created_at,
                        d.id AS doctor_id, d.status AS doctor_status, {$opt['doc_title']} {$opt['doc_lic']}
                 FROM patients p
                 LEFT JOIN doctors d ON (p.assigned_doctor = d.name OR p.assigned_doctor = CONCAT('Dr. ', d.name) OR REPLACE(p.assigned_doctor, 'Dr. ', '') = REPLACE(d.name, 'Dr. ', ''))
                 WHERE 1=1 $filterSql
                 {$orderSql}
                 LIMIT {$listLimit}"
            );
            $stmt->execute();
            $rows = $stmt->fetchAll();
            $attachPreviousHistory($pdo, $rows, false);
        } catch (Throwable $e) {
            error_log('[patients.php admin GET] ' . $e->getMessage());
            respondErr('Unable to fetch patient records.', 500);
        }

        if ($isPmiGlobal) {
            $totalEncounters = 0;
            $grouped = [];
            $keyAliases = [];
            $backfillFields = ['hrn', 'gender', 'age', 'birthdate', 'contact_number', 'email', 'address', 'profile_image'];

            foreach ($rows as $row) {
                $rowStatus = strtolower(trim((string)($row['status'] ?? '')));
                $hasDate   = !empty($row['appointment_date']) && $row['appointment_date'] !== '0000-00-00';
                $hasDept   = trim((string)($row['department'] ?? '')) !== '';
                $hasComp   = trim((string)($row['chief_complaints'] ?? '')) !== '';
                $hasNat    = trim((string)($row['consultation_nature'] ?? '')) !== '';
                $isWalkin  = !empty($row['unscheduled_walkin']) && (string)$row['unscheduled_walkin'] !== '0';
                $isBookedEncounter = ($rowStatus !== 'registered') && ($hasDate || $hasDept || $hasComp || $hasNat || $isWalkin);

                $isInqRow = !empty($row['inquiry_only'])
                    || str_starts_with(strtoupper(trim((string)($row['patient_id'] ?? ''))), 'INQ-')
                    || strtolower(trim((string)($row['appointment_type'] ?? ''))) === 'inquiry';
                $isCountedAppt = $isBookedEncounter && !$isInqRow;

                $isOtherRecip = in_array(
                    strtolower(trim((string)($row['appointment_recipient'] ?? ''))),
                    ['other patient', 'someone else / dependent'],
                    true
                );
                $noPhoto = isNoPhotoPatientRow($row);
                if ($noPhoto) {
                    $row['profile_image'] = null;
                }

                $nameNorm  = strtolower(preg_replace('/\s+/', ' ', trim((string)($row['full_name'] ?? ''))));
                $birthVal  = trim((string)($row['birthdate'] ?? ''));
                $emailNorm = strtolower(trim((string)($row['email'] ?? '')));
                $genderVal = strtolower(trim((string)($row['gender'] ?? '')));
                $uidVal    = !empty($row['user_id']) ? (int)$row['user_id'] : 0;

                $candidates = [];
                if (!$isOtherRecip && !$isWalkin && $uidVal > 0) {
                    $candidates[] = 'uid:' . $uidVal;
                }
                if ($nameNorm !== '' && $birthVal !== '' && $birthVal !== '0000-00-00') {
                    $candidates[] = 'nb:' . $nameNorm . '|' . $birthVal;
                }
                if ($nameNorm !== '' && $emailNorm !== '') {
                    $candidates[] = 'ne:' . $nameNorm . '|' . $emailNorm;
                }
                if (empty($candidates)) {
                    if ($nameNorm !== '' && $genderVal !== '') {
                        $candidates[] = 'ng:' . $nameNorm . '|' . $genderVal;
                    } elseif ($nameNorm !== '') {
                        $candidates[] = 'n:' . $nameNorm;
                    } else {
                        $candidates[] = 'id:' . ($row['id'] ?? $row['patient_id'] ?? uniqid('', true));
                    }
                }

                $key = null;
                foreach ($candidates as $cand) {
                    if (isset($keyAliases[$cand])) {
                        $key = $keyAliases[$cand];
                        break;
                    }
                }
                if ($key === null) {
                    $key = $candidates[0];
                }
                foreach ($candidates as $cand) {
                    $keyAliases[$cand] = $key;
                }

                $rowDateRaw = $hasDate
                    ? $row['appointment_date']
                    : ($isBookedEncounter ? substr((string)($row['created_at'] ?? ''), 0, 10) : '');

                $approvalStatuses = ['pending', 'for_approval', 'for_processing', 'for approval'];
                $rowIsPending = $isBookedEncounter && in_array($rowStatus, $approvalStatuses, true);

                if ($isCountedAppt) {
                    $totalEncounters++;
                }

                if (!isset($grouped[$key])) {
                    if ($isBookedEncounter) {
                        $initVisits = $isCountedAppt ? 1 : 0;
                        $row['total_visits']     = $initVisits;
                        $row['visit_count']      = $initVisits;
                        $row['completed_visits'] = ($isCountedAppt && $rowStatus === 'completed') ? 1 : 0;
                        $row['last_visit_date']  = $rowDateRaw !== '' ? date('M j, Y', strtotime($rowDateRaw)) : null;
                        $row['last_visit_raw']   = $rowDateRaw ?: null;
                        $row['has_pending_approval'] = $rowIsPending ? 1 : 0;
                        if ($rowIsPending) {
                            $row['pending_patient_id'] = $row['patient_id'] ?? $row['id'] ?? null;
                            $row['pending_status'] = $row['status'];
                            $row['pending_department'] = $row['department'] ?? null;
                            $row['pending_appointment_date'] = $rowDateRaw ?: null;
                            $row['pending_inquiry_only'] = $row['inquiry_only'] ?? 0;
                        }
                    } else {
                        // Registered patient account with 0 appointments yet
                        $row['total_visits']     = 0;
                        $row['visit_count']      = 0;
                        $row['completed_visits'] = 0;
                        $row['last_visit_date']  = null;
                        $row['last_visit_raw']   = null;
                        $row['department']       = null;
                        $row['appointment_date'] = null;
                        $row['status']           = 'registered';
                        $row['has_pending_approval'] = 0;
                        if (empty($row['canonical_patient_id']) && !empty($row['patient_id'])) {
                            $row['canonical_patient_id'] = $row['patient_id'];
                        }
                    }
                    $grouped[$key] = $row;
                } else {
                    if ($isCountedAppt) {
                        $grouped[$key]['total_visits'] = (int)($grouped[$key]['total_visits'] ?? 0) + 1;
                        $grouped[$key]['visit_count']  = $grouped[$key]['total_visits'];
                        if ($rowStatus === 'completed') {
                            $grouped[$key]['completed_visits'] = (int)($grouped[$key]['completed_visits'] ?? 0) + 1;
                        }
                    }
                    // A newer visit can hide an older booking that still needs approval.
                    if ($rowIsPending && empty($grouped[$key]['pending_patient_id'])) {
                        $grouped[$key]['has_pending_approval'] = 1;
                        $grouped[$key]['pending_patient_id'] = $row['patient_id'] ?? $row['id'] ?? null;
                        $grouped[$key]['pending_status'] = $row['status'];
                        $grouped[$key]['pending_department'] = $row['department'] ?? null;
                        $grouped[$key]['pending_appointment_date'] = $rowDateRaw ?: null;
                        $grouped[$key]['pending_inquiry_only'] = $row['inquiry_only'] ?? 0;
                    }
                    // Preserve canonical earliest PT-... ID (prefer permanent registration account ID)
                    if (!$isBookedEncounter && !empty($row['patient_id']) && stripos((string)$row['patient_id'], 'PT-') === 0) {
                        $grouped[$key]['canonical_patient_id'] = $row['patient_id'];
                    } elseif (!empty($row['canonical_patient_id'])) {
                        $grouped[$key]['canonical_patient_id'] = $row['canonical_patient_id'];
                    }
                    // Backfill missing demographics from earlier/registration rows (never backfill profile_image onto Walk-in/Other Patient rows)
                    foreach ($backfillFields as $f) {
                        if ($f === 'profile_image' && (isNoPhotoPatientRow($grouped[$key]) || $noPhoto)) {
                            continue;
                        }
                        $cur = trim((string)($grouped[$key][$f] ?? ''));
                        $alt = trim((string)($row[$f] ?? ''));
                        if (($cur === '' || $cur === '0000-00-00') && $alt !== '' && $alt !== '0000-00-00') {
                            $grouped[$key][$f] = $row[$f];
                        }
                    }
                }
            }

            // Enforce no-photo rule on Walk-in and Other Patient rows and sort: active visits first, then registered accounts
            $deduped = array_values($grouped);
            $returningCount = 0;
            foreach ($deduped as &$d) {
                if (isNoPhotoPatientRow($d)) {
                    $d['profile_image'] = null;
                }
                if ((int)($d['total_visits'] ?? 0) >= 2) {
                    $returningCount++;
                }
            }
            unset($d);

            respondOk([
                'data'    => $deduped,
                'summary' => [
                    'unique_patients'    => count($deduped),
                    'returning_patients' => $returningCount,
                    'total_encounters'   => $totalEncounters,
                ],
            ]);
        }

        respondOk(['data' => $rows]);
    }

    $whereClauses = [$bookedOnlySql];
    $params = [];
    
    if (!empty($dept)) {
        $triagePendingCondition = " OR LOWER(p.department) LIKE '%triage%' OR p.department IS NULL OR p.department = ''";
        if (stripos($dept, 'general') !== false) {
            $whereClauses[] = "(LOWER(p.department) LIKE '%general%'$triagePendingCondition)";
        } elseif (stripos($dept, 'psychiatry') !== false || stripos($dept, 'opu') !== false) {
            $whereClauses[] = "(LOWER(p.department) LIKE '%psychiatry%' OR LOWER(p.department) LIKE '%opu%'$triagePendingCondition)";
        } elseif (stripos($dept, 'neuro') !== false) {
            $whereClauses[] = "(LOWER(p.department) LIKE '%neuro%'$triagePendingCondition)";
        } else {
            $whereClauses[] = "(LOWER(p.department) = LOWER(?)$triagePendingCondition)";
            $params[] = $dept;
        }
    }
    
    if ($walkinQueueOnly) {
        $whereClauses[] = $walkinActiveQueueSql;
        if (!$includeCancelledWalkins) {
            $whereClauses[] = $excludeCancelledSql;
        }
    }

    if ($filter === 'week') {
        $whereClauses[] = "{$pCreatedDateExpr} BETWEEN '{$pWeekStart}' AND '{$pWeekEnd}'";
    } elseif ($filter === 'month') {
        $whereClauses[] = "{$pCreatedDateExpr} BETWEEN '{$pMonthStart}' AND '{$pMonthEnd}'";
    } elseif ($filter === 'year') {
        $whereClauses[] = "{$pCreatedDateExpr} BETWEEN '{$pYearStart}' AND '{$pYearEnd}'";
    }
    
    $whereSql = count($whereClauses) > 0 ? "WHERE " . implode(" AND ", $whereClauses) : "";
    
    $opt = $buildOptionalSelects($pdo);
    try {
        $stmt = $pdo->prepare(
            "SELECT p.id, p.user_id, p.patient_id, {$opt['ref']} {$opt['img']} p.department, p.full_name, p.first_name, p.last_name, p.middle_initial,
                    p.gender, p.birthdate, p.age, p.contact_number, p.email,
                    p.address, p.with_companion, p.relationship_to_patient, p.appointment_recipient,
                    p.chief_complaints, p.consultation_nature, p.illness_description,
                    p.existing_medical_conditions, p.current_medications,
                    p.patient_type, p.appointment_type, p.consultation_mode, p.appointment_date,
                    p.status, p.assigned_doctor, p.unscheduled_walkin, p.inquiry_only, p.mode_of_inquiry,
                    p.recommendation_remarks, p.receiver, p.hrn, p.scheduled_time, p.preferred_time_slot, p.referral_source,
                    p.medical_history_diagnosis, p.medical_history_treatment, p.medical_history_prescription, p.active_medications,
                    p.medical_history_recorded_by, p.medical_history_date,
                    p.next_visit_date, {$opt['vitals']} {$opt['fu_notes']} {$opt['fu_mode']} {$opt['prio']}
                    p.rescheduled_by_staff, p.rescheduled_from_date, p.rescheduled_at,
                    p.teleconsult_platform, p.teleconsult_link, p.teleconsult_notes,
                    p.reminder_status, p.reminder_sent_at, {$opt['cancelled_at']} {$opt['cancel_reason']} p.created_at,
                    d.id AS doctor_id, d.status AS doctor_status, {$opt['doc_title']} {$opt['doc_lic']}
             FROM patients p
             LEFT JOIN doctors d ON (p.assigned_doctor = d.name OR p.assigned_doctor = CONCAT('Dr. ', d.name) OR REPLACE(p.assigned_doctor, 'Dr. ', '') = REPLACE(d.name, 'Dr. ', ''))
             $whereSql
             ORDER BY p.created_at DESC
             LIMIT 500"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $attachPreviousHistory($pdo, $rows, false);
        respondOk(['data' => $rows]);
    } catch (Throwable $e) {
        error_log('[patients.php staff GET] ' . $e->getMessage());
        respondErr('Unable to fetch patient records.', 500);
    }
}

// ── POST ────────────────────────────────────────────────────────────────────
if ($method === 'POST') {
    $body      = getBody();
    $action    = $body['action']     ?? '';
    $patientId = $body['patient_id'] ?? '';
    $actor     = sessionUser();

    // Mandatory CSRF verification on all state-changing staff/admin actions
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf_token'] ?? null);
    if (!$csrfToken || !verifyCsrfToken((string)$csrfToken)) {
        respondErr('Security check failed: Missing or invalid CSRF token. Please refresh the page.', 403);
    }

    $role = $_SESSION['role'] ?? 'staff';
    $username = $_SESSION['user'] ?? '';
    $staffDept = $_SESSION['department'] ?? '';
    session_write_close(); // release session lock before DB/SMTP work so rapid clicks run concurrently

    if ($patientId === '') respondErr('patient_id is required.');

    // Verify patient exists
    $check = $pdo->prepare("SELECT * FROM patients WHERE patient_id = ?");
    $check->execute([$patientId]);
    $patient = $check->fetch();
    if (!$patient) respondErr("Patient $patientId not found.", 404);

    if ($role === 'staff' && $username) {
        $stmtDept = $pdo->prepare("SELECT department FROM users WHERE username = ?");
        $stmtDept->execute([$username]);
        $fetchedDept = $stmtDept->fetchColumn();
        if ($fetchedDept) $staffDept = $fetchedDept;
    }

function isDeptMatch($d1, $d2): bool {
    if (!$d1 || !$d2) return true;
    $a = strtolower(trim($d1));
    $b = strtolower(trim($d2));
    if ($a === 'triage pending' || $b === 'triage pending' || str_contains($a, 'triage') || str_contains($b, 'triage') || $a === '' || $b === '') return true;
    if (str_contains($a, 'management') || str_contains($b, 'management')) return true;
    if ($a === $b) return true;
    if ((str_contains($a, 'general') || str_contains($a, 'general medical')) && (str_contains($b, 'general') || str_contains($b, 'general medical'))) return true;
    if ((str_contains($a, 'psychiatry') || str_contains($a, 'opu')) && (str_contains($b, 'psychiatry') || str_contains($b, 'opu'))) return true;
    if (str_contains($a, 'neuro') && str_contains($b, 'neuro')) return true;
    return false;
}

// Allow staff full access to queue workflow actions for records visible in their dashboard
$unrestrictedStaffActions = [
    'assign_department', 'update_department', 'assign', 'reschedule_assign',
    'approve', 'accept', 'send_approval_notice', 'completed', 'referral',
    'ongoing', 'start_consultation', 'arrived', 'check_in', 'cancel', 'reject', 'cancel_walkin'
];
if (!in_array($action, $unrestrictedStaffActions, true)) {
    if ($role !== 'admin' && !empty($staffDept) && !isDeptMatch($patient['department'], $staffDept)) {
        respondErr("Unauthorized: This patient is registered to another department.", 403);
    }
}

    $name = $patient['full_name'];
    $dept = $patient['department'];

    // ── 0. Assign or Correct Department (Triage-led Routing) ─────────────
    if ($action === 'assign_department' || $action === 'update_department') {
        $pStatus = strtolower(trim($patient['status'] ?? ''));
        if ($pStatus === 'completed') {
            respondErr('Cannot modify department for completed appointments. The consultation record is finalized.', 422);
        }
        if (in_array($pStatus, ['cancelled', 'rejected'])) {
            respondErr('Cannot modify department for cancelled appointments.', 422);
        }

        $rawNew = trim($body['department'] ?? '');
        if ($rawNew === '') {
            respondErr('Department is required.');
        }

        $d = strtolower($rawNew);
        if (str_contains($d, 'general') || str_contains($d, 'medical')) {
            $cleanDept = 'General Medical';
        } elseif (str_contains($d, 'psych') || str_contains($d, 'opu')) {
            $cleanDept = 'Psychiatry';
        } elseif (str_contains($d, 'neuro')) {
            $cleanDept = 'Neurology';
        } else {
            $cleanDept = ucwords($rawNew);
        }

        $oldDept = $patient['department'] ?: 'Triage Pending';
        $upd = $pdo->prepare("
            UPDATE patients
            SET department = ?, specialty = ?, updated_at = NOW()
            WHERE patient_id = ?
        ");
        $upd->execute([$cleanDept, $cleanDept . ' Consultation', $patientId]);

        addLog($pdo, 'info', 'Department Assigned/Corrected', $actor,
               "Staff assigned/corrected department from '{$oldDept}' to '{$cleanDept}' for patient $patientId ($name) based on chief complaint.");

        respondOk([
            'message'    => "Department for $name assigned to $cleanDept based on chief complaint.",
            'department' => $cleanDept
        ]);
    }

    function findDoctorByName(PDO $pdo, string $doctor): ?array {
        $stmt = $pdo->prepare(
            "SELECT id, name, status, schedule_date
             FROM doctors
             WHERE name = ?
                OR REPLACE(name, 'Dr. ', '') = REPLACE(?, 'Dr. ', '')
                OR TRIM(REPLACE(REPLACE(LOWER(name), 'dr. ', ''), ', md', '')) = TRIM(REPLACE(REPLACE(LOWER(?), 'dr. ', ''), ', md', ''))
             LIMIT 1"
        );
        $stmt->execute([$doctor, $doctor, $doctor]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    $extractTeleconsult = static function (array $b): array {
        $hasAny = array_key_exists('teleconsult_platform', $b)
            || array_key_exists('teleconsult_link', $b)
            || array_key_exists('teleconsult_notes', $b);
        if (!$hasAny) {
            return ['provided' => false, 'platform' => null, 'link' => null, 'notes' => null];
        }
        $platform = substr(trim((string)($b['teleconsult_platform'] ?? '')), 0, 50);
        $link     = substr(trim((string)($b['teleconsult_link'] ?? '')), 0, 500);
        $notes    = substr(trim((string)($b['teleconsult_notes'] ?? '')), 0, 255);
        if ($link !== '') {
            $scheme = strtolower((string)(parse_url($link, PHP_URL_SCHEME) ?? ''));
            if (!in_array($scheme, ['http', 'https'], true) || !filter_var($link, FILTER_VALIDATE_URL)) {
                respondErr('Please enter a valid https:// teleconsultation meeting link.', 422);
            }
        }
        return [
            'provided' => true,
            'platform' => $platform !== '' ? $platform : null,
            'link'     => $link !== '' ? $link : null,
            'notes'    => $notes !== '' ? $notes : null,
        ];
    };

    // ── 1. Approve / Accept ──────────────────────────────────────────────
    if ($action === 'approve' || $action === 'accept') {
        $currSt = strtolower(trim($patient['status'] ?? ''));
        if (!in_array($currSt, ['pending', 'for_approval', 'for_processing', 'for approval'], true)) {
            respondErr("Patient is already {$patient['status']}.");
        }

        $tc = $extractTeleconsult($body);

        $isInquiry = !empty($patient['inquiry_only'])
            || strcasecmp(trim($patient['consultation_nature'] ?? ''), 'General Inquiry') === 0
            || strcasecmp(trim($patient['appointment_type'] ?? ''), 'inquiry') === 0
            || str_starts_with($patientId, 'INQ-');

        $providedDoctor = trim($body['assigned_doctor'] ?? ($body['doctor'] ?? ''));
        $effectiveDoctor = trim((string)($patient['assigned_doctor'] ?? ''));

        if ($providedDoctor !== '' && strcasecmp($providedDoctor, 'None') !== 0) {
            $docRow = findDoctorByName($pdo, $providedDoctor);
            if (!$docRow) {
                respondErr("Doctor '$providedDoctor' not found.", 422);
            }
            $docSt = strtolower(trim($docRow['status'] ?? ''));
            if (in_array($docSt, ['leave', 'out', 'on_break', 'emergency'], true)) {
                respondErr("{$docRow['name']} is currently unavailable ($docSt). Please choose an available physician or reschedule the patient.", 422);
            }
            $effectiveDoctor = $docRow['name'];
        }

        if (!$isInquiry && ($effectiveDoctor === '' || strcasecmp($effectiveDoctor, 'None') === 0)) {
            respondErr('Please assign an attending physician based on available time slots before approving this appointment.', 422);
        }

        $assignedDept = trim($body['department'] ?? '');
        if ($assignedDept !== '' && strtolower($assignedDept) !== 'triage pending') {
            $d = strtolower($assignedDept);
            if (str_contains($d, 'general') || str_contains($d, 'medical')) {
                $cleanDept = 'General Medical';
            } elseif (str_contains($d, 'psych') || str_contains($d, 'opu')) {
                $cleanDept = 'Psychiatry';
            } elseif (str_contains($d, 'neuro')) {
                $cleanDept = 'Neurology';
            } else {
                $cleanDept = ucwords($assignedDept);
            }
            $dept = $cleanDept;

            $upd = $pdo->prepare("
                UPDATE patients 
                SET status = 'approved',
                    department = ?,
                    specialty = ?,
                    assigned_doctor = CASE WHEN ? <> '' THEN ? ELSE assigned_doctor END,
                    assigned_date = CASE WHEN ? <> '' AND assigned_date IS NULL THEN CURRENT_DATE ELSE assigned_date END,
                    updated_at = CURRENT_TIMESTAMP 
                WHERE patient_id = ?
            ");
            $upd->execute([$cleanDept, $cleanDept . ' Consultation', $effectiveDoctor, $effectiveDoctor, $effectiveDoctor, $patientId]);
        } else {
            $upd = $pdo->prepare(
                "UPDATE patients
                 SET status = 'approved',
                     assigned_doctor = CASE WHEN ? <> '' THEN ? ELSE assigned_doctor END,
                     assigned_date = CASE WHEN ? <> '' AND assigned_date IS NULL THEN CURRENT_DATE ELSE assigned_date END,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE patient_id = ?"
            );
            $upd->execute([$effectiveDoctor, $effectiveDoctor, $effectiveDoctor, $patientId]);
        }
        if ($tc['provided']) {
            $pdo->prepare("UPDATE patients SET teleconsult_platform = ?, teleconsult_link = ?, teleconsult_notes = ? WHERE patient_id = ?")
                ->execute([$tc['platform'], $tc['link'], $tc['notes'], $patientId]);
        }
        addLog($pdo, 'info', 'Patient Approved', $actor,
               "Patient $patientId ($name) was approved and scheduled for $dept" . ($effectiveDoctor ? " with $effectiveDoctor." : "."));

        if (!empty($body['defer_notify'])) {
            respondOk([
                'message' => "$name has been approved and scheduled.",
                'notify_deferred' => true,
            ]);
        }

        // Flush success JSON immediately before non-blocking Email & SMS dispatch
        respondOkAndContinue(['message' => "$name has been approved and scheduled."]);

        // Dispatch Confirmation Email & SMS (Compliant with Healthcare Privacy Laws)
        $dateFormatted = !empty($patient['appointment_date'])
            ? date('M j, Y', strtotime($patient['appointment_date']))
            : 'Scheduled Clinic Day';
        $timeFormatted = !empty($patient['scheduled_time'])
            ? date('g:i A', strtotime($patient['scheduled_time']))
            : '8:00 AM';
        $consultMode = trim((string)($patient['consultation_mode'] ?? 'Face-to-Face')) ?: 'Face-to-Face';

        if (!empty($patient['email'])) {
            try {
                require_once __DIR__ . '/config/settings_helper.php';
                if ((bool)getSettingValue($pdo, 'email_confirm_enabled', true)) {
                    require_once __DIR__ . '/services/EmailService.php';
                    EmailService::sendAppointmentEmail(
                        $patient['email'],
                        $name,
                        $dateFormatted,
                        $timeFormatted,
                        $patientId,
                        'confirmed',
                        $consultMode,
                        $pdo
                    );
                }
            } catch (\Throwable $e) {
                error_log("[patients.php approve] Email error: " . $e->getMessage());
            }
        }

        if (!empty($patient['contact_number'])) {
            try {
                dispatchAutomatedApprovalSms($pdo, $patient, $dateFormatted, $timeFormatted, $consultMode, $actor);
            } catch (\Throwable $e) {
                error_log("[patients.php approve] SMS error: " . $e->getMessage());
            }
        }

        exit;
    }

    // ── 1B. Deferred Approval Confirmation Email & SMS ────────────────────
    if ($action === 'send_approval_notice') {
        $currSt = strtolower(trim($patient['status'] ?? ''));
        if (!in_array($currSt, ['approved', 'confirmed'], true)) {
            respondOk(['message' => 'Skipped notification for non-approved appointment.', 'sent' => false]);
        }
        $dateFormatted = !empty($patient['appointment_date'])
            ? date('M j, Y', strtotime($patient['appointment_date']))
            : 'Scheduled Clinic Day';
        $timeFormatted = !empty($patient['scheduled_time'])
            ? date('g:i A', strtotime($patient['scheduled_time']))
            : '8:00 AM';
        $consultMode = trim((string)($patient['consultation_mode'] ?? 'Face-to-Face')) ?: 'Face-to-Face';
        $emailSent = false;
        $smsSent   = false;

        if (!empty($patient['email'])) {
            try {
                require_once __DIR__ . '/config/settings_helper.php';
                if ((bool)getSettingValue($pdo, 'email_confirm_enabled', true)) {
                    require_once __DIR__ . '/services/EmailService.php';
                    $emailSent = EmailService::sendAppointmentEmail(
                        $patient['email'],
                        $name,
                        $dateFormatted,
                        $timeFormatted,
                        $patientId,
                        'confirmed',
                        $consultMode,
                        $pdo
                    );
                }
            } catch (\Throwable $e) {
                error_log("[patients.php send_approval_notice] Email error: " . $e->getMessage());
            }
        }
        if (!empty($patient['contact_number'])) {
            try {
                $smsSent = dispatchAutomatedApprovalSms($pdo, $patient, $dateFormatted, $timeFormatted, $consultMode, $actor);
            } catch (\Throwable $e) {
                error_log("[patients.php send_approval_notice] SMS error: " . $e->getMessage());
            }
        }
        respondOk(['message' => 'Confirmation notice processed.', 'email_sent' => $emailSent, 'sms_sent' => $smsSent]);
    }

    // ── 2. Arrived / Check-in (Facility Arrival → Direct to Consultation) ─
    if ($action === 'arrived' || $action === 'check_in') {
        $currSt = strtolower(trim($patient['status'] ?? ''));
        if (!in_array($currSt, ['approved', 'confirmed'], true)) {
            respondErr('Check-in is available after the appointment is confirmed.');
        }
        $upd = $pdo->prepare(
            "UPDATE patients SET status = 'ongoing', updated_at = NOW() WHERE patient_id = ?"
        );
        $upd->execute([$patientId]);
        addLog($pdo, 'info', 'Consultation Ongoing', $actor,
               "Patient $patientId ($name) checked in and moved directly to consultation.");
        respondOk(['message' => "$name is checked in and ready for consultation."]);
    }

    // ── 2B. Save Vital Signs (Triage / Pre-Consultation) ─────────────────
    if ($action === 'save_vitals') {
        $vitals = is_array($body['vitals'] ?? null) ? $body['vitals'] : [
            'bp'          => trim((string)($body['bp'] ?? '')),
            'temp'        => trim((string)($body['temp'] ?? '')),
            'pulse'       => trim((string)($body['pulse'] ?? '')),
            'rr'          => trim((string)($body['rr'] ?? '')),
            'spo2'        => trim((string)($body['spo2'] ?? '')),
            'weight'      => trim((string)($body['weight'] ?? '')),
            'height'      => trim((string)($body['height'] ?? '')),
        ];
        $vitals['recorded_by'] = $actor;
        $vitals['recorded_at'] = date('Y-m-d H:i:s');
        $vitalsJson = json_encode($vitals, JSON_UNESCAPED_UNICODE);

        $pdo->prepare("UPDATE patients SET vitals_json = ?, updated_at = NOW() WHERE patient_id = ?")
            ->execute([$vitalsJson, $patientId]);
        addLog($pdo, 'info', 'Vitals Recorded', $actor, "Vital signs recorded for patient $patientId ($name).");
        respondOk(['message' => "Vital signs saved for $name.", 'vitals' => $vitals]);
    }

    // ── 3. Ongoing / Start Consultation ──────────────────────────────────
    if ($action === 'ongoing' || $action === 'start_consultation') {
        $currSt = strtolower(trim($patient['status'] ?? ''));
        if ($currSt !== 'arrived') {
            respondErr('Start the consultation after the patient is checked in. Requests still waiting for approval cannot be started.');
        }
        $upd = $pdo->prepare(
            "UPDATE patients SET status = 'ongoing', updated_at = NOW() WHERE patient_id = ?"
        );
        $upd->execute([$patientId]);
        $doc = !empty($patient['assigned_doctor']) ? $patient['assigned_doctor'] : 'Attending Physician';
        addLog($pdo, 'info', 'Consultation Ongoing', $actor,
               "Patient $patientId ($name) consultation in progress with $doc.");
        respondOk(['message' => "Consultation for $name is now Ongoing."]);
    }

    // ── 4. Reject / Cancel / Decline / Soft-Cancel Walk-in ────────────────
    if ($action === 'reject' || $action === 'cancel' || $action === 'cancel_walkin') {
        $currSt = strtolower(trim((string)($patient['status'] ?? '')));
        if (in_array($currSt, ['completed', 'rejected', 'cancelled', 'canceled', 'cancelled_by_patient', 'declined', 'transferred'], true)) {
            respondErr("Cannot decline or cancel patient in '{$patient['status']}' status.", 422);
        }

        $isWalkinRow = !empty($patient['unscheduled_walkin'])
            || strtolower(trim((string)($patient['appointment_type'] ?? ''))) === 'walk-in';
        if ($action === 'cancel_walkin' && !$isWalkinRow) {
            respondErr('Only walk-in visits can be cancelled through this action.', 422);
        }

        $reason = trim((string)($body['cancellation_reason'] ?? $body['reason'] ?? ''));
        $reason = mb_substr($reason, 0, 255);
        if ($action === 'cancel_walkin' && $reason === '') {
            respondErr('Please select or enter a brief reason for cancelling this walk-in visit.', 422);
        }

        ensureCancellationAuditColumns($pdo);

        $cancelledAt = date('Y-m-d H:i:s');
        $upd = $pdo->prepare(
            "UPDATE patients
             SET status = 'Cancelled',
                 cancelled_at = ?,
                 cancellation_reason = ?,
                 updated_at = NOW()
             WHERE patient_id = ?"
        );
        $upd->execute([$cancelledAt, $reason !== '' ? $reason : null, $patientId]);

        $refNo = trim((string)($patient['reference_no'] ?? ''));
        try {
            if ($refNo !== '') {
                $pdo->prepare(
                    "UPDATE appointments
                     SET status = 'Cancelled',
                         cancelled_at = ?,
                         cancellation_reason = ?,
                         updated_at = NOW()
                     WHERE patient_id = ? OR reference_no = ?"
                )->execute([$cancelledAt, $reason !== '' ? $reason : null, $patientId, $refNo]);
            } else {
                $pdo->prepare(
                    "UPDATE appointments
                     SET status = 'Cancelled',
                         cancelled_at = ?,
                         cancellation_reason = ?,
                         updated_at = NOW()
                     WHERE patient_id = ?"
                )->execute([$cancelledAt, $reason !== '' ? $reason : null, $patientId]);
            }
        } catch (Throwable $ignoreApptCol) {
            try {
                if ($refNo !== '') {
                    $pdo->prepare("UPDATE appointments SET status = 'Cancelled', updated_at = NOW() WHERE patient_id = ? OR reference_no = ?")
                        ->execute([$patientId, $refNo]);
                } else {
                    $pdo->prepare("UPDATE appointments SET status = 'Cancelled', updated_at = NOW() WHERE patient_id = ?")
                        ->execute([$patientId]);
                }
            } catch (Throwable $ignoreAppt) {}
        }

        $refLbl = $refNo !== '' ? $refNo : $patientId;
        $reasonNote = $reason !== '' ? " Reason: {$reason}." : '';
        addLog(
            $pdo,
            'info',
            $action === 'cancel_walkin' ? 'Walk-in Visit Cancelled' : 'Patient Cancelled/Declined',
            $actor,
            "Visit {$refLbl} ({$name}) marked as Cancelled by staff.{$reasonNote}"
        );
        respondOk([
            'message'             => $action === 'cancel_walkin'
                ? "Walk-in visit {$refLbl} ({$name}) marked as Cancelled."
                : "Appointment for {$name} has been cancelled/declined.",
            'patient_id'          => $patientId,
            'status'              => 'Cancelled',
            'cancelled_at'        => $cancelledAt,
            'cancellation_reason' => $reason !== '' ? $reason : null,
        ]);
    }

    // ── 5. Assign Doctor ──────────────────────────────────────────────────
    if ($action === 'assign') {
        $doctor = trim($body['doctor'] ?? '');
        if ($doctor === '') respondErr('doctor name is required.');

        $doc = findDoctorByName($pdo, $doctor);

        if (!$doc) respondErr("Doctor '$doctor' not found.");
        $docSt = strtolower(trim($doc['status'] ?? ''));
        if (in_array($docSt, ['leave', 'out', 'on_break', 'emergency'], true)) {
            respondErr("{$doc['name']} is currently unavailable ($docSt). Please choose another physician or reschedule the patient.", 422);
        }
        $todayYmd = date('Y-m-d');
        $targetDate = !empty($patient['appointment_date']) ? substr((string)$patient['appointment_date'], 0, 10) : $todayYmd;
        $docSchedDate = !empty($doc['schedule_date']) ? substr((string)$doc['schedule_date'], 0, 10) : '';
        if ($docSchedDate !== '' && $docSchedDate >= $todayYmd && $docSchedDate !== $targetDate) {
            respondErr("{$doc['name']} is scheduled for {$docSchedDate}, not {$targetDate}. Please select an available physician.", 422);
        }

        $canonicalDoc = $doc['name'];
        $upd = $pdo->prepare(
            "UPDATE patients
             SET assigned_doctor = ?, assigned_date = CURRENT_DATE, updated_at = CURRENT_TIMESTAMP
             WHERE patient_id = ?"
        );
        $upd->execute([$canonicalDoc, $patientId]);

        addLog($pdo, 'info', 'Doctor Assigned', $actor,
               "$canonicalDoc assigned to patient $patientId ($name).");

        respondOk(['message' => "$canonicalDoc has been assigned to $name.", 'assigned_doctor' => $canonicalDoc]);
    }

    // ── 5B. Reschedule & Assign Physician (After Calling Patient) ────────
    if ($action === 'reschedule_assign') {
        $currSt = strtolower(trim($patient['status'] ?? ''));
        if (in_array($currSt, ['completed', 'rejected', 'cancelled', 'transferred'], true)) {
            respondErr("Cannot reschedule or reassign patient in '{$patient['status']}' status.", 422);
        }

        $doctor = trim($body['doctor'] ?? '');
        $newDate = trim($body['appointment_date'] ?? '');
        $rawSlot = trim($body['preferred_time_slot'] ?? '');
        $approveNow = !empty($body['approve_now']);
        $tc = $extractTeleconsult($body);

        if ($doctor === '') respondErr('Attending physician is required.', 422);
        if ($newDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
            respondErr('A valid appointment date (YYYY-MM-DD) is required.', 422);
        }
        if ($newDate < date('Y-m-d')) {
            respondErr('Appointment date cannot be in the past.', 422);
        }
        if ((int)date('w', strtotime($newDate)) === 0) {
            respondErr('Hospital clinics are closed on Sundays. Please pick a Monday to Saturday date.', 422);
        }

        $doc = findDoctorByName($pdo, $doctor);
        if (!$doc) respondErr("Doctor '$doctor' not found.", 422);
        $docSt = strtolower(trim($doc['status'] ?? ''));
        if (in_array($docSt, ['leave', 'out', 'on_break', 'emergency'], true)) {
            respondErr("{$doc['name']} is currently unavailable ($docSt). Please select an available physician.", 422);
        }
        $todayYmd = date('Y-m-d');
        $docSchedDate = !empty($doc['schedule_date']) ? substr((string)$doc['schedule_date'], 0, 10) : '';
        if ($docSchedDate !== '' && $docSchedDate >= $todayYmd && $docSchedDate !== $newDate) {
            respondErr("{$doc['name']} is scheduled for {$docSchedDate}, not {$newDate}. Please select an available physician.", 422);
        }

        $isMorning = stripos($rawSlot, 'morning') !== false || stripos($rawSlot, '8:00') !== false;
        $isAfternoon = !$isMorning && (stripos($rawSlot, 'afternoon') !== false || stripos($rawSlot, '1:00') !== false || stripos($rawSlot, '13:00') !== false);
        if (!$isAfternoon && !$isMorning) {
            respondErr('Please select either Morning or Afternoon time block.', 422);
        }

        $slotLabel = $isAfternoon ? 'Afternoon (1:00 PM - 5:00 PM)' : 'Morning (8:00 AM - 12:00 PM)';
        $scheduledTime = $isAfternoon ? '13:00:00' : '08:00:00';
        $endTime = $isAfternoon ? '17:00:00' : '12:00:00';
        $canonicalDoc = $doc['name'];

        $oldDate = trim((string)($patient['appointment_date'] ?? ''));
        $oldSlot = trim((string)($patient['preferred_time_slot'] ?? ''));
        $isRescheduled = ($oldDate !== '' && $oldDate !== $newDate) || ($oldSlot !== '' && strcasecmp($oldSlot, $slotLabel) !== 0);
        $fromDateVal = ($oldDate !== '' && $oldDate !== $newDate) ? $oldDate : ($patient['rescheduled_from_date'] ?? ($oldDate !== '' ? $oldDate : null));
        $reschedSql = $isRescheduled
            ? ", rescheduled_by_staff = 1, rescheduled_from_date = ?, rescheduled_at = NOW()"
            : "";

        $willApprove = $approveNow && in_array($currSt, ['pending', 'for_approval', 'for_processing', 'for approval'], true);
        if ($willApprove) {
            $upd = $pdo->prepare(
                "UPDATE patients
                 SET assigned_doctor = ?,
                     assigned_date = CURRENT_DATE,
                     appointment_date = ?,
                     preferred_time_slot = ?,
                     scheduled_time = ?,
                     status = 'approved'{$reschedSql},
                     updated_at = CURRENT_TIMESTAMP
                 WHERE patient_id = ?"
            );
            $params = [$canonicalDoc, $newDate, $slotLabel, $scheduledTime];
            if ($isRescheduled) $params[] = $fromDateVal;
            $params[] = $patientId;
            $upd->execute($params);
        } else {
            $upd = $pdo->prepare(
                "UPDATE patients
                 SET assigned_doctor = ?,
                     assigned_date = CURRENT_DATE,
                     appointment_date = ?,
                     preferred_time_slot = ?,
                     scheduled_time = ?{$reschedSql},
                     updated_at = CURRENT_TIMESTAMP
                 WHERE patient_id = ?"
            );
            $params = [$canonicalDoc, $newDate, $slotLabel, $scheduledTime];
            if ($isRescheduled) $params[] = $fromDateVal;
            $params[] = $patientId;
            $upd->execute($params);
        }

        $refNo = trim((string)($patient['reference_no'] ?? ''));
        if ($tc['provided']) {
            $pdo->prepare("UPDATE patients SET teleconsult_platform = ?, teleconsult_link = ?, teleconsult_notes = ? WHERE patient_id = ?")
                ->execute([$tc['platform'], $tc['link'], $tc['notes'], $patientId]);
        }
        try {
            if ($refNo !== '') {
                $apptUpd = $pdo->prepare(
                    "UPDATE appointments
                     SET appointment_date = ?, start_time = ?, end_time = ?, preferred_time_slot = ?
                     WHERE reference_no = ? OR patient_id = ?"
                );
                $apptUpd->execute([$newDate, $scheduledTime, $endTime, $slotLabel, $refNo, $patientId]);
            } else {
                $apptUpd = $pdo->prepare(
                    "UPDATE appointments
                     SET appointment_date = ?, start_time = ?, end_time = ?, preferred_time_slot = ?
                     WHERE patient_id = ?"
                );
                $apptUpd->execute([$newDate, $scheduledTime, $endTime, $slotLabel, $patientId]);
            }
        } catch (\Throwable $ignoreApptUpd) {}

        $logTitle = $willApprove ? 'Schedule Updated & Approved' : 'Schedule & Physician Updated';
        addLog($pdo, 'info', $logTitle, $actor,
               "Staff coordinated new schedule for $patientId ($name): $newDate ($slotLabel) with $canonicalDoc" . ($willApprove ? ' [Approved]' : '') . '.');

        $rescheduleResp = [
            'message' => $willApprove
                ? "Schedule updated to $newDate ($slotLabel), assigned $canonicalDoc, and appointment approved."
                : "Schedule updated to $newDate ($slotLabel) with $canonicalDoc.",
            'assigned_doctor'      => $canonicalDoc,
            'appointment_date'     => $newDate,
            'preferred_time_slot'  => $slotLabel,
            'teleconsult_platform' => $tc['provided'] ? $tc['platform'] : ($patient['teleconsult_platform'] ?? null),
            'teleconsult_link'     => $tc['provided'] ? $tc['link'] : ($patient['teleconsult_link'] ?? null),
            'teleconsult_notes'    => $tc['provided'] ? $tc['notes'] : ($patient['teleconsult_notes'] ?? null),
        ];

        if (!empty($body['defer_notify'])) {
            $rescheduleResp['notify_deferred'] = $willApprove;
            respondOk($rescheduleResp);
        }

        respondOkAndContinue($rescheduleResp);

        if ($willApprove) {
            $dateFormatted = date('M j, Y', strtotime($newDate));
            $timeFormatted = date('g:i A', strtotime($scheduledTime));
            $consultMode = trim((string)($patient['consultation_mode'] ?? 'Face-to-Face')) ?: 'Face-to-Face';
            if (!empty($patient['email'])) {
                try {
                    require_once __DIR__ . '/config/settings_helper.php';
                    if ((bool)getSettingValue($pdo, 'email_confirm_enabled', true)) {
                        require_once __DIR__ . '/services/EmailService.php';
                        EmailService::sendAppointmentEmail($patient['email'], $name, $dateFormatted, $timeFormatted, $patientId, 'confirmed', $consultMode, $pdo);
                    }
                } catch (\Throwable $e) {
                    error_log("[patients.php reschedule_assign] Email error: " . $e->getMessage());
                }
            }
            if (!empty($patient['contact_number'])) {
                try {
                    require_once __DIR__ . '/services/SmsService.php';
                    SmsService::sendConfirmationSms($patient['contact_number'], $dateFormatted, $timeFormatted, $patientId, $consultMode);
                } catch (\Throwable $e) {
                    error_log("[patients.php reschedule_assign] SMS error: " . $e->getMessage());
                }
            }
        }

        exit;
    }

    // ── 6. No-Show ────────────────────────────────────────────────────────
    if ($action === 'no-show') {
        $upd = $pdo->prepare(
            "UPDATE patients SET status = 'no-show', updated_at = NOW() WHERE patient_id = ?"
        );
        $upd->execute([$patientId]);

        addLog($pdo, 'info', 'Patient No-Show', $actor,
               "Patient $patientId ($name) marked as no-show.");
        respondOk(['message' => "$name marked as no-show."]);
    }

    $upsertLinkedFollowUpAppointment = static function (
        PDO $pdo,
        array $sourcePatient,
        string $nextVisit,
        string $cleanMode,
        ?string $canonicalDoc,
        string $followUpNote,
        string $actor
    ): array {
        $srcPid = (string)($sourcePatient['patient_id'] ?? '');
        $srcId  = (int)($sourcePatient['id'] ?? 0);
        $srcSt  = strtolower(trim((string)($sourcePatient['status'] ?? '')));
        $srcNat = strtolower(trim((string)($sourcePatient['consultation_nature'] ?? '')));
        $effectiveDoc = ($canonicalDoc !== null && $canonicalDoc !== '')
            ? $canonicalDoc
            : (trim((string)($sourcePatient['assigned_doctor'] ?? '')) ?: null);

        $fuReason = $followUpNote !== ''
            ? $followUpNote
            : (trim((string)($sourcePatient['medical_history_diagnosis'] ?? ''))
                ?: trim((string)($sourcePatient['chief_complaints'] ?? 'Post-consultation follow-up')));
        $complaintText = stripos($fuReason, 'follow-up') === 0 ? $fuReason : ('Follow-up: ' . $fuReason);

        $pCols = [];
        try { $pCols = dbTableColumns($pdo, 'patients'); } catch (Throwable $ignoreCols) {}
        $hasFuMode  = in_array('follow_up_mode', $pCols, true);
        $hasFuNotes = in_array('follow_up_notes', $pCols, true);
        $hasRefNo   = in_array('reference_no', $pCols, true);
        $hasProfImg = in_array('profile_image', $pCols, true);

        $syncApptsMirror = static function (PDO $pdo, string $fuPid, ?string $refNo, string $dept, string $date, string $mode, string $slotLabel, string $schedTime, string $endTime, string $notes): void {
            try {
                $existingApptId = null;
                if ($refNo) {
                    $chk = $pdo->prepare("SELECT id FROM appointments WHERE reference_no = ? OR patient_id = ? ORDER BY id DESC LIMIT 1");
                    $chk->execute([$refNo, $fuPid]);
                    $existingApptId = $chk->fetchColumn();
                } else {
                    $chk = $pdo->prepare("SELECT id FROM appointments WHERE patient_id = ? ORDER BY id DESC LIMIT 1");
                    $chk->execute([$fuPid]);
                    $existingApptId = $chk->fetchColumn();
                }
                if ($existingApptId) {
                    $pdo->prepare("UPDATE appointments SET appointment_date = ?, start_time = ?, end_time = ?, consultation_mode = ?, preferred_time_slot = ?, notes = ? WHERE id = ?")
                        ->execute([$date, $schedTime, $endTime, $mode, $slotLabel, $notes, (int)$existingApptId]);
                } else {
                    $pdo->prepare("INSERT INTO appointments (patient_id, department, appointment_date, start_time, end_time, status, notes, consultation_mode, preferred_time_slot, reference_no) VALUES (?, ?, ?, ?, ?, 'scheduled', ?, ?, ?, ?)")
                        ->execute([$fuPid, $dept, $date, $schedTime, $endTime, $notes, $mode, $slotLabel, $refNo]);
                }
            } catch (Throwable $ignoreAppt) {
                try {
                    $pdo->prepare("INSERT INTO appointments (patient_id, department, appointment_date, start_time, end_time, status, notes) VALUES (?, ?, ?, ?, ?, 'scheduled', ?)")
                        ->execute([$fuPid, $dept, $date, $schedTime, $endTime, $notes]);
                } catch (Throwable $ignoreFallback) {}
            }
        };

        $isActiveFollowUpRow = str_contains($srcNat, 'follow')
            && !in_array($srcSt, ['completed', 'cancelled', 'rejected', 'no-show', 'transferred'], true);

        if ($isActiveFollowUpRow) {
            $slotLabel = trim((string)($sourcePatient['preferred_time_slot'] ?? '')) ?: 'Morning (8:00 AM - 12:00 PM)';
            $schedTime = trim((string)($sourcePatient['scheduled_time'] ?? '')) ?: '08:00:00';
            $endTime   = stripos($slotLabel, 'afternoon') !== false ? '17:00:00' : '12:00:00';

            $sets = ['appointment_date = ?', 'consultation_mode = ?', 'assigned_doctor = COALESCE(?, assigned_doctor)', 'chief_complaints = ?', 'updated_at = CURRENT_TIMESTAMP'];
            $vals = [$nextVisit, $cleanMode, $effectiveDoc, $complaintText];
            if ($hasFuMode) { $sets[] = 'follow_up_mode = ?'; $vals[] = $cleanMode; }
            if ($hasFuNotes) { $sets[] = 'follow_up_notes = ?'; $vals[] = $followUpNote !== '' ? $followUpNote : null; }
            $vals[] = $srcPid;
            $pdo->prepare("UPDATE patients SET " . implode(', ', $sets) . " WHERE patient_id = ?")->execute($vals);

            $syncApptsMirror($pdo, $srcPid, $sourcePatient['reference_no'] ?? null, (string)($sourcePatient['department'] ?? ''), $nextVisit, $cleanMode, $slotLabel, $schedTime, $endTime, 'Scheduled follow-up consultation: ' . $fuReason);
            return ['followup_patient_id' => $srcPid, 'reference_no' => $sourcePatient['reference_no'] ?? null, 'created' => false];
        }

        // Look for an existing active Follow-up Consultation for this same person in the same department after $srcId
        $existingFu = null;
        try {
            $matchClauses = [];
            $matchParams  = [$srcId, (string)($sourcePatient['full_name'] ?? '')];
            if (!empty($sourcePatient['hrn'])) { $matchClauses[] = 'hrn = ?'; $matchParams[] = (string)$sourcePatient['hrn']; }
            if (!empty($sourcePatient['email'])) { $matchClauses[] = 'LOWER(TRIM(email)) = LOWER(TRIM(?))'; $matchParams[] = (string)$sourcePatient['email']; }
            if (!empty($sourcePatient['user_id'])) { $matchClauses[] = 'user_id = ?'; $matchParams[] = (int)$sourcePatient['user_id']; }
            $idExtraSql = !empty($matchClauses) ? (' AND (' . implode(' OR ', $matchClauses) . ')') : '';
            $selRef = $hasRefNo ? ', reference_no' : '';
            $findStmt = $pdo->prepare(
                "SELECT id, patient_id, department, preferred_time_slot, scheduled_time{$selRef}
                 FROM patients
                 WHERE id > ?
                   AND LOWER(TRIM(COALESCE(full_name, ''))) = LOWER(TRIM(?))
                   {$idExtraSql}
                   AND LOWER(COALESCE(consultation_nature, '')) LIKE '%follow%'
                   AND COALESCE(inquiry_only, 0) = 0
                   AND LOWER(COALESCE(status, '')) NOT IN ('completed', 'cancelled', 'rejected', 'no-show', 'transferred')
                 ORDER BY id DESC
                 LIMIT 5"
            );
            $findStmt->execute($matchParams);
            foreach ($findStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $cand) {
                if (isDeptMatch($cand['department'] ?? '', $sourcePatient['department'] ?? '')) {
                    $existingFu = $cand;
                    break;
                }
            }
        } catch (Throwable $ignoreFindFu) {}

        if ($existingFu) {
            $fuPid = (string)$existingFu['patient_id'];
            $slotLabel = trim((string)($existingFu['preferred_time_slot'] ?? '')) ?: 'Morning (8:00 AM - 12:00 PM)';
            $schedTime = trim((string)($existingFu['scheduled_time'] ?? '')) ?: '08:00:00';
            $endTime   = stripos($slotLabel, 'afternoon') !== false ? '17:00:00' : '12:00:00';

            $sets = ['appointment_date = ?', 'consultation_mode = ?', 'assigned_doctor = COALESCE(?, assigned_doctor)', 'chief_complaints = ?', 'updated_at = CURRENT_TIMESTAMP'];
            $vals = [$nextVisit, $cleanMode, $effectiveDoc, $complaintText];
            if ($hasFuMode) { $sets[] = 'follow_up_mode = ?'; $vals[] = $cleanMode; }
            if ($hasFuNotes) { $sets[] = 'follow_up_notes = ?'; $vals[] = $followUpNote !== '' ? $followUpNote : null; }
            $vals[] = $fuPid;
            $pdo->prepare("UPDATE patients SET " . implode(', ', $sets) . " WHERE patient_id = ?")->execute($vals);

            $syncApptsMirror($pdo, $fuPid, $existingFu['reference_no'] ?? null, (string)($sourcePatient['department'] ?? ''), $nextVisit, $cleanMode, $slotLabel, $schedTime, $endTime, 'Scheduled follow-up consultation: ' . $fuReason);
            return ['followup_patient_id' => $fuPid, 'reference_no' => $existingFu['reference_no'] ?? null, 'created' => false];
        }

        // Create a real linked Follow-up Consultation appointment (visible in Follow-up tab, Appointment Queue, Calendar, and Patient Portal)
        $newFuPid  = dbNextPatientId($pdo);
        $slotLabel = 'Morning (8:00 AM - 12:00 PM)';
        $schedTime = '08:00:00';
        $endTime   = '12:00:00';

        $cols = [
            'patient_id', 'user_id', 'department', 'full_name', 'first_name', 'last_name', 'middle_initial',
            'gender', 'birthdate', 'age', 'contact_number', 'email', 'address',
            'with_companion', 'relationship_to_patient', 'appointment_recipient',
            'chief_complaints', 'consultation_nature', 'illness_description',
            'existing_medical_conditions', 'current_medications',
            'patient_type', 'appointment_type', 'consultation_mode', 'appointment_date',
            'referral_source', 'status', 'assigned_doctor', 'assigned_date', 'receiver',
            'unscheduled_walkin', 'inquiry_only', 'hrn', 'specialty',
            'scheduled_time', 'preferred_time_slot', 'active_medications'
        ];
        $vals = [
            $newFuPid,
            $sourcePatient['user_id'] ?? null,
            $sourcePatient['department'] ?? 'General Medical',
            $sourcePatient['full_name'] ?? 'Patient',
            $sourcePatient['first_name'] ?? null,
            $sourcePatient['last_name'] ?? null,
            $sourcePatient['middle_initial'] ?? null,
            $sourcePatient['gender'] ?? null,
            $sourcePatient['birthdate'] ?? null,
            $sourcePatient['age'] ?? null,
            $sourcePatient['contact_number'] ?? null,
            $sourcePatient['email'] ?? null,
            $sourcePatient['address'] ?? null,
            isset($sourcePatient['with_companion']) ? (int)$sourcePatient['with_companion'] : 0,
            $sourcePatient['relationship_to_patient'] ?? null,
            $sourcePatient['appointment_recipient'] ?? 'Patient (Me)',
            $complaintText,
            'Follow-up Consultation',
            $sourcePatient['illness_description'] ?? null,
            $sourcePatient['existing_medical_conditions'] ?? null,
            $sourcePatient['current_medications'] ?? null,
            'returning',
            'online',
            $cleanMode,
            $nextVisit,
            $sourcePatient['referral_source'] ?? null,
            'approved',
            $effectiveDoc,
            date('Y-m-d'),
            $actor,
            0,
            0,
            $sourcePatient['hrn'] ?? null,
            $sourcePatient['specialty'] ?? (($sourcePatient['department'] ?? 'General Medical') . ' Consultation'),
            $schedTime,
            $slotLabel,
            $sourcePatient['active_medications'] ?? null,
        ];
        if ($hasProfImg) {
            $cols[] = 'profile_image';
            $vals[] = !isNoPhotoPatientRow($sourcePatient) ? ($sourcePatient['profile_image'] ?? null) : null;
        }
        if ($hasFuMode)  { $cols[] = 'follow_up_mode'; $vals[] = $cleanMode; }
        if ($hasFuNotes) { $cols[] = 'follow_up_notes'; $vals[] = $followUpNote !== '' ? $followUpNote : null; }

        $phSql = implode(', ', array_fill(0, count($cols), '?'));
        $insId = dbInsertGetId($pdo, "INSERT INTO patients (" . implode(', ', $cols) . ") VALUES ({$phSql})", $vals);
        $fuRefNo = sprintf('APT-%s-%04d', date('Y'), $insId);
        if ($hasRefNo) {
            try {
                $pdo->prepare("UPDATE patients SET reference_no = ? WHERE id = ?")->execute([$fuRefNo, $insId]);
            } catch (Throwable $ignoreRefUpd) {}
        }

        $syncApptsMirror($pdo, $newFuPid, $fuRefNo, (string)($sourcePatient['department'] ?? 'General Medical'), $nextVisit, $cleanMode, $slotLabel, $schedTime, $endTime, 'Scheduled follow-up consultation: ' . $fuReason);
        return ['followup_patient_id' => $newFuPid, 'reference_no' => $fuRefNo, 'created' => true];
    };

    // ── 7. Completed (Final Step: Officially signed off by Doctor OR Inquiry Resolved) ────────
    if ($action === 'completed') {
        $isInquiry = !empty($patient['inquiry_only']) || ($patient['consultation_nature'] ?? '') === 'General Inquiry';
        $completeStatus = strtolower(trim($patient['status'] ?? ''));
        if (!$isInquiry && !in_array($completeStatus, ['arrived', 'ongoing'], true)) {
            respondErr('Complete the visit only for checked-in or in-consultation patients.');
        }

        $diag         = trim($body['diagnosis'] ?? '');
        $rx           = trim($body['prescription'] ?? '');
        $plan         = trim($body['treatment_plan'] ?? '');
        $note         = trim($body['note'] ?? '');
        $medName      = trim($body['medicine_name'] ?? '');
        $medDosage    = trim($body['dosage'] ?? '');
        $medQuantity  = trim($body['quantity'] ?? '');
        $nextVisit    = trim($body['next_visit_date'] ?? '');
        $followUpMode = trim($body['follow_up_mode'] ?? '');
        $followUpNote = trim($body['follow_up_notes'] ?? '');
        $vitalsInput  = is_array($body['vitals'] ?? null) ? $body['vitals'] : null;
        $medicinesArr = is_array($body['medicines'] ?? null) ? $body['medicines'] : [];

        $vitalsJson = null;
        if ($vitalsInput) {
            $hasAnyVital = false;
            foreach (['bp', 'temp', 'pulse', 'rr', 'spo2', 'weight', 'height'] as $vk) {
                if (trim((string)($vitalsInput[$vk] ?? '')) !== '') {
                    $hasAnyVital = true;
                    break;
                }
            }
            if ($hasAnyVital) {
                $vitalsInput['recorded_by'] = $actor;
                $vitalsInput['recorded_at'] = date('Y-m-d H:i:s');
                $vitalsJson = json_encode($vitalsInput, JSON_UNESCAPED_UNICODE);
            }
        }

        // Build structured active_medications JSON (supports multi-drug manual Rx array or single medicine)
        $activeMedsJson = null;
        if (!empty($medicinesArr)) {
            $cleanMeds = [];
            foreach ($medicinesArr as $mItem) {
                if (!is_array($mItem)) continue;
                $mn = trim((string)($mItem['medicine_name'] ?? ($mItem['name'] ?? '')));
                if ($mn === '') continue;
                $df  = trim((string)($mItem['dosage_form'] ?? ''));
                $sig = trim((string)($mItem['sig'] ?? ($mItem['instructions'] ?? ($mItem['dosage'] ?? ''))));
                $qty = trim((string)($mItem['quantity'] ?? ''));
                $cleanMeds[] = [
                    'medicine_name' => $mn,
                    'dosage_form'   => $df,
                    'quantity'      => $qty,
                    'sig'           => $sig ?: 'Take as directed by physician',
                    'dosage'        => $sig ?: ($df ?: 'Take as directed by physician'),
                    'diagnosis'     => $diag ?: 'Clinical Consultation',
                    'recorded_by'   => $actor,
                    'prescribed_at' => date('Y-m-d H:i:s')
                ];
            }
            if (!empty($cleanMeds)) {
                $activeMedsJson = json_encode($cleanMeds, JSON_UNESCAPED_UNICODE);
            }
        } elseif ($medName !== '' || $rx !== '') {
            $parsedName = $medName;
            $parsedDose = $medDosage;
            $parsedQty  = $medQuantity;

            if ($parsedName === '' && $rx !== '') {
                $lines = preg_split('/\r\n|\r|\n/', $rx);
                $firstLine = trim($lines[0] ?? '');
                $firstLine = preg_replace('/^Rx:\s*/i', '', $firstLine);
                if (preg_match('/^(.*?)\s+#([0-9].*)$/', $firstLine, $m)) {
                    $parsedName = trim($m[1]);
                    if ($parsedQty === '') $parsedQty = trim($m[2]);
                } else {
                    $parsedName = $firstLine;
                }
                foreach ($lines as $ln) {
                    if (preg_match('/^Sig:\s*(.+)$/i', trim($ln), $sm)) {
                        if ($parsedDose === '') $parsedDose = trim($sm[1]);
                    }
                }
                if ($parsedDose === '' && count($lines) > 1) {
                    $parsedDose = trim($lines[1]);
                }
            }

            if ($parsedName !== '') {
                $medPayload = [
                    'medicine_name' => $parsedName,
                    'dosage'        => $parsedDose ?: 'Take as directed by physician',
                    'quantity'      => $parsedQty ?: 'Prescribed supply',
                    'diagnosis'     => $diag ?: 'Clinical Consultation',
                    'treatment'     => $plan ?: '',
                    'prescription'  => $rx,
                    'recorded_by'   => $actor,
                    'prescribed_at' => date('Y-m-d H:i:s')
                ];
                $activeMedsJson = json_encode($medPayload, JSON_UNESCAPED_UNICODE);
            }
        }

        $encodedAt = date('Y-m-d H:i:s');
        $cleanNextVisit = null;
        if ($nextVisit !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextVisit)) {
                respondErr('Follow-up date must be a valid date (YYYY-MM-DD).', 422);
            }
            if ($nextVisit <= date('Y-m-d')) {
                respondErr('Follow-up date must be a future date (starting tomorrow).', 422);
            }
            if ((int)date('w', strtotime($nextVisit)) === 0) {
                respondErr('Hospital clinics are closed on Sundays. Please pick a Monday to Saturday follow-up date.', 422);
            }
            $cleanNextVisit = $nextVisit;
        }

        $cleanFollowUpMode = null;
        if ($followUpMode !== '') {
            if (strcasecmp($followUpMode, 'Teleconsultation') === 0) {
                $cleanFollowUpMode = 'Teleconsultation';
            } elseif (strcasecmp($followUpMode, 'Face-to-Face') === 0 || strcasecmp($followUpMode, 'In-Person') === 0) {
                $cleanFollowUpMode = 'Face-to-Face';
            } else {
                respondErr('Follow-up mode must be Face-to-Face or Teleconsultation.', 422);
            }
        }

        try {
            $pCols = dbTableColumns($pdo, 'patients');
            if (!in_array('follow_up_mode', $pCols, true)) {
                if (dbIsPgsql()) {
                    @$pdo->exec("ALTER TABLE patients ADD COLUMN IF NOT EXISTS follow_up_mode VARCHAR(40) NULL");
                } else {
                    @$pdo->exec("ALTER TABLE patients ADD COLUMN follow_up_mode VARCHAR(40) NULL");
                }
            }
        } catch (Throwable $ignoreFuCol) {}

        if ($diag !== '' || $rx !== '' || $plan !== '' || $activeMedsJson !== null || $cleanNextVisit !== null || $cleanFollowUpMode !== null || $followUpNote !== '' || $vitalsJson !== null) {
            $upd = $pdo->prepare(
                "UPDATE patients 
                 SET status = 'completed', 
                     reminder_status = CASE 
                         WHEN reminder_status = 'Sent' THEN 'Sent' 
                         ELSE 'Completed' 
                     END,
                     medical_history_diagnosis = COALESCE(?, medical_history_diagnosis),
                     medical_history_treatment = COALESCE(?, medical_history_treatment),
                     medical_history_prescription = COALESCE(?, medical_history_prescription),
                     active_medications = COALESCE(?, active_medications),
                     next_visit_date = COALESCE(?, next_visit_date),
                     follow_up_mode = COALESCE(?, follow_up_mode),
                     follow_up_notes = COALESCE(?, follow_up_notes),
                     vitals_json = COALESCE(?, vitals_json),
                     medical_history_recorded_by = ?,
                     medical_history_date = ?,
                     updated_at = ? 
                 WHERE patient_id = ?"
            );
            $upd->execute([
                $diag ?: null,
                $plan ?: null,
                $rx ?: null,
                $activeMedsJson,
                $cleanNextVisit,
                $cleanFollowUpMode,
                $followUpNote ?: null,
                $vitalsJson,
                $actor,
                $encodedAt,
                $encodedAt,
                $patientId
            ]);
        } else {
            $upd = $pdo->prepare(
                "UPDATE patients 
                 SET status = 'completed', 
                     reminder_status = CASE 
                         WHEN reminder_status = 'Sent' THEN 'Sent' 
                         ELSE 'Completed' 
                     END,
                     medical_history_recorded_by = COALESCE(medical_history_recorded_by, ?),
                     medical_history_date = COALESCE(medical_history_date, ?),
                     updated_at = ? 
                 WHERE patient_id = ?"
            );
            $upd->execute([$actor, $encodedAt, $encodedAt, $patientId]);
        }

        if ($isInquiry) {
            $resolveNote = $note ?: ($diag ?: 'Inquiry addressed and resolved.');
            $noteStmt = $pdo->prepare("INSERT INTO progress_notes (patient_id, note, noted_by) VALUES (?, ?, ?)");
            $noteStmt->execute([$patientId, "Inquiry Resolved: " . $resolveNote, $actor]);
        }

        $linkedFollowUp = null;
        if (!$isInquiry && $cleanNextVisit !== null) {
            try {
                $fuSource = $patient;
                $fuSource['medical_history_diagnosis'] = $diag !== '' ? $diag : ($patient['medical_history_diagnosis'] ?? null);
                $fuSource['active_medications'] = $activeMedsJson !== null ? $activeMedsJson : ($patient['active_medications'] ?? null);
                $linkedFollowUp = $upsertLinkedFollowUpAppointment(
                    $pdo,
                    $fuSource,
                    $cleanNextVisit,
                    $cleanFollowUpMode ?: (trim((string)($patient['consultation_mode'] ?? 'Face-to-Face')) ?: 'Face-to-Face'),
                    null,
                    $followUpNote,
                    $actor
                );
            } catch (Throwable $ignoreLinkedFu) {
                error_log('[patients.php completed linked follow-up] ' . $ignoreLinkedFu->getMessage());
            }
        }

        addLog($pdo, 'info', $isInquiry ? 'Inquiry Resolved' : 'Patient Completed', $actor,
               $isInquiry 
                   ? "Inquiry $patientId ($name) was resolved and marked completed."
                   : "Patient $patientId ($name) medical consultation was fully executed, officially signed off, and completed.");
        respondOk([
            'message' => $isInquiry ? "Inquiry for $name has been resolved and marked completed." : "Medical service for $name has been completed and signed off.",
            'data'    => [
                'patient_id'                  => $patientId,
                'medical_history_date'        => $encodedAt,
                'medical_history_recorded_by' => $actor,
                'next_visit_date'             => $cleanNextVisit,
                'follow_up_mode'              => $cleanFollowUpMode,
                'follow_up_notes'             => $followUpNote ?: null,
                'followup_patient_id'         => $linkedFollowUp['followup_patient_id'] ?? null,
                'followup_reference_no'       => $linkedFollowUp['reference_no'] ?? null,
            ],
        ]);
    }

    // ── Reschedule ───────────────────────────────────────────────────────
    if ($action === 'reschedule') {
        $newDate = trim($body['date'] ?? '');
        if ($newDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
            respondErr('A valid appointment date (YYYY-MM-DD) is required.', 422);
        }
        if ($newDate < date('Y-m-d')) {
            respondErr('Cannot reschedule an appointment to a past date.', 422);
        }
        if ((int)date('w', strtotime($newDate)) === 0) {
            respondErr('Hospital clinics are closed on Sundays. Please pick a Monday to Saturday date.', 422);
        }
        $oldDate = trim((string)($patient['appointment_date'] ?? ''));
        $fromDateVal = ($oldDate !== '' && $oldDate !== $newDate) ? $oldDate : ($patient['rescheduled_from_date'] ?? null);
        $upd = $pdo->prepare(
            "UPDATE patients
             SET appointment_date = ?,
                 rescheduled_by_staff = 2,
                 rescheduled_from_date = ?,
                 rescheduled_at = NOW(),
                 updated_at = NOW()
             WHERE patient_id = ?"
        );
        $upd->execute([$newDate, $fromDateVal, $patientId]);
        try {
            $refNo = trim((string)($patient['reference_no'] ?? ''));
            if ($refNo !== '') {
                $pdo->prepare("UPDATE appointments SET appointment_date = ? WHERE reference_no = ? OR patient_id = ?")->execute([$newDate, $refNo, $patientId]);
            } else {
                $pdo->prepare("UPDATE appointments SET appointment_date = ? WHERE patient_id = ?")->execute([$newDate, $patientId]);
            }
        } catch (\Throwable $ignoreApptResched) {}
        addLog($pdo, 'info', 'Patient Rescheduled', $actor,
               "Patient $patientId ($name) rescheduled to $newDate.");
        respondOk(['message' => "$name rescheduled to $newDate."]);
    }

    // ── Referral / Transfer ──────────────────────────────────────────────
    if ($action === 'referral') {
        $newDept = trim($body['department'] ?? '');
        if ($newDept === '') respondErr('department is required.');

        $oldDept = $patient['department'];
        $cleanOld = strtolower(trim(str_replace(['opu ', 'opu'], '', $oldDept)));
        $cleanNew = strtolower(trim(str_replace(['opu ', 'opu'], '', $newDept)));
        if ($cleanOld === $cleanNew || strcasecmp(trim($oldDept), trim($newDept)) === 0) {
            respondErr("Logic Loop Prevented: Cannot transfer patient to their current department ('{$oldDept}'). Please select a different receiving department.", 422);
        }

        $patientName = $patient['full_name'];

        // 1. Mark existing record in origin department as 'transferred' (do NOT hard-delete!)
        $upd = $pdo->prepare(
            "UPDATE patients SET status = 'transferred', updated_at = NOW() WHERE patient_id = ?"
        );
        $upd->execute([$patientId]);

        // 2. Generate new sequential patient ID for target department
        $newPatientId = dbNextPatientId($pdo);

        $ins = $pdo->prepare(
            "INSERT INTO patients (
                patient_id, user_id, department, full_name, first_name, last_name, middle_initial,
                gender, birthdate, age, contact_number, email, address,
                with_companion, relationship_to_patient, appointment_recipient,
                chief_complaints, consultation_nature, illness_description,
                existing_medical_conditions, current_medications,
                patient_type, appointment_type, consultation_mode, appointment_date,
                referral_source, status, assigned_doctor, unscheduled_walkin, hrn, specialty, scheduled_time, preferred_time_slot,
                active_medications, next_visit_date, medical_history_diagnosis, medical_history_treatment, medical_history_prescription
            ) SELECT
                ?, user_id, ?, full_name, first_name, last_name, middle_initial,
                gender, birthdate, age, contact_number, email, address,
                with_companion, relationship_to_patient, appointment_recipient,
                chief_complaints, consultation_nature, illness_description,
                existing_medical_conditions, current_medications,
                patient_type, appointment_type, consultation_mode, COALESCE(appointment_date, CURRENT_DATE),
                ?, 'for_approval', NULL, unscheduled_walkin, hrn, specialty, scheduled_time, preferred_time_slot,
                active_medications, next_visit_date, medical_history_diagnosis, medical_history_treatment, medical_history_prescription
            FROM patients WHERE patient_id = ?"
        );
        $ins->execute([$newPatientId, $newDept, $oldDept, $patientId]);

        addLog($pdo, 'info', 'Patient Transferred', $actor,
               "Patient $patientName ($patientId) transferred from $oldDept to $newDept (New ID: $newPatientId). Origin record marked as Transferred.");

        respondOk(['message' => "$patientName transferred to $newDept successfully.", 'new_patient_id' => $newPatientId]);
    }

    // ── Send Manual SMS Appointment Reminder ─────────────────────────────
    if ($action === 'send_sms' || $action === 'send_reminder') {
        require_once __DIR__ . '/services/SmsService.php';
        $smsService = new SmsService($pdo);
        $result = $smsService->sendAppointmentReminder($patientId, $actor);

        if ($result['success']) {
            $dest = $result['recipient'] ?? '';
            respondOk([
                'message' => "SMS appointment reminder sent successfully to {$name}" . ($dest ? " ($dest)" : "") . "!",
                'reminder_status' => 'Sent',
                'reminder_sent_at' => $result['sent_at'] ?? date('Y-m-d H:i:s'),
                'details' => $result
            ]);
        } else {
            $err = $result['error'] ?? 'Failed to send SMS reminder.';
            respondErr($err, 400);
        }
    }

    // ── Schedule / Reschedule Post-Consultation Follow-Up ───────────────
    if ($action === 'schedule_followup') {
        $nextVisit = trim((string)($body['next_visit_date'] ?? ''));
        $followUpMode = trim((string)($body['follow_up_mode'] ?? 'Face-to-Face'));
        $followUpNote = substr(trim((string)($body['follow_up_notes'] ?? '')), 0, 500);
        $assignedDoc  = trim((string)($body['assigned_doctor'] ?? ''));

        if ($nextVisit === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextVisit)) {
            respondErr('A valid follow-up date (YYYY-MM-DD) is required.', 422);
        }
        if ($nextVisit < date('Y-m-d')) {
            respondErr('Follow-up date cannot be in the past.', 422);
        }
        if ((int)date('w', strtotime($nextVisit)) === 0) {
            respondErr('Hospital clinics are closed on Sundays. Please pick a Monday to Saturday follow-up date.', 422);
        }

        if (strcasecmp($followUpMode, 'Teleconsultation') === 0) {
            $cleanMode = 'Teleconsultation';
        } elseif ($followUpMode === '' || strcasecmp($followUpMode, 'Face-to-Face') === 0 || strcasecmp($followUpMode, 'In-Person') === 0) {
            $cleanMode = 'Face-to-Face';
        } else {
            respondErr('Follow-up mode must be Face-to-Face or Teleconsultation.', 422);
        }

        $canonicalDoc = null;
        if ($assignedDoc !== '' && strcasecmp($assignedDoc, 'None') !== 0) {
            $docRow = findDoctorByName($pdo, $assignedDoc);
            $canonicalDoc = $docRow ? $docRow['name'] : $assignedDoc;
        }

        try {
            $pCols = dbTableColumns($pdo, 'patients');
            if (!in_array('follow_up_mode', $pCols, true)) {
                $sqlAlter = dbIsPgsql()
                    ? "ALTER TABLE patients ADD COLUMN IF NOT EXISTS follow_up_mode VARCHAR(40) NULL"
                    : "ALTER TABLE patients ADD COLUMN follow_up_mode VARCHAR(40) NULL";
                @$pdo->exec($sqlAlter);
            }
            if (!in_array('follow_up_notes', $pCols, true)) {
                $sqlAlterNotes = dbIsPgsql()
                    ? "ALTER TABLE patients ADD COLUMN IF NOT EXISTS follow_up_notes TEXT NULL"
                    : "ALTER TABLE patients ADD COLUMN follow_up_notes TEXT NULL";
                @$pdo->exec($sqlAlterNotes);
            }
        } catch (Throwable $ignoreFuCol) {}

        $upd = $pdo->prepare(
            "UPDATE patients
             SET next_visit_date = ?,
                 follow_up_mode = ?,
                 follow_up_notes = ?,
                 assigned_doctor = COALESCE(?, assigned_doctor),
                 updated_at = CURRENT_TIMESTAMP
             WHERE patient_id = ?"
        );
        $upd->execute([$nextVisit, $cleanMode, $followUpNote !== '' ? $followUpNote : null, $canonicalDoc, $patientId]);

        $linkedFollowUp = null;
        try {
            $linkedFollowUp = $upsertLinkedFollowUpAppointment(
                $pdo,
                $patient,
                $nextVisit,
                $cleanMode,
                $canonicalDoc,
                $followUpNote,
                $actor
            );
        } catch (Throwable $eFu) {
            error_log('[patients.php schedule_followup linked appointment] ' . $eFu->getMessage());
        }

        $linkedIdTxt = !empty($linkedFollowUp['followup_patient_id']) ? " (Appointment {$linkedFollowUp['followup_patient_id']})" : '';
        addLog($pdo, 'info', 'Follow-up Scheduled', $actor,
               "Follow-up for $patientId ($name) set to $nextVisit ($cleanMode){$linkedIdTxt}" . ($canonicalDoc ? " with $canonicalDoc." : "."));

        respondOk([
            'message'               => "Follow-up for $name scheduled for $nextVisit ($cleanMode).",
            'patient_id'            => $patientId,
            'followup_patient_id'   => $linkedFollowUp['followup_patient_id'] ?? null,
            'followup_reference_no' => $linkedFollowUp['reference_no'] ?? null,
            'next_visit_date'       => $nextVisit,
            'follow_up_mode'        => $cleanMode,
            'follow_up_notes'       => $followUpNote !== '' ? $followUpNote : null,
            'assigned_doctor'       => $canonicalDoc ?: ($patient['assigned_doctor'] ?? null),
        ]);
    }

    // ── Check-in / Move Post-Consultation Follow-Up to Active Queue ──────
    if ($action === 'check_in_followup') {
        $targetMode = strtolower(trim((string)($body['mode'] ?? 'checkin')));
        $targetStatus = ($targetMode === 'queue') ? 'approved' : 'ongoing';
        $todayYmd = date('Y-m-d');
        $rawSlot = trim((string)($body['preferred_time_slot'] ?? ''));
        $isPm = $rawSlot !== ''
            ? (stripos($rawSlot, 'afternoon') !== false || stripos($rawSlot, '1:00') !== false || stripos($rawSlot, 'pm') !== false)
            : ((int)date('G') >= 12);
        $slotLabel = $isPm ? 'Afternoon (1:00 PM - 5:00 PM)' : 'Morning (8:00 AM - 12:00 PM)';
        $schedTime = $isPm ? '13:00:00' : '08:00:00';

        $fuMode = trim((string)($patient['follow_up_mode'] ?? ''));
        if ($fuMode === '') {
            $fuMode = trim((string)($patient['consultation_mode'] ?? 'Face-to-Face')) ?: 'Face-to-Face';
        }
        $fuReason = trim((string)($patient['follow_up_notes'] ?? ''))
            ?: trim((string)($patient['medical_history_diagnosis'] ?? ''))
            ?: trim((string)($patient['chief_complaints'] ?? 'Post-consultation follow-up'));
        $complaintText = stripos($fuReason, 'follow-up') === 0 ? $fuReason : ('Follow-up: ' . $fuReason);

        $newPatientId = dbNextPatientId($pdo);
        $pCols = dbTableColumns($pdo, 'patients');
        $hasProfileImg = in_array('profile_image', $pCols, true);
        $imgCol = $hasProfileImg ? ', profile_image' : '';
        $imgSelectExpr = $hasProfileImg
            ? ", CASE WHEN COALESCE(appointment_recipient, 'Patient (Me)') IN ('Other Patient', 'Someone Else / Dependent') OR COALESCE(unscheduled_walkin, 0) = 1 OR LOWER(COALESCE(appointment_type, '')) = 'walk-in' THEN NULL ELSE profile_image END"
            : '';

        $ins = $pdo->prepare(
            "INSERT INTO patients (
                patient_id, user_id, department, full_name, first_name, last_name, middle_initial,
                gender, birthdate, age, contact_number, email, address,
                with_companion, relationship_to_patient, appointment_recipient,
                chief_complaints, consultation_nature, illness_description,
                existing_medical_conditions, current_medications,
                patient_type, appointment_type, consultation_mode, appointment_date,
                referral_source, status, assigned_doctor, assigned_date, receiver, unscheduled_walkin, inquiry_only,
                hrn, specialty, scheduled_time, preferred_time_slot, active_medications{$imgCol}
            ) SELECT
                ?, user_id, department, full_name, first_name, last_name, middle_initial,
                gender, birthdate, age, contact_number, email, address,
                with_companion, relationship_to_patient, appointment_recipient,
                ?, 'Follow-up Consultation', illness_description,
                existing_medical_conditions, current_medications,
                'returning', 'online', ?, ?,
                referral_source, ?, assigned_doctor, CURRENT_DATE, ?, 0, 0,
                hrn, specialty, ?, ?, active_medications{$imgSelectExpr}
            FROM patients WHERE patient_id = ?"
        );
        $ins->execute([
            $newPatientId,
            $complaintText,
            $fuMode,
            $todayYmd,
            $targetStatus,
            $actor,
            $schedTime,
            $slotLabel,
            $patientId,
        ]);

        addLog($pdo, 'info', $targetStatus === 'ongoing' ? 'Follow-up Checked In' : 'Follow-up Queued', $actor,
               "Follow-up visit $newPatientId created from $patientId ($name) with status '$targetStatus' ($fuMode).");

        respondOk([
            'message'        => $targetStatus === 'ongoing'
                ? "$name checked in for follow-up ($newPatientId) and opened in Consultation."
                : "$name moved to Appointment Queue ($newPatientId).",
            'new_patient_id' => $newPatientId,
            'status'         => $targetStatus,
        ]);
    }

    // ── Admin Master Override (Department Transfer, Doctor Reassignment, Status Override) ──
    if ($action === 'admin_override') {
        if (!in_array(strtolower((string)$role), ['admin', 'superadmin'], true)) {
            respondErr('Forbidden. Administrator access required.', 403);
        }

        $recordId = isset($body['record_id']) && is_numeric($body['record_id']) ? (int)$body['record_id'] : 0;
        if ($recordId > 0 && (int)($patient['id'] ?? 0) !== $recordId) {
            $recStmt = $pdo->prepare("SELECT * FROM patients WHERE id = ? LIMIT 1");
            $recStmt->execute([$recordId]);
            $exactRec = $recStmt->fetch();
            if ($exactRec) {
                $patient   = $exactRec;
                $patientId = (string)($exactRec['patient_id'] ?? $patientId);
                $name      = (string)($exactRec['full_name'] ?? $name);
                $dept      = (string)($exactRec['department'] ?? $dept);
            }
        }
        $targetRowId = (int)($patient['id'] ?? 0);

        $newDeptRaw   = trim((string)($body['department'] ?? ''));
        $newDoctorRaw = array_key_exists('assigned_doctor', $body) ? trim((string)$body['assigned_doctor']) : null;
        $newStatusRaw = strtolower(trim((string)($body['status'] ?? '')));

        $setClauses = [];
        $setParams  = [];
        $changes    = [];

        $effectiveDept = (string)($patient['department'] ?? '');
        if ($newDeptRaw !== '') {
            $dl = strtolower($newDeptRaw);
            if (str_contains($dl, 'general') || str_contains($dl, 'medical')) {
                $cleanDept = 'General Medical';
            } elseif (str_contains($dl, 'neuro')) {
                $cleanDept = 'Neurology';
            } elseif (str_contains($dl, 'psych') || str_contains($dl, 'opu')) {
                $cleanDept = 'Psychiatry';
            } else {
                respondErr('Invalid department. Choose General Medical, Neurology, or Psychiatry.', 422);
            }
            if (strcasecmp($cleanDept, $effectiveDept) !== 0) {
                $setClauses[] = 'department = ?';
                $setParams[]  = $cleanDept;
                $setClauses[] = 'specialty = ?';
                $setParams[]  = $cleanDept . ' Consultation';
                $changes[]    = "Department: '" . ($effectiveDept ?: 'Unassigned') . "' -> '{$cleanDept}'";
                $effectiveDept = $cleanDept;
            }
        }

        $effectiveDoctor = trim((string)($patient['assigned_doctor'] ?? ''));
        if ($newDoctorRaw !== null && $newDoctorRaw !== '__keep__') {
            if ($newDoctorRaw === '' || strcasecmp($newDoctorRaw, 'None') === 0) {
                if ($effectiveDoctor !== '' && strcasecmp($effectiveDoctor, 'None') !== 0) {
                    $setClauses[] = 'assigned_doctor = NULL';
                    $changes[]    = "Doctor: '{$effectiveDoctor}' -> Unassigned";
                    $effectiveDoctor = '';
                }
            } else {
                $docRow = findDoctorByName($pdo, $newDoctorRaw);
                if (!$docRow) {
                    respondErr("Doctor '{$newDoctorRaw}' not found.", 422);
                }
                $canonicalDoc = (string)$docRow['name'];
                if (strcasecmp($canonicalDoc, $effectiveDoctor) !== 0) {
                    $setClauses[] = 'assigned_doctor = ?';
                    $setParams[]  = $canonicalDoc;
                    $setClauses[] = 'assigned_date = CURRENT_DATE';
                    $changes[]    = "Doctor: '" . ($effectiveDoctor ?: 'Unassigned') . "' -> '{$canonicalDoc}'";
                    $effectiveDoctor = $canonicalDoc;
                }
            }
        }

        $oldStatus = strtolower(trim((string)($patient['status'] ?? '')));
        $transitionedToApproved = false;
        if ($newStatusRaw !== '' && $newStatusRaw !== '__keep__') {
            $statusMap = [
                'for_approval' => 'for_approval',
                'pending'      => 'for_approval',
                'approved'     => 'approved',
                'confirmed'    => 'approved',
                'ongoing'      => 'ongoing',
                'completed'    => 'completed',
                'cancelled'    => 'cancelled',
                'canceled'     => 'cancelled',
            ];
            if (!isset($statusMap[$newStatusRaw])) {
                respondErr('Invalid override status.', 422);
            }
            $mappedStatus = $statusMap[$newStatusRaw];
            if ($mappedStatus !== $oldStatus) {
                $setClauses[] = 'status = ?';
                $setParams[]  = $mappedStatus;
                $changes[]    = "Status: '{$oldStatus}' -> '{$mappedStatus}'";
                if ($mappedStatus === 'approved' && !in_array($oldStatus, ['approved', 'confirmed'], true)) {
                    $transitionedToApproved = true;
                }
            }
        }

        if (empty($setClauses)) {
            respondOk(['message' => 'No changes were applied.']);
        }

        $setClauses[] = 'updated_at = CURRENT_TIMESTAMP';
        if ($targetRowId > 0) {
            $setParams[] = $targetRowId;
            $pdo->prepare('UPDATE patients SET ' . implode(', ', $setClauses) . ' WHERE id = ?')->execute($setParams);
        } else {
            $setParams[] = $patientId;
            $pdo->prepare('UPDATE patients SET ' . implode(', ', $setClauses) . ' WHERE patient_id = ?')->execute($setParams);
        }

        $refLabel = trim((string)($patient['reference_no'] ?? '')) ?: $patientId;
        addLog(
            $pdo,
            'info',
            'Admin Appointment Override',
            $actor,
            "Admin updated appointment {$refLabel} ({$name}): " . implode('; ', $changes) . '.'
        );

        respondOkAndContinue([
            'message'         => "Appointment {$refLabel} updated successfully.",
            'department'      => $effectiveDept,
            'assigned_doctor' => $effectiveDoctor,
            'changes'         => $changes,
        ]);

        if ($transitionedToApproved && !empty($patient['email'])) {
            try {
                require_once __DIR__ . '/config/settings_helper.php';
                $confirmEnabled = (bool)getSettingValue($pdo, 'email_confirm_enabled', true);
                if ($confirmEnabled) {
                    require_once __DIR__ . '/services/EmailService.php';
                    $dateFormatted = !empty($patient['appointment_date'])
                        ? date('M j, Y', strtotime((string)$patient['appointment_date']))
                        : 'Scheduled Clinic Day';
                    $timeFormatted = !empty($patient['scheduled_time'])
                        ? date('g:i A', strtotime((string)$patient['scheduled_time']))
                        : '8:00 AM';
                    $consultMode = trim((string)($patient['consultation_mode'] ?? 'Face-to-Face')) ?: 'Face-to-Face';
                    EmailService::sendAppointmentEmail(
                        (string)$patient['email'],
                        $name,
                        $dateFormatted,
                        $timeFormatted,
                        $refLabel,
                        'confirmed',
                        $consultMode,
                        $pdo,
                        ['department' => $effectiveDept, 'doctor_name' => $effectiveDoctor ?: 'Attending Physician']
                    );
                }
            } catch (\Throwable $e) {
                error_log('[patients.php admin_override] Email error: ' . $e->getMessage());
            }
        }

        exit;
    }

    // ── Hard deletion disabled per clinical data retention & audit trail policy ──
    if ($action === 'delete_cancelled_walkin') {
        respondErr('Hard deletion of walk-in patient records is disabled to preserve medical audit trails. Use the Cancel Visit workflow instead.', 400);
    }

    // ── Hard deletion disabled per clinical data retention requirement ──
    if ($action === 'delete') {
        respondErr("Hard deletion of patient records is disabled to preserve patient clinical history.", 400);
    }

    respondErr("Unknown action '$action'.");
}

respondErr('Method not allowed.', 405);

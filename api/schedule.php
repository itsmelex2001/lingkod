<?php
declare(strict_types=1);

/**
 * api/schedule.php
 *
 * GET                                -> Fetch master doctors + upcoming scheduled dates
 * GET  ?action=list_dates&doctor_id= -> List active upcoming schedule dates with remaining slots
 * POST {action:'batch_create', ...}  -> Expand Date Range + Days-of-Week (or Single Date) into individual schedule rows
 * POST {action:'delete_date', ...}   -> Remove a single scheduled date row
 * POST {action:'clear_range', ...}   -> Clear upcoming scheduled dates for a doctor (optional date_from/date_to)
 * POST {action:'set_status', ...}    -> Update doctor duty status (existing)
 * POST {action:'create'|'edit'|'override'|'restore', ...} -> Existing admin schedule actions
 */

date_default_timezone_set('Asia/Manila');

// ── Pure helpers (also usable directly by regression tests) ──────────────────

function scheduleResolveShiftWindow(string $shift, ?string $customStart = null, ?string $customEnd = null): array
{
    $s = strtolower(trim($shift));
    $presets = [
        'morning'   => ['shift' => 'morning',   'label' => 'Morning (8:00 AM - 12:00 PM)',   'start' => '08:00:00', 'end' => '12:00:00'],
        'afternoon' => ['shift' => 'afternoon', 'label' => 'Afternoon (1:00 PM - 5:00 PM)',  'start' => '13:00:00', 'end' => '17:00:00'],
        'whole_day' => ['shift' => 'whole_day', 'label' => 'Whole Day (8:00 AM - 5:00 PM)',  'start' => '08:00:00', 'end' => '17:00:00'],
    ];
    $base = $presets[$s] ?? $presets['whole_day'];

    $normTime = static function (?string $raw): ?string {
        $t = trim((string)($raw ?? ''));
        if ($t === '') return null;
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $t, $m)) {
            $h = (int)$m[1];
            $min = (int)$m[2];
            $sec = isset($m[3]) ? (int)$m[3] : 0;
            if ($h >= 0 && $h <= 23 && $min >= 0 && $min <= 59 && $sec >= 0 && $sec <= 59) {
                return sprintf('%02d:%02d:%02d', $h, $min, $sec);
            }
        }
        return null;
    };

    $st = $normTime($customStart) ?? $base['start'];
    $en = $normTime($customEnd) ?? $base['end'];
    return [
        'shift' => $base['shift'],
        'label' => $base['label'],
        'start' => $st,
        'end'   => $en,
    ];
}

/**
 * Expand a Date Range + Days-of-Week selection into individual YYYY-MM-DD dates,
 * capping at 90 days max and skipping hospital holidays and closed clinic days.
 *
 * @return array{dates: string[], skipped_holidays: int, skipped_closed: int, error: ?string}
 */
function scheduleExpandDateRange(
    string $dateFrom,
    string $dateTo,
    array $activeDays,
    array $holidays = [],
    array $clinicHours = [],
    int $maxSpanDays = 90
): array {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        return ['dates' => [], 'skipped_holidays' => 0, 'skipped_closed' => 0, 'error' => 'Use valid YYYY-MM-DD dates.'];
    }
    if ($dateTo < $dateFrom) {
        return ['dates' => [], 'skipped_holidays' => 0, 'skipped_closed' => 0, 'error' => 'End date must be on or after start date.'];
    }

    $startDt = new DateTimeImmutable($dateFrom . ' 00:00:00');
    $endDt   = new DateTimeImmutable($dateTo . ' 00:00:00');
    $spanDays = (int)$startDt->diff($endDt)->days + 1;
    if ($spanDays > $maxSpanDays) {
        return ['dates' => [], 'skipped_holidays' => 0, 'skipped_closed' => 0, 'error' => "Date range cannot exceed {$maxSpanDays} days per batch."];
    }

    $dayKeyMap = [
        'mon' => 'monday', 'monday' => 'monday', '1' => 'monday',
        'tue' => 'tuesday', 'tuesday' => 'tuesday', '2' => 'tuesday',
        'wed' => 'wednesday', 'wednesday' => 'wednesday', '3' => 'wednesday',
        'thu' => 'thursday', 'thursday' => 'thursday', '4' => 'thursday',
        'fri' => 'friday', 'friday' => 'friday', '5' => 'friday',
        'sat' => 'saturday', 'saturday' => 'saturday', '6' => 'saturday',
        'sun' => 'sunday', 'sunday' => 'sunday', '0' => 'sunday', '7' => 'sunday',
    ];
    $allowedDays = [];
    foreach ($activeDays as $d) {
        $k = strtolower(trim((string)$d));
        if (isset($dayKeyMap[$k])) {
            $allowedDays[$dayKeyMap[$k]] = true;
        }
    }
    if (empty($allowedDays)) {
        return ['dates' => [], 'skipped_holidays' => 0, 'skipped_closed' => 0, 'error' => 'Select at least one active day of the week.'];
    }

    $holidaySet = [];
    foreach ($holidays as $h) {
        if (is_array($h) && !empty($h['date'])) {
            $holidaySet[substr(trim((string)$h['date']), 0, 10)] = true;
        } elseif (is_string($h) && $h !== '') {
            $holidaySet[substr(trim($h), 0, 10)] = true;
        }
    }

    $dates = [];
    $skippedHolidays = 0;
    $skippedClosed = 0;

    for ($cur = $startDt; $cur <= $endDt; $cur = $cur->modify('+1 day')) {
        $ymd = $cur->format('Y-m-d');
        $dayName = strtolower($cur->format('l'));
        if (!isset($allowedDays[$dayName])) {
            continue;
        }
        if (isset($holidaySet[$ymd])) {
            $skippedHolidays++;
            continue;
        }
        if (isset($clinicHours[$dayName]) && is_array($clinicHours[$dayName]) && empty($clinicHours[$dayName]['is_open'])) {
            $skippedClosed++;
            continue;
        }
        $dates[] = $ymd;
    }

    return [
        'dates'            => $dates,
        'skipped_holidays' => $skippedHolidays,
        'skipped_closed'   => $skippedClosed,
        'error'            => null,
    ];
}

// Guard HTTP execution when included by unit test scripts
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__ && php_sapi_name() === 'cli') {
    return;
}

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/settings_helper.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

ensureDoctorScheduleDatesSchema($pdo);

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$actor  = $_SESSION['user'] ?? null;
$role   = strtolower(trim((string)($_SESSION['role'] ?? 'public')));

// ── GET ──────────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    session_write_close();
    $action = strtolower(trim((string)($_GET['action'] ?? '')));

    // Detailed upcoming date rows for a specific doctor or all doctors
    if ($action === 'list_dates') {
        $doctorId = isset($_GET['doctor_id']) && is_numeric($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;
        $todayYmd = date('Y-m-d');
        $staffDept = ($role === 'staff' && !empty($actor)) ? scheduleFetchStaffDept($pdo, (string)$actor) : '';

        $where  = ['s.schedule_date >= ?'];
        $params = [$todayYmd];
        if ($doctorId > 0) {
            $where[]  = 's.doctor_id = ?';
            $params[] = $doctorId;
        }
        if ($role === 'staff' && $staffDept !== '') {
            [$dCond, $dParams] = scheduleDeptWhereSql('d.department', $staffDept);
            $where[] = $dCond;
            $params  = array_merge($params, $dParams);
        }

        $sql = "SELECT s.id, s.doctor_id, s.schedule_date, s.shift, s.start_time, s.end_time, s.total_slots,
                       d.name AS doctor_name, d.department AS doctor_department, d.specialization
                FROM doctor_schedule_dates s
                INNER JOIN doctors d ON d.id = s.doctor_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY s.schedule_date ASC, s.start_time ASC, d.name ASC
                LIMIT 300";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $bookedMap = scheduleFetchBookedCountsByDocDate($pdo, $todayYmd);
        $formatted = array_map(static function (array $r) use ($bookedMap): array {
            $docKey = scheduleNormalizeDocName((string)$r['doctor_name']);
            $ymd    = substr((string)$r['schedule_date'], 0, 10);
            $booked = $bookedMap[$docKey . '|' . $ymd] ?? 0;
            $cap    = max(1, (int)$r['total_slots']);
            $ts     = strtotime($ymd);
            $shiftInfo = scheduleResolveShiftWindow((string)$r['shift'], (string)$r['start_time'], (string)$r['end_time']);
            return [
                'id'                => (int)$r['id'],
                'doctor_id'         => (int)$r['doctor_id'],
                'doctor_name'       => (string)$r['doctor_name'],
                'department'        => (string)$r['doctor_department'],
                'specialization'    => (string)($r['specialization'] ?? ''),
                'schedule_date'     => $ymd,
                'date_label'        => $ts ? date('M j, Y', $ts) : $ymd,
                'day_short'         => $ts ? date('D', $ts) : '',
                'shift'             => $shiftInfo['shift'],
                'shift_label'       => match ($shiftInfo['shift']) {
                    'morning'   => 'Morning',
                    'afternoon' => 'Afternoon',
                    default     => 'Whole Day',
                },
                'start_time'        => substr((string)$r['start_time'], 0, 5),
                'end_time'          => substr((string)$r['end_time'], 0, 5),
                'time_label'        => date('g:i A', strtotime((string)$r['start_time'])) . ' – ' . date('g:i A', strtotime((string)$r['end_time'])),
                'total_slots'       => $cap,
                'booked_slots'      => $booked,
                'remaining_slots'   => max(0, $cap - $booked),
            ];
        }, $rows);

        respondOk(['data' => $formatted]);
    }

    $fetchAll  = isset($_GET['all']) && $_GET['all'] == '1';
    $staffDept = ($role === 'staff' && !empty($actor)) ? scheduleFetchStaffDept($pdo, (string)$actor) : '';

    $startFmt = dbIsPgsql() ? "TO_CHAR(schedule_start, 'HH12:MI AM')" : "TIME_FORMAT(schedule_start, '%h:%i %p')";
    $endFmt   = dbIsPgsql() ? "TO_CHAR(schedule_end, 'HH12:MI AM')"   : "TIME_FORMAT(schedule_end, '%h:%i %p')";
    $cols = "id, name, department, specialization, status, total_slots, profile_image, schedule_date, schedule_start, schedule_end,
             {$startFmt} AS schedule_start_fmt,
             {$endFmt} AS schedule_end_fmt";

    if ($fetchAll || in_array($role, ['admin', 'superadmin', 'public'], true) || $staffDept === '') {
        $doctors = $pdo->query("SELECT $cols FROM doctors ORDER BY department, name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        [$whereDept, $params] = scheduleDeptWhereSql('department', $staffDept);
        $stmt = $pdo->prepare("SELECT $cols FROM doctors WHERE $whereDept ORDER BY department, name");
        $stmt->execute($params);
        $doctors = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    // Attach upcoming batch schedule dates in a single query (zero N+1)
    $todayYmd = date('Y-m-d');
    $schedByDoc = [];
    try {
        $sStmt = $pdo->prepare(
            "SELECT id, doctor_id, schedule_date, shift, start_time, end_time, total_slots
             FROM doctor_schedule_dates
             WHERE schedule_date >= ?
             ORDER BY schedule_date ASC, start_time ASC"
        );
        $sStmt->execute([$todayYmd]);
        foreach ($sStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $sr) {
            $did = (int)$sr['doctor_id'];
            $schedByDoc[$did][] = [
                'id'            => (int)$sr['id'],
                'schedule_date' => substr((string)$sr['schedule_date'], 0, 10),
                'shift'         => (string)$sr['shift'],
                'start_time'    => substr((string)$sr['start_time'], 0, 5),
                'end_time'      => substr((string)$sr['end_time'], 0, 5),
                'total_slots'   => (int)$sr['total_slots'],
            ];
        }
    } catch (Throwable $ignoreSchedJoin) {}

    foreach ($doctors as &$doc) {
        $did = (int)$doc['id'];
        $doc['schedule_dates'] = $schedByDoc[$did] ?? [];
    }
    unset($doc);

    respondOk(['data' => $doctors]);
}

// ── POST ─────────────────────────────────────────────────────────────────────
if ($method === 'POST') {
    requireAuth();
    $b = getBody();
    requireCsrfToken($b);
    $action = strtolower(trim((string)($b['action'] ?? '')));
    $actor  = sessionUser();
    $role   = strtolower(trim((string)($_SESSION['role'] ?? 'staff')));
    $isAdmin = in_array($role, ['admin', 'superadmin'], true);

    // ── Batch Date Range + Days-of-Week Schedule Creation (Admin or same-dept Staff) ──
    if ($action === 'batch_create') {
        if (!$isAdmin && $role !== 'staff') {
            respondErr('Unauthorized.', 403);
        }

        $doctorId = isset($b['doctor_id']) && is_numeric($b['doctor_id']) ? (int)$b['doctor_id'] : 0;
        if ($doctorId <= 0) {
            respondErr('Please select a physician.', 422);
        }

        $docStmt = $pdo->prepare('SELECT id, name, department, total_slots, schedule_start, schedule_end FROM doctors WHERE id = ? LIMIT 1');
        $docStmt->execute([$doctorId]);
        $docRow = $docStmt->fetch(PDO::FETCH_ASSOC);
        if (!$docRow) {
            respondErr('Physician not found.', 404);
        }

        if (!$isAdmin) {
            $staffDept = scheduleFetchStaffDept($pdo, $actor);
            if ($staffDept !== '' && !scheduleDeptMatches((string)$docRow['department'], $staffDept)) {
                respondErr('You can only schedule physicians in your assigned department.', 403);
            }
        }

        $mode = strtolower(trim((string)($b['mode'] ?? 'range')));
        $dateFrom = trim((string)($b['date_from'] ?? ($b['schedule_date'] ?? '')));
        $dateTo   = ($mode === 'single') ? $dateFrom : trim((string)($b['date_to'] ?? $dateFrom));
        $shiftRaw = strtolower(trim((string)($b['shift'] ?? 'whole_day')));
        $customStart = isset($b['schedule_start']) && trim((string)$b['schedule_start']) !== '' ? (string)$b['schedule_start'] : null;
        $customEnd   = isset($b['schedule_end']) && trim((string)$b['schedule_end']) !== '' ? (string)$b['schedule_end'] : null;
        $win = scheduleResolveShiftWindow($shiftRaw, $customStart, $customEnd);
        if ($win['end'] <= $win['start']) {
            respondErr('Clinic end time must be later than start time.', 422);
        }

        $slots = isset($b['total_slots']) && is_numeric($b['total_slots'])
            ? (int)$b['total_slots']
            : max(1, (int)($docRow['total_slots'] ?? 20));
        if ($slots < 1 || $slots > 100) {
            respondErr('Daily slot limit must be between 1 and 100.', 422);
        }

        $days = ($mode === 'single')
            ? ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun']
            : (is_array($b['days'] ?? null) ? $b['days'] : ['mon', 'tue', 'wed', 'thu', 'fri']);

        $runtime = getRuntimeSettings($pdo);
        $holidays = is_array($runtime['hospital_holidays'] ?? null) ? $runtime['hospital_holidays'] : [];
        $clinicHours = ($mode === 'single') ? [] : (is_array($runtime['clinic_hours'] ?? null) ? $runtime['clinic_hours'] : []);

        $expanded = scheduleExpandDateRange($dateFrom, $dateTo, $days, $holidays, $clinicHours, 90);
        if ($expanded['error'] !== null) {
            respondErr($expanded['error'], 422);
        }
        if (empty($expanded['dates'])) {
            respondErr('No valid clinic dates matched your selected date range and active days (holidays/closed days were skipped).', 422);
        }

        $upsertSql = dbIsPgsql()
            ? "INSERT INTO doctor_schedule_dates (doctor_id, schedule_date, shift, start_time, end_time, total_slots, created_by)
               VALUES (?, ?, ?, ?, ?, ?, ?)
               ON CONFLICT (doctor_id, schedule_date, shift) DO UPDATE SET
                   start_time = EXCLUDED.start_time,
                   end_time = EXCLUDED.end_time,
                   total_slots = EXCLUDED.total_slots,
                   created_by = EXCLUDED.created_by,
                   updated_at = CURRENT_TIMESTAMP"
            : "INSERT INTO doctor_schedule_dates (doctor_id, schedule_date, shift, start_time, end_time, total_slots, created_by)
               VALUES (?, ?, ?, ?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE
                   start_time = VALUES(start_time),
                   end_time = VALUES(end_time),
                   total_slots = VALUES(total_slots),
                   created_by = VALUES(created_by),
                   updated_at = CURRENT_TIMESTAMP";

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare($upsertSql);
            foreach ($expanded['dates'] as $ymd) {
                $stmt->execute([$doctorId, $ymd, $win['shift'], $win['start'], $win['end'], $slots, $actor]);
            }

            // Keep doctors baseline times/slots synced; clear single-date lock when multi-date range is saved
            $legacyDateVal = ($mode === 'single' && count($expanded['dates']) === 1) ? $expanded['dates'][0] : null;
            $pdo->prepare(
                "UPDATE doctors
                 SET schedule_start = ?, schedule_end = ?, total_slots = ?,
                     schedule_date = CASE WHEN ? IS NOT NULL THEN ? ELSE NULL END
                 WHERE id = ?"
            )->execute([$win['start'], $win['end'], $slots, $legacyDateVal, $legacyDateVal, $doctorId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[schedule.php batch_create] ' . $e->getMessage());
            respondErr('Could not save batch schedule.', 500);
        }

        $cnt = count($expanded['dates']);
        $docName = (string)$docRow['name'];
        $skipNote = '';
        if ($expanded['skipped_holidays'] > 0) {
            $skipNote = " ({$expanded['skipped_holidays']} holiday" . ($expanded['skipped_holidays'] === 1 ? '' : 's') . " skipped)";
        }
        $msg = "Scheduled {$cnt} clinic date" . ($cnt === 1 ? '' : 's') . " for {$docName}{$skipNote}.";
        try {
            addLog($pdo, 'info', 'Doctor Schedule Updated', $actor, "{$msg} [{$dateFrom} to {$dateTo}, {$win['shift']}].");
        } catch (Throwable $ignoreLog) {}

        respondOk([
            'message'          => $msg,
            'scheduled_count'  => $cnt,
            'dates'            => $expanded['dates'],
            'skipped_holidays' => $expanded['skipped_holidays'],
            'skipped_closed'   => $expanded['skipped_closed'],
        ]);
    }

    // ── Delete a single scheduled date ───────────────────────────────────────
    if ($action === 'delete_date') {
        if (!$isAdmin && $role !== 'staff') respondErr('Unauthorized.', 403);
        $scheduleId = isset($b['schedule_id']) && is_numeric($b['schedule_id']) ? (int)$b['schedule_id'] : 0;
        if ($scheduleId <= 0) respondErr('Valid schedule_id is required.', 422);

        $rowStmt = $pdo->prepare(
            "SELECT s.id, s.doctor_id, s.schedule_date, d.name AS doctor_name, d.department
             FROM doctor_schedule_dates s
             INNER JOIN doctors d ON d.id = s.doctor_id
             WHERE s.id = ? LIMIT 1"
        );
        $rowStmt->execute([$scheduleId]);
        $row = $rowStmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) respondErr('Scheduled date not found.', 404);

        if (!$isAdmin) {
            $staffDept = scheduleFetchStaffDept($pdo, $actor);
            if ($staffDept !== '' && !scheduleDeptMatches((string)$row['department'], $staffDept)) {
                respondErr('Unauthorized for another department.', 403);
            }
        }

        $pdo->prepare('DELETE FROM doctor_schedule_dates WHERE id = ?')->execute([$scheduleId]);
        try {
            addLog($pdo, 'info', 'Doctor Schedule Removed', $actor, "Removed {$row['schedule_date']} schedule for {$row['doctor_name']}.");
        } catch (Throwable $ignoreLog) {}

        respondOk(['message' => "Removed {$row['schedule_date']} from {$row['doctor_name']}'s schedule."]);
    }

    // ── Clear upcoming schedule range for a doctor ───────────────────────────
    if ($action === 'clear_range') {
        if (!$isAdmin && $role !== 'staff') respondErr('Unauthorized.', 403);
        $doctorId = isset($b['doctor_id']) && is_numeric($b['doctor_id']) ? (int)$b['doctor_id'] : 0;
        if ($doctorId <= 0) respondErr('doctor_id is required.', 422);

        $docStmt = $pdo->prepare('SELECT id, name, department FROM doctors WHERE id = ? LIMIT 1');
        $docStmt->execute([$doctorId]);
        $docRow = $docStmt->fetch(PDO::FETCH_ASSOC);
        if (!$docRow) respondErr('Physician not found.', 404);

        if (!$isAdmin) {
            $staffDept = scheduleFetchStaffDept($pdo, $actor);
            if ($staffDept !== '' && !scheduleDeptMatches((string)$docRow['department'], $staffDept)) {
                respondErr('Unauthorized for another department.', 403);
            }
        }

        $dateFrom = trim((string)($b['date_from'] ?? date('Y-m-d')));
        $dateTo   = trim((string)($b['date_to'] ?? ''));

        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $del = $pdo->prepare('DELETE FROM doctor_schedule_dates WHERE doctor_id = ? AND schedule_date >= ? AND schedule_date <= ?');
            $del->execute([$doctorId, $dateFrom, $dateTo]);
        } else {
            $del = $pdo->prepare('DELETE FROM doctor_schedule_dates WHERE doctor_id = ? AND schedule_date >= ?');
            $del->execute([$doctorId, $dateFrom]);
        }
        $removed = $del->rowCount();

        try {
            addLog($pdo, 'info', 'Doctor Schedule Cleared', $actor, "Cleared {$removed} upcoming schedule date(s) for {$docRow['name']}.");
        } catch (Throwable $ignoreLog) {}

        respondOk([
            'message' => "Cleared {$removed} upcoming schedule date" . ($removed === 1 ? '' : 's') . " for {$docRow['name']}.",
            'removed' => $removed,
        ]);
    }

    // ── Existing: Staff or admin can update doctor status ────────────────────
    if ($action === 'set_status') {
        if (!$isAdmin && $role !== 'staff') respondErr('Unauthorized', 403);
        $status = $b['status'] ?? 'leave';
        $doctorId = $b['doctor_id'] ?? null;
        $doctorName = trim((string)($b['doctor_name'] ?? ''));

        $validStatuses = ['in', 'out', 'in_clinic', 'on_break', 'emergency', 'leave', 'available', 'booked'];
        if (!in_array($status, $validStatuses, true)) {
            respondErr('Invalid doctor status.');
        }

        if (!empty($doctorId)) {
            $stmt = $pdo->prepare("UPDATE doctors SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt->execute([$status, $doctorId]);
            respondOk(['message' => "Doctor status updated to $status"]);
        } elseif ($doctorName !== '') {
            $cleanDoc = trim(str_replace('Dr. ', '', $doctorName));
            $stmt = $pdo->prepare("UPDATE doctors SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE name = ? OR name = ? OR REPLACE(name, 'Dr. ', '') = ?");
            $stmt->execute([$status, $doctorName, "Dr. $cleanDoc", $cleanDoc]);
            respondOk(['message' => "Doctor status updated to $status"]);
        } else {
            $staffDept = ($role === 'staff') ? scheduleFetchStaffDept($pdo, $actor) : '';
            if ($staffDept !== '') {
                [$whereDept, $dParams] = scheduleDeptWhereSql('department', $staffDept);
                $stmt = $pdo->prepare("UPDATE doctors SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE $whereDept");
                $stmt->execute(array_merge([$status], $dParams));
            }
            respondOk(['message' => "Doctor status set to $status"]);
        }
    }

    if (!$isAdmin) respondErr('Unauthorized', 403);

    if ($action === 'create' || $action === 'edit') {
        $doctorId = $b['doctor_id'] ?? '';
        $sDate = $b['schedule_date'] ?? null;
        $sStart = $b['schedule_start'] ?? null;
        $sEnd = $b['schedule_end'] ?? null;

        if (!$doctorId) respondErr('Doctor ID is required.');
        if (!$sDate || !$sStart || !$sEnd) respondErr('Date and Time fields are required.');

        $stmt = $pdo->prepare("UPDATE doctors SET schedule_date = ?, schedule_start = ?, schedule_end = ?, status = 'available' WHERE id = ?");
        $stmt->execute([$sDate, $sStart, $sEnd, $doctorId]);

        addLog($pdo, 'info', 'Schedule Updated', $actor, "Admin updated schedule dates/times for doctor ID $doctorId.");
        respondOk(['message' => 'Schedule saved successfully.']);
    }

    if ($action === 'override') {
        $doctorId = $b['doctor_id'] ?? '';
        if (!$doctorId) respondErr('Doctor ID is required.');
        $stmt = $pdo->prepare("UPDATE doctors SET status = 'leave' WHERE id = ?");
        $stmt->execute([$doctorId]);

        addLog($pdo, 'warning', 'Absence Override', $actor, "Admin forced leave status for doctor ID $doctorId.");
        respondOk(['message' => 'Doctor marked as absent.']);
    }

    if ($action === 'restore') {
        $doctorId = $b['doctor_id'] ?? '';
        if (!$doctorId) respondErr('Doctor ID is required.');
        $stmt = $pdo->prepare("UPDATE doctors SET status = 'available' WHERE id = ?");
        $stmt->execute([$doctorId]);

        addLog($pdo, 'info', 'Absence Override Removed', $actor, "Admin restored availability for doctor ID $doctorId.");
        respondOk(['message' => 'Doctor marked as available.']);
    }

    respondErr('Invalid action.');
}

respondErr('Method not allowed.', 405);

// ── Internal DB Helpers ──────────────────────────────────────────────────────

function scheduleFetchStaffDept(PDO $pdo, string $username): string
{
    if ($username === '') return '';
    try {
        $stmt = $pdo->prepare('SELECT department FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        return trim((string)($stmt->fetchColumn() ?: ''));
    } catch (Throwable $ignore) {
        return '';
    }
}

function scheduleDeptWhereSql(string $col, string $dept): array
{
    if (stripos($dept, 'general') !== false) return ["LOWER($col) LIKE '%general%'", []];
    if (stripos($dept, 'psych') !== false || stripos($dept, 'opu') !== false) return ["(LOWER($col) LIKE '%psych%' OR LOWER($col) LIKE '%opu%')", []];
    if (stripos($dept, 'neuro') !== false) return ["LOWER($col) LIKE '%neuro%'", []];
    return ["LOWER($col) = LOWER(?)", [$dept]];
}

function scheduleDeptMatches(string $a, string $b): bool
{
    $norm = static function (string $v): string {
        $l = strtolower(trim($v));
        if (str_contains($l, 'neuro')) return 'neurology';
        if (str_contains($l, 'psych') || str_contains($l, 'opu')) return 'psychiatry';
        if (str_contains($l, 'general') || str_contains($l, 'medical')) return 'general';
        return $l;
    };
    return $norm($a) === $norm($b);
}

function scheduleNormalizeDocName(string $raw): string
{
    $clean = strtolower(trim($raw));
    $clean = preg_replace('/^dr\.?\s+/i', '', $clean) ?? $clean;
    $clean = preg_replace('/,\s*(md|fppa|fpna|dpbp|m\.d\.).*$/i', '', $clean) ?? $clean;
    return trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
}

function scheduleFetchBookedCountsByDocDate(PDO $pdo, string $fromDate): array
{
    $map = [];
    try {
        $stmt = $pdo->prepare(
            "SELECT assigned_doctor, CAST(appointment_date AS DATE) AS ymd, COUNT(*) AS cnt
             FROM patients
             WHERE CAST(appointment_date AS DATE) >= ?
               AND COALESCE(inquiry_only, 0) = 0
               AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'rejected', 'cancelled_by_patient', 'no-show', 'registered')
               AND TRIM(COALESCE(assigned_doctor, '')) <> ''
               AND LOWER(TRIM(assigned_doctor)) <> 'none'
             GROUP BY assigned_doctor, CAST(appointment_date AS DATE)"
        );
        $stmt->execute([$fromDate]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $k = scheduleNormalizeDocName((string)$row['assigned_doctor']) . '|' . substr((string)$row['ymd'], 0, 10);
            $map[$k] = ($map[$k] ?? 0) + (int)$row['cnt'];
        }
    } catch (Throwable $ignore) {}
    return $map;
}

function ensureDoctorScheduleDatesSchema(PDO $pdo): void
{
    if (dbIsPgsql()) {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS doctor_schedule_dates (
                id BIGSERIAL PRIMARY KEY,
                doctor_id INT NOT NULL,
                schedule_date DATE NOT NULL,
                shift VARCHAR(24) NOT NULL DEFAULT 'whole_day',
                start_time TIME NOT NULL DEFAULT '08:00:00',
                end_time TIME NOT NULL DEFAULT '17:00:00',
                total_slots INT NOT NULL DEFAULT 20,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_doc_sched_date_shift UNIQUE (doctor_id, schedule_date, shift)
            )
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `doctor_schedule_dates` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `doctor_id` INT NOT NULL,
                `schedule_date` DATE NOT NULL,
                `shift` VARCHAR(24) NOT NULL DEFAULT 'whole_day',
                `start_time` TIME NOT NULL DEFAULT '08:00:00',
                `end_time` TIME NOT NULL DEFAULT '17:00:00',
                `total_slots` INT NOT NULL DEFAULT 20,
                `created_by` VARCHAR(100) NULL,
                `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_doc_sched_date_shift` (`doctor_id`, `schedule_date`, `shift`),
                KEY `idx_doc_sched_date` (`schedule_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

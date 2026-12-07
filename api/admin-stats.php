<?php
/**
 * api/admin-stats.php
 *
 * GET - returns all admin dashboard stats
 */
require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/admin-helpers.php';

if (empty($_SESSION['user'])) {
    respondErr('Unauthorized', 401);
}
if (strtolower((string)($_SESSION['role'] ?? '')) !== 'admin') {
    respondErr('Forbidden', 403);
}
session_write_close();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $staffStats = getStaffStats($pdo);
    $doctorStats = getDoctorStats($pdo);
    
    // Cross-dialect date filters (Asia/Manila)
    date_default_timezone_set('Asia/Manila');
    $todayDate = date('Y-m-d');
    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $weekEnd   = date('Y-m-d', strtotime($weekStart . ' +6 days'));
    $monthStart = date('Y-m-01');
    $monthEnd   = date('Y-m-t');
    $yearStart  = date('Y-01-01');
    $yearEnd    = date('Y-12-31');
    $dateColExpr = dbIsPgsql() ? 'CAST(created_at AS DATE)' : 'DATE(created_at)';
    $monthExpr   = dbIsPgsql() ? 'EXTRACT(MONTH FROM created_at)::int' : 'MONTH(created_at)';
    $dayExpr     = dbIsPgsql() ? 'EXTRACT(DAY FROM created_at)::int' : 'DAY(created_at)';

    // For "Today's Patients"
    $todayStmt = $pdo->prepare("SELECT COUNT(*) FROM patients WHERE {$dateColExpr} = ?");
    $todayStmt->execute([$todayDate]);
    $todaysPatients = $todayStmt->fetchColumn() ?? 0;

    // Pending approvals are real bookings or inquiries. Account profiles
    // (status leftover as pending, with no visit details) are not appointments.
    $pendingStatusSql = "LOWER(TRIM(COALESCE(status, ''))) IN ('pending', 'for_approval', 'for_processing', 'for approval')";
    $validApptDateSql = dbIsPgsql() ? "appointment_date IS NOT NULL" : "(appointment_date IS NOT NULL AND appointment_date <> '0000-00-00')";
    $realBookingSql = "(
        {$validApptDateSql}
        OR (department IS NOT NULL AND TRIM(department) <> '')
        OR (chief_complaints IS NOT NULL AND TRIM(chief_complaints) <> '')
        OR (consultation_nature IS NOT NULL AND TRIM(consultation_nature) <> '')
        OR COALESCE(unscheduled_walkin, 0) = 1
        OR COALESCE(inquiry_only, 0) = 1
    )";

    $pendingStmt = $pdo->query("SELECT COUNT(*) FROM patients WHERE $pendingStatusSql AND $realBookingSql");
    $pendingActions = (int)($pendingStmt->fetchColumn() ?? 0);

    $pendingApptStmt = $pdo->query("SELECT COUNT(*) FROM patients WHERE $pendingStatusSql AND $realBookingSql AND COALESCE(inquiry_only, 0) = 0");
    $pendingAppointments = (int)($pendingApptStmt->fetchColumn() ?? 0);

    $pendingInqStmt = $pdo->query("SELECT COUNT(*) FROM patients WHERE $pendingStatusSql AND COALESCE(inquiry_only, 0) = 1");
    $pendingInquiries = (int)($pendingInqStmt->fetchColumn() ?? 0);

    $overdueInquiries = 0;
    try {
        require_once __DIR__ . '/config/inquiry_helper.php';
        ensureOnlineInquiryTables($pdo);
        inqAutoResolveInactiveAnswered($pdo);

        $cutoff24h = date('Y-m-d H:i:s', time() - (INQ_SLA_OPEN_HOURS * 3600));
        $openOnlineStmt = $pdo->query("SELECT id, created_at, last_message_at FROM online_inquiries WHERE LOWER(TRIM(status)) = 'open'");
        $openOnlineRows = $openOnlineStmt ? ($openOnlineStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        if (!empty($openOnlineRows)) {
            $pendingInquiries += count($openOnlineRows);
            $pendingActions += count($openOnlineRows);
            $pMsgMap = inqLatestPatientMessageMap($pdo, array_column($openOnlineRows, 'id'));
            $cutoff24Ts = strtotime($cutoff24h) ?: (time() - 86400);
            foreach ($openOnlineRows as $orow) {
                $waitRaw = $pMsgMap[(int)$orow['id']] ?? (string)($orow['last_message_at'] ?? $orow['created_at'] ?? '');
                $waitTs = strtotime($waitRaw) ?: time();
                if ($waitTs <= $cutoff24Ts) {
                    $overdueInquiries++;
                }
            }
        }

        $legacyOverdueStmt = $pdo->prepare("SELECT COUNT(*) FROM patients WHERE $pendingStatusSql AND COALESCE(inquiry_only, 0) = 1 AND created_at <= ?");
        $legacyOverdueStmt->execute([$cutoff24h]);
        $overdueInquiries += (int)($legacyOverdueStmt->fetchColumn() ?? 0);
    } catch (Throwable $ignore) {}

    $unassignedStmt = $pdo->query("SELECT COUNT(*) FROM patients WHERE COALESCE(inquiry_only, 0) = 0 AND $realBookingSql AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('completed', 'cancelled', 'rejected', 'no-show', 'transferred', 'registered') AND (assigned_doctor IS NULL OR TRIM(assigned_doctor) = '' OR LOWER(TRIM(assigned_doctor)) = 'none')");
    $unassignedUpcoming = (int)($unassignedStmt->fetchColumn() ?? 0);

    // Accurate booking date expression (prefer appointment_date, fallback to created_at)
    $bookingDateExpr = dbIsPgsql()
        ? 'COALESCE(appointment_date, CAST(created_at AS DATE))'
        : "COALESCE(NULLIF(appointment_date, '0000-00-00'), DATE(created_at))";
    $validBookingWhere = "COALESCE(inquiry_only, 0) = 0
        AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('registered', 'transferred')
        AND {$realBookingSql}";

    // Single query covering week + month + year bounds so Week/Month/Year switch with zero extra requests
    $queryStart = min($weekStart, $yearStart);
    $queryEnd   = max($weekEnd, $yearEnd);

    $classifyDept = function (?string $raw): string {
        $c = strtolower(trim($raw ?? ''));
        if (str_contains($c, 'psych') || str_contains($c, 'opu')) return 'psychiatry';
        if (str_contains($c, 'neuro')) return 'neurology';
        return 'general';
    };

    $byDateDept = [];
    $chartStmt = $pdo->prepare("
        SELECT {$bookingDateExpr} AS bdate, department, COUNT(*) AS c
        FROM patients
        WHERE {$validBookingWhere}
          AND {$bookingDateExpr} BETWEEN ? AND ?
        GROUP BY bdate, department
    ");
    $chartStmt->execute([$queryStart, $queryEnd]);
    foreach ($chartStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $dKey = substr((string)($r['bdate'] ?? ''), 0, 10);
        if ($dKey === '') continue;
        $dk  = $classifyDept($r['department']);
        $cnt = (int)$r['c'];
        if (!isset($byDateDept[$dKey])) {
            $byDateDept[$dKey] = ['general' => 0, 'neurology' => 0, 'psychiatry' => 0];
        }
        $byDateDept[$dKey][$dk] += $cnt;
    }

    $buildChartPayload = static function (array $labels, array $gen, array $neuro, array $psych, string $rangeLabel): array {
        $totals = [];
        $sumGen = 0; $sumNeuro = 0; $sumPsych = 0;
        $peakVal = 0; $peakLabel = '—';
        foreach ($labels as $idx => $lbl) {
            $g = $gen[$idx] ?? 0;
            $n = $neuro[$idx] ?? 0;
            $p = $psych[$idx] ?? 0;
            $t = $g + $n + $p;
            $totals[] = $t;
            $sumGen   += $g;
            $sumNeuro += $n;
            $sumPsych += $p;
            if ($t > $peakVal) {
                $peakVal   = $t;
                $peakLabel = (string)$lbl;
            }
        }
        return [
            'labels'       => $labels,
            'total_series' => $totals,
            'datasets'     => [
                'general'    => $gen,
                'neurology'  => $neuro,
                'psychiatry' => $psych,
            ],
            'summary'      => [
                'total'       => $sumGen + $sumNeuro + $sumPsych,
                'general'     => $sumGen,
                'neurology'   => $sumNeuro,
                'psychiatry'  => $sumPsych,
                'range_label' => $rangeLabel,
                'peak_label'  => $peakVal > 0 ? $peakLabel : '—',
                'peak_value'  => $peakVal,
            ],
        ];
    };

    // 1) Week (Mon–Sun of current week)
    $weekLabels = []; $wGen = []; $wNeuro = []; $wPsych = [];
    $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    for ($i = 0; $i < 7; $i++) {
        $dStr = date('Y-m-d', strtotime($weekStart . " +{$i} days"));
        $weekLabels[] = $days[$i] . ' ' . date('j', strtotime($dStr));
        $wGen[]   = $byDateDept[$dStr]['general']    ?? 0;
        $wNeuro[] = $byDateDept[$dStr]['neurology']  ?? 0;
        $wPsych[] = $byDateDept[$dStr]['psychiatry'] ?? 0;
    }
    $weekRangeLabel = date('M j', strtotime($weekStart)) . ' – ' . date('M j, Y', strtotime($weekEnd));
    $weekChart = $buildChartPayload($weekLabels, $wGen, $wNeuro, $wPsych, $weekRangeLabel);

    // 2) Month (1..daysInMonth of current month)
    $monthLabels = []; $mGen = []; $mNeuro = []; $mPsych = [];
    $curYear = (int)date('Y');
    $curMonth = (int)date('m');
    $daysInMonth = cal_days_in_month(CAL_GREGORIAN, $curMonth, $curYear);
    $monthPrefix = sprintf('%04d-%02d-', $curYear, $curMonth);
    for ($i = 1; $i <= $daysInMonth; $i++) {
        $dStr = $monthPrefix . sprintf('%02d', $i);
        $monthLabels[] = (string)$i;
        $mGen[]   = $byDateDept[$dStr]['general']    ?? 0;
        $mNeuro[] = $byDateDept[$dStr]['neurology']  ?? 0;
        $mPsych[] = $byDateDept[$dStr]['psychiatry'] ?? 0;
    }
    $monthChart = $buildChartPayload($monthLabels, $mGen, $mNeuro, $mPsych, date('F Y'));

    // 3) Year (Jan–Dec of current year)
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $yGen = array_fill(0, 12, 0);
    $yNeuro = array_fill(0, 12, 0);
    $yPsych = array_fill(0, 12, 0);
    $yearPrefix = sprintf('%04d-', $curYear);
    foreach ($byDateDept as $dStr => $counts) {
        if (!str_starts_with($dStr, $yearPrefix)) continue;
        $mIdx = (int)substr($dStr, 5, 2) - 1;
        if ($mIdx >= 0 && $mIdx < 12) {
            $yGen[$mIdx]   += $counts['general'];
            $yNeuro[$mIdx] += $counts['neurology'];
            $yPsych[$mIdx] += $counts['psychiatry'];
        }
    }
    $yearChart = $buildChartPayload($months, $yGen, $yNeuro, $yPsych, 'Year ' . $curYear);

    $charts = [
        'week'  => $weekChart,
        'month' => $monthChart,
        'year'  => $yearChart,
    ];

    $thisWeek  = $weekChart['summary']['total'];
    $thisMonth = $monthChart['summary']['total'];
    $thisYear  = $yearChart['summary']['total'];

    // Recent system logs for overview notifications
    $alerts = getAdminActivity($pdo, 8);

    $chartFilter = strtolower((string)($_GET['chart'] ?? 'year'));
    if (!isset($charts[$chartFilter])) {
        $chartFilter = 'year';
    }
    $activeChart = $charts[$chartFilter];
    $chartLabels = $activeChart['labels'];
    $chartData   = $activeChart['total_series'];
    $deptSeries  = $activeChart['datasets'];

    // Logs for Audit view
    $auditLogs = getAdminActivity($pdo, 50);

    // Today's OPD summary (scheduled for today)
    $todaySummary = ['total' => 0, 'waiting' => 0, 'ongoing' => 0, 'completed' => 0];
    try {
        $tsStmt = $pdo->prepare("
            SELECT LOWER(COALESCE(status, '')) AS st, COUNT(*) AS cnt
            FROM patients
            WHERE appointment_date = ? AND COALESCE(inquiry_only, 0) = 0
            GROUP BY st
        ");
        $tsStmt->execute([$todayDate]);
        foreach ($tsStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $st  = $r['st'];
            $cnt = (int)$r['cnt'];
            if (in_array($st, ['cancelled', 'rejected', 'cancelled_by_patient', 'no-show'], true)) continue;
            $todaySummary['total'] += $cnt;
            if (in_array($st, ['pending', 'for_approval', 'for_processing', 'approved', 'confirmed', 'arrived', 'checked in', 'rescheduled'], true)) {
                $todaySummary['waiting'] += $cnt;
            } elseif (in_array($st, ['in_clinic', 'ongoing', 'in_consultation', 'in consultation'], true)) {
                $todaySummary['ongoing'] += $cnt;
            } elseif ($st === 'completed') {
                $todaySummary['completed'] += $cnt;
            }
        }
    } catch (Throwable $ignore) {}

    // Live Today's Department Capacity vs Scheduling Rules
    $deptLimits = [
        'general'    => ['name' => 'General Medical', 'limit' => 60],
        'neurology'  => ['name' => 'Neurology',       'limit' => 30],
        'psychiatry' => ['name' => 'Psychiatry',      'limit' => 40],
    ];
    try {
        $ruleRows = $pdo->query("SELECT department_code, display_name, daily_capacity_limit FROM department_scheduling_rules")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($ruleRows as $rr) {
            $code = strtolower(trim((string)$rr['department_code']));
            if (isset($deptLimits[$code])) {
                $deptLimits[$code]['name']  = $rr['display_name'] ?: $deptLimits[$code]['name'];
                $deptLimits[$code]['limit'] = max(1, (int)$rr['daily_capacity_limit']);
            }
        }
    } catch (Throwable $ignore) {}

    $bookedTodayByDept = ['general' => 0, 'neurology' => 0, 'psychiatry' => 0];
    try {
        $bkStmt = $pdo->prepare("
            SELECT department, COUNT(*) AS cnt
            FROM patients
            WHERE appointment_date = ?
              AND COALESCE(inquiry_only, 0) = 0
              AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'rejected', 'cancelled_by_patient', 'no-show')
            GROUP BY department
        ");
        $bkStmt->execute([$todayDate]);
        foreach ($bkStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $dk = $classifyDept($r['department']);
            $bookedTodayByDept[$dk] = ($bookedTodayByDept[$dk] ?? 0) + (int)$r['cnt'];
        }
    } catch (Throwable $ignore) {}

    $deptCapacityToday = [];
    foreach ($deptLimits as $code => $meta) {
        $booked = $bookedTodayByDept[$code] ?? 0;
        $limit  = $meta['limit'];
        $deptCapacityToday[] = [
            'code'    => $code,
            'name'    => $meta['name'],
            'booked'  => $booked,
            'limit'   => $limit,
            'percent' => min(100, (int)round(($booked / max(1, $limit)) * 100)),
        ];
    }

    respondOk([
        'charts' => $charts,
        'chart_labels' => $chartLabels,
        'chart_data' => $chartData,
        'chart_datasets' => $deptSeries,
        'active_staff' => $staffStats['active_staff'] ?? 0,
        'todays_patients' => $todaysPatients,
        'today_summary' => $todaySummary,
        'department_capacity_today' => $deptCapacityToday,
        'pending_actions' => $pendingActions,
        'pending_appointments' => $pendingAppointments,
        'pending_inquiries' => $pendingInquiries,
        'overdue_inquiries' => $overdueInquiries,
        'unassigned_upcoming' => $unassignedUpcoming,
        'patients_week' => $thisWeek,
        'patients_month' => $thisMonth,
        'patients_year' => $thisYear,
        'alerts' => $alerts,
        'audit_logs' => $auditLogs,
        'staff_stats' => $staffStats,
        'doctor_stats' => $doctorStats
    ]);
}
respondErr('Method not allowed.', 405);

<?php
/**
 * scripts/run_tests.php
 * Lightweight zero-dependency regression suite (runs in-memory via SQLite PDO; no live DB needed).
 * Usage: php scripts/run_tests.php
 */

declare(strict_types=1);

$root = realpath(__DIR__ . '/..');
if ($root === false) {
    fwrite(STDERR, "ERROR: Could not resolve project root.\n");
    exit(1);
}

$passed = 0;
$failed = [];

function check(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed[] = $detail !== '' ? "{$name}: {$detail}" : $name;
    }
}

// 1. Settings & Booking Rules (in-memory SQLite PDO)
require_once $root . '/api/config/settings_helper.php';

check('normalizeDepartmentCode maps OPU Psychiatry', normalizeDepartmentCode('OPU Psychiatry') === 'psychiatry');
check('normalizeDepartmentCode maps Psychiatry', normalizeDepartmentCode('Psychiatry') === 'psychiatry');
check('normalizeDepartmentCode maps General Medical', normalizeDepartmentCode('General Medical') === 'general');
check('normalizeDepartmentCode maps Neurology', normalizeDepartmentCode('Neurology') === 'neurology');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $mem = class_exists('Pdo\\Sqlite') ? new \Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
    $mem->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $hourFn = static function (?string $t): int {
        if (!$t) return 8;
        return (int) explode(':', $t)[0];
    };
    if (method_exists($mem, 'createFunction')) {
        $mem->createFunction('HOUR', $hourFn, 1);
    } else {
        $mem->sqliteCreateFunction('HOUR', $hourFn, 1);
    }

    $mem->exec("CREATE TABLE system_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT, value_type TEXT DEFAULT 'string', updated_by INTEGER DEFAULT NULL)");
    $mem->exec("CREATE TABLE department_scheduling_rules (
        department_code TEXT PRIMARY KEY,
        display_name TEXT,
        is_active INTEGER DEFAULT 1,
        daily_capacity_limit INTEGER,
        am_slot_limit INTEGER,
        pm_slot_limit INTEGER,
        allow_same_day_booking INTEGER,
        booking_cutoff_time TEXT
    )");
    $mem->exec("CREATE TABLE patients (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        patient_id TEXT,
        user_id INTEGER,
        email TEXT,
        department TEXT,
        appointment_date TEXT,
        scheduled_time TEXT,
        preferred_time_slot TEXT,
        appointment_recipient TEXT DEFAULT 'Patient (Me)',
        inquiry_only INTEGER DEFAULT 0,
        status TEXT
    )");

    // Find next open Monday and next Sunday
    $nextMonday = date('Y-m-d', strtotime('next monday'));
    $nextSunday = date('Y-m-d', strtotime('next sunday'));
    $holidayDay = date('Y-m-d', strtotime('next tuesday'));

    $holidaysJson = json_encode([['date' => $holidayDay, 'label' => 'Test Holiday']]);
    $mem->prepare("INSERT INTO system_settings (setting_key, setting_value, value_type) VALUES ('hospital_holidays', ?, 'json')")
        ->execute([$holidaysJson]);
    $mem->exec("INSERT INTO department_scheduling_rules VALUES ('general', 'General Medical', 1, 2, 1, 1, 0, '16:00')");

    check(
        'validateBookingAgainstRules allows open weekday with capacity',
        validateBookingAgainstRules($mem, 'General Medical', $nextMonday, '09:00:00') === null
    );
    check(
        'validateBookingAgainstRules blocks Sunday when closed',
        str_contains((string) validateBookingAgainstRules($mem, 'General Medical', $nextSunday, '09:00:00'), 'closed')
    );
    check(
        'validateBookingAgainstRules blocks configured holiday',
        str_contains((string) validateBookingAgainstRules($mem, 'General Medical', $holidayDay, '09:00:00'), 'Test Holiday')
    );
    check(
        'validateBookingAgainstRules blocks past dates',
        str_contains((string) validateBookingAgainstRules($mem, 'General Medical', date('Y-m-d', strtotime('-2 days')), '09:00:00'), 'past')
    );

    // Fill the 1 AM slot for General Medical on nextMonday
    $mem->prepare("INSERT INTO patients (patient_id, department, appointment_date, scheduled_time, inquiry_only, status) VALUES (?, 'General Medical', ?, '09:00:00', 0, 'approved')")
        ->execute(['PT-' . date('Y') . '-001', $nextMonday]);

    check(
        'validateBookingAgainstRules enforces AM slot cap',
        str_contains((string) validateBookingAgainstRules($mem, 'General Medical', $nextMonday, '10:00:00'), 'morning (AM) slots are full')
    );
    check(
        'validateBookingAgainstRules allows PM slot when only AM is full',
        validateBookingAgainstRules($mem, 'General Medical', $nextMonday, '14:00:00') === null
    );

    // Fill the 1 PM slot -> daily cap (2) reached
    $mem->prepare("INSERT INTO patients (patient_id, department, appointment_date, scheduled_time, inquiry_only, status) VALUES (?, 'General Medical', ?, '14:00:00', 0, 'for_approval')")
        ->execute(['PT-' . date('Y') . '-002', $nextMonday]);

    check(
        'validateBookingAgainstRules enforces daily capacity cap',
        str_contains((string) validateBookingAgainstRules($mem, 'General Medical', $nextMonday, '15:00:00'), 'daily booking capacity')
    );

    // Test dbInsertGetId + dbNextPatientId helper logic (load functions cleanly via isolated eval of helper signatures or check directly)
    $idSql = "INSERT INTO patients (patient_id, department, appointment_date, scheduled_time, inquiry_only, status) VALUES (?, 'Psychiatry', ?, '10:00:00', 0, 'approved')";
    $stmt = $mem->prepare($idSql);
    $stmt->execute(['PT-' . date('Y') . '-003', $nextMonday]);
    check('SQLite insert returns incremental id', (int) $mem->lastInsertId() === 3);
} else {
    fwrite(STDOUT, "NOTE: pdo_sqlite not loaded; skipped in-memory SQL rule tests.\n");
}

// 2. Security invariants on hardened endpoints
$createSrc = file_get_contents($root . '/api/appointments/create.php') ?: '';
check(
    'appointments/create.php requires authenticated session',
    str_contains($createSrc, 'Unauthorized. Please sign in') && str_contains($createSrc, 'http_response_code(401)')
);

$conflictSrc = file_get_contents($root . '/api/appointments/check_conflicts.php') ?: '';
check(
    'appointments/check_conflicts.php requires authenticated session',
    str_contains($conflictSrc, 'Unauthorized. Please sign in') && str_contains($conflictSrc, 'http_response_code(401)')
);

$doctorsSrc = file_get_contents($root . '/api/doctors.php') ?: '';
check(
    'doctors.php gates manage mode behind admin auth',
    preg_match('/\$mode\s*===\s*[\'"]manage[\'"][\s\S]{0,400}requireAuth\(\)/', $doctorsSrc) === 1
);
check(
    'doctors.php enforces CSRF on mutations',
    str_contains($doctorsSrc, 'requireCsrfToken(')
);

foreach ([
    'api/staff.php',
    'api/admin-users-router.php',
    'api/admin-settings-router.php',
    'api/schedule.php',
    'api/patient_cancel_appointment.php',
    'api/patient_reschedule_appointment.php',
    'api/patient_dashboard_data.php',
] as $csrfFile) {
    $src = file_get_contents($root . '/' . $csrfFile) ?: '';
    check("{$csrfFile} enforces requireCsrfToken()", str_contains($src, 'requireCsrfToken('));
}

$patientDashSrc = file_get_contents($root . '/pages/patient-dashboard.php') ?: '';
check(
    'patient-dashboard.php has no ?demo auth bypass',
    !str_contains($patientDashSrc, "isset(\$_GET['demo'])")
);
check(
    'patient-dashboard.php injects CSRF meta + fetch header',
    str_contains($patientDashSrc, 'name="csrf-token"') && str_contains($patientDashSrc, 'X-CSRF-Token')
);

$cronSrc = file_get_contents($root . '/cron_reminders.php') ?: '';
check(
    'cron_reminders.php uses hash_equals and fails closed without CRON_SECRET',
    str_contains($cronSrc, 'hash_equals(') && str_contains($cronSrc, 'CRON_SECRET is not configured')
);

$authSrc = file_get_contents($root . '/api/auth.php') ?: '';
check(
    'auth.php logout does not use MySQL-only UPDATE ... ORDER BY ... LIMIT',
    preg_match('/UPDATE\s+login_history\s+SET[\s\S]{0,250}\bLIMIT\b/i', $authSrc) === 0
);

// 3. Follow-up tab & backend invariants
$staffDashSrc = file_get_contents($root . '/pages/staff-dashboard.php') ?: '';
check(
    'staff-dashboard.php adds Follow-up tab under SCHEDULING below Calendar',
    preg_match('/<div class="staff-nav-label">SCHEDULING<\/div>(?:(?!<\/div>)[\s\S])*data-view="schedules"(?:(?!<\/div>)[\s\S])*data-view="followups"/', $staffDashSrc) === 1
);
check(
    'staff-dashboard.php renders Follow-up section, KPIs, filters, and table',
    str_contains($staffDashSrc, 'id="view-followups"')
        && str_contains($staffDashSrc, 'id="navFollowupsBadge"')
        && str_contains($staffDashSrc, 'id="fuKpiDueToday"')
        && str_contains($staffDashSrc, 'id="fuKpiUpcomingWeek"')
        && str_contains($staffDashSrc, 'id="fuKpiOverdue"')
        && str_contains($staffDashSrc, 'id="followupsTableBody"')
);
$patientsApiSrc = file_get_contents($root . '/api/patients.php') ?: '';
check(
    'patients.php exposes schedule_followup and check_in_followup under department guard',
    str_contains($patientsApiSrc, "action === 'schedule_followup'")
        && str_contains($patientsApiSrc, "action === 'check_in_followup'")
        && !str_contains(substr($patientsApiSrc, (int)strpos($patientsApiSrc, '$unrestrictedStaffActions'), 350), 'schedule_followup')
        && !str_contains(substr($patientsApiSrc, (int)strpos($patientsApiSrc, '$unrestrictedStaffActions'), 350), 'check_in_followup')
);

// 4. Unified Inquiry Only pipeline checks (in-memory SQLite + endpoint wiring)
require_once $root . '/api/config/inquiry_helper.php';
$builtInq = inqBuildBookingInquirySubjectAndMessage(
    'Do I need a referral slip for neurology consult?',
    'Neurology',
    true,
    'Juan Dela Cruz',
    'Child',
    '+639171234567',
    'Male',
    '2012-05-04',
    'Migraine',
    'None',
    ''
);
check(
    'inqBuildBookingInquirySubjectAndMessage includes Other Patient details cleanly',
    str_contains($builtInq['subject'], 'Juan Dela Cruz')
        && str_contains($builtInq['message'], 'Inquiring for: Juan Dela Cruz (Child)')
        && str_contains($builtInq['message'], 'Existing Conditions: Migraine')
);

if (isset($mem) && $mem instanceof PDO) {
    $mem->exec("CREATE TABLE IF NOT EXISTS appointments (id INTEGER PRIMARY KEY AUTOINCREMENT, patient_id TEXT)");
    ensureOnlineInquiryTables($mem);
    $ctx = [
        'user_id'     => 42,
        'patient_id'  => 'PT-2026-042',
        'email'       => 'owner@example.com',
        'name'        => 'Owner Patient',
        'contact'     => '+639171234567',
        'patient_key' => 'uid:42',
    ];
    $c1 = inqInsertOnlineInquiry($mem, $ctx, 'Neurology', $builtInq['subject'], $builtInq['message'], $builtInq['preview']);
    $c2 = inqInsertOnlineInquiry($mem, $ctx, 'General Medical', 'Clinic hours?', 'What time does OPD open?');
    $yr = date('Y');
    check('inqInsertOnlineInquiry generates sequential INQ-YYYY-XXXX refs', $c1['reference_no'] === "INQ-{$yr}-0001" && $c2['reference_no'] === "INQ-{$yr}-0002");
    $inqCount = (int)$mem->query("SELECT COUNT(*) FROM online_inquiries WHERE status = 'open' AND patient_key = 'uid:42'")->fetchColumn();
    $msgCount = (int)$mem->query("SELECT COUNT(*) FROM online_inquiry_messages")->fetchColumn();
    $apptCount = (int)$mem->query("SELECT COUNT(*) FROM appointments")->fetchColumn();
    check('Unified inquiry writes to online_inquiries + messages without touching appointments', $inqCount === 2 && $msgCount === 2 && $apptCount === 0);
}

$bookApiSrc = file_get_contents($root . '/api/patient_book_appointment.php') ?: '';
check(
    'patient_book_appointment.php routes inquiry_only to inqInsertOnlineInquiry and redirects to ?tab=inquiry',
    str_contains($bookApiSrc, 'inqInsertOnlineInquiry(')
        && str_contains($bookApiSrc, '/sdn/pages/patient-dashboard.php?tab=inquiry')
);
check(
    'patient-dashboard.php supports ?tab=inquiry and passes inquiry_id to booking page',
    str_contains($patientDashSrc, "inquiry: 'inquiries'")
        && str_contains($patientDashSrc, 'inquiry_id=')
);

// 5. Staff & Admin session bootstrap and password change invariants
foreach (['api/staff.php', 'pages/staff-dashboard.php', 'pages/admin-dashboard.php', 'pages/portal@admin$staff_2026.php'] as $sessFile) {
    $src = file_get_contents($root . '/' . $sessFile) ?: '';
    $pDb = strpos($src, 'config/db.php');
    $pSs = strpos($src, 'session_start(');
    check("{$sessFile} loads config/db.php before session_start()", $pDb !== false && $pSs !== false && $pDb < $pSs);
}
$staffLoginSrc = file_get_contents($root . '/pages/portal@admin$staff_2026.php') ?: '';
check('portal@admin$staff_2026.php initializes last_activity on login', str_contains($staffLoginSrc, "\$_SESSION['last_activity'] = time();"));
check('patient-dashboard.php starts with clean <?php opening tag', preg_match('/^<\?php\r?\n/', $patientDashSrc) === 1);
check(
    'auth.php sets user_id on login and updates password transactionally by id + username',
    str_contains($authSrc, "\$_SESSION['user_id'] = (int)\$user['id'];")
        && str_contains($authSrc, 'WHERE id = ? OR (LOWER(username) = LOWER(?) AND LOWER(role) = LOWER(?))')
        && str_contains($authSrc, '!password_verify($newPass, $persistedHash) || password_verify($currentPass, $persistedHash)')
);

// 6. Booking layout centering, 2-inquiry cap disable + notice, and 6 vitals on printed consultation form
$bookCssSrc  = file_get_contents($root . '/assets/css/book-appointment-v2.css') ?: '';
$bookPageSrc = file_get_contents($root . '/pages/patient-book-appointment.php') ?: '';
$bookJsSrc   = file_get_contents($root . '/assets/js/book-appointment-v2.js') ?: '';
$staffJsSrc  = file_get_contents($root . '/public/js/staff-dashboard-clean.js') ?: '';
check(
    'book-appointment-v2.css retains centered desktop two-column layout without density width override',
    str_contains($bookCssSrc, 'width: calc(360px + max(24px, (100vw - 1200px) / 2))')
        && !str_contains($bookCssSrc, 'GLOBAL UI DENSITY & PROPORTIONAL SCALING — BOOKING WIZARD')
);
check(
    'patient-book-appointment disables inquiryOnlyCheckbox and shows inquiryLimitNotice at 2 open inquiries',
    str_contains($bookPageSrc, '$inquiryLimitReached = $activeOpenInquiries >= $maxActiveOpenInquiries;')
        && str_contains($bookPageSrc, 'id="inquiryLimitNotice"')
        && str_contains($bookJsSrc, 'inquiryLimitReached')
);
check(
    'printConsultationSlip reads vitals_json and renders all 6 vital cells (BP, Temp, Pulse, RR, SpO2, Weight)',
    str_contains($staffJsSrc, 'class="hosp-table vitals-table"')
        && str_contains($staffJsSrc, '${escapeHtml(vBp)}')
        && str_contains($staffJsSrc, '${escapeHtml(vTemp)}')
        && str_contains($staffJsSrc, '${escapeHtml(vPulse)}')
        && str_contains($staffJsSrc, '${escapeHtml(vRr)}')
        && str_contains($staffJsSrc, '${escapeHtml(vSpo2)}')
        && str_contains($staffJsSrc, '${escapeHtml(vWeight)}')
);

// 7. Same-date self-booking conflict rules (including for_approval, different time blocks, next-day allowance, and Other Patient exemption)
if (isset($mem) && $mem instanceof PDO) {
    $d1 = date('Y-m-d', strtotime('+3 days'));
    $d1Next = date('Y-m-d', strtotime('+4 days'));
    $dOtherOnly = date('Y-m-d', strtotime('+5 days'));
    $dCancelled = date('Y-m-d', strtotime('+6 days'));

    $insSelf = $mem->prepare("
        INSERT INTO patients (patient_id, user_id, email, department, appointment_date, scheduled_time, preferred_time_slot, appointment_recipient, inquiry_only, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
    ");
    // Self booking still for_approval in Morning on $d1
    $insSelf->execute(['PT-2026-100', 77, 'self@example.com', 'General Medical', $d1, '08:00:00', 'Morning (8:00 AM - 12:00 PM)', 'Patient (Me)', 'for_approval']);
    $selfRowId = (int)$mem->lastInsertId();
    // Other Patient booking by the same account on $dOtherOnly
    $insSelf->execute(['PT-2026-101', 77, 'self@example.com', 'Neurology', $dOtherOnly, '08:00:00', 'Morning (8:00 AM - 12:00 PM)', 'Other Patient', 'for_approval']);
    // Cancelled self booking on $dCancelled
    $insSelf->execute(['PT-2026-102', 77, 'self@example.com', 'Psychiatry', $dCancelled, '13:00:00', 'Afternoon (1:00 PM - 5:00 PM)', 'Patient (Me)', 'cancelled']);

    $cSame = findSelfBookingSameDateConflict($mem, 77, 'PT-2026-100', 'self@example.com', $d1);
    check(
        'findSelfBookingSameDateConflict blocks same date (including for_approval and different time blocks)',
        $cSame !== null && str_contains($cSame, 'For Approval') && str_contains($cSame, 'different time block')
    );
    check(
        'findSelfBookingSameDateConflict allows booking 1 day after existing self-appointment',
        findSelfBookingSameDateConflict($mem, 77, 'PT-2026-100', 'self@example.com', $d1Next) === null
    );
    check(
        'findSelfBookingSameDateConflict ignores Other Patient bookings on the same account',
        findSelfBookingSameDateConflict($mem, 77, 'PT-2026-100', 'self@example.com', $dOtherOnly) === null
    );
    check(
        'findSelfBookingSameDateConflict ignores cancelled self-bookings',
        findSelfBookingSameDateConflict($mem, 77, 'PT-2026-100', 'self@example.com', $dCancelled) === null
    );
    check(
        'findSelfBookingSameDateConflict excludes own record id during reschedule',
        findSelfBookingSameDateConflict($mem, 77, 'PT-2026-100', 'self@example.com', $d1, $selfRowId) === null
            && findSelfBookingSameDateConflict($mem, 77, 'PT-2026-100', 'self@example.com', $d1, $selfRowId + 99) !== null
    );

    $bookedMap = getActiveSelfBookedDates($mem, 77, 'PT-2026-100', 'self@example.com');
    check(
        'getActiveSelfBookedDates returns active/for_approval self dates only (excludes Other Patient & cancelled)',
        isset($bookedMap[$d1]) && ($bookedMap[$d1]['status'] ?? '') === 'For Approval'
            && !isset($bookedMap[$dOtherOnly]) && !isset($bookedMap[$dCancelled])
    );
}

$reschedSrc = file_get_contents($root . '/api/patient_reschedule_appointment.php') ?: '';
check(
    'Booking & reschedule APIs enforce findSelfBookingSameDateConflict for self only (Other Patient exempt)',
    str_contains($bookApiSrc, 'if (!$inquiryOnly && !$isOtherPatient && $appointmentDate !== \'\')')
        && str_contains($bookApiSrc, 'findSelfBookingSameDateConflict(')
        && str_contains($reschedSrc, 'findSelfBookingSameDateConflict(')
        && str_contains($bookJsSrc, 'getSelfDateConflictMessage')
);

$inquiriesApiSrc = file_get_contents($root . '/api/inquiries.php') ?: '';
check(
    'inquiries.php strictly scopes staff inquiries to designated department without leaking General Inquiry',
    !str_contains($inquiriesApiSrc, "OR department = 'General Inquiry'")
        && !str_contains($inquiriesApiSrc, "&& \$rowBucket !== 'general_inquiry'")
        && str_contains($inquiriesApiSrc, 'WHERE LOWER(TRIM(department)) IN ({$ph})')
);

foreach (['api/patients.php', 'api/inquiries.php', 'api/schedule.php'] as $staffApiFile) {
    $src = file_get_contents($root . '/' . $staffApiFile) ?: '';
    $pDb = strpos($src, 'config/db.php');
    $pSs = strpos($src, 'session_start(');
    check("{$staffApiFile} loads config/db.php before session_start()", $pDb !== false && $pSs !== false && $pDb < $pSs);
}
check(
    'patients.php connects schedule_followup and completed consults to linked Follow-up Consultation appointments',
    str_contains($patientsApiSrc, '$upsertLinkedFollowUpAppointment = static function')
        && str_contains($patientsApiSrc, "'Follow-up Consultation'")
        && str_contains($staffJsSrc, 'syncFollowUpModalFieldsFromPatient')
);
check(
    'Patient Records uses two-state inline EHR detail view while keeping shared modal intact',
    str_contains($staffDashSrc, 'id="recordsListView"')
        && str_contains($staffDashSrc, 'id="recordsDetailView"')
        && str_contains($staffDashSrc, 'triggerInlinePrintAction(')
        && str_contains($staffDashSrc, 'id="patientDetailsModal"')
        && str_contains($staffJsSrc, 'window.openInlinePatientRecord = async function')
        && str_contains($staffJsSrc, 'window.closeInlinePatientRecord = function')
);
check(
    'Inquiries uses Two-Pane Split Inbox and detail/review dialogs use Right Slide-Over Drawers',
    str_contains($staffDashSrc, 'id="inqSplitShell"')
        && str_contains($staffDashSrc, 'id="inqSplitActive"')
        && !str_contains($staffDashSrc, 'id="staffInquiryThreadModal"')
        && str_contains($staffDashSrc, 'id="patientDetailsModal" class="clean-modal-backdrop staff-slideover-drawer"')
        && str_contains($staffDashSrc, 'id="appointmentReviewModal" class="clean-modal-backdrop staff-slideover-drawer"')
        && str_contains($staffJsSrc, 'window.openLegacyInquiryInSplitPane = function')
);

// 8. Admin Governance Modules (All Appointments, Hospital Formulary, Automated Email Reminders)
$adminDashSrc     = file_get_contents($root . '/pages/admin-dashboard.php') ?: '';
$formularyApiSrc  = file_get_contents($root . '/api/formulary.php') ?: '';
$settingsApiSrc   = file_get_contents($root . '/api/admin-settings-router.php') ?: '';
$settingsPageSrc  = file_get_contents($root . '/src/components/admin/settings/AdminSettingsPage.svelte') ?: '';
check(
    'Module 1: Admin All Appointments tab, KPIs, and audited admin_override action exist',
    str_contains($adminDashSrc, 'data-view="appointments"')
        && str_contains($adminDashSrc, 'id="view-appointments"')
        && str_contains($adminDashSrc, 'id="apptOverrideModal"')
        && str_contains($patientsApiSrc, "action === 'admin_override'")
        && str_contains($patientsApiSrc, 'Admin Appointment Override')
);
check(
    'Module 2: Hospital Formulary enforces auth + CSRF and syncs live to Staff Consultation',
    str_contains($adminDashSrc, 'data-view="formulary"')
        && str_contains($adminDashSrc, 'id="view-formulary"')
        && str_contains($formularyApiSrc, 'requireAuth();')
        && str_contains($formularyApiSrc, 'requireCsrfToken(')
        && str_contains($staffJsSrc, 'syncHospitalFormularyFromApi')
);
$emailDefaults = defaultRuntimeSettings();
require_once $root . '/api/services/EmailService.php';
$renderedTpl = EmailService::renderTemplate('Hi {patient_name} ({appointment_id}) - {department}', [
    'patient_name'   => 'Ana Reyes',
    'appointment_id' => 'APT-2026-009',
    'department'     => 'Neurology',
]);
check(
    'Module 3: Email Reminders sub-tab, PHPMailer template rendering, and safe toggle wiring exist',
    array_key_exists('email_confirm_enabled', $emailDefaults)
        && array_key_exists('email_inquiry_reply_enabled', $emailDefaults)
        && $renderedTpl === 'Hi Ana Reyes (APT-2026-009) - Neurology'
        && str_contains($settingsApiSrc, "/admin/settings/email-reminders/test")
        && (str_contains($settingsPageSrc, "id: 'email_reminders'") || str_contains($settingsPageSrc, 'id: "email_reminders"'))
        && str_contains($inquiriesApiSrc, 'sendInquiryReplyEmail(')
        && str_contains($patientsApiSrc, "getSettingValue(\$pdo, 'email_confirm_enabled'")
);

// 9. Performance, Timeout, Non-Blocking Mail & Frontend Debounce/Caching Invariants
$dbCfgSrc       = file_get_contents($root . '/api/config/db.php') ?: '';
$corsCfgSrc     = file_get_contents($root . '/api/config/cors.php') ?: '';
$logsApiSrc     = file_get_contents($root . '/api/logs.php') ?: '';
$emailSvcSrc    = file_get_contents($root . '/api/services/EmailService.php') ?: '';
$adminJsSrc     = file_get_contents($root . '/public/js/admin-portal.js') ?: '';
check(
    'PDO connector enforces explicit 5s connection timeout for MySQL and PostgreSQL',
    str_contains($dbCfgSrc, 'PDO::ATTR_TIMEOUT')
        && str_contains($dbCfgSrc, 'connect_timeout=5')
);
check(
    'Heavy list endpoints enforce bounded LIMITs and release session locks',
    str_contains($logsApiSrc, 'LIMIT {$limit}')
        && str_contains($logsApiSrc, 'session_write_close()')
        && str_contains($patientsApiSrc, 'LIMIT {$listLimit}')
        && str_contains($patientsApiSrc, 'LIMIT 1500')
);
check(
    'PHPMailer uses 5s Timeout/Timelimit and AJAX endpoints flush JSON before SMTP',
    str_contains($emailSvcSrc, '$mail->Timeout    = 5;')
        && str_contains($emailSvcSrc, '$mail->Timelimit  = 5;')
        && str_contains($corsCfgSrc, 'function respondOkAndContinue(')
        && str_contains($patientsApiSrc, 'respondOkAndContinue(')
        && str_contains($inquiriesApiSrc, 'respondOkAndContinue(')
);
check(
    'Dashboards apply 250ms search debounce, thread caching, and clinical note double-submit guard',
    str_contains($staffJsSrc, 'const staffDebounce =')
        && str_contains($staffJsSrc, 'staffInquiryThreadCache')
        && str_contains($staffJsSrc, 'isSavingClinicalNote')
        && str_contains($adminJsSrc, 'function adminDebounce(')
        && str_contains($patientDashSrc, 'patientInquiryThreadCache')
        && str_contains($patientDashSrc, 'debouncedPaintAppointmentList')
);
check(
    'Notification bell popovers map enum titles, include footers, and filter routine Admin noise',
    str_contains($adminDashSrc, 'View full Audit Log')
        && str_contains($staffDashSrc, 'View Appointment Queue')
        && str_contains($staffDashSrc, 'markAllStaffNotificationsRead(')
        && str_contains($adminJsSrc, 'function formatAdminNotifTitle(')
        && str_contains($adminJsSrc, 'function isAdminNotifRoutineNoise(')
        && str_contains($adminJsSrc, "PATIENT_INQUIRY_SUBMITTED: 'New Patient Inquiry'")
        && str_contains($staffJsSrc, 'function formatStaffNotifTitle(')
        && str_contains($staffJsSrc, 'window.handleStaffNotificationClick =')
);
check(
    'Patient Portal exposes 1-click View QR, clickable KPIs, Completed Summary/Rx print, and Digital Patient ID modal',
    str_contains($patientDashSrc, 'function renderDirectQrBtn(')
        && str_contains($patientDashSrc, '<span>View QR</span>')
        && str_contains($patientDashSrc, 'onclick="openCompletedAppointments()"')
        && str_contains($patientDashSrc, 'id="patientVisitSummaryModal"')
        && str_contains($patientDashSrc, 'function printPatientVisitDocument(')
        && str_contains($patientDashSrc, 'id="patientDigitalIdModal"')
        && str_contains($patientDashSrc, 'function openDigitalIdModal(')
);

// 10. Doctor Batch Schedule Range Expansion, Holiday/Closed-Day Skipping & Admin/Staff Wiring
require_once $root . '/api/schedule.php';
$winAm = scheduleResolveShiftWindow('morning');
$winPm = scheduleResolveShiftWindow('afternoon');
$winWd = scheduleResolveShiftWindow('whole_day');
check(
    'scheduleResolveShiftWindow maps morning, afternoon, and whole_day presets',
    $winAm['start'] === '08:00:00' && $winAm['end'] === '12:00:00'
        && $winPm['start'] === '13:00:00' && $winPm['end'] === '17:00:00'
        && $winWd['start'] === '08:00:00' && $winWd['end'] === '17:00:00'
);
$expValid = scheduleExpandDateRange(
    '2026-06-01', // Mon
    '2026-06-14', // Sun (2 weeks)
    ['mon', 'tue', 'wed', 'thu', 'fri', 'sun'],
    [['date' => '2026-06-12', 'label' => 'Independence Day']],
    ['sunday' => ['is_open' => false]]
);
check(
    'scheduleExpandDateRange expands weekdays, skips holidays & closed clinic days, and rejects >90-day spans',
    $expValid['error'] === null
        && count($expValid['dates']) === 9
        && !in_array('2026-06-12', $expValid['dates'], true)
        && $expValid['skipped_holidays'] === 1
        && $expValid['skipped_closed'] === 2
        && scheduleExpandDateRange('2026-01-01', '2026-05-01', ['mon'])['error'] !== null
);
$schedApiSrc = file_get_contents($root . '/api/schedule.php') ?: '';
check(
    'Admin & Staff dashboards wire Date Range + Days-of-Week Batch Schedule modals to api/schedule.php',
    str_contains($schedApiSrc, 'doctor_schedule_dates')
        && str_contains($schedApiSrc, "action === 'batch_create'")
        && str_contains($schedApiSrc, "action === 'delete_date'")
        && str_contains($schedApiSrc, "action === 'clear_range'")
        && str_contains($adminDashSrc, 'id="adminDocSchedModal"')
        && str_contains($adminDashSrc, 'id="docModeRangeBtn"')
        && str_contains($adminJsSrc, 'openAdminDocSchedModal')
        && str_contains($staffDashSrc, 'id="staffBatchScheduleModal"')
        && str_contains($staffDashSrc, 'onclick="openStaffBatchScheduleModal()"')
        && str_contains($staffJsSrc, 'window.submitStaffBatchSchedule =')
);

$reportsApiSrc = file_get_contents($root . '/api/reports.php') ?: '';
check(
    'Admin Report Generation preserves date filters without auto-reset, clamping, or partial-year queries',
    str_contains($reportsApiSrc, '$yr < 1900 || $yr > 2100')
        && !str_contains($reportsApiSrc, 'Select a valid past or current date range.')
        && str_contains($adminDashSrc, 'id="repGenFrom" min="1900-01-01" max="2100-12-31" autocomplete="off" onchange="onReportDateChange()"')
        && str_contains($adminDashSrc, 'id="repGenTo" min="1900-01-01" max="2100-12-31" autocomplete="off" onchange="onReportDateChange()"')
        && str_contains($adminJsSrc, 'function onReportDateChange()')
        && str_contains($adminJsSrc, 'if (yr < 1900 || yr > 2100)')
        && str_contains($adminJsSrc, 'if (repGenAbortCtrl !== myCtrl) return;')
        && !str_contains($adminJsSrc, "activeSection.id === 'view-reports'")
        && !str_contains($adminJsSrc, 'if (fromEl.value && toEl.value && fromEl.value > toEl.value)')
);

$epCssSrc = file_get_contents($root . '/public/css/enterprise-portal.css') ?: '';
check(
    'Patient Consultation Record drawer uses two-row non-overlapping footer and status-based print visibility',
    str_contains($staffDashSrc, 'id="staffDetailsPrintRow"')
        && str_contains($staffDashSrc, 'class="btn-clean outline pdr-close-footer-btn"')
        && str_contains($epCssSrc, '.staff-slideover-drawer .pdr-footer-docs[hidden]')
        && !str_contains($epCssSrc, ".staff-slideover-drawer .pdr-modal-footer .btn-clean {\n  height: 32px !important;\n  min-height: 32px !important;\n  padding: 0 9px !important;\n  font-size: 11.5px !important;\n  font-weight: 500 !important;\n  line-height: 1 !important;\n  gap: 5px !important;\n  white-space: nowrap !important;\n  border-radius: 7px !important;\n  display: inline-flex !important;")
        && str_contains($staffJsSrc, 'const showMedCert = !isInquiry && isCompleted;')
        && str_contains($staffJsSrc, 'const showRx = !isInquiry && isCompleted;')
        && str_contains($staffJsSrc, 'const showSlip = !isInquiry && isPreCompleteActive;')
);

$walkinApiSrc = file_get_contents($root . '/api/staff_walkin.php') ?: '';
$staffCssSrc  = file_get_contents($root . '/public/css/staff-dashboard-clean.css') ?: '';
check(
    'Walk-in quota API has no broken requires/helpers, prefetches slots, keeps M.I. (optional) single-line, and uses accurate instant toasts',
    !str_contains($walkinApiSrc, 'config/csrf.php')
        && !str_contains($walkinApiSrc, 'verifyCsrfToken(')
        && !str_contains($walkinApiSrc, 'getDBConnection(')
        && str_contains($walkinApiSrc, 'requireCsrfToken($body);')
        && str_contains($walkinApiSrc, 'doctor_schedule_dates')
        && str_contains($staffDashSrc, 'M.I. <span class="walkin-optional">(optional)</span>')
        && str_contains($staffCssSrc, '.walkin-mi label')
        && str_contains($staffJsSrc, 'function prefetchWalkinQuota(')
        && str_contains($staffJsSrc, 'function applyWalkinBlockToQuota(')
        && str_contains($staffJsSrc, 'function inferToastTone(')
        && str_contains($staffJsSrc, "newStatus === 'in' ? 'On Duty' : 'Off Duty'")
);

check(
    'Patient Consultation Summary enforces hospital compliance (Visit Summary + Rx, no self-print MedCert, disclaimer & reference footer)',
    !str_contains($patientDashSrc, 'Print Medical Certificate')
        && !str_contains($patientDashSrc, "printPatientVisitDocument('medcert')")
        && str_contains($patientDashSrc, "printPatientVisitDocument('summary')")
        && str_contains($patientDashSrc, '<span>Print Visit Summary</span>')
        && str_contains($patientDashSrc, 'MMWGH Medical Records Section if you need a dry-sealed Medical Certificate')
        && str_contains($patientDashSrc, 'Generated via MMWGH LINGKOD Patient Portal &mdash; For Pharmacy / Patient Reference Only')
);

$btnLoadSrc   = file_get_contents($root . '/public/js/btn-loading.js') ?: '';
$portalAuthSrc = file_get_contents($root . '/pages/portal@admin$staff_2026.php') ?: '';
check(
    'Shared setButtonLoading() spinner helper is loaded and wired across Patient, Staff, Admin, and Auth portals',
    str_contains($btnLoadSrc, 'function setButtonLoading(')
        && str_contains($btnLoadSrc, 'animate-spin')
        && str_contains($btnLoadSrc, 'dataset.originalHtml')
        && str_contains($patientDashSrc, '/sdn/public/js/btn-loading.js')
        && str_contains($patientDashSrc, "setButtonLoading(btn, true, 'Submitting...')")
        && str_contains($staffDashSrc, '/sdn/public/js/btn-loading.js')
        && str_contains($staffJsSrc, "setButtonLoading(submitBtn, true, 'Saving...')")
        && str_contains($adminDashSrc, '/sdn/public/js/btn-loading.js')
        && str_contains($adminJsSrc, "setButtonLoading(genBtn, true, 'Generating...')")
        && str_contains($portalAuthSrc, '/sdn/public/js/btn-loading.js')
        && str_contains($portalAuthSrc, "window.setButtonLoading(btn, true, 'Signing in...')")
);

$dialogsSrc = file_get_contents($root . '/public/js/dialogs.js') ?: '';
check(
    'Shared showConfirmDialog/showPromptDialog/toast helper replaces all native confirm/alert/prompt across portals',
    str_contains($dialogsSrc, 'function showConfirmDialog(')
        && str_contains($dialogsSrc, 'function showPromptDialog(')
        && str_contains($dialogsSrc, 'function showLingkodToast(')
        && str_contains($adminDashSrc, '/sdn/public/js/dialogs.js')
        && str_contains($staffDashSrc, '/sdn/public/js/dialogs.js')
        && str_contains($patientDashSrc, '/sdn/public/js/dialogs.js')
        && !preg_match('/(^|[^\w.])(window\.)?(confirm|alert|prompt)\s*\(/', $adminJsSrc)
        && !preg_match('/(^|[^\w.])(window\.)?(confirm|alert|prompt)\s*\(/', $staffJsSrc)
        && !preg_match('/(^|[^\w.])(window\.)?(confirm|alert|prompt)\s*\(/', $patientDashSrc)
);

$slipJsSrc = file_get_contents($root . '/public/js/patient-slip.js') ?: '';
check(
    'All Patient, Staff, and Follow-Up Slip print templates enforce single-page 273mm A4 official DOH/MMWGH layout with watermark',
    str_contains($patientDashSrc, '@page { size: A4 portrait; margin: 10mm 12mm; }')
        && str_contains($patientDashSrc, 'height: 273mm; max-height: 273mm;')
        && str_contains($patientDashSrc, 'class="watermark-logo"')
        && str_contains($patientDashSrc, 'opacity: 0.055;')
        && str_contains($staffJsSrc, '@page { size: A4 portrait; margin: 10mm 12mm; }')
        && str_contains($staffJsSrc, 'height: 273mm;')
        && str_contains($staffJsSrc, 'max-height: 273mm;')
        && str_contains($staffJsSrc, 'class="watermark-logo"')
        && str_contains($staffJsSrc, 'OUTPATIENT CLINICAL CONSULTATION RECORD')
        && str_contains($staffJsSrc, 'MEDICAL CERTIFICATE')
        && str_contains($staffJsSrc, 'OUTPATIENT PRESCRIPTION (Rx)')
        && str_contains($slipJsSrc, '@page { size: A4 portrait; margin: 10mm 12mm; }')
        && str_contains($slipJsSrc, 'height: 273mm; max-height: 273mm;')
        && str_contains($slipJsSrc, 'class="watermark-logo"')
        && str_contains($slipJsSrc, 'OUTPATIENT FOLLOW-UP SLIP')
);

// 11. Tab-close auto-logout, 3s refresh grace window, and browser-close cookie policy
$sessHandlerSrc = file_get_contents($root . '/api/config/session_handler.php') ?: '';
$autoLogoutSrc  = file_get_contents($root . '/api/auto-logout.php') ?: '';
$sessGuardSrc   = file_get_contents($root . '/public/js/session-guard.js') ?: '';
$bookPageSrc    = file_get_contents($root . '/pages/patient-book-appointment.php') ?: '';
$nowTs = 1700000100;
check(
    'tabCloseGraceExpired allows <=3s page refresh and expires >3s genuine tab close',
    tabCloseGraceExpired(null, $nowTs, 3) === false
        && tabCloseGraceExpired($nowTs, $nowTs, 3) === false
        && tabCloseGraceExpired($nowTs - 2, $nowTs, 3) === false
        && tabCloseGraceExpired($nowTs - 3, $nowTs, 3) === false
        && tabCloseGraceExpired($nowTs - 4, $nowTs, 3) === true
);
check(
    'Browser-close session cookie (lifetime=0), auto-logout beacon, and session-guard.js are wired across all 4 portals',
    str_contains($sessHandlerSrc, "'lifetime' => 0")
        && strpos($sessHandlerSrc, 'session_set_cookie_params(') < strpos($sessHandlerSrc, 'if (!$useDbSessions)')
        && str_contains($autoLogoutSrc, 'pending_close_at_')
        && str_contains($sessGuardSrc, 'navigator.sendBeacon')
        && str_contains($sessGuardSrc, 'isInternalNavigation')
        && str_contains($patientDashSrc, 'enforceTabCloseGraceWindow(')
        && str_contains($patientDashSrc, '/sdn/public/js/session-guard.js')
        && str_contains($bookPageSrc, 'enforceTabCloseGraceWindow(')
        && str_contains($bookPageSrc, '/sdn/public/js/session-guard.js')
        && strpos($bookPageSrc, 'config/db.php') < strpos($bookPageSrc, 'session_start(')
        && str_contains($staffDashSrc, 'enforceTabCloseGraceWindow(')
        && str_contains($staffDashSrc, '/sdn/public/js/session-guard.js')
        && str_contains($adminDashSrc, 'enforceTabCloseGraceWindow(')
        && str_contains($adminDashSrc, '/sdn/public/js/session-guard.js')
);

check(
    'Report Generation and portal Refresh/Reset handlers clear filter inputs before reloading',
    str_contains($adminDashSrc, 'onclick="refreshCategoryReport()"')
        && str_contains($adminJsSrc, 'async function refreshCategoryReport()')
        && str_contains($adminJsSrc, "window.setButtonLoading(refreshBtn, true, 'Refreshing...')")
        && str_contains($staffDashSrc, 'onclick="refreshWalkinsView()"')
        && str_contains($staffJsSrc, 'window.refreshWalkinsView = function')
        && str_contains($patientDashSrc, "if (searchInp) searchInp.value = '';")
);

// 12. Every pages/*.php using assetUrl() requires config/assets.php + compact mobile appointment card CSS
$missingAssetsPages = [];
foreach (glob($root . '/pages/*.php') ?: [] as $pf) {
    $src = file_get_contents($pf) ?: '';
    if (str_contains($src, 'assetUrl(') && !str_contains($src, 'config/assets.php')) {
        $missingAssetsPages[] = basename($pf);
    }
}
$dashMobCssSrc = file_get_contents($root . '/assets/css/dashboard-mobile.css') ?: '';
check(
    'All pages/*.php calling assetUrl() require config/assets.php (prevents blank screen fatal errors)',
    empty($missingAssetsPages)
);
check(
    'Admin/Staff login shows logout/timeout notices and Patient mobile CSS structures 3-row non-overlapping cards',
    str_contains($portalAuthSrc, 'You have been securely signed out.')
        && str_contains($portalAuthSrc, 'opacity: 1 !important;')
        && str_contains($dashMobCssSrc, 'grid-template-columns: 44px minmax(0, 1fr) auto !important;')
        && str_contains($dashMobCssSrc, '#fullApptsList .appt-actions-cell')
);

// 13. Admin & Staff mobile responsive overhaul (< 768px) + .mobile-scroll-x visible horizontal scrollbar
$epCssSrc       = file_get_contents($root . '/public/css/enterprise-portal.css') ?: '';
$umPageSrc      = file_get_contents($root . '/src/components/admin/users/UserManagementPage.svelte') ?: '';
$umStaffTabSrc  = file_get_contents($root . '/src/components/admin/users/StaffTab.svelte') ?: '';
$umPatTabSrc    = file_get_contents($root . '/src/components/admin/users/PatientsTab.svelte') ?: '';
check(
    'enterprise-portal.css defines .mobile-scroll-x visible scrollbar and <768px Admin/Staff KPI & PMI filter rules',
    str_contains($epCssSrc, '.mobile-scroll-x {')
        && str_contains($epCssSrc, 'scrollbar-color: #94a3b8 #f1f5f9 !important;')
        && str_contains($epCssSrc, '.mobile-scroll-x::-webkit-scrollbar-thumb')
        && str_contains($epCssSrc, '@media (max-width: 767.98px)')
        && str_contains($epCssSrc, 'body.portal-layout.admin-portal-v2 .pmi-filters-wrap')
        && !str_contains($patientDashSrc, 'enterprise-portal.css')
);
check(
    'Admin, Staff, and Svelte tables and horizontal tab strips use .mobile-scroll-x',
    substr_count($adminDashSrc, 'mobile-scroll-x') >= 8
        && substr_count($staffDashSrc, 'mobile-scroll-x') >= 8
        && str_contains($settingsPageSrc, 'settings-tabs mobile-scroll-x')
        && str_contains($umPageSrc, 'mobile-scroll-x')
        && substr_count($umStaffTabSrc, 'mobile-scroll-x') >= 2
        && str_contains($umPatTabSrc, 'overflow-x-auto mobile-scroll-x')
);

// 14. Hospital map floating destination pill offset clears Leaflet zoom (+/-) controls
$locSvelteSrc = file_get_contents($root . '/src/components/landing/Location.svelte') ?: '';
$locMapPhpSrc = file_get_contents($root . '/pages/location-map.php') ?: '';
check(
    'Hospital map destination pill offsets cleanly past zoom controls with responsive truncation',
    str_contains($locSvelteSrc, 'left: 56px;')
        && str_contains($locSvelteSrc, 'max-width: calc(100% - 68px);')
        && str_contains($locMapPhpSrc, 'left-[56px] max-w-[calc(100%-68px)]')
        && str_contains($locMapPhpSrc, 'id="reopen-route-label" class="min-w-0 truncate"')
);

// 15. Internal navigation, Back/Forward (popstate/bfcache), and same-host Referer auto-logout guards
$settingsHelperSrc = file_get_contents($root . '/api/config/settings_helper.php') ?: '';
check(
    'isSameHostInternalPortalReferer allows internal portal transitions and rejects empty/external referers',
    isSameHostInternalPortalReferer('https://example.com/sdn/pages/patient-dashboard.php', 'example.com') === true
        && isSameHostInternalPortalReferer('https://example.com/sdn/pages/patient-book-appointment.php?dept=Neurology', 'example.com:443') === true
        && isSameHostInternalPortalReferer('https://evil.example/sdn/pages/patient-dashboard.php', 'example.com') === false
        && isSameHostInternalPortalReferer('', 'example.com') === false
        && isSameHostInternalPortalReferer('https://example.com/sdn/index.php', 'example.com') === false
);
check(
    'session-guard.js & auto-logout.php guard popstate, activeElement, bfcache, and raced beacons',
    str_contains($sessGuardSrc, "addEventListener('popstate'")
        && str_contains($sessGuardSrc, 'document.activeElement')
        && str_contains($sessGuardSrc, 'isInternalNavButtonEl')
        && str_contains($sessGuardSrc, "sendLogoutBeacon('cancel')")
        && str_contains($sessGuardSrc, 'CLOSE_STORAGE_KEY')
        && str_contains($autoLogoutSrc, 'portal_page_loaded_at_')
        && str_contains($settingsHelperSrc, 'int $graceSeconds = 5')
);

// 16. Booking inquiry default (unchecked unless ?mode=inquiry) and always-enforced DPA consent modal
$bookJsFresh = file_get_contents($root . '/assets/js/book-appointment-v2.js') ?: '';
check(
    'Booking flow defaults Inquiry-only to unchecked unless ?mode=inquiry and always enforces DPA consent modal',
    str_contains($bookJsFresh, "new URLSearchParams(window.location.search).get('mode')")
        && str_contains($bookJsFresh, "inquiryOnlyCheckbox.checked = (initialModeParam === 'inquiry')")
        && !str_contains($bookJsFresh, 'd.inquiry_only')
        && !str_contains($bookJsFresh, 'd.privacyAccepted')
        && !str_contains($patientDashSrc, 'mode=inquiry')
        && str_contains($bookPageSrc, 'I Agree &amp; Proceed')
        && str_contains($bookPageSrc, 'I have read and understood the Data Privacy Notice and consent to the processing of my personal and health information.')
        && !str_contains($bookPageSrc, 'id="baDpaAckCheck" disabled')
        && !str_contains($bookPageSrc, 'id="inquiryOnlyCheckbox" name="inquiry_only" checked')
);

// 17. Hospital Schedule dynamic Back button (?from=home | ?from=portal + Referer fallback)
$heroInlineSrc   = file_get_contents($root . '/hero-inline.php') ?: '';
$footerInlineSrc = file_get_contents($root . '/footer-inline.php') ?: '';
$schedulesSrc    = file_get_contents($root . '/pages/schedules.php') ?: '';
check(
    'Hospital Schedule links pass ?from=home / ?from=portal and schedules.php resolves Back dynamically',
    str_contains($heroInlineSrc, '/sdn/pages/schedules.php?from=home')
        && str_contains($footerInlineSrc, '/sdn/pages/schedules.php?from=home')
        && substr_count($patientDashSrc, '/sdn/pages/schedules.php?from=portal') >= 2
        && str_contains($schedulesSrc, '<span>Back</span>')
        && !str_contains($schedulesSrc, 'Back<span class="btn-back-portal-ext"> to Portal</span>')
        && str_contains($schedulesSrc, "\$fromParam === 'portal'")
        && str_contains($schedulesSrc, "\$fromParam === 'home'")
        && isSameHostInternalPortalReferer('https://example.com/sdn/pages/schedules.php?from=portal', 'example.com') === true
);

// 18. Patient account verification overwrites stale patient session identically to patient-login.php
require_once $root . '/api/config/patient_remember.php';
$_SESSION = [
    'patient_logged_in'        => true,
    'patient_id'               => 'PT-2026-0001',
    'patient_db_id'            => 1,
    'patient_name'             => 'Alex B. Gallardo',
    'patient_email'            => 'alex@example.com',
    'patient_user_id'          => 10,
    'user_id'                  => 10,
    'pending_close_at_patient' => time() - 30,
    'stale_extra_key'          => 'must_be_wiped',
];
setPatientLoginSession([
    'id'         => 99,
    'patient_id' => 'PT-2026-0099',
    'full_name'  => 'Maria Clara Santos',
    'email'      => 'maria@example.com',
    'username'   => 'maria_santos',
], 990);
check(
    'setPatientLoginSession wipes stale previous patient session and binds new patient credentials',
    ($_SESSION['patient_logged_in'] ?? false) === true
        && ($_SESSION['patient_id'] ?? '') === 'PT-2026-0099'
        && ($_SESSION['patient_db_id'] ?? 0) === 99
        && ($_SESSION['patient_name'] ?? '') === 'Maria Clara Santos'
        && ($_SESSION['patient_email'] ?? '') === 'maria@example.com'
        && ($_SESSION['patient_username'] ?? '') === 'maria_santos'
        && ($_SESSION['patient_user_id'] ?? 0) === 990
        && ($_SESSION['user_id'] ?? 0) === 990
        && ($_SESSION['role'] ?? '') === 'patient'
        && !isset($_SESSION['stale_extra_key'], $_SESSION['pending_close_at_patient'])
);
$_SESSION = [];

$verifyOtpApiSrc  = file_get_contents($root . '/api/patient_verify_otp.php') ?: '';
$verifyOtpPageSrc = file_get_contents($root . '/pages/verify-otp.php') ?: '';
$ptRegisterApiSrc = file_get_contents($root . '/api/patient_register.php') ?: '';
$ptRememberSrc    = file_get_contents($root . '/api/config/patient_remember.php') ?: '';
check(
    'Verification & registration handlers clear stale patient session, regenerate ID, and sign into dashboard',
    str_contains($ptRememberSrc, 'session_regenerate_id(true)')
        && str_contains($verifyOtpApiSrc, "clearPortalSessionData(\$pdo, 'patient')")
        && strpos($verifyOtpApiSrc, 'completePatientLogin($pdo, $patient, $remember)') < strpos($verifyOtpApiSrc, "if (\$mode === 'verify_only')")
        && str_contains($ptRegisterApiSrc, "clearPortalSessionData(\$pdo, 'patient')")
        && str_contains($verifyOtpPageSrc, 'Proceed to Dashboard')
        && str_contains($verifyOtpPageSrc, 'clearStalePatientClientCache()')
        && strpos($verifyOtpPageSrc, 'config/db.php') < strpos($verifyOtpPageSrc, 'session_start(')
);

if (!empty($failed)) {
    fwrite(STDERR, "TESTS FAILED (" . count($failed) . " of " . ($passed + count($failed)) . "):\n");
    foreach ($failed as $f) {
        fwrite(STDERR, "  - {$f}\n");
    }
    exit(1);
}

echo "ALL TESTS PASSED ({$passed} assertions).\n";
exit(0);

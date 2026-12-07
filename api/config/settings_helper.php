<?php
declare(strict_types=1);

/**
 * api/config/settings_helper.php
 * Shared runtime reader & rule enforcer for LINGKOD System Settings.
 * Used by booking, registration, OTP auth, session timeout guards, footer/modals, and backups.
 */
require_once __DIR__ . '/session_token.php';

function defaultRuntimeSettings(): array {
    return [
        'hospital_name'                   => 'Mariveles Mental Wellness and General Hospital',
        'hospital_tagline'                => 'LINGKOD Outpatient Scheduling & Patient Portal',
        'contact_phone'                   => '(047) 935-4645',
        'emergency_hotline'               => '(047) 935-4138',
        'contact_email'                   => 'support@mmwgh.gov.ph',
        'hospital_address'                => 'P. Monroe St., Poblacion, Mariveles, Bataan',
        'clinic_hours'                    => [
            'monday'    => ['is_open' => true,  'open' => '08:00', 'close' => '17:00'],
            'tuesday'   => ['is_open' => true,  'open' => '08:00', 'close' => '17:00'],
            'wednesday' => ['is_open' => true,  'open' => '08:00', 'close' => '17:00'],
            'thursday'  => ['is_open' => true,  'open' => '08:00', 'close' => '17:00'],
            'friday'    => ['is_open' => true,  'open' => '08:00', 'close' => '17:00'],
            'saturday'  => ['is_open' => true,  'open' => '08:00', 'close' => '17:00'],
            'sunday'    => ['is_open' => false, 'open' => '08:00', 'close' => '12:00'],
        ],
        'hospital_holidays'               => [],
        'qr_code_expiry_hours'            => 48,
        'otp_provider'                    => 'smtp',
        'otp_api_url'                     => '',
        'otp_api_key'                     => '',
        'otp_sender_id'                   => 'LINGKOD',
        'otp_expiry_minutes'              => 10,
        'otp_max_attempts'                => 5,
        'username_min_length'             => 5,
        'username_max_length'             => 30,
        'username_pattern'                => 'alphanumeric_underscore',
        'username_prefix'                 => '',
        'session_timeout_minutes'         => 30,
        'patient_session_timeout_minutes' => 60,
        'auto_backup_enabled'             => false,
        'auto_backup_frequency'           => 'daily',
        'booking_status'                  => 1,
        'about_gallery_images'            => defaultAboutGalleryImages(),
        'email_confirm_enabled'           => true,
        'email_reminder_enabled'          => true,
        'email_inquiry_reply_enabled'     => true,
        'email_sender_name'               => 'MMWGH LINGKOD Outpatient Services',
        'email_reminder_lead_time'        => '24h',
        'email_template_subject'          => 'Appointment Reminder ({appointment_id}) — MMWGH LINGKOD',
        'email_template_body'             => "Hello {patient_name},\n\nThis is a reminder for your outpatient appointment ({appointment_id}) scheduled on {schedule_date}.\n\nDepartment: {department}\nAttending Physician: {doctor_name}\n\nPlease arrive 15 minutes early at Mariveles Mental Wellness and General Hospital with your QR slip and a valid ID.\n\nMMWGH LINGKOD Outpatient Services",
    ];
}

function defaultAboutGalleryImages(): array {
    return [
        ['id' => 'default-1', 'url' => '/sdn/public/assets/aboutpage_img',  'caption' => 'MMWGH Leadership & Community Address', 'is_default' => true],
        ['id' => 'default-2', 'url' => '/sdn/public/assets/aboutpage_img1', 'caption' => 'Hospital Officials & Guests',          'is_default' => true],
        ['id' => 'default-3', 'url' => '/sdn/public/assets/aboutpage_img2', 'caption' => 'MMWGH Awards & Recognition',           'is_default' => true],
        ['id' => 'default-4', 'url' => '/sdn/public/assets/aboutpage_img3', 'caption' => 'MMWGH Staff & Recognition Ceremony',   'is_default' => true],
        ['id' => 'default-5', 'url' => '/sdn/public/assets/aboutpage_img4', 'caption' => 'Hospital Activity Highlights',         'is_default' => true],
    ];
}

function getAboutGalleryImages(?PDO $pdo): array {
    $raw = getSettingValue($pdo, 'about_gallery_images', null);
    if (!is_array($raw) || count($raw) === 0) {
        return defaultAboutGalleryImages();
    }
    $clean = [];
    foreach ($raw as $idx => $item) {
        if (!is_array($item)) continue;
        $url = trim((string)($item['url'] ?? ''));
        if ($url === '') continue;
        $clean[] = [
            'id'         => trim((string)($item['id'] ?? ('img-' . $idx))) ?: ('img-' . $idx),
            'url'        => $url,
            'caption'    => trim((string)($item['caption'] ?? '')),
            'is_default' => !empty($item['is_default']),
            'created_at' => $item['created_at'] ?? null,
        ];
    }
    return count($clean) > 0 ? $clean : defaultAboutGalleryImages();
}

function runtimeSettingsCacheFile(): string {
    $drv = defined('DB_DRIVER') ? DB_DRIVER : 'mysql';
    $db  = defined('DB_NAME') ? DB_NAME : 'sdn';
    $hst = defined('DB_HOST') ? DB_HOST : 'localhost';
    return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR
        . 'sdn_runtime_settings_' . md5($drv . '|' . $hst . '|' . $db) . '.json';
}

function invalidateRuntimeSettingsCache(): void {
    @unlink(runtimeSettingsCacheFile());
}

function getRuntimeSettings(?PDO $pdo): array {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cacheFile = runtimeSettingsCacheFile();
    if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 30) {
        $raw = @file_get_contents($cacheFile);
        if ($raw !== false) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $cache = array_merge(defaultRuntimeSettings(), $decoded);
            }
        }
    }

    $settings = defaultRuntimeSettings();
    if (!$pdo) {
        return $settings;
    }

    try {
        try {
            $stmt = $pdo->query('SELECT setting_key, setting_value, value_type, updated_by FROM system_settings');
        } catch (Throwable $noUpdatedBy) {
            $stmt = $pdo->query('SELECT setting_key, setting_value, value_type FROM system_settings');
        }
        if ($stmt) {
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $key  = (string)$row['setting_key'];
                $val  = $row['setting_value'];
                $type = (string)($row['value_type'] ?? 'string');
                if ($val === null || $val === '') {
                    continue;
                }
                $parsed = match ($type) {
                    'integer'   => (int)$val,
                    'boolean'   => filter_var($val, FILTER_VALIDATE_BOOLEAN),
                    'json'      => json_decode((string)$val, true) ?: ($settings[$key] ?? []),
                    'encrypted' => (string)$val,
                    default     => (string)$val,
                };
                // Upgrade unedited legacy default seed where Saturday was closed (08:00-12:00)
                if (
                    $key === 'clinic_hours'
                    && array_key_exists('updated_by', $row)
                    && $row['updated_by'] === null
                    && is_array($parsed)
                    && is_array($parsed['saturday'] ?? null)
                    && empty($parsed['saturday']['is_open'])
                    && ($parsed['saturday']['open'] ?? '') === '08:00'
                    && ($parsed['saturday']['close'] ?? '') === '12:00'
                ) {
                    $parsed['saturday'] = ['is_open' => true, 'open' => '08:00', 'close' => '17:00'];
                    try {
                        $pdo->prepare("UPDATE system_settings SET setting_value = ? WHERE setting_key = 'clinic_hours' AND updated_by IS NULL")
                            ->execute([json_encode($parsed)]);
                    } catch (Throwable $ignoreUpgrade) {}
                }
                $settings[$key] = $parsed;
            }
        }
        @file_put_contents($cacheFile, json_encode($settings), LOCK_EX);
    } catch (Throwable $ignore) {
        // Fallback to defaults if table is not yet initialized
    }

    $cache = $settings;
    return $cache;
}

function getSettingValue(?PDO $pdo, string $key, mixed $default = null): mixed {
    $all = getRuntimeSettings($pdo);
    return array_key_exists($key, $all) ? $all[$key] : $default;
}

/** 1 = new bookings allowed. Missing or unreadable value stays open. */
function isBookingEnabled(?PDO $pdo): bool {
    return (int)getSettingValue($pdo, 'booking_status', 1) === 1;
}

function rejectIfBookingDisabled(?PDO $pdo): void {
    if (isBookingEnabled($pdo)) {
        return;
    }
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Booking is currently disabled.',
    ]);
    exit;
}

function normalizeDepartmentCode(string $rawDept): string {
    $d = strtolower(trim($rawDept));
    if (str_contains($d, 'neuro')) return 'neurology';
    if (str_contains($d, 'psych') || str_contains($d, 'opu')) return 'psychiatry';
    if (str_contains($d, 'general') || str_contains($d, 'medical')) return 'general';
    return $d;
}

function getDepartmentRule(?PDO $pdo, string $rawDept): ?array {
    if (!$pdo) return null;
    $code = normalizeDepartmentCode($rawDept);
    if ($code === '') return null;

    try {
        $stmt = $pdo->prepare('SELECT * FROM department_scheduling_rules WHERE department_code = ? LIMIT 1');
        $stmt->execute([$code]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $ignore) {
        return null;
    }
}

function getQrExpiryHours(?PDO $pdo, string $rawDept = ''): int {
    $defaultHours = max(1, (int)getSettingValue($pdo, 'qr_code_expiry_hours', 48));
    if ($rawDept !== '') {
        $rule = getDepartmentRule($pdo, $rawDept);
        if ($rule && !empty($rule['qr_expiry_hours_override'])) {
            return max(1, (int)$rule['qr_expiry_hours_override']);
        }
    }
    return $defaultHours;
}

/**
 * Enforce patient username rules configured in Admin Settings -> Authentication & OTP.
 * Returns null if valid, or a human-readable validation error message.
 */
function validatePatientUsername(?PDO $pdo, string $username): ?string {
    $s       = getRuntimeSettings($pdo);
    $minLen  = max(3, (int)($s['username_min_length'] ?? 5));
    $maxLen  = max($minLen, (int)($s['username_max_length'] ?? 30));
    $pattern = (string)($s['username_pattern'] ?? 'alphanumeric_dash');
    $prefix  = trim((string)($s['username_prefix'] ?? ''));

    $len = strlen($username);
    if ($len < $minLen || $len > $maxLen) {
        return "Username must be between {$minLen} and {$maxLen} characters.";
    }

    if ($pattern === 'patient_id_prefix') {
        $reqPrefix = $prefix !== '' ? $prefix : 'PT';
        if (!str_starts_with(strtolower($username), strtolower($reqPrefix))) {
            return "Username must start with the required prefix '{$reqPrefix}'.";
        }
    } elseif ($prefix !== '' && !str_starts_with(strtolower($username), strtolower($prefix))) {
        return "Username must start with the required prefix '{$prefix}'.";
    }

    $regex = match ($pattern) {
        'alphanumeric'            => '/^[A-Za-z0-9]+$/',
        'alphanumeric_underscore' => '/^[A-Za-z0-9._]+$/',
        default                   => '/^[A-Za-z0-9._-]+$/',
    };

    if (!preg_match($regex, $username)) {
        $label = match ($pattern) {
            'alphanumeric'            => 'letters and numbers only',
            'alphanumeric_underscore' => 'letters, numbers, dots (.), and underscores (_) only',
            default                   => 'letters, numbers, dots (.), underscores (_), and hyphens (-) only',
        };
        return "Username may contain {$label}.";
    }

    return null;
}

/**
 * Enforce General clinic hours & Department Scheduling Rules on online bookings.
 * Returns null if allowed, or an error message explaining why the booking is blocked.
 */
function validateBookingAgainstRules(?PDO $pdo, string $rawDept, string $appointmentDate, string $scheduledTime = '08:00:00'): ?string {
    if (!$pdo || $appointmentDate === '') {
        return null;
    }

    date_default_timezone_set('Asia/Manila');
    $s    = getRuntimeSettings($pdo);
    $rule = getDepartmentRule($pdo, $rawDept);

    if ($rule && empty($rule['is_active'])) {
        $name = $rule['display_name'] ?: ucfirst($rawDept);
        return "{$name} online booking is currently paused by the administrator.";
    }

    $ts = strtotime($appointmentDate);
    if ($ts === false) {
        return 'Please select a valid appointment date.';
    }

    // 1. Check configured hospital holidays / closed dates
    $holidays = is_array($s['hospital_holidays'] ?? null) ? $s['hospital_holidays'] : [];
    foreach ($holidays as $h) {
        if (is_array($h) && ($h['date'] ?? '') === $appointmentDate) {
            $label = trim((string)($h['label'] ?? 'Holiday'));
            return "Outpatient clinics are closed on {$appointmentDate} ({$label}). Please choose another date.";
        }
    }

    // 2. Check weekly outpatient clinic hours (open/closed days)
    $dayKey = strtolower(date('l', $ts));
    $hours  = is_array($s['clinic_hours'] ?? null) ? $s['clinic_hours'] : [];
    if (isset($hours[$dayKey]) && empty($hours[$dayKey]['is_open'])) {
        $dayLabel = ucfirst($dayKey);
        return "Outpatient clinics are closed on {$dayLabel}s. Please choose an open clinic day.";
    }

    // 2. Check advance / same-day booking & cutoff time
    $today   = date('Y-m-d');
    $maxDate = date('Y-m-d', strtotime('+1 year'));
    if ($appointmentDate < $today) {
        return 'Appointment date cannot be in the past.';
    }
    if ($appointmentDate > $maxDate) {
        return "Appointments cannot be scheduled more than 1 year in advance (latest: {$maxDate}).";
    }

    $allowSameDay = $rule ? !empty($rule['allow_same_day_booking']) : false;
    if ($appointmentDate === $today) {
        if (!$allowSameDay) {
            $nextDay = date('Y-m-d', strtotime('+1 day'));
            return "Same-day online booking is disabled for this department. Earliest available date: {$nextDay}.";
        }
        $cutoff = trim((string)($rule['booking_cutoff_time'] ?? '16:00'));
        if ($cutoff !== '' && date('H:i') > $cutoff) {
            return "Same-day booking cut-off ({$cutoff}) has passed for today. Please select the next open clinic day.";
        }
    }

    // 3. Enforce department daily / AM / PM capacity limits
    if ($rule) {
        $deptCode = $rule['department_code'];
        $deptLike = match ($deptCode) {
            'general'    => ['general', 'general medical'],
            'neurology'  => ['neurology'],
            'psychiatry' => ['psychiatry', 'opu psychiatry'],
            default      => [$deptCode],
        };
        $placeholders = implode(',', array_fill(0, count($deptLike), '?'));

        try {
            $hourExpr = (function_exists('dbIsPgsql') && dbIsPgsql())
                ? "EXTRACT(HOUR FROM COALESCE(scheduled_time, TIME '08:00:00'))"
                : "HOUR(COALESCE(scheduled_time, '08:00:00'))";
            $sql = "SELECT
                        COUNT(*) AS total_cnt,
                        SUM(CASE WHEN {$hourExpr} < 12 THEN 1 ELSE 0 END) AS am_cnt,
                        SUM(CASE WHEN {$hourExpr} >= 12 THEN 1 ELSE 0 END) AS pm_cnt
                    FROM patients
                    WHERE appointment_date = ?
                      AND COALESCE(inquiry_only, 0) = 0
                      AND LOWER(COALESCE(department, '')) IN ({$placeholders})
                      AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'rejected', 'cancelled_by_patient', 'no-show')";
            $stmt = $pdo->prepare($sql);
            $stmt->execute(array_merge([$appointmentDate], $deptLike));
            $counts = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total_cnt' => 0, 'am_cnt' => 0, 'pm_cnt' => 0];

            $dailyCap = (int)$rule['daily_capacity_limit'];
            if ($dailyCap > 0 && (int)$counts['total_cnt'] >= $dailyCap) {
                return "{$rule['display_name']} has reached its daily booking capacity ({$dailyCap}) for {$appointmentDate}. Please pick another date.";
            }

            $reqHour = (int)date('H', strtotime($scheduledTime ?: '08:00:00'));
            $isAm    = $reqHour < 12;
            $amCap   = $rule['am_slot_limit'] !== null ? (int)$rule['am_slot_limit'] : null;
            $pmCap   = $rule['pm_slot_limit'] !== null ? (int)$rule['pm_slot_limit'] : null;

            if ($isAm && $amCap !== null && (int)$counts['am_cnt'] >= $amCap) {
                return "{$rule['display_name']} morning (AM) slots are full ({$amCap}) for {$appointmentDate}. Try an afternoon slot or another date.";
            }
            if (!$isAm && $pmCap !== null && (int)$counts['pm_cnt'] >= $pmCap) {
                return "{$rule['display_name']} afternoon (PM) slots are full ({$pmCap}) for {$appointmentDate}. Try a morning slot or another date.";
            }
        } catch (Throwable $e) {
            error_log('[validateBookingAgainstRules] capacity check failed: ' . $e->getMessage());
        }
    }

    return null;
}

/**
 * Check idle timeout for PHP portal pages (admin/staff or patient).
 * Returns true if session expired and was cleared.
 */
function enforcePortalSessionTimeout(?PDO $pdo, string $portal = 'admin'): bool {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $key     = ($portal === 'patient') ? 'patient_session_timeout_minutes' : 'session_timeout_minutes';
    $default = ($portal === 'patient') ? 60 : 30;
    $minutes = max(5, (int)getSettingValue($pdo, $key, $default));
    $ttl     = $minutes * 60;

    $tsKey = ($portal === 'patient') ? 'patient_last_activity' : 'last_activity';
    if (isset($_SESSION[$tsKey]) && (time() - (int)$_SESSION[$tsKey] > $ttl)) {
        if ($portal === 'patient') {
            if (function_exists('clearLingkodSessionCookie')) {
                clearLingkodSessionCookie('patient');
            }
            unset(
                $_SESSION['patient_logged_in'],
                $_SESSION['patient_id'],
                $_SESSION['patient_db_id'],
                $_SESSION['patient_name'],
                $_SESSION['patient_email'],
                $_SESSION['patient_user_id'],
                $_SESSION['patient_profile_image'],
                $_SESSION['patient_last_activity']
            );
        } else {
            if (function_exists('clearLingkodSessionCookie')) {
                clearLingkodSessionCookie($portal === 'staff' ? 'staff' : 'admin');
            }
            session_unset();
            session_destroy();
        }
        return true;
    }
    $_SESSION[$tsKey] = time();
    return false;
}

/**
 * Pure check for whether a tab-close pending timestamp has exceeded the refresh grace window.
 */
function tabCloseGraceExpired(?int $pendingCloseAt, int $now, int $graceSeconds = 3): bool {
    if ($pendingCloseAt === null || $pendingCloseAt <= 0) {
        return false;
    }
    return ($now - $pendingCloseAt) > max(1, $graceSeconds);
}

/**
 * Clear a single portal's session data without clobbering concurrent sessions from another portal.
 */
function clearPortalSessionData(?PDO $pdo, string $portal = 'staff'): void {
    $p = strtolower(trim($portal));
    if (function_exists('clearLingkodSessionCookie')) {
        clearLingkodSessionCookie($p);
    }
    if ($p === 'patient') {
        unset(
            $_SESSION['patient_logged_in'],
            $_SESSION['patient_id'],
            $_SESSION['patient_db_id'],
            $_SESSION['patient_name'],
            $_SESSION['patient_email'],
            $_SESSION['patient_username'],
            $_SESSION['patient_user_id'],
            $_SESSION['patient_profile_image'],
            $_SESSION['patient_last_activity'],
            $_SESSION['pending_close_at_patient'],
            $_SESSION['pending_close_at'],
            $_SESSION['portal_page_loaded_at_patient']
        );
        if (empty($_SESSION['user'])) {
            unset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['user_role']);
        }
        $rememberFile = __DIR__ . '/patient_remember.php';
        if (is_file($rememberFile)) {
            require_once $rememberFile;
            if (function_exists('clearPatientRememberCookies')) {
                clearPatientRememberCookies($pdo, false);
            }
        }
        if (empty($_SESSION['user'])) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_unset();
                session_destroy();
            }
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
                setcookie(session_name(), '', [
                    'expires'  => time() - 3600,
                    'path'     => '/',
                    'secure'   => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
        return;
    }

    unset(
        $_SESSION['user'],
        $_SESSION['user_id'],
        $_SESSION['role'],
        $_SESSION['full_name'],
        $_SESSION['department'],
        $_SESSION['profile_image'],
        $_SESSION['last_activity'],
        $_SESSION['pending_close_at_staff'],
        $_SESSION['pending_close_at_admin'],
        $_SESSION['pending_close_at']
    );

    if (empty($_SESSION['patient_logged_in'])) {
        session_unset();
        session_destroy();
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}

/**
 * True when HTTP_REFERER comes from the same host and an internal portal page
 * (e.g. patient-dashboard.php <-> patient-book-appointment.php), so internal navigation
 * or Back/Forward transitions never expire a pending tab-close marker.
 */
function isSameHostInternalPortalReferer(?string $referer = null, ?string $host = null): bool {
    $ref  = trim((string)($referer ?? ($_SERVER['HTTP_REFERER'] ?? '')));
    $curr = strtolower(trim((string)($host ?? ($_SERVER['HTTP_HOST'] ?? ''))));
    if ($ref === '' || $curr === '') {
        return false;
    }
    $parts = @parse_url($ref);
    if (!is_array($parts) || empty($parts['host'])) {
        return false;
    }
    $refHost = strtolower((string)$parts['host']);
    $currHost = strtolower((string)preg_replace('/:\d+$/', '', $curr));
    if ($refHost !== $currHost) {
        return false;
    }
    $path = strtolower((string)($parts['path'] ?? ''));
    return (bool)preg_match('#/(patient-dashboard|patient-book-appointment|schedules|verify-otp|staff-dashboard|admin-dashboard)\.php$#', $path);
}

/**
 * Evaluate tab-close beacon grace window on page load.
 * - Same-host internal portal navigation or arrival within $graceSeconds (5s) clears pending_close_at and stays logged in.
 * - Arriving after $graceSeconds without an internal portal Referer (genuine tab close & reopen) clears the portal session.
 */
function enforceTabCloseGraceWindow(?PDO $pdo, string $portal = 'staff', int $graceSeconds = 15): bool {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $p = in_array(strtolower($portal), ['patient', 'staff', 'admin'], true) ? strtolower($portal) : 'staff';
    $key = 'pending_close_at_' . $p;
    $pendingAt = isset($_SESSION[$key]) ? (int)$_SESSION[$key] : (isset($_SESSION['pending_close_at']) ? (int)$_SESSION['pending_close_at'] : null);

    if ($pendingAt === null || $pendingAt <= 0) {
        $_SESSION['portal_page_loaded_at_' . $p] = time();
        return false;
    }

    if (isSameHostInternalPortalReferer() || !tabCloseGraceExpired($pendingAt, time(), $graceSeconds)) {
        unset($_SESSION[$key], $_SESSION['pending_close_at']);
        $_SESSION['portal_page_loaded_at_' . $p] = time();
        return false;
    }

    clearPortalSessionData($pdo, $p);
    return true;
}

function bookingFormatPeriod(?string $preferredSlot, ?string $scheduledTime): string {
    $slot = trim((string)$preferredSlot);
    if ($slot !== '') {
        return stripos($slot, 'afternoon') !== false ? 'Afternoon' : 'Morning';
    }
    $time = trim((string)$scheduledTime) ?: '08:00:00';
    $hour = (int)date('H', strtotime($time));
    return ($hour < 12) ? 'Morning' : 'Afternoon';
}

function bookingFormatStatusLabel(?string $status): string {
    $s = strtolower(trim((string)$status));
    if (in_array($s, ['', 'pending', 'for_approval', 'for approval', 'for_processing'], true)) {
        return 'For Approval';
    }
    if (in_array($s, ['approved', 'confirmed'], true)) {
        return 'Approved';
    }
    if (in_array($s, ['completed', 'attended'], true)) {
        return 'Completed';
    }
    return ucwords(str_replace('_', ' ', $s));
}

function bookingNextEligibleDateLabel(string $isoDate): string {
    $ts = strtotime($isoDate . ' +1 day');
    if ($ts === false) {
        return 'the next open day';
    }
    if ((int)date('w', $ts) === 0) {
        $ts = strtotime('+1 day', $ts);
    }
    return date('M j, Y', $ts);
}

function buildSelfBookingIdentityWhere($userId, string $patientId, string $email): array {
    $clauses = [];
    $params  = [];
    if ($userId !== null && $userId !== '') {
        $clauses[] = 'user_id = ?';
        $params[]  = $userId;
    }
    $pid = trim($patientId);
    if ($pid !== '') {
        $clauses[] = 'patient_id = ?';
        $params[]  = $pid;
    }
    $em = trim(strtolower($email));
    if ($em !== '') {
        $clauses[] = 'LOWER(TRIM(email)) = LOWER(TRIM(?))';
        $params[]  = $em;
    }
    return [$clauses, $params];
}

/**
 * Return a conflict error message if the patient already has any active or for_approval
 * self-booking (Patient (Me)) on $appointmentDate, regardless of department or time block.
 * Other Patient rows are never considered here.
 */
function findSelfBookingSameDateConflict(PDO $pdo, $userId, string $patientId, string $email, string $appointmentDate, ?int $excludeRecordId = null): ?string {
    $appointmentDate = trim($appointmentDate);
    if ($appointmentDate === '') {
        return null;
    }
    [$clauses, $params] = buildSelfBookingIdentityWhere($userId, $patientId, $email);
    if (empty($clauses)) {
        return null;
    }

    $idSql = implode(' OR ', $clauses);
    $excludeSql = '';
    if ($excludeRecordId !== null && $excludeRecordId > 0) {
        $excludeSql = ' AND id <> ?';
        $params[] = $excludeRecordId;
    }
    $params[] = $appointmentDate;

    $stmt = $pdo->prepare("
        SELECT id, department, scheduled_time, preferred_time_slot, status
        FROM patients
        WHERE ({$idSql}){$excludeSql}
          AND appointment_date = ?
          AND COALESCE(inquiry_only, 0) = 0
          AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
          AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'canceled', 'rejected', 'declined', 'cancelled_by_patient', 'no-show', 'no_show', 'missed', 'transferred')
        LIMIT 1
    ");
    $stmt->execute($params);
    $eb = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$eb) {
        return null;
    }

    $ebDept    = trim((string)($eb['department'] ?? '')) ?: 'clinic';
    $ebPeriod  = bookingFormatPeriod($eb['preferred_time_slot'] ?? null, $eb['scheduled_time'] ?? null);
    $ebStatus  = bookingFormatStatusLabel($eb['status'] ?? '');
    $dateTs    = strtotime($appointmentDate);
    $dateLabel = $dateTs !== false ? date('M j, Y', $dateTs) : $appointmentDate;
    $nextLabel = bookingNextEligibleDateLabel($appointmentDate);

    return "You already have a {$ebDept} appointment on {$dateLabel} ({$ebPeriod} — {$ebStatus}). You cannot book another appointment for yourself on the same date, including a different time block. You can book again starting {$nextLabel} (at least 1 day after), or select Other Patient to book for someone else.";
}

/**
 * Return upcoming/today active (including for_approval) self-booked dates keyed by YYYY-MM-DD.
 */
function getActiveSelfBookedDates(PDO $pdo, $userId, string $patientId, string $email): array {
    [$clauses, $params] = buildSelfBookingIdentityWhere($userId, $patientId, $email);
    if (empty($clauses)) {
        return [];
    }

    $idSql = implode(' OR ', $clauses);
    $today = date('Y-m-d');
    $params[] = $today;

    $stmt = $pdo->prepare("
        SELECT appointment_date, department, scheduled_time, preferred_time_slot, status
        FROM patients
        WHERE ({$idSql})
          AND appointment_date >= ?
          AND COALESCE(inquiry_only, 0) = 0
          AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent')
          AND LOWER(COALESCE(status, '')) NOT IN ('cancelled', 'canceled', 'rejected', 'declined', 'cancelled_by_patient', 'no-show', 'no_show', 'missed', 'transferred')
        ORDER BY appointment_date ASC, id ASC
    ");
    $stmt->execute($params);

    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $d = substr(trim((string)($row['appointment_date'] ?? '')), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || isset($map[$d])) {
            continue;
        }
        $map[$d] = [
            'department' => trim((string)($row['department'] ?? '')) ?: 'Clinic',
            'period'     => bookingFormatPeriod($row['preferred_time_slot'] ?? null, $row['scheduled_time'] ?? null),
            'status'     => bookingFormatStatusLabel($row['status'] ?? ''),
        ];
    }
    return $map;
}

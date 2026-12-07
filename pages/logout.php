<?php
require_once __DIR__ . '/../api/config/db.php';
require_once __DIR__ . '/../api/config/session_token.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$portal = strtolower(trim((string)($_GET['portal'] ?? '')));
$referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
$sessionRole = strtolower(trim((string)($_SESSION['role'] ?? '')));

$isPatientPortal = ($portal === 'patient')
    || (
        $portal === ''
        && !in_array($sessionRole, ['admin', 'staff', 'doctor', 'nurse'], true)
        && !empty($_SESSION['patient_logged_in'])
        && str_contains($referer, 'patient-')
    );

$hasStaffOrAdmin = !empty($_SESSION['user'])
    && in_array($sessionRole, ['admin', 'superadmin', 'staff', 'doctor', 'nurse'], true);
$hasPatient = !empty($_SESSION['patient_logged_in']);

if ($isPatientPortal && $hasStaffOrAdmin) {
    clearLingkodSessionCookie('patient');
    // Only clear patient session keys so an active staff/admin tab stays authenticated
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
} elseif (!$isPatientPortal && $hasPatient) {
    clearLingkodSessionCookie($sessionRole === 'staff' ? 'staff' : 'admin');
    // Only clear staff/admin session keys so an active patient tab stays authenticated
    unset(
        $_SESSION['user'],
        $_SESSION['username'],
        $_SESSION['full_name'],
        $_SESSION['role'],
        $_SESSION['department'],
        $_SESSION['profile_image'],
        $_SESSION['staff_auth'],
        $_SESSION['last_activity'],
        $_SESSION['csrf_token']
    );
    if (!empty($_SESSION['patient_user_id'])) {
        $_SESSION['user_id'] = $_SESSION['patient_user_id'];
    } else {
        unset($_SESSION['user_id']);
    }
} else {
    clearLingkodSessionCookie();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

if ($isPatientPortal) {
    header('Location: /sdn/pages/patient-login.php');
} else {
    header('Location: /sdn/pages/portal@admin$staff_2026.php?logout=1');
}
exit;

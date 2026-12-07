<?php
declare(strict_types=1);

/**
 * api/auto-logout.php
 * Lightweight beacon endpoint called on tab close (pagehide / beforeunload) or inactivity timeout.
 *
 * - mode=close (default): Marks $_SESSION["pending_close_at_{portal}"] = time() so a quick page
 *   refresh (<= 3s) stays logged in while closing the tab and reopening later terminates the session.
 * - mode=timeout: Immediately clears that portal's session on idle timeout.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/settings_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$rawBody = file_get_contents('php://input');
$parsed  = [];
if (is_string($rawBody) && $rawBody !== '') {
    $json = json_decode($rawBody, true);
    if (is_array($json)) {
        $parsed = $json;
    } else {
        parse_str($rawBody, $parsed);
    }
}

$action = strtolower(trim((string)($_POST['action'] ?? $parsed['action'] ?? $_GET['action'] ?? '')));
$portal = strtolower(trim((string)($_POST['portal'] ?? $parsed['portal'] ?? $_GET['portal'] ?? '')));
$mode   = strtolower(trim((string)($_POST['mode'] ?? $parsed['mode'] ?? $_GET['mode'] ?? 'close')));
$pageTs = (int)($_POST['page_ts'] ?? $parsed['page_ts'] ?? $_GET['page_ts'] ?? 0);

if (!in_array($portal, ['patient', 'staff', 'admin'], true)) {
    if (!empty($_SESSION['patient_logged_in'])) {
        $portal = 'patient';
    } elseif (!empty($_SESSION['user']) && strtolower((string)($_SESSION['role'] ?? '')) === 'admin') {
        $portal = 'admin';
    } elseif (!empty($_SESSION['user'])) {
        $portal = 'staff';
    }
}

$isPortalActive = match ($portal) {
    'patient' => !empty($_SESSION['patient_logged_in']) || !empty($_SESSION['patient_id']),
    'admin'   => !empty($_SESSION['user']) && strtolower((string)($_SESSION['role'] ?? '')) === 'admin',
    'staff'   => !empty($_SESSION['user']) && strtolower((string)($_SESSION['role'] ?? '')) === 'staff',
    default   => false,
};

if ($mode === 'timeout' || $mode === 'immediate') {
    clearPortalSessionData($pdo ?? null, $portal !== '' ? $portal : 'staff');
    if (function_exists('clearLingkodSessionCookie')) {
        clearLingkodSessionCookie($portal !== '' ? $portal : null);
    }
} elseif ($isPortalActive) {
    if ($mode === 'cancel') {
        unset($_SESSION['pending_close_at_' . $portal], $_SESSION['pending_close_at']);
        $_SESSION['portal_page_loaded_at_' . $portal] = time();
    } else {
        // Record tab-close timestamp so reloads in the same tab survive while genuine tab close expires
        if ($portal === 'patient') {
            $_SESSION['pending_close_at_patient'] = time();
        } else {
            $lastLoadedAt = (int)($_SESSION['portal_page_loaded_at_' . $portal] ?? 0);
            if ($pageTs <= 0 || $lastLoadedAt <= $pageTs) {
                $_SESSION['pending_close_at_' . $portal] = time();
            }
        }
    }
}

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

http_response_code(204);
exit;

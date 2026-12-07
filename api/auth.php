<?php
/**
 * api/auth.php
 *
 * GET  ?action=check   → returns current session info
 * GET  ?action=logout  → destroys session
 * POST {action, username, password} → attempts login
 * 
 * NEW: Tracks login/logout in login_history table
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/session_token.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/cors.php';

$method = $_SERVER['REQUEST_METHOD'];
$parsedBody = $method === 'POST' ? getBody() : [];
$action = $_GET['action'] ?? ($parsedBody['action'] ?? '');
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

// ── CHECK SESSION ────────────────────────────────────────────────────────────
if ($action === 'check') {
    if (empty($_SESSION['user'])) {
        restoreSessionFromSignedCookie($pdo ?? null, 'staff_or_admin');
    }
    if (!empty($_SESSION['user'])) {
        $_SESSION['last_activity'] = time();
        respondOk([
            'loggedIn'   => true, 
            'role'       => $_SESSION['role'], 
            'user'       => $_SESSION['user'],
            'csrf_token' => getCsrfToken()
        ]);
    }
    respondOk(['loggedIn' => false]);
}

// ── LOGOUT ───────────────────────────────────────────────────────────────────
if ($action === 'logout') {
    $user = $_SESSION['user'] ?? 'Unknown';
    
    // Log logout to system_logs
    addLog($pdo, 'info', 'System Logout', $user, "$user logged out.");
    
    // Update login_history to record logout (cross-dialect: PostgreSQL forbids ORDER BY/LIMIT on UPDATE)
    try {
        $lastStmt = $pdo->prepare(
            "SELECT id FROM login_history WHERE username = ? AND logout_time IS NULL ORDER BY login_time DESC LIMIT 1"
        );
        $lastStmt->execute([$user]);
        $lastId = $lastStmt->fetchColumn();
        if ($lastId) {
            $pdo->prepare("UPDATE login_history SET logout_time = CURRENT_TIMESTAMP, status = 'expired' WHERE id = ?")
                ->execute([$lastId]);
        }
    } catch (Throwable $e) {
        error_log('[auth.php logout] login_history update failed: ' . $e->getMessage());
    }
    
    // Destroy session completely and expire signed fallback cookie
    clearLingkodSessionCookie();
    session_unset();
    session_destroy();
    
    // Send cache prevention headers
    header('Cache-Control: no-cache, no-store, must-revalidate, private');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    respondOk(['message' => 'Logged out.']);
}

// ── CHANGE PASSWORD (AUTHENTICATED ADMIN OR STAFF) ───────────────────────────
if ($method === 'POST' && $action === 'change_password') {
    requireAuth();
    requireCsrfToken($parsedBody);

    $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
    if (!in_array($role, ['admin', 'superadmin', 'staff'], true)) {
        respondErr('Access denied. Staff or Administrator privileges required.', 403);
    }

    $currentPass = (string)($parsedBody['current_password'] ?? '');
    $newPass     = (string)($parsedBody['new_password'] ?? '');
    $confirmPass = (string)($parsedBody['confirm_password'] ?? '');

    if ($currentPass === '' || $newPass === '' || $confirmPass === '') {
        respondErr('Please fill in all password fields.', 422);
    }
    $isStrongPass = strlen($newPass) >= 8
        && preg_match('/[A-Z]/', $newPass)
        && preg_match('/[a-z]/', $newPass)
        && preg_match('/[0-9]/', $newPass)
        && preg_match('/[^A-Za-z0-9]/', $newPass);
    if (!$isStrongPass) {
        respondErr('Password must be at least 8 characters and include an uppercase letter, lowercase letter, number, and symbol.', 422);
    }
    if ($newPass !== $confirmPass) {
        respondErr('New password and confirmation do not match.', 422);
    }

    $username = trim((string)($_SESSION['user'] ?? ''));
    $sessionUserId = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $userRow = null;
    if ($sessionUserId > 0 && $username !== '') {
        $stmt = $pdo->prepare("SELECT id, username, role, password FROM users WHERE id = ? AND LOWER(username) = LOWER(?) LIMIT 1");
        $stmt->execute([$sessionUserId, $username]);
        $userRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$userRow && $username !== '') {
        $stmt = $pdo->prepare("SELECT id, username, role, password FROM users WHERE LOWER(username) = LOWER(?) ORDER BY id ASC LIMIT 1");
        $stmt->execute([$username]);
        $userRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$userRow && $sessionUserId > 0) {
        $stmt = $pdo->prepare("SELECT id, username, role, password FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$sessionUserId]);
        $userRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $storedHash = (string)($userRow['password'] ?? '');
    $isHashed = $storedHash !== '' && password_get_info($storedHash)['algo'] !== null;
    $currentOk = $userRow && (
        $isHashed
            ? password_verify($currentPass, $storedHash)
            : ($storedHash !== '' && (hash_equals($storedHash, $currentPass) || hash_equals($storedHash, md5($currentPass))))
    );
    if (!$currentOk) {
        respondErr('Current password is incorrect.', 422);
    }
    $sameAsOld = $isHashed
        ? password_verify($newPass, $storedHash)
        : hash_equals($storedHash, $newPass);
    if ($sameAsOld) {
        respondErr('New password must be different from your current password.', 422);
    }

    $hashed = password_hash($newPass, PASSWORD_BCRYPT);
    $targetId = (int)$userRow['id'];
    $targetUsername = (string)($userRow['username'] ?? $username);
    $targetRole = strtolower(trim((string)($userRow['role'] ?? $role)));

    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare("UPDATE users SET password = ? WHERE id = ? OR (LOWER(username) = LOWER(?) AND LOWER(role) = LOWER(?))");
        $upd->execute([$hashed, $targetId, $targetUsername, $targetRole]);

        // Confirm the new hash persisted and the previous password is no longer accepted
        $verifyStmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $verifyStmt->execute([$targetId]);
        $persistedHash = (string)($verifyStmt->fetchColumn() ?: '');
        if ($persistedHash === '' || !password_verify($newPass, $persistedHash) || password_verify($currentPass, $persistedHash)) {
            $pdo->rollBack();
            respondErr('Could not confirm password update. Please try again.', 500);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[auth.php change_password] DB update failed: ' . $e->getMessage());
        respondErr('Could not update password. Please try again.', 500);
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $targetId;
    $_SESSION['user'] = $targetUsername;
    $_SESSION['last_activity'] = time();
    $roleLabel = in_array($role, ['admin', 'superadmin'], true) ? 'Administrator' : 'Medical Staff';
    addLog($pdo, 'info', "{$roleLabel} Password Changed", $targetUsername, "{$roleLabel} '{$targetUsername}' updated their account password.");
    $freshCsrf = getCsrfToken();
    session_write_close();
    respondOk(['message' => 'Password updated successfully.', 'csrf_token' => $freshCsrf]);
}

// ── LOGIN ────────────────────────────────────────────────────────────────────
if ($method === 'POST') {
    $body     = $parsedBody;
    $username = trim($body['username'] ?? '');
    $password = $body['password'] ?? '';

    if ($username === '' || $password === '') {
        respondErr('Username and password are required.');
    }

    // Rate limiting: check failed attempts in the last 15 minutes
    try {
        $since15m = dbNowSubInterval(15, 'MINUTE');
        $rateStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_history 
             WHERE (ip_address = ? OR username = ?) 
               AND status = 'failed' 
               AND login_time > {$since15m}"
        );
        $rateStmt->execute([$ip, $username]);
        $recentFailed = (int) $rateStmt->fetchColumn();

        if ($recentFailed >= 5) {
            addLog($pdo, 'warning', 'Rate Limit Triggered', $username,
                   "Too many failed login attempts from IP $ip for user '$username'.");
            respondErr('Too many failed login attempts. Please wait 15 minutes before trying again.', 429);
        }
    } catch (Exception $e) {
        // If table query fails, continue gracefully
    }

    $stmt = $pdo->prepare("SELECT id, username, password, role, status, full_name, department, profile_image FROM users WHERE LOWER(username) = LOWER(?) ORDER BY id ASC LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, (string)$user['password'])) {
        
        // Check if account is active
        if ($user['status'] === 'inactive') {
            // Log failed attempt for inactive account
            logLogin($pdo, $user['id'], $username, $user['role'], $ip, 'failed');
            addLog($pdo, 'warning', 'Login Attempt - Inactive Account', $username,
                   "$username attempted login but account is inactive (IP: $ip).");
            respondErr('This account has been deactivated.', 401);
        }
        
        // Log successful login
        logLogin($pdo, $user['id'], $username, $user['role'], $ip, 'success');
        
        // Regenerate session ID to prevent fixation
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['department'] = $user['department'];
        $_SESSION['profile_image'] = $user['profile_image'] ?? null;
        $_SESSION['portal_fresh_login'] = true;
        $_SESSION['last_activity'] = time();

        issueLingkodSessionCookie([
            'user_id'  => (int)$user['id'],
            'role'     => (string)$user['role'],
            'username' => (string)$user['username'],
        ]);

        // Update user's last_login and login_count
        $updateStmt = $pdo->prepare(
            "UPDATE users SET last_login = NOW(), login_count = login_count + 1 WHERE id = ?"
        );
        $updateStmt->execute([$user['id']]);

        addLog($pdo, 'info', 'System Login', $user['username'],
               "{$user['username']} successfully logged into the portal from $ip.");

        respondOk([
            'role'       => $user['role'],
            'csrf_token' => getCsrfToken()
        ]);
    }

    // Log failed login attempt
    logLogin($pdo, null, $username, 'staff', $ip, 'failed');
    
    addLog($pdo, 'warning', 'Failed Login Attempt', 'Unknown',
           "Unrecognized credentials submitted for user '$username' from $ip.");

    respondErr('Invalid username or password.', 401);
}

// ── HELPER FUNCTION: Log login to login_history ────────────────────────────
function logLogin($pdo, $userId, $username, $role, $ipAddress, $status) {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO login_history (user_id, username, role, login_time, ip_address, status)
             VALUES (?, ?, ?, NOW(), ?, ?)"
        );
        $stmt->execute([$userId, $username, $role, $ipAddress, $status]);
    } catch (Exception $e) {
        // Silently fail - don't interrupt login process
        error_log("Login history error: " . $e->getMessage());
    }
}

respondErr('Bad request.', 400);

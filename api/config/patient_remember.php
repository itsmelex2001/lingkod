<?php
/**
 * api/config/patient_remember.php
 * Persistent "Remember me" token helpers for the Patient Portal.
 */

require_once __DIR__ . '/session_token.php';

const LINGKOD_REMEMBER_COOKIE = 'lingkod_patient_remember';
const LINGKOD_REMEMBER_EMAIL_COOKIE = 'lingkod_remember_email';
const LINGKOD_REMEMBER_TTL = 2592000; // 30 days

function ensurePatientRememberTable(PDO $pdo): void {
    if (function_exists('dbIsPgsql') && dbIsPgsql()) return;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS patient_remember_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            patient_db_id INT NOT NULL,
            selector VARCHAR(32) NOT NULL,
            token_hash VARCHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_selector (selector),
            INDEX idx_patient_db_id (patient_db_id),
            INDEX idx_expires_at (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

function setPatientRememberCookie(string $name, string $value, int $expires, bool $httpOnly): void {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie($name, $value, [
        'expires'  => $expires,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => $httpOnly,
        'samesite' => 'Lax',
    ]);
}

function setPatientLoginSession(array $patient, ?int $userId = null): void {
    $hasStaffOrAdmin = !empty($_SESSION['user'])
        && in_array(strtolower(trim((string)($_SESSION['role'] ?? ''))), ['admin', 'superadmin', 'staff'], true);

    if (!$hasStaffOrAdmin) {
        $_SESSION = [];
    } else {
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
            $_SESSION['pending_otp_patient_id'],
            $_SESSION['pending_otp_remember'],
            $_SESSION['pending_otp_sent_at'],
            $_SESSION['pending_otp_expires_at'],
            $_SESSION['pending_otp_mode']
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE && PHP_SAPI !== 'cli' && !headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['patient_logged_in']              = true;
    $_SESSION['patient_id']                     = $patient['patient_id'];
    $_SESSION['patient_db_id']                  = (int)$patient['id'];
    $_SESSION['patient_name']                   = $patient['full_name'];
    $_SESSION['patient_email']                  = $patient['email'];
    $_SESSION['patient_username']               = (string)($patient['username'] ?? '');
    $_SESSION['patient_last_activity']          = time();
    $_SESSION['portal_page_loaded_at_patient']  = time();
    $_SESSION['patient_fresh_login']            = true;
    if ($userId !== null) {
        $_SESSION['patient_user_id'] = $userId;
        if (!$hasStaffOrAdmin) {
            $_SESSION['user_id'] = $userId;
        }
    }
    $_SESSION['user_role']                      = 'patient';
    if (!$hasStaffOrAdmin) {
        $_SESSION['role']                       = 'patient';
    }
    if (function_exists('issueLingkodSessionCookie')) {
        issueLingkodSessionCookie([
            'user_id'       => $userId ?? 0,
            'role'          => 'patient',
            'username'      => (string)($patient['username'] ?? $patient['patient_id'] ?? $patient['email'] ?? ''),
            'patient_db_id' => (int)($patient['id'] ?? 0),
            'patient_id'    => (string)($patient['patient_id'] ?? ''),
            'email'         => (string)($patient['email'] ?? ''),
        ]);
    }
}

function issuePatientRememberCookies(PDO $pdo, array $patient): void {
    ensurePatientRememberTable($pdo);
    $selector  = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $validator);
    $expiresAt = date('Y-m-d H:i:s', time() + LINGKOD_REMEMBER_TTL);

    $stmt = $pdo->prepare("
        INSERT INTO patient_remember_tokens (patient_db_id, selector, token_hash, expires_at)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([(int)$patient['id'], $selector, $tokenHash, $expiresAt]);

    $exp = time() + LINGKOD_REMEMBER_TTL;
    setPatientRememberCookie(LINGKOD_REMEMBER_COOKIE, $selector . ':' . $validator, $exp, true);
    setPatientRememberCookie(LINGKOD_REMEMBER_EMAIL_COOKIE, (string)($patient['email'] ?? ''), $exp, false);
}

function clearPatientRememberCookies(?PDO $pdo = null, bool $clearEmail = false): void {
    $cookieVal = $_COOKIE[LINGKOD_REMEMBER_COOKIE] ?? '';
    if ($pdo && is_string($cookieVal) && str_contains($cookieVal, ':')) {
        [$selector] = explode(':', $cookieVal, 2);
        if ($selector !== '') {
            try {
                ensurePatientRememberTable($pdo);
                $pdo->prepare("DELETE FROM patient_remember_tokens WHERE selector = ?")->execute([$selector]);
            } catch (Throwable $e) {}
        }
    }
    setPatientRememberCookie(LINGKOD_REMEMBER_COOKIE, '', time() - 3600, true);
    unset($_COOKIE[LINGKOD_REMEMBER_COOKIE]);

    if ($clearEmail) {
        setPatientRememberCookie(LINGKOD_REMEMBER_EMAIL_COOKIE, '', time() - 3600, false);
        unset($_COOKIE[LINGKOD_REMEMBER_EMAIL_COOKIE]);
    }
}

function tryAutoLoginPatientFromCookie(PDO $pdo): bool {
    if (!empty($_SESSION['patient_logged_in']) && (!empty($_SESSION['patient_id']) || !empty($_SESSION['patient_email']))) {
        return true;
    }
    $cookieVal = $_COOKIE[LINGKOD_REMEMBER_COOKIE] ?? '';
    if (!is_string($cookieVal) || !str_contains($cookieVal, ':')) {
        return false;
    }
    [$selector, $validator] = explode(':', $cookieVal, 2);
    if ($selector === '' || $validator === '') {
        clearPatientRememberCookies(null, false);
        return false;
    }

    try {
        require_once __DIR__ . '/patient_otp.php';
        ensurePatientOtpColumns($pdo);
        ensurePatientRememberTable($pdo);
        $stmt = $pdo->prepare("
            SELECT t.id AS token_id, t.token_hash, t.expires_at,
                   p.id, p.patient_id, p.full_name, p.email, p.user_id, p.is_verified, p.status,
                   COALESCE(p.account_status, 'active') AS account_status
            FROM patient_remember_tokens t
            INNER JOIN patients p ON p.id = t.patient_db_id
            WHERE t.selector = ?
            LIMIT 1
        ");
        $stmt->execute([$selector]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || strtotime($row['expires_at']) <= time()) {
            clearPatientRememberCookies($pdo, false);
            return false;
        }
        if (!hash_equals($row['token_hash'], hash('sha256', $validator))) {
            clearPatientRememberCookies($pdo, false);
            return false;
        }
        if (isset($row['is_verified']) && (int)$row['is_verified'] !== 1) {
            clearPatientRememberCookies($pdo, false);
            return false;
        }
        if (strtolower((string)($row['account_status'] ?? 'active')) === 'suspended') {
            clearPatientRememberCookies($pdo, false);
            return false;
        }

        // Keep validator stable to avoid concurrent reload race invalidations; extend expiry when under 15 days left
        $remainingSec = strtotime($row['expires_at']) - time();
        if ($remainingSec < (int)(LINGKOD_REMEMBER_TTL / 2)) {
            $newExpiresAt = date('Y-m-d H:i:s', time() + LINGKOD_REMEMBER_TTL);
            $pdo->prepare("UPDATE patient_remember_tokens SET expires_at = ? WHERE id = ?")
                ->execute([$newExpiresAt, (int)$row['token_id']]);
            $exp = time() + LINGKOD_REMEMBER_TTL;
            setPatientRememberCookie(LINGKOD_REMEMBER_COOKIE, $selector . ':' . $validator, $exp, true);
            setPatientRememberCookie(LINGKOD_REMEMBER_EMAIL_COOKIE, (string)($row['email'] ?? ''), $exp, false);
        }

        $userId = !empty($row['user_id']) ? (int)$row['user_id'] : null;
        if ($userId) {
            try {
                $uCols = function_exists('dbTableColumns') ? dbTableColumns($pdo, 'users') : [];
                $hasCol = in_array('account_patient_id', $uCols, true);
                if ($hasCol) {
                    $apStmt = $pdo->prepare("SELECT account_patient_id FROM users WHERE id = ? LIMIT 1");
                    $apStmt->execute([$userId]);
                    $acctPid = trim((string)($apStmt->fetchColumn() ?: ''));
                    if ($acctPid !== '') {
                        $row['patient_id'] = $acctPid;
                    }
                }
            } catch (Throwable $ignoreAcct) {}
        }
        setPatientLoginSession($row, $userId);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}


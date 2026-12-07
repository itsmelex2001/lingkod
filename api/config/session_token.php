<?php
declare(strict_types=1);

/**
 * api/config/session_token.php
 * Stateless HMAC-SHA256 signed session fallback cookie (`lingkod_session_token`)
 * so active Patient, Staff, and Admin sessions transparently re-hydrate from the
 * database when Vercel serverless containers recycle or a new deployment wipes /tmp.
 */

if (!defined('LINGKOD_SESSION_COOKIE')) {
    define('LINGKOD_SESSION_COOKIE', 'lingkod_session_token');
}
if (!defined('LINGKOD_SESSION_TOKEN_TTL')) {
    define('LINGKOD_SESSION_TOKEN_TTL', 43200); // 12 hours
}

function lingkodSessionIsHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
}

/**
 * Derive a deterministic app signing secret stable across Vercel deployments and container recycles.
 */
function lingkodSessionSecret(): string
{
    foreach (['LINGKOD_SESSION_SECRET', 'SESSION_SECRET', 'APP_KEY'] as $envKey) {
        $val = function_exists('envValue') ? envValue($envKey, '') : (string)(getenv($envKey) ?: ($_ENV[$envKey] ?? ''));
        $val = trim((string)$val);
        if ($val !== '' && !str_contains($val, '<') && !str_contains($val, '>')) {
            return hash('sha256', 'lingkod-session-key:' . $val, true);
        }
    }

    // Deterministic fallback derived from stable deployment DB configuration
    $dbUrl  = function_exists('envValue') ? (string)(envValue('DATABASE_URL', '') ?? '') : (string)(getenv('DATABASE_URL') ?: '');
    $dbPass = defined('DB_PASS') ? (string)DB_PASS : (string)(getenv('DB_PASS') ?: '');
    $dbHost = defined('DB_HOST') ? (string)DB_HOST : (string)(getenv('DB_HOST') ?: 'localhost');
    $dbName = defined('DB_NAME') ? (string)DB_NAME : (string)(getenv('DB_NAME') ?: 'scheduling_db');
    return hash('sha256', "lingkod-hmac-v1|{$dbUrl}|{$dbHost}|{$dbName}|{$dbPass}", true);
}

function lingkodBase64UrlEncode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function lingkodBase64UrlDecode(string $str): ?string
{
    $pad = strlen($str) % 4;
    if ($pad > 0) {
        $str .= str_repeat('=', 4 - $pad);
    }
    $decoded = base64_decode(strtr($str, '-_', '+/'), true);
    return $decoded === false ? null : $decoded;
}

/**
 * Create a signed HMAC-SHA256 token string for `{ user_id, role, username, issued_at, expires_at, ... }`.
 */
function signLingkodSessionToken(array $claims, ?int $now = null): string
{
    $ts  = $now ?? time();
    $ttl = max(300, (int)($claims['ttl'] ?? LINGKOD_SESSION_TOKEN_TTL));
    $payload = [
        'user_id'    => isset($claims['user_id']) && $claims['user_id'] !== '' ? (int)$claims['user_id'] : 0,
        'role'       => strtolower(trim((string)($claims['role'] ?? ''))),
        'username'   => trim((string)($claims['username'] ?? '')),
        'issued_at'  => (int)($claims['issued_at'] ?? $ts),
        'expires_at' => (int)($claims['expires_at'] ?? ($ts + $ttl)),
    ];
    if (!empty($claims['patient_db_id'])) {
        $payload['patient_db_id'] = (int)$claims['patient_db_id'];
    }
    if (!empty($claims['patient_id'])) {
        $payload['patient_id'] = trim((string)$claims['patient_id']);
    }
    if (!empty($claims['email'])) {
        $payload['email'] = strtolower(trim((string)$claims['email']));
    }

    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $b64  = lingkodBase64UrlEncode((string)$json);
    $sig  = lingkodBase64UrlEncode(hash_hmac('sha256', $b64, lingkodSessionSecret(), true));
    return $b64 . '.' . $sig;
}

/**
 * Verify signature and expiry of a `lingkod_session_token`. Returns decoded claims or null.
 */
function verifyLingkodSessionToken(?string $token, ?int $now = null): ?array
{
    if (!is_string($token) || !str_contains($token, '.')) {
        return null;
    }
    $parts = explode('.', trim($token), 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        return null;
    }
    [$b64, $sigB64] = $parts;
    $expectedSig = lingkodBase64UrlEncode(hash_hmac('sha256', $b64, lingkodSessionSecret(), true));
    if (!hash_equals($expectedSig, $sigB64)) {
        return null;
    }

    $rawJson = lingkodBase64UrlDecode($b64);
    if ($rawJson === null) {
        return null;
    }
    $claims = json_decode($rawJson, true);
    if (!is_array($claims)) {
        return null;
    }

    $ts = $now ?? time();
    $issuedAt  = (int)($claims['issued_at'] ?? 0);
    $expiresAt = (int)($claims['expires_at'] ?? 0);
    $role      = strtolower(trim((string)($claims['role'] ?? '')));

    if ($role === '' || $expiresAt <= $ts || $issuedAt > ($ts + 60)) {
        return null;
    }
    return $claims;
}

/**
 * Set the HttpOnly; Secure; SameSite=Lax signed session token cookie.
 */
function issueLingkodSessionCookie(array $claims, int $ttlSeconds = LINGKOD_SESSION_TOKEN_TTL): void
{
    $now = time();
    $claims['issued_at']  = $now;
    $claims['expires_at'] = $now + max(300, $ttlSeconds);
    $token = signLingkodSessionToken($claims, $now);
    $_COOKIE[LINGKOD_SESSION_COOKIE] = $token;

    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    setcookie(LINGKOD_SESSION_COOKIE, $token, [
        'expires'  => $claims['expires_at'],
        'path'     => '/',
        'secure'   => lingkodSessionIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Immediately expire and clear the `lingkod_session_token` cookie.
 * When $onlyPortal is provided ('patient'|'staff'|'admin'), only clears if the cookie belongs to that portal.
 */
function clearLingkodSessionCookie(?string $onlyPortal = null): void
{
    if ($onlyPortal !== null && !empty($_COOKIE[LINGKOD_SESSION_COOKIE])) {
        $claims = verifyLingkodSessionToken((string)$_COOKIE[LINGKOD_SESSION_COOKIE]);
        if ($claims !== null) {
            $tokenRole = strtolower((string)($claims['role'] ?? ''));
            $p = strtolower(trim($onlyPortal));
            $matches = ($p === 'patient' && $tokenRole === 'patient')
                || ($p === 'admin' && in_array($tokenRole, ['admin', 'superadmin'], true))
                || ($p === 'staff' && $tokenRole === 'staff');
            if (!$matches) {
                return;
            }
        }
    }

    unset($_COOKIE[LINGKOD_SESSION_COOKIE]);
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    setcookie(LINGKOD_SESSION_COOKIE, '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => lingkodSessionIsHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/**
 * Ensure an already-authenticated session has a fresh signed cookie (opportunistic backfill).
 */
function ensureLingkodSessionCookieForActiveSession(string $portal): void
{
    $p = strtolower(trim($portal));
    $existing = !empty($_COOKIE[LINGKOD_SESSION_COOKIE])
        ? verifyLingkodSessionToken((string)$_COOKIE[LINGKOD_SESSION_COOKIE])
        : null;

    if ($p === 'patient' && !empty($_SESSION['patient_logged_in'])) {
        $needsIssue = !$existing
            || ($existing['role'] ?? '') !== 'patient'
            || ((int)($existing['expires_at'] ?? 0) - time()) < 3600;
        if ($needsIssue) {
            issueLingkodSessionCookie([
                'user_id'       => (int)($_SESSION['patient_user_id'] ?? $_SESSION['user_id'] ?? 0),
                'role'          => 'patient',
                'username'      => (string)($_SESSION['patient_username'] ?? $_SESSION['patient_id'] ?? $_SESSION['patient_email'] ?? ''),
                'patient_db_id' => (int)($_SESSION['patient_db_id'] ?? 0),
                'patient_id'    => (string)($_SESSION['patient_id'] ?? ''),
                'email'         => (string)($_SESSION['patient_email'] ?? ''),
            ]);
        }
        return;
    }

    if (in_array($p, ['staff', 'admin'], true) && !empty($_SESSION['user'])) {
        $sessRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
        $roleOk = ($p === 'admin') ? in_array($sessRole, ['admin', 'superadmin'], true) : ($sessRole === 'staff');
        if (!$roleOk) return;
        $needsIssue = !$existing
            || strtolower((string)($existing['role'] ?? '')) !== $sessRole
            || ((int)($existing['expires_at'] ?? 0) - time()) < 3600;
        if ($needsIssue) {
            issueLingkodSessionCookie([
                'user_id'  => (int)($_SESSION['user_id'] ?? 0),
                'role'     => $sessRole,
                'username' => (string)$_SESSION['user'],
            ]);
        }
    }
}

/**
 * Re-hydrate $_SESSION from the database when $_SESSION is empty (e.g. post-Vercel deploy)
 * and a valid signed `lingkod_session_token` cookie is present.
 *
 * @param PDO|null    $pdo
 * @param string|null $expectedPortal 'patient' | 'staff' | 'admin' | 'staff_or_admin' | null (any)
 */
function restoreSessionFromSignedCookie(?PDO $pdo, ?string $expectedPortal = null): bool
{
    if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli' && !headers_sent()) {
        session_start();
    }

    $exp = $expectedPortal !== null ? strtolower(trim($expectedPortal)) : null;

    // Fast path: $_SESSION already has the expected portal populated
    if ($exp === 'patient' && !empty($_SESSION['patient_logged_in']) && (!empty($_SESSION['patient_id']) || !empty($_SESSION['patient_email']))) {
        return true;
    }
    if ($exp === 'admin' && !empty($_SESSION['user']) && in_array(strtolower((string)($_SESSION['role'] ?? '')), ['admin', 'superadmin'], true)) {
        return true;
    }
    if ($exp === 'staff' && !empty($_SESSION['user']) && strtolower((string)($_SESSION['role'] ?? '')) === 'staff') {
        return true;
    }
    if ($exp === 'staff_or_admin' && !empty($_SESSION['user']) && in_array(strtolower((string)($_SESSION['role'] ?? '')), ['staff', 'admin', 'superadmin'], true)) {
        return true;
    }
    if ($exp === null && (!empty($_SESSION['user']) || !empty($_SESSION['patient_logged_in']))) {
        return true;
    }

    $rawCookie = $_COOKIE[LINGKOD_SESSION_COOKIE] ?? '';
    if (!is_string($rawCookie) || $rawCookie === '') {
        return false;
    }

    $claims = verifyLingkodSessionToken($rawCookie);
    if ($claims === null) {
        clearLingkodSessionCookie();
        return false;
    }

    $role = strtolower(trim((string)($claims['role'] ?? '')));
    if ($exp === 'patient' && $role !== 'patient') return false;
    if ($exp === 'admin' && !in_array($role, ['admin', 'superadmin'], true)) return false;
    if ($exp === 'staff' && $role !== 'staff') return false;
    if ($exp === 'staff_or_admin' && !in_array($role, ['staff', 'admin', 'superadmin'], true)) return false;

    if (!$pdo) {
        return false;
    }

    try {
        // ── Re-hydrate Staff or Admin from `users` table ─────────────────────
        if (in_array($role, ['staff', 'admin', 'superadmin'], true)) {
            $uid   = (int)($claims['user_id'] ?? 0);
            $uname = trim((string)($claims['username'] ?? ''));
            $uRow  = null;

            if ($uid > 0) {
                $st = $pdo->prepare("SELECT id, username, role, status, full_name, department, profile_image FROM users WHERE id = ? LIMIT 1");
                $st->execute([$uid]);
                $uRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$uRow && $uname !== '') {
                $st = $pdo->prepare("SELECT id, username, role, status, full_name, department, profile_image FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
                $st->execute([$uname]);
                $uRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$uRow) {
                clearLingkodSessionCookie($role === 'staff' ? 'staff' : 'admin');
                return false;
            }
            if (strtolower(trim((string)($uRow['status'] ?? 'active'))) === 'inactive') {
                clearLingkodSessionCookie($role === 'staff' ? 'staff' : 'admin');
                return false;
            }
            $dbRole = strtolower(trim((string)($uRow['role'] ?? '')));
            if ($exp === 'admin' && !in_array($dbRole, ['admin', 'superadmin'], true)) return false;
            if ($exp === 'staff' && $dbRole !== 'staff') return false;

            $_SESSION['user_id']       = (int)$uRow['id'];
            $_SESSION['user']          = (string)$uRow['username'];
            $_SESSION['username']      = (string)$uRow['username'];
            $_SESSION['role']          = (string)$uRow['role'];
            $_SESSION['full_name']     = !empty($uRow['full_name']) ? (string)$uRow['full_name'] : (string)$uRow['username'];
            $_SESSION['department']    = (string)($uRow['department'] ?? '');
            $_SESSION['profile_image'] = $uRow['profile_image'] ?? null;
            $_SESSION['staff_auth']    = true;
            $_SESSION['last_activity'] = time();
            $_SESSION['portal_page_loaded_at_' . ($dbRole === 'staff' ? 'staff' : 'admin')] = time();
            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            return true;
        }

        // ── Re-hydrate Patient from `patients` + `users` table ───────────────
        if ($role === 'patient') {
            $patDbId = (int)($claims['patient_db_id'] ?? 0);
            $uid     = (int)($claims['user_id'] ?? 0);
            $pid     = trim((string)($claims['patient_id'] ?? ''));
            $email   = strtolower(trim((string)($claims['email'] ?? '')));
            $uname   = trim((string)($claims['username'] ?? ''));
            $pRow    = null;

            if ($patDbId > 0) {
                $st = $pdo->prepare("SELECT id, patient_id, full_name, email, username, user_id, is_verified, COALESCE(account_status, 'active') AS account_status FROM patients WHERE id = ? LIMIT 1");
                $st->execute([$patDbId]);
                $pRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$pRow && $uid > 0) {
                $st = $pdo->prepare("SELECT id, patient_id, full_name, email, username, user_id, is_verified, COALESCE(account_status, 'active') AS account_status FROM patients WHERE user_id = ? AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent') ORDER BY (password IS NOT NULL AND password <> '') DESC, id ASC LIMIT 1");
                $st->execute([$uid]);
                $pRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$pRow && $email !== '') {
                $st = $pdo->prepare("SELECT id, patient_id, full_name, email, username, user_id, is_verified, COALESCE(account_status, 'active') AS account_status FROM patients WHERE LOWER(TRIM(email)) = ? AND COALESCE(appointment_recipient, 'Patient (Me)') NOT IN ('Other Patient', 'Someone Else / Dependent') ORDER BY (password IS NOT NULL AND password <> '') DESC, id ASC LIMIT 1");
                $st->execute([$email]);
                $pRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$pRow && $pid !== '') {
                $st = $pdo->prepare("SELECT id, patient_id, full_name, email, username, user_id, is_verified, COALESCE(account_status, 'active') AS account_status FROM patients WHERE patient_id = ? LIMIT 1");
                $st->execute([$pid]);
                $pRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            if (!$pRow && $uname !== '') {
                $st = $pdo->prepare("SELECT id, patient_id, full_name, email, username, user_id, is_verified, COALESCE(account_status, 'active') AS account_status FROM patients WHERE LOWER(username) = LOWER(?) LIMIT 1");
                $st->execute([$uname]);
                $pRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if (!$pRow) {
                clearLingkodSessionCookie('patient');
                return false;
            }
            if (strtolower((string)($pRow['account_status'] ?? 'active')) === 'suspended') {
                clearLingkodSessionCookie('patient');
                return false;
            }
            if (isset($pRow['is_verified']) && (int)$pRow['is_verified'] !== 1) {
                clearLingkodSessionCookie('patient');
                return false;
            }

            $resolvedUid = $uid > 0 ? $uid : (!empty($pRow['user_id']) ? (int)$pRow['user_id'] : null);
            $resolvedPid = (string)($pRow['patient_id'] ?? $pid);
            if ($resolvedUid) {
                try {
                    $uCols = function_exists('dbTableColumns') ? dbTableColumns($pdo, 'users') : [];
                    if (in_array('account_patient_id', $uCols, true)) {
                        $apSt = $pdo->prepare("SELECT account_patient_id FROM users WHERE id = ? LIMIT 1");
                        $apSt->execute([$resolvedUid]);
                        $acctPid = trim((string)($apSt->fetchColumn() ?: ''));
                        if ($acctPid !== '') {
                            $resolvedPid = $acctPid;
                        }
                    }
                } catch (Throwable $ignoreAcct) {}
            }

            $hasStaffOrAdmin = !empty($_SESSION['user'])
                && in_array(strtolower(trim((string)($_SESSION['role'] ?? ''))), ['admin', 'superadmin', 'staff'], true);

            $_SESSION['patient_logged_in']             = true;
            $_SESSION['patient_id']                    = $resolvedPid;
            $_SESSION['patient_db_id']                 = (int)$pRow['id'];
            $_SESSION['patient_name']                  = (string)($pRow['full_name'] ?? 'Patient');
            $_SESSION['patient_email']                 = (string)($pRow['email'] ?? '');
            $_SESSION['patient_username']              = (string)($pRow['username'] ?? '');
            $_SESSION['patient_last_activity']         = time();
            $_SESSION['portal_page_loaded_at_patient'] = time();
            if ($resolvedUid !== null) {
                $_SESSION['patient_user_id'] = $resolvedUid;
                if (!$hasStaffOrAdmin) {
                    $_SESSION['user_id'] = $resolvedUid;
                }
            }
            $_SESSION['user_role'] = 'patient';
            if (!$hasStaffOrAdmin) {
                $_SESSION['role'] = 'patient';
            }
            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            return true;
        }
    } catch (Throwable $e) {
        error_log('[session_token] Re-hydration error: ' . $e->getMessage());
        return false;
    }

    return false;
}

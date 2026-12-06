<?php
/**
 * api/config/patient_otp.php
 * Shared helpers for patient email OTP verification.
 */

date_default_timezone_set('Asia/Manila');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function ensurePatientOtpColumns(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    if (function_exists('dbIsPgsql') && dbIsPgsql()) return;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM patients")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('otp_code', $cols, true)) {
            $pdo->exec("ALTER TABLE patients ADD COLUMN otp_code VARCHAR(255) NULL");
        }
        if (!in_array('otp_hash', $cols, true)) {
            $pdo->exec("ALTER TABLE patients ADD COLUMN otp_hash VARCHAR(255) NULL");
        }
        if (!in_array('otp_expires_at', $cols, true)) {
            $pdo->exec("ALTER TABLE patients ADD COLUMN otp_expires_at DATETIME NULL");
        }
        if (!in_array('otp_attempts', $cols, true)) {
            $pdo->exec("ALTER TABLE patients ADD COLUMN otp_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0");
        }
        if (!in_array('is_otp_enabled', $cols, true)) {
            $pdo->exec("ALTER TABLE patients ADD COLUMN is_otp_enabled TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!in_array('account_status', $cols, true)) {
            $pdo->exec("ALTER TABLE patients ADD COLUMN account_status VARCHAR(20) NOT NULL DEFAULT 'active'");
        }
        if (!in_array('must_change_password', $cols, true)) {
            $pdo->exec("ALTER TABLE patients ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
        }
    } catch (Throwable $e) {
        error_log("ensurePatientOtpColumns: " . $e->getMessage());
    }
}

function maskEmail(string $email): string {
    $parts = explode('@', $email, 2);
    if (count($parts) !== 2) return $email;
    $local = $parts[0];
    $visible = substr($local, 0, min(2, strlen($local)));
    return $visible . str_repeat('*', max(2, strlen($local) - strlen($visible))) . '@' . $parts[1];
}

function loadEnvVars(): void {
    $envFile = dirname(__DIR__, 2) . '/.env';
    if (!file_exists($envFile)) return;
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0 || strpos($line, '=') === false) continue;
        list($key, $val) = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!array_key_exists($key, $_ENV)) $_ENV[$key] = $val;
    }
}

function sendPatientOtpEmail(string $email, string $fullName, string $otp, int $expiresMinutes = 5): bool {
    loadEnvVars();
    $autoloadPath = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (file_exists($autoloadPath)) {
        require_once $autoloadPath;
    }

    $sent = false;
    if (class_exists(PHPMailer::class)) {
        $mail = new PHPMailer(true);
        try {
            $envGet = static function (string $k, string $default = ''): string {
                $v = getenv($k);
                if ($v !== false && $v !== '') return trim($v, "\"' ");
                return isset($_ENV[$k]) && $_ENV[$k] !== '' ? trim((string)$_ENV[$k], "\"' ") : $default;
            };
            $smtpHost   = $envGet('SMTP_HOST', 'smtp.gmail.com');
            $smtpPort   = (int)$envGet('SMTP_PORT', '587');
            $smtpUser   = $envGet('SMTP_USER', '');
            $smtpPass   = $envGet('SMTP_PASS', '');
            $smtpSecure = strtolower($envGet('SMTP_SECURE', 'tls'));

            if ($smtpUser !== '' && $smtpPass !== '') {
                $mail->isSMTP();
                $mail->Timeout    = 8;
                $mail->Host       = $smtpHost;
                $mail->SMTPAuth   = true;
                $mail->Username   = $smtpUser;
                $mail->Password   = $smtpPass;
                $mail->Port       = $smtpPort;
                $mail->SMTPSecure = ($smtpSecure === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
                $mail->SMTPOptions = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]];
                $fromEmail = $envGet('SMTP_FROM_EMAIL', $smtpUser);
                $fromName  = $envGet('SMTP_FROM_NAME', 'MMWGH LINGKOD Portal');
                $mail->setFrom($fromEmail, $fromName);
            } else {
                $mail->isMail();
                $mail->setFrom('no-reply@mmwgh.gov.ph', 'MMWGH LINGKOD Portal');
            }

            $mail->addAddress($email, $fullName);
            $mail->CharSet = 'UTF-8';
            $mail->isHTML(true);
            $mail->Subject = 'Your Lingkod Verification Code';

            $safeName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
            $safeOtp  = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
            $mail->Body = '<!DOCTYPE html><html lang="en"><body style="margin:0;padding:28px 16px;background:#f4f7f5;font-family:Inter,Arial,Helvetica,sans-serif;color:#0f172a;">'
                . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:480px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;">'
                . '<tr><td style="padding:28px 28px 24px;">'
                . '<p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#166534;">MMWGH LINGKOD Patient Portal</p>'
                . '<h1 style="margin:0 0 14px;font-size:20px;font-weight:700;color:#0f172a;">Verification Code</h1>'
                . '<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#334155;">Hello ' . $safeName . ', use the 6-digit verification code below to continue:</p>'
                . '<div style="margin:0 0 20px;padding:18px 16px;background:#dcfce7;border:2px solid #16a34a;border-radius:10px;text-align:center;">'
                . '<div style="font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#166534;margin-bottom:6px;">Your Verification Code</div>'
                . '<strong style="display:inline-block;padding:6px 14px;background:#fef08a;border-radius:8px;font-family:\'Courier New\',Courier,monospace;font-size:32px;font-weight:800;letter-spacing:0.28em;color:#14532d;">' . $safeOtp . '</strong>'
                . '</div>'
                . '<p style="margin:0 0 8px;font-size:13px;line-height:1.5;color:#475569;">This code expires in <strong>' . (int)$expiresMinutes . ' minutes</strong>.</p>'
                . '<p style="margin:0 0 18px;font-size:12px;line-height:1.5;color:#64748b;">If you did not request this code, you can safely ignore this email.</p>'
                . '<p style="margin:0;padding-top:14px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">Mariveles Mental Wellness and General Hospital</p>'
                . '</td></tr></table></body></html>';

            $mail->AltBody = "MMWGH LINGKOD Patient Portal\n\n"
                . "Hello {$fullName},\n\n"
                . "Your 6-digit verification code is: {$otp}\n\n"
                . "This code expires in {$expiresMinutes} minutes.\n"
                . "If you did not try to sign in, you can ignore this email.\n\n"
                . "Mariveles Mental Wellness and General Hospital";
            if ($smtpUser === '' || $smtpPass === '') {
                error_log('OTP warning: SMTP_USER or SMTP_PASS is empty; falling back to PHP mail().');
            }
            $mail->send();
            $sent = true;
            error_log('OTP email sent via ' . ($smtpUser !== '' ? 'SMTP' : 'mail()') . ' to ' . maskEmail($email));
        } catch (\Throwable $e) {
            error_log('OTP PHPMailer error: ' . $e->getMessage());
        }
    } else {
        error_log('OTP error: PHPMailer class not available (autoloader: ' . $autoloadPath . ')');
    }

    return $sent;
}

function flushJsonAndContinue(array $payload): void {
    ignore_user_abort(true);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $body = json_encode($payload);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    // On Vercel / AWS Lambda serverless, keep execution open until subsequent SMTP send finishes
    $isServerless = getenv('VERCEL') !== false
        || getenv('VERCEL_ENV') !== false
        || getenv('VERCEL_URL') !== false
        || getenv('AWS_LAMBDA_FUNCTION_NAME') !== false;
    if ($isServerless) {
        echo $body;
        return;
    }
    header('Connection: close');
    header('Content-Length: ' . strlen($body));
    echo $body;
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
}

function completePatientLogin(PDO $pdo, array $patient, bool $remember): void {
    $userId = null;
    $accountPatientId = '';
    try {
        $uStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? OR patient_id = ? LIMIT 1");
        $uStmt->execute([$patient['email'], $patient['id']]);
        $userId = $uStmt->fetchColumn() ?: null;
        if (!$userId) {
            $userId = dbInsertGetId(
                $pdo,
                "INSERT INTO users (username, email, password, role, status, patient_id) VALUES (?, ?, ?, 'patient', 'active', ?)",
                [$patient['username'] ?: $patient['patient_id'], $patient['email'], $patient['password'], $patient['id']]
            );
        }
        $pdo->prepare("UPDATE patients SET user_id = ? WHERE id = ? AND user_id IS NULL")->execute([$userId, $patient['id']]);

        try {
            $uCols = function_exists('dbTableColumns') ? dbTableColumns($pdo, 'users') : [];
            $hasCol = in_array('account_patient_id', $uCols, true);
            if ($hasCol && $userId) {
                $apStmt = $pdo->prepare("SELECT account_patient_id FROM users WHERE id = ? LIMIT 1");
                $apStmt->execute([$userId]);
                $accountPatientId = trim((string)($apStmt->fetchColumn() ?: ''));
                if ($accountPatientId === '') {
                    $accountPatientId = sprintf('PT-%s-%04d', date('Y'), (int)$userId);
                    $pdo->prepare("UPDATE users SET account_patient_id = ? WHERE id = ? AND (account_patient_id IS NULL OR account_patient_id = '')")
                        ->execute([$accountPatientId, $userId]);
                }
            }
        } catch (Throwable $ignoreAcctCol) {}
    } catch (Throwable $ignoreUser) {}

    $sessionPatient = $patient;
    if ($accountPatientId !== '') {
        $sessionPatient['patient_id'] = $accountPatientId;
    }
    setPatientLoginSession($sessionPatient, $userId ? (int)$userId : null);

    try {
        // Always revoke any previous patient's remember cookie before issuing a new one
        clearPatientRememberCookies($pdo, true);
        if ($remember) {
            issuePatientRememberCookies($pdo, $patient);
        }
    } catch (Throwable $ignoreRemember) {}
}

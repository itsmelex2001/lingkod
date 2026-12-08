<?php
declare(strict_types=1);

/**
 * api/sms/bootstrap.php
 * Shared helper for USB GSM SMS Gateway endpoints (SmsGateway.exe compatible).
 * Internal library — direct web access is blocked by api/vercel_router.php.
 */

date_default_timezone_set('Asia/Manila');
@ini_set('display_errors', '0');

if (!defined('SMS_BOOTSTRAP_NO_DB')) {
    require_once __DIR__ . '/../config/db.php';
}

function sms_db(): PDO
{
    global $pdo;
    return $pdo;
}

function sms_respond(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function sms_fail(int $code, string $error): never
{
    sms_respond(['ok' => false, 'error' => $error], $code);
}

function sms_require_method(string $expected): void
{
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== strtoupper($expected)) {
        header('Allow: ' . strtoupper($expected));
        sms_fail(405, 'method not allowed');
    }
}

function sms_require_api_key(): void
{
    $configured = trim((string)(envValue('SMS_GATEWAY_API_KEY', '') ?? ''));
    if ($configured === '' || str_contains($configured, '<')) {
        sms_fail(500, 'gateway api key is not configured');
    }

    $provided = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
    if ($provided === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string)$k, 'X-Api-Key') === 0) {
                $provided = trim((string)$v);
                break;
            }
        }
    }

    if ($provided === '' || !hash_equals($configured, $provided)) {
        sms_fail(401, 'unauthorized');
    }
}

function sms_body(): array
{
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return is_array($_POST) ? $_POST : [];
}

function sms_as_string(mixed $value): string
{
    if ($value === null || is_bool($value) || is_array($value) || is_object($value)) {
        return '';
    }
    return (string)$value;
}

function sms_text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function sms_clip(string $value, int $max): string
{
    if ($max <= 0) {
        return '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function sms_normalize_phone(string $raw): string
{
    $trimmed = trim($raw);
    if ($trimmed === '') {
        return '';
    }
    $hasPlus = str_starts_with($trimmed, '+');
    $digits = preg_replace('/[^0-9]/', '', $trimmed);
    if (!is_string($digits)) {
        return '';
    }
    $len = strlen($digits);
    if ($len < 8 || $len > 15) {
        return '';
    }
    return ($hasPlus ? '+' : '') . $digits;
}

function sms_normalize_sender(string $raw): string
{
    $clean = trim(preg_replace('/[\r\n\t]+/', ' ', $raw) ?? '');
    if ($clean === '') {
        return 'UNKNOWN';
    }
    return sms_clip($clean, 20);
}

function sms_message_from_body(array $body, bool $allowEmpty): string
{
    $msg = '';
    $b64 = sms_as_string($body['message_b64'] ?? '');
    if ($b64 !== '') {
        $decoded = base64_decode($b64, true);
        if ($decoded === false) {
            sms_fail(400, 'message_b64 is not valid base64');
        }
        $msg = $decoded;
    } else {
        $msg = sms_as_string($body['message'] ?? '');
    }

    $msg = trim($msg);
    $len = sms_text_length($msg);
    if (!$allowEmpty && ($len < 1 || $len > 1600)) {
        return '';
    }
    return $msg;
}

function sms_datetime(string $raw): string
{
    $trimmed = trim($raw);
    if ($trimmed !== '') {
        $ts = strtotime($trimmed);
        if ($ts !== false) {
            return date('Y-m-d H:i:s', $ts);
        }
    }
    return date('Y-m-d H:i:s');
}

function sms_max_attempts(): int
{
    $raw = (int)(envValue('SMS_GATEWAY_MAX_ATTEMPTS', '10') ?? '10');
    return max(1, min(50, $raw));
}

function sms_enqueue_outgoing(PDO $pdo, string $phone, string $message, ?int $smsLogId = null): int
{
    $normalized = sms_normalize_phone($phone);
    if ($normalized === '') {
        throw new InvalidArgumentException('Invalid recipient mobile number.');
    }
    $cleanMsg = trim($message);
    $len = sms_text_length($cleanMsg);
    if ($len < 1 || $len > 1600) {
        throw new InvalidArgumentException('SMS message must be 1 to 1600 characters.');
    }

    if ($smsLogId !== null && $smsLogId > 0) {
        return dbInsertGetId(
            $pdo,
            "INSERT INTO outgoing_sms (recipient, message, status, sms_log_id) VALUES (?, ?, 'pending', ?)",
            [$normalized, $cleanMsg, $smsLogId]
        );
    }

    return dbInsertGetId(
        $pdo,
        "INSERT INTO outgoing_sms (recipient, message, status) VALUES (?, ?, 'pending')",
        [$normalized, $cleanMsg]
    );
}

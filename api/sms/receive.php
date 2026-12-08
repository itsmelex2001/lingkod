<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

sms_require_method('POST');
sms_require_api_key();

$body = sms_body();
$sender = sms_normalize_sender(sms_as_string($body['from'] ?? ''));
$message = sms_message_from_body($body, true);
if (sms_text_length($message) > 1600) {
    sms_fail(400, 'message must be 1600 characters or less');
}
$receivedAt = sms_datetime(sms_as_string($body['received_at'] ?? ''));

$modemIndex = null;
if (isset($body['modem_index']) && $body['modem_index'] !== '' && $body['modem_index'] !== null) {
    $modemIndex = (int)$body['modem_index'];
}

$seed = sms_as_string($body['dedupe_key'] ?? '');
if ($seed === '') {
    $seed = $sender . '|' . $receivedAt . '|' . (string)$modemIndex . '|' . $message;
}
$dedupe = hash('sha256', $seed);

$pdo = sms_db();

try {
    $id = dbInsertGetId(
        $pdo,
        'INSERT INTO incoming_sms (sender, message, received_at, modem_index, dedupe_key)
         VALUES (?, ?, ?, ?, ?)',
        [$sender, $message, $receivedAt, $modemIndex, $dedupe]
    );
} catch (PDOException $e) {
    $sqlState = (string)$e->getCode();
    $driverCode = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
    // PostgreSQL unique_violation (23505) or MySQL ER_DUP_ENTRY (1062)
    if ($sqlState === '23505' || $driverCode === 1062) {
        sms_respond(['ok' => true, 'duplicate' => true]);
    }
    error_log('[api/sms/receive.php] ' . $e->getMessage());
    sms_fail(500, 'could not store the message');
} catch (Throwable $e) {
    error_log('[api/sms/receive.php] ' . $e->getMessage());
    sms_fail(500, 'could not store the message');
}

sms_respond([
    'ok' => true,
    'id' => $id,
    'duplicate' => false,
]);

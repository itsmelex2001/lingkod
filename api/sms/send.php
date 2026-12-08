<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

sms_require_method('POST');
sms_require_api_key();

$body = sms_body();
$phone = sms_normalize_phone(sms_as_string($body['to'] ?? ''));
$message = sms_message_from_body($body, false);

if ($phone === '') {
    sms_fail(400, 'to must be a phone number of 8 to 15 digits');
}
if ($message === '') {
    sms_fail(400, 'message must be 1 to 1600 characters');
}

try {
    $id = sms_enqueue_outgoing(sms_db(), $phone, $message);
} catch (Throwable $e) {
    error_log('[api/sms/send.php] ' . $e->getMessage());
    sms_fail(500, 'could not queue the message');
}

sms_respond([
    'ok' => true,
    'id' => $id,
    'status' => 'pending',
]);

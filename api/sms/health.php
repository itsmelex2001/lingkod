<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

sms_require_method('GET');
sms_require_api_key();

try {
    sms_db()->query('SELECT 1');
} catch (Throwable $e) {
    error_log('[api/sms/health.php] ' . $e->getMessage());
    sms_fail(500, 'database unavailable');
}

sms_respond([
    'ok' => true,
    'status' => 'ok',
    'time' => date(DATE_ATOM),
]);

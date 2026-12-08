<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

sms_require_method('POST');
sms_require_api_key();

$body = sms_body();
$id = (int)($body['id'] ?? 0);
$status = sms_as_string($body['status'] ?? '');
$error = sms_clip(trim(sms_as_string($body['error'] ?? '')), 255);

if ($id <= 0) {
    sms_fail(400, 'id is required');
}
if (!in_array($status, ['sent', 'failed', 'pending'], true)) {
    sms_fail(400, 'status must be sent, failed, or pending');
}

$pdo = sms_db();

try {
    $check = $pdo->prepare('SELECT id, sms_log_id FROM outgoing_sms WHERE id = ? LIMIT 1');
    $check->execute([$id]);
    $existing = $check->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        sms_fail(404, 'message not found');
    }

    if ($status === 'sent') {
        $stmt = $pdo->prepare(
            "UPDATE outgoing_sms
             SET status = 'sent', error_text = NULL, sent_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );
        $stmt->execute([$id]);
    } elseif ($status === 'failed') {
        $stmt = $pdo->prepare(
            "UPDATE outgoing_sms
             SET status = 'failed', error_text = ?, sent_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );
        $stmt->execute([$error !== '' ? $error : null, $id]);
    } else {
        $stmt = $pdo->prepare(
            "UPDATE outgoing_sms
             SET status = 'pending', error_text = ?, sent_at = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );
        $stmt->execute([$error !== '' ? $error : null, $id]);
    }

    // Sync linked staff UI audit log status when available
    $smsLogId = !empty($existing['sms_log_id']) ? (int)$existing['sms_log_id'] : 0;
    if ($smsLogId > 0) {
        try {
            $logStatus = match ($status) {
                'sent' => 'Sent',
                'failed' => 'Failed',
                default => 'Queued',
            };
            $logResp = match ($status) {
                'sent' => "GSM-Q#{$id} · Sent via USB GSM modem",
                'failed' => "GSM-Q#{$id} · Failed" . ($error !== '' ? ": {$error}" : ''),
                default => "GSM-Q#{$id} · Requeued" . ($error !== '' ? ": {$error}" : ''),
            };
            $pdo->prepare('UPDATE sms_logs SET status = ?, gateway_response = ? WHERE id = ?')
                ->execute([$logStatus, sms_clip($logResp, 255), $smsLogId]);
        } catch (Throwable $ignoreSync) {
        }
    }
} catch (Throwable $e) {
    error_log('[api/sms/status.php] ' . $e->getMessage());
    sms_fail(500, 'could not update the message');
}

sms_respond([
    'ok' => true,
    'id' => $id,
    'status' => $status,
]);

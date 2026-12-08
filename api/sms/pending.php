<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

sms_require_method('GET');
sms_require_api_key();

$pdo = sms_db();
$limit = sms_max_attempts();
$staleCutoff = dbNowSubInterval(3, 'MINUTE');
$lockClause = dbIsPgsql() ? 'FOR UPDATE SKIP LOCKED' : 'FOR UPDATE';
$row = null;

try {
    $pdo->beginTransaction();

    $stmtFail = $pdo->prepare(
        "UPDATE outgoing_sms
         SET status = 'failed', error_text = 'gateway timeout', updated_at = CURRENT_TIMESTAMP
         WHERE status = 'sending'
           AND attempts >= ?
           AND updated_at < {$staleCutoff}"
    );
    $stmtFail->execute([$limit]);

    $stmtRequeue = $pdo->prepare(
        "UPDATE outgoing_sms
         SET status = 'pending', updated_at = CURRENT_TIMESTAMP
         WHERE status = 'sending'
           AND attempts < ?
           AND updated_at < {$staleCutoff}"
    );
    $stmtRequeue->execute([$limit]);

    $stmtSelect = $pdo->prepare(
        "SELECT id, recipient, message, attempts
         FROM outgoing_sms
         WHERE status = 'pending' AND attempts < ?
         ORDER BY id ASC
         LIMIT 1
         {$lockClause}"
    );
    $stmtSelect->execute([$limit]);
    $row = $stmtSelect->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($row) {
        $stmtClaim = $pdo->prepare(
            "UPDATE outgoing_sms
             SET status = 'sending', attempts = attempts + 1, error_text = NULL, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        );
        $stmtClaim->execute([(int)$row['id']]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[api/sms/pending.php] ' . $e->getMessage());
    sms_fail(500, 'could not claim a message');
}

$messages = [];
if ($row) {
    $messages[] = [
        'id' => (int)$row['id'],
        'to' => (string)$row['recipient'],
        'message' => (string)$row['message'],
        'message_b64' => base64_encode((string)$row['message']),
        'attempts' => (int)$row['attempts'] + 1,
    ];
}

sms_respond([
    'ok' => true,
    'messages' => $messages,
]);

<?php
declare(strict_types=1);

/**
 * api/check-registration-availability.php
 * Lightweight uniqueness check for Step 1 of patient registration (pages/register.php).
 * Accepts email and/or contact_number (GET or POST JSON/form), normalizes PH mobile
 * formats (09..., 639..., +639..., 9...) to canonical +639XXXXXXXXX, and returns:
 *   { success: true, email_taken: bool, phone_taken: bool }
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

ini_set('display_errors', '0');
ini_set('log_errors', '1');

/**
 * Normalize Philippine mobile numbers into canonical +639XXXXXXXXX format.
 * Also returns a fallback 10-digit tail when digits are slightly malformed.
 *
 * @return array{canonical: ?string, tail10: ?string}
 */
function regNormalizePhPhone(?string $raw): array
{
    if ($raw === null) {
        return ['canonical' => null, 'tail10' => null];
    }
    $digits = preg_replace('/\D+/', '', $raw);
    if (!is_string($digits) || $digits === '') {
        return ['canonical' => null, 'tail10' => null];
    }

    if (strlen($digits) === 12 && str_starts_with($digits, '639')) {
        $tail10 = substr($digits, 2);
        return ['canonical' => '+63' . $tail10, 'tail10' => $tail10];
    }
    if (strlen($digits) === 11 && str_starts_with($digits, '09')) {
        $tail10 = substr($digits, 1);
        return ['canonical' => '+63' . $tail10, 'tail10' => $tail10];
    }
    if (strlen($digits) === 10 && str_starts_with($digits, '9')) {
        return ['canonical' => '+63' . $digits, 'tail10' => $digits];
    }
    // Handle edge-case inputs like +63 09XXXXXXXXX (13 digits starting with 6309)
    if (strlen($digits) === 13 && str_starts_with($digits, '6309')) {
        $tail10 = substr($digits, 3);
        return ['canonical' => '+63' . $tail10, 'tail10' => $tail10];
    }

    return ['canonical' => null, 'tail10' => strlen($digits) >= 10 ? substr($digits, -10) : null];
}

/**
 * Check whether email and/or contact_number already exist in patients / users.
 *
 * @return array{email_taken: bool, phone_taken: bool}
 */
function checkRegistrationAvailability(PDO $pdo, string $rawEmail, string $rawPhone): array
{
    $email = strtolower(trim($rawEmail));
    $validEmail = ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false);

    $phoneNorm = regNormalizePhPhone($rawPhone);
    $canonicalPhone = $phoneNorm['canonical'];
    $phoneTail10 = $phoneNorm['tail10'];

    $emailTaken = false;
    $phoneTaken = false;

    if ($validEmail) {
        $stmt = $pdo->prepare("
            SELECT 1
            FROM patients
            WHERE email IS NOT NULL
              AND TRIM(email) <> ''
              AND LOWER(TRIM(email)) = ?
            LIMIT 1
        ");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn()) {
            $emailTaken = true;
        }

        // Also check users table if an email column exists
        if (!$emailTaken) {
            try {
                $uCols = function_exists('dbTableColumns') ? dbTableColumns($pdo, 'users') : [];
                if (in_array('email', $uCols, true)) {
                    $uStmt = $pdo->prepare("
                        SELECT 1
                        FROM users
                        WHERE email IS NOT NULL
                          AND TRIM(email) <> ''
                          AND LOWER(TRIM(email)) = ?
                        LIMIT 1
                    ");
                    $uStmt->execute([$email]);
                    if ($uStmt->fetchColumn()) {
                        $emailTaken = true;
                    }
                }
            } catch (Throwable $ignore) {}
        }
    }

    if ($canonicalPhone !== null || $phoneTail10 !== null) {
        $driver = '';
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Throwable $ignore) {}

        $cleanExpr = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(contact_number, ''), '+', ''), ' ', ''), '-', ''), '(', ''), ')', '')";
        $tailExpr = ($driver === 'sqlite')
            ? "SUBSTR({$cleanExpr}, -10)"
            : "RIGHT({$cleanExpr}, 10)";

        $pStmt = $pdo->prepare("
            SELECT contact_number
            FROM patients
            WHERE contact_number IS NOT NULL
              AND TRIM(contact_number) <> ''
              AND {$tailExpr} = ?
            LIMIT 25
        ");
        $pStmt->execute([$phoneTail10]);
        $rows = $pStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $storedNorm = regNormalizePhPhone((string)($row['contact_number'] ?? ''));
            if ($canonicalPhone !== null && $storedNorm['canonical'] !== null) {
                if ($storedNorm['canonical'] === $canonicalPhone) {
                    $phoneTaken = true;
                    break;
                }
            } elseif ($phoneTail10 !== null && $storedNorm['tail10'] === $phoneTail10) {
                $phoneTaken = true;
                break;
            }
        }
    }

    return [
        'email_taken' => $emailTaken,
        'phone_taken' => $phoneTaken,
    ];
}

// Allow direct inclusion in unit tests without executing HTTP handler
if (PHP_SAPI !== 'cli' || !empty($_SERVER['REQUEST_METHOD'])) {
    require_once __DIR__ . '/config/cors.php';
    require_once __DIR__ . '/config/db.php';

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'POST'], true)) {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
        exit;
    }

    $input = [];
    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $decoded = json_decode((string)$raw, true);
        $input = is_array($decoded) ? $decoded : $_POST;
    } else {
        $input = $_GET;
    }

    $email = (string)($input['email'] ?? '');
    $contactNumber = (string)($input['contact_number'] ?? ($input['phone'] ?? ''));

    try {
        $result = checkRegistrationAvailability($pdo, $email, $contactNumber);
        echo json_encode([
            'success'     => true,
            'email_taken' => $result['email_taken'],
            'phone_taken' => $result['phone_taken'],
        ]);
    } catch (Throwable $e) {
        error_log('[check-registration-availability.php] ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success'     => false,
            'email_taken' => false,
            'phone_taken' => false,
            'message'     => 'Unable to verify availability right now.',
        ]);
    }
    exit;
}

<?php
/**
 * api/patient_register.php
 * Handles New Patient Registration with 3-phase submission:
 * - Hashes password (PASSWORD_BCRYPT)
 * - Saves record with is_verified = 0
 * - Generates secure verification token (bin2hex(random_bytes(32)))
 * - Uses PHPMailer to send email with localhost verification link
 */

header('Content-Type: application/json; charset=utf-8');

// Enable error logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/patient_otp.php';
require_once __DIR__ . '/config/patient_remember.php';
require_once __DIR__ . '/config/settings_helper.php';

// Load environment variables from .env
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($key, $val) = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val, " \t\n\r\0\x0B\"'");
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $val;
            }
        }
    }
}

// Load Composer autoload for PHPMailer
$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Read JSON input or fallback to $_POST
$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

// ── 1. Extract & Sanitize Personal Info (Phase 1) ──────────────────────────
$firstName     = trim($input['first_name'] ?? '');
$lastName      = trim($input['last_name'] ?? '');
$middleInitial = trim($input['middle_initial'] ?? '');
$suffix        = trim((string)($input['suffix'] ?? ''));
$gender        = trim($input['gender'] ?? '');
$birthdate     = trim($input['birthdate'] ?? '');
$age           = isset($input['age']) ? (int)$input['age'] : 0;
$contactNumber = trim($input['contact_number'] ?? '');
$guardianName          = trim($input['guardian_name'] ?? '');
$guardianContactNumber = trim($input['guardian_contact_number'] ?? '');
$email         = trim(strtolower($input['email'] ?? ''));
$address       = trim($input['address'] ?? '');
$bookingFor    = trim($input['booking_for'] ?? 'Myself');
$isDependent   = ($bookingFor === 'Someone Else / Dependent' || $bookingFor === 'someone_else' || !empty($input['booking_for_someone_else']));
$relationshipToPatient = trim($input['relationship_to_patient'] ?? '');
$withCompanion = $isDependent ? 1 : (!empty($input['with_companion']) && in_array(strtolower((string)$input['with_companion']), ['1', 'true', 'yes'], true) ? 1 : 0);

// ── 2. Extract & Sanitize Account Credentials (Phase 2) ───────────────────
$username        = trim((string)($input['username'] ?? ''));
$password        = (string)($input['password'] ?? '');
$confirmPassword = array_key_exists('confirm_password', $input) ? (string)$input['confirm_password'] : null;

// ── 3. Strict Validation ──────────────────────────────────────────────────
$errors = [];

if ($firstName === '') {
    $errors[] = 'First name is required.';
}
if ($lastName === '') {
    $errors[] = 'Last name is required.';
}

// Middle initial & suffix are optional (supports 1–2 letter initials)
if ($middleInitial !== '' && strlen($middleInitial) > 5) {
    $errors[] = 'Middle initial is too long (maximum 5 characters).';
}
if ($suffix !== '' && strlen($suffix) > 10) {
    $errors[] = 'Suffix is too long (maximum 10 characters).';
}

if ($gender === '' || !in_array($gender, ['Male', 'Female', 'Other'], true)) {
    $errors[] = 'Please select a valid gender.';
}

const UNDERAGE_REGISTRATION_MSG = "Patients under 18 years old cannot create an independent online account. Please ask a parent or legal guardian (18+) to register an account and book your appointment using the 'Other Patient / Dependent' option.";

$isUnderage = false;
if ($birthdate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
    $errors[] = 'A valid birthdate (YYYY-MM-DD) is required.';
} else {
    $tz = new DateTimeZone('Asia/Manila');
    $bDate = DateTimeImmutable::createFromFormat('!Y-m-d', $birthdate, $tz);
    $today = new DateTimeImmutable('today', $tz);
    if (!$bDate || $bDate->format('Y-m-d') !== $birthdate) {
        $errors[] = 'A valid birthdate (YYYY-MM-DD) is required.';
    } elseif ($bDate > $today) {
        $errors[] = 'Birthdate cannot be in the future.';
    } else {
        $calculatedAge = (int)$bDate->diff($today)->y;
        $age = $calculatedAge;

        // RA 10173 & hospital minor-consent policy: independent accounts require age 18+
        if ($age < 18) {
            $isUnderage = true;
            $errors[] = UNDERAGE_REGISTRATION_MSG;
        }
    }
}

if ($contactNumber === '') {
    $errors[] = 'Contact number is required.';
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'A valid email address is required.';
}

if ($address === '') {
    $errors[] = 'Home address is required.';
}

if ($isDependent && $relationshipToPatient === '') {
    $errors[] = 'Please select your relationship to the patient.';
}

if ($username === '') {
    $errors[] = 'Username is required.';
} else {
    $usernameErr = validatePatientUsername($pdo, $username);
    if ($usernameErr !== null) {
        $errors[] = $usernameErr;
    }
}

if ($password === '') {
    $errors[] = 'Password is required.';
} elseif (strlen($password) < 8) {
    $errors[] = 'Password must be at least 8 characters.';
} elseif ($confirmPassword !== null && $password !== $confirmPassword) {
    $errors[] = 'Passwords do not match.';
}

if (!empty($errors)) {
    http_response_code(422);
    $errPayload = [
        'success' => false,
        'message' => $isUnderage ? UNDERAGE_REGISTRATION_MSG : implode(' ', $errors),
        'errors'  => $errors
    ];
    if ($isUnderage) {
        $errPayload['code'] = 'UNDERAGE_REGISTRATION';
    }
    echo json_encode($errPayload);
    exit;
}

try {
    // ── 4. Check for Existing Account ─────────────────────────────────────
    $checkStmt = $pdo->prepare("
        SELECT id, patient_id, email, username, contact_number, is_verified
        FROM patients
        WHERE LOWER(email) = :email
           OR (
                contact_number IS NOT NULL AND contact_number <> ''
                AND RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(contact_number, '+', ''), ' ', ''), '-', ''), '(', ''), ')', ''), 10) = :phone
           )
    ");
    $phoneDigits = preg_replace('/\D+/', '', $contactNumber);
    $phoneTail = substr($phoneDigits, -10);
    $checkStmt->execute([':email' => $email, ':phone' => $phoneTail]);
    $matches = $checkStmt->fetchAll(PDO::FETCH_ASSOC);

    $emailHit = null;
    $phoneHit = null;
    foreach ($matches as $row) {
        $sameEmail = strtolower((string)$row['email']) === $email;
        $storedDigits = preg_replace('/\D+/', '', (string)($row['contact_number'] ?? ''));
        $samePhone = $phoneTail !== '' && substr($storedDigits, -10) === $phoneTail;
        if ($sameEmail && !$emailHit) $emailHit = $row;
        if ($samePhone && !$phoneHit) $phoneHit = $row;
    }

    $verifiedEmail = $emailHit && (int)$emailHit['is_verified'] === 1;
    $verifiedPhone = $phoneHit && (int)$phoneHit['is_verified'] === 1;
    if ($verifiedEmail || $verifiedPhone) {
        if ($verifiedEmail && $verifiedPhone) {
            $taken = 'This email and phone number are already registered.';
        } elseif ($verifiedEmail) {
            $taken = 'This email is already registered.';
        } else {
            $taken = 'This phone number is already registered.';
        }
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => $taken . ' An account with this information has already been created. Please sign in.',
            'code'    => 'ALREADY_EXISTS'
        ]);
        exit;
    }

    if ($phoneHit && (!$emailHit || (int)$phoneHit['id'] !== (int)$emailHit['id'])) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'This phone number is already used on an existing account. Please sign in or use a different number.',
            'code'    => 'ALREADY_EXISTS'
        ]);
        exit;
    }

    $existing = $emailHit;
    if ($existing) {
        $patientId = $existing['patient_id'];
        $existingId = $existing['id'];
    } else {
        // Generate formatted Patient ID: PT-YYYY-XXXXX
        $patientId = 'PT-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $existingId = null;
    }

    // ── 5. Verify Username Availability, Hash User Password & Generate Token ──
    $uCheck = $pdo->prepare("SELECT id FROM patients WHERE LOWER(username) = ? AND (? IS NULL OR id <> ?) LIMIT 1");
    $uCheck->execute([strtolower($username), $existingId, $existingId]);
    if ($uCheck->fetchColumn()) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'This username is already taken. Please choose a different username.',
            'code'    => 'USERNAME_TAKEN'
        ]);
        exit;
    }

    $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 11]);
    $token = bin2hex(random_bytes(32)); // 64 hex characters cryptographically secure
    $tokenExpiry = date('Y-m-d H:i:s', strtotime('+24 hours'));

    ensurePatientOtpColumns($pdo);
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpHash = password_hash($otp, PASSWORD_BCRYPT, ['cost' => 10]);
    $otpExpiry = date('Y-m-d H:i:s', strtotime('+30 minutes'));

    // Normalize full name (supports optional 1-2 letter MI and optional suffix)
    $cleanMI = rtrim($middleInitial, '.');
    $nameParts = array_filter([
        $firstName,
        $cleanMI !== '' ? "{$cleanMI}." : '',
        $lastName,
        $suffix
    ], static fn($v) => $v !== '');
    $fullName = trim(implode(' ', $nameParts));

    $cleanGuardianName    = null;
    $cleanGuardianContact = null;

    if ($existingId) {
        $updateStmt = $pdo->prepare("
            UPDATE patients SET
                first_name              = :first_name,
                last_name               = :last_name,
                middle_initial          = :middle_initial,
                full_name               = :full_name,
                gender                  = :gender,
                birthdate               = :birthdate,
                age                     = :age,
                contact_number          = :contact_number,
                guardian_name           = :guardian_name,
                guardian_contact_number = :guardian_contact_number,
                email                   = :email,
                address                 = :address,
                with_companion          = :with_companion,
                username                = :username,
                password                = :password,
                is_verified             = 0,
                verification_token      = :token,
                token_expires_at        = :token_expires_at,
                otp_hash                = :otp_hash,
                otp_expires_at          = :otp_expires_at,
                otp_attempts            = 0,
                updated_at              = NOW()
            WHERE id = :id
        ");
        $updateStmt->execute([
            ':first_name'              => $firstName,
            ':last_name'               => $lastName,
            ':middle_initial'          => $cleanMI,
            ':full_name'               => $fullName,
            ':gender'                  => $gender,
            ':birthdate'               => $birthdate,
            ':age'                     => $age,
            ':contact_number'          => $contactNumber,
            ':guardian_name'           => $cleanGuardianName,
            ':guardian_contact_number' => $cleanGuardianContact,
            ':email'                   => $email,
            ':address'                 => $address,
            ':with_companion'          => $withCompanion,
            ':username'                => $username,
            ':password'                => $passwordHash,
            ':token'                   => $token,
            ':token_expires_at'        => $tokenExpiry,
            ':otp_hash'                => $otpHash,
            ':otp_expires_at'          => $otpExpiry,
            ':id'                      => $existingId
        ]);
        $recordId = $existingId;
    } else {
        $recordId = dbInsertGetId(
            $pdo,
            "INSERT INTO patients (
                patient_id, full_name, first_name, last_name, middle_initial,
                gender, birthdate, age, contact_number, guardian_name, guardian_contact_number,
                email, address, with_companion, relationship_to_patient, username, password, is_verified,
                verification_token, token_expires_at, otp_hash, otp_expires_at, otp_attempts, status, created_at, updated_at
            ) VALUES (
                :patient_id, :full_name, :first_name, :last_name, :middle_initial,
                :gender, :birthdate, :age, :contact_number, :guardian_name, :guardian_contact_number,
                :email, :address, :with_companion, :relationship_to_patient, :username, :password, 0,
                :token, :token_expires_at, :otp_hash, :otp_expires_at, 0, 'registered', NOW(), NOW()
            )",
            [
                ':patient_id'              => $patientId,
                ':full_name'               => $fullName,
                ':first_name'              => $firstName,
                ':last_name'               => $lastName,
                ':middle_initial'          => $cleanMI,
                ':gender'                  => $gender,
                ':birthdate'               => $birthdate,
                ':age'                     => $age,
                ':contact_number'          => $contactNumber,
                ':guardian_name'           => $cleanGuardianName,
                ':guardian_contact_number' => $cleanGuardianContact,
                ':email'                   => $email,
                ':address'                 => $address,
                ':with_companion'          => $withCompanion,
                ':relationship_to_patient' => $relationshipToPatient ?: null,
                ':username'                => $username,
                ':password'                => $passwordHash,
                ':token'                   => $token,
                ':token_expires_at'        => $tokenExpiry,
                ':otp_hash'                => $otpHash,
                ':otp_expires_at'          => $otpExpiry
            ]
        );
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // Clear any previously logged-in patient session so the new registration cannot inherit an old patient
    clearPortalSessionData($pdo, 'patient');
    clearPatientRememberCookies($pdo, true);
    $_SESSION['pending_otp_patient_id'] = (int)$recordId;
    $_SESSION['pending_otp_mode']       = 'verify_only';
    $_SESSION['pending_otp_sent_at']    = time();

    // ── 6. Construct Verification URL (APP_URL / Vercel production URL / local fallback) & Flush Fast Response ─────
    $basePortalUrl   = appBaseUrl();
    $verificationUrl = "{$basePortalUrl}/pages/verify-otp.php?token={$token}";

    $domain = substr(strrchr($email, "@"), 1);
    $webmailUrl = 'https://mail.google.com';
    $providerName = 'Gmail';
    if ($domain === 'yahoo.com' || str_ends_with($domain, '.yahoo.com')) {
        $webmailUrl = 'https://mail.yahoo.com';
        $providerName = 'Yahoo Mail';
    } elseif (in_array($domain, ['outlook.com', 'hotmail.com', 'live.com'], true)) {
        $webmailUrl = 'https://outlook.live.com';
        $providerName = 'Outlook';
    }

    flushJsonAndContinue([
        'success'       => true,
        'message'       => "Registration submitted successfully! Please check your {$providerName} inbox to verify your account.",
        'patient_id'    => $patientId,
        'full_name'     => $fullName,
        'email'         => $email,
        'email_sent'    => true,
        'email_domain'  => $domain,
        'provider_name' => $providerName,
        'webmail_url'   => $webmailUrl
    ]);

    // ── 7. Send Verification Email via PHPMailer (After Response Flushed) ─
    $emailSent = false;
    $emailError = null;

    if (class_exists(PHPMailer::class)) {
        $mail = new PHPMailer(true);
        try {
            $smtpHost   = (string) envValue('SMTP_HOST', 'smtp.gmail.com');
            $smtpPort   = (int) envValue('SMTP_PORT', '587');
            $smtpUser   = trim((string) envValue('SMTP_USER', ''));
            $smtpPass   = trim((string) envValue('SMTP_PASS', ''));
            $smtpSecure = strtolower(trim((string) envValue('SMTP_SECURE', 'tls')));

            if (!empty($smtpUser) && !empty($smtpPass)) {
                $mail->isSMTP();
                $mail->Timeout    = 5;
                $mail->Timelimit  = 5;
                $mail->Host       = $smtpHost;
                $mail->SMTPAuth   = true;
                $mail->Username   = $smtpUser;
                $mail->Password   = $smtpPass;
                $mail->Port       = $smtpPort;
                if ($smtpSecure === 'ssl') {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                } else {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                }
                $mail->SMTPOptions = [
                    'ssl' => [
                        'verify_peer'       => false,
                        'verify_peer_name'  => false,
                        'allow_self_signed' => true
                    ]
                ];
                $fromEmail = (string) envValue('SMTP_FROM_EMAIL', $smtpUser);
                $fromName  = trim((string) envValue('SMTP_FROM_NAME', 'MMWGH LINGKOD Portal'), "\"'");
                $mail->setFrom($fromEmail, $fromName);
            } else {
                // Fallback to PHP mail transport
                $mail->isMail();
                $mail->setFrom('no-reply@mmwgh.gov.ph', 'MMWGH LINGKOD Portal');
            }

            $mail->addAddress($email, $fullName);
            $mail->addReplyTo('support@mmwgh.gov.ph', 'MMWGH Support');

            $loginPortalUrl = "{$basePortalUrl}/pages/patient-login.php";

            $mail->CharSet = 'UTF-8';
            $mail->isHTML(true);
            $mail->Subject = 'Verify Your MMWGH LINGKOD Patient Portal Account';

            $safeName = htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8');
            $safePid  = htmlspecialchars($patientId, ENT_QUOTES, 'UTF-8');
            $safeUser = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
            $safeMail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
            $safeOtp  = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
            $safeVerifyUrl = htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8');
            $safeLoginUrl  = htmlspecialchars($loginPortalUrl, ENT_QUOTES, 'UTF-8');

            $mail->Body = '<!DOCTYPE html><html lang="en"><body style="margin:0;padding:28px 16px;background:#f4f7f5;font-family:Inter,Arial,Helvetica,sans-serif;color:#0f172a;">'
                . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;">'
                . '<tr><td style="padding:28px 28px 24px;">'
                . '<p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#166534;">MMWGH LINGKOD Patient Portal</p>'
                . '<h1 style="margin:0 0 12px;font-size:20px;font-weight:700;color:#0f172a;">Verify Your Account</h1>'
                . '<p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#334155;">Hello ' . $safeName . ', thank you for registering with the MMWGH LINGKOD Patient Portal.</p>'
                . '<div style="margin:0 0 18px;padding:18px 16px;background:#dcfce7;border:2px solid #16a34a;border-radius:10px;text-align:center;">'
                . '<div style="font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:#166534;margin-bottom:6px;">6-Digit Verification Code</div>'
                . '<strong style="display:inline-block;padding:6px 14px;background:#fef08a;border-radius:8px;font-family:\'Courier New\',Courier,monospace;font-size:32px;font-weight:800;letter-spacing:0.28em;color:#14532d;">' . $safeOtp . '</strong>'
                . '</div>'
                . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;font-size:13px;color:#334155;">'
                . '<tr><td style="padding:10px 14px;"><strong>Patient ID:</strong> ' . $safePid . '<br><strong>Username:</strong> ' . $safeUser . '<br><strong>Email:</strong> ' . $safeMail . '</td></tr>'
                . '</table>'
                . '<p style="margin:0 0 18px;text-align:center;">'
                . '<a href="' . $safeVerifyUrl . '" style="display:inline-block;padding:11px 22px;background:#166534;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;border-radius:8px;">Verify Account</a>'
                . '</p>'
                . '<p style="margin:0 0 10px;font-size:12px;line-height:1.5;color:#475569;">Or copy this verification link: <a href="' . $safeVerifyUrl . '" style="color:#166534;word-break:break-all;">' . $safeVerifyUrl . '</a></p>'
                . '<p style="margin:0 0 14px;font-size:12px;line-height:1.5;color:#64748b;">After verifying, sign in at <a href="' . $safeLoginUrl . '" style="color:#166534;">' . $safeLoginUrl . '</a>. This link expires in 24 hours.</p>'
                . '<p style="margin:0;padding-top:14px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">Mariveles Mental Wellness and General Hospital &middot; Mariveles, Bataan, Philippines</p>'
                . '</td></tr></table></body></html>';

            $mail->AltBody = "MMWGH LINGKOD Patient Portal\n\n"
                . "Hello {$fullName},\n\n"
                . "Thank you for registering with the MMWGH LINGKOD Patient Portal.\n\n"
                . "Patient ID: {$patientId}\n"
                . "Username: {$username}\n"
                . "Email: {$email}\n"
                . "6-Digit Verification Code: {$otp}\n\n"
                . "Verify your account:\n{$verificationUrl}\n\n"
                . "After verifying, sign in with your username and password:\n{$loginPortalUrl}\n\n"
                . "Note: This verification link expires in 24 hours. If you did not initiate this registration, please disregard this email.\n\n"
                . "Mariveles Mental Wellness and General Hospital\n"
                . "Mariveles, Bataan, Philippines";

            // Suppress unhandled socket warnings if local MTA is unavailable
            @$mail->send();
            $emailSent = true;
        } catch (Exception $e) {
            $emailError = $e->getMessage();
            error_log("PHPMailer error: " . $emailError);
        }
    } else {
        $emailError = 'PHPMailer class not available';
    }

    // Always log the generated verification link (Vercel runtime logs in cloud, local file on XAMPP)
    $logEntry = sprintf(
        "[%s] Patient: %s (%s) | ID: %s | Verify URL: %s | Email Sent: %s",
        date('Y-m-d H:i:s'),
        $fullName,
        $email,
        $patientId,
        $verificationUrl,
        $emailSent ? 'YES' : 'NO (' . ($emailError ?? 'none') . ')'
    );
    if (getenv('VERCEL') === '1') {
        error_log($logEntry);
    } else {
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        @file_put_contents($logDir . '/sent_verification_emails.log', $logEntry . "\n", FILE_APPEND);
    }
} catch (PDOException $e) {
    http_response_code(500);
    error_log("Registration database error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'A database error occurred while registering your account. Please try again later.'
    ]);
}


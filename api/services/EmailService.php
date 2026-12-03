<?php
declare(strict_types=1);

/**
 * api/services/EmailService.php
 * Automated Email Notification Service for MMWGH LINGKOD.
 * 
 * CRITICAL PRIVACY RULE:
 * Because this is a mental wellness and general hospital, we strictly comply with data privacy laws.
 * NEVER include department name, doctor's name, chief complaint, or diagnosis in any notification.
 * Content is strictly logistical (Patient Name, Date, Time, Reference ID, Outpatient Triage instructions).
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class EmailService
{
    /**
     * Build configured PHPMailer instance using SMTP credentials
     */
    private static function getMailer(): PHPMailer
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();

        $envFile = __DIR__ . '/../../.env';
        if (file_exists($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
                [$k, $v] = array_map('trim', explode('=', $line, 2));
                if (getenv($k) === false && !isset($_ENV[$k])) {
                    $_ENV[$k] = $v;
                    putenv("$k=$v");
                }
            }
        }

        $envGet = static function (string $key, string $default = ''): string {
            $v = getenv($key);
            if ($v !== false && $v !== '') return trim($v, "\"' ");
            return isset($_ENV[$key]) && $_ENV[$key] !== '' ? trim((string)$_ENV[$key], "\"' ") : $default;
        };

        $mail->Host       = $envGet('SMTP_HOST', 'smtp.gmail.com');
        $mail->SMTPAuth   = true;
        $mail->Username   = $envGet('SMTP_USER', '');
        $mail->Password   = $envGet('SMTP_PASS', '');
        $secure           = strtolower($envGet('SMTP_SECURE', 'tls'));
        $mail->SMTPSecure = ($secure === 'ssl' || $secure === 'smtps')
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)$envGet('SMTP_PORT', '587');
        $mail->Timeout    = 8;
        $mail->CharSet    = 'UTF-8';

        $fromEmail = $envGet('SMTP_FROM_EMAIL', $mail->Username ?: 'no-reply@mmwgh.gov.ph');
        $fromName  = $envGet('SMTP_FROM_NAME', 'MMWGH LINGKOD Hospital Portal');
        $mail->setFrom($fromEmail, $fromName);

        // Enforce strict TLS peer verification by default (opt-in SMTP_ALLOW_SELF_SIGNED=true only for local dev)
        if (strtolower($envGet('SMTP_ALLOW_SELF_SIGNED', 'false')) === 'true') {
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer'       => false,
                    'verify_peer_name'  => false,
                    'allow_self_signed' => true,
                ],
            ];
        }

        return $mail;
    }

    /**
     * Send logistical notification email
     *
     * @param string $toEmail Recipient email address
     * @param string $patientName Patient full name
     * @param string $date Formatted date (e.g. 'Nov 12, 2026')
     * @param string $time Formatted arrival time (e.g. '8:00 AM')
     * @param string $referenceId Appointment reference ID (e.g. 'PT-2026-085')
     * @param string $type Template variant ('confirmed' | '1day' | 'dayof')
     * @return bool True if sent successfully, false otherwise
     */
    public static function sendAppointmentEmail(
        string $toEmail,
        string $patientName,
        string $date,
        string $time,
        string $referenceId,
        string $type = 'confirmed',
        string $consultationMode = 'Face-to-Face'
    ): bool {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            error_log("[EmailService] Invalid recipient email address: {$toEmail}");
            return false;
        }

        $isTeleconsult = strcasecmp(trim($consultationMode), 'Teleconsultation') === 0;

        $config = match ($type) {
            '1day' => [
                'subject'  => ($isTeleconsult ? 'Teleconsultation Reminder for Tomorrow' : 'Appointment Reminder for Tomorrow') . ' - MMWGH LINGKOD',
                'badge'    => $isTeleconsult ? 'TELECONSULTATION TOMORROW' : 'SCHEDULED VISIT TOMORROW',
                'badge_bg' => '#fef3c7',
                'badge_fg' => '#b45309',
                'headline' => $isTeleconsult ? 'Reminder: Your Teleconsultation is Tomorrow' : 'Reminder: Your Hospital Visit is Tomorrow',
                'intro'    => $isTeleconsult
                    ? 'This is an automated reminder regarding your upcoming online teleconsultation scheduled for tomorrow.'
                    : 'This is an automated reminder regarding your upcoming hospital appointment scheduled for tomorrow.',
            ],
            'dayof' => [
                'subject'  => ($isTeleconsult ? 'Teleconsultation Notice Today' : 'Appointment Notice Today') . ' - MMWGH LINGKOD',
                'badge'    => $isTeleconsult ? 'TELECONSULTATION TODAY' : 'VISIT NOTICE TODAY',
                'badge_bg' => '#fee2e2',
                'badge_fg' => '#b91c1c',
                'headline' => $isTeleconsult ? 'Notice: Your Teleconsultation is Scheduled Today' : 'Notice: Your Hospital Visit is Scheduled Today',
                'intro'    => $isTeleconsult
                    ? 'Your confirmed teleconsultation is scheduled soon. Please sign in to your Patient Portal for session access details.'
                    : 'Your confirmed hospital visit is scheduled within the next 2 hours. Please prepare for your arrival.',
            ],
            default => [
                'subject'  => ($isTeleconsult ? 'Teleconsultation Confirmed' : 'Appointment Confirmed') . ' - MMWGH LINGKOD',
                'badge'    => $isTeleconsult ? 'TELECONSULTATION CONFIRMED' : 'BOOKING CONFIRMED',
                'badge_bg' => '#dcfce7',
                'badge_fg' => '#15803d',
                'headline' => $isTeleconsult ? 'Your Teleconsultation is Confirmed' : 'Your Hospital Appointment is Confirmed',
                'intro'    => $isTeleconsult
                    ? 'Your teleconsultation schedule has been reviewed and confirmed by hospital outpatient administration.'
                    : 'Your appointment schedule has been reviewed and confirmed by hospital outpatient administration.',
            ],
        };

        $timeRowLabel = $isTeleconsult ? 'Teleconsultation Schedule' : 'Clinic Arrival Time';
        $instructionsHeading = $isTeleconsult ? 'Teleconsultation Instructions' : 'Arrival Instructions';
        $modeLabel = $isTeleconsult ? 'Teleconsultation (Online)' : 'Face-to-Face (On-Site)';
        $plainInstructions = $isTeleconsult
            ? "This visit will be conducted remotely via Teleconsultation. Sign in to your MMWGH Patient Portal using Reference ID {$referenceId} to view your meeting link or clinic call instructions, and keep your registered mobile number reachable during your scheduled block."
            : "Upon arrival at Mariveles Mental Wellness and General Hospital, proceed to the Outpatient Triage Desk and present Reference ID {$referenceId} along with a valid ID.";

        $plainIntro = trim(strip_tags((string)($config['intro'] ?? '')));
        $plainBody = "MMWGH LINGKOD Outpatient Portal\n"
            . "{$config['headline']}\n\n"
            . "Hello {$patientName},\n\n"
            . ($plainIntro !== '' ? "{$plainIntro}\n\n" : '')
            . "Reference ID: {$referenceId}\n"
            . "Scheduled Date: {$date}\n"
            . "{$timeRowLabel}: {$time}\n"
            . "Consultation Mode: {$modeLabel}\n\n"
            . "{$plainInstructions}\n\n"
            . "Data Privacy Notice (R.A. 10173): Clinical details, department assignments, attending physicians, and consultation notes are kept strictly confidential and are viewable only inside your authenticated Patient Portal. This is an automated message; please do not reply.\n\n"
            . "Mariveles Mental Wellness and General Hospital\n"
            . "P. Monroe St., Brgy. Poblacion, Mariveles, Bataan | OPU-Medical: (047) 935-4645";

        try {
            $mail = self::getMailer();
            $mail->addAddress($toEmail, $patientName);
            $mail->Subject = $config['subject'];
            $mail->isHTML(false);
            $mail->Body = $plainBody;

            $mail->send();
            return true;
        } catch (\Throwable $e) {
            error_log("[EmailService] Failed to send email to {$toEmail}: " . $e->getMessage());
            return false;
        }
    }
}


<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function create_mailer_instance(): ?\PHPMailer\PHPMailer\PHPMailer
{
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!file_exists($autoload)) {
        error_log('PHPMailer is not installed. Skipping email send.');
        return null;
    }
    require_once $autoload;

    $host = getenv('SMTP_HOST') ?: '';
    $username = getenv('SMTP_USERNAME') ?: '';
    $password = getenv('SMTP_PASSWORD') ?: '';
    $port = (int)(getenv('SMTP_PORT') ?: 587);
    $fromAddress = getenv('SMTP_FROM_ADDRESS') ?: '';
    $fromName = getenv('SMTP_FROM_NAME') ?: 'Enrollment Office';
    $secure = strtolower((string)(getenv('SMTP_SECURE') ?: 'tls'));

    if ($host === '' || $username === '' || $password === '' || $fromAddress === '') {
        error_log('SMTP is not configured. Skipping email send.');
        return null;
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->SMTPAuth = true;
    $mail->Username = $username;
    $mail->Password = $password;
    $mail->Port = $port;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($fromAddress, $fromName);

    if ($secure === 'ssl') {
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    } else {
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    }

    return $mail;
}

function send_email_message(string $to, string $subject, string $htmlBody, string $textBody): bool
{
    $mail = create_mailer_instance();
    if (!$mail) {
        return false;
    }

    try {
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $textBody;
        $mail->send();
        return true;
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        error_log('Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

function send_verification_email(string $to, string $firstName, string $verificationUrl, int $ttlMinutes): bool
{
    $safeFirstName = htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8');

    $subject = 'Verify Your Enrollment Email';
    $html = "<p>Hi {$safeFirstName},</p>"
        . "<p>Thank you for enrolling. Please verify your email address by clicking the button below.</p>"
        . "<p><a href=\"{$safeUrl}\" style=\"display:inline-block;padding:10px 14px;background:#1d4ed8;color:#fff;text-decoration:none;border-radius:6px;\">Verify Email</a></p>"
        . "<p>This link expires in {$ttlMinutes} minutes.</p>"
        . "<p>If you did not submit this enrollment, please ignore this email.</p>"
        . "<p>- Enrollment Office</p>";

    $text = "Hi {$firstName}, verify your enrollment email: {$verificationUrl}. "
        . "This link expires in {$ttlMinutes} minutes.";

    return send_email_message($to, $subject, $html, $text);
}

function send_account_verification_email(string $to, string $firstName, string $verificationUrl, int $ttlMinutes): bool
{
    $safeFirstName = htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8');

    $subject = 'Verify Your Account Email';
    $html = "<p>Hi {$safeFirstName},</p>"
        . "<p>Welcome to the enrollment system. Please verify your account email by clicking below.</p>"
        . "<p><a href=\"{$safeUrl}\" style=\"display:inline-block;padding:10px 14px;background:#1d4ed8;color:#fff;text-decoration:none;border-radius:6px;\">Verify Account</a></p>"
        . "<p>This link expires in {$ttlMinutes} minutes.</p>"
        . "<p>If you did not create this account, you can ignore this email.</p>"
        . "<p>- Enrollment Office</p>";

    $text = "Hi {$firstName}, verify your account email: {$verificationUrl}. "
        . "This link expires in {$ttlMinutes} minutes.";

    return send_email_message($to, $subject, $html, $text);
}

function send_registration_code_email(string $to, string $code, int $ttlMinutes): bool
{
    $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

    $subject = 'Your Student Registration Verification Code';
    $html = "<p>Hi,</p>"
        . "<p>Your verification code is:</p>"
        . "<p style=\"font-size:24px;font-weight:700;letter-spacing:4px;\">{$safeCode}</p>"
        . "<p>This code expires in {$ttlMinutes} minutes.</p>"
        . "<p>If you did not request this code, ignore this email.</p>"
        . "<p>- Enrollment Office</p>";

    $text = "Your student registration verification code is {$code}. "
        . "It expires in {$ttlMinutes} minutes.";

    return send_email_message($to, $subject, $html, $text);
}

function send_status_email(string $to, string $firstName, string $status, ?string $note = null): bool
{
    $safeFirstName = htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8');
    $safeStatus = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
    $safeNote = $note !== null ? htmlspecialchars($note, ENT_QUOTES, 'UTF-8') : '';

    $subject = ($status === 'approved') ? 'Enrollment Approved - Action Required' : 'Enrollment Status Update';
    $html = "<p>Hi {$safeFirstName},</p>";

    if ($status === 'approved') {
        $html .= '<p>Your enrollment has been <strong>approved</strong>.</p>';
        $html .= '<p>You can view this email from any phone, tablet, or computer linked to your email account.</p>';
        $html .= '<p>Please watch for your next instructions from the Enrollment Office.</p>';
    } elseif ($status === 'rejected') {
        $html .= '<p>Your enrollment has been <strong>rejected</strong>. You may contact the school for clarification.</p>';
    } else {
        $html .= "<p>Your enrollment status is now <strong>{$safeStatus}</strong>.</p>";
    }
    if ($safeNote !== '') {
        $html .= "<p><strong>Admin note:</strong> {$safeNote}</p>";
    }
    $html .= '<p>- Enrollment Office</p>';

    $text = "Hi {$firstName}, your enrollment status is now {$status}.";
    if ($note !== null && trim($note) !== '') {
        $text .= ' Note: ' . trim($note);
    }
    return send_email_message($to, $subject, $html, $text);
}

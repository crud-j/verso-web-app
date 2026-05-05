<?php
// backend/mailer.php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Make sure you have run 'composer require phpmailer/phpmailer'
require_once __DIR__ . '/vendor/autoload.php';

function send_email(string $to, string $recipient_name, string $subject, string $htmlBody, string $altBody = ''): bool
{
    $mail = new PHPMailer(true);

    try {
        // --- Server settings ---
        // These are now loaded from your .env file via config.php
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = SMTP_PORT;

        // --- Recipients ---
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addAddress($to, $recipient_name);

        // --- Content ---
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $altBody ?: strip_tags($htmlBody);

        $mail->send();
        return true;
    } catch (Exception $e) {
        // Log the error instead of showing it to the user
        // Prepending with [MAILER_ERROR] makes it easier to search logs.
        error_log("[MAILER_ERROR] Failed to send email to {$to} with subject '{$subject}'. Error: {$mail->ErrorInfo}");
        // Re-throw the exception so the calling function knows it failed.
        throw new Exception("Mailer Error: {$mail->ErrorInfo}");
    }
}
<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/env.php';

function nbbtmMailerEnv($key, $default = '') {
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    return (is_string($value) && $value !== '') ? $value : $default;
}

/**
 * Send an email via Brevo SMTP with dynamic recipients, senders, and attachments.
 *
 * @param string      $toEmail
 * @param string      $toName
 * @param string      $subject
 * @param string      $htmlContent
 * @param array       $attachments        Array of file paths or [['path' => '...', 'name' => '...']]
 * @param string|null $customSenderEmail  Optional sender address (defaults to .env FROM_EMAIL)
 * @param string|null $customSenderName   Optional sender display name (defaults to .env FROM_NAME)
 * @return array ['success' => bool, 'error' => string|null]
 */
function sendEmail($toEmail, $toName, $subject, $htmlContent, $attachments = [], $customSenderEmail = null, $customSenderName = null) {
    $mail = new PHPMailer(true);

    try {
        // Brevo SMTP Server Configuration
        $mail->isSMTP();
        $mail->Host       = $_ENV['BREVO_SMTP_HOST'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $_ENV['BREVO_SMTP_USER'];
        $mail->Password   = $_ENV['BREVO_SMTP_KEY'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = (int)$_ENV['BREVO_SMTP_PORT'];

        // Sender Configuration (Dynamic with fallback to .env)
        $senderEmail = $customSenderEmail ?: $_ENV['FROM_EMAIL'];
        $senderName  = $customSenderName  ?: $_ENV['FROM_NAME'];
        $mail->setFrom($senderEmail, $senderName);

        // Recipient Configuration
        $mail->addAddress($toEmail, $toName);

        // Process File Attachments
        if (!empty($attachments)) {
            foreach ($attachments as $attachment) {
                if (is_array($attachment) && isset($attachment['path'])) {
                    $customName = $attachment['name'] ?? '';
                    $mail->addAttachment($attachment['path'], $customName);
                } elseif (is_string($attachment) && file_exists($attachment)) {
                    $mail->addAttachment($attachment);
                }
            }
        }

        // Message Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlContent;
        $mail->AltBody = strip_tags($htmlContent);

        $mail->send();
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $mail->ErrorInfo];
    }
}
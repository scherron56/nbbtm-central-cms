php <<'PHP'
<?php
require '/var/www/html/include/send_email.php';

foreach (['BREVO_SMTP_HOST', 'BREVO_SMTP_PORT', 'BREVO_SMTP_USER', 'BREVO_SMTP_KEY'] as $key) {
    if (empty($_ENV[$key])) {
        exit("Missing setting: $key\n");
    }
}

$mail = new PHPMailer\PHPMailer\PHPMailer(true);
$mail->isSMTP();
$mail->Host = $_ENV['BREVO_SMTP_HOST'];
$mail->Port = (int) $_ENV['BREVO_SMTP_PORT'];
$mail->SMTPAuth = true;
$mail->Username = $_ENV['BREVO_SMTP_USER'];
$mail->Password = $_ENV['BREVO_SMTP_KEY'];
$mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
$mail->SMTPDebug = 2;

$authStarted = false;
$mail->Debugoutput = function ($line) use (&$authStarted) {
    if (strpos($line, 'CLIENT -> SERVER: AUTH ') !== false) {
        $authStarted = true;
        echo "Authentication started\n";
    }
    if ($authStarted && preg_match('/SERVER -> CLIENT:\s*([45]\d\d)(?:[ -](\d\.\d{1,3}\.\d{1,3}))?/', $line, $match)) {
        echo 'Server response: ' . trim(substr($line, strpos($line, 'SERVER -> CLIENT:') + strlen('SERVER -> CLIENT:'))) . "\n";
    }
};

try {
    $mail->smtpConnect();
    echo "Authentication succeeded\n";
    $mail->smtpClose();
} catch (Throwable $e) {
    echo "Connection or authentication failed\n";
}

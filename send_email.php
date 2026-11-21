<?php
// Backward-compatible entry point. Mailer pages should use the shared
// implementation so SMTP, CC, BCC, attachments, and environment loading stay consistent.
require_once __DIR__ . '/include/send_email.php';
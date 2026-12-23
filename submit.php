<?php
require_once __DIR__ . '/manage/config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/manage/lib/phpmailer/Exception.php';
require_once __DIR__ . '/manage/lib/phpmailer/PHPMailer.php';
require_once __DIR__ . '/manage/lib/phpmailer/SMTP.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Sanitize inputs
$service = trim($_POST['service'] ?? '');
$name    = trim($_POST['name']    ?? '');
$phone   = trim($_POST['phone']   ?? '');
$email   = trim($_POST['email']   ?? '');
$address = trim($_POST['address'] ?? '');
$message = trim($_POST['message'] ?? '');

// Basic validation
$errors = [];
if ($service === '') $errors[] = 'Please select a service.';
if ($name === '')    $errors[] = 'Name is required.';
if ($phone === '')   $errors[] = 'Phone number is required.';

if (!empty($errors)) {
    echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// Save to database
try {
    $db   = getDB();
    $stmt = $db->prepare("INSERT INTO quote_requests (service, name, phone, email, address, message) VALUES (?,?,?,?,?,?)");
    $stmt->execute([$service, $name, $phone, $email, $address, $message]);
    $requestId = (int)$db->lastInsertId();
} catch (\Throwable $e) {
    error_log('Quote save error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Could not save your request. Please call us directly.']);
    exit;
}

// Reply to the browser now so a slow or unavailable mail server can't hang the form
ignore_user_abort(true);
set_time_limit(60);
$body = json_encode(['success' => true]);
header('Content-Length: ' . strlen($body));
header('Connection: close');
echo $body;
while (ob_get_level() > 0) ob_end_flush();
flush();
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

// Send email notification and remember the result
$mail        = null;
$emailStatus = 'sent';
$emailError  = null;
try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port       = SMTP_PORT;
    $mail->Timeout    = 10;

    $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
    $mail->addAddress(NOTIFY_EMAIL);
    $mail->addReplyTo($email ?: SMTP_FROM, $name);

    $mail->isHTML(true);
    $mail->Subject = 'New Quote Request: ' . $service;
    $mail->Body    = '
        <div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #e1e8f1;border-radius:8px;overflow:hidden">
            <div style="background:#031329;padding:20px 24px">
                <h2 style="color:#fff;margin:0;font-size:20px">New Quote Request</h2>
                <p style="color:#21a5ff;margin:4px 0 0;font-size:13px">Scags Exterior Services Website</p>
            </div>
            <div style="padding:24px">
                <table style="width:100%;border-collapse:collapse;font-size:15px">
                    <tr><td style="padding:8px 0;color:#666;width:120px">Service</td><td style="padding:8px 0;font-weight:bold">' . htmlspecialchars($service) . '</td></tr>
                    <tr><td style="padding:8px 0;color:#666">Name</td><td style="padding:8px 0">' . htmlspecialchars($name) . '</td></tr>
                    <tr><td style="padding:8px 0;color:#666">Phone</td><td style="padding:8px 0"><a href="tel:' . htmlspecialchars($phone) . '">' . htmlspecialchars($phone) . '</a></td></tr>
                    <tr><td style="padding:8px 0;color:#666">Email</td><td style="padding:8px 0">' . ($email ? '<a href="mailto:' . htmlspecialchars($email) . '">' . htmlspecialchars($email) . '</a>' : '—') . '</td></tr>
                    <tr><td style="padding:8px 0;color:#666">Address</td><td style="padding:8px 0">' . ($address ? htmlspecialchars($address) : '—') . '</td></tr>
                    <tr><td style="padding:8px 0;color:#666;vertical-align:top">Message</td><td style="padding:8px 0">' . ($message ? nl2br(htmlspecialchars($message)) : '—') . '</td></tr>
                </table>
            </div>
            <div style="background:#f4f7fb;padding:14px 24px;font-size:12px;color:#888">
                Submitted ' . date('M j, Y g:i A') . ' · Scags Exterior Services
            </div>
        </div>
    ';
    $mail->AltBody = "New quote request\n\nService: $service\nName: $name\nPhone: $phone\nEmail: $email\nAddress: $address\n\nMessage:\n$message";

    $mail->send();
} catch (\Throwable $e) {
    // Email failed but submission was saved — the visitor already got a success response
    $emailStatus = 'failed';
    $emailError  = substr(($mail ? $mail->ErrorInfo : '') ?: $e->getMessage(), 0, 255);
    error_log('PHPMailer error: ' . $emailError);
}

// Store the result so it shows on the inquiry page. A failure here (for example, a database
// that has not had migration 003 yet) must never affect the form, so it is only logged.
try {
    $db->prepare("UPDATE quote_requests SET email_status = ?, email_error = ?, email_attempted_at = NOW() WHERE id = ?")
       ->execute([$emailStatus, $emailError, $requestId]);
} catch (\Throwable $e) {
    error_log('Could not record email status for inquiry ' . $requestId . ': ' . $e->getMessage());
}

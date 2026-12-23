<?php
// Emailing an invoice to the customer, and recording whether each attempt worked.
// Every attempt (sent or failed) is stored in invoice_emails; the newest row is the invoice's
// email status. An invoice with no rows has not been emailed.

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/invoices.php';
require_once __DIR__ . '/phpmailer/Exception.php';
require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';

// A configured mailer. Uses the SMTP_* settings in config.php. Optional SMTP_SECURE:
// 'ssl' (default, port 465), 'tls' (STARTTLS, usually port 587) or 'none'.
function newInvoiceMailer(): PHPMailer {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host     = SMTP_HOST;
    $mail->Port     = SMTP_PORT;
    $mail->SMTPAuth = true;
    $mail->Username = SMTP_USER;
    $mail->Password = SMTP_PASS;
    $mail->Timeout  = 10;      // seconds; the admin is waiting on this page
    $mail->CharSet  = 'UTF-8';
    $secure = defined('SMTP_SECURE') ? strtolower((string)SMTP_SECURE) : 'ssl';
    if ($secure === 'tls') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    } elseif ($secure === 'none' || $secure === '') {
        $mail->SMTPSecure  = '';
        $mail->SMTPAutoTLS = false;
    } else {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    }
    $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
    return $mail;
}

// Attempts for an invoice, newest first, with the name of whoever sent each one.
function invoiceEmailLog(PDO $db, int $invoiceId): array {
    $stmt = $db->prepare("SELECT ie.*, u.name AS sent_by_name FROM invoice_emails ie
                          LEFT JOIN users u ON u.id = ie.sent_by
                          WHERE ie.invoice_id = ? ORDER BY ie.id DESC");
    $stmt->execute([$invoiceId]);
    return $stmt->fetchAll();
}

// [label, bootstrap colour] from a status value: 'sent', 'failed', or null for never emailed.
function invoiceEmailBadge(?string $status): array {
    if ($status === 'sent')   return ['Emailed', 'success'];
    if ($status === 'failed') return ['Email failed', 'danger'];
    return ['Not emailed', 'secondary'];
}

function invoiceEmailSubject(array $inv): string {
    return 'Invoice ' . $inv['invoice_number'] . ' from ' . invoiceCompany()['name'];
}

// Plain-text and HTML bodies. $message is an optional personal note from the sender.
function buildInvoiceEmail(array $inv, array $items, string $message): array {
    $co      = invoiceCompany();
    $h       = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $name    = customerDisplayName($inv);
    $paid    = $inv['status'] === 'paid';
    $showLoc = false;
    foreach ($items as $it) if ($it['location_name']) $showLoc = true;
    $taxLine = (float)$inv['tax_rate'] > 0
        ? 'Tax (' . rtrim(rtrim(number_format((float)$inv['tax_rate'], 2), '0'), '.') . '%)' : '';
    $date    = fn($d) => date('M j, Y', strtotime($d));

    // ---- plain text
    $t  = "Hello $name,\n\n";
    if (trim($message) !== '') $t .= trim($message) . "\n\n";
    $t .= $paid ? "Receipt for invoice {$inv['invoice_number']} (paid in full).\n" : "Here is invoice {$inv['invoice_number']} from {$co['name']}.\n";
    $t .= 'Invoice date: ' . $date($inv['issue_date']) . "\n";
    if (!$paid && $inv['due_date']) $t .= 'Due date: ' . $date($inv['due_date']) . "\n";
    $t .= "\n";
    foreach ($items as $it) {
        $t .= ($it['job_date'] ? $date($it['job_date']) . '  ' : '') . $it['description']
            . ($it['location_name'] ? ' (' . $it['location_name'] . ')' : '') . '  ' . money($it['amount']) . "\n";
    }
    $t .= "\nSubtotal: " . money($inv['subtotal']) . "\n";
    if ($taxLine) $t .= $taxLine . ': ' . money($inv['tax_amount']) . "\n";
    $t .= ($paid ? 'Total paid: ' : 'Total due: ') . money($inv['total']) . "\n";
    if ($inv['notes']) $t .= "\n" . $inv['notes'] . "\n";
    $t .= "\nThank you for your business.\n{$co['name']}\n{$co['phone']}" . ($co['email'] ? ' · ' . $co['email'] : '') . "\n";

    // ---- HTML
    $rows = '';
    foreach ($items as $it) {
        $rows .= '<tr>'
            . '<td style="padding:9px 8px;border-bottom:1px solid #e3e9f1;white-space:nowrap;color:#5c6b7f">' . ($it['job_date'] ? $h($date($it['job_date'])) : '') . '</td>'
            . '<td style="padding:9px 8px;border-bottom:1px solid #e3e9f1">' . $h($it['description'])
            . ($showLoc && $it['location_name'] ? '<div style="color:#5c6b7f;font-size:12px">' . $h($it['location_name']) . '</div>' : '') . '</td>'
            . '<td style="padding:9px 8px;border-bottom:1px solid #e3e9f1;text-align:right;white-space:nowrap">' . $h(money($it['amount'])) . '</td>'
            . '</tr>';
    }
    $tot = fn($label, $value, $bold = false) => '<tr><td colspan="2" style="padding:5px 8px;text-align:right;color:#5c6b7f' . ($bold ? ';font-size:16px;font-weight:bold;color:#031329;border-top:2px solid #031329' : '') . '">' . $h($label)
        . '</td><td style="padding:5px 8px;text-align:right;white-space:nowrap' . ($bold ? ';font-size:16px;font-weight:bold;border-top:2px solid #031329' : '') . '">' . $h($value) . '</td></tr>';

    $html = '<div style="font-family:Arial,sans-serif;max-width:640px;margin:auto;border:1px solid #e1e8f1;border-radius:8px;overflow:hidden;color:#1b2a3d">'
        . '<div style="background:#031329;padding:20px 24px">'
        . '<h2 style="color:#fff;margin:0;font-size:20px">' . ($paid ? 'Receipt' : 'Invoice') . ' ' . $h($inv['invoice_number']) . '</h2>'
        . '<p style="color:#21a5ff;margin:4px 0 0;font-size:13px">' . $h($co['name']) . '</p></div>'
        . '<div style="padding:24px">'
        . '<p style="margin:0 0 14px">Hello ' . $h($name) . ',</p>'
        . (trim($message) !== '' ? '<p style="margin:0 0 16px">' . nl2br($h(trim($message))) . '</p>' : '')
        . '<p style="margin:0 0 16px;color:#5c6b7f;font-size:14px">Invoice date: ' . $h($date($inv['issue_date']))
        . (!$paid && $inv['due_date'] ? ' &nbsp;·&nbsp; <strong style="color:#1b2a3d">Due: ' . $h($date($inv['due_date'])) . '</strong>' : '')
        . ($paid ? ' &nbsp;·&nbsp; <strong style="color:#1a8f4a">PAID ' . $h($date($inv['paid_date'])) . '</strong>' : '') . '</p>'
        . '<table style="width:100%;border-collapse:collapse;font-size:14px"><thead><tr>'
        . '<th style="text-align:left;padding:8px;background:#f2f6fb;font-size:12px;color:#41536b">DATE</th>'
        . '<th style="text-align:left;padding:8px;background:#f2f6fb;font-size:12px;color:#41536b">DESCRIPTION</th>'
        . '<th style="text-align:right;padding:8px;background:#f2f6fb;font-size:12px;color:#41536b">AMOUNT</th></tr></thead><tbody>'
        . $rows . '</tbody><tfoot>'
        . $tot('Subtotal', money($inv['subtotal']))
        . ($taxLine ? $tot($taxLine, money($inv['tax_amount'])) : '')
        . $tot($paid ? 'Total paid' : 'Total due', money($inv['total']), true)
        . '</tfoot></table>'
        . ($inv['notes'] ? '<p style="margin:18px 0 0;padding-top:12px;border-top:1px solid #e3e9f1;font-size:14px">' . nl2br($h($inv['notes'])) . '</p>' : '')
        . '</div>'
        . '<div style="background:#f4f7fb;padding:14px 24px;font-size:12px;color:#888">Thank you for your business · ' . $h($co['name']) . ' · ' . $h($co['phone']) . ($co['email'] ? ' · ' . $h($co['email']) : '') . '</div>'
        . '</div>';

    return ['subject' => invoiceEmailSubject($inv), 'text' => $t, 'html' => $html];
}

// Email an invoice and record the result. Returns null when the email was accepted by the
// mail server, otherwise a message describing what went wrong (also stored in the log).
function sendInvoiceEmail(PDO $db, int $invoiceId, string $to, string $message, bool $copyOffice, ?int $userId): ?string {
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($to) > 150) return 'Enter a valid email address.';

    $stmt = $db->prepare("SELECT i.*, c.first_name, c.last_name FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE i.id = ?");
    $stmt->execute([$invoiceId]);
    $inv = $stmt->fetch();
    if (!$inv) return 'Invoice not found.';
    if ($inv['status'] === 'void') return 'A voided invoice cannot be emailed.';
    if ($inv['status'] === 'draft') return 'Issue the invoice before emailing it.';

    $istmt = $db->prepare("SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY job_date, id");
    $istmt->execute([$invoiceId]);
    $items = $istmt->fetchAll();

    $error = null;
    try {
        $body = buildInvoiceEmail($inv, $items, $message);
        $mail = newInvoiceMailer();
        $mail->addAddress($to, customerDisplayName($inv));
        $co = invoiceCompany();
        if ($co['email']) $mail->addReplyTo($co['email'], $co['name']);
        if ($copyOffice && $co['email']) $mail->addBCC($co['email']);
        $mail->isHTML(true);
        $mail->Subject = $body['subject'];
        $mail->Body    = $body['html'];
        $mail->AltBody = $body['text'];
        $mail->send();
    } catch (\Throwable $e) {
        $error = substr(trim(isset($mail) && $mail->ErrorInfo ? $mail->ErrorInfo : $e->getMessage()), 0, 255);
        error_log('Invoice email failed for ' . $inv['invoice_number'] . ': ' . $error);
    }

    // Record the attempt. If the log cannot be written, the result is still returned to the caller.
    try {
        $db->prepare("INSERT INTO invoice_emails (invoice_id, to_email, status, error, sent_by) VALUES (?,?,?,?,?)")
           ->execute([$invoiceId, $to, $error === null ? 'sent' : 'failed', $error, $userId]);
    } catch (\Throwable $e) {
        error_log('Could not record invoice email for invoice ' . $invoiceId . ': ' . $e->getMessage());
    }
    return $error === null ? null : ($error ?: 'The email could not be sent.');
}

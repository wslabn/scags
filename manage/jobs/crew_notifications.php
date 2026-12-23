<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendCrewNotifications(PDO $db, int $jobId, array $crewIds): void {
    if (empty($crewIds)) return;

    $job = $db->prepare("
        SELECT j.*, c.first_name, c.last_name, c.type AS ctype, l.name AS loc_name, l.address AS loc_address, l.city AS loc_city
        FROM jobs j
        JOIN customers c ON c.id = j.customer_id
        LEFT JOIN locations l ON l.id = j.location_id
        WHERE j.id = ?
    ");
    $job->execute([$jobId]);
    $job = $job->fetch();
    if (!$job) return;

    $date    = $job['scheduled_date'] ? date('l, F j, Y', strtotime($job['scheduled_date'])) : 'TBD';
    $time    = $job['start_time'] ? date('g:i A', strtotime($job['start_time'])) : 'TBD';
    $address = $job['loc_address'] ?? '';
    if ($job['loc_city']) $address .= ', ' . $job['loc_city'];
    if (!$address) {
        $cust = $db->prepare("SELECT address, city FROM customers WHERE id = ?");
        $cust->execute([$job['customer_id']]);
        $cust    = $cust->fetch();
        $address = trim(($cust['address'] ?? '') . ($cust['city'] ? ', ' . $cust['city'] : ''));
    }

    foreach ($crewIds as $uid) {
        $user = $db->prepare("SELECT name, email FROM users WHERE id = ?");
        $user->execute([$uid]);
        $user = $user->fetch();
        if (!$user || !$user['email']) continue;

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
            $mail->addAddress($user['email'], $user['name']);

            $customerName = $job['ctype'] === 'commercial'
                ? $job['first_name'] . ($job['loc_name'] ? ' – ' . $job['loc_name'] : '')
                : $job['first_name'] . ' ' . $job['last_name'];

            $jobLabel = $job['job_name'] ?: $job['service_type'];

            $mail->isHTML(true);
            $mail->Subject = 'Job Assigned: ' . $jobLabel . ' on ' . $date;
            $mail->Body    = '
                <div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #e1e8f1;border-radius:8px;overflow:hidden">
                    <div style="background:#031329;padding:20px 24px">
                        <h2 style="color:#fff;margin:0;font-size:20px">Job Assignment</h2>
                        <p style="color:#21a5ff;margin:4px 0 0;font-size:13px">Scags Exterior Services</p>
                    </div>
                    <div style="padding:24px">
                        <p style="margin:0 0 16px">Hi ' . htmlspecialchars($user['name']) . ', you have been assigned to a job:</p>
                        <table style="width:100%;border-collapse:collapse;font-size:15px">
                            <tr><td style="padding:8px 0;color:#666;width:120px">Job</td><td style="padding:8px 0;font-weight:bold">' . htmlspecialchars($jobLabel) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Customer</td><td style="padding:8px 0">' . htmlspecialchars($customerName) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Date</td><td style="padding:8px 0">' . htmlspecialchars($date) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Time</td><td style="padding:8px 0">' . htmlspecialchars($time) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Address</td><td style="padding:8px 0">' . htmlspecialchars($address ?: '—') . '</td></tr>
                            ' . ($job['notes'] ? '<tr><td style="padding:8px 0;color:#666;vertical-align:top">Notes</td><td style="padding:8px 0">' . nl2br(htmlspecialchars($job['notes'])) . '</td></tr>' : '') . '
                        </table>
                    </div>
                    <div style="background:#f4f7fb;padding:14px 24px;font-size:12px;color:#888">
                        View your schedule at <a href="' . APP_URL . '/schedule/my.php">' . APP_URL . '/schedule/my.php</a>
                    </div>
                </div>';
            $mail->AltBody = "Job assigned: {$jobLabel}\nDate: {$date} at {$time}\nCustomer: {$customerName}\nAddress: {$address}\nNotes: {$job['notes']}";
            $mail->send();
        } catch (Exception $e) {
            error_log('Crew notification failed for user ' . $uid . ': ' . $e->getMessage());
        }
    }
}

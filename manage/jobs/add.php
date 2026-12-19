<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Add Job';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once __DIR__ . '/../lib/phpmailer/Exception.php';
require_once __DIR__ . '/../lib/phpmailer/PHPMailer.php';
require_once __DIR__ . '/../lib/phpmailer/SMTP.php';

$db = getDB();

$preCustomerId = (int)($_GET['customer_id'] ?? 0);
$preService    = urldecode($_GET['service'] ?? '');

$customers    = $db->query("SELECT id, type, first_name, last_name FROM customers ORDER BY last_name, first_name")->fetchAll();
$allUsers     = $db->query("SELECT id, name, email FROM users WHERE active = 1 ORDER BY name")->fetchAll();
$serviceTypes = ['House Wash','Driveway/Concrete','Roof Wash','Deck/Fence','Gutter Cleaning','Fleet Wash','Other'];

// Pre-select service type or mark as custom
$preServiceType   = in_array($preService, $serviceTypes) ? $preService : ($preService ? 'Other' : '');
$preCustomService = !in_array($preService, $serviceTypes) ? $preService : '';

$errors = [];
$fields = [
    'customer_id'    => $preCustomerId,
    'location_id'    => '',
    'assigned_to'    => '',
    'crew'           => [],
    'service_type'   => $preServiceType,
    'custom_service' => $preCustomService,
    'scheduled_date' => '',
    'start_time'     => '',
    'status'         => 'scheduled',
    'price'          => '',
    'notes'          => '',
];

// Load locations for pre-selected customer
$locations = [];
if ($preCustomerId) {
    $lstmt = $db->prepare("SELECT id, name FROM locations WHERE customer_id = ? ORDER BY name");
    $lstmt->execute([$preCustomerId]);
    $locations = $lstmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields['customer_id']    = (int)($_POST['customer_id'] ?? 0);
    $fields['location_id']    = $_POST['location_id'] !== '' ? (int)$_POST['location_id'] : null;
    $fields['assigned_to']    = $_POST['assigned_to'] !== '' ? (int)$_POST['assigned_to'] : null;
    $fields['crew']           = array_map('intval', $_POST['crew'] ?? []);
    $fields['service_type']   = trim($_POST['service_type'] ?? '');
    $fields['custom_service'] = trim($_POST['custom_service'] ?? '');
    $fields['scheduled_date'] = trim($_POST['scheduled_date'] ?? '');
    $fields['start_time']     = trim($_POST['start_time'] ?? '');
    $fields['status']         = $_POST['status'] ?? 'scheduled';
    $fields['price']          = $_POST['price'] !== '' ? (float)$_POST['price'] : null;
    $fields['notes']          = trim($_POST['notes'] ?? '');

    $serviceToSave = $fields['service_type'] === 'Other' ? $fields['custom_service'] : $fields['service_type'];

    if (!$fields['customer_id']) $errors[] = 'Please select a customer.';
    if ($serviceToSave === '')   $errors[] = 'Service type is required.';

    if (empty($errors)) {
        $stmt = $db->prepare("INSERT INTO jobs (customer_id,location_id,assigned_to,service_type,scheduled_date,start_time,status,price,notes) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $fields['customer_id'], $fields['location_id'], $fields['assigned_to'],
            $serviceToSave,
            $fields['scheduled_date'] ?: null,
            $fields['start_time'] ?: null,
            $fields['status'], $fields['price'], $fields['notes'],
        ]);
        $jobId = $db->lastInsertId();

        // Save crew — always include lead
        $crewIds = $fields['crew'];
        if ($fields['assigned_to'] && !in_array($fields['assigned_to'], $crewIds)) {
            $crewIds[] = $fields['assigned_to'];
        }
        foreach ($crewIds as $uid) {
            $db->prepare("INSERT IGNORE INTO job_crew (job_id,user_id,is_lead) VALUES (?,?,?)")
               ->execute([$jobId, $uid, $uid === $fields['assigned_to'] ? 1 : 0]);
        }

        // Send crew notifications
        sendCrewNotifications($db, $jobId, $crewIds);

        flash('success', 'Job added successfully.');
        if ($preCustomerId) {
            header('Location: ' . APP_URL . '/customers/view.php?id=' . $fields['customer_id']);
        } else {
            header('Location: ' . APP_URL . '/jobs/index.php');
        }
        exit;
    }

    // Reload locations on validation fail
    if ($fields['customer_id']) {
        $lstmt = $db->prepare("SELECT id, name FROM locations WHERE customer_id = ? ORDER BY name");
        $lstmt->execute([$fields['customer_id']]);
        $locations = $lstmt->fetchAll();
    }
}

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
        $cust = $cust->fetch();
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
            $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
            $mail->addAddress($user['email'], $user['name']);

            $customerName = $job['ctype'] === 'commercial'
                ? $job['first_name'] . ($job['loc_name'] ? ' – ' . $job['loc_name'] : '')
                : $job['first_name'] . ' ' . $job['last_name'];

            $mail->isHTML(true);
            $mail->Subject = 'Job Assigned: ' . $job['service_type'] . ' on ' . $date;
            $mail->Body    = '
                <div style="font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #e1e8f1;border-radius:8px;overflow:hidden">
                    <div style="background:#031329;padding:20px 24px">
                        <h2 style="color:#fff;margin:0;font-size:20px">Job Assignment</h2>
                        <p style="color:#21a5ff;margin:4px 0 0;font-size:13px">Scags Exterior Services</p>
                    </div>
                    <div style="padding:24px">
                        <p style="margin:0 0 16px">Hi ' . htmlspecialchars($user['name']) . ', you have been assigned to a job:</p>
                        <table style="width:100%;border-collapse:collapse;font-size:15px">
                            <tr><td style="padding:8px 0;color:#666;width:120px">Customer</td><td style="padding:8px 0;font-weight:bold">' . htmlspecialchars($customerName) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Service</td><td style="padding:8px 0">' . htmlspecialchars($job['service_type']) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Date</td><td style="padding:8px 0">' . htmlspecialchars($date) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Time</td><td style="padding:8px 0">' . htmlspecialchars($time) . '</td></tr>
                            <tr><td style="padding:8px 0;color:#666">Address</td><td style="padding:8px 0">' . htmlspecialchars($address ?: '—') . '</td></tr>
                            ' . ($job['notes'] ? '<tr><td style="padding:8px 0;color:#666;vertical-align:top">Notes</td><td style="padding:8px 0">' . nl2br(htmlspecialchars($job['notes'])) . '</td></tr>' : '') . '
                        </table>
                    </div>
                    <div style="background:#f4f7fb;padding:14px 24px;font-size:12px;color:#888">
                        Log in at <a href="' . APP_URL . '/schedule/my.php">' . APP_URL . '/schedule/my.php</a> to view your full schedule.
                    </div>
                </div>';
            $mail->AltBody = "Job assigned: {$job['service_type']} on {$date} at {$time}\nCustomer: {$customerName}\nAddress: {$address}\nNotes: {$job['notes']}";
            $mail->send();
        } catch (Exception $e) {
            error_log('Crew notification failed for user ' . $uid . ': ' . $e->getMessage());
        }
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Add Job</h4>
    <a href="<?= APP_URL ?>/jobs/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="post" novalidate>
            <div class="row g-3">
                <!-- Customer -->
                <div class="col-md-6">
                    <label class="form-label">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" class="form-select" id="customerSelect" required>
                        <option value="">— Select Customer —</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>"
                                    data-type="<?= $c['type'] ?>"
                                    <?= (int)$fields['customer_id'] === $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['last_name'] ? $c['last_name'] . ', ' . $c['first_name'] : $c['first_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Location (commercial only) -->
                <div class="col-md-6" id="locationWrap" style="<?= empty($locations) ? 'display:none' : '' ?>">
                    <label class="form-label">Location</label>
                    <select name="location_id" class="form-select" id="locationSelect">
                        <option value="">— Select Location —</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= $loc['id'] ?>" <?= (int)$fields['location_id'] === $loc['id'] ? 'selected' : '' ?>>
                                <?= e($loc['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Service -->
                <div class="col-md-6">
                    <label class="form-label">Service Type <span class="text-danger">*</span></label>
                    <select name="service_type" class="form-select" id="serviceTypeSelect">
                        <option value="">— Select Service —</option>
                        <?php foreach ($serviceTypes as $st): ?>
                            <option value="<?= e($st) ?>" <?= $fields['service_type'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6" id="customServiceWrap" style="display:none">
                    <label class="form-label">Custom Service Description</label>
                    <input type="text" name="custom_service" class="form-control" value="<?= e($fields['custom_service']) ?>">
                </div>

                <!-- Date & Time -->
                <div class="col-md-4">
                    <label class="form-label">Scheduled Date</label>
                    <input type="date" name="scheduled_date" class="form-control" value="<?= e($fields['scheduled_date']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Start Time</label>
                    <input type="time" name="start_time" class="form-control" value="<?= e($fields['start_time']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Price ($)</label>
                    <input type="number" name="price" class="form-control" step="0.01" min="0"
                           value="<?= $fields['price'] !== '' && $fields['price'] !== null ? e($fields['price']) : '' ?>">
                </div>

                <!-- Status -->
                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['scheduled','in_progress','complete','invoiced','paid'] as $s): ?>
                            <option value="<?= $s ?>" <?= $fields['status'] === $s ? 'selected' : '' ?>>
                                <?= ucwords(str_replace('_', ' ', $s)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Lead person -->
                <div class="col-md-4">
                    <label class="form-label">Lead Person</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">— Unassigned —</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= $u['id'] ?>" <?= (int)$fields['assigned_to'] === $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Crew -->
                <div class="col-md-4">
                    <label class="form-label">Additional Crew</label>
                    <div class="border rounded p-2" style="max-height:130px;overflow-y:auto">
                        <?php foreach ($allUsers as $u): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="crew[]"
                                   value="<?= $u['id'] ?>" id="crew_<?= $u['id'] ?>"
                                   <?= in_array($u['id'], $fields['crew']) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="crew_<?= $u['id'] ?>">
                                <?= e($u['name']) ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text">Crew members will receive an email notification.</div>
                </div>

                <!-- Notes -->
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes']) ?></textarea>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Job</button>
                    <a href="<?= APP_URL ?>/jobs/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
// Show/hide custom service
document.getElementById('serviceTypeSelect').addEventListener('change', function() {
    document.getElementById('customServiceWrap').style.display = this.value === 'Other' ? 'block' : 'none';
});
if (document.getElementById('serviceTypeSelect').value === 'Other') {
    document.getElementById('customServiceWrap').style.display = 'block';
}

// Load locations when customer changes
document.getElementById('customerSelect').addEventListener('change', function() {
    var customerId = this.value;
    var selectedType = this.options[this.selectedIndex].dataset.type;
    var wrap = document.getElementById('locationWrap');
    var sel  = document.getElementById('locationSelect');

    sel.innerHTML = '<option value="">— Select Location —</option>';
    wrap.style.display = 'none';

    if (customerId && selectedType === 'commercial') {
        fetch('<?= APP_URL ?>/jobs/get_locations.php?customer_id=' + customerId)
            .then(r => r.json())
            .then(function(locs) {
                if (locs.length) {
                    locs.forEach(function(l) {
                        var o = document.createElement('option');
                        o.value = l.id;
                        o.textContent = l.name;
                        sel.appendChild(o);
                    });
                    wrap.style.display = 'block';
                }
            });
    }
});
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>

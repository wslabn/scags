<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
require_once __DIR__ . '/../lib/icons.php';
require_once __DIR__ . '/../lib/siteentries.php';
$extraHead = iconStylesheetTags(['fa'], APP_URL . '/assets/vendor');
require_once __DIR__ . '/../jobs/properties_helper.php';
$pageTitle = 'My Schedule';

$db   = getDB();
$user = currentUser();

$from = $_GET['from'] ?? date('Y-m-d');
$to   = $_GET['to']   ?? date('Y-m-d', strtotime('+30 days'));

$stmt = $db->prepare("
    SELECT j.*, c.first_name, c.last_name, c.type AS ctype, c.address AS c_address, c.city AS c_city,
           s.name AS service_name, s.icon AS service_icon,
           l.name AS loc_name, l.address AS loc_address, l.city AS loc_city,
           l.contact_name, l.contact_phone, l.notes AS loc_notes
    FROM jobs j
    JOIN customers c ON c.id = j.customer_id
    LEFT JOIN services s ON s.id = j.service_id
    LEFT JOIN locations l ON l.id = j.location_id
    WHERE j.scheduled_date BETWEEN ? AND ?
    AND (
        j.assigned_to = ?
        OR EXISTS (SELECT 1 FROM job_crew jc WHERE jc.job_id = j.id AND jc.user_id = ?)
    )
    AND j.status NOT IN ('paid')
    ORDER BY j.scheduled_date ASC, j.start_time ASC
");
$stmt->execute([$from, $to, $user['id'], $user['id']]);
$jobs = $stmt->fetchAll();

$siteCounts = siteEntryCountsForJobs($db, $jobs);   // [jobId => total / damage entries kept at the job's location]
$crewMap = [];
if ($jobs) {
    $jobIds = array_column($jobs, 'id');
    $in     = implode(',', array_fill(0, count($jobIds), '?'));
    $cstmt  = $db->prepare("SELECT jc.job_id, u.name, jc.is_lead FROM job_crew jc JOIN users u ON u.id = jc.user_id WHERE jc.job_id IN ($in) ORDER BY jc.is_lead DESC, u.name");
    $cstmt->execute($jobIds);
    foreach ($cstmt->fetchAll() as $row) {
        $crewMap[$row['job_id']][] = $row['name'] . ($row['is_lead'] ? ' ★' : '');
    }
}

$statusColors = [
    'scheduled'   => 'secondary',
    'in_progress' => 'warning',
    'complete'    => 'info',
    'invoiced'    => 'primary',
];

$byDate = [];
foreach ($jobs as $job) {
    $byDate[$job['scheduled_date']][] = $job;
}

// My lead follow-ups
$followUps = [];
$fstmt = $db->prepare("SELECT id, name, phone, service, follow_up_date FROM leads
    WHERE assigned_to = ? AND status NOT IN ('won','lost') AND follow_up_date BETWEEN ? AND ?
    ORDER BY name");
$fstmt->execute([$user['id'], $from, $to]);
foreach ($fstmt->fetchAll() as $f) $followUps[$f['follow_up_date']][] = $f;

$allDates = array_unique(array_merge(array_keys($byDate), array_keys($followUps)));
sort($allDates);

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">My Schedule</h4>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-2">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
            <div class="d-flex align-items-center gap-1">
                <label class="small text-muted mb-0">From</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>" style="width:150px">
            </div>
            <div class="d-flex align-items-center gap-1">
                <label class="small text-muted mb-0">To</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>" style="width:150px">
            </div>
            <button class="btn btn-sm btn-outline-secondary">Apply</button>
            <a href="?" class="btn btn-sm btn-outline-danger">Reset</a>
        </form>
    </div>
</div>

<?php if (empty($allDates)): ?>
    <div class="card border-0 shadow-sm">
        <p class="text-muted p-4 mb-0">No jobs or follow-ups for you in this period.</p>
    </div>
<?php else: ?>
    <?php foreach ($allDates as $date): ?>
    <?php $dayJobs = $byDate[$date] ?? []; ?>
    <div class="mb-4">
        <h6 class="fw-bold mb-2"><?= e(date('l, F j, Y', strtotime($date))) ?></h6>
        <?php foreach ($dayJobs as $job): ?>
            <?php
            $isCommercial = $job['ctype'] === 'commercial';
            $customerName = $isCommercial ? $job['first_name'] : $job['first_name'] . ' ' . $job['last_name'];
            $address = $job['loc_address']
                ? $job['loc_address'] . ($job['loc_city'] ? ', ' . $job['loc_city'] : '')
                : ($job['c_address'] ? $job['c_address'] . ($job['c_city'] ? ', ' . $job['c_city'] : '') : '');
            $crew      = $crewMap[$job['id']] ?? [];
            $jobProps  = $job['service_id'] ? getJobPropertyDisplay($db, $job['id'], $job['service_id']) : [];
            $modalId   = 'jobModal' . $job['id'];
            ?>
            <div class="card border-0 shadow-sm mb-2">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="fw-bold fs-6">
                                    <?= $job['start_time'] ? e(date('g:i A', strtotime($job['start_time']))) : 'Time TBD' ?>
                                </span>
                                <span class="badge bg-<?= $statusColors[$job['status']] ?? 'secondary' ?>">
                                    <?= e(str_replace('_', ' ', $job['status'])) ?>
                                </span>
                            </div>
                            <div class="fw-semibold">
                                <?= e($job['job_name'] ?: ($job['service_name'] ?? '')) ?>
                            </div>
                            <div class="text-muted small">
                                <?= renderServiceIcon($job['service_icon'] ?? '') ?> <?= e($job['service_name'] ?? $job['service_type'] ?? '') ?>
                                · <?= e($customerName) ?><?= $job['loc_name'] ? ' — ' . e($job['loc_name']) : '' ?>
                            </div>
                            <?php if ($address): ?>
                                <div class="mt-1">
                                    <a href="https://maps.google.com/?q=<?= urlencode($address) ?>" target="_blank"
                                       class="text-decoration-none small">
                                        <i class="bi bi-geo-alt"></i> <?= e($address) ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex gap-1 ms-2">
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                data-bs-toggle="modal" data-bs-target="#<?= $modalId ?>">
                                Details
                            </button>
                            <?php if (isAdmin()): ?>
                            <a href="<?= APP_URL ?>/jobs/edit.php?id=<?= $job['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Job Details Modal -->
            <div class="modal fade" id="<?= $modalId ?>" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">
                                <?= renderServiceIcon($job['service_icon'] ?? '') ?> <?= e($job['job_name'] ?: ($job['service_name'] ?? 'Job Details')) ?>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <dl class="mb-0">
                                        <dt class="text-muted small">Service</dt>
                                        <dd><?= e($job['service_name'] ?? $job['service_type'] ?? '—') ?></dd>
                                        <dt class="text-muted small">Customer</dt>
                                        <dd><?= e($customerName) ?><?= $job['loc_name'] ? ' — ' . e($job['loc_name']) : '' ?></dd>
                                        <dt class="text-muted small">Date &amp; Time</dt>
                                        <dd>
                                            <?= e(date('l, F j, Y', strtotime($job['scheduled_date']))) ?>
                                            <?= $job['start_time'] ? ' at ' . e(date('g:i A', strtotime($job['start_time']))) : '' ?>
                                        </dd>
                                        <?php if ($address): ?>
                                        <dt class="text-muted small">Address</dt>
                                        <dd>
                                            <a href="https://maps.google.com/?q=<?= urlencode($address) ?>" target="_blank">
                                                <?= e($address) ?>
                                            </a>
                                        </dd>
                                        <?php endif; ?>
                                        <?php if ($job['contact_name'] || $job['contact_phone']): ?>
                                        <dt class="text-muted small">Site Contact</dt>
                                        <dd>
                                            <?= e($job['contact_name'] ?? '') ?>
                                            <?= $job['contact_phone'] ? ' · <a href="tel:' . e($job['contact_phone']) . '">' . e($job['contact_phone']) . '</a>' : '' ?>
                                        </dd>
                                        <?php endif; ?>
                                        <?php if (trim((string)($job['loc_notes'] ?? '')) !== ''): ?>
                                        <dt class="text-muted small">Site notes</dt>
                                        <dd class="border-start border-warning border-3 ps-2"><?= nl2br(e($job['loc_notes'])) ?></dd>
                                        <?php endif; ?>
                                        <?php $sc = $siteCounts[$job['id']] ?? ['total' => 0, 'damage' => 0]; ?>
                                        <?php if ($sc['damage'] > 0): ?>
                                        <dt class="text-muted small">Existing damage</dt>
                                        <dd><a href="<?= e(siteLogUrlForJob($job)) ?>&cat=damage" class="text-danger fw-semibold text-decoration-none"><i class="bi bi-exclamation-triangle"></i> <?= (int)$sc['damage'] ?> damage report<?= $sc['damage'] === 1 ? '' : 's' ?> on file. Review before you start.</a></dd>
                                        <?php endif; ?>
                                        <?php if ($crew): ?>
                                        <dt class="text-muted small">Crew</dt>
                                        <dd><?= e(implode(', ', $crew)) ?></dd>
                                        <?php endif; ?>
                                        <?php if ($job['notes']): ?>
                                        <dt class="text-muted small">Notes</dt>
                                        <dd><?= nl2br(e($job['notes'])) ?></dd>
                                        <?php endif; ?>
                                    </dl>
                                </div>
                                <?php if ($jobProps): ?>
                                <div class="col-md-6">
                                    <p class="fw-semibold mb-2 small text-muted text-uppercase">Service Details</p>
                                    <dl class="mb-0">
                                        <?php foreach ($jobProps as $prop): ?>
                                            <dt class="text-muted small"><?= e($prop['label']) ?></dt>
                                            <dd><?= e($prop['value']) ?></dd>
                                        <?php endforeach; ?>
                                    </dl>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <?php if ($job['contact_phone']): ?>
                                <a href="tel:<?= e($job['contact_phone']) ?>" class="btn btn-success btn-sm">
                                    <i class="bi bi-telephone"></i> <?= e($job['contact_phone']) ?>
                                </a>
                            <?php endif; ?>
                            <?php if ($address): ?>
                                <a href="https://maps.google.com/?q=<?= urlencode($address) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-map"></i> Directions
                                </a>
                            <?php endif; ?>
                            <a href="<?= e(siteLogUrlForJob($job)) ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-camera"></i> Notes &amp; Photos<?= ($siteCounts[$job['id']]['total'] ?? 0) ? ' (' . (int)$siteCounts[$job['id']]['total'] . ')' : '' ?>
                            </a>
                            <?php if (isAdmin()): ?>
                                <a href="<?= APP_URL ?>/jobs/edit.php?id=<?= $job['id'] ?>" class="btn btn-outline-primary btn-sm">Edit Job</a>
                            <?php endif; ?>
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>

        <?php endforeach; ?>
        <?php foreach ($followUps[$date] ?? [] as $f): ?>
            <div class="card border-0 shadow-sm mb-2 border-start border-warning border-3">
                <div class="card-body py-2 d-flex justify-content-between align-items-center">
                    <div>
                        <i class="bi bi-telephone-outbound text-warning me-1"></i>
                        <strong>Follow up: <?= e($f['name']) ?></strong>
                        <span class="text-muted small">· <?= e($f['service']) ?></span>
                        <?php if ($f['phone']): ?> · <a href="tel:<?= e($f['phone']) ?>" class="small"><?= e($f['phone']) ?></a><?php endif; ?>
                    </div>
                    <a href="<?= APP_URL ?>/leads/view.php?id=<?= $f['id'] ?>" class="btn btn-sm btn-outline-secondary">View Lead</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>

<?php
// Time Clock: any signed-in user (employee or admin) clocks themselves in and out here.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/timeclock.php';
requireLogin();
$pageTitle = 'Time Clock';

$db    = getDB();
$uid   = (int)currentUser()['id'];
$track = trackJobsEnabled($db);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $jobId  = (int)($_POST['job_id'] ?? 0) ?: null;
    if ($action === 'clock_in') {
        $r = clockIn($db, $uid, $jobId);
        if (isset($r['id'])) { flash('success', 'You are clocked in.'); header('Location: ' . APP_URL . '/time/clock.php'); exit; }
        $errors[] = $r['error'];
    } elseif ($action === 'clock_out') {
        $err = clockOut($db, $uid);
        if ($err === null) { flash('success', 'You are clocked out. Thank you!'); header('Location: ' . APP_URL . '/time/clock.php'); exit; }
        $errors[] = $err;
    } elseif ($action === 'switch_job') {
        $r = switchJob($db, $uid, $jobId);
        if (isset($r['id'])) { flash('success', 'Switched jobs.'); header('Location: ' . APP_URL . '/time/clock.php'); exit; }
        $errors[] = $r['error'];
    }
}

$open   = openTimeEntry($db, $uid);
$stale  = $open && isStaleOpen($open);
$jobOptions = $track ? clockInJobOptions($db, $uid) : [];

// Current job on an open entry
$openJob = '';
if ($open && $open['job_id']) {
    $js = $db->prepare("SELECT job_name, service_type FROM jobs WHERE id = ?");
    $js->execute([$open['job_id']]);
    if ($j = $js->fetch()) $openJob = $j['job_name'] ?: $j['service_type'];
}

// This pay period and the last 14 days
$period  = payPeriod($db);
$pEntries = timeEntriesBetween($db, dayStartUtc($period['start']), dayStartUtc(addDays($period['end'], 1)), $uid);
$mine    = summarizeTime($pEntries, $period['start'], 2);
$periodSeconds = $mine ? $mine[0]['total'] : 0;
$todaySeconds  = 0;
foreach ($pEntries as $e) if (localDateOf($e['clock_in']) === todayLocal()) $todaySeconds += entrySeconds($e);
$recent = array_reverse(timeEntriesBetween($db, dayStartUtc(addDays(todayLocal(), -13)), gmdate('Y-m-d H:i:s', time() + 86400), $uid));
$showJobCol = $track;
foreach ($recent as $e) if ($e['job_id']) $showJobCol = true;

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-clock"></i> Time Clock</h4>
    <span class="text-muted small"><?= e((new DateTime('now', businessTz()))->format('l, M j')) ?> · times in <?= e(tzAbbrev()) ?></span>
</div>

<?php if ($successMsg): ?><div class="alert alert-success"><?= e($successMsg) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div><?php endif; ?>

<div class="card border-0 shadow-sm mb-4" style="max-width:640px">
    <div class="card-body text-center py-4">
        <?php if ($open): ?>
            <div class="text-success fw-semibold mb-1"><i class="bi bi-circle-fill small"></i> You are clocked in</div>
            <div class="text-muted">since <?= e(fmtLocal($open['clock_in'], 'g:i A')) ?><?= localDateOf($open['clock_in']) !== todayLocal() ? ' on ' . e(fmtLocal($open['clock_in'], 'M j')) : '' ?></div>
            <?php if ($openJob): ?><div class="small mt-1"><i class="bi bi-briefcase"></i> <?= e($openJob) ?></div><?php endif; ?>
            <div class="display-4 fw-bold my-3" id="timer" data-start="<?= (int)strtotime($open['clock_in'] . ' UTC') ?>" data-now="<?= time() ?>">0:00:00</div>
            <?php if ($stale): ?>
                <div class="alert alert-warning text-start small">This shift has been open for more than <?= TIME_STALE_HOURS ?> hours. Please tell your admin what time you actually finished so they can correct it.</div>
            <?php endif; ?>
            <form method="post" class="d-grid gap-2" onsubmit="this.querySelector('button').disabled=true">
                <input type="hidden" name="action" value="clock_out">
                <button class="btn btn-danger btn-lg py-3"><i class="bi bi-stop-circle"></i> Clock Out</button>
            </form>
            <?php if ($track && !$stale): ?>
            <form method="post" class="mt-4 text-start" onsubmit="this.querySelector('button').disabled=true">
                <input type="hidden" name="action" value="switch_job">
                <label class="form-label small text-muted mb-1">Moving to a different job? Switch without clocking out.</label>
                <div class="input-group">
                    <select name="job_id" class="form-select">
                        <option value="">No specific job</option>
                        <?php foreach ($jobOptions as $j): ?><option value="<?= (int)$j['id'] ?>"><?= e(jobOptionLabel($j)) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-outline-primary">Switch</button>
                </div>
            </form>
            <?php endif; ?>
        <?php else: ?>
            <div class="text-muted mb-3">You are not clocked in</div>
            <form method="post" class="d-grid gap-3" onsubmit="this.querySelector('button').disabled=true">
                <input type="hidden" name="action" value="clock_in">
                <?php if ($track): ?>
                <select name="job_id" class="form-select form-select-lg text-start">
                    <option value="">Job (optional)</option>
                    <?php foreach ($jobOptions as $j): ?><option value="<?= (int)$j['id'] ?>"><?= e(jobOptionLabel($j)) ?></option><?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button class="btn btn-success btn-lg py-3"><i class="bi bi-play-circle"></i> Clock In</button>
            </form>
        <?php endif; ?>
        <div class="text-muted small mt-3">Clock out for breaks and meals, and clock back in afterwards.</div>
    </div>
</div>

<div class="row g-3 mb-4" style="max-width:640px">
    <div class="col-6"><div class="card border-0 shadow-sm"><div class="card-body py-3">
        <div class="text-muted small">Today</div><div class="fs-4 fw-bold"><?= e(hoursHM($todaySeconds)) ?></div><div class="text-muted small"><?= e(hoursDecimal($todaySeconds)) ?> hours</div>
    </div></div></div>
    <div class="col-6"><div class="card border-0 shadow-sm"><div class="card-body py-3">
        <div class="text-muted small">This pay period</div><div class="fs-4 fw-bold"><?= e(hoursHM($periodSeconds)) ?></div><div class="text-muted small"><?= e(periodLabel($period['start'], $period['end'])) ?></div>
    </div></div></div>
</div>

<div class="card border-0 shadow-sm" style="max-width:640px">
    <div class="card-header bg-white"><strong>My recent time</strong> <span class="text-muted small">last 14 days</span></div>
    <div class="card-body p-0">
        <?php if (empty($recent)): ?>
            <p class="text-muted p-3 mb-0">No time recorded yet.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead class="table-light"><tr><th>Day</th><th>In</th><th>Out</th><?php if ($showJobCol): ?><th>Job</th><?php endif; ?><th class="text-end">Hours</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $e): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(fmtLocal($e['clock_in'], 'D M j')) ?></td>
                        <td class="text-nowrap"><?= e(fmtLocal($e['clock_in'], 'g:i A')) ?></td>
                        <td class="text-nowrap"><?= $e['clock_out'] ? e(fmtLocal($e['clock_out'], 'g:i A')) : '<span class="badge bg-success">working</span>' ?></td>
                        <?php if ($showJobCol): ?><td class="small"><?= e($e['job_name'] ?: ($e['job_service'] ?? '')) ?></td><?php endif; ?>
                        <td class="text-end"><?= $e['clock_out'] ? e(hoursDecimal(entrySeconds($e))) : '–' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <div class="card-footer bg-white small text-muted">If a time is wrong, tell your admin. Only admins can change entries.</div>
</div>

<?php if ($open): ?>
<script>
(function () {
    var el = document.getElementById('timer');
    var start = parseInt(el.dataset.start, 10);
    // Count from the server's clock, so a wrong clock on the phone does not matter
    var offset = parseInt(el.dataset.now, 10) - Math.floor(Date.now() / 1000);
    function tick() {
        var s = Math.max(0, Math.floor(Date.now() / 1000) + offset - start);
        var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
        el.textContent = h + ':' + String(m).padStart(2, '0') + ':' + String(x).padStart(2, '0');
    }
    tick(); setInterval(tick, 1000);
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>

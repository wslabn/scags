<?php
// Timesheets (admin): hours per employee for a pay period, corrections, settings and CSV export.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/timeclock.php';
requireAdmin();
$pageTitle = 'Timesheets';

$db  = getDB();
$me  = (int)currentUser()['id'];
$errors = [];

// ---- which range are we looking at? (a pay period, moved by p, or a custom range)
$offset = (int)($_GET['p'] ?? $_POST['p'] ?? 0);
$from   = trim($_GET['from'] ?? $_POST['from'] ?? '');
$to     = trim($_GET['to']   ?? $_POST['to']   ?? '');
$custom = validDate($from) && validDate($to) && $from <= $to && daysBetween($from, $to) <= 92;
if ($custom) {
    $start = $from; $end = $to;
} else {
    $from = $to = '';
    $pp = payPeriod($db, null, $offset);
    $start = $pp['start']; $end = $pp['end'];
}
$filterUser = (int)($_GET['user'] ?? $_POST['user'] ?? 0);
$showVoid   = !empty($_GET['void'] ?? $_POST['void'] ?? '');

// Keep the current view when a button reloads the page
function viewQuery(array $extra = []): string {
    global $offset, $from, $to, $filterUser, $showVoid;
    $q = array_filter(['p' => $offset ?: null, 'from' => $from ?: null, 'to' => $to ?: null,
                       'user' => $filterUser ?: null, 'void' => $showVoid ? 1 : null] + $extra, fn($v) => $v !== null);
    return $q ? '?' . http_build_query($q) : '';
}

// ---- actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $entry  = (int)($_POST['entry_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    $err = null; $done = '';
    if ($action === 'void')          { $err = setTimeEntryVoid($db, $entry, true, $reason, $me);  $done = 'Entry voided. It no longer counts toward hours.'; }
    elseif ($action === 'restore')   { $err = setTimeEntryVoid($db, $entry, false, $reason, $me); $done = 'Entry restored.'; }
    elseif ($action === 'clock_out') { $err = adminClockOut($db, $entry, $me);                    $done = 'Clocked out.'; }
    elseif ($action === 'settings') {
        $anchor = trim($_POST['pay_period_anchor'] ?? '');
        if (!validDate($anchor)) { $err = 'Enter a valid pay period start date.'; }
        else {
            setAppSetting($db, 'pay_period_anchor', $anchor);
            setAppSetting($db, 'time_track_jobs', !empty($_POST['track_jobs']) ? '1' : '0');
            $done = 'Settings saved.';
        }
    }
    if ($err === null && $done !== '') {
        flash('success', $done);
        header('Location: ' . APP_URL . '/time/index.php' . viewQuery());
        exit;
    }
    if ($err) $errors[] = $err;
}

// ---- data
$weeks   = (int)ceil((daysBetween($start, $end) + 1) / 7);
$entries = timeEntriesBetween($db, dayStartUtc($start), dayStartUtc(addDays($end, 1)), $filterUser ?: null, $showVoid);
$summary = summarizeTime($entries, $start, $weeks);
$showWeeks = $weeks >= 2 && $weeks <= 4;
$grand = 0; $openTotal = 0; $staleTotal = 0;
foreach ($summary as $s) { $grand += $s['total']; $openTotal += $s['open']; $staleTotal += $s['stale']; }
$byUser = [];
foreach ($entries as $e) $byUser[$e['user_id']][] = $e;
$users  = $db->query("SELECT id, name, active FROM users ORDER BY active DESC, name")->fetchAll();
$track  = trackJobsEnabled($db);
$anchor = payPeriodAnchor($db);
$periodNav = !$custom;
$exportQuery = http_build_query(array_filter(['from' => $start, 'to' => $end, 'user' => $filterUser ?: null]));

$showJobCol = $track;
foreach ($entries as $e) if ($e['job_id']) $showJobCol = true;
$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h4 class="mb-0"><i class="bi bi-clock-history"></i> Timesheets</h4>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= APP_URL ?>/time/entry.php?return=<?= urlencode(viewQuery()) ?>&user_id=<?= $filterUser ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-plus-lg"></i> Add Entry</a>
        <a href="<?= APP_URL ?>/time/export.php?type=summary&<?= e($exportQuery) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Export Totals (CSV)</a>
        <a href="<?= APP_URL ?>/time/export.php?type=detail&<?= e($exportQuery) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download"></i> Export All Entries (CSV)</a>
    </div>
</div>

<?php if ($successMsg): ?><div class="alert alert-success"><?= e($successMsg) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div><?php endif; ?>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
            <?php if ($periodNav): ?>
                <a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(array_filter(['p' => $offset - 1, 'user' => $filterUser ?: null, 'void' => $showVoid ? 1 : null], fn($v) => $v !== null)) ?>" title="Previous pay period"><i class="bi bi-chevron-left"></i></a>
                <strong><?= e(periodLabel($start, $end)) ?></strong>
                <a class="btn btn-sm btn-outline-secondary" href="?<?= http_build_query(array_filter(['p' => $offset + 1, 'user' => $filterUser ?: null, 'void' => $showVoid ? 1 : null], fn($v) => $v !== null)) ?>" title="Next pay period"><i class="bi bi-chevron-right"></i></a>
                <?php if ($offset !== 0): ?><a class="btn btn-sm btn-outline-primary" href="?<?= http_build_query(array_filter(['user' => $filterUser ?: null, 'void' => $showVoid ? 1 : null])) ?>">Current period</a><?php endif; ?>
                <span class="text-muted small"><?= $offset === 0 ? 'current pay period' : '' ?></span>
            <?php else: ?>
                <strong><?= e(periodLabel($start, $end)) ?></strong>
                <a class="btn btn-sm btn-outline-primary" href="?">Back to pay periods</a>
            <?php endif; ?>
            <span class="ms-auto d-flex flex-wrap gap-2 align-items-center">
                <label class="small text-muted mb-0">Custom</label>
                <input type="date" name="from" class="form-control form-control-sm" style="width:145px" value="<?= e($custom ? $start : '') ?>">
                <input type="date" name="to" class="form-control form-control-sm" style="width:145px" value="<?= e($custom ? $end : '') ?>">
                <select name="user" class="form-select form-select-sm" style="width:auto;max-width:190px">
                    <option value="">All employees</option>
                    <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $filterUser === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?><?= $u['active'] ? '' : ' (inactive)' ?></option><?php endforeach; ?>
                </select>
                <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="void" value="1" id="voidChk" <?= $showVoid ? 'checked' : '' ?>><label class="form-check-label small" for="voidChk">Show voided</label></div>
                <?php if ($offset): ?><input type="hidden" name="p" value="<?= $offset ?>"><?php endif; ?>
                <button class="btn btn-sm btn-outline-secondary">Apply</button>
            </span>
        </form>
    </div>
</div>

<?php if ($openTotal): ?>
    <div class="alert alert-warning py-2">
        <i class="bi bi-exclamation-triangle"></i>
        <?= $openTotal ?> entr<?= $openTotal === 1 ? 'y is' : 'ies are' ?> still open (someone is clocked in<?= $staleTotal ? ', ' . $staleTotal . ' for over ' . TIME_STALE_HOURS . ' hours and needing review' : '' ?>).
        Open entries are not counted in the totals or the CSV exports until they are clocked out.
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <strong>Hours by employee</strong>
        <span class="text-muted small">Times in <?= e(tzAbbrev()) ?> · an entry counts on the day it starts</span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($summary)): ?>
            <p class="text-muted p-3 mb-0">No time recorded in this range.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead class="table-light">
                    <tr><th>Employee</th><th>Payroll ID</th>
                        <?php if ($showWeeks): for ($w = 0; $w < $weeks; $w++): ?><th class="text-end">Week <?= $w + 1 ?></th><?php endfor; endif; ?>
                        <th class="text-end">Total hours</th><th class="text-end">h:mm</th><th class="text-end">Entries</th></tr>
                </thead>
                <tbody>
                <?php foreach ($summary as $s): ?>
                    <tr>
                        <td class="fw-semibold"><a class="text-decoration-none" href="?<?= http_build_query(array_filter(['p' => $offset ?: null, 'from' => $from ?: null, 'to' => $to ?: null, 'user' => $s['user_id'], 'void' => $showVoid ? 1 : null])) ?>"><?= e($s['name']) ?></a>
                            <?php if ($s['open']): ?><span class="badge bg-<?= $s['stale'] ? 'danger' : 'success' ?> ms-1"><?= $s['stale'] ? 'needs review' : 'clocked in' ?></span><?php endif; ?></td>
                        <td class="text-muted"><?= e($s['payroll_id'] ?? '') ?: '–' ?></td>
                        <?php if ($showWeeks): foreach ($s['weeks'] as $sec): ?><td class="text-end"><?= e(hoursDecimal($sec)) ?></td><?php endforeach; endif; ?>
                        <td class="text-end fw-bold"><?= e(hoursDecimal($s['total'])) ?></td>
                        <td class="text-end text-muted"><?= e(hoursHM($s['total'])) ?></td>
                        <td class="text-end"><?= (int)$s['entries'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr class="fw-bold"><td colspan="<?= 2 + ($showWeeks ? $weeks : 0) ?>" class="text-end">All employees</td>
                    <td class="text-end"><?= e(hoursDecimal($grand)) ?></td><td class="text-end text-muted"><?= e(hoursHM($grand)) ?></td><td></td></tr></tfoot>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php foreach ($byUser as $uid => $list): $name = $list[0]['user_name']; ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-white"><strong><?= e($name) ?></strong> <span class="text-muted small">entries</span></div>
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light"><tr><th>Day</th><th>In</th><th>Out</th><th class="text-end">Hours</th><?php if ($showJobCol): ?><th>Job</th><?php endif; ?><th>Notes</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($list as $e):
                $isVoid = $e['status'] === 'void'; $isOpen = !$e['clock_out']; $isStale = $isOpen && isStaleOpen($e); ?>
                <tr class="<?= $isVoid ? 'text-muted' : '' ?>" <?= $isVoid ? 'style="text-decoration:line-through"' : '' ?>>
                    <td class="text-nowrap"><?= e(fmtLocal($e['clock_in'], 'D M j')) ?></td>
                    <td class="text-nowrap"><?= e(fmtLocal($e['clock_in'], 'g:i A')) ?></td>
                    <td class="text-nowrap"><?php if ($e['clock_out']): ?><?= e(fmtLocal($e['clock_out'], 'g:i A')) ?><?= localDateOf($e['clock_out']) !== localDateOf($e['clock_in']) ? ' <span class="text-muted small">' . e(fmtLocal($e['clock_out'], '(M j)')) . '</span>' : '' ?><?php else: ?><span class="badge bg-<?= $isStale ? 'danger' : 'success' ?>"><?= $isStale ? 'needs review' : 'open' ?></span><?php endif; ?></td>
                    <td class="text-end"><?= $e['clock_out'] ? e(hoursDecimal(entrySeconds($e))) : '–' ?></td>
                    <?php if ($showJobCol): ?><td class="small"><?= e($e['job_name'] ?: ($e['job_service'] ?? '')) ?></td><?php endif; ?>
                    <td class="small"><?= e($e['notes'] ?? '') ?>
                        <?php if ($isVoid): ?><span class="badge bg-secondary" style="text-decoration:none">voided</span> <?= e($e['void_reason'] ?? '') ?><?php endif; ?>
                        <?php if ($e['edited_by'] && !$isVoid): ?><span class="badge bg-light text-muted border" title="Edited <?= e(fmtLocal($e['edited_at'], 'M j, g:i A')) ?>">edited</span><?php endif; ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($isVoid): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary act-btn" data-action="restore" data-id="<?= (int)$e['id'] ?>" data-title="Restore this entry">Restore</button>
                        <?php else: ?>
                            <?php if ($isOpen && !$isStale): ?>
                                <form method="post" class="d-inline"><input type="hidden" name="action" value="clock_out"><input type="hidden" name="entry_id" value="<?= (int)$e['id'] ?>">
                                    <?php foreach (['p' => $offset ?: '', 'from' => $from, 'to' => $to, 'user' => $filterUser ?: '', 'void' => $showVoid ? 1 : ''] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
                                    <button class="btn btn-sm btn-outline-success" title="Clock out now">Clock out</button></form>
                            <?php endif; ?>
                            <a class="btn btn-sm btn-outline-primary" href="<?= APP_URL ?>/time/entry.php?id=<?= (int)$e['id'] ?>&return=<?= urlencode(viewQuery()) ?>">Edit</a>
                            <button type="button" class="btn btn-sm btn-outline-danger act-btn" data-action="void" data-id="<?= (int)$e['id'] ?>" data-title="Void this entry">Void</button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<div class="card border-0 shadow-sm mt-4" style="max-width:640px">
    <div class="card-header bg-white"><strong>Settings</strong></div>
    <div class="card-body">
        <form method="post" class="row g-3">
            <input type="hidden" name="action" value="settings">
            <?php foreach (['p' => $offset ?: '', 'from' => $from, 'to' => $to, 'user' => $filterUser ?: '', 'void' => $showVoid ? 1 : ''] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
            <div class="col-md-6">
                <label class="form-label">A pay period starts on</label>
                <input type="date" name="pay_period_anchor" class="form-control" value="<?= e($anchor) ?>" required>
                <div class="form-text">Pay periods are <?= PAY_PERIOD_DAYS ?> days long, counted from this date. Pick the first day of any one of your pay periods. Changing it moves every period.</div>
            </div>
            <div class="col-md-6">
                <div class="form-check mt-md-4">
                    <input class="form-check-input" type="checkbox" name="track_jobs" id="trackJobs" value="1" <?= $track ? 'checked' : '' ?>>
                    <label class="form-check-label" for="trackJobs">Track time by job</label>
                </div>
                <div class="form-text">Adds an optional job choice when clocking in, and a Switch Job button. Hours and totals are the same either way.</div>
            </div>
            <div class="col-12"><button class="btn btn-primary btn-sm">Save Settings</button></div>
        </form>
    </div>
</div>

<!-- Void / restore needs a reason -->
<div class="modal fade" id="reasonModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <input type="hidden" name="action" id="rmAction"><input type="hidden" name="entry_id" id="rmId">
            <?php foreach (['p' => $offset ?: '', 'from' => $from, 'to' => $to, 'user' => $filterUser ?: '', 'void' => $showVoid ? 1 : ''] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endif; endforeach; ?>
            <div class="modal-header"><h5 class="modal-title" id="rmTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label">Reason</label>
                <input type="text" name="reason" class="form-control" required minlength="3" maxlength="255" placeholder="For example: clocked in by mistake">
                <div class="form-text">Saved in the entry's history with your name.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary btn-sm">Confirm</button></div>
        </form>
    </div>
</div>
<script>
document.querySelectorAll('.act-btn').forEach(function (b) {
    b.addEventListener('click', function () {
        document.getElementById('rmAction').value = b.dataset.action;
        document.getElementById('rmId').value = b.dataset.id;
        document.getElementById('rmTitle').textContent = b.dataset.title;
        new bootstrap.Modal(document.getElementById('reasonModal')).show();
    });
});
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>

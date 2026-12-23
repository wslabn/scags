<?php
// Add or correct a time entry (admin). Every change needs a reason and is kept in the history.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/timeclock.php';
requireAdmin();

$db      = getDB();
$me      = (int)currentUser()['id'];
$id      = (int)($_GET['id'] ?? 0);
$return  = (string)($_GET['return'] ?? $_POST['return'] ?? '');
$return  = ($return !== '' && $return[0] === '?') ? $return : '';   // only ever our own query string
$track   = trackJobsEnabled($db);
$errors  = [];

$entry = null;
if ($id) {
    $stmt = $db->prepare("SELECT t.*, u.name AS user_name FROM time_entries t JOIN users u ON u.id = t.user_id WHERE t.id = ?");
    $stmt->execute([$id]);
    $entry = $stmt->fetch();
    if (!$entry) { header('Location: ' . APP_URL . '/time/index.php' . $return); exit; }
}
$pageTitle = $entry ? 'Edit Time Entry' : 'Add Time Entry';

$f = [
    'user_id'   => $entry ? (int)$entry['user_id'] : (int)($_GET['user_id'] ?? 0),
    'clock_in'  => $entry ? localInputValue($entry['clock_in']) : '',
    'clock_out' => $entry ? localInputValue($entry['clock_out']) : '',
    'job_id'    => $entry ? (int)$entry['job_id'] : 0,
    'notes'     => $entry['notes'] ?? '',
    'reason'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['clock_in', 'clock_out', 'notes', 'reason'] as $k) $f[$k] = trim($_POST[$k] ?? '');
    $f['job_id']  = (int)($_POST['job_id'] ?? 0);
    if (!$entry) $f['user_id'] = (int)($_POST['user_id'] ?? 0);
    $err = saveTimeEntry($db, $id, $f['user_id'], $f['clock_in'], $f['clock_out'], $f['job_id'] ?: null, $f['notes'], $f['reason'], $me);
    if ($err === null) {
        flash('success', $entry ? 'Time entry updated.' : 'Time entry added.');
        header('Location: ' . APP_URL . '/time/index.php' . $return);
        exit;
    }
    $errors[] = $err;
}

$users = $db->query("SELECT id, name, active FROM users ORDER BY active DESC, name")->fetchAll();
$jobs  = [];
if ($track || $f['job_id']) {
    $jobs = $db->query("SELECT j.id, j.job_name, j.service_type, j.scheduled_date, c.first_name, c.last_name, l.name AS loc_name
                        FROM jobs j JOIN customers c ON c.id = j.customer_id LEFT JOIN locations l ON l.id = j.location_id
                        WHERE j.scheduled_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY) OR j.id = " . (int)$f['job_id'] . "
                        ORDER BY j.scheduled_date DESC, j.id DESC LIMIT 300")->fetchAll();
}
$history = $entry ? timeEntryHistory($db, $id) : [];
$actionLabels = ['create' => 'Added', 'edit' => 'Edited', 'void' => 'Voided', 'restore' => 'Restored', 'clock_out' => 'Clocked out'];

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><?= $entry ? 'Edit Time Entry' : 'Add Time Entry' ?></h4>
    <a href="<?= APP_URL ?>/time/index.php<?= e($return) ?>" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div><?php endif; ?>
<?php if ($entry && $entry['status'] === 'void'): ?>
    <div class="alert alert-secondary">This entry is voided. Restore it from the Timesheets page before editing.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="max-width:640px">
    <div class="card-body">
        <form method="post" class="row g-3">
            <input type="hidden" name="return" value="<?= e($return) ?>">
            <div class="col-12">
                <label class="form-label">Employee</label>
                <?php if ($entry): ?>
                    <input type="text" class="form-control" value="<?= e($entry['user_name']) ?>" disabled>
                <?php else: ?>
                    <select name="user_id" class="form-select" required>
                        <option value="">— Select —</option>
                        <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>" <?= $f['user_id'] === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?><?= $u['active'] ? '' : ' (inactive)' ?></option><?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label">Clock in <span class="text-muted small">(<?= e(tzAbbrev()) ?>)</span></label>
                <input type="datetime-local" step="60" name="clock_in" class="form-control" value="<?= e($f['clock_in']) ?>" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Clock out <span class="text-muted small">(leave blank if still working)</span></label>
                <input type="datetime-local" step="60" name="clock_out" class="form-control" value="<?= e($f['clock_out']) ?>">
            </div>
            <?php if ($jobs): ?>
            <div class="col-12">
                <label class="form-label">Job <span class="text-muted small">(optional)</span></label>
                <select name="job_id" class="form-select">
                    <option value="">No specific job</option>
                    <?php foreach ($jobs as $j): ?>
                        <option value="<?= (int)$j['id'] ?>" <?= $f['job_id'] === (int)$j['id'] ? 'selected' : '' ?>>
                            <?= e(($j['scheduled_date'] ? date('M j', strtotime($j['scheduled_date'])) . ' · ' : '') . ($j['job_name'] ?: $j['service_type']) . ' — ' . customerDisplayName($j) . ($j['loc_name'] ? ' (' . $j['loc_name'] . ')' : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-12">
                <label class="form-label">Notes <span class="text-muted small">(optional)</span></label>
                <input type="text" name="notes" class="form-control" maxlength="255" value="<?= e($f['notes']) ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Reason for this <?= $entry ? 'change' : 'entry' ?> <span class="text-danger">*</span></label>
                <input type="text" name="reason" class="form-control" required minlength="3" maxlength="255" value="<?= e($f['reason']) ?>" placeholder="For example: forgot to clock out, employee said 4:30 PM">
                <div class="form-text">Saved in the entry's history with your name and the time.</div>
            </div>
            <div class="col-12">
                <button class="btn btn-primary" <?= ($entry && $entry['status'] === 'void') ? 'disabled' : '' ?>><?= $entry ? 'Save Changes' : 'Add Entry' ?></button>
                <a href="<?= APP_URL ?>/time/index.php<?= e($return) ?>" class="btn btn-outline-secondary ms-2">Cancel</a>
            </div>
        </form>
    </div>
</div>

<?php if ($entry): ?>
<div class="card border-0 shadow-sm mt-4" style="max-width:640px">
    <div class="card-header bg-white"><strong>History</strong></div>
    <ul class="list-group list-group-flush">
        <li class="list-group-item small text-muted">Created <?= e(date('M j, Y g:i A', strtotime($entry['created_at']))) ?> <?= $entry['created_by'] && (int)$entry['created_by'] === (int)$entry['user_id'] ? '(clocked in by the employee)' : '' ?></li>
        <?php foreach ($history as $h): ?>
        <li class="list-group-item small">
            <strong><?= e($actionLabels[$h['action']] ?? $h['action']) ?></strong> by <?= e($h['by_name'] ?? 'a removed user') ?> · <?= e(date('M j, Y g:i A', strtotime($h['created_at']))) ?>
            <?php if ($h['action'] === 'edit' || $h['action'] === 'clock_out'): ?>
                <div class="text-muted">was <?= e(fmtLocal($h['old_in'], 'M j g:i A')) ?> – <?= $h['old_out'] ? e(fmtLocal($h['old_out'], 'M j g:i A')) : 'open' ?>
                    → now <?= e(fmtLocal($h['new_in'], 'M j g:i A')) ?> – <?= $h['new_out'] ? e(fmtLocal($h['new_out'], 'M j g:i A')) : 'open' ?></div>
            <?php endif; ?>
            <div>“<?= e($h['note']) ?>”</div>
        </li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>

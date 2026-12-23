<?php
require_once __DIR__ . '/../auth.php';
requireLogin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM quote_requests WHERE id = ?");
$stmt->execute([$id]);
$inq = $stmt->fetch();

if (!$inq) {
    header('Location: ' . APP_URL . '/inquiries/index.php');
    exit;
}

$pageTitle = 'Inquiry: ' . $inq['name'];

// Delete (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_inquiry']) && isAdmin()) {
    $db->prepare("DELETE FROM quote_requests WHERE id = ?")->execute([$id]);
    flash('success', 'Inquiry deleted.');
    header('Location: ' . APP_URL . '/inquiries/index.php');
    exit;
}
// Update status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['status'])) {
    $db->prepare("UPDATE quote_requests SET status=?, notes=? WHERE id=?")
       ->execute([$_POST['status'], trim($_POST['notes'] ?? ''), $id]);
    flash('success', 'Inquiry updated.');
    header('Location: ' . APP_URL . '/inquiries/view.php?id=' . $id);
    exit;
}

// Mark as contacted if still new
if ($inq['status'] === 'new') {
    $db->prepare("UPDATE quote_requests SET status='contacted' WHERE id=?")->execute([$id]);
    $inq['status'] = 'contacted';
}

$statusColors = [
    'new'       => 'danger',
    'contacted' => 'warning',
    'converted' => 'success',
    'closed'    => 'secondary',
];

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Inquiry from <?= e($inq['name']) ?></h4>
    <a href="<?= APP_URL ?>/inquiries/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-md-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Contact Details</strong></div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt class="text-muted small">Submitted</dt>
                    <dd><?= e(date('M j, Y g:i A', strtotime($inq['created_at']))) ?></dd>
                    <dt class="text-muted small">Office Email Notification</dt>
                    <dd>
                        <?php
                        $emailStatus = $inq['email_status'] ?? null;
                        $emailAt     = !empty($inq['email_attempted_at']) ? date('M j, Y g:i A', strtotime($inq['email_attempted_at'])) : '';
                        ?>
                        <?php if ($emailStatus === 'sent'): ?>
                            <span class="badge bg-success">Sent</span>
                            <?php if ($emailAt): ?><span class="text-muted small ms-1"><?= e($emailAt) ?></span><?php endif; ?>
                        <?php elseif ($emailStatus === 'failed'): ?>
                            <span class="badge bg-danger">Failed</span>
                            <?php if ($emailAt): ?><span class="text-muted small ms-1"><?= e($emailAt) ?></span><?php endif; ?>
                            <?php if (!empty($inq['email_error'])): ?>
                                <div class="small text-danger mt-1"><?= e($inq['email_error']) ?></div>
                            <?php endif; ?>
                            <div class="small text-muted">This inquiry was still saved. Follow up with the customer directly.</div>
                        <?php elseif ($emailStatus === 'pending'): ?>
                            <span class="badge bg-warning text-dark">Pending</span>
                            <div class="small text-muted">No result yet. If this stays pending, the send timed out or was interrupted.</div>
                        <?php else: ?>
                            <span class="text-muted">Not recorded</span>
                        <?php endif; ?>
                    </dd>
                    <dt class="text-muted small">Service Requested</dt>
                    <dd class="fw-semibold"><?= e($inq['service']) ?></dd>
                    <dt class="text-muted small">Name</dt>
                    <dd><?= e($inq['name']) ?></dd>
                    <dt class="text-muted small">Phone</dt>
                    <dd><a href="tel:<?= e($inq['phone']) ?>"><?= e($inq['phone']) ?></a></dd>
                    <dt class="text-muted small">Email</dt>
                    <dd><?= $inq['email'] ? '<a href="mailto:' . e($inq['email']) . '">' . e($inq['email']) . '</a>' : '–' ?></dd>
                    <dt class="text-muted small">Address</dt>
                    <dd><?= e($inq['address'] ?: '–') ?></dd>
                    <?php if ($inq['message']): ?>
                    <dt class="text-muted small">Message</dt>
                    <dd><?= nl2br(e($inq['message'])) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
            <div class="card-footer bg-white d-flex gap-2">
                <?php if ($inq['phone']): ?>
                    <a href="tel:<?= e($inq['phone']) ?>" class="btn btn-success btn-sm">📞 Call</a>
                <?php endif; ?>
                <?php if ($inq['email']): ?>
                    <a href="mailto:<?= e($inq['email']) ?>" class="btn btn-outline-primary btn-sm">✉ Email</a>
                <?php endif; ?>
                <?php if ($inq['status'] !== 'converted'): ?>
                    <a href="<?= APP_URL ?>/leads/add.php?inquiry_id=<?= $inq['id'] ?>" class="btn btn-primary btn-sm">
                        <i class="bi bi-arrow-right-circle"></i> Convert to Lead
                    </a>
                <?php else: ?>
                    <span class="btn btn-sm btn-success disabled">✓ Converted to Lead</span>
                <?php endif; ?>
                <a href="<?= APP_URL ?>/customers/add.php" class="btn btn-outline-secondary btn-sm">+ Add as Customer</a>
                <?php if (isAdmin()): ?>
                    <form method="post" class="ms-auto" onsubmit="return confirm('Delete this inquiry? This cannot be undone.')">
                        <button type="submit" name="delete_inquiry" value="1" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-trash"></i> Delete
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Update Status & Notes</strong></div>
            <div class="card-body">
                <form method="post">
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <?php foreach (['new','contacted','converted','closed'] as $s): ?>
                                <option value="<?= $s ?>" <?= $inq['status'] === $s ? 'selected' : '' ?>>
                                    <?= ucfirst($s) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Internal Notes</label>
                        <textarea name="notes" class="form-control" rows="5"><?= e($inq['notes'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Save</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>

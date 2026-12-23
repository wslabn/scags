<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Inquiries';

$db = getDB();

$status = $_GET['status'] ?? '';
$where  = $status !== '' ? 'WHERE status = ?' : '';
$params = $status !== '' ? [$status] : [];

$stmt = $db->prepare("SELECT * FROM quote_requests $where ORDER BY created_at DESC");
$stmt->execute($params);
$inquiries = $stmt->fetchAll();

// Count new
$newCount = $db->query("SELECT COUNT(*) FROM quote_requests WHERE status = 'new'")->fetchColumn();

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
    <h4 class="mb-0">
        Inquiries
        <?php if ($newCount): ?>
            <span class="badge bg-danger ms-1"><?= (int)$newCount ?> new</span>
        <?php endif; ?>
    </h4>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <form method="get" class="d-flex gap-2">
            <select name="status" class="form-select form-select-sm" style="max-width:160px">
                <option value="">All Statuses</option>
                <?php foreach (['new','contacted','converted','closed'] as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-secondary">Filter</button>
            <?php if ($status): ?><a href="?" class="btn btn-sm btn-outline-danger">Clear</a><?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (empty($inquiries)): ?>
            <p class="text-muted p-3 mb-0">No inquiries found.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Name</th>
                        <th>Service</th>
                        <th>Phone</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($inquiries as $inq): ?>
                    <tr>
                        <td><?= e(date('M j, Y', strtotime($inq['created_at']))) ?></td>
                        <td class="fw-semibold"><?= e($inq['name']) ?></td>
                        <td><?= e($inq['service']) ?></td>
                        <td><a href="tel:<?= e($inq['phone']) ?>"><?= e($inq['phone']) ?></a></td>
                        <td><?= $inq['email'] ? '<a href="mailto:' . e($inq['email']) . '">' . e($inq['email']) . '</a>' : '–' ?></td>
                        <td>
                            <span class="badge bg-<?= $statusColors[$inq['status']] ?? 'secondary' ?>">
                                <?= e(ucfirst($inq['status'])) ?>
                            </span>
                            <?php if (($inq['email_status'] ?? '') === 'failed'): ?>
                                <span class="badge bg-danger-subtle text-danger ms-1" title="The office notification email did not send">email failed</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?= APP_URL ?>/inquiries/view.php?id=<?= $inq['id'] ?>" class="btn btn-sm btn-outline-secondary">View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>

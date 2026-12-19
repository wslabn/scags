<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Leads';

$db = getDB();

$status = $_GET['status'] ?? '';
$where  = $status !== '' ? 'WHERE l.status = ?' : '';
$params = $status !== '' ? [$status] : [];

$stmt = $db->prepare("
    SELECT l.*, u.name AS assigned_name
    FROM leads l
    LEFT JOIN users u ON u.id = l.assigned_to
    $where
    ORDER BY l.follow_up_date ASC, l.created_at DESC
");
$stmt->execute($params);
$leads = $stmt->fetchAll();

$statusColors = [
    'new'         => 'info',
    'contacted'   => 'warning',
    'quoted'      => 'primary',
    'won'         => 'success',
    'lost'        => 'secondary',
];

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Leads</h4>
    <a href="<?= APP_URL ?>/leads/add.php" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Add Lead
    </a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <form method="get" class="d-flex gap-2">
            <select name="status" class="form-select form-select-sm" style="max-width:160px">
                <option value="">All Statuses</option>
                <?php foreach (['new','contacted','quoted','won','lost'] as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-secondary">Filter</button>
            <?php if ($status): ?><a href="?" class="btn btn-sm btn-outline-danger">Clear</a><?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (empty($leads)): ?>
            <p class="text-muted p-3 mb-0">No leads found.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Service</th>
                        <th>Phone</th>
                        <th>Est. Value</th>
                        <th>Follow-up</th>
                        <th>Assigned</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($leads as $lead): ?>
                    <?php
                    $followUpClass = '';
                    if ($lead['follow_up_date'] && $lead['status'] !== 'won' && $lead['status'] !== 'lost') {
                        if ($lead['follow_up_date'] < date('Y-m-d')) $followUpClass = 'text-danger fw-bold';
                        elseif ($lead['follow_up_date'] === date('Y-m-d')) $followUpClass = 'text-warning fw-bold';
                    }
                    ?>
                    <tr>
                        <td class="fw-semibold"><?= e($lead['name']) ?></td>
                        <td><?= e($lead['service']) ?></td>
                        <td><a href="tel:<?= e($lead['phone']) ?>"><?= e($lead['phone']) ?></a></td>
                        <td><?= $lead['est_value'] ? '$' . number_format($lead['est_value'], 2) : '–' ?></td>
                        <td class="<?= $followUpClass ?>">
                            <?= $lead['follow_up_date'] ? e(date('M j, Y', strtotime($lead['follow_up_date']))) : '–' ?>
                        </td>
                        <td><?= e($lead['assigned_name'] ?? '–') ?></td>
                        <td>
                            <span class="badge bg-<?= $statusColors[$lead['status']] ?? 'secondary' ?>">
                                <?= e(ucfirst($lead['status'])) ?>
                            </span>
                        </td>
                        <td>
                            <a href="<?= APP_URL ?>/leads/view.php?id=<?= $lead['id'] ?>" class="btn btn-sm btn-outline-secondary">View</a>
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

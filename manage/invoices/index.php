<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/invoices.php';
require_once __DIR__ . '/../lib/invoice_email.php';
requireAdmin();
$pageTitle = 'Invoices';

$db     = getDB();
$status = $_GET['status'] ?? '';
$q      = trim($_GET['q'] ?? '');

$where  = [];
$params = [];
switch ($status) {
    case 'draft':   $where[] = "i.status = 'draft'"; break;
    case 'unpaid':  $where[] = "i.status = 'open'"; break;
    case 'overdue': $where[] = "i.status = 'open' AND i.due_date < CURDATE()"; break;
    case 'paid':    $where[] = "i.status = 'paid'"; break;
    case 'void':    $where[] = "i.status = 'void'"; break;
    default:        $status = '';
}
if ($q !== '') {
    $where[] = '(i.invoice_number LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ?)';
    $like    = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
    SELECT i.*, c.first_name, c.last_name,
           (SELECT COUNT(*) FROM invoice_items ii WHERE ii.invoice_id = i.id) AS item_count,
           (SELECT ie.status FROM invoice_emails ie WHERE ie.invoice_id = i.id ORDER BY ie.id DESC LIMIT 1) AS email_status
    FROM invoices i
    JOIN customers c ON c.id = i.customer_id
    $whereSQL
    ORDER BY i.issue_date DESC, i.id DESC
");
$stmt->execute($params);
$invoices = $stmt->fetchAll();

$unpaid  = $db->query("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status = 'open'")->fetchColumn();
$overdue = $db->query("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status = 'open' AND due_date < CURDATE()")->fetchColumn();
$paidMonth = $db->query("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status = 'paid' AND MONTH(paid_date) = MONTH(CURDATE()) AND YEAR(paid_date) = YEAR(CURDATE())")->fetchColumn();

$ready      = readyToBillSummary($db);
$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Invoices</h4>
    <a href="<?= APP_URL ?>/invoices/add.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> New Invoice</a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-sm-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small">Unpaid</div>
            <div class="fs-4 fw-bold"><?= e(money($unpaid)) ?></div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small">Overdue</div>
            <div class="fs-4 fw-bold <?= $overdue > 0 ? 'text-danger' : '' ?>"><?= e(money($overdue)) ?></div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card border-0 shadow-sm"><div class="card-body">
            <div class="text-muted small">Paid This Month</div>
            <div class="fs-4 fw-bold text-success"><?= e(money($paidMonth)) ?></div>
        </div></div>
    </div>
</div>

<?php if ($ready): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <strong><i class="bi bi-inbox-fill text-primary"></i> Ready to bill</strong>
        <span class="text-muted small">Completed jobs not yet invoiced, and drafts waiting to be issued. Neither counts as outstanding.</span>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead class="table-light"><tr><th>Customer</th><th class="text-end">Completed jobs</th><th class="text-end">Drafts</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ready as $r): ?>
                <tr>
                    <td class="fw-semibold"><?= e(customerDisplayName($r)) ?></td>
                    <td class="text-end"><?= (int)$r['job_count'] ? (int)$r['job_count'] . ' · ' . e(money($r['job_total'])) : '–' ?></td>
                    <td class="text-end"><?= (int)$r['draft_count'] ? (int)$r['draft_count'] . ' · ' . e(money($r['draft_total'])) : '–' ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ((int)$r['job_count']): ?><a href="<?= APP_URL ?>/invoices/add.php?customer_id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary">Invoice jobs</a><?php endif; ?>
                        <?php if ((int)$r['draft_count']): ?><a href="<?= APP_URL ?>/invoices/index.php?status=draft&q=<?= urlencode(customerDisplayName($r)) ?>" class="btn btn-sm btn-outline-secondary">View drafts</a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="search" name="q" class="form-control form-control-sm" style="max-width:240px"
                   placeholder="Invoice number or customer" value="<?= e($q) ?>">
            <select name="status" class="form-select form-select-sm" style="max-width:160px">
                <option value="">All invoices</option>
                <?php foreach (['draft' => 'Draft', 'unpaid' => 'Unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid', 'void' => 'Void'] as $k => $label): ?>
                    <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-secondary">Filter</button>
            <?php if ($status !== '' || $q !== ''): ?><a href="?" class="btn btn-sm btn-outline-danger">Clear</a><?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (empty($invoices)): ?>
            <p class="text-muted p-3 mb-0">No invoices found.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr><th>Invoice</th><th>Customer</th><th>Issued</th><th>Due</th><th class="text-end">Jobs</th><th class="text-end">Total</th><th>Status</th><th>Email</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($invoices as $inv): [$label, $color] = invoiceStatusBadge($inv); ?>
                    <tr>
                        <td class="fw-semibold"><?= e($inv['invoice_number']) ?></td>
                        <td><?= e(customerDisplayName($inv)) ?></td>
                        <td><?= $inv['status'] === 'draft' ? '–' : e(date('M j, Y', strtotime($inv['issue_date']))) ?></td>
                        <td><?= $inv['due_date'] ? e(date('M j, Y', strtotime($inv['due_date']))) : '–' ?></td>
                        <td class="text-end"><?= (int)$inv['item_count'] ?></td>
                        <td class="text-end"><?= e(money($inv['total'])) ?></td>
                        <td><span class="badge bg-<?= $color ?>"><?= e($label) ?></span></td>
                        <?php [$elabel, $ecolor] = invoiceEmailBadge($inv['email_status']); ?>
                        <td><span class="badge bg-<?= $inv['email_status'] ? $ecolor : 'light text-muted border' ?>"><?= e($elabel) ?></span></td>
                        <td><a href="<?= APP_URL ?>/invoices/view.php?id=<?= (int)$inv['id'] ?>" class="btn btn-sm btn-outline-secondary">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>

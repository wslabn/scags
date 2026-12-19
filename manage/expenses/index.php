<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Expenses';

$db = getDB();

$category = $_GET['category'] ?? '';
$month    = $_GET['month'] ?? '';  // format: YYYY-MM

$where  = [];
$params = [];

if ($category !== '') {
    $where[] = 'category = ?';
    $params[] = $category;
}
if ($month !== '') {
    $where[] = 'DATE_FORMAT(expense_date, "%Y-%m") = ?';
    $params[] = $month;
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("SELECT e.*, u.name AS created_by_name FROM expenses e LEFT JOIN users u ON u.id = e.created_by $whereSQL ORDER BY e.expense_date DESC");
$stmt->execute($params);
$expenses = $stmt->fetchAll();

// Total for current filter
$totalStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses $whereSQL");
$totalStmt->execute($params);
$total = $totalStmt->fetchColumn();

// Category totals (for the month or all time)
$catStmt = $db->prepare("SELECT category, COALESCE(SUM(amount),0) AS total FROM expenses $whereSQL GROUP BY category ORDER BY total DESC");
$catStmt->execute($params);
$categoryTotals = $catStmt->fetchAll();

$categories = ['fuel','equipment','supplies','marketing','labor','misc'];
$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Expenses</h4>
    <a href="<?= APP_URL ?>/expenses/add.php" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Add Expense
    </a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-2">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
            <select name="category" class="form-select form-select-sm" style="max-width:160px">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat ?>" <?= $category === $cat ? 'selected' : '' ?>><?= ucfirst($cat) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="month" name="month" class="form-control form-control-sm" style="max-width:160px" value="<?= e($month) ?>">
            <button class="btn btn-sm btn-outline-secondary">Filter</button>
            <?php if ($category || $month): ?>
                <a href="?" class="btn btn-sm btn-outline-danger">Clear</a>
            <?php endif; ?>
            <span class="ms-auto fw-bold">Total: $<?= number_format($total, 2) ?></span>
        </form>
    </div>
</div>

<div class="row g-4">
    <!-- Expense list -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                <?php if (empty($expenses)): ?>
                    <p class="text-muted p-3 mb-0">No expenses found.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Category</th>
                                <th>Vendor</th>
                                <th>Amount</th>
                                <th>Notes</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($expenses as $exp): ?>
                            <tr>
                                <td><?= e(date('M j, Y', strtotime($exp['expense_date']))) ?></td>
                                <td><?= e(ucfirst($exp['category'])) ?></td>
                                <td><?= e($exp['vendor'] ?? '–') ?></td>
                                <td class="fw-semibold text-danger">$<?= number_format($exp['amount'], 2) ?></td>
                                <td class="text-muted small"><?= e($exp['notes'] ?? '') ?></td>
                                <td>
                                    <a href="<?= APP_URL ?>/expenses/edit.php?id=<?= $exp['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Category breakdown -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>By Category</strong></div>
            <div class="card-body p-0">
                <?php if (empty($categoryTotals)): ?>
                    <p class="text-muted p-3 mb-0">No data.</p>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($categoryTotals as $ct): ?>
                    <li class="list-group-item d-flex justify-content-between">
                        <span><?= e(ucfirst($ct['category'])) ?></span>
                        <span class="fw-semibold">$<?= number_format($ct['total'], 2) ?></span>
                    </li>
                    <?php endforeach; ?>
                    <li class="list-group-item d-flex justify-content-between bg-light">
                        <strong>Total</strong>
                        <strong>$<?= number_format($total, 2) ?></strong>
                    </li>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>

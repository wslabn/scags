<?php
// Shown to admins right after a job is marked complete: invoice it now, add it to a draft the
// customer already has, or leave it in "Ready to bill" for later. Nothing is billed or emailed here.
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/invoices.php';
requireAdmin();
$pageTitle = 'Job complete';

$db    = getDB();
$jobId = (int)($_GET['job_id'] ?? 0);

$stmt = $db->prepare("
    SELECT j.*, c.first_name, c.last_name, l.name AS location_name
    FROM jobs j
    JOIN customers c ON c.id = j.customer_id
    LEFT JOIN locations l ON l.id = j.location_id
    WHERE j.id = ?
");
$stmt->execute([$jobId]);
$job = $stmt->fetch();

// Only a complete job that is not already on an invoice can be invoiced from here.
if (!$job || $job['status'] !== 'complete' || jobInvoice($db, $jobId)) {
    header('Location: ' . APP_URL . '/jobs/index.php');
    exit;
}

$customerId = (int)$job['customer_id'];
$drafts     = customerDrafts($db, $customerId);
$errors     = [];
$amount     = $job['price'] !== null ? number_format((float)$job['price'], 2, '.', '') : '0.00';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $choice = $_POST['choice'] ?? 'later';
    $amount = trim($_POST['amount'] ?? '');

    if ($choice === 'later') {
        flash('success', 'Job updated. It is in Ready to bill whenever you want to invoice it.');
        header('Location: ' . APP_URL . '/jobs/index.php');
        exit;
    }
    if ($amount === '' || !is_numeric($amount) || (float)$amount < 0) {
        $errors[] = 'Enter a valid amount.';
    } elseif ($choice === 'new_draft') {
        $result = createInvoice($db, $customerId, [$jobId => toCents($amount)], date('Y-m-d'), null, 0, '', (int)currentUser()['id'], true);
        if (isset($result['id'])) {
            flash('success', 'Draft invoice created for this job. It is not billed yet; issue and email it when you are ready.');
            header('Location: ' . APP_URL . '/invoices/view.php?id=' . $result['id']);
            exit;
        }
        $errors[] = $result['error'];
    } elseif ($choice === 'add_to_draft') {
        $draftId = (int)($_POST['draft_id'] ?? 0);
        $mine    = array_column($drafts, null, 'id');
        if (!isset($mine[$draftId])) {
            $errors[] = 'Choose one of this customer\'s drafts.';
        } else {
            $err = addJobsToDraft($db, $draftId, [$jobId => toCents($amount)]);
            if ($err === null) {
                flash('success', 'Job added to draft ' . $mine[$draftId]['invoice_number'] . '.');
                header('Location: ' . APP_URL . '/invoices/view.php?id=' . $draftId);
                exit;
            }
            $errors[] = $err;
        }
    }
}

$choice = $_POST['choice'] ?? ($drafts ? 'add_to_draft' : 'new_draft');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><i class="bi bi-check-circle text-success"></i> Job complete</h4>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="max-width:640px">
    <div class="card-body">
        <div class="mb-3">
            <div class="fw-semibold fs-5"><?= e($job['job_name'] ?: $job['service_type']) ?></div>
            <div class="text-muted">
                <?= e(customerDisplayName($job)) ?><?= $job['location_name'] ? ' · ' . e($job['location_name']) : '' ?>
                <?= $job['scheduled_date'] ? ' · ' . e(date('M j, Y', strtotime($job['scheduled_date']))) : '' ?>
            </div>
        </div>

        <p class="mb-3">Do you want to invoice this job? Nothing is billed or emailed yet.</p>

        <form method="post">
            <div class="mb-3">
                <label class="form-label">Amount</label>
                <input type="number" step="0.01" min="0" name="amount" class="form-control" style="max-width:180px" value="<?= e($amount) ?>">
                <?php if ((float)$amount == 0): ?><div class="form-text text-warning">This job has no price. Enter the amount to bill.</div><?php endif; ?>
            </div>

            <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="choice" id="chNew" value="new_draft" <?= $choice === 'new_draft' ? 'checked' : '' ?>>
                <label class="form-check-label" for="chNew"><strong>Create a new draft invoice for this job</strong>
                    <div class="text-muted small">Good for billing this job on its own. You can issue and email it from the next screen.</div></label>
            </div>

            <?php if ($drafts): ?>
            <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="choice" id="chAdd" value="add_to_draft" <?= $choice === 'add_to_draft' ? 'checked' : '' ?>>
                <label class="form-check-label" for="chAdd"><strong>Add it to a draft this customer already has</strong>
                    <div class="text-muted small">Good for billing several jobs together.</div></label>
                <select name="draft_id" class="form-select form-select-sm mt-1" style="max-width:420px" onfocus="document.getElementById('chAdd').checked=true">
                    <?php foreach ($drafts as $dr): ?>
                        <option value="<?= (int)$dr['id'] ?>" <?= (int)($_POST['draft_id'] ?? 0) === (int)$dr['id'] ? 'selected' : '' ?>>
                            <?= e($dr['invoice_number']) ?> · <?= (int)$dr['item_count'] ?> job<?= (int)$dr['item_count'] === 1 ? '' : 's' ?> · <?= e(money($dr['total'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-check mb-4">
                <input class="form-check-input" type="radio" name="choice" id="chLater" value="later" <?= $choice === 'later' ? 'checked' : '' ?>>
                <label class="form-check-label" for="chLater"><strong>Not now</strong>
                    <div class="text-muted small">The job stays in Ready to bill on the dashboard and the customer's page.</div></label>
            </div>

            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>

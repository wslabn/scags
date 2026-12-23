<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/invoices.php';
requireAdmin();
$pageTitle = 'New Invoice';

$db         = getDB();
$customerId = (int)($_GET['customer_id'] ?? $_POST['customer_id'] ?? 0);
$errors     = [];

$fields = [
    'issue_date' => date('Y-m-d'),
    'due_date'   => date('Y-m-d', strtotime('+' . INVOICE_DEFAULT_TERMS_DAYS . ' days')),
    'tax_rate'   => '0',
    'notes'      => '',
];
$selected = [];   // jobId => true
$amounts  = [];   // jobId => text typed in the amount box

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields['issue_date'] = trim($_POST['issue_date'] ?? '');
    $fields['due_date']   = trim($_POST['due_date'] ?? '');
    $fields['tax_rate']   = trim($_POST['tax_rate'] ?? '0');
    $fields['notes']      = trim($_POST['notes'] ?? '');

    $cents = [];
    foreach (($_POST['job'] ?? []) as $jobId => $on) {
        $jobId = (int)$jobId;
        $raw   = trim($_POST['amount'][$jobId] ?? '');
        $selected[$jobId] = true;
        $amounts[$jobId]  = $raw;
        if ($raw === '' || !is_numeric($raw) || (float)$raw < 0) {
            $errors[] = 'Enter a valid amount for every selected job.';
            break;
        }
        $cents[$jobId] = toCents($raw);
    }
    if ($fields['tax_rate'] === '' || !is_numeric($fields['tax_rate'])) $errors[] = 'Enter a tax rate (0 for none).';

    // Draft is the default: it holds the invoice without billing. 'issue' bills it right away.
    $draft = ($_POST['mode'] ?? 'draft') !== 'issue';

    if (!$errors) {
        $result = createInvoice($db, $customerId, $cents, $fields['issue_date'], $fields['due_date'],
                                (float)$fields['tax_rate'], $fields['notes'], (int)currentUser()['id'], $draft);
        if (isset($result['id'])) {
            flash('success', $draft
                ? 'Draft saved. It is not billed yet and the jobs are still complete. Issue it when you are ready.'
                : 'Invoice issued. The selected jobs are now marked invoiced.');
            header('Location: ' . APP_URL . '/invoices/view.php?id=' . $result['id']);
            exit;
        }
        $errors[] = $result['error'];
    }
}

$customers = $db->query("SELECT id, type, first_name, last_name FROM customers ORDER BY first_name, last_name")->fetchAll();
$jobs      = $customerId ? invoiceableJobs($db, $customerId) : [];

$locationNames = [];
foreach ($jobs as $j) if ($j['location_name']) $locationNames[$j['location_name']] = true;
$locationNames = array_keys($locationNames);
sort($locationNames);

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">New Invoice</h4>
    <a href="<?= APP_URL ?>/invoices/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label class="form-label">Customer</label>
                <select name="customer_id" class="form-select" onchange="this.form.submit()">
                    <option value="">— Select Customer —</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $customerId === (int)$c['id'] ? 'selected' : '' ?>><?= e(customerDisplayName($c)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <noscript><div class="col-auto"><button class="btn btn-outline-secondary">Show jobs</button></div></noscript>
        </form>
    </div>
</div>

<?php if ($customerId): ?>
<form method="post" id="invoiceForm" novalidate>
    <input type="hidden" name="customer_id" value="<?= $customerId ?>">

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>Jobs to invoice</strong>
            <?php if (count($locationNames) > 1): ?>
            <div class="d-flex align-items-center gap-2">
                <label class="small text-muted mb-0" for="locFilter">Location</label>
                <select id="locFilter" class="form-select form-select-sm" style="width:auto">
                    <option value="">All locations</option>
                    <?php foreach ($locationNames as $ln): ?><option value="<?= e($ln) ?>"><?= e($ln) ?></option><?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>
        <div class="card-body p-0">
            <?php if (empty($jobs)): ?>
                <p class="text-muted p-3 mb-0">This customer has no completed jobs waiting to be invoiced. Set a job's status to <strong>complete</strong> first.</p>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th style="width:40px"><input type="checkbox" class="form-check-input" id="checkAll" title="Select all shown"></th>
                            <th>Date</th><th>Job</th><th>Location</th><th>Service</th><th style="width:140px" class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($jobs as $j):
                        $jid   = (int)$j['id'];
                        $value = $amounts[$jid] ?? ($j['price'] !== null ? number_format((float)$j['price'], 2, '.', '') : '0.00'); ?>
                        <tr data-location="<?= e($j['location_name'] ?? '') ?>">
                            <td><input type="checkbox" class="form-check-input job-check" name="job[<?= $jid ?>]" value="1" <?= isset($selected[$jid]) ? 'checked' : '' ?>></td>
                            <td class="text-nowrap"><?= $j['scheduled_date'] ? e(date('M j, Y', strtotime($j['scheduled_date']))) : '–' ?></td>
                            <td class="fw-semibold"><?= e($j['job_name'] ?: $j['service_type']) ?></td>
                            <td><?= e($j['location_name'] ?? '–') ?></td>
                            <td><?= e($j['service_type']) ?></td>
                            <td><input type="number" step="0.01" min="0" name="amount[<?= $jid ?>]" class="form-control form-control-sm text-end amount-input" value="<?= e($value) ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!empty($jobs)): ?>
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white"><strong>Invoice details</strong></div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Invoice date</label>
                            <input type="date" name="issue_date" class="form-control" value="<?= e($fields['issue_date']) ?>" id="issueDate">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Due date</label>
                            <input type="date" name="due_date" class="form-control" value="<?= e($fields['due_date']) ?>" id="dueDate">
                            <div class="form-text">Defaults to <?= INVOICE_DEFAULT_TERMS_DAYS ?> days. Dates are final when the invoice is issued.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Sales tax %</label>
                            <input type="number" name="tax_rate" class="form-control" step="0.01" min="0" max="100" value="<?= e($fields['tax_rate']) ?>" id="taxRate">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes <span class="text-muted small">(shown on the invoice)</span></label>
                            <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes']) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <dl class="row mb-3">
                        <dt class="col-6 text-muted fw-normal">Jobs selected</dt><dd class="col-6 text-end mb-1" id="sumCount">0</dd>
                        <dt class="col-6 text-muted fw-normal">Subtotal</dt><dd class="col-6 text-end mb-1" id="sumSub">$0.00</dd>
                        <dt class="col-6 text-muted fw-normal">Tax</dt><dd class="col-6 text-end mb-1" id="sumTax">$0.00</dd>
                        <dt class="col-6 fs-5">Total</dt><dd class="col-6 text-end fs-5 fw-bold mb-0" id="sumTotal">$0.00</dd>
                    </dl>
                    <button type="submit" name="mode" value="draft" class="btn btn-primary w-100 mb-2"><i class="bi bi-hourglass-split"></i> Save as Draft</button>
                    <button type="submit" name="mode" value="issue" class="btn btn-outline-primary w-100"><i class="bi bi-file-earmark-text"></i> Create &amp; Issue Now</button>
                    <div class="form-text mt-2"><strong>Draft</strong> holds the invoice: the jobs stay complete, it is not counted as outstanding, and you can add jobs or change amounts, then issue and email it later.
                        <strong>Issue Now</strong> bills it immediately and marks the jobs invoiced. Neither sends an email.</div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</form>

<script>
(function () {
    var checks  = document.querySelectorAll('.job-check');
    var checkAll = document.getElementById('checkAll');
    var filter  = document.getElementById('locFilter');
    var taxRate = document.getElementById('taxRate');

    function money(n) { return '$' + n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
    function visibleRows() {
        return Array.prototype.filter.call(document.querySelectorAll('tbody tr[data-location]'), function (r) { return r.style.display !== 'none'; });
    }
    function totals() {
        var sub = 0, n = 0;
        document.querySelectorAll('tbody tr[data-location]').forEach(function (r) {
            var cb = r.querySelector('.job-check');
            if (cb && cb.checked) {
                n++;
                sub += Math.round((parseFloat(r.querySelector('.amount-input').value) || 0) * 100);
            }
        });
        var tax = Math.round(sub * (parseFloat(taxRate.value) || 0) / 100);
        document.getElementById('sumCount').textContent = n;
        document.getElementById('sumSub').textContent   = money(sub / 100);
        document.getElementById('sumTax').textContent   = money(tax / 100);
        document.getElementById('sumTotal').textContent = money((sub + tax) / 100);
    }
    if (checkAll) checkAll.addEventListener('change', function () {
        visibleRows().forEach(function (r) { r.querySelector('.job-check').checked = checkAll.checked; });
        totals();
    });
    if (filter) filter.addEventListener('change', function () {
        document.querySelectorAll('tbody tr[data-location]').forEach(function (r) {
            var show = !filter.value || r.dataset.location === filter.value;
            r.style.display = show ? '' : 'none';
            if (!show) r.querySelector('.job-check').checked = false;   // never bill a hidden job
        });
        if (checkAll) checkAll.checked = false;
        totals();
    });
    document.querySelectorAll('.job-check, .amount-input').forEach(function (el) { el.addEventListener('input', totals); el.addEventListener('change', totals); });
    if (taxRate) taxRate.addEventListener('input', totals);

    // Keep the due date 15 days after the invoice date until it is edited by hand
    var issue = document.getElementById('issueDate'), due = document.getElementById('dueDate'), dueEdited = false;
    if (issue && due) {
        due.addEventListener('change', function () { dueEdited = true; });
        issue.addEventListener('change', function () {
            if (dueEdited || !issue.value) return;
            var d = new Date(issue.value + 'T00:00:00'); d.setDate(d.getDate() + <?= INVOICE_DEFAULT_TERMS_DAYS ?>);
            due.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        });
    }
    totals();
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>
